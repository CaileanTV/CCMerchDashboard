<?php
/**
 * Tests for the variations a design makes (phase 78).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariations;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( DesignerVariations::class )]
final class DesignerVariationsTest extends TestCase {

	public function test_every_colour_is_made_in_every_size_without_a_map(): void {
		self::assertNull( DesignerVariations::pairs( self::base( 'gelato' ), array( 'variants' => array( 'black' => array( 'S' => 'x' ) ) ) ) );
		self::assertNull( DesignerVariations::pairs( self::base( ProdigiCatalog::SOURCE ), null ) );
		self::assertSame( 6, DesignerVariations::count( array( 'black', 'sand' ), array( 'S', 'M', 'L' ), null ) );
	}

	public function test_a_prodigi_product_makes_only_the_pairs_of_its_map(): void {
		$pairs = DesignerVariations::pairs(
			self::base( ProdigiCatalog::SOURCE ),
			array(
				'variants' => array(
					'black' => array(
						'L' => 'GLOBAL-L',
						'S' => 'GLOBAL-S',
					),
					'sand'  => array( 'M' => 'GLOBAL-M' ),
				),
			)
		);

		self::assertSame(
			array(
				'black' => array( 'S', 'L' ),
				'sand'  => array( 'M' ),
				'red'   => array(),
			),
			$pairs,
			'In the order of the sizes; a colour without SKUs makes none.'
		);
		self::assertSame( 2, DesignerVariations::count( array( 'black', 'red' ), array( 'S', 'M', 'L' ), $pairs ) );
		self::assertSame( 0, DesignerVariations::count( array( 'red' ), array( 'S' ), $pairs ) );
	}

	public function test_a_pair_made_only_outside_the_chosen_places_is_left_out(): void {
		$provider = array(
			'variants'            => array(
				'black' => array(
					'L' => 'GLOBAL-L',
					'S' => 'GLOBAL-S',
				),
				'sand'  => array( 'M' => 'GLOBAL-M' ),
			),
			'sku_regions'         => array(
				'GLOBAL-L' => array( 'US' ),
				'GLOBAL-S' => array( 'EU', 'US' ),
			),
			'prodigi_regions'     => array( 'EU', 'GB' ),
			'prodigi_region_mode' => 'only',
		);

		// Step 79.3 (ADR-139): L is made only in the US; M's places are not known, so it stays.
		self::assertSame(
			array(
				'black' => array( 'S' ),
				'sand'  => array( 'M' ),
				'red'   => array(),
			),
			DesignerVariations::pairs( self::base( ProdigiCatalog::SOURCE ), $provider )
		);
		$provider['prodigi_region_mode'] = 'prefer';
		self::assertSame( array( 'S', 'L' ), DesignerVariations::pairs( self::base( ProdigiCatalog::SOURCE ), $provider )['black'] ?? null );
	}

	public function test_a_phone_case_always_has_every_finish(): void {
		$case = self::phone_case( array( 'iPhone 16', 'iPhone 16 Pro', 'Galaxy S24' ) );

		self::assertTrue( DesignerVariations::every_color( $case, null ) );
		self::assertSame( array( 'matte', 'glossy' ), DesignerVariations::colors( array( 'matte' ), $case, null ), 'The chosen first, then the rest.' );
		self::assertSame( array( 'glossy', 'matte' ), DesignerVariations::colors( null, $case, null ) );
		self::assertSame( array( 'matte', 'glossy' ), DesignerVariations::colors( array( 'matte', 'gone', 'glossy', 'matte' ), $case, null ), 'The creator\'s order stays.' );
	}

	public function test_a_phone_model_has_only_the_finishes_it_was_imported_in(): void {
		$case     = self::phone_case( array( 'iPhone 15', 'iPhone 16', 'Galaxy S24' ) );
		$with     = 'iPhone 15' . BaseExtra::SEPARATOR . 'with';
		$provider = array(
			'variants' => array(
				'glossy' => array(
					'iPhone 15' => '1',
					$with       => '2',
					'iPhone 16' => '3',
				),
				'matte'  => array( 'iPhone 15' => '4' ),
			),
		);
		$pairs    = DesignerVariations::pairs( $case, $provider );

		self::assertSame(
			array(
				'glossy' => array( 'iPhone 15', 'iPhone 16', 'Galaxy S24' ),
				'matte'  => array( 'iPhone 15', 'Galaxy S24' ),
			),
			$pairs,
			'iPhone 16 was not imported in matte; a model the import does not know stays.'
		);
		self::assertSame( 5, DesignerVariations::count( array( 'glossy', 'matte' ), $case->sizes, $pairs ) );
		self::assertSame( array( 'matte' => array( $with, 'iPhone 16' ) ), DesignerVariations::unmade( $case, $provider ), 'Nor was the screen protector.' );
		self::assertTrue( DesignerVariations::every_color( $case, $provider ), 'Every finish is still chosen.' );

		unset( $provider['variants']['matte'] );
		self::assertNull( DesignerVariations::pairs( $case, $provider ), 'A finish the import does not know (renamed) keeps every model.' );
		self::assertNull( DesignerVariations::pairs( $case, null ), 'An own product.' );
	}

	public function test_a_phone_case_always_has_every_model(): void {
		$case = self::phone_case( array( 'iPhone 15', 'iPhone 15 Pro' ), array( 'standard' ) );

		self::assertTrue( DesignerVariations::every_size( $case, null ), 'Also a clear case with one finish.' );
		self::assertSame( array( 'iPhone 15', 'iPhone 15 Pro' ), DesignerVariations::sizes( array( 'iPhone 15' ), $case, null ) );

		self::assertSame( array( 'iPhone 15 Pro', 'iPhone 15' ), DesignerVariations::sizes( array( 'Unknown', 'iPhone 15 Pro' ), $case, null ), 'The main image\'s model stays first (ADR-160).' );
		self::assertSame( array( 'iPhone 15', 'iPhone 15 Pro' ), DesignerVariations::sizes( null, $case, null ) );

		$other = self::base( 'printify' );

		self::assertFalse( DesignerVariations::every_size( $other, null ) );
		self::assertSame( array( $other->sizes[0] ), DesignerVariations::sizes( array( $other->sizes[0], 'Unknown', 7 ), $other, null ) );
	}

	public function test_other_products_keep_the_creators_colours(): void {
		self::assertFalse( DesignerVariations::every_color( self::base( 'printify' ), null ) );
		self::assertSame( array( 'sand' ), DesignerVariations::colors( array( 'sand', 'gone' ), self::base( 'printify' ), null ) );
		self::assertSame( array(), DesignerVariations::colors( array(), self::base( 'printify' ), null ), 'None chosen is still refused.' );

		// Every finish of so many models is more than one product may have.
		$many = self::phone_case( array_map( static fn( int $i ): string => 'iPhone ' . $i, range( 1, 1000 ) ), array( 'glossy', 'matte', 'satin' ) );

		self::assertFalse( DesignerVariations::every_color( $many, null ) );
		self::assertSame( array( 'matte' ), DesignerVariations::colors( array( 'matte' ), $many, null ) );
	}

	/**
	 * A phone case with finishes as its colours.
	 *
	 * @param string[] $models   Phone models.
	 * @param string[] $finishes Finishes.
	 */
	private static function phone_case( array $models, array $finishes = array( 'glossy', 'matte' ) ): BaseProduct {
		$colors = array_values(
			array_map(
				static fn( string $key ): array => array(
					'key'  => $key,
					'name' => ucfirst( $key ),
					'hex'  => '#ffffff',
				),
				$finishes
			)
		);

		return new BaseProduct( 1, BaseProduct::DRAFT, 'printify', 'Tough Case', '', 1000000, 'DKK', null, $colors, array_values( $models ), array() );
	}

	/**
	 * A base product of a source with three colours and sizes.
	 *
	 * @param string $source Source.
	 */
	private static function base( string $source ): BaseProduct {
		$colors = array_map(
			static fn( string $key ): array => array(
				'key'  => $key,
				'name' => ucfirst( $key ),
				'hex'  => '#111111',
			),
			array( 'black', 'sand', 'red' )
		);

		return new BaseProduct( 1, BaseProduct::DRAFT, $source, 'Frame', '', 1000000, 'DKK', null, $colors, array( 'S', 'M', 'L' ), array() );
	}
}
