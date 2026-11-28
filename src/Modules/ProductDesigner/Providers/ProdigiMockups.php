<?php
/**
 * Mockups of a submitted design from Prodigi.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\Designs\ColorDesigns;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-084: when a design of a Prodigi base product is submitted while Prodigi
 * is on (`merchboard_designer_submitted`), one task is queued for the
 * version. The Action Scheduler job `merchboard_designer_prodigi` (a lock per
 * version) works through its phases, kept in the task:
 *
 * 1. **assets:** each used side's print file goes to Prodigi as a signed URL
 *    (SignedPrintFiles), then the job waits until the assets are `ready`.
 * 2. **mockups:** one `mockups:fromConfig` per side and SKU (phase 62):
 *    colours that share an SKU share its mockup, in Prodigi's own colour
 *    (the owner's choice 2026-11-28). While an asset's previews are made
 *    (NOT_READY) the job asks again after a few seconds; a side Prodigi has
 *    no mockup of (UNAVAILABLE) keeps the creator's images, without a
 *    failure.
 * 3. **collect:** polled every 30 seconds (at most 40 rounds in all),
 *    downloaded (validated like uploads) and put in place of the creator's
 *    images.
 *
 * Nothing is saved at Prodigi but the assets and their mockups, and both are
 * deleted again, also after a failure (a mockup outlives its asset, so it is
 * deleted on its own). Products saved by a version before 2.7.0 are still
 * deleted.
 *
 * Meanwhile the version's `mockup_state` is `running`, and it cannot be
 * approved. `ready` when every mockup is stored; `failed` (the browser's
 * images stay, the administrator is told) on a failure or a timeout. A 429
 * waits for `Retry-After`. Never throws.
 *
 * **Preview (ADR-102):** before a design is sent, "See the finished product"
 * makes the photos of a draft's first colour the same way, moved on by the
 * dashboard's polls instead of a job and kept in a transient; when they are
 * done, or after a failure, everything is deleted at Prodigi, and a job
 * deletes what an abandoned preview left after half an hour.
 *
 * Checked against Prodigi on 2026-11-28: `fromProduct` still fails there,
 * `fromConfig` works for the products Prodigi has mockups of.
 */
class ProdigiMockups {

	public const HOOK = 'merchboard_designer_prodigi';

	/**
	 * The side of the version's one task.
	 */
	public const TASK_SIDE = 'all';

	private const LOCK = 'merchboard_designer_prodigi_';

	private const POLL_DELAY = 30;

	private const MAX_POLLS = 40;

	/**
	 * Seconds before asking again while an asset's previews are made.
	 */
	private const NOT_READY_DELAY = 10;


	/**
	 * A preview's state (transient prefix, by draft version).
	 */
	public const PREVIEW = 'merchboard_designer_prodigi_preview_';

	/**
	 * The job that deletes what an abandoned preview left at Prodigi.
	 */
	public const PREVIEW_HOOK = 'merchboard_designer_prodigi_preview';

	private const PREVIEW_TTL = 2 * HOUR_IN_SECONDS;

	/**
	 * Seconds between two looks at Prodigi for one preview.
	 */
	private const PREVIEW_GAP = 5;

	/**
	 * Seconds between two starts of a draft's preview.
	 */
	private const PREVIEW_START_GAP = 60;

	/**
	 * Seconds after its start that an abandoned preview is deleted.
	 */
	private const PREVIEW_CLEANUP = 30 * MINUTE_IN_SECONDS;

	/**
	 * What a refused delete left at Prodigi (transient prefix, by draft version).
	 */
	public const PREVIEW_LEFT = 'merchboard_designer_prodigi_left_';

	/**
	 * Seconds a finished preview keeps its images.
	 */
	private const PREVIEW_DONE_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Seconds between two tries of a refused delete, and the most tries.
	 */
	private const PREVIEW_RETRY = 10 * MINUTE_IN_SECONDS;

	private const PREVIEW_CLEAN_TRIES = 5;

	/**
	 * The largest images (as data URLs) a finished preview keeps.
	 */
	private const PREVIEW_KEEP_BYTES = 4 * 1024 * 1024;

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb     Database (the named lock).
	 * @param DesignerProductRepository $products Designer products.
	 * @param BaseProductRepository     $bases    Base products.
	 * @param ProdigiApi                $api      Prodigi.
	 * @param ProviderTaskRepository    $tasks    Mockup tasks.
	 * @param DesignerFiles             $files    Files (stores downloads by moving them).
	 * @param JobQueue                  $queue    Job queue.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private ProdigiApi $api,
		private ProviderTaskRepository $tasks,
		private DesignerFiles $files,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Queues the task of a submitted version of a Prodigi base product;
	 * never throws.
	 *
	 * @param mixed $version_id Version.
	 */
	public function submitted( mixed $version_id ): void {
		$id = is_numeric( $version_id ) ? (int) $version_id : 0;

		try {
			$version  = $id > 0 && $this->api->available() ? $this->products->version( $id ) : null;
			$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );

			// No scene chosen: the creator's images stay, and nothing is sent (step 62.4).
			if ( null === $version || null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] || array() === self::scenes( $provider ) ) {
				return;
			}

			// Any design's print files count, also when every colour has a design of its own (review 34.12).
			$sides = array();

			foreach ( array_keys( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) ) ) as $part ) {
				$sides = array_merge( $sides, self::sides( $version, $provider['placements'], (string) $part ) );
			}

			if ( array() === $sides ) {
				return;
			}

			$this->tasks->create( $id, ProdigiCatalog::SOURCE, self::TASK_SIDE, '{}' );
			$this->products->set_mockup_state( $id, PrintfulMockups::RUNNING );

			if ( ! $this->schedule( $id, 0 ) ) {
				$this->failed( $id, 'queue' );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The Prodigi mockups of a design could not be started.',
				array(
					'version_id' => $id,
					'exception'  => $e::class,
				)
			);
		}
	}

	/**
	 * Whether a base product's designs can be previewed before they are sent
	 * (ADR-102): Prodigi only, only while it is on, and only with a scene
	 * chosen (step 62.4).
	 *
	 * @param BaseProduct $base Base product.
	 */
	public function can_preview( BaseProduct $base ): bool {
		if ( ProdigiCatalog::SOURCE !== $base->source || null === $base->id || ! $this->api->available() ) {
			return false;
		}

		try {
			$provider = $this->bases->provider( $base->id );
		} catch ( DatabaseException ) {
			return false;
		}

		return null !== $provider && array() !== self::scenes( $provider );
	}

	/**
	 * The scenes to make of a base product, in their order: the
	 * administrator's (step 62.4), else Prodigi's default (`''`); none when
	 * the administrator ticked none.
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @return list<string>
	 */
	private static function scenes( array $provider ): array {
		$chosen = $provider['prodigi_scenes'] ?? null;

		return is_array( $chosen ) ? array_values( array_intersect( ProdigiCatalog::SCENES, $chosen ) ) : array( '' );
	}

	/**
	 * Starts the finished product's photos of a draft (ADR-102): the used
	 * sides of its first colour's design go to Prodigi as signed URLs. A
	 * former preview of the draft is deleted at Prodigi first; one start a
	 * minute while one is under way, and one request at a time (a lock per
	 * draft). Nothing waits here: the dashboard's polls move it on
	 * (preview()), and a job deletes what is left after half an hour.
	 *
	 * @param int $id Draft version.
	 * @throws ProdigiException When Prodigi refuses or fails, or too soon after the last start or busy (RATE_LIMITED); a DatabaseException when the draft cannot be read.
	 */
	public function start_preview( int $id ): void {
		if ( ! $this->lock_preview( $id ) ) {
			throw new ProdigiException( ProdigiException::RATE_LIMITED, self::PREVIEW_GAP );
		}

		try {
			$former = get_transient( self::PREVIEW . $id );

			if ( is_array( $former ) && in_array( $former['phase'] ?? '', array( 'assets', 'mockups' ), true ) && time() - (int) ( $former['started'] ?? 0 ) < self::PREVIEW_START_GAP ) {
				throw new ProdigiException( ProdigiException::RATE_LIMITED, self::PREVIEW_START_GAP );
			}

			$this->drop_preview( $id, $former );

			$version  = $this->products->version( $id );
			$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );
			$base     = null === $version ? null : $this->bases->find( (int) $version['base_id'] );

			if ( null === $version || null === $provider || null === $base || ProdigiCatalog::SOURCE !== $provider['source'] ) {
				self::fail( ProdigiException::INVALID );
			}

			$colors = $this->chosen( $version, $base, $provider['variants'] );
			$color  = array_key_first( $colors );
			$design = json_decode( (string) $version['design'], true );
			$part   = null === $color ? ColorDesigns::SHARED : ColorDesigns::part_of( is_array( $design ) ? $design : array(), (string) $color );
			$sides  = self::sides( $version, $provider['placements'], $part );

			if ( null === $color || array() === $sides ) {
				self::fail( ProdigiException::INVALID );
			}

			$state = array(
				'started' => time(),
				'checked' => 0,
				'phase'   => 'assets',
				'color'   => (string) $color,
				'assets'  => array(),
			);

			try {
				foreach ( $sides as $side ) {
					$state['assets'][ $side ] = $this->api->ingest_asset( SignedPrintFiles::url( $id, $side, null, $part ), (string) $version['title'] . ' ' . $side );
				}
			} catch ( ProdigiException $e ) {
				$this->release_saved( $id, $state );
				$this->logger->warning( 'Prodigi could not make the photos of a draft.', self::refusal( $id, $e ) );

				throw $e;
			}

			set_transient( self::PREVIEW . $id, $state, self::PREVIEW_TTL );

			if ( ! $this->queue->enqueue( self::PREVIEW_HOOK, array( $id, $state['started'] ), self::PREVIEW_CLEANUP ) ) {
				$this->logger->warning( 'The clean-up of a Prodigi preview could not be queued.', array( 'version_id' => $id ) );
			}
		} finally {
			$this->unlock_preview( $id );
		}
	}

	/**
	 * A preview's state, moved on one step at most every few seconds and by
	 * one request at a time: the assets ready → a mockup per side in the
	 * first colour's SKU → the mockups as data URLs (the dashboard's CSP takes
	 * no other host), after which everything is deleted at Prodigi. A side
	 * Prodigi has no mockup of is left out, so a preview can be done without
	 * images. The finished images are kept for ten minutes, so
	 * a lost answer can be asked for again.
	 *
	 * @param int $id Draft version.
	 * @return array{status: string, images: list<array{side: string, color: string, url: string}>}
	 * @throws ProdigiException When Prodigi refuses or fails, or a mockup failed (what was saved is deleted); a DatabaseException when the draft cannot be read.
	 */
	public function preview( int $id ): array {
		$state   = get_transient( self::PREVIEW . $id );
		$pending = array(
			'status' => 'pending',
			'images' => array(),
		);

		if ( ! is_array( $state ) ) {
			return array(
				'status' => 'none',
				'images' => array(),
			);
		}

		if ( 'done' === ( $state['phase'] ?? '' ) ) {
			return array(
				'status' => 'done',
				'images' => self::stored_images( $state ),
			);
		}

		if ( time() - (int) ( $state['checked'] ?? 0 ) < self::PREVIEW_GAP || ! $this->lock_preview( $id ) ) {
			return $pending;
		}

		try {
			// Read again under the lock: another request may have moved it on.
			$state = get_transient( self::PREVIEW . $id );

			if ( ! is_array( $state ) || ! in_array( $state['phase'] ?? '', array( 'assets', 'mockups' ), true ) ) {
				return $pending;
			}

			$state['checked'] = time();
			set_transient( self::PREVIEW . $id, $state, self::PREVIEW_TTL );

			try {
				if ( 'assets' === $state['phase'] && $this->assets_ready( $state ) ) {
					$state = $this->preview_mockups( $id, $state );
				} elseif ( 'mockups' === $state['phase'] ) {
					$images = $this->preview_images( $state );

					if ( null !== $images ) {
						$this->finish_preview( $id, $state, $images );

						return array(
							'status' => 'done',
							'images' => $images,
						);
					}
				}
			} catch ( ProdigiException $e ) {
				// The stored state knows what was saved meanwhile (preview_mockups() keeps it at once).
				$stored = get_transient( self::PREVIEW . $id );

				if ( ProdigiException::RATE_LIMITED === $e->reason() && is_array( $stored ) ) {
					$stored['checked'] = time() + $e->retry_after;
					set_transient( self::PREVIEW . $id, $stored, self::PREVIEW_TTL );

					return $pending;
				}

				$this->drop_preview( $id, $stored );
				$this->logger->warning( 'Prodigi could not make the photos of a draft.', self::refusal( $id, $e ) );

				throw $e;
			}

			set_transient( self::PREVIEW . $id, $state, self::PREVIEW_TTL );

			return $pending;
		} finally {
			$this->unlock_preview( $id );
		}
	}

	/**
	 * The job: half an hour after a start (`started` > 0), deletes at Prodigi
	 * what that preview left behind, leaving a newer preview of the draft
	 * alone; with `started` 0, tries again what a delete left behind (at
	 * most five times, ten minutes apart). Never throws.
	 *
	 * @param mixed $version_id Draft version.
	 * @param mixed $started    When the preview started; 0 for what was left behind.
	 * @param mixed $tries      Tries so far of what was left behind.
	 */
	public function clean_preview( mixed $version_id, mixed $started, mixed $tries = 0 ): void {
		$id      = is_numeric( $version_id ) ? (int) $version_id : 0;
		$started = is_numeric( $started ) ? (int) $started : 0;
		$tries   = is_numeric( $tries ) ? (int) $tries : 0;

		if ( $id < 1 ) {
			return;
		}

		if ( $started > 0 ) {
			// A poll moving the preview on would write its state back after the delete (review 62.3): wait for it.
			if ( ! $this->lock_preview( $id ) ) {
				$this->queue->enqueue( self::PREVIEW_HOOK, array( $id, $started ), MINUTE_IN_SECONDS );

				return;
			}

			try {
				$state = get_transient( self::PREVIEW . $id );

				if ( is_array( $state ) && (int) ( $state['started'] ?? 0 ) === $started && 'done' !== ( $state['phase'] ?? '' ) ) {
					$this->drop_preview( $id, $state );
				}
			} finally {
				$this->unlock_preview( $id );
			}

			return;
		}

		$left = get_transient( self::PREVIEW_LEFT . $id );
		$keep = array();

		foreach ( is_array( $left ) ? $left : array() as $saved ) {
			$rest = is_array( $saved ) ? $this->remove_saved( $saved ) : array();

			if ( array() !== $rest ) {
				$keep[] = $rest;
			}
		}

		if ( array() === $keep ) {
			delete_transient( self::PREVIEW_LEFT . $id );

			return;
		}

		if ( $tries >= self::PREVIEW_CLEAN_TRIES ) {
			delete_transient( self::PREVIEW_LEFT . $id );
			$this->logger->warning( 'What a Prodigi preview saved could not be deleted; delete it in Prodigi\'s dashboard.', array( 'version_id' => $id ) );

			return;
		}

		set_transient( self::PREVIEW_LEFT . $id, $keep, DAY_IN_SECONDS );
		$this->queue->enqueue( self::PREVIEW_HOOK, array( $id, 0, $tries + 1 ), self::PREVIEW_RETRY );
	}

	/**
	 * Starts a mockup per side in the preview's colour. Each started mockup
	 * is kept in the state at once, so a round after a NOT_READY asks only
	 * for the rest and a failure still deletes them.
	 *
	 * @param int                  $id    Draft version.
	 * @param array<string, mixed> $state The preview's state.
	 * @return array<string, mixed> The new state; still in its `assets` phase while an asset is not ready.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 * @throws DatabaseException When the draft cannot be read.
	 */
	private function preview_mockups( int $id, array $state ): array {
		$version  = $this->products->version( $id );
		$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );
		$base     = null === $version ? null : $this->bases->find( (int) $version['base_id'] );
		$color    = null === $version || null === $provider || null === $base ? null : ( $this->chosen( $version, $base, $provider['variants'] )[ (string) ( $state['color'] ?? '' ) ] ?? null );

		if ( null === $version || null === $provider || null === $color ) {
			self::fail( ProdigiException::INVALID );
		}

		$wanted = array();

		foreach ( is_array( $state['assets'] ?? null ) ? $state['assets'] : array() as $side => $asset ) {
			foreach ( self::scenes( $provider ) as $scene ) {
				$wanted[] = array(
					'side'  => (string) $side,
					'color' => (string) ( $state['color'] ?? '' ),
					'asset' => (string) $asset,
					'sku'   => $color['sku'],
					'area'  => $provider['placements'][ (string) $side ] ?? '',
					'scene' => $scene,
				);
			}
		}

		return $this->start_mockups(
			$state,
			$wanted,
			static function ( array $kept ) use ( $id ): void {
				set_transient( self::PREVIEW . $id, $kept, self::PREVIEW_TTL );
			}
		);
	}

	/**
	 * Starts the wanted mockups not started yet, one per asset, SKU, print
	 * area and scene; one Prodigi has no mockup of is kept as `false`. Each
	 * started mockup is kept at once (`$keep`), so a failure later still
	 * deletes it.
	 *
	 * @phpstan-param list<array{side: string, color: string, asset: string, sku: string, area: string, scene: string}> $wanted
	 * @phpstan-param callable(array<string, mixed>): void $keep
	 *
	 * @param array<string, mixed> $map    What the preview or task keeps; `made` holds the mockups by key.
	 * @param array<mixed>         $wanted The mockups wanted, a side's scenes in their order.
	 * @param callable             $keep   Stores the map.
	 * @return array<string, mixed> The map, in its `mockups` phase once every one is started.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	private function start_mockups( array $map, array $wanted, callable $keep ): array {
		$made = is_array( $map['made'] ?? null ) ? $map['made'] : array();

		foreach ( $wanted as $entry ) {
			$key = self::mockup_key( $entry['asset'], $entry['sku'], $entry['area'], $entry['scene'] );

			if ( array_key_exists( $key, $made ) ) {
				continue;
			}

			try {
				$made[ $key ] = $this->api->create_mockup( $entry['asset'], $entry['sku'], $entry['area'], $entry['scene'] );
			} catch ( ProdigiException $e ) {
				if ( ProdigiException::NOT_READY === $e->reason() ) {
					$map['made'] = $made;

					return $map;
				}

				if ( ProdigiException::UNAVAILABLE !== $e->reason() ) {
					throw $e;
				}

				// Prodigi has no mockup of it: the creator's image stays for this side.
				$made[ $key ] = false;
				$this->logger->info(
					'Prodigi has no mockup of a side; the creator\'s image stays.',
					array(
						'sku'        => $entry['sku'],
						'print_area' => $entry['area'],
						'scene'      => $entry['scene'],
					)
				);
			}

			$map['made'] = $made;
			$keep( $map );
		}

		$map['made']    = $made;
		$map['phase']   = 'mockups';
		$map['mockups'] = array_map(
			static fn( array $entry ): array => array(
				'side'  => $entry['side'],
				'color' => $entry['color'],
				'key'   => self::mockup_key( $entry['asset'], $entry['sku'], $entry['area'], $entry['scene'] ),
			),
			$wanted
		);

		return $map;
	}

	/**
	 * The key of a mockup: its asset, SKU, print area and scene (none for
	 * Prodigi's default).
	 *
	 * @param string $asset Asset.
	 * @param string $sku   Catalogue variant.
	 * @param string $area  Print area.
	 * @param string $scene Scene, or empty.
	 */
	private static function mockup_key( string $asset, string $sku, string $area, string $scene = '' ): string {
		return $asset . '|' . $sku . '|' . $area . ( '' === $scene ? '' : '|' . $scene );
	}

	/**
	 * The finished mockups' URLs by slot and colour when all are done, else
	 * null; one look per mockup, and none for a side Prodigi has no mockup
	 * of. The first scene made of a side takes its slot; every other is an extra
	 * shop image, `_scene-<n>` numbered per colour (step 62.4).
	 *
	 * @param array<string, mixed> $map What the preview or task keeps.
	 * @return array<string, array<string, string>>|null
	 * @throws ProdigiException When Prodigi refuses or fails, or a mockup failed.
	 */
	private function finished( array $map ): ?array {
		$made   = is_array( $map['made'] ?? null ) ? $map['made'] : array();
		$seen   = array();
		$urls   = array();
		$extras = array();

		foreach ( is_array( $map['mockups'] ?? null ) ? $map['mockups'] : array() as $entry ) {
			$key = is_array( $entry ) ? (string) ( $entry['key'] ?? '' ) : '';

			if ( ! is_string( $made[ $key ] ?? null ) ) {
				continue;
			}

			if ( ! isset( $seen[ $key ] ) ) {
				$mockup = $this->api->mockup( explode( '|', $key, 2 )[0], $made[ $key ] );
				$status = $mockup['status'] ?? '';
				$url    = is_array( $mockup['result'] ?? null ) && is_string( $mockup['result']['url'] ?? null ) ? $mockup['result']['url'] : '';

				if ( 'failed' === $status ) {
					self::fail( ProdigiException::FAILED );
				}

				if ( 'completed' !== $status || '' === $url ) {
					return null;
				}

				$seen[ $key ] = $url;
			}

			$color = (string) ( $entry['color'] ?? '' );
			$slot  = (string) ( $entry['side'] ?? '' );

			// The first scene Prodigi made of a side takes the side's place, also when an earlier one was unavailable (review 62.4).
			if ( isset( $urls[ $slot ][ $color ] ) ) {
				$extras[ $color ] = ( $extras[ $color ] ?? -1 ) + 1;
				$slot             = SubmissionFiles::SCENE . $extras[ $color ];
			}

			$urls[ $slot ][ $color ] = $seen[ $key ];
		}

		return $urls;
	}

	/**
	 * The preview's mockups as data URLs when all are done, else null; an
	 * empty list when Prodigi has no mockup of any side.
	 *
	 * @param array<string, mixed> $state The preview's state.
	 * @return list<array{side: string, color: string, url: string}>|null
	 * @throws ProdigiException When Prodigi refuses or fails, or a mockup failed or is not an image.
	 */
	private function preview_images( array $state ): ?array {
		$urls = $this->finished( $state );

		if ( null === $urls ) {
			return null;
		}

		$images = array();

		foreach ( $urls as $side => $colors ) {
			foreach ( $colors as $color => $url ) {
				try {
					$bytes = $this->api->download( $url );
				} catch ( ProdigiException $e ) {
					// `completed` comes before the image (2026-11-28): look again at the next poll.
					if ( ProdigiException::NOT_READY === $e->reason() ) {
						return null;
					}

					throw $e;
				}

				$info = getimagesizefromstring( $bytes );

				if ( ! is_array( $info ) || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png' ), true ) ) {
					self::fail( ProdigiException::INVALID );
				}

				$images[] = array(
					'side'  => (string) $side,
					'color' => (string) $color,
					'url'   => 'data:' . $info['mime'] . ';base64,' . base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image for the dashboard's CSP.
				);
			}
		}

		return $images;
	}

	/**
	 * Deletes what the finished preview saved at Prodigi and keeps its images
	 * for a while (not when they are too large to keep).
	 *
	 * @param int                                                   $id     Draft version.
	 * @param array<string, mixed>                                  $state  The preview's state.
	 * @param list<array{side: string, color: string, url: string}> $images The images.
	 */
	private function finish_preview( int $id, array $state, array $images ): void {
		$this->release_saved( $id, $state );

		if ( array_sum( array_map( static fn( array $image ): int => strlen( $image['url'] ), $images ) ) > self::PREVIEW_KEEP_BYTES ) {
			delete_transient( self::PREVIEW . $id );

			return;
		}

		set_transient(
			self::PREVIEW . $id,
			array(
				'started' => (int) ( $state['started'] ?? 0 ),
				'phase'   => 'done',
				'images'  => $images,
			),
			self::PREVIEW_DONE_TTL
		);
	}

	/**
	 * The images a finished preview kept.
	 *
	 * @param array<string, mixed> $state The preview's state.
	 * @return list<array{side: string, color: string, url: string}>
	 */
	private static function stored_images( array $state ): array {
		$images = array();

		foreach ( is_array( $state['images'] ?? null ) ? $state['images'] : array() as $image ) {
			if ( is_array( $image ) && is_string( $image['side'] ?? null ) && is_string( $image['color'] ?? null ) && is_string( $image['url'] ?? null ) ) {
				$images[] = array(
					'side'  => $image['side'],
					'color' => $image['color'],
					'url'   => $image['url'],
				);
			}
		}

		return $images;
	}

	/**
	 * Deletes what a preview saved at Prodigi and forgets it.
	 *
	 * @param int   $id    Draft version.
	 * @param mixed $state The preview's state, or anything else for none.
	 */
	private function drop_preview( int $id, mixed $state ): void {
		if ( is_array( $state ) ) {
			$this->release_saved( $id, $state );
		}

		delete_transient( self::PREVIEW . $id );
	}

	/**
	 * Deletes what was saved at Prodigi; what could not be deleted is kept
	 * and tried again later by the job.
	 *
	 * @param int                  $id    Draft version.
	 * @param array<string, mixed> $saved `made`, `product`, `products` and `assets`.
	 */
	private function release_saved( int $id, array $saved ): void {
		$rest = $this->remove_saved( $saved );

		if ( array() === $rest ) {
			return;
		}

		$left   = get_transient( self::PREVIEW_LEFT . $id );
		$left   = is_array( $left ) ? $left : array();
		$left[] = $rest;

		set_transient( self::PREVIEW_LEFT . $id, $left, DAY_IN_SECONDS );

		if ( ! $this->queue->has_pending( self::PREVIEW_HOOK, array( $id, 0, 1 ) ) ) {
			$this->queue->enqueue( self::PREVIEW_HOOK, array( $id, 0, 1 ), self::PREVIEW_RETRY );
		}
	}

	/**
	 * Deletes the mockups, the products saved before 2.7.0 and the assets
	 * one by one, so one refused delete does not keep the others; never
	 * throws. A mockup outlives its asset (tried 2026-11-28), so it is
	 * deleted on its own; one already gone counts as deleted.
	 *
	 * @param array<string, mixed> $saved `made`, `product`, `products` and `assets`.
	 * @return array{made?: array<string, string>, products?: list<string>, assets?: list<string>} What could not be deleted.
	 */
	private function remove_saved( array $saved ): array {
		$products = array_merge( is_string( $saved['product'] ?? null ) ? array( $saved['product'] ) : array(), is_array( $saved['products'] ?? null ) ? array_values( $saved['products'] ) : array() );
		$rest     = array();

		foreach ( is_array( $saved['made'] ?? null ) ? $saved['made'] : array() as $key => $mockup ) {
			if ( ! is_string( $mockup ) ) {
				continue;
			}

			try {
				$this->api->delete_mockup( explode( '|', (string) $key, 2 )[0], $mockup );
			} catch ( ProdigiException $e ) {
				if ( ProdigiException::NOT_FOUND !== $e->reason() ) {
					$rest['made'][ (string) $key ] = $mockup;
					$this->left_behind( $e );
				}
			}
		}

		foreach ( array_unique( array_filter( $products, 'is_string' ) ) as $product ) {
			try {
				$this->api->delete_product( $product );
			} catch ( ProdigiException $e ) {
				$rest['products'][] = $product;
				$this->left_behind( $e );
			}
		}

		foreach ( is_array( $saved['assets'] ?? null ) ? $saved['assets'] : array() as $asset ) {
			try {
				$this->api->delete_asset( (string) $asset );
			} catch ( ProdigiException $e ) {
				$rest['assets'][] = (string) $asset;
				$this->left_behind( $e );
			}
		}

		return $rest;
	}

	/**
	 * What the log keeps of a refusal: the call and Prodigi's own message
	 * (never the key).
	 *
	 * @param int              $id Version.
	 * @param ProdigiException $e  The refusal.
	 * @return array<string, int|string>
	 */
	private static function refusal( int $id, ProdigiException $e ): array {
		return array(
			'version_id' => $id,
			'reason'     => $e->reason(),
			'call'       => $e->call,
			'detail'     => $e->detail,
		);
	}

	/**
	 * Logs a delete Prodigi refused.
	 *
	 * @param ProdigiException $e The refusal.
	 */
	private function left_behind( ProdigiException $e ): void {
		$this->logger->warning(
			'What was saved at Prodigi for a mockup could not be deleted.',
			array(
				'reason' => $e->reason(),
				'call'   => $e->call,
			)
		);
	}

	/**
	 * Takes the draft's preview lock; false when another request holds it.
	 *
	 * @param int $id Draft version.
	 */
	private function lock_preview( int $id ): bool {
		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::PREVIEW . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		return is_numeric( $acquired ) && 1 === (int) $acquired;
	}

	/**
	 * Releases the draft's preview lock.
	 *
	 * @param int $id Draft version.
	 */
	private function unlock_preview( int $id ): void {
		$wpdb = $this->wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::PREVIEW . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
	}

	/**
	 * One round of the version's task (the job); never throws.
	 *
	 * @param mixed $version_id Version.
	 */
	public function run( mixed $version_id ): void {
		$id   = is_numeric( $version_id ) ? (int) $version_id : 0;
		$wpdb = $this->wpdb;

		if ( $id < 1 ) {
			return;
		}

		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		if ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) {
			$this->schedule( $id, self::POLL_DELAY );

			return;
		}

		try {
			$this->step( $id );
		} catch ( ProdigiException $e ) {
			if ( ProdigiException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $id, $e->retry_after );
			} else {
				$this->logger->warning( 'Prodigi refused a call for the mockups of a design.', self::refusal( $id, $e ) );
				$this->failed( $id, $e->reason() );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The Prodigi mockups of a design failed.',
				array(
					'version_id' => $id,
					'exception'  => $e::class,
				)
			);
			$this->failed( $id, 'error' );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
		}
	}

	/**
	 * One round: moves the task on through its phases.
	 *
	 * @param int $id Version.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 * @throws DatabaseException When the designer's data cannot be read or stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function step( int $id ): void {
		$version  = $this->products->version( $id );
		$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );
		$base     = null === $version ? null : $this->bases->find( (int) $version['base_id'] );
		$task     = $this->task( $id );

		if ( null === $version || null === $task || DesignerProductRepository::PENDING !== $version['status'] ) {
			// Withdrawn or decided meanwhile: nothing more to do, and nothing to leave at Prodigi.
			if ( null !== $task ) {
				$this->clean_up( $task );
			}

			return;
		}

		if ( null === $provider || null === $base ) {
			$this->failed( $id, 'error' );

			return;
		}

		$map = json_decode( (string) $task['result'], true );
		$map = is_array( $map ) ? $map : array();

		if ( ProviderTaskRepository::QUEUED === $task['status'] || 'sending' === ( $map['phase'] ?? '' ) ) {
			$map = $this->send_assets( $id, $version, $provider['placements'], $map, (int) $task['id'] );
		}

		$phase = (string) ( $map['phase'] ?? '' );

		if ( 'assets' === $phase && $this->assets_ready( $map ) ) {
			$map = $this->make_mockups( $version, $provider, $base, $map, (int) $task['id'] );
		} elseif ( 'mockups' === $phase ) {
			$done = $this->collect( $id, $map );

			if ( $done ) {
				$this->clean_up( $task );
				$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::DONE ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				$this->products->set_mockup_state( $id, PrintfulMockups::READY );

				return;
			}
		}

		$attempts = (int) $task['attempts'] + 1;

		if ( self::MAX_POLLS <= $attempts ) {
			$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::FAILED, 'attempts' => $attempts, 'error' => 'timeout', 'result' => (string) wp_json_encode( $map ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->failed( $id, 'task' );

			return;
		}

		$this->tasks->update(
			(int) $task['id'],
			array(
				'status'   => ProviderTaskRepository::PENDING,
				'attempts' => $attempts,
				'result'   => (string) wp_json_encode( $map ),
			)
		);
		// Mockups asked for and an asset not ready yet (NOT_READY): Prodigi says to ask again in a few seconds.
		$now     = (string) ( $map['phase'] ?? '' );
		$waiting = 'assets' === $now && isset( $map['made'] );

		$this->schedule( $id, $waiting ? self::NOT_READY_DELAY : self::POLL_DELAY );
	}

	/**
	 * The version's task, or null.
	 *
	 * @param int $id Version.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 */
	private function task( int $id ): ?array {
		foreach ( $this->tasks->for_version( $id ) as $task ) {
			if ( ProdigiCatalog::SOURCE === $task['provider'] ) {
				return $task;
			}
		}

		return null;
	}

	/**
	 * Sends each used side's print file to Prodigi. Each asset is stored in
	 * the task at once (phase `sending`, status pending), so a 429 or a
	 * failure halfway goes on from there or still deletes what was sent
	 * (review 62.3).
	 *
	 * @param int                   $id         Version.
	 * @param array<string, mixed>  $version    Version.
	 * @param array<string, string> $placements Print area by side.
	 * @param array<string, mixed>  $map        What the task keeps.
	 * @param int                   $task       Task.
	 * @return array<string, mixed> What the task keeps.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function send_assets( int $id, array $version, array $placements, array $map, int $task ): array {
		$map['phase']  = 'sending';
		$map['assets'] = is_array( $map['assets'] ?? null ) ? $map['assets'] : array();

		// Every design's print files; a colour design's asset is keyed "side@id" (ADR-096).
		foreach ( array_keys( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) ) ) as $part ) {
			foreach ( self::sides( $version, $placements, (string) $part ) as $side ) {
				$key = self::asset_key( $side, (string) $part );

				if ( isset( $map['assets'][ $key ] ) ) {
					continue;
				}

				$map['assets'][ $key ] = $this->api->ingest_asset( SignedPrintFiles::url( $id, $side, null, (string) $part ), (string) $version['title'] . ' ' . $side );
				$this->tasks->update(
					$task,
					array(
						'status' => ProviderTaskRepository::PENDING,
						'result' => (string) wp_json_encode( $map ),
					)
				);
			}
		}

		$map['phase'] = 'assets';

		return $map;
	}

	/**
	 * The key of a design's asset: the side, with "@id" for a colour design (ADR-096).
	 *
	 * @param string $side Side.
	 * @param string $part A design's id, or SHARED.
	 */
	private static function asset_key( string $side, string $part ): string {
		return ColorDesigns::SHARED === $part ? $side : $side . '@' . $part;
	}

	/**
	 * An asset key's side and design.
	 *
	 * @param string $key Asset key.
	 * @return array{0: string, 1: string}
	 */
	private static function split_asset( string $key ): array {
		$parts = explode( '@', $key, 2 );

		return array( $parts[0], $parts[1] ?? ColorDesigns::SHARED );
	}

	/**
	 * Whether every asset is ready.
	 *
	 * @param array<string, mixed> $map What the task keeps.
	 * @throws ProdigiException When Prodigi refuses or fails, or an asset failed.
	 */
	private function assets_ready( array $map ): bool {
		foreach ( is_array( $map['assets'] ?? null ) ? $map['assets'] : array() as $asset ) {
			$status = $this->api->asset_status( (string) $asset );

			if ( 'failed' === $status ) {
				self::fail( ProdigiException::FAILED );
			}

			if ( 'ready' !== $status ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Starts a mockup per side and SKU of every design (ADR-096): colours
	 * that share an SKU share its mockup. Each started mockup is stored in
	 * the task at once, so a failure later still deletes it.
	 *
	 * @phpstan-param array{ref: string, placements: array<string, string>, variants: array<string, array<string, string>>} $provider
	 *
	 * @param array<string, mixed> $version  Version.
	 * @param array                $provider The base product's provider data.
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $map      What the task keeps.
	 * @param int                  $task     Task.
	 * @return array<string, mixed> What the task keeps; still in its `assets` phase while an asset is not ready.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function make_mockups( array $version, array $provider, BaseProduct $base, array $map, int $task ): array {
		$colors = $this->chosen( $version, $base, $provider['variants'] );

		if ( array() === $colors ) {
			self::fail( ProdigiException::INVALID );
		}

		$design = json_decode( (string) $version['design'], true );
		$design = is_array( $design ) ? $design : array();
		$parts  = ColorDesigns::parts( $design, array_map( 'strval', array_keys( $colors ) ) );
		$assets = is_array( $map['assets'] ?? null ) ? $map['assets'] : array();
		$wanted = array();

		foreach ( $parts as $part => $keys ) {
			$own = array_intersect_key( $colors, array_flip( $keys ) );

			foreach ( $assets as $key => $asset ) {
				[ $side, $of ] = self::split_asset( (string) $key );

				if ( (string) $part !== $of ) {
					continue;
				}

				foreach ( $own as $color => $chosen ) {
					foreach ( self::scenes( $provider ) as $scene ) {
						$wanted[] = array(
							'side'  => $side,
							'color' => (string) $color,
							'asset' => (string) $asset,
							'sku'   => $chosen['sku'],
							'area'  => $provider['placements'][ $side ] ?? '',
							'scene' => $scene,
						);
					}
				}
			}
		}

		return $this->start_mockups(
			$map,
			$wanted,
			function ( array $kept ) use ( $task ): void {
				$this->tasks->update( $task, array( 'result' => (string) wp_json_encode( $kept ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}
		);
	}

	/**
	 * Polls the mockups; when all are done, stores them. A side Prodigi has
	 * no mockup of keeps the creator's image; an image not there yet is
	 * looked for again at the next round.
	 *
	 * @param int                  $id  Version.
	 * @param array<string, mixed> $map What the task keeps.
	 * @return bool Whether all are stored.
	 * @throws ProdigiException When Prodigi refuses or fails or a mockup failed; a DatabaseException when it cannot be stored, a DesignerException when a mockup is not a valid image.
	 */
	private function collect( int $id, array $map ): bool {
		$urls = $this->finished( $map );

		if ( null === $urls ) {
			return false;
		}

		if ( array() === $urls ) {
			return true;
		}

		try {
			$this->store( $id, $urls );
		} catch ( ProdigiException $e ) {
			// `completed` comes before the image (2026-11-28): look again at the next round.
			if ( ProdigiException::NOT_READY === $e->reason() ) {
				return false;
			}

			throw $e;
		}

		return true;
	}

	/**
	 * Downloads the mockups and puts them in place of the browser's.
	 *
	 * @param int                                  $id   Version.
	 * @param array<string, array<string, string>> $urls URL by side and colour.
	 * @throws ProdigiException When a mockup cannot be downloaded.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function store( int $id, array $urls ): void {
		$stored = array();
		$names  = array();
		$bodies = array();
		$done   = false;

		try {
			foreach ( $urls as $side => $colors ) {
				foreach ( $colors as $color => $url ) {
					// Colours that share an SKU share its mockup: one download, a file of its own per colour.
					$bodies[ $url ]          ??= $this->api->download( $url );
					$stored[ $side ][ $color ] = $this->keep( $bodies[ $url ] );
					$names[]                   = $stored[ $side ][ $color ]['file'] ?? null;
				}
			}
			$done = true;
		} finally {
			// Files stored before a failure are never referenced: delete them.
			if ( ! $done ) {
				foreach ( array_filter( $names, 'is_string' ) as $name ) {
					$this->files->delete( $name );
				}
			}
		}

		$replaced = array();
		$version  = $this->products->version( $id );
		$files    = SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null );

		foreach ( $stored as $side => $colors ) {
			foreach ( $colors as $color => $file ) {
				$replaced[]                          = $files['mockups'][ $side ][ $color ]['file'] ?? null;
				$files['mockups'][ $side ][ $color ] = $file;
			}
		}

		// Extra images of a colour from an earlier submission that this one has not made again (review 62.4).
		$renewed = array();

		foreach ( $stored as $colors ) {
			$renewed += array_fill_keys( array_map( 'strval', array_keys( $colors ) ), true );
		}

		foreach ( $files['mockups'] as $key => $colors ) {
			if ( ! SubmissionFiles::is_scene( (string) $key ) ) {
				continue;
			}

			foreach ( array_keys( $colors ) as $color ) {
				if ( ! isset( $stored[ $key ][ $color ] ) && isset( $renewed[ (string) $color ] ) ) {
					$replaced[] = $files['mockups'][ $key ][ $color ]['file'] ?? null;
					unset( $files['mockups'][ $key ][ $color ] );
				}
			}

			if ( array() === $files['mockups'][ $key ] ) {
				unset( $files['mockups'][ $key ] );
			}
		}

		if ( ! $this->products->set_pending_files( $id, (string) wp_json_encode( $files ) ) ) {
			$replaced = $names;
		}

		foreach ( array_filter( $replaced, 'is_string' ) as $name ) {
			$this->files->delete( $name );
		}
	}

	/**
	 * A downloaded mockup as a stored designer file.
	 *
	 * @param string $body The download.
	 * @return array<string, mixed>
	 * @throws ProdigiException When it cannot be written.
	 * @throws DesignerException When it is not a valid image.
	 */
	private function keep( string $body ): array {
		$path = DesignerFiles::temporary_path( 'merchboard-mockup' );

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the download.
			self::fail( ProdigiException::INVALID );
		}

		$type = wp_getimagesize( $path );
		$name = is_array( $type ) && IMAGETYPE_PNG === $type[2] ? 'mockup.png' : 'mockup.jpg';

		try {
			return $this->files->store(
				array(
					'name'     => $name,
					'tmp_name' => $path,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $body ),
				)
			);
		} finally {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Deletes what the task saved at Prodigi. A file left behind must not
	 * cost the design its mockups, so a refused delete is only logged.
	 *
	 * @param array<string, mixed> $task Task row.
	 */
	private function clean_up( array $task ): void {
		$map = json_decode( (string) $task['result'], true );

		// Each delete on its own: one refused delete must not keep the others (review 40.7).
		$this->remove_saved( is_array( $map ) ? $map : array() );
	}

	/**
	 * The SKU of each chosen colour (the first chosen size it has), with the
	 * colour as an attribute unless it is "Standard". `fromConfig` takes the
	 * SKU only (phase 62).
	 *
	 * @param array<string, mixed>                 $version Version.
	 * @param BaseProduct                          $base    Base product.
	 * @param array<string, array<string, string>> $known   SKU by colour key and size.
	 * @return array<string, array{sku: string, attributes: array<string, string>}>
	 */
	private function chosen( array $version, BaseProduct $base, array $known ): array {
		$chosen = json_decode( (string) $version['colors'], true );
		$sizes  = json_decode( (string) $version['sizes'], true );
		$names  = array_column( $base->colors, 'name', 'key' );
		$map    = array();

		foreach ( is_array( $chosen ) ? $chosen : array() as $key ) {
			foreach ( is_array( $sizes ) ? $sizes : array() as $size ) {
				$sku  = $known[ (string) $key ][ (string) $size ] ?? null;
				$name = (string) ( $names[ (string) $key ] ?? '' );

				if ( null !== $sku && ! isset( $map[ (string) $key ] ) ) {
					$map[ (string) $key ] = array(
						'sku'        => $sku,
						'attributes' => GelatoCatalog::STANDARD_COLOR === $name || '' === $name ? array() : array( 'color' => $name ),
					);
				}
			}
		}

		return $map;
	}

	/**
	 * The version's used sides of a design with a print area, in the base
	 * product's order.
	 *
	 * @param array<string, mixed>  $version    Version.
	 * @param array<string, string> $placements Print area by side.
	 * @param string                $part       A design's id (ADR-096); SHARED for the shared design.
	 * @return list<string>
	 */
	private static function sides( array $version, array $placements, string $part = ColorDesigns::SHARED ): array {
		$used = SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) )[ $part ] ?? array();

		return array_values( array_filter( array_map( 'strval', array_keys( $placements ) ), static fn( string $side ): bool => isset( $used[ $side ] ) ) );
	}

	/**
	 * Marks the mockups failed, deletes what was saved and tells the
	 * administrator once.
	 *
	 * @param int    $id     Version.
	 * @param string $reason Reason.
	 */
	private function failed( int $id, string $reason ): void {
		try {
			$task = $this->task( $id );

			if ( null !== $task ) {
				$this->clean_up( $task );
				$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::FAILED ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}

			$this->products->set_mockup_state( $id, PrintfulMockups::FAILED );
			$version = $this->products->version( $id );
		} catch ( Throwable ) {
			return;
		}

		$this->logger->warning(
			'Prodigi could not make the mockups of a design; the creator\'s images stay.',
			array(
				'version_id' => $id,
				'reason'     => $reason,
			)
		);

		if ( null !== $version ) {
			do_action(
				'merchboard_notify',
				DesignerNotifications::MOCKUPS_FAILED,
				(int) $version['creator_id'],
				array(
					'title'    => (string) $version['title'],
					'reason'   => 'task' === $reason ? 'prodigi_task' : $reason,
					'provider' => 'Prodigi',
				),
				'designer_mockups:' . $id
			);
		}
	}

	/**
	 * Queues the next round; false when the queue refused it.
	 *
	 * @param int $id    Version.
	 * @param int $delay Seconds.
	 */
	private function schedule( int $id, int $delay ): bool {
		if ( $this->queue->enqueue( self::HOOK, array( $id ), $delay ) ) {
			return true;
		}

		$this->logger->warning( 'The Prodigi mockups of a design could not be queued.', array( 'version_id' => $id ) );

		return false;
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason ProdigiException reason.
	 * @throws ProdigiException Always.
	 */
	private static function fail( string $reason ): never {
		throw new ProdigiException( $reason );
	}
}
