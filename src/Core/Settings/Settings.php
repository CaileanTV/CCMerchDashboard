<?php
/**
 * Plugin settings.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Core\Settings;

use MerchBoard\Core\Database\DatabaseException;

defined( 'ABSPATH' ) || exit;

/**
 * The single option `merchboard_settings` (one autoloaded array,
 * docs/DATABASE.md). Every value is read through sanitize(), so a forged or
 * corrupted option can never produce an unexpected value.
 *
 * Only change settings through SettingsService (authorization and audit);
 * this class performs no authorization.
 */
final class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'merchboard_settings';

	/**
	 * Whether a settings operation is active.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * Exact database value used by this operation; null means no option yet.
	 *
	 * @var string|null
	 */
	private static ?string $snapshot = null;

	/**
	 * Reads one fresh snapshot for an authorized operation and its audit.
	 * save() atomically rejects a changed snapshot. The caller's existing
	 * transaction then rolls back its audit and reports a retryable failure.
	 * Cache invalidation runs after the transaction commits or rolls back.
	 *
	 * @template T
	 * @param callable(): T $work Authorized operation including its transaction.
	 * @return T
	 * @throws DatabaseException When the snapshot cannot be read or writes are nested.
	 */
	public static function with_write_snapshot( callable $work ): mixed {
		global $wpdb;

		if ( self::$writing ) {
			throw new DatabaseException( 'Nested settings writes are not supported.' );
		}

		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A fresh snapshot is required for compare-and-swap.
		if ( '' !== $wpdb->last_error ) {
			throw new DatabaseException( 'Could not read settings.' );
		}

		self::$snapshot = null === $raw ? null : (string) $raw;
		self::$writing  = true;
		try {
			return $work();
		} finally {
			self::$writing  = false;
			self::$snapshot = null;
			self::clear_cache();
		}
	}

	/**
	 * Invalidates all cache locations used by get_option() for this option.
	 */
	private static function clear_cache(): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Delete all Merch Dashboard data when the plugin is deleted (default off).
	 * Enabled only by exactly boolean true.
	 */
	public const DELETE_DATA_ON_UNINSTALL = 'delete_data_on_uninstall';

	/**
	 * URL slug of the creator dashboard (phase 12).
	 */
	public const DASHBOARD_SLUG = 'dashboard_slug';

	/**
	 * Default dashboard slug (open question 8, decided in phase 12).
	 */
	public const DEFAULT_DASHBOARD_SLUG = 'creator-dashboard';

	/**
	 * Order statuses (slugs without `wc-`) whose orders count as sales in the
	 * sales ledger (fase 18, trin 6; ADR-038 S1-S14 and the status note
	 * 2026-09-30). Core only checks the format; the WooCommerce module decides
	 * which statuses are registered and allowed.
	 */
	public const COUNTED_ORDER_STATUSES = 'counted_order_statuses';

	/**
	 * Default counted order statuses.
	 */
	public const DEFAULT_COUNTED_ORDER_STATUSES = array( 'processing', 'completed' );

	/**
	 * Longest order status slug (without `wc-`). WordPress' `wp_posts.post_status`
	 * (legacy) and WooCommerce' `wc_orders.status` (HPOS) are both varchar(20)
	 * and store the status with its `wc-` prefix, so 20 - 3 characters work
	 * the same in both stores (ADR-038, status note 2026-09-30).
	 */
	public const STATUS_SLUG_MAX_LENGTH = 17;

	/**
	 * The admin-chosen logo (ADR-042): a Media Library attachment id, 0 for
	 * none (the built-in default logo). Only the id is stored; whether it is a
	 * usable logo is checked when it is saved and again whenever it is shown.
	 */
	public const LOGO_ATTACHMENT_ID = 'logo_attachment_id';

	/**
	 * Payout holding period in days (planning decision 2, ADR-054): a ledger
	 * row with a payout ≥ 0 counts when it is older than this.
	 */
	public const PAYOUT_HOLDING_DAYS = 'payout_holding_days';

	/**
	 * Default holding period in days.
	 */
	public const DEFAULT_PAYOUT_HOLDING_DAYS = 14;

	/**
	 * Longest holding period in days.
	 */
	public const MAX_PAYOUT_HOLDING_DAYS = 365;

	/**
	 * The gift card provider chosen for payout gift cards (ADR-057): a
	 * provider id, '' for none (the default). Merch Dashboard never chooses a
	 * provider by itself because a plugin is installed; whether the id belongs
	 * to a registered, available provider is checked where it is used.
	 */
	public const PAYOUT_GIFT_CARD_PROVIDER = 'payout_gift_card_provider';

	/**
	 * The CVR number of the business that issues the settlement documents
	 * (ADR-062 K09): eight digits, '' when not registered (the default). Copied
	 * into each settlement document when it is issued.
	 */
	public const COMPANY_CVR = 'company_cvr';

	/**
	 * The business' legal name (phase 25, step 8.5): fills `[COMPANY]` in the
	 * YouTube chatbot's privacy policy and terms (ADR-071). '' when not
	 * registered; at most COMPANY_NAME_MAX_LENGTH characters, one line.
	 */
	public const COMPANY_NAME = 'company_name';

	/**
	 * The business' contact e-mail for privacy questions (phase 25, step 8.5):
	 * fills `[EMAIL]` (ADR-071). '' when not registered.
	 */
	public const COMPANY_EMAIL = 'company_email';

	/**
	 * Longest company name.
	 */
	public const COMPANY_NAME_MAX_LENGTH = 200;

	/**
	 * Whether purchase alerts are sent (ADR-065 pkt. 6). Off by default, also
	 * after an update; enabled only by exactly boolean true.
	 */
	public const ALERTS_ENABLED = 'alerts_enabled';

	/**
	 * Whether creators can use the product designer (phase 30, ADR-080). Off
	 * by default; enabled only by exactly boolean true.
	 */
	public const DESIGNER_ENABLED = 'designer_enabled';

	/**
	 * Whether Printful is used for base products and mockups (ADR-081). Off
	 * by default; enabled only by exactly boolean true.
	 */
	public const PRINTFUL_ENABLED = 'printful_enabled';

	/**
	 * Whether Gelato is used for base products and mockups (ADR-082). Off by
	 * default; enabled only by exactly boolean true.
	 */
	public const GELATO_ENABLED = 'gelato_enabled';

	/**
	 * The digitization fee of a new embroidery file, incl. VAT (ADR-086): a
	 * decimal string; 0 for none.
	 */
	public const DESIGNER_DIGITIZATION_FEE = 'designer_digitization_fee';

	/**
	 * Whether Prodigi is used for base products and mockups (ADR-084). Off by
	 * default; enabled only by exactly boolean true.
	 */
	public const PRODIGI_ENABLED = 'prodigi_enabled';

	/**
	 * Whether Printify's catalog is used for base products (ADR-087). Off by
	 * default; enabled only by exactly boolean true.
	 */
	public const PRINTIFY_ENABLED = 'printify_enabled';

	/**
	 * Whether creators can use the Twitch subscriber discount (ADR-108). Off
	 * by default; enabled only by exactly boolean true.
	 */
	public const COMMUNITY_TWITCH_SUB_DISCOUNT_ENABLED = 'community_twitch_sub_discount_enabled';

	/**
	 * Whether creators can use Twitch gifting (ADR-108); off pauses it for
	 * the whole shop. Off by default; enabled only by exactly boolean true.
	 */
	public const COMMUNITY_TWITCH_GIFTING_ENABLED = 'community_twitch_gifting_enabled';

	/**
	 * Whether creators can give products away with giveaway links (ADR-110).
	 */
	public const COMMUNITY_GIVEAWAYS_ENABLED = 'community_giveaways_enabled';

	/**
	 * Whether creators can show their products in the shop's Twitch
	 * Extension panel (ADR-112). Off by default.
	 */
	public const COMMUNITY_TWITCH_EXTENSION_ENABLED = 'community_twitch_extension_enabled';

	/**
	 * Whether creators can run the merch ad overlay in their stream
	 * (ADR-113). Off by default.
	 */
	public const COMMUNITY_MERCH_AD_ENABLED = 'community_merch_ad_enabled';

	/**
	 * The query parameter of the public community links (CommunityLink;
	 * `?<name>=<token>`). Defaults to the name used before 2.1.1.
	 */
	public const COMMUNITY_LINK_PARAM = 'community_link_param';

	/**
	 * Earlier names of the community links, still read so links already
	 * passed on keep working (CommunityLink::MAX_PREVIOUS at most).
	 */
	public const COMMUNITY_LINK_PREVIOUS = 'community_link_previous';

	/**
	 * The query parameter of the merch ad's OBS link (MerchAdLink;
	 * `?<name>=<id>`, ADR-113). Defaults to `merch_ad`.
	 */
	public const COMMUNITY_AD_LINK_PARAM = 'community_ad_link_param';

	/**
	 * Earlier names of the merch ad's OBS link, still read so links already
	 * in OBS keep working (CommunityLink::MAX_PREVIOUS at most).
	 */
	public const COMMUNITY_AD_LINK_PREVIOUS = 'community_ad_link_previous';

	/**
	 * Whether customers get an optional "username" field in the checkout
	 * (ADR-065 pkt. 9, step 25.9.1). Off by default; shown only while alerts
	 * are on; enabled only by exactly boolean true.
	 */
	public const CHECKOUT_USERNAME_ENABLED = 'checkout_username_enabled';

	/**
	 * The label of the checkout username field: one line, '' for the default.
	 */
	public const CHECKOUT_USERNAME_LABEL = 'checkout_username_label';

	/**
	 * The help text under the checkout username field: one line, '' for the
	 * default (that the name is shown publicly).
	 */
	public const CHECKOUT_USERNAME_HELP = 'checkout_username_help';

	/**
	 * Longest checkout username label.
	 */
	public const CHECKOUT_USERNAME_LABEL_MAX_LENGTH = 100;

	/**
	 * Longest checkout username help text.
	 */
	public const CHECKOUT_USERNAME_HELP_MAX_LENGTH = 300;

	/**
	 * The largest alert sound file in bytes (step 25.9.2; MerchAlert's
	 * `max_audio_size`). Sites with a smaller upload limit use theirs.
	 */
	public const SOUND_MAX_BYTES = 'sound_max_bytes';

	/**
	 * The longest alert sound in seconds (step 25.9.2; MerchAlert's
	 * `max_audio_duration`).
	 */
	public const SOUND_MAX_SECONDS = 'sound_max_seconds';

	/**
	 * Default largest sound file (MerchAlert's default, 10 MB).
	 */
	public const DEFAULT_SOUND_MAX_BYTES = 10485760;

	/**
	 * Default longest sound (MerchAlert's default).
	 */
	public const DEFAULT_SOUND_MAX_SECONDS = 30;

	/**
	 * Allowed largest sound file: 100 KB … 500 MB (as MerchAlert).
	 */
	public const SOUND_MAX_BYTES_RANGE = array( 102400, 524288000 );

	/**
	 * Allowed longest sound: 1 second … 1 hour (as MerchAlert).
	 */
	public const SOUND_MAX_SECONDS_RANGE = array( 1, 3600 );

	/**
	 * Slugs WordPress, WooCommerce or common setups already use for their own
	 * URLs; the dashboard must never shadow them.
	 */
	private const RESERVED_SLUGS = array(
		'wp-admin',
		'wp-login',
		'wp-login.php',
		'wp-json',
		'wp-content',
		'wp-includes',
		'admin',
		'login',
		'logout',
		'register',
		'feed',
		'rss',
		'comments',
		'page',
		'category',
		'tag',
		'author',
		'search',
		'embed',
		'attachment',
		'sitemap',
		'shop',
		'cart',
		'checkout',
		'my-account',
		'product',
		'product-category',
		'product-tag',
	);

	/**
	 * Defaults.
	 *
	 * @return array{delete_data_on_uninstall: bool, dashboard_slug: string, counted_order_statuses: list<string>, logo_attachment_id: int, payout_holding_days: int, payout_gift_card_provider: string, company_cvr: string, company_name: string, company_email: string, alerts_enabled: bool, checkout_username_enabled: bool, checkout_username_label: string, checkout_username_help: string, sound_max_bytes: int, sound_max_seconds: int, designer_enabled: bool, printful_enabled: bool, gelato_enabled: bool, prodigi_enabled: bool, printify_enabled: bool, designer_digitization_fee: string, community_twitch_sub_discount_enabled: bool, community_twitch_gifting_enabled: bool, community_giveaways_enabled: bool, community_twitch_extension_enabled: bool, community_merch_ad_enabled: bool, community_link_param: string, community_link_previous: list<string>, community_ad_link_param: string, community_ad_link_previous: list<string>}
	 */
	public static function defaults(): array {
		return array(
			self::DELETE_DATA_ON_UNINSTALL              => false,
			self::DASHBOARD_SLUG                        => self::DEFAULT_DASHBOARD_SLUG,
			self::COUNTED_ORDER_STATUSES                => self::DEFAULT_COUNTED_ORDER_STATUSES,
			self::LOGO_ATTACHMENT_ID                    => 0,
			self::PAYOUT_HOLDING_DAYS                   => self::DEFAULT_PAYOUT_HOLDING_DAYS,
			self::PAYOUT_GIFT_CARD_PROVIDER             => '',
			self::COMPANY_CVR                           => '',
			self::COMPANY_NAME                          => '',
			self::COMPANY_EMAIL                         => '',
			self::ALERTS_ENABLED                        => false,
			self::CHECKOUT_USERNAME_ENABLED             => false,
			self::CHECKOUT_USERNAME_LABEL               => '',
			self::CHECKOUT_USERNAME_HELP                => '',
			self::SOUND_MAX_BYTES                       => self::DEFAULT_SOUND_MAX_BYTES,
			self::SOUND_MAX_SECONDS                     => self::DEFAULT_SOUND_MAX_SECONDS,
			self::DESIGNER_ENABLED                      => false,
			self::PRINTFUL_ENABLED                      => false,
			self::GELATO_ENABLED                        => false,
			self::PRODIGI_ENABLED                       => false,
			self::PRINTIFY_ENABLED                      => false,
			self::DESIGNER_DIGITIZATION_FEE             => '0.0000',
			self::COMMUNITY_TWITCH_SUB_DISCOUNT_ENABLED => false,
			self::COMMUNITY_TWITCH_GIFTING_ENABLED      => false,
			self::COMMUNITY_GIVEAWAYS_ENABLED           => false,
			self::COMMUNITY_TWITCH_EXTENSION_ENABLED    => false,
			self::COMMUNITY_MERCH_AD_ENABLED            => false,
			self::COMMUNITY_LINK_PARAM                  => CommunityLink::LEGACY,
			self::COMMUNITY_LINK_PREVIOUS               => array(),
			self::COMMUNITY_AD_LINK_PARAM               => 'merch_ad',
			self::COMMUNITY_AD_LINK_PREVIOUS            => array(),
		);
	}

	/**
	 * Keeps only known keys with valid values. Destructive flags count only when
	 * they are exactly true: "1", "yes" or 1 (e.g. written by other code or a
	 * database edit) do not enable deletion. An invalid slug falls back to the
	 * default.
	 *
	 * @param array<mixed> $values Raw values.
	 * @return array{delete_data_on_uninstall: bool, dashboard_slug: string, counted_order_statuses: list<string>, logo_attachment_id: int, payout_holding_days: int, payout_gift_card_provider: string, company_cvr: string, company_name: string, company_email: string, alerts_enabled: bool, checkout_username_enabled: bool, checkout_username_label: string, checkout_username_help: string, sound_max_bytes: int, sound_max_seconds: int, designer_enabled: bool, printful_enabled: bool, gelato_enabled: bool, prodigi_enabled: bool, printify_enabled: bool, designer_digitization_fee: string, community_twitch_sub_discount_enabled: bool, community_twitch_gifting_enabled: bool, community_giveaways_enabled: bool, community_twitch_extension_enabled: bool, community_merch_ad_enabled: bool, community_link_param: string, community_link_previous: list<string>, community_ad_link_param: string, community_ad_link_previous: list<string>}
	 */
	public static function sanitize( array $values ): array {
		$slug   = $values[ self::DASHBOARD_SLUG ] ?? null;
		$logo   = $values[ self::LOGO_ATTACHMENT_ID ] ?? null;
		$days   = $values[ self::PAYOUT_HOLDING_DAYS ] ?? null;
		$card   = $values[ self::PAYOUT_GIFT_CARD_PROVIDER ] ?? null;
		$cvr    = $values[ self::COMPANY_CVR ] ?? null;
		$name   = $values[ self::COMPANY_NAME ] ?? null;
		$mail   = $values[ self::COMPANY_EMAIL ] ?? null;
		$label  = $values[ self::CHECKOUT_USERNAME_LABEL ] ?? null;
		$help   = $values[ self::CHECKOUT_USERNAME_HELP ] ?? null;
		$bytes  = $values[ self::SOUND_MAX_BYTES ] ?? null;
		$secs   = $values[ self::SOUND_MAX_SECONDS ] ?? null;
		$link   = $values[ self::COMMUNITY_LINK_PARAM ] ?? null;
		$before = $values[ self::COMMUNITY_LINK_PREVIOUS ] ?? null;
		$ad     = $values[ self::COMMUNITY_AD_LINK_PARAM ] ?? null;
		$ads    = $values[ self::COMMUNITY_AD_LINK_PREVIOUS ] ?? null;

		return array(
			self::DELETE_DATA_ON_UNINSTALL              => true === ( $values[ self::DELETE_DATA_ON_UNINSTALL ] ?? false ),
			self::DASHBOARD_SLUG                        => is_string( $slug ) && self::valid_slug( $slug ) ? $slug : self::DEFAULT_DASHBOARD_SLUG,
			self::COUNTED_ORDER_STATUSES                => self::status_list( $values[ self::COUNTED_ORDER_STATUSES ] ?? null ),
			self::LOGO_ATTACHMENT_ID                    => is_int( $logo ) && $logo > 0 ? $logo : 0,
			self::PAYOUT_HOLDING_DAYS                   => is_int( $days ) && self::valid_holding_days( $days ) ? $days : self::DEFAULT_PAYOUT_HOLDING_DAYS,
			self::PAYOUT_GIFT_CARD_PROVIDER             => is_string( $card ) && self::valid_provider_id( $card ) ? $card : '',
			self::COMPANY_CVR                           => is_string( $cvr ) && self::valid_cvr( $cvr ) ? $cvr : '',
			self::COMPANY_NAME                          => is_string( $name ) && self::valid_company_name( $name ) ? $name : '',
			self::COMPANY_EMAIL                         => is_string( $mail ) && self::valid_company_email( $mail ) ? $mail : '',
			self::ALERTS_ENABLED                        => true === ( $values[ self::ALERTS_ENABLED ] ?? false ),
			self::CHECKOUT_USERNAME_ENABLED             => true === ( $values[ self::CHECKOUT_USERNAME_ENABLED ] ?? false ),
			self::CHECKOUT_USERNAME_LABEL               => is_string( $label ) && self::valid_line( $label, self::CHECKOUT_USERNAME_LABEL_MAX_LENGTH ) ? $label : '',
			self::CHECKOUT_USERNAME_HELP                => is_string( $help ) && self::valid_line( $help, self::CHECKOUT_USERNAME_HELP_MAX_LENGTH ) ? $help : '',
			self::SOUND_MAX_BYTES                       => is_int( $bytes ) && self::valid_sound_max_bytes( $bytes ) ? $bytes : self::DEFAULT_SOUND_MAX_BYTES,
			self::SOUND_MAX_SECONDS                     => is_int( $secs ) && self::valid_sound_max_seconds( $secs ) ? $secs : self::DEFAULT_SOUND_MAX_SECONDS,
			self::DESIGNER_ENABLED                      => true === ( $values[ self::DESIGNER_ENABLED ] ?? false ),
			self::PRINTFUL_ENABLED                      => true === ( $values[ self::PRINTFUL_ENABLED ] ?? false ),
			self::GELATO_ENABLED                        => true === ( $values[ self::GELATO_ENABLED ] ?? false ),
			self::PRODIGI_ENABLED                       => true === ( $values[ self::PRODIGI_ENABLED ] ?? false ),
			self::PRINTIFY_ENABLED                      => true === ( $values[ self::PRINTIFY_ENABLED ] ?? false ),
			self::DESIGNER_DIGITIZATION_FEE             => is_string( $values[ self::DESIGNER_DIGITIZATION_FEE ] ?? null ) && 1 === preg_match( '/^\d{1,7}\.\d{4}$/', $values[ self::DESIGNER_DIGITIZATION_FEE ] ) ? $values[ self::DESIGNER_DIGITIZATION_FEE ] : '0.0000',
			self::COMMUNITY_TWITCH_SUB_DISCOUNT_ENABLED => true === ( $values[ self::COMMUNITY_TWITCH_SUB_DISCOUNT_ENABLED ] ?? false ),
			self::COMMUNITY_TWITCH_GIFTING_ENABLED      => true === ( $values[ self::COMMUNITY_TWITCH_GIFTING_ENABLED ] ?? false ),
			self::COMMUNITY_GIVEAWAYS_ENABLED           => true === ( $values[ self::COMMUNITY_GIVEAWAYS_ENABLED ] ?? false ),
			self::COMMUNITY_TWITCH_EXTENSION_ENABLED    => true === ( $values[ self::COMMUNITY_TWITCH_EXTENSION_ENABLED ] ?? false ),
			self::COMMUNITY_MERCH_AD_ENABLED            => true === ( $values[ self::COMMUNITY_MERCH_AD_ENABLED ] ?? false ),
			self::COMMUNITY_LINK_PARAM                  => is_string( $link ) && CommunityLink::valid( $link ) ? $link : CommunityLink::LEGACY,
			self::COMMUNITY_LINK_PREVIOUS               => array_slice( array_values( array_unique( array_filter( is_array( $before ) ? $before : array(), static fn( mixed $name ): bool => is_string( $name ) && CommunityLink::valid( $name ) ) ) ), 0, CommunityLink::MAX_PREVIOUS ),
			self::COMMUNITY_AD_LINK_PARAM               => is_string( $ad ) && CommunityLink::valid( $ad ) ? $ad : 'merch_ad',
			self::COMMUNITY_AD_LINK_PREVIOUS            => array_slice( array_values( array_unique( array_filter( is_array( $ads ) ? $ads : array(), static fn( mixed $name ): bool => is_string( $name ) && CommunityLink::valid( $name ) ) ) ), 0, CommunityLink::MAX_PREVIOUS ),
		);
	}

	/**
	 * Whether a string is a valid stored company name: '' or one line of at
	 * most COMPANY_NAME_MAX_LENGTH characters without control characters,
	 * trimmed.
	 *
	 * @param string $name Company name.
	 */
	public static function valid_company_name( string $name ): bool {
		return self::valid_line( $name, self::COMPANY_NAME_MAX_LENGTH );
	}

	/**
	 * Whether a string is a valid stored line of text: '' or one trimmed line
	 * of at most $max characters without control characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Longest length in characters.
	 */
	public static function valid_line( string $text, int $max ): bool {
		return 1 !== preg_match( '/^\s|\s$/u', $text )
			&& mb_strlen( $text ) <= $max
			&& 1 !== preg_match( '/[\x00-\x1F\x7F]/u', $text );
	}

	/**
	 * Whether the optional username field is shown in the checkout (when
	 * alerts are switched on, too).
	 */
	public static function checkout_username_enabled(): bool {
		return self::all()[ self::CHECKOUT_USERNAME_ENABLED ];
	}

	/**
	 * The label of the checkout username field ('' for the default).
	 */
	public static function checkout_username_label(): string {
		return self::all()[ self::CHECKOUT_USERNAME_LABEL ];
	}

	/**
	 * The help text of the checkout username field ('' for the default).
	 */
	public static function checkout_username_help(): string {
		return self::all()[ self::CHECKOUT_USERNAME_HELP ];
	}

	/**
	 * Whether a largest sound file is allowed (SOUND_MAX_BYTES_RANGE).
	 *
	 * @param int $bytes Bytes.
	 */
	public static function valid_sound_max_bytes( int $bytes ): bool {
		return $bytes >= self::SOUND_MAX_BYTES_RANGE[0] && $bytes <= self::SOUND_MAX_BYTES_RANGE[1];
	}

	/**
	 * Whether a longest sound is allowed (SOUND_MAX_SECONDS_RANGE).
	 *
	 * @param int $seconds Seconds.
	 */
	public static function valid_sound_max_seconds( int $seconds ): bool {
		return $seconds >= self::SOUND_MAX_SECONDS_RANGE[0] && $seconds <= self::SOUND_MAX_SECONDS_RANGE[1];
	}

	/**
	 * The largest alert sound file in bytes, as set (before the site's
	 * upload limit; see SoundFiles::max_bytes()).
	 */
	public static function sound_max_bytes(): int {
		return self::all()[ self::SOUND_MAX_BYTES ];
	}

	/**
	 * The longest alert sound in seconds.
	 */
	public static function sound_max_seconds(): int {
		return self::all()[ self::SOUND_MAX_SECONDS ];
	}

	/**
	 * Whether a string is a valid stored contact e-mail: '' or an e-mail
	 * address.
	 *
	 * @param string $email E-mail.
	 */
	public static function valid_company_email( string $email ): bool {
		return '' === $email || ( strlen( $email ) <= 254 && false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) );
	}

	/**
	 * The business' legal name, '' when not registered.
	 */
	public static function company_name(): string {
		return self::all()[ self::COMPANY_NAME ];
	}

	/**
	 * The business' contact e-mail for privacy questions, '' when not
	 * registered.
	 */
	public static function company_email(): string {
		return self::all()[ self::COMPANY_EMAIL ];
	}

	/**
	 * Whether a slug is well-formed and not reserved: 3-50 characters, lowercase
	 * letters, digits and single hyphens, not starting or ending with a hyphen.
	 *
	 * @param string $slug Slug.
	 */
	public static function valid_slug( string $slug ): bool {
		return 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug )
			&& strlen( $slug ) >= 3
			&& strlen( $slug ) <= 50
			&& ! in_array( $slug, self::RESERVED_SLUGS, true );
	}

	/**
	 * Current settings.
	 *
	 * @return array{delete_data_on_uninstall: bool, dashboard_slug: string, counted_order_statuses: list<string>, logo_attachment_id: int, payout_holding_days: int, payout_gift_card_provider: string, company_cvr: string, company_name: string, company_email: string, alerts_enabled: bool, checkout_username_enabled: bool, checkout_username_label: string, checkout_username_help: string, sound_max_bytes: int, sound_max_seconds: int, designer_enabled: bool, printful_enabled: bool, gelato_enabled: bool, prodigi_enabled: bool, printify_enabled: bool, designer_digitization_fee: string, community_twitch_sub_discount_enabled: bool, community_twitch_gifting_enabled: bool, community_giveaways_enabled: bool, community_twitch_extension_enabled: bool, community_merch_ad_enabled: bool, community_link_param: string, community_link_previous: list<string>, community_ad_link_param: string, community_ad_link_previous: list<string>}
	 */
	public static function all(): array {
		$stored = self::$writing
			? ( null === self::$snapshot ? array() : maybe_unserialize( self::$snapshot ) )
			: get_option( self::OPTION, array() );

		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Whether permanent deletion on uninstall was explicitly enabled.
	 */
	public static function delete_data_on_uninstall(): bool {
		return self::all()[ self::DELETE_DATA_ON_UNINSTALL ];
	}

	/**
	 * Counted order statuses as stored (format-checked; the WooCommerce module's
	 * CountedOrderStatuses applies the deny list and its own fallback).
	 *
	 * @return list<string>
	 */
	public static function counted_order_statuses(): array {
		return self::all()[ self::COUNTED_ORDER_STATUSES ];
	}

	/**
	 * Whether a string is a well-formed order status slug: not empty, only the
	 * characters WordPress' `sanitize_key()` keeps (lowercase letters, digits,
	 * `_` and `-`), without the `wc-` prefix and at most
	 * STATUS_SLUG_MAX_LENGTH characters. Says nothing about whether
	 * WooCommerce knows the status (ADR-038, status note 2026-09-30).
	 *
	 * @param string $status Status slug.
	 */
	public static function valid_status_slug( string $status ): bool {
		return 1 === preg_match( '/^[a-z0-9_-]+$/', $status )
			&& strlen( $status ) <= self::STATUS_SLUG_MAX_LENGTH
			&& ! str_starts_with( $status, 'wc-' );
	}

	/**
	 * A list of well-formed status slugs: invalid entries are dropped, duplicates
	 * removed (first occurrence kept, so the order stays deterministic); an
	 * empty result falls back to the default.
	 *
	 * @param mixed $value Stored value.
	 * @return list<string>
	 */
	private static function status_list( mixed $value ): array {
		$statuses = array();

		foreach ( is_array( $value ) ? $value : array() as $status ) {
			if ( is_string( $status ) && self::valid_status_slug( $status ) && ! in_array( $status, $statuses, true ) ) {
				$statuses[] = $status;
			}
		}

		return array() === $statuses ? self::DEFAULT_COUNTED_ORDER_STATUSES : $statuses;
	}

	/**
	 * Whether a holding period is allowed (0 … MAX_PAYOUT_HOLDING_DAYS days).
	 *
	 * @param int $days Days.
	 */
	public static function valid_holding_days( int $days ): bool {
		return $days >= 0 && $days <= self::MAX_PAYOUT_HOLDING_DAYS;
	}

	/**
	 * The payout holding period in days.
	 */
	public static function payout_holding_days(): int {
		return self::all()[ self::PAYOUT_HOLDING_DAYS ];
	}

	/**
	 * Whether a string is a well-formed gift card provider id: '' (none) or
	 * 1–32 lowercase letters, digits and hyphens.
	 *
	 * @param string $id Provider id.
	 */
	public static function valid_provider_id( string $id ): bool {
		return '' === $id || 1 === preg_match( '/^[a-z0-9-]{1,32}$/', $id );
	}

	/**
	 * The chosen payout gift card provider id, '' for none.
	 */
	public static function payout_gift_card_provider(): string {
		return self::all()[ self::PAYOUT_GIFT_CARD_PROVIDER ];
	}

	/**
	 * Whether a string is a valid stored CVR number: '' (not registered) or
	 * eight digits.
	 *
	 * @param string $cvr CVR number.
	 */
	public static function valid_cvr( string $cvr ): bool {
		return '' === $cvr || 1 === preg_match( '/^\d{8}$/', $cvr );
	}

	/**
	 * The CVR number of the business that issues the settlement documents,
	 * '' when not registered.
	 */
	public static function company_cvr(): string {
		return self::all()[ self::COMPANY_CVR ];
	}

	/**
	 * Whether purchase alerts are switched on (ADR-065).
	 */
	public static function alerts_enabled(): bool {
		return self::all()[ self::ALERTS_ENABLED ];
	}

	/**
	 * The digitization fee of a new embroidery file in units (ADR-086).
	 */
	public static function digitization_fee_units(): int {
		return (int) round( (float) self::all()[ self::DESIGNER_DIGITIZATION_FEE ] * 10000 );
	}

	/**
	 * Whether creators can use the product designer (ADR-080).
	 */
	public static function designer_enabled(): bool {
		return self::all()[ self::DESIGNER_ENABLED ];
	}

	/**
	 * Whether creators can use the Twitch subscriber discount (ADR-108).
	 */
	public static function twitch_sub_discount_enabled(): bool {
		return self::all()[ self::COMMUNITY_TWITCH_SUB_DISCOUNT_ENABLED ];
	}

	/**
	 * Whether Twitch gifting runs for the shop (ADR-108; off: paused).
	 */
	public static function twitch_gifting_enabled(): bool {
		return self::all()[ self::COMMUNITY_TWITCH_GIFTING_ENABLED ];
	}

	/**
	 * Whether creators can use giveaway links (ADR-110).
	 */
	public static function giveaways_enabled(): bool {
		return self::all()[ self::COMMUNITY_GIVEAWAYS_ENABLED ];
	}

	/**
	 * Whether creators can use the Twitch Extension panel (ADR-112).
	 */
	public static function twitch_extension_enabled(): bool {
		return self::all()[ self::COMMUNITY_TWITCH_EXTENSION_ENABLED ];
	}

	/**
	 * Whether creators can use the merch ad overlay (ADR-113).
	 */
	public static function merch_ad_enabled(): bool {
		return self::all()[ self::COMMUNITY_MERCH_AD_ENABLED ];
	}

	/**
	 * Whether Printful is switched on (ADR-081).
	 */
	public static function printful_enabled(): bool {
		return self::all()[ self::PRINTFUL_ENABLED ];
	}

	/**
	 * Whether Gelato is switched on (ADR-082).
	 */
	public static function gelato_enabled(): bool {
		return self::all()[ self::GELATO_ENABLED ];
	}

	/**
	 * Whether Prodigi is switched on (ADR-084).
	 */
	public static function prodigi_enabled(): bool {
		return self::all()[ self::PRODIGI_ENABLED ];
	}

	/**
	 * Whether Printify's catalog is switched on (ADR-087).
	 */
	public static function printify_enabled(): bool {
		return self::all()[ self::PRINTIFY_ENABLED ];
	}

	/**
	 * The stored logo attachment id (0 = the default logo). Not validated
	 * against the Media Library here; see Modules\Dashboard\Branding.
	 */
	public static function logo_attachment_id(): int {
		return self::all()[ self::LOGO_ATTACHMENT_ID ];
	}

	/**
	 * Current dashboard slug.
	 */
	public static function dashboard_slug(): string {
		return self::all()[ self::DASHBOARD_SLUG ];
	}

	/**
	 * Stores sanitized settings using compare-and-swap before the caller commits.
	 *
	 * @param array<mixed> $values Values.
	 * @return bool Whether the option was written.
	 * @throws DatabaseException When the caller has not captured a fresh snapshot.
	 */
	public static function save( array $values ): bool {
		global $wpdb;

		if ( ! self::$writing ) {
			throw new DatabaseException( 'Settings writes require a fresh snapshot.' );
		}

		$old   = null === self::$snapshot ? false : maybe_unserialize( self::$snapshot );
		$value = self::sanitize( $values );
		// Preserve WordPress' existing option filters, including a veto that
		// returns the old value. The database comparison still uses raw bytes.
		$value = apply_filters( 'pre_update_option_' . self::OPTION, $value, $old, self::OPTION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve the existing WordPress option filter.
		$value = apply_filters( 'pre_update_option', $value, self::OPTION, $old ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve the existing WordPress option filter.
		if ( $value === $old ) {
			return false;
		}
		$value = maybe_serialize( $value );
		if ( null === self::$snapshot ) {
			$result = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, self::OPTION, $value, 'on' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic creation; add_option() can replace an existing value with a stale cache.
		} else {
			// HEX compares exact bytes on both MySQL/MariaDB and SQLite,
			// independent of the options table's case-insensitive collation.
			$result = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s, autoload = %s WHERE option_name = %s AND HEX(option_value) = HEX(%s)', $wpdb->options, $value, 'on', self::OPTION, self::$snapshot ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap must be one database statement.
		}

		return 1 === $result;
	}
}
