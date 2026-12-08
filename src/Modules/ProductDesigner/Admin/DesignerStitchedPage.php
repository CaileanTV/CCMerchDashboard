<?php
/**
 * Merch Dashboard → Proposals → Embroidery images.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\Admin\Approvals\ApprovalTab;
use MerchBoard\Modules\Admin\Approvals\ApprovalsPage;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedRefresh;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-128 (phase 68): Gelato's stitched images for the embroidered designer
 * products in the shop, a tab on "Proposals" (everything the administrator
 * decides about, the owner's choice 2026-11-02). Only embroidered Gelato
 * products are listed; printed products and posters never are.
 *
 * - "Get stitched images" queues one product, "Update all products" every
 *   supported one; the images go straight onto the product (the owner's
 *   choice), "Undo" puts the images from before back.
 * - The tab's number is the products whose last fetch failed.
 *
 * Every handler checks `merchboard_manage_designer` first, then a nonce
 * bound to the product (or to "all"). Gelato is named here: the page is for
 * the administrator only.
 */
final class DesignerStitchedPage {

	public const TAB = 'stitched';

	public const ACTION = 'merchboard_designer_stitched';

	public const RESULT_ARG = 'merchboard_stitched_result';

	private const ALL = 'all';

	/**
	 * Constructor.
	 *
	 * @param DesignerStitchedRefresh $refresh  Gelato's stitched images.
	 * @param CreatorRepository       $creators Creators.
	 * @param Logger                  $logger   Technical log.
	 */
	public function __construct(
		private DesignerStitchedRefresh $refresh,
		private CreatorRepository $creators,
		private Logger $logger
	) {
	}

	/**
	 * Hooks the handler (logged-in users only).
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * The tab's URL.
	 *
	 * @param string $result Outcome code.
	 */
	public static function url( string $result = '' ): string {
		return ApprovalsPage::url( self::TAB, '' === $result ? array() : array( self::RESULT_ARG => $result ) );
	}

	/**
	 * Nonce action of a product, or of "Update all" (0).
	 *
	 * @param int $product Designer product; 0 for all.
	 */
	public static function nonce_action( int $product ): string {
		return self::ACTION . '_' . ( 0 === $product ? self::ALL : (string) $product );
	}

	/**
	 * The tab on "Merch Dashboard → Proposals", with the number of products
	 * whose last fetch failed.
	 */
	public function approval_tab(): ApprovalTab {
		return new ApprovalTab( self::TAB, __( 'Embroidery images', 'merchboard' ), Capabilities::MANAGE_DESIGNER, fn(): int => $this->failed(), fn() => $this->render() );
	}

	/**
	 * How many products' last fetch failed; 0 when they cannot be read.
	 */
	public function failed(): int {
		try {
			return count( array_filter( $this->refresh->overview(), static fn( array $row ): bool => DesignerStitchedRefresh::FAILED === $row['state'] ) );
		} catch ( DatabaseException ) {
			return 0;
		}
	}

	/**
	 * Message and notice type for an outcome code; null for unknown codes.
	 *
	 * @param string $code Outcome code.
	 * @return array{0: string, 1: string}|null
	 */
	public static function result_message( string $code ): ?array {
		return match ( $code ) {
			'queued'                                => array( __( 'Gelato\'s stitched images are on their way. They are put on the product in a few minutes; reload the page to see the state.', 'merchboard' ), 'success' ),
			'queued_all'                            => array( __( 'Every supported product gets Gelato\'s stitched images, one at a time. It can take a while; reload the page to see the state.', 'merchboard' ), 'success' ),
			'reverted'                              => array( __( 'The images from before are back in the shop.', 'merchboard' ), 'success' ),
			DesignerException::PREVIEW_UNAVAILABLE  => array( __( 'Gelato\'s stitched images cannot be fetched for this product: Gelato is not connected, the setting is off, or the design is not supported.', 'merchboard' ), 'error' ),
			DesignerException::DESIGN_BUSY          => array( __( 'The product is being changed or is already waiting for Gelato. Try again in a minute.', 'merchboard' ), 'error' ),
			DesignerException::DESIGN_STALE         => array( __( 'There is nothing to undo for the version in the shop.', 'merchboard' ), 'error' ),
			DesignerException::NOT_LIVE             => array( __( 'The product is no longer in the shop.', 'merchboard' ), 'error' ),
			DesignerException::NOT_AUTHORIZED       => array( __( 'You are not allowed to manage the product designer.', 'merchboard' ), 'error' ),
			'error'                                 => array( __( 'A technical error occurred. Nothing was changed; try again or check the log.', 'merchboard' ), 'error' ),
			default                                 => null,
		};
	}

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$code   = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = self::result_message( $code );

		if ( null !== $notice ) {
			echo '<div class="notice notice-' . esc_attr( $notice[1] ) . '"><p>' . esc_html( $notice[0] ) . '</p></div>';
		}

		try {
			$rows = $this->refresh->overview();
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The embroidered products could not be read.', $e->context() );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The products could not be read. Try again or check the log.', 'merchboard' ) . '</p></div>';

			return;
		}

		echo '<p>' . esc_html__( 'Embroidered products in the shop can get Gelato\'s own stitched images: the product with the embroidery as it is sewn, and the embroidery alone as the extra image of each colour. They come from a draft order made to CCMerch that is never placed and is deleted right after. The images go straight onto the product, also over images put in by hand; "Undo" puts the images from before back. Only embroidered products are changed.', 'merchboard' ) . '</p>';

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'There are no embroidered Gelato products in the shop.', 'merchboard' ) . '</p>';

			return;
		}

		if ( array() !== array_filter( $rows, static fn( array $row ): bool => $row['supported'] ) ) {
			echo '<p>';
			$this->form( 0, 'all', __( 'Update all products', 'merchboard' ), 'button-primary' );
			echo '</p>';
		}

		echo '<style>.merchboard-stitched td{vertical-align:top}.merchboard-stitched img{width:72px;height:72px;object-fit:contain;border:1px solid #dcdcde;border-radius:4px}.merchboard-stitched form{display:inline}</style>';
		echo '<table class="widefat striped merchboard-stitched"><thead><tr><th scope="col">' . esc_html__( 'Image', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Product', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'State', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'merchboard' ) . '</th></tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$this->render_row( $row );
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders one product.
	 *
	 * @param array{product: int, creator_id: int, wc_product_id: int, version_id: int, title: string, supported: bool, state: string, at: int, error: string, undo: bool} $row Product.
	 */
	private function render_row( array $row ): void {
		$creator = $this->creators->find( $row['creator_id'] );
		$edit    = get_edit_post_link( $row['wc_product_id'] );
		$image   = get_the_post_thumbnail_url( $row['wc_product_id'], 'thumbnail' );
		$busy    = in_array( $row['state'], array( DesignerStitchedRefresh::QUEUED, DesignerStitchedRefresh::WAITING ), true );

		echo '<tr><td>' . ( is_string( $image ) ? '<img src="' . esc_url( $image ) . '" alt="" loading="lazy">' : '' ) . '</td><td><strong>';
		echo is_string( $edit ) ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $row['title'] ) . '</a>' : esc_html( $row['title'] );
		echo '</strong><br><span class="description">' . esc_html( null === $creator ? '' : $creator->display_name ) . '</span></td><td>';
		echo esc_html( self::state_label( $row ) );

		$when = $row['at'] > 0 && '' !== $row['state'] ? wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $row['at'] ) : false;

		if ( is_string( $when ) ) {
			echo '<br><span class="description">' . esc_html( $when ) . '</span>';
		}

		echo '</td><td>';

		if ( $row['supported'] && ! $busy ) {
			$this->form( $row['product'], 'fetch', DesignerStitchedRefresh::DONE === $row['state'] ? __( 'Get stitched images again', 'merchboard' ) : __( 'Get stitched images', 'merchboard' ), '' );
		}

		if ( $row['undo'] && ! $busy ) {
			echo ' ';
			$this->form( $row['product'], 'revert', __( 'Undo: images from before back', 'merchboard' ), '' );
		}

		echo '</td></tr>';
	}

	/**
	 * A row's state as text.
	 *
	 * @param array{supported: bool, state: string, error: string} $row Product.
	 */
	private static function state_label( array $row ): string {
		if ( ! $row['supported'] ) {
			return __( 'Not supported: Gelato\'s images need every side of the design to be embroidered', 'merchboard' );
		}

		return match ( $row['state'] ) {
			DesignerStitchedRefresh::QUEUED      => __( 'Waiting to be sent to Gelato', 'merchboard' ),
			DesignerStitchedRefresh::WAITING     => __( 'Waiting for Gelato\'s images', 'merchboard' ),
			DesignerStitchedRefresh::DONE        => __( 'Gelato\'s stitched images are in the shop', 'merchboard' ),
			DesignerStitchedRefresh::UNSUPPORTED => __( 'Not supported: Gelato\'s images need every side of the design to be embroidered', 'merchboard' ),
			DesignerStitchedRefresh::FAILED      => match ( $row['error'] ) {
				'timeout'     => __( 'Failed: Gelato did not make the images in time', 'merchboard' ),
				'stale'       => __( 'Failed: a new version went into the shop meanwhile', 'merchboard' ),
				'unavailable' => __( 'Failed: Gelato is not connected or the setting is off', 'merchboard' ),
				default       => sprintf(
					/* translators: %s: technical reason. */
					__( 'Failed (%s); see the log', 'merchboard' ),
					'' === $row['error'] ? 'error' : $row['error']
				),
			},
			default                              => __( 'Our own images', 'merchboard' ),
		};
	}

	/**
	 * One action's form.
	 *
	 * @param int    $product Designer product; 0 for all.
	 * @param string $action  fetch, revert or all.
	 * @param string $label   Button text.
	 * @param string $style   Extra button class.
	 */
	private function form( int $product, string $action, string $label, string $style ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="product" value="' . esc_attr( 0 === $product ? self::ALL : (string) $product ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::nonce_action( $product ) ) ) . '">';
		echo '<button type="submit" class="button ' . esc_attr( $style ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Handles an action and redirects.
	 */
	public function handle(): void {
		// The nonce is verified in decide() before any input is used.
		wp_safe_redirect( $this->decide( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in decide(); only an id and a choice are read.
		exit;
	}

	/**
	 * Handles an action.
	 *
	 * @param array<mixed> $input Unslashed POST data.
	 * @return string Redirect URL.
	 */
	public function decide( array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$raw     = is_string( $input['product'] ?? null ) ? $input['product'] : '';
		$product = 1 === preg_match( '/^[1-9]\d{0,18}$/', $raw ) ? (int) $raw : 0;
		$nonce   = is_string( $input['_wpnonce'] ?? null ) ? $input['_wpnonce'] : '';
		$do      = is_string( $input['do'] ?? null ) ? $input['do'] : '';

		if ( ( 0 === $product && self::ALL !== $raw ) || false === wp_verify_nonce( $nonce, self::nonce_action( $product ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		try {
			if ( 0 === $product ) {
				if ( 'all' !== $do ) {
					return self::url( 'error' );
				}

				$this->refresh->request_all();

				return self::url( 'queued_all' );
			}

			switch ( $do ) {
				case 'fetch':
					$this->refresh->request( $product );

					return self::url( 'queued' );
				case 'revert':
					$this->refresh->revert( $product );

					return self::url( 'reverted' );
				default:
					return self::url( 'error' );
			}
		} catch ( DesignerException $e ) {
			return self::url( $e->reason() );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'An action on Gelato\'s stitched images failed.', array_merge( $e->context(), array( 'design_product_id' => $product ) ) );

			return self::url( 'error' );
		}
	}
}
