<?php
/**
 * Hides the products of a creator who is off the website, and brings them back.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\WooCommerce\GoLive;

use Closure;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\NamedLock;
use MerchBoard\Core\Lifecycle\Uninstaller;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\ProtectedProductMeta;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\WooCommerce\JobQueue;
use WP_Post;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 92 (ADR-156). The creator's state decides, never the caller: sync()
 * makes the shop match it and can be run any number of times.
 *
 * - Not live: every published or scheduled product linked to the creator, and
 *   every collection with only the creator's designs, becomes a draft. The
 *   mark HIDDEN_KEY (`<creator id>:<status before>`) remembers it.
 * - Live: only marked products come back, with the status they had. One that
 *   got another status, was linked to another creator or was taken out of the
 *   shop meanwhile (the designer removes the mark) is left alone.
 *
 * The first products are done at once, the rest by background jobs. A product
 * of a creator who is off the website that is published in any way (WordPress,
 * an import, a schedule, a design applied meanwhile) is hidden again.
 */
final class CreatorShopVisibility {

	public const HOOK = 'merchboard_creator_shop_visibility';

	public const HIDDEN_KEY = Uninstaller::OFFLINE_META;

	/**
	 * Seconds one run works.
	 */
	private const SECONDS = 10;

	/**
	 * Runs after a failed one before it is given up (and logged).
	 */
	private const ATTEMPTS = 5;

	/**
	 * Statuses that are, or will be, in the shop.
	 */
	private const SHOWN = array( 'publish', 'future' );

	/**
	 * Constructor.
	 *
	 * @phpstan-param Closure(int): list<int> $collections
	 *
	 * @param wpdb              $wpdb        Database.
	 * @param CreatorRepository $creators    Creators.
	 * @param JobQueue          $queue       Background jobs.
	 * @param NamedLock         $lock        One run per creator.
	 * @param Closure           $collections Every collection with only the creator's designs.
	 * @param Logger            $logger      Technical log.
	 */
	public function __construct( private wpdb $wpdb, private CreatorRepository $creators, private JobQueue $queue, private NamedLock $lock, private Closure $collections, private Logger $logger ) {
	}

	/**
	 * Makes the shop match whether the creator is live.
	 *
	 * @param mixed $creator_id Creator.
	 * @param mixed $attempt    Failed runs before this one.
	 */
	public function sync( mixed $creator_id, mixed $attempt = 0 ): void {
		$creator_id = is_numeric( $creator_id ) ? (int) $creator_id : 0;
		$attempt    = is_numeric( $attempt ) ? (int) $attempt : 0;

		if ( $creator_id < 1 ) {
			return;
		}

		$name = 'merchboard_visibility:' . $creator_id;
		$held = $this->lock->acquire( $name );

		// Another run may work from the state before: this one follows it. Without named locks the last try runs anyway.
		if ( ! $held && $attempt + 1 < self::ATTEMPTS ) {
			$this->enqueue( $creator_id, $attempt + 1, self::SECONDS + 5 );

			return;
		}

		try {
			$this->work( $creator_id, $attempt );
		} finally {
			if ( $held ) {
				$this->lock->release( $name );
			}
		}
	}

	/**
	 * One run, under the creator's lock.
	 *
	 * @param int $creator_id Creator.
	 * @param int $attempt    Failed runs before this one.
	 */
	private function work( int $creator_id, int $attempt ): void {
		$until  = time() + self::SECONDS;
		$failed = 0;

		try {
			$creator = $this->creators->find( $creator_id );

			if ( null === $creator || $creator->is_deleted() ) {
				return;
			}

			$live = $creator->is_live();

			foreach ( $live ? $this->hidden( $creator_id ) : $this->shown( $creator_id ) as $product_id ) {
				if ( time() >= $until ) {
					$this->enqueue( $creator_id, $attempt, 0 );

					return;
				}

				$failed += ( $live ? $this->show( $creator_id, $product_id ) : $this->hide( $creator_id, $product_id ) ) ? 0 : 1;
			}
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The products of a creator could not be read to hide or show them.', array_merge( $e->context(), array( 'creator_id' => $creator_id ) ) );
			$failed = 1;
		}

		if ( $failed < 1 ) {
			return;
		}

		$this->logger->error(
			'Products of a creator could not be hidden or shown in the shop.',
			array(
				'creator_id' => $creator_id,
				'products'   => $failed,
				'attempt'    => $attempt,
			)
		);

		if ( $attempt + 1 < self::ATTEMPTS ) {
			$this->enqueue( $creator_id, $attempt + 1, MINUTE_IN_SECONDS * ( $attempt + 1 ) );
		}
	}

	/**
	 * `transition_post_status`: a product of a creator who is off the website
	 * was published, so the shop is brought in line again by a job (after the
	 * request that published it is done).
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post.
	 */
	public function published( mixed $new_status, mixed $old_status = '', mixed $post = null ): void {
		if ( $new_status === $old_status || ! in_array( $new_status, self::SHOWN, true ) || ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return;
		}

		$link       = get_post_meta( $post->ID, ProtectedProductMeta::LINK_KEY, true );
		$creator_id = is_numeric( $link ) ? (int) $link : 0;

		try {
			if ( $creator_id > 0 && false === $this->creators->find( $creator_id )?->is_live() ) {
				$this->enqueue( $creator_id, 0, 0 );
			}
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The creator of a published product could not be read.', array_merge( $e->context(), array( 'product_id' => $post->ID ) ) );
		}
	}

	/**
	 * `woocommerce_duplicate_product_exclude_meta`: a copy is no hidden product.
	 *
	 * @param mixed $keys Meta keys left out of a copy.
	 * @return mixed
	 */
	public function not_copied( mixed $keys ): mixed {
		return is_array( $keys ) ? array_merge( $keys, array( self::HIDDEN_KEY ) ) : $keys;
	}

	/**
	 * How many of the creator's products and collections are in the shop now.
	 *
	 * @param int $creator_id Creator.
	 * @throws DatabaseException When they cannot be read.
	 */
	public function count( int $creator_id ): int {
		return count( $this->shown( $creator_id ) );
	}

	/**
	 * The creator's products in the shop, then their collections.
	 *
	 * @param int $creator_id Creator.
	 * @return list<int>
	 * @throws DatabaseException When they cannot be read.
	 */
	private function shown( int $creator_id ): array {
		$wpdb     = $this->wpdb;
		$products = $this->ids( $wpdb->prepare( 'SELECT DISTINCT p.ID FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s AND p.post_status IN ( %s, %s ) ORDER BY p.ID', $wpdb->postmeta, $wpdb->posts, ProtectedProductMeta::LINK_KEY, (string) $creator_id, 'product', self::SHOWN[0], self::SHOWN[1] ) );

		foreach ( ( $this->collections )( $creator_id ) as $id ) {
			if ( ! in_array( $id, $products, true ) && in_array( get_post_status( $id ), self::SHOWN, true ) ) {
				$products[] = $id;
			}
		}

		return $products;
	}

	/**
	 * The products hidden with the creator.
	 *
	 * @param int $creator_id Creator.
	 * @return list<int>
	 * @throws DatabaseException When they cannot be read.
	 */
	private function hidden( int $creator_id ): array {
		$wpdb = $this->wpdb;

		return $this->ids( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE meta_key = %s AND meta_value IN ( %s, %s ) ORDER BY post_id', $wpdb->postmeta, self::HIDDEN_KEY, $creator_id . ':' . self::SHOWN[0], $creator_id . ':' . self::SHOWN[1] ) );
	}

	/**
	 * Hides a product: the mark first, so an interrupted run never leaves a
	 * draft that would not come back.
	 *
	 * @param int $creator_id Creator.
	 * @param int $product_id Product.
	 * @return bool Whether it is hidden.
	 */
	private function hide( int $creator_id, int $product_id ): bool {
		clean_post_cache( $product_id );
		$status = get_post_status( $product_id );

		if ( ! in_array( $status, self::SHOWN, true ) ) {
			return true;
		}

		update_post_meta( $product_id, self::HIDDEN_KEY, $creator_id . ':' . $status );

		return self::set_status( $product_id, 'draft' );
	}

	/**
	 * Brings a hidden product back when it still is as it was left.
	 *
	 * @param int $creator_id Creator.
	 * @param int $product_id Product.
	 * @return bool Whether it is done.
	 */
	private function show( int $creator_id, int $product_id ): bool {
		clean_post_cache( $product_id );
		$mark   = get_post_meta( $product_id, self::HIDDEN_KEY, true );
		$status = is_string( $mark ) ? substr( $mark, strlen( $creator_id . ':' ) ) : '';
		$link   = get_post_meta( $product_id, ProtectedProductMeta::LINK_KEY, true );
		// A collection has no link; a product must still be the creator's.
		$own = is_numeric( $link ) ? (int) $link === $creator_id : in_array( $product_id, ( $this->collections )( $creator_id ), true );

		if ( $own && 'draft' === get_post_status( $product_id ) && in_array( $status, self::SHOWN, true ) && ! self::set_status( $product_id, $status ) ) {
			return false;
		}

		delete_post_meta( $product_id, self::HIDDEN_KEY );

		return true;
	}

	/**
	 * Changes only the status. A job has no user, so WordPress would run the
	 * unchanged description through its filter for untrusted authors: the
	 * filters are off meanwhile.
	 *
	 * @param int    $product_id Product.
	 * @param string $status     Status.
	 */
	private static function set_status( int $product_id, string $status ): bool {
		$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );

		if ( $filtered ) {
			kses_remove_filters();
		}

		try {
			$saved = wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => $status,
				),
				true
			);
		} finally {
			if ( $filtered ) {
				kses_init_filters();
			}
		}

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}

		return is_int( $saved );
	}

	/**
	 * Queues a run.
	 *
	 * @param int $creator_id Creator.
	 * @param int $attempt    Failed runs so far.
	 * @param int $delay      Seconds to wait.
	 */
	private function enqueue( int $creator_id, int $attempt, int $delay ): void {
		if ( ! $this->queue->enqueue( self::HOOK, array( $creator_id, $attempt ), $delay ) ) {
			$this->logger->error( 'Hiding or showing the products of a creator could not be queued.', array( 'creator_id' => $creator_id ) );
		}
	}

	/**
	 * Ids of a query.
	 *
	 * @param string|null $sql Prepared query.
	 * @return list<int>
	 * @throws DatabaseException When it fails.
	 */
	private function ids( ?string $sql ): array {
		$wpdb = $this->wpdb;
		$ids  = null === $sql ? array() : $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared by the caller; the state right now.

		if ( null === $sql || '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the products of a creator.' );
		}

		return array_map( 'intval', $ids );
	}
}
