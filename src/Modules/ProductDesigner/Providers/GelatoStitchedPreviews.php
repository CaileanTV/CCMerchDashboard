<?php
/**
 * Gelato's stitched images of an embroidered design, through a draft order.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\ColorDesigns;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerStitchedPhotos;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-128: Gelato draws its stitched images of an embroidery only for an
 * order. A draft order (GelatoApi::create_draft(), always to CCMerch's own
 * address and never confirmed) holds one item per chosen colour and used
 * side: the colour's catalog product (the first chosen size it has) with the
 * side's print file as a signed URL under the template's print area (e.g.
 * `front-embroidery`). Gelato fetches the file and draws, per item, the
 * product with the stitched embroidery (`preview_default`) and the stitched
 * embroidery alone (`preview_flat`), in about two minutes (checked on
 * 2026-12-07).
 *
 * ADR-134: a design whose used sides are all embroidered is supported, also
 * on several sides. Gelato's product image always shows the product from
 * the front (checked on the cap 2026-12-08: back, left and right gave the
 * same blank cap, and an item with every side's file gave the front only
 * and an empty flat image). So each side is an item of its own; every side
 * gets its stitched embroidery as its close-up, and only the base's first
 * side (the front) gets the product image. Print and embroidery together are
 * not supported. The callers keep the draft's id, ask for the images, store
 * them and always delete the draft. A draft that cannot be deleted is kept
 * in an option and tried again in the background (CLEANUP_HOOK), only while
 * Gelato still has it as a draft.
 */
final class GelatoStitchedPreviews {

	/**
	 * The value of a stored file's `by` field for Gelato's stitched image.
	 */
	public const BY = 'gelato';

	/**
	 * The job that deletes drafts that could not be deleted at once.
	 */
	public const CLEANUP_HOOK = 'merchboard_designer_gelato_drafts';

	/**
	 * The job that deletes one draft later (review 69.3): a designer
	 * preview nobody looks at any more.
	 */
	public const DELETE_HOOK = 'merchboard_designer_gelato_draft';

	/**
	 * Drafts still to be deleted: order id → attempts.
	 */
	public const DRAFTS_OPTION = 'merchboard_designer_gelato_drafts';

	private const MAIN = 'preview_default';

	private const FLAT = 'preview_flat';

	private const CLEANUP_TRIES = 5;

	private const CLEANUP_DELAY = 600;

	/** A draft's items that get the time of a small draft (polls()). */
	private const ITEMS_PER_WAIT = 4;

	/** The most a large draft's time is multiplied by (polls()). */
	private const WAIT_FACTOR = 6;

	/**
	 * Constructor.
	 *
	 * @param GelatoApi             $api    Gelato.
	 * @param BaseProductRepository $bases  Base products.
	 * @param DesignerFiles         $files  Private files (downloads).
	 * @param JobQueue              $queue  Background jobs.
	 * @param Logger                $logger Logger.
	 */
	public function __construct(
		private GelatoApi $api,
		private BaseProductRepository $bases,
		private DesignerFiles $files,
		private JobQueue $queue,
		private Logger $logger
	) {
	}

	/**
	 * Whether stitched images may be fetched: Gelato on and set up, and the
	 * switch on.
	 */
	public function available(): bool {
		return Settings::gelato_stitched() && $this->api->available();
	}

	/**
	 * The sides a version uses, in the base product's order, when a draft can
	 * show them: every used side is embroidered, without formats or side
	 * colours. Empty when it cannot.
	 *
	 * @param array<string, mixed> $version Version row.
	 * @param BaseProduct          $base    Its base product.
	 * @return list<string>
	 */
	public static function sides( array $version, BaseProduct $base ): array {
		if ( GelatoCatalog::SOURCE !== $base->source ) {
			return array();
		}

		$used = array();

		foreach ( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null ) ) as $sides ) {
			foreach ( array_keys( $sides ) as $side ) {
				$used[ (string) $side ] = true;
			}
		}

		$sides = array();

		foreach ( $base->views as $view ) {
			if ( ! isset( $used[ $view->key ] ) ) {
				continue;
			}

			if ( ! $base->stitched( $view ) || array() !== $view->formats || array() !== $view->colors ) {
				return array();
			}

			$sides[] = $view->key;
			unset( $used[ $view->key ] );
		}

		return array() === $used ? $sides : array();
	}

	/**
	 * The side Gelato's product image shows: the base product's first.
	 *
	 * @param BaseProduct $base Base product.
	 */
	public static function front( BaseProduct $base ): string {
		return isset( $base->views[0] ) ? $base->views[0]->key : '';
	}

	/**
	 * Each item's side: the stored map, or `$only` for an item without one
	 * (a draft made by 2.13, of one side).
	 *
	 * @param array<string, string> $colors Colour key by item reference.
	 * @param mixed                 $stored Side by item reference, as stored.
	 * @param string                $only   The side of an item without one.
	 * @return array<string, string>
	 */
	public static function item_sides( array $colors, mixed $stored, string $only ): array {
		$sides = array();

		foreach ( array_keys( $colors ) as $ref ) {
			$side                   = is_array( $stored ) ? ( $stored[ $ref ] ?? null ) : null;
			$sides[ (string) $ref ] = is_string( $side ) && '' !== $side ? $side : $only;
		}

		return $sides;
	}

	/**
	 * How many times a draft is looked at before it is given up: Gelato
	 * draws every item, so a draft of many colours and sides is given more
	 * time, at most WAIT_FACTOR times as much (review 76).
	 *
	 * @param int $polls The limit of a draft of few items.
	 * @param int $items The draft's items.
	 */
	public static function polls( int $polls, int $items ): int {
		return $polls * max( 1, min( self::WAIT_FACTOR, (int) ceil( $items / self::ITEMS_PER_WAIT ) ) );
	}

	/**
	 * Makes the draft: one item per chosen colour and side.
	 *
	 * @phpstan-param list<string> $sides
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $version    Version row.
	 * @param BaseProduct          $base       Its base product.
	 * @param string[]             $sides      The embroidered sides (sides()).
	 * @return array{order: string, colors: array<string, string>, sides: array<string, string>} The draft's id and the colour key and side of each item.
	 * @throws GelatoException When Gelato refuses or fails, or nothing can be sent (a DatabaseException when the base product cannot be read).
	 */
	public function start( int $version_id, array $version, BaseProduct $base, array $sides ): array {
		$provider = $this->bases->provider( (int) $base->id );
		$areas    = array();
		$template = null;

		foreach ( $sides as $side ) {
			$placement = $provider['placements'][ $side ] ?? '';

			if ( null === $provider || '' === $placement ) {
				throw new GelatoException( GelatoException::INVALID );
			}

			// The template is read once for every side (review 76).
			$template     ??= $this->api->template( $provider['ref'] );
			$areas[ $side ] = self::print_area( $template, $placement );
		}

		if ( null === $provider || array() === $areas ) {
			throw new GelatoException( GelatoException::INVALID );
		}

		$design = json_decode( (string) ( $version['design'] ?? '' ), true );
		$design = is_array( $design ) ? $design : array();
		$colors = json_decode( (string) ( $version['colors'] ?? '' ), true );
		$sizes  = json_decode( (string) ( $version['sizes'] ?? '' ), true );
		$prints = SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null ) );
		$items  = array();
		$refs   = array();
		$on     = array();

		foreach ( is_array( $colors ) ? array_map( 'strval', $colors ) : array() as $color ) {
			$uid = null;

			foreach ( is_array( $sizes ) ? $sizes : array() as $size ) {
				if ( isset( $provider['uids'][ $color ][ (string) $size ] ) ) {
					$uid = $provider['uids'][ $color ][ (string) $size ];
					break;
				}
			}

			$part = ColorDesigns::part_of( $design, $color );

			foreach ( $areas as $side => $area ) {
				if ( null === $uid || ! isset( $prints[ $part ][ $side ] ) ) {
					continue;
				}

				$ref          = 'c' . ( count( $items ) + 1 );
				$refs[ $ref ] = $color;
				$on[ $ref ]   = $side;
				$items[]      = array(
					'ref'   => $ref,
					'uid'   => $uid,
					'files' => array(
						array(
							'type' => $area,
							'url'  => SignedPrintFiles::url( $version_id, $side, null, $part ),
						),
					),
				);
			}
		}

		if ( array() === $items ) {
			throw new GelatoException( GelatoException::INVALID );
		}

		$order = $this->api->create_draft( 'merchboard-' . $version_id . '-' . time(), $items );

		return array(
			'order'  => (string) $order['id'],
			'colors' => $refs,
			'sides'  => $on,
		);
	}

	/**
	 * The image URLs of each colour and side, once every item has them; null
	 * while Gelato is still drawing. Only the front's items need Gelato's
	 * product image (the other sides' is thrown away, ADR-134), so `main`
	 * is empty on another side without one.
	 *
	 * @param string                $order_id The draft.
	 * @param array<string, string> $colors   Colour key by item reference (start()).
	 * @param array<string, string> $sides    Side by item reference (item_sides()).
	 * @param string                $front    The side whose product image is used (front()).
	 * @return array<string, array<string, array{main: string, flat: string}>>|null
	 * @throws GelatoException When Gelato refuses or fails, or the order is no draft.
	 */
	public function previews( string $order_id, array $colors, array $sides, string $front ): ?array {
		$order = $this->api->order( $order_id );

		if ( GelatoApi::DRAFT !== ( $order['orderType'] ?? null ) ) {
			throw new GelatoException( GelatoException::FAILED, 0, 'GET order.gelatoapis.com/v4/orders', 'not a draft' );
		}

		$found = array();

		foreach ( is_array( $order['items'] ?? null ) ? $order['items'] : array() as $item ) {
			$ref   = is_array( $item ) && is_string( $item['itemReferenceId'] ?? null ) ? $item['itemReferenceId'] : '';
			$color = $colors[ $ref ] ?? null;
			$side  = $sides[ $ref ] ?? null;
			$urls  = array();

			foreach ( null !== $color && is_array( $item['previews'] ?? null ) ? $item['previews'] : array() as $preview ) {
				if ( is_array( $preview ) && is_string( $preview['type'] ?? null ) && is_string( $preview['url'] ?? null ) && '' !== $preview['url'] ) {
					$urls[ $preview['type'] ] = $preview['url'];
				}
			}

			if ( null !== $color && null !== $side && isset( $urls[ self::FLAT ] ) && ( $front !== $side || isset( $urls[ self::MAIN ] ) ) ) {
				$found[ $ref ] = array( $color, $side, $urls[ self::MAIN ] ?? '', $urls[ self::FLAT ] );
			}
		}

		if ( array() === $found || count( $found ) !== count( $colors ) ) {
			return null;
		}

		$by = array();

		foreach ( $found as [ $color, $side, $main, $flat ] ) {
			$by[ $color ][ $side ] = array(
				'main' => $main,
				'flat' => $flat,
			);
		}

		return $by;
	}

	/**
	 * Downloads one side's images of each colour as private files marked
	 * `by: gelato`: the stitched embroidery alone as the side's square
	 * close-up (at most SubmissionFiles::CLOSE_SIZE), and on the front()
	 * side the product image at the side's mockup size. A failure deletes
	 * what was stored.
	 *
	 * @param array<string, array<string, array{main: string, flat: string}>> $urls Image URLs by colour key and side (previews()).
	 * @param BaseProduct                                                     $base The base product.
	 * @param string                                                          $side The side.
	 * @return array<string, array<string, array<string, mixed>>> Stored files by mockup key (the side, `_close-<side>`) and colour key.
	 * @throws DesignerException When an image is not valid or the side unknown (a GelatoException when an image cannot be downloaded).
	 */
	public function store( array $urls, BaseProduct $base, string $side ): array {
		$view = null;

		foreach ( $base->views as $candidate ) {
			if ( $candidate->key === $side ) {
				$view = $candidate;
			}
		}

		if ( null === $view ) {
			throw new DesignerException( DesignerException::SUBMISSION_FILE );
		}

		$close  = SubmissionFiles::CLOSE . $side;
		$main   = self::front( $base ) === $side;
		$stored = array();
		$done   = false;

		try {
			foreach ( $urls as $color => $by_side ) {
				if ( ! isset( $by_side[ $side ] ) ) {
					continue;
				}

				if ( $main ) {
					$image                     = $this->download( $by_side[ $side ]['main'] );
					$stored[ $side ][ $color ] = $image;
					$stored[ $side ][ $color ] = $this->files->fit( $image, $view->mockup_size() ) + array( DesignerStitchedPhotos::BY => self::BY );
				}

				$flat                       = $this->download( $by_side[ $side ]['flat'] );
				$stored[ $close ][ $color ] = $flat;
				$square                     = min( $flat['width'], $flat['height'], SubmissionFiles::CLOSE_SIZE );
				$stored[ $close ][ $color ] = $this->files->fit( $flat, array( $square, $square ) ) + array( DesignerStitchedPhotos::BY => self::BY );
			}

			$done = true;
		} finally {
			if ( ! $done ) {
				self::forget( $this->files, $stored );
			}
		}

		return $stored;
	}

	/**
	 * Deletes stored files (store()'s).
	 *
	 * @param DesignerFiles                                      $files  Private files.
	 * @param array<string, array<string, array<string, mixed>>> $stored Stored files by mockup key and colour key.
	 */
	public static function forget( DesignerFiles $files, array $stored ): void {
		foreach ( $stored as $by_color ) {
			foreach ( $by_color as $file ) {
				if ( is_string( $file['file'] ?? null ) ) {
					$files->delete( $file['file'] );
				}
			}
		}
	}

	/**
	 * Deletes the draft. When Gelato cannot be reached it is kept and tried
	 * again in the background. Never throws.
	 *
	 * @param string $order_id The draft.
	 */
	public function delete( string $order_id ): void {
		try {
			$this->api->delete_draft( $order_id );

			return;
		} catch ( Throwable $e ) {
			$this->logger->warning(
				'A Gelato draft could not be deleted; it is tried again later.',
				array(
					'order_id' => $order_id,
					'reason'   => $e instanceof GelatoException ? $e->reason() : get_class( $e ),
				)
			);
		}

		$drafts = self::drafts();

		$drafts[ $order_id ] = $drafts[ $order_id ] ?? 0;
		update_option( self::DRAFTS_OPTION, $drafts, false );
		$this->queue->enqueue( self::CLEANUP_HOOK, array(), self::CLEANUP_DELAY );
	}

	/**
	 * Deletes a draft later, whatever happens to whoever made it; a draft
	 * already deleted counts as deleted. Never throws.
	 *
	 * @param string $order_id The draft.
	 * @param int    $delay    Seconds.
	 */
	public function delete_later( string $order_id, int $delay ): void {
		if ( ! $this->queue->enqueue( self::DELETE_HOOK, array( $order_id ), $delay ) ) {
			$this->logger->warning( 'The deletion of a Gelato draft could not be queued.', array( 'order_id' => $order_id ) );
		}
	}

	/**
	 * The job of delete_later(); never throws.
	 *
	 * @param mixed $order_id The draft.
	 */
	public function delete_job( mixed $order_id ): void {
		if ( is_string( $order_id ) && 1 === preg_match( '/^[A-Za-z0-9-]{1,100}$/', $order_id ) ) {
			$this->delete( $order_id );
		}
	}

	/**
	 * The background job: deletes the kept drafts. One Gelato no longer has
	 * as a draft, or that failed CLEANUP_TRIES times, is given up and logged.
	 * Never throws.
	 */
	public function cleanup(): void {
		$drafts = self::drafts();

		foreach ( $drafts as $order_id => $tries ) {
			try {
				$this->api->delete_draft( $order_id );
				unset( $drafts[ $order_id ] );
				continue;
			} catch ( GelatoException $e ) {
				$given_up = GelatoException::INVALID === $e->reason() || $tries + 1 >= self::CLEANUP_TRIES;
			} catch ( Throwable ) {
				$given_up = $tries + 1 >= self::CLEANUP_TRIES;
			}

			if ( $given_up ) {
				$this->logger->error( 'A Gelato draft could not be deleted; delete it in Gelato\'s dashboard.', array( 'order_id' => $order_id ) );
				unset( $drafts[ $order_id ] );
			} else {
				$drafts[ $order_id ] = $tries + 1;
			}
		}

		if ( array() === $drafts ) {
			delete_option( self::DRAFTS_OPTION );

			return;
		}

		update_option( self::DRAFTS_OPTION, $drafts, false );
		$this->queue->enqueue( self::CLEANUP_HOOK, array(), self::CLEANUP_DELAY );
	}

	/**
	 * The kept drafts: order id → attempts.
	 *
	 * @return array<string, int>
	 */
	private static function drafts(): array {
		$stored = get_option( self::DRAFTS_OPTION, array() );
		$drafts = array();

		foreach ( is_array( $stored ) ? $stored : array() as $order_id => $tries ) {
			if ( is_string( $order_id ) && 1 === preg_match( '/^[A-Za-z0-9-]{1,100}$/', $order_id ) ) {
				$drafts[ $order_id ] = is_int( $tries ) ? $tries : 0;
			}
		}

		return $drafts;
	}

	/**
	 * The print area of a template's image placeholder (e.g. `front-embroidery`).
	 *
	 * @param array<string, mixed> $template  The template (GelatoApi::template()).
	 * @param string               $placement Placeholder name.
	 * @throws GelatoException When the template has no such placeholder.
	 */
	private static function print_area( array $template, string $placement ): string {
		foreach ( GelatoCatalog::variants( $template ) as $variant ) {
			foreach ( is_array( $variant['imagePlaceholders'] ?? null ) ? $variant['imagePlaceholders'] : array() as $placeholder ) {
				if ( is_array( $placeholder ) && ( $placeholder['name'] ?? null ) === $placement && is_string( $placeholder['printArea'] ?? null ) && '' !== $placeholder['printArea'] ) {
					return $placeholder['printArea'];
				}
			}
		}

		throw new GelatoException( GelatoException::INVALID );
	}

	/**
	 * An image as a stored designer file.
	 *
	 * @param string $url Gelato's URL.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}
	 * @throws GelatoException When it cannot be downloaded (a DesignerException when it is not a valid image).
	 */
	private function download( string $url ): array {
		$body = $this->api->download( $url );
		$path = DesignerFiles::temporary_path( 'merchboard-stitched' );

		if ( false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the download.
			throw new GelatoException( GelatoException::INVALID );
		}

		$type = wp_getimagesize( $path );
		$name = is_array( $type ) && IMAGETYPE_PNG === $type[2] ? 'stitched.png' : 'stitched.jpg';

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
}
