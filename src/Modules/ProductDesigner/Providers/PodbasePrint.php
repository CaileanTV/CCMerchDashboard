<?php
/**
 * The print file of a Podbase order line (step 85.6).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Step 85.6 (ADR-148, ADR-149): after the order line's model frame is cut
 * from the side's print file (PrintFileCrop, phase 84), Podbase's file is
 * made the way its print sizes ask:
 *
 * - it gets the variant's exact px (Tough and Snap 2000 × 3400, Clear its
 *   own px at 300 dpi);
 * - a cut-out (Clear) is transparent outside the model's approved outline
 *   and inside its camera holes: only the case is printed;
 * - Tough and Snap get the administrator's logo, when one is stored (off by
 *   default; the owner's wish 2026-12-22), in Podbase's "Name / Logo" place:
 *   177 px above the bottom of the model's outline, so it sits at the same
 *   height on every model ("Read me (Logo for each model)" in Podbase's
 *   layout), or 475 px above the file's bottom without a shape ("Read me
 *   (Generic logo)").
 *
 * The stored file never changes: the result is kept as a file of its own,
 * named by what it was made from, and made again when it is gone.
 */
final class PodbasePrint {

	/**
	 * The administrator's logo: `{file, width, height}` of a PNG among the
	 * designer's files; none stored means no logo.
	 */
	public const LOGO_OPTION = 'merchboard_designer_podbase_logo';

	/**
	 * The logo's box on a 2000 × 3400 file: Podbase's "Name / Logo" field is
	 * 437 px wide; a logo is kept within it and at most a third as high.
	 */
	private const LOGO_WIDTH = 437;

	private const LOGO_HEIGHT = 146;

	/**
	 * Px above the bottom of the model's outline (Podbase's layout, per model).
	 */
	private const ABOVE_OUTLINE = 177;

	/**
	 * Px above the bottom of the file (Podbase's generic placement).
	 */
	private const ABOVE_BOTTOM = 475;

	/**
	 * The layout's file px the places above are given in.
	 */
	private const LAYOUT_WIDTH = 2000;

	private const LAYOUT_HEIGHT = 3400;

	/**
	 * Bumped when what is made changes, so kept files are made again.
	 */
	private const VERSION = 1;

	/**
	 * Constructor.
	 *
	 * @param DesignerFiles $files Files (the kept result and the logo).
	 */
	public function __construct( private DesignerFiles $files ) {
	}

	/**
	 * The stored logo, or null for none (the default).
	 *
	 * @return array{file: string, width: int, height: int}|null
	 */
	public static function logo(): ?array {
		$logo = get_option( self::LOGO_OPTION, null );

		if ( ! is_array( $logo ) || ! is_string( $logo['file'] ?? null ) || ! is_int( $logo['width'] ?? null ) || ! is_int( $logo['height'] ?? null ) || $logo['width'] < 1 || $logo['height'] < 1 ) {
			return null;
		}

		return array(
			'file'   => $logo['file'],
			'width'  => $logo['width'],
			'height' => $logo['height'],
		);
	}

	/**
	 * Stores a new logo (a PNG upload), or removes it with null; the old file
	 * is deleted.
	 *
	 * @param array<mixed>|null $upload The upload (one entry of $_FILES); null removes the logo.
	 * @return bool Whether anything changed.
	 * @throws DesignerException When the file is refused.
	 */
	public function set_logo( ?array $upload ): bool {
		$old = self::logo();

		if ( null === $upload ) {
			if ( null === $old ) {
				return false;
			}

			delete_option( self::LOGO_OPTION );
			$this->files->delete( $old['file'] );

			return true;
		}

		$stored = $this->files->store( $upload, true );

		update_option(
			self::LOGO_OPTION,
			array(
				'file'   => $stored['file'],
				'width'  => $stored['width'],
				'height' => $stored['height'],
			),
			false
		);

		if ( null !== $old ) {
			$this->files->delete( $old['file'] );
		}

		return true;
	}

	/**
	 * Podbase's variant and SKU of an order line, for wp-admin only (never
	 * shown to creators or customers).
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @param string                    $size     The line's size (model).
	 * @param string|null               $color    The line's colour key; null for the first.
	 * @return array{id: string, sku: string}|null
	 */
	public static function line( ?array $provider, string $size, ?string $color ): ?array {
		$id = self::variant( $provider, $size, $color );

		if ( null === $id ) {
			return null;
		}

		$podbase = is_array( $provider['podbase'] ?? null ) ? $provider['podbase'] : array();
		$skus    = is_array( $podbase['skus'] ?? null ) ? $podbase['skus'] : array();
		$sku     = $skus[ $size ] ?? ( PodbaseSpecs::spec( $id )['sku'] ?? '' );

		return array(
			'id'  => $id,
			'sku' => is_string( $sku ) ? $sku : '',
		);
	}

	/**
	 * An order line's print file as Podbase wants it; the bytes as they are
	 * for a line that is not Podbase's or a file GD cannot read.
	 *
	 * @param string                    $bytes    The model's frame, cut from the side's file.
	 * @param string                    $mime     Its type (only PNG is changed).
	 * @param string                    $name     The stored file's name (the kept result's name follows it).
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @param string                    $size     The line's size (model).
	 * @param string|null               $color    The line's colour key.
	 */
	public function finish( string $bytes, string $mime, string $name, ?array $provider, string $size, ?string $color ): string {
		$id   = self::variant( $provider, $size, $color );
		$spec = null === $id ? null : PodbaseSpecs::spec( $id );

		if ( null === $spec || 'image/png' !== $mime ) {
			return $bytes;
		}

		$cutout = PodbaseSpecs::CUTOUT === $spec['type'];
		$shape  = ModelShapes::shown( $provider )[ $size ] ?? null;
		$logo   = $cutout ? null : self::logo();
		$key    = $name . '|' . md5( $bytes ) . '|' . $spec['type'] . '|' . $spec['width'] . 'x' . $spec['height'] . '|' . ( null === $shape ? '' : md5( (string) wp_json_encode( $shape ) ) ) . '|' . ( $logo['file'] ?? '' ) . '|' . self::VERSION;
		$kept   = md5( $key ) . '.png';
		$path   = $this->files->path( $kept );

		if ( null !== $path ) {
			$cached = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file the plugin made.

			if ( false !== $cached && '' !== $cached ) {
				return $cached;
			}
		}

		$logo_path = null === $logo ? null : $this->files->path( $logo['file'] );
		$made      = self::image( $bytes, $spec['width'], $spec['height'], $cutout ? $shape : null, $cutout ? null : $logo_path, $shape );

		if ( null === $made ) {
			return $bytes;
		}

		$this->files->write( $kept, $made );

		return $made;
	}

	/**
	 * The print file made: scaled to the variant's px, cut out to a shape,
	 * with a logo; null when GD cannot read or write it.
	 *
	 * @param string                                                                                             $bytes  PNG.
	 * @param int                                                                                                $width  The variant's px across.
	 * @param int                                                                                                $height The variant's px down.
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>}|null $cut    The shape to cut out to; null for none.
	 * @param string|null                                                                                        $logo   The logo's PNG file; null for none.
	 * @param array{outline: list<array{0: float, 1: float}>}|null                                               $shape  The model's shape (where the logo goes); null for the generic place.
	 */
	public static function image( string $bytes, int $width, int $height, ?array $cut, ?string $logo, ?array $shape ): ?string {
		if ( ! function_exists( 'imagecreatefromstring' ) || $width < 1 || $height < 1 ) {
			return null;
		}

		wp_raise_memory_limit( 'image' );

		$source = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file is sent as it is.
		$image  = imagecreatetruecolor( $width, $height );

		if ( false === $source || false === $image ) {
			return null;
		}

		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, (int) imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
		imagecopyresampled( $image, $source, 0, 0, 0, 0, $width, $height, imagesx( $source ), imagesy( $source ) );
		unset( $source );

		if ( null !== $cut ) {
			self::cut_out( $image, $cut );
		}

		if ( null !== $logo ) {
			self::stamp( $image, $logo, $shape );
		}

		ob_start();
		$done = imagepng( $image, null, 6 );
		$out  = (string) ob_get_clean();

		unset( $image );

		return $done && '' !== $out ? $out : null;
	}

	/**
	 * Makes everything outside the outline and inside the holes transparent.
	 *
	 * @param \GdImage                                                                                      $image The file.
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>} $shape Points as shares of the file.
	 */
	private static function cut_out( \GdImage $image, array $shape ): void {
		$width  = imagesx( $image );
		$height = imagesy( $image );
		$mask   = imagecreatetruecolor( $width, $height );

		if ( false === $mask || count( $shape['outline'] ) < 3 ) {
			return;
		}

		$black = (int) imagecolorallocate( $mask, 0, 0, 0 );
		$white = (int) imagecolorallocate( $mask, 255, 255, 255 );
		$px    = static function ( array $points ) use ( $width, $height ): array {
			$flat = array();

			foreach ( $points as $point ) {
				$flat[] = (int) round( $point[0] * $width );
				$flat[] = (int) round( $point[1] * $height );
			}

			return $flat;
		};

		imagefill( $mask, 0, 0, $black );
		imagefilledpolygon( $mask, $px( $shape['outline'] ), $white );

		foreach ( $shape['holes'] as $hole ) {
			if ( count( $hole ) >= 3 ) {
				imagefilledpolygon( $mask, $px( $hole ), $black );
			}
		}

		$clear = (int) imagecolorallocatealpha( $image, 0, 0, 0, 127 );

		for ( $y = 0; $y < $height; $y++ ) {
			for ( $x = 0; $x < $width; $x++ ) {
				if ( 0 === ( imagecolorat( $mask, $x, $y ) & 0xFF ) ) {
					imagesetpixel( $image, $x, $y, $clear );
				}
			}
		}

		unset( $mask );
	}

	/**
	 * Draws the logo in Podbase's "Name / Logo" place, kept within its box
	 * and centred across.
	 *
	 * @param \GdImage                                             $image The file.
	 * @param string                                               $path  The logo's PNG.
	 * @param array{outline: list<array{0: float, 1: float}>}|null $shape The model's shape; null for the generic place.
	 */
	private static function stamp( \GdImage $image, string $path, ?array $shape ): void {
		$logo = @imagecreatefrompng( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken logo is left out.

		if ( false === $logo ) {
			return;
		}

		$width  = imagesx( $image );
		$height = imagesy( $image );
		$across = $width / self::LAYOUT_WIDTH;
		$down   = $height / self::LAYOUT_HEIGHT;
		$lowest = null === $shape || array() === $shape['outline'] ? null : max( array_map( static fn( array $point ): float => $point[1], $shape['outline'] ) );
		$bottom = null === $lowest ? $height - self::ABOVE_BOTTOM * $down : $lowest * $height - self::ABOVE_OUTLINE * $down;
		$scale  = min( self::LOGO_WIDTH * $across / imagesx( $logo ), self::LOGO_HEIGHT * $down / imagesy( $logo ) );
		$drawn  = array( max( 1, (int) round( imagesx( $logo ) * $scale ) ), max( 1, (int) round( imagesy( $logo ) * $scale ) ) );

		imagealphablending( $image, true );
		imagecopyresampled( $image, $logo, (int) round( ( $width - $drawn[0] ) / 2 ), (int) round( $bottom - $drawn[1] ), 0, 0, $drawn[0], $drawn[1], imagesx( $logo ), imagesy( $logo ) );
		imagealphablending( $image, false );
		unset( $logo );
	}

	/**
	 * The variant of an order line: its colour's, or the first colour's.
	 *
	 * @param array<string, mixed>|null $provider Provider data.
	 * @param string                    $size     Size.
	 * @param string|null               $color    Colour key.
	 */
	private static function variant( ?array $provider, string $size, ?string $color ): ?string {
		if ( PodbaseCatalog::SOURCE !== ( $provider['source'] ?? null ) || ! is_array( $provider['variants'] ?? null ) ) {
			return null;
		}

		$variants = $provider['variants'];
		$by_size  = null !== $color && is_array( $variants[ $color ] ?? null ) ? $variants[ $color ] : reset( $variants );
		$id       = is_array( $by_size ) ? ( $by_size[ $size ] ?? null ) : null;

		return is_string( $id ) && 1 === preg_match( PodbaseApi::VARIANT, $id ) ? $id : null;
	}
}
