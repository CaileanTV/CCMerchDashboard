<?php
/**
 * Integration test: a creator category's old links lead to the new one.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\WooCommerce;

use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\Creators\Proposals\ProposalField;
use MerchBoard\Modules\WooCommerce\CategoryLinks;
use MerchBoard\Modules\WooCommerce\CreatorCategoryRepository;
use MerchBoard\Modules\WooCommerce\WooCommerceCategoryProfile;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Term;

/**
 * ADR-161: the slug follows an approved name, and the old address still works.
 */
#[CoversClass( CategoryLinks::class )]
#[CoversClass( WooCommerceCategoryProfile::class )]
final class CategoryLinksTest extends IntegrationTestCase {

	private int $creator;

	private int $term;

	private CategoryLinks $links;

	/**
	 * Terms to delete.
	 *
	 * @var list<int>
	 */
	private array $terms = array();

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		register_taxonomy( 'product_cat', 'product', array( 'hierarchical' => true ) );

		$this->term    = $this->add_term( 'Nova' );
		$this->creator = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $this->create_user( 'links' ) )->id;
		$categories    = new CreatorCategoryRepository( $this->wpdb );
		$categories->insert( $this->term, $this->creator, null );

		$this->links = new CategoryLinks( $this->wpdb, $categories, $this->service( Logger::class ) );
		$this->links->register();
	}

	protected function tearDown(): void {
		remove_action( 'edit_terms', array( $this->links, 'remember' ), 10 );
		remove_action( 'edited_product_cat', array( $this->links, 'keep' ) );
		remove_action( 'template_redirect', array( $this->links, 'redirect' ), 5 );

		foreach ( $this->terms as $term_id ) {
			wp_delete_term( $term_id, 'product_cat' );
		}

		unregister_taxonomy( 'product_cat' );
		parent::tearDown();
	}

	public function test_an_approved_name_changes_the_link_and_the_old_ones_lead_to_it(): void {
		$this->rename( 'Nova Live' );
		$this->rename( 'Stjerneskud' );

		self::assertSame( 'stjerneskud', $this->slug() );
		self::assertSame( array( 'nova', 'nova-live' ), get_term_meta( $this->term, CategoryLinks::META, false ) );
		$link = get_term_link( $this->term, 'product_cat' );
		self::assertSame( array( $link, $link, $link ), array( $this->links->redirect_url( 'nova' ), $this->links->redirect_url( 'nova-live' ), $this->links->redirect_url( 'creators/nova' ) ) );
		self::assertNull( $this->links->redirect_url( 'stjerneskud' ) );
		self::assertNull( $this->links->redirect_url( 'unknown' ) );

		// Back again: the slug in use is no old one.
		$this->rename( 'Nova' );
		self::assertSame( 'nova', $this->slug() );
		self::assertSame( array( 'nova-live', 'stjerneskud' ), get_term_meta( $this->term, CategoryLinks::META, false ) );
	}

	public function test_only_a_new_name_changes_the_link_and_it_is_always_unique(): void {
		$profile = new WooCommerceCategoryProfile( new CreatorCategoryRepository( $this->wpdb ) );
		$profile->apply( $this->creator, ProposalField::Description, 'New story' );
		self::assertSame( 'nova', $this->slug() );

		$this->add_term( 'Taken' );
		$this->rename( 'Taken' );
		self::assertSame( 'taken-2', $this->slug() );
		$this->rename( 'Taken' );
		self::assertSame( 'taken-2', $this->slug(), 'Its own slug is free for it.' );

		$this->rename( '!!!' );
		self::assertSame( 'taken-2', $this->slug(), 'A name without letters or digits gives no link.' );
	}

	public function test_a_slug_changed_in_woocommerce_is_kept_only_for_a_creators_category(): void {
		$other = $this->add_term( 'Hoodies' );
		wp_update_term( $other, 'product_cat', array( 'slug' => 'sweatshirts' ) );
		wp_update_term( $this->term, 'product_cat', array( 'slug' => 'nova-shop' ) );

		self::assertSame( array(), get_term_meta( $other, CategoryLinks::META, false ) );
		self::assertNull( $this->links->redirect_url( 'hoodies' ) );
		self::assertSame( get_term_link( $this->term, 'product_cat' ), $this->links->redirect_url( 'nova' ) );
	}

	/**
	 * Writes an approved name.
	 *
	 * @param string $name Name.
	 */
	private function rename( string $name ): void {
		( new WooCommerceCategoryProfile( new CreatorCategoryRepository( $this->wpdb ) ) )->apply( $this->creator, ProposalField::DisplayName, $name );
	}

	/**
	 * The category's slug now.
	 */
	private function slug(): string {
		$term = get_term( $this->term, 'product_cat' );
		self::assertInstanceOf( WP_Term::class, $term );

		return $term->slug;
	}

	/**
	 * A product category.
	 *
	 * @param string $name Name.
	 */
	private function add_term( string $name ): int {
		$term = wp_insert_term( $name, 'product_cat' );
		self::assertIsArray( $term );
		$this->terms[] = (int) $term['term_id'];

		return (int) $term['term_id'];
	}
}
