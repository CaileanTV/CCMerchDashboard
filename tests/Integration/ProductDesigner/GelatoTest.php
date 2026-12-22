<?php
/**
 * Gelato as catalog and mockups from templates, with a fake HTTP (step 30.13).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\ProtectedProductMeta;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\ProductDesigner\Admin\BaseProductsPage;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerStitchedPage;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerStitchedPhotoActions;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerApply;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerCloseUpCleanup;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerCutouts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerReview;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedPhotos;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedRefresh;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariantSync;
use MerchBoard\Modules\ProductDesigner\Designs\DesignValidator;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogImport;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoAccount;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoApi;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoBleed;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoException;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoMockups;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoStitchedPreviews;
use MerchBoard\Modules\ProductDesigner\Providers\ProviderTaskRepository;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\WooCommerce\CreatorCategoryRepository;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use MerchBoard\Tests\Integration\Support\ProductPosts;
use MerchBoard\Tests\Integration\Support\RecordingDesignerWriter;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use MerchBoard\Tests\Unit\Support\Photo;
use MerchBoard\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Error;

/**
 * Only the approved endpoints are called, with the encrypted key as
 * X-API-KEY, 15 s and no redirects; a template becomes a base product
 * draft; a submitted design becomes a product from the template in the
 * store with the signed print file URLs, and Gelato's images replace the
 * browser's mockups. Nothing is called while Gelato is off.
 */
#[CoversClass( GelatoAccount::class )]
#[CoversClass( GelatoApi::class )]
#[CoversClass( GelatoCatalog::class )]
#[CoversClass( CatalogImport::class )]
#[CoversClass( GelatoMockups::class )]
#[CoversClass( GelatoBleed::class )]
#[CoversClass( GelatoStitchedPreviews::class )]
#[CoversClass( DesignerStitchedRefresh::class )]
#[CoversClass( DesignerStitchedPage::class )]
final class GelatoTest extends IntegrationTestCase {

	private const KEY = 'gelato-test-key-1234567890:abcdef';

	private const STORE = '0f8e2c1a-1b2c-4d3e-8f90-123456789abc';

	private const API = 'https://ecommerce.gelatoapis.com/v1';

	private const ASSETS = 'https://shop.example/wp-content/plugins/merchboard/assets/designer/';

	private const STORE_API = self::API . '/stores/' . self::STORE;

	/**
	 * Calls made: [method, url, args].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $calls = array();

	/**
	 * Answers by URL (a callable for changing answers).
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = array();

	/**
	 * Notifications fired: [type, data].
	 *
	 * @var list<array{0: string, 1: mixed}>
	 */
	private array $notified = array();

	/**
	 * The notification listener.
	 *
	 * @var callable
	 */
	private $listener;

	private GelatoAccount $account;

	private GelatoApi $api;

	private DesignerFiles $files;

	private BaseProductRepository $bases;

	private DesignerProductRepository $products;

	private FakeJobQueue $queue;

	/**
	 * The shop's products of live() (ADR-128 tests).
	 *
	 * @var ProductPosts|null
	 */
	private ?ProductPosts $posts = null;

	/**
	 * The legacy guard of live().
	 *
	 * @var DesignerProductGuard|null
	 */
	private ?DesignerProductGuard $guard = null;

	/**
	 * The recording shop writer of live().
	 *
	 * @var RecordingDesignerWriter|null
	 */
	private ?RecordingDesignerWriter $writer = null;

	/**
	 * The apply job of live().
	 *
	 * @var DesignerApply|null
	 */
	private ?DesignerApply $apply = null;

	/**
	 * The filter that makes REST URLs https in live().
	 *
	 * @var callable|null
	 */
	private $https = null;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true, Settings::GELATO_ENABLED => true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->account  = new GelatoAccount( $this->service( AuditTrail::class ), $this->service( Transaction::class ) );
		$this->api      = new GelatoApi(
			$this->account,
			function ( string $method, string $url, array $args ): array|WP_Error {
				$this->calls[] = array( $method, $url, $args );
				$answer        = $this->answers[ $url ] ?? null;
				$answer        = is_callable( $answer ) ? $answer( $args ) : $answer;

				return is_array( $answer ) ? $answer : new WP_Error( 'http_request_failed', 'No route.' );
			}
		);
		$this->files    = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test files.
		$this->bases    = new BaseProductRepository( $this->wpdb );
		$this->products = new DesignerProductRepository( $this->wpdb );
		$this->queue    = new FakeJobQueue();
		$this->listener = function ( mixed $type, mixed $creator = null, mixed $data = null ): void {
			$this->notified[] = array( (string) $type, $data );
		};
		add_action( 'merchboard_notify', $this->listener, 1, 3 );
		$this->gelato_answers();
	}

	protected function tearDown(): void {
		remove_action( 'merchboard_notify', $this->listener, 1 );
		delete_option( GelatoAccount::KEY_OPTION );
		delete_option( GelatoAccount::STORE_OPTION );
		delete_option( GelatoStitchedPreviews::DRAFTS_OPTION );

		if ( null !== $this->https ) {
			remove_filter( 'rest_url', $this->https );
		}

		if ( null !== $this->posts ) {
			foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => DesignerMedia::META ) ) as $attachment ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test cleanup.
				wp_delete_attachment( (int) $attachment, true );
			}

			$this->posts->remove_all();
		}

		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false, Settings::GELATO_ENABLED => false, Settings::GELATO_STITCHED => true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		DesignerFiles::remove_all();
		parent::tearDown();
	}

	public function test_the_key_is_encrypted_and_never_audited_and_the_store_is_a_uuid(): void {
		foreach ( array( array( 'short', '' ), array( 'with spaces in it but long enough', '' ), array( '', 'not-a-store' ) ) as [ $key, $store ] ) {
			try {
				$this->account->set( $key, $store );
				self::fail( 'Invalid key or store.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::GELATO_ACCOUNT, $e->reason() );
			}
		}

		self::assertTrue( $this->account->set( '  ' . self::KEY . ' ', strtoupper( self::STORE ) ) );
		self::assertFalse( $this->account->set( '', self::STORE ), 'Nothing new.' );

		self::assertSame( array( self::KEY, self::STORE, true ), array( $this->account->key(), $this->account->store(), $this->account->configured() ) );
		self::assertStringNotContainsString( self::KEY, (string) get_option( GelatoAccount::KEY_OPTION ) );
		self::assertContains( $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $this->wpdb->options, GelatoAccount::KEY_OPTION ) ), array( 'no', 'off' ) );
		self::assertStringNotContainsString( self::KEY, (string) wp_json_encode( $this->rows( Tables::AUDIT_LOG ) ) );

		$this->account->clear();
		self::assertSame( array( null, self::STORE ), array( $this->account->key(), $this->account->store() ), 'The store id stays.' );
		self::assertFalse( $this->api->available() );
	}

	public function test_only_approved_calls_with_the_key_no_redirects_and_respect_for_429(): void {
		try {
			$this->api->template( 'tpl-1' );
			self::fail( 'No key: no call.' );
		} catch ( GelatoException $e ) {
			self::assertSame( GelatoException::NOT_CONFIGURED, $e->reason() );
		}

		self::assertSame( array(), $this->calls );
		$this->account->set( self::KEY, self::STORE );

		self::assertSame( 'Classic tee', $this->api->template( 'tpl-1' )['title'] ?? null );
		[ $method, $url, $args ] = $this->call( 'GET', self::API . '/templates/tpl-1' ) ?? self::fail( 'No call.' );
		self::assertSame( array( 'GET', 15, 0, self::KEY ), array( $method, $args['timeout'] ?? null, $args['redirection'] ?? null, $args['headers']['X-API-KEY'] ?? null ) );
		self::assertSame( self::API . '/templates/tpl-1', $url );

		$this->answers[ self::API . '/templates/tpl-2' ] = self::answer( 429, array(), array( 'retry-after' => '30' ) );
		$this->answers[ self::API . '/templates/tpl-3' ] = self::answer( 403, array() );

		foreach ( array(
			'tpl-2'   => array( GelatoException::RATE_LIMITED, 30 ),
			'tpl-3'   => array( GelatoException::UNAUTHORIZED, 0 ),
			'tpl-4'   => array( GelatoException::FAILED, 0 ),
			'../tpl1' => array( GelatoException::INVALID, 0 ),
		) as $id => [ $reason, $wait ] ) {
			try {
				$this->api->template( $id );
				self::fail( 'Refused: ' . $id );
			} catch ( GelatoException $e ) {
				self::assertSame( array( $reason, $wait ), array( $e->reason(), $e->retry_after ) );
			}
		}

		try {
			$this->api->download( 'http://cdn.example/t.png' );
			self::fail( 'Only https.' );
		} catch ( GelatoException $e ) {
			self::assertSame( GelatoException::INVALID, $e->reason() );
		}

		Settings::save( array_merge( Settings::all(), array( Settings::GELATO_ENABLED => false ) ) );
		$before = count( $this->calls );

		try {
			$this->api->product( 'gp-1' );
			self::fail( 'Switched off.' );
		} catch ( GelatoException $e ) {
			self::assertSame( GelatoException::NOT_CONFIGURED, $e->reason() );
		}

		self::assertCount( $before, $this->calls );
	}

	public function test_a_template_offers_the_catalog_s_colours_and_sizes(): void {
		$this->account->set( self::KEY, self::STORE );
		$gelato = new GelatoCatalog( $this->api );

		$choice = $gelato->choice( 'tpl-1' );
		self::assertSame( array( 'Black', 'White' ), array_column( $choice['colors'], 'name' ), 'From the catalog\'s productUid, not the template\'s own option names.' );
		self::assertSame( array( 'S', 'M' ), $choice['sizes'] );
		self::assertSame( array( array( 'ImageFront', 'Front', 30, 40, 300 ), array( 'ImageBack', 'Back', 30, 40, 300 ) ), array_map( static fn( array $side ): array => array( $side['placement'], $side['name'], $side['width_mm'], $side['height_mm'], $side['dpi'] ), $choice['sides'] ) );
		self::assertSame(
			array(
				'S' => 'tv-b-s',
				'M' => 'tv-b-m',
			),
			$choice['variants']['Black']
		);
	}

	public function test_a_template_whose_print_areas_share_an_image_name_is_refused_with_the_names(): void {
		$this->account->set( self::KEY, self::STORE );
		$template = (array) json_decode( (string) ( $this->answers[ self::API . '/templates/tpl-1' ]['body'] ?? '' ), true );

		// As the 5-panel cap of 2026-12-07: Gelato finds a placeholder by its name, so one file would fill both.
		foreach ( $template['variants'] as $index => $variant ) {
			$template['variants'][ $index ]['imagePlaceholders'][1]['name'] = 'ImageFront';
		}

		$this->answers[ self::API . '/templates/tpl-1' ] = self::answer( 200, $template );

		try {
			( new GelatoCatalog( $this->api ) )->choice( 'tpl-1' );
			self::fail( 'Two print areas with one name.' );
		} catch ( GelatoException $e ) {
			self::assertSame( array( GelatoException::SAME_NAMES, 'ImageFront → front, back' ), array( $e->reason(), $e->detail ) );
		}

		// Review 2.13.0: a number as the name is compared as text too.
		foreach ( $template['variants'] as $index => $variant ) {
			$template['variants'][ $index ]['imagePlaceholders'][0]['name'] = '1';
			$template['variants'][ $index ]['imagePlaceholders'][1]['name'] = '1';
		}

		$this->answers[ self::API . '/templates/tpl-1' ] = self::answer( 200, $template );

		try {
			( new GelatoCatalog( $this->api ) )->choice( 'tpl-1' );
			self::fail( 'Two print areas named 1.' );
		} catch ( GelatoException $e ) {
			self::assertSame( array( GelatoException::SAME_NAMES, '1 → front, back' ), array( $e->reason(), $e->detail ) );
		}

		// A placeholder without a size is no print area, so its name does not count.
		foreach ( $template['variants'] as $index => $variant ) {
			$template['variants'][ $index ]['imagePlaceholders'][0]['name']  = 'ImageFront';
			$template['variants'][ $index ]['imagePlaceholders'][1]['name']  = 'ImageFront';
			$template['variants'][ $index ]['imagePlaceholders'][1]['width'] = 0;
		}

		$this->answers[ self::API . '/templates/tpl-1' ] = self::answer( 200, $template );

		self::assertSame( array( 'ImageFront' ), array_column( ( new GelatoCatalog( $this->api ) )->choice( 'tpl-1' )['sides'], 'placement' ) );
	}

	public function test_a_template_s_product_is_imported_with_a_product_per_colour_and_measured_colours(): void {
		$this->account->set( self::KEY, self::STORE );
		$id   = $this->import();
		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( array( BaseProduct::DRAFT, 'gelato', 'Classic tee', 1499500 ), array( $base->status, $base->source, $base->name, $base->base_units ) );
		self::assertSame( array( array( 'black', 'Black', '#232323' ), array( 'white', 'White', '#fafafa' ) ), array_map( static fn( array $color ): array => array( $color['key'], $color['name'], $color['hex'] ), $base->colors ), 'Gelato names no colour codes: they are measured on the blank photos.' );
		self::assertSame( array( 'S', 'M' ), $base->sizes );
		self::assertSame( array( 'front' ), array_map( static fn( $view ): string => $view->key, $base->views ), 'The one preview shows the front.' );
		self::assertSame( array( 'Back' ), $this->bases->import( $id )['data']['skipped'] ?? null );

		$view = $base->views[0];
		self::assertSame( array( 200, 200, 30, 40, 300 ), array( $view->width, $view->height, $view->width_mm, $view->height_mm, $view->dpi ) );
		self::assertSame( array( 'background', 'background:white' ), array_keys( $view->layers ) );

		foreach ( array( 70, 50, 60, 80 ) as $field => $expected ) {
			self::assertEqualsWithDelta( $expected, array_values( $view->area )[ $field ], 2, 'Where the marker showed.' );
		}

		self::assertSame(
			array(
				'source'                   => 'gelato',
				'ref'                      => 'tpl-1',
				'placements'               => array( 'front' => 'ImageFront' ),
				'variants'                 => array(
					'black' => array(
						'S' => 'tv-b-s',
						'M' => 'tv-b-m',
					),
					'white' => array(
						'S' => 'tv-w-s',
						'M' => 'tv-w-m',
					),
				),
				'slots'                    => array( 'front' => '0' ),
				'flat'                     => false,
				'photos'                   => array(),
				'stitches'                 => array(),
				'techniques'               => array(),
				'options'                  => array(),
				'axes'                     => array(
					'color' => 'Colour',
					'size'  => 'Size',
				),
				'uids'                     => array(
					'black' => array(
						'S' => 'apparel_product_gca_t-shirt_gsc_crewneck_gcu_unisex_gqa_classic_gsi_s_gco_black',
						'M' => 'apparel_product_gca_t-shirt_gsc_crewneck_gcu_unisex_gqa_classic_gsi_m_gco_black',
					),
					'white' => array(
						'S' => 'apparel_product_gca_t-shirt_gsc_crewneck_gcu_unisex_gqa_classic_gsi_s_gco_white',
						'M' => 'apparel_product_gca_t-shirt_gsc_crewneck_gcu_unisex_gqa_classic_gsi_m_gco_white',
					),
				),
				'scenes'                   => array(),
				'share_formats'            => true,
				// One thumbnail of the one image each render gives (ADR-119).
				'gelato_thumbs'            => array_slice( $this->bases->provider( $id )['gelato_thumbs'] ?? array(), 0, 1, true ),
				'gelato_photos'            => null,
				'printify_thumbs'          => array(),
				'printify_photos'          => null,
				'printify_drawings'        => array(),
				'printify_models'          => false,
				'printify_main'            => array(),
				'printify_cameras'         => array(),
				'printify_templates'       => array(),
				'printify_template_misses' => array(
					'files' => array(),
					'sizes' => array(),
				),
				'model_shapes'             => array(),
				'model_shape_notes'        => array(),
				'merged_sides'             => array(),
				'model_wrap'               => null,
				'podbase'                  => null,
				'podbase_gone'             => array(),
				'model_scenes'             => array(),
				'prodigi_scenes'           => null,
				'prodigi_masks'            => array(),
				'prodigi_available'        => null,
				'prodigi_refused'          => array(),
				'prodigi_removed'          => array(),
				'prodigi_warnings'         => array(),
				'sku_regions'              => array(),
				'prodigi_regions'          => array(),
				'prodigi_region_mode'      => '',
				'prodigi_sku_on'           => array(),
				'prodigi_sku_off'          => array(),
				'prodigi_hung'             => array(),
				'prodigi_sheet'            => 'white',
				'prodigi_areas'            => array(),
				'prodigi_fulfillment'      => null,
			),
			$this->bases->provider( $id )
		);

		$creates = array_map( static fn( array $call ): array => (array) json_decode( (string) ( $call[2]['body'] ?? '' ), true ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) ) ) );
		self::assertSame( array( array( 'tv-b-s' ), array( 'tv-b-s' ), array( 'tv-w-s' ) ), array_map( static fn( array $body ): array => array_column( $body['variants'] ?? array(), 'templateVariantId' ), $creates ), 'The marker product first, then a product per colour: a product has one preview.' );
		self::assertSame( array( self::ASSETS . 'marker-1.png', self::ASSETS . 'marker-2.png' ), array_column( $creates[0]['variants'][0]['imagePlaceholders'] ?? array(), 'fileUrl' ) );
		self::assertSame( array( array( 'ImageFront', self::ASSETS . 'blank.png', 'slice' ), array( 'ImageBack', self::ASSETS . 'blank.png', 'slice' ) ), array_map( static fn( array $image ): array => array_values( $image ), $creates[1]['variants'][0]['imagePlaceholders'] ?? array() ) );
		self::assertFalse( $creates[0]['isVisibleInTheOnlineStore'] ?? true );
	}

	public function test_a_poster_template_has_an_orientation_axis_and_format_groups_with_every_size(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->poster_answers();

		$choice = ( new GelatoCatalog( $this->api ) )->choice( 'tpl-poster' );

		self::assertSame( array( 'Vertical', 'Horizontal' ), array_column( $choice['colors'], 'name' ), 'The orientation is the first axis.' );
		self::assertSame(
			array(
				'color' => 'Orientation',
				'size'  => 'Size',
			),
			$choice['axes']
		);
		self::assertCount( 29, $choice['sizes'], 'All 29 sizes, whatever their print size (the owner\'s choice).' );
		self::assertSame( array( '13x18 cm / 5x7″', '15x20 cm / 6x8″', '20x25 cm / 8x10″', '21x29.7 cm / 8x12"', '25x25 cm / 10x10″' ), array_slice( $choice['sizes'], 0, 5 ), 'Smallest print area first; the inch mark stays.' );
		self::assertSame( 'A0 (84.1 x 118.9 cm)', $choice['sizes'][28], 'Runs of spaces become one.' );
		self::assertTrue( $choice['grouped'] );
		self::assertSame( 0, $choice['duplicates'] );
		self::assertSame( 58, array_sum( array_map( 'count', $choice['variants'] ) ) );
		self::assertCount( 22, $choice['sides'], 'Eleven format groups per orientation: the finished size within 1 % (ADR-119).' );

		$first = $choice['sides'][0];
		self::assertSame( array( 'Vertical – format 1', 'g1', array( 'Vertical' ), '1 - sort kasse.png', 138, 188 ), array( $first['name'], $first['group'], $first['colors'], $first['placement'], $first['width_mm'], $first['height_mm'] ), 'Numbered by the smallest size; the print size of the largest.' );
		self::assertSame( array( '13x18 cm / 5x7″' ), $first['sizes'], '13 × 18 has a shape of its own.' );
		self::assertSame( array( '15x20 cm / 6x8″', '30x40 cm / 12x16″', '45x60 cm / 18x24″', '60x80 cm / 24x32″', '75x100 cm / 30x40″' ), $choice['sides'][1]['sizes'], 'Each within 1 % of the finished shape of the largest size.' );

		$a_sizes = array_values( array_filter( $choice['sides'], static fn( array $side ): bool => in_array( 'A3 (29.7 x 42 cm)', $side['sizes'], true ) && array( 'Vertical' ) === $side['colors'] ) )[0] ?? self::fail( 'No A3.' );
		self::assertSame( array( '21x29.7 cm / 8x12"', 'A3 (29.7 x 42 cm)', 'A2 (42 x 59.4 cm)', '50x70 cm / 20x28″', 'A1 (59.4 x 84.1 cm)', 'A0 (84.1 x 118.9 cm)' ), $a_sizes['sizes'], 'The A sizes, 21 × 29.7 and 50 × 70 share one design; 70 × 100 is more than 1 % off.' );
		self::assertSame( array( 849, 1197, 'rp-43' ), array( $a_sizes['width_mm'], $a_sizes['height_mm'], $a_sizes['variant'] ), 'Rendered and printed in A0.' );
		self::assertSame(
			array(
				'width_mm'  => 305.0,
				'height_mm' => 428.0,
			),
			$a_sizes['formats']['A3 (29.7 x 42 cm)']
		);
		self::assertSame( array( array( '25x25 cm / 10x10″', '30x30 cm / 12x12″', '35x35 cm / 14x14″', '40x40 cm / 16x16″', '45x45 cm / 18x18″', '50x50 cm / 20x20″', '70x70 cm / 28x28″' ) ), array_values( array_map( static fn( array $side ): array => $side['sizes'], array_filter( $choice['sides'], static fn( array $side ): bool => 'Vertical' === $side['colors'][0] && $side['width_mm'] === $side['height_mm'] ) ) ), 'One design for the squares.' );
		self::assertSame( 'Front', GelatoCatalog::side_label( '1' ) );
		self::assertSame( 'Side 2', GelatoCatalog::side_label( '2' ) );

		// A variant with the same values as another is counted, not lost without a word.
		$template               = (array) json_decode( (string) $this->answers[ self::API . '/templates/tpl-poster' ]['body'], true );
		$template['variants'][] = array_merge( $template['variants'][0], array( 'id' => 'rp-copy' ) );

		$this->answers[ self::API . '/templates/tpl-poster' ] = self::answer( 200, $template );
		self::assertSame( 1, ( new GelatoCatalog( $this->api ) )->choice( 'tpl-poster' )['duplicates'] );
	}

	public function test_a_poster_is_imported_with_a_side_per_format_group_its_sizes_orientation_and_bleed(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->poster_answers();

		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-poster',
			array(
				'colors'     => array( 'Vertical', 'Horizontal' ),
				'sizes'      => array_column( $this->poster_rows(), 2 ),
				'sides'      => array( '1 - sort kasse.png' ),
				'base_price' => '199',
			)
		);

		$this->drain_import( $catalog, 200 );

		$base = $this->bases->find( $id ) ?? self::fail( 'No base product.' );

		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null, (string) wp_json_encode( $this->bases->import( $id ) ) );
		self::assertSame( array( array( 'vertical', 'Vertical' ), array( 'horizontal', 'Horizontal' ) ), array_map( static fn( array $color ): array => array( $color['key'], $color['name'] ), $base->colors ) );
		self::assertCount( 29, $base->sizes );
		self::assertCount( 22, $base->views );

		$view = array_values( array_filter( $base->views, static fn( $side ): bool => in_array( 'A3 (29.7 x 42 cm)', $side->sizes, true ) && $side->on_color( 'vertical' ) ) )[0] ?? self::fail( 'No A3.' );
		self::assertSame( array( 'vertical-format-4', 'Vertical – format 4', array( 'vertical' ), 849, 1197 ), array( $view->key, $view->name, $view->colors, $view->width_mm, $view->height_mm ) );
		self::assertSame(
			array(
				1000,
				1000,
				array(
					'x'      => 166,
					'y'      => 30,
					'width'  => 667,
					'height' => 940,
				),
			),
			array( $view->width, $view->height, $view->area ),
			'Designed on a flat sheet of the whole print area, as in Gelato\'s editor (ADR-119).'
		);
		self::assertSame( $view->sizes, array_keys( $view->formats ) );
		self::assertSame(
			array(
				'width_mm'  => 218.0,
				'height_mm' => 305.0,
				'bleed'     => array( 4.0, 4.0 ),
			),
			$view->formats['21x29.7 cm / 8x12"'],
			'4 mm bleed from the finished size Gelato names.'
		);
		self::assertSame( array( 'horizontal' ), $base->views[11]->colors, 'The horizontal groups follow the vertical ones.' );
		self::assertTrue( $view->on_color( 'vertical' ) );
		self::assertFalse( $view->on_color( 'horizontal' ) );

		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );
		self::assertSame(
			array(
				'color' => 'Orientation',
				'size'  => 'Size',
			),
			$provider['axes']
		);
		self::assertSame( 'fine_arts_poster_geo_simplified_product_12-0_ver_a3_200-gsm-80lb-enhanced-uncoated', $provider['uids']['vertical']['A3 (29.7 x 42 cm)'] ?? null );
		self::assertSame( 'rp-13', $provider['variants']['vertical']['A3 (29.7 x 42 cm)'] ?? null );

		$creates = array_map( static fn( array $call ): string => (string) ( json_decode( (string) ( $call[2]['body'] ?? '' ), true )['variants'][0]['templateVariantId'] ?? '' ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) ) ) );
		self::assertCount( 44, $creates, 'A marker and a blank product per format group.' );
		self::assertContains( 'rp-43', $creates, 'Each group is rendered with its largest size (A0 vertical).' );
		self::assertCount( 58, array_filter( $this->calls, static fn( array $call ): bool => str_starts_with( $call[1], GelatoApi::PRODUCTS . '/v3/products/' ) ), 'The finished size of every format, once.' );
	}

	public function test_a_poster_import_keeps_where_gelato_shows_each_side_in_a_room(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->poster_answers( true );

		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-poster',
			array(
				'colors'     => array( 'Vertical', 'Horizontal' ),
				'sizes'      => array_column( $this->poster_rows(), 2 ),
				'sides'      => array( '1 - sort kasse.png' ),
				'base_price' => '199',
			)
		);

		$this->drain_import( $catalog, 200 );

		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );

		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null, (string) wp_json_encode( $this->bases->import( $id ) ) );
		self::assertSame( '1', $provider['slots']['vertical-format-4'] ?? null, 'The flat poster is the side\'s own image.' );
		self::assertSame( array( 0 ), $provider['scenes']['vertical-format-4'] ?? null, 'The room is an environment photo of the side (ADR-117).' );
		self::assertCount( 22, $provider['scenes'] );
		self::assertSame( array( '0', '1' ), array_map( 'strval', array_keys( $provider['gelato_thumbs'] ) ), 'A thumbnail of each of Gelato\'s images (ADR-119).' );
		self::assertNull( $provider['gelato_photos'], 'Every image until the administrator chooses.' );
	}

	public function test_an_import_that_cron_runs_without_a_user_stores_the_thumbnails_as_its_administrator(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->poster_answers( true );

		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-poster',
			array(
				'colors'     => array( 'Vertical', 'Horizontal' ),
				'sizes'      => array_column( $this->poster_rows(), 2 ),
				'sides'      => array( '1 - sort kasse.png' ),
				'base_price' => '199',
			)
		);

		// Action Scheduler's cron runner has no user; its async runner carries the administrator's cookies (live, 2026-11-28).
		wp_set_current_user( 0 );
		$this->drain_import( $catalog, 200 );

		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );

		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null, (string) wp_json_encode( $this->bases->import( $id ) ) );
		self::assertSame( array( '0', '1' ), array_map( 'strval', array_keys( $provider['gelato_thumbs'] ) ), 'The thumbnails are stored as the administrator who started the import.' );
		self::assertSame( 0, get_current_user_id(), 'The job is left without a user.' );
	}

	public function test_the_catalog_gets_gelato_s_images_of_the_blank_product_in_every_colour(): void {
		$this->account->set( self::KEY, self::STORE );
		$id     = $this->import();
		$before = count( $this->calls );
		$photos = new CatalogPhotos( $this->wpdb, $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( Transaction::class ), $this->queue, $this->service( Logger::class ), self::ASSETS, null, $this->api );

		// Phase 70: one hidden product of both colours, each image tied to its colour's variant.
		$this->answers[ self::STORE_API . '/products/gp-1' ] = self::answer(
			200,
			array(
				'id'            => 'gp-1',
				'status'        => 'active',
				'productImages' => array(
					array(
						'fileUrl'           => 'https://cdn.example/gelato-black.png',
						'productVariantIds' => array( 'v-b' ),
					),
					array(
						'fileUrl'           => 'https://cdn.example/gelato-white.png',
						'productVariantIds' => array( 'v-w' ),
					),
					array(
						'fileUrl'           => 'https://cdn.example/gelato-black-back.png',
						'productVariantIds' => array( 'v-b' ),
					),
				),
				'variants'      => array(
					array(
						'id'                => 'v-b',
						'templateVariantId' => 'tv-b-s',
					),
					array(
						'id'                => 'v-w',
						'templateVariantId' => 'tv-w-s',
					),
				),
			)
		);

		self::assertTrue( $photos->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$creates = array_values( array_filter( array_slice( $this->calls, $before ), static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) ) );
		$body    = (array) json_decode( (string) ( $creates[0][2]['body'] ?? '' ), true );

		self::assertCount( 1, $creates, 'One hidden product.' );
		self::assertFalse( $body['isVisibleInTheOnlineStore'] ?? true );
		self::assertSame( array( 'tv-b-s', 'tv-w-s' ), array_column( $body['variants'] ?? array(), 'templateVariantId' ), 'Every colour, the start colour (the first) first, each in its first size.' );
		self::assertSame( array( array( 'ImageFront', self::ASSETS . 'blank.png', 'slice' ) ), array_map( static fn( array $image ): array => array_values( $image ), $body['variants'][1]['imagePlaceholders'] ?? array() ), 'Every side of the base product (the import kept the front) with the transparent file.' );

		$base  = $this->bases->find( $id );
		$shown = null === $base ? null : CatalogPhotos::shown( $base );

		self::assertNotNull( $shown );
		self::assertSame( 'black', $shown['start'] );
		self::assertSame(
			array(
				'black' => 2,
				'white' => 1,
			),
			array_map( 'count', $shown['colors'] ),
			'Each colour its own images.'
		);
		self::assertSame( 'ready', $base->provider_photos['state'] ?? null );
		self::assertSame( array(), $base->provider_photos['pending'] ?? null );
		self::assertCount( 3, CatalogPhotos::assets( $base ) );
	}

	public function test_a_state_of_2_12_with_one_colour_is_read_stale_and_replaced_colour_by_colour(): void {
		$this->account->set( self::KEY, self::STORE );
		$id     = $this->import();
		$assets = new DesignerAssetRepository( $this->wpdb );
		$file   = $this->files->store( AlertImagesTest::upload( AlertImagesTest::png( 40, 40 ), 'old.png' ) );
		$old    = $assets->insert( DesignerAssetRepository::LAYER, 'Old photo', $file );

		// The shape 2.12 stored: one list in the start colour.
		$this->bases->set_provider_photos(
			$id,
			array(
				'state'  => CatalogPhotos::READY,
				'color'  => 'black',
				'stamp'  => 'old-stamp',
				'photos' => array(
					array(
						'asset' => $old,
						'label' => '',
					),
				),
			)
		);
		$base = $this->bases->find( $id ) ?? self::fail( 'No base product.' );

		self::assertSame( array( 'black' => array( array( 'id' => $old, 'label' => '' ) ) ), CatalogPhotos::shown( $base )['colors'] ?? null, 'Read as the start colour\'s photos.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array( $old ), CatalogPhotos::assets( $base ) );
		self::assertTrue( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ), 'Made again for every colour.' );

		$photos = new CatalogPhotos( $this->wpdb, $this->bases, $assets, $this->files, $this->service( Transaction::class ), $this->queue, $this->service( Logger::class ), self::ASSETS, null, $this->api );

		self::assertTrue( $photos->start( $id ) );
		self::assertSame( array( 'black' => array( array( 'id' => $old, 'label' => '' ) ) ), CatalogPhotos::shown( $this->bases->find( $id ) ?? self::fail( 'No base product.' ) )['colors'] ?? null, 'Shown while the new ones are made.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$base = $this->bases->find( $id ) ?? self::fail( 'No base product.' );

		self::assertFalse( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ) );
		self::assertNotContains( $old, CatalogPhotos::assets( $base ), 'The old photo was replaced.' );
		self::assertNull( $assets->find( $old ), 'And deleted with its file.' );
	}

	public function test_each_poster_side_gets_gelato_s_environment_photos_beside_the_browser_s(): void {
		$this->account->set( self::KEY, self::STORE );
		[ $version, $before ] = $this->poster_submitted();
		$review               = new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} );
		$mockups              = $this->mockups();

		$mockups->submitted( $version );

		self::assertSame( 'running', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'back', 'front' ), $this->task_sides( $version ), 'A task per format side, none for the whole product.' );

		try {
			$review->approve( $version );
			self::fail( 'Not while Gelato makes the environment photos.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::MOCKUPS_PENDING, $e->reason() );
		}

		$this->drain( $mockups );

		$bodies = array_map( static fn( array $call ): array => (array) json_decode( (string) ( $call[2]['body'] ?? '' ), true ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) && str_contains( (string) ( $call[2]['body'] ?? '' ), 'Poster' ) ) ) );

		self::assertCount( 2, $bodies, 'One product per side.' );
		self::assertSame( array( array( 'tv-b-m' ), array( 'tv-w-m' ) ), array_map( static fn( array $body ): array => array_column( $body['variants'] ?? array(), 'templateVariantId' ), $bodies ), 'One variant each: the largest size in the side colour.' );
		self::assertStringContainsString( '/designer-print/' . $version . '/front', urldecode( (string) ( $bodies[0]['variants'][0]['imagePlaceholders'][0]['fileUrl'] ?? '' ) ) );
		self::assertStringContainsString( '/designer-print/' . $version . '/back', urldecode( (string) ( $bodies[1]['variants'][0]['imagePlaceholders'][0]['fileUrl'] ?? '' ) ) );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];

		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( $before['front']['black']['file'], $files['front']['black']['file'] ?? null, 'The browser mockups stay.' );
		self::assertSame( $before['back']['white']['file'], $files['back']['white']['file'] ?? null );
		self::assertSame( array( 'black', 'white' ), array_keys( $files['_scene-0'] ?? array() ), 'The first environment photo.' );
		self::assertSame( array( 330, 330 ), array( $files['_scene-0']['black']['width'] ?? 0, $files['_scene-0']['black']['height'] ?? 0 ), 'The room, not the flat poster.' );
		self::assertArrayNotHasKey( '_scene-1', $files );
		self::assertTrue( SubmissionFiles::complete( $this->products->version( $version ) ?? array(), $this->bases->find( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) ) ), 'Still complete with the environment photos.' );

		$review->approve( $version );
		self::assertSame( 'approved', $this->products->version( $version )['status'] ?? null );
	}

	public function test_gelato_s_flat_poster_replaces_the_browser_s_when_the_administrator_chose_it(): void {
		$this->account->set( self::KEY, self::STORE );
		// Imported with thumbnails of both images; no choice made: both are used (ADR-119).
		[ $version, $before ] = $this->poster_submitted(
			array(
				'gelato_thumbs' => array(
					'0' => 1,
					'1' => 2,
				),
			)
		);
		$mockups              = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];

		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotSame( $before['front']['black']['file'], $files['front']['black']['file'] ?? null, 'Gelato\'s flat poster in place of the browser\'s.' );
		self::assertSame( array( 300, 300 ), array( $files['front']['black']['width'] ?? 0, $files['front']['black']['height'] ?? 0 ) );
		self::assertNull( $this->files->path( $before['front']['black']['file'] ), 'The browser\'s is deleted.' );
		self::assertSame( array( 330, 330 ), array( $files['_scene-0']['black']['width'] ?? 0, $files['_scene-0']['black']['height'] ?? 0 ), 'And the room.' );
	}

	public function test_only_the_images_the_administrator_chose_are_used(): void {
		$this->account->set( self::KEY, self::STORE );
		// Only the room: the browser's flat poster stays.
		[ $version, $before ] = $this->poster_submitted(
			array(
				'gelato_thumbs' => array(
					'0' => 1,
					'1' => 2,
				),
				'gelato_photos' => array( 0 ),
			)
		);
		$mockups              = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];

		self::assertSame( $before['front']['black']['file'], $files['front']['black']['file'] ?? null );
		self::assertArrayHasKey( '_scene-0', $files );
	}

	public function test_the_creator_sees_gelato_s_finished_poster_before_sending(): void {
		$this->account->set( self::KEY, self::STORE );
		[ $draft ] = $this->poster_submitted( array(), false );
		$mockups   = $this->mockups();
		$base      = $this->bases->find( (int) ( $this->products->version( $draft )['base_id'] ?? 0 ) ) ?? self::fail( 'No base product.' );

		self::assertTrue( $mockups->can_preview( $base ) );
		self::assertSame( 'none', $mockups->preview( $draft )['status'] );

		$mockups->start_preview( $draft );

		$bodies = array_map( static fn( array $call ): array => (array) json_decode( (string) ( $call[2]['body'] ?? '' ), true ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) && str_contains( (string) ( $call[2]['body'] ?? '' ), 'Poster' ) ) ) );

		self::assertSame( array( array( 'tv-b-m' ) ), array_map( static fn( array $body ): array => array_column( $body['variants'] ?? array(), 'templateVariantId' ), $bodies ), 'The first colour\'s side only, in its largest size.' );
		self::assertStringContainsString( '/designer-print/' . $draft . '/front', urldecode( (string) ( $bodies[0]['variants'][0]['imagePlaceholders'][0]['fileUrl'] ?? '' ) ), 'The draft\'s print file.' );

		$preview = $mockups->preview( $draft );

		self::assertSame( 'done', $preview['status'] );
		self::assertCount( 2, $preview['images'], 'The room and the flat poster.' );
		self::assertStringStartsWith( 'data:image/png;base64,', $preview['images'][0]['url'] );
	}

	public function test_a_poster_side_gelato_fails_keeps_the_other_side_s_environment_photo(): void {
		$this->account->set( self::KEY, self::STORE );
		[ $version ] = $this->poster_submitted();
		$this->answers[ self::STORE_API . '/products/gp-scene-2' ] = self::answer( 200, array( 'id' => 'gp-scene-2', 'status' => 'publishing_error' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups = $this->mockups();
		$mockups->submitted( $version );
		$this->drain( $mockups );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];

		self::assertSame( 'failed', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'black' ), array_keys( $files['_scene-0'] ?? array() ) );
		self::assertCount( 1, array_filter( $this->notified, static fn( array $n ): bool => DesignerNotifications::MOCKUPS_FAILED === $n[0] ) );
	}

	public function test_try_again_keeps_a_poster_s_format_groups(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->poster_answers();

		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-poster',
			array(
				'colors'     => array( 'Vertical', 'Horizontal' ),
				'sizes'      => array_column( $this->poster_rows(), 2 ),
				'sides'      => array( '1 - sort kasse.png' ),
				'base_price' => '199',
			)
		);
		$import  = $this->bases->import( $id ) ?? self::fail( 'No import.' );

		// The first try failed (stg 2026-11-21); "Try again" lost the groups and failed at once.
		$this->bases->set_import( $id, CatalogImport::FAILED, (string) wp_json_encode( array_merge( $import['data'], array( 'error' => GelatoException::FAILED ) ) ) );
		$catalog->retry( $id );

		self::assertSame( $import['data']['groups'] ?? null, $this->bases->import( $id )['data']['groups'] ?? null );
		self::assertSame( $import['data']['uids'] ?? null, $this->bases->import( $id )['data']['uids'] ?? null );

		$this->drain_import( $catalog, 200 );

		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null, (string) wp_json_encode( $this->bases->import( $id ) ) );
		self::assertCount( 22, ( $this->bases->find( $id ) ?? self::fail( 'No base product.' ) )->views );
	}

	public function test_the_bleed_is_fetched_again_from_gelato_for_a_base_product(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->poster_answers();

		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-poster',
			array(
				'colors'     => array( 'Vertical' ),
				'sizes'      => array( 'A3 (29.7 x 42 cm)', 'A2 (42 x 59.4  cm)' ),
				'sides'      => array( '1 - sort kasse.png' ),
				'base_price' => '199',
			)
		);

		$this->drain_import( $catalog );

		$view = $this->bases->find( $id )->views[0] ?? self::fail( 'No side.' );
		self::assertSame( array( 'A3 (29.7 x 42 cm)', 'A2 (42 x 59.4 cm)' ), $view->sizes, 'Picked names are compared as stored.' );

		// As a base product imported before the bleed was known.
		$this->base_service()->set_formats(
			$id,
			array(
				$view->key => array_map(
					static fn( array $format ): array => array(
						'width_mm'  => $format['width_mm'],
						'height_mm' => $format['height_mm'],
					),
					$view->formats
				),
			)
		);
		self::assertSame( array(), array_filter( ( $this->bases->find( $id )->views[0] ?? self::fail( 'No side.' ) )->formats, static fn( array $format ): bool => isset( $format['bleed'] ) ) );

		$version = $this->bases->find( $id )->version ?? 0;
		$fetched = ( new GelatoBleed( $this->api, $this->bases, $this->base_service() ) )->fetch( $id );
		$after   = $this->bases->find( $id ) ?? self::fail( 'No base product.' );

		self::assertSame( 2, $fetched );
		self::assertSame( array( 4.0, 4.0 ), $after->views[0]->formats['A2 (42 x 59.4 cm)']['bleed'] ?? null );
		self::assertSame( $version, $after->version, 'The bleed changes no design: the same version.' );
		self::assertNotSame( array(), $after->views[0]->trims(), 'Creators see the red line.' );
	}

	public function test_a_list_of_images_gives_each_side_its_own_photo(): void {
		$this->account->set( self::KEY, self::STORE );
		$images = static fn( string $id, array $urls ): array => self::answer(
			200,
			array(
				'id'            => $id,
				'status'        => 'active',
				'productImages' => array_map( static fn( string $url ): array => array( 'fileUrl' => $url ), $urls ),
			)
		);

		$this->answers[ self::STORE_API . '/products/gp-blank-black' ] = $images( 'gp-blank-black', array( 'https://cdn.example/blank-b-front.png', 'https://cdn.example/blank-b-back.png' ) );
		$this->answers[ self::STORE_API . '/products/gp-blank-white' ] = $images( 'gp-blank-white', array( 'https://cdn.example/blank-w-front.png', 'https://cdn.example/blank-w-back.png' ) );
		$this->answers[ self::STORE_API . '/products/gp-marker' ]      = $images( 'gp-marker', array( 'https://cdn.example/marker-front.png', 'https://cdn.example/marker-back.png' ) );

		$id = $this->import();

		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null );
		self::assertSame(
			array(
				'front' => '0',
				'back'  => '1',
			),
			$this->bases->provider( $id )['slots'] ?? null
		);
	}

	public function test_embroidered_sides_get_a_marker_render_each_and_are_found_whatever_thread_gelato_sews(): void {
		$this->account->set( self::KEY, self::STORE );
		// The 5-panel cap (2026-12-07): both areas embroidered.
		$template = (array) json_decode( (string) $this->answers[ self::API . '/templates/tpl-1' ]['body'], true );

		foreach ( $template['variants'] as $at => $variant ) {
			$template['variants'][ $at ]['imagePlaceholders'][0]['printArea'] = 'front-embroidery';
			$template['variants'][ $at ]['imagePlaceholders'][1]['printArea'] = 'back-embroidery';
		}

		$this->answers[ self::API . '/templates/tpl-1' ] = self::answer( 200, $template );
		$this->answers[ self::API . '/stores/' . self::STORE . '/products:create-from-template' ] = static function ( array $args ): array {
			$title = (string) ( json_decode( (string) ( $args['body'] ?? '' ), true )['title'] ?? '' );

			return self::answer(
				200,
				array(
					'id'     => 1 === preg_match( '/\((marker)#(\d)\)$|\((blank):([a-z]+)\)$/', $title, $match ) ? 'gp-' . implode( '-', array_values( array_filter( array_slice( $match, 1 ), static fn( string $part ): bool => '' !== $part ) ) ) : 'gp-1',
					'status' => 'created',
				)
			);
		};

		$black = array( 35, 35, 35 );
		$label = array( 90, 40, 10, 10, array( 200, 200, 200 ) );

		foreach ( array( 'gp-blank-black' => 'blank-b', 'gp-blank-white' => 'blank-w', 'gp-marker-0' => 'marker0', 'gp-marker-1' => 'marker1' ) as $product => $file ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->answers[ self::STORE_API . '/products/' . $product ] = self::images( $product, array( 'https://cdn.example/' . $file . '-front.png', 'https://cdn.example/' . $file . '-back.png' ) );
		}

		$this->answers['https://cdn.example/blank-b-back.png'] = self::shirt( $black, array( $label ) );
		// Gelato's threads: the front's marker comes back olive, the back's cyan white; each photo shows only its own side.
		$this->answers['https://cdn.example/marker0-front.png'] = self::shirt( $black, array( array( 70, 50, 60, 80, array( 80, 115, 57 ) ) ) );
		$this->answers['https://cdn.example/marker0-back.png']  = $this->answers['https://cdn.example/blank-b-back.png'];
		$this->answers['https://cdn.example/marker1-front.png'] = $this->answers['https://cdn.example/blank-b-front.png'];
		$this->answers['https://cdn.example/marker1-back.png']  = self::shirt( $black, array( $label, array( 80, 60, 45, 60, array( 205, 205, 205 ) ) ) );

		$id   = $this->import();
		$base = $this->bases->find( $id );

		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null );
		self::assertSame( array(), $this->bases->import( $id )['data']['skipped'] ?? null, 'No side is left out.' );
		self::assertSame(
			array(
				'front-embroidery' => '0',
				'back-embroidery'  => '1',
			),
			$this->bases->provider( $id )['slots'] ?? null
		);

		foreach ( array( array( 70, 50, 60, 80 ), array( 80, 60, 45, 60 ) ) as $at => $box ) {
			foreach ( $box as $field => $expected ) {
				self::assertEqualsWithDelta( $expected, array_values( $base->views[ $at ]->area ?? array() )[ $field ] ?? null, 2, 'Where the side\'s own marker showed.' );
			}
		}

		$creates = array_map( static fn( array $call ): array => (array) json_decode( (string) ( $call[2]['body'] ?? '' ), true ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) ) ) );
		self::assertSame( array( 'marker#0', 'marker#1', 'blank:black', 'blank:white' ), array_map( static fn( array $body ): string => (string) preg_replace( '/^.*\((.+)\)$/', '$1', (string) ( $body['title'] ?? '' ) ), $creates ), 'A marker render per side, then a product per colour.' );
		self::assertSame( array( self::ASSETS . 'marker-1.png', self::ASSETS . 'blank.png' ), array_column( $creates[0]['variants'][0]['imagePlaceholders'] ?? array(), 'fileUrl' ) );
		self::assertSame( array( self::ASSETS . 'blank.png', self::ASSETS . 'marker-2.png' ), array_column( $creates[1]['variants'][0]['imagePlaceholders'] ?? array(), 'fileUrl' ) );
	}

	public function test_try_again_on_an_import_from_2_13_0_gets_a_marker_render_per_embroidered_side(): void {
		// Sides stored before 2.13.1 have no `embroidery`; their names come from the print area.
		$sides = array(
			array(
				'key'  => 'front-embroidery',
				'name' => 'Front embroidery',
			),
			array(
				'key'  => 'back-embroidery',
				'name' => 'Back embroidery',
			),
		);

		self::assertTrue( GelatoCatalog::one_marker_per_side( array( 'sides' => $sides ) ) );
		self::assertSame( array( 'marker#0', 'marker#1' ), ( new GelatoCatalog( $this->api ) )->render_kinds( array( 'sides' => $sides ) ) );
		self::assertFalse( GelatoCatalog::one_marker_per_side( array( 'sides' => array( array( 'name' => 'Front' ), array( 'name' => 'Back' ) ) ) ), 'Printed sides keep one render.' );
		self::assertFalse( GelatoCatalog::one_marker_per_side( array( 'sides' => array( $sides[0] ) ) ), 'One side needs no render of its own.' );
		self::assertFalse(
			GelatoCatalog::one_marker_per_side(
				array(
					'sides'   => $sides,
					'renders' => array( 'marker' => array( 'status' => 'pending' ) ),
				)
			),
			'An import already running keeps its one render.'
		);
	}

	public function test_a_printed_template_keeps_one_marker_render(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->import();

		self::assertSame( array( 'marker', 'blank:black', 'blank:white' ), array_map( static fn( array $call ): string => (string) preg_replace( '/^.*\((.+)\)$/', '$1', (string) ( json_decode( (string) ( $call[2]['body'] ?? '' ), true )['title'] ?? '' ) ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) ) ) ) );
	}

	public function test_the_print_area_is_what_the_photo_shows_even_when_the_layer_says_otherwise(): void {
		$this->account->set( self::KEY, self::STORE );
		// A 30 × 40 mm layer of which the photo shows a wide band.
		$this->answers['https://cdn.example/marker-front.png'] = self::shirt( array( 35, 35, 35 ), array( array( 50, 80, 100, 30, array( 235, 15, 230 ) ) ) );

		$view = $this->bases->find( $this->import() )->views[0] ?? self::fail( 'No side.' );

		self::assertEqualsWithDelta( 100, $view->area['width'], 3, 'The whole width of the marker.' );
		self::assertEqualsWithDelta( 30, $view->area['height'], 3 );
		self::assertSame( array( 30, 9 ), array( $view->width_mm, $view->height_mm ), 'The width fills the marker: the height is what shows.' );
	}

	public function test_an_import_gives_a_side_the_chosen_embroidery_pack(): void {
		$this->account->set( self::KEY, self::STORE );

		foreach ( array( 'gelato' => 'gelato', 'unknown' => '' ) as $picked => $expected ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$catalog = $this->catalog();
			$id      = $catalog->create(
				'gelato',
				'tpl-1',
				array(
					'colors'     => array( 'Black', 'White' ),
					'sizes'      => array( 'S', 'M' ),
					'sides'      => array( 'ImageFront', 'ImageBack' ),
					'packs'      => array( 'ImageFront' => $picked ),
					'base_price' => '149,95',
				)
			);

			$this->drain_import( $catalog );

			self::assertSame( array( $expected ), array_map( static fn( $view ): string => $view->thread_pack, $this->bases->find( $id )->views ?? array() ) );
		}
	}

	public function test_an_active_product_is_waited_for_until_it_has_a_preview(): void {
		$this->account->set( self::KEY, self::STORE );
		$looks = 0;
		$this->answers[ self::STORE_API . '/products/gp-marker' ] = static function () use ( &$looks ): array {
			++$looks;

			return self::answer(
				200,
				array(
					'id'         => 'gp-marker',
					'status'     => 'active',
					'previewUrl' => $looks > 4 ? 'https://cdn.example/marker-front.png' : null,
				)
			);
		};

		$id = $this->import();

		self::assertGreaterThan( 4, $looks );
		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null );
	}

	public function test_an_active_product_without_a_preview_is_given_up_after_five_minutes(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->answers[ self::STORE_API . '/products/gp-marker' ] = self::answer(
			200,
			array(
				'id'     => 'gp-marker',
				'status' => 'active',
			)
		);

		$import = $this->bases->import( $this->import() );

		self::assertSame( array( 'failed', DesignerException::IMPORT_RENDER, 'marker: active without a preview; status=active, previewUrl=no, productImages=0' ), array( $import['state'] ?? null, $import['data']['error'] ?? null, $import['data']['detail'] ?? null ) );
	}

	public function test_no_colour_product_is_made_while_the_marker_product_has_no_preview(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->answers[ self::STORE_API . '/products/gp-marker' ] = self::answer(
			200,
			array(
				'id'            => 'gp-marker',
				'status'        => 'active',
				'previewUrl'    => null,
				'productImages' => array(),
			)
		);

		$this->import();

		self::assertCount( 1, array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] ), 'Every render stays in the store: none is made in vain.' );
	}

	public function test_a_product_that_never_goes_active_times_out_with_the_provider_s_state(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->answers[ self::STORE_API . '/products/gp-blank-white' ] = self::answer(
			200,
			array(
				'id'     => 'gp-blank-white',
				'status' => 'publishing',
			)
		);

		$import = $this->bases->import( $this->import() );

		self::assertSame( array( 'failed', DesignerException::IMPORT_TIMEOUT, 'blank:white: status=publishing, previewUrl=no, productImages=0' ), array( $import['state'] ?? null, $import['data']['error'] ?? null, $import['data']['detail'] ?? null ) );
	}

	public function test_a_failed_import_keeps_what_the_renders_gave_for_the_diagnosis(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->answers['https://cdn.example/marker-front.png'] = $this->answers['https://cdn.example/blank-b-front.png'];

		$id     = $this->import();
		$answer = $this->catalog()->diagnose( $id );

		self::assertSame( array( 0 ), array_keys( $answer['import']['data']['measured'] ?? array() ), 'What was measured.' );
		self::assertArrayHasKey( 'marker', $answer['import']['data']['images'] ?? array() );
		self::assertSame( array( 'gp-blank-black', 'gp-marker' ), array( $answer['render blank:black']['id'] ?? null, $answer['render marker']['id'] ?? null ), 'Gelato answers about the renders.' );
		self::assertArrayHasKey( 'GET /v1/templates/tpl-1', $answer );
		self::assertStringNotContainsString( self::KEY, (string) wp_json_encode( $answer ) );

		$this->catalog()->retry( $id );

		self::assertSame( array(), array_intersect_key( $this->bases->import( $id )['data'] ?? array(), array_flip( array( 'measured', 'images', 'renders', 'error' ) ) ), 'Try again starts over.' );
	}

	public function test_an_import_without_a_visible_marker_fails_with_the_reason(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->answers['https://cdn.example/marker-front.png'] = $this->answers['https://cdn.example/blank-b-front.png'];

		$id = $this->import();

		self::assertSame( array( 'failed', DesignerException::IMPORT_NO_AREA ), array( $this->bases->import( $id )['state'] ?? null, $this->bases->import( $id )['data']['error'] ?? null ) );
		self::assertSame( array( DesignerNotifications::IMPORT_FAILED ), array_column( $this->notified, 0 ) );
		self::assertSame( array( 'Classic tee', DesignerException::IMPORT_NO_AREA, 'Gelato' ), array( $this->notified[0][1]['title'] ?? null, $this->notified[0][1]['reason'] ?? null, $this->notified[0][1]['provider'] ?? null ) );
	}

	public function test_the_status_shows_each_render_with_the_provider_s_state_to_the_administrator_only(): void {
		$this->account->set( self::KEY, self::STORE );
		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-1',
			array(
				'colors'     => array( 'Black', 'White' ),
				'sizes'      => array( 'S' ),
				'sides'      => array( 'ImageFront' ),
				'base_price' => '149,95',
			)
		);
		$page    = new BaseProductsPage( $this->bases, new DesignerAssetRepository( $this->wpdb ), 2, 'DKK', '', '', false, true, $catalog, null, new GelatoCatalog( $this->api ) );
		$nonce   = wp_create_nonce( BaseProductsPage::STATUS_ACTION );
		$status  = static fn(): array => $page->import_status(
			array(
				'base'  => $id,
				'nonce' => $nonce,
			)
		);

		$this->drain_import( $catalog, 2 );
		$running = $status();

		self::assertSame( array( 200, 'running' ), array( $running['status'], $running['data']['state'] ?? null ) );
		self::assertStringContainsString( '<strong>The provider renders the product', $running['data']['html'] ?? '' );
		self::assertStringContainsString( 'Product with markers', $running['data']['html'] ?? '' );
		self::assertStringContainsString( 'look 1 of 40', $running['data']['html'] ?? '' );
		self::assertStringContainsString( 'status=active, previewUrl=yes, productImages=0', $running['data']['html'] ?? '' );

		$this->drain_import( $catalog );
		$ready = $status();

		self::assertSame( 'ready', $ready['data']['state'] ?? null );
		self::assertStringContainsString( '<img src="https://cdn.example/marker-front.png"', $ready['data']['html'] ?? '' );
		self::assertStringContainsString( 'Blank product: black', $ready['data']['html'] ?? '' );
		self::assertSame( 403, $page->import_status( array( 'base' => $id, 'nonce' => 'wrong' ) )['status'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( 404, $page->import_status( array( 'base' => 999, 'nonce' => $nonce ) )['status'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->bases->set_import( $id, 'running', (string) wp_json_encode( array( 'updated' => time() - 660 ) ) );
		self::assertStringContainsString( 'has not run for 11 minutes', $status()['data']['html'] ?? '' );

		$subscriber = $this->create_user( 'gelato-subscriber' );
		wp_set_current_user( $subscriber );
		self::assertSame(
			403,
			$page->import_status(
				array(
					'base'  => $id,
					'nonce' => wp_create_nonce( BaseProductsPage::STATUS_ACTION ),
				)
			)['status']
		);
	}

	public function test_gelato_makes_the_mockups_of_a_submitted_design(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted();
		$mockups = $this->mockups();
		$review  = new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} );
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups']['front'];

		$mockups->submitted( $version );

		self::assertSame( 'running', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( array( GelatoMockups::HOOK, array( $version ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->pending ) );

		try {
			$review->approve( $version );
			self::fail( 'Not while Gelato makes the mockups.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::MOCKUPS_PENDING, $e->reason() );
		}

		$this->drain( $mockups );

		$creates = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], 'products:create-from-template' ) ) );
		$create  = end( $creates );
		self::assertNotFalse( $create, 'The design product after the import products.' );
		$body = json_decode( (string) ( $create[2]['body'] ?? '' ), true );
		self::assertSame( array( 'tpl-1', 'Nova Classic tee - Stream tee', false ), array( $body['templateId'] ?? null, $body['title'] ?? null, $body['isVisibleInTheOnlineStore'] ?? null ) );
		self::assertSame( array( 'tv-b-s', 'tv-w-s' ), array_column( $body['variants'] ?? array(), 'templateVariantId' ), 'A template variant per chosen colour, the first chosen size.' );
		self::assertSame( 'ImageFront', $body['variants'][0]['imagePlaceholders'][0]['name'] ?? null );
		self::assertStringContainsString( '/merchboard/v1/designer-print/' . $version . '/front', urldecode( (string) ( $body['variants'][0]['imagePlaceholders'][0]['fileUrl'] ?? '' ) ) );
		self::assertSame( 'gp-1', $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT provider_ref FROM %i WHERE id = %d', Tables::name( $this->wpdb, Tables::DESIGNER_VERSIONS ), $version ) ), 'Gelato\'s product is stored on the version.' );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );
		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'black', 'white' ), array_keys( $files['mockups']['front'] ) );
		self::assertSame( $before['white']['file'], $files['mockups']['front']['white']['file'], 'A product has one preview: the other colours keep the browser mockups.' );
		self::assertSame( array( 320, 320 ), array( $files['mockups']['front']['black']['width'], $files['mockups']['front']['black']['height'] ), 'The black variant first image is the front.' );

		self::assertNull( $this->files->path( $before['black']['file'] ), 'The replaced mockup is deleted.' );

		self::assertSame( array(), array_values( array_filter( $this->notified, static fn( array $n ): bool => DesignerNotifications::MOCKUPS_FAILED === $n[0] ) ) );

		$review->approve( $version );
		self::assertSame( 'approved', $this->products->version( $version )['status'] ?? null );
	}

	public function test_a_publishing_error_keeps_the_browser_s_mockups_and_tells_the_administrator(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted();
		$this->answers[ self::API . '/stores/' . self::STORE . '/products/gp-1' ] = self::answer( 200, array( 'id' => 'gp-1', 'status' => 'publishing_error' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];

		$mockups = $this->mockups();
		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( 'failed', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( $before, SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'] );

		$failed = array_values( array_filter( $this->notified, static fn( array $n ): bool => DesignerNotifications::MOCKUPS_FAILED === $n[0] ) );
		self::assertCount( 1, $failed );
		self::assertSame( array( 'gelato_task', 'Gelato' ), array( $failed[0][1]['reason'] ?? null, $failed[0][1]['provider'] ?? null ) );
	}

	public function test_images_are_taken_only_from_an_active_product(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted();
		$this->answers[ self::API . '/stores/' . self::STORE . '/products/gp-1' ] = self::answer(
			200,
			array(
				'id'         => 'gp-1',
				'status'     => 'created',
				'previewUrl' => 'https://cdn.example/gelato-black.png',
			)
		);
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$mockups = $this->mockups();
		$mockups->submitted( $version );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $mockups ): void {
				$mockups->run( $args[0] ?? 0 );
			},
			3
		);

		self::assertSame( 'running', $this->products->version( $version )['mockup_state'] ?? null, 'A created product is waited for.' );
		self::assertSame( $before, SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'], 'Its preview is not taken.' );
	}

	public function test_a_design_with_only_stitched_sides_keeps_the_browser_s_images_and_makes_no_product(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$calls   = count( $this->calls );

		self::assertSame( array( 'front', '_close-front' ), array_keys( $before ) );
		self::assertSame( array( 'black', 'white' ), array_keys( $before['_close-front'] ) );

		$this->mockups()->submitted( $version );

		self::assertSame( 'none', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array(), $this->queue->pending );
		self::assertCount( $calls, $this->calls, 'Nothing is left in the store at Gelato.' );
		self::assertSame( $before, SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'] );
	}

	public function test_the_administrator_s_stitched_image_replaces_the_main_image_of_one_colour(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$row     = $this->products->version( $version ) ?? self::fail( 'No version.' );

		self::assertSame( array( 'front' => array( 'black', 'white' ) ), DesignerStitchedPhotos::slots( $row, $this->bases->find( (int) $row['base_id'] ) ) );

		// Gelato's image has its own size; it is cut from the middle to the mockup's.
		$this->stitched_photos()->replace( $version, 'front', 'black', AlertImagesTest::upload( AlertImagesTest::png( 300, 150 ), 'gelato.png' ) );

		$after = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$photo = $after['front']['black'];

		self::assertTrue( DesignerStitchedPhotos::by_admin( $photo ) );
		self::assertSame( array( 200, 200 ), array( $photo['width'], $photo['height'] ), 'The mockup\'s size.' );
		self::assertSame( array( 200, 200 ), array_slice( (array) wp_getimagesize( (string) $this->files->path( (string) $photo['file'] ) ), 0, 2 ) );
		self::assertSame( $before['front']['white'], $after['front']['white'], 'The other colour keeps its image.' );
		self::assertSame( array( 'white' ), array_keys( $after['_close-front'] ), 'The drawn close-up of that colour goes.' );
		self::assertNull( $this->files->path( (string) $before['front']['black']['file'] ), 'The replaced files are deleted.' );
		self::assertNull( $this->files->path( (string) $before['_close-front']['black']['file'] ) );
		self::assertSame( 1, (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', Tables::name( $this->wpdb, Tables::AUDIT_LOG ), 'designer_stitched_photo_replaced' ) ) );

		// A second image replaces the first; the last close-up goes with the key.
		$this->stitched_photos()->replace( $version, 'front', 'white', AlertImagesTest::upload( AlertImagesTest::png( 200, 200 ), 'gelato.png' ) );
		$this->stitched_photos()->replace( $version, 'front', 'black', AlertImagesTest::upload( AlertImagesTest::png( 100, 400 ), 'gelato.png' ) );

		$last = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];

		self::assertSame( array( 'front' ), array_keys( $last ) );
		self::assertNull( $this->files->path( (string) $photo['file'] ) );
		self::assertTrue( DesignerStitchedPhotos::by_admin( $last['front']['white'] ) );

		// The approval takes the images as they are.
		( new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} ) )->approve( $version );

		self::assertSame( $last, SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'] );

		try {
			$this->stitched_photos()->replace( $version, 'front', 'black', AlertImagesTest::upload( AlertImagesTest::png( 200, 200 ), 'gelato.png' ) );
			self::fail( 'Not after the approval.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_PENDING, $e->reason() );
		}
	}

	public function test_a_stitched_image_goes_only_on_an_embroidered_side_in_a_chosen_colour(): void {
		$this->account->set( self::KEY, self::STORE );
		$stitched = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before   = (string) ( $this->products->version( $stitched )['files'] ?? '' );
		$photos   = $this->stitched_photos();
		$refused  = static function ( callable $call ): string {
			try {
				$call();
			} catch ( DesignerException $e ) {
				return $e->reason();
			}

			return '';
		};
		$upload   = static fn(): array => AlertImagesTest::upload( AlertImagesTest::png( 200, 200 ), 'gelato.png' );

		self::assertSame( DesignerException::SUBMISSION_FILE, $refused( fn() => $photos->replace( $stitched, 'back', 'black', $upload() ) ), 'No such side.' );
		self::assertSame( DesignerException::SUBMISSION_FILE, $refused( fn() => $photos->replace( $stitched, 'front', 'red', $upload() ) ), 'A colour not chosen.' );
		self::assertSame( DesignerException::FILE_TYPE, $refused( fn() => $photos->replace( $stitched, 'front', 'black', AlertImagesTest::upload( 'not an image', 'gelato.png' ) ) ) );
		self::assertSame( DesignerException::NOT_PENDING, $refused( fn() => $photos->replace( 999999, 'front', 'black', $upload() ) ) );
		self::assertSame( $before, (string) ( $this->products->version( $stitched )['files'] ?? '' ), 'Nothing changed.' );

		wp_set_current_user( 0 );
		self::assertSame( DesignerException::NOT_AUTHORIZED, $refused( fn() => $photos->replace( $stitched, 'front', 'black', $upload() ) ) );
		wp_set_current_user( 1 );
	}

	public function test_a_printed_side_takes_no_stitched_image(): void {
		$this->account->set( self::KEY, self::STORE );
		$printed = $this->submitted();
		$row     = $this->products->version( $printed ) ?? self::fail( 'No version.' );

		self::assertSame( array(), DesignerStitchedPhotos::slots( $row, $this->bases->find( (int) $row['base_id'] ) ) );

		try {
			$this->stitched_photos()->replace( $printed, 'front', 'black', AlertImagesTest::upload( AlertImagesTest::png( 200, 200 ), 'gelato.png' ) );
			self::fail( 'A printed side.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::SUBMISSION_FILE, $e->reason() );
		}
	}

	public function test_the_stitched_image_form_answers_with_a_result_code(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$actions = new DesignerStitchedPhotoActions( $this->stitched_photos(), $this->service( Logger::class ) );
		$query   = array(
			'version'  => (string) $version,
			'_wpnonce' => wp_create_nonce( DesignerStitchedPhotoActions::nonce_action( $version ) ),
		);
		$input   = array(
			'side'  => 'front',
			'color' => 'black',
		);

		self::assertStringContainsString( 'merchboard_designs_result=' . DesignerException::FILE_TOO_LARGE, $actions->handle( $query, array(), array(), 50000000 ), 'A request PHP dropped.' );
		self::assertStringContainsString( 'merchboard_designs_result=' . DesignerException::FILE_MISSING, $actions->handle( $query, $input, array() ) );
		self::assertStringContainsString( 'merchboard_designs_result=' . DesignerStitchedPhotoActions::DONE, $actions->handle( $query, $input, AlertImagesTest::upload( AlertImagesTest::png( 200, 200 ), 'gelato.png' ) ) );
		self::assertTrue( DesignerStitchedPhotos::by_admin( SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups']['front']['black'] ) );
	}

	/**
	 * The administrator's stitched images (ADR-127).
	 */
	private function stitched_photos(): DesignerStitchedPhotos {
		return new DesignerStitchedPhotos( $this->products, $this->bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ) );
	}

	public function test_changed_variants_of_a_base_product_write_its_live_products_variations_again(): void {
		$this->account->set( self::KEY, self::STORE );
		[ $product, , $wc ] = $this->live();
		$before             = count( $this->writer->contents ?? array() );
		$sync               = new DesignerVariantSync( $this->wpdb, $this->products, $this->guard ?? self::fail( 'No guard.' ), $this->apply ?? self::fail( 'No apply.' ), $this->queue, new RecordingLogger() );
		$base               = (int) ( $this->products->product( $product )['base_id'] ?? 0 );

		// Step 79.3 (ADR-139): a changed production location re-writes the live product (hide or show, never delete).
		$sync->base_changed( $base );
		$sync->base_changed( $base + 1000 );
		self::assertCount( 1, array_keys( $this->queue->pending_hooks(), DesignerVariantSync::HOOK, true ), 'One job for the one live product.' );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $sync ): void {
				if ( DesignerVariantSync::HOOK === $hook ) {
					$sync->run( $args[0] ?? 0, $args[1] ?? 1 );
				}
			}
		);

		$contents = $this->writer->contents ?? array();

		self::assertCount( $before + 1, $contents );
		self::assertSame( $wc, $contents[ $before ][0] );
		self::assertSame(
			array( $contents[ $before - 1 ][1]->colors, $contents[ $before - 1 ][1]->sizes, $contents[ $before - 1 ][1]->pairs ),
			array( $contents[ $before ][1]->colors, $contents[ $before ][1]->sizes, $contents[ $before ][1]->pairs ),
			'The same variations as the approval wrote.'
		);
	}

	public function test_gelato_s_stitched_images_replace_an_embroidered_product_s_images_in_the_shop_and_can_be_undone(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->draft_answers();
		[ $product, $version, $wc ] = $this->live( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$refresh                    = $this->refresh();
		$media                      = new DesignerMedia( $this->files );
		$slots                      = array( 'front:black', '_close-front:black', 'front:white', '_close-front:white' );
		$old                        = array_combine( $slots, array_map( static fn( string $slot ): int => $media->find( $version, SubmissionFiles::MOCKUP . ':' . $slot ) ?? self::fail( 'No attachment.' ), $slots ) );
		$row                        = static fn(): array => array_values( array_filter( $refresh->overview(), static fn( array $row ): bool => $row['product'] === $product ) )[0] ?? self::fail( 'Not listed.' );

		self::assertNotContains( null, $old, 'The media library has the drawn images and close-ups.' );
		// Phase 77: the close-ups (the embroidery alone) are no product images.
		$content = $this->writer?->contents[ count( $this->writer->contents ) - 1 ][1] ?? self::fail( 'Not written.' );
		self::assertSame( array( $old['front:black'], $old['front:white'] ), $content->images );
		self::assertSame( array( true, '', false ), array( $row()['supported'], $row()['state'], $row()['undo'] ) );

		$refresh->request( $product );
		self::assertSame( DesignerStitchedRefresh::QUEUED, $row()['state'] );

		try {
			$refresh->request( $product );
			self::fail( 'Already waiting.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_BUSY, $e->reason() );
		}

		$this->drain_stitched( $refresh );

		// One draft with a line per colour, to CCMerch, and nothing but drafts.
		$posts = array_values( array_filter( $this->calls, static fn( array $call ): bool => GelatoApi::ORDERS . '/v4/orders' === $call[1] ) );
		self::assertCount( 1, $posts );
		$body = json_decode( (string) ( $posts[0][2]['body'] ?? '' ), true );
		self::assertSame( array( 'POST', 'draft', 'DKK', GelatoApi::DRAFT_ADDRESS ), array( $posts[0][0], $body['orderType'] ?? null, $body['currency'] ?? null, $body['shippingAddress'] ?? null ) );
		self::assertSame( array( 'c1', 'c2' ), array_column( $body['items'] ?? array(), 'itemReferenceId' ) );
		self::assertSame( array( 1, 1 ), array_column( $body['items'] ?? array(), 'quantity' ) );
		self::assertSame( 'front', $body['items'][0]['files'][0]['type'] ?? null, 'The template\'s print area of the embroidered side.' );
		self::assertStringStartsWith( 'https://', (string) ( $body['items'][0]['files'][0]['url'] ?? '' ) );
		self::assertStringContainsString( '/merchboard/v1/designer-print/' . $version . '/front', urldecode( (string) ( $body['items'][0]['files'][0]['url'] ?? '' ) ) );
		self::assertSame( array(), $this->order_calls_besides( array( 'POST /v4/orders', 'GET /v4/orders/draft-1', 'DELETE /v4/orders/draft-1' ) ) );
		self::assertCount( 1, array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call[0] ), 'The draft is deleted.' );

		// Gelato's images are the version's mockups and close-ups.
		$mockups = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups'];
		self::assertSame( array( 'gelato', 'gelato' ), array( $mockups['front']['black'][ DesignerStitchedPhotos::BY ] ?? null, $mockups['_close-front']['white'][ DesignerStitchedPhotos::BY ] ?? null ) );
		self::assertSame( array( 200, 200 ), array( $mockups['front']['black']['width'], $mockups['front']['black']['height'] ), 'The mockup\'s size.' );
		self::assertSame( array( 200, 200 ), array( $mockups['_close-front']['black']['width'], $mockups['_close-front']['black']['height'] ), 'A square of the flat image.' );

		// They took the old images' places in the shop; the old ones stay in the media library.
		$new = array_combine( $slots, array_map( static fn( string $slot ): int => $media->find( $version, SubmissionFiles::MOCKUP . ':' . $slot ) ?? self::fail( 'No attachment.' ), $slots ) );
		self::assertSame( array( $wc, array_combine( array_values( $old ), array_values( $new ) ) ), $this->writer?->swaps[ count( $this->writer->swaps ) - 1 ] ?? null );
		self::assertSame( $old['front:black'], $media->find( $version, DesignerCutouts::REPLACED . ':front:black' ) );
		self::assertSame( array( $wc, array( $new['front:black'], $new['front:white'] ) ), $this->writer?->images[ count( $this->writer->images ) - 1 ] ?? null, 'Gelato\'s stitched embroidery alone stays out of the shop.' );
		self::assertSame( array( DesignerStitchedRefresh::DONE, true ), array( $row()['state'], $row()['undo'] ) );
		self::assertSame( 1, $this->audited( 'designer_stitched_refreshed' ) );

		// Undo: the old images come back, Gelato's attachments go.
		self::assertSame( 4, $refresh->revert( $product ) );
		self::assertSame( array( $wc, array_combine( array_values( $new ), array_values( $old ) ) ), $this->writer?->swaps[ count( $this->writer->swaps ) - 1 ] ?? null );
		self::assertSame( $old['front:black'], $media->find( $version, SubmissionFiles::MOCKUP . ':front:black' ) );
		self::assertNull( get_post( (int) $new['front:black'] ) );
		self::assertArrayNotHasKey( DesignerStitchedPhotos::BY, SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups']['front']['black'] );
		self::assertFalse( $row()['undo'] );
		self::assertSame( 1, $this->audited( 'designer_stitched_reverted' ) );

		try {
			$refresh->revert( $product );
			self::fail( 'Nothing left to undo.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_STALE, $e->reason() );
		}

		// "Update all" queues every supported product, once at a time.
		$refresh->request_all();

		try {
			$refresh->request_all();
			self::fail( 'Already running.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_BUSY, $e->reason() );
		}

		$this->queue->pending = array();
		$refresh->run_all();
		self::assertSame( array( array( DesignerStitchedRefresh::HOOK, array( $product, 1 ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->pending ) );
	}

	public function test_the_close_ups_are_taken_out_of_the_images_of_products_already_in_the_shop_once(): void {
		$this->account->set( self::KEY, self::STORE );
		[ , $version, $wc ] = $this->live(
			array(
				'ImageFront' => 'gelato',
				'ImageBack'  => 'gelato',
			),
			array( 'front', 'back' )
		);
		$media              = new DesignerMedia( $this->files );
		$writer             = $this->writer ?? self::fail( 'No writer.' );
		$cleanup            = new DesignerCloseUpCleanup( $this->products, $this->bases, $media, $this->guard ?? self::fail( 'No guard.' ), $writer, $this->queue, $this->service( Logger::class ) );
		$slot               = static fn( string $key ): int => $media->find( $version, SubmissionFiles::MOCKUP . ':' . $key ) ?? self::fail( 'No attachment of ' . $key . '.' );

		delete_option( DesignerCloseUpCleanup::OPTION );
		self::assertTrue( DesignerCloseUpCleanup::due() );
		$this->queue->pending = array();
		$cleanup->start();
		$cleanup->start();
		self::assertSame( array( array( DesignerCloseUpCleanup::HOOK, array( 0 ) ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->pending ), 'Queued once.' );

		$writer->images = array();
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $cleanup ): void {
				if ( DesignerCloseUpCleanup::HOOK === $hook ) {
					$cleanup->run( $args[0] ?? 0 );
				}
			}
		);

		// The product images of every side and colour, never the embroidery alone.
		self::assertSame( array( array( $wc, array( $slot( 'front:black' ), $slot( 'back:black' ), $slot( 'front:white' ), $slot( 'back:white' ) ) ) ), $writer->images );
		self::assertNotNull( $media->find( $version, SubmissionFiles::MOCKUP . ':_close-back:white' ), 'The close-ups stay with the version.' );
		self::assertFalse( DesignerCloseUpCleanup::due() );

		$cleanup->start();
		self::assertSame( array(), $this->queue->pending, 'Done: never again.' );
		delete_option( DesignerCloseUpCleanup::OPTION );
	}

	public function test_a_design_embroidered_on_several_sides_gets_gelato_s_stitched_embroidery_on_each_side_in_the_shop(): void {
		$this->account->set( self::KEY, self::STORE );
		// Gelato's product image of a back item is not needed (review 76): the back items have none.
		$this->draft_answers( 1, 'draft', array( 'c2', 'c4' ) );
		[ $product, $version, $wc ] = $this->live(
			array(
				'ImageFront' => 'gelato',
				'ImageBack'  => 'gelato',
			),
			array( 'front', 'back' )
		);
		$refresh                    = $this->refresh();
		$back                       = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups']['back']['black']['file'] ?? null;
		$row                        = static fn(): array => array_values( array_filter( $refresh->overview(), static fn( array $row ): bool => $row['product'] === $product ) )[0] ?? self::fail( 'Not listed.' );
		$tried                      = false;

		self::assertTrue( $row()['supported'], 'ADR-134: every side embroidered.' );

		$refresh->request( $product );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $refresh, $product, $wc, &$tried ): void {
				if ( DesignerStitchedRefresh::HOOK !== $hook ) {
					return;
				}

				$refresh->run( $args[0] ?? 0, $args[1] ?? 1 );

				// Review 76: between two sides' rounds the images cannot be undone.
				if ( ! $tried && array() !== DesignerStitchedRefresh::state( $wc )['done'] ) {
					$tried = true;

					try {
						$refresh->revert( $product );
						self::fail( 'Undone between two sides.' );
					} catch ( DesignerException $e ) {
						self::assertSame( DesignerException::DESIGN_BUSY, $e->reason() );
					}
				}
			},
			100
		);
		self::assertTrue( $tried, 'A round was waited for between the sides.' );

		// One draft: an item per colour and side, each with its own side's file only.
		$posts = array_values( array_filter( $this->calls, static fn( array $call ): bool => GelatoApi::ORDERS . '/v4/orders' === $call[1] ) );
		self::assertCount( 1, $posts, 'One draft.' );
		$items = (array) ( json_decode( (string) ( $posts[0][2]['body'] ?? '' ), true )['items'] ?? array() );
		self::assertSame( array( 'c1', 'c2', 'c3', 'c4' ), array_column( $items, 'itemReferenceId' ) );
		self::assertSame( array( array( 'front' ), array( 'back' ), array( 'front' ), array( 'back' ) ), array_map( static fn( array $item ): array => array_column( $item['files'], 'type' ), $items ) );
		self::assertStringContainsString( '/merchboard/v1/designer-print/' . $version . '/back', urldecode( (string) ( $items[1]['files'][0]['url'] ?? '' ) ) );

		// Every side's close-up is Gelato's stitched embroidery; only the front gets the product image (Gelato draws the front).
		$mockups = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) )['mockups'];
		foreach ( array( 'front', '_close-front', '_close-back' ) as $key ) {
			foreach ( array( 'black', 'white' ) as $color ) {
				self::assertSame( 'gelato', $mockups[ $key ][ $color ][ DesignerStitchedPhotos::BY ] ?? null, $key . ':' . $color );
			}
		}
		self::assertArrayNotHasKey( DesignerStitchedPhotos::BY, $mockups['back']['black'] );
		self::assertSame( $back, $mockups['back']['black']['file'], 'The back keeps its own image.' );

		// One side per round; the draft is deleted once, at the end.
		self::assertCount( 1, array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call[0] ) );
		self::assertSame( array( DesignerStitchedRefresh::DONE, true ), array( $row()['state'], $row()['undo'] ) );
		self::assertSame( 2, $this->audited( 'designer_stitched_refreshed' ), 'Each side is audited.' );
		self::assertSame( 6, $refresh->revert( $product ), 'Undo puts every side\'s images back.' );

		// A draft of many items is waited for longer, at most six times (review 76).
		self::assertSame( array( 40, 40, 80, 240 ), array( GelatoStitchedPreviews::polls( 40, 2 ), GelatoStitchedPreviews::polls( 40, 4 ), GelatoStitchedPreviews::polls( 40, 8 ), GelatoStitchedPreviews::polls( 40, 44 ) ) );
	}

	public function test_a_design_embroidered_on_several_sides_gets_gelato_s_stitched_embroidery_on_each_side_before_approval(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->https();
		$this->draft_answers();
		$version = $this->submitted(
			array(
				'ImageFront' => 'gelato',
				'ImageBack'  => 'gelato',
			),
			SubmissionFiles::CLOSE_SIZE,
			array( 'front', 'back' )
		);
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$mockups = $this->stitched_mockups();
		$inner   = $this->answers[ GelatoApi::ORDERS . '/v4/orders/draft-1' ];
		$reads   = 0;

		// Review 76: Gelato failing once after the first side is tried again.
		$this->answers[ GelatoApi::ORDERS . '/v4/orders/draft-1' ] = function ( mixed ...$args ) use ( $inner, &$reads ): array {
			$last = end( $this->calls );

			if ( is_array( $last ) && 'GET' === $last[0] && 3 === ++$reads ) {
				return self::answer( 500, array( 'message' => 'Down' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}

			return is_callable( $inner ) ? $inner( ...$args ) : array();
		};

		$mockups->submitted( $version );
		self::assertSame( array( GelatoMockups::STITCHED_SIDE ), $this->task_sides( $version ) );
		$this->drain( $mockups );
		self::assertGreaterThan( 3, $reads, 'Read again after the failure.' );

		$after = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame(
			array( 'gelato', 'gelato', 'gelato', null ),
			array( $after['front']['white'][ DesignerStitchedPhotos::BY ] ?? null, $after['_close-front']['white'][ DesignerStitchedPhotos::BY ] ?? null, $after['_close-back']['white'][ DesignerStitchedPhotos::BY ] ?? null, $after['back']['white'][ DesignerStitchedPhotos::BY ] ?? null )
		);
		self::assertSame( $before['back']['white']['file'], $after['back']['white']['file'], 'The back keeps the drawn image: Gelato draws the front.' );
		self::assertNull( $this->files->path( (string) $before['_close-back']['black']['file'] ), 'The drawn close-up of the back is deleted.' );
		self::assertCount( 1, array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call[0] ), 'The draft is deleted once, at the end.' );

		// The designer's preview shows every side: the front's product image and each side's stitched embroidery.
		$this->calls = array();
		$this->draft_answers();
		$mockups->start_preview( $version );
		$mockups->preview( $version );
		$preview = $mockups->preview( $version );

		self::assertSame( 'done', $preview['status'] );
		self::assertSame( array( 'front', 'front', 'back' ), array_column( $preview['images'], 'side' ) );
	}

	public function test_the_draft_is_deleted_also_after_a_failure_and_a_timeout(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->draft_answers();
		[ $product, , $wc ] = $this->live( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$refresh            = $this->refresh();
		$swaps              = count( $this->writer->swaps ?? array() );

		// Gelato fails on every read: three attempts, then failed, and the draft is kept to be deleted later.
		$this->answers[ GelatoApi::ORDERS . '/v4/orders/draft-1' ] = self::answer( 500, array( 'message' => 'Down' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$refresh->request( $product );
		$this->drain_stitched( $refresh );

		self::assertSame( array( DesignerStitchedRefresh::FAILED, GelatoException::FAILED ), array( DesignerStitchedRefresh::state( $wc )['state'], DesignerStitchedRefresh::state( $wc )['error'] ) );
		self::assertSame( array( 'draft-1' => 0 ), get_option( GelatoStitchedPreviews::DRAFTS_OPTION ) );
		self::assertContains( GelatoStitchedPreviews::CLEANUP_HOOK, array_column( $this->queue->queued, 'hook' ) );
		self::assertCount( $swaps, $this->writer->swaps ?? array(), 'The shop is unchanged.' );

		// The cleanup deletes it once Gelato answers.
		$this->draft_answers();
		$this->stitched_previews()->cleanup();
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ) );
		self::assertFalse( get_option( GelatoStitchedPreviews::DRAFTS_OPTION ) );

		// Gelato never draws the images: the job gives up and deletes the draft.
		$this->calls = array();
		$this->draft_answers( -1 );
		$refresh->request( $product );
		$this->drain_stitched( $refresh );

		self::assertSame( array( DesignerStitchedRefresh::FAILED, 'timeout' ), array( DesignerStitchedRefresh::state( $wc )['state'], DesignerStitchedRefresh::state( $wc )['error'] ) );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ) );
		self::assertCount( $swaps, $this->writer->swaps ?? array() );
		self::assertSame( 1, ( new DesignerStitchedPage( $refresh, $this->service( CreatorRepository::class ), $this->service( Logger::class ) ) )->failed(), 'The tab counts the failed product.' );
	}

	public function test_a_job_that_died_or_a_product_that_left_the_shop_ends_and_deletes_its_draft(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->draft_answers( -1 );
		[ $product, , $wc ] = $this->live( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$refresh            = $this->refresh();
		$state              = static fn(): array => DesignerStitchedRefresh::state( $wc );

		// The job made its draft and died: the product stays busy for six hours, then a new request ends it.
		$refresh->request( $product );
		$refresh->run( $product, 1 );
		self::assertSame( array( DesignerStitchedRefresh::WAITING, 'draft-1' ), array( $state()['state'], $state()['order'] ) );

		try {
			$refresh->request( $product );
			self::fail( 'Still waiting.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_BUSY, $e->reason() );
		}

		$old       = $state();
		$old['at'] = time() - 7 * HOUR_IN_SECONDS;
		update_post_meta( $wc, DesignerStitchedRefresh::STATE, (string) wp_json_encode( $old ) );
		$refresh->request( $product );

		self::assertSame( DesignerStitchedRefresh::QUEUED, $state()['state'] );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'The dead job\'s draft is deleted.' );

		// The product leaves the shop while Gelato draws: the job ends and deletes its draft.
		$this->calls = array();
		$this->draft_answers( -1 );
		$refresh->run( $product, 1 );
		self::assertSame( DesignerStitchedRefresh::WAITING, $state()['state'] );
		$this->wpdb->update( Tables::name( $this->wpdb, Tables::DESIGNER_PRODUCTS ), array( 'status' => DesignerProductRepository::RETIRED ), array( 'id' => $product ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The test retires the product.
		$refresh->run( $product, 1 );

		self::assertSame( array( DesignerStitchedRefresh::FAILED, DesignerException::NOT_LIVE ), array( $state()['state'], $state()['error'] ) );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'Its draft is deleted.' );
	}

	public function test_only_a_draft_is_kept_and_deleted(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->draft_answers( 1, 'order' );
		$item = array(
			'ref'   => 'c1',
			'uid'   => 'apparel_product_gca_t-shirt_gsi_s_gco_black',
			'files' => array(
				array(
					'type' => 'front',
					'url'  => 'https://shop.example/print.png',
				),
			),
		);

		foreach ( array( GelatoException::FAILED => fn() => $this->api->create_draft( 'merchboard-1', array( $item ) ), GelatoException::INVALID => fn() => $this->api->delete_draft( 'draft-1' ) ) as $reason => $call ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			try {
				$call();
				self::fail( 'Not a draft: ' . $reason );
			} catch ( GelatoException $e ) {
				self::assertSame( $reason, $e->reason() );
			}
		}

		self::assertNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'An order is never deleted.' );

		foreach ( array( 'http://shop.example/print.png', 'https://shop.example/print.png' ) as $n => $url ) {
			$bad = $item;

			$bad['files'][0]['url']  = $url;
			$bad['files'][0]['type'] = 0 === $n ? 'front' : 'Front Area';

			try {
				$this->api->create_draft( 'merchboard-1', array( $bad ) );
				self::fail( 'Refused file.' );
			} catch ( GelatoException $e ) {
				self::assertSame( GelatoException::INVALID, $e->reason() );
			}
		}

		self::assertSame( array(), $this->order_calls_besides( array( 'POST /v4/orders', 'GET /v4/orders/draft-1' ) ) );
	}

	public function test_printed_products_and_posters_are_never_touched(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->draft_answers();
		[ $product, $version, $wc ] = $this->live();
		$refresh                    = $this->refresh();
		$before                     = (string) ( $this->products->version( $version )['files'] ?? '' );
		$base                       = $this->bases->find( (int) ( $this->products->product( $product )['base_id'] ?? 0 ) ) ?? self::fail( 'No base product.' );

		self::assertFalse( DesignerStitchedRefresh::embroidered( $base ) );
		self::assertSame( array(), array_values( array_filter( $refresh->overview(), static fn( array $row ): bool => $row['product'] === $product ) ), 'A printed product is not listed.' );

		try {
			$refresh->request( $product );
			self::fail( 'A printed product.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PREVIEW_UNAVAILABLE, $e->reason() );
		}

		$refresh->run_all();

		self::assertSame( array(), $this->queue->pending, '"Update all" leaves it alone.' );
		self::assertSame( '', DesignerStitchedRefresh::state( $wc )['state'] );
		self::assertSame( $before, (string) ( $this->products->version( $version )['files'] ?? '' ) );
		self::assertSame( array(), $this->order_calls_besides( array() ), 'No draft at all.' );

		// A poster's formats (or a side's own colours) are never embroidered by a draft either.
		[ $poster ] = $this->poster_submitted();
		$row        = $this->products->version( $poster ) ?? self::fail( 'No poster.' );

		self::assertSame( array(), GelatoStitchedPreviews::sides( $row, $this->bases->find( (int) $row['base_id'] ) ?? self::fail( 'No base product.' ) ) );
	}

	public function test_the_embroidery_images_tab_answers_with_result_codes(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->draft_answers();
		[ $product ] = $this->live( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$page        = new DesignerStitchedPage( $this->refresh(), $this->service( CreatorRepository::class ), $this->service( Logger::class ) );
		$decide      = static fn( int $id, string $action ): string => $page->decide(
			array(
				'product'  => 0 === $id ? 'all' : (string) $id,
				'do'       => $action,
				'_wpnonce' => wp_create_nonce( DesignerStitchedPage::nonce_action( $id ) ),
			)
		);

		self::assertStringContainsString( DesignerStitchedPage::RESULT_ARG . '=' . DesignerException::DESIGN_STALE, $decide( $product, 'revert' ), 'Nothing to undo.' );
		self::assertStringContainsString( DesignerStitchedPage::RESULT_ARG . '=queued', $decide( $product, 'fetch' ) );
		self::assertStringContainsString( DesignerStitchedPage::RESULT_ARG . '=' . DesignerException::DESIGN_BUSY, $decide( $product, 'fetch' ) );
		self::assertStringContainsString( DesignerStitchedPage::RESULT_ARG . '=queued_all', $decide( 0, 'all' ) );
		self::assertStringContainsString( DesignerStitchedPage::RESULT_ARG . '=error', $decide( $product, 'other' ) );

		foreach ( array( 'queued', 'queued_all', 'reverted', DesignerException::PREVIEW_UNAVAILABLE, DesignerException::DESIGN_BUSY, 'error' ) as $code ) {
			self::assertNotNull( DesignerStitchedPage::result_message( $code ), $code );
		}

		Settings::save( array_merge( Settings::all(), array( Settings::GELATO_STITCHED => false ) ) );
		delete_post_meta( (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 ), DesignerStitchedRefresh::STATE );
		self::assertStringContainsString( DesignerStitchedPage::RESULT_ARG . '=' . DesignerException::PREVIEW_UNAVAILABLE, $decide( $product, 'fetch' ), 'The switch stops it.' );
		Settings::save( array_merge( Settings::all(), array( Settings::GELATO_STITCHED => true ) ) );
	}

	public function test_an_embroidered_design_gets_gelato_s_stitched_images_before_it_can_be_approved(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->https();
		$this->draft_answers();
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$creates = count( array_filter( $this->calls, static fn( array $call ): bool => str_ends_with( $call[1], 'products:create-from-template' ) ) );
		$mockups = $this->stitched_mockups();
		$review  = new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} );

		$mockups->submitted( $version );

		self::assertSame( 'running', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( GelatoMockups::STITCHED_SIDE ), $this->task_sides( $version ) );

		try {
			$review->approve( $version );
			self::fail( 'Not while Gelato draws the embroidery.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::MOCKUPS_PENDING, $e->reason() );
		}

		$this->drain( $mockups );

		$after = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame(
			array( 'gelato', 'gelato', 'gelato', 'gelato' ),
			array( $after['front']['black'][ DesignerStitchedPhotos::BY ] ?? null, $after['front']['white'][ DesignerStitchedPhotos::BY ] ?? null, $after['_close-front']['black'][ DesignerStitchedPhotos::BY ] ?? null, $after['_close-front']['white'][ DesignerStitchedPhotos::BY ] ?? null )
		);
		self::assertSame( array( 200, 200 ), array( $after['front']['black']['width'], $after['front']['black']['height'] ) );
		self::assertNull( $this->files->path( (string) $before['front']['black']['file'] ), 'The drawn image is deleted.' );
		self::assertNull( $this->files->path( (string) $before['_close-front']['white']['file'] ), 'The drawn close-up too.' );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'The draft is deleted.' );
		self::assertSame( array(), $this->order_calls_besides( array( 'POST /v4/orders', 'GET /v4/orders/draft-1', 'DELETE /v4/orders/draft-1' ) ) );
		self::assertCount( $creates, array_filter( $this->calls, static fn( array $call ): bool => str_ends_with( $call[1], 'products:create-from-template' ) ), 'No product in the store.' );

		$review->approve( $version );
		self::assertSame( 'approved', $this->products->version( $version )['status'] ?? null );
	}

	public function test_a_failed_draft_keeps_the_drawn_images_is_deleted_and_can_be_made_again(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->https();
		$this->draft_answers( -1 );
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'];
		$mockups = $this->stitched_mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups, 60 );

		self::assertSame( 'failed', $this->products->version( $version )['mockup_state'] ?? null, 'Gelato never drew the images (40 looks).' );
		self::assertSame( $before, SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'] );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'The draft is deleted.' );
		self::assertCount( 1, array_filter( $this->notified, static fn( array $n ): bool => DesignerNotifications::MOCKUPS_FAILED === $n[0] ) );

		// "Make mockups again" starts a new draft.
		$this->calls = array();
		$this->draft_answers();
		( new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} ) )->restart_mockups( $version );
		$mockups->submitted( $version );

		self::assertSame( 'running', $this->products->version( $version )['mockup_state'] ?? null );
		$this->drain( $mockups );
		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 'gelato', SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups']['front']['black'][ DesignerStitchedPhotos::BY ] ?? null );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ) );
	}

	public function test_no_draft_is_made_for_a_printed_design(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->https();
		$this->draft_answers();
		$printed = $this->submitted();

		$this->stitched_mockups()->submitted( $printed );
		self::assertSame( array( GelatoMockups::TASK_SIDE ), $this->task_sides( $printed ), 'A printed design gets Gelato\'s product as before.' );

		$row  = $this->products->version( $printed ) ?? self::fail( 'No version.' );
		$base = $this->bases->find( (int) $row['base_id'] ) ?? self::fail( 'No base product.' );

		self::assertSame( array(), GelatoStitchedPreviews::sides( $row, $base ), 'A printed side is never embroidered by a draft.' );
		self::assertSame( array(), $this->order_calls_besides( array() ), 'No draft at all.' );
	}

	public function test_an_embroidered_design_makes_no_draft_while_the_switch_is_off(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->https();
		$this->draft_answers();
		Settings::save( array_merge( Settings::all(), array( Settings::GELATO_STITCHED => false ) ) );
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$calls   = count( $this->calls );

		$this->stitched_mockups()->submitted( $version );

		self::assertSame( 'none', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array(), $this->queue->pending );
		self::assertCount( $calls, $this->calls, 'Nothing is sent to Gelato.' );
	}

	public function test_the_creator_sees_gelato_s_stitched_embroidery_before_sending_and_the_draft_is_deleted(): void {
		$this->account->set( self::KEY, self::STORE );
		$this->https();
		$this->draft_answers();
		$version = $this->submitted( array( 'ImageFront' => 'gelato' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$mockups = $this->stitched_mockups();
		$base    = $this->bases->find( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) ) ?? self::fail( 'No base product.' );
		$creates = count( array_filter( $this->calls, static fn( array $call ): bool => str_ends_with( $call[1], 'products:create-from-template' ) ) );

		self::assertSame( array( 'front' ), $mockups->stitched_sides( $base ), 'The dashboard shows Gelato\'s photos, not the drawing.' );

		$mockups->start_preview( $version );

		$drafts = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && GelatoApi::ORDERS . '/v4/orders' === $call[1] ) );
		$body   = (array) json_decode( (string) ( $drafts[0][2]['body'] ?? '' ), true );

		self::assertCount( 1, $drafts, 'One draft.' );
		self::assertSame( 'draft', $body['orderType'] ?? null );
		self::assertContains( array( GelatoStitchedPreviews::DELETE_HOOK, array( 'draft-1' ) ), array_map( static fn( array $job ): array => array( $job['hook'], $job['args'] ), $this->queue->pending ), 'Deleted later also when nobody looks again.' );
		self::assertCount( 1, is_array( $body['items'] ?? null ) ? $body['items'] : array(), 'The first colour only.' );
		self::assertSame( 'pending', $mockups->preview( $version )['status'], 'Gelato is still drawing.' );

		$preview = $mockups->preview( $version );

		self::assertSame( 'done', $preview['status'] );
		self::assertSame( array( 'front', 'front' ), array_column( $preview['images'], 'side' ), 'The stitched product and the stitched embroidery alone.' );
		self::assertSame( array( 'black', 'black' ), array_column( $preview['images'], 'color' ) );
		self::assertStringStartsWith( 'data:image/png;base64,', $preview['images'][0]['url'] );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'The draft is deleted at once.' );
		self::assertSame( array(), $this->order_calls_besides( array( 'POST /v4/orders', 'GET /v4/orders/draft-1', 'DELETE /v4/orders/draft-1' ) ) );
		self::assertCount( $creates, array_filter( $this->calls, static fn( array $call ): bool => str_ends_with( $call[1], 'products:create-from-template' ) ), 'No hidden product in the store.' );
		self::assertSame( 'none', $mockups->preview( $version )['status'], 'Nothing is left to look at.' );

		// A preview Gelato never draws is given up, and its draft deleted.
		$this->calls = array();
		$this->draft_answers( -1 );
		$mockups->start_preview( $version );
		$map            = (array) get_transient( 'merchboard_gelato_preview_' . $version );
		$map['started'] = time() - 601;
		set_transient( 'merchboard_gelato_preview_' . $version, $map, HOUR_IN_SECONDS );

		self::assertSame( 'failed', $mockups->preview( $version )['status'] );
		self::assertNotNull( $this->call( 'DELETE', GelatoApi::ORDERS . '/v4/orders/draft-1' ), 'Also a late draft is deleted.' );

		// With the switch off the browser draws the embroidery again.
		Settings::save( array_merge( Settings::all(), array( Settings::GELATO_STITCHED => false ) ) );
		self::assertSame( array(), $mockups->stitched_sides( $base ) );
	}

	/**
	 * Gelato's mockups with the stitched images of an embroidered design (phase 69).
	 */
	private function stitched_mockups(): GelatoMockups {
		return new GelatoMockups( $this->wpdb, $this->products, $this->bases, $this->api, new ProviderTaskRepository( $this->wpdb ), $this->files, $this->queue, $this->service( Logger::class ), $this->stitched_previews() );
	}

	/**
	 * REST URLs (the signed print files) as https, as Gelato requires.
	 */
	private function https(): void {
		if ( null === $this->https ) {
			$this->https = static fn( string $url ): string => set_url_scheme( $url, 'https' );
			add_filter( 'rest_url', $this->https );
		}
	}

	/**
	 * Gelato's stitched images of live products (ADR-128).
	 */
	private function refresh(): DesignerStitchedRefresh {
		$guard  = $this->guard ?? self::fail( 'No live product.' );
		$writer = $this->writer ?? self::fail( 'No live product.' );

		return new DesignerStitchedRefresh( $this->wpdb, $this->products, $this->bases, $this->stitched_previews(), $this->files, new DesignerMedia( $this->files ), $guard, $writer, $this->service( AuditTrail::class ), $this->queue, $this->service( Logger::class ) );
	}

	/**
	 * Gelato's draft orders.
	 */
	private function stitched_previews(): GelatoStitchedPreviews {
		return new GelatoStitchedPreviews( $this->api, $this->bases, $this->files, $this->queue, $this->service( Logger::class ) );
	}

	/**
	 * Runs the stitched images' jobs (other jobs are dropped).
	 *
	 * @param DesignerStitchedRefresh $refresh The service.
	 */
	private function drain_stitched( DesignerStitchedRefresh $refresh ): void {
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $refresh ): void {
				if ( DesignerStitchedRefresh::HOOK === $hook ) {
					$refresh->run( $args[0] ?? 0, $args[1] ?? 1 );
				}
			},
			100
		);
	}

	/**
	 * A design approved and put in the shop with a recording writer; the
	 * print file URLs are https, as Gelato requires.
	 *
	 * @phpstan-param list<string> $sides
	 *
	 * @param array<string, string> $packs Embroidery pack by side.
	 * @param string[]              $sides The sides with the design.
	 * @return array{0: int, 1: int, 2: int} Designer product, live version and shop product.
	 */
	private function live( array $packs = array(), array $sides = array( 'front' ) ): array {
		$this->https();

		$version      = $this->submitted( $packs, SubmissionFiles::CLOSE_SIZE, $sides );
		$product      = (int) ( $this->products->version( $version )['design_product_id'] ?? 0 );
		$this->posts  = new ProductPosts( $this->wpdb );
		$this->guard  = new DesignerProductGuard( $this->wpdb, $this->service( ProtectedProductMeta::class ), new RecordingLogger() );
		$this->writer = new RecordingDesignerWriter( $this->guard, $this->posts );
		$apply        = new DesignerApply(
			$this->wpdb,
			$this->products,
			$this->bases,
			$this->service( CreatorRepository::class ),
			new CreatorCategoryRepository( $this->wpdb ),
			$this->writer,
			new DesignerMedia( $this->files ),
			static fn(): array => array(),
			$this->service( AuditTrail::class ),
			$this->service( Transaction::class ),
			$this->service( Logger::class ),
			2,
			static function (): void {},
			function ( int $again ): void {
				$this->queue->enqueue( DesignerApply::HOOK, array( $again ), 30 );
			}
		);

		$this->apply = $apply;
		( new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static fn( int $approved ) => $apply->run( $approved ) ) )->approve( $version );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $apply ): void {
				if ( DesignerApply::HOOK === $hook ) {
					$apply->run( $args[0] ?? 0 );
				}
			}
		);

		$wc = (int) ( $this->products->product( $product )['wc_product_id'] ?? 0 );
		self::assertGreaterThan( 0, $wc, 'In the shop.' );
		self::assertSame( $version, (int) ( $this->products->live( $product )['id'] ?? 0 ) );

		return array( $product, $version, $wc );
	}

	/**
	 * Gelato's order API with the draft `draft-1` of the items last sent (a
	 * black and a white item before any): its images, named by item, after
	 * `$reads` reads (never with -1); a DELETE removes it. `$type` is the
	 * order type Gelato answers; the items `$flat_only` get no product
	 * image.
	 *
	 * @phpstan-param list<string> $flat_only
	 *
	 * @param int      $reads     Reads before the images are there.
	 * @param string   $type      Order type.
	 * @param string[] $flat_only Item references with only the flat image.
	 */
	private function draft_answers( int $reads = 1, string $type = 'draft', array $flat_only = array() ): void {
		$count   = 0;
		$deleted = false;
		$order   = static fn( array $items ): array => self::answer(
			200,
			array(
				'id'                => 'draft-1',
				'orderType'         => $type,
				'fulfillmentStatus' => 'draft' === $type ? 'draft' : 'created',
				'items'             => $items,
			)
		);

		$this->answers[ GelatoApi::ORDERS . '/v4/orders' ]         = static fn(): array => $order( array() );
		$this->answers[ GelatoApi::ORDERS . '/v4/orders/draft-1' ] = function () use ( &$count, &$deleted, $reads, $order, $flat_only ): array {
			$last = end( $this->calls );

			if ( $deleted ) {
				return self::answer( 404, array( 'message' => 'Order not found' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}

			if ( is_array( $last ) && 'DELETE' === $last[0] ) {
				$deleted = true;

				return self::answer( 200, array() );
			}

			$ready = $reads >= 0 && ++$count > $reads;
			$items = array();
			$posts = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && GelatoApi::ORDERS . '/v4/orders' === $call[1] ) );
			$sent  = json_decode( (string) ( end( $posts )[2]['body'] ?? '' ), true );
			$refs  = is_array( $sent ) && is_array( $sent['items'] ?? null ) ? array_column( $sent['items'], 'itemReferenceId' ) : array( 'c1', 'c2' );

			foreach ( $refs as $ref ) {
				$previews = array(
					array(
						'type' => 'preview_default',
						'url'  => 'https://cdn.example/stitched-' . $ref . '.png',
					),
					array(
						'type' => 'preview_flat',
						'url'  => 'https://cdn.example/flat-' . $ref . '.png',
					),
					array(
						'type' => 'preview_thumbnail',
						'url'  => 'https://cdn.example/thumb-' . $ref . '.png',
					),
				);
				$items[]  = array(
					'itemReferenceId' => $ref,
					'previews'        => $ready ? ( in_array( $ref, $flat_only, true ) ? array_slice( $previews, 1 ) : $previews ) : array(),
				);
			}

			return $order( $items );
		};

		foreach ( array( 'c1', 'c2', 'c3', 'c4' ) as $ref ) {
			$this->answers[ 'https://cdn.example/stitched-' . $ref . '.png' ] = self::file( AlertImagesTest::png( 400, 400 ) );
			$this->answers[ 'https://cdn.example/flat-' . $ref . '.png' ]     = self::file( AlertImagesTest::png( 300, 200 ) );
		}
	}

	/**
	 * The calls to Gelato's order API other than the allowed ones
	 * (`METHOD /path`).
	 *
	 * @phpstan-param list<string> $allowed
	 *
	 * @param string[] $allowed Allowed calls.
	 * @return list<string>
	 */
	private function order_calls_besides( array $allowed ): array {
		$other = array();

		foreach ( $this->calls as [ $method, $url ] ) {
			if ( str_starts_with( $url, GelatoApi::ORDERS ) && ! in_array( $method . ' ' . substr( $url, strlen( GelatoApi::ORDERS ) ), $allowed, true ) ) {
				$other[] = $method . ' ' . $url;
			}
		}

		return $other;
	}

	/**
	 * How many audit rows have an action.
	 *
	 * @param string $action Action.
	 */
	private function audited( string $action ): int {
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', Tables::name( $this->wpdb, Tables::AUDIT_LOG ), $action ) );
	}

	public function test_a_close_up_has_its_exact_size(): void {
		$this->account->set( self::KEY, self::STORE );

		try {
			$this->submitted( array( 'ImageFront' => 'gelato' ), 1000 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			self::fail( 'A close-up of another size.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::SUBMISSION_FILE, $e->reason() );
		}
	}

	public function test_nothing_is_sent_to_gelato_while_it_is_switched_off(): void {
		$this->account->set( self::KEY, self::STORE );
		$version = $this->submitted();
		Settings::save( array_merge( Settings::all(), array( Settings::GELATO_ENABLED => false ) ) );
		$before = count( $this->calls );

		$this->mockups()->submitted( $version );

		self::assertSame( 'none', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array(), $this->queue->pending );
		self::assertCount( $before, $this->calls );
	}

	/**
	 * Picks template tpl-1 (black and white, S and M, front and back) at
	 * 149,95 and runs its import.
	 *
	 * @param array<string, string> $packs Embroidery pack by side.
	 */
	private function import( array $packs = array() ): int {
		$catalog = $this->catalog();
		$id      = $catalog->create(
			'gelato',
			'tpl-1',
			array(
				'colors'     => array( 'Black', 'White' ),
				'sizes'      => array( 'S', 'M' ),
				'sides'      => array( 'ImageFront', 'ImageBack' ),
				'packs'      => $packs,
				'base_price' => '149,95',
			)
		);

		$this->drain_import( $catalog );

		return $id;
	}

	/**
	 * The Fine Art Poster's variants (tests/Fixtures): id, orientation, size,
	 * print width and height in mm, placeholder, print area, productUid.
	 *
	 * @return list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: string, 6: string, 7: string}>
	 */
	private function poster_rows(): array {
		return require dirname( __DIR__, 2 ) . '/Fixtures/gelato-fine-art-poster.php';
	}

	/**
	 * Gelato's Fine Art Poster template tpl-poster, the renders of its format
	 * groups (a poster on a light wall, with the first marker on the marker
	 * renders) and every format's finished size: 4 mm less per edge. With
	 * `$scenes` each render has two images as on stg 2026-11-21: the poster
	 * small on a wall (the template's main scene) and the flat poster.
	 *
	 * @param bool $scenes Whether each render has an environment photo first.
	 */
	private function poster_answers( bool $scenes = false ): void {
		$variants = array();

		foreach ( $this->poster_rows() as [ $id, $orientation, $size, $width, $height, $placeholder, $area, $uid ] ) {
			// A finished size is kept 30 days: each test asks Gelato afresh.
			delete_transient( 'merchboard_gelato_dim_' . md5( $uid ) );

			$variants[] = array(
				'id'                => $id,
				'title'             => $size . ' - ' . $orientation,
				'productUid'        => $uid,
				'variantOptions'    => array(
					array(
						'name'  => 'Orientation',
						'value' => $orientation,
					),
					array(
						'name'  => 'Size',
						'value' => $size,
					),
				),
				'imagePlaceholders' => array(
					array(
						'name'      => $placeholder,
						'printArea' => $area,
						'width'     => $width,
						'height'    => $height,
					),
				),
			);

			$this->answers[ GelatoApi::PRODUCTS . '/v3/products/' . rawurlencode( $uid ) ] = self::answer(
				200,
				array(
					'productUid' => $uid,
					'dimensions' => array(
						'Width'  => array(
							'value'       => $width - 8,
							'measureUnit' => 'mm',
						),
						'Height' => array(
							'value'       => $height - 8,
							'measureUnit' => 'mm',
						),
					),
				)
			);
		}

		$this->answers[ self::API . '/templates/tpl-poster' ] = self::answer(
			200,
			array(
				'id'       => 'tpl-poster',
				'title'    => 'Fine Art Poster',
				'variants' => $variants,
			)
		);
		// Each render is its own product: "… (marker@g3)" becomes gp-marker-g3.
		$this->answers[ self::STORE_API . '/products:create-from-template' ] = static function ( array $args ): array {
			$title = (string) ( json_decode( (string) ( $args['body'] ?? '' ), true )['title'] ?? '' );

			return self::answer(
				200,
				array(
					'id'     => 1 === preg_match( '/\((marker|blank)@(g\d+)\)$/', $title, $match ) ? 'gp-' . $match[1] . '-' . $match[2] : 'gp-1',
					'status' => 'created',
				)
			);
		};

		foreach ( range( 1, 22 ) as $group ) {
			foreach ( array( 'marker', 'blank' ) as $kind ) {
				$id = 'gp-' . $kind . '-g' . $group;

				$this->answers[ self::STORE_API . '/products/' . $id ] = $scenes ? self::images( $id, array( 'https://cdn.example/room-' . $kind . '.png', 'https://cdn.example/poster-' . $kind . '.png' ) ) : self::product( $id, 'https://cdn.example/poster-' . $kind . '.png' );
			}
		}

		$poster = array( 50, 30, 100, 140, array( 250, 250, 250 ) );
		$small  = array( 70, 40, 60, 84, array( 250, 250, 250 ) );

		$this->answers['https://cdn.example/room-blank.png']  = self::file( Photo::png( 200, 200, array( 210, 205, 200 ), array( $small ) ) );
		$this->answers['https://cdn.example/room-marker.png'] = self::file( Photo::png( 200, 200, array( 210, 205, 200 ), array( $small, array( 72, 42, 56, 80, array( 235, 15, 230 ) ) ) ) );

		$this->answers['https://cdn.example/poster-blank.png']  = self::file( Photo::png( 200, 200, array( 200, 190, 180 ), array( $poster ) ) );
		$this->answers['https://cdn.example/poster-marker.png'] = self::file( Photo::png( 200, 200, array( 200, 190, 180 ), array( $poster, array( 55, 35, 90, 130, array( 235, 15, 230 ) ) ) ) );
	}

	/**
	 * Runs the queued import rounds.
	 *
	 * @param CatalogImport $catalog The import.
	 * @param int           $limit   Most rounds.
	 */
	private function drain_import( CatalogImport $catalog, int $limit = 60 ): void {
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $catalog ): void {
				$catalog->run( $args[0] ?? 0 );
			},
			$limit
		);
	}

	/**
	 * The catalog import.
	 */
	private function catalog(): CatalogImport {
		return new CatalogImport( $this->wpdb, $this->bases, $this->base_service(), $this->files, $this->queue, $this->service( Logger::class ), 2, self::ASSETS, null, new GelatoCatalog( $this->api ) );
	}

	/**
	 * The base product service.
	 */
	private function base_service(): BaseProductService {
		return new BaseProductService( $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
	}

	/**
	 * An active Gelato base product with a submitted design (black and white).
	 *
	 * @phpstan-param list<string> $sides
	 *
	 * @param array<string, string> $packs Embroidery pack by side; such a design sends close-ups.
	 * @param int                   $close Width and height of the close-ups.
	 * @param string[]              $sides The sides with the design (front, back).
	 * @return int The pending version.
	 */
	private function submitted( array $packs = array(), int $close = SubmissionFiles::CLOSE_SIZE, array $sides = array( 'front' ) ): int {
		$base = $this->import( $packs );

		if ( in_array( 'back', $sides, true ) ) {
			$this->add_back( $base, $packs['ImageBack'] ?? '' );
		}

		$this->base_service()->set_active( $base, true );

		$user        = $this->create_user( 'gelato-creator' );
		$creator     = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $user );
		$drafts      = new DesignerDrafts( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->files );
		$submissions = new DesignerSubmissions( $this->products, $this->bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2 );
		$product     = $drafts->create( $creator, $base );

		$drafts->save(
			$creator,
			$product,
			array(
				'title'        => 'Stream tee',
				'description'  => '',
				'colors'       => array( 'black', 'white' ),
				'sizes'        => array( 'S', 'M' ),
				'profit_kind'  => 'percent',
				'profit_value' => '20',
				'design'       => array(
					'version' => 1,
					'sides'   => array_fill_keys(
						$sides,
						array(
							array(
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
							),
						)
					),
				),
			),
			new DesignValidator( static fn(): bool => false, array() )
		);

		foreach ( $sides as $side ) {
			// 30 × 40 mm at 300 dpi.
			$submissions->attach( $creator, $product, 'print:' . $side, AlertImagesTest::upload( AlertImagesTest::png( 354, 472 ), 'print.png' ) );

			foreach ( array( 'black', 'white' ) as $color ) {
				$submissions->attach( $creator, $product, 'mockup:' . $side . ':' . $color, AlertImagesTest::upload( AlertImagesTest::png( 200, 200 ), 'mockup.png' ) );

				if ( array() !== $packs ) {
					$submissions->attach( $creator, $product, 'mockup:_close-' . $side . ':' . $color, AlertImagesTest::upload( AlertImagesTest::png( $close, $close ), 'close.png' ) );
				}
			}
		}

		$submissions->submit( $creator, $product );

		return (int) ( $this->products->pending( $product )['id'] ?? 0 );
	}

	/**
	 * Adds the back (ImageBack) to an imported tpl-1 like its front: the
	 * import keeps the side Gelato's preview shows.
	 *
	 * @param int    $id   Base product.
	 * @param string $pack The back's embroidery pack ('' for print).
	 */
	private function add_back( int $id, string $pack ): void {
		$base  = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$front = $base->views[0];
		$side  = static fn( string $key, string $name, array $more ): array => array_merge(
			array(
				'key'       => $key,
				'name'      => $name,
				'x'         => (string) $front->area['x'],
				'y'         => (string) $front->area['y'],
				'width'     => (string) $front->area['width'],
				'height'    => (string) $front->area['height'],
				'width_mm'  => (string) $front->width_mm,
				'height_mm' => (string) $front->height_mm,
				'dpi'       => (string) $front->dpi,
				'remove'    => false,
				'clear'     => array(),
				'uploads'   => array(),
			),
			$more
		);

		$this->base_service()->save(
			$id,
			array(
				'name'        => $base->name,
				'description' => '',
				'base_price'  => '149,95',
				'category_id' => '0',
				'colors'      => implode(
					'
',
					array_map( static fn( array $color ): string => $color['name'] . ' ' . $color['hex'], $base->colors )
				),
				'sizes'       => 'S, M',
			),
			array(
				$side( $front->key, $front->name, array() ),
				$side(
					'',
					'Back',
					array(
						'thread_pack' => $pack,
						'uploads'     => array( 'background' => AlertImagesTest::upload( AlertImagesTest::png( $front->width, $front->height ), 'back.png' ) ),
					)
				),
			)
		);

		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );
		$this->bases->set_provider(
			$id,
			'gelato',
			'tpl-1',
			(string) wp_json_encode( array_merge( array_diff_key( $provider, array_flip( array( 'source', 'ref' ) ) ), array( 'placements' => array_merge( $provider['placements'], array( 'back' => 'ImageBack' ) ) ) ) )
		);
		self::assertSame( array( 'front', 'back' ), array_map( static fn( BaseView $view ): string => $view->key, ( $this->bases->find( $id ) ?? self::fail( 'No base product.' ) )->views ) );
	}

	/**
	 * A tee from tpl-1 made into a poster's format sides (ADR-115): the front
	 * is black's only, the back white's (think Vertical and Horizontal), each
	 * for S (30 × 40 mm) and M (31 × 40 mm), with Gelato's room photo as image
	 * 0 beside the flat image 1 (ADR-117); and a submitted design on both.
	 *
	 * @param array<string, mixed> $extra Provider data besides, e.g. thumbnails and the choice of images (ADR-119).
	 * @param bool                 $send  Whether the design is sent; else the draft is returned.
	 * @return array{0: int, 1: array<string, array<string, array<string, mixed>>>} The pending version (or the draft) and its mockups.
	 */
	private function poster_submitted( array $extra = array(), bool $send = true ): array {
		$id    = $this->import();
		$base  = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$front = $base->views[0];
		// The import keeps the side Gelato's preview shows; the back is added like it.
		$side = static fn( string $key, string $name, string $color, array $uploads ): array => array(
			'key'       => $key,
			'name'      => $name,
			'x'         => (string) $front->area['x'],
			'y'         => (string) $front->area['y'],
			'width'     => (string) $front->area['width'],
			'height'    => (string) $front->area['height'],
			'width_mm'  => '31',
			'height_mm' => '40',
			'dpi'       => '100',
			'remove'    => false,
			'clear'     => array(),
			'uploads'   => $uploads,
			'colors'    => array( $color ),
			'formats'   => array(
				'S' => array(
					'width_mm'  => 30,
					'height_mm' => 40,
				),
				'M' => array(
					'width_mm'  => 31,
					'height_mm' => 40,
				),
			),
		);

		$this->base_service()->save(
			$id,
			array(
				'name'        => $base->name,
				'description' => '',
				'base_price'  => '149,95',
				'category_id' => '0',
				'colors'      => implode( "\n", array_map( static fn( array $color ): string => $color['name'] . ' ' . $color['hex'], $base->colors ) ),
				'sizes'       => 'S, M',
			),
			array(
				$side( $front->key, $front->name, 'black', array() ),
				$side( '', 'Back', 'white', array( 'background' => AlertImagesTest::upload( AlertImagesTest::png( $front->width, $front->height ), 'back.png' ) ) ),
			)
		);
		$this->base_service()->set_active( $id, true );

		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );
		$this->bases->set_provider(
			$id,
			'gelato',
			'tpl-1',
			(string) wp_json_encode(
				array(
					'placements' => array_merge( $provider['placements'], array( 'back' => 'ImageBack' ) ),
					'variants'   => $provider['variants'],
					'slots'      => array(
						'front' => '1',
						'back'  => '1',
					),
					'scenes'     => array(
						'front' => array( 0 ),
						'back'  => array( 0 ),
					),
				) + $extra
			)
		);

		// Each side's product: "gp-scene-1", "gp-scene-2" … with the room first and the flat image second.
		$made = 0;

		$this->answers[ self::STORE_API . '/products:create-from-template' ] = static function () use ( &$made ): array {
			return self::answer(
				200,
				array(
					'id'     => 'gp-scene-' . ( ++$made ),
					'status' => 'created',
				)
			);
		};

		foreach ( array( 1, 2 ) as $n ) {
			$this->answers[ self::STORE_API . '/products/gp-scene-' . $n ] = self::images( 'gp-scene-' . $n, array( 'https://cdn.example/room-' . $n . '.png', 'https://cdn.example/flat-' . $n . '.png' ) );
			$this->answers[ 'https://cdn.example/room-' . $n . '.png' ]    = self::file( AlertImagesTest::png( 330, 330 ) );
			$this->answers[ 'https://cdn.example/flat-' . $n . '.png' ]    = self::file( AlertImagesTest::png( 300, 300 ) );
		}

		$base        = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$user        = $this->create_user( 'poster-creator' );
		$creator     = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $user );
		$drafts      = new DesignerDrafts( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->files );
		$submissions = new DesignerSubmissions( $this->products, $this->bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2 );
		$product     = $drafts->create( $creator, $id );
		$rectangle   = array(
			'type'        => 'rect',
			'id'          => 'r1',
			'x'           => 5,
			'y'           => 5,
			'width'       => 10,
			'height'      => 10,
			'angle'       => 0,
			'scaleX'      => 1,
			'scaleY'      => 1,
			'opacity'     => 1,
			'fill'        => '#00ff00',
			'strokeWidth' => 0,
			'radius'      => 0,
		);

		$drafts->save(
			$creator,
			$product,
			array(
				'title'        => 'Poster',
				'description'  => '',
				'colors'       => array( 'black', 'white' ),
				'sizes'        => array( 'S', 'M' ),
				'profit_kind'  => 'percent',
				'profit_value' => '20',
				'design'       => array(
					'version' => 1,
					'sides'   => array(
						'front' => array( $rectangle ),
						'back'  => array( $rectangle ),
					),
				),
			),
			new DesignValidator( static fn(): bool => false, array() )
		);

		foreach ( $base->views as $view ) {
			[ $width, $height ]      = $view->print_pixels();
			[ $mockup_w, $mockup_h ] = $view->mockup_size();
			$color                   = $view->colors[0] ?? '';

			$submissions->attach( $creator, $product, 'print:' . $view->key, AlertImagesTest::upload( AlertImagesTest::png( $width, $height ), 'print.png' ) );
			$submissions->attach( $creator, $product, 'mockup:' . $view->key . ':' . $color, AlertImagesTest::upload( AlertImagesTest::png( $mockup_w, $mockup_h ), 'mockup.png' ) );
		}

		if ( ! $send ) {
			$draft = (int) ( $this->products->draft( $product )['id'] ?? 0 );

			return array( $draft, SubmissionFiles::decode( $this->products->version( $draft )['files'] ?? null )['mockups'] );
		}

		$submissions->submit( $creator, $product );
		$version = (int) ( $this->products->pending( $product )['id'] ?? 0 );

		return array( $version, SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups'] );
	}

	/**
	 * The sides of a version's Gelato tasks, sorted.
	 *
	 * @param int $version Version.
	 * @return list<string>
	 */
	private function task_sides( int $version ): array {
		$sides = array_map( static fn( array $task ): string => (string) $task['side'], ( new ProviderTaskRepository( $this->wpdb ) )->for_version( $version ) );
		sort( $sides );

		return $sides;
	}

	/**
	 * The mockup service.
	 */
	private function mockups(): GelatoMockups {
		return new GelatoMockups( $this->wpdb, $this->products, $this->bases, $this->api, new ProviderTaskRepository( $this->wpdb ), $this->files, $this->queue, $this->service( Logger::class ) );
	}

	/**
	 * Runs the queued jobs.
	 *
	 * @param GelatoMockups $mockups The service.
	 * @param int           $rounds  Rounds at most.
	 */
	private function drain( GelatoMockups $mockups, int $rounds = 20 ): void {
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $mockups ): void {
				$mockups->run( $args[0] ?? 0 );
			},
			$rounds
		);
	}

	/**
	 * The first call of a method and URL.
	 *
	 * @param string $method Method.
	 * @param string $url    URL.
	 * @return array{0: string, 1: string, 2: array<string, mixed>}|null
	 */
	private function call( string $method, string $url ): ?array {
		foreach ( $this->calls as $call ) {
			if ( $method === $call[0] && $url === $call[1] ) {
				return $call;
			}
		}

		return null;
	}

	/**
	 * Gelato's template tpl-1, the product made from it and the images.
	 */
	private function gelato_answers(): void {
		$polls   = 0;
		$variant = static fn( string $id, string $color, string $size ): array => array(
			'id'                => $id,
			'title'             => $color . ' ' . $size,
			'productUid'        => 'apparel_product_gca_t-shirt_gsc_crewneck_gcu_unisex_gqa_classic_gsi_' . strtolower( $size ) . '_gco_' . strtolower( $color ),
			// The template author's own option names; the catalog's productUid wins.
			'variantOptions'    => array(
				array(
					'name'  => 'Color',
					'value' => 'Black' === $color ? 'Sort' : 'Hvid',
				),
				array(
					'name'  => 'Size',
					'value' => $size,
				),
			),
			'imagePlaceholders' => array(
				array(
					'name'      => 'ImageFront',
					'printArea' => 'front',
					'width'     => 30,
					'height'    => 40,
				),
				array(
					'name'      => 'ImageBack',
					'printArea' => 'back',
					'width'     => 30,
					'height'    => 40,
				),
			),
		);
		$product = self::product( ... );
		$shirt   = self::shirt( ... );
		$black   = array( 35, 35, 35 );

		$this->answers = array(
			self::API . '/templates/tpl-1'               => self::answer(
				200,
				array(
					'id'           => 'tpl-1',
					'templateName' => 'Tee template',
					'title'        => 'Classic tee',
					'description'  => '<p>Soft cotton.</p>',
					'previewUrl'   => 'https://cdn.example/gelato-preview.png',
					'variants'     => array( $variant( 'tv-b-s', 'Black', 'S' ), $variant( 'tv-b-m', 'Black', 'M' ), $variant( 'tv-w-s', 'White', 'S' ), $variant( 'tv-w-m', 'White', 'M' ) ),
				)
			),
			// The import's products (one per colour and the marker one), and then the design's.
			self::API . '/stores/' . self::STORE . '/products:create-from-template' => static function ( array $args ): array {
				$title = (string) ( json_decode( (string) ( $args['body'] ?? '' ), true )['title'] ?? '' );
				$id    = 1 === preg_match( '/\(([a-z]+)(?::([a-z]+))?\)$/', $title, $match ) ? 'gp-' . $match[1] . ( isset( $match[2] ) ? '-' . $match[2] : '' ) : 'gp-1';

				return self::answer(
					200,
					array(
						'id'     => $id,
						'status' => 'created',
					)
				);
			},
			self::STORE_API . '/products/gp-blank-black' => self::product( 'gp-blank-black', 'https://cdn.example/blank-b-front.png' ),
			self::STORE_API . '/products/gp-blank-white' => self::product( 'gp-blank-white', 'https://cdn.example/blank-w-front.png' ),
			self::STORE_API . '/products/gp-marker'      => self::product( 'gp-marker', 'https://cdn.example/marker-front.png' ),
			'https://cdn.example/blank-b-front.png'      => $shirt( $black ),
			'https://cdn.example/blank-b-back.png'       => $shirt( $black, array( array( 90, 40, 10, 10, array( 200, 200, 200 ) ) ) ),
			'https://cdn.example/blank-w-front.png'      => $shirt( array( 250, 250, 250 ) ),
			'https://cdn.example/blank-w-back.png'       => $shirt( array( 250, 250, 250 ) ),
			'https://cdn.example/marker-front.png'       => $shirt( $black, array( array( 70, 50, 60, 80, array( 235, 15, 230 ) ) ) ),
			'https://cdn.example/marker-back.png'        => $shirt( $black, array( array( 90, 40, 10, 10, array( 200, 200, 200 ) ), array( 80, 60, 45, 60, array( 10, 225, 235 ) ) ) ),
			self::STORE_API . '/products/gp-1'           => static function () use ( &$polls, $product ): array {
				++$polls;

				return 1 === $polls
					? self::answer(
						200,
						array(
							'id'     => 'gp-1',
							'status' => 'publishing',
						)
					)
					: $product( 'gp-1', 'https://cdn.example/gelato-black.png' );
			},
			'https://cdn.example/gelato-black.png'       => self::file( AlertImagesTest::png( 320, 320 ) ),
			'https://cdn.example/gelato-black-back.png'  => self::file( AlertImagesTest::png( 310, 310 ) ),
			'https://cdn.example/gelato-white.png'       => self::file( AlertImagesTest::png( 300, 300 ) ),
		);
	}

	/**
	 * An active product of the store as Gelato's reference shows it: one preview.
	 *
	 * @param string $id      Product.
	 * @param string $preview Preview URL.
	 * @return array<string, mixed>
	 */
	private static function product( string $id, string $preview ): array {
		return self::answer(
			200,
			array(
				'id'            => $id,
				'status'        => 'active',
				'previewUrl'    => $preview,
				'productImages' => array(),
				'variants'      => array(
					array(
						'id'    => 'v-' . $id,
						'title' => 'Variant',
					),
				),
			)
		);
	}

	/**
	 * An active product with its images in order, the first tied to its one variant.
	 *
	 * @phpstan-param list<string> $images
	 *
	 * @param string   $id     Product.
	 * @param string[] $images Image URLs.
	 * @return array<string, mixed>
	 */
	private static function images( string $id, array $images ): array {
		return self::answer(
			200,
			array(
				'id'            => $id,
				'status'        => 'active',
				'previewUrl'    => $images[0] ?? '',
				'productImages' => array_map(
					static fn( string $url, int $index ): array => array(
						'fileUrl'           => $url,
						'isPrimary'         => 0 === $index,
						'productVariantIds' => 0 === $index ? array( 'v-' . $id ) : array(),
					),
					$images,
					array_keys( $images )
				),
				'variants'      => array(
					array(
						'id'    => 'v-' . $id,
						'title' => 'Variant',
					),
				),
			)
		);
	}

	/**
	 * A render of a shirt in a light studio, with markers or prints on it.
	 *
	 * @param array{0: int, 1: int, 2: int}                                                 $color  The shirt.
	 * @param list<array{0: int, 1: int, 2: int, 3: int, 4: array{0: int, 1: int, 2: int}}> $marker Rectangles on it.
	 * @return array<string, mixed>
	 */
	private static function shirt( array $color, array $marker = array() ): array {
		return self::file( Photo::png( 200, 200, array( 240, 240, 240 ), array_merge( array( array( 40, 30, 120, 150, $color ) ), $marker ) ) );
	}

	/**
	 * A JSON answer.
	 *
	 * @param int                   $status  Status.
	 * @param array<mixed>          $body    Body (an object or, like the catalogs, a list).
	 * @param array<string, string> $headers Headers.
	 * @return array<string, mixed>
	 */
	private static function answer( int $status, array $body, array $headers = array() ): array {
		return array(
			'response' => array( 'code' => $status ),
			'headers'  => $headers,
			'body'     => (string) wp_json_encode( $body ),
		);
	}

	/**
	 * A file answer.
	 *
	 * @param string $bytes Bytes.
	 * @return array<string, mixed>
	 */
	private static function file( string $bytes ): array {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
			'body'     => $bytes,
		);
	}
}
