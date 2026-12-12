<?php
/**
 * Tests for Prodigi's places of production (step 79.3, ADR-139).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;
use MerchBoard\Tests\Unit\Support\InMemoryOptions;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( ProdigiRegions::class )]
final class ProdigiRegionsTest extends TestCase {

	private InMemoryOptions $options;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
		$this->options = InMemoryOptions::install();
	}

	public function test_a_country_in_the_eu_counts_as_eu_and_uk_as_gb(): void {
		self::assertSame( 'EU', ProdigiRegions::place( 'DE' ) );
		self::assertSame( 'EU', ProdigiRegions::place( 'nl' ) );
		self::assertSame( 'GB', ProdigiRegions::place( 'UK' ) );
		self::assertSame( 'US', ProdigiRegions::place( 'US' ) );
		self::assertSame( array( 'GB', 'US', 'AU', 'EU' ), ProdigiRegions::places( array( 'GB', 'US', 'AU', 'DE', 'NL' ) ), 'The calendars: made in GB, US, AU, DE and NL.' );
	}

	public function test_a_choice_is_kept_in_its_order_and_nothing_valid_is_empty(): void {
		self::assertSame( array( 'GB', 'EU' ), ProdigiRegions::sanitize( array( 'GB', 'EU', 'eu', 'not a code', 7 ) ) );
		self::assertSame( array(), ProdigiRegions::sanitize( array() ) );
		self::assertSame( array(), ProdigiRegions::sanitize( 'EU' ) );
		self::assertSame( ProdigiRegions::ONLY, ProdigiRegions::mode( 'whatever' ) );
		self::assertSame( ProdigiRegions::PREFER, ProdigiRegions::mode( ProdigiRegions::PREFER ) );
	}

	public function test_the_options_come_from_the_data_with_eu_and_gb_first(): void {
		self::assertSame(
			array( 'EU', 'GB', 'US', 'AU', 'KR' ),
			ProdigiRegions::options( array( array( 'KR', 'US' ), array( 'GB', 'SE' ), array( 'AU', 'DE' ) ) )
		);
		self::assertSame( array( 'GB' ), ProdigiRegions::options( array( array( 'GB' ) ) ), 'Only what the data has.' );
	}

	public function test_an_sku_counts_under_its_highest_chosen_place(): void {
		$frames = array( 'GB', 'EU', 'US', 'CA', 'AU', 'SE' );
		$cards  = array( 'GB' );
		$mugs   = array( 'US' );

		self::assertSame( 0, ProdigiRegions::rank( $frames, array( 'EU', 'GB' ) ) );
		self::assertSame( 1, ProdigiRegions::rank( $cards, array( 'EU', 'GB' ) ) );
		self::assertNull( ProdigiRegions::rank( $mugs, array( 'EU', 'GB' ) ) );
		self::assertSame( 0, ProdigiRegions::rank( $frames, array( 'GB', 'EU' ) ), 'The order is the priority.' );
		self::assertSame( 2, ProdigiRegions::rank( array(), array( 'EU', 'GB' ) ), 'Places not known: after every chosen one.' );
	}

	public function test_only_the_chosen_places_or_the_chosen_ones_first(): void {
		self::assertTrue( ProdigiRegions::allowed( array( 'GB' ), array( 'EU', 'GB' ), ProdigiRegions::ONLY ) );
		self::assertFalse( ProdigiRegions::allowed( array( 'US' ), array( 'EU', 'GB' ), ProdigiRegions::ONLY ) );
		self::assertFalse( ProdigiRegions::allowed( array( 'GB' ), array( 'EU' ), ProdigiRegions::ONLY ), 'Only EU leaves the cards out.' );
		self::assertTrue( ProdigiRegions::allowed( array( 'US', 'DE' ), array( 'EU' ), ProdigiRegions::ONLY ), 'Made in Germany counts as EU.' );
		self::assertTrue( ProdigiRegions::allowed( array( 'US' ), array( 'EU', 'GB' ), ProdigiRegions::PREFER ) );
		self::assertTrue( ProdigiRegions::allowed( array(), array( 'EU' ), ProdigiRegions::ONLY ), 'Places not known are allowed.' );
	}

	public function test_names_have_the_code_and_a_country_is_shown_after_its_place(): void {
		self::assertSame( 'United Kingdom (GB)', ProdigiRegions::label( 'GB' ) );
		self::assertSame( 'EU (EU)', ProdigiRegions::label( 'EU' ) );
		self::assertSame( 'ZZ', ProdigiRegions::label( 'ZZ' ), 'No name known: the code.' );
		self::assertSame( 'GB, US, AU, EU (DE, NL)', ProdigiRegions::made_in( array( 'GB', 'US', 'AU', 'DE', 'NL' ) ) );
		self::assertSame( 'EU', ProdigiRegions::made_in( array( 'EU' ) ) );
		self::assertSame( '', ProdigiRegions::made_in( array() ) );
	}

	public function test_a_choice_needs_a_place_and_a_country_is_stored_as_its_place(): void {
		self::assertSame( array( 'GB', 'EU' ), ProdigiRegions::chosen( array( 'GB', 'DE', 'EU' ) ), 'DE is EU, once.' );

		foreach ( array( array(), array( 'not a code' ), 'EU', null ) as $none ) {
			try {
				ProdigiRegions::chosen( $none );
				self::fail( 'A choice without places is refused.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::PRODIGI_REGIONS, $e->reason() );
			}
		}
	}

	public function test_a_base_product_has_its_own_choice_or_the_settings_default(): void {
		self::assertSame(
			array(
				'regions' => array( 'EU', 'GB' ),
				'mode'    => ProdigiRegions::ONLY,
				'own'     => false,
			),
			ProdigiRegions::of( null ),
			'EU, then GB, only those: the default (ADR-139).'
		);

		$this->options->options[ Settings::OPTION ] = array(
			Settings::PRODIGI_REGIONS     => array( 'GB', 'US' ),
			Settings::PRODIGI_REGION_MODE => 'prefer',
		);
		self::assertSame( array( 'GB', 'US' ), ProdigiRegions::of( array( 'prodigi_regions' => array() ) )['regions'], 'No own choice: the settings.' );
		self::assertSame(
			array(
				'regions' => array( 'US' ),
				'mode'    => ProdigiRegions::ONLY,
				'own'     => true,
			),
			ProdigiRegions::of(
				array(
					'prodigi_regions'     => array( 'US' ),
					'prodigi_region_mode' => 'whatever',
				)
			)
		);
	}

	public function test_the_choice_switches_off_skus_made_only_elsewhere_and_never_unknown_ones(): void {
		$provider = array(
			'prodigi_regions'     => array( 'EU' ),
			'prodigi_region_mode' => ProdigiRegions::ONLY,
			'sku_regions'         => array(
				'GLOBAL-CFP-A4'   => array( 'GB', 'EU', 'US' ),
				'GLOBAL-CARD-A5'  => array( 'GB' ),
				'GLOBAL-MUG-11OZ' => array( 'US', 'DE' ),
				'GLOBAL-OLD'      => array(),
			),
		);

		self::assertSame( array( 'GLOBAL-CARD-A5' => true ), ProdigiRegions::off( $provider ) );
		self::assertSame( array(), ProdigiRegions::off( array_merge( $provider, array( 'prodigi_region_mode' => ProdigiRegions::PREFER ) ) ), 'Preferring switches nothing off.' );
		self::assertSame( array(), ProdigiRegions::off( null ), 'No provider data: nothing.' );
	}

	public function test_skus_switched_on_or_off_by_hand_win_over_the_production_location(): void {
		$provider = array(
			'variants'            => array(
				'black' => array(
					'A4' => 'GLOBAL-CFP-A4',
					'A5' => 'GLOBAL-CARD-A5',
				),
				'white' => array(
					'A4' => 'GLOBAL-MUG-11OZ',
					'A5' => 'GLOBAL-CARD-A5',
				),
			),
			'prodigi_regions'     => array( 'EU' ),
			'prodigi_region_mode' => ProdigiRegions::ONLY,
			'sku_regions'         => array(
				'GLOBAL-CFP-A4'   => array( 'GB', 'EU' ),
				'GLOBAL-CARD-A5'  => array( 'GB' ),
				'GLOBAL-MUG-11OZ' => array( 'DE' ),
			),
			'prodigi_sku_on'      => array( 'GLOBAL-CARD-A5' ),
			'prodigi_sku_off'     => array( 'GLOBAL-MUG-11OZ' ),
		);

		// Step 79.3a: the card is made only in GB but switched on; the mug is made in the EU but switched off.
		self::assertSame( array( 'GLOBAL-CARD-A5' => true ), ProdigiRegions::off_by_place( $provider ) );
		self::assertSame( array( 'GLOBAL-MUG-11OZ' => true ), ProdigiRegions::off( $provider ) );
		self::assertSame( 2, ProdigiRegions::used( $provider ) );
		self::assertSame( 0, ProdigiRegions::used( array_merge( $provider, array( 'prodigi_sku_on' => array(), 'prodigi_sku_off' => array( 'GLOBAL-CFP-A4', 'GLOBAL-MUG-11OZ' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// Only what differs from the location is kept, of the product's own SKUs, once each, in the product's order.
		self::assertSame(
			array(
				'on'  => array( 'GLOBAL-CARD-A5' ),
				'off' => array( 'GLOBAL-CFP-A4', 'GLOBAL-MUG-11OZ' ),
			),
			ProdigiRegions::manual(
				$provider,
				array( 'GLOBAL-CARD-A5', 'GLOBAL-CFP-A4', 'NOT-OURS', 7 ),
				array( 'GLOBAL-MUG-11OZ', 'GLOBAL-CARD-A5', 'GLOBAL-CFP-A4', 'GLOBAL-MUG-11OZ', 'NOT-OURS' )
			)
		);
		self::assertSame(
			array(
				'on'  => array(),
				'off' => array(),
			),
			ProdigiRegions::manual( $provider, 'nonsense', null )
		);
		self::assertSame( array( 'A', 'B' ), ProdigiRegions::skus( array( 'A', 'B', 'A', '', 3, str_repeat( 'x', 101 ) ) ) );
	}

	public function test_the_picture_sku_is_the_first_made_in_the_highest_place(): void {
		$provider = array(
			'prodigi_regions'     => array( 'EU', 'GB' ),
			'prodigi_region_mode' => ProdigiRegions::PREFER,
			'sku_regions'         => array(
				'US-ONLY' => array( 'US' ),
				'GB-ONLY' => array( 'GB' ),
				'EU-MADE' => array( 'DE', 'GB' ),
				'EU-OFF'  => array( 'NL' ),
			),
			'prodigi_sku_off'     => array( 'EU-OFF' ),
		);

		// Step 79.4 (ADR-140): EU before GB, places not known next, places not chosen after them, switched off last.
		self::assertSame( array( 'EU-MADE', 'GB-ONLY', 'NEW', 'US-ONLY', 'EU-OFF' ), ProdigiRegions::ranked( array( 'US-ONLY', 'EU-OFF', 'GB-ONLY', 'EU-MADE', 'NEW', 'GB-ONLY' ), $provider ) );
		self::assertSame( array( 'B', 'A' ), ProdigiRegions::ranked( array( 'B', 'A' ), null ), 'No places known: the order given.' );
	}

	public function test_the_import_list_counts_the_variants_the_choice_allows(): void {
		$counts = array(
			'EU GB' => 10,
			'GB'    => 4,
			'US'    => 3,
			''      => 1,
		);

		self::assertSame( 15, ProdigiRegions::usable_count( $counts, array( 'EU', 'GB' ), ProdigiRegions::ONLY ), 'Places not known count.' );
		self::assertSame( 11, ProdigiRegions::usable_count( $counts, array( 'EU' ), ProdigiRegions::ONLY ) );
		self::assertSame( 18, ProdigiRegions::usable_count( $counts, array( 'EU' ), ProdigiRegions::PREFER ) );
	}

	public function test_a_stored_choice_is_checked_and_never_empty(): void {
		$this->options->options[ Settings::OPTION ] = array(
			Settings::PRODIGI_REGIONS     => array( 'GB', 'gb', 'GB', 'EU', 'not a code' ),
			Settings::PRODIGI_REGION_MODE => 'prefer',
		);
		self::assertSame( array( 'GB', 'EU' ), Settings::prodigi_regions() );
		self::assertSame( 'prefer', Settings::prodigi_region_mode() );

		$this->options->options[ Settings::OPTION ] = array( Settings::PRODIGI_REGIONS => array() );
		self::assertSame( array( 'EU', 'GB' ), Settings::prodigi_regions(), 'An empty choice is the default.' );
		self::assertSame( 'only', Settings::prodigi_region_mode() );
	}
}
