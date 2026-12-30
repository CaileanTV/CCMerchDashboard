<?php
/**
 * Old links to a creator's product category.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\WooCommerce;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use WP_Term;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-161: when the slug of a category mapped to a creator changes (an
 * approved name, or the administrator in WooCommerce), the old one is kept in
 * term meta, and its address leads to the category's new one. Only an address
 * nothing else answers is redirected, so a new category with the old slug wins.
 */
final class CategoryLinks {

	/**
	 * Term meta: a former slug, one row each.
	 */
	public const META = '_merchboard_old_slug';

	/**
	 * Slugs before the update that is running, by term id.
	 *
	 * @var array<int, string>
	 */
	private array $before = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb       Database.
	 * @param CreatorCategoryRepository $categories Creator ↔ category mappings.
	 * @param Logger                    $logger     Technical log.
	 */
	public function __construct( private wpdb $wpdb, private CreatorCategoryRepository $categories, private Logger $logger ) {
	}

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'edit_terms', array( $this, 'remember' ), 10, 2 );
		add_action( 'edited_' . CreatorCategoryService::TAXONOMY, array( $this, 'keep' ) );
		add_action( 'template_redirect', array( $this, 'redirect' ), 5 );
	}

	/**
	 * `edit_terms`: a term is about to be updated.
	 *
	 * @param mixed $term_id  Term id.
	 * @param mixed $taxonomy Taxonomy.
	 */
	public function remember( mixed $term_id, mixed $taxonomy = '' ): void {
		$term = CreatorCategoryService::TAXONOMY === $taxonomy && is_numeric( $term_id ) ? get_term( (int) $term_id, CreatorCategoryService::TAXONOMY ) : null;

		if ( $term instanceof WP_Term ) {
			$this->before[ $term->term_id ] = $term->slug;
		}
	}

	/**
	 * `edited_product_cat`: keeps the old slug when it changed.
	 *
	 * @param mixed $term_id Term id.
	 */
	public function keep( mixed $term_id ): void {
		$term_id = is_numeric( $term_id ) ? (int) $term_id : 0;
		$old     = $this->before[ $term_id ] ?? '';
		unset( $this->before[ $term_id ] );

		$term = '' === $old ? null : get_term( $term_id, CreatorCategoryService::TAXONOMY );

		if ( ! $term instanceof WP_Term || $old === $term->slug ) {
			return;
		}

		try {
			if ( null === $this->categories->find( $term_id ) ) {
				return;
			}
		} catch ( DatabaseException ) {
			$this->logger->error( 'The old link of a product category could not be kept.', array( 'term_id' => $term_id ) );

			return;
		}

		// The slug in use is no old one, and the latest is stored last.
		delete_term_meta( $term_id, self::META, $term->slug );
		delete_term_meta( $term_id, self::META, $old );
		add_term_meta( $term_id, self::META, $old );
	}

	/**
	 * `template_redirect`: an old address leads to the new one. 301, so search
	 * engines follow; not kept by browsers, as a name can be changed back.
	 */
	public function redirect(): void {
		$slug = is_404() ? get_query_var( CreatorCategoryService::TAXONOMY ) : '';
		$url  = is_string( $slug ) && '' !== $slug ? $this->redirect_url( $slug ) : null;

		if ( null === $url ) {
			return;
		}

		// Campaign parameters and the like go with it.
		$query = array_diff_key( wp_unslash( $_GET ), array_flip( array( CreatorCategoryService::TAXONOMY, 'taxonomy', 'term', 'paged' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public link; encoded below and only sent back to the same site.

		nocache_headers();
		wp_safe_redirect( array() === $query ? $url : add_query_arg( urlencode_deep( $query ), $url ), 301 );
		exit;
	}

	/**
	 * Where an old category address leads, or null.
	 *
	 * @param string $slug The slug asked for, also with its parents' (`creators/nova`).
	 */
	public function redirect_url( string $slug ): ?string {
		$slug = sanitize_title( wp_basename( $slug ) );

		if ( '' === $slug ) {
			return null;
		}

		$wpdb    = $this->wpdb;
		$term_id = $wpdb->get_var( $wpdb->prepare( 'SELECT m.term_id FROM %i m INNER JOIN %i t ON t.term_id = m.term_id AND t.taxonomy = %s WHERE m.meta_key = %s AND m.meta_value = %s ORDER BY m.meta_id DESC LIMIT 1', $wpdb->termmeta, $wpdb->term_taxonomy, CreatorCategoryService::TAXONOMY, self::META, $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only on a category address that was not found.
		$link    = is_numeric( $term_id ) ? get_term_link( (int) $term_id, CreatorCategoryService::TAXONOMY ) : null;

		return is_string( $link ) ? $link : null;
	}
}
