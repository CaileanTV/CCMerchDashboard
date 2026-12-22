<?php
/**
 * Migration 65: a third choice on base products (phase 81).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Core\Database\Migrations;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Migration;
use MerchBoard\Core\Database\Tables;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-143: `merchboard_designer_bases.extra_choice` holds a base product's
 * third choice as JSON (BaseExtra::to_array()), NULL for none; existing
 * base products have none. `merchboard_designer_versions.extras` holds the
 * values a creator ticked as a JSON list, NULL for all of them (every
 * existing design).
 *
 * Idempotent: a column is added only when missing.
 */
final class AddDesignerBaseExtra implements Migration {

	/**
	 * Applies the migration.
	 *
	 * @param wpdb $wpdb WordPress database object.
	 * @throws DatabaseException When a column is missing afterwards.
	 */
	public function up( wpdb $wpdb ): void {
		foreach ( array(
			array( Tables::name( $wpdb, Tables::DESIGNER_BASES ), 'extra_choice', 'longtext NULL' ),
			array( Tables::name( $wpdb, Tables::DESIGNER_VERSIONS ), 'extras', 'text NULL' ),
		) as [ $table, $column, $definition ] ) {
			if ( ! self::has_column( $wpdb, $table, $column ) ) {
				$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Constant table, column and definition; versioned migration.
			}

			if ( ! self::has_column( $wpdb, $table, $column ) ) {
				throw new DatabaseException( 'Could not add the extra choice of base products.' );
			}
		}
	}

	/**
	 * Whether a table has a column.
	 *
	 * @param wpdb   $wpdb   WordPress database object.
	 * @param string $table  Full table name.
	 * @param string $column Column.
	 */
	private static function has_column( wpdb $wpdb, string $table, string $column ): bool {
		return $column === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) );
	}
}
