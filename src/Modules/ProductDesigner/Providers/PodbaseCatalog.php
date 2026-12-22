<?php
/**
 * Podbase's catalog as base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Step 85.3 (ADR-147, ADR-148): one base product per Podbase product, its
 * phone models as sizes. Podbase's catalog gives the products and models
 * (`GET /catalog`); the print sizes come from PodbaseSpecs. A variant without
 * a print size is not offered, and only the phone cases of 2.21.0 can be
 * imported: the rest is listed as "Coming later".
 *
 * A phone case is one model side (ADR-146 points 1 and 9): its print size is
 * the largest width and height of the models, and each model is a format.
 * "Full file area" cases (Tough, MagSafe, Magnetic, Snap) are printed around
 * the edge (`wrap`) at the setting's dpi; "Cut-out" cases (Clear) are not,
 * at 300 dpi. The base product starts as a white sheet per side, like
 * Printify without a shop: no render is made, as Podbase has no mockup API.
 * Its shapes and scenes come from the Podbase pack (85.4–85.5).
 *
 * A base product's provider data keeps `podbase` (the sheet's product name,
 * the type and each model's SKU) and, after a check against the catalog,
 * `podbase_gone`: the variants Podbase no longer has. Those are switched off
 * (hidden in the shop, never deleted) and come back if Podbase has them
 * again.
 */
final class PodbaseCatalog implements CatalogRenderer {

	public const SOURCE = 'podbase';

	/**
	 * The side's placement: a phone case is printed on its back.
	 */
	public const PLACEMENT = 'back';

	/**
	 * The white sheet's size and the print area on it (as Printify's sheets).
	 */
	private const TEMPLATE = 1000;

	private const AREA = 800;

	/**
	 * Constructor.
	 *
	 * @param PodbaseApi $api Podbase.
	 */
	public function __construct( private PodbaseApi $api ) {
	}

	/**
	 * Whether Podbase is switched on and has a key.
	 */
	public function available(): bool {
		return $this->api->available();
	}

	/**
	 * The catalog's products for the import list: how many models have a
	 * print size, and whether the product can be imported now.
	 *
	 * @param string $query Words in the title ('' for all).
	 * @return list<array{id: string, title: string, models: int, usable: int, importable: bool}>
	 * @throws PodbaseException When Podbase refuses or fails.
	 */
	public function products( string $query = '' ): array {
		$out   = array();
		$split = preg_split( '/\s+/', mb_strtolower( trim( $query ) ) );
		$words = array_filter( false === $split ? array() : $split );

		foreach ( $this->api->catalog() as $product ) {
			$title = mb_strtolower( $product['title'] );

			if ( array() !== array_filter( $words, static fn( string $word ): bool => ! str_contains( $title, $word ) ) ) {
				continue;
			}

			$usable = self::usable( $product['variants'] );
			$out[]  = array(
				'id'         => $product['id'],
				'title'      => $product['title'],
				'models'     => count( $product['variants'] ),
				'usable'     => count( $usable ),
				'importable' => array() !== $usable && PodbaseSpecs::phone_case( (string) reset( $usable )['product'] ),
			);
		}

		return $out;
	}

	/**
	 * What the administrator can pick from a product: its phone models (with
	 * a print size) as sizes, one colour and one model side.
	 *
	 * @param string $ref   Podbase's product id.
	 * @param int    $group Not used.
	 * @return array{name: string, description: string, image: string, colors: list<array{name: string, hex: string}>, sizes: list<string>, sides: list<array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, template_width: int, template_height: int, area: array{x: int, y: int, width: int, height: int}, sizes: list<string>, formats: array<string, array{width_mm: float, height_mm: float}>}>, variants: array<string, array<string, string>>, flat: bool, printed: bool, wrap: bool, type: string, sheet: string, skus: array<string, string>, left_out: int}
	 * @throws PodbaseException When Podbase refuses or fails, or the product cannot be a base product.
	 */
	public function choice( string $ref, int $group = 0 ): array {
		unset( $group );

		$product = null;

		foreach ( $this->api->catalog() as $one ) {
			if ( $one['id'] === $ref ) {
				$product = $one;
				break;
			}
		}

		if ( null === $product ) {
			self::fail( PodbaseException::INVALID );
		}

		$usable = self::usable( $product['variants'] );
		$first  = reset( $usable );

		if ( false === $first || ! PodbaseSpecs::phone_case( $first['product'] ) ) {
			self::fail( PodbaseException::INVALID );
		}

		$type   = $first['type'];
		$dpi    = PodbaseSpecs::CUTOUT === $type ? PodbaseSpecs::CUTOUT_DPI : Settings::podbase_full_dpi();
		$pixels = array();
		$map    = array();
		$skus   = array();

		foreach ( $usable as $id => $spec ) {
			// One type per product: a stray row of the other type is left out.
			if ( $spec['type'] !== $type ) {
				continue;
			}

			$size = BaseProduct::size_name( $spec['name'] );

			if ( '' === $size || mb_strlen( $size ) > BaseProduct::MAX_SIZE_LENGTH || isset( $pixels[ $size ] ) ) {
				continue;
			}

			$pixels[ $size ] = array( $spec['width'], $spec['height'] );
			$map[ $size ]    = $id;
			$skus[ $size ]   = $spec['sku'];
		}

		$sizes = array_map( 'strval', array_keys( $pixels ) );
		$model = ModelFrames::formats( $pixels, $dpi );
		$side  = self::side( $model['width_mm'], $model['height_mm'], $dpi );

		if ( null === $side || array() === $model['formats'] ) {
			self::fail( PodbaseException::INVALID );
		}

		// A phone case is a model side (ADR-146 point 9): each model is a format, even when two are alike.
		$side = array_merge(
			$side,
			array(
				'sizes'   => array_map( 'strval', array_keys( $model['formats'] ) ),
				'formats' => $model['formats'],
			)
		);

		return array(
			'name'        => self::title( $product['title'] ),
			'description' => '',
			'image'       => '',
			'colors'      => array(
				array(
					'name' => GelatoCatalog::STANDARD_COLOR,
					'hex'  => '#ffffff',
				),
			),
			'sizes'       => $sizes,
			'sides'       => array( $side ),
			'variants'    => array( GelatoCatalog::STANDARD_COLOR => $map ),
			'flat'        => true,
			'printed'     => true,
			'wrap'        => PodbaseSpecs::FULL === $type,
			'type'        => $type,
			'sheet'       => $first['product'],
			'skus'        => $skus,
			'left_out'    => count( $product['variants'] ) - count( $sizes ),
		);
	}

	/**
	 * The provider data an import adds for Podbase (CatalogImport::create()).
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param array{wrap: bool, type: string, sheet: string, skus: array<string, string>} $choice The choice.
	 * @param string[]                                                                    $sizes  The ticked models.
	 * @return array{model_wrap: bool, podbase: array{type: string, sheet: string, skus: array<string, string>}, podbase_gone: list<string>}
	 */
	public static function provider_data( array $choice, array $sizes ): array {
		return array(
			'model_wrap'   => $choice['wrap'],
			'podbase'      => array(
				'type'  => $choice['type'],
				'sheet' => $choice['sheet'],
				'skus'  => array_intersect_key( $choice['skus'], array_flip( $sizes ) ),
			),
			'podbase_gone' => array(),
		);
	}

	/**
	 * The variants of a base product that are switched off, keyed by variant
	 * id: those Podbase no longer has (by the last check), those whose
	 * model has no scene (step 85.5, ADR-149: a model without a scene is not
	 * sold), and on a cut-out (Clear) those whose model has no approved shape
	 * (step 85.6: the case is printed in its shape).
	 *
	 * @param array<string, mixed>|null $provider Provider data.
	 * @return array<string, true>
	 */
	public static function off( ?array $provider ): array {
		$gone   = is_array( $provider['podbase_gone'] ?? null ) ? $provider['podbase_gone'] : array();
		$off    = array_fill_keys( array_values( array_filter( $gone, static fn( mixed $id ): bool => is_string( $id ) && 1 === preg_match( PodbaseApi::VARIANT, $id ) ) ), true );
		$scenes = PodbaseScenes::map( $provider['model_scenes'] ?? null );
		$cutout = PodbaseSpecs::CUTOUT === ( $provider['podbase']['type'] ?? null );
		$shapes = $cutout ? ModelShapes::shown( $provider ) : array();

		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $by_size ) {
			foreach ( is_array( $by_size ) ? $by_size : array() as $size => $id ) {
				if ( is_string( $id ) && ( ! isset( $scenes[ (string) $size ] ) || ( $cutout && ! isset( $shapes[ (string) $size ] ) ) ) ) {
					$off[ $id ] = true;
				}
			}
		}

		return $off;
	}

	/**
	 * A base product's variants against the catalog now: which are gone,
	 * and which of the catalog's models with a print size it lacks.
	 *
	 * @param array<string, mixed> $provider Provider data (with `ref` and `variants`).
	 * @return array{gone: list<string>, new: list<string>}
	 * @throws PodbaseException When Podbase refuses or fails.
	 */
	public function compare( array $provider ): array {
		$ref  = is_string( $provider['ref'] ?? null ) ? $provider['ref'] : '';
		$have = array();

		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $by_size ) {
			foreach ( is_array( $by_size ) ? $by_size : array() as $size => $id ) {
				if ( is_string( $id ) ) {
					$have[ $id ] = (string) $size;
				}
			}
		}

		$now = array();
		$new = array();

		foreach ( $this->api->catalog( true ) as $product ) {
			if ( $product['id'] !== $ref ) {
				continue;
			}

			foreach ( self::usable( $product['variants'] ) as $id => $spec ) {
				$now[ $id ] = true;

				if ( ! isset( $have[ $id ] ) ) {
					$new[] = BaseProduct::size_name( $spec['name'] );
				}
			}
		}

		return array(
			'gone' => array_map( 'strval', array_keys( array_diff_key( $have, $now ) ) ),
			'new'  => $new,
		);
	}

	/**
	 * Nothing is rendered: a Podbase base product starts as white sheets.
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
	 * @throws PodbaseException Always.
	 */
	public function render( string $kind, array $import ): string {
		unset( $kind, $import );

		self::fail( PodbaseException::INVALID );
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
	 * Never called: Podbase returns no files.
	 *
	 * @param string $url URL.
	 * @throws PodbaseException Always.
	 */
	public function download( string $url ): string {
		unset( $url );

		self::fail( PodbaseException::INVALID );
	}

	/**
	 * Seconds between two looks at a pending render (none are made).
	 */
	public function poll_delay(): int {
		return 30;
	}

	/**
	 * Podbase's answer about a product and its print sizes.
	 *
	 * @param string $ref Podbase's product id.
	 * @return array<string, mixed>
	 * @throws PodbaseException When Podbase refuses or fails.
	 */
	public function diagnose( string $ref ): array {
		$product = array_values( array_filter( $this->api->catalog( true ), static fn( array $one ): bool => $one['id'] === $ref ) );
		$specs   = array();

		foreach ( $product[0]['variants'] ?? array() as $variant ) {
			$specs[ $variant['id'] ] = PodbaseSpecs::spec( $variant['id'] );
		}

		return array(
			'GET /catalog (' . $ref . ')' => $product[0] ?? null,
			'print sizes'                 => $specs,
		);
	}

	/**
	 * The variants with a print size, with the catalog's model name.
	 *
	 * @param list<array{id: string, name: string, in_stock: bool}> $variants Variants.
	 * @return array<string, array{product: string, model: string, sku: string, type: string, width: int, height: int, name: string}>
	 */
	private static function usable( array $variants ): array {
		$out = array();

		foreach ( $variants as $variant ) {
			$spec = PodbaseSpecs::spec( $variant['id'] );

			if ( null !== $spec ) {
				$out[ $variant['id'] ] = $spec + array( 'name' => $variant['name'] );
			}
		}

		return $out;
	}

	/**
	 * The suggested title: the product's name without the provider's.
	 *
	 * @param string $title Podbase's title.
	 */
	private static function title( string $title ): string {
		$title = trim( (string) preg_replace( '/\s{2,}/', ' ', (string) preg_replace( '/\bpod\s*base\b/i', '', $title ) ) );

		return mb_substr( '' === $title ? 'Phone case' : $title, 0, 191 );
	}

	/**
	 * The side: a white sheet with the print area in the shape of the
	 * largest model, at the product's dpi (lowered only if the file would be
	 * larger than the designer takes).
	 *
	 * @param int $mm_w Width in mm.
	 * @param int $mm_h Height in mm.
	 * @param int $dpi  The product's dpi.
	 * @return array{placement: string, name: string, width_mm: int, height_mm: int, dpi: int, width: int, height: int, technique: string, template_width: int, template_height: int, area: array{x: int, y: int, width: int, height: int}}|null
	 */
	private static function side( int $mm_w, int $mm_h, int $dpi ): ?array {
		$longest = max( $mm_w, $mm_h );

		if ( $mm_w < 1 || $mm_h < 1 || $longest > BaseView::CATALOG_MM ) {
			return null;
		}

		$dpi = max( BaseView::MIN_DPI, min( $dpi, BaseView::MAX_DPI, (int) floor( DesignerFiles::MAX_PIXELS * 25.4 / $longest ) ) );

		return array(
			'placement'       => self::PLACEMENT,
			'name'            => 'Back',
			'width_mm'        => $mm_w,
			'height_mm'       => $mm_h,
			'dpi'             => $dpi,
			'width'           => (int) round( $mm_w * $dpi / 25.4 ),
			'height'          => (int) round( $mm_h * $dpi / 25.4 ),
			'technique'       => 'dtg',
			'template_width'  => self::TEMPLATE,
			'template_height' => self::TEMPLATE,
			'area'            => ImageProbe::fit(
				array(
					'x'      => intdiv( self::TEMPLATE - self::AREA, 2 ),
					'y'      => intdiv( self::TEMPLATE - self::AREA, 2 ),
					'width'  => self::AREA,
					'height' => self::AREA,
				),
				$mm_w,
				$mm_h
			),
		);
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason PodbaseException reason.
	 * @throws PodbaseException Always.
	 */
	private static function fail( string $reason ): never {
		throw new PodbaseException( $reason );
	}
}
