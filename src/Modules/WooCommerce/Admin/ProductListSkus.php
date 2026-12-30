<?php
/**
 * "Without SKU" in WooCommerce's product list.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\WooCommerce\Admin;

use WP_Post;
use WP_Query;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-162: a view beside "All" and "Published" on Products → All Products
 * with the products that have no SKU, or have variations in the shop without
 * one; there each product says how many. Every product, not only the
 * designer's. Read only.
 */
final class ProductListSkus {

	/**
	 * GET parameter of the view.
	 */
	public const ARG = 'merchboard_sku';

	private const MISSING = 'missing';

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb Database.
	 */
	public function __construct( private wpdb $wpdb ) {
	}

	/**
	 * Waits for the product list screen.
	 */
	public function register(): void {
		add_action( 'current_screen', array( $this, 'on_screen' ) );
	}

	/**
	 * Adds the view, and its filter when it is chosen.
	 */
	public function on_screen(): void {
		$screen = get_current_screen();

		if ( null === $screen || 'edit-product' !== $screen->id || ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce' capability for its product list.
			return;
		}

		add_filter( 'views_edit-product', array( $this, 'views' ) );

		if ( self::chosen() ) {
			add_filter( 'posts_where', array( $this, 'where' ), 10, 2 );
			add_filter( 'display_post_states', array( $this, 'states' ), 10, 2 );
		}
	}

	/**
	 * `views_edit-product`: adds the view with its count.
	 *
	 * @param mixed $views Links by key.
	 * @return mixed
	 */
	public function views( mixed $views ): mixed {
		if ( ! is_array( $views ) ) {
			return $views;
		}

		$views['merchboard_no_sku'] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( admin_url( 'edit.php?post_type=product&' . self::ARG . '=' . self::MISSING ) ),
			self::chosen() ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Without SKU', 'merchboard' ),
			esc_html( number_format_i18n( $this->count() ) )
		);

		return $views;
	}

	/**
	 * `posts_where`: limits the list to the products without an SKU.
	 *
	 * @param mixed $where The query's conditions.
	 * @param mixed $query The query.
	 * @return mixed
	 */
	public function where( mixed $where, mixed $query = null ): mixed {
		return is_string( $where ) && $query instanceof WP_Query && $query->is_main_query() ? $where . ' AND ' . $this->condition() : $where;
	}

	/**
	 * `display_post_states`: how many variations lack one, when the product has its own.
	 *
	 * @param mixed $states States by key.
	 * @param mixed $post   The product.
	 * @return mixed
	 */
	public function states( mixed $states, mixed $post = null ): mixed {
		if ( ! is_array( $states ) || ! $post instanceof WP_Post ) {
			return $states;
		}

		$wpdb  = $this->wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i v WHERE v.post_parent = %d AND v.post_type = 'product_variation' AND v.post_status = 'publish' AND NOT EXISTS ( SELECT 1 FROM %i s WHERE s.post_id = v.ID AND s.meta_key = '_sku' AND s.meta_value <> '' )", $wpdb->posts, $post->ID, $wpdb->postmeta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One count per product shown in this view.

		if ( $count > 0 ) {
			/* translators: %s: number of variations. */
			$states['merchboard_no_sku'] = esc_html( sprintf( _n( '%s variation without SKU', '%s variations without SKU', $count, 'merchboard' ), number_format_i18n( $count ) ) );
		}

		return $states;
	}

	/**
	 * How many products the view shows.
	 */
	public function count(): int {
		$wpdb = $this->wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = 'product' AND post_status NOT IN ( 'trash', 'auto-draft' ) AND ", $wpdb->posts ) . $this->condition() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The condition has only table names; read on the product list.
	}

	/**
	 * SQL: a product without an SKU, or with a variation in the shop without one.
	 */
	private function condition(): string {
		$wpdb = $this->wpdb;

		return (string) $wpdb->prepare(
			"( NOT EXISTS ( SELECT 1 FROM %i mb_s WHERE mb_s.post_id = %i.ID AND mb_s.meta_key = '_sku' AND mb_s.meta_value <> '' ) OR EXISTS ( SELECT 1 FROM %i mb_v WHERE mb_v.post_parent = %i.ID AND mb_v.post_type = 'product_variation' AND mb_v.post_status = 'publish' AND NOT EXISTS ( SELECT 1 FROM %i mb_vs WHERE mb_vs.post_id = mb_v.ID AND mb_vs.meta_key = '_sku' AND mb_vs.meta_value <> '' ) ) )",
			$wpdb->postmeta,
			$wpdb->posts,
			$wpdb->posts,
			$wpdb->posts,
			$wpdb->postmeta
		);
	}

	/**
	 * Whether the view is chosen.
	 */
	private static function chosen(): bool {
		return isset( $_GET[ self::ARG ] ) && self::MISSING === $_GET[ self::ARG ]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view, compared with one fixed value.
	}
}
