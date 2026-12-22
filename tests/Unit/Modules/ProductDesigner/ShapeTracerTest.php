<?php
/**
 * Tracing a model's shape from a mask, a template or a measuring photo
 * (phase 84, ADR-146).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Providers\ShapeMeasure;
use MerchBoard\Modules\ProductDesigner\Providers\ShapeTracer;
use MerchBoard\Tests\Unit\Support\Photo;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( ShapeTracer::class )]
#[CoversClass( ShapeMeasure::class )]
final class ShapeTracerTest extends TestCase {

	/**
	 * A mask: printed inside a margin, with a hole near the top left.
	 *
	 * @return list<string>
	 */
	private static function mask(): array {
		$rows = array();

		for ( $y = 0; $y < 60; $y++ ) {
			$row = '';

			for ( $x = 0; $x < 40; $x++ ) {
				$printed = $x >= 4 && $x < 36 && $y >= 3 && $y < 57;
				$hole    = $x >= 8 && $x < 18 && $y >= 6 && $y < 18;
				$row    .= $printed && ! $hole ? '1' : '0';
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * The bounds of points.
	 *
	 * @param list<array{0: float, 1: float}> $points Points.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function bounds( array $points ): array {
		$xs = array_column( $points, 0 );
		$ys = array_column( $points, 1 );

		return array( min( 2.0, ...$xs ), min( 2.0, ...$ys ), max( -1.0, ...$xs ), max( -1.0, ...$ys ) );
	}

	public function test_a_mask_gives_its_outline_and_holes(): void {
		$shape = ShapeTracer::trace( self::mask() );

		self::assertNotNull( $shape );
		self::assertCount( 1, $shape['holes'] );

		[ $left, $top, $right, $bottom ] = self::bounds( $shape['outline'] );

		self::assertEqualsWithDelta( 4.5 / 40, $left, 0.02 );
		self::assertEqualsWithDelta( 3.5 / 60, $top, 0.02 );
		self::assertEqualsWithDelta( 35.5 / 40, $right, 0.02 );
		self::assertEqualsWithDelta( 56.5 / 60, $bottom, 0.02 );

		[ $left, $top ] = self::bounds( $shape['holes'][0] );

		self::assertEqualsWithDelta( 7.5 / 40, $left, 0.03 );
		self::assertEqualsWithDelta( 5.5 / 60, $top, 0.03 );
	}

	public function test_too_little_printed_is_no_shape(): void {
		self::assertNull( ShapeTracer::trace( array_fill( 0, 20, str_repeat( '0', 20 ) ) ) );
		self::assertNull( ShapeTracer::trace( array( '11', '11' ) ) );
		self::assertNull( ShapeTracer::trace( array( '111', '11', '111' ) ), 'Rows of another length.' );
	}

	public function test_a_template_is_read_by_its_black_lines(): void {
		$image = imagecreatefromstring(
			Photo::png(
				120,
				200,
				array( 255, 255, 255 ),
				array(
					array( 12, 10, 96, 180, array( 0, 0, 0 ) ),
					array( 14, 12, 92, 176, array( 255, 255, 255 ) ),
					array( 24, 20, 36, 40, array( 0, 0, 0 ) ),
					array( 26, 22, 32, 36, array( 190, 190, 190 ) ),
				)
			)
		);

		self::assertNotFalse( $image );

		$shape = ShapeTracer::trace( ShapeTracer::template_mask( $image ) );

		self::assertNotNull( $shape );
		self::assertCount( 1, $shape['holes'], 'The grey part inside its own lines is the hole.' );
		self::assertEqualsWithDelta( 0.1, self::bounds( $shape['outline'] )[0], 0.02 );
		self::assertEqualsWithDelta( 0.2, self::bounds( $shape['holes'][0] )[0], 0.03 );
	}

	public function test_a_straight_photo_of_the_pattern_is_measured(): void {
		$pattern = imagecreatefromstring( (string) ShapeMeasure::pattern( 300, 540 ) );
		$photo   = imagecreatetruecolor( 600, 800 );

		self::assertNotFalse( $pattern );
		self::assertNotFalse( $photo );

		$grey = (int) imagecolorallocate( $photo, 200, 200, 200 );

		imagefill( $photo, 0, 0, $grey );
		imagecopy( $photo, $pattern, 150, 130, 0, 0, 300, 540 );
		// What the case does not show of the print area, and its camera hole.
		imagefilledrectangle( $photo, 150, 130, 449, 189, $grey );
		imagefilledrectangle( $photo, 150, 661, 449, 669, $grey );
		imagefilledrectangle( $photo, 150, 130, 189, 669, $grey );
		imagefilledrectangle( $photo, 410, 130, 449, 669, $grey );
		imagefilledrectangle( $photo, 220, 230, 290, 300, (int) imagecolorallocate( $photo, 120, 120, 120 ) );

		$read = ShapeMeasure::read( $photo, 300 / 540 );

		self::assertTrue( $read['ok'], (string) wp_json_encode( $read['checks'] ) );
		self::assertNotNull( $read['shape'] );
		self::assertSame( 1, $read['checks']['holes'] );
		self::assertGreaterThanOrEqual( 5, $read['checks']['lines_x'] );

		[ $left ] = self::bounds( $read['shape']['outline'] );

		self::assertEqualsWithDelta( 40 / 300, $left, 0.03, 'The outline is where the case starts showing the print area.' );
	}

	public function test_an_older_model_s_front_and_side_photo_is_cut_to_the_back(): void {
		$pattern = imagecreatefromstring( (string) ShapeMeasure::pattern( 300, 540 ) );
		$photo   = imagecreatetruecolor( 900, 800 );

		self::assertNotFalse( $pattern );
		self::assertNotFalse( $photo );

		$white = (int) imagecolorallocate( $photo, 255, 255, 255 );
		$grey  = (int) imagecolorallocate( $photo, 200, 200, 200 );

		imagefill( $photo, 0, 0, $white );
		// The case straight on at the left.
		imagefilledrectangle( $photo, 140, 120, 459, 679, $grey );
		imagecopy( $photo, $pattern, 150, 130, 0, 0, 300, 540 );
		imagefilledrectangle( $photo, 150, 130, 449, 189, $grey );
		imagefilledrectangle( $photo, 150, 661, 449, 669, $grey );
		imagefilledrectangle( $photo, 150, 130, 189, 669, $grey );
		imagefilledrectangle( $photo, 410, 130, 449, 669, $grey );
		imagefilledrectangle( $photo, 220, 230, 290, 300, (int) imagecolorallocate( $photo, 120, 120, 120 ) );
		// Its edge at the right: dark, with the print's lines squeezed.
		imagefilledrectangle( $photo, 700, 120, 739, 679, (int) imagecolorallocate( $photo, 40, 40, 40 ) );
		imagecopyresized( $photo, $pattern, 710, 130, 0, 0, 20, 540, 300, 540 );

		$back = ShapeMeasure::widest( $photo );

		self::assertEqualsWithDelta( 328, imagesx( $back ), 2, 'The back with a small margin.' );

		$read = ShapeMeasure::read( $back, 300 / 540 );

		self::assertTrue( $read['ok'], (string) wp_json_encode( $read['checks'] ) );
		self::assertSame( 1, $read['checks']['holes'] );
	}

	public function test_a_photo_without_the_pattern_is_unsure(): void {
		$photo = imagecreatetruecolor( 300, 500 );

		self::assertNotFalse( $photo );

		imagefill( $photo, 0, 0, (int) imagecolorallocate( $photo, 200, 200, 200 ) );

		$read = ShapeMeasure::read( $photo, 0.55 );

		self::assertFalse( $read['ok'] );
		self::assertNull( $read['shape'] );
	}
}
