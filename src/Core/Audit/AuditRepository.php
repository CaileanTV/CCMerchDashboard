<?php
/**
 * Data access for the audit trail.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Core\Audit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use MerchBoard\Core\Database\ConnectionChangedException;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only access to `{prefix}merchboard_audit_log`.
 *
 * There are deliberately no update or delete methods: audit records are never
 * changed by the application. Removal only happens through the opt-in
 * "delete all data on uninstall" (roadmap phase 9). Like other repositories it
 * performs no authorization; only prepared queries and whitelisted tables.
 */
final class AuditRepository {

	/**
	 * Maximum records returned by a read.
	 */
	private const MAX_LIMIT = 200;

	/**
	 * Maximum page size of paginate().
	 */
	public const MAX_PER_PAGE = 100;

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database object.
	 */
	public function __construct( private wpdb $wpdb ) {
	}

	/**
	 * Appends a record.
	 *
	 * @param AuditAction          $action        Action.
	 * @param int|null             $actor_user_id Actor; null for system actions.
	 * @param int|null             $creator_id    Affected creator.
	 * @param array<string, mixed> $context       Already sanitized context.
	 * @param string               $created_at    UTC DATETIME ('Y-m-d H:i:s').
	 * @return int Record id.
	 * @throws InvalidArgumentException When an id is not positive.
	 * @throws DatabaseException When the insert fails.
	 */
	public function append( AuditAction $action, ?int $actor_user_id, ?int $creator_id, array $context, string $created_at ): int {
		foreach ( array( $actor_user_id, $creator_id ) as $id ) {
			if ( null !== $id && $id < 1 ) {
				throw new InvalidArgumentException( 'Audit ids must be positive integers or null.' );
			}
		}

		// Non-ASCII is escaped (\uXXXX), so the stored JSON is plain ASCII and the
		// insert cannot fail on a table charset without 4-byte UTF-8 (e.g. legacy
		// utf8mb3), which would roll back the business change with it. Invalid
		// UTF-8 or non-finite numbers are substituted instead of failing the write.
		$json = array() === $context ? null : wp_json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );

		$inserted = $this->wpdb->insert(
			Tables::name( $this->wpdb, Tables::AUDIT_LOG ),
			array(
				'created_at'    => $created_at,
				'action'        => $action->value,
				'actor_user_id' => $actor_user_id,
				'creator_id'    => $creator_id,
				'context'       => false === $json ? null : $json,
			),
			array( '%s', '%s', '%d', '%d', '%s' )
		);

		if ( false === $inserted ) {
			throw new DatabaseException( 'Could not write audit record.', array( 'action' => $action->value ) );
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Appends a record like append(), but only on the connection that holds
	 * the caller's lock (E3.5(b)/(c)): `INSERT … SELECT … FROM DUAL WHERE
	 * CONNECTION_ID() = %d`. After a silent reconnect the statement runs in
	 * another session and writes nothing, so no audit record is committed
	 * outside the caller's transaction. Same columns and JSON rules as
	 * append().
	 *
	 * @param AuditAction          $action        Action.
	 * @param int|null             $actor_user_id Actor; null for system actions.
	 * @param int|null             $creator_id    Affected creator.
	 * @param array<string, mixed> $context       Already sanitized context.
	 * @param string               $created_at    UTC DATETIME ('Y-m-d H:i:s').
	 * @param int                  $connection_id Connection that holds the caller's lock.
	 * @return int Record id.
	 * @throws InvalidArgumentException When an id is not positive.
	 * @throws ConnectionChangedException When the statement ran on another connection (nothing written).
	 * @throws DatabaseException When the insert fails or does not write exactly one row.
	 */
	public function insert_on_connection( AuditAction $action, ?int $actor_user_id, ?int $creator_id, array $context, string $created_at, int $connection_id ): int {
		foreach ( array( $actor_user_id, $creator_id ) as $id ) {
			if ( null !== $id && $id < 1 ) {
				throw new InvalidArgumentException( 'Audit ids must be positive integers or null.' );
			}
		}

		// The same encoding as append().
		$json = array() === $context ? null : wp_json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		$wpdb = $this->wpdb;

		// NULLIF() writes NULL for a missing actor, creator (ids are positive) or context.
		$sql = $wpdb->prepare(
			"INSERT INTO %i (created_at, action, actor_user_id, creator_id, context) SELECT %s, %s, NULLIF(%d, 0), NULLIF(%d, 0), NULLIF(%s, '') FROM DUAL WHERE CONNECTION_ID() = %d",
			Tables::name( $wpdb, Tables::AUDIT_LOG ),
			$created_at,
			$action->value,
			$actor_user_id ?? 0,
			$creator_id ?? 0,
			is_string( $json ) ? $json : '',
			$connection_id
		);

		if ( null === $sql ) {
			throw new DatabaseException( 'Could not write audit record.', array( 'action' => $action->value ) );
		}

		$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the result of $wpdb->prepare().

		if ( 0 === $result ) {
			throw new ConnectionChangedException( 'The database connection changed before the audit record was written.' );
		}

		if ( 1 !== $result ) {
			throw new DatabaseException( 'Could not write audit record.', array( 'action' => $action->value ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Most recent records for a creator, newest first. An invalid stored row
	 * raises a DatabaseException.
	 *
	 * @param int $creator_id Creator id.
	 * @param int $limit      Maximum number of records (1-200).
	 * @return list<AuditEntry>
	 * @throws InvalidArgumentException When the creator id is not positive.
	 */
	public function for_creator( int $creator_id, int $limit = 50 ): array {
		if ( $creator_id < 1 ) {
			throw new InvalidArgumentException( 'Creator id must be a positive integer.' );
		}

		$limit = max( 1, min( self::MAX_LIMIT, $limit ) );
		$wpdb  = $this->wpdb;
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, created_at, action, actor_user_id, creator_id, context FROM %i WHERE creator_id = %d ORDER BY id DESC LIMIT %d',
				Tables::name( $wpdb, Tables::AUDIT_LOG ),
				$creator_id,
				$limit
			),
			ARRAY_A
		);

		return array_map( array( $this, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Whether a creator has had another name (a `creator_updated` record
	 * whose changed fields hold the name). The old name itself is not kept.
	 *
	 * @param int $creator_id Creator id.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function creator_renamed( int $creator_id ): bool {
		$wpdb  = $this->wpdb;
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE creator_id = %d AND action = %s AND context LIKE %s LIMIT 1',
				Tables::name( $wpdb, Tables::AUDIT_LOG ),
				$creator_id,
				AuditAction::CreatorUpdated->value,
				'%' . $wpdb->esc_like( '"display_name"' ) . '%'
			)
		);

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the audit records.', array( 'action' => AuditAction::CreatorUpdated->value ) );
		}

		return null !== $found;
	}

	/**
	 * One page of records, newest first, for the read-only audit log screen.
	 *
	 * Every condition is a fixed SQL fragment with a placeholder; values only
	 * ever travel as prepare() arguments. Two queries: COUNT(*) and the page
	 * (LIMIT/OFFSET), so the table is never loaded as a whole.
	 *
	 * @param AuditFilter $filter   Validated filter.
	 * @param int         $page     Page number (1-based).
	 * @param int         $per_page Records per page (1-100).
	 * @return array{items: list<AuditEntry>, total: int}
	 * @throws DatabaseException When a stored row is invalid.
	 */
	public function paginate( AuditFilter $filter, int $page, int $per_page ): array {
		$page     = max( 1, $page );
		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$wpdb     = $this->wpdb;
		$where    = '';
		$args     = array( Tables::name( $wpdb, Tables::AUDIT_LOG ) );

		if ( null !== $filter->action ) {
			$where .= ' AND action = %s';
			$args[] = $filter->action->value;
		}

		if ( null !== $filter->creator_id ) {
			$where .= ' AND creator_id = %d';
			$args[] = $filter->creator_id;
		}

		if ( null !== $filter->from ) {
			$where .= ' AND created_at >= %s';
			$args[] = $filter->from;
		}

		if ( null !== $filter->until ) {
			$where .= ' AND created_at < %s';
			$args[] = $filter->until;
		}

		// $where only ever contains the literal fragments above.
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE 1=1{$where}", ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed fragments; values are placeholders passed with the spread operator.
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Values are passed with the spread operator.
				"SELECT id, created_at, action, actor_user_id, creator_id, context FROM %i WHERE 1=1{$where} ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed fragments; values are placeholders.
				...array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);

		return array(
			'items' => array_map( array( $this, 'hydrate' ), is_array( $rows ) ? $rows : array() ),
			'total' => is_numeric( $total ) ? (int) $total : 0,
		);
	}

	/**
	 * The contexts of an action's records that name an id under a key
	 * (`"base_id":7`), newest first, at most MAX_LIMIT. The context is JSON
	 * written by append(): an integer is stored without quotes or spaces.
	 *
	 * @param AuditAction $action Action.
	 * @param string      $key    Context key, e.g. `base_id`.
	 * @param int         $id     The id under that key.
	 * @return list<array<mixed>>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function contexts( AuditAction $action, string $key, int $id ): array {
		$wpdb   = $this->wpdb;
		$needle = $wpdb->esc_like( '"' . $key . '":' . $id );
		$rows   = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT context FROM %i WHERE action = %s AND ( context LIKE %s OR context LIKE %s ) ORDER BY id DESC LIMIT %d',
				Tables::name( $wpdb, Tables::AUDIT_LOG ),
				$action->value,
				'%' . $needle . ',%',
				'%' . $needle . '}%',
				self::MAX_LIMIT
			)
		);

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the audit records.', array( 'action' => $action->value ) );
		}

		$contexts = array();

		foreach ( $rows as $json ) {
			$context = is_string( $json ) ? json_decode( $json, true ) : null;
			$named   = is_array( $context ) ? ( $context[ $key ] ?? null ) : null;

			if ( is_array( $context ) && $named === $id ) {
				$contexts[] = $context;
			}
		}

		return $contexts;
	}

	/**
	 * Builds an entry from a row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws DatabaseException When the row does not match the schema.
	 */
	private function hydrate( array $row ): AuditEntry {
		$action     = AuditAction::tryFrom( is_string( $row['action'] ?? null ) ? $row['action'] : '' );
		$created_at = is_string( $row['created_at'] ?? null )
			? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $row['created_at'], new DateTimeZone( 'UTC' ) )
			: false;

		if ( null === $action || false === $created_at || ! is_numeric( $row['id'] ?? null ) ) {
			throw new DatabaseException( 'Invalid audit row.' );
		}

		$context = is_string( $row['context'] ?? null ) ? json_decode( $row['context'], true ) : array();

		return new AuditEntry(
			(int) $row['id'],
			$action,
			is_numeric( $row['actor_user_id'] ?? null ) ? (int) $row['actor_user_id'] : null,
			is_numeric( $row['creator_id'] ?? null ) ? (int) $row['creator_id'] : null,
			is_array( $context ) ? $context : array(),
			$created_at
		);
	}
}
