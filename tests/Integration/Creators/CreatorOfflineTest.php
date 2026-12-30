<?php
/**
 * Integration tests of taking a creator off the website and back (ADR-156).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\Creators;

use Closure;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\NamedLock;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\ProtectedProductMeta;
use MerchBoard\Modules\Community\Gifting\Gift;
use MerchBoard\Modules\Community\Gifting\GiftRepository;
use MerchBoard\Modules\Creators\Admin\CreatorOfflineSection;
use MerchBoard\Modules\Creators\Agreement\Agreement;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorMetaStore;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\Creators\GoLive\GoLiveException;
use MerchBoard\Modules\Creators\GoLive\GoLiveRepository;
use MerchBoard\Modules\Creators\GoLive\GoLiveRequests;
use MerchBoard\Modules\Creators\GoLive\GoLiveShop;
use MerchBoard\Modules\Creators\GoLive\NullGoLiveShop;
use MerchBoard\Modules\Creators\Signup\FrontGroup;
use MerchBoard\Modules\WooCommerce\CreatorCategoryRepository;
use MerchBoard\Modules\WooCommerce\GoLive\CreatorShopVisibility;
use MerchBoard\Modules\WooCommerce\GoLive\OfflineCreators;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use MerchBoard\Tests\Integration\Support\ProductPosts;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An administrator takes a live creator off the website: their products
 * become drafts and their category disappears for customers; back again only
 * what was in the shop returns. Open prizes stop it.
 */
#[CoversClass( GoLiveRequests::class )]
#[CoversClass( CreatorOfflineSection::class )]
#[CoversClass( CreatorShopVisibility::class )]
#[CoversClass( OfflineCreators::class )]
#[CoversClass( GiftRepository::class )]
final class CreatorOfflineTest extends IntegrationTestCase {

	private Creator $creator;

	private ProductPosts $posts;

	private FakeJobQueue $queue;

	/**
	 * Open prizes the filter answers with.
	 *
	 * @var array<string, int>
	 */
	private array $open = array();

	private ?Closure $prizes = null;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		unset( $GLOBALS['current_screen'] ); // The shop's lists are the front end's (CI seed 1798630419).
		wp_set_current_user( 1 );
		register_taxonomy( 'product_cat', 'product', array( 'hierarchical' => true ) );
		$this->posts   = new ProductPosts( $this->wpdb );
		$this->queue   = new FakeJobQueue();
		$this->creator = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $this->create_user( 'offline' ) );
		$this->prizes  = fn(): array => $this->open;
		add_filter( GoLiveRequests::OPEN_PRIZES, $this->prizes, 99 );
	}

	protected function tearDown(): void {
		if ( null !== $this->prizes ) {
			remove_filter( GoLiveRequests::OPEN_PRIZES, $this->prizes, 99 );
		}

		foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'ids', 'get' => 'all' ) ) as $term_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short query.
			wp_delete_term( (int) $term_id, 'product_cat' );
		}

		unregister_taxonomy( 'product_cat' );
		$this->posts->remove_all();
		parent::tearDown();
	}

	public function test_a_creator_is_taken_off_and_put_back(): void {
		$service = $this->requests();
		$off     = did_action( GoLiveRequests::TAKEN_OFFLINE );
		$back    = did_action( GoLiveRequests::WENT_LIVE );

		$service->take_offline( $this->creator->id, ' As agreed. ' );

		self::assertFalse( $this->now()->is_live() );
		self::assertTrue( $this->now()->is_active(), 'The dashboard and payouts stay open.' );
		self::assertSame( 'As agreed.', $service->status( $this->now() )['offline']['note'] ?? null );
		self::assertSame( $off + 1, did_action( GoLiveRequests::TAKEN_OFFLINE ) );
		self::assertContains( 'account_taken_offline', array_column( $this->rows( Tables::NOTIFICATIONS ), 'type' ) );
		$this->refused( GoLiveException::ALREADY_OFFLINE, fn() => $service->take_offline( $this->creator->id, '' ) );

		$service->bring_back( $this->creator->id );

		self::assertTrue( $this->now()->is_live() );
		self::assertNull( $service->offline( $this->creator->id ) );
		self::assertSame( $back + 1, did_action( GoLiveRequests::WENT_LIVE ) );
		self::assertSame( array( 'creator_taken_offline', 'creator_back_online' ), array_values( array_intersect( array_column( $this->rows( Tables::AUDIT_LOG ), 'action' ), array( 'creator_taken_offline', 'creator_back_online' ) ) ) );
		self::assertStringNotContainsString( 'As agreed', (string) wp_json_encode( $this->rows( Tables::AUDIT_LOG ) ), 'The note is never in the log.' );
		$this->refused( GoLiveException::ALREADY_LIVE, fn() => $service->bring_back( $this->creator->id ) );
	}

	public function test_what_stops_it(): void {
		$service    = $this->requests();
		$this->open = array( 'giveaways' => 1 );
		$this->refused( GoLiveException::PRIZES_OPEN, fn() => $service->take_offline( $this->creator->id, '' ) );
		$this->open = array();
		$this->refused( GoLiveException::NOTE_TOO_LONG, fn() => $service->take_offline( $this->creator->id, str_repeat( 'a', 501 ) ) );
		$this->refused( GoLiveException::NOT_FOUND, fn() => $service->take_offline( 999999, '' ) );
		self::assertTrue( $this->now()->is_live(), 'Nothing changed.' );

		// A giveaway that begins between the check and the change.
		$calls = 0;
		$late  = static function () use ( &$calls ): array {
			return array( 'giveaways' => ++$calls > 1 ? 1 : 0 );
		};
		add_filter( GoLiveRequests::OPEN_PRIZES, $late, 100 );
		$this->refused( GoLiveException::PRIZES_OPEN, fn() => $service->take_offline( $this->creator->id, '' ) );
		remove_filter( GoLiveRequests::OPEN_PRIZES, $late, 100 );
		self::assertTrue( $this->now()->is_live(), 'The creator is put back.' );
		self::assertNull( $service->offline( $this->creator->id ) );

		$service->take_offline( $this->creator->id, '' );
		$this->service( CreatorService::class )->set_status( $this->creator->id, CreatorStatus::Inactive );
		$this->refused( GoLiveException::INACTIVE, fn() => $service->bring_back( $this->creator->id ) );

		wp_set_current_user( (int) $this->creator->user_id );
		$this->refused( GoLiveException::NOT_AUTHORIZED, fn() => $service->bring_back( $this->creator->id ) );
		$this->refused( GoLiveException::NOT_AUTHORIZED, fn() => $service->take_offline( $this->creator->id, '' ) );
	}

	public function test_a_request_to_come_back_is_approved_without_a_category_or_markup(): void {
		$service = $this->requests();
		$service->take_offline( $this->creator->id, '' );
		$service->request( $this->now(), $this->creator->user_id );
		$pending = ( new GoLiveRepository( $this->wpdb ) )->pending_for( $this->creator->id );
		self::assertNotNull( $pending );

		self::assertSame( GoLiveRequests::PROVISIONED, $service->approve( $pending['id'], '', '', FrontGroup::CREATOR ), 'The shop is not asked: everything is there.' );
		self::assertTrue( $this->now()->is_live() );
		self::assertNull( $service->offline( $this->creator->id ) );
		self::assertNull( ( new GoLiveRepository( $this->wpdb ) )->pending_for( $this->creator->id ) );
	}

	public function test_the_administrator_puts_back_a_creator_whose_request_waits(): void {
		$service = $this->requests();
		$service->take_offline( $this->creator->id, '' );
		$service->request( $this->now(), $this->creator->user_id );
		$service->bring_back( $this->creator->id );

		self::assertTrue( $this->now()->is_live() );
		self::assertSame( GoLiveRepository::APPROVED, ( new GoLiveRepository( $this->wpdb ) )->latest_for( $this->creator->id )['status'] ?? null );
	}

	public function test_only_products_that_were_in_the_shop_come_back(): void {
		$own   = (string) $this->creator->id;
		$shown = $this->posts->add( 'Tee', 'publish', array( $own ) );
		$draft = $this->posts->add( 'Old draft', 'draft', array( $own ) );
		$other = $this->posts->add( 'Other tee', 'publish', array( (string) ( $this->creator->id + 1 ) ) );
		$moved = $this->posts->add( 'Moved', 'publish', array( $own ) );
		$taken = $this->posts->add( 'Taken out', 'publish', array( $own ) );
		$group = $this->posts->add( 'Collection', 'publish', array() );
		$sync  = $this->visibility( array( $group ) );

		self::assertSame( 4, $sync->count( $this->creator->id ) );
		$this->requests()->take_offline( $this->creator->id, '' );
		$sync->sync( $this->creator->id );
		$sync->sync( $this->creator->id );

		self::assertSame( array( 'draft', 'draft', 'publish', 'draft', 'draft', 'draft' ), $this->statuses( $shown, $draft, $other, $moved, $taken, $group ) );
		self::assertSame( 0, $sync->count( $this->creator->id ) );

		// Meanwhile one goes to another creator and one is taken out on purpose (the designer removes the mark).
		$this->wpdb->update( $this->wpdb->postmeta, array( 'meta_value' => (string) ( $this->creator->id + 1 ) ), array( 'post_id' => $moved, 'meta_key' => ProtectedProductMeta::LINK_KEY ) ); // phpcs:ignore WordPress.DB.SlowDBQuery, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test data.
		delete_post_meta( $taken, CreatorShopVisibility::HIDDEN_KEY );

		$this->requests()->bring_back( $this->creator->id );
		$sync->sync( $this->creator->id );

		self::assertSame( array( 'publish', 'draft', 'publish', 'draft', 'draft', 'publish' ), $this->statuses( $shown, $draft, $other, $moved, $taken, $group ) );
		self::assertSame( '', get_post_meta( $shown, CreatorShopVisibility::HIDDEN_KEY, true ), 'The mark is gone.' );
		self::assertSame( '', get_post_meta( $moved, CreatorShopVisibility::HIDDEN_KEY, true ) );
	}

	public function test_a_product_published_while_the_creator_is_off_is_hidden_again(): void {
		$product = $this->posts->add( 'Tee', 'draft', array( (string) $this->creator->id ) );
		$post    = get_post( $product );
		$sync    = $this->visibility();

		$sync->published( 'publish', 'draft', $post );
		self::assertSame( array(), $this->queue->queued, 'Nothing for a live creator.' );

		$this->requests()->take_offline( $this->creator->id, '' );
		$sync->published( 'publish', 'draft', $post );
		self::assertSame( array( CreatorShopVisibility::HOOK ), array_column( $this->queue->queued, 'hook' ) );
	}

	public function test_customers_do_not_see_the_category_but_its_products_keep_it(): void {
		$own   = $this->term( 'Nova shop' );
		$child = $this->term( 'Nova hoodies', $own );
		$other = $this->term( 'Other shop' );
		( new CreatorCategoryRepository( $this->wpdb ) )->insert( $own, $this->creator->id, null );
		$product = $this->posts->add( 'Tee', 'publish', array( (string) $this->creator->id ) );
		wp_set_object_terms( $product, array( $own ), 'product_cat' );

		$front = new OfflineCreators( $this->wpdb, $this->service( Logger::class ) );
		add_filter( 'terms_clauses', array( $front, 'without_categories' ), 10, 3 );

		try {
			self::assertEqualsCanonicalizing( array( $own, $child, $other ), $this->listed() );
			$this->requests()->take_offline( $this->creator->id, '' );
			$front->forget();

			self::assertSame( array( $other ), $this->listed(), 'With its subcategories.' );
			self::assertSame( array( $own ), wp_get_object_terms( $product, 'product_cat', array( 'fields' => 'ids' ) ), 'Stored results are never filtered.' );
			self::assertNotNull( $front->redirect_url( get_term( $own, 'product_cat' ) ) );
			self::assertNull( $front->redirect_url( get_term( $other, 'product_cat' ) ) );

			$this->requests()->bring_back( $this->creator->id );
			$front->forget();
			self::assertEqualsCanonicalizing( array( $own, $child, $other ), $this->listed() );
			self::assertNull( $front->redirect_url( get_term( $own, 'product_cat' ) ) );
		} finally {
			remove_filter( 'terms_clauses', array( $front, 'without_categories' ), 10 );
		}
	}

	public function test_gifts_somebody_waits_for_are_counted(): void {
		$gifts  = new GiftRepository( $this->wpdb, $this->service( Transaction::class ) );
		$coupon = $this->posts->add( 'gave-1', 'publish', array(), 'shop_coupon' );
		$gift   = $gifts->create( $this->creator->id, 501, 11, '100.0000', '0.0000', 'DKK', null );
		self::assertInstanceOf( Gift::class, $gift );

		self::assertSame( 1, $gifts->count_unsettled( $this->creator->id ), 'Not drawn yet.' );
		self::assertTrue( $gifts->return_to_buyer( $gift->id, Gift::WAITING, $coupon ) );
		self::assertSame( 1, $gifts->count_unsettled( $this->creator->id ), 'The code is not used.' );

		wp_update_post(
			array(
				'ID'          => $coupon,
				'post_status' => 'trash',
			)
		);
		self::assertSame( 0, $gifts->count_unsettled( $this->creator->id ), 'The administrator ended the code.' );

		wp_update_post(
			array(
				'ID'          => $coupon,
				'post_status' => 'publish',
			)
		);
		self::assertTrue( $gifts->used_in( $gift->id, 502 ) );
		self::assertSame( 0, $gifts->count_unsettled( $this->creator->id ), 'The code is used.' );
	}

	public function test_the_section_shows_what_stops_it_and_the_way_back(): void {
		$section    = new CreatorOfflineSection( $this->requests(), $this->service( Logger::class ) );
		$this->open = array( 'gifts' => 2 );
		$blocked    = $this->render( $section );
		self::assertStringContainsString( '2 Twitch gifts are not drawn', $blocked );
		self::assertStringNotContainsString( '<form', $blocked );

		$this->open = array();
		self::assertStringContainsString( 'value="offline"', $this->render( $section ) );

		$input = array(
			'creator_id' => (string) $this->creator->id,
			'_wpnonce'   => wp_create_nonce( CreatorOfflineSection::nonce_action( $this->creator->id ) ),
			'decision'   => 'offline',
			'note'       => '<b>Bye</b>',
		);
		self::assertStringContainsString( CreatorOfflineSection::RESULT_ARG . '=offline', $section->process( $input ) );
		$html = $this->render( $section );
		self::assertStringContainsString( 'value="online"', $html );
		self::assertStringContainsString( 'Bye', $html );
		self::assertStringNotContainsString( '<b>Bye', $html );
		self::assertStringContainsString( CreatorOfflineSection::RESULT_ARG . '=online', $section->process( array( 'decision' => 'online' ) + $input ) );
		self::assertTrue( $this->now()->is_live() );
	}

	private function requests(): GoLiveRequests {
		return new GoLiveRequests( new GoLiveRepository( $this->wpdb ), new CreatorRepository( $this->wpdb ), $this->service( Agreement::class ), static fn(): GoLiveShop => new NullGoLiveShop(), $this->service( AuditTrail::class ), $this->service( Transaction::class ), $this->service( CreatorMetaStore::class ) );
	}

	/**
	 * The service with these collections of the creator.
	 *
	 * @phpstan-param list<int> $collections
	 *
	 * @param array $collections Collections.
	 */
	private function visibility( array $collections = array() ): CreatorShopVisibility {
		return new CreatorShopVisibility( $this->wpdb, new CreatorRepository( $this->wpdb ), $this->queue, new NamedLock( $this->wpdb ), static fn(): array => $collections, $this->service( Logger::class ) );
	}

	private function now(): Creator {
		$creator = ( new CreatorRepository( $this->wpdb ) )->find( $this->creator->id );
		self::assertInstanceOf( Creator::class, $creator );

		return $creator;
	}

	private function render( CreatorOfflineSection $section ): string {
		ob_start();
		$section->render( $this->now() );

		return (string) ob_get_clean();
	}

	/**
	 * Post statuses, read fresh.
	 *
	 * @param int ...$ids Posts.
	 * @return list<string>
	 */
	private function statuses( int ...$ids ): array {
		return array_values(
			array_map(
				static function ( int $id ): string {
					clean_post_cache( $id );

					return (string) get_post_status( $id );
				},
				$ids
			)
		);
	}

	private function term( string $name, int $parent_id = 0 ): int {
		$term = wp_insert_term( $name, 'product_cat', array( 'parent' => max( 0, $parent_id ) ) );
		self::assertIsArray( $term );

		return (int) $term['term_id'];
	}

	/**
	 * The categories a customer's list has.
	 *
	 * @return list<int>
	 */
	private function listed(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		self::assertIsArray( $terms );

		return array_map( 'intval', $terms );
	}

	/**
	 * Asserts that work is refused with a reason.
	 *
	 * @param string  $reason Reason.
	 * @param Closure $work   Work.
	 */
	private function refused( string $reason, Closure $work ): void {
		try {
			$work();
			self::fail( 'Expected a refusal: ' . $reason );
		} catch ( GoLiveException $e ) {
			self::assertSame( $reason, $e->reason() );
		}
	}
}
