<?php
/**
 * Photos per model of a Printify base product (phase 82, ADR-144).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 82 (ADR-144): where a base product's sizes are other things (the
 * probe 2026-12-22: 92 phone models of one case), Printify makes photos of
 * each model. With `printify_models` on the base product, the catalog and
 * the shop show each model's own photo: the first camera of the
 * administrator's order (`printify_main`) the model has, else the photo
 * Printify marks as its default. A value of the third choice other than the
 * standard (a screen protector) never falls back to Printify's default
 * (only its packaging on some models): without a chosen camera it shows the
 * standard's photo of the same model.
 *
 * Pure rules; the jobs are PrintifyModelPhotos (catalog) and
 * PrintifyMockups (shop).
 */
final class PrintifyModels {

	/**
	 * Variants per temporary product (the probe made 92 in one).
	 */
	public const BATCH = 90;

	/**
	 * Photos downloaded per round.
	 */
	public const PER_RUN = 8;

	/**
	 * Cameras in the administrator's order at most.
	 */
	public const MAX_ORDER = 6;

	/**
	 * The media slot's prefix of a model's photo.
	 */
	public const SLOT = 'model';

	/**
	 * Whether a base product's photos are made per model.
	 *
	 * @param array<string, mixed>|null $provider Its provider data.
	 */
	public static function enabled( ?array $provider ): bool {
		return null !== $provider && PrintifyCatalog::SOURCE === ( $provider['source'] ?? '' ) && true === ( $provider['printify_models'] ?? false );
	}

	/**
	 * The administrator's order of cameras.
	 *
	 * @param array<string, mixed>|null $provider Provider data.
	 * @return list<string>
	 */
	public static function order( ?array $provider ): array {
		return is_array( $provider['printify_main'] ?? null ) ? array_values( array_map( 'strval', $provider['printify_main'] ) ) : array();
	}

	/**
	 * Every model to photograph: each colour, each size in the base
	 * product's order, each value of the third choice the size has, with
	 * Printify's variant.
	 *
	 * @phpstan-param list<string> $colors
	 * @phpstan-param list<string> $sizes
	 * @phpstan-param list<string>|null $extras
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data (`variants`).
	 * @param string[]             $colors   Colour keys, in order.
	 * @param string[]             $sizes    Sizes.
	 * @param string[]|null        $extras   Ticked values of the third choice; null for all.
	 * @return list<array{variant: string, color: string, key: string, size: string}>
	 */
	public static function entries( BaseProduct $base, array $provider, array $colors, array $sizes, ?array $extras ): array {
		$variants = is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array();
		$list     = array();

		foreach ( $colors as $color ) {
			foreach ( $base->sizes as $size ) {
				if ( ! in_array( $size, $sizes, true ) ) {
					continue;
				}

				foreach ( null === $base->extra ? array( '' ) : $base->extra->in_size( $size, $extras ) as $value ) {
					$key     = null === $base->extra ? $size : $base->extra->price_key( $size, $value );
					$variant = $variants[ $color ][ $key ] ?? null;

					if ( is_scalar( $variant ) && '' !== (string) $variant ) {
						$list[] = array(
							'variant' => (string) $variant,
							'color'   => $color,
							'key'     => $key,
							'size'    => $size,
						);
					}
				}
			}
		}

		return $list;
	}

	/**
	 * The photos creators see (PrintifyModelPhotos, and Printful's since
	 * phase 89), per colour the base product has, each model with its size
	 * (and value of the third choice) in the base product's order; null
	 * without any.
	 *
	 * @param BaseProduct        $base   Base product.
	 * @param array<string, int> $photos Asset by id().
	 * @return array<string, list<array{key: string, label: string, id: int}>>|null
	 */
	public static function shown( BaseProduct $base, array $photos ): ?array {
		$shown = array();

		foreach ( array_column( $base->colors, 'key' ) as $color ) {
			foreach ( $base->sizes as $size ) {
				foreach ( null === $base->extra ? array( '' ) : $base->extra->in_size( $size ) as $value ) {
					$key   = null === $base->extra ? $size : $base->extra->price_key( $size, $value );
					$asset = $photos[ self::id( (string) $color, $key ) ] ?? null;

					if ( null === $asset ) {
						continue;
					}

					$label = $size;

					// A value of the third choice other than the standard, e.g. "iPhone 15 – Screen protector: With".
					if ( $key !== $size && null !== $base->extra ) {
						$label .= ' – ' . $base->extra->name . ': ' . (string) ( $base->extra->value( $value )['name'] ?? $value );
					}

					$shown[ (string) $color ][] = array(
						'key'   => $key,
						'label' => $label,
						'id'    => $asset,
					);
				}
			}
		}

		return array() === $shown ? null : $shown;
	}

	/**
	 * Entries as stored (a job's state), checked.
	 *
	 * @param mixed $value Stored list.
	 * @return list<array{variant: string, color: string, key: string, size: string}>
	 */
	public static function parse( mixed $value ): array {
		$entries = array();

		foreach ( is_array( $value ) ? $value : array() as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['variant'] ?? null ) && is_string( $entry['color'] ?? null ) && is_string( $entry['key'] ?? null ) && is_string( $entry['size'] ?? null ) ) {
				$entries[] = array(
					'variant' => $entry['variant'],
					'color'   => $entry['color'],
					'key'     => $entry['key'],
					'size'    => $entry['size'],
				);
			}
		}

		return $entries;
	}

	/**
	 * The keys of entries by Printify's variant (PrintifyCatalog::model_photos()).
	 *
	 * @param list<array{variant: string, color: string, key: string, size: string}> $entries Entries.
	 * @return array<string, string>
	 */
	public static function keys( array $entries ): array {
		$keys = array();

		foreach ( $entries as $entry ) {
			$keys[ $entry['variant'] ] = self::id( $entry['color'], $entry['key'] );
		}

		return $keys;
	}

	/**
	 * The photo each entry shows (see the class), by id(); entries
	 * without one are left out.
	 *
	 * @phpstan-param list<string> $order
	 *
	 * @param array<string, array{cameras: array<string, string>, default: string|null}> $models  PrintifyCatalog::model_photos() by id().
	 * @param list<array{variant: string, color: string, key: string, size: string}>     $entries Entries.
	 * @param string[]                                                                   $order   Cameras in order.
	 * @return array<string, string>
	 */
	public static function pick( array $models, array $entries, array $order ): array {
		$picked = array();

		foreach ( $entries as $entry ) {
			$id    = self::id( $entry['color'], $entry['key'] );
			$model = $models[ $id ] ?? null;

			if ( null === $model ) {
				continue;
			}

			$url = null;

			foreach ( $order as $camera ) {
				if ( isset( $model['cameras'][ $camera ] ) ) {
					$url = $model['cameras'][ $camera ];

					break;
				}
			}

			// The standard value (the plain size): Printify's default; another value shows the standard's photo instead.
			if ( null === $url && $entry['key'] === $entry['size'] ) {
				$url = $model['default'] ?? ( array() === $model['cameras'] ? null : reset( $model['cameras'] ) );
			}

			if ( null !== $url ) {
				$picked[ $id ] = $url;
			}
		}

		return $picked;
	}

	/**
	 * Every camera name the photos have, sorted.
	 *
	 * @param array<string, array{cameras: array<string, string>, default: string|null}> $models PrintifyCatalog::model_photos().
	 * @return list<string>
	 */
	public static function cameras( array $models ): array {
		$names = array();

		foreach ( $models as $model ) {
			$names = array_merge( $names, array_map( 'strval', array_keys( $model['cameras'] ) ) );
		}

		$names = array_values( array_unique( $names ) );
		sort( $names );

		return $names;
	}

	/**
	 * An entry's id: its colour and key (the key may hold the separator, a colour key never does).
	 *
	 * @param string $color Colour key.
	 * @param string $key   Size, or size and value (BaseExtra::price_key()).
	 */
	public static function id( string $color, string $key ): string {
		return $color . BaseExtra::SEPARATOR . $key;
	}

	/**
	 * The colour and key of an id.
	 *
	 * @param string $id id().
	 * @return array{0: string, 1: string}
	 */
	public static function split( string $id ): array {
		$parts = explode( BaseExtra::SEPARATOR, $id, 2 );

		return array( $parts[0], $parts[1] ?? '' );
	}

	/**
	 * The media slot of a model's photo in the shop (`model:<colour>:<hash>`;
	 * a size holds spaces).
	 *
	 * @param string $color Colour key.
	 * @param string $key   Size, or size and value.
	 */
	public static function slot( string $color, string $key ): string {
		return self::SLOT . ':' . $color . ':' . substr( md5( $key ), 0, 12 );
	}

	/**
	 * The size of each of Printify's variants (without a value of the third choice).
	 *
	 * @param mixed $known Variant by colour and size (or size and value).
	 * @return array<string, string>
	 */
	public static function variant_sizes( mixed $known ): array {
		$sizes = array();

		foreach ( is_array( $known ) ? $known : array() as $by_size ) {
			foreach ( is_array( $by_size ) ? $by_size : array() as $key => $variant ) {
				$sizes[ (string) $variant ] ??= explode( BaseExtra::SEPARATOR, (string) $key, 2 )[0];
			}
		}

		return $sizes;
	}

	/**
	 * The sides that belong to a size: a side with sizes of its own (another
	 * shape of print area, e.g. a phone model) only for those.
	 *
	 * @phpstan-param list<string> $sides
	 *
	 * @param string[]    $sides Sides.
	 * @param BaseProduct $base  Base product.
	 * @param string      $size  Size.
	 * @return list<string>
	 */
	public static function for_size( array $sides, BaseProduct $base, string $size ): array {
		$own = array();

		foreach ( $base->views as $view ) {
			$own[ $view->key ] = $view->sizes;
		}

		return array_values( array_filter( $sides, static fn( string $side ): bool => array() === ( $own[ $side ] ?? array() ) || in_array( $size, $own[ $side ], true ) ) );
	}
}
