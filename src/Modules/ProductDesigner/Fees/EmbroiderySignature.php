<?php
/**
 * The content of an embroidered side, compared for its digitization fee (ADR-133).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Fees;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-133: one digitization covers the same embroidery on any product. A
 * side's print file has the pixel size of its print area, so the same
 * embroidery on a beanie and on a cap gives two files. What is compared is
 * the side's content instead, its "shape":
 *
 * - each visible object in its order with its look (text, font, colours,
 *   the asset of an image, angle, flips), its place and size relative to
 *   the whole embroidery (not to the print area);
 * - the side's chosen threads and the stitch colour;
 * - the provider that digitizes it (another provider digitizes again);
 * - the size of the whole embroidery in millimetres.
 *
 * Two shapes are the same embroidery when everything but the size is equal
 * (numbers within a small rounding) and the size differs by at most
 * SIZE_TOLERANCE: the owner's wish 2026-12-07, a front a little larger or
 * smaller costs no new fee.
 */
final class EmbroiderySignature {

	/**
	 * How much larger or smaller the whole embroidery may be (a share).
	 */
	public const SIZE_TOLERANCE = 0.10;

	/**
	 * How far a relative place or size may differ (a share of the embroidery).
	 */
	private const PLACE_TOLERANCE = 0.01;

	/**
	 * Lengths taken relative to the embroidery instead of as they are.
	 */
	private const RELATIVE = array( 'x', 'y', 'width', 'height', 'size', 'strokeWidth', 'radius' );

	/**
	 * Fields that are not looks: the object's id, its scale (in the relative
	 * sizes instead) and the editor's own flags.
	 */
	private const SKIPPED = array( 'id', 'scaleX', 'scaleY', 'locked', 'hidden' );

	/**
	 * The shape of a side, or null when nothing on it shows.
	 *
	 * @param array<mixed>          $objects The side's objects (a stored, checked design).
	 * @param array<string, string> $threads The side's chosen threads (found colour => thread).
	 * @param int                   $dpi     The side's print resolution.
	 * @param string|null           $stitch   The design's stitch colour.
	 * @param string                $provider The base product's provider (BaseProduct::$source).
	 * @return array{width: float, height: float, objects: list<array<string, mixed>>, threads: array<string, string>, stitch: string|null, provider: string}|null
	 */
	public static function of( array $objects, array $threads, int $dpi, ?string $stitch = null, string $provider = '' ): ?array {
		$shown = array_values( array_filter( $objects, static fn( mixed $item ): bool => is_array( $item ) && true !== ( $item['hidden'] ?? false ) ) );

		if ( array() === $shown || $dpi < 1 ) {
			return null;
		}

		$left   = INF;
		$top    = INF;
		$right  = -INF;
		$bottom = -INF;

		foreach ( $shown as $item ) {
			$left   = min( $left, self::number( $item, 'x' ) - self::width( $item ) / 2 );
			$right  = max( $right, self::number( $item, 'x' ) + self::width( $item ) / 2 );
			$top    = min( $top, self::number( $item, 'y' ) - self::height( $item ) / 2 );
			$bottom = max( $bottom, self::number( $item, 'y' ) + self::height( $item ) / 2 );
		}

		$wide    = $right - $left;
		$high    = $bottom - $top;
		$longest = max( $wide, $high, 1.0 );
		$entries = array();

		foreach ( $shown as $item ) {
			$scale   = is_numeric( $item['scaleX'] ?? null ) ? (float) $item['scaleX'] : 1.0;
			$lengths = array(
				'x'      => self::number( $item, 'x' ) - $left,
				'y'      => self::number( $item, 'y' ) - $top,
				'width'  => self::width( $item ),
				'height' => self::height( $item ),
			);

			foreach ( array( 'size' => is_numeric( $item['scaleY'] ?? null ) ? (float) $item['scaleY'] : 1.0, 'strokeWidth' => $scale, 'radius' => $scale ) as $key => $factor ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				if ( is_numeric( $item[ $key ] ?? null ) ) {
					$lengths[ $key ] = (float) $item[ $key ] * $factor;
				}
			}

			$entry = array_map( static fn( float $length ): float => round( $length / $longest, 4 ), $lengths );

			foreach ( $item as $key => $value ) {
				if ( ! in_array( $key, self::SKIPPED, true ) && ! in_array( $key, self::RELATIVE, true ) ) {
					$entry[ (string) $key ] = $value;
				}
			}

			ksort( $entry );
			$entries[] = $entry;
		}

		ksort( $threads );

		return array(
			'width'    => round( $wide * 25.4 / $dpi, 1 ),
			'height'   => round( $high * 25.4 / $dpi, 1 ),
			'objects'  => $entries,
			'threads'  => $threads,
			'stitch'   => $stitch,
			'provider' => $provider,
		);
	}

	/**
	 * Whether two shapes are the same embroidery.
	 *
	 * @param array<mixed> $one   A shape from of() (or decoded from the database).
	 * @param array<mixed> $other Another.
	 */
	public static function same( array $one, array $other ): bool {
		foreach ( array( 'width', 'height' ) as $key ) {
			$a = is_numeric( $one[ $key ] ?? null ) ? (float) $one[ $key ] : 0.0;
			$b = is_numeric( $other[ $key ] ?? null ) ? (float) $other[ $key ] : 0.0;

			if ( abs( $a - $b ) > self::SIZE_TOLERANCE * max( $a, $b ) + 0.1 ) {
				return false;
			}
		}

		// A shape from before the provider was part of it never matches (the safe side).
		if ( ! is_string( $one['provider'] ?? null ) || ( $one['provider'] ) !== ( $other['provider'] ?? null ) ) {
			return false;
		}

		$threads = is_array( $one['threads'] ?? null ) ? $one['threads'] : array();
		$theirs  = is_array( $other['threads'] ?? null ) ? $other['threads'] : array();

		ksort( $threads );
		ksort( $theirs );

		if ( $threads !== $theirs || ( $one['stitch'] ?? null ) !== ( $other['stitch'] ?? null ) ) {
			return false;
		}

		$objects = is_array( $one['objects'] ?? null ) ? array_values( $one['objects'] ) : array();
		$others  = is_array( $other['objects'] ?? null ) ? array_values( $other['objects'] ) : array();

		if ( array() === $objects || count( $objects ) !== count( $others ) ) {
			return false;
		}

		foreach ( $objects as $at => $item ) {
			if ( ! is_array( $item ) || ! is_array( $others[ $at ] ) || ! self::alike( $item, $others[ $at ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether two objects of shapes are alike: the same fields, equal looks
	 * and numbers within a rounding.
	 *
	 * @param array<mixed> $one   Object.
	 * @param array<mixed> $other Another.
	 */
	private static function alike( array $one, array $other ): bool {
		ksort( $one );
		ksort( $other );

		if ( array_keys( $one ) !== array_keys( $other ) ) {
			return false;
		}

		foreach ( $one as $key => $value ) {
			$theirs = $other[ $key ];

			if ( in_array( $key, self::RELATIVE, true ) ) {
				if ( ! is_numeric( $value ) || ! is_numeric( $theirs ) || abs( (float) $value - (float) $theirs ) > self::PLACE_TOLERANCE ) {
					return false;
				}
			} elseif ( is_float( $value ) || is_float( $theirs ) ) {
				// A number of the look (an angle, an opacity) may have lost its last decimals in JSON.
				if ( ! is_numeric( $value ) || ! is_numeric( $theirs ) || abs( (float) $value - (float) $theirs ) > 0.001 * max( 1.0, abs( (float) $value ) ) ) {
					return false;
				}
			} elseif ( $value !== $theirs && ! ( is_array( $value ) && is_array( $theirs ) && wp_json_encode( $value ) === wp_json_encode( $theirs ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A number of an object.
	 *
	 * @param array<mixed> $item Object.
	 * @param string       $key  Field.
	 */
	private static function number( array $item, string $key ): float {
		return is_numeric( $item[ $key ] ?? null ) ? (float) $item[ $key ] : 0.0;
	}

	/**
	 * An object's shown width in pixels.
	 *
	 * @param array<mixed> $item Object.
	 */
	private static function width( array $item ): float {
		return self::number( $item, 'width' ) * ( is_numeric( $item['scaleX'] ?? null ) ? (float) $item['scaleX'] : 1.0 );
	}

	/**
	 * An object's shown height in pixels.
	 *
	 * @param array<mixed> $item Object.
	 */
	private static function height( array $item ): float {
		return self::number( $item, 'height' ) * ( is_numeric( $item['scaleY'] ?? null ) ? (float) $item['scaleY'] : 1.0 );
	}
}
