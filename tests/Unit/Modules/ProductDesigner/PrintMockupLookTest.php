<?php
/**
 * The mockup look of a print file (2026-12-30): Prodigi never made the
 * previews of a design's print file it took in, so the mockups get an
 * opaque copy on white, at most 3000 pixels on its long side.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Providers\SignedPrintFiles;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( SignedPrintFiles::class )]
final class PrintMockupLookTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_raise_memory_limit' )->justReturn( '256M' );
	}

	public function test_a_transparent_print_file_is_drawn_on_white_and_scaled_down(): void {
		$look = SignedPrintFiles::mockup_look( self::transparent_with_square( 4000, 2000 ) );

		self::assertIsString( $look );

		$info = getimagesizefromstring( $look );

		self::assertIsArray( $info );
		self::assertSame( array( 3000, 1500, 'image/png' ), array( $info[0], $info[1], $info['mime'] ), 'At most 3000 px on the long side, in the same shape.' );

		$image = imagecreatefromstring( $look );

		self::assertNotFalse( $image );
		self::assertSame( array( 255, 255, 255, 0 ), self::rgba( $image, 10, 10 ), 'What was transparent is opaque white.' );
		self::assertSame( array( 255, 0, 0, 0 ), self::rgba( $image, 1500, 750 ), 'The design stays.' );
	}

	public function test_a_small_print_file_keeps_its_size(): void {
		$info = getimagesizefromstring( (string) SignedPrintFiles::mockup_look( self::transparent_with_square( 600, 400 ) ) );

		self::assertIsArray( $info );
		self::assertSame( array( 600, 400 ), array( $info[0], $info[1] ) );
	}

	public function test_what_is_not_an_image_has_no_mockup_look(): void {
		self::assertNull( SignedPrintFiles::mockup_look( 'not an image' ) );
	}

	/**
	 * A transparent PNG with a red square in the middle.
	 *
	 * @phpstan-param int<1, max> $width
	 * @phpstan-param int<1, max> $height
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 */
	private static function transparent_with_square( int $width, int $height ): string {
		$image = imagecreatetruecolor( $width, $height );

		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefilledrectangle( $image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
		imagefilledrectangle( $image, (int) ( $width * 0.4 ), (int) ( $height * 0.4 ), (int) ( $width * 0.6 ), (int) ( $height * 0.6 ), (int) imagecolorallocatealpha( $image, 255, 0, 0, 0 ) );

		ob_start();
		imagepng( $image );

		return (string) ob_get_clean();
	}

	/**
	 * A pixel's red, green, blue and alpha.
	 *
	 * @param \GdImage $image Image.
	 * @param int      $x     X.
	 * @param int      $y     Y.
	 * @return array{int, int, int, int}
	 */
	private static function rgba( \GdImage $image, int $x, int $y ): array {
		$color = (int) imagecolorat( $image, $x, $y );

		return array( ( $color >> 16 ) & 0xFF, ( $color >> 8 ) & 0xFF, $color & 0xFF, ( $color >> 24 ) & 0x7F );
	}
}
