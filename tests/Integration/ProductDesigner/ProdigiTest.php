<?php
/**
 * Prodigi as catalogue and mockups, with a fake HTTP whose answers follow
 * Prodigi's OpenAPI file and its real answers of 2026-11-28 (ADR-084, phase 62).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use DateTimeZone;
use DateTimeImmutable;
use MerchBoard\Core\Database\NamedLock;
use MerchBoard\Modules\ProductDesigner\Providers\PreviewQuota;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\ProtectedProductMeta;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Alerts\Fonts\AlertFonts;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\ProductDesigner\Admin\BaseProductsPage;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerAssetDownload;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerReview;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerShop;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariations;
use MerchBoard\Modules\ProductDesigner\Designs\DesignValidator;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\CreatorUploads;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogImport;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulMockups;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiAccount;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiApi;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiFulfillment;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiMasks;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiMockups;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiScenes;
use MerchBoard\Modules\ProductDesigner\Providers\ProviderTaskRepository;
use MerchBoard\Modules\ProductDesigner\Providers\SignedPrintFiles;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use MerchBoard\Tests\Integration\Support\ProductPosts;
use MerchBoard\Tests\Integration\Support\RecordingDesignerWriter;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use MerchBoard\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use WP_Error;
use WP_REST_Request;

/**
 * The key is encrypted and nothing is called while Prodigi is off; every
 * product is offered, flat, wherever it is made; the mockups replace the
 * browser's, and what was saved at Prodigi is deleted, also after a failure
 * and after a preview of a draft (ADR-102).
 * Prodigi is never asked to produce anything.
 */
#[CoversClass( ProdigiAccount::class )]
#[CoversClass( ProdigiApi::class )]
#[CoversClass( ProdigiCatalog::class )]
#[CoversClass( ProdigiMockups::class )]
final class ProdigiTest extends IntegrationTestCase {

	private const API = 'https://api.prodigi.com/v5';

	private const KEY = 'sandbox_abcdefghijklmnop1234';

	/**
	 * Where Prodigi takes an upload (phase 63), on its own host as on 2026-11-28.
	 */
	private const UPLOAD = 'https://prodigi-v5-func-live.azurewebsites.net/api/v5/assets/uploads/eyJGIjoicmVmIn0';

	/**
	 * Calls made: [method, url, args].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $calls = array();

	/**
	 * Answers by method and URL (a callable for changing answers).
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = array();

	/**
	 * The test list's products in the file's shape (step 79.1).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $listed = array();

	private ProdigiAccount $account;

	private ProdigiApi $api;

	private DesignerFiles $files;

	private BaseProductRepository $bases;

	private DesignerProductRepository $products;

	private FakeJobQueue $queue;

	/**
	 * The creator's user of the last design.
	 *
	 * @var int
	 */
	private int $creator_user = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true, Settings::PRODIGI_ENABLED => true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->account = new ProdigiAccount( $this->service( AuditTrail::class ), $this->service( Transaction::class ) );

		$this->account->set( self::KEY );

		$this->api      = new ProdigiApi(
			$this->account,
			function ( string $method, string $url, array $args ): array|WP_Error {
				$this->calls[] = array( $method, $url, $args );
				$answer        = $this->answers[ $method . ' ' . $url ] ?? null;
				$answer        = is_callable( $answer ) ? $answer() : $answer;

				if ( $answer instanceof WP_Error ) {
					return $answer;
				}

				return is_array( $answer ) ? $answer : new WP_Error( 'http_request_failed', 'No route.' );
			}
		);
		$this->files    = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test files.
		$this->bases    = new BaseProductRepository( $this->wpdb );
		$this->products = new DesignerProductRepository( $this->wpdb );
		$this->queue    = new FakeJobQueue();
		$this->answers  = $this->prodigi_answers();

		// The tee is not in the owner's list: a test list gives its SKUs one scene (step 79.1).
		$this->list_scenes( array( 'HeadOn' ) );
	}

	protected function tearDown(): void {
		delete_option( ProdigiAccount::KEY_OPTION );
		delete_transient( ProdigiCatalog::CATEGORIES );
		delete_transient( ProdigiCatalog::PRODUCTS . md5( '' ) );
		delete_transient( ProdigiCatalog::PRODUCTS . md5( 'wall-art' ) );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false, Settings::PRODIGI_ENABLED => false ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		DesignerFiles::remove_all();
		ProdigiScenes::replace( null );
		parent::tearDown();
	}

	public function test_the_key_is_encrypted_never_audited_and_must_be_a_v5_key(): void {
		foreach ( array( 'test_abcdefghijklmnop1234', 'live_short', 'with spaces in it but long enough' ) as $invalid ) {
			try {
				$this->account->set( $invalid );
				self::fail( 'Invalid key.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::PRODIGI_KEY, $e->reason() );
			}
		}

		self::assertSame( self::KEY, $this->account->key() );
		self::assertStringNotContainsString( self::KEY, (string) get_option( ProdigiAccount::KEY_OPTION ) );

		// The dashboard shows a live key without its mode (2026-11-08).
		self::assertTrue( $this->account->set( ' 74e60b80-0000-4000-8000-000000000000 ' ) );
		self::assertSame( 'live_74e60b80-0000-4000-8000-000000000000', $this->account->key() );
		self::assertTrue( $this->account->set( self::KEY ) );
		self::assertStringNotContainsString( self::KEY, (string) wp_json_encode( $this->rows( Tables::AUDIT_LOG ) ) );
		self::assertFalse( $this->account->set( '' ), 'An empty field keeps the key.' );

		$this->account->clear();
		self::assertNull( $this->account->key() );
		self::assertFalse( $this->api->available() );
	}

	public function test_nothing_is_called_while_prodigi_is_off(): void {
		Settings::save( array_merge( Settings::all(), array( Settings::PRODIGI_ENABLED => false ) ) );

		try {
			$this->api->search( 'tee' );
			self::fail( 'Prodigi is off.' );
		} catch ( ProdigiException $e ) {
			self::assertSame( ProdigiException::NOT_CONFIGURED, $e->reason() );
		}

		self::assertSame( array(), $this->calls );
	}

	public function test_calls_carry_the_key_and_a_429_waits(): void {
		$this->answers[ 'GET ' . self::API . '/catalogue/products/prod-tee' ] = self::answer( array(), 429, array( 'retry-after' => '30' ) );

		try {
			$this->api->product( 'prod-tee' );
			self::fail( 'A 429 stands.' );
		} catch ( ProdigiException $e ) {
			self::assertSame( ProdigiException::RATE_LIMITED, $e->reason() );
			self::assertSame( 30, $e->retry_after );
		}

		self::assertSame( self::KEY, $this->calls[0][2]['headers']['X-API-Key'] ?? null );
		self::assertSame( 0, $this->calls[0][2]['redirection'] ?? null );
	}

	public function test_every_product_is_listed_and_offered_flat_wherever_it_is_made(): void {
		$catalog = new ProdigiCatalog( $this->api );

		delete_transient( 'merchboard_prodigi_search_' . md5( 'tee|' ) );
		self::assertSame( array( 'prod-tee', 'prod-poster' ), array_column( $catalog->search( 'tee' ), 'id' ), 'The UK poster is listed too.' );
		self::assertCount( 1, $this->calls, 'One call: no product is looked up for a region.' );
		self::assertSame( array( 'prod-tee', 'prod-poster' ), array_column( $catalog->search( 'tee' ), 'id' ) );
		self::assertCount( 1, $this->calls, 'A search is cached.' );

		$choice = $catalog->choice( 'prod-tee' );

		self::assertTrue( $choice['flat'] );
		self::assertSame( array( 'Black', 'White' ), array_column( $choice['colors'], 'name' ) );
		self::assertSame( array( 'S', 'M', 'XL' ), $choice['sizes'], 'The UK SKU is offered too.' );
		self::assertSame( 'TEE-S', $choice['variants']['White']['S'] ?? null );
		self::assertSame( array( 'front', 51, 76, 100 ), array( $choice['sides'][0]['placement'], $choice['sides'][0]['width_mm'], $choice['sides'][0]['height_mm'], $choice['sides'][0]['dpi'] ) );
	}

	public function test_a_product_without_print_areas_is_refused(): void {
		$this->answers[ 'GET ' . self::API . '/catalogue/products/prod-poster/variants?limit=100&offset=0' ] = self::answer( array( 'data' => array( array( 'id' => 'POSTER-A4', 'manufacturingRegions' => array( 'GB' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		try {
			( new ProdigiCatalog( $this->api ) )->choice( 'prod-poster' );
			self::fail( 'No print area.' );
		} catch ( ProdigiException $e ) {
			self::assertSame( ProdigiException::INVALID, $e->reason() );
		}
	}

	public function test_clothing_is_one_sku_in_every_colour_and_size(): void {
		// As Prodigi answered for the American Apparel 1301 tee on 2026-12-11 (phase 78).
		$this->catalogue(
			'prod-american-apparel-1301',
			array(
				array(
					'id'               => 'TEE-AA-1301',
					'attributes'       => array( 'color' => 'black', 'gender' => 'unisex', 'size' => '2xl', 'brand' => 'american apparel' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					'dimensions'       => self::dimensions( 381, 431.8 ),
					'printAreas'       => array( self::print_area( 'front', 210.82, 297.18 ), self::print_area( 'back', 210.82, 297.18 ) ),
					'attributeOptions' => array(
						'color'  => array( 'black', 'heather grey', 'white' ),
						'gender' => array( 'unisex' ),
						'size'   => array( '2xl', '3xl', 'l', 'm', 's', 'xl' ),
						'brand'  => array( 'american apparel' ),
					),
				),
			)
		);

		$choice = ( new ProdigiCatalog( $this->api ) )->choice( 'prod-american-apparel-1301' );

		self::assertSame( array( 'S', 'M', 'L', 'XL', '2XL', '3XL' ), $choice['sizes'] );
		self::assertSame( array( 'Black', 'Heather grey', 'White' ), array_column( $choice['colors'], 'name' ) );
		self::assertSame( 'Colour', $choice['axes']['color'], 'A choice with one value is no axis.' );
		self::assertFalse( $choice['grouped'] );
		self::assertSame( array( 'front', 'back' ), array_column( $choice['sides'], 'placement' ) );
		self::assertSame( 'TEE-AA-1301', $choice['variants']['Heather grey']['3XL'] ?? null );
		self::assertSame( 18, array_sum( array_map( 'count', $choice['variants'] ) ) );
	}

	public function test_a_frame_s_choices_join_the_colour_and_its_sizes_are_format_sides(): void {
		$frame = static fn( string $sku, string $mount, string $size, float $width, float $height ): array => array(
			'id'               => $sku,
			'attributes'       => array(
				'color' => 'black',
				'glaze' => 'acrylic / perspex',
				'mount' => $mount,
				'size'  => $size,
			),
			'dimensions'       => self::dimensions( $width, $height ),
			'sizeLabel'        => array(
				'metric'   => $size,
				'imperial' => '',
			),
			'printAreas'       => $width > 0 ? array( self::print_area( 'default', $width, $height ) ) : array(),
			'attributeOptions' => array(
				'color' => array( 'black', 'white' ),
				'glaze' => array( 'acrylic / perspex' ),
				'mount' => array( $mount ),
			),
		);

		// As Prodigi's aluminium frames on 2026-12-11, with a mount on one size and an SKU without a print area.
		$this->catalogue(
			'prod-frames',
			array(
				$frame( 'FRA-25', 'no mount / mat', '25x25cm', 250, 250 ),
				$frame( 'FRA-25-M', '2.4mm', '25x25cm', 250, 250 ),
				$frame( 'FRA-EMPTY', 'no mount / mat', '40x50cm', 0, 0 ),
				$frame( 'FRA-30', 'no mount / mat', '30x40cm', 300, 400 ),
			)
		);

		$choice = ( new ProdigiCatalog( $this->api ) )->choice( 'prod-frames' );

		self::assertSame( array( 'Black / No mount', 'White / No mount', 'Black / 2.4 mm mount', 'White / 2.4 mm mount' ), array_column( $choice['colors'], 'name' ) );
		self::assertSame( 'Colour / Mount', $choice['axes']['color'] );
		self::assertSame( array( '25x25cm', '30x40cm' ), $choice['sizes'], 'The SKU without a print area is left out, not the product.' );
		self::assertSame( array( '25x25cm' => 'FRA-25-M' ), $choice['variants']['Black / 2.4 mm mount'] ?? null );
		self::assertSame( 'FRA-30', $choice['variants']['White / No mount']['30x40cm'] ?? null );
		self::assertSame( array( 0, 0 ), array( $choice['duplicates'], $choice['left_out'] ) );
		self::assertTrue( $choice['grouped'], 'A square and an upright size are two formats.' );
		self::assertCount( 2, $choice['sides'] );

		$sides = array_column( $choice['sides'], null, 'group' );

		foreach ( $sides as $side ) {
			self::assertSame( array_column( $choice['colors'], 'name' ), $side['colors'] );
		}

		$upright = array_values( array_filter( $sides, static fn( array $side ): bool => array( '30x40cm' ) === $side['sizes'] ) )[0] ?? array();

		self::assertSame( array( 300, 400 ), array( $upright['width_mm'] ?? null, $upright['height_mm'] ?? null ) );
	}

	public function test_a_print_area_without_a_size_is_the_sku_s_and_a_spine_with_a_height_only_is_left_out(): void {
		// As Prodigi answered for a diary and wall stickers on 2026-12-11.
		$this->catalogue(
			'prod-academic-diaries',
			array(
				array(
					'id'         => 'AD-A4-PB-C-P',
					'attributes' => array( 'size' => 'a4' ),
					'dimensions' => self::dimensions( 210, 297 ),
					'printAreas' => array(
						self::print_area( 'back', 210, 297 ),
						array(
							'name'           => 'spine',
							'required'       => false,
							'heightMm'       => 297,
							'recommendedDpi' => 300,
						),
						self::print_area( 'front', 210, 297 ),
					),
				),
			)
		);
		$this->catalogue(
			'prod-wall-stickers',
			array(
				array(
					'id'         => 'WALL-STICKER-30',
					'attributes' => array( 'size' => '30x30cm' ),
					'dimensions' => self::dimensions( 300, 300 ),
					'printAreas' => array(
						array(
							'name'     => 'default',
							'required' => true,
						),
					),
				),
			)
		);

		$catalog = new ProdigiCatalog( $this->api );
		$diary   = $catalog->choice( 'prod-academic-diaries' );
		$sticker = $catalog->choice( 'prod-wall-stickers' );

		self::assertSame( array( 'back', 'front' ), array_column( $diary['sides'], 'placement' ), 'The spine\'s width depends on the pages.' );
		self::assertSame( array( 'default', 300, 300 ), array( $sticker['sides'][0]['placement'] ?? null, $sticker['sides'][0]['width_mm'] ?? null, $sticker['sides'][0]['height_mm'] ?? null ) );
	}

	public function test_a_large_canvas_gets_the_most_pixels_a_print_file_may_have(): void {
		// Prodigi's 26 × 38" stretched canvas: rounding the pixels must not pass the limit.
		$this->catalogue(
			'prod-stretched-canvas',
			array(
				array(
					'id'         => 'CAN-38MM-SC-26X38',
					'attributes' => array( 'size' => '26x38"' ),
					'dimensions' => self::dimensions( 660.4, 965.2 ),
					'printAreas' => array( self::print_area( 'default', 665, 970 ) ),
				),
			)
		);

		$side = ( new ProdigiCatalog( $this->api ) )->choice( 'prod-stretched-canvas' )['sides'][0] ?? array();

		self::assertSame( 252, $side['dpi'] ?? null );
		self::assertTrue( DesignerFiles::print_fits( (int) ( $side['width'] ?? 0 ), (int) ( $side['height'] ?? 0 ) ) );
	}

	public function test_the_import_warns_of_sides_left_out_and_never_cuts_the_list_s_mockup_area(): void {
		$areas = array( self::print_area( 'a1', 100, 100 ), self::print_area( 'huge', 6000, 100 ) );

		foreach ( range( 2, 8 ) as $number ) {
			$areas[] = self::print_area( 'a' . $number, 100, 100 );
		}

		$this->catalogue(
			'prod-many-sides',
			array(
				array(
					'id'         => 'MANY-1',
					'attributes' => array( 'size' => 'one' ),
					'printAreas' => $areas,
				),
			),
			false
		);
		// The list's mockups are made on the last print area Prodigi names.
		$this->listed['prod-many-sides'] = self::listed_product( array( 'MANY-1' ), array( 'HeadOn' ), 'a8' );
		$this->replace_list();

		$choice = ( new ProdigiCatalog( $this->api ) )->choice( 'prod-many-sides' );

		// Step 79.5 (ADR-141): at most six sides, the list's area among them, in Prodigi's order.
		self::assertSame( array( 'a1', 'a2', 'a3', 'a4', 'a8' ), array_column( $choice['sides'], 'placement' ) );
		self::assertSame(
			array(
				array( ProdigiCatalog::WARN_TOO_LARGE, 'Huge', 6000, 100 ),
				array( ProdigiCatalog::WARN_SIDES, 'A5', 100, 100 ),
				array( ProdigiCatalog::WARN_SIDES, 'A6', 100, 100 ),
				array( ProdigiCatalog::WARN_SIDES, 'A7', 100, 100 ),
			),
			array_map( static fn( array $one ): array => array( $one['code'], $one['name'], $one['width_mm'], $one['height_mm'] ), $choice['warnings'] )
		);
	}

	public function test_a_list_of_skus_cut_at_the_most_rows_is_warned_of(): void {
		$this->catalogue( 'prod-endless', array() );
		$this->list_product( 'prod-endless', array( 'ROW-0' ) );

		for ( $offset = 0; $offset < 1000; $offset += 100 ) {
			$rows = array();

			foreach ( range( $offset, $offset + 99 ) as $number ) {
				$rows[] = array(
					'id'         => 'ROW-' . $number,
					'attributes' => array( 'size' => 'S' . $number ),
					'printAreas' => array( self::print_area( 'default', 100, 100 ) ),
				);
			}

			$this->answers[ 'GET ' . self::API . '/catalogue/products/prod-endless/variants?limit=100&offset=' . $offset ] = self::answer( array( 'data' => $rows ) );
		}

		$choice = ( new ProdigiCatalog( $this->api ) )->choice( 'prod-endless' );

		self::assertTrue( $this->api->capped() );
		self::assertSame( array( ProdigiCatalog::WARN_ROWS ), array_column( $choice['warnings'], 'code' ), 'Variants may be missing: the administrator is told.' );
		self::assertSame( 0, $this->calls_of( 'GET', self::API . '/catalogue/products/prod-endless/variants?limit=100&offset=1000' ), 'Never more than the most rows.' );

		$this->api->variants( 'prod-tee' );
		self::assertFalse( $this->api->capped(), 'A short list is whole.' );
	}

	public function test_the_import_keeps_its_warnings_on_the_base_product(): void {
		$key  = 'GET ' . self::API . '/catalogue/products/prod-tee/variants?limit=100&offset=0';
		$body = json_decode( (string) ( $this->answers[ $key ]['body'] ?? '' ), true );

		self::assertIsArray( $body );
		self::assertIsArray( $body['data'] ?? null );

		foreach ( $body['data'] as $at => $row ) {
			self::assertIsArray( $row );
			$body['data'][ $at ]['printAreas'][] = self::print_area( 'banner', 4000, 6000 );
		}

		$this->answers[ $key ] = self::answer( $body );
		$this->list_scenes( array( 'HeadOn' ) );

		$provider = $this->bases->provider( $this->import() );

		self::assertNotNull( $provider );
		self::assertSame( array( ProdigiCatalog::WARN_TOO_LARGE ), array_column( $provider['prodigi_warnings'], 'code' ), 'Kept through the import\'s last step.' );
		self::assertSame( array( 'Banner', 4000, 6000 ), array( $provider['prodigi_warnings'][0]['name'] ?? null, $provider['prodigi_warnings'][0]['width_mm'] ?? null, $provider['prodigi_warnings'][0]['height_mm'] ?? null ) );
	}

	public function test_the_spiral_notebook_comes_in_with_both_its_sizes(): void {
		// As Prodigi answered on stg, 2026-12-12: A5 and A4 graph and lined have mockups; the US notebooks have none.
		$row  = static fn( string $sku, string $style, string $size, string $label, float $width, float $height ): array => array(
			'id'                   => $sku,
			'sku'                  => $sku,
			'attributes'           => array(
				'style'           => $style,
				'edge'            => 'spiral-bound',
				'substrateWeight' => '90gsm',
				'size'            => $size,
			),
			'sizeLabel'            => str_ends_with( $label, 'cm' ) ? array( 'metric' => $label ) : array( 'imperial' => $label ),
			'printAreas'           => array( self::print_area( 'default', $width, $height ) ),
			'manufacturingRegions' => array( 'GB', 'EU', 'US' ),
			'attributeOptions'     => array(
				'style'           => array( $style ),
				'edge'            => array( 'spiral-bound' ),
				'substrateWeight' => array( '90gsm' ),
				'size'            => array( $size ),
			),
		);
		$rows = array(
			$row( 'NB-BULLET-A4-HARD', 'bullet', 'a4', '8.5x11"', 222.25, 285.75 ),
			$row( 'NB-GRAPH', 'graph', 'a5', '14.8x21cm', 153.2, 214.5 ),
			$row( 'NB-GRAPH-A4', 'graph', 'a4', '21x29.7cm', 212, 299 ),
			$row( 'NB-LINED', 'lined', 'a5', '14.8x21cm', 153.2, 214.5 ),
			$row( 'NB-LINED-A4', 'lined', 'a4', '21x29.7cm', 212, 299 ),
			$row( 'NB-LINED-A4-HARD', 'college rule', 'a4', '8.5x11"', 222.25, 285.75 ),
		);
		$ref  = 'prod-spiral-notebooks-custom-cover';

		$this->catalogue( $ref, $rows, false );
		$this->listed[ $ref ] = self::listed_product( array( 'NB-GRAPH', 'NB-LINED', 'NB-GRAPH-A4', 'NB-LINED-A4' ), array( 'Angled', 'HeadOn', 'Upright', 'Open' ), 'default', array( 'NB-BULLET-A4-HARD', 'NB-LINED-A4-HARD' ) );
		$this->replace_list();

		$choice = ( new ProdigiCatalog( $this->api ) )->choice( $ref );

		self::assertSame( array( '14.8x21cm', '21x29.7cm' ), $choice['sizes'] );
		self::assertSame(
			array(
				'graph' => array(
					'14.8x21cm' => 'NB-GRAPH',
					'21x29.7cm' => 'NB-GRAPH-A4',
				),
				'lined' => array(
					'14.8x21cm' => 'NB-LINED',
					'21x29.7cm' => 'NB-LINED-A4',
				),
			),
			array_change_key_case( $choice['variants'] )
		);

		$catalog = new CatalogImport( $this->wpdb, $this->bases, $this->base_service(), $this->files, $this->queue, $this->service( Logger::class ), 2, 'https://shop.example/assets/', null, null, new ProdigiCatalog( $this->api ) );
		$id      = $catalog->create(
			'prodigi',
			$ref,
			array(
				'colors'           => array_column( $choice['colors'], 'name' ),
				'sizes'            => $choice['sizes'],
				'sides'            => array_values( array_unique( array_column( $choice['sides'], 'placement' ) ) ),
				'base_price'       => '199',
				'extra_side_price' => '0',
			)
		);

		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $catalog ): void {
				$catalog->run( $args[0] ?? 0 );
			},
			20
		);

		$provider = $this->bases->provider( $id );

		self::assertNotNull( $provider );
		self::assertSame( array( 2, 2 ), array_values( array_map( 'count', $provider['variants'] ) ), 'Both sizes of both styles.' );
		self::assertSame( array( '14.8x21cm', '21x29.7cm' ), $this->bases->find( $id )?->sizes );

		// The stg test 2026-12-12: Prodigi never finished the A5 notebook's mockups of an A4 sheet; the sheet has the SKU's own print area.
		$photos = $this->catalog_photos();

		self::assertTrue( $photos->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			1
		);

		$sheet = (string) ( array_values( array_filter( $this->calls, static fn( array $call ): bool => 'PUT' === $call[0] ) )[0][2]['body'] ?? '' );
		$size  = strlen( $sheet ) >= 24 ? unpack( 'Nwidth/Nheight', substr( $sheet, 16, 8 ) ) : false;

		self::assertSame( 'NB-GRAPH', $this->bases->find( $id )?->provider_photos['sku'] ?? null );
		self::assertSame(
			array(
				'width'  => 1809,
				'height' => 2533,
			),
			$size,
			'A5: 153.2 × 214.5 mm at 300 dpi.'
		);
		// The owner on stg, 2026-12-13: Prodigi drew the transparent sheet black on the notebook; the blank is white.
		self::assertStringContainsString( "PLTE\xff\xff\xff", $sheet, 'A white sheet.' );
		self::assertStringNotContainsString( 'tRNS', $sheet, 'Opaque.' );
	}

	public function test_a_product_without_skus_says_so(): void {
		$this->catalogue( 'prod-golf-balls', array() );

		try {
			( new ProdigiCatalog( $this->api ) )->choice( 'prod-golf-balls' );
			self::fail( 'No SKUs.' );
		} catch ( ProdigiException $e ) {
			self::assertSame( ProdigiException::NO_SKUS, $e->reason() );
		}
	}

	public function test_only_frames_with_mockups_by_the_list_are_offered_and_the_others_are_shown_with_why(): void {
		$this->list_fixture();
		$frame = static fn( string $sku, string $size, float $width, float $height ): array => array(
			'sku'                  => $sku,
			'attributes'           => array(
				'color' => 'black',
				'size'  => $size,
			),
			'dimensions'           => self::dimensions( $width, $height ),
			'printAreas'           => array( self::print_area( 'default', $width, $height ) ),
			'manufacturingRegions' => array( 'GB', 'EU', 'US', 'CA', 'AU', 'SE' ),
		);

		// As Prodigi's classic frames: by the owner's list only A4 has mockups (step 79.2, ADR-138).
		$this->catalogue(
			'prod-classic-frames',
			array(
				$frame( 'GLOBAL-CFP-A4', 'a4', 210, 297 ),
				$frame( 'GLOBAL-CFP-14X24', '14x24"', 355.6, 609.6 ),
				$frame( 'GLOBAL-CFP-18X18', '18x18"', 457.2, 457.2 ),
				$frame( 'GLOBAL-CFP-99X99', '99x99"', 500, 500 ),
			),
			false
		);

		$choice = ( new ProdigiCatalog( $this->api ) )->choice( 'prod-classic-frames' );
		$skus   = array_merge( ...array_map( 'array_values', array_values( $choice['variants'] ) ) );

		self::assertSame( array( 'GLOBAL-CFP-A4' ), array_values( array_unique( $skus ) ), 'Only the SKU with mockups.' );
		self::assertSame(
			array(
				'GLOBAL-CFP-14X24' => ProdigiScenes::NONE,
				'GLOBAL-CFP-18X18' => ProdigiScenes::NONE,
				'GLOBAL-CFP-99X99' => ProdigiScenes::UNKNOWN,
			),
			$choice['removed'],
			'Never left out silently: a new SKU at Prodigi is unknown to the list.'
		);
		self::assertSame( array( 'GLOBAL-CFP-A4' => array( 'GB', 'EU', 'US', 'CA', 'AU', 'SE' ) ), $choice['sku_regions'] );
	}

	public function test_a_product_without_an_sku_with_mockups_cannot_be_imported(): void {
		$this->list_fixture();
		$sku = static fn( string $id ): array => array(
			'sku'        => $id,
			'attributes' => array( 'size' => 'a4' ),
			'dimensions' => self::dimensions( 210, 297 ),
			'printAreas' => array( self::print_area( 'default', 210, 297 ) ),
		);

		// The undated calendars have no mockups; the latte mug has none at all.
		$this->catalogue( 'prod-calendars', array( $sku( 'CALENDAR-A4-L-UNDATED' ), $sku( 'CALENDAR-A5-L-UNDATED' ) ), false );
		$this->catalogue( 'prod-latte-mugs', array( $sku( 'H-MUG-CERAMIC-120Z' ) ), false );
		$this->catalogue( 'prod-not-in-the-list', array( $sku( 'NEW-1' ) ), false );

		foreach ( array( 'prod-calendars', 'prod-latte-mugs', 'prod-not-in-the-list' ) as $ref ) {
			try {
				( new ProdigiCatalog( $this->api ) )->choice( $ref );
				self::fail( 'No SKU with mockups: ' . $ref );
			} catch ( ProdigiException $e ) {
				self::assertSame( ProdigiException::NO_MOCKUPS, $e->reason(), $ref );
			}
		}
	}

	public function test_the_import_keeps_the_variants_left_out_and_where_each_sku_is_made(): void {
		// TEE-XL has no mockups by the list.
		$this->list_product( 'prod-tee', array( 'TEE-S', 'TEE-M' ), array( 'TEE-XL' ) );
		$id       = $this->import();
		$provider = $this->bases->provider( $id );

		self::assertNotNull( $provider );
		self::assertSame( array( 'TEE-XL' => ProdigiScenes::NONE ), $provider['prodigi_removed'] );
		self::assertSame(
			array(
				'TEE-S' => array( 'EU' ),
				'TEE-M' => array( 'EU' ),
			),
			$provider['sku_regions']
		);
		self::assertSame( CatalogImport::READY, $this->bases->import( $id )['state'] ?? null, 'Kept through the import\'s last step.' );
		self::assertNotContains( 'TEE-XL', ProdigiScenes::provider_skus( $provider ) );
	}

	public function test_the_production_location_picked_on_the_import_list_is_the_base_product_s_own(): void {
		$default = $this->bases->provider( $this->import() );
		$picked  = $this->bases->provider(
			$this->import(
				false,
				array(
					'prodigi_regions'     => array( 'GB', 'DE', 'not a code' ),
					'prodigi_region_mode' => 'prefer',
				)
			)
		);

		// Step 79.3 (ADR-139): the settings' choice by default, a member country counts as EU.
		self::assertSame( array( array( 'EU', 'GB' ), 'only' ), array( $default['prodigi_regions'] ?? null, $default['prodigi_region_mode'] ?? null ) );
		self::assertSame( array( array( 'GB', 'EU' ), 'prefer' ), array( $picked['prodigi_regions'] ?? null, $picked['prodigi_region_mode'] ?? null ) );
		self::assertNull( $default['prodigi_fulfillment'] ?? null );
	}

	public function test_a_product_none_of_whose_ticked_variants_is_made_in_the_chosen_places_is_refused(): void {
		$count = fn(): int => count( $this->bases->all() );
		$start = $count();

		foreach (
			array(
				array( array( 'US' ), ProdigiException::NO_REGION ),
				array( array(), DesignerException::PRODIGI_REGIONS ),
				array( array( 'nope' ), DesignerException::PRODIGI_REGIONS ),
			) as [ $regions, $reason ]
		) {
			try {
				$this->import(
					false,
					array(
						'prodigi_regions'     => $regions,
						'prodigi_region_mode' => 'only',
					)
				);
				self::fail( 'Refused: ' . implode( ',', $regions ) );
			} catch ( ProdigiException | DesignerException $e ) {
				self::assertSame( $reason, $e->reason(), implode( ',', $regions ) );
			}
		}

		self::assertSame( $start, $count(), 'Nothing was created.' );

		// Preferring the US still takes the variants made elsewhere.
		$id = $this->import(
			false,
			array(
				'prodigi_regions'     => array( 'US' ),
				'prodigi_region_mode' => 'prefer',
			)
		);
		self::assertSame( CatalogImport::READY, $this->bases->import( $id )['state'] ?? null );
	}

	public function test_a_base_product_s_own_choice_hides_the_variants_made_elsewhere_and_shows_them_again(): void {
		$this->made_in( 'TEE-M', array( 'GB' ) );
		$id      = $this->import();
		$service = $this->base_service();
		$base    = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$fired   = 0;
		$count   = static function () use ( &$fired ): void {
			++$fired;
		};

		add_action( BaseProductService::VARIANTS_CHANGED, $count );

		self::assertSame( array( 'white' => array( 'S', 'M' ) ), DesignerVariations::pairs( $base, $this->bases->provider( $id ) ) );

		$service->set_prodigi_regions( $id, array( 'EU' ), 'only' );
		$provider = $this->bases->provider( $id );

		self::assertSame( array( 'EU' ), $provider['prodigi_regions'] ?? null );
		// TEE-XL is made only in the UK too (an SKU the import did not tick).
		self::assertSame(
			array(
				'TEE-M'  => true,
				'TEE-XL' => true,
			),
			ProdigiRegions::off( $provider )
		);
		self::assertSame( array( 'white' => array( 'S' ) ), DesignerVariations::pairs( $base, $provider ), 'Made only in the UK: hidden, never deleted.' );
		self::assertSame( array( 'S', 'M' ), $base->sizes );
		$counts = array( $fired );

		// The same choice again changes nothing; preferring shows every variant again.
		$service->set_prodigi_regions( $id, array( 'DE' ), 'only' );
		$counts[] = $fired;
		$service->set_prodigi_regions( $id, array( 'EU' ), 'prefer' );
		$counts[] = $fired;
		self::assertSame( array( 'white' => array( 'S', 'M' ) ), DesignerVariations::pairs( $base, $this->bases->provider( $id ) ) );
		self::assertSame( array( 1, 1, 2 ), $counts, 'Only a change tells the live products.' );

		try {
			$service->set_prodigi_regions( $id, array(), 'only' );
			self::fail( 'No place chosen.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PRODIGI_REGIONS, $e->reason() );
		}

		remove_action( BaseProductService::VARIANTS_CHANGED, $count );
		self::assertSame( array( array( 'EU' ), 'prefer' ), array( $this->bases->provider( $id )['prodigi_regions'] ?? null, $this->bases->provider( $id )['prodigi_region_mode'] ?? null ), 'Nothing was saved.' );
	}

	public function test_skus_switched_on_or_off_by_hand_hide_and_show_variants_and_one_must_stay(): void {
		$this->made_in( 'TEE-M', array( 'GB' ) );
		$id      = $this->import( false, array( 'prodigi_regions' => array( 'EU' ), 'prodigi_region_mode' => 'only' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$service = $this->base_service();
		$base    = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$fired   = 0;
		$count   = static function () use ( &$fired ): void {
			++$fired;
		};
		$pairs   = fn(): ?array => DesignerVariations::pairs( $base, $this->bases->provider( $id ) );

		add_action( BaseProductService::VARIANTS_CHANGED, $count );
		self::assertSame( array( 'white' => array( 'S' ) ), $pairs(), 'TEE-M is made only in the UK.' );

		// A production location that leaves nothing in use is refused.
		try {
			$service->set_prodigi_regions( $id, array( 'US' ), 'only' );
			self::fail( 'No variant left by the location.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PRODIGI_SKUS, $e->reason() );
		}

		// Step 79.3a: TEE-M switched on by hand, TEE-S off; an SKU of another product is left out.
		$service->set_prodigi_skus( $id, array( 'TEE-M', 'NOT-OURS' ), array( 'TEE-S' ) );
		$provider = $this->bases->provider( $id );
		$after    = array( $pairs(), $provider['prodigi_sku_on'] ?? null, $provider['prodigi_sku_off'] ?? null, $fired );

		// The same again changes nothing; all switched off is refused and nothing is saved.
		$service->set_prodigi_skus( $id, array( 'TEE-M' ), array( 'TEE-S' ) );
		$again = $fired;

		try {
			$service->set_prodigi_skus( $id, array(), array( 'TEE-S' ) );
			self::fail( 'No variant left.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PRODIGI_SKUS, $e->reason() );
		}

		// The own choice stays when the location changes; two empty lists follow the location again.
		$service->set_prodigi_regions( $id, array( 'EU', 'GB' ), 'only' );
		$kept = array( $pairs(), $this->bases->provider( $id )['prodigi_sku_off'] ?? null );
		$service->set_prodigi_skus( $id, array(), array() );
		remove_action( BaseProductService::VARIANTS_CHANGED, $count );

		self::assertSame( array( array( 'white' => array( 'M' ) ), array( 'TEE-M' ), array( 'TEE-S' ), 1 ), $after );
		self::assertSame( 1, $again, 'Unchanged: no job.' );
		self::assertSame( array( array( 'white' => array( 'M' ) ), array( 'TEE-S' ) ), $kept, 'TEE-M is allowed by the location now; TEE-S stays off by hand.' );
		self::assertSame( array( 'white' => array( 'S', 'M' ) ), $pairs() );
		self::assertSame( array( array(), array() ), array( $this->bases->provider( $id )['prodigi_sku_on'] ?? null, $this->bases->provider( $id )['prodigi_sku_off'] ?? null ) );
		self::assertSame( 3, $fired, 'SKUs, location, back to the location.' );
	}

	public function test_the_settings_keep_a_production_location_and_refuse_none(): void {
		$settings = Settings::all();

		Settings::save( array_merge( $settings, array( Settings::PRODIGI_REGIONS => array( 'GB', 'FR' ), Settings::PRODIGI_REGION_MODE => 'prefer' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array( array( 'GB', 'FR' ), 'prefer' ), array( Settings::prodigi_regions(), Settings::prodigi_region_mode() ) );
		self::assertSame( array( 'GB', 'EU' ), ProdigiRegions::of( null )['regions'] );

		Settings::save( array_merge( $settings, array( Settings::PRODIGI_REGIONS => array(), Settings::PRODIGI_REGION_MODE => 'nope' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array( Settings::DEFAULT_PRODIGI_REGIONS, 'only' ), array( Settings::prodigi_regions(), Settings::prodigi_region_mode() ) );
		Settings::save( $settings );
	}

	public function test_where_prodigi_would_make_a_product_for_denmark_is_quoted_without_an_order(): void {
		$this->made_in( 'TEE-M', array( 'GB' ) );
		$id = $this->import();

		$this->answers[ 'POST ' . self::API . '/quotes/order' ] = function (): array {
			$body = json_decode( (string) ( end( $this->calls )[2]['body'] ?? '' ), true );
			$sku  = is_array( $body ) ? ( $body['items'][0]['catalogueVariantId'] ?? '' ) : '';

			if ( 'TEE-M' === $sku ) {
				return self::answer( array( 'outcome' => 'ValidationFailed' ), 400 );
			}

			return self::answer(
				array(
					'outcome' => 'Created',
					'data'    => array(
						'shipments' => array(
							array(
								'fulfillmentLocation' => array(
									'countryCode' => 'NL',
									'labCode'     => 'lab-nl',
								),
							),
						),
					),
				)
			);
		};

		( new ProdigiFulfillment( $this->api, $this->bases, new RecordingLogger() ) )->check( $id );
		$checked = $this->bases->provider( $id )['prodigi_fulfillment'] ?? null;
		$quotes  = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], '/quotes/order' ) ) );
		$first   = json_decode( (string) ( $quotes[0][2]['body'] ?? '' ), true );

		self::assertIsArray( $checked );
		self::assertGreaterThan( 0, $checked['at'] );
		self::assertSame( array( 'EU', 'GB' ), array_column( $checked['rows'], 'place' ) );
		self::assertSame( array( 'TEE-S', 'NL', 'lab-nl', '' ), array( $checked['rows'][0]['sku'], $checked['rows'][0]['country'], $checked['rows'][0]['lab'], $checked['rows'][0]['error'] ) );
		self::assertSame( 'TEE-M', $checked['rows'][1]['sku'] );
		self::assertNotSame( '', $checked['rows'][1]['error'], 'A refused quote says so.' );
		self::assertCount( 2, $quotes, 'One quote per place.' );
		self::assertIsArray( $first );
		self::assertSame( 'DK', $first['shippingAddress']['countryCode'] ?? null );
		self::assertSame( array( 'catalogueVariantId' => 'TEE-S', 'quantity' => 1, 'assets' => array( array( 'printArea' => 'front' ) ) ), $first['items'][0] ?? null ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array(), array_values( array_filter( $this->calls, static fn( array $call ): bool => (bool) preg_match( '#/v5/(orders|sales-channels|billing|merchant)#', $call[1] ) ) ), 'Never an order.' );
	}

	public function test_a_base_product_s_production_location_is_never_checked_without_the_right(): void {
		$id = $this->import();

		wp_set_current_user( 0 );

		try {
			( new ProdigiFulfillment( $this->api, $this->bases, new RecordingLogger() ) )->check( $id );
			self::fail( 'Not allowed.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_AUTHORIZED, $e->reason() );
		} finally {
			wp_set_current_user( 1 );
		}

		self::assertSame( 0, $this->calls_of( 'POST', self::API . '/quotes/order' ) );
	}

	public function test_a_base_product_is_a_white_sheet_in_the_shape_of_the_print_area(): void {
		$id   = $this->import();
		$view = $this->bases->find( $id )->views[0] ?? null;

		self::assertSame( CatalogImport::READY, $this->bases->import( $id )['state'] ?? null, (string) wp_json_encode( $this->bases->import( $id ) ) );
		self::assertNotNull( $view );
		self::assertTrue( $view->flat );
		self::assertSame( array( 'background' ), array_keys( $view->layers ) );
		self::assertSame( array( 1000, 1490 ), array( $view->width, $view->height ) );
		self::assertSame( array( 'x' => 0, 'y' => 0, 'width' => 1000, 'height' => 1490 ), $view->area ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array(), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'GET' !== $call[0] ) ), 'An import only reads.' );
	}

	public function test_the_mockups_replace_the_browser_s_and_nothing_stays_at_prodigi(): void {
		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( 300, $files['mockups']['front']['white']['width'] ?? 0 );
		self::assertSame( array( 'catalogueVariantId' => 'TEE-S', 'printArea' => 'front', 'scene' => 'HeadOn' ), json_decode( (string) ( $this->call( 'POST', self::API . '/assets/asset1/mockups:fromConfig' )[2]['body'] ?? '' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$ingest = json_decode( (string) ( $this->call( 'POST', self::API . '/assets:ingest' )[2]['body'] ?? '' ), true );

		self::assertStringContainsString( '/designer-print/' . $version . '/front', urldecode( (string) ( $ingest['url'] ?? '' ) ) );
		self::assertStringContainsString( 'look=mockup', (string) ( $ingest['url'] ?? '' ), 'An opaque copy on white for the mockups (2026-12-30).' );
		self::assertNull( $this->call( 'POST', self::API . '/products' ), 'Nothing is saved but the asset and its mockup (phase 62).' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ), 'A mockup outlives its asset, so it is deleted on its own.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
		$this->assert_never_ordered();
	}

	public function test_a_transparent_sheet_chosen_for_the_base_product_sends_the_print_file_as_it_is(): void {
		$version = $this->submit();
		$mockups = $this->mockups();

		$this->bases->set_prodigi_sheet( (int) ( $this->products->version( $version )['base_id'] ?? 0 ), BaseProductRepository::SHEET_CLEAR );
		$mockups->submitted( $version );
		$this->drain( $mockups );

		$ingest = json_decode( (string) ( $this->call( 'POST', self::API . '/assets:ingest' )[2]['body'] ?? '' ), true );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertStringNotContainsString( 'look=', (string) ( $ingest['url'] ?? '' ), 'The administrator chose transparent: the file as it is.' );
	}

	public function test_colours_that_share_an_sku_share_one_mockup(): void {
		$version = $this->submit( false, true, true );
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'Black and white are one SKU: one mockup in Prodigi\'s colour (the owner\'s choice 2026-11-28).' );
		self::assertSame( 1, $this->calls_of( 'GET', 'https://cdn.example/mock.png' ), 'Downloaded once.' );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( array( 300, 300 ), array( $files['mockups']['front']['white']['width'] ?? 0, $files['mockups']['front']['black']['width'] ?? 0 ) );
		self::assertNotSame( $files['mockups']['front']['white']['file'] ?? '', $files['mockups']['front']['black']['file'] ?? '', 'Each colour has a file of its own.' );
	}

	public function test_each_colour_design_has_its_own_artwork_and_mockup(): void {
		$ingested = 0;

		$this->answers[ 'POST ' . self::API . '/assets:ingest' ] = static function () use ( &$ingested ): array {
			return self::answer( array( 'data' => array( 'id' => 'asset' . ( ++$ingested ), 'status' => 'ready' ) ), 201 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->answers += $this->asset_answers( 'asset2', 'mock2' );

		$version = $this->submit( true );
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );

		$ingest = array_map( static fn( array $call ): string => urldecode( (string) ( json_decode( (string) ( $call[2]['body'] ?? '' ), true )['url'] ?? '' ) ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/assets:ingest' === $call[1] ) ) );

		self::assertCount( 2, $ingest );
		self::assertStringContainsString( '/designer-print/' . $version . '/front&', $ingest[0], 'Black on the shared design.' );
		self::assertStringContainsString( '/designer-print/' . $version . '/front.d1', $ingest[1], 'White on its own.' );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ) );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets/asset2/mockups:fromConfig' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset2/mockups/mock2' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset2' ) );
		$this->assert_never_ordered();
	}

	public function test_what_was_saved_is_deleted_after_a_failure_and_the_browser_s_images_stay(): void {
		$version = $this->submit();
		$mockups = $this->mockups();

		$this->answers[ 'GET ' . self::API . '/assets/asset1/mockups/mock1' ] = self::answer( array( 'data' => array( 'status' => 'failed' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::FAILED, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( 1000, $files['mockups']['front']['white']['width'] ?? 0 );
	}

	public function test_a_side_prodigi_has_no_mockup_of_keeps_the_creator_s_image_without_a_failure(): void {
		$version = $this->submit();
		$mockups = $this->mockups();
		$failed  = 0;
		$count   = static function () use ( &$failed ): void {
			++$failed;
		};

		// As Prodigi answered for a Bella 3001 tee, 2026-11-28.
		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = self::answer( array( 'type' => 'mockup_unavailable', 'message' => 'A mockup cannot be generated for this asset.' ), 422 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		add_action( 'merchboard_notify', $count );

		try {
			$mockups->submitted( $version );
			$this->drain( $mockups );
		} finally {
			remove_action( 'merchboard_notify', $count );
		}

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null, 'Not a failure: the design can be approved.' );
		self::assertSame( 0, $failed, 'Nobody is told.' );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( 1000, $files['mockups']['front']['white']['width'] ?? 0, 'The creator\'s image stays.' );
		self::assertNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
	}

	public function test_a_failure_right_after_the_files_were_sent_still_deletes_them(): void {
		$version = $this->submit();
		$mockups = $this->mockups();

		// The first round sends the files and asks for the mockups at once (review 62.3).
		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = self::answer( array( 'message' => 'Boom' ), 500 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::FAILED, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ), 'The file sent in the same round is deleted.' );
	}

	public function test_a_call_without_an_answer_is_asked_again_and_the_mockups_are_made(): void {
		$version = $this->submit();
		$log     = new RecordingLogger();
		$mockups = $this->mockups( $log );
		$url     = 'POST ' . self::API . '/assets/asset1/mockups:fromConfig';
		$answer  = $this->answers[ $url ];
		$first   = true;

		// As on live, 2026-12-01: the call got no answer at all (phase 64).
		$this->answers[ $url ] = static function () use ( &$first, $answer ): mixed {
			if ( $first ) {
				$first = false;

				return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received' );
			}

			return $answer;
		};

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 2, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ) );
		self::assertSame( 30, $this->call( 'POST', self::API . '/assets/asset1/mockups:fromConfig' )[2]['timeout'] ?? null, 'Making a mockup may take longer.' );
		self::assertSame( 15, $this->call( 'GET', self::API . '/assets/asset1/mockups/mock1' )[2]['timeout'] ?? null );
		self::assertSame( array(), $log->at( 'warning' ) );
		self::assertSame( 'http_request_failed: cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received', $log->at( 'info' )[0]['context']['detail'] ?? null );
	}

	public function test_three_calls_in_a_row_without_an_answer_fail_with_the_cause_in_the_log_and_never_the_key(): void {
		$version = $this->submit();
		$log     = new RecordingLogger();
		$mockups = $this->mockups( $log );
		$notices = 0;
		$count   = static function () use ( &$notices ): void {
			++$notices;
		};

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = new WP_Error( 'http_request_failed', 'Refused for ' . self::KEY );

		add_action( 'merchboard_notify', $count );

		try {
			$mockups->submitted( $version );
			$this->drain( $mockups );
		} finally {
			remove_action( 'merchboard_notify', $count );
		}

		self::assertSame( PrintfulMockups::FAILED, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 3, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ) );
		self::assertSame( 1, $notices, 'The administrator is told once.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ), 'What was sent is deleted.' );

		$warning = $log->at( 'warning' )[0] ?? array();

		self::assertSame( 'Prodigi refused a call for the mockups of a design.', $warning['message'] ?? null );
		self::assertSame( 'http_request_failed: Refused for [redacted]', $warning['context']['detail'] ?? null );
		self::assertStringNotContainsString( self::KEY, (string) wp_json_encode( $log->entries ) );
	}

	public function test_a_scene_prodigi_never_finishes_is_left_out_when_the_time_is_up_and_the_finished_ones_are_used(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled' ) );
		$version = $this->submit();
		$log     = new RecordingLogger();
		$mockups = $this->mockups( $log );
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );
		$made    = 0;
		$notices = 0;
		$count   = static function () use ( &$notices ): void {
			++$notices;
		};

		$this->base_service()->set_prodigi_scenes( $base, array( 'HeadOn', 'Angled' ) );

		// The owner on stg, 2026-12-29: a mousemat's mockups ended "failed" after Prodigi never finished.
		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = static function () use ( &$made ): array {
			return self::answer( array( 'data' => array( 'id' => 'mock' . ( ++$made ), 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->answers[ 'GET ' . self::API . '/assets/asset1/mockups/mock2' ]       = self::answer( array( 'data' => array( 'status' => 'processing' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->answers[ 'DELETE ' . self::API . '/assets/asset1/mockups/mock2' ]    = self::answer( array(), 204 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		add_action( 'merchboard_notify', $count );

		try {
			$mockups->submitted( $version );
			$this->drain( $mockups );

			self::assertSame( PrintfulMockups::RUNNING, $this->products->version( $version )['mockup_state'] ?? null, 'Still waiting while there is time.' );

			$this->time_up( $version );
			$this->drain( $mockups );
		} finally {
			remove_action( 'merchboard_notify', $count );
		}

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null, 'The finished scene is used.' );
		self::assertSame( 0, $notices, 'Not a failure: nobody is told.' );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( 300, $files['mockups']['front']['white']['width'] ?? 0, 'HeadOn replaces the side\'s image.' );
		self::assertArrayNotHasKey( SubmissionFiles::SCENE . '0', $files['mockups'], 'No image of the scene never finished.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock2' ), 'The unfinished mockup is deleted too.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );

		$warning = $log->at( 'warning' )[0] ?? array();

		self::assertStringStartsWith( 'Prodigi never finished some mockups of a design', (string) ( $warning['message'] ?? '' ) );
		self::assertSame( array( 'TEE-S Angled: processing' ), $warning['context']['hung'] ?? null, 'The log says which SKU and scene hung.' );
	}

	public function test_a_print_file_prodigi_never_makes_ready_fails_when_the_time_is_up_and_the_log_says_so(): void {
		$version = $this->submit();
		$log     = new RecordingLogger();
		$mockups = $this->mockups( $log );

		$this->answers[ 'GET ' . self::API . '/assets/asset1' ] = self::answer( array( 'data' => array( 'id' => 'asset1', 'status' => 'processing' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::RUNNING, $this->products->version( $version )['mockup_state'] ?? null, 'Twenty rounds are not the end: the time is (2026-12-29).' );

		$this->time_up( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::FAILED, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );

		$warning = $log->at( 'warning' )[0] ?? array();

		self::assertSame( 'Prodigi could not make the mockups of a design; the creator\'s images stay.', $warning['message'] ?? null );
		self::assertSame( 'task', $warning['context']['reason'] ?? null );
		self::assertSame( 'assets', $warning['context']['phase'] ?? null );
		self::assertSame( array( 'front' => 'processing' ), $warning['context']['assets'] ?? null, 'The log says the print file was never ready.' );
		self::assertGreaterThanOrEqual( 30, $warning['context']['minutes'] ?? 0 );
	}

	public function test_the_catalog_gets_prodigi_s_photo_of_the_blank_product_and_nothing_stays_at_prodigi(): void {
		$id     = $this->import();
		$photos = $this->catalog_photos();

		self::assertTrue( $photos->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$base  = $this->bases->find( $id );
		$shown = null === $base ? null : CatalogPhotos::shown( $base );

		self::assertNotNull( $base );
		self::assertNotNull( $shown );
		self::assertSame( 'white', $shown['start'] );
		self::assertSame( array( 'white' ), array_keys( $shown['colors'] ), 'Prodigi: the start colour only (its mockups cannot choose a colour).' );
		self::assertCount( 1, $shown['colors']['white'], 'The list\'s one scene.' );
		self::assertSame( 'image/jpeg', ( new DesignerAssetRepository( $this->wpdb ) )->find( $shown['colors']['white'][0]['id'] )['mime'] ?? null, 'Kept as a JPEG on white.' );
		self::assertFalse( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ) );

		// The design was a white file of the print area (the default sheet since 3552efd1); the mockup was of the white tee's SKU.
		$upload = (string) ( $this->call( 'PUT', self::UPLOAD )[2]['body'] ?? '' );
		$image  = imagecreatefromstring( $upload );
		self::assertNotFalse( $image );
		$index = imagecolorat( $image, 5, 5 );
		self::assertIsInt( $index );
		self::assertSame(
			array(
				'red'   => 255,
				'green' => 255,
				'blue'  => 255,
				'alpha' => 0,
			),
			imagecolorsforindex( $image, $index )
		);
		self::assertSame( 'TEE-S', json_decode( (string) ( $this->call( 'POST', self::API . '/assets/ref1/mockups:fromConfig' )[2]['body'] ?? '' ), true )['catalogueVariantId'] ?? null );

		// Nothing stays at Prodigi.
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1/mockups/refmock1' ) );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ) );

		// The photos go with the base product.
		$asset = $shown['colors']['white'][0]['id'];
		$this->base_service()->delete( $id );
		self::assertNull( ( new DesignerAssetRepository( $this->wpdb ) )->find( $asset ) );
	}

	public function test_failed_catalog_photos_keep_the_drawn_pictures_and_say_why(): void {
		$id = $this->import();
		$this->answers[ 'GET ' . self::API . '/assets/ref1/mockups/refmock1' ] = self::answer( array( 'data' => array( 'status' => 'failed' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$photos = $this->catalog_photos();

		$photos->start( $id );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$base = $this->bases->find( $id );
		self::assertNotNull( $base );
		self::assertSame( array( CatalogPhotos::FAILED, ProdigiException::FAILED ), array( $base->provider_photos['state'] ?? null, $base->provider_photos['error'] ?? null ) );
		self::assertNull( CatalogPhotos::shown( $base ) );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'Removed at Prodigi after a failure too.' );
		self::assertTrue( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ) );

		// Prodigi switched off: nothing is started.
		Settings::save( array_merge( Settings::all(), array( Settings::PRODIGI_ENABLED => false ) ) );
		self::assertFalse( $photos->start( $id ) );
	}

	public function test_a_failed_later_scene_still_removes_the_mockups_made_before_it(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled' ) );
		$id = $this->import();
		$this->base_service()->set_prodigi_scenes( $id, array( 'HeadOn', 'Angled' ) );

		// HeadOn is made; Angled fails (review of f216505; a refusal only leaves the scene out, step 78.4).
		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = function (): array {
			$last = end( $this->calls );

			return 'Angled' === ( json_decode( (string) ( $last[2]['body'] ?? '' ), true )['scene'] ?? '' )
				? self::answer( array( 'type' => 'server_error' ), 500 ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				: self::answer( array( 'data' => array( 'id' => 'refmock1', 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$photos = $this->catalog_photos();

		$photos->start( $id );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$base = $this->bases->find( $id );
		self::assertNotNull( $base );
		self::assertSame( CatalogPhotos::FAILED, $base->provider_photos['state'] ?? null );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1/mockups/refmock1' ), 'The scene made before the refusal is removed.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ) );
	}

	public function test_the_blank_product_s_photos_try_the_listed_scenes_and_leave_out_the_refused_ones(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled', 'CloseUp' ) );
		$id = $this->import();

		// Step 78.4: Prodigi has no angled photo of this product.
		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = $this->refusing( array( 'Angled' ) );
		$this->run_catalog_photos( $id );

		$base = $this->bases->find( $id );
		self::assertNotNull( $base );
		self::assertSame( CatalogPhotos::READY, $base->provider_photos['state'] ?? null );
		self::assertSame( array( 'HeadOn', 'Angled', 'CloseUp' ), $this->scenes_asked(), 'Only the listed scenes, each once.' );
		self::assertSame( array( 'HeadOn', 'CloseUp' ), $this->bases->provider( $id )['prodigi_available'] ?? null, 'The refused scene is left out.' );
		self::assertCount( 1, CatalogPhotos::shown( $base )['colors']['white'] ?? array(), 'Without a choice, the product\'s first scene is shown.' );
		self::assertSame( 2, $this->calls_of( 'DELETE', self::API . '/assets/ref1/mockups/refmock1' ), 'Every scene made is removed at Prodigi.' );

		// The administrator chooses among the listed scenes: the owner's list is
		// the truth (ADR-138), so one SKU's refusal does not hide a scene from it.
		$this->base_service()->set_prodigi_scenes( $id, array( 'Angled', 'CloseUp', 'Nowhere' ) );
		self::assertSame( array( 'Angled', 'CloseUp' ), $this->bases->provider( $id )['prodigi_scenes'] ?? null );
	}

	public function test_the_blank_product_s_photo_is_of_the_sku_made_in_the_first_chosen_place_on_the_area_prodigi_has(): void {
		// Step 79.4 (ADR-140): TEE-S is made only in the UK, TEE-M in the EU; the list says "default" first, then "front".
		$this->made_in( 'TEE-S', array( 'GB' ) );
		$this->list_tee_areas( array( 'default', 'front' ) );
		$id = $this->import();

		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = $this->refusing_area( 'default', 'refmock1' );
		$this->run_catalog_photos( $id );

		$base  = $this->bases->find( $id );
		$asked = $this->asked( '/assets/ref1/mockups:fromConfig' );

		self::assertSame( CatalogPhotos::READY, $base?->provider_photos['state'] ?? null );
		self::assertSame(
			array(
				array( 'TEE-M', 'default' ),
				array( 'TEE-M', 'front' ),
			),
			array_map( static fn( array $body ): array => array( $body['catalogueVariantId'] ?? '', $body['printArea'] ?? '' ), $asked ),
			'The EU SKU first; the next print area before the scene counts as refused.'
		);
		self::assertSame( array( 'TEE-M|front' => 'front' ), $this->bases->provider( $id )['prodigi_areas'] ?? null, 'The area that worked is kept.' );

		// Next time the area that worked is asked first.
		$this->run_catalog_photos( $id );
		self::assertSame( 'front', $this->asked( '/assets/ref1/mockups:fromConfig' )[ count( $asked ) ]['printArea'] ?? null );
	}

	public function test_the_blank_product_s_photo_is_of_an_sku_that_has_the_chosen_scene(): void {
		// Review of phase 79: a product of two scene sets (as Prodigi's cork pin boards); only TEE-M's set has Angled.
		$this->listed['prod-tee']           = self::listed_product( array( 'TEE-S', 'TEE-M' ), array( 'HeadOn', 'Angled' ), 'front' );
		$this->listed['prod-tee']['sets']   = array( array( 'HeadOn' ), array( 'Angled' ) );
		$this->listed['prod-tee']['skus']   = array(
			'TEE-S' => 0,
			'TEE-M' => 1,
		);
		$this->listed['prod-tee']['scenes'] = array( 'HeadOn', 'Angled' );
		$this->replace_list();
		$id = $this->import();
		$this->base_service()->set_prodigi_scenes( $id, array( 'Angled' ) );

		$this->run_catalog_photos( $id );

		$base = $this->bases->find( $id );

		self::assertSame( CatalogPhotos::READY, $base?->provider_photos['state'] ?? null );
		self::assertSame( array( array( 'TEE-M', 'Angled' ) ), array_map( static fn( array $body ): array => array( $body['catalogueVariantId'] ?? '', $body['scene'] ?? '' ), $this->asked( '/assets/ref1/mockups:fromConfig' ) ) );
		self::assertSame( 'TEE-M', $base?->provider_photos['sku'] ?? null );
	}

	public function test_a_chosen_scene_prodigi_refused_shows_another_scene_it_made(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled' ) );
		$id = $this->import();
		$this->base_service()->set_prodigi_scenes( $id, array( 'Angled' ) );

		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = $this->refusing( array( 'Angled' ) );
		$this->run_catalog_photos( $id );

		$base = $this->bases->find( $id );

		// Review of phase 79: never "no photos" while Prodigi made one.
		self::assertNotNull( $base );
		self::assertSame( CatalogPhotos::READY, $base->provider_photos['state'] ?? null );
		self::assertCount( 1, CatalogPhotos::shown( $base )['colors']['white'] ?? array() );
	}

	public function test_the_bar_of_the_blank_product_s_photos_says_how_far_they_are_and_how_long_is_left(): void {
		$id   = $this->import();
		$base = function ( array $state ) use ( $id ): BaseProduct {
			$this->bases->set_provider_photos( $id, $state );

			return $this->bases->find( $id ) ?? $this->fail( 'Imported.' );
		};

		// The owner on stg, 2026-12-12: a bar and the time left. Two of four scenes asked in three steps of 30 s each.
		$asking = array(
			'state'    => CatalogPhotos::RUNNING,
			'started'  => 1000,
			'touched'  => 1090,
			'attempts' => 3,
			'task'     => array(
				'want'    => 4,
				'mockups' => array(
					'Angled' => 'm1',
					'HeadOn' => 'm2',
				),
			),
		);

		self::assertSame( array( 'percent' => 33, 'seconds' => 170 ), CatalogPhotos::progress( $base( $asking ), 1100 ), 'Two scenes, the guessed polls and a download at 30 s, less the 10 s since the last step.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array( 'percent' => 89, 'seconds' => 11 ), CatalogPhotos::progress( $base( array( 'pending' => array( 'white' => array() ), 'attempts' => 8 ) + $asking ), 1090 ), 'Only the download is left, at the pace of eight steps in 90 s.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( 91, CatalogPhotos::progress( $base( array( 'attempts' => 40 ) + $asking ), 1090 )['percent'] ?? null, 'Long polls keep it short of full until the photos are kept.' );
		self::assertNull( CatalogPhotos::progress( $base( array( 'state' => CatalogPhotos::READY ) + $asking ) ) );

		// The page's script asks for the state as the job goes on.
		$page   = new BaseProductsPage( $this->bases, new DesignerAssetRepository( $this->wpdb ), 2, 'DKK' );
		$photos = $this->catalog_photos();
		$nonce  = wp_create_nonce( BaseProductsPage::PHOTO_STATUS_ACTION );
		$input  = array(
			'base'  => (string) $id,
			'nonce' => $nonce,
		);

		$photos->start( $id );
		$running = $page->photo_status_response( $input );

		self::assertSame( array( 200, CatalogPhotos::RUNNING ), array( $running['status'], $running['data']['state'] ?? null ) );
		self::assertStringContainsString( '<progress max="100" value="0"', $running['data']['html'] ?? '' );
		self::assertSame( 403, $page->photo_status_response( array( 'nonce' => 'wrong' ) + $input )['status'] );
		self::assertSame( 404, $page->photo_status_response( array( 'base' => '999999' ) + $input )['status'] );

		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			40
		);
		$ready = $page->photo_status_response( $input );

		self::assertSame( CatalogPhotos::READY, $ready['data']['state'] ?? null );
		self::assertStringNotContainsString( '<progress', $ready['data']['html'] ?? '' );
	}

	public function test_a_scene_prodigi_never_finishes_gives_way_to_one_it_finished(): void {
		$this->list_scenes( array( 'Angled', 'HeadOn' ) );
		$id   = $this->import();
		$url  = self::API . '/assets/ref1/mockups/';
		$hung = 0;

		// The stg test 2026-12-12: a notebook's Angled mockup stayed `processing` for 15 minutes; HeadOn is done.
		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = function (): array {
			$last  = end( $this->calls );
			$scene = json_decode( (string) ( $last[2]['body'] ?? '' ), true )['scene'] ?? '';

			return self::answer( array( 'data' => array( 'id' => 'Angled' === $scene ? 'hung1' : 'done1', 'status' => 'processing' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->answers[ 'GET ' . $url . 'hung1' ]                                 = static function () use ( &$hung ): array {
			++$hung;

			return self::answer( array( 'data' => array( 'status' => 'processing', 'result' => array( 'url' => 'https://cdn.example/hung1.png' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->answers[ 'GET ' . $url . 'done1' ]                                 = self::answer( array( 'data' => array( 'status' => 'completed', 'result' => array( 'url' => 'https://cdn.example/done1.png' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->answers['GET https://cdn.example/done1.png']                       = $this->answers['GET https://cdn.example/refmock1.png'];
		$this->answers[ 'DELETE ' . $url . 'hung1' ]                              = self::answer( array(), 204 );
		$this->answers[ 'DELETE ' . $url . 'done1' ]                              = self::answer( array(), 204 );
		$this->run_catalog_photos( $id );

		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( CatalogPhotos::READY, $base->provider_photos['state'] ?? null, 'Never a timeout while another scene is done.' );
		self::assertSame( array( 'HeadOn' ), array_column( CatalogPhotos::shown( $base )['colors']['white'] ?? array(), 'label' ) );
		self::assertLessThanOrEqual( 12, $hung, 'Waited for a few minutes, not the whole budget.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', $url . 'hung1' ), 'The hung mockup is removed at Prodigi too.' );

		// What Prodigi answered stays on the base product for the administrator.
		$trace = array_column( CatalogPhotos::trace( $base ), 3 );

		self::assertMatchesRegularExpression( '/^White sheet \d+×\d+ px sent as asset ref1$/u', $trace[0] ?? '' );
		self::assertContains( 'Angled asked on front: mockup hung1', $trace );
		self::assertContains( 'Asset ref1: ready', $trace );
		self::assertContains( 'Angled: processing, image URL given', $trace );
		self::assertContains( 'Angled: processing, image URL given; HeadOn: completed, image URL given', $trace );
		self::assertSame( array( 'Photos of HeadOn', 'Photos kept' ), array_slice( $trace, -2 ) );
		self::assertGreaterThan( 1, array_column( CatalogPhotos::trace( $base ), 2 )[ array_search( 'Angled: processing, image URL given', $trace, true ) ] ?? 0, 'The same answer is one line with a count.' );
	}

	public function test_an_sku_prodigi_finishes_no_scene_of_gives_way_to_the_next(): void {
		$this->list_scenes( array( 'HeadOn' ) );
		$id  = $this->import();
		$url = self::API . '/assets/ref1/mockups/';

		// The stg test 2026-12-12: every graph notebook stayed `processing` for 13 minutes; the lined one was done in 20 seconds.
		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = function (): array {
			$last = end( $this->calls );
			$sku  = json_decode( (string) ( $last[2]['body'] ?? '' ), true )['catalogueVariantId'] ?? '';

			return self::answer( array( 'data' => array( 'id' => 'TEE-S' === $sku ? 'hungS' : 'doneM', 'status' => 'processing' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->answers[ 'GET ' . $url . 'hungS' ]                                 = self::answer( array( 'data' => array( 'status' => 'processing', 'result' => array( 'url' => 'https://cdn.example/hungS.png' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->answers[ 'GET ' . $url . 'doneM' ]                                 = self::answer( array( 'data' => array( 'status' => 'completed', 'result' => array( 'url' => 'https://cdn.example/doneM.png' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->answers['GET https://cdn.example/doneM.png']                       = $this->answers['GET https://cdn.example/refmock1.png'];
		$this->answers[ 'DELETE ' . $url . 'hungS' ]                              = self::answer( array(), 204 );
		$this->answers[ 'DELETE ' . $url . 'doneM' ]                              = self::answer( array(), 204 );
		$this->run_catalog_photos( $id );

		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( CatalogPhotos::READY, $base->provider_photos['state'] ?? null, 'Never a timeout while another SKU can be photographed.' );
		self::assertSame( array( 'HeadOn' ), array_column( CatalogPhotos::shown( $base )['colors']['white'] ?? array(), 'label' ) );
		self::assertSame( array( 'TEE-S', 'TEE-M' ), array_column( $this->asked( '/assets/ref1/mockups:fromConfig' ), 'catalogueVariantId' ) );
		self::assertSame( 'TEE-M', $base->provider_photos['sku'] ?? null, 'The SKU the photos are of.' );
		self::assertSame( array( 'TEE-S' ), $this->bases->provider( $id )['prodigi_hung'] ?? null, 'Remembered for later photos and the creators\' mockups.' );
		self::assertSame( 'TEE-M', CatalogPhotos::prodigi_sku( $this->bases->provider( $id ), 'white' ), 'Next time the photos start with an SKU Prodigi finishes.' );
		self::assertFalse( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ), 'So the photos are not made again at once.' );

		$page         = new BaseProductsPage( $this->bases, new DesignerAssetRepository( $this->wpdb ), 2, 'DKK' );
		$_GET['base'] = (string) $id;

		try {
			ob_start();
			$page->render();
			$html = (string) ob_get_clean();
		} finally {
			unset( $_GET['base'] );
		}

		self::assertStringContainsString( 'Prodigi never finished a mockup of TEE-S.', $html, 'The administrator sees which SKU is passed over.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', $url . 'hungS' ), 'The hung mockup is removed at Prodigi too.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'One sheet for both SKUs.' );

		$trace = array_column( CatalogPhotos::trace( $base ), 3 );

		self::assertContains( 'Prodigi finished no scene of TEE-S after 11 polls: switched to TEE-M (scenes HeadOn)', $trace );
		self::assertContains( 'HeadOn asked on front: mockup doneM', $trace );
		self::assertSame( array( 'Photos of HeadOn', 'Photos kept' ), array_slice( $trace, -2 ) );
	}

	public function test_the_administrator_chooses_a_transparent_sheet_for_the_blank_product_s_photos(): void {
		$id = $this->import();

		// The owner on stg, 2026-12-13: white by default (Prodigi drew a transparent sheet black on a notebook), transparent by choice.
		self::assertSame( BaseProductRepository::SHEET_WHITE, $this->bases->provider( $id )['prodigi_sheet'] ?? null );
		$this->bases->set_prodigi_sheet( $id, 'black' );
		self::assertSame( BaseProductRepository::SHEET_WHITE, $this->bases->provider( $id )['prodigi_sheet'] ?? null, 'Anything else is white.' );
		$this->bases->set_prodigi_sheet( $id, BaseProductRepository::SHEET_CLEAR );
		self::assertSame( BaseProductRepository::SHEET_CLEAR, $this->bases->provider( $id )['prodigi_sheet'] ?? null );

		$photos = $this->catalog_photos();

		self::assertTrue( $photos->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			1
		);

		$sheet = (string) ( array_values( array_filter( $this->calls, static fn( array $call ): bool => 'PUT' === $call[0] ) )[0][2]['body'] ?? '' );
		$base  = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertStringContainsString( 'tRNS', $sheet, 'Transparent.' );
		self::assertMatchesRegularExpression( '/^Transparent sheet \d+×\d+ px sent as asset ref1$/u', array_column( CatalogPhotos::trace( $base ), 3 )[0] ?? '' );
	}

	public function test_a_test_with_a_visible_sheet_shows_what_prodigi_finished_and_keeps_nothing(): void {
		$id     = $this->import();
		$photos = $this->catalog_photos();

		// The stg test 2026-12-12: whether Prodigi finishes a coloured sheet when the transparent one hangs.
		self::assertTrue( $photos->start( $id, false, true ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			40
		);

		$base  = $this->bases->find( $id );
		$sheet = (string) ( array_values( array_filter( $this->calls, static fn( array $call ): bool => 'PUT' === $call[0] ) )[0][2]['body'] ?? '' );

		self::assertNotNull( $base );
		self::assertSame( array( CatalogPhotos::FAILED, CatalogPhotos::TEST_SHEET, 'HeadOn' ), array( $base->provider_photos['state'] ?? null, $base->provider_photos['error'] ?? null, $base->provider_photos['detail'] ?? null ) );
		self::assertNull( CatalogPhotos::shown( $base ), 'The test photos are never kept.' );
		self::assertStringStartsWith( "\x89PNG", $sheet );
		self::assertStringNotContainsString( 'tRNS', $sheet, 'The sheet is visible.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'Nothing stays at Prodigi.' );
		self::assertMatchesRegularExpression( '/^Visible test sheet \d+×\d+ px sent as asset ref1$/u', array_column( CatalogPhotos::trace( $base ), 3 )[0] ?? '' );
		self::assertSame( 'Stopped: test_sheet (HeadOn)', array_column( CatalogPhotos::trace( $base ), 3 )[ count( CatalogPhotos::trace( $base ) ) - 1 ] ?? null );
	}

	public function test_the_administrator_sees_the_blank_product_s_photos_on_the_base_product(): void {
		$id = $this->import();
		$this->run_catalog_photos( $id );

		$base  = $this->bases->find( $id );
		$photo = CatalogPhotos::shown( $base ?? $this->fail( 'Imported.' ) )['colors']['white'][0]['id'] ?? 0;

		self::assertGreaterThan( 0, $photo );

		// The owner on stg, 2026-12-12: the photos creators see are shown in wp-admin too.
		$page         = new BaseProductsPage( $this->bases, new DesignerAssetRepository( $this->wpdb ), 2, 'DKK' );
		$_GET['base'] = (string) $id;

		try {
			ob_start();
			$page->render();
			$html = (string) ob_get_clean();
		} finally {
			unset( $_GET['base'] );
		}

		self::assertStringContainsString( 'action=' . DesignerAssetDownload::ACTION . '&#038;asset=' . $photo, $html );
		self::assertStringContainsString( '<figcaption>' . esc_html( ProdigiScenes::label( 'HeadOn' ) ) . '</figcaption>', $html );
	}

	public function test_the_blank_product_s_photos_are_made_again_when_their_sku_is_no_longer_first(): void {
		$id = $this->import();
		$this->run_catalog_photos( $id );

		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( array( CatalogPhotos::READY, 'TEE-S' ), array( $base->provider_photos['state'] ?? null, $base->provider_photos['sku'] ?? null ) );
		self::assertFalse( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ) );

		// Review of phase 79: the photo's SKU is switched off by hand, so the photos are of another one now.
		$this->base_service()->set_prodigi_skus( $id, array(), array( 'TEE-S' ) );
		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertTrue( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ) );
		self::assertSame( 'TEE-M', CatalogPhotos::prodigi_sku( $this->bases->provider( $id ) ?? array(), 'white' ) );
	}

	public function test_an_empty_answer_of_prodigi_is_asked_again_later_and_then_given_up(): void {
		$id      = $this->import();
		$photos  = $this->catalog_photos();
		$later   = array();
		$uploads = $this->calls_of( 'POST', self::API . '/assets' );

		// Prodigi has no photo of the one scene.
		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = $this->refusing( array( 'HeadOn' ) );
		$photos->start( $id );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos, &$later ): void {
				if ( CatalogPhotos::RETRY_HOOK === $hook ) {
					$later = $args;

					return;
				}

				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$base  = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$state = $base->provider_photos;

		self::assertSame( array( CatalogPhotos::WAITING, 1 ), array( $state['state'] ?? null, $state['empty'] ?? null ), 'Not final (ADR-140).' );
		self::assertGreaterThan( time() + 500, (int) ( $state['retry_at'] ?? 0 ) );
		self::assertSame( array( $id, $state['job'] ?? null ), $later );
		self::assertFalse( CatalogPhotos::stale( $base, $this->bases->provider( $id ) ), 'The retry is its own job.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'What was saved goes in between.' );

		// Asked again three times in all, then given up.
		$photos->retry( ...$later );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				if ( CatalogPhotos::RETRY_HOOK === $hook ) {
					$photos->retry( $args[0] ?? 0, $args[1] ?? 0 );
				} else {
					$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
				}
			},
			80
		);

		$state = $this->bases->find( $id )?->provider_photos;

		self::assertSame( array( CatalogPhotos::FAILED, 'no_photos', count( CatalogPhotos::EMPTY_DELAYS ) ), array( $state['state'] ?? null, $state['error'] ?? null, $state['empty'] ?? null ) );
		self::assertSame( $uploads + 1 + count( CatalogPhotos::EMPTY_DELAYS ), $this->calls_of( 'POST', self::API . '/assets' ), 'One try and three more.' );
	}

	public function test_a_server_error_or_timeout_is_asked_again_and_the_photos_are_made(): void {
		$id    = $this->import();
		$calls = 0;

		$this->answers[ 'POST ' . self::API . '/assets/ref1/mockups:fromConfig' ] = static function () use ( &$calls ): array|WP_Error {
			++$calls;

			return match ( $calls ) {
				1 => self::answer( array( 'message' => 'Bad gateway' ), 502 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				2 => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
				default => self::answer( array( 'data' => array( 'id' => 'refmock1', 'status' => 'pending' ) ), 202 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			};
		};
		$this->run_catalog_photos( $id );

		self::assertSame( CatalogPhotos::READY, $this->bases->find( $id )?->provider_photos['state'] ?? null, 'Step 79.4 (ADR-140): a 5xx and a timeout are asked again.' );
		self::assertSame( 3, $calls );
		self::assertTrue( ( new ProdigiException( ProdigiException::FAILED, 0, '', '', false, 503 ) )->retryable() );
		self::assertFalse( ( new ProdigiException( ProdigiException::FAILED, 0, '', '', false, 400 ) )->retryable() );
	}

	public function test_a_design_s_mockup_tries_the_sku_s_other_print_areas_before_a_scene_counts_as_refused(): void {
		$this->list_tee_areas( array( 'default', 'front' ) );
		$base    = $this->import();
		$version = $this->submit( false, true, false, $base );
		$mockups = $this->mockups();

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = $this->refusing_area( 'default', 'mock1' );
		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'default', 'front' ), array_column( $this->asked( '/assets/asset1/mockups:fromConfig' ), 'printArea' ) );
		self::assertSame( array(), $this->bases->provider( $base )['prodigi_refused'] ?? null, 'Not refused: another print area had it.' );
		self::assertSame( array( 'TEE-S|front' => 'front' ), $this->bases->provider( $base )['prodigi_areas'] );
	}

	public function test_a_finished_import_starts_the_blank_product_s_photos(): void {
		$seen   = array();
		$listen = static function ( mixed $base ) use ( &$seen ): void {
			$seen[] = $base;
		};

		// Step 79.6: the import says when it is ready, and ProductDesignerModule starts the photos on it.
		add_action( CatalogImport::READY_ACTION, $listen );

		try {
			$id = $this->import();
		} finally {
			remove_action( CatalogImport::READY_ACTION, $listen );
		}

		self::assertSame( array( $id ), $seen, 'Once, when the import is done.' );

		$photos = $this->catalog_photos();

		self::assertTrue( $photos->start( $id ) );
		self::assertContains( CatalogPhotos::HOOK, $this->queue->pending_hooks() );
	}

	public function test_the_poll_budget_ends_the_blank_product_s_photos_and_is_logged(): void {
		$id = $this->import();
		$this->answers[ 'GET ' . self::API . '/assets/ref1/mockups/refmock1' ] = self::answer( array( 'data' => array( 'status' => 'pending' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$log    = new RecordingLogger();
		$photos = $this->catalog_photos( $log );

		$photos->start( $id );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			CatalogPhotos::MAX_POLLS + 20
		);

		$base = $this->bases->find( $id );

		self::assertSame( array( CatalogPhotos::FAILED, 'timeout' ), array( $base?->provider_photos['state'] ?? null, $base?->provider_photos['error'] ?? null ) );
		self::assertContains( 'The provider photos of a base product used their whole poll budget.', array_column( $log->at( 'warning' ), 'message' ) );
		// The stg test 2026-12-12: Prodigi's last answer is kept and logged.
		self::assertSame( 'HeadOn: pending, no image URL', $base?->provider_photos['detail'] ?? null );
		self::assertContains( 'HeadOn: pending, no image URL', array_column( array_column( $log->at( 'warning' ), 'context' ), 'detail' ) );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'Nothing stays at Prodigi.' );
	}

	public function test_a_409_on_the_blank_product_s_photos_is_asked_again(): void {
		$id    = $this->import();
		$url   = 'POST ' . self::API . '/assets/ref1/mockups:fromConfig';
		$made  = $this->answers[ $url ];
		$asked = 0;

		$this->answers[ $url ] = static function () use ( &$asked, $made ): mixed {
			return 1 === ++$asked ? self::answer( array( 'type' => 'asset_not_ready' ), 409 ) : $made; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->run_catalog_photos( $id );

		self::assertSame( CatalogPhotos::READY, $this->bases->find( $id )?->provider_photos['state'] ?? null );
		self::assertSame( 2, $asked );
	}

	public function test_a_refusal_on_one_side_never_hides_the_scene_on_another(): void {
		$version = $this->submit();
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );

		// Step 79.4/79.6 (ADR-140): HeadOn was refused on the back only.
		$this->bases->add_prodigi_refused( $base, array( 'TEE-S|back|HeadOn', 'TEE-M|back|HeadOn' ) );
		$mockups = $this->mockups();
		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'The front is asked as before.' );

		// Refused on the front too: the creator's image stays and Prodigi is not asked.
		$this->bases->add_prodigi_refused( $base, array( 'TEE-S|front|HeadOn', 'TEE-M|front|HeadOn' ) );
		$again = $this->submit( false, true, false, $base );
		$mockups->submitted( $again );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $again )['mockup_state'] ?? null );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'Not asked again.' );
	}

	public function test_a_design_s_mockup_is_of_the_sku_made_in_the_first_chosen_place_whatever_its_size(): void {
		// Step 79.6 (ADR-139, ADR-140): the small tee is made only in the UK, the medium one in the EU.
		$this->made_in( 'TEE-S', array( 'GB' ) );
		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'TEE-M' ), array_values( array_unique( array_column( $this->asked( '/assets/asset1/mockups:fromConfig' ), 'catalogueVariantId' ) ) ) );
	}

	public function test_a_design_s_mockup_passes_over_an_sku_prodigi_finished_no_mockup_of(): void {
		$version = $this->submit();
		$base_id = (int) ( $this->products->version( $version )['base_id'] ?? 0 );

		// The stg test 2026-12-12: the blank product's photos found that Prodigi never finishes the small tee.
		$this->bases->add_prodigi_hung( $base_id, array( 'TEE-S' ) );
		self::assertSame( array( 'TEE-S' ), $this->bases->provider( $base_id )['prodigi_hung'] ?? null );

		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'TEE-M' ), array_values( array_unique( array_column( $this->asked( '/assets/asset1/mockups:fromConfig' ), 'catalogueVariantId' ) ) ) );

		// Every graph notebook hung: the lined one of the same size stands in (the cover is the same).
		$ref                  = 'prod-spiral-notebooks-custom-cover';
		$this->listed[ $ref ] = self::listed_product( array( 'NB-GRAPH', 'NB-LINED', 'NB-GRAPH-A4', 'NB-LINED-A4' ), array( 'HeadOn' ), 'default' );
		$this->replace_list();

		$known = array(
			'graph' => array(
				'14.8x21cm' => 'NB-GRAPH',
				'21x29.7cm' => 'NB-GRAPH-A4',
			),
			'lined' => array(
				'14.8x21cm' => 'NB-LINED',
				'21x29.7cm' => 'NB-LINED-A4',
			),
		);

		self::assertSame( array( 'NB-LINED' ), ( new ReflectionMethod( ProdigiMockups::class, 'stand_ins' ) )->invoke( null, $known, 'graph', array( '14.8x21cm' ), null, $ref, array( 'NB-GRAPH', 'NB-GRAPH-A4' ) ) );
		self::assertSame( array(), ( new ReflectionMethod( ProdigiMockups::class, 'stand_ins' ) )->invoke( null, $known, 'graph', array( '14.8x21cm' ), null, $ref, array( 'NB-GRAPH', 'NB-LINED' ) ), 'Never an SKU that hung too.' );
	}

	public function test_the_provider_data_is_changed_by_one_compare_and_set_and_old_refusals_go(): void {
		$id    = $this->import();
		$table = Tables::name( $this->wpdb, Tables::DESIGNER_BASES );
		$raw   = json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT provider_template FROM %i WHERE id = %d', $table, $id ) ), true ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A test reads the row.

		self::assertIsArray( $raw );
		$raw['prodigi_refused'] = array( 'TEE-S|HeadOn' );
		$this->wpdb->update( $table, array( 'provider_template' => (string) wp_json_encode( $raw ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A test writes the row.
		self::assertSame( array(), $this->bases->provider( $id )['prodigi_refused'] ?? null, 'A key of 78.4 is no longer read.' );

		// Another writer changes the row between our read and our write: our write is made again on what it wrote.
		$done  = false;
		$sneak = function ( string $query ) use ( &$done, $id ): string {
			if ( ! $done && str_starts_with( ltrim( $query ), 'UPDATE' ) && str_contains( $query, 'provider_template' ) ) {
				$done = true;
				$this->bases->set_prodigi_available( $id, array( 'Angled' ) );
			}

			return $query;
		};

		add_filter( 'query', $sneak );

		try {
			$this->bases->add_prodigi_refused( $id, array( 'TEE-S|front|HeadOn', 'TEE-S|HeadOn' ) );
		} finally {
			remove_filter( 'query', $sneak );
		}

		$provider = $this->bases->provider( $id );

		self::assertTrue( $done );
		self::assertSame( array( 'Angled' ), $provider['prodigi_available'] ?? null, 'The other writer\'s change stays.' );
		self::assertSame( array( 'TEE-S|front|HeadOn' ), $provider['prodigi_refused'], 'Ours is made on top; the old key goes.' );
	}

	public function test_a_product_prodigi_makes_no_mockups_of_is_never_asked_for_them(): void {
		$version = $this->submit();
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );

		// A base product imported before the list said so (step 79.2: such a product can no longer be imported).
		$this->list_product( 'prod-tee', array() );
		$uploads = $this->calls_of( 'POST', self::API . '/assets' );

		$this->run_catalog_photos( $base );

		self::assertSame( ProdigiException::UNAVAILABLE, $this->bases->find( $base )?->provider_photos['error'] ?? null );
		self::assertSame( $uploads, $this->calls_of( 'POST', self::API . '/assets' ), 'Nothing is uploaded for the photos.' );

		$ingests = $this->calls_of( 'POST', self::API . '/assets:ingest' );
		$mockups = $this->mockups();
		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( $ingests, $this->calls_of( 'POST', self::API . '/assets:ingest' ), 'Nor for the design\'s mockups.' );
	}

	/**
	 * A fake answer to a mockup of the reference: 422 for the refused scenes,
	 * 400 for those refused outright, else made.
	 *
	 * @phpstan-param list<string> $refused
	 * @phpstan-param list<string> $outright
	 *
	 * @param string[] $refused  Scenes without a mockup (422).
	 * @param string[] $outright Scenes refused with 400.
	 * @return callable(): array<string, mixed>
	 */
	private function refusing( array $refused, array $outright = array() ): callable {
		return function () use ( $refused, $outright ): array {
			$last  = end( $this->calls );
			$scene = (string) ( json_decode( (string) ( $last[2]['body'] ?? '' ), true )['scene'] ?? '' );

			if ( in_array( $scene, $outright, true ) ) {
				return self::answer( array( 'type' => 'invalid_print_area' ), 400 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}

			return in_array( $scene, $refused, true )
				? self::answer( array( 'type' => 'mockup_unavailable' ), 422 ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				: self::answer( array( 'data' => array( 'id' => 'refmock1', 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
	}

	/**
	 * Runs the photos of the blank product to their end.
	 *
	 * @param int $id Base product.
	 */
	private function run_catalog_photos( int $id ): void {
		$photos = $this->catalog_photos();

		$photos->start( $id );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			40
		);
	}

	/**
	 * The bodies of the mockups asked of an asset, in order.
	 *
	 * @param string $path The call's path, e.g. `/assets/ref1/mockups:fromConfig`.
	 * @return list<array<mixed>>
	 */
	private function asked( string $path ): array {
		$bodies = array();

		foreach ( $this->calls as $call ) {
			if ( 'POST' === $call[0] && self::API . $path === $call[1] ) {
				$body     = json_decode( (string) ( $call[2]['body'] ?? '' ), true );
				$bodies[] = is_array( $body ) ? $body : array();
			}
		}

		return $bodies;
	}

	/**
	 * A fake answer to a mockup: 422 on one print area, else made.
	 *
	 * @param string $area   The print area Prodigi has no mockup on.
	 * @param string $mockup The id of a mockup made.
	 * @return callable(): array<string, mixed>
	 */
	private function refusing_area( string $area, string $mockup ): callable {
		return function () use ( $area, $mockup ): array {
			$last = end( $this->calls );
			$sent = (string) ( json_decode( (string) ( $last[2]['body'] ?? '' ), true )['printArea'] ?? '' );

			return $sent === $area
				? self::answer( array( 'type' => 'mockup_unavailable' ), 422 ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				: self::answer( array( 'data' => array( 'id' => $mockup, 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
	}

	/**
	 * Gives the tee's SKUs in the test list these print areas, the first to
	 * try first (step 79.4).
	 *
	 * @phpstan-param list<string> $areas
	 *
	 * @param string[] $areas Print areas.
	 */
	private function list_tee_areas( array $areas ): void {
		foreach ( array( 'TEE-S', 'TEE-M', 'TEE-XL' ) as $sku ) {
			$this->listed['prod-tee']['area'][ $sku ]  = $areas[0];
			$this->listed['prod-tee']['areas'][ $sku ] = $areas;
		}

		$this->replace_list();
	}

	/**
	 * The scenes asked of the reference, in order.
	 *
	 * @return list<string>
	 */
	private function scenes_asked(): array {
		return array_map( static fn( array $call ): string => (string) ( json_decode( (string) ( $call[2]['body'] ?? '' ), true )['scene'] ?? '' ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/assets/ref1/mockups:fromConfig' === $call[1] ) ) );
	}

	public function test_starting_a_job_that_stopped_answering_again_removes_what_it_left_and_ends_its_steps(): void {
		$id      = $this->import();
		$uploads = $this->calls_of( 'POST', self::API . '/assets' );
		$photos  = $this->catalog_photos();
		$runner  = static function ( string $hook, array $args ) use ( $photos ): void {
			$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
		};

		self::assertTrue( $photos->start( $id ) );
		self::assertTrue( $this->queue->run_next( $runner ), 'The asset is uploaded.' );

		// The job says nothing for half an hour; its next step is still queued.
		$state            = $this->bases->find( $id )->provider_photos ?? array();
		$state['started'] = (int) ( $state['started'] ?? 0 ) - CatalogPhotos::STALE_AFTER;
		$this->bases->set_provider_photos( $id, $state );

		// Review 2.13.0: the last step counts, so a job that took a step lately is still at work.
		self::assertTrue( $photos->start( $id ) );
		self::assertSame( 0, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'A job that answered lately is left alone.' );

		$state['touched'] = (int) ( $state['touched'] ?? 0 ) - CatalogPhotos::STALE_AFTER;
		$this->bases->set_provider_photos( $id, $state );
		self::assertSame( 'ref1', $state['task']['asset'] ?? null );

		self::assertTrue( $photos->start( $id ) );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/ref1' ), 'The stopped job\'s asset is removed at Prodigi.' );

		$this->queue->drain( $runner, 20 );

		$base = $this->bases->find( $id );
		self::assertNotNull( $base );
		self::assertSame( CatalogPhotos::READY, $base->provider_photos['state'] ?? null );
		self::assertCount( 1, CatalogPhotos::shown( $base )['colors']['white'] ?? array(), 'One job made the photos; the stopped one\'s steps ended.' );
		self::assertSame( $uploads + 2, $this->calls_of( 'POST', self::API . '/assets' ), 'Two uploads: the stopped job\'s and the new one\'s.' );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets/ref1/mockups:fromConfig' ), 'The stopped job\'s queued step did nothing.' );
	}

	public function test_the_administrator_has_failed_mockups_made_again(): void {
		$version = $this->submit();
		$mockups = $this->mockups();
		$review  = new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} );
		$status  = 'GET ' . self::API . '/assets/asset1/mockups/mock1';
		$done    = $this->answers[ $status ];
		$restart = static function ( mixed $id ) use ( $mockups ): void {
			$mockups->submitted( $id );
		};

		$this->answers[ $status ] = self::answer( array( 'data' => array( 'status' => 'failed' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::FAILED, $this->products->version( $version )['mockup_state'] ?? null );

		$this->answers[ $status ] = $done;

		add_action( DesignerReview::MOCKUPS_RESTART, $restart );

		try {
			$review->restart_mockups( $version );
		} finally {
			remove_action( DesignerReview::MOCKUPS_RESTART, $restart );
		}

		self::assertSame( PrintfulMockups::RUNNING, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertCount( 1, ( new ProviderTaskRepository( $this->wpdb ) )->for_version( $version ), 'The failed task is gone; one new task.' );

		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 1, (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', $this->table( Tables::AUDIT_LOG ), 'designer_mockups_restarted' ) ) );

		try {
			$review->restart_mockups( $version );
			self::fail( 'Mockups that are in are not made again.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_PENDING, $e->reason() );
		}
	}

	public function test_mockups_are_not_made_again_while_a_task_is_still_at_work(): void {
		$version = $this->submit();
		$review  = new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} );
		$tasks   = new ProviderTaskRepository( $this->wpdb );

		// A task still at work, e.g. a provider job that has not stopped yet.
		$tasks->create( $version, 'printful', 'back', '{}' );
		$this->products->set_mockup_state( $version, PrintfulMockups::FAILED );

		try {
			$review->restart_mockups( $version );
			self::fail( 'A task at work is never thrown away.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::MOCKUPS_PENDING, $e->reason() );
		}

		self::assertCount( 1, $tasks->for_version( $version ) );

		wp_set_current_user( $this->creator_user );

		try {
			$review->restart_mockups( $version );
			self::fail( 'Only an administrator.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_AUTHORIZED, $e->reason() );
		}
	}

	public function test_the_administrator_s_scenes_give_the_side_s_image_and_extra_shop_images(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled', 'CloseUpTech' ) );
		$version = $this->submit();
		$mockups = $this->mockups();
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );
		$made    = 0;

		$this->base_service()->set_prodigi_scenes( $base, array( 'Angled', 'HeadOn', 'Nonsense' ) );
		self::assertSame( array( 'HeadOn', 'Angled' ), $this->bases->provider( $base )['prodigi_scenes'] ?? null, 'The product\'s scenes only, in their own order.' );

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = static function () use ( &$made ): array {
			return self::answer( array( 'data' => array( 'id' => 'mock' . ( ++$made ), 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};
		$this->answers += $this->asset_answers( 'asset1', 'mock2' );

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );

		$scenes = array_map( static fn( array $call ): string => (string) ( json_decode( (string) ( $call[2]['body'] ?? '' ), true )['scene'] ?? '' ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/assets/asset1/mockups:fromConfig' === $call[1] ) ) );

		self::assertSame( array( 'HeadOn', 'Angled' ), $scenes );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( 300, $files['mockups']['front']['white']['width'] ?? 0, 'The first scene replaces the side\'s image.' );
		self::assertSame( 300, $files['mockups'][ SubmissionFiles::SCENE . '0' ]['white']['width'] ?? 0, 'The second is an extra shop image.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock2' ) );
		self::assertSame( array( 'TEE-S|front|HeadOn', 'TEE-S|front|Angled' ), array_keys( $this->bases->provider( $base )['prodigi_masks'] ?? array() ), 'A shape per scene, keyed as the design\'s mockups are (phase 63).' );
		self::assertSame( array( 'HeadOn', 'Angled' ), array_map( static fn( array $call ): string => (string) ( json_decode( (string) ( $call[2]['body'] ?? '' ), true )['scene'] ?? '' ), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/assets/ref1/mockups:fromConfig' === $call[1] ) ) ), 'The reference is made in each scene.' );
	}

	public function test_the_first_scene_prodigi_has_takes_the_side_s_place(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled' ) );
		$version = $this->submit();
		$mockups = $this->mockups();
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );

		$this->base_service()->set_prodigi_scenes( $base, array( 'HeadOn', 'Angled' ) );

		// No head-on photo of this product; the angled one is there (review 62.4).
		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = function (): array {
			$last = end( $this->calls );

			return 'HeadOn' === ( json_decode( (string) ( $last[2]['body'] ?? '' ), true )['scene'] ?? '' )
				? self::answer( array( 'type' => 'mockup_unavailable' ), 422 ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				: self::answer( array( 'data' => array( 'id' => 'mock1', 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};

		$mockups->submitted( $version );
		$this->drain( $mockups );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 300, $files['mockups']['front']['white']['width'] ?? 0, 'The angled photo replaces the side\'s image.' );
		self::assertArrayNotHasKey( SubmissionFiles::SCENE . '0', $files['mockups'], 'No extra image.' );
		self::assertSame( array( 'TEE-S|front|HeadOn' ), $this->bases->provider( $base )['prodigi_refused'] ?? null, 'Step 78.4: the refused scene is remembered for the SKU, on its print area (step 79.4).' );

		// The next design does not ask for it again.
		$asked = $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' );
		$next  = $this->submit( false, true, false, $base );
		$mockups->submitted( $next );
		$this->drain( $mockups );

		self::assertSame( $asked + 1, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'Only the angled scene.' );
	}

	public function test_no_scene_ticked_keeps_the_designer_s_images_and_sends_nothing(): void {
		$this->list_scenes( array( 'HeadOn', 'Angled' ) );
		$version = $this->submit();
		$mockups = $this->mockups();
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );

		$this->base_service()->set_prodigi_scenes( $base, array() );

		$found = $this->bases->find( $base );

		self::assertNotNull( $found );
		self::assertFalse( $mockups->can_preview( $found ), 'No "See the finished product" without a scene.' );

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertNotSame( PrintfulMockups::RUNNING, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNull( $this->call( 'POST', self::API . '/assets:ingest' ), 'Nothing is sent to Prodigi.' );
	}

	public function test_an_image_that_is_not_there_yet_is_fetched_at_the_next_look(): void {
		$version = $this->submit();
		$mockups = $this->mockups();
		$image   = $this->answers['GET https://cdn.example/mock.png'];
		$tries   = 0;

		// As Prodigi's storage answered 2026-11-28: the mockup says "completed" 5–26 s before its image exists.
		$this->answers['GET https://cdn.example/mock.png'] = static function () use ( &$tries, $image ): array {
			return 1 === ++$tries ? array( 'response' => array( 'code' => 404 ), 'headers' => array(), 'body' => '<Error><Code>BlobNotFound</Code></Error>' ) : $image; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 2, $tries );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( 300, $files['mockups']['front']['white']['width'] ?? 0 );
	}

	public function test_a_422_of_another_kind_is_a_failure_not_a_missing_mockup(): void {
		$version = $this->submit();
		$mockups = $this->mockups();

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = self::answer( array( 'type' => 'validation_error', 'message' => 'Unknown print area.' ), 422 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::FAILED, $this->products->version( $version )['mockup_state'] ?? null, 'A wrong print area must reach the administrator.' );
	}

	public function test_prodigi_is_asked_again_shortly_while_an_asset_is_not_ready(): void {
		$version = $this->submit();
		$mockups = $this->mockups();
		$asked   = 0;

		// As Prodigi answered in the sandbox, 2026-11-28: 409 first, 202 twenty seconds later.
		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = static function () use ( &$asked ): array {
			return 1 === ++$asked
				? self::answer( array( 'type' => 'asset_not_ready', 'message' => 'The asset\'s preview images are still being generated.' ), 409 ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				: self::answer( array( 'data' => array( 'id' => 'mock1', 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 2, $asked );
		self::assertContains( 10, array_column( array_filter( $this->queue->queued, static fn( array $job ): bool => ProdigiMockups::HOOK === $job['hook'] ), 'delay' ), 'Asked again after a few seconds.' );
	}

	public function test_the_whole_catalogue_is_an_overview_by_words_and_category(): void {
		$get = 'GET ' . self::API;

		$this->answers[ $get . '/catalogue/products?limit=100&offset=0' ]                   = self::answer(
			array(
				'data' => array(
					array( 'id' => 'prod-tee', 'name' => 'Classic tee', 'category' => 'apparel/tees' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'prod-poster', 'name' => 'Art poster', 'category' => 'wall-art/posters' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'prod-gaming-mats', 'name' => 'Gaming mats', 'category' => '' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
			)
		);
		$this->answers[ $get . '/catalogue/products?category=wall-art&limit=100&offset=0' ] = self::answer( array( 'data' => array( array( 'id' => 'prod-poster', 'name' => 'Art poster', 'category' => 'wall-art/posters' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->answers[ $get . '/catalogue/categories?limit=100&offset=0' ]                 = self::answer(
			array(
				'data' => array(
					array( 'id' => 'wall-art', 'name' => 'Wall art' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'wall-art/posters', 'name' => 'Posters', 'parentId' => 'wall-art' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'id' => 'apparel/tees', 'name' => 'T-shirts', 'parentId' => 'apparel' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
			)
		);

		$this->list_product( 'prod-gaming-mats', array( 'GLOBAL-GAMINGMAT' ), array( 'GLOBAL-GAMINGMAT-XL', 'GLOBAL-GAMINGMAT-XXL' ) );

		$catalog = new ProdigiCatalog( $this->api );
		$all     = $catalog->browse( '' );

		self::assertSame( array( 'prod-poster', 'prod-tee', 'prod-gaming-mats' ), array_column( $all['products'], 'id' ), 'Every product with mockups, by name, also one without a category.' );
		self::assertSame( array( 3, 1, 1 ), array( $all['total'], $all['page'], $all['pages'] ) );
		self::assertSame( array( 1, 3 ), array( $all['products'][2]['usable'], $all['products'][2]['total'] ), 'Step 79.2: 1 of 3 variants can be used.' );

		// Step 79.2: a product the list gives no mockups is not shown, nor one it does not know.
		$this->list_product( 'prod-gaming-mats', array() );
		self::assertSame( array( 'prod-poster', 'prod-tee' ), array_column( $catalog->browse( '' )['products'], 'id' ) );
		$this->listed = array();
		$this->replace_list();
		self::assertSame( array(), $catalog->browse( '' )['products'] );
		$this->list_scenes( array( 'HeadOn' ) );
		$this->list_product( 'prod-gaming-mats', array( 'GLOBAL-GAMINGMAT' ) );
		self::assertSame( array( 'prod-gaming-mats' ), array_column( $catalog->browse( 'GAMING mat' )['products'], 'id' ), 'All the words, in any case.' );
		self::assertSame( array( 'prod-poster' ), array_column( $catalog->browse( '', 'wall-art' )['products'], 'id' ), 'Prodigi\'s own filter with its subcategories.' );

		$calls = count( $this->calls );

		$catalog->browse( 'tee' );
		self::assertCount( $calls, $this->calls, 'The list is cached.' );
		self::assertSame(
			array(
				'apparel/tees'     => 'T-shirts',
				'wall-art'         => 'Wall art',
				'wall-art/posters' => 'Wall art › Posters',
			),
			$catalog->category_labels()
		);
		$this->assert_never_ordered();
	}

	public function test_the_signed_print_files_are_reached_through_the_rest_routes(): void {
		$version  = $this->submit( true, false );
		$signed   = new SignedPrintFiles( $this->products, $this->files );
		$register = static function () use ( $signed ): void {
			$signed->register_routes();
		};

		add_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server for the test.
		rest_get_server();

		try {
			// The shared design and a colour design (ADR-096): WordPress itself must match the route (1.7.0 to 1.7.5 it never did).
			foreach ( array( '', 'd1' ) as $design ) {
				$url   = SignedPrintFiles::url( $version, 'front', null, $design );
				$query = array();

				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

				$route = is_string( $query['rest_route'] ?? null ) ? $query['rest_route'] : (string) preg_replace( '#^.*?/' . rest_get_url_prefix() . '#', '', (string) wp_parse_url( $url, PHP_URL_PATH ) );
				$get   = new WP_REST_Request( 'GET', $route );

				unset( $query['rest_route'] );
				$get->set_query_params( $query );

				$answer = rest_do_request( $get );

				self::assertSame( 200, $answer->get_status(), $route . ': ' . (string) wp_json_encode( $answer->get_data() ) );
				self::assertSame( 'image/png', $answer->get_headers()['Content-Type'] ?? null );
				self::assertStringNotContainsString( '@', $url, 'WordPress matches routes with @ as the delimiter.' );
			}

			$get = new WP_REST_Request( 'GET', '/merchboard/v1/designer-print/' . $version . '/front' );
			$get->set_query_params(
				array(
					'expires'   => (string) ( time() + 60 ),
					'signature' => 'forged',
				)
			);
			self::assertSame( 404, rest_do_request( $get )->get_status(), 'A forged signature is refused.' );
		} finally {
			remove_action( 'rest_api_init', $register );
			$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		}
	}

	public function test_a_draft_is_previewed_at_prodigi_and_nothing_stays(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();

		$base = $this->bases->find( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) );

		self::assertNotNull( $base );
		self::assertTrue( $mockups->can_preview( $base ) );

		$mockups->start_preview( $version );

		$ingest = json_decode( (string) ( $this->call( 'POST', self::API . '/assets:ingest' )[2]['body'] ?? '' ), true );

		self::assertStringContainsString( '/designer-print/' . $version . '/front', urldecode( (string) ( $ingest['url'] ?? '' ) ), 'The draft\'s print file, signed.' );
		self::assertContains( ProdigiMockups::PREVIEW_HOOK, $this->queue->pending_hooks(), 'An abandoned preview is cleaned later.' );
		self::assertSame( 'pending', $mockups->preview( $version )['status'] );

		self::assertSame( array( 'catalogueVariantId' => 'TEE-S', 'printArea' => 'front', 'scene' => 'HeadOn' ), json_decode( (string) ( $this->call( 'POST', self::API . '/assets/asset1/mockups:fromConfig' )[2]['body'] ?? '' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertNull( $this->call( 'POST', self::API . '/products' ) );

		$calls = count( $this->calls );

		self::assertSame( 'pending', $mockups->preview( $version )['status'] );
		self::assertCount( $calls, $this->calls, 'Prodigi is asked at most every few seconds.' );

		$this->rewind( $version );
		$done = $mockups->preview( $version );

		self::assertSame( 'done', $done['status'] );
		self::assertSame( array( array( 'front', 'white' ) ), array_map( static fn( array $image ): array => array( $image['side'], $image['color'] ), $done['images'] ) );
		self::assertStringStartsWith( 'data:image/png;base64,', $done['images'][0]['url'] );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
		$again = $mockups->preview( $version );

		self::assertSame( 'done', $again['status'], 'A lost answer can be asked for again.' );
		self::assertSame( $done['images'][0]['url'] ?? null, $again['images'][0]['url'] ?? null );
		self::assertSame( DesignerProductRepository::DRAFT, $this->products->version( $version )['status'] ?? null, 'The draft stays a draft.' );
		$this->assert_never_ordered();
	}

	public function test_an_asset_counts_as_ready_once_prodigi_knows_its_dimensions(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();
		$asset   = 'GET ' . self::API . '/assets/asset1';

		// Prodigi's v5 says "processing" for good (2026-11-08); the dimensions tell when it is done.
		$this->answers[ $asset ] = self::answer( array( 'data' => array( 'id' => 'asset1', 'status' => 'processing', 'dimensions' => array() ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->start_preview( $version );
		$mockups->preview( $version );
		self::assertNull( $this->call( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'Not done yet: no mockup is asked for.' );

		$this->answers[ $asset ] = self::answer( array( 'data' => array( 'id' => 'asset1', 'status' => 'processing', 'dimensions' => array( 'widthPx' => 7970, 'heightPx' => 3910 ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->rewind( $version );
		$mockups->preview( $version );
		self::assertNotNull( $this->call( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'Done: the mockup is asked for.' );
		$mockups->clean_preview( $version, (int) ( get_transient( ProdigiMockups::PREVIEW . $version )['started'] ?? 0 ) );
	}

	public function test_a_failed_preview_deletes_what_was_saved(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();

		$this->answers[ 'GET ' . self::API . '/assets/asset1/mockups/mock1' ] = self::answer( array( 'data' => array( 'status' => 'failed' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->start_preview( $version );
		$mockups->preview( $version );
		$this->rewind( $version );

		try {
			$mockups->preview( $version );
			self::fail( 'The mockup failed.' );
		} catch ( ProdigiException $e ) {
			self::assertSame( ProdigiException::FAILED, $e->reason() );
		}

		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
		self::assertFalse( get_transient( ProdigiMockups::PREVIEW . $version ) );
	}

	public function test_a_preview_without_any_mockup_at_prodigi_is_done_without_images(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = self::answer( array( 'type' => 'mockup_unavailable' ), 422 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$mockups->start_preview( $version );
		self::assertSame( 'pending', $mockups->preview( $version )['status'] );
		$this->rewind( $version );

		self::assertSame(
			array(
				'status' => 'done',
				'images' => array(),
			),
			$mockups->preview( $version )
		);
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
	}

	public function test_a_preview_saved_before_2_7_0_still_has_its_product_deleted(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();
		$started = time() - 100;

		set_transient(
			ProdigiMockups::PREVIEW . $version,
			array(
				'started' => $started,
				'checked' => 0,
				'phase'   => 'mockups',
				'color'   => 'white',
				'assets'  => array( 'front' => 'asset1' ),
				'product' => 'saved1',
				'mockups' => array(),
			),
			HOUR_IN_SECONDS
		);

		$mockups->clean_preview( $version, $started );

		self::assertNotNull( $this->call( 'DELETE', self::API . '/products/saved1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
		self::assertFalse( get_transient( ProdigiMockups::PREVIEW . $version ) );
	}

	public function test_a_preview_starts_once_a_minute_and_an_abandoned_one_is_cleaned_by_its_job(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();

		$mockups->start_preview( $version );

		try {
			$mockups->start_preview( $version );
			self::fail( 'Too soon.' );
		} catch ( ProdigiException $e ) {
			self::assertSame( ProdigiException::RATE_LIMITED, $e->reason() );
		}

		$mockups->preview( $version );

		$state = get_transient( ProdigiMockups::PREVIEW . $version );

		self::assertIsArray( $state );
		self::assertSame( array( 'asset1|TEE-S|front|HeadOn' => 'mock1' ), $state['made'] ?? null );

		$mockups->clean_preview( $version, (int) $state['started'] - 1 );
		self::assertNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ), 'A newer preview is left alone.' );

		$mockups->clean_preview( $version, $state['started'] );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
		self::assertFalse( get_transient( ProdigiMockups::PREVIEW . $version ) );
	}

	public function test_a_429_in_the_middle_of_a_preview_leaves_nothing_behind(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();
		$asked   = 0;

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = static function () use ( &$asked ): array {
			return 1 === ++$asked ? self::answer( array(), 429, array( 'retry-after' => '1' ) ) : self::answer( array( 'data' => array( 'id' => 'mock1', 'status' => 'pending' ) ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};

		$mockups->start_preview( $version );
		self::assertSame( 'pending', $mockups->preview( $version )['status'] );
		self::assertSame( 'assets', get_transient( ProdigiMockups::PREVIEW . $version )['phase'] ?? null, 'Still to be asked for after the 429.' );

		$this->rewind( $version );
		self::assertSame( 'pending', $mockups->preview( $version )['status'] );
		$this->rewind( $version );
		self::assertSame( 'done', $mockups->preview( $version )['status'] );

		self::assertSame( 2, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ), 'Asked again once.' );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ), 'The one mockup is deleted.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
	}

	public function test_a_preview_whose_mockup_call_got_no_answer_waits_and_adopts_what_prodigi_made(): void {
		$version = $this->submit( false, false );
		$log     = new RecordingLogger();
		$mockups = $this->mockups( $log );
		$post    = self::API . '/assets/asset1/mockups:fromConfig';

		// As on stg, 2026-12-13: no answer within 15 seconds, yet Prodigi made the mockup (and here a second one).
		$this->answers[ 'POST ' . $post ] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 15002 milliseconds with 0 bytes received' );
		$this->answers[ 'GET ' . self::API . '/assets/asset1/mockups?limit=100' ] = self::answer(
			array(
				'data' => array(
					array(
						'id'                 => 'mock1',
						'catalogueVariantId' => 'TEE-S',
						'scene'              => 'HeadOn',
						'status'             => 'completed',
					),
					array(
						'id'                 => 'mock9',
						'catalogueVariantId' => 'TEE-S',
						'scene'              => 'HeadOn',
						'status'             => 'processing',
					),
				),
			)
		);
		$this->answers[ 'DELETE ' . self::API . '/assets/asset1/mockups/mock9' ]  = self::answer( array(), 204 );

		$mockups->start_preview( $version );
		self::assertSame( 'pending', $mockups->preview( $version )['status'], 'No answer: the preview is kept and asked again.' );

		$state = get_transient( ProdigiMockups::PREVIEW . $version );

		self::assertIsArray( $state );
		self::assertSame( 1, $state['unreachable'] ?? null );
		self::assertTrue( $state['lost'] ?? null );
		self::assertGreaterThan( time(), (int) ( $state['checked'] ?? 0 ), 'It waits a little before asking again.' );
		self::assertSame( 'pending', $mockups->preview( $version )['status'] );
		self::assertSame( 1, $this->calls_of( 'POST', $post ) );
		self::assertSame( array(), $log->at( 'warning' ) );
		self::assertSame( 'Prodigi did not answer a call for the photos of a draft; it is asked again.', $log->at( 'info' )[0]['message'] ?? null );

		$this->rewind( $version );
		self::assertSame( 'pending', $mockups->preview( $version )['status'] );
		self::assertSame( 1, $this->calls_of( 'POST', $post ), 'The mockup Prodigi made all the same is adopted, not made twice.' );
		self::assertSame( array( 'asset1|TEE-S|front|HeadOn' => 'mock1' ), get_transient( ProdigiMockups::PREVIEW . $version )['made'] ?? null );
		self::assertArrayNotHasKey( 'unreachable', get_transient( ProdigiMockups::PREVIEW . $version ), 'A round with its answers starts the count over.' );

		$this->rewind( $version );
		self::assertSame( 'done', $mockups->preview( $version )['status'] );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/asset1/mockups/mock1' ) );
		self::assertSame( 1, $this->calls_of( 'DELETE', self::API . '/assets/asset1/mockups/mock9' ), 'The mockup nobody adopted is deleted too.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ) );
		self::assertFalse( get_transient( ProdigiMockups::PREVIEW_LEFT . $version ), 'Nothing is left behind.' );
		$this->assert_never_ordered();
	}

	public function test_a_preview_gives_up_after_three_calls_in_a_row_without_an_answer(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();

		$this->answers[ 'POST ' . self::API . '/assets/asset1/mockups:fromConfig' ] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );

		$mockups->start_preview( $version );

		for ( $round = 1; $round <= 3; $round++ ) {
			self::assertSame( 'pending', $mockups->preview( $version )['status'], 'Round ' . $round . ' waits.' );
			$this->rewind( $version );
		}

		try {
			$mockups->preview( $version );
			self::fail( 'The fourth call without an answer ends the preview.' );
		} catch ( ProdigiException $e ) {
			self::assertTrue( $e->unreachable );
		}

		self::assertSame( 4, $this->calls_of( 'POST', self::API . '/assets/asset1/mockups:fromConfig' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ), 'What was sent is deleted.' );
		self::assertFalse( get_transient( ProdigiMockups::PREVIEW . $version ) );
	}

	public function test_a_refused_delete_is_tried_again_by_the_job(): void {
		$version = $this->submit( false, false );
		$mockups = $this->mockups();
		$deletes = 0;

		$this->answers[ 'DELETE ' . self::API . '/assets/asset1/mockups/mock1' ] = static function () use ( &$deletes ): array {
			return 1 === ++$deletes ? self::answer( array( 'message' => 'Busy' ), 500 ) : self::answer( array(), 204 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};

		$mockups->start_preview( $version );
		$mockups->preview( $version );
		$this->rewind( $version );
		self::assertSame( 'done', $mockups->preview( $version )['status'] );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/asset1' ), 'One refused delete does not keep the others.' );
		self::assertSame( array( array( 'made' => array( 'asset1|TEE-S|front|HeadOn' => 'mock1' ) ) ), get_transient( ProdigiMockups::PREVIEW_LEFT . $version ) );
		self::assertContains( array( $version, 0, 1 ), array_column( $this->queue->pending, 'args' ) );

		$mockups->clean_preview( $version, 0, 1 );

		self::assertSame( 2, $deletes );
		self::assertFalse( get_transient( ProdigiMockups::PREVIEW_LEFT . $version ) );
		delete_transient( ProdigiMockups::PREVIEW . $version );
	}

	public function test_a_preview_the_provider_refuses_logs_the_call_and_its_own_message(): void {
		$version    = $this->submit( false, false );
		$product    = (int) ( $this->products->version( $version )['design_product_id'] ?? 0 );
		$log        = new RecordingLogger();
		$controller = $this->preview_controller( $log );
		$register   = static function () use ( $controller ): void {
			$controller->register_routes();
		};

		// Live 2026-12-30: a refused preview logged only "printful_failed", not why.
		$day = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/Copenhagen' ) ) )->format( 'Ymd' );
		delete_transient( 'merchboard_previews_' . $day . '_' . (int) ( $this->products->version( $version )['creator_id'] ?? 0 ) ); // Another test may have used them up (CI seed 1798630415).
		$this->answers[ 'POST ' . self::API . '/assets:ingest' ] = self::answer( array( 'message' => 'The file could not be read' ), 400 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		add_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server for the test.
		rest_get_server();
		wp_set_current_user( $this->creator_user );

		try {
			$refused = rest_do_request( new WP_REST_Request( 'POST', '/merchboard/v1/me/designer/products/' . $product . '/preview' ) );
		} finally {
			remove_action( 'rest_api_init', $register );
			$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		}

		self::assertSame( array( 400, 'preview_failed' ), array( $refused->get_status(), $refused->get_data()['data']['reason'] ?? null ) );

		$warning = $log->at( 'warning' )[0] ?? array();

		self::assertSame( 'A preview of a draft could not be started.', $warning['message'] ?? null );
		self::assertSame( 'POST /assets:ingest', $warning['context']['call'] ?? null );
		self::assertSame( 'HTTP 400 The file could not be read', $warning['context']['detail'] ?? null, 'The provider\'s own message for the administrator.' );
		self::assertStringNotContainsString( self::KEY, (string) wp_json_encode( $log->entries ) );
	}

	public function test_the_creator_previews_a_prodigi_draft_through_the_api(): void {
		$version    = $this->submit( false, false );
		$product    = (int) ( $this->products->version( $version )['design_product_id'] ?? 0 );
		$controller = $this->preview_controller( $this->service( Logger::class ) );
		$register   = static function () use ( $controller ): void {
			$controller->register_routes();
		};

		add_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server for the test.
		rest_get_server();
		wp_set_current_user( $this->creator_user );

		try {
			$route = '/merchboard/v1/me/designer/products/' . $product . '/preview';
			$bases = rest_do_request( new WP_REST_Request( 'GET', '/merchboard/v1/me/designer' ) )->get_data()['bases'] ?? array();

			self::assertSame( array( true ), array_column( $bases, 'preview' ), 'A Prodigi base product has the finished product.' );
			self::assertSame( 200, rest_do_request( new WP_REST_Request( 'POST', $route ) )->get_status() );

			$again = rest_do_request( new WP_REST_Request( 'POST', $route ) );

			self::assertSame( array( 400, 'preview_busy' ), array( $again->get_status(), $again->get_data()['data']['reason'] ?? null ) );
			self::assertSame( 'pending', rest_do_request( new WP_REST_Request( 'GET', $route ) )->get_data()['status'] ?? null );

			$this->rewind( $version );
			$done = rest_do_request( new WP_REST_Request( 'GET', $route ) )->get_data();

			self::assertSame( 'done', $done['status'] ?? null );
			self::assertCount( 1, $done['images'] ?? array() );
			self::assertStringNotContainsString( 'prodigi', strtolower( (string) wp_json_encode( $done ) ), 'The provider is never named to the creator.' );

			// The day's previews used up (security review 2026-11-21): a clear 429, never a 500.
			$day = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/Copenhagen' ) ) )->format( 'Ymd' );
			set_transient( 'merchboard_previews_' . $day . '_' . (int) ( $this->products->version( $version )['creator_id'] ?? 0 ), PreviewQuota::PER_DAY, HOUR_IN_SECONDS );
			$quota = rest_do_request( new WP_REST_Request( 'POST', $route ) );

			self::assertSame( array( 429, 'preview_quota' ), array( $quota->get_status(), $quota->get_data()['data']['reason'] ?? null ) );
		} finally {
			delete_transient( 'merchboard_previews_' . ( new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/Copenhagen' ) ) )->format( 'Ymd' ) . '_' . (int) ( $this->products->version( $version )['creator_id'] ?? 0 ) );
			remove_action( 'rest_api_init', $register );
			$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		}
	}

	public function test_a_scene_s_fixed_shape_is_made_once_and_cuts_the_backdrop_from_every_mockup(): void {
		$this->answers['GET https://cdn.example/refmock1.png']['body'] = self::studio_photo();

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );

		$named = json_decode( (string) ( $this->call( 'POST', self::API . '/assets' )[2]['body'] ?? '' ), true );
		$put   = $this->call( 'PUT', self::UPLOAD );
		$view  = $this->bases->find( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )->views[0] ?? null;

		self::assertNotNull( $view );
		self::assertSame( 'image/png', $named['mimeType'] ?? null );
		self::assertNotNull( $put, 'The reference goes to Prodigi\'s own upload host.' );
		self::assertSame( self::KEY, $put[2]['headers']['X-API-Key'] ?? null );

		$reference = getimagesizefromstring( (string) ( $put[2]['body'] ?? '' ) );

		self::assertIsArray( $reference );
		self::assertSame( $view->print_pixels(), array( $reference[0], $reference[1] ), 'The reference has the print file\'s size.' );
		self::assertSame( array( 'catalogueVariantId' => 'TEE-S', 'printArea' => 'front', 'scene' => 'HeadOn' ), json_decode( (string) ( $this->call( 'POST', self::API . '/assets/ref1/mockups:fromConfig' )[2]['body'] ?? '' ), true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );
		$front = $files['mockups']['front']['white'] ?? array();

		self::assertSame( 'image/png', $front['mime'] ?? null );
		self::assertSame( 127, $this->alpha_at( $front, 5, 5 ), 'The backdrop of the shape is gone.' );
		self::assertSame( 0, $this->alpha_at( $front, 150, 150 ), 'The product in the shape stays, whatever the design shows there.' );

		$masks = $this->bases->provider( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )['prodigi_masks'] ?? array();

		self::assertSame( array( 'TEE-S|front|HeadOn' ), array_keys( $masks ) );
		self::assertNotNull( $this->files->path( $masks['TEE-S|front|HeadOn'] ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/ref1/mockups/refmock1' ), 'The reference\'s mockup is deleted at Prodigi.' );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/ref1' ), 'The reference is deleted at Prodigi.' );

		// The next design uses the stored shape: no reference again.
		$this->calls = array();
		$next        = $this->submit( false, true, false, (int) ( $this->products->version( $version )['base_id'] ?? 0 ) );

		$mockups->submitted( $next );
		$this->drain( $mockups );

		self::assertSame( 0, $this->calls_of( 'POST', self::API . '/assets' ), 'The shape is made once.' );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $next )['files'] ?? '' ) );

		self::assertSame( 127, $this->alpha_at( $files['mockups']['front']['white'] ?? array(), 5, 5 ) );
		$this->assert_never_ordered();
	}

	public function test_a_scene_without_a_backdrop_keeps_its_images_as_they_are(): void {
		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 0, $this->alpha_at( $files['mockups']['front']['white'] ?? array(), 5, 5 ), 'Nothing is cut.' );
		self::assertSame( array( 'TEE-S|front|HeadOn' => '' ), $this->bases->provider( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )['prodigi_masks'] ?? null, 'Remembered as a scene without a shape, so it is not made again.' );
	}

	public function test_a_refused_reference_never_fails_the_mockups(): void {
		$this->answers[ 'POST ' . self::API . '/assets' ] = self::answer( array( 'message' => 'Boom' ), 500 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null, 'The design\'s mockups are stored with their backdrop.' );
		self::assertSame( array(), $this->bases->provider( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )['prodigi_masks'] ?? null, 'Tried again with the next design.' );
		self::assertSame( 0, $this->calls_of( 'POST', self::API . '/assets/ref1/mockups:fromConfig' ) );
	}

	public function test_a_failed_reference_mockup_never_fails_the_mockups(): void {
		$this->answers[ 'GET ' . self::API . '/assets/ref1/mockups/refmock1' ] = self::answer( array( 'data' => array( 'status' => 'failed' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/ref1/mockups/refmock1' ) );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/ref1' ) );
		self::assertSame( array(), $this->bases->provider( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )['prodigi_masks'] ?? null, 'Tried again with the next design.' );
	}

	public function test_a_reference_that_is_never_done_lets_the_design_s_mockups_go_on(): void {
		$this->answers[ 'GET ' . self::API . '/assets/ref1/mockups/refmock1' ] = self::answer( array( 'data' => array( 'status' => 'pending' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null, 'After a few minutes the design\'s mockups are stored with their backdrop.' );
		self::assertSame( array(), $this->bases->provider( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )['prodigi_masks'] ?? null );
		self::assertNotNull( $this->call( 'DELETE', self::API . '/assets/ref1/mockups/refmock1' ) );
	}

	public function test_a_429_on_the_upload_goes_on_with_the_reference_later(): void {
		$puts = 0;

		$this->answers['GET https://cdn.example/refmock1.png']['body'] = self::studio_photo();
		$this->answers[ 'PUT ' . self::UPLOAD ]                        = static function () use ( &$puts ): array {
			return 1 === ++$puts ? self::answer( array(), 429, array( 'retry-after' => '5' ) ) : self::answer( array( 'data' => array( 'id' => 'ref1', 'status' => 'ready' ) ), 201 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		};

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		self::assertSame( PrintfulMockups::READY, $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( 2, $puts );
		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets:ingest' ), 'The design\'s file is sent once.' );
		self::assertNotSame( '', $this->bases->provider( (int) ( $this->products->version( $version )['base_id'] ?? 0 ) )['prodigi_masks']['TEE-S|front|HeadOn'] ?? '' );
	}

	public function test_a_white_product_is_never_cut_away_and_a_lost_shape_is_made_again(): void {
		// A white product (#ffffff) on Prodigi's light grey backdrop, the reference's magenta in its middle.
		$image = imagecreatetruecolor( 300, 300 );

		self::assertNotFalse( $image );
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 232, 232, 231 ) );
		imagefilledrectangle( $image, 60, 60, 240, 240, (int) imagecolorallocate( $image, 255, 255, 255 ) );
		imagefilledrectangle( $image, 120, 120, 180, 180, (int) imagecolorallocate( $image, 255, 0, 255 ) );
		ob_start();
		imagepng( $image );
		$this->answers['GET https://cdn.example/refmock1.png']['body'] = (string) ob_get_clean();

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $version )['files'] ?? '' ) );
		$front = $files['mockups']['front']['white'] ?? array();

		self::assertSame( 127, $this->alpha_at( $front, 5, 5 ), 'The backdrop goes.' );
		self::assertSame( 0, $this->alpha_at( $front, 80, 80 ), 'The white product outside the print area stays.' );

		// The shape's file is lost (e.g. a database copied without the files): the next design makes it again.
		$base = (int) ( $this->products->version( $version )['base_id'] ?? 0 );
		$lost = $this->bases->provider( $base )['prodigi_masks']['TEE-S|front|HeadOn'] ?? '';

		$this->files->delete( $lost );
		$this->calls = array();
		$next        = $this->submit( false, true, false, $base );

		$mockups->submitted( $next );
		$this->drain( $mockups );

		$again = $this->bases->provider( $base )['prodigi_masks']['TEE-S|front|HeadOn'] ?? '';

		self::assertSame( 1, $this->calls_of( 'POST', self::API . '/assets' ), 'A new reference.' );
		self::assertNotSame( $lost, $again );
		self::assertNotNull( $this->files->path( $again ) );

		$files = SubmissionFiles::decode( (string) ( $this->products->version( $next )['files'] ?? '' ) );

		self::assertSame( 127, $this->alpha_at( $files['mockups']['front']['white'] ?? array(), 5, 5 ) );
	}

	public function test_the_key_never_goes_to_an_upload_url_outside_prodigi(): void {
		foreach ( array( 'https://evil.example/upload', 'https://prodigi-evil.azurewebsites.net/upload', 'http://api.prodigi.com/upload' ) as $url ) {
			$this->answers[ 'POST ' . self::API . '/assets' ] = self::answer( array( 'uploadUrl' => $url ), 201 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

			try {
				$this->api->upload_asset( ProdigiMasks::reference( 10, 10 ) ?? '', 'ref.png' );
				self::fail( 'An upload URL outside Prodigi is refused: ' . $url );
			} catch ( ProdigiException $e ) {
				self::assertSame( ProdigiException::INVALID, $e->reason() );
			}
		}

		self::assertSame( array(), array_values( array_filter( $this->calls, static fn( array $call ): bool => 'PUT' === $call[0] ) ) );
	}

	public function test_the_administrator_makes_the_shapes_again(): void {
		$this->answers['GET https://cdn.example/refmock1.png']['body'] = self::studio_photo();

		$version = $this->submit();
		$mockups = $this->mockups();

		$mockups->submitted( $version );
		$this->drain( $mockups );

		$base  = (int) ( $this->products->version( $version )['base_id'] ?? 0 );
		$file  = $this->bases->provider( $base )['prodigi_masks']['TEE-S|front|HeadOn'] ?? '';
		$count = $this->base_service()->reset_prodigi_masks( $base );

		self::assertSame( 1, $count );
		self::assertSame( array(), $this->bases->provider( $base )['prodigi_masks'] ?? null );
		self::assertNull( $this->files->path( $file ), 'The shape\'s file is deleted.' );

		$context = json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT context FROM %i WHERE action = %s ORDER BY id DESC LIMIT 1', $this->table( Tables::AUDIT_LOG ), 'designer_base_changed' ) ), true );

		self::assertIsArray( $context );
		self::assertSame( array( 'prodigi_masks' ), $context['changed_fields'] ?? null );

		wp_set_current_user( 0 );
		$this->expectException( DesignerException::class );
		$this->base_service()->reset_prodigi_masks( $base );
	}

	/**
	 * Neither orders nor quotes nor sales channels.
	 */
	private function assert_never_ordered(): void {
		foreach ( $this->calls as $call ) {
			self::assertDoesNotMatchRegularExpression( '#/v5/(orders|quotes|sales-channels|billing|merchant)#', $call[1] );
		}
	}

	/**
	 * Lists the tee's SKUs with one scene set (step 79.1, ADR-138: the
	 * owner's list decides); tearDown() reads the real list again.
	 *
	 * @phpstan-param list<string> $scenes
	 *
	 * @param string[] $scenes Scene names.
	 */
	private function list_scenes( array $scenes ): void {
		$this->listed['prod-tee']    = self::listed_product( array( 'TEE-S', 'TEE-M', 'TEE-XL' ), $scenes, 'front' );
		$this->listed['prod-poster'] = self::listed_product( array( 'POSTER-A4' ), array( 'HeadOn' ), 'default' );
		$this->replace_list();
	}

	/**
	 * Adds the list bin/prodigi-scenes.mjs makes of the fixtures cut from the
	 * owner's real lists (frames, calendars, greeting cards, a latte mug, golf
	 * balls) to the test list.
	 */
	private function list_fixture(): void {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/Fixtures/prodigi-scenes/prodigi-scenes.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test reads its fixture.

		self::assertIsArray( $data );
		self::assertIsArray( $data['products'] ?? null );
		$this->listed = array_merge( $this->listed, $data['products'] );
		$this->replace_list();
	}

	/**
	 * Puts a product in the test list.
	 *
	 * @phpstan-param list<string> $usable
	 * @phpstan-param list<string> $none
	 *
	 * @param string   $ref    Catalogue product.
	 * @param string[] $usable SKUs with mockups (HeadOn on `default`).
	 * @param string[] $none   SKUs the list marks without mockups.
	 */
	private function list_product( string $ref, array $usable, array $none = array() ): void {
		$this->listed[ $ref ] = array() === $usable ? array( 'none' => true ) : self::listed_product( $usable, array( 'HeadOn' ), 'default', $none );
		$this->replace_list();
	}

	/**
	 * Gives ProdigiScenes the test list; tearDown() reads the real list again.
	 */
	private function replace_list(): void {
		ProdigiScenes::replace(
			array(
				'format'   => ProdigiScenes::FORMAT,
				'labels'   => array( 'HeadOn' => array( 'Head On', 'Forfra' ) ),
				'products' => $this->listed,
			)
		);
	}

	/**
	 * A product of the list in its file's shape: one scene set.
	 *
	 * @phpstan-param list<string> $skus
	 * @phpstan-param list<string> $scenes
	 * @phpstan-param list<string> $none
	 *
	 * @param string[] $skus   SKUs with mockups.
	 * @param string[] $scenes Their scenes.
	 * @param string   $area   Their print area.
	 * @param string[] $none   SKUs without mockups.
	 * @return array<string, mixed>
	 */
	private static function listed_product( array $skus, array $scenes, string $area, array $none = array() ): array {
		return array(
			'scenes' => $scenes,
			'sets'   => array( $scenes ),
			'skus'   => array_fill_keys( $skus, 0 ) + array_fill_keys( $none, 'none' ),
			'area'   => array_fill_keys( $skus, $area ),
			'areas'  => array_fill_keys( $skus, array( $area ) ),
		);
	}

	/**
	 * The provider photos of the blank product with the fake Prodigi (phase 65).
	 *
	 * @param Logger|null $logger A logger to read; the plugin's by default.
	 */
	private function catalog_photos( ?Logger $logger = null ): CatalogPhotos {
		return new CatalogPhotos( $this->wpdb, $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( Transaction::class ), $this->queue, $logger ?? $this->service( Logger::class ), 'https://shop.example/assets/', null, null, $this->api );
	}

	/**
	 * Lets the fake Prodigi say where one of the tee's SKUs is made.
	 *
	 * @phpstan-param list<string> $regions
	 *
	 * @param string   $sku     The tee's SKU.
	 * @param string[] $regions Prodigi's manufacturingRegions.
	 */
	private function made_in( string $sku, array $regions ): void {
		$url    = 'GET ' . self::API . '/catalogue/products/prod-tee/variants?limit=100&offset=0';
		$answer = $this->answers[ $url ];
		$body   = json_decode( (string) $answer['body'], true );

		self::assertIsArray( $body );

		foreach ( $body['data'] as $i => $row ) {
			if ( $sku === $row['id'] ) {
				$body['data'][ $i ]['manufacturingRegions'] = $regions;
			}
		}

		$this->answers[ $url ] = self::answer( $body );
	}

	/**
	 * The base product service.
	 */
	private function base_service(): BaseProductService {
		return new BaseProductService( $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
	}

	/**
	 * Imports the tee in white (and black), sizes S and M.
	 *
	 * @param bool                 $black Also in black.
	 * @param array<string, mixed> $extra More of the import form (the production location, step 79.3).
	 */
	private function import( bool $black = false, array $extra = array() ): int {
		$catalog = new CatalogImport( $this->wpdb, $this->bases, $this->base_service(), $this->files, $this->queue, $this->service( Logger::class ), 2, 'https://shop.example/assets/', null, null, new ProdigiCatalog( $this->api ) );
		$id      = $catalog->create(
			'prodigi',
			'prod-tee',
			array(
				'colors'           => $black ? array( 'Black', 'White' ) : array( 'White' ),
				'sizes'            => array( 'S', 'M' ),
				'sides'            => array( 'front' ),
				'base_price'       => '199',
				'extra_side_price' => '0',
			) + $extra
		);

		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $catalog ): void {
				$catalog->run( $args[0] ?? 0 );
			},
			20
		);

		return $id;
	}

	/**
	 * A submitted design on the tee, or its draft with its files.
	 *
	 * @param bool     $black_own Black is chosen too, and white gets a design of its own (ADR-096).
	 * @param bool     $send      Sent for approval; false keeps the draft (the preview, ADR-102).
	 * @param bool     $both      Black and white on the one shared design.
	 * @param int|null $base      A base product imported before (another creator's design on it); null imports one.
	 * @return int The version.
	 */
	private function submit( bool $black_own = false, bool $send = true, bool $both = false, ?int $base = null ): int {
		$again  = null !== $base;
		$base ??= $this->import( $black_own || $both );

		$this->base_service()->set_active( $base, true );

		$user    = $this->create_user( $again ? 'prodigi-creator-2' : 'prodigi-creator' );
		$creator = $this->service( CreatorService::class )->create( $again ? 'Vega' : 'Nova', CreatorStatus::Active, $user );

		$this->creator_user = $user;
		$drafts             = new DesignerDrafts( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->files );
		$submissions        = new DesignerSubmissions( $this->products, $this->bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2 );
		$product            = $drafts->create( $creator, $base );

		$drafts->save(
			$creator,
			$product,
			array(
				'title'        => 'Tee',
				'description'  => '',
				'colors'       => $black_own || $both ? array( 'black', 'white' ) : array( 'white' ),
				'sizes'        => array( 'S', 'M' ),
				'profit_kind'  => 'percent',
				'profit_value' => '20',
				'design'       => array(
					'version' => 1,
					'sides'   => array(
						'front' => array(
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
						),
					),
				) + ( $black_own ? array(
					'designs' => array(
						array(
							'id'     => 'd1',
							'colors' => array( 'white' ),
							'sides'  => array( 'front' => array( array( 'type' => 'rect', 'id' => 'r2', 'x' => 10, 'y' => 10, 'width' => 20, 'height' => 20, 'angle' => 0, 'scaleX' => 1, 'scaleY' => 1, 'opacity' => 1, 'fill' => '#0000ff', 'strokeWidth' => 0, 'radius' => 0 ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
						),
					),
				) : array() ),
			),
			new DesignValidator( static fn(): bool => false, array() )
		);

		$view = $this->bases->find( $base )->views[0] ?? null;

		self::assertNotNull( $view );

		[ $width, $height ] = $view->print_pixels();

		$submissions->attach( $creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( $width, $height ), 'print.png' ) );
		$submissions->attach( $creator, $product, 'mockup:front:white', AlertImagesTest::upload( AlertImagesTest::png( $view->width, $view->height ), 'mockup.png' ) );

		if ( $black_own ) {
			$submissions->attach( $creator, $product, 'print:front:d1', AlertImagesTest::upload( AlertImagesTest::png( $width, $height ), 'print.png' ) );
			$submissions->attach( $creator, $product, 'mockup:front:black', AlertImagesTest::upload( AlertImagesTest::png( $view->width, $view->height ), 'mockup.png' ) );
		}

		if ( $both ) {
			$submissions->attach( $creator, $product, 'mockup:front:black', AlertImagesTest::upload( AlertImagesTest::png( $view->width, $view->height ), 'mockup.png' ) );
		}

		if ( ! $send ) {
			return (int) ( $this->products->draft( $product )['id'] ?? 0 );
		}

		$submissions->submit( $creator, $product );

		return (int) ( $this->products->pending( $product )['id'] ?? 0 );
	}

	/**
	 * The creator's designer API with this test's Prodigi mockups.
	 *
	 * @param Logger $logger The log.
	 */
	private function preview_controller( Logger $logger ): MeDesignerController {
		$assets = new DesignerAssetRepository( $this->wpdb );
		$drafts = new DesignerDrafts( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->files );
		$guard  = new DesignerProductGuard( $this->wpdb, $this->service( ProtectedProductMeta::class ), new RecordingLogger() );

		return new MeDesignerController(
			$this->service( CreatorContext::class ),
			$this->bases,
			$this->products,
			$drafts,
			new DesignerSubmissions( $this->products, $this->bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2 ),
			$assets,
			$this->files,
			new CreatorUploads( $assets, $this->files ),
			new AlertFonts( $this->service( AuditTrail::class ), $this->service( Transaction::class ) ),
			$logger,
			new DesignerShop( $this->products, $drafts, $guard, new RecordingDesignerWriter( $guard, new ProductPosts( $this->wpdb ) ), $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->files, $this->bases ),
			null,
			$this->mockups(),
			new PreviewQuota( new NamedLock( $this->wpdb ) )
		);
	}

	/**
	 * Moves the start of a version's mockup task more than half an hour back,
	 * so its next round finds the time up.
	 *
	 * @param int $version Version.
	 */
	private function time_up( int $version ): void {
		$tasks = new ProviderTaskRepository( $this->wpdb );

		foreach ( $tasks->for_version( $version ) as $task ) {
			$map = json_decode( (string) $task['result'], true );

			self::assertIsArray( $map );
			self::assertIsInt( $map['since'] ?? null, 'The task keeps its first round.' );
			$map['since'] = time() - 31 * MINUTE_IN_SECONDS;
			$tasks->update( (int) $task['id'], array( 'result' => (string) wp_json_encode( $map ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
	}

	/**
	 * Lets a preview look at Prodigi again at once.
	 *
	 * @param int $version Draft version.
	 */
	private function rewind( int $version ): void {
		$state = get_transient( ProdigiMockups::PREVIEW . $version );

		self::assertIsArray( $state );
		$state['checked'] = 0;
		set_transient( ProdigiMockups::PREVIEW . $version, $state, HOUR_IN_SECONDS );
	}

	/**
	 * The mockup service.
	 *
	 * @param Logger|null $logger The log; the plugin's own when null.
	 */
	private function mockups( ?Logger $logger = null ): ProdigiMockups {
		return new ProdigiMockups( $this->wpdb, $this->products, $this->bases, $this->api, new ProviderTaskRepository( $this->wpdb ), $this->files, $this->queue, $logger ?? $this->service( Logger::class ) );
	}

	/**
	 * Runs the queued jobs.
	 *
	 * @param ProdigiMockups $mockups The service.
	 */
	private function drain( ProdigiMockups $mockups ): void {
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $mockups ): void {
				$mockups->run( $args[0] ?? 0 );
			},
			20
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
	 * How many calls of a method and URL were made.
	 *
	 * @param string $method Method.
	 * @param string $url    URL.
	 */
	private function calls_of( string $method, string $url ): int {
		return count( array_filter( $this->calls, static fn( array $call ): bool => $method === $call[0] && $url === $call[1] ) );
	}

	/**
	 * Prodigi's answers for an asset and its mockup, as Prodigi gave them 2026-11-28.
	 *
	 * @param string $asset  Asset.
	 * @param string $mockup Its mockup.
	 * @return array<string, mixed>
	 */
	private function asset_answers( string $asset, string $mockup ): array {
		$url = self::API . '/assets/' . $asset;

		return array(
			'GET ' . $url                                 => self::answer( array( 'data' => array( 'id' => $asset, 'status' => 'ready' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'POST ' . $url . '/mockups:fromConfig'        => self::answer( array( 'data' => array( 'id' => $mockup, 'status' => 'pending' ) ), 202 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'GET ' . $url . '/mockups/' . $mockup         => self::answer(
				array(
					'data' => array(
						'status' => 'completed',
						'result' => array( 'url' => 'https://cdn.example/' . $mockup . '.png' ),
					),
				)
			),
			'GET https://cdn.example/' . $mockup . '.png' => array(
				'response' => array( 'code' => 200 ),
				'headers'  => array(),
				'body'     => AlertImagesTest::png( 300, 300 ),
			),
			'DELETE ' . $url . '/mockups/' . $mockup      => self::answer( array(), 204 ),
			'DELETE ' . $url                              => self::answer( array(), 204 ),
		);
	}

	/**
	 * Prodigi's answers for a tee (one size made only in the UK) and a poster made in the UK.
	 *
	 * @return array<string, mixed>
	 */
	private function prodigi_answers(): array {
		$get   = 'GET ' . self::API;
		$post  = 'POST ' . self::API;
		$areas = array(
			array(
				'name'           => 'front',
				'required'       => true,
				'widthMm'        => 51,
				'heightMm'       => 76,
				'recommendedDpi' => 100,
			),
		);

		return array(
			$get . '/catalogue/search?q=tee&limit=100'  => self::answer(
				array(
					'data' => array(
						array( 'id' => 'prod-tee', 'name' => 'Classic tee', 'category' => 'apparel/tees' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
						array( 'id' => 'prod-poster', 'name' => 'Poster', 'category' => 'wall-art' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					),
				)
			),
			$get . '/catalogue/products/prod-tee'       => self::answer(
				array(
					'data' => array(
						'id'                   => 'prod-tee',
						'name'                 => 'Classic tee',
						'description'          => 'A tee.',
						'manufacturingRegions' => array( 'GB', 'EU' ),
					),
				)
			),
			$get . '/catalogue/products/prod-poster'    => self::answer(
				array(
					'data' => array(
						'id'                   => 'prod-poster',
						'name'                 => 'Poster',
						'manufacturingRegions' => array( 'GB' ),
					),
				)
			),
			$get . '/catalogue/products/prod-tee/variants?limit=100&offset=0' => self::answer(
				array(
					'data' => array(
						array(
							'id'                   => 'TEE-S',
							'attributes'           => array( 'size' => 'S' ),
							'attributeOptions'     => array( 'color' => array( 'Black', 'White' ) ),
							'printAreas'           => $areas,
							'manufacturingRegions' => array( 'EU' ),
						),
						array(
							'id'                   => 'TEE-M',
							'attributes'           => array( 'size' => 'M' ),
							'attributeOptions'     => array( 'color' => array( 'Black', 'White' ) ),
							'printAreas'           => $areas,
							'manufacturingRegions' => array( 'EU' ),
						),
						array(
							'id'                   => 'TEE-XL',
							'attributes'           => array( 'size' => 'XL' ),
							'attributeOptions'     => array( 'color' => array( 'Black', 'White' ) ),
							'printAreas'           => $areas,
							'manufacturingRegions' => array( 'GB' ),
						),
					),
				)
			),
			$post . '/assets:ingest'                    => self::answer( array( 'data' => array( 'id' => 'asset1', 'status' => 'pending' ) ), 201 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$get . '/assets/asset1'                     => self::answer( array( 'data' => array( 'id' => 'asset1', 'status' => 'ready' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$post . '/assets/asset1/mockups:fromConfig' => self::answer( array( 'data' => array( 'id' => 'mock1', 'status' => 'pending' ) ), 202 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$get . '/assets/asset1/mockups/mock1'       => self::answer(
				array(
					'data' => array(
						'status' => 'completed',
						'result' => array( 'url' => 'https://cdn.example/mock.png' ),
					),
				)
			),
			'GET https://cdn.example/mock.png'          => array(
				'response' => array( 'code' => 200 ),
				'headers'  => array(),
				'body'     => AlertImagesTest::png( 300, 300 ),
			),
			'DELETE ' . self::API . '/assets/asset1/mockups/mock1' => self::answer( array(), 204 ),
			'DELETE ' . self::API . '/products/saved1'  => self::answer( array(), 204 ),
			'DELETE ' . self::API . '/assets/asset1'    => self::answer( array(), 204 ),
			// Phase 63: the reference of a scene's shape, uploaded as Prodigi took it 2026-11-28; its mockup has no backdrop by default.
			$post . '/assets'                           => self::answer( array( 'uploadUrl' => self::UPLOAD, 'uploadExpires' => '2026-11-28T12:46:54+00:00' ), 201 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'PUT ' . self::UPLOAD                       => self::answer( array( 'data' => array( 'id' => 'ref1', 'status' => 'ready' ) ), 201 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		) + $this->asset_answers( 'ref1', 'refmock1' );
	}

	/**
	 * Prodigi's answers for a catalogue product and its SKUs.
	 *
	 * @param string             $ref  Catalogue product.
	 * @param list<array<mixed>> $rows SKUs.
	 * @param bool               $listed Also put every SKU in the test list as one with mockups (step 79.2).
	 */
	private function catalogue( string $ref, array $rows, bool $listed = true ): void {
		if ( $listed && array() !== $rows ) {
			$this->list_product( $ref, array_map( static fn( array $row ): string => (string) ( $row['sku'] ?? $row['id'] ?? '' ), $rows ) );
		}

		$this->answers[ 'GET ' . self::API . '/catalogue/products/' . $ref ]                                  = self::answer(
			array(
				'data' => array(
					'id'   => $ref,
					'name' => $ref,
				),
			)
		);
		$this->answers[ 'GET ' . self::API . '/catalogue/products/' . $ref . '/variants?limit=100&offset=0' ] = self::answer( array( 'data' => $rows ) );
	}

	/**
	 * An SKU's dimensions as Prodigi gives them.
	 *
	 * @param float $width  Width in mm.
	 * @param float $height Height in mm.
	 * @return array<string, array<string, float>>
	 */
	private static function dimensions( float $width, float $height ): array {
		return array(
			'width'  => array( 'mm' => $width ),
			'height' => array( 'mm' => $height ),
		);
	}

	/**
	 * A print area as Prodigi gives it.
	 *
	 * @param string $name   Name.
	 * @param float  $width  Width in mm.
	 * @param float  $height Height in mm.
	 * @return array<string, mixed>
	 */
	private static function print_area( string $name, float $width, float $height ): array {
		return array(
			'name'           => $name,
			'required'       => true,
			'widthMm'        => $width,
			'heightMm'       => $height,
			'recommendedDpi' => 300,
		);
	}

	/**
	 * A studio photo as Prodigi's mockups are (phase 63): a light backdrop
	 * (#e8e8e8) around a dark product in the middle third.
	 *
	 * @phpstan-param positive-int $size
	 *
	 * @param int $size Width and height.
	 */
	private static function studio_photo( int $size = 300 ): string {
		$image = imagecreatetruecolor( $size, $size );

		self::assertNotFalse( $image );
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 232, 232, 232 ) );
		imagefilledrectangle( $image, intdiv( $size, 3 ), intdiv( $size, 3 ), intdiv( 2 * $size, 3 ), intdiv( 2 * $size, 3 ), (int) imagecolorallocate( $image, 30, 50, 120 ) );
		ob_start();
		imagepng( $image );

		return (string) ob_get_clean();
	}

	/**
	 * A stored file's alpha (GD: 0 opaque, 127 clear) at a pixel.
	 *
	 * @param array<string, mixed> $file Stored file.
	 * @param int                  $x    Column.
	 * @param int                  $y    Row.
	 */
	private function alpha_at( array $file, int $x, int $y ): int {
		$path  = $this->files->path( (string) ( $file['file'] ?? '' ) );
		$image = null === $path ? false : imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test file.

		self::assertNotFalse( $image, 'The stored mockup is an image.' );

		return ( (int) imagecolorat( $image, $x, $y ) >> 24 ) & 127;
	}

	/**
	 * A JSON answer.
	 *
	 * @param array<string, mixed>  $body    Body.
	 * @param int                   $status  Status.
	 * @param array<string, string> $headers Headers.
	 * @return array<string, mixed>
	 */
	private static function answer( array $body, int $status = 200, array $headers = array() ): array {
		return array(
			'response' => array( 'code' => $status ),
			'headers'  => $headers,
			'body'     => (string) wp_json_encode( $body ),
		);
	}
}
