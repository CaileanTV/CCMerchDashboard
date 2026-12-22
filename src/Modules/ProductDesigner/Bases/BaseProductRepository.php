<?php
/**
 * Storage of base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

use InvalidArgumentException;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiScenes;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * `merchboard_designer_bases` (ADR-080 pkt. 2). Writes only through
 * BaseProductService, which checks the capability and audits.
 */
class BaseProductRepository {

	/**
	 * A Printify camera's name, e.g. `front` or `context-1` (ADR-122).
	 */
	public const CAMERA = '/^[a-z0-9_-]{1,40}$/D';

	/**
	 * The key of a Prodigi scene's shape (phase 63): `sku|print area|scene`,
	 * the scene empty for Prodigi's default.
	 */
	public const PRODIGI_MASK = '/^[A-Za-z0-9._~-]{1,120}\|[A-Za-z0-9._ -]{1,80}\|[A-Za-z_]{0,40}$/D';

	/**
	 * A scene Prodigi refused for an SKU on a print area (step 79.4,
	 * ADR-140): `sku|print area|scene`. The keys of 78.4 (`sku|scene`)
	 * no longer match and go at the next write.
	 */
	public const PRODIGI_REFUSED = '/^[A-Za-z0-9._~-]{1,120}\|[A-Za-z0-9._ -]{1,80}\|[A-Za-z_]{1,40}$/D';

	/**
	 * The sheets of the blank product's Prodigi photos (the owner on stg,
	 * 2026-12-13): white by default, as Prodigi drew a transparent one
	 * black on a notebook; transparent by choice.
	 */
	public const SHEET_WHITE = 'white';

	public const SHEET_CLEAR = 'clear';

	/**
	 * Who may start designs on a base product (phase 80, ADR-142): every
	 * creator (as before), none, or the chosen creators. What a creator
	 * already made on it is not touched.
	 */
	public const ACCESS_ALL = 'all';

	public const ACCESS_NONE = 'none';

	public const ACCESS_CHOSEN = 'chosen';

	/**
	 * The print area that gave an SKU's mockups of a side (step 79.4): the
	 * key `sku|side's print area`.
	 */
	public const PRODIGI_AREA_KEY = '/^[A-Za-z0-9._~-]{1,120}\|[A-Za-z0-9._ -]{1,80}$/D';

	/**
	 * A print area's name.
	 */
	private const AREA = '/^[A-Za-z0-9._ -]{1,80}$/D';

	/**
	 * Most print areas that worked kept per base product.
	 */
	private const MAX_AREAS = 2000;

	/**
	 * Most import warnings kept per base product (step 79.5, ADR-141).
	 */
	private const MAX_WARNINGS = 200;

	/**
	 * How often a change of the provider data is tried when another writer
	 * changed it in between (step 79.4, ADR-140).
	 */
	private const CHANGE_TRIES = 5;

	/**
	 * A Prodigi SKU.
	 */
	private const SKU = '/^[A-Za-z0-9._~-]{1,120}$/D';

	/**
	 * Most refused scenes kept per base product.
	 */
	private const MAX_REFUSED = 500;

	/**
	 * A shape's file: a PNG in the designer's folder.
	 */
	private const MASK_FILE = '/^[a-f0-9]{32}\.png$/D';

	private const COLUMNS = 'id, status, source, name, description, base_price, currency, category_id, colors, sizes, views, version, extra_side_price, creator_note, size_prices, small_side_price, background_color, tag_ids, default_color, default_size, catalog_image, blank_images, provider_photos, weight_grams, extra_choice';

	/**
	 * The integer columns; every other column is a string or NULL.
	 *
	 * @var list<string>
	 */
	private const INTEGERS = array( 'category_id', 'version', 'background_color', 'created_by', 'updated_by' );

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb Database.
	 */
	public function __construct( private wpdb $wpdb ) {
	}

	/**
	 * Every base product, by name.
	 *
	 * @return list<BaseProduct>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function all(): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i ORDER BY name, id', $this->table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the base products.' );
		}

		return array_map( self::hydrate( ... ), $rows );
	}

	/**
	 * A base product by id.
	 *
	 * @param int $id Id.
	 * @throws DatabaseException When it cannot be read.
	 * @phpstan-impure Reads the database.
	 */
	public function find( int $id ): ?BaseProduct {
		if ( $id < 1 ) {
			return null;
		}

		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the base product.' );
		}

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Stores a new base product.
	 *
	 * @param BaseProduct $base Base product without id.
	 * @return int The new id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function insert( BaseProduct $base ): int {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$user = get_current_user_id();
		$done = $this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The designer's own table.
			$this->table(),
			array_merge(
				self::columns( $base ),
				array(
					'created_at' => $now,
					'created_by' => $user > 0 ? $user : null,
					'updated_at' => $now,
					'updated_by' => $user > 0 ? $user : null,
				)
			),
			self::formats( array_keys( self::columns( $base ) ), array( 'created_at', 'created_by', 'updated_at', 'updated_by' ) )
		);

		if ( 1 !== $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the base product.' );
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Changes a base product.
	 *
	 * @param int         $id   Id.
	 * @param BaseProduct $base New values (with the version to store).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function update( int $id, BaseProduct $base ): void {
		$user = get_current_user_id();
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array_merge(
				self::columns( $base ),
				array(
					'updated_at' => gmdate( 'Y-m-d H:i:s' ),
					'updated_by' => $user > 0 ? $user : null,
				)
			),
			array( 'id' => $id ),
			self::formats( array_keys( self::columns( $base ) ), array( 'updated_at', 'updated_by' ) ),
			array( '%d' )
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not change the base product.' );
		}
	}

	/**
	 * Deletes a base product.
	 *
	 * @param int $id Id.
	 * @throws DatabaseException When it cannot be deleted.
	 */
	public function delete( int $id ): void {
		$done = $this->wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not delete the base product.' );
		}
	}

	/**
	 * Sets the administrator's catalog image of a base product (phase 65).
	 * Only this method writes the column, so a base product rebuilt from its
	 * values elsewhere never drops the image.
	 *
	 * @param int $id    Id.
	 * @param int $asset Asset id; 0 for none.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_catalog_image( int $id, int $asset ): void {
		$user = get_current_user_id();
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array(
				'catalog_image' => max( 0, $asset ),
				'updated_at'    => gmdate( 'Y-m-d H:i:s' ),
				'updated_by'    => $user > 0 ? $user : null,
			),
			array( 'id' => $id ),
			array( '%d', '%s', '%d' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not change the catalog image of the base product.' );
		}
	}

	/**
	 * Sets the shipping weight of a base product (phase 71). Only this method
	 * writes the column, so a base product rebuilt from its values elsewhere
	 * never drops the weight.
	 *
	 * @param int      $id    Id.
	 * @param int|null $grams Grams; null for none.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_weight( int $id, ?int $grams ): void {
		$wpdb = $this->wpdb;
		// wpdb writes a null value as NULL.
		$done = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array( 'weight_grams' => $grams ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not change the weight of the base product.' );
		}
	}

	/**
	 * Sets the third choice of a base product (phase 81, ADR-143). Only this
	 * method writes the column, so a base product rebuilt from its values
	 * elsewhere never drops the choice.
	 *
	 * @param int            $id    Id.
	 * @param BaseExtra|null $extra The choice; null for none.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_extra( int $id, ?BaseExtra $extra ): void {
		$wpdb = $this->wpdb;
		// wpdb writes a null value as NULL.
		$done = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array( 'extra_choice' => null === $extra ? null : (string) wp_json_encode( $extra->to_array() ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not change the extra choice of the base product.' );
		}
	}

	/**
	 * Gives a base product a weight only while it has none, so a weight the
	 * administrator saved meanwhile is kept (review 2.13.0).
	 *
	 * @param int $id    Id.
	 * @param int $grams Grams.
	 * @return bool Whether it got the weight.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_weight_if_missing( int $id, int $grams ): bool {
		$wpdb = $this->wpdb;
		$sql  = $wpdb->prepare( 'UPDATE %i SET weight_grams = %d WHERE id = %d AND weight_grams IS NULL', $this->table(), $grams, $id );
		$done = is_string( $sql ) ? $wpdb->query( $sql ) : false; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the designer's own table.

		if ( false === $done || '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not change the weight of the base product.' );
		}

		return 1 === (int) $done;
	}

	/**
	 * Who may start designs on a base product (phase 80, ADR-142): its mode
	 * and the chosen creators, kept also while the mode is not `chosen`, so
	 * switching back restores them.
	 *
	 * @param int $id Base product.
	 * @return array{mode: string, creators: list<int>}
	 * @throws DatabaseException When it cannot be read.
	 */
	public function access( int $id ): array {
		$wpdb     = $this->wpdb;
		$mode     = $wpdb->get_var( $wpdb->prepare( 'SELECT creator_access FROM %i WHERE id = %d', $this->table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
		$creators = $wpdb->get_col( $wpdb->prepare( 'SELECT creator_id FROM %i WHERE base_id = %d ORDER BY creator_id', $this->creators_table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the creator access of the base product.' );
		}

		return array(
			'mode'     => self::access_mode( $mode ),
			'creators' => array_map( 'intval', $creators ),
		);
	}

	/**
	 * Every base product's access mode and number of chosen creators, by id.
	 *
	 * @return array<int, array{mode: string, chosen: int}>
	 * @throws DatabaseException When it cannot be read.
	 */
	public function accesses(): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT b.id, b.creator_access, COUNT(c.creator_id) AS chosen FROM %i b LEFT JOIN %i c ON c.base_id = b.id GROUP BY b.id, b.creator_access', $this->table(), $this->creators_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the creator access of the base products.' );
		}

		$found = array();

		foreach ( $rows as $row ) {
			$found[ (int) $row['id'] ] = array(
				'mode'   => self::access_mode( $row['creator_access'] ?? null ),
				'chosen' => (int) $row['chosen'],
			);
		}

		return $found;
	}

	/**
	 * The ids of the base products a creator may start designs on, whatever
	 * their status: every one open to all, and the chosen ones the creator
	 * is chosen for.
	 *
	 * @param int $creator_id Creator.
	 * @return array<int, true>
	 * @throws DatabaseException When it cannot be read.
	 */
	public function open_to( int $creator_id ): array {
		$wpdb = $this->wpdb;
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT b.id FROM %i b LEFT JOIN %i c ON c.base_id = b.id AND c.creator_id = %d WHERE b.creator_access = %s OR ( b.creator_access = %s AND c.creator_id IS NOT NULL )', $this->table(), $this->creators_table(), $creator_id, self::ACCESS_ALL, self::ACCESS_CHOSEN ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the base products open to the creator.' );
		}

		return array_fill_keys( array_map( 'intval', $ids ), true );
	}

	/**
	 * Whether a creator may start designs on a base product.
	 *
	 * @param int $id         Base product.
	 * @param int $creator_id Creator.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function open_for( int $id, int $creator_id ): bool {
		return isset( $this->open_to( $creator_id )[ $id ] );
	}

	/**
	 * Stores who may start designs on a base product: the mode and the
	 * chosen creators (replaced). Run inside a transaction.
	 *
	 * @phpstan-param list<int> $creators
	 *
	 * @param int    $id       Base product.
	 * @param string $mode     ACCESS_ALL, ACCESS_NONE or ACCESS_CHOSEN.
	 * @param int[]  $creators Chosen creators.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_access( int $id, string $mode, array $creators ): void {
		$wpdb = $this->wpdb;

		$wpdb->update( $this->table(), array( 'creator_access' => self::access_mode( $mode ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
		$wpdb->delete( $this->creators_table(), array( 'base_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		foreach ( array_unique( $creators ) as $creator_id ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The designer's own table.
				$this->creators_table(),
				array(
					'base_id'    => $id,
					'creator_id' => $creator_id,
				),
				array( '%d', '%d' )
			);
		}

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the creator access of the base product.' );
		}
	}

	/**
	 * A stored access mode; anything else is open to all.
	 *
	 * @param mixed $mode Stored value.
	 */
	private static function access_mode( mixed $mode ): string {
		return in_array( $mode, array( self::ACCESS_NONE, self::ACCESS_CHOSEN ), true ) ? (string) $mode : self::ACCESS_ALL;
	}

	/**
	 * The colours, sizes and ticked values of the third choice of each
	 * version in the shop on a base product (phase 81 review: a new choice
	 * may not take a product past the most variants).
	 *
	 * @param int $id Base product.
	 * @return list<array{colors: string, sizes: string, extras: string|null}>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function shop_choices( int $id ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT v.colors, v.sizes, v.extras FROM %i p INNER JOIN %i v ON v.id = p.live_version_id WHERE p.base_id = %d AND p.status NOT IN ( %s, %s )', Tables::name( $wpdb, Tables::DESIGNER_PRODUCTS ), Tables::name( $wpdb, Tables::DESIGNER_VERSIONS ), $id, 'deleted', 'purged' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own tables.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the designs of the base product.' );
		}

		return array_map(
			static fn( array $row ): array => array(
				'colors' => (string) ( $row['colors'] ?? '[]' ),
				'sizes'  => (string) ( $row['sizes'] ?? '[]' ),
				'extras' => is_string( $row['extras'] ?? null ) ? $row['extras'] : null,
			),
			$rows
		);
	}

	/**
	 * The table of the creators chosen for base products.
	 */
	private function creators_table(): string {
		return Tables::name( $this->wpdb, Tables::DESIGNER_BASE_CREATORS );
	}

	/**
	 * Base products without a weight that are not retired, by id (phase 71).
	 *
	 * @param int $after Only ids above this one.
	 * @param int $limit The most to return.
	 * @return list<BaseProduct>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function without_weight( int $after, int $limit ): array {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE weight_grams IS NULL AND status <> %s AND id > %d ORDER BY id LIMIT %d', $this->table(), BaseProduct::RETIRED, $after, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Constant columns; the designer's own table.

		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			throw new DatabaseException( 'Could not read the base products without a weight.' );
		}

		return array_map( self::hydrate( ... ), $rows );
	}

	/**
	 * The pre-made pictures of a base product's blank product, read for a
	 * change: the row stays locked until the transaction ends (phase 65).
	 *
	 * @param int $id Id.
	 * @return array<string, array{asset: int, version: int, stamp: string}>
	 * @throws DatabaseException When it cannot be read.
	 */
	public function locked_blank_images( int $id ): array {
		$wpdb = $this->wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT blank_images FROM %i WHERE id = %d FOR UPDATE', $this->table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table, locked for the change.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the blank images of the base product.' );
		}

		return self::blank_map( $json );
	}

	/**
	 * Stores the pre-made pictures of a base product's blank product (phase 65).
	 * Only this method writes the column.
	 *
	 * @param int                                                           $id     Id.
	 * @param array<string, array{asset: int, version: int, stamp: string}> $images By key.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_blank_images( int $id, array $images ): void {
		$json = array() === $images ? null : wp_json_encode( $images );

		if ( false === $json ) {
			throw new DatabaseException( 'Could not encode the blank images of the base product.' );
		}

		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array( 'blank_images' => $json ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the blank images of the base product.' );
		}
	}

	/**
	 * The provider's photos of a base product's blank product and their job,
	 * read for a change: the row stays locked until the transaction ends
	 * (phase 65).
	 *
	 * @param int $id Id.
	 * @return array<string, mixed> Empty without a job yet.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function locked_provider_photos( int $id ): array {
		$wpdb = $this->wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT provider_photos FROM %i WHERE id = %d FOR UPDATE', $this->table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table, locked for the change.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the provider photos of the base product.' );
		}

		return self::photos_map( $json );
	}

	/**
	 * Stores the provider's photos of a base product's blank product and
	 * their job (phase 65). Only this method writes the column.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $photos The state.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_provider_photos( int $id, array $photos ): void {
		$json = array() === $photos ? null : wp_json_encode( $photos );

		if ( false === $json ) {
			throw new DatabaseException( 'Could not encode the provider photos of the base product.' );
		}

		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array( 'provider_photos' => $json ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the provider photos of the base product.' );
		}
	}

	/**
	 * The provider's photos of a row and their job; empty without one.
	 *
	 * @param mixed $json Stored JSON or null.
	 * @return array<string, mixed>
	 */
	private static function photos_map( mixed $json ): array {
		$decoded = is_string( $json ) ? json_decode( $json, true ) : null;

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * The pre-made pictures of a row: valid entries only.
	 *
	 * @param mixed $json Stored JSON or null.
	 * @return array<string, array{asset: int, version: int, stamp: string}>
	 */
	private static function blank_map( mixed $json ): array {
		$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
		$images  = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $key => $entry ) {
			if ( is_string( $key ) && is_array( $entry ) && is_int( $entry['asset'] ?? null ) && $entry['asset'] > 0 && is_int( $entry['version'] ?? null ) ) {
				$images[ $key ] = array(
					'asset'   => $entry['asset'],
					'version' => $entry['version'],
					'stamp'   => is_string( $entry['stamp'] ?? null ) ? $entry['stamp'] : '',
				);
			}
		}

		return $images;
	}

	/**
	 * Marks a base product as imported from a provider (step 30.12).
	 *
	 * @param int    $id       Id.
	 * @param string $source   `printful` or `gelato`.
	 * @param string $ref      The provider's product (Printful) or template (Gelato).
	 * @param string $template JSON: `placements` (the provider's placement by
	 *                         side key), `variants` (the provider's variant by
	 *                         colour key and size) and `slots` (the image of
	 *                         each side among a variant's images); before the
	 *                         catalog import (review 30.15) only the placements.
	 *                         It adds `photos` (the mockup styles chosen, in
	 *                         their default order); a flat product adds `flat`,
	 *                         `techniques` (by side key) and `options` (the
	 *                         provider's product options).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_provider( int $id, string $source, string $ref, string $template ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array(
				'source'            => $source,
				'provider_ref'      => $ref,
				'provider_template' => $template,
			),
			array( 'id' => $id )
		);

		if ( false === $done ) {
			throw new DatabaseException( 'Could not store the provider of the base product.' );
		}
	}

	/**
	 * The provider data of a base product: source, product or template, the
	 * provider's placement by side key, its variant by colour key and size,
	 * and the image of each side (empty for one imported before review
	 * 30.15), the mockup styles the administrator chose (`photos`), the
	 * stitch colours a creator can choose (`stitches`), what a flat product
	 * adds and, from a Gelato template, the attribute names (`axes`) and each
	 * variant's catalog product (`uids`, by colour key and size; ADR-115)
	 * and the positions of a format side's environment photos among its
	 * render's images (`scenes`, ADR-117) and whether creators can share one
	 * design among a poster's formats (`share_formats`, ADR-118; on unless
	 * the administrator turned it off), and from a Gelato template a thumbnail
	 * of each of its images by position (`gelato_thumbs`, asset ids) and the
	 * positions the administrator chose for mockups (`gelato_photos`; null
	 * for all, ADR-119), and from Printify a thumbnail of each camera by its
	 * name (`printify_thumbs`) and the names chosen for mockups
	 * (`printify_photos`; null for all, ADR-122) and a drawing of each view
	 * of a print around the product (`printify_drawings`, step 57.19) and
	 * whether its photos are made per model, the order of cameras for a
	 * model's photo and every camera its models were seen with
	 * (`printify_models`, `printify_main`, `printify_cameras`; phase 82), and
	 * Prodigi's scenes chosen for mockups (`prodigi_scenes`; null for
	 * Prodigi's default, step 62.4), each phone model's shape and why one
	 * has none, and the sides of shapes merged into a model side with the
	 * print size and link their designs had (`model_shapes`,
	 * `model_shape_notes`, `merged_sides`; phase 84); null for an own
	 * base product.
	 *
	 * @param int $id Id.
	 * @return array{source: string, ref: string, placements: array<string, string>, variants: array<string, array<string, string>>, slots: array<string, string>, flat: bool, photos: list<string>, stitches: list<string>, techniques: array<string, string>, options: array<mixed>, axes: array<string, string>, uids: array<string, array<string, string>>, scenes: array<string, list<int>>, share_formats: bool, gelato_thumbs: array<string, int>, gelato_photos: list<int>|null, printify_thumbs: array<string, int>, printify_photos: list<string>|null, printify_drawings: array<string, int>, printify_models: bool, printify_main: list<string>, printify_cameras: list<string>, printify_templates: array<string, int>, printify_template_misses: array{files: list<string>, sizes: list<string>}, model_shapes: array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>, source: string, approved: bool, at: int}>, model_shape_notes: array<string, string>, merged_sides: array<string, array{width: int, height: int, link: string, keys: list<string>, prints: array<string, array{0: int, 1: int}>, version: int}>, model_wrap: bool|null, podbase: array{type: string, sheet: string, skus: array<string, string>}|null, podbase_gone: list<string>, model_scenes: array<string, list<array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}>>, prodigi_scenes: list<string>|null, prodigi_masks: array<string, string>, prodigi_available: list<string>|null, prodigi_refused: list<string>, prodigi_removed: array<string, string>, prodigi_warnings: list<array{code: string, name: string, width_mm: int, height_mm: int, sizes: list<string>}>, sku_regions: array<string, list<string>>, prodigi_regions: list<string>, prodigi_region_mode: string, prodigi_sku_on: list<string>, prodigi_sku_off: list<string>, prodigi_hung: list<string>, prodigi_sheet: string, prodigi_areas: array<string, string>, prodigi_fulfillment: array{at: int, rows: list<array{place: string, sku: string, country: string, lab: string, error: string}>}|null}|null
	 * @throws DatabaseException When it cannot be read.
	 */
	public function provider( int $id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT source, provider_ref, provider_template FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the provider of the base product.' );
		}

		if ( ! is_array( $row ) || 'own' === $row['source'] || ! is_string( $row['provider_ref'] ) || '' === $row['provider_ref'] ) {
			return null;
		}

		$decoded = json_decode( (string) $row['provider_template'], true );
		$decoded = is_array( $decoded ) ? $decoded : array();
		// Before review 30.15 the column held only the placements.
		$current  = is_array( $decoded['placements'] ?? null );
		$variants = array();

		foreach ( $current && is_array( $decoded['variants'] ?? null ) ? $decoded['variants'] : array() as $color => $sizes ) {
			foreach ( is_array( $sizes ) ? $sizes : array() as $size => $variant ) {
				if ( is_scalar( $variant ) ) {
					$variants[ (string) $color ][ (string) $size ] = (string) $variant;
				}
			}
		}

		// Before the administrator chose them, a flat product had one style per side.
		$photos = $current && is_array( $decoded['photos'] ?? $decoded['styles'] ?? null ) ? ( $decoded['photos'] ?? $decoded['styles'] ) : array();

		return array(
			'source'                   => (string) $row['source'],
			'ref'                      => $row['provider_ref'],
			'placements'               => self::strings( $current ? $decoded['placements'] : $decoded ),
			'variants'                 => $variants,
			'slots'                    => self::strings( $current && is_array( $decoded['slots'] ?? null ) ? $decoded['slots'] : array() ),
			'flat'                     => $current && true === ( $decoded['flat'] ?? false ),
			'photos'                   => array_values( array_unique( array_diff( self::strings( $photos ), array( '0', '' ) ) ) ),
			'stitches'                 => array_values( self::strings( $current && is_array( $decoded['stitches'] ?? null ) ? $decoded['stitches'] : array() ) ),
			'techniques'               => self::strings( $current && is_array( $decoded['techniques'] ?? null ) ? $decoded['techniques'] : array() ),
			'options'                  => $current && is_array( $decoded['options'] ?? null ) ? $decoded['options'] : array(),
			// The attribute names of a Gelato template's axes (ADR-115), e.g. "Orientation" and "Size".
			'axes'                     => array_filter( self::strings( $current && is_array( $decoded['axes'] ?? null ) ? $decoded['axes'] : array() ), static fn( string $name ): bool => '' !== $name ),
			'uids'                     => self::nested( $current && is_array( $decoded['uids'] ?? null ) ? $decoded['uids'] : array() ),
			'scenes'                   => self::positions( $current && is_array( $decoded['scenes'] ?? null ) ? $decoded['scenes'] : array() ),
			'share_formats'            => ! ( $current && false === ( $decoded['share_formats'] ?? true ) ),
			'gelato_thumbs'            => array_filter( array_map( static fn( mixed $id ): int => is_int( $id ) ? $id : 0, $current && is_array( $decoded['gelato_thumbs'] ?? null ) ? $decoded['gelato_thumbs'] : array() ) ),
			'gelato_photos'            => $current && is_array( $decoded['gelato_photos'] ?? null ) ? array_values( array_unique( array_filter( $decoded['gelato_photos'], static fn( mixed $n ): bool => is_int( $n ) && $n >= 0 && $n < 100 ) ) ) : null,
			'printify_thumbs'          => self::camera_thumbs( $current && is_array( $decoded['printify_thumbs'] ?? null ) ? $decoded['printify_thumbs'] : array() ),
			'printify_photos'          => $current && is_array( $decoded['printify_photos'] ?? null ) ? array_values( array_unique( array_filter( $decoded['printify_photos'], static fn( mixed $name ): bool => is_string( $name ) && 1 === preg_match( self::CAMERA, $name ) ) ) ) : null,
			'printify_drawings'        => self::camera_thumbs( $current && is_array( $decoded['printify_drawings'] ?? null ) ? $decoded['printify_drawings'] : array() ),
			// Phase 82 (ADR-144): photos per model, the order of cameras for each model's photo, and the cameras seen.
			'printify_models'          => $current && true === ( $decoded['printify_models'] ?? false ),
			'printify_main'            => self::camera_names( $current && is_array( $decoded['printify_main'] ?? null ) ? $decoded['printify_main'] : array(), PrintifyModels::MAX_ORDER ),
			'printify_cameras'         => self::camera_names( $current && is_array( $decoded['printify_cameras'] ?? null ) ? $decoded['printify_cameras'] : array(), 60 ),
			// Phase 83 (ADR-145): Printify's template of each size (a phone model), and what its ZIP did not match.
			'printify_templates'       => self::size_assets( $current && is_array( $decoded['printify_templates'] ?? null ) ? $decoded['printify_templates'] : array() ),
			'printify_template_misses' => array(
				'files' => array_values( array_slice( array_filter( $current && is_array( $decoded['printify_template_misses']['files'] ?? null ) ? $decoded['printify_template_misses']['files'] : array(), 'is_string' ), 0, 300 ) ),
				'sizes' => array_values( array_slice( array_filter( $current && is_array( $decoded['printify_template_misses']['sizes'] ?? null ) ? $decoded['printify_template_misses']['sizes'] : array(), 'is_string' ), 0, 1000 ) ),
			),
			// Phase 84 (ADR-146): each model's shape, why a model has none, and the shape sides merged into a model side.
			'model_shapes'             => ModelShapes::map( $current && is_array( $decoded['model_shapes'] ?? null ) ? $decoded['model_shapes'] : array() ),
			'model_shape_notes'        => ModelShapes::notes( $current ? $decoded : null ),
			'merged_sides'             => self::merged( $current && is_array( $decoded['merged_sides'] ?? null ) ? $decoded['merged_sides'] : array() ),
			// Whether the print wraps around the case's edges; null to tell by the product's name and description.
			'model_wrap'               => $current && is_bool( $decoded['model_wrap'] ?? null ) ? $decoded['model_wrap'] : null,
			// Step 85.3 (ADR-147): a Podbase product's type, its sheet's product name and each model's SKU (wp-admin only).
			'podbase'                  => self::podbase( $current ? ( $decoded['podbase'] ?? null ) : null ),
			// The variants Podbase no longer had at the last check: switched off, never deleted.
			'podbase_gone'             => self::sku_list( $current && is_array( $decoded['podbase_gone'] ?? null ) ? $decoded['podbase_gone'] : array() ),
			// Step 85.5 (ADR-149): each model's scenes from the scene pack, the front first.
			'model_scenes'             => PodbaseScenes::map( $current ? ( $decoded['model_scenes'] ?? null ) : null ),
			// Prodigi's scenes the administrator chose (step 62.4); null for Prodigi's default.
			'prodigi_scenes'           => $current && is_array( $decoded['prodigi_scenes'] ?? null ) ? self::scene_names( $decoded['prodigi_scenes'] ) : null,
			// The shape of each Prodigi scene (phase 63): a file, or '' for a scene without a backdrop.
			'prodigi_masks'            => self::masks( $current && is_array( $decoded['prodigi_masks'] ?? null ) ? $decoded['prodigi_masks'] : array() ),
			// Step 78.4: the scenes Prodigi made of the blank product (null until its photos were made), and those it refused per SKU (`SKU|scene`).
			'prodigi_available'        => $current && is_array( $decoded['prodigi_available'] ?? null ) ? self::scene_names( $decoded['prodigi_available'] ) : null,
			'prodigi_refused'          => $current && is_array( $decoded['prodigi_refused'] ?? null ) ? array_values( array_unique( array_filter( $decoded['prodigi_refused'], static fn( mixed $key ): bool => is_string( $key ) && 1 === preg_match( self::PRODIGI_REFUSED, $key ) ) ) ) : array(),
			// Step 79.2 (ADR-138): Prodigi's variants the import left out, why by SKU.
			'prodigi_removed'          => self::removed( $current && is_array( $decoded['prodigi_removed'] ?? null ) ? $decoded['prodigi_removed'] : array() ),
			// Step 79.5 (ADR-141): what else the import left out (sides, too large print areas, groups of sizes, a cut list).
			'prodigi_warnings'         => self::warnings( $current && is_array( $decoded['prodigi_warnings'] ?? null ) ? $decoded['prodigi_warnings'] : array() ),
			// ADR-139: where each SKU is made (Prodigi's codes); empty before 2.16.
			'sku_regions'              => self::sku_regions( $current && is_array( $decoded['sku_regions'] ?? null ) ? $decoded['sku_regions'] : array() ),
			// Step 79.3 (ADR-139): the base product's own choice of places, in order, and its mode; empty for the settings' default.
			'prodigi_regions'          => self::codes( $current && is_array( $decoded['prodigi_regions'] ?? null ) ? $decoded['prodigi_regions'] : array() ),
			'prodigi_region_mode'      => $current && is_string( $decoded['prodigi_region_mode'] ?? null ) && in_array( $decoded['prodigi_region_mode'], array( 'only', 'prefer' ), true ) ? $decoded['prodigi_region_mode'] : '',
			// Step 79.3a: SKUs the administrator switched on or off by hand, whatever the places say.
			'prodigi_sku_on'           => self::sku_list( $current && is_array( $decoded['prodigi_sku_on'] ?? null ) ? $decoded['prodigi_sku_on'] : array() ),
			'prodigi_sku_off'          => self::sku_list( $current && is_array( $decoded['prodigi_sku_off'] ?? null ) ? $decoded['prodigi_sku_off'] : array() ),
			// The stg test 2026-12-12: SKUs Prodigi finished no mockup of (every graph notebook), passed over for photos and mockups.
			'prodigi_hung'             => self::sku_list( $current && is_array( $decoded['prodigi_hung'] ?? null ) ? $decoded['prodigi_hung'] : array() ),
			// The owner on stg, 2026-12-13: the sheet of the blank product's photos, white (the default) or transparent.
			'prodigi_sheet'            => $current && self::SHEET_CLEAR === ( $decoded['prodigi_sheet'] ?? null ) ? self::SHEET_CLEAR : self::SHEET_WHITE,
			// Step 79.4 (ADR-140): the print area that gave an SKU's mockups of a side, tried first next time.
			'prodigi_areas'            => self::areas( $current && is_array( $decoded['prodigi_areas'] ?? null ) ? $decoded['prodigi_areas'] : array() ),
			// Where Prodigi would make one SKU per place for a customer in Denmark (a quote, no order); null until checked.
			'prodigi_fulfillment'      => self::fulfillment( $current ? ( $decoded['prodigi_fulfillment'] ?? null ) : null ),
		);
	}

	/**
	 * Two-letter codes, once each, in order.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return list<string>
	 */
	private static function codes( array $value ): array {
		return array_values( array_unique( array_filter( $value, static fn( mixed $code ): bool => is_string( $code ) && 1 === preg_match( '/^[A-Z]{2}$/D', $code ) ) ) );
	}

	/**
	 * Print areas that worked, by `sku|side's print area`.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, string>
	 */
	private static function areas( array $value ): array {
		$areas = array();

		foreach ( $value as $key => $area ) {
			if ( 1 === preg_match( self::PRODIGI_AREA_KEY, (string) $key ) && is_string( $area ) && 1 === preg_match( self::AREA, $area ) ) {
				$areas[ (string) $key ] = $area;
			}
		}

		return $areas;
	}

	/**
	 * A Podbase product's data (step 85.3), or null.
	 *
	 * @param mixed $value Decoded JSON.
	 * @return array{type: string, sheet: string, skus: array<string, string>}|null
	 */
	private static function podbase( mixed $value ): ?array {
		if ( ! is_array( $value ) || ! in_array( $value['type'] ?? null, array( 'full', 'cutout' ), true ) ) {
			return null;
		}

		return array(
			'type'  => (string) $value['type'],
			'sheet' => is_string( $value['sheet'] ?? null ) ? mb_substr( $value['sheet'], 0, 191 ) : '',
			'skus'  => is_array( $value['skus'] ?? null ) ? self::strings( $value['skus'] ) : array(),
		);
	}

	/**
	 * SKUs, once each, in order.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return list<string>
	 */
	private static function sku_list( array $value ): array {
		return array_values( array_unique( array_filter( $value, static fn( mixed $sku ): bool => is_string( $sku ) && '' !== $sku && strlen( $sku ) <= 100 ) ) );
	}

	/**
	 * The stored check of where Prodigi makes a product for Denmark.
	 *
	 * @param mixed $value Decoded JSON.
	 * @return array{at: int, rows: list<array{place: string, sku: string, country: string, lab: string, error: string}>}|null
	 */
	private static function fulfillment( mixed $value ): ?array {
		if ( ! is_array( $value ) || ! is_int( $value['at'] ?? null ) || ! is_array( $value['rows'] ?? null ) ) {
			return null;
		}

		$rows = array();
		$text = static fn( mixed $row, string $key, int $max ): string => is_array( $row ) && is_string( $row[ $key ] ?? null ) ? mb_substr( $row[ $key ], 0, $max ) : '';

		foreach ( $value['rows'] as $row ) {
			$rows[] = array(
				'place'   => $text( $row, 'place', 2 ),
				'sku'     => $text( $row, 'sku', 120 ),
				'country' => $text( $row, 'country', 2 ),
				'lab'     => $text( $row, 'lab', 40 ),
				'error'   => $text( $row, 'error', 300 ),
			);
		}

		return array(
			'at'   => $value['at'],
			'rows' => $rows,
		);
	}

	/**
	 * Prodigi's variants left out, why by SKU (step 79.2).
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, string>
	 */
	private static function removed( array $value ): array {
		$removed = array();

		foreach ( $value as $sku => $why ) {
			if ( is_string( $why ) && 1 === preg_match( '/^[a-z_]{1,20}$/D', $why ) && 1 === preg_match( self::SKU, (string) $sku ) ) {
				$removed[ (string) $sku ] = $why;
			}
		}

		return $removed;
	}

	/**
	 * What an import left out (step 79.5, ADR-141): a code, a name, a print
	 * size in mm and the sizes it would have covered; at most MAX_WARNINGS.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return list<array{code: string, name: string, width_mm: int, height_mm: int, sizes: list<string>}>
	 */
	private static function warnings( array $value ): array {
		$warnings = array();

		foreach ( $value as $one ) {
			if ( ! is_array( $one ) || ! is_string( $one['code'] ?? null ) || 1 !== preg_match( '/^[a-z_]{1,20}$/D', $one['code'] ) ) {
				continue;
			}

			$warnings[] = array(
				'code'      => $one['code'],
				'name'      => is_string( $one['name'] ?? null ) ? mb_substr( sanitize_text_field( $one['name'] ), 0, 120 ) : '',
				'width_mm'  => is_int( $one['width_mm'] ?? null ) ? max( 0, min( 100000, $one['width_mm'] ) ) : 0,
				'height_mm' => is_int( $one['height_mm'] ?? null ) ? max( 0, min( 100000, $one['height_mm'] ) ) : 0,
				'sizes'     => array_values( array_slice( array_map( static fn( string $size ): string => mb_substr( $size, 0, 60 ), array_filter( is_array( $one['sizes'] ?? null ) ? $one['sizes'] : array(), 'is_string' ) ), 0, BaseProduct::MAX_SIZES ) ),
			);

			if ( count( $warnings ) >= self::MAX_WARNINGS ) {
				break;
			}
		}

		return $warnings;
	}

	/**
	 * Where each SKU is made (ADR-139): two-letter codes by SKU.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, list<string>>
	 */
	private static function sku_regions( array $value ): array {
		$regions = array();

		foreach ( $value as $sku => $codes ) {
			if ( is_array( $codes ) && 1 === preg_match( self::SKU, (string) $sku ) ) {
				$regions[ (string) $sku ] = array_values( array_unique( array_filter( $codes, static fn( mixed $code ): bool => is_string( $code ) && 1 === preg_match( '/^[A-Z]{2}$/D', $code ) ) ) );
			}
		}

		return $regions;
	}

	/**
	 * Prodigi's scene names, valid and once each.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return list<string>
	 */
	private static function scene_names( array $value ): array {
		return array_values( array_unique( array_filter( $value, static fn( mixed $name ): bool => is_string( $name ) && 1 === preg_match( ProdigiScenes::NAME, $name ) ) ) );
	}

	/**
	 * Prodigi's shapes by key (phase 63): a PNG's name, or ''.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, string>
	 */
	private static function masks( array $value ): array {
		$masks = array();

		foreach ( $value as $key => $file ) {
			if ( is_string( $file ) && 1 === preg_match( self::PRODIGI_MASK, (string) $key ) && ( '' === $file || 1 === preg_match( self::MASK_FILE, $file ) ) ) {
				$masks[ (string) $key ] = $file;
			}
		}

		return $masks;
	}

	/**
	 * Keeps the shape of a Prodigi scene (phase 63) unless one is kept
	 * already (another task made it meanwhile).
	 *
	 * @param int         $id    Id.
	 * @param string      $key   `sku|print area|scene`.
	 * @param string      $file  The shape's file, or '' for none.
	 * @param string|null $stale A kept file that is lost and may be replaced.
	 * @return bool Whether it was kept.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function add_prodigi_mask( int $id, string $key, string $file, ?string $stale = null ): bool {
		if ( 1 !== preg_match( self::PRODIGI_MASK, $key ) || ( '' !== $file && 1 !== preg_match( self::MASK_FILE, $file ) ) ) {
			return false;
		}

		if ( null === $this->provider( $id ) ) {
			return false;
		}

		// Step 79.4: checked and changed in one write, so two tasks never both keep one.
		return $this->change_template(
			$id,
			static function ( array $decoded ) use ( $key, $file, $stale ): ?array {
				$masks = self::masks( is_array( $decoded['prodigi_masks'] ?? null ) ? $decoded['prodigi_masks'] : array() );

				if ( array_key_exists( $key, $masks ) && ( null === $stale || $masks[ $key ] !== $stale ) ) {
					return null;
				}

				$masks[ $key ]            = $file;
				$decoded['prodigi_masks'] = $masks;

				return $decoded;
			}
		);
	}

	/**
	 * Forgets every shape of Prodigi's scenes (phase 63); the files are the caller's.
	 *
	 * @param int $id Id.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function clear_prodigi_masks( int $id ): void {
		$this->set_template_field( $id, 'prodigi_masks', array() );
	}

	/**
	 * Camera names, once each, in order, at most a number.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @param int          $max   At most.
	 * @return list<string>
	 */
	private static function camera_names( array $value, int $max ): array {
		return array_slice( array_values( array_unique( array_filter( $value, static fn( mixed $name ): bool => is_string( $name ) && 1 === preg_match( self::CAMERA, $name ) ) ) ), 0, $max );
	}

	/**
	 * An asset by size (phase 83: Printify's templates): positive ids under sizes of at most 60 characters.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, int>
	 */
	private static function size_assets( array $value ): array {
		$assets = array();

		foreach ( $value as $size => $asset ) {
			if ( is_int( $asset ) && $asset > 0 && '' !== (string) $size && mb_strlen( (string) $size ) <= 60 ) {
				$assets[ (string) $size ] = $asset;
			}
		}

		return $assets;
	}

	/**
	 * Printify's thumbnails by camera name (ADR-122): asset id by name.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, int>
	 */
	private static function camera_thumbs( array $value ): array {
		$thumbs = array();

		foreach ( $value as $name => $asset ) {
			if ( is_int( $asset ) && $asset > 0 && 1 === preg_match( self::CAMERA, (string) $name ) ) {
				$thumbs[ (string) $name ] = $asset;
			}
		}

		return $thumbs;
	}

	/**
	 * Image positions by side key: whole numbers from 0, each list without repeats.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, list<int>>
	 */
	private static function positions( array $value ): array {
		$positions = array();

		foreach ( $value as $side => $list ) {
			$list = is_array( $list ) ? array_values( array_unique( array_filter( $list, static fn( mixed $n ): bool => is_int( $n ) && $n >= 0 && $n < 100 ) ) ) : array();

			if ( array() !== $list ) {
				$positions[ (string) $side ] = $list;
			}
		}

		return $positions;
	}

	/**
	 * Stores the positions of a Gelato template's images the administrator chose for mockups (ADR-119).
	 *
	 * @phpstan-param list<int> $positions
	 *
	 * @param int   $id        Id.
	 * @param int[] $positions Positions.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_gelato_photos( int $id, array $positions ): void {
		$this->set_template_field( $id, 'gelato_photos', $positions );
	}

	/**
	 * Stores the names of Printify's cameras the administrator chose for mockups (ADR-122).
	 *
	 * @phpstan-param list<string> $names
	 *
	 * @param int      $id    Id.
	 * @param string[] $names Camera names.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_printify_photos( int $id, array $names ): void {
		$this->set_template_field( $id, 'printify_photos', $names );
	}

	/**
	 * Stores whether a Printify base product's photos are made per model and
	 * the order of cameras for a model's photo (phase 82, ADR-144).
	 *
	 * @phpstan-param list<string> $order
	 *
	 * @param int      $id    Id.
	 * @param bool     $on    Per model.
	 * @param string[] $order Camera names in order.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_printify_models( int $id, bool $on, array $order ): void {
		$this->set_template_fields(
			$id,
			array(
				'printify_models' => $on,
				'printify_main'   => $order,
			)
		);
	}

	/**
	 * Stores Printify's template of each size of a base product and what the
	 * ZIP did not match (phase 83, ADR-145).
	 *
	 * @param int                                             $id        Id.
	 * @param array<string, int>                              $templates Asset by size.
	 * @param array{files: list<string>, sizes: list<string>} $misses    Files without a size and sizes without a template.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_printify_templates( int $id, array $templates, array $misses ): void {
		$this->set_template_fields(
			$id,
			array(
				'printify_templates'       => (object) $templates,
				'printify_template_misses' => $misses,
			)
		);
	}

	/**
	 * The shape sides merged into a model side (phase 84): the print size
	 * and link their designs had, by the model side's key.
	 *
	 * @param array<mixed> $value Decoded JSON.
	 * @return array<string, array{width: int, height: int, link: string, keys: list<string>, prints: array<string, array{0: int, 1: int}>, version: int}>
	 */
	private static function merged( array $value ): array {
		$merged = array();

		foreach ( $value as $side => $from ) {
			$width  = is_array( $from ) ? ( $from['width'] ?? null ) : null;
			$height = is_array( $from ) ? ( $from['height'] ?? null ) : null;
			$link   = is_array( $from ) ? ( $from['link'] ?? null ) : null;
			$keys   = is_array( $from ) && is_array( $from['keys'] ?? null ) ? array_values( array_filter( $from['keys'], 'is_string' ) ) : array();
			$prints = array();

			foreach ( is_array( $from ) && is_array( $from['prints'] ?? null ) ? $from['prints'] : array() as $key => $print ) {
				if ( in_array( (string) $key, $keys, true ) && is_array( $print ) && is_int( $print[0] ?? null ) && is_int( $print[1] ?? null ) && $print[0] > 0 && $print[1] > 0 ) {
					$prints[ (string) $key ] = array( $print[0], $print[1] );
				}
			}

			if ( is_int( $width ) && is_int( $height ) && $width > 0 && $height > 0 && is_string( $link ) && 1 === preg_match( '/^[a-z0-9][a-z0-9-]{0,31}$/', (string) $side ) ) {
				$merged[ (string) $side ] = array(
					'width'   => $width,
					'height'  => $height,
					'link'    => mb_substr( $link, 0, 80 ),
					// The merged sides' keys and the base product's version after the merge: older drafts are moved.
					'keys'    => array_slice( $keys, 0, 60 ),
					// Each merged side's print size: a side's own design was drawn at it.
					'prints'  => array_slice( $prints, 0, 60, true ),
					'version' => is_int( $from['version'] ?? null ) ? $from['version'] : 1,
				);
			}
		}

		return $merged;
	}

	/**
	 * Changes a base product's shapes of models and the notes of why some
	 * have none in one compare-and-set (phase 84): a job and the
	 * administrator never undo each other's sizes.
	 *
	 * @phpstan-param callable(array<string, array<string, mixed>>, array<string, string>): (array{0: array<string, array<string, mixed>>, 1: array<string, string>}|null) $change
	 *
	 * @param int      $id     Id.
	 * @param callable $change The new shapes and notes from the stored ones; null for no change.
	 * @return bool Whether they changed.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function change_model_shapes( int $id, callable $change ): bool {
		return $this->change_template(
			$id,
			static function ( array $decoded ) use ( $change ): ?array {
				$changed = $change( ModelShapes::map( is_array( $decoded['model_shapes'] ?? null ) ? $decoded['model_shapes'] : array() ), ModelShapes::notes( $decoded ) );

				if ( null === $changed ) {
					return null;
				}

				return array_merge(
					$decoded,
					array(
						'model_shapes'      => (object) $changed[0],
						'model_shape_notes' => (object) $changed[1],
					)
				);
			}
		);
	}

	/**
	 * Stores the shape sides merged into model sides (phase 84).
	 *
	 * @param int                                                                                                                                         $id     Id.
	 * @param array<string, array{width: int, height: int, link: string, keys: list<string>, prints: array<string, array{0: int, 1: int}>, version: int}> $merged By the model side's key.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_merged_sides( int $id, array $merged ): void {
		$this->set_template_fields( $id, array( 'merged_sides' => (object) $merged ) );
	}

	/**
	 * Adds the cameras a Printify base product's models were seen with
	 * (phase 82): the administrator chooses among them.
	 *
	 * @phpstan-param list<string> $names
	 *
	 * @param int      $id    Id.
	 * @param string[] $names Camera names.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function add_printify_cameras( int $id, array $names ): void {
		$this->change_template(
			$id,
			static function ( array $decoded ) use ( $names ): ?array {
				$before = is_array( $decoded['printify_cameras'] ?? null ) ? array_values( array_filter( $decoded['printify_cameras'], 'is_string' ) ) : array();
				$after  = array_values( array_unique( array_merge( $before, $names ) ) );
				sort( $after );

				return $after === $before ? null : array_merge( $decoded, array( 'printify_cameras' => array_slice( $after, 0, 60 ) ) );
			}
		);
	}

	/**
	 * Stores Prodigi's scenes the administrator chose for mockups (step 62.4).
	 *
	 * @phpstan-param list<string> $scenes
	 *
	 * @param int      $id     Id.
	 * @param string[] $scenes Scene names.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_prodigi_scenes( int $id, array $scenes ): void {
		$this->set_template_field( $id, 'prodigi_scenes', $scenes );
	}

	/**
	 * Stores the scenes Prodigi made of the blank product (step 78.4).
	 *
	 * @phpstan-param list<string> $scenes
	 *
	 * @param int      $id     Id.
	 * @param string[] $scenes Scene names.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_prodigi_available( int $id, array $scenes ): void {
		$this->set_template_field( $id, 'prodigi_available', $scenes );
	}

	/**
	 * Adds scenes Prodigi refused for an SKU (step 78.4), `sku|print
	 * area|scene` each (step 79.4); the newest MAX_REFUSED are kept, and the
	 * keys of 78.4 (`sku|scene`) go.
	 *
	 * @phpstan-param list<string> $keys
	 *
	 * @param int      $id   Id.
	 * @param string[] $keys Refused scenes.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function add_prodigi_refused( int $id, array $keys ): void {
		$keys = array_filter( $keys, static fn( string $key ): bool => 1 === preg_match( self::PRODIGI_REFUSED, $key ) );

		if ( array() === $keys ) {
			return;
		}

		$this->change_template(
			$id,
			static function ( array $decoded ) use ( $keys ): ?array {
				$known = array_values( array_filter( is_array( $decoded['prodigi_refused'] ?? null ) ? $decoded['prodigi_refused'] : array(), static fn( mixed $key ): bool => is_string( $key ) && 1 === preg_match( self::PRODIGI_REFUSED, $key ) ) );
				$all   = array_slice( array_values( array_unique( array_merge( $known, $keys ) ) ), -self::MAX_REFUSED );

				if ( ( $decoded['prodigi_refused'] ?? null ) === $all ) {
					return null;
				}

				$decoded['prodigi_refused'] = $all;

				return $decoded;
			}
		);
	}

	/**
	 * Stores the sheet of the blank product's Prodigi photos: SHEET_WHITE or
	 * SHEET_CLEAR (anything else is white).
	 *
	 * @param int    $id    Id.
	 * @param string $sheet The sheet.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_prodigi_sheet( int $id, string $sheet ): void {
		$this->set_template_fields( $id, array( 'prodigi_sheet' => self::SHEET_CLEAR === $sheet ? self::SHEET_CLEAR : self::SHEET_WHITE ) );
	}

	/**
	 * Adds SKUs Prodigi finished no mockup of (the stg test 2026-12-12: every
	 * graph notebook stayed `processing`); photos and mockups pass them over.
	 * The newest MAX_REFUSED are kept.
	 *
	 * @phpstan-param list<string> $skus
	 *
	 * @param int      $id   Id.
	 * @param string[] $skus SKUs.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function add_prodigi_hung( int $id, array $skus ): void {
		$skus = self::sku_list( $skus );

		if ( array() === $skus ) {
			return;
		}

		$this->change_template(
			$id,
			static function ( array $decoded ) use ( $skus ): ?array {
				$known = self::sku_list( is_array( $decoded['prodigi_hung'] ?? null ) ? $decoded['prodigi_hung'] : array() );
				$all   = array_slice( array_values( array_unique( array_merge( $known, $skus ) ) ), -self::MAX_REFUSED );

				if ( ( $decoded['prodigi_hung'] ?? null ) === $all ) {
					return null;
				}

				$decoded['prodigi_hung'] = $all;

				return $decoded;
			}
		);
	}

	/**
	 * Keeps the print areas that gave an SKU's mockups of a side (step 79.4,
	 * ADR-140), by `sku|side's print area`; tried first next time.
	 *
	 * @param int                   $id    Id.
	 * @param array<string, string> $areas Print area by key.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function add_prodigi_areas( int $id, array $areas ): void {
		$areas = self::areas( $areas );

		if ( array() === $areas ) {
			return;
		}

		$this->change_template(
			$id,
			static function ( array $decoded ) use ( $areas ): ?array {
				$known = self::areas( is_array( $decoded['prodigi_areas'] ?? null ) ? $decoded['prodigi_areas'] : array() );
				$all   = array_slice( array_merge( $known, $areas ), -self::MAX_AREAS, null, true );

				if ( $all === $known ) {
					return null;
				}

				$decoded['prodigi_areas'] = $all;

				return $decoded;
			}
		);
	}

	/**
	 * Stores whether creators can share one design among a poster's formats (ADR-118).
	 *
	 * @param int  $id Id.
	 * @param bool $on Whether they can.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_share_formats( int $id, bool $on ): void {
		$this->set_template_field( $id, 'share_formats', $on );
	}

	/**
	 * Stores whether a base product's print wraps around the case's edges
	 * (phase 84); null to tell by its name and description.
	 *
	 * @param int       $id   Id.
	 * @param bool|null $wrap Whether it wraps.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_model_wrap( int $id, ?bool $wrap ): void {
		$this->set_template_fields( $id, array( 'model_wrap' => $wrap ) );
	}

	/**
	 * Stores the variants of a Podbase base product that Podbase no longer
	 * has (step 85.3, ADR-147).
	 *
	 * @phpstan-param list<string> $gone
	 *
	 * @param int      $id   Id.
	 * @param string[] $gone Variant ids.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_podbase_gone( int $id, array $gone ): void {
		$this->set_template_fields( $id, array( 'podbase_gone' => $gone ) );
	}

	/**
	 * Stores a Podbase base product's scenes per model (step 85.5).
	 *
	 * @param int                                                                                                          $id     Id.
	 * @param array<string, list<array{asset: int, scene: array<string, mixed>, name: string, rank: int, fallback: bool}>> $scenes PodbaseScenes::map().
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_model_scenes( int $id, array $scenes ): void {
		$this->set_template_fields( $id, array( 'model_scenes' => (object) $scenes ) );
	}

	/**
	 * Stores the order of a base product's photos.
	 *
	 * @phpstan-param list<string> $photos
	 *
	 * @param int      $id     Id.
	 * @param string[] $photos Mockup styles, first the main image.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_photos( int $id, array $photos ): void {
		$this->set_template_field( $id, 'photos', $photos );
	}

	/**
	 * Stores the stitch colours of a base product.
	 *
	 * @phpstan-param list<string> $stitches
	 *
	 * @param int      $id       Id.
	 * @param string[] $stitches Stitch colours, the default first.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_stitches( int $id, array $stitches ): void {
		$this->set_template_field( $id, 'stitches', $stitches );
	}

	/**
	 * Changes one field of a base product's provider data.
	 *
	 * @phpstan-param list<string>|list<int>|array<string, string>|bool $value
	 *
	 * @param int                 $id    Id.
	 * @param string              $field Field.
	 * @param string[]|int[]|bool $value Value.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	private function set_template_field( int $id, string $field, array|bool $value ): void {
		$this->set_template_fields( $id, array( $field => $value ) );
	}

	/**
	 * Stores a base product's own choice of where Prodigi's variants may be
	 * made, in order, and the mode (step 79.3, ADR-139).
	 *
	 * @phpstan-param list<string> $regions
	 *
	 * @param int      $id      Id.
	 * @param string[] $regions Places, in order.
	 * @param string   $mode    `only` or `prefer`.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_prodigi_regions( int $id, array $regions, string $mode ): void {
		$this->set_template_fields(
			$id,
			array(
				'prodigi_regions'     => $regions,
				'prodigi_region_mode' => $mode,
			)
		);
	}

	/**
	 * Stores the SKUs the administrator switched on or off by hand (step
	 * 79.3a); two empty lists follow the production location again.
	 *
	 * @phpstan-param list<string> $on
	 * @phpstan-param list<string> $off
	 *
	 * @param int      $id  Id.
	 * @param string[] $on  Switched on, whatever the places say.
	 * @param string[] $off Switched off.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_prodigi_skus( int $id, array $on, array $off ): void {
		$this->set_template_fields(
			$id,
			array(
				'prodigi_sku_on'  => $on,
				'prodigi_sku_off' => $off,
			)
		);
	}

	/**
	 * Stores where Prodigi would make one SKU per place for Denmark (step
	 * 79.3): the time of the check and a row per place.
	 *
	 * @phpstan-param list<array{place: string, sku: string, country: string, lab: string, error: string}> $rows
	 *
	 * @param int               $id   Id.
	 * @param array<int, mixed> $rows The rows.
	 * @param int               $at   When it was checked.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function set_prodigi_fulfillment( int $id, array $rows, int $at ): void {
		$this->set_template_fields(
			$id,
			array(
				'prodigi_fulfillment' => array(
					'at'   => $at,
					'rows' => $rows,
				),
			)
		);
	}

	/**
	 * Changes fields of a base product's provider data at once.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $fields Value by field.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	private function set_template_fields( int $id, array $fields ): void {
		$this->change_template(
			$id,
			static function ( array $decoded ) use ( $fields ): array {
				if ( array_key_exists( 'photos', $fields ) ) {
					unset( $decoded['styles'] );
				}

				return array_merge( $decoded, $fields );
			}
		);
	}

	/**
	 * Reads, changes and writes a base product's provider data as one
	 * compare-and-set (step 79.4, ADR-140): the row is only written while it
	 * still holds what was read; when another job changed it in between, it
	 * is read and changed again, at most CHANGE_TRIES times.
	 *
	 * @phpstan-param callable(array<mixed>): (array<mixed>|null) $change
	 *
	 * @param int      $id     Id.
	 * @param callable $change The new data from the stored data; null for no change.
	 * @return bool Whether it changed.
	 * @throws DatabaseException When it cannot be read or stored, or kept changing.
	 */
	private function change_template( int $id, callable $change ): bool {
		$wpdb = $this->wpdb;

		for ( $try = 0; $try < self::CHANGE_TRIES; $try++ ) {
			$template = $wpdb->get_var( $wpdb->prepare( 'SELECT provider_template FROM %i WHERE id = %d', $this->table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; read live.
			$decoded  = is_string( $template ) ? json_decode( $template, true ) : null;

			if ( '' !== $wpdb->last_error || ! is_string( $template ) || ! is_array( $decoded ) ) {
				throw new DatabaseException( 'Could not read the provider of the base product.' );
			}

			$changed = $change( $decoded );
			$json    = null === $changed ? $template : (string) wp_json_encode( $changed );

			if ( $json === $template ) {
				return false;
			}

			$done = $wpdb->update( $this->table(), array( 'provider_template' => $json ), array( 'id' => $id, 'provider_template' => $template ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The designer's own table; written only while it holds what was read.

			if ( false === $done ) {
				throw new DatabaseException( 'Could not store the provider of the base product.' );
			}

			if ( $done > 0 ) {
				return true;
			}
		}

		throw new DatabaseException( 'The provider of the base product kept changing; the change was not stored.', array( 'base_id' => $id ) );
	}

	/**
	 * Stores the state of a base product's catalog import (review 30.15).
	 *
	 * @param int         $id    Id.
	 * @param string      $state `none`, `running`, `ready` or `failed`.
	 * @param string|null $data  JSON: the import's progress, or null.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_import( int $id, string $state, ?string $data ): void {
		$done = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table.
			$this->table(),
			array(
				'import_state' => $state,
				'import_data'  => $data,
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $done || '' !== $this->wpdb->last_error ) {
			throw new DatabaseException( 'Could not store the import of the base product.' );
		}
	}

	/**
	 * The state and progress of a base product's catalog import; null when
	 * the base product does not exist.
	 *
	 * @param int $id Id.
	 * @return array{state: string, data: array<string, mixed>}|null
	 * @throws DatabaseException When it cannot be read.
	 */
	public function import( int $id ): ?array {
		$wpdb = $this->wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT import_state, import_data FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; read live by the import job.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read the import of the base product.' );
		}

		if ( ! is_array( $row ) ) {
			return null;
		}

		$data = json_decode( (string) ( $row['import_data'] ?? '' ), true );

		return array(
			'state' => is_string( $row['import_state'] ?? null ) ? $row['import_state'] : 'none',
			'data'  => is_array( $data ) ? $data : array(),
		);
	}

	/**
	 * The string values of a map, by string key.
	 *
	 * @param array<mixed> $map Map.
	 * @return array<string, string>
	 */
	private static function strings( array $map ): array {
		$strings = array();

		foreach ( $map as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$strings[ (string) $key ] = (string) $value;
			}
		}

		return $strings;
	}

	/**
	 * A map of maps of scalars as strings.
	 *
	 * @param array<mixed> $map Map.
	 * @return array<string, array<string, string>>
	 */
	private static function nested( array $map ): array {
		$nested = array();

		foreach ( $map as $key => $inner ) {
			if ( is_array( $inner ) ) {
				$nested[ (string) $key ] = self::strings( $inner );
			}
		}

		return $nested;
	}

	/**
	 * How many designer products use a base product.
	 *
	 * @param int $id Id.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function products( int $id ): int {
		$wpdb  = $this->wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE base_id = %d', Tables::name( $wpdb, Tables::DESIGNER_PRODUCTS ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The designer's own table; counted live.

		if ( '' !== $wpdb->last_error || ! is_numeric( $count ) ) {
			throw new DatabaseException( 'Could not count the base product\'s designs.' );
		}

		return (int) $count;
	}

	/**
	 * The stored columns.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, int|string|null>
	 * @throws DatabaseException When the JSON cannot be encoded.
	 */
	private static function columns( BaseProduct $base ): array {
		$colors = wp_json_encode( $base->colors );
		$sizes  = wp_json_encode( $base->sizes );
		$views  = wp_json_encode( array_map( static fn( BaseView $view ): array => $view->to_array(), $base->views ) );

		if ( false === $colors || false === $sizes || false === $views ) {
			throw new DatabaseException( 'Could not encode the base product.' );
		}

		return array(
			'status'           => $base->status,
			'source'           => $base->source,
			'name'             => $base->name,
			'description'      => $base->description,
			'base_price'       => SalesAmount::format( $base->base_units ),
			'currency'         => $base->currency,
			'category_id'      => $base->category_id,
			'colors'           => $colors,
			'sizes'            => $sizes,
			'views'            => $views,
			'version'          => $base->version,
			'extra_side_price' => SalesAmount::format( $base->extra_side_units ),
			'creator_note'     => $base->note,
			'size_prices'      => array() === $base->size_prices ? null : (string) wp_json_encode( array_map( array( SalesAmount::class, 'format' ), $base->size_prices ) ),
			'small_side_price' => SalesAmount::format( $base->small_side_units ),
			'background_color' => $base->background_color ? 1 : 0,
			'tag_ids'          => array() === $base->tag_ids ? null : (string) wp_json_encode( $base->tag_ids ),
			'default_color'    => $base->default_color,
			'default_size'     => $base->default_size,
		);
	}

	/**
	 * The formats of a row's columns, by name and in their order, so a new
	 * column never shifts the formats of the others (review 33.2: `updated_at`
	 * was written as a number after migration 44).
	 *
	 * @param string[] $columns The base product's columns.
	 * @param string[] $more    The columns after them.
	 * @phpstan-param list<string> $columns
	 * @phpstan-param list<string> $more
	 * @return list<string>
	 */
	private static function formats( array $columns, array $more ): array {
		return array_map( static fn( string $column ): string => in_array( $column, self::INTEGERS, true ) ? '%d' : '%s', array_merge( $columns, $more ) );
	}

	/**
	 * The product tags of a row (ADR-100).
	 *
	 * @param mixed $json Stored JSON or null.
	 * @return list<int>
	 */
	private static function tag_ids( mixed $json ): array {
		$decoded = is_string( $json ) ? json_decode( $json, true ) : null;

		return array_values( array_filter( array_map( static fn( mixed $id ): int => is_numeric( $id ) ? (int) $id : 0, is_array( $decoded ) ? $decoded : array() ), static fn( int $id ): bool => $id > 0 ) );
	}

	/**
	 * The prices per size of a row in units.
	 *
	 * @param mixed $json Stored JSON or null.
	 * @return array<string, int>
	 */
	private static function size_prices( mixed $json ): array {
		$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
		$units   = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $size => $price ) {
			$units[ (string) $size ] = SalesAmount::parse( (string) $price );
		}

		return $units;
	}

	/**
	 * A base product from a row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws DatabaseException When the row is invalid.
	 */
	private static function hydrate( array $row ): BaseProduct {
		$colors = json_decode( (string) ( $row['colors'] ?? '' ), true );
		$sizes  = json_decode( (string) ( $row['sizes'] ?? '' ), true );
		$views  = json_decode( (string) ( $row['views'] ?? '' ), true );

		if ( ! is_array( $colors ) || ! is_array( $sizes ) || ! is_array( $views ) ) {
			throw new DatabaseException( 'Invalid base product row.' );
		}

		try {
			return new BaseProduct(
				is_numeric( $row['id'] ?? null ) ? (int) $row['id'] : 0,
				(string) ( $row['status'] ?? '' ),
				(string) ( $row['source'] ?? '' ),
				(string) ( $row['name'] ?? '' ),
				(string) ( $row['description'] ?? '' ),
				SalesAmount::parse( (string) ( $row['base_price'] ?? '' ) ),
				(string) ( $row['currency'] ?? '' ),
				is_numeric( $row['category_id'] ?? null ) ? (int) $row['category_id'] : null,
				array_values(
					array_map(
						static fn( mixed $color ): array => array(
							'key'  => is_array( $color ) && is_string( $color['key'] ?? null ) ? $color['key'] : '',
							'name' => is_array( $color ) && is_string( $color['name'] ?? null ) ? $color['name'] : '',
							'hex'  => is_array( $color ) && is_string( $color['hex'] ?? null ) ? $color['hex'] : '',
						),
						$colors
					)
				),
				array_values( array_map( static fn( mixed $size ): string => is_string( $size ) ? $size : '', $sizes ) ),
				array_values( array_map( BaseView::from_array( ... ), $views ) ),
				is_numeric( $row['version'] ?? null ) ? (int) $row['version'] : 0,
				SalesAmount::parse( (string) ( $row['extra_side_price'] ?? '0' ) ),
				(string) ( $row['creator_note'] ?? '' ),
				self::size_prices( $row['size_prices'] ?? null ),
				SalesAmount::parse( (string) ( $row['small_side_price'] ?? '0' ) ),
				1 === (int) ( $row['background_color'] ?? 0 ),
				self::tag_ids( $row['tag_ids'] ?? null ),
				(string) ( $row['default_color'] ?? '' ),
				(string) ( $row['default_size'] ?? '' ),
				is_numeric( $row['catalog_image'] ?? null ) ? (int) $row['catalog_image'] : 0,
				self::blank_map( $row['blank_images'] ?? null ),
				self::photos_map( $row['provider_photos'] ?? null ),
				is_numeric( $row['weight_grams'] ?? null ) && (int) $row['weight_grams'] > 0 ? (int) $row['weight_grams'] : null,
				// Phase 81: a stored choice that no longer fits the sizes keeps what still does.
				BaseExtra::from_array( is_string( $row['extra_choice'] ?? null ) ? json_decode( $row['extra_choice'], true ) : null )?->within( array_values( array_map( static fn( mixed $size ): string => is_string( $size ) ? $size : '', $sizes ) ) )
			);
		} catch ( InvalidArgumentException ) {
			throw new DatabaseException( 'Invalid base product row.' );
		}
	}

	/**
	 * Full table name.
	 */
	private function table(): string {
		return Tables::name( $this->wpdb, Tables::DESIGNER_BASES );
	}
}
