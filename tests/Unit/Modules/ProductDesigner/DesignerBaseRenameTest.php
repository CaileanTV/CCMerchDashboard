<?php
/**
 * Tests for the names of designer products after their base product's name.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Designs\DesignerBaseRename;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerNames;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( DesignerBaseRename::class )]
#[CoversClass( DesignerNames::class )]
final class DesignerBaseRenameTest extends TestCase {

	public function test_the_old_base_name_is_replaced_and_the_creator_s_name_and_addition_stay(): void {
		$names = array( 'Unisex Heavy Blend Hoodie', 'Hoodie' );

		self::assertSame( 'Cailean Hoodie - Logo front', DesignerBaseRename::wanted( 'Cailean Unisex Heavy Blend Hoodie - Logo front', 'Cailean', 'Hoodie', $names ) );
		self::assertSame( 'Cailean Hoodie', DesignerBaseRename::wanted( 'Cailean Unisex Heavy Blend Hoodie', 'Cailean', 'Hoodie', $names ), 'Without an addition.' );
		self::assertSame( '', DesignerBaseRename::wanted( 'Cailean Hoodie - Logo front', 'Cailean', 'Hoodie', $names ), 'Already the current name.' );
	}

	public function test_the_longest_known_name_decides_where_the_addition_starts(): void {
		// The base product was "Hoodie - Unisex" and is "Hoodie" now: " - Unisex" is not the creator's addition.
		$names = array( 'Hoodie - Unisex', 'Hoodie' );

		self::assertSame( 'Cailean Hoodie - Blue', DesignerBaseRename::wanted( 'Cailean Hoodie - Unisex - Blue', 'Cailean', 'Hoodie', $names ) );
		self::assertSame( 'Cailean Hoodie', DesignerBaseRename::wanted( 'Cailean Hoodie - Unisex', 'Cailean', 'Hoodie', $names ) );

		// And back: the current name is the longer one.
		self::assertSame( '', DesignerBaseRename::wanted( 'Cailean Hoodie - Unisex - Blue', 'Cailean', 'Hoodie - Unisex', $names ) );
		self::assertSame( 'Cailean Hoodie - Unisex - Premium', DesignerBaseRename::wanted( 'Cailean Hoodie - Premium', 'Cailean', 'Hoodie - Unisex', $names ), 'A name that is only the shorter one gets the current name.' );
	}

	public function test_an_old_name_saved_as_the_addition_goes_away(): void {
		$names = array( 'Zip-Hoodie', 'Zip Hoodie' );

		self::assertSame( 'Cai_TV Zip-Hoodie', DesignerBaseRename::wanted( 'Cai_TV Zip-Hoodie - Cai_TV Zip Hoodie', 'Cai_TV', 'Zip-Hoodie', $names ) );
		self::assertSame( 'Cai_TV Zip-Hoodie - Blue', DesignerBaseRename::wanted( 'Cai_TV Zip-Hoodie - Cai_TV Zip Hoodie - Blue', 'Cai_TV', 'Zip-Hoodie', $names ) );

		self::assertSame( '', DesignerNames::known_addition( 'Cai_TV Zip Hoodie', 'Cai_TV', $names ), 'A draft without an addition stays without one.' );
		self::assertSame( 'Blue', DesignerNames::known_addition( 'Cai_TV Zip Hoodie - Blue', 'Cai_TV', $names ) );
		self::assertSame( '', DesignerNames::known_addition( 'Cai_TV Zip Hoodie', 'Cai_TV', array( 'Zip-Hoodie' ) ), 'Only the hyphen differs, and no former name is known.' );
		self::assertSame( 'Blue', DesignerNames::known_addition( 'Cai_TV zip  hoodie - Blue', 'Cai_TV', array( 'Zip-Hoodie' ) ) );
		self::assertNull( DesignerNames::known_addition( 'Cai_TV fan club', 'Cai_TV', $names ), 'The creator\'s own words.' );
		self::assertSame( 'Hoodie', DesignerNames::known_addition( 'Tee - Hoodie', '', array( 'Hoodie', 'Tee' ) ), 'No creator\'s name: only the first part is fixed.' );
	}

	public function test_a_creator_s_former_name_is_no_addition(): void {
		$names = array( 'Zip-Hoodie', 'Hoodie' );

		self::assertSame( '', DesignerNames::known_addition( 'Old Name Zip Hoodie', 'Cai_TV', $names, true ) );
		self::assertSame( 'Blue Hoodie', DesignerNames::known_addition( 'Old Name Zip Hoodie - Blue Hoodie', 'Cai_TV', $names, true ), 'The addition may name the product again.' );
		self::assertSame( 'Cai_TV Zip-Hoodie - Blue', DesignerBaseRename::wanted( 'Old Name Zip Hoodie - Blue', 'Cai_TV', 'Zip-Hoodie', $names, true ) );
		self::assertSame( '', DesignerBaseRename::wanted( 'Cai_TV Zip-Hoodie - Blue Hoodie', 'Cai_TV', 'Zip-Hoodie', $names, true ), 'A right name stays.' );
		self::assertNull( DesignerNames::known_addition( 'Old Name Zip Hoodie', 'Cai_TV', $names ), 'The creator never had another name: their own words.' );
		self::assertNull( DesignerNames::known_addition( 'Stream merch', 'Cai_TV', $names, true ) );
	}

	public function test_a_name_without_a_known_base_name_stays(): void {
		$names = array( 'Hoodie', 'Sweatshirt' );

		self::assertNull( DesignerBaseRename::wanted( 'My own hoodie', 'Cailean', 'Hoodie', $names ), 'From before the naming rule.' );
		self::assertNull( DesignerBaseRename::wanted( 'Cailean Crewneck - Logo', 'Cailean', 'Hoodie', $names ), 'A name the audit log does not know.' );
		self::assertNull( DesignerBaseRename::wanted( 'Cailean Hoodies - Logo', 'Cailean', 'Hoodie', $names ), 'A name only starting like a known one.' );
		self::assertNull( DesignerBaseRename::wanted( 'Other Sweatshirt - Logo', 'Cailean', 'Hoodie', $names ), 'Another creator\'s name.' );
	}

	public function test_a_long_addition_loses_its_end_and_a_creator_without_a_name_works(): void {
		$long   = str_repeat( 'a', 110 );
		$wanted = DesignerBaseRename::wanted( 'Cailean Tee - ' . $long, 'Cailean', 'Organic cotton t-shirt', array( 'Organic cotton t-shirt', 'Tee' ) );

		self::assertIsString( $wanted );
		self::assertSame( 120, mb_strlen( $wanted ) );
		self::assertStringStartsWith( 'Cailean Organic cotton t-shirt - aaa', $wanted );

		self::assertSame( 'Hoodie - Logo', DesignerBaseRename::wanted( 'Sweatshirt - Logo', '', 'Hoodie', array( 'Sweatshirt', 'Hoodie' ) ) );
		self::assertSame( 'Kaffekrus - Æblegrøn', DesignerBaseRename::wanted( 'Krus - Æblegrøn', '', 'Kaffekrus', array( 'Kaffekrus', 'Krus' ) ), 'Danish letters.' );
	}
}
