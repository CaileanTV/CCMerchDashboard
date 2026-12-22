<?php
/**
 * A print file cut to the shape of one size.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Files;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-115 pkt. 4: a format group's print file has the shape of its largest
 * size; an order line of another size gets the file cut in the middle to its
 * own shape (at most 3 % of one direction). The stored file never changes:
 * the cut is kept as a file of its own, named by the file and the share kept,
 * and made again when it is gone. Phase 84 (ADR-146): a phone model's file
 * is its frame, anywhere on the print area (the creator's zoom and move).
 */
final class PrintFileCrop {

	/**
	 * Constructor.
	 *
	 * @param DesignerFiles $files Files (the kept cut).
	 */
	public function __construct( private DesignerFiles $files ) {
	}

	/**
	 * The file cut to the shares it keeps across and down; the bytes as they
	 * are when nothing is cut or the image cannot be cut.
	 *
	 * @param string $bytes  The stored file.
	 * @param string $mime   `image/png` or `image/jpeg`.
	 * @param string $name   The stored file's name (the kept cut's name follows it).
	 * @param float  $across Share of the width kept.
	 * @param float  $down   Share of the height kept.
	 */
	public function cut( string $bytes, string $mime, string $name, float $across, float $down ): string {
		return $this->cut_box(
			$bytes,
			$mime,
			$name,
			array(
				'x'      => ( 1 - min( 1.0, $across ) ) / 2,
				'y'      => ( 1 - min( 1.0, $down ) ) / 2,
				'width'  => $across,
				'height' => $down,
			)
		);
	}

	/**
	 * The file cut to a frame (shares of the print area); the bytes as they
	 * are when nothing is cut or the image cannot be cut.
	 *
	 * @param string                                                 $bytes The stored file.
	 * @param string                                                 $mime  `image/png` or `image/jpeg`.
	 * @param string                                                 $name  The stored file's name (the kept cut's name follows it).
	 * @param array{x: float, y: float, width: float, height: float} $frame The frame.
	 */
	public function cut_box( string $bytes, string $mime, string $name, array $frame ): string {
		if ( ( $frame['width'] >= 1.0 && $frame['height'] >= 1.0 ) || $frame['width'] <= 0.0 || $frame['height'] <= 0.0 ) {
			return $bytes;
		}

		// A centred cut keeps the name it had before phase 84: the files kept since stay found.
		$centred = abs( $frame['x'] - ( 1 - min( 1.0, $frame['width'] ) ) / 2 ) < 0.0001 && abs( $frame['y'] - ( 1 - min( 1.0, $frame['height'] ) ) / 2 ) < 0.0001;
		$key     = $name . '|' . round( $frame['width'], 5 ) . '|' . round( $frame['height'], 5 ) . ( $centred ? '' : '|' . round( $frame['x'], 5 ) . '|' . round( $frame['y'], 5 ) );
		$kept    = md5( $key ) . ( 'image/jpeg' === $mime ? '.jpg' : '.png' );
		$path    = $this->files->path( $kept );

		if ( null !== $path ) {
			$cached = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file the plugin made.

			if ( false !== $cached && '' !== $cached ) {
				return $cached;
			}
		}

		$cut = self::image_box( $bytes, $mime, $frame );

		if ( null === $cut ) {
			return $bytes;
		}

		$this->files->write( $kept, $cut );

		return $cut;
	}

	/**
	 * The middle of an image, or null when GD cannot read or write it.
	 *
	 * @param string $bytes  Image.
	 * @param string $mime   `image/png` or `image/jpeg`.
	 * @param float  $across Share of the width kept.
	 * @param float  $down   Share of the height kept.
	 */
	public static function image( string $bytes, string $mime, float $across, float $down ): ?string {
		return self::image_box(
			$bytes,
			$mime,
			array(
				'x'      => ( 1 - min( 1.0, $across ) ) / 2,
				'y'      => ( 1 - min( 1.0, $down ) ) / 2,
				'width'  => $across,
				'height' => $down,
			)
		);
	}

	/**
	 * A frame of an image, or null when GD cannot read or write it.
	 *
	 * @param string                                                 $bytes Image.
	 * @param string                                                 $mime  `image/png` or `image/jpeg`.
	 * @param array{x: float, y: float, width: float, height: float} $frame Shares of the image.
	 */
	public static function image_box( string $bytes, string $mime, array $frame ): ?string {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}

		wp_raise_memory_limit( 'image' );

		$image = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file gives the stored file instead.

		if ( false === $image ) {
			return null;
		}

		$width  = imagesx( $image );
		$height = imagesy( $image );
		$keep_w = max( 1, min( $width, (int) round( $width * min( 1.0, $frame['width'] ) ) ) );
		$keep_h = max( 1, min( $height, (int) round( $height * min( 1.0, $frame['height'] ) ) ) );
		$centre = abs( $frame['x'] - ( 1 - min( 1.0, $frame['width'] ) ) / 2 ) < 0.0001 && abs( $frame['y'] - ( 1 - min( 1.0, $frame['height'] ) ) / 2 ) < 0.0001;
		$cut    = imagecrop(
			$image,
			array(
				// The centred cut rounds as it always did.
				'x'      => $centre ? intdiv( $width - $keep_w, 2 ) : max( 0, min( $width - $keep_w, (int) round( $width * $frame['x'] ) ) ),
				'y'      => $centre ? intdiv( $height - $keep_h, 2 ) : max( 0, min( $height - $keep_h, (int) round( $height * $frame['y'] ) ) ),
				'width'  => $keep_w,
				'height' => $keep_h,
			)
		);

		unset( $image );

		if ( false === $cut ) {
			return null;
		}

		ob_start();

		if ( 'image/jpeg' === $mime ) {
			$done = imagejpeg( $cut, null, 95 );
		} else {
			imagesavealpha( $cut, true );
			$done = imagepng( $cut, null, 6 );
		}

		$out = (string) ob_get_clean();

		unset( $cut );

		return $done && '' !== $out ? $out : null;
	}
}
