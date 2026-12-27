<?php
/**
 * What customers do not see or use of the creators who are off the website.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\WooCommerce\GoLive;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Logging\Logger;
use WC_Cart;
use WC_Coupon;
use WC_Discounts;
use WP_Post;
use WP_Term;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 92 (ADR-156). Decided on every request from the creators' state, so
 * nothing has to be written on the category or the coupon and both are
 * themselves again the moment the creator is back:
 *
 * - The creator's category and its subcategories are left out of the lists of
 *   product categories customers see, and of the classic menus; their pages
 *   redirect to the shop (302, as it may come back).
 * - The creator's discount code is refused in a cart. Orders keep it.
 *
 * Only lists are filtered: never the categories of a product, a lookup of one
 * term or WordPress' own hierarchy, as their results are stored. Nor
 * wp-admin, cron, WP-CLI or a REST request of somebody who manages categories.
 */
final class OfflineCreators {

	private const TAXONOMY = 'product_cat';

	/**
	 * Hidden term ids of this request.
	 *
	 * @var list<int>|null
	 */
	private ?array $terms = null;

	/**
	 * Constructor.
	 *
	 * @param wpdb   $wpdb   Database.
	 * @param Logger $logger Technical log.
	 */
	public function __construct( private wpdb $wpdb, private Logger $logger ) {
	}

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_filter( 'terms_clauses', array( $this, 'without_categories' ), 10, 3 );
		add_filter( 'wp_get_nav_menu_items', array( $this, 'without_menu_items' ) );
		add_action( 'template_redirect', array( $this, 'redirect' ), 5 );
		add_filter( 'woocommerce_coupon_is_valid', array( $this, 'coupon' ), 20, 3 );
		add_action( 'merchboard_creator_went_live', array( $this, 'forget' ), 1 );
		add_action( 'merchboard_creator_taken_offline', array( $this, 'forget' ), 1 );
	}

	/**
	 * A creator changed in this request.
	 */
	public function forget(): void {
		$this->terms = null;
	}

	/**
	 * `terms_clauses`: leaves the hidden categories out of a list.
	 *
	 * @param mixed $clauses    SQL clauses.
	 * @param mixed $taxonomies Taxonomies asked for.
	 * @param mixed $args       WP_Term_Query arguments.
	 * @return mixed
	 */
	public function without_categories( mixed $clauses, mixed $taxonomies = array(), mixed $args = array() ): mixed {
		if ( ! is_array( $clauses ) || ! is_string( $clauses['where'] ?? null ) || ! is_array( $args ) || ! in_array( self::TAXONOMY, (array) $taxonomies, true ) ) {
			return $clauses;
		}

		// A product's own categories, and WordPress' hierarchy and single lookups ("get all"): their results are stored.
		if ( ! empty( $args['object_ids'] ) || 'all' === ( $args['get'] ?? '' ) || ! self::for_customers() ) {
			return $clauses;
		}

		$terms = $this->terms();

		if ( array() !== $terms ) {
			$clauses['where'] .= ' AND t.term_id NOT IN (' . implode( ',', $terms ) . ')';
		}

		return $clauses;
	}

	/**
	 * `wp_get_nav_menu_items`: leaves links to a hidden category out.
	 *
	 * @param mixed $items Menu items.
	 * @return mixed
	 */
	public function without_menu_items( mixed $items ): mixed {
		if ( ! is_array( $items ) || ! self::for_customers() ) {
			return $items;
		}

		$terms = $this->terms();

		return array() === $terms ? $items : array_values(
			array_filter(
				$items,
				static fn( mixed $item ): bool => ! $item instanceof WP_Post || self::TAXONOMY !== ( $item->object ?? '' ) || ! in_array( (int) ( $item->object_id ?? 0 ), $terms, true )
			)
		);
	}

	/**
	 * `template_redirect`: a hidden category's page leads to the shop.
	 */
	public function redirect(): void {
		$url = $this->redirect_url( is_tax( self::TAXONOMY ) ? get_queried_object() : null );

		if ( null !== $url ) {
			nocache_headers();
			wp_safe_redirect( $url, 302 );
			exit;
		}
	}

	/**
	 * Where the page of a category leads, or null when it is shown.
	 *
	 * @param mixed $term The queried category.
	 */
	public function redirect_url( mixed $term ): ?string {
		if ( ! $term instanceof WP_Term || self::TAXONOMY !== $term->taxonomy || ! in_array( $term->term_id, $this->terms(), true ) ) {
			return null;
		}

		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';

		return '' !== $shop ? $shop : home_url( '/' );
	}

	/**
	 * `woocommerce_coupon_is_valid`: the code of a creator who is off the
	 * website is refused in a cart; an order that has it keeps it.
	 *
	 * @param mixed $valid     Valid so far.
	 * @param mixed $coupon    WC_Coupon.
	 * @param mixed $discounts WC_Discounts of a cart or an order.
	 * @return mixed
	 */
	public function coupon( mixed $valid, mixed $coupon = null, mixed $discounts = null ): mixed {
		if ( ! $valid || ! $coupon instanceof WC_Coupon || ! $discounts instanceof WC_Discounts || ! $discounts->get_object() instanceof WC_Cart ) {
			return $valid;
		}

		return $this->paused( (string) $coupon->get_code() ) ? false : $valid;
	}

	/**
	 * Whether a code is the active code of a creator who is off the website.
	 *
	 * @param string $code Coupon code.
	 */
	private function paused( string $code ): bool {
		if ( '' === $code ) {
			return false;
		}

		$wpdb  = $this->wpdb;
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT c.id FROM %i k INNER JOIN %i c ON c.id = k.creator_id WHERE k.active_code = %s AND c.awaiting_live = 1', Tables::name( $wpdb, Tables::CREATOR_CODES ), Tables::name( $wpdb, Tables::CREATORS ), $code ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; the state right now.

		if ( '' !== $wpdb->last_error ) {
			$this->logger->error( 'The creator of a discount code could not be read.' );
		}

		return null !== $found;
	}

	/**
	 * The categories of the creators who are not live, with their
	 * subcategories. A failed read hides nothing and is logged.
	 *
	 * @return list<int>
	 */
	private function terms(): array {
		if ( null !== $this->terms ) {
			return $this->terms;
		}

		// Set first: reading the subcategories lists categories itself.
		$this->terms = array();
		$wpdb        = $this->wpdb;
		$mapped      = $wpdb->get_col( $wpdb->prepare( 'SELECT m.term_id FROM %i m INNER JOIN %i c ON c.id = m.creator_id WHERE c.awaiting_live = 1', Tables::name( $wpdb, Tables::CREATOR_CATEGORIES ), Tables::name( $wpdb, Tables::CREATORS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, read once per request.

		if ( '' !== $wpdb->last_error ) {
			$this->logger->error( 'The categories of the creators who are off the website could not be read.' );

			return array();
		}

		$terms = array();

		foreach ( $mapped as $term_id ) {
			$children = get_term_children( (int) $term_id, self::TAXONOMY );
			$terms    = array_merge( $terms, array( (int) $term_id ), is_array( $children ) ? array_map( 'intval', $children ) : array() );
		}

		$this->terms = array_values( array_unique( $terms ) );

		return $this->terms;
	}

	/**
	 * Whether this request builds something customers see.
	 */
	private static function for_customers(): bool {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && constant( 'WP_CLI' ) ) ) {
			return false;
		}

		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return ! current_user_can( 'manage_product_terms' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce' capability for product categories.
		}

		return ! is_admin();
	}
}
