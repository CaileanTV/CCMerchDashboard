<?php
/**
 * A phone model's shape measured on the provider's straight-on photo (phase 84).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use GdImage;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 84 (ADR-146), without any AI: a measuring pattern is printed on the
 * model at the provider (green, a black line every 10 % and magenta lines
 * through the middle), and the provider's straight-on photo ("front") of it
 * is read with fixed rules:
 *
 * - the magenta line and the black lines in the profiles of a band of the
 *   photo give where the print area lies and how large it is, per axis
 *   (least squares; lines that stray are dropped, at most until MIN_LINES
 *   are left);
 * - a print area's cell is printed where the photo is green there;
 * - ShapeTracer turns that mask into the shape.
 *
 * A measurement counts only when every check holds (enough lines, little
 * straying, the same scale across and down, a sound share printed and a
 * hole in the top half); else the model is "unsure" and keeps its shape.
 */
final class ShapeMeasure {

	/**
	 * The fewest lines found per axis.
	 */
	public const MIN_LINES = 5;

	/**
	 * The most a line may stray from the fit, in photo pixels.
	 */
	public const MAX_STRAY = 1.5;

	/**
	 * Or, when more, this share of the spacing of the lines: down a phone
	 * the lines are about twice as far apart as across (stg 2026-12-22:
	 * iPhone 17 Pro strayed 1.6 px of about 100 px). A line given the wrong
	 * tenth is off by at least a fifth of the spacing.
	 */
	public const MAX_STRAY_SHARE = 0.03;

	/**
	 * The most the scales across and down may differ.
	 */
	public const MAX_SKEW = 0.02;

	/**
	 * The same for the back in a "front-and-side" photo, which is turned a
	 * little (stg 2026-12-22: iPhone 11 Pro Max 3.3 %, iPhone 14 2.8 %,
	 * iPhone 14 Pro 5.0 %). Each axis is read from its own lines, so a
	 * turned back still gives the right shape; straying catches a bent one.
	 */
	public const MAX_SKEW_SIDE = 0.06;

	/**
	 * The share of the print area that must be printed: at least and at most.
	 */
	public const MIN_SHOWN = 0.35;

	public const MAX_SHOWN = 0.8;

	/**
	 * The smallest hole kept, as a share of the outline's box. A button or
	 * a port seen along the case's edge is a thin strip that is not printed
	 * on (stg 2026-12-22: Galaxy S22 Ultra got six such "holes"); the
	 * smallest camera hole in Printify's 51 templates is 2.8 %.
	 */
	public const MIN_HOLE = 0.01;

	/**
	 * The cells across a mask.
	 */
	public const CELLS = 160;

	/**
	 * The longest side of a pattern sent to the provider.
	 */
	public const PATTERN_PIXELS = 2400;

	/**
	 * A measuring pattern of a print area's shape as a PNG; null without GD.
	 *
	 * @param int $width  The print area's width in pixels.
	 * @param int $height Its height.
	 */
	public static function pattern( int $width, int $height ): ?string {
		$factor = min( 1.0, self::PATTERN_PIXELS / max( 1, $width, $height ) );
		$across = max( 20, (int) round( $width * $factor ) );
		$down   = max( 20, (int) round( $height * $factor ) );
		$image  = function_exists( 'imagecreate' ) ? imagecreate( $across, $down ) : false;

		if ( false === $image ) {
			return null;
		}

		// A palette image: a few colours, a small file.
		imagecolorallocate( $image, 0, 210, 60 );

		$black   = (int) imagecolorallocate( $image, 0, 0, 0 );
		$magenta = (int) imagecolorallocate( $image, 230, 0, 200 );
		$line    = max( 2, (int) round( 0.0028 * max( $across, $down ) ) );

		for ( $tenth = 1; $tenth < 10; $tenth++ ) {
			$color = 5 === $tenth ? $magenta : $black;
			$x     = (int) round( $across * $tenth / 10 - $line / 2 );
			$y     = (int) round( $down * $tenth / 10 - $line / 2 );

			imagefilledrectangle( $image, $x, 0, $x + $line - 1, $down - 1, $color );
			imagefilledrectangle( $image, 0, $y, $across - 1, $y + $line - 1, $color );
		}

		ob_start();
		imagepng( $image, null, 9 );

		$png = (string) ob_get_clean();

		return '' === $png ? null : $png;
	}

	/**
	 * The part of a photo with the widest object: the case seen from the
	 * back in Printify's "front-and-side" photo of older models, which has
	 * the case straight on at the left and its edge at the right (the probe
	 * 2026-12-22: no "front" photo before Galaxy S24, Pixel 8 and iPhone 16).
	 * The photo as it is when there is no object.
	 *
	 * @param GdImage $photo The photo on a white ground.
	 */
	public static function widest( GdImage $photo ): GdImage {
		$width  = imagesx( $photo );
		$height = imagesy( $photo );
		$least  = max( 2, (int) ( $height * 0.01 ) );
		$best   = null;
		$start  = null;

		for ( $x = 0; $x <= $width; $x++ ) {
			$count = 0;

			for ( $y = 0; $x < $width && $y < $height; $y += 2 ) {
				$rgb    = imagecolorat( $photo, $x, $y );
				$count += min( ( $rgb >> 16 ) & 0xFF, ( $rgb >> 8 ) & 0xFF, $rgb & 0xFF ) < 230 ? 1 : 0;
			}

			if ( $count >= $least / 2 ) {
				$start ??= $x;
			} elseif ( null !== $start ) {
				if ( null === $best || $x - $start > $best[1] - $best[0] ) {
					$best = array( $start, $x );
				}

				$start = null;
			}
		}

		if ( null === $best ) {
			return $photo;
		}

		$left = max( 0, $best[0] - 4 );
		$crop = imagecrop(
			$photo,
			array(
				'x'      => $left,
				'y'      => 0,
				'width'  => min( $width, $best[1] + 4 ) - $left,
				'height' => $height,
			)
		);

		return false === $crop ? $photo : $crop;
	}

	/**
	 * Reads a straight-on photo of the pattern on a model.
	 *
	 * @param GdImage $photo     The photo.
	 * @param float   $aspect    The model's print area, width by height.
	 * @param float   $most_skew The most the scales may differ (MAX_SKEW, or MAX_SKEW_SIDE for a turned photo).
	 * @return array{ok: bool, reason: string, checks: array{lines_x: int, lines_y: int, stray: float, skew: float, shown: float, holes: int, most_skew: float, most_stray: float}, shape: array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>}|null}
	 */
	public static function read( GdImage $photo, float $aspect, float $most_skew = self::MAX_SKEW ): array {
		$width  = imagesx( $photo );
		$height = imagesy( $photo );
		$checks = array(
			'lines_x'    => 0,
			'lines_y'    => 0,
			'stray'      => 0.0,
			'skew'       => 0.0,
			'shown'      => 0.0,
			'holes'      => 0,
			'most_skew'  => $most_skew,
			'most_stray' => self::MAX_STRAY,
		);

		// Across: the columns of a band below the camera.
		$dark    = array_fill( 0, $width, 0 );
		$magenta = array_fill( 0, $width, 0 );
		$top     = (int) ( $height * 0.5 );
		$bottom  = (int) ( $height * 0.85 );

		for ( $x = 0; $x < $width; $x++ ) {
			for ( $y = $top; $y < $bottom; $y += 2 ) {
				$kind = self::kind( $photo, $x, $y );

				$dark[ $x ]    += 'dark' === $kind ? 1 : 0;
				$magenta[ $x ] += 'magenta' === $kind ? 1 : 0;
			}
		}

		$band   = max( 1, ( $bottom - $top ) / 2 );
		$across = self::fit( self::peaks( $magenta, $band * 0.6, 8 ), self::peaks( $dark, $band * 0.6, 6 ), self::peaks( $dark, $band * 0.9, 6 ), $width );

		if ( null === $across ) {
			return self::unsure( $checks );
		}

		// Down: the rows of a band right of the middle, between the lines.
		$dark    = array_fill( 0, $height, 0 );
		$magenta = array_fill( 0, $height, 0 );
		$left    = max( 0, (int) ( $across['centre'] + 0.3 * $across['step'] ) );
		$right   = min( $width, (int) ( $across['centre'] + 2.7 * $across['step'] ) );

		for ( $y = 0; $y < $height; $y++ ) {
			for ( $x = $left; $x < $right; $x++ ) {
				$kind = self::kind( $photo, $x, $y );

				$dark[ $y ]    += 'dark' === $kind ? 1 : 0;
				$magenta[ $y ] += 'magenta' === $kind ? 1 : 0;
			}
		}

		$band = max( 1, $right - $left );
		$down = self::fit( self::peaks( $magenta, $band * 0.6, 8 ), self::peaks( $dark, $band * 0.6, 6 ), self::peaks( $dark, $band * 0.9, 6 ), $height );

		if ( null === $down ) {
			$checks['lines_x'] = $across['lines'];

			return self::unsure( $checks );
		}

		// The print area's pixels per photo pixel, across and down, must agree: a straight-on photo.
		$per_x = $aspect / ( 10 * $across['step'] );
		$per_y = 1 / ( 10 * $down['step'] );

		$checks['lines_x'] = $across['lines'];
		$checks['lines_y'] = $down['lines'];
		// The axis that strays most for its spacing is the one shown.
		$worse = $across['stray'] * $down['most'] >= $down['stray'] * $across['most'] ? $across : $down;

		$checks['stray']      = round( $worse['stray'], 2 );
		$checks['most_stray'] = round( $worse['most'], 2 );
		$checks['skew']       = round( abs( $per_x / $per_y - 1 ), 4 );

		$mask  = self::mask( $photo, $across, $down, $aspect );
		$shown = substr_count( implode( '', $mask ), '1' ) / max( 1, strlen( implode( '', $mask ) ) );
		$shape = self::without_specks( ShapeTracer::trace( $mask ) );

		$checks['shown'] = round( $shown, 3 );
		$checks['holes'] = null === $shape ? 0 : count( array_filter( $shape['holes'], static fn( array $hole ): bool => self::middle( $hole )[1] < 0.5 ) );

		$ok = min( $across['lines'], $down['lines'] ) >= self::MIN_LINES
			&& $across['stray'] <= $across['most'] && $down['stray'] <= $down['most']
			&& $checks['skew'] <= $most_skew
			&& $shown >= self::MIN_SHOWN && $shown <= self::MAX_SHOWN
			&& null !== $shape && $checks['holes'] > 0;

		return array(
			'ok'     => $ok,
			'reason' => $ok ? '' : ModelShapes::UNSURE,
			'checks' => $checks,
			'shape'  => $ok ? $shape : null,
		);
	}

	/**
	 * An unsure measurement.
	 *
	 * @param array{lines_x: int, lines_y: int, stray: float, skew: float, shown: float, holes: int, most_skew: float, most_stray: float} $checks What was found.
	 * @return array{ok: bool, reason: string, checks: array{lines_x: int, lines_y: int, stray: float, skew: float, shown: float, holes: int, most_skew: float, most_stray: float}, shape: null}
	 */
	private static function unsure( array $checks ): array {
		return array(
			'ok'     => false,
			'reason' => ModelShapes::UNSURE,
			'checks' => $checks,
			'shape'  => null,
		);
	}

	/**
	 * A photo pixel's kind: `dark` (a line), `magenta`, `green` (the
	 * print) or `other`.
	 *
	 * @param GdImage $photo The photo.
	 * @param int     $x     Across.
	 * @param int     $y     Down.
	 */
	private static function kind( GdImage $photo, int $x, int $y ): string {
		$color = (int) imagecolorat( $photo, $x, $y );
		$red   = ( $color >> 16 ) & 0xFF;
		$green = ( $color >> 8 ) & 0xFF;
		$blue  = $color & 0xFF;

		return match ( true ) {
			$red + $green + $blue < 240 => 'dark',
			$red > 140 && $blue > 110 && $green < 120 => 'magenta',
			$green > $red + 50 && $green > $blue + 50 => 'green',
			default => 'other',
		};
	}

	/**
	 * The middles of the runs of a profile at least as high as a level and
	 * at most so wide.
	 *
	 * @param array<int, int> $profile Counts by position.
	 * @param float           $level   The least count.
	 * @param int             $widest  The widest run.
	 * @return list<float>
	 */
	private static function peaks( array $profile, float $level, int $widest ): array {
		$peaks = array();
		$start = null;

		foreach ( $profile as $at => $count ) {
			if ( $count >= $level ) {
				$start ??= $at;
			} elseif ( null !== $start ) {
				if ( $at - $start <= $widest ) {
					$peaks[] = ( $start + $at - 1 ) / 2;
				}

				$start = null;
			}
		}

		return $peaks;
	}

	/**
	 * The lines of one axis: where the middle is and how far apart the
	 * tenths are, from the magenta line and the black lines. The spacing is
	 * the one that explains the most strong lines, measured from the magenta
	 * line or between neighbours; lines (the magenta one too) that stray more
	 * than MAX_STRAY (or MAX_STRAY_SHARE of the spacing) are dropped while
	 * more than MIN_LINES are left.
	 *
	 * @phpstan-param list<float> $anchors
	 * @phpstan-param list<float> $peaks
	 * @phpstan-param list<float> $strong
	 *
	 * @param float[] $anchors The magenta lines.
	 * @param float[] $peaks   The black lines.
	 * @param float[] $strong  The black lines across the whole band.
	 * @param int     $size    The photo's pixels on the axis.
	 * @return array{centre: float, step: float, lines: int, stray: float, most: float}|null
	 */
	private static function fit( array $anchors, array $peaks, array $strong, int $size ): ?array {
		if ( 1 !== count( $anchors ) ) {
			return null;
		}

		$anchor = $anchors[0];
		$best   = null;
		$steps  = array_map( static fn( float $peak ): float => abs( $peak - $anchor ), $strong );

		// Also the spacing of neighbouring lines, in case the magenta line itself strays.
		$count = count( $strong );

		for ( $index = 1; $index < $count; $index++ ) {
			$steps[] = $strong[ $index ] - $strong[ $index - 1 ];
		}

		foreach ( $steps as $step ) {

			if ( $step < 5 || $step > $size / 4 ) {
				continue;
			}

			$pairs = self::pairs( $anchor, $step, $peaks );

			if ( null === $best || count( $pairs ) > count( $best ) ) {
				$best = $pairs;
			}
		}

		if ( null === $best || count( $best ) < 3 ) {
			return null;
		}

		do {
			$line  = self::line( $best );
			$worst = null;
			$stray = 0.0;

			foreach ( $best as $index => [ $k, $at ] ) {
				$off = abs( $line[0] + $line[1] * $k - $at );

				if ( $off > $stray ) {
					$stray = $off;
					$worst = $index;
				}
			}

			// The magenta line may go too: it only numbers the lines (stg 2026-12-22, iPhone 17 Pro strayed 2.5 px on it).
			$most  = max( self::MAX_STRAY, self::MAX_STRAY_SHARE * abs( $line[1] ) );
			$again = $stray > $most && count( $best ) > self::MIN_LINES && null !== $worst;

			if ( $again ) {
				unset( $best[ $worst ] );
				$best = array_values( $best );
			}
		} while ( $again );

		return array(
			'centre' => $line[0],
			'step'   => $line[1],
			'lines'  => count( $best ),
			'stray'  => $stray,
			'most'   => $most,
		);
	}

	/**
	 * The lines that fit a spacing: the tenth (-5 to 5) and where its line
	 * is, the magenta one as 0.
	 *
	 * @phpstan-param list<float> $peaks
	 *
	 * @param float   $anchor The magenta line.
	 * @param float   $step   The spacing.
	 * @param float[] $peaks  The black lines.
	 * @return list<array{0: int, 1: float}>
	 */
	private static function pairs( float $anchor, float $step, array $peaks ): array {
		$pairs = array( array( 0, $anchor ) );

		for ( $k = -5; $k <= 5; $k++ ) {
			if ( 0 === $k ) {
				continue;
			}

			$want  = $anchor + $k * $step;
			$found = null;

			foreach ( $peaks as $peak ) {
				if ( abs( $peak - $want ) < 0.2 * $step && ( null === $found || abs( $peak - $want ) < abs( $found - $want ) ) ) {
					$found = $peak;
				}
			}

			if ( null !== $found ) {
				$pairs[] = array( $k, $found );
			}
		}

		return $pairs;
	}

	/**
	 * The least squares line through the tenths: where 0 is and the step.
	 *
	 * @phpstan-param list<array{0: int, 1: float}> $pairs
	 *
	 * @param array<array{0: int, 1: float}> $pairs Tenth and position.
	 * @return array{0: float, 1: float}
	 */
	private static function line( array $pairs ): array {
		$n   = count( $pairs );
		$sk  = 0.0;
		$sp  = 0.0;
		$skk = 0.0;
		$skp = 0.0;

		foreach ( $pairs as [ $k, $p ] ) {
			$sk  += $k;
			$sp  += $p;
			$skk += $k * $k;
			$skp += $k * $p;
		}

		$under = $n * $skk - $sk * $sk;
		$slope = abs( $under ) < 1e-9 ? 0.0 : ( $n * $skp - $sk * $sp ) / $under;

		return array( ( $sp - $slope * $sk ) / $n, $slope );
	}

	/**
	 * The mask of the print area: a cell is printed when the photo is green
	 * within 3 pixels of where it lies.
	 *
	 * @param GdImage                                                                  $photo  The photo.
	 * @param array{centre: float, step: float, lines: int, stray: float, most: float} $across The lines across.
	 * @param array{centre: float, step: float, lines: int, stray: float, most: float} $down   The lines down.
	 * @param float                                                                    $aspect The model's print area, width by height.
	 * @return list<string>
	 */
	private static function mask( GdImage $photo, array $across, array $down, float $aspect ): array {
		$width   = imagesx( $photo );
		$height  = imagesy( $photo );
		$columns = self::CELLS;
		$rows    = max( 1, (int) round( $columns / max( 0.05, $aspect ) ) );
		$mask    = array();

		for ( $row = 0; $row < $rows; $row++ ) {
			$line = '';

			for ( $column = 0; $column < $columns; $column++ ) {
				$x     = (int) round( $across['centre'] + $across['step'] * ( ( $column + 0.5 ) / $columns * 10 - 5 ) );
				$y     = (int) round( $down['centre'] + $down['step'] * ( ( $row + 0.5 ) / $rows * 10 - 5 ) );
				$green = false;

				for ( $dy = -3; $dy <= 3 && ! $green; $dy += 3 ) {
					for ( $dx = -3; $dx <= 3 && ! $green; $dx += 3 ) {
						$green = $x + $dx >= 0 && $y + $dy >= 0 && $x + $dx < $width && $y + $dy < $height && 'green' === self::kind( $photo, $x + $dx, $y + $dy );
					}
				}

				$line .= $green ? '1' : '0';
			}

			$mask[] = $line;
		}

		return $mask;
	}

	/**
	 * A shape without holes smaller than MIN_HOLE.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>}|null $shape The traced shape.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>}|null
	 */
	private static function without_specks( ?array $shape ): ?array {
		if ( null === $shape ) {
			return null;
		}

		// The outline's box, in shares (every point lies within 0 and 1).
		$box = ( max( 0.0, ...array_column( $shape['outline'], 0 ) ) - min( 1.0, ...array_column( $shape['outline'], 0 ) ) )
			* ( max( 0.0, ...array_column( $shape['outline'], 1 ) ) - min( 1.0, ...array_column( $shape['outline'], 1 ) ) );

		$shape['holes'] = array_values( array_filter( $shape['holes'], static fn( array $hole ): bool => self::area( $hole ) >= self::MIN_HOLE * $box ) );

		return $shape;
	}

	/**
	 * A polygon's area (shoelace).
	 *
	 * @param array<array{0: float, 1: float}> $points Points in order.
	 */
	private static function area( array $points ): float {
		$points = array_values( $points );
		$count  = count( $points );
		$twice  = 0.0;

		foreach ( $points as $index => [ $x, $y ] ) {
			[ $next_x, $next_y ] = $points[ ( $index + 1 ) % $count ];

			$twice += $x * $next_y - $next_x * $y;
		}

		return abs( $twice ) / 2;
	}

	/**
	 * The middle of a list of points.
	 *
	 * @param array<array{0: float, 1: float}> $points Points.
	 * @return array{0: float, 1: float}
	 */
	public static function middle( array $points ): array {
		$count = max( 1, count( $points ) );

		return array( array_sum( array_column( $points, 0 ) ) / $count, array_sum( array_column( $points, 1 ) ) / $count );
	}
}
