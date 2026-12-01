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
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Orders the photos of a blank product (an empty, transparent design) in its
 * start colour from the provider it was imported from, the way the shop's
 * mockups are made, and keeps at most MAX_PHOTOS of them as assets:
 *
 * - Printful: a v2 mockup task with the administrator's mockup styles
 *   (model, flat and lifestyle photos);
 * - Gelato: a hidden product from the template, its images at the chosen
 *   positions (environment photos of posters too);
 * - Prodigi: a transparent asset and a mockup per chosen scene;
 * - Printify: a temporary product, the photos of the chosen cameras.
 *
 * One job per base product (Action Scheduler, a lock per base product); it
 * polls every POLL_DELAY seconds, at most MAX_POLLS times. What it leaves at
 * the provider is removed (Prodigi, Printify); Gelato cannot delete products,
 * so its hidden product stays, as with the import and the preview. Creators
 * only see the stored photos; the drawn pictures stay for the other colours
 * and for base products of our own.
 */
final class CatalogPhotos {

	public const HOOK = 'merchboard_designer_catalog_photos';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	/**
	 * The photos kept of a base product.
	 */
	public const MAX_PHOTOS = 6;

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

	private const MAX_POLLS = 45;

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
	 * What the photos are made of: the template version, the start colour
	 * and the administrator's choice of photos. Photos of another stamp are
	 * made again.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function stamp( BaseProduct $base, ?array $provider ): string {
		$color = BlankImages::start_color( $base );

		return substr( md5( (string) wp_json_encode( array( $base->version, $color['key'] ?? '', $color['hex'] ?? '', $provider['photos'] ?? null, $provider['gelato_photos'] ?? null, $provider['prodigi_scenes'] ?? null, $provider['printify_photos'] ?? null ) ) ), 0, 16 );
	}

	/**
	 * Whether a base product's photos are missing or of something that
	 * changed (and no job is at work).
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function stale( BaseProduct $base, ?array $provider ): bool {
		$state = $base->provider_photos;

		if ( self::RUNNING === ( $state['state'] ?? '' ) && time() - (int) ( $state['started'] ?? 0 ) < self::STALE_AFTER ) {
			return false;
		}

		return self::offered( $base ) && ( self::READY !== ( $state['state'] ?? '' ) || ( $state['stamp'] ?? '' ) !== self::stamp( $base, $provider ) );
	}

	/**
	 * The photos creators see: in the start colour they were made in, by
	 * asset, with their labels; null without photos.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{color: string, photos: list<array{id: int, label: string}>}|null
	 */
	public static function shown( BaseProduct $base ): ?array {
		$state  = $base->provider_photos;
		$photos = array();

		foreach ( is_array( $state['photos'] ?? null ) ? $state['photos'] : array() as $photo ) {
			if ( is_array( $photo ) && is_int( $photo['asset'] ?? null ) && $photo['asset'] > 0 ) {
				$photos[] = array(
					'id'    => $photo['asset'],
					'label' => is_string( $photo['label'] ?? null ) ? $photo['label'] : '',
				);
			}
		}

		$color = is_string( $state['color'] ?? null ) ? $state['color'] : '';

		return array() === $photos || ! in_array( $color, array_column( $base->colors, 'key' ), true ) ? null : array(
			'color'  => $color,
			'photos' => $photos,
		);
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
		foreach ( is_array( $base->provider_photos['photos'] ?? null ) ? $base->provider_photos['photos'] : array() as $photo ) {
			if ( is_array( $photo ) && is_int( $photo['asset'] ?? null ) && $photo['asset'] > 0 ) {
				$ids[] = $photo['asset'];
			}
		}

		return $ids;
	}

	/**
	 * Starts (or starts again) a base product's photos. A job at work is left
	 * alone. The photos it has stay shown until new ones replace them.
	 *
	 * @param int $id Base product.
	 * @return bool Whether a job is at work now.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function start( int $id ): bool {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );
		$color    = null === $base ? null : BlankImages::start_color( $base );

		if ( null === $base || null === $provider || null === $color || ! self::offered( $base ) || ! $this->available( $base->source ) ) {
			return false;
		}

		$token = 0;
		$left  = $this->transaction->run(
			function () use ( $id, $base, $provider, $color, &$token ): ?array {
				$state = $this->bases->locked_provider_photos( $id );

				if ( self::RUNNING === ( $state['state'] ?? '' ) && time() - (int) ( $state['started'] ?? 0 ) < self::STALE_AFTER ) {
					return null;
				}

				// A new token per job: a step of the job before ends at once.
				$token = random_int( 1, PHP_INT_MAX );
				$this->bases->set_provider_photos(
					$id,
					array(
						'state'    => self::RUNNING,
						'color'    => $color['key'],
						'stamp'    => self::stamp( $base, $provider ),
						'started'  => time(),
						'job'      => $token,
						'attempts' => 0,
						'task'     => array(),
						'error'    => '',
						'photos'   => is_array( $state['photos'] ?? null ) ? $state['photos'] : array(),
					)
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

		$state['attempts'] = (int) ( $state['attempts'] ?? 0 ) + 1;
		$color             = (string) ( $state['color'] ?? '' );
		$task              = is_array( $state['task'] ?? null ) ? $state['task'] : array();

		if ( $state['attempts'] > self::MAX_POLLS ) {
			$this->fail( $id, $token, 'timeout', '' );

			return;
		}

		// Counted before the provider is asked: a step that is only asked again (rate limit) counts too.
		$this->save( $id, $state );

		if ( array() === $task ) {
			$state['task'] = $this->begin( $base, $provider, $color );
			$this->save( $id, $state );
			$this->schedule( $id, $token, self::POLL_DELAY );

			return;
		}

		[ $task, $photos ] = $this->collect( $base, $provider, $color, $task );
		$state['task']     = $task;

		if ( null === $photos ) {
			$this->save( $id, $state );
			$this->schedule( $id, $token, self::POLL_DELAY );

			return;
		}

		if ( ! $this->keep( $id, $token, $base, $photos ) ) {
			$this->fail( $id, $token, 'no_photos', '' );

			return;
		}

		$this->clean( $base->source, $task );
	}

	/**
	 * Starts the provider's work in the start colour.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param string               $color    Colour key.
	 * @return array<string, mixed> What to ask about next.
	 * @throws DesignerException When the base product has no variant or side to photograph.
	 * @throws GelatoException When Gelato refuses or fails (Printful and Printify throw their own).
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	private function begin( BaseProduct $base, array $provider, string $color ): array {
		$variant    = self::first_variant( $provider, $color );
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();
		$sides      = array();

		foreach ( $base->views as $view ) {
			if ( isset( $placements[ $view->key ] ) && ( array() === $view->colors || in_array( $color, $view->colors, true ) ) ) {
				$sides[] = $view;
			}
		}

		if ( '' === $variant || array() === $sides ) {
			throw new DesignerException( DesignerException::BASE_VIEW );
		}

		switch ( $base->source ) {
			case PrintfulCatalog::SOURCE:
				return array( 'key' => $this->api( $this->printful )->create_mockup_task( self::printful_task( $provider, (int) $variant, $sides ) ) );
			case GelatoCatalog::SOURCE:
				// A poster's format sides each have their own variant: the first one's largest size (as the preview).
				$format = array_values( array_filter( $sides, static fn( BaseView $view ): bool => array() !== $view->formats ) )[0] ?? null;

				if ( null !== $format ) {
					$variant = (string) ( $provider['variants'][ $color ][ self::largest( $format->formats ) ] ?? $variant );
					$sides   = array( $format );
				}

				$answer  = $this->api( $this->gelato )->create_from_template(
					array(
						'templateId'                => (string) $provider['ref'],
						'title'                     => 'Merch Dashboard catalog (' . $base->name . ')',
						'description'               => '',
						'isVisibleInTheOnlineStore' => false,
						'variants'                  => array(
							array(
								'templateVariantId' => $variant,
								'imagePlaceholders' => array_map(
									fn( BaseView $view ): array => array(
										'name'      => (string) $placements[ $view->key ],
										'fileUrl'   => $this->assets_url . 'blank.png',
										'fitMethod' => 'slice',
									),
									$sides
								),
							),
						),
					)
				);
				$product = is_scalar( $answer['id'] ?? null ) ? (string) $answer['id'] : '';

				if ( 1 !== preg_match( '/^[A-Za-z0-9-]{1,100}$/', $product ) ) {
					throw new GelatoException( GelatoException::INVALID );
				}

				return array(
					'product' => $product,
					'variant' => $variant,
				);
			case ProdigiCatalog::SOURCE:
				[ $width, $height ] = $sides[0]->print_pixels();
				$png                = ProdigiMasks::reference( $width, $height, true );

				if ( null === $png ) {
					throw new ProdigiException( ProdigiException::INVALID );
				}

				$chosen = $provider['prodigi_scenes'] ?? null;

				return array(
					'asset'   => $this->api( $this->prodigi )->upload_asset( $png, 'merchboard-catalog-' . $sides[0]->key . '.png' ),
					'sku'     => $variant,
					'area'    => (string) $placements[ $sides[0]->key ],
					'scenes'  => is_array( $chosen ) ? array_values( array_intersect( ProdigiCatalog::SCENES, $chosen ) ) : array( '' ),
					'mockups' => array(),
				);
			case PrintifyCatalog::SOURCE:
				return $this->printify_product( $provider, $variant, $sides );
		}

		throw new DesignerException( DesignerException::BASE_UNKNOWN );
	}

	/**
	 * Asks the provider how far it got: the task as it is now, and the
	 * photos (label, bytes) once they are done; null while it works.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param string               $color    Colour key.
	 * @param array<string, mixed> $task     What was started.
	 * @return array{0: array<string, mixed>, 1: list<array{label: string, bytes: string}>|null}
	 * @throws PrintfulException|GelatoException|ProdigiException|PrintifyException When the provider refuses or fails.
	 */
	private function collect( BaseProduct $base, array $provider, string $color, array $task ): array {
		switch ( $base->source ) {
			case PrintfulCatalog::SOURCE:
				return array( $task, $this->printful_photos( $provider, (string) ( $task['key'] ?? '' ) ) );
			case GelatoCatalog::SOURCE:
				return array( $task, $this->gelato_photos( $provider, $color, $task ) );
			case ProdigiCatalog::SOURCE:
				return $this->prodigi_photos( $task );
			case PrintifyCatalog::SOURCE:
				return array( $task, $this->printify_photos( $provider, $color, $task ) );
		}

		return array( $task, array() );
	}

	/**
	 * A v2 mockup task of the transparent file on every side, with the
	 * administrator's mockup styles.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param int                  $variant  Printful's variant.
	 * @param BaseView[]           $sides    Sides.
	 * @return array<string, mixed>
	 */
	private static function printful_task( array $provider, int $variant, array $sides ): array {
		$task   = array(
			'source'              => 'catalog',
			'catalog_product_id'  => (int) ( $provider['ref'] ?? 0 ),
			'catalog_variant_ids' => array( $variant ),
			'placements'          => array_map(
				static function ( BaseView $view ) use ( $provider ): array {
					[ $width, $height ] = $view->print_pixels();

					return array(
						'placement' => (string) ( $provider['placements'][ $view->key ] ?? '' ),
						'technique' => (string) ( $provider['techniques'][ $view->key ] ?? 'dtg' ),
						'layers'    => array(
							array(
								'type'     => 'file',
								'url'      => BlankPrintFiles::url( $width, $height ),
								'position' => array(
									'width'  => round( $view->width_mm / 25.4, 3 ),
									'height' => round( $view->height_mm / 25.4, 3 ),
									'top'    => 0,
									'left'   => 0,
								),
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
	 * Printful's photos once the task is done: the chosen styles in their
	 * order, else every photo.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param string               $key      The task.
	 * @return list<array{label: string, bytes: string}>|null
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function printful_photos( array $provider, string $key ): ?array {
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
		$urls   = array();

		foreach ( is_array( $answer['catalog_variant_mockups'] ?? null ) ? $answer['catalog_variant_mockups'] : array() as $row ) {
			foreach ( is_array( $row ) && is_array( $row['mockups'] ?? null ) ? $row['mockups'] : array() as $mockup ) {
				$url   = is_array( $mockup ) && is_string( $mockup['mockup_url'] ?? null ) ? $mockup['mockup_url'] : '';
				$style = is_array( $mockup ) && is_scalar( $mockup['style_id'] ?? null ) ? (string) $mockup['style_id'] : '';

				// Printful adds styles nobody asked for (a real answer, 2026-10-31).
				if ( '' !== $url && ( array() === $styles || in_array( $style, $styles, true ) ) ) {
					$urls[ array() === $styles ? count( $urls ) : (int) array_search( $style, $styles, true ) ] ??= $url;
				}
			}
		}

		ksort( $urls );

		return array_map(
			static fn( string $url ): array => array(
				'label' => '',
				'bytes' => $api->download( $url ),
			),
			array_slice( array_values( $urls ), 0, self::MAX_PHOTOS )
		);
	}

	/**
	 * Gelato's images once the product is active, at the chosen positions.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param string               $color    Colour key.
	 * @param array<string, mixed> $task     The product.
	 * @return list<array{label: string, bytes: string}>|null
	 * @throws GelatoException When Gelato refuses or fails.
	 */
	private function gelato_photos( array $provider, string $color, array $task ): ?array {
		$api    = $this->api( $this->gelato );
		$answer = $api->product( (string) ( $task['product'] ?? '' ) );
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'publishing_error' === $status ) {
			throw new GelatoException( GelatoException::FAILED, 0, 'product', 'publishing_error' );
		}

		$list = 'active' === $status ? ( GelatoCatalog::variant_images( $answer, array( $color => (string) ( $task['variant'] ?? '' ) ) )[ $color ] ?? array() ) : array();

		if ( array() === $list ) {
			return null;
		}

		$chosen = $provider['gelato_photos'] ?? null;
		$urls   = array();

		foreach ( $list as $position => $url ) {
			if ( ! is_array( $chosen ) || array() === ( $provider['gelato_thumbs'] ?? array() ) || in_array( (int) $position, $chosen, true ) ) {
				$urls[] = (string) $url;
			}
		}

		return array_map(
			static fn( string $url ): array => array(
				'label' => '',
				'bytes' => $api->download( $url ),
			),
			array_slice( $urls, 0, self::MAX_PHOTOS )
		);
	}

	/**
	 * Prodigi's scenes: starts the mockups not started yet, and downloads
	 * them once each is completed.
	 *
	 * @param array<string, mixed> $task The asset and its mockups.
	 * @return array{0: array<string, mixed>, 1: list<array{label: string, bytes: string}>|null}
	 * @throws ProdigiException When Prodigi refuses or fails (NOT_READY: asked again).
	 */
	private function prodigi_photos( array $task ): array {
		$api     = $this->api( $this->prodigi );
		$asset   = (string) ( $task['asset'] ?? '' );
		$mockups = is_array( $task['mockups'] ?? null ) ? $task['mockups'] : array();

		foreach ( array_slice( is_array( $task['scenes'] ?? null ) ? $task['scenes'] : array(), 0, self::MAX_PHOTOS ) as $scene ) {
			if ( ! isset( $mockups[ (string) $scene ] ) ) {
				// One per step, stored before Prodigi is asked again: a refusal of a later call must not lose its id (a mockup outlives its asset).
				$mockups[ (string) $scene ] = $api->create_mockup( $asset, (string) ( $task['sku'] ?? '' ), (string) ( $task['area'] ?? '' ), (string) $scene );
				$task['mockups']            = $mockups;

				return array( $task, null );
			}
		}

		$photos = array();

		foreach ( $mockups as $scene => $mockup ) {
			$answer = $api->mockup( $asset, (string) $mockup );
			$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';
			$url    = is_array( $answer['result'] ?? null ) && is_string( $answer['result']['url'] ?? null ) ? $answer['result']['url'] : '';

			if ( 'failed' === $status ) {
				throw new ProdigiException( ProdigiException::FAILED, 0, 'mockup', (string) $scene );
			}

			if ( 'completed' !== $status || '' === $url ) {
				return array( $task, null );
			}

			$photos[] = array(
				'label' => (string) $scene,
				'bytes' => $api->download( $url ),
			);
		}

		return array( $task, $photos );
	}

	/**
	 * A temporary Printify product of the transparent file in the start colour.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param string               $variant  Printify's variant.
	 * @param BaseView[]           $sides    Sides.
	 * @return array<string, mixed>
	 * @throws PrintifyException When Printify refuses or fails.
	 */
	private function printify_product( array $provider, string $variant, array $sides ): array {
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
					'variants'          => array(
						array(
							'id'         => (int) $variant,
							'price'      => 10000,
							'is_enabled' => true,
						),
					),
					'print_areas'       => array(
						array(
							'variant_ids'  => array( (int) $variant ),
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
			'variant' => $variant,
			'uploads' => $uploads,
		);
	}

	/**
	 * Printify's photos of the chosen cameras once it lists them.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @param string               $color    Colour key.
	 * @param array<string, mixed> $task     The temporary product.
	 * @return list<array{label: string, bytes: string}>|null
	 * @throws PrintifyException When Printify refuses or fails.
	 */
	private function printify_photos( array $provider, string $color, array $task ): ?array {
		$api                = $this->api( $this->printify );
		[ $shop, $product ] = explode( ':', (string) ( $task['key'] ?? '' ), 2 ) + array( '', '' );
		$photos             = PrintifyCatalog::photos( $api->product( $shop, $product ), array( (string) ( $task['variant'] ?? '' ) => $color ) );

		if ( array() === $photos ) {
			return null;
		}

		$chosen = is_array( $provider['printify_photos'] ?? null ) ? array_map( 'strval', $provider['printify_photos'] ) : null;
		$kept   = array();

		foreach ( $photos as $name => $by_color ) {
			if ( count( $kept ) < self::MAX_PHOTOS && ( null === $chosen || in_array( (string) $name, $chosen, true ) ) && is_string( $by_color[ $color ] ?? null ) ) {
				$kept[] = array(
					'label' => (string) $name,
					'bytes' => $api->image( $by_color[ $color ] ),
				);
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

			foreach ( is_array( $task['mockups'] ?? null ) ? $task['mockups'] : array() as $mockup ) {
				$calls[] = static fn() => $prodigi->delete_mockup( $asset, (string) $mockup );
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
	 * Keeps the photos as assets (a JPEG of at most PIXELS on white each) and
	 * replaces the ones before, whose files go after the commit.
	 *
	 * @param int                                       $id     Base product.
	 * @param int                                       $token  The job's token.
	 * @param BaseProduct                               $base   Base product.
	 * @param list<array{label: string, bytes: string}> $photos Photos.
	 * @return bool False when no photo could be read.
	 * @throws DatabaseException When they cannot be stored.
	 * @throws DesignerException When a photo is refused.
	 */
	private function keep( int $id, int $token, BaseProduct $base, array $photos ): bool {
		$stored = array();

		try {
			foreach ( $photos as $photo ) {
				$file = $this->store( $photo['bytes'] );

				if ( null !== $file ) {
					$stored[] = array(
						'label' => $photo['label'],
						'file'  => $file,
					);
				}
			}

			if ( array() === $stored ) {
				return false;
			}

			$gone = $this->transaction->run(
				function () use ( $id, $token, $base, $stored ): ?array {
					$state = $this->bases->locked_provider_photos( $id );

					// Deleted or started again meanwhile: nothing is kept.
					if ( self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['job'] ?? 0 ) !== $token ) {
						return null;
					}

					$old  = array_column( is_array( $state['photos'] ?? null ) ? $state['photos'] : array(), 'asset' );
					$kept = array();

					foreach ( $stored as $photo ) {
						$kept[] = array(
							'asset' => $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – catalog photo', $photo['file'] ),
							'label' => $photo['label'],
						);
					}

					$state['state']  = self::READY;
					$state['task']   = array();
					$state['error']  = '';
					$state['photos'] = $kept;
					$this->bases->set_provider_photos( $id, $state );

					return $old;
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			foreach ( $stored as $photo ) {
				$this->files->delete( $photo['file']['file'] );
			}

			throw $e;
		}

		if ( null === $gone ) {
			foreach ( $stored as $photo ) {
				$this->files->delete( $photo['file']['file'] );
			}

			return true;
		}

		$this->forget( $gone );

		return true;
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
			return $this->files->store(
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
				function () use ( $id, $token, $reason ): array {
					$state = $this->bases->locked_provider_photos( $id );

					// Started again meanwhile: that job and its task go on.
					if ( (int) ( $state['job'] ?? 0 ) !== $token ) {
						return array();
					}

					$task           = is_array( $state['task'] ?? null ) ? $state['task'] : array();
					$state['state'] = self::FAILED;
					$state['error'] = $reason;
					$state['task']  = array();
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
