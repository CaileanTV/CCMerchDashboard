<?php
/**
 * The sides of a base product that are one placement in other shapes.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 83 (ADR-145): a provider's product whose sizes have print areas of
 * other shapes (WOYC's Tough Cases: five shapes over 92 phone models) gets
 * a side per shape, each with its own sizes (2.16.2). Those sides of one
 * placement are a shape group: they can share one design, fitted to each
 * shape like a poster's formats (ADR-118). The link of a shared design is
 * `shape:<placement>`.
 *
 * A side is in a group when it has a placement, sizes of its own, no
 * formats (a poster's formats have their own sharing) and no embroidery,
 * and at least one other such side has the same placement.
 */
final class ShapeGroups {

	/**
	 * The prefix of a shape group's link.
	 */
	public const PREFIX = 'shape:';

	/**
	 * The group of each side in one: side key => placement.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data (`placements`).
	 * @return array<string, string>
	 */
	public static function of( BaseProduct $base, ?array $provider ): array {
		$placements = is_array( $provider['placements'] ?? null ) ? $provider['placements'] : array();
		$by_place   = array();

		foreach ( $base->views as $view ) {
			$place = $placements[ $view->key ] ?? null;

			if ( ! is_string( $place ) || '' === $place || array() === $view->sizes || array() !== $view->formats || '' !== $view->thread_pack ) {
				continue;
			}

			$by_place[ $place ][] = $view->key;
		}

		$groups = array();

		foreach ( $by_place as $place => $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}

			foreach ( $keys as $key ) {
				$groups[ $key ] = (string) $place;
			}
		}

		return $groups;
	}

	/**
	 * The link of a side's group, or null.
	 *
	 * @param array<string, string> $groups ShapeGroups::of().
	 * @param string                $side   Side key.
	 */
	public static function link( array $groups, string $side ): ?string {
		return isset( $groups[ $side ] ) ? self::PREFIX . $groups[ $side ] : null;
	}
}
