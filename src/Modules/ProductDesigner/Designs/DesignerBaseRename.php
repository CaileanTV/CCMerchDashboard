<?php
/**
 * The names of a base product's designer products after the base
 * product's current name.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 72 (the owner's choice 2026-12-07): a designer product is named
 * "Creator Base product - Addition" (ADR-102), and a base product renamed
 * later leaves its products with the old name. The button "Update product
 * names" on the base product queues the Action Scheduler job
 * `merchboard_designer_base_rename`, which goes through the base product's
 * designer products, 20 at a time, under each product's named lock (as the
 * repricing and the apply pipeline):
 *
 * - each draft, waiting and approved version whose name starts with the
 *   creator's name and one of the base product's names (its current one
 *   and every name the audit log holds for it, longest first) gets the
 *   current name there; the creator's name and addition stay, and an
 *   addition that would pass 120 characters loses its end;
 * - a product in the shop gets its new name there first, only through
 *   WooCommerceDesignerWriter on the guard's proof (legacy products never),
 *   so a failure there leaves the versions for the next click.
 *
 * A name that already has the current name, one from before the naming
 * rule and one with a base product name the audit log does not know stay.
 * A new name another product already has leaves the product as it is. Both
 * are logged. The request is audited; the renaming itself is not, as with a
 * creator's new name reaching their products. The job never throws.
 */
class DesignerBaseRename {

	public const HOOK = 'merchboard_designer_base_rename';

	private const BATCH = 20;

	private const LOCK = 'merchboard_designer_product_';

	private const RETRY_DELAY = 60;

	/**
	 * The longest name a creator can save (DesignerDrafts::save()).
	 */
	private const MAX_TITLE = 120;

	/**
	 * A version's name that stays: it already has the current name.
	 */
	private const CURRENT = '';

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb     Database (the named lock).
	 * @param DesignerProductRepository $products Designer products.
	 * @param BaseProductRepository     $bases    Base products.
	 * @param CreatorRepository         $creators Creators.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param WooCommerceDesignerWriter $writer   The only writer of designer products.
	 * @param JobQueue                  $queue    Job queue.
	 * @param AuditTrail                $audit    Audit trail.
	 * @param AuditRepository           $history  The base product's former names.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private CreatorRepository $creators,
		private DesignerProductGuard $guard,
		private WooCommerceDesignerWriter $writer,
		private JobQueue $queue,
		private AuditTrail $audit,
		private AuditRepository $history,
		private Logger $logger
	) {
	}

	/**
	 * Queues the renaming of a base product's designer products (the
	 * button), audited. A DatabaseException passes through when the products
	 * cannot be counted or the audit record not written.
	 *
	 * @param int $base_id Base product.
	 * @return int How many products the job looks at; 0 when it has none.
	 * @throws DesignerException When the user may not, the base product is unknown or there is no job queue.
	 */
	public function start( int $base_id ): int {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			throw new DesignerException( DesignerException::NOT_AUTHORIZED );
		}

		$base = $this->bases->find( $base_id );

		if ( null === $base ) {
			throw new DesignerException( DesignerException::BASE_UNKNOWN );
		}

		$count = $this->products->count_for_names( $base_id );

		if ( 0 === $count ) {
			return 0;
		}

		if ( ! $this->queue->available() ) {
			throw new DesignerException( DesignerException::NAMES_UNAVAILABLE );
		}

		$this->audit->record(
			AuditAction::DesignerProductNamesUpdated,
			null,
			array(
				'base_id'   => $base_id,
				'base_name' => $base->name,
				'products'  => $count,
			)
		);

		// A second click while the first waits adds nothing: the job reads the names when it runs.
		if ( ! $this->queue->has_pending( self::HOOK, array( $base_id, 0 ) ) ) {
			$this->queue->enqueue( self::HOOK, array( $base_id, 0 ) );
		}

		return $count;
	}

	/**
	 * Renames a base product's products after an id and queues the next ones
	 * (the job); never throws.
	 *
	 * @param mixed $base_id Base product.
	 * @param mixed $after   The last product done.
	 */
	public function run( mixed $base_id, mixed $after = 0 ): void {
		$base_id = is_numeric( $base_id ) ? (int) $base_id : 0;
		$after   = is_numeric( $after ) ? max( 0, (int) $after ) : 0;

		if ( $base_id < 1 ) {
			return;
		}

		try {
			$base = $this->bases->find( $base_id );

			if ( null === $base ) {
				return;
			}

			$names = $this->names( $base );
			$rows  = $this->products->base_name_batch( $base_id, $after, self::BATCH );
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The designer products of a base product could not be read for their names.',
				array(
					'base_id'   => $base_id,
					'exception' => $e::class,
				)
			);
			$this->queue->enqueue( self::HOOK, array( $base_id, $after ), self::RETRY_DELAY );

			return;
		}

		foreach ( $rows as $row ) {
			if ( ! $this->rename( $row, $base, $names ) ) {
				// Busy: this product and the rest a little later.
				$this->queue->enqueue( self::HOOK, array( $base_id, $row['id'] - 1 ), self::RETRY_DELAY );

				return;
			}
		}

		if ( count( $rows ) === self::BATCH ) {
			$this->queue->enqueue( self::HOOK, array( $base_id, $rows[ self::BATCH - 1 ]['id'] ) );
		}
	}

	/**
	 * A version's name with the base product's current name, CURRENT when it
	 * has it already, or null when it has no name of the base product.
	 *
	 * @param string   $title   The stored name.
	 * @param string   $creator The creator's name.
	 * @param string   $current The base product's current name.
	 * @param string[] $names   The base product's names, longest first.
	 */
	public static function wanted( string $title, string $creator, string $current, array $names ): ?string {
		$prefix = DesignerNames::prefix( $creator, $current );

		foreach ( $names as $name ) {
			$old = DesignerNames::prefix( $creator, $name );

			if ( $title !== $old && ! str_starts_with( $title, $old . DesignerNames::SEPARATOR ) ) {
				continue;
			}

			if ( $name === $current ) {
				return self::CURRENT;
			}

			$addition = $title === $old ? '' : substr( $title, strlen( $old . DesignerNames::SEPARATOR ) );
			$room     = self::MAX_TITLE - mb_strlen( $prefix ) - mb_strlen( DesignerNames::SEPARATOR );

			return DesignerNames::full( $prefix, '' === $addition ? '' : mb_substr( $addition, 0, max( 1, $room ) ) );
		}

		return null;
	}

	/**
	 * The base product's names: the current one and those the audit log
	 * holds, longest first (a longer old name wins over a shorter one it
	 * starts with).
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<string>
	 * @throws DatabaseException When the audit log cannot be read.
	 */
	private function names( BaseProduct $base ): array {
		$names = array( $base->name );

		foreach ( array( AuditAction::DesignerBaseCreated, AuditAction::DesignerBaseChanged ) as $action ) {
			foreach ( $this->history->contexts( $action, 'base_id', (int) $base->id ) as $context ) {
				if ( is_string( $context['base_name'] ?? null ) && '' !== trim( $context['base_name'] ) ) {
					$names[] = trim( $context['base_name'] );
				}
			}
		}

		$names = array_values( array_unique( $names ) );
		usort( $names, static fn( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		return $names;
	}

	/**
	 * Renames one product; false when another job holds it.
	 *
	 * @param array{id: int, creator_id: int, status: string} $row   Product.
	 * @param BaseProduct                                     $base  Its base product.
	 * @param string[]                                        $names The base product's names.
	 */
	private function rename( array $row, BaseProduct $base, array $names ): bool {
		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $row['id'], 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		if ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) {
			return false;
		}

		try {
			$this->retitle( $row, $base, $names );
		} catch ( Throwable $e ) {
			$this->logger->error(
				'A designer product could not get the name of its base product.',
				array(
					'design_product_id' => $row['id'],
					'exception'         => $e::class,
				)
			);
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
		}

		return true;
	}

	/**
	 * The product's versions and, in the shop, its name there.
	 *
	 * @param array{id: int, creator_id: int, status: string} $row   Product.
	 * @param BaseProduct                                     $base  Its base product.
	 * @param string[]                                        $names The base product's names.
	 * @throws Throwable When it cannot be read or written.
	 */
	private function retitle( array $row, BaseProduct $base, array $names ): void {
		$creator = $this->creators->find( $row['creator_id'] );

		if ( null === $creator ) {
			return;
		}

		$renames = array();

		foreach ( $this->products->named_versions( $row['id'] ) as $version ) {
			$wanted = self::wanted( $version['title'], $creator->display_name, $base->name, $names );

			if ( null === $wanted ) {
				$this->logger->warning(
					'A designer product\'s name has no name of its base product: it keeps its name.',
					array(
						'design_product_id' => $row['id'],
						'version_id'        => $version['id'],
					)
				);

				continue;
			}

			if ( self::CURRENT === $wanted || $wanted === $version['title'] ) {
				continue;
			}

			if ( $this->products->name_taken( $wanted, $row['id'] ) ) {
				$this->logger->warning( 'Another designer product has the new name: this one keeps its name.', array( 'design_product_id' => $row['id'] ) );

				return;
			}

			$renames[] = array( $version, $wanted );
		}

		if ( array() === $renames ) {
			return;
		}

		$live  = DesignerProductRepository::LIVE === $row['status'] ? $this->products->live( $row['id'] ) : null;
		$proof = null === $live ? null : $this->guard->for_row( $row['id'] );

		foreach ( $renames as [ $version, $wanted ] ) {
			// The shop first: if it fails, the versions keep the old name for the next click.
			if ( null !== $proof && (int) ( $live['id'] ?? 0 ) === $version['id'] ) {
				$this->writer->set_name( $proof, $wanted );
			}
		}

		foreach ( $renames as [ $version, $wanted ] ) {
			$this->products->retitle( $version['id'], $version['title'], $wanted );
		}
	}
}
