<?php
/**
 * Deleting a creator: their product designer data.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner;

use Closure;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorDataCleaner;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Deleting a creator (ADR-076, ADR-080 "Migration/data implications"): the
 * creator's uploaded images and the designer products that never reached
 * the shop (no WooCommerce product) are deleted with their versions and
 * mockup tasks, and so are the files of both (step 30.9). Designer products
 * that are in the shop stay with their versions, so the order history keeps
 * its print files; they are taken out of the shop (a draft again, step
 * 30.10) through the writer. The creator's product wishes and their images
 * go too (phase 75). Idempotent.
 */
class DesignerCreatorCleanup implements CreatorDataCleaner {

	/**
	 * Constructor.
	 *
	 * @param wpdb                    $wpdb      Database.
	 * @param DesignerFiles           $files     Files.
	 * @param Closure(int): bool|null $unpublish Takes a designer product (row id) out of the shop; whether it was in it.
	 */
	public function __construct( private wpdb $wpdb, private DesignerFiles $files, private ?Closure $unpublish = null ) {
	}

	/**
	 * The key in the audit record.
	 */
	public function key(): string {
		return 'designer';
	}

	/**
	 * Nothing to check.
	 *
	 * @param Creator $creator The creator.
	 */
	public function check( Creator $creator ): void {
	}

	/**
	 * Deletes the creator's designer data that never reached the shop.
	 *
	 * @param Creator $creator The creator (inactive).
	 * @return array<string, int>
	 * @throws DatabaseException When it cannot be deleted.
	 */
	public function remove( Creator $creator ): array {
		$products = Tables::name( $this->wpdb, Tables::DESIGNER_PRODUCTS );
		$versions = Tables::name( $this->wpdb, Tables::DESIGNER_VERSIONS );
		$tasks    = Tables::name( $this->wpdb, Tables::DESIGNER_PROVIDER_TASKS );
		$assets   = Tables::name( $this->wpdb, Tables::DESIGNER_ASSETS );
		$wishes   = Tables::name( $this->wpdb, Tables::PRODUCT_WISHES );

		$wpdb    = $this->wpdb;
		$uploads = $wpdb->get_col( $wpdb->prepare( 'SELECT file FROM %i WHERE creator_id = %d', $assets, $creator->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
		$stored  = $wpdb->get_col( $wpdb->prepare( 'SELECT v.files FROM %i v INNER JOIN %i p ON p.id = v.design_product_id WHERE p.creator_id = %d AND p.wc_product_id IS NULL AND v.files IS NOT NULL', $versions, $products, $creator->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.
		// Phase 65: the small pictures of the drafts go with them.
		$previews = $wpdb->get_col( $wpdb->prepare( 'SELECT draft_preview FROM %i WHERE creator_id = %d AND wc_product_id IS NULL AND draft_preview IS NOT NULL', $products, $creator->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
		// Phase 75: the creator's product wishes and their images.
		$images = $wpdb->get_col( $wpdb->prepare( 'SELECT image FROM %i WHERE creator_id = %d AND image IS NOT NULL', $wishes, $creator->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the product designer files of the deleted creator.' );
		}

		$names = array_merge( array_filter( $uploads, 'is_string' ), array_filter( $previews, 'is_string' ), array_filter( $images, 'is_string' ) );

		foreach ( $stored as $json ) {
			$names = array_merge( $names, SubmissionFiles::names( is_string( $json ) ? $json : null ) );
		}

		$counts = array(
			'tasks'       => $this->query( 'DELETE t FROM %i t INNER JOIN %i v ON v.id = t.version_id INNER JOIN %i p ON p.id = v.design_product_id WHERE p.creator_id = %d AND p.wc_product_id IS NULL', $tasks, $versions, $products, $creator->id ),
			'versions'    => $this->query( 'DELETE v FROM %i v INNER JOIN %i p ON p.id = v.design_product_id WHERE p.creator_id = %d AND p.wc_product_id IS NULL', $versions, $products, $creator->id ),
			'products'    => $this->query( 'DELETE FROM %i WHERE creator_id = %d AND wc_product_id IS NULL', $products, $creator->id ),
			'assets'      => $this->query( 'DELETE FROM %i WHERE creator_id = %d', $assets, $creator->id ),
			// Other creators' wishes grouped with one of these stand alone again.
			'grouped'     => $this->query( 'UPDATE %i w INNER JOIN %i own ON own.id = w.group_id SET w.group_id = NULL WHERE own.creator_id = %d', $wishes, $wishes, $creator->id ),
			'wishes'      => $this->query( 'DELETE FROM %i WHERE creator_id = %d', $wishes, $creator->id ),
			// Phase 80 (ADR-142): the base products chosen for the creator.
			'base_access' => $this->query( 'DELETE FROM %i WHERE creator_id = %d', Tables::name( $this->wpdb, Tables::DESIGNER_BASE_CREATORS ), $creator->id ),
		);

		unset( $counts['grouped'] );

		foreach ( $names as $name ) {
			$this->files->delete( $name );
		}

		$counts['files']       = count( $names );
		$counts['unpublished'] = 0;

		$unpublish = $this->unpublish;

		if ( null !== $unpublish ) {
			$shop = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE creator_id = %d AND wc_product_id IS NOT NULL', $products, $creator->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

			foreach ( $shop as $id ) {
				$counts['unpublished'] += $unpublish( (int) $id ) ? 1 : 0;
			}
		}

		return $counts;
	}

	/**
	 * Runs a prepared delete.
	 *
	 * @phpstan-param literal-string $query
	 *
	 * @param string           $query Query with placeholders.
	 * @param string|int|float ...$args Arguments.
	 * @return int Rows deleted.
	 * @throws DatabaseException When it fails.
	 */
	private function query( string $query, string|int|float ...$args ): int {
		$deleted = $this->wpdb->query( (string) $this->wpdb->prepare( $query, ...$args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared right here.

		if ( false === $deleted || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not delete the product designer data of the deleted creator.' );
		}

		return (int) $deleted;
	}
}
