<?php
/**
 * The format groups of a product's sizes (ADR-115).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Sizes whose print areas have the same shape share one side (a format
 * group): its print file is the largest size's, and each of its sizes is cut
 * from it. Written for Gelato's posters (ADR-115, ADR-119) and shared with
 * Prodigi's catalogue (phase 78).
 */
final class FormatGroups {

	/**
	 * The groups of sizes: from the largest print area to the smallest, each
	 * size joins the group with the same placements whose largest size is
	 * closest in shape, at most `$tolerance` apart, else starts one. Each
	 * group's sizes are in the given order, and the groups are in the order
	 * of their first size.
	 *
	 * @param array<string|int, list<array{placement: string, mm: array{0: float, 1: float}}>> $own       Each size's print areas, in the product's order.
	 * @param callable(string, string): float                                                  $apart     How far apart in shape a group's largest size and another size are.
	 * @param float                                                                            $tolerance The largest difference within a group.
	 * @return list<array{largest: string, sizes: list<string>}>
	 */
	public static function of( array $own, callable $apart, float $tolerance ): array {
		// Largest first: a group's largest size is its print file, which each of its sizes is cut from.
		$order = array_map( 'strval', array_keys( $own ) );
		usort( $order, static fn( string $a, string $b ): int => self::area_of( $own[ $b ] ) <=> self::area_of( $own[ $a ] ) );

		$groups = array();
		$member = array();

		foreach ( $order as $size ) {
			$placements = implode( "\0", array_column( $own[ $size ], 'placement' ) );
			$best       = null;
			$closest    = INF;

			// The group whose print file is closest in shape, within the tolerance.
			foreach ( $groups as $index => $group ) {
				$distance = $group['placements'] === $placements ? $apart( $group['largest'], $size ) : INF;

				if ( $distance <= $tolerance && $distance < $closest ) {
					$best    = $index;
					$closest = $distance;
				}
			}

			if ( null === $best ) {
				$best            = count( $groups );
				$groups[ $best ] = array(
					'placements' => $placements,
					'largest'    => $size,
				);
			}

			$member[ $size ] = $best;
		}

		// Each group's sizes in the product's order; the groups numbered by their first size.
		$lists = array();

		foreach ( array_keys( $own ) as $size ) {
			$lists[ $member[ (string) $size ] ][] = (string) $size;
		}

		$found = array();

		foreach ( $lists as $index => $list ) {
			$found[] = array(
				'largest' => $groups[ $index ]['largest'],
				'sizes'   => $list,
			);
		}

		return $found;
	}

	/**
	 * The largest relative difference of width ÷ height of two sizes' print
	 * areas, side by side.
	 *
	 * @param list<array{mm: array{0: float, 1: float}}> $first One size's print areas.
	 * @param list<array{mm: array{0: float, 1: float}}> $other The other's, in the same order.
	 */
	public static function shape_apart( array $first, array $other ): float {
		$apart = 0.0;

		foreach ( $first as $at => $side ) {
			$apart = max( $apart, abs( ( $side['mm'][0] / $side['mm'][1] ) / ( $other[ $at ]['mm'][0] / $other[ $at ]['mm'][1] ) - 1 ) );
		}

		return $apart;
	}

	/**
	 * A size's print area in mm², its sides together.
	 *
	 * @param list<array{mm: array{0: float, 1: float}}> $sides The size's print areas.
	 */
	private static function area_of( array $sides ): float {
		return array_sum( array_map( static fn( array $side ): float => $side['mm'][0] * $side['mm'][1], $sides ) );
	}
}
