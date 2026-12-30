<?php
/**
 * Background jobs cancelled when the plugin goes away.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Core\Lifecycle;

use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Cancels the pending sales ledger backfill jobs on deactivation and on
 * uninstall (ADR-038, status note "ROADMAP trin 7", D6), so no page is left
 * that would run without the plugin. Only this hook: the cleanup of other
 * Merch Dashboard jobs is unchanged. A page that is running at that moment
 * cannot be cancelled by Action Scheduler; it finishes, and a page it queues
 * is cancelled by the next deactivation or the uninstall.
 *
 * Deactivation and uninstall run without the WooCommerce module, so the hook
 * is named here (a test keeps it equal to
 * Modules\WooCommerce\Sales\SalesBackfillScheduler::HOOK, like
 * Uninstaller::ORDER_META_KEYS). Without Action Scheduler nothing happens.
 */
final class ScheduledJobs {

	/**
	 * Action Scheduler hook of a sales ledger backfill page.
	 */
	public const SALES_BACKFILL_HOOK = 'merchboard_sales_backfill';

	/**
	 * Action Scheduler hooks of the alerts' chat messages and webhook
	 * deliveries (Modules\Alerts\Chatbot\ChatSender::HOOK and
	 * Modules\Alerts\Webhooks\WebhookDispatcher::HOOK; a test keeps them
	 * equal). Cancelled on uninstall with the opt-in (25.13 review).
	 */
	public const ALERT_HOOKS = array( 'merchboard_alert_chat_send', 'merchboard_alert_webhook_send' );

	/**
	 * Action Scheduler hooks of the notifications (Modules\Notifications\
	 * NotificationSender::HOOK; a test keeps them equal, ADR-079). Cancelled on
	 * uninstall with the opt-in, like the alerts' jobs.
	 */
	public const NOTIFICATION_HOOKS = array( 'merchboard_notification_send', 'merchboard_notification_balance_check' );

	/**
	 * Action Scheduler hooks of the product designer: the apply pipeline,
	 * the repricing, the product tags and the retirement (Modules\ProductDesigner\Designs\
	 * DesignerApply::HOOK, DesignerRepricing::HOOK, DesignerTagSync::HOOK, DesignerNameSeparator::HOOK, Shop\MetaCatalogExclusion::HOOK, DesignerRetirement::HOOK and
	 * Providers\PrintfulMockups::HOOK, Providers\GelatoMockups::HOOK,
	 * Providers\ProdigiMockups::HOOK and ::PREVIEW_HOOK, Providers\CatalogImport::HOOK,
	 * Providers\PrintifyCatalog::HOOK, Providers\PrintifyMockups::HOOK and ::PREVIEW_HOOK, Designs\DesignerStitchedRefresh::HOOK and ::ALL_HOOK,
	 * Providers\GelatoStitchedPreviews::CLEANUP_HOOK and ::DELETE_HOOK, Designs\DesignerWeightSync::HOOK and
	 * ::FILL_HOOK, Designs\DesignerBaseRename::HOOK, Designs\DesignerCloseUpCleanup::HOOK, Providers\PrintifyModelPhotos::HOOK, Providers\PrintifyShapes::HOOK, Providers\PrintfulGuides::HOOK, Providers\PrintfulModelPhotos::HOOK and Fees\DesignerFees::HOOK; a test
	 * keeps them equal, ADR-080).
	 * Cancelled on uninstall with the opt-in.
	 */
	public const DESIGNER_HOOKS = array( 'merchboard_designer_fee_charge', 'merchboard_designer_apply', 'merchboard_designer_reprice', 'merchboard_designer_tags', 'merchboard_designer_names', 'merchboard_designer_meta_catalog', 'merchboard_designer_retire', 'merchboard_designer_printful', 'merchboard_designer_gelato', 'merchboard_designer_prodigi', 'merchboard_designer_prodigi_preview', 'merchboard_designer_import', 'merchboard_designer_catalog_photos', 'merchboard_designer_catalog_photos_retry', 'merchboard_designer_printify_producers', 'merchboard_designer_printify', 'merchboard_designer_printify_preview', 'merchboard_designer_gelato_stitched', 'merchboard_designer_gelato_stitched_all', 'merchboard_designer_gelato_drafts', 'merchboard_designer_gelato_draft', 'merchboard_designer_weight', 'merchboard_designer_weights', 'merchboard_designer_variants', 'merchboard_designer_base_rename', 'merchboard_designer_close_ups', 'merchboard_designer_printify_models', 'merchboard_designer_printify_shapes', 'merchboard_designer_printful_guides', 'merchboard_designer_printful_models', 'merchboard_designer_skus' );

	/**
	 * Action Scheduler hooks of Twitch gifting: closing a draw's window and a
	 * claim deadline (Modules\Community\Gifting\GiftDraws::DRAW_HOOK and
	 * ::EXPIRE_HOOK; a test keeps them equal, ADR-107). Cancelled on
	 * uninstall with the opt-in.
	 */
	public const COMMUNITY_HOOKS = array( 'merchboard_gift_draw', 'merchboard_gift_expire', 'merchboard_gift_confirm', 'merchboard_gift_remind', 'merchboard_giveaway_charge', 'merchboard_giveaway_expire' );

	/**
	 * Action Scheduler hook that hides or shows the products of a creator who
	 * is taken off the website or put back (Modules\WooCommerce\GoLive\
	 * CreatorShopVisibility::HOOK; a test keeps them equal, ADR-156). Cancelled
	 * on uninstall with the opt-in.
	 */
	public const CREATOR_HOOKS = array( 'merchboard_creator_shop_visibility' );

	/**
	 * Cancels the pending backfill pages; never throws.
	 */
	public static function cancel_sales_backfill(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		try {
			as_unschedule_all_actions( self::SALES_BACKFILL_HOOK );
		} catch ( Throwable ) {
			return;
		}
	}

	/**
	 * Cancels the pending chat messages, webhook deliveries and notification
	 * e-mails; never throws.
	 */
	public static function cancel_alert_jobs(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		foreach ( array_merge( self::ALERT_HOOKS, self::NOTIFICATION_HOOKS, self::DESIGNER_HOOKS, self::COMMUNITY_HOOKS, self::CREATOR_HOOKS ) as $hook ) {
			try {
				as_unschedule_all_actions( $hook );
			} catch ( Throwable ) {
				continue;
			}
		}
	}
}
