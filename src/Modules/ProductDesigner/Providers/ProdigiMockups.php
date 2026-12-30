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
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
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
 * **Without the backdrop (phase 63):** a mockup is stored as a PNG cut by
 * its scene's fixed shape (ProdigiMasks). A shape the base product lacks is
 * made in the same task: phase 1 also uploads a one-colour reference of each
 * side concerned, phase 2 makes its mockups beside the design's, and phase 3
 * keeps their shapes before it cuts. A shape that cannot be made leaves the
 * images as they are; it never fails the task.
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

	/**
	 * Rounds before the task gives up, whatever the time; MAX_WAIT ends it
	 * first (2026-12-29: 40 rounds of 10 s while Prodigi made an asset's
	 * previews ended a mousemat's task after some 7 minutes).
	 */
	private const MAX_POLLS = 200;

	/**
	 * Seconds from the task's first round before it gives up (2026-12-29).
	 */
	private const MAX_WAIT = 30 * MINUTE_IN_SECONDS;

	// Calls in a row without any answer (a timeout or a dropped connection) before the task gives up (phase 64).
	private const UNREACHABLE_TRIES = 3;

	/**
	 * Seconds before asking again while an asset's previews are made.
	 */
	private const NOT_READY_DELAY = 10;

	/**
	 * The slot of a reference's mockup among the finished ones (phase 63);
	 * no side key can be it.
	 */
	private const SHAPE = '#shape';

	/**
	 * Rounds a reference may take before the design's mockups go on without
	 * it (phase 63; about six minutes).
	 */
	private const SHAPE_PATIENCE = 12;

	/**
	 * The shapes of Prodigi's scenes (phase 63).
	 *
	 * @var ProdigiMasks
	 */
	private ProdigiMasks $masks;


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
	 * Seconds a preview waits, times the tries, after a call without an
	 * answer before Prodigi is asked again.
	 */
	private const PREVIEW_WAIT = 15;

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
		$this->masks = new ProdigiMasks( $bases, $files );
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
	 * administrator's (step 62.4) among the product's scenes by the list
	 * (step 79.1, ADR-138), else the first of them; none when the
	 * administrator ticked none or the product has no mockups. For an SKU,
	 * only the scenes of its set and not refused for it on the print area
	 * before (step 79.4: `sku|print area|scene`); none for an SKU without
	 * mockups by the list.
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param string               $sku      Prodigi's SKU, or '' for the product.
	 * @param string               $area     The print area the SKU is asked on first.
	 * @return list<string>
	 */
	private static function scenes( array $provider, string $sku = '', string $area = '' ): array {
		$ref     = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';
		$chosen  = $provider['prodigi_scenes'] ?? null;
		$offered = ProdigiScenes::offered( $provider );

		if ( ProdigiScenes::none( $ref ) ) {
			return array();
		}

		// The page shows the first scene ticked before the administrator chose.
		$scenes = is_array( $chosen ) ? array_values( array_intersect( $offered, $chosen ) ) : array_slice( $offered, 0, 1 );

		if ( '' === $sku ) {
			return $scenes;
		}

		$listed  = ProdigiScenes::listed( $ref, $sku );
		$refused = is_array( $provider['prodigi_refused'] ?? null ) ? $provider['prodigi_refused'] : array();

		return array_values( array_filter( $scenes, static fn( string $scene ): bool => in_array( $scene, $listed, true ) && ! in_array( $sku . '|' . $area . '|' . $scene, $refused, true ) ) );
	}

	/**
	 * The print areas to ask an SKU's mockup of a side on, first to last
	 * (step 79.4, ADR-140: ProdigiScenes::mockup_areas()); the side's own
	 * when the list knows none.
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param string               $sku      Prodigi's SKU.
	 * @param string               $side     The side.
	 * @return list<string>
	 */
	private static function areas( array $provider, string $sku, string $side ): array {
		$areas = ProdigiScenes::mockup_areas( $provider, $sku, $side );
		$own   = is_array( $provider['placements'] ?? null ) ? (string) ( $provider['placements'][ $side ] ?? '' ) : '';

		return array() === $areas ? array( $own ) : $areas;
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

			$colors = $this->chosen( $version, $base, $provider['variants'], '', $provider );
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
					$state['assets'][ $side ] = $this->api->ingest_asset( self::print_url( $id, $side, $part, $provider ), (string) $version['title'] . ' ' . $side );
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

				// No answer, a 5xx or a 409 (the owner's draft on stg, 2026-12-13: fromConfig timed out after 15 s): asked again a little later.
				if ( $e->retryable() && is_array( $stored ) && (int) ( $stored['unreachable'] ?? 0 ) < self::UNREACHABLE_TRIES ) {
					$tries                 = (int) ( $stored['unreachable'] ?? 0 ) + 1;
					$stored['unreachable'] = $tries;
					$stored['checked']     = time() + self::PREVIEW_WAIT * $tries;

					// A mockup asked for without an answer may exist all the same: adopted, not made twice (start_mockups()).
					if ( 'assets' === ( $stored['phase'] ?? '' ) && ( $e->unreachable || $e->status >= 500 ) ) {
						$stored['lost'] = true;
					}

					set_transient( self::PREVIEW . $id, $stored, self::PREVIEW_TTL );
					$this->logger->info( 'Prodigi did not answer a call for the photos of a draft; it is asked again.', self::refusal( $id, $e ) );

					return $pending;
				}

				$this->drop_preview( $id, $stored );
				$this->logger->warning( 'Prodigi could not make the photos of a draft.', self::refusal( $id, $e ) );

				throw $e;
			}

			// A round that got its answers starts the count of calls without an answer over.
			unset( $state['unreachable'] );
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
		$color    = null === $version || null === $provider || null === $base ? null : ( $this->chosen( $version, $base, $provider['variants'], '', $provider )[ (string) ( $state['color'] ?? '' ) ] ?? null );

		if ( null === $version || null === $provider || null === $base || null === $color ) {
			self::fail( ProdigiException::INVALID );
		}

		$wanted = array();

		foreach ( is_array( $state['assets'] ?? null ) ? $state['assets'] : array() as $side => $asset ) {
			// Step 78.4: the side in a size it belongs to.
			$sku = $this->chosen( $version, $base, $provider['variants'], (string) $side, $provider )[ (string) ( $state['color'] ?? '' ) ]['sku'] ?? $color['sku'];

			// Step 79.4 (ADR-140): the list's print area of the SKU first, the others if Prodigi refuses it.
			$areas = self::areas( $provider, $sku, (string) $side );

			foreach ( self::scenes( $provider, $sku, $areas[0] ) as $scene ) {
				$wanted[] = array(
					'side'  => (string) $side,
					'color' => (string) ( $state['color'] ?? '' ),
					'asset' => (string) $asset,
					'sku'   => $sku,
					'area'  => $areas[0],
					'areas' => $areas,
					'own'   => $provider['placements'][ (string) $side ] ?? '',
					'scene' => $scene,
				);
			}
		}

		$state = $this->start_mockups(
			$state,
			$wanted,
			static function ( array $kept ) use ( $id ): void {
				set_transient( self::PREVIEW . $id, $kept, self::PREVIEW_TTL );
			}
		);
		$this->refused( (int) $version['base_id'], $state );

		return $state;
	}

	/**
	 * Starts the wanted mockups not started yet, one per asset, SKU, print
	 * area and scene; one Prodigi has no mockup of is kept as `false`. Each
	 * started mockup is kept at once (`$keep`), so a failure later still
	 * deletes it.
	 *
	 * @phpstan-param list<array{side: string, color: string, asset: string, sku: string, area: string, scene: string, areas?: list<string>, own?: string}> $wanted
	 * @phpstan-param callable(array<string, mixed>): void $keep
	 *
	 * @param array<string, mixed> $map    What the preview or task keeps; `made` holds the mockups by key.
	 * @param array<mixed>         $wanted The mockups wanted, a side's scenes in their order.
	 * @param callable             $keep   Stores the map.
	 * @param bool                 $late Whether SHAPE_PATIENCE rounds have passed: a reference not done is left out (phase 63).
	 * @return array<string, mixed> The map, in its `mockups` phase once every one is started.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	private function start_mockups( array $map, array $wanted, callable $keep, bool $late = false ): array {
		$made   = is_array( $map['made'] ?? null ) ? $map['made'] : array();
		$listed = array();

		foreach ( $wanted as $entry ) {
			$key = self::mockup_key( $entry['asset'], $entry['sku'], $entry['area'], $entry['scene'] );

			if ( array_key_exists( $key, $made ) ) {
				continue;
			}

			// After a call without an answer (`lost`), a mockup Prodigi made all the same is adopted, not made twice (never a reference's: its print area is not listed).
			$found = empty( $map['lost'] ) || self::SHAPE === $entry['side'] ? null : $this->adopt( $entry, $made, $listed );

			if ( null !== $found ) {
				$made[ $key ] = $found;
				$map['made']  = $made;
				$keep( $map );

				continue;
			}

			// Step 79.4 (ADR-140): the other print areas of the SKU before the scene counts as refused (never for a reference).
			$tries = self::SHAPE === $entry['side'] ? array( $entry['area'] ) : array_values( array_unique( array_merge( array( $entry['area'] ), $entry['areas'] ?? array() ) ) );

			try {
				$made[ $key ] = $this->create( $entry, $tries, $map );
			} catch ( ProdigiException $e ) {
				// A reference's mockup (phase 63) never fails the task: the images then keep their backdrop.
				$shape = self::SHAPE === $entry['side'] && ProdigiException::RATE_LIMITED !== $e->reason();

				// Asked again shortly; a reference still not ready after SHAPE_PATIENCE rounds is left out (review 63).
				if ( ProdigiException::NOT_READY === $e->reason() && ! ( $shape && $late ) ) {
					$map['made'] = $made;

					return $map;
				}

				if ( ProdigiException::UNAVAILABLE !== $e->reason() && ! $shape ) {
					throw $e;
				}

				// Prodigi has no mockup of it: the creator's image stays for this side.
				$made[ $key ] = false;

				// Step 78.4: a scene refused for an SKU is not asked for again (refused()).
				if ( ProdigiException::UNAVAILABLE === $e->reason() && self::SHAPE !== $entry['side'] && '' !== $entry['scene'] ) {
					$map['refused'] = is_array( $map['refused'] ?? null ) ? $map['refused'] : array();

					foreach ( $tries as $area ) {
						$map['refused'][] = $entry['sku'] . '|' . $area . '|' . $entry['scene'];
					}
				}
				$this->logger->info(
					self::SHAPE === $entry['side'] ? 'Prodigi made no mockup of a scene\'s reference; its images keep their backdrop.' : 'Prodigi has no mockup of a side; the creator\'s image stays.',
					array(
						'sku'        => $entry['sku'],
						'print_area' => $entry['area'],
						'scene'      => $entry['scene'],
						'reason'     => $e->reason(),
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
				'shape' => ProdigiMasks::key( $entry['sku'], $entry['area'], $entry['scene'] ),
			),
			$wanted
		);

		return $map;
	}

	/**
	 * A mockup of the wanted one's asset, SKU and scene that Prodigi made
	 * after a call without an answer, not taken yet and not failed; null for
	 * none. Each asset is listed once per round (`$listed`); a list that
	 * cannot be read counts as empty, so the mockup is made anew.
	 *
	 * @phpstan-param array{side: string, color: string, asset: string, sku: string, area: string, scene: string, areas?: list<string>, own?: string} $entry
	 * @phpstan-param array<string, list<array{id: string, sku: string, scene: string, status: string}>> $listed
	 *
	 * @param array                $entry  The wanted mockup.
	 * @param array<string, mixed> $made   The mockups by key so far.
	 * @param array                $listed The assets' mockups listed so far.
	 */
	private function adopt( array $entry, array $made, array &$listed ): ?string {
		$asset = $entry['asset'];
		$taken = array_filter( $made, 'is_string' );

		if ( ! isset( $listed[ $asset ] ) ) {
			try {
				$listed[ $asset ] = $this->api->asset_mockups( $asset );
			} catch ( ProdigiException $e ) {
				$listed[ $asset ] = array();
				$this->not_listed( $e );
			}
		}

		foreach ( $listed[ $asset ] as $mockup ) {
			if ( 0 === strcasecmp( $mockup['sku'], $entry['sku'] ) && self::same_scene( $entry['scene'], $mockup['scene'] ) && 'failed' !== strtolower( $mockup['status'] ) && ! in_array( $mockup['id'], $taken, true ) ) {
				return $mockup['id'];
			}
		}

		return null;
	}

	/**
	 * Whether a listed mockup's scene is the wanted one; none wanted is
	 * Prodigi's default (HeadOn, by its OpenAPI).
	 *
	 * @param string $wanted The wanted scene, or '' for the default.
	 * @param string $listed The listed mockup's scene.
	 */
	private static function same_scene( string $wanted, string $listed ): bool {
		if ( '' === $wanted ) {
			return in_array( strtolower( $listed ), array( '', 'default', 'headon' ), true );
		}

		return 0 === strcasecmp( $wanted, $listed );
	}

	/**
	 * Starts a mockup on the first print area Prodigi has it on (step 79.4,
	 * ADR-140); the one that worked is kept in `areas_ok` by `sku|side's
	 * print area`.
	 *
	 * @phpstan-param array{side: string, color: string, asset: string, sku: string, area: string, scene: string, areas?: list<string>, own?: string} $entry
	 * @phpstan-param list<string> $areas
	 *
	 * @param array                $entry The wanted mockup.
	 * @param string[]             $areas The print areas, first to last.
	 * @param array<string, mixed> $map   What the preview or task keeps.
	 * @return string The mockup.
	 * @throws ProdigiException When Prodigi refuses or fails; UNAVAILABLE when it has none on any of the areas.
	 */
	private function create( array $entry, array $areas, array &$map ): string {
		$last = count( $areas ) - 1;

		foreach ( $areas as $index => $area ) {
			try {
				$mockup = $this->api->create_mockup( $entry['asset'], $entry['sku'], $area, $entry['scene'] );
			} catch ( ProdigiException $e ) {
				if ( ProdigiException::UNAVAILABLE !== $e->reason() || $index >= $last ) {
					throw $e;
				}

				continue;
			}

			if ( '' !== ( $entry['own'] ?? '' ) ) {
				$map['areas_ok']                                        = is_array( $map['areas_ok'] ?? null ) ? $map['areas_ok'] : array();
				$map['areas_ok'][ $entry['sku'] . '|' . $entry['own'] ] = $area;
			}

			return $mockup;
		}

		throw new ProdigiException( ProdigiException::UNAVAILABLE );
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
	 * shop image, `_scene-<n>` numbered per colour (step 62.4). Each URL
	 * comes with the key of its scene's shape (phase 63); a reference's
	 * mockup is under SHAPE by that key, and one that failed is left out.
	 *
	 * @param array<string, mixed> $map     What the preview or task keeps.
	 * @param bool                 $late    Whether SHAPE_PATIENCE rounds have passed: a reference not done is left out (phase 63).
	 * @param bool                 $give_up Whether the task's time is up: a mockup not done is left out like one Prodigi has none of (2026-12-29).
	 * @param string[]             $hung    Set to "SKU scene: status" of each mockup left out so.
	 * @return array<string, array<string, array{url: string, shape: string}>>|null
	 * @throws ProdigiException When Prodigi refuses or fails, or a mockup failed.
	 */
	private function finished( array $map, bool $late = false, bool $give_up = false, array &$hung = array() ): ?array {
		$made   = is_array( $map['made'] ?? null ) ? $map['made'] : array();
		$seen   = array();
		$urls   = array();
		$extras = array();

		foreach ( is_array( $map['mockups'] ?? null ) ? $map['mockups'] : array() as $entry ) {
			$key   = is_array( $entry ) ? (string) ( $entry['key'] ?? '' ) : '';
			$slot  = is_array( $entry ) ? (string) ( $entry['side'] ?? '' ) : '';
			$color = is_array( $entry ) ? (string) ( $entry['color'] ?? '' ) : '';

			if ( ! is_string( $made[ $key ] ?? null ) ) {
				continue;
			}

			if ( ! array_key_exists( $key, $seen ) ) {
				$shape = self::SHAPE === $slot;

				try {
					$mockup = $this->api->mockup( explode( '|', $key, 2 )[0], $made[ $key ] );
				} catch ( ProdigiException $e ) {
					// A reference only shapes the images (phase 63): a refused look leaves its scene without a shape.
					if ( ! $shape || ProdigiException::RATE_LIMITED === $e->reason() ) {
						throw $e;
					}

					$mockup = array( 'status' => 'failed' );
				}

				$status = $mockup['status'] ?? '';
				$url    = is_array( $mockup['result'] ?? null ) && is_string( $mockup['result']['url'] ?? null ) ? $mockup['result']['url'] : '';
				$done   = 'completed' === $status && '' !== $url;

				// A reference's failed mockup only leaves its scene without a shape (phase 63).
				if ( 'failed' === $status && ! $shape ) {
					self::fail( ProdigiException::FAILED );
				}

				// A reference still not done after SHAPE_PATIENCE rounds is left out (review 63).
				if ( ! $done && 'failed' !== $status && ! ( $shape && $late ) ) {
					if ( ! $give_up ) {
						return null;
					}

					// The key is asset|SKU|print area|scene (mockup_key()).
					$parts  = explode( '|', $key, 4 ) + array( '', '', '', '' );
					$hung[] = trim( $parts[1] . ' ' . $parts[3] ) . ': ' . ( '' === (string) $status ? '?' : (string) $status );
				}

				$seen[ $key ] = $done ? $url : null;
			}

			if ( null === $seen[ $key ] ) {
				continue;
			}

			// The first scene Prodigi made of a side takes the side's place, also when an earlier one was unavailable (review 62.4).
			if ( self::SHAPE !== $slot && isset( $urls[ $slot ][ $color ] ) ) {
				$extras[ $color ] = ( $extras[ $color ] ?? -1 ) + 1;
				$slot             = SubmissionFiles::SCENE . $extras[ $color ];
			}

			$urls[ $slot ][ $color ] = array(
				'url'   => $seen[ $key ],
				'shape' => is_array( $entry ) ? (string) ( $entry['shape'] ?? '' ) : '',
			);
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

		// The preview keeps Prodigi's backdrop (phase 63 cuts the shop's images only): a JPEG is quick to send.
		unset( $urls[ self::SHAPE ] );

		foreach ( $urls as $side => $colors ) {
			foreach ( $colors as $color => $made ) {
				try {
					$bytes = $this->api->download( $made['url'] );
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
	 * @param array<string, mixed> $saved `made`, `product`, `products`, `assets` and `refs`.
	 * @return array{made?: array<string, string>, products?: list<string>, assets?: list<string>} What could not be deleted.
	 */
	private function remove_saved( array $saved ): array {
		$products = array_merge( is_string( $saved['product'] ?? null ) ? array( $saved['product'] ) : array(), is_array( $saved['products'] ?? null ) ? array_values( $saved['products'] ) : array() );
		$rest     = array();
		$made     = is_array( $saved['made'] ?? null ) ? $saved['made'] : array();

		// After a call without an answer (`lost`), the assets' mockups nobody adopted are deleted too, before their assets.
		if ( ! empty( $saved['lost'] ) ) {
			$made += $this->unadopted( $saved, $made );
		}

		foreach ( $made as $key => $mockup ) {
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

		// The references of scenes' shapes (phase 63) are assets too.
		$assets = array_merge( is_array( $saved['assets'] ?? null ) ? array_values( $saved['assets'] ) : array(), is_array( $saved['refs'] ?? null ) ? array_values( $saved['refs'] ) : array() );

		foreach ( array_filter( $assets, static fn( mixed $asset ): bool => is_string( $asset ) && '' !== $asset ) as $asset ) {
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
	 * The mockups Prodigi lists of the saved assets and references that are
	 * not among the made ones, keyed `asset|lost|mockup` so the delete finds
	 * the asset; an asset that cannot be listed is logged. Never throws.
	 *
	 * @param array<string, mixed> $saved What was saved.
	 * @param array<mixed>         $made  The made mockups by key.
	 * @return array<string, string>
	 */
	private function unadopted( array $saved, array $made ): array {
		$assets = array_merge( is_array( $saved['assets'] ?? null ) ? array_values( $saved['assets'] ) : array(), is_array( $saved['refs'] ?? null ) ? array_values( $saved['refs'] ) : array() );
		$known  = array_filter( $made, 'is_string' );
		$extra  = array();

		foreach ( array_unique( array_filter( $assets, static fn( mixed $asset ): bool => is_string( $asset ) && '' !== $asset ) ) as $asset ) {
			try {
				$listed = $this->api->asset_mockups( (string) $asset );
			} catch ( ProdigiException $e ) {
				$this->not_listed( $e );

				continue;
			}

			foreach ( $listed as $mockup ) {
				if ( ! in_array( $mockup['id'], $known, true ) ) {
					$extra[ $asset . '|lost|' . $mockup['id'] ] = $mockup['id'];
				}
			}
		}

		return $extra;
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
	 * Logs an asset's mockups that could not be listed after a call without
	 * an answer: a mockup Prodigi made all the same may then stay there.
	 *
	 * @param ProdigiException $e The refusal.
	 */
	private function not_listed( ProdigiException $e ): void {
		$this->logger->info(
			'An asset\'s mockups at Prodigi could not be listed after a call without an answer.',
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
			} elseif ( ! $e->retryable() || ! $this->retried( $id, $e ) ) {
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
		// The task's first round: MAX_WAIT counts from here (2026-12-29).
		$map['since'] = is_int( $map['since'] ?? null ) ? $map['since'] : time();
		// After SHAPE_PATIENCE rounds, a reference still not done is left out: its scene keeps the backdrop (review 63).
		$late = (int) $task['attempts'] >= self::SHAPE_PATIENCE;

		if ( ProviderTaskRepository::QUEUED === $task['status'] || 'sending' === ( $map['phase'] ?? '' ) ) {
			$map = $this->send_assets( $id, $version, $provider, $map, (int) $task['id'] );
			$map = $this->send_references( $version, $provider, $base, $map, (int) $task['id'] );
		}

		$phase = (string) ( $map['phase'] ?? '' );

		if ( 'assets' === $phase && $this->assets_ready( $map ) ) {
			$map = $this->make_mockups( $version, $provider, $base, $map, (int) $task['id'], $late );
		} elseif ( 'mockups' === $phase ) {
			$done = $this->collect( $id, $map, $late );

			if ( $done ) {
				$this->clean_up( $task );
				$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::DONE ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				$this->products->set_mockup_state( $id, PrintfulMockups::READY );

				return;
			}
		}

		$attempts = (int) $task['attempts'] + 1;

		// A round that got its answers starts the count of calls without an answer over (phase 64).
		unset( $map['unreachable'] );

		if ( self::MAX_POLLS <= $attempts || time() - $map['since'] >= self::MAX_WAIT ) {
			$hung = array();

			// Scenes Prodigi never finishes are left out when others of the design are done (2026-12-29).
			if ( 'mockups' === $phase && $this->use_finished( $id, $map, $hung ) ) {
				$this->clean_up( $task );
				$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::DONE, 'attempts' => $attempts ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				$this->products->set_mockup_state( $id, PrintfulMockups::READY );
				$this->logger->warning(
					'Prodigi never finished some mockups of a design; the finished ones are used and the creator\'s images stay for the rest.',
					array(
						'version_id' => $id,
						'hung'       => $hung,
					)
				);

				return;
			}

			$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::FAILED, 'attempts' => $attempts, 'error' => 'timeout', 'result' => (string) wp_json_encode( $map ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->failed( $id, 'task', $this->waiting_for( $map, $hung ) );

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
	 * Runs try_again() without ever throwing, as run() must not (phase 64 review).
	 *
	 * @param int              $id Version.
	 * @param ProdigiException $e  The call without an answer.
	 */
	private function retried( int $id, ProdigiException $e ): bool {
		try {
			return $this->try_again( $id, $e );
		} catch ( Throwable ) {
			return false;
		}
	}

	/**
	 * Asks again later after a call that got no answer at all (a timeout or
	 * a dropped connection), at most UNREACHABLE_TRIES times in a row; three
	 * designs failed on the first such call on live, 2026-12-01 (phase 64).
	 * Step 79.4 (ADR-140): a 5xx or a 409 too, each time a little later.
	 * The round's count goes up too, so MAX_POLLS still ends the task.
	 *
	 * @param int              $id Version.
	 * @param ProdigiException $e  The call without an answer.
	 * @return bool False when it is time to give up.
	 * @throws DatabaseException When the task cannot be read or stored.
	 */
	private function try_again( int $id, ProdigiException $e ): bool {
		$task = $this->task( $id );

		if ( null === $task ) {
			return false;
		}

		$map      = json_decode( (string) $task['result'], true );
		$map      = is_array( $map ) ? $map : array();
		$tries    = (int) ( $map['unreachable'] ?? 0 ) + 1;
		$attempts = (int) $task['attempts'] + 1;

		if ( self::UNREACHABLE_TRIES <= $tries || self::MAX_POLLS <= $attempts ) {
			return false;
		}

		$map['unreachable'] = $tries;

		// A mockup asked for without an answer may exist all the same: adopted, not made twice (start_mockups()).
		if ( 'assets' === ( $map['phase'] ?? '' ) && ( $e->unreachable || $e->status >= 500 ) ) {
			$map['lost'] = true;
		}

		$this->tasks->update(
			(int) $task['id'],
			array(
				'attempts' => $attempts,
				'result'   => (string) wp_json_encode( $map ),
			)
		);
		$this->logger->info( 'Prodigi did not answer a call for the mockups of a design; it is asked again.', self::refusal( $id, $e ) );
		$this->schedule( $id, self::POLL_DELAY * ( 2 ** ( $tries - 1 ) ) );

		return true;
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
	 * @param int                  $id       Version.
	 * @param array<string, mixed> $version  Version.
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param array<string, mixed> $map      What the task keeps.
	 * @param int                  $task     Task.
	 * @return array<string, mixed> What the task keeps.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function send_assets( int $id, array $version, array $provider, array $map, int $task ): array {
		$placements    = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();
		$map['phase']  = 'sending';
		$map['assets'] = is_array( $map['assets'] ?? null ) ? $map['assets'] : array();

		// Every design's print files; a colour design's asset is keyed "side@id" (ADR-096).
		foreach ( array_keys( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) ) ) as $part ) {
			foreach ( self::sides( $version, $placements, (string) $part ) as $side ) {
				$key = self::asset_key( $side, (string) $part );

				if ( isset( $map['assets'][ $key ] ) ) {
					continue;
				}

				$map['assets'][ $key ] = $this->api->ingest_asset( self::print_url( $id, $side, (string) $part, $provider ), (string) $version['title'] . ' ' . $side );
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
	 * The signed URL Prodigi takes a side's print file from for mockups: the
	 * mockup look (an opaque copy on white, 2026-12-30), or the file as it is
	 * when the administrator chose a transparent sheet for the base product.
	 *
	 * @param int                  $id       Version.
	 * @param string               $side     Side.
	 * @param string               $part     Colour design; '' for the shared one.
	 * @param array<string, mixed> $provider The base product's provider data.
	 */
	private static function print_url( int $id, string $side, string $part, array $provider ): string {
		$url = SignedPrintFiles::url( $id, $side, null, $part );

		return BaseProductRepository::SHEET_CLEAR === ( $provider['prodigi_sheet'] ?? null ) ? $url : add_query_arg( SignedPrintFiles::LOOK, SignedPrintFiles::MOCKUP, $url );
	}

	/**
	 * The shapes a version's mockups need that the base product lacks
	 * (phase 63), by side: each used side's print area, in each chosen
	 * colour's SKU and each scene.
	 *
	 * @phpstan-param array{placements: array<string, string>, variants: array<string, array<string, string>>, prodigi_scenes: list<string>|null, prodigi_masks: array<string, string>} $provider
	 *
	 * @param array<string, mixed> $version  Version.
	 * @param array                $provider The base product's provider data.
	 * @param BaseProduct          $base     Base product.
	 * @return array<string, list<array{sku: string, area: string, scene: string}>>
	 */
	private function missing_shapes( array $version, array $provider, BaseProduct $base ): array {
		$sides = array();

		foreach ( array_keys( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) ) ) as $part ) {
			$sides = array_merge( $sides, self::sides( $version, $provider['placements'], (string) $part ) );
		}

		$missing = array();
		$seen    = array();

		foreach ( array_unique( $sides ) as $side ) {
			if ( '' === ( $provider['placements'][ $side ] ?? '' ) ) {
				continue;
			}

			foreach ( $this->chosen( $version, $base, $provider['variants'], $side, $provider ) as $chosen ) {
				// The print area the design's mockups are asked on first (step 79.4).
				$area = self::areas( $provider, $chosen['sku'], $side )[0];

				foreach ( self::scenes( $provider, $chosen['sku'], $area ) as $scene ) {
					$key = ProdigiMasks::key( $chosen['sku'], $area, $scene );

					// One reference per shape: two sides on one area in one SKU share it (review 63); a format side's own SKU gets its own (step 78.4).
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}

					$seen[ $key ] = true;

					// A key the base product cannot keep would be asked for again with every design.
					if ( 1 === preg_match( BaseProductRepository::PRODIGI_MASK, $key ) && ! $this->masks->known( $provider['prodigi_masks'], $key ) ) {
						$missing[ $side ][ $key ] = array(
							'sku'   => $chosen['sku'],
							'area'  => $area,
							'scene' => $scene,
						);
					}
				}
			}
		}

		return array_map( 'array_values', $missing );
	}

	/**
	 * Uploads a one-colour reference of each side whose shapes are missing
	 * (phase 63), in the size of the side's print file; each is kept in the
	 * task at once, like the assets. A reference Prodigi refuses is left out
	 * (`''`): the images then keep their backdrop. A 429 waits as usual.
	 *
	 * @phpstan-param array{placements: array<string, string>, variants: array<string, array<string, string>>, prodigi_scenes: list<string>|null, prodigi_masks: array<string, string>} $provider
	 *
	 * @param array<string, mixed> $version  Version.
	 * @param array                $provider The base product's provider data.
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $map      What the task keeps.
	 * @param int                  $task     Task.
	 * @return array<string, mixed> What the task keeps.
	 * @throws ProdigiException When Prodigi asks to wait (RATE_LIMITED); a DatabaseException when it cannot be stored.
	 */
	private function send_references( array $version, array $provider, BaseProduct $base, array $map, int $task ): array {
		$map['refs']  = is_array( $map['refs'] ?? null ) ? $map['refs'] : array();
		$map['phase'] = 'sending';
		$prints       = SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) );

		foreach ( array_keys( $this->missing_shapes( $version, $provider, $base ) ) as $side ) {
			if ( isset( $map['refs'][ $side ] ) ) {
				continue;
			}

			// The reference has the print file's size, so Prodigi places it as it places the design.
			$file = null;

			foreach ( $prints as $sides ) {
				$file ??= is_array( $sides[ $side ] ?? null ) ? $sides[ $side ] : null;
			}

			$png = null === $file ? null : ProdigiMasks::reference( (int) ( $file['width'] ?? 0 ), (int) ( $file['height'] ?? 0 ) );

			try {
				$map['refs'][ $side ] = null === $png ? '' : $this->api->upload_asset( $png, 'merchboard-shape-' . $side . '.png' );
			} catch ( ProdigiException $e ) {
				if ( ProdigiException::RATE_LIMITED === $e->reason() ) {
					throw $e;
				}

				$map['refs'][ $side ] = '';
				$this->logger->warning( 'Prodigi refused the reference of a scene\'s shape; the mockups keep their backdrop.', self::refusal( (int) $version['id'], $e ) );
			}

			$this->tasks->update(
				$task,
				array(
					'status' => ProviderTaskRepository::PENDING,
					'result' => (string) wp_json_encode( $map ),
				)
			);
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
	 * @phpstan-param array{ref: string, placements: array<string, string>, variants: array<string, array<string, string>>, prodigi_scenes: list<string>|null, prodigi_masks: array<string, string>} $provider
	 *
	 * @param array<string, mixed> $version  Version.
	 * @param array                $provider The base product's provider data.
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $map      What the task keeps.
	 * @param int                  $task     Task.
	 * @param bool                 $late Whether SHAPE_PATIENCE rounds have passed: a reference not done is left out (phase 63).
	 * @return array<string, mixed> What the task keeps; still in its `assets` phase while an asset is not ready.
	 * @throws ProdigiException When Prodigi refuses or fails.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function make_mockups( array $version, array $provider, BaseProduct $base, array $map, int $task, bool $late = false ): array {
		$colors = $this->chosen( $version, $base, $provider['variants'], '', $provider );

		if ( array() === $colors ) {
			self::fail( ProdigiException::INVALID );
		}

		$design = json_decode( (string) $version['design'], true );
		$design = is_array( $design ) ? $design : array();
		$parts  = ColorDesigns::parts( $design, array_map( 'strval', array_keys( $colors ) ) );
		$assets = is_array( $map['assets'] ?? null ) ? $map['assets'] : array();
		$wanted = array();
		$skus   = array();

		foreach ( $parts as $part => $keys ) {
			$own = array_intersect_key( $colors, array_flip( $keys ) );

			foreach ( $assets as $key => $asset ) {
				[ $side, $of ] = self::split_asset( (string) $key );

				if ( (string) $part !== $of ) {
					continue;
				}

				// Step 78.4: each side in a size it belongs to.
				$skus[ $side ] ??= $this->chosen( $version, $base, $provider['variants'], $side, $provider );

				foreach ( array_keys( $own ) as $color ) {
					$sku = $skus[ $side ][ (string) $color ]['sku'] ?? null;

					// The colour has no size the side belongs to.
					if ( null === $sku ) {
						continue;
					}

					// Step 79.4 (ADR-140): the list's print area of the SKU first, the others if Prodigi refuses it.
					$areas = self::areas( $provider, $sku, $side );

					foreach ( self::scenes( $provider, $sku, $areas[0] ) as $scene ) {
						$wanted[] = array(
							'side'  => $side,
							'color' => (string) $color,
							'asset' => (string) $asset,
							'sku'   => $sku,
							'area'  => $areas[0],
							'areas' => $areas,
							'own'   => $provider['placements'][ $side ] ?? '',
							'scene' => $scene,
						);
					}
				}
			}
		}

		// Phase 63: a mockup of each side's reference for each shape still missing, after the design's.
		$refs = is_array( $map['refs'] ?? null ) ? $map['refs'] : array();

		foreach ( $this->missing_shapes( $version, $provider, $base ) as $side => $shapes ) {
			$ref = is_string( $refs[ $side ] ?? null ) ? $refs[ $side ] : '';

			foreach ( '' === $ref ? array() : $shapes as $shape ) {
				$wanted[] = array(
					'side'  => self::SHAPE,
					'color' => ProdigiMasks::key( $shape['sku'], $shape['area'], $shape['scene'] ),
					'asset' => $ref,
					'sku'   => $shape['sku'],
					'area'  => $shape['area'],
					'scene' => $shape['scene'],
				);
			}
		}

		$map = $this->start_mockups(
			$map,
			$wanted,
			function ( array $kept ) use ( $task ): void {
				$this->tasks->update( $task, array( 'result' => (string) wp_json_encode( $kept ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			},
			$late
		);
		$this->refused( (int) $version['base_id'], $map );

		return $map;
	}

	/**
	 * Remembers the scenes Prodigi refused for an SKU (step 78.4) on the base
	 * product, so later designs do not ask for them; only logged when it
	 * cannot be stored.
	 *
	 * @param int                  $base_id Base product.
	 * @param array<string, mixed> $map     What the preview or task keeps; `refused` holds `sku|print area|scene`, `areas_ok` the print areas that worked (step 79.4).
	 */
	private function refused( int $base_id, array $map ): void {
		$refused = array_values( array_filter( is_array( $map['refused'] ?? null ) ? $map['refused'] : array(), 'is_string' ) );
		$areas   = array();

		foreach ( is_array( $map['areas_ok'] ?? null ) ? $map['areas_ok'] : array() as $key => $area ) {
			if ( is_string( $area ) ) {
				$areas[ (string) $key ] = $area;
			}
		}

		try {
			if ( array() !== $refused ) {
				$this->bases->add_prodigi_refused( $base_id, $refused );
			}

			if ( array() !== $areas ) {
				$this->bases->add_prodigi_areas( $base_id, $areas );
			}
		} catch ( DatabaseException ) {
			$this->logger->warning( 'The scenes Prodigi refused could not be stored.', array( 'base_id' => $base_id ) );
		}
	}

	/**
	 * Polls the mockups; when all are done, stores them. A side Prodigi has
	 * no mockup of keeps the creator's image; an image not there yet is
	 * looked for again at the next round.
	 *
	 * @param int                  $id  Version.
	 * @param array<string, mixed> $map What the task keeps.
	 * @param bool                 $late Whether SHAPE_PATIENCE rounds have passed: a reference not done is left out (phase 63).
	 * @return bool Whether all are stored.
	 * @throws ProdigiException When Prodigi refuses or fails or a mockup failed; a DatabaseException when it cannot be stored, a DesignerException when a mockup is not a valid image.
	 */
	private function collect( int $id, array $map, bool $late = false ): bool {
		$urls = $this->finished( $map, $late );

		if ( null === $urls ) {
			return false;
		}

		if ( array() === $urls ) {
			return true;
		}

		try {
			$this->store( $id, $urls, $late );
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
	 * Keeps the shapes of this task's references on the base product (phase
	 * 63) and returns every shape the mockups can use, by key ('' for a scene
	 * without one). A shape that cannot be made or kept is left out: those
	 * images keep their backdrop.
	 *
	 * @phpstan-param list<string> $needed
	 *
	 * @param int                                              $id     Version.
	 * @param array<string, array{url: string, shape: string}> $refs   The references' mockups by shape key.
	 * @param string[]                                         $needed The shape keys the mockups use.
	 * @param bool                                             $late Whether SHAPE_PATIENCE rounds have passed: a reference not done is left out (phase 63).
	 * @return array<string, string>
	 * @throws ProdigiException When a reference's image is not there yet (NOT_READY) or Prodigi asks to wait; a DatabaseException when the base product cannot be read.
	 */
	private function new_shapes( int $id, array $refs, array $needed, bool $late = false ): array {
		$version = $this->products->version( $id );
		$base    = null === $version ? 0 : (int) $version['base_id'];
		$known   = $this->bases->provider( $base )['prodigi_masks'] ?? array();

		foreach ( $refs as $key => $made ) {
			// Kept in an earlier round (an image of the design was not there yet): not made again (review 63).
			if ( $this->masks->known( $known, (string) $key ) ) {
				continue;
			}

			try {
				$bytes = $this->api->download( $made['url'] );
			} catch ( ProdigiException $e ) {
				if ( ProdigiException::RATE_LIMITED === $e->reason() || ( ProdigiException::NOT_READY === $e->reason() && ! $late ) ) {
					throw $e;
				}

				// The reference only shapes the images: they keep their backdrop.
				$this->logger->warning( 'The mockup of a Prodigi scene\'s reference could not be downloaded; its images keep their backdrop.', self::refusal( $id, $e ) );
				continue;
			}

			$shape = ProdigiMasks::shape( $bytes );

			// Not to be judged now (e.g. too little memory): tried again with the next design.
			if ( null === $shape ) {
				$this->logger->info( 'The shape of a Prodigi scene could not be made now; its images keep their backdrop.', array( 'version_id' => $id ) );
				continue;
			}

			try {
				$this->masks->remember( $base, (string) $key, $shape );
			} catch ( DesignerException | DatabaseException $e ) {
				$this->logger->warning(
					'The shape of a Prodigi scene could not be kept; its images keep their backdrop.',
					array(
						'version_id' => $id,
						'exception'  => $e::class,
					)
				);
			}
		}

		$masks  = $this->bases->provider( $base )['prodigi_masks'] ?? array();
		$shapes = array();

		foreach ( array_intersect( $needed, array_keys( $masks ) ) as $key ) {
			$shape = $this->masks->stored( $masks, $key );

			if ( null !== $shape ) {
				$shapes[ $key ] = $shape;
			}
		}

		return $shapes;
	}

	/**
	 * A mockup without its backdrop (phase 63) when its scene has a shape
	 * of its size; else as it came.
	 *
	 * @param string      $bytes The mockup.
	 * @param string|null $shape Its scene's shape, '' for none, null when not made.
	 */
	private function cut( string $bytes, ?string $shape ): string {
		return null === $shape || '' === $shape ? $bytes : ( ProdigiMasks::cut( $bytes, $shape ) ?? $bytes );
	}

	/**
	 * Downloads the mockups, cut by their scenes' shapes (phase 63), and
	 * puts them in place of the browser's.
	 *
	 * @param int                                                             $id   Version.
	 * @param array<string, array<string, array{url: string, shape: string}>> $urls URL and shape key by side and colour; the references' under SHAPE.
	 * @param bool                                                            $late Whether SHAPE_PATIENCE rounds have passed: a reference not done is left out (phase 63).
	 * @throws ProdigiException When a mockup cannot be downloaded.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function store( int $id, array $urls, bool $late = false ): void {
		$refs = $urls[ self::SHAPE ] ?? array();

		unset( $urls[ self::SHAPE ] );

		$needed = array();

		foreach ( $urls as $colors ) {
			foreach ( $colors as $made ) {
				$needed[] = $made['shape'];
			}
		}

		$shapes = $this->new_shapes( $id, $refs, array_values( array_unique( $needed ) ), $late );
		$stored = array();
		$names  = array();
		$bodies = array();
		$done   = false;

		try {
			foreach ( $urls as $side => $colors ) {
				foreach ( $colors as $color => $made ) {
					// Colours that share an SKU share its mockup: one download and one cut, a file of its own per colour.
					$url                       = $made['url'];
					$bodies[ $url ]          ??= $this->cut( $this->api->download( $url ), $shapes[ $made['shape'] ] ?? null );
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
	 * SKU only (phase 62). For a side (step 78.4), only the colours on the side
	 * and the first chosen size the side belongs to: a format side has its own
	 * values and sizes, so its mockup shows its own format. With the base
	 * product's provider data (step 79.4, ADR-140), of the colour's chosen
	 * sizes the SKU with mockups by the list, in use, made in the highest
	 * chosen place.
	 *
	 * @param array<string, mixed>                 $version  Version.
	 * @param BaseProduct                          $base     Base product.
	 * @param array<string, array<string, string>> $known    SKU by colour key and size.
	 * @param string                               $side     A side's key, or '' for any size.
	 * @param array<string, mixed>|null            $provider The base product's provider data.
	 * @return array<string, array{sku: string, attributes: array<string, string>}>
	 */
	private function chosen( array $version, BaseProduct $base, array $known, string $side = '', ?array $provider = null ): array {
		$chosen   = json_decode( (string) $version['colors'], true );
		$sizes    = json_decode( (string) $version['sizes'], true );
		$names    = array_column( $base->colors, 'name', 'key' );
		$view     = '' === $side ? null : ( array_values( array_filter( $base->views, static fn( BaseView $view ): bool => $view->key === $side ) )[0] ?? null );
		$map      = array();
		$skus     = array();
		$sizes_of = array();

		foreach ( is_array( $chosen ) ? $chosen : array() as $key ) {
			// A format side is on its own values only (a mount makes another print area at the same size).
			if ( null !== $view && ! $view->on_color( (string) $key ) ) {
				continue;
			}

			foreach ( is_array( $sizes ) ? $sizes : array() as $size ) {
				$sku  = $known[ (string) $key ][ (string) $size ] ?? null;
				$name = (string) ( $names[ (string) $key ] ?? '' );

				if ( null !== $view && ! $view->on_size( (string) $size ) ) {
					continue;
				}

				if ( null !== $sku && ! isset( $map[ (string) $key ] ) ) {
					$map[ (string) $key ] = array(
						'sku'        => $sku,
						'attributes' => GelatoCatalog::STANDARD_COLOR === $name || '' === $name ? array() : array( 'color' => $name ),
					);
				}

				if ( null !== $sku ) {
					$skus[ (string) $key ][]     = (string) $sku;
					$sizes_of[ (string) $key ][] = (string) $size;
				}
			}
		}

		// Step 79.4 (ADR-140): of a colour's sizes, an SKU with mockups by the list in use, made in the highest chosen place.
		if ( null !== $provider ) {
			$ref  = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';
			$hung = is_array( $provider['prodigi_hung'] ?? null ) ? array_map( 'strval', $provider['prodigi_hung'] ) : array();

			foreach ( $skus as $key => $list ) {
				$usable = array_values( array_filter( $list, static fn( string $sku ): bool => ProdigiScenes::usable( $ref, $sku ) ) );
				$pool   = array() === $usable ? $list : $usable;
				// The stg test 2026-12-12: an SKU Prodigi finished no mockup of is passed over; when all of the colour's are, the same size of another colour stands in (a graph notebook's cover is the lined one's).
				$fine = array_values( array_diff( $pool, $hung ) );
				$fine = array() === $fine ? self::stand_ins( $known, (string) $key, $sizes_of[ $key ] ?? array(), $view, $ref, $hung ) : $fine;

				if ( isset( $map[ $key ] ) ) {
					$map[ $key ]['sku'] = ProdigiRegions::ranked( array() === $fine ? $pool : $fine, $provider )[0] ?? $map[ $key ]['sku'];
				}
			}
		}

		return $map;
	}

	/**
	 * The SKUs of the same sizes in the other colours (on the side) with
	 * mockups by the list that Prodigi does finish: they stand in for a
	 * colour whose every SKU hung (the stg test 2026-12-12).
	 *
	 * @param array<string, array<string, string>> $known SKU by colour key and size.
	 * @param string                               $key   The colour.
	 * @param string[]                             $sizes Its chosen sizes.
	 * @param BaseView|null                        $view  The side, if one.
	 * @param string                               $ref   Prodigi's product.
	 * @param string[]                             $hung  SKUs Prodigi finished no mockup of.
	 * @return list<string>
	 */
	private static function stand_ins( array $known, string $key, array $sizes, ?BaseView $view, string $ref, array $hung ): array {
		$found = array();

		foreach ( $sizes as $size ) {
			foreach ( $known as $other => $by_size ) {
				$sku = $by_size[ $size ] ?? null;

				if ( (string) $other === $key || null === $sku || in_array( $sku, $hung, true ) || ! ProdigiScenes::usable( $ref, $sku ) || ( null !== $view && ! $view->on_color( (string) $other ) ) ) {
					continue;
				}

				$found[] = $sku;
			}
		}

		return array_values( array_unique( $found ) );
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
	 * When the task's time is up: stores the mockups Prodigi finished and
	 * leaves out those it never finished; false when none of the design's is
	 * finished or they cannot be stored now (2026-12-29).
	 *
	 * @param int                  $id   Version.
	 * @param array<string, mixed> $map  What the task keeps.
	 * @param string[]             $hung Set to "SKU scene: status" of each mockup left out.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function use_finished( int $id, array $map, array &$hung ): bool {
		try {
			$urls = $this->finished( $map, true, true, $hung );

			if ( null === $urls || array() === array_diff_key( $urls, array( self::SHAPE => true ) ) ) {
				return false;
			}

			$this->store( $id, $urls, true );
		} catch ( ProdigiException ) {
			return false;
		}

		return true;
	}

	/**
	 * What the task was still waiting for when its time was up, for the log:
	 * its phase, the mockups not finished, or the status of each print file
	 * at Prodigi; never throws (2026-12-29).
	 *
	 * @param array<string, mixed> $map  What the task keeps.
	 * @param string[]             $hung "SKU scene: status" of the mockups not finished.
	 * @return array<string, mixed>
	 */
	private function waiting_for( array $map, array $hung ): array {
		$phase  = (string) ( $map['phase'] ?? '' );
		$detail = array(
			'phase'   => $phase,
			'minutes' => (int) round( ( time() - (int) ( $map['since'] ?? time() ) ) / MINUTE_IN_SECONDS ),
		);

		if ( array() !== $hung ) {
			$detail['hung'] = $hung;
		}

		if ( 'mockups' !== $phase ) {
			$assets = array();

			foreach ( is_array( $map['assets'] ?? null ) ? $map['assets'] : array() as $key => $asset ) {
				try {
					$assets[ (string) $key ] = $this->api->asset_status( (string) $asset );
				} catch ( ProdigiException $e ) {
					$assets[ (string) $key ] = $e->reason();
				}
			}

			$detail['assets'] = $assets;
			// Mockups asked for while Prodigi still made the assets' previews (409 asset_not_ready).
			$detail['previews'] = isset( $map['made'] );
		}

		return $detail;
	}

	/**
	 * Marks the mockups failed, deletes what was saved and tells the
	 * administrator once.
	 *
	 * @param int                  $id     Version.
	 * @param string               $reason Reason.
	 * @param array<string, mixed> $detail What the log adds (2026-12-29).
	 */
	private function failed( int $id, string $reason, array $detail = array() ): void {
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
			) + $detail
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
