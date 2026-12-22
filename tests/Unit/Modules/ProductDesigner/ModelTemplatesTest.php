<?php
/**
 * Our own templates of the phone models (phase 84, ADR-146).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Bases\ModelTemplates;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( ModelTemplates::class )]
#[CoversClass( ModelShapes::class )]
final class ModelTemplatesTest extends TestCase {

	/**
	 * A shape with a camera hole at the top left.
	 *
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float}
	 */
	private static function shape(): array {
		return array(
			'outline' => array( array( 0.05, 0.03 ), array( 0.95, 0.03 ), array( 0.95, 0.97 ), array( 0.05, 0.97 ) ),
			'holes'   => array( array( array( 0.1, 0.05 ), array( 0.4, 0.05 ), array( 0.4, 0.2 ), array( 0.1, 0.2 ) ) ),
			'safe'    => 3.0,
		);
	}

	public function test_a_template_has_the_model_s_print_size_at_300_dpi(): void {
		self::assertSame( array( 827, 1654 ), ModelTemplates::pixels( 70.0, 140.0 ) );
		self::assertSame( array( 2000, 4000 ), ModelTemplates::pixels( 500.0, 1000.0 ), 'Large ones are made smaller.' );
	}

	public function test_the_svg_shades_what_is_not_printed_and_has_no_text(): void {
		$svg = ModelTemplates::svg( self::shape(), 70.0, 140.0 );

		self::assertStringContainsString( 'width="70mm" height="140mm" viewBox="0 0 827 1654"', $svg );
		self::assertStringContainsString( 'fill-rule="evenodd"', $svg, 'Outside the outline is shaded.' );
		self::assertSame( 3, substr_count( $svg, '<path' ), 'The shade, the hole and the outline.' );
		self::assertStringContainsString( 'stroke-dasharray', $svg, 'The safe distance.' );
		self::assertStringNotContainsString( '<text', $svg );
		self::assertSame( 2, substr_count( ModelTemplates::svg( null, 70.0, 140.0 ), '<path' ), 'The plain outline has no hole.' );
	}

	public function test_the_png_is_see_through_where_it_is_printed(): void {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			self::markTestSkipped( 'GD is not loaded.' );
		}

		$png   = ModelTemplates::png( self::shape(), 70.0, 140.0 );
		$image = imagecreatefromstring( $png );

		self::assertNotFalse( $image );
		self::assertSame( array( 827, 1654 ), array( imagesx( $image ), imagesy( $image ) ) );

		$alpha = static fn( int $x, int $y ): int => ( imagecolorat( $image, $x, $y ) >> 24 ) & 0x7F;

		self::assertSame( 127, $alpha( 413, 1000 ), 'Printed: see-through.' );
		self::assertSame( 83, $alpha( 10, 800 ), 'Outside the outline: shaded.' );
		self::assertSame( 83, $alpha( 200, 200 ), 'The camera hole: shaded.' );
		self::assertStringContainsString( 'pHYs', $png, 'With its dpi.' );

		$wrapped = imagecreatefromstring( ModelTemplates::png( self::shape(), 70.0, 140.0, true ) );

		self::assertNotFalse( $wrapped );
		self::assertSame( 99, ( imagecolorat( $wrapped, 10, 800 ) >> 24 ) & 0x7F, 'Around the edges: lighter, printed on the edge.' );
		self::assertSame( 83, ( imagecolorat( $wrapped, 200, 200 ) >> 24 ) & 0x7F, 'The camera hole is still cut out.' );
	}

	public function test_a_wrap_around_case_is_told_by_its_description(): void {
		self::assertTrue( ModelShapes::says_wrap( 'Snap Cases with a wrap-around print' ) );
		self::assertTrue( ModelShapes::says_wrap( 'The design wraps around the edges.' ) );
		self::assertTrue( ModelShapes::says_wrap( 'Printed around the edges' ) );
		self::assertFalse( ModelShapes::says_wrap( 'Tough Cases: a glossy or matte back.' ) );
		self::assertStringContainsString( 'fill="#2271b1"', ModelTemplates::svg( self::shape(), 70.0, 140.0, true ) );
	}
}
