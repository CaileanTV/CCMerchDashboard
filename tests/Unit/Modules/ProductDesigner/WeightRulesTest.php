<?php
/**
 * Tests for the weight rules of base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\Bases\WeightRules;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerSettings;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( WeightRules::class )]
#[CoversClass( DesignerSettings::class )]
final class WeightRulesTest extends TestCase {

	public function test_the_owner_s_rules_give_each_product_type_its_weight(): void {
		$rules = Settings::DEFAULT_DESIGNER_WEIGHT_RULES;
		$cases = array(
			'Unisex Heavy Blend Hoodie'      => 650,
			'Hættetrøje med lynlås'          => 650,
			'Crewneck Sweatshirt'            => 550,
			'Organic tee'                    => 200,
			'T-Shirt Classic'                => 200,
			'Snapback Cap'                   => 120,
			'Beanie'                         => 120,
			'LED-musemåtte'                  => 500,
			'Musemåtte XL'                   => 350,
			'Plakat A3'                      => 250,
			'Krus 11 oz'                     => 450,
			'Stainless steel water bottle'   => 350,
			'Vandflaske i stål'              => 350,
			'Kaffekrus'                      => 450,
			'Tote bag'                       => 200,
			'Sokker'                         => 80,
			'Sticker sheet'                  => 20,
			'iPhone case'                    => 50,
			'Something without a known word' => null,
		);

		foreach ( $cases as $name => $grams ) {
			self::assertSame( $grams, WeightRules::guess( $name, $rules ), $name );
		}
	}

	public function test_a_word_counts_at_the_start_of_a_word_and_a_long_one_also_at_the_end(): void {
		$rules = "tee = 0.2\nflaske = 0.35\nhat = 0.12";

		self::assertNull( WeightRules::guess( 'Stainless steel', $rules ), '"tee" is inside "steel".' );
		self::assertSame( 350, WeightRules::guess( 'Vandflaske', $rules ), 'Four letters or more: also at the end.' );
		self::assertNull( WeightRules::guess( 'Chat mug', $rules ), 'Three letters: never at the end.' );
		self::assertSame( 120, WeightRules::guess( 'Bucket HAT', $rules ), 'Case does not matter.' );
	}

	public function test_the_first_rule_wins(): void {
		self::assertSame( 500, WeightRules::guess( 'LED musemåtte', "led musemåtte = 0.5\nmusemåtte = 0.35" ) );
		self::assertSame( 350, WeightRules::guess( 'LED musemåtte', "musemåtte = 0.35\nled musemåtte = 0.5" ) );
	}

	public function test_lines_are_parsed_strictly_and_written_in_one_form(): void {
		self::assertSame( array(), WeightRules::invalid_lines( "a|b = 0,5\r\n\r\n  c = 1  " ) );
		self::assertSame( array( 1, 3, 4, 5 ), WeightRules::invalid_lines( "no weight\nok = 1\n = 2\nx = 0\ny = 101" ) );
		self::assertSame( "a|b = 0.5\nc = 1", WeightRules::normalize( " A | b  = 0,50\n\nc=1.000" ) );
		self::assertSame(
			array(
				array(
					'words' => array( 'mouse pad' ),
					'grams' => 350,
				),
			),
			WeightRules::parse( "mouse   pad = 0.35\nbroken" )
		);
	}

	public function test_kilograms_and_grams(): void {
		self::assertSame( array( 350, 1000, 1, 100000, null, null, null ), array( WeightRules::grams( '0,35' ), WeightRules::grams( '1' ), WeightRules::grams( '0.001' ), WeightRules::grams( '100' ), WeightRules::grams( '0' ), WeightRules::grams( '0.0001' ), WeightRules::grams( '-1' ) ) );
		self::assertSame( array( '0.35', '1', '0.001', '12.5' ), array( WeightRules::kg( 350 ), WeightRules::kg( 1000 ), WeightRules::kg( 1 ), WeightRules::kg( 12500 ) ) );
	}

	public function test_the_default_rules_are_valid(): void {
		self::assertSame( array(), WeightRules::invalid_lines( Settings::DEFAULT_DESIGNER_WEIGHT_RULES ) );
		self::assertCount( 20, WeightRules::parse( Settings::DEFAULT_DESIGNER_WEIGHT_RULES ) );
		self::assertSame( Settings::DEFAULT_DESIGNER_WEIGHT_RULES, WeightRules::normalize( Settings::DEFAULT_DESIGNER_WEIGHT_RULES ) );
		self::assertTrue( Settings::valid_weight_rules( "a = 1\r\nb = 2" ) );
		self::assertFalse( Settings::valid_weight_rules( "a = 1\tb" ) );
		self::assertFalse( Settings::valid_weight_rules( str_repeat( 'a', Settings::DESIGNER_WEIGHT_RULES_MAX_LENGTH + 1 ) ) );
	}

	public function test_the_length_of_rules_counts_a_line_break_once_and_the_stored_form(): void {
		// Review 2.13.0: a browser sends CRLF; one line break is one character.
		$lines = implode( "\r\n", array_fill( 0, 480, 'abc = 1' ) );
		self::assertGreaterThan( Settings::DESIGNER_WEIGHT_RULES_MAX_LENGTH, mb_strlen( $lines ) );
		DesignerSettings::check_weight_rules( $lines );

		// Rules written without spaces are stored with them: too long then, so refused here.
		$compact = implode( "\n", array_fill( 0, 600, 'abc=1' ) );
		self::assertLessThan( Settings::DESIGNER_WEIGHT_RULES_MAX_LENGTH, mb_strlen( $compact ) );

		try {
			DesignerSettings::check_weight_rules( $compact );
			self::fail( 'The stored form is too long.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::WEIGHT_RULES, $e->reason() );
		}
	}
}
