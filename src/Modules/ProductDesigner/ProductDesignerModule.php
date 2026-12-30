<?php
/**
 * The product designer module.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner;

use DateTimeImmutable;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Container;
use MerchBoard\Modules\Admin\Approvals\ApprovalsPage;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Database\NamedLock;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Module;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Alerts\Fonts\AlertFonts;
use MerchBoard\Core\Security\ProtectedProductMeta;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\GoLive\GoLiveRequests;
use MerchBoard\Modules\ProductDesigner\Bases\BasePriceSchedule;
use MerchBoard\Modules\Notifications\Admin\NotificationSwitches;
use MerchBoard\Modules\Notifications\NotificationSender;
use MerchBoard\Modules\Notifications\NotificationSettings;
use MerchBoard\Modules\Notifications\NotificationTypes;
use MerchBoard\Modules\ProductDesigner\Admin\BaseProductActions;
use MerchBoard\Modules\ProductDesigner\Admin\BlankImagesActions;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\Admin\BaseProductsPage;
use MerchBoard\Modules\ProductDesigner\Admin\CampaignActions;
use MerchBoard\Modules\ProductDesigner\Admin\CampaignsPage;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerAssetDownload;
use MerchBoard\Modules\ProductDesigner\Admin\ModelTemplateDownload;
use MerchBoard\Modules\ProductDesigner\Admin\PrintifyThumbnails;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerNotificationActions;
use MerchBoard\Modules\ProductDesigner\Admin\CreatorDesignsActions;
use MerchBoard\Modules\ProductDesigner\Admin\CreatorDesignsSection;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerReviewActions;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerStitchedPhotoActions;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerVersionFiles;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerCutoutsPage;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerStitchedPage;
use MerchBoard\Modules\ProductDesigner\Admin\ProductWishActions;
use MerchBoard\Modules\ProductDesigner\Admin\ProductWishesPage;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerCutouts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedRefresh;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoStitchedPreviews;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerFeesSection;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerMenu;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerSettingsActions;
use MerchBoard\Modules\ProductDesigner\Admin\DesignsPage;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Campaigns\CampaignRepository;
use MerchBoard\Modules\ProductDesigner\Campaigns\CampaignService;
use MerchBoard\Modules\ProductDesigner\Campaigns\DesignerCampaigns;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerAdminProducts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerShop;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerApply;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerRepricing;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerBaseNames;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerBaseRename;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerCloseUpCleanup;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSkus;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerNameSeparator;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerTagSync;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariantSync;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerWeightSync;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerRetirement;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerReview;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedPhotos;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Files\ClipartLibrary;
use MerchBoard\Modules\ProductDesigner\Files\CreatorUploads;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFeeCheckout;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFeeRepository;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFees;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileCrop;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileDpi;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulApi;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogImport;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoAccount;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoApi;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoBleed;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PreviewQuota;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulToken;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyApi;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulGuides;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulModelSides;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelSides;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyShapes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyTemplates;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiAccount;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiApi;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiFulfillment;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiMockups;
use MerchBoard\Modules\ProductDesigner\Providers\ProviderTaskRepository;
use MerchBoard\Modules\ProductDesigner\Providers\SignedPrintFiles;
use MerchBoard\Modules\ProductDesigner\Providers\BlankPrintFiles;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;
use MerchBoard\Modules\ProductDesigner\Rest\MeWishesController;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishes;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishRepository;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerOrderFiles;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\MetaCatalogExclusion;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerSettingsSection;
use MerchBoard\Modules\WooCommerce\CreatorCategoryRepository;
use MerchBoard\Modules\WooCommerce\CreatorCodes\CreatorCodeRepository;
use MerchBoard\Modules\WooCommerce\JobQueue;
use MerchBoard\Modules\WooCommerce\Pricing\DesignerCampaignSource;
use MerchBoard\Modules\WooCommerce\Pricing\DesignerPriceSource;
use MerchBoard\Modules\WooCommerce\Pricing\PricingProductStore;
use MerchBoard\Modules\WooCommerce\Pricing\SalesLinePricingRepository;
use MerchBoard\Modules\WooCommerce\ProductCreatorLink;
use MerchBoard\Modules\WooCommerce\Payouts\PayoutRepository;
use MerchBoard\Modules\WooCommerce\Payouts\Recalculation\PayoutAdjustmentRepository;
use MerchBoard\Modules\WooCommerce\Sales\CountedOrderStatuses;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * The creators' product designer (phase 30, ADR-080–082,
 * docs/features/product-designer.md). Loaded only with WooCommerce, because
 * designer products become WooCommerce products. Step 30.2 adds the
 * foundation: the switches on the settings screen and the creator cleanup;
 * 30.3 the price source of the settlement (always registered, also with the
 * designer switched off, so a designer product never falls back to the
 * share model); 30.4 the company's campaigns (Merch Dashboard → Campaigns
 * and the campaign of each designer line at the sale); 30.5 the legacy guard
 * and the only writer of designer products (used from 30.10 on); 30.6 the
 * base products and cliparts (Merch Dashboard → Base products); 30.8 the
 * designer in the creator's dashboard (section "Designer", `/me/designer`)
 * with uploads and drafts; the following steps add submission, approval
 * and the providers.
 */
final class ProductDesignerModule implements Module {

	/**
	 * Module id.
	 */
	public function id(): string {
		return 'product_designer';
	}

	/**
	 * Registers services and hooks.
	 *
	 * @param Container $container Shared service container.
	 */
	public function register( Container $container ): void {
		$container->set( DesignerSettings::class, static fn( Container $c ): DesignerSettings => new DesignerSettings( $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		// Printful (step 30.12, ADR-081): the token, the API, the import and the mockups.
		$container->set( PrintfulToken::class, static fn( Container $c ): PrintfulToken => new PrintfulToken( $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( PrintfulApi::class, static fn( Container $c ): PrintfulApi => new PrintfulApi( $c->get( PrintfulToken::class ) ) );
		$container->set( ProviderTaskRepository::class, static fn( Container $c ): ProviderTaskRepository => new ProviderTaskRepository( $c->get( wpdb::class ) ) );
		$container->set( SignedPrintFiles::class, static fn( Container $c ): SignedPrintFiles => new SignedPrintFiles( $c->get( DesignerProductRepository::class ), $c->get( DesignerFiles::class ), new PrintFileDpi( $c->get( BaseProductRepository::class ) ), new PrintFileCrop( $c->get( DesignerFiles::class ) ) ) );
		$container->set( PrintfulCatalog::class, static fn( Container $c ): PrintfulCatalog => new PrintfulCatalog( $c->get( PrintfulApi::class ) ) );
		$container->set(
			PrintfulMockups::class,
			static fn( Container $c ): PrintfulMockups => new PrintfulMockups(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( PrintfulApi::class ),
				$c->get( ProviderTaskRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// Gelato (step 30.13, ADR-082): the key and store, the API, the template import and the mockups.
		$container->set( GelatoAccount::class, static fn( Container $c ): GelatoAccount => new GelatoAccount( $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( GelatoApi::class, static fn( Container $c ): GelatoApi => new GelatoApi( $c->get( GelatoAccount::class ) ) );
		$container->set( GelatoCatalog::class, static fn( Container $c ): GelatoCatalog => new GelatoCatalog( $c->get( GelatoApi::class ) ) );
		// Printify (ADR-087): the token, the API and the catalog.
		$container->set( PrintifyAccount::class, static fn( Container $c ): PrintifyAccount => new PrintifyAccount( $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( PrintifyApi::class, static fn( Container $c ): PrintifyApi => new PrintifyApi( $c->get( PrintifyAccount::class ) ) );
		$container->set( PrintifyCatalog::class, static fn( Container $c ): PrintifyCatalog => new PrintifyCatalog( $c->get( PrintifyApi::class ), $c->get( DesignerFiles::class ), $c->get( JobQueue::class ), 3.0, $c->get( PrintifyAccount::class ) ) );
		$container->set( PrintifyThumbnails::class, static fn( Container $c ): PrintifyThumbnails => new PrintifyThumbnails( $c->get( PrintifyCatalog::class ) ) );
		// Prodigi (ADR-084): the key, the API, the catalogue and the mockups.
		$container->set( ProdigiAccount::class, static fn( Container $c ): ProdigiAccount => new ProdigiAccount( $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( ProdigiApi::class, static fn( Container $c ): ProdigiApi => new ProdigiApi( $c->get( ProdigiAccount::class ) ) );
		$container->set( ProdigiCatalog::class, static fn( Container $c ): ProdigiCatalog => new ProdigiCatalog( $c->get( ProdigiApi::class ) ) );
		// Step 79.3: where Prodigi makes a base product for Denmark (quotes, no order).
		$container->set( ProdigiFulfillment::class, static fn( Container $c ): ProdigiFulfillment => new ProdigiFulfillment( $c->get( ProdigiApi::class ), $c->get( BaseProductRepository::class ), $c->get( Logger::class ) ) );
		$container->set(
			ProdigiMockups::class,
			static fn( Container $c ): ProdigiMockups => new ProdigiMockups(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( ProdigiApi::class ),
				$c->get( ProviderTaskRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// The catalog import (review 30.15): the providers' photos are our own downloads, moved, not taken as uploads.
		$container->set(
			CatalogImport::class,
			static fn( Container $c ): CatalogImport => new CatalogImport(
				$c->get( wpdb::class ),
				$c->get( BaseProductRepository::class ),
				new BaseProductService( $c->get( BaseProductRepository::class ), $c->get( DesignerAssetRepository::class ), self::downloads(), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( PricingProductStore::class )->decimals(), get_woocommerce_currency() ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				$c->get( PricingProductStore::class )->decimals(),
				plugin_dir_url( dirname( __DIR__, 3 ) . '/merchboard.php' ) . 'assets/designer/',
				$c->get( PrintfulCatalog::class ),
				$c->get( GelatoCatalog::class ),
				$c->get( ProdigiCatalog::class ),
				$c->get( PrintifyCatalog::class )
			)
		);
		$container->set(
			CatalogPhotos::class,
			static fn( Container $c ): CatalogPhotos => new CatalogPhotos(
				$c->get( wpdb::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerAssetRepository::class ),
				self::downloads(),
				$c->get( Transaction::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				plugin_dir_url( dirname( __DIR__, 3 ) . '/merchboard.php' ) . 'assets/designer/',
				$c->get( PrintfulApi::class ),
				$c->get( GelatoApi::class ),
				$c->get( ProdigiApi::class ),
				$c->get( PrintifyApi::class ),
				$c->get( PrintifyAccount::class ),
				$c->get( PrintifyCatalog::class )
			)
		);
		// Phase 82 (ADR-144): the catalog's photos per model of a Printify base product.
		$container->set(
			PrintifyModelPhotos::class,
			static fn( Container $c ): PrintifyModelPhotos => new PrintifyModelPhotos(
				$c->get( wpdb::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerAssetRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				$c->get( PrintifyApi::class ),
				$c->get( PrintifyAccount::class ),
				$c->get( PrintifyCatalog::class )
			)
		);
		// Phase 89 (ADR-153): the catalog's photos per phone model of a Printful base product.
		$container->set(
			PrintfulModelPhotos::class,
			static fn( Container $c ): PrintfulModelPhotos => new PrintfulModelPhotos(
				$c->get( wpdb::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerAssetRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				$c->get( PrintfulApi::class )
			)
		);
		// Phase 86 (ADR-150): Printful's own template of each phone model.
		$container->set(
			PrintfulGuides::class,
			static fn( Container $c ): PrintfulGuides => new PrintfulGuides(
				$c->get( wpdb::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerAssetRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				$c->get( PrintfulApi::class )
			)
		);
		// Phase 84 (ADR-146): the shape of each model, measured at Printify.
		$container->set(
			PrintifyShapes::class,
			static fn( Container $c ): PrintifyShapes => new PrintifyShapes(
				$c->get( wpdb::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				$c->get( PrintifyApi::class ),
				$c->get( PrintifyAccount::class ),
				$c->get( PrintifyCatalog::class )
			)
		);
		$container->set(
			GelatoMockups::class,
			static fn( Container $c ): GelatoMockups => new GelatoMockups(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( GelatoApi::class ),
				$c->get( ProviderTaskRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				$c->get( GelatoStitchedPreviews::class )
			)
		);
		$container->set(
			PrintifyMockups::class,
			static fn( Container $c ): PrintifyMockups => new PrintifyMockups(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( PrintifyApi::class ),
				$c->get( PrintifyAccount::class ),
				$c->get( PrintifyCatalog::class ),
				$c->get( ProviderTaskRepository::class ),
				self::downloads(),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		$container->set( DesignerSettingsSection::class, static fn( Container $c ): DesignerSettingsSection => new DesignerSettingsSection( $c->get( PrintfulToken::class ), $c->get( GelatoAccount::class ), $c->get( ProdigiAccount::class ), $c->get( PrintifyAccount::class ) ) );
		$container->set( DesignerMenu::class, static fn( Container $c ): DesignerMenu => new DesignerMenu( $c->get( DesignsPage::class ), $c->get( BaseProductsPage::class ), $c->get( CampaignsPage::class ), $c->get( DesignerSettingsSection::class ), $c->get( DesignerFeesSection::class ) ) );
		$container->set( DesignerFeeRepository::class, static fn( Container $c ): DesignerFeeRepository => new DesignerFeeRepository( $c->get( wpdb::class ) ) );
		$container->set(
			DesignerFees::class,
			static fn( Container $c ): DesignerFees => new DesignerFees(
				$c->get( DesignerFeeRepository::class ),
				$c->get( PayoutRepository::class ),
				$c->get( PayoutAdjustmentRepository::class ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				$c->get( DesignerFiles::class ),
				$c->get( JobQueue::class ),
				$c->get( CountedOrderStatuses::class ),
				$c->get( Logger::class ),
				static fn(): DateTimeImmutable => new DateTimeImmutable( 'now', wp_timezone() ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class )
			)
		);
		$container->set( DesignerFeesSection::class, static fn( Container $c ): DesignerFeesSection => new DesignerFeesSection( $c->get( DesignerFees::class ), $c->get( DesignerFeeRepository::class ), $c->get( Logger::class ) ) );
		$container->set( DesignerShop::class, static fn( Container $c ): DesignerShop => new DesignerShop( $c->get( DesignerProductRepository::class ), $c->get( DesignerDrafts::class ), $c->get( DesignerProductGuard::class ), $c->get( WooCommerceDesignerWriter::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( DesignerFiles::class ), $c->get( BaseProductRepository::class ) ) );
		$container->set( ThreadPacks::class, static fn( Container $c ): ThreadPacks => new ThreadPacks( $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( BaseProductRepository::class ) ) );
		$container->set( DesignerSettingsActions::class, static fn( Container $c ): DesignerSettingsActions => new DesignerSettingsActions( $c->get( DesignerSettings::class ), $c->get( Logger::class ), $c->get( PrintfulToken::class ), $c->get( GelatoAccount::class ), $c->get( ThreadPacks::class ), $c->get( ProdigiAccount::class ), $c->get( PrintifyAccount::class ) ) );
		$container->set( DesignerPriceSource::class, static fn( Container $c ): DesignerPriceSource => new DesignerPrices( $c->get( wpdb::class ), $c->get( PricingProductStore::class ) ) );
		$container->set( CampaignRepository::class, static fn( Container $c ): CampaignRepository => new CampaignRepository( $c->get( wpdb::class ) ) );
		$container->set( CampaignService::class, static fn( Container $c ): CampaignService => new CampaignService( $c->get( CampaignRepository::class ), $c->get( CreatorCodeRepository::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( DesignerCampaignSource::class, static fn( Container $c ): DesignerCampaignSource => new DesignerCampaigns( $c->get( CampaignRepository::class ), new SalesLinePricingRepository( $c->get( wpdb::class ) ) ) );
		$container->set( CampaignsPage::class, static fn( Container $c ): CampaignsPage => new CampaignsPage( $c->get( CampaignRepository::class ) ) );
		$container->set( CampaignActions::class, static fn( Container $c ): CampaignActions => new CampaignActions( $c->get( CampaignService::class ), $c->get( Logger::class ) ) );
		// The legacy guard and the only writer of designer products (ADR-080 pkt. 7).
		$container->set( DesignerProductGuard::class, static fn( Container $c ): DesignerProductGuard => new DesignerProductGuard( $c->get( wpdb::class ), $c->get( ProtectedProductMeta::class ), $c->get( Logger::class ) ) );
		$container->set( WooCommerceDesignerWriter::class, static fn( Container $c ): WooCommerceDesignerWriter => new WooCommerceDesignerWriter( $c->get( DesignerProductGuard::class ) ) );
		// Base products, their template layers and the cliparts (ADR-080 pkt. 2, step 30.6).
		$container->set( DesignerFiles::class, static fn(): DesignerFiles => new DesignerFiles() );
		$container->set( DesignerAssetRepository::class, static fn( Container $c ): DesignerAssetRepository => new DesignerAssetRepository( $c->get( wpdb::class ) ) );
		$container->set( BaseProductRepository::class, static fn( Container $c ): BaseProductRepository => new BaseProductRepository( $c->get( wpdb::class ) ) );
		// Price increases of base products wait 14 days (ADR-094).
		$container->set( BasePriceSchedule::class, static fn( Container $c ): BasePriceSchedule => new BasePriceSchedule( $c->get( BaseProductRepository::class ), $c->get( DesignerProductRepository::class ), $c->get( AuditTrail::class ), $c->get( Logger::class ) ) );
		$container->set( BaseProductService::class, static fn( Container $c ): BaseProductService => new BaseProductService( $c->get( BaseProductRepository::class ), $c->get( DesignerAssetRepository::class ), $c->get( DesignerFiles::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( PricingProductStore::class )->decimals(), get_woocommerce_currency(), $c->get( BasePriceSchedule::class ) ) );
		// The prices whose date has come are set at most once an hour, after the response.
		add_action(
			'shutdown',
			static function () use ( $container ): void {
				if ( false !== get_transient( 'merchboard_designer_price_check' ) || array() === get_option( BasePriceSchedule::OPTION, array() ) ) {
					return;
				}

				set_transient( 'merchboard_designer_price_check', 1, HOUR_IN_SECONDS );
				$container->get( BasePriceSchedule::class )->apply_due();
			}
		);
		$container->set( ClipartLibrary::class, static fn( Container $c ): ClipartLibrary => new ClipartLibrary( $c->get( DesignerAssetRepository::class ), $c->get( DesignerFiles::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( BaseProductsPage::class, static fn( Container $c ): BaseProductsPage => new BaseProductsPage( $c->get( BaseProductRepository::class ), $c->get( DesignerAssetRepository::class ), $c->get( PricingProductStore::class )->decimals(), get_woocommerce_currency(), dirname( __DIR__, 3 ) . '/', plugin_dir_url( dirname( __DIR__, 3 ) . '/merchboard.php' ), $c->get( PrintfulToken::class )->configured(), $c->get( GelatoAccount::class )->configured(), $c->get( CatalogImport::class ), $c->get( PrintfulCatalog::class ), $c->get( GelatoCatalog::class ), $c->get( ProdigiCatalog::class ), $c->get( ProdigiAccount::class )->configured(), $c->get( PrintifyCatalog::class ), $c->get( PrintifyAccount::class )->configured(), $c->get( CreatorRepository::class ) ) );
		// Phase 65: the pictures of the blank products, made by the administrator's browser.
		$container->set( BlankImages::class, static fn( Container $c ): BlankImages => new BlankImages( $c->get( BaseProductRepository::class ), $c->get( DesignerAssetRepository::class ), $c->get( DesignerFiles::class ), $c->get( Transaction::class ) ) );
		$container->set( BlankImagesActions::class, static fn( Container $c ): BlankImagesActions => new BlankImagesActions( $c->get( BlankImages::class ), $c->get( Logger::class ) ) );
		$container->set( BaseProductActions::class, static fn( Container $c ): BaseProductActions => new BaseProductActions( $c->get( BaseProductService::class ), $c->get( ClipartLibrary::class ), $c->get( Logger::class ), $c->get( CatalogImport::class ), $c->get( BasePriceSchedule::class ), new GelatoBleed( $c->get( GelatoApi::class ), $c->get( BaseProductRepository::class ), $c->get( BaseProductService::class ) ), $c->get( CatalogPhotos::class ), $c->get( DesignerBaseRename::class ), $c->get( ProdigiFulfillment::class ), new PrintifyTemplates( $c->get( BaseProductRepository::class ), $c->get( BaseProductService::class ), $c->get( PrintifyApi::class ) ), $c->get( PrintifyShapes::class ), new PrintifyModelSides( $c->get( BaseProductRepository::class ), $c->get( BaseProductService::class ), $c->get( PrintifyApi::class ) ), new PrintfulModelSides( $c->get( BaseProductRepository::class ), $c->get( BaseProductService::class ), $c->get( PrintfulCatalog::class ) ), $c->get( PrintfulGuides::class ) ) );
		$container->set( DesignerAssetDownload::class, static fn( Container $c ): DesignerAssetDownload => new DesignerAssetDownload( $c->get( DesignerAssetRepository::class ), $c->get( DesignerFiles::class ) ) );
		$container->set( ModelTemplateDownload::class, static fn( Container $c ): ModelTemplateDownload => new ModelTemplateDownload( $c->get( BaseProductRepository::class ) ) );
		// The creator's designer: drafts, uploads and `/me/designer` (step 30.8).
		$container->set( DesignerProductRepository::class, static fn( Container $c ): DesignerProductRepository => new DesignerProductRepository( $c->get( wpdb::class ) ) );
		$container->set( DesignerDrafts::class, static fn( Container $c ): DesignerDrafts => new DesignerDrafts( $c->get( DesignerProductRepository::class ), $c->get( BaseProductRepository::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( PricingProductStore::class )->decimals(), $c->get( DesignerFiles::class ), new DesignerBaseNames( $c->get( AuditRepository::class ) ) ) );
		$container->set( DesignerSubmissions::class, static fn( Container $c ): DesignerSubmissions => new DesignerSubmissions( $c->get( DesignerProductRepository::class ), $c->get( BaseProductRepository::class ), $c->get( DesignerFiles::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( PricingProductStore::class )->decimals(), $c->get( DesignerFees::class ), $c->get( DesignerAssetRepository::class ) ) );
		$container->set( CreatorUploads::class, static fn( Container $c ): CreatorUploads => new CreatorUploads( $c->get( DesignerAssetRepository::class ), $c->get( DesignerFiles::class ) ) );
		$container->set(
			MeDesignerController::class,
			static fn( Container $c ): MeDesignerController => new MeDesignerController(
				$c->get( CreatorContext::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( DesignerDrafts::class ),
				$c->get( DesignerSubmissions::class ),
				$c->get( DesignerAssetRepository::class ),
				$c->get( DesignerFiles::class ),
				$c->get( CreatorUploads::class ),
				$c->get( AlertFonts::class ),
				$c->get( Logger::class ),
				$c->get( DesignerShop::class ),
				$c->get( PrintfulMockups::class ),
				$c->get( ProdigiMockups::class ),
				new PreviewQuota( new NamedLock( $c->get( wpdb::class ) ) ),
				$c->get( GelatoMockups::class ),
				$c->get( PrintifyMockups::class )
			)
		);
		// The approval queue and the designer's notifications (step 30.9).
		$container->set( DesignsPage::class, static fn( Container $c ): DesignsPage => new DesignsPage( $c->get( DesignerProductRepository::class ), $c->get( BaseProductRepository::class ), $c->get( CreatorRepository::class ), $c->get( NotificationTypes::class ), $c->get( NotificationSwitches::class ), $c->get( PricingProductStore::class )->decimals(), $c->get( DesignerAssetRepository::class ) ) );
		$container->set( DesignerNotificationActions::class, static fn( Container $c ): DesignerNotificationActions => new DesignerNotificationActions( $c->get( NotificationSettings::class ), $c->get( NotificationTypes::class ), $c->get( NotificationSender::class ), $c->get( Logger::class ) ) );
		// Approval and the apply pipeline into WooCommerce (step 30.10).
		$container->set( DesignerMedia::class, static fn( Container $c ): DesignerMedia => new DesignerMedia( $c->get( DesignerFiles::class ) ) );
		// The images without background of products approved before (ADR-114).
		$container->set(
			DesignerCutouts::class,
			static fn( Container $c ): DesignerCutouts => new DesignerCutouts(
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerFiles::class ),
				$c->get( DesignerMedia::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( AuditTrail::class ),
				$c->get( DesignerAssetRepository::class )
			)
		);
		$container->set( DesignerCutoutsPage::class, static fn( Container $c ): DesignerCutoutsPage => new DesignerCutoutsPage( $c->get( DesignerCutouts::class ), $c->get( CreatorRepository::class ), $c->get( Logger::class ), dirname( __DIR__, 3 ) . '/', plugin_dir_url( dirname( __DIR__, 3 ) . '/merchboard.php' ), $c->get( BaseProductService::class ) ) );
		$container->set(
			DesignerApply::class,
			static fn( Container $c ): DesignerApply => new DesignerApply(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( CreatorRepository::class ),
				$c->get( CreatorCategoryRepository::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( DesignerMedia::class ),
				static fn( int $product, int $creator, array $context ): array => $c->get( ProductCreatorLink::class )->apply_designer_link( $product, $creator, $context ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				$c->get( Logger::class ),
				$c->get( PricingProductStore::class )->decimals(),
				static function ( int $product ) use ( $c ): void {
					$c->get( DesignerRepricing::class )->schedule( $product );
				},
				static function ( int $version ) use ( $c ): void {
					$c->get( JobQueue::class )->enqueue( DesignerApply::HOOK, array( $version ), 30 );
				}
			)
		);
		// A new base price and a retired base product (step 30.11).
		$container->set(
			DesignerRepricing::class,
			static fn( Container $c ): DesignerRepricing => new DesignerRepricing(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( AuditTrail::class ),
				$c->get( Logger::class ),
				$c->get( PricingProductStore::class )->decimals()
			)
		);
		// The base product's product tags on its products in the shop (ADR-100).
		$container->set(
			DesignerTagSync::class,
			static fn( Container $c ): DesignerTagSync => new DesignerTagSync(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// Phase 71: the base product's weight on its products in the shop.
		$container->set(
			DesignerWeightSync::class,
			static fn( Container $c ): DesignerWeightSync => new DesignerWeightSync(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( BaseProductService::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// Step 79.3: the variations a base product's production locations allow, on its products in the shop.
		$container->set(
			DesignerVariantSync::class,
			static fn( Container $c ): DesignerVariantSync => new DesignerVariantSync(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( DesignerApply::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// Phase 72: the base product's current name in its products' names.
		$container->set(
			DesignerBaseRename::class,
			static fn( Container $c ): DesignerBaseRename => new DesignerBaseRename(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( CreatorRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( AuditTrail::class ),
				$c->get( AuditRepository::class ),
				$c->get( Logger::class )
			)
		);
		// Designer products stay out of Meta's catalog (1.7.7).
		$container->set(
			MetaCatalogExclusion::class,
			static fn( Container $c ): MetaCatalogExclusion => new MetaCatalogExclusion(
				$c->get( DesignerProductRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// " - " before the creator's addition in the names from before (ADR-102).
		$container->set(
			DesignerNameSeparator::class,
			static fn( Container $c ): DesignerNameSeparator => new DesignerNameSeparator(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( CreatorRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				new DesignerBaseNames( $c->get( AuditRepository::class ) )
			)
		);
		// Phase 77: the embroidery close-ups out of the images of products in the shop, once.
		$container->set(
			DesignerCloseUpCleanup::class,
			static fn( Container $c ): DesignerCloseUpCleanup => new DesignerCloseUpCleanup(
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( DesignerMedia::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		// SKUs for the products from before (ADR-162).
		$container->set(
			DesignerSkus::class,
			static fn( Container $c ): DesignerSkus => new DesignerSkus(
				$c->get( DesignerProductRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		$container->set(
			DesignerRetirement::class,
			static fn( Container $c ): DesignerRetirement => new DesignerRetirement(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( JobQueue::class ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				$c->get( Logger::class )
			)
		);
		$container->set(
			DesignerReview::class,
			static fn( Container $c ): DesignerReview => new DesignerReview(
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( AuditTrail::class ),
				$c->get( Transaction::class ),
				$c->get( JobQueue::class ),
				$c->get( PricingProductStore::class )->decimals(),
				static function ( int $version ) use ( $c ): void {
					$c->get( DesignerApply::class )->run( $version );
				},
				$c->get( DesignerFees::class )
			)
		);
		$container->set( DesignerAdminProducts::class, static fn( Container $c ): DesignerAdminProducts => new DesignerAdminProducts( $c->get( DesignerProductRepository::class ), $c->get( BaseProductRepository::class ), $c->get( DesignerDrafts::class ), $c->get( DesignerProductGuard::class ), $c->get( WooCommerceDesignerWriter::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), $c->get( DesignerFiles::class ) ) );
		$container->set( CreatorDesignsSection::class, static fn( Container $c ): CreatorDesignsSection => new CreatorDesignsSection( $c->get( DesignerAdminProducts::class ), $c->get( Logger::class ) ) );
		$container->set( CreatorDesignsActions::class, static fn( Container $c ): CreatorDesignsActions => new CreatorDesignsActions( $c->get( DesignerAdminProducts::class ), $c->get( CreatorRepository::class ), $c->get( Logger::class ) ) );
		$container->set( DesignerReviewActions::class, static fn( Container $c ): DesignerReviewActions => new DesignerReviewActions( $c->get( DesignerReview::class ), $c->get( Logger::class ) ) );
		// ADR-127: the print provider's stitched image of an embroidered side, put in by hand.
		$container->set( DesignerStitchedPhotos::class, static fn( Container $c ): DesignerStitchedPhotos => new DesignerStitchedPhotos( $c->get( DesignerProductRepository::class ), $c->get( BaseProductRepository::class ), $c->get( DesignerFiles::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ) ) );
		$container->set( DesignerStitchedPhotoActions::class, static fn( Container $c ): DesignerStitchedPhotoActions => new DesignerStitchedPhotoActions( $c->get( DesignerStitchedPhotos::class ), $c->get( Logger::class ) ) );
		// ADR-128: Gelato's stitched images of embroidered products through draft orders (phase 68).
		$container->set( GelatoStitchedPreviews::class, static fn( Container $c ): GelatoStitchedPreviews => new GelatoStitchedPreviews( $c->get( GelatoApi::class ), $c->get( BaseProductRepository::class ), self::downloads(), $c->get( JobQueue::class ), $c->get( Logger::class ) ) );
		$container->set(
			DesignerStitchedRefresh::class,
			static fn( Container $c ): DesignerStitchedRefresh => new DesignerStitchedRefresh(
				$c->get( wpdb::class ),
				$c->get( DesignerProductRepository::class ),
				$c->get( BaseProductRepository::class ),
				$c->get( GelatoStitchedPreviews::class ),
				$c->get( DesignerFiles::class ),
				$c->get( DesignerMedia::class ),
				$c->get( DesignerProductGuard::class ),
				$c->get( WooCommerceDesignerWriter::class ),
				$c->get( AuditTrail::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class )
			)
		);
		$container->set( DesignerStitchedPage::class, static fn( Container $c ): DesignerStitchedPage => new DesignerStitchedPage( $c->get( DesignerStitchedRefresh::class ), $c->get( CreatorRepository::class ), $c->get( Logger::class ) ) );
		// Phase 75 (ADR-135): the creators' product wishes.
		$container->set( ProductWishRepository::class, static fn( Container $c ): ProductWishRepository => new ProductWishRepository( $c->get( wpdb::class ) ) );
		$container->set( ProductWishes::class, static fn( Container $c ): ProductWishes => new ProductWishes( $c->get( ProductWishRepository::class ), $c->get( DesignerFiles::class ), $c->get( BaseProductRepository::class ), $c->get( AuditTrail::class ), $c->get( Transaction::class ), new NamedLock( $c->get( wpdb::class ) ) ) );
		$container->set( ProductWishesPage::class, static fn( Container $c ): ProductWishesPage => new ProductWishesPage( $c->get( ProductWishRepository::class ), $c->get( BaseProductRepository::class ), $c->get( CreatorRepository::class ), $c->get( Logger::class ) ) );
		$container->set( ProductWishActions::class, static fn( Container $c ): ProductWishActions => new ProductWishActions( $c->get( ProductWishes::class ), $c->get( Logger::class ) ) );
		$container->set( MeWishesController::class, static fn( Container $c ): MeWishesController => new MeWishesController( $c->get( CreatorContext::class ), $c->get( ProductWishes::class ), $c->get( Logger::class ) ) );
		// A creator who signed up went live (ADR-091): their approved designs that waited go to the shop.
		add_action(
			GoLiveRequests::WENT_LIVE,
			static function ( mixed $creator_id ) use ( $container ): void {
				$container->get( DesignerReview::class )->release_waiting( $creator_id );
			}
		);
		$container->set( DesignerVersionFiles::class, static fn( Container $c ): DesignerVersionFiles => new DesignerVersionFiles( $c->get( DesignerProductRepository::class ), $c->get( DesignerFiles::class ), new PrintFileDpi( $c->get( BaseProductRepository::class ) ), new PrintFileCrop( $c->get( DesignerFiles::class ) ) ) );
		$container->set( DesignerOrderFiles::class, static fn( Container $c ): DesignerOrderFiles => new DesignerOrderFiles( $c->get( DesignerProductRepository::class ), $c->get( DesignerProductGuard::class ), $c->get( Logger::class ), $c->get( BaseProductRepository::class ) ) );
		$container->set( DesignerFeeCheckout::class, static fn( Container $c ): DesignerFeeCheckout => new DesignerFeeCheckout( $c->get( DesignerFeeRepository::class ), $c->get( DesignerProductRepository::class ), $c->get( DesignerProductGuard::class ), $c->get( CreatorCodeRepository::class ), $c->get( Logger::class ) ) );
		$container->set(
			DesignerCreatorCleanup::class,
			static fn( Container $c ): DesignerCreatorCleanup => new DesignerCreatorCleanup(
				$c->get( wpdb::class ),
				$c->get( DesignerFiles::class ),
				static function ( int $design_product_id ) use ( $c ): bool {
					$product = $c->get( DesignerProductGuard::class )->for_row( $design_product_id );

					if ( null !== $product ) {
						$c->get( WooCommerceDesignerWriter::class )->unpublish( $product );
					}

					return null !== $product;
				}
			)
		);

		// Deleting a creator (ADR-076): designer data that never reached the shop.
		add_filter(
			'merchboard_creator_data_cleaners',
			static function ( mixed $cleaners ) use ( $container ): array {
				return array_merge( is_array( $cleaners ) ? $cleaners : array(), array( $container->get( DesignerCreatorCleanup::class ) ) );
			},
			40
		);

		$mockups = static function ( mixed $version ) use ( $container ): void {
			$container->get( PrintfulMockups::class )->submitted( $version );
			$container->get( GelatoMockups::class )->submitted( $version );
			$container->get( ProdigiMockups::class )->submitted( $version );
			$container->get( PrintifyMockups::class )->submitted( $version );
		};

		add_action( 'merchboard_designer_submitted', $mockups );
		// The administrator had failed mockups made again (phase 64): the providers start as on a submission.
		add_action( DesignerReview::MOCKUPS_RESTART, $mockups );
		add_action(
			PrintifyMockups::PREVIEW_HOOK,
			static function ( mixed $version = 0, mixed $started = 0 ) use ( $container ): void {
				$container->get( PrintifyMockups::class )->clean_preview( $version, $started );
			},
			10,
			2
		);
		add_action(
			PrintifyMockups::HOOK,
			static function ( mixed $version ) use ( $container ): void {
				$container->get( PrintifyMockups::class )->run( $version );
			}
		);
		add_action(
			PrintfulMockups::HOOK,
			static function ( mixed $version ) use ( $container ): void {
				$container->get( PrintfulMockups::class )->run( $version );
			}
		);
		add_action(
			GelatoMockups::HOOK,
			static function ( mixed $version ) use ( $container ): void {
				$container->get( GelatoMockups::class )->run( $version );
			}
		);
		add_action(
			ProdigiMockups::PREVIEW_HOOK,
			static function ( mixed $version = 0, mixed $started = 0, mixed $tries = 0 ) use ( $container ): void {
				$container->get( ProdigiMockups::class )->clean_preview( $version, $started, $tries );
			},
			10,
			3
		);
		add_action(
			ProdigiMockups::HOOK,
			static function ( mixed $version ) use ( $container ): void {
				$container->get( ProdigiMockups::class )->run( $version );
			}
		);
		add_action(
			PrintifyCatalog::HOOK,
			static function () use ( $container ): void {
				$container->get( PrintifyCatalog::class )->read_producers();
			}
		);
		add_action(
			CatalogImport::HOOK,
			static function ( mixed $base ) use ( $container ): void {
				$container->get( CatalogImport::class )->run( $base );
			}
		);
		// Phase 65: the provider's photos of the blank product, made when an import is ready and on the administrator's request.
		add_action(
			CatalogPhotos::HOOK,
			static function ( mixed $base, mixed $token = 0 ) use ( $container ): void {
				$container->get( CatalogPhotos::class )->run( $base, $token );
			},
			10,
			2
		);
		// Step 79.4 (ADR-140): Prodigi is asked again after an empty answer.
		add_action(
			CatalogPhotos::RETRY_HOOK,
			static function ( mixed $base, mixed $token = 0 ) use ( $container ): void {
				$container->get( CatalogPhotos::class )->retry( $base, $token );
			},
			10,
			2
		);
		add_action(
			CatalogImport::READY_ACTION,
			static function ( mixed $base ) use ( $container ): void {
				try {
					$container->get( CatalogPhotos::class )->start( is_numeric( $base ) ? (int) $base : 0 );
				} catch ( DatabaseException ) {
					// The administrator can start them on the base product.
					return;
				}
			}
		);
		// Phase 82 (ADR-144): the catalog's photos per model, made again when the import, the choice or the variants change.
		add_action(
			PrintifyModelPhotos::HOOK,
			static function ( mixed $base, mixed $token = 0 ) use ( $container ): void {
				$container->get( PrintifyModelPhotos::class )->run( $base, $token );
			},
			10,
			2
		);

		// Phase 84 (ADR-146): the shapes of the models without one, measured after an import and when the variants change.
		add_action(
			PrintifyShapes::HOOK,
			static function ( mixed $base, mixed $token = 0 ) use ( $container ): void {
				$container->get( PrintifyShapes::class )->run( $base, $token );
			},
			10,
			2
		);

		foreach ( array( CatalogImport::READY_ACTION, BaseProductService::VARIANTS_CHANGED ) as $models_changed ) {
			add_action(
				$models_changed,
				static function ( mixed $base ) use ( $container ): void {
					$container->get( PrintifyShapes::class )->changed( $base );
				},
				30
			);
		}

		// Phase 86 (ADR-150): Printful's template of each phone model, fetched after an import and when the variants change.
		add_action(
			PrintfulGuides::HOOK,
			static function ( mixed $base, mixed $token = 0 ) use ( $container ): void {
				$container->get( PrintfulGuides::class )->run( $base, $token );
			},
			10,
			2
		);

		foreach ( array( CatalogImport::READY_ACTION, BaseProductService::VARIANTS_CHANGED ) as $models_changed ) {
			add_action(
				$models_changed,
				static function ( mixed $base ) use ( $container ): void {
					$container->get( PrintfulGuides::class )->changed( $base );
				},
				40
			);
		}

		// Phase 89 (ADR-153): Printful's photo of each phone model, made again when the import, the main photo or the variants change.
		add_action(
			PrintfulModelPhotos::HOOK,
			static function ( mixed $base, mixed $token = 0 ) use ( $container ): void {
				$container->get( PrintfulModelPhotos::class )->run( $base, $token );
			},
			10,
			2
		);

		foreach ( array( CatalogImport::READY_ACTION, PrintfulModelPhotos::CHANGED, BaseProductService::VARIANTS_CHANGED ) as $models_changed ) {
			add_action(
				$models_changed,
				static function ( mixed $base ) use ( $container ): void {
					$container->get( PrintfulModelPhotos::class )->changed( $base );
				},
				20
			);
		}

		foreach ( array( CatalogImport::READY_ACTION, 'merchboard_designer_printify_models_changed', BaseProductService::VARIANTS_CHANGED ) as $models_changed ) {
			add_action(
				$models_changed,
				static function ( mixed $base ) use ( $container ): void {
					$container->get( PrintifyModelPhotos::class )->changed( $base );
				},
				20
			);
		}
		add_action(
			'wp_ajax_' . BaseProductsPage::STATUS_ACTION,
			static function () use ( $container ): void {
				$container->get( BaseProductsPage::class )->handle_status();
			}
		);
		add_action(
			'wp_ajax_' . BaseProductsPage::PHOTO_STATUS_ACTION,
			static function () use ( $container ): void {
				$container->get( BaseProductsPage::class )->handle_photo_status();
			}
		);
		DesignerNotifications::register();
		( new DesignerDashboardSection() )->register();
		$container->get( DesignerOrderFiles::class )->register();
		// Phase 66: the digitization fee at checkout with the creator's own code.
		$container->get( DesignerFeeCheckout::class )->register();
		add_action(
			'woocommerce_order_status_changed',
			static function ( mixed $order, mixed $from, mixed $to ) use ( $container ): void {
				$container->get( DesignerFees::class )->status_changed( $order, $from, $to );
			},
			10,
			3
		);
		add_action(
			'woocommerce_new_order',
			static function ( mixed $order ) use ( $container ): void {
				$container->get( DesignerFees::class )->order_created( $order );
			},
			20,
			1
		);
		add_action(
			DesignerFees::HOOK,
			static function ( mixed $order ) use ( $container ): void {
				$container->get( DesignerFees::class )->run( $order );
			}
		);
		add_action(
			DesignerApply::HOOK,
			static function ( mixed $version ) use ( $container ): void {
				$container->get( DesignerApply::class )->run( $version );
			}
		);
		add_action(
			DesignerRepricing::HOOK,
			static function ( mixed $product, mixed $attempt = 1 ) use ( $container ): void {
				$container->get( DesignerRepricing::class )->run( $product, $attempt );
			},
			10,
			2
		);
		add_action(
			DesignerTagSync::HOOK,
			static function ( mixed $product, mixed $attempt = 1 ) use ( $container ): void {
				$container->get( DesignerTagSync::class )->run( $product, $attempt );
			},
			10,
			2
		);
		add_action(
			DesignerWeightSync::HOOK,
			static function ( mixed $product, mixed $attempt = 1 ) use ( $container ): void {
				$container->get( DesignerWeightSync::class )->run( $product, $attempt );
			},
			10,
			2
		);
		add_action(
			DesignerVariantSync::HOOK,
			static function ( mixed $product, mixed $attempt = 1, mixed $round = 0 ) use ( $container ): void {
				$container->get( DesignerVariantSync::class )->run( $product, $attempt, true, $round );
			},
			10,
			3
		);
		add_action(
			DesignerWeightSync::FILL_HOOK,
			static function ( mixed $after = 0 ) use ( $container ): void {
				$container->get( DesignerWeightSync::class )->fill( $after );
			}
		);
		add_action(
			DesignerBaseRename::HOOK,
			static function ( mixed $base = 0, mixed $after = 0 ) use ( $container ): void {
				$container->get( DesignerBaseRename::class )->run( $base, $after );
			},
			10,
			2
		);
		add_action(
			DesignerStitchedRefresh::HOOK,
			static function ( mixed $product, mixed $attempt = 1 ) use ( $container ): void {
				$container->get( DesignerStitchedRefresh::class )->run( $product, $attempt );
			},
			10,
			2
		);
		add_action(
			DesignerStitchedRefresh::ALL_HOOK,
			static function () use ( $container ): void {
				$container->get( DesignerStitchedRefresh::class )->run_all();
			}
		);
		add_action(
			GelatoStitchedPreviews::DELETE_HOOK,
			static function ( mixed $order = '' ) use ( $container ): void {
				$container->get( GelatoStitchedPreviews::class )->delete_job( $order );
			}
		);
		add_action(
			GelatoStitchedPreviews::CLEANUP_HOOK,
			static function () use ( $container ): void {
				$container->get( GelatoStitchedPreviews::class )->cleanup();
			}
		);
		add_filter(
			MetaCatalogExclusion::FILTER,
			static fn( mixed $sync = true, mixed $product = null ): mixed => $container->get( MetaCatalogExclusion::class )->should_sync( $sync, $product ),
			20,
			2
		);
		add_action(
			MetaCatalogExclusion::HOOK,
			static function ( mixed $after = 0 ) use ( $container ): void {
				$container->get( MetaCatalogExclusion::class )->run( $after );
			}
		);
		add_action(
			DesignerNameSeparator::HOOK,
			static function ( mixed $after = 0 ) use ( $container ): void {
				$container->get( DesignerNameSeparator::class )->run( $after );
			}
		);
		add_action(
			DesignerSkus::HOOK,
			static function ( mixed $after = 0 ) use ( $container ): void {
				$container->get( DesignerSkus::class )->run( $after );
			}
		);
		add_action(
			DesignerCloseUpCleanup::HOOK,
			static function ( mixed $after = 0 ) use ( $container ): void {
				$container->get( DesignerCloseUpCleanup::class )->run( $after );
			}
		);
		add_action(
			DesignerRetirement::HOOK,
			static function ( mixed $product, mixed $attempt = 1 ) use ( $container ): void {
				$container->get( DesignerRetirement::class )->run( $product, $attempt );
			},
			10,
			2
		);
		add_action(
			BaseProductService::PRICE_CHANGED,
			static function ( mixed $base ) use ( $container ): void {
				$container->get( DesignerRepricing::class )->base_changed( $base );
			}
		);
		add_action(
			BaseProductService::TAGS_CHANGED,
			static function ( mixed $base ) use ( $container ): void {
				$container->get( DesignerTagSync::class )->base_changed( $base );
			}
		);
		add_action(
			BaseProductService::WEIGHT_CHANGED,
			static function ( mixed $base ) use ( $container ): void {
				$container->get( DesignerWeightSync::class )->base_changed( $base );
			}
		);
		add_action(
			BaseProductService::VARIANTS_CHANGED,
			static function ( mixed $base ) use ( $container ): void {
				$container->get( DesignerVariantSync::class )->base_changed( $base );
			}
		);
		add_action(
			DesignerSettings::WEIGHT_RULES_CHANGED,
			static function () use ( $container ): void {
				$container->get( DesignerWeightSync::class )->rules_changed();
			}
		);
		// Phase 75: a product wish being made as a base product is made when it is activated.
		add_action(
			BaseProductService::ACTIVATED,
			static function ( mixed $base ) use ( $container ): void {
				try {
					$container->get( ProductWishes::class )->base_activated( is_numeric( $base ) ? (int) $base : 0 );
				} catch ( Throwable $e ) {
					// The base product is active anyway; the wishes wait for the administrator.
					$container->get( Logger::class )->error(
						'The product wishes of an activated base product could not be marked made.',
						array(
							'base_id'   => is_numeric( $base ) ? (int) $base : 0,
							'exception' => $e::class,
						)
					);
				}
			}
		);
		add_action(
			BaseProductService::RETIRED,
			static function ( mixed $base ) use ( $container ): void {
				$container->get( DesignerRetirement::class )->base_retired( $base );
			}
		);
		// A deleted shop product leaves no images without background waiting (ADR-114).
		add_action(
			'before_delete_post',
			static function ( mixed $post_id ) use ( $container ): void {
				if ( is_numeric( $post_id ) && '' !== (string) get_post_meta( (int) $post_id, DesignerCutouts::PENDING, true ) ) {
					$container->get( DesignerCutouts::class )->forget( (int) $post_id );
				}
			}
		);
		add_action(
			'merchboard_creator_renamed',
			static function ( mixed $id, mixed $before, mixed $after ) use ( $container ): void {
				// The name is saved: a product that cannot be written now gets it with "Update product names".
				try {
					$container->get( DesignerShop::class )->creator_renamed( (int) $id, (string) $before, (string) $after );
				} catch ( Throwable $e ) {
					$container->get( Logger::class )->error(
						'A creator\'s new name could not reach all their designer products.',
						array(
							'creator_id' => (int) $id,
							'exception'  => $e::class,
						)
					);
				}
			},
			10,
			3
		);
		add_action(
			'rest_api_init',
			static function () use ( $container ): void {
				$container->get( MeDesignerController::class )->register_routes();
				$container->get( MeWishesController::class )->register_routes();
				$container->get( SignedPrintFiles::class )->register_routes();
				( new BlankPrintFiles() )->register_routes();
			}
		);
		add_action(
			'admin_menu',
			static function () use ( $container ): void {
				$container->get( DesignerMenu::class )->add_menu();
			},
			CampaignsPage::PRIORITY
		);
		add_filter(
			ApprovalsPage::FILTER,
			static function ( mixed $tabs ) use ( $container ): array {
				return array_merge( is_array( $tabs ) ? $tabs : array(), array( $container->get( DesignsPage::class )->approval_tab(), $container->get( DesignerCutoutsPage::class )->approval_tab(), $container->get( DesignerStitchedPage::class )->approval_tab(), $container->get( ProductWishesPage::class )->approval_tab() ) );
			}
		);
		add_action(
			'admin_init',
			static function () use ( $container ): void {
				$container->get( DesignerSettingsActions::class )->register();
				$container->get( DesignerFeesSection::class )->register();
				$container->get( CampaignActions::class )->register();
				$container->get( BaseProductActions::class )->register();
				$container->get( BlankImagesActions::class )->register();
				$container->get( DesignerAssetDownload::class )->register();
				$container->get( ModelTemplateDownload::class )->register();
				$container->get( PrintifyThumbnails::class )->register();
				$container->get( DesignerNotificationActions::class )->register();
				$container->get( DesignerReviewActions::class )->register();
				$container->get( DesignerStitchedPhotoActions::class )->register();
				$container->get( CreatorDesignsActions::class )->register();
				$container->get( CreatorDesignsSection::class )->register();
				$container->get( DesignerVersionFiles::class )->register();
				$container->get( DesignerCutoutsPage::class )->register();
				$container->get( DesignerStitchedPage::class )->register();
				$container->get( ProductWishActions::class )->register();

				// " - " before the creator's addition (ADR-102) and the current names in the names from before (3.2.0), once.
				if ( DesignerNameSeparator::due() ) {
					$container->get( DesignerNameSeparator::class )->start();
				}

				// Phase 77: the embroidery close-ups out of the products in the shop, once.
				if ( DesignerCloseUpCleanup::due() ) {
					$container->get( DesignerCloseUpCleanup::class )->start();
				}

				// ADR-162: SKUs for the products from before, once.
				if ( DesignerSkus::due() ) {
					$container->get( DesignerSkus::class )->start();
				}

				// Phase 71: base products without a weight get one from the rules, once.
				if ( DesignerWeightSync::due() ) {
					$container->get( DesignerWeightSync::class )->start();
				}

				// Designer products already at Meta are taken out of its catalog (1.7.7), once.
				if ( MetaCatalogExclusion::due() ) {
					$container->get( MetaCatalogExclusion::class )->start();
				}
			}
		);
	}

	/**
	 * Designer files that come from our own downloads (Printful), moved into
	 * the private folder instead of being taken as uploads.
	 */
	private static function downloads(): DesignerFiles {
		return new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Our own temporary download.
	}
}
