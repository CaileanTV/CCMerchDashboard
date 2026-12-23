<?php
/**
 * The provider's finished photos of a base product's blank product for the
 * creators' catalog (phase 65, the owner's stg test 2026-12-01).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Orders the photos of a blank product (an empty, transparent design) in
 * every colour (phase 70; the start colour only until 2.12) from the
 * provider it was imported from, the way the shop's mockups are made, and
 * keeps at most MAX_PHOTOS per colour as assets:
 *
 * - Printful: one v2 mockup task of every colour's first variant with the
 *   administrator's mockup styles (model, flat and lifestyle photos);
 * - Gelato: one hidden product from the template with a variant per colour,
 *   its images at the chosen positions (environment photos of posters too);
 * - Prodigi: a white asset (a transparent one turned black on a notebook) and a mockup per chosen scene, in the start
 *   colour only: its mockup API cannot choose a colour;
 * - Printify: one temporary product of every colour, the photos of the
 *   chosen cameras.
 *
 * A colour whose sides differ from the start colour's is left out (the
 * drawn pictures stay). One job per base product (Action Scheduler, a lock
 * per base product); it polls every POLL_DELAY seconds, at most MAX_POLLS
 * times, then downloads COLORS_PER_STEP colours per step (`pending`) and
 * keeps each colour as it comes. What it leaves at the provider is removed
 * (Prodigi, Printify); Gelato cannot delete products, so its hidden product
 * stays, as with the import and the preview. Creators only see the stored
 * photos; the drawn pictures stay for colours without photos and for base
 * products of our own.
 */
final class CatalogPhotos {

	public const HOOK = 'merchboard_designer_catalog_photos';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	/**
	 * Prodigi had no photo yet: asked again at `retry_at` (step 79.4, ADR-140).
	 */
	public const WAITING = 'waiting';

	/**
	 * The job that asks Prodigi again after an empty answer.
	 */
	public const RETRY_HOOK = 'merchboard_designer_catalog_photos_retry';

	/**
	 * The waits before Prodigi is asked again after an empty answer, one
	 * per new try; then the photos are given up (ADR-140).
	 */
	public const EMPTY_DELAYS = array( 600, 1800, 7200 );

	/**
	 * The calls in a row that may fail with a timeout or 5xx before the job
	 * gives up; each waits longer (ADR-140).
	 */
	private const ERROR_TRIES = 4;

	/**
	 * The photos kept of a base product per colour.
	 */
	public const MAX_PHOTOS = 6;

	/**
	 * Prodigi's scenes refused per step while its scenes are tried (step
	 * 78.4): a refusal makes nothing, so several are tried in one step.
	 */
	private const REFUSALS_PER_STEP = 10;

	/**
	 * The colours downloaded and kept per step: at most 2 × MAX_PHOTOS
	 * downloads in one request.
	 */
	public const COLORS_PER_STEP = 2;

	/**
	 * The longest side of a kept photo.
	 */
	public const PIXELS = 1000;

	/**
	 * A job that has said nothing for this long may be started again.
	 */
	public const STALE_AFTER = 1800;

	private const LOCK = 'merchboard_catalog_photos_';

	private const POLL_DELAY = 20;

	/**
	 * The poll budget: the steps a job may take (shown in admin, logged when spent).
	 */
	public const MAX_POLLS = 45;

	/**
	 * The steps a provider is guessed to work on the photos (the bar in
	 * admin): a Prodigi mockup and its image take 1–2 polls (2026-11-28).
	 */
	private const POLLS_GUESS = 3;

	/**
	 * The polls a Prodigi scene is waited for before the scenes Prodigi
	 * finished are used instead: a mockup takes 1–2 polls, and one Prodigi
	 * never finished stayed `processing` (the stg test 2026-12-12).
	 */
	private const STUCK_POLLS = 10;

	/**
	 * The other SKUs Prodigi's photos switch to when it finishes no scene of
	 * one (the stg test 2026-12-12: every graph notebook hung, the lined one
	 * was done in 20 seconds), and the steps each switch adds to the budget:
	 * the scenes asked again and the polls before the next switch.
	 */
	private const SKU_SWITCHES = 2;

	private const SWITCH_STEPS = self::MAX_PHOTOS + self::STUCK_POLLS + 2;

	/**
	 * The most lines a job's trace keeps (the newest).
	 */
	private const TRACE_LINES = 60;

	/**
	 * The reason of a test with a visible sheet that Prodigi finished: shown,
	 * never kept as photos.
	 */
	public const TEST_SHEET = 'test_sheet';

	/**
	 * The longest side of the transparent file sent to Printify.
	 */
	private const UPLOAD_PIXELS = 2000;

	/**
	 * Constructor.
	 *
	 * @param wpdb                    $wpdb        Database (the lock).
	 * @param BaseProductRepository   $bases       Base products.
	 * @param DesignerAssetRepository $assets      Asset records.
	 * @param DesignerFiles           $files       Private files (downloads).
	 * @param Transaction             $transaction Transactions.
	 * @param JobQueue                $queue       Background jobs.
	 * @param Logger                  $logger      Logger.
	 * @param string                  $assets_url  URL of `assets/designer/` with a trailing slash (Gelato's blank file).
	 * @param PrintfulApi|null        $printful    Printful.
	 * @param GelatoApi|null          $gelato      Gelato.
	 * @param ProdigiApi|null         $prodigi     Prodigi.
	 * @param PrintifyApi|null        $printify    Printify.
	 * @param PrintifyAccount|null    $account     Printify's account (the shop).
	 * @param PrintifyCatalog|null    $catalog     Printify's catalog (deletes the temporary product).
	 */
	public function __construct(
		private wpdb $wpdb,
		private BaseProductRepository $bases,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private Transaction $transaction,
		private JobQueue $queue,
		private Logger $logger,
		private string $assets_url,
		private ?PrintfulApi $printful = null,
		private ?GelatoApi $gelato = null,
		private ?ProdigiApi $prodigi = null,
		private ?PrintifyApi $printify = null,
		private ?PrintifyAccount $account = null,
		private ?PrintifyCatalog $catalog = null
	) {
	}

	/**
	 * Whether a base product gets the provider's photos: imported from a
	 * provider, not retired, with colours.
	 *
	 * @param BaseProduct $base Base product.
	 */
	public static function offered( BaseProduct $base ): bool {
		return in_array( $base->source, array( PrintfulCatalog::SOURCE, GelatoCatalog::SOURCE, ProdigiCatalog::SOURCE, PrintifyCatalog::SOURCE ), true ) && BaseProduct::RETIRED !== $base->status && array() !== $base->colors;
	}

	/**
	 * What the photos are made of: the template version, the colours (every
	 * one since phase 70, so a stamp of 2.12 or before is stale), the start
	 * colour and the administrator's choice of photos. Photos of another
	 * stamp are made again.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function stamp( BaseProduct $base, ?array $provider ): string {
		$colors = array_map( static fn( array $color ): array => array( $color['key'], $color['hex'] ), $base->colors );

		return substr( md5( (string) wp_json_encode( array( 'colors', $base->version, $colors, BlankImages::start_color( $base )['key'] ?? '', $provider['photos'] ?? null, $provider['gelato_photos'] ?? null, $provider['prodigi_scenes'] ?? null, $provider['printify_photos'] ?? null ) ) ), 0, 16 );
	}

	/**
	 * Whether a base product's photos are missing or of something that
	 * changed (and no job is at work).
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function stale( BaseProduct $base, ?array $provider ): bool {
		// Review 2.13.0: from the job's last step (`touched`), not its start: downloading colour by colour takes a while.
		$state = $base->provider_photos;

		// Step 79.4: Prodigi is asked again by its own job.
		if ( self::busy( $state ) || ( self::WAITING === ( $state['state'] ?? '' ) && (int) ( $state['retry_at'] ?? 0 ) > time() ) ) {
			return false;
		}

		// Review of phase 79: Prodigi's photos are of another SKU once the production location or the SKUs in use changed.
		$now   = ProdigiCatalog::SOURCE === $base->source ? (string) self::prodigi_sku( $provider ?? array(), (string) ( BlankImages::start_color( $base )['key'] ?? '' ) ) : '';
		$moved = is_string( $state['sku'] ?? null ) && ProdigiCatalog::SOURCE === $base->source && $now !== $state['sku'];

		return self::offered( $base ) && ( self::READY !== ( $state['state'] ?? '' ) || ( $state['stamp'] ?? '' ) !== self::stamp( $base, $provider ) || $moved );
	}

	/**
	 * The SKU Prodigi's photos of a base product are made of: one with
	 * mockups by the list (step 79.1, ADR-138), of the start colour if it
	 * has one, in use and made in the highest chosen place (step 79.4,
	 * ADR-140). One whose scenes include a scene the administrator chose
	 * goes first (review of phase 79: a product of several scene sets).
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param string               $start    The start colour.
	 */
	public static function prodigi_sku( array $provider, string $start ): ?string {
		return self::prodigi_skus( $provider, $start )[0] ?? null;
	}

	/**
	 * Every SKU Prodigi's photos of a base product can be made of, the best
	 * first (see prodigi_sku()): the next is used when Prodigi never
	 * finishes a mockup of one (the stg test 2026-12-12: every graph
	 * notebook hung, the lined one was done in 20 seconds).
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param string               $start    The start colour.
	 * @return list<string>
	 */
	public static function prodigi_skus( array $provider, string $start ): array {
		$ref    = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';
		$usable = static fn( array $skus ): array => array_values( array_filter( array_unique( $skus ), static fn( string $sku ): bool => ProdigiScenes::usable( $ref, $sku ) ) );
		$own    = $usable( is_array( $provider['variants'][ $start ] ?? null ) ? array_map( 'strval', array_values( $provider['variants'][ $start ] ) ) : array() );
		$all    = $usable( ProdigiScenes::provider_skus( $provider ) );
		$chosen = is_array( $provider['prodigi_scenes'] ?? null ) ? array_map( 'strval', $provider['prodigi_scenes'] ) : array();
		$fits   = static fn( array $skus ): array => array() === $chosen ? $skus : array_values( array_filter( $skus, static fn( string $sku ): bool => array() !== array_intersect( $chosen, ProdigiScenes::listed( $ref, $sku ) ) ) );
		$list   = array();

		foreach ( array( $fits( $own ), $own, $fits( $all ), $all ) as $pool ) {
			if ( array() !== $pool ) {
				$list = array_merge( $list, ProdigiRegions::ranked( array_values( array_map( 'strval', $pool ) ), $provider ) );
			}
		}

		$list = array_values( array_unique( array_map( 'strval', $list ) ) );
		// SKUs Prodigi finished no mockup of go last (the stg test 2026-12-12).
		$hung = is_array( $provider['prodigi_hung'] ?? null ) ? array_map( 'strval', $provider['prodigi_hung'] ) : array();

		return array_merge( array_diff( $list, $hung ), array_intersect( $list, $hung ) );
	}

	/**
	 * The photos creators see, per colour the base product still has, by
	 * asset with their labels, and the start colour (the card shows its
	 * first photo); null without photos.
	 *
	 * @param BaseProduct $base   Base product.
	 * @param bool        $styles Whether each photo also has its Printful style (`style`, '' for none): only for the administrator.
	 * @return array{start: string, colors: array<string, list<array{id: int, label: string, style?: string}>>}|null
	 */
	public static function shown( BaseProduct $base, bool $styles = false ): ?array {
		$keys   = array_column( $base->colors, 'key' );
		$colors = array();

		foreach ( self::by_color( $base->provider_photos ) as $color => $photos ) {
			if ( in_array( $color, $keys, true ) ) {
				$colors[ $color ] = array_map(
					static fn( array $photo ): array => $styles ? array(
						'id'    => $photo['asset'],
						'label' => $photo['label'],
						'style' => $photo['style'] ?? '',
					) : array(
						'id'    => $photo['asset'],
						'label' => $photo['label'],
					),
					$photos
				);
			}
		}

		return array() === $colors ? null : array(
			'start'  => (string) ( BlankImages::start_color( $base )['key'] ?? '' ),
			'colors' => $colors,
		);
	}

	/**
	 * How many colours have photos, of the colours the base product has.
	 *
	 * @param BaseProduct $base Base product.
	 */
	public static function colors_with_photos( BaseProduct $base ): int {
		return count( self::shown( $base )['colors'] ?? array() );
	}

	/**
	 * Every asset of a base product's photos.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<int>
	 */
	public static function assets( BaseProduct $base ): array {
		$ids = array();

		// Also when their colour is gone (not shown): they still go with the base product.
		foreach ( self::by_color( $base->provider_photos ) as $photos ) {
			foreach ( $photos as $photo ) {
				$ids[] = $photo['asset'];
			}
		}

		return $ids;
	}

	/**
	 * The kept photos of a state per colour. A state of 2.12 or before (one
	 * list in its `color`) is read as that colour's photos.
	 *
	 * @param array<string, mixed> $state State.
	 * @return array<string, list<array{asset: int, label: string, style?: string}>>
	 */
	public static function by_color( array $state ): array {
		$photos = is_array( $state['photos'] ?? null ) ? $state['photos'] : array();

		if ( array_is_list( $photos ) ) {
			$color  = is_string( $state['color'] ?? null ) ? $state['color'] : '';
			$photos = '' === $color || array() === $photos ? array() : array( $color => $photos );
		}

		$colors = array();

		foreach ( $photos as $color => $list ) {
			$kept = array();

			foreach ( is_array( $list ) ? $list : array() as $photo ) {
				if ( is_array( $photo ) && is_int( $photo['asset'] ?? null ) && $photo['asset'] > 0 ) {
					$entry = array(
						'asset' => $photo['asset'],
						'label' => is_string( $photo['label'] ?? null ) ? $photo['label'] : '',
					);

					// The stg test of 2.22.0: a Printful photo's style, shown by name to the administrator only.
					if ( is_string( $photo['style'] ?? null ) && '' !== $photo['style'] ) {
						$entry['style'] = $photo['style'];
					}

					$kept[] = $entry;
				}
			}

			if ( array() !== $kept ) {
				$colors[ (string) $color ] = $kept;
			}
		}

		return $colors;
	}

	/**
	 * Whether a job is at work: running, and a step of it stored something
	 * less than STALE_AFTER ago (`touched`, or `started` for a job of 2.12).
	 *
	 * @param array<mixed> $state The photos' state.
	 */
	private static function busy( array $state ): bool {
		$last = max( (int) ( $state['started'] ?? 0 ), (int) ( $state['touched'] ?? 0 ) );

		return self::RUNNING === ( $state['state'] ?? '' ) && time() - $last < self::STALE_AFTER;
	}

	/**
	 * What the provider answered during the running job, or the last one
	 * (the stg test 2026-12-12): first and last time, how many times, what.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<array{0: int, 1: int, 2: int, 3: string}>
	 */
	public static function trace( BaseProduct $base ): array {
		$state = $base->provider_photos;
		$trace = is_array( $state['task'] ?? null ) && is_array( $state['task']['trace'] ?? null ) && array() !== $state['task']['trace'] ? $state['task']['trace'] : ( $state['trace'] ?? array() );
		$lines = array();

		foreach ( is_array( $trace ) ? $trace : array() as $entry ) {
			if ( is_array( $entry ) && is_int( $entry[0] ?? null ) && is_int( $entry[1] ?? null ) && is_int( $entry[2] ?? null ) && is_string( $entry[3] ?? null ) ) {
				$lines[] = array( $entry[0], $entry[1], $entry[2], $entry[3] );
			}
		}

		return $lines;
	}

	/**
	 * A task with one more line in its trace (the stg test 2026-12-12): a line
	 * the same as the last one only moves its end and count, and the oldest
	 * go after TRACE_LINES. Prodigi's statuses and ids only, never a URL or key.
	 *
	 * @param array<string, mixed> $task The task.
	 * @param string               $text What happened.
	 * @return array<string, mixed>
	 */
	private static function traced( array $task, string $text ): array {
		$trace = is_array( $task['trace'] ?? null ) ? array_values( $task['trace'] ) : array();
		$last  = end( $trace );
		$now   = time();
		$text  = mb_substr( $text, 0, 300 );

		if ( is_array( $last ) && ( $last[3] ?? null ) === $text ) {
			$trace[ count( $trace ) - 1 ] = array( (int) $last[0], $now, (int) $last[2] + 1, $text );
		} else {
			$trace[] = array( $now, $now, 1, $text );
		}

		$task['trace'] = array_slice( $trace, -self::TRACE_LINES );

		return $task;
	}

	/**
	 * How far a running job is, for the bar in admin: the steps taken, the
	 * steps still expected and the time they take at the job's own pace so
	 * far. The provider's own work is a guess (POLLS_GUESS), so the bar stops
	 * short of 100 until the photos are kept; null when no job is running.
	 *
	 * @param BaseProduct $base Base product.
	 * @param int|null    $now  The time (tests); now by default.
	 * @return array{percent: int, seconds: int}|null
	 */
	public static function progress( BaseProduct $base, ?int $now = null ): ?array {
		$state = $base->provider_photos;

		if ( self::RUNNING !== ( $state['state'] ?? '' ) ) {
			return null;
		}

		$now      = $now ?? time();
		$task     = is_array( $state['task'] ?? null ) ? $state['task'] : array();
		$pending  = is_array( $state['pending'] ?? null ) ? $state['pending'] : array();
		$attempts = (int) ( $state['attempts'] ?? 0 );
		$done     = $attempts + (int) ( $state['downloads'] ?? 0 );
		$prodigi  = ProdigiCatalog::SOURCE === $base->source;
		$colors   = $prodigi ? 1 : count( is_array( $task['colors'] ?? null ) ? $task['colors'] : $base->colors );
		$fetches  = (int) ceil( max( 1, $colors ) / self::COLORS_PER_STEP );

		if ( array() !== $pending ) {
			// The provider is done: only the downloads are left.
			$left = (int) ceil( count( $pending ) / self::COLORS_PER_STEP );
		} elseif ( array() === $task ) {
			// Not begun: the start, Prodigi's scenes one per step, the provider's work and the downloads.
			$left = 1 + ( $prodigi ? self::MAX_PHOTOS : 0 ) + self::POLLS_GUESS + $fetches;
		} else {
			// Prodigi asks for one scene per step before it waits for them.
			$asked = $prodigi ? count( is_array( $task['mockups'] ?? null ) ? $task['mockups'] : array() ) : 0;
			$asks  = $prodigi ? max( 0, (int) ( $task['want'] ?? 0 ) - $asked ) : 0;
			$polls = max( 0, $attempts - 1 - $asked );
			$left  = $asks + max( 1, self::POLLS_GUESS - $polls ) + $fetches;
		}

		// The job's own pace (the provider, WP-Cron and the downloads), else the poll delay with some slack.
		$spent = max( 0, max( (int) ( $state['touched'] ?? 0 ), (int) ( $state['started'] ?? 0 ) ) - (int) ( $state['started'] ?? 0 ) );
		$pace  = $done >= 2 && $spent > 0 ? (int) round( $spent / $done ) : self::POLL_DELAY + 10;
		$pace  = min( 300, max( 5, $pace ) );
		// Time since the last step counts against the next one.
		$since = max( 0, $now - max( (int) ( $state['touched'] ?? 0 ), (int) ( $state['started'] ?? 0 ) ) );

		return array(
			'percent' => min( 99, (int) round( 100 * $done / max( 1, $done + $left ) ) ),
			'seconds' => max( 0, $left * $pace - min( $since, $pace ) ),
		);
	}

	/**
	 * Starts (or starts again) a base product's photos. A job at work is left
	 * alone. The photos it has stay shown until new ones replace them.
	 *
	 * @param int  $id    Base product.
	 * @param bool $again Asked again after Prodigi's empty answer (RETRY_HOOK): the tries so far are kept.
	 * @param bool $test  Prodigi only: a test with a visible sheet (the stg test 2026-12-12); what Prodigi finishes is shown, never kept.
	 * @return bool Whether a job is at work now.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function start( int $id, bool $again = false, bool $test = false ): bool {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );
		$color    = null === $base ? null : BlankImages::start_color( $base );

		if ( null === $base || null === $provider || null === $color || ! self::offered( $base ) || ! $this->available( $base->source ) || ( $test && ProdigiCatalog::SOURCE !== $base->source ) ) {
			return false;
		}

		$token = 0;
		$left  = $this->transaction->run(
			function () use ( $id, $base, $provider, $color, $again, $test, &$token ): ?array {
				$state = $this->bases->locked_provider_photos( $id );

				if ( self::busy( $state ) ) {
					return null;
				}

				// A new token per job: a step of the job before ends at once.
				$token = random_int( 1, PHP_INT_MAX );
				$this->bases->set_provider_photos(
					$id,
					array(
						'state'     => self::RUNNING,
						'color'     => $color['key'],
						'stamp'     => self::stamp( $base, $provider ),
						'started'   => time(),
						'job'       => $token,
						'attempts'  => 0,
						'downloads' => 0,
						'task'      => array(),
						'pending'   => array(),
						'error'     => '',
						// Step 79.4: the empty answers so far (EMPTY_DELAYS), and the calls that failed in a row.
						'empty'     => $again ? (int) ( $state['empty'] ?? 0 ) : 0,
						'errors'    => 0,
						// Shown until new ones replace them, colour by colour.
						'photos'    => self::by_color( $state ),
					) + ( ProdigiCatalog::SOURCE === $base->source ? array( 'sku' => (string) self::prodigi_sku( $provider, $color['key'] ) ) : array() ) + ( $test ? array( 'test' => true ) : array() )
				);

				// What a job that stopped answering left at the provider.
				return is_array( $state['task'] ?? null ) ? $state['task'] : array();
			}
		);

		if ( null !== $left ) {
			if ( array() !== $left ) {
				$this->clean( $base->source, $left );
			}

			$this->schedule( $id, $token, 0 );
		}

		return true;
	}

	/**
	 * Starts the photos of every base product whose photos are missing or of
	 * something that changed.
	 *
	 * @return int How many were started.
	 * @throws DatabaseException When the base products cannot be read.
	 */
	public function start_stale(): int {
		$started = 0;

		foreach ( $this->bases->all() as $base ) {
			if ( null !== $base->id && $this->available( $base->source ) && self::stale( $base, $this->bases->provider( $base->id ) ) && $this->start( $base->id ) ) {
				++$started;
			}
		}

		return $started;
	}

	/**
	 * The job: one step, under a lock per base product; never throws.
	 *
	 * @param mixed $base_id Base product.
	 * @param mixed $token   The job's token (`job` in the state); a step of a job before ends at once.
	 */
	public function run( mixed $base_id, mixed $token = 0 ): void {
		$id    = is_numeric( $base_id ) ? (int) $base_id : 0;
		$token = is_numeric( $token ) ? (int) $token : 0;

		if ( $id < 1 || ! $this->current( $id, $token ) ) {
			return;
		}

		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		// Busy: asked again. A database without named locks (null) is not waited for: the token keeps one job per base product.
		if ( null !== $acquired && ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) ) {
			$this->schedule( $id, $token, self::POLL_DELAY );

			return;
		}

		try {
			$this->step( $id, $token );
		} catch ( PrintfulException | GelatoException | ProdigiException | PrintifyException $e ) {
			if ( in_array( $e->reason(), array( PrintfulException::RATE_LIMITED, GelatoException::RATE_LIMITED, ProdigiException::RATE_LIMITED, PrintifyException::RATE_LIMITED, ProdigiException::NOT_READY ), true ) ) {
				// The step was counted already, so this ends at MAX_POLLS too.
				$this->schedule( $id, $token, max( self::POLL_DELAY, $e->retry_after ) );
			} elseif ( $e instanceof ProdigiException && $e->retryable() ) {
				// Step 79.4 (ADR-140): a timeout or 5xx is asked again, each time later.
				$this->retry_later( $id, $token, $e );
			} else {
				$this->fail( $id, $token, $e->reason(), $e->call . ( '' === $e->detail ? '' : ': ' . $e->detail ) );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The provider photos of a base product failed.',
				array(
					'base_id'   => $id,
					'exception' => $e::class,
					'message'   => $e->getMessage(),
				)
			);
			$this->fail( $id, $token, 'error', '' );
		} finally {
			if ( null !== $acquired ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
			}
		}
	}

	/**
	 * Whether a job's token is the running job's.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 */
	private function current( int $id, int $token ): bool {
		try {
			$state = $this->bases->find( $id )->provider_photos ?? array();
		} catch ( DatabaseException ) {
			return false;
		}

		return $token > 0 && self::RUNNING === ( $state['state'] ?? '' ) && (int) ( $state['job'] ?? 0 ) === $token;
	}

	/**
	 * Starts the provider's work, or asks how far it got and keeps the photos
	 * once they are there.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @throws PrintfulException|GelatoException|ProdigiException|PrintifyException When the provider refuses or fails.
	 * @throws DatabaseException When it cannot be read or stored.
	 * @throws DesignerException When a photo is refused.
	 */
	private function step( int $id, int $token ): void {
		$base     = $this->bases->find( $id );
		$provider = $this->bases->provider( $id );
		$state    = null === $base ? array() : $base->provider_photos;

		if ( null === $base || null === $provider || self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['job'] ?? 0 ) !== $token ) {
			return;
		}

		$task    = is_array( $state['task'] ?? null ) ? $state['task'] : array();
		$pending = is_array( $state['pending'] ?? null ) ? $state['pending'] : array();

		// The provider is done: the next colours are downloaded (counted on their own, not as polls).
		if ( array() !== $pending ) {
			$state['downloads'] = (int) ( $state['downloads'] ?? 0 ) + 1;

			if ( $state['downloads'] > self::MAX_POLLS ) {
				$this->spent( $id, 'downloads', self::MAX_POLLS );
				$this->fail( $id, $token, 'timeout', 'the image was never there to download' );

				return;
			}

			$this->save( $id, $state );
			$this->download( $id, $token, $base, $pending );

			return;
		}

		$state['attempts'] = (int) ( $state['attempts'] ?? 0 ) + 1;

		if ( $state['attempts'] > self::budget( $state ) ) {
			$this->spent( $id, 'polls', self::budget( $state ) );
			// The stg test 2026-12-12: the provider's last answer says why it never finished.
			$this->fail( $id, $token, 'timeout', is_array( $state['task'] ?? null ) && is_string( $state['task']['seen'] ?? null ) ? $state['task']['seen'] : '' );

			return;
		}

		// Counted before the provider is asked: a step that is only asked again (rate limit) counts too.
		$this->save( $id, $state );

		if ( array() === $task ) {
			$state['task'] = $this->begin( $base, $provider, self::requested( $base, $provider ), true === ( $state['test'] ?? false ) );
			$this->save( $id, $state );
			$this->schedule( $id, $token, self::POLL_DELAY );

			return;
		}

		[ $task, $urls ] = $this->collect( $base, $provider, $task, (string) ( $state['color'] ?? '' ) );
		$state['task']   = $task;
		$state['errors'] = 0;

		// The SKU the photos are of, after a switch too (stale() compares it).
		if ( ProdigiCatalog::SOURCE === $base->source && is_string( $task['sku'] ?? null ) ) {
			$state['sku'] = $task['sku'];
		}

		if ( null === $urls ) {
			$this->save( $id, $state );
			$this->schedule( $id, $token, self::POLL_DELAY );

			return;
		}

		if ( array() === $urls ) {
			// Step 79.4 (ADR-140): Prodigi's empty answer is not final; asked again later.
			$this->no_photos( $id, $token, $base );

			return;
		}

		// A test with a visible sheet (the stg test 2026-12-12) ends here: what Prodigi finished is shown, never kept.
		if ( true === ( $state['test'] ?? false ) ) {
			$this->save( $id, $state );
			$this->fail( $id, $token, self::TEST_SHEET, implode( ', ', array_column( array_merge( ...array_values( $urls ) ), 'label' ) ) );

			return;
		}

		$state['pending'] = $urls;
		// The colours this job makes: the others' photos go once it is done (keep()).
		$state['made'] = array_map( 'strval', array_keys( $urls ) );
		$this->save( $id, $state );
		$this->schedule( $id, $token, 0 );
	}

	/**
	 * Downloads and keeps the next COLORS_PER_STEP colours; once none is
	 * left the photos are ready and what the work left at the provider goes.
	 *
	 * @param int          $id      Base product.
	 * @param int          $token   The job's token.
	 * @param BaseProduct  $base    Base product.
	 * @param array<mixed> $pending Photo URLs per colour still to download.
	 * @throws PrintfulException|GelatoException|ProdigiException|PrintifyException When a download fails.
	 * @throws DatabaseException When they cannot be stored.
	 * @throws DesignerException When a photo is refused.
	 */
	private function download( int $id, int $token, BaseProduct $base, array $pending ): void {
		$photos = array();

		foreach ( array_slice( $pending, 0, self::COLORS_PER_STEP, true ) as $color => $list ) {
			$photos[ (string) $color ] = array();

			foreach ( is_array( $list ) ? $list : array() as $photo ) {
				if ( is_array( $photo ) && is_string( $photo['url'] ?? null ) ) {
					$photos[ (string) $color ][] = array(
						'label' => is_string( $photo['label'] ?? null ) ? $photo['label'] : '',
						'style' => is_string( $photo['style'] ?? null ) ? $photo['style'] : '',
						'bytes' => $this->fetch( $base->source, $photo['url'] ),
					);
				}
			}
		}

		$kept = $this->keep( $id, $token, $base, $photos );

		if ( null === $kept ) {
			return;
		}

		if ( ! $kept['done'] ) {
			$this->schedule( $id, $token, 0 );

			return;
		}

		$this->clean( $base->source, $kept['task'] );
	}

	/**
	 * A photo's bytes from the provider that made it.
	 *
	 * @param string $source The provider.
	 * @param string $url    The photo.
	 * @throws PrintfulException|GelatoException|ProdigiException|PrintifyException|DesignerException When it cannot be downloaded, or the provider is not set up (DesignerException).
	 */
	private function fetch( string $source, string $url ): string {
		return match ( $source ) {
			PrintfulCatalog::SOURCE => $this->api( $this->printful )->download( $url ),
			GelatoCatalog::SOURCE => $this->api( $this->gelato )->download( $url ),
			ProdigiCatalog::SOURCE => $this->api( $this->prodigi )->download( $url ),
			PrintifyCatalog::SOURCE => $this->api( $this->printify )->image( $url ),
			default => throw new DesignerException( DesignerException::BASE_UNKNOWN ),
		};
	}

	/**
	 * The colours to photograph with their first variant at the provider:
	 * the start colour first, then every colour with a variant whose sides
	 * are the start colour's (one task shows the same sides). Prodigi: the
	 * start colour only (its mockups cannot choose a colour).
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @return array<string, string> Variant by colour key.
	 */
	private static function requested( BaseProduct $base, array $provider ): array {
		$start = (string) ( BlankImages::start_color( $base )['key'] ?? '' );
		$sides = self::side_keys( $base, $provider, $start );
		$keys  = array_merge( array( $start ), ProdigiCatalog::SOURCE === $base->source ? array() : array_column( $base->colors, 'key' ) );
		$wants = array();

		foreach ( $keys as $color ) {
			$variant = self::first_variant( $provider, $color );

			if ( '' !== $variant && ! isset( $wants[ $color ] ) && self::side_keys( $base, $provider, $color ) === $sides ) {
				$wants[ $color ] = $variant;
			}
		}

		return $wants;
	}

	/**
	 * The sides of a colour that the provider prints on.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param string               $color    Colour key.
	 * @return list<BaseView>
	 */
	private static function sides( BaseProduct $base, array $provider, string $color ): array {
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();

		return array_values( array_filter( $base->views, static fn( BaseView $view ): bool => isset( $placements[ $view->key ] ) && ( array() === $view->colors || in_array( $color, $view->colors, true ) ) ) );
	}

	/**
	 * The keys of a colour's sides (sides()).
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param string               $color    Colour key.
	 * @return list<string>
	 */
	private static function side_keys( BaseProduct $base, array $provider, string $color ): array {
		return array_map( static fn( BaseView $view ): string => $view->key, self::sides( $base, $provider, $color ) );
	}

	/**
	 * Starts the provider's work for the requested colours.
	 *
	 * @param BaseProduct           $base     Base product.
	 * @param array<string, mixed>  $provider Its provider data.
	 * @param array<string, string> $colors   Variant by colour key (requested()), the start colour first.
	 * @param bool                  $test     Prodigi: a visible test sheet instead of the white one.
	 * @return array<string, mixed> What to ask about next; `colors`: the provider's variant by colour key.
	 * @throws DesignerException When the base product has no variant or side to photograph.
	 * @throws GelatoException When Gelato refuses or fails (Printful and Printify throw their own).
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	private function begin( BaseProduct $base, array $provider, array $colors, bool $test = false ): array {
		$start      = (string) array_key_first( $colors );
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();
		$sides      = self::sides( $base, $provider, $start );

		if ( array() === $colors || array() === $sides ) {
			throw new DesignerException( DesignerException::BASE_VIEW );
		}

		switch ( $base->source ) {
			case PrintfulCatalog::SOURCE:
				$variants = array_map( 'intval', array_values( $colors ) );
				// The stg test of 2.22.0: a phone case's chosen photos as the styles of the variants photographed.
				$styles = $this->printful_styles( $base, $provider, $variants );

				return array(
					'key'    => $this->api( $this->printful )->create_mockup_task( self::printful_task( array_merge( $provider, array( 'photos' => $styles ) ), $variants, $sides ) ),
					'colors' => $colors,
					'styles' => $styles,
				);
			case GelatoCatalog::SOURCE:
				// A poster's format sides each have their own variant: the first one's largest size (as the preview).
				$format = array_values( array_filter( $sides, static fn( BaseView $view ): bool => array() !== $view->formats ) )[0] ?? null;

				if ( null !== $format ) {
					foreach ( $colors as $color => $variant ) {
						$colors[ $color ] = (string) ( $provider['variants'][ $color ][ self::largest( $format->formats ) ] ?? $variant );
					}

					$sides = array( $format );
				}

				$holders = array_map(
					fn( BaseView $view ): array => array(
						'name'      => (string) $placements[ $view->key ],
						'fileUrl'   => $this->assets_url . 'blank.png',
						'fitMethod' => 'slice',
					),
					$sides
				);
				$answer  = $this->api( $this->gelato )->create_from_template(
					array(
						'templateId'                => (string) $provider['ref'],
						'title'                     => 'Merch Dashboard catalog (' . $base->name . ')',
						'description'               => '',
						'isVisibleInTheOnlineStore' => false,
						'variants'                  => array_map(
							static fn( string $variant ): array => array(
								'templateVariantId' => $variant,
								'imagePlaceholders' => $holders,
							),
							array_values( $colors )
						),
					)
				);
				$product = is_scalar( $answer['id'] ?? null ) ? (string) $answer['id'] : '';

				if ( 1 !== preg_match( '/^[A-Za-z0-9-]{1,100}$/', $product ) ) {
					throw new GelatoException( GelatoException::INVALID );
				}

				return array(
					'product' => $product,
					'colors'  => $colors,
				);
			case ProdigiCatalog::SOURCE:
				$ref = (string) ( $provider['ref'] ?? '' );

				// Step 78.4: a product Prodigi makes no mockups of is not asked.
				if ( ProdigiScenes::none( $ref ) ) {
					throw new ProdigiException( ProdigiException::UNAVAILABLE );
				}

				$sku = self::prodigi_sku( $provider, $start );

				if ( null === $sku ) {
					throw new ProdigiException( ProdigiException::UNAVAILABLE );
				}

				// The stg test 2026-12-12: Prodigi never finishes a mockup of a sheet of another size than the SKU's print area (an A4 sheet for the A5 notebook).
				[ $width, $height ] = self::sku_pixels( $sides[0], $provider, $sku );
				// The stg test 2026-12-12: a test sheet in the reference's colour (visible); else a white one, as Prodigi drew the transparent one black on a notebook.
				$clear = BaseProductRepository::SHEET_CLEAR === ( $provider['prodigi_sheet'] ?? null );
				$png   = $test ? ProdigiMasks::reference( $width, $height ) : ( $clear ? ProdigiMasks::reference( $width, $height, true ) : ProdigiMasks::white( $width, $height ) );

				if ( null === $png ) {
					throw new ProdigiException( ProdigiException::INVALID );
				}

				// The list's print area of the SKU first, then its others (ADR-140).
				$areas = ProdigiScenes::mockup_areas( $provider, $sku, $sides[0]->key );
				$areas = array() === $areas ? array( (string) $placements[ $sides[0]->key ] ) : $areas;

				// The list is the truth: its scenes of the SKU are asked for, never looked for.
				$scenes = ProdigiScenes::listed( $ref, $sku );
				$chosen = $provider['prodigi_scenes'] ?? null;

				// The SKUs to switch to when Prodigi never finishes one, with their print areas.
				$next = array();

				foreach ( array_slice( array_diff( self::prodigi_skus( $provider, $start ), array( $sku ) ), 0, self::SKU_SWITCHES ) as $other ) {
					$other_areas = ProdigiScenes::mockup_areas( $provider, $other, $sides[0]->key );

					if ( array() !== ProdigiScenes::listed( $ref, $other ) ) {
						$next[] = array(
							'sku'   => $other,
							'areas' => array() === $other_areas ? array( (string) $placements[ $sides[0]->key ] ) : $other_areas,
						);
					}
				}

				$asset = $this->api( $this->prodigi )->upload_asset( $png, 'merchboard-catalog-' . $sides[0]->key . '.png' );
				$task  = array(
					'asset'   => $asset,
					'ref'     => $ref,
					'next'    => $next,
					'sku'     => $sku,
					'area'    => $areas[0],
					'areas'   => $areas,
					'side'    => (string) $placements[ $sides[0]->key ],
					'scenes'  => $scenes,
					'want'    => count( $scenes ),
					'chosen'  => is_array( $chosen ) ? $chosen : null,
					'mockups' => array(),
					'colors'  => array( $start => $sku ),
					'test'    => $test,
				);
				$task  = self::traced( $task, sprintf( '%s sheet %d×%d px sent as asset %s', $test ? 'Visible test' : ( $clear ? 'Transparent' : 'White' ), $width, $height, $asset ) );

				return self::traced( $task, sprintf( 'SKU %s, print areas %s, scenes %s', $sku, implode( ', ', $areas ), implode( ', ', $scenes ) ) );
			case PrintifyCatalog::SOURCE:
				return $this->printify_product( $provider, $colors, $sides );
		}

		throw new DesignerException( DesignerException::BASE_UNKNOWN );
	}

	/**
	 * Asks the provider how far it got: the task as it is now, and the
	 * photos' URLs per colour once they are done; null while it works.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param array<string, mixed> $task     What was started.
	 * @param string               $color    The start colour of a task of 2.12 or before (without `colors`).
	 * @return array{0: array<string, mixed>, 1: array<string, list<array{label: string, url: string}>>|null}
	 * @throws PrintfulException|GelatoException|ProdigiException|PrintifyException When the provider refuses or fails.
	 */
	private function collect( BaseProduct $base, array $provider, array $task, string $color ): array {
		$colors = array();

		foreach ( is_array( $task['colors'] ?? null ) ? $task['colors'] : array( $color => (string) ( $task['variant'] ?? '' ) ) as $key => $variant ) {
			$colors[ (string) $key ] = is_scalar( $variant ) ? (string) $variant : '';
		}

		switch ( $base->source ) {
			case PrintfulCatalog::SOURCE:
				return array( $task, $this->printful_photos( is_array( $task['styles'] ?? null ) ? array_merge( $provider, array( 'photos' => $task['styles'] ) ) : $provider, (string) ( $task['key'] ?? '' ), $colors ) );
			case GelatoCatalog::SOURCE:
				return array( $task, $this->gelato_photos( $provider, $colors, $task ) );
			case ProdigiCatalog::SOURCE:
				return $this->prodigi_photos( $task, (string) array_key_first( $colors ), (int) $base->id );
			case PrintifyCatalog::SOURCE:
				return array( $task, $this->printify_photos( $provider, $colors, $task ) );
		}

		return array( $task, array() );
	}

	/**
	 * The administrator's mockup styles for Printful's variants: on a phone
	 * case (model sides) the styles of the same photos that the variants have
	 * (PrintfulCatalog::styles_for()); elsewhere as chosen.
	 *
	 * @phpstan-param list<int> $variants
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param int[]                $variants The variants photographed.
	 * @return list<string>
	 * @throws PrintfulException When Printful is rate limited.
	 */
	private function printful_styles( BaseProduct $base, array $provider, array $variants ): array {
		$photos = array_values( array_map( 'strval', is_array( $provider['photos'] ?? null ) ? $provider['photos'] : array() ) );

		if ( array() === $photos || array() === ModelFrames::sides( $base, $base->source ) ) {
			return $photos;
		}

		try {
			$rows = PrintfulCatalog::style_rows( $this->api( $this->printful ), (int) ( $provider['ref'] ?? 0 ) );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				throw $e;
			}

			return $photos;
		}

		return PrintfulCatalog::styles_for( $rows, $photos, $variants );
	}

	/**
	 * A v2 mockup task of the transparent file on every side of every
	 * colour's variant, with the administrator's mockup styles.
	 *
	 * @phpstan-param list<int> $variants
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param int[]                $variants Printful's variants (one per colour).
	 * @param BaseView[]           $sides    Sides.
	 * @return array<string, mixed>
	 */
	private static function printful_task( array $provider, array $variants, array $sides ): array {
		$model  = self::size_of( $provider, (string) ( $variants[0] ?? '' ) );
		$task   = array(
			'source'              => 'catalog',
			'catalog_product_id'  => (int) ( $provider['ref'] ?? 0 ),
			'catalog_variant_ids' => $variants,
			'placements'          => array_map(
				static function ( BaseView $view ) use ( $provider, $model ): array {
					// The stg test of 2.22.0: a model side is as large as its largest model; the model photographed has its own print size.
					$format = ModelFrames::is_model_side( $view, PrintfulCatalog::SOURCE ) ? ( $view->formats[ $model ] ?? null ) : null;
					$wide   = null === $format ? $view->width_mm : (int) round( $format['width_mm'] );
					$high   = null === $format ? $view->height_mm : (int) round( $format['height_mm'] );

					[ $width, $height ] = null === $format ? $view->print_pixels() : array( max( 1, (int) round( $format['width_mm'] * $view->dpi / 25.4 ) ), max( 1, (int) round( $format['height_mm'] * $view->dpi / 25.4 ) ) );

					return array(
						'placement' => (string) ( $provider['placements'][ $view->key ] ?? '' ),
						'technique' => (string) ( $provider['techniques'][ $view->key ] ?? 'dtg' ),
						'layers'    => array(
							array(
								'type'     => 'file',
								'url'      => BlankPrintFiles::url( $width, $height ),
								'position' => PrintfulMockups::position( $wide, $high, $width, $height ),
							),
						),
					);
				},
				$sides
			),
		);
		$photos = is_array( $provider['photos'] ?? null ) ? $provider['photos'] : array();

		if ( array() !== $photos ) {
			$task['mockup_style_ids'] = array_map( 'intval', $photos );
		}

		if ( is_array( $provider['options'] ?? null ) && array() !== $provider['options'] ) {
			$task['product_options'] = $provider['options'];
		}

		return array(
			'format'   => 'jpg',
			'products' => array( $task ),
		);
	}

	/**
	 * Printful's photos per colour once the task is done (by each row's
	 * `catalog_variant_id`): the chosen styles in their order, else every
	 * photo. A task of one colour takes every row.
	 *
	 * @param array<string, mixed>  $provider Provider data.
	 * @param string                $key      The task.
	 * @param array<string, string> $colors   Printful's variant by colour key.
	 * @return array<string, list<array{label: string, url: string}>>|null
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function printful_photos( array $provider, string $key, array $colors ): ?array {
		$api    = $this->api( $this->printful );
		$answer = $api->mockup_task( $key );
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'failed' === $status ) {
			$reason = $answer['failure_reasons'][0]['detail'] ?? 'failed';

			throw new PrintfulException( PrintfulException::FAILED, 0, 'mockup task', is_string( $reason ) ? mb_substr( $reason, 0, 300 ) : 'failed' );
		}

		if ( 'completed' !== $status ) {
			return null;
		}

		$styles = array_map( 'strval', is_array( $provider['photos'] ?? null ) ? $provider['photos'] : array() );
		$by_id  = array_flip( $colors );
		$rows   = is_array( $answer['catalog_variant_mockups'] ?? null ) ? $answer['catalog_variant_mockups'] : array();
		$known  = array_filter( $rows, static fn( mixed $row ): bool => is_array( $row ) && is_scalar( $row['catalog_variant_id'] ?? null ) && isset( $by_id[ (string) $row['catalog_variant_id'] ] ) );
		// Review 2.13.0: rows of no variant asked for, as before phase 70, are the first (start) colour's.
		$only    = 1 === count( $colors ) || array() === $known ? (string) array_key_first( $colors ) : null;
		$urls    = array();
		$results = array();

		foreach ( $rows as $row ) {
			$variant = is_array( $row ) && is_scalar( $row['catalog_variant_id'] ?? null ) ? (string) $row['catalog_variant_id'] : '';
			$color   = $only ?? ( isset( $by_id[ $variant ] ) ? (string) $by_id[ $variant ] : null );

			if ( null === $color ) {
				continue;
			}

			foreach ( is_array( $row ) && is_array( $row['mockups'] ?? null ) ? $row['mockups'] : array() as $mockup ) {
				$url   = is_array( $mockup ) && is_string( $mockup['mockup_url'] ?? null ) ? $mockup['mockup_url'] : '';
				$style = is_array( $mockup ) && is_scalar( $mockup['style_id'] ?? null ) ? (string) $mockup['style_id'] : '';

				// Printful adds styles nobody asked for (a real answer, 2026-10-31).
				if ( '' !== $url && ( array() === $styles || in_array( $style, $styles, true ) ) ) {
					$urls[ $color ] ??= array();
					$urls[ $color ][ array() === $styles ? count( $urls[ $color ] ) : (int) array_search( $style, $styles, true ) ] ??= array(
						'url'   => $url,
						'style' => $style,
					);
				}
			}
		}

		foreach ( $urls as $color => $list ) {
			ksort( $list );
			// The stg test of 2.22.0: the photo's style, so the administrator sees its name under it (never creators).
			$results[ $color ] = array_map(
				static fn( array $photo ): array => array(
					'label' => '',
					'url'   => $photo['url'],
					'style' => $photo['style'],
				),
				array_slice( array_values( $list ), 0, self::MAX_PHOTOS )
			);
		}

		return $results;
	}

	/**
	 * At most MAX_PHOTOS URLs as photos without a label.
	 *
	 * @phpstan-param list<string> $urls
	 *
	 * @param string[] $urls URLs.
	 * @return list<array{label: string, url: string}>
	 */
	private static function listed( array $urls ): array {
		return array_map(
			static fn( string $url ): array => array(
				'label' => '',
				'url'   => $url,
			),
			array_slice( $urls, 0, self::MAX_PHOTOS )
		);
	}

	/**
	 * Gelato's images per colour once the product is active, at the chosen
	 * positions.
	 *
	 * @param array<string, mixed>  $provider Provider data.
	 * @param array<string, string> $colors   Template variant by colour key.
	 * @param array<string, mixed>  $task     The product.
	 * @return array<string, list<array{label: string, url: string}>>|null
	 * @throws GelatoException When Gelato refuses or fails.
	 */
	private function gelato_photos( array $provider, array $colors, array $task ): ?array {
		$answer = $this->api( $this->gelato )->product( (string) ( $task['product'] ?? '' ) );
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'publishing_error' === $status ) {
			throw new GelatoException( GelatoException::FAILED, 0, 'product', 'publishing_error' );
		}

		$images = 'active' === $status ? GelatoCatalog::variant_images( $answer, $colors ) : array();

		if ( array() === $images ) {
			return null;
		}

		$chosen  = $provider['gelato_photos'] ?? null;
		$results = array();

		foreach ( $images as $color => $list ) {
			$urls = array();

			foreach ( $list as $position => $url ) {
				if ( ! is_array( $chosen ) || array() === ( $provider['gelato_thumbs'] ?? array() ) || in_array( (int) $position, $chosen, true ) ) {
					$urls[] = (string) $url;
				}
			}

			if ( array() !== $urls ) {
				$results[ (string) $color ] = self::listed( $urls );
			}
		}

		return $results;
	}

	/**
	 * Prodigi's scenes (step 78.4, 79.1): asks for the scenes the list gives
	 * the SKU and keeps the ones Prodigi made (a refusal, 422, leaves the
	 * scene out). Then gives the URLs of the chosen ones (the first without a
	 * choice) in the start colour once each is completed.
	 *
	 * @param array<string, mixed> $task  The asset and its mockups; `false` for a scene Prodigi refused.
	 * @param string               $color The start colour.
	 * @param int                  $id    Base product.
	 * @return array{0: array<string, mixed>, 1: array<string, list<array{label: string, url: string}>>|null}
	 * @throws ProdigiException When Prodigi refuses or fails (NOT_READY: asked again); a DatabaseException when the scenes found cannot be stored.
	 */
	private function prodigi_photos( array $task, string $color, int $id ): array {
		$api     = $this->api( $this->prodigi );
		$asset   = (string) ( $task['asset'] ?? '' );
		$mockups = is_array( $task['mockups'] ?? null ) ? $task['mockups'] : array();
		$scenes  = array_map( 'strval', is_array( $task['scenes'] ?? null ) ? $task['scenes'] : array() );
		// A task of 2.14 or before tried its chosen scenes only, and showed each.
		$probe   = array_key_exists( 'want', $task );
		$want    = $probe ? (int) $task['want'] : min( count( $scenes ), self::MAX_PHOTOS );
		$refused = 0;

		foreach ( $scenes as $scene ) {
			if ( count( array_filter( $mockups, static fn( mixed $mockup ): bool => false !== $mockup ) ) >= $want || $refused >= self::REFUSALS_PER_STEP ) {
				break;
			}

			if ( array_key_exists( $scene, $mockups ) ) {
				continue;
			}

			// Step 79.4 (ADR-140): the print area that worked first, then the others, before the scene counts as refused.
			$area  = (string) ( $task['area'] ?? '' );
			$areas = array_values( array_unique( array_merge( array( $area ), array_map( 'strval', is_array( $task['areas'] ?? null ) ? $task['areas'] : array() ) ) ) );

			foreach ( $areas as $try ) {
				try {
					// One per step, stored before Prodigi is asked again: a refusal of a later call must not lose its id (a mockup outlives its asset).
					$mockups[ $scene ] = $api->create_mockup( $asset, (string) ( $task['sku'] ?? '' ), $try, $scene );
					$task['mockups']   = $mockups;
					$task['area']      = $try;

					return array( self::traced( $task, sprintf( '%s asked on %s: mockup %s', $scene, $try, (string) $mockups[ $scene ] ) ), null );
				} catch ( ProdigiException $e ) {
					if ( ProdigiException::UNAVAILABLE !== $e->reason() ) {
						throw $e;
					}

					// No mockup of this scene on this print area: nothing was made, so the next is tried in the same step.
					++$refused;
					$task = self::traced( $task, sprintf( '%s refused on %s', $scene, $try ) );
				}
			}

			$mockups[ $scene ] = false;
			$task['mockups']   = $mockups;
		}

		if ( $refused >= self::REFUSALS_PER_STEP ) {
			return array( $task, null );
		}

		$made = array_keys( array_filter( $mockups, static fn( mixed $mockup ): bool => false !== $mockup ) );
		$made = array_map( 'strval', $made );

		// What Prodigi made of the list's scenes (a task from 2.15 may still hold Prodigi's default, '').
		if ( $probe && ! isset( $task['found'] ) && array( '' ) !== $scenes ) {
			$this->bases->set_prodigi_available( $id, $made );
			$task['found'] = true;

			// The print area that gave the photos is tried first next time (ADR-140).
			if ( array() !== $made && '' !== (string) ( $task['side'] ?? '' ) ) {
				$this->bases->add_prodigi_areas( $id, array( (string) ( $task['sku'] ?? '' ) . '|' . (string) $task['side'] => (string) ( $task['area'] ?? '' ) ) );
			}
		}

		$chosen = $probe && is_array( $task['chosen'] ?? null ) ? array_values( array_intersect( array_map( 'strval', $task['chosen'] ), $made ) ) : null;
		// Review of phase 79: none of the chosen scenes made, but others were: the first is shown, never "no photos".
		$chosen = array() === $chosen ? null : $chosen;
		$wanted = array_slice( $chosen ?? ( $probe ? array_slice( $made, 0, 1 ) : $made ), 0, self::MAX_PHOTOS );

		if ( array() === $wanted ) {
			return array( $task, array() );
		}

		// The stg test 2026-12-12: Prodigi left a notebook's Angled mockup `processing` for 15 minutes and never made its image.
		// After STUCK_POLLS every scene it made is asked, and the ones it finished are used instead of one that hangs.
		$task['polls'] = (int) ( $task['polls'] ?? 0 ) + 1;
		$late          = $task['polls'] > self::STUCK_POLLS;
		$asked         = $late ? array_values( array_unique( array_merge( $wanted, $made ) ) ) : $wanted;
		$urls          = array();
		$failed        = array();
		$seen          = array();
		$all           = array();

		// The asset's own state now and then: a sheet Prodigi never took in would hang every mockup.
		if ( 1 === $task['polls'] || 0 === $task['polls'] % self::STUCK_POLLS ) {
			try {
				$task = self::traced( $task, 'Asset ' . $asset . ': ' . $api->asset_status( $asset ) );
			} catch ( ProdigiException $e ) {
				$task = self::traced( $task, 'Asset ' . $asset . ': not read (' . $e->reason() . ')' );
			}
		}

		foreach ( $asked as $scene ) {
			$answer = $api->mockup( $asset, (string) $mockups[ $scene ] );
			$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';
			$url    = is_array( $answer['result'] ?? null ) && is_string( $answer['result']['url'] ?? null ) ? $answer['result']['url'] : '';

			$all[] = $scene . ': ' . ( '' === $status ? 'no status' : $status ) . ( '' === $url ? ', no image URL' : ', image URL given' );

			if ( 'completed' === $status && '' !== $url ) {
				$urls[ $scene ] = $url;

				continue;
			}

			if ( 'failed' === $status ) {
				$failed[] = $scene;
			}

			// Kept for a timeout's log and admin: Prodigi's own status, never a URL or key.
			$seen[] = $scene . ': ' . ( '' === $status ? 'no status' : $status ) . ( '' === $url ? ', no image URL' : '' );
		}

		$task['seen'] = mb_substr( implode( '; ', $seen ), 0, 200 );
		$task         = self::traced( $task, implode( '; ', $all ) );

		if ( count( $failed ) === count( $asked ) ) {
			throw new ProdigiException( ProdigiException::FAILED, 0, 'mockup', implode( ', ', $failed ) );
		}

		$ready = array_values( array_intersect( $wanted, array_keys( $urls ) ) );
		$open  = array_diff( $wanted, $ready, $failed );

		if ( array() !== $open || array() === $ready ) {
			// The stg test 2026-12-12: Prodigi finished no scene of the SKU (every graph notebook hung), so the next SKU is asked.
			$switched = $late && array() === $urls ? self::switched( $task ) : null;

			if ( null !== $switched ) {
				// Remembered on the base product: its later photos and the creators' mockups pass the SKU over.
				$this->bases->add_prodigi_hung( $id, array( (string) ( $task['sku'] ?? '' ) ) );

				return array( $switched, null );
			}

			if ( ! $late || array() === $urls ) {
				// Every wanted scene failed: the others are asked at the next step.
				$task['polls'] = array() === $open ? max( $task['polls'], self::STUCK_POLLS ) : $task['polls'];

				return array( $task, null );
			}

			// The wanted scenes that are done, then the others Prodigi finished, as many as were wanted.
			$ready = array_slice( array_values( array_unique( array_merge( $ready, array_keys( $urls ) ) ) ), 0, count( $wanted ) );
		}

		$task   = self::traced( $task, 'Photos of ' . implode( ', ', $ready ) );
		$photos = array_map(
			static fn( string $scene ): array => array(
				'label' => $scene,
				'url'   => $urls[ $scene ],
			),
			$ready
		);

		return array( $task, array( $color => $photos ) );
	}

	/**
	 * The task moved to the next SKU of `next`, its scenes asked anew on the
	 * same sheet; null when there is none left. The hung mockups are kept in
	 * `dropped`, so they are deleted at Prodigi with the rest.
	 *
	 * @param array<string, mixed> $task The task.
	 * @return array<string, mixed>|null
	 */
	private static function switched( array $task ): ?array {
		$next     = is_array( $task['next'] ?? null ) ? array_values( $task['next'] ) : array();
		$switched = is_array( $task['switched'] ?? null ) ? array_values( $task['switched'] ) : array();
		$to       = $next[0] ?? null;
		$sku      = is_array( $to ) && is_string( $to['sku'] ?? null ) ? $to['sku'] : '';
		$scenes   = '' === $sku ? array() : ProdigiScenes::listed( (string) ( $task['ref'] ?? '' ), $sku );

		if ( array() === $scenes || count( $switched ) >= self::SKU_SWITCHES ) {
			return null;
		}

		$from  = (string) ( $task['sku'] ?? '' );
		$areas = array_values( array_map( 'strval', is_array( $to['areas'] ?? null ) ? $to['areas'] : array() ) );
		$hung  = array_values( array_filter( is_array( $task['mockups'] ?? null ) ? $task['mockups'] : array(), 'is_string' ) );
		$polls = (int) ( $task['polls'] ?? 0 );

		unset( $task['found'] );
		$task['dropped']  = array_values( array_merge( is_array( $task['dropped'] ?? null ) ? $task['dropped'] : array(), $hung ) );
		$task['switched'] = array_merge( $switched, array( $from ) );
		$task['next']     = array_slice( $next, 1 );
		$task['sku']      = $sku;
		$task['area']     = $areas[0] ?? (string) ( $task['area'] ?? '' );
		$task['areas']    = array() === $areas ? array( $task['area'] ) : $areas;
		$task['scenes']   = $scenes;
		$task['want']     = count( $scenes );
		$task['mockups']  = array();
		$task['polls']    = 0;
		$task['colors']   = array_map( static fn(): string => $sku, is_array( $task['colors'] ?? null ) ? $task['colors'] : array() );

		return self::traced( $task, sprintf( 'Prodigi finished no scene of %1$s after %2$d polls: switched to %3$s (scenes %4$s)', $from, $polls, $sku, implode( ', ', $scenes ) ) );
	}

	/**
	 * A temporary Printify product of the transparent file in every
	 * requested colour.
	 *
	 * @param array<string, mixed>  $provider Provider data.
	 * @param array<string, string> $colors   Printify's variant by colour key.
	 * @param BaseView[]            $sides    Sides.
	 * @return array<string, mixed>
	 * @throws PrintifyException When Printify refuses or fails.
	 */
	private function printify_product( array $provider, array $colors, array $sides ): array {
		$variants = array_map( 'intval', array_values( $colors ) );

		$api  = $this->api( $this->printify );
		$shop = null === $this->account ? '' : $this->account->shop();

		if ( '' === $shop || 1 !== preg_match( '/^(\d{1,9})-(\d{1,9})$/D', (string) ( $provider['ref'] ?? '' ), $ref ) ) {
			throw new PrintifyException( PrintifyException::INVALID );
		}

		$uploads = array();
		$places  = array();

		try {
			foreach ( $sides as $index => $view ) {
				[ $width, $height ] = $view->print_pixels();
				$factor             = min( 1, self::UPLOAD_PIXELS / max( $width, $height ) );
				$png                = ProdigiMasks::reference( max( 1, (int) round( $width * $factor ) ), max( 1, (int) round( $height * $factor ) ), true );

				if ( null === $png ) {
					throw new PrintifyException( PrintifyException::INVALID );
				}

				$uploads[] = $api->upload( 'merch-catalog-' . ( $index + 1 ) . '.png', $png );
				$places[]  = array(
					'position' => (string) ( $provider['placements'][ $view->key ] ?? '' ),
					'images'   => array(
						array(
							'id'    => (string) end( $uploads ),
							'x'     => 0.5,
							'y'     => 0.5,
							'scale' => 1,
							'angle' => 0,
						),
					),
				);
			}

			$product = $api->create_product(
				$shop,
				array(
					'title'             => 'Merch Dashboard catalog (temporary)',
					'description'       => 'Made for the photos of a blank product and deleted soon after. Never published.',
					'blueprint_id'      => (int) $ref[1],
					'print_provider_id' => (int) $ref[2],
					'variants'          => array_map(
						static fn( int $variant ): array => array(
							'id'         => $variant,
							'price'      => 10000,
							'is_enabled' => true,
						),
						$variants
					),
					'print_areas'       => array(
						array(
							'variant_ids'  => $variants,
							'placeholders' => $places,
						),
					),
				)
			);
		} catch ( PrintifyException $e ) {
			// Not stored as a task yet: the uploads go here (a retry uploads again).
			$this->clean( PrintifyCatalog::SOURCE, array( 'uploads' => $uploads ) );

			throw $e;
		}

		return array(
			'key'     => $shop . ':' . ( is_scalar( $product['id'] ?? null ) ? (string) $product['id'] : '' ),
			'colors'  => $colors,
			'uploads' => $uploads,
		);
	}

	/**
	 * Printify's photos of the chosen cameras per colour once it lists them.
	 *
	 * @param array<string, mixed>  $provider Provider data.
	 * @param array<string, string> $colors   Printify's variant by colour key.
	 * @param array<string, mixed>  $task     The temporary product.
	 * @return array<string, list<array{label: string, url: string}>>|null
	 * @throws PrintifyException When Printify refuses or fails.
	 */
	private function printify_photos( array $provider, array $colors, array $task ): ?array {
		[ $shop, $product ] = explode( ':', (string) ( $task['key'] ?? '' ), 2 ) + array( '', '' );
		$photos             = PrintifyCatalog::photos( $this->api( $this->printify )->product( $shop, $product ), array_map( 'strval', array_flip( $colors ) ) );

		if ( array() === $photos ) {
			return null;
		}

		$chosen = is_array( $provider['printify_photos'] ?? null ) ? array_map( 'strval', $provider['printify_photos'] ) : null;
		$kept   = array();

		foreach ( $photos as $name => $by_color ) {
			foreach ( $by_color as $color => $url ) {
				if ( count( $kept[ $color ] ?? array() ) < self::MAX_PHOTOS && ( null === $chosen || in_array( (string) $name, $chosen, true ) ) ) {
					$kept[ $color ][] = array(
						'label' => (string) $name,
						'url'   => $url,
					);
				}
			}
		}

		return $kept;
	}

	/**
	 * Removes what the work left at the provider; failures are only logged.
	 *
	 * @param string               $source The provider.
	 * @param array<string, mixed> $task   What was started.
	 */
	private function clean( string $source, array $task ): void {
		$calls    = array();
		$prodigi  = $this->prodigi;
		$printify = $this->printify;
		$catalog  = $this->catalog;

		if ( ProdigiCatalog::SOURCE === $source && null !== $prodigi && is_string( $task['asset'] ?? null ) ) {
			$asset = $task['asset'];

			// A refused scene (false) made nothing; `dropped` holds the mockups of an SKU switched from.
			foreach ( array_filter( array_merge( array_values( is_array( $task['mockups'] ?? null ) ? $task['mockups'] : array() ), is_array( $task['dropped'] ?? null ) ? $task['dropped'] : array() ), 'is_string' ) as $mockup ) {
				$calls[] = static fn() => $prodigi->delete_mockup( $asset, $mockup );
			}

			$calls[] = static fn() => $prodigi->delete_asset( $asset );
		}

		if ( PrintifyCatalog::SOURCE === $source && null !== $printify ) {
			if ( null !== $catalog && is_string( $task['key'] ?? null ) ) {
				$key     = $task['key'];
				$calls[] = static fn() => $catalog->forget( array( 'renders' => array( 'mockups' => array( 'key' => $key ) ) ) );
			}

			foreach ( is_array( $task['uploads'] ?? null ) ? $task['uploads'] : array() as $upload ) {
				$calls[] = static fn() => $printify->archive_upload( (string) $upload );
			}
		}

		// Each on its own: one refusal must not leave the rest behind.
		foreach ( $calls as $call ) {
			try {
				$call();
			} catch ( Throwable $e ) {
				$this->logger->warning(
					'What the provider photos of a base product left at the provider could not be removed.',
					array(
						'source'    => $source,
						'exception' => $e::class,
					)
				);
			}
		}
	}

	/**
	 * Keeps the downloaded colours' photos as assets (a JPEG of at most
	 * PIXELS on white each): each colour's replace the ones before, whose
	 * files go after the commit. A colour of which no photo could be read
	 * keeps the ones before. The colours leave `pending`; with none left the
	 * photos are ready, or failed (`no_photos`) when no colour has any.
	 *
	 * @param int                                                                      $id     Base product.
	 * @param int                                                                      $token  The job's token.
	 * @param BaseProduct                                                              $base   Base product.
	 * @param array<string, list<array{label: string, style?: string, bytes: string}>> $photos Photos per colour.
	 * @return array{done: bool, task: array<string, mixed>}|null Null when the job was started again or ended meanwhile.
	 * @throws DatabaseException When they cannot be stored.
	 * @throws DesignerException When a photo is refused.
	 */
	private function keep( int $id, int $token, BaseProduct $base, array $photos ): ?array {
		$stored = array();

		try {
			foreach ( $photos as $color => $list ) {
				$stored[ $color ] = array();

				foreach ( $list as $photo ) {
					$file = $this->store( $photo['bytes'] );

					if ( null !== $file ) {
						$stored[ $color ][] = array(
							'label' => $photo['label'],
							'style' => $photo['style'] ?? '',
							'file'  => $file,
						);
					}
				}
			}

			$result = $this->transaction->run(
				function () use ( $id, $token, $base, $stored ): ?array {
					$state = $this->bases->locked_provider_photos( $id );

					// Deleted or started again meanwhile: nothing is kept.
					if ( self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['job'] ?? 0 ) !== $token ) {
						return null;
					}

					$kept    = self::by_color( $state );
					$pending = is_array( $state['pending'] ?? null ) ? $state['pending'] : array();
					$gone    = array();

					foreach ( $stored as $color => $list ) {
						unset( $pending[ $color ] );

						if ( array() === $list ) {
							continue;
						}

						$gone           = array_merge( $gone, array_column( $kept[ $color ] ?? array(), 'asset' ) );
						$kept[ $color ] = array();

						foreach ( $list as $photo ) {
							$kept[ $color ][] = array_filter(
								array(
									'asset' => $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – catalog photo', $photo['file'] ),
									'label' => $photo['label'],
									'style' => $photo['style'],
								),
								static fn( mixed $value, string $key ): bool => 'style' !== $key || '' !== $value,
								ARRAY_FILTER_USE_BOTH
							);
						}
					}

					$task             = is_array( $state['task'] ?? null ) ? $state['task'] : array();
					$done             = array() === $pending;
					$made             = is_array( $state['made'] ?? null ) ? array_map( 'strval', $state['made'] ) : null;
					$state['pending'] = $pending;
					$state['touched'] = time();

					// Review 2.13.0: a colour this job had no photos of (removed, other sides, none from the provider) shows the drawn pictures again.
					if ( $done && null !== $made ) {
						foreach ( array_keys( $kept ) as $color ) {
							if ( ! in_array( (string) $color, $made, true ) ) {
								$gone = array_merge( $gone, array_column( $kept[ $color ], 'asset' ) );
								unset( $kept[ $color ] );
							}
						}
					}

					$state['photos'] = $kept;

					if ( $done ) {
						$state['state'] = array() === $kept ? self::FAILED : self::READY;
						$state['error'] = array() === $kept ? 'no_photos' : '';
						$state['trace'] = self::traced( $task, 'Photos kept' )['trace'];
						$state['task']  = array();
					}

					$this->bases->set_provider_photos( $id, $state );

					return array(
						'done' => $done,
						'task' => $task,
						'gone' => $gone,
					);
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			$this->delete_stored( $stored );

			throw $e;
		}

		if ( null === $result ) {
			$this->delete_stored( $stored );

			return null;
		}

		$this->forget( $result['gone'] );

		return array(
			'done' => $result['done'],
			'task' => $result['task'],
		);
	}

	/**
	 * Deletes the files of photos that were not kept.
	 *
	 * @param array<string, list<array{label: string, file: array{file: string, mime: string, width: int, height: int, bytes: int}}>> $stored Stored photos per colour.
	 */
	private function delete_stored( array $stored ): void {
		foreach ( $stored as $list ) {
			foreach ( $list as $photo ) {
				$this->files->delete( $photo['file']['file'] );
			}
		}
	}

	/**
	 * A photo as a stored file: a JPEG on white of at most PIXELS; null where
	 * GD cannot read it (creators are sent JPEGs only).
	 *
	 * @param string $bytes The provider's image.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}|null
	 * @throws DesignerException When it is no image the designer takes.
	 */
	private function store( string $bytes ): ?array {
		return self::store_jpeg( $this->files, $bytes );
	}

	/**
	 * A provider's photo as a stored file: a JPEG on white of at most PIXELS;
	 * null where GD cannot read it (also the photos per model, phase 82).
	 *
	 * @param DesignerFiles $files The private files.
	 * @param string        $bytes The provider's image.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}|null
	 * @throws DesignerException When it is no image the designer takes.
	 */
	public static function store_jpeg( DesignerFiles $files, string $bytes ): ?array {
		$image = function_exists( 'imagecreatefromstring' ) ? @imagecreatefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A provider's image; failure is checked.
		$jpeg  = null;

		if ( false !== $image ) {
			$factor = min( 1, self::PIXELS / max( imagesx( $image ), imagesy( $image ) ) );
			$width  = max( 1, (int) round( imagesx( $image ) * $factor ) );
			$height = max( 1, (int) round( imagesy( $image ) * $factor ) );
			$canvas = imagecreatetruecolor( $width, $height );

			if ( false !== $canvas ) {
				imagefill( $canvas, 0, 0, (int) imagecolorallocate( $canvas, 255, 255, 255 ) );
				imagecopyresampled( $canvas, $image, 0, 0, 0, 0, $width, $height, imagesx( $image ), imagesy( $image ) );
				ob_start();
				imagejpeg( $canvas, null, 88 );
				$jpeg = (string) ob_get_clean();
			}
		}

		if ( null === $jpeg || '' === $jpeg ) {
			return null;
		}

		$body = $jpeg;
		$path = DesignerFiles::temporary_path( 'merchboard-catalog' );

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the photo.
			throw new DesignerException( DesignerException::FILE_MISSING );
		}

		try {
			return $files->store(
				array(
					'name'     => 'photo.jpg',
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
	 * The job after Prodigi's empty answer (RETRY_HOOK): starts the photos
	 * again unless the administrator started them meanwhile; never throws.
	 *
	 * @param mixed $base_id Base product.
	 * @param mixed $token   The token of the job that got the empty answer.
	 */
	public function retry( mixed $base_id, mixed $token = 0 ): void {
		$id = is_numeric( $base_id ) ? (int) $base_id : 0;

		try {
			$state = $id > 0 ? ( $this->bases->find( $id )->provider_photos ?? array() ) : array();

			if ( self::WAITING === ( $state['state'] ?? '' ) && is_numeric( $token ) && (int) ( $state['job'] ?? 0 ) === (int) $token ) {
				$this->start( $id, true );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The provider photos of a base product could not be asked for again.',
				array(
					'base_id'   => $id,
					'exception' => $e::class,
				)
			);
		}
	}

	/**
	 * Prodigi made no photo of any scene (step 79.4, ADR-140): not final.
	 * What it saved goes, and it is asked again after EMPTY_DELAYS; after
	 * the last the photos fail as `no_photos`. Other providers fail at once.
	 *
	 * @param int         $id    Base product.
	 * @param int         $token The job's token.
	 * @param BaseProduct $base  Base product.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function no_photos( int $id, int $token, BaseProduct $base ): void {
		$tries = (int) ( $base->provider_photos['empty'] ?? 0 );

		if ( ProdigiCatalog::SOURCE !== $base->source || $tries >= count( self::EMPTY_DELAYS ) ) {
			$this->fail( $id, $token, 'no_photos', '' );

			return;
		}

		$delay = self::EMPTY_DELAYS[ $tries ];
		$task  = $this->transaction->run(
			function () use ( $id, $token, $tries, $delay ): ?array {
				$state = $this->bases->locked_provider_photos( $id );

				// Started again meanwhile: that job goes on.
				if ( (int) ( $state['job'] ?? 0 ) !== $token ) {
					return null;
				}

				$task              = is_array( $state['task'] ?? null ) ? $state['task'] : array();
				$state['state']    = self::WAITING;
				$state['empty']    = $tries + 1;
				$state['retry_at'] = time() + $delay;
				$state['task']     = array();
				$state['pending']  = array();
				$state['touched']  = time();
				$this->bases->set_provider_photos( $id, $state );

				return $task;
			}
		);

		if ( null === $task ) {
			return;
		}

		if ( array() !== $task ) {
			$this->clean( $base->source, $task );
		}

		$this->logger->info(
			'The provider made no photo of a base product yet; it is asked again later.',
			array(
				'base_id' => $id,
				'try'     => $tries + 1,
				'delay'   => $delay,
			)
		);

		if ( ! $this->queue->enqueue( self::RETRY_HOOK, array( $id, $token ), $delay ) ) {
			$this->fail( $id, $token, 'no_photos', '' );
		}
	}

	/**
	 * Asks again after a call that may well work later (a timeout or 5xx,
	 * step 79.4): each time later, at most ERROR_TRIES times in a row; never
	 * throws.
	 *
	 * @param int              $id    Base product.
	 * @param int              $token The job's token.
	 * @param ProdigiException $e     The failure.
	 */
	private function retry_later( int $id, int $token, ProdigiException $e ): void {
		try {
			$errors = $this->transaction->run(
				function () use ( $id, $token ): int {
					$state = $this->bases->locked_provider_photos( $id );

					if ( (int) ( $state['job'] ?? 0 ) !== $token ) {
						return 0;
					}

					$state['errors']  = (int) ( $state['errors'] ?? 0 ) + 1;
					$state['touched'] = time();
					$this->bases->set_provider_photos( $id, $state );

					return $state['errors'];
				}
			);
		} catch ( Throwable ) {
			$errors = self::ERROR_TRIES + 1;
		}

		if ( $errors < 1 ) {
			return;
		}

		if ( $errors > self::ERROR_TRIES ) {
			$this->fail( $id, $token, $e->reason(), $e->call . ( '' === $e->detail ? '' : ': ' . $e->detail ) );

			return;
		}

		$this->logger->info(
			'The provider did not answer a call for the photos of a base product; it is asked again.',
			array(
				'base_id' => $id,
				'call'    => $e->call,
				'detail'  => $e->detail,
				'try'     => $errors,
			)
		);
		$this->schedule( $id, $token, max( $e->retry_after, self::POLL_DELAY * ( 3 ** $errors ) ) );
	}

	/**
	 * Logs that a job spent its poll budget (step 79.4, ADR-140).
	 *
	 * @param int    $id     Base product.
	 * @param string $kind   `polls` or `downloads`.
	 * @param int    $budget The steps it had.
	 */
	private function spent( int $id, string $kind, int $budget ): void {
		$this->logger->warning(
			'The provider photos of a base product used their whole poll budget.',
			array(
				'base_id' => $id,
				'kind'    => $kind,
				'budget'  => $budget,
			)
		);
	}

	/**
	 * The steps a job may take: MAX_POLLS, and more for each SKU Prodigi's
	 * photos switched from.
	 *
	 * @param array<string, mixed> $state The job's state.
	 */
	public static function budget( array $state ): int {
		$task = is_array( $state['task'] ?? null ) ? $state['task'] : array();

		return self::MAX_POLLS + self::SWITCH_STEPS * count( is_array( $task['switched'] ?? null ) ? $task['switched'] : array() );
	}

	/**
	 * Marks the job failed with its cause; the photos before stay shown.
	 *
	 * @param int    $id     Base product.
	 * @param int    $token  The job's token (a job started again meanwhile is left alone).
	 * @param string $reason Reason code.
	 * @param string $detail What the provider said (no key).
	 */
	private function fail( int $id, int $token, string $reason, string $detail ): void {
		$this->logger->warning(
			'The provider photos of a base product could not be made; the drawn pictures stay.',
			array(
				'base_id' => $id,
				'reason'  => $reason,
				'detail'  => mb_substr( $detail, 0, 300 ),
			)
		);

		try {
			// What the work left at the provider goes after a failure too.
			$task = $this->transaction->run(
				function () use ( $id, $token, $reason, $detail ): array {
					$state = $this->bases->locked_provider_photos( $id );

					// Started again meanwhile: that job and its task go on.
					if ( (int) ( $state['job'] ?? 0 ) !== $token ) {
						return array();
					}

					$task             = is_array( $state['task'] ?? null ) ? $state['task'] : array();
					$state['state']   = self::FAILED;
					$state['error']   = $reason;
					$state['detail']  = mb_substr( $detail, 0, 200 );
					$state['trace']   = self::traced( $task, 'Stopped: ' . $reason . ( '' === $detail ? '' : ' (' . $detail . ')' ) )['trace'];
					$state['task']    = array();
					$state['pending'] = array();
					$this->bases->set_provider_photos( $id, $state );

					return $task;
				}
			);
			$base = array() === $task ? null : $this->bases->find( $id );

			// What the work left at the provider goes after a failure too.
			if ( null !== $base ) {
				$this->clean( $base->source, $task );
			}
		} catch ( Throwable ) {
			// Logged above; the job ends.
			return;
		}
	}

	/**
	 * Stores the job's state as it is now.
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $state State.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function save( int $id, array $state ): void {
		$this->transaction->run(
			function () use ( $id, $state ): void {
				$now = $this->bases->locked_provider_photos( $id );

				// Started again meanwhile: that job goes on.
				if ( (int) ( $now['job'] ?? 0 ) === (int) ( $state['job'] ?? 0 ) ) {
					$state['touched'] = time();
					$this->bases->set_provider_photos( $id, $state );
				}
			}
		);
	}

	/**
	 * Deletes photos that are no longer used, with their files.
	 *
	 * @param array<mixed> $ids Asset ids.
	 */
	private function forget( array $ids ): void {
		foreach ( $ids as $id ) {
			try {
				$asset = is_int( $id ) ? $this->assets->find( $id ) : null;

				if ( null !== $asset && DesignerAssetRepository::LAYER === $asset['kind'] ) {
					$this->assets->delete( $asset['id'] );
					$this->files->delete( $asset['file'] );
				}
			} catch ( DatabaseException ) {
				continue;
			}
		}
	}

	/**
	 * Queues the next step.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @param int $delay Seconds.
	 */
	private function schedule( int $id, int $token, int $delay ): void {
		if ( ! $this->queue->enqueue( self::HOOK, array( $id, $token ), $delay ) ) {
			$this->logger->warning( 'The provider photos of a base product could not be queued.', array( 'base_id' => $id ) );
		}
	}

	/**
	 * Whether the provider of a source can be asked now.
	 *
	 * @param string $source The base product's source.
	 */
	public function available( string $source ): bool {
		return match ( $source ) {
			PrintfulCatalog::SOURCE => null !== $this->printful && $this->printful->available(),
			GelatoCatalog::SOURCE => null !== $this->gelato && $this->gelato->available(),
			ProdigiCatalog::SOURCE => null !== $this->prodigi && $this->prodigi->available(),
			PrintifyCatalog::SOURCE => null !== $this->printify && $this->printify->available() && null !== $this->account && '' !== $this->account->shop(),
			default => false,
		};
	}

	/**
	 * The size of one of Printful's variants of a base product; '' when it is
	 * not one of them.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param string               $variant  The variant.
	 */
	private static function size_of( array $provider, string $variant ): string {
		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $sizes ) {
			foreach ( is_array( $sizes ) ? $sizes : array() as $size => $id ) {
				if ( is_scalar( $id ) && (string) $id === $variant ) {
					return (string) $size;
				}
			}
		}

		return '';
	}

	/**
	 * The start colour's first variant at the provider.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param string               $color    Colour key.
	 */
	private static function first_variant( array $provider, string $color ): string {
		$sizes = $provider['variants'][ $color ] ?? null;
		$first = is_array( $sizes ) ? reset( $sizes ) : null;

		return is_scalar( $first ) ? (string) $first : '';
	}

	/**
	 * The size in px of a side's print area at an SKU: a format side's
	 * format of the size the SKU is (ADR-115), else the side's own.
	 *
	 * @param BaseView             $view     The side.
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param string               $sku      The SKU.
	 * @return array{0: int, 1: int}
	 */
	private static function sku_pixels( BaseView $view, array $provider, string $sku ): array {
		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $sizes ) {
			foreach ( is_array( $sizes ) ? $sizes : array() as $size => $known ) {
				$format = $view->formats[ (string) $size ] ?? null;

				if ( $sku === $known && null !== $format ) {
					return array( (int) round( $format['width_mm'] * $view->dpi / 25.4 ), (int) round( $format['height_mm'] * $view->dpi / 25.4 ) );
				}
			}
		}

		return $view->print_pixels();
	}

	/**
	 * A format side's largest size (ADR-115).
	 *
	 * @param array<mixed> $formats Its formats by size.
	 */
	private static function largest( array $formats ): string {
		$largest = '';
		$area    = -1.0;

		foreach ( $formats as $size => $format ) {
			$here = is_array( $format ) ? (float) ( $format['width_mm'] ?? 0 ) * (float) ( $format['height_mm'] ?? 0 ) : 0.0;

			if ( $here > $area ) {
				$largest = (string) $size;
				$area    = $here;
			}
		}

		return $largest;
	}

	/**
	 * A provider's API, or a refusal when it is not set up.
	 *
	 * @template T of object
	 * @param T|null $api The API.
	 * @return T
	 * @throws DesignerException When it is not set up.
	 */
	private function api( ?object $api ): object {
		if ( null === $api ) {
			throw new DesignerException( DesignerException::BASE_UNKNOWN );
		}

		return $api;
	}
}
