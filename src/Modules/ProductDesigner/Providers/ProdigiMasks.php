<?php
/**
 * The fixed shape of each Prodigi scene (phase 63).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use GdImage;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Prodigi's mockups lie on a light studio backdrop. Phase 63 (the owner's
 * wish 2026-11-28) stores them without it, cut by one shape per SKU, print
 * area and scene, so the design never changes what is cut (a light motif at
 * the product's edge stays):
 *
 * - the reference: a PNG of one colour (REFERENCE, far from any backdrop)
 *   in the print file's size, uploaded once and made into a mockup of the
 *   scene like a design;
 * - the shape: that mockup cut out from its edge (ImageProbe::cutout()), a
 *   PNG whose alpha is the shape; a scene without a backdrop (e.g. a
 *   close-up) has none, stored as '' so it is not made again;
 * - a mockup of the same size gets the shape's alpha and becomes a PNG;
 *   one of another size stays as it is.
 *
 * The shapes are kept on the base product (`prodigi_masks`, key
 * `sku|area|scene`, value a file in the designer's folder or ''); the
 * administrator can make them again (BaseProductService::reset_prodigi_masks()).
 */
final class ProdigiMasks {

	/**
	 * The reference's colour: magenta, the import's first marker.
	 */
	public const REFERENCE = array( 255, 0, 255 );

	/**
	 * How much lighter than the backdrop a pixel may be and still be cut.
	 */
	public const BRIGHTER = 16;

	/**
	 * The largest reference side made (Prodigi's gaming mat is 9413 px wide).
	 */
	private const MAX_SIDE = 20000;

	/**
	 * The largest mockup cut (Prodigi's are 1000 × 1000).
	 */
	private const MAX_PIXELS = 4194304;

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository $bases Base products.
	 * @param DesignerFiles         $files Files.
	 */
	public function __construct( private BaseProductRepository $bases, private DesignerFiles $files ) {
	}

	/**
	 * The key of a shape.
	 *
	 * @param string $sku   Catalogue variant.
	 * @param string $area  Print area.
	 * @param string $scene Scene, or empty for Prodigi's default.
	 */
	public static function key( string $sku, string $area, string $scene ): string {
		return $sku . '|' . $area . '|' . $scene;
	}

	/**
	 * A PNG of one colour, for the reference: one bit a pixel, written row by
	 * row, so even a large print area takes little memory and a few KB.
	 *
	 * @param int  $width  Width.
	 * @param int  $height Height.
	 * @param bool $clear  Fully transparent instead (phase 65: the blank product a provider photographs).
	 * @return string|null Null for a size out of bounds.
	 */
	public static function reference( int $width, int $height, bool $clear = false ): ?string {
		return self::sheet( $width, $height, self::REFERENCE, $clear );
	}

	/**
	 * An opaque white PNG, the blank product Prodigi photographs: Prodigi
	 * draws a transparent sheet black on a notebook's cover (the stg test
	 * 2026-12-12), and every Prodigi product with mockups by the list is a
	 * printed surface that is white when blank.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string|null Null for a size out of bounds.
	 */
	public static function white( int $width, int $height ): ?string {
		return self::sheet( $width, $height, array( 255, 255, 255 ), false );
	}

	/**
	 * A PNG of one colour, one bit a pixel, written row by row.
	 *
	 * @param int                  $width  Width.
	 * @param int                  $height Height.
	 * @param array{int, int, int} $rgb    Its colour.
	 * @param bool                 $clear  Fully transparent.
	 * @return string|null Null for a size out of bounds.
	 */
	private static function sheet( int $width, int $height, array $rgb, bool $clear ): ?string {
		if ( $width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE ) {
			return null;
		}

		$row  = "\0" . str_repeat( "\0", intdiv( $width + 7, 8 ) );
		$zlib = deflate_init( ZLIB_ENCODING_DEFLATE, array( 'level' => 9 ) );

		if ( false === $zlib ) {
			return null;
		}

		$data = '';

		for ( $y = 0; $y < $height; $y++ ) {
			$data .= (string) deflate_add( $zlib, $row, ZLIB_NO_FLUSH );
		}

		$data .= (string) deflate_add( $zlib, '', ZLIB_FINISH );

		return "\x89PNG\r\n\x1a\n"
			. self::chunk( 'IHDR', pack( 'NNCCCCC', $width, $height, 1, 3, 0, 0, 0 ) )
			. self::chunk( 'PLTE', pack( 'CCC', ...$rgb ) )
			// Phase 65: palette entry 0 fully transparent.
			. ( $clear ? self::chunk( 'tRNS', "\0" ) : '' )
			. self::chunk( 'IDAT', $data )
			. self::chunk( 'IEND', '' );
	}

	/**
	 * The shape of a reference's mockup as a PNG (its alpha); '' when the
	 * scene has no backdrop to cut (no studio photo, e.g. a close-up); null
	 * when it cannot be judged now (no GD, an unreadable image, too little
	 * memory), so it is tried again with the next design.
	 *
	 * A pixel more than BRIGHTER lighter than the backdrop stays: Prodigi's
	 * backdrop (about #e8e8e7) is at most 12 lighter in places, a white
	 * product 23 (measured 2026-11-28), so white is never cut away.
	 *
	 * @param string $mockup The reference's mockup.
	 */
	public static function shape( string $mockup ): ?string {
		if ( ! ImageProbe::available() || ! is_array( '' === $mockup ? false : getimagesizefromstring( $mockup ) ) ) {
			return null;
		}

		if ( ! ImageProbe::studio( $mockup ) ) {
			return '';
		}

		return ImageProbe::cutout( $mockup, null, false, self::BRIGHTER );
	}

	/**
	 * Whether a key's shape is known: a scene without one, or a file that is
	 * still there (one lost, e.g. a database copied without the files, is
	 * made again).
	 *
	 * @param array<string, string> $masks The base product's `prodigi_masks`.
	 * @param string                $key   key().
	 */
	public function known( array $masks, string $key ): bool {
		return array_key_exists( $key, $masks ) && ( '' === $masks[ $key ] || null !== $this->files->path( $masks[ $key ] ) );
	}

	/**
	 * A mockup with a shape's alpha, as a PNG; null when either cannot be
	 * read, their sizes differ or it is too large: it then stays as it is.
	 *
	 * @param string $mockup The mockup.
	 * @param string $shape  The shape (shape()).
	 */
	public static function cut( string $mockup, string $shape ): ?string {
		$size  = '' === $mockup ? false : getimagesizefromstring( $mockup );
		$other = '' === $shape ? false : getimagesizefromstring( $shape );

		if ( ! is_array( $size ) || ! is_array( $other ) || $size[0] !== $other[0] || $size[1] !== $other[1] || $size[0] * $size[1] > self::MAX_PIXELS || ! ImageProbe::available() ) {
			return null;
		}

		$image = self::image( $mockup );
		$mask  = self::image( $shape );

		if ( null === $image || null === $mask ) {
			return null;
		}

		imagealphablending( $image, false );
		imagesavealpha( $image, true );

		for ( $y = 0; $y < $size[1]; $y++ ) {
			for ( $x = 0; $x < $size[0]; $x++ ) {
				$alpha = ( (int) imagecolorat( $mask, $x, $y ) >> 24 ) & 127;

				if ( $alpha > 0 ) {
					$color = (int) imagecolorat( $image, $x, $y );
					imagesetpixel( $image, $x, $y, ( $color & 0xFFFFFF ) | ( max( $alpha, ( $color >> 24 ) & 127 ) << 24 ) );
				}
			}
		}

		ob_start();
		$written = imagepng( $image );
		$png     = (string) ob_get_clean();

		return $written && '' !== $png ? $png : null;
	}

	/**
	 * The stored shape of a key: its PNG, '' for a scene without one, null
	 * when none is made yet (or its file is gone).
	 *
	 * @param array<string, string> $masks The base product's `prodigi_masks`.
	 * @param string                $key   key().
	 */
	public function stored( array $masks, string $key ): ?string {
		if ( ! array_key_exists( $key, $masks ) ) {
			return null;
		}

		if ( '' === $masks[ $key ] ) {
			return '';
		}

		$path  = $this->files->path( $masks[ $key ] );
		$bytes = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A shape in the plugin's own folder.

		return false === $bytes || '' === $bytes ? null : $bytes;
	}

	/**
	 * Keeps a key's shape on the base product ('' for none). When another
	 * task kept one meanwhile, that one stays and this file goes.
	 *
	 * @param int    $base  Base product.
	 * @param string $key   key().
	 * @param string $shape The shape's PNG, or '' for none.
	 * @throws DatabaseException When it cannot be stored.
	 * @throws DesignerException When the file cannot be written.
	 */
	public function remember( int $base, string $key, string $shape ): void {
		$masks = $this->bases->provider( $base )['prodigi_masks'] ?? array();
		// A kept shape whose file is lost is replaced; any other kept one stays.
		$stale = array_key_exists( $key, $masks ) && ! $this->known( $masks, $key ) ? $masks[ $key ] : null;
		$name  = '' === $shape ? '' : bin2hex( random_bytes( 16 ) ) . '.png';

		if ( '' !== $name ) {
			$this->files->write( $name, $shape );
		}

		if ( ! $this->bases->add_prodigi_mask( $base, $key, $name, $stale ) && '' !== $name ) {
			$this->files->delete( $name );
		}
	}

	/**
	 * A PNG chunk.
	 *
	 * @param string $type Type.
	 * @param string $data Data.
	 */
	private static function chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	/**
	 * A decoded image in true colour, or null.
	 *
	 * @param string $bytes Image.
	 */
	private static function image( string $bytes ): ?GdImage {
		$image = imagecreatefromstring( $bytes );

		if ( false === $image ) {
			return null;
		}

		imagepalettetotruecolor( $image );

		return $image;
	}
}
