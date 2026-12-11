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
