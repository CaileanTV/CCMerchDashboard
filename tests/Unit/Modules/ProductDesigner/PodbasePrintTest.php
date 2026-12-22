<?php
/**
 * The print file of a Podbase order line (step 85.6).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbasePrint;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Tests\Unit\Support\InMemoryOptions;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PodbasePrint::class )]
#[CoversClass( PodbaseCatalog::class )]
final class PodbasePrintTest extends TestCase {

	/**
	 * A case: the outline 10 %–90 % across, 5 %–95 % down, a square camera
	 * hole at the top left.
	 */
	private const SHAPE = array(
		'outline' => array( array( 0.1, 0.05 ), array( 0.9, 0.05 ), array( 0.9, 0.95 ), array( 0.1, 0.95 ) ),
		'holes'   => array( array( array( 0.2, 0.1 ), array( 0.4, 0.1 ), array( 0.4, 0.3 ), array( 0.2, 0.3 ) ) ),
	);

	protected function setUp(): void {
		parent::setUp();
		InMemoryOptions::install();
		PodbaseSpecs::reset();
		Functions\when( 'wp_raise_memory_limit' )->justReturn( '256M' );
	}

	protected function tearDown(): void {
		PodbaseSpecs::reset();
		parent::tearDown();
	}

	/**
	 * A PNG of one opaque colour.
	 *
	 * @param int        $width  Width.
	 * @param int        $height Height.
	 * @param array<int> $rgb    Colour.
	 * @phpstan-param array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} $rgb
	 * @param bool       $alpha  With a transparent background instead.
	 */
	private static function png( int $width, int $height, array $rgb, bool $alpha = false ): string {
		$image = imagecreatetruecolor( max( 1, $width ), max( 1, $height ) );

		self::assertNotFalse( $image );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, (int) imagecolorallocatealpha( $image, $rgb[0], $rgb[1], $rgb[2], $alpha ? 127 : 0 ) );
		ob_start();
		imagepng( $image );

		return (string) ob_get_clean();
	}

	/**
	 * A pixel's colour and alpha (0 opaque, 127 clear).
	 *
	 * @param string $png PNG.
	 * @param int    $x   X.
	 * @param int    $y   Y.
	 * @return array{0: int, 1: int, 2: int, 3: int}
	 */
	private static function at( string $png, int $x, int $y ): array {
		$image = imagecreatefromstring( $png );

		self::assertNotFalse( $image );

		$color = imagecolorat( $image, $x, $y );

		return array( ( $color >> 16 ) & 0xFF, ( $color >> 8 ) & 0xFF, $color & 0xFF, ( $color >> 24 ) & 0x7F );
	}

	public function test_a_file_gets_the_variants_px(): void {
		$made = PodbasePrint::image( self::png( 100, 170, array( 10, 200, 30 ) ), 200, 340, null, null, null );
		$size = getimagesizefromstring( (string) $made );

		self::assertSame( array( 200, 340 ), array( $size[0] ?? 0, $size[1] ?? 0 ) );
		self::assertSame( array( 10, 200, 30, 0 ), self::at( (string) $made, 100, 170 ) );
		self::assertNull( PodbasePrint::image( 'not an image', 200, 340, null, null, null ) );
	}

	public function test_a_cut_out_is_clear_outside_its_outline_and_in_its_holes(): void {
		$made = (string) PodbasePrint::image( self::png( 100, 200, array( 10, 200, 30 ) ), 100, 200, self::SHAPE, null, null );

		self::assertSame( 127, self::at( $made, 2, 100 )[3], 'Outside the outline.' );
		self::assertSame( 127, self::at( $made, 30, 40 )[3], 'In the camera hole.' );
		self::assertSame( array( 10, 200, 30, 0 ), self::at( $made, 60, 150 ), 'On the case.' );
	}

	public function test_the_logo_sits_above_the_bottom_of_the_model_or_of_the_file(): void {
		$logo = (string) tempnam( sys_get_temp_dir(), 'merchboard-test-logo' );

		file_put_contents( $logo, self::png( 437, 146, array( 255, 0, 0 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test file.

		$white = self::png( 2000, 3400, array( 255, 255, 255 ) );
		// Generic: 475 px above the bottom of the file, centred.
		$generic = (string) PodbasePrint::image( $white, 2000, 3400, null, $logo, null );
		// Per model: 177 px above the bottom of the outline (at 95 %: 3230 px).
		$model = (string) PodbasePrint::image( $white, 2000, 3400, null, $logo, self::SHAPE );

		unlink( $logo ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test file.

		self::assertSame( array( 255, 0, 0, 0 ), self::at( $generic, 1000, 3400 - 475 - 10 ) );
		self::assertSame( array( 255, 255, 255, 0 ), self::at( $generic, 1000, 3400 - 475 + 10 ) );
		self::assertSame( array( 255, 255, 255, 0 ), self::at( $generic, 700, 3400 - 475 - 10 ), 'At most 437 px wide, centred.' );
		self::assertSame( array( 255, 0, 0, 0 ), self::at( $model, 1000, 3230 - 177 - 10 ) );
		self::assertSame( array( 255, 255, 255, 0 ), self::at( $model, 1000, 3230 - 177 + 10 ) );
	}

	public function test_an_order_line_shows_podbases_variant_and_sku(): void {
		$provider = array(
			'source'   => PodbaseCatalog::SOURCE,
			'variants' => array( 'standard' => array( 'iPhone 16' => 'PBV-IP16-TG' ) ),
			'podbase'  => array( 'skus' => array( 'iPhone 16' => 'IP16-T' ) ),
		);

		self::assertSame(
			array(
				'id'  => 'PBV-IP16-TG',
				'sku' => 'IP16-T',
			),
			PodbasePrint::line( $provider, 'iPhone 16', null )
		);
		self::assertNull( PodbasePrint::line( $provider, 'iPhone 15', 'standard' ) );
		self::assertNull( PodbasePrint::line( array( 'source' => 'printify' ) + $provider, 'iPhone 16', null ) );
	}

	public function test_a_clear_model_without_an_approved_shape_is_not_sold(): void {
		$shape    = self::SHAPE + array(
			'safe'   => 2,
			'source' => ModelShapes::TEMPLATE,
		);
		$provider = array(
			'source'       => PodbaseCatalog::SOURCE,
			'variants'     => array(
				'standard' => array(
					'iPhone 16' => 'PBV-IP16-CL',
					'iPhone 15' => 'PBV-IP15-CL',
				),
			),
			'podbase'      => array( 'type' => PodbaseSpecs::CUTOUT ),
			'model_scenes' => PodbaseScenesTest::scenes_for( array( 'iPhone 16', 'iPhone 15' ) ),
			'model_shapes' => array(
				'iPhone 16' => $shape + array( 'approved' => true ),
				'iPhone 15' => $shape,
			),
		);

		self::assertSame( array( 'PBV-IP15-CL' => true ), PodbaseCatalog::off( $provider ) );

		// A Tough case is printed around its edges: its shape is a guide only.
		$provider['podbase']['type'] = PodbaseSpecs::FULL;

		self::assertSame( array(), PodbaseCatalog::off( $provider ) );
	}

	public function test_no_logo_is_stored_by_default(): void {
		self::assertNull( PodbasePrint::logo() );
	}

	public function test_a_stored_logo_is_read(): void {
		update_option(
			PodbasePrint::LOGO_OPTION,
			array(
				'file'   => 'abc.png',
				'width'  => 437,
				'height' => 146,
			)
		);

		$logo = PodbasePrint::logo();

		self::assertNotNull( $logo );
		self::assertSame( 437, $logo['width'] );
	}
}
