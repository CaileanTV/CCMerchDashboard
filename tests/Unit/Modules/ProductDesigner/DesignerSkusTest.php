<?php
/**
 * Tests for DesignerSkus.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSkus;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\GuardedProduct;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Tests\Unit\Support\FakeJobQueue;
use MerchBoard\Tests\Unit\Support\RecordingLogger;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The products from before get their SKUs once, only with the SKU plugin (ADR-162).
 */
#[CoversClass( DesignerSkus::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class DesignerSkusTest extends TestCase {

	public function test_without_the_plugin_the_job_waits(): void {
		Functions\when( 'get_option' )->justReturn( 0 );
		$queue = new FakeJobQueue();
		$job   = new DesignerSkus( $this->createStub( DesignerProductRepository::class ), $this->createStub( DesignerProductGuard::class ), $this->createStub( WooCommerceDesignerWriter::class ), $queue, new RecordingLogger() );

		$job->start();
		$job->run( 0 );

		self::assertSame( array(), $queue->pending_hooks() );
	}

	public function test_only_live_products_are_filled_and_a_large_one_takes_more_runs(): void {
		Functions\when( 'skuautoffxf_all_settings' )->justReturn( array() );
		Functions\when( 'get_option' )->justReturn( 0 );
		$row  = static fn( int $id, string $status ): array => array(
			'id'         => $id,
			'creator_id' => 7,
			'base_id'    => 1,
			'status'     => $status,
		);
		$rows = array( $row( 1, 'draft' ), $row( 2, DesignerProductRepository::LIVE ), $row( 3, DesignerProductRepository::LIVE ) );

		$products = $this->createStub( DesignerProductRepository::class );
		$products->method( 'name_batch' )->willReturnCallback( static fn( int $after ): array => array_values( array_filter( $rows, static fn( array $r ): bool => $r['id'] > $after ) ) );
		$products->method( 'lock_product' )->willReturn( true );
		$guard = $this->createStub( DesignerProductGuard::class );
		$guard->method( 'for_row' )->willReturnCallback( static fn( int $id ): GuardedProduct => new GuardedProduct( $id, 100 + $id, 7 ) );
		$filled = array();
		$rounds = 0;
		$writer = $this->createStub( WooCommerceDesignerWriter::class );
		$writer->method( 'fill_skus' )->willReturnCallback(
			static function ( GuardedProduct $proof ) use ( &$filled, &$rounds ): bool {
				$filled[] = $proof->wc_product_id;

				return 103 !== $proof->wc_product_id || ++$rounds > 1;
			}
		);
		$queue = new FakeJobQueue();
		$job   = new DesignerSkus( $products, $guard, $writer, $queue, new RecordingLogger() );

		$job->run( 0 );
		self::assertSame( array( DesignerSkus::HOOK ), $queue->pending_hooks(), 'The third product has more variations.' );

		Functions\expect( 'update_option' )->once()->with( DesignerSkus::OPTION, 1, true );
		$job->run( 2 );
		self::assertSame( array( 102, 103, 103 ), $filled );
	}
}
