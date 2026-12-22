<?php
/**
 * Phone models on a model side: frames, placements, adjustments and shapes
 * (phase 84, ADR-146).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyShapes;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( ModelFrames::class )]
#[CoversClass( ModelShapes::class )]
#[CoversClass( PrintifyShapes::class )]
final class ModelFramesTest extends TestCase {

	/**
	 * A model side of 70 × 150 mm: model A fills it, model B is narrower.
	 */
	private static function side(): BaseView {
		return new BaseView(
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
			sizes: array( 'A', 'B', 'C' ),
			formats: array(
				'A' => array(
					'width_mm'  => 70.0,
					'height_mm' => 150.0,
				),
				'B' => array(
					'width_mm'  => 65.0,
					'height_mm' => 150.0,
				),
				'C' => array(
					'width_mm'  => 70.0,
					'height_mm' => 140.0,
				),
			)
		);
	}

	/**
	 * A Printify base product with the model side.
	 */
	private static function base(): BaseProduct {
		return new BaseProduct(
			9,
			BaseProduct::DRAFT,
			PrintifyCatalog::SOURCE,
			'Tough Case',
			'',
			1499500,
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
			array( 'A', 'B', 'C' ),
			array( self::side() )
		);
	}

	public function test_a_model_side_is_a_printify_side_with_formats(): void {
		self::assertTrue( ModelFrames::is_model_side( self::side(), 'printify' ) );
		// Step 85.3: Podbase's phone cases are model sides too.
		self::assertTrue( ModelFrames::is_model_side( self::side(), 'podbase' ) );
		self::assertFalse( ModelFrames::is_model_side( self::side(), 'gelato' ), 'A poster\'s formats keep their own cut.' );
		self::assertSame( array( 'front' ), array_keys( ModelFrames::sides( self::base(), 'printify' ) ) );
	}

	public function test_a_model_fills_its_frame_unless_zoomed_and_moved(): void {
		$view = self::side();

		self::assertSame(
			array(
				'x'      => 0.0,
				'y'      => 0.0,
				'width'  => 1.0,
				'height' => 1.0,
			),
			ModelFrames::frame( $view, 'A' )
		);

		$b = ModelFrames::frame( $view, 'B' );

		self::assertEqualsWithDelta( 65 / 70, $b['width'], 0.00001 );
		self::assertEqualsWithDelta( ( 1 - 65 / 70 ) / 2, $b['x'], 0.00001 );
		self::assertSame( 1.0, $b['height'] );

		// Zoomed in twice towards the top left: the frame stays on the print area.
		$zoomed = ModelFrames::frame(
			$view,
			'A',
			array(
				'zoom' => 2.0,
				'x'    => 0.1,
				'y'    => 0.3,
			)
		);

		self::assertSame(
			array(
				'x'      => 0.0,
				'y'      => 0.05,
				'width'  => 0.5,
				'height' => 0.5,
			),
			$zoomed
		);
		self::assertSame(
			array(
				'x'     => 1.0,
				'y'     => 0.9,
				'scale' => 2.0,
			),
			ModelFrames::placement( $zoomed ),
			'The whole file is twice the model\'s width, its middle right of and above the model\'s.'
		);
		self::assertSame(
			array(
				'x'     => 0.5,
				'y'     => 0.5,
				'scale' => 1.0,
			),
			ModelFrames::placement( ModelFrames::frame( $view, 'A' ) )
		);
	}

	public function test_only_sound_adjustments_of_known_models_are_kept(): void {
		$sides = array( 'front' => self::side() );
		$kept  = ModelFrames::normalize(
			array(
				'front' => array(
					'A' => array(
						'zoom' => 1.5,
						'x'    => 0.4,
						'y'    => 0.6,
					),
					'B' => array(
						'zoom' => 1,
						'x'    => 0.5,
						'y'    => 0.5,
					),
					'C' => array(
						'zoom' => 3,
						'x'    => 0.5,
						'y'    => 0.5,
					),
					'Z' => array(
						'zoom' => 1.5,
						'x'    => 0.5,
						'y'    => 0.5,
					),
				),
				'back'  => array(
					'A' => array(
						'zoom' => 1.5,
						'x'    => 0.5,
						'y'    => 0.5,
					),
				),
			),
			$sides
		);

		self::assertSame(
			array(
				'front' => array(
					'A' => array(
						'zoom' => 1.5,
						'x'    => 0.4,
						'y'    => 0.6,
					),
				),
			),
			$kept,
			'"Fill" (B), a zoom past 2 (C), an unknown model and another side are left out.'
		);
		self::assertSame( array(), ModelFrames::normalize( 'nonsense', $sides ) );
		self::assertSame( $kept['front']['A'], ModelFrames::adjustment( array( 'models' => $kept ), 'front', 'A' ) );
		self::assertNull( ModelFrames::adjustment( array( 'models' => $kept ), 'front', 'B' ) );
	}

	public function test_the_print_size_is_the_largest_width_and_height_of_the_models(): void {
		$model = ModelFrames::formats(
			array(
				'iPhone 8'   => array( 827, 1654 ),
				'iPhone 16+' => array( 945, 1890 ),
			),
			300
		);

		self::assertSame( 80, $model['width_mm'] );
		self::assertSame( 160, $model['height_mm'] );
		self::assertSame( array( 'iPhone 8', 'iPhone 16+' ), array_keys( $model['formats'] ) );
		self::assertEqualsWithDelta( 70.0, $model['formats']['iPhone 8']['width_mm'], 0.1 );
	}

	public function test_a_shape_is_sound_or_nothing(): void {
		$square = array( array( 0, 0 ), array( 1, 0 ), array( 1, 1 ), array( 0, 1 ) );

		self::assertNull( ModelShapes::parse( array( 'outline' => $square ) ), 'A shape says where it came from.' );
		self::assertNull(
			ModelShapes::parse(
				array(
					'outline' => array( array( 0, 0 ), array( 2, 0 ), array( 1, 1 ) ),
					'source'  => ModelShapes::MEASURED,
				)
			),
			'A point far outside the print area.'
		);

		$manual = ModelShapes::parse(
			array(
				'outline' => $square,
				'holes'   => array( array( array( 0.1, 0.1 ), array( 0.3, 0.1 ), array( 0.3, 0.3 ) ), array( array( 0.5, 0.5 ) ) ),
				'source'  => ModelShapes::MANUAL,
			)
		);

		self::assertNotNull( $manual );
		self::assertTrue( $manual['approved'], 'The administrator\'s own shape is approved as it is saved.' );
		self::assertCount( 1, $manual['holes'], 'A hole of one point is no hole.' );
		self::assertSame( ModelShapes::SAFE_MM, $manual['safe'] );
		self::assertFalse(
			ModelShapes::parse(
				array(
					'outline' => $square,
					'source'  => ModelShapes::MEASURED,
				)
			)['approved'] ?? true
		);
	}

	public function test_automatic_shapes_never_replace_the_administrators(): void {
		$shape = static fn( string $source, bool $approved ): array => array(
			'source'   => $source,
			'approved' => $approved,
		);

		self::assertTrue( ModelShapes::replaceable( null ) );
		self::assertTrue( ModelShapes::replaceable( $shape( ModelShapes::MEASURED, false ) ) );
		self::assertFalse( ModelShapes::replaceable( $shape( ModelShapes::MEASURED, true ) ), 'An approved shape stays.' );
		self::assertTrue( ModelShapes::replaceable( $shape( ModelShapes::TEMPLATE, true ), true ), 'Unless the administrator measures again.' );
		self::assertFalse( ModelShapes::replaceable( $shape( ModelShapes::MANUAL, true ), true ), 'Never the administrator\'s own.' );
	}

	public function test_creators_see_only_approved_shapes(): void {
		$square = array( array( 0, 0 ), array( 1, 0 ), array( 1, 1 ), array( 0, 1 ) );
		$shown  = ModelShapes::shown(
			array(
				'model_shapes' => array(
					'A' => array(
						'outline'  => $square,
						'source'   => ModelShapes::MEASURED,
						'approved' => true,
					),
					'B' => array(
						'outline'  => $square,
						'source'   => ModelShapes::MEASURED,
						'approved' => false,
					),
				),
			)
		);

		self::assertSame( array( 'A' ), array_keys( $shown ) );
		self::assertSame( 'approved', ModelShapes::state( ModelShapes::parse( array( 'outline' => $square, 'source' => ModelShapes::MANUAL ) ), null ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( ModelShapes::NO_FRONT, ModelShapes::state( null, ModelShapes::NO_FRONT ) );
		self::assertSame( 'missing', ModelShapes::state( null, null ) );
		self::assertCount( 20, ModelShapes::plain() );
		self::assertStringStartsWith( '<svg', ModelShapes::svg( null, 70, 150 ) );
	}

	public function test_the_measurement_takes_the_models_without_a_shape(): void {
		$square   = array( array( 0, 0 ), array( 1, 0 ), array( 1, 1 ), array( 0, 1 ) );
		$provider = array(
			'source'            => 'printify',
			'variants'          => array(
				'glossy' => array(
					'A' => '101',
					'B' => '102',
				),
				'matte'  => array(
					'A' => '201',
					'B' => '202',
					'C' => '203',
				),
			),
			'model_shapes'      => array(
				'A' => array(
					'outline'  => $square,
					'source'   => ModelShapes::MANUAL,
					'approved' => true,
				),
			),
			'model_shape_notes' => array( 'B' => ModelShapes::NO_FRONT ),
		);
		$base     = self::base();

		self::assertSame(
			array(
				array(
					'variant' => '203',
					'size'    => 'C',
					'width'   => 827,
					'height'  => 1654,
				),
			),
			PrintifyShapes::entries( $base, $provider, null, false ),
			'A has the administrator\'s shape, B had no photo from the front; C is in the second colour only.'
		);
		self::assertSame( array( 'B', 'C' ), array_column( PrintifyShapes::entries( $base, $provider, null, true ), 'size' ), 'Measured again: all but the administrator\'s own.' );
		self::assertSame( array( 'B' ), array_column( PrintifyShapes::entries( $base, $provider, array( 'A', 'B' ), true ), 'size' ) );
	}
}
