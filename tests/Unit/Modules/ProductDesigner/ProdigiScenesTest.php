<?php
/**
 * Tests for Prodigi's fixed list of scenes (step 78.4).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiScenes;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( ProdigiScenes::class )]
final class ProdigiScenesTest extends TestCase {

	protected function tearDown(): void {
		ProdigiScenes::replace( null );
		parent::tearDown();
	}

	public function test_the_bundled_list_has_the_gaming_mat_s_six_scenes_with_close_up_tech(): void {
		self::assertSame( array( 'HeadOn', 'Angled', 'CloseUp', 'HeadOnTech', 'AngledTech', 'CloseUpTech' ), ProdigiScenes::listed( 'prod-gaming-mats', 'GLOBAL-GAMINGMAT' ) );
		self::assertSame( array( array( 'HeadOn', 'Angled', 'CloseUp', 'HeadOnTech', 'AngledTech', 'CloseUpTech' ), 6 ), ProdigiScenes::to_try( 'prod-gaming-mats', 'GLOBAL-GAMINGMAT' ) );
	}

	public function test_the_bundled_list_knows_products_by_count_and_products_without_mockups(): void {
		self::assertSame( array(), ProdigiScenes::listed( 'prod-patches' ) );
		self::assertSame( 2, ProdigiScenes::unnamed( 'prod-patches' ) );

		[ $candidates, $want ] = ProdigiScenes::to_try( 'prod-calendars', 'ANY-SKU' );

		self::assertSame( 15, $want );
		self::assertContains( 'January', $candidates );
		self::assertContains( 'CloseUpTech', $candidates );
		self::assertSame( 189 + 6, count( array_filter( self::ids(), static fn( string $id ): bool => ProdigiScenes::none( $id ) ) ), 'Products without mockups or SKUs.' );
	}

	public function test_an_sku_s_own_scenes_come_before_the_product_s(): void {
		ProdigiScenes::replace(
			array(
				'products' => array(
					'prod-wrap' => array(
						'scenes' => array( 'FlatHeadOn', 'RolledAngled', 'Right_Quarter' ),
						'skus'   => array(
							'WRAP-ROL-70X200' => array( 'RolledAngled', 'Right_Quarter' ),
							'WRAP-1-50X70'    => array( 'FlatHeadOn', 'not a scene!' ),
						),
					),
				),
			)
		);

		self::assertSame( array( 'RolledAngled', 'Right_Quarter' ), ProdigiScenes::listed( 'prod-wrap', 'wrap-rol-70x200' ), 'Any case; names with an underscore too.' );
		self::assertSame( array( 'FlatHeadOn' ), ProdigiScenes::listed( 'prod-wrap', 'WRAP-1-50X70' ), 'Invalid names are left out.' );
		self::assertSame( array( 'FlatHeadOn', 'RolledAngled', 'Right_Quarter' ), ProdigiScenes::listed( 'prod-wrap', 'WRAP-OTHER' ), 'An SKU not surveyed gets the product\'s.' );
		self::assertTrue( ProdigiScenes::surveyed( 'prod-wrap', 'WRAP-1-50X70' ) );
		self::assertFalse( ProdigiScenes::surveyed( 'prod-wrap', 'WRAP-OTHER' ) );
		self::assertSame( array( array(), 0 ), ProdigiScenes::to_try( 'prod-unknown', 'X' ), 'A product the list does not know: nothing to try.' );
		self::assertFalse( ProdigiScenes::none( 'prod-unknown' ) );
	}

	public function test_the_administrator_is_offered_the_scenes_found_else_the_listed_ones(): void {
		ProdigiScenes::replace(
			array(
				'products' => array(
					'prod-mat'  => array( 'scenes' => array( 'HeadOn', 'Angled' ) ),
					'prod-ball' => array( 'none' => true ),
					'prod-pad'  => array( 'count' => 6 ),
				),
			)
		);

		// A base product from before 2.15 keeps its chosen scenes until they are found (review 78.5).
		$before = array(
			'ref'            => 'prod-pad',
			'prodigi_scenes' => array( 'HeadOn', 'CloseUp' ),
		);

		self::assertSame( array( 'HeadOn', 'CloseUp' ), ProdigiScenes::offered( $before ) );
		self::assertSame( array( 'CloseUp' ), ProdigiScenes::offered( array_merge( $before, array( 'prodigi_available' => array( 'CloseUp' ) ) ) ) );
		self::assertSame( array(), ProdigiScenes::offered( array( 'ref' => 'prod-pad' ) ) );

		self::assertSame( array( 'HeadOn', 'Angled' ), ProdigiScenes::offered( array( 'ref' => 'prod-mat' ) ) );
		self::assertSame(
			array( 'Angled' ),
			ProdigiScenes::offered(
				array(
					'ref'               => 'prod-mat',
					'prodigi_available' => array( 'Angled' ),
				)
			)
		);
		self::assertSame(
			array(),
			ProdigiScenes::offered(
				array(
					'ref'               => 'prod-ball',
					'prodigi_available' => array( 'HeadOn' ),
				)
			)
		);
	}

	public function test_a_scene_is_named_in_the_admin_s_language(): void {
		Functions\when( 'determine_locale' )->justReturn( 'da_DK' );
		self::assertSame( 'Forfra', ProdigiScenes::label( 'HeadOn' ) );
		self::assertSame( 'January', ProdigiScenes::label( 'January' ), 'A candidate without a name keeps its own.' );

		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		self::assertSame( 'Head On', ProdigiScenes::label( 'HeadOn' ) );
	}

	/**
	 * The product ids of the bundled list.
	 *
	 * @return list<string>
	 */
	private static function ids(): array {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/src/Modules/ProductDesigner/Providers/prodigi-scenes.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test reads the plugin's own file.

		return is_array( $data ) && is_array( $data['products'] ?? null ) ? array_map( 'strval', array_keys( $data['products'] ) ) : array();
	}
}
