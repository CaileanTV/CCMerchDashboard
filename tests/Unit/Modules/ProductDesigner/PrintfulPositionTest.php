<?php
/**
 * The inches a Printful v2 layer is sent with.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulMockups;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintfulMockups::class )]
final class PrintfulPositionTest extends TestCase {

	public function test_the_stg_label_fits_printfuls_area_in_its_files_shape(): void {
		// Printful's area 1.2533" is 31.83 mm, kept as 32 mm; 32 mm sent back as 1.26" was refused (stg 2026-12-17).
		$position = PrintfulMockups::position( 32, 13, 189, 77 );

		self::assertLessThanOrEqual( 1.2533, $position['left'] + $position['width'] );
		self::assertEqualsWithDelta( 189 / 77, $position['width'] / $position['height'], 0.001, 'Printful refused 2.45 against 2.52 (stg 2026-12-17).' );
		self::assertGreaterThan( 1.2533 - 0.06, $position['width'] );
	}

	public function test_a_phone_model_s_file_fills_its_whole_print_area(): void {
		// Printful's print sizes of its phone cases (2026-12-28), as an import keeps them.
		foreach ( array( array( 2.93, 6.1 ), array( 3.12, 6.5 ), array( 4.64, 7.4 ), array( 5.71, 7.4 ), array( 4.65, 7.68 ), array( 4.43, 7.32 ), array( 4.49, 7.56 ) ) as [ $width, $height ] ) {
			$model    = ModelFrames::formats( array( 'iPhone 15' => array( (int) round( $width * 300 ), (int) round( $height * 300 ) ) ), 300 )['formats']['iPhone 15'];
			$position = PrintfulMockups::model_position( $model['width_mm'], $model['height_mm'], (int) round( $width * 300 ), (int) round( $height * 300 ) );

			self::assertEqualsWithDelta( array( $width - 0.005, $height - 0.005, 0.0, 0.0 ), array_values( $position ), 0.00001, "{$width}\" × {$height}\"" );
		}

		// The catalogue's 5.71" was 5.70667" in the mockup task that refused 5.71" (live 2026-12-30).
		$tough = ModelFrames::formats( array( 'iPhone 15' => array( 1713, 2220 ) ), 300 )['formats']['iPhone 15'];

		self::assertLessThanOrEqual( 5.70666, PrintfulMockups::model_position( $tough['width_mm'], $tough['height_mm'], 1713, 2220 )['width'] );

		$other = PrintfulMockups::model_position( 74.4, 154.9, 1000, 1000 );

		self::assertSame( $other['width'], $other['height'], 'A file of another shape keeps it.' );
		self::assertEqualsWithDelta( ( 6.1 - 2.93 ) / 2, $other['top'], 0.001 );
	}

	public function test_every_area_takes_the_layer_in_its_files_shape_inside_the_area(): void {
		foreach ( array( 100, 150, 300 ) as $dpi ) {
			for ( $width = 0.3; $width <= 60; $width += 0.0731 ) {
				$height   = 0.3 + fmod( $width * 7.3, 30 );
				$mm_w     = (int) round( $width * 25.4 );
				$mm_h     = (int) round( $height * 25.4 );
				$px_w     = (int) round( $mm_w * $dpi / 25.4 );
				$px_h     = (int) round( $mm_h * $dpi / 25.4 );
				$position = PrintfulMockups::position( $mm_w, $mm_h, $px_w, $px_h );
				$label    = "{$width}\" × {$height}\" at {$dpi} dpi";

				self::assertLessThanOrEqual( $width, $position['left'] + $position['width'], $label );
				self::assertLessThanOrEqual( $height, $position['top'] + $position['height'], $label );
				self::assertEqualsWithDelta( $px_w / $px_h, $position['width'] / $position['height'], 0.002 * $px_w / $px_h, $label );
				self::assertGreaterThanOrEqual( 0.0, min( $position['top'], $position['left'] ), $label );
			}
		}
	}
}
