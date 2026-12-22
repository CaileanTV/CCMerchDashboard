<?php
/**
 * Printify's templates of a base product's models (phase 83, ADR-145).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyApi;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyTemplates;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintifyTemplates::class )]
final class PrintifyTemplatesTest extends TestCase {

	public function test_names_are_compared_without_case_galaxy_plus_and_the_screen_protector(): void {
		self::assertSame( 'samsung s20 plus', PrintifyTemplates::key( 'Samsung Galaxy S20+' ) );
		self::assertSame( 'samsung s20 plus', PrintifyTemplates::key( 'Samsung S20 Plus' ) );
		self::assertSame( 'iphone xs max', PrintifyTemplates::key( 'iPhone XS MAX' ) );
		self::assertSame( 'iphone 14 plus', PrintifyTemplates::key( 'iPhone 14 Plus with Screen Protector' ) );
		self::assertSame( 'google pixel 8 pro', PrintifyTemplates::key( 'Google Pixel 8 Pro' ) );
	}

	public function test_a_prefix_every_file_shares_is_left_out_unless_a_size_starts_with_it(): void {
		$names = array( 'ToughCases iPhone 15 Pro', 'ToughCases Samsung S24 Ultra' );

		self::assertSame(
			array(
				'ToughCases iPhone 15 Pro'     => 'iphone 15 pro',
				'ToughCases Samsung S24 Ultra' => 'samsung s24 ultra',
			),
			PrintifyTemplates::file_keys( $names, array( 'iPhone 15 Pro' ) )
		);
		self::assertSame(
			array(
				'iPhone 15'     => 'iphone 15',
				'iPhone 15 Pro' => 'iphone 15 pro',
			),
			PrintifyTemplates::file_keys( array( 'iPhone 15', 'iPhone 15 Pro' ), array( 'iPhone 15' ) ),
			'"iPhone" is a size\'s first word: no prefix.'
		);
		self::assertSame(
			array(
				'Tough Cases iPhone 15' => 'iphone 15',
				'Tough_Cases iPhone 16' => 'iphone 16',
			),
			PrintifyTemplates::file_keys( array( 'Tough Cases iPhone 15', 'Tough_Cases iPhone 16' ), array( 'iPhone 15', 'iPhone 16' ) ),
			'A prefix of two words goes; the shared "iPhone" stays, a size starts with it.'
		);
	}

	public function test_a_file_belongs_to_the_sizes_of_its_name_and_pixels(): void {
		$match = PrintifyTemplates::match(
			array(
				'ToughCases iPhone 15 Pro'     => array( 1246, 2085 ),
				'ToughCases Samsung S24 Ultra' => array( 1364, 2296 ),
				'ToughCases iPhone 8'          => array( 1000, 1000 ),
				'ToughCases Nokia 3310'        => array( 900, 1800 ),
			),
			array(
				'iPhone 15 Pro'                       => array( '1246×2085' ),
				'iPhone 15 Pro with Screen Protector' => array( '1246×2085' ),
				'Samsung Galaxy S24 Ultra'            => array( '1364×2296' ),
				'iPhone 8'                            => array( '1152×1853' ),
				'iPhone 16'                           => array( '1246×2085' ),
			)
		);

		self::assertSame(
			array(
				'iPhone 15 Pro'                       => 'ToughCases iPhone 15 Pro',
				'iPhone 15 Pro with Screen Protector' => 'ToughCases iPhone 15 Pro',
				'Samsung Galaxy S24 Ultra'            => 'ToughCases Samsung S24 Ultra',
			),
			$match['sizes'],
			'iPhone 16 has the same pixels but another name; iPhone 8 the name but other pixels.'
		);
		self::assertSame( array( 'ToughCases iPhone 8', 'ToughCases Nokia 3310' ), $match['files'] );
	}

	public function test_the_summary_counts_the_sizes_with_a_template(): void {
		$base = new BaseProduct( 3, BaseProduct::DRAFT, PrintifyCatalog::SOURCE, 'Tough Case', '', 1500000, 'DKK', null, array(), array( 'iPhone 8', 'iPhone 15 Pro', 'Pixel 9' ), array() );

		self::assertNull( PrintifyTemplates::summary( array( 'printify_templates' => array() ), $base ) );
		self::assertSame(
			array(
				'found'   => 1,
				'sizes'   => 3,
				'files'   => array( 'ToughCases Nokia 3310' ),
				'missing' => array( 'iPhone 8', 'Pixel 9' ),
			),
			PrintifyTemplates::summary(
				array(
					'printify_templates'       => array(
						'iPhone 15 Pro' => 41,
						'Gone model'    => 42,
					),
					'printify_template_misses' => array(
						'files' => array( 'ToughCases Nokia 3310' ),
						'sizes' => array(),
					),
				),
				$base
			)
		);
	}

	public function test_only_printifys_own_catalog_address_is_taken(): void {
		self::assertSame( 1, preg_match( PrintifyApi::TEMPLATES, 'https://images.printify.com/api/catalog/69776807b60ce5d3e200f002' ) );
		self::assertSame( 0, preg_match( PrintifyApi::TEMPLATES, 'https://images.printify.com/api/catalog/69776807b60ce5d3e200f002/../x' ) );
		self::assertSame( 0, preg_match( PrintifyApi::TEMPLATES, 'https://images.printify.com.evil.test/api/catalog/69776807b60ce5d3e200f002' ) );
		self::assertSame( 0, preg_match( PrintifyApi::TEMPLATES, 'http://images.printify.com/api/catalog/69776807b60ce5d3e200f002' ) );
	}
}
