<?php
/**
 * The administrator's browser makes the pictures of the blank products
 * (phase 65): the job and the upload, answered in JSON.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\DesignerException;

defined( 'ABSPATH' ) || exit;

/**
 * `admin-post.php?action=merchboard_blank_job&base=<id>` sends what to draw;
 * `…_blank_upload` keeps one picture (POST `key`, `version`, `file`). Both
 * need the designer's capability and the base product's nonce.
 */
final class BlankImagesActions {

	public const ACTION_JOB = 'merchboard_blank_job';

	public const ACTION_UPLOAD = 'merchboard_blank_upload';

	/**
	 * Constructor.
	 *
	 * @param BlankImages $images The pictures.
	 * @param Logger      $logger Logger.
	 */
	public function __construct( private BlankImages $images, private Logger $logger ) {
	}

	/**
	 * Hooks the handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION_JOB, array( $this, 'handle_job' ) );
		add_action( 'admin_post_' . self::ACTION_UPLOAD, array( $this, 'handle_upload' ) );
	}

	/**
	 * Nonce action of a base product's pictures.
	 *
	 * @param int $base_id Base product.
	 */
	public static function nonce_action( int $base_id ): string {
		return self::ACTION_UPLOAD . '_' . $base_id;
	}

	/**
	 * The URLs the browser calls for a base product.
	 *
	 * @param int $base_id Base product.
	 * @return array{job: string, upload: string}
	 */
	public static function urls( int $base_id ): array {
		$args = array(
			'base'     => $base_id,
			'_wpnonce' => wp_create_nonce( self::nonce_action( $base_id ) ),
		);

		return array(
			'job'    => add_query_arg( array_merge( $args, array( 'action' => self::ACTION_JOB ) ), admin_url( 'admin-post.php' ) ),
			'upload' => add_query_arg( array_merge( $args, array( 'action' => self::ACTION_UPLOAD ) ), admin_url( 'admin-post.php' ) ),
		);
	}

	/**
	 * Sends a base product's job as JSON.
	 */
	public function handle_job(): void {
		$base = $this->base( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in base(); only an id is read.

		try {
			wp_send_json_success( $this->images->job( $base ) );
		} catch ( DesignerException $e ) {
			wp_send_json_error( array( 'reason' => $e->reason() ), 409 );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The pictures of a blank product could not be read.', array_merge( $e->context(), array( 'base_id' => $base ) ) );
			wp_send_json_error( array( 'reason' => 'error' ), 500 );
		}
	}

	/**
	 * Keeps one picture the browser drew and answers in JSON.
	 */
	public function handle_upload(): void {
		$base   = $this->base( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in base(); only an id is read.
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;

		// PHP drops a request larger than post_max_size: nothing arrives but the URL.
		if ( array() === $_FILES && array() === $_POST && $length > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only whether anything arrived.
			wp_send_json_error( array( 'reason' => DesignerException::FILE_TOO_LARGE ), 413 );
		}

		$key     = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in base().
		$version = isset( $_POST['version'] ) && is_string( $_POST['version'] ) ? absint( $_POST['version'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in base().
		$upload  = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in base(); DesignerFiles validates the file.

		try {
			$this->images->store( $base, $key, $version, $upload );
			wp_send_json_success();
		} catch ( DesignerException $e ) {
			wp_send_json_error( array( 'reason' => $e->reason() ), 422 );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'A picture of a blank product could not be kept.', array_merge( $e->context(), array( 'base_id' => $base ) ) );
			wp_send_json_error( array( 'reason' => 'error' ), 500 );
		}
	}

	/**
	 * The base product of a request, after the capability and its nonce.
	 *
	 * @param array<mixed> $input Unslashed input.
	 */
	private function base( array $input ): int {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$base  = is_string( $input['base'] ?? null ) && 1 === preg_match( '/^[1-9]\d{0,18}$/', $input['base'] ) ? (int) $input['base'] : 0;
		$nonce = is_string( $input['_wpnonce'] ?? null ) ? $input['_wpnonce'] : '';

		if ( 0 === $base || false === wp_verify_nonce( $nonce, self::nonce_action( $base ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		return $base;
	}
}
