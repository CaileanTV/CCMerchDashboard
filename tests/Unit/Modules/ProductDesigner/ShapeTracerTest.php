<?php
/**
 * Tracing a model's shape from a mask, a template or a measuring photo
 * (phase 84, ADR-146).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use GdImage;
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

	/**
	 * A photo of the pattern on a case with a camera hole.
	 *
	 * @param int $width   The print area's width in the photo (300 is straight on).
	 * @param int $magenta How far the magenta line across is moved, in photo pixels.
	 */
	private static function pattern_photo( int $width, int $magenta ): GdImage {
		$pattern = imagecreatefromstring( (string) ShapeMeasure::pattern( 300, 540 ) );
		$photo   = imagecreatetruecolor( 600, 800 );

		self::assertNotFalse( $pattern );
		self::assertNotFalse( $photo );

		$grey  = (int) imagecolorallocate( $photo, 200, 200, 200 );
		$left  = 150;
		$right = $left + $width - 1;

		imagefill( $photo, 0, 0, $grey );
		imagecopyresized( $photo, $pattern, $left, 130, 0, 0, $width, 540, 300, 540 );

		if ( 0 !== $magenta ) {
			$middle = (int) round( $left + $width / 2 );
			$green  = (int) imagecolorallocate( $photo, 0, 210, 60 );

			imagefilledrectangle( $photo, $middle - 2, 130, $middle + 1, 669, $green );
			imagefilledrectangle( $photo, $middle - 1 + $magenta, 130, $middle + $magenta, 669, (int) imagecolorallocate( $photo, 230, 0, 200 ) );
		}

		$inset = (int) round( 40 * $width / 300 );

		imagefilledrectangle( $photo, $left, 130, $right, 189, $grey );
		imagefilledrectangle( $photo, $left, 661, $right, 669, $grey );
		imagefilledrectangle( $photo, $left, 130, $left + $inset - 1, 669, $grey );
		imagefilledrectangle( $photo, $right - $inset + 1, 130, $right, 669, $grey );
		imagefilledrectangle( $photo, $left + 70, 230, $left + 140, 300, (int) imagecolorallocate( $photo, 120, 120, 120 ) );

		return $photo;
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

	public function test_a_turned_back_is_measured_only_with_the_side_photo_s_skew(): void {
		// The back 5 % narrower than its print area: a little turned.
		$read = ShapeMeasure::read( self::pattern_photo( 285, 0 ), 300 / 540 );

		self::assertFalse( $read['ok'], 'A straight-on photo may not be turned.' );
		self::assertEqualsWithDelta( 0.05, $read['checks']['skew'], 0.01 );

		$read = ShapeMeasure::read( self::pattern_photo( 285, 0 ), 300 / 540, ShapeMeasure::MAX_SKEW_SIDE );

		self::assertTrue( $read['ok'], (string) wp_json_encode( $read['checks'] ) );
		self::assertSame( 0.06, $read['checks']['most_skew'] );
	}

	public function test_a_stray_magenta_line_is_dropped_like_the_others(): void {
		$read = ShapeMeasure::read( self::pattern_photo( 300, 3 ), 300 / 540 );

		self::assertTrue( $read['ok'], (string) wp_json_encode( $read['checks'] ) );
		self::assertLessThanOrEqual( ShapeMeasure::MAX_STRAY, $read['checks']['stray'] );
	}

	public function test_straying_is_weighed_against_the_spacing_of_the_lines(): void {
		$pattern = imagecreatefromstring( (string) ShapeMeasure::pattern( 300, 540 ) );
		$photo   = imagecreatetruecolor( 600, 1300 );

		self::assertNotFalse( $pattern );
		self::assertNotFalse( $photo );

		$grey  = (int) imagecolorallocate( $photo, 200, 200, 200 );
		$green = (int) imagecolorallocate( $photo, 0, 210, 60 );
		$black = (int) imagecolorallocate( $photo, 0, 0, 0 );

		imagefill( $photo, 0, 0, $grey );
		// Twice as tall: the lines down are 108 px apart.
		imagecopyresized( $photo, $pattern, 150, 100, 0, 0, 300, 1080, 300, 540 );
		// The line at seven tenths down sits 3 px low (the most for 108 px is 3.2 px).
		imagefilledrectangle( $photo, 150, 854, 449, 860, $green );
		imagefilledrectangle( $photo, 150, 857, 449, 860, $black );
		imagefilledrectangle( $photo, 150, 100, 449, 219, $grey );
		imagefilledrectangle( $photo, 150, 100, 189, 1179, $grey );
		imagefilledrectangle( $photo, 410, 100, 449, 1179, $grey );
		imagefilledrectangle( $photo, 220, 300, 290, 400, (int) imagecolorallocate( $photo, 120, 120, 120 ) );

		$read = ShapeMeasure::read( $photo, 300 / 1080 );

		self::assertTrue( $read['ok'], (string) wp_json_encode( $read['checks'] ) );
		self::assertSame( 8, $read['checks']['lines_y'], 'The line is kept.' );
		self::assertGreaterThan( ShapeMeasure::MAX_STRAY, $read['checks']['stray'] );
	}

	public function test_a_notch_along_an_edge_does_not_round_the_corners(): void {
		// 100 × 200 cells, corners of radius 10, and a notch 3 deep and 40 long in the left edge (a button).
		$mask = array();

		for ( $y = 0; $y < 220; $y++ ) {
			$row = '';

			for ( $x = 0; $x < 120; $x++ ) {
				$in_x = min( $x - 10, 109 - $x );
				$in_y = min( $y - 10, 209 - $y );
				$in   = $in_x >= 0 && $in_y >= 0 && ( $in_x >= 10 || $in_y >= 10 || ( 10 - $in_x - 0.5 ) ** 2 + ( 10 - $in_y - 0.5 ) ** 2 <= 100 );
				$in   = $in && ! ( $x < 13 && $y >= 80 && $y < 120 );
				$row .= $in ? '1' : '0';
			}

			$mask[] = $row;
		}

		$shape = ShapeTracer::trace( $mask );

		self::assertNotNull( $shape );

		$top    = min( 1.0, ...array_column( $shape['outline'], 1 ) );
		$left   = min( 1.0, ...array_column( $shape['outline'], 0 ) );
		$edge   = array_filter( $shape['outline'], static fn( array $point ): bool => abs( $point[1] - $top ) < 1e-4 );
		$radius = ( min( 1.0, ...array_column( $edge, 0 ) ) - $left ) * 120;

		self::assertEqualsWithDelta( 10, $radius, 1.5, 'The corners keep their own radius.' );
	}

	public function test_a_lens_column_with_a_round_flash_keeps_its_flash(): void {
		// A case of 120 × 220 cells with a hole like Galaxy S24's: a pill 30 wide and a round flash at its side.
		$mask = array();

		for ( $y = 0; $y < 240; $y++ ) {
			$row = '';

			for ( $x = 0; $x < 140; $x++ ) {
				$pill  = $x >= 25 && $x < 55 && ( ( $y >= 40 && $y < 90 ) || ( $x - 39.5 ) ** 2 + ( $y - 40 ) ** 2 <= 225 || ( $x - 39.5 ) ** 2 + ( $y - 90 ) ** 2 <= 225 );
				$flash = ( $x - 58.0 ) ** 2 + ( $y - 50.0 ) ** 2 <= 64.0;
				$case  = $x >= 10 && $x < 130 && $y >= 10 && $y < 230;
				$row  .= $case && ! $pill && ! $flash ? '1' : '0';
			}

			$mask[] = $row;
		}

		$shape = ShapeTracer::trace( $mask );

		self::assertNotNull( $shape );
		self::assertCount( 1, $shape['holes'] );
		self::assertTrue( self::inside( array( 62 / 140, 50 / 240 ), $shape['holes'][0] ), 'The flash is kept.' );
		self::assertFalse( self::inside( array( 62 / 140, 80 / 240 ), $shape['holes'][0] ), 'Below the flash is printed.' );
		self::assertTrue( self::inside( array( 40 / 140, 27 / 240 ), $shape['holes'][0] ), 'The pill\'s round end.' );
		self::assertFalse( self::inside( array( 27 / 140, 27 / 240 ), $shape['holes'][0] ), 'Beside the round end is printed.' );
	}

	/**
	 * Whether a point lies inside a polygon (even-odd).
	 *
	 * @param array{0: float, 1: float}        $point   The point.
	 * @param array<array{0: float, 1: float}> $polygon The polygon.
	 */
	private static function inside( array $point, array $polygon ): bool {
		$polygon = array_values( $polygon );
		$count   = count( $polygon );
		$inside  = false;

		foreach ( $polygon as $index => [ $x, $y ] ) {
			[ $prev_x, $prev_y ] = $polygon[ ( $index + $count - 1 ) % $count ];

			if ( ( $y > $point[1] ) !== ( $prev_y > $point[1] ) && $point[0] < ( $prev_x - $x ) * ( $point[1] - $y ) / ( $prev_y - $y ) + $x ) {
				$inside = ! $inside;
			}
		}

		return $inside;
	}

	public function test_a_button_seen_along_the_edge_is_no_hole(): void {
		$photo = self::pattern_photo( 300, 0 );

		// A dark button 6 px wide and 60 px long just inside the left edge of what the case shows.
		imagefilledrectangle( $photo, 192, 400, 197, 459, (int) imagecolorallocate( $photo, 30, 30, 30 ) );

		$read = ShapeMeasure::read( $photo, 300 / 540 );

		self::assertTrue( $read['ok'], (string) wp_json_encode( $read['checks'] ) );
		self::assertNotNull( $read['shape'] );
		self::assertCount( 1, $read['shape']['holes'], 'Only the camera hole.' );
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
