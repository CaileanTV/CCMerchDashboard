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
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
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
 * address and never confirmed) holds one item per chosen colour: the
 * colour's catalog product (the first chosen size it has) with the side's
 * print file as a signed URL under the template's print area (e.g.
 * `front-embroidery`). Gelato fetches the file and draws, per item, the
 * product with the stitched embroidery (`preview_default`) and the stitched
 * embroidery alone (`preview_flat`), in about two minutes (checked on
 * 2026-12-07).
 *
 * Only a Gelato design whose one used side is embroidered is supported: what
 * Gelato returns for more sides, or for print and embroidery together, has
 * not been seen. The callers keep the draft's id, ask for the images, store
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
	 * The one embroidered side a version uses, when a draft can show it.
	 *
	 * @param array<string, mixed> $version Version row.
	 * @param BaseProduct          $base    Its base product.
	 */
	public static function side( array $version, BaseProduct $base ): ?string {
		if ( GelatoCatalog::SOURCE !== $base->source ) {
			return null;
		}

		$used = array();

		foreach ( SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null ) ) as $sides ) {
			foreach ( array_keys( $sides ) as $side ) {
				$used[ (string) $side ] = true;
			}
		}

		if ( 1 !== count( $used ) ) {
			return null;
		}

		$side = (string) array_key_first( $used );

		foreach ( $base->views as $view ) {
			if ( $view->key === $side ) {
				return $base->stitched( $view ) && array() === $view->formats && array() === $view->colors ? $side : null;
			}
		}

		return null;
	}

	/**
	 * Makes the draft: one item per chosen colour.
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $version    Version row.
	 * @param BaseProduct          $base       Its base product.
	 * @param string               $side       The embroidered side (side()).
	 * @return array{order: string, colors: array<string, string>} The draft's id and the colour key of each item.
	 * @throws GelatoException When Gelato refuses or fails, or nothing can be sent (a DatabaseException when the base product cannot be read).
	 */
	public function start( int $version_id, array $version, BaseProduct $base, string $side ): array {
		$provider  = $this->bases->provider( (int) $base->id );
		$placement = $provider['placements'][ $side ] ?? '';

		if ( null === $provider || '' === $placement ) {
			throw new GelatoException( GelatoException::INVALID );
		}

		$area   = $this->print_area( $provider['ref'], $placement );
		$design = json_decode( (string) ( $version['design'] ?? '' ), true );
		$design = is_array( $design ) ? $design : array();
		$colors = json_decode( (string) ( $version['colors'] ?? '' ), true );
		$sizes  = json_decode( (string) ( $version['sizes'] ?? '' ), true );
		$prints = SubmissionFiles::prints( SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null ) );
		$items  = array();
		$refs   = array();

		foreach ( is_array( $colors ) ? array_map( 'strval', $colors ) : array() as $color ) {
			$uid = null;

			foreach ( is_array( $sizes ) ? $sizes : array() as $size ) {
				if ( isset( $provider['uids'][ $color ][ (string) $size ] ) ) {
					$uid = $provider['uids'][ $color ][ (string) $size ];
					break;
				}
			}

			$part = ColorDesigns::part_of( $design, $color );

			if ( null === $uid || ! isset( $prints[ $part ][ $side ] ) ) {
				continue;
			}

			$ref          = 'c' . ( count( $items ) + 1 );
			$refs[ $ref ] = $color;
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

		if ( array() === $items ) {
			throw new GelatoException( GelatoException::INVALID );
		}

		$order = $this->api->create_draft( 'merchboard-' . $version_id . '-' . time(), $items );

		return array(
			'order'  => (string) $order['id'],
			'colors' => $refs,
		);
	}

	/**
	 * The image URLs of each colour, once every item has them; null while
	 * Gelato is still drawing.
	 *
	 * @param string                $order_id The draft.
	 * @param array<string, string> $colors   Colour key by item reference (start()).
	 * @return array<string, array{main: string, flat: string}>|null
	 * @throws GelatoException When Gelato refuses or fails, or the order is no draft.
	 */
	public function previews( string $order_id, array $colors ): ?array {
		$order = $this->api->order( $order_id );

		if ( GelatoApi::DRAFT !== ( $order['orderType'] ?? null ) ) {
			throw new GelatoException( GelatoException::FAILED, 0, 'GET order.gelatoapis.com/v4/orders', 'not a draft' );
		}

		$found = array();

		foreach ( is_array( $order['items'] ?? null ) ? $order['items'] : array() as $item ) {
			$ref   = is_array( $item ) && is_string( $item['itemReferenceId'] ?? null ) ? $item['itemReferenceId'] : '';
			$color = $colors[ $ref ] ?? null;
			$urls  = array();

			foreach ( null !== $color && is_array( $item['previews'] ?? null ) ? $item['previews'] : array() as $preview ) {
				if ( is_array( $preview ) && is_string( $preview['type'] ?? null ) && is_string( $preview['url'] ?? null ) && '' !== $preview['url'] ) {
					$urls[ $preview['type'] ] = $preview['url'];
				}
			}

			if ( null !== $color && isset( $urls[ self::MAIN ], $urls[ self::FLAT ] ) ) {
				$found[ $color ] = array(
					'main' => $urls[ self::MAIN ],
					'flat' => $urls[ self::FLAT ],
				);
			}
		}

		return count( $found ) === count( $colors ) && array() !== $found ? $found : null;
	}

	/**
	 * Downloads each colour's images as private files marked `by: gelato`:
	 * the main image at the side's mockup size, the stitched embroidery
	 * alone as a square close-up (at most SubmissionFiles::CLOSE_SIZE). A
	 * failure deletes what was stored.
	 *
	 * @param array<string, array{main: string, flat: string}> $urls Image URLs by colour key (previews()).
	 * @param BaseView                                         $view The side.
	 * @return array<string, array{main: array<string, mixed>, flat: array<string, mixed>}>
	 * @throws GelatoException When an image cannot be downloaded.
	 * @throws DesignerException When an image is not valid.
	 */
	public function store( array $urls, BaseView $view ): array {
		$stored = array();
		$done   = false;

		try {
			foreach ( $urls as $color => $pair ) {
				$main                      = $this->download( $pair['main'] );
				$stored[ $color ]['main']  = $main;
				$stored[ $color ]['main']  = $this->files->fit( $main, $view->mockup_size() );
				$flat                      = $this->download( $pair['flat'] );
				$stored[ $color ]['flat']  = $flat;
				$square                    = min( $flat['width'], $flat['height'], SubmissionFiles::CLOSE_SIZE );
				$stored[ $color ]['flat']  = $this->files->fit( $flat, array( $square, $square ) );
				$stored[ $color ]['main'] += array( DesignerStitchedPhotos::BY => self::BY );
				$stored[ $color ]['flat'] += array( DesignerStitchedPhotos::BY => self::BY );
			}

			$done = true;
		} finally {
			if ( ! $done ) {
				foreach ( $stored as $pair ) {
					foreach ( $pair as $file ) {
						$this->files->delete( $file['file'] );
					}
				}
			}
		}

		return $stored;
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
	 * @param string $template  Template id.
	 * @param string $placement Placeholder name.
	 * @throws GelatoException When Gelato refuses or fails, or the template has no such placeholder.
	 */
	private function print_area( string $template, string $placement ): string {
		foreach ( GelatoCatalog::variants( $this->api->template( $template ) ) as $variant ) {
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
