<?php
/**
 * The shape of each phone model of a model side (phase 84).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Bases;

use MerchBoard\Core\Database\DatabaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 84 (ADR-146): what a model's case looks like on its print area,
 * drawn by us without any text: the outline, the holes (the camera) and the
 * safe distance from the edge (or the provider's safe area as a path,
 * `safe_path`, step 85.4, ADR-148). Stored per size in the provider data
 * (`model_shapes`) as shares of the model's print area, so it is drawn at
 * any size. A shape comes from the administrator's editor (`manual`), a
 * measurement of the provider's straight-on photo (`measured`) or the
 * provider's template ZIP (`template`). Creators see only approved shapes
 * (or the administrator's own); any other model shows a plain outline.
 * Automatic sources never replace a manual or approved shape.
 *
 * Why a model has none is kept per size (`model_shape_notes`): the
 * measurement was unsure, the provider has no straight-on photo of it, or
 * it failed.
 */
final class ModelShapes {

	public const MANUAL = 'manual';

	public const MEASURED = 'measured';

	public const TEMPLATE = 'template';

	public const SOURCES = array( self::MANUAL, self::MEASURED, self::TEMPLATE );

	/**
	 * A note: the measurement's checks failed.
	 */
	public const UNSURE = 'unsure';

	/**
	 * A note: the provider has no straight-on photo of the model.
	 */
	public const NO_FRONT = 'no_front';

	/**
	 * A note: the measurement could not be made (the provider failed).
	 */
	public const FAILED = 'failed';

	public const NOTES = array( self::UNSURE, self::NO_FRONT, self::FAILED );

	/**
	 * The most points of an outline or a hole.
	 */
	public const MAX_POINTS = 240;

	/**
	 * The most holes of a shape.
	 */
	public const MAX_HOLES = 8;

	/**
	 * The safe distance from the edge in mm when nothing else is known (as
	 * in the provider's templates).
	 */
	public const SAFE_MM = 3.0;

	/**
	 * The largest safe distance in mm.
	 */
	public const MAX_SAFE_MM = 15.0;

	/**
	 * A shape as stored; null when it is not one.
	 *
	 * @param mixed $value Input.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}|null
	 */
	public static function parse( mixed $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}

		$outline = self::points( $value['outline'] ?? null );
		$holes   = array();
		$safe    = $value['safe'] ?? self::SAFE_MM;
		$source  = $value['source'] ?? null;

		if ( null === $outline || ! in_array( $source, self::SOURCES, true ) || ( ! is_int( $safe ) && ! is_float( $safe ) ) || $safe < 0 || $safe > self::MAX_SAFE_MM ) {
			return null;
		}

		foreach ( is_array( $value['holes'] ?? null ) ? array_slice( $value['holes'], 0, self::MAX_HOLES ) : array() as $hole ) {
			$points = self::points( $hole );

			if ( null !== $points ) {
				$holes[] = $points;
			}
		}

		$shape = array(
			'outline'  => $outline,
			'holes'    => $holes,
			'safe'     => round( (float) $safe, 2 ),
			'source'   => $source,
			'approved' => self::MANUAL === $source || true === ( $value['approved'] ?? false ),
			'at'       => is_int( $value['at'] ?? null ) && $value['at'] > 0 ? $value['at'] : 0,
		);
		// Step 85.4 (ADR-148 point 9): the provider's safe area as a path, used instead of the distance.
		$safe_path = isset( $value['safe_path'] ) ? self::points( $value['safe_path'] ) : null;

		if ( null !== $safe_path ) {
			$shape['safe_path'] = $safe_path;
		}

		return $shape;
	}

	/**
	 * A list of points as shares; null with fewer than 3 or a point far
	 * outside.
	 *
	 * @param mixed $value Input.
	 * @return list<array{0: float, 1: float}>|null
	 */
	private static function points( mixed $value ): ?array {
		if ( ! is_array( $value ) || count( $value ) < 3 || count( $value ) > self::MAX_POINTS ) {
			return null;
		}

		$points = array();

		foreach ( $value as $point ) {
			$x = is_array( $point ) ? ( $point[0] ?? null ) : null;
			$y = is_array( $point ) ? ( $point[1] ?? null ) : null;

			if ( ( ! is_int( $x ) && ! is_float( $x ) ) || ( ! is_int( $y ) && ! is_float( $y ) ) || $x < -0.05 || $x > 1.05 || $y < -0.05 || $y > 1.05 ) {
				return null;
			}

			$points[] = array( round( (float) $x, 4 ), round( (float) $y, 4 ) );
		}

		return $points;
	}

	/**
	 * Stored shapes by size, the unsound ones left out.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}>
	 */
	public static function map( array $value ): array {
		$shapes = array();

		foreach ( $value as $size => $shape ) {
			$shape = self::parse( $shape );

			if ( null !== $shape && '' !== (string) $size && mb_strlen( (string) $size ) <= BaseProduct::MAX_SIZE_LENGTH ) {
				$shapes[ (string) $size ] = $shape;
			}
		}

		return $shapes;
	}

	/**
	 * A base product's shapes by size.
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @return array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}>
	 */
	public static function all( ?array $provider ): array {
		return self::map( is_array( $provider['model_shapes'] ?? null ) ? $provider['model_shapes'] : array() );
	}

	/**
	 * Why models have no shape, by size.
	 *
	 * @param array<mixed>|null $provider The base product's provider data (or its stored JSON).
	 * @return array<string, string>
	 */
	public static function notes( ?array $provider ): array {
		$notes = array();

		foreach ( is_array( $provider['model_shape_notes'] ?? null ) ? $provider['model_shape_notes'] : array() as $size => $note ) {
			if ( in_array( $note, self::NOTES, true ) && '' !== (string) $size ) {
				$notes[ (string) $size ] = $note;
			}
		}

		return $notes;
	}

	/**
	 * Whether an automatic source may replace a shape: never a manual or
	 * approved one; with `forced` (the administrator asked for it) any but
	 * a manual one.
	 *
	 * @param array{source: string, approved: bool}|null $current The stored shape.
	 * @param bool                                       $forced  Whether the administrator asked for these models.
	 */
	public static function replaceable( ?array $current, bool $forced = false ): bool {
		return null === $current || ( self::MANUAL !== $current['source'] && ( $forced || ! $current['approved'] ) );
	}

	/**
	 * Stores shapes and notes from an automatic source for a base product's
	 * models: a shape only where replaceable(), a note only where no shape
	 * was stored now; a stored shape clears the model's note.
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param BaseProductRepository               $bases  Base products.
	 * @param int                                 $id     Base product.
	 * @param string[]                            $sizes  The base product's sizes.
	 * @param array<string, array<string, mixed>> $shapes Shapes by size.
	 * @param bool                                $forced Whether the administrator asked for these models.
	 * @param array<string, string>               $notes  Why other models have none, by size.
	 * @return int The shapes stored.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public static function put( BaseProductRepository $bases, int $id, array $sizes, array $shapes, bool $forced, array $notes ): int {
		$stored = 0;

		$bases->change_model_shapes(
			$id,
			static function ( array $current, array $known ) use ( $sizes, $shapes, $forced, $notes, &$stored ): array {
				$stored = 0;

				foreach ( $shapes as $size => $shape ) {
					$parsed = self::parse( $shape );
					$before = isset( $current[ $size ] ) ? self::parse( $current[ $size ] ) : null;

					if ( null !== $parsed && in_array( (string) $size, $sizes, true ) && self::MANUAL !== $parsed['source'] && self::replaceable( $before, $forced ) ) {
						$current[ (string) $size ] = $parsed;
						unset( $known[ (string) $size ] );
						++$stored;
					}
				}

				foreach ( $notes as $size => $note ) {
					if ( in_array( $note, self::NOTES, true ) && in_array( (string) $size, $sizes, true ) && ! isset( $shapes[ $size ] ) ) {
						$known[ (string) $size ] = $note;
					}
				}

				return array( $current, $known );
			}
		);

		return $stored;
	}

	/**
	 * The shapes creators see by size: approved ones (the administrator's own
	 * are approved); a model without one shows a plain outline.
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @return array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}>
	 */
	public static function shown( ?array $provider ): array {
		$shown = array();

		foreach ( self::all( $provider ) as $size => $shape ) {
			if ( $shape['approved'] ) {
				$shown[ $size ] = self::drawn( $shape );
			}
		}

		return $shown;
	}

	/**
	 * What is drawn of a stored shape: its lines without source and state.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>} $shape Stored shape.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}
	 */
	public static function drawn( array $shape ): array {
		$drawn = array(
			'outline' => $shape['outline'],
			'holes'   => $shape['holes'],
			'safe'    => $shape['safe'],
		);

		if ( isset( $shape['safe_path'] ) ) {
			$drawn['safe_path'] = $shape['safe_path'];
		}

		return $drawn;
	}

	/**
	 * Whether a base product's print wraps around the case's edges: the
	 * administrator's choice, else whether its name or description says so.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Provider data.
	 */
	public static function wraps( BaseProduct $base, ?array $provider ): bool {
		$choice = $provider['model_wrap'] ?? null;

		return is_bool( $choice ) ? $choice : self::says_wrap( $base->name . ' ' . $base->description );
	}

	/**
	 * Whether a text says the print wraps around the edges.
	 *
	 * @param string $text Text.
	 */
	public static function says_wrap( string $text ): bool {
		return 1 === preg_match( '/wrap[\s-]*around|wraps?\s+(?:around|over)\s+the\s+(?:edges?|sides?)|around\s+the\s+edges?/i', $text );
	}

	/**
	 * A model's state for the administrator: `approved`, `unapproved`,
	 * `unsure`, `no_front`, `failed` or `missing`.
	 *
	 * @param array{approved: bool}|null $shape The stored shape.
	 * @param string|null                $note  Why it has none.
	 */
	public static function state( ?array $shape, ?string $note ): string {
		if ( null !== $shape ) {
			return $shape['approved'] ? 'approved' : 'unapproved';
		}

		return $note ?? 'missing';
	}

	/**
	 * A shape as a small SVG for the administrator (no text): the outline,
	 * the holes filled and the safe line dashed, in a box of the model's
	 * shape.
	 *
	 * @param array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}|null $shape     Shape; null for the plain outline.
	 * @param float                                                                                                                                                        $width_mm  The model's print width.
	 * @param float                                                                                                                                                        $height_mm The model's print height.
	 * @param int                                                                                                                                                          $height    Pixels high.
	 */
	public static function svg( ?array $shape, float $width_mm, float $height_mm, int $height = 90 ): string {
		$ratio = $width_mm > 0 && $height_mm > 0 ? $width_mm / $height_mm : 0.55;
		$width = max( 1, (int) round( $height * $ratio ) );
		$path  = static function ( array $points ) use ( $width, $height ): string {
			$parts = array();

			foreach ( $points as $index => [ $x, $y ] ) {
				$parts[] = ( 0 === $index ? 'M' : 'L' ) . round( $x * $width, 1 ) . ' ' . round( $y * $height, 1 );
			}

			return implode( ' ', $parts ) . ' Z';
		};
		$shape = $shape ?? array(
			'outline' => self::plain(),
			'holes'   => array(),
			'safe'    => self::SAFE_MM,
		);
		$inset = $width_mm > 0 ? $shape['safe'] / $width_mm * $width : 0.0;
		$svg   = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '" aria-hidden="true">';
		$svg  .= '<rect x="0" y="0" width="' . $width . '" height="' . $height . '" fill="#c3c4c7"/>';
		$svg  .= '<path d="' . $path( $shape['outline'] ) . '" fill="#fff" stroke="#1d2327" stroke-width="1"/>';

		foreach ( $shape['holes'] as $hole ) {
			$svg .= '<path d="' . $path( $hole ) . '" fill="#8c8f94" stroke="#1d2327" stroke-width="1"/>';
		}

		if ( isset( $shape['safe_path'] ) ) {
			$svg .= '<path d="' . $path( $shape['safe_path'] ) . '" fill="none" stroke="#d63638" stroke-width="1" stroke-dasharray="3 2"/>';
		} elseif ( $inset > 0 && 2 * $inset < $width ) {
			$svg .= '<rect x="' . round( $inset, 1 ) . '" y="' . round( $inset, 1 ) . '" width="' . round( $width - 2 * $inset, 1 ) . '" height="' . round( $height - 2 * $inset, 1 ) . '" fill="none" stroke="#d63638" stroke-width="1" stroke-dasharray="3 2"/>';
		}

		return $svg . '</svg>';
	}

	/**
	 * The plain outline: the print area with rounded corners.
	 *
	 * @return list<array{0: float, 1: float}>
	 */
	public static function plain(): array {
		$points = array();
		$across = 0.08;
		// A phone's print area is about 0.55 as wide as high: the same corner down is a smaller share.
		$down = 0.044;

		foreach ( array( array( 1 - $across, $down, -90 ), array( 1 - $across, 1 - $down, 0 ), array( $across, 1 - $down, 90 ), array( $across, $down, 180 ) ) as [ $cx, $cy, $start ] ) {
			for ( $step = 0; $step <= 4; $step++ ) {
				$angle    = deg2rad( $start + $step * 22.5 );
				$points[] = array( round( $cx + $across * cos( $angle ), 4 ), round( $cy + $down * sin( $angle ), 4 ) );
			}
		}

		return $points;
	}
}
