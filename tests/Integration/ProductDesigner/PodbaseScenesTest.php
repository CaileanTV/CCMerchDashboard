<?php
/**
 * The scene pack's ZIPs read into a Podbase base product (step 85.5, ADR-149).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( PodbaseScenes::class )]
final class PodbaseScenesTest extends IntegrationTestCase {

	private BaseProductRepository $bases;

	private DesignerAssetRepository $assets;

	private PodbaseScenes $scenes;

	private BaseProductService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );

		$this->bases  = new BaseProductRepository( $this->wpdb );
		$this->assets = new DesignerAssetRepository( $this->wpdb );
		// The ZIP's atlases are our own files, moved into place.
		$files         = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test files.
		$service       = new BaseProductService( $this->bases, $this->assets, $files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
		$this->scenes  = new PodbaseScenes( $this->bases, $service, $this->assets, $files );
		$this->service = $service;
	}

	protected function tearDown(): void {
		DesignerFiles::remove_all();
		parent::tearDown();
	}

	public function test_a_zip_gives_each_model_its_scenes_and_the_rest_is_not_sold(): void {
		$id = $this->base();

		self::assertSame( array( 'PBV-IP16-TG', 'PBV-IP15-TG', 'PBV-IP14-TG' ), array_keys( PodbaseCatalog::off( $this->bases->provider( $id ) ) ), 'Without scenes nothing is sold.' );

		$path = self::zip(
			array(
				self::item( 'aaaaaaaaaaaaaaaa.png', 'FS', 0, array( 'PBV-IP16-TG' ) ),
				self::item( 'aaaaaaaaaaaaaaaa.png', 'EX', 1, array( 'PBV-IP16-TG' ) ),
				// A Tough scene a MagSafe model borrows: kept beside no own scene.
				self::item( 'bbbbbbbbbbbbbbbb.png', 'FS', 0, array(), array( 'PBV-IP15-TG', 'PBV-IP16-TG' ) ),
				// For a model of another product.
				self::item( 'cccccccccccccccc.png', 'FS', 0, array( 'PBV-PIX9-TG' ) ),
			)
		);
		$read = $this->scenes->import( $id, $path );

		wp_delete_file( $path );

		self::assertSame(
			array(
				'scenes' => 3,
				'models' => 2,
				'other'  => 1,
			),
			$read
		);

		$provider = $this->bases->provider( $id ) ?? self::fail( 'No provider data.' );
		$scenes   = $provider['model_scenes'];

		self::assertSame( array( 'iPhone 16', 'iPhone 15' ), array_keys( $scenes ) );
		self::assertSame( array( 'FS', 'EX' ), array_column( $scenes['iPhone 16'], 'name' ) );
		self::assertSame( array( false, false ), array_column( $scenes['iPhone 16'], 'fallback' ) );
		self::assertSame( array( true ), array_column( $scenes['iPhone 15'], 'fallback' ) );
		// One atlas shared by two scenes is stored once; the borrowed one only for the model that kept it.
		self::assertCount( 2, PodbaseScenes::assets( $scenes ) );
		self::assertSame( $scenes['iPhone 16'][0]['asset'], $scenes['iPhone 16'][1]['asset'] );
		self::assertSame( array( 'PBV-IP14-TG' => true ), PodbaseCatalog::off( $provider ) );
		self::assertSame( array( 'iPhone 14' ), PodbaseScenes::missing( $this->bases->find( $id ) ?? self::fail( 'Gone.' ), $provider ) );

		$atlases = PodbaseScenes::assets( $scenes );

		$this->scenes->remove( $id );

		self::assertSame( array(), ( $this->bases->provider( $id ) ?? array() )['model_scenes'] ?? null );

		foreach ( $atlases as $asset ) {
			self::assertNull( $this->assets->find( $asset ), 'An atlas no scene uses is deleted.' );
		}
	}

	public function test_a_zip_that_is_no_scene_pack_is_refused_and_leaves_nothing(): void {
		$id   = $this->base();
		$zip  = new \ZipArchive();
		$path = (string) wp_tempnam( 'merchboard-test-scenes' );

		$zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
		$zip->addFromString( 'manifest.json', '{"format":2,"scenes":[]}' );
		$zip->close();

		try {
			$this->scenes->import( $id, $path );
			self::fail( 'Not a scene pack.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::FILE_TYPE, $e->reason() );
		} finally {
			wp_delete_file( $path );
		}

		// An atlas that does not hold its scene's parts.
		$small = self::zip( array( self::item( 'dddddddddddddddd.png', 'FS', 0, array( 'PBV-IP16-TG' ) ) ), 600 );

		try {
			$this->scenes->import( $id, $small );
			self::fail( 'The atlas is too small.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::FILE_TYPE, $e->reason() );
		}

		self::assertSame( array(), ( $this->bases->provider( $id ) ?? array() )['model_scenes'] ?? null );
		self::assertSame( 0, $this->count_rows( Tables::DESIGNER_ASSETS ), 'A refused ZIP leaves no atlas.' );
		wp_delete_file( $small );
	}

	public function test_a_clear_model_is_sold_once_its_shape_is_approved_and_the_shop_follows(): void {
		$id   = $this->base( PodbaseSpecs::CUTOUT );
		$path = self::zip( array( self::item( 'eeeeeeeeeeeeeeee.png', 'FS', 0, array( 'PBV-IP16-TG', 'PBV-IP15-TG', 'PBV-IP14-TG' ) ) ) );

		$this->scenes->import( $id, $path );
		wp_delete_file( $path );

		self::assertSame( array( 'PBV-IP16-TG', 'PBV-IP15-TG', 'PBV-IP14-TG' ), array_keys( PodbaseCatalog::off( $this->bases->provider( $id ) ) ), 'A cut-out without an approved shape is not sold.' );

		$synced = did_action( BaseProductService::VARIANTS_CHANGED );

		// The administrator's own shape is approved at once.
		$this->service->set_model_shape( $id, 'iPhone 16', array( 'outline' => array( array( 0.1, 0.1 ), array( 0.9, 0.1 ), array( 0.9, 0.9 ), array( 0.1, 0.9 ) ) ) );

		self::assertSame( $synced + 1, did_action( BaseProductService::VARIANTS_CHANGED ), 'The shop\'s variations follow the shape.' );
		self::assertSame( array( 'PBV-IP15-TG', 'PBV-IP14-TG' ), array_keys( PodbaseCatalog::off( $this->bases->provider( $id ) ) ) );

		$this->service->set_model_shape( $id, 'iPhone 16', null );

		self::assertSame( $synced + 2, did_action( BaseProductService::VARIANTS_CHANGED ) );
		self::assertArrayHasKey( 'PBV-IP16-TG', PodbaseCatalog::off( $this->bases->provider( $id ) ) );
	}

	/**
	 * A Podbase base product of three phone models.
	 *
	 * @param string $type Podbase's print file type (full area or cut-out).
	 */
	private function base( string $type = PodbaseSpecs::FULL ): int {
		$id = $this->bases->insert(
			new BaseProduct(
				null,
				BaseProduct::DRAFT,
				PodbaseCatalog::SOURCE,
				'Tough case',
				'',
				1499500,
				'DKK',
				null,
				array(
					array(
						'key'  => 'standard',
						'name' => 'Standard',
						'hex'  => '#ffffff',
					),
				),
				array( 'iPhone 16', 'iPhone 15', 'iPhone 14' ),
				array()
			)
		);

		$this->bases->set_provider(
			$id,
			PodbaseCatalog::SOURCE,
			'PB-TOUGH',
			(string) wp_json_encode(
				array(
					// A current template (since review 30.15) has placements; without them nothing else is read.
					'placements' => array(),
					'podbase'    => array( 'type' => $type ),
					'variants'   => array(
						'standard' => array(
							'iPhone 16' => 'PBV-IP16-TG',
							'iPhone 15' => 'PBV-IP15-TG',
							'iPhone 14' => 'PBV-IP14-TG',
						),
					),
				)
			)
		);

		return $id;
	}

	/**
	 * A scene of the manifest: the phone (the atlas's top half), the design,
	 * the light on top (its bottom half).
	 *
	 * @param string        $atlas    Atlas name.
	 * @param string        $name     Scene name.
	 * @param int           $rank     0 for the front.
	 * @param array<string> $variants The models it was made for.
	 * @param array<string> $fallback The models that borrow it.
	 * @return array<string, mixed>
	 */
	private static function item( string $atlas, string $name, int $rank, array $variants, array $fallback = array() ): array {
		$image = static fn( int $y ): array => array(
			'type'    => 'image',
			'rect'    => array(
				'x'      => 0,
				'y'      => $y,
				'width'  => 1200,
				'height' => 1200,
			),
			'left'    => 0,
			'top'     => 0,
			'blend'   => 'normal',
			'opacity' => 1,
		);

		return array(
			'atlas'    => $atlas,
			'scene'    => array(
				'width'  => 1200,
				'height' => 1200,
				'steps'  => array(
					$image( 0 ),
					array(
						'type'   => 'design',
						'end'    => 'end',
						'width'  => 2005,
						'height' => 3404,
						'quad'   => array( 300, 100, 900, 100, 900, 1100, 300, 1100 ),
						'mesh'   => array_fill( 0, 32, 0.5 ),
						'mask'   => null,
					),
					$image( 1200 ),
				),
			),
			'name'     => $name,
			'rank'     => $rank,
			'variants' => $variants,
			'fallback' => $fallback,
		);
	}

	/**
	 * A ZIP of the scene pack with its atlases.
	 *
	 * @param list<array<string, mixed>> $items  Manifest scenes.
	 * @param int                        $height The atlases' height.
	 * @return string Its path.
	 */
	private static function zip( array $items, int $height = 2400 ): string {
		$image = imagecreatetruecolor( 1200, max( 1, $height ) );

		self::assertNotFalse( $image );
		ob_start();
		imagepng( $image );
		$png = (string) ob_get_clean();

		$zip  = new \ZipArchive();
		$path = (string) wp_tempnam( 'merchboard-test-scenes' );

		$zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
		$zip->addFromString(
			'manifest.json',
			(string) wp_json_encode(
				array(
					'format'  => 1,
					'date'    => '2026-12-22',
					'product' => 'tough',
					'part'    => 1,
					'parts'   => 1,
					'scenes'  => $items,
				)
			)
		);

		foreach ( array_unique( array_column( $items, 'atlas' ) ) as $atlas ) {
			$zip->addFromString( (string) $atlas, $png );
		}

		$zip->close();

		return $path;
	}
}
