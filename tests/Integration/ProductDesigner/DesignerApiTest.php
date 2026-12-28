<?php
/**
 * The creator's designer API on a real database (steps 30.8 and 30.9).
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
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Alerts\Fonts\AlertFonts;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\Dashboard\DashboardSections;
use MerchBoard\Modules\ProductDesigner\Admin\BaseProductsPage;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerVersionFiles;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerDashboardSection;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerReview;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerShop;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoardModulesProductDesignerFilesClipartDefinition;
use MerchBoard\Modules\ProductDesigner\Files\ClipartDefinition;
use MerchBoard\Modules\ProductDesigner\Files\ClipartLibrary;
use MerchBoard\Modules\ProductDesigner\Files\CreatorUploads;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use MerchBoard\Tests\Integration\Support\ProductPosts;
use MerchBoard\Tests\Integration\Support\RecordingDesignerWriter;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use MerchBoard\Tests\Unit\Support\RecordingLogger;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `/me/designer` through the REST server: only while the designer is on,
 * only the current creator's products and files, and only a design that
 * passes the whitelist (approved fonts, own uploads and cliparts, the base
 * product's sides) is stored. The price follows the base price and profit.
 * A draft is submitted with the files its browser rendered (exact sizes, the
 * used sides and chosen colours), waits once and can be withdrawn.
 */
final class DesignerApiTest extends IntegrationTestCase {

	/**
	 * The REST routes' registration.
	 *
	 * @var (callable(): void)|null
	 */
	private $register = null;

	private int $base;

	private int $clipart;

	private int $user;

	private int $other;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true ) ) );
		update_option(
			AlertFonts::APPROVED_OPTION,
			array(
				array(
					'family'   => 'Roboto',
					'category' => 'sans-serif',
					'weights'  => array( 400, 700 ),
				),
			)
		);

		$files    = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test upload move.
		$assets   = new DesignerAssetRepository( $this->wpdb );
		$bases    = new BaseProductRepository( $this->wpdb );
		$service  = new BaseProductService( $bases, $assets, $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
		$products = new DesignerProductRepository( $this->wpdb );

		$this->base = $service->save(
			null,
			array(
				'name'        => 'Organic tee',
				'description' => '',
				'base_price'  => '149,95',
				'category_id' => '0',
				'colors'      => "Black #111111\nSand #d8c8a8",
				'sizes'       => 'S, M, L',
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
		$service->save( null, array( 'name' => 'Draft mug', 'description' => '', 'base_price' => '99', 'category_id' => '0', 'colors' => '', 'sizes' => '' ), array() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->clipart = ( new ClipartLibrary( $assets, $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ) ) )->add( 'Star', AlertImagesTest::upload( AlertImagesTest::png( 32, 32 ), 'star.png' ) );

		$this->user  = $this->create_user( 'designer-a' );
		$this->other = $this->create_user( 'designer-b' );
		$this->service( CreatorService::class )->create( 'Designer A', CreatorStatus::Active, $this->user );
		$this->service( CreatorService::class )->create( 'Designer B', CreatorStatus::Active, $this->other );

		$drafts         = new DesignerDrafts( $products, $bases, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, $files );
		$guard          = new DesignerProductGuard( $this->wpdb, $this->service( ProtectedProductMeta::class ), new RecordingLogger() );
		$controller     = new MeDesignerController(
			$this->service( CreatorContext::class ),
			$bases,
			$products,
			$drafts,
			new DesignerSubmissions( $products, $bases, $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, null, $assets ),
			$assets,
			$files,
			new CreatorUploads( $assets, $files ),
			new AlertFonts( $this->service( AuditTrail::class ), $this->service( Transaction::class ) ),
			$this->service( Logger::class ),
			new DesignerShop( $products, $drafts, $guard, new RecordingDesignerWriter( $guard, new ProductPosts( $this->wpdb ) ), $this->service( AuditTrail::class ), $this->service( Transaction::class ), $files, $bases )
		);
		$this->register = static function () use ( $controller ): void {
			$controller->register_routes();
		};
		add_action( 'rest_api_init', $this->register );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server per test.
		rest_get_server();
	}

	protected function tearDown(): void {
		if ( null !== $this->register ) {
			remove_action( 'rest_api_init', $this->register );
		}

		// The designer's routes, its approved font and its switch must not stay for later tests.
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		delete_option( AlertFonts::APPROVED_OPTION );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false ) ) );
		DesignerFiles::remove_all();
		parent::tearDown();
	}

	public function test_the_designer_exists_only_while_it_is_switched_on(): void {
		wp_set_current_user( $this->user );
		$sections = ( new DesignerDashboardSection() )->add_section( array( array( 'id' => 'products' ), array( 'id' => 'orders' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertIsArray( $sections );
		self::assertSame( array( 'products', 'designer', 'orders' ), array_column( $sections, 'id' ) );
		self::assertSame( 200, $this->call( 'GET', '/merchboard/v1/me/designer' )->get_status() );

		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false ) ) );
		self::assertSame( array( 'products', 'orders' ), array_column( (array) DesignerDashboardSection::add_section( array( array( 'id' => 'products' ), array( 'id' => 'orders' ) ) ), 'id' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$off = $this->call( 'GET', '/merchboard/v1/me/designer' );
		self::assertSame( array( 404, 'merchboard_designer_disabled' ), array( $off->get_status(), $off->get_data()['code'] ?? null ) );
		self::assertNotEmpty( DashboardSections::FILTER );
	}

	public function test_a_creator_designs_on_an_active_base_product_with_own_uploads_cliparts_and_approved_fonts(): void {
		wp_set_current_user( $this->user );
		$overview = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) );

		self::assertSame( array( 'Organic tee' ), array_column( $overview['bases'], 'name' ), 'Only active base products.' );
		self::assertSame( array( 'front' ), array_column( $overview['bases'][0]['views'], 'key' ) );
		self::assertSame( array( 118, 157 ), array( $overview['bases'][0]['views'][0]['print_width'], $overview['bases'][0]['views'][0]['print_height'] ), '30 × 40 mm at 100 dpi.' );
		self::assertSame( array( 'Star' ), array_column( $overview['cliparts'], 'name' ) );
		self::assertSame( array( 'Roboto' ), array_column( $overview['fonts'], 'family' ) );

		$upload = $this->upload( AlertImagesTest::png( 50, 40 ) );
		self::assertSame( 201, $upload->get_status() );
		$own = (int) $upload->get_data()['id'];

		$created = $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) );
		self::assertSame( 201, $created->get_status() );
		$product = (int) $created->get_data()['id'];
		self::assertSame( array( 'Designer A Organic tee', array( 'black' ), array( 'S', 'M', 'L' ), '149.9500' ), array( $created->get_data()['draft']['title'], $created->get_data()['draft']['colors'], $created->get_data()['draft']['sizes'], $created->get_data()['draft']['price'] ) );

		$saved = $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $this->draft( array( self::text(), self::image( $own ), self::image( $this->clipart ), self::rect() ) ) );
		self::assertSame( 200, $saved->get_status(), (string) wp_json_encode( $saved->get_data() ) );
		$draft = $saved->get_data()['draft'];
		self::assertSame( array( 'Designer A Organic tee - Stream tee', array( 'sand', 'black' ), array( 'M', 'L' ), 'percent', '20.0000', '179.9400' ), array( $draft['title'], $draft['colors'], $draft['sizes'], $draft['profit_kind'], $draft['profit_value'], $draft['price'] ) );
		self::assertSame( array( 'text', 'image', 'image', 'rect' ), array_column( $draft['design']['sides']['front'], 'type' ) );
		self::assertArrayNotHasKey( 'evil', $draft['design']['sides']['front'][0], 'Unknown keys are dropped.' );
		self::assertSame( '#ff0000', $draft['design']['sides']['front'][0]['fill'] );

		self::assertSame( 200, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $own )->get_status() );
		self::assertSame( 'image/png', $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $this->clipart )->get_headers()['Content-Type'] );

		$listed = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) );
		self::assertSame( array( array( $product, 'Designer A Organic tee - Stream tee', 'draft' ) ), array_map( static fn( array $row ): array => array( $row['id'], $row['title'], $row['status'] ), $listed['products'] ) );
	}

	public function test_only_a_valid_design_with_the_creator_s_own_files_is_stored(): void {
		wp_set_current_user( $this->other );
		$foreign = (int) $this->upload( AlertImagesTest::png( 10, 10 ) )->get_data()['id'];
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$layer   = (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s', $this->table( Tables::DESIGNER_ASSETS ), 'layer' ) );

		$refusals = array(
			'design_invalid' => array(
				$this->draft( array( array_merge( self::text(), array( 'font' => 'Comic Sans MS' ) ) ) ),
				$this->draft( array( self::image( $foreign ) ) ),
				$this->draft( array( self::image( $layer ) ) ),
				$this->draft( array_fill( 0, 101, self::rect() ) ),
				array_merge( $this->draft( array() ), array( 'design' => array( 'version' => 1, 'sides' => array( 'back' => array() ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				$this->draft(
					array(
					array_merge(
						self::rect(),
						array(
						'fill'   => 'red',
						'stroke' => null,
						)
					),
					)
				),
				$this->draft( array( array_merge( self::text(), array( 'size' => 99999 ) ) ) ),
			),
			'design_title'   => array( array_merge( $this->draft( array() ), array( 'title' => str_repeat( 'x', 120 ) ) ) ),
			'design_profit'  => array( array_merge( $this->draft( array() ), array( 'profit_value' => '-1' ) ), array_merge( $this->draft( array() ), array( 'profit_kind' => 'share' ) ) ),
			'design_options' => array( array_merge( $this->draft( array() ), array( 'colors' => array( 'green' ) ) ) ),
		);

		foreach ( $refusals as $reason => $bodies ) {
			foreach ( $bodies as $body ) {
				$response = $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $body );
				self::assertSame( array( 400, $reason ), array( $response->get_status(), $response->get_data()['data']['reason'] ?? null ) );
			}
		}

		self::assertSame( array(), $this->call( 'GET', '/merchboard/v1/me/designer/products/' . $product )->get_data()['draft']['design']['sides'], 'Nothing refused was stored.' );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $foreign )->get_status(), 'Another creator\'s upload.' );
		self::assertSame( 200, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $layer )->get_status(), 'Template layers are visible.' );
	}

	public function test_another_creator_never_sees_or_changes_a_product_and_a_draft_can_be_deleted(): void {
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$own     = (int) $this->upload( AlertImagesTest::png( 10, 10 ) )->get_data()['id'];

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/products/' . $product )->get_status() );
		self::assertSame( 404, $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $this->draft( array() ) )->get_status() );
		self::assertSame( 404, $this->call( 'DELETE', '/merchboard/v1/me/designer/products/' . $product )->get_status() );
		self::assertSame( 404, $this->call( 'DELETE', '/merchboard/v1/me/designer/uploads/' . $own )->get_status() );
		self::assertSame( 404, $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => 99999 ) )->get_status() );

		wp_set_current_user( $this->user );
		self::assertSame( array(), $this->data( $this->call( 'DELETE', '/merchboard/v1/me/designer/uploads/' . $own ) )['uploads'] );
		$deleted = $this->data( $this->call( 'DELETE', '/merchboard/v1/me/designer/products/' . $product ) );

		self::assertSame( array(), $deleted['products'] );
		self::assertSame( array( $product ), array_column( $deleted['deleted'], 'id' ), 'It moves to the deleted designs.' );
		self::assertNull( $deleted['deleted'][0]['preview'], 'Never sent: there is no picture.' );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/deleted/' . $product . '/preview' )->get_status() );

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'DELETE', '/merchboard/v1/me/designer/deleted/' . $product )->get_status() );
		wp_set_current_user( $this->user );

		self::assertSame( array(), $this->data( $this->call( 'DELETE', '/merchboard/v1/me/designer/deleted/' . $product ) )['deleted'] );
		self::assertSame( 0, $this->count_rows( Tables::DESIGNER_PRODUCTS ) );
		self::assertSame( 0, $this->count_rows( Tables::DESIGNER_VERSIONS ) );

		$audit = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT action FROM %i WHERE action LIKE %s ORDER BY id', $this->table( Tables::AUDIT_LOG ), 'designer_product_%' ) );
		self::assertSame( array( 'designer_product_created', 'designer_product_removed', 'designer_product_deleted' ), $audit );

		wp_set_current_user( $this->create_user( 'not-a-creator' ) );
		self::assertSame( 403, $this->call( 'GET', '/merchboard/v1/me/designer' )->get_status() );
	}

	public function test_a_base_product_takes_new_designs_only_from_the_creators_it_is_open_to(): void {
		$bases   = new BaseProductRepository( $this->wpdb );
		$service = new BaseProductService( $bases, new DesignerAssetRepository( $this->wpdb ), new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ), $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test upload move.
		$open    = static fn( array $overview ): array => array_map( static fn( array $base ): array => array( $base['name'], $base['open'] ), $overview['bases'] );
		$third   = $this->create_user( 'designer-c' );
		$chosen  = $this->service( CreatorService::class )->create( 'Designer C', CreatorStatus::Active, $third )->id;

		self::assertSame( array( 'mode' => BaseProductRepository::ACCESS_ALL, 'creators' => array() ), $bases->access( $this->base ), 'Open to all, as every base product was before.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// Designer B starts a draft while every creator may.
		wp_set_current_user( $this->other );
		$theirs = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];

		wp_set_current_user( 1 );
		$service->set_access( $this->base, BaseProductRepository::ACCESS_CHOSEN, array( $chosen, $chosen, 0 ) );
		self::assertSame( array( 'mode' => BaseProductRepository::ACCESS_CHOSEN, 'creators' => array( $chosen ) ), $bases->access( $this->base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( array( 'mode' => BaseProductRepository::ACCESS_CHOSEN, 'chosen' => 1 ), $bases->accesses()[ $this->base ] ?? null ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// The chosen creator designs on it.
		wp_set_current_user( $third );
		self::assertSame( array( array( 'Organic tee', true ) ), $open( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) ) ) );
		self::assertSame( 201, $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_status() );

		// Designer B is not chosen: only the draft they have, never a new design.
		wp_set_current_user( $this->other );
		self::assertSame( array( array( 'Organic tee', false ) ), $open( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) ) ), 'Kept for the draft they have.' );
		self::assertSame( array( 404, 'base_unknown' ), $this->refusal( $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) ) ) );
		self::assertSame( 404, $this->call( 'POST', '/merchboard/v1/me/designer/products/' . $theirs . '/copy' )->get_status(), 'A copy is a new design.' );
		self::assertSame( 200, $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $theirs, $this->draft( array( self::rect() ) ) )->get_status(), 'Their draft can still be finished.' );

		// Designer A has nothing on it: it is gone from their catalog.
		wp_set_current_user( $this->user );
		self::assertSame( array(), $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'] );
		self::assertSame( 404, $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_status() );

		// Hidden from everyone, the chosen creators are kept for later.
		wp_set_current_user( 1 );
		$service->set_access( $this->base, BaseProductRepository::ACCESS_NONE, array( $chosen ) );
		wp_set_current_user( $third );
		self::assertSame( array( array( 'Organic tee', false ) ), $open( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) ) ), 'Their own draft keeps it in the list.' );
		self::assertSame( 404, $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_status() );
		self::assertSame( array( 'mode' => BaseProductRepository::ACCESS_NONE, 'creators' => array( $chosen ) ), $bases->access( $this->base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// Open to all again at once.
		wp_set_current_user( 1 );
		$service->set_access( $this->base, BaseProductRepository::ACCESS_ALL, array() );
		wp_set_current_user( $this->user );
		self::assertSame( array( array( 'Organic tee', true ) ), $open( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) ) ) );
		self::assertSame( 201, $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_status() );

		// The administrator's form and list.
		wp_set_current_user( 1 );
		$service->set_access( $this->base, BaseProductRepository::ACCESS_NONE, array( $chosen ) );
		$page         = new BaseProductsPage( $bases, new DesignerAssetRepository( $this->wpdb ), 2, 'DKK', creators: $this->service( CreatorRepository::class ) );
		$_GET['base'] = (string) $this->base;

		try {
			ob_start();
			$page->render();
			$form = (string) ob_get_clean();
		} finally {
			unset( $_GET['base'] );
		}

		ob_start();
		$page->render();
		$list = (string) ob_get_clean();

		self::assertStringContainsString( 'name="creator_access" value="none" checked=\'checked\'', $form );
		self::assertStringContainsString( 'name="access_creators[]" value="' . $chosen . '" checked=\'checked\'', $form, 'The chosen creator stays ticked.' );
		self::assertStringContainsString( 'Designer A', $form );
		self::assertStringContainsString( 'hidden from creators', $list );

		try {
			$service->set_access( $this->base, 'some', array() );
			self::fail( 'An unknown mode.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::BASE_ACCESS, $e->reason() );
		}
	}

	public function test_a_draft_keeps_the_colour_designs_of_its_chosen_colours(): void {
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$body    = $this->draft( array( self::rect() ) );

		$body['colors']            = array( 'black', 'sand' );
		$body['design']['designs'] = array(
			array(
				'id'     => 'd1',
				'colors' => array( 'sand', 'green' ),
				'sides'  => array( 'front' => array( self::text() ) ),
			),
		);

		$saved = $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $body );
		self::assertSame( 200, $saved->get_status(), (string) wp_json_encode( $saved->get_data() ) );
		$design = $saved->get_data()['draft']['design'];
		self::assertSame( array( array( 'd1', array( 'sand' ) ) ), array_map( static fn( array $item ): array => array( $item['id'], $item['colors'] ), $design['designs'] ), 'Green is no colour of the product.' );
		self::assertSame( array( 'text' ), array_column( $design['designs'][0]['sides']['front'], 'type' ) );

		$body['colors'] = array( 'black' );
		$design         = $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $body )->get_data()['draft']['design'];
		self::assertArrayNotHasKey( 'designs', $design, 'Sand is no longer chosen: its design goes.' );

		$body['design']['designs'][] = $body['design']['designs'][0];
		self::assertSame( array( 400, 'design_invalid' ), $this->refusal( $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $body ) ), 'Two designs with one id.' );
	}

	public function test_a_colour_design_is_submitted_with_print_files_of_its_own(): void {
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;
		$body    = $this->draft( array( self::rect() ) );

		$body['colors']            = array( 'black', 'sand' );
		$body['design']['designs'] = array(
			array(
				'id'     => 'd1',
				'colors' => array( 'sand' ),
				'sides'  => array( 'front' => array() ),
			),
		);
		self::assertSame( 200, $this->call( 'PUT', $route, $body )->get_status() );
		self::assertSame( array( 400, 'design_empty' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'Sand\'s own design shows nothing.' );

		$body['design']['designs'][0]['sides']['front'] = array( self::text() );
		self::assertSame( 200, $this->call( 'PUT', $route, $body )->get_status() );

		foreach ( array( 'print:front:d2', 'print:back:d1' ) as $slot ) {
			self::assertSame( array( 400, 'submission_file' ), $this->refusal( $this->attach( $product, $slot, AlertImagesTest::png( 118, 157 ) ) ), $slot );
		}

		self::assertSame( 200, $this->attach( $product, 'print:front', AlertImagesTest::png( 118, 157 ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:black', AlertImagesTest::png( 400, 400 ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:sand', AlertImagesTest::png( 400, 400 ) )->get_status() );
		self::assertSame( array( 400, 'submission_files' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'Sand\'s design needs its own print file.' );
		self::assertSame( 200, $this->attach( $product, 'print:front:d1', AlertImagesTest::png( 118, 157 ) )->get_status() );

		$submitted = $this->data( $this->call( 'POST', $route . '/submit' ) );
		self::assertSame( 1, $submitted['pending']['number'] );

		$pending = ( new DesignerProductRepository( $this->wpdb ) )->pending( $product );
		$files   = SubmissionFiles::decode( is_string( $pending['files'] ?? null ) ? $pending['files'] : null );
		self::assertSame( array( 'front' ), array_keys( $files['print'] ) );
		self::assertSame( array( 'd1' => array( 'front' ) ), array_map( 'array_keys', $files['designs'] ) );
		self::assertCount( 4, $this->stored_files() );
		self::assertSame( array( 'front', 'front:d1' ), array_keys( DesignerVersionFiles::slots( $pending['files'] ?? null )['print'] ) );
		self::assertSame( 'front – Sand', DesignerVersionFiles::print_label( 'front:d1', (string) ( $pending['design'] ?? '' ), array( 'sand' => 'Sand' ) ) );
	}

	public function test_a_creator_copies_a_product_as_a_new_draft_also_before_it_is_approved(): void {
		wp_set_current_user( $this->user );
		$own     = (int) $this->upload( AlertImagesTest::png( 50, 40 ) )->get_data()['id'];
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;
		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::rect(), self::image( $own ) ) ) )->get_status() );

		$copied = $this->call( 'POST', $route . '/copy' );
		self::assertSame( 201, $copied->get_status(), (string) wp_json_encode( $copied->get_data() ) );
		$copy  = (int) $copied->get_data()['id'];
		$draft = $copied->get_data()['draft'];
		self::assertNotSame( $product, $copy );
		self::assertSame( array( 'Designer A Organic tee - Stream tee (copy)', array( 'sand', 'black' ), array( 'M', 'L' ), 'percent', '20.0000', '179.9400' ), array( $draft['title'], $draft['colors'], $draft['sizes'], $draft['profit_kind'], $draft['profit_value'], $draft['price'] ) );
		self::assertSame( array( 'rect', 'image' ), array_column( $draft['design']['sides']['front'], 'type' ), 'The design and the creator\'s own upload come along.' );

		// A submitted version is copied too, and the name stays free.
		self::assertSame( 200, $this->attach( $product, 'print:front', AlertImagesTest::png( 118, 157 ) )->get_status() );
		foreach ( array( 'black', 'sand' ) as $color ) {
			self::assertSame( 200, $this->attach( $product, 'mockup:front:' . $color, AlertImagesTest::png( 400, 400 ) )->get_status() );
		}
		self::assertSame( 200, $this->call( 'POST', $route . '/submit' )->get_status() );

		$again = $this->call( 'POST', $route . '/copy' );
		self::assertSame( 201, $again->get_status() );
		self::assertSame( 'Designer A Organic tee - Stream tee (copy 2)', $again->get_data()['draft']['title'] );
		self::assertNull( ( new DesignerProductRepository( $this->wpdb ) )->draft( (int) $again->get_data()['id'] )['files'] ?? null, 'Files are never copied.' );
		self::assertSame( 'pending', ( new DesignerProductRepository( $this->wpdb ) )->pending( $product )['status'] ?? null, 'The original is unchanged.' );

		$audit = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT context FROM %i WHERE action = %s ORDER BY id', $this->table( Tables::AUDIT_LOG ), 'designer_product_created' ) );
		self::assertSame( $product, json_decode( (string) end( $audit ), true )['copied_from'] ?? null );

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'POST', $route . '/copy' )->get_status(), 'Only the creator\'s own products.' );

		wp_set_current_user( $this->user );
		$this->wpdb->update( $this->table( Tables::DESIGNER_BASES ), array( 'status' => 'draft' ), array( 'id' => $this->base ) );
		self::assertSame( 'base_unknown', $this->refusal( $this->call( 'POST', $route . '/copy' ) )[1], 'Not on a base product that is not active.' );
		self::assertSame( 3, $this->count_rows( Tables::DESIGNER_PRODUCTS ) );
	}

	public function test_an_embroidered_design_is_used_on_another_product_and_fetched_back_in_the_same_millimetres(): void {
		$table = $this->table( Tables::DESIGNER_BASES );
		$views = json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT views FROM %i WHERE id = %d', $table, $this->base ) ), true );

		$views[0]['thread_pack'] = ThreadPacks::DEFAULT_ID;
		$this->execute( 'UPDATE %i SET views = %s, source = %s WHERE id = %d', $table, (string) wp_json_encode( $views ), 'gelato', $this->base );

		// The cap: the same provider and embroidery, a larger front at 150 dpi.
		$cap = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $this->base ), ARRAY_A ) ?? self::fail( 'No base product.' );

		unset( $cap['id'] );
		$views[0] = array_merge(
			$views[0],
			array(
				'width_mm'  => 120,
				'height_mm' => 60,
				'dpi'       => 150,
			)
		);
		$this->wpdb->insert( $table, array_merge( $cap, array( 'name' => 'Cap', 'views' => (string) wp_json_encode( $views ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$cap = (int) $this->wpdb->insert_id;

		wp_set_current_user( $this->user );

		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;

		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::text() ) ) )->get_status() );
		self::assertSame( array( 'bases' => array( array( 'id' => $cap, 'name' => 'Cap' ) ) ), $this->data( $this->call( 'GET', $route . '/move' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$moved = $this->call( 'POST', $route . '/move', array( 'base_id' => $cap ) );

		self::assertSame( 201, $moved->get_status(), (string) wp_json_encode( $moved->get_data() ) );
		self::assertSame( array( 'dropped' => array(), 'smaller' => array() ), $moved->get_data()['moved'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$draft = $moved->get_data()['draft'];
		$copy  = (int) $moved->get_data()['id'];

		self::assertSame( array( $cap, 'Designer A Cap - Stream tee' ), array( $moved->get_data()['base_id'], $draft['title'] ) );
		self::assertSame( array( 1.5, 'Hello' ), array( $draft['design']['sides']['front'][0]['scaleX'], $draft['design']['sides']['front'][0]['text'] ), 'The same millimetres at 150 dpi.' );

		self::assertSame( array( 400, 'design_transfer' ), $this->refusal( $this->call( 'POST', $route . '/move' ) ), 'Without a product.' );
		self::assertSame( array( 400, 'design_transfer' ), $this->refusal( $this->call( 'POST', $route . '/move', array( 'base_id' => $this->base ) ) ), 'Not onto its own product.' );

		// Back the other way: the cap's design into a new draft on the first product.
		$fresh = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$into  = '/merchboard/v1/me/designer/products/' . $fresh;

		self::assertSame( array( $copy, $product ), array_column( $this->data( $this->call( 'GET', $into . '/import' ) )['products'], 'id' ) );

		$fetched = $this->data( $this->call( 'POST', $into . '/import', array( 'from' => $copy ) ) );

		// 102 mm of text does not fit the 30 mm front: made smaller, and the creator is told.
		self::assertSame( array( 'dropped' => array(), 'smaller' => array( 'Front' ) ), $fetched['moved'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertLessThan( 0.3, $fetched['draft']['design']['sides']['front'][0]['scaleX'] );
		self::assertSame( 'Hello', $fetched['draft']['design']['sides']['front'][0]['text'] );
		self::assertSame( array( 400, 'design_transfer' ), $this->refusal( $this->call( 'POST', $into . '/import', array( 'from' => 'x' ) ) ) );

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'GET', $route . '/move' )->get_status(), 'Only the products of the creator.' );
		self::assertSame( 404, $this->call( 'POST', $into . '/import', array( 'from' => $copy ) )->get_status() );
	}

	public function test_a_product_rejected_before_it_was_ever_approved_can_be_deleted(): void {
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;
		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::rect() ) ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'print:front', AlertImagesTest::png( 118, 157 ) )->get_status() );

		foreach ( array( 'black', 'sand' ) as $color ) {
			self::assertSame( 200, $this->attach( $product, 'mockup:front:' . $color, AlertImagesTest::png( 400, 400 ) )->get_status() );
		}

		self::assertSame( 200, $this->call( 'POST', $route . '/submit' )->get_status() );

		$products = new DesignerProductRepository( $this->wpdb );
		wp_set_current_user( 1 );
		( new DesignerReview( $products, new BaseProductRepository( $this->wpdb ), $this->service( AuditTrail::class ), $this->service( Transaction::class ), new FakeJobQueue(), 2, static function (): void {} ) )->reject( (int) ( $products->pending( $product )['id'] ?? 0 ), 'Not like this.' );

		wp_set_current_user( $this->user );
		self::assertSame( array(), $this->data( $this->call( 'DELETE', $route ) )['products'], 'Rejected and never approved: it can be deleted.' );

		$preview = $this->call( 'GET', '/merchboard/v1/me/designer/deleted/' . $product . '/preview' );

		self::assertSame( 200, $preview->get_status(), 'It can be seen again.' );
		self::assertSame( 'image/png', $preview->get_headers()['Content-Type'] );
		self::assertSame( "\x89PNG", substr( $this->sent( '/merchboard/v1/me/designer/deleted/' . $product . '/preview' ), 0, 4 ), 'Sent as the image itself, not JSON (2.12.1).' );

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/deleted/' . $product . '/preview' )->get_status(), 'Only by its creator.' );
		wp_set_current_user( $this->user );

		$this->call( 'DELETE', '/merchboard/v1/me/designer/deleted/' . $product );
		self::assertSame( 0, $this->count_rows( Tables::DESIGNER_VERSIONS ) );
		self::assertSame( array(), $this->stored_files(), 'Its files are deleted too.' );
	}

	public function test_a_template_layer_is_seen_only_on_an_active_base_product_or_one_with_the_creator_s_design(): void {
		wp_set_current_user( $this->user );
		$overview = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) );
		$layer    = (int) ( (array) $overview['bases'][0]['views'][0]['layers'] )['color'];
		self::assertSame( 200, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $layer )->get_status() );
		$this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) );

		// The base product becomes a draft again: only a creator with a design on it still sees its layers.
		wp_set_current_user( 1 );
		$files = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test files.
		( new BaseProductService( new BaseProductRepository( $this->wpdb ), new DesignerAssetRepository( $this->wpdb ), $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' ) )->set_active( $this->base, false );

		$route = '/merchboard/v1/me/designer/assets/' . $layer;
		wp_set_current_user( $this->user );
		self::assertSame( 200, $this->call( 'GET', $route )->get_status(), 'The creator with a design on it.' );
		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'GET', $route )->get_status(), 'Another creator.' );
	}

	public function test_the_catalog_shows_the_start_colour_and_the_administrator_s_image_like_a_layer(): void {
		wp_set_current_user( 1 );
		$files   = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test upload move.
		$service = new BaseProductService( new BaseProductRepository( $this->wpdb ), new DesignerAssetRepository( $this->wpdb ), $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );

		wp_set_current_user( $this->user );
		$base = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'][0];
		self::assertSame( array( '', null ), array( $base['default_color'], $base['catalog_image'] ), 'No default colour and no image of its own.' );

		wp_set_current_user( 1 );
		$service->set_catalog_image( $this->base, AlertImagesTest::upload( AlertImagesTest::png( 300, 300 ), 'catalog.png' ) );

		wp_set_current_user( $this->user );
		$image = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'][0]['catalog_image'];
		self::assertIsArray( $image );
		self::assertSame( 'image/png', $image['mime'] );

		$route  = '/merchboard/v1/me/designer/assets/' . (int) $image['id'];
		$served = $this->call( 'GET', $route );
		self::assertSame( array( 200, 'image/png' ), array( $served->get_status(), $served->get_headers()['Content-Type'] ?? null ) );

		// The pictures of the blank product the administrator's browser made.
		self::assertSame( array( null, array() ), array( $base['blank_images']['card'], (array) $base['blank_images']['sides'] ) );
		wp_set_current_user( 1 );
		$bases = new BaseProductRepository( $this->wpdb );
		$jpeg  = imagecreatetruecolor( 400, 400 );
		self::assertNotFalse( $jpeg );
		ob_start();
		imagejpeg( $jpeg );
		( new BlankImages( $bases, new DesignerAssetRepository( $this->wpdb ), $files, $this->service( Transaction::class ) ) )->store( $this->base, 'front:black', $bases->find( $this->base )->version ?? 0, AlertImagesTest::upload( (string) ob_get_clean(), 'blank.jpg' ) );

		wp_set_current_user( $this->user );
		$sides = (array) $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'][0]['blank_images']['sides'];
		self::assertSame( array( 'front:black' ), array_keys( $sides ) );

		$blank = '/merchboard/v1/me/designer/assets/' . (int) $sides['front:black'];
		self::assertSame( array( 200, 'image/jpeg' ), array( $this->call( 'GET', $blank )->get_status(), $this->call( 'GET', $blank )->get_headers()['Content-Type'] ?? null ) );

		// The provider's photos in the start colour (phase 65), shown only once ready.
		$assets = new DesignerAssetRepository( $this->wpdb );
		$jpeg   = imagecreatetruecolor( 300, 300 );
		self::assertNotFalse( $jpeg );
		ob_start();
		imagejpeg( $jpeg );
		$stored = $files->store( AlertImagesTest::upload( (string) ob_get_clean(), 'photo.jpg' ) );
		$photo  = $assets->insert( DesignerAssetRepository::LAYER, 'Organic tee – catalog photo', $stored );
		$bases->set_provider_photos(
			$this->base,
			array(
				'state'  => 'running',
				'color'  => 'black',
				'photos' => array(
					array(
						'asset' => $photo,
						'label' => 'Angled',
					),
				),
			)
		);
		self::assertSame(
			array(
				'start'  => 'black',
				'colors' => array( 'black' => array( array( 'id' => $photo, 'label' => 'Angled' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			),
			$this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'][0]['provider_photos'] ?? null,
			'The photos before stay shown while new ones are made (a state of 2.12, read per colour since phase 70).'
		);
		self::assertSame( 200, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $photo )->get_status() );

		// A draft base product nobody designs on: its pictures are no one's.
		wp_set_current_user( 1 );
		$service->set_active( $this->base, false );
		wp_set_current_user( $this->user );
		self::assertSame( 404, $this->call( 'GET', $route )->get_status() );
		self::assertSame( 404, $this->call( 'GET', $blank )->get_status() );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $photo )->get_status() );
	}

	public function test_a_design_starts_in_the_colour_chosen_on_the_product_page(): void {
		wp_set_current_user( $this->user );
		$colors = fn( array $body ): mixed => ( (array) $this->call( 'POST', '/merchboard/v1/me/designer/products', $body )->get_data() )['draft']['colors'] ?? null;

		self::assertSame( array( 'sand' ), $colors( array( 'base_id' => $this->base, 'color' => 'sand' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- A short body.
		self::assertSame( array( 'black' ), $colors( array( 'base_id' => $this->base, 'color' => 'pink' ) ), 'Not a colour of the base product: the first.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- A short body.
		self::assertSame( array( 'black' ), $colors( array( 'base_id' => $this->base ) ), 'Without a choice: the first.' );
	}

	public function test_a_phone_case_always_has_every_finish(): void {
		// ADR-157: the "colours" of a phone case are finishes, never the creator's choice.
		$this->execute( 'UPDATE %i SET sizes = %s WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), '["iPhone 15","iPhone 16"]', $this->base );
		wp_set_current_user( $this->user );

		$made    = (array) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base, 'color' => 'sand' ) )->get_data(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- A short body.
		$product = (int) $made['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;

		self::assertSame( array( 'sand', 'black' ), $made['draft']['colors'] );
		self::assertSame( array( true ), array_column( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'], 'every_color' ) );

		$draft = array_merge(
			$this->draft( array( self::text() ) ),
			array(
				'colors' => array( 'sand' ),
				'sizes'  => array( 'iPhone 15' ),
			)
		);

		$saved = $this->data( $this->call( 'PUT', $route, $draft ) )['draft'];

		self::assertSame( array( 'sand', 'black' ), $saved['colors'], 'One left out is put back.' );
		self::assertSame( array( 'iPhone 15', 'iPhone 16' ), $saved['sizes'], 'So is a model (ADR-159).' );
		self::assertSame( array( 'iPhone 16', 'iPhone 15' ), $this->data( $this->call( 'PUT', $route, array( 'sizes' => array( 'iPhone 16' ) ) + $draft ) )['draft']['sizes'], 'The model of the main image stays first (ADR-160).' );

		// A draft from before the rule cannot be sent until it is saved again.
		$this->execute( 'UPDATE %i SET colors = %s WHERE design_product_id = %d', $this->table( Tables::DESIGNER_VERSIONS ), '["sand"]', $product );
		self::assertSame( array( 400, 'design_stale' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ) );
		self::assertSame( 200, $this->call( 'PUT', $route, $draft )->get_status() );
		$this->execute( 'UPDATE %i SET sizes = %s WHERE design_product_id = %d', $this->table( Tables::DESIGNER_VERSIONS ), '["iPhone 15"]', $product );
		self::assertSame( array( 400, 'design_stale' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'A model is missing (ADR-159).' );
		self::assertSame( 200, $this->call( 'PUT', $route, $draft )->get_status() );
		self::assertSame( array( 400, 'submission_files' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'Only its files are missing.' );
	}

	public function test_a_draft_keeps_a_small_picture_only_its_creator_sees_and_it_goes_with_the_draft(): void {
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product . '/card';
		$image   = fn(): ?string => array_column( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['products'], 'image', 'id' )[ $product ] ?? null;
		$send    = static function ( string $content, bool $png = false ) use ( $route ): WP_REST_Response {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_file_params( array( 'file' => AlertImagesTest::upload( $content, $png ? 'draft.png' : 'draft.jpg' ) ) );

			return rest_do_request( $request );
		};

		self::assertNull( $image(), 'No picture yet.' );
		self::assertSame( 404, $this->call( 'GET', $route )->get_status() );

		self::assertSame( 200, $send( self::jpeg( 480, 300 ) )->get_status() );
		self::assertSame( 'image/jpeg', $image() );

		$served = $this->call( 'GET', $route );
		self::assertSame( array( 200, 'image/jpeg' ), array( $served->get_status(), $served->get_headers()['Content-Type'] ?? null ) );
		self::assertSame( $served->get_data(), $this->sent( $route ), 'Sent as the image itself, not JSON (2.12.1).' );
		self::assertSame( "\xFF\xD8", substr( $this->sent( $route ), 0, 2 ) );

		// A new picture replaces the old one, whose file goes.
		$before = $this->stored_files();
		self::assertSame( 200, $send( self::jpeg( 300, 300 ) )->get_status() );
		self::assertCount( count( $before ), $this->stored_files() );
		self::assertNotSame( $before, $this->stored_files() );

		// Too large or not a JPEG: refused, the picture stays.
		self::assertSame( array( 400, DesignerException::BASE_LAYER_SIZE ), $this->refusal( $send( self::jpeg( 481, 100 ) ) ) );
		self::assertSame( array( 400, DesignerException::FILE_TYPE ), $this->refusal( $send( AlertImagesTest::png( 100, 100 ), true ) ) );
		self::assertCount( count( $before ), $this->stored_files() );

		// Another creator neither sees nor sets it.
		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'GET', $route )->get_status() );
		self::assertSame( 404, $send( self::jpeg( 100, 100 ) )->get_status() );

		// Deleted with the draft: its file goes too.
		wp_set_current_user( $this->user );
		$this->call( 'DELETE', '/merchboard/v1/me/designer/products/' . $product );
		$this->call( 'DELETE', '/merchboard/v1/me/designer/deleted/' . $product );
		self::assertSame( array(), $this->stored_files() );
	}

	public function test_a_creator_submits_a_draft_with_its_rendered_files_and_can_withdraw_it(): void {
		$notified = array();
		$listener = static function ( mixed ...$args ) use ( &$notified ): void {
			$notified[] = $args;
		};
		add_action( 'merchboard_notify', $listener, 1, 4 );

		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;

		self::assertSame( array( 400, 'design_empty' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'Nothing on the product yet.' );
		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::text(), array_merge( self::rect(), array( 'hidden' => true ) ) ) ) )->get_status() );
		self::assertSame( array( 400, 'submission_files' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'No files yet.' );

		$refused = array(
			array( 'print:front', AlertImagesTest::png( 100, 157 ) ),
			array( 'print:back', AlertImagesTest::png( 118, 157 ) ),
			array( 'mockup:front:green', AlertImagesTest::png( 400, 400 ) ),
			array( 'mockup:front:black', AlertImagesTest::png( 118, 157 ) ),
			array( 'mockup:_close-front:black', AlertImagesTest::png( 1200, 1200 ) ),
			array( 'cover', AlertImagesTest::png( 400, 400 ) ),
		);

		foreach ( $refused as [ $slot, $png ] ) {
			self::assertSame( array( 400, 'submission_file' ), $this->refusal( $this->attach( $product, $slot, $png ) ), $slot );
		}

		self::assertSame( array(), $this->stored_files(), 'A refused file is not kept.' );
		self::assertSame( 200, $this->attach( $product, 'print:front', AlertImagesTest::png( 118, 157 ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:black', AlertImagesTest::png( 400, 400 ) )->get_status() );
		self::assertSame( array( 400, 'submission_files' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ), 'A mockup per chosen colour.' );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:sand', AlertImagesTest::png( 400, 400 ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:sand', AlertImagesTest::png( 400, 400 ) )->get_status(), 'A file can be sent again.' );
		self::assertCount( 3, $this->stored_files(), 'The replaced file is deleted.' );

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'POST', $route . '/submit' )->get_status() );
		self::assertSame( 404, $this->attach( $product, 'print:front', AlertImagesTest::png( 118, 157 ) )->get_status() );
		wp_set_current_user( $this->user );

		$submitted = $this->data( $this->call( 'POST', $route . '/submit' ) );
		self::assertNull( $submitted['draft'] );
		self::assertSame( array( 1, 'Designer A Organic tee - Stream tee', '179.9400' ), array( $submitted['pending']['number'], $submitted['pending']['title'], $submitted['pending']['price'] ) );
		self::assertSame( array( 'pending' ), array_column( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['products'], 'status' ) );
		// Phase 65: its card in "My designs" shows a mockup of the waiting version.
		self::assertSame( array( 'image/png' ), array_column( $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['products'], 'image' ), 'The test\'s mockups are PNGs.' );
		self::assertSame( 200, $this->call( 'GET', $route . '/card' )->get_status() );
		self::assertSame( "\x89PNG", substr( $this->sent( $route . '/card' ), 0, 4 ), 'Sent as the image itself, not JSON (2.12.1).' );
		self::assertSame( array( 400, 'design_not_draft' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ) );
		self::assertSame( array( 400, 'design_not_draft' ), $this->refusal( $this->call( 'PUT', $route, $this->draft( array( self::text() ) ) ) ), 'A waiting design cannot be changed.' );

		$queue = ( new DesignerProductRepository( $this->wpdb ) )->pending_queue();
		self::assertSame( array( array( $product, 'Designer A Organic tee - Stream tee', '179.9400', null ) ), array_map( static fn( array $row ): array => array( (int) $row['design_product_id'], $row['title'], $row['quoted_price'], $row['live_version_id'] ), $queue ) );

		self::assertSame(
			array(
				array( 'admin_designer_submitted', 'Designer A Organic tee - Stream tee', '179.9400', 'DKK' ),
				array( 'designer_submitted', 'Designer A Organic tee - Stream tee', '179.9400', 'DKK' ),
			),
			array_map( static fn( array $call ): array => array( $call[0], $call[2]['title'], $call[2]['price'], $call[2]['currency'] ), $notified ),
			'The administrator and the creator are notified once.'
		);

		$withdrawn = $this->data( $this->call( 'POST', $route . '/withdraw' ) );
		self::assertNull( $withdrawn['pending'] );
		self::assertSame( array( 2, 'Designer A Organic tee - Stream tee' ), array( $withdrawn['draft']['number'], $withdrawn['draft']['title'] ) );
		self::assertSame( array( 400, 'not_pending' ), $this->refusal( $this->call( 'POST', $route . '/withdraw' ) ) );
		self::assertSame( array( 'withdrawn', 'draft' ), $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT status FROM %i ORDER BY number', $this->table( Tables::DESIGNER_VERSIONS ) ) ) );

		// The files went with the new draft: it can be sent again as it is.
		self::assertSame( 200, $this->call( 'POST', $route . '/submit' )->get_status() );
		self::assertSame( 200, $this->call( 'POST', $route . '/withdraw' )->get_status() );

		$audit = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT action FROM %i WHERE action LIKE %s OR action LIKE %s ORDER BY id', $this->table( Tables::AUDIT_LOG ), 'designer_product_%', 'designer_version_%' ) );
		self::assertSame( array( 'designer_product_created', 'designer_version_submitted', 'designer_version_withdrawn', 'designer_version_submitted', 'designer_version_withdrawn' ), $audit );

		// A changed draft needs new files; deleting the product deletes them.
		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::rect() ) ) )->get_status() );
		self::assertSame( array( 400, 'submission_files' ), $this->refusal( $this->call( 'POST', $route . '/submit' ) ) );
		self::assertSame( array(), $this->data( $this->call( 'DELETE', $route ) )['products'], 'Never approved: it can be deleted.' );
		self::assertSame( array(), $this->data( $this->call( 'DELETE', '/merchboard/v1/me/designer/deleted/' . $product ) )['deleted'] );
		self::assertSame( array(), $this->stored_files() );

		remove_action( 'merchboard_notify', $listener, 1 );
	}

	public function test_only_a_printful_base_product_has_a_finished_product_preview(): void {
		wp_set_current_user( $this->user );

		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];

		self::assertSame( array( 400, 'preview_unavailable' ), $this->refusal( $this->call( 'POST', '/merchboard/v1/me/designer/products/' . $product . '/preview' ) ) );
		self::assertSame( array( 400, 'preview_unavailable' ), $this->refusal( $this->call( 'GET', '/merchboard/v1/me/designer/products/' . $product . '/preview' ) ) );
		self::assertFalse( $this->call( 'GET', '/merchboard/v1/me/designer' )->get_data()['bases'][0]['preview'] );
		self::assertFalse( $this->call( 'GET', '/merchboard/v1/me/designer' )->get_data()['bases'][0]['preview_choice'], 'Step 57.22: no main image among photos without them.' );
	}

	public function test_a_draft_on_a_changed_base_product_must_be_saved_again(): void {
		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		self::assertSame( 200, $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $this->draft( array( self::text() ) ) )->get_status() );
		$this->execute( 'UPDATE %i SET version = version + 1 WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), $this->base );

		self::assertSame( array( 400, 'design_stale' ), $this->refusal( $this->attach( $product, 'print:front', AlertImagesTest::png( 118, 157 ) ) ) );
		self::assertSame( array( 400, 'design_stale' ), $this->refusal( $this->call( 'POST', '/merchboard/v1/me/designer/products/' . $product . '/submit' ) ) );
		self::assertSame( array(), $this->stored_files() );
	}

	public function test_an_embroidered_side_keeps_to_its_pack(): void {
		$views                   = json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT views FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), $this->base ) ), true );
		$views[0]['thread_pack'] = ThreadPacks::DEFAULT_ID;
		$this->execute( 'UPDATE %i SET views = %s WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), (string) wp_json_encode( $views ), $this->base );

		wp_set_current_user( $this->user );

		$overview = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) );
		$pack     = $overview['bases'][0]['views'][0]['embroidery'];

		self::assertSame( array( 6, 15 ), array( $pack['max'], count( $pack['threads'] ) ) );

		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;
		$body    = $this->draft( array( self::text() ) );

		$body['design']['threads'] = array( 'front' => array( '1838' => '1624' ) );
		$saved                     = $this->data( $this->call( 'PUT', $route, $body ) );

		self::assertSame( array( 'front' => array( '1838' => '1624' ) ), $saved['draft']['design']['threads'], 'The choice of threads is kept.' );
		self::assertSame( '#ff0000', $saved['draft']['design']['sides']['front'][0]['fill'], 'The design keeps its own colours.' );

		foreach ( array( array( 'front' => array( '1838' => '9999' ) ), array( 'front' => array( '9999' => '1838' ) ), array( 'back' => array( '1838' => '1624' ) ), 'front' ) as $threads ) {
			$body['design']['threads'] = $threads;
			self::assertSame( array( 400, 'design_invalid' ), $this->refusal( $this->call( 'PUT', $route, $body ) ) );
		}

		self::assertSame( array( 400, 'print_threads' ), $this->refusal( $this->attach( $product, 'print:front', self::print_file( array( 1, 2, 3 ) ) ) ), 'Not threads.' );
		self::assertSame( array(), $this->stored_files(), 'A refused file is not kept.' );
		self::assertSame( 200, $this->attach( $product, 'print:front', self::print_file( array( 0xCB, 0x33, 0x3B ) ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:black', AlertImagesTest::png( 400, 400 ) )->get_status(), 'Mockups are photos.' );
	}

	public function test_a_creator_cannot_set_the_order_of_the_photos(): void {
		wp_set_current_user( $this->user );

		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$body    = $this->draft( array( self::text() ) );

		$body['design']['photos'] = array( 15711, 15710 );

		self::assertArrayNotHasKey( 'photos', $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $body )->get_data()['draft']['design'] );
	}

	public function test_a_creator_reads_the_note_of_a_base_product(): void {
		$this->execute( 'UPDATE %i SET creator_note = %s WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), 'Kontakt os.', $this->base );

		wp_set_current_user( $this->user );

		self::assertSame( 'Kontakt os.', $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['bases'][0]['note'] ?? null );
	}

	public function test_a_mockup_from_a_psd_has_the_size_of_its_scene(): void {
		$views                       = json_decode( (string) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT views FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), $this->base ) ), true );
		$views[0]['layers']['scene'] = array_values( $views[0]['layers'] )[0];
		$views[0]['scene']           = array(
			'width'  => 300,
			'height' => 200,
			'steps'  => array(
				array(
					'type'   => 'design',
					'end'    => 'end',
					'width'  => 10,
					'height' => 10,
					'quad'   => array( 0, 0, 10, 0, 10, 10, 0, 10 ),
					'mesh'   => array_fill( 0, 32, 0.5 ),
					'mask'   => null,
				),
			),
		);
		$this->execute( 'UPDATE %i SET views = %s WHERE id = %d', $this->table( Tables::DESIGNER_BASES ), (string) wp_json_encode( $views ), $this->base );

		wp_set_current_user( $this->user );

		$overview = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) );

		self::assertSame( 300, $overview['bases'][0]['views'][0]['scene']['width'] ?? null );

		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];

		$this->data( $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $this->draft( array( self::text() ) ) ) );

		self::assertSame( array( 400, 'submission_file' ), $this->refusal( $this->attach( $product, 'mockup:front:black', AlertImagesTest::png( 400, 400 ) ) ), 'Not the template\'s size.' );
		self::assertSame( 200, $this->attach( $product, 'mockup:front:black', AlertImagesTest::png( 300, 200 ) )->get_status() );
	}

	public function test_a_printed_side_has_no_threads_and_any_colours(): void {
		wp_set_current_user( $this->user );

		$overview = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) );

		self::assertNull( $overview['bases'][0]['views'][0]['embroidery'] );

		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;
		$body    = $this->draft( array( self::text() ) );

		$body['design']['threads'] = array( 'front' => array( '1838' => '1624' ) );
		self::assertSame( array( 400, 'design_invalid' ), $this->refusal( $this->call( 'PUT', $route, $body ) ) );

		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::text() ) ) )->get_status() );
		self::assertSame( 200, $this->attach( $product, 'print:front', self::print_file( array( 1, 2, 3 ) ) )->get_status() );
	}

	/**
	 * A transparent print file with a solid block.
	 *
	 * @param array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} $color The block's colour.
	 * @return string PNG bytes of the front's print size.
	 */
	private static function print_file( array $color ): string {
		$image = imagecreatetruecolor( 118, 157 );

		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, (int) imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
		imagefilledrectangle( $image, 10, 10, 40, 40, (int) imagecolorallocatealpha( $image, $color[0], $color[1], $color[2], 0 ) );
		ob_start();
		imagepng( $image );

		return (string) ob_get_clean();
	}

	/**
	 * Sends a file of the submission as the current user.
	 *
	 * @param int    $product Designer product.
	 * @param string $slot    Slot.
	 * @param string $png     Bytes.
	 */
	private function attach( int $product, string $slot, string $png ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/merchboard/v1/me/designer/products/' . $product . '/files' );
		$request->set_body_params( array( 'slot' => $slot ) );
		$request->set_file_params( array( 'file' => AlertImagesTest::upload( $png, 'render.png' ) ) );

		return rest_do_request( $request );
	}

	/**
	 * Status and reason of a refusal.
	 *
	 * @param WP_REST_Response $response Answer.
	 * @return array{0: int, 1: mixed}
	 */
	private function refusal( WP_REST_Response $response ): array {
		return array( $response->get_status(), $response->get_data()['data']['reason'] ?? null );
	}

	public function test_a_removed_clipart_stays_in_designs_that_have_it_and_in_their_copies(): void {
		wp_set_current_user( $this->user );
		$product = $this->product_with( $this->clipart );
		$route   = '/merchboard/v1/me/designer/products/' . $product;
		$file    = '/merchboard/v1/me/designer/assets/' . $this->clipart;

		self::assertTrue( ( new DesignerAssetRepository( $this->wpdb ) )->retire( $this->clipart ) );

		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::image( $this->clipart ), self::rect() ) ) )->get_status(), 'The design keeps it.' );
		self::assertSame( 200, $this->call( 'GET', $file )->get_status(), 'It is in the creator\'s own design.' );

		$copied = $this->call( 'POST', $route . '/copy' );
		self::assertSame( 201, $copied->get_status(), 'A copy keeps it.' );

		$copy = '/merchboard/v1/me/designer/products/' . (int) $copied->get_data()['id'];
		self::assertSame( 200, $this->call( 'PUT', $copy, $this->titled( 'Copied tee', $this->clipart ) )->get_status() );

		$new = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		self::assertSame( array( 400, 'design_clipart' ), $this->refusal( $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $new, $this->titled( 'New tee', $this->clipart ) ) ), 'Not for a new design, whatever the request says.' );

		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::rect() ) ) )->get_status() );
		self::assertSame( array( 400, 'design_clipart' ), $this->refusal( $this->call( 'PUT', $route, $this->draft( array( self::image( $this->clipart ) ) ) ) ), 'Taken out and saved, it does not come back.' );

		wp_set_current_user( $this->other );
		self::assertSame( 404, $this->call( 'GET', $file )->get_status(), 'Not offered and not in this creator\'s designs.' );
	}

	public function test_an_artwork_is_only_for_its_base_products_and_designs_that_have_it_keep_it(): void {
		$assets  = new DesignerAssetRepository( $this->wpdb );
		$artwork = $this->artwork( array( $this->base ) );
		$foreign = $this->artwork( array( $this->base + 100 ) );

		wp_set_current_user( $this->user );
		$product = $this->product_with( $artwork );
		$route   = '/merchboard/v1/me/designer/products/' . $product;

		self::assertSame( array( 400, 'design_clipart' ), $this->refusal( $this->call( 'PUT', $route, $this->draft( array( self::image( $artwork ), self::image( $foreign ) ) ) ) ), 'Not chosen for this base product.' );
		self::assertSame( 200, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $artwork )->get_status() );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $foreign )->get_status(), 'Offered on no active base product.' );

		$read = $assets->find_clipart( $artwork );
		self::assertNotNull( $read );
		$assets->set_bases( $read, array() );

		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( self::image( $artwork ), self::rect() ) ) )->get_status(), 'Taken off the list, it works as removed.' );
		self::assertSame( 201, $this->call( 'POST', $route . '/copy' )->get_status() );

		wp_set_current_user( $this->other );
		$new = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		self::assertSame( array( 400, 'design_clipart' ), $this->refusal( $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $new, $this->titled( 'Other tee', $artwork ) ) ), 'One creator\'s design does not keep it for another.' );
	}

	public function test_what_the_live_version_has_is_kept_and_only_cliparts_are(): void {
		wp_set_current_user( $this->user );
		$with    = $this->product_with( $this->clipart );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;

		( new DesignerAssetRepository( $this->wpdb ) )->retire( $this->clipart );
		self::assertSame( array( 400, 'design_clipart' ), $this->refusal( $this->call( 'PUT', $route, $this->titled( 'Live tee', $this->clipart ) ) ) );

		// The other product's version stands in for an approved one.
		$products = new DesignerProductRepository( $this->wpdb );
		$version  = (int) ( $products->draft( $with )['id'] ?? 0 );
		$this->wpdb->update( $this->table( Tables::DESIGNER_PRODUCTS ), array( 'live_version_id' => $version ), array( 'id' => $product ) );
		self::assertSame( 200, $this->call( 'PUT', $route, $this->titled( 'Live tee', $this->clipart ) )->get_status(), 'The live version has it.' );

		// A template layer is never kept, also when a stored design names it.
		$layer = (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s', $this->table( Tables::DESIGNER_ASSETS ), 'layer' ) );
		$named = (string) wp_json_encode( $this->draft( array( self::image( $layer ) ) )['design'] );
		$this->wpdb->update( $this->table( Tables::DESIGNER_VERSIONS ), array( 'design' => $named ), array( 'id' => (int) ( $products->draft( $product )['id'] ?? 0 ) ) );
		self::assertSame( array( 400, 'design_invalid' ), $this->refusal( $this->call( 'PUT', $route, $this->titled( 'Live tee', $layer ) ) ) );
	}

	public function test_a_coloured_clipart_needs_its_paints_and_is_checked_at_submission(): void {
		$assets = new DesignerAssetRepository( $this->wpdb );
		$stored = $assets->find( $this->clipart );
		self::assertNotNull( $stored );

		$rect = array( 'x' => 0, 'y' => 0, 'width' => 8, 'height' => 8 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
		$red  = array( 'type' => 'solid', 'color' => '#ff0000' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.

		$definition = ClipartDefinition::from_data(
			array(
				'bases'   => array( $this->base ),
				'parts'   => array( array( 'label' => '', 'box' => $rect, 'stroke' => null, 'scale' => 1, 'paint' => $red, 'gradient' => array( 'type' => 'gradient', 'from' => '#ffffff', 'to' => '#000000', 'angle' => 45 ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
				'steps'   => array( array( 'type' => 'part', 'part' => 0, 'rect' => $rect, 'fill' => array( 'x' => 0, 'y' => 0 ), 'grown' => null ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
				'atlas'   => array( 'file' => str_repeat( 'a', 32 ) . '.png', 'width' => 8, 'height' => 8 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
				'palette' => null,
				'locked'  => true,
			),
			$stored['width'],
			$stored['height']
		);
		self::assertNotNull( $definition );

		$artwork = $assets->insert_artwork( 'Bottle', $stored, $definition );

		wp_set_current_user( $this->user );
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		$route   = '/merchboard/v1/me/designer/products/' . $product;

		self::assertSame( array( 400, 'design_invalid' ), $this->refusal( $this->call( 'PUT', $route, $this->draft( array( self::image( $artwork ) ) ) ) ), 'No paints are filled in.' );

		$image           = self::image( $artwork );
		$image['paints'] = array( $red );
		self::assertSame( 200, $this->call( 'PUT', $route, $this->draft( array( $image ) ) )->get_status() );

		$saved = $this->call( 'GET', $route )->get_data()['draft']['design']['sides']['front'][0];
		// The print area is 118 × 157 px and the clipart 32 × 32: as wide as the area, in its middle.
		self::assertEquals( array( 59, 78.5, 3.6875, 32, array( $red ) ), array( $saved['x'], $saved['y'], $saved['scaleX'], $saved['width'], $saved['paints'] ) );
		self::assertSame( 'submission_files', $this->refusal( $this->call( 'POST', $route . '/submit' ) )[1], 'As saved, only the files are missing.' );

		$saved['y'] = 5;
		$changed    = (string) wp_json_encode( $this->draft( array( $saved ) )['design'] );
		$this->wpdb->update( $this->table( Tables::DESIGNER_VERSIONS ), array( 'design' => $changed ), array( 'design_product_id' => $product ) );
		self::assertSame( 'design_stale', $this->refusal( $this->call( 'POST', $route . '/submit' ) )[1], 'Not as a save stores it.' );
	}

	public function test_the_library_the_kept_cliparts_and_the_atlas(): void {
		$assets = new DesignerAssetRepository( $this->wpdb );
		$stored = $assets->find( $this->clipart );
		self::assertNotNull( $stored );

		$atlas = str_repeat( 'b', 32 ) . '.png';
		file_put_contents( DesignerFiles::directory() . '/' . $atlas, AlertImagesTest::png( 8, 8 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test file.

		$rect       = array( 'x' => 0, 'y' => 0, 'width' => 8, 'height' => 8 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
		$definition = ClipartDefinition::from_data(
			array(
				'bases'   => array( $this->base ),
				'parts'   => array( array( 'label' => '', 'box' => $rect, 'stroke' => null, 'scale' => 1, 'paint' => array( 'type' => 'solid', 'color' => '#ff0000' ), 'gradient' => array( 'type' => 'gradient', 'from' => '#ffffff', 'to' => '#000000', 'angle' => 45 ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
				'steps'   => array( array( 'type' => 'part', 'part' => 0, 'rect' => $rect, 'fill' => array( 'x' => 0, 'y' => 0 ), 'grown' => null ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
				'atlas'   => array( 'file' => $atlas, 'width' => 8, 'height' => 8 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact fixture.
				'palette' => null,
				'locked'  => false,
			),
			$stored['width'],
			$stored['height']
		);
		self::assertNotNull( $definition );

		$artwork = $assets->insert_artwork( 'Bottle', $stored, $definition );
		$foreign = $this->artwork( array( $this->base + 100 ) );

		wp_set_current_user( $this->user );
		$product = $this->product_with( $this->clipart );
		$assets->retire( $this->clipart );

		$library = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer' ) )['cliparts'];
		self::assertSame( array( $artwork ), array_column( $library, 'id' ), 'Neither the removed one nor one for another base product.' );
		self::assertSame( array( array( $this->base ), false, array( 'width' => 8, 'height' => 8 ) ), array( $library[0]['bases'], $library[0]['locked'], $library[0]['art']['atlas'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact expectation.
		self::assertArrayNotHasKey( 'file', $library[0]['art']['atlas'], 'The file is only fetched by the route.' );

		$kept = $this->data( $this->call( 'GET', '/merchboard/v1/me/designer/products/' . $product ) )['assets'];
		self::assertSame( array( $this->clipart ), array_column( $kept, 'id' ), 'The draft still has the removed one.' );
		self::assertArrayNotHasKey( 'art', $kept[0], 'A clipart from before is as it was.' );

		$served = $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $artwork, array(), array( 'atlas' => '1' ) );
		self::assertSame( array( 200, 'image/png' ), array( $served->get_status(), $served->get_headers()['Content-Type'] ?? null ) );
		self::assertSame( AlertImagesTest::png( 8, 8 ), $served->get_data() );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $this->clipart, array(), array( 'atlas' => '1' ) )->get_status(), 'No atlas without parts.' );
		self::assertSame( 404, $this->call( 'GET', '/merchboard/v1/me/designer/assets/' . $foreign, array(), array( 'atlas' => '1' ) )->get_status() );
	}

	/**
	 * A draft of the current creator with one image.
	 *
	 * @param int $asset The image.
	 * @return int The product.
	 */
	private function product_with( int $asset ): int {
		$product = (int) $this->call( 'POST', '/merchboard/v1/me/designer/products', array( 'base_id' => $this->base ) )->get_data()['id'];
		self::assertSame( 200, $this->call( 'PUT', '/merchboard/v1/me/designer/products/' . $product, $this->draft( array( self::image( $asset ) ) ) )->get_status() );

		return $product;
	}

	/**
	 * A draft body with one image and a name of its own.
	 *
	 * @param string $title The creator's addition to the name.
	 * @param int    $asset The image.
	 * @return array<string, mixed>
	 */
	private function titled( string $title, int $asset ): array {
		$body          = $this->draft( array( self::image( $asset ) ) );
		$body['title'] = $title;

		return $body;
	}

	/**
	 * A flat artwork with the file of the test's clipart.
	 *
	 * @phpstan-param list<int> $bases
	 *
	 * @param int[] $bases The base products it is for.
	 * @return int The asset.
	 */
	private function artwork( array $bases ): int {
		$assets = new DesignerAssetRepository( $this->wpdb );
		$stored = $assets->find( $this->clipart );
		self::assertNotNull( $stored );

		$definition = ClipartDefinition::from_data(
			array(
				'bases'  => $bases,
				'parts'  => array(),
				'steps'  => array(),
				'locked' => false,
			),
			$stored['width'],
			$stored['height']
		);
		self::assertNotNull( $definition );

		return $assets->insert_artwork( 'Bottle', $stored, $definition );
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
	 * The images in the designer's folder other than template layers and cliparts.
	 *
	 * @return list<string>
	 */
	private function stored_files(): array {
		$known = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT file FROM %i', $this->table( Tables::DESIGNER_ASSETS ) ) );

		return array_values( array_diff( array_map( static fn( mixed $path ): string => basename( (string) $path ), (array) glob( DesignerFiles::directory() . '/*.{png,jpg,webp}', GLOB_BRACE ) ), $known ) );
	}

	/**
	 * A draft body.
	 *
	 * @param list<array<string, mixed>> $objects Objects on the front.
	 * @return array<string, mixed>
	 */
	private function draft( array $objects ): array {
		return array(
			'title'        => 'Stream tee',
			'description'  => 'Soft.',
			'colors'       => array( 'sand', 'black', 'green' ),
			'sizes'        => array( 'L', 'M' ),
			'profit_kind'  => 'percent',
			'profit_value' => '20',
			'design'       => array(
				'version' => 1,
				'sides'   => array() === $objects ? array() : array( 'front' => $objects ),
			),
		);
	}

	/**
	 * The common fields of an object.
	 *
	 * @param string $type Type.
	 * @return array<string, mixed>
	 */
	private static function base_object( string $type ): array {
		return array(
			'type'    => $type,
			'id'      => 'o-' . $type,
			'x'       => 1000,
			'y'       => 800.5,
			'width'   => 400,
			'height'  => 200,
			'angle'   => 0,
			'scaleX'  => 1,
			'scaleY'  => 1,
			'opacity' => 1,
		);
	}

	/**
	 * A text object.
	 *
	 * @return array<string, mixed>
	 */
	private static function text(): array {
		return array_merge(
			self::base_object( 'text' ),
			array(
				'text'        => 'Hello',
				'font'        => 'Roboto',
				'weight'      => 700,
				'size'        => 120,
				'fill'        => '#FF0000',
				'lineHeight'  => 1.2,
				'charSpacing' => 0,
				'strokeWidth' => 0,
				'evil'        => '<script>',
			)
		);
	}

	/**
	 * An image object.
	 *
	 * @param int $asset Asset.
	 * @return array<string, mixed>
	 */
	private static function image( int $asset ): array {
		return array_merge( self::base_object( 'image' ), array( 'asset' => $asset ) );
	}

	/**
	 * A rectangle.
	 *
	 * @return array<string, mixed>
	 */
	private static function rect(): array {
		return array_merge(
			self::base_object( 'rect' ),
			array(
				'fill'        => '#00ff00',
				'strokeWidth' => 0,
				'radius'      => 8,
			)
		);
	}

	/**
	 * Uploads an image as the current user.
	 *
	 * @param string $png Bytes.
	 */
	private function upload( string $png ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/merchboard/v1/me/designer/uploads' );
		$request->set_file_params( array( 'file' => AlertImagesTest::upload( $png, 'logo.png' ) ) );

		return rest_do_request( $request );
	}

	/**
	 * Dispatches a request with a JSON body.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   JSON body.
	 * @param array<string, mixed> $query  Query parameters.
	 */
	private function call( string $method, string $route, array $body = array(), array $query = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		$request->set_query_params( $query );

		if ( array() !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}

		return rest_do_request( $request );
	}

	/**
	 * What the server sends for a GET: the answer run through
	 * `rest_pre_serve_request` as WP_REST_Server::serve_request() does, the
	 * body itself when a filter sent it, else its JSON.
	 *
	 * @param string $route Route.
	 */
	private function sent( string $route ): string {
		$request  = new WP_REST_Request( 'GET', $route );
		$response = rest_do_request( $request );

		ob_start();
		$served = apply_filters( 'rest_pre_serve_request', false, $response, $request, rest_get_server() );
		$output = (string) ob_get_clean();

		return true === $served ? $output : (string) wp_json_encode( $response->get_data() );
	}

	/**
	 * The data of a 200 answer.
	 *
	 * @param WP_REST_Response $response Answer.
	 * @return array<mixed>
	 */
	private function data( WP_REST_Response $response ): array {
		self::assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		self::assertIsArray( $data );

		return $data;
	}
}
