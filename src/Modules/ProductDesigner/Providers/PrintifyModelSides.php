<?php
/**
 * Phase 83's sides of shapes merged into model sides (phase 84).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ShapeGroups;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 84 (ADR-146), the owner's choice 2026-12-22 ("Flyt til
 * modelvælgeren"): a Printify base product imported before 2.20.0 has a side
 * per shape of print area (phase 83's shape groups). The administrator can
 * merge each placement's sides into one model side: the side with the most
 * models keeps its key and template, gets the largest width and height of
 * the models as its print size and each model's print size at Printify (a
 * catalog GET) as a format. What the designs of the merged sides were drawn
 * at is kept (BaseProductRepository::set_merged_sides), so the designer
 * moves a draft's shared design onto the model side when it is opened.
 */
final class PrintifyModelSides {

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository $bases   Base products.
	 * @param BaseProductService    $service Base products' changes.
	 * @param PrintifyApi|null      $api     Printify.
	 */
	public function __construct( private BaseProductRepository $bases, private BaseProductService $service, private ?PrintifyApi $api = null ) {
	}

	/**
	 * The sides of shapes to merge per placement, the one with the most
	 * models first; empty when there are none.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 * @return array<string, list<string>>
	 */
	public static function mergeable( BaseProduct $base, ?array $provider ): array {
		if ( PrintifyCatalog::SOURCE !== ( $provider['source'] ?? '' ) || ! PrintifyCatalog::phones( $base->sizes ) ) {
			return array();
		}

		$counts = array();
		$places = array();

		foreach ( $base->views as $view ) {
			$counts[ $view->key ] = count( $view->sizes );
		}

		foreach ( ShapeGroups::of( $base, $provider ) as $key => $place ) {
			$places[ $place ][] = $key;
		}

		foreach ( $places as $place => $keys ) {
			usort( $keys, static fn( string $a, string $b ): int => $counts[ $b ] <=> $counts[ $a ] );
			$places[ $place ] = $keys;
		}

		return $places;
	}

	/**
	 * Merges the base product's sides of shapes into model sides.
	 *
	 * @param int $id Base product.
	 * @return int The models of the new sides.
	 * @throws DesignerException When there is nothing to merge or a side is refused (also PrintifyException when Printify refuses or fails, DatabaseException when it cannot be stored).
	 */
	public function merge( int $id ): int {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );
		$places   = null === $base ? array() : self::mergeable( $base, $provider );

		if ( null === $base || null === $provider || array() === $places || 1 !== preg_match( '/^(\d{1,9})-(\d{1,9})$/D', $provider['ref'], $ref ) ) {
			throw new DesignerException( DesignerException::BASE_VIEW );
		}

		$pixels = $this->pixels( (int) $ref[1], (int) $ref[2], $provider );
		$views  = array_column( array_map( static fn( BaseView $view ): array => array( $view->key, $view ), $base->views ), 1, 0 );
		$merges = array();
		$models = 0;

		foreach ( $places as $place => $keys ) {
			$master = $views[ $keys[0] ];
			$sizes  = array_values( array_intersect( $base->sizes, array_merge( ...array_map( static fn( string $key ): array => $views[ $key ]->sizes, $keys ) ) ) );
			$model  = ModelFrames::formats( array_intersect_key( $pixels[ $place ] ?? array(), array_flip( $sizes ) ), 300 );

			if ( count( $model['formats'] ) !== count( $sizes ) ) {
				// A model Printify no longer lists: nothing is merged half.
				throw new DesignerException( DesignerException::BASE_VIEW );
			}

			[ $width, $height ] = $master->print_pixels();

			$merges[ $master->key ] = array(
				'view'   => self::side( $master, $place, $sizes, $model ),
				'keys'   => $keys,
				'prints' => array_combine( $keys, array_map( static fn( string $key ): array => $views[ $key ]->print_pixels(), $keys ) ),
				'width'  => $width,
				'height' => $height,
				'link'   => ShapeGroups::PREFIX . $place,
			);
			$models                += count( $sizes );
		}

		$this->service->merge_model_sides( $id, $merges );

		return $models;
	}

	/**
	 * The model side that replaces a group's sides.
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param BaseView                                                                                               $master The group's side with the most models.
	 * @param string                                                                                                 $place  The placement.
	 * @param string[]                                                                                               $sizes  The group's models.
	 * @param array{width_mm: int, height_mm: int, formats: array<string, array{width_mm: float, height_mm: float}>} $model  Print sizes.
	 * @param array<string, int>|null                                                                                $layers The new side's layers; null for the master's (phase 86: a Printful side loses its first model's template).
	 * @throws DesignerException When it cannot be a side.
	 */
	public static function side( BaseView $master, string $place, array $sizes, array $model, ?array $layers = null ): BaseView {
		$longest = max( $model['width_mm'], $model['height_mm'] );
		$dpi     = max( BaseView::MIN_DPI, min( 300, (int) floor( DesignerFiles::MAX_PIXELS * 25.4 / max( 1, $longest ) ) ) );
		$name    = mb_substr( trim( sanitize_text_field( ucfirst( str_replace( array( '_', '-' ), ' ', $place ) ) ) ), 0, 60 );

		try {
			return new BaseView( $master->key, '' === $name ? $master->name : $name, $master->width, $master->height, $layers ?? $master->layers, ImageProbe::fit( $master->area, $model['width_mm'], $model['height_mm'] ), $model['width_mm'], $model['height_mm'], $dpi, '', $master->flat, $master->scene, $sizes, $master->small, array(), $model['formats'], $master->guides );
		} catch ( InvalidArgumentException ) {
			throw new DesignerException( DesignerException::BASE_VIEW );
		}
	}

	/**
	 * Each size's print area at Printify in pixels, by placement (a catalog
	 * GET): the first variant of a size decides.
	 *
	 * @param int                  $blueprint Product.
	 * @param int                  $producer  Producer.
	 * @param array<string, mixed> $provider  Provider data (the size of each variant).
	 * @return array<string, array<string, array{0: int, 1: int}>>
	 * @throws PrintifyException When Printify refuses or fails, or is not set up.
	 */
	private function pixels( int $blueprint, int $producer, array $provider ): array {
		if ( null === $this->api || ! $this->api->available() ) {
			throw new PrintifyException( PrintifyException::NOT_CONFIGURED );
		}

		$sizes  = PrintifyModels::variant_sizes( $provider['variants'] ?? array() );
		$pixels = array();

		foreach ( $this->api->variants( $blueprint, $producer ) as $row ) {
			$size = is_array( $row ) ? ( $sizes[ (string) ( $row['id'] ?? '' ) ] ?? null ) : null;

			foreach ( null === $size ? array() : ( is_array( $row['placeholders'] ?? null ) ? $row['placeholders'] : array() ) as $place ) {
				if ( is_array( $place ) && is_string( $place['position'] ?? null ) && is_numeric( $place['width'] ?? null ) && is_numeric( $place['height'] ?? null ) && (int) $place['width'] > 0 && (int) $place['height'] > 0 ) {
					$pixels[ $place['position'] ][ $size ] ??= array( (int) $place['width'], (int) $place['height'] );
				}
			}
		}

		return $pixels;
	}
}
