<?php
/**
 * The creators' product wishes.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Wishes;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes `merchboard_product_wishes` (phase 75, ADR-135). The rules
 * are ProductWishes'.
 */
class ProductWishRepository {

	private const COLUMNS = 'id, creator_id, product_type, description, link, image, image_mime, status, note, group_id, base_id, created_at, done_at';

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database object.
	 */
	public function __construct( private wpdb $wpdb ) {
	}

	/**
	 * Stores a new wish.
	 *
	 * @param array{creator_id: int, product_type: string, description: string, link: string|null, image: string|null, image_mime: string|null, status: string, created_at: string} $row The wish.
	 * @return int Its id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function insert( array $row ): int {
		$stored = $this->wpdb->insert( $this->table(), $row, array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table.

		if ( 1 !== $stored || $this->wpdb->insert_id < 1 ) {
			throw new DatabaseException( 'Could not store the product wish.' );
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * One wish.
	 *
	 * @param int $id Id.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function find( int $id ): ?ProductWish {
		$wpdb = $this->wpdb;

		return $this->wishes( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE id = %d', $this->table(), $id ) )[0] ?? null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant columns.
	}

	/**
	 * A creator's own wishes, newest first.
	 *
	 * @param int $creator_id Creator.
	 * @param int $limit      At most this many (1–100).
	 * @return list<ProductWish>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function for_creator( int $creator_id, int $limit = 50 ): array {
		$wpdb = $this->wpdb;

		return $this->wishes( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE creator_id = %d ORDER BY created_at DESC, id DESC LIMIT %d', $this->table(), $creator_id, max( 1, min( 100, $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant columns.
	}

	/**
	 * Every wish with one of the statuses, oldest first.
	 *
	 * @phpstan-param list<string> $statuses
	 *
	 * @param string[] $statuses Statuses.
	 * @param int      $limit    At most this many (1–500).
	 * @param bool     $newest   Newest first instead.
	 * @param bool     $heads    Only wishes that are not in another's group.
	 * @return list<ProductWish>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function with_status( array $statuses, int $limit = 500, bool $newest = false, bool $heads = false ): array {
		if ( array() === $statuses ) {
			return array();
		}

		$wpdb  = $this->wpdb;
		$marks = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$order = $newest ? 'DESC' : 'ASC';
		$only  = $heads ? ' AND group_id IS NULL' : '';

		return $this->wishes( $wpdb->prepare( 'SELECT ' . self::COLUMNS . " FROM %i WHERE status IN ( {$marks} ){$only} ORDER BY created_at {$order}, id {$order} LIMIT %d", $this->table(), ...array_merge( $statuses, array( max( 1, min( 500, $limit ) ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Constant columns; $marks holds one %s per status, $order is ASC or DESC, $only a constant condition.
	}

	/**
	 * A wish and the wishes that are the same as it.
	 *
	 * @param int $primary The wish its group is named by.
	 * @return list<ProductWish>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function group( int $primary ): array {
		$wpdb = $this->wpdb;

		return $this->wishes( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE id = %d OR group_id = %d ORDER BY created_at ASC, id ASC', $this->table(), $primary, $primary ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant columns.
	}

	/**
	 * The wishes of a status linked to a blank product.
	 *
	 * @param int    $base_id Base product.
	 * @param string $status  Status.
	 * @return list<ProductWish>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function for_base( int $base_id, string $status ): array {
		$wpdb = $this->wpdb;

		return $this->wishes( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE base_id = %d AND status = %s ORDER BY id ASC', $this->table(), $base_id, $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant columns.
	}

	/**
	 * How many wishes a creator sent since a time.
	 *
	 * @param int    $creator_id Creator.
	 * @param string $since      UTC `Y-m-d H:i:s`.
	 * @throws DatabaseException When they cannot be counted.
	 */
	public function count_since( int $creator_id, string $since ): int {
		$wpdb  = $this->wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE creator_id = %d AND created_at >= %s', $this->table(), $creator_id, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, current state.

		if ( ! is_numeric( $count ) ) {
			throw new DatabaseException( 'Could not count the product wishes.' );
		}

		return (int) $count;
	}

	/**
	 * How many wishes wait for an answer.
	 *
	 * @throws DatabaseException When they cannot be counted.
	 */
	public function new_count(): int {
		$wpdb  = $this->wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $this->table(), ProductWishes::NEW ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, current state.

		if ( ! is_numeric( $count ) ) {
			throw new DatabaseException( 'Could not count the product wishes.' );
		}

		return (int) $count;
	}

	/**
	 * Changes some fields of wishes.
	 *
	 * @phpstan-param list<int> $ids
	 * @phpstan-param array<string, string|int|null> $fields
	 *
	 * @param int[]                          $ids    Wishes.
	 * @param array<string, string|int|null> $fields Column => value (status, note, group_id, base_id, decided_at, decided_by, done_at).
	 * @throws DatabaseException When they cannot be stored.
	 */
	public function update( array $ids, array $fields ): void {
		foreach ( $ids as $id ) {
			$updated = $this->wpdb->update( $this->table(), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.

			if ( false === $updated ) {
				throw new DatabaseException( 'Could not store the product wish.' );
			}
		}
	}

	/**
	 * Takes the wishes that are the same as a wish out of its group.
	 *
	 * @param int $primary The wish.
	 * @throws DatabaseException When they cannot be stored.
	 */
	public function ungroup_members( int $primary ): void {
		$wpdb    = $this->wpdb;
		$sql     = $wpdb->prepare( 'UPDATE %i SET group_id = NULL WHERE group_id = %d', $this->table(), $primary );
		$updated = is_string( $sql ) ? $wpdb->query( $sql ) : false; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the plugin's own table.

		if ( false === $updated ) {
			throw new DatabaseException( 'Could not store the product wishes.' );
		}
	}

	/**
	 * Moves the wishes that are the same as a wish to another group.
	 *
	 * @param int $from The old group's wish.
	 * @param int $to   The new group's wish.
	 * @throws DatabaseException When they cannot be stored.
	 */
	public function regroup( int $from, int $to ): void {
		$wpdb    = $this->wpdb;
		$sql     = $wpdb->prepare( 'UPDATE %i SET group_id = %d WHERE group_id = %d', $this->table(), $to, $from );
		$updated = is_string( $sql ) ? $wpdb->query( $sql ) : false; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the plugin's own table.

		if ( false === $updated ) {
			throw new DatabaseException( 'Could not store the product wishes.' );
		}
	}

	/**
	 * Rows as wishes.
	 *
	 * @param string|null $sql Prepared query.
	 * @return list<ProductWish>
	 * @throws DatabaseException When they cannot be read.
	 */
	private function wishes( ?string $sql ): array {
		$wpdb = $this->wpdb;
		$rows = null === $sql ? null : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared by the caller; the plugin's own table, current state.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the product wishes.' );
		}

		$wishes = array();

		foreach ( $rows as $row ) {
			$wishes[] = new ProductWish(
				(int) $row['id'],
				(int) $row['creator_id'],
				(string) $row['product_type'],
				(string) $row['description'],
				self::nullable( $row['link'] ),
				self::nullable( $row['image'] ),
				self::nullable( $row['image_mime'] ),
				(string) $row['status'],
				self::nullable( $row['note'] ),
				null === $row['group_id'] ? null : (int) $row['group_id'],
				null === $row['base_id'] ? null : (int) $row['base_id'],
				(string) $row['created_at'],
				self::nullable( $row['done_at'] )
			);
		}

		return $wishes;
	}

	/**
	 * A nullable text column.
	 *
	 * @param mixed $value Value.
	 */
	private static function nullable( mixed $value ): ?string {
		return null === $value ? null : (string) $value;
	}

	/**
	 * The table's name.
	 */
	private function table(): string {
		return Tables::name( $this->wpdb, Tables::PRODUCT_WISHES );
	}
}
