<?php
/**
 * What the pictures of a blank product are drawn from (phase 65; step 85.5:
 * a Podbase model side from its first model's front scene).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( BlankImages::class )]
final class BlankImagesTest extends TestCase {

	public function test_a_podbase_model_side_is_drawn_from_the_first_model_with_a_scene(): void {
		$base     = self::base( PodbaseCatalog::SOURCE );
		$provider = array(
			'model_scenes' => array(
				'C' => array( PodbaseScenesTest::front( 7 ) ),
				'B' => array( PodbaseScenesTest::front( 5 ) ),
			),
		);
		$view     = BlankImages::drawn_view( $base, $base->views[0], $provider );

		// The base product's order of models decides, not the scenes'.
		self::assertSame( 5, $view->layers[ BaseView::SCENE ] );
		self::assertSame( PodbaseScenesTest::front( 5 )['scene'], $view->scene );
		self::assertSame( 1, $view->layers['background'], 'The side keeps its own layers.' );

		$slots = BlankImages::slots( $base, $provider );

		self::assertSame( array( 'front:clear', '_card:front:clear' ), array_keys( $slots ) );
		self::assertSame( 5, $slots['_card:front:clear']['view']->layers[ BaseView::SCENE ], 'The catalog\'s card too.' );
	}

	public function test_a_new_front_scene_makes_the_pictures_stale(): void {
		$base   = self::base( PodbaseCatalog::SOURCE );
		$before = BlankImages::slots( $base, array( 'model_scenes' => array( 'B' => array( PodbaseScenesTest::front( 5 ) ) ) ) );
		$after  = BlankImages::slots( $base, array( 'model_scenes' => array( 'A' => array( PodbaseScenesTest::front( 6 ) ) ) ) );

		self::assertNotSame( BlankImages::stamp( $base, $before['front:clear'] ), BlankImages::stamp( $base, $after['front:clear'] ) );
		self::assertSame( array_keys( $before ), array_keys( BlankImages::slots( $base, null ) ), 'The pictures are the same; only what they are drawn from changes.' );
	}

	public function test_other_sides_are_drawn_as_they_are(): void {
		$scenes = array( 'model_scenes' => array( 'A' => array( PodbaseScenesTest::front( 5 ) ) ) );
		$base   = self::base( PodbaseCatalog::SOURCE );

		self::assertSame( $base->views[0], BlankImages::drawn_view( $base, $base->views[0], null ), 'No scenes yet.' );
		self::assertSame( $base->views[0], BlankImages::drawn_view( $base, $base->views[0], array( 'model_scenes' => array() ) ) );

		$printify = self::base( PrintifyCatalog::SOURCE );

		self::assertSame( $printify->views[0], BlankImages::drawn_view( $printify, $printify->views[0], $scenes ), 'Printify\'s model sides have their own pictures.' );
	}

	/**
	 * A base product with one model side of the models A, B and C.
	 *
	 * @param string $source Its source.
	 */
	private static function base( string $source ): BaseProduct {
		return new BaseProduct(
			9,
			BaseProduct::DRAFT,
			$source,
			'Clear case',
			'',
			1499500,
			'DKK',
			null,
			array(
				array(
					'key'  => 'clear',
					'name' => 'Clear',
					'hex'  => '#ffffff',
				),
			),
			array( 'A', 'B', 'C' ),
			array(
				new BaseView(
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
				),
			)
		);
	}
}
