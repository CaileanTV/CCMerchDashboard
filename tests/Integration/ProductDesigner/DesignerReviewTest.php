<?php
/**
 * Approval, the apply pipeline, a new base price and a retired base product
 * on a real database (steps 30.10 and 30.11).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use DateTimeImmutable;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFeeCheckout;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFeeRepository;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFees;
use MerchBoard\Modules\WooCommerce\CreatorCodes\CreatorCodeRepository;
use MerchBoard\Modules\WooCommerce\Payouts\PayoutRepository;
use MerchBoard\Modules\WooCommerce\Payouts\Recalculation\PayoutAdjustmentRepository;
use MerchBoard\Modules\WooCommerce\Sales\CountedOrderStatuses;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\ImpersonationSession;
use MerchBoard\Core\Security\ProtectedProductMeta;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Alerts\Fonts\AlertFonts;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerVersionFiles;
use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerAdminProducts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerApply;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerCutouts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerBaseNames;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerBaseRename;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerNameSeparator;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerShop;
use MerchBoard\Modules\ProductDesigner\Designs\DesignValidator;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerRepricing;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerTagSync;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerWeightSync;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerRetirement;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerReview;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\CreatorUploads;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileCrop;
use MerchBoard\Modules\ProductDesigner\Files\PrintFileDpi;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerOrderFiles;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\CreatorCategoryRepository;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use MerchBoard\Tests\Integration\Support\PostMetaPricingProductStore;
use MerchBoard\Tests\Integration\Support\ProductPosts;
use MerchBoard\Tests\Integration\Support\RecordingDesignerWriter;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use MerchBoard\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use wpdb;

/**
 * A submitted design is approved with a frozen price and applied in steps
 * that can be repeated (an interrupted apply continues and imports no
 * mockup twice), or rejected with a note into a new draft. A live product
 * gets changes the same way; the change supersedes the live version. The
 * order line keeps the sold version, and only the administrator gets its
 * print files. A new base price reaches the shop (the creator's percent
 * stays) without making waiting designs stale, and a sale is settled at the
 * price the shop had; a retired base product takes its products out of the
 * shop and rejects its waiting designs.
 */
#[CoversClass( DesignerReview::class )]
#[CoversClass( DesignerApply::class )]
#[CoversClass( DesignerMedia::class )]
#[CoversClass( DesignerOrderFiles::class )]
#[CoversClass( DesignerVersionFiles::class )]
#[CoversClass( DesignerRepricing::class )]
#[CoversClass( DesignerTagSync::class )]
#[CoversClass( DesignerRetirement::class )]
#[CoversClass( DesignerPrices::class )]
#[CoversClass( MeDesignerController::class )]
#[CoversClass( DesignerCutouts::class )]
#[CoversClass( DesignerAdminProducts::class )]
final class DesignerReviewTest extends IntegrationTestCase {

	private DesignerFiles $files;

	private DesignerProductRepository $products;

	private DesignerSubmissions $submissions;

	private DesignerDrafts $drafts;

	private DesignerReview $review;

	/**
	 * The digitization fee.
	 *
	 * @var DesignerFees
	 */
	private DesignerFees $fees;

	private DesignerApply $apply;

	private RecordingDesignerWriter $writer;

	private DesignerProductGuard $guard;

	private ProductPosts $posts;

	private FakeJobQueue $queue;

	private Creator $creator;

	private BaseProductService $bases;

	private DesignerRepricing $repricing;

	private DesignerTagSync $tag_sync;

	private DesignerWeightSync $weight_sync;

	private DesignerRetirement $retirement;

	/**
	 * The base product hooks of this test.
	 *
	 * @var list<array{0: string, 1: callable}>
	 */
	private array $hooks = array();

	private int $base;

	/**
	 * The addition to each product's name: no two names are the same.
	 *
	 * @var array<int, string>
	 */
	private array $postfixes = array();

	/**
	 * Notifications fired.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $notified = array();

	/**
	 * Links made.
	 *
	 * @var list<array{0: int, 1: int}>
	 */
	private array $links = array();

	/**
	 * The notification listener.
	 *
	 * @var callable
	 */
	private $listener;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );

		$this->files    = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test upload move.
		$assets         = new DesignerAssetRepository( $this->wpdb );
		$bases          = new BaseProductRepository( $this->wpdb );
		$this->products = new DesignerProductRepository( $this->wpdb );
		$this->posts    = new ProductPosts( $this->wpdb );
		$this->queue    = new FakeJobQueue();
		$this->guard    = new DesignerProductGuard( $this->wpdb, $this->service( ProtectedProductMeta::class ), new RecordingLogger() );
		$this->writer   = new RecordingDesignerWriter( $this->guard, $this->posts );
		$service        = new BaseProductService( $bases, $assets, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
		$this->bases    = $service;

		$this->base = $service->save(
			null,
			array(
				'name'        => 'Organic tee',
				'description' => '',
				'base_price'  => '149,95',
				'category_id' => '0',
				'colors'      => "Black #111111\nSand #d8c8a8",
				'sizes'       => 'S, M',
			),
			array(
				array(
					'key'       => '',
					'name'      => 'Front',
					'x'         => '100',
					'y'         => '100',
					'width'     => '200',
					'height'    => '200',
					'width_mm'  => '30',
					'height_mm' => '40',
					'dpi'       => '100',
					'remove'    => false,
					'clear'     => array(),
					'uploads'   => array( 'color' => AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'color.png' ) ),
				),
			)
		);
		$service->set_active( $this->base, true );

		$user          = $this->create_user( 'review-creator' );
		$created       = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $user );
		$this->creator = $created;

		$this->drafts      = new DesignerDrafts( $this->products, $bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->files );
		$this->fees        = new DesignerFees( new DesignerFeeRepository( $this->wpdb ), new PayoutRepository( $this->wpdb ), new PayoutAdjustmentRepository( $this->wpdb ), $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->files, $this->queue, new CountedOrderStatuses(), new RecordingLogger(), static fn(): DateTimeImmutable => new DateTimeImmutable( '2026-10-31 12:00:00' ), $this->products, $bases );
		$this->submissions = new DesignerSubmissions( $this->products, $bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->fees );
		$this->apply       = new DesignerApply(
			$this->wpdb,
			$this->products,
			$bases,
			$this->service( CreatorRepository::class ),
			new CreatorCategoryRepository( $this->wpdb ),
			$this->writer,
			new DesignerMedia( $this->files ),
			function ( int $product, int $creator ): array {
				$this->links[] = array( $product, $creator );

				return array();
			},
			$this->service( AuditTrail::class ),
			$this->service( Transaction::class ),
			$this->service( Logger::class ),
			2,
			fn( int $product ) => $this->repricing->schedule( $product ),
			function ( int $version ): void {
				$this->queue->enqueue( DesignerApply::HOOK, array( $version ), 30 );
			}
		);
		$this->repricing   = new DesignerRepricing( $this->wpdb, $this->products, $bases, $this->guard, $this->writer, $this->queue, $this->service( AuditTrail::class ), $this->service( Logger::class ), 2 );
		$this->tag_sync    = new DesignerTagSync( $this->wpdb, $this->products, $bases, $this->guard, $this->writer, $this->queue, $this->service( Logger::class ) );
		$this->weight_sync = new DesignerWeightSync( $this->wpdb, $this->products, $bases, $this->bases, $this->guard, $this->writer, $this->queue, $this->service( Logger::class ) );
		$this->retirement  = new DesignerRetirement( $this->wpdb, $this->products, $this->guard, $this->writer, $this->queue, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->service( Logger::class ) );
		$this->hooks       = array(
			array( BaseProductService::PRICE_CHANGED, fn( mixed $base ) => $this->repricing->base_changed( $base ) ),
			array( BaseProductService::RETIRED, fn( mixed $base ) => $this->retirement->base_retired( $base ) ),
			array( BaseProductService::TAGS_CHANGED, fn( mixed $base ) => $this->tag_sync->base_changed( $base ) ),
			array( BaseProductService::WEIGHT_CHANGED, fn( mixed $base ) => $this->weight_sync->base_changed( $base ) ),
		);

		foreach ( $this->hooks as [ $hook, $callback ] ) {
			add_action( $hook, $callback );
		}

		$this->review = new DesignerReview( $this->products, $bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, fn( int $version ) => $this->apply->run( $version ), $this->fees );

		$this->listener = function ( mixed $type, mixed $creator, mixed $data ): void {
			$this->notified[] = array( (string) $type, is_array( $data ) ? $data : array() );
		};
		add_action( 'merchboard_notify', $this->listener, 1, 3 );
	}

	protected function tearDown(): void {
		remove_action( 'merchboard_notify', $this->listener, 1 );
		delete_option( DesignerNameSeparator::OPTION );

		foreach ( $this->hooks as [ $hook, $callback ] ) {
			remove_action( $hook, $callback );
		}

		if ( taxonomy_exists( 'product_tag' ) ) {
			foreach ( (array) get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false, 'fields' => 'ids' ) ) as $term_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short query.
				wp_delete_term( (int) $term_id, 'product_tag' );
			}

			unregister_taxonomy( 'product_tag' );
		}

		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => DesignerMedia::META ) ) as $attachment ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test cleanup.
			wp_delete_attachment( (int) $attachment, true );
		}

		$this->posts->remove_all();
		DesignerFiles::remove_all();
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false ) ) );
		parent::tearDown();
	}

	public function test_an_approved_design_is_put_in_the_shop_and_goes_live(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );

		$this->review->approve( $version );

		self::assertSame( array( array( DesignerApply::HOOK, array( $version ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->queued ) );
		self::assertSame( array( 'approved', 'queued', '179.9400' ), $this->state( $version ) );

		$this->drain();

		self::assertSame( array( 'approved', 'done', '179.9400' ), $this->state( $version ) );
		$row = $this->products->find( $this->creator->id, $product );
		self::assertNotNull( $row );
		self::assertSame( array( (string) $version, 'live', '179.9400', '149.9500' ), array( (string) $row['live_version_id'], $row['status'], $row['shop_price'], $row['shop_base_price'] ) );
		self::assertNotNull( $this->guard->guard( (int) $row['wc_product_id'] ), 'The shop product is a proven designer product.' );
		self::assertSame( array( array( (int) $row['wc_product_id'], $this->creator->id ) ), $this->links );

		[ $shop, $content ] = $this->writer->contents[0];
		self::assertSame( (int) $row['wc_product_id'], $shop );
		self::assertSame( array( 'Nova Organic tee - Stream tee', false, 1799400, array( 'S', 'M' ), array( 'black', 'sand' ) ), array( $content->name, $content->publish, $content->price_units, $content->sizes, array_column( $content->colors, 'key' ) ) );
		self::assertSame( array( (int) $row['wc_product_id'] ), $this->writer->published, 'Published only after the settlement price is stored (review 30.15).' );
		self::assertCount( 2, $content->images, 'A product image per colour.' );
		self::assertSame( array( 'black', 'sand' ), array_keys( $content->color_images ) );
		self::assertSame( 'attachment', get_post_type( $content->images[0] ) );
		self::assertSame( 'Nova Organic tee - Stream tee', get_post_meta( $content->images[0], '_wp_attachment_image_alt', true ) );

		self::assertSame( array( DesignerNotifications::APPROVED ), $this->types( 'designer_approved', 'designer_change_approved', 'admin_designer_apply_failed' ) );
		self::assertSame( array( 'designer_version_approved', 'designer_version_applied' ), $this->audit( 'designer_version_approved', 'designer_version_applied' ) );

		$this->drain_again( $version );
		self::assertCount( 1, $this->writer->contents, 'A done version is never applied again.' );
	}

	public function test_an_approved_design_of_a_creator_who_is_not_live_waits_without_a_shop_product(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );
		$this->wpdb->update( $this->wpdb->prefix . 'merchboard_creators', array( 'awaiting_live' => 1 ), array( 'id' => $this->creator->id ) );

		$this->review->approve( $version );
		$this->drain();

		self::assertSame( array( 'approved', 'waiting', '179.9400' ), $this->state( $version ), 'Waits until the creator goes live (ADR-091).' );
		self::assertSame( array(), $this->writer->contents, 'Nothing in WooCommerce: no product, media or name.' );
		self::assertSame( array(), $this->links );
		self::assertNull( $this->products->find( $this->creator->id, $product )['wc_product_id'] ?? null );
		self::assertSame( array( $version ), $this->products->waiting_for_creator( $this->creator->id ) );
		$this->as_creator();
		self::assertSame( array( 'approved' ), array_column( array_filter( $this->states(), static fn( array $row ): bool => $row['id'] === $product ), 'state' ) );

		// Going live releases it (ADR-091).
		wp_set_current_user( 1 );
		$this->wpdb->update( $this->wpdb->prefix . 'merchboard_creators', array( 'awaiting_live' => 0 ), array( 'id' => $this->creator->id ) );
		$this->review->release_waiting( $this->creator->id );
		$this->drain();

		self::assertSame( array( 'approved', 'done', '179.9400' ), $this->state( $version ) );
		self::assertCount( 1, $this->writer->contents, 'Now it is put in the shop.' );
	}

	public function test_the_shop_shows_the_colours_in_the_creator_s_order(): void {
		$product = $this->drafts->create( $this->creator, $this->base );

		$this->save( $product, '20', array( 'front' ), array( 'sand', 'black' ) );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( array( 'sand', 'black' ), array_column( $content->colors, 'key' ), 'Not the base product\'s order.' );
		self::assertSame( array( 'sand', 'black' ), array_keys( $content->color_images ) );
		self::assertSame( $content->color_images['sand'], $content->images[0], 'The first colour gives the main image.' );
	}

	public function test_the_image_the_creator_chose_is_the_product_s_image(): void {
		$product = $this->drafts->create( $this->creator, $this->base );

		$this->save( $product, '20', array( 'front' ), array( 'black', 'sand' ), 'front:sand' );
		self::assertSame( 'front:sand', $this->products->draft( $product )['primary_image'] ?? null );

		$this->save( $product, '20', array( 'front' ), array( 'black', 'sand' ), 'back:sand' );
		self::assertNull( $this->products->draft( $product )['primary_image'] ?? null, 'No mockup of an unused side.' );

		$this->save( $product, '20', array( 'front' ), array( 'black', 'sand' ), 'front:sand' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( $content->color_images['sand'], $content->images[0], 'Sand\'s front first, though black is the first colour.' );
		self::assertSame( array( 'sand', '' ), array( $content->default_color, $content->default_size ), 'The shop opens on sand; of two sizes the customer chooses.' );
		self::assertContains( $content->color_images['black'], $content->images );
		self::assertCount( 2, $content->images, 'Each image once.' );

		// "Copy design" takes the choice along.
		$copy = $this->drafts->duplicate( $this->creator, $product, new DesignValidator( static fn(): bool => false, array() ) );
		self::assertSame( 'front:sand', $this->products->draft( $copy )['primary_image'] ?? null );
	}

	public function test_the_base_product_s_fixed_variant_wins_over_the_main_image(): void {
		$this->bases->save(
			$this->base,
			array_merge(
				$this->base_fields( '149,95' ),
				array(
					'default_color' => 'black',
					'default_size'  => 'M',
				)
			),
			$this->base_views()
		);
		$product = $this->drafts->create( $this->creator, $this->base );

		$this->save( $product, '20', array( 'front' ), array( 'black', 'sand' ), 'front:sand' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( array( 'black', 'M' ), array( $content->default_color, $content->default_size ) );

		// A new main image keeps the fixed colour.
		$this->shop()->set_primary_image( $this->creator, $product, 'front:sand' );
		self::assertSame( 'Black', $this->writer->default_colors[0][1] ?? null );
	}

	public function test_a_creator_changes_the_image_of_a_live_product_without_a_new_approval(): void {
		$product       = $this->live_product();
		$shop          = $this->shop();
		$live          = $this->products->live( $product ) ?? self::fail( 'Not live.' );
		[ , $content ] = $this->writer->contents[ count( $this->writer->contents ) - 1 ];

		// The creator sees which images it can be, named by colour and side.
		$this->as_creator();
		$request = new WP_REST_Request( 'POST', '/merchboard/v1/me/designer/products/' . $product . '/image' );
		$request->set_url_params( array( 'id' => (string) $product ) );
		$request->set_param( 'image', 'front:sand' );
		$answer = $this->controller()->set_image( $request );
		self::assertInstanceOf( WP_REST_Response::class, $answer );
		self::assertSame( 200, $answer->get_status(), (string) wp_json_encode( $answer->get_data() ) );
		$data = (array) $answer->get_data();
		self::assertSame( array( 'front:black', 'front:sand' ), array_column( (array) ( $data['live']['images'] ?? array() ), 'image' ) );
		self::assertSame( 'Sand – Front', $data['live']['images'][1]['label'] ?? null );
		self::assertIsString( $data['live']['images'][1]['url'] ?? null, 'The approved image itself, for the gallery.' );
		self::assertSame( 'front:sand', $data['live']['primary_image'] ?? null );
		wp_set_current_user( 1 );

		[ $wc, $images ] = $this->writer->images[0] ?? array( 0, array() );
		self::assertSame( (int) ( $this->products->product( $product )['wc_product_id'] ?? -1 ), $wc );
		self::assertSame( $content->color_images['sand'], $images[0], 'Sand\'s front is the product image now.' );
		self::assertSame( array( array( $wc, 'Sand' ) ), $this->writer->default_colors, 'The shop now opens on sand.' );
		self::assertEqualsCanonicalizing( $content->images, $images, 'Only the approved images, in a new order.' );
		self::assertSame( 'front:sand', $this->products->version( (int) $live['id'] )['primary_image'] ?? null );
		self::assertSame( 'live', $this->products->product( $product )['status'] ?? null, 'No new version.' );
		self::assertSame( array( 'designer_primary_image_changed' ), $this->audit( 'designer_primary_image_changed' ) );

		foreach ( array( 'back:sand', 'front:green', 'nonsense' ) as $refused ) {
			try {
				$shop->set_primary_image( $this->creator, $product, $refused );
				self::fail( 'Refused: ' . $refused );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::DESIGN_INVALID, $e->reason() );
			}
		}

		$other = $this->service( CreatorService::class )->create( 'Other', CreatorStatus::Active, $this->create_user( 'another-creator' ) );

		try {
			$shop->set_primary_image( $other, $product, 'front:black' );
			self::fail( 'Another creator\'s product.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_UNKNOWN, $e->reason() );
		}
	}

	public function test_an_administrator_viewing_as_the_creator_decides_in_their_name(): void {
		$product = $this->live_product();
		$shop    = $this->shop();
		wp_set_current_user( 1 );
		update_user_meta(
			1,
			ImpersonationSession::META,
			array(
				'creator_id' => $this->creator->id,
				'started_at' => time(),
				'expires_at' => time() + 600,
				'token'      => ImpersonationSession::token(),
			)
		);

		try {
			self::assertSame( $this->creator->id, ImpersonationSession::creator_id() );

			$shop->set_primary_image( $this->creator, $product, 'front:sand' );
			self::assertSame( 'front:sand', $this->products->live( $product )['primary_image'] ?? null );

			$shop->set_published( $this->creator, $product, false );
			$shop->set_published( $this->creator, $product, true );
			self::assertCount( 1, $this->audit( 'designer_product_hidden' ) );
			self::assertCount( 1, $this->audit( 'designer_product_published' ) );

			$this->submissions->change( $this->creator, $product );
			$shop->discard( $this->creator, $product );
			self::assertNull( $this->products->draft( $product ) );

			$shop->remove( $this->creator, $product );
			self::assertSame( 'deleted', $this->products->product( $product )['status'] ?? null );

			$shop->purge( $this->creator, $product );
			self::assertSame( 'purged', $this->products->product( $product )['status'] ?? null );
		} finally {
			delete_user_meta( 1, ImpersonationSession::META );
		}
	}

	public function test_an_interrupted_apply_continues_where_it_stopped(): void {
		$product                    = $this->submitted();
		$version                    = $this->pending_id( $product );
		$this->writer->fail_content = 1;

		$this->review->approve( $version );
		$this->drain();

		self::assertSame( array( 'approved', 'failed', 'content', 'error' ), array_merge( array_slice( $this->state( $version ), 0, 2 ), $this->failure( $version ) ) );
		self::assertSame( array( DesignerNotifications::APPLY_FAILED ), $this->types( 'admin_designer_apply_failed' ) );
		self::assertNull( $this->products->find( $this->creator->id, $product )['live_version_id'] ?? null, 'Not live yet.' );
		$media = $this->media_count();

		try {
			$this->review->approve( $version );
			self::fail( 'An approved version is not pending.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_PENDING, $e->reason() );
		}

		$this->review->retry( $version );
		$this->drain();

		self::assertSame( 'done', $this->state( $version )[1] );
		self::assertCount( 1, $this->writer->created, 'The same product, never a second one.' );
		self::assertSame( $media, $this->media_count(), 'No mockup imported twice.' );
		self::assertCount( 1, $this->writer->contents );

		try {
			$this->review->retry( $version );
			self::fail( 'Only a failed version is tried again.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_PENDING, $e->reason() );
		}
	}

	public function test_a_rejected_design_gets_the_note_and_continues_as_a_draft(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );

		foreach ( array( '', str_repeat( 'x', DesignerReview::MAX_NOTE + 1 ) ) as $note ) {
			try {
				$this->review->reject( $version, $note );
				self::fail( 'A note is required.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::REVIEW_NOTE, $e->reason() );
			}
		}

		$this->review->reject( $version, '  Please use a sharper <b>logo</b>.  ' );

		$rejection = $this->products->last_rejection( $product );
		self::assertSame( 'Please use a sharper logo.', $rejection['note'] ?? null );
		$draft = $this->products->draft( $product );
		self::assertNotNull( $draft );
		self::assertSame( 2, (int) $draft['number'] );
		self::assertNotNull( $draft['files'], 'The files move to the draft: it can be sent again as it is.' );
		self::assertSame( array(), $this->queue->queued );
		self::assertSame( array( array( DesignerNotifications::REJECTED, 'Please use a sharper logo.' ) ), array_map( static fn( array $n ): array => array( $n[0], $n[1]['note'] ?? '' ), array_values( array_filter( $this->notified, static fn( array $n ): bool => DesignerNotifications::REJECTED === $n[0] ) ) ) );

		$this->submissions->submit( $this->creator, $product );
		self::assertNotNull( $this->products->pending( $product ), 'Sent again unchanged.' );
	}

	public function test_a_live_product_changes_through_a_new_approved_version(): void {
		$product = $this->submitted();
		$first   = $this->pending_id( $product );
		$this->review->approve( $first );
		$this->drain();

		try {
			$this->submissions->change( $this->creator, $product + 1000 );
			self::fail( 'Unknown product.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_UNKNOWN, $e->reason() );
		}

		$this->submissions->change( $this->creator, $product );
		$draft = $this->products->draft( $product );
		self::assertNotNull( $draft );
		self::assertNull( $draft['files'], 'The live version keeps its files.' );

		try {
			$this->submissions->change( $this->creator, $product );
			self::fail( 'One change at a time.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::SUBMISSION_PENDING, $e->reason() );
		}

		$this->save( $product, '30' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		self::assertContains( DesignerNotifications::CHANGE_SUBMITTED, array_column( $this->notified, 0 ) );

		$second = $this->pending_id( $product );
		$this->review->approve( $second );
		$this->drain();

		self::assertSame( 'superseded', $this->products->version( $first )['status'] ?? null );
		self::assertSame( (string) $second, (string) ( $this->products->find( $this->creator->id, $product )['live_version_id'] ?? '' ) );
		self::assertFalse( $this->writer->contents[1][1]->publish, 'A change keeps the product\'s status.' );
		self::assertCount( 1, $this->writer->published, 'Only the first approval publishes.' );
		self::assertSame( 1949400, $this->writer->contents[1][1]->price_units );
		self::assertContains( DesignerNotifications::CHANGE_APPROVED, array_column( $this->notified, 0 ) );
		self::assertNotNull( $this->products->version( $first )['files'] ?? null, 'Orders of the first version keep its print files.' );
	}

	public function test_an_older_version_tried_again_never_replaces_a_newer_live_one(): void {
		$product = $this->submitted();
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		// Version 2 fails; the creator makes version 3, which goes live.
		$this->submissions->change( $this->creator, $product );
		$this->save( $product, '30' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		$second                     = $this->pending_id( $product );
		$this->writer->fail_content = 1;
		$this->review->approve( $second );
		$this->drain();
		self::assertSame( 'failed', $this->state( $second )[1] );

		$this->submissions->change( $this->creator, $product );
		$this->save( $product, '40' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		$third = $this->pending_id( $product );
		$this->review->approve( $third );
		$this->drain();
		self::assertSame( (string) $third, (string) ( $this->products->find( $this->creator->id, $product )['live_version_id'] ?? '' ) );
		self::assertSame( 'superseded', $this->state( $second )[0], 'The newer live version puts the older failed one aside.' );

		// Trying version 2 again is refused: version 3 stays live.
		try {
			$this->review->retry( $second );
			self::fail( 'An older version is never applied over a newer one.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_PENDING, $e->reason() );
		}

		// Even a job of version 2 that still runs later (queued before) leaves the shop alone.
		$contents = count( $this->writer->contents );
		$this->wpdb->update( $this->table( Tables::DESIGNER_VERSIONS ), array( 'status' => DesignerProductRepository::APPROVED ), array( 'id' => $second ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: the state of a job queued before version 3 went live.
		$this->apply->run( $second );

		self::assertSame( 'superseded', $this->state( $second )[0] );
		self::assertSame( (string) $third, (string) ( $this->products->find( $this->creator->id, $product )['live_version_id'] ?? '' ) );
		self::assertCount( $contents, $this->writer->contents, 'The shop is not written.' );
	}

	public function test_many_variations_are_written_in_portions_and_published_when_all_are_written(): void {
		$product                = $this->submitted();
		$version                = $this->pending_id( $product );
		$this->writer->portions = 2;

		$this->review->approve( $version );
		$this->drain();

		self::assertSame( array( WooCommerceDesignerWriter::BATCH, WooCommerceDesignerWriter::BATCH, WooCommerceDesignerWriter::BATCH ), $this->writer->budgets, 'One portion per run.' );
		self::assertSame( 'done', $this->state( $version )[1] );
		self::assertCount( 1, $this->writer->created, 'The same product in every run.' );
		self::assertCount( 1, $this->writer->contents );
		self::assertCount( 1, $this->writer->published, 'Published once, after the last portion.' );
	}

	public function test_a_version_whose_portions_never_end_is_written_at_once_after_the_last_round(): void {
		$product                = $this->submitted();
		$version                = $this->pending_id( $product );
		$this->writer->portions = -1;

		$this->review->approve( $version );
		$this->drain();

		self::assertCount( DesignerApply::ROUNDS + 1, $this->writer->budgets );
		self::assertSame( PHP_INT_MAX, $this->writer->budgets[ DesignerApply::ROUNDS ], 'Never queued again for ever.' );
		self::assertSame( 'done', $this->state( $version )[1] );
	}

	public function test_a_colour_that_looks_the_same_gets_a_copy_of_the_sent_mockup(): void {
		$fields           = $this->base_fields( '149,95' );
		$fields['colors'] = "Black #111111\nSand #d8c8a8\nBlack / Glass #111111";
		$this->bases->save( $this->base, $fields, $this->base_views() );

		$product = $this->drafts->create( $this->creator, $this->base );
		$this->save( $product, '20', array( 'front' ), array( 'black', 'sand', 'black-glass' ) );
		$this->submissions->attach( $this->creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );

		foreach ( array( 'black', 'sand' ) as $color ) {
			$this->submissions->attach( $this->creator, $product, 'mockup:front:' . $color, AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'mockup.png' ) );
		}

		// Sand does not look like black: no copy.
		foreach ( array( array( 'mockup:front:sand', 'mockup:front:black' ), array( 'mockup:front:black-glass', 'mockup:front:sand' ), array( 'print:front', 'mockup:front:black' ) ) as [ $slot, $same ] ) {
			try {
				$this->submissions->attach( $this->creator, $product, $slot, array(), $same );
				self::fail( 'Not alike: ' . $slot );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::SUBMISSION_FILE, $e->reason() );
			}
		}

		$this->submissions->attach( $this->creator, $product, 'mockup:front:black-glass', array(), 'mockup:front:black' );
		$files = SubmissionFiles::decode( (string) ( $this->products->draft( $product )['files'] ?? '' ) );
		$black = $files['mockups']['front']['black'] ?? array();
		$glass = $files['mockups']['front']['black-glass'] ?? array();

		self::assertNotSame( $black['file'] ?? null, $glass['file'] ?? null, 'A file of its own.' );
		self::assertSame( array( $black['width'] ?? 0, $black['bytes'] ?? 0 ), array( $glass['width'] ?? 1, $glass['bytes'] ?? 1 ) );
		$this->submissions->submit( $this->creator, $product );
		self::assertNotNull( $this->products->pending( $product ) );
	}

	public function test_a_stuck_apply_can_be_tried_again_and_a_busy_product_is_queued_again(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );
		$this->review->approve( $version );
		$this->queue->queued = array();

		// The job died while running (a fatal error): after ten minutes it may be tried again.
		$this->products->set_apply( $version, DesignerProductRepository::APPLY_RUNNING, 'media', null );
		self::assertFalse( DesignerReview::retryable( (array) $this->products->version( $version ) ) );
		$this->wpdb->update( $this->table( Tables::DESIGNER_VERSIONS ), array( 'updated_at' => gmdate( 'Y-m-d H:i:s', time() - DesignerReview::STALE - 5 ) ), array( 'id' => $version ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: the job stopped long ago.
		self::assertTrue( DesignerReview::retryable( (array) $this->products->version( $version ) ) );
		$this->review->retry( $version );

		// Another connection holds the product (a repricing runs): the job is queued again, nothing is written.
		$lock  = 'merchboard_designer_product_' . $product;
		$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		self::assertSame( '1', (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) );
		$queued              = $this->queue->queued;
		$this->queue->queued = array();

		foreach ( $queued as $job ) {
			$this->apply->run( $job['args'][0] ?? 0 );
		}

		self::assertSame( array(), $this->writer->contents );
		self::assertSame( array( array( DesignerApply::HOOK, array( $version ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->queued ) );
		$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		$other->close();

		$this->drain();
		self::assertSame( 'done', $this->state( $version )[1] );
	}

	public function test_a_renamed_colour_or_a_removed_size_makes_waiting_designs_outdated(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );
		$before  = $this->bases_version();
		$fields  = $this->base_fields( '149,95' );

		$fields['colors'] = "Black #111111\nSand #d8c8a8\nRed #ff0000";
		$this->bases->save( $this->base, $fields, $this->base_views() );
		self::assertSame( $before, $this->bases_version(), 'A new colour does not.' );

		$fields['colors'] = "Jet black #111111\nSand #d8c8a8";
		$this->bases->save( $this->base, $fields, $this->base_views() );
		self::assertSame( $before + 1, $this->bases_version(), 'A renamed colour does.' );

		try {
			$this->review->approve( $version );
			self::fail( 'Outdated.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_STALE, $e->reason() );
		}

		$fields['sizes'] = 'S';
		$this->bases->save( $this->base, $fields, $this->base_views() );
		self::assertSame( $before + 2, $this->bases_version(), 'A removed size does.' );
	}

	public function test_a_design_on_a_changed_base_product_cannot_be_approved(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );
		$this->execute( 'UPDATE %i SET version = version + 1 WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), $this->base );

		try {
			$this->review->approve( $version );
			self::fail( 'The base product changed.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_STALE, $e->reason() );
		}

		wp_set_current_user( $this->create_user( 'no-designer-rights' ) );

		try {
			$this->review->reject( $version, 'No.' );
			self::fail( 'Only an administrator decides.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_AUTHORIZED, $e->reason() );
		}

		self::assertSame( 'pending', $this->state( $version )[0] );
	}

	public function test_the_order_line_keeps_the_sold_version_and_only_the_administrator_gets_its_print_files(): void {
		$product = $this->submitted();
		$version = $this->pending_id( $product );
		$this->review->approve( $version );
		$this->drain();
		$shop  = (int) ( $this->products->find( $this->creator->id, $product )['wc_product_id'] ?? 0 );
		$files = new DesignerOrderFiles( $this->products, $this->guard, new RecordingLogger(), $this->bases_repository() );
		$line  = new class( $shop ) {
			/**
			 * Meta.
			 *
			 * @var array<string, mixed>
			 */
			public array $meta = array();

			/**
			 * Constructor.
			 *
			 * @param int $product Product.
			 */
			public function __construct( private int $product ) {
			}

			/**
			 * The product.
			 */
			public function get_product_id(): int {
				return $this->product;
			}

			/**
			 * Adds meta.
			 *
			 * @param string $key    Key.
			 * @param mixed  $value  Value.
			 * @param bool   $unique Unique.
			 */
			public function add_meta_data( string $key, mixed $value, bool $unique = false ): void {
				$this->meta[ $key ] = $value;
			}

			/**
			 * Reads meta.
			 *
			 * @param string $key    Key.
			 * @param bool   $single Single.
			 */
			public function get_meta( string $key, bool $single = true ): mixed {
				return $this->meta[ $key ] ?? '';
			}
		};

		$files->remember( $line );
		self::assertSame( (string) $version, $line->meta[ DesignerOrderFiles::ITEM_META ] ?? null );

		$legacy = new class( $this->posts->add( 'Legacy', 'publish', array() ) ) {
			/**
			 * Meta.
			 *
			 * @var array<string, mixed>
			 */
			public array $meta = array();

			/**
			 * Constructor.
			 *
			 * @param int $product Product.
			 */
			public function __construct( private int $product ) {
			}

			/**
			 * The product.
			 */
			public function get_product_id(): int {
				return $this->product;
			}

			/**
			 * Adds meta.
			 *
			 * @param string $key   Key.
			 * @param mixed  $value Value.
			 */
			public function add_meta_data( string $key, mixed $value ): void {
				$this->meta[ $key ] = $value;
			}
		};
		$files->remember( $legacy );
		self::assertSame( array(), $legacy->meta, 'A legacy product\'s order line gets nothing.' );

		ob_start();
		$files->render_item( 1, $line );
		$html = (string) ob_get_clean();
		self::assertStringContainsString( DesignerVersionFiles::ACTION, $html );
		self::assertStringContainsString( '>front<', $html );

		$download = new DesignerVersionFiles( $this->products, $this->files );
		$slot     = 'print:front';
		$ok       = $download->response(
			array(
				'version'  => (string) $version,
				'slot'     => rawurlencode( $slot ),
				'_wpnonce' => wp_create_nonce( DesignerVersionFiles::nonce_action( $version, $slot ) ),
			)
		);
		self::assertSame( array( 200, 'image/png' ), array( $ok['status'], $ok['headers']['Content-Type'] ?? null ) );
		self::assertStringStartsWith( 'attachment; filename="nova-organic-tee-stream-tee-v1-front.png"', $ok['headers']['Content-Disposition'] ?? '' );
		self::assertSame( 403, $download->response( array( 'version' => (string) $version, 'slot' => $slot, '_wpnonce' => 'x' ) )['status'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		wp_set_current_user( $this->create_user( 'shop-visitor' ) );
		self::assertSame( 403, $download->response( array( 'version' => (string) $version, 'slot' => $slot, '_wpnonce' => wp_create_nonce( DesignerVersionFiles::nonce_action( $version, $slot ) ) ) )['status'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		ob_start();
		$files->render_item( 1, $line );
		self::assertSame( '', (string) ob_get_clean() );
	}

	public function test_each_size_has_its_own_price_from_the_shop_to_the_settlement(): void {
		$prices = new DesignerPrices( $this->wpdb, new PostMetaPricingProductStore() );

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'size_prices' => (string) wp_json_encode( array( 'M' => '199,95' ) ) ) ), $this->base_views() );

		$product = $this->submitted();

		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( array( 'S' => 1799400, 'M' => 2399400 ), $content->size_prices, '20 % of each size\'s price.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( 1799400, $content->price_units, 'The base product\'s own price.' );

		$row   = $this->products->product( $product );
		$shop  = (int) ( $row['wc_product_id'] ?? 0 );
		$small = self::post_with_size( 'S' );
		$big   = self::post_with_size( 'M' );

		self::assertSame( array( 'S' => '149.9500', 'M' => '199.9500' ), json_decode( (string) ( $row['shop_base_prices'] ?? '' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$price = $prices->price( $shop, $big ) ?? self::fail( 'No price.' );

		self::assertSame( array( 1999500, 399900 ), array( $price->base_units, $price->profit_units ), 'A line is settled at its size.' );
		self::assertSame( 1499500, ( $prices->price( $shop, $small ) ?? self::fail( 'No price.' ) )->base_units );
		self::assertSame( 1999500, ( $prices->price( $shop ) ?? self::fail( 'No price.' ) )->base_units, 'An unknown size never gives the company less.' );

		// A new price of a size waits for the shop, and then the settlement follows.
		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'size_prices' => (string) wp_json_encode( array( 'M' => '219,95' ) ) ) ), $this->base_views() );
		self::assertSame( 1999500, ( $prices->price( $shop, $big ) ?? self::fail( 'No price.' ) )->base_units, 'As the customer saw it.' );

		$this->queue->drain(
			function ( string $hook, array $args ): void {
				$this->repricing->run( ...$args );
			}
		);

		self::assertSame( array( 'S' => 1799400, 'M' => 2639400 ), end( $this->writer->size_prices ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( 2199500, ( $prices->price( $shop, $big ) ?? self::fail( 'No price.' ) )->base_units );

		// Without the tick there is one price again.
		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'size_prices' => '[]' ) ), $this->base_views() );
		$this->queue->drain(
			function ( string $hook, array $args ): void {
				$this->repricing->run( ...$args );
			}
		);

		self::assertSame( array(), end( $this->writer->size_prices ) );
		self::assertNull( $this->products->product( $product )['shop_base_prices'] ?? null );
		self::assertSame( 1499500, ( $prices->price( $shop, $big ) ?? self::fail( 'No price.' ) )->base_units );
	}

	public function test_a_value_of_the_third_choice_adds_its_price_from_the_shop_to_the_settlement(): void {
		$prices = new DesignerPrices( $this->wpdb, new PostMetaPricingProductStore() );
		$extra  = new BaseExtra(
			'Lomme',
			array(
				array(
					'key'   => 'uden',
					'name'  => 'Uden',
					'units' => 0,
					'sizes' => null,
				),
				array(
					'key'   => 'med',
					'name'  => 'Med',
					'units' => 300000,
					'sizes' => array( 'M' ),
				),
			)
		);
		( new BaseProductRepository( $this->wpdb ) )->set_extra( $this->base, $extra );

		$product = $this->submitted();

		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( array( 'uden', 'med' ), $content->extra?->keys() );
		self::assertNull( $content->extras, 'A draft without ticks offers every value.' );
		self::assertSame( array( 'S' => 1799400, 'M' => 1799400, "M\x1Fmed" => 2159400 ), $content->size_prices, '20 % of 149.95, and of 149.95 + 30 for M with the pocket.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$row  = $this->products->product( $product );
		$shop = (int) ( $row['wc_product_id'] ?? 0 );
		$with = self::post_with_size( 'M' );
		update_post_meta( $with, DesignerPrices::EXTRA_META, 'med' );
		$without = self::post_with_size( 'M' );
		update_post_meta( $without, DesignerPrices::EXTRA_META, 'uden' );

		self::assertSame( array( 1799500, 359900 ), array( ( $prices->price( $shop, $with ) ?? self::fail( 'No price.' ) )->base_units, ( $prices->price( $shop, $with ) ?? self::fail( 'No price.' ) )->profit_units ), 'The pocket is part of the base price; the profit is 20 % of it all.' );
		self::assertSame( 1499500, ( $prices->price( $shop, $without ) ?? self::fail( 'No price.' ) )->base_units, 'The standard value has the size\'s price.' );
		self::assertSame( 1499500, ( $prices->price( $shop ) ?? self::fail( 'No price.' ) )->base_units, 'An unknown variation gets the dearest size, never the pocket\'s surcharge.' );

		// A creator who ticked only the standard has no price for the pocket.
		$only = DesignerPrices::size_prices( $this->bases_row(), 1, '{"sides":{"front":[{"id":"a"}]}}', '["S","M"]', 'percent', '20', 2, '[]' );
		self::assertSame( array( 'S', 'M' ), array_keys( $only ) );
		self::assertSame( array( 'uden' ), $extra->in_size( 'M', DesignerPrices::extras( '[]' ) ) );
	}

	public function test_a_fixed_profit_is_the_same_for_every_size(): void {
		$this->bases->save( $this->base, array_merge( $this->base_fields( '100' ), array( 'size_prices' => (string) wp_json_encode( array( 'M' => '150' ) ) ) ), $this->base_views() );

		$bases  = $this->bases_row();
		$prices = DesignerPrices::size_prices( $bases, 1, '{"sides":{"front":[{"id":"a"}]}}', '["S","M"]', 'fixed', '25', 2 );

		self::assertSame( array( 1000000, 1500000 ), array_values( array_map( static fn( $price ): int => $price->base_units, $prices ) ) );
		self::assertSame( array( 250000, 250000 ), array_values( array_map( static fn( $price ): int => $price->profit_units, $prices ) ) );
	}

	public function test_a_design_with_one_size_has_that_size_s_price(): void {
		$this->bases->save( $this->base, array_merge( $this->base_fields( '100' ), array( 'size_prices' => (string) wp_json_encode( array( 'M' => '150' ) ) ) ), $this->base_views() );

		$base = $this->bases_row();

		self::assertSame( 1500000, DesignerPrices::secured_base( $base, '{}', '["M"]' ) );
		self::assertSame( 1000000, DesignerPrices::secured_base( $base, '{}', '["S"]' ) );
		self::assertSame( 1000000, DesignerPrices::secured_base( $base, '{}', '["S","M"]' ) );
	}

	public function test_each_size_has_its_own_side_from_the_design_to_the_order_line(): void {
		$this->two_sized_sides();

		self::assertSame( array( array( 'S' ), array( 'M' ) ), array_map( static fn( $view ): array => $view->sizes, $this->bases_row()->views ) );

		$product = $this->drafts->create( $this->creator, $this->base );

		$this->save( $product, '20', array( 'front' ) );
		$this->send_files( $product );

		try {
			$this->submissions->submit( $this->creator, $product );
			self::fail( 'M has no design.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_SIZES, $e->reason() );
		}

		$this->save( $product, '20', array( 'front', 'large' ) );
		$this->send_files( $product, array( 'front', 'large' ) );
		$this->submissions->submit( $this->creator, $product );

		$version = $this->pending_id( $product );

		self::assertSame( '179.9400', $this->products->version( $version )['quoted_price'] ?? null, 'Two sides, one area on each size: no extra area.' );

		$this->review->approve( $version );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( array( 'S', 'M' ), array_keys( $content->size_images ) );
		self::assertNotSame( $content->size_images['S']['black'], $content->size_images['M']['black'], 'A variation shows its own size.' );
		self::assertContains( $content->size_images['M']['sand'], $content->images );

		self::assertSame( array( '>front<' ), $this->order_links( $version, 'S' ) );
		self::assertSame( array( '>large<' ), $this->order_links( $version, 'M' ) );
		self::assertSame( array( '>front<', '>large<' ), $this->order_links( $version, 'unknown' ), 'A size it cannot place shows all.' );
	}

	public function test_each_orientation_has_its_own_side_from_the_design_to_the_cut_print_file(): void {
		// ADR-115: "front" is only black's (think Vertical), "large" only sand's; M is a little wider than the side and has 1 mm bleed.
		$views               = $this->base_views();
		$views[0]['colors']  = array( 'black' );
		$views[0]['formats'] = array(
			'S' => array(
				'width_mm'  => 30,
				'height_mm' => 40,
			),
			'M' => array(
				'width_mm'  => 31,
				'height_mm' => 40,
				'bleed'     => array( 1, 1 ),
			),
		);
		$views[1]            = array_merge(
			$views[0],
			array(
				'key'     => '',
				'name'    => 'Large',
				'uploads' => array( 'color' => AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'color.png' ) ),
				'colors'  => array( 'sand' ),
				'formats' => array(),
			)
		);

		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $views );
		self::assertSame( array( array( 'black' ), array( 'sand' ) ), array_map( static fn( $view ): array => $view->colors, $this->bases_row()->views ) );

		$product = $this->drafts->create( $this->creator, $this->base );

		$this->save( $product, '20', array( 'front' ) );
		$this->submissions->attach( $this->creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );
		$this->submissions->attach( $this->creator, $product, 'mockup:front:black', AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'mockup.png' ) );

		try {
			$this->submissions->attach( $this->creator, $product, 'mockup:front:sand', AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'mockup.png' ) );
			self::fail( 'The front is no side of sand.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::SUBMISSION_FILE, $e->reason() );
		}

		try {
			$this->submissions->submit( $this->creator, $product );
			self::fail( 'Sand has no design.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_SIZES, $e->reason() );
		}

		$this->save( $product, '20', array( 'front', 'large' ) );

		foreach ( array(
			'front' => 'black',
			'large' => 'sand',
		) as $side => $color ) {
			$this->submissions->attach( $this->creator, $product, 'print:' . $side, AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );
			$this->submissions->attach( $this->creator, $product, 'mockup:' . $side . ':' . $color, AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'mockup.png' ) );
		}

		$this->submissions->submit( $this->creator, $product );

		$version = $this->pending_id( $product );

		self::assertSame( '179.9400', $this->products->version( $version )['quoted_price'] ?? null, 'One design area on each poster: no extra area.' );

		$this->review->approve( $version );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertNotSame( $content->size_images['S']['black'] ?? null, $content->size_images['S']['sand'] ?? null, 'Each orientation shows its own side.' );

		self::assertSame( array( '>front<' ), $this->order_links( $version, 'S', 'black' ) );
		self::assertSame( array( '>large<' ), $this->order_links( $version, 'S', 'sand' ) );

		// The order line of M gets the front's print file cut to M's shape; the stored file stays.
		$download = new DesignerVersionFiles( $this->products, $this->files, new PrintFileDpi( $this->bases_repository() ), new PrintFileCrop( $this->files ) );
		$slot     = 'print:front';
		$request  = static fn( string $size ): array => array(
			'version'  => (string) $version,
			'slot'     => rawurlencode( $slot ),
			'_wpnonce' => wp_create_nonce( DesignerVersionFiles::nonce_action( $version, $slot ) ),
			'size'     => $size,
		);
		$whole    = getimagesizefromstring( $download->response( $request( 'S' ) )['body'] );
		$cut      = $download->response( $request( 'M' ) );
		$size     = getimagesizefromstring( $cut['body'] );

		self::assertSame( array( 118, 157 ), array( $whole[0] ?? 0, $whole[1] ?? 0 ), 'S has the side\'s shape: the whole file.' );
		self::assertSame( array( 118, 152 ), array( $size[0] ?? 0, $size[1] ?? 0 ), 'M keeps the middle in its own shape.' );
		self::assertStringContainsString( '-front-m.png', $cut['headers']['Content-Disposition'] ?? '' );
		self::assertSame( $cut['body'], $download->response( $request( 'M' ) )['body'], 'The cut is kept.' );
		self::assertStringContainsString( 'size=M', DesignerVersionFiles::url( $version, $slot, 'M' ) );

		$front = $this->bases_row()->views[0];
		self::assertArrayHasKey( 'M', $front->trims(), 'The designer draws the red line on M.' );
		self::assertArrayNotHasKey( 'S', $front->trims() );
	}

	public function test_a_design_on_a_size_that_is_not_sold_is_refused(): void {
		$this->two_sized_sides();

		$product = $this->drafts->create( $this->creator, $this->base );

		$this->drafts->save(
			$this->creator,
			$product,
			array(
				'title'        => 'Cup',
				'colors'       => array( 'black', 'sand' ),
				'sizes'        => array( 'S' ),
				'profit_kind'  => 'percent',
				'profit_value' => '20',
				'design'       => array(
					'version' => 1,
					'sides'   => array(
						'front' => array( self::rectangle() ),
						'large' => array( self::rectangle() ),
					),
				),
			),
			new DesignValidator( static fn(): bool => false, array() )
		);
		$this->send_files( $product, array( 'front', 'large' ) );

		try {
			$this->submissions->submit( $this->creator, $product );
			self::fail( 'A design on M, which is not sold.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_SIZES, $e->reason() );
		}
	}

	public function test_a_side_keeps_to_sizes_the_base_product_has(): void {
		$view             = $this->base_views();
		$view[0]['sizes'] = array( 'XXL' );

		try {
			$this->bases->save( $this->base, $this->base_fields( '149,95' ), $view );
			self::fail( 'A size the base product does not have.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::BASE_VIEW, $e->reason() );
		}

		$view[0]['sizes'] = array( 'S' );
		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $view );

		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $this->base_views() );
		self::assertSame( array( 'S' ), $this->bases_row()->views[0]->sizes, 'Left out, the side keeps its sizes.' );

		try {
			$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'sizes' => 'M' ) ), $this->base_views() );
			self::fail( 'The side\'s only size is gone: it must not turn into a side of every size.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::BASE_VIEW, $e->reason() );
		}
	}

	public function test_a_new_order_of_the_sizes_reaches_a_saved_design_without_a_new_version(): void {
		$product = $this->submitted();
		$version = $this->bases_row()->version;

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'sizes' => 'M, S' ) ), $this->base_views() );

		self::assertSame( array( 'M', 'S' ), $this->bases_row()->sizes );
		self::assertSame( $version, $this->bases_row()->version, 'A saved or sent design stays valid.' );

		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( array( 'M', 'S' ), $content->sizes );
	}

	public function test_a_new_order_of_the_sides_needs_no_new_version_and_reaches_the_shop(): void {
		$this->two_sized_sides();

		$product = $this->drafts->create( $this->creator, $this->base );

		$this->save( $product, '20', array( 'front', 'large' ) );
		$this->send_files( $product, array( 'front', 'large' ) );
		$this->submissions->submit( $this->creator, $product );

		$version = $this->bases_row()->version;
		$views   = $this->base_views();
		$first   = array_merge(
			$views[0],
			array(
				'key'  => 'large',
				'name' => 'Large',
			)
		);

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'extra_side_price' => '50' ) ), array( $first, $views[0] ) );

		self::assertSame( array( 'large', 'front' ), array_map( static fn( $view ): string => $view->key, $this->bases_row()->views ) );
		self::assertSame( array( array( 'M' ), array( 'S' ) ), array_map( static fn( $view ): array => $view->sizes, $this->bases_row()->views ), 'Each side keeps its size.' );
		self::assertSame( $version, $this->bases_row()->version, 'A sent design stays valid.' );

		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];

		self::assertSame( $content->size_images['M']['black'], $content->images[0], 'The first side gives the main image.' );
	}

	public function test_a_new_embroidery_file_is_charged_once_at_the_first_sale(): void {
		$this->fees->set_amount( '149,50' );

		$views                   = $this->base_views();
		$views[0]['thread_pack'] = 'gelato';

		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $views );

		$adjustments = new PayoutAdjustmentRepository( $this->wpdb );
		$product     = $this->submitted();
		$version     = $this->pending_id( $product );

		self::assertSame( '149.5000', $this->products->version( $version )['fee_quote'] ?? null, 'The amount the creator saw.' );

		$this->fees->set_amount( '200' );
		$this->review->approve( $version );
		$this->drain();

		self::assertSame( array( array( 'waiting', '149.5000', null ) ), $this->fee_rows() );
		self::assertSame( array(), $adjustments->totals( $this->creator->id ), 'Nothing is drawn before a sale.' );

		$this->fees->charge_version( $version, 77 );
		$this->fees->charge_version( $version, 78 );

		self::assertSame( array( array( 'charged', '149.5000', '77' ) ), $this->fee_rows() );
		self::assertSame( array( 'DKK' => -1495000 ), $adjustments->totals( $this->creator->id ), 'Once, also with a second order. The balance may go below zero.' );

		// The same file on another product costs nothing.
		$second = $this->submitted();
		$other  = $this->pending_id( $second );

		$this->review->approve( $other );
		$this->drain();
		$this->fees->charge_version( $other, 79 );

		self::assertCount( 1, $this->fee_rows() );
		self::assertSame( array( 'DKK' => -1495000 ), $adjustments->totals( $this->creator->id ) );

		$fee = (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i', Tables::name( $this->wpdb, Tables::DESIGNER_FEES ) ) );

		self::assertSame( sprintf( 'DIG-%06d', $fee ), PayoutAdjustmentRepository::fee_reference( $fee ) );

		// Cancelled: paid back, and the next sale of a version with the file charges it.
		$this->fees->cancel( $fee );

		self::assertSame( array( array( 'waiting', '149.5000', '77' ) ), $this->fee_rows(), 'It remembers the order it was charged on.' );
		self::assertSame( array( 'DKK' => 0 ), $adjustments->totals( $this->creator->id ) );

		// The same order changing status (say, to completed) does not charge it again (30.15 review).
		$this->fees->charge_version( $version, 77 );
		self::assertSame( array( array( 'waiting', '149.5000', '77' ) ), $this->fee_rows() );
		self::assertSame( array( 'DKK' => 0 ), $adjustments->totals( $this->creator->id ) );

		try {
			$this->fees->cancel( $fee );
			self::fail( 'A fee that waits has nothing to cancel.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::FEE_INVALID, $e->reason() );
		}

		$this->fees->charge_version( $other, 80 );

		self::assertSame( array( array( 'charged', '149.5000', '80' ) ), $this->fee_rows() );
		self::assertSame( array( 'DKK' => -1495000 ), $adjustments->totals( $this->creator->id ) );
		self::assertCount( 3, $adjustments->unsettled_for_update( $this->creator->id, 'DKK' ), 'An adjustment is never changed.' );
		self::assertSame( $fee, $adjustments->unsettled_for_update( $this->creator->id, 'DKK' )[0]['fee_id'] );
	}

	public function test_the_same_embroidery_on_another_product_of_the_provider_keeps_its_one_fee(): void {
		$this->fees->set_amount( '149,50' );

		$views                   = $this->base_views();
		$views[0]['thread_pack'] = 'gelato';

		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $views );

		// The beanie's front embroidery is approved: one fee, with the shape of the embroidery.
		$beanie = $this->submitted();
		$this->review->approve( $this->pending_id( $beanie ) );
		$this->drain();

		$fees = Tables::name( $this->wpdb, Tables::DESIGNER_FEES );

		self::assertCount( 1, $this->fee_rows() );
		self::assertNotNull( $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT content_shape FROM %i', $fees ) ) );

		// A fee from before ADR-133 has no shape; it gets one from its version's print file.
		$this->wpdb->query( (string) $this->wpdb->prepare( 'UPDATE %i SET content_shape = NULL', $fees ) );

		// The cap: the same provider and embroidery, another resolution, so its print file has other pixels.
		$cap = $this->bases->save(
			null,
			array_merge( $this->base_fields( '129,95' ), array( 'name' => 'Cap' ) ),
			array(
				array_merge(
					$views[0],
					array(
						'key'     => '',
						'dpi'     => '150',
						'uploads' => array( 'color' => AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'color.png' ) ),
					)
				),
			)
		);
		$this->bases->set_active( $cap, true );
		$this->wpdb->query( (string) $this->wpdb->prepare( 'UPDATE %i SET source = %s', Tables::name( $this->wpdb, Tables::DESIGNER_BASES ), 'gelato' ) );

		$valid = new DesignValidator( static fn(): bool => false, array() );
		$moved = $this->drafts->transfer( $this->creator, $beanie, $cap, $valid );

		self::assertSame( array( array(), array() ), array( $moved['dropped'], $moved['smaller'] ) );
		self::assertSame( 1.5, json_decode( (string) ( $this->products->draft( $moved['id'] )['design'] ?? '' ), true )['sides']['front'][0]['scaleX'] ?? null, 'The same millimetres at 150 dpi.' );

		$this->submissions->attach( $this->creator, $moved['id'], 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 177, 236 ), 'print.png' ) );

		foreach ( array( 'black', 'sand' ) as $color ) {
			$this->submissions->attach( $this->creator, $moved['id'], 'mockup:front:' . $color, AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'mockup.png' ) );
		}

		$this->submissions->submit( $this->creator, $moved['id'] );
		$this->review->approve( $this->pending_id( $moved['id'] ) );
		$this->drain();

		self::assertCount( 1, $this->fee_rows(), 'One digitization: no new fee for the cap.' );
		self::assertSame( 2, (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i', Tables::name( $this->wpdb, Tables::DESIGNER_FEE_VERSIONS ) ) ), 'Both products are tied to it.' );
		self::assertNotNull( $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT content_shape FROM %i', $fees ) ), 'The fee from before got its shape.' );

		// "Get the design from another product" into a draft of the cap: the same millimetres there too.
		$third = $this->drafts->create( $this->creator, $cap );
		$this->drafts->import( $this->creator, $third, $beanie, $valid );

		self::assertSame( 1.5, json_decode( (string) ( $this->products->draft( $third )['design'] ?? '' ), true )['sides']['front'][0]['scaleX'] ?? null );
		self::assertSame(
			array(
				array(
					'id'    => $beanie,
					'title' => 'Nova Organic tee - Stream tee',
				),
				array(
					'id'    => $moved['id'],
					'title' => 'Nova Cap - Stream tee',
				),
			),
			array_reverse( $this->drafts->import_sources( $this->creator, $third ) )
		);

		try {
			$this->drafts->import( $this->creator, $third, $third, $valid );
			self::fail( 'Not from itself.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_TRANSFER, $e->reason() );
		}
	}

	public function test_with_the_creator_s_own_code_the_fee_is_a_line_at_checkout_and_paid_on_that_order(): void {
		$this->fees->set_amount( '149,50' );

		$views                   = $this->base_views();
		$views[0]['thread_pack'] = 'gelato';

		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $views );

		$product = $this->submitted();
		$version = $this->pending_id( $product );

		$this->review->approve( $version );
		$this->drain();

		$shop     = (int) ( $this->products->find( $this->creator->id, $product )['wc_product_id'] ?? 0 );
		$codes    = new CreatorCodeRepository( $this->wpdb );
		$checkout = new DesignerFeeCheckout( new DesignerFeeRepository( $this->wpdb ), $this->products, $this->guard, $codes, new RecordingLogger() );
		$fee      = (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i', Tables::name( $this->wpdb, Tables::DESIGNER_FEES ) ) );

		self::assertGreaterThan( 0, $shop );
		self::assertSame( array(), $checkout->fees_for( array( $shop ), array() ), 'Without the code the balance pays, as before.' );

		$codes->insert( $this->creator->id, 'nova-own', 555, 1, new DateTimeImmutable( '2026-10-01' ) );
		$other = $this->service( CreatorService::class )->create( 'Other', CreatorStatus::Active, null );
		$codes->insert( $other->id, 'other-own', 556, 1, new DateTimeImmutable( '2026-10-01' ) );

		self::assertSame( array(), $checkout->fees_for( array( $shop ), array( 'other-own' => 556 ) ), 'Another creator\'s code pays nothing of this creator.' );
		self::assertSame( array(), $checkout->fees_for( array( $shop ), array( 'nova-own' => 999 ) ), 'Only the coupon the code was registered with.' );
		self::assertSame(
			array(
				array(
					'id'         => $fee,
					'creator_id' => $this->creator->id,
					'amount'     => '149.5000',
					'currency'   => 'DKK',
				),
			),
			$checkout->fees_for( array( $shop, $shop ), array( 'NOVA-OWN' => 555 ) ),
			'The creator\'s own code: the waiting fee, once.'
		);

		// The amount includes VAT: WooCommerce adds 25 % to the line.
		self::assertSame( 119.6, DesignerFeeCheckout::without_vat( 1495000, array( array( 'rate' => '25.0000' ) ) ) );
		self::assertSame( 149.5, DesignerFeeCheckout::without_vat( 1495000, array() ) );
		self::assertSame( array( 3, 4 ), DesignerFeeCheckout::fee_ids( '3,4,3' ) );
		self::assertSame( array(), DesignerFeeCheckout::fee_ids( '3;DROP' ) );

		// The order's fee line keeps the fees it pays.
		$item = new class() {
			/**
			 * Meta.
			 *
			 * @var array<string, mixed>
			 */
			public array $meta = array();

			/**
			 * Adds meta.
			 *
			 * @param string $key    Key.
			 * @param mixed  $value  Value.
			 * @param bool   $unique Unique.
			 */
			public function add_meta_data( string $key, mixed $value, bool $unique = false ): void {
				$this->meta[ $key ] = $value;
			}
		};
		$checkout->remember(
			$item,
			'merchboard-digitization-fee',
			(object) array(
				'id'              => 'merchboard-digitization-fee',
				'merchboard_fees' => (string) $fee,
			)
		);
		$checkout->remember(
			$item,
			'shipping-credit',
			(object) array(
				'id'              => 'shipping-credit',
				'merchboard_fees' => '99',
			)
		);
		self::assertSame( array( DesignerFeeCheckout::ITEM_META => (string) $fee ), $item->meta, 'Only the digitization fee line.' );

		// The order counts: paid on it, nothing drawn, and a later sale charges nothing.
		$adjustments = new PayoutAdjustmentRepository( $this->wpdb );

		// Placed but not paid yet: reserved, so another cart gets no line and a customer's sale charges nothing (review 66.4).
		$this->fees->reserve_on_order( $fee, 90 );
		self::assertSame( array( array( 'reserved', '149.5000', '90' ) ), $this->fee_rows() );
		self::assertSame( array(), $checkout->fees_for( array( $shop ), array( 'nova-own' => 555 ) ), 'No second fee line.' );
		$this->fees->charge_version( $version, 95 );
		self::assertSame( array(), $adjustments->totals( $this->creator->id ) );

		$this->fees->settle_on_order( $fee, 90 );
		$this->fees->charge_version( $version, 91 );

		self::assertSame( array( array( 'paid', '149.5000', '90' ) ), $this->fee_rows() );
		self::assertSame( array(), $adjustments->totals( $this->creator->id ) );
		self::assertSame( array(), $checkout->fees_for( array( $shop ), array( 'nova-own' => 555 ) ), 'Paid: no fee line any more.' );

		// Cancelled: it waits again, and only a later order charges it.
		$this->fees->reopen_order( 90 );
		self::assertSame( array( array( 'waiting', '149.5000', '90' ) ), $this->fee_rows() );

		$this->fees->charge_version( $version, 90 );
		self::assertSame( array( array( 'waiting', '149.5000', '90' ) ), $this->fee_rows(), 'Not the cancelled order.' );

		// A customer's order charged it before the creator's own order was paid: that charge is paid back.
		$this->fees->charge_version( $version, 92 );
		self::assertSame( array( 'DKK' => -1495000 ), $adjustments->totals( $this->creator->id ) );

		$this->fees->settle_on_order( $fee, 93 );
		$this->fees->settle_on_order( $fee, 93 );

		self::assertSame( array( array( 'paid', '149.5000', '93' ) ), $this->fee_rows() );
		self::assertSame( array( 'DKK' => 0 ), $adjustments->totals( $this->creator->id ), 'The creator never pays twice.' );

		// Another order paid it as well (a race at checkout): logged for the administrator, nothing changes.
		$this->fees->settle_on_order( $fee, 96 );
		self::assertSame( array( array( 'paid', '149.5000', '93' ) ), $this->fee_rows() );

		// The fee line's fees are never charged from the balance in the same job, also when marking them paid failed.
		$this->fees->reopen_order( 93 );
		$this->fees->charge_version( $version, 97, array( $fee ) );
		self::assertSame( array( array( 'waiting', '149.5000', '93' ) ), $this->fee_rows() );
		self::assertSame( array( 'DKK' => 0 ), $adjustments->totals( $this->creator->id ) );
		self::assertSame( 2, (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', Tables::name( $this->wpdb, Tables::AUDIT_LOG ), 'designer_fee_paid_on_order' ) ) );
		self::assertSame( 2, (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', Tables::name( $this->wpdb, Tables::AUDIT_LOG ), 'designer_fee_reopened' ) ) );
	}

	public function test_leaving_a_counted_status_queues_the_fee_job(): void {
		$this->fees->status_changed( 6, 'processing', 'cancelled' );
		$this->fees->status_changed( 7, 'completed', 'refunded' );
		$this->fees->status_changed( 8, 'pending', 'failed' );

		$this->fees->status_changed( 9, 'pending', 'on-hold' );

		self::assertSame( array( array( 6 ), array( 7 ), array( 8 ) ), array_map( static fn( array $job ): array => $job['args'], $this->queue->pending ), 'A fee paid on or reserved by an ended order waits again; on-hold keeps its reservation.' );
	}

	public function test_a_changed_file_costs_a_new_fee_and_a_printed_side_costs_none(): void {
		$this->fees->set_amount( '100' );

		$printed = $this->submitted();
		$version = $this->pending_id( $printed );

		self::assertNull( $this->products->version( $version )['fee_quote'] ?? null, 'No embroidery.' );

		$this->review->approve( $version );
		$this->drain();
		$this->fees->charge_version( $version, 1 );
		self::assertSame( array(), $this->fee_rows() );

		$views                   = $this->base_views();
		$views[0]['thread_pack'] = 'gelato';

		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $views );

		$no_fee = $this->submitted();

		$this->fees->set_amount( '0' );

		$later = $this->drafts->create( $this->creator, $this->base );

		$this->save( $later, '20' );
		$this->send_files( $later );
		$this->submissions->submit( $this->creator, $later );

		self::assertNull( $this->products->version( $this->pending_id( $later ) )['fee_quote'] ?? null, 'Without a fee nothing is kept.' );
		self::assertSame( '100.0000', $this->products->version( $this->pending_id( $no_fee ) )['fee_quote'] ?? null );
	}

	public function test_only_a_sale_queues_the_charge_and_only_who_handles_payouts_sets_the_fee(): void {
		$this->fees->status_changed( 5, 'pending', 'on-hold' );
		self::assertSame( array(), $this->queue->pending );

		$this->fees->status_changed( 5, 'pending', 'processing' );
		self::assertSame( array( array( DesignerFees::HOOK, array( 5 ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->pending ) );

		foreach ( array( 'gratis', '-5', '1.23456' ) as $amount ) {
			try {
				$this->fees->set_amount( $amount );
				self::fail( $amount );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::FEE_INVALID, $e->reason() );
			}
		}

		wp_set_current_user( 0 );

		try {
			$this->fees->set_amount( '10' );
			self::fail( 'Not without the right.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_AUTHORIZED, $e->reason() );
		} finally {
			wp_set_current_user( 1 );
		}
	}

	public function test_a_size_price_of_a_size_it_does_not_have_is_left_out_and_a_bad_one_refused(): void {
		$this->bases->save( $this->base, array_merge( $this->base_fields( '100' ), array( 'size_prices' => (string) wp_json_encode( array( 'XXL' => '150', 'M' => '' ) ) ) ), $this->base_views() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		self::assertSame( array(), $this->bases_row()->size_prices );

		try {
			$this->bases->save( $this->base, array_merge( $this->base_fields( '100' ), array( 'size_prices' => (string) wp_json_encode( array( 'M' => 'gratis' ) ) ) ), $this->base_views() );
			self::fail( 'A price must be a price.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::BASE_PRICE, $e->reason() );
		}
	}

	public function test_a_new_base_price_reaches_the_shop_and_the_settlement_follows_the_shop(): void {
		$product = $this->submitted();
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();
		$waiting = $this->submitted();
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );
		$prices  = new DesignerPrices( $this->wpdb, new PostMetaPricingProductStore() );

		$this->bases->save( $this->base, $this->base_fields( '159,95' ), $this->base_views() );

		self::assertSame( 1, $this->bases_version(), 'A new price does not make designs stale.' );
		self::assertSame( array( array( DesignerRepricing::HOOK, array( $product, 1 ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => DesignerRepricing::HOOK === $job['hook'] ) ) ), 'Only the product in the shop.' );
		self::assertSame( 1499500, ( $prices->price( $shop ) ?? self::fail( 'No price.' ) )->base_units, 'Until the shop has the new price, a sale is settled at the old one.' );

		$this->queue->drain(
			function ( string $hook, array $args ): void {
				$this->repricing->run( ...$args );
			}
		);

		self::assertSame( array( array( $shop, 1919400 ) ), $this->writer->prices, '159.95 + 20 %.' );
		self::assertSame( array( '191.9400', '159.9500' ), array( $this->products->product( $product )['shop_price'] ?? null, $this->products->product( $product )['shop_base_price'] ?? null ) );
		self::assertSame( 1599500, ( $prices->price( $shop ) ?? self::fail( 'No price.' ) )->base_units );
		self::assertSame( array( array( '191.9400', '179.9400' ) ), array_map( static fn( array $n ): array => array( $n[1]['price'], $n[1]['previous_price'] ), array_values( array_filter( $this->notified, static fn( array $n ): bool => DesignerNotifications::PRICE_CHANGED === $n[0] ) ) ) );
		self::assertSame( array( 'designer_product_repriced' ), $this->audit( 'designer_product_repriced' ) );

		$this->repricing->run( $product );
		self::assertCount( 1, $this->writer->prices, 'Unchanged: nothing written.' );

		$this->review->approve( $this->pending_id( $waiting ) );
		$this->drain();
		self::assertSame( 1919400, $this->writer->contents[1][1]->price_units, 'A design approved before is put in the shop at the new base price.' );
	}

	public function test_the_base_product_s_tags_reach_its_products_in_the_shop_and_new_approvals(): void {
		register_taxonomy( 'product_tag', 'product' );
		$term = wp_insert_term( 'MB37 Review hoodie', 'product_tag' );
		self::assertIsArray( $term );
		$tag     = (int) $term['term_id'];
		$product = $this->submitted();
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();
		$waiting = $this->submitted();
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );

		self::assertSame( array(), $this->writer->contents[0][1]->tag_ids, 'No tags yet.' );

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'tag_ids' => (string) wp_json_encode( array( $tag ) ) ) ), $this->base_views() );

		self::assertSame( 1, $this->bases_version(), 'Tags do not make designs stale (ADR-100).' );
		self::assertSame( array( array( DesignerTagSync::HOOK, array( $product, 1 ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => DesignerTagSync::HOOK === $job['hook'] ) ) ), 'Only the product in the shop.' );

		$this->queue->drain(
			function ( string $hook, array $args ): void {
				if ( DesignerTagSync::HOOK === $hook ) {
					$this->tag_sync->run( ...$args );
				}
			}
		);

		self::assertSame( array( array( $shop, array( $tag ) ) ), $this->writer->tags );

		// Saved again unchanged: no job.
		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'tag_ids' => (string) wp_json_encode( array( $tag ) ) ) ), $this->base_views() );
		self::assertSame( array(), array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => DesignerTagSync::HOOK === $job['hook'] ) ) );

		$this->review->approve( $this->pending_id( $waiting ) );
		$this->drain();
		self::assertSame( array( $tag ), $this->writer->contents[1][1]->tag_ids, 'A design approved later gets them with its content.' );
	}

	public function test_the_base_product_s_weight_reaches_its_products_in_the_shop_and_new_approvals(): void {
		$product = $this->submitted();
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();
		$waiting = $this->submitted();
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );

		self::assertSame( 200, $this->writer->contents[0][1]->weight_grams, 'The rules\' weight of a tee, given when the base product was made.' );

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'weight' => '0.18' ) ), $this->base_views() );

		self::assertSame( 1, $this->bases_version(), 'A weight does not make designs stale.' );
		self::assertSame( array( array( DesignerWeightSync::HOOK, array( $product, 1 ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => DesignerWeightSync::HOOK === $job['hook'] ) ) ), 'Only the product in the shop.' );

		$this->queue->drain(
			function ( string $hook, array $args ): void {
				if ( DesignerWeightSync::HOOK === $hook ) {
					$this->weight_sync->run( ...$args );
				}
			}
		);

		self::assertSame( array( array( $shop, 180 ) ), $this->writer->weights );

		// Saved again unchanged, or without the field: no job.
		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'weight' => '0,18' ) ), $this->base_views() );
		$this->bases->save( $this->base, $this->base_fields( '149,95' ), $this->base_views() );
		self::assertSame( array(), array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => DesignerWeightSync::HOOK === $job['hook'] ) ) );

		$this->review->approve( $this->pending_id( $waiting ) );
		$this->drain();
		self::assertSame( 180, $this->writer->contents[1][1]->weight_grams, 'A design approved later gets it with its content.' );

		// Removed on the base product: removed in the shop.
		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'weight' => '' ) ), $this->base_views() );
		$this->queue->drain(
			function ( string $hook, array $args ): void {
				if ( DesignerWeightSync::HOOK === $hook ) {
					$this->weight_sync->run( ...$args );
				}
			}
		);
		self::assertSame( array( array( $shop, 180 ), array( $shop, null ), array( (int) ( $this->products->product( $waiting )['wc_product_id'] ?? 0 ), null ) ), $this->writer->weights );
	}

	public function test_new_weight_rules_restart_the_fill_from_the_first_base_product(): void {
		// Review 2.13.0: a chain half way through has passed base products with the old rules.
		$this->queue->enqueue( DesignerWeightSync::FILL_HOOK, array( 5 ) );
		$this->weight_sync->rules_changed();

		self::assertSame( array( array( 0 ) ), array_column( array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => DesignerWeightSync::FILL_HOOK === $job['hook'] ) ), 'args' ) );
		self::assertTrue( DesignerWeightSync::due() );
	}

	public function test_a_colour_with_a_design_of_its_own_has_its_own_price_and_print_files_from_the_shop_to_the_order_line(): void {
		$table = $this->table( Tables::DESIGNER_BASES );
		$views = (array) json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT views FROM %i WHERE id = %d', $table, $this->base ) ), true );
		$this->wpdb->update(
			$table,
			array(
				'views'            => (string) wp_json_encode( array( $views[0], array_merge( (array) $views[0], array( 'key' => 'back', 'name' => 'Back' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				'extra_side_price' => '50.0000',
			),
			array( 'id' => $this->base )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: a second side without new uploads.

		$product   = $this->drafts->create( $this->creator, $this->base );
		$rectangle = array(
			'type'        => 'rect',
			'id'          => 'r1',
			'x'           => 50,
			'y'           => 50,
			'width'       => 40,
			'height'      => 40,
			'angle'       => 0,
			'scaleX'      => 1,
			'scaleY'      => 1,
			'opacity'     => 1,
			'fill'        => '#00ff00',
			'strokeWidth' => 0,
			'radius'      => 0,
		);
		$this->drafts->save(
			$this->creator,
			$product,
			array(
				'title'        => 'Two designs',
				'colors'       => array( 'black', 'sand' ),
				'sizes'        => array( 'S', 'M' ),
				'profit_kind'  => 'percent',
				'profit_value' => '20',
				'design'       => array(
					'version' => 1,
					'sides'   => array( 'front' => array( $rectangle ) ),
					'designs' => array(
						array(
							'id'     => 'd1',
							'colors' => array( 'sand' ),
							'sides'  => array(
								'front' => array( $rectangle ),
								'back'  => array( $rectangle ),
							),
						),
					),
				),
			),
			new DesignValidator( static fn(): bool => false, array() )
		);
		self::assertSame( '239.9400', $this->products->draft( $product )['quoted_price'] ?? null, 'The headline price is the highest: sand has a back.' );

		$upload = static fn( int $width, int $height ): array => AlertImagesTest::upload( AlertImagesTest::png( $width, $height ), 'file.png' );
		foreach ( array( 'print:front', 'print:front:d1', 'print:back:d1' ) as $slot ) {
			$this->submissions->attach( $this->creator, $product, $slot, $upload( 118, 157 ) );
		}
		foreach ( array( 'mockup:front:black', 'mockup:front:sand', 'mockup:back:sand' ) as $slot ) {
			$this->submissions->attach( $this->creator, $product, $slot, $upload( 400, 400 ) );
		}
		$this->submissions->submit( $this->creator, $product );
		$version = $this->pending_id( $product );
		$this->review->approve( $version );
		$this->drain();

		[ , $content ] = $this->writer->contents[0];
		self::assertSame(
			array(
				'black' => array(
					'S' => 1799400,
					'M' => 1799400,
				),
				'sand'  => array(
					'S' => 2399400,
					'M' => 2399400,
				),
			),
			$content->color_prices,
			'Black: 149.95 + 20 %. Sand: (149.95 + 50) + 20 %.'
		);
		self::assertSame( '{"black":{"S":"149.9500","M":"149.9500"},"sand":{"S":"199.9500","M":"199.9500"}}', $this->products->product( $product )['shop_base_prices'] ?? null );

		// The settlement follows the colour of the variation sold.
		$shop   = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );
		$sand   = self::post_with_size( 'M' );
		$black  = self::post_with_size( 'S' );
		$prices = new DesignerPrices( $this->wpdb, new PostMetaPricingProductStore() );
		update_post_meta( $sand, DesignerPrices::COLOR_META, 'sand' );
		update_post_meta( $black, DesignerPrices::COLOR_META, 'black' );
		self::assertSame( array( 1999500, 1499500, 1999500 ), array( $prices->price( $shop, $sand )?->base_units, $prices->price( $shop, $black )?->base_units, $prices->price( $shop )?->base_units ), 'Without a variation, the highest.' );

		// The administrator sees only the print files of the line's colour, all of them when it cannot be told.
		self::assertSame( array( '>front<' ), $this->order_links( $version, 'S', 'black' ) );
		self::assertSame( array( '>front – Sand<', '>back – Sand<' ), $this->order_links( $version, 'S', 'sand' ) );
		self::assertSame( array( '>front<', '>front – Sand<', '>back – Sand<' ), $this->order_links( $version, 'S', '' ) );
	}

	public function test_a_second_design_area_costs_the_extra_price_which_is_secured_and_follows_a_new_price(): void {
		$table = $this->table( Tables::DESIGNER_BASES );
		$views = (array) json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT views FROM %i WHERE id = %d', $table, $this->base ) ), true );
		$back  = array_merge(
			(array) $views[0],
			array(
				'key'  => 'back',
				'name' => 'Back',
			)
		);

		$this->wpdb->update(
			$table,
			array(
				'views'            => (string) wp_json_encode( array( $views[0], $back ) ),
				'extra_side_price' => '50.0000',
			),
			array( 'id' => $this->base )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: a second side without new uploads.

		$one = $this->submitted();
		$two = $this->drafts->create( $this->creator, $this->base );
		$this->save( $two, '20', array( 'front', 'back' ) );
		self::assertSame( '239.9400', $this->products->draft( $two )['quoted_price'] ?? null, '(149.95 + 50) + 20 %.' );

		$this->send_files( $two, array( 'front', 'back' ) );
		$this->submissions->submit( $this->creator, $two );
		$this->review->approve( $this->pending_id( $one ) );
		$this->drain();
		$this->review->approve( $this->pending_id( $two ) );
		$this->drain();

		$shop   = (int) ( $this->products->product( $two )['wc_product_id'] ?? 0 );
		$prices = new DesignerPrices( $this->wpdb, new PostMetaPricingProductStore() );
		$price  = $prices->price( $shop ) ?? self::fail( 'No price.' );

		self::assertSame( array( 1799400, 2399400 ), array( $this->writer->contents[0][1]->price_units, $this->writer->contents[1][1]->price_units ), 'One area costs nothing extra.' );
		self::assertSame( array( '239.9400', '199.9500' ), array( $this->products->product( $two )['shop_price'] ?? null, $this->products->product( $two )['shop_base_price'] ?? null ) );
		self::assertSame( array( 1999500, 399900 ), array( $price->base_units, $price->profit_units ), 'The extra price is secured for the company.' );

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'extra_side_price' => '60' ) ), array( $this->base_views()[0], array_merge( $this->base_views()[0], array( 'key' => 'back', 'name' => 'Back' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->queue->drain(
			function ( string $hook, array $args ): void {
				if ( DesignerRepricing::HOOK === $hook ) {
					$this->repricing->run( ...$args );
				}
			}
		);

		self::assertSame( array( array( $shop, 2519400 ) ), $this->writer->prices, 'A new extra price reaches only the product that uses it: (149.95 + 60) + 20 %.' );
		self::assertSame( '209.9500', $this->products->product( $two )['shop_base_price'] ?? null );

		// The back becomes a small area at 20 (the owner's choice 2026-11-03): the shop follows.
		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'extra_side_price' => '60', 'small_side_price' => '20' ) ), array( $this->base_views()[0], array_merge( $this->base_views()[0], array( 'key' => 'back', 'name' => 'Back', 'small' => '1' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->queue->drain(
			function ( string $hook, array $args ): void {
				if ( DesignerRepricing::HOOK === $hook ) {
					$this->repricing->run( ...$args );
				}
			}
		);

		self::assertSame( array( true, 200000 ), array( $this->bases_row()->views[1]->small ?? null, $this->bases_row()->small_side_units ) );
		self::assertSame( array( $shop, 2039400 ), $this->writer->prices[ array_key_last( $this->writer->prices ) ] ?? null, 'The front is included and the small back costs 20: (149.95 + 20) + 20 %.' );
		self::assertSame( '169.9500', $this->products->product( $two )['shop_base_price'] ?? null );

		// Left out of the form, a side stays small.
		$this->bases->save( $this->base, $this->base_fields( '149,95' ), array( $this->base_views()[0], array_merge( $this->base_views()[0], array( 'key' => 'back', 'name' => 'Back' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertTrue( $this->bases_row()->views[1]->small ?? null );
	}

	public function test_a_retired_base_product_takes_its_products_out_of_the_shop(): void {
		$product = $this->submitted();
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();
		$waiting = $this->submitted();
		$version = $this->pending_id( $waiting );
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );

		$this->bases->retire( $this->base );

		self::assertSame( 'rejected', $this->state( $version )[0], 'A waiting design is rejected.' );
		self::assertStringContainsString( 'no longer offer', (string) ( $this->products->version( $version )['note'] ?? '' ) );
		$this->drain_retirement();

		self::assertSame( array( $shop ), $this->writer->unpublished );
		self::assertSame( 'retired', $this->products->product( $product )['status'] ?? null );
		self::assertSame( array( DesignerNotifications::REJECTED, DesignerNotifications::UNPUBLISHED ), $this->types( DesignerNotifications::REJECTED, DesignerNotifications::UNPUBLISHED ) );
		self::assertSame( array( 'designer_base_retired', 'designer_product_unpublished' ), $this->audit( 'designer_base_retired', 'designer_product_unpublished' ) );

		$this->retirement->run( $product );
		self::assertCount( 1, $this->writer->unpublished, 'Once.' );

		foreach (
			array(
				fn() => $this->bases->save( $this->base, $this->base_fields( '99' ), $this->base_views() ),
				fn() => $this->bases->set_active( $this->base, true ),
				fn() => $this->submissions->change( $this->creator, $product ),
			) as $operation
		) {
			try {
				$operation();
				self::fail( 'A retired base product is final.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::BASE_RETIRED, $e->reason() );
			}
		}

		$this->repricing->run( $product );
		self::assertSame( array(), $this->writer->prices, 'A retired product is never repriced.' );
	}

	public function test_the_creator_sees_each_product_s_state_in_the_section_products(): void {
		$live = $this->submitted();
		$this->review->approve( $this->pending_id( $live ) );
		$this->drain();
		$this->submissions->change( $this->creator, $live );
		$this->save( $live, '30' );
		$this->send_files( $live );
		$this->submissions->submit( $this->creator, $live );
		$waiting  = $this->submitted();
		$rejected = $this->submitted();
		$this->review->reject( $this->pending_id( $rejected ), 'Please use a sharper logo.' );
		$draft = $this->drafts->create( $this->creator, $this->base );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true ) ) );
		wp_set_current_user( (int) $this->creator->user_id );

		$states = $this->states();
		self::assertSame(
			array(
				$draft    => array( 'draft', null, null, null, true ),
				$rejected => array( 'rejected', null, null, 'Please use a sharper logo.', true ),
				$waiting  => array( 'waiting', null, '179.9400', null, false ),
				$live     => array( 'in_shop', '179.9400', '194.9400', null, false ),
			),
			array_map( static fn( array $state ): array => array( $state['state'], $state['price'], $state['pending']['price'] ?? null, $state['rejection']['note'] ?? null, $state['draft'] ), array_column( $states, null, 'id' ) )
		);
		self::assertSame( array( 'DKK' ), array_values( array_unique( array_column( $states, 'currency' ) ) ) );

		$shop = (int) ( $this->products->product( $live )['wc_product_id'] ?? 0 );
		$link = get_permalink( $shop );
		self::assertSame( is_string( $link ) ? $link : null, array_column( $this->states(), 'url', 'id' )[ $live ] );

		wp_set_current_user( 1 );
		$this->bases->retire( $this->base );
		$this->drain_retirement();
		wp_set_current_user( (int) $this->creator->user_id );
		$retired = array_column( $this->states(), null, 'id' );
		self::assertSame( array( 'retired', null, null ), array( $retired[ $live ]['state'], $retired[ $live ]['pending'], $retired[ $live ]['rejection'] ) );
		self::assertSame( 'rejected', $retired[ $waiting ]['state'], 'Retiring rejects what waits.' );

		wp_set_current_user( $this->create_user( 'other-creator' ) );
		$refused = $this->controller()->products();
		self::assertInstanceOf( WP_Error::class, $refused, 'Only a creator gets an answer.' );
		self::assertSame( 403, rest_convert_error_to_response( $refused )->get_status() );
	}

	public function test_a_product_is_named_after_its_creator_and_base_and_no_two_names_are_the_same(): void {
		$first  = $this->drafts->create( $this->creator, $this->base );
		$second = $this->drafts->create( $this->creator, $this->base );
		$input  = array(
			'title'        => 'Winter',
			'description'  => 'Mine.',
			'colors'       => array( 'black' ),
			'sizes'        => array( 'S' ),
			'profit_kind'  => 'fixed',
			'profit_value' => '10',
			'design'       => array(
				'version' => 1,
				'sides'   => array(),
			),
		);
		$valid  = new DesignValidator( static fn(): bool => false, array() );

		$this->drafts->save( $this->creator, $first, $input, $valid );

		$draft = $this->products->draft( $first );

		self::assertSame( 'Nova Organic tee - Winter', $draft['title'] ?? null );
		self::assertSame( $this->bases_repository()->find( $this->base )->description ?? null, $draft['description'] ?? null, 'The creator cannot write the description.' );

		try {
			$this->drafts->save( $this->creator, $second, $input, $valid );
			self::fail( 'Two products with one name.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_NAME_TAKEN, $e->reason() );
		}

		// Confirmed by the creator, a second product may have the name (ADR-124).
		$this->drafts->save( $this->creator, $second, array_merge( $input, array( 'same_name' => true ) ), $valid );
		self::assertSame( 'Nova Organic tee - Winter', $this->products->draft( $second )['title'] ?? null );
		$this->drafts->save( $this->creator, $second, array_merge( $input, array( 'profit_value' => '12' ) ), $valid );
		self::assertSame( 'Nova Organic tee - Winter', $this->products->draft( $second )['title'] ?? null, 'Once confirmed, the draft keeps its name without asking again.' );

		$this->drafts->save( $this->creator, $second, array_merge( $input, array( 'title' => 'Summer' ) ), $valid );
		$this->drafts->save( $this->creator, $first, array_merge( $input, array( 'profit_value' => '11' ) ), $valid );
		self::assertSame( 'Nova Organic tee - Summer', $this->products->draft( $second )['title'] ?? null, 'A product can keep its own name.' );

		$this->shop()->remove( $this->creator, $first );
		$this->drafts->save( $this->creator, $second, $input, $valid );
		self::assertSame( 'Nova Organic tee - Winter', $this->products->draft( $second )['title'] ?? null, 'A deleted design frees its name.' );
	}

	public function test_an_administrator_renames_a_creator_s_products_and_deletes_their_drafts(): void {
		$live  = $this->live_product();
		$shop  = (int) ( $this->products->product( $live )['wc_product_id'] ?? 0 );
		$draft = $this->drafts->create( $this->creator, $this->base );
		$admin = $this->admin();
		wp_set_current_user( 1 );

		$list = array_column( $admin->for_creator( $this->creator ), null, 'id' );
		self::assertSame( array( 'in_shop', 'Nova Organic tee', 'Stream tee', false, false ), array( $list[ $live ]['state'], $list[ $live ]['prefix'], $list[ $live ]['postfix'], $list[ $live ]['deletable'], $list[ $live ]['discardable'] ) );
		self::assertSame( array( 'draft', true ), array( $list[ $draft ]['state'], $list[ $draft ]['deletable'] ) );

		// Only the addition; in the shop at once.
		self::assertTrue( $admin->rename( $this->creator, $live, ' - Gamer tee ' ) );
		self::assertSame( 'Nova Organic tee - Gamer tee', $this->products->live( $live )['title'] ?? null );
		self::assertSame( array( array( $shop, 'Nova Organic tee - Gamer tee' ) ), $this->writer->names );
		self::assertFalse( $admin->rename( $this->creator, $live, 'Gamer tee' ), 'The same name changes nothing.' );

		try {
			$admin->rename( $this->creator, $draft, 'Gamer tee' );
			self::fail( 'The name is taken.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_NAME_TAKEN, $e->reason() );
		}

		self::assertTrue( $admin->rename( $this->creator, $draft, 'Gamer tee', true ), 'Confirmed: the same name.' );
		self::assertSame( 'Nova Organic tee - Gamer tee', $this->products->draft( $draft )['title'] ?? null );

		// The creator's editor, opened before the rename, keeps the administrator's name unless the creator changes it.
		$input = array(
			'title'        => 'Old',
			'title_base'   => 'Old',
			'colors'       => array( 'black' ),
			'sizes'        => array( 'S' ),
			'profit_kind'  => 'fixed',
			'profit_value' => '10',
			'design'       => array(
				'version' => 1,
				'sides'   => array(),
			),
		);
		$valid = new DesignValidator( static fn(): bool => false, array() );
		$named = fn(): mixed => $this->products->draft( $draft )['title'] ?? null;
		$this->drafts->save( $this->creator, $draft, $input, $valid );
		self::assertSame( 'Nova Organic tee - Gamer tee', $named() );
		$this->drafts->save( $this->creator, $draft, array_merge( $input, array( 'title' => 'New' ) ), $valid );
		self::assertSame( 'Nova Organic tee - New', $named() );
		wp_set_current_user( 1 );
		self::assertSame( array( 'designer_product_renamed', 'designer_product_renamed' ), $this->audit( 'designer_product_renamed' ) );

		$other = $this->service( CreatorService::class )->create( 'Other', CreatorStatus::Active, null );

		try {
			$admin->rename( $other, $live, 'Mine' );
			self::fail( 'Not the other creator\'s.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_UNKNOWN, $e->reason() );
		}

		// A change of a product in the shop is discarded; the shop keeps its version.
		$this->submissions->change( $this->creator, $live );
		self::assertTrue( array_column( $admin->for_creator( $this->creator ), null, 'id' )[ $live ]['discardable'] );
		self::assertSame( 'discarded', $admin->delete_draft( $this->creator, $live ) );
		self::assertNull( $this->products->draft( $live ) );
		self::assertNotNull( $this->products->live( $live ) );

		// A draft that never reached the shop is gone for good.
		self::assertSame( 'deleted', $admin->delete_draft( $this->creator, $draft ) );
		self::assertNull( $this->products->product( $draft ) );
		self::assertSame( array( 'designer_change_discarded_by_admin', 'designer_draft_deleted_by_admin' ), $this->audit( 'designer_change_discarded_by_admin', 'designer_draft_deleted_by_admin', 'designer_product_deleted', 'designer_change_discarded' ) );

		// A design waiting for approval is decided in the queue, not deleted here.
		$waiting = $this->submitted();

		try {
			$admin->delete_draft( $this->creator, $waiting );
			self::fail( 'It waits for approval.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_NOT_DRAFT, $e->reason() );
		}

		self::assertNotNull( $this->products->pending( $waiting ) );
	}

	public function test_a_background_colour_is_kept_only_where_the_base_product_offers_it(): void {
		$product = $this->drafts->create( $this->creator, $this->base );
		$valid   = new DesignValidator( static fn(): bool => false, array() );
		$input   = array(
			'title'        => 'Jersey',
			'colors'       => array( 'black' ),
			'sizes'        => array( 'S' ),
			'profit_kind'  => 'percent',
			'profit_value' => '20',
			'design'       => array(
				'version'    => 1,
				'sides'      => array(),
				'background' => array( 'front' => '#C8102E' ),
			),
		);
		$stored  = fn(): array => (array) json_decode( (string) ( $this->products->draft( $product )['design'] ?? '' ), true );

		$this->drafts->save( $this->creator, $product, $input, $valid );
		self::assertArrayNotHasKey( 'background', $stored(), 'Not ticked: the colour is dropped (ADR-095).' );

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'background_color' => '1' ) ), array( $this->base_views()[0] ) );
		$this->drafts->save( $this->creator, $product, $input, $valid );

		self::assertSame( array( 'front' => '#c8102e' ), $stored()['background'] ?? null );
		self::assertSame( array( 'front' ), SubmissionFiles::used_sides( $stored() ), 'Printed: it gets a print file.' );
		self::assertSame( $this->bases_row()->base_units, DesignerPrices::secured_base( $this->bases_row(), $stored() ), 'And free: no extra area.' );
	}

	public function test_a_creator_s_new_name_reaches_their_products(): void {
		$product = $this->live_product();
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );

		$this->shop()->creator_renamed( $this->creator->id, 'Nova', 'Stella' );

		self::assertSame( 'Stella Organic tee - Stream tee', $this->products->live( $product )['title'] ?? null );
		self::assertSame( array( array( $shop, 'Stella Organic tee - Stream tee' ) ), $this->writer->names );

		// A name left behind by an earlier change: no addition the creator never wrote (2026-12-30).
		$history = new AuditRepository( $this->wpdb );
		$base    = $this->bases_repository()->find( $this->base );
		self::assertNotNull( $base );
		self::assertFalse( $history->creator_renamed( $this->creator->id ) );
		self::assertSame( 'Former Organic tee', ( new DesignerBaseNames( $history ) )->addition( 'Former Organic tee', $this->creator, $base ), 'Their own words.' );

		$this->service( AuditTrail::class )->record( AuditAction::CreatorUpdated, $this->creator->id, array( 'changed_fields' => array( 'display_name' ) ) );
		self::assertTrue( $history->creator_renamed( $this->creator->id ) );
		self::assertSame( '', ( new DesignerBaseNames( $history ) )->addition( 'Former Organic tee', $this->creator, $base ) );
		self::assertSame( 'Blue', ( new DesignerBaseNames( $history ) )->addition( 'Former Organic tee - Blue', $this->creator, $base ) );
	}

	public function test_the_names_from_before_get_a_dash_before_the_addition_once(): void {
		$product = $this->live_product();
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );
		$plain   = $this->drafts->create( $this->creator, $this->base );
		$table   = $this->table( Tables::DESIGNER_VERSIONS );

		// Names as they were stored before the rule (ADR-102).
		$this->wpdb->update( $table, array( 'title' => 'Nova Organic tee Stream tee' ), array( 'design_product_id' => $product ) );
		self::assertSame( 'Nova Organic tee', $this->products->draft( $plain )['title'] ?? null, 'No addition: nothing to separate.' );

		$queue = new FakeJobQueue();
		$names = new DesignerNameSeparator( $this->wpdb, $this->products, $this->bases_repository(), $this->service( CreatorRepository::class ), $this->guard, $this->writer, $queue, $this->service( Logger::class ) );

		self::assertTrue( DesignerNameSeparator::due() );
		$names->start();
		$names->start();
		self::assertSame( array( DesignerNameSeparator::HOOK ), $queue->pending_hooks(), 'Queued once.' );
		self::assertTrue( DesignerNameSeparator::due(), 'Done only when the last batch has run.' );

		$this->writer->names = array();
		$queue->drain(
			static function ( string $hook, array $args ) use ( $names ): void {
				$names->run( $args[0] ?? 0 );
			}
		);

		self::assertSame( 'Nova Organic tee - Stream tee', $this->products->live( $product )['title'] ?? null );
		self::assertSame( array( array( $shop, 'Nova Organic tee - Stream tee' ) ), $this->writer->names, 'The shop gets the new name too.' );
		self::assertSame( 'Nova Organic tee', $this->products->draft( $plain )['title'] ?? null );
		self::assertFalse( DesignerNameSeparator::due() );
		$names->start();
		self::assertSame( array(), $queue->pending_hooks(), 'Never again.' );

		// Run again: nothing changes twice.
		$this->writer->names = array();
		$names->run( 0 );
		self::assertSame( 'Nova Organic tee - Stream tee', $this->products->live( $product )['title'] ?? null );
		self::assertSame( array(), $this->writer->names );
	}

	public function test_a_creator_s_former_name_goes_from_every_product_once(): void {
		$table    = $this->table( Tables::DESIGNER_VERSIONS );
		$live     = $this->live_product();
		$shop     = (int) ( $this->products->product( $live )['wc_product_id'] ?? 0 );
		$first    = $this->drafts->create( $this->creator, $this->base );
		$second   = $this->drafts->create( $this->creator, $this->base );
		$rejected = $this->drafts->create( $this->creator, $this->base );

		// The creator was "Former" when they were made; two of them have the same name.
		$this->wpdb->update( $table, array( 'title' => 'Former Organic tee - Stream tee' ), array( 'design_product_id' => $live ) );

		foreach ( array( $first, $second, $rejected ) as $product ) {
			$this->wpdb->update( $table, array( 'title' => 'Former Organic tee' ), array( 'design_product_id' => $product ) );
		}

		$this->wpdb->update( $table, array( 'status' => DesignerProductRepository::REJECTED ), array( 'design_product_id' => $rejected ) );
		$this->service( AuditTrail::class )->record( AuditAction::CreatorUpdated, $this->creator->id, array( 'changed_fields' => array( 'display_name' ) ) );

		$this->writer->names = array();
		( new DesignerNameSeparator( $this->wpdb, $this->products, $this->bases_repository(), $this->service( CreatorRepository::class ), $this->guard, $this->writer, new FakeJobQueue(), $this->service( Logger::class ), new DesignerBaseNames( new AuditRepository( $this->wpdb ) ) ) )->run( 0 );

		self::assertSame( 'Nova Organic tee - Stream tee', $this->products->live( $live )['title'] ?? null );
		self::assertSame( array( array( $shop, 'Nova Organic tee - Stream tee' ) ), $this->writer->names, 'The shop too.' );
		self::assertSame( 'Nova Organic tee', $this->products->draft( $first )['title'] ?? null );
		self::assertSame( 'Nova Organic tee', $this->products->draft( $second )['title'] ?? null, 'Also when another product has the name.' );
		self::assertSame( 'Nova Organic tee', $this->products->newest( $rejected )['title'] ?? null, 'A rejected design is shown with its name.' );
		self::assertFalse( DesignerNameSeparator::due() );
	}

	public function test_the_products_get_the_base_product_s_new_name_when_the_administrator_asks(): void {
		$product = $this->live_product();
		$shop    = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );
		$plain   = $this->drafts->create( $this->creator, $this->base );
		$own     = $this->drafts->create( $this->creator, $this->base );
		$table   = $this->table( Tables::DESIGNER_VERSIONS );

		// A name from before the naming rule stays.
		$this->wpdb->update( $table, array( 'title' => 'My own tee' ), array( 'design_product_id' => $own ) );

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'name' => 'Premium tee' ) ), $this->base_views() );
		self::assertSame( 'Nova Organic tee - Stream tee', $this->products->live( $product )['title'] ?? null, 'Renaming the base product alone changes nothing.' );

		// The editor's name field holds the creator's addition only, also under the old name (2026-12-30).
		$base  = $this->bases_repository()->find( $this->base );
		$names = new DesignerBaseNames( new AuditRepository( $this->wpdb ) );
		self::assertNotNull( $base );
		self::assertSame( '', $names->addition( 'Nova Organic tee', $this->creator, $base ) );
		self::assertSame( 'Stream tee', $names->addition( 'Nova Organic tee - Stream tee', $this->creator, $base ) );
		self::assertSame( '', $names->addition( 'Nova Premium tee - Nova Organic tee', $this->creator, $base ), 'An old name saved as the addition.' );
		self::assertSame( 'My own tee', $names->addition( 'My own tee', $this->creator, $base ) );

		$queue  = new FakeJobQueue();
		$rename = new DesignerBaseRename( $this->wpdb, $this->products, $this->bases_repository(), $this->service( CreatorRepository::class ), $this->guard, $this->writer, $queue, $this->service( AuditTrail::class ), new AuditRepository( $this->wpdb ), $this->service( Logger::class ) );

		self::assertFalse( $rename->renamed( $this->base, 'Premium tee' ), 'A save with the same name.' );
		self::assertFalse( $rename->renamed( $this->base, null ), 'A new base product.' );
		self::assertSame( array(), $queue->pending_hooks() );

		self::assertSame( 3, $rename->start( $this->base ) );
		self::assertTrue( $rename->renamed( $this->base, 'Organic tee' ), 'A save with a new name asks for the same job.' );
		self::assertSame( array( DesignerBaseRename::HOOK ), $queue->pending_hooks(), 'Queued once.' );
		self::assertSame( '2', (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', $this->table( Tables::AUDIT_LOG ), AuditAction::DesignerProductNamesUpdated->value ) ), 'Each click is audited.' );

		$this->writer->names = array();
		$queue->drain(
			static function ( string $hook, array $args ) use ( $rename ): void {
				$rename->run( $args[0] ?? 0, $args[1] ?? 0 );
			}
		);

		self::assertSame( 'Nova Premium tee - Stream tee', $this->products->live( $product )['title'] ?? null, 'The creator\'s name and addition stay.' );
		self::assertSame( array( array( $shop, 'Nova Premium tee - Stream tee' ) ), $this->writer->names, 'The shop gets the new name too.' );
		self::assertSame( 'Nova Premium tee', $this->products->draft( $plain )['title'] ?? null );
		self::assertSame( 'My own tee', $this->products->draft( $own )['title'] ?? null );

		// Run again: nothing changes twice.
		$this->writer->names = array();
		$rename->run( $this->base, 0 );
		self::assertSame( array(), $this->writer->names );
		self::assertSame( array(), $queue->pending_hooks() );
	}

	public function test_a_change_can_be_discarded_and_the_shop_keeps_its_version(): void {
		$product = $this->live_product();
		$live    = $this->products->live( $product );

		try {
			$this->shop()->discard( $this->creator, $product );
			self::fail( 'There is no change.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_NOT_DRAFT, $e->reason() );
		}

		$this->submissions->change( $this->creator, $product );
		$this->save( $product, '30' );
		$this->as_creator();

		$states = array_column( $this->states(), null, 'id' );
		self::assertSame( array( 'in_shop', true ), array( $states[ $product ]['state'], $states[ $product ]['draft'] ), 'A change is not a draft of the product.' );

		$this->shop()->discard( $this->creator, $product );

		self::assertNull( $this->products->draft( $product ) );
		self::assertSame( $live['id'] ?? null, $this->products->live( $product )['id'] ?? null );
		self::assertContains( 'designer_change_discarded', $this->audit( 'designer_change_discarded' ) );

		$this->submissions->change( $this->creator, $product );
		self::assertNotNull( $this->products->draft( $product ), 'A new change can start.' );

		$draft = $this->drafts->create( $this->creator, $this->base );

		try {
			$this->shop()->discard( $this->creator, $draft );
			self::fail( 'Only a product in the shop has a change.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_LIVE, $e->reason() );
		}
	}

	public function test_a_creator_takes_a_product_out_of_the_shop_and_puts_it_back(): void {
		$product = $this->live_product();
		$this->as_creator();

		$state = fn(): string => (string) array_column( $this->states(), 'state', 'id' )[ $product ];

		self::assertSame( 'in_shop', $state() );

		$this->shop()->set_published( $this->creator, $product, false );
		self::assertSame( 'hidden', $state() );
		self::assertNull( array_column( $this->states(), 'url', 'id' )[ $product ], 'Out of the shop: no link.' );

		$this->shop()->set_published( $this->creator, $product, true );
		self::assertSame( 'in_shop', $state() );
		self::assertSame( array( 'designer_product_hidden', 'designer_product_published' ), $this->audit( 'designer_product_hidden', 'designer_product_published' ) );

		$waiting = $this->submitted();

		try {
			$this->shop()->set_published( $this->creator, $waiting, true );
			self::fail( 'Never approved: it cannot be published by its creator.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_LIVE, $e->reason() );
		}

		wp_set_current_user( 1 );
		$this->bases->retire( $this->base );
		$this->drain_retirement();

		try {
			$this->shop()->set_published( $this->creator, $product, true );
			self::fail( 'A retired product stays out.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_LIVE, $e->reason() );
		}
	}

	public function test_a_creator_who_is_off_the_website_puts_nothing_in_the_shop(): void {
		$product  = $this->live_product();
		$creators = new CreatorRepository( $this->wpdb );
		$this->as_creator();
		$creators->take_offline( $this->creator->id );
		$offline = $creators->find( $this->creator->id );
		self::assertNotNull( $offline );

		$this->shop()->set_published( $offline, $product, false );

		try {
			$this->shop()->set_published( $offline, $product, true );
			self::fail( 'Refused until the creator is back (ADR-156).' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::CREATOR_OFFLINE, $e->reason() );
		}
	}

	public function test_a_product_from_the_shop_moves_to_the_deleted_designs_and_keeps_what_orders_need(): void {
		$product = $this->live_product();
		$version = (int) ( $this->products->live( $product )['id'] ?? 0 );
		$files   = $this->products->version( $version )['files'] ?? null;
		$this->submissions->change( $this->creator, $product );
		$this->save( $product, '30' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );
		$shop = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );

		$this->shop()->remove( $this->creator, $product );

		self::assertSame( array( $shop ), $this->writer->unpublished );
		self::assertSame( 'deleted', $this->products->product( $product )['status'] ?? null );
		self::assertNull( $this->products->find( $this->creator->id, $product ), 'Gone from the lists.' );
		self::assertNull( $this->products->pending( $product ), 'The waiting change is withdrawn.' );
		self::assertNull( $this->products->draft( $product ) );
		self::assertSame( $files, $this->products->version( $version )['files'] ?? null, 'Orders keep the print files.' );
		self::assertSame( array(), $this->products->in_shop_of_base( $this->base, false ), 'A retired base product leaves it alone.' );
		self::assertSame( array( $product ), array_map( 'intval', array_column( $this->products->deleted_for_creator( $this->creator->id ), 'id' ) ) );
		self::assertNotNull( $this->products->preview_file( $product ), 'It can be seen again.' );

		$this->as_creator();
		self::assertNotContains( $product, array_column( $this->states(), 'id' ) );

		$this->shop()->purge( $this->creator, $product );

		self::assertSame( 'purged', $this->products->product( $product )['status'] ?? null );
		self::assertSame( array(), $this->products->deleted_for_creator( $this->creator->id ) );
		self::assertSame( $files, $this->products->version( $version )['files'] ?? null, 'Sold versions stay.' );
		self::assertNotSame( array(), $this->audit( 'designer_product_removed', 'designer_product_purged' ) );

		try {
			$this->shop()->purge( $this->creator, $product );
			self::fail( 'Purged already.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_UNKNOWN, $e->reason() );
		}
	}

	public function test_a_design_that_never_reached_the_shop_is_seen_again_and_then_gone_for_good(): void {
		$product = $this->submitted();
		$files   = $this->products->files_of( $product );

		self::assertNotSame( array(), $files );

		try {
			$this->shop()->purge( $this->creator, $product );
			self::fail( 'Only a deleted design can be purged.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_UNKNOWN, $e->reason() );
		}

		$this->shop()->remove( $this->creator, $product );

		self::assertSame( array(), $this->writer->unpublished );
		self::assertNotNull( $this->products->preview_file( $product ) );

		$this->shop()->purge( $this->creator, $product );

		self::assertNull( $this->products->product( $product ) );

		foreach ( $files as $name ) {
			self::assertNull( $this->files->path( $name ) );
		}
	}

	public function test_a_rejected_design_and_one_on_a_retired_base_can_be_deleted(): void {
		$rejected = $this->submitted();
		$this->review->reject( $this->pending_id( $rejected ), 'Too small.' );
		$live = $this->live_product();

		wp_set_current_user( 1 );
		$this->bases->retire( $this->base );
		$this->drain_retirement();

		$this->shop()->remove( $this->creator, $rejected );
		$this->shop()->remove( $this->creator, $live );

		self::assertEqualsCanonicalizing( array( $rejected, $live ), array_map( 'intval', array_column( $this->products->deleted_for_creator( $this->creator->id ), 'id' ) ) );
	}

	public function test_another_creator_cannot_touch_a_deleted_design(): void {
		$product = $this->submitted();
		$this->shop()->remove( $this->creator, $product );
		$other = $this->service( CreatorService::class )->create( 'Other', CreatorStatus::Active, null );

		try {
			$this->shop()->purge( $other, $product );
			self::fail( 'Not theirs.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_UNKNOWN, $e->reason() );
		}

		self::assertSame( array(), $this->products->deleted_for_creator( $other->id ) );
	}

	public function test_a_design_on_its_way_to_the_shop_cannot_be_deleted(): void {
		$product = $this->submitted();
		$this->review->approve( $this->pending_id( $product ) );

		try {
			$this->shop()->remove( $this->creator, $product );
			self::fail( 'The approval is being carried out.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_APPLYING, $e->reason() );
		}
	}

	public function test_images_without_background_replace_the_shop_images_after_approval_and_can_be_undone(): void {
		// A product approved before ADR-114: the browser's mockups are JPEGs.
		$product = $this->drafts->create( $this->creator, $this->base );
		$this->save( $product, '20' );
		$this->submissions->attach( $this->creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );

		foreach ( array( 'black', 'sand' ) as $color ) {
			$this->submissions->attach( $this->creator, $product, 'mockup:front:' . $color, AlertImagesTest::upload( self::jpeg( 400, 400 ), 'mockup.jpg' ) );
		}

		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		$cutouts       = new DesignerCutouts( $this->products, $this->bases_repository(), $this->files, new DesignerMedia( $this->files ), $this->guard, $this->writer, $this->service( AuditTrail::class ), new DesignerAssetRepository( $this->wpdb ) );
		$live          = $this->products->live( $product ) ?? self::fail( 'Not live.' );
		$version       = (int) $live['id'];
		$wc            = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );
		[ , $content ] = $this->writer->contents[ count( $this->writer->contents ) - 1 ];
		$old           = array(
			'front:black' => $content->color_images['black'],
			'front:sand'  => $content->color_images['sand'],
		);
		$row           = static fn( array $rows ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $row['product'] === $product ) )[0] ?? self::fail( 'Not listed.' );
		$jpegs         = array_column( SubmissionFiles::decode( (string) $live['files'] )['mockups']['front'], 'file' );

		self::assertSame( 'todo', $row( $cutouts->overview() )['state'] );
		self::assertSame( array( 'front:black', 'front:sand' ), array_column( $row( $cutouts->overview() )['slots'], 'key' ) );

		// The administrator's browser gets what to draw, through admin URLs.
		$job = $cutouts->job( $product );
		self::assertSame( array( 'front:black', 'front:sand' ), array_column( $job['slots'], 'key' ) );
		self::assertSame( '#111111', $job['slots'][0]['color'] );
		self::assertStringContainsString( 'action=' . DesignerVersionFiles::ACTION, $job['slots'][0]['print'] ?? '' );
		self::assertSame( array( 'color' ), array_keys( $job['slots'][0]['layers'] ?? array() ), 'The colour mask is the outline.' );
		self::assertSame( 400, $job['slots'][0]['view']['width'] ?? null );

		foreach ( array( array( 'front:green', 400, DesignerException::DESIGN_INVALID ), array( 'front:black', 200, DesignerException::BASE_LAYER_SIZE ) ) as [ $key, $size, $reason ] ) {
			try {
				$cutouts->store( $product, $key, AlertImagesTest::upload( AlertImagesTest::png( $size, $size ), 'cutout.png' ) );
				self::fail( 'Refused: ' . $key . ' ' . $size );
			} catch ( DesignerException $e ) {
				self::assertSame( $reason, $e->reason() );
			}
		}

		foreach ( array_keys( $old ) as $key ) {
			$cutouts->store( $product, $key, AlertImagesTest::upload( self::cutout_photo( true ), 'cutout.png' ) );
		}

		self::assertSame( 'pending', $row( $cutouts->overview() )['state'] );
		self::assertSame( 1, $cutouts->waiting() );
		self::assertSame( array(), $this->writer->swaps, 'Nothing in the shop before the approval.' );
		self::assertNotNull( $cutouts->waiting_file( $product, 'front:black' ) );

		// Approve: the new images take the old ones' places; the version's mockups are the PNGs.
		self::assertSame( 2, $cutouts->approve( $product ) );

		$media = new DesignerMedia( $this->files );
		$new   = array(
			'front:black' => (int) $media->find( $version, 'mockup:front:black' ),
			'front:sand'  => (int) $media->find( $version, 'mockup:front:sand' ),
		);
		self::assertSame(
			array(
				array(
					$wc,
					array(
						$old['front:black'] => $new['front:black'],
						$old['front:sand']  => $new['front:sand'],
					),
				),
			),
			$this->writer->swaps
		);
		self::assertSame( $old['front:black'], $media->find( $version, DesignerCutouts::REPLACED . ':front:black' ), 'The old image stays in the media library.' );
		self::assertSame( '1', get_post_meta( $new['front:black'], DesignerMedia::TRANSPARENT, true ) );
		$mockups = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups']['front'];
		self::assertSame( array( 'image/png', 'image/png' ), array_column( $mockups, 'mime' ) );
		self::assertNull( $this->files->path( $jpegs[0] ), 'The old private file is gone.' );
		self::assertSame( 0, $cutouts->waiting() );
		self::assertSame( 'done', $row( $cutouts->overview() )['state'] );
		self::assertTrue( $row( $cutouts->overview() )['undo'] );
		self::assertSame( array( 'designer_cutouts_approved' ), $this->audit( 'designer_cutouts_approved' ) );

		// Undo: the old images come back, the PNGs wait again.
		self::assertSame( 2, $cutouts->revert( $product ) );
		self::assertSame(
			array(
				$wc,
				array(
					$new['front:black'] => $old['front:black'],
					$new['front:sand']  => $old['front:sand'],
				),
			),
			$this->writer->swaps[1] ?? null
		);
		self::assertSame( $old['front:black'], $media->find( $version, 'mockup:front:black' ) );
		self::assertNull( get_post( $new['front:black'] ), 'The approved image is deleted.' );
		$mockups = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups']['front'];
		self::assertSame( array( 'image/jpeg', 'image/jpeg' ), array_column( $mockups, 'mime' ) );
		self::assertNotNull( $this->files->path( (string) $mockups['black']['file'] ), 'A private copy of the old image again.' );
		self::assertSame( 'pending', $row( $cutouts->overview() )['state'] );
		self::assertFalse( $row( $cutouts->overview() )['undo'] );
		self::assertSame( array( 'designer_cutouts_reverted' ), $this->audit( 'designer_cutouts_reverted' ) );

		try {
			$cutouts->revert( $product );
			self::fail( 'Nothing to undo.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_STALE, $e->reason() );
		}

		// Discard: nothing waits; the images can be made again.
		$waiting = $cutouts->waiting_file( $product, 'front:black' ) ?? self::fail( 'Waiting.' );
		$cutouts->discard( $product );
		self::assertFileDoesNotExist( $waiting['path'] );
		self::assertSame( 'todo', $row( $cutouts->overview() )['state'] );
		self::assertSame( 0, $cutouts->waiting() );
	}

	public function test_a_template_photo_without_background_is_the_outline_by_itself(): void {
		$side    = static fn( string $background ): array => array(
			array(
				'key'       => '',
				'name'      => 'Front',
				'x'         => '100',
				'y'         => '100',
				'width'     => '200',
				'height'    => '200',
				'width_mm'  => '30',
				'height_mm' => '40',
				'dpi'       => '100',
				'remove'    => false,
				'clear'     => array(),
				'uploads'   => array( 'background' => AlertImagesTest::upload( $background, 'photo.png' ) ),
			),
		);
		$fields  = array(
			'name'        => 'Photo tee',
			'description' => '',
			'base_price'  => '149,95',
			'category_id' => '0',
			'colors'      => "Black #111111\nSand #d8c8a8",
			'sizes'       => 'S, M',
		);
		$cutouts = new DesignerCutouts( $this->products, $this->bases_repository(), $this->files, new DesignerMedia( $this->files ), $this->guard, $this->writer, $this->service( AuditTrail::class ), new DesignerAssetRepository( $this->wpdb ) );

		// The template's own photo is a PNG without background: no silhouette, no colour mask needed.
		$clear = $this->bases->save( null, $fields, $side( self::cutout_photo( true ) ) );
		$this->bases->set_active( $clear, true );
		$view = $this->bases_repository()->find( $clear )?->views[0] ?? self::fail( 'No side.' );
		self::assertSame( 'background', $cutouts->outline( $view, 'black' ) );

		// A photo on an opaque ground has no outline.
		$opaque = $this->bases->save( null, array_merge( $fields, array( 'name' => 'Studio tee' ) ), $side( self::cutout_photo( false ) ) );
		$view   = $this->bases_repository()->find( $opaque )?->views[0] ?? self::fail( 'No side.' );
		self::assertNull( $cutouts->outline( $view, 'black' ) );

		// The photo on white: the admin page offers it for a silhouette, which keeps the base product's version.
		self::assertSame( array( 'front' ), array_column( $cutouts->outline_job( $opaque ), 'key' ) );
		$before = $this->bases_repository()->find( $opaque )?->version;

		try {
			$this->bases->set_silhouette( $opaque, 'front', AlertImagesTest::upload( self::cutout_photo( false ), 'silhouette.png' ) );
			self::fail( 'A PNG without transparent pixels is no outline.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::FILE_TYPE, $e->reason() );
		}

		$this->bases->set_silhouette( $opaque, 'front', AlertImagesTest::upload( self::cutout_photo( true ), 'silhouette.png' ) );
		$view = $this->bases_repository()->find( $opaque )?->views[0] ?? self::fail( 'No side.' );
		self::assertSame( 'silhouette', ( new DesignerCutouts( $this->products, $this->bases_repository(), $this->files, new DesignerMedia( $this->files ), $this->guard, $this->writer, $this->service( AuditTrail::class ), new DesignerAssetRepository( $this->wpdb ) ) )->outline( $view, 'black' ) );
		self::assertSame( $before, $this->bases_repository()->find( $opaque )?->version, 'No new version.' );
		self::assertSame( array(), $cutouts->outline_job( $opaque ) );

		// A product approved before on the clear photo can be made and shows the photo as its outline.
		$product = $this->drafts->create( $this->creator, $clear );
		$this->save( $product, '20' );
		$this->submissions->attach( $this->creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );

		foreach ( array( 'black', 'sand' ) as $color ) {
			$this->submissions->attach( $this->creator, $product, 'mockup:front:' . $color, AlertImagesTest::upload( self::jpeg( 400, 400 ), 'mockup.jpg' ) );
		}

		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		$job = $cutouts->job( $product );
		self::assertSame( array( 'front:black', 'front:sand' ), array_column( $job['slots'], 'key' ) );
		self::assertSame( array( 'background' ), array_keys( $job['slots'][0]['layers'] ?? array() ) );
	}

	public function test_a_provider_s_photos_get_their_background_removed_from_the_photo(): void {
		// A product whose images are a provider's photos (e.g. Printful's): a studio photo in black, a lifestyle photo in sand.
		$product = $this->drafts->create( $this->creator, $this->base );
		$this->save( $product, '20' );
		$this->submissions->attach( $this->creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );
		$this->submissions->attach( $this->creator, $product, 'mockup:front:black', AlertImagesTest::upload( self::provider_photo( true ), 'mockup.jpg' ) );
		$this->submissions->attach( $this->creator, $product, 'mockup:front:sand', AlertImagesTest::upload( self::provider_photo( false ), 'mockup.jpg' ) );

		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		$version = (int) ( $this->products->live( $product )['id'] ?? 0 );
		$this->products->set_mockup_state( $version, 'ready' );

		$cutouts = new DesignerCutouts( $this->products, $this->bases_repository(), $this->files, new DesignerMedia( $this->files ), $this->guard, $this->writer, $this->service( AuditTrail::class ), new DesignerAssetRepository( $this->wpdb ) );
		$job     = $cutouts->job( $product );

		self::assertSame( array( 'front:black' ), array_column( $job['slots'], 'key' ), 'Only the studio photo: the lifestyle photo stays (the owner\'s test 2026-11-16).' );
		self::assertStringContainsString( 'action=' . DesignerVersionFiles::ACTION, $job['slots'][0]['photo'] ?? '', 'The browser cuts out the photo itself.' );
		self::assertArrayNotHasKey( 'layers', $job['slots'][0], 'Nothing is drawn again.' );

		$row = array_values( array_filter( $cutouts->overview(), static fn( array $row ): bool => $row['product'] === $product ) )[0] ?? self::fail( 'Not listed.' );
		self::assertSame( 'todo', $row['state'], 'A provider\'s photos can be made without background.' );

		try {
			$cutouts->store( $product, 'front:sand', AlertImagesTest::upload( self::cutout_photo( true ), 'cutout.png' ) );
			self::fail( 'A lifestyle photo is not offered.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_INVALID, $e->reason() );
		}

		$cutouts->store( $product, 'front:black', AlertImagesTest::upload( self::cutout_photo( true ), 'cutout.png' ) );
		self::assertSame( 1, $cutouts->approve( $product ) );

		$mockups = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups']['front'];
		self::assertSame( array( 'image/png', 'image/jpeg' ), array( $mockups['black']['mime'] ?? null, $mockups['sand']['mime'] ?? null ) );
		self::assertSame( array(), $cutouts->job( $product )['slots'], 'Nothing left: the photos are without background now.' );
	}

	public function test_a_psd_scene_image_has_the_scene_s_own_size(): void {
		// A mug: template layers of 400 × 400, its PSD scene 600 × 400 (the owner's test 2026-11-15).
		$scene = (string) wp_json_encode(
			array(
				'width'  => 600,
				'height' => 400,
				'steps'  => array(
					array(
						'type'   => 'design',
						'end'    => 'start',
						'width'  => 10,
						'height' => 10,
						'quad'   => array( 0, 0, 10, 0, 10, 10, 0, 10 ),
						'mesh'   => array_fill( 0, 32, 0.5 ),
						'mask'   => null,
					),
				),
			)
		);
		$mug   = $this->bases->save(
			null,
			array(
				'name'        => 'Mug',
				'description' => '',
				'base_price'  => '99,95',
				'category_id' => '0',
				'colors'      => "Black #111111\nSand #d8c8a8",
				'sizes'       => 'S, M',
			),
			array(
				array(
					'key'       => '',
					'name'      => 'Front',
					'x'         => '100',
					'y'         => '100',
					'width'     => '200',
					'height'    => '200',
					'width_mm'  => '30',
					'height_mm' => '40',
					'dpi'       => '100',
					'remove'    => false,
					'clear'     => array(),
					'scene'     => $scene,
					'uploads'   => array(
						'background' => AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'photo.png' ),
						'scene'      => AlertImagesTest::upload( AlertImagesTest::png( 64, 64 ), 'scene.png' ),
					),
				),
			)
		);
		$this->bases->set_active( $mug, true );

		$product = $this->drafts->create( $this->creator, $mug );
		$this->save( $product, '20' );
		$this->submissions->attach( $this->creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );

		foreach ( array( 'black', 'sand' ) as $color ) {
			$this->submissions->attach( $this->creator, $product, 'mockup:front:' . $color, AlertImagesTest::upload( self::jpeg( 600, 400 ), 'mockup.jpg' ) );
		}

		$this->submissions->submit( $this->creator, $product );
		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		$cutouts = new DesignerCutouts( $this->products, $this->bases_repository(), $this->files, new DesignerMedia( $this->files ), $this->guard, $this->writer, $this->service( AuditTrail::class ), new DesignerAssetRepository( $this->wpdb ) );

		self::assertSame( array( 'scene' ), array_keys( $cutouts->job( $product )['slots'][0]['layers'] ?? array() ), 'The browser draws the scene.' );

		try {
			$cutouts->store( $product, 'front:black', AlertImagesTest::upload( self::cutout_photo( true ), 'cutout.png' ) );
			self::fail( 'The template layers\' size is not the scene\'s.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::BASE_LAYER_SIZE, $e->reason() );
		}

		$cutouts->store( $product, 'front:black', AlertImagesTest::upload( self::cutout_photo( true, 600 ), 'cutout.png' ) );
		self::assertNotNull( $cutouts->waiting_file( $product, 'front:black' ), 'The scene\'s own size is kept.' );
	}

	/**
	 * A 400 × 400 product photo as PNG: a product on a transparent or a grey ground.
	 *
	 * @param bool $clear Whether the ground is transparent.
	 * @param int  $width Width (the height is 400).
	 */
	private static function cutout_photo( bool $clear, int $width = 400 ): string {
		$image = imagecreatetruecolor( max( 1, $width ), 400 );

		self::assertNotFalse( $image );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, (int) imagecolorallocatealpha( $image, 190, 190, 195, $clear ? 127 : 0 ) );
		imagefilledrectangle( $image, 100, 80, 300, 360, (int) imagecolorallocatealpha( $image, 235, 235, 235, 0 ) );
		ob_start();
		imagepng( $image );

		return (string) ob_get_clean();
	}

	/**
	 * A provider's 400 × 400 photo: a studio photo (a dark shirt on light
	 * grey) or a lifestyle photo (the shirt in a dark room).
	 *
	 * @param bool $studio Whether it is a studio photo.
	 */
	private static function provider_photo( bool $studio ): string {
		$image = imagecreatetruecolor( 400, 400 );

		self::assertNotFalse( $image );
		imagefill( $image, 0, 0, (int) ( $studio ? imagecolorallocate( $image, 244, 244, 244 ) : imagecolorallocate( $image, 20, 40, 45 ) ) );
		imagefilledrectangle( $image, 120, 80, 280, 360, (int) imagecolorallocate( $image, 15, 15, 15 ) );
		ob_start();
		imagejpeg( $image );

		return (string) ob_get_clean();
	}

	/**
	 * A JPEG.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 */
	private static function jpeg( int $width, int $height ): string {
		$image = imagecreatetruecolor( max( 1, $width ), max( 1, $height ) );

		self::assertNotFalse( $image );
		ob_start();
		imagejpeg( $image );

		return (string) ob_get_clean();
	}

	/**
	 * The base products.
	 */
	/**
	 * The administrator's side of the creator's products (ADR-124).
	 */
	private function admin(): DesignerAdminProducts {
		return new DesignerAdminProducts( $this->products, new BaseProductRepository( $this->wpdb ), $this->drafts, $this->guard, $this->writer, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->files );
	}

	private function bases_repository(): BaseProductRepository {
		return new BaseProductRepository( $this->wpdb );
	}

	/**
	 * The creator with the designer switched on.
	 */
	private function as_creator(): void {
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true ) ) );
		wp_set_current_user( (int) $this->creator->user_id );
	}

	/**
	 * A product approved and in the shop.
	 */
	private function live_product(): int {
		$product = $this->submitted();

		$this->review->approve( $this->pending_id( $product ) );
		$this->drain();

		return $product;
	}

	/**
	 * The creator's decisions.
	 */
	private function shop(): DesignerShop {
		return new DesignerShop( $this->products, $this->drafts, $this->guard, $this->writer, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->files, new BaseProductRepository( $this->wpdb ) );
	}

	/**
	 * The creator's states from `GET /me/designer/products`.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function states(): array {
		$response = $this->controller()->products();
		self::assertInstanceOf( WP_REST_Response::class, $response );
		self::assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		self::assertIsArray( $data );

		return array_values( $data );
	}

	/**
	 * The creator's designer API.
	 */
	private function controller(): MeDesignerController {
		$assets = new DesignerAssetRepository( $this->wpdb );
		$bases  = new BaseProductRepository( $this->wpdb );

		return new MeDesignerController(
			$this->service( CreatorContext::class ),
			$bases,
			$this->products,
			$this->drafts,
			$this->submissions,
			$assets,
			$this->files,
			new CreatorUploads( $assets, $this->files ),
			new AlertFonts( $this->service( AuditTrail::class ), $this->service( Transaction::class ) ),
			$this->service( Logger::class ),
			$this->shop()
		);
	}

	/**
	 * Runs the queued retirement jobs.
	 */
	private function drain_retirement(): void {
		$this->queue->drain(
			function ( string $hook, array $args ): void {
				if ( DesignerRetirement::HOOK === $hook ) {
					$this->retirement->run( $args[0] ?? 0 );
				}
			}
		);
	}

	/**
	 * The base product's version.
	 */
	private function bases_version(): int {
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT version FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), $this->base ) );
	}

	/**
	 * The base product's fields with a price.
	 *
	 * @param string $price Base price.
	 * @return array<string, string>
	 */
	private function base_fields( string $price ): array {
		return array(
			'name'        => 'Organic tee',
			'description' => '',
			'base_price'  => $price,
			'category_id' => '0',
			'colors'      => "Black #111111\nSand #d8c8a8",
			'sizes'       => 'S, M',
		);
	}

	/**
	 * The base product as stored.
	 */
	private function bases_row(): BaseProduct {
		return ( new BaseProductRepository( $this->wpdb ) )->find( $this->base ) ?? self::fail( 'No base product.' );
	}

	/**
	 * A post that stands for a variation of a size.
	 *
	 * @param string $size Size.
	 */
	private static function post_with_size( string $size ): int {
		$post = wp_insert_post(
			array(
				'post_title'  => 'Variation',
				'post_status' => 'draft',
			)
		);

		update_post_meta( $post, DesignerPrices::SIZE_META, $size );

		return $post;
	}

	/**
	 * The fees: status, amount and order.
	 *
	 * @return list<list<mixed>>
	 */
	private function fee_rows(): array {
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT status, amount, order_id FROM %i ORDER BY id', Tables::name( $this->wpdb, Tables::DESIGNER_FEES ) ), ARRAY_N );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Gives the base product a side for S and a new one for M.
	 */
	private function two_sized_sides(): void {
		$views             = $this->base_views();
		$views[0]['sizes'] = array( 'S' );
		$views[1]          = array_merge(
			$views[0],
			array(
				'key'     => '',
				'name'    => 'Large',
				'uploads' => array( 'color' => AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'color.png' ) ),
				'sizes'   => array( 'M' ),
			)
		);

		$this->bases->save( $this->base, array_merge( $this->base_fields( '149,95' ), array( 'extra_side_price' => '50' ) ), $views );
	}

	/**
	 * A small rectangle of a design.
	 *
	 * @return array<string, mixed>
	 */
	private static function rectangle(): array {
		return array(
			'type'        => 'rect',
			'id'          => 'r1',
			'x'           => 50,
			'y'           => 50,
			'width'       => 40,
			'height'      => 40,
			'angle'       => 0,
			'scaleX'      => 1,
			'scaleY'      => 1,
			'opacity'     => 1,
			'fill'        => '#00ff00',
			'strokeWidth' => 0,
			'radius'      => 0,
		);
	}

	/**
	 * The print file links of an order line of a size.
	 *
	 * @param int    $version Version.
	 * @param string $size    Size of the line's variation.
	 * @param string $color   Colour of the line's variation; '' for none.
	 * @return list<string>
	 */
	private function order_links( int $version, string $size, string $color = '' ): array {
		$files     = new DesignerOrderFiles( $this->products, $this->guard, new RecordingLogger(), $this->bases_repository() );
		$variation = self::post_with_size( $size );

		if ( '' !== $color ) {
			update_post_meta( $variation, DesignerPrices::COLOR_META, $color );
		}

		$line = new class( $version, $variation ) {
			/**
			 * Constructor.
			 *
			 * @param int $version   Version.
			 * @param int $variation Variation.
			 */
			public function __construct( private int $version, private int $variation ) {
			}

			/**
			 * Reads meta.
			 *
			 * @param string $key    Key.
			 * @param bool   $single Single.
			 */
			public function get_meta( string $key, bool $single = true ): mixed {
				return DesignerOrderFiles::ITEM_META === $key ? $this->version : '';
			}

			/**
			 * The variation.
			 */
			public function get_variation_id(): int {
				return $this->variation;
			}
		};

		ob_start();
		$files->render_item( 1, $line );
		$html = (string) ob_get_clean();

		preg_match_all( '/>(?:front|large|back)(?: – [A-Za-z, ]+)?</u', $html, $links );

		return $links[0];
	}

	/**
	 * The base product's side as stored (no new upload).
	 *
	 * @return list<array<string, mixed>>
	 */
	private function base_views(): array {
		return array(
			array(
				'key'       => 'front',
				'name'      => 'Front',
				'x'         => '100',
				'y'         => '100',
				'width'     => '200',
				'height'    => '200',
				'width_mm'  => '30',
				'height_mm' => '40',
				'dpi'       => '100',
				'remove'    => false,
				'clear'     => array(),
				'uploads'   => array(),
			),
		);
	}

	/**
	 * A designer product with a submitted draft (a rectangle on the front,
	 * black and sand, 20 % profit).
	 */
	private function submitted(): int {
		$product = $this->drafts->create( $this->creator, $this->base );
		$this->save( $product, '20' );
		$this->send_files( $product );
		$this->submissions->submit( $this->creator, $product );

		return $product;
	}

	/**
	 * Saves the draft.
	 *
	 * @phpstan-param list<string> $sides
	 * @phpstan-param list<string> $colors
	 *
	 * @param int         $product Designer product.
	 * @param string      $profit  Percent.
	 * @param string[]    $sides   Sides with a rectangle.
	 * @param string[]    $colors  Colours, in the creator's order.
	 * @param string|null $primary The image the creator chose, or null.
	 */
	private function save( int $product, string $profit, array $sides = array( 'front' ), array $colors = array( 'black', 'sand' ), ?string $primary = null ): void {
		$rectangle = array(
			'type'        => 'rect',
			'id'          => 'r1',
			'x'           => 50,
			'y'           => 50,
			'width'       => 40,
			'height'      => 40,
			'angle'       => 0,
			'scaleX'      => 1,
			'scaleY'      => 1,
			'opacity'     => 1,
			'fill'        => '#00ff00',
			'strokeWidth' => 0,
			'radius'      => 0,
		);

		$this->drafts->save(
			$this->creator,
			$product,
			array(
				'title'         => $this->postfixes[ $product ] ??= 'Stream tee' . ( array() === $this->postfixes ? '' : ' ' . count( $this->postfixes ) ),
				'colors'        => $colors,
				'sizes'         => array( 'S', 'M' ),
				'profit_kind'   => 'percent',
				'profit_value'  => $profit,
				'design'        => array(
					'version' => 1,
					'sides'   => array_fill_keys( $sides, array( $rectangle ) ),
				),
				'primary_image' => $primary,
			),
			new DesignValidator( static fn(): bool => false, array() )
		);
	}

	/**
	 * Sends the files of the draft.
	 *
	 * @phpstan-param list<string> $sides
	 *
	 * @param int      $product Designer product.
	 * @param string[] $sides   Used sides.
	 */
	private function send_files( int $product, array $sides = array( 'front' ) ): void {
		foreach ( $sides as $side ) {
			$this->submissions->attach( $this->creator, $product, 'print:' . $side, AlertImagesTest::upload( AlertImagesTest::png( 118, 157 ), 'print.png' ) );

			foreach ( array( 'black', 'sand' ) as $color ) {
				$this->submissions->attach( $this->creator, $product, 'mockup:' . $side . ':' . $color, AlertImagesTest::upload( AlertImagesTest::png( 400, 400 ), 'mockup.png' ) );
			}
		}
	}

	/**
	 * The pending version of a product.
	 *
	 * @param int $product Designer product.
	 */
	private function pending_id( int $product ): int {
		return (int) ( $this->products->pending( $product )['id'] ?? self::fail( 'Nothing pending.' ) );
	}

	/**
	 * Runs the queued jobs.
	 */
	private function drain(): void {
		$this->queue->drain(
			function ( string $hook, array $args ): void {
				$this->apply->run( $args[0] ?? 0 );
			}
		);
	}

	/**
	 * Runs a version's job once more.
	 *
	 * @param int $version Version.
	 */
	private function drain_again( int $version ): void {
		$this->apply->run( $version );
	}

	/**
	 * Status, apply state and price of a version.
	 *
	 * @param int $version Version.
	 * @return list<string>
	 */
	private function state( int $version ): array {
		$row = $this->products->version( $version ) ?? self::fail( 'Unknown version.' );

		return array( (string) $row['status'], (string) $row['apply_state'], (string) $row['quoted_price'] );
	}

	/**
	 * Step and reason of a failed apply.
	 *
	 * @param int $version Version.
	 * @return list<string>
	 */
	private function failure( int $version ): array {
		$row = $this->products->version( $version ) ?? self::fail( 'Unknown version.' );

		return array( (string) $row['apply_step'], (string) $row['apply_error'] );
	}

	/**
	 * The notification types fired among some.
	 *
	 * @param string ...$types Types.
	 * @return list<string>
	 */
	private function types( string ...$types ): array {
		return array_values( array_filter( array_column( $this->notified, 0 ), static fn( string $type ): bool => in_array( $type, $types, true ) ) );
	}

	/**
	 * The audit actions among some, in order.
	 *
	 * @param string ...$actions Actions.
	 * @return list<string>
	 */
	private function audit( string ...$actions ): array {
		return array_values( array_filter( array_map( 'strval', $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT action FROM %i ORDER BY id', $this->table( Tables::AUDIT_LOG ) ) ) ), static fn( string $action ): bool => in_array( $action, $actions, true ) ) );
	}

	/**
	 * Imported mockups.
	 */
	private function media_count(): int {
		return count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => DesignerMedia::META ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test check.
	}
}
