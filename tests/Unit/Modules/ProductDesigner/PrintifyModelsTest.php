<?php
/**
 * Photos per model of a Printify base product (phase 82, ADR-144).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PrintifyModels::class )]
#[CoversClass( PrintifyCatalog::class )]
#[CoversClass( SubmissionFiles::class )]
final class PrintifyModelsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_parse_url' )->alias( static fn( string $url, int $part = -1 ): mixed => parse_url( $url, $part ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test stand-in.
		Functions\when( 'sanitize_key' )->alias( static fn( string $key ): string => (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) );
	}

	/**
	 * A photo's URL as Printify gives it (the probe 2026-12-22).
	 *
	 * @param int    $variant Variant.
	 * @param string $camera  Camera name.
	 */
	private static function src( int $variant, string $camera ): string {
		return 'https://images-api.printify.com/mockup/0123456789abcdef01234567/' . $variant . '/' . abs( crc32( $camera ) % 99999 ) . '/case.jpg?camera_label=' . $camera;
	}

	/**
	 * A phone case like WOYC's Tough Cases: glossy and matte, three models,
	 * and a screen protector for two of them.
	 *
	 * @phpstan-param list<BaseView> $views
	 *
	 * @param BaseView[] $views Sides.
	 */
	private static function cases( array $views = array() ): BaseProduct {
		return new BaseProduct(
			7,
			BaseProduct::DRAFT,
			PrintifyCatalog::SOURCE,
			'Tough Case',
			'',
			1499500,
			'DKK',
			null,
			array(
				array(
					'key'  => 'glossy',
					'name' => 'Glossy',
					'hex'  => '#ffffff',
				),
				array(
					'key'  => 'matte',
					'name' => 'Matte',
					'hex'  => '#eeeeee',
				),
			),
			array( 'iPhone 8', 'iPhone 16', 'iPhone 18 Pro' ),
			$views,
			extra: new BaseExtra(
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
						'sizes' => array( 'iPhone 16', 'iPhone 18 Pro' ),
					),
				)
			)
		);
	}

	/**
	 * The provider data of cases(): a variant per colour and model.
	 *
	 * @return array<string, mixed>
	 */
	private static function provider(): array {
		$sep = BaseExtra::SEPARATOR;

		return array(
			'source'          => PrintifyCatalog::SOURCE,
			'printify_models' => true,
			'printify_main'   => array( 'front', 'front-and-side', 'front-bundle' ),
			'variants'        => array(
				'glossy' => array(
					'iPhone 8'                      => '61521',
					'iPhone 16'                     => '61601',
					'iPhone 16' . $sep . 'with'     => '61701',
					'iPhone 18 Pro'                 => '61801',
					'iPhone 18 Pro' . $sep . 'with' => '61901',
				),
				'matte'  => array(
					'iPhone 8' => '61522',
				),
			),
		);
	}

	public function test_every_colour_size_and_value_with_a_variant_is_a_model(): void {
		$sep     = BaseExtra::SEPARATOR;
		$entries = PrintifyModels::entries( self::cases(), self::provider(), array( 'glossy', 'matte' ), array( 'iPhone 8', 'iPhone 16', 'iPhone 18 Pro' ), null );

		self::assertSame(
			array( 'glossy' . $sep . 'iPhone 8', 'glossy' . $sep . 'iPhone 16', 'glossy' . $sep . 'iPhone 16' . $sep . 'with', 'glossy' . $sep . 'iPhone 18 Pro', 'glossy' . $sep . 'iPhone 18 Pro' . $sep . 'with', 'matte' . $sep . 'iPhone 8' ),
			array_values( PrintifyModels::keys( $entries ) ),
			'In the base product\'s order; a pair without a variant (matte iPhone 16) is left out.'
		);
		self::assertSame( array( '61521', '61601' ), array_column( PrintifyModels::entries( self::cases(), self::provider(), array( 'glossy' ), array( 'iPhone 8', 'iPhone 16' ), array( 'without' ) ), 'variant' ), 'Only the sizes and values ticked.' );
		self::assertSame( $entries, PrintifyModels::parse( json_decode( (string) wp_json_encode( $entries ), true ) ) );
		self::assertSame( array(), PrintifyModels::parse( array( array( 'variant' => 1 ) ) ) );
		self::assertTrue( PrintifyModels::enabled( self::provider() ) );
		self::assertFalse( PrintifyModels::enabled( array( 'source' => PrintifyCatalog::SOURCE ) ) );
	}

	public function test_each_model_shows_the_first_camera_of_the_order_it_has(): void {
		$entries = PrintifyModels::entries( self::cases(), self::provider(), array( 'glossy' ), array( 'iPhone 8', 'iPhone 16', 'iPhone 18 Pro' ), null );
		// As the probe: an old phone has front-and-side only, a new one front, a protector front-bundle or only its packaging.
		$product = array(
			'images' => array(
				array(
					'src'         => self::src( 61521, 'front-and-side' ),
					'variant_ids' => array( 61521 ),
					'position'    => 'front',
					'is_default'  => true,
				),
				array(
					'src'         => self::src( 61601, 'context' ),
					'variant_ids' => array( 61601 ),
					'position'    => 'other',
					'is_default'  => false,
				),
				array(
					'src'         => self::src( 61601, 'front' ),
					'variant_ids' => array( 61601 ),
					'position'    => 'front',
					'is_default'  => true,
				),
				array(
					'src'         => self::src( 61701, 'packaging-1' ),
					'variant_ids' => array( 61701 ),
					'position'    => 'other',
					'is_default'  => false,
				),
				array(
					'src'         => self::src( 61701, 'front-bundle' ),
					'variant_ids' => array( 61701 ),
					'position'    => 'front',
					'is_default'  => true,
				),
				array(
					'src'         => self::src( 61801, 'close-up' ),
					'variant_ids' => array( 61801 ),
					'position'    => 'other',
					'is_default'  => true,
				),
				array(
					'src'         => self::src( 61901, 'packaging-1' ),
					'variant_ids' => array( 61901 ),
					'position'    => 'other',
					'is_default'  => false,
				),
				array(
					'src'         => self::src( 61901, 'size-chart' ),
					'variant_ids' => array( 61901 ),
					'position'    => 'other',
					'is_default'  => false,
				),
				array(
					'src'         => 'https://example.com/mockup/0123456789abcdef01234567/61521/1/x.jpg',
					'variant_ids' => array( 61521 ),
				),
			),
		);
		$models  = PrintifyCatalog::model_photos( $product, PrintifyModels::keys( $entries ) );
		$sep     = BaseExtra::SEPARATOR;
		$picked  = PrintifyModels::pick( $models, $entries, PrintifyModels::order( self::provider() ) );

		self::assertSame( array( 'close-up', 'context', 'front', 'front-and-side', 'front-bundle', 'packaging-1' ), PrintifyModels::cameras( $models ), 'A size chart and photos elsewhere are left out.' );
		self::assertSame( self::src( 61521, 'front-and-side' ), $picked[ 'glossy' . $sep . 'iPhone 8' ] );
		self::assertSame( self::src( 61601, 'front' ), $picked[ 'glossy' . $sep . 'iPhone 16' ], 'front comes before context in the order.' );
		self::assertSame( self::src( 61701, 'front-bundle' ), $picked[ 'glossy' . $sep . 'iPhone 16' . $sep . 'with' ] );
		self::assertSame( self::src( 61801, 'close-up' ), $picked[ 'glossy' . $sep . 'iPhone 18 Pro' ], 'None of the order: Printify\'s default.' );
		self::assertArrayNotHasKey( 'glossy' . $sep . 'iPhone 18 Pro' . $sep . 'with', $picked, 'A protector with only its packaging shows the model without it, never the box.' );
	}

	public function test_each_model_gets_only_the_side_of_its_own_shape(): void {
		$area  = array(
			'x'      => 0,
			'y'      => 0,
			'width'  => 10,
			'height' => 10,
		);
		$base  = self::cases(
			array(
				new BaseView( 'front-a', 'Front iPhone 8', 1000, 1000, array( 'background' => 1 ), $area, 300, 100, 300, sizes: array( 'iPhone 8' ) ),
				new BaseView( 'front-b', 'Front iPhone 16, iPhone 18 Pro', 1000, 1000, array( 'background' => 1 ), $area, 300, 100, 300, sizes: array( 'iPhone 16', 'iPhone 18 Pro' ) ),
				new BaseView( 'inside', 'Inside', 1000, 1000, array( 'background' => 1 ), $area, 300, 100, 300 ),
			)
		);
		$sides = array( 'front-a', 'front-b', 'inside' );

		// Review 2.18.0: five shapes of print area on Tough Cases were all sent as "front" to one variant.
		self::assertSame( array( 'front-a', 'inside' ), PrintifyModels::for_size( $sides, $base, 'iPhone 8' ) );
		self::assertSame( array( 'front-b', 'inside' ), PrintifyModels::for_size( $sides, $base, 'iPhone 18 Pro' ) );
		self::assertSame( array( 'inside' ), PrintifyModels::for_size( $sides, $base, 'Pixel 9' ) );
		self::assertSame(
			array(
				'61521' => 'iPhone 8',
				'61601' => 'iPhone 16',
				'61701' => 'iPhone 16',
				'61801' => 'iPhone 18 Pro',
				'61901' => 'iPhone 18 Pro',
				'61522' => 'iPhone 8',
			),
			PrintifyModels::variant_sizes( self::provider()['variants'] ),
			'A value of the third choice is no size of its own.'
		);
	}

	public function test_a_model_has_a_slot_and_an_id_of_its_own(): void {
		$sep = BaseExtra::SEPARATOR;

		self::assertSame( array( 'glossy', 'iPhone 16' . $sep . 'with' ), PrintifyModels::split( PrintifyModels::id( 'glossy', 'iPhone 16' . $sep . 'with' ) ) );
		self::assertMatchesRegularExpression( '/^model:glossy:[0-9a-f]{12}$/D', PrintifyModels::slot( 'glossy', 'iPhone 16 Pro Max' ) );
		self::assertNotSame( PrintifyModels::slot( 'glossy', 'iPhone 16' ), PrintifyModels::slot( 'glossy', 'iPhone 16' . $sep . 'with' ) );
	}

	public function test_the_files_keep_each_models_photo(): void {
		$file  = array(
			'file'   => 'a.jpg',
			'mime'   => 'image/jpeg',
			'width'  => 10,
			'height' => 10,
			'bytes'  => 3,
		);
		$json  = (string) wp_json_encode(
			array(
				'stamp'  => 's',
				'models' => array(
					'glossy' => array(
						'iPhone 16' => $file,
						'bad'       => 'x',
					),
				),
			)
		);
		$files = SubmissionFiles::decode( $json );

		self::assertSame( array( 'glossy' => array( 'iPhone 16' => $file ) ), $files['models'] );
		self::assertSame( array( 'a.jpg' ), SubmissionFiles::names( $json ) );
	}
}
