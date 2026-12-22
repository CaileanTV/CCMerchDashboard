<?php
/**
 * Podbase's print sizes from the sheet (phase 85.2, ADR-148).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Tests\Unit\Support\InMemoryOptions;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PodbaseSpecs::class )]
final class PodbaseSpecsTest extends TestCase {

	private const CSV = __DIR__ . '/../../../Fixtures/podbase/printmaal-2026-12-22.csv';

	private InMemoryOptions $options;

	protected function setUp(): void {
		parent::setUp();

		$this->options = InMemoryOptions::install();
		PodbaseSpecs::reset();
	}

	protected function tearDown(): void {
		PodbaseSpecs::reset();
		parent::tearDown();
	}

	public function test_the_plugins_own_rows_match_the_export(): void {
		$rows = PodbaseSpecs::csv_rows( (string) file_get_contents( self::CSV ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		$read = PodbaseSpecs::from_rows( $rows );

		self::assertCount( 444, $read['variants'] );
		self::assertSame( $read['variants'], PodbaseSpecs::variants() );
		self::assertSame( array( '2026-12-22', false ), PodbaseSpecs::source() );
		self::assertCount( 337, array_filter( PodbaseSpecs::variants(), static fn( array $spec ): bool => PodbaseSpecs::phone_case( $spec['product'] ) ) );
	}

	public function test_a_tough_case_and_a_clear_case(): void {
		$tough = PodbaseSpecs::spec( 'PBV-4EY-2LR-225P' );
		$clear = PodbaseSpecs::spec( 'PBV-4FC-2PZ-223P' );

		self::assertSame(
			array(
				'product' => 'Tough Phone Case',
				'model'   => 'iPhone 17',
				'sku'     => 'IP17-GL-T',
				'type'    => PodbaseSpecs::FULL,
				'width'   => 2000,
				'height'  => 3400,
			),
			$tough
		);
		self::assertNotNull( $clear );
		self::assertSame( PodbaseSpecs::CUTOUT, $clear['type'] );
		self::assertSame( array( 892, 1815 ), array( $clear['width'], $clear['height'] ) );

		// "Full file area" at the setting's dpi (500: 101.6 × 172.7 mm, P0); "Cut-out" always at 300.
		self::assertSame( array( 101.6, 172.7 ), PodbaseSpecs::mm( $tough, 500 ) );
		self::assertSame( array( 169.3, 287.9 ), PodbaseSpecs::mm( $tough, 300 ) );
		self::assertSame( array( 75.5, 153.7 ), PodbaseSpecs::mm( $clear, 500 ) );
	}

	public function test_rows_without_id_print_or_size_are_listed_with_the_reason(): void {
		$read = PodbaseSpecs::from_rows(
			array(
				array( 'Tough Phone Case', 'iPhone 18 Pro', '', 'IP18-GL-T', 'Full file area', '2000 x 3400' ),
				array( 'Premium Screen Protector', 'iPhone 17', 'PBV-AAA-BBB-CCC', 'SCPR', 'none', 'Not required' ),
				array( 'Desk Mat', 'Large', 'PBV-AAA-BBB-DDD', 'DM', 'Full file area', 'big' ),
				array( 'Snap Phone Case', 'Pixel 9', 'pbv-aaa-bbb-eee', 'SN', 'Full file area', '2000×3400' ),
				array( '', '', '', '', '', '' ),
			)
		);

		self::assertSame( array( 'PBV-AAA-BBB-EEE' ), array_keys( $read['variants'] ) );
		self::assertSame( array( PodbaseSpecs::NO_ID, PodbaseSpecs::NO_PRINT, PodbaseSpecs::NO_SIZE ), array_column( $read['unused'], 'reason' ) );
	}

	public function test_an_uploaded_export_is_used_instead(): void {
		$this->options->options[ PodbaseSpecs::OPTION ] = array(
			'format' => PodbaseSpecs::FORMAT,
			'date'   => '2027-01-05',
			'rows'   => array( array( 'Snap Phone Case', 'iPhone 18', 'PBV-NEW-ONE-001', 'IP18-SN', 'Full file area', '2000 x 3400' ) ),
		);

		self::assertSame( array( 'PBV-NEW-ONE-001' ), array_keys( PodbaseSpecs::variants() ) );
		self::assertSame( array( '2027-01-05', true ), PodbaseSpecs::source() );

		// A stored value of another form is not used.
		PodbaseSpecs::reset();
		$this->options->options[ PodbaseSpecs::OPTION ] = array( 'rows' => 'x' );
		self::assertCount( 444, PodbaseSpecs::variants() );
	}

	public function test_a_csv_with_quoted_fields_is_read_and_a_wrong_one_refused(): void {
		$csv = "\xEF\xBB\xBFSKU,Product,Model,Variant ID,Design file type,Print file dimensions (width x height),Step 1\r\n"
			. "IP17-GL-T,Tough Phone Case,iPhone 17,PBV-4EY-2LR-225P,Full file area,2000 x 3400,\"Fill all, \"\"really\"\"\nall\"\r\n";

		self::assertSame( array( array( 'Tough Phone Case', 'iPhone 17', 'PBV-4EY-2LR-225P', 'IP17-GL-T', 'Full file area', '2000 x 3400' ) ), PodbaseSpecs::csv_rows( $csv ) );

		foreach ( array( '', "Product,Model\r\nA,B\r\n", "Product,Model,Variant ID,SKU,Design file type,Print file dimensions\r\nA,B,,C,none,Not required\r\n" ) as $wrong ) {
			try {
				PodbaseSpecs::csv_rows( $wrong );
				self::fail( 'Expected PODBASE_SPECS.' );
			} catch ( DesignerException $e ) {
				self::assertSame( DesignerException::PODBASE_SPECS, $e->reason() );
			}
		}
	}
}
