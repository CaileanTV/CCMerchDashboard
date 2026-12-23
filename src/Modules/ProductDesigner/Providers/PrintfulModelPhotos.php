<?php
/**
 * The catalog's photos per phone model of a Printful base product (phase 89).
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
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 89 (ADR-153): a Printful base product with a model side (a phone
 * case, ADR-150) has a photo of each model in the catalog ("See a model"),
 * like Printify's photos per model (ADR-144). The job
 * `merchboard_designer_printful_models` (a lock per base product, a token
 * per job) asks Printful's mockup generator for one model at a time: the
 * model's variant of each colour, the blank file in the model's print size
 * and the base product's first photo (its main image) as the model's own
 * style. It keeps each colour's photo as an asset and goes on with the next
 * model; a model Printful refuses is passed over. The photos of the job
 * before stay shown until it is done. Started when an import is ready, when
 * the main photo or the variants change and with the administrator's
 * "Fetch the photos from the provider". The state is an option per base
 * product. Never throws.
 */
final class PrintfulModelPhotos {

	public const HOOK = 'merchboard_designer_printful_models';

	/**
	 * Fired with a base product's id when its main photo changes.
	 */
	public const CHANGED = 'merchboard_designer_printful_models_changed';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	private const OPTION = 'merchboard_printful_models_';

	private const LOCK = 'merchboard_printful_models_';

	private const POLL_DELAY = 15;

	private const MAX_POLLS = 20;

	/**
	 * Constructor.
	 *
	 * @param wpdb                    $wpdb   Database (the lock).
	 * @param BaseProductRepository   $bases  Base products.
	 * @param DesignerAssetRepository $assets Asset records.
	 * @param DesignerFiles           $files  Private files.
	 * @param JobQueue                $queue  Background jobs.
	 * @param Logger                  $logger Logger.
	 * @param PrintfulApi|null        $api    Printful.
	 */
	public function __construct(
		private wpdb $wpdb,
		private BaseProductRepository $bases,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private JobQueue $queue,
		private Logger $logger,
		private ?PrintfulApi $api = null
	) {
	}

	/**
	 * Whether a base product's catalog shows a photo per model: Printful's,
	 * with a model side.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function enabled( BaseProduct $base, ?array $provider ): bool {
		return null !== $provider && PrintfulCatalog::SOURCE === ( $provider['source'] ?? '' ) && PrintfulCatalog::SOURCE === $base->source && array() !== ModelFrames::sides( $base, $base->source );
	}

	/**
	 * Starts the photos of a base product again, or removes them when it has
	 * none per model any more; never throws.
	 *
	 * @param mixed $base_id Base product.
	 */
	public function changed( mixed $base_id ): void {
		$id = is_numeric( $base_id ) ? (int) $base_id : 0;

		try {
			if ( $id > 0 ) {
				$this->start( $id );
			}
		} catch ( Throwable $e ) {
			$this->logger->warning(
				'The Printful photos per model of a base product could not be started.',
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
	 * @param int $id Base product.
	 * @return bool Whether a job is at work now.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function start( int $id ): bool {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );
		$before   = self::state( $id );

		if ( null === $base || ! self::enabled( $base, $provider ) || BaseProduct::RETIRED === $base->status ) {
			// No model side (any more): what was made goes.
			if ( array() !== $before ) {
				$this->forget( array_merge( self::ids( $before['photos'] ?? null ), self::ids( $before['previous'] ?? null ) ) );
				delete_option( self::OPTION . $id );
			}

			return false;
		}

		if ( null === $this->api || ! $this->api->available() ) {
			return false;
		}

		$queue = self::queue( $base, (array) $provider );

		if ( array() === $queue ) {
			return false;
		}

		// Shown until the new ones are done; an older photo of a model with a newer one is never shown again.
		$older    = self::ids( $before['previous'] ?? null );
		$previous = self::ids( $before['photos'] ?? null ) + $older;
		$this->forget( array_diff( $older, $previous ) );

		$token = random_int( 1, PHP_INT_MAX );

		self::save(
			$id,
			array(
				'state'    => self::RUNNING,
				'job'      => $token,
				'queue'    => $queue,
				'at'       => 0,
				'task'     => array(),
				'attempts' => 0,
				'photos'   => array(),
				'previous' => $previous,
				'error'    => '',
				'touched'  => time(),
			)
		);
		$this->schedule( $id, $token, 0 );

		return true;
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
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $id, $token, max( self::POLL_DELAY, $e->retry_after ) );
			} else {
				$this->fail( $id, $token, $e->reason() );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The Printful photos per model of a base product failed.',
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
	 * How far the photos got: the state, models with a photo and models;
	 * null before any job.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{state: string, done: int, total: int}|null
	 */
	public static function summary( BaseProduct $base ): ?array {
		$state = null === $base->id ? array() : self::state( $base->id );

		if ( array() === $state ) {
			return null;
		}

		$photos = self::ids( $state['photos'] ?? null );
		$photos = self::RUNNING === ( $state['state'] ?? '' ) ? $photos : $photos + self::ids( $state['previous'] ?? null );
		$models = array();

		foreach ( array_keys( $photos ) as $model ) {
			$models[ PrintifyModels::split( (string) $model )[1] ] = true;
		}

		return array(
			'state' => is_string( $state['state'] ?? null ) ? $state['state'] : '',
			'done'  => count( $models ),
			'total' => count( array_unique( array_column( self::parse( $state['queue'] ?? null ), 'size' ) ) ),
		);
	}

	/**
	 * Every asset of the photos (they go with the base product).
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<int>
	 */
	public static function assets( BaseProduct $base ): array {
		$state = null === $base->id ? array() : self::state( $base->id );

		return array_values( array_unique( array_merge( array_values( self::ids( $state['photos'] ?? null ) ), array_values( self::ids( $state['previous'] ?? null ) ) ) ) );
	}

	/**
	 * The photos creators see, per colour the base product has, each model
	 * in the base product's order; null without any.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, list<array{key: string, label: string, id: int}>>|null
	 */
	public static function shown( BaseProduct $base ): ?array {
		$state = null === $base->id ? array() : self::state( $base->id );

		return array() === $state ? null : PrintifyModels::shown( $base, self::ids( $state['photos'] ?? null ) + self::ids( $state['previous'] ?? null ) );
	}

	/**
	 * Deletes every base product's state (on uninstall; the files go with the uploads folder).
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
	 * Forgets the state of a deleted base product (its assets go with it).
	 *
	 * @param int $id Base product.
	 */
	public static function remove( int $id ): void {
		delete_option( self::OPTION . $id );
	}

	/**
	 * The models to photograph, in the base product's order: each size a
	 * model side has, with the variant of each colour; colours whose sides
	 * differ get a task of their own.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @return list<array{size: string, colors: array<string, string>}>
	 */
	public static function queue( BaseProduct $base, array $provider ): array {
		$variants = is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array();
		$models   = ModelFrames::sides( $base, $base->source );
		$queue    = array();

		foreach ( $base->sizes as $size ) {
			$is_model = false;

			foreach ( $models as $view ) {
				$is_model = $is_model || isset( $view->formats[ $size ] );
			}

			if ( ! $is_model ) {
				continue;
			}

			$groups = array();

			foreach ( array_column( $base->colors, 'key' ) as $color ) {
				$variant = $variants[ $color ][ $size ] ?? null;
				$sides   = implode( ',', array_map( static fn( BaseView $view ): string => $view->key, self::sides( $base, $provider, (string) $color, $size ) ) );

				if ( is_scalar( $variant ) && '' !== (string) $variant && '' !== $sides ) {
					$groups[ $sides ][ (string) $color ] = (string) $variant;
				}
			}

			foreach ( $groups as $colors ) {
				$queue[] = array(
					'size'   => $size,
					'colors' => $colors,
				);
			}
		}

		return $queue;
	}

	/**
	 * The sides of a colour's model with a placement at Printful.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param string               $color    Colour key.
	 * @param string               $size     The model (a size).
	 * @return list<BaseView>
	 */
	private static function sides( BaseProduct $base, array $provider, string $color, string $size ): array {
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();

		return array_values(
			array_filter(
				$base->views,
				static fn( BaseView $view ): bool => isset( $placements[ $view->key ] ) && ( array() === $view->colors || in_array( $color, $view->colors, true ) ) && ( array() === $view->sizes || in_array( $size, $view->sizes, true ) )
			)
		);
	}

	/**
	 * One step: the next model's task, a look at it, or its photos.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @throws PrintfulException When Printful is rate limited or not set up.
	 * @throws DatabaseException When it cannot be read or stored.
	 * @throws \MerchBoard\Modules\ProductDesigner\DesignerException When a photo is refused.
	 */
	private function step( int $id, int $token ): void {
		$state    = self::state( $id );
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base ) {
			// Deleted: anything made since goes.
			$this->forget( array_merge( self::ids( $state['photos'] ?? null ), self::ids( $state['previous'] ?? null ) ) );
			delete_option( self::OPTION . $id );

			return;
		}

		if ( ! self::enabled( $base, $provider ) ) {
			$this->fail( $id, $token, 'off' );

			return;
		}

		$queue = self::parse( $state['queue'] ?? null );
		$at    = (int) ( $state['at'] ?? 0 );
		$task  = is_array( $state['task'] ?? null ) ? $state['task'] : array();
		$entry = $queue[ $at ] ?? null;

		if ( null === $entry ) {
			$this->finish( $id, $token, $state );

			return;
		}

		if ( array() === $task ) {
			$state['task']     = $this->create( $base, (array) $provider, $entry );
			$state['attempts'] = 0;

			if ( array() === $state['task'] ) {
				$state['at'] = $at + 1;
			}

			$this->touch( $id, $state, $token, array() === $state['task'] ? 0 : self::POLL_DELAY );

			return;
		}

		$answer = PrintfulMockups::answer_v2( $this->api()->mockup_task( (string) ( $task['key'] ?? '' ) ) );
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'completed' !== $status ) {
			$state['attempts'] = (int) ( $state['attempts'] ?? 0 ) + 1;
			$error             = is_string( $answer['error'] ?? null ) ? $answer['error'] : '';
			$failed            = 'failed' === $status || '' !== $error;

			if ( $failed || $state['attempts'] > self::MAX_POLLS ) {
				// This model goes without a photo; the next one goes on.
				$this->passed_over( $id, $entry['size'], $failed ? ( '' === $error ? 'failed' : $error ) : 'timeout' );
				$state['task'] = array();
				$state['at']   = $at + 1;
				$this->touch( $id, $state, $token, 0 );

				return;
			}

			$this->touch( $id, $state, $token, self::POLL_DELAY );

			return;
		}

		$state['photos'] = $this->download( $base, $entry['size'], PrintfulMockups::model_urls( is_array( $answer['mockups'] ?? null ) ? $answer['mockups'] : array(), $task ), self::ids( $state['photos'] ?? null ) );
		$state['task']   = array();
		$state['at']     = $at + 1;
		$this->touch( $id, $state, $token, 0 );
	}

	/**
	 * A model's task at Printful; none when Printful refuses it (the model is
	 * passed over).
	 *
	 * @param BaseProduct                                        $base     Base product.
	 * @param array<string, mixed>                               $provider Its provider data.
	 * @param array{size: string, colors: array<string, string>} $entry    The model with its colours' variants.
	 * @return array<string, mixed> The task's key with what its photos need (`variants`, `photos`).
	 * @throws PrintfulException When Printful is rate limited or not set up.
	 */
	private function create( BaseProduct $base, array $provider, array $entry ): array {
		$api      = $this->api();
		$variants = array_values( array_map( 'intval', $entry['colors'] ) );
		$sides    = self::sides( $base, $provider, (string) array_key_first( $entry['colors'] ), $entry['size'] );
		$main     = array_slice( array_values( array_map( 'strval', is_array( $provider['photos'] ?? null ) ? $provider['photos'] : array() ) ), 0, 1 );

		$styles = array();

		try {
			$styles = array() === $main ? array() : PrintfulCatalog::styles_for( PrintfulCatalog::style_rows( $api, (int) ( $provider['ref'] ?? 0 ) ), $main, $variants );
		} catch ( PrintfulException $e ) {
			// Without Printful's list of styles the model gets its default photo, never another model's style.
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				throw $e;
			}
		}

		try {
			$key = $api->create_mockup_task( CatalogPhotos::printful_task( array_merge( $provider, array( 'photos' => $styles ) ), $variants, $sides ) );
		} catch ( PrintfulException $e ) {
			if ( in_array( $e->reason(), array( PrintfulException::RATE_LIMITED, PrintfulException::NOT_CONFIGURED ), true ) ) {
				throw $e;
			}

			$this->passed_over( (int) $base->id, $entry['size'], $e->reason() );

			return array();
		}

		return array(
			'key'      => $key,
			'variants' => array_flip( array_map( 'strval', $entry['colors'] ) ),
			'photos'   => $styles,
		);
	}

	/**
	 * Downloads a model's photo of each colour as assets. When one fails,
	 * the model's photos so far go.
	 *
	 * @param BaseProduct           $base   Base product.
	 * @param string                $size   The model.
	 * @param array<string, string> $urls   URL by colour key.
	 * @param array<string, int>    $photos Asset by photo id.
	 * @return array<string, int> Asset by photo id, with the new ones.
	 * @throws Throwable When a download or a photo fails.
	 */
	private function download( BaseProduct $base, string $size, array $urls, array $photos ): array {
		$made = array();

		try {
			foreach ( $urls as $color => $url ) {
				$file = CatalogPhotos::store_jpeg( $this->files, $this->api()->download( $url ) );

				if ( null === $file ) {
					continue;
				}

				$asset = 0;

				try {
					$asset = $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – model photo', $file );
				} finally {
					if ( 0 === $asset ) {
						$this->files->delete( $file['file'] );
					}
				}

				$made[] = $asset;
				$photos[ PrintifyModels::id( (string) $color, $size ) ] = $asset;
			}
		} catch ( Throwable $e ) {
			$this->forget( $made );

			throw $e;
		}

		return $photos;
	}

	/**
	 * Logs a model Printful made no photo of.
	 *
	 * @param int    $id     Base product.
	 * @param string $size   The model.
	 * @param string $reason Why.
	 */
	private function passed_over( int $id, string $size, string $reason ): void {
		$this->logger->warning(
			'Printful made no catalog photo of a model; the next one goes on.',
			array(
				'base_id' => $id,
				'model'   => $size,
				'reason'  => mb_substr( $reason, 0, 300 ),
			)
		);
	}

	/**
	 * Ends a job: the photos of the job before that were not made again go.
	 *
	 * @param int                  $id    Base product.
	 * @param int                  $token The job's token.
	 * @param array<string, mixed> $state State.
	 */
	private function finish( int $id, int $token, array $state ): void {
		// Started again meanwhile: the new job keeps both.
		if ( (int) ( self::state( $id )['job'] ?? 0 ) !== $token ) {
			return;
		}

		$photos   = self::ids( $state['photos'] ?? null );
		$previous = self::ids( $state['previous'] ?? null );

		$state['state']    = array() === $photos ? self::FAILED : self::READY;
		$state['error']    = array() === $photos ? 'no_photos' : '';
		$state['previous'] = array();
		$state['task']     = array();
		$state['touched']  = time();
		self::save( $id, $state );

		$this->forget( array_diff( $previous, $photos ) );
	}

	/**
	 * Ends a job that failed: the photos before and those it made stay shown.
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

		$state['state']   = self::FAILED;
		$state['error']   = mb_substr( $reason, 0, 60 );
		$state['task']    = array();
		$state['touched'] = time();
		self::save( $id, $state );

		$this->logger->warning(
			'Printful could not make the photos per model of a base product.',
			array(
				'base_id' => $id,
				'reason'  => $reason,
			)
		);
	}

	/**
	 * Stores the state and queues the next step, unless another job started meanwhile.
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $state State.
	 * @param int                  $token The job's token.
	 * @param int                  $delay Seconds.
	 */
	private function touch( int $id, array $state, int $token, int $delay ): void {
		$stored = self::state( $id );

		if ( (int) ( $stored['job'] ?? 0 ) !== $token ) {
			// Started again or switched off meanwhile: what this step made goes.
			$this->forget( array_diff( self::ids( $state['photos'] ?? null ), self::ids( $stored['photos'] ?? null ), self::ids( $stored['previous'] ?? null ) ) );

			return;
		}

		$state['touched'] = time();
		self::save( $id, $state );
		$this->schedule( $id, $token, $delay );
	}

	/**
	 * Deletes photos' assets and files.
	 *
	 * @param array<int|string, int> $ids Asset ids.
	 */
	private function forget( array $ids ): void {
		foreach ( $ids as $asset_id ) {
			try {
				$asset = $this->assets->find( $asset_id );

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
	 * Printful.
	 *
	 * @throws PrintfulException When it is not set up.
	 */
	private function api(): PrintfulApi {
		if ( null === $this->api ) {
			throw new PrintfulException( PrintfulException::NOT_CONFIGURED );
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
			$this->logger->warning( 'The Printful photos per model of a base product could not be queued.', array( 'base_id' => $id ) );
		}
	}

	/**
	 * The models of a stored queue, checked.
	 *
	 * @param mixed $value Stored queue.
	 * @return list<array{size: string, colors: array<string, string>}>
	 */
	private static function parse( mixed $value ): array {
		$queue = array();

		foreach ( is_array( $value ) ? $value : array() as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['size'] ?? null ) && is_array( $entry['colors'] ?? null ) && array() !== $entry['colors'] ) {
				$queue[] = array(
					'size'   => $entry['size'],
					'colors' => array_map( 'strval', array_filter( $entry['colors'], 'is_scalar' ) ),
				);
			}
		}

		return $queue;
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

	/**
	 * Asset ids by photo id.
	 *
	 * @param mixed $value Stored map.
	 * @return array<string, int>
	 */
	private static function ids( mixed $value ): array {
		$ids = array();

		foreach ( is_array( $value ) ? $value : array() as $model => $asset ) {
			if ( is_int( $asset ) && $asset > 0 ) {
				$ids[ (string) $model ] = $asset;
			}
		}

		return $ids;
	}
}
