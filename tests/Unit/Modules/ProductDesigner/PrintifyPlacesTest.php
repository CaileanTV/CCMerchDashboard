<?php
/**
 * The administrator's own country for a Printify producer (2.16.4).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintifyCatalog::class )]
final class PrintifyPlacesTest extends TestCase {

	/**
	 * The stored option, or null when deleted.
	 *
	 * @var mixed
	 */
	private mixed $stored = null;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->alias(
			function ( string $name, mixed $fallback = false ): mixed {
				if ( PrintifyCatalog::PLACES !== $name || null === $this->stored ) {
					return $fallback;
				}

				return $this->stored;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( string $name, mixed $value ): bool {
				self::assertSame( PrintifyCatalog::PLACES, $name );
				$this->stored = $value;

				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( string $name ): bool {
				self::assertSame( PrintifyCatalog::PLACES, $name );
				$this->stored = null;

				return true;
			}
		);
	}

	public function test_woyc_is_placed_in_italy_and_back_at_its_address(): void {
		// WOYC (23) has an address in the US at Printify and makes phone cases in Italy (owner 2026-12-21).
		self::assertTrue( PrintifyCatalog::set_place( 23, ' it ' ) );
		self::assertTrue( PrintifyCatalog::set_place( 5, 'DE' ) );
		self::assertSame(
			array(
				5  => 'DE',
				23 => 'IT',
			),
			PrintifyCatalog::chosen_places()
		);

		self::assertTrue( PrintifyCatalog::set_place( 23, '' ) );
		self::assertSame( array( 5 => 'DE' ), PrintifyCatalog::chosen_places() );

		self::assertTrue( PrintifyCatalog::set_place( 5, '' ) );
		self::assertNull( $this->stored, 'The option goes when nothing is chosen.' );
	}

	public function test_only_a_producer_and_a_country_in_the_eu_are_kept(): void {
		self::assertFalse( PrintifyCatalog::set_place( 23, 'US' ) );
		self::assertFalse( PrintifyCatalog::set_place( 23, 'GB' ) );
		self::assertFalse( PrintifyCatalog::set_place( 0, 'IT' ) );
		self::assertNull( $this->stored );

		$this->stored = array(
			23  => 'IT',
			'7' => 'FR',
			'x' => 'DE',
			9   => 'US',
			11  => array( 'IT' ),
		);

		self::assertSame(
			array(
				7  => 'FR',
				23 => 'IT',
			),
			PrintifyCatalog::chosen_places(),
			'A changed option keeps only what is valid.'
		);
		self::assertContains( 'IT', PrintifyCatalog::eu_countries() );
		self::assertNotContains( 'US', PrintifyCatalog::eu_countries() );
	}
}
