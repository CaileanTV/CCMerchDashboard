<?php
/**
 * The digitization fee at checkout when a creator buys with their own code.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Fees;

use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\WooCommerce\CreatorCodes\CouponCode;
use MerchBoard\Modules\WooCommerce\CreatorCodes\CreatorCodeRepository;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use Throwable;
use WC_Cart;
use WC_Tax;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 66 (ADR-126): a creator buying their own product with their own code
 * (ADR-068) earns nothing on it, so a digitization fee charged from the
 * balance (ADR-086) would never be paid. With the code in the cart, every
 * waiting fee of that creator's products in the cart becomes a fee line, the
 * amount including VAT (the owner's choice 2026-12-05). The fee line keeps the
 * fees it pays; DesignerFees marks them paid once the order counts.
 *
 * Without the code nothing changes. A fee in another currency than the shop's
 * is left to the balance.
 */
class DesignerFeeCheckout {

	/**
	 * Order fee item meta: the ids of the fees the line pays (comma-separated).
	 */
	public const ITEM_META = '_merchboard_designer_fees';

	/**
	 * Cart fee id (WooCommerce's sanitized name).
	 */
	private const FEE_ID = 'merchboard-digitization-fee';

	/**
	 * The cart fee's key with the ids of the fees it pays.
	 */
	private const FEES = 'merchboard_fees';

	/**
	 * Constructor.
	 *
	 * @param DesignerFeeRepository     $fees     Fees.
	 * @param DesignerProductRepository $products Designer products.
	 * @param DesignerProductGuard      $guard    The legacy guard.
	 * @param CreatorCodeRepository     $codes    Creator codes.
	 * @param Logger                    $logger   Technical log.
	 */
	public function __construct(
		private DesignerFeeRepository $fees,
		private DesignerProductRepository $products,
		private DesignerProductGuard $guard,
		private CreatorCodeRepository $codes,
		private Logger $logger
	) {
	}

	/**
	 * Hooks the cart and the order.
	 */
	public function register(): void {
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fee' ) );
		add_action( 'woocommerce_checkout_create_order_fee_item', array( $this, 'remember' ), 10, 3 );
	}

	/**
	 * The waiting fees a cart pays: those of the products whose creator's
	 * own code is applied, each once.
	 *
	 * @param int[]              $product_ids The cart's products (parents).
	 * @param array<string, int> $coupons     Applied codes => coupon ids.
	 * @return list<array{id: int, creator_id: int, amount: string, currency: string}>
	 */
	public function fees_for( array $product_ids, array $coupons ): array {
		try {
			$creators = array();

			foreach ( $coupons as $code => $coupon_id ) {
				$registration = $this->codes->active_for_code( CouponCode::normalize( (string) $code ) );

				// The code must still be the creator's coupon (as CreatorProfitCoupon).
				if ( null !== $registration && $registration->coupon_id === $coupon_id ) {
					$creators[] = $registration->creator_id;
				}
			}

			if ( array() === $creators ) {
				return array();
			}

			$versions = array();

			foreach ( array_unique( $product_ids ) as $product_id ) {
				$version = $product_id > 0 && null !== $this->guard->guard( $product_id ) ? $this->products->live_for_shop_product( $product_id ) : null;

				if ( null !== $version ) {
					$versions[] = $version;
				}
			}

			return array_values( array_filter( $this->fees->waiting_of_versions( $versions ), static fn( array $fee ): bool => in_array( $fee['creator_id'], $creators, true ) ) );
		} catch ( Throwable $e ) {
			// The fee is then charged from the balance as before.
			$this->logger->error( 'The digitization fee could not be added to the cart.', array( 'exception' => $e::class ) );

			return array();
		}
	}

	/**
	 * `woocommerce_cart_calculate_fees`: the fee line, VAT included.
	 *
	 * @param mixed $cart The cart.
	 */
	public function add_fee( mixed $cart ): void {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		$products = array();
		$coupons  = array();

		foreach ( $cart->get_cart() as $line ) {
			$products[] = is_numeric( $line['product_id'] ?? null ) ? (int) $line['product_id'] : 0;
		}

		foreach ( $cart->get_coupons() as $code => $coupon ) {
			$coupons[ (string) $code ] = (int) $coupon->get_id();
		}

		$currency = get_woocommerce_currency();
		$units    = 0;
		$ids      = array();

		foreach ( $this->fees_for( $products, $coupons ) as $fee ) {
			if ( $fee['currency'] === $currency ) {
				$units = SalesAmount::add( $units, SalesAmount::parse( $fee['amount'] ) );
				$ids[] = $fee['id'];
			}
		}

		if ( $units < 1 ) {
			return;
		}

		$rates = wc_tax_enabled() ? WC_Tax::get_rates( '' ) : array();

		$cart->fees_api()->add_fee(
			array(
				'id'        => self::FEE_ID,
				'name'      => __( 'Digitization fee', 'merchboard' ),
				'amount'    => self::without_vat( $units, $rates ),
				'taxable'   => array() !== $rates,
				'tax_class' => '',
				// Kept on the cart fee (WooCommerce keeps extra keys) for remember().
				self::FEES  => implode( ',', $ids ),
			)
		);
	}

	/**
	 * `woocommerce_checkout_create_order_fee_item`: the order's fee line
	 * keeps the fees it pays.
	 *
	 * @param mixed $item    The order's fee item.
	 * @param mixed $fee_key The cart fee's key.
	 * @param mixed $fee     The cart fee.
	 */
	public function remember( mixed $item, mixed $fee_key, mixed $fee ): void {
		$id   = is_object( $fee ) && isset( $fee->id ) && is_string( $fee->id ) ? $fee->id : '';
		$fees = is_object( $fee ) && isset( $fee->{self::FEES} ) ? self::fee_ids( $fee->{self::FEES} ) : array();

		if ( self::FEE_ID !== $id || array() === $fees || ! is_object( $item ) || ! method_exists( $item, 'add_meta_data' ) ) {
			return;
		}

		$item->add_meta_data( self::ITEM_META, implode( ',', $fees ), true );
	}

	/**
	 * The fee ids stored on an order's fee line.
	 *
	 * @param mixed $meta The item meta.
	 * @return list<int>
	 */
	public static function fee_ids( mixed $meta ): array {
		if ( ! is_string( $meta ) || 1 !== preg_match( '/^\d{1,19}(,\d{1,19}){0,99}$/D', $meta ) ) {
			return array();
		}

		return array_values( array_unique( array_map( 'intval', explode( ',', $meta ) ) ) );
	}

	/**
	 * The fee without VAT, so WooCommerce's VAT makes it the amount including
	 * VAT (as GiftCodes' shipping credit).
	 *
	 * @param int                 $units The fee including VAT (SalesAmount units).
	 * @param array<mixed, mixed> $rates WooCommerce's tax rates; none: no VAT.
	 */
	public static function without_vat( int $units, array $rates ): float {
		$share = array_sum( array_map( static fn( mixed $rate ): float => is_array( $rate ) && is_numeric( $rate['rate'] ?? null ) ? (float) $rate['rate'] / 100 : 0.0, $rates ) );

		return round( $units / SalesAmount::SCALE / ( 1 + $share ), 4 );
	}
}
