<?php
/**
 * Tests for Prodigi's fixed list of SKUs with mockups (step 79.1, ADR-138).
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

	public function test_the_bundled_list_is_the_owner_s_survey(): void {
		$ids = self::ids( dirname( __DIR__, 4 ) . '/src/Modules/ProductDesigner/Providers/prodigi-scenes.json' );

		self::assertCount( 273, $ids );
		self::assertSame( 273 - 86, count( array_filter( $ids, static fn( string $id ): bool => ProdigiScenes::none( $id ) ) ), 'Products without any SKU with mockups, or without SKUs.' );
		self::assertSame( array( 'HeadOn', 'Angled', 'CloseUp', 'HeadOnTech', 'AngledTech', 'CloseUpTech' ), ProdigiScenes::listed( 'prod-gaming-mats', 'GLOBAL-GAMINGMAT' ) );
		self::assertTrue( ProdigiScenes::usable( 'prod-dibond', 'GLOBAL-DI-20X20' ), 'Dibond 20x20 has mockups by the list.' );

		$usable = 0;

		foreach ( $ids as $id ) {
			$usable += count( array_filter( ProdigiScenes::skus( $id ) ) );
		}

		self::assertSame( 3159, $usable, 'SKUs with mockups.' );
	}

	public function test_frames_only_the_sku_with_mockups_can_be_used(): void {
		self::fixture();

		self::assertSame( array( 'Angled', 'CloseUp', 'HeadOn' ), ProdigiScenes::listed( 'prod-classic-frames', 'GLOBAL-CFP-A4' ) );
		self::assertSame( array( 'Angled', 'CloseUp', 'HeadOn' ), ProdigiScenes::listed( 'prod-classic-frames', 'global-cfp-a4' ), 'Any case.' );
		self::assertSame( ProdigiScenes::USABLE, ProdigiScenes::status( 'prod-classic-frames', 'GLOBAL-CFP-A4' ) );
		self::assertSame( 'default', ProdigiScenes::area( 'prod-classic-frames', 'GLOBAL-CFP-A4' ) );

		foreach ( array( 'GLOBAL-CFP-14X24', 'GLOBAL-CFP-17X35', 'GLOBAL-CFP-18X18', 'SET2-GLOBAL-CFP-A4' ) as $sku ) {
			self::assertSame( ProdigiScenes::NONE, ProdigiScenes::status( 'prod-classic-frames', $sku ), $sku );
			self::assertFalse( ProdigiScenes::usable( 'prod-classic-frames', $sku ) );
			self::assertSame( array(), ProdigiScenes::listed( 'prod-classic-frames', $sku ), 'Never the product\'s scenes.' );
			self::assertSame( '', ProdigiScenes::area( 'prod-classic-frames', $sku ) );
		}

		self::assertSame( ProdigiScenes::UNKNOWN, ProdigiScenes::status( 'prod-classic-frames', 'GLOBAL-CFP-NEW' ), 'An SKU Prodigi added after the survey.' );
		self::assertSame( array(), ProdigiScenes::listed( 'prod-classic-frames', 'GLOBAL-CFP-NEW' ) );
		self::assertFalse( ProdigiScenes::none( 'prod-classic-frames' ) );
	}

	public function test_calendars_the_dated_ones_have_fifteen_scenes_and_the_undated_none(): void {
		self::fixture();

		foreach ( array( 'CALENDAR-A4-L-DATED', 'CALENDAR-A5-L-DATED' ) as $sku ) {
			$scenes = ProdigiScenes::listed( 'prod-calendars', $sku );

			self::assertCount( 15, $scenes, $sku );
			self::assertSame( array( 'Cover', 'January', 'BackCover' ), array_slice( $scenes, 0, 3 ) );
			self::assertSame( 'Angled', $scenes[14] );
			self::assertSame( 'cover', ProdigiScenes::area( 'prod-calendars', $sku ) );
			self::assertCount( 14, ProdigiScenes::areas( 'prod-calendars', $sku ) );
			self::assertSame( array( 'GB', 'US', 'AU', 'DE', 'NL' ), ProdigiScenes::regions( 'prod-calendars', $sku ) );
		}

		foreach ( array( 'CALENDAR-A4-L-UNDATED', 'CALENDAR-A5-L-UNDATED' ) as $sku ) {
			self::assertFalse( ProdigiScenes::usable( 'prod-calendars', $sku ), $sku );
		}

		self::assertSame(
			array(
				'CALENDAR-A5-L-DATED'   => true,
				'CALENDAR-A5-L-UNDATED' => false,
				'CALENDAR-A4-L-DATED'   => true,
				'CALENDAR-A4-L-UNDATED' => false,
			),
			ProdigiScenes::skus( 'prod-calendars' )
		);
	}

	public function test_greeting_cards_the_single_a5_has_none_and_the_packs_twelve(): void {
		self::fixture();

		self::assertFalse( ProdigiScenes::usable( 'prod-classic-greetings-cards', 'CLASSIC-GRE-FEDR-A5-BLA' ) );
		self::assertCount( 12, ProdigiScenes::listed( 'prod-classic-greetings-cards', 'CLASSIC-GRE-FEDR-A5-BLA-10' ) );
		self::assertCount( 12, ProdigiScenes::listed( 'prod-classic-greetings-cards', 'CLASSIC-GRE-FEDR-7X5-BLA' ) );
		self::assertSame( array( 'GB' ), ProdigiScenes::regions( 'prod-classic-greetings-cards', 'CLASSIC-GRE-FEDR-7X5-BLA' ) );
	}

	public function test_a_product_without_mockups_without_skus_or_not_in_the_list_cannot_be_used(): void {
		self::fixture();

		foreach ( array( 'prod-latte-mugs', 'prod-golf-balls', 'prod-not-in-the-list' ) as $product ) {
			self::assertTrue( ProdigiScenes::none( $product ), $product );
			self::assertSame( array(), ProdigiScenes::listed( $product ), $product );
			self::assertSame( array(), ProdigiScenes::offered( array( 'ref' => $product ) ), $product );
		}

		self::assertSame( ProdigiScenes::NONE, ProdigiScenes::status( 'prod-latte-mugs', 'H-MUG-CERAMIC-120Z' ) );
		self::assertSame( ProdigiScenes::UNKNOWN, ProdigiScenes::status( 'prod-not-in-the-list', 'ANY' ) );
	}

	public function test_a_list_in_another_format_counts_as_empty(): void {
		ProdigiScenes::replace(
			array(
				'products' => array(
					'prod-gaming-mats' => array(
						'scenes' => array( 'HeadOn' ),
						'skus'   => array( 'GLOBAL-GAMINGMAT' => array( 'HeadOn' ) ),
					),
				),
			)
		);

		self::assertTrue( ProdigiScenes::none( 'prod-gaming-mats' ), 'A list of format 1 (phase 78) is not read.' );
		self::assertFalse( ProdigiScenes::usable( 'prod-gaming-mats', 'GLOBAL-GAMINGMAT' ) );
	}

	public function test_a_set_that_does_not_exist_or_bad_names_are_left_out(): void {
		ProdigiScenes::replace(
			array(
				'format'   => ProdigiScenes::FORMAT,
				'products' => array(
					'prod-wrap' => array(
						'scenes'  => array( 'FlatHeadOn', 'Right_Quarter' ),
						'sets'    => array( array( 'FlatHeadOn', 'not a scene!', 'Right_Quarter' ) ),
						'skus'    => array(
							'WRAP-1' => 0,
							'WRAP-2' => 4,
						),
						'area'    => array( 'WRAP-1' => 'front|x' ),
						'areas'   => array( 'WRAP-1' => array( 'front', 'back' ) ),
						'regions' => array( 'WRAP-1' => array( 'EU', 'eu', 'GBR' ) ),
					),
				),
			)
		);

		self::assertSame( array( 'FlatHeadOn', 'Right_Quarter' ), ProdigiScenes::listed( 'prod-wrap', 'WRAP-1' ), 'Names with an underscore too.' );
		self::assertFalse( ProdigiScenes::usable( 'prod-wrap', 'WRAP-2' ), 'A set that does not exist.' );
		self::assertSame( '', ProdigiScenes::area( 'prod-wrap', 'WRAP-1' ), 'A bad area name.' );
		self::assertSame( array(), ProdigiScenes::areas( 'prod-wrap', 'WRAP-1' ), 'No first area: none to try.' );
		self::assertSame( array( 'EU' ), ProdigiScenes::regions( 'prod-wrap', 'WRAP-1' ) );
	}

	public function test_a_mockup_tries_what_worked_then_the_list_s_areas_then_the_side_s_own(): void {
		ProdigiScenes::replace(
			array(
				'format'   => ProdigiScenes::FORMAT,
				'products' => array(
					'prod-tee' => array(
						'scenes' => array( 'HeadOn' ),
						'sets'   => array( array( 'HeadOn' ) ),
						'skus'   => array( 'TEE-S' => 0 ),
						'area'   => array( 'TEE-S' => 'default' ),
						'areas'  => array( 'TEE-S' => array( 'default', 'front', 'back' ) ),
					),
				),
			)
		);

		$provider = array(
			'ref'        => 'prod-tee',
			'placements' => array(
				'front' => 'front',
				'back'  => 'back',
			),
		);

		// Step 79.4 (ADR-140): never the back's area for the front's design.
		self::assertSame( array( 'default', 'front' ), ProdigiScenes::mockup_areas( $provider, 'TEE-S', 'front' ) );
		self::assertSame( array( 'front', 'default' ), ProdigiScenes::mockup_areas( array_merge( $provider, array( 'prodigi_areas' => array( 'TEE-S|front' => 'front' ) ) ), 'TEE-S', 'front' ), 'What worked before goes first.' );
		self::assertSame( array( 'front' ), ProdigiScenes::mockup_areas( $provider, 'NOT-LISTED', 'front' ), 'Not in the list: the side\'s own area.' );
		self::assertSame( array(), ProdigiScenes::mockup_areas( $provider, 'TEE-S', 'sleeve' ), 'A side without a print area: none.' );
	}

	public function test_the_administrator_is_offered_the_scenes_of_the_base_product_s_skus(): void {
		self::fixture();

		$frames = array(
			'ref'      => 'prod-classic-frames',
			'variants' => array(
				'black' => array(
					'A4'    => 'GLOBAL-CFP-A4',
					'14x24' => 'GLOBAL-CFP-14X24',
				),
			),
		);

		self::assertSame( array( 'Angled', 'CloseUp', 'HeadOn' ), ProdigiScenes::offered( $frames ) );
		self::assertSame( array( 'GLOBAL-CFP-A4', 'GLOBAL-CFP-14X24' ), ProdigiScenes::provider_skus( $frames ) );

		$undated = array(
			'ref'      => 'prod-calendars',
			'variants' => array( 'white' => array( 'A4' => 'CALENDAR-A4-L-UNDATED' ) ),
		);

		self::assertCount( 15, ProdigiScenes::offered( $undated ), 'No SKU of the list: the product\'s scenes.' );
		self::assertCount( 15, ProdigiScenes::offered( array( 'ref' => 'prod-calendars' ) ) );
		self::assertSame(
			array(),
			ProdigiScenes::offered(
				array(
					'ref'               => 'prod-latte-mugs',
					'prodigi_available' => array( 'HeadOn' ),
				)
			),
			'Scenes Prodigi made never beat the list.'
		);
	}

	public function test_where_the_usable_skus_are_made_counted_for_the_import_list(): void {
		self::fixture();

		self::assertSame( array( 'GB EU US CA AU' => 1 ), ProdigiScenes::place_counts( 'prod-classic-frames' ), 'SE is in the EU: counted once as EU.' );
		self::assertSame( array( 'GB US AU EU' => 2 ), ProdigiScenes::place_counts( 'prod-calendars' ), 'Only the dated calendars can be used.' );
		self::assertSame( array( 'GB' ), array_keys( ProdigiScenes::place_counts( 'prod-classic-greetings-cards' ) ) );
		self::assertSame( array(), ProdigiScenes::place_counts( 'prod-latte-mugs' ) );
		self::assertSame( array( array( 'GB', 'US', 'AU', 'DE', 'NL' ), array( 'GB', 'US', 'AU', 'DE', 'NL' ) ), ProdigiScenes::region_lists( 'prod-calendars' ) );
		self::assertContains( array( 'GB', 'EU', 'US', 'CA', 'AU', 'SE' ), ProdigiScenes::region_lists(), 'Every product of the list.' );
	}

	public function test_a_scene_is_named_in_the_admin_s_language(): void {
		self::fixture();

		Functions\when( 'determine_locale' )->justReturn( 'da_DK' );
		self::assertSame( 'Forfra', ProdigiScenes::label( 'HeadOn' ) );
		self::assertSame( 'NoSuchScene', ProdigiScenes::label( 'NoSuchScene' ), 'A scene without a name keeps its own.' );

		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		self::assertSame( 'Head On', ProdigiScenes::label( 'HeadOn' ) );
	}

	/**
	 * Reads the list built from the fixtures by bin/prodigi-scenes.mjs (its
	 * test checks the file is what the script makes of them).
	 */
	private static function fixture(): void {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/Fixtures/prodigi-scenes/prodigi-scenes.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test reads its fixture.

		self::assertIsArray( $data );
		ProdigiScenes::replace( $data );
	}

	/**
	 * The product ids of a list.
	 *
	 * @param string $file The list.
	 * @return list<string>
	 */
	private static function ids( string $file ): array {
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test reads the plugin's own file.

		return is_array( $data ) && is_array( $data['products'] ?? null ) ? array_map( 'strval', array_keys( $data['products'] ) ) : array();
	}
}
