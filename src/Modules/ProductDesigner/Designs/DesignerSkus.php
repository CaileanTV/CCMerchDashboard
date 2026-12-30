<?php
/**
 * SKUs for the designer products made before Merch Dashboard gave them one.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\JobQueue;
use MerchBoard\Modules\WooCommerce\ProductSkus;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-162: once, while "Easy Auto SKU Generator for WooCommerce" is active,
 * the products in the shop without an SKU, and their variations, get one. A
 * product takes as many runs as its variations need, and one that another
 * job holds is tried again a little later. One that fails is logged and
 * skipped. An SKU that exists is never changed, so a chain that stopped
 * starts again from the first at the next admin page. It never throws.
 */
class DesignerSkus {

	public const HOOK = 'merchboard_designer_skus';

	/**
	 * Whether it has run (an option, autoloaded as it is read on every admin page).
	 */
	public const OPTION = 'merchboard_designer_skus_filled';

	private const BATCH = 20;

	private const RETRY_DELAY = 60;

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository $products Designer products.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param WooCommerceDesignerWriter $writer   The only writer of designer products.
	 * @param JobQueue                  $queue    Job queue.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private DesignerProductRepository $products,
		private DesignerProductGuard $guard,
		private WooCommerceDesignerWriter $writer,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Whether products may still be without an SKU the plugin's settings can give.
	 */
	public static function due(): bool {
		return 1 !== (int) get_option( self::OPTION, 0 ) && ProductSkus::active();
	}

	/**
	 * Queues the job (`admin_init`) unless it is queued or done; never throws.
	 */
	public function start(): void {
		if ( self::due() && $this->queue->available() && ! $this->queue->has_any( self::HOOK ) ) {
			$this->queue->enqueue( self::HOOK, array( 0 ) );
		}
	}

	/**
	 * Fills the products after an id and queues the next ones (the job);
	 * never throws.
	 *
	 * @param mixed $after The last product done.
	 */
	public function run( mixed $after = 0 ): void {
		// The plugin was switched off meanwhile: from the start when it is back.
		if ( ! self::due() ) {
			return;
		}

		$after = is_numeric( $after ) ? max( 0, (int) $after ) : 0;

		try {
			$rows = $this->products->name_batch( $after, self::BATCH );
		} catch ( Throwable $e ) {
			$this->logger->error( 'The designer products could not be read for their SKUs.', array( 'exception' => $e::class ) );
			$this->queue->enqueue( self::HOOK, array( $after ), self::RETRY_DELAY );

			return;
		}

		foreach ( $rows as $row ) {
			if ( DesignerProductRepository::LIVE !== $row['status'] ) {
				continue;
			}

			if ( ! $this->products->lock_product( $row['id'] ) ) {
				$this->queue->enqueue( self::HOOK, array( $row['id'] - 1 ), self::RETRY_DELAY );

				return;
			}

			$done = true;

			try {
				$proof = $this->guard->for_row( $row['id'] );
				$done  = null === $proof || $this->writer->fill_skus( $proof, WooCommerceDesignerWriter::BATCH );
			} catch ( Throwable $e ) {
				$this->logger->error(
					'A designer product could not get its SKUs.',
					array(
						'design_product_id' => $row['id'],
						'exception'         => $e::class,
					)
				);
			} finally {
				$this->products->unlock_product( $row['id'] );
			}

			if ( ! $done ) {
				// The rest of its variations in the next run.
				$this->queue->enqueue( self::HOOK, array( $row['id'] - 1 ) );

				return;
			}
		}

		if ( count( $rows ) === self::BATCH ) {
			$this->queue->enqueue( self::HOOK, array( $rows[ self::BATCH - 1 ]['id'] ) );

			return;
		}

		update_option( self::OPTION, 1, true );
	}
}
