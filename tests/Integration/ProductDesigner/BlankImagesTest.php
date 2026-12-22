<?php
/**
 * The pictures of the blank products for the creators' catalog (phase 65).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\ProductDesigner;

use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Tests\Integration\Alerts\AlertImagesTest;
use MerchBoard\Tests\Integration\IntegrationTestCase;

/**
 * The administrator's browser sends a JPEG per side and colour (and the
 * card's); one of an older template, a slot the base product does not have
 * or a file too large is refused, a new picture replaces the old one, and
 * pictures without a place go with the next one.
 */
final class BlankImagesTest extends IntegrationTestCase {

	private BaseProductService $service;

	private BaseProductRepository $bases;

	private DesignerAssetRepository $assets;

	private DesignerFiles $files;

	private BlankImages $images;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		DesignerFiles::remove_all();
		wp_set_current_user( 1 );

		$this->bases  = new BaseProductRepository( $this->wpdb );
		$this->assets = new DesignerAssetRepository( $this->wpdb );
		// Uploads in tests are not HTTP uploads: is_uploaded_file() is false.
		$this->files   = new DesignerFiles( static fn( string $from, string $to ): bool => rename( $from, $to ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test upload move.
		$this->service = new BaseProductService( $this->bases, $this->assets, $this->files, $this->service( AuditTrail::class ), $this->service( Transaction::class ), 2, 'DKK' );
		$this->images  = new BlankImages( $this->bases, $this->assets, $this->files, $this->service( Transaction::class ) );
	}

	protected function tearDown(): void {
		DesignerFiles::remove_all();
		parent::tearDown();
	}

	public function test_every_side_in_every_colour_and_the_card_are_made_and_replaced(): void {
		$id   = $this->base();
		$base = $this->bases->find( $id );

		self::assertNotNull( $base );
		// The back belongs to black only (ADR-115); the card shows the default colour, sand.
		self::assertSame( array( 'front:black', 'back:black', 'front:sand', '_card:front:sand' ), array_keys( BlankImages::slots( $base, null ) ) );

		$job = $this->images->job( $id );
		self::assertSame( $base->version, $job['version'] );
		self::assertSame( array( true, true, true, true ), array_column( $job['slots'], 'stale' ) );
		self::assertSame( array( 1000, 1000, 1000, 480 ), array_column( $job['slots'], 'size' ) );
		self::assertSame( '#d8c8a8', $job['slots'][2]['color'] );
		self::assertCount( count( $base->layer_assets() ), $job['urls'] );

		foreach ( $job['slots'] as $slot ) {
			$this->images->store( $id, $slot['key'], $base->version, self::upload( $slot['size'] ) );
		}

		$base = $this->bases->find( $id );
		self::assertNotNull( $base );
		$shown = BlankImages::shown( $base );

		self::assertNotNull( $shown['card'] );
		self::assertSame( array( 'front:black', 'back:black', 'front:sand' ), array_keys( $shown['sides'] ) );
		self::assertSame( array( false, false, false, false ), array_column( $this->images->job( $id )['slots'], 'stale' ) );

		// A new picture replaces the old one, whose file goes.
		$old  = $shown['sides']['front:black'];
		$file = $this->assets->find( $old )['file'] ?? '';
		$this->images->store( $id, 'front:black', $base->version, self::upload( 800 ) );

		self::assertNull( $this->assets->find( $old ) );
		self::assertNull( $this->files->path( $file ) );
		self::assertCount( 4, $this->bases->find( $id )->blank_images ?? array() );
	}

	public function test_a_new_template_makes_pictures_older_and_keeps_showing_them_until_replaced(): void {
		$id   = $this->base();
		$base = $this->bases->find( $id );
		self::assertNotNull( $base );

		$this->images->store( $id, 'front:sand', $base->version, self::upload( 1000 ) );

		// Sand gets a photo of its own: the template changes.
		$this->service->add_color_photos( $id, 'front', array( 'Sand' => AlertImagesTest::upload( AlertImagesTest::png( 1000, 1000 ), 'sand.png' ) ) );
		$changed = $this->bases->find( $id );
		self::assertNotNull( $changed );
		self::assertGreaterThan( $base->version, $changed->version );

		$sand = array_values( array_filter( $this->images->job( $id )['slots'], static fn( array $slot ): bool => 'front:sand' === $slot['key'] ) )[0] ?? null;
		self::assertTrue( $sand['stale'] ?? false, 'Drawn from the older template.' );
		self::assertArrayHasKey( 'front:sand', BlankImages::shown( $changed )['sides'], 'Shown until a new one replaces it.' );

		// A picture of the older template is refused: the browser fetches the job again.
		try {
			$this->images->store( $id, 'front:black', $base->version, self::upload( 1000 ) );
			self::fail( 'Older template.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::DESIGN_STALE, $e->reason() );
		}
	}

	public function test_a_new_colour_hex_makes_its_pictures_older_without_a_new_version(): void {
		$id   = $this->base();
		$base = $this->bases->find( $id );
		self::assertNotNull( $base );

		foreach ( $this->images->job( $id )['slots'] as $slot ) {
			$this->images->store( $id, $slot['key'], $base->version, self::upload( $slot['size'] ) );
		}

		self::assertSame( array(), BlankImages::stale( $this->bases->find( $id ) ?? $base, null ) );

		// Sand gets another hex: same key, same version.
		$this->service->save( $id, array_merge( self::fields(), array( 'colors' => "Black #111111\nSand #c0b090", 'default_color' => 'sand' ) ), array( self::existing( 'front' ), array_merge( self::existing( 'back' ), array( 'colors' => array( 'black' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- A short change.
		$changed = $this->bases->find( $id );
		self::assertNotNull( $changed );
		self::assertSame( $base->version, $changed->version );
		self::assertSame( array( 'front:sand', '_card:front:sand' ), BlankImages::stale( $changed, null ) );
	}

	public function test_refused_pictures_keep_no_file_and_pictures_without_a_place_go(): void {
		$id   = $this->base();
		$base = $this->bases->find( $id );
		self::assertNotNull( $base );

		$this->images->store( $id, 'back:black', $base->version, self::upload( 1000 ) );
		$count = count( (array) glob( DesignerFiles::directory() . '/*' ) );
		$cases = array(
			DesignerException::BASE_VIEW       => array( 'back:sand', self::upload( 1000 ) ),
			DesignerException::BASE_LAYER_SIZE => array( '_card:front:sand', self::upload( 481 ) ),
			DesignerException::FILE_TYPE       => array( 'front:sand', AlertImagesTest::upload( AlertImagesTest::png( 100, 100 ), 'blank.png' ) ),
		);

		foreach ( $cases as $reason => [ $key, $upload ] ) {
			try {
				$this->images->store( $id, $key, $base->version, $upload );
				self::fail( 'Refused: ' . $reason );
			} catch ( DesignerException $e ) {
				self::assertSame( $reason, $e->reason() );
			}
		}

		self::assertSame( $count, count( (array) glob( DesignerFiles::directory() . '/*' ) ), 'A refused picture keeps no file.' );

		// Black is removed: its pictures go with the next picture.
		$old = $this->bases->find( $id )->blank_images['back:black']['asset'] ?? 0;
		$this->service->save( $id, array_merge( self::fields(), array( 'colors' => 'Sand #d8c8a8' ) ), array( self::existing( 'front' ), self::existing( 'back' ) ) );
		$version = $this->bases->find( $id )->version ?? 0;
		$this->images->store( $id, 'front:sand', $version, self::upload( 1000 ) );

		self::assertSame( array( 'front:sand' ), array_keys( $this->bases->find( $id )->blank_images ?? array() ) );
		self::assertNull( $this->assets->find( $old ) );

		// Only the administrator.
		wp_set_current_user( 0 );

		try {
			$this->images->job( $id );
			self::fail( 'Only users with merchboard_manage_designer.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::NOT_AUTHORIZED, $e->reason() );
		}
	}

	public function test_colours_that_look_alike_share_one_picture(): void {
		$id = $this->base();
		// Phase 78: a frame's glazes look alike, so "Black / Glass" is drawn once with "Black".
		$this->service->save( $id, array_merge( self::fields(), array( 'colors' => "Black #111111\nSand #D8C8A8\nBlack / Glass #111111", 'default_color' => 'sand' ) ), array( self::existing( 'front' ), array_merge( self::existing( 'back' ), array( 'colors' => array( 'black' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- A short change.
		$base = $this->bases->find( $id );
		self::assertNotNull( $base );

		$job = $this->images->job( $id );
		self::assertSame( array( 'front:black', 'back:black', 'front:sand', '_card:front:sand' ), array_column( $job['slots'], 'key' ), 'No picture of its own for the glass.' );

		$this->images->store( $id, 'front:black', $base->version, self::upload( 1000 ) );
		$images = $this->bases->find( $id )->blank_images ?? array();
		self::assertSame( $images['front:black']['asset'] ?? null, $images['front:black-glass']['asset'] ?? 0 );
		self::assertNotContains( 'front:black-glass', BlankImages::stale( $this->bases->find( $id ) ?? $base, null ) );

		// A new picture replaces both; the old one goes once.
		$old = $images['front:black']['asset'] ?? 0;
		$this->images->store( $id, 'front:black', $base->version, self::upload( 900 ) );
		$images = $this->bases->find( $id )->blank_images ?? array();
		self::assertNull( $this->assets->find( $old ) );
		self::assertSame( $images['front:black']['asset'] ?? null, $images['front:black-glass']['asset'] ?? 0 );
		self::assertCount( 1, array_unique( BlankImages::assets( $this->bases->find( $id ) ?? $base ) ) );
	}

	public function test_a_deleted_base_product_takes_its_pictures_along(): void {
		$id   = $this->base();
		$base = $this->bases->find( $id );
		self::assertNotNull( $base );

		$this->images->store( $id, 'front:sand', $base->version, self::upload( 1000 ) );
		$asset = $this->bases->find( $id )->blank_images['front:sand']['asset'] ?? 0;

		$this->service->delete( $id );

		self::assertNull( $this->assets->find( $asset ) );
	}

	/**
	 * A base product with two colours (sand as default), a front for both and a back for black.
	 */
	private function base(): int {
		$id = $this->service->save( null, array_merge( self::fields(), array( 'default_color' => 'sand' ) ), array( self::side( 'Front', array( 'color' => 1000 ) ), self::side( 'Back', array( 'color' => 1000 ) ) ) );
		$this->service->save( $id, array_merge( self::fields(), array( 'default_color' => 'sand' ) ), array( self::existing( 'front' ), array_merge( self::existing( 'back' ), array( 'colors' => array( 'black' ) ) ) ) );

		return $id;
	}

	/**
	 * A JPEG upload with its longest side.
	 *
	 * @param int $size The longest side.
	 * @return array<string, mixed>
	 */
	private static function upload( int $size ): array {
		$image = imagecreatetruecolor( max( 1, $size ), max( 1, intdiv( $size, 2 ) ) );

		self::assertNotFalse( $image );
		ob_start();
		imagejpeg( $image );

		return AlertImagesTest::upload( (string) ob_get_clean(), 'blank.jpg' );
	}

	/**
	 * General fields.
	 *
	 * @return array<string, string>
	 */
	private static function fields(): array {
		return array(
			'name'        => 'Organic tee',
			'description' => '',
			'base_price'  => '149,95',
			'category_id' => '0',
			'colors'      => "Black #111111\nSand #D8C8A8",
			'sizes'       => 'S, M, L',
		);
	}

	/**
	 * A new side with square PNG layers.
	 *
	 * @param string             $name   Name.
	 * @param array<string, int> $layers Size in px by layer.
	 * @return array<string, mixed>
	 */
	private static function side( string $name, array $layers ): array {
		return array(
			'key'       => '',
			'name'      => $name,
			'x'         => '250',
			'y'         => '200',
			'width'     => '500',
			'height'    => '600',
			'width_mm'  => '300',
			'height_mm' => '400',
			'dpi'       => '300',
			'remove'    => false,
			'clear'     => array(),
			'uploads'   => array_map( static fn( int $size ): array => AlertImagesTest::upload( AlertImagesTest::png( $size, $size ), 'layer.png' ), $layers ),
		);
	}

	/**
	 * A stored side as the form sends it.
	 *
	 * @param string $key Side key.
	 * @return array<string, mixed>
	 */
	private static function existing( string $key ): array {
		return array_merge( self::side( ucfirst( $key ), array() ), array( 'key' => $key ) );
	}
}
