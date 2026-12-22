<?php
/**
 * The phone models' shapes of the Podbase pack (step 85.4, ADR-148).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Bases\ModelTemplates;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseShapes;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Modules\ProductDesigner\Providers\ShapeTracer;
use MerchBoard\Tests\Unit\Support\InMemoryOptions;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PodbaseShapes::class )]
#[CoversClass( ModelShapes::class )]
#[CoversClass( ModelTemplates::class )]
#[CoversClass( ShapeTracer::class )]
final class PodbaseShapesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		InMemoryOptions::install();
		PodbaseShapes::reset();
		PodbaseSpecs::reset();
	}

	protected function tearDown(): void {
		PodbaseSpecs::reset();
		parent::tearDown();
	}

	/**
	 * A cut-out mask as the script writes it: printed inside a margin, with
	 * a notch at the top left (the camera) that a rounded rectangle would
	 * cover.
	 *
	 * @return array{across: int, rows: list<string>}
	 */
	private static function mask(): array {
		$rows = array();

		for ( $y = 0; $y < 80; $y++ ) {
			$cells = '';

			for ( $x = 0; $x < 40; $x++ ) {
				$printed = $x >= 2 && $x < 38 && $y >= 2 && $y < 78 && ! ( $x < 10 && $y < 8 );
				$cells  .= $printed ? '1' : '0';
			}

			$runs    = array();
			$printed = false;
			$run     = 0;

			foreach ( str_split( $cells ) as $cell ) {
				if ( ( '1' === $cell ) === $printed ) {
					++$run;
				} else {
					$runs[]  = $run;
					$printed = ! $printed;
					$run     = 1;
				}
			}

			$runs[] = $run;
			$rows[] = implode( ',', $runs );
		}

		return array(
			'across' => 40,
			'rows'   => $rows,
		);
	}

	public function test_rows_of_runs_are_read_back(): void {
		self::assertSame(
			array( '0011100', '0011100', '1111111' ),
			PodbaseShapes::rows(
				array(
					'across' => 7,
					'rows'   => array( '2,3,2*2', '0,7' ),
				)
			)
		);
		self::assertNull(
			PodbaseShapes::rows(
				array(
					'across' => 7,
					'rows'   => array( '2,3,3' ),
				)
			),
			'A row of the wrong length.'
		);
		self::assertNull(
			PodbaseShapes::rows(
				array(
					'across' => 7,
					'rows'   => array( '2,x' ),
				)
			)
		);
		self::assertNull(
			PodbaseShapes::rows(
				array(
					'across' => 400,
					'rows'   => array(),
				)
			)
		);
	}

	public function test_a_full_area_shape_is_the_whole_file_with_its_holes_and_safe_path(): void {
		$shape = PodbaseShapes::shape(
			array(
				'holes'     => array( array( array( 0.2, 0.1 ), array( 0.4, 0.1 ), array( 0.4, 0.3 ), array( 0.2, 0.3 ) ) ),
				'safe_path' => array( array( 0.15, 0.09 ), array( 0.85, 0.09 ), array( 0.85, 0.91 ), array( 0.15, 0.91 ) ),
			),
			PodbaseSpecs::FULL
		);

		self::assertNotNull( $shape );
		self::assertSame( array( array( 0.0, 0.0 ), array( 1.0, 0.0 ), array( 1.0, 1.0 ), array( 0.0, 1.0 ) ), $shape['outline'] );
		self::assertCount( 1, $shape['holes'] );
		self::assertSame( ModelShapes::TEMPLATE, $shape['source'] );
		self::assertFalse( $shape['approved'], 'Shapes from the pack wait for the administrator.' );
		self::assertSame( 0.15, $shape['safe_path'][0][0] ?? null );
	}

	public function test_a_cut_out_follows_its_own_edge(): void {
		$shape = PodbaseShapes::shape(
			array(
				'mask' => self::mask(),
				'safe' => 3.39,
			),
			PodbaseSpecs::CUTOUT
		);

		self::assertNotNull( $shape );
		self::assertSame( 3.39, $shape['safe'] );
		self::assertArrayNotHasKey( 'safe_path', $shape );

		// The notch at the top left is no part of the outline: no point lies there.
		foreach ( $shape['outline'] as [ $x, $y ] ) {
			self::assertFalse( $x < 0.2 && $y < 0.08, sprintf( 'A point in the notch: %.3f, %.3f', $x, $y ) );
		}

		// Fitted as a rounded rectangle, the same mask would cover the notch.
		$fitted = ShapeTracer::trace( (array) PodbaseShapes::rows( self::mask() ) );

		self::assertNotNull( $fitted );
		self::assertNotSame( $shape['outline'], $fitted['outline'], 'Only a cut-out keeps its own edge.' );
		self::assertNull( PodbaseShapes::shape( array( 'safe' => 3.0 ), PodbaseSpecs::CUTOUT ), 'A cut-out needs its mask.' );
	}

	public function test_a_mask_traced_when_the_pack_was_made_is_used_as_it_is(): void {
		$outline = array( array( 0.1, 0.1 ), array( 0.9, 0.1 ), array( 0.9, 0.9 ), array( 0.1, 0.9 ) );
		$shape   = PodbaseShapes::shape(
			array(
				'traced' => array(
					'outline' => $outline,
					'holes'   => array(),
				),
				'safe'   => 3.39,
			),
			PodbaseSpecs::CUTOUT
		);

		self::assertSame( $outline, $shape['outline'] ?? null );
	}

	public function test_the_pack_gives_the_tough_and_clear_models_their_shapes(): void {
		// Tough iPhone 17 (no camera in the layout) has none; iPhone 16 has its camera and safe area.
		self::assertNull( PodbaseShapes::of( 'PBV-4EY-2LR-225P', PodbaseSpecs::FULL ) );

		$tough = PodbaseShapes::of( (string) array_search( 'iPhone 16', array_map( static fn( array $spec ): string => 'Tough Phone Case' === $spec['product'] ? $spec['model'] : '', PodbaseSpecs::variants() ), true ), PodbaseSpecs::FULL );

		self::assertNotNull( $tough );
		self::assertCount( 2, $tough['holes'], 'The camera island and the flash.' );
		self::assertArrayHasKey( 'safe_path', $tough );

		$clear = PodbaseShapes::of( 'PBV-4FC-2PZ-223P', PodbaseSpecs::CUTOUT );

		self::assertNotNull( $clear );
		self::assertGreaterThan( 20, count( $clear['outline'] ), 'Traced along the case with its camera notch.' );
		self::assertNull( PodbaseShapes::of( 'PBV-NOT-IN-PACK', PodbaseSpecs::FULL ) );
	}

	public function test_a_safe_path_is_kept_shown_and_drawn(): void {
		$path   = array( array( 0.1, 0.1 ), array( 0.9, 0.1 ), array( 0.9, 0.9 ), array( 0.1, 0.9 ) );
		$stored = ModelShapes::parse(
			array(
				'outline'   => array( array( 0, 0 ), array( 1, 0 ), array( 1, 1 ), array( 0, 1 ) ),
				'holes'     => array(),
				'safe'      => 3,
				'safe_path' => $path,
				'source'    => ModelShapes::MANUAL,
			)
		);

		self::assertSame( $path, $stored['safe_path'] ?? null );
		self::assertSame( $path, ModelShapes::shown( array( 'model_shapes' => array( 'iPhone 16' => $stored ) ) )['iPhone 16']['safe_path'] ?? null );
		self::assertArrayNotHasKey(
			'safe_path',
			(array) ModelShapes::parse(
				array(
					'outline'   => $path,
					'source'    => ModelShapes::MANUAL,
					'safe_path' => array( array( 0, 0 ) ),
				)
			),
			'A path of too few points is dropped.'
		);

		$drawn = ModelShapes::drawn( (array) $stored );
		$svg   = ModelTemplates::svg( $drawn, 100.0, 170.0, true );

		self::assertStringContainsString( 'stroke="#d63638"', $svg );
		self::assertStringNotContainsString( '<rect x=', $svg, 'The path replaces the safe distance.' );
		self::assertStringContainsString( 'stroke-dasharray="3 2"', ModelShapes::svg( $drawn, 100.0, 170.0 ) );
	}
}
