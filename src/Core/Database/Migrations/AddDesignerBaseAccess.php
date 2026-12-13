<?php
/**
 * Migration 64: which creators may start designs on a base product (phase 80).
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
 * `merchboard_designer_bases.creator_access` (`all`, `none` or `chosen`;
 * `all`, as every existing base product is open to every creator) and
 * `{prefix}merchboard_designer_base_creators`, the creators a `chosen` base
 * product is open to (phase 80, ADR-142, the owner's wish 2026-12-13).
 *
 * Idempotent: the column is added only when missing; the table with dbDelta().
 * The table's name is built without Tables::name(), which refuses a table
 * that is not in Tables::all() yet.
 */
final class AddDesignerBaseAccess implements Migration {

	/**
	 * Applies the migration.
	 *
	 * @param wpdb $wpdb WordPress database object.
	 * @throws DatabaseException When the column or the table is missing afterwards.
	 */
	public function up( wpdb $wpdb ): void {
		$bases = Tables::name( $wpdb, Tables::DESIGNER_BASES );

		if ( ! self::has_column( $wpdb, $bases ) ) {
			$wpdb->query( "ALTER TABLE `{$bases}` ADD COLUMN `creator_access` varchar(10) NOT NULL DEFAULT 'all'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Constant table and definition; versioned migration.
		}

		if ( ! self::has_column( $wpdb, $bases ) ) {
			throw new DatabaseException( 'Could not add the creator access of base products.' );
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table = $wpdb->prefix . Tables::DESIGNER_BASE_CREATORS;

		dbDelta( self::schema( $table, $wpdb->get_charset_collate() ) );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			throw new DatabaseException( 'Could not create the table of base products\' creators.' );
		}
	}

	/**
	 * The table in dbDelta() format: one row per base product and creator.
	 * No foreign keys (ADR-019/020).
	 *
	 * @param string $table           Full table name.
	 * @param string $charset_collate `$wpdb->get_charset_collate()`.
	 */
	public static function schema( string $table, string $charset_collate ): string {
		return "CREATE TABLE {$table} (
base_id bigint(20) unsigned NOT NULL,
creator_id bigint(20) unsigned NOT NULL,
PRIMARY KEY  (base_id,creator_id),
KEY creator_id (creator_id)
) {$charset_collate};";
	}

	/**
	 * Whether the base products have the column.
	 *
	 * @param wpdb   $wpdb  WordPress database object.
	 * @param string $table Full table name.
	 */
	private static function has_column( wpdb $wpdb, string $table ): bool {
		return 'creator_access' === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'creator_access' ) );
	}
}
