<?php
/**
 * The shapes of a base product's phone models, measured at Printify (phase 84).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 84 (ADR-146): the job `merchboard_designer_printify_shapes` (a lock
 * per base product, a token per job) measures the shape of each model of a
 * model side without any AI. It makes temporary products of at most
 * PrintifyModels::BATCH variants (one per model, the first colour that has
 * it) with ShapeMeasure's pattern in each model's print size, one after
 * another; looks at each once Printify lists its photos; reads each model's
 * straight-on photo (`front`), PER_RUN per round, with ShapeMeasure; stores
 * a sound shape as `measured` and not approved (ModelShapes::put) and a
 * note for the others; and deletes the product and archives its uploads
 * before the next, also when it fails. Never published; the photos are not
 * kept.
 *
 * Started when an import is ready and when the variants change, for the
 * models without a shape (not those Printify had no straight-on photo of
 * before), and by the administrator ("Measure shapes again"), for chosen
 * models or all, replacing any shape but the administrator's own. The state
 * is an option per base product. Never throws.
 */
final class PrintifyShapes {

	public const HOOK = 'merchboard_designer_printify_shapes';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	/**
	 * The photos read per round.
	 */
	public const PER_RUN = 6;

	/**
	 * The camera of a straight-on photo.
	 */
	public const FRONT = 'front';

	/** Older models' photo with the back straight on at the left and the edge at the right. */
	public const FRONT_AND_SIDE = 'front-and-side';

	private const OPTION = 'merchboard_printify_shapes_';

	private const LOCK = 'merchboard_printify_shapes_';

	private const POLL_DELAY = 15;

	private const MAX_POLLS = 20;

	/** Seconds without a step after which a running job counts as lost. */
	private const STALE = 3600;

	/**
	 * Constructor.
	 *
	 * @param wpdb                  $wpdb    Database (the lock).
	 * @param BaseProductRepository $bases   Base products.
	 * @param JobQueue              $queue   Background jobs.
	 * @param Logger                $logger  Logger.
	 * @param PrintifyApi|null      $api     Printify.
	 * @param PrintifyAccount|null  $account Printify's account (the shop).
	 * @param PrintifyCatalog|null  $catalog Printify's catalog (deletes the temporary product).
	 */
	public function __construct(
		private wpdb $wpdb,
		private BaseProductRepository $bases,
		private JobQueue $queue,
		private Logger $logger,
		private ?PrintifyApi $api = null,
		private ?PrintifyAccount $account = null,
		private ?PrintifyCatalog $catalog = null
	) {
	}

	/**
	 * Measures the models without a shape after an import or a change of
	 * the variants; never throws.
	 *
	 * @param mixed $base_id Base product.
	 */
	public function changed( mixed $base_id ): void {
		$id = is_numeric( $base_id ) ? (int) $base_id : 0;

		try {
			$state = self::state( $id );

			// A job that has not moved for an hour is lost (e.g. its action was never queued) and starts again.
			if ( $id > 0 && ( self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['touched'] ?? 0 ) < time() - self::STALE ) ) {
				$this->start( $id, null, false );
			}
		} catch ( Throwable $e ) {
			$this->logger->warning(
				'The shapes of a base product\'s models could not be measured.',
				array(
					'base_id'   => $id,
					'exception' => $e::class,
				)
			);
		}
	}

	/**
	 * Starts a new job (the one before ends at its next step).
	 *
	 * @phpstan-param list<string>|null $sizes
	 *
	 * @param int           $id     Base product.
	 * @param string[]|null $sizes  The models to measure; null for those without a shape (and, with $forced, every model).
	 * @param bool          $forced Whether the administrator asked: any shape but a manual one is replaced.
	 * @return int The models to measure (0: nothing started).
	 * @throws DatabaseException When it cannot be read.
	 */
	public function start( int $id, ?array $sizes, bool $forced ): int {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base || null === $provider || PrintifyCatalog::SOURCE !== $provider['source'] || BaseProduct::RETIRED === $base->status ) {
			return 0;
		}

		if ( null === $this->api || ! $this->api->available() || null === $this->account || '' === $this->account->shop() ) {
			return 0;
		}

		$entries = self::entries( $base, $provider, $sizes, $forced );

		if ( array() === $entries ) {
			return 0;
		}

		$before = self::state( $id );

		$this->clean( is_array( $before['task'] ?? null ) ? $before['task'] : array() );

		$token = random_int( 1, PHP_INT_MAX );

		self::save(
			$id,
			array(
				'state'    => self::RUNNING,
				'job'      => $token,
				'forced'   => $forced,
				'entries'  => $entries,
				'at'       => 0,
				'task'     => array(),
				'looked'   => false,
				'fronts'   => array(),
				'attempts' => 0,
				'measured' => 0,
				'unsure'   => 0,
				'error'    => '',
				'touched'  => time(),
			)
		);
		$this->schedule( $id, $token, 0 );

		return count( $entries );
	}

	/**
	 * The models to measure: one variant each (the first colour that has
	 * it) with the model's print size in pixels.
	 *
	 * @phpstan-param list<string>|null $sizes
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Provider data.
	 * @param string[]|null        $sizes    The models asked for; null for the automatic choice.
	 * @param bool                 $forced   Whether the administrator asked.
	 * @return list<array{variant: string, size: string, width: int, height: int}>
	 */
	public static function entries( BaseProduct $base, array $provider, ?array $sizes, bool $forced ): array {
		$shapes   = ModelShapes::all( $provider );
		$notes    = ModelShapes::notes( $provider );
		$variants = is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array();
		$entries  = array();

		foreach ( ModelFrames::sides( $base, (string) $provider['source'] ) as $view ) {
			foreach ( $view->formats as $size => $format ) {
				$size  = (string) $size;
				$shape = $shapes[ $size ] ?? null;
				$want  = null === $sizes
					? ( $forced ? ModelShapes::replaceable( $shape, true ) : null === $shape && ModelShapes::NO_FRONT !== ( $notes[ $size ] ?? '' ) )
					: in_array( $size, $sizes, true ) && ModelShapes::replaceable( $shape, true );

				if ( ! $want || isset( $entries[ $size ] ) ) {
					continue;
				}

				foreach ( array_column( $base->colors, 'key' ) as $color ) {
					$variant = $variants[ $color ][ $size ] ?? null;

					if ( is_scalar( $variant ) && '' !== (string) $variant ) {
						$entries[ $size ] = array(
							'variant' => (string) $variant,
							'size'    => $size,
							'width'   => max( 1, (int) round( $format['width_mm'] * 300 / 25.4 ) ),
							'height'  => max( 1, (int) round( $format['height_mm'] * 300 / 25.4 ) ),
						);
						break;
					}
				}
			}
		}

		return array_values( $entries );
	}

	/**
	 * The job: one step, under a lock per base product; never throws.
	 *
	 * @param mixed $base_id Base product.
	 * @param mixed $token   The job's token.
	 */
	public function run( mixed $base_id, mixed $token = 0 ): void {
		$id    = is_numeric( $base_id ) ? (int) $base_id : 0;
		$token = is_numeric( $token ) ? (int) $token : 0;
		$state = $id > 0 ? self::state( $id ) : array();

		if ( self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['job'] ?? 0 ) !== $token ) {
			return;
		}

		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		if ( null !== $acquired && ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) ) {
			$this->schedule( $id, $token, self::POLL_DELAY );

			return;
		}

		try {
			$this->step( $id, $token );
		} catch ( PrintifyException $e ) {
			if ( PrintifyException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $id, $token, max( self::POLL_DELAY, $e->retry_after ) );
			} else {
				$this->fail( $id, $token, $e->reason() );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The measurement of a base product\'s models failed.',
				array(
					'base_id'   => $id,
					'exception' => $e::class,
				)
			);
			$this->fail( $id, $token, 'error' );
		} finally {
			if ( null !== $acquired ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
			}
		}
	}

	/**
	 * How far the measurement got: the state, models read, of how many,
	 * how many were unsure and why it failed; null before any job.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{state: string, done: int, total: int, unsure: int, error: string, why: array<string, array<string, int|float>>}|null
	 */
	public static function summary( BaseProduct $base ): ?array {
		$state = null === $base->id ? array() : self::state( $base->id );

		if ( array() === $state ) {
			return null;
		}

		return array(
			'state'  => is_string( $state['state'] ?? null ) ? $state['state'] : '',
			'done'   => (int) ( $state['measured'] ?? 0 ) + (int) ( $state['unsure'] ?? 0 ),
			'total'  => is_array( $state['entries'] ?? null ) ? count( $state['entries'] ) : 0,
			'unsure' => (int) ( $state['unsure'] ?? 0 ),
			'error'  => is_string( $state['error'] ?? null ) ? $state['error'] : '',
			'why'    => array_filter( is_array( $state['why'] ?? null ) ? $state['why'] : array(), 'is_array' ),
		);
	}

	/**
	 * Deletes every base product's state (on uninstall).
	 *
	 * @param wpdb $wpdb WordPress database object.
	 */
	public static function remove_all( wpdb $wpdb ): void {
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( self::OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One option per base product; read once on uninstall.

		foreach ( $names as $name ) {
			delete_option( (string) $name );
		}
	}

	/**
	 * One step: a temporary product of the next batch, a look at its photos,
	 * or a few measurements.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @throws PrintifyException When Printify refuses or fails.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	private function step( int $id, int $token ): void {
		$state    = self::state( $id );
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base || null === $provider ) {
			// Deleted: what is left at Printify goes.
			$this->clean( is_array( $state['task'] ?? null ) ? $state['task'] : array() );
			delete_option( self::OPTION . $id );

			return;
		}

		$entries = self::parse( $state['entries'] ?? null );
		$at      = (int) ( $state['at'] ?? 0 );
		$task    = is_array( $state['task'] ?? null ) ? $state['task'] : array();
		$batch   = array_slice( $entries, $at, PrintifyModels::BATCH );

		if ( array() === $task ) {
			if ( array() === $batch ) {
				$this->finish( $id, $token, $state );

				return;
			}

			$state['task']     = $this->create( $provider, $batch, self::position( $base, $provider ) );
			$state['looked']   = false;
			$state['fronts']   = array();
			$state['attempts'] = 0;
			$this->touch( $id, $state, $token, self::POLL_DELAY );

			return;
		}

		if ( true !== ( $state['looked'] ?? false ) ) {
			[ $shop, $product ] = explode( ':', (string) ( $task['key'] ?? '' ), 2 ) + array( '', '' );
			$keys               = array_column( $batch, 'size', 'variant' );
			$models             = PrintifyCatalog::model_photos( $this->api()->product( $shop, $product ), $keys );
			// Printify lists the models' photos as they are made: a model is only without a front once all are there.
			$waiting = count( array_intersect_key( $models, array_flip( array_values( $keys ) ) ) ) < count( $batch );

			if ( $waiting ) {
				$state['attempts'] = (int) ( $state['attempts'] ?? 0 ) + 1;

				if ( $state['attempts'] > self::MAX_POLLS && array() === $models ) {
					$this->fail( $id, $token, 'no_photos' );

					return;
				}

				if ( $state['attempts'] <= self::MAX_POLLS ) {
					$this->touch( $id, $state, $token, self::POLL_DELAY );

					return;
				}
			}

			$fronts  = array();
			$missing = array();

			foreach ( $batch as $entry ) {
				// Older models have no "front" photo, only "front-and-side" with the back straight on at the left.
				$url = $models[ $entry['size'] ]['cameras'][ self::FRONT ] ?? $models[ $entry['size'] ]['cameras'][ self::FRONT_AND_SIDE ] ?? null;

				if ( null === $url ) {
					$missing[ $entry['size'] ] = ModelShapes::NO_FRONT;
				} else {
					$fronts[ $entry['size'] ] = $url;
				}
			}

			if ( array() !== $missing ) {
				ModelShapes::put( $this->bases, $id, $base->sizes, array(), true, $missing );
			}

			$state['fronts'] = $fronts;
			$state['looked'] = true;
			$this->touch( $id, $state, $token, 0 );

			return;
		}

		$fronts = is_array( $state['fronts'] ?? null ) ? $state['fronts'] : array();
		$sizes  = array_column( $batch, null, 'size' );
		$shapes = array();
		$notes  = array();

		foreach ( array_slice( $fronts, 0, self::PER_RUN, true ) as $size => $url ) {
			unset( $fronts[ $size ] );

			if ( ! isset( $sizes[ (string) $size ] ) ) {
				continue;
			}

			$entry = $sizes[ (string) $size ];
			$photo = @imagecreatefromstring( $this->api()->image( (string) $url ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A downloaded photo; failure is checked.
			$side  = str_contains( (string) $url, 'camera_label=' . self::FRONT_AND_SIDE );
			$photo = false !== $photo && $side ? ShapeMeasure::widest( $photo ) : $photo;
			$read  = false === $photo ? null : ShapeMeasure::read( $photo, $entry['width'] / $entry['height'], $side ? ShapeMeasure::MAX_SKEW_SIDE : ShapeMeasure::MAX_SKEW );

			if ( null !== $read && null !== $read['shape'] ) {
				$shapes[ (string) $size ] = array(
					'outline'  => $read['shape']['outline'],
					'holes'    => $read['shape']['holes'],
					'safe'     => ModelShapes::SAFE_MM,
					'source'   => ModelShapes::MEASURED,
					'approved' => false,
					'at'       => time(),
				);
			} else {
				$notes[ (string) $size ] = ModelShapes::UNSURE;
				// Why, for the administrator: the checks of the last run.
				$state['why'][ (string) $size ] = null === $read ? array() : $read['checks'];
			}
		}

		ModelShapes::put( $this->bases, $id, $base->sizes, $shapes, (bool) ( $state['forced'] ?? false ), $notes );

		$state['measured'] = (int) ( $state['measured'] ?? 0 ) + count( $shapes );
		$state['unsure']   = (int) ( $state['unsure'] ?? 0 ) + count( $notes );
		$state['fronts']   = $fronts;

		// The batch is done: its product goes before the next one is made.
		if ( array() === $fronts ) {
			$this->clean( $task );
			$state['task'] = array();
			$state['at']   = $at + PrintifyModels::BATCH;
		}

		$this->touch( $id, $state, $token, 0 );
	}

	/**
	 * The placement of the base product's first model side at Printify
	 * (e.g. `front`); '' for none.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Provider data.
	 */
	private static function position( BaseProduct $base, array $provider ): string {
		$side  = array_key_first( ModelFrames::sides( $base, PrintifyCatalog::SOURCE ) );
		$place = null === $side ? null : ( $provider['placements'][ $side ] ?? null );

		return is_string( $place ) ? $place : '';
	}

	/**
	 * A temporary product of the batch's variants with the measuring pattern
	 * in each model's print size, on the model side's placement.
	 *
	 * @param array<string, mixed>                                                $provider Provider data.
	 * @param list<array{variant: string, size: string, width: int, height: int}> $batch    Entries.
	 * @param string                                                              $position The placement.
	 * @return array{key: string, uploads: list<string>}
	 * @throws PrintifyException When Printify refuses or fails.
	 */
	private function create( array $provider, array $batch, string $position ): array {
		$api  = $this->api();
		$shop = null === $this->account ? '' : $this->account->shop();

		if ( '' === $shop || '' === $position || 1 !== preg_match( '/^(\d{1,9})-(\d{1,9})$/D', (string) ( $provider['ref'] ?? '' ), $ref ) ) {
			throw new PrintifyException( PrintifyException::INVALID );
		}

		$uploads = array();
		$areas   = array();

		try {
			foreach ( $batch as $entry ) {
				$pixels = $entry['width'] . 'x' . $entry['height'];

				if ( ! isset( $areas[ $pixels ] ) ) {
					$png = ShapeMeasure::pattern( $entry['width'], $entry['height'] );

					if ( null === $png ) {
						throw new PrintifyException( PrintifyException::INVALID );
					}

					$uploads[]        = $api->upload( 'merch-measure-' . $pixels . '.png', $png );
					$areas[ $pixels ] = array(
						'variant_ids'  => array(),
						'placeholders' => array(
							array(
								'position' => $position,
								'images'   => array(
									array(
										'id'    => (string) end( $uploads ),
										'x'     => 0.5,
										'y'     => 0.5,
										'scale' => 1,
										'angle' => 0,
									),
								),
							),
						),
					);
				}

				$areas[ $pixels ]['variant_ids'][] = (int) $entry['variant'];
			}

			$product = $api->create_product(
				$shop,
				array(
					'title'             => 'Merch Dashboard shapes (temporary)',
					'description'       => 'Made to measure the shape of each model of a blank product and deleted soon after. Never published.',
					'blueprint_id'      => (int) $ref[1],
					'print_provider_id' => (int) $ref[2],
					'variants'          => array_map(
						static fn( array $entry ): array => array(
							'id'         => (int) $entry['variant'],
							'price'      => 10000,
							'is_enabled' => true,
						),
						$batch
					),
					'print_areas'       => array_values( $areas ),
				)
			);
		} catch ( PrintifyException $e ) {
			$this->clean( array( 'uploads' => $uploads ) );

			throw $e;
		}

		return array(
			'key'     => $shop . ':' . ( is_scalar( $product['id'] ?? null ) ? (string) $product['id'] : '' ),
			'uploads' => $uploads,
		);
	}

	/**
	 * Ends a job.
	 *
	 * @param int                  $id    Base product.
	 * @param int                  $token The job's token.
	 * @param array<string, mixed> $state State.
	 */
	private function finish( int $id, int $token, array $state ): void {
		if ( (int) ( self::state( $id )['job'] ?? 0 ) !== $token ) {
			return;
		}

		$state['state']   = self::READY;
		$state['task']    = array();
		$state['fronts']  = array();
		$state['touched'] = time();
		self::save( $id, $state );
	}

	/**
	 * Ends a job that failed: what it left at Printify goes; the shapes it
	 * stored stay.
	 *
	 * @param int    $id     Base product.
	 * @param int    $token  The job's token.
	 * @param string $reason Why.
	 */
	private function fail( int $id, int $token, string $reason ): void {
		$state = self::state( $id );

		if ( (int) ( $state['job'] ?? 0 ) !== $token ) {
			return;
		}

		$this->clean( is_array( $state['task'] ?? null ) ? $state['task'] : array() );

		$state['state']   = self::FAILED;
		$state['error']   = mb_substr( $reason, 0, 60 );
		$state['task']    = array();
		$state['touched'] = time();
		self::save( $id, $state );

		$this->logger->warning(
			'Printify could not measure the shapes of a base product\'s models.',
			array(
				'base_id' => $id,
				'reason'  => $reason,
			)
		);
	}

	/**
	 * Stores the state and queues the next step, unless another job started
	 * meanwhile.
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $state State.
	 * @param int                  $token The job's token.
	 * @param int                  $delay Seconds.
	 */
	private function touch( int $id, array $state, int $token, int $delay ): void {
		if ( (int) ( self::state( $id )['job'] ?? 0 ) !== $token ) {
			// Started again meanwhile: what this step made at Printify goes.
			$this->clean( is_array( $state['task'] ?? null ) ? $state['task'] : array() );

			return;
		}

		$state['touched'] = time();
		self::save( $id, $state );
		$this->schedule( $id, $token, $delay );
	}

	/**
	 * Deletes a temporary product and archives its uploads; failures are
	 * only logged.
	 *
	 * @param array<string, mixed> $task The product's key and uploads.
	 */
	private function clean( array $task ): void {
		$key = is_string( $task['key'] ?? null ) ? $task['key'] : '';

		if ( '' !== $key && null !== $this->catalog ) {
			$this->catalog->forget( array( 'renders' => array( 'shapes' => array( 'key' => $key ) ) ) );
		}

		foreach ( is_array( $task['uploads'] ?? null ) ? $task['uploads'] : array() as $upload ) {
			try {
				$this->api()->archive_upload( (string) $upload );
			} catch ( PrintifyException ) {
				$this->logger->warning( 'A measuring pattern could not be archived at Printify.', array( 'upload' => (string) $upload ) );
			}
		}
	}

	/**
	 * Printify.
	 *
	 * @throws PrintifyException When it is not set up.
	 */
	private function api(): PrintifyApi {
		if ( null === $this->api ) {
			throw new PrintifyException( PrintifyException::NOT_CONFIGURED );
		}

		return $this->api;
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
			$this->logger->warning( 'The measurement of a base product\'s models could not be queued.', array( 'base_id' => $id ) );
		}
	}

	/**
	 * The entries as stored.
	 *
	 * @param mixed $value Stored list.
	 * @return list<array{variant: string, size: string, width: int, height: int}>
	 */
	private static function parse( mixed $value ): array {
		$entries = array();

		foreach ( is_array( $value ) ? $value : array() as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['variant'] ?? null ) && is_string( $entry['size'] ?? null ) && is_int( $entry['width'] ?? null ) && is_int( $entry['height'] ?? null ) && $entry['width'] > 0 && $entry['height'] > 0 ) {
				$entries[] = array(
					'variant' => $entry['variant'],
					'size'    => $entry['size'],
					'width'   => $entry['width'],
					'height'  => $entry['height'],
				);
			}
		}

		return $entries;
	}

	/**
	 * A base product's state.
	 *
	 * @param int $id Base product.
	 * @return array<string, mixed>
	 */
	private static function state( int $id ): array {
		$state = get_option( self::OPTION . $id, array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Stores a base product's state.
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $state State.
	 */
	private static function save( int $id, array $state ): void {
		update_option( self::OPTION . $id, $state, false );
	}
}
