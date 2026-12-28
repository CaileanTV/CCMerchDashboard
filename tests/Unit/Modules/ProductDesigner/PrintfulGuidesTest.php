<?php
/**
 * Each phone model's own template from Printful (phase 86, ADR-150): the
 * cut to the print area, the dashed line and the striped edges; the rows
 * kept; the models fetched; the sides merged.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use GdImage;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulGuides;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulModelSides;
use MerchBoard\Modules\ProductDesigner\Providers\SignedPrintFiles;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintfulGuides::class )]
#[CoversClass( PrintfulModelSides::class )]
#[CoversClass( SignedPrintFiles::class )]
final class PrintfulGuidesTest extends TestCase {

	/**
	 * The print area of the drawn template: 200 × 300 px at (100, 50) of 400 × 400.
	 *
	 * @var array<string, int>
	 */
	private const ROW = array(
		'template_width'    => 400,
		'print_area_left'   => 100,
		'print_area_top'    => 50,
		'print_area_width'  => 200,
		'print_area_height' => 300,
	);

	protected function setUp(): void {
		parent::setUp();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			self::markTestSkipped( 'GD is not loaded.' );
		}

		Functions\when( 'wp_parse_url' )->alias( static fn( string $url, int $part = -1 ): mixed => parse_url( $url, $part ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub of wp_parse_url.
	}

	/**
	 * A template drawn as Printful's: see-through, white outside the print
	 * area, a striped band at the edges, a dashed line from the safe area out
	 * to the right at half height, and a grey camera hole.
	 *
	 * @param bool $stripes Whether the edges are striped.
	 * @param bool $line    Whether the dashed line is drawn.
	 */
	private static function template( bool $stripes = true, bool $line = true ): GdImage {
		$image = imagecreatetruecolor( 400, 400 );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, (int) imagecolorallocatealpha( $image, 255, 255, 255, 0 ) );

		$clear  = (int) imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		$stripe = (int) imagecolorallocatealpha( $image, 0, 0, 0, 89 );
		$dash   = (int) imagecolorallocatealpha( $image, 0, 0, 0, 30 );
		$camera = (int) imagecolorallocatealpha( $image, 154, 154, 154, 0 );

		imagefilledrectangle( $image, 100, 50, 299, 349, $clear );

		for ( $y = 50; $y < 350; $y++ ) {
			for ( $x = 100; $x < 300; $x++ ) {
				$band = $x < 125 || $x >= 275 || $y < 75 || $y >= 325;

				if ( $stripes && $band && 0 === intdiv( $x + $y, 8 ) % 2 ) {
					imagesetpixel( $image, $x, $y, $stripe );
				}
			}
		}

		imagefilledrectangle( $image, 135, 85, 175, 130, $camera );

		if ( $line ) {
			for ( $x = 270; $x < 380; $x += 6 ) {
				imageline( $image, $x, 200, $x + 2, 200, $dash );
			}
		}

		return $image;
	}

	public function test_a_drawn_template_is_cut_to_its_print_area_with_its_line_and_stripes(): void {
		$guide = PrintfulGuides::guide( self::template(), self::ROW );

		self::assertNotNull( $guide );
		self::assertTrue( $guide['edges'] );
		self::assertNotNull( $guide['line'] );
		self::assertSame( 'right', $guide['line']['side'] );
		self::assertEqualsWithDelta( 150 / 300, $guide['line']['y'], 0.01 );
		self::assertEqualsWithDelta( 80 / 200, $guide['line']['length'], 0.03 );

		$cut = imagecreatefromstring( $guide['png'] );

		self::assertNotFalse( $cut );
		self::assertSame( array( 200, 300 ), array( imagesx( $cut ), imagesy( $cut ) ) );
		self::assertSame( 127, ( imagecolorat( $cut, 100, 200 ) >> 24 ) & 127, 'The back stays see-through.' );
	}

	public function test_a_smaller_picture_than_the_template_is_cut_at_its_scale(): void {
		$small = imagescale( self::template(), 200, 200 );

		self::assertNotFalse( $small );

		$guide = PrintfulGuides::guide( $small, self::ROW );

		self::assertNotNull( $guide );

		$cut = imagecreatefromstring( $guide['png'] );

		self::assertNotFalse( $cut );
		self::assertSame( array( 100, 150 ), array( imagesx( $cut ), imagesy( $cut ) ) );
	}

	public function test_a_clear_case_has_no_stripes_and_no_line(): void {
		$guide = PrintfulGuides::guide( self::template( false, false ), self::ROW );

		self::assertNotNull( $guide );
		self::assertFalse( $guide['edges'] );
		self::assertNull( $guide['line'] );
	}

	public function test_the_tinted_glass_of_a_clear_case_is_see_through(): void {
		$image = self::template( false, false );
		imagefilledrectangle( $image, 100, 50, 299, 349, (int) imagecolorallocatealpha( $image, 255, 255, 255, 80 ) );

		$guide = PrintfulGuides::guide( $image, self::ROW );

		self::assertNotNull( $guide, 'A cover of 37 %, as the overlay of iPhone 13 mini (ADR-158).' );
		self::assertFalse( $guide['edges'] );
	}

	public function test_a_clear_case_is_kept_whole_with_its_edges_outside_the_print_area(): void {
		$image = self::template( false, false );
		// The case's edge, outside the print area.
		imagefilledrectangle( $image, 90, 40, 99, 359, (int) imagecolorallocatealpha( $image, 40, 40, 40, 0 ) );

		$guide = PrintfulGuides::guide( $image, array( 'overlay' => true ) + self::ROW );

		self::assertNotNull( $guide );
		self::assertNull( $guide['line'] );
		self::assertEqualsWithDelta( array( -0.14, -28 / 300, 1.28, 356 / 300 ), array_values( $guide['box'] ?? array() ), 0.0001, 'Shares of the print area.' );

		$kept = imagecreatefromstring( $guide['png'] );

		self::assertNotFalse( $kept );
		self::assertSame( array( 256, 356 ), array( imagesx( $kept ), imagesy( $kept ) ) );
		self::assertSame( 0x282828, imagecolorat( $kept, 20, 200 ), 'The edge is there.' );
		self::assertSame( 127, ( imagecolorat( $kept, 128, 250 ) >> 24 ) & 127, 'The back is see-through.' );
		self::assertSame( 0xCBD2DC, imagecolorat( $kept, 2, 200 ), 'The white around it is greyed.' );
	}

	public function test_a_clear_case_s_overlays_are_its_templates_when_it_has_no_others(): void {
		$overlay = array(
			'catalog_variant_ids'  => array( 11 ),
			'image_url'            => 'https://files.cdn.printful.com/m/clear.png',
			'role'                 => 'primary',
			'template_positioning' => 'overlay',
		) + self::ROW;
		$photo   = array( 'template_positioning' => 'background' ) + $overlay;
		$own     = array( 'role' => 'template' ) + $overlay;

		self::assertCount( 1, PrintfulGuides::templates( array( $overlay, $photo ) ), 'A photo under the design is no overlay.' );
		self::assertCount( 1, PrintfulGuides::templates( array( $overlay, $own ) ), 'A product with templates of its own keeps to them.' );
	}

	public function test_a_photo_of_the_flat_product_is_no_template(): void {
		$photo = imagecreatetruecolor( 400, 400 );
		imagefill( $photo, 0, 0, (int) imagecolorallocate( $photo, 250, 250, 250 ) );

		self::assertNull( PrintfulGuides::guide( $photo, self::ROW ), 'An opaque print area is a photo, not an overlay.' );
		self::assertNull( PrintfulGuides::guide( self::template(), array_merge( self::ROW, array( 'print_area_width' => 900 ) ) ), 'An area outside the picture is not cut.' );
	}

	public function test_only_templates_from_printfuls_file_host_are_kept(): void {
		$kept = PrintfulGuides::templates(
			array(
				array(
					'catalog_variant_ids' => array( '11', 12 ),
					'image_url'           => 'https://files.cdn.printful.com/m/snap/17 pro.png?v=1',
					'role'                => 'template',
				) + self::ROW,
				array(
					'catalog_variant_ids' => array( 13 ),
					'image_url'           => 'https://example.com/m/17.png',
					'role'                => 'template',
				),
				array(
					'catalog_variant_ids' => array( 14 ),
					'image_url'           => 'http://files.cdn.printful.com/m/17.png',
					'role'                => 'template',
				),
				array(
					'catalog_variant_ids' => array( 15 ),
					'image_url'           => 'https://files.cdn.printful.com/m/17.png',
					'role'                => 'background',
				),
			)
		);

		self::assertCount( 1, $kept );
		self::assertSame( array( 11, 12 ), $kept[0]['ids'] );
		self::assertSame( 'https://files.cdn.printful.com/m/snap/17%20pro.png?v=1', $kept[0]['url'] );
		self::assertSame( 200, $kept[0]['print_area_width'] );
	}

	/**
	 * A Printful phone case.
	 *
	 * @param BaseView $view Its side.
	 */
	private static function base( BaseView $view ): BaseProduct {
		return new BaseProduct(
			4,
			BaseProduct::DRAFT,
			PrintfulCatalog::SOURCE,
			'Tough Case for iPhone',
			'',
			1999500,
			'DKK',
			null,
			array(
				array(
					'key'  => 'glossy',
					'name' => 'Glossy',
					'hex'  => '#ffffff',
				),
				array(
					'key'  => 'matte',
					'name' => 'Matte',
					'hex'  => '#eeeeee',
				),
			),
			array( 'iPhone 15', 'iPhone 15 Pro' ),
			array( $view )
		);
	}

	/**
	 * A side of a phone case, with the models' print sizes or without.
	 *
	 * @param bool $formats Whether it is a model side.
	 * @param bool $flat    Whether it is designed on a flat template.
	 */
	private static function view( bool $formats, bool $flat = true ): BaseView {
		return new BaseView(
			'default',
			'Default',
			700,
			1000,
			array(
				'background' => 1,
				'shading'    => 2,
			),
			array(
				'x'      => 100,
				'y'      => 100,
				'width'  => 500,
				'height' => 800,
			),
			118,
			188,
			300,
			flat: $flat,
			sizes: $formats ? array( 'iPhone 15', 'iPhone 15 Pro' ) : array(),
			formats: $formats ? array(
				'iPhone 15'     => array(
					'width_mm'  => 118.0,
					'height_mm' => 188.0,
				),
				'iPhone 15 Pro' => array(
					'width_mm'  => 116.0,
					'height_mm' => 188.0,
				),
			) : array()
		);
	}

	public function test_each_model_of_a_model_side_is_fetched_with_every_colours_variant(): void {
		$provider = array(
			'placements' => array( 'default' => 'default' ),
			'variants'   => array(
				'glossy' => array(
					'iPhone 15'     => '101',
					'iPhone 15 Pro' => '102',
				),
				'matte'  => array( 'iPhone 15' => '201' ),
			),
		);

		self::assertSame(
			array(
				array(
					'size'      => 'iPhone 15',
					'variants'  => array( 101, 201 ),
					'placement' => 'default',
				),
				array(
					'size'      => 'iPhone 15 Pro',
					'variants'  => array( 102 ),
					'placement' => 'default',
				),
			),
			PrintfulGuides::entries( self::base( self::view( true ) ), $provider )
		);
		self::assertSame( array(), PrintfulGuides::entries( self::base( self::view( false ) ), $provider ), 'A side without models has no templates.' );
	}

	public function test_a_phone_case_imported_before_phase_86_can_be_merged_once(): void {
		$provider = array(
			'source'     => PrintfulCatalog::SOURCE,
			'placements' => array( 'default' => 'default' ),
		);

		self::assertSame( array( 'default' => array( 'default' ) ), PrintfulModelSides::mergeable( self::base( self::view( false ) ), $provider ) );
		self::assertSame( array(), PrintfulModelSides::mergeable( self::base( self::view( true ) ), $provider ), 'A model side is merged already.' );
		self::assertSame( array(), PrintfulModelSides::mergeable( self::base( self::view( false ) ), array( 'source' => 'printify' ) + $provider ), 'Printify has its own merge.' );
		self::assertSame( array(), PrintfulModelSides::mergeable( self::base( self::view( false, false ) ), $provider ), 'A clear case imported on a photo is imported again (ADR-158).' );
	}

	public function test_a_models_frame_has_a_signature_of_its_own(): void {
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'rest_url' )->alias( static fn( string $path ): string => 'https://example.com/wp-json/' . $path );
		Functions\when( 'add_query_arg' )->alias( static fn( array $args, string $url ): string => $url . '?' . http_build_query( $args ) );

		$url = SignedPrintFiles::url( 7, 'default', 1000, '', 'iPhone 15 Pro' );

		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- A test.

		$signature = $query['signature'] ?? null;

		self::assertIsString( $signature );
		self::assertSame( rawurlencode( 'iPhone 15 Pro' ), $query['size'] );
		self::assertTrue( SignedPrintFiles::valid( 7, 'default', 4600, $signature, 1000, 'iPhone 15 Pro' ) );
		self::assertFalse( SignedPrintFiles::valid( 7, 'default', 4600, $signature, 1000, 'iPhone 15' ), 'Another model is refused.' );
		self::assertFalse( SignedPrintFiles::valid( 7, 'default', 4600, $signature, 1000 ), 'The whole side is refused.' );
	}
}
