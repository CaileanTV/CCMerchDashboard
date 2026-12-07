<?php
/**
 * The digitization fees of embroidery files.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Fees;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * `merchboard_designer_fees` and `merchboard_designer_fee_versions` (ADR-086).
 * A fee is `waiting` until the first sale of a version that uses its file, and
 * `charged` after. A cancelled fee waits again. Changes of status run on the
 * connection that holds the creator's payout lock.
 */
class DesignerFeeRepository {

	public const WAITING = 'waiting';

	public const CHARGED = 'charged';

	/**
	 * Paid by the creator on an order with their own code (phase 66): never
	 * charged from the balance. A cancelled or refunded order makes it wait again.
	 */
	public const PAID = 'paid';

	/**
	 * On an order with the creator's own code that does not count yet (phase
	 * 66): no other cart gets the fee line, and no sale charges it. A
	 * cancelled, failed or refunded order makes it wait again.
	 */
	public const RESERVED = 'reserved';

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb Database.
	 */
	public function __construct( private wpdb $wpdb ) {
	}

	/**
	 * Ties an approved version to its file's fee. A creator's file has one
	 * fee, whichever product it is on: a known file keeps its fee and amount.
	 *
	 * @param int               $creator_id Creator.
	 * @param string            $hash       SHA-256 of the file.
	 * @param string            $amount     The fee (decimal).
	 * @param string            $currency   Currency.
	 * @param string            $side       Side.
	 * @param string            $title      Product title.
	 * @param int               $version_id Version.
	 * @param array<mixed>|null $content The shape of the embroidery (EmbroiderySignature, ADR-133): a fee with the same shape is the same embroidery.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function register( int $creator_id, string $hash, string $amount, string $currency, string $side, string $title, int $version_id, ?array $content = null ): void {
		$wpdb = $this->wpdb;
		// ADR-133: the same embroidery on another product (another print file), also a little larger or smaller, keeps its one fee.
		$fee = null === $content ? 0 : $this->same_content( $creator_id, $content );

		if ( $fee < 1 ) {
			$this->write( $wpdb->prepare( 'INSERT IGNORE INTO %i (creator_id, file_hash, amount, currency, side, title, status, created_at) VALUES (%d, %s, %s, %s, %s, %s, %s, %s)', $this->table( Tables::DESIGNER_FEES ), $creator_id, $hash, $amount, $currency, $side, mb_substr( $title, 0, 191 ), self::WAITING, gmdate( 'Y-m-d H:i:s' ) ) );

			$fee = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE creator_id = %d AND file_hash = %s', $this->table( Tables::DESIGNER_FEES ), $creator_id, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; never cached.

			if ( null !== $content && $fee > 0 ) {
				$this->set_content( $fee, $content );
			}
		}

		if ( $fee < 1 ) {
			throw new DatabaseException( 'Could not store the digitization fee.' );
		}

		$this->write( $wpdb->prepare( 'INSERT IGNORE INTO %i (fee_id, version_id) VALUES (%d, %d)', $this->table( Tables::DESIGNER_FEE_VERSIONS ), $fee, $version_id ) );
	}

	/**
	 * Gives a fee the shape of its embroidery, unless it has one.
	 *
	 * @param int          $fee_id  Fee.
	 * @param array<mixed> $content The shape (EmbroiderySignature, ADR-133).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_content( int $fee_id, array $content ): void {
		$wpdb = $this->wpdb;

		$this->write( $wpdb->prepare( 'UPDATE %i SET content_shape = %s WHERE id = %d AND content_shape IS NULL', $this->table( Tables::DESIGNER_FEES ), (string) wp_json_encode( $content ), $fee_id ) );
	}

	/**
	 * The creator's first fee whose embroidery has the same shape, or 0.
	 *
	 * @param int          $creator_id Creator.
	 * @param array<mixed> $content    The shape.
	 * @throws DatabaseException When the read fails.
	 */
	private function same_content( int $creator_id, array $content ): int {
		$wpdb = $this->wpdb;
		// FOR UPDATE on the creator's range of the (creator_id, file_hash) key: a parallel approval of the same embroidery waits and finds this one's fee.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, content_shape FROM %i WHERE creator_id = %d ORDER BY id FOR UPDATE', $this->table( Tables::DESIGNER_FEES ), $creator_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; never cached.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the digitization fees.' );
		}

		foreach ( $rows as $row ) {
			$shape = is_string( $row['content_shape'] ) ? json_decode( $row['content_shape'], true ) : null;

			if ( is_array( $shape ) && EmbroiderySignature::same( $content, $shape ) ) {
				return (int) $row['id'];
			}
		}

		return 0;
	}

	/**
	 * A creator's fees from before ADR-133, without a shape, with the
	 * versions tied to them.
	 *
	 * @param int $creator_id Creator.
	 * @return list<array{id: int, file_hash: string, side: string, versions: list<int>}>
	 * @throws DatabaseException When the read fails.
	 */
	public function without_content( int $creator_id ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT f.id, f.file_hash, f.side, l.version_id FROM %i f LEFT JOIN %i l ON l.fee_id = f.id WHERE f.creator_id = %d AND f.content_shape IS NULL ORDER BY f.id, l.version_id', $this->table( Tables::DESIGNER_FEES ), $this->table( Tables::DESIGNER_FEE_VERSIONS ), $creator_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; never cached.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the digitization fees.' );
		}

		$fees = array();

		foreach ( $rows as $row ) {
			$id          = (int) $row['id'];
			$fees[ $id ] = $fees[ $id ] ?? array(
				'id'        => $id,
				'file_hash' => (string) $row['file_hash'],
				'side'      => (string) $row['side'],
				'versions'  => array(),
			);

			if ( null !== $row['version_id'] ) {
				$fees[ $id ]['versions'][] = (int) $row['version_id'];
			}
		}

		return array_values( $fees );
	}

	/**
	 * The ids of the waiting fees of a version.
	 *
	 * @param int $version_id Version.
	 * @return list<int>
	 * @throws DatabaseException When the read fails.
	 */
	public function waiting_of_version( int $version_id ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT f.id FROM %i f JOIN %i l ON l.fee_id = f.id WHERE l.version_id = %d AND f.status = %s ORDER BY f.id', $this->table( Tables::DESIGNER_FEES ), $this->table( Tables::DESIGNER_FEE_VERSIONS ), $version_id, self::WAITING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; never cached.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the digitization fees.' );
		}

		return array_map( 'intval', $rows );
	}

	/**
	 * The waiting fees of some versions, each once (a file shared by two
	 * versions has one fee), oldest first.
	 *
	 * @param int[] $version_ids Versions.
	 * @return list<array{id: int, creator_id: int, amount: string, currency: string}>
	 * @throws DatabaseException When the read fails.
	 */
	public function waiting_of_versions( array $version_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $version_ids ), static fn( int $id ): bool => $id > 0 ) ) );

		if ( array() === $ids ) {
			return array();
		}

		$wpdb = $this->wpdb;
		$in   = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT f.id, f.creator_id, f.amount, f.currency FROM %i f JOIN %i l ON l.fee_id = f.id WHERE l.version_id IN ({$in}) AND f.status = %s ORDER BY f.id", $this->table( Tables::DESIGNER_FEES ), $this->table( Tables::DESIGNER_FEE_VERSIONS ), ...array_merge( $ids, array( self::WAITING ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders only; the designer's own tables, read at checkout.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the digitization fees.' );
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'         => (int) $row['id'],
				'creator_id' => (int) $row['creator_id'],
				'amount'     => (string) $row['amount'],
				'currency'   => (string) $row['currency'],
			),
			$rows
		);
	}

	/**
	 * The ids of the fees paid on or reserved by an order.
	 *
	 * @param int $order_id Order.
	 * @return list<int>
	 * @throws DatabaseException When the read fails.
	 */
	public function held_by_order( int $order_id ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE order_id = %d AND status IN (%s, %s) ORDER BY id', $this->table( Tables::DESIGNER_FEES ), $order_id, self::PAID, self::RESERVED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; never cached.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the digitization fees.' );
		}

		return array_map( 'intval', $rows );
	}

	/**
	 * A fee, or null.
	 *
	 * @param int $id Fee.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When the read fails.
	 */
	public function find( int $id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_FEES ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; never cached.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the digitization fee.' );
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Moves a waiting fee to charged on the lock's connection.
	 *
	 * @param int    $id         Fee.
	 * @param int    $adjustment The adjustment that charged it.
	 * @param int    $order_id   The order.
	 * @param string $at         Time (UTC).
	 * @param int    $connection The lock's connection.
	 * @return bool False when it was not waiting.
	 * @throws DatabaseException When the write fails.
	 */
	public function mark_charged( int $id, int $adjustment, int $order_id, string $at, int $connection ): bool {
		$wpdb = $this->wpdb;

		return 1 === $this->write( $wpdb->prepare( 'UPDATE %i SET status = %s, adjustment_id = %d, order_id = %d, charged_at = %s WHERE id = %d AND status = %s AND CONNECTION_ID() = %d', $this->table( Tables::DESIGNER_FEES ), self::CHARGED, $adjustment, $order_id, $at, $id, self::WAITING, $connection ) );
	}

	/**
	 * Moves a charged fee back to waiting on the lock's connection. It keeps
	 * the order it was charged on, so only a later order charges it again.
	 *
	 * @param int $id         Fee.
	 * @param int $connection The lock's connection.
	 * @return bool False when it was not charged.
	 * @throws DatabaseException When the write fails.
	 */
	public function mark_waiting( int $id, int $connection ): bool {
		$wpdb = $this->wpdb;

		return 1 === $this->write( $wpdb->prepare( 'UPDATE %i SET status = %s, adjustment_id = NULL, charged_at = NULL WHERE id = %d AND status = %s AND CONNECTION_ID() = %d', $this->table( Tables::DESIGNER_FEES ), self::WAITING, $id, self::CHARGED, $connection ) );
	}

	/**
	 * Reserves a waiting fee for an order that does not count yet, on the
	 * lock's connection.
	 *
	 * @param int $id         Fee.
	 * @param int $order_id   The order with the fee line.
	 * @param int $connection The lock's connection.
	 * @return bool False when it was not waiting.
	 * @throws DatabaseException When the write fails.
	 */
	public function mark_reserved( int $id, int $order_id, int $connection ): bool {
		$wpdb = $this->wpdb;

		return 1 === $this->write( $wpdb->prepare( 'UPDATE %i SET status = %s, order_id = %d WHERE id = %d AND status = %s AND CONNECTION_ID() = %d', $this->table( Tables::DESIGNER_FEES ), self::RESERVED, $order_id, $id, self::WAITING, $connection ) );
	}

	/**
	 * Moves a waiting, reserved or charged fee to paid on an order, on the
	 * lock's connection. A charged one loses its adjustment (the caller pays
	 * it back).
	 *
	 * @param int    $id         Fee.
	 * @param string $from       WAITING, RESERVED or CHARGED.
	 * @param int    $order_id   The order it was paid on.
	 * @param string $at         Time (UTC).
	 * @param int    $connection The lock's connection.
	 * @return bool False when it was not in that status.
	 * @throws DatabaseException When the write fails.
	 */
	public function mark_paid( int $id, string $from, int $order_id, string $at, int $connection ): bool {
		$wpdb = $this->wpdb;

		return 1 === $this->write( $wpdb->prepare( 'UPDATE %i SET status = %s, adjustment_id = NULL, order_id = %d, charged_at = %s WHERE id = %d AND status = %s AND CONNECTION_ID() = %d', $this->table( Tables::DESIGNER_FEES ), self::PAID, $order_id, $at, $id, $from, $connection ) );
	}

	/**
	 * Moves a fee paid on or reserved by an order back to waiting on the
	 * lock's connection (the order was cancelled, failed or refunded). It
	 * keeps the order, so only a later order charges it from the balance.
	 *
	 * @param int $id         Fee.
	 * @param int $order_id   The order.
	 * @param int $connection The lock's connection.
	 * @return bool False when it was not paid on or reserved by that order.
	 * @throws DatabaseException When the write fails.
	 */
	public function reopen( int $id, int $order_id, int $connection ): bool {
		$wpdb = $this->wpdb;

		return 1 === $this->write( $wpdb->prepare( 'UPDATE %i SET status = %s, charged_at = NULL WHERE id = %d AND status IN (%s, %s) AND order_id = %d AND CONNECTION_ID() = %d', $this->table( Tables::DESIGNER_FEES ), self::WAITING, $id, self::PAID, self::RESERVED, $order_id, $connection ) );
	}

	/**
	 * The newest fees with their creators, for the administrator.
	 *
	 * @param int $limit Most rows.
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When the read fails.
	 */
	public function recent( int $limit ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT f.*, c.display_name FROM %i f LEFT JOIN %i c ON c.id = f.creator_id ORDER BY f.id DESC LIMIT %d', $this->table( Tables::DESIGNER_FEES ), Tables::name( $wpdb, Tables::CREATORS ), $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; never cached.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the digitization fees.' );
		}

		return $rows;
	}

	/**
	 * Runs a write.
	 *
	 * @param string|null $sql Prepared statement.
	 * @return int Rows changed.
	 * @throws DatabaseException When the write fails.
	 */
	private function write( ?string $sql ): int {
		$done = null === $sql ? false : $this->wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared by the callers.

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the digitization fee.' );
		}

		return (int) $done;
	}

	/**
	 * A table's name.
	 *
	 * @param string $table Table.
	 */
	private function table( string $table ): string {
		return Tables::name( $this->wpdb, $table );
	}
}
