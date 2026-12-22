<?php
/**
 * The print sizes of Podbase's variants.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Modules\ProductDesigner\DesignerException;

defined( 'ABSPATH' ) || exit;

/**
 * Step 85.2 (ADR-148): Podbase's API has no print areas; they are in a
 * public spreadsheet, which the plugin never fetches (ADR-016). The rows come
 * with the plugin (`podbase-specs.json`, made by `bin/podbase-specs.mjs`), or
 * from a newer CSV export the administrator uploads (an option without
 * autoload, used instead).
 *
 * A row is product, model, variant id, SKU, design file type and print file
 * dimensions. A variant is used only with an id (`PBV-…`), a type ("Full
 * file area" → `full`, "Cut-out" → `cutout`) and a size in px; the rest are
 * listed for the administrator with the reason. Millimetres: "Cut-out" files
 * are 300 dpi, "Full file area" files the setting's dpi (not confirmed by
 * Podbase).
 */
final class PodbaseSpecs {

	public const FILE = __DIR__ . '/podbase-specs.json';

	/**
	 * The rows of an uploaded CSV (`format`, `date`, `rows`).
	 */
	public const OPTION = 'merchboard_designer_podbase_specs';

	public const FORMAT = 1;

	public const FULL = 'full';

	public const CUTOUT = 'cutout';

	/**
	 * The dpi of a "Cut-out" file (P0: Clear cases).
	 */
	public const CUTOUT_DPI = 300;

	/**
	 * The largest CSV accepted, and the most rows read.
	 */
	public const MAX_CSV_BYTES = 1048576;

	public const MAX_ROWS = 5000;

	/**
	 * Why a row is not used: no variant id, no print file (e.g. a screen
	 * protector), or a size that cannot be read.
	 */
	public const NO_ID = 'no_id';

	public const NO_PRINT = 'no_print';

	public const NO_SIZE = 'no_size';

	/**
	 * The columns kept, by the start of their heading (as the script).
	 */
	private const COLUMNS = array( 'product', 'model', 'variant id', 'sku', 'design file type', 'print file dimensions' );

	/**
	 * The phone cases of 2.21.0 (ADR-147 point 7), by the sheet's product
	 * names. The rest is "Coming later".
	 */
	public const PHONE_CASES = array( 'Tough Phone Case', 'MagSafe Tough Phone Case', 'Magnetic Tough Phone Case', 'Snap Phone Case', 'Clear Phone Case', 'MagSafe Clear Phone Case' );

	/**
	 * The largest side of a print file in px.
	 */
	private const MAX_PX = 30000;

	/**
	 * The read rows (per request).
	 *
	 * @var array{date: string, uploaded: bool, variants: array<string, array{product: string, model: string, sku: string, type: string, width: int, height: int}>, unused: list<array{product: string, model: string, sku: string, reason: string}>}|null
	 */
	private static ?array $data = null;

	/**
	 * Every usable variant: id => product, model, SKU, type and px.
	 *
	 * @return array<string, array{product: string, model: string, sku: string, type: string, width: int, height: int}>
	 */
	public static function variants(): array {
		return self::data()['variants'];
	}

	/**
	 * A variant's print size, or null.
	 *
	 * @param string $id Variant id.
	 * @return array{product: string, model: string, sku: string, type: string, width: int, height: int}|null
	 */
	public static function spec( string $id ): ?array {
		return self::data()['variants'][ $id ] ?? null;
	}

	/**
	 * The rows that are not used, with the reason.
	 *
	 * @return list<array{product: string, model: string, sku: string, reason: string}>
	 */
	public static function unused(): array {
		return self::data()['unused'];
	}

	/**
	 * The export's date, and whether it was uploaded (not the plugin's own).
	 *
	 * @return array{0: string, 1: bool}
	 */
	public static function source(): array {
		return array( self::data()['date'], self::data()['uploaded'] );
	}

	/**
	 * Whether a product of the sheet is one of the phone cases of 2.21.0.
	 *
	 * @param string $product The sheet's product name.
	 */
	public static function phone_case( string $product ): bool {
		return in_array( $product, self::PHONE_CASES, true );
	}

	/**
	 * A variant's print size in mm (one decimal): "Cut-out" at 300 dpi,
	 * "Full file area" at the given dpi.
	 *
	 * @param array{type: string, width: int, height: int} $spec     The variant's spec.
	 * @param int                                          $full_dpi The dpi of "Full file area" files.
	 * @return array{0: float, 1: float}
	 */
	public static function mm( array $spec, int $full_dpi ): array {
		$dpi = self::CUTOUT === $spec['type'] ? self::CUTOUT_DPI : max( 1, $full_dpi );

		return array( round( $spec['width'] / $dpi * 25.4, 1 ), round( $spec['height'] / $dpi * 25.4, 1 ) );
	}

	/**
	 * The variants and the unused rows of a list of rows.
	 *
	 * @param array<mixed> $rows Rows of six fields (as COLUMNS).
	 * @return array{variants: array<string, array{product: string, model: string, sku: string, type: string, width: int, height: int}>, unused: list<array{product: string, model: string, sku: string, reason: string}>}
	 */
	public static function from_rows( array $rows ): array {
		$variants = array();
		$unused   = array();

		foreach ( array_slice( $rows, 0, self::MAX_ROWS ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$field   = static fn( int $at ): string => is_string( $row[ $at ] ?? null ) ? mb_substr( trim( wp_strip_all_tags( $row[ $at ] ) ), 0, 120 ) : '';
			$product = $field( 0 );
			$model   = $field( 1 );
			$id      = strtoupper( $field( 2 ) );
			$sku     = $field( 3 );
			$type    = match ( strtolower( $field( 4 ) ) ) {
				'full file area' => self::FULL,
				'cut-out', 'cutout' => self::CUTOUT,
				default          => '',
			};
			$size = 1 === preg_match( '/^(\d{1,5})\s*[x×]\s*(\d{1,5})$/iuD', $field( 5 ), $match ) ? array( (int) $match[1], (int) $match[2] ) : null;

			if ( '' === $product && '' === $model ) {
				continue;
			}

			$reason = match ( true ) {
				1 !== preg_match( PodbaseApi::VARIANT, $id ) => self::NO_ID,
				'' === $type => self::NO_PRINT,
				null === $size || $size[0] < 1 || $size[1] < 1 || max( $size ) > self::MAX_PX => self::NO_SIZE,
				default => '',
			};

			if ( '' !== $reason ) {
				$unused[] = array(
					'product' => $product,
					'model'   => $model,
					'sku'     => $sku,
					'reason'  => $reason,
				);
				continue;
			}

			$variants[ $id ] = array(
				'product' => $product,
				'model'   => $model,
				'sku'     => $sku,
				'type'    => $type,
				'width'   => $size[0],
				'height'  => $size[1],
			);
		}

		return array(
			'variants' => $variants,
			'unused'   => $unused,
		);
	}

	/**
	 * The kept columns of a CSV export, as the script keeps them.
	 *
	 * @param string $csv CSV text.
	 * @return list<list<string>> Rows of six fields.
	 * @throws DesignerException When it is too large or a column is missing.
	 */
	public static function csv_rows( string $csv ): array {
		if ( '' === trim( $csv ) || strlen( $csv ) > self::MAX_CSV_BYTES ) {
			throw new DesignerException( DesignerException::PODBASE_SPECS );
		}

		$csv    = str_starts_with( $csv, "\xEF\xBB\xBF" ) ? substr( $csv, 3 ) : $csv;
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A memory stream, so fgetcsv() reads quoted line breaks.

		if ( false === $handle ) {
			throw new DesignerException( DesignerException::PODBASE_SPECS );
		}

		fwrite( $handle, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The memory stream above.
		rewind( $handle );
		$headings = fgetcsv( $handle, null, ',', '"', '' );
		$at       = array();

		foreach ( self::COLUMNS as $column ) {
			$found = false;

			foreach ( is_array( $headings ) ? $headings : array() as $index => $heading ) {
				if ( is_string( $heading ) && str_starts_with( strtolower( trim( $heading ) ), $column ) ) {
					$found = $index;
					break;
				}
			}

			if ( false === $found ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- The memory stream above.
				throw new DesignerException( DesignerException::PODBASE_SPECS );
			}

			$at[] = $found;
		}

		$rows = array();
		$read = 0;

		while ( $read < self::MAX_ROWS ) {
			$row = fgetcsv( $handle, null, ',', '"', '' );

			if ( false === $row ) {
				break;
			}

			$kept = array_map( static fn( int $index ): string => trim( (string) ( $row[ $index ] ?? '' ) ), $at );

			if ( '' !== implode( '', $kept ) ) {
				$rows[] = $kept;
				++$read;
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- The memory stream above.

		if ( array() === self::from_rows( $rows )['variants'] ) {
			throw new DesignerException( DesignerException::PODBASE_SPECS );
		}

		return $rows;
	}

	/**
	 * Forgets what was read (after an upload, and in tests).
	 */
	public static function reset(): void {
		self::$data = null;
	}

	/**
	 * The uploaded rows, or the plugin's own.
	 *
	 * @return array{date: string, uploaded: bool, variants: array<string, array{product: string, model: string, sku: string, type: string, width: int, height: int}>, unused: list<array{product: string, model: string, sku: string, reason: string}>}
	 */
	private static function data(): array {
		if ( null !== self::$data ) {
			return self::$data;
		}

		$uploaded = get_option( self::OPTION, null );
		$own      = ! self::valid( $uploaded );

		if ( $own ) {
			$json     = is_readable( self::FILE ) ? file_get_contents( self::FILE ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
			$uploaded = false === $json ? null : json_decode( $json, true );
		}

		$valid      = self::valid( $uploaded ) && is_array( $uploaded );
		$read       = self::from_rows( $valid && is_array( $uploaded['rows'] ) ? $uploaded['rows'] : array() );
		self::$data = array(
			'date'     => $valid && is_string( $uploaded['date'] ?? null ) ? $uploaded['date'] : '',
			'uploaded' => ! $own,
			'variants' => $read['variants'],
			'unused'   => $read['unused'],
		);

		return self::$data;
	}

	/**
	 * Whether stored rows have the expected form.
	 *
	 * @param mixed $value Value.
	 */
	private static function valid( mixed $value ): bool {
		return is_array( $value ) && self::FORMAT === ( $value['format'] ?? null ) && is_array( $value['rows'] ?? null ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/D', is_string( $value['date'] ?? null ) ? $value['date'] : '' );
	}
}
