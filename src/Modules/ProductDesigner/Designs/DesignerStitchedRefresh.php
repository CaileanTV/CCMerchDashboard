<?php
/**
 * Gelato's stitched images for embroidered designer products in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoException;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoStitchedPreviews;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerImages;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\GuardedProduct;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-128 (phase 68): the administrator asks for Gelato's stitched images of
 * an embroidered designer product in the shop, one at a time or all at once.
 *
 * - A job per product (HOOK, a named lock per product) makes a draft order
 *   (GelatoStitchedPreviews), asks for its images every POLL_DELAY seconds
 *   (at most MAX_POLLS times) and stores them. The state is kept in the shop
 *   product's meta STATE.
 * - Each chosen colour gets, per used side, the stitched embroidery alone as
 *   the side's close-up (`_close-<side>`), and on the front side Gelato's
 *   product image in place of its mockup (ADR-134), all marked `by: gelato`;
 *   an image the administrator put in by hand is replaced too (the owner's
 *   choice). The shop changes only when every colour and side has its
 *   images, one side per round (as much work as one side was before), under
 *   the product's lock: each
 *   image becomes an attachment, takes the old one's place in the product
 *   image, the gallery and the variations, and the gallery is put in order
 *   again (a close-up can be new). The old attachments stay, moved to the
 *   slot `replaced:<key>:<colour>`; SWAP remembers them for "Undo", which puts
 *   them back as DesignerCutouts::revert() does.
 * - The draft is always deleted at the end, also after a failure. A 429
 *   waits for Gelato; other failures are tried again ATTEMPTS times,
 *   RETRY_DELAY apart, then the state is `failed` with the reason.
 *
 * No transaction around shop saves: WooCommerce commits it (the HPOS lesson
 * of 2026-10-26). Gelato's name is shown to the administrator only.
 */
final class DesignerStitchedRefresh {

	public const HOOK = 'merchboard_designer_gelato_stitched';

	/**
	 * The job that queues every supported product (ADR-128, "Update all").
	 */
	public const ALL_HOOK = 'merchboard_designer_gelato_stitched_all';

	/**
	 * Shop product meta: `{state, version, order, colors, sides, done, polls, at, error}`.
	 */
	public const STATE = '_merchboard_stitched';

	/**
	 * Shop product meta: what was swapped, `{version, slots: {"key:colour": {old, new}}}`.
	 */
	public const SWAP = '_merchboard_stitched_swap';

	public const QUEUED = 'queued';

	public const WAITING = 'waiting';

	public const DONE = 'done';

	public const FAILED = 'failed';

	public const UNSUPPORTED = 'unsupported';

	private const LOCK = 'merchboard_designer_stitched_';

	private const POLL_DELAY = 30;

	private const MAX_POLLS = 40;

	private const ATTEMPTS = 3;

	private const RETRY_DELAY = 600;

	/**
	 * Seconds between the products of "Update all" (Gelato's rate limit).
	 */
	private const SPACING = 20;

	/**
	 * Seconds after which a job that never ended is over (review 69.3).
	 */
	private const STALE = 6 * HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb     Database.
	 * @param DesignerProductRepository $products Designer products.
	 * @param BaseProductRepository     $bases    Base products.
	 * @param GelatoStitchedPreviews    $gelato   Gelato's stitched images.
	 * @param DesignerFiles             $files    The private files.
	 * @param DesignerMedia             $media    The media library.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param WooCommerceDesignerWriter $writer   The shop products.
	 * @param AuditTrail                $audit    Audit trail.
	 * @param JobQueue                  $queue    Background jobs.
	 * @param Logger                    $logger   Logger.
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private GelatoStitchedPreviews $gelato,
		private DesignerFiles $files,
		private DesignerMedia $media,
		private DesignerProductGuard $guard,
		private WooCommerceDesignerWriter $writer,
		private AuditTrail $audit,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Whether a base product's designs can be embroidered at Gelato.
	 *
	 * @param BaseProduct $base Base product.
	 */
	public static function embroidered( BaseProduct $base ): bool {
		if ( GelatoCatalog::SOURCE !== $base->source ) {
			return false;
		}

		foreach ( $base->views as $view ) {
			if ( $base->stitched( $view ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The embroidered Gelato products in the shop with their state, newest
	 * first, for the admin page. `supported` is false when Gelato's images
	 * cannot be fetched for the design (GelatoStitchedPreviews::sides()).
	 *
	 * @return list<array{product: int, creator_id: int, wc_product_id: int, version_id: int, title: string, supported: bool, state: string, at: int, error: string, undo: bool}>
	 * @throws DatabaseException When the products cannot be read.
	 */
	public function overview(): array {
		$rows  = array();
		$bases = array();

		foreach ( $this->products->live_in_shop() as $row ) {
			$bases[ $row['base_id'] ] ??= $this->bases->find( $row['base_id'] );
			$base                       = $bases[ $row['base_id'] ];
			$version                    = null === $base || ! self::embroidered( $base ) ? null : $this->products->version( $row['live_version_id'] );

			if ( null === $base || null === $version ) {
				continue;
			}

			$state  = self::state( $row['wc_product_id'] );
			$rows[] = array(
				'product'       => $row['id'],
				'creator_id'    => $row['creator_id'],
				'wc_product_id' => $row['wc_product_id'],
				'version_id'    => $row['live_version_id'],
				'title'         => (string) $version['title'],
				'supported'     => array() !== GelatoStitchedPreviews::sides( $version, $base ),
				'state'         => $state['state'],
				'at'            => $state['at'],
				'error'         => $state['error'],
				'undo'          => self::swap( $row['wc_product_id'] )['version'] === $row['live_version_id'],
			);
		}

		return $rows;
	}

	/**
	 * Asks for Gelato's stitched images of one product.
	 *
	 * @param int $product Designer product.
	 * @throws DesignerException When it may not be done, is not supported or is already waiting.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function request( int $product ): void {
		self::authorize();

		if ( ! $this->gelato->available() ) {
			self::refuse( DesignerException::PREVIEW_UNAVAILABLE );
		}

		[ $row, $version, $base ] = $this->live( $product );

		if ( array() === GelatoStitchedPreviews::sides( $version, $base ) ) {
			self::refuse( DesignerException::PREVIEW_UNAVAILABLE );
		}

		if ( $this->busy( (int) $row['wc_product_id'] ) ) {
			self::refuse( DesignerException::DESIGN_BUSY );
		}

		$this->queue_product( (int) $row['wc_product_id'], $product, 0 );
	}

	/**
	 * Asks for Gelato's stitched images of every supported product, in the
	 * background.
	 *
	 * @throws DesignerException When it may not be done or already runs.
	 */
	public function request_all(): void {
		self::authorize();

		if ( ! $this->gelato->available() ) {
			self::refuse( DesignerException::PREVIEW_UNAVAILABLE );
		}

		if ( $this->queue->has_any( self::ALL_HOOK ) || ! $this->queue->enqueue( self::ALL_HOOK, array() ) ) {
			self::refuse( DesignerException::DESIGN_BUSY );
		}
	}

	/**
	 * The job of "Update all": queues each supported product not already
	 * waiting, SPACING seconds apart. Never throws.
	 */
	public function run_all(): void {
		try {
			$delay = 0;

			foreach ( $this->overview() as $row ) {
				if ( $row['supported'] && ! $this->busy( $row['wc_product_id'] ) ) {
					$this->queue_product( $row['wc_product_id'], $row['product'], $delay );
					$delay += self::SPACING;
				}
			}
		} catch ( Throwable $e ) {
			$this->logger->error( 'Gelato\'s stitched images could not be asked for every product.', array( 'exception' => $e::class ) );
		}
	}

	/**
	 * The job of one product; never throws.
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
			$this->schedule( $id, $attempt, self::POLL_DELAY );

			return;
		}

		try {
			$this->step( $id, $attempt );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
		}
	}

	/**
	 * Puts the images from before Gelato's back in the shop.
	 *
	 * @param int $product Designer product.
	 * @return int How many images were put back or taken away.
	 * @throws DesignerException When it may not be done, is not live, busy or nothing was swapped for its live version.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function revert( int $product ): int {
		self::authorize();

		return $this->locked(
			$product,
			function () use ( $product ): int {
				[ $row, $version, $base ] = $this->live( $product );
				$version_id               = (int) $version['id'];
				$wc_id                    = (int) $row['wc_product_id'];
				$swap                     = self::swap( $wc_id );

				// Review 76: a job puts one side per round; undoing between them would mix the sides.
				if ( $this->busy( $wc_id ) ) {
					self::refuse( DesignerException::DESIGN_BUSY );
				}

				if ( $swap['version'] !== $version_id || array() === $swap['slots'] ) {
					self::refuse( DesignerException::DESIGN_STALE );
				}

				$proof    = $this->guard->for_row( $product ) ?? self::refuse( DesignerException::NOT_LIVE );
				$files    = SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null );
				$mockups  = $files['mockups'];
				$gone     = array();
				$written  = array();
				$restored = array();

				try {
					foreach ( $swap['slots'] as $key => $slot ) {
						[ $side, $color ] = self::split( $key );
						$gone[]           = $mockups[ $side ][ $color ]['file'] ?? null;

						if ( null === $slot['old'] ) {
							unset( $mockups[ $side ][ $color ] );
							$restored[ $key ] = $slot;
							continue;
						}

						$old = $this->media->restore( $slot['old'] );

						if ( null === $old ) {
							continue;
						}

						$written[]                  = $old['file'];
						$mockups[ $side ][ $color ] = $old;
						$restored[ $key ]           = $slot;
					}

					if ( array() === $restored ) {
						self::refuse( DesignerException::DESIGN_STALE );
					}

					$this->products->set_live_mockups( $version_id, array_filter( $mockups ) );
				} catch ( DesignerException | DatabaseException $e ) {
					foreach ( $written as $name ) {
						$this->files->delete( $name );
					}

					throw $e;
				}

				$back = array();

				foreach ( $restored as $key => $slot ) {
					if ( null !== $slot['old'] ) {
						$this->media->relabel( $slot['old'], $version_id, SubmissionFiles::MOCKUP . ':' . $key );
						$back[ $slot['new'] ] = $slot['old'];
					}
				}

				$this->writer->swap_images( $proof, $back );
				$this->order_images( $proof, $version_id, $base );

				foreach ( $restored as $slot ) {
					wp_delete_attachment( $slot['new'], true );
				}

				delete_post_meta( $wc_id, self::SWAP );
				$this->delete_unused( $product, $gone );
				$this->audit->record(
					AuditAction::DesignerStitchedReverted,
					(int) $row['creator_id'],
					array(
						'design_product_id' => $product,
						'version_id'        => $version_id,
						'images'            => count( $restored ),
					)
				);

				return count( $restored );
			}
		);
	}

	/**
	 * One round of a product's job.
	 *
	 * @param int $product Designer product.
	 * @param int $attempt Attempt.
	 */
	private function step( int $product, int $attempt ): void {
		$row = null;

		try {
			[ $row, $version, $base ] = $this->live( $product );
			$wc_id                    = (int) $row['wc_product_id'];
			$state                    = self::state( $wc_id );
			$sides                    = GelatoStitchedPreviews::sides( $version, $base );

			if ( ! in_array( $state['state'], array( self::QUEUED, self::WAITING ), true ) ) {
				return;
			}

			if ( array() === $sides ) {
				$this->finish( $wc_id, $state, self::UNSUPPORTED, '' );

				return;
			}

			if ( ! $this->gelato->available() ) {
				$this->finish( $wc_id, $state, self::FAILED, 'unavailable' );

				return;
			}

			// A new version went live: its images are not what the draft shows.
			if ( self::WAITING === $state['state'] && $state['version'] !== (int) $version['id'] ) {
				$this->finish( $wc_id, $state, self::FAILED, 'stale' );

				return;
			}

			if ( self::QUEUED === $state['state'] ) {
				$draft = $this->gelato->start( (int) $version['id'], $version, $base, $sides );
				$this->save_state(
					$wc_id,
					array_merge(
						$state,
						array(
							'state'   => self::WAITING,
							'version' => (int) $version['id'],
							'order'   => $draft['order'],
							'colors'  => $draft['colors'],
							'sides'   => $draft['sides'],
							'done'    => array(),
							'polls'   => 0,
						)
					)
				);
				$this->schedule( $product, 1, self::POLL_DELAY );

				return;
			}

			$urls = $this->gelato->previews( $state['order'], $state['colors'], GelatoStitchedPreviews::item_sides( $state['colors'], $state['sides'], $sides[0] ), GelatoStitchedPreviews::front( $base ) );

			if ( null === $urls ) {
				if ( $state['polls'] + 1 >= GelatoStitchedPreviews::polls( self::MAX_POLLS, count( $state['colors'] ) ) ) {
					$this->finish( $wc_id, $state, self::FAILED, 'timeout' );

					return;
				}

				$this->save_state( $wc_id, array_merge( $state, array( 'polls' => $state['polls'] + 1 ) ) );
				$this->schedule( $product, 1, self::POLL_DELAY );

				return;
			}

			// ADR-134: one side per round; the draft is kept until the last.
			$drawn = array();

			foreach ( $urls as $by_side ) {
				$drawn += $by_side;
			}

			$todo = array_values( array_filter( $sides, static fn( string $side ): bool => isset( $drawn[ $side ] ) && ! in_array( $side, $state['done'], true ) ) );

			$last = count( $todo ) < 2;

			if ( array() !== $todo ) {
				$this->put( $product, (int) $version['id'], $base, $todo[0], $urls );
			}

			if ( ! $last ) {
				$this->save_state( $wc_id, array_merge( $state, array( 'done' => array_merge( $state['done'], array( $todo[0] ) ) ) ) );
				$this->schedule( $product, 1, 1 );

				return;
			}

			$this->finish( $wc_id, $state, self::DONE, '' );
		} catch ( GelatoException $e ) {
			if ( GelatoException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $product, $attempt, max( 1, $e->retry_after ) );

				return;
			}

			$this->failed( $product, $row, $attempt, $e );
		} catch ( Throwable $e ) {
			// The shop product is locked by another change: the images wait for the next round.
			if ( $e instanceof DesignerException && DesignerException::DESIGN_BUSY === $e->reason() ) {
				$this->schedule( $product, $attempt, self::POLL_DELAY );

				return;
			}

			$this->failed( $product, $row, $attempt, $e );
		}
	}

	/**
	 * Downloads Gelato's images of one side and puts them in the shop; the
	 * downloads are deleted again when they cannot be put in. Once the live
	 * version refers to them they stay, also when a later step fails (review
	 * 69.3).
	 *
	 * @param int                                                             $product    Designer product.
	 * @param int                                                             $version_id The version the draft was made of.
	 * @param BaseProduct                                                     $base       Its base product.
	 * @param string                                                          $side       The embroidered side of this round.
	 * @param array<string, array<string, array{main: string, flat: string}>> $urls       Gelato's URLs by colour and side.
	 * @throws Throwable When they cannot be downloaded or put in.
	 */
	private function put( int $product, int $version_id, BaseProduct $base, string $side, array $urls ): void {
		$stored    = $this->gelato->store( $urls, $base, $side );
		$committed = false;

		try {
			$this->apply( $product, $version_id, $side, $stored, $committed );
		} catch ( Throwable $e ) {
			if ( ! $committed ) {
				GelatoStitchedPreviews::forget( $this->files, $stored );
			}

			throw $e;
		}
	}

	/**
	 * Puts Gelato's images of one side in the shop; each side is audited, so
	 * a job that fails after a side still shows what changed (review 76).
	 *
	 * @param int                                                $product    Designer product.
	 * @param int                                                $version_id The version the draft was made of.
	 * @param string                                             $side       The side.
	 * @param array<string, array<string, array<string, mixed>>> $stored     Stored images by mockup key and colour.
	 * @param bool                                               $committed Set once the live version refers to the stored images.
	 * @throws DesignerException When it is busy, no longer live or another version went live.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function apply( int $product, int $version_id, string $side, array $stored, bool &$committed ): void {
		$this->locked(
			$product,
			function () use ( $product, $version_id, $side, $stored, &$committed ): void {
				[ $row, $version, $base ] = $this->live( $product );

				if ( (int) $version['id'] !== $version_id ) {
					self::refuse( DesignerException::DESIGN_STALE );
				}

				$wc_id   = (int) $row['wc_product_id'];
				$proof   = $this->guard->for_row( $product ) ?? self::refuse( DesignerException::NOT_LIVE );
				$files   = SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null );
				$mockups = $files['mockups'];
				$title   = (string) $version['title'];
				$slotted = array();
				$added   = array();
				$slots   = array();
				$gone    = array();

				try {
					// Colour by colour, as before ADR-134.
					foreach ( $stored as $key => $by_color ) {
						foreach ( $by_color as $color => $file ) {
							$slotted[ $color ][ $key ] = $file;
						}
					}

					foreach ( $slotted as $color => $by_key ) {
						foreach ( $by_key as $key => $file ) {
							$slot           = $key . ':' . $color;
							$gone[]         = $mockups[ $key ][ $color ]['file'] ?? null;
							$added[ $slot ] = $this->media->add( $version_id, 'stitched:' . $slot, $file, $wc_id, $title );
							$slots[ $slot ] = array(
								'old' => $this->media->find( $version_id, SubmissionFiles::MOCKUP . ':' . $slot ),
								'new' => $added[ $slot ],
							);

							$mockups[ $key ][ $color ] = $file;
						}
					}

					$this->products->set_live_mockups( $version_id, $mockups );
				} catch ( DesignerException | DatabaseException $e ) {
					foreach ( $added as $attachment ) {
						wp_delete_attachment( $attachment, true );
					}

					throw $e;
				}

				$committed = true;

				// Undo is stored before the shop changes (review 69.3): a second fetch for the same version, also
				// a retry after a failure below, keeps the first Undo, the images from before Gelato's.
				$earlier = self::swap( $wc_id );
				$kept    = $earlier['version'] === $version_id ? $earlier['slots'] : array();
				$doomed  = array();

				foreach ( $slots as $slot => $pair ) {
					if ( isset( $kept[ $slot ] ) ) {
						// An earlier fetch's attachment goes (in the shop, or left by a failed round); the one from before stays.
						foreach ( array( $pair['old'], $kept[ $slot ]['new'] ) as $earlier_new ) {
							if ( null !== $earlier_new && $earlier_new !== $kept[ $slot ]['old'] && $earlier_new !== $pair['new'] ) {
								$doomed[] = $earlier_new;
							}
						}

						$kept[ $slot ]['new'] = $pair['new'];
					} else {
						$kept[ $slot ] = $pair;
					}
				}

				update_post_meta(
					$wc_id,
					self::SWAP,
					(string) wp_json_encode(
						array(
							'version' => $version_id,
							'slots'   => $kept,
						)
					)
				);

				$swap = array();

				foreach ( $slots as $slot => $pair ) {
					if ( null !== $pair['old'] ) {
						$this->media->relabel( $pair['old'], $version_id, DesignerCutouts::REPLACED . ':' . $slot );
						$swap[ $pair['old'] ] = $pair['new'];
					}

					$this->media->relabel( $pair['new'], $version_id, SubmissionFiles::MOCKUP . ':' . $slot );
				}

				$this->writer->swap_images( $proof, $swap );
				$this->order_images( $proof, $version_id, $base );

				foreach ( array_unique( $doomed ) as $attachment ) {
					wp_delete_attachment( $attachment, true );
				}

				$this->delete_unused( $product, $gone );

				$this->audit->record(
					AuditAction::DesignerStitchedRefreshed,
					(int) $row['creator_id'],
					array(
						'design_product_id' => $product,
						'version_id'        => $version_id,
						'side'              => $side,
						'colors'            => count( $slotted ),
					)
				);
			}
		);
	}

	/**
	 * Puts the shop product's image and gallery in order (DesignerApply's order).
	 *
	 * @param GuardedProduct $proof      The guard's proof.
	 * @param int            $version_id Live version.
	 * @param BaseProduct    $base       Its base product.
	 * @throws DatabaseException When it cannot be read or saved.
	 */
	private function order_images( GuardedProduct $proof, int $version_id, BaseProduct $base ): void {
		$version = $this->products->version( $version_id ) ?? self::refuse( DesignerException::NOT_LIVE );
		$files   = SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null );
		$colors  = json_decode( (string) $version['colors'], true );
		$colors  = is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array();
		$primary = is_string( $version['primary_image'] ?? null ) ? $version['primary_image'] : null;

		$this->writer->set_images( $proof, DesignerImages::order( $base, $colors, array_keys( $files['mockups'] ), $this->media->imported( $version_id, $files ), $primary )['images'] );
	}

	/**
	 * Deletes private files no version of the product uses any more.
	 *
	 * @param int          $product Designer product.
	 * @param array<mixed> $names   File names (null for none).
	 * @throws DatabaseException When the files cannot be read.
	 */
	private function delete_unused( int $product, array $names ): void {
		$used = $this->products->files_of( $product );

		foreach ( array_unique( array_filter( $names, 'is_string' ) ) as $name ) {
			if ( ! in_array( $name, $used, true ) ) {
				$this->files->delete( $name );
			}
		}
	}

	/**
	 * Logs a failure, tries again later and gives up after ATTEMPTS.
	 *
	 * @param int                       $product Designer product.
	 * @param array<string, mixed>|null $row     The product's row, when read.
	 * @param int                       $attempt Attempt.
	 * @param Throwable                 $e       Cause.
	 */
	private function failed( int $product, ?array $row, int $attempt, Throwable $e ): void {
		$reason = $e instanceof GelatoException || $e instanceof DesignerException ? $e->reason() : 'error';

		$this->logger->warning(
			'Gelato\'s stitched images of a designer product could not be fetched.',
			array_merge(
				$e instanceof DatabaseException ? $e->context() : array(),
				array(
					'design_product_id' => $product,
					'attempt'           => $attempt,
					'reason'            => $reason,
					'detail'            => $e instanceof GelatoException ? $e->detail : '',
				)
			)
		);

		$no_retry = $e instanceof DesignerException && in_array( $e->reason(), array( DesignerException::NOT_LIVE, DesignerException::DESIGN_STALE, DesignerException::BASE_UNKNOWN ), true );

		if ( ! $no_retry && $attempt < self::ATTEMPTS ) {
			$this->schedule( $product, $attempt + 1, self::RETRY_DELAY );

			return;
		}

		try {
			// Review 69.3: also a product that left the shop meanwhile (no row read) ends, and its draft is deleted.
			$row   ??= $this->products->product( $product );
			$wc_id   = (int) ( $row['wc_product_id'] ?? 0 );
			$current = $wc_id > 0 ? self::state( $wc_id ) : null;

			if ( null !== $current && in_array( $current['state'], array( self::QUEUED, self::WAITING ), true ) ) {
				$this->finish( $wc_id, $current, self::FAILED, $reason );
			}
		} catch ( Throwable ) {
			return;
		}
	}

	/**
	 * Whether a product's images are being fetched. A job that never ended
	 * (the process died, or it could not be queued again) is over after
	 * STALE seconds: it is ended, its draft deleted (review 69.3).
	 *
	 * @param int $wc_id Shop product.
	 */
	private function busy( int $wc_id ): bool {
		$state = self::state( $wc_id );

		if ( ! in_array( $state['state'], array( self::QUEUED, self::WAITING ), true ) ) {
			return false;
		}

		if ( time() - $state['at'] < self::STALE ) {
			return true;
		}

		$this->finish( $wc_id, $state, self::FAILED, 'stale' );

		return false;
	}

	/**
	 * Ends a product's job: the draft is deleted and the state stored.
	 *
	 * @param int                  $wc_id  Shop product.
	 * @param array<string, mixed> $state  Its state.
	 * @param string               $result DONE, FAILED or UNSUPPORTED.
	 * @param string               $error  Reason when it failed.
	 */
	private function finish( int $wc_id, array $state, string $result, string $error ): void {
		if ( is_string( $state['order'] ?? null ) && '' !== $state['order'] ) {
			$this->gelato->delete( $state['order'] );
		}

		$this->save_state(
			$wc_id,
			array(
				'state'   => $result,
				'version' => (int) ( $state['version'] ?? 0 ),
				'order'   => '',
				'colors'  => array(),
				'sides'   => array(),
				'done'    => array(),
				'polls'   => 0,
				'at'      => time(),
				'error'   => $error,
			)
		);
	}

	/**
	 * Marks a product queued and queues its job.
	 *
	 * @param int $wc_id   Shop product.
	 * @param int $product Designer product.
	 * @param int $delay   Seconds to wait.
	 */
	private function queue_product( int $wc_id, int $product, int $delay ): void {
		$this->save_state(
			$wc_id,
			array(
				'state'   => self::QUEUED,
				'version' => 0,
				'order'   => '',
				'colors'  => array(),
				'sides'   => array(),
				'done'    => array(),
				'polls'   => 0,
				'at'      => time(),
				'error'   => '',
			)
		);
		$this->schedule( $product, 1, $delay );
	}

	/**
	 * Queues a product's job.
	 *
	 * @param int $product Designer product.
	 * @param int $attempt Attempt.
	 * @param int $delay   Seconds.
	 */
	private function schedule( int $product, int $attempt, int $delay ): void {
		if ( ! $this->queue->enqueue( self::HOOK, array( $product, $attempt ), $delay ) ) {
			$this->logger->warning( 'Gelato\'s stitched images of a designer product could not be queued.', array( 'design_product_id' => $product ) );
		}
	}

	/**
	 * Stores a product's state.
	 *
	 * @param int                  $wc_id Shop product.
	 * @param array<string, mixed> $state State.
	 */
	private function save_state( int $wc_id, array $state ): void {
		update_post_meta( $wc_id, self::STATE, (string) wp_json_encode( $state ) );
	}

	/**
	 * A shop product's state.
	 *
	 * @param int $wc_id Shop product.
	 * @return array{state: string, version: int, order: string, colors: array<string, string>, sides: array<string, string>, done: list<string>, polls: int, at: int, error: string}
	 */
	public static function state( int $wc_id ): array {
		$data   = json_decode( (string) get_post_meta( $wc_id, self::STATE, true ), true );
		$data   = is_array( $data ) ? $data : array();
		$colors = array();
		$sides  = array();

		foreach ( is_array( $data['colors'] ?? null ) ? $data['colors'] : array() as $ref => $color ) {
			if ( is_string( $color ) ) {
				$colors[ (string) $ref ] = $color;
			}
		}

		// A state of 2.13 has no sides: its one side is the design's (GelatoStitchedPreviews::item_sides()).
		foreach ( is_array( $data['sides'] ?? null ) ? $data['sides'] : array() as $ref => $side ) {
			if ( is_string( $side ) ) {
				$sides[ (string) $ref ] = $side;
			}
		}

		return array(
			'state'   => is_string( $data['state'] ?? null ) ? $data['state'] : '',
			'version' => is_int( $data['version'] ?? null ) ? $data['version'] : 0,
			'order'   => is_string( $data['order'] ?? null ) ? $data['order'] : '',
			'colors'  => $colors,
			'sides'   => $sides,
			'done'    => is_array( $data['done'] ?? null ) ? array_values( array_filter( $data['done'], 'is_string' ) ) : array(),
			'polls'   => is_int( $data['polls'] ?? null ) ? $data['polls'] : 0,
			'at'      => is_int( $data['at'] ?? null ) ? $data['at'] : 0,
			'error'   => is_string( $data['error'] ?? null ) ? $data['error'] : '',
		);
	}

	/**
	 * What a fetch swapped for "Undo".
	 *
	 * @param int $wc_id Shop product.
	 * @return array{version: int, slots: array<string, array{old: int|null, new: int}>}
	 */
	private static function swap( int $wc_id ): array {
		$data  = json_decode( (string) get_post_meta( $wc_id, self::SWAP, true ), true );
		$slots = array();

		foreach ( is_array( $data ) && is_array( $data['slots'] ?? null ) ? $data['slots'] : array() as $key => $slot ) {
			if ( is_array( $slot ) && is_int( $slot['new'] ?? null ) && ( null === ( $slot['old'] ?? null ) || is_int( $slot['old'] ) ) ) {
				$slots[ (string) $key ] = array(
					'old' => $slot['old'] ?? null,
					'new' => $slot['new'],
				);
			}
		}

		return array(
			'version' => is_array( $data ) && is_int( $data['version'] ?? null ) ? $data['version'] : 0,
			'slots'   => $slots,
		);
	}

	/**
	 * `<key>:<colour>` as [key, colour].
	 *
	 * @param string $slot Slot.
	 * @return array{0: string, 1: string}
	 */
	private static function split( string $slot ): array {
		$at = (int) strrpos( $slot, ':' );

		return array( substr( $slot, 0, $at ), substr( $slot, $at + 1 ) );
	}

	/**
	 * A live product with its live version and base product.
	 *
	 * @param int $product Designer product.
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: BaseProduct}
	 * @throws DesignerException When it is not live in the shop.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function live( int $product ): array {
		$row = $this->products->product( $product );

		if ( null === $row || DesignerProductRepository::LIVE !== $row['status'] || null === $row['wc_product_id'] ) {
			self::refuse( DesignerException::NOT_LIVE );
		}

		$version = $this->products->live( $product ) ?? self::refuse( DesignerException::NOT_LIVE );
		$base    = $this->bases->find( (int) $row['base_id'] ) ?? self::refuse( DesignerException::BASE_UNKNOWN );

		return array( $row, $version, $base );
	}

	/**
	 * Runs work under the product's lock.
	 *
	 * @template T
	 * @param int           $product Designer product.
	 * @param callable(): T $work    The work.
	 * @return T
	 * @throws DesignerException When the product is busy, or the work refuses.
	 * @throws DatabaseException When the work cannot read or store.
	 */
	private function locked( int $product, callable $work ): mixed {
		if ( ! $this->products->lock_product( $product ) ) {
			self::refuse( DesignerException::DESIGN_BUSY );
		}

		try {
			return $work();
		} finally {
			$this->products->unlock_product( $product );
		}
	}

	/**
	 * Refuses unless the user manages the designer.
	 *
	 * @throws DesignerException When not.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			self::refuse( DesignerException::NOT_AUTHORIZED );
		}
	}

	/**
	 * Refuses with a reason.
	 *
	 * @param string $reason DesignerException reason.
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}
}
