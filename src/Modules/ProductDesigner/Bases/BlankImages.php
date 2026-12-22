<?php
/**
 * The pictures of a base product's blank product for the creators' catalog
 * (phase 65).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerAssetDownload;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;

defined( 'ABSPATH' ) || exit;

/**
 * The administrator's browser draws the blank product (no design) on every
 * side in every colour, as the editor draws it, and sends each picture here;
 * creators only fetch them. A picture is never drawn by a creator's browser
 * for others: its content could not be checked.
 *
 * A picture is kept per `<side>:<colour>` with the template version it was
 * drawn from; the card's is kept under `_card:<side>:<colour>`, so a new
 * default colour asks for a new one. A picture of an older version stays
 * shown until a new one replaces it.
 */
final class BlankImages {

	/**
	 * The start of a card's key.
	 */
	public const CARD = '_card';

	/**
	 * The longest side of a card's picture.
	 */
	public const CARD_PIXELS = 480;

	/**
	 * The longest side of a picture on the product page.
	 */
	public const SIDE_PIXELS = 1000;

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository   $bases       Base products.
	 * @param DesignerAssetRepository $assets      Asset records.
	 * @param DesignerFiles           $files       Private files.
	 * @param Transaction             $transaction Transactions.
	 */
	public function __construct(
		private BaseProductRepository $bases,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private Transaction $transaction
	) {
	}

	/**
	 * The colour the catalog shows a base product in: its default, else its
	 * first colour; null without colours.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{key: string, name: string, hex: string}|null
	 */
	public static function start_color( BaseProduct $base ): ?array {
		foreach ( $base->colors as $color ) {
			if ( $color['key'] === $base->default_color ) {
				return $color;
			}
		}

		return $base->colors[0] ?? null;
	}

	/**
	 * The pictures a base product needs: every side in every colour it
	 * belongs to (ADR-115), and the card.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data (a Podbase model side is drawn from a model's scene); null for none.
	 * @return array<string, array{view: BaseView, color: array{key: string, name: string, hex: string}, size: int}>
	 */
	public static function slots( BaseProduct $base, ?array $provider ): array {
		$slots = array();
		$drawn = array();

		foreach ( $base->views as $view ) {
			$drawn[ $view->key ] = self::drawn_view( $base, $view, $provider );
		}

		foreach ( $base->colors as $color ) {
			foreach ( $base->views as $view ) {
				if ( array() === $view->colors || in_array( $color['key'], $view->colors, true ) ) {
					$slots[ $view->key . ':' . $color['key'] ] = array(
						'view'  => $drawn[ $view->key ],
						'color' => $color,
						'size'  => self::SIDE_PIXELS,
					);
				}
			}
		}

		$start = self::start_color( $base );

		foreach ( null === $start ? array() : $base->views as $view ) {
			if ( null !== $start && isset( $slots[ $view->key . ':' . $start['key'] ] ) ) {
				$slots[ self::CARD . ':' . $view->key . ':' . $start['key'] ] = array(
					'view'  => $drawn[ $view->key ],
					'color' => $start,
					'size'  => self::CARD_PIXELS,
				);
				break;
			}
		}

		return $slots;
	}

	/**
	 * The side a picture is drawn from. A Podbase model side has no scene of
	 * its own and only a white sheet as its layers, so its pictures (the
	 * catalog's card too) are drawn from the first model's front scene with
	 * an empty print: Podbase's own photo of the case (the owner's wish
	 * 2026-12-23). Its stamp changes with that scene, so new scenes give new
	 * pictures.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param BaseView                  $view     Side.
	 * @param array<string, mixed>|null $provider Provider data.
	 */
	public static function drawn_view( BaseProduct $base, BaseView $view, ?array $provider ): BaseView {
		if ( null !== $view->scene || PodbaseCatalog::SOURCE !== $base->source || ! ModelFrames::is_model_side( $view, $base->source ) || ! is_array( $provider['model_scenes'] ?? null ) ) {
			return $view;
		}

		foreach ( $base->sizes as $size ) {
			$front = $provider['model_scenes'][ $size ][0] ?? null;

			if ( $view->on_size( $size ) && is_array( $front ) && is_int( $front['asset'] ?? null ) && is_array( $front['scene'] ?? null ) ) {
				try {
					return $view->with_scene( $front['asset'], $front['scene'] );
				} catch ( \InvalidArgumentException ) {
					return $view;
				}
			}
		}

		return $view;
	}

	/**
	 * What a picture is drawn from: the template version, the colour, the
	 * side's layers, scene and print area, and the size. A picture whose
	 * stamp differs is drawn again (review 65: a new colour hex changes no
	 * version).
	 *
	 * @param BaseProduct                                                                            $base Base product.
	 * @param array{view: BaseView, color: array{key: string, name: string, hex: string}, size: int} $slot The picture.
	 */
	public static function stamp( BaseProduct $base, array $slot ): string {
		return substr( md5( (string) wp_json_encode( array( $base->version, $slot['color']['hex'], $slot['view']->layers, $slot['view']->scene, $slot['view']->area, $slot['size'] ) ) ), 0, 16 );
	}

	/**
	 * What a picture looks like (phase 78): the side, the colour's hex, its
	 * own background and the size. Colours that look alike on a side (a
	 * frame's glazes and mounts) share one picture, drawn once.
	 *
	 * @param array{view: BaseView, color: array{key: string, name: string, hex: string}, size: int} $slot The picture.
	 */
	public static function look( array $slot ): string {
		return $slot['view']->key . '|' . $slot['color']['hex'] . '|' . ( $slot['view']->color_backgrounds()[ $slot['color']['key'] ] ?? '' ) . '|' . $slot['size'];
	}

	/**
	 * The pictures that are missing or drawn from something that changed.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data; null for none.
	 * @return list<string> Their keys.
	 */
	public static function stale( BaseProduct $base, ?array $provider ): array {
		$stale = array();

		foreach ( self::slots( $base, $provider ) as $key => $slot ) {
			if ( ( $base->blank_images[ $key ]['stamp'] ?? '' ) !== self::stamp( $base, $slot ) ) {
				$stale[] = $key;
			}
		}

		return $stale;
	}

	/**
	 * The pictures creators see: the card's and each side's in each colour,
	 * by `<side>:<colour>`, as asset ids. Only pictures the base product
	 * still has a place for.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{card: int|null, sides: array<string, int>}
	 */
	public static function shown( BaseProduct $base ): array {
		$card  = null;
		$sides = array();

		// The keys only: they are the same whatever a side is drawn from.
		foreach ( array_keys( self::slots( $base, null ) ) as $key ) {
			$asset = $base->blank_images[ $key ]['asset'] ?? null;

			if ( null === $asset ) {
				continue;
			}

			if ( str_starts_with( $key, self::CARD . ':' ) ) {
				$card = $asset;
			} else {
				$sides[ $key ] = $asset;
			}
		}

		return array(
			'card'  => $card,
			'sides' => $sides,
		);
	}

	/**
	 * Every asset of a base product's pictures.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<int>
	 */
	public static function assets( BaseProduct $base ): array {
		return array_values( array_unique( array_map( static fn( array $entry ): int => $entry['asset'], $base->blank_images ) ) );
	}

	/**
	 * What the administrator's browser draws: the base product's version, its
	 * template files (URL by asset id) and every picture with its side, colour
	 * and size, and whether it is missing or of an older version.
	 *
	 * @param int $id Base product.
	 * @return array{version: int, urls: array<int, string>, slots: list<array{key: string, color: string, size: int, view: array<string, mixed>, stale: bool}>}
	 * @throws DesignerException When the user may not, or it is unknown or retired.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function job( int $id ): array {
		self::authorize();

		$base = $this->bases->find( $id );

		if ( null === $base ) {
			self::refuse( DesignerException::BASE_UNKNOWN );
		}

		if ( BaseProduct::RETIRED === $base->status ) {
			self::refuse( DesignerException::BASE_RETIRED );
		}

		$urls  = array();
		$slots = self::slots( $base, $this->bases->provider( $id ) );

		foreach ( $base->layer_assets() as $asset ) {
			$urls[ $asset ] = DesignerAssetDownload::url( $asset );
		}

		// A Podbase model side's scene atlas (drawn_view()).
		foreach ( $slots as $slot ) {
			foreach ( $slot['view']->layers as $asset ) {
				$urls[ $asset ] ??= DesignerAssetDownload::url( $asset );
			}
		}

		$first = array();
		$stale = array();

		// Phase 78: one picture per look, drawn for its first colour; it is stale when any colour of the look lacks it.
		foreach ( $slots as $key => $slot ) {
			$look             = self::look( $slot );
			$first[ $look ] ??= array( $key, $slot );
			$stale[ $look ]   = ( $stale[ $look ] ?? false ) || ( $base->blank_images[ $key ]['stamp'] ?? '' ) !== self::stamp( $base, $slot );
		}

		$slots = array();

		foreach ( $first as $look => [ $key, $slot ] ) {
			$slots[] = array(
				'key'   => (string) $key,
				'color' => $slot['color']['hex'],
				'size'  => $slot['size'],
				'view'  => MeDesignerController::view_data( $base, $slot['view'] ),
				'stale' => $stale[ $look ],
			);
		}

		return array(
			'version' => $base->version,
			'urls'    => $urls,
			'slots'   => $slots,
		);
	}

	/**
	 * Keeps a picture the administrator's browser drew: a JPEG of at most the
	 * slot's size, of the base product's current version. It replaces the
	 * slot's picture, and pictures without a place any more go.
	 *
	 * @param int          $id      Base product.
	 * @param string       $key     The slot.
	 * @param int          $version The version it was drawn from.
	 * @param array<mixed> $upload  The JPEG (one entry of $_FILES).
	 * @throws DesignerException When the user may not, the base product changed or is retired, or the slot or file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function store( int $id, string $key, int $version, array $upload ): void {
		self::authorize();

		$file = $this->files->store( $upload );

		try {
			if ( 'image/jpeg' !== $file['mime'] ) {
				throw new DesignerException( DesignerException::FILE_TYPE );
			}

			$gone = $this->transaction->run(
				function () use ( $id, $key, $version, $file ): array {
					$images = $this->bases->locked_blank_images( $id );
					$base   = $this->bases->find( $id );

					if ( null === $base ) {
						throw new DesignerException( DesignerException::BASE_UNKNOWN );
					}

					if ( BaseProduct::RETIRED === $base->status ) {
						throw new DesignerException( DesignerException::BASE_RETIRED );
					}

					// Drawn from an older template: the browser fetches the job again.
					if ( $version !== $base->version ) {
						throw new DesignerException( DesignerException::DESIGN_STALE );
					}

					$slots = self::slots( $base, $this->bases->provider( $id ) );
					$slot  = $slots[ $key ] ?? null;

					if ( null === $slot ) {
						throw new DesignerException( DesignerException::BASE_VIEW );
					}

					if ( max( $file['width'], $file['height'] ) > $slot['size'] ) {
						throw new DesignerException( DesignerException::BASE_LAYER_SIZE );
					}

					// Phase 78: the picture is every colour's that looks the same on the side.
					$look  = self::look( $slot );
					$alike = array_keys( array_filter( $slots, static fn( array $other ): bool => self::look( $other ) === $look ) );
					$gone  = array();

					foreach ( $images as $old => $entry ) {
						if ( in_array( $old, $alike, true ) || ! isset( $slots[ $old ] ) ) {
							$gone[] = $entry['asset'];
							unset( $images[ $old ] );
						}
					}

					$entry = array(
						'asset'   => $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – ' . $key, $file ),
						'version' => $base->version,
						'stamp'   => self::stamp( $base, $slot ),
					);

					foreach ( $alike as $same ) {
						$images[ (string) $same ] = $entry;
					}

					$this->bases->set_blank_images( $id, $images );

					// A picture another look still shows is kept.
					return array_values( array_diff( array_unique( $gone ), array_column( $images, 'asset' ) ) );
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			$this->files->delete( $file['file'] );

			throw $e;
		}

		$this->forget( $gone );
	}

	/**
	 * Deletes pictures that are no longer used, with their files.
	 *
	 * @param array<int> $ids Asset ids.
	 */
	private function forget( array $ids ): void {
		foreach ( $ids as $id ) {
			try {
				$asset = $this->assets->find( $id );

				if ( null !== $asset && DesignerAssetRepository::LAYER === $asset['kind'] ) {
					$this->assets->delete( $id );
					$this->files->delete( $asset['file'] );
				}
			} catch ( DatabaseException ) {
				continue;
			}
		}
	}

	/**
	 * Refuses with a reason.
	 *
	 * @param string $reason The reason.
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}

	/**
	 * Refuses a user without the designer's capability.
	 *
	 * @throws DesignerException When the user may not.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			throw new DesignerException( DesignerException::NOT_AUTHORIZED );
		}
	}
}
