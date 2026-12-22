<?php
/**
 * The scenes per model of a Podbase base product (step 85.5, ADR-149).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PodbaseScenes::class )]
#[CoversClass( PodbaseCatalog::class )]
#[CoversClass( SubmissionFiles::class )]
#[CoversClass( BaseView::class )]
final class PodbaseScenesTest extends TestCase {

	/**
	 * A scene as the pack writes it: the phone, the design in its quad, the
	 * shadows on top.
	 *
	 * @return array<string, mixed>
	 */
	private static function scene(): array {
		$image = static fn( int $y ): array => array(
			'type'    => 'image',
			'rect'    => array(
				'x'      => 0,
				'y'      => $y,
				'width'  => 1200,
				'height' => 1200,
			),
			'left'    => 0,
			'top'     => 0,
			'blend'   => 'normal',
			'opacity' => 1,
		);

		return array(
			'width'  => 1200,
			'height' => 1200,
			'steps'  => array(
				$image( 0 ),
				array(
					'type'   => 'design',
					'end'    => 'end',
					'width'  => 2005,
					'height' => 3404,
					'quad'   => array( 300, 100, 900, 100, 900, 1100, 300, 1100 ),
					'mesh'   => array_fill( 0, 32, 0.5 ),
					'mask'   => null,
				),
				$image( 1200 ),
			),
		);
	}

	/**
	 * A stored scene.
	 *
	 * @param int    $asset    Atlas.
	 * @param string $name     Name.
	 * @param int    $rank     0 for the front.
	 * @param bool   $fallback Borrowed from another product.
	 * @return array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}
	 */
	private static function entry( int $asset, string $name, int $rank = 0, bool $fallback = false ): array {
		return array(
			'asset'    => $asset,
			'scene'    => self::scene(),
			'name'     => $name,
			'rank'     => $rank,
			'fallback' => $fallback,
		);
	}

	/**
	 * Stored scenes for some models: one front scene each.
	 *
	 * @param array<string> $sizes Models.
	 * @return array<string, list<array<string, mixed>>>
	 */
	public static function scenes_for( array $sizes ): array {
		return array_fill_keys( $sizes, array( self::entry( 1, 'FS' ) ) );
	}

	/**
	 * A stored front scene with its atlas.
	 *
	 * @param int $asset The atlas.
	 * @return array<string, mixed>
	 */
	public static function front( int $asset ): array {
		return self::entry( $asset, 'FS' );
	}

	public function test_map_keeps_sound_scenes_only(): void {
		$broken          = self::entry( 3, 'EX', 1 );
		$broken['scene'] = array( 'width' => 1200 );
		$map             = PodbaseScenes::map(
			array(
				'iPhone 16' => array( self::entry( 1, 'FS' ), $broken, self::entry( 0, 'BAD' ), self::entry( 4, 'bad name' ) ),
				'iPhone 15' => array( $broken ),
				'Pixel 9'   => 'nonsense',
			)
		);

		self::assertSame( array( 'iPhone 16' ), array_keys( $map ) );
		self::assertCount( 1, $map['iPhone 16'] );
		self::assertSame( 'FS', $map['iPhone 16'][0]['name'] );
		self::assertSame( array(), PodbaseScenes::map( null ) );
	}

	public function test_map_keeps_at_most_six_scenes_per_model(): void {
		$many = array();

		for ( $index = 1; $index <= 9; $index++ ) {
			$many[] = self::entry( $index, 'S' . $index, 2 );
		}

		self::assertCount( PodbaseScenes::MAX_PER_MODEL, PodbaseScenes::map( array( 'iPhone 16' => $many ) )['iPhone 16'] );
	}

	public function test_placed_puts_the_front_first_and_replaces_by_name(): void {
		$scenes = PodbaseScenes::placed( array(), self::entry( 1, 'EX', 1 ) );
		$scenes = PodbaseScenes::placed( $scenes, self::entry( 2, 'FS', 0 ) );
		$scenes = PodbaseScenes::placed( $scenes, self::entry( 3, 'EX', 1 ) );

		self::assertSame( array( 'FS', 'EX' ), array_column( $scenes, 'name' ) );
		self::assertSame( array( 2, 3 ), array_column( $scenes, 'asset' ) );
	}

	public function test_an_own_scene_replaces_the_borrowed_ones(): void {
		// The owner's choice 2026-12-22: MagSafe Tough uses the Tough scenes until it has its own.
		$borrowed = PodbaseScenes::placed( array(), self::entry( 1, 'FS', 0, true ) );
		$borrowed = PodbaseScenes::placed( $borrowed, self::entry( 2, 'EX', 1, true ) );
		$own      = PodbaseScenes::placed( $borrowed, self::entry( 3, 'FRONT', 0 ) );

		self::assertSame( array( 'FRONT' ), array_column( $own, 'name' ) );
		// A borrowed scene is never added beside an own one.
		self::assertSame( $own, PodbaseScenes::placed( $own, self::entry( 4, 'EX', 1, true ) ) );
	}

	public function test_assets_lists_each_atlas_once(): void {
		$map = PodbaseScenes::map(
			array(
				'iPhone 16'     => array( self::entry( 1, 'FS' ), self::entry( 2, 'EX', 1 ) ),
				'iPhone 16 Pro' => array( self::entry( 1, 'FS' ) ),
			)
		);

		self::assertSame( array( 1, 2 ), PodbaseScenes::assets( $map ) );
	}

	public function test_fits_checks_the_parts_taken_from_the_atlas(): void {
		self::assertTrue( PodbaseScenes::fits( self::scene(), 1200, 2400 ) );
		self::assertFalse( PodbaseScenes::fits( self::scene(), 1200, 2000 ) );
	}

	public function test_models_without_a_scene_are_listed_and_not_sold(): void {
		$base     = new BaseProduct( 7, BaseProduct::DRAFT, PodbaseCatalog::SOURCE, 'Tough case', '', 1499500, 'DKK', null, array(), array( 'iPhone 16', 'iPhone 15' ), array() );
		$provider = array(
			'source'       => PodbaseCatalog::SOURCE,
			'variants'     => array(
				'black' => array(
					'iPhone 16' => 'PBV-IP16-TG',
					'iPhone 15' => 'PBV-IP15-TG',
				),
			),
			'podbase_gone' => array(),
			'model_scenes' => array( 'iPhone 16' => array( self::entry( 1, 'FS' ) ) ),
		);

		self::assertSame( array( 'iPhone 15' ), PodbaseScenes::missing( $base, $provider ) );
		self::assertSame( array( 'PBV-IP15-TG' => true ), PodbaseCatalog::off( $provider ) );

		$provider['podbase_gone'] = array( 'PBV-IP16-TG' );

		self::assertSame( array( 'PBV-IP16-TG', 'PBV-IP15-TG' ), array_keys( PodbaseCatalog::off( $provider ) ) );
	}

	public function test_a_model_slot_names_the_model_by_its_place(): void {
		self::assertSame( array( SubmissionFiles::MODEL, '12', 'black' ), SubmissionFiles::slot( 'model:12:black' ) );
		self::assertSame( array( SubmissionFiles::MODEL, '0', 'black' ), SubmissionFiles::slot( 'model:0:black' ) );
		self::assertNull( SubmissionFiles::slot( 'model:01:black' ) );
		self::assertNull( SubmissionFiles::slot( 'model:1234:black' ) );
		self::assertNull( SubmissionFiles::slot( 'model:x:black' ) );
		self::assertSame( array( SubmissionFiles::MOCKUP, 'back', 'black' ), SubmissionFiles::slot( 'mockup:back:black' ) );
	}

	public function test_scene_ok_is_the_scene_check(): void {
		self::assertTrue( BaseView::scene_ok( self::scene() ) );
		self::assertFalse( BaseView::scene_ok( array( 'width' => 1200 ) ) );
	}

	public function test_a_levels_step_is_a_sound_part_of_a_scene(): void {
		$levels = array(
			'type'    => 'levels',
			'black'   => 23,
			'white'   => 242,
			'gamma'   => 1,
			'low'     => 0,
			'high'    => 255,
			'opacity' => 1,
			'mask'    => array(
				'x'      => 0,
				'y'      => 2400,
				'width'  => 600,
				'height' => 900,
				'left'   => 300,
				'top'    => 150,
			),
		);
		$with   = static function ( array $step ): array {
			$scene            = self::scene();
			$scene['steps'][] = $step;

			return $scene;
		};

		self::assertTrue( BaseView::scene_ok( $with( $levels ) ) );
		self::assertTrue(
			BaseView::scene_ok(
				$with(
					array(
						'mask'  => null,
						'gamma' => 0.85,
					) + $levels
				)
			)
		);
		self::assertFalse( BaseView::scene_ok( $with( array( 'white' => 24 ) + $levels ) ) );
		self::assertFalse( BaseView::scene_ok( $with( array( 'black' => -1 ) + $levels ) ) );
		self::assertFalse( BaseView::scene_ok( $with( array( 'gamma' => 0 ) + $levels ) ) );
		self::assertFalse( BaseView::scene_ok( $with( array( 'opacity' => 2 ) + $levels ) ) );
		self::assertFalse( BaseView::scene_ok( $with( array( 'mask' => array( 'x' => 0 ) ) + $levels ) ) );
		self::assertTrue( PodbaseScenes::fits( $with( $levels ), 1200, 3300 ) );
		self::assertFalse( PodbaseScenes::fits( $with( $levels ), 1200, 3200 ) );
	}
}
