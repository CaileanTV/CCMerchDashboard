<?php
/**
 * Podbase's phone cases as base products (step 85.3, ADR-147, ADR-148).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Database\TransactionSupport;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Alerts\Chatbot\ChatCipher;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariations;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseApi;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Tests\Unit\Support\FakeDatabase;
use MerchBoard\Tests\Unit\Support\InMemoryOptions;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

require_once dirname( __DIR__, 3 ) . '/Fixtures/wp-rest.php';

#[CoversClass( PodbaseCatalog::class )]
final class PodbaseCatalogTest extends TestCase {

	private InMemoryOptions $options;

	/**
	 * The catalog Podbase answers with.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $answer = array();

	protected function setUp(): void {
		parent::setUp();

		$this->options = InMemoryOptions::install();
		$this->answer  = self::catalog();
		PodbaseSpecs::reset();

		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'current_time' )->justReturn( '2026-12-22 12:00:00' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'sanitize_text_field' )->alias( static fn( string $text ): string => trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $text ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stand-in.
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( static fn( array $response ): int => (int) ( $response['response']['code'] ?? 0 ) );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static fn( array $response ): string => (string) ( $response['body'] ?? '' ) );
		Functions\when( 'wp_remote_retrieve_header' )->alias( static fn( array $response, string $name ): string => (string) ( $response['headers'][ $name ] ?? '' ) );
		Functions\when( 'current_user_can' )->justReturn( true );

		$cipher = new ChatCipher( PodbaseAccount::CONTEXT, 'test-salt' );

		$this->options->options[ Settings::OPTION ]           = array( Settings::PODBASE_ENABLED => true );
		$this->options->options[ PodbaseAccount::KEY_OPTION ] = (string) $cipher->encrypt( 'pb_live_0123456789abcdef0123' );
	}

	protected function tearDown(): void {
		PodbaseSpecs::reset();
		parent::tearDown();
	}

	/**
	 * The catalog on an HTTP stand-in that answers with $this->answer.
	 */
	private function catalog_of(): PodbaseCatalog {
		$db      = new FakeDatabase();
		$account = new PodbaseAccount( new AuditTrail( new AuditRepository( $db ) ), new Transaction( $db, new TransactionSupport( $db ) ), new ChatCipher( PodbaseAccount::CONTEXT, 'test-salt' ) );

		return new PodbaseCatalog(
			new PodbaseApi(
				$account,
				fn (): array => array(
					'response' => array( 'code' => 200 ),
					'body'     => (string) wp_json_encode( $this->answer ),
					'headers'  => array(),
				)
			)
		);
	}

	/**
	 * Three products: a Tough case (one model without a print size), a Clear
	 * case and a poster, with the ids of the print-size sheet.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function catalog(): array {
		$variant = static fn( string $id, string $name ): array => array(
			'id'      => $id,
			'name'    => $name,
			'inStock' => true,
		);

		return array(
			array(
				'id'       => 'PB-TOUGH',
				'title'    => 'Podbase Tough Phone Case',
				'variants' => array(
					$variant( 'PBV-4EY-2LR-225P', 'iPhone 17' ),
					$variant( 'PBV-4EY-2QM-227G', 'iPhone 17 Pro' ),
					$variant( 'PBV-4EY-2FY-22AP', 'iPhone 17 Pro Max' ),
					$variant( 'PBV-ZZZ-ZZZ-ZZZZ', 'iPhone 99' ),
				),
			),
			array(
				'id'       => 'PB-CLEAR',
				'title'    => 'Clear Phone Case',
				'variants' => array(
					$variant( 'PBV-4FC-2PZ-223P', 'iPhone 17' ),
					$variant( 'PBV-4FC-2UQ-226I', 'iPhone 17 Pro Max' ),
				),
			),
			array(
				'id'       => 'PB-POSTER',
				'title'    => 'Premium Semi-Glossy Poster',
				'variants' => array( $variant( 'PBV-FO-LVQ-223G', '20x30 (cm)' ) ),
			),
		);
	}

	public function test_the_list_tells_what_can_be_imported_now(): void {
		$products = $this->catalog_of()->products();

		self::assertSame(
			array(
				array( 'PB-TOUGH', 4, 3, true ),
				array( 'PB-CLEAR', 2, 2, true ),
				array( 'PB-POSTER', 1, 1, false ),
			),
			array_map( static fn( array $one ): array => array( $one['id'], $one['models'], $one['usable'], $one['importable'] ), $products )
		);
		self::assertSame( array( 'PB-CLEAR' ), array_column( $this->catalog_of()->products( 'clear CASE' ), 'id' ) );
	}

	public function test_a_tough_case_is_one_model_side_printed_around_the_edge(): void {
		$choice = $this->catalog_of()->choice( 'PB-TOUGH' );

		// The provider's name is no part of the suggested name.
		self::assertSame( 'Tough Phone Case', $choice['name'] );
		self::assertSame( array( 'iPhone 17', 'iPhone 17 Pro', 'iPhone 17 Pro Max' ), $choice['sizes'] );
		self::assertSame( 1, $choice['left_out'] );
		self::assertSame(
			array(
				'name' => GelatoCatalog::STANDARD_COLOR,
				'hex'  => '#ffffff',
			),
			$choice['colors'][0]
		);
		self::assertSame( 'PBV-4EY-2QM-227G', $choice['variants'][ GelatoCatalog::STANDARD_COLOR ]['iPhone 17 Pro'] );
		self::assertTrue( $choice['flat'] );
		self::assertTrue( $choice['printed'] );
		self::assertTrue( $choice['wrap'] );
		self::assertSame( PodbaseSpecs::FULL, $choice['type'] );
		self::assertSame( 'IP17-GL-T', $choice['skus']['iPhone 17'] );

		// 2000 × 3400 px at the default 500 dpi: 101.6 × 172.7 mm, one format per model.
		self::assertCount( 1, $choice['sides'] );
		$side = $choice['sides'][0];
		self::assertSame( PodbaseCatalog::PLACEMENT, $side['placement'] );
		self::assertSame( array( 102, 173, 500 ), array( $side['width_mm'], $side['height_mm'], $side['dpi'] ) );
		self::assertSame( $choice['sizes'], $side['sizes'] );
		self::assertEqualsWithDelta( 101.6, $side['formats']['iPhone 17']['width_mm'], 0.001 );
		self::assertEqualsWithDelta( 172.7, $side['formats']['iPhone 17']['height_mm'], 0.001 );
	}

	public function test_the_dpi_setting_gives_the_tough_case_its_size(): void {
		$this->options->options[ Settings::OPTION ][ Settings::PODBASE_FULL_DPI ] = 300;

		$side = $this->catalog_of()->choice( 'PB-TOUGH' )['sides'][0];

		self::assertSame( array( 170, 288, 300 ), array( $side['width_mm'], $side['height_mm'], $side['dpi'] ) );
		self::assertEqualsWithDelta( 169.3, $side['formats']['iPhone 17']['width_mm'], 0.001 );
	}

	public function test_a_clear_case_is_cut_out_at_300_dpi(): void {
		$choice = $this->catalog_of()->choice( 'PB-CLEAR' );
		$side   = $choice['sides'][0];

		self::assertFalse( $choice['wrap'] );
		self::assertSame( PodbaseSpecs::CUTOUT, $choice['type'] );
		self::assertSame( 300, $side['dpi'] );
		// 892 × 1815 and 969 × 1936 px: the side is as large as the largest width and height.
		self::assertEqualsWithDelta( 75.5, $side['formats']['iPhone 17']['width_mm'], 0.001 );
		self::assertEqualsWithDelta( 153.7, $side['formats']['iPhone 17']['height_mm'], 0.001 );
		self::assertSame( array( 82, 164 ), array( $side['width_mm'], $side['height_mm'] ) );
	}

	public function test_other_products_and_unknown_ones_cannot_be_imported(): void {
		foreach ( array( 'PB-POSTER', 'PB-NONE' ) as $ref ) {
			try {
				$this->catalog_of()->choice( $ref );
				self::fail( 'Expected INVALID for ' . $ref );
			} catch ( PodbaseException $e ) {
				self::assertSame( PodbaseException::INVALID, $e->reason() );
			}
		}
	}

	public function test_the_import_keeps_the_ticked_models_skus(): void {
		$choice = $this->catalog_of()->choice( 'PB-TOUGH' );
		$data   = PodbaseCatalog::provider_data( $choice, array( 'iPhone 17', 'iPhone 17 Pro Max' ) );

		self::assertTrue( $data['model_wrap'] );
		self::assertSame( 'Tough Phone Case', $data['podbase']['sheet'] );
		self::assertSame(
			array(
				'iPhone 17'         => 'IP17-GL-T',
				'iPhone 17 Pro Max' => 'IP17PMAX-GL-T',
			),
			$data['podbase']['skus']
		);
		self::assertSame( array(), $data['podbase_gone'] );
	}

	public function test_a_model_podbase_no_longer_has_is_switched_off_and_comes_back(): void {
		$provider = array(
			'ref'      => 'PB-TOUGH',
			'variants' => array(
				'standard' => array(
					'iPhone 17'     => 'PBV-4EY-2LR-225P',
					'iPhone 17 Pro' => 'PBV-4EY-2QM-227G',
				),
			),
		);

		// Podbase drops the iPhone 17 Pro; the Pro Max it has is new to the base product.
		unset( $this->answer[0]['variants'][1] );
		$this->answer[0]['variants'] = array_values( $this->answer[0]['variants'] );
		$compared                    = $this->catalog_of()->compare( $provider );

		self::assertSame( array( 'PBV-4EY-2QM-227G' ), $compared['gone'] );
		self::assertSame( array( 'iPhone 17 Pro Max' ), $compared['new'] );

		$base = new BaseProduct(
			7,
			BaseProduct::DRAFT,
			PodbaseCatalog::SOURCE,
			'Tough Phone Case',
			'',
			1000000,
			'DKK',
			null,
			array(
				array(
					'key'  => 'standard',
					'name' => GelatoCatalog::STANDARD_COLOR,
					'hex'  => '#ffffff',
				),
			),
			array( 'iPhone 17', 'iPhone 17 Pro' ),
			array()
		);

		// Step 85.5: only a model with a scene is sold.
		$provider['model_scenes'] = PodbaseScenesTest::scenes_for( array( 'iPhone 17', 'iPhone 17 Pro' ) );

		self::assertSame( array( 'standard' => array( 'iPhone 17' ) ), DesignerVariations::pairs( $base, $provider + array( 'podbase_gone' => $compared['gone'] ) ) );
		// Nothing gone: every pair is made, as for any other provider.
		self::assertNull( DesignerVariations::pairs( $base, $provider + array( 'podbase_gone' => array() ) ) );
		// A model without a scene is not sold.
		$provider['model_scenes'] = PodbaseScenesTest::scenes_for( array( 'iPhone 17' ) );

		self::assertSame( array( 'standard' => array( 'iPhone 17' ) ), DesignerVariations::pairs( $base, $provider + array( 'podbase_gone' => array() ) ) );
		// Only Podbase's variant ids count.
		self::assertSame( array( 'PBV-4EY-2QM-227G' => true ), PodbaseCatalog::off( array( 'podbase_gone' => array( 'x', 3, 'PBV-4EY-2QM-227G' ) ) ) );
	}
}
