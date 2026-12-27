<?php
/**
 * Taking a creator off the website and back, on the creator's page.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\Creators\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\GoLive\GoLiveException;
use MerchBoard\Modules\Creators\GoLive\GoLiveRequests;

defined( 'ABSPATH' ) || exit;

/**
 * The section "On the website" (phase 92, ADR-156): what is hidden, a note to
 * the creator and "Take off the website", or "Put back on the website" for a
 * creator who is off it. POST only; capability → nonce bound to the creator →
 * GoLiveRequests. Post/Redirect/Get with a whitelisted notice.
 */
final class CreatorOfflineSection {

	public const ACTION = 'merchboard_creator_website';

	public const RESULT_ARG = 'merchboard_website_result';

	/**
	 * The section's anchor on the creator's page.
	 */
	public const ANCHOR = 'merchboard-website';

	/**
	 * Filter: what of a creator customers see now, `products` (int) and `code`
	 * (string, '' for none); default an empty array, creator id.
	 */
	public const PRESENCE = 'merchboard_creator_shop_presence';

	/**
	 * Constructor.
	 *
	 * @param GoLiveRequests $service Decisions.
	 * @param Logger         $logger  Technical log.
	 */
	public function __construct( private GoLiveRequests $service, private Logger $logger ) {
	}

	/**
	 * Registers the section and the form handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'merchboard_creators_edit_sections', array( $this, 'render' ), 5 );
	}

	/**
	 * The nonce action of one creator.
	 *
	 * @param int $creator_id Creator.
	 */
	public static function nonce_action( int $creator_id ): string {
		return self::ACTION . '_' . $creator_id;
	}

	/**
	 * WordPress entry point.
	 */
	public function handle_request(): void {
		wp_safe_redirect( $this->process( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in process(); every field sanitized there or in GoLiveRequests.
		exit;
	}

	/**
	 * Takes the creator of the form off the website, or puts them back.
	 *
	 * @param array<mixed> $input Unslashed request data.
	 * @return string Redirect URL.
	 */
	public function process( array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_CREATORS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage creators.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$text       = static fn( string $key ): string => is_scalar( $input[ $key ] ?? null ) ? (string) $input[ $key ] : '';
		$creator_id = absint( $text( 'creator_id' ) );

		if ( false === wp_verify_nonce( $text( '_wpnonce' ), self::nonce_action( $creator_id ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		try {
			$code = match ( $text( 'decision' ) ) {
				'offline' => $this->offline( $creator_id, $text( 'note' ) ),
				'online'  => $this->online( $creator_id ),
				default   => 'error',
			};
		} catch ( GoLiveException $e ) {
			$code = $e->reason();
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'A creator could not be taken off the website or put back.', array_merge( $e->context(), array( 'creator_id' => $creator_id ) ) );
			$code = 'error';
		}

		return add_query_arg( self::RESULT_ARG, $code, CreatorsAdminPage::edit_url( $creator_id ) ) . '#' . self::ANCHOR;
	}

	/**
	 * Renders the section.
	 *
	 * @param mixed $creator Creator being edited.
	 */
	public function render( mixed $creator ): void {
		if ( ! $creator instanceof Creator || $creator->is_deleted() || ! current_user_can( Capabilities::MANAGE_CREATORS ) ) {
			return;
		}

		$offline = $this->service->offline( $creator->id );

		echo '<hr><h2 id="' . esc_attr( self::ANCHOR ) . '">' . esc_html__( 'On the website', 'merchboard' ) . '</h2>';
		// Read-only outcome code; nothing is changed by this request.
		$code   = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = self::message( $code );

		if ( null !== $notice ) {
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $notice[1] ), esc_html( $notice[0] ) );
		}

		$presence = apply_filters( 'merchboard_creator_shop_presence', array(), $creator->id ); // Same as self::PRESENCE.
		$presence = is_array( $presence ) ? $presence : array();
		$products = is_int( $presence['products'] ?? null ) ? $presence['products'] : 0;

		if ( $creator->is_live() ) {
			$this->render_live( $creator, $products, is_string( $presence['code'] ?? null ) ? $presence['code'] : '' );
		} elseif ( null !== $offline ) {
			$this->render_offline( $creator, $offline, $products );
		} else {
			echo '<p>' . esc_html__( 'The creator signed up and has not gone live yet. Nothing of theirs is in the shop. You approve it under Proposals → Go-live when they ask.', 'merchboard' ) . '</p>';
		}
	}

	/**
	 * A live creator: what is hidden, what must end first, and the form.
	 *
	 * @param Creator $creator  Creator.
	 * @param int     $products Products customers see now.
	 * @param string  $discount The active discount code ('' for none).
	 */
	private function render_live( Creator $creator, int $products, string $discount ): void {
		echo '<p>' . esc_html__( 'The creator is live. Take them off the website, for example when they no longer want merchandise with us. Nothing is deleted, and you can put them back at any time.', 'merchboard' ) . '</p>';
		echo '<ul class="ul-disc">';
		/* translators: %d: number of products. */
		echo '<li>' . esc_html( sprintf( _n( '%d product becomes a draft and leaves the shop.', '%d products become drafts and leave the shop.', $products, 'merchboard' ), $products ) ) . '</li>';
		echo '<li>' . esc_html__( 'The category is hidden in menus, lists and on the front page. A link to it leads to the shop.', 'merchboard' ) . '</li>';

		if ( '' !== $discount ) {
			/* translators: %s: discount code. */
			echo '<li>' . esc_html( sprintf( __( 'The discount code %s is paused.', 'merchboard' ), $discount ) ) . '</li>';
		}

		echo '<li>' . esc_html__( 'The merch ad, !merch, the Twitch panel, the subscriber discount and new giveaways and gifts stop.', 'merchboard' ) . '</li>';
		echo '<li>' . esc_html__( 'Orders, profit, settlement documents and payouts are unchanged. The creator can still log in and request a payout.', 'merchboard' ) . '</li></ul>';

		try {
			$open = $this->service->open_prizes( $creator->id );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The open giveaways and gifts of a creator could not be read.', $e->context() );
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'A technical error occurred. Please check the creator and try again later.', 'merchboard' ) . '</p></div>';

			return;
		}

		if ( array_sum( $open ) > 0 ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'The creator cannot be taken off the website yet, as somebody could be left with a prize that cannot be used:', 'merchboard' ) . '</strong></p><ul class="ul-disc">';

			if ( $open['giveaways'] > 0 ) {
				/* translators: %d: number of giveaways. */
				echo '<li>' . esc_html( sprintf( _n( '%d giveaway is open or its prize is not used yet. Cancel it with "View as creator" under Community Features, or wait until the prize is used or expires.', '%d giveaways are open or their prizes are not used yet. Cancel them with "View as creator" under Community Features, or wait until the prizes are used or expire.', $open['giveaways'], 'merchboard' ), $open['giveaways'] ) ) . '</li>';
			}

			if ( $open['gifts'] > 0 ) {
				/* translators: %d: number of gifts. */
				echo '<li>' . esc_html( sprintf( _n( '%d Twitch gift is not drawn or its code is not used yet. A code nobody will use is ended by moving its coupon to the trash under Marketing → Coupons.', '%d Twitch gifts are not drawn or their codes are not used yet. A code nobody will use is ended by moving its coupon to the trash under Marketing → Coupons.', $open['gifts'], 'merchboard' ), $open['gifts'] ) ) . '</li>';
			}

			echo '</ul></div>';

			return;
		}

		self::form_open( $creator->id, 'offline' );
		echo '<p><label for="merchboard-offline-note">' . esc_html__( 'Note to the creator (optional)', 'merchboard' ) . '</label><br><textarea id="merchboard-offline-note" name="note" rows="2" cols="60" maxlength="500"></textarea></p>';
		echo '<p class="description">' . esc_html__( 'The creator is told in the dashboard and by e-mail, with your note.', 'merchboard' ) . '</p>';
		echo '<p><label><input type="checkbox" required> ' . esc_html__( 'Yes, hide this creator from the website', 'merchboard' ) . '</label></p>';
		submit_button( __( 'Take off the website', 'merchboard' ), 'delete', 'submit', false );
		echo '</form>';
	}

	/**
	 * A creator who is off the website, with the way back.
	 *
	 * @param Creator                         $creator  Creator.
	 * @param array{at: string, note: string} $offline  Since when, and the note.
	 * @param int                             $products Products customers still see.
	 */
	private function render_offline( Creator $creator, array $offline, int $products ): void {
		/* translators: %s: date and time. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Off the website since %s.', 'merchboard' ), get_date_from_gmt( $offline['at'], 'Y-m-d H:i' ) ) ) . '</strong></p>';

		if ( '' !== $offline['note'] ) {
			echo '<p>' . esc_html__( 'Note to the creator:', 'merchboard' ) . ' ' . nl2br( esc_html( $offline['note'] ) ) . '</p>';
		}

		if ( $products > 0 ) {
			/* translators: %d: number of products. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%d product is still in the shop. It is hidden in the background; reload the page in a moment.', '%d products are still in the shop. They are hidden in the background; reload the page in a moment.', $products, 'merchboard' ), $products ) ) . '</p></div>';
		}

		if ( ! $creator->is_active() ) {
			echo '<p>' . esc_html__( 'The creator is inactive. Activate the creator above before you put them back on the website.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<p>' . esc_html__( 'The products that were in the shop come back, with the same category and discount code. Designs approved meanwhile go to the shop too.', 'merchboard' ) . '</p>';
		self::form_open( $creator->id, 'online' );
		submit_button( __( 'Put back on the website', 'merchboard' ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Opens a form.
	 *
	 * @param int    $creator_id Creator.
	 * @param string $decision   `offline` or `online`.
	 */
	private static function form_open( int $creator_id, string $decision ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="decision" value="' . esc_attr( $decision ) . '">';
		echo '<input type="hidden" name="creator_id" value="' . esc_attr( (string) $creator_id ) . '">';
		wp_nonce_field( self::nonce_action( $creator_id ) );
	}

	/**
	 * Takes the creator off the website.
	 *
	 * @param int    $creator_id Creator.
	 * @param string $note       Note.
	 * @throws GoLiveException|DatabaseException When it is refused or cannot be stored.
	 */
	private function offline( int $creator_id, string $note ): string {
		$this->service->take_offline( $creator_id, $note );

		return 'offline';
	}

	/**
	 * Puts the creator back.
	 *
	 * @param int $creator_id Creator.
	 * @throws GoLiveException|DatabaseException When it is refused or cannot be stored.
	 */
	private function online( int $creator_id ): string {
		$this->service->bring_back( $creator_id );

		return 'online';
	}

	/**
	 * The message of an outcome code.
	 *
	 * @param string $code Outcome code.
	 * @return array{0: string, 1: string}|null
	 */
	private static function message( string $code ): ?array {
		return match ( $code ) {
			'offline'                        => array( __( 'The creator is off the website and has been told.', 'merchboard' ), 'success' ),
			'online'                         => array( __( 'The creator is live again. The products are on their way back to the shop.', 'merchboard' ), 'success' ),
			GoLiveException::ALREADY_OFFLINE => array( __( 'The creator is not live already.', 'merchboard' ), 'info' ),
			GoLiveException::ALREADY_LIVE    => array( __( 'The creator is live already.', 'merchboard' ), 'info' ),
			GoLiveException::PRIZES_OPEN     => array( __( 'Nothing was changed: the creator has open giveaways or gifts, or prizes that are not used yet.', 'merchboard' ), 'error' ),
			GoLiveException::NOTE_TOO_LONG   => array( __( 'Nothing was changed: the note can have at most 500 characters.', 'merchboard' ), 'error' ),
			GoLiveException::INACTIVE        => array( __( 'Activate the creator before you put them back on the website.', 'merchboard' ), 'error' ),
			GoLiveException::NOT_PENDING     => array( __( 'The creator was changed meanwhile. Please check and try again.', 'merchboard' ), 'warning' ),
			GoLiveException::NOT_FOUND       => array( __( 'The creator does not exist.', 'merchboard' ), 'error' ),
			'error'                          => array( __( 'A technical error occurred. Nothing was changed. Please try again later.', 'merchboard' ), 'error' ),
			default                          => null,
		};
	}
}
