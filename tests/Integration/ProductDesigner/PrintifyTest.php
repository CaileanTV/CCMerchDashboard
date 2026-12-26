<?php
/**
 * Printify as a catalog, with a fake HTTP whose answers are cut from Printify's
 * real ones of 2026-11-01 (ADR-087).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\ProductDesigner\Admin\PrintifyThumbnails;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerReview;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Designs\DesignValidator;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogImport;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\ImageProbe;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyApi;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyException;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyTemplates;
use MerchBoard\Modules\ProductDesigner\Providers\ProviderTaskRepository;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use MerchBoard\Tests\Unit\Support\Photo;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Error;

/**
 * The token is encrypted and nothing is called while Printify is off; only
 * reading calls are made; the whole catalog is offered, the EU's producers
 * first; a side holds the smallest print size, on a white sheet of the size of
 * the company's photos, and is not a flat part. Photos then fit it.
 */
#[CoversClass( PrintifyAccount::class )]
#[CoversClass( PrintifyApi::class )]
#[CoversClass( PrintifyCatalog::class )]
#[CoversClass( PrintifyMockups::class )]
#[CoversClass( PrintifyThumbnails::class )]
#[CoversClass( PrintifyTemplates::class )]
final class PrintifyTest extends IntegrationTestCase {

	private const API = 'https://api.printify.com/v1';

	private const TOKEN = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.abc-def_123';

	private const SHOP = '29877825';

	private const MARKER = '6b04a155656f1ffc11096fea';

	private const BLANK = '6b04a15673224287ac0ff35a';

	private const STRIPES = '6b04c273624ae11c2302adc6';

	private const STRIPES_UPLOAD = '6b04c2725a3212d31f5a8b60';

	/**
	 * Calls made: [method, url, args].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $calls = array();

	/**
	 * Answers by URL, or a function of the method and the arguments.
	 *
	 * @var array<string, array<string, mixed>|callable>
	 */
	private array $answers = array();

	private PrintifyAccount $account;

	private PrintifyApi $api;

	private DesignerFiles $files;

	private BaseProductRepository $bases;

	private FakeJobQueue $queue;

	private DesignerProductRepository $products;

	/**
	 * The base product the mockup tests import once.
	 *
	 * @var int
	 */
	private int $printify_base = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true, Settings::PRINTIFY_ENABLED => true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		delete_transient( PrintifyCatalog::BLUEPRINTS );
		delete_transient( PrintifyCatalog::PRODUCERS );
		delete_transient( PrintifyCatalog::PRODUCER_PRODUCTS . '26' );
		delete_transient( PrintifyCatalog::PRODUCER_PRODUCTS . '29' );

		$this->account = new PrintifyAccount( $this->service( AuditTrail::class ), $this->service( Transaction::class ) );

		$this->account->set( self::TOKEN );

		$this->api      = new PrintifyApi(
			$this->account,
			function ( string $method, string $url, array $args ): array|WP_Error {
				$this->calls[] = array( $method, $url, $args );
				$answer        = $this->answers[ $url ] ?? null;
				$answer        = is_callable( $answer ) ? $answer( $method, $args ) : $answer;

				return is_array( $answer ) ? $answer : new WP_Error( 'http_request_failed', 'No route.' );
			}
		);
		$this->files    = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test files.
		$this->bases    = new BaseProductRepository( $this->wpdb );
		$this->queue    = new FakeJobQueue();
		$this->products = new DesignerProductRepository( $this->wpdb );
		$this->answers  = self::printify_answers();
	}

	protected function tearDown(): void {
		delete_option( PrintifyAccount::TOKEN_OPTION );
		delete_option( PrintifyAccount::SHOP_OPTION );
		delete_option( PrintifyCatalog::LEFTOVERS );
		delete_option( PrintifyCatalog::PLACES );
		delete_transient( PrintifyCatalog::BLUEPRINTS );
		delete_transient( PrintifyCatalog::PRODUCERS );
		delete_transient( PrintifyCatalog::PRODUCER_PRODUCTS . '26' );
		delete_transient( PrintifyCatalog::PRODUCER_PRODUCTS . '29' );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false, Settings::PRINTIFY_ENABLED => false ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		DesignerFiles::remove_all();
		parent::tearDown();
	}

	public function test_the_token_is_encrypted_never_audited_and_must_look_like_one(): void {
		foreach ( array( 'short', 'with spaces in it but long enough' ) as $invalid ) {
			try {
				$this->account->set( $invalid );
				self::fail( 'Invalid token.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::PRINTIFY_KEY, $e->reason() );
			}
		}

		self::assertSame( self::TOKEN, $this->account->token() );
		self::assertStringNotContainsString( self::TOKEN, (string) get_option( PrintifyAccount::TOKEN_OPTION ) );
		self::assertStringNotContainsString( self::TOKEN, (string) wp_json_encode( $this->rows( Tables::AUDIT_LOG ) ) );
		self::assertFalse( $this->account->set( '' ), 'An empty field keeps the token.' );

		$this->account->clear();

		self::assertFalse( $this->account->configured() );
	}

	public function test_the_catalog_gets_printify_s_photos_of_the_blank_product_and_nothing_stays_at_printify(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		$id     = $this->import( '77-26', array( 'S', 'M', 'L' ), array( 'front', 'back' ), '', array( 'Ash', 'Black' ), true );
		$before = count( $this->calls );
		$photos = new CatalogPhotos( $this->wpdb, $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( Transaction::class ), $this->queue, $this->service( Logger::class ), 'https://shop.example/assets/', null, null, null, $this->api, $this->account, new PrintifyCatalog( $this->api, null, null, 3.0, $this->account ) );

		self::assertTrue( $photos->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$calls   = array_slice( $this->calls, $before );
		$create  = array_values( array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/shops/' . self::SHOP . '/products.json' === $call[1] ) );
		$product = (array) json_decode( (string) ( $create[0][2]['body'] ?? '' ), true );
		$uploads = array_values( array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/uploads/images.json' === $call[1] ) );
		$upload  = (array) json_decode( (string) ( $uploads[0][2]['body'] ?? '' ), true );

		self::assertCount( 1, $create, 'One temporary product.' );
		self::assertCount( 2, $product['print_areas'][0]['variant_ids'] ?? array(), 'Every colour, each in its first size (phase 70).' );
		self::assertCount( 2, $product['variants'] ?? array() );
		self::assertSame( array( 'front', 'back' ), array_column( $product['print_areas'][0]['placeholders'] ?? array(), 'position' ) );
		self::assertArrayHasKey( 'contents', $upload, 'A transparent file sent as bytes, never a URL.' );

		$base  = $this->bases->find( $id );
		$shown = null === $base ? null : CatalogPhotos::shown( $base );

		self::assertNotNull( $shown );
		self::assertSame( 'ash', $shown['start'] );
		self::assertSame( array( 'ash', 'black' ), array_keys( $shown['colors'] ), 'Each colour its own photos.' );
		self::assertNotSame( array_column( $shown['colors']['ash'], 'id' ), array_column( $shown['colors']['black'], 'id' ) );
		self::assertNotSame( array(), array_filter( $calls, static fn( array $call ): bool => 'DELETE' === $call[0] && str_contains( $call[1], '/shops/' . self::SHOP . '/products/' ) ), 'The temporary product is deleted.' );
		self::assertNotSame( array(), array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], '/archive.json' ) ), 'The transparent file is archived.' );

		// Review 2.13.0: photos of a colour the next run does not make are dropped.
		$state                   = (array) ( $this->bases->find( $id )->provider_photos ?? array() );
		$state['photos']['navy'] = array();
		$this->bases->set_provider_photos( $id, $state );

		self::assertTrue( $photos->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$state = (array) ( $this->bases->find( $id )->provider_photos ?? array() );
		self::assertSame( array( CatalogPhotos::READY, array( 'ash', 'black' ) ), array( $state['state'] ?? null, array_keys( (array) ( $state['photos'] ?? array() ) ) ) );
		self::assertArrayHasKey( 'touched', $state, 'Each step marks the job alive.' );
	}

	public function test_the_catalog_gets_each_model_s_photo_and_nothing_stays_at_printify(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		$id     = $this->import( '77-26', array( 'S', 'M', 'L' ), array( 'front', 'back' ), '', array( 'Ash', 'Black' ), true );
		$models = new PrintifyModelPhotos( $this->wpdb, $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->queue, $this->service( Logger::class ), $this->api, $this->account, new PrintifyCatalog( $this->api, null, null, 3.0, $this->account ) );

		// Phase 82: off by default; the administrator's order keeps only cameras there are.
		self::assertFalse( $models->start( $id ) );
		$this->base_service()->set_printify_models( $id, true, array( 'back', 'no-such-camera' ) );
		$provider = $this->bases->provider( $id );
		self::assertSame( array( true, array( 'back' ) ), array( $provider['printify_models'] ?? null, $provider['printify_main'] ?? null ) );
		self::assertSame( array( 'printify_models' ), json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT context FROM %i WHERE action = %s ORDER BY id DESC LIMIT 1', $this->wpdb->prefix . 'merchboard_audit_log', 'designer_base_changed' ) ), true )['changed_fields'] ?? null );

		$before = count( $this->calls );

		self::assertTrue( $models->start( $id ) );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $models ): void {
				if ( PrintifyModelPhotos::HOOK === $hook ) {
					$models->run( $args[0] ?? 0, $args[1] ?? 0 );
				}
			},
			30
		);

		$calls   = array_slice( $this->calls, $before );
		$create  = array_values( array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/shops/' . self::SHOP . '/products.json' === $call[1] ) );
		$product = (array) json_decode( (string) ( $create[0][2]['body'] ?? '' ), true );
		$base    = $this->bases->find( $id ) ?? self::fail( 'No base product.' );
		$summary = PrintifyModelPhotos::summary( $base );
		$shown   = PrintifyModelPhotos::shown( $base );

		self::assertCount( 1, $create, 'One temporary product for every model.' );
		self::assertSame( $summary['total'] ?? null, count( $product['variants'] ?? array() ), 'Every colour and size with a variant.' );
		self::assertSame( PrintifyModelPhotos::READY, $summary['state'] ?? null );
		self::assertNotNull( $shown );
		self::assertArrayHasKey( 'ash', $shown, 'The first colour\'s models have photos.' );
		self::assertContains( 'back', $this->bases->provider( $id )['printify_cameras'] ?? array(), 'The cameras seen are the administrator\'s choice.' );
		self::assertNotContains( 'size-chart', $this->bases->provider( $id )['printify_cameras'] ?? array() );
		self::assertNotSame( array(), array_filter( $calls, static fn( array $call ): bool => 'DELETE' === $call[0] && str_contains( $call[1], '/shops/' . self::SHOP . '/products/' ) ), 'The temporary product is deleted.' );
		self::assertNotSame( array(), array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], '/archive.json' ) ), 'The transparent file is archived.' );

		$assets = PrintifyModelPhotos::assets( $base );
		self::assertNotSame( array(), $assets );

		// Switched off: the photos go.
		$this->base_service()->set_printify_models( $id, false, array() );
		self::assertFalse( $models->start( $id ) );
		self::assertNull( PrintifyModelPhotos::shown( $this->bases->find( $id ) ?? self::fail( 'Gone.' ) ) );
		self::assertNull( ( new DesignerAssetRepository( $this->wpdb ) )->find( $assets[0] ) );
	}

	public function test_the_catalog_s_uploads_are_archived_when_printify_refuses_the_temporary_product(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		$id       = $this->import( '77-26', array( 'S', 'M', 'L' ), array( 'front', 'back' ), '', array( 'Ash', 'Black' ), true );
		$products = self::API . '/shops/' . self::SHOP . '/products.json';
		$working  = $this->answers[ $products ] ?? null;
		$before   = count( $this->calls );
		$photos   = new CatalogPhotos( $this->wpdb, $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( Transaction::class ), $this->queue, $this->service( Logger::class ), 'https://shop.example/assets/', null, null, null, $this->api, $this->account, new PrintifyCatalog( $this->api, null, null, 3.0, $this->account ) );

		// Review of f216505: both sides are uploaded before the product is refused.
		$this->answers[ $products ] = static fn( string $method, array $args ): mixed => 'POST' === $method ? self::answer( array( 'message' => 'Down' ), 500 ) : ( is_callable( $working ) ? $working( $method, $args ) : $working );

		$photos->start( $id );
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $photos ): void {
				$photos->run( $args[0] ?? 0, $args[1] ?? 0 );
			},
			20
		);

		$calls    = array_slice( $this->calls, $before );
		$uploaded = count( array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/uploads/images.json' === $call[1] ) );
		$archived = count( array_filter( $calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], '/archive.json' ) ) );

		self::assertSame( CatalogPhotos::FAILED, $this->bases->find( $id )?->provider_photos['state'] ?? null );
		self::assertSame( 2, $uploaded, 'Front and back.' );
		self::assertSame( $uploaded, $archived, 'Every upload is archived.' );
	}

	public function test_nothing_is_called_while_printify_is_off(): void {
		Settings::save( array_merge( Settings::all(), array( Settings::PRINTIFY_ENABLED => false ) ) );

		try {
			( new PrintifyCatalog( $this->api ) )->browse( 'hoodie' );
			self::fail( 'Off.' );
		} catch ( PrintifyException $e ) {
			self::assertSame( PrintifyException::NOT_CONFIGURED, $e->reason() );
		}

		self::assertSame( array(), $this->calls );
	}

	public function test_calls_only_read_and_carry_the_token_and_a_429_waits(): void {
		$catalog = new PrintifyCatalog( $this->api );

		$catalog->browse( 'hoodie', '', true );
		$catalog->producers( 77 );
		$catalog->choice( '77-26' );

		self::assertSame( array( 'GET' ), array_values( array_unique( array_column( $this->calls, 0 ) ) ) );
		self::assertSame( 'Bearer ' . self::TOKEN, $this->calls[0][2]['headers']['Authorization'] );
		self::assertSame( 'MerchDashboard', $this->calls[0][2]['user-agent'], 'Printify requires a user agent.' );

		foreach ( $this->calls as $call ) {
			self::assertStringStartsWith( self::API . '/catalog/', $call[1] );
		}

		$this->answers[ self::API . '/catalog/blueprints/77.json' ] = self::answer( array( 'message' => 'Slow down' ), 429, array( 'retry-after' => '7' ) );

		try {
			$catalog->choice( '77-26' );
			self::fail( 'Rate limited.' );
		} catch ( PrintifyException $e ) {
			self::assertSame( array( PrintifyException::RATE_LIMITED, 7 ), array( $e->reason(), $e->retry_after ) );
			self::assertStringNotContainsString( self::TOKEN, $e->getMessage() . $e->detail . $e->call );
		}
	}

	public function test_the_whole_catalog_is_browsed_by_words_group_eu_and_producer(): void {
		$catalog = new PrintifyCatalog( $this->api );
		$ids     = static fn( array $found ): array => array_column( $found['products'], 'id' );

		self::assertSame( array( 5, 77, 443 ), $ids( $catalog->browse( '' ) ), 'Everything shows at once.' );
		self::assertSame( array( 77 ), $ids( $catalog->browse( 'gildan HOODED' ) ) );
		self::assertSame( array( 77 ), $ids( $catalog->browse( '', 'hoodies' ) ) );
		self::assertSame( array( 5 ), $ids( $catalog->browse( '', 'tshirts' ) ) );
		self::assertSame( array( 'tshirts', 'hoodies', 'wall', 'other' ), array_map( array( PrintifyCatalog::class, 'group_of' ), array( 'Unisex Cotton Crew Tee', 'Unisex Heavy Blend™ Hooded Sweatshirt', 'Posters (EU)', 'Golf Balls' ) ) );
		self::assertSame( array( 77 ), $ids( $catalog->browse( '', '', true ) ), 'Only what the producer in Germany makes.' );
		self::assertSame( array( 5, 77 ), $ids( $catalog->browse( '', '', false, 1, 29 ) ), 'Only what the producer in the US makes.' );
		self::assertSame( array( 'Textildruck Europa' ), array_column( $catalog->all_producers( true ), 'title' ) );
		self::assertSame( array( 'Textildruck Europa', 'Monster Digital' ), array_column( $catalog->all_producers(), 'title' ) );

		$all = $catalog->browse( '' );

		self::assertSame( array( array( 'Monster Digital' ), array( 'Textildruck Europa', 'Monster Digital' ), array() ), array_map( static fn( array $product ): array => array_column( $product['producers'], 'title' ), $all['products'] ), 'Each card names its producers, the EU first.' );
		self::assertTrue( $all['complete'] );

		$page = $catalog->browse( '', '', false, 9 );

		self::assertSame( array( 3, 1, 1 ), array( $page['total'], $page['page'], $page['pages'] ), 'A page past the end shows the last one.' );

		$producers = $catalog->producers( 77 );

		self::assertSame( array( 'Textildruck Europa', 'Monster Digital' ), array_column( $producers, 'title' ) );
		self::assertSame( array( 'DE', 'US' ), array_column( $producers, 'country' ) );

		self::assertSame( array( 'Textildruck Europa' ), array_column( $catalog->producers( 77, true ), 'title' ) );

		// Nothing is read again: the list is 5.5 MB, and the producers' products are kept too.
		$calls = count( $this->calls );

		$catalog->browse( 'tee', '', true );
		$catalog->browse( '', '', false, 1, 29 );
		$catalog->producers( 77 );

		self::assertSame( $calls + 1, count( $this->calls ), 'Only the producers of the product are asked again.' );
	}

	public function test_a_producer_placed_in_the_eu_by_the_administrator_counts_as_one(): void {
		// 2.16.4: WOYC has an address in the US at Printify but makes phone cases in Italy.
		$catalog = new PrintifyCatalog( $this->api );
		$ids     = static fn( array $found ): array => array_column( $found['products'], 'id' );

		self::assertSame( array( 77 ), $ids( $catalog->browse( '', '', true ) ) );
		self::assertTrue( PrintifyCatalog::set_place( 29, 'IT' ) );

		self::assertSame( array( 5, 77 ), $ids( $catalog->browse( '', '', true ) ), 'What the producer makes shows with the EU filter.' );
		self::assertSame( array( 'Monster Digital', 'Textildruck Europa' ), array_column( $catalog->all_producers( true ), 'title' ) );

		$producers = $catalog->producers( 77, true );

		self::assertSame( array( 'IT', 'DE' ), array_column( $producers, 'country' ) );
		self::assertSame( array( '', 'Halle (Saale)' ), array_column( $producers, 'city' ), 'Not the city of the address in the US.' );
		self::assertSame( array( true, true ), array_column( $producers, 'eu' ) );

		self::assertFalse( PrintifyCatalog::set_place( 29, 'US' ), 'Only a member state.' );
		self::assertTrue( PrintifyCatalog::set_place( 29, '' ) );
		self::assertSame( array( 77 ), $ids( $catalog->browse( '', '', true ) ), 'Back at the address.' );
		self::assertFalse( get_option( PrintifyCatalog::PLACES ) );
	}

	public function test_producers_a_page_has_no_time_for_are_read_in_the_background(): void {
		$api     = $this->api;
		$catalog = new PrintifyCatalog( $api, $this->files, $this->queue, 0.0 );
		$first   = $catalog->browse( '' );

		self::assertFalse( $first['complete'] );
		self::assertSame( array( array(), array(), array() ), array_column( $first['products'], 'producers' ), 'The page does not wait.' );
		self::assertSame( array( PrintifyCatalog::HOOK ), $this->queue->pending_hooks() );

		$catalog->browse( '' );

		self::assertCount( 1, $this->queue->pending_hooks(), 'Queued once.' );

		$this->queue->drain(
			static function ( string $hook ) use ( $api ): void {
				unset( $hook );
				( new PrintifyCatalog( $api, null, null, 60.0 ) )->read_producers();
			}
		);

		$after = $catalog->browse( '' );

		self::assertTrue( $after['complete'] );
		self::assertSame( array( 'Textildruck Europa (DE)', 'Monster Digital (US)' ), array_map( static fn( array $producer ): string => $producer['title'] . ' (' . $producer['country'] . ')', $after['products'][1]['producers'] ) );
	}

	public function test_a_small_picture_is_made_once_without_the_token_and_only_for_the_administrator(): void {
		$catalog    = new PrintifyCatalog( $this->api, $this->files );
		$thumbnails = new PrintifyThumbnails( $catalog );
		$input      = array(
			'product'  => '77',
			'_wpnonce' => wp_create_nonce( PrintifyThumbnails::ACTION ),
		);
		$response   = $thumbnails->response( $input );
		$size       = getimagesizefromstring( $response['body'] );

		self::assertSame( array( 200, 'image/jpeg' ), array( $response['status'], $response['headers']['Content-Type'] ) );
		self::assertSame( array( PrintifyCatalog::THUMB, PrintifyCatalog::THUMB ), is_array( $size ) ? array( $size[0], $size[1] ) : array() );

		$picture = array_values( array_filter( $this->calls, static fn( array $call ): bool => str_starts_with( $call[1], 'https://images.printify.com/' ) ) );

		self::assertCount( 1, $picture );
		self::assertArrayNotHasKey( 'headers', $picture[0][2], 'The picture host never gets the token.' );

		$thumbnails->response( $input );

		self::assertCount( 1, array_filter( $this->calls, static fn( array $call ): bool => str_starts_with( $call[1], 'https://images.printify.com/' ) ), 'It is kept.' );
		self::assertSame( 403, $thumbnails->response( array_merge( $input, array( '_wpnonce' => 'wrong' ) ) )['status'] );
		self::assertSame( 404, $thumbnails->response( array_merge( $input, array( 'product' => '443' ) ) )['status'], 'A product without a picture.' );
		self::assertStringContainsString( PrintifyException::NOT_FOUND, $thumbnails->response( array_merge( $input, array( 'product' => '443' ) ) )['body'], 'The administrator sees why.' );

		// A list kept by the version before pictures is read again.
		delete_transient( PrintifyCatalog::BLUEPRINTS );
		set_transient(
			PrintifyCatalog::BLUEPRINTS,
			array(
				array(
					'id'    => 77,
					'title' => 'Old',
					'brand' => 'Gildan',
				),
			),
			HOUR_IN_SECONDS
		);
		$this->files->delete( md5( 'printify-thumb|' . PrintifyCatalog::THUMB . '|https://images.printify.com/66c32f6ebb0d2981ff0aa7f3' ) . '.jpg' );

		self::assertSame( 200, $thumbnails->response( $input )['status'] );

		wp_set_current_user( 0 );

		self::assertSame( 403, $thumbnails->response( $input )['status'] );
	}

	public function test_a_side_holds_the_smallest_print_size_and_every_size_is_kept(): void {
		$choice = ( new PrintifyCatalog( $this->api ) )->choice( '77-26' );

		self::assertSame( 'Unisex Heavy Blend™ Hooded Sweatshirt', $choice['name'] );
		self::assertSame( array( 'Ash', 'Black' ), array_column( $choice['colors'], 'name' ) );
		self::assertSame( array( '#ffffff' ), array_values( array_unique( array_column( $choice['colors'], 'hex' ) ) ) );
		self::assertSame( array( 'S', 'M', 'L' ), $choice['sizes'] );
		self::assertSame( array( 'front', 'back', 'neck' ), array_column( $choice['sides'], 'placement' ) );

		$front = $choice['sides'][0];

		// 3531 × 2908 px at 300 dpi.
		self::assertSame( array( 299, 246, 300, 'dtg' ), array( $front['width_mm'], $front['height_mm'], $front['dpi'], $front['technique'] ) );
		self::assertSame( array( 1000, 1000 ), array( $front['template_width'], $front['template_height'] ) );
		self::assertSame( '32870', $choice['variants']['Ash']['S'] );
		self::assertTrue( $choice['printed'] );
		self::assertArrayNotHasKey( 'groups', $choice, 'One base product covers every size.' );
	}

	public function test_sizes_of_another_shape_get_their_own_sides_and_inches_become_centimetres(): void {
		$poster = static fn( int $id, string $size, int $width, int $height ): array => array(
			'id'           => $id,
			'options'      => array( 'size' => $size ),
			'placeholders' => array(
				array(
					'position'          => 'front',
					'decoration_method' => 'digital-printing',
					'width'             => $width,
					'height'            => $height,
				),
			),
		);

		$this->answers[ self::API . '/catalog/blueprints/443.json' ]                             = self::answer( array( 'title' => 'Posters (in)' ) );
		$this->answers[ self::API . '/catalog/blueprints/443/print_providers/26/variants.json' ] = self::answer(
			array(
				'variants' => array(
					$poster( 1, '11.7" x 16.5"', 3510, 4950 ),
					$poster( 2, '16.5" x 23.4"', 4950, 7020 ),
					$poster( 3, '16.5" x 11.7"', 4950, 3510 ),
				),
			)
		);

		$catalog = new PrintifyCatalog( $this->api );
		$choice  = $catalog->choice( '443-26' );

		self::assertSame( array( array( '11.7" x 16.5"', '16.5" x 23.4"' ), array( '16.5" x 11.7"' ) ), array_column( $choice['sides'], 'sizes' ), 'Upright and lying are two sides.' );
		self::assertSame( array( 297, 419 ), array( $choice['sides'][0]['width_mm'], $choice['sides'][0]['height_mm'] ), 'The smallest of a shape fits all its sizes.' );
		self::assertArrayNotHasKey( 'sizes', ( new PrintifyCatalog( $this->api ) )->choice( '77-26' )['sides'][0], 'A garment\'s sizes share one shape.' );

		$id   = $this->import( '443-26', array( '30 × 42 cm', '42 × 30 cm' ), array( 'front' ), '', array( 'Standard' ) );
		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( 'Posters (cm)', $base->name );
		self::assertSame( array( '30 × 42 cm', '42 × 30 cm' ), $base->sizes );
		self::assertSame( array( array( '30 × 42 cm' ), array( '42 × 30 cm' ) ), array_map( static fn( $view ): array => $view->sizes, $base->views ) );
		self::assertSame( '30 × 42 cm', array_key_first( $this->bases->provider( $id )['variants']['standard'] ?? array() ) );

		$inches = $this->bases->find( $this->import( '443-26', array( '11.7" x 16.5"' ), array( 'front' ), 'in', array( 'Standard' ) ) );

		self::assertSame( array( '11.7" x 16.5"' ), $inches->sizes ?? null, 'Inches when they are asked for.' );
	}

	public function test_a_product_without_colours_uses_its_other_option_and_a_large_print_stays_within_the_limit(): void {
		$url = self::API . '/catalog/blueprints/443/print_providers/26/variants.json';

		$this->answers[ self::API . '/catalog/blueprints/443.json' ] = self::answer( array( 'title' => 'Posters (EU)' ) );
		$this->answers[ $url ]                                       = self::answer(
			array(
				'variants' => array(
					array(
						'id'           => 62338,
						'options'      => array(
							'size'  => '27.5" x 39.4"',
							'paper' => 'Glossy',
						),
						'placeholders' => array(
							array(
								'position'          => 'front',
								'decoration_method' => 'digital-printing',
								'width'             => 7020,
								'height'            => 9930,
							),
						),
					),
				),
			)
		);

		$choice = ( new PrintifyCatalog( $this->api ) )->choice( '443-26' );

		self::assertSame( array( 'Glossy' ), array_column( $choice['colors'], 'name' ) );
		self::assertLessThanOrEqual( DesignerFiles::MAX_PIXELS, $choice['sides'][0]['height'] );
	}

	public function test_every_phone_model_comes_with_its_whole_name(): void {
		// 2.16.5: WOYC's Tough Cases have 92 models; the import kept 60 and cut names at 20 characters.
		$models = array_merge( array_map( static fn( int $i ): string => 'Phone ' . $i, range( 1, 80 ) ), array( 'Samsung Galaxy S24 Ultra', 'Samsung Galaxy S24 Plus', 'iPhone 18 Pro Max', 'iPhone 18 Pro Max with Screen Protector', 'iPhone 18 Pro with Screen Protector' ) );
		$rows   = array();

		foreach ( $models as $index => $model ) {
			foreach ( array( 'Glossy', 'Matte' ) as $surface ) {
				$rows[] = array(
					'id'           => 90000 + 2 * $index + ( 'Matte' === $surface ? 1 : 0 ),
					'options'      => array(
						'size'    => $model,
						'surface' => $surface,
					),
					'placeholders' => array(
						array(
							'position'          => 'front',
							'decoration_method' => 'dye-sublimation',
							'width'             => 1200,
							'height'            => 2000,
						),
					),
				);
			}
		}

		$this->answers[ self::API . '/catalog/blueprints/421.json' ]                             = self::answer( array( 'title' => 'Tough Cases' ) );
		$this->answers[ self::API . '/catalog/blueprints/421/print_providers/23/variants.json' ] = self::answer( array( 'variants' => $rows ) );

		$choice = ( new PrintifyCatalog( $this->api ) )->choice( '421-23' );

		self::assertSame( $models, $choice['sizes'], 'All 85 models, none cut.' );
		self::assertSame( array( 'Glossy', 'Matte' ), array_column( $choice['colors'], 'name' ) );
		self::assertSame( '90167', $choice['variants']['Matte']['iPhone 18 Pro Max with Screen Protector'] ?? null );
		self::assertSame( '90168', $choice['variants']['Glossy']['iPhone 18 Pro with Screen Protector'] ?? null );
	}

	public function test_a_bad_reference_or_a_product_without_print_areas_is_refused(): void {
		$catalog = new PrintifyCatalog( $this->api );

		$this->answers[ self::API . '/catalog/blueprints/77/print_providers/30/variants.json' ] = self::answer( array( 'variants' => array() ) );

		foreach ( array( '77', '77-26/../orders', '77-30' ) as $ref ) {
			try {
				$catalog->choice( $ref );
				self::fail( 'Refused: ' . $ref );
			} catch ( PrintifyException $e ) {
				self::assertSame( PrintifyException::INVALID, $e->reason() );
			}
		}
	}

	public function test_an_import_gives_sheets_that_take_the_company_s_photos_and_is_not_flat(): void {
		$id   = $this->import();
		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( array( 'printify', 'draft' ), array( $base->source, $base->status ) );
		self::assertSame( array( 'Ash', 'Black' ), array_column( $base->colors, 'name' ) );
		self::assertSame( array( 'S', 'M', 'L' ), $base->sizes );
		self::assertSame( array( 'Front', 'Back' ), array_map( static fn( $view ): string => $view->name, $base->views ) );

		$view = $base->views[0];

		self::assertSame( array( 1000, 1000, false, 299, 246 ), array( $view->width, $view->height, $view->flat, $view->width_mm, $view->height_mm ) );
		self::assertSame( array( 100 ), array( $view->area['x'] ), 'The area fills the sheet\'s width until it is drawn.' );
		self::assertFalse( $this->bases->provider( $id )['flat'] ?? true, 'A design prints with transparency.' );

		$this->base_service()->add_color_photos( $id, 'front', array( 'Black' => AlertImagesTest::upload( AlertImagesTest::png( 1000, 1000 ), 'Black.png' ) ) );

		self::assertSame( array( 'black' ), array_keys( $this->bases->find( $id )?->views[0]->color_backgrounds() ?? array() ) );
	}

	public function test_a_shop_is_digits_audited_and_an_empty_field_removes_it(): void {
		try {
			$this->account->set_shop( 'store-1' );
			self::fail( 'Not digits.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PRINTIFY_SHOP, $e->reason() );
		}

		self::assertTrue( $this->account->set_shop( ' 29877825 ' ) );
		self::assertFalse( $this->account->set_shop( '29877825' ), 'The same shop changes nothing.' );
		self::assertSame( '29877825', $this->account->shop() );
		self::assertStringContainsString( 'printify_shop', (string) wp_json_encode( $this->rows( Tables::AUDIT_LOG ) ) );
		self::assertTrue( $this->account->set_shop( '' ) );
		self::assertSame( '', $this->account->shop() );
	}

	public function test_with_a_shop_an_import_measures_printify_s_photos_and_deletes_its_temporary_products(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );

		$id   = $this->import( shop: true );
		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		self::assertSame( 'ready', $this->bases->import( $id )['state'] ?? null, (string) wp_json_encode( $this->bases->import( $id ) ) );
		self::assertSame( array( 'Front', 'Back' ), array_map( static fn( $view ): string => $view->name, $base->views ) );
		self::assertSame( array( '#c8c8c8', '#1e1e1e' ), array_column( $base->colors, 'hex' ), 'Printify names no colour codes: they are measured on the photos.' );

		foreach ( array( array( 50, 60, 85, 70 ), array( 60, 50, 62, 70 ) ) as $index => [ $x, $y, $width, $height ] ) {
			$area = $base->views[ $index ]->area;

			self::assertSame( array( 200, 200 ), array( $base->views[ $index ]->width, $base->views[ $index ]->height ) );
			self::assertGreaterThanOrEqual( $x - 2, $area['x'], 'Inside the marker.' );
			self::assertGreaterThanOrEqual( $y - 2, $area['y'] );
			self::assertLessThanOrEqual( $x + $width + 2, $area['x'] + $area['width'] );
			self::assertLessThanOrEqual( $y + $height + 2, $area['y'] + $area['height'] );
		}

		$creates = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && str_ends_with( $call[1], '/products.json' ) ) );
		$bodies  = array_map( static fn( array $call ): array => (array) json_decode( (string) $call[2]['body'], true ), $creates );

		self::assertSame( array( array( 32870 ), array( 32870, 32880 ), array( 32870 ) ), array_map( static fn( array $body ): array => $body['print_areas'][0]['variant_ids'] ?? array(), $bodies ), 'The markers in the first colour, then every colour, then the stripes in the first colour.' );
		self::assertSame( array( 'front', 'back' ), array_column( $bodies[0]['print_areas'][0]['placeholders'] ?? array(), 'position' ) );
		self::assertGreaterThanOrEqual( 1, $bodies[0]['print_areas'][0]['placeholders'][1]['images'][0]['scale'] ?? 0, 'The file covers the print area.' );

		$deleted = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call[0] ) );

		self::assertSame( array( self::API . '/shops/' . self::SHOP . '/products/' . self::MARKER . '.json', self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json', self::API . '/shops/' . self::SHOP . '/products/' . self::STRIPES . '.json' ), array_column( $deleted, 1 ), 'Every temporary product is deleted.' );
		self::assertSame( array(), $base->views[0]->guides, 'A T-shirt\'s side has no guides.' );
		self::assertSame( array(), array_filter( $this->calls, static fn( array $call ): bool => str_contains( $call[1], 'publish' ) || str_contains( $call[1], 'orders' ) ), 'Nothing is published or ordered.' );

		foreach ( $this->calls as $call ) {
			if ( str_starts_with( $call[1], 'https://images-api.printify.com/' ) ) {
				self::assertArrayNotHasKey( 'headers', $call[2], 'A photo is fetched without the token.' );
			}
		}

		self::assertNotContains( self::photo( self::BLANK, 32870, 103, 'size-chart' ), array_column( $this->calls, 1 ), 'A size chart is no photo.' );
	}

	public function test_a_print_around_the_product_is_designed_on_a_sheet_and_the_views_are_offered(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		// Like the Sky Water Bottle: the front photo shows only a strip of the print area.
		$this->answers[ self::photo( self::MARKER, 32870, 101, 'front' ) ] = self::shirt( array( 200, 200, 200 ), array( array( 80, 60, 30, 70, array( 250, 5, 250 ) ) ) );

		$id       = $this->import( shop: true );
		$base     = $this->bases->find( $id );
		$provider = $this->bases->provider( $id );

		self::assertNotNull( $base );
		self::assertNotNull( $provider );
		self::assertSame( array( 299, 246 ), array( $base->views[0]->width_mm, $base->views[0]->height_mm ), 'The whole print area, not the strip the photo shows.' );
		self::assertSame( array( 'background' ), array_keys( $base->views[0]->layers ), 'A sheet, not a photo per colour.' );
		self::assertSame( array( 'background', 'background:black' ), array_keys( $base->views[1]->layers ), 'The back shows in whole: designed on the photos.' );
		self::assertSame( array( 'front', 'back', 'context-1' ), array_keys( $provider['printify_thumbs'] ), 'A view per camera name; no size chart.' );

		// Where the views face on the sheet (step 57.15), with their photos as figures; no room.
		$guides = $base->views[0]->guides;

		$by_name = array_column( $guides, null, 'label' );

		self::assertEqualsCanonicalizing( array( 'back', 'front' ), array_keys( $by_name ), 'The front and the back; no room.' );
		self::assertEqualsWithDelta( 0.5, $by_name['front']['x'] ?? -1, 0.03 );
		// The back faces the sheet's ends: just after 0 or just before 1.
		self::assertLessThan( 0.03, min( $by_name['back']['x'] ?? 0.5, 1 - ( $by_name['back']['x'] ?? 0.5 ) ) );
		self::assertSame( array( 0, 0 ), array( $by_name['front']['figure'] ?? -1, $by_name['back']['figure'] ?? -1 ), 'The photos are found when the side is sent.' );

		// Step 57.19: each view drawn as in Printify's editor, with the part of the print it shows.
		self::assertEqualsCanonicalizing( array( 'front', 'back' ), array_keys( $provider['printify_drawings'] ), 'A drawing of each view with a guide.' );

		$assets  = new DesignerAssetRepository( $this->wpdb );
		$drawing = $assets->find( $provider['printify_drawings']['back'] );

		self::assertNotNull( $drawing );
		self::assertSame( ImageProbe::DRAWING_HEIGHT, (int) ( getimagesize( (string) $this->files->path( (string) $drawing['file'] ) )[1] ?? 0 ), 'Drawn at twice the height shown.' );

		// The shirt is drawn from x 28 to 171 (a margin of 2 px); its print from 60 to 139.
		foreach ( array( 'front', 'back' ) as $name ) {
			$box = $by_name[ $name ]['box'] ?? null;

			self::assertNotNull( $box, $name );
			self::assertEqualsWithDelta( 32 / 144, $box['x'], 0.02, $name );
			self::assertEqualsWithDelta( 80 / 144, $box['width'], 0.02, $name );
		}

		self::assertArrayHasKey( 'front', $by_name );
		self::assertNull( $by_name['front']['seam'], 'The sheet does not start on the front.' );
		// The sheet's last stripe meets its first at x 100 on the back.
		self::assertEqualsWithDelta( 72 / 144, $by_name['back']['seam'] ?? -1, 0.02, 'Where the sheet starts on the back.' );
		// Room under the sheet for the drawings.
		self::assertLessThanOrEqual( 800, $base->views[0]->area['y'] + $base->views[0]->area['height'] );

		$sent = array_column( MeDesignerController::view_data( $base, $base->views[0], $provider['printify_drawings'] + $provider['printify_thumbs'] )['guides'], null, 'label' );

		self::assertSame( $provider['printify_drawings']['front'], $sent['Front']['figure'] ?? null, 'The view\'s drawing under its guide, its name for creators.' );
		self::assertSame( $provider['printify_drawings']['back'], $sent['Back']['figure'] ?? null );
		self::assertSame( $by_name['back']['box'] ?? 'missing', $sent['Back']['box'] ?? null );
		self::assertSame( $by_name['back']['seam'] ?? 'missing', $sent['Back']['seam'] ?? null );
		self::assertSame( array(), $base->views[1]->guides, 'The back shows whole: no guides.' );
		self::assertSame( array( 'front', 'back' ), array_values( $provider['slots'] ) );
		self::assertNull( $provider['printify_photos'], 'Every view until the administrator chooses.' );

		$this->base_service()->set_printify_photos( $id, array( 'back', 'nonsense' ) );

		self::assertSame( array( 'back' ), $this->bases->provider( $id )['printify_photos'] ?? null );

		// The provider's thumbnails and drawings go with the base product.
		$this->base_service()->delete( $id );

		foreach ( array_merge( array_values( $provider['printify_drawings'] ), array_values( $provider['printify_thumbs'] ) ) as $asset ) {
			self::assertNull( $assets->find( $asset ), 'No asset is left behind.' );
		}
	}

	public function test_printify_makes_the_chosen_views_of_a_submitted_design_and_deletes_its_product(): void {
		$version = $this->printify_submitted();
		$mockups = $this->printify_mockups();
		$review  = new DesignerReview( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->queue, 2, static function (): void {} );
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups']['front'];

		$this->calls = array();
		$mockups->submitted( $version );

		self::assertSame( 'running', $this->products->version( $version )['mockup_state'] ?? null );

		try {
			$review->approve( $version );
			self::fail( 'Not while Printify makes the mockups.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::MOCKUPS_PENDING, $e->reason() );
		}

		$this->drain_mockups( $mockups );

		$upload = $this->first_call( 'POST', self::API . '/uploads/images.json' );
		$body   = (array) json_decode( (string) ( $upload[2]['body'] ?? '' ), true );

		self::assertStringContainsString( '/merchboard/v1/designer-print/' . $version . '/front', urldecode( (string) ( $body['url'] ?? '' ) ), 'The print file as a signed URL.' );

		$create  = $this->first_call( 'POST', self::API . '/shops/' . self::SHOP . '/products.json' );
		$product = (array) json_decode( (string) ( $create[2]['body'] ?? '' ), true );

		self::assertSame( array( 32870, 32880 ), $product['print_areas'][0]['variant_ids'] ?? null, 'A variant per chosen colour, the first chosen size.' );
		self::assertSame( array( 'front' ), array_column( $product['print_areas'][0]['placeholders'] ?? array(), 'position' ) );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );

		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotSame( $before['ash']['file'], $files['mockups']['front']['ash']['file'] ?? null, 'The side\'s own view replaces the browser\'s mockup.' );
		self::assertNull( $this->files->path( $before['ash']['file'] ), 'The replaced mockup is deleted.' );
		self::assertSame( array( 'ash', 'black' ), array_keys( $files['mockups'][ SubmissionFiles::SCENE . '0' ] ?? array() ), 'The room view is an environment photo in each colour.' );
		self::assertArrayNotHasKey( SubmissionFiles::SCENE . '1', $files['mockups'], 'The back is a side\'s own view, never an environment photo, even unused.' );
		self::assertArrayNotHasKey( 'back', $files['mockups'], 'An unused side gets no photo.' );
		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json' ), 'The temporary product is deleted.' );
		self::assertNotNull( $this->first_call( 'POST', self::API . '/uploads/6b04a1527e91123b90c950e1/archive.json' ), 'The print file is archived.' );

		// Step 57.21: the studio photos lose their white backdrop; the shirt stays.
		foreach ( array( 'front', SubmissionFiles::SCENE . '0' ) as $key ) {
			foreach ( array( 'ash', 'black' ) as $color ) {
				$this->assertCutOut( (string) ( $files['mockups'][ $key ][ $color ]['file'] ?? '' ), $key . ' ' . $color );
			}
		}

		$review->approve( $version );
		self::assertSame( 'approved', $this->products->version( $version )['status'] ?? null );
	}

	public function test_with_photos_per_model_each_model_gets_its_own_photo_and_nothing_stays(): void {
		$version = $this->printify_submitted( 'Model tee' );
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );
		$mockups = $this->printify_mockups();

		// Phase 82: the front of each model; Printify shows a photo of ash S only (the fake shop).
		$this->bases->set_printify_models( $base, true, array( 'front' ) );
		$this->calls = array();
		$mockups->submitted( $version );
		$this->drain_mockups( $mockups );

		$create = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/shops/' . self::SHOP . '/products.json' === $call[1] ) );
		$models = (array) json_decode( (string) ( $create[1][2]['body'] ?? '' ), true );
		$files  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );

		self::assertCount( 2, $create, 'The colours\' product, then one of the models.' );
		self::assertSame( array( 32870, 32871, 32880 ), array_column( (array) ( $models['variants'] ?? array() ), 'id' ), 'Every chosen colour and size with a variant.' );
		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'ash' => array( 'S' ) ), array_map( 'array_keys', $files['models'] ), 'Each model Printify showed gets its photo.' );
		self::assertArrayHasKey( 'ash', $files['mockups']['front'] ?? array(), 'The colours\' photos stay.' );
		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json' ), 'The colours\' product is deleted.' );
		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::MARKER . '.json' ), 'The models\' product is deleted.' );
		self::assertContains( 'front', $this->bases->provider( $base )['printify_cameras'] ?? array() );
	}

	public function test_the_templates_of_a_zip_are_traced_into_the_shapes_of_their_models(): void {
		$id       = $this->import();
		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );
		$rows     = array();

		// Phase 83: the sizes' print areas at Printify; S and M of one shape, L of another.
		foreach ( (array) $provider['variants'] as $by_size ) {
			foreach ( (array) $by_size as $size => $variant ) {
				$rows[] = array(
					'id'           => (int) $variant,
					'options'      => array( 'size' => $size ),
					'placeholders' => array(
						array(
							'position' => 'front',
							'width'    => 'L' === $size ? 100 : 120,
							'height'   => 'L' === $size ? 100 : 200,
						),
					),
				);
			}
		}

		$this->answers[ self::API . '/catalog/blueprints/77/print_providers/26/variants.json' ] = self::answer( array( 'variants' => $rows ) );

		$zip  = new \ZipArchive();
		$path = (string) wp_tempnam( 'merchboard-test-templates' );
		$zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
		// Phase 84: a template's outline and camera hole are black lines, the hole light grey inside (the see-through grey on white).
		$template = Photo::png(
			120,
			200,
			array( 255, 255, 255 ),
			array(
				array( 12, 10, 96, 180, array( 0, 0, 0 ) ),
				array( 14, 12, 92, 176, array( 255, 255, 255 ) ),
				array( 24, 20, 36, 40, array( 0, 0, 0 ) ),
				array( 26, 22, 32, 36, array( 190, 190, 190 ) ),
			)
		);
		$zip->addFromString( 'Hoodies S.png', $template );
		$zip->addFromString( 'Hoodies M.png', $template );
		$zip->addFromString( 'Hoodies L.png', Photo::png( 120, 200, array( 255, 255, 255 ) ) );
		$zip->addFromString( '__MACOSX/._Hoodies S.png', 'mac' );
		$zip->addFromString( 'Template info.png', Photo::png( 50, 50, array( 255, 255, 255 ) ) );
		$zip->close();

		$url = 'https://images.printify.com/api/catalog/0123456789abcdef01234567';

		$this->answers[ $url ] = array(
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
			'body'     => (string) file_get_contents( $path ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test file.
		);
		wp_delete_file( $path );

		$templates = new PrintifyTemplates( $this->bases, $this->base_service(), $this->api );

		self::assertSame( 2, $templates->from_url( $id, $url ) );

		$stored = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );
		$shape  = $stored['model_shapes']['S'] ?? self::fail( 'S has no shape.' );

		self::assertSame( array( 'S', 'M' ), array_keys( $stored['model_shapes'] ) );
		self::assertSame( ModelShapes::TEMPLATE, $shape['source'] );
		self::assertFalse( $shape['approved'], 'A traced shape waits for the administrator.' );
		self::assertCount( 1, $shape['holes'], 'The camera hole.' );
		self::assertEqualsWithDelta( 0.1, min( 2.0, ...array_column( $shape['outline'], 0 ) ), 0.02 );
		self::assertEqualsWithDelta( 0.05, min( 2.0, ...array_column( $shape['outline'], 1 ) ), 0.02 );
		self::assertEqualsWithDelta( 0.2, min( 2.0, ...array_column( $shape['holes'][0], 0 ) ), 0.03 );
		self::assertSame( array(), $stored['printify_templates'], 'The pictures are not kept.' );
		self::assertSame( array( 'Hoodies L' ), PrintifyTemplates::unmatched( $stored ), 'L has other pixels; the Mac\'s copy and the legend are no templates.' );

		// The administrator's own shape is never replaced by a template.
		$this->base_service()->set_model_shape( $id, 'M', array( 'outline' => array( array( 0, 0 ), array( 1, 0 ), array( 1, 1 ), array( 0, 1 ) ) ) );

		self::assertSame( 1, $templates->from_url( $id, $url ) );
		self::assertSame( ModelShapes::MANUAL, $this->bases->provider( $id )['model_shapes']['M']['source'] ?? null );

		// Another address is refused before any call.
		$this->calls = array();

		try {
			$templates->from_url( $id, 'https://example.com/templates.zip' );
			self::fail( 'Another address was taken.' );
		} catch ( PrintifyException $e ) {
			self::assertSame( PrintifyException::INVALID, $e->reason() );
			self::assertSame( array(), $this->calls );
		}

		// Forgotten, the list goes and the shapes stay.
		$templates->remove( $id );

		self::assertNull( PrintifyTemplates::unmatched( $this->bases->provider( $id ) ) );
		self::assertArrayHasKey( 'S', $this->bases->provider( $id )['model_shapes'] ?? array() );
	}

	public function test_with_no_view_chosen_only_each_model_gets_its_photo(): void {
		$version = $this->printify_submitted( 'Model only tee' );
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );
		$mockups = $this->printify_mockups();
		$before  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null )['mockups']['front'];

		// Review of phase 82: the models' photos need no view of the colours.
		$this->bases->set_printify_photos( $base, array() );
		$this->bases->set_printify_models( $base, true, array( 'front' ) );
		$this->calls = array();
		$mockups->submitted( $version );
		$this->drain_mockups( $mockups );

		$create = array_values( array_filter( $this->calls, static fn( array $call ): bool => 'POST' === $call[0] && self::API . '/shops/' . self::SHOP . '/products.json' === $call[1] ) );
		$files  = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );

		self::assertCount( 1, $create, 'Only the models\' product.' );
		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'ash' => array( 'S' ) ), array_map( 'array_keys', $files['models'] ) );
		self::assertSame( $before['ash']['file'], $files['mockups']['front']['ash']['file'] ?? null, 'The browser\'s mockups stay.' );
		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::MARKER . '.json' ), 'The models\' product is deleted.' );
	}

	public function test_a_light_colour_is_cut_against_a_dark_one_printify_makes_only_for_that(): void {
		$version = $this->printify_submitted( 'Light tee', true, array( 'ash' ) );
		// Ash is a light colour here; black is far from it.
		$this->set_hex( (int) ( $this->products->version( $version )['base_id'] ?? 0 ), array( 'ash' => '#f0f0f0' ) );

		$mockups     = $this->printify_mockups();
		$this->calls = array();
		$mockups->submitted( $version );
		$this->drain_mockups( $mockups );

		$create  = $this->first_call( 'POST', self::API . '/shops/' . self::SHOP . '/products.json' );
		$product = (array) json_decode( (string) ( $create[2]['body'] ?? '' ), true );

		self::assertSame( array( 32870, 32880 ), array_column( $product['variants'] ?? array(), 'id' ), 'Black is made too, only to compare.' );
		self::assertSame( array( 32870, 32880 ), $product['print_areas'][0]['variant_ids'] ?? null );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );

		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( array( 'ash' ), array_keys( $files['mockups']['front'] ?? array() ), 'Black\'s photos are never stored.' );
		$this->assertCutOut( (string) ( $files['mockups']['front']['ash']['file'] ?? '' ), 'front ash' );
		self::assertNotNull( $this->first_call( 'GET', self::photo( self::BLANK, 32880, 101, 'front' ) ), 'Black\'s front is fetched to compare.' );
		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json' ) );
	}

	public function test_a_main_image_chosen_among_the_views_becomes_the_stored_photo(): void {
		$version = $this->printify_submitted( 'View tee' );

		// Step 57.22: chosen in the dialog before Printify's photos exist.
		$this->products->set_primary_image( $version, '_view-context-1:black' );

		$mockups = $this->printify_mockups();
		$mockups->submitted( $version );
		$this->drain_mockups( $mockups );

		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertSame( SubmissionFiles::SCENE . '0:black', $this->products->version( $version )['primary_image'] ?? null, 'The room in black is stored as its environment photo.' );

		// A view that is not stored (the back has no design) stays: the shop shows the colour's first image.
		$second = $this->printify_submitted( 'Back tee' );

		$this->products->set_primary_image( $second, '_view-back:ash' );
		$mockups->submitted( $second );
		$this->drain_mockups( $mockups );

		self::assertSame( '_view-back:ash', $this->products->version( $second )['primary_image'] ?? null );
	}

	public function test_a_light_colour_without_a_far_colour_keeps_its_photos(): void {
		$version = $this->printify_submitted( 'Pale tee', true, array( 'ash' ) );
		// Every colour light: nothing to compare against, and a light shirt alone could vanish.
		$this->set_hex(
			(int) ( $this->products->version( $version )['base_id'] ?? 0 ),
			array(
				'ash'   => '#f0f0f0',
				'black' => '#e8e8e8',
			)
		);

		$mockups = $this->printify_mockups();
		$mockups->submitted( $version );
		$this->drain_mockups( $mockups );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );
		$path  = $this->files->path( (string) ( $files['mockups']['front']['ash']['file'] ?? '' ) );

		self::assertSame( 'ready', $this->products->version( $version )['mockup_state'] ?? null );
		self::assertNotNull( $path );
		self::assertFalse( ImageProbe::transparent( (string) file_get_contents( $path ) ), 'Printify\'s photo as it is.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored designer file.
	}

	/**
	 * Asserts that a stored mockup is a PNG whose corner is clear and whose
	 * shirt (30, 30 to 170, 180 in shirt()) stays.
	 *
	 * @param string $file    Stored name.
	 * @param string $message What it is.
	 */
	private function assertCutOut( string $file, string $message ): void {
		$path = $this->files->path( $file );

		self::assertNotNull( $path, $message );

		$image = imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A stored designer file.

		self::assertNotFalse( $image, $message );
		self::assertSame( 127, ( (int) imagecolorat( $image, 2, 2 ) >> 24 ) & 127, $message . ': the backdrop is clear.' );
		self::assertSame( 0, ( (int) imagecolorat( $image, 100, 100 ) >> 24 ) & 127, $message . ': the shirt stays.' );
	}

	/**
	 * Sets colour codes of a base product.
	 *
	 * @param int                   $base Base product.
	 * @param array<string, string> $hex  `#rrggbb` by colour key.
	 */
	private function set_hex( int $base, array $hex ): void {
		$table  = Tables::name( $this->wpdb, Tables::DESIGNER_BASES );
		$colors = (array) json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT colors FROM %i WHERE id = %d', $table, $base ) ), true );

		foreach ( $colors as $at => $color ) {
			if ( is_array( $color ) && isset( $hex[ $color['key'] ?? '' ] ) ) {
				$colors[ $at ]['hex'] = $hex[ $color['key'] ];
			}
		}

		$this->wpdb->update( $table, array( 'colors' => (string) wp_json_encode( $colors ) ), array( 'id' => $base ) );
		self::assertSame( $hex, array_intersect_key( array_column( $this->bases->find( $base )->colors ?? array(), 'hex', 'key' ), $hex ) );
	}

	public function test_only_the_ticked_views_are_made_and_a_failure_keeps_the_browser_s_mockups(): void {
		$version = $this->printify_submitted();
		$base    = (int) ( $this->products->version( $version )['base_id'] ?? 0 );

		$this->base_service()->set_printify_photos( $base, array( 'front' ) );

		$mockups = $this->printify_mockups();
		$mockups->submitted( $version );
		$this->drain_mockups( $mockups );

		$files = SubmissionFiles::decode( $this->products->version( $version )['files'] ?? null );

		self::assertArrayNotHasKey( SubmissionFiles::SCENE . '0', $files['mockups'], 'The room was not ticked.' );

		// Every view unticked: no product is made at all.
		$this->base_service()->set_printify_photos( $base, array() );
		$third       = $this->printify_submitted( 'Third tee' );
		$this->calls = array();
		$mockups->submitted( $third );

		self::assertSame( array(), $this->queue->pending, 'Nothing to make.' );
		self::assertNotSame( 'running', $this->products->version( $third )['mockup_state'] ?? null );

		// A second design: Printify fails while it is looked at.
		$this->base_service()->set_printify_photos( $base, array( 'front' ) );
		$second = $this->printify_submitted( 'Second tee' );
		$before = SubmissionFiles::decode( $this->products->version( $second )['files'] ?? null )['mockups'];

		$this->answers[ self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json' ] = static fn( string $method ): array => 'DELETE' === $method ? self::answer( array() ) : self::answer( array( 'message' => 'Down' ), 500 );
		$this->calls = array();
		$mockups->submitted( $second );
		$this->drain_mockups( $mockups );

		self::assertSame( 'failed', $this->products->version( $second )['mockup_state'] ?? null );
		self::assertSame( $before, SubmissionFiles::decode( $this->products->version( $second )['files'] ?? null )['mockups'] );
		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json' ), 'Nothing stays at Printify.' );
	}

	public function test_a_creator_sees_printify_s_mockups_of_a_draft_and_nothing_stays(): void {
		$draft   = $this->printify_submitted( 'Preview tee', false );
		$mockups = $this->printify_mockups();
		$base    = $this->bases->find( (int) ( $this->products->version( $draft )['base_id'] ?? 0 ) );

		self::assertNotNull( $base );
		self::assertTrue( $mockups->can_preview( $base ) );
		self::assertSame( 'none', $mockups->preview( $draft )['status'] );

		$this->calls = array();
		$mockups->start_preview( $draft );

		$job = array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => PrintifyMockups::PREVIEW_HOOK === $job['hook'] ) );

		self::assertCount( 1, $job, 'Its product is removed later in any case.' );

		$state = $mockups->preview( $draft );

		self::assertSame( 'done', $state['status'] );
		// Step 57.22: the views the shop gets, each a main image to choose; the back has no design, so not its own view.
		self::assertSame( array( '_view-front', '_view-context-1' ), array_column( $state['images'], 'choice' ), 'Front and the room; no size chart, no empty back.' );
		self::assertSame( array( 'front', 'context-1' ), array_column( $state['images'], 'name' ) );
		self::assertSame(
			array( 'Front', 'Environment 1', 'Model 2', 'Left side', 'Folded' ),
			array_map( array( MeDesignerController::class, 'view_name' ), array( 'front', 'context-1', 'person-2', 'left-side', 'folded' ) ),
			'What creators read for each camera; never the provider.'
		);
		self::assertStringStartsWith( 'data:image/png;base64,', $state['images'][0]['url'], 'Never the address of the provider.' );
		self::assertSame( 'ash', $state['images'][0]['color'] );

		$create = $this->first_call( 'POST', self::API . '/shops/' . self::SHOP . '/products.json' );
		$body   = (array) json_decode( (string) ( $create[2]['body'] ?? '' ), true );

		self::assertSame( array( 32870 ), $body['print_areas'][0]['variant_ids'] ?? null, 'The first colour only.' );

		// Another chosen colour when asked for; one not chosen gives the first.
		foreach ( array(
			'black' => 32880,
			'red'   => 32870,
		) as $color => $variant ) {
			$this->calls = array();
			$mockups->start_preview( $draft, $color );

			$create = $this->first_call( 'POST', self::API . '/shops/' . self::SHOP . '/products.json' );
			$body   = (array) json_decode( (string) ( $create[2]['body'] ?? '' ), true );

			self::assertSame( array( $variant ), $body['print_areas'][0]['variant_ids'] ?? null, $color );
		}

		// Phase 83: the model asked for (a chosen size); one not chosen gives the first.
		foreach ( array(
			'M'  => 32871,
			'XL' => 32870,
		) as $size => $variant ) {
			$this->calls = array();
			$mockups->start_preview( $draft, 'ash', $size );

			$create = $this->first_call( 'POST', self::API . '/shops/' . self::SHOP . '/products.json' );
			$body   = (array) json_decode( (string) ( $create[2]['body'] ?? '' ), true );

			self::assertSame( array( $variant ), $body['print_areas'][0]['variant_ids'] ?? null, $size );
		}

		// Every view unticked: none is shown, as none comes in the shop.
		$this->base_service()->set_printify_photos( (int) $base->id, array() );
		$mockups->start_preview( $draft );
		self::assertSame( array(), $mockups->preview( $draft )['images'] );

		// The job of the last start cleans up; an older start's job leaves a newer preview alone,
		// and the starts above may fall in different seconds.
		$jobs = array_values( array_filter( $this->queue->pending, static fn( array $job ): bool => PrintifyMockups::PREVIEW_HOOK === $job['hook'] ) );
		$mockups->clean_preview( $draft, $jobs[ count( $jobs ) - 1 ]['args'][1] ?? 0 );

		self::assertNotNull( $this->first_call( 'DELETE', self::API . '/shops/' . self::SHOP . '/products/' . self::MARKER . '.json' ), 'The product of the preview is deleted.' );
		self::assertNotNull( $this->first_call( 'POST', self::API . '/uploads/6b04a1527e91123b90c950e1/archive.json' ), 'Its print file is archived.' );
		self::assertSame( 'none', $mockups->preview( $draft )['status'] );
	}

	/**
	 * A T-shirt imported with photos and a design on its front in both colours, sent in.
	 *
	 * @param string        $title  The design's title.
	 * @param bool          $send   Whether it is sent in; else the draft version is returned.
	 * @param array<string> $colors The colours chosen.
	 * @return int The pending version (or the draft's).
	 */
	private function printify_submitted( string $title = 'Stream tee', bool $send = true, array $colors = array( 'ash', 'black' ) ): int {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		// Small print areas (30 × 40 mm) keep the print files small; the markers have their shape.
		$this->answers[ self::API . '/catalog/blueprints/77/print_providers/26/variants.json' ] = self::answer(
			array(
				'id'       => 26,
				'variants' => array_map(
					static fn( array $row ): array => array(
						'id'           => $row[0],
						'title'        => $row[1] . ' / ' . $row[2],
						'options'      => array(
							'color' => $row[1],
							'size'  => $row[2],
						),
						'placeholders' => array(
							array(
								'position' => 'front',
								'width'    => 354,
								'height'   => 472,
							),
							array(
								'position' => 'back',
								'width'    => 354,
								'height'   => 472,
							),
						),
					),
					array( array( 32870, 'Ash', 'S' ), array( 32871, 'Ash', 'M' ), array( 32880, 'Black', 'S' ) )
				),
			)
		);
		$this->answers[ self::photo( self::MARKER, 32870, 101, 'front' ) ]                      = self::shirt( array( 200, 200, 200 ), array( array( 50, 50, 60, 80, array( 250, 5, 250 ) ) ) );
		$this->answers[ self::photo( self::MARKER, 32870, 102, 'back' ) ]                       = self::shirt( array( 200, 200, 200 ), array( array( 60, 50, 60, 80, array( 5, 250, 250 ) ) ) );
		$this->answers[ self::API . '/uploads/6b04a1527e91123b90c950e1/archive.json' ]          = self::answer( array() );

		if ( 0 === $this->printify_base ) {
			$this->printify_base = $this->import( sizes: array( 'S', 'M' ), shop: true );
			$this->base_service()->set_active( $this->printify_base, true );
		}

		$base = $this->printify_base;

		$view        = $this->bases->find( $base )?->views[0] ?? self::fail( 'No front.' );
		$user        = $this->create_user( 'printify-creator-' . sanitize_key( $title ) );
		$creator     = $this->service( CreatorService::class )->create( 'Nova ' . $title, CreatorStatus::Active, $user );
		$drafts      = new DesignerDrafts( $this->products, $this->bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $this->files );
		$submissions = new DesignerSubmissions( $this->products, $this->bases, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2 );
		$product     = $drafts->create( $creator, $base );

		$drafts->save(
			$creator,
			$product,
			array(
				'title'        => $title,
				'description'  => '',
				'colors'       => $colors,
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
								'x'           => $view->area['x'] + 5,
								'y'           => $view->area['y'] + 5,
								'width'       => 20,
								'height'      => 20,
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
				),
			),
			new DesignValidator( static fn(): bool => false, array() )
		);

		[ $print_w, $print_h ] = $view->print_pixels();
		[ $mock_w, $mock_h ]   = $view->mockup_size();

		$submissions->attach( $creator, $product, 'print:front', AlertImagesTest::upload( AlertImagesTest::png( $print_w, $print_h ), 'print.png' ) );

		foreach ( $colors as $color ) {
			$submissions->attach( $creator, $product, 'mockup:front:' . $color, AlertImagesTest::upload( AlertImagesTest::png( $mock_w, $mock_h ), 'mockup.png' ) );
		}

		if ( ! $send ) {
			return (int) ( $this->products->draft( $product )['id'] ?? 0 );
		}

		$submissions->submit( $creator, $product );

		return (int) ( $this->products->pending( $product )['id'] ?? 0 );
	}

	/**
	 * The mockup service.
	 */
	private function printify_mockups(): PrintifyMockups {
		return new PrintifyMockups( $this->wpdb, $this->products, $this->bases, $this->api, $this->account, new PrintifyCatalog( $this->api, null, null, 3.0, $this->account ), new ProviderTaskRepository( $this->wpdb ), $this->files, $this->queue, $this->service( Logger::class ) );
	}

	/**
	 * Runs the queued mockup jobs.
	 *
	 * @param PrintifyMockups $mockups The service.
	 */
	private function drain_mockups( PrintifyMockups $mockups ): void {
		$this->queue->drain(
			static function ( string $hook, array $args ) use ( $mockups ): void {
				if ( PrintifyMockups::HOOK === $hook ) {
					$mockups->run( $args[0] ?? 0 );
				}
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
	private function first_call( string $method, string $url ): ?array {
		foreach ( $this->calls as $call ) {
			if ( $method === $call[0] && $url === $call[1] ) {
				return $call;
			}
		}

		return null;
	}

	public function test_a_marker_cut_a_little_at_its_edge_keeps_the_side_on_its_photo(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		// A collar hides a tenth of the front's marker.
		$this->answers[ self::photo( self::MARKER, 32870, 101, 'front' ) ] = self::shirt( array( 200, 200, 200 ), array( array( 50, 60, 77, 70, array( 250, 5, 250 ) ) ) );

		$base = $this->bases->find( $this->import( shop: true ) );

		self::assertNotNull( $base );
		self::assertSame( array( 'background', 'background:black' ), array_keys( $base->views[0]->layers ), 'Still the photos, not a sheet.' );
	}

	public function test_a_failed_import_deletes_its_temporary_products_too(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );
		// No marker shows anywhere.
		$this->answers[ self::photo( self::MARKER, 32870, 101, 'front' ) ] = $this->answers[ self::photo( self::BLANK, 32870, 101, 'front' ) ];
		$this->answers[ self::photo( self::MARKER, 32870, 102, 'back' ) ]  = $this->answers[ self::photo( self::BLANK, 32870, 102, 'back' ) ];

		$id = $this->import( shop: true );

		self::assertSame( 'failed', $this->bases->import( $id )['state'] ?? null );
		self::assertCount( 3, array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call[0] ), 'Nothing stays in the shop.' );
	}

	public function test_a_product_printify_would_not_delete_is_deleted_by_the_next_clean_up(): void {
		$this->printify_shop();
		$this->account->set_shop( self::SHOP );

		$catalog = new PrintifyCatalog( $this->api, null, null, 3.0, $this->account );
		$marker  = self::API . '/shops/' . self::SHOP . '/products/' . self::MARKER . '.json';
		$working = $this->answers[ $marker ];

		$this->answers[ $marker ] = self::answer( array( 'message' => 'Busy' ), 503 );

		self::assertSame( array( self::SHOP . ':' . self::MARKER ), $catalog->forget( array( 'renders' => array( 'marker' => array( 'key' => self::SHOP . ':' . self::MARKER ) ) ) ) );
		self::assertSame( array( self::SHOP . ':' . self::MARKER ), get_option( PrintifyCatalog::LEFTOVERS ) );

		$this->answers[ $marker ] = $working;
		$this->calls              = array();

		self::assertSame( array(), $catalog->forget( array( 'renders' => array( 'blank' => array( 'key' => self::SHOP . ':' . self::BLANK ) ) ) ) );
		self::assertSame( array( 'DELETE ' . $marker, 'DELETE ' . self::API . '/shops/' . self::SHOP . '/products/' . self::BLANK . '.json' ), array_map( static fn( array $call ): string => $call[0] . ' ' . $call[1], $this->calls ), 'The leftover first, then this import\'s.' );
		self::assertFalse( get_option( PrintifyCatalog::LEFTOVERS ) );
	}

	public function test_without_a_shop_or_with_sizes_of_other_shapes_an_import_gives_white_sheets(): void {
		$catalog = new PrintifyCatalog( $this->api, null, null, 3.0, $this->account );

		self::assertTrue( $catalog->choice( '77-26' )['printed'], 'No shop.' );

		$this->account->set_shop( self::SHOP );

		self::assertFalse( $catalog->choice( '77-26' )['printed'], 'A shop: photos.' );
		self::assertSame( array(), $catalog->render_kinds( array( 'printed' => true ) ) );
		self::assertSame( array( 'marker' ), $catalog->render_kinds( array() ) );
	}

	/**
	 * Printify's answers to the temporary products, cut from the real ones of
	 * 2026-11-23: an upload's id, the products, their photos by camera (101
	 * front, 102 back, 103 a size chart) and the deletes.
	 */
	private function printify_shop(): void {
		$products = self::API . '/shops/' . self::SHOP . '/products';
		$images   = static fn( string $product, array $variants ): array => self::answer(
			array(
				'id'     => $product,
				'title'  => 'Merch Dashboard import (temporary)',
				'images' => array_merge(
					...array_map(
						static fn( int $variant ): array => array(
							array(
								'src'         => self::photo( $product, $variant, 101, 'front' ),
								'variant_ids' => array( $variant ),
								'position'    => 'front',
							),
							array(
								'src'         => self::photo( $product, $variant, 102, 'back' ),
								'variant_ids' => array( $variant ),
								'position'    => 'back',
							),
							array(
								'src'         => self::photo( $product, $variant, 103, 'size-chart' ),
								'variant_ids' => array( $variant ),
								'position'    => 'other',
							),
							array(
								'src'         => self::photo( $product, $variant, 104, 'context-1' ),
								'variant_ids' => array( $variant ),
								'position'    => 'other',
							),
						),
						$variants
					)
				),
			)
		);

		// The striped sheet gets its own upload id, so its product is told apart.
		$this->answers[ self::API . '/uploads/images.json' ] = static fn( string $method, array $args ): array => self::answer( array( 'id' => str_starts_with( (string) ( json_decode( (string) ( $args['body'] ?? '' ), true )['file_name'] ?? '' ), 'merch-stripes' ) ? self::STRIPES_UPLOAD : '6b04a1527e91123b90c950e1' ) );
		$this->answers[ $products . '.json' ]                = static function ( string $method, array $args ): array {
			$body = (array) json_decode( (string) ( $args['body'] ?? '' ), true );

			if ( self::STRIPES_UPLOAD === ( $body['print_areas'][0]['placeholders'][0]['images'][0]['id'] ?? null ) ) {
				return self::answer( array( 'id' => self::STRIPES ) );
			}

			return self::answer(
				array(
					'id'     => 2 === count( (array) ( $body['variants'] ?? array() ) ) ? self::BLANK : self::MARKER,
					'images' => array(),
				)
			);
		};

		foreach ( array(
			self::MARKER  => array( 32870 ),
			self::BLANK   => array( 32870, 32880 ),
			self::STRIPES => array( 32870 ),
		) as $product => $variants ) {
			$this->answers[ $products . '/' . $product . '.json' ] = static fn( string $method ): array => 'DELETE' === $method ? array(
				'response' => array( 'code' => 200 ),
				'headers'  => array(),
				'body'     => '',
			) : $images( $product, $variants );
		}

		$ash   = array( 200, 200, 200 );
		$black = array( 30, 30, 30 );

		$this->answers[ self::photo( self::MARKER, 32870, 101, 'front' ) ] = self::shirt( $ash, array( array( 50, 60, 85, 70, array( 250, 5, 250 ) ) ) );
		$this->answers[ self::photo( self::MARKER, 32870, 102, 'back' ) ]  = self::shirt( $ash, array( array( 60, 50, 62, 70, array( 5, 250, 250 ) ) ) );
		$this->answers[ self::photo( self::BLANK, 32870, 101, 'front' ) ]  = self::shirt( $ash );
		$this->answers[ self::photo( self::BLANK, 32870, 102, 'back' ) ]   = self::shirt( $ash );
		$this->answers[ self::photo( self::BLANK, 32880, 101, 'front' ) ]  = self::shirt( $black );
		$this->answers[ self::photo( self::BLANK, 32880, 102, 'back' ) ]   = self::shirt( $black );

		// A photo of the product in a room: no side's marker shows on it.
		foreach ( array( array( self::MARKER, 32870, $ash ), array( self::BLANK, 32870, $ash ), array( self::BLANK, 32880, $black ), array( self::STRIPES, 32870, $ash ) ) as [ $product, $variant, $color ] ) {
			$this->answers[ self::photo( $product, $variant, 104, 'context-1' ) ] = self::shirt( $color );
		}

		// The striped sheet (ImageProbe::stripes(), 30° apart): the front shows stripes 4–7, the middle of the
		// sheet; the back stripes 10, 11, 0 and 1, across its ends.
		$band = static fn( array $stripes ): array => array_map( static fn( int $i, int $stripe ): array => array( 60 + 20 * $i, 60, 20, 70, self::hue( $stripe ) ), array_keys( $stripes ), $stripes );

		$this->answers[ self::photo( self::STRIPES, 32870, 101, 'front' ) ] = self::shirt( $ash, $band( array( 4, 5, 6, 7 ) ) );
		$this->answers[ self::photo( self::STRIPES, 32870, 102, 'back' ) ]  = self::shirt( $ash, $band( array( 10, 11, 0, 1 ) ) );
	}

	/**
	 * A stripe's colour on the striped sheet (ImageProbe::stripes()).
	 *
	 * @param int $stripe Stripe, 0–11.
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function hue( int $stripe ): array {
		return array(
			array( 255, 0, 0 ),
			array( 255, 128, 0 ),
			array( 255, 255, 0 ),
			array( 128, 255, 0 ),
			array( 0, 255, 0 ),
			array( 0, 255, 128 ),
			array( 0, 255, 255 ),
			array( 0, 128, 255 ),
			array( 0, 0, 255 ),
			array( 128, 0, 255 ),
			array( 255, 0, 255 ),
			array( 255, 0, 128 ),
		)[ $stripe ];
	}

	/**
	 * A photo of a shirt on a light ground, with marker rectangles.
	 *
	 * @param array{0: int, 1: int, 2: int}                                                 $color  The shirt.
	 * @param list<array{0: int, 1: int, 2: int, 3: int, 4: array{0: int, 1: int, 2: int}}> $marker Rectangles: x, y, width, height and colour.
	 * @return array<string, mixed>
	 */
	private static function shirt( array $color, array $marker = array() ): array {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
			'body'     => Photo::png( 200, 200, array( 240, 240, 240 ), array_merge( array( array( 30, 30, 140, 150, $color ) ), $marker ) ),
		);
	}

	/**
	 * A mockup's URL as Printify gives it. As on the Sky Water Bottle of
	 * 2026-11-23, a camera has another id per colour and per product: only its
	 * name is the same.
	 *
	 * @param string $product Product.
	 * @param int    $variant Variant.
	 * @param int    $camera  Camera.
	 * @param string $label   Camera label.
	 */
	private static function photo( string $product, int $variant, int $camera, string $label ): string {
		$id = $camera * 100 + $variant % 100 + ( self::BLANK === $product ? 7 : 0 );

		return 'https://images-api.printify.com/mockup/' . $product . '/' . $variant . '/' . $id . '/a.jpg?camera_label=' . $label;
	}

	/**
	 * The base product service as the import uses it.
	 */
	private function base_service(): BaseProductService {
		return new BaseProductService( $this->bases, new DesignerAssetRepository( $this->wpdb ), $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
	}

	/**
	 * Imports a product, by default the hoodie with its front and back, running the job at once.
	 *
	 * @param string        $ref    Product and producer.
	 * @param array<string> $sizes  Sizes.
	 * @param array<string> $sides  Placements.
	 * @param string        $units  'in' for inches.
	 * @param array<string> $colors Colours.
	 * @param bool          $shop   With the account, so a chosen shop gives photos.
	 * @return int The base product.
	 */
	private function import( string $ref = '77-26', array $sizes = array( 'S', 'M', 'L' ), array $sides = array( 'front', 'back' ), string $units = '', array $colors = array( 'Ash', 'Black' ), bool $shop = false ): int {
		$catalog = new CatalogImport( $this->wpdb, $this->bases, $this->base_service(), $this->files, $this->queue, $this->service( Logger::class ), 2, 'https://shop.example/assets/', null, null, null, new PrintifyCatalog( $this->api, null, null, 3.0, $shop ? $this->account : null ) );
		$id      = $catalog->create(
			PrintifyCatalog::SOURCE,
			$ref,
			array(
				'colors'     => $colors,
				'sizes'      => $sizes,
				'sides'      => $sides,
				'base_price' => '200',
				'units'      => $units,
			)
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
	 * Printify's answers, cut from the real ones of 2026-11-01.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function printify_answers(): array {
		$place   = static fn( string $position, string $method, int $width, int $height ): array => array(
			'position'          => $position,
			'decoration_method' => $method,
			'width'             => $width,
			'height'            => $height,
		);
		$variant = static fn( int $id, string $color, string $size, int $width, int $height, int $back_width, int $back_height ): array => array(
			'id'                 => $id,
			'title'              => $color . ' / ' . $size,
			'options'            => array(
				'color' => $color,
				'size'  => $size,
			),
			'placeholders'       => array( $place( 'front', 'dtg', $width, $height ), $place( 'back', 'dtg', $back_width, $back_height ), $place( 'neck', 'dtf', 750, 750 ) ),
			'decoration_methods' => array( 'dtg' ),
		);

		return array(
			self::API . '/catalog/blueprints.json'         => self::answer(
				array(
					array(
						'id'          => 5,
						'title'       => 'Unisex Cotton Crew Tee',
						'brand'       => 'Next Level',
						'description' => '<p>Long.</p>',
						'images'      => array( 'https://images.printify.com/tee' ),
					),
					array(
						'id'     => 77,
						'title'  => 'Unisex Heavy Blend™ Hooded Sweatshirt',
						'brand'  => 'Gildan',
						'images' => array( 'https://images.printify.com/66c32f6ebb0d2981ff0aa7f3', 'https://images.printify.com/second' ),
					),
					array(
						'id'     => 443,
						'title'  => 'Posters (EU)',
						'brand'  => 'Generic brand',
						'images' => array( 'https://elsewhere.example/poster.png' ),
					),
				)
			),
			self::API . '/catalog/blueprints/77.json'      => self::answer(
				array(
					'id'          => 77,
					'title'       => 'Unisex Heavy Blend™ Hooded Sweatshirt',
					'description' => '<p>A soft hoodie.</p>',
					'brand'       => 'Gildan',
					'images'      => array( 'https://images.printify.com/1.jpg' ),
				)
			),
			self::API . '/catalog/blueprints/77/print_providers.json' => self::answer(
				array(
					array(
						'id'    => 29,
						'title' => 'Monster Digital',
					),
					array(
						'id'    => 26,
						'title' => 'Textildruck Europa',
					),
				)
			),
			self::API . '/catalog/print_providers.json'    => self::answer(
				array(
					array(
						'id'       => 26,
						'title'    => 'Textildruck Europa',
						'location' => array(
							'city'    => 'Halle (Saale)',
							'country' => 'DE',
						),
					),
					array(
						'id'       => 29,
						'title'    => 'Monster Digital',
						'location' => array(
							'city'    => 'Las Vegas',
							'country' => 'US',
						),
					),
				)
			),
			self::API . '/catalog/print_providers/26.json' => self::answer(
				array(
					'id'         => 26,
					'blueprints' => array( array( 'id' => 77 ) ),
				)
			),
			self::API . '/catalog/print_providers/29.json' => self::answer(
				array(
					'id'         => 29,
					'blueprints' => array( array( 'id' => 5 ), array( 'id' => 77 ) ),
				)
			),
			'https://images.printify.com/66c32f6ebb0d2981ff0aa7f3' => array(
				'response' => array( 'code' => 200 ),
				'headers'  => array(),
				'body'     => AlertImagesTest::png( 600, 300 ),
			),
			self::API . '/catalog/blueprints/77/print_providers/26/variants.json' => self::answer(
				array(
					'id'       => 26,
					'variants' => array(
						$variant( 32870, 'Ash', 'S', 3531, 2908, 3319, 3761 ),
						$variant( 32871, 'Ash', 'M', 3921, 3239, 3909, 4431 ),
						$variant( 32872, 'Ash', 'L', 4016, 3307, 4500, 5100 ),
						$variant( 32880, 'Black', 'S', 3531, 2908, 3319, 3761 ),
					),
				)
			),
		);
	}

	/**
	 * A WordPress response.
	 *
	 * @param array<mixed>          $body    JSON body.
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
