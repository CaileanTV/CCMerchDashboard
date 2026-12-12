<?php
/**
 * Which Prodigi SKUs have mockups, with which scenes, from a fixed list.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Step 79.1 (ADR-138): the owner's survey of Prodigi
 * (CCMerch-Elementor/prodigi-mockups) is the truth for which SKUs have
 * mockups and with which scenes. Prodigi's API cannot list a product's
 * scenes, and the plugin never looks for them itself. prodigi-scenes.json is
 * built from the survey by `bin/prodigi-scenes.mjs` (format 2); per product
 * (by Prodigi's product id, the base product's reference) it holds the scene
 * sets, each SKU's set or "none", the SKU's print areas (the first to try and
 * all of them) and where it is made. A product without any SKU with mockups
 * is `{ "none": true }`.
 *
 * An SKU can be used only when the list gives it a set: one marked "none" or
 * not in the list (Prodigi added it since) cannot. A product not in the list
 * counts as without mockups. A file in another format counts as empty, so
 * nothing can be used until the list is built again.
 */
final class ProdigiScenes {

	/**
	 * A scene's name.
	 */
	public const NAME = '/^[A-Za-z_]{1,40}$/D';

	/**
	 * The list's format.
	 */
	public const FORMAT = 2;

	/**
	 * An SKU with mockups.
	 */
	public const USABLE = 'usable';

	/**
	 * An SKU the list says has no mockups.
	 */
	public const NONE = 'none';

	/**
	 * An SKU the list does not know: Prodigi added it after the survey.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * The list.
	 */
	private const FILE = __DIR__ . '/prodigi-scenes.json';

	/**
	 * A print area's name.
	 */
	private const AREA = '/^[A-Za-z0-9._ -]{1,80}$/D';

	/**
	 * A manufacturing region's code.
	 */
	private const REGION = '/^[A-Z]{2}$/D';

	/**
	 * The list, read once.
	 *
	 * @var array{labels: array<string, array{0: string, 1: string}>, products: array<string, array{none: bool, scenes: list<string>, sets: list<list<string>>, skus: array<string, array{sku: string, set: int|null, area: string, areas: list<string>, regions: list<string>}>}>}|null
	 */
	private static ?array $data = null;

	/**
	 * Replaces the list (tests only); null reads the file again.
	 *
	 * @param array<string, mixed>|null $data The list in the file's shape.
	 */
	public static function replace( ?array $data ): void {
		self::$data = null === $data ? null : self::parse( $data );
	}

	/**
	 * Whether a product has no SKU with mockups: the list says so or does not
	 * know it.
	 *
	 * @param string $product Prodigi's product id.
	 */
	public static function none( string $product ): bool {
		$entry = self::product( $product );

		return null === $entry || $entry['none'];
	}

	/**
	 * An SKU's state: usable, none or unknown.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, in any case.
	 * @return self::USABLE|self::NONE|self::UNKNOWN
	 */
	public static function status( string $product, string $sku ): string {
		$entry = self::product( $product );

		if ( null === $entry ) {
			return self::UNKNOWN;
		}

		if ( $entry['none'] ) {
			return self::NONE;
		}

		$listed = $entry['skus'][ strtolower( $sku ) ] ?? null;

		if ( null === $listed ) {
			return self::UNKNOWN;
		}

		return null === $listed['set'] ? self::NONE : self::USABLE;
	}

	/**
	 * Whether an SKU can be used: the list gives it a scene set.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, in any case.
	 */
	public static function usable( string $product, string $sku ): bool {
		return self::USABLE === self::status( $product, $sku );
	}

	/**
	 * The scenes of an SKU's set in the list's order; for '' all of the
	 * product's scenes. None for an SKU that cannot be used.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, or '' for the product's.
	 * @return list<string>
	 */
	public static function listed( string $product, string $sku = '' ): array {
		$entry = self::product( $product );

		if ( null === $entry || $entry['none'] ) {
			return array();
		}

		if ( '' === $sku ) {
			return $entry['scenes'];
		}

		$set = $entry['skus'][ strtolower( $sku ) ]['set'] ?? null;

		return null === $set ? array() : ( $entry['sets'][ $set ] ?? array() );
	}

	/**
	 * The print area to try first for an SKU's mockups; '' when it cannot be
	 * used.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, in any case.
	 */
	public static function area( string $product, string $sku ): string {
		return self::product( $product )['skus'][ strtolower( $sku ) ]['area'] ?? '';
	}

	/**
	 * All of an SKU's print areas by the list, the first to try first.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, in any case.
	 * @return list<string>
	 */
	public static function areas( string $product, string $sku ): array {
		$listed = self::product( $product )['skus'][ strtolower( $sku ) ] ?? null;

		if ( null === $listed || '' === $listed['area'] ) {
			return array();
		}

		return array_values( array_unique( array_merge( array( $listed['area'] ), $listed['areas'] ) ) );
	}

	/**
	 * The print areas to ask a mockup of an SKU's side on (step 79.4,
	 * ADR-140), first to last: the one that worked before, the list's area
	 * of the SKU, its other areas, then the side's own print area; never
	 * another side's print area (the design is this side's).
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param string               $sku      Prodigi's SKU.
	 * @param string               $side     The side.
	 * @return list<string>
	 */
	public static function mockup_areas( array $provider, string $sku, string $side ): array {
		$placements = is_array( $provider['placements'] ?? null ) ? array_map( 'strval', $provider['placements'] ) : array();
		$own        = $placements[ $side ] ?? '';

		if ( '' === $own ) {
			return array();
		}

		$others = array_diff( array_values( $placements ), array( $own ) );
		$worked = is_array( $provider['prodigi_areas'] ?? null ) && is_string( $provider['prodigi_areas'][ $sku . '|' . $own ] ?? null ) ? $provider['prodigi_areas'][ $sku . '|' . $own ] : '';
		$ref    = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';
		$areas  = array();

		foreach ( array_merge( array( $worked ), self::areas( $ref, $sku ), array( $own ) ) as $area ) {
			if ( '' !== $area && ! in_array( $area, $others, true ) && ! in_array( $area, $areas, true ) ) {
				$areas[] = $area;
			}
		}

		return $areas;
	}

	/**
	 * Where an SKU is made by the list (Prodigi's codes, e.g. EU, GB, DE);
	 * none when not known.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, in any case.
	 * @return list<string>
	 */
	public static function regions( string $product, string $sku ): array {
		return self::product( $product )['skus'][ strtolower( $sku ) ]['regions'] ?? array();
	}

	/**
	 * Where the usable SKUs are made (step 79.3): each SKU's codes, of one
	 * product or, for '', of every product in the list.
	 *
	 * @param string $product Prodigi's product id, or '' for all.
	 * @return list<list<string>>
	 */
	public static function region_lists( string $product = '' ): array {
		$entries = '' === $product ? self::data()['products'] : array( self::product( $product ) );
		$lists   = array();

		foreach ( $entries as $entry ) {
			foreach ( is_array( $entry ) ? $entry['skus'] : array() as $listed ) {
				if ( null !== $listed['set'] && array() !== $listed['regions'] ) {
					$lists[] = $listed['regions'];
				}
			}
		}

		return $lists;
	}

	/**
	 * How many usable SKUs of a product are made in each set of places
	 * (step 79.3): the places joined by a space ('' when not known).
	 *
	 * @param string $product Prodigi's product id.
	 * @return array<string, int>
	 */
	public static function place_counts( string $product ): array {
		$counts = array();

		foreach ( self::product( $product )['skus'] ?? array() as $listed ) {
			if ( null !== $listed['set'] ) {
				$key            = implode( ' ', ProdigiRegions::places( $listed['regions'] ) );
				$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
			}
		}

		return $counts;
	}

	/**
	 * A product's SKUs in the list with whether each can be used.
	 *
	 * @param string $product Prodigi's product id.
	 * @return array<string, bool> Usable by SKU, in the list's case.
	 */
	public static function skus( string $product ): array {
		$skus = array();

		foreach ( self::product( $product )['skus'] ?? array() as $listed ) {
			$skus[ $listed['sku'] ] = null !== $listed['set'];
		}

		return $skus;
	}

	/**
	 * The scenes the administrator can choose for a base product: those of
	 * its SKUs' sets, in the product's order; the product's when it has no
	 * SKU of the list (a base product from before the list).
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @return list<string>
	 */
	public static function offered( array $provider ): array {
		$ref    = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';
		$scenes = array();

		foreach ( self::provider_skus( $provider ) as $sku ) {
			$scenes = array_merge( $scenes, self::listed( $ref, $sku ) );
		}

		$product = self::listed( $ref );

		return array() === $scenes ? $product : array_values( array_intersect( $product, $scenes ) );
	}

	/**
	 * The SKUs of a base product's variants, once each.
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @return list<string>
	 */
	public static function provider_skus( array $provider ): array {
		$skus = array();

		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $sizes ) {
			foreach ( is_array( $sizes ) ? $sizes : array( $sizes ) as $sku ) {
				if ( is_string( $sku ) && '' !== $sku ) {
					$skus[ $sku ] = true;
				}
			}
		}

		return array_map( 'strval', array_keys( $skus ) );
	}

	/**
	 * A scene's name for the administrator: Danish in a Danish admin, else
	 * Prodigi's English name; the scene's own name when the list has none.
	 *
	 * @param string $scene Scene.
	 */
	public static function label( string $scene ): string {
		$labels = self::data()['labels'][ $scene ] ?? null;

		if ( null === $labels ) {
			return $scene;
		}

		return str_starts_with( (string) determine_locale(), 'da' ) ? $labels[1] : $labels[0];
	}

	/**
	 * A product's entry in the list; null when the list does not know it.
	 *
	 * @param string $product Prodigi's product id.
	 * @return array{none: bool, scenes: list<string>, sets: list<list<string>>, skus: array<string, array{sku: string, set: int|null, area: string, areas: list<string>, regions: list<string>}>}|null
	 */
	private static function product( string $product ): ?array {
		return self::data()['products'][ $product ] ?? null;
	}

	/**
	 * Valid values from the list, once each.
	 *
	 * @param mixed  $value   Decoded JSON.
	 * @param string $pattern Their shape.
	 * @return list<string>
	 */
	private static function names( mixed $value, string $pattern = self::NAME ): array {
		$names = array();

		foreach ( is_array( $value ) ? $value : array() as $name ) {
			if ( is_string( $name ) && 1 === preg_match( $pattern, $name ) && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * The list, read once; empty when the file cannot be read.
	 *
	 * @return array{labels: array<string, array{0: string, 1: string}>, products: array<string, array{none: bool, scenes: list<string>, sets: list<list<string>>, skus: array<string, array{sku: string, set: int|null, area: string, areas: list<string>, regions: list<string>}>}>}
	 */
	private static function data(): array {
		if ( null === self::$data ) {
			$json       = is_readable( self::FILE ) ? file_get_contents( self::FILE ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
			$decoded    = false === $json ? null : json_decode( $json, true );
			self::$data = self::parse( is_array( $decoded ) ? $decoded : array() );
		}

		return self::$data;
	}

	/**
	 * The list in its checked shape; empty in another format.
	 *
	 * @param array<mixed> $decoded The file's JSON.
	 * @return array{labels: array<string, array{0: string, 1: string}>, products: array<string, array{none: bool, scenes: list<string>, sets: list<list<string>>, skus: array<string, array{sku: string, set: int|null, area: string, areas: list<string>, regions: list<string>}>}>}
	 */
	private static function parse( array $decoded ): array {
		$labels   = array();
		$products = array();

		if ( self::FORMAT !== ( $decoded['format'] ?? null ) ) {
			return array(
				'labels'   => $labels,
				'products' => $products,
			);
		}

		foreach ( is_array( $decoded['labels'] ?? null ) ? $decoded['labels'] : array() as $scene => $names ) {
			if ( is_array( $names ) && is_string( $names[0] ?? null ) && is_string( $names[1] ?? null ) ) {
				$labels[ (string) $scene ] = array( $names[0], $names[1] );
			}
		}

		foreach ( is_array( $decoded['products'] ?? null ) ? $decoded['products'] : array() as $id => $entry ) {
			if ( is_array( $entry ) ) {
				$products[ (string) $id ] = self::parse_product( $entry );
			}
		}

		return array(
			'labels'   => $labels,
			'products' => $products,
		);
	}

	/**
	 * A product's entry in its checked shape, SKUs by lowercase SKU.
	 *
	 * @param array<mixed> $entry The product's JSON.
	 * @return array{none: bool, scenes: list<string>, sets: list<list<string>>, skus: array<string, array{sku: string, set: int|null, area: string, areas: list<string>, regions: list<string>}>}
	 */
	private static function parse_product( array $entry ): array {
		$sets = array();

		foreach ( is_array( $entry['sets'] ?? null ) ? $entry['sets'] : array() as $set ) {
			$sets[] = self::names( $set );
		}

		$skus = array();

		foreach ( is_array( $entry['skus'] ?? null ) ? $entry['skus'] : array() as $sku => $set ) {
			$sku = (string) $sku;
			// A set that does not exist or is empty counts as none.
			$set  = is_int( $set ) && array() !== ( $sets[ $set ] ?? array() ) ? $set : null;
			$area = $entry['area'][ $sku ] ?? '';

			$skus[ strtolower( $sku ) ] = array(
				'sku'     => $sku,
				'set'     => $set,
				'area'    => null !== $set && is_string( $area ) && 1 === preg_match( self::AREA, $area ) ? $area : '',
				'areas'   => null === $set ? array() : self::names( $entry['areas'][ $sku ] ?? null, self::AREA ),
				'regions' => self::names( $entry['regions'][ $sku ] ?? null, self::REGION ),
			);
		}

		$none = true === ( $entry['none'] ?? false ) || array() === array_filter( $skus, static fn( array $listed ): bool => null !== $listed['set'] );

		return array(
			'none'   => $none,
			'scenes' => $none ? array() : self::names( $entry['scenes'] ?? null ),
			'sets'   => $sets,
			'skus'   => $skus,
		);
	}
}
