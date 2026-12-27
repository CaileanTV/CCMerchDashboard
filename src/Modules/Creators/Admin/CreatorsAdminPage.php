<?php
/**
 * Creators admin screen.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\Creators\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\Creators\CreatorDeletion;
use MerchBoard\Modules\Creators\CreatorDeletionException;
use MerchBoard\Modules\Access\ImpersonationActions;
use MerchBoard\Modules\Access\ImpersonationException;
use MerchBoard\Core\Database\TransactionSupport;
use MerchBoard\Core\Lifecycle\RestoredHistory;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\Admin\AdminMenu;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorException;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\Creators\UserAccounts;

defined( 'ABSPATH' ) || exit;

/**
 * "Merch Dashboard → Creators": list (WP_List_Table), add and edit form.
 * Read-only rendering; all changes go through CreatorAdminActions. Every
 * value from the database is escaped at output.
 */
final class CreatorsAdminPage {

	/**
	 * Admin page slug.
	 */
	public const SLUG = 'merchboard-creators';

	/**
	 * Query argument carrying a whitelisted notice code after a redirect.
	 */
	public const NOTICE_ARG = 'merchboard_notice';

	/**
	 * Constructor.
	 *
	 * @param CreatorRepository    $creators     Creator storage (reads only).
	 * @param UserAccounts         $users        User labels.
	 * @param TransactionSupport   $transactions Whether changes can be saved at all.
	 * @param CreatorDeletion|null $deletion Creator deletions (step 27.3, ADR-076); null hides deleting.
	 */
	public function __construct(
		private CreatorRepository $creators,
		private UserAccounts $users,
		private TransactionSupport $transactions,
		private ?CreatorDeletion $deletion = null
	) {
	}

	/**
	 * URL of the creators screen.
	 *
	 * @param array<string, int|string> $args Extra query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of a creator's edit form.
	 *
	 * @param int $creator_id Creator id.
	 */
	public static function edit_url( int $creator_id ): string {
		return self::url(
			array(
				'action'  => 'edit',
				'creator' => $creator_id,
			)
		);
	}

	/**
	 * Adds "Creators" to the Merch Dashboard menu (owned by the Admin module)
	 * and loads the user search script on this screen only.
	 */
	public function add_menu(): void {
		$hook = add_submenu_page(
			AdminMenu::PARENT_SLUG,
			__( 'Creators', 'merchboard' ),
			__( 'Creators', 'merchboard' ),
			Capabilities::MANAGE_CREATORS,
			self::SLUG,
			array( $this, 'render' )
		);

		if ( is_string( $hook ) ) {
			add_action( 'load-' . $hook, array( $this, 'enqueue_assets_on_load' ) );
		}
	}

	/**
	 * Hooks the asset loading for this screen.
	 */
	public function enqueue_assets_on_load(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Progressive enhancement for the user field: suggestions from
	 * CreatorUserSearch. The form works without it (type the login).
	 */
	public function enqueue_assets(): void {
		// src/Modules/Creators/Admin → plugin root.
		wp_enqueue_script(
			'merchboard-creator-user-search',
			plugins_url( 'assets/js/creator-user-search.js', dirname( __DIR__, 4 ) . '/merchboard.php' ),
			array(),
			defined( 'MERCHBOARD_VERSION' ) ? (string) constant( 'MERCHBOARD_VERSION' ) : false,
			true
		);
		wp_add_inline_script(
			'merchboard-creator-user-search',
			'window.merchboardUserSearch = ' . (string) wp_json_encode(
				array(
					'url'    => admin_url( 'admin-ajax.php' ),
					'action' => CreatorUserSearch::ACTION,
					'nonce'  => wp_create_nonce( CreatorUserSearch::ACTION ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Renders the list or the form.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_CREATORS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage creators.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		// Read-only navigation parameters; nothing is changed by this request.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$creator_id = isset( $_GET['creator'] ) ? absint( $_GET['creator'] ) : 0;
		$notice     = isset( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap">';
		$this->render_notice( $notice );

		// Changes are refused while a table cannot roll back (ADR-024); say why up front.
		if ( ! $this->transactions->available() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Creator changes are disabled: the Merch Dashboard database tables use a storage engine without transaction support (for example MyISAM), so a change and its audit record could not be saved together. Convert the tables to InnoDB. Details are in the log.', 'merchboard' ) . '</p></div>';
		}

		if ( 'new' === $action ) {
			$this->render_form( null );
		} elseif ( 'edit' === $action ) {
			$creator = $creator_id > 0 ? $this->creators->find( $creator_id ) : null;

			if ( null === $creator ) {
				echo '<h1>' . esc_html__( 'Creator not found', 'merchboard' ) . '</h1>';
				echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to creators', 'merchboard' ) . '</a></p>';
			} else {
				$this->render_form( $creator );
			}
		} elseif ( 'delete' === $action && null !== $this->deletion ) {
			$creator = $creator_id > 0 ? $this->creators->find( $creator_id ) : null;

			if ( null === $creator ) {
				echo '<h1>' . esc_html__( 'Creator not found', 'merchboard' ) . '</h1>';
				echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to creators', 'merchboard' ) . '</a></p>';
			} else {
				$this->render_delete( $creator, $this->deletion );
			}
		} elseif ( '' !== $action && has_action( 'merchboard_creators_view_' . $action ) ) {
			/**
			 * Renders a view another module adds to the Creators page
			 * (`action=<name>`), e.g. the WooCommerce module's category
			 * reconciliation. Runs only after the capability check above; the
			 * view checks its own capabilities and escapes its own output.
			 */
			do_action( 'merchboard_creators_view_' . $action );
		} else {
			$this->render_list();
		}

		echo '</div>';
	}

	/**
	 * Message and type for a notice code; null for unknown codes.
	 *
	 * @param string $code Notice code.
	 * @return array{0: string, 1: string}|null [message, 'success'|'info'|'error']
	 */
	public static function notice_message( string $code ): ?array {
		return match ( $code ) {
			'created'                                  => array( __( 'Creator created.', 'merchboard' ), 'success' ),
			'updated'                                  => array( __( 'Creator updated.', 'merchboard' ), 'success' ),
			'activated'                                => array( __( 'Creator activated.', 'merchboard' ), 'success' ),
			'deactivated'                              => array( __( 'Creator deactivated.', 'merchboard' ), 'success' ),
			'no_changes'                               => array( __( 'No changes were made.', 'merchboard' ), 'info' ),
			CreatorException::NOT_FOUND                => array( __( 'The creator does not exist.', 'merchboard' ), 'error' ),
			CreatorException::NOT_AUTHORIZED           => array( __( 'You are not allowed to manage creators.', 'merchboard' ), 'error' ),
			CreatorException::INVALID_DISPLAY_NAME     => array( __( 'Enter a display name of 1 to 191 characters.', 'merchboard' ), 'error' ),
			CreatorException::INVALID_STATUS           => array( __( 'Choose a valid status.', 'merchboard' ), 'error' ),
			CreatorException::USER_NOT_FOUND           => array( __( 'The selected WordPress user does not exist.', 'merchboard' ), 'error' ),
			CreatorException::USER_ALREADY_LINKED      => array( __( 'The selected WordPress user is already linked to another creator.', 'merchboard' ), 'error' ),
			CreatorException::DELETED                  => array( __( 'The creator is deleted and can no longer be changed.', 'merchboard' ), 'error' ),
			CreatorDeletionActions::DELETED_NOTICE     => array( __( 'The creator was deleted completely.', 'merchboard' ), 'success' ),
			CreatorDeletionActions::ANONYMIZED_NOTICE  => array( __( 'The creator was deleted. Its sales, payouts and settlement documents are kept under an anonymous name.', 'merchboard' ), 'success' ),
			CreatorDeletionException::NOT_AUTHORIZED   => array( __( 'You are not allowed to delete this creator.', 'merchboard' ), 'error' ),
			CreatorDeletionException::NOT_FOUND        => array( __( 'The creator does not exist.', 'merchboard' ), 'error' ),
			CreatorDeletionException::ALREADY_DELETED  => array( __( 'The creator is already deleted.', 'merchboard' ), 'info' ),
			CreatorDeletionException::NOT_CONFIRMED    => array( __( 'Nothing was deleted: type the creator\'s name exactly as shown.', 'merchboard' ), 'error' ),
			CreatorDeletionException::PAYOUTS_PENDING  => array( __( 'Nothing was deleted: the creator has a payout waiting. Complete or reject it first.', 'merchboard' ), 'error' ),
			CreatorDeletionException::NEEDS_WOOCOMMERCE => array( __( 'Nothing was deleted: products are linked to the creator, and WooCommerce must be active to remove the links.', 'merchboard' ), 'error' ),
			CreatorDeletionException::BUSY             => array( __( 'Another creator is being deleted. Try again in a moment.', 'merchboard' ), 'error' ),
			ImpersonationException::NOT_AUTHORIZED     => array( __( 'You are not allowed to view as a creator.', 'merchboard' ), 'error' ),
			ImpersonationException::UNAVAILABLE        => array( __( 'You can only view as an active creator with a WordPress user.', 'merchboard' ), 'error' ),
			ImpersonationActions::ENDED_NOTICE         => array( __( 'You no longer view as the creator.', 'merchboard' ), 'success' ),
			'error'                                    => array( __( 'A technical error occurred. Please check the creator and try again later.', 'merchboard' ), 'error' ),
			default                                    => null,
		};
	}

	/**
	 * Prints a notice for a whitelisted code.
	 *
	 * @param string $code Notice code.
	 */
	private function render_notice( string $code ): void {
		$notice = self::notice_message( $code );

		if ( null === $notice ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notice[1] ),
			esc_html( $notice[0] )
		);
	}

	/**
	 * Renders the list screen.
	 */
	private function render_list(): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$table = new CreatorsListTable( $this->creators, $this->users );
		$table->prepare_items();

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Creators', 'merchboard' ) . '</h1> ';
		echo '<a href="' . esc_url( self::url( array( 'action' => 'new' ) ) ) . '" class="page-title-action">' . esc_html__( 'Add New Creator', 'merchboard' ) . '</a>';

		/**
		 * Fires after the list's title actions, so other modules can link to
		 * their views on this page (escaped `page-title-action` links).
		 */
		do_action( 'merchboard_creators_list_tools' );
		echo '<hr class="wp-header-end">';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		$table->display();
		echo '</form>';
	}

	/**
	 * The confirmation page of a creator's deletion (step 27.3, ADR-076): what
	 * happens, what blocks it, and the form with the typed name.
	 *
	 * @param Creator         $creator  Creator.
	 * @param CreatorDeletion $deletion Deletions.
	 */
	private function render_delete( Creator $creator, CreatorDeletion $deletion ): void {
		/* translators: %s: creator name. */
		echo '<h1>' . esc_html( sprintf( __( 'Delete creator: %s', 'merchboard' ), $creator->display_name ) ) . '</h1>';
		echo '<p><a href="' . esc_url( self::edit_url( $creator->id ) ) . '">' . esc_html__( '← Back to the creator', 'merchboard' ) . '</a></p>';

		if ( $creator->is_deleted() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The creator is already deleted.', 'merchboard' ) . '</p></div>';

			return;
		}

		try {
			$preview = $deletion->preview( $creator );
		} catch ( DatabaseException ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'A technical error occurred. Please check the creator and try again later.', 'merchboard' ) . '</p></div>';

			return;
		}

		if ( CreatorDeletion::MODE_DELETED === $preview['mode'] ) {
			echo '<p><strong>' . esc_html__( 'The creator has no sales, payouts or settlement documents and is deleted completely.', 'merchboard' ) . '</strong></p>';
		} else {
			/* translators: %d: creator id. */
			echo '<p><strong>' . esc_html( sprintf( __( 'The creator has sales, payouts or settlement documents. They are kept unchanged, and the creator is kept as "Deleted creator #%d": its name, profile, payment details and WordPress user are removed. Issued settlement documents keep the name they were issued with.', 'merchboard' ), $creator->id ) ) . '</strong></p>';
		}

		echo '<p>' . esc_html__( 'Removed in both cases:', 'merchboard' ) . '</p><ul class="ul-disc">';
		/* translators: %d: number of products. */
		echo '<li>' . esc_html( sprintf( _n( 'the link of %d product and the product category, so new orders are no longer the creator\'s;', 'the links of %d products and the product category, so new orders are no longer the creator\'s;', $preview['products'], 'merchboard' ), $preview['products'] ) ) . '</li>';
		echo '<li>' . esc_html__( 'the active discount code and the product markups;', 'merchboard' ) . '</li>';
		echo '<li>' . esc_html__( 'alerts: overlay, history, sounds and images, chatbot connections, API keys and webhooks;', 'merchboard' ) . '</li>';
		echo '<li>' . esc_html__( 'the creator role of the WordPress user (the user itself is never deleted).', 'merchboard' ) . '</li></ul>';
		echo '<p>' . esc_html__( 'The audit log keeps its records. This cannot be undone.', 'merchboard' ) . '</p>';

		if ( $preview['pending_payouts'] > 0 ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The creator has a payout waiting. Complete or reject it before the creator can be deleted.', 'merchboard' ) . '</p></div>';

			return;
		}

		if ( ! $preview['ready'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Products are linked to the creator, and WooCommerce must be active to remove the links. Activate WooCommerce first.', 'merchboard' ) . '</p></div>';

			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( CreatorDeletionActions::ACTION ) . '">';
		echo '<input type="hidden" name="creator_id" value="' . esc_attr( (string) $creator->id ) . '">';
		wp_nonce_field( CreatorDeletionActions::nonce_action( $creator->id ) );
		/* translators: %s: creator name. */
		echo '<p><label for="merchboard-confirm-name">' . esc_html( sprintf( __( 'Type the creator\'s name to confirm: %s', 'merchboard' ), $creator->display_name ) ) . '</label><br>';
		echo '<input type="text" id="merchboard-confirm-name" name="' . esc_attr( CreatorDeletionActions::CONFIRM_FIELD ) . '" class="regular-text" required autocomplete="off"></p>';
		submit_button( __( 'Delete creator', 'merchboard' ), 'delete' );
		echo '</form>';
	}

	/**
	 * Renders the add/edit form.
	 *
	 * @param Creator|null $creator Creator to edit, or null to add.
	 */
	private function render_form( ?Creator $creator ): void {
		$creator_id = null === $creator ? 0 : $creator->id;
		// Safe default: a new creator is inactive until an administrator activates it.
		$status     = null === $creator ? CreatorStatus::Inactive : $creator->status;
		$user_value = $this->user_field_value( $creator );

		echo '<h1>' . esc_html( null === $creator ? __( 'Add New Creator', 'merchboard' ) : __( 'Edit Creator', 'merchboard' ) ) . '</h1>';
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← Back to creators', 'merchboard' ) . '</a></p>';

		// A deleted creator (ADR-076) is only history: nothing to edit.
		if ( null !== $creator && $creator->is_deleted() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'This creator is deleted. It is kept under an anonymous name only because of its sales, payouts and settlement documents, and can no longer be changed.', 'merchboard' ) . '</p></div>';

			return;
		}

		// "View as creator" (step 27.2, ADR-075): the dashboard as this creator sees it, acting as the creator.
		if ( null !== $creator && $creator->is_active() && null !== $creator->user_id ) {
			echo '<p><a class="button" href="' . esc_url( ImpersonationActions::start_url( $creator->id ) ) . '">' . esc_html__( 'View as creator', 'merchboard' ) . '</a> ';
			echo '<span class="description">' . esc_html__( 'Opens the creator dashboard as this creator sees it, for one hour. What you change there is changed for the creator and logged with your name. Payouts, gift card codes, connecting chatbots and new secrets stay the creator\'s own.', 'merchboard' ) . '</span></p>';
		}

		if ( null !== $creator && RestoredHistory::is_archived( $creator->id ) ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Archived when Merch Dashboard was deleted.', 'merchboard' ) . '</strong> ';
			echo esc_html__( 'This creator is kept as historical documentation only. Reactivating it or linking a WordPress user is not supported: the sales ledger was rebuilt from the products\' current creator links, so orders can be attributed to another creator than in its kept settlement documents, and its balance, payouts and documents would not match.', 'merchboard' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( CreatorAdminActions::SAVE_ACTION ) . '">';
		echo '<input type="hidden" name="creator_id" value="' . esc_attr( (string) $creator_id ) . '">';
		wp_nonce_field( CreatorAdminActions::save_nonce_action( $creator_id ) );

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="merchboard-display-name">' . esc_html__( 'Display name', 'merchboard' ) . '</label></th><td>';
		echo '<input type="text" id="merchboard-display-name" name="display_name" class="regular-text" required maxlength="' . esc_attr( (string) CreatorRepository::DISPLAY_NAME_MAX_LENGTH ) . '" value="' . esc_attr( null === $creator ? '' : $creator->display_name ) . '">';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="merchboard-status">' . esc_html__( 'Status', 'merchboard' ) . '</label></th><td>';
		echo '<select id="merchboard-status" name="status">';
		foreach ( CreatorStatus::cases() as $case ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $case->value ), selected( $status->value, $case->value, false ), esc_html( self::status_label( $case ) ) );
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Inactive creators keep their data but will not get dashboard access.', 'merchboard' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="merchboard-user">' . esc_html__( 'WordPress user', 'merchboard' ) . '</label></th><td>';
		printf(
			'<input type="text" id="merchboard-user" name="%1$s" class="regular-text" list="merchboard-user-options" autocomplete="off" value="%2$s">',
			esc_attr( CreatorAdminActions::USER_FIELD ),
			esc_attr( $user_value )
		);
		echo '<datalist id="merchboard-user-options"></datalist>';

		if ( null !== $creator?->user_id && null === $this->users->login( $creator->user_id ) ) {
			/* translators: %d: WordPress user id. */
			echo '<p class="description"><strong>' . esc_html( sprintf( __( 'Linked to user #%d, which no longer exists. Clear the field to unlink.', 'merchboard' ), $creator->user_id ) ) . '</strong></p>';
		} elseif ( null !== $creator?->user_id && current_user_can( 'edit_user', $creator->user_id ) ) {
			echo '<p><a href="' . esc_url( get_edit_user_link( $creator->user_id ) ) . '">' . esc_html__( 'Open WordPress user profile', 'merchboard' ) . '</a></p>';
		}

		echo '<p class="description">' . esc_html__( 'Type the login of the account that may use this creator (suggestions appear after two characters), or leave the field empty for no WordPress user. Linking adds the "Merch Dashboard Creator" role; unlinking removes it. Neither deletes the user.', 'merchboard' ) . '</p>';
		echo '</td></tr>';

		if ( null !== $creator ) {
			echo '<tr><th scope="row">' . esc_html__( 'Created', 'merchboard' ) . '</th><td>' . esc_html( self::local_time( $creator->created_at ) ) . '</td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'Last updated', 'merchboard' ) . '</th><td>' . esc_html( self::local_time( $creator->updated_at ) ) . '</td></tr>';
		}

		echo '</tbody></table>';
		submit_button( null === $creator ? __( 'Create creator', 'merchboard' ) : __( 'Save changes', 'merchboard' ) );
		echo '</form>';

		if ( null !== $creator && null !== $this->deletion ) {
			echo '<p><a class="button-link-delete" href="' . esc_url( CreatorDeletionActions::confirm_url( $creator->id ) ) . '">' . esc_html__( 'Delete creator', 'merchboard' ) . '</a></p>';
		}

		if ( null !== $creator ) {
			/**
			 * Fires below the edit form of an existing creator, outside the form,
			 * so other modules can add their own sections with their own forms
			 * (e.g. the WooCommerce module's product links, ADR-032). Sections
			 * check their own capabilities and escape their own output.
			 *
			 * @param Creator $creator Creator being edited.
			 */
			do_action( 'merchboard_creators_edit_sections', $creator );
		}
	}

	/**
	 * Initial value of the user field: the linked user's login, "#id" for a
	 * link to a user that no longer exists (saving unchanged keeps it), or for a
	 * new creator the login of a user preselected from the profile screen
	 * (`user_id` query argument; only an existing user is used).
	 *
	 * @param Creator|null $creator Creator being edited.
	 */
	private function user_field_value( ?Creator $creator ): string {
		if ( null !== $creator ) {
			if ( null === $creator->user_id ) {
				return '';
			}

			return $this->users->login( $creator->user_id ) ?? '#' . $creator->user_id;
		}

		// Read-only prefill; the choice is validated again when the form is saved.
		$preselected = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		return $preselected > 0 ? (string) $this->users->login( $preselected ) : '';
	}

	/**
	 * Translated status label.
	 *
	 * @param CreatorStatus $status Status.
	 */
	public static function status_label( CreatorStatus $status ): string {
		return CreatorStatus::Active === $status ? __( 'Active', 'merchboard' ) : __( 'Inactive', 'merchboard' );
	}

	/**
	 * Status label in the list, marking a creator who is not live in the shop
	 * (ADR-091, ADR-156) and one archived by an uninstall
	 * (ADR-059; also after a manual reactivation, which is not supported).
	 *
	 * @param Creator $creator Creator.
	 */
	public static function list_status_label( Creator $creator ): string {
		$label = self::status_label( $creator->status );

		if ( ! $creator->is_live() && ! $creator->is_deleted() ) {
			/* translators: %s: status, e.g. "Active". */
			$label = sprintf( __( '%s · not live', 'merchboard' ), $label );
		}

		/* translators: %s: status, e.g. "Inactive". */
		return RestoredHistory::is_archived( $creator->id ) ? sprintf( __( '%s (archived on uninstall)', 'merchboard' ), $label ) : $label;
	}

	/**
	 * A UTC timestamp in the site's time zone and format.
	 *
	 * @param \DateTimeImmutable $time UTC time.
	 */
	public static function local_time( \DateTimeImmutable $time ): string {
		$formatted = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time->getTimestamp() );

		return false === $formatted ? '' : $formatted;
	}
}
