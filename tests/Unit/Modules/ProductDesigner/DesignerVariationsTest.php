<?php
/**
 * Tests for the variations a design makes (phase 78).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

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
