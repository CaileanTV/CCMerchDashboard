<?php
/**
 * A phone case's chosen mockup styles as the styles of each model (the stg test of 2.22.0).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Providers\PrintfulCatalog;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintfulCatalog::class )]
final class PrintfulStylesTest extends TestCase {

	public function test_the_chosen_photos_become_the_styles_of_the_model_sent(): void {
		// Tough Case for Samsung: the same photos, other ids per model (Printful's answer 2026-12-23).
		$rows = array(
			self::row(
				array(
					8060 => 'Flat',
					8112 => 'Lifestyle',
				),
				array( 16970, 16971 )
			),
			self::row(
				array(
					8064 => 'Flat',
					8115 => 'Lifestyle',
				),
				array( 16975, 16976 )
			),
		);

		self::assertSame( array( '8064', '8115' ), PrintfulCatalog::styles_for( $rows, array( '8060', '8112' ), array( 16975 ) ) );
		self::assertSame( array( '8115', '8064' ), PrintfulCatalog::styles_for( $rows, array( '8112', '8060' ), array( 16975, 16976 ) ), 'In the chosen order: the first is the main image.' );
		self::assertSame( array( '8060', '8112' ), PrintfulCatalog::styles_for( $rows, array( '8060', '8112' ), array( 16970 ) ), 'The model they were chosen on keeps them.' );
		self::assertSame( array(), PrintfulCatalog::styles_for( $rows, array( '8060' ), array( 16970, 16975 ) ), 'No style both models have: none is sent, and Printful makes its own.' );
		self::assertSame( array(), PrintfulCatalog::styles_for( $rows, array( '9999' ), array( 16975 ) ), 'A style Printful no longer has is left out.' );
		self::assertSame( array( '8060' ), PrintfulCatalog::styles_for( array(), array( '8060' ), array( 16975 ) ), 'Without an answer the choice stays.' );
	}

	public function test_a_restricted_style_wins_over_one_without_restriction(): void {
		// Product 686 (the second stg test): the first rows have no restriction, yet 16975 takes only 8064.
		$rows = array(
			self::row( array( 8060 => 'Flat' ), array() ),
			self::row( array( 8064 => 'Flat' ), array( 16975, 16976 ) ),
		);
		$rows[0]['mockup_styles'][0]['restricted_to_variants'] = null;

		self::assertSame( array( '8064' ), PrintfulCatalog::styles_for( $rows, array( '8060' ), array( 16975, 16976 ) ) );
		self::assertSame( array( '8060' ), PrintfulCatalog::styles_for( $rows, array( '8064' ), array( 16999 ) ), 'Without a restricted style for the variant, the open one.' );

		$rows[] = self::row( array( 30158 => 'Flat 2' ), array( 49327 ) );

		self::assertSame( array( '30158' ), PrintfulCatalog::styles_for( $rows, array( '8060', '30158' ), array( 49327 ) ), 'A model with styles of its own never gets an open one.' );
	}

	public function test_a_style_without_restriction_fits_every_variant(): void {
		$rows = array(
			array(
				'placement'     => 'default',
				'mockup_styles' => array(
					array(
						'id'            => 1,
						'category_name' => 'Flat',
						'view_name'     => 'Front',
					),
				),
			),
		);

		self::assertSame( array( '1' ), PrintfulCatalog::styles_for( $rows, array( '1' ), array( 5, 6 ) ) );
	}

	/**
	 * A row of one model's styles.
	 *
	 * @phpstan-param list<int> $variants
	 *
	 * @param array<int, string> $styles   Category by id; the view is Front.
	 * @param int[]              $variants The variants they are restricted to.
	 * @return array<string, mixed>
	 */
	private static function row( array $styles, array $variants ): array {
		$list = array();

		foreach ( $styles as $id => $category ) {
			$list[] = array(
				'id'                     => $id,
				'category_name'          => $category,
				'view_name'              => 'Front',
				'restricted_to_variants' => $variants,
			);
		}

		return array(
			'placement'     => 'default',
			'technique'     => 'sublimation',
			'mockup_styles' => $list,
		);
	}
}
