<?php
/**
 * Schema version 63: the creators' wishes for new blank products.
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
 * Creates `{prefix}merchboard_product_wishes` with dbDelta() (phase 75,
 * ADR-135; idempotent).
 */
final class CreateProductWishesTable implements Migration {

	/**
	 * Applies the migration.
	 *
	 * The name is built without Tables::name(), which refuses a table that is
	 * not in Tables::all(): the migration must be able to run before that list
	 * names the table.
	 *
	 * @param wpdb $wpdb WordPress database object.
	 * @throws DatabaseException When the table does not exist afterwards.
	 */
	public function up( wpdb $wpdb ): void {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table = $wpdb->prefix . Tables::PRODUCT_WISHES;

		dbDelta( self::schema( $table, $wpdb->get_charset_collate() ) );

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		if ( $found !== $table ) {
			throw new DatabaseException( 'Could not create the product wishes table.' );
		}
	}

	/**
	 * The table in dbDelta() format. `image` is a private designer file
	 * (DesignerFiles) with its `image_mime`; `note` is the administrator's
	 * answer to the creator; `group_id` points at the wish a wish is the same
	 * as (+1); `base_id` is the blank product it is made as. Times are UTC.
	 * No foreign keys (ADR-019/020).
	 *
	 * @param string $table           Full table name.
	 * @param string $charset_collate `$wpdb->get_charset_collate()`.
	 */
	public static function schema( string $table, string $charset_collate ): string {
		return "CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
creator_id bigint(20) unsigned NOT NULL,
product_type varchar(100) NOT NULL,
description text NOT NULL,
link varchar(500) DEFAULT NULL,
image varchar(191) DEFAULT NULL,
image_mime varchar(32) DEFAULT NULL,
status varchar(16) NOT NULL,
note varchar(1000) DEFAULT NULL,
group_id bigint(20) unsigned DEFAULT NULL,
base_id bigint(20) unsigned DEFAULT NULL,
created_at datetime NOT NULL,
decided_at datetime DEFAULT NULL,
decided_by bigint(20) unsigned DEFAULT NULL,
done_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
KEY creator_created (creator_id,created_at),
KEY status_created (status,created_at),
KEY group_id (group_id),
KEY base_status (base_id,status)
) {$charset_collate};";
	}
}
