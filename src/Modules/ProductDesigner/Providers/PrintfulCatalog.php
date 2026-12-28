<?php
/**
 * Printful's catalog for base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-081 (step 30.12, catalog import from review 30.15): the administrator
 * searches Printful's catalog (title, type, brand or model, optionally in a
 * category with its subcategories) and picks a product. Its colours (name
 * and colour code), sizes and placements with the print file's size in
 * millimetres at its dpi are offered to tick. The blank photos and print
 * areas come from two tasks of the mockup generator (CatalogImport): every
 * picked colour with a transparent file in each placement, and the first
 * colour with a marker per placement. The catalog list and the categories
 * are cached for an hour.
 *
 * Europe first (the owner's choice 2026-10-31): v2 lists only products sold
 * in Europe that can be sent to Denmark, and only variants in stock in Europe
 * are offered. A v2 call that fails, other than 429, falls back on v1, where
 * the list is unfiltered (limited_to_eu() tells) and the variants' own
 * availability_status decides. "Europe" is Printful's selling region: its
 * docs do not promise production inside the EU.
 *
 * A marker must fill the whole print area, and v2 refuses a file whose shape
 * differs from its position by more than 2 %, so a base product's renders stay
 * on v1 (real answers 2026-10-31). The designs' mockups use v2.
 *
 * An all-over product (cut-and-sew, sublimation) has no photo to measure:
 * the creator designs on the flat sewing pattern (flat sides, ADR-081) and
 * Printful sews the design into mockups afterwards. Such a product is
 * imported only through v2, which alone gives its templates. Its print size
 * can depend on the size (a pillow), so its sizes are offered in groups with
 * the same print sizes, one group per base product.
 */
class PrintfulCatalog implements CatalogRenderer {

	public const SOURCE = 'printful';

	/**
	 * The resolution a phone model's print size is counted in (step 86.1).
	 */
	public const MODEL_DPI = 300;

	/**
	 * The cached catalog (transient).
	 */
	public const CACHE = 'merchboard_printful_catalog';

	/**
	 * The cached categories (transient).
	 */
	public const CATEGORIES = 'merchboard_printful_categories';

	/**
	 * Most search results shown.
	 */
	public const MAX_RESULTS = 48;

	/**
	 * The selling region and destination of the catalog.
	 */
	public const REGION = 'europe';

	public const COUNTRY = 'DK';

	/**
	 * The techniques whose product is designed on its flat pattern.
	 */
	public const FLAT_TECHNIQUES = array( 'cut-sew', 'sublimation' );

	/**
	 * The technique of the clear phone cases (ADR-158): designed as a flat
	 * phone case, but the case shows wherever the design does not.
	 */
	private const CLEAR_TECHNIQUE = 'uv';

	/**
	 * Room around a clear case's print area on its sheet, as a share of its
	 * width: a little less than the picture of the phone takes
	 * (PrintfulGuides::AROUND), so the sheet never shows around it.
	 */
	private const CLEAR_ROOM = 0.13;

	/**
	 * Yarn colours need their own design; not offered yet.
	 */
	private const UNSUPPORTED_TECHNIQUE = 'knitwear';

	/**
	 * Seconds v1's unfiltered list is kept: v2 is tried again soon.
	 */
	private const FALLBACK_CACHE = 300;

	/**
	 * Mockup categories made for a season: never a product's photo.
	 */
	private const SEASONAL = '/halloween|holiday|christmas|xmas|valentine|easter|black friday|spring|summer|red, white/i';

	/**
	 * The styles ticked by default, best first: they show the product alone.
	 */
	private const PLAIN = array( '/^men\'s$/i', '/^women\'s$/i', '/^flat$/i', '/^(men\'s|women\'s|flat)( \d+)?$/i' );

	/**
	 * A sentence of a catalog text that names a provider is left out: creators
	 * and customers never see one.
	 */
	private const NAMES_PROVIDER = '/\b(printful|gelato|prodigi|printify)\b/i';

	private const POLL_DELAY = 15;

	/**
	 * A product's names of its mockup styles (transient prefix).
	 */
	public const STYLE_NAMES = 'merchboard_printful_styles_';

	/**
	 * Transient prefix of a product's rows of mockup styles (the stg test of
	 * 2.22.0): each phone model has styles of its own.
	 */
	public const STYLE_ROWS = 'merchboard_printful_style_rows_';

	/**
	 * Constructor.
	 *
	 * @param PrintfulApi $api Printful.
	 */
	public function __construct( private PrintfulApi $api ) {
	}

	/**
	 * Whether Printful may be used.
	 */
	public function available(): bool {
		return $this->api->available();
	}

	/**
	 * Catalog products whose title, type, brand or model holds every word,
	 * in a category (and its subcategories) when one is given.
	 *
	 * @param string $query    Words.
	 * @param int    $category Category; 0 for all.
	 * @return list<array{id: int, title: string, type: string, brand: string, model: string, image: string, category: int, techniques: list<string>}>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function search( string $query, int $category = 0 ): array {
		return array_slice( array_values( array_filter( $this->products(), $this->matcher( $query, $category ) ) ), 0, self::MAX_RESULTS );
	}

	/**
	 * A page of the catalog: the products with every word, in a category (and
	 * its subcategories) and made with a technique, when those are given.
	 *
	 * @param string $query     Words; '' for all.
	 * @param int    $category  Category; 0 for all.
	 * @param string $technique Technique key; '' for all.
	 * @param int    $page      Page, from 1.
	 * @return array{products: list<array{id: int, title: string, type: string, brand: string, model: string, image: string, category: int, techniques: list<string>}>, total: int, page: int, pages: int}
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function browse( string $query, int $category = 0, string $technique = '', int $page = 1 ): array {
		$found = array_values( array_filter( $this->products(), $this->matcher( $query, $category ) ) );

		if ( '' !== $technique ) {
			$found = array_values( array_filter( $found, static fn( array $product ): bool => in_array( $technique, $product['techniques'], true ) ) );
		}

		$pages = max( 1, (int) ceil( count( $found ) / self::MAX_RESULTS ) );
		$page  = min( max( 1, $page ), $pages );

		return array(
			'products' => array_slice( $found, ( $page - 1 ) * self::MAX_RESULTS, self::MAX_RESULTS ),
			'total'    => count( $found ),
			'page'     => $page,
			'pages'    => $pages,
		);
	}

	/**
	 * The techniques the catalog's products are made with.
	 *
	 * @return list<string>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function techniques(): array {
		$keys = array();

		foreach ( $this->products() as $product ) {
			foreach ( $product['techniques'] as $key ) {
				$keys[ $key ] = true;
			}
		}

		$keys = array_map( 'strval', array_keys( $keys ) );

		sort( $keys );

		return $keys;
	}

	/**
	 * The categories by id with the names of every category above them in
	 * front, as names repeat on several levels ("All shirts › 3/4 sleeve
	 * shirts" under men's, women's and kids'), sorted by that label.
	 *
	 * @return array<int, string>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function category_labels(): array {
		$categories = $this->categories();
		$titles     = array_column( $categories, 'title', 'id' );
		$parents    = array_column( $categories, 'parent', 'id' );
		$labels     = array();

		foreach ( $categories as $category ) {
			$path = array( $category['title'] );
			$seen = array( $category['id'] => true );
			$up   = $category['parent'];

			// Up to the top, and never round in a loop of a broken answer.
			while ( isset( $titles[ $up ] ) && ! isset( $seen[ $up ] ) ) {
				$seen[ $up ] = true;
				array_unshift( $path, $titles[ $up ] );
				$up = $parents[ $up ] ?? 0;
			}

			$labels[ $category['id'] ] = implode( ' › ', $path );
		}

		asort( $labels, SORT_NATURAL | SORT_FLAG_CASE );

		return $labels;
	}

	/**
	 * Whether a product has every word and lies in the category.
	 *
	 * @param string $query    Words.
	 * @param int    $category Category; 0 for all.
	 * @return \Closure(array{id: int, title: string, type: string, brand: string, model: string, image: string, category: int, techniques: list<string>}): bool
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function matcher( string $query, int $category ): \Closure {
		$split    = preg_split( '/\s+/u', mb_strtolower( trim( $query ) ) );
		$words    = array_values( array_filter( false === $split ? array() : $split, static fn( string $word ): bool => '' !== $word ) );
		$included = $category > 0 ? $this->descendants( $category ) : array();

		return static function ( array $product ) use ( $words, $included ): bool {
			if ( array() !== $included && ! isset( $included[ $product['category'] ] ) ) {
				return false;
			}

			$text = mb_strtolower( $product['title'] . ' ' . $product['type'] . ' ' . $product['brand'] . ' ' . $product['model'] );

			foreach ( $words as $word ) {
				if ( ! str_contains( $text, $word ) ) {
					return false;
				}
			}

			return true;
		};
	}

	/**
	 * Whether the list is limited to Europe; false while v2 fails and v1's
	 * unfiltered list is shown.
	 *
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function limited_to_eu(): bool {
		return $this->catalog()['eu'];
	}

	/**
	 * The catalog's categories, by title.
	 *
	 * @return list<array{id: int, parent: int, title: string}>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function categories(): array {
		$cached     = get_transient( self::CATEGORIES );
		$categories = array();

		if ( is_array( $cached ) ) {
			$list = $cached;
		} else {
			$list = $this->fetch_categories();
		}

		// The cache is read like Printful's answer: every entry is checked again.
		foreach ( $list as $category ) {
			$parent = is_array( $category ) ? ( $category['parent_id'] ?? $category['parent'] ?? 0 ) : 0;

			if ( is_array( $category ) && is_numeric( $category['id'] ?? null ) && is_string( $category['title'] ?? null ) ) {
				$categories[] = array(
					'id'     => (int) $category['id'],
					'parent' => is_numeric( $parent ) ? (int) $parent : 0,
					'title'  => mb_substr( sanitize_text_field( $category['title'] ), 0, 100 ),
				);
			}
		}

		usort( $categories, static fn( array $a, array $b ): int => strcasecmp( $a['title'], $b['title'] ) );

		if ( ! is_array( $cached ) ) {
			set_transient( self::CATEGORIES, $categories, HOUR_IN_SECONDS );
		}

		return $categories;
	}

	/**
	 * What the administrator can pick from a catalog product: the colours
	 * and sizes of its variants in stock in Europe and its placements. v2
	 * first, v1 when v2 fails.
	 *
	 * @param string $ref   Printful product id.
	 * @param int    $group The group of sizes with the same print sizes.
	 * @return array{name: string, description: string, image: string, colors: list<array{name: string, hex: string}>, sizes: list<string>, sides: list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique?: string, style?: int, template?: string, template_width?: int, template_height?: int, area?: array{x: int, y: int, width: int, height: int}}>, variants: array<string, array<string, string>>, flat?: bool, groups?: list<string>, group?: int, options?: list<array{name: string, value: string}>, stitches?: list<string>, photos?: list<array{id: int, category: string, view: string, default: bool}>}
	 * @throws PrintfulException When Printful refuses or fails, or the product cannot be a base product.
	 */
	public function choice( string $ref, int $group = 0 ): array {
		$id = 1 === preg_match( '/^\d{1,10}$/', $ref ) ? (int) $ref : 0;

		if ( $id < 1 ) {
			self::fail( PrintfulException::NOT_FOUND );
		}

		try {
			return $this->choice_v2( $id, $group );
		} catch ( PrintfulException $e ) {
			if ( self::stands( $e ) ) {
				throw $e;
			}

			$v2 = $e;
		}

		try {
			return $this->choice_v1( $id );
		} catch ( PrintfulException $e ) {
			// v1 cannot take an all-over product: when v2 answered but its answer could not be used, that is the reason to show.
			throw PrintfulException::V2_REQUIRED === $e->reason() && PrintfulException::INVALID === $v2->reason() ? $v2 : $e;
		}
	}

	/**
	 * What v2 offers of a product.
	 *
	 * @param int $id    Printful product.
	 * @param int $group The group of sizes.
	 * @return array{name: string, description: string, image: string, colors: list<array{name: string, hex: string}>, sizes: list<string>, sides: list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique?: string, style?: int, template?: string, template_width?: int, template_height?: int, area?: array{x: int, y: int, width: int, height: int}}>, variants: array<string, array<string, string>>, flat: bool, groups: list<string>, group: int, options: list<array{name: string, value: string}>, stitches: list<string>, photos: list<array{id: int, category: string, view: string, default: bool}>}
	 * @throws PrintfulException When Printful refuses or fails, or the product cannot be a base product.
	 */
	private function choice_v2( int $id, int $group ): array {
		$product   = $this->api->catalog_product( $id, self::REGION );
		$technique = self::default_technique( $product );

		if ( self::UNSUPPORTED_TECHNIQUE === $technique ) {
			self::fail( PrintfulException::UNSUPPORTED );
		}

		$flat  = in_array( $technique, self::FLAT_TECHNIQUES, true );
		$stock = $this->stock( $id, $flat ? $technique : '' );
		$rows  = array_values(
			array_filter(
				$this->api->catalog_variants( $id ),
				static fn( mixed $variant ): bool => is_array( $variant ) && is_numeric( $variant['id'] ?? null ) && isset( $stock[ (int) $variant['id'] ] )
			)
		);

		if ( array() === $rows ) {
			self::fail( PrintfulException::NOT_IN_EU );
		}

		unset( $group );

		$styles = $this->api->mockup_styles( $id, self::REGION );
		$models = PrintifyCatalog::phones( self::variant_map( $rows )[1] );
		$clear  = array();

		// ADR-158: each model of a clear case has its own template too. Without one it is photographed and measured as any other product.
		if ( $models && self::CLEAR_TECHNIQUE === $technique ) {
			$clear = self::model_sides( self::size_groups( $rows ), $styles, $technique, $this->api->mockup_templates( $id, self::REGION ), true );
			$flat  = array() !== $clear;
		}

		$groups    = $flat ? self::size_groups( $rows ) : array( $rows );
		$first     = $groups[0][0];
		$templates = $flat && array() === $clear ? $this->api->mockup_templates( $id, self::REGION ) : array();
		$sides     = array();
		// Step 86.1 (ADR-150): a phone case is one model side; each model shows its own template (PrintfulGuides).
		$phones = $flat && $models;

		if ( $phones ) {
			$sides = array() === $clear ? self::model_sides( $groups, $styles, $technique, $templates ) : $clear;
		}

		// One base product for every size: a print size that follows the size gives each group of sizes its own sides (the owner's choice 2026-11-02).
		foreach ( $phones ? array() : $groups as $members ) {
			$lead  = $members[0];
			$found = self::sides_v2( $lead, $styles, $technique, $flat );

			if ( $flat ) {
				$found = $this->with_labels( $id, self::with_templates( $found, $templates, (int) $lead['id'] ), (int) $lead['id'] );
			}

			if ( 1 < count( $groups ) ) {
				$own   = self::variant_map( $members )[1];
				$found = array_map( static fn( array $side ): array => array_merge( $side, array( 'name' => mb_substr( $side['name'] . ' ' . implode( ', ', $own ), 0, 60 ), 'sizes' => $own ) ), $found ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}

			$sides = array_merge( $sides, $found );
		}

		[ $colors, $sizes, $variants ] = self::variant_map( $rows );

		if ( array() === $colors || array() === $sizes || array() === $sides ) {
			self::fail( PrintfulException::INVALID );
		}

		$stitches = $flat ? self::stitches( $product ) : array();

		return array(
			'name'        => mb_substr( trim( sanitize_text_field( (string) ( $product['name'] ?? 'Product ' . $id ) ) ), 0, 191 ),
			'description' => self::description( (string) ( $product['description'] ?? '' ) ),
			'image'       => is_string( $product['image'] ?? null ) ? $product['image'] : '',
			'colors'      => $colors,
			'sizes'       => $sizes,
			'sides'       => $sides,
			'variants'    => $variants,
			'flat'        => $flat,
			'groups'      => array(),
			'group'       => 0,
			'options'     => array_map(
				static fn( string $stitch ): array => array(
					'name'  => 'stitch_color',
					'value' => $stitch,
				),
				array_slice( $stitches, 0, 1 )
			),
			'stitches'    => $stitches,
			'photos'      => self::photos( $styles, $sides, (int) $first['id'], $flat ),
		);
	}

	/**
	 * What v1 offers of a product: its colours and sizes in stock in Europe
	 * and the placements of its first variant with a print file.
	 *
	 * @param int $id Printful product.
	 * @return array{name: string, description: string, image: string, colors: list<array{name: string, hex: string}>, sizes: list<string>, sides: list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int}>, variants: array<string, array<string, string>>}
	 * @throws PrintfulException When Printful refuses or fails, or the product cannot be a base product.
	 */
	private function choice_v1( int $id ): array {
		$catalog = $this->api->product( $id );
		$product = is_array( $catalog['product'] ?? null ) ? $catalog['product'] : array();

		foreach ( is_array( $product['techniques'] ?? null ) ? $product['techniques'] : array() as $technique ) {
			if ( is_array( $technique ) && in_array( strtolower( (string) ( $technique['key'] ?? '' ) ), self::FLAT_TECHNIQUES, true ) ) {
				self::fail( PrintfulException::V2_REQUIRED );
			}
		}

		$rows = array_values( array_filter( is_array( $catalog['variants'] ?? null ) ? $catalog['variants'] : array(), 'is_array' ) );
		$sold = array_values( array_filter( $rows, array( self::class, 'in_stock_v1' ) ) );

		if ( array() !== $rows && array() === $sold ) {
			self::fail( PrintfulException::NOT_IN_EU );
		}

		[ $colors, $sizes, $variants ] = self::variant_map( $sold );

		$sides = self::sides( $this->api->printfiles( $id ), array() === $sold ? 0 : (int) ( $sold[0]['id'] ?? 0 ) );

		if ( array() === $colors || array() === $sizes || array() === $sides ) {
			self::fail( PrintfulException::INVALID );
		}

		return array(
			'name'        => mb_substr( trim( sanitize_text_field( (string) ( $product['title'] ?? $product['model'] ?? 'Product ' . $id ) ) ), 0, 191 ),
			'description' => self::description( (string) ( $product['description'] ?? '' ) ),
			'image'       => is_string( $product['image'] ?? null ) ? $product['image'] : '',
			'colors'      => $colors,
			'sizes'       => $sizes,
			'sides'       => $sides,
			'variants'    => $variants,
		);
	}

	/**
	 * Creates a task at the mockup generator.
	 *
	 * @param string               $kind   `blank` or `marker`.
	 * @param array<string, mixed> $import Import data.
	 * @return string The task key.
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function render( string $kind, array $import ): string {
		$colors   = is_array( $import['colors'] ?? null ) ? array_values( $import['colors'] ) : array();
		$variants = array_map( 'intval', 'marker' === $kind ? array_slice( $colors, 0, 1 ) : $colors );
		$files    = array();

		foreach ( is_array( $import['sides'] ?? null ) ? array_values( $import['sides'] ) : array() as $index => $side ) {
			$width  = is_array( $side ) ? (int) ( $side['width'] ?? 0 ) : 0;
			$height = is_array( $side ) ? (int) ( $side['height'] ?? 0 ) : 0;
			$url    = 'marker' === $kind ? ( $import['markers'][ $index ] ?? null ) : ( $import['blank'] ?? null );

			if ( ! is_array( $side ) || ! is_string( $side['placement'] ?? null ) || ! is_string( $url ) || $width < 1 || $height < 1 ) {
				self::fail( PrintfulException::INVALID );
			}

			$files[] = array(
				'placement' => $side['placement'],
				'image_url' => $url,
				'position'  => array(
					'area_width'  => $width,
					'area_height' => $height,
					'width'       => $width,
					'height'      => $height,
					'top'         => 0,
					'left'        => 0,
				),
			);
		}

		if ( array() === $variants || array() === $files ) {
			self::fail( PrintfulException::INVALID );
		}

		$answer = $this->api->create_task(
			(int) ( $import['ref'] ?? 0 ),
			array(
				'variant_ids' => $variants,
				// PNG: the imported photos keep a transparent background (ADR-114).
				'format'      => 'png',
				'files'       => $files,
			)
		);
		$key    = is_string( $answer['task_key'] ?? null ) ? $answer['task_key'] : '';

		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,190}$/', $key ) ) {
			self::fail( PrintfulException::INVALID );
		}

		return $key;
	}

	/**
	 * A task's state, with its mockups by placement and colour when done.
	 *
	 * @param string               $key    Task key.
	 * @param array<string, mixed> $import Import data.
	 * @return array{status: string, error?: string, note?: string, images?: array<int|string, array<string, string>>}
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function check( string $key, array $import ): array {
		$answer = $this->api->task( $key );
		$status = is_string( $answer['status'] ?? null ) ? $answer['status'] : '';

		if ( 'failed' === $status || ( is_string( $answer['error'] ?? null ) && '' !== $answer['error'] ) ) {
			return array(
				'status' => 'failed',
				'error'  => mb_substr( sanitize_text_field( is_string( $answer['error'] ?? null ) ? $answer['error'] : 'failed' ), 0, 300 ),
			);
		}

		$note = 'status=' . ( '' === $status ? '?' : sanitize_key( $status ) );

		if ( 'completed' !== $status ) {
			return array(
				'status' => 'pending',
				'note'   => $note,
			);
		}

		$colors = array();
		$images = array();

		foreach ( is_array( $import['colors'] ?? null ) ? $import['colors'] : array() as $color => $variant ) {
			$colors[ (string) $variant ] = (string) $color;
		}

		foreach ( is_array( $answer['mockups'] ?? null ) ? $answer['mockups'] : array() as $mockup ) {
			$placement = is_array( $mockup ) && is_string( $mockup['placement'] ?? null ) ? $mockup['placement'] : '';
			$url       = is_array( $mockup ) && is_string( $mockup['mockup_url'] ?? null ) ? $mockup['mockup_url'] : '';

			foreach ( '' !== $placement && '' !== $url && is_array( $mockup['variant_ids'] ?? null ) ? $mockup['variant_ids'] : array() as $variant ) {
				$color = is_scalar( $variant ) ? ( $colors[ (string) $variant ] ?? null ) : null;

				if ( null !== $color ) {
					$images[ $placement ][ $color ] ??= $url;
				}
			}
		}

		return array(
			'status' => 'done',
			'images' => $images,
			'note'   => $note,
		);
	}

	/**
	 * One blank render of every colour and one with the markers.
	 *
	 * @param array<string, mixed> $import Import data.
	 * @return list<string>
	 */
	public function render_kinds( array $import ): array {
		unset( $import );

		return array( 'blank', 'marker' );
	}

	/**
	 * A file Printful returned.
	 *
	 * @param string $url URL.
	 * @throws PrintfulException When it cannot be downloaded.
	 */
	public function download( string $url ): string {
		return $this->api->download( $url );
	}

	/**
	 * Seconds between two looks at a task.
	 */
	public function poll_delay(): int {
		return self::POLL_DELAY;
	}

	/**
	 * Printful's answers about a catalog product.
	 *
	 * @param string $ref Printful product id.
	 * @return array<string, mixed>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function diagnose( string $ref ): array {
		$id      = (int) $ref;
		$answers = array(
			'GET /products/' . $id                    => $this->api->product( $id ),
			'GET /mockup-generator/printfiles/' . $id => $this->api->printfiles( $id ),
		);

		// v2 is in beta: a refused call must not hide v1's answers.
		try {
			$answers[ 'GET /v2/catalog-products/' . $id ]                    = $this->api->catalog_product( $id, self::REGION );
			$answers[ 'GET /v2/catalog-products/' . $id . '/mockup-styles' ] = $this->api->mockup_styles( $id, self::REGION );
		} catch ( PrintfulException $e ) {
			$answers['v2'] = array(
				'reason' => $e->reason(),
				'call'   => $e->call,
				'detail' => $e->detail,
			);
		}

		return $answers;
	}

	/**
	 * Printful's answer about a render's task.
	 *
	 * @param string $key Task key.
	 * @return array<string, mixed>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function render_answer( string $key ): array {
		return $this->api->task( $key );
	}

	/**
	 * The catalog's products that are not discontinued (cached).
	 *
	 * @return list<array{id: int, title: string, type: string, brand: string, model: string, image: string, category: int, techniques: list<string>}>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function products(): array {
		return $this->catalog()['products'];
	}

	/**
	 * The catalog (cached) and whether it is limited to Europe.
	 *
	 * @return array{eu: bool, products: list<array{id: int, title: string, type: string, brand: string, model: string, image: string, category: int, techniques: list<string>}>}
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function catalog(): array {
		$cached = get_transient( self::CACHE );
		$first  = is_array( $cached ) && is_array( $cached['products'] ?? null ) ? reset( $cached['products'] ) : null;
		// A list kept by an earlier version has no techniques: it is read again.
		$valid = is_array( $cached ) && is_array( $cached['products'] ?? null ) && ( false === $first || ( is_array( $first ) && array_key_exists( 'techniques', $first ) ) );

		if ( $valid ) {
			$eu   = true === ( $cached['eu'] ?? false );
			$list = $cached['products'];
		} else {
			[ $eu, $list ] = $this->fetch_catalog();
		}

		$products = array();
		$text     = static fn( array $product, string $field ): string => is_string( $product[ $field ] ?? null ) ? mb_substr( sanitize_text_field( $product[ $field ] ), 0, 191 ) : '';

		// The cache is read like Printful's answer: every entry is checked again.
		foreach ( $list as $product ) {
			if ( ! is_array( $product ) || ! is_numeric( $product['id'] ?? null ) || true === ( $product['is_discontinued'] ?? false ) || self::UNSUPPORTED_TECHNIQUE === self::default_technique( $product ) ) {
				continue;
			}

			$category   = $product['main_category_id'] ?? $product['category'] ?? 0;
			$products[] = array(
				'id'         => (int) $product['id'],
				'title'      => $text( $product, isset( $product['title'] ) ? 'title' : 'name' ),
				'type'       => $text( $product, isset( $product['type_name'] ) ? 'type_name' : 'type' ),
				'brand'      => $text( $product, 'brand' ),
				'model'      => $text( $product, 'model' ),
				'image'      => is_string( $product['image'] ?? null ) && 'https' === wp_parse_url( $product['image'], PHP_URL_SCHEME ) ? $product['image'] : '',
				'category'   => is_numeric( $category ) ? (int) $category : 0,
				'techniques' => self::technique_keys( $product ),
			);
		}

		$catalog = array(
			'eu'       => $eu,
			'products' => $products,
		);

		if ( ! $valid ) {
			set_transient( self::CACHE, $catalog, $eu ? HOUR_IN_SECONDS : self::FALLBACK_CACHE );
		}

		return $catalog;
	}

	/**
	 * The list from v2, else v1's unfiltered list.
	 *
	 * @return array{0: bool, 1: array<mixed>} Whether it is limited to Europe, and the list.
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function fetch_catalog(): array {
		try {
			return array( true, $this->api->catalog_products( self::REGION, self::COUNTRY ) );
		} catch ( PrintfulException $e ) {
			if ( self::stands( $e ) ) {
				throw $e;
			}
		}

		return array( false, $this->api->products() );
	}

	/**
	 * The categories from v2, else from v1.
	 *
	 * @return array<mixed>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function fetch_categories(): array {
		try {
			return $this->api->catalog_categories();
		} catch ( PrintfulException $e ) {
			if ( self::stands( $e ) ) {
				throw $e;
			}
		}

		$answer = $this->api->categories();

		return is_array( $answer['categories'] ?? null ) ? $answer['categories'] : array();
	}

	/**
	 * Whether a failure of v2 stands: v1 would not change it.
	 *
	 * @param PrintfulException $e Failure.
	 */
	private static function stands( PrintfulException $e ): bool {
		return in_array( $e->reason(), array( PrintfulException::RATE_LIMITED, PrintfulException::NOT_IN_EU, PrintfulException::UNSUPPORTED ), true );
	}

	/**
	 * A product's default technique in v2, or ''.
	 *
	 * @param array<mixed> $product v2 product.
	 */
	private static function default_technique( array $product ): string {
		$first = '';

		foreach ( is_array( $product['techniques'] ?? null ) ? $product['techniques'] : array() as $technique ) {
			$key   = is_array( $technique ) && is_string( $technique['key'] ?? null ) ? $technique['key'] : '';
			$first = '' === $first ? $key : $first;

			if ( is_array( $technique ) && true === ( $technique['is_default'] ?? false ) ) {
				return $key;
			}
		}

		return $first;
	}

	/**
	 * A product's technique keys, from Printful's answer or the cache.
	 *
	 * @param array<mixed> $product Product.
	 * @return list<string>
	 */
	private static function technique_keys( array $product ): array {
		$keys = array();

		foreach ( is_array( $product['techniques'] ?? null ) ? $product['techniques'] : array() as $technique ) {
			$key = is_array( $technique ) ? ( $technique['key'] ?? '' ) : $technique;
			$key = is_string( $key ) ? sanitize_key( strtolower( $key ) ) : '';

			if ( '' !== $key && ! in_array( $key, $keys, true ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * The variants in stock in Europe, in one technique when one is named.
	 *
	 * @param int    $id        Printful product.
	 * @param string $technique Technique; '' for any.
	 * @return array<int, true>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function stock( int $id, string $technique ): array {
		$stock = array();

		foreach ( $this->api->availability( $id, self::REGION ) as $row ) {
			foreach ( is_array( $row ) && is_array( $row['techniques'] ?? null ) ? $row['techniques'] : array() as $entry ) {
				if ( ! is_array( $entry ) || ( '' !== $technique && ( $entry['technique'] ?? '' ) !== $technique ) ) {
					continue;
				}

				foreach ( is_array( $entry['selling_regions'] ?? null ) ? $entry['selling_regions'] : array() as $region ) {
					if ( is_array( $region ) && self::REGION === ( $region['name'] ?? '' ) && 'in stock' === ( $region['availability'] ?? '' ) && is_numeric( $row['catalog_variant_id'] ?? null ) ) {
						$stock[ (int) $row['catalog_variant_id'] ] = true;
					}
				}
			}
		}

		return $stock;
	}

	/**
	 * Whether a v1 variant is in stock in Europe. A variant without the field
	 * counts as sold: v1 is the fallback and must not block a product.
	 *
	 * @param array<mixed> $variant v1 variant.
	 */
	private static function in_stock_v1( array $variant ): bool {
		$list = is_array( $variant['availability_status'] ?? null ) ? $variant['availability_status'] : array();

		foreach ( $list as $entry ) {
			if ( is_array( $entry ) && 'EU' === ( $entry['region'] ?? '' ) && 'in_stock' === ( $entry['status'] ?? '' ) ) {
				return true;
			}
		}

		return array() === $list;
	}

	/**
	 * Colours, sizes and the variant of each colour and size. A variant
	 * without a colour (a pillow) is "Standard".
	 *
	 * @param array<array<mixed>> $rows Variants.
	 * @return array{0: list<array{name: string, hex: string}>, 1: list<string>, 2: array<string, array<string, string>>}
	 */
	private static function variant_map( array $rows ): array {
		$colors   = array();
		$sizes    = array();
		$variants = array();

		foreach ( $rows as $variant ) {
			$color = mb_substr( trim( sanitize_text_field( (string) ( $variant['color'] ?? '' ) ) ), 0, 60 );
			$color = '' === $color ? GelatoCatalog::STANDARD_COLOR : $color;
			// Whole model names ("Samsung Galaxy S24 Ultra"), as Printify's since 2.16.5.
			$size = BaseProduct::size_name( (string) ( $variant['size'] ?? '' ) );

			if ( '' === $size || ! is_numeric( $variant['id'] ?? null ) ) {
				continue;
			}

			if ( ! isset( $colors[ $color ] ) && count( $colors ) < BaseProduct::CATALOG_COLORS ) {
				$hex              = is_string( $variant['color_code'] ?? null ) && 1 === preg_match( '/^#?([0-9a-fA-F]{6})$/', $variant['color_code'], $match ) ? '#' . strtolower( $match[1] ) : '#ffffff';
				$colors[ $color ] = array(
					'name' => $color,
					'hex'  => $hex,
				);
			}

			if ( ! in_array( $size, $sizes, true ) && count( $sizes ) < BaseProduct::CATALOG_SIZES ) {
				$sizes[] = $size;
			}

			$variants[ $color ][ $size ] ??= (string) (int) $variant['id'];
		}

		return array( array_values( $colors ), self::sorted_sizes( $sizes ), $variants );
	}

	/**
	 * Sizes from small to large; v2 gives them in no order, and others stay
	 * in Printful's.
	 *
	 * @phpstan-param list<string> $sizes
	 * @phpstan-return list<string>
	 *
	 * @param string[] $sizes Sizes.
	 * @return string[]
	 */
	private static function sorted_sizes( array $sizes ): array {
		$order = array_flip( array( 'XXS', '2XS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', 'XXXL', '3XL', '4XL', '5XL', '6XL' ) );
		$rank  = static fn( string $size ): int => $order[ strtoupper( $size ) ] ?? count( $order );

		usort( $sizes, static fn( string $a, string $b ): int => $rank( $a ) <=> $rank( $b ) );

		return $sizes;
	}

	/**
	 * A provider's description as plain text: a tag ends a word, so it leaves
	 * a space behind.
	 *
	 * @param string $html Description.
	 */
	public static function description( string $html ): string {
		$text = wp_strip_all_tags( (string) preg_replace( '/<[^>]+>/', '$0 ', $html ) );
		$text = (string) preg_replace_callback(
			'/[^\n]+/',
			static function ( array $line ): string {
				$sentences = preg_split( '/(?<=[.!?])\s+/', $line[0] );

				return implode( ' ', array_filter( is_array( $sentences ) ? $sentences : array(), static fn( string $sentence ): bool => 1 !== preg_match( self::NAMES_PROVIDER, $sentence ) ) );
			},
			$text
		);

		return mb_substr( trim( (string) preg_replace( '/[ \t]{2,}/', ' ', $text ) ), 0, 2000 );
	}

	/**
	 * Each model's print size in pixels at MODEL_DPI by placement (a
	 * catalog GET), for merging a phone case's sides (phase 86). A size is
	 * found by its whole name and by the 20 characters imports kept before
	 * 2.22.0.
	 *
	 * @param int $id Printful product.
	 * @return array<string, array<string, array{0: int, 1: int}>>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function model_pixels( int $id ): array {
		$pixels = array();

		foreach ( $this->api->catalog_variants( $id ) as $variant ) {
			$size = is_array( $variant ) ? BaseProduct::size_name( (string) ( $variant['size'] ?? '' ) ) : '';

			if ( '' === $size ) {
				continue;
			}

			foreach ( self::dimensions( $variant ) as $placement => [ $width, $height ] ) {
				$found = array( (int) round( $width * self::MODEL_DPI ), (int) round( $height * self::MODEL_DPI ) );

				$pixels[ $placement ][ $size ]                     ??= $found;
				$pixels[ $placement ][ mb_substr( $size, 0, 20 ) ] ??= $found;
			}
		}

		return $pixels;
	}

	/**
	 * Step 86.1 (ADR-150): a phone case's sides. One per placement, as large
	 * as the largest print size of its models, with each model's print size
	 * as a format. The sheet keeps the shape of the first model's template
	 * that has the placement,
	 * so there is room around the print area for the labels of each model's
	 * own template; the first model's picture is not used (`sheet_only`).
	 * A clear case (ADR-158) has only the overlay of each phone, without
	 * labels, so its sheet is the print area with a little room around it,
	 * and its print files keep what is see-through (`see_through`).
	 *
	 * @param list<non-empty-list<array<mixed>>> $groups    Variants with the same print sizes.
	 * @param array<mixed>                       $styles    Mockup styles by placement.
	 * @param string                             $technique The product's technique.
	 * @param array<mixed>                       $templates Mockup templates.
	 * @param bool                               $clear     Whether it is a clear case.
	 * @return list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, style: int, template: string, template_width: int, template_height: int, area: array{x: int, y: int, width: int, height: int}, sizes: list<string>, formats: array<string, array{width_mm: float, height_mm: float}>, sheet_only: true, see_through?: true}>
	 */
	private static function model_sides( array $groups, array $styles, string $technique, array $templates, bool $clear = false ): array {
		$pixels = array();

		foreach ( $groups as $members ) {
			foreach ( $members as $variant ) {
				$size = BaseProduct::size_name( (string) ( $variant['size'] ?? '' ) );

				foreach ( self::dimensions( $variant ) as $placement => [ $width, $height ] ) {
					if ( '' !== $size ) {
						$pixels[ $placement ][ $size ] ??= array( (int) round( $width * self::MODEL_DPI ), (int) round( $height * self::MODEL_DPI ) );
					}
				}
			}
		}

		// Each placement from the first group whose model has it and a template for it.
		$found = array();

		foreach ( $groups as $members ) {
			foreach ( self::with_templates( self::sides_v2( $members[0], $styles, $technique, true ), $templates, (int) ( $members[0]['id'] ?? 0 ), $clear ) as $side ) {
				$found[ $side['placement'] ] ??= $side;
			}
		}

		$sides = array();

		foreach ( $found as $side ) {
			$model = ModelFrames::formats( $pixels[ $side['placement'] ] ?? array(), self::MODEL_DPI );

			if ( array() === $model['formats'] ) {
				continue;
			}

			if ( $clear ) {
				$room = (int) round( $side['area']['width'] * self::CLEAR_ROOM );
				$side = array_merge(
					$side,
					array(
						'template_width'  => $side['area']['width'] + 2 * $room,
						'template_height' => $side['area']['height'] + 2 * $room,
						'area'            => array_merge(
							$side['area'],
							array(
								'x' => $room,
								'y' => $room,
							)
						),
						'see_through'     => true,
					)
				);
			}

			$sides[] = array_merge(
				$side,
				array(
					'width_mm'   => $model['width_mm'],
					'height_mm'  => $model['height_mm'],
					'width'      => (int) round( $model['width_mm'] * $side['dpi'] / 25.4 ),
					'height'     => (int) round( $model['height_mm'] * $side['dpi'] / 25.4 ),
					'sizes'      => array_map( 'strval', array_keys( $model['formats'] ) ),
					'formats'    => $model['formats'],
					'sheet_only' => true,
				)
			);
		}

		return $sides;
	}

	/**
	 * The variants in groups with the same print sizes, in Printful's order.
	 *
	 * @param list<array<mixed>> $rows Variants.
	 * @return list<non-empty-list<array<mixed>>>
	 */
	private static function size_groups( array $rows ): array {
		$groups = array();

		foreach ( $rows as $variant ) {
			$groups[ (string) wp_json_encode( self::dimensions( $variant ) ) ][] = $variant;
		}

		return array_values( $groups );
	}

	/**
	 * A variant's print size by placement in inches: its first of each (a
	 * tote's second one is the advanced area).
	 *
	 * @param array<mixed> $variant v2 variant.
	 * @return array<string, array{0: float, 1: float}>
	 */
	private static function dimensions( array $variant ): array {
		$sizes = array();

		foreach ( is_array( $variant['placement_dimensions'] ?? null ) ? $variant['placement_dimensions'] : array() as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['placement'] ?? null ) && is_numeric( $entry['width'] ?? null ) && is_numeric( $entry['height'] ?? null ) ) {
				$sizes[ $entry['placement'] ] ??= array( (float) $entry['width'], (float) $entry['height'] );
			}
		}

		return $sizes;
	}

	/**
	 * The sides v2 offers for a variant. A placement's size is the variant's;
	 * its dpi, name and technique come from the row of that size.
	 *
	 * @param array<mixed> $variant   First variant.
	 * @param array<mixed> $rows      Mockup styles by placement.
	 * @param string       $technique The product's default technique.
	 * @param bool         $flat      Whether the product is designed flat.
	 * @return list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, style: int}>
	 */
	private static function sides_v2( array $variant, array $rows, string $technique, bool $flat ): array {
		$sizes   = self::dimensions( $variant );
		$picked  = array();
		$allowed = $flat ? array( $technique ) : array( $technique, 'embroidery' );

		foreach ( $rows as $row ) {
			$placement = is_array( $row ) && is_string( $row['placement'] ?? null ) ? $row['placement'] : '';

			if ( '' === $placement || 'mockup' === $placement || ! isset( $sizes[ $placement ] ) || ! in_array( $row['technique'] ?? '', $allowed, true ) || 'advanced' === ( $row['print_area_type'] ?? '' ) ) {
				continue;
			}

			$exact = (float) ( $row['print_area_width'] ?? 0 ) === $sizes[ $placement ][0] && (float) ( $row['print_area_height'] ?? 0 ) === $sizes[ $placement ][1];

			if ( ! isset( $picked[ $placement ] ) || $exact ) {
				$picked[ $placement ] = $row;
			}
		}

		$sides = array();

		foreach ( $picked as $placement => $row ) {
			$placement = (string) $placement;
			$longest   = max( $sizes[ $placement ][0], $sizes[ $placement ][1] );
			// A large area (a 16" × 32" desk mat at 300 dpi is 9,600 px) gets the resolution the designer's largest image allows.
			$dpi    = min( BaseView::MAX_DPI, max( BaseView::MIN_DPI, (int) ( $row['dpi'] ?? 150 ) ), $longest > 0 ? (int) floor( DesignerFiles::MAX_PIXELS / $longest ) : BaseView::MAX_DPI );
			$width  = (int) round( $sizes[ $placement ][0] * $dpi );
			$height = (int) round( $sizes[ $placement ][1] * $dpi );
			$mm_w   = (int) round( $sizes[ $placement ][0] * 25.4 );
			$mm_h   = (int) round( $sizes[ $placement ][1] * 25.4 );
			$name   = mb_substr( trim( sanitize_text_field( is_string( $row['display_name'] ?? null ) ? $row['display_name'] : ucfirst( str_replace( '_', ' ', $placement ) ) ) ), 0, 60 );

			if ( '' === $name || $mm_w < 1 || $mm_h < 1 || max( $mm_w, $mm_h ) > BaseView::CATALOG_MM || max( $width, $height ) > DesignerFiles::MAX_PIXELS ) {
				continue;
			}

			$sides[] = array(
				'placement' => $placement,
				'name'      => $name,
				'width_mm'  => $mm_w,
				'height_mm' => $mm_h,
				'dpi'       => $dpi,
				'width'     => $width,
				'height'    => $height,
				'technique' => is_string( $row['technique'] ?? null ) ? $row['technique'] : $technique,
				'style'     => self::style_of( $placement, $row, (int) ( $variant['id'] ?? 0 ) ),
			);
		}

		return $sides;
	}

	/**
	 * The mockup style that shows a placement: the view it faces, on the
	 * product alone if it can, or the first style for a placement that faces
	 * no view. 0 when there is none.
	 *
	 * @param string       $placement Placement.
	 * @param array<mixed> $row       The placement's row of mockup styles.
	 * @param int          $variant   Variant.
	 */
	private static function style_of( string $placement, array $row, int $variant ): int {
		$views  = array(
			'default'      => 'Front',
			'front'        => 'Front',
			'back'         => 'Back',
			'sleeve_left'  => 'Left',
			'sleeve_right' => 'Right',
		);
		$view   = $views[ $placement ] ?? '';
		$styles = self::usable_styles( $row, $variant );
		$facing = array_values( array_filter( $styles, static fn( array $style ): bool => ( $style['view_name'] ?? null ) === $view ) );

		foreach ( self::PLAIN as $plain ) {
			foreach ( $facing as $style ) {
				if ( 1 === preg_match( $plain, (string) ( $style['category_name'] ?? '' ) ) ) {
					return (int) $style['id'];
				}
			}
		}

		$style = $facing[0] ?? $styles[0] ?? null;

		return null === $style ? 0 : (int) $style['id'];
	}

	/**
	 * A placement's mockup styles a variant has. Seasonal photos are never a
	 * product's.
	 *
	 * @param array<mixed> $row     The placement's row of mockup styles.
	 * @param int          $variant Variant.
	 * @return list<array<mixed>>
	 */
	private static function usable_styles( array $row, int $variant ): array {
		$styles = array();

		foreach ( is_array( $row['mockup_styles'] ?? null ) ? $row['mockup_styles'] : array() as $style ) {
			$only = is_array( $style ) ? ( $style['restricted_to_variants'] ?? null ) : null;

			if ( is_array( $style ) && is_numeric( $style['id'] ?? null ) && ( ! is_array( $only ) || in_array( $variant, array_map( 'intval', $only ), true ) ) && 1 !== preg_match( self::SEASONAL, (string) ( $style['category_name'] ?? '' ) ) ) {
				$styles[] = $style;
			}
		}

		return $styles;
	}

	/**
	 * The administrator's mockup styles as the variants have them (the stg
	 * test of 2.22.0, Tough Case for Samsung): on a phone case each model has
	 * its own style ids for the same photos ("Flat / Front", "Lifestyle /
	 * Right" …), each restricted to its variants, and Printful refuses
	 * another model's. A chosen style becomes the style of the same
	 * placement, category and view that every variant has; one without such
	 * a style is left out. Without rows the choice stays as it is.
	 *
	 * A style restricted to the variants wins over one without a
	 * restriction: Printful lists some models' styles without
	 * `restricted_to_variants` and still refuses them for the others (the
	 * second stg test, product 686: 8060 has none, 16975 takes only 8064).
	 * A variant named in any restriction takes only styles restricted to it.
	 *
	 * @phpstan-param list<int> $variants
	 *
	 * @param array<mixed> $rows     The product's mockup styles by placement.
	 * @param string[]     $chosen   The chosen style ids, first the main image.
	 * @param int[]        $variants The variants of the task.
	 * @return list<string>
	 */
	public static function styles_for( array $rows, array $chosen, array $variants ): array {
		$known  = array();
		$usable = array();
		$open   = array();
		$listed = array();

		foreach ( $rows as $row ) {
			$placement = is_array( $row ) && is_scalar( $row['placement'] ?? null ) ? (string) $row['placement'] : '';

			foreach ( is_array( $row ) && is_array( $row['mockup_styles'] ?? null ) ? $row['mockup_styles'] : array() as $style ) {
				if ( ! is_array( $style ) || ! is_numeric( $style['id'] ?? null ) ) {
					continue;
				}

				$sig  = $placement . '|' . (string) ( $style['category_name'] ?? '' ) . '|' . (string) ( $style['view_name'] ?? '' );
				$only = $style['restricted_to_variants'] ?? null;

				$known[ (string) $style['id'] ] = $sig;

				if ( ! is_array( $only ) ) {
					$open[ $sig ] ??= (string) $style['id'];

					continue;
				}

				$only = array_map( 'intval', $only );

				foreach ( $only as $variant ) {
					$listed[ $variant ] = true;
				}

				if ( array() === array_diff( $variants, $only ) ) {
					$usable[ $sig ] ??= (string) $style['id'];
				}
			}
		}

		if ( array() === $known ) {
			return array_values( array_map( 'strval', $chosen ) );
		}

		$styles = array();
		$mine   = array() !== array_intersect_key( array_flip( $variants ), $listed );

		foreach ( $chosen as $id ) {
			$sig   = $known[ (string) $id ] ?? '';
			$found = $usable[ $sig ] ?? ( $mine ? null : ( $open[ $sig ] ?? null ) );

			if ( null !== $found && ! in_array( $found, $styles, true ) ) {
				$styles[] = $found;
			}
		}

		return $styles;
	}

	/**
	 * Phase 88 (ADR-152): the photos Printful can make of a base product, one
	 * per name (placement, category and view) in Printful's order, for the
	 * administrator's choice on the base product. Seasonal photos are left
	 * out. Each has the id the base product keeps (the one of its first
	 * variant where there is one; styles_for() finds each model's own) and
	 * how many of its sizes have it, by the rules of styles_for().
	 *
	 * @param array<mixed>                         $rows     The product's mockup styles by placement.
	 * @param array<string, array<string, string>> $variants The base product's variant by colour and size.
	 * @return list<array{id: string, ids: list<string>, name: string, sizes: int, total: int}>
	 */
	public static function style_choices( array $rows, array $variants ): array {
		$size_of = array();

		foreach ( $variants as $by_size ) {
			foreach ( $by_size as $size => $variant ) {
				$size_of[ (int) $variant ] ??= (string) $size;
			}
		}

		$first      = (int) array_key_first( $size_of );
		$placements = array();
		$found      = array();
		$listed     = array();

		foreach ( $rows as $row ) {
			$placement = is_array( $row ) && is_scalar( $row['placement'] ?? null ) ? (string) $row['placement'] : '';

			foreach ( is_array( $row ) && is_array( $row['mockup_styles'] ?? null ) ? $row['mockup_styles'] : array() as $style ) {
				$category = is_array( $style ) ? (string) ( $style['category_name'] ?? '' ) : '';

				if ( ! is_array( $style ) || ! is_numeric( $style['id'] ?? null ) || 1 === preg_match( self::SEASONAL, $category ) ) {
					continue;
				}

				$sig  = $placement . '|' . $category . '|' . (string) ( $style['view_name'] ?? '' );
				$only = is_array( $style['restricted_to_variants'] ?? null ) ? array_map( 'intval', $style['restricted_to_variants'] ) : null;

				$placements[ $placement ] = true;
				$found[ $sig ]          ??= array(
					'ids'       => array(),
					'open'      => '',
					'mine'      => '',
					'variants'  => array(),
					'name'      => sanitize_text_field( $category . ' / ' . (string) ( $style['view_name'] ?? '' ) ),
					'placement' => $placement,
				);

				$found[ $sig ]['ids'][] = (string) $style['id'];

				if ( null === $only ) {
					$found[ $sig ]['open'] = '' === $found[ $sig ]['open'] ? (string) $style['id'] : $found[ $sig ]['open'];

					continue;
				}

				foreach ( $only as $variant ) {
					$listed[ $variant ]                    = true;
					$found[ $sig ]['variants'][ $variant ] = true;
				}

				if ( '' === $found[ $sig ]['mine'] && in_array( $first, $only, true ) ) {
					$found[ $sig ]['mine'] = (string) $style['id'];
				}
			}
		}

		$total   = count( array_unique( $size_of ) );
		$choices = array();

		foreach ( $found as $style ) {
			$sizes = array();

			foreach ( $size_of as $variant => $size ) {
				if ( isset( $style['variants'][ $variant ] ) || ( '' !== $style['open'] && ! isset( $listed[ $variant ] ) ) ) {
					$sizes[ $size ] = true;
				}
			}

			$choices[] = array(
				'id'    => '' !== $style['mine'] ? $style['mine'] : ( '' !== $style['open'] ? $style['open'] : $style['ids'][0] ),
				'ids'   => $style['ids'],
				'name'  => 1 < count( $placements ) ? $style['name'] . ' (' . $style['placement'] . ')' : $style['name'],
				'sizes' => array() === $size_of ? 0 : count( $sizes ),
				'total' => $total,
			);
		}

		return $choices;
	}

	/**
	 * The photos Printful can make of a base product (style_choices()).
	 *
	 * @param int                                  $id       Printful product.
	 * @param array<string, array<string, string>> $variants The base product's variant by colour and size.
	 * @return list<array{id: string, ids: list<string>, name: string, sizes: int, total: int}>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function photo_choices( int $id, array $variants ): array {
		return self::style_choices( self::style_rows( $this->api, $id ), $variants );
	}

	/**
	 * A product's rows of mockup styles, kept a day.
	 *
	 * @param PrintfulApi $api Printful.
	 * @param int         $id  Printful product.
	 * @return array<mixed>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public static function style_rows( PrintfulApi $api, int $id ): array {
		$rows = get_transient( self::STYLE_ROWS . $id );

		if ( is_array( $rows ) ) {
			return $rows;
		}

		$rows = $api->mockup_styles( $id, self::REGION );

		set_transient( self::STYLE_ROWS . $id, $rows, DAY_IN_SECONDS );

		return $rows;
	}

	/**
	 * The names of a product's mockup styles, by id: the base product keeps
	 * only their ids.
	 *
	 * @param int $id Printful product.
	 * @return array<string>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	public function style_names( int $id ): array {
		$names = get_transient( self::STYLE_NAMES . $id );

		if ( is_array( $names ) ) {
			return $names;
		}

		$names = array();

		foreach ( $this->api->mockup_styles( $id, self::REGION ) as $row ) {
			foreach ( is_array( $row ) && is_array( $row['mockup_styles'] ?? null ) ? $row['mockup_styles'] : array() as $style ) {
				if ( is_array( $style ) && is_numeric( $style['id'] ?? null ) ) {
					$names[ (string) $style['id'] ] = sanitize_text_field( (string) ( $style['category_name'] ?? '' ) . ' / ' . (string) ( $style['view_name'] ?? '' ) );
				}
			}
		}

		set_transient( self::STYLE_NAMES . $id, $names, DAY_IN_SECONDS );

		return $names;
	}

	/**
	 * The photos the administrator can choose for a product (a style belongs
	 * to the product, not to a placement). Ticked by default: the style of
	 * every flat part, else of the front and back, else the first.
	 *
	 * @param array<mixed>                                 $rows    Mockup styles by placement.
	 * @param array<array{placement: string, style?: int}> $sides   The product's sides.
	 * @param int                                          $variant Variant.
	 * @param bool                                         $flat    Whether the product is designed flat.
	 * @return list<array{id: int, category: string, view: string, default: bool}>
	 */
	private static function photos( array $rows, array $sides, int $variant, bool $flat ): array {
		$main     = array_filter( $sides, static fn( array $side ): bool => $flat || in_array( $side['placement'], array( 'default', 'front', 'back' ), true ) );
		$defaults = array_filter( array_map( 'intval', array_column( $main, 'style' ) ) );
		$photos   = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! in_array( $row['placement'] ?? '', array_column( $sides, 'placement' ), true ) ) {
				continue;
			}

			foreach ( self::usable_styles( $row, $variant ) as $style ) {
				$id = (int) $style['id'];

				$photos[ $id ] ??= array(
					'id'       => $id,
					'category' => sanitize_text_field( (string) ( $style['category_name'] ?? '' ) ),
					'view'     => sanitize_text_field( (string) ( $style['view_name'] ?? '' ) ),
					'default'  => in_array( $id, $defaults, true ),
				);
			}
		}

		$photos = array_values( $photos );

		if ( array() === $defaults && array() !== $photos ) {
			$photos[0]['default'] = true;
		}

		return $photos;
	}

	/**
	 * The stitch colours of a cut-and-sew product: Printful refuses a task
	 * without one (a real answer, 2026-10-31), and not every product has
	 * white (12 of 142 offer black and clear).
	 *
	 * @param array<mixed> $product v2 product.
	 * @return list<string>
	 */
	public static function stitches( array $product ): array {
		foreach ( is_array( $product['product_options'] ?? null ) ? $product['product_options'] : array() as $option ) {
			if ( is_array( $option ) && 'stitch_color' === ( $option['name'] ?? null ) ) {
				$values = is_array( $option['values'] ?? null ) ? array_keys( $option['values'] ) : array();

				return array() === $values ? array( 'white' ) : array_map( 'strval', $values );
			}
		}

		return array();
	}

	/**
	 * The name of a stitch colour for the administrator.
	 *
	 * @param string $stitch Stitch colour.
	 */
	public static function stitch_name( string $stitch ): string {
		return match ( $stitch ) {
			'white' => __( 'White', 'merchboard' ),
			'black' => __( 'Black', 'merchboard' ),
			'clear' => __( 'Clear', 'merchboard' ),
			default => $stitch,
		};
	}

	/**
	 * Whether a URL names a PNG.
	 *
	 * @param string $url URL.
	 */
	private static function png_url( string $url ): bool {
		return str_ends_with( strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '.png' );
	}

	/**
	 * The sides with their flat pattern; a side without one is left out: it
	 * has nothing to design on.
	 *
	 * @param list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, style: int}> $sides   Sides.
	 * @param array<mixed>                                                                                                                                  $rows    Mockup templates.
	 * @param int                                                                                                                                           $variant Variant.
	 * @param bool                                                                                                                                          $clear   Whether it is a clear case: its overlays (`primary`) are its templates.
	 * @return list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, style: int, template: string, template_width: int, template_height: int, area: array{x: int, y: int, width: int, height: int}}>
	 */
	private static function with_templates( array $sides, array $rows, int $variant, bool $clear = false ): array {
		$found = array();

		foreach ( $rows as $row ) {
			$placement = is_array( $row ) && is_string( $row['placement'] ?? null ) ? $row['placement'] : '';
			$url       = is_array( $row ) && is_string( $row['image_url'] ?? null ) ? $row['image_url'] : '';
			$ids       = is_array( $row ) && is_array( $row['catalog_variant_ids'] ?? null ) ? array_map( 'intval', $row['catalog_variant_ids'] ) : array();

			if ( '' !== $placement && 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && ( 'template' === ( $row['role'] ?? '' ) || ( $clear && self::overlay( $row ) ) ) && in_array( $variant, $ids, true ) ) {
				// A PNG goes before another format (ADR-114).
				if ( ! isset( $found[ $placement ] ) || ( ! self::png_url( (string) $found[ $placement ]['image_url'] ) && self::png_url( $url ) ) ) {
					$found[ $placement ] = $row;
				}
			}
		}

		$kept = array();

		foreach ( $sides as $side ) {
			$row    = $found[ $side['placement'] ] ?? null;
			$width  = is_array( $row ) ? (int) ( $row['template_width'] ?? 0 ) : 0;
			$height = is_array( $row ) ? (int) ( $row['template_height'] ?? 0 ) : 0;

			if ( ! is_array( $row ) || $width < 1 || $height < 1 ) {
				continue;
			}

			$kept[] = array_merge(
				$side,
				array(
					'template'        => (string) $row['image_url'],
					'template_width'  => $width,
					'template_height' => $height,
					'area'            => array(
						'x'      => (int) ( $row['print_area_left'] ?? 0 ),
						'y'      => (int) ( $row['print_area_top'] ?? 0 ),
						'width'  => (int) ( $row['print_area_width'] ?? 0 ),
						'height' => (int) ( $row['print_area_height'] ?? 0 ),
					),
				)
			);
		}

		return $kept;
	}

	/**
	 * Whether a template is the picture of a phone that lies over the
	 * design (a clear case has no other, ADR-158).
	 *
	 * @param array<mixed> $row Mockup template.
	 */
	public static function overlay( array $row ): bool {
		return 'primary' === ( $row['role'] ?? '' ) && 'overlay' === ( $row['template_positioning'] ?? '' );
	}

	/**
	 * The sides with Printful's labelled pattern where v1 has one of the same
	 * shape: it says where the safe print area and the folds are. Without it
	 * the plain pattern stands, so a 429 waits but nothing else stops the import.
	 *
	 * @phpstan-param list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, style: int, template: string, template_width: int, template_height: int, area: array{x: int, y: int, width: int, height: int}}> $sides
	 * @phpstan-return list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, style: int, template: string, template_width: int, template_height: int, area: array{x: int, y: int, width: int, height: int}}>
	 *
	 * @param int                         $id      Printful product.
	 * @param array<array<string, mixed>> $sides   Sides with their template.
	 * @param int                         $variant Variant.
	 * @return array<array<string, mixed>>
	 * @throws PrintfulException When Printful asks us to wait.
	 */
	private function with_labels( int $id, array $sides, int $variant ): array {
		try {
			$answer = $this->api->templates( $id );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				throw $e;
			}

			return $sides;
		}

		$ids = array();

		foreach ( is_array( $answer['variant_mapping'] ?? null ) ? $answer['variant_mapping'] : array() as $mapping ) {
			if ( is_array( $mapping ) && (int) ( $mapping['variant_id'] ?? 0 ) === $variant && is_array( $mapping['templates'] ?? null ) ) {
				$ids = array_column( array_filter( $mapping['templates'], 'is_array' ), 'template_id', 'placement' );
			}
		}

		$rows = array_column( array_filter( is_array( $answer['templates'] ?? null ) ? $answer['templates'] : array(), 'is_array' ), null, 'template_id' );

		foreach ( $sides as $index => $side ) {
			$row    = $rows[ $ids[ $side['placement'] ] ?? 0 ] ?? null;
			$width  = is_array( $row ) ? (int) ( $row['print_area_width'] ?? 0 ) : 0;
			$height = is_array( $row ) ? (int) ( $row['print_area_height'] ?? 0 ) : 0;
			$url    = is_array( $row ) && is_string( $row['image_url'] ?? null ) ? $row['image_url'] : '';

			// Another shape would put the print somewhere else than the pattern says.
			if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || $width < 1 || $height < 1 || abs( $width / $height - $side['area']['width'] / max( 1, $side['area']['height'] ) ) > 0.02 ) {
				continue;
			}

			$sides[ $index ] = array_merge(
				$side,
				array(
					'template'        => $url,
					'template_width'  => (int) ( $row['template_width'] ?? 0 ),
					'template_height' => (int) ( $row['template_height'] ?? 0 ),
					'area'            => array(
						'x'      => (int) ( $row['print_area_left'] ?? 0 ),
						'y'      => (int) ( $row['print_area_top'] ?? 0 ),
						'width'  => $width,
						'height' => $height,
					),
				)
			);
		}

		return $sides;
	}

	/**
	 * A category and its subcategories.
	 *
	 * @param int $category Category.
	 * @return array<int, true>
	 * @throws PrintfulException When Printful refuses or fails.
	 */
	private function descendants( int $category ): array {
		$children = array();

		foreach ( $this->categories() as $entry ) {
			$children[ $entry['parent'] ][] = $entry['id'];
		}

		$found = array( $category => true );
		$queue = array( $category );

		while ( array() !== $queue ) {
			foreach ( $children[ array_shift( $queue ) ] ?? array() as $child ) {
				if ( ! isset( $found[ $child ] ) ) {
					$found[ $child ] = true;
					$queue[]         = $child;
				}
			}
		}

		return $found;
	}

	/**
	 * The placements with a print file of a variant (the first one), with
	 * the print file's size.
	 *
	 * @param array<string, mixed> $printfiles Print files answer.
	 * @param int                  $variant    Variant.
	 * @return list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int}>
	 */
	private static function sides( array $printfiles, int $variant ): array {
		$files   = array();
		$mapping = array();
		$labels  = is_array( $printfiles['available_placements'] ?? null ) ? $printfiles['available_placements'] : array();

		foreach ( is_array( $printfiles['printfiles'] ?? null ) ? $printfiles['printfiles'] : array() as $file ) {
			if ( is_array( $file ) && is_numeric( $file['printfile_id'] ?? null ) ) {
				$files[ (int) $file['printfile_id'] ] = $file;
			}
		}

		foreach ( is_array( $printfiles['variant_printfiles'] ?? null ) ? $printfiles['variant_printfiles'] : array() as $entry ) {
			if ( is_array( $entry ) && ( (int) ( $entry['variant_id'] ?? 0 ) === $variant || array() === $mapping ) && is_array( $entry['placements'] ?? null ) ) {
				$mapping = $entry['placements'];
			}
		}

		$sides = array();

		foreach ( $labels as $placement => $label ) {
			$file   = $files[ (int) ( $mapping[ $placement ] ?? 0 ) ] ?? null;
			$width  = is_array( $file ) ? (int) ( $file['width'] ?? 0 ) : 0;
			$height = is_array( $file ) ? (int) ( $file['height'] ?? 0 ) : 0;
			$dpi    = min( BaseView::MAX_DPI, max( BaseView::MIN_DPI, is_array( $file ) ? (int) ( $file['dpi'] ?? 150 ) : 150 ) );
			$name   = mb_substr( trim( sanitize_text_field( is_string( $label ) ? $label : ucfirst( str_replace( '_', ' ', (string) $placement ) ) ) ), 0, 60 );
			$mm_w   = (int) round( $width * 25.4 / $dpi );
			$mm_h   = (int) round( $height * 25.4 / $dpi );

			if ( ! is_string( $placement ) || '' === $name || $mm_w < 1 || $mm_h < 1 || max( $mm_w, $mm_h ) > BaseView::CATALOG_MM ) {
				continue;
			}

			$sides[] = array(
				'placement' => $placement,
				'name'      => $name,
				'width_mm'  => $mm_w,
				'height_mm' => $mm_h,
				'dpi'       => $dpi,
				'width'     => $width,
				'height'    => $height,
			);
		}

		return $sides;
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason PrintfulException reason.
	 * @throws PrintfulException Always.
	 */
	private static function fail( string $reason ): never {
		throw new PrintfulException( $reason );
	}
}
