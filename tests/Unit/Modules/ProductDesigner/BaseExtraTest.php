<?php
/**
 * A base product's third choice, e.g. a screen protector (phase 81, ADR-143).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use InvalidArgumentException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BasePriceSchedule;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariations;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass( BaseExtra::class )]
#[CoversClass( BasePriceSchedule::class )]
#[CoversClass( DesignerVariations::class )]
#[CoversClass( DesignerPrices::class )]
#[CoversClass( PrintifyCatalog::class )]
final class BaseExtraTest extends TestCase {

	/**
	 * "Skærmbeskyttelse": "Uden" everywhere, "Med" for two models at 49 kr.
	 *
	 * @param bool $creator_chooses Whether the creator ticks the values.
	 */
	private static function protector( bool $creator_chooses = true ): BaseExtra {
		return new BaseExtra(
			'Skærmbeskyttelse',
			array(
				array(
					'key'   => 'without',
					'name'  => 'Uden',
					'units' => 0,
					'sizes' => null,
				),
				array(
					'key'   => 'with',
					'name'  => 'Med',
					'units' => 490000,
					'sizes' => array( 'iPhone 15', 'iPhone 18 Pro' ),
				),
			),
			$creator_chooses
		);
	}

	public function test_a_value_exists_only_in_its_sizes_and_the_standard_everywhere(): void {
		$extra = self::protector();

		self::assertSame( array( 'without', 'with' ), $extra->in_size( 'iPhone 15' ) );
		self::assertSame( array( 'without' ), $extra->in_size( 'iPhone 8' ) );
		self::assertSame( 'without', $extra->first() );
	}

	public function test_the_creator_ticks_values_but_never_loses_the_standard(): void {
		$extra = self::protector();

		self::assertSame( array( 'without' ), $extra->offered( array() ) );
		self::assertSame( array( 'without', 'with' ), $extra->offered( array( 'with' ) ) );
		self::assertSame( array( 'without', 'with' ), $extra->offered( null ), 'Nothing stored means every value.' );
		self::assertSame( array( 'without' ), $extra->in_size( 'iPhone 15', array() ) );
	}

	public function test_without_the_creators_choice_every_value_is_offered(): void {
		self::assertSame( array( 'without', 'with' ), self::protector( false )->offered( array() ) );
	}

	public function test_the_standard_value_is_priced_as_the_size_itself(): void {
		$extra = self::protector();

		self::assertSame( 'iPhone 15', $extra->price_key( 'iPhone 15', 'without' ) );
		self::assertSame( "iPhone 15\x1Fwith", $extra->price_key( 'iPhone 15', 'with' ) );
		self::assertSame( "iPhone 15\x1Fwith", DesignerPrices::price_key( 'iPhone 15', 'with' ) );
		self::assertSame( 'iPhone 15', DesignerPrices::price_key( 'iPhone 15', '' ) );
	}

	public function test_it_is_stored_with_prices_as_decimals_and_read_back(): void {
		$stored = self::protector()->to_array();

		self::assertSame( '49.0000', $stored['values'][1]['price'] );
		self::assertTrue( $stored['creator_chooses'] );
		self::assertEquals( self::protector(), BaseExtra::from_array( $stored ) );
		self::assertNull( BaseExtra::from_array( array( 'name' => 'X' ) ) );
		self::assertNull( BaseExtra::from_array( 'nonsense' ) );
	}

	public function test_an_old_choice_without_the_switch_lets_the_creator_choose(): void {
		$stored = self::protector( false )->to_array();
		unset( $stored['creator_chooses'] );

		self::assertTrue( BaseExtra::from_array( $stored )?->creator_chooses );
	}

	public function test_only_a_higher_surcharge_of_a_kept_value_is_an_increase(): void {
		$now   = self::protector();
		$saved = new BaseExtra(
			'Skærmbeskyttelse',
			array(
				$now->values[0],
				array_merge( $now->values[1], array( 'units' => 590000 ) ),
				array(
					'key'   => 'glass',
					'name'  => 'Glas',
					'units' => 990000,
					'sizes' => null,
				),
			)
		);

		self::assertSame( array( 'with' => 590000 ), BasePriceSchedule::extra_increases( $now, $saved ), 'A new value is a new variation, no increase.' );
		self::assertSame( array(), BasePriceSchedule::extra_increases( $saved, $now ) );
		self::assertSame(
			490000,
			$saved->with_units(
				array(
					'with'    => 490000,
					'without' => 100,
					'gone'    => 1,
				)
			)->values[1]['units']
		);
		self::assertSame( 0, $saved->with_units( array( 'without' => 100 ) )->values[0]['units'], 'The standard never gets a surcharge.' );
	}

	public function test_sizes_the_base_product_lost_are_left_out(): void {
		$within = self::protector()->within( array( 'iPhone 15', 'iPhone 8' ) );

		self::assertSame( array( 'iPhone 15' ), $within?->values[1]['sizes'] );
		self::assertNull( self::protector()->within( array( 'iPhone 8' ) ), 'A choice with one value is none.' );
	}

	/**
	 * A value.
	 *
	 * @param string            $key   Key.
	 * @param string            $name  Name.
	 * @param int               $units Price.
	 * @param list<string>|null $sizes Sizes; null for all.
	 * @return array{key: string, name: string, units: int, sizes: list<string>|null}
	 */
	private static function value( string $key, string $name, int $units = 0, ?array $sizes = null ): array {
		return array(
			'key'   => $key,
			'name'  => $name,
			'units' => $units,
			'sizes' => $sizes,
		);
	}

	/**
	 * Values that are refused.
	 *
	 * @return array<string, array{0: string, 1: list<array{key: string, name: string, units: int, sizes: list<string>|null}>}>
	 */
	public static function refused(): array {
		$plain = self::value( ... );

		return array(
			'no name'                 => array( ' ', array( $plain( 'a', 'A' ), $plain( 'b', 'B' ) ) ),
			'one value'               => array( 'X', array( $plain( 'a', 'A' ) ) ),
			'same names'              => array( 'X', array( $plain( 'a', 'Med' ), $plain( 'b', 'med' ) ) ),
			'same keys'               => array( 'X', array( $plain( 'a', 'A' ), $plain( 'a', 'B' ) ) ),
			'a bad key'               => array( 'X', array( $plain( 'a', 'A' ), $plain( 'B b', 'B' ) ) ),
			'a negative price'        => array( 'X', array( $plain( 'a', 'A' ), $plain( 'b', 'B', -1 ) ) ),
			'a standard with sizes'   => array( 'X', array( $plain( 'a', 'A', 0, array( 'S' ) ), $plain( 'b', 'B' ) ) ),
			'a standard with a price' => array( 'X', array( $plain( 'a', 'A', 100 ), $plain( 'b', 'B' ) ) ),
			'a value without sizes'   => array( 'X', array( $plain( 'a', 'A' ), $plain( 'b', 'B', 0, array() ) ) ),
		);
	}

	/**
	 * A choice that is incomplete is refused.
	 *
	 * @param string                                                                       $name   Name.
	 * @param list<array{key: string, name: string, units: int, sizes: list<string>|null}> $values Values.
	 */
	#[DataProvider( 'refused' )]
	public function test_an_incomplete_choice_is_refused( string $name, array $values ): void {
		$this->expectException( InvalidArgumentException::class );

		new BaseExtra( $name, $values );
	}

	public function test_a_size_counts_once_per_value_it_has(): void {
		$extra = self::protector();
		$sizes = array( 'iPhone 8', 'iPhone 15', 'iPhone 18 Pro' );

		self::assertSame( 3, DesignerVariations::count( array( 'glossy' ), $sizes, null ), 'Without the choice.' );
		self::assertSame( 10, DesignerVariations::count( array( 'glossy', 'matte' ), $sizes, null, $extra ), '3 + 2 with a protector, in two colours.' );
		self::assertSame( 3, DesignerVariations::count( array( 'glossy' ), $sizes, null, $extra, array() ), 'Only the standard ticked.' );
		self::assertSame( 3, DesignerVariations::count( array( 'glossy' ), $sizes, array( 'glossy' => array( 'iPhone 8', 'iPhone 15' ) ), $extra ), 'Only the pairs that are made.' );
	}

	public function test_the_ticked_values_are_read_from_their_json(): void {
		self::assertNull( DesignerPrices::extras( null ) );
		self::assertSame( array(), DesignerPrices::extras( '[]' ) );
		self::assertSame( array( 'with' ), DesignerPrices::extras( '["with",3]' ) );
	}

	public function test_the_import_pairs_phone_models_with_their_screen_protector(): void {
		Functions\when( '__' )->returnArg();
		$suggested = PrintifyCatalog::extra_pairs( array( 'iPhone 8', 'iPhone 15', 'iPhone 15 with Screen Protector', 'Galaxy S24 with Screen Protector', 'iPhone 18 Pro', 'iPhone 18 Pro with Screen Protector' ) );

		self::assertNotNull( $suggested );
		self::assertSame( 'Screen protector', $suggested['name'] );
		self::assertSame(
			array(
				'iPhone 15 with Screen Protector'     => 'iPhone 15',
				'iPhone 18 Pro with Screen Protector' => 'iPhone 18 Pro',
			),
			$suggested['pairs'],
			'A model with a protector but without a plain one stays a size.'
		);
		self::assertNull( PrintifyCatalog::extra_pairs( array( 'S', 'M', 'L' ) ) );
	}

	public function test_the_most_common_kind_of_pair_is_suggested(): void {
		$suggested = PrintifyCatalog::extra_pairs( array( 'A', 'B', 'A with lid', 'B with lid', 'A with strap' ) );
		self::assertNotNull( $suggested );

		self::assertSame(
			array(
				'Lid',
				array(
					'A with lid' => 'A',
					'B with lid' => 'B',
				),
			),
			array( $suggested['name'], $suggested['pairs'] )
		);
	}
}
