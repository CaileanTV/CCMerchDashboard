<?php
/**
 * SKUs in the format of "Easy Auto SKU Generator for WooCommerce".
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\WooCommerce;

use WC_Data_Exception;
use WC_Product;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-162: that plugin makes an SKU only in the browser, on WooCommerce' edit
 * page and in its bulk tool, so a product made by Merch Dashboard never got
 * one. While it is active, its settings decide the SKU here too: prefix,
 * random characters, product id, suffix (`CCM` + `15129` + `35988`), and each
 * variation gets the product's with its separator and a number (`_var_01`).
 *
 * An SKU is only given to a product without one, never changed: orders and
 * the bookkeeping may have it. Read from the plugin's options, not made by
 * its functions, which differ between its versions. The caller saves.
 */
final class ProductSkus {

	private const TRIES = 10;

	/**
	 * The last number given.
	 *
	 * @var int
	 */
	private int $last = 0;

	/**
	 * Constructor.
	 *
	 * @phpstan-param list<string> $skus
	 *
	 * @param string   $product_sku The product's SKU.
	 * @param string[] $skus        The SKUs its variations have.
	 * @param int      $total       How many variations it has or gets (the number's width, as the plugin's).
	 */
	public function __construct( private string $product_sku, array $skus, private int $total ) {
		if ( '' === $product_sku || ! self::active() ) {
			return;
		}

		$start = $product_sku . self::separator();

		foreach ( $skus as $sku ) {
			$number = str_starts_with( $sku, $start ) ? substr( $sku, strlen( $start ) ) : '';

			if ( '' !== $number && strlen( $number ) < 7 && ctype_digit( $number ) ) {
				$this->last = max( $this->last, (int) $number );
			}
		}
	}

	/**
	 * Whether the plugin is active (its settings page's function, or the newer one).
	 */
	public static function active(): bool {
		return function_exists( 'skuautoffxf_all_settings' ) || function_exists( 'ffxf_generate_random_sku_core' );
	}

	/**
	 * Gives a saved product an SKU when it has none.
	 *
	 * @param WC_Product $product The product (not a variation).
	 * @return bool Whether it got one and must be saved.
	 */
	public static function fill( WC_Product $product ): bool {
		if ( ! self::active() || $product->get_id() < 1 || '' !== $product->get_sku( 'edit' ) ) {
			return false;
		}

		for ( $try = 0; $try < self::TRIES; $try++ ) {
			$sku = self::make( $product );

			if ( '' === $sku ) {
				return false;
			}

			if ( ! self::in_use( $sku ) && self::set( $product, $sku ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether any product or variation has an SKU, also one in the trash,
	 * which may come back.
	 *
	 * @param string $sku The SKU.
	 */
	private static function in_use( string $sku ): bool {
		return array() !== get_posts(
			array(
				'post_type'        => array( 'product', 'product_variation' ),
				'post_status'      => array( 'publish', 'private', 'draft', 'pending', 'future', 'trash' ),
				'fields'           => 'ids',
				'numberposts'      => 1,
				'suppress_filters' => true,
				'meta_key'         => '_sku', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once per new product.
				'meta_value'       => $sku, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Once per new product.
			)
		);
	}

	/**
	 * Whether a variation has no SKU of its own.
	 *
	 * @param WC_Product_Variation $variation The variation, also a new one.
	 */
	public function lacks( WC_Product_Variation $variation ): bool {
		return '' !== $this->product_sku && self::active() && ( 0 === $variation->get_id() || '' === $variation->get_sku( 'edit' ) );
	}

	/**
	 * Gives a variation the next number; a number another product has is passed over.
	 *
	 * @param WC_Product_Variation $variation The variation.
	 */
	public function give( WC_Product_Variation $variation ): void {
		for ( $try = 0; $try < self::TRIES; $try++ ) {
			++$this->last;

			if ( self::set( $variation, $this->product_sku . self::separator() . sprintf( $this->total < 100 ? '%02d' : '%03d', $this->last ) ) ) {
				return;
			}
		}
	}

	/**
	 * Sets an SKU; false when another product has it. WooCommerce' own check
	 * is switched off by the plugin's setting for identical SKUs, so its
	 * index is asked first.
	 *
	 * @param WC_Product $product The product.
	 * @param string     $sku     The SKU.
	 */
	private static function set( WC_Product $product, string $sku ): bool {
		if ( ! in_array( (int) wc_get_product_id_by_sku( $sku ), array( 0, $product->get_id() ), true ) ) {
			return false;
		}

		try {
			$product->set_sku( $sku );
		} catch ( WC_Data_Exception ) {
			return false;
		}

		return true;
	}

	/**
	 * A new SKU from the plugin's settings.
	 *
	 * @param WC_Product $product The product.
	 */
	private static function make( WC_Product $product ): string {
		$format = self::option( 'skuautoffxf_letters_and_numbers' );

		if ( 'ffxf_slug' === $format ) {
			return $product->get_slug( 'edit' );
		}

		$characters = match ( $format ) {
			'ffxf_letters' => 'QWERTYUIOPASDFGHJKLZXCVBNM',
			'ffxf_landnum' => '123456789QWERTYUIOPASDFGHJKLZXCVBNM',
			default        => '123456789',
		};
		$length = self::option( 'skuautoffxf_auto_number' );
		$random = '';

		for ( $index = min( 20, is_numeric( $length ) ? (int) $length : 5 ); $index > 0; $index-- ) {
			$random .= $characters[ wp_rand( 0, strlen( $characters ) - 1 ) ];
		}

		return self::option( 'skuautoffxf_auto_prefix' ) . $random . ( 'yes' === self::option( 'skuautoffxf_auto_ID' ) ? $product->get_id() : '' ) . self::option( 'skuautoffxf_suffix' ) . self::option( 'skuautoffxf_number_dop' );
	}

	/**
	 * What stands between the product's SKU and the variation's number.
	 */
	private static function separator(): string {
		$separator = '' === self::option( 'skuautoffxf_variation_settings' ) ? '' : self::option( 'skuautoffxf_variation_separator' );

		return '' === $separator ? '-' : $separator;
	}

	/**
	 * One of the plugin's settings as text.
	 *
	 * @param string $name Option.
	 */
	private static function option( string $name ): string {
		$value = get_option( $name, '' );

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
