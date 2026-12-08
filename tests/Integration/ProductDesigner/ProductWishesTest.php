<?php
/**
 * The creators' product wishes on a real database (phase 75).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\ProductDesigner\Admin\ProductWishActions;
use MerchBoard\Modules\ProductDesigner\Admin\ProductWishesPage;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\DesignerCreatorCleanup;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Rest\MeWishesController;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishes;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishRepository;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * ADR-135: a creator sends wishes for new blank products (with one private
 * image and an https link, at most five a day) and sees only their own; the
 * administrator answers a group of the same wish at once, every creator of
 * it is told, and a wish being made is made when its base product is
 * activated.
 */
final class ProductWishesTest extends IntegrationTestCase {

	private const ROUTE = '/merchboard/v1/me/designer/wishes';

	/**
	 * Hooks removed in tearDown.
	 *
	 * @var list<array{0: string, 1: callable}>
	 */
	private array $hooks = array();

	/**
	 * The notifications sent: type, creator, data.
	 *
	 * @var list<array{0: string, 1: int, 2: array<string, mixed>}>
	 */
	private array $notified = array();

	private ProductWishes $wishes;

	private BaseProductService $bases;

	private int $base;

	private int $user;

	private int $other;

	private int $creator;

	private int $second;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => true ) ) );

		$files        = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test upload move.
		$repository   = new BaseProductRepository( $this->wpdb );
		$this->bases  = new BaseProductService( $repository, new DesignerAssetRepository( $this->wpdb ), $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
		$this->wishes = new ProductWishes( new ProductWishRepository( $this->wpdb ), $files, $repository, $this->service( AuditTrail::class ), $this->service( Transaction::class ) );
		$this->base   = $this->bases->save(
			null,
			array(
				'name'        => 'Zip Hoodie',
				'description' => '',
				'base_price'  => '299',
				'category_id' => '0',
				'colors'      => 'Black #111111',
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

		$this->user    = $this->create_user( 'wisher-a' );
		$this->other   = $this->create_user( 'wisher-b' );
		$this->creator = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $this->user )->id;
		$this->second  = $this->service( CreatorService::class )->create( 'Orion', CreatorStatus::Active, $this->other )->id;

		$controller = new MeWishesController( $this->service( CreatorContext::class ), $this->wishes, $this->service( Logger::class ) );
		$this->hook( 'rest_api_init', static fn() => $controller->register_routes() );
		$this->hook(
			'merchboard_notify',
			function ( mixed $type, mixed $creator, mixed $data = array() ): void {
				$this->notified[] = array( (string) $type, (int) $creator, is_array( $data ) ? $data : array() );
			}
		);
		$wishes = $this->wishes;
		$this->hook( BaseProductService::ACTIVATED, static fn( mixed $base ) => $wishes->base_activated( (int) $base ) );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server per test.
		rest_get_server();
	}

	protected function tearDown(): void {
		foreach ( $this->hooks as [ $hook, $callback ] ) {
			remove_action( $hook, $callback, 10 );
		}

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false ) ) );
		DesignerFiles::remove_all();
		parent::tearDown();
	}

	public function test_a_creator_sends_a_wish_with_an_image_and_sees_only_their_own(): void {
		wp_set_current_user( $this->user );
		$sent = $this->send( 'Zip hoodie', "Heavy.\nWidth < 50 cm, a print on the back <3", 'https://example.com/hoodie', AlertImagesTest::png( 60, 40 ) );

		self::assertSame( 201, $sent->get_status() );
		$state = $sent->get_data();
		self::assertIsArray( $state );
		self::assertSame( array( true, 5 ), array( $state['available'], $state['limit'] ) );
		self::assertCount( 1, $state['wishes'] );
		self::assertSame(
			array( 'Zip hoodie', "Heavy.\nWidth < 50 cm, a print on the back <3", 'https://example.com/hoodie', true, 'new', null, null ),
			array( $state['wishes'][0]['product_type'], $state['wishes'][0]['description'], $state['wishes'][0]['link'], $state['wishes'][0]['has_image'], $state['wishes'][0]['status'], $state['wishes'][0]['note'], $state['wishes'][0]['product'] )
		);
		self::assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $state['wishes'][0]['created_at'] );
		self::assertArrayNotHasKey( 'image', $state['wishes'][0], 'The file name stays on the server.' );

		$row = $this->wish_rows()[0];
		self::assertNotNull( ( new DesignerFiles() )->path( (string) $row['image'] ), 'The image is a private designer file.' );
		self::assertSame( 'image/png', $row['image_mime'] );
		self::assertSame( array( array( DesignerNotifications::WISH_SUBMITTED, $this->creator, array( 'title' => 'Zip hoodie' ) ) ), $this->notified );
		self::assertSame( 1, $this->audited( AuditAction::DesignerWishSubmitted ) );

		// Another creator sees nothing of it.
		wp_set_current_user( $this->other );
		self::assertSame( array(), $this->data( $this->call( 'GET' ) )['wishes'] );

		// Without the designer the route is not there.
		Settings::save( array_merge( Settings::all(), array( Settings::DESIGNER_ENABLED => false ) ) );
		$off = $this->call( 'GET' );
		self::assertSame( array( 404, 'merchboard_designer_disabled' ), array( $off->get_status(), $off->get_data()['code'] ?? null ) );
	}

	public function test_a_wish_is_refused_without_its_fields_with_a_bad_link_or_over_the_daily_limit(): void {
		wp_set_current_user( $this->user );

		self::assertSame( array( 400, DesignerException::WISH_PRODUCT_TYPE ), $this->refusal( $this->send( '  ', 'A cap.' ) ) );
		self::assertSame( array( 400, DesignerException::WISH_PRODUCT_TYPE ), $this->refusal( $this->send( str_repeat( 'x', 101 ), 'A cap.' ) ) );
		self::assertSame( array( 400, DesignerException::WISH_DESCRIPTION ), $this->refusal( $this->send( 'Cap', '<b></b>' ) ), 'Markup is no description.' );

		foreach ( array( 'http://example.com/cap', 'javascript:alert(1)', 'https://', 'https://example.com/' . str_repeat( 'a', 500 ) ) as $link ) {
			self::assertSame( array( 400, DesignerException::WISH_LINK ), $this->refusal( $this->send( 'Cap', 'A cap.', $link ) ), $link );
		}

		self::assertSame( array( 400, DesignerException::FILE_TYPE ), $this->refusal( $this->send( 'Cap', 'A cap.', '', 'not an image' ) ) );
		self::assertSame( array(), $this->wish_rows(), 'Nothing refused was stored.' );

		for ( $i = 1; $i <= ProductWishes::DAILY_LIMIT; $i++ ) {
			self::assertSame( 201, $this->send( 'Cap ' . $i, 'A cap.' )->get_status() );
		}

		self::assertSame( array( 429, DesignerException::WISH_LIMIT ), $this->refusal( $this->send( 'Cap 6', 'A cap.' ) ) );
		self::assertFalse( $this->data( $this->call( 'GET' ) )['available'] );

		// The limit is per creator and per 24 hours.
		wp_set_current_user( $this->other );
		self::assertSame( 201, $this->send( 'Mug', 'A mug.' )->get_status() );
		$this->wpdb->query( (string) $this->wpdb->prepare( 'UPDATE %i SET created_at = %s WHERE creator_id = %d', Tables::name( $this->wpdb, Tables::PRODUCT_WISHES ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS - 60 ), $this->creator ) );
		wp_set_current_user( $this->user );
		self::assertTrue( $this->data( $this->call( 'GET' ) )['available'] );
	}

	public function test_the_administrator_answers_a_group_once_and_every_creator_is_told(): void {
		$first  = $this->wish( $this->user, 'Zip hoodie' );
		$second = $this->wish( $this->other, 'Hoodie with zip' );
		wp_set_current_user( 1 );
		$this->notified = array();

		$this->wishes->group( $second, $first );

		try {
			$this->wishes->group( $first, $second );
			self::fail( 'Already one group.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::WISH_GROUP, $e->reason() );
		}

		self::assertSame( array(), $this->notified, 'Both are new: nothing to tell.' );

		// The form: capability, nonce, then the answer for the whole group.
		$actions = new ProductWishActions( $this->wishes, $this->service( Logger::class ) );
		$url     = $actions->process(
			array(
				'action'   => ProductWishActions::ANSWER,
				'wish'     => (string) $second,
				'_wpnonce' => wp_create_nonce( ProductWishActions::nonce_action( ProductWishActions::ANSWER, $second ) ),
				'status'   => ProductWishes::CONSIDERING,
				'note'     => 'We are looking for a supplier.',
				'base_id'  => '0',
			)
		);

		self::assertStringContainsString( ProductWishesPage::RESULT_ARG . '=answered', $url );
		self::assertSame( array( ProductWishes::CONSIDERING, ProductWishes::CONSIDERING ), array_column( $this->wish_rows(), 'status' ) );
		self::assertSame( array( $this->creator, $this->second ), array_column( $this->notified, 1 ) );
		self::assertSame( array( DesignerNotifications::WISH_ANSWERED ), array_values( array_unique( array_column( $this->notified, 0 ) ) ) );
		self::assertSame( array( 'title' => 'Zip hoodie', 'status' => 'Being considered', 'note' => 'We are looking for a supplier.' ), $this->notifications()[0][2] ?? null ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// The creator sees our answer, not the other creator's wish.
		wp_set_current_user( $this->other );
		$own = $this->data( $this->call( 'GET' ) )['wishes'];
		self::assertSame( array( array( 'Hoodie with zip', 'considering', 'We are looking for a supplier.' ) ), array_map( static fn( array $wish ): array => array( $wish['product_type'], $wish['status'], $wish['note'] ), $own ) );

		// The same answer again tells no one; taking one out leaves it its answer.
		wp_set_current_user( 1 );
		$this->notified = array();
		$this->wishes->answer( $first, ProductWishes::CONSIDERING, 'We are looking for a supplier.', 0 );
		self::assertSame( array(), $this->notified );
		$this->wishes->ungroup( $second );
		self::assertSame( array( null, null ), array_column( $this->wish_rows(), 'group_id' ) );

		// A wish joining a group takes its answer, and its creator is told.
		$third = $this->wish( $this->other, 'Zipped hoodie' );
		wp_set_current_user( 1 );
		$this->notified = array();
		$this->wishes->group( $third, $first );
		self::assertSame( ProductWishes::CONSIDERING, $this->wish_rows()[2]['status'] );
		self::assertSame( array( array( DesignerNotifications::WISH_ANSWERED, $this->second ) ), array_map( static fn( array $sent ): array => array( $sent[0], $sent[1] ), $this->notified ) );

		// A creator may not answer.
		wp_set_current_user( $this->user );

		try {
			$this->wishes->answer( $first, ProductWishes::DONE, '', 0 );
			self::fail( 'Not an administrator.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_AUTHORIZED, $e->reason() );
		}
	}

	public function test_a_wish_being_made_is_made_when_its_base_product_is_activated(): void {
		$wish = $this->wish( $this->user, 'Zip hoodie' );
		wp_set_current_user( 1 );
		$this->notified = array();

		// The base product is a draft: the wish is being made.
		$this->wishes->answer( $wish, ProductWishes::DONE, 'Coming soon.', $this->base );
		self::assertSame( array( ProductWishes::MAKING, (string) $this->base ), array( $this->wish_rows()[0]['status'], (string) $this->wish_rows()[0]['base_id'] ) );
		self::assertSame( array( DesignerNotifications::WISH_ANSWERED ), array_column( $this->notified, 0 ) );

		$this->notified = array();
		$this->bases->set_active( $this->base, true );

		self::assertSame( ProductWishes::DONE, $this->wish_rows()[0]['status'] );
		self::assertNotNull( $this->wish_rows()[0]['done_at'] );
		self::assertSame( array( array( DesignerNotifications::WISH_MADE, $this->creator, array( 'title' => 'Zip hoodie', 'product' => 'Zip Hoodie', 'note' => 'Coming soon.' ) ) ), $this->notified ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// The creator sees it made, with the product's name.
		wp_set_current_user( $this->user );
		self::assertSame( array( 'done', 'Zip Hoodie' ), array( $this->data( $this->call( 'GET' ) )['wishes'][0]['status'], $this->data( $this->call( 'GET' ) )['wishes'][0]['product'] ) );

		// A wish linked to an active base product is made at once.
		$later = $this->wish( $this->other, 'Hoodie' );
		wp_set_current_user( 1 );
		$this->notified = array();
		$this->wishes->answer( $later, ProductWishes::MAKING, '', $this->base );
		self::assertSame( ProductWishes::DONE, $this->wish_rows()[1]['status'] );
		self::assertSame( array( DesignerNotifications::WISH_MADE ), array_column( $this->notified, 0 ) );

		// A new note on a made wish is an answer, not "made" again.
		$this->notified = array();
		$this->wishes->answer( $later, ProductWishes::DONE, 'Now in black too.', $this->base );
		self::assertSame( array( array( DesignerNotifications::WISH_ANSWERED, 'Made', 'Now in black too.' ) ), array_map( static fn( array $sent ): array => array( $sent[0], $sent[2]['status'] ?? null, $sent[2]['note'] ?? null ), $this->notifications() ) );

		// Made needs a base product.
		try {
			$this->wishes->answer( $later, ProductWishes::DONE, '', 0 );
			self::fail( 'Made without a base product.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::WISH_BASE, $e->reason() );
		}

		// A base product that is no longer active is not shown to the creator.
		$this->bases->set_active( $this->base, false );
		wp_set_current_user( $this->other );
		self::assertSame( array( 'done', null ), array( $this->data( $this->call( 'GET' ) )['wishes'][0]['status'], $this->data( $this->call( 'GET' ) )['wishes'][0]['product'] ) );
	}

	public function test_the_tab_lists_every_wish_and_sends_an_image_only_to_the_administrator(): void {
		$wish = $this->wish( $this->user, 'Zip hoodie', AlertImagesTest::png( 30, 20 ) );
		$this->wish( $this->other, 'Phone case' );
		wp_set_current_user( 1 );

		$page = new ProductWishesPage( new ProductWishRepository( $this->wpdb ), new BaseProductRepository( $this->wpdb ), $this->service( CreatorRepository::class ), $this->service( Logger::class ) );
		self::assertSame( 2, $page->approval_tab()->waiting(), 'Two wishes wait for an answer.' );

		ob_start();
		$page->render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Zip hoodie', $html );
		self::assertStringContainsString( 'Phone case', $html );
		self::assertStringContainsString( 'Nova', $html );
		self::assertStringContainsString( 'Orion', $html );
		self::assertStringContainsString( 'action=' . ProductWishActions::IMAGE, html_entity_decode( $html ) );

		$actions = new ProductWishActions( $this->wishes, $this->service( Logger::class ) );
		$nonce   = wp_create_nonce( ProductWishActions::nonce_action( ProductWishActions::IMAGE, $wish ) );
		$image   = $actions->image(
			array(
				'wish'     => (string) $wish,
				'_wpnonce' => $nonce,
			)
		);

		self::assertSame( array( 200, 'image/png', 'nosniff', 'private, no-store' ), array( $image['status'], $image['headers']['Content-Type'] ?? null, $image['headers']['X-Content-Type-Options'] ?? null, $image['headers']['Cache-Control'] ?? null ) );
		self::assertSame( "\x89PNG", substr( $image['body'], 0, 4 ) );
		self::assertSame(
			403,
			$actions->image(
				array(
					'wish'     => (string) $wish,
					'_wpnonce' => 'bad',
				)
			)['status']
		);

		wp_set_current_user( $this->user );
		self::assertSame(
			403,
			$actions->image(
				array(
					'wish'     => (string) $wish,
					'_wpnonce' => $nonce,
				)
			)['status'],
			'Not to a creator.'
		);
	}

	public function test_deleting_a_creator_deletes_their_wishes_and_images(): void {
		$own    = $this->wish( $this->user, 'Zip hoodie', AlertImagesTest::png( 30, 20 ) );
		$theirs = $this->wish( $this->other, 'Hoodie with zip' );
		wp_set_current_user( 1 );
		$this->wishes->group( $theirs, $own );
		$file = (string) $this->wish_rows()[0]['image'];

		$creator = $this->service( CreatorRepository::class )->find( $this->creator );
		self::assertNotNull( $creator );
		$counts = ( new DesignerCreatorCleanup( $this->wpdb, new DesignerFiles() ) )->remove( $creator );

		self::assertSame( 1, $counts['wishes'] );
		self::assertNull( ( new DesignerFiles() )->path( $file ), 'The image is deleted.' );
		self::assertSame( array( array( (string) $theirs, null ) ), array_map( static fn( array $row ): array => array( (string) $row['id'], $row['group_id'] ), $this->wish_rows() ), 'The other creator\'s wish stands alone.' );
	}

	/**
	 * A wish sent through the REST route as a user.
	 *
	 * @param int         $user  User.
	 * @param string      $type  Kind of product.
	 * @param string|null $image PNG bytes.
	 * @return int The wish.
	 */
	private function wish( int $user, string $type, ?string $image = null ): int {
		wp_set_current_user( $user );
		$sent = $this->send( $type, 'A wish.', '', $image );
		self::assertSame( 201, $sent->get_status() );

		return (int) max( 0, ...array_column( $this->wish_rows(), 'id' ) );
	}

	/**
	 * Sends a wish as a multipart form.
	 *
	 * @param string      $type        Kind of product.
	 * @param string      $description Description.
	 * @param string      $link        Link.
	 * @param string|null $image       Image bytes.
	 */
	private function send( string $type, string $description, string $link = '', ?string $image = null ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params(
			array(
				'product_type' => $type,
				'description'  => $description,
				'link'         => $link,
			)
		);

		if ( null !== $image ) {
			$request->set_file_params( array( 'file' => AlertImagesTest::upload( $image, 'wish.png' ) ) );
		}

		return rest_do_request( $request );
	}

	/**
	 * A request without a body.
	 *
	 * @param string $method Method.
	 */
	private function call( string $method ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( $method, self::ROUTE ) );
	}

	/**
	 * A 200 answer's data.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array<string, mixed>
	 */
	private function data( WP_REST_Response $response ): array {
		self::assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		self::assertIsArray( $data );

		return $data;
	}

	/**
	 * Status and reason of a refusal.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array{0: int, 1: mixed}
	 */
	private function refusal( WP_REST_Response $response ): array {
		return array( $response->get_status(), $response->get_data()['data']['reason'] ?? null );
	}

	/**
	 * The notifications sent so far (the hook fills them).
	 *
	 * @return list<array{0: string, 1: int, 2: array<string, mixed>}>
	 */
	private function notifications(): array {
		return $this->notified;
	}

	/**
	 * The wishes' rows, oldest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function wish_rows(): array {
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', Tables::name( $this->wpdb, Tables::PRODUCT_WISHES ) ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many audit records of an action.
	 *
	 * @param AuditAction $action Action.
	 */
	private function audited( AuditAction $action ): int {
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE action = %s', Tables::name( $this->wpdb, Tables::AUDIT_LOG ), $action->value ) );
	}

	/**
	 * Adds a hook that tearDown removes.
	 *
	 * @param string   $hook     Hook.
	 * @param callable $callback Callback.
	 */
	private function hook( string $hook, callable $callback ): void {
		add_action( $hook, $callback, 10, 3 );
		$this->hooks[] = array( $hook, $callback );
	}
}
