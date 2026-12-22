<?php
/**
 * The variations a design makes in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 78 (ADR-137): a design is one WooCommerce variation per colour and
 * size the provider makes. Prodigi does not make every colour in every size
 * (a classic frame's 464 combinations have 10 784 pairs, not 67 744), so its
 * base products only offer the pairs of their SKU map; the other providers
 * make every pair. Step 85.3 (ADR-147): a Podbase model Podbase no longer
 * has is left out. Step 79.3 (ADR-139): a pair whose SKU is made only
 * outside the base product's chosen places is left out too. A design may
 * have at most MAX variations, which are
 * written in portions (WooCommerceDesignerWriter::BATCH).
 */
final class DesignerVariations {

	/**
	 * The most variations of one design.
	 */
	public const MAX = 2000;

	/**
	 * The sizes made of each colour key, or null when every colour is made
	 * in every size.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data (BaseProductRepository::provider()).
	 * @return array<string, list<string>>|null
	 */
	public static function pairs( BaseProduct $base, ?array $provider ): ?array {
		$map = $provider['variants'] ?? null;
		// Step 85.3 (ADR-147): a Podbase variant Podbase no longer has is no pair (hidden in the shop, never deleted).
		$gone = PodbaseCatalog::SOURCE === $base->source ? PodbaseCatalog::off( $provider ) : array();

		if ( ( ProdigiCatalog::SOURCE !== $base->source && array() === $gone ) || ! is_array( $map ) || array() === $map ) {
			return null;
		}

		$pairs = array();
		// Step 79.3 (ADR-139): an SKU made only outside the chosen places is no pair (hidden in the shop, never deleted).
		$off = ProdigiCatalog::SOURCE === $base->source ? ProdigiRegions::off( $provider ) : $gone;

		foreach ( $base->colors as $color ) {
			$sizes = $map[ $color['key'] ] ?? array();
			$made  = array();

			foreach ( is_array( $sizes ) ? $sizes : array() as $size => $sku ) {
				if ( ! isset( $off[ (string) $sku ] ) ) {
					$made[] = (string) $size;
				}
			}

			$pairs[ $color['key'] ] = array_values( array_intersect( $base->sizes, $made ) );
		}

		return $pairs;
	}

	/**
	 * How many variations the chosen colours and sizes make.
	 *
	 * @phpstan-param list<string> $colors
	 * @phpstan-param list<string> $sizes
	 *
	 * @param string[]                         $colors Colour keys.
	 * @param string[]                         $sizes  Sizes.
	 * @param array<string, list<string>>|null $pairs  The pairs made (pairs()).
	 * @param BaseExtra|null                   $extra  The third choice (phase 81): each value a size has is a variation of its own.
	 * @param list<string>|null                $extras The values the creator ticked; null for all.
	 */
	public static function count( array $colors, array $sizes, ?array $pairs, ?BaseExtra $extra = null, ?array $extras = null ): int {
		$count = 0;

		foreach ( $colors as $color ) {
			foreach ( null === $pairs ? $sizes : array_intersect( $pairs[ $color ] ?? array(), $sizes ) as $size ) {
				$count += null === $extra ? 1 : count( $extra->in_size( (string) $size, $extras ) );
			}
		}

		return $count;
	}
}
