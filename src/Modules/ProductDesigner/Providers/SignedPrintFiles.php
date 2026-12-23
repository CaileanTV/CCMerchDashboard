<?php
/**
 * Short-lived signed URLs of print files for Printful.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerVersionFiles;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Designs\ColorDesigns;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileCrop;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileDpi;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-081 pkt. 4: Printful's mockup generator fetches the print file from a
 * public URL. `GET /merchboard/v1/designer-print/{version}/{side}?expires=…&signature=…`
 * answers without a login only with a valid HMAC (own key domain, derived
 * from the site's auth salt) that has not expired (at most one hour), and
 * only the print file of a draft (the creator's preview), pending or
 * approved version. The answer is the
 * image itself (a PNG, a JPEG on a flat side) with `no-store` and
 * `nosniff`; anything else is 404 without telling why. Phase 86
 * (ADR-150): with a signed `size`, a phone model's frame of a model side,
 * zoomed and moved as the creator chose, as Printful's variant takes it.
 */
class SignedPrintFiles {

	/**
	 * The side, with `.<id>` for a colour design's print file (ADR-096). Never
	 * `@`: WordPress matches routes with `@` as the pattern's delimiter, so a
	 * route with `@` never matched (1.7.0 to 1.7.5, found 2026-11-08).
	 */
	public const ROUTE = '/designer-print/(?P<version>[1-9][0-9]{0,18})/(?P<side>[a-z0-9][a-z0-9-]{0,31}(?:\.d[1-9][0-9]?)?)';

	/**
	 * What stands between the side and a colour design's id in the URL.
	 */
	private const DESIGN = '.';

	public const TTL = 3600;

	private const MATCHED = '/merchboard/v1' . self::ROUTE;

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository $products Designer products.
	 * @param DesignerFiles             $files    Files.
	 * @param PrintFileDpi|null         $dpi      The side's dpi in old print files; null to send them as they are.
	 * @param PrintFileCrop|null        $crop     Cuts a model's frame; null to send the whole side.
	 */
	public function __construct( private DesignerProductRepository $products, private DesignerFiles $files, private ?PrintFileDpi $dpi = null, private ?PrintFileCrop $crop = null ) {
	}

	/**
	 * A signed URL of a version's print file, valid for an hour.
	 *
	 * @param int      $version_id Version.
	 * @param string   $side       Side.
	 * @param int|null $now        Now (tests).
	 * @param string   $design     A colour design's id; '' for the shared design (ADR-096).
	 * @param string   $size       A phone model on a model side: its frame only (phase 86); '' for the side.
	 */
	public static function url( int $version_id, string $side, ?int $now = null, string $design = '', string $size = '' ): string {
		$expires = ( $now ?? time() ) + self::TTL;
		$side    = '' === $design ? $side : $side . self::DESIGN . $design;

		return add_query_arg(
			array_merge(
				array(
					'expires'   => $expires,
					'signature' => self::signature( $version_id, $side, $expires, $size ),
				),
				'' === $size ? array() : array( 'size' => rawurlencode( $size ) )
			),
			rest_url( 'merchboard/v1/designer-print/' . $version_id . '/' . $side )
		);
	}

	/**
	 * Whether a signature is valid now.
	 *
	 * @param int      $version_id Version.
	 * @param string   $side       Side.
	 * @param int      $expires    Expiry (Unix time).
	 * @param string   $signature  Signature.
	 * @param int|null $now        Now (tests).
	 * @param string   $size       The model the URL was signed for; '' for the side.
	 */
	public static function valid( int $version_id, string $side, int $expires, string $signature, ?int $now = null, string $size = '' ): bool {
		$now ??= time();

		return $expires >= $now && $expires <= $now + self::TTL && hash_equals( self::signature( $version_id, $side, $expires, $size ), $signature );
	}

	/**
	 * Registers the public route and its binary answer.
	 */
	public function register_routes(): void {
		register_rest_route(
			'merchboard/v1',
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'serve' ),
				// Public by design: the signature is the authorization (ADR-081 pkt. 4).
				'permission_callback' => '__return_true',
				'args'                => array(),
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'send' ), 10, 2 );
	}

	/**
	 * The print file, or 404.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function serve( WP_REST_Request $request ): WP_REST_Response {
		$version   = (int) $request->get_param( 'version' );
		$side      = (string) $request->get_param( 'side' );
		$expires   = $request->get_param( 'expires' );
		$signature = $request->get_param( 'signature' );
		$size      = $request->get_param( 'size' );
		$size      = is_string( $size ) ? rawurldecode( $size ) : '';
		$missing   = new WP_REST_Response( array( 'code' => 'merchboard_not_found' ), 404 );

		if ( ! is_numeric( $expires ) || ! is_string( $signature ) || ! self::valid( $version, $side, (int) $expires, $signature, null, $size ) ) {
			return $missing;
		}

		try {
			$row = $this->products->version( $version );
		} catch ( DatabaseException ) {
			return $missing;
		}

		if ( null === $row || ! in_array( $row['status'], array( DesignerProductRepository::DRAFT, DesignerProductRepository::PENDING, DesignerProductRepository::APPROVED ), true ) ) {
			return $missing;
		}

		[ $key, $design ] = array_pad( explode( self::DESIGN, $side, 2 ), 2, ColorDesigns::SHARED );
		$file             = SubmissionFiles::prints( SubmissionFiles::decode( is_string( $row['files'] ) ? $row['files'] : null ) )[ $design ][ $key ] ?? null;
		$path             = is_string( $file['file'] ?? null ) ? $this->files->path( $file['file'] ) : null;
		$body             = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of at most 25 MB.

		if ( false === $body ) {
			return $missing;
		}

		$mime = 'image/jpeg' === ( $file['mime'] ?? '' ) ? 'image/jpeg' : 'image/png';
		$body = '' === $size ? $body : $this->model_frame( $body, $mime, (string) $file['file'], $row, $key, $design, $size );

		if ( null === $body ) {
			return $missing;
		}

		// The side's dpi in a print file that has none (made before 2.1.0); the stored file stays.
		$body     = null === $this->dpi ? $body : $this->dpi->apply( $body, $mime, $row, $key );
		$response = new WP_REST_Response( $body, 200 );
		$response->set_headers(
			array(
				'Content-Type'           => $mime,
				'Cache-Control'          => 'private, no-store',
				'X-Content-Type-Options' => 'nosniff',
			)
		);

		return $response;
	}

	/**
	 * A phone model's frame of a model side's file, zoomed and moved as the
	 * creator chose, with the frame's own dpi; a file drawn before the sides
	 * were merged (not in the side's shape) is sent whole, as for an order
	 * line (DesignerVersionFiles). Null when the side has no such model.
	 *
	 * @param string               $bytes  The stored file.
	 * @param string               $mime   Its type.
	 * @param string               $name   Its stored name.
	 * @param array<string, mixed> $row    The version.
	 * @param string               $key    The side.
	 * @param string               $design A colour design's id; SHARED for the shared design.
	 * @param string               $size   The model.
	 */
	private function model_frame( string $bytes, string $mime, string $name, array $row, string $key, string $design, string $size ): ?string {
		$view = null === $this->dpi ? null : $this->dpi->view( $row, $key );
		$base = null === $view ? null : $this->dpi->base( $row );

		if ( null === $view || null === $base || null === $this->crop || ! isset( $view->formats[ $size ] ) || ! ModelFrames::is_model_side( $view, $base->source ) ) {
			return null;
		}

		$frame = DesignerVersionFiles::frame_of( $view, $size, $row, ColorDesigns::SHARED === $design ? null : $design, $bytes, true );
		$mm    = $view->formats[ $size ]['width_mm'];

		if ( null === $frame ) {
			return $bytes;
		}

		// A zoomed frame has fewer pixels for the same model, so fewer dots per inch than the side.
		return PrintFileDpi::with_dpi( $this->crop->cut_box( $bytes, $mime, $name, $frame ), $mime, (int) max( 1, round( $frame['width'] * $view->print_pixels()[0] * 25.4 / max( 1.0, $mm ) ) ) );
	}

	/**
	 * `rest_pre_serve_request`: sends a print file as the image itself.
	 *
	 * @param mixed $served Whether it was already served.
	 * @param mixed $result The response.
	 */
	public function send( mixed $served, mixed $result ): bool {
		$served = (bool) $served;

		if ( $served || ! $result instanceof WP_REST_Response || 200 !== $result->get_status() || self::MATCHED !== $result->get_matched_route() || ! in_array( $result->get_headers()['Content-Type'] ?? null, array( 'image/png', 'image/jpeg' ), true ) ) {
			return $served;
		}

		$body = $result->get_data();

		if ( ! is_string( $body ) ) {
			return $served;
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A print file the server stored, sent as an image with nosniff.

		return true;
	}

	/**
	 * The HMAC of a URL.
	 *
	 * @param int    $version_id Version.
	 * @param string $side       Side.
	 * @param int    $expires    Expiry.
	 * @param string $size       A model's frame; '' for the side (the signature it always had).
	 */
	private static function signature( int $version_id, string $side, int $expires, string $size = '' ): string {
		return hash_hmac( 'sha256', 'merchboard-designer-print-v1|' . $version_id . '|' . $side . '|' . $expires . ( '' === $size ? '' : '|size|' . $size ), hash( 'sha256', 'merchboard-designer-print|' . wp_salt( 'auth' ), true ) );
	}
}
