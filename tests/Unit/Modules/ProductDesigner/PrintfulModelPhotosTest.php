<?php
/**
 * Phase 89 (ADR-153): a Printful phone case's photo of each model.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintfulModelPhotos::class )]
#[CoversClass( PrintfulMockups::class )]
#[CoversClass( PrintifyModels::class )]
final class PrintfulModelPhotosTest extends TestCase {

	public function test_each_model_of_a_model_side_is_photographed_with_its_colours(): void {
		$base     = self::cases();
		$provider = array(
			'source'     => 'printful',
			'placements' => array( 'front' => 'default' ),
			'variants'   => array(
				'black' => array(
					'Galaxy S24' => '16975',
					'Galaxy S25' => '49327',
				),
				'clear' => array( 'Galaxy S24' => '16976' ),
			),
		);

		self::assertTrue( PrintfulModelPhotos::enabled( $base, $provider ) );
		self::assertSame(
			array(
				array(
					'size'   => 'Galaxy S24',
					'colors' => array(
						'black' => '16975',
						'clear' => '16976',
					),
				),
				array(
					'size'   => 'Galaxy S25',
					'colors' => array( 'black' => '49327' ),
				),
			),
			PrintfulModelPhotos::queue( $base, $provider ),
			'One task per model with each colour\'s variant; a colour without the model is left out.'
		);
		self::assertFalse( PrintfulModelPhotos::enabled( $base, array( 'source' => 'printify' ) + $provider ), 'Printify has its own photos per model.' );
	}

	public function test_each_colour_gets_the_photo_of_the_models_main_style(): void {
		$mockups = array(
			self::mockup( 16975, 8063, 'https://example.test/flat.jpg' ),
			self::mockup( 16975, 8115, 'https://example.test/lifestyle.jpg' ),
			self::mockup( 16976, 8063, 'https://example.test/clear-flat.jpg' ),
			self::mockup( 99999, 8115, 'https://example.test/other.jpg' ),
		);
		$map     = array(
			'variants' => array(
				'16975' => 'black',
				'16976' => 'clear',
			),
			'photos'   => array( '8115' ),
		);

		self::assertSame(
			array(
				'black' => 'https://example.test/lifestyle.jpg',
				'clear' => 'https://example.test/clear-flat.jpg',
			),
			PrintfulMockups::model_urls( $mockups, $map ),
			'The main style where Printful made it, else its first photo of the colour.'
		);
	}

	public function test_the_catalog_lists_each_models_photo_in_the_base_products_order(): void {
		$photos = array(
			PrintifyModels::id( 'black', 'Galaxy S25' ) => 12,
			PrintifyModels::id( 'black', 'Galaxy S24' ) => 11,
			PrintifyModels::id( 'green', 'Galaxy S24' ) => 13,
		);

		self::assertSame(
			array(
				'black' => array(
					array(
						'key'   => 'Galaxy S24',
						'label' => 'Galaxy S24',
						'id'    => 11,
					),
					array(
						'key'   => 'Galaxy S25',
						'label' => 'Galaxy S25',
						'id'    => 12,
					),
				),
			),
			PrintifyModels::shown( self::cases(), $photos ),
			'A colour the base product does not have is left out.'
		);
	}

	/**
	 * A Printful phone case with one model side (ADR-150).
	 */
	private static function cases(): BaseProduct {
		$side = new BaseView(
			'front',
			'Front',
			700,
			1500,
			array( 'background' => 1 ),
			array(
				'x'      => 0,
				'y'      => 0,
				'width'  => 700,
				'height' => 1500,
			),
			70,
			150,
			300,
			sizes: array( 'Galaxy S24', 'Galaxy S25' ),
			formats: array(
				'Galaxy S24' => array(
					'width_mm'  => 70.0,
					'height_mm' => 150.0,
				),
				'Galaxy S25' => array(
					'width_mm'  => 68.0,
					'height_mm' => 148.0,
				),
			)
		);

		return new BaseProduct(
			1,
			BaseProduct::ACTIVE,
			'printful',
			'Tough Case for Samsung',
			'',
			19900,
			'DKK',
			null,
			array(
				array(
					'key'  => 'black',
					'name' => 'Black',
					'hex'  => '#000000',
				),
				array(
					'key'  => 'clear',
					'name' => 'Clear',
					'hex'  => '#ffffff',
				),
			),
			array( 'Galaxy S24', 'Galaxy S25' ),
			array( $side )
		);
	}

	/**
	 * A mockup in answer_v2()'s shape.
	 *
	 * @param int    $variant Printful's variant.
	 * @param int    $style   Mockup style.
	 * @param string $url     Photo.
	 * @return array<string, mixed>
	 */
	private static function mockup( int $variant, int $style, string $url ): array {
		return array(
			'style_id'    => $style,
			'mockup_url'  => $url,
			'variant_ids' => array( $variant ),
		);
	}
}
