<?php
/**
 * "Product wishes" on "Merch Dashboard → Proposals".
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\Admin\Approvals\ApprovalsPage;
use MerchBoard\Modules\Admin\Approvals\ApprovalTab;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWish;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishes;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 75 (ADR-135): every creator's product wishes, grouped (+1), with the
 * administrator's answer. Display only; the forms post to ProductWishActions.
 */
final class ProductWishesPage {

	/**
	 * The tab on "Merch Dashboard → Proposals".
	 */
	public const TAB = 'product-wishes';

	/**
	 * The page slug a notification links to; it leads to the tab.
	 */
	public const SLUG = 'merchboard-product-wishes';

	/**
	 * Query argument of the outcome notice.
	 */
	public const RESULT_ARG = 'merchboard_wish_result';

	/**
	 * Closed wishes listed.
	 */
	private const CLOSED = 50;

	/**
	 * Constructor.
	 *
	 * @param ProductWishRepository $wishes   Wishes.
	 * @param BaseProductRepository $bases    Base products.
	 * @param CreatorRepository     $creators Creators.
	 * @param Logger                $logger   Technical log.
	 */
	public function __construct( private ProductWishRepository $wishes, private BaseProductRepository $bases, private CreatorRepository $creators, private Logger $logger ) {
	}

	/**
	 * URL of the tab.
	 *
	 * @param array<string, int|string> $args Extra query arguments.
	 */
	public static function url( array $args = array() ): string {
		return ApprovalsPage::url( self::TAB, $args );
	}

	/**
	 * Message and type of an outcome code; null for unknown codes.
	 *
	 * @param string $code Outcome code.
	 * @return array{0: string, 1: string}|null [message, 'success'|'warning'|'error']
	 */
	public static function result_message( string $code ): ?array {
		return match ( $code ) {
			'answered'                         => array( __( 'The answer is saved. The creators of the wish are told.', 'merchboard' ), 'success' ),
			'grouped'                          => array( __( 'The wishes are grouped. An answer now goes to every creator of the group.', 'merchboard' ), 'success' ),
			'ungrouped'                        => array( __( 'The wish is taken out of the group.', 'merchboard' ), 'success' ),
			DesignerException::WISH_GROUP      => array( __( 'The wishes are already in the same group.', 'merchboard' ), 'warning' ),
			DesignerException::WISH_STATUS     => array( __( 'Choose a status, and keep the note under 1,000 characters.', 'merchboard' ), 'error' ),
			DesignerException::WISH_BASE       => array( __( 'Choose the base product the wish is made as, or choose "Being made".', 'merchboard' ), 'error' ),
			DesignerException::BASE_UNKNOWN    => array( __( 'The base product no longer exists.', 'merchboard' ), 'error' ),
			DesignerException::WISH_UNKNOWN    => array( __( 'The wish no longer exists.', 'merchboard' ), 'warning' ),
			DesignerException::NOT_AUTHORIZED  => array( __( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), 'error' ),
			'error'                            => array( __( 'A technical error occurred. Check the wish and try again.', 'merchboard' ), 'error' ),
			default                            => null,
		};
	}

	/**
	 * The tab with the number of wishes without an answer.
	 */
	public function approval_tab(): ApprovalTab {
		return new ApprovalTab( self::TAB, __( 'Product wishes', 'merchboard' ), Capabilities::MANAGE_DESIGNER, fn(): int => $this->wishes->new_count(), fn() => $this->render(), array( self::SLUG ) );
	}

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		// Read-only outcome code; nothing is changed by this request.
		$code   = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = self::result_message( $code );

		echo '<div class="merchboard-product-wishes"><h2>' . esc_html__( 'Product wishes', 'merchboard' ) . '</h2>';

		if ( null !== $notice ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $notice[1] ), esc_html( $notice[0] ) );
		}

		echo '<p class="description">' . esc_html__( 'Creators wish here for new products to design on. Only you see every wish; each creator sees their own and your answer. Group the same wish from several creators, so one answer goes to all of them. A wish being made becomes made when its base product is activated.', 'merchboard' ) . '</p>';

		try {
			$open   = $this->wishes->with_status( ProductWishes::OPEN );
			$closed = $this->wishes->with_status( array( ProductWishes::NOT_NOW, ProductWishes::DONE ), self::CLOSED, true, true );
			$bases  = $this->bases->all();

			// The answered groups' other wishes: the list is limited by groups, not by wishes.
			foreach ( $closed as $head ) {
				foreach ( $this->wishes->group( $head->id ) as $member ) {
					if ( $member->id !== $head->id ) {
						$closed[] = $member;
					}
				}
			}
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'Reading the product wishes failed.', $e->context() );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The wishes could not be read. Please try again later.', 'merchboard' ) . '</p></div></div>';

			return;
		}

		$groups = self::groups( array_merge( $open, $closed ) );
		$heads  = array_filter( $open, static fn( ProductWish $wish ): bool => null === $wish->group_id );

		if ( array() === $heads ) {
			echo '<p>' . esc_html__( 'No wishes are waiting.', 'merchboard' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Wish', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Description', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Answer', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Same as', 'merchboard' ) . '</th></tr></thead><tbody>';

			foreach ( $heads as $head ) {
				echo $this->row( $head, $groups[ $head->id ] ?? array(), $bases, $heads ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- row() escapes.
			}

			echo '</tbody></table>';
		}

		$done = array_filter( $closed, static fn( ProductWish $wish ): bool => null === $wish->group_id );

		if ( array() !== $done ) {
			echo '<h3>' . esc_html__( 'Answered', 'merchboard' ) . '</h3><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Wish', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Description', 'merchboard' ) . '</th><th scope="col">' . esc_html__( 'Answer', 'merchboard' ) . '</th></tr></thead><tbody>';

			foreach ( $done as $wish ) {
				echo $this->closed_row( $wish, $groups[ $wish->id ] ?? array(), $bases ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- closed_row() escapes.
			}

			echo '</tbody></table>';
		}

		echo '</div>';
	}

	/**
	 * The wishes listed as the same as each wish, by that wish.
	 *
	 * @phpstan-param list<ProductWish> $wishes
	 *
	 * @param ProductWish[] $wishes Wishes.
	 * @return array<int, list<ProductWish>>
	 */
	private static function groups( array $wishes ): array {
		$groups = array();

		foreach ( $wishes as $wish ) {
			if ( null !== $wish->group_id ) {
				$groups[ $wish->group_id ][] = $wish;
			}
		}

		return $groups;
	}

	/**
	 * An open wish's row.
	 *
	 * @phpstan-param list<ProductWish> $members
	 * @phpstan-param list<BaseProduct> $bases
	 * @phpstan-param array<ProductWish> $heads
	 *
	 * @param ProductWish   $wish    The group's wish.
	 * @param ProductWish[] $members The wishes the same as it.
	 * @param BaseProduct[] $bases   The base products it can be made as.
	 * @param ProductWish[] $heads   The open groups.
	 */
	private function row( ProductWish $wish, array $members, array $bases, array $heads ): string {
		$html  = '<tr id="merchboard-wish-' . esc_attr( (string) $wish->id ) . '"><td>' . $this->summary( $wish, $members ) . '</td>';
		$html .= '<td>' . $this->details( $wish, $members ) . '</td>';
		$html .= '<td>' . self::answer_form( $wish, $bases ) . '</td><td>';

		$others = array_filter( $heads, static fn( ProductWish $other ): bool => $other->id !== $wish->id );

		if ( array() !== $others ) {
			$options = '';

			foreach ( $others as $other ) {
				$options .= '<option value="' . esc_attr( (string) $other->id ) . '">#' . esc_html( (string) $other->id . ' ' . $other->product_type ) . '</option>';
			}

			$html .= self::form( ProductWishActions::GROUP, $wish->id, _x( 'Group', 'verb: put wishes in one group', 'merchboard' ), '<label class="screen-reader-text" for="merchboard-wish-into-' . esc_attr( (string) $wish->id ) . '">' . esc_html__( 'Same as wish', 'merchboard' ) . '</label><select name="into" id="merchboard-wish-into-' . esc_attr( (string) $wish->id ) . '">' . $options . '</select> ' );
		}

		foreach ( $members as $member ) {
			$html .= self::form(
				ProductWishActions::UNGROUP,
				$member->id,
				/* translators: %s: creator name. */
				sprintf( __( 'Take out %s', 'merchboard' ), $this->creator_name( $member->creator_id ) )
			);
		}

		return $html . '</td></tr>';
	}

	/**
	 * A closed wish's row.
	 *
	 * @phpstan-param list<ProductWish> $members
	 * @phpstan-param list<BaseProduct> $bases
	 *
	 * @param ProductWish   $wish    The group's wish.
	 * @param ProductWish[] $members The wishes the same as it.
	 * @param BaseProduct[] $bases   Base products.
	 */
	private function closed_row( ProductWish $wish, array $members, array $bases ): string {
		$answer = ProductWishes::status_label( $wish->status );

		foreach ( $bases as $base ) {
			if ( (int) $base->id === $wish->base_id ) {
				$answer .= ': ' . $base->name;
			}
		}

		return '<tr><td>' . $this->summary( $wish, $members ) . '</td><td>' . $this->details( $wish, $members ) . '</td><td><strong>' . esc_html( $answer ) . '</strong>'
			. ( null === $wish->note ? '' : '<br>' . esc_html( $wish->note ) )
			. '<details><summary>' . esc_html__( 'Change the answer', 'merchboard' ) . '</summary>' . self::answer_form( $wish, $bases ) . '</details></td></tr>';
	}

	/**
	 * The kind of product, the creators and the status.
	 *
	 * @phpstan-param list<ProductWish> $members
	 *
	 * @param ProductWish   $wish    The group's wish.
	 * @param ProductWish[] $members The wishes the same as it.
	 */
	private function summary( ProductWish $wish, array $members ): string {
		$names = array( $this->creator_name( $wish->creator_id ) );

		foreach ( $members as $member ) {
			$names[] = $this->creator_name( $member->creator_id );
		}

		$html = '<strong>#' . esc_html( (string) $wish->id . ' ' . $wish->product_type ) . '</strong><br>' . esc_html( implode( ', ', array_unique( $names ) ) );

		if ( array() !== $members ) {
			/* translators: %d: how many creators wished for it. */
			$html .= ' <span class="count">(' . esc_html( sprintf( _n( '%d wish', '%d wishes', count( $members ) + 1, 'merchboard' ), count( $members ) + 1 ) ) . ')</span>';
		}

		return $html . '<br><em>' . esc_html( ProductWishes::status_label( $wish->status ) ) . '</em> · ' . esc_html( self::time( $wish->created_at ) );
	}

	/**
	 * The descriptions, links and images of a group.
	 *
	 * @phpstan-param list<ProductWish> $members
	 *
	 * @param ProductWish   $wish    The group's wish.
	 * @param ProductWish[] $members The wishes the same as it.
	 */
	private function details( ProductWish $wish, array $members ): string {
		$html = self::one( $wish );

		foreach ( $members as $member ) {
			$html .= '<details><summary>' . esc_html( $this->creator_name( $member->creator_id ) . ': ' . $member->product_type ) . '</summary>' . self::one( $member ) . '</details>';
		}

		return $html;
	}

	/**
	 * One wish's description, link and image.
	 *
	 * @param ProductWish $wish The wish.
	 */
	private static function one( ProductWish $wish ): string {
		$html = '<p style="white-space:pre-line;margin-top:0">' . esc_html( $wish->description ) . '</p>';

		if ( null !== $wish->link ) {
			$html .= '<p><a href="' . esc_url( $wish->link ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $wish->link ) . '</a></p>';
		}

		if ( null !== $wish->image ) {
			$html .= '<p><a href="' . esc_url( ProductWishActions::image_url( $wish->id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the image', 'merchboard' ) . '</a></p>';
		}

		return $html;
	}

	/**
	 * The answer form: status, base product and note.
	 *
	 * @phpstan-param list<BaseProduct> $bases
	 *
	 * @param ProductWish   $wish  The group's wish.
	 * @param BaseProduct[] $bases Base products.
	 */
	private static function answer_form( ProductWish $wish, array $bases ): string {
		$id       = (string) $wish->id;
		$statuses = '';

		foreach ( ProductWishes::STATUSES as $status ) {
			$statuses .= '<option value="' . esc_attr( $status ) . '"' . selected( $wish->status, $status, false ) . '>' . esc_html( ProductWishes::status_label( $status ) ) . '</option>';
		}

		$options = '<option value="0">' . esc_html__( 'None', 'merchboard' ) . '</option>';

		foreach ( $bases as $base ) {
			// A retired base product is shown only as the wish's own, so saving a new note keeps it.
			if ( BaseProduct::RETIRED === $base->status && (int) $base->id !== $wish->base_id ) {
				continue;
			}

			$label = match ( $base->status ) {
				BaseProduct::ACTIVE  => $base->name,
				/* translators: %s: base product name. */
				BaseProduct::RETIRED => sprintf( __( '%s (retired)', 'merchboard' ), $base->name ),
				/* translators: %s: base product name. */
				default              => sprintf( __( '%s (draft)', 'merchboard' ), $base->name ),
			};
			$options .= '<option value="' . esc_attr( (string) $base->id ) . '"' . selected( $wish->base_id, (int) $base->id, false ) . '>' . esc_html( $label ) . '</option>';
		}

		$fields  = '<p><label for="merchboard-wish-status-' . esc_attr( $id ) . '">' . esc_html__( 'Status', 'merchboard' ) . '</label><br><select name="status" id="merchboard-wish-status-' . esc_attr( $id ) . '">' . $statuses . '</select></p>';
		$fields .= '<p><label for="merchboard-wish-base-' . esc_attr( $id ) . '">' . esc_html__( 'Made as base product', 'merchboard' ) . '</label><br><select name="base_id" id="merchboard-wish-base-' . esc_attr( $id ) . '">' . $options . '</select></p>';
		$fields .= '<p><label for="merchboard-wish-note-' . esc_attr( $id ) . '">' . esc_html__( 'Note to the creators', 'merchboard' ) . '</label><br><textarea name="note" rows="2" cols="30" maxlength="' . esc_attr( (string) ProductWishes::MAX_NOTE ) . '" id="merchboard-wish-note-' . esc_attr( $id ) . '">' . esc_textarea( (string) $wish->note ) . '</textarea></p>';

		return self::form( ProductWishActions::ANSWER, $wish->id, __( 'Save answer', 'merchboard' ), $fields, true );
	}

	/**
	 * A form posting one step on one wish.
	 *
	 * @param string $action  One of ProductWishActions' actions.
	 * @param int    $id      Wish.
	 * @param string $button  Button text.
	 * @param string $fields  Escaped fields before the button.
	 * @param bool   $primary Whether it is the primary button.
	 */
	private static function form( string $action, int $id, string $button, string $fields = '', bool $primary = false ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-bottom:.6em">'
			. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="wish" value="' . esc_attr( (string) $id ) . '">'
			. wp_nonce_field( ProductWishActions::nonce_action( $action, $id ), '_wpnonce', true, false )
			. $fields
			. '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $button ) . '</button></form>';
	}

	/**
	 * A creator's name, or a placeholder for one that is gone.
	 *
	 * @param int $creator_id Creator.
	 */
	private function creator_name( int $creator_id ): string {
		try {
			$creator = $this->creators->find( $creator_id );
		} catch ( DatabaseException ) {
			$creator = null;
		}

		/* translators: %d: creator id. */
		return null === $creator ? sprintf( __( 'Creator #%d', 'merchboard' ), $creator_id ) : $creator->display_name;
	}

	/**
	 * A UTC time in the site's format and time zone.
	 *
	 * @param string $utc UTC `Y-m-d H:i:s`.
	 */
	private static function time( string $utc ): string {
		$shown = wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) strtotime( $utc . ' UTC' ) );

		return false === $shown ? $utc : $shown;
	}
}
