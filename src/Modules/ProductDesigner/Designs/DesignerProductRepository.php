<?php
/**
 * Storage of designer products and their versions.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * `merchboard_designer_products` and `merchboard_designer_versions` (ADR-080
 * pkt. 3). Step 30.8 creates products with a draft version and saves the
 * draft; step 30.9 attaches the submission's files to the draft, submits it
 * (draft → pending, `pending_key` = the product, so a product has at most
 * one pending version) and withdraws it (pending → withdrawn, continued by a
 * new draft). Step 30.10: the administrator approves (pending → approved,
 * then applied to WooCommerce and live; the version that was live is
 * superseded) or rejects with a note (continued by a new draft); a creator
 * starts a change of a live product as a new draft. Step 30.11: the price
 * in the shop and its base price (`shop_price`, `shop_base_price`) follow a
 * new base price; a retired base product's products are `retired`. Writes
 * only through DesignerDrafts, DesignerSubmissions, DesignerReview,
 * DesignerApply, DesignerRepricing and DesignerRetirement.
 */
class DesignerProductRepository {

	public const DRAFT = 'draft';

	public const PENDING = 'pending';

	public const WITHDRAWN = 'withdrawn';

	public const APPROVED = 'approved';

	public const REJECTED = 'rejected';

	public const SUPERSEDED = 'superseded';

	public const LIVE = 'live';

	/**
	 * A designer product of a retired base product, out of the shop.
	 */
	public const RETIRED = 'retired';

	/**
	 * In the creator's deleted designs: out of the shop and of their lists,
	 * until they delete it for good.
	 */
	public const DELETED = 'deleted';

	/**
	 * Deleted for good after being in the shop: gone for the creator, and
	 * kept for the orders that point at it.
	 */
	public const PURGED = 'purged';

	/**
	 * `apply_state` of an approved version: waiting for, being applied, failed, done.
	 */
	public const APPLY_QUEUED = 'queued';

	public const APPLY_RUNNING = 'running';

	public const APPLY_FAILED = 'failed';

	public const APPLY_DONE = 'done';

	/**
	 * `apply_state` of a version approved for a creator who signed up and is
	 * not live yet: nothing is in WooCommerce until they go live (ADR-091).
	 */
	public const APPLY_WAITING = 'waiting';

	private const PRODUCT_COLUMNS = 'id, creator_id, base_id, wc_product_id, live_version_id, status, shop_price, shop_base_price, shop_base_prices, created_at, updated_at';

	/**
	 * The named lock of a designer product (DesignerApply's).
	 */
	public const PRODUCT_LOCK = 'merchboard_designer_product_';

	private const VERSION_COLUMNS = 'id, design_product_id, creator_id, number, status, base_version, title, description, colors, sizes, sides, design, profit_kind, profit_value, quoted_price, fee_quote, primary_image, extras, files, mockup_state, apply_state, apply_step, apply_error, note, updated_at, submitted_at, decided_at, decided_by';

	/**
	 * VERSION_COLUMNS of the alias v (joined with the product).
	 */
	private const VERSION_COLUMNS_V = 'v.id, v.design_product_id, v.creator_id, v.number, v.status, v.base_version, v.title, v.description, v.colors, v.sizes, v.sides, v.design, v.profit_kind, v.profit_value, v.quoted_price, v.fee_quote, v.primary_image, v.extras, v.files, v.mockup_state, v.apply_state, v.apply_step, v.apply_error, v.note, v.updated_at, v.submitted_at, v.decided_at, v.decided_by';

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb Database.
	 */
	public function __construct( private wpdb $wpdb ) {
	}

	/**
	 * Creates a designer product with its first draft.
	 *
	 * @param int                  $creator_id Owner.
	 * @param int                  $base_id    Base product.
	 * @param array<string, mixed> $draft      Draft fields (DesignerDrafts::fields()).
	 * @return array{0: int, 1: int} Product and version id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function create( int $creator_id, int $base_id, array $draft ): array {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$done = $this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The designer's own table.
			$this->table( Tables::DESIGNER_PRODUCTS ),
			array(
				'creator_id'     => $creator_id,
				'base_id'        => $base_id,
				'creation_token' => bin2hex( random_bytes( 16 ) ),
				'status'         => self::DRAFT,
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( 1 !== $done ) {
			throw new DatabaseException( 'Could not store the designer product.' );
		}

		$product = (int) $this->wpdb->insert_id;
		$done    = $this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array_merge(
				self::version_columns( $draft ),
				array(
					'design_product_id' => $product,
					'creator_id'        => $creator_id,
					'number'            => 1,
					'status'            => self::DRAFT,
					'created_at'        => $now,
					'updated_at'        => $now,
				)
			)
		);

		if ( 1 !== $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the design.' );
		}

		return array( $product, (int) $this->wpdb->insert_id );
	}

	/**
	 * A creator's designer product, or null (also another creator's).
	 *
	 * @param int $creator_id Owner.
	 * @param int $product_id Designer product.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function find( int $creator_id, int $product_id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::PRODUCT_COLUMNS . ' FROM %i WHERE id = %d AND creator_id = %d AND status NOT IN ( %s, %s )', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id, $creator_id, self::DELETED, self::PURGED ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designer product.' );
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * A creator's designer products with their newest version, newest first.
	 *
	 * @param int $creator_id Owner.
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function for_creator( int $creator_id ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.id, p.base_id, p.status, p.wc_product_id, v.id AS version_id, v.number, v.status AS version_status, v.title, v.updated_at
				FROM %i p
				JOIN %i v ON v.design_product_id = p.id AND v.number = ( SELECT MAX( number ) FROM %i WHERE design_product_id = p.id )
				WHERE p.creator_id = %d AND p.status NOT IN ( %s, %s )
				ORDER BY v.updated_at DESC, p.id DESC',
				$this->table( Tables::DESIGNER_PRODUCTS ),
				$this->table( Tables::DESIGNER_VERSIONS ),
				$this->table( Tables::DESIGNER_VERSIONS ),
				$creator_id,
				self::DELETED,
				self::PURGED
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; the creator's list.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designer products.' );
		}

		return $rows;
	}

	/**
	 * The draft version of a designer product, or null.
	 *
	 * @param int  $product_id Designer product.
	 * @param bool $lock       Read FOR UPDATE (inside a transaction).
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function draft( int $product_id, bool $lock = false ): ?array {
		return $this->version_in( $product_id, self::DRAFT, $lock );
	}

	/**
	 * The newest version of a designer product in any status, or null
	 * ("Copy design", ADR-096 pkt. 7).
	 *
	 * @param int $product_id Designer product.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function newest( int $product_id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::VERSION_COLUMNS . ' FROM %i WHERE design_product_id = %d ORDER BY number DESC LIMIT 1', $this->table( Tables::DESIGNER_VERSIONS ), $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the design.' );
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * The pending version of a designer product, or null.
	 *
	 * @param int  $product_id Designer product.
	 * @param bool $lock       Read FOR UPDATE (inside a transaction).
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function pending( int $product_id, bool $lock = false ): ?array {
		return $this->version_in( $product_id, self::PENDING, $lock );
	}

	/**
	 * Stores the submission's files of a draft (SubmissionFiles JSON).
	 *
	 * @param int    $version_id Draft version.
	 * @param string $files      JSON.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_files( int $version_id, string $files ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array( 'files' => $files ),
			array(
				'id'     => $version_id,
				'status' => self::DRAFT,
			)
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the files of the design.' );
		}
	}

	/**
	 * Submits a draft: it waits for approval with the price it gives now.
	 *
	 * @param int         $version_id Draft version.
	 * @param int         $product_id Its designer product.
	 * @param string      $price      Customer's price (decimal).
	 * @param string|null $fee The digitization fee the creator saw (ADR-086).
	 * @throws DatabaseException When it cannot be stored (also when the product already has a pending version).
	 */
	public function submit( int $version_id, int $product_id, string $price, ?string $fee = null ): void {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array(
				'status'       => self::PENDING,
				'pending_key'  => (string) $product_id,
				'quoted_price' => $price,
				'fee_quote'    => $fee,
				'submitted_at' => $now,
				'updated_at'   => $now,
			),
			array(
				'id'     => $version_id,
				'status' => self::DRAFT,
			)
		);

		if ( 1 !== $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not submit the design.' );
		}
	}

	/**
	 * Withdraws a pending version and continues it as a new draft with the
	 * same content and files.
	 *
	 * @param array<string, mixed> $version The pending version (VERSION_COLUMNS).
	 * @return int The new draft's id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function withdraw( array $version ): int {
		$wpdb = $this->wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$done = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array(
				'status'      => self::WITHDRAWN,
				'pending_key' => null,
				'files'       => null,
				'decided_at'  => $now,
				'updated_at'  => $now,
			),
			array(
				'id'     => (int) $version['id'],
				'status' => self::PENDING,
			)
		);
		if ( 1 !== $done ) {
			throw new DatabaseException( 'Could not withdraw the design.' );
		}

		return $this->copy_as_draft( $version, true );
	}

	/**
	 * A new draft with a version's content (and its files, when they move
	 * with it: a live version keeps its own, which orders point at).
	 *
	 * @param array<string, mixed> $version    Version (VERSION_COLUMNS).
	 * @param bool                 $with_files Whether the draft takes the version's files.
	 * @return int The new draft's id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function copy_as_draft( array $version, bool $with_files ): int {
		$wpdb = $this->wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$next = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( number ) + 1 FROM %i WHERE design_product_id = %d', $this->table( Tables::DESIGNER_VERSIONS ), (int) $version['design_product_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( ! is_numeric( $next ) ) {
			throw new DatabaseException( 'Could not continue the design as a draft.' );
		}

		$copied = array();

		foreach ( array( 'design_product_id', 'creator_id', 'base_version', 'title', 'description', 'colors', 'sizes', 'sides', 'design', 'profit_kind', 'profit_value', 'quoted_price', 'primary_image', 'extras', 'files' ) as $column ) {
			$copied[ $column ] = $version[ $column ] ?? null;
		}

		if ( ! $with_files ) {
			$copied['files'] = null;
		}

		$done = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array_merge(
				$copied,
				array(
					'number'     => (int) $next,
					'status'     => self::DRAFT,
					'created_at' => $now,
					'updated_at' => $now,
				)
			)
		);

		if ( 1 !== $done ) {
			throw new DatabaseException( 'Could not continue the design as a draft.' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * A version with its product's facts (`wc_product_id`, `live_version_id`,
	 * `base_id`), or null.
	 *
	 * @param int  $version_id Version.
	 * @param bool $lock       Read FOR UPDATE (inside a transaction).
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function version( int $version_id, bool $lock = false ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::VERSION_COLUMNS_V . ', p.base_id, p.wc_product_id, p.live_version_id FROM %i v JOIN %i p ON p.id = v.design_product_id WHERE v.id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->table( Tables::DESIGNER_VERSIONS ), $this->table( Tables::DESIGNER_PRODUCTS ), $version_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own tables.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the design.' );
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * The live version of a designer product, or null.
	 *
	 * @param int $product_id Designer product.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function live( int $product_id ): ?array {
		$wpdb = $this->wpdb;
		$id   = $wpdb->get_var( $wpdb->prepare( 'SELECT live_version_id FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designer product.' );
		}

		return is_numeric( $id ) ? $this->version( (int) $id ) : null;
	}

	/**
	 * The designs of a creator that name an asset, in any version of a product
	 * not deleted: the search is by text, so the caller reads each.
	 *
	 * @param int $creator_id Creator.
	 * @param int $asset_id   Asset.
	 * @return list<string>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function designs_naming( int $creator_id, int $asset_id ): array {
		$wpdb = $this->wpdb;
		$like = '%' . $wpdb->esc_like( '"asset":' . $asset_id ) . '%';
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT v.design FROM %i v JOIN %i p ON p.id = v.design_product_id WHERE p.creator_id = %d AND p.status NOT IN ( %s, %s ) AND v.design LIKE %s', $this->table( Tables::DESIGNER_VERSIONS ), $this->table( Tables::DESIGNER_PRODUCTS ), $creator_id, self::DELETED, self::PURGED, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; only for a clipart that is not a library one for all.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designs that use a file.' );
		}

		return array_values( array_filter( $rows, 'is_string' ) );
	}

	/**
	 * The live version of the designer product behind a WooCommerce product, or null.
	 *
	 * @param int $wc_product_id WooCommerce product.
	 * @return int|null Version id.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function live_for_shop_product( int $wc_product_id ): ?int {
		$wpdb = $this->wpdb;
		$id   = $wpdb->get_var( $wpdb->prepare( 'SELECT live_version_id FROM %i WHERE wc_product_id = %d', $this->table( Tables::DESIGNER_PRODUCTS ), $wc_product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; once per order line.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designer product.' );
		}

		return is_numeric( $id ) ? (int) $id : null;
	}

	/**
	 * The newest rejected version after the live one, or null: its note is
	 * shown to the creator.
	 *
	 * @param int $product_id Designer product.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function last_rejection( int $product_id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT number, note, decided_at, status FROM %i WHERE design_product_id = %d AND status IN ( %s, %s ) ORDER BY number DESC LIMIT 1', $this->table( Tables::DESIGNER_VERSIONS ), $product_id, self::APPROVED, self::REJECTED ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the design.' );
		}

		return is_array( $row ) && self::REJECTED === $row['status'] ? $row : null;
	}

	/**
	 * Decides a pending version: approved (to be applied) or rejected with a
	 * note. Its files stay with an approved version and move with a
	 * rejected one to the draft that continues it.
	 *
	 * @param int         $version_id Pending version.
	 * @param string      $status     APPROVED or REJECTED.
	 * @param string|null $note       The note to the creator (a rejection).
	 * @param int         $by         Administrator.
	 * @param string|null $price      The price frozen at approval (decimal).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function decide( int $version_id, string $status, ?string $note, int $by, ?string $price ): void {
		$now     = gmdate( 'Y-m-d H:i:s' );
		$columns = array(
			'status'      => $status,
			'pending_key' => null,
			'note'        => $note,
			'decided_at'  => $now,
			'decided_by'  => $by,
			'updated_at'  => $now,
		);

		if ( self::APPROVED === $status ) {
			$columns['apply_state']  = self::APPLY_QUEUED;
			$columns['quoted_price'] = $price;
		} else {
			$columns['files'] = null;
		}

		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			$columns,
			array(
				'id'     => $version_id,
				'status' => self::PENDING,
			)
		);

		if ( 1 !== $done ) {
			throw new DatabaseException( 'Could not decide the design.' );
		}
	}

	/**
	 * The apply state of an approved version.
	 *
	 * @param int         $version_id Version.
	 * @param string      $state      APPLY_ constant.
	 * @param string|null $step       The step being run (or failed).
	 * @param string|null $error      Short error code.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_apply( int $version_id, string $state, ?string $step, ?string $error ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array(
				'apply_state' => $state,
				'apply_step'  => $step,
				'apply_error' => null === $error ? null : substr( $error, 0, 191 ),
				'updated_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'     => $version_id,
				'status' => self::APPROVED,
			)
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the apply state of the design.' );
		}
	}

	/**
	 * Makes an applied version the live one: older approved versions are
	 * superseded. The apply pipeline marks the version done afterwards
	 * (set_apply()), once the product is in the shop.
	 *
	 * @param int $product_id Designer product.
	 * @param int $version_id Applied version.
	 * @param int $number     Its number.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function go_live( int $product_id, int $version_id, int $number ): void {
		$wpdb = $this->wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );

		// Only older approved versions are superseded: a newer one still waiting to be applied wins later (review 30.15).
		$sql        = $wpdb->prepare( 'UPDATE %i SET status = %s, updated_at = %s WHERE design_product_id = %d AND status = %s AND id <> %d AND number < %d', $this->table( Tables::DESIGNER_VERSIONS ), self::SUPERSEDED, $now, $product_id, self::APPROVED, $version_id, $number );
		$superseded = is_string( $sql ) ? $wpdb->query( $sql ) : false; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the designer's own table.
		// A product taken out of the shop meanwhile stays retired.
		$sql  = $wpdb->prepare( 'UPDATE %i SET live_version_id = %d, status = %s, updated_at = %s WHERE id = %d AND status <> %s', $this->table( Tables::DESIGNER_PRODUCTS ), $version_id, self::LIVE, $now, $product_id, self::RETIRED );
		$live = is_string( $sql ) ? $wpdb->query( $sql ) : false; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the designer's own table.
		$row  = $this->product( $product_id );

		if ( false === $superseded || false === $live || null === $row || (int) $row['live_version_id'] !== $version_id || self::LIVE !== $row['status'] ) {
			throw new DatabaseException( 'Could not make the design live.' );
		}
	}

	/**
	 * Puts aside an approved version that a newer live version overtook
	 * (review 30.15): superseded, never applied.
	 *
	 * @param int $version_id Version.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function supersede( int $version_id ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array(
				'status'      => self::SUPERSEDED,
				'apply_state' => self::APPLY_DONE,
				'apply_step'  => null,
				'apply_error' => null,
				'updated_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'     => $version_id,
				'status' => self::APPROVED,
			)
		);

		if ( false === $done ) {
			throw new DatabaseException( 'Could not put the design aside.' );
		}
	}

	/**
	 * A designer product, whoever owns it (system work), or null.
	 *
	 * @param int $product_id Designer product.
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function product( int $product_id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::PRODUCT_COLUMNS . ' FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designer product.' );
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * The live designer products in the shop, newest first (ADR-114: the
	 * images without background).
	 *
	 * @return list<array{id: int, creator_id: int, base_id: int, wc_product_id: int, live_version_id: int}>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function live_in_shop(): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, creator_id, base_id, wc_product_id, live_version_id FROM %i WHERE status = %s AND wc_product_id IS NOT NULL AND live_version_id IS NOT NULL ORDER BY id DESC', $this->table( Tables::DESIGNER_PRODUCTS ), self::LIVE ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; an admin page.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designer products.' );
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'              => (int) $row['id'],
				'creator_id'      => (int) $row['creator_id'],
				'base_id'         => (int) $row['base_id'],
				'wc_product_id'   => (int) $row['wc_product_id'],
				'live_version_id' => (int) $row['live_version_id'],
			),
			$rows
		);
	}

	/**
	 * Replaces the mockups of a live version (ADR-114: an approved image
	 * without background and "Undo"). Only the mockups change.
	 *
	 * @param int                                                $version_id Live (approved) version.
	 * @param array<string, array<string, array<string, mixed>>> $mockups    Mockups by side and colour.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_live_mockups( int $version_id, array $mockups ): void {
		$version = $this->version( $version_id, true );

		if ( null === $version ) {
			throw new DatabaseException( 'The version no longer exists.', array( 'version_id' => $version_id ) );
		}

		$data            = json_decode( (string) ( $version['files'] ?? '' ), true );
		$data            = is_array( $data ) ? $data : array();
		$data['mockups'] = $mockups;
		$done            = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array( 'files' => (string) wp_json_encode( $data ) ),
			array(
				'id'     => $version_id,
				'status' => self::APPROVED,
			)
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the images of the design.', array( 'version_id' => $version_id ) );
		}
	}

	/**
	 * The designer products of a base product that have a WooCommerce
	 * product, optionally only the live ones.
	 *
	 * @param int  $base_id   Base product.
	 * @param bool $live_only Only products whose status is live.
	 * @return list<int> Designer product ids.
	 * @throws DatabaseException When they cannot be read.
	 */
	public function in_shop_of_base( int $base_id, bool $live_only ): array {
		$wpdb = $this->wpdb;
		$ids  = $live_only
			? $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE base_id = %d AND wc_product_id IS NOT NULL AND status = %s ORDER BY id', $this->table( Tables::DESIGNER_PRODUCTS ), $base_id, self::LIVE ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			: $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE base_id = %d AND wc_product_id IS NOT NULL AND status NOT IN ( %s, %s ) ORDER BY id', $this->table( Tables::DESIGNER_PRODUCTS ), $base_id, self::DELETED, self::PURGED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designer products of the base product.' );
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Whether another product in the shop or the designer has this name.
	 *
	 * @param string $name       The name.
	 * @param int    $product_id The designer product it is for.
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function name_taken( string $name, int $product_id ): bool {
		$wpdb     = $this->wpdb;
		$designer = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i v JOIN %i p ON p.id = v.design_product_id
				WHERE v.title = %s AND p.id <> %d AND p.status NOT IN ( %s, %s, %s ) AND v.status IN ( %s, %s, %s )',
				$this->table( Tables::DESIGNER_VERSIONS ),
				$this->table( Tables::DESIGNER_PRODUCTS ),
				$name,
				$product_id,
				self::RETIRED,
				self::DELETED,
				self::PURGED,
				self::DRAFT,
				self::PENDING,
				self::APPROVED
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; a live check.
		$own      = $wpdb->get_var( $wpdb->prepare( 'SELECT wc_product_id FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a live check.
		$shop     = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status = %s AND post_title = %s AND ID <> %d', $wpdb->posts, 'product', 'publish', $name, (int) $own ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A live check of the shop.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the product names.' );
		}

		return (int) $designer > 0 || (int) $shop > 0;
	}

	/**
	 * Moves a creator's new name into the names of a product's current
	 * versions.
	 *
	 * @param int    $product_id Designer product.
	 * @param string $before        The old fixed part of the name.
	 * @param string $after        The new one.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function rename( int $product_id, string $before, string $after ): void {
		$wpdb    = $this->wpdb;
		$sql     = $wpdb->prepare(
			'UPDATE %i SET title = LEFT( CONCAT( %s, SUBSTRING( title, %d ) ), 191 ) WHERE design_product_id = %d AND status IN ( %s, %s, %s ) AND ( title = %s OR title LIKE %s )',
			$this->table( Tables::DESIGNER_VERSIONS ),
			$after,
			mb_strlen( $before ) + 1,
			$product_id,
			self::DRAFT,
			self::PENDING,
			self::APPROVED,
			$before,
			$wpdb->esc_like( $before . ' ' ) . '%'
		);
		$updated = null === $sql ? false : $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The designer's own table; prepared above.

		if ( false === $updated ) {
			throw new DatabaseException( 'Could not rename the designer product.' );
		}
	}

	/**
	 * A product's drafts, waiting and approved versions with their names
	 * (DesignerNameSeparator, ADR-102).
	 *
	 * @param int  $product_id Designer product.
	 * @param bool $rejected   Whether its rejected versions are read too: a rejected design is shown with its name.
	 * @return list<array{id: int, status: string, title: string}>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function named_versions( int $product_id, bool $rejected = false ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, status, title FROM %i WHERE design_product_id = %d AND status IN ( %s, %s, %s, %s ) ORDER BY id', $this->table( Tables::DESIGNER_VERSIONS ), $product_id, self::DRAFT, self::PENDING, self::APPROVED, $rejected ? self::REJECTED : self::DRAFT ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a one-time job.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the versions of the design.' );
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'     => (int) $row['id'],
				'status' => (string) $row['status'],
				'title'  => (string) $row['title'],
			),
			$rows
		);
	}

	/**
	 * Renames a version, only while it still has the name read before.
	 *
	 * @param int    $version_id Version.
	 * @param string $from       The name read before.
	 * @param string $to         The new name.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function retitle( int $version_id, string $from, string $to ): void {
		$wpdb    = $this->wpdb;
		$sql     = $wpdb->prepare( 'UPDATE %i SET title = %s WHERE id = %d AND title = %s', $this->table( Tables::DESIGNER_VERSIONS ), $to, $version_id, $from );
		$updated = null === $sql ? false : $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The designer's own table; prepared above.

		if ( false === $updated ) {
			throw new DatabaseException( 'Could not rename the designer product.' );
		}
	}

	/**
	 * Products after an id that have had a product in the shop, oldest
	 * first, whatever their status (MetaCatalogExclusion).
	 *
	 * @param int $after The last id done.
	 * @param int $limit Most rows.
	 * @return list<array{id: int, wc_product_id: int}>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function shop_batch( int $after, int $limit ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, wc_product_id FROM %i WHERE id > %d AND wc_product_id IS NOT NULL ORDER BY id LIMIT %d', $this->table( Tables::DESIGNER_PRODUCTS ), $after, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a one-time job.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designer products.' );
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'            => (int) $row['id'],
				'wc_product_id' => (int) $row['wc_product_id'],
			),
			$rows
		);
	}

	/**
	 * A base product's products after an id, oldest first, with their creator
	 * and status, the deleted left out (DesignerBaseRename, phase 72).
	 *
	 * @param int $base_id Base product.
	 * @param int $after   The last id done.
	 * @param int $limit   Most rows.
	 * @return list<array{id: int, creator_id: int, status: string}>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function base_name_batch( int $base_id, int $after, int $limit ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, creator_id, status FROM %i WHERE base_id = %d AND id > %d AND status NOT IN ( %s, %s ) ORDER BY id LIMIT %d',
				$this->table( Tables::DESIGNER_PRODUCTS ),
				$base_id,
				$after,
				self::DELETED,
				self::PURGED,
				$limit
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a background job.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designer products of the base product.', array( 'base_id' => $base_id ) );
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'         => (int) $row['id'],
				'creator_id' => (int) $row['creator_id'],
				'status'     => (string) $row['status'],
			),
			$rows
		);
	}

	/**
	 * How many products a base product has, the deleted left out (phase 72).
	 *
	 * @param int $base_id Base product.
	 * @throws DatabaseException When they cannot be counted.
	 */
	public function count_for_names( int $base_id ): int {
		$wpdb  = $this->wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE base_id = %d AND status NOT IN ( %s, %s )', $this->table( Tables::DESIGNER_PRODUCTS ), $base_id, self::DELETED, self::PURGED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a live count.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not count the designer products of the base product.', array( 'base_id' => $base_id ) );
		}

		return (int) $count;
	}

	/**
	 * Products after an id, oldest first, with their creator, base product
	 * and status (DesignerNameSeparator).
	 *
	 * @param int $after The last id done.
	 * @param int $limit Most rows.
	 * @return list<array{id: int, creator_id: int, base_id: int, status: string}>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function name_batch( int $after, int $limit ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, creator_id, base_id, status FROM %i WHERE id > %d AND status NOT IN ( %s, %s ) ORDER BY id LIMIT %d',
				$this->table( Tables::DESIGNER_PRODUCTS ),
				$after,
				self::DELETED,
				self::PURGED,
				$limit
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; a one-time job.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designer products.' );
		}

		return array_map(
			static fn( array $row ): array => array(
				'id'         => (int) $row['id'],
				'creator_id' => (int) $row['creator_id'],
				'base_id'    => (int) $row['base_id'],
				'status'     => (string) $row['status'],
			),
			$rows
		);
	}

	/**
	 * Whether a version of a product is on its way to the shop.
	 *
	 * @param int $product_id Designer product.
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function applying_version( int $product_id ): bool {
		$wpdb  = $this->wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE design_product_id = %d AND apply_state IN ( %s, %s )', $this->table( Tables::DESIGNER_VERSIONS ), $product_id, self::APPLY_QUEUED, self::APPLY_RUNNING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a live check.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the versions of the design.' );
		}

		return (int) $count > 0;
	}

	/**
	 * The creators with a designer product on a base product that is not
	 * deleted or retired (ADR-094: they are told of a coming price increase).
	 *
	 * @param int $base_id Base product.
	 * @return list<int>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function creators_of_base( int $base_id ): array {
		$wpdb = $this->wpdb;
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT creator_id FROM %i WHERE base_id = %d AND status NOT IN ( %s, %s, %s ) ORDER BY creator_id', $this->table( Tables::DESIGNER_PRODUCTS ), $base_id, self::DELETED, self::PURGED, self::RETIRED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the creators of the base product.' );
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Whether a product has an approved version waiting for its creator to go
	 * live (ADR-091).
	 *
	 * @param int $product_id Designer product.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function waiting_for_live( int $product_id ): bool {
		$wpdb  = $this->wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE design_product_id = %d AND status = %s AND apply_state = %s', $this->table( Tables::DESIGNER_VERSIONS ), $product_id, self::APPROVED, self::APPLY_WAITING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a live check.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the versions of the design.' );
		}

		return (int) $count > 0;
	}

	/**
	 * A creator's approved versions waiting for them to go live, oldest
	 * first, of products that are not deleted or retired (ADR-091).
	 *
	 * @param int $creator_id Creator.
	 * @return list<int>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function waiting_for_creator( int $creator_id ): array {
		$wpdb = $this->wpdb;
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT v.id FROM %i v JOIN %i p ON p.id = v.design_product_id WHERE v.creator_id = %d AND v.status = %s AND v.apply_state = %s AND p.status NOT IN ( %s, %s, %s ) ORDER BY v.decided_at ASC, v.id ASC', $this->table( Tables::DESIGNER_VERSIONS ), $this->table( Tables::DESIGNER_PRODUCTS ), $creator_id, self::APPROVED, self::APPLY_WAITING, self::DELETED, self::PURGED, self::RETIRED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designs waiting for the creator to go live.' );
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Deletes a draft version.
	 *
	 * @param int $version_id Version; it must be a draft.
	 * @throws DatabaseException When it cannot be deleted.
	 */
	public function delete_draft_version( int $version_id ): void {
		$deleted = $this->wpdb->delete(
			$this->table( Tables::DESIGNER_VERSIONS ),
			array(
				'id'     => $version_id,
				'status' => self::DRAFT,
			),
			array( '%d', '%s' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( 1 !== $deleted ) {
			throw new DatabaseException( 'Could not delete the draft.' );
		}
	}

	/**
	 * A creator's deleted designs with their newest version, newest first.
	 *
	 * @param int $creator_id Owner.
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function deleted_for_creator( int $creator_id ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.id, p.base_id, p.wc_product_id, p.updated_at, v.title
				FROM %i p
				JOIN %i v ON v.design_product_id = p.id AND v.number = ( SELECT MAX( number ) FROM %i WHERE design_product_id = p.id )
				WHERE p.creator_id = %d AND p.status = %s
				ORDER BY p.updated_at DESC, p.id DESC',
				$this->table( Tables::DESIGNER_PRODUCTS ),
				$this->table( Tables::DESIGNER_VERSIONS ),
				$this->table( Tables::DESIGNER_VERSIONS ),
				$creator_id,
				self::DELETED
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; the creator's list.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the deleted designs.' );
		}

		return $rows;
	}

	/**
	 * The image that shows a design best: a mockup of its newest version
	 * with files, or its print file.
	 *
	 * @param int $product_id Designer product.
	 * @return string|null File name.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function preview_file( int $product_id ): ?string {
		$wpdb = $this->wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT files FROM %i WHERE design_product_id = %d AND files IS NOT NULL ORDER BY number DESC LIMIT 1', $this->table( Tables::DESIGNER_VERSIONS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a single file name.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the files of the design.' );
		}

		// A mockup first (since ADR-114 it may be a PNG too), else a print file.
		$json = is_string( $json ) ? $json : null;

		foreach ( SubmissionFiles::decode( $json )['mockups'] as $side => $colors ) {
			// An environment photo (ADR-117) shows the room more than the product.
			if ( SubmissionFiles::is_scene( (string) $side ) ) {
				continue;
			}

			foreach ( $colors as $file ) {
				if ( is_string( $file['file'] ?? null ) ) {
					return $file['file'];
				}
			}
		}

		return SubmissionFiles::names( $json )[0] ?? null;
	}

	/**
	 * The picture of a design on its card in "My designs" (phase 65): the
	 * main image of its newest version with files (else that version's first
	 * mockup), or the small picture of its draft; null for none.
	 *
	 * @param int $product_id Designer product.
	 * @return string|null File name.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function card_image( int $product_id ): ?string {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT files, primary_image FROM %i WHERE design_product_id = %d AND files IS NOT NULL ORDER BY number DESC LIMIT 1', $this->table( Tables::DESIGNER_VERSIONS ), $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the files of the design.' );
		}

		if ( is_array( $row ) ) {
			$mockups = SubmissionFiles::decode( is_string( $row['files'] ?? null ) ? $row['files'] : null )['mockups'];
			$chosen  = is_string( $row['primary_image'] ?? null ) ? explode( ':', $row['primary_image'], 2 ) : array();
			$main    = 2 === count( $chosen ) ? ( $mockups[ $chosen[0] ][ $chosen[1] ]['file'] ?? null ) : null;

			if ( is_string( $main ) ) {
				return $main;
			}

			// Only a mockup, never a print file of up to 25 MB (review 65); an environment photo shows the room.
			foreach ( $mockups as $side => $colors ) {
				if ( SubmissionFiles::is_scene( (string) $side ) || SubmissionFiles::is_close( (string) $side ) ) {
					continue;
				}

				foreach ( $colors as $file ) {
					if ( is_string( $file['file'] ?? null ) ) {
						return $file['file'];
					}
				}
			}
		}

		return $this->draft_preview( $product_id );
	}

	/**
	 * The file of a draft's small picture (phase 65), or null.
	 *
	 * @param int $product_id Designer product.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function draft_preview( int $product_id ): ?string {
		$wpdb = $this->wpdb;
		$name = $wpdb->get_var( $wpdb->prepare( 'SELECT draft_preview FROM %i WHERE id = %d', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the draft preview.' );
		}

		return is_string( $name ) ? $name : null;
	}

	/**
	 * A creator's product (not deleted) locked for a change of its draft's
	 * small picture, with that picture; null when it is not theirs.
	 *
	 * @param int $product_id Designer product.
	 * @param int $creator_id Owner.
	 * @return array{preview: string|null}|null
	 * @throws DatabaseException When it cannot be read.
	 */
	public function locked_draft_preview( int $product_id, int $creator_id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT draft_preview FROM %i WHERE id = %d AND creator_id = %d AND status NOT IN ( %s, %s ) FOR UPDATE', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id, $creator_id, self::DELETED, self::PURGED ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table, locked for the change.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the draft preview.' );
		}

		return is_array( $row ) ? array( 'preview' => is_string( $row['draft_preview'] ?? null ) ? $row['draft_preview'] : null ) : null;
	}

	/**
	 * Sets the file of a draft's small picture (phase 65).
	 *
	 * @param int         $product_id Designer product.
	 * @param string|null $name       File name; null for none.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_draft_preview( int $product_id, ?string $name ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_PRODUCTS ),
			array( 'draft_preview' => $name ),
			array( 'id' => $product_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the draft preview.' );
		}
	}

	/**
	 * Marks a product as deleted or purged by its creator.
	 *
	 * @param int    $product_id Designer product.
	 * @param string $status     DELETED or PURGED.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function mark_removed( int $product_id, string $status ): void {
		$updated = $this->wpdb->update(
			$this->table( Tables::DESIGNER_PRODUCTS ),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $product_id ),
			array( '%s', '%s' ),
			array( '%d' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( false === $updated ) {
			throw new DatabaseException( 'Could not delete the designer product.' );
		}
	}

	/**
	 * The pending versions of a base product's designer products.
	 *
	 * @param int $base_id Base product.
	 * @return list<int> Version ids.
	 * @throws DatabaseException When they cannot be read.
	 */
	public function pending_of_base( int $base_id ): array {
		$wpdb = $this->wpdb;
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT v.id FROM %i v JOIN %i p ON p.id = v.design_product_id WHERE p.base_id = %d AND v.status = %s ORDER BY v.id', $this->table( Tables::DESIGNER_VERSIONS ), $this->table( Tables::DESIGNER_PRODUCTS ), $base_id, self::PENDING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the waiting designs of the base product.' );
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Stores the price the shop has now and the base price behind it.
	 *
	 * @param int         $product_id Designer product.
	 * @param string      $price      Customer's price (decimal).
	 * @param string      $base_price Base price (decimal).
	 * @param string|null $bases      JSON: the base price by size, or null with one price for all.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_shop_price( int $product_id, string $price, string $base_price, ?string $bases = null ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_PRODUCTS ),
			array(
				'shop_price'       => $price,
				'shop_base_price'  => $base_price,
				'shop_base_prices' => $bases,
				'updated_at'       => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $product_id )
		);

		if ( false === $done ) {
			throw new DatabaseException( 'Could not store the price of the designer product.' );
		}
	}

	/**
	 * Marks a designer product as out of the shop for good (retired base product).
	 *
	 * @param int $product_id Designer product.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function retire( int $product_id ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_PRODUCTS ),
			array(
				'status'     => self::RETIRED,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $product_id )
		);

		if ( false === $done ) {
			throw new DatabaseException( 'Could not retire the designer product.' );
		}
	}

	/**
	 * The state of a version's mockups from a provider (step 30.12):
	 * `none` (rendered in the browser), `running`, `ready` or `failed`.
	 *
	 * @param int    $version_id Version.
	 * @param string $state      State.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_mockup_state( int $version_id, string $state ): void {
		$done = $this->wpdb->update( $this->table( Tables::DESIGNER_VERSIONS ), array( 'mockup_state' => $state ), array( 'id' => $version_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( false === $done ) {
			throw new DatabaseException( 'Could not store the mockup state of the design.' );
		}
	}

	/**
	 * Whether a version's provider mockups stopped: none of its tasks was
	 * touched for the given seconds (the job died or was never queued;
	 * review 30.15).
	 *
	 * @param int $version_id Version.
	 * @param int $seconds    Seconds.
	 * @throws DatabaseException When the tasks cannot be read.
	 */
	public function mockups_stale( int $version_id, int $seconds ): bool {
		$wpdb = $this->wpdb;
		$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(updated_at) FROM %i WHERE version_id = %d', $this->table( Tables::DESIGNER_PROVIDER_TASKS ), $version_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; read live.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the mockup tasks.' );
		}

		$since = is_string( $last ) ? strtotime( $last . ' UTC' ) : false;

		return false === $since || time() - $since > $seconds;
	}

	/**
	 * Whether a provider's task of a version is still at work: queued or
	 * waiting, and touched within the given seconds (phase 64).
	 *
	 * @param int $version_id Version.
	 * @param int $seconds    Seconds.
	 * @throws DatabaseException When the tasks cannot be read.
	 */
	public function mockups_busy( int $version_id, int $seconds ): bool {
		$wpdb  = $this->wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		// ProviderTaskRepository::QUEUED and ::PENDING.
		$busy = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE version_id = %d AND status IN ( %s, %s ) AND updated_at >= %s', $this->table( Tables::DESIGNER_PROVIDER_TASKS ), $version_id, 'queued', 'pending', $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; read live.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the mockup tasks.' );
		}

		return (int) $busy > 0;
	}

	/**
	 * Deletes a version's provider tasks, so its mockups can be made again
	 * from the start (phase 64): a provider would otherwise go on with the
	 * old, failed task.
	 *
	 * @param int $version_id Version.
	 * @throws DatabaseException When they cannot be deleted.
	 */
	public function forget_mockup_tasks( int $version_id ): void {
		$done = $this->wpdb->delete( $this->table( Tables::DESIGNER_PROVIDER_TASKS ), array( 'version_id' => $version_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( false === $done ) {
			throw new DatabaseException( 'Could not delete the mockup tasks.' );
		}
	}

	/**
	 * The provider's product made for a version's mockups (Gelato, step 30.13).
	 *
	 * @param int    $version_id Version.
	 * @param string $ref        The provider's product id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_provider_ref( int $version_id, string $ref ): void {
		$done = $this->wpdb->update( $this->table( Tables::DESIGNER_VERSIONS ), array( 'provider_ref' => $ref ), array( 'id' => $version_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( false === $done ) {
			throw new DatabaseException( 'Could not store the provider product of the design.' );
		}
	}

	/**
	 * Stores the files of a pending version (a provider's mockups replace
	 * the browser's, step 30.12).
	 *
	 * @param int    $version_id Pending version.
	 * @param string $files      JSON.
	 * @return bool Whether it was still pending.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_pending_files( int $version_id, string $files ): bool {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array( 'files' => $files ),
			array(
				'id'     => $version_id,
				'status' => self::PENDING,
			)
		);

		if ( false === $done ) {
			throw new DatabaseException( 'Could not store the mockups of the design.' );
		}

		return 1 === $done;
	}

	/**
	 * Approved versions not applied yet (waiting, running or failed), oldest first.
	 *
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function applying(): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT v.id, v.design_product_id, v.creator_id, v.number, v.title, v.quoted_price, v.apply_state, v.apply_step, v.apply_error, v.decided_at, v.updated_at, p.base_id, p.live_version_id FROM %i v JOIN %i p ON p.id = v.design_product_id WHERE v.status = %s AND v.apply_state <> %s ORDER BY v.decided_at ASC, v.id ASC', $this->table( Tables::DESIGNER_VERSIONS ), $this->table( Tables::DESIGNER_PRODUCTS ), self::APPROVED, self::APPLY_DONE ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the approved designs.' );
		}

		return $rows;
	}

	/**
	 * The versions waiting for approval, oldest first, with their product.
	 *
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function pending_queue(): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT v.id, v.design_product_id, v.creator_id, v.number, v.title, v.description, v.colors, v.sizes, v.extras, v.files, v.design, v.mockup_state, v.profit_kind, v.profit_value, v.quoted_price, v.submitted_at, p.base_id, p.live_version_id
				FROM %i v
				JOIN %i p ON p.id = v.design_product_id
				WHERE v.status = %s
				ORDER BY v.submitted_at ASC, v.id ASC',
				$this->table( Tables::DESIGNER_VERSIONS ),
				$this->table( Tables::DESIGNER_PRODUCTS ),
				self::PENDING
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables; the approval queue.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designs waiting for approval.' );
		}

		return $rows;
	}

	/**
	 * The stored submission files of all versions of a designer product, and
	 * its draft's small picture (phase 65).
	 *
	 * @param int $product_id Designer product.
	 * @return list<string> File names.
	 * @throws DatabaseException When they cannot be read.
	 */
	public function files_of( int $product_id ): array {
		$preview = $this->draft_preview( $product_id );

		return null === $preview ? $this->version_files( $product_id ) : array_merge( $this->version_files( $product_id ), array( $preview ) );
	}

	/**
	 * The stored submission files of all versions of a designer product.
	 *
	 * @param int $product_id Designer product.
	 * @return list<string> File names.
	 * @throws DatabaseException When they cannot be read.
	 */
	private function version_files( int $product_id ): array {
		$wpdb  = $this->wpdb;
		$files = $wpdb->get_col( $wpdb->prepare( 'SELECT files FROM %i WHERE design_product_id = %d AND files IS NOT NULL', $this->table( Tables::DESIGNER_VERSIONS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the files of the design.' );
		}

		$names = array();

		foreach ( $files as $json ) {
			$names = array_merge( $names, SubmissionFiles::names( is_string( $json ) ? $json : null ) );
		}

		return $names;
	}

	/**
	 * Saves a draft version.
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $draft      Draft fields.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function save_draft( int $version_id, array $draft ): void {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array_merge( self::version_columns( $draft ), array( 'updated_at' => $now ) ),
			array(
				'id'     => $version_id,
				'status' => self::DRAFT,
			)
		);

		if ( 1 !== $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not save the design.' );
		}
	}

	/**
	 * Takes a designer product's lock, the one the apply, the repricing and
	 * the retirement take (one job per product at a time); false when busy.
	 *
	 * @param int $product_id Designer product.
	 */
	public function lock_product( int $product_id ): bool {
		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::PRODUCT_LOCK . $product_id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		return is_numeric( $acquired ) && 1 === (int) $acquired;
	}

	/**
	 * Releases a designer product's lock.
	 *
	 * @param int $product_id Designer product.
	 */
	public function unlock_product( int $product_id ): void {
		$wpdb = $this->wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::PRODUCT_LOCK . $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
	}

	/**
	 * Sets the image a version's product shows first (ADR-096).
	 *
	 * @param int         $version_id Version.
	 * @param string|null $image      `<key>:<colour>`, or null for none.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_primary_image( int $version_id, ?string $image ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table( Tables::DESIGNER_VERSIONS ),
			array( 'primary_image' => $image ),
			array( 'id' => $version_id )
		);

		if ( '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the image of the design.' );
		}
	}

	/**
	 * Locks a designer product's versions for a deletion (inside a
	 * transaction, before its files are read): a submission or an attached
	 * file waits until the deletion is decided (review 30.15).
	 *
	 * @param int $product_id Designer product.
	 * @throws DatabaseException When they cannot be locked.
	 */
	public function lock_versions( int $product_id ): void {
		$wpdb = $this->wpdb;
		$wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE design_product_id = %d FOR UPDATE', $this->table( Tables::DESIGNER_VERSIONS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A locking read; never cached.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not lock the design.' );
		}
	}

	/**
	 * Deletes a designer product that is neither waiting nor was ever
	 * approved: only drafts, withdrawn and rejected versions (its versions
	 * too; review 30.15: a product rejected before it was ever approved can
	 * be deleted).
	 *
	 * @param int $product_id Designer product.
	 * @return bool Whether it was deleted (false: it waits, was approved or is in the shop).
	 * @throws DatabaseException When it cannot be deleted.
	 */
	public function delete_draft_product( int $product_id ): bool {
		$wpdb   = $this->wpdb;
		$others = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE design_product_id = %d AND status NOT IN ( %s, %s, %s ) FOR UPDATE', $this->table( Tables::DESIGNER_VERSIONS ), $product_id, self::DRAFT, self::WITHDRAWN, self::REJECTED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a locking read.
		$shop   = $wpdb->get_var( $wpdb->prepare( 'SELECT wc_product_id FROM %i WHERE id = %d FOR UPDATE', $this->table( Tables::DESIGNER_PRODUCTS ), $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; a locking read.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the designer product.' );
		}

		if ( 0 !== (int) $others || null !== $shop ) {
			return false;
		}

		$versions = $wpdb->delete( $this->table( Tables::DESIGNER_VERSIONS ), array( 'design_product_id' => $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
		$product  = $wpdb->delete( $this->table( Tables::DESIGNER_PRODUCTS ), array( 'id' => $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( false === $versions || 1 !== $product ) {
			throw new DatabaseException( 'Could not delete the designer product.' );
		}

		return true;
	}

	/**
	 * The stored columns of draft fields.
	 *
	 * @param array<string, mixed> $draft Draft fields.
	 * @return array<string, mixed>
	 * @throws DatabaseException When the JSON cannot be encoded.
	 */
	private static function version_columns( array $draft ): array {
		$json = array();

		foreach ( array( 'colors', 'sizes', 'sides', 'design' ) as $key ) {
			$encoded = wp_json_encode( $draft[ $key ] ?? array() );

			if ( false === $encoded ) {
				throw new DatabaseException( 'Could not encode the design.' );
			}

			$json[ $key ] = $encoded;
		}

		return array_merge(
			$json,
			array(
				'base_version'  => (int) ( $draft['base_version'] ?? 1 ),
				'title'         => (string) ( $draft['title'] ?? '' ),
				'description'   => (string) ( $draft['description'] ?? '' ),
				'profit_kind'   => (string) ( $draft['profit_kind'] ?? 'fixed' ),
				'profit_value'  => (string) ( $draft['profit_value'] ?? '0' ),
				'quoted_price'  => $draft['quoted_price'] ?? null,
				// The mockup the creator chose as the product's image (ADR-096).
				'primary_image' => $draft['primary_image'] ?? null,
				// Phase 81: the values of the third choice the creator ticked; NULL for all.
				'extras'        => is_array( $draft['extras'] ?? null ) ? (string) wp_json_encode( array_values( $draft['extras'] ) ) : null,
			)
		);
	}

	/**
	 * The newest version of a designer product in a status, or null.
	 *
	 * @param int    $product_id Designer product.
	 * @param string $status     Status.
	 * @param bool   $lock       Read FOR UPDATE (inside a transaction).
	 * @return array<string, mixed>|null
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	private function version_in( int $product_id, string $status, bool $lock ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::VERSION_COLUMNS . ' FROM %i WHERE design_product_id = %d AND status = %s ORDER BY number DESC LIMIT 1' . ( $lock ? ' FOR UPDATE' : '' ), $this->table( Tables::DESIGNER_VERSIONS ), $product_id, $status ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the design.' );
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Full table name.
	 *
	 * @param string $table Table constant.
	 */
	private function table( string $table ): string {
		return Tables::name( $this->wpdb, $table );
	}
}
