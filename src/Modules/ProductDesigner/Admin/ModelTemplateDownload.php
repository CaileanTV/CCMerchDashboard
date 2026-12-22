<?php
/**
 * Our own templates of a base product's phone models for the administrator.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Bases\ModelTemplates;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * `admin-post.php?action=merchboard_model_template&base=…&size=…&format=png|svg&_wpnonce=…`:
 * one model's template, or with no size a ZIP of every model's PNG and SVG
 * (phase 84, ADR-146). Order of checks: capability `merchboard_manage_designer`
 * (403) → nonce bound to the base product (403) → a model side with the
 * model (404). Each template is drawn from the stored shape (approved or
 * not; the plain outline for none), never stored. Only the administrator
 * gets them (owner's choice 2026-12-22).
 */
final class ModelTemplateDownload {

	public const ACTION = 'merchboard_model_template';

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository $bases Base products.
	 */
	public function __construct( private BaseProductRepository $bases ) {
	}

	/**
	 * Nonce action of one base product.
	 *
	 * @param int $base_id Base product.
	 */
	public static function nonce_action( int $base_id ): string {
		return self::ACTION . '_' . $base_id;
	}

	/**
	 * A template's URL; with no size the ZIP of all.
	 *
	 * @param int    $base_id Base product.
	 * @param string $size    The model; '' for the ZIP.
	 * @param string $format  `png` or `svg`.
	 */
	public static function url( int $base_id, string $size = '', string $format = 'png' ): string {
		return add_query_arg(
			array_filter(
				array(
					'action'   => self::ACTION,
					'base'     => $base_id,
					'size'     => '' === $size ? null : rawurlencode( $size ),
					'format'   => '' === $size ? null : $format,
					'_wpnonce' => wp_create_nonce( self::nonce_action( $base_id ) ),
				),
				static fn( mixed $value ): bool => null !== $value
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Hooks the handler (logged-in users only).
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Sends the template of the current request, or an error page.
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

		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A file the server drew, sent as an attachment with its type and nosniff.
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

		$value   = $input['base'] ?? '';
		$base_id = is_scalar( $value ) && 1 === preg_match( '/^[1-9]\d{0,18}$/', (string) $value ) ? (int) $value : 0;
		$nonce   = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 0 === $base_id || '' === $nonce || false === wp_verify_nonce( $nonce, self::nonce_action( $base_id ) ) ) {
			return self::failure( 403, __( 'The link you followed has expired. Please try again.', 'merchboard' ) );
		}

		try {
			$base     = $this->bases->find( $base_id );
			$provider = null === $base ? null : $this->bases->provider( $base_id );
		} catch ( DatabaseException ) {
			$base     = null;
			$provider = null;
		}

		$models = null === $base ? array() : self::models( $base );
		$shapes = ModelShapes::all( $provider );
		$size   = is_scalar( $input['size'] ?? null ) ? rawurldecode( (string) $input['size'] ) : '';
		$svg    = 'svg' === ( $input['format'] ?? '' );
		$wrap   = null !== $base && ModelShapes::wraps( $base, $provider );

		if ( null === $base || array() === $models || ( '' !== $size && ! isset( $models[ $size ] ) ) ) {
			return self::failure( 404, __( 'The file no longer exists.', 'merchboard' ) );
		}

		if ( '' !== $size ) {
			$shape = self::drawn( $shapes[ $size ] ?? null );
			$body  = $svg ? ModelTemplates::svg( $shape, $models[ $size ][0], $models[ $size ][1], $wrap ) : ModelTemplates::png( $shape, $models[ $size ][0], $models[ $size ][1], $wrap );

			return '' === $body ? self::failure( 500, __( 'The template could not be drawn.', 'merchboard' ) ) : self::file( $body, $svg ? 'image/svg+xml' : 'image/png', self::file_name( $base, $size ) . ( $svg ? '.svg' : '.png' ) );
		}

		$zip = self::zip( $base, $models, $shapes, $wrap );

		return null === $zip ? self::failure( 500, __( 'The template could not be drawn.', 'merchboard' ) ) : self::file( $zip, 'application/zip', sanitize_file_name( sanitize_title( $base->name ) . '-templates.zip' ) );
	}

	/**
	 * The print size of every model of the base product's model sides.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, array{0: float, 1: float}>
	 */
	public static function models( BaseProduct $base ): array {
		$models = array();

		foreach ( ModelFrames::sides( $base, $base->source ) as $view ) {
			foreach ( $view->formats as $size => $format ) {
				$models[ (string) $size ] ??= array( (float) $format['width_mm'], (float) $format['height_mm'] );
			}
		}

		return $models;
	}

	/**
	 * A ZIP of every model's PNG and SVG; null when it cannot be made.
	 *
	 * @param BaseProduct                                                                                                                                                                                                     $base   Base product.
	 * @param array<string, array{0: float, 1: float}>                                                                                                                                                                        $models Print sizes.
	 * @param array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}> $shapes Stored shapes.
	 * @param bool                                                                                                                                                                                                            $wrap Whether the print wraps around the edges.
	 */
	private static function zip( BaseProduct $base, array $models, array $shapes, bool $wrap ): ?string {
		if ( ! class_exists( \ZipArchive::class ) ) {
			return null;
		}

		$path = DesignerFiles::temporary_path( 'merchboard-templates' );
		$zip  = new \ZipArchive();

		if ( '' === $path || true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return null;
		}

		$names = array();

		foreach ( $models as $size => [ $width_mm, $height_mm ] ) {
			$shape = self::drawn( $shapes[ $size ] ?? null );
			$name  = self::file_name( $base, $size );
			// Two models whose names become one file name keep both.
			$name           = isset( $names[ $name ] ) ? $name . '-' . ( count( $names ) + 1 ) : $name;
			$names[ $name ] = true;
			$png            = ModelTemplates::png( $shape, $width_mm, $height_mm, $wrap );

			if ( '' !== $png ) {
				$zip->addFromString( $name . '.png', $png );
			}

			$zip->addFromString( $name . '.svg', ModelTemplates::svg( $shape, $width_mm, $height_mm, $wrap ) );
		}

		$zip->close();
		$body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own temporary file.
		wp_delete_file( $path );

		return false === $body ? null : $body;
	}

	/**
	 * What a template draws of a stored shape.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}|null $shape Stored shape.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}|null
	 */
	private static function drawn( ?array $shape ): ?array {
		return null === $shape ? null : ModelShapes::drawn( $shape );
	}

	/**
	 * A template's file name without extension, e.g. `tough-cases-iphone-16-pro`.
	 *
	 * @param BaseProduct $base Base product.
	 * @param string      $size The model.
	 */
	private static function file_name( BaseProduct $base, string $size ): string {
		return sanitize_file_name( sanitize_title( $base->name ) . '-' . sanitize_title( $size ) );
	}

	/**
	 * A file as an attachment.
	 *
	 * @param string $body Bytes.
	 * @param string $mime Type.
	 * @param string $name File name.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private static function file( string $body, string $mime, string $name ): array {
		return array(
			'status'  => 200,
			'headers' => array(
				'Content-Type'           => $mime,
				'Content-Disposition'    => 'attachment; filename="' . $name . '"',
				'Cache-Control'          => 'private, no-store',
				'X-Content-Type-Options' => 'nosniff',
			),
			'body'    => $body,
		);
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
