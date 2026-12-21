<?php
/**
 * What a giveaway costs its creator.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\Community\Giveaways;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\Community\Gifting\GiftPurchase;
use MerchBoard\Modules\WooCommerce\Collections\DesignCollections;
use MerchBoard\Modules\WooCommerce\Pricing\CreatorProfitDiscount;
use WC_Product;
use WC_Product_Variable;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-110 pkt. 2: the code covers the product's cheapest variant and up to
 * 50 kr. of the shipping, like a Twitch gift. The creator pays the base
 * price (the price less the creator's own profit, so the creator neither
 * earns on the giveaway nor pays its own share) plus the 50 kr.
 *
 * Version 2.16.3 (owner 2026-12-21): when the variants cost different
 * amounts (a mug in two sizes), the creator chooses the variant the code
 * covers up to; the winner may choose any variant up to its price.
 */
final class GiveawayCost {

	/**
	 * Constructor.
	 *
	 * @param CreatorProfitDiscount $profit      The creator's profit of a unit.
	 * @param DesignCollections     $collections A collection is never given away (ADR-120).
	 */
	public function __construct( private CreatorProfitDiscount $profit, private DesignCollections $collections = new DesignCollections() ) {
	}

	/**
	 * The price of giving a product away now, or null when the product is not
	 * the creator's or cannot be bought.
	 *
	 * @param int $product_id   Parent product.
	 * @param int $creator_id   Creator.
	 * @param int $variation_id The variant the code covers up to; 0 for the cheapest.
	 * @return array{variation_id: int, unit_price: string, base_price: string, shipping: string, cost: string, currency: string}|null
	 *         Decimals: `unit_price` is what the code covers (incl. VAT), `base_price` the line's price in the shop
	 *         (as the shop enters prices), `cost` the base price incl. VAT plus the shipping.
	 * @throws DatabaseException When the pricing data cannot be read.
	 */
	public function quote( int $product_id, int $creator_id, int $variation_id = 0 ): ?array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof WC_Product || 'publish' !== $product->get_status() || ! $product->is_purchasable() || $this->collections->is_collection( $product_id ) ) {
			return null;
		}

		if ( $variation_id > 0 ) {
			// Only a variant the shop sells of this product.
			if ( ! array_key_exists( $variation_id, self::offered( $product ) ) ) {
				return null;
			}
		} else {
			$variation_id = GiftPurchase::cheapest( $product )[0];
		}

		$variant = $variation_id > 0 ? wc_get_product( $variation_id ) : $product;

		if ( ! $variant instanceof WC_Product || ! $variant->is_purchasable() ) {
			return null;
		}

		$price  = (float) $variant->get_price( 'edit' );
		$profit = $price > 0 ? $this->profit->per_unit( $product_id, $creator_id, $price, $variation_id ) : null;

		if ( null === $profit ) {
			return null;
		}

		$gross    = (float) wc_get_price_including_tax( $variant, array( 'price' => $price ) );
		$base     = max( 0.0, $price - $profit );
		$base_inc = $price > 0 ? $gross * $base / $price : 0.0;

		return array(
			'variation_id' => $variation_id,
			'unit_price'   => self::decimal( $gross ),
			'base_price'   => self::decimal( $base ),
			'shipping'     => self::decimal( (float) GiftPurchase::SHIPPING ),
			'cost'         => self::decimal( round( $base_inc, 2 ) + (float) GiftPurchase::SHIPPING ),
			'currency'     => get_woocommerce_currency(),
		);
	}

	/**
	 * The variants a creator can choose the code to cover up to: one per
	 * price, cheapest first, each named by what its variants have in common
	 * (a mug's "15 oz"). Empty when every variant costs the same.
	 *
	 * @param int $product_id Parent product.
	 * @param int $creator_id Creator.
	 * @return list<array{variation_id: int, label: string, cost: string}>
	 * @throws DatabaseException When the pricing data cannot be read.
	 */
	public function levels( int $product_id, int $creator_id ): array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof WC_Product_Variable ) {
			return array();
		}

		$groups = array();

		foreach ( self::offered( $product ) as $variation ) {
			$groups[ number_format( (float) $variation->get_price( 'edit' ), 4, '.', '' ) ][] = $variation;
		}

		if ( count( $groups ) < 2 ) {
			return array();
		}

		uksort( $groups, static fn( int|string $one, int|string $other ): int => (float) $one <=> (float) $other );
		$levels = array();

		foreach ( $groups as $variations ) {
			$quote = $this->quote( $product_id, $creator_id, (int) $variations[0]->get_id() );

			if ( null !== $quote ) {
				$levels[] = array(
					'variation_id' => (int) $variations[0]->get_id(),
					'label'        => self::label( $variations ),
					'cost'         => $quote['cost'],
				);
			}
		}

		return count( $levels ) < 2 ? array() : $levels;
	}

	/**
	 * The variants of a product the shop sells now, by id: those a customer
	 * can choose (GiftPurchase::cheapest() reads the same).
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, WC_Product>
	 */
	private static function offered( WC_Product $product ): array {
		$offered = array();

		if ( ! $product instanceof WC_Product_Variable ) {
			return $offered;
		}

		foreach ( $product->get_available_variations( 'objects' ) as $variation ) {
			if ( $variation instanceof WC_Product && $variation->is_purchasable() && $variation->is_in_stock() ) {
				$offered[ (int) $variation->get_id() ] = $variation;
			}
		}

		return $offered;
	}

	/**
	 * What the variants of one price have in common, e.g. "15 oz"; the first
	 * variant's values when they share nothing.
	 *
	 * @param WC_Product[] $variations Variants of one price.
	 */
	private static function label( array $variations ): string {
		$shown = array_map( self::values( ... ), $variations );
		$same  = $shown[0];

		foreach ( $shown as $values ) {
			$same = array_intersect_assoc( $same, $values );
		}

		$values = array() !== $same ? $same : $shown[0];

		return implode( ' / ', array_filter( $values, static fn( string $value ): bool => '' !== $value ) );
	}

	/**
	 * A variant's values as the shop shows them, by attribute.
	 *
	 * @param WC_Product $variation Variant.
	 * @return array<string, string>
	 */
	private static function values( WC_Product $variation ): array {
		$values = array();

		foreach ( $variation->get_attributes() as $name => $value ) {
			$name  = (string) $name;
			$value = (string) $value;
			$term  = '' !== $value && taxonomy_exists( $name ) ? get_term_by( 'slug', $value, $name ) : null;

			$values[ $name ] = $term instanceof WP_Term ? $term->name : $value;
		}

		return $values;
	}

	/**
	 * A decimal with 4 places.
	 *
	 * @param float $amount Amount.
	 */
	private static function decimal( float $amount ): string {
		return number_format( $amount, 4, '.', '' );
	}
}
