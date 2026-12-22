<?php
/**
 * The phone models' shapes that come with the plugin (the Podbase pack).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;

defined( 'ABSPATH' ) || exit;

/**
 * Step 85.4 (ADR-148): `bin/podbase-pack.mjs` reads the provider's layout
 * files on the owner's computer and writes `podbase-shapes.json`: a list of
 * shapes and, per variant id, which one it has. A shape is in shares of the
 * model's print file:
 *
 * - Full file area (printed around the edge): the holes (cameras, the parts
 *   of a Flip or Fold not printed) and the safe area as a path; the outline
 *   is the whole file. A camera drawn in pixels comes as a mask.
 * - Cut-out: a mask of the printed part, traced here into the outline and
 *   the camera notch, and the safe distance in mm.
 *
 * Masks are rows of runs (see the script) at ShapeTracer::CELLS across and
 * are traced by ShapeTracer when the pack is made (`traced`); a mask left
 * untraced is traced here. The same mask always gives the same shape. The
 * shapes are stored as `template`, not approved; a manual or approved shape
 * is never replaced (ModelShapes::put()).
 */
final class PodbaseShapes {

	public const FILE = __DIR__ . '/podbase-shapes.json';

	public const FORMAT = 1;

	/**
	 * The most rows of a mask.
	 */
	private const MAX_ROWS = 2000;

	/**
	 * The pack, read once.
	 *
	 * @var array{shapes: list<array<string, mixed>>, variants: array<string, int>}|null
	 */
	private static ?array $pack = null;

	/**
	 * The pack's shape of a variant as ModelShapes stores it; null without one.
	 *
	 * @param string $id   Variant id.
	 * @param string $type PodbaseSpecs::FULL or CUTOUT.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}|null
	 */
	public static function of( string $id, string $type ): ?array {
		$pack  = self::pack();
		$index = $pack['variants'][ $id ] ?? null;
		$data  = null === $index ? null : ( $pack['shapes'][ $index ] ?? null );

		return null === $data ? null : self::shape( $data, $type );
	}

	/**
	 * A shape of the pack as ModelShapes stores it; null when it is not one.
	 *
	 * @param array<string, mixed> $data The pack's shape.
	 * @param string               $type PodbaseSpecs::FULL or CUTOUT.
	 * @return array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}|null
	 */
	public static function shape( array $data, string $type ): ?array {
		$traced = null;

		if ( is_array( $data['traced'] ?? null ) ) {
			// Traced when the pack was made, by the same ShapeTracer (a trace takes seconds).
			$traced = array(
				'outline' => is_array( $data['traced']['outline'] ?? null ) ? $data['traced']['outline'] : array(),
				'holes'   => is_array( $data['traced']['holes'] ?? null ) ? $data['traced']['holes'] : array(),
			);
		} elseif ( is_array( $data['mask'] ?? null ) ) {
			$rows = self::rows( $data['mask'] );
			// A cut-out follows the case's own edge: no rounded rectangle is fitted (it may cut off a printed corner).
			$traced = null === $rows ? null : ShapeTracer::trace( $rows, PodbaseSpecs::CUTOUT !== $type );

			if ( null === $traced ) {
				return null;
			}
		}

		$holes = is_array( $data['holes'] ?? null ) ? $data['holes'] : array();

		if ( PodbaseSpecs::CUTOUT === $type ) {
			if ( null === $traced ) {
				return null;
			}

			$outline = $traced['outline'];
			$holes   = array_merge( $holes, $traced['holes'] );
		} else {
			// Printed around the edge: the whole file is the outline; a traced mask gives only its holes.
			$outline = array( array( 0.0, 0.0 ), array( 1.0, 0.0 ), array( 1.0, 1.0 ), array( 0.0, 1.0 ) );
			$holes   = array_merge( $holes, null === $traced ? array() : $traced['holes'] );
		}

		$shape = array(
			'outline'  => $outline,
			'holes'    => $holes,
			'safe'     => is_int( $data['safe'] ?? null ) || is_float( $data['safe'] ?? null ) ? min( ModelShapes::MAX_SAFE_MM, (float) $data['safe'] ) : ModelShapes::SAFE_MM,
			'source'   => ModelShapes::TEMPLATE,
			'approved' => false,
			'at'       => time(),
		);

		if ( isset( $data['safe_path'] ) ) {
			$shape['safe_path'] = $data['safe_path'];
		}

		return ModelShapes::parse( $shape );
	}

	/**
	 * Gives a Podbase base product's models the pack's shapes, where a model
	 * has none or one that may be replaced (never a manual or approved one).
	 *
	 * @param BaseProductRepository $bases Base products.
	 * @param int                   $id    Base product.
	 * @return int The shapes stored.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public static function apply( BaseProductRepository $bases, int $id ): int {
		$provider = $bases->provider( $id );

		if ( null === $provider || PodbaseCatalog::SOURCE !== $provider['source'] ) {
			return 0;
		}

		$type   = PodbaseSpecs::CUTOUT === ( $provider['podbase']['type'] ?? '' ) ? PodbaseSpecs::CUTOUT : PodbaseSpecs::FULL;
		$sizes  = array();
		$shapes = array();
		$known  = ModelShapes::all( $provider );

		foreach ( $provider['variants'] as $by_size ) {
			foreach ( $by_size as $size => $variant ) {
				$size    = (string) $size;
				$sizes[] = $size;

				// Traced only where it may be stored.
				if ( ! isset( $shapes[ $size ] ) && ModelShapes::replaceable( $known[ $size ] ?? null ) ) {
					$shape = self::of( $variant, $type );

					if ( null !== $shape ) {
						$shapes[ $size ] = $shape;
					}
				}
			}
		}

		if ( array() === $shapes ) {
			return 0;
		}

		return ModelShapes::put( $bases, $id, array_values( array_unique( $sizes ) ), $shapes, false, array() );
	}

	/**
	 * A mask's rows of "0" and "1"; null when it is not sound.
	 *
	 * @param array<mixed> $mask `across` and `rows` as the script writes them.
	 * @return list<string>|null
	 */
	public static function rows( array $mask ): ?array {
		$across = $mask['across'] ?? null;
		$rows   = $mask['rows'] ?? null;

		if ( ! is_int( $across ) || $across < 3 || $across > ShapeTracer::CELLS || ! is_array( $rows ) ) {
			return null;
		}

		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_string( $row ) || 1 !== preg_match( '/^\d+(?:,\d+)*(?:\*(\d+))?$/D', $row, $match ) ) {
				return null;
			}

			$runs = explode( ',', explode( '*', $row )[0] );
			$line = '';

			foreach ( $runs as $index => $run ) {
				$line .= str_repeat( 0 === $index % 2 ? '0' : '1', (int) $run );
			}

			$times = isset( $match[1] ) ? (int) $match[1] : 1;

			if ( strlen( $line ) !== $across || $times < 1 || count( $out ) + $times > self::MAX_ROWS ) {
				return null;
			}

			array_push( $out, ...array_fill( 0, $times, $line ) );
		}

		return count( $out ) >= 3 ? $out : null;
	}

	/**
	 * Forgets the pack read (tests).
	 */
	public static function reset(): void {
		self::$pack = null;
	}

	/**
	 * The pack: its shapes and the shape of each variant id.
	 *
	 * @return array{shapes: list<array<string, mixed>>, variants: array<string, int>}
	 */
	private static function pack(): array {
		if ( null !== self::$pack ) {
			return self::$pack;
		}

		$json = is_readable( self::FILE ) ? file_get_contents( self::FILE ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$data = false === $json ? null : json_decode( $json, true );
		$pack = array(
			'shapes'   => array(),
			'variants' => array(),
		);

		if ( is_array( $data ) && self::FORMAT === ( $data['format'] ?? null ) && is_array( $data['shapes'] ?? null ) && is_array( $data['variants'] ?? null ) ) {
			$pack['shapes'] = array_values( array_filter( $data['shapes'], 'is_array' ) );

			foreach ( $data['variants'] as $id => $index ) {
				if ( is_int( $index ) && is_string( $id ) && 1 === preg_match( PodbaseApi::VARIANT, $id ) ) {
					$pack['variants'][ $id ] = $index;
				}
			}
		}

		self::$pack = $pack;

		return $pack;
	}
}
