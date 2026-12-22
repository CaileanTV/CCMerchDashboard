<?php
/**
 * A design version's print files and mockups for the administrator.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileCrop;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileDpi;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbasePrint;

defined( 'ABSPATH' ) || exit;

/**
 * `admin-post.php?action=merchboard_designer_version_file&version=…&slot=…`
 * (step 30.10, ADR-080 pkt. 5): a print file or mockup of a submitted
 * version, shown in the approval queue and downloaded from the product and
 * the order. Order of checks: capability `merchboard_manage_designer`
 * (403) → nonce bound to version and slot (403) → a stored file of that
 * version (404). Sent with `nosniff` and `no-store`; a print file as a
 * download named after the product and side. Print files never get a
 * public URL. With `size`, a format group's print file is cut to that
 * size's shape (ADR-115 pkt. 4) for the order line of that size.
 */
final class DesignerVersionFiles {

	public const ACTION = 'merchboard_designer_version_file';

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository $products Designer products.
	 * @param DesignerFiles             $files    Files.
	 * @param PrintFileDpi|null         $dpi      The side's dpi in old print files; null to send them as they are.
	 * @param PrintFileCrop|null        $crop     Cuts a format group's file to a size's shape; null never cuts.
	 * @param PodbasePrint|null         $podbase  Makes a Podbase model's file as Podbase wants it (step 85.6); null sends the frame.
	 */
	public function __construct( private DesignerProductRepository $products, private DesignerFiles $files, private ?PrintFileDpi $dpi = null, private ?PrintFileCrop $crop = null, private ?PodbasePrint $podbase = null ) {
	}

	/**
	 * Nonce action of one file.
	 *
	 * @param int    $version_id Version.
	 * @param string $slot       Slot.
	 */
	public static function nonce_action( int $version_id, string $slot ): string {
		return self::ACTION . '_' . $version_id . '_' . $slot;
	}

	/**
	 * The file's URL for an administrator.
	 *
	 * @param int    $version_id Version.
	 * @param string $slot       `print:<side>` or `mockup:<side>:<colour>`.
	 * @param string $size       An order line's size: the print file in its shape; '' for the file as stored.
	 */
	public static function url( int $version_id, string $slot, string $size = '' ): string {
		return add_query_arg(
			array_merge(
				array(
					'action'   => self::ACTION,
					'version'  => $version_id,
					'slot'     => rawurlencode( $slot ),
					'_wpnonce' => wp_create_nonce( self::nonce_action( $version_id, $slot ) ),
				),
				'' === $size ? array() : array( 'size' => rawurlencode( $size ) )
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * The slots of a version's stored files: print files first.
	 *
	 * @param string|null $files Stored JSON.
	 * @return array{print: array<string, string>, mockups: array<string, string>} Slot by side (print) or by "side:colour" (mockups).
	 */
	public static function slots( ?string $files ): array {
		$decoded = SubmissionFiles::decode( $files );
		$slots   = array(
			'print'   => array(),
			'mockups' => array(),
		);

		foreach ( array_keys( $decoded['print'] ) as $side ) {
			$slots['print'][ $side ] = SubmissionFiles::PRINT . ':' . $side;
		}

		// The print files of colour designs, keyed "side:id" (ADR-096).
		foreach ( $decoded['designs'] as $id => $sides ) {
			foreach ( array_keys( $sides ) as $side ) {
				$slots['print'][ $side . ':' . $id ] = SubmissionFiles::PRINT . ':' . $side . ':' . $id;
			}
		}

		foreach ( $decoded['mockups'] as $side => $colors ) {
			foreach ( array_keys( $colors ) as $color ) {
				$slots['mockups'][ $side . ':' . $color ] = SubmissionFiles::MOCKUP . ':' . $side . ':' . $color;
			}
		}

		return $slots;
	}

	/**
	 * The label of a print file's key from slots(): the side, and for a
	 * colour design's file the colours that use it (ADR-096), e.g.
	 * "front – Orange, Purple".
	 *
	 * @param string                $key    Key ("side" or "side:id").
	 * @param string|null           $design The version's stored design.
	 * @param array<string, string> $names  Colour names by key.
	 */
	public static function print_label( string $key, ?string $design, array $names = array() ): string {
		if ( ! str_contains( $key, ':' ) ) {
			return $key;
		}

		[ $side, $id ] = explode( ':', $key, 2 );
		$decoded       = json_decode( (string) $design, true );
		$colors        = array();

		foreach ( is_array( $decoded ) && is_array( $decoded['designs'] ?? null ) ? $decoded['designs'] : array() as $item ) {
			if ( is_array( $item ) && ( $item['id'] ?? null ) === $id && is_array( $item['colors'] ?? null ) ) {
				$colors = array_map( static fn( mixed $color ): string => (string) ( $names[ (string) $color ] ?? $color ), $item['colors'] );
			}
		}

		return array() === $colors ? $side . ' – ' . $id : $side . ' – ' . implode( ', ', $colors );
	}

	/**
	 * Hooks the handler (logged-in users only).
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Sends the file of the current request, or an error page.
	 */
	public function handle_request(): void {
		// The nonce is verified in response() before any input is used.
		$response = $this->response( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified and every field validated in response().

		if ( 200 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}

		nocache_headers();

		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}

		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An image the server validated, sent with its type and nosniff.
		exit;
	}

	/**
	 * The response to a request: the file, or a status with a message.
	 *
	 * @param array<mixed> $input Unslashed GET data.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	public function response( array $input ): array {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			return self::failure( 403, __( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ) );
		}

		$value   = $input['version'] ?? '';
		$version = is_scalar( $value ) && 1 === preg_match( '/^[1-9]\d{0,18}$/', (string) $value ) ? (int) $value : 0;
		$slot    = is_scalar( $input['slot'] ?? null ) ? rawurldecode( (string) $input['slot'] ) : '';
		$parts   = SubmissionFiles::slot( $slot );
		$nonce   = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 0 === $version || null === $parts || '' === $nonce || false === wp_verify_nonce( $nonce, self::nonce_action( $version, $slot ) ) ) {
			return self::failure( 403, __( 'The link you followed has expired. Please try again.', 'merchboard' ) );
		}

		try {
			$row = $this->products->version( $version );
		} catch ( DatabaseException ) {
			$row = null;
		}

		$files = SubmissionFiles::decode( is_string( $row['files'] ?? null ) ? $row['files'] : null );
		$file  = match ( true ) {
			SubmissionFiles::PRINT === $parts[0] && null !== $parts[2] => $files['designs'][ $parts[2] ][ $parts[1] ] ?? null,
			SubmissionFiles::PRINT === $parts[0] => $files['print'][ $parts[1] ] ?? null,
			default => $files['mockups'][ $parts[1] ][ (string) $parts[2] ] ?? null,
		};
		$path = is_string( $file['file'] ?? null ) ? $this->files->path( $file['file'] ) : null;
		$body = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of at most 25 MB.

		if ( null === $row || ! is_array( $file ) || false === $body ) {
			return self::failure( 404, __( 'The file no longer exists.', 'merchboard' ) );
		}

		$disposition = 'inline';

		if ( SubmissionFiles::PRINT === $parts[0] ) {
			$size = is_scalar( $input['size'] ?? null ) ? rawurldecode( (string) $input['size'] ) : '';
			$view = null === $this->dpi || '' === $size ? null : $this->dpi->view( $row, (string) $parts[1] );
			$cut  = null !== $view && null !== $this->crop && isset( $view->formats[ $size ] );

			$base  = null === $view || ! $cut ? null : $this->dpi->base( $row );
			$model = null !== $view && null !== $base && ModelFrames::is_model_side( $view, $base->source );
			$frame = null !== $view && $cut ? self::frame_of( $view, $size, $row, $parts[2], $body, $model ) : null;
			$cut   = null !== $frame;

			if ( null !== $view && null !== $frame && null !== $this->crop ) {
				// A format group's file in the shape of the order line's size (ADR-115); phase 84: a phone
				// model's frame, zoomed and moved as the creator chose. The stored file stays.
				$body = $this->crop->cut_box( $body, (string) $file['mime'], (string) $file['file'], $frame );
				$mm   = $view->formats[ $size ]['width_mm'] ?? 0.0;
				$px   = $frame['width'] * $view->print_pixels()[0];

				// Step 85.6: Podbase's px, a Clear case cut out to its outline, Tough and Snap with the logo.
				if ( $model && PodbaseCatalog::SOURCE === $base->source && null !== $this->podbase ) {
					$body = $this->podbase->finish( $body, (string) $file['mime'], (string) $file['file'], $this->dpi->provider( $row ), $size, $parts[2] );
					$info = @getimagesizefromstring( $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file keeps the frame's dpi.
					$px   = false === $info ? $px : (float) $info[0];
				}

				if ( $model && $mm > 0 ) {
					// A zoomed frame has fewer pixels for the same model, so fewer dots per inch than the side.
					$body = PrintFileDpi::with_dpi( $body, (string) $file['mime'], (int) round( $px * 25.4 / $mm ) );
				}
			}

			// The side's dpi in a print file that has none (made before 2.1.0, or just cut); the stored file stays.
			$body        = null === $this->dpi ? $body : $this->dpi->apply( $body, (string) $file['mime'], $row, (string) $parts[1] );
			$name        = sanitize_file_name( sanitize_title( (string) $row['title'] ) . '-v' . (int) $row['number'] . '-' . $parts[1] . ( null === $parts[2] ? '' : '-' . $parts[2] ) . ( $cut ? '-' . sanitize_title( $size ) : '' ) . ( 'image/jpeg' === $file['mime'] ? '.jpg' : '.png' ) );
			$disposition = 'attachment; filename="' . $name . '"';
		}

		return array(
			'status'  => 200,
			'headers' => array(
				'Content-Type'           => (string) $file['mime'],
				'Content-Disposition'    => $disposition,
				'Cache-Control'          => 'private, no-store',
				'X-Content-Type-Options' => 'nosniff',
			),
			'body'    => $body,
		);
	}

	/**
	 * Where a size is cut from a format side's file: the size's shape in the
	 * middle (ADR-115) or a phone model's frame (phase 84, with the version's
	 * zoom and move). Null for a model side's file not drawn in the side's
	 * shape (made before phase 83's sides of shapes were merged): it is sent
	 * as it is.
	 *
	 * @param BaseView             $view   The side.
	 * @param string               $size   The order line's size.
	 * @param array<string, mixed> $row    The version.
	 * @param string|null          $design A colour design's id; null for the shared design.
	 * @param string               $bytes  The stored file.
	 * @param bool                 $model  Whether the side is a model side.
	 * @return array{x: float, y: float, width: float, height: float}|null
	 */
	private static function frame_of( BaseView $view, string $size, array $row, ?string $design, string $bytes, bool $model ): ?array {
		$info = $model ? @getimagesizefromstring( $bytes ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file is not cut.

		[ $width, $height ] = $view->print_pixels();

		if ( $model && ( false === $info || null === $info || $info[0] < 1 || $info[1] < 1 || abs( ( $info[0] / $info[1] ) / ( $width / $height ) - 1 ) > 0.01 ) ) {
			return null;
		}

		$decoded = json_decode( is_string( $row['design'] ?? null ) ? $row['design'] : '', true );
		$part    = is_array( $decoded ) ? $decoded : array();

		if ( null !== $design ) {
			$part = array();

			foreach ( is_array( $decoded['designs'] ?? null ) ? $decoded['designs'] : array() as $item ) {
				if ( is_array( $item ) && isset( $item['id'] ) && $design === $item['id'] ) {
					$part = $item;
				}
			}
		}

		return ModelFrames::frame( $view, $size, ModelFrames::adjustment( $part, $view->key, $size ) );
	}

	/**
	 * A failed response.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Message.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private static function failure( int $status, string $message ): array {
		return array(
			'status'  => $status,
			'headers' => array(),
			'body'    => $message,
		);
	}
}
