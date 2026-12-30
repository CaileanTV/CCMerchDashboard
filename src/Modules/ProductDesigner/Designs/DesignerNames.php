<?php
/**
 * The name of a designer product.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

defined( 'ABSPATH' ) || exit;

/**
 * A designer product is named after its creator and base product, which the
 * creator cannot change, and an optional addition of their own, so they can
 * have several of the same base product (the owner's choice, 2026-10-31):
 * "Creator Base product - Addition", with " - " before an addition (the
 * owner's choice 2026-11-08, ADR-102; DesignerNameSeparator updates the
 * names from before). The version stores the whole name.
 */
final class DesignerNames {

	/**
	 * What stands between the fixed part and the creator's addition.
	 */
	public const SEPARATOR = ' - ';

	/**
	 * The part of a name the creator cannot change.
	 *
	 * @param string $creator The creator's name.
	 * @param string $base    The base product's name.
	 */
	public static function prefix( string $creator, string $base ): string {
		return trim( $creator . ' ' . $base );
	}

	/**
	 * A whole name: the fixed part, then " - " and the addition, if any.
	 *
	 * @param string $prefix  The fixed part.
	 * @param string $postfix The creator's addition.
	 */
	public static function full( string $prefix, string $postfix ): string {
		$postfix = self::addition( $postfix );

		return '' === $postfix ? trim( $prefix ) : trim( $prefix ) . self::SEPARATOR . $postfix;
	}

	/**
	 * The creator's addition in a stored name, with or without " - " before
	 * it. A name from before the rule is taken whole, unless it is the base
	 * product's own.
	 *
	 * @param string $title  The stored name.
	 * @param string $prefix The fixed part.
	 * @param string $base   The base product's name.
	 */
	public static function postfix( string $title, string $prefix, string $base ): string {
		if ( $title === $prefix || $title === $base ) {
			return '';
		}

		foreach ( array( $prefix . self::SEPARATOR, $prefix . ' ' ) as $start ) {
			if ( str_starts_with( $title, $start ) ) {
				return self::addition( substr( $title, strlen( $start ) ) );
			}
		}

		return $title;
	}

	/**
	 * The creator's addition in a name that begins with the creator's name
	 * and one of the base product's names, or null when it does not. An
	 * addition that is itself such a name (an old name saved as the
	 * addition) is taken apart too. Names are compared by key().
	 *
	 * @param string   $title   The name.
	 * @param string   $creator The creator's name.
	 * @param string[] $names   The base product's names, longest first.
	 * @param bool     $renamed Whether the creator has had another name: then what stands before the base product's name is that name.
	 */
	public static function known_addition( string $title, string $creator, array $names, bool $renamed = false ): ?string {
		$parts = explode( self::SEPARATOR, $title );

		foreach ( $names as $name ) {
			$prefix = self::key( self::prefix( $creator, $name ) );

			if ( '' === $prefix ) {
				continue;
			}

			// A base product's name may hold " - " itself: the longest start that is the name.
			for ( $length = count( $parts ); $length > 0; $length-- ) {
				if ( self::key( implode( self::SEPARATOR, array_slice( $parts, 0, $length ) ) ) !== $prefix ) {
					continue;
				}

				$addition = implode( self::SEPARATOR, array_slice( $parts, $length ) );

				// Without a creator's name an addition may well be a product's name.
				return '' === $creator ? $addition : ( self::known_addition( $addition, $creator, $names ) ?? $addition );
			}
		}

		if ( ! $renamed ) {
			return null;
		}

		$count = count( $parts );

		foreach ( $names as $name ) {
			$base = self::key( $name );

			// The shortest start that ends with the base product's name: the rest may name it again.
			for ( $length = 1; '' !== $base && $length <= $count; $length++ ) {
				$start = self::key( implode( self::SEPARATOR, array_slice( $parts, 0, $length ) ) );

				if ( $start !== $base && str_ends_with( $start, $base ) ) {
					$addition = implode( self::SEPARATOR, array_slice( $parts, $length ) );

					return self::known_addition( $addition, $creator, $names ) ?? $addition;
				}
			}
		}

		return null;
	}

	/**
	 * A name to compare by: its letters and digits only, in lower case, so
	 * "Zip-Hoodie" and "Zip Hoodie" are the same name.
	 *
	 * @param string $name The name.
	 */
	public static function key( string $name ): string {
		return mb_strtolower( (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $name ) );
	}

	/**
	 * An addition without the dashes and spaces it may start with, so a
	 * dash the creator typed is not doubled.
	 *
	 * @param string $postfix The addition.
	 */
	private static function addition( string $postfix ): string {
		return trim( (string) preg_replace( '/^[\s\-\x{2013}\x{2014}]+/u', '', trim( $postfix ) ) );
	}
}
