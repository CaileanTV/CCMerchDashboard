<?php
/**
 * Integration test: the product list's view of products without an SKU.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\WooCommerce;

use MerchBoard\Modules\WooCommerce\Admin\ProductListSkus;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Post;
use WP_Query;

/**
 * ADR-162: a product without an SKU is listed, and one whose variations in the shop lack one.
 */
#[CoversClass( ProductListSkus::class )]
final class ProductListSkusTest extends IntegrationTestCase {

	/**
	 * Posts to delete.
	 *
	 * @var list<int>
	 */
	private array $posts = array();

	protected function tearDown(): void {
		foreach ( $this->posts as $id ) {
			wp_delete_post( $id, true );
		}

		parent::tearDown();
	}

	public function test_products_and_variations_without_an_sku_are_found(): void {
		$list   = new ProductListSkus( $this->wpdb );
		$before = $list->count();

		$none    = $this->add( 'product', 'publish', '' );
		$has     = $this->add( 'product', 'publish', 'CCM1' );
		$lacking = $this->add( 'product', 'draft', 'CCM2' );
		$hidden  = $this->add( 'product', 'publish', 'CCM3' );
		$trashed = $this->add( 'product', 'trash', '' );
		$this->add( 'product_variation', 'publish', 'CCM1_var_01', $has );
		$this->add( 'product_variation', 'publish', 'CCM2_var_01', $lacking );
		$this->add( 'product_variation', 'publish', '', $lacking );
		$this->add( 'product_variation', 'publish', '', $lacking );
		$this->add( 'product_variation', 'private', '', $hidden );

		self::assertSame( $before + 2, $list->count() );

		// The list's own query with the view's condition.
		$query = $this->createStub( WP_Query::class );
		$query->method( 'is_main_query' )->willReturn( true );
		$where = $list->where( '', $query );
		self::assertIsString( $where );
		$ids = implode( ',', array( $none, $has, $lacking, $hidden, $trashed ) );
		self::assertSame( array( (string) $none, (string) $lacking, (string) $trashed ), $this->wpdb->get_col( "SELECT ID FROM {$this->wpdb->posts} WHERE ID IN ({$ids}){$where} ORDER BY ID" ), 'WordPress leaves the trash out itself.' ); // phpcs:ignore WordPress.DB -- Test query with ids made here.
		self::assertSame( 'x', $list->where( 'x' ), 'Another query is left alone.' );

		$post = get_post( $lacking );
		self::assertInstanceOf( WP_Post::class, $post );
		$states = $list->states( array(), $post );
		self::assertIsArray( $states );
		self::assertStringContainsString( '2', (string) ( $states['merchboard_no_sku'] ?? '' ) );
		self::assertSame( array(), $list->states( array(), get_post( $has ) ) );
	}

	/**
	 * A product or variation.
	 *
	 * @param string $type   Post type.
	 * @param string $status Status.
	 * @param string $sku    SKU ('' as WooCommerce may store it).
	 * @param int    $parent_id Parent.
	 */
	private function add( string $type, string $status, string $sku, int $parent_id = 0 ): int {
		$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => 'Tee', 'post_parent' => $parent_id ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short fixture.
		self::assertGreaterThan( 0, $id );
		update_post_meta( $id, '_sku', $sku );
		$this->posts[] = $id;

		return $id;
	}
}
