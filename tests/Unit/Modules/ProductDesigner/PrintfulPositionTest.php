<?php
/**
 * The inches a Printful v2 layer is sent with.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Providers\PrintfulMockups;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintfulMockups::class )]
final class PrintfulPositionTest extends TestCase {

	public function test_the_stg_label_fits_printfuls_area(): void {
		// Printful's area 1.2533" is 31.83 mm, kept as 32 mm; 32 mm sent back as 1.26" was refused (stg 2026-12-17).
		self::assertSame(
			array(
				'width'  => 1.24,
				'height' => 1.24,
				'top'    => 0,
				'left'   => 0,
			),
			PrintfulMockups::position( 32, 32 )
		);
	}

	public function test_every_area_takes_the_layer_at_most_a_mm_smaller(): void {
		for ( $inches = 0.1; $inches <= 80; $inches += 0.0137 ) {
			$position = PrintfulMockups::position( (int) round( $inches * 25.4 ), (int) round( $inches * 25.4 ) );

			self::assertLessThanOrEqual( $inches, $position['width'], "{$inches}\"" );
			self::assertLessThanOrEqual( $inches, $position['height'], "{$inches}\"" );
			self::assertGreaterThan( $inches - 1.05 / 25.4, $position['width'], "{$inches}\"" );
		}
	}
}
