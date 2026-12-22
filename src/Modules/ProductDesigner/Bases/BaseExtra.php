<?php
/**
 * A base product's third choice, e.g. "Skærmbeskyttelse: Uden/Med".
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

use InvalidArgumentException;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 81 (ADR-143): one more choice beside the colour and the size, with
 * values that each add to the base price and may exist in only some sizes
 * (WOYC's phone cases have a screen protector for 18 of 92 models). The
 * first value is the standard: it exists in every size and is always offered.
 *
 * A value's price lives in the prices per size under its own key
 * (price_key()), so the shop's price, the giveaway levels and the settlement
 * of a sale all read it where they read a size's price.
 *
 * With `creator_chooses` the creator ticks the values a product offers (the
 * owner's default, 2026-12-22); otherwise every product offers them all.
 */
final readonly class BaseExtra {

	/**
	 * Fewest and most values; longest name of the choice or a value.
	 */
	public const MIN_VALUES = 2;

	public const MAX_VALUES = 10;

	public const MAX_NAME = 60;

	/**
	 * Joins a size and a value in a price key. A size cannot hold it:
	 * BaseProduct::size_name() removes control characters.
	 */
	public const SEPARATOR = "\x1F";

	/**
	 * Constructor.
	 *
	 * @phpstan-param list<array{key: string, name: string, units: int, sizes: list<string>|null}> $values
	 * @param string                                                                        $name            The choice's name, e.g. "Skærmbeskyttelse".
	 * @param array<array{key: string, name: string, units: int, sizes: list<string>|null}> $values          The values in order; the first is the standard. `units` is what it adds to the base price incl. VAT; `sizes` null is every size.
	 * @param bool                                                                          $creator_chooses Whether the creator ticks the values a product offers.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct( public string $name, public array $values, public bool $creator_chooses = true ) {
		if ( '' === trim( $name ) || mb_strlen( $name ) > self::MAX_NAME || count( $values ) < self::MIN_VALUES || count( $values ) > self::MAX_VALUES ) {
			throw new InvalidArgumentException( 'Invalid extra choice.' );
		}

		$keys  = array();
		$names = array();

		foreach ( $values as $index => $value ) {
			if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9-]{0,31}$/', $value['key'] ) || '' === trim( $value['name'] ) || mb_strlen( $value['name'] ) > self::MAX_NAME || $value['units'] < 0 ) {
				throw new InvalidArgumentException( 'Invalid value of the extra choice.' );
			}

			// The standard is in every size and costs the base price itself.
			if ( 0 === $index && ( null !== $value['sizes'] || 0 !== $value['units'] ) ) {
				throw new InvalidArgumentException( 'The first value is in every size at no extra price.' );
			}

			if ( null !== $value['sizes'] && ( array() === $value['sizes'] || count( $value['sizes'] ) !== count( array_unique( $value['sizes'] ) ) || in_array( '', $value['sizes'], true ) ) ) {
				throw new InvalidArgumentException( 'Invalid sizes of a value.' );
			}

			$keys[]  = $value['key'];
			$names[] = mb_strtolower( trim( $value['name'] ) );
		}

		if ( count( $keys ) !== count( array_unique( $keys ) ) || count( $names ) !== count( array_unique( $names ) ) ) {
			throw new InvalidArgumentException( 'Values of the extra choice must differ.' );
		}
	}

	/**
	 * The choice as stored, or null when the data is not a valid choice.
	 *
	 * @param mixed $data Decoded JSON.
	 */
	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || ! is_string( $data['name'] ?? null ) || ! is_array( $data['values'] ?? null ) ) {
			return null;
		}

		$values = array();

		foreach ( $data['values'] as $value ) {
			if ( ! is_array( $value ) || ! is_string( $value['key'] ?? null ) || ! is_string( $value['name'] ?? null ) ) {
				return null;
			}

			$sizes    = is_array( $value['sizes'] ?? null ) ? array_values( array_map( 'strval', array_filter( $value['sizes'], 'is_scalar' ) ) ) : null;
			$values[] = array(
				'key'   => $value['key'],
				'name'  => $value['name'],
				'units' => SalesAmount::parse( is_scalar( $value['price'] ?? null ) ? (string) $value['price'] : '0' ),
				'sizes' => $sizes,
			);
		}

		$chooses = $data['creator_chooses'] ?? true;

		try {
			return new self( $data['name'], $values, false !== $chooses );
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * The choice as stored (prices as decimal strings, as elsewhere).
	 *
	 * @return array{name: string, creator_chooses: bool, values: list<array{key: string, name: string, price: string, sizes: list<string>|null}>}
	 */
	public function to_array(): array {
		return array(
			'name'            => $this->name,
			'creator_chooses' => $this->creator_chooses,
			'values'          => array_map(
				static fn( array $value ): array => array(
					'key'   => $value['key'],
					'name'  => $value['name'],
					'price' => SalesAmount::format( $value['units'] ),
					'sizes' => $value['sizes'],
				),
				$this->values
			),
		);
	}

	/**
	 * The standard value's key.
	 */
	public function first(): string {
		return $this->values[0]['key'];
	}

	/**
	 * Every value's key, in order.
	 *
	 * @return list<string>
	 */
	public function keys(): array {
		return array_column( $this->values, 'key' );
	}

	/**
	 * A value by its key, or null.
	 *
	 * @param string $key Key.
	 * @return array{key: string, name: string, units: int, sizes: list<string>|null}|null
	 */
	public function value( string $key ): ?array {
		foreach ( $this->values as $value ) {
			if ( $value['key'] === $key ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * The values a product offers: the chosen ones in the choice's order, the
	 * standard always; every value without a choice or when the creator does
	 * not choose.
	 *
	 * @param list<string>|null $chosen Keys the creator ticked; null for all.
	 * @return list<string>
	 */
	public function offered( ?array $chosen ): array {
		$keys = $this->keys();

		if ( null === $chosen || ! $this->creator_chooses ) {
			return $keys;
		}

		return array_values( array_filter( $keys, fn( string $key ): bool => $key === $this->first() || in_array( $key, $chosen, true ) ) );
	}

	/**
	 * The offered values that exist in a size.
	 *
	 * @param string            $size   Size.
	 * @param list<string>|null $chosen Keys the creator ticked; null for all.
	 * @return list<string>
	 */
	public function in_size( string $size, ?array $chosen = null ): array {
		return array_values(
			array_filter(
				$this->offered( $chosen ),
				function ( string $key ) use ( $size ): bool {
					$sizes = $this->value( $key )['sizes'] ?? null;

					return null === $sizes || in_array( $size, $sizes, true );
				}
			)
		);
	}

	/**
	 * The key of a size with a value in the prices per size: the size itself
	 * for the standard value.
	 *
	 * @param string $size  Size.
	 * @param string $value Value key.
	 */
	public function price_key( string $size, string $value ): string {
		return $value === $this->first() || '' === $value ? $size : $size . self::SEPARATOR . $value;
	}

	/**
	 * The choice with other surcharges for some values (a planned increase,
	 * ADR-094); the standard keeps none, and unknown keys are left out.
	 *
	 * @param array<string, int> $units Surcharge by value key.
	 */
	public function with_units( array $units ): self {
		$values = $this->values;

		foreach ( $values as $index => $value ) {
			if ( 0 < $index && isset( $units[ $value['key'] ] ) && $units[ $value['key'] ] >= 0 ) {
				$values[ $index ]['units'] = $units[ $value['key'] ];
			}
		}

		return new self( $this->name, $values, $this->creator_chooses );
	}

	/**
	 * The choice with only the sizes the base product has: a value left
	 * without sizes is dropped; null when fewer than two values remain.
	 *
	 * @param string[] $sizes The base product's sizes.
	 */
	public function within( array $sizes ): ?self {
		$values = array();

		foreach ( $this->values as $value ) {
			if ( null !== $value['sizes'] ) {
				$value['sizes'] = array_values( array_intersect( $value['sizes'], $sizes ) );

				if ( array() === $value['sizes'] ) {
					continue;
				}
			}

			$values[] = $value;
		}

		return count( $values ) < self::MIN_VALUES ? null : new self( $this->name, $values, $this->creator_chooses );
	}
}
