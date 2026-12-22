<?php
/**
 * The current price of designer products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner;

use InvalidArgumentException;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Designs\ColorDesigns;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\WooCommerce\Pricing\DesignerPrice;
use MerchBoard\Modules\WooCommerce\Pricing\DesignerPriceSource;
use MerchBoard\Modules\WooCommerce\Pricing\PricingMath;
use MerchBoard\Modules\WooCommerce\Pricing\PricingProductStore;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use OverflowException;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * DesignerPriceSource on the designer's own tables (ADR-080 pkt. 8): the base
 * price behind the product's price in the shop (`shop_base_price`, step
 * 30.11), so a sale is settled at the price the customer saw even before a
 * new base price reached the shop; the base product's price now while no
 * version was applied. The creator's profit is the one of the
 * live version, a percent of the base price or a fixed amount, both incl.
 * VAT. Each is rounded to the store precision on its own, the base price up
 * and the profit half away from zero, so the list price (base + profit) is
 * never below base + profit and the company never gets less than its base
 * price from a rounding.
 *
 * Null only when the WooCommerce product is not a designer product, so a
 * legacy product keeps the share model. A designer product that cannot be
 * priced (no live version, an invalid row) throws instead: it never falls
 * back to the share model, and its profit stays unknown.
 *
 * A base product can have a price per size (the owner's choice 2026-10-31):
 * `shop_base_prices` then holds the base price behind each size in the shop,
 * and a sale is settled at its variation's size. A line whose size cannot be
 * told gets the highest, so the company never gets less than it set.
 */
final class DesignerPrices implements DesignerPriceSource {

	/**
	 * The size of a variation (post meta): its base price is the one of that
	 * size. Written with the variation's price.
	 */
	public const SIZE_META = '_merchboard_designer_size';

	/**
	 * The colour key of a variation (post meta): it picks the colour's design,
	 * price and print files (ADR-096). Written with the variation.
	 */
	public const COLOR_META = '_merchboard_designer_color';

	/**
	 * The value of the base product's third choice a variation has (phase 81,
	 * ADR-143): its price is kept under price_key() beside the size's.
	 */
	public const EXTRA_META = '_merchboard_designer_extra';

	/**
	 * Basis of a percent value in units: 100 % × 10 000.
	 */
	private const PERCENT_BASIS = 1000000;

	/**
	 * Constructor.
	 *
	 * @param wpdb                $wpdb     Database.
	 * @param PricingProductStore $products The store precision.
	 */
	public function __construct( private wpdb $wpdb, private PricingProductStore $products ) {
	}

	/**
	 * The designer price of a parent product.
	 *
	 * @param int $product_id   Parent product.
	 * @param int $variation_id Variation; 0 when there is none.
	 * @throws DatabaseException When the designer's data cannot be read or the product cannot be priced.
	 * @phpstan-impure Reads the database.
	 */
	public function price( int $product_id, int $variation_id = 0 ): ?DesignerPrice {
		if ( $product_id < 1 ) {
			return null;
		}

		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; a price is read once per order line or cart item.
			$wpdb->prepare(
				'SELECT p.creator_id, p.live_version_id, p.shop_base_price, p.shop_base_prices, v.profit_kind, v.profit_value, b.base_price, b.currency
				FROM %i p
				LEFT JOIN %i v ON v.id = p.live_version_id AND v.design_product_id = p.id
				LEFT JOIN %i b ON b.id = p.base_id
				WHERE p.wc_product_id = %d',
				Tables::name( $wpdb, Tables::DESIGNER_PRODUCTS ),
				Tables::name( $wpdb, Tables::DESIGNER_VERSIONS ),
				Tables::name( $wpdb, Tables::DESIGNER_BASES ),
				$product_id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			if ( '' !== $wpdb->last_error ) {
				throw new DatabaseException( 'Could not read the designer product.' );
			}

			return null;
		}

		if ( null === $row['live_version_id'] || null === $row['profit_kind'] || null === $row['base_price'] ) {
			throw new DatabaseException( 'The designer product has no live price.', array( 'product_id' => $product_id ) );
		}

		try {
			return self::compute( (int) $row['creator_id'], self::size_base( $row['shop_base_prices'] ?? null, $variation_id ) ?? (string) ( $row['shop_base_price'] ?? $row['base_price'] ), (string) $row['profit_kind'], (string) $row['profit_value'], (string) $row['currency'], $this->products->decimals() );
		} catch ( InvalidArgumentException | OverflowException ) {
			throw new DatabaseException( 'The designer product cannot be priced.', array( 'product_id' => $product_id ) );
		}
	}

	/**
	 * The base price of a variation's size, or null with one price for all.
	 *
	 * @param mixed $stored       `shop_base_prices`.
	 * @param int   $variation_id Variation.
	 * @throws InvalidArgumentException When a stored price is invalid.
	 */
	private static function size_base( mixed $stored, int $variation_id ): ?string {
		$bases = is_string( $stored ) ? json_decode( $stored, true ) : null;

		if ( ! is_array( $bases ) || array() === $bases ) {
			return null;
		}

		$size  = $variation_id > 0 ? get_post_meta( $variation_id, self::SIZE_META, true ) : '';
		$value = $variation_id > 0 ? get_post_meta( $variation_id, self::EXTRA_META, true ) : '';
		// Phase 81: a value of the third choice has its own price beside the size's; the standard value has the size's.
		$own = is_string( $size ) && is_string( $value ) ? self::price_key( $size, $value ) : null;

		// By colour and size when colours have designs of their own (ADR-096).
		if ( is_array( reset( $bases ) ) ) {
			$color = $variation_id > 0 ? get_post_meta( $variation_id, self::COLOR_META, true ) : '';

			if ( is_string( $color ) && null !== $own && is_array( $bases[ $color ] ?? null ) && isset( $bases[ $color ][ $own ] ) ) {
				return (string) $bases[ $color ][ $own ];
			}

			if ( is_string( $color ) && is_string( $size ) && is_array( $bases[ $color ] ?? null ) && isset( $bases[ $color ][ $size ] ) ) {
				return (string) $bases[ $color ][ $size ];
			}

			$bases = array_merge( ...array_values( array_map( static fn( mixed $sizes ): array => is_array( $sizes ) ? array_values( self::plain_sizes( $sizes ) ) : array(), $bases ) ) );

			if ( array() === $bases ) {
				return null;
			}
		}

		if ( null !== $own && isset( $bases[ $own ] ) ) {
			return (string) $bases[ $own ];
		}

		if ( is_string( $size ) && isset( $bases[ $size ] ) ) {
			return (string) $bases[ $size ];
		}

		// Phase 81 review: an unknown variation is priced at the dearest size, never at a size with an extra value's surcharge.
		$prices = array_map( 'strval', self::plain_sizes( $bases ) );

		if ( array() === $prices ) {
			return null;
		}

		usort( $prices, static fn( string $a, string $b ): int => SalesAmount::parse( $b ) <=> SalesAmount::parse( $a ) );

		return $prices[0];
	}

	/**
	 * The prices of the sizes themselves, without those of a value of the
	 * third choice (phase 81).
	 *
	 * @param array<mixed> $prices Prices by price key.
	 * @return array<mixed>
	 */
	private static function plain_sizes( array $prices ): array {
		return array_filter( $prices, static fn( int|string $key ): bool => ! str_contains( (string) $key, BaseExtra::SEPARATOR ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * What the company keeps of a design: the base price, which includes the
	 * most expensive used design area, and the price of every further used
	 * area, a small one's or a large one's (the owner's choices 2026-10-30 and
	 * 2026-11-03). A profit in percent is taken of this amount. A design
	 * with one size has that size's base price. With sides per size, only the
	 * areas of one size count: the other sizes' sides are other products.
	 *
	 * @param BaseProduct              $base   Base product.
	 * @param array<mixed>|string      $design The design, or its JSON.
	 * @param array<mixed>|string|null $sizes  The chosen sizes, or their JSON.
	 * @param string|null              $color  A colour: the price of its own design (ADR-096); null for the headline price.
	 * @param array<mixed>|string|null $colors The chosen colours, or their JSON: the headline price is the highest of their designs.
	 */
	public static function secured_base( BaseProduct $base, array|string $design, array|string|null $sizes = null, ?string $color = null, array|string|null $colors = null ): int {
		$decoded = is_string( $design ) ? json_decode( $design, true ) : $design;
		$decoded = is_array( $decoded ) ? $decoded : array();

		// A colour has the price of its own design (the owner's choice 2026-11-07, ADR-096).
		if ( null !== $color ) {
			return self::part_base( $base, ColorDesigns::part( $decoded, ColorDesigns::part_of( $decoded, $color ) ), $sizes );
		}

		if ( ! ColorDesigns::has_any( $decoded ) ) {
			return self::part_base( $base, $decoded, $sizes );
		}

		// The headline price of colour designs is the highest of the designs in use.
		$chosen = is_string( $colors ) ? json_decode( $colors, true ) : $colors;
		$ids    = is_array( $chosen ) ? array_map( 'strval', array_keys( ColorDesigns::parts( $decoded, array_values( array_filter( $chosen, 'is_string' ) ) ) ) ) : ColorDesigns::ids( $decoded );
		$prices = array_map( static fn( string $id ): int => self::part_base( $base, ColorDesigns::part( $decoded, $id ), $sizes ), $ids );

		return array() === $prices ? self::part_base( $base, $decoded, $sizes ) : max( $prices );
	}

	/**
	 * The secured base price of one design (the shared one or a colour design).
	 *
	 * @param BaseProduct              $base   Base product.
	 * @param array<mixed>             $design The design as a document of its own.
	 * @param array<mixed>|string|null $sizes  The chosen sizes, or their JSON.
	 */
	private static function part_base( BaseProduct $base, array $design, array|string|null $sizes ): int {
		$chosen = is_string( $sizes ) ? json_decode( $sizes, true ) : $sizes;
		$size   = is_array( $chosen ) && 1 === count( $chosen ) ? reset( $chosen ) : null;
		$extra  = $base->extra_amount( SubmissionFiles::designed_sides( $design ), is_array( $chosen ) ? array_values( array_filter( $chosen, 'is_string' ) ) : null );

		return $base->price_of( is_string( $size ) ? $size : null ) + $extra;
	}

	/**
	 * The price of each chosen colour and size when colours have designs of
	 * their own (ADR-096); empty otherwise, so size_prices() applies. A size
	 * has its own base price only on a base product with prices per size.
	 *
	 * @param BaseProduct $base         Base product.
	 * @param int         $creator_id   Owner.
	 * @param string      $design       The design's JSON.
	 * @param string      $sizes        The chosen sizes' JSON.
	 * @param string      $colors       The chosen colours' JSON.
	 * @param string      $profit_kind  `percent` or `fixed`.
	 * @param string      $profit_value The percent or the amount (decimal).
	 * @param int         $decimals     Store precision.
	 * @param string|null $extras       The ticked values of the third choice as JSON; null for all (phase 81).
	 * @return array<string, array<string, DesignerPrice>> Prices by colour and size, and by price_key() of a size and a value of the third choice.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public static function color_prices( BaseProduct $base, int $creator_id, string $design, string $sizes, string $colors, string $profit_kind, string $profit_value, int $decimals, ?string $extras = null ): array {
		$decoded = json_decode( $design, true );
		$chosen  = json_decode( $sizes, true );
		$keys    = json_decode( $colors, true );
		$prices  = array();

		if ( ! is_array( $decoded ) || ! ColorDesigns::has_any( $decoded ) || ! is_array( $chosen ) || ! is_array( $keys ) ) {
			return $prices;
		}

		$chosen = array_values( array_filter( $chosen, 'is_string' ) );

		foreach ( array_filter( $keys, 'is_string' ) as $color ) {
			foreach ( $chosen as $size ) {
				$secured                   = self::secured_base( $base, $decoded, array() === $base->size_prices ? $chosen : array( $size ), $color );
				$prices[ $color ][ $size ] = self::compute( $creator_id, SalesAmount::format( $secured ), $profit_kind, $profit_value, $base->currency, $decimals );

				foreach ( self::extra_units( $base, $size, $extras ) as $key => $units ) {
					$prices[ $color ][ $key ] = self::compute( $creator_id, SalesAmount::format( $secured + $units ), $profit_kind, $profit_value, $base->currency, $decimals );
				}
			}
		}

		return $prices;
	}

	/**
	 * What the shop stores of the prices per colour and size: the base price
	 * by colour and size (ADR-096).
	 *
	 * @param array<string, array<string, DesignerPrice>> $prices Prices by colour and size.
	 */
	public static function color_bases( array $prices ): ?string {
		return array() === $prices ? null : (string) wp_json_encode( array_map( static fn( array $sizes ): array => array_map( static fn( DesignerPrice $price ): string => SalesAmount::format( $price->base_units ), $sizes ), $prices ) );
	}

	/**
	 * The price of each chosen size; empty with one price for all sizes.
	 *
	 * @param BaseProduct $base         Base product.
	 * @param int         $creator_id   Owner.
	 * @param string      $design       The design's JSON.
	 * @param string      $sizes        The chosen sizes' JSON.
	 * @param string      $profit_kind  `percent` or `fixed`.
	 * @param string      $profit_value The percent or the amount (decimal).
	 * @param int         $decimals     Store precision.
	 * @param string|null $extras       The ticked values of the third choice as JSON; null for all (phase 81).
	 * @return array<string, DesignerPrice> By size, and by price_key() of a size and a value of the third choice.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public static function size_prices( BaseProduct $base, int $creator_id, string $design, string $sizes, string $profit_kind, string $profit_value, int $decimals, ?string $extras = null ): array {
		$chosen = json_decode( $sizes, true );
		$prices = array();

		// Phase 81: a third choice prices every size, since its values add to the size's price.
		if ( ( array() === $base->size_prices && null === $base->extra ) || ! is_array( $chosen ) ) {
			return $prices;
		}

		$chosen = array_values( array_filter( $chosen, 'is_string' ) );

		foreach ( $chosen as $size ) {
			// Without prices per size every size keeps the headline price, as with colour designs.
			$secured         = self::secured_base( $base, $design, array() === $base->size_prices ? $chosen : array( $size ) );
			$prices[ $size ] = self::compute( $creator_id, SalesAmount::format( $secured ), $profit_kind, $profit_value, $base->currency, $decimals );

			foreach ( self::extra_units( $base, $size, $extras ) as $key => $units ) {
				$prices[ $key ] = self::compute( $creator_id, SalesAmount::format( $secured + $units ), $profit_kind, $profit_value, $base->currency, $decimals );
			}
		}

		return $prices;
	}

	/**
	 * The key a size and a value of the third choice are priced by: the size
	 * for none. The standard value has no price of its own, so a lookup by
	 * this key falls back to the size's (phase 81, ADR-143).
	 *
	 * @param string $size  Size.
	 * @param string $value Value key; '' for none.
	 */
	public static function price_key( string $size, string $value ): string {
		return '' === $value ? $size : $size . BaseExtra::SEPARATOR . $value;
	}

	/**
	 * What each offered value of the third choice other than the standard
	 * adds to a size's base price, by its price key (phase 81).
	 *
	 * @param BaseProduct $base   Base product.
	 * @param string      $size   Size.
	 * @param string|null $extras The ticked values as JSON; null for all.
	 * @return array<string, int>
	 */
	public static function extra_units( BaseProduct $base, string $size, ?string $extras ): array {
		$extra = $base->extra;

		if ( null === $extra ) {
			return array();
		}

		$units = array();

		foreach ( $extra->in_size( $size, self::extras( $extras ) ) as $key ) {
			if ( $key !== $extra->first() ) {
				$units[ $extra->price_key( $size, $key ) ] = $extra->value( $key )['units'] ?? 0;
			}
		}

		return $units;
	}

	/**
	 * The ticked values of the third choice, or null for all (phase 81).
	 *
	 * @param string|null $json Stored JSON.
	 * @return list<string>|null
	 */
	public static function extras( ?string $json ): ?array {
		$decoded = null === $json ? null : json_decode( $json, true );

		return is_array( $decoded ) ? array_values( array_filter( $decoded, 'is_string' ) ) : null;
	}

	/**
	 * What the shop stores of the prices per size: the base price by size.
	 *
	 * @param array<string, DesignerPrice> $prices Prices by size.
	 */
	public static function size_bases( array $prices ): ?string {
		return array() === $prices ? null : (string) wp_json_encode( array_map( static fn( DesignerPrice $price ): string => SalesAmount::format( $price->base_units ), $prices ) );
	}

	/**
	 * The price from a base price and a profit setting.
	 *
	 * @param int    $creator_id   Owner.
	 * @param string $base_price   Base price incl. VAT (decimal).
	 * @param string $profit_kind  `percent` of the base price or `fixed` amount.
	 * @param string $profit_value The percent or the amount incl. VAT (decimal, ≥ 0).
	 * @param string $currency     Currency of the base price.
	 * @param int    $decimals     Store precision.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public static function compute( int $creator_id, string $base_price, string $profit_kind, string $profit_value, string $currency, int $decimals ): DesignerPrice {
		$step  = PricingMath::step( $decimals );
		$base  = SalesAmount::parse( $base_price );
		$value = SalesAmount::parse( $profit_value );

		if ( $base < 0 || $value < 0 ) {
			throw new InvalidArgumentException( 'A designer price cannot be negative.' );
		}

		// The base price is rounded up, so the company never gets less than it set.
		$base   = intdiv( $base + $step - 1, $step ) * $step;
		$profit = match ( $profit_kind ) {
			'percent' => PricingMath::mul_div_round( $base, $value, self::PERCENT_BASIS * $step ) * $step,
			'fixed'   => PricingMath::mul_div_round( $value, 1, $step ) * $step,
			default   => throw new InvalidArgumentException( 'Unknown profit kind.' ),
		};

		return new DesignerPrice( $creator_id, $base, $profit, $currency );
	}
}
