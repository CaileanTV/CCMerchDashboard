<?php
/**
 * Takes the embroidery close-ups out of the images of designer products
 * already in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerImages;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 77 (the owner's choice 2026-12-08: "Alle close ups, som viser kun
 * broderiet skal ikke på produktet"): a side's close-up (`_close-<side>`,
 * the embroidery alone, drawn by the browser or stitched by the provider)
 * is no product image any more (DesignerImages). Once after the update, the
 * Action Scheduler job `merchboard_designer_close_ups` goes through every
 * designer product, 50 at a time, under the product's named lock (as the
 * apply pipeline and the stitched images):
 *
 * - a product in the shop whose live version has a close-up gets its
 *   product image and gallery again from DesignerImages::order(), with the
 *   creator's chosen image, only through WooCommerceDesignerWriter on the
 *   guard's proof (legacy products never);
 * - the variations' images are not touched: a close-up is never a colour's
 *   first image; the attachments stay in the media library.
 *
 * A product another job holds is tried again a little later; one that fails
 * is logged and skipped. The images count as done when the last batch has
 * run; a chain that stopped starts again from the first product at the next
 * admin page (writing the same images twice changes nothing). Nothing is
 * audited, as with the stitched images. It never throws.
 */
class DesignerCloseUpCleanup {

	public const HOOK = 'merchboard_designer_close_ups';

	/**
	 * Whether it has run (an option, autoloaded as it is read on every admin page).
	 */
	public const OPTION = 'merchboard_designer_close_ups_removed';

	private const BATCH = 50;

	private const RETRY_DELAY = 60;

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository $products Designer products.
	 * @param BaseProductRepository     $bases    Base products.
	 * @param DesignerMedia             $media    The versions' attachments.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param WooCommerceDesignerWriter $writer   The only writer of designer products.
	 * @param JobQueue                  $queue    Job queue.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private DesignerMedia $media,
		private DesignerProductGuard $guard,
		private WooCommerceDesignerWriter $writer,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Whether the products in the shop may still show close-ups.
	 */
	public static function due(): bool {
		return 1 !== (int) get_option( self::OPTION, 0 );
	}

	/**
	 * Queues the job (`admin_init` after the update) unless it is queued or
	 * done; never throws.
	 */
	public function start(): void {
		if ( ! self::due() || ! $this->queue->available() || $this->queue->has_any( self::HOOK ) ) {
			return;
		}

		$this->queue->enqueue( self::HOOK, array( 0 ) );
	}

	/**
	 * Cleans the products after an id and queues the next ones (the job);
	 * never throws.
	 *
	 * @param mixed $after The last product done.
	 */
	public function run( mixed $after = 0 ): void {
		$after = is_numeric( $after ) ? max( 0, (int) $after ) : 0;

		try {
			$rows = $this->products->name_batch( $after, self::BATCH );
		} catch ( Throwable $e ) {
			$this->logger->error( 'The designer products could not be read for their close-ups.', array( 'exception' => $e::class ) );
			$this->queue->enqueue( self::HOOK, array( $after ), self::RETRY_DELAY );

			return;
		}

		foreach ( $rows as $row ) {
			if ( DesignerProductRepository::LIVE !== $row['status'] ) {
				continue;
			}

			if ( ! $this->products->lock_product( $row['id'] ) ) {
				// Busy: this product and the rest a little later.
				$this->queue->enqueue( self::HOOK, array( $row['id'] - 1 ), self::RETRY_DELAY );

				return;
			}

			try {
				$this->clean( $row['id'], $row['base_id'] );
			} catch ( Throwable $e ) {
				$this->logger->error(
					'The close-ups could not be taken out of a designer product\'s images.',
					array(
						'design_product_id' => $row['id'],
						'exception'         => $e::class,
					)
				);
			} finally {
				$this->products->unlock_product( $row['id'] );
			}
		}

		if ( count( $rows ) === self::BATCH ) {
			$this->queue->enqueue( self::HOOK, array( $rows[ self::BATCH - 1 ]['id'] ) );

			return;
		}

		update_option( self::OPTION, 1, true );
	}

	/**
	 * Writes one product's images again when its live version has a close-up.
	 *
	 * @param int $product Designer product.
	 * @param int $base_id Its base product.
	 * @throws Throwable When it cannot be read or written.
	 */
	private function clean( int $product, int $base_id ): void {
		$live = $this->products->live( $product );
		$base = $this->bases->find( $base_id );

		if ( null === $live || null === $base ) {
			return;
		}

		$files = SubmissionFiles::decode( is_string( $live['files'] ?? null ) ? $live['files'] : null );
		$keys  = array_map( 'strval', array_keys( $files['mockups'] ) );

		if ( array() === array_filter( $keys, array( SubmissionFiles::class, 'is_close' ) ) ) {
			return;
		}

		$proof = $this->guard->for_row( $product );

		if ( null === $proof ) {
			return;
		}

		$colors = json_decode( (string) $live['colors'], true );
		$colors = is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array();
		$images = DesignerImages::order( $base, $colors, $keys, $this->media->imported( (int) $live['id'], $files ), is_string( $live['primary_image'] ?? null ) ? $live['primary_image'] : null )['images'];

		// No images at all would empty the product: leave it as it is.
		if ( array() !== $images ) {
			$this->writer->set_images( $proof, $images );
		}
	}
}
