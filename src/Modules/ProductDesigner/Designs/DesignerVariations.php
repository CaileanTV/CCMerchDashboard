<?php
/**
 * The variations a design makes in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 78 (ADR-137): a design is one WooCommerce variation per colour and
 * size the provider makes. Prodigi does not make every colour in every size
 * (a classic frame's 464 combinations have 10 784 pairs, not 67 744), so its
 * base products only offer the pairs of their SKU map; the other providers
 * make every pair. A design may have at most MAX variations, which are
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

		if ( ProdigiCatalog::SOURCE !== $base->source || ! is_array( $map ) || array() === $map ) {
			return null;
		}

		$pairs = array();

		foreach ( $base->colors as $color ) {
			$sizes = $map[ $color['key'] ] ?? array();

			$pairs[ $color['key'] ] = is_array( $sizes ) ? array_values( array_intersect( $base->sizes, array_map( 'strval', array_keys( $sizes ) ) ) ) : array();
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
	 */
	public static function count( array $colors, array $sizes, ?array $pairs ): int {
		if ( null === $pairs ) {
			return count( $colors ) * count( $sizes );
		}

		$count = 0;

		foreach ( $colors as $color ) {
			$count += count( array_intersect( $pairs[ $color ] ?? array(), $sizes ) );
		}

		return $count;
	}
}
