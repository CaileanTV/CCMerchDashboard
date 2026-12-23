<?php
/**
 * An embroidered design on another base product, and its digitization fee (phase 74, ADR-133).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Designs\DesignTransfer;
use MerchBoard\Modules\ProductDesigner\Fees\EmbroiderySignature;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( DesignTransfer::class )]
#[CoversClass( EmbroiderySignature::class )]
final class DesignTransferTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
	}

	public function test_only_embroidery_of_the_same_provider_moves(): void {
		$beanie = self::beanie();

		self::assertTrue( DesignTransfer::allowed( $beanie, self::cap() ) );
		self::assertFalse( DesignTransfer::allowed( $beanie, $beanie ), 'Not onto itself.' );
		self::assertFalse( DesignTransfer::allowed( $beanie, self::cap( 'printful' ) ), 'Another provider digitizes again.' );
		self::assertFalse( DesignTransfer::allowed( self::beanie( 'own' ), self::cap( 'own' ) ), 'The company\'s own products have no provider digitization.' );
		self::assertFalse( DesignTransfer::allowed( $beanie, self::tee() ), 'A printed product has no embroidery.' );
		self::assertTrue( DesignTransfer::importable( $beanie, $beanie ), 'The design of another beanie into a beanie.' );
		self::assertTrue( DesignTransfer::importable( $beanie, self::cap() ) );
		self::assertFalse( DesignTransfer::importable( self::tee(), self::tee() ), 'Only embroidery.' );
	}

	public function test_linked_covers_of_any_provider_take_each_others_design(): void {
		$printify = self::cover( 4, 'printify', 70, 140 );
		$printful = self::cover( 5, 'printful', 80, 150 );

		self::assertTrue( DesignTransfer::allowed( $printify, $printful, 'tough', 'Tough' ), 'The same group, also between providers.' );
		self::assertTrue( DesignTransfer::covers( $printify, $printful, 'tough', ' TOUGH ' ) );
		self::assertFalse( DesignTransfer::allowed( $printify, $printful, 'tough', 'snap' ), 'Another group.' );
		self::assertFalse( DesignTransfer::allowed( $printify, $printful ), 'Covers without a group are never linked.' );
		self::assertFalse( DesignTransfer::allowed( $printify, $printify, 'tough', 'tough' ), 'Not onto itself.' );
		self::assertFalse( DesignTransfer::allowed( $printify, self::tee(), 'tough', 'tough' ), 'Only covers (model sides).' );
		self::assertTrue( DesignTransfer::importable( $printify, $printify ), 'Another design on the same cover, without a group.' );
		self::assertTrue( DesignTransfer::importable( $printify, $printful, 'tough', 'tough' ) );
		self::assertSame( 'tough case', DesignTransfer::group( "  Tough \t  Case " ) );
		self::assertSame( DesignTransfer::MAX_GROUP, mb_strlen( DesignTransfer::group( str_repeat( 'æ', 60 ) ) ) );
	}

	public function test_a_cover_design_fills_the_other_cover_with_its_background_and_frames(): void {
		$frame  = array(
			'zoom' => 1.2,
			'x'    => 0.5,
			'y'    => 0.4,
		);
		$design = array(
			'version'    => 1,
			'sides'      => array( 'front' => array( self::text( 'LOGO', 413.5, 827 ) ) ),
			'background' => array( 'front' => '#112233' ),
			'models'     => array( 'front' => array( 'iPhone 15' => $frame ) ),
		);

		$moved = DesignTransfer::move( $design, self::cover( 4, 'printify', 70, 140 ), self::cover( 5, 'printful', 80, 150 ), array(), true );
		$logo  = $moved['design']['sides']['front'][0] ?? array();

		self::assertSame( array( 'front' => 'front' ), $moved['moved'] );
		self::assertSame( array(), $moved['smaller'], 'Filling is no "smaller" embroidery.' );
		// 827 × 1654 px to 945 × 1772 px: the width decides, 945 / 827.
		self::assertEqualsWithDelta( 945 / 827, $logo['scaleX'] ?? 0, 0.0001, 'Scaled as little as covers the cover.' );
		self::assertEqualsWithDelta( 472.5, $logo['x'] ?? 0, 0.01, 'The middle stays the middle.' );
		self::assertEqualsWithDelta( 886, $logo['y'] ?? 0, 0.01 );
		self::assertSame( '#112233', $moved['design']['background']['front'] ?? null );
		self::assertSame( $frame, $moved['design']['models']['front']['iPhone 15'] ?? null, 'The models\' frames come along; the check drops those the cover lacks.' );

		self::assertSame( array(), DesignTransfer::move( $design, self::cover( 4, 'printify', 70, 140 ), self::cover( 5, 'printful', 80, 150 ) )['moved'], 'Not unless the covers are linked.' );

		$same = DesignTransfer::move( $design, self::cover( 4, 'printify', 70, 140 ), self::cover( 4, 'printify', 70, 140 ), array(), true );

		self::assertSame( $design['sides'], $same['design']['sides'], 'The same cover: nothing changes.' );

		$only = DesignTransfer::move(
			array(
				'sides'      => array( 'front' => array() ),
				'background' => array( 'front' => '#ffffff' ),
			),
			self::cover( 4, 'printify', 70, 140 ),
			self::cover( 5, 'printful', 80, 150 ),
			array(),
			true
		);

		self::assertSame( '#ffffff', $only['design']['background']['front'] ?? null, 'A cover with only a background colour moves too.' );
	}

	public function test_a_cover_design_into_a_draft_replaces_its_background_and_frames(): void {
		$cover   = self::cover( 4, 'printify', 70, 140 );
		$current = array(
			'version'    => 1,
			'sides'      => array( 'front' => array( self::text( 'OLD', 1, 1 ) ) ),
			'background' => array( 'front' => '#000000' ),
			'models'     => array(
				'front' => array(
					'iPhone 15' => array(
						'zoom' => 2.0,
						'x'    => 0.5,
						'y'    => 0.5,
					),
				),
			),
		);
		$moved   = DesignTransfer::move( array( 'sides' => array( 'front' => array( self::text( 'NEW', 400, 800 ) ) ) ), $cover, $cover, array(), true )['design'];
		$merged  = DesignTransfer::merge( $current, $moved );

		self::assertSame( 'NEW', $merged['sides']['front'][0]['text'] ?? null );
		self::assertArrayNotHasKey( 'background', $merged, 'The other design had no background colour.' );
		self::assertArrayNotHasKey( 'models', $merged, 'Nor frames of its own.' );
		self::assertTrue( DesignTransfer::has_cover( $current, $cover ) );
		self::assertTrue(
			DesignTransfer::has_cover(
				array(
					'sides'      => array(),
					'background' => array( 'front' => '#ffffff' ),
				),
				$cover
			)
		);
		self::assertFalse( DesignTransfer::has_cover( array( 'sides' => array( 'front' => array( array_merge( self::text( 'A', 1, 1 ), array( 'hidden' => true ) ) ) ) ), $cover ) );
		self::assertFalse( DesignTransfer::has_cover( $current, self::tee() ), 'A tee is no cover.' );
	}

	public function test_a_beanie_front_lands_on_the_cap_front_in_the_same_millimetres_and_is_the_same_embroidery(): void {
		$design = array(
			'version' => 1,
			'sides'   => array( 'front' => array( self::text( 'CAILEAN', 590.5, 354.5 ) ) ),
			'threads' => array( 'front' => array( '#ffffff' => 'white' ) ),
			'stitch'  => 'black',
		);

		$moved = DesignTransfer::move( $design, self::beanie(), self::cap(), array( 'black', 'white' ) );
		$front = $moved['design']['sides']['front'][0] ?? array();

		self::assertSame( array( 'front' => 'front' ), $moved['moved'] );
		self::assertSame( array(), $moved['dropped'] );
		self::assertSame( array(), $moved['smaller'] );
		self::assertEqualsWithDelta( 2 / 3, $front['scaleX'] ?? 0, 0.0001, '300 dpi to 200 dpi: the same millimetres.' );
		self::assertEqualsWithDelta( 472.5, $front['x'] ?? 0, 0.5, 'Centred in the cap\'s print area (945 px).' );
		self::assertSame( array( 'front' => array( '#ffffff' => 'white' ) ), $moved['design']['threads'] ?? null, 'The same thread pack: the threads come along.' );
		self::assertSame( 'black', $moved['design']['stitch'] ?? null );

		$before = EmbroiderySignature::of( $design['sides']['front'], array( '#ffffff' => 'white' ), 300, 'black' );
		$after  = EmbroiderySignature::of( $moved['design']['sides']['front'], array( '#ffffff' => 'white' ), 200, 'black' );

		self::assertNotNull( $before );
		self::assertNotNull( $after );
		self::assertEqualsWithDelta( $before['width'], $after['width'], 0.1 );
		self::assertTrue( EmbroiderySignature::same( $before, $after ), 'One digitization, one fee.' );
		self::assertTrue( EmbroiderySignature::same( $before, json_decode( (string) wp_json_encode( $after ), true ) ), 'Also as stored in the database.' );
	}

	public function test_a_little_larger_or_smaller_is_the_same_embroidery_more_is_not(): void {
		$base = EmbroiderySignature::of( array( self::text( 'CAILEAN', 500, 300 ) ), array(), 300 );

		foreach ( array( array( 0.95, true ), array( 1.08, true ), array( 0.85, false ), array( 1.2, false ) ) as [ $scale, $same ] ) {
			$other = EmbroiderySignature::of( array( self::text( 'CAILEAN', 500, 300, $scale ) ), array(), 300 );

			self::assertNotNull( $base );
			self::assertNotNull( $other );
			self::assertSame( $same, EmbroiderySignature::same( $base, $other ), "Scaled {$scale}." );
		}
	}

	public function test_other_text_threads_stitch_or_layout_is_another_embroidery(): void {
		$base = EmbroiderySignature::of( array( self::text( 'CAILEAN', 500, 300 ), self::text( 'TV', 500, 420 ) ), array( '#ffffff' => 'white' ), 300, 'black' );

		self::assertNotNull( $base );

		foreach (
			array(
				'text'    => array( array( self::text( 'CAILEAN!', 500, 300 ), self::text( 'TV', 500, 420 ) ), array( '#ffffff' => 'white' ), 'black' ),
				'threads' => array( array( self::text( 'CAILEAN', 500, 300 ), self::text( 'TV', 500, 420 ) ), array( '#ffffff' => 'red' ), 'black' ),
				'stitch'  => array( array( self::text( 'CAILEAN', 500, 300 ), self::text( 'TV', 500, 420 ) ), array( '#ffffff' => 'white' ), 'white' ),
				'layout'  => array( array( self::text( 'CAILEAN', 500, 300 ), self::text( 'TV', 700, 420 ) ), array( '#ffffff' => 'white' ), 'black' ),
				'one'     => array( array( self::text( 'CAILEAN', 500, 300 ) ), array( '#ffffff' => 'white' ), 'black' ),
			) as $what => [ $objects, $threads, $stitch ]
		) {
			$other = EmbroiderySignature::of( $objects, $threads, 300, $stitch );

			self::assertNotNull( $other );
			self::assertFalse( EmbroiderySignature::same( $base, $other ), $what );
		}

		$moved = EmbroiderySignature::of( array( self::text( 'CAILEAN', 100, 100 ), self::text( 'TV', 100, 220 ) ), array( '#ffffff' => 'white' ), 300, 'black' );

		self::assertNotNull( $moved );
		self::assertTrue( EmbroiderySignature::same( $base, $moved ), 'Its place in the print area does not count.' );
		self::assertNull( EmbroiderySignature::of( array( array_merge( self::text( 'X', 1, 1 ), array( 'hidden' => true ) ) ), array(), 300 ), 'Nothing shown, nothing embroidered.' );
	}

	public function test_a_side_without_room_is_dropped_and_a_too_large_design_is_made_smaller(): void {
		$design = array(
			'version' => 1,
			'sides'   => array(
				'front' => array( self::text( 'FRONT', 590, 354 ) ),
				'left'  => array( self::text( 'LEFT', 100, 100, 0.5 ) ),
				'right' => array( self::text( 'RIGHT', 100, 100 ) ),
			),
		);

		$moved = DesignTransfer::move( $design, self::beanie(), self::cap() );

		self::assertSame(
			array(
				'front' => 'front',
				'left'  => 'back',
			),
			$moved['moved'],
			'The same side first, then the free ones in order.'
		);
		self::assertSame( array( 'Right' ), $moved['dropped'] );
		self::assertSame( array(), $moved['smaller'], 'The text fits the cap\'s back (60 mm).' );

		$wide  = array(
			'version' => 1,
			'sides'   => array( 'front' => array( self::text( 'A VERY LONG LINE', 590, 354, 1.4 ) ) ),
		);
		$small = DesignTransfer::move( $wide, self::beanie(), self::cap( 'gelato', 60 ) );

		self::assertSame( array( 'Front' ), $small['smaller'], '95 mm of text on a 60 mm front.' );
		self::assertLessThanOrEqual( 473, ( $small['design']['sides']['front'][0]['width'] ?? 0 ) * ( $small['design']['sides']['front'][0]['scaleX'] ?? 0 ) + 0.5 );
	}

	public function test_get_the_design_from_another_product_replaces_only_the_sides_it_lands_on(): void {
		$current = array(
			'version' => 1,
			'sides'   => array(
				'front' => array( self::text( 'OLD', 1, 1 ) ),
				'back'  => array( self::text( 'KEPT', 1, 1 ) ),
			),
			'threads' => array( 'back' => array( '#ffffff' => 'red' ) ),
			'stitch'  => 'white',
		);
		$moved   = array(
			'version' => 1,
			'sides'   => array( 'front' => array( self::text( 'NEW', 2, 2 ) ) ),
			'threads' => array( 'front' => array( '#ffffff' => 'white' ) ),
			'stitch'  => 'black',
			'designs' => array(
				array(
					'id'     => 'd1',
					'colors' => array( 'black' ),
					'sides'  => array(),
				),
			),
		);

		$merged = DesignTransfer::merge( $current, $moved );

		self::assertSame( 'NEW', $merged['sides']['front'][0]['text'] ?? null );
		self::assertSame( 'KEPT', $merged['sides']['back'][0]['text'] ?? null );
		self::assertSame(
			array(
				'back'  => array( '#ffffff' => 'red' ),
				'front' => array( '#ffffff' => 'white' ),
			),
			$merged['threads'] ?? null
		);
		self::assertSame( 'black', $merged['stitch'] ?? null );
		self::assertArrayNotHasKey( 'designs', $merged, 'A colour design is a whole design: those of the other product do not come along.' );

		// A side without threads of its own gets the pack's, not the old content's; no stitch colour: the default.
		$plain = DesignTransfer::merge( array_merge( $current, array( 'threads' => array( 'front' => array( '#ffffff' => 'cream' ) ) ) ), array( 'sides' => $moved['sides'] ) );

		self::assertArrayNotHasKey( 'threads', $plain );
		self::assertArrayNotHasKey( 'stitch', $plain );

		$own = array_merge(
			$current,
			array(
				'designs' => array(
					array(
						'id'     => 'mine',
						'colors' => array( 'white' ),
						'sides'  => array(),
					),
				),
			)
		);

		self::assertSame( 'mine', DesignTransfer::merge( $own, $moved )['designs'][0]['id'] ?? null, 'The draft\'s own colour designs stay.' );
		$keys = array_keys( DesignTransfer::merge( array(), $moved ) );
		sort( $keys );

		self::assertSame( array( 'sides', 'stitch', 'threads', 'version' ), $keys );
	}

	public function test_a_turned_or_hidden_object_is_measured_as_it_shows(): void {
		$turned = array_merge( self::text( 'TALL', 590, 354 ), array( 'angle' => 90 ) );
		$hidden = array_merge( self::text( 'HUGE', 590, 354, 5.0 ), array( 'hidden' => true ) );

		// 800 px of text turned upright is 68 mm high: it does not fit the cap's 60 mm.
		$moved = DesignTransfer::move( array( 'sides' => array( 'front' => array( $turned, $hidden ) ) ), self::beanie(), self::cap() );

		self::assertSame( array( 'Front' ), $moved['smaller'] );
		self::assertSame( 'HUGE', $moved['design']['sides']['front'][1]['text'] ?? null, 'A hidden object comes along but is not measured.' );
		self::assertEqualsWithDelta( 2 / 3 * 472 / 533.3, $moved['design']['sides']['front'][0]['scaleX'] ?? 0, 0.002 );

		// The same base product: a design that fits keeps its place.
		$kept = DesignTransfer::fit( array( self::text( 'HERE', 450, 100, 0.5 ) ), self::beanie()->views[0], self::beanie()->views[0] );

		self::assertSame( array( 450.0, 1.0 ), array( (float) $kept[0][0]['x'], $kept[1] ) );
	}

	public function test_printed_sides_are_not_named_and_only_embroidery_counts(): void {
		$tee    = self::product( 4, 'gelato', 'Beanie with print', array( self::view( 'front', 'Front', 100, 60, 300 ), self::view( 'label', 'Label', 30, 30, 300, '' ) ) );
		$design = array(
			'sides' => array(
				'front' => array( self::text( 'A', 100, 100, 0.2 ) ),
				'label' => array( self::text( 'B', 100, 100, 0.2 ) ),
			),
		);

		self::assertSame( array(), DesignTransfer::move( $design, $tee, self::cap() )['dropped'], 'The dialog already says printed sides stay behind.' );
		self::assertTrue( DesignTransfer::has_embroidery( $design, $tee ) );
		self::assertFalse( DesignTransfer::has_embroidery( array( 'sides' => array( 'label' => $design['sides']['label'] ) ), $tee ) );
		self::assertFalse( DesignTransfer::has_embroidery( array( 'sides' => array( 'front' => array( array_merge( self::text( 'A', 1, 1 ), array( 'hidden' => true ) ) ) ) ), $tee ) );
	}

	public function test_another_provider_or_a_shape_from_before_is_another_embroidery(): void {
		$gelato   = EmbroiderySignature::of( array( self::text( 'CAILEAN', 500, 300 ) ), array(), 300, null, 'gelato' );
		$printful = EmbroiderySignature::of( array( self::text( 'CAILEAN', 500, 300 ) ), array(), 300, null, 'printful' );

		self::assertNotNull( $gelato );
		self::assertNotNull( $printful );
		self::assertFalse( EmbroiderySignature::same( $gelato, $printful ), 'Another provider digitizes again.' );

		$before = $gelato;
		unset( $before['provider'] );

		self::assertFalse( EmbroiderySignature::same( $before, $gelato ) );
		self::assertFalse( EmbroiderySignature::same( array(), $gelato ), 'A fee whose shape was not found never matches.' );
	}

	/**
	 * A text object.
	 *
	 * @param string $text  Text.
	 * @param float  $x     Centre.
	 * @param float  $y     Centre.
	 * @param float  $scale Scale.
	 * @return array<string, mixed>
	 */
	private static function text( string $text, float $x, float $y, float $scale = 1.0 ): array {
		return array(
			'id'     => 'o' . md5( $text ),
			'type'   => 'text',
			'text'   => $text,
			'font'   => 'Inter',
			'size'   => 80,
			'fill'   => '#ffffff',
			'x'      => $x,
			'y'      => $y,
			'width'  => 800,
			'height' => 100,
			'scaleX' => $scale,
			'scaleY' => $scale,
			'angle'  => 0,
		);
	}

	/**
	 * An embroidered side.
	 *
	 * @param string $key       Key.
	 * @param string $name      Name.
	 * @param int    $width_mm  Print width.
	 * @param int    $height_mm Print height.
	 * @param int    $dpi       Resolution.
	 * @param string $pack      Thread pack; empty for print.
	 */
	private static function view( string $key, string $name, int $width_mm, int $height_mm, int $dpi, string $pack = 'gelato-embroidery' ): BaseView {
		$area = array(
			'x'      => 0,
			'y'      => 0,
			'width'  => 10,
			'height' => 10,
		);

		return new BaseView( $key, $name, 1000, 1000, array( 'background' => 1 ), $area, $width_mm, $height_mm, $dpi, $pack );
	}

	/**
	 * A base product.
	 *
	 * @phpstan-param list<BaseView> $views
	 *
	 * @param int        $id     Id.
	 * @param string     $source Provider.
	 * @param string     $name   Name.
	 * @param BaseView[] $views  Sides.
	 */
	private static function product( int $id, string $source, string $name, array $views ): BaseProduct {
		$colors = array(
			array(
				'key'  => 'black',
				'name' => 'Black',
				'hex'  => '#111111',
			),
		);

		return new BaseProduct( $id, BaseProduct::ACTIVE, $source, $name, '', 1500000, 'DKK', null, $colors, array( 'M' ), $views );
	}

	/**
	 * A beanie: front 100 × 60 mm and two small sides, at 300 dpi.
	 *
	 * @param string $source Provider.
	 */
	private static function beanie( string $source = 'gelato' ): BaseProduct {
		return self::product( 1, $source, 'Beanie', array( self::view( 'front', 'Front', 100, 60, 300 ), self::view( 'left', 'Left', 40, 30, 300 ), self::view( 'right', 'Right', 40, 30, 300 ) ) );
	}

	/**
	 * A cap: front and back at 200 dpi.
	 *
	 * @param string $source   Provider.
	 * @param int    $front_mm The front's width.
	 */
	private static function cap( string $source = 'gelato', int $front_mm = 120 ): BaseProduct {
		return self::product( 2, $source, 'Cap', array( self::view( 'front', 'Front', $front_mm, 60, 200 ), self::view( 'back', 'Back', 60, 20, 200 ) ) );
	}

	/**
	 * A printed T-shirt of the same provider.
	 */
	/**
	 * A phone cover: one model side (phase 84/86).
	 *
	 * @param int    $id        Id.
	 * @param string $source    Provider.
	 * @param int    $width_mm  Print width.
	 * @param int    $height_mm Print height.
	 */
	private static function cover( int $id, string $source, int $width_mm, int $height_mm ): BaseProduct {
		$area = array(
			'x'      => 0,
			'y'      => 0,
			'width'  => 10,
			'height' => 10,
		);
		$view = new BaseView(
			'front',
			'Front',
			1000,
			1000,
			array( 'background' => 1 ),
			$area,
			$width_mm,
			$height_mm,
			300,
			'',
			false,
			null,
			array(),
			false,
			array(),
			array(
				'iPhone 15' => array(
					'width_mm'  => (float) $width_mm,
					'height_mm' => (float) $height_mm,
				),
			)
		);

		return self::product( $id, $source, 'Tough Case', array( $view ) );
	}

	private static function tee(): BaseProduct {
		return self::product( 3, 'gelato', 'Tee', array( self::view( 'front', 'Front', 300, 400, 150, '' ) ) );
	}
}
