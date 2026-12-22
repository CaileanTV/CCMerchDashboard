<?php
/**
 * Printify's template files of a base product (phase 83, ADR-145).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use ZipArchive;

/**
 * Reads the ZIP of templates Printify offers on a product's page (a PNG
 * per model, e.g. a phone case's, at the print file's exact pixels). Phase
 * 83 drew them over the print area, text and all; since phase 84 (ADR-146)
 * each is traced into the model's shape (source `template`, ShapeTracer)
 * and the picture itself is not kept. Optional: the measurement of the
 * provider's photos and the administrator's editor give the others.
 *
 * A file belongs to a size when their names agree (case, "Galaxy" and
 * "+"/"Plus" aside, and without a prefix every file shares, e.g.
 * "ToughCases") and its pixels are those of the size's print area at
 * Printify. Files and sizes without a match are listed for the
 * administrator.
 */
final class PrintifyTemplates {

	/**
	 * The most files read from a ZIP.
	 */
	public const MAX_FILES = 300;

	/**
	 * The most pixels on a side of a template.
	 */
	private const MAX_SIDE = 6000;

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository $bases   Base products.
	 * @param BaseProductService    $service Base products' changes (audit, rights).
	 * @param PrintifyApi|null      $api     Printify.
	 */
	public function __construct(
		private BaseProductRepository $bases,
		private BaseProductService $service,
		private ?PrintifyApi $api = null
	) {
	}

	/**
	 * Reads the templates from Printify's address of them.
	 *
	 * @param int    $id  Base product.
	 * @param string $url The address (PrintifyApi::TEMPLATES).
	 * @return int The sizes with a template.
	 * @throws PrintifyException When the address is another, or Printify refuses or fails.
	 * @throws DesignerException When the ZIP cannot be kept or holds nothing to read.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function from_url( int $id, string $url ): int {
		$base = $this->printify_base( $id );
		$path = self::temporary( $this->api()->templates( trim( $url ) ) );

		try {
			return $this->read( $base, $path );
		} finally {
			wp_delete_file( $path );
		}
	}

	/**
	 * A temporary file of a ZIP.
	 *
	 * @param string $zip The ZIP's bytes.
	 * @return string Its path.
	 * @throws DesignerException When it cannot be written.
	 */
	private static function temporary( string $zip ): string {
		$path = DesignerFiles::temporary_path( 'merchboard-templates' );

		if ( false === file_put_contents( $path, $zip ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary copy of the ZIP.
			throw new DesignerException( DesignerException::FILE_MISSING );
		}

		return $path;
	}

	/**
	 * Reads the templates from an uploaded ZIP.
	 *
	 * @param int                  $id   Base product.
	 * @param array<string, mixed> $file The upload ($_FILES entry).
	 * @return int The sizes with a template.
	 * @throws DesignerException When the upload is missing, too large or holds nothing to read (also PrintifyException when Printify refuses or fails, DatabaseException when it cannot be stored).
	 */
	public function from_upload( int $id, array $file ): int {
		$base = $this->printify_base( $id );
		$path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';

		if ( UPLOAD_ERR_INI_SIZE === ( $file['error'] ?? null ) || UPLOAD_ERR_FORM_SIZE === ( $file['error'] ?? null ) || (int) ( $file['size'] ?? 0 ) > DesignerFiles::MAX_BYTES ) {
			throw new DesignerException( DesignerException::FILE_TOO_LARGE );
		}

		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || '' === $path || ! is_uploaded_file( $path ) ) {
			throw new DesignerException( DesignerException::FILE_MISSING );
		}

		return $this->read( $base, $path );
	}

	/**
	 * Forgets what a base product's templates did not match, and the
	 * pictures phase 83 kept; the shapes traced from them stay.
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When the user may not or it is no Printify base product.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function remove( int $id ): void {
		$this->service->set_printify_templates(
			$id,
			array(),
			array(
				'files' => array(),
				'sizes' => array(),
			)
		);
	}

	/**
	 * What the administrator sees of the last ZIP: the files that matched no
	 * model; null when no ZIP was read.
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @return list<string>|null
	 */
	public static function unmatched( ?array $provider ): ?array {
		$misses = is_array( $provider['printify_template_misses'] ?? null ) ? $provider['printify_template_misses'] : array();

		if ( array() === ( $misses['files'] ?? array() ) && array() === ( $misses['sizes'] ?? array() ) ) {
			return null;
		}

		return array_values( array_filter( is_array( $misses['files'] ?? null ) ? $misses['files'] : array(), 'is_string' ) );
	}

	/**
	 * A name as it is compared: lower case, "+" as "plus", without "Galaxy",
	 * "Apple" and "with screen protector", only letters and digits.
	 *
	 * @param string $name A size or a file's name.
	 */
	public static function key( string $name ): string {
		$name  = str_replace( '+', ' plus ', strtolower( $name ) );
		$name  = (string) preg_replace( '/\bwith screen protector\b/', ' ', $name );
		$words = array_diff( explode( ' ', trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $name ) ) ), array( '', 'galaxy', 'apple' ) );

		return implode( ' ', $words );
	}

	/**
	 * The files' names as they are compared: without the first words that
	 * every name shares and no size starts with (e.g. "ToughCases" or
	 * "Tough Cases").
	 *
	 * @phpstan-param list<string> $names
	 * @phpstan-param list<string> $sizes
	 *
	 * @param string[] $names The files' names without folder and extension.
	 * @param string[] $sizes The sizes.
	 * @return array<string, string> Key by name.
	 */
	public static function file_keys( array $names, array $sizes ): array {
		$keys   = array();
		$words  = array();
		$starts = array();

		foreach ( $names as $name ) {
			$keys[ $name ]  = self::key( $name );
			$words[ $name ] = explode( ' ', $keys[ $name ] );
		}

		foreach ( $sizes as $size ) {
			$starts[ explode( ' ', self::key( $size ) )[0] ] = true;
		}

		// The leading words every name shares, up to one a size starts with; a word of each name stays.
		$first  = array() === $words ? array() : reset( $words );
		$common = 0;
		$most   = count( $names ) > 1 ? min( array_map( 'count', $words ) ) - 1 : 0;

		while ( $common < $most && ! isset( $starts[ $first[ $common ] ] ) && array( $first[ $common ] ) === array_unique( array_column( $words, $common ) ) ) {
			++$common;
		}

		if ( $common > 0 ) {
			foreach ( $words as $name => $list ) {
				$keys[ $name ] = implode( ' ', array_slice( $list, $common ) );
			}
		}

		return $keys;
	}

	/**
	 * Which sizes each file belongs to: the same name and one of the size's
	 * print areas at Printify of exactly the file's pixels.
	 *
	 * @param array<string, array{0: int, 1: int}> $files  Pixels by file name.
	 * @param array<string, list<string>>          $places Each size's print areas as "width×height".
	 * @return array{sizes: array<string, string>, files: list<string>} The file of each size, and the files of no size.
	 */
	public static function match( array $files, array $places ): array {
		$sizes  = array_map( 'strval', array_keys( $places ) );
		$keys   = self::file_keys( array_map( 'strval', array_keys( $files ) ), $sizes );
		$found  = array();
		$missed = array();

		foreach ( $files as $name => $pixels ) {
			$name  = (string) $name;
			$taken = false;

			foreach ( $sizes as $size ) {
				if ( '' !== $keys[ $name ] && self::key( $size ) === $keys[ $name ] && in_array( $pixels[0] . '×' . $pixels[1], $places[ $size ], true ) ) {
					$found[ $size ] = $name;
					$taken          = true;
				}
			}

			if ( ! $taken ) {
				$missed[] = $name;
			}
		}

		return array(
			'sizes' => $found,
			'files' => $missed,
		);
	}

	/**
	 * Reads a ZIP of templates into the base product's shapes: a model with
	 * a manual or approved shape keeps it.
	 *
	 * @param BaseProduct $base Base product.
	 * @param string      $path The ZIP.
	 * @return int The shapes stored.
	 * @throws DesignerException When the ZIP holds nothing to read (also PrintifyException when Printify refuses or fails, DatabaseException when it cannot be stored).
	 */
	private function read( BaseProduct $base, string $path ): int {
		if ( ! class_exists( ZipArchive::class ) || ! function_exists( 'imagecreatefromstring' ) ) {
			throw new DesignerException( DesignerException::TEMPLATES_UNREADABLE );
		}

		// About a third of a second per file: a ZIP of 51 phones takes longer than PHP's usual 30 seconds.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Tracing many templates in one request.
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
			throw new DesignerException( DesignerException::TEMPLATES_UNREADABLE );
		}

		try {
			$files = self::pngs( $zip );
			$match = self::match(
				array_map( static fn( array $file ): array => array( $file[1], $file[2] ), $files ),
				$this->places( $base )
			);

			if ( array() === $match['sizes'] ) {
				throw new DesignerException( DesignerException::TEMPLATES_UNMATCHED );
			}

			$traced = $this->traced( $zip, $files, array_values( array_unique( $match['sizes'] ) ) );
		} finally {
			$zip->close();
		}

		$shapes = array();

		foreach ( $match['sizes'] as $size => $name ) {
			if ( isset( $traced[ $name ] ) ) {
				$shapes[ $size ] = $traced[ $name ];
			}
		}

		// The pictures phase 83 kept go; what did not match is listed.
		$this->service->set_printify_templates(
			(int) $base->id,
			array(),
			array(
				'files' => array_slice( $match['files'], 0, self::MAX_FILES ),
				'sizes' => array_values( array_diff( $base->sizes, array_keys( $shapes ) ) ),
			)
		);

		return $this->service->store_model_shapes( (int) $base->id, $shapes, false );
	}

	/**
	 * The ZIP's PNG files that are not too large: index and pixels by name
	 * (without folder and extension).
	 *
	 * @param ZipArchive $zip The ZIP.
	 * @return array<string, array{0: int, 1: int, 2: int}> Index, width and height by name.
	 * @throws DesignerException When it holds too many files.
	 */
	private static function pngs( ZipArchive $zip ): array {
		$files = array();

		$entries = (int) $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP's own property.

		if ( $entries > self::MAX_FILES * 3 ) {
			throw new DesignerException( DesignerException::TEMPLATES_UNREADABLE );
		}

		for ( $index = 0; $index < $entries; $index++ ) {
			if ( count( $files ) >= self::MAX_FILES ) {
				break;
			}

			$stat = $zip->statIndex( $index );
			$name = is_array( $stat ) ? (string) $stat['name'] : '';
			$file = basename( $name );

			// The Mac's copies of the files' details and the legend are no templates.
			if ( str_contains( $name, '__MACOSX' ) || str_starts_with( $file, '.' ) || 1 !== preg_match( '/^(.{1,120})\.png$/i', $file, $match ) || str_starts_with( self::key( $match[1] ), 'template info' ) ) {
				continue;
			}

			if ( ! is_array( $stat ) || (int) $stat['size'] <= 0 || (int) $stat['size'] > DesignerFiles::MAX_BYTES ) {
				continue;
			}

			$bytes = $zip->getFromIndex( $index );
			$size  = false === $bytes ? false : getimagesizefromstring( $bytes );

			if ( false !== $size && IMAGETYPE_PNG === $size[2] && $size[0] > 0 && $size[1] > 0 && max( $size[0], $size[1] ) <= self::MAX_SIDE ) {
				$files[ $match[1] ] = array( $index, (int) $size[0], (int) $size[1] );
			}
		}

		return $files;
	}

	/**
	 * Each size's print areas at Printify as "width×height" (a catalog GET).
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, list<string>>
	 * @throws DesignerException When it is no Printify base product (also PrintifyException when Printify refuses or fails).
	 */
	private function places( BaseProduct $base ): array {
		$provider = $this->bases->provider( (int) $base->id );

		if ( null === $provider || 1 !== preg_match( '/^(\d{1,9})-(\d{1,9})$/', $provider['ref'], $ref ) ) {
			throw new DesignerException( DesignerException::BASE_UNKNOWN );
		}

		$sizes  = PrintifyModels::variant_sizes( $provider['variants'] );
		$places = array_fill_keys( $base->sizes, array() );

		foreach ( $this->api()->variants( (int) $ref[1], (int) $ref[2] ) as $row ) {
			$size = is_array( $row ) ? ( $sizes[ (string) ( $row['id'] ?? '' ) ] ?? null ) : null;

			if ( null === $size || ! isset( $places[ $size ] ) ) {
				continue;
			}

			foreach ( is_array( $row['placeholders'] ?? null ) ? $row['placeholders'] : array() as $place ) {
				if ( is_array( $place ) && is_numeric( $place['width'] ?? null ) && is_numeric( $place['height'] ?? null ) ) {
					$places[ $size ][] = (int) $place['width'] . '×' . (int) $place['height'];
				}
			}

			$places[ $size ] = array_values( array_unique( $places[ $size ] ) );
		}

		return $places;
	}

	/**
	 * The shapes of the files that belong to a size, by file name; a file
	 * whose shape cannot be traced is left out.
	 *
	 * @phpstan-param list<string> $names
	 *
	 * @param ZipArchive                                   $zip   The ZIP.
	 * @param array<string, array{0: int, 1: int, 2: int}> $files Index, width and height by name.
	 * @param string[]                                     $names The files to trace.
	 * @return array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}>
	 */
	private function traced( ZipArchive $zip, array $files, array $names ): array {
		$traced = array();

		foreach ( $names as $name ) {
			$bytes = $zip->getFromIndex( $files[ $name ][0] );
			$image = false === $bytes ? false : @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A downloaded image; failure is checked.
			$shape = false === $image ? null : ShapeTracer::trace( ShapeTracer::template_mask( $image ) );

			if ( null !== $shape ) {
				$traced[ $name ] = array(
					'outline'  => $shape['outline'],
					'holes'    => $shape['holes'],
					'safe'     => ModelShapes::SAFE_MM,
					'source'   => ModelShapes::TEMPLATE,
					'approved' => false,
					'at'       => time(),
				);
			}
		}

		return $traced;
	}

	/**
	 * A Printify base product.
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When it is unknown or no Printify base product.
	 */
	private function printify_base( int $id ): BaseProduct {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base || null === $provider || PrintifyCatalog::SOURCE !== $provider['source'] ) {
			throw new DesignerException( DesignerException::BASE_UNKNOWN );
		}

		return $base;
	}

	/**
	 * Printify.
	 *
	 * @throws PrintifyException When it is not set up.
	 */
	private function api(): PrintifyApi {
		if ( null === $this->api || ! $this->api->available() ) {
			throw new PrintifyException( PrintifyException::NOT_CONFIGURED );
		}

		return $this->api;
	}
}
