<?php
/**
 * Community Features: the Twitch subscriber discount (phase 43) and Twitch
 * gifting (phase 44).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\Community;

use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Container;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Http\Pagination;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Module;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Alerts\Chatbot\ChatbotChannelRepository;
use MerchBoard\Modules\Alerts\Chatbot\ChatCipher;
use MerchBoard\Modules\Alerts\Chatbot\ChatbotException;
use MerchBoard\Modules\Alerts\Chatbot\ChatSender;
use MerchBoard\Modules\Alerts\Chatbot\ChatPlatform;
use MerchBoard\Modules\Alerts\Chatbot\TwitchAccount;
use MerchBoard\Modules\Alerts\Chatbot\TwitchCustomerLogin;
use MerchBoard\Modules\Alerts\Chatbot\TwitchLiveStatus;
use MerchBoard\Modules\Alerts\Rest\ShopTwitchController;
use MerchBoard\Modules\Community\Admin\CommunitySettingsSection;
use MerchBoard\Modules\Community\Admin\GiftingTestModeSection;
use MerchBoard\Modules\Community\Dashboard\CommunityDashboardSection;
use MerchBoard\Modules\Community\Gifting\FreeChoiceDesigns;
use MerchBoard\Modules\Community\Gifting\FreeChoicePrices;
use MerchBoard\Modules\Community\Gifting\Gift;
use MerchBoard\Modules\Community\Gifting\GiftClaim;
use MerchBoard\Modules\Community\Gifting\GiftCodes;
use MerchBoard\Modules\Community\Gifting\GiftCreatorCleanup;
use MerchBoard\Modules\Community\Gifting\GiftDraws;
use MerchBoard\Modules\Community\Gifting\GiftingSettingsRepository;
use MerchBoard\Modules\Community\Gifting\GiftNotices;
use MerchBoard\Modules\Community\Gifting\GiftOrderInfo;
use MerchBoard\Modules\Community\Gifting\GiftPrivacy;
use MerchBoard\Modules\Community\Gifting\GiftPurchase;
use MerchBoard\Modules\Community\Gifting\GiftRepository;
use MerchBoard\Modules\Community\Gifting\GiftTicker;
use MerchBoard\Modules\Community\Giveaways\GiveawayCheckout;
use MerchBoard\Modules\Community\Giveaways\GiveawayCost;
use MerchBoard\Modules\Community\Giveaways\GiveawayCreatorCleanup;
use MerchBoard\Modules\Community\Giveaways\GiveawayOrderInfo;
use MerchBoard\Modules\Community\Giveaways\GiveawayRepository;
use MerchBoard\Modules\Community\Giveaways\Giveaways;
use MerchBoard\Modules\Community\Rest\MeGiveawaysController;
use MerchBoard\Modules\Community\Rest\MeTwitchGiftingController;
use MerchBoard\Modules\Community\MerchAd\MerchAdCreatorCleanup;
use MerchBoard\Modules\Community\MerchAd\MerchAdFiles;
use MerchBoard\Modules\Community\MerchAd\MerchAdPage;
use MerchBoard\Modules\Community\MerchAd\MerchAdRepository;
use MerchBoard\Modules\Community\MerchAd\MerchAdView;
use MerchBoard\Modules\Community\MerchCommand\MerchCommand;
use MerchBoard\Modules\Community\MerchCommand\MerchCommandRepository;
use MerchBoard\Modules\Community\Rest\MeMerchAdController;
use MerchBoard\Modules\Community\Rest\MeMerchCommandController;
use MerchBoard\Modules\Community\Rest\MeThankYouNoteController;
use MerchBoard\Modules\Community\ThankYouNote\PackingSlipNotes;
use MerchBoard\Modules\Community\ThankYouNote\ThankYouNoteRepository;
use MerchBoard\Modules\Community\ThankYouNote\ThankYouNoteSettings;
use MerchBoard\Modules\Community\Rest\MerchAdStatusController;
use MerchBoard\Modules\Alerts\Overlay\OverlayRateLimiter;
use MerchBoard\Modules\WooCommerce\CreatorCategoryService;
use MerchBoard\Modules\Community\Rest\MeTwitchExtensionController;
use MerchBoard\Modules\Community\Rest\MeTwitchSubDiscountController;
use MerchBoard\Modules\Community\Rest\TwitchExtensionController;
use MerchBoard\Modules\Community\TwitchExtension\TwitchExtensionApp;
use MerchBoard\Modules\Community\TwitchExtension\TwitchExtensionLegal;
use MerchBoard\Modules\Community\TwitchExtension\TwitchExtensionPanel;
use MerchBoard\Modules\Community\TwitchExtension\TwitchExtensionRepository;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubCheckout;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubCoupon;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubDiscount;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubDiscountRepository;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubPrivacy;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubProductNote;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubOrderInfo;
use MerchBoard\Modules\Community\TwitchSubs\TwitchSubShopCard;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Alerts\Chatbot\TwitchCustomerSession;
use MerchBoard\Modules\Creators\CreatorMetaStore;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\WooCommerce\CreatorCodes\CouponCode;
use MerchBoard\Modules\WooCommerce\CreatorCodes\CreatorCodeRepository;
use MerchBoard\Modules\WooCommerce\Collections\DesignCollections;
use MerchBoard\Modules\WooCommerce\Dashboard\CreatorProducts;
use MerchBoard\Modules\WooCommerce\Pricing\CreatorProfitDiscount;
use MerchBoard\Modules\WooCommerce\JobQueue;
use MerchBoard\Modules\WooCommerce\Payouts\PayoutBalances;
use MerchBoard\Modules\WooCommerce\Payouts\PayoutRepository;
use MerchBoard\Modules\WooCommerce\Payouts\Recalculation\PayoutAdjustmentRepository;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use MerchBoard\Modules\WooCommerce\ProductCreatorLink;
use DateTimeImmutable;
use WC_Cart;
use WC_Product;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * The creators' Community Features (ROADMAP "Community Features"; ADR-106):
 * a discount for the creator's Twitch subscribers, given in the shop's cart
 * after the customer's Twitch login (Alerts module) and paid from the
 * creator's profit (the WooCommerce module's ledger), and gifts bought in the
 * shop and drawn in the creator's Twitch chat (ADR-107). Needs WooCommerce and
 * the Alerts module, so it is registered after them.
 */
final class CommunityModule implements Module {

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'community';
	}

	/**
	 * Registers services and hooks.
	 *
	 * @param Container $container Shared service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			TwitchSubDiscountRepository::class,
			static fn( Container $c ): TwitchSubDiscountRepository => new TwitchSubDiscountRepository(
				$c->get( CreatorMetaStore::class ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				static fn( int $creator_id, int $product_id ): bool => $c->get( CreatorProducts::class )->owns( $creator_id, $product_id ),
				static fn( int $creator_id ): bool => $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch )->connected(),
				static fn( int $creator_id, ?array $product_ids ): array => self::profit_percents( $c, $creator_id, $product_ids ),
				static fn( array $ids ): array => $c->get( DesignCollections::class )->as_designs( array_values( array_filter( $ids, 'is_int' ) ) )
			)
		);
		$container->set(
			TwitchSubDiscount::class,
			static fn( Container $c ): TwitchSubDiscount => new TwitchSubDiscount(
				$c->get( TwitchSubDiscountRepository::class ),
				$c->get( TwitchCustomerLogin::class ),
				static fn( int $product_id ): ?int => $c->get( ProductCreatorLink::class )->creator_id( $product_id ),
				static function ( int $creator_id ) use ( $c ): ?string {
					$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );

					return $channel->connected() ? $channel->broadcaster_id : null;
				},
				static fn(): array => self::coded_creators( $c ),
				$c->get( Logger::class )
			)
		);
		$container->set(
			TwitchSubCoupon::class,
			static fn( Container $c ): TwitchSubCoupon => new TwitchSubCoupon( $c->get( TwitchSubDiscount::class ), $c->get( CreatorProfitDiscount::class ), $c->get( TwitchCustomerLogin::class ), $c->get( Logger::class ) )
		);
		$container->set( TwitchSubCheckout::class, static fn( Container $c ): TwitchSubCheckout => new TwitchSubCheckout( $c->get( TwitchSubDiscount::class ) ) );

		self::register_gifting( $container );
		self::register_giveaways( $container );
		self::register_extension( $container );
		self::register_merch_ad( $container );
		self::register_thank_you_note( $container );

		$container->set( CommunitySettings::class, static fn( Container $c ): CommunitySettings => new CommunitySettings( $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );

		$container->set(
			MeTwitchSubDiscountController::class,
			static fn( Container $c ): MeTwitchSubDiscountController => new MeTwitchSubDiscountController(
				$c->get( CreatorContext::class ),
				$c->get( TwitchSubDiscountRepository::class ),
				static function ( int $creator_id ) use ( $c ): ?string {
					$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );

					return $channel->connected() ? $channel->broadcaster_login : null;
				},
				static fn(): bool => $c->get( TwitchAccount::class )->ready(),
				$c->get( Logger::class )
			)
		);

		// Every request (carts are priced on the front end, in the Store API and in AJAX), once
		// WordPress is loaded: the services need its salts, and carts are read later (wp_loaded).
		add_action(
			'init',
			static function () use ( $container ): void {
				$container->get( TwitchSubCoupon::class )->register();
				$container->get( TwitchSubCheckout::class )->register();
				// The Twitch login card in the cart and the checkout (its hooks only fire on the front end).
				( new TwitchSubShopCard( $container->get( TwitchSubDiscount::class ), $container->get( TwitchCustomerLogin::class ), $container->get( TwitchCustomerSession::class ) ) )->register();
				// The discount per tier under the product's price (ADR-111).
				( new TwitchSubProductNote( $container->get( TwitchSubDiscount::class ), $container->get( DesignCollections::class ) ) )->register();
				// Gifting (ADR-107): the purchase, the draws in the chat and jobs, the code and the claim link.
				$container->get( GiftPurchase::class )->register();
				$container->get( GiftDraws::class )->register();
				$container->get( GiftCodes::class )->register();
				$container->get( GiftClaim::class )->register();
				// Giveaway links (ADR-110): the balance, the charge and the jobs, and paying in the shop.
				$container->get( Giveaways::class )->register();
				$container->get( GiveawayCheckout::class )->register();
				// Gift and giveaway orders are completed when paid (they pay for a code that is passed on).
				( new PassOnOrders() )->register();
			},
			5
		);
		( new TwitchSubPrivacy() )->register();
		// The Twitch Extension's terms and privacy policy (Twitch requires both URLs; ADR-112).
		( new TwitchExtensionLegal() )->register();
		// The merch ad's page for OBS and the !merch command in the chat (ADR-113).
		add_action(
			'template_redirect',
			static function () use ( $container ): void {
				$container->get( MerchAdPage::class )->handle_request();
			},
			1
		);
		$container->get( MerchCommand::class )->register();
		// The creators' thank-you notes for a packing-slip plugin (phase 58).
		$container->get( PackingSlipNotes::class )->register();
		// Gifts (ADR-107): who hears about them, the order page, privacy and creator deletion.
		( new GiftNotices(
			static fn( int $creator_id ): string => $container->get( CreatorRepository::class )->find( $creator_id )->display_name ?? '',
			self::product_name( ... ),
			self::product_url( ... ),
			$container->get( Logger::class ),
			static fn( int $order_id ): int => count( $container->get( GiftRepository::class )->for_order( $order_id ) )
		) )->register();
		( new GiftOrderInfo( $container->get( GiftRepository::class ) ) )->register();
		( new GiveawayOrderInfo( $container->get( GiveawayRepository::class ) ) )->register();
		( new GiftPrivacy( $container->get( GiftRepository::class ) ) )->register();
		add_filter(
			'merchboard_creator_data_cleaners',
			// The giveaways first: the gifts' cleanup then removes their cancelled gifts.
			static fn( mixed $cleaners ): array => array_merge(
				is_array( $cleaners ) ? $cleaners : array(),
				array(
					new GiveawayCreatorCleanup( $container->get( GiveawayRepository::class ), $container->get( Giveaways::class ) ),
					new GiftCreatorCleanup( $container->get( GiftRepository::class ), $container->get( GiftDraws::class ) ),
					new MerchAdCreatorCleanup( $container->get( MerchAdFiles::class ) ),
				)
			),
			30
		);
		// The customer's Twitch account and tiers on the administrator's order page.
		( new TwitchSubOrderInfo( static fn( int $creator_id ): string => $container->get( CreatorRepository::class )->find( $creator_id )->display_name ?? '' ) )->register();
		( new CommunityDashboardSection() )->register();
		// What must end before a creator can be taken off the website (ADR-156).
		add_filter(
			'merchboard_creator_open_prizes',
			static fn( mixed $open, mixed $creator_id = 0 ): mixed => is_int( $creator_id ) ? array(
				'giveaways' => $container->get( GiveawayRepository::class )->count_open( $creator_id ),
				'gifts'     => $container->get( GiftRepository::class )->count_unsettled( $creator_id ),
			) : $open,
			10,
			2
		);
		// The shop-wide switches (ADR-108) and the test mode of a creator's gifting, on the
		// creator's edit page (administrators).
		add_action(
			'admin_init',
			static function () use ( $container ): void {
				( new CommunitySettingsSection( $container->get( CommunitySettings::class ), static fn(): bool => $container->get( TwitchAccount::class )->ready(), $container->get( Logger::class ), $container->get( TwitchExtensionApp::class ) ) )->register();
				( new GiftingTestModeSection( $container->get( GiftingSettingsRepository::class ), $container->get( CreatorRepository::class ), $container->get( Logger::class ) ) )->register();
			}
		);

		add_action(
			'rest_api_init',
			static function () use ( $container ): void {
				$container->get( MeTwitchSubDiscountController::class )->register_routes();
				$container->get( MeTwitchGiftingController::class )->register_routes();
				$container->get( MeGiveawaysController::class )->register_routes();
				$container->get( GiftTicker::class )->register_routes();
				$container->get( MeTwitchExtensionController::class )->register_routes();
				$container->get( TwitchExtensionController::class )->register_routes();
				$container->get( MeMerchAdController::class )->register_routes();
				$container->get( MerchAdStatusController::class )->register_routes();
				$container->get( MeMerchCommandController::class )->register_routes();
				$container->get( MeThankYouNoteController::class )->register_routes();
			}
		);
	}

	/**
	 * Registers the creators' thank-you note on the packing slip (phase 58):
	 * the creator's setting and the public filter a packing-slip plugin calls.
	 *
	 * @param Container $container Shared service container.
	 */
	private static function register_thank_you_note( Container $container ): void {
		$container->set( ThankYouNoteRepository::class, static fn( Container $c ): ThankYouNoteRepository => new ThankYouNoteRepository( $c->get( CreatorMetaStore::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set(
			PackingSlipNotes::class,
			static fn( Container $c ): PackingSlipNotes => new PackingSlipNotes(
				static fn( int $product_id ): ?int => $c->get( ProductCreatorLink::class )->creator_id( $product_id ),
				static fn( int $creator_id ): ?Creator => $c->get( CreatorRepository::class )->find( $creator_id ),
				static fn( int $product_id ): bool => $c->get( DesignCollections::class )->is_collection( $product_id ),
				static fn( int $creator_id ): ThankYouNoteSettings => $c->get( ThankYouNoteRepository::class )->find( $creator_id )
			)
		);
		$container->set(
			MeThankYouNoteController::class,
			static fn( Container $c ): MeThankYouNoteController => new MeThankYouNoteController( $c->get( CreatorContext::class ), $c->get( ThankYouNoteRepository::class ), $c->get( Logger::class ) )
		);
	}

	/**
	 * Registers the merch ad overlay and the !merch command (ADR-113).
	 *
	 * @param Container $container Shared service container.
	 */
	private static function register_merch_ad( Container $container ): void {
		$owns = static fn( Container $c ): \Closure => static fn( int $creator_id, int $product_id ): bool => $c->get( CreatorProducts::class )->owns( $creator_id, $product_id );

		$container->set( MerchAdFiles::class, static fn(): MerchAdFiles => new MerchAdFiles() );
		$container->set(
			MerchAdRepository::class,
			static fn( Container $c ): MerchAdRepository => new MerchAdRepository( $c->get( CreatorMetaStore::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $owns( $c ), self::selection( $c ) )
		);
		$container->set(
			MerchAdView::class,
			static fn( Container $c ): MerchAdView => new MerchAdView(
				$c->get( MerchAdRepository::class ),
				static fn( int $creator_id, int $limit ): array => $c->get( CreatorProducts::class )->newest( $creator_id, $limit ),
				// Nothing for a creator who is off the website: the products are drafts (ADR-156).
				static fn( int $product_id ): ?array => self::panel_product( $c->get( DesignCollections::class ), $product_id, 'woocommerce_single' )
			)
		);
		$container->set(
			MerchAdPage::class,
			static function ( Container $c ): MerchAdPage {
				$root = dirname( __DIR__, 3 ) . '/';

				return new MerchAdPage( $c->get( MerchAdRepository::class ), $c->get( MerchAdView::class ), $root, plugin_dir_url( $root . 'merchboard.php' ), $c->get( Logger::class ) );
			}
		);
		$container->set(
			MerchAdStatusController::class,
			static fn( Container $c ): MerchAdStatusController => new MerchAdStatusController( $c->get( MerchAdRepository::class ), $c->get( MerchAdView::class ), new OverlayRateLimiter( null, 'merchboard_merchad_rl_' ), $c->get( Logger::class ) )
		);
		$container->set(
			MeMerchAdController::class,
			static fn( Container $c ): MeMerchAdController => new MeMerchAdController( $c->get( CreatorContext::class ), $c->get( MerchAdRepository::class ), $c->get( MerchAdView::class ), $c->get( Logger::class ) )
		);

		$container->set( MerchCommandRepository::class, static fn( Container $c ): MerchCommandRepository => new MerchCommandRepository( $c->get( CreatorMetaStore::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set(
			MerchCommand::class,
			static fn( Container $c ): MerchCommand => new MerchCommand(
				$c->get( MerchCommandRepository::class ),
				static fn( int $creator_id ): string => self::collection_url( $c, $creator_id ),
				static fn( int $creator_id, ChatPlatform $platform, string $message ): bool => self::in_shop( $c, $creator_id ) && self::send( $c, $creator_id, $message, $platform ),
				$c->get( Logger::class )
			)
		);
		$container->set(
			MeMerchCommandController::class,
			static fn( Container $c ): MeMerchCommandController => new MeMerchCommandController(
				$c->get( CreatorContext::class ),
				$c->get( MerchCommandRepository::class ),
				static fn( int $creator_id ): string => self::collection_url( $c, $creator_id ),
				static function ( int $creator_id ) use ( $c ): array {
					$platforms = array();

					foreach ( array( ChatPlatform::Twitch, ChatPlatform::Kick ) as $platform ) {
						if ( $c->get( ChatbotChannelRepository::class )->find( $creator_id, $platform )->connected() ) {
							$platforms[] = $platform->value;
						}
					}

					return $platforms;
				},
				$c->get( Logger::class )
			)
		);
	}

	/**
	 * The link to a creator's collection: the creator's product category,
	 * else the shop (ADR-113 pkt. 5).
	 *
	 * @param Container $c          Container.
	 * @param int       $creator_id Creator.
	 */
	private static function collection_url( Container $c, int $creator_id ): string {
		try {
			foreach ( $c->get( CreatorCategoryService::class )->for_creator( $creator_id ) as $category ) {
				$link = get_term_link( $category->term_id, 'product_cat' );

				if ( is_string( $link ) ) {
					return $link;
				}
			}
		} catch ( DatabaseException $e ) {
			$c->get( Logger::class )->error( 'The creator category could not be read; the shop is linked instead.', $e->context() );
		}

		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';

		return '' !== $shop ? $shop : home_url( '/' );
	}

	/**
	 * Registers the Twitch Extension panel (ADR-112).
	 *
	 * @param Container $container Shared service container.
	 */
	private static function register_extension( Container $container ): void {
		$container->set(
			TwitchExtensionApp::class,
			static fn( Container $c ): TwitchExtensionApp => new TwitchExtensionApp( new ChatCipher( 'twitch-extension' ), $c->get( AuditTrail::class ), $c->get( Transaction::class ) )
		);
		$container->set(
			TwitchExtensionRepository::class,
			static fn( Container $c ): TwitchExtensionRepository => new TwitchExtensionRepository(
				$c->get( CreatorMetaStore::class ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				static fn( int $creator_id, int $product_id ): bool => $c->get( CreatorProducts::class )->owns( $creator_id, $product_id ),
				self::selection( $c )
			)
		);
		$container->set(
			TwitchExtensionPanel::class,
			static fn( Container $c ): TwitchExtensionPanel => new TwitchExtensionPanel(
				$c->get( TwitchExtensionRepository::class ),
				static function ( string $channel_id ) use ( $c ): ?int {
					$channel = $c->get( ChatbotChannelRepository::class )->find_by_broadcaster( ChatPlatform::Twitch, $channel_id );

					// Not for a creator who is off the website (ADR-156).
					return null !== $channel && $channel->connected() && self::in_shop( $c, $channel->creator_id ) ? $channel->creator_id : null;
				},
				static fn( int $creator_id ): string => $c->get( CreatorRepository::class )->find( $creator_id )->display_name ?? '',
				static fn( int $creator_id, int $limit ): array => $c->get( CreatorProducts::class )->newest( $creator_id, $limit ),
				static fn( int $product_id ): ?array => self::panel_product( $c->get( DesignCollections::class ), $product_id )
			)
		);
		$container->set(
			MeTwitchExtensionController::class,
			static fn( Container $c ): MeTwitchExtensionController => new MeTwitchExtensionController(
				$c->get( CreatorContext::class ),
				$c->get( TwitchExtensionRepository::class ),
				$c->get( TwitchExtensionPanel::class ),
				$c->get( TwitchExtensionApp::class ),
				static function ( int $creator_id ) use ( $c ): ?string {
					$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );

					return $channel->connected() ? $channel->broadcaster_login : null;
				},
				static fn(): bool => $c->get( TwitchAccount::class )->ready(),
				$c->get( Logger::class )
			)
		);
		$container->set(
			TwitchExtensionController::class,
			static fn( Container $c ): TwitchExtensionController => new TwitchExtensionController( $c->get( TwitchExtensionApp::class ), $c->get( TwitchExtensionPanel::class ), $c->get( Logger::class ) )
		);
	}

	/**
	 * A product as the Twitch Extension panel shows it: name and image of a
	 * published parent product that is visible, or hidden only by its
	 * collection; null otherwise (ADR-112 pkt. 2, ADR-120 pkt. 5).
	 *
	 * @param DesignCollections $collections The collections.
	 * @param int               $product_id  Parent product.
	 * @param string            $size        Image size.
	 * @return array{name: string, image: string|null, transparent: bool}|null
	 */
	private static function panel_product( DesignCollections $collections, int $product_id, string $size = 'woocommerce_thumbnail' ): ?array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof WC_Product || (int) $product->get_parent_id() > 0 || ! $collections->shown_in_channels( $product_id ) ) {
			return null;
		}

		$image_id = (int) $product->get_image_id();
		$image    = $image_id > 0 ? wp_get_attachment_image_url( $image_id, $size ) : false;

		return array(
			'name'        => wp_strip_all_tags( html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			'image'       => is_string( $image ) && '' !== $image ? $image : null,
			// A designer image without background (ADR-114).
			'transparent' => $image_id > 0 && '1' === get_post_meta( $image_id, DesignerMedia::TRANSPARENT, true ),
		);
	}

	/**
	 * Registers the gifting services (ADR-107).
	 *
	 * @param Container $container Shared service container.
	 */
	private static function register_gifting( Container $container ): void {
		$container->set( GiftRepository::class, static fn( Container $c ): GiftRepository => new GiftRepository( $c->get( wpdb::class ), $c->get( Transaction::class ) ) );
		$container->set(
			GiftingSettingsRepository::class,
			static fn( Container $c ): GiftingSettingsRepository => new GiftingSettingsRepository(
				$c->get( CreatorMetaStore::class ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				static fn( int $creator_id ): bool => null !== self::broadcaster( $c, $creator_id )
			)
		);
		// Free choice in a collection (ADR-120): what can be given and what a winner may choose.
		$container->set(
			FreeChoiceDesigns::class,
			static function ( Container $c ): FreeChoiceDesigns {
				$prices = new FreeChoicePrices(
					static fn( int $product_id ): ?int => $c->get( ProductCreatorLink::class )->creator_id( $product_id ),
					static fn( int $product_id, int $creator_id, float $price, int $variation_id ): ?float => $c->get( CreatorProfitDiscount::class )->per_unit( $product_id, $creator_id, $price, $variation_id ),
					$c->get( Logger::class )
				);

				return new FreeChoiceDesigns( $c->get( DesignCollections::class ), $prices->read( ... ) );
			}
		);
		$container->set( GiftCodes::class, static fn( Container $c ): GiftCodes => new GiftCodes( $c->get( GiftRepository::class ), $c->get( Logger::class ), $c->get( FreeChoiceDesigns::class ) ) );
		$container->set(
			GiftDraws::class,
			static fn( Container $c ): GiftDraws => new GiftDraws(
				$c->get( GiftRepository::class ),
				$c->get( GiftingSettingsRepository::class ),
				$c->get( GiftCodes::class ),
				static fn( int $creator_id, string $message ): bool => self::send( $c, $creator_id, $message ),
				static fn( int $creator_id ): bool => true === self::live( $c, $creator_id ),
				static fn( string $token ): string => ShopTwitchController::target_url( 'claim:' . $token ),
				self::product_name( ... ),
				static fn( string $hook, array $args, int $delay ): bool => $c->get( JobQueue::class )->enqueue( $hook, $args, $delay ),
				self::notify( ... ),
				$c->get( Logger::class ),
				static function ( int $gift_id ) use ( $c ): void {
					$c->get( GiftTicker::class )->start( $gift_id );
				}
			)
		);
		$container->set(
			GiftTicker::class,
			static fn( Container $c ): GiftTicker => new GiftTicker(
				$c->get( GiftDraws::class ),
				// Without waiting, as WordPress starts its own cron.
				static function ( string $url, array $body ): void {
					wp_remote_post(
						$url,
						array(
							'blocking'  => false,
							'timeout'   => 0.5,
							'body'      => $body,
							'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress' own filter for loopback requests.
						)
					);
				},
				$c->get( Logger::class )
			)
		);
		$container->set(
			GiftPurchase::class,
			static fn( Container $c ): GiftPurchase => new GiftPurchase(
				$c->get( GiftingSettingsRepository::class ),
				$c->get( GiftRepository::class ),
				static fn( int $product_id ): ?int => $c->get( DesignCollections::class )->is_collection( $product_id ) ? null : $c->get( ProductCreatorLink::class )->creator_id( $product_id ),
				// Live on Twitch, and on the website (ADR-156).
				static fn( int $creator_id ): ?bool => self::in_shop( $c, $creator_id ) ? self::live( $c, $creator_id ) : null,
				static function ( Gift $gift, int $of ) use ( $c ): void {
					$c->get( GiftDraws::class )->paid( $gift, $of );
				},
				$c->get( Logger::class ),
				// The gift box: the creator's name and Twitch channel (ADR-111).
				static function ( int $creator_id ) use ( $c ): ?array {
					try {
						$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );
						$name    = $c->get( CreatorRepository::class )->find( $creator_id )->display_name ?? '';
					} catch ( DatabaseException ) {
						return null;
					}

					return $channel->connected() && '' !== $channel->broadcaster_login ? array(
						'name'  => (string) $name,
						'login' => (string) $channel->broadcaster_login,
					) : null;
				},
				$c->get( DesignCollections::class ),
				$c->get( FreeChoiceDesigns::class )
			)
		);
		$container->set(
			MeTwitchGiftingController::class,
			static fn( Container $c ): MeTwitchGiftingController => new MeTwitchGiftingController(
				$c->get( CreatorContext::class ),
				$c->get( GiftingSettingsRepository::class ),
				$c->get( GiftRepository::class ),
				$c->get( GiftDraws::class ),
				static function ( int $creator_id ) use ( $c ): ?string {
					try {
						$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );
					} catch ( DatabaseException ) {
						return null;
					}

					return $channel->connected() ? $channel->broadcaster_login : null;
				},
				static fn(): bool => $c->get( TwitchAccount::class )->ready(),
				static fn( int $creator_id ): ?bool => self::live( $c, $creator_id ),
				self::product_name( ... ),
				$c->get( Logger::class )
			)
		);
		$container->set(
			GiftClaim::class,
			static fn( Container $c ): GiftClaim => new GiftClaim(
				$c->get( GiftRepository::class ),
				$c->get( GiftCodes::class ),
				$c->get( TwitchCustomerSession::class ),
				static fn( int $product_id ): array => array(
					'name'  => self::product_name( $product_id ),
					// Looked up at the click: a design can join or leave a collection (ADR-120).
					'url'   => self::design_url( $c->get( DesignCollections::class ), $product_id ),
					'image' => (string) get_the_post_thumbnail_url( $product_id, 'medium' ),
				),
				self::notify( ... ),
				$c->get( Logger::class ),
				$c->get( FreeChoiceDesigns::class )
			)
		);
	}

	/**
	 * Registers the giveaway links (ADR-110).
	 *
	 * @param Container $container Shared service container.
	 */
	private static function register_giveaways( Container $container ): void {
		$container->set( GiveawayRepository::class, static fn( Container $c ): GiveawayRepository => new GiveawayRepository( $c->get( wpdb::class ) ) );
		$container->set( GiveawayCost::class, static fn( Container $c ): GiveawayCost => new GiveawayCost( $c->get( CreatorProfitDiscount::class ), $c->get( DesignCollections::class ) ) );
		$container->set(
			Giveaways::class,
			static fn( Container $c ): Giveaways => new Giveaways(
				$c->get( GiveawayRepository::class ),
				$c->get( GiftRepository::class ),
				$c->get( GiftDraws::class ),
				static fn( int $product_id, int $creator_id, int $variation_id = 0 ): ?array => ! self::in_shop( $c, $creator_id ) ? null : $c->get( GiveawayCost::class )->quote( $product_id, $creator_id, $variation_id ),
				$c->get( PayoutBalances::class ),
				$c->get( PayoutRepository::class ),
				$c->get( PayoutAdjustmentRepository::class ),
				$c->get( Transaction::class ),
				$c->get( AuditTrail::class ),
				static fn( string $hook, array $args, int $delay ): bool => $c->get( JobQueue::class )->enqueue( $hook, $args, $delay ),
				static fn(): DateTimeImmutable => new DateTimeImmutable( 'now', wp_timezone() ),
				static fn( int $creator_id ): string => $c->get( CreatorRepository::class )->find( $creator_id )->display_name ?? '',
				self::product_name( ... ),
				static fn( int $creator_id ): string => $c->get( GiftingSettingsRepository::class )->find( $creator_id )->language,
				$c->get( Logger::class ),
				$c->get( FreeChoiceDesigns::class )
			)
		);
		$container->set(
			GiveawayCheckout::class,
			static fn( Container $c ): GiveawayCheckout => new GiveawayCheckout(
				$c->get( GiveawayRepository::class ),
				$c->get( Giveaways::class ),
				static fn(): ?int => $c->get( CreatorContext::class )->current()?->id,
				$c->get( Logger::class )
			)
		);
		$container->set(
			MeGiveawaysController::class,
			static fn( Container $c ): MeGiveawaysController => new MeGiveawaysController(
				$c->get( CreatorContext::class ),
				$c->get( Giveaways::class ),
				static fn( int $creator_id ): array => self::giveaway_products( $c, $creator_id ),
				static function ( int $creator_id ) use ( $c ): ?string {
					$units = $c->get( PayoutBalances::class )->in_currency( $creator_id, get_woocommerce_currency() )->available_units();

					return null === $units ? null : SalesAmount::format( $units );
				},
				static function ( int $creator_id ) use ( $c ): ?string {
					try {
						$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );
					} catch ( DatabaseException ) {
						return null;
					}

					return $channel->connected() ? $channel->broadcaster_login : null;
				},
				static fn(): bool => $c->get( TwitchAccount::class )->ready(),
				static fn( int $creator_id ): ?bool => self::live( $c, $creator_id ),
				self::product_name( ... ),
				static fn( string $token ): string => ShopTwitchController::target_url( 'claim:' . $token ),
				$c->get( Logger::class )
			)
		);
	}

	/**
	 * The creator's products that can be given away, with their price
	 * (ADR-110) and the collection that sells them (ADR-120): all of them, so
	 * every design can be chosen. A collection that can be given with free
	 * choice also has what that costs.
	 *
	 * @param Container $c          Container.
	 * @param int       $creator_id Creator.
	 * @return list<array{id: int, name: string, image: string, cost: string, currency: string, collection: array{id: int, name: string, free_choice_cost: string|null}|null, levels: list<array{variation_id: int, label: string, cost: string}>}>
	 * @throws DatabaseException When the pricing data cannot be read.
	 */
	private static function giveaway_products( Container $c, int $creator_id ): array {
		$products = array();
		$ids      = array();

		if ( ! self::in_shop( $c, $creator_id ) ) {
			return array();
		}

		$all   = $c->get( CreatorProducts::class );
		$pages = (int) ceil( $all->count( $creator_id ) / Pagination::MAX_PER_PAGE );

		for ( $page = 1; $page <= $pages; $page++ ) {
			array_push( $ids, ...$all->ids( $creator_id, new Pagination( $page, Pagination::MAX_PER_PAGE ) ) );
		}

		$collections = $c->get( DesignCollections::class );
		$free        = array();
		_prime_post_caches( $ids, true, true );

		foreach ( array_unique( $ids ) as $product_id ) {
			$quote = $c->get( GiveawayCost::class )->quote( $product_id, $creator_id );

			if ( null !== $quote ) {
				$collection = self::collection_data( $collections, $product_id );

				if ( null !== $collection ) {
					// Once per collection: every design's prices are read.
					if ( ! array_key_exists( $collection['id'], $free ) ) {
						$free[ $collection['id'] ] = self::free_choice_cost( $c, $collection['id'], $creator_id );
					}

					$collection['free_choice_cost'] = $free[ $collection['id'] ];
				}

				$products[] = array(
					'id'         => $product_id,
					'name'       => self::product_name( $product_id ),
					'image'      => (string) get_the_post_thumbnail_url( $product_id, 'thumbnail' ),
					'cost'       => $quote['cost'],
					'currency'   => $quote['currency'],
					// Version 2.16.3: the variant the code covers up to, when the variants cost different amounts.
					'levels'     => null === $collection ? $c->get( GiveawayCost::class )->levels( $product_id, $creator_id ) : array(),
					'collection' => $collection,
				);
			}
		}

		return $products;
	}

	/**
	 * What giving a collection away with free choice costs its creator, or
	 * null when it cannot be given so (ADR-120).
	 *
	 * @param Container $c             Container.
	 * @param int       $collection_id Collection.
	 * @param int       $creator_id    Creator.
	 * @throws DatabaseException When the pricing data cannot be read.
	 */
	private static function free_choice_cost( Container $c, int $collection_id, int $creator_id ): ?string {
		$offer = $c->get( FreeChoiceDesigns::class )->offer( $collection_id );

		if ( null === $offer || $creator_id !== $offer['creator'] ) {
			return null;
		}

		return $c->get( GiveawayCost::class )->quote( $offer['product_id'], $creator_id )['cost'] ?? null;
	}

	/**
	 * The collection a design is sold from, with its name, or null.
	 *
	 * @param DesignCollections $collections The collections.
	 * @param int               $product_id  Parent product.
	 * @return array{id: int, name: string}|null
	 */
	private static function collection_data( DesignCollections $collections, int $product_id ): ?array {
		$id = $collections->collection_of( $product_id );

		return null === $id ? null : array(
			'id'   => $id,
			'name' => self::product_name( $id ),
		);
	}

	/**
	 * Tells about a gift (`bought`, `won`, `claimed`, `returned`): the
	 * notifications and e-mails listen to `merchboard_gift_event`.
	 *
	 * @param string                $event Event.
	 * @param Gift                  $gift  The gift.
	 * @param array<string, string> $data  Event data (winner, code).
	 */
	private static function notify( string $event, Gift $gift, array $data ): void {
		// GiftDraws::EVENT_HOOK.
		do_action( 'merchboard_gift_event', $event, $gift, $data );
	}

	/**
	 * A product's page (the home page when it is gone).
	 *
	 * @param int $product_id Product.
	 */
	private static function product_url( int $product_id ): string {
		$url = get_permalink( $product_id );

		return is_string( $url ) && '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * A saved selection of the panel or the ad: a collection in it is the
	 * creator's designs in that collection (ADR-120).
	 *
	 * @param Container $c Container.
	 * @return \Closure(int, list<int>): list<int>
	 */
	private static function selection( Container $c ): \Closure {
		return static fn( int $creator_id, array $ids ): array => $c->get( DesignCollections::class )->as_designs( array_values( array_filter( $ids, 'is_int' ) ), static fn( int $product_id ): bool => $c->get( CreatorProducts::class )->owns( $creator_id, $product_id ) );
	}

	/**
	 * Where a product is bought now: a collected design on its collection's
	 * page (ADR-120 pkt. 6).
	 *
	 * @param DesignCollections $collections The collections.
	 * @param int               $product_id  Parent product.
	 */
	private static function design_url( DesignCollections $collections, int $product_id ): string {
		$url = $collections->design_url( $product_id );

		return '' === $url ? home_url( '/' ) : $url;
	}

	/**
	 * A product's name ('' when it is gone).
	 *
	 * @param int $product_id Product.
	 */
	private static function product_name( int $product_id ): string {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		return $product instanceof WC_Product ? (string) $product->get_name() : '';
	}

	/**
	 * Whether a creator is live in the shop (ADR-156), not on Twitch. A failed
	 * read counts as not.
	 *
	 * @param Container $c          Container.
	 * @param int       $creator_id Creator.
	 */
	private static function in_shop( Container $c, int $creator_id ): bool {
		try {
			return true === $c->get( CreatorRepository::class )->find( $creator_id )?->is_live();
		} catch ( DatabaseException ) {
			return false;
		}
	}

	/**
	 * A creator's connected Twitch channel id, or null.
	 *
	 * @param Container $c          Container.
	 * @param int       $creator_id Creator.
	 */
	private static function broadcaster( Container $c, int $creator_id ): ?string {
		try {
			$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, ChatPlatform::Twitch );
		} catch ( DatabaseException ) {
			return null;
		}

		return $channel->connected() ? $channel->broadcaster_id : null;
	}

	/**
	 * Whether a creator is live on Twitch; null without a connected channel.
	 * In the test mode (set by an administrator) the creator counts as live.
	 *
	 * @param Container $c          Container.
	 * @param int       $creator_id Creator.
	 */
	private static function live( Container $c, int $creator_id ): ?bool {
		$broadcaster = self::broadcaster( $c, $creator_id );

		if ( null === $broadcaster ) {
			return null;
		}

		return $c->get( GiftingSettingsRepository::class )->find( $creator_id )->test_mode || $c->get( TwitchLiveStatus::class )->live( $broadcaster );
	}

	/**
	 * Sends a chat message in a creator's Twitch channel now (the gift
	 * messages go out even when the creator's order messages are off).
	 *
	 * @param Container    $c          Container.
	 * @param int          $creator_id Creator.
	 * @param string       $message    Message.
	 * @param ChatPlatform $platform   The channel's platform.
	 * @return bool Whether Twitch took it.
	 */
	private static function send( Container $c, int $creator_id, string $message, ChatPlatform $platform = ChatPlatform::Twitch ): bool {
		try {
			$channel = $c->get( ChatbotChannelRepository::class )->find( $creator_id, $platform );

			return 'sent' === $c->get( ChatSender::class )->send_now( $channel, $message )['result'];
		} catch ( ChatbotException | DatabaseException $e ) {
			$c->get( Logger::class )->error(
				'A chat message could not be sent.',
				array(
					'creator_id' => $creator_id,
					'reason'     => $e instanceof ChatbotException ? $e->reason() : $e->getMessage(),
				)
			);

			return false;
		}
	}

	/**
	 * The creator's profit percent in basis points (rounded down) per parent product:
	 * the creator's profit on a unit priced 100 (the share, or a designer
	 * product's profit ÷ list price), as the cap per line uses it. Products
	 * that are not the creator's are left out.
	 *
	 * @param Container      $c           Container.
	 * @param int            $creator_id  Creator.
	 * @param list<int>|null $product_ids Products; null for all the creator's.
	 * @return array<int, int>
	 */
	private static function profit_percents( Container $c, int $creator_id, ?array $product_ids ): array {
		if ( null === $product_ids ) {
			$products    = $c->get( CreatorProducts::class );
			$product_ids = array();
			$pages       = (int) ceil( $products->count( $creator_id ) / Pagination::MAX_PER_PAGE );

			for ( $page = 1; $page <= $pages; $page++ ) {
				array_push( $product_ids, ...$products->ids( $creator_id, new Pagination( $page, Pagination::MAX_PER_PAGE ) ) );
			}
		}

		$percents = array();

		foreach ( $product_ids as $product_id ) {
			$profit = $c->get( CreatorProfitDiscount::class )->per_unit( $product_id, $creator_id, 100.0 );

			if ( null !== $profit ) {
				$percents[ $product_id ] = (int) floor( $profit * 100 + 1e-6 );
			}
		}

		return $percents;
	}

	/**
	 * The creators whose own creator code is in the cart (ADR-068).
	 *
	 * @param Container $c Container.
	 * @return list<int>
	 */
	private static function coded_creators( Container $c ): array {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart instanceof WC_Cart ) {
			return array();
		}

		static $known = array();
		$creators     = array();

		foreach ( $cart->get_applied_coupons() as $code ) {
			$code = CouponCode::normalize( (string) $code );

			if ( ! array_key_exists( $code, $known ) ) {
				$known[ $code ] = $c->get( CreatorCodeRepository::class )->active_for_code( $code )?->creator_id;
			}

			if ( null !== $known[ $code ] ) {
				$creators[ $known[ $code ] ] = $known[ $code ];
			}
		}

		return array_values( $creators );
	}
}
