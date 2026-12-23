<?php
/**
 * An embroidered design moved to another base product (phase 74), and a
 * phone cover's design to a linked cover (phase 87).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Fees\EmbroiderySignature;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-133: a creator's embroidered design on another base product of the
 * same provider, e.g. a beanie's front on a cap's front, as one
 * digitization.
 *
 * - Only base products of the same provider (not the company's own), whose
 *   embroidered sides are the ones that move: allowed().
 * - An embroidered side goes to the target's embroidered side with the same
 *   key, else to its first free embroidered side; one left without room is
 *   dropped.
 * - Each side keeps its size in millimetres (its pixels times the ratio of
 *   the resolutions) and is centred in the target's print area. Only a
 *   design larger than the area is made smaller; more than
 *   EmbroiderySignature::SIZE_TOLERANCE smaller is a new embroidery, and
 *   the creator is told.
 * - The threads of a side go with it when both sides have the same thread
 *   pack. Backgrounds, poster formats and printed sides never move; the
 *   stitch colour only when the target has it.
 *
 * ADR-151 (phase 87): a phone cover's design on another cover the
 * administrator linked to it, e.g. one Tough case to another, also of
 * another provider.
 *
 * - Only covers (base products with model sides, ModelFrames) in the same
 *   cover group, a name the administrator gives each cover: covers().
 * - A model side goes to the target's model side with the same key, else to
 *   its first free one, with its background colour and its models' frames
 *   (those of models the target does not have are dropped by the check).
 * - The side's whole print area fills the target's (fill()): scaled as
 *   little as covers it, centred; the edges may be cut a little.
 */
final class DesignTransfer {

	/**
	 * The longest cover group name (phase 87).
	 */
	public const MAX_GROUP = 40;

	/**
	 * Whether a design can move from one base product to another: its
	 * embroidery (phase 74) or, between linked covers, the cover's design
	 * (phase 87).
	 *
	 * @param BaseProduct $from       The design's base product.
	 * @param BaseProduct $to         The target.
	 * @param string      $from_group The design's base product's cover group; '' for none.
	 * @param string      $to_group   The target's cover group.
	 */
	public static function allowed( BaseProduct $from, BaseProduct $to, string $from_group = '', string $to_group = '' ): bool {
		return self::stitched( $from, $to ) || self::covers( $from, $to, $from_group, $to_group );
	}

	/**
	 * Whether two base products are covers in the same cover group (phase
	 * 87, ADR-151): a cover's design can go to the other.
	 *
	 * @param BaseProduct $from       The design's base product.
	 * @param BaseProduct $to         The target.
	 * @param string      $from_group The design's base product's cover group; '' for none.
	 * @param string      $to_group   The target's cover group.
	 */
	public static function covers( BaseProduct $from, BaseProduct $to, string $from_group, string $to_group ): bool {
		$group = self::group( $from_group );

		return $from->id !== $to->id && '' !== $group && self::group( $to_group ) === $group && array() !== ModelFrames::sides( $from, $from->source ) && array() !== ModelFrames::sides( $to, $to->source );
	}

	/**
	 * A cover group name as stored and compared (phase 87): trimmed, single
	 * spaces, lower case, at most MAX_GROUP characters; '' for none.
	 *
	 * @param string $name The administrator's name.
	 */
	public static function group( string $name ): string {
		$name = preg_replace( '/\s+/u', ' ', $name );

		return mb_substr( mb_strtolower( trim( is_string( $name ) ? $name : '' ) ), 0, self::MAX_GROUP );
	}

	/**
	 * Whether an embroidered design can move (phase 74): another base product
	 * of the same provider, both with embroidered sides.
	 *
	 * @param BaseProduct $from The design's base product.
	 * @param BaseProduct $to   The target.
	 */
	private static function stitched( BaseProduct $from, BaseProduct $to ): bool {
		return $from->id !== $to->id && 'own' !== $from->source && $from->source === $to->source && array() !== self::embroidered( $from ) && array() !== self::embroidered( $to );
	}

	/**
	 * Whether a design can come into a draft (phase 74, "Get the design from
	 * another product"): from another base product as allowed(), or from
	 * another product on the same embroidered base product or cover.
	 *
	 * @param BaseProduct $from       The design's base product.
	 * @param BaseProduct $to         The draft's base product.
	 * @param string      $from_group The design's base product's cover group; '' for none.
	 * @param string      $to_group   The draft's cover group.
	 */
	public static function importable( BaseProduct $from, BaseProduct $to, string $from_group = '', string $to_group = '' ): bool {
		return ( $from->id === $to->id && ( array() !== self::embroidered( $to ) || array() !== ModelFrames::sides( $to, $to->source ) ) ) || self::allowed( $from, $to, $from_group, $to_group );
	}

	/**
	 * The design on the target.
	 *
	 * @param array<mixed> $design   The stored design.
	 * @param BaseProduct  $from     Its base product.
	 * @param BaseProduct  $to       The target.
	 * @param string[]     $stitches The target's stitch colours.
	 * @param bool         $covers   Whether the cover's model sides move too (phase 87): covers() or the same cover.
	 * @return array{design: array<string, mixed>, moved: array<string, string>, dropped: list<string>, smaller: list<string>}
	 */
	public static function move( array $design, BaseProduct $from, BaseProduct $to, array $stitches = array(), bool $covers = false ): array {
		$used    = self::used( $design );
		$sources = self::embroidered( $from );
		$targets = self::embroidered( $to );
		$map     = self::pairs( $sources, $targets, $used );
		$models  = array();

		if ( $covers ) {
			// Keys are kept as they are (`+`): a side's key may be a number.
			$sources = $sources + ModelFrames::sides( $from, $from->source );
			$targets = $targets + ModelFrames::sides( $to, $to->source );
			$models  = self::pairs( ModelFrames::sides( $from, $from->source ), ModelFrames::sides( $to, $to->source ), $used );
			$map     = $map + $models;
		}

		$dropped = array();

		// Other printed sides never come along (the dialog says so); a side that could move but found no room is named.
		foreach ( $used as $key ) {
			if ( isset( $sources[ $key ] ) && ! isset( $map[ $key ] ) ) {
				$dropped[] = self::name( $from, $key );
			}
		}

		$smaller = array();
		$part    = static function ( array $source ) use ( $map, $models, $sources, $targets, &$smaller ): array {
			$moved = array( 'sides' => array() );

			foreach ( $map as $from_key => $to_key ) {
				$objects    = is_array( $source['sides'][ $from_key ] ?? null ) ? $source['sides'][ $from_key ] : array();
				$background = $source['background'][ $from_key ] ?? null;

				if ( isset( $models[ $from_key ] ) ) {
					// Phase 87 (ADR-151): a cover's side fills the other cover, with its background and its models' frames.
					if ( array() === $objects && ! is_string( $background ) ) {
						continue;
					}

					$moved['sides'][ $to_key ] = self::fill( $objects, $sources[ $from_key ], $targets[ $to_key ] );

					if ( is_string( $background ) ) {
						$moved['background'][ $to_key ] = $background;
					}

					if ( is_array( $source['models'][ $from_key ] ?? null ) ) {
						$moved['models'][ $to_key ] = $source['models'][ $from_key ];
					}

					continue;
				}

				if ( array() === $objects ) {
					continue;
				}

				[ $objects, $shrunk ] = self::fit( $objects, $sources[ $from_key ], $targets[ $to_key ] );

				$moved['sides'][ $to_key ] = $objects;

				// Up to SIZE_TOLERANCE smaller is the same embroidery; more is a new one, and the creator is told.
				if ( $shrunk < 1.0 - EmbroiderySignature::SIZE_TOLERANCE ) {
					$smaller[ $to_key ] = $targets[ $to_key ]->name;
				}

				$threads = $source['threads'][ $from_key ] ?? null;

				if ( is_array( $threads ) && $sources[ $from_key ]->thread_pack === $targets[ $to_key ]->thread_pack ) {
					$moved['threads'][ $to_key ] = $threads;
				}
			}

			return $moved;
		};

		$result = array_merge( array( 'version' => $design['version'] ?? DesignValidator::VERSION ), $part( $design ) );

		if ( is_string( $design['stitch'] ?? null ) && in_array( $design['stitch'], $stitches, true ) ) {
			$result['stitch'] = $design['stitch'];
		}

		// Colour designs (ADR-096) move with the same sides; the validator drops colours the target lacks.
		$designs = array();

		foreach ( is_array( $design['designs'] ?? null ) ? $design['designs'] : array() as $item ) {
			if ( is_array( $item ) ) {
				$designs[] = array_merge( array_intersect_key( $item, array_flip( array( 'id', 'colors' ) ) ), $part( $item ) );
			}
		}

		if ( array() !== $designs ) {
			$result['designs'] = $designs;
		}

		return array(
			'design'  => $result,
			'moved'   => $map,
			'dropped' => $dropped,
			'smaller' => array_values( $smaller ),
		);
	}

	/**
	 * Whether a design has anything shown on an embroidered side of its base
	 * product, in any of its parts.
	 *
	 * @param array<mixed> $design The stored design.
	 * @param BaseProduct  $base   Its base product.
	 */
	public static function has_embroidery( array $design, BaseProduct $base ): bool {
		$sides = self::embroidered( $base );

		foreach ( array_merge( array( $design ), is_array( $design['designs'] ?? null ) ? array_filter( $design['designs'], 'is_array' ) : array() ) as $part ) {
			foreach ( is_array( $part['sides'] ?? null ) ? $part['sides'] : array() as $key => $objects ) {
				if ( isset( $sides[ (string) $key ] ) && is_array( $objects ) && array() !== self::shown( $objects ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a design has anything on a model side of its cover (phase 87):
	 * shown objects or a background colour, in any of its parts.
	 *
	 * @param array<mixed> $design The stored design.
	 * @param BaseProduct  $base   Its base product.
	 */
	public static function has_cover( array $design, BaseProduct $base ): bool {
		$sides = ModelFrames::sides( $base, $base->source );

		foreach ( array_merge( array( $design ), is_array( $design['designs'] ?? null ) ? array_filter( $design['designs'], 'is_array' ) : array() ) as $part ) {
			foreach ( array_keys( $sides ) as $key ) {
				$objects = $part['sides'][ $key ] ?? null;

				if ( is_string( $part['background'][ $key ] ?? null ) || ( is_array( $objects ) && array() !== self::shown( $objects ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * A moved design into a draft's own (phase 74, "Get the design from
	 * another product"): the sides it lands on are replaced, with exactly the
	 * threads that came along (none: the pack's own), and the stitch colour
	 * of the moved design. The draft's other sides, backgrounds, formats and
	 * colour designs stay; colour designs of the other product do not come
	 * along, as a colour design is a whole design of its own (ADR-096).
	 *
	 * @param array<mixed> $current The draft's design.
	 * @param array<mixed> $moved   The design from move().
	 * @return array<mixed>
	 */
	public static function merge( array $current, array $moved ): array {
		$merged = array() === $current ? array( 'version' => $moved['version'] ?? DesignValidator::VERSION ) : $current;
		$sides  = is_array( $merged['sides'] ?? null ) ? $merged['sides'] : array();

		$threads = is_array( $merged['threads'] ?? null ) ? $merged['threads'] : array();

		foreach ( is_array( $moved['sides'] ?? null ) ? $moved['sides'] : array() as $key => $objects ) {
			$sides[ $key ] = $objects;

			if ( is_array( $moved['threads'][ $key ] ?? null ) ) {
				$threads[ $key ] = $moved['threads'][ $key ];
			} else {
				unset( $threads[ $key ] );
			}
		}

		// Phase 87: a cover's side brings its background and its models' frames; the draft's own of that side go
		// (an embroidered side has neither).
		foreach ( array( 'background', 'models' ) as $field ) {
			$values = is_array( $merged[ $field ] ?? null ) ? $merged[ $field ] : array();

			foreach ( array_keys( is_array( $moved['sides'] ?? null ) ? $moved['sides'] : array() ) as $key ) {
				if ( isset( $moved[ $field ][ $key ] ) ) {
					$values[ $key ] = $moved[ $field ][ $key ];
				} else {
					unset( $values[ $key ] );
				}
			}

			unset( $merged[ $field ] );

			if ( array() !== $values ) {
				$merged[ $field ] = $values;
			}
		}

		$merged['sides'] = $sides;
		unset( $merged['threads'], $merged['stitch'] );

		if ( array() !== $threads ) {
			$merged['threads'] = $threads;
		}

		if ( isset( $moved['stitch'] ) ) {
			$merged['stitch'] = $moved['stitch'];
		}

		return $merged;
	}

	/**
	 * A side's objects at the target's resolution, centred in its print
	 * area, made smaller only when they do not fit. The box is that of the
	 * shown objects, turned as they are. On a side of the same size and
	 * resolution (another product on the same base product) a design that
	 * fits keeps its place.
	 *
	 * @param array<mixed> $objects The side's objects.
	 * @param BaseView     $from    Its side.
	 * @param BaseView     $to      The target side.
	 * @return array{0: list<array<mixed>>, 1: float} The objects and how much they were made smaller (1: not).
	 */
	public static function fit( array $objects, BaseView $from, BaseView $to ): array {
		$objects = array_values( array_filter( $objects, 'is_array' ) );
		$left    = INF;
		$top     = INF;
		$right   = -INF;
		$bottom  = -INF;

		foreach ( self::shown( $objects ) as $item ) {
			$wide   = self::number( $item, 'width' ) * abs( self::number( $item, 'scaleX', 1.0 ) );
			$high   = self::number( $item, 'height' ) * abs( self::number( $item, 'scaleY', 1.0 ) );
			$turn   = deg2rad( self::number( $item, 'angle' ) );
			$half_w = ( abs( $wide * cos( $turn ) ) + abs( $high * sin( $turn ) ) ) / 2;
			$half_h = ( abs( $wide * sin( $turn ) ) + abs( $high * cos( $turn ) ) ) / 2;
			$left   = min( $left, self::number( $item, 'x' ) - $half_w );
			$right  = max( $right, self::number( $item, 'x' ) + $half_w );
			$top    = min( $top, self::number( $item, 'y' ) - $half_h );
			$bottom = max( $bottom, self::number( $item, 'y' ) + $half_h );
		}

		if ( ! is_finite( $left ) || $from->dpi < 1 ) {
			return array( $objects, 1.0 );
		}

		[ $width, $height ] = $to->print_pixels();

		if ( $from->dpi === $to->dpi && $from->print_pixels() === $to->print_pixels() && $left >= 0 && $top >= 0 && $right <= $width && $bottom <= $height ) {
			return array( $objects, 1.0 );
		}
		// The same millimetres: pixels times the ratio of the resolutions.
		$factor = $to->dpi / $from->dpi;
		$wide   = ( $right - $left ) * $factor;
		$high   = ( $bottom - $top ) * $factor;
		$shrink = min( 1.0, $wide > 0 ? $width / $wide : 1.0, $high > 0 ? $height / $high : 1.0 );
		$factor = $factor * $shrink;
		$middle = array( ( $left + $right ) / 2, ( $top + $bottom ) / 2 );

		foreach ( $objects as $at => $item ) {
			$objects[ $at ]['x']      = round( $width / 2 + ( self::number( $item, 'x' ) - $middle[0] ) * $factor, 4 );
			$objects[ $at ]['y']      = round( $height / 2 + ( self::number( $item, 'y' ) - $middle[1] ) * $factor, 4 );
			$objects[ $at ]['scaleX'] = round( self::number( $item, 'scaleX', 1.0 ) * $factor, 4 );
			$objects[ $at ]['scaleY'] = round( self::number( $item, 'scaleY', 1.0 ) * $factor, 4 );
		}

		return array( $objects, $shrink );
	}

	/**
	 * A cover side's objects on another cover's side (phase 87, ADR-151):
	 * the whole print area fills the target's, scaled as little as covers
	 * it and centred, so a design to the edges stays to the edges and a logo
	 * keeps its place. On a side of the same size nothing changes.
	 *
	 * @param array<mixed> $objects The side's objects.
	 * @param BaseView     $from    Its side.
	 * @param BaseView     $to      The target side.
	 * @return list<array<mixed>>
	 */
	public static function fill( array $objects, BaseView $from, BaseView $to ): array {
		$objects            = array_values( array_filter( $objects, 'is_array' ) );
		[ $width, $height ] = $from->print_pixels();
		[ $wide, $high ]    = $to->print_pixels();

		if ( $width < 1 || $height < 1 || ( $width === $wide && $height === $high ) ) {
			return $objects;
		}

		$factor = max( $wide / $width, $high / $height );

		foreach ( $objects as $at => $item ) {
			$objects[ $at ]['x']      = round( $wide / 2 + ( self::number( $item, 'x' ) - $width / 2 ) * $factor, 4 );
			$objects[ $at ]['y']      = round( $high / 2 + ( self::number( $item, 'y' ) - $height / 2 ) * $factor, 4 );
			$objects[ $at ]['scaleX'] = round( self::number( $item, 'scaleX', 1.0 ) * $factor, 4 );
			$objects[ $at ]['scaleY'] = round( self::number( $item, 'scaleY', 1.0 ) * $factor, 4 );
		}

		return $objects;
	}

	/**
	 * Which used side goes where: the same key first (a beanie's front on a
	 * cap's front), then the free ones in order.
	 *
	 * @phpstan-param list<string> $used
	 *
	 * @param array<string, BaseView> $sources The sides that can move.
	 * @param array<string, BaseView> $targets The sides they can land on.
	 * @param string[]                $used    The design's used sides.
	 * @return array<string, string>
	 */
	private static function pairs( array $sources, array $targets, array $used ): array {
		$map = array();

		foreach ( array( true, false ) as $same ) {
			foreach ( array_keys( $sources ) as $key ) {
				if ( isset( $map[ $key ] ) || ! in_array( $key, $used, true ) ) {
					continue;
				}

				$free   = array_diff( array_keys( $targets ), $map );
				$to_key = $same ? ( in_array( $key, $free, true ) ? $key : null ) : ( array_values( $free )[0] ?? null );

				if ( null !== $to_key ) {
					$map[ $key ] = $to_key;
				}
			}
		}

		return $map;
	}

	/**
	 * The objects that show.
	 *
	 * @param array<mixed> $objects Objects.
	 * @return list<array<mixed>>
	 */
	private static function shown( array $objects ): array {
		return array_values( array_filter( $objects, static fn( mixed $item ): bool => is_array( $item ) && true !== ( $item['hidden'] ?? false ) ) );
	}

	/**
	 * A base product's embroidered sides by key.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, BaseView>
	 */
	private static function embroidered( BaseProduct $base ): array {
		$found = array();

		foreach ( $base->views as $view ) {
			if ( '' !== $view->thread_pack ) {
				$found[ $view->key ] = $view;
			}
		}

		return $found;
	}

	/**
	 * The sides with objects in any of a design's parts.
	 *
	 * @param array<mixed> $design Design.
	 * @return list<string>
	 */
	private static function used( array $design ): array {
		$keys = array();

		foreach ( array_merge( array( $design ), is_array( $design['designs'] ?? null ) ? array_filter( $design['designs'], 'is_array' ) : array() ) as $part ) {
			foreach ( is_array( $part['sides'] ?? null ) ? $part['sides'] : array() as $key => $objects ) {
				// A side with only a background colour is used too (a cover, phase 87).
				if ( ( ( is_array( $objects ) && array() !== $objects ) || is_string( $part['background'][ $key ] ?? null ) ) && ! in_array( (string) $key, $keys, true ) ) {
					$keys[] = (string) $key;
				}
			}
		}

		return $keys;
	}

	/**
	 * A side's name.
	 *
	 * @param BaseProduct $base Base product.
	 * @param string      $key  Side key.
	 */
	private static function name( BaseProduct $base, string $key ): string {
		foreach ( $base->views as $view ) {
			if ( $view->key === $key ) {
				return $view->name;
			}
		}

		return $key;
	}

	/**
	 * A number of an object.
	 *
	 * @param array<mixed> $item     Object.
	 * @param string       $key      Field.
	 * @param float        $fallback Without one.
	 */
	private static function number( array $item, string $key, float $fallback = 0.0 ): float {
		return is_numeric( $item[ $key ] ?? null ) ? (float) $item[ $key ] : $fallback;
	}
}
