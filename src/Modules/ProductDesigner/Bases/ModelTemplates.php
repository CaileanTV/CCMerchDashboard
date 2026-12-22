<?php
/**
 * Our own templates of the phone models (phase 84, ADR-146).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

use MerchBoard\Modules\ProductDesigner\Files\PrintFileDpi;

defined( 'ABSPATH' ) || exit;

/**
 * A model's template, drawn from its shape (or the plain outline) in the
 * model's print size at 300 dpi, without any text: what is not printed and
 * the camera holes are shaded, the outline and holes have a black line and
 * the safe distance a dashed red one. The PNG is transparent where it is
 * printed, so it can lie over a design; the SVG is the same in vectors.
 * Only for the administrator (owner's choice 2026-12-22).
 */
final class ModelTemplates {

	/** Dots per inch of a template. */
	public const DPI = 300;

	/** The longest side of a PNG in pixels. */
	public const MAX_PIXELS = 4000;

	/** Width of the lines in pixels at 300 dpi. */
	private const LINE = 3;

	/**
	 * A template's size in pixels: the model's print size at 300 dpi, made
	 * smaller to fit MAX_PIXELS.
	 *
	 * @param float $width_mm  Print width.
	 * @param float $height_mm Print height.
	 * @return array{0: int<1, max>, 1: int<1, max>}
	 */
	public static function pixels( float $width_mm, float $height_mm ): array {
		$width  = max( 1.0, $width_mm * self::DPI / 25.4 );
		$height = max( 1.0, $height_mm * self::DPI / 25.4 );
		$scale  = min( 1.0, self::MAX_PIXELS / max( $width, $height ) );

		return array( max( 1, (int) round( $width * $scale ) ), max( 1, (int) round( $height * $scale ) ) );
	}

	/**
	 * The template as an SVG, sized in millimetres.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}|null $shape     Shape; null for the plain outline.
	 * @param float                                                                                                                                                        $width_mm  The model's print width.
	 * @param float                                                                                                                                                        $height_mm The model's print height.
	 * @param bool                                                                                                                                                         $wrap      Whether the print wraps around the edges: outside the outline is printed on the edge.
	 */
	public static function svg( ?array $shape, float $width_mm, float $height_mm, bool $wrap = false ): string {
		$shape              = self::shape_or_plain( $shape );
		[ $width, $height ] = self::pixels( $width_mm, $height_mm );
		$path               = static function ( array $points ) use ( $width, $height ): string {
			$parts = array();

			foreach ( $points as $index => [ $x, $y ] ) {
				$parts[] = ( 0 === $index ? 'M' : 'L' ) . round( $x * $width, 1 ) . ' ' . round( $y * $height, 1 );
			}

			return implode( ' ', $parts ) . ' Z';
		};
		$inset              = self::inset( $shape, $width_mm, $width );
		$line               = self::LINE * $width / max( 1.0, $width_mm * self::DPI / 25.4 );

		$svg  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$svg .= '<svg xmlns="http://www.w3.org/2000/svg" width="' . round( $width_mm, 1 ) . 'mm" height="' . round( $height_mm, 1 ) . 'mm" viewBox="0 0 ' . $width . ' ' . $height . '">';
		$svg .= '<path d="M0 0 H' . $width . ' V' . $height . ' H0 Z ' . $path( $shape['outline'] ) . '" ' . ( $wrap ? 'fill="#2271b1" fill-opacity="0.22"' : 'fill="#000" fill-opacity="0.35"' ) . ' fill-rule="evenodd"/>';

		foreach ( $shape['holes'] as $hole ) {
			$svg .= '<path d="' . $path( $hole ) . '" fill="#000" fill-opacity="0.35" stroke="#000" stroke-width="' . round( $line, 2 ) . '"/>';
		}

		$svg .= '<path d="' . $path( $shape['outline'] ) . '" fill="none" stroke="#000" stroke-width="' . round( $line, 2 ) . '"/>';

		if ( isset( $shape['safe_path'] ) ) {
			// Step 85.4 (ADR-148): the provider's safe area.
			$svg .= '<path d="' . $path( $shape['safe_path'] ) . '" fill="none" stroke="#d63638" stroke-width="' . round( $line, 2 ) . '" stroke-dasharray="' . round( 6 * $line, 1 ) . ' ' . round( 4 * $line, 1 ) . '"/>';
		} elseif ( $inset > 0 && 2 * $inset < min( $width, $height ) ) {
			$svg .= '<rect x="' . round( $inset, 1 ) . '" y="' . round( $inset, 1 ) . '" width="' . round( $width - 2 * $inset, 1 ) . '" height="' . round( $height - 2 * $inset, 1 ) . '" fill="none" stroke="#d63638" stroke-width="' . round( $line, 2 ) . '" stroke-dasharray="' . round( 6 * $line, 1 ) . ' ' . round( 4 * $line, 1 ) . '"/>';
		}

		return $svg . '</svg>' . "\n";
	}

	/**
	 * The template as a PNG with the template's dpi; '' without GD.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}|null $shape     Shape; null for the plain outline.
	 * @param float                                                                                                                                                        $width_mm  The model's print width.
	 * @param float                                                                                                                                                        $height_mm The model's print height.
	 * @param bool                                                                                                                                                         $wrap      Whether the print wraps around the edges: outside the outline is printed on the edge.
	 */
	public static function png( ?array $shape, float $width_mm, float $height_mm, bool $wrap = false ): string {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return '';
		}

		$shape              = self::shape_or_plain( $shape );
		[ $width, $height ] = self::pixels( $width_mm, $height_mm );
		$image              = imagecreatetruecolor( $width, $height );

		if ( false === $image ) {
			return '';
		}

		imagealphablending( $image, false );
		imagesavealpha( $image, true );

		$clear = (int) imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		// 35 % black, as in the SVG.
		$shade = (int) imagecolorallocatealpha( $image, 0, 0, 0, 83 );
		// 22 % blue on a case printed around its edges: printed on the edge, not cut away.
		$edge  = $wrap ? (int) imagecolorallocatealpha( $image, 34, 113, 177, 99 ) : $shade;
		$black = (int) imagecolorallocatealpha( $image, 0, 0, 0, 0 );
		$red   = (int) imagecolorallocatealpha( $image, 214, 54, 56, 0 );
		$at    = static function ( array $points ) use ( $width, $height ): array {
			$flat = array();

			foreach ( $points as [ $x, $y ] ) {
				$flat[] = (int) round( $x * ( $width - 1 ) );
				$flat[] = (int) round( $y * ( $height - 1 ) );
			}

			return $flat;
		};
		$line  = max( 1, (int) round( self::LINE * $width / max( 1.0, $width_mm * self::DPI / 25.4 ) ) );

		imagefilledrectangle( $image, 0, 0, $width - 1, $height - 1, $edge );

		if ( count( $shape['outline'] ) >= 3 ) {
			imagefilledpolygon( $image, $at( $shape['outline'] ), $clear );
		}

		imagesetthickness( $image, $line );

		foreach ( $shape['holes'] as $hole ) {
			if ( count( $hole ) >= 3 ) {
				imagefilledpolygon( $image, $at( $hole ), $shade );
				imagepolygon( $image, $at( $hole ), $black );
			}
		}

		if ( count( $shape['outline'] ) >= 3 ) {
			imagepolygon( $image, $at( $shape['outline'] ), $black );
		}

		$inset = (int) round( self::inset( $shape, $width_mm, $width ) );

		if ( isset( $shape['safe_path'] ) ) {
			self::dashed_path( $image, $at( $shape['safe_path'] ), 6 * $line, 4 * $line, $red );
		} elseif ( $inset > 0 && 2 * $inset < min( $width, $height ) ) {
			self::dashed( $image, $inset, $inset, $width - 1 - $inset, $height - 1 - $inset, 6 * $line, 4 * $line, $red );
		}

		ob_start();
		imagepng( $image );
		$bytes = (string) ob_get_clean();

		$dpi = (int) round( $width * 25.4 / max( 1.0, $width_mm ) );

		return PrintFileDpi::with_dpi( $bytes, 'image/png', $dpi );
	}

	/**
	 * The shape, or the plain outline with the standard safe distance.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}|null $shape Shape.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}
	 */
	private static function shape_or_plain( ?array $shape ): array {
		return $shape ?? array(
			'outline' => ModelShapes::plain(),
			'holes'   => array(),
			'safe'    => ModelShapes::SAFE_MM,
		);
	}

	/**
	 * The safe distance in pixels.
	 *
	 * @param array{safe: float, safe_path?: list<array{0: float, 1: float}>} $shape    Shape.
	 * @param float                                                           $width_mm Print width.
	 * @param int                                                             $width    Pixels wide.
	 */
	private static function inset( array $shape, float $width_mm, int $width ): float {
		return $width_mm > 0 ? $shape['safe'] / $width_mm * $width : 0.0;
	}

	/**
	 * A dashed closed path.
	 *
	 * @param \GdImage $image Image.
	 * @param array    $flat  Points as x, y, x, y and so on.
	 * @param int      $dash  Dash length.
	 * @param int      $gap   Gap length.
	 * @param int      $color Colour.
	 *
	 * @phpstan-param list<int> $flat
	 */
	private static function dashed_path( \GdImage $image, array $flat, int $dash, int $gap, int $color ): void {
		$count  = intdiv( count( $flat ), 2 );
		$period = max( 1, $dash + $gap );
		$run    = 0.0;

		for ( $i = 0; $i < $count; $i++ ) {
			$x0     = $flat[ 2 * $i ];
			$y0     = $flat[ 2 * $i + 1 ];
			$x1     = $flat[ ( 2 * $i + 2 ) % ( 2 * $count ) ];
			$y1     = $flat[ ( 2 * $i + 3 ) % ( 2 * $count ) ];
			$length = hypot( $x1 - $x0, $y1 - $y0 );

			for ( $at = 0.0; $at < $length; $at += 1.0 ) {
				if ( fmod( $run + $at, $period ) < $dash ) {
					$to = min( $length, $at + 1.0 );

					imageline( $image, (int) round( $x0 + ( $x1 - $x0 ) * $at / $length ), (int) round( $y0 + ( $y1 - $y0 ) * $at / $length ), (int) round( $x0 + ( $x1 - $x0 ) * $to / $length ), (int) round( $y0 + ( $y1 - $y0 ) * $to / $length ), $color );
				}
			}

			$run += $length;
		}
	}

	/**
	 * A dashed rectangle.
	 *
	 * @param \GdImage $image  Image.
	 * @param int      $left   Left.
	 * @param int      $top    Top.
	 * @param int      $right  Right.
	 * @param int      $bottom Bottom.
	 * @param int      $dash   Dash length.
	 * @param int      $gap    Gap length.
	 * @param int      $color  Colour.
	 */
	private static function dashed( \GdImage $image, int $left, int $top, int $right, int $bottom, int $dash, int $gap, int $color ): void {
		for ( $x = $left; $x < $right; $x += $dash + $gap ) {
			imageline( $image, $x, $top, min( $right, $x + $dash ), $top, $color );
			imageline( $image, $x, $bottom, min( $right, $x + $dash ), $bottom, $color );
		}

		for ( $y = $top; $y < $bottom; $y += $dash + $gap ) {
			imageline( $image, $left, $y, $left, min( $bottom, $y + $dash ), $color );
			imageline( $image, $right, $y, $right, min( $bottom, $y + $dash ), $color );
		}
	}
}
