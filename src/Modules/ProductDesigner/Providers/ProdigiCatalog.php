<?php
/**
 * Prodigi's catalogue for base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-084: the administrator searches Prodigi's catalogue and picks a
 * product. Every product is offered, wherever Prodigi makes it (the owner's
 * agreement with Prodigi, 2026-11-08); a search is cached for an hour. The
 * catalogue has no photos and no colour codes, so a base product from Prodigi is flat:
 * a white sheet per print area, colours the administrator can correct
 * afterwards, and the mockups come from Prodigi after a submission. A print
 * size can depend on the size, so the sizes are offered in groups, one group
 * per base product. Colours are attributes of an SKU, so one SKU can stand
 * for several colours.
 *
 * Written from Prodigi's OpenAPI file (2026-10-31); the catalogue calls were
 * checked against Prodigi on 2026-11-08. Nothing is rendered on import:
 * render() is never called.
 */
class ProdigiCatalog implements CatalogRenderer {

	public const SOURCE = 'prodigi';

	/**
	 * Most search results shown.
	 */
	public const MAX_RESULTS = 48;

	/**
	 * Most sides offered.
	 */
	public const MAX_SIDES = 6;

	/**
	 * What an import left out, for the administrator (step 79.5, ADR-141):
	 * a print area beyond MAX_SIDES, one over BaseView::MAX_MM or whose print
	 * file would be too large, a group of sizes beyond BaseProduct::MAX_VIEWS,
	 * and a list of SKUs that stopped at ProdigiApi's most rows.
	 */
	public const WARN_SIDES = 'sides';

	public const WARN_TOO_LARGE = 'too_large';

	public const WARN_VIEWS = 'views';

	public const WARN_ROWS = 'rows';

	/**
	 * The print resolution when Prodigi names none.
	 */
	private const DPI = 300;

	private const POLL_DELAY = 30;

	/**
	 * The cached search answers (transient prefix) and categories.
	 */
	private const CACHE = 'merchboard_prodigi_search_';

	public const CATEGORIES = 'merchboard_prodigi_categories';

	/**
	 * The cached product lists of the overview (transient prefix, by category).
	 */
	public const PRODUCTS = 'merchboard_prodigi_products_';

	/**
	 * Why an SKU was left out of an import: Prodigi gives it no print area
	 * (step 79.2; next to ProdigiScenes::NONE and UNKNOWN).
	 */
	public const NO_AREA = 'no_area';

	/**
	 * Products of the overview on one page: every product with mockups.
	 */
	private const LIST_MAX = 300;

	/**
	 * Constructor.
	 *
	 * @param ProdigiApi $api Prodigi.
	 */
	public function __construct( private ProdigiApi $api ) {
	}

	/**
	 * Whether Prodigi may be used.
	 */
	public function available(): bool {
		return $this->api->available();
	}

	/**
	 * Catalogue products, by words or in a category.
	 *
	 * @param string $query    Words.
	 * @param string $category Category; '' for all.
	 * @return list<array{id: string, title: string, category: string, usable: int, total: int, places: array<string, int>}>
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	public function search( string $query, string $category = '' ): array {
		$key    = self::CACHE . md5( $query . '|' . $category );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return self::with_mockups( self::cached_products( $cached ) );
		}

		$rows = '' === trim( $query ) ? ( '' === $category ? array() : $this->api->products( $category ) ) : $this->api->search( $query );

		$found = array();

		foreach ( $rows as $row ) {
			$id = is_array( $row ) && is_string( $row['id'] ?? null ) ? $row['id'] : '';

			if ( '' === $id ) {
				continue;
			}

			if ( count( $found ) >= self::MAX_RESULTS ) {
				break;
			}

			$found[] = array(
				'id'       => $id,
				'title'    => mb_substr( sanitize_text_field( (string) ( $row['name'] ?? $id ) ), 0, 191 ),
				'category' => sanitize_text_field( (string) ( $row['category'] ?? '' ) ),
			);
		}

		set_transient( $key, $found, HOUR_IN_SECONDS );

		// Step 79.2: only products with mockups (the cache keeps all, so a new list counts at once).
		return self::with_mockups( $found );
	}

	/**
	 * A page of the catalogue's overview (ADR-102): every product, or a
	 * category's with its subcategories (Prodigi's own filter), narrowed to
	 * the words. Each list is cached for 12 hours.
	 *
	 * Step 79.2 (ADR-138): only products with an SKU with mockups by the
	 * owner's list, each with how many of its SKUs can be used, all on one
	 * page (86 products on 2026-12-12).
	 *
	 * @param string $query    Words; all must be in the name, id or category.
	 * @param string $category Category; '' for all.
	 * @param int    $page     Page, from 1.
	 * @return array{products: list<array{id: string, title: string, category: string, usable: int, total: int, places: array<string, int>}>, total: int, page: int, pages: int}
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	public function browse( string $query, string $category = '', int $page = 1 ): array {
		$split = preg_split( '/\s+/u', mb_strtolower( trim( $query ) ) );
		$words = array_values( array_filter( false === $split ? array() : $split, static fn( string $word ): bool => '' !== $word ) );
		$found = array_values(
			array_filter(
				self::with_mockups( $this->listed( $category ) ),
				static function ( array $product ) use ( $words ): bool {
					$text = mb_strtolower( $product['title'] . ' ' . $product['id'] . ' ' . $product['category'] );

					foreach ( $words as $word ) {
						if ( ! str_contains( $text, $word ) ) {
							return false;
						}
					}

					return true;
				}
			)
		);
		$pages = max( 1, (int) ceil( count( $found ) / self::LIST_MAX ) );
		$page  = min( max( 1, $page ), $pages );

		return array(
			'products' => array_slice( $found, ( $page - 1 ) * self::LIST_MAX, self::LIST_MAX ),
			'total'    => count( $found ),
			'page'     => $page,
			'pages'    => $pages,
		);
	}

	/**
	 * The categories by id with the names of the categories above them in
	 * front ("Home & living › Drinkware"), sorted by that label. The id is
	 * the full slug, so the path is read from it.
	 *
	 * @return array<string, string>
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	public function category_labels(): array {
		$names  = array_column( $this->categories(), 'name', 'id' );
		$labels = array();

		foreach ( $names as $id => $name ) {
			$path  = array();
			$parts = explode( '/', (string) $id );
			$deep  = count( $parts );

			for ( $depth = 1; $depth <= $deep; $depth++ ) {
				$path[] = $names[ implode( '/', array_slice( $parts, 0, $depth ) ) ] ?? $name;
			}

			$labels[ (string) $id ] = implode( ' › ', array_unique( $path ) );
		}

		asort( $labels, SORT_NATURAL | SORT_FLAG_CASE );

		return $labels;
	}

	/**
	 * Every product, or a category's, cached for 12 hours.
	 *
	 * @param string $category Category; '' for all.
	 * @return list<array{id: string, title: string, category: string}>
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	private function listed( string $category ): array {
		$key    = self::PRODUCTS . md5( $category );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return self::cached_products( $cached );
		}

		$products = array();

		foreach ( '' === $category ? $this->api->all_products() : $this->api->products( $category ) as $row ) {
			$id = is_array( $row ) && is_string( $row['id'] ?? null ) ? $row['id'] : '';

			if ( '' !== $id ) {
				$products[] = array(
					'id'       => $id,
					'title'    => mb_substr( sanitize_text_field( (string) ( $row['name'] ?? $id ) ), 0, 191 ),
					'category' => sanitize_text_field( (string) ( $row['category'] ?? '' ) ),
				);
			}
		}

		usort( $products, static fn( array $a, array $b ): int => strnatcasecmp( $a['title'], $b['title'] ) );
		set_transient( $key, $products, 12 * HOUR_IN_SECONDS );

		return $products;
	}

	/**
	 * The catalogue's categories, by name.
	 *
	 * @return list<array{id: string, name: string}>
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	public function categories(): array {
		$cached = get_transient( self::CATEGORIES );

		if ( is_array( $cached ) ) {
			return self::cached_categories( $cached );
		}

		$categories = array();

		foreach ( $this->api->categories() as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) && is_string( $row['name'] ?? null ) ) {
				$categories[] = array(
					'id'   => $row['id'],
					'name' => mb_substr( sanitize_text_field( $row['name'] ), 0, 100 ),
				);
			}
		}

		usort( $categories, static fn( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] ) );
		set_transient( self::CATEGORIES, $categories, HOUR_IN_SECONDS );

		return $categories;
	}

	/**
	 * What the administrator can pick from a product (phase 78, ADR-137): all
	 * of it in one base product.
	 *
	 * - The sizes are each SKU's size, or every size it offers as an option
	 *   (clothing is one SKU in all sizes), in order (SizeOrder).
	 * - The first axis is every combination of the colour and the other
	 *   choices that differ (frame, glaze, mount, wrap …), their values joined
	 *   by " / ", so no SKU is lost; "Standard" without any.
	 * - When every combination and size has the same print areas, they are the
	 *   sides, as before. Otherwise the product is grouped (ADR-115): the
	 *   combinations that never disagree on a size's print areas share their
	 *   sides, and their sizes form format groups of one shape.
	 *
	 * Only SKUs with mockups by the owner's list are used (step 79.2,
	 * ADR-138); the others are in `removed` with why (`none`, `unknown`, or
	 * `no_area` for an SKU without a print area). A print area without a size
	 * gets the SKU's own dimensions. `sku_regions` holds where each SKU used
	 * is made. `warnings` holds what else was left out (step 79.5, ADR-141);
	 * the list's mockup areas are never the sides cut at MAX_SIDES.
	 *
	 * @param string $ref   Catalogue product.
	 * @param int    $group Not used: everything is one base product.
	 * @return array{name: string, description: string, image: string, colors: list<array{name: string, hex: string}>, sizes: list<string>, sides: list<array<string, mixed>>, variants: array<string, array<string, string>>, flat: bool, grouped: bool, axes: array{color: string, size: string}, duplicates: int, left_out: int, options: list<array{name: string, value: string}>, removed: array<string, string>, sku_regions: array<string, list<string>>, warnings: list<array{code: string, name: string, width_mm: int, height_mm: int, sizes: list<string>}>}
	 * @throws ProdigiException When Prodigi refuses or fails, or the product cannot be a base product.
	 */
	public function choice( string $ref, int $group = 0 ): array {
		unset( $group );

		$product = $this->api->product( $ref );
		$rows    = array_values( array_filter( $this->api->variants( $ref ), 'is_array' ) );

		// Step 79.5 (ADR-141): a list cut at the most rows may miss SKUs.
		$warnings = $this->api->capped() ? array( self::warning( self::WARN_ROWS, '' ) ) : array();

		if ( array() === $rows ) {
			self::fail( ProdigiException::NO_SKUS );
		}

		// Step 79.2 (ADR-138): only SKUs with mockups by the owner's list; the others are listed with why.
		$removed = array();
		$usable  = array();

		foreach ( $rows as $row ) {
			$sku = self::sku_of( $row );

			if ( '' === $sku ) {
				continue;
			}

			$status = ProdigiScenes::status( $ref, $sku );

			if ( ProdigiScenes::USABLE !== $status ) {
				$removed[ $sku ] = $status;
			} elseif ( array() === self::areas( $row ) ) {
				$removed[ $sku ] = self::NO_AREA;
			} else {
				$usable[] = $row;
			}
		}

		if ( array() === $usable && ! in_array( self::NO_AREA, $removed, true ) ) {
			self::fail( ProdigiException::NO_MOCKUPS );
		}

		$rows       = $usable;
		$listed     = array_values( array_unique( array_merge( ...array_map( static fn( array $row ): array => ProdigiScenes::areas( $ref, self::sku_of( $row ) ), $rows ) ) ) );
		$axes       = self::axes( $rows );
		$map        = array();
		$geo        = array();
		$areas      = array();
		$sizes      = array();
		$names      = array();
		$regions    = array();
		$duplicates = 0;

		foreach ( $rows as $row ) {
			$sku = self::sku_of( $row );
			$own = self::areas( $row );

			$regions[ $sku ] = self::regions_of( $row );

			foreach ( self::values_of( $row, $axes ) as $full ) {
				$value = $names[ $full ] ?? self::unique_name( $full, $names );

				foreach ( self::sizes_of( $row ) as $size ) {
					if ( isset( $map[ $value ][ $size ] ) ) {
						++$duplicates;
						continue;
					}

					$full_values = ! isset( $map[ $value ] ) && count( $map ) >= BaseProduct::MAX_COLORS;
					$full_sizes  = ! in_array( $size, $sizes, true ) && count( $sizes ) >= BaseProduct::MAX_SIZES;

					if ( $full_values || $full_sizes ) {
						continue;
					}

					$names[ $full ]         = $value;
					$map[ $value ][ $size ] = $sku;
					$geo[ $value ][ $size ] = $own;
					$area                   = array_sum( array_map( static fn( array $one ): float => $one[1] * $one[2], $own ) );
					$areas[ $size ]         = min( $areas[ $size ] ?? $area, $area );

					if ( ! in_array( $size, $sizes, true ) ) {
						$sizes[] = $size;
					}
				}
			}
		}

		if ( array() === $map ) {
			self::fail( ProdigiException::INVALID );
		}

		$sizes  = SizeOrder::sort( $sizes, $areas );
		$shapes = array();

		foreach ( $geo as $by_size ) {
			foreach ( $by_size as $own ) {
				$shapes[ (string) wp_json_encode( $own ) ] = $own;
			}
		}

		$grouped = 1 < count( $shapes );
		$sides   = $grouped ? self::format_sides( $geo, $map, $sizes, $warnings ) : self::sides( array_values( $shapes )[0] ?? array(), $listed, $warnings );
		$all     = array_sum( array_map( 'count', $map ) );

		if ( $grouped ) {
			$map   = self::covered( $map, $sides );
			$sizes = array_values( array_filter( $sizes, static fn( string $size ): bool => array() !== array_filter( $map, static fn( array $by_size ): bool => isset( $by_size[ $size ] ) ) ) );
		}

		if ( array() === $sides || array() === $map ) {
			self::fail( ProdigiException::INVALID );
		}

		$colors = array();

		foreach ( array_keys( $map ) as $value ) {
			$colors[] = array(
				'name' => (string) $value,
				'hex'  => '#ffffff',
			);
		}

		return array(
			'name'        => mb_substr( trim( sanitize_text_field( (string) ( $product['name'] ?? $ref ) ) ), 0, 191 ),
			'description' => PrintfulCatalog::description( (string) ( $product['description'] ?? '' ) ),
			'image'       => '',
			'colors'      => $colors,
			'sizes'       => $sizes,
			'sides'       => $sides,
			'variants'    => $map,
			'flat'        => true,
			'grouped'     => $grouped,
			'axes'        => array(
				'color' => self::axis_label( $axes ),
				'size'  => __( 'Size', 'merchboard' ),
			),
			'duplicates'  => $duplicates,
			'left_out'    => $all - array_sum( array_map( 'count', $map ) ),
			'options'     => array(),
			'removed'     => $removed,
			'sku_regions' => array_intersect_key( $regions, array_flip( array_merge( ...array_map( 'array_values', array_values( $map ) ) ) ) ),
			'warnings'    => $warnings,
		);
	}

	/**
	 * A warning of what an import left out (step 79.5, ADR-141).
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param string   $code      One of the WARN_ codes.
	 * @param string   $name      The side or group.
	 * @param float    $width_mm  Its print width in mm, 0 when not known.
	 * @param float    $height_mm Its print height in mm, 0 when not known.
	 * @param string[] $sizes     The sizes it would have covered.
	 * @return array{code: string, name: string, width_mm: int, height_mm: int, sizes: list<string>}
	 */
	private static function warning( string $code, string $name, float $width_mm = 0.0, float $height_mm = 0.0, array $sizes = array() ): array {
		return array(
			'code'      => $code,
			'name'      => $name,
			'width_mm'  => (int) round( $width_mm ),
			'height_mm' => (int) round( $height_mm ),
			'sizes'     => $sizes,
		);
	}

	/**
	 * Where Prodigi makes an SKU (v5 `manufacturingRegions`): its codes, e.g. EU, GB, DE.
	 *
	 * @param array<mixed> $row The SKU.
	 * @return list<string>
	 */
	private static function regions_of( array $row ): array {
		$codes = array();

		foreach ( is_array( $row['manufacturingRegions'] ?? null ) ? $row['manufacturingRegions'] : array() as $code ) {
			$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';

			if ( 1 === preg_match( '/^[A-Z]{2}$/D', $code ) && ! in_array( $code, $codes, true ) ) {
				$codes[] = $code;
			}
		}

		return $codes;
	}

	/**
	 * Nothing is rendered: a Prodigi base product is flat.
	 *
	 * @param array<string, mixed> $import Import data.
	 * @return list<string>
	 */
	public function render_kinds( array $import ): array {
		unset( $import );

		return array();
	}

	/**
	 * Never called: see render_kinds().
	 *
	 * @param string               $kind   Render.
	 * @param array<string, mixed> $import Import data.
	 * @throws ProdigiException Always.
	 */
	public function render( string $kind, array $import ): string {
		unset( $kind, $import );

		self::fail( ProdigiException::INVALID );
	}

	/**
	 * Never called: see render_kinds().
	 *
	 * @param string               $key    Render.
	 * @param array<string, mixed> $import Import data.
	 * @return array{status: string, error?: string, note?: string, images?: array<int|string, array<string, string>>}
	 */
	public function check( string $key, array $import ): array {
		unset( $key, $import );

		return array(
			'status' => 'failed',
			'error'  => 'no render',
		);
	}

	/**
	 * Never called: see render_kinds().
	 *
	 * @param string $key Render.
	 * @return array<string, mixed>
	 */
	public function render_answer( string $key ): array {
		unset( $key );

		return array();
	}

	/**
	 * A file Prodigi returned.
	 *
	 * @param string $url URL.
	 * @throws ProdigiException When it cannot be downloaded.
	 */
	public function download( string $url ): string {
		return $this->api->download( $url );
	}

	/**
	 * Seconds between two looks at a pending render.
	 */
	public function poll_delay(): int {
		return self::POLL_DELAY;
	}

	/**
	 * Prodigi's answers about a product.
	 *
	 * @param string $ref Catalogue product.
	 * @return array<string, mixed>
	 * @throws ProdigiException When Prodigi refuses or fails.
	 */
	public function diagnose( string $ref ): array {
		return array(
			'GET /catalogue/products/' . $ref => $this->api->product( $ref ),
			'GET /catalogue/products/' . $ref . '/variants' => $this->api->variants( $ref ),
		);
	}

	/**
	 * The products with an SKU with mockups by the owner's list (step 79.2),
	 * each with how many of the list's SKUs can be used of how many.
	 *
	 * @param list<array{id: string, title: string, category: string}> $products Products.
	 * @return list<array{id: string, title: string, category: string, usable: int, total: int, places: array<string, int>}>
	 */
	public static function with_mockups( array $products ): array {
		$offered = array();

		foreach ( $products as $product ) {
			if ( ProdigiScenes::none( $product['id'] ) ) {
				continue;
			}

			$skus      = ProdigiScenes::skus( $product['id'] );
			$offered[] = array_merge(
				$product,
				array(
					'usable' => count( array_filter( $skus ) ),
					'total'  => count( $skus ),
					// Step 79.3: how many usable SKUs are made where, for the import list's choice of places.
					'places' => ProdigiScenes::place_counts( $product['id'] ),
				)
			);
		}

		return $offered;
	}

	/**
	 * The cached search, read like Prodigi's answer.
	 *
	 * @param array<mixed> $cached Cached value.
	 * @return list<array{id: string, title: string, category: string}>
	 */
	private static function cached_products( array $cached ): array {
		$products = array();

		foreach ( $cached as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) && is_string( $row['title'] ?? null ) ) {
				$products[] = array(
					'id'       => $row['id'],
					'title'    => $row['title'],
					'category' => is_string( $row['category'] ?? null ) ? $row['category'] : '',
				);
			}
		}

		return $products;
	}

	/**
	 * The cached categories, read like Prodigi's answer.
	 *
	 * @param array<mixed> $cached Cached value.
	 * @return list<array{id: string, name: string}>
	 */
	private static function cached_categories( array $cached ): array {
		$categories = array();

		foreach ( $cached as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) && is_string( $row['name'] ?? null ) ) {
				$categories[] = array(
					'id'   => $row['id'],
					'name' => $row['name'],
				);
			}
		}

		return $categories;
	}

	/**
	 * An SKU's id.
	 *
	 * @param array<mixed> $row SKU.
	 */
	private static function sku_of( array $row ): string {
		$sku = is_string( $row['id'] ?? null ) ? $row['id'] : ( is_string( $row['sku'] ?? null ) ? $row['sku'] : '' );

		return mb_substr( trim( $sku ), 0, 100 );
	}

	/**
	 * An SKU's print areas with a size: Prodigi's, else the SKU's own
	 * dimensions when the area has no size at all (phase 78: wall stickers
	 * name no print size). An area with one edge only is left out.
	 *
	 * @param array<mixed> $variant SKU.
	 * @return list<array{0: string, 1: float, 2: float, 3: int}> Name, width and height in mm, dpi.
	 */
	private static function areas( array $variant ): array {
		$areas      = array();
		$dimensions = is_array( $variant['dimensions'] ?? null ) ? $variant['dimensions'] : array();
		$own        = array();

		foreach ( array( 'width', 'height' ) as $edge ) {
			$own[ $edge ] = is_array( $dimensions[ $edge ] ?? null ) && is_numeric( $dimensions[ $edge ]['mm'] ?? null ) ? (float) $dimensions[ $edge ]['mm'] : 0.0;
		}

		foreach ( is_array( $variant['printAreas'] ?? null ) ? $variant['printAreas'] : array() as $area ) {
			if ( ! is_array( $area ) || ! is_string( $area['name'] ?? null ) || '' === trim( $area['name'] ) ) {
				continue;
			}

			$sized = is_numeric( $area['widthMm'] ?? null ) || is_numeric( $area['heightMm'] ?? null );

			// Only an area without any size is the SKU's own (a journal's spine has a height only: its width depends on the pages).
			$width  = is_numeric( $area['widthMm'] ?? null ) ? (float) $area['widthMm'] : ( $sized ? 0.0 : $own['width'] );
			$height = is_numeric( $area['heightMm'] ?? null ) ? (float) $area['heightMm'] : ( $sized ? 0.0 : $own['height'] );

			if ( $width > 0 && $height > 0 ) {
				$areas[] = array( $area['name'], $width, $height, is_numeric( $area['recommendedDpi'] ?? null ) ? (int) $area['recommendedDpi'] : self::DPI );
			}
		}

		return $areas;
	}

	/**
	 * The sides of print areas: each one, at the highest resolution up to
	 * the recommended one that gives a print file the designer can make.
	 * At most MAX_SIDES: the list's mockup areas are kept first, so the
	 * mockups are made on a print area that has a design field (step 79.5,
	 * ADR-141); the sides keep Prodigi's order. What is left out is warned of.
	 *
	 * @phpstan-param list<string> $listed
	 *
	 * @param list<array{0: string, 1: float, 2: float, 3: int}>                                          $areas    Print areas.
	 * @param string[]                                                                                    $listed   The list's mockup areas of the SKUs.
	 * @param list<array{code: string, name: string, width_mm: int, height_mm: int, sizes: list<string>}> $warnings What was left out, added to.
	 * @return list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, mm: array{0: float, 1: float}}>
	 */
	private static function sides( array $areas, array $listed, array &$warnings ): array {
		$keep = array_slice( array_keys( array_filter( $areas, static fn( array $area ): bool => in_array( $area[0], $listed, true ) ) ), 0, self::MAX_SIDES );

		foreach ( array_keys( $areas ) as $at ) {
			if ( count( $keep ) < self::MAX_SIDES && ! in_array( $at, $keep, true ) ) {
				$keep[] = $at;
			}
		}

		$sides = array();

		foreach ( $areas as $at => [ $placement, $width_mm, $height_mm, $wanted ] ) {
			$name = self::side_name( $placement );

			if ( ! in_array( $at, $keep, true ) ) {
				$warnings[] = self::warning( self::WARN_SIDES, '' === $name ? $placement : $name, $width_mm, $height_mm );
				continue;
			}

			$side = self::side( $placement, $name, $width_mm, $height_mm, $wanted );

			if ( null === $side ) {
				$warnings[] = self::warning( self::WARN_TOO_LARGE, '' === $name ? $placement : $name, $width_mm, $height_mm );
				continue;
			}

			$sides[] = $side;
		}

		return $sides;
	}

	/**
	 * A print area as a side, or null when it cannot be one.
	 *
	 * @param string $placement Prodigi's print area.
	 * @param string $name      The side's name.
	 * @param float  $width_mm  Width in mm.
	 * @param float  $height_mm Height in mm.
	 * @param int    $wanted    Prodigi's recommended dpi.
	 * @return array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, mm: array{0: float, 1: float}}|null
	 */
	private static function side( string $placement, string $name, float $width_mm, float $height_mm, int $wanted ): ?array {
		$mm_w = (int) round( $width_mm );
		$mm_h = (int) round( $height_mm );

		if ( '' === $name || $mm_w < 1 || $mm_h < 1 || max( $mm_w, $mm_h ) > BaseView::MAX_MM ) {
			return null;
		}

		// The print file: at most MAX_PRINT_EDGE pixels long and MAX_PRINT_AREA pixels in all (phase 78).
		$by_edge = (int) floor( DesignerFiles::MAX_PRINT_EDGE * 25.4 / max( $mm_w, $mm_h ) );
		$by_area = (int) floor( sqrt( DesignerFiles::MAX_PRINT_AREA / ( ( $mm_w / 25.4 ) * ( $mm_h / 25.4 ) ) ) );
		$dpi     = max( BaseView::MIN_DPI, min( BaseView::MAX_DPI, $wanted, $by_edge, $by_area ) );
		$width   = (int) round( $mm_w * $dpi / 25.4 );
		$height  = (int) round( $mm_h * $dpi / 25.4 );

		// Rounding the pixels up can pass the limit by a few (a 665 × 970 mm canvas): one dpi less then.
		while ( ! DesignerFiles::print_fits( $width, $height ) && $dpi > BaseView::MIN_DPI ) {
			--$dpi;
			$width  = (int) round( $mm_w * $dpi / 25.4 );
			$height = (int) round( $mm_h * $dpi / 25.4 );
		}

		if ( ! DesignerFiles::print_fits( $width, $height ) ) {
			return null;
		}

		return array(
			'placement' => $placement,
			'name'      => $name,
			'width_mm'  => $mm_w,
			'height_mm' => $mm_h,
			'dpi'       => $dpi,
			'width'     => $width,
			'height'    => $height,
			'mm'        => array( $width_mm, $height_mm ),
		);
	}

	/**
	 * A print area's name as a side's: "neck_label" becomes "Neck label".
	 *
	 * @param string $placement Prodigi's print area.
	 */
	private static function side_name( string $placement ): string {
		return mb_substr( trim( sanitize_text_field( ucfirst( str_replace( array( '_', '-' ), ' ', $placement ) ) ) ), 0, 60 );
	}

	/**
	 * The sides of a product whose sizes differ in print areas (ADR-115, phase
	 * 78): the values that never disagree on a size's print areas share their
	 * sides (the most sizes first), and each such set's sizes form format
	 * groups of one shape (FormatGroups). Each group's print area is a side
	 * with the print size of its largest size and each size's own (`formats`).
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param array<string, array<string, list<array{0: string, 1: float, 2: float, 3: int}>>>            $geo   Print areas by value and size.
	 * @param array<string, array<string, string>>                                                        $map   SKU by value and size.
	 * @param string[]                                                                                    $sizes The sizes in order.
	 * @param list<array{code: string, name: string, width_mm: int, height_mm: int, sizes: list<string>}> $warnings What was left out, added to (step 79.5).
	 * @return list<array<string, mixed>>
	 */
	private static function format_sides( array $geo, array $map, array $sizes, array &$warnings ): array {
		$values = array_map( 'strval', array_keys( $geo ) );

		usort( $values, static fn( string $a, string $b ): int => count( $geo[ $b ] ) <=> count( $geo[ $a ] ) );

		$sets = array();

		foreach ( $values as $value ) {
			foreach ( $sets as $at => $set ) {
				if ( self::agree( $set['geo'], $geo[ $value ] ) ) {
					$sets[ $at ]['geo']     += $geo[ $value ];
					$sets[ $at ]['values'][] = $value;
					continue 2;
				}
			}

			$sets[] = array(
				'geo'    => $geo[ $value ],
				'values' => array( $value ),
			);
		}

		$order  = array_map( 'strval', array_keys( $map ) );
		$sides  = array();
		$number = 0;

		foreach ( $sets as $set ) {
			$own = array();

			foreach ( $sizes as $size ) {
				$list = array();

				foreach ( $set['geo'][ $size ] ?? array() as $area ) {
					$list[] = array(
						'placement' => (string) $area[0],
						'mm'        => array( (float) $area[1], (float) $area[2] ),
					);
				}

				if ( array() !== $list ) {
					$own[ $size ] = $list;
				}
			}

			$colors = array_values( array_intersect( $order, $set['values'] ) );
			$groups = FormatGroups::of( $own, static fn( string $largest, string $size ): float => FormatGroups::shape_apart( $own[ $largest ], $own[ $size ] ), GelatoCatalog::SHAPE_TOLERANCE );

			foreach ( $groups as $group ) {
				$largest = $group['largest'];
				$areas   = $set['geo'][ $largest ];
				$found   = array();
				++$number;

				foreach ( $areas as $at => [ $placement, $width_mm, $height_mm, $wanted ] ) {
					/* translators: 1: a side, e.g. "Front"; 2: the number of a group of sizes with one shape. */
					$label = 1 < count( $areas ) ? sprintf( __( '%1$s – format %2$d', 'merchboard' ), self::side_name( $placement ), $number ) : sprintf( /* translators: %d: the number of a group of sizes with one shape. */ __( 'Format %d', 'merchboard' ), $number );
					$side  = self::side( $placement, mb_substr( $label, 0, 60 ), $width_mm, $height_mm, $wanted );

					if ( null === $side ) {
						$warnings[] = self::warning( self::WARN_TOO_LARGE, mb_substr( $label, 0, 60 ), $width_mm, $height_mm, $group['sizes'] );
						continue;
					}

					$formats = array();

					foreach ( $group['sizes'] as $size ) {
						$formats[ $size ] = array(
							'width_mm'  => round( $set['geo'][ $size ][ $at ][1], 1 ),
							'height_mm' => round( $set['geo'][ $size ][ $at ][2], 1 ),
						);
					}

					$found[] = array_merge(
						$side,
						array(
							'sizes'   => $group['sizes'],
							'colors'  => $colors,
							'group'   => 'g' . $number,
							'variant' => $map[ $colors[0] ?? '' ][ $largest ] ?? '',
							'formats' => $formats,
						)
					);
				}

				// A group comes whole or not at all: its sizes are then left out (choice() counts them).
				if ( count( $sides ) + count( $found ) <= BaseProduct::MAX_VIEWS ) {
					$sides = array_merge( $sides, $found );
				} else {
					/* translators: %d: the number of a group of sizes with one shape. */
					$warnings[] = self::warning( self::WARN_VIEWS, sprintf( __( 'Format %d', 'merchboard' ), $number ), 0.0, 0.0, $group['sizes'] );
				}
			}
		}

		return $sides;
	}

	/**
	 * The SKUs that a side covers: a value at a size with no side (beyond
	 * BaseProduct::MAX_VIEWS, or whose print areas are refused) cannot be designed.
	 *
	 * @param array<string, array<string, string>> $map   SKU by value and size.
	 * @param list<array<string, mixed>>           $sides Format sides.
	 * @return array<string, array<string, string>>
	 */
	private static function covered( array $map, array $sides ): array {
		$covered = array();

		foreach ( $sides as $side ) {
			foreach ( is_array( $side['colors'] ?? null ) ? $side['colors'] : array() as $value ) {
				foreach ( is_array( $side['sizes'] ?? null ) ? $side['sizes'] : array() as $size ) {
					if ( isset( $map[ (string) $value ][ (string) $size ] ) ) {
						$covered[ (string) $value ][ (string) $size ] = $map[ (string) $value ][ (string) $size ];
					}
				}
			}
		}

		// In the product's order.
		$ordered = array();

		foreach ( $map as $value => $by_size ) {
			foreach ( $by_size as $size => $sku ) {
				if ( isset( $covered[ $value ][ $size ] ) ) {
					$ordered[ $value ][ $size ] = $sku;
				}
			}
		}

		return $ordered;
	}

	/**
	 * Whether two values never disagree on a size's print areas.
	 *
	 * @param array<string, list<array{0: string, 1: float, 2: float, 3: int}>> $one   Print areas by size.
	 * @param array<string, list<array{0: string, 1: float, 2: float, 3: int}>> $other Print areas by size.
	 */
	private static function agree( array $one, array $other ): bool {
		foreach ( $other as $size => $areas ) {
			if ( isset( $one[ $size ] ) && $one[ $size ] !== $areas ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The choices besides the size whose values differ between the SKUs or
	 * within one (a canvas's wrap is an option of its SKU): the colour first,
	 * then the others in Prodigi's order.
	 *
	 * @param list<array<mixed>> $rows SKUs.
	 * @return list<string>
	 */
	private static function axes( array $rows ): array {
		$seen = array();

		foreach ( $rows as $row ) {
			foreach ( array( 'attributes', 'attributeOptions' ) as $field ) {
				foreach ( is_array( $row[ $field ] ?? null ) ? $row[ $field ] : array() as $name => $value ) {
					$name = (string) $name;

					if ( 1 === preg_match( '/^sizes?$/i', $name ) ) {
						continue;
					}

					foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
						if ( is_scalar( $one ) && '' !== trim( (string) $one ) ) {
							$seen[ $name ][ self::display( (string) $one, $name ) ] = true;
						}
					}
				}
			}
		}

		$axes   = array_map( 'strval', array_keys( array_filter( $seen, static fn( array $values ): bool => count( $values ) > 1 ) ) );
		$colour = array_values( array_filter( $axes, static fn( string $name ): bool => 1 === preg_match( '/^colou?r$/i', $name ) ) );
		$axes   = array_merge( $colour, array_values( array_diff( $axes, $colour ) ) );

		// A choice the others and the size always decide (the paper's weight by the paper) only makes names longer.
		for ( $at = count( $axes ) - 1; $at >= 0; $at-- ) {
			if ( ! in_array( $axes[ $at ], $colour, true ) && self::decided( $rows, $axes[ $at ], array_values( array_diff( $axes, array( $axes[ $at ] ) ) ) ) ) {
				array_splice( $axes, $at, 1 );
			}
		}

		return $axes;
	}

	/**
	 * Whether a choice that is never an option within an SKU is decided by
	 * one other choice that every SKU has, with each SKU's sizes (the paper's
	 * weight by the paper).
	 *
	 * @phpstan-param list<string> $others
	 *
	 * @param list<array<mixed>> $rows   SKUs.
	 * @param string             $axis   The choice.
	 * @param string[]           $others The other choices.
	 */
	private static function decided( array $rows, string $axis, array $others ): bool {
		foreach ( $others as $other ) {
			$by = array();

			foreach ( $rows as $row ) {
				$own   = self::options_of( $row, $axis );
				$value = self::options_of( $row, $other );

				// An option within an SKU is the customer's choice; an SKU without the other one (a frame without a mount has no mount colour) would be named by what is missing.
				if ( count( $own ) > 1 || array( '' ) === $value ) {
					continue 2;
				}

				$key = (string) wp_json_encode( array( $value, self::sizes_of( $row ) ) );

				if ( isset( $by[ $key ] ) && $by[ $key ] !== $own[0] ) {
					continue 2;
				}

				$by[ $key ] = $own[0];
			}

			return true;
		}

		return false;
	}

	/**
	 * The values an SKU has on the first axis: every combination of its
	 * choices, joined by " / ", or "Standard" without any. Not cut to length.
	 *
	 * @phpstan-param list<string> $axes
	 *
	 * @param array<mixed> $row  SKU.
	 * @param string[]     $axes The choices.
	 * @return list<string>
	 */
	private static function values_of( array $row, array $axes ): array {
		$names = array( array() );

		foreach ( $axes as $axis ) {
			$next = array();

			foreach ( $names as $parts ) {
				foreach ( self::options_of( $row, $axis ) as $option ) {
					$next[] = '' === $option ? $parts : array_merge( $parts, array( $option ) );
				}
			}

			$names = $next;
		}

		return array_values( array_unique( array_map( static fn( array $parts ): string => array() === $parts ? GelatoCatalog::STANDARD_COLOR : implode( ' / ', $parts ), $names ) ) );
	}

	/**
	 * An SKU's values of a choice: its options when it offers several, else
	 * its own value, else '' (none).
	 *
	 * @param array<mixed> $row  SKU.
	 * @param string       $axis The choice.
	 * @return non-empty-list<string>
	 */
	private static function options_of( array $row, string $axis ): array {
		$options = is_array( $row['attributeOptions'] ?? null ) && is_array( $row['attributeOptions'][ $axis ] ?? null ) ? $row['attributeOptions'][ $axis ] : array();
		$list    = array();

		foreach ( $options as $option ) {
			if ( is_scalar( $option ) && '' !== trim( (string) $option ) ) {
				$list[] = self::display( (string) $option, $axis );
			}
		}

		$list = array_values( array_unique( $list ) );

		if ( count( $list ) > 1 ) {
			return $list;
		}

		$own = is_array( $row['attributes'] ?? null ) && is_scalar( $row['attributes'][ $axis ] ?? null ) ? trim( (string) $row['attributes'][ $axis ] ) : '';

		return array( '' !== $own ? self::display( $own, $axis ) : ( $list[0] ?? '' ) );
	}

	/**
	 * A value as creators and customers read it (phase 78): Prodigi's codes
	 * get names ("bap" is "Budget art paper", "170gsm" is "170 g/m²"), and
	 * the rest starts with a capital ("acrylic / perspex" is "Acrylic").
	 *
	 * @param string $value Prodigi's value.
	 * @param string $axis  The choice it belongs to, e.g. `paperType`.
	 */
	private static function display( string $value, string $axis = '' ): string {
		$text = trim( sanitize_text_field( $value ) );
		$code = strtolower( $text );

		if ( 1 === preg_match( '/^(\d+)\s*gsm$/', $code, $match ) ) {
			/* translators: %d: grams per square metre of a paper. */
			return sprintf( __( '%d g/m²', 'merchboard' ), (int) $match[1] );
		}

		$name = match ( strtolower( $axis ) . '|' . $code ) {
			'papertype|bap'                  => __( 'Budget art paper', 'merchboard' ),
			'papertype|ema'                  => __( 'Enhanced matte art paper', 'merchboard' ),
			'papertype|hge'                  => __( 'Hahnemühle German etching', 'merchboard' ),
			'papertype|hpr'                  => __( 'Hahnemühle photo rag', 'merchboard' ),
			'papertype|lpp'                  => __( 'Lustre photo paper', 'merchboard' ),
			'papertype|sap'                  => __( 'Smooth art paper', 'merchboard' ),
			'papertype|cpwp'                 => __( 'Cold press watercolour paper', 'merchboard' ),
			'papertype|standard canvas (sc)' => __( 'Standard canvas', 'merchboard' ),
			'wrap|imagewrap'                 => __( 'Image wrap', 'merchboard' ),
			'wrap|mirrorwrap'                => __( 'Mirror wrap', 'merchboard' ),
			'wrap|black'                     => __( 'Black edges', 'merchboard' ),
			'wrap|white'                     => __( 'White edges', 'merchboard' ),
			'glaze|acrylic / perspex'        => __( 'Acrylic', 'merchboard' ),
			'glaze|float glass'              => __( 'Float glass', 'merchboard' ),
			'glaze|motheye'                  => __( 'Motheye acrylic', 'merchboard' ),
			'glaze|none'                     => __( 'No glaze', 'merchboard' ),
			'mount|no mount / mat'           => __( 'No mount', 'merchboard' ),
			'mount|2.4mm'                    => __( '2.4 mm mount', 'merchboard' ),
			'frame|rolled / no frame'        => __( 'No frame', 'merchboard' ),
			default                          => null,
		};

		return $name ?? mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/**
	 * A value's name of at most BaseProduct::MAX_COLOR_LENGTH characters, numbered when a longer one
	 * cut to the same name is there already.
	 *
	 * @param string                $full  The whole name.
	 * @param array<string, string> $names Whole name => name given.
	 */
	private static function unique_name( string $full, array $names ): string {
		$taken = array_flip( $names );
		$name  = trim( mb_substr( $full, 0, BaseProduct::MAX_COLOR_LENGTH ) );

		for ( $number = 2; isset( $taken[ $name ] ); $number++ ) {
			$suffix = ' (' . $number . ')';
			$name   = trim( mb_substr( $full, 0, BaseProduct::MAX_COLOR_LENGTH - mb_strlen( $suffix ) ) ) . $suffix;
		}

		return $name;
	}

	/**
	 * The name of the first axis, e.g. "Colour / Frame / Glaze".
	 *
	 * @phpstan-param list<string> $axes
	 *
	 * @param string[] $axes The choices.
	 */
	private static function axis_label( array $axes ): string {
		$labels = array_map(
			static fn( string $axis ): string => match ( strtolower( $axis ) ) {
				'color', 'colour'  => __( 'Colour', 'merchboard' ),
				'frame'            => __( 'Frame', 'merchboard' ),
				'glaze'            => __( 'Glaze', 'merchboard' ),
				'mount'            => __( 'Mount', 'merchboard' ),
				'mountcolor'       => __( 'Mount colour', 'merchboard' ),
				'wrap'             => __( 'Wrap', 'merchboard' ),
				'papertype'        => __( 'Paper', 'merchboard' ),
				'substrateweight'  => __( 'Paper weight', 'merchboard' ),
				'finish'           => __( 'Finish', 'merchboard' ),
				'style'            => __( 'Style', 'merchboard' ),
				'edge'             => __( 'Edge', 'merchboard' ),
				'brand'            => __( 'Brand', 'merchboard' ),
				'gender'           => __( 'Fit', 'merchboard' ),
				default            => self::display( $axis ),
			},
			$axes
		);

		return array() === $labels ? __( 'Colour', 'merchboard' ) : mb_substr( implode( ' / ', $labels ), 0, 60 );
	}

	/**
	 * An SKU's sizes: every size it offers as an option (clothing), else its
	 * own one.
	 *
	 * @param array<mixed> $row SKU.
	 * @return list<string>
	 */
	private static function sizes_of( array $row ): array {
		$options = is_array( $row['attributeOptions'] ?? null ) && is_array( $row['attributeOptions']['size'] ?? null ) ? $row['attributeOptions']['size'] : array();
		$list    = array();

		foreach ( $options as $option ) {
			$name = is_scalar( $option ) ? self::size_name( (string) $option ) : '';

			if ( '' !== $name && ! in_array( $name, $list, true ) ) {
				$list[] = $name;
			}
		}

		if ( count( $list ) > 1 ) {
			return $list;
		}

		$own = self::size_of( $row );

		return '' === $own ? array() : array( $own );
	}

	/**
	 * An SKU's own size: its label, its attribute, or its own id.
	 *
	 * @param array<mixed> $row SKU.
	 */
	private static function size_of( array $row ): string {
		$label = is_array( $row['sizeLabel'] ?? null ) ? ( $row['sizeLabel']['metric'] ?? $row['sizeLabel']['imperial'] ?? null ) : null;
		$value = is_string( $label ) ? $label : ( self::attribute( $row, '/^size$/i' ) ?? self::sku_of( $row ) );

		return self::size_name( $value );
	}

	/**
	 * A size's name as stored (ADR-115), clothing sizes in capitals.
	 *
	 * @param string $value Prodigi's size.
	 */
	private static function size_name( string $value ): string {
		$name = BaseProduct::size_name( $value );

		return null === SizeOrder::rank( $name ) ? $name : strtoupper( $name );
	}

	/**
	 * An attribute's value, or null.
	 *
	 * @param array<mixed> $row  SKU.
	 * @param string       $name Pattern of the attribute's name.
	 */
	private static function attribute( array $row, string $name ): ?string {
		foreach ( is_array( $row['attributes'] ?? null ) ? $row['attributes'] : array() as $key => $value ) {
			if ( 1 === preg_match( $name, (string) $key ) && is_scalar( $value ) && '' !== (string) $value ) {
				return (string) $value;
			}
		}

		return null;
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason ProdigiException reason.
	 * @throws ProdigiException Always.
	 */
	private static function fail( string $reason ): never {
		throw new ProdigiException( $reason );
	}
}
