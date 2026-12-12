<?php
/**
 * Where Prodigi makes an SKU, and which places the administrator allows.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\DesignerException;

defined( 'ABSPATH' ) || exit;

/**
 * Step 79.3 (ADR-139): Prodigi's v5 variants say where each SKU is made
 * (`manufacturingRegions`): mostly regions (EU, GB, US, CA, AU), sometimes a
 * country. A country in the EU counts as EU, and UK as GB, so the choice has
 * one entry per place; the SKU's own codes are still shown ("EU (DE)").
 *
 * The administrator chooses places in order of priority (EU, then GB by
 * default) and a mode: only the chosen places, or the chosen ones first. An
 * SKU made in several places counts under the highest chosen one. An SKU
 * whose places are not known (a base product from before 2.16) is allowed.
 * Customers never see any of it.
 */
final class ProdigiRegions {

	/**
	 * Only SKUs made in a chosen place can be used.
	 */
	public const ONLY = 'only';

	/**
	 * Every SKU can be used; one made in a chosen place comes first.
	 */
	public const PREFER = 'prefer';

	/**
	 * The default choice, in order.
	 */
	public const DEFAULT = array( 'EU', 'GB' );

	/**
	 * The places listed first, in this order, when the data has them.
	 */
	private const ORDER = array( 'EU', 'GB', 'US', 'CA', 'AU' );

	/**
	 * The EU's member states (ISO 3166-1 alpha-2).
	 */
	private const EU = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE' );

	/**
	 * A place's code.
	 */
	private const CODE = '/^[A-Z]{2}$/D';

	/**
	 * The place a code counts under: EU for a member state, GB for UK.
	 *
	 * @param string $code Prodigi's code.
	 */
	public static function place( string $code ): string {
		$code = strtoupper( trim( $code ) );

		if ( in_array( $code, self::EU, true ) ) {
			return 'EU';
		}

		return 'UK' === $code ? 'GB' : $code;
	}

	/**
	 * The places of an SKU's codes, once each, in the codes' order.
	 *
	 * @phpstan-param list<string> $codes
	 *
	 * @param string[] $codes Prodigi's codes.
	 * @return list<string>
	 */
	public static function places( array $codes ): array {
		$places = array();

		foreach ( $codes as $code ) {
			$place = self::place( $code );

			if ( 1 === preg_match( self::CODE, $place ) && ! in_array( $place, $places, true ) ) {
				$places[] = $place;
			}
		}

		return $places;
	}

	/**
	 * A choice of places, checked: known shape, once each, in the given
	 * order; empty when nothing valid was chosen.
	 *
	 * @param mixed $value The chosen codes.
	 * @return list<string>
	 */
	public static function sanitize( mixed $value ): array {
		$codes = array();

		foreach ( is_array( $value ) ? $value : array() as $code ) {
			if ( is_string( $code ) ) {
				$codes[] = $code;
			}
		}

		return self::places( $codes );
	}

	/**
	 * A choice the administrator made, checked: at least one place (at most
	 * Settings::PRODIGI_REGIONS_MAX).
	 *
	 * @param mixed $value The chosen codes, in order.
	 * @return list<string>
	 * @throws DesignerException When no place is chosen.
	 */
	public static function chosen( mixed $value ): array {
		$places = array_slice( self::sanitize( $value ), 0, Settings::PRODIGI_REGIONS_MAX );

		if ( array() === $places ) {
			throw new DesignerException( DesignerException::PRODIGI_REGIONS );
		}

		return $places;
	}

	/**
	 * The choice of a base product: its own, else the settings' default.
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data (BaseProductRepository::provider()).
	 * @return array{regions: list<string>, mode: string, own: bool}
	 */
	public static function of( ?array $provider ): array {
		$own = self::sanitize( $provider['prodigi_regions'] ?? null );

		if ( array() === $own ) {
			// A member country saved in the settings counts as EU too.
			$settings = self::sanitize( Settings::prodigi_regions() );

			return array(
				'regions' => array() === $settings ? Settings::DEFAULT_PRODIGI_REGIONS : $settings,
				'mode'    => Settings::prodigi_region_mode(),
				'own'     => false,
			);
		}

		return array(
			'regions' => $own,
			'mode'    => self::mode( $provider['prodigi_region_mode'] ?? null ),
			'own'     => true,
		);
	}

	/**
	 * The SKUs of a base product that are switched off: by its production
	 * location (off_by_place()), less those the administrator switched on
	 * by hand, plus those switched off by hand (step 79.3a).
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @return array<string, true> Switched off, by SKU.
	 */
	public static function off( ?array $provider ): array {
		$off = self::off_by_place( $provider );

		foreach ( self::skus( $provider['prodigi_sku_on'] ?? null ) as $sku ) {
			unset( $off[ $sku ] );
		}

		foreach ( self::skus( $provider['prodigi_sku_off'] ?? null ) as $sku ) {
			$off[ $sku ] = true;
		}

		return $off;
	}

	/**
	 * The SKUs of a base product its choice of places switches off: made
	 * only outside the chosen places while only those may be used. An SKU
	 * whose places are not known is never switched off.
	 *
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @return array<string, true> Switched off, by SKU.
	 */
	public static function off_by_place( ?array $provider ): array {
		$made_in = is_array( $provider['sku_regions'] ?? null ) ? $provider['sku_regions'] : array();
		$off     = array();

		if ( array() === $made_in ) {
			return $off;
		}

		$choice = self::of( $provider );

		if ( self::PREFER === $choice['mode'] ) {
			return $off;
		}

		foreach ( $made_in as $sku => $codes ) {
			$codes = is_array( $codes ) ? array_values( array_filter( $codes, 'is_string' ) ) : array();

			if ( ! self::allowed( $codes, $choice['regions'], $choice['mode'] ) ) {
				$off[ (string) $sku ] = true;
			}
		}

		return $off;
	}

	/**
	 * The administrator's own choice of SKUs (step 79.3a), checked against
	 * the base product's SKUs: `on` only holds SKUs its places switch off,
	 * `off` only SKUs they leave on, each once, in the product's order.
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @param mixed                $on       SKUs switched on by hand.
	 * @param mixed                $off      SKUs switched off by hand.
	 * @return array{on: list<string>, off: list<string>}
	 */
	public static function manual( array $provider, mixed $on, mixed $off ): array {
		$by_place = self::off_by_place( $provider );
		$on       = array_flip( self::skus( $on ) );
		$off      = array_flip( self::skus( $off ) );
		$manual   = array(
			'on'  => array(),
			'off' => array(),
		);

		foreach ( ProdigiScenes::provider_skus( $provider ) as $sku ) {
			if ( isset( $by_place[ $sku ] ) && isset( $on[ $sku ] ) ) {
				$manual['on'][] = $sku;
			} elseif ( ! isset( $by_place[ $sku ] ) && isset( $off[ $sku ] ) ) {
				$manual['off'][] = $sku;
			}
		}

		return $manual;
	}

	/**
	 * How many of a base product's SKUs are in use.
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 */
	public static function used( array $provider ): int {
		$off = self::off( $provider );

		return count( array_filter( ProdigiScenes::provider_skus( $provider ), static fn( string $sku ): bool => ! isset( $off[ $sku ] ) ) );
	}

	/**
	 * SKUs: non-empty strings of at most 100 characters, once each.
	 *
	 * @param mixed $value A list.
	 * @return list<string>
	 */
	public static function skus( mixed $value ): array {
		$skus = array();

		foreach ( is_array( $value ) ? $value : array() as $sku ) {
			if ( is_string( $sku ) && '' !== $sku && strlen( $sku ) <= 100 ) {
				$skus[ $sku ] = true;
			}
		}

		return array_map( 'strval', array_keys( $skus ) );
	}

	/**
	 * A mode, checked; ONLY when unknown.
	 *
	 * @param mixed $value The mode.
	 */
	public static function mode( mixed $value ): string {
		return self::PREFER === $value ? self::PREFER : self::ONLY;
	}

	/**
	 * The places to offer for a set of SKUs' codes: EU, GB, US, CA and AU
	 * first (when there), then the others in the data's order.
	 *
	 * @phpstan-param list<list<string>> $codes
	 *
	 * @param array<int, string[]> $codes Each SKU's codes.
	 * @return list<string>
	 */
	public static function options( array $codes ): array {
		$seen = array();

		foreach ( $codes as $own ) {
			foreach ( self::places( $own ) as $place ) {
				$seen[ $place ] = true;
			}
		}

		$first = array_values( array_filter( self::ORDER, static fn( string $place ): bool => isset( $seen[ $place ] ) ) );

		return array_merge( $first, array_values( array_diff( array_map( 'strval', array_keys( $seen ) ), $first ) ) );
	}

	/**
	 * The priority of an SKU under a choice: 0 for the first chosen place it
	 * is made in, 1 for the second …; null when made in none of them.
	 * An SKU whose places are not known ranks after every chosen place.
	 *
	 * @phpstan-param list<string> $codes
	 * @phpstan-param list<string> $chosen
	 *
	 * @param string[] $codes  The SKU's codes.
	 * @param string[] $chosen The chosen places, in order.
	 */
	public static function rank( array $codes, array $chosen ): ?int {
		$places = self::places( $codes );

		if ( array() === $places ) {
			return count( $chosen );
		}

		foreach ( $chosen as $index => $place ) {
			if ( in_array( $place, $places, true ) ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * SKUs in the order to photograph them (step 79.4, ADR-140): those in
	 * use before those switched off, then by the base product's chosen
	 * places (the first chosen place first, places not known after them,
	 * places not chosen last), else in the given order.
	 *
	 * @phpstan-param list<string> $skus
	 *
	 * @param string[]                  $skus     SKUs, in the base product's order.
	 * @param array<string, mixed>|null $provider The base product's provider data.
	 * @return list<string>
	 */
	public static function ranked( array $skus, ?array $provider ): array {
		$made_in = is_array( $provider['sku_regions'] ?? null ) ? $provider['sku_regions'] : array();
		$off     = self::off( $provider );
		$chosen  = array() === $made_in ? array() : self::of( $provider )['regions'];
		$order   = array();

		foreach ( array_values( array_unique( $skus ) ) as $index => $sku ) {
			$codes         = is_array( $made_in[ $sku ] ?? null ) ? array_values( array_filter( $made_in[ $sku ], 'is_string' ) ) : array();
			$order[ $sku ] = array( isset( $off[ $sku ] ) ? 1 : 0, self::rank( $codes, $chosen ) ?? count( $chosen ) + 1, $index );
		}

		uasort( $order, static fn( array $a, array $b ): int => $a <=> $b );

		return array_map( 'strval', array_keys( $order ) );
	}

	/**
	 * Whether an SKU can be used under a choice: always when preferring,
	 * else when it is made in a chosen place (or its places are not known).
	 *
	 * @phpstan-param list<string> $codes
	 * @phpstan-param list<string> $chosen
	 *
	 * @param string[] $codes  The SKU's codes.
	 * @param string[] $chosen The chosen places, in order.
	 * @param string   $mode   ONLY or PREFER.
	 */
	public static function allowed( array $codes, array $chosen, string $mode ): bool {
		return self::PREFER === $mode || null !== self::rank( $codes, $chosen );
	}

	/**
	 * How many SKUs can be used under a choice, from the counts per set of
	 * places (ProdigiScenes::place_counts()).
	 *
	 * @phpstan-param list<string> $chosen
	 *
	 * @param array<string, int> $counts SKUs by their places joined by a space ('' when not known).
	 * @param string[]           $chosen The chosen places, in order.
	 * @param string             $mode   ONLY or PREFER.
	 */
	public static function usable_count( array $counts, array $chosen, string $mode ): int {
		$usable = 0;

		foreach ( $counts as $places => $count ) {
			$codes = '' === (string) $places ? array() : explode( ' ', (string) $places );

			if ( self::allowed( $codes, $chosen, $mode ) ) {
				$usable += $count;
			}
		}

		return $usable;
	}

	/**
	 * A place's name for the administrator with its code: "EU (EU)",
	 * "Storbritannien (GB)"; the code alone when no name is known.
	 *
	 * @param string $place The place.
	 */
	public static function label( string $place ): string {
		$name = match ( $place ) {
			'EU'    => __( 'EU', 'merchboard' ),
			'GB'    => __( 'United Kingdom', 'merchboard' ),
			'US'    => __( 'USA', 'merchboard' ),
			'CA'    => __( 'Canada', 'merchboard' ),
			'AU'    => __( 'Australia', 'merchboard' ),
			'NZ'    => __( 'New Zealand', 'merchboard' ),
			'MX'    => __( 'Mexico', 'merchboard' ),
			'KR'    => __( 'South Korea', 'merchboard' ),
			'IN'    => __( 'India', 'merchboard' ),
			'BR'    => __( 'Brazil', 'merchboard' ),
			'JP'    => __( 'Japan', 'merchboard' ),
			'CN'    => __( 'China', 'merchboard' ),
			default => '',
		};

		/* translators: 1: a place's name, 2: its code. */
		return '' === $name ? $place : sprintf( __( '%1$s (%2$s)', 'merchboard' ), $name, $place );
	}

	/**
	 * Where an SKU is made, for the administrator: "EU", "EU (DE), GB" (a
	 * country is shown after its place); '' when not known.
	 *
	 * @phpstan-param list<string> $codes
	 *
	 * @param string[] $codes The SKU's codes.
	 */
	public static function made_in( array $codes ): string {
		$by_place = array();

		foreach ( $codes as $code ) {
			$code  = strtoupper( trim( $code ) );
			$place = self::place( $code );

			if ( 1 !== preg_match( self::CODE, $place ) ) {
				continue;
			}

			$by_place[ $place ] ??= array();

			if ( $code !== $place && ! in_array( $code, $by_place[ $place ], true ) ) {
				$by_place[ $place ][] = $code;
			}
		}

		$parts = array();

		foreach ( $by_place as $place => $countries ) {
			$parts[] = array() === $countries ? (string) $place : $place . ' (' . implode( ', ', $countries ) . ')';
		}

		return implode( ', ', $parts );
	}
}
