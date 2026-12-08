<?php
/**
 * The administrator's answers to product wishes.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishes;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * `admin-post.php` forms of the "Product wishes" tab (phase 75, ADR-135):
 * the capability, then a nonce per action and wish, then one step. The
 * wish's image is sent the same way (GET), as the image itself with
 * `nosniff` and `no-store`; never a public URL.
 */
final class ProductWishActions {

	public const ANSWER  = 'merchboard_product_wish_answer';
	public const GROUP   = 'merchboard_product_wish_group';
	public const UNGROUP = 'merchboard_product_wish_ungroup';
	public const IMAGE   = 'merchboard_product_wish_image';

	private const ACTIONS = array( self::ANSWER, self::GROUP, self::UNGROUP );

	/**
	 * Constructor.
	 *
	 * @param ProductWishes $wishes The rules.
	 * @param Logger        $logger Technical log.
	 */
	public function __construct( private ProductWishes $wishes, private Logger $logger ) {
	}

	/**
	 * The nonce action of a step on one wish.
	 *
	 * @param string $action One of the actions.
	 * @param int    $id     Wish.
	 */
	public static function nonce_action( string $action, int $id ): string {
		return $action . '_' . $id;
	}

	/**
	 * The URL of a wish's image for an administrator.
	 *
	 * @param int $id Wish.
	 */
	public static function image_url( int $id ): string {
		return add_query_arg(
			array(
				'action'   => self::IMAGE,
				'wish'     => $id,
				'_wpnonce' => wp_create_nonce( self::nonce_action( self::IMAGE, $id ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Registers the handlers (logged-in users only).
	 */
	public function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'handle_request' ) );
		}

		add_action( 'admin_post_' . self::IMAGE, array( $this, 'handle_image' ) );
	}

	/**
	 * WordPress entry point of the forms.
	 */
	public function handle_request(): void {
		wp_safe_redirect( $this->process( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified and every field sanitized in process().
		exit;
	}

	/**
	 * WordPress entry point of the image.
	 */
	public function handle_image(): void {
		// The nonce is verified in image() before any input is used.
		$response = $this->image( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified and every field validated in image().

		if ( 200 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}

		nocache_headers();

		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}

		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An image the server validated when it was sent, with its type and nosniff.
		exit;
	}

	/**
	 * Does the form's step.
	 *
	 * @param array<mixed> $input Unslashed request data.
	 * @return string Redirect URL.
	 */
	public function process( array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$action = self::scalar( $input, 'action' );
		$id     = absint( self::scalar( $input, 'wish' ) );
		$nonce  = self::scalar( $input, '_wpnonce' );

		if ( ! in_array( $action, self::ACTIONS, true ) || '' === $nonce || false === wp_verify_nonce( $nonce, self::nonce_action( $action, $id ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		try {
			match ( $action ) {
				self::ANSWER => $this->wishes->answer( $id, sanitize_key( self::scalar( $input, 'status' ) ), self::scalar( $input, 'note' ), absint( self::scalar( $input, 'base_id' ) ) ),
				self::GROUP  => $this->wishes->group( $id, absint( self::scalar( $input, 'into' ) ) ),
				default      => $this->wishes->ungroup( $id ),
			};

			return self::result(
				match ( $action ) {
				self::ANSWER => 'answered',
				self::GROUP  => 'grouped',
				default      => 'ungrouped',
				}
			);
		} catch ( DesignerException $e ) {
			return self::result( $e->reason() );
		} catch ( Throwable $e ) {
			$this->logger->error(
				'A step of a product wish failed.',
				array_merge(
					$e instanceof DatabaseException ? $e->context() : array(),
					array(
						'wish_id'   => $id,
						'exception' => $e::class,
					)
				)
			);

			return self::result( 'error' );
		}
	}

	/**
	 * The response to an image request: the image, or a status with a message.
	 *
	 * @param array<mixed> $input Unslashed GET data.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	public function image( array $input ): array {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			return self::failure( 403, __( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ) );
		}

		$value = $input['wish'] ?? '';
		$id    = is_scalar( $value ) && 1 === preg_match( '/^[1-9]\d{0,18}$/', (string) $value ) ? (int) $value : 0;
		$nonce = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 0 === $id || '' === $nonce || false === wp_verify_nonce( $nonce, self::nonce_action( self::IMAGE, $id ) ) ) {
			return self::failure( 403, __( 'The link you followed has expired. Please try again.', 'merchboard' ) );
		}

		try {
			$image = $this->wishes->image( $id );
		} catch ( DatabaseException ) {
			$image = null;
		}

		$body = null === $image ? false : file_get_contents( $image['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of at most 25 MB.

		if ( null === $image || false === $body ) {
			return self::failure( 404, __( 'The file no longer exists.', 'merchboard' ) );
		}

		return array(
			'status'  => 200,
			'headers' => array(
				'Content-Type'           => $image['mime'],
				'Content-Disposition'    => 'inline',
				'Cache-Control'          => 'private, no-store',
				'X-Content-Type-Options' => 'nosniff',
			),
			'body'    => $body,
		);
	}

	/**
	 * The tab with an outcome code.
	 *
	 * @param string $code Outcome code.
	 */
	private static function result( string $code ): string {
		return ProductWishesPage::url( array( ProductWishesPage::RESULT_ARG => $code ) );
	}

	/**
	 * A failed image response.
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

	/**
	 * A scalar request value as a string ('' otherwise).
	 *
	 * @param array<mixed> $input Request data.
	 * @param string       $key   Key.
	 */
	private static function scalar( array $input, string $key ): string {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
	}
}
