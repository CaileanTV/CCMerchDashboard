<?php
/**
 * Tests for the paused discount code of a creator who is off the website.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\WooCommerce\GoLive;

use MerchBoard\Modules\WooCommerce\GoLive\OfflineCreators;
use MerchBoard\Tests\Unit\Support\RecordingLogger;
use MerchBoard\Tests\Unit\Support\RecordingWpdb;
use MerchBoard\Tests\Unit\Support\WcOrderStorage;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;
use WC_Cart;
use WC_Coupon;
use WC_Discounts;
use WC_Order;

/**
 * The code is refused in a cart only (ADR-156): an order that has it is
 * recalculated with it.
 */
#[CoversClass( OfflineCreators::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class OfflineCreatorsTest extends TestCase {

	private RecordingWpdb $wpdb;

	private OfflineCreators $offline;

	protected function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__, 4 ) . '/Fixtures/woocommerce-order.php';
		require_once dirname( __DIR__, 4 ) . '/Fixtures/woocommerce-coupon.php';
		WcOrderStorage::reset();

		$this->wpdb    = new RecordingWpdb();
		$this->offline = new OfflineCreators( $this->wpdb, new RecordingLogger() );
	}

	public function test_the_code_is_refused_in_a_cart(): void {
		$this->wpdb->var = '7';

		self::assertFalse( $this->offline->coupon( true, new WC_Coupon( 'NOVA10' ), new WC_Discounts( new WC_Cart() ) ) );
		self::assertSame( 'NOVA10', $this->wpdb->prepared[0]['args'][2] ?? null );
	}

	public function test_an_order_keeps_the_code(): void {
		$this->wpdb->var = '7';

		self::assertTrue( $this->offline->coupon( true, new WC_Coupon( 'NOVA10' ), new WC_Discounts( ( new ReflectionClass( WC_Order::class ) )->newInstanceWithoutConstructor() ) ) );
		self::assertSame( array(), $this->wpdb->prepared, 'Not even looked up.' );
	}

	public function test_other_codes_and_refusals_are_left_alone(): void {
		self::assertTrue( $this->offline->coupon( true, new WC_Coupon( 'SUMMER' ), new WC_Discounts( new WC_Cart() ) ) );
		self::assertFalse( $this->offline->coupon( false, new WC_Coupon( 'NOVA10' ), new WC_Discounts( new WC_Cart() ) ) );
		self::assertTrue( $this->offline->coupon( true ) );
	}
}
