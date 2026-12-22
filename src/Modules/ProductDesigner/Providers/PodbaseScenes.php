<?php
/**
 * The scenes per model of a Podbase base product (step 85.5).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

/**
 * Step 85.5 (ADR-149): the provider has no mockup API, so its own mockup
 * files are made into scenes ahead (bin/podbase-scenes.mjs) and packed in
 * ZIP files of at most 20 MB: `manifest.json` and one atlas PNG per scene.
 * The administrator uploads them on the base product, one or more at a time;
 * each scene goes to the models whose variant ids it lists, as a scene of
 * the model side (`model_scenes`: size → scenes, the front first). A scene
 * listed as `fallback` (a Tough scene for MagSafe and Magnetic Tough, the
 * owner's choice 2026-12-22) is kept only for models without one of their
 * own. A scene replaces the model's scene of the same name; nothing else is
 * removed but by "Remove the scenes".
 *
 * A model without a scene is not sold (PodbaseCatalog::off(), the owner's
 * answer 3): hidden in the shop, never deleted. The atlases are layer assets
 * under hashed names; no file or text names the provider.
 */
final class PodbaseScenes {

	/**
	 * The largest ZIP file read (the pack's are at most 20 MB).
	 */
	public const MAX_ZIP = 26214400;

	/**
	 * The most scenes a model keeps.
	 */
	public const MAX_PER_MODEL = 6;

	/**
	 * The pack's format.
	 */
	private const FORMAT = 1;

	private const MAX_ENTRIES = 400;

	private const MAX_MANIFEST = 4194304;

	private const ATLAS = '/^[a-f0-9]{16}\.png$/';

	private const NAME = '/^[A-Z0-9]{1,12}$/';

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository   $bases   Base products.
	 * @param BaseProductService      $service Base products' changes.
	 * @param DesignerAssetRepository $assets  Assets.
	 * @param DesignerFiles           $files   Files of our own (moved, not uploaded).
	 */
	public function __construct(
		private BaseProductRepository $bases,
		private BaseProductService $service,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files
	) {}

	/**
	 * Stored scenes, normalised: by size, each a scene with its atlas.
	 *
	 * @param mixed $data Stored value.
	 * @return array<string, list<array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}>>
	 */
	public static function map( mixed $data ): array {
		$map = array();

		foreach ( is_array( $data ) ? $data : array() as $size => $scenes ) {
			$kept = array();

			foreach ( is_array( $scenes ) ? $scenes : array() as $scene ) {
				$entry = is_array( $scene ) ? self::entry( $scene ) : null;

				if ( null !== $entry && count( $kept ) < self::MAX_PER_MODEL ) {
					$kept[] = $entry;
				}
			}

			if ( array() !== $kept ) {
				$map[ (string) $size ] = $kept;
			}
		}

		return $map;
	}

	/**
	 * The atlases a base product's scenes use.
	 *
	 * @param array<string, list<array{asset: int}>> $map map().
	 * @return list<int>
	 */
	public static function assets( array $map ): array {
		$ids = array();

		foreach ( $map as $scenes ) {
			foreach ( $scenes as $scene ) {
				$ids[ $scene['asset'] ] = true;
			}
		}

		return array_keys( $ids );
	}

	/**
	 * The sizes of a base product that have no scene.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Its provider data.
	 * @return list<string>
	 */
	public static function missing( BaseProduct $base, ?array $provider ): array {
		$scenes = self::map( $provider['model_scenes'] ?? null );

		return array_values( array_filter( $base->sizes, static fn( string $size ): bool => ! isset( $scenes[ $size ] ) ) );
	}

	/**
	 * Reads an uploaded ZIP of the scene pack into the base product's scenes.
	 *
	 * @param int          $id   Base product.
	 * @param array<mixed> $file The upload (one entry of $_FILES).
	 * @return array{scenes: int, models: int, other: int} The scenes read, the models they went to, and the scenes for none of its models.
	 * @throws DesignerException When the file or the base product is refused (DatabaseException when it cannot be stored).
	 */
	public function from_upload( int $id, array $file ): array {
		$path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';

		if ( UPLOAD_ERR_INI_SIZE === ( $file['error'] ?? null ) || UPLOAD_ERR_FORM_SIZE === ( $file['error'] ?? null ) ) {
			throw new DesignerException( DesignerException::FILE_TOO_LARGE );
		}

		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || '' === $path || ! is_uploaded_file( $path ) ) {
			throw new DesignerException( DesignerException::FILE_MISSING );
		}

		return $this->import( $id, $path );
	}

	/**
	 * Reads a ZIP of the scene pack into the base product's scenes.
	 *
	 * @param int    $id   Base product.
	 * @param string $path The ZIP.
	 * @return array{scenes: int, models: int, other: int} The scenes read, the models they went to, and the scenes for none of its models.
	 * @throws DesignerException When the file or the base product is refused (DatabaseException when it cannot be stored).
	 */
	public function import( int $id, string $path ): array {
		$base     = $this->bases->find( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $base || null === $provider || PodbaseCatalog::SOURCE !== $provider['source'] ) {
			throw new DesignerException( DesignerException::BASE_UNKNOWN );
		}

		if ( ! is_file( $path ) || (int) filesize( $path ) > self::MAX_ZIP ) {
			throw new DesignerException( DesignerException::FILE_TOO_LARGE );
		}

		return $this->read( $base, $provider, $path );
	}

	/**
	 * Removes all of a base product's scenes.
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When the user may not or it is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function remove( int $id ): void {
		$this->service->set_model_scenes( $id, array() );
	}

	/**
	 * Reads a pack's ZIP.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 * @param string               $path     The ZIP.
	 * @return array{scenes: int, models: int, other: int}
	 * @throws DesignerException When the file is refused (DatabaseException when it cannot be stored).
	 * @throws \Throwable What storing threw, after its atlases are deleted.
	 */
	private function read( BaseProduct $base, array $provider, string $path ): array {
		if ( ! class_exists( ZipArchive::class ) ) {
			throw new DesignerException( DesignerException::FILE_TYPE );
		}

		$zip = new ZipArchive();

		$opened = $zip->open( $path, ZipArchive::RDONLY );

		if ( true !== $opened || $zip->numFiles > self::MAX_ENTRIES ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP's own property.
			throw new DesignerException( DesignerException::FILE_TYPE );
		}

		try {
			$manifest = self::manifest( $zip );
			$sizes    = self::sizes( $provider );
			$scenes   = self::map( $provider['model_scenes'] ?? null );
			$made     = array();
			$read     = 0;
			$other    = 0;
			$models   = array();

			try {
				foreach ( $manifest as $item ) {
					$own      = array_values( array_unique( array_filter( array_map( static fn( string $variant ): ?string => $sizes[ $variant ] ?? null, $item['variants'] ) ) ) );
					$fallback = array_values( array_diff( array_unique( array_filter( array_map( static fn( string $variant ): ?string => $sizes[ $variant ] ?? null, $item['fallback'] ) ) ), $own ) );

					if ( array() === $own && array() === $fallback ) {
						++$other;
						continue;
					}

					// Two scenes can share an atlas: it is stored once.
					if ( ! isset( $stored[ $item['atlas'] ] ) ) {
						$bytes = $zip->getFromName( $item['atlas'] );
						$atlas = false === $bytes ? null : $this->atlas( $base, $bytes );

						if ( null === $atlas ) {
							throw new DesignerException( DesignerException::FILE_TYPE );
						}

						$stored[ $item['atlas'] ] = $atlas;
						$made[]                   = $atlas['asset'];
					}

					$atlas = $stored[ $item['atlas'] ];
					$asset = $atlas['asset'];

					if ( ! self::fits( $item['scene'], $atlas['width'], $atlas['height'] ) ) {
						throw new DesignerException( DesignerException::FILE_TYPE );
					}

					++$read;

					foreach ( array( array( $own, false ), array( $fallback, true ) ) as [ $for, $is_fallback ] ) {
						foreach ( $for as $size ) {
							$scenes[ $size ] = self::placed(
								$scenes[ $size ] ?? array(),
								array(
									'asset'    => $asset,
									'scene'    => $item['scene'],
									'name'     => $item['name'],
									'rank'     => $item['rank'],
									'fallback' => $is_fallback,
								)
							);
							$models[ $size ] = true;
						}
					}
				}

				$this->service->set_model_scenes( (int) $base->id, $scenes );
			} catch ( \Throwable $e ) {
				$this->forget( $made );

				throw $e;
			}

			// An atlas no model kept (a fallback beside a model's own scene).
			$this->forget( array_values( array_diff( $made, self::assets( $scenes ) ) ) );
		} finally {
			$zip->close();
		}

		return array(
			'scenes' => $read,
			'models' => count( $models ),
			'other'  => $other,
		);
	}

	/**
	 * A model's scenes with one more: it replaces the one of its name; a
	 * model's own scene removes the fallbacks, and a fallback is not added
	 * beside an own scene. The front first.
	 *
	 * @param list<array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}> $scenes The model's scenes.
	 * @param array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}       $scene  The new one.
	 * @return list<array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}>
	 */
	public static function placed( array $scenes, array $scene ): array {
		$owns = array_filter( $scenes, static fn( array $one ): bool => ! $one['fallback'] );

		if ( $scene['fallback'] && array() !== $owns ) {
			return $scenes;
		}

		$kept = array_filter( $scenes, static fn( array $one ): bool => $one['name'] !== $scene['name'] && ( $scene['fallback'] || ! $one['fallback'] ) );
		$kept = array_merge( array_values( $kept ), array( $scene ) );

		usort( $kept, static fn( array $a, array $b ): int => array( $a['rank'], $a['name'] ) <=> array( $b['rank'], $b['name'] ) );

		return array_slice( $kept, 0, self::MAX_PER_MODEL );
	}

	/**
	 * The pack's manifest, checked.
	 *
	 * @param ZipArchive $zip The ZIP.
	 * @return list<array{atlas: string, scene: array<string, mixed>, name: string, rank: int, variants: list<string>, fallback: list<string>}>
	 * @throws DesignerException When it is not a scene pack.
	 */
	private static function manifest( ZipArchive $zip ): array {
		$stat = $zip->statName( 'manifest.json' );
		$json = false !== $stat && $stat['size'] <= self::MAX_MANIFEST ? $zip->getFromName( 'manifest.json' ) : false;
		$data = false === $json ? null : json_decode( $json, true );

		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? null ) || ! is_array( $data['scenes'] ?? null ) ) {
			throw new DesignerException( DesignerException::FILE_TYPE );
		}

		$scenes = array();

		foreach ( $data['scenes'] as $item ) {
			$entry = is_array( $item ) ? self::entry( array( 'asset' => 1 ) + $item ) : null;
			$atlas = is_array( $item ) ? ( $item['atlas'] ?? null ) : null;

			if ( null === $entry || ! is_string( $atlas ) || 1 !== preg_match( self::ATLAS, $atlas ) ) {
				throw new DesignerException( DesignerException::FILE_TYPE );
			}

			$scenes[] = array(
				'atlas'    => $atlas,
				'scene'    => $entry['scene'],
				'name'     => $entry['name'],
				'rank'     => $entry['rank'],
				'variants' => self::ids( $item['variants'] ?? null ),
				'fallback' => self::ids( $item['fallback'] ?? null ),
			);
		}

		return $scenes;
	}

	/**
	 * A stored or packed scene, checked, or null.
	 *
	 * @param array<mixed> $data Scene.
	 * @return array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}|null
	 */
	private static function entry( array $data ): ?array {
		$scene = $data['scene'] ?? null;
		$name  = $data['name'] ?? null;
		$rank  = $data['rank'] ?? null;
		$asset = $data['asset'] ?? null;

		if ( ! is_int( $asset ) || $asset < 1 || ! is_array( $scene ) || ! BaseView::scene_ok( $scene ) || ! is_string( $name ) || 1 !== preg_match( self::NAME, $name ) || ! is_int( $rank ) || $rank < 0 || $rank > 9 ) {
			return null;
		}

		/**
		 * Checked by scene_ok() above.
		 *
		 * @var array<string, mixed> $scene
		 */
		return array(
			'asset'    => $asset,
			'scene'    => $scene,
			'name'     => $name,
			'rank'     => $rank,
			'fallback' => true === ( $data['fallback'] ?? false ),
		);
	}

	/**
	 * Variant ids of a manifest.
	 *
	 * @param mixed $value List.
	 * @return list<string>
	 */
	private static function ids( mixed $value ): array {
		return array_values( array_filter( is_array( $value ) ? $value : array(), static fn( mixed $id ): bool => is_string( $id ) && 1 === preg_match( PodbaseApi::VARIANT, $id ) ) );
	}

	/**
	 * Each variant's size (model) of a base product.
	 *
	 * @param array<string, mixed> $provider Provider data.
	 * @return array<string, string>
	 */
	private static function sizes( array $provider ): array {
		$sizes = array();

		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $by_size ) {
			foreach ( is_array( $by_size ) ? $by_size : array() as $size => $variant ) {
				if ( is_string( $variant ) ) {
					$sizes[ $variant ] = (string) $size;
				}
			}
		}

		return $sizes;
	}

	/**
	 * Stores an atlas as a layer asset, or null when it is not a PNG.
	 *
	 * @param BaseProduct $base  Base product.
	 * @param string      $bytes PNG.
	 * @return array{asset: int, width: int, height: int}|null
	 * @throws DesignerException When it cannot be stored (DatabaseException in the database).
	 */
	private function atlas( BaseProduct $base, string $bytes ): ?array {
		$size = getimagesizefromstring( $bytes );

		if ( false === $size || IMAGETYPE_PNG !== $size[2] ) {
			return null;
		}

		$path = DesignerFiles::temporary_path( 'merchboard-scene' );

		if ( false === file_put_contents( $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the atlas.
			throw new DesignerException( DesignerException::FILE_MISSING );
		}

		try {
			$file = $this->files->store(
				array(
					'name'     => 'scene.png',
					'tmp_name' => $path,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $bytes ),
				),
				true
			);
		} finally {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}

		$asset = 0;

		try {
			$asset = $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – scene', $file );
		} finally {
			if ( 0 === $asset ) {
				$this->files->delete( $file['file'] );
			}
		}

		return array(
			'asset'  => $asset,
			'width'  => (int) $size[0],
			'height' => (int) $size[1],
		);
	}

	/**
	 * Whether every part a scene takes from its atlas lies in it.
	 *
	 * @param array<string, mixed> $scene  Scene.
	 * @param int                  $width  Atlas width.
	 * @param int                  $height Atlas height.
	 */
	public static function fits( array $scene, int $width, int $height ): bool {
		foreach ( is_array( $scene['steps'] ?? null ) ? $scene['steps'] : array() as $step ) {
			$rect = is_array( $step ) ? ( 'image' === ( $step['type'] ?? null ) ? ( $step['rect'] ?? null ) : ( $step['mask'] ?? null ) ) : null;

			if ( is_array( $rect ) && ( (int) ( $rect['x'] ?? 0 ) + (int) ( $rect['width'] ?? 0 ) > $width || (int) ( $rect['y'] ?? 0 ) + (int) ( $rect['height'] ?? 0 ) > $height ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Deletes atlases no scene uses.
	 *
	 * @param array<int> $ids Assets.
	 * @phpstan-param list<int> $ids
	 */
	private function forget( array $ids ): void {
		foreach ( $ids as $id ) {
			try {
				$asset = $this->assets->find( $id );

				if ( null !== $asset ) {
					$this->assets->delete( $id );
					$this->files->delete( $asset['file'] );
				}
			} catch ( DatabaseException ) {
				continue;
			}
		}
	}
}
