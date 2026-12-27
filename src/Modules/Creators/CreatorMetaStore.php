<?php
/**
 * Creator meta storage.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\Creators;

use InvalidArgumentException;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Tables;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * `merchboard_creatormeta` through WordPress' metadata API (meta type
 * `merchboard_creator`, docs/DATABASE.md), so WordPress' meta cache works.
 * Only whitelisted keys can be read or written; one value per key.
 */
final class CreatorMetaStore {

	/**
	 * Meta type (object column `merchboard_creator_id`).
	 */
	public const META_TYPE = 'merchboard_creator';

	/**
	 * Master data for settlement documents (ADR-062 K09): legal name,
	 * address and CVR/SE number, as one array. Written by PayoutSettings only;
	 * never part of the creator's own profile.
	 */
	public const BILLING_DETAILS = 'billing_details';

	/**
	 * Master data waiting for confirmation, from the first version of phase 42
	 * (ADR-104, dropped the same day): only removed now.
	 */
	public const BILLING_SUBMISSION = 'billing_submission';

	/**
	 * When and by whom the master data were last confirmed (ADR-104):
	 * `{ at, by }`. Written by BillingDetailsReview and PayoutSettings only.
	 */
	public const BILLING_CONFIRMED = 'billing_confirmed';

	/**
	 * A private person's CPR number, encrypted with PayoutCipher (ADR-104):
	 * `{ ciphertext, key_id }`. Written by BillingDetailsReview only; copied into
	 * each payout's encrypted details and never shown to the creator.
	 */
	public const BILLING_CPR = 'billing_cpr';

	/**
	 * The amounts available for payout at the last daily check (phase 29,
	 * ADR-079): `{ amounts: { currency: units } }`, also for a creator without
	 * a balance yet. Written by the WooCommerce module's
	 * BalanceReadyNotices only.
	 */
	public const BALANCE_NOTIFIED = 'balance_notified';

	/**
	 * The creator's own limits of uploaded alert sounds (phase 25, step
	 * 25.9.2): `{ max_bytes?: int, max_seconds?: int }`, each instead of the
	 * site-wide limit. Written by the Alerts module's CreatorSoundLimits only.
	 */
	public const ALERT_SOUND_LIMITS = 'alert_sound_limits';

	/**
	 * The creator's own saved overlay designs (phase 25, after step 25.9.5):
	 * a list of `{ id, name, settings (JSON), saved_at }`. Written by the Alerts
	 * module's CreatorDesigns only.
	 */
	public const ALERT_DESIGNS = 'alert_designs';

	/**
	 * The creator's access to the alert API (step 25.12.4, ADR-073):
	 * `{ keys: bool, webhooks: bool }`; none means no access. Written by the
	 * Alerts module's AlertApiAccess and migration 28 only.
	 */
	public const ALERT_API_ACCESS = 'alert_api_access';

	/**
	 * Where the creator is shown on the front page (phase 35, ADR-097):
	 * `creator` or `community`, chosen at sign-up and changed by an
	 * administrator at go-live. Written on the category when go-live makes it;
	 * not read afterwards.
	 */
	public const FRONT_GROUP = 'front_group';

	/**
	 * The creator's discount for Twitch subscribers (phase 43, ADR-106 pkt.
	 * 3): on/off, percent per tier, whether gifted subs count and which
	 * products. Written by the creator through `/me` only.
	 */
	public const TWITCH_SUB_DISCOUNT = 'twitch_sub_discount';

	/**
	 * The creator's Twitch gifting (phase 44, ADR-107 pkt. 2): on/off, pause,
	 * window and language. Written by the creator through `/me` and paused
	 * or resumed from the chat.
	 */
	public const TWITCH_GIFTING = 'twitch_gifting';

	/**
	 * The creator's Twitch Extension panel (phase 49, ADR-112): on/off and
	 * the chosen products in order. Written by the creator through `/me`.
	 */
	public const TWITCH_EXTENSION = 'twitch_extension';

	/**
	 * The creator's merch ad overlay (phase 50, ADR-113): design, products,
	 * pill, timing, animations, the overlay id and the background-free
	 * images. Written by the creator through `/me`.
	 */
	public const MERCH_AD = 'merch_ad';

	/**
	 * The creator's !merch chat command (phase 50, ADR-113): on/off, the text
	 * and the cooldown. Written by the creator through `/me`.
	 */
	public const MERCH_COMMAND = 'merch_command';

	/**
	 * The creator's thank-you note on the packing slip (phase 58): on/off and
	 * the text. Written by the creator through `/me`.
	 */
	public const THANK_YOU_NOTE = 'thank_you_note';

	/**
	 * Set while an administrator has taken the creator off the website (phase
	 * 92, ADR-156): `{ at, note }`, UTC time and the note to the creator.
	 * Written by GoLiveRequests only.
	 */
	public const OFFLINE = 'offline';

	/**
	 * Whitelisted meta keys.
	 */
	private const KEYS = array( self::BILLING_DETAILS, self::BILLING_SUBMISSION, self::BILLING_CONFIRMED, self::BILLING_CPR, self::BALANCE_NOTIFIED, self::ALERT_SOUND_LIMITS, self::ALERT_DESIGNS, self::ALERT_API_ACCESS, self::FRONT_GROUP, self::TWITCH_SUB_DISCOUNT, self::TWITCH_GIFTING, self::TWITCH_EXTENSION, self::MERCH_AD, self::MERCH_COMMAND, self::THANK_YOU_NOTE, self::OFFLINE );

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database object.
	 */
	public function __construct( private wpdb $wpdb ) {
		self::register_table( $wpdb );
	}

	/**
	 * Tells the metadata API where the table is (`$wpdb->merchboard_creatormeta`).
	 *
	 * @param wpdb $wpdb WordPress database object.
	 */
	public static function register_table( wpdb $wpdb ): void {
		// wpdb allows (and WordPress itself uses) table-name properties for meta types.
		$wpdb->__set( Tables::CREATOR_META, Tables::name( $wpdb, Tables::CREATOR_META ) );
	}

	/**
	 * A meta value, or null when not set.
	 *
	 * @param int    $creator_id Creator id.
	 * @param string $key        Whitelisted key.
	 */
	public function get( int $creator_id, string $key ): mixed {
		self::assert_key( $key );

		$values = get_metadata( self::META_TYPE, $creator_id, $key, false );

		return is_array( $values ) && array() !== $values ? $values[0] : null;
	}

	/**
	 * Stores a value; an empty value ('' or empty array) deletes the key.
	 *
	 * @param int    $creator_id Creator id.
	 * @param string $key        Whitelisted key.
	 * @param mixed  $value      Value.
	 * @throws DatabaseException When the value could not be stored.
	 */
	public function set( int $creator_id, string $key, mixed $value ): void {
		self::assert_key( $key );

		if ( '' === $value || array() === $value ) {
			delete_metadata( self::META_TYPE, $creator_id, $key );
			$this->assert_stored( $creator_id, $key, null );
			return;
		}

		// The metadata API unslashes its input; slash so backslashes survive.
		update_metadata( self::META_TYPE, $creator_id, $key, wp_slash( $value ) );
		$this->assert_stored( $creator_id, $key, $value );
	}

	/**
	 * The creators that have a value for the key, in ascending id order (at
	 * most 500).
	 *
	 * @param string $key Whitelisted key.
	 * @return list<int>
	 * @throws DatabaseException When the read fails.
	 */
	public function creator_ids_with( string $key ): array {
		self::assert_key( $key );
		$wpdb   = $this->wpdb;
		$column = self::META_TYPE . '_id';
		$ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE meta_key = %s ORDER BY %i ASC LIMIT 500', $column, Tables::name( $wpdb, Tables::CREATOR_META ), $key, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_query_meta_key -- A custom meta table; read for a short admin list.

		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read creator meta.' );
		}

		return array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) );
	}

	/**
	 * Deletes every whitelisted value of a creator (its deletion, phase 27,
	 * ADR-076).
	 *
	 * @param int $creator_id Creator id.
	 * @return int How many values were deleted.
	 * @throws DatabaseException When a value is still there afterwards.
	 */
	public function delete_all( int $creator_id ): int {
		$deleted = 0;

		foreach ( self::KEYS as $key ) {
			if ( null === $this->get( $creator_id, $key ) ) {
				continue;
			}

			delete_metadata( self::META_TYPE, $creator_id, $key );
			$this->assert_stored( $creator_id, $key, null );
			++$deleted;
		}

		return $deleted;
	}

	/**
	 * Verifies a write by reading it back from the database (update_metadata()
	 * returns false both for failures and for unchanged values).
	 *
	 * @param int    $creator_id Creator id.
	 * @param string $key        Key.
	 * @param mixed  $expected   Expected value, null for "not set".
	 * @throws DatabaseException When the stored value differs.
	 */
	private function assert_stored( int $creator_id, string $key, mixed $expected ): void {
		wp_cache_delete( $creator_id, self::META_TYPE . '_meta' );

		if ( $this->get( $creator_id, $key ) !== $expected ) {
			throw new DatabaseException( 'Could not save creator profile.' );
		}
	}

	/**
	 * Only whitelisted keys.
	 *
	 * @param string $key Key.
	 * @throws InvalidArgumentException For any other key.
	 */
	private static function assert_key( string $key ): void {
		if ( ! in_array( $key, self::KEYS, true ) ) {
			throw new InvalidArgumentException( 'Unknown creator meta key.' );
		}
	}
}
