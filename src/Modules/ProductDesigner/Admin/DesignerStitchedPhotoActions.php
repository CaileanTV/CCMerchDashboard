<?php
/**
 * Form handler of the administrator's stitched image.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedPhotos;

defined( 'ABSPATH' ) || exit;

/**
 * `admin-post.php?action=merchboard_designer_stitched_photo&version=<id>`
 * (ADR-127): the administrator's image of an embroidered `side` in a
 * `color`, as the file `photo`. The version and the nonce are in the URL, so
 * a request PHP dropped for its size can still be answered. Capability
 * `merchboard_manage_designer` first, then the nonce bound to the version;
 * Post/Redirect/Get to Designs with a result code.
 */
final class DesignerStitchedPhotoActions {

	public const ACTION = 'merchboard_designer_stitched_photo';

	/**
	 * Result code of a stored image.
	 */
	public const DONE = 'stitched_photo';

	/**
	 * Constructor.
	 *
	 * @param DesignerStitchedPhotos $photos The images.
	 * @param Logger                 $logger Technical log.
	 */
	public function __construct( private DesignerStitchedPhotos $photos, private Logger $logger ) {
	}

	/**
	 * Nonce action of one version.
	 *
	 * @param int $version_id Version.
	 */
	public static function nonce_action( int $version_id ): string {
		return self::ACTION . '_' . $version_id;
	}

	/**
	 * The form's URL for a version.
	 *
	 * @param int $version_id Version.
	 */
	public static function url( int $version_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::ACTION,
					'version' => $version_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::nonce_action( $version_id )
		);
	}

	/**
	 * Hooks the handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Handles the request and redirects.
	 */
	public function handle_request(): void {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		$upload = isset( $_FILES['photo'] ) && is_array( $_FILES['photo'] ) ? $_FILES['photo'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in handle(); DesignerFiles validates the file.

		// The nonce is verified in handle() before any input is used.
		wp_safe_redirect( $this->handle( wp_unslash( $_GET ), wp_unslash( $_POST ), $upload, $length ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in handle(); side and colour are checked against the version.
		exit;
	}

	/**
	 * Handles the form.
	 *
	 * @param array<mixed> $query  Unslashed query (version, nonce).
	 * @param array<mixed> $input  Unslashed POST data (side, color).
	 * @param array<mixed> $upload The file.
	 * @param int          $length The request's length.
	 * @return string Redirect URL.
	 */
	public function handle( array $query, array $input, array $upload, int $length = 0 ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$text    = static fn( array $from, string $key ): string => is_string( $from[ $key ] ?? null ) ? $from[ $key ] : '';
		$version = 1 === preg_match( '/^[1-9]\d{0,18}$/', $text( $query, 'version' ) ) ? (int) $text( $query, 'version' ) : 0;

		if ( 0 === $version || 1 !== wp_verify_nonce( $text( $query, '_wpnonce' ), self::nonce_action( $version ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		// PHP drops a request larger than post_max_size: nothing arrives but the URL.
		if ( array() === $upload && array() === $input && $length > 0 ) {
			return DesignsPage::url( DesignerException::FILE_TOO_LARGE );
		}

		try {
			$this->photos->replace( $version, $text( $input, 'side' ), $text( $input, 'color' ), $upload );

			return DesignsPage::url( self::DONE );
		} catch ( DesignerException $e ) {
			return DesignsPage::url( $e->reason() );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'A stitched image could not be stored.', array_merge( $e->context(), array( 'version_id' => $version ) ) );

			return DesignsPage::url( 'error' );
		}
	}
}
