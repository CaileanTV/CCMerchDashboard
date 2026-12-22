<?php
/**
 * A phone model's shape from a mask of what is printed (phase 84).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use GdImage;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 84 (ADR-146): turns a mask of the print area (a row of "1" for
 * every printed cell and "0" for every other) into a shape: the outline of
 * the largest printed part and the holes inside it (the camera), as
 * simplified lists of points in shares of the print area. Fixed rules, no
 * guessing: the same mask always gives the same shape.
 *
 * The provider's templates (a PNG per model) are read into such a mask by
 * their black lines: the case's outline and the camera's are solid, the
 * safe line is dashed. Outside the outline is not printed, and neither is
 * a part closed by black lines that is mostly grey (the camera; the grey of
 * the bleed inside the outline reaches the open part through the dashes).
 * Red text and the red frame are no lines.
 */
final class ShapeTracer {

	/**
	 * The smallest hole kept, as a share of the print area.
	 */
	public const MIN_HOLE = 0.002;

	/**
	 * The smallest printed part, as a share of the print area.
	 */
	public const MIN_PRINTED = 0.2;

	/**
	 * How far a simplified line may stray, as a share of the longer side.
	 */
	private const TOLERANCE = 0.0025;

	/**
	 * The most cells, as a share of its box, a fitted rounded rectangle may
	 * differ from the part.
	 */
	private const MAX_MISFIT = 0.08;

	/**
	 * The same for a hole. Printify's rectangular islands differ at most 2 %,
	 * those with a flash or an L more than 8 % (51 templates, 2026-12-22):
	 * a small flash must not be swallowed by a rectangle.
	 */
	private const MAX_MISFIT_HOLE = 0.04;

	/**
	 * The steps of each corner's arc.
	 */
	private const ARC_STEPS = 6;

	/**
	 * How far a part's cells are blurred before a soft trace, in cells.
	 */
	private const BLUR = 2.0;

	/**
	 * The cells across a template's mask.
	 */
	public const CELLS = 300;

	/**
	 * The 8 neighbours, starting east and turning towards the top of the
	 * picture (counter-clockwise as seen), as boundary tracing counts them.
	 */
	private const STEPS = array( array( 1, 0 ), array( 1, -1 ), array( 0, -1 ), array( -1, -1 ), array( -1, 0 ), array( -1, 1 ), array( 0, 1 ), array( 1, 1 ) );

	/**
	 * The shape of a mask; null when no part large enough is printed.
	 *
	 * @phpstan-param list<string> $rows
	 *
	 * @param string[] $rows The mask: a string of "0" and "1" per row, all of one length.
	 * @param bool     $fit  Whether the outline may be fitted as a rounded rectangle; false for a cut-out
	 *                       print file that must follow the case's own edge (step 85.4).
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>}|null
	 */
	public static function trace( array $rows, bool $fit = true ): ?array {
		$height = count( $rows );
		$width  = 0 === $height ? 0 : strlen( $rows[0] );

		if ( $width < 3 || $height < 3 ) {
			return null;
		}

		$cells = array();

		foreach ( $rows as $row ) {
			if ( strlen( $row ) !== $width ) {
				return null;
			}

			foreach ( str_split( $row ) as $cell ) {
				$cells[] = '1' === $cell;
			}
		}

		// The largest printed part.
		$labels  = self::components( $cells, $width, $height );
		$largest = self::largest( $labels['sizes'] );

		if ( null === $largest || $labels['sizes'][ $largest ] < self::MIN_PRINTED * $width * $height ) {
			return null;
		}

		$printed = array_map( static fn( int $label ): bool => $label === $largest, $labels['cells'] );
		$outline = self::boundary( $printed, $width, $height );

		// The holes: what is not printed and cannot be reached from the edge without crossing it.
		$outside = self::outside( $printed, $width, $height );
		$closed  = array_map( static fn( bool $in, bool $out ): bool => ! $in && ! $out, $printed, $outside );

		$holes = self::components( $closed, $width, $height );
		$sizes = array_filter( $holes['sizes'], static fn( int $size ): bool => $size >= self::MIN_HOLE * $width * $height );

		arsort( $sizes );

		$found = array();

		foreach ( array_slice( array_keys( $sizes ), 0, ModelShapes::MAX_HOLES ) as $label ) {
			$hole    = array_map( static fn( int $cell ): bool => $cell === $label, $holes['cells'] );
			$found[] = self::rounded( $hole, $width, $height, self::MAX_MISFIT_HOLE ) ?? self::soft( $hole, $width, $height ) ?? self::smooth( self::shares( self::boundary( $hole, $width, $height ), $width, $height ) );
		}

		// Top to bottom, then left to right: the same mask gives the same order.
		usort( $found, static fn( array $a, array $b ): int => array( $a[0][1], $a[0][0] ) <=> array( $b[0][1], $b[0][0] ) );

		// Cases and camera islands are rounded rectangles: one fitted to the cells draws a clean edge, where the
		// traced cells draw steps (the owner's note 2026-12-22). The outline is fitted with its holes filled.
		$filled = array_map( static fn( bool $out ): bool => ! $out, $outside );

		return array(
			'outline' => ( $fit ? self::rounded( $filled, $width, $height, self::MAX_MISFIT, 0.4 ) : null ) ?? self::soft( $filled, $width, $height ) ?? self::smooth( self::shares( $outline, $width, $height ) ),
			'holes'   => $found,
		);
	}

	/**
	 * A part as a rounded rectangle: one radius for all corners, the one that
	 * fits the corners best (see corner_radius());
	 * null when the rectangle differs from the part in more than $misfit of
	 * its cells (then the part is traced).
	 *
	 * @phpstan-param list<bool> $part
	 *
	 * @param bool[] $part   The part's cells.
	 * @param int    $width  Cells across.
	 * @param int    $height Cells down.
	 * @param float  $misfit The most cells that may differ, as a share of the box.
	 * @param float  $edge   A row or column is inside the box when it has at least this share of the fullest one's
	 *                       cells (0: any cell), so a few stray cells or a shadow do not move an edge.
	 * @return list<array{0: float, 1: float}>|null Points as shares, clockwise from the top left.
	 */
	private static function rounded( array $part, int $width, int $height, float $misfit, float $edge = 0.0 ): ?array {
		$rows = array_fill( 0, $height, 0 );
		$cols = array_fill( 0, $width, 0 );

		foreach ( $part as $index => $in ) {
			if ( $in ) {
				++$rows[ intdiv( $index, $width ) ];
				++$cols[ $index % $width ];
			}
		}

		$row_least = max( 1, $edge * max( 0, ...$rows ) );
		$col_least = max( 1, $edge * max( 0, ...$cols ) );
		$inside_y  = array_keys( array_filter( $rows, static fn( int $count ): bool => $count >= $row_least ) );
		$inside_x  = array_keys( array_filter( $cols, static fn( int $count ): bool => $count >= $col_least ) );

		if ( array() === $inside_x || array() === $inside_y ) {
			return null;
		}

		$left   = min( $inside_x );
		$right  = max( $inside_x );
		$top    = min( $inside_y );
		$bottom = max( $inside_y );

		$across = $right - $left + 1;
		$down   = $bottom - $top + 1;

		if ( $across < 3 || $down < 3 ) {
			return null;
		}

		$radius = self::corner_radius( $part, $width, $left, $top, $right, $bottom );
		$radii  = array( $radius, $radius, $radius, $radius );
		$wrong  = 0;

		for ( $y = $top; $y <= $bottom; $y++ ) {
			for ( $x = $left; $x <= $right; $x++ ) {
				$wrong += self::in_rounded( $x + 0.5, $y + 0.5, $left, $top, $right + 1, $bottom + 1, $radii ) === $part[ $y * $width + $x ] ? 0 : 1;
			}
		}

		if ( $wrong > $misfit * $across * $down ) {
			return null;
		}

		$points = array();
		// Top left, top right, bottom right, bottom left: each corner's centre and the angle its arc starts at.
		$corners = array(
			array( $left + $radii[0], $top + $radii[0], $radii[0], 180 ),
			array( $right + 1 - $radii[1], $top + $radii[1], $radii[1], 270 ),
			array( $right + 1 - $radii[3], $bottom + 1 - $radii[3], $radii[3], 0 ),
			array( $left + $radii[2], $bottom + 1 - $radii[2], $radii[2], 90 ),
		);

		foreach ( $corners as [ $cx, $cy, $radius, $start ] ) {
			$steps = $radius < 0.5 ? 0 : self::ARC_STEPS;

			for ( $step = 0; $step <= $steps; $step++ ) {
				$angle    = deg2rad( $start + ( 0 === $steps ? 0 : 90 * $step / $steps ) );
				$points[] = array( round( ( $cx + $radius * cos( $angle ) ) / $width, 4 ), round( ( $cy + $radius * sin( $angle ) ) / $height, 4 ) );
			}
		}

		return $points;
	}

	/**
	 * The one corner radius, in cells, that fits the four corners of a box
	 * best: every whole radius up to half the short side is tried on the
	 * corners' squares only, so a notch or a button along an edge does not
	 * round the corners (stg 2026-12-22: Galaxy S22 Ultra came out round).
	 * The smallest wins a tie.
	 *
	 * @phpstan-param list<bool> $part
	 *
	 * @param bool[] $part   The part's cells.
	 * @param int    $width  Cells across.
	 * @param int    $left   The box's left column.
	 * @param int    $top    Its top row.
	 * @param int    $right  Its right column.
	 * @param int    $bottom Its bottom row.
	 */
	private static function corner_radius( array $part, int $width, int $left, int $top, int $right, int $bottom ): float {
		$misfits = self::corner_misfits( $part, $width, $left, $top, $right, $bottom );
		$best    = 0;
		$fewest  = PHP_INT_MAX;

		foreach ( array_keys( $misfits[0] ) as $radius ) {
			$wrong = $misfits[0][ $radius ] + ( $misfits[1][ $radius ] ?? 0 ) + ( $misfits[2][ $radius ] ?? 0 ) + ( $misfits[3][ $radius ] ?? 0 );

			if ( $wrong < $fewest ) {
				$fewest = $wrong;
				$best   = $radius;
			}
		}

		return (float) $best;
	}

	/**
	 * For each corner of a box and every whole radius up to half its short
	 * side: the cells of the corner's square that a rounded corner of that
	 * radius gets wrong.
	 *
	 * @phpstan-param list<bool> $part
	 *
	 * @param bool[] $part   The part's cells.
	 * @param int    $width  Cells across.
	 * @param int    $left   The box's left column.
	 * @param int    $top    Its top row.
	 * @param int    $right  Its right column.
	 * @param int    $bottom Its bottom row.
	 * @return array{0: array<int, int>, 1: array<int, int>, 2: array<int, int>, 3: array<int, int>} Top left, top right, bottom left, bottom right.
	 */
	private static function corner_misfits( array $part, int $width, int $left, int $top, int $right, int $bottom ): array {
		$most  = intdiv( min( $right - $left, $bottom - $top ) + 1, 2 );
		$cells = array( array(), array(), array(), array() );

		// Each corner cell as its distance in from both edges and whether it is in the part.
		for ( $in_y = 0; $in_y < $most; $in_y++ ) {
			for ( $in_x = 0; $in_x < $most; $in_x++ ) {
				foreach ( array( array( $left + $in_x, $top + $in_y ), array( $right - $in_x, $top + $in_y ), array( $left + $in_x, $bottom - $in_y ), array( $right - $in_x, $bottom - $in_y ) ) as $corner => [ $x, $y ] ) {
					$cells[ $corner ][] = array( $in_x + 0.5, $in_y + 0.5, $part[ $y * $width + $x ] ?? false );
				}
			}
		}

		$misfits = array( array(), array(), array(), array() );

		for ( $radius = 0; $radius <= $most; $radius++ ) {
			foreach ( $cells as $corner => $square ) {
				$wrong = 0;

				foreach ( $square as [ $dx, $dy, $in ] ) {
					$cut    = $dx < $radius && $dy < $radius && ( $radius - $dx ) ** 2 + ( $radius - $dy ) ** 2 > $radius ** 2;
					$wrong += $cut === $in ? 1 : 0;
				}

				$misfits[ $corner ][ $radius ] = $wrong;
			}
		}

		return $misfits;
	}

	/**
	 * A part that is no rounded rectangle, traced softly: its cells are
	 * blurred (Gauss, BLUR cells), read finely (about 360 points across the
	 * longer side, between the cells by their four neighbours) where the
	 * blur is at least a half, and that is traced. Round stays round and
	 * straight stays straight, without the cells' steps or a photo's
	 * noise (the owner's note 2026-12-22: Printify's camera islands are a
	 * lens column with a round flash, or an L, and a plain trace of them
	 * looked shaky). Null for an empty part.
	 *
	 * @phpstan-param list<bool> $part
	 *
	 * @param bool[] $part   The part's cells.
	 * @param int    $width  Cells across.
	 * @param int    $height Cells down.
	 * @return list<array{0: float, 1: float}>|null Points as shares.
	 */
	private static function soft( array $part, int $width, int $height ): ?array {
		$left   = $width;
		$top    = $height;
		$right  = -1;
		$bottom = -1;

		foreach ( $part as $index => $in ) {
			if ( $in ) {
				$left   = min( $left, $index % $width );
				$right  = max( $right, $index % $width );
				$top    = min( $top, intdiv( $index, $width ) );
				$bottom = max( $bottom, intdiv( $index, $width ) );
			}
		}

		if ( $right < 0 ) {
			return null;
		}

		// The part's box with a margin, as numbers, blurred along rows and then columns.
		$reach  = (int) ceil( 3 * self::BLUR );
		$left  -= $reach + 1;
		$top   -= $reach + 1;
		$across = $right + $reach + 2 - $left;
		$down   = $bottom + $reach + 2 - $top;
		$kernel = array();

		for ( $at = -$reach; $at <= $reach; $at++ ) {
			$kernel[ $at ] = exp( -( $at ** 2 ) / ( 2 * self::BLUR ** 2 ) );
		}

		$total  = array_sum( $kernel );
		$values = array();

		for ( $y = 0; $y < $down; $y++ ) {
			for ( $x = 0; $x < $across; $x++ ) {
				$values[] = ( $part[ ( $top + $y ) * $width + $left + $x ] ?? false ) && $left + $x >= 0 && $left + $x < $width ? 1.0 : 0.0;
			}
		}

		foreach ( array( array( $across, $down, 1, $across ), array( $down, $across, $across, 1 ) ) as [ $length, $lines, $step, $next ] ) {
			$blurred = $values;

			for ( $line = 0; $line < $lines; $line++ ) {
				for ( $at = 0; $at < $length; $at++ ) {
					$sum = 0.0;

					foreach ( $kernel as $off => $weight ) {
						$sum += $at + $off >= 0 && $at + $off < $length ? $weight * $values[ $line * $next + ( $at + $off ) * $step ] : 0.0;
					}

					$blurred[ $line * $next + $at * $step ] = $sum / $total;
				}
			}

			$values = $blurred;
		}

		// Read finely: each fine cell from its four nearest cells.
		$fine = max( 2, min( 8, (int) ceil( 360 / max( $across, $down ) ) ) );
		$grid = array();

		for ( $y = 0; $y < $down * $fine; $y++ ) {
			$cell_y = min( $down - 1.0, max( 0.0, ( $y + 0.5 ) / $fine - 0.5 ) );
			$row    = min( $down - 2, (int) $cell_y );
			$share  = $cell_y - $row;

			for ( $x = 0; $x < $across * $fine; $x++ ) {
				$cell_x = min( $across - 1.0, max( 0.0, ( $x + 0.5 ) / $fine - 0.5 ) );
				$column = min( $across - 2, (int) $cell_x );
				$part_x = $cell_x - $column;
				$upper  = $values[ $row * $across + $column ] * ( 1 - $part_x ) + $values[ $row * $across + $column + 1 ] * $part_x;
				$lower  = $values[ ( $row + 1 ) * $across + $column ] * ( 1 - $part_x ) + $values[ ( $row + 1 ) * $across + $column + 1 ] * $part_x;
				$grid[] = $upper * ( 1 - $share ) + $lower * $share >= 0.5;
			}
		}

		$cells = self::boundary( $grid, $across * $fine, $down * $fine );

		if ( count( $cells ) < 3 ) {
			return null;
		}

		$points    = array_map( static fn( array $cell ): array => array( ( $cell[0] + 0.5 ) / $fine, ( $cell[1] + 0.5 ) / $fine ), $cells );
		$tolerance = 0.15;
		$simple    = self::closed( $points, $tolerance );
		$count     = count( $simple );

		while ( $count > ModelShapes::MAX_POINTS ) {
			$tolerance *= 1.5;
			$simple     = self::closed( $points, $tolerance );
			$count      = count( $simple );
		}

		return array_map( static fn( array $point ): array => array( round( ( $left + $point[0] ) / $width, 4 ), round( ( $top + $point[1] ) / $height, 4 ) ), $simple );
	}

	/**
	 * Whether a point lies inside a rounded rectangle.
	 *
	 * @param float                                         $x      Across.
	 * @param float                                         $y      Down.
	 * @param float                                         $left   Left edge.
	 * @param float                                         $top    Top edge.
	 * @param float                                         $right  Right edge.
	 * @param float                                         $bottom Bottom edge.
	 * @param array{0: float, 1: float, 2: float, 3: float} $radii  Top left, top right, bottom left, bottom right.
	 */
	private static function in_rounded( float $x, float $y, float $left, float $top, float $right, float $bottom, array $radii ): bool {
		$corner = ( $x < ( $left + $right ) / 2 ? 0 : 1 ) + ( $y < ( $top + $bottom ) / 2 ? 0 : 2 );
		$radius = $radii[ $corner ];
		$cx     = 0 === $corner % 2 ? $left + $radius : $right - $radius;
		$cy     = $corner < 2 ? $top + $radius : $bottom - $radius;
		$beyond = ( 0 === $corner % 2 ? $x < $cx : $x > $cx ) && ( $corner < 2 ? $y < $cy : $y > $cy );

		return ! $beyond || ( $x - $cx ) ** 2 + ( $y - $cy ) ** 2 <= $radius ** 2;
	}

	/**
	 * A template's mask (the provider's PNG of a model), laid on white and
	 * read at CELLS across.
	 *
	 * @param GdImage $image The template.
	 * @return list<string>
	 */
	public static function template_mask( GdImage $image ): array {
		$width  = imagesx( $image );
		$height = imagesy( $image );
		$across = min( self::CELLS, $width );
		$down   = max( 1, (int) round( $across * $height / max( 1, $width ) ) );
		$flat   = imagecreatetruecolor( $width, $height );
		$small  = imagecreatetruecolor( $across, $down );

		if ( false === $flat || false === $small ) {
			return array();
		}

		imagefill( $flat, 0, 0, (int) imagecolorallocate( $flat, 255, 255, 255 ) );
		imagealphablending( $flat, true );
		imagecopy( $flat, $image, 0, 0, 0, 0, $width, $height );
		imagecopyresampled( $small, $flat, 0, 0, 0, 0, $across, $down, $width, $height );

		$lines = array();
		$grey  = array();

		for ( $y = 0; $y < $down; $y++ ) {
			for ( $x = 0; $x < $across; $x++ ) {
				$color = (int) imagecolorat( $small, $x, $y );
				$rgb   = array( ( $color >> 16 ) & 0xFF, ( $color >> 8 ) & 0xFF, $color & 0xFF );
				$range = max( $rgb ) - min( $rgb );
				$mean  = array_sum( $rgb ) / 3;

				$lines[] = max( $rgb ) < 160 && $range < 60;
				$grey[]  = $range < 25 && $mean >= 120 && $mean <= 235;
			}
		}

		$outside = self::outside( $lines, $across, $down );
		$closed  = array();

		foreach ( $lines as $index => $line ) {
			$closed[] = ! $line && ! $outside[ $index ];
		}

		$parts = self::components( $closed, $across, $down );
		$open  = self::largest( $parts['sizes'] );
		$greys = array();

		foreach ( $parts['cells'] as $index => $label ) {
			$greys[ $label ] = ( $greys[ $label ] ?? 0 ) + ( $grey[ $index ] ? 1 : 0 );
		}

		$rows = array();

		for ( $y = 0; $y < $down; $y++ ) {
			$line = '';

			for ( $x = 0; $x < $across; $x++ ) {
				$index = $y * $across + $x;
				$label = $parts['cells'][ $index ];
				// A closed part other than the open one that is mostly grey: a hole.
				$hole  = 0 !== $label && $label !== $open && 2 * ( $greys[ $label ] ?? 0 ) > $parts['sizes'][ $label ];
				$line .= ! $outside[ $index ] && ! $hole ? '1' : '0';
			}

			$rows[] = $line;
		}

		return $rows;
	}

	/**
	 * The parts of a grid (4 neighbours): a label per cell (0 for none) and
	 * the number of cells per label.
	 *
	 * @phpstan-param list<bool> $cells
	 *
	 * @param bool[] $cells  The grid, row by row: true for a cell of a part.
	 * @param int    $width  Cells across.
	 * @param int    $height Cells down.
	 * @return array{cells: list<int>, sizes: array<int, int>}
	 */
	private static function components( array $cells, int $width, int $height ): array {
		$labels = array_fill( 0, $width * $height, 0 );
		$sizes  = array();
		$next   = 0;

		foreach ( $cells as $start => $cell ) {
			if ( 0 !== $labels[ $start ] || ! $cell ) {
				continue;
			}

			++$next;
			$labels[ $start ] = $next;
			$stack            = array( $start );
			$count            = 0;

			while ( array() !== $stack ) {
				$index = (int) array_pop( $stack );
				$x     = $index % $width;
				++$count;

				foreach ( array( 0 === $x ? -1 : $index - 1, $width - 1 === $x ? -1 : $index + 1, $index - $width, $index + $width ) as $near ) {
					if ( $near >= 0 && $near < $width * $height && 0 === $labels[ $near ] && $cells[ $near ] ) {
						$labels[ $near ] = $next;
						$stack[]         = $near;
					}
				}
			}

			$sizes[ $next ] = $count;
		}

		return array(
			'cells' => $labels,
			'sizes' => $sizes,
		);
	}

	/**
	 * The label of the most cells; null for none.
	 *
	 * @param array<int, int> $sizes Cells per label.
	 */
	private static function largest( array $sizes ): ?int {
		if ( array() === $sizes ) {
			return null;
		}

		arsort( $sizes );

		return (int) array_key_first( $sizes );
	}

	/**
	 * The cells not in a part that the edge reaches (4 neighbours).
	 *
	 * @phpstan-param list<bool> $part
	 *
	 * @param bool[] $part   The part, row by row.
	 * @param int    $width  Cells across.
	 * @param int    $height Cells down.
	 * @return list<bool>
	 */
	private static function outside( array $part, int $width, int $height ): array {
		$seen  = array_fill( 0, $width * $height, false );
		$stack = array();

		for ( $x = 0; $x < $width; $x++ ) {
			$stack[] = $x;
			$stack[] = ( $height - 1 ) * $width + $x;
		}

		for ( $y = 0; $y < $height; $y++ ) {
			$stack[] = $y * $width;
			$stack[] = $y * $width + $width - 1;
		}

		while ( array() !== $stack ) {
			$index = (int) array_pop( $stack );

			if ( $seen[ $index ] || $part[ $index ] ) {
				continue;
			}

			$seen[ $index ] = true;
			$x              = $index % $width;
			$y              = intdiv( $index, $width );

			foreach ( array( array( $x - 1, $y ), array( $x + 1, $y ), array( $x, $y - 1 ), array( $x, $y + 1 ) ) as [ $nx, $ny ] ) {
				if ( $nx >= 0 && $ny >= 0 && $nx < $width && $ny < $height ) {
					$stack[] = $ny * $width + $nx;
				}
			}
		}

		return $seen;
	}

	/**
	 * The outer boundary of a part (Moore's neighbours, Jacob's stop): its
	 * edge cells in order.
	 *
	 * @phpstan-param list<bool> $part
	 *
	 * @param bool[] $part   The part, row by row.
	 * @param int    $width  Cells across.
	 * @param int    $height Cells down.
	 * @return list<array{0: int, 1: int}>
	 */
	private static function boundary( array $part, int $width, int $height ): array {
		$first = array_search( true, $part, true );

		if ( false === $first ) {
			return array();
		}

		$start  = array( $first % $width, intdiv( $first, $width ) );
		$in     = static fn( int $x, int $y ): bool => $x >= 0 && $y >= 0 && $x < $width && $y < $height && $part[ $y * $width + $x ];
		$points = array( $start );
		$at     = $start;
		$dir    = 7;
		$limit  = 4 * $width * $height + 8;

		for ( $step = 0; $step < $limit; $step++ ) {
			$from  = 0 === $dir % 2 ? ( $dir + 7 ) % 8 : ( $dir + 6 ) % 8;
			$moved = false;

			for ( $turn = 0; $turn < 8; $turn++ ) {
				$try = ( $from + $turn ) % 8;
				$nx  = $at[0] + self::STEPS[ $try ][0];
				$ny  = $at[1] + self::STEPS[ $try ][1];

				if ( $in( $nx, $ny ) ) {
					$at    = array( $nx, $ny );
					$dir   = $try;
					$moved = true;
					break;
				}
			}

			if ( ! $moved ) {
				return $points;
			}

			$count = count( $points );

			// Back at the second cell having just left the first: round once.
			if ( $count >= 2 && $at === $points[1] && $points[ $count - 1 ] === $points[0] ) {
				array_pop( $points );

				return $points;
			}

			$points[] = $at;
		}

		return $points;
	}

	/**
	 * A traced polygon with its corners cut twice (Chaikin), so a shape that
	 * is no rounded rectangle, like Galaxy S24 Ultra's L-shaped camera
	 * island, gets soft corners and not the cells' steps; at most
	 * MAX_POINTS points.
	 *
	 * @phpstan-param list<array{0: float, 1: float}> $points
	 *
	 * @param array<array{0: float, 1: float}> $points Points as shares, in order.
	 * @return list<array{0: float, 1: float}>
	 */
	private static function smooth( array $points ): array {
		$count = count( $points );

		for ( $round = 0; $round < 2 && $count >= 3 && 2 * $count <= ModelShapes::MAX_POINTS; $round++ ) {
			$smooth = array();

			foreach ( $points as $index => [ $x, $y ] ) {
				[ $next_x, $next_y ] = $points[ ( $index + 1 ) % $count ];

				$smooth[] = array( round( 0.75 * $x + 0.25 * $next_x, 4 ), round( 0.75 * $y + 0.25 * $next_y, 4 ) );
				$smooth[] = array( round( 0.25 * $x + 0.75 * $next_x, 4 ), round( 0.25 * $y + 0.75 * $next_y, 4 ) );
			}

			$points = $smooth;
			$count  = count( $points );
		}

		return $points;
	}

	/**
	 * Cells as shares of the grid, simplified to at most MAX_POINTS points.
	 *
	 * @phpstan-param list<array{0: int, 1: int}> $cells
	 *
	 * @param array<array{0: int, 1: int}> $cells  Cells in order.
	 * @param int                          $width  Cells across.
	 * @param int                          $height Cells down.
	 * @return list<array{0: float, 1: float}>
	 */
	private static function shares( array $cells, int $width, int $height ): array {
		$points = array_map( static fn( array $cell ): array => array( (float) $cell[0], (float) $cell[1] ), $cells );
		// At least a cell: a smaller tolerance keeps every step of the cells.
		$tolerance = max( 1.0, self::TOLERANCE * max( $width, $height ) );
		$simple    = self::closed( $points, $tolerance );

		$count = count( $simple );

		while ( $count > ModelShapes::MAX_POINTS ) {
			$tolerance *= 1.5;
			$simple     = self::closed( $points, $tolerance );
			$count      = count( $simple );
		}

		return array_map( static fn( array $point ): array => array( round( ( $point[0] + 0.5 ) / $width, 4 ), round( ( $point[1] + 0.5 ) / $height, 4 ) ), $simple );
	}

	/**
	 * A closed line simplified (Douglas and Peucker), cut at its first point
	 * and the point furthest from it.
	 *
	 * @phpstan-param list<array{0: float, 1: float}> $points
	 *
	 * @param array<array{0: float, 1: float}> $points    Points.
	 * @param float                            $tolerance How far it may stray.
	 * @return list<array{0: float, 1: float}>
	 */
	public static function closed( array $points, float $tolerance ): array {
		$count = count( $points );

		if ( $count <= 3 ) {
			return $points;
		}

		$far  = 0;
		$best = -1.0;

		foreach ( $points as $index => $point ) {
			$distance = ( $point[0] - $points[0][0] ) ** 2 + ( $point[1] - $points[0][1] ) ** 2;

			if ( $distance > $best ) {
				$best = $distance;
				$far  = $index;
			}
		}

		$first  = self::open( array_slice( $points, 0, $far + 1 ), $tolerance );
		$second = self::open( array_merge( array_slice( $points, $far ), array( $points[0] ) ), $tolerance );

		return array_merge( $first, array_slice( $second, 1, -1 ) );
	}

	/**
	 * An open line simplified (Douglas and Peucker), its ends kept.
	 *
	 * @phpstan-param list<array{0: float, 1: float}> $points
	 *
	 * @param array<array{0: float, 1: float}> $points    Points.
	 * @param float                            $tolerance How far it may stray.
	 * @return list<array{0: float, 1: float}>
	 */
	private static function open( array $points, float $tolerance ): array {
		$count = count( $points );

		if ( $count <= 2 ) {
			return $points;
		}

		$keep               = array_fill( 0, $count, false );
		$keep[0]            = true;
		$keep[ $count - 1 ] = true;
		$stack              = array( array( 0, $count - 1 ) );

		while ( array() !== $stack ) {
			[ $from, $to ] = array_pop( $stack );

			$far  = -1;
			$best = $tolerance;

			for ( $index = $from + 1; $index < $to; $index++ ) {
				$distance = self::distance( $points[ $index ], $points[ $from ], $points[ $to ] );

				if ( $distance > $best ) {
					$best = $distance;
					$far  = $index;
				}
			}

			if ( $far > 0 ) {
				$keep[ $far ] = true;
				$stack[]      = array( $from, $far );
				$stack[]      = array( $far, $to );
			}
		}

		$kept = array();

		foreach ( $points as $index => $point ) {
			if ( $keep[ $index ] ) {
				$kept[] = $point;
			}
		}

		return $kept;
	}

	/**
	 * A point's distance from the line through two others (from the first
	 * when they are one).
	 *
	 * @param array{0: float, 1: float} $point The point.
	 * @param array{0: float, 1: float} $a     The line's first point.
	 * @param array{0: float, 1: float} $b     The line's last point.
	 */
	private static function distance( array $point, array $a, array $b ): float {
		$dx     = $b[0] - $a[0];
		$dy     = $b[1] - $a[1];
		$length = sqrt( $dx * $dx + $dy * $dy );

		if ( $length < 1e-9 ) {
			return sqrt( ( $point[0] - $a[0] ) ** 2 + ( $point[1] - $a[1] ) ** 2 );
		}

		return abs( $dy * $point[0] - $dx * $point[1] + $b[0] * $a[1] - $b[1] * $a[0] ) / $length;
	}
}
