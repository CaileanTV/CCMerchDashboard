<?php
/**
 * The variations of designer products after their base product's variants changed.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Step 79.3 (ADR-139): when a Prodigi base product's production locations
 * change, every designer product of it that is in the shop writes its live
 * version's variations again, one Action Scheduler job
 * (`merchboard_designer_variants`) per product under the same named lock as
 * the apply pipeline, the repricing and the weight. The writer offers only
 * the pairs the base product allows now (DesignerVariations::pairs()):
 * variations switched off are hidden (private), never deleted, and those
 * switched on again are shown. Thousands of variations are written in
 * portions (WooCommerceDesignerWriter::BATCH), each in a job of its own.
 * Legacy products are never touched. A failure is logged and tried again
 * twice after ten minutes. It never throws.
 */
class DesignerVariantSync {

	public const HOOK = 'merchboard_designer_variants';

	private const LOCK = 'merchboard_designer_product_';

	private const ATTEMPTS = 3;

	private const RETRY_DELAY = 600;

	/**
	 * Seconds before the next portion of a product's variations.
	 */
	private const PORTION_DELAY = 5;

	/**
	 * Products to write at the end of this request (no queue).
	 *
	 * @var list<int>
	 */
	private array $at_shutdown = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb     Database (the named lock).
	 * @param DesignerProductRepository $products Designer products.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param DesignerApply             $apply    Writes a live version's variations.
	 * @param JobQueue                  $queue    Job queue.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private DesignerProductGuard $guard,
		private DesignerApply $apply,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Queues a job for every live product of a base product
	 * (`merchboard_designer_base_variants_changed`); never throws.
	 *
	 * @param mixed $base_id Base product.
	 */
	public function base_changed( mixed $base_id ): void {
		try {
			$ids = is_numeric( $base_id ) ? $this->products->in_shop_of_base( (int) $base_id, true ) : array();
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The designer products of changed variants could not be read.', $e->context() );

			return;
		}

		foreach ( $ids as $id ) {
			$this->schedule( $id );
		}
	}

	/**
	 * Queues the job of one product, or writes it at the end of the request
	 * without a queue.
	 *
	 * @param int $product_id Designer product.
	 * @param int $attempt    Attempt (1 for the first).
	 * @param int $delay      Seconds to wait.
	 * @param int $round      Portions written so far (DesignerApply::ROUNDS).
	 */
	public function schedule( int $product_id, int $attempt = 1, int $delay = 0, int $round = 0 ): void {
		if ( $this->queue->available() && $this->queue->enqueue( self::HOOK, 0 === $round ? array( $product_id, $attempt ) : array( $product_id, $attempt, $round ), $delay ) ) {
			return;
		}

		if ( array() === $this->at_shutdown ) {
			add_action( 'shutdown', array( $this, 'run_pending' ) );
		}

		$this->at_shutdown[] = $product_id;
	}

	/**
	 * Writes the products of this request that had no queue: all of their
	 * variations at once.
	 */
	public function run_pending(): void {
		$ids               = $this->at_shutdown;
		$this->at_shutdown = array();

		foreach ( $ids as $id ) {
			$this->run( $id, self::ATTEMPTS, false );
		}
	}

	/**
	 * Writes one product's variations (the job); never throws.
	 *
	 * After DesignerApply::ROUNDS portions the rest is written at once, so a
	 * product is never queued again for ever (review of phase 79).
	 *
	 * @param mixed $product_id Designer product.
	 * @param mixed $attempt    Attempt.
	 * @param bool  $portions   Whether to write a portion per run (in a queue).
	 * @param mixed $round      Portions written so far.
	 */
	public function run( mixed $product_id, mixed $attempt = 1, bool $portions = true, mixed $round = 0 ): void {
		$id      = is_numeric( $product_id ) ? (int) $product_id : 0;
		$attempt = is_numeric( $attempt ) ? max( 1, (int) $attempt ) : 1;
		$round   = is_numeric( $round ) ? max( 0, (int) $round ) : 0;
		$wpdb    = $this->wpdb;

		if ( $id < 1 ) {
			return;
		}

		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		if ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) {
			// Another job holds the product: try again a little later.
			$this->schedule( $id, $attempt, 30, $round );

			return;
		}

		try {
			if ( ! $this->write( $id, $portions && $round < DesignerApply::ROUNDS ) ) {
				$this->schedule( $id, 1, self::PORTION_DELAY, $round + 1 );
			}
		} catch ( Throwable $e ) {
			$this->failed( $id, $attempt, $e );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
		}
	}

	/**
	 * Writes the live version's variations of a product in the shop.
	 *
	 * @param int  $id       Designer product.
	 * @param bool $portions Whether to write a portion only.
	 * @return bool Whether all are written; false: run again.
	 * @throws DesignerException When it cannot be written.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	private function write( int $id, bool $portions ): bool {
		$product = $this->products->product( $id );

		if ( null === $product || DesignerProductRepository::LIVE !== $product['status'] ) {
			return true;
		}

		$live  = $this->products->live( $id );
		$proof = $this->guard->for_row( $id );

		if ( null === $live || null === $proof ) {
			return true;
		}

		return $this->apply->write_variations( $live, $proof, $portions );
	}

	/**
	 * Logs a failure and tries again later.
	 *
	 * @param int       $id      Designer product.
	 * @param int       $attempt Attempt.
	 * @param Throwable $e       Cause.
	 */
	private function failed( int $id, int $attempt, Throwable $e ): void {
		$this->logger->error(
			'A designer product could not show or hide its variations.',
			array_merge(
				$e instanceof DatabaseException ? $e->context() : array(),
				array(
					'design_product_id' => $id,
					'attempt'           => $attempt,
					'exception'         => $e::class,
					'reason'            => $e instanceof DesignerException ? $e->reason() : 'error',
				)
			)
		);

		if ( $attempt < self::ATTEMPTS ) {
			$this->schedule( $id, $attempt + 1, self::RETRY_DELAY );
		}
	}
}
