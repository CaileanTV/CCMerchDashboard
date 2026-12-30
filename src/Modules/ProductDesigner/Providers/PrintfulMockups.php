<?php
/**
 * Mockups of a submitted design from Printful's mockup generator.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerVersionFiles;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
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
 * ADR-081 pkt. 5 (step 30.12): when a design of a Printful base product is
 * submitted while Printful is on (`merchboard_designer_submitted`), one task
 * per used side is created at Printful's mockup generator with a variant
 * per chosen colour and the side's print file as a signed URL
 * (SignedPrintFiles). The Action Scheduler job `merchboard_designer_printful`
 * (a lock per version) creates the tasks, polls them every 15 seconds (at
 * most 40 times), downloads the mockups (validated like uploads) and puts
 * them in place of the mockups the creator's browser rendered.
 *
 * Tasks go to v2 (the owner's choice 2026-10-31); a call that fails, other
 * than 429, goes to v1, and the task remembers which. v2 refuses a file whose
 * shape differs from its position by more than 2 %: the print file has the
 * side's own shape, so it fits.
 *
 * A flat product (all-over print), or a base product whose photos the
 * administrator chose (mockup styles), gets one task with every used side,
 * and only then does a photo show the whole product. A style belongs to the
 * product, not to a side, and v2 names every photo after the first placement,
 * so its `style_id` says which it is. A chosen photo is stored under its own
 * key (SubmissionFiles::PHOTO), and a colour that has one shows only the
 * chosen photos: the browser's mockups of that colour go. The photos stand
 * in the base product's order, which only the administrator sets.
 *
 * Meanwhile the version's `mockup_state` is `running`, and it cannot be
 * approved. `ready` when every side is done; `failed` (the browser's
 * mockups stay, the administrator is told) when a task failed, timed out or
 * Printful refused. A 429 waits for `Retry-After`. Never throws.
 */
class PrintfulMockups {

	public const HOOK = 'merchboard_designer_printful';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	private const LOCK = 'merchboard_designer_mockups_';

	private const POLL_DELAY = 15;

	private const MAX_POLLS = 40;

	/**
	 * How much larger than Printful's print area a side's whole mm can be.
	 */
	private const MM_ROUNDING = 0.5;

	/**
	 * How far a file's shape may be from its model's area and still fill it: whole pixels (Printful allows 2 %).
	 */
	private const SAME_SHAPE = 0.005;

	/**
	 * How far Printful's catalogue may round a print area up, in inches.
	 */
	private const CATALOGUE_ROUNDING = 0.005;

	/**
	 * The side of a flat version's one task (it holds every used side).
	 */
	public const TASK_SIDE = 'all';

	/**
	 * What joins a task's side and its colour design: "front@d1" (ADR-096).
	 */
	private const DESIGN = '@';

	/**
	 * A draft's preview task (transient prefix).
	 */
	public const PREVIEW = 'merchboard_designer_preview_';

	/**
	 * Phase 89 (ADR-153): the side of a task of one phone model's photo,
	 * followed by the size's index in the base product ("model:3").
	 */
	private const MODEL = 'model:';

	/**
	 * Phase 89: the most tasks of models at Printful at once.
	 */
	private const MODELS_AT_ONCE = 3;

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb     Database (the named lock).
	 * @param DesignerProductRepository $products Designer products.
	 * @param BaseProductRepository     $bases    Base products.
	 * @param PrintfulApi               $api      Printful.
	 * @param ProviderTaskRepository    $tasks    Mockup tasks.
	 * @param DesignerFiles             $files    Files (stores downloads by moving them).
	 * @param JobQueue                  $queue    Job queue.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private PrintfulApi $api,
		private ProviderTaskRepository $tasks,
		private DesignerFiles $files,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Starts the tasks of a submitted version of a Printful base product;
	 * never throws.
	 *
	 * @param mixed $version_id Version.
	 */
	public function submitted( mixed $version_id ): void {
		$id = is_numeric( $version_id ) ? (int) $version_id : 0;

		try {
			$version  = $id > 0 && $this->api->available() ? $this->products->version( $id ) : null;
			$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );

			if ( null === $version || null === $provider || 'printful' !== $provider['source'] ) {
				return;
			}

			// The tasks of every design the colours use; a colour design's end in "@<id>" (ADR-096).
			foreach ( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) ) as $part => $prints ) {
				$sides  = array_map( 'strval', array_keys( $prints ) );
				$suffix = ColorDesigns::SHARED === (string) $part ? '' : self::DESIGN . $part;

				if ( $provider['flat'] || array() !== $provider['photos'] ) {
					foreach ( $this->all_tasks( $version, $sides, $provider ) as $task ) {
						$this->tasks->create( $id, 'printful', $task . $suffix, '{}' );
					}
				} else {
					foreach ( $sides as $side ) {
						if ( isset( $provider['placements'][ $side ] ) ) {
							$this->tasks->create( $id, 'printful', $side . $suffix, '{}' );
						}
					}
				}

				// Phase 89 (ADR-153): each other phone model's own photo, its variations' image in the shop.
				foreach ( $this->model_tasks( $version, $sides, $provider ) as $task ) {
					$this->tasks->create( $id, 'printful', $task . $suffix, '{}' );
				}
			}

			if ( array() !== $this->tasks->for_version( $id ) ) {
				$this->products->set_mockup_state( $id, self::RUNNING );

				if ( ! $this->schedule( $id, 0 ) ) {
					$this->failed( $id, 'queue' );
				}
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The Printful mockups of a design could not be started.',
				array(
					'version_id' => $id,
					'exception'  => $e::class,
				)
			);
		}
	}

	/**
	 * The tasks of all sides of a version: one, or one per group of sizes
	 * (`all:<n>`) the creator chose a size of when the base product's sides
	 * belong to sizes, so each group's sides are made on a variant of its own
	 * size.
	 *
	 * @phpstan-param list<string> $used
	 *
	 * @param array<string, mixed>                     $version  Version.
	 * @param string[]                                 $used     The sides with a print file.
	 * @param array{placements: array<string, string>} $provider The base product's provider data.
	 * @return list<string>
	 * @throws DatabaseException When the base product cannot be read.
	 */
	private function all_tasks( array $version, array $used, array $provider ): array {
		$used = array_values( array_intersect( $used, array_keys( $provider['placements'] ) ) );
		$base = array() === $used ? null : $this->bases->find( (int) $version['base_id'] );

		if ( null === $base ) {
			return array();
		}

		$groups = self::size_groups( $base );

		if ( array() === $groups ) {
			return array( self::TASK_SIDE );
		}

		$chosen = json_decode( (string) $version['sizes'], true );
		$chosen = is_array( $chosen ) ? array_map( 'strval', $chosen ) : array();
		$tasks  = array();

		foreach ( $groups as $n => $sizes ) {
			$keys = array();

			foreach ( $base->views as $view ) {
				if ( $view->sizes === $sizes || ( array() === $view->sizes && 0 === $n ) ) {
					$keys[] = $view->key;
				}
			}

			if ( array() !== array_intersect( $sizes, $chosen ) && array() !== array_intersect( $keys, $used ) ) {
				$tasks[] = self::TASK_SIDE . ':' . $n;
			}
		}

		return $tasks;
	}

	/**
	 * Phase 89 (ADR-153): a task per chosen phone model other than the one
	 * the colours' photos show (model_size()), when a used side is a model
	 * side that has the model.
	 *
	 * @phpstan-param list<string> $used
	 *
	 * @param array<string, mixed>                     $version  Version.
	 * @param string[]                                 $used     The sides with a print file.
	 * @param array{placements: array<string, string>} $provider The base product's provider data.
	 * @return list<string>
	 * @throws DatabaseException When the base product cannot be read.
	 */
	private function model_tasks( array $version, array $used, array $provider ): array {
		$used = array_values( array_intersect( $used, array_keys( $provider['placements'] ) ) );
		$base = array() === $used ? null : $this->bases->find( (int) $version['base_id'] );

		if ( null === $base ) {
			return array();
		}

		$lead   = self::model_size( $base, $version );
		$chosen = json_decode( (string) $version['sizes'], true );
		$chosen = is_array( $chosen ) ? array_map( 'strval', array_filter( $chosen, 'is_scalar' ) ) : array();
		$tasks  = array();

		foreach ( $base->sizes as $index => $size ) {
			if ( '' === $lead || $size === $lead || ! in_array( $size, $chosen, true ) ) {
				continue;
			}

			foreach ( ModelFrames::sides( $base, $base->source ) as $view ) {
				if ( in_array( $view->key, $used, true ) && isset( $view->formats[ $size ] ) ) {
					$tasks[] = self::MODEL . $index;
					break;
				}
			}
		}

		return $tasks;
	}

	/**
	 * The phone model of a task of one model's photo (phase 89); null for
	 * any other task.
	 *
	 * @param BaseProduct $base Base product.
	 * @param string      $side The task's side (without its design).
	 */
	private static function task_model( BaseProduct $base, string $side ): ?string {
		if ( ! str_starts_with( $side, self::MODEL ) ) {
			return null;
		}

		$index = substr( $side, strlen( self::MODEL ) );

		return ctype_digit( $index ) ? ( $base->sizes[ (int) $index ] ?? null ) : null;
	}

	/**
	 * The groups of sizes a base product's sides belong to, in its order;
	 * none when no side belongs to some sizes only.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<list<string>>
	 */
	public static function size_groups( BaseProduct $base ): array {
		$groups = array();

		foreach ( $base->views as $view ) {
			if ( array() !== $view->sizes && ! in_array( $view->sizes, $groups, true ) ) {
				$groups[] = array_values( $view->sizes );
			}
		}

		return $groups;
	}

	/**
	 * A task's side and its colour design (ADR-096): "front@d1" is the front
	 * of design d1, "all:0" the first group of the shared design.
	 *
	 * @param string $task The task's side.
	 * @return array{0: string, 1: string} Side and design (SHARED for the shared one).
	 */
	private static function split_task( string $task ): array {
		$parts = explode( self::DESIGN, $task, 2 );

		return array( $parts[0], $parts[1] ?? ColorDesigns::SHARED );
	}

	/**
	 * The colours of a version that use a design (ADR-096).
	 *
	 * @param array<string, mixed> $version Version.
	 * @param string               $part    A colour design's id, or SHARED.
	 * @return list<string>
	 */
	private static function colors_of( array $version, string $part ): array {
		$design = json_decode( (string) $version['design'], true );
		$colors = json_decode( (string) $version['colors'], true );

		return ColorDesigns::parts( is_array( $design ) ? $design : array(), is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array() )[ $part ] ?? array();
	}

	/**
	 * Whether a task is a group's task of all its sides (`all:<n>`).
	 *
	 * @param string $side The task's side.
	 */
	private static function grouped( string $side ): bool {
		return str_starts_with( $side, self::TASK_SIDE . ':' );
	}

	/**
	 * The sizes a task keeps to: its group's, a sized side's own, else null for any.
	 *
	 * @param BaseProduct $base Base product.
	 * @param string      $side The task's side.
	 * @return list<string>|null
	 */
	private static function task_sizes( BaseProduct $base, string $side ): ?array {
		if ( self::grouped( $side ) ) {
			return self::size_groups( $base )[ (int) substr( $side, strlen( self::TASK_SIDE ) + 1 ) ] ?? array();
		}

		foreach ( $base->views as $view ) {
			if ( $view->key === $side && array() !== $view->sizes ) {
				return array_values( $view->sizes );
			}
		}

		return null;
	}

	/**
	 * The phone model a Printful model side's mockups show (phase 86,
	 * ADR-150): the version's first chosen model; '' when the base product
	 * has no model side. Each colour then gets that model's variant and the
	 * print file in its frame, for Printful takes no other shape.
	 *
	 * @param BaseProduct          $base    Base product.
	 * @param array<string, mixed> $version Version.
	 */
	private static function model_size( BaseProduct $base, array $version ): string {
		$chosen = json_decode( (string) $version['sizes'], true );

		foreach ( ModelFrames::sides( $base, $base->source ) as $view ) {
			foreach ( is_array( $chosen ) ? $chosen : array() as $size ) {
				if ( is_scalar( $size ) && isset( $view->formats[ (string) $size ] ) ) {
					return (string) $size;
				}
			}
		}

		return '';
	}

	/**
	 * The task of all sides that makes the chosen photos and the preview:
	 * the group of the version's first chosen size, or `all`.
	 *
	 * @param BaseProduct          $base    Base product.
	 * @param array<string, mixed> $version Version.
	 */
	private static function lead( BaseProduct $base, array $version ): string {
		$chosen = json_decode( (string) $version['sizes'], true );

		foreach ( is_array( $chosen ) ? $chosen : array() as $size ) {
			foreach ( self::size_groups( $base ) as $n => $sizes ) {
				if ( in_array( (string) $size, $sizes, true ) ) {
					return self::TASK_SIDE . ':' . $n;
				}
			}
		}

		return self::TASK_SIDE;
	}

	/**
	 * Whether a base product's designs can be previewed: Printful only, for
	 * a task leaves nothing behind there (Gelato keeps a product per render).
	 *
	 * @param BaseProduct $base Base product.
	 */
	public function can_preview( BaseProduct $base ): bool {
		return 'printful' === $base->source && $this->api->available();
	}

	/**
	 * The stitch colours a creator can choose. A flat base product imported
	 * before the choice existed gets them from Printful the first time;
	 * failing that, there is no choice yet.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<string>
	 * @throws DatabaseException When they cannot be read or stored.
	 */
	public function stitches( BaseProduct $base ): array {
		$provider = $this->bases->provider( (int) $base->id );

		if ( null === $provider || array() !== $provider['stitches'] || ! $provider['flat'] || 'printful' !== $provider['source'] || array() === $provider['options'] || ! $this->api->available() ) {
			return $provider['stitches'] ?? array();
		}

		try {
			$stitches = PrintfulCatalog::stitches( $this->api->catalog_product( (int) $provider['ref'], PrintfulCatalog::REGION ) );
		} catch ( PrintfulException ) {
			return array();
		}

		if ( array() !== $stitches ) {
			$this->bases->set_stitches( (int) $base->id, $stitches );
		}

		return $stitches;
	}

	/**
	 * Starts a task of a draft's used sides in one of its colours (the first,
	 * or the one asked for, step 57.22), so the creator sees the finished
	 * product before sending the design. Only v2: a preview may fail, and the
	 * creator can still send the design.
	 *
	 * @param int         $id    Draft version.
	 * @param string|null $color A chosen colour; null or another for the first.
	 * @throws PrintfulException When Printful refuses or fails.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function start_preview( int $id, ?string $color = null ): void {
		$version  = $this->products->version( $id );
		$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );
		$base     = null === $version ? null : $this->bases->find( (int) $version['base_id'] );

		if ( null === $version || null === $provider || null === $base ) {
			self::fail( PrintfulException::INVALID );
		}

		$provider['options'] = self::with_stitch( $provider, $version );

		$product = (int) $provider['ref'];
		$side    = self::lead( $base, $version );
		$colors  = json_decode( (string) $version['colors'], true );
		$colors  = is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array();
		$asked   = null !== $color && in_array( $color, $colors, true );
		$color   = $asked ? (string) $color : ( $colors[0] ?? '' );
		$design  = json_decode( (string) $version['design'], true );
		$part    = ColorDesigns::part_of( is_array( $design ) ? $design : array(), $color );
		$model   = self::model_size( $base, $version );
		$all     = $this->variants( $product, $version, $base, $provider['variants'], '' === $model ? self::task_sizes( $base, $side ) : array( $model ), self::colors_of( $version, $part ) );
		// A colour asked for gets only its own variant: another colour's photos would be shown as its.
		$own = array_filter( $all, static fn( string $variant_color ): bool => $variant_color === $color );
		// Without a colour asked for, the first that has a variant (as before step 57.22).
		$variants = array_slice( array() === $own && ! $asked ? $all : $own, 0, 1, true );
		$sides    = $this->task_sides( $id, $side, $version, $base, $provider, $part, $model );

		if ( array() === $variants || array() === $sides ) {
			self::fail( PrintfulException::INVALID );
		}

		// The stg test of 2.22.0: a phone case's chosen photos as the styles of this model's variant.
		if ( '' !== $model && array() !== $provider['photos'] ) {
			$provider['photos'] = PrintfulCatalog::styles_for( $this->style_rows( $product ), $provider['photos'], array_map( 'intval', array_keys( $variants ) ) );
		}

		set_transient(
			self::PREVIEW . $id,
			array(
				'key'        => $this->api->create_mockup_task( self::task_v2( $product, array_keys( $variants ), $sides, $provider ) ),
				'variants'   => $variants,
				'photos'     => $provider['photos'],
				'placements' => array_column( $sides, 'placement', 'key' ),
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * A preview's state and, when it is done, its images as data URLs: the
	 * dashboard's CSP takes no other host. Each image is also the main image
	 * it would be (`choice`, step 57.22): a chosen photo's key is the stored
	 * one (`_photo-<style>`), else the side's.
	 *
	 * @param int $id Draft version.
	 * @return array{status: string, images: list<array{side: string, color: string, url: string, choice: string}>}
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function preview( int $id ): array {
		$map = get_transient( self::PREVIEW . $id );

		if ( ! is_array( $map ) || ! is_string( $map['key'] ?? null ) ) {
			return array(
				'status' => 'none',
				'images' => array(),
			);
		}

		$answer = self::answer_v2( $this->api->mockup_task( $map['key'] ) );
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'completed' !== $status ) {
			return array(
				'status' => 'failed' === $status ? 'failed' : 'pending',
				'images' => array(),
			);
		}

		$images = array();

		foreach ( self::in_order( self::mockup_urls( self::TASK_SIDE, is_array( $answer['mockups'] ?? null ) ? $answer['mockups'] : array(), $map ), is_array( $map['photos'] ?? null ) ? $map['photos'] : array() ) as $side => $colors ) {
			foreach ( $colors as $color => $url ) {
				$bytes = $this->api->download( $url );
				$info  = getimagesizefromstring( $bytes );

				if ( is_array( $info ) && in_array( $info['mime'], array( 'image/jpeg', 'image/png' ), true ) ) {
					$images[] = array(
						'side'   => (string) $side,
						'color'  => (string) $color,
						'url'    => 'data:' . $info['mime'] . ';base64,' . base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image for the dashboard's CSP.
						'choice' => (string) $side,
					);
				}
			}
		}

		return array(
			'status' => 'done',
			'images' => $images,
		);
	}

	/**
	 * Creates, polls and collects the version's tasks (the job); never throws.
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
			// Another run holds the version: look again a little later (review 30.15).
			$this->schedule( $id, self::POLL_DELAY );

			return;
		}

		try {
			$this->step( $id );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $id, $e->retry_after );
			} else {
				$this->failed( $id, $e->reason() );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The Printful mockups of a design failed.',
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
	 * One round: create the queued tasks, poll the pending ones.
	 *
	 * @param int $id Version.
	 * @throws PrintfulException When Printful refuses or fails.
	 * @throws DatabaseException When the designer's data cannot be read or stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function step( int $id ): void {
		$version  = $this->products->version( $id );
		$provider = null === $version ? null : $this->bases->provider( (int) $version['base_id'] );
		$base     = null === $version ? null : $this->bases->find( (int) $version['base_id'] );

		if ( null === $version || DesignerProductRepository::PENDING !== $version['status'] ) {
			// Withdrawn or decided meanwhile: nothing more to do.
			return;
		}

		if ( null === $provider || null === $base ) {
			$this->failed( $id, 'error' );

			return;
		}

		$product = (int) $provider['ref'];
		$all     = $this->tasks->for_version( $id );
		// Phase 89: the models' photos come after the colours' photos, a few at a time (Printful's rate limits).
		$colors_open = false;
		$models_open = 0;

		foreach ( $all as $task ) {
			$open = in_array( $task['status'], array( ProviderTaskRepository::QUEUED, ProviderTaskRepository::PENDING ), true );

			if ( null === self::task_model( $base, self::split_task( (string) $task['side'] )[0] ) ) {
				$colors_open = $colors_open || $open;
			} elseif ( ProviderTaskRepository::PENDING === $task['status'] ) {
				++$models_open;
			}
		}

		foreach ( $all as $task ) {
			$model = self::task_model( $base, self::split_task( (string) $task['side'] )[0] );

			if ( ProviderTaskRepository::QUEUED === $task['status'] ) {
				if ( null === $model ) {
					$this->create( $id, $product, $version, $base, $provider, $task );
				} elseif ( ! $colors_open && $models_open < self::MODELS_AT_ONCE ) {
					$this->create_model( $id, $product, $version, $base, $provider, $task, $model );
					++$models_open;
				}
			} elseif ( ProviderTaskRepository::PENDING === $task['status'] ) {
				$this->poll( $id, $task, $model );
			}
		}

		$states = array_column( $this->tasks->for_version( $id ), 'status' );

		if ( in_array( ProviderTaskRepository::QUEUED, $states, true ) || in_array( ProviderTaskRepository::PENDING, $states, true ) ) {
			$this->schedule( $id, self::POLL_DELAY );

			return;
		}

		if ( in_array( ProviderTaskRepository::FAILED, $states, true ) ) {
			$this->failed( $id, 'task' );

			return;
		}

		$this->products->set_mockup_state( $id, self::READY );
	}

	/**
	 * Creates the task of a side at Printful.
	 *
	 * @phpstan-param array{placements: array<string, string>, variants: array<string, array<string, string>>, photos: list<string>, stitches: list<string>, techniques: array<string, string>, options: array<mixed>} $provider
	 *
	 * @param int                  $id       Version.
	 * @param int                  $product  Printful product.
	 * @param array<string, mixed> $version  Version.
	 * @param BaseProduct          $base     Base product.
	 * @param array                $provider The base product's provider data.
	 * @param array<string, mixed> $task     Task row.
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function create( int $id, int $product, array $version, BaseProduct $base, array $provider, array $task ): void {
		$provider['options'] = self::with_stitch( $provider, $version );

		[ $side, $part ] = self::split_task( (string) $task['side'] );
		$model           = self::model_size( $base, $version );
		$variants        = $this->variants( $product, $version, $base, $provider['variants'], '' === $model ? self::task_sizes( $base, $side ) : array( $model ), self::colors_of( $version, $part ) );
		$sides           = $this->task_sides( $id, $side, $version, $base, $provider, $part, $model );

		// The chosen photos come from the group of the first chosen size only, so another group's never replace them.
		if ( self::grouped( $side ) && self::lead( $base, $version ) !== $side ) {
			$provider['photos'] = array();
		}

		if ( array() === $variants || array() === $sides ) {
			$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::FAILED, 'error' => 'no_variant' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

			return;
		}

		// The stg test of 2.22.0: a phone case's chosen photos as the styles of this model's variants.
		if ( '' !== $model && array() !== $provider['photos'] ) {
			$provider['photos'] = PrintfulCatalog::styles_for( $this->style_rows( $product ), $provider['photos'], array_map( 'intval', array_keys( $variants ) ) );
		}

		$api = 2;

		try {
			$key = $this->api->create_mockup_task( self::task_v2( $product, array_keys( $variants ), $sides, $provider ) );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				throw $e;
			}

			$api = 1;
			$key = $this->create_v1( $product, array_keys( $variants ), $sides, $provider );
		}

		$this->tasks->update(
			(int) $task['id'],
			array(
				'status'   => ProviderTaskRepository::PENDING,
				'task_key' => $key,
				'result'   => (string) wp_json_encode(
					array(
						'api'        => $api,
						'variants'   => $variants,
						'photos'     => $provider['photos'],
						'placements' => array_column( $sides, 'placement', 'key' ),
					)
				),
			)
		);
	}

	/**
	 * Phase 89 (ADR-153): the task of one phone model's photo: the model's
	 * variant of each colour of the task's design, every used side of the
	 * model in its frame, and the base product's first photo (its main
	 * image) as the model's own style. A task Printful refuses ends without
	 * the model's photo: the colours' photos are its variations' image.
	 *
	 * @phpstan-param array{placements: array<string, string>, variants: array<string, array<string, string>>, photos: list<string>, stitches: list<string>, techniques: array<string, string>, options: array<mixed>} $provider
	 *
	 * @param int                  $id       Version.
	 * @param int                  $product  Printful product.
	 * @param array<string, mixed> $version  Version.
	 * @param BaseProduct          $base     Base product.
	 * @param array                $provider The base product's provider data.
	 * @param array<string, mixed> $task     Task row.
	 * @param string               $model    The phone model (a size).
	 * @throws PrintfulException When Printful is rate limited or the catalog cannot be read.
	 */
	private function create_model( int $id, int $product, array $version, BaseProduct $base, array $provider, array $task, string $model ): void {
		$provider['options'] = self::with_stitch( $provider, $version );

		$part     = self::split_task( (string) $task['side'] )[1];
		$variants = $this->variants( $product, $version, $base, $provider['variants'], array( $model ), self::colors_of( $version, $part ) );
		$sizes    = array_column( array_map( static fn( BaseView $view ): array => array( $view->key, $view->sizes ), $base->views ), 1, 0 );
		$sides    = array_values(
			array_filter(
				$this->task_sides( $id, self::TASK_SIDE, $version, $base, $provider, $part, $model ),
				static fn( array $side ): bool => array() === ( $sizes[ $side['key'] ] ?? array() ) || in_array( $model, $sizes[ $side['key'] ], true )
			)
		);

		if ( array() === $variants || array() === $sides ) {
			$this->models_done( $id, $task, 'no_variant' );

			return;
		}

		$main               = array_slice( $provider['photos'], 0, 1 );
		$provider['photos'] = array() === $main ? array() : PrintfulCatalog::styles_for( $this->style_rows( $product ), $main, array_map( 'intval', array_keys( $variants ) ) );

		try {
			$key = $this->api->create_mockup_task( self::task_v2( $product, array_keys( $variants ), $sides, $provider ) );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				throw $e;
			}

			$this->models_done( $id, $task, $e->reason() );

			return;
		}

		$this->tasks->update(
			(int) $task['id'],
			array(
				'status'   => ProviderTaskRepository::PENDING,
				'task_key' => $key,
				'result'   => (string) wp_json_encode(
					array(
						'api'      => 2,
						'variants' => $variants,
						'photos'   => $provider['photos'],
					)
				),
			)
		);
	}

	/**
	 * Phase 89: a model's photo is done without being made (refused, failed
	 * or timed out); the version's mockups are ready without it.
	 *
	 * @param int                  $id     Version.
	 * @param array<string, mixed> $task   Task row.
	 * @param string               $reason Why.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function models_done( int $id, array $task, string $reason ): void {
		$this->tasks->update(
			(int) $task['id'],
			array(
				'status' => ProviderTaskRepository::DONE,
				'error'  => 'models: ' . mb_substr( $reason, 0, 60 ),
			)
		);
		$this->logger->warning(
			'Printful made the colours\' photos of a design, but not a model\'s photo.',
			array(
				'version_id' => $id,
				'task'       => (string) $task['side'],
				'reason'     => $reason,
			)
		);
	}

	/**
	 * A product's rows of mockup styles; none when Printful does not answer
	 * (the chosen styles are then sent as they are).
	 *
	 * @param int $product Printful product.
	 * @return array<mixed>
	 * @throws PrintfulException When Printful is rate limited.
	 */
	private function style_rows( int $product ): array {
		try {
			return PrintfulCatalog::style_rows( $this->api, $product );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				throw $e;
			}

			return array();
		}
	}

	/**
	 * The product options with the stitch colour the creator chose.
	 *
	 * @phpstan-param array{stitches: list<string>, options: array<mixed>} $provider
	 *
	 * @param array                $provider The base product's provider data.
	 * @param array<string, mixed> $version  Version.
	 * @return array<mixed>
	 */
	private static function with_stitch( array $provider, array $version ): array {
		$stitch  = SubmissionFiles::stitch( $version );
		$options = $provider['options'];

		if ( in_array( $stitch, $provider['stitches'], true ) ) {
			foreach ( $options as $index => $option ) {
				if ( is_array( $option ) && 'stitch_color' === ( $option['name'] ?? null ) ) {
					$options[ $index ]['value'] = $stitch;
				}
			}
		}

		return $options;
	}

	/**
	 * The sides of a task with their print files: every used side of a task
	 * of all sides, else the task's one.
	 *
	 * @phpstan-param array{placements: array<string, string>, techniques: array<string, string>} $provider
	 *
	 * @param int                  $id       Version.
	 * @param string               $side     The task's side.
	 * @param array<string, mixed> $version  Version.
	 * @param BaseProduct          $base     Base product.
	 * @param array                $provider The base product's provider data.
	 * @param string               $part     The design's id (ADR-096); SHARED for the shared design.
	 * @param string               $model    The phone model a model side's frame is cut for (phase 86); '' for none.
	 * @return list<array{key: string, placement: string, technique: string, url: string, width: int, height: int, position: array{width: float, height: float, top: float, left: float}}>
	 */
	private function task_sides( int $id, string $side, array $version, BaseProduct $base, array $provider, string $part = ColorDesigns::SHARED, string $model = '' ): array {
		$prints = SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null ) )[ $part ] ?? array();
		$used   = array_map( 'strval', array_keys( $prints ) );
		$sides  = array();
		$group  = self::grouped( $side ) ? (int) substr( $side, strlen( self::TASK_SIDE ) + 1 ) : -1;
		$sizes  = $group >= 0 ? ( self::size_groups( $base )[ $group ] ?? array() ) : array();

		foreach ( $base->views as $view ) {
			// A group's task takes its own sides, and the first group also the sides on every size.
			$wanted = self::TASK_SIDE === $side ? in_array( $view->key, $used, true ) : ( $group >= 0 ? in_array( $view->key, $used, true ) && ( $view->sizes === $sizes || ( array() === $view->sizes && 0 === $group ) ) : $view->key === $side );

			if ( ! $wanted || ! isset( $provider['placements'][ $view->key ] ) ) {
				continue;
			}

			[ $width, $height ] = $view->print_pixels();

			$model_side = '' !== $model && isset( $view->formats[ $model ] ) && ModelFrames::is_model_side( $view, $base->source );
			$file_w     = (int) ( $prints[ $view->key ]['width'] ?? 0 );
			$file_h     = (int) ( $prints[ $view->key ]['height'] ?? 0 );
			// A file drawn before the sides were merged is not in the side's shape: it is sent whole (SignedPrintFiles).
			$whole = $model_side && $file_w > 0 && $file_h > 0 && abs( ( $file_w / $file_h ) / ( $width / max( 1, $height ) ) - 1 ) > 0.01;
			// Phase 86 (ADR-150): a model side gives the variant its model's frame, in the model's print size.
			$frame = $model_side && ! $whole ? DesignerVersionFiles::frame_in( $view, $model, $version, ColorDesigns::SHARED === $part ? null : $part ) : null;

			if ( null !== $frame ) {
				$width  = max( 1, (int) round( $frame['width'] * $width ) );
				$height = max( 1, (int) round( $frame['height'] * $height ) );
			} elseif ( $whole ) {
				$width  = $file_w;
				$height = $file_h;
			}

			$sides[] = array(
				'key'       => $view->key,
				'placement' => $provider['placements'][ $view->key ],
				'technique' => $provider['techniques'][ $view->key ] ?? 'dtg',
				'url'       => SignedPrintFiles::url( $id, $view->key, null, $part, $model_side ? $model : '' ),
				'width'     => $width,
				'height'    => $height,
				'position'  => $model_side ? self::model_position( $view->formats[ $model ]['width_mm'], $view->formats[ $model ]['height_mm'], $width, $height ) : self::position( $view->width_mm, $view->height_mm, $width, $height ),
			);
		}

		return $sides;
	}

	/**
	 * A layer that fills a side, in inches, as Printful v2 takes it. The base
	 * product keeps Printful's print area in whole mm, rounded, so the area
	 * itself can be up to half a mm smaller, and Printful refuses a layer wider
	 * or taller than its area (stg 2026-12-17: 1.26" on a 1.2533" area). It
	 * also refuses a layer that does not have its file's shape (stg
	 * 2026-12-17: 189 × 77 px). The layer is therefore the file's shape, as
	 * large as fits the smallest area the mm can stand for, and centred in it.
	 *
	 * @param int $width_mm  The side's width in mm.
	 * @param int $height_mm The side's height in mm.
	 * @param int $width_px  The print file's width in px.
	 * @param int $height_px The print file's height in px.
	 * @return array{width: float, height: float, top: float, left: float}
	 */
	public static function position( int $width_mm, int $height_mm, int $width_px, int $height_px ): array {
		$down   = static fn( float $inches ): float => max( 0.0, floor( $inches * 10000 ) / 10000 );
		$area_w = max( 0.5, $width_mm - self::MM_ROUNDING ) / 25.4;
		$area_h = max( 0.5, $height_mm - self::MM_ROUNDING ) / 25.4;
		$shape  = max( 1, $width_px ) / max( 1, $height_px );
		$width  = max( 0.0001, $down( min( $area_w, $area_h * $shape ) ) );
		$height = max( 0.0001, $down( $width / $shape ) );

		return array(
			'width'  => $width,
			'height' => $height,
			'top'    => $down( ( $area_h - $height ) / 2 ),
			'left'   => $down( ( $area_w - $width ) / 2 ),
		);
	}

	/**
	 * A layer that fills a phone model's print area exactly, as Printful's
	 * own designer does (ADR-158): a model keeps its print size in tenths of
	 * a mm, and Printful's areas are in hundredths of an inch, so the exact
	 * area is known to the hundredth. The catalogue rounds it, though, and
	 * a mockup task checks the exact area (5.71" in the catalogue was
	 * 5.70667" when a MagSafe Tough Case was refused on live 2026-12-30), so
	 * the layer takes the least area that rounds to the catalogue's value.
	 * A file of another shape (drawn before the sides were merged) keeps its
	 * shape, centred in the area.
	 *
	 * @param float $width_mm  The model's print width in mm.
	 * @param float $height_mm The model's print height in mm.
	 * @param int   $width_px  The file's width in px.
	 * @param int   $height_px The file's height in px.
	 * @return array{width: float, height: float, top: float, left: float}
	 */
	public static function model_position( float $width_mm, float $height_mm, int $width_px, int $height_px ): array {
		$area_w = max( 0.01, round( $width_mm / 25.4, 2 ) - self::CATALOGUE_ROUNDING );
		$area_h = max( 0.01, round( $height_mm / 25.4, 2 ) - self::CATALOGUE_ROUNDING );
		$shape  = max( 1, $width_px ) / max( 1, $height_px );
		$fills  = abs( $shape / ( $area_w / $area_h ) - 1 ) <= self::SAME_SHAPE;
		$width  = $fills ? $area_w : floor( min( $area_w, $area_h * $shape ) * 10000 ) / 10000;
		$height = $fills ? $area_h : floor( $width / $shape * 10000 ) / 10000;

		return array(
			'width'  => $width,
			'height' => $height,
			'top'    => floor( ( $area_h - $height ) / 2 * 10000 ) / 10000,
			'left'   => floor( ( $area_w - $width ) / 2 * 10000 ) / 10000,
		);
	}

	/**
	 * The body of a v2 task. A layer's position is in inches.
	 *
	 * @phpstan-param array{photos: list<string>, options: array<mixed>} $provider
	 *
	 * @param int                                                                                                                                                                          $product  Printful product.
	 * @param int[]                                                                                                                                                                        $variants Variants.
	 * @param array<array{key: string, placement: string, technique: string, url: string, width: int, height: int, position: array{width: float, height: float, top: float, left: float}}> $sides    Sides.
	 * @param array                                                                                                                                                                        $provider The base product's provider data.
	 * @return array<string, mixed>
	 */
	private static function task_v2( int $product, array $variants, array $sides, array $provider ): array {
		$task = array(
			'source'              => 'catalog',
			'catalog_product_id'  => $product,
			'catalog_variant_ids' => array_values( array_map( 'intval', $variants ) ),
			'placements'          => array_map(
				static fn( array $side ): array => array(
					'placement' => $side['placement'],
					'technique' => $side['technique'],
					'layers'    => array(
						array(
							'type'     => 'file',
							'url'      => $side['url'],
							'position' => $side['position'],
						),
					),
				),
				$sides
			),
		);

		if ( array() !== $provider['photos'] ) {
			$task['mockup_style_ids'] = array_map( 'intval', $provider['photos'] );
		}

		if ( array() !== $provider['options'] ) {
			$task['product_options'] = $provider['options'];
		}

		// PNG: a photo without background where Printful has one, the same as the designer's own images (ADR-114).
		return array(
			'format'   => 'png',
			'products' => array( $task ),
		);
	}

	/**
	 * Creates a task through v1, the fallback.
	 *
	 * @phpstan-param array{options: array<mixed>} $provider
	 *
	 * @param int                                                                   $product  Printful product.
	 * @param int[]                                                                 $variants Variants.
	 * @param array<array{placement: string, url: string, width: int, height: int}> $sides    Sides.
	 * @param array                                                                 $provider The base product's provider data.
	 * @return string The task key.
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function create_v1( int $product, array $variants, array $sides, array $provider ): string {
		$body = array(
			'variant_ids' => array_values( array_map( 'intval', $variants ) ),
			'format'      => 'png',
			'files'       => array_map(
				static fn( array $side ): array => array(
					'placement' => $side['placement'],
					'image_url' => $side['url'],
					'position'  => array(
						'area_width'  => $side['width'],
						'area_height' => $side['height'],
						'width'       => $side['width'],
						'height'      => $side['height'],
						'top'         => 0,
						'left'        => 0,
					),
				),
				$sides
			),
		);

		foreach ( $provider['options'] as $option ) {
			if ( is_array( $option ) && is_string( $option['name'] ?? null ) ) {
				$body['product_options'][ $option['name'] ] = $option['value'] ?? '';
			}
		}

		$answer = $this->api->create_task( $product, $body );
		$key    = is_string( $answer['task_key'] ?? null ) ? $answer['task_key'] : '';

		if ( '' === $key ) {
			self::fail( PrintfulException::INVALID );
		}

		return $key;
	}

	/**
	 * Polls a task and stores its mockups when it is done.
	 *
	 * @param int                  $id    Version.
	 * @param array<string, mixed> $task  Task row.
	 * @param string|null          $model The phone model of a task of one model's photo (phase 89).
	 * @throws PrintfulException When Printful refuses or fails.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function poll( int $id, array $task, ?string $model = null ): void {
		$attempts = (int) $task['attempts'] + 1;
		$map      = json_decode( (string) $task['result'], true );
		$map      = is_array( $map ) ? $map : array();
		$answer   = 2 === ( $map['api'] ?? 1 ) ? self::answer_v2( $this->api->mockup_task( (string) $task['task_key'] ) ) : $this->api->task( (string) $task['task_key'] );
		$status   = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( null !== $model ) {
			$this->poll_model( $id, $task, $model, $answer, $map, $attempts );

			return;
		}

		if ( 'failed' === $status || ( is_string( $answer['error'] ?? null ) && '' !== $answer['error'] ) ) {
			$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::FAILED, 'attempts' => $attempts, 'error' => is_string( $answer['error'] ?? null ) ? $answer['error'] : 'failed' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

			return;
		}

		if ( 'completed' !== $status ) {
			$this->tasks->update( (int) $task['id'], self::MAX_POLLS <= $attempts ? array( 'status' => ProviderTaskRepository::FAILED, 'attempts' => $attempts, 'error' => 'timeout' ) : array( 'attempts' => $attempts ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

			return;
		}

		$side = self::split_task( (string) $task['side'] )[0];
		$this->store( $id, $side, self::mockup_urls( $side, is_array( $answer['mockups'] ?? null ) ? $answer['mockups'] : array(), $map ), is_array( $map['photos'] ?? null ) ? $map['photos'] : array() );
		$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::DONE, 'attempts' => $attempts ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * Phase 89 (ADR-153): a model's task once Printful answers: each
	 * colour's photo of the model goes to the version's files (`models`, by
	 * colour and size), the shop's image of the model's variations.
	 *
	 * @param int                  $id       Version.
	 * @param array<string, mixed> $task     Task row.
	 * @param string               $model    The phone model (a size).
	 * @param array<string, mixed> $answer   Printful's answer (answer_v2()).
	 * @param array<string, mixed> $map      What the task stored.
	 * @param int                  $attempts This poll's number.
	 * @throws PrintfulException When a photo cannot be downloaded.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When a photo is not a valid image.
	 */
	private function poll_model( int $id, array $task, string $model, array $answer, array $map, int $attempts ): void {
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'failed' === $status || ( is_string( $answer['error'] ?? null ) && '' !== $answer['error'] ) ) {
			$this->models_done( $id, $task, is_string( $answer['error'] ?? null ) && '' !== $answer['error'] ? $answer['error'] : 'failed' );

			return;
		}

		if ( 'completed' !== $status ) {
			if ( self::MAX_POLLS <= $attempts ) {
				$this->models_done( $id, $task, 'timeout' );
			} else {
				$this->tasks->update( (int) $task['id'], array( 'attempts' => $attempts ) );
			}

			return;
		}

		$stored = array();
		$done   = false;

		try {
			foreach ( self::model_urls( is_array( $answer['mockups'] ?? null ) ? $answer['mockups'] : array(), $map ) as $color => $url ) {
				$stored[ $color ] = $this->download( $url );
			}

			$done = true;
		} finally {
			// Files stored before a failure are never referenced: delete them.
			if ( ! $done ) {
				foreach ( array_filter( array_column( $stored, 'file' ), 'is_string' ) as $name ) {
					$this->files->delete( $name );
				}
			}
		}

		$version  = $this->products->version( $id );
		$files    = SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null );
		$replaced = array();

		foreach ( $stored as $color => $file ) {
			$replaced[]                          = $files['models'][ $color ][ $model ]['file'] ?? null;
			$files['models'][ $color ][ $model ] = $file;
		}

		if ( array() !== $stored && ! $this->products->set_pending_files( $id, (string) wp_json_encode( $files ) ) ) {
			// Decided meanwhile: nothing is kept.
			$replaced = array_column( $stored, 'file' );
		}

		foreach ( array_filter( $replaced, 'is_string' ) as $name ) {
			$this->files->delete( $name );
		}

		$this->tasks->update( (int) $task['id'], array( 'status' => ProviderTaskRepository::DONE, 'attempts' => $attempts ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * Phase 89: each colour's photo of a model's task: the one of the
	 * model's main style, else Printful's first.
	 *
	 * @param array<mixed>         $mockups Printful's mockups (answer_v2()).
	 * @param array<string, mixed> $map     What the task stored (`variants`, `photos`).
	 * @return array<string, string> URL by colour key.
	 */
	public static function model_urls( array $mockups, array $map ): array {
		$colors = is_array( $map['variants'] ?? null ) ? $map['variants'] : array();
		$styles = is_array( $map['photos'] ?? null ) ? array_map( 'strval', $map['photos'] ) : array();
		$first  = array();
		$styled = array();

		foreach ( $mockups as $mockup ) {
			$url = is_array( $mockup ) && is_string( $mockup['mockup_url'] ?? null ) ? $mockup['mockup_url'] : '';

			if ( '' === $url ) {
				continue;
			}

			$style = is_scalar( $mockup['style_id'] ?? null ) ? (string) $mockup['style_id'] : '';

			foreach ( is_array( $mockup['variant_ids'] ?? null ) ? $mockup['variant_ids'] : array() as $variant ) {
				$color = $colors[ (string) $variant ] ?? null;

				if ( ! is_string( $color ) ) {
					continue;
				}

				$first[ $color ] ??= $url;

				if ( '' !== $style && in_array( $style, $styles, true ) ) {
					$styled[ $color ] ??= $url;
				}
			}
		}

		return $styled + $first;
	}

	/**
	 * A v2 task in v1's shape: one mockup per photo with its variant.
	 *
	 * @param array<mixed> $task v2 task.
	 * @return array<string, mixed>
	 */
	public static function answer_v2( array $task ): array {
		$mockups = array();

		foreach ( is_array( $task['catalog_variant_mockups'] ?? null ) ? $task['catalog_variant_mockups'] : array() as $row ) {
			foreach ( is_array( $row ) && is_array( $row['mockups'] ?? null ) ? $row['mockups'] : array() as $mockup ) {
				if ( is_array( $mockup ) ) {
					$mockup['variant_ids'] = array( $row['catalog_variant_id'] ?? 0 );
					$mockups[]             = $mockup;
				}
			}
		}

		$reason = is_array( $task['failure_reasons'] ?? null ) && is_array( $task['failure_reasons'][0] ?? null ) ? ( $task['failure_reasons'][0]['detail'] ?? 'failed' ) : '';

		return array(
			'status'  => $task['status'] ?? '',
			'error'   => is_string( $reason ) ? mb_substr( $reason, 0, 300 ) : 'failed',
			'mockups' => $mockups,
		);
	}

	/**
	 * The URL of the first photo of each side and colour. A chosen style's
	 * photo has its own key; else a task of all sides gives a photo to the
	 * sides of its placement (v1 knows no styles), and any other task has one
	 * side.
	 *
	 * @param string               $side    The task's side.
	 * @param array<mixed>         $mockups Printful's mockups.
	 * @param array<string, mixed> $map     What the task stored.
	 * @return array<string, array<string, string>>
	 */
	private static function mockup_urls( string $side, array $mockups, array $map ): array {
		$colors     = is_array( $map['variants'] ?? null ) ? $map['variants'] : array();
		$photos     = is_array( $map['photos'] ?? null ) ? array_map( 'strval', $map['photos'] ) : array();
		$placements = is_array( $map['placements'] ?? null ) ? $map['placements'] : array();
		$urls       = array();

		foreach ( $mockups as $mockup ) {
			if ( ! is_array( $mockup ) ) {
				continue;
			}

			$url = is_string( $mockup['mockup_url'] ?? null ) ? $mockup['mockup_url'] : ( is_array( $mockup['extra'][0] ?? null ) && is_string( $mockup['extra'][0]['url'] ?? null ) ? $mockup['extra'][0]['url'] : '' );

			$style = is_scalar( $mockup['style_id'] ?? null ) ? (string) $mockup['style_id'] : '';

			if ( in_array( $style, $photos, true ) ) {
				$sides = array( SubmissionFiles::PHOTO . $style );
			} elseif ( '' !== $style && array() !== $photos ) {
				// Printful adds styles nobody asked for (a real answer, 2026-10-31).
				continue;
			} elseif ( self::TASK_SIDE === $side || self::grouped( $side ) ) {
				$sides = array_keys( $placements, (string) ( $mockup['placement'] ?? '' ), true );
			} else {
				$sides = array( $side );
			}

			foreach ( is_array( $mockup['variant_ids'] ?? null ) ? $mockup['variant_ids'] : array() as $variant ) {
				$color = $colors[ (string) $variant ] ?? null;

				foreach ( '' !== $url && is_string( $color ) ? $sides : array() as $key ) {
					$urls[ (string) $key ][ $color ] ??= $url;
				}
			}
		}

		return $urls;
	}

	/**
	 * Downloads the mockups and puts them in place of the browser's.
	 *
	 * @param int                                  $id     Version.
	 * @param string                               $task   The task's side.
	 * @param array<string, array<string, string>> $urls   URL by side and colour.
	 * @param array<mixed>                         $photos The base product's photos in their order.
	 * @throws PrintfulException When a mockup cannot be downloaded.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When a mockup is not a valid image.
	 */
	private function store( int $id, string $task, array $urls, array $photos ): void {
		$stored = array();
		$names  = array();
		$done   = false;

		try {
			foreach ( $urls as $side => $colors ) {
				foreach ( $colors as $color => $url ) {
					$stored[ $side ][ $color ] = $this->download( $url );
					$names[]                   = $stored[ $side ][ $color ]['file'] ?? null;
				}
			}
			$done = true;
		} finally {
			// Files stored before a failure are never referenced: delete them (review 30.15).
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

		// A colour with chosen photos shows only them. Other size groups' sides keep theirs: they are
		// their sizes' images, made by their own tasks (30.15 review).
		$others = $this->other_groups( $version, $task );

		foreach ( $stored as $side => $colors ) {
			foreach ( str_starts_with( (string) $side, SubmissionFiles::PHOTO ) ? array_keys( $colors ) : array() as $color ) {
				foreach ( $files['mockups'] as $key => $by_color ) {
					if ( ! str_starts_with( (string) $key, SubmissionFiles::PHOTO ) && isset( $by_color[ $color ] ) && ! in_array( (string) $key, $others, true ) ) {
						$replaced[] = $by_color[ $color ]['file'] ?? null;
						unset( $files['mockups'][ $key ][ $color ] );
					}
				}
			}
		}

		$files['mockups'] = self::in_order( array_filter( $files['mockups'] ), $photos );

		if ( ! $this->products->set_pending_files( $id, (string) wp_json_encode( $files ) ) ) {
			$replaced = $names;
		}

		foreach ( array_filter( $replaced, 'is_string' ) as $name ) {
			$this->files->delete( $name );
		}
	}

	/**
	 * The sides of the size groups other than a group task's own.
	 *
	 * @param array<string, mixed>|null $version Version.
	 * @param string                    $task    The task's side.
	 * @return list<string>
	 * @throws DatabaseException When the base product cannot be read.
	 */
	private function other_groups( ?array $version, string $task ): array {
		$base = self::grouped( $task ) && null !== $version ? $this->bases->find( (int) $version['base_id'] ) : null;

		if ( null === $base ) {
			return array();
		}

		$sizes = self::task_sizes( $base, $task );
		$keys  = array();

		foreach ( $base->views as $view ) {
			if ( array() !== $view->sizes && $view->sizes !== $sizes ) {
				$keys[] = $view->key;
			}
		}

		return $keys;
	}

	/**
	 * The mockups with the chosen photos first, in the base product's order:
	 * the shop shows them in this order.
	 *
	 * @template T
	 *
	 * @param array<string, T> $mockups Mockups by side.
	 * @param array<mixed>     $photos  Mockup styles, first the main image.
	 * @return array<string, T>
	 */
	private static function in_order( array $mockups, array $photos ): array {
		$first = array();

		foreach ( $photos as $photo ) {
			$key = SubmissionFiles::PHOTO . ( is_scalar( $photo ) ? (string) $photo : '' );

			if ( isset( $mockups[ $key ] ) && ! isset( $first[ $key ] ) ) {
				$first[ $key ] = $mockups[ $key ];
			}
		}

		return $first + $mockups;
	}

	/**
	 * A mockup as a stored designer file.
	 *
	 * @param string $url Printful's URL.
	 * @return array<string, mixed>
	 * @throws PrintfulException When it cannot be downloaded.
	 * @throws DesignerException When it is not a valid image.
	 */
	private function download( string $url ): array {
		$body = $this->api->download( $url );
		$path = DesignerFiles::temporary_path( 'merchboard-mockup' );

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the download.
			self::fail( PrintfulException::INVALID );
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
	 * One Printful variant per chosen colour (the first chosen size it has):
	 * colour key by variant id. From the catalog import's variant map (review
	 * 30.15), else from the catalog by the colours' names.
	 *
	 * @param int                                  $product Printful product.
	 * @param array<string, mixed>                 $version Version.
	 * @param BaseProduct                          $base    Base product.
	 * @param array<string, array<string, string>> $known   Variant by colour key and size.
	 * @param list<string>|null                    $only    The sizes a task keeps to; null for any.
	 * @param list<string>|null                    $colors  The colours of the task's design (ADR-096); null for every chosen colour.
	 * @return array<int, string>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function variants( int $product, array $version, BaseProduct $base, array $known = array(), ?array $only = null, ?array $colors = null ): array {
		$chosen = $colors ?? json_decode( (string) $version['colors'], true );
		$sizes  = json_decode( (string) $version['sizes'], true );
		$sizes  = null === $only || ! is_array( $sizes ) ? $sizes : array_values( array_intersect( $sizes, $only ) );
		$map    = array();

		if ( array() !== $known ) {
			foreach ( is_array( $chosen ) ? $chosen : array() as $key ) {
				foreach ( is_array( $sizes ) ? $sizes : array() as $size ) {
					$variant = $known[ (string) $key ][ (string) $size ] ?? null;

					if ( null !== $variant && ! in_array( (string) $key, $map, true ) ) {
						$map[ (int) $variant ] = (string) $key;
					}
				}
			}

			unset( $map[0] );

			return $map;
		}

		$names    = array_column( $base->colors, 'name', 'key' );
		$catalog  = $this->api->product( $product );
		$variants = is_array( $catalog['variants'] ?? null ) ? $catalog['variants'] : array();
		$map      = array();

		foreach ( is_array( $chosen ) ? $chosen : array() as $key ) {
			$name = $names[ $key ] ?? null;

			foreach ( is_array( $sizes ) ? $sizes : array() as $size ) {
				foreach ( $variants as $variant ) {
					if ( is_array( $variant ) && ( $variant['color'] ?? null ) === $name && ( $variant['size'] ?? null ) === $size && ! in_array( $key, $map, true ) ) {
						$map[ (int) ( $variant['id'] ?? 0 ) ] = (string) $key;
					}
				}
			}
		}

		unset( $map[0] );

		return $map;
	}

	/**
	 * Marks the mockups failed and tells the administrator once.
	 *
	 * @param int    $id     Version.
	 * @param string $reason Reason.
	 */
	private function failed( int $id, string $reason ): void {
		try {
			$this->products->set_mockup_state( $id, self::FAILED );
			// The job stops here: its open tasks are closed, so the mockups can be made again at once (phase 64 review).
			$this->tasks->fail_open( $id );
			$version = $this->products->version( $id );
		} catch ( Throwable ) {
			return;
		}

		$this->logger->warning(
			'Printful could not make the mockups of a design; the creator\'s mockups stay.',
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
					'title'  => (string) $version['title'],
					'reason' => $reason,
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

		$this->logger->warning( 'The Printful mockups of a design could not be queued.', array( 'version_id' => $id ) );

		return false;
	}
	/**
	 * Fails with a reason.
	 *
	 * @param string $reason PrintfulException reason.
	 * @throws PrintfulException Always.
	 */
	private static function fail( string $reason ): never {
		throw new PrintfulException( $reason );
	}
}
