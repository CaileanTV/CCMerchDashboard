<?php
/**
 * Prodigi's mockup scenes per product, from a fixed list.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Step 78.4 (ADR-137): Prodigi's API cannot list a product's scenes, and its
 * image service answers an unknown scene with an empty 204, so the scenes
 * come from a fixed list, prodigi-scenes.json, built by
 * `bin/prodigi-scenes.mjs` from the owner's survey of Prodigi's products
 * (updated only with the survey's own `opdater.js`). Per product (by
 * Prodigi's product id, the base product's reference) it holds:
 *
 * - the named scenes of the product and of each surveyed SKU;
 * - or only how many scenes a product has (their names unknown): the
 *   candidates are tried until that many are found (CatalogPhotos);
 * - or that Prodigi makes no mockups of the product.
 *
 * A product the list does not know gets Prodigi's default scene (`''`). Only
 * listed scenes are asked for; one Prodigi refuses (422 `mockup_unavailable`)
 * is removed for the SKU it was refused for.
 */
final class ProdigiScenes {

	/**
	 * A scene's name.
	 */
	public const NAME = '/^[A-Za-z_]{1,40}$/D';

	/**
	 * The list.
	 */
	private const FILE = __DIR__ . '/prodigi-scenes.json';

	/**
	 * The list, read once.
	 *
	 * @var array{candidates: list<string>, labels: array<string, array{0: string, 1: string}>, products: array<string, array<string, mixed>>}|null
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
	 * Whether Prodigi makes no mockups of a product, by the list.
	 *
	 * @param string $product Prodigi's product id.
	 */
	public static function none( string $product ): bool {
		return true === ( self::product( $product )['none'] ?? false );
	}

	/**
	 * The named scenes of a product's SKU in the list's order, the product's
	 * when the SKU was not surveyed; none when the names are not known.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU, or '' for the product's.
	 * @return list<string>
	 */
	public static function listed( string $product, string $sku = '' ): array {
		$entry = self::product( $product );
		$skus  = is_array( $entry['skus'] ?? null ) ? $entry['skus'] : array();

		foreach ( $skus as $listed => $scenes ) {
			if ( '' !== $sku && 0 === strcasecmp( (string) $listed, $sku ) ) {
				return self::names( $scenes );
			}
		}

		return self::names( $entry['scenes'] ?? null );
	}

	/**
	 * Whether the list has an SKU's own scenes.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU.
	 */
	public static function surveyed( string $product, string $sku ): bool {
		$skus = self::product( $product )['skus'] ?? null;

		foreach ( is_array( $skus ) ? array_keys( $skus ) : array() as $listed ) {
			if ( 0 === strcasecmp( (string) $listed, $sku ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * How many scenes a product has whose names are not known; 0 otherwise.
	 *
	 * @param string $product Prodigi's product id.
	 */
	public static function unnamed( string $product ): int {
		$count = self::product( $product )['count'] ?? 0;

		return is_int( $count ) ? max( 0, min( $count, 50 ) ) : 0;
	}

	/**
	 * The scenes to try for a product's SKU and how many of them to find:
	 * the listed ones, else the candidates until the product's number of
	 * scenes is found; none for a product the list does not know.
	 *
	 * @param string $product Prodigi's product id.
	 * @param string $sku     Prodigi's SKU.
	 * @return array{0: list<string>, 1: int}
	 */
	public static function to_try( string $product, string $sku ): array {
		$listed = self::listed( $product, $sku );

		if ( array() !== $listed ) {
			return array( $listed, count( $listed ) );
		}

		$count = self::unnamed( $product );

		return 0 === $count ? array( array(), 0 ) : array( self::data()['candidates'], $count );
	}

	/**
	 * The scenes the administrator can choose for a base product: those
	 * found at Prodigi (`prodigi_available`, CatalogPhotos), else the listed
	 * ones of the product, else the ones chosen before (a base product from
	 * before 2.15 whose scenes are not named in the list).
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @return list<string>
	 */
	public static function offered( array $provider ): array {
		$ref = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';

		if ( self::none( $ref ) ) {
			return array();
		}

		$found = $provider['prodigi_available'] ?? null;

		if ( is_array( $found ) ) {
			return self::names( $found );
		}

		$listed = self::listed( $ref );
		$before = $provider['prodigi_scenes'] ?? null;

		// A base product from before 2.15 keeps the scenes chosen then until its scenes are found (the mouse mat has a count only).
		return array() === $listed && is_array( $before ) ? self::names( $before ) : $listed;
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
	 * A product's entry in the list.
	 *
	 * @param string $product Prodigi's product id.
	 * @return array<string, mixed>
	 */
	private static function product( string $product ): array {
		return self::data()['products'][ $product ] ?? array();
	}

	/**
	 * Scene names from the list, valid and once each.
	 *
	 * @param mixed $value Decoded JSON.
	 * @return list<string>
	 */
	private static function names( mixed $value ): array {
		$names = array();

		foreach ( is_array( $value ) ? $value : array() as $name ) {
			if ( is_string( $name ) && 1 === preg_match( self::NAME, $name ) && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * The list, read once; empty when the file cannot be read.
	 *
	 * @return array{candidates: list<string>, labels: array<string, array{0: string, 1: string}>, products: array<string, array<string, mixed>>}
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
	 * The list in its checked shape.
	 *
	 * @param array<mixed> $decoded The file's JSON.
	 * @return array{candidates: list<string>, labels: array<string, array{0: string, 1: string}>, products: array<string, array<string, mixed>>}
	 */
	private static function parse( array $decoded ): array {
		$labels   = array();
		$products = array();

		foreach ( is_array( $decoded['labels'] ?? null ) ? $decoded['labels'] : array() as $scene => $names ) {
			if ( is_array( $names ) && is_string( $names[0] ?? null ) && is_string( $names[1] ?? null ) ) {
				$labels[ (string) $scene ] = array( $names[0], $names[1] );
			}
		}

		foreach ( is_array( $decoded['products'] ?? null ) ? $decoded['products'] : array() as $id => $entry ) {
			if ( is_array( $entry ) ) {
				$products[ (string) $id ] = $entry;
			}
		}

		return array(
			'candidates' => self::names( $decoded['candidates'] ?? null ),
			'labels'     => $labels,
			'products'   => $products,
		);
	}
}
