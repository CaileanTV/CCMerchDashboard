<?php
/**
 * The catalog's photos per model of a Printify base product (phase 82).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 82 (ADR-144): with photos per model on a Printify base product
 * (PrintifyModels), the catalog's product page shows each model's own
 * photo of the blank product. The job `merchboard_designer_printify_models`
 * (a lock per base product, a token per job) makes temporary products of at
 * most PrintifyModels::BATCH variants of a transparent file, one after
 * another: it looks at each once Printify lists its photos, keeps the
 * camera names seen (the administrator's choice), downloads the picked photo
 * of each model, PrintifyModels::PER_RUN per round, as assets, and deletes
 * the product and its uploads before the next. The photos of the job before
 * stay shown until it is done. Started when an import is ready, when the
 * administrator changes the choice and when the base product's colours or
 * sizes change. The state is an option per base product. Never throws.
 */
final class PrintifyModelPhotos {

	public const HOOK = 'merchboard_designer_printify_models';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	private const OPTION = 'merchboard_printify_models_';

	private const LOCK = 'merchboard_printify_models_';

	private const POLL_DELAY = 15;

	private const MAX_POLLS = 20;

	/**
	 * The longest side of the transparent file sent to Printify.
	 */
	private const UPLOAD_PIXELS = 1200;

	/**
	 * Constructor.
	 *
	 * @param wpdb                    $wpdb    Database (the lock).
	 * @param BaseProductRepository   $bases   Base products.
	 * @param DesignerAssetRepository $assets  Asset records.
	 * @param DesignerFiles           $files   Private files.
	 * @param JobQueue                $queue   Background jobs.
	 * @param Logger                  $logger  Logger.
	 * @param PrintifyApi|null        $api     Printify.
	 * @param PrintifyAccount|null    $account Printify's account (the shop).
	 * @param PrintifyCatalog|null    $catalog Printify's catalog (deletes the temporary product).
	 */
	public function __construct(
		private wpdb $wpdb,
		private BaseProductRepository $bases,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private JobQueue $queue,
		private Logger $logger,
		private ?PrintifyApi $api = null,
		private ?PrintifyAccount $account = null,
		private ?PrintifyCatalog $catalog = null
	) {
	}

	/**
	 * Starts the photos of a base product again, or removes them when it has
	 * photos per model no more; never throws.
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
				'The photos per model of a base product could not be started.',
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

		if ( null === $base || ! PrintifyModels::enabled( $provider ) || BaseProduct::RETIRED === $base->status ) {
			// Switched off: what was made goes.
			if ( array() !== $before ) {
				$this->clean( is_array( $before['task'] ?? null ) ? $before['task'] : array() );
				$this->forget( array_merge( self::ids( $before['photos'] ?? null ), self::ids( $before['previous'] ?? null ) ) );
				delete_option( self::OPTION . $id );
			}

			return false;
		}

		if ( null === $this->api || ! $this->api->available() || null === $this->account || '' === $this->account->shop() ) {
			return false;
		}

		$entries = PrintifyModels::entries( $base, (array) $provider, array_column( $base->colors, 'key' ), $base->sizes, null );

		if ( array() === $entries ) {
			return false;
		}

		$this->clean( is_array( $before['task'] ?? null ) ? $before['task'] : array() );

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
				'entries'  => $entries,
				'at'       => 0,
				'task'     => array(),
				'looked'   => false,
				'picked'   => array(),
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
		} catch ( PrintifyException $e ) {
			if ( PrintifyException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $id, $token, max( self::POLL_DELAY, $e->retry_after ) );
			} else {
				$this->fail( $id, $token, $e->reason() );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The photos per model of a base product failed.',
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

		return array(
			'state' => is_string( $state['state'] ?? null ) ? $state['state'] : '',
			'done'  => count( self::RUNNING === ( $state['state'] ?? '' ) ? $photos : $photos + self::ids( $state['previous'] ?? null ) ),
			'total' => count( PrintifyModels::parse( $state['entries'] ?? null ) ),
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
	 * with its size (and value of the third choice) in the base product's
	 * order; null without any.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, list<array{key: string, label: string, id: int}>>|null
	 */
	public static function shown( BaseProduct $base ): ?array {
		$state = null === $base->id ? array() : self::state( $base->id );

		if ( array() === $state ) {
			return null;
		}

		$photos = self::ids( $state['photos'] ?? null ) + self::ids( $state['previous'] ?? null );
		$colors = array_column( $base->colors, 'key' );
		$shown  = array();

		foreach ( $colors as $color ) {
			foreach ( $base->sizes as $size ) {
				foreach ( null === $base->extra ? array( '' ) : $base->extra->in_size( $size ) as $value ) {
					$key   = null === $base->extra ? $size : $base->extra->price_key( $size, $value );
					$asset = $photos[ PrintifyModels::id( (string) $color, $key ) ] ?? null;

					if ( null === $asset ) {
						continue;
					}

					$label = $size;

					// A value of the third choice other than the standard, e.g. "iPhone 15 – Screen protector: With".
					if ( $key !== $size && null !== $base->extra ) {
						$label .= ' – ' . $base->extra->name . ': ' . (string) ( $base->extra->value( $value )['name'] ?? $value );
					}

					$shown[ (string) $color ][] = array(
						'key'   => $key,
						'label' => $label,
						'id'    => $asset,
					);
				}
			}
		}

		return array() === $shown ? null : $shown;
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
		$state = self::state( $id );

		if ( self::RUNNING !== ( $state['state'] ?? '' ) || ! is_array( $state['task'] ?? null ) || array() === $state['task'] ) {
			delete_option( self::OPTION . $id );

			return;
		}

		// A temporary product at Printify: the job's next step deletes it, then the state.
		self::save(
			$id,
			array(
				'state'    => self::RUNNING,
				'job'      => (int) ( $state['job'] ?? 0 ),
				'entries'  => array(),
				'task'     => $state['task'],
				'photos'   => array(),
				'previous' => array(),
				'touched'  => time(),
			)
		);
	}

	/**
	 * One step: a temporary product of the next batch, a look at its photos,
	 * or a few downloads.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @throws PrintifyException When Printify refuses or fails.
	 * @throws DatabaseException When it cannot be read or stored.
	 * @throws \MerchBoard\Modules\ProductDesigner\DesignerException When a photo is refused.
	 */
	private function step( int $id, int $token ): void {
		$state    = self::state( $id );
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base ) {
			// Deleted: what is left at Printify and anything made since goes.
			$this->clean( is_array( $state['task'] ?? null ) ? $state['task'] : array() );
			$this->forget( array_merge( self::ids( $state['photos'] ?? null ), self::ids( $state['previous'] ?? null ) ) );
			delete_option( self::OPTION . $id );

			return;
		}

		if ( ! PrintifyModels::enabled( $provider ) ) {
			$this->fail( $id, $token, 'off' );

			return;
		}

		$entries = PrintifyModels::parse( $state['entries'] ?? null );
		$at      = (int) ( $state['at'] ?? 0 );
		$task    = is_array( $state['task'] ?? null ) ? $state['task'] : array();
		$batch   = array_slice( $entries, $at, PrintifyModels::BATCH );

		if ( array() === $task ) {
			if ( array() === $batch ) {
				$this->finish( $id, $token, $state );

				return;
			}

			$state['task']     = $this->create( $base, (array) $provider, $batch );
			$state['looked']   = false;
			$state['picked']   = array();
			$state['attempts'] = 0;
			$this->touch( $id, $state, $token, self::POLL_DELAY );

			return;
		}

		if ( true !== ( $state['looked'] ?? false ) ) {
			[ $shop, $product ] = explode( ':', (string) ( $task['key'] ?? '' ), 2 ) + array( '', '' );
			$models             = PrintifyCatalog::model_photos( $this->api()->product( $shop, $product ), PrintifyModels::keys( $batch ) );

			if ( array() === $models ) {
				$state['attempts'] = (int) ( $state['attempts'] ?? 0 ) + 1;

				if ( $state['attempts'] > self::MAX_POLLS ) {
					$this->fail( $id, $token, 'no_photos' );

					return;
				}

				$this->touch( $id, $state, $token, self::POLL_DELAY );

				return;
			}

			$this->bases->add_printify_cameras( $id, PrintifyModels::cameras( $models ) );
			$state['picked'] = PrintifyModels::pick( $models, $batch, PrintifyModels::order( $provider ) );
			$state['looked'] = true;
			$this->touch( $id, $state, $token, 0 );

			return;
		}

		$picked = is_array( $state['picked'] ?? null ) ? $state['picked'] : array();
		$photos = $this->download( $base, $picked, self::ids( $state['photos'] ?? null ) );

		$state['picked'] = $picked;
		$state['photos'] = $photos;

		// The batch is done: its product goes before the next one is made.
		if ( array() === $picked ) {
			$this->clean( $task );
			$state['task'] = array();
			$state['at']   = $at + PrintifyModels::BATCH;
		}

		$this->touch( $id, $state, $token, 0 );
	}

	/**
	 * Downloads the next PrintifyModels::PER_RUN picked photos as assets.
	 * When one fails, the round's photos so far go (the round is made
	 * again, or the job fails).
	 *
	 * @param BaseProduct        $base   Base product.
	 * @param array<mixed>       $picked Photo URL by model; the downloaded ones are taken out.
	 * @param array<string, int> $photos Asset by model.
	 * @return array<string, int> Asset by model, with the new ones.
	 * @throws Throwable When a download or a photo fails.
	 */
	private function download( BaseProduct $base, array &$picked, array $photos ): array {
		$made = array();

		try {
			foreach ( array_slice( $picked, 0, PrintifyModels::PER_RUN, true ) as $model => $url ) {
				$file = CatalogPhotos::store_jpeg( $this->files, $this->api()->image( (string) $url ) );

				unset( $picked[ $model ] );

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

				$made[]                    = $asset;
				$photos[ (string) $model ] = $asset;
			}
		} catch ( Throwable $e ) {
			$this->forget( $made );

			throw $e;
		}

		return $photos;
	}

	/**
	 * A temporary product of the batch's variants with a transparent file on
	 * every side with a placement.
	 *
	 * @param BaseProduct                                                            $base     Base product.
	 * @param array<string, mixed>                                                   $provider Provider data.
	 * @param list<array{variant: string, color: string, key: string, size: string}> $batch    Entries.
	 * @return array{key: string, uploads: list<string>}
	 * @throws PrintifyException When Printify refuses or fails.
	 */
	private function create( BaseProduct $base, array $provider, array $batch ): array {
		$api  = $this->api();
		$shop = null === $this->account ? '' : $this->account->shop();

		if ( '' === $shop || 1 !== preg_match( '/^(\d{1,9})-(\d{1,9})$/D', (string) ( $provider['ref'] ?? '' ), $ref ) ) {
			throw new PrintifyException( PrintifyException::INVALID );
		}

		$variants   = array_values( array_unique( array_map( static fn( array $entry ): int => (int) $entry['variant'], $batch ) ) );
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();
		$uploads    = array();
		$places     = array();

		try {
			foreach ( $base->views as $index => $view ) {
				$position = (string) ( $placements[ $view->key ] ?? '' );

				if ( '' === $position ) {
					continue;
				}

				[ $width, $height ] = $view->print_pixels();
				$factor             = min( 1, self::UPLOAD_PIXELS / max( 1, $width, $height ) );
				$png                = ProdigiMasks::reference( max( 1, (int) round( $width * $factor ) ), max( 1, (int) round( $height * $factor ) ), true );

				if ( null === $png ) {
					throw new PrintifyException( PrintifyException::INVALID );
				}

				$uploads[] = $api->upload( 'merch-models-' . ( $index + 1 ) . '.png', $png );
				$places[]  = array(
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
				);
			}

			$product = $api->create_product(
				$shop,
				array(
					'title'             => 'Merch Dashboard models (temporary)',
					'description'       => 'Made for the photos of each model of a blank product and deleted soon after. Never published.',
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
			$this->clean( array( 'uploads' => $uploads ) );

			throw $e;
		}

		return array(
			'key'     => $shop . ':' . ( is_scalar( $product['id'] ?? null ) ? (string) $product['id'] : '' ),
			'uploads' => $uploads,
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
	 * Ends a job that failed: what it left at Printify goes; the photos
	 * before and those it made stay shown.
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
			'Printify could not make the photos per model of a base product.',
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
			$this->clean( is_array( $state['task'] ?? null ) ? $state['task'] : array() );
			$this->forget( array_diff( self::ids( $state['photos'] ?? null ), self::ids( $stored['photos'] ?? null ), self::ids( $stored['previous'] ?? null ) ) );

			return;
		}

		$state['touched'] = time();
		self::save( $id, $state );
		$this->schedule( $id, $token, $delay );
	}

	/**
	 * Deletes a temporary product and archives its uploads; failures are only logged.
	 *
	 * @param array<string, mixed> $task The product's key and uploads.
	 */
	private function clean( array $task ): void {
		$key = is_string( $task['key'] ?? null ) ? $task['key'] : '';

		if ( '' !== $key && null !== $this->catalog ) {
			$this->catalog->forget( array( 'renders' => array( 'models' => array( 'key' => $key ) ) ) );
		}

		foreach ( is_array( $task['uploads'] ?? null ) ? $task['uploads'] : array() as $upload ) {
			try {
				$this->api()->archive_upload( (string) $upload );
			} catch ( PrintifyException ) {
				$this->logger->warning( 'A file of the photos per model could not be archived at Printify.', array( 'upload' => (string) $upload ) );
			}
		}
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
			$this->logger->warning( 'The photos per model of a base product could not be queued.', array( 'base_id' => $id ) );
		}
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
	 * Asset ids by model id.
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
