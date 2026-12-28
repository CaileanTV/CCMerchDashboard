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
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 78 (ADR-137): a design is one WooCommerce variation per colour and
 * size the provider makes. Prodigi does not make every colour in every size
 * (a classic frame's 464 combinations have 10 784 pairs, not 67 744), so its
 * base products only offer the pairs of their SKU map. A phone case offers
 * the finishes each model was imported in (ADR-157, unmade()); the other
 * products make every pair. Step 79.3 (ADR-139): a pair whose SKU is made only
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

		if ( PrintifyCatalog::phones( $base->sizes ) && ProdigiCatalog::SOURCE !== $base->source ) {
			$unmade = self::unmade( $base, $provider );
			$pairs  = array();

			foreach ( array() === $unmade ? array() : array_column( $base->colors, 'key' ) as $color ) {
				$pairs[ $color ] = array_values( array_diff( $base->sizes, $unmade[ $color ] ?? array() ) );
			}

			return array() === $pairs ? null : $pairs;
		}

		if ( ProdigiCatalog::SOURCE !== $base->source || ! is_array( $map ) || array() === $map ) {
			return null;
		}

		$pairs = array();
		// Step 79.3 (ADR-139): an SKU made only outside the chosen places is no pair (hidden in the shop, never deleted).
		$off = ProdigiRegions::off( $provider );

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
	 * What a phone case was not imported in (ADR-157): per colour (a finish)
	 * the sizes, and the price keys of a size with a value of the third
	 * choice (BaseExtra::price_key()), that another colour was imported in
	 * but this one was not. A colour or size the import does not know at all
	 * (made or renamed by the administrator) counts as made. Empty for other
	 * products.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 * @return array<string, list<string>>
	 */
	public static function unmade( BaseProduct $base, ?array $provider ): array {
		$map = is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array();

		if ( ProdigiCatalog::SOURCE === $base->source || ! PrintifyCatalog::phones( $base->sizes ) ) {
			return array();
		}

		$own = array();

		foreach ( array_column( $base->colors, 'key' ) as $color ) {
			if ( is_array( $map[ $color ] ?? null ) && array() !== $map[ $color ] ) {
				$own[ $color ] = array_map( 'strval', array_keys( $map[ $color ] ) );
			}
		}

		$known  = array_values( array_unique( array_merge( ...array_values( $own ) ) ) );
		$unmade = array_map( static fn( array $keys ): array => array_values( array_diff( $known, $keys ) ), $own );

		return array_filter( $unmade, static fn( array $keys ): bool => array() !== $keys );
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

	/**
	 * Whether a design always has every colour of the base product (ADR-157):
	 * a phone case, whose "colours" are finishes (glossy, matte) the customer
	 * chooses between, never the creator. Not when every colour in every size
	 * is more than a design may have.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function every_color( BaseProduct $base, ?array $provider ): bool {
		return count( $base->colors ) > 1 && self::every_size( $base, $provider );
	}

	/**
	 * Whether a design always has every size of the base product (ADR-159):
	 * a phone case, whose sizes are the phone models imported. Not when every
	 * colour in every size is more than a design may have.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function every_size( BaseProduct $base, ?array $provider ): bool {
		return PrintifyCatalog::phones( $base->sizes )
			&& self::count( array_column( $base->colors, 'key' ), $base->sizes, self::pairs( $base, $provider ), $base->extra ) <= self::MAX;
	}

	/**
	 * The sizes a design gets, in the base product's order: the chosen ones
	 * it offers, or all of them where every size is always included
	 * (every_size()). There the creator's first one stays first: it is the
	 * phone model the main image shows (ADR-160), for the providers photograph
	 * a design's first size.
	 *
	 * @param mixed                     $chosen   Chosen sizes.
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 * @return list<string>
	 */
	public static function sizes( mixed $chosen, BaseProduct $base, ?array $provider ): array {
		$chosen = array_filter( is_array( $chosen ) ? $chosen : array(), 'is_string' );

		if ( ! self::every_size( $base, $provider ) ) {
			return array_values( array_intersect( $base->sizes, $chosen ) );
		}

		$main = array_slice( array_intersect( $chosen, $base->sizes ), 0, 1 );

		return array_values( array_unique( array_merge( $main, $base->sizes ) ) );
	}

	/**
	 * The colours a design gets: the chosen ones the base product offers, in
	 * the creator's order, followed by the rest where every colour is always
	 * included (every_color()).
	 *
	 * @param mixed                     $chosen   Chosen colour keys.
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 * @return list<string>
	 */
	public static function colors( mixed $chosen, BaseProduct $base, ?array $provider ): array {
		$offered = array_column( $base->colors, 'key' );
		$chosen  = array_filter( is_array( $chosen ) ? $chosen : array(), 'is_string' );
		$chosen  = array_values( array_unique( array_intersect( $chosen, $offered ) ) );

		return self::every_color( $base, $provider ) ? array_values( array_unique( array_merge( $chosen, $offered ) ) ) : $chosen;
	}
}
