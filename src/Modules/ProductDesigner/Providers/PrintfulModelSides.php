<?php
/**
 * A Printful phone case imported before phase 86 as one model side.
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ShapeGroups;
use MerchBoard\Modules\ProductDesigner\DesignerException;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 86 (ADR-150): a Printful phone case imported before 2.22.0 has a
 * side per group of models with the same print size, each showing its
 * first model's template. The administrator turns them into one model
 * side per placement, as an import does now: the models' print sizes come
 * from Printful (a catalog GET), the first model's template layer goes,
 * and each model then shows its own template (PrintfulGuides). The merge
 * itself is phase 84's (BaseProductService::merge_model_sides), so drafts
 * are moved onto the new side when they are opened and products already in
 * the shop keep their files.
 */
final class PrintfulModelSides {

	/**
	 * The layer of the first model's template on a side imported before phase 86.
	 */
	private const TEMPLATE_LAYER = 'shading';

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository $bases   Base products.
	 * @param BaseProductService    $service Base products' changes.
	 * @param PrintfulCatalog|null  $catalog Printful's catalog.
	 */
	public function __construct( private BaseProductRepository $bases, private BaseProductService $service, private ?PrintfulCatalog $catalog = null ) {
	}

	/**
	 * The sides to merge per placement, the one with the most models
	 * first; empty when the base product is no Printful phone case or has
	 * its model sides.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 * @return array<string, list<string>>
	 */
	public static function mergeable( BaseProduct $base, ?array $provider ): array {
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();

		if ( PrintfulCatalog::SOURCE !== ( $provider['source'] ?? '' ) || ! PrintifyCatalog::phones( $base->sizes ) || array() !== ModelFrames::sides( $base, PrintfulCatalog::SOURCE ) ) {
			return array();
		}

		$places = array();
		$counts = array();

		foreach ( $base->views as $view ) {
			$place = $placements[ $view->key ] ?? null;

			// A clear case was imported on a photo with one measured area: it is imported again instead (ADR-158).
			if ( ! $view->flat || ! is_string( $place ) || '' === $place || array() !== $view->formats || '' !== $view->thread_pack ) {
				continue;
			}

			$places[ $place ][]   = $view->key;
			$counts[ $view->key ] = array() === $view->sizes ? count( $base->sizes ) : count( $view->sizes );
		}

		foreach ( $places as $place => $keys ) {
			usort( $keys, static fn( string $a, string $b ): int => $counts[ $b ] <=> $counts[ $a ] );
			$places[ $place ] = $keys;
		}

		return $places;
	}

	/**
	 * Merges the base product's sides into model sides.
	 *
	 * @param int $id Base product.
	 * @return int The models of the new sides.
	 * @throws DesignerException When there is nothing to merge or a side is refused (also DatabaseException when it cannot be stored).
	 * @throws PrintfulException When Printful refuses or fails, or is not set up.
	 */
	public function merge( int $id ): int {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );
		$places   = null === $base ? array() : self::mergeable( $base, $provider );

		if ( null === $base || null === $provider || array() === $places || ! is_numeric( $provider['ref'] ) ) {
			throw new DesignerException( DesignerException::BASE_VIEW );
		}

		if ( null === $this->catalog ) {
			throw new PrintfulException( PrintfulException::NOT_CONFIGURED );
		}

		$pixels = $this->catalog->model_pixels( (int) $provider['ref'] );
		$views  = array_column( array_map( static fn( BaseView $view ): array => array( $view->key, $view ), $base->views ), 1, 0 );
		$merges = array();
		$models = 0;

		foreach ( $places as $place => $keys ) {
			$master = $views[ $keys[0] ];
			$sizes  = array_values( array_intersect( $base->sizes, array_merge( ...array_map( static fn( string $key ): array => array() === $views[ $key ]->sizes ? $base->sizes : $views[ $key ]->sizes, $keys ) ) ) );
			$model  = ModelFrames::formats( array_intersect_key( $pixels[ $place ] ?? array(), array_flip( $sizes ) ), PrintfulCatalog::MODEL_DPI );

			if ( count( $model['formats'] ) !== count( $sizes ) ) {
				// A model Printful no longer lists: nothing is merged half.
				throw new DesignerException( DesignerException::BASE_VIEW );
			}

			[ $width, $height ] = $master->print_pixels();

			$merges[ $master->key ] = array(
				'view'   => PrintifyModelSides::side( $master, $place, $sizes, $model, array_diff_key( $master->layers, array( self::TEMPLATE_LAYER => true ) ) ),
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
}
