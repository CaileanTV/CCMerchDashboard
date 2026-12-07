<?php
/**
 * The weight of designer products after their base product's weight
 * changed, and the one-off weights from the rules.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 71 (the owner's choice 2026-12-07: a weight per base product).
 *
 * A change of a base product's weight reaches every designer product of the
 * base product that is in the shop, one Action Scheduler job
 * (`merchboard_designer_weight`) per product under the same named lock as
 * the repricing and the apply pipeline, as the product tags (ADR-100). The
 * weight is written on the product and every variation only through
 * WooCommerceDesignerWriter on the guard's proof; legacy products are never
 * touched. A failure is logged and tried again twice after ten minutes.
 *
 * Once after the update, and again when the administrator changes the
 * rules, the job `merchboard_designer_weights` gives every base product
 * without a weight the weight of the rules, 20 at a time
 * (BaseProductService::fill_weights(), audited there); those no rule fits
 * keep none. It never throws.
 */
class DesignerWeightSync {

	public const HOOK = 'merchboard_designer_weight';

	public const FILL_HOOK = 'merchboard_designer_weights';

	/**
	 * Whether the base products got their weights from the rules (an
	 * autoloaded option, read on every admin page).
	 */
	public const OPTION = 'merchboard_designer_weights_filled';

	private const FILL_BATCH = 20;

	private const LOCK = 'merchboard_designer_product_';

	private const ATTEMPTS = 3;

	private const RETRY_DELAY = 600;

	/**
	 * Products to update at the end of this request (no queue).
	 *
	 * @var list<int>
	 */
	private array $at_shutdown = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb     Database (the named lock).
	 * @param DesignerProductRepository $products Designer products.
	 * @param BaseProductRepository     $bases    Base products.
	 * @param BaseProductService        $service  Base products' weights from the rules.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param WooCommerceDesignerWriter $writer   The only writer of designer products.
	 * @param JobQueue                  $queue    Job queue.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private BaseProductService $service,
		private DesignerProductGuard $guard,
		private WooCommerceDesignerWriter $writer,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Whether the base products still wait for their weights from the rules.
	 */
	public static function due(): bool {
		return 1 !== (int) get_option( self::OPTION, 0 );
	}

	/**
	 * Queues the weights from the rules (`admin_init` after the update)
	 * unless they are queued or done; never throws.
	 */
	public function start(): void {
		if ( ! self::due() || ! $this->queue->available() || $this->queue->has_any( self::FILL_HOOK ) ) {
			return;
		}

		$this->queue->enqueue( self::FILL_HOOK, array( 0 ) );
	}

	/**
	 * After the rules changed: the base products without a weight get the new
	 * rules' weight; never throws.
	 */
	public function rules_changed(): void {
		update_option( self::OPTION, 0, true );

		// Review 2.13.0: a chain still running has passed some base products
		// with the old rules, so it starts again from the first one.
		if ( $this->queue->available() ) {
			$this->queue->cancel_all( self::FILL_HOOK );
		}

		$this->start();
	}

	/**
	 * Gives the base products after an id their weight from the rules and
	 * queues the next ones (the job); never throws.
	 *
	 * @param mixed $after The last base product done.
	 */
	public function fill( mixed $after = 0 ): void {
		$after = is_numeric( $after ) ? max( 0, (int) $after ) : 0;

		try {
			$last = $this->service->fill_weights( $after, self::FILL_BATCH );
		} catch ( Throwable $e ) {
			$this->logger->error( 'The base products could not get their weights from the rules.', array( 'exception' => $e::class ) );
			$this->queue->enqueue( self::FILL_HOOK, array( $after ), self::RETRY_DELAY );

			return;
		}

		if ( null !== $last ) {
			$this->queue->enqueue( self::FILL_HOOK, array( $last ) );

			return;
		}

		update_option( self::OPTION, 1, true );
	}

	/**
	 * Queues a job for every product in the shop of a base product
	 * (`merchboard_designer_base_weight_changed`); never throws.
	 *
	 * @param mixed $base_id Base product.
	 */
	public function base_changed( mixed $base_id ): void {
		try {
			$ids = is_numeric( $base_id ) ? $this->products->in_shop_of_base( (int) $base_id, true ) : array();
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'The designer products of a changed weight could not be read.', $e->context() );

			return;
		}

		foreach ( $ids as $id ) {
			$this->schedule( $id );
		}
	}

	/**
	 * Queues the job of one product, or updates it at the end of the request
	 * without a queue.
	 *
	 * @param int $product_id Designer product.
	 * @param int $attempt    Attempt (1 for the first).
	 * @param int $delay      Seconds to wait.
	 */
	public function schedule( int $product_id, int $attempt = 1, int $delay = 0 ): void {
		if ( $this->queue->available() && $this->queue->enqueue( self::HOOK, array( $product_id, $attempt ), $delay ) ) {
			return;
		}

		if ( array() === $this->at_shutdown ) {
			add_action( 'shutdown', array( $this, 'run_pending' ) );
		}

		$this->at_shutdown[] = $product_id;
	}

	/**
	 * Updates the products of this request that had no queue.
	 */
	public function run_pending(): void {
		$ids               = $this->at_shutdown;
		$this->at_shutdown = array();

		foreach ( $ids as $id ) {
			$this->run( $id, self::ATTEMPTS );
		}
	}

	/**
	 * Gives one product its base product's weight (the job); never throws.
	 *
	 * @param mixed $product_id Designer product.
	 * @param mixed $attempt    Attempt.
	 */
	public function run( mixed $product_id, mixed $attempt = 1 ): void {
		$id      = is_numeric( $product_id ) ? (int) $product_id : 0;
		$attempt = is_numeric( $attempt ) ? max( 1, (int) $attempt ) : 1;
		$wpdb    = $this->wpdb;

		if ( $id < 1 ) {
			return;
		}

		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		if ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) {
			// Another job holds the product: try again a little later.
			$this->schedule( $id, $attempt, 30 );

			return;
		}

		try {
			$this->sync( $id );
		} catch ( Throwable $e ) {
			$this->failed( $id, $attempt, $e );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
		}
	}

	/**
	 * Writes the base product's weight on a product in the shop.
	 *
	 * @param int $id Designer product.
	 * @throws DatabaseException When it cannot be read or saved.
	 */
	private function sync( int $id ): void {
		$product = $this->products->product( $id );

		if ( null === $product || DesignerProductRepository::LIVE !== $product['status'] ) {
			return;
		}

		$base  = $this->bases->find( (int) $product['base_id'] );
		$proof = $this->guard->for_row( $id );

		if ( null === $base || BaseProduct::RETIRED === $base->status || null === $proof ) {
			return;
		}

		$this->writer->set_weight( $proof, $base->weight_grams );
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
			'A designer product could not get its weight.',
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
