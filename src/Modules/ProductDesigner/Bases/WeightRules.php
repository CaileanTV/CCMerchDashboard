<?php
/**
 * The weight rules of base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

use MerchBoard\Core\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Guesses the shipping weight of a base product from its name (phase 71).
 *
 * The rules are the administrator's text (Settings::DESIGNER_WEIGHT_RULES),
 * one rule per line: `word|word = kg`, such as `flaske|bottle = 0.35`. The
 * first rule with a word in the name wins, so a more precise rule goes
 * before a wider one (`led-musemåtte` before `musemåtte`). A word counts at
 * the start of a word of the name, so `sok` finds "Sokker" and `tee` does not
 * find "Stainless steel"; a word of four or more letters also counts at the
 * end of one, for Danish compounds such as "Vandflaske" and "Kaffekrus".
 * Case does not matter, and æ, ø and å are letters.
 */
final class WeightRules {

	/**
	 * A word of at least this length also counts at the end of a word.
	 */
	private const END_LENGTH = 4;

	/**
	 * The rules of a text. Lines that are not rules are skipped.
	 *
	 * @param string $text The rules.
	 * @return list<array{words: list<string>, grams: int}>
	 */
	public static function parse( string $text ): array {
		$rules = array();

		foreach ( self::lines( $text ) as $line ) {
			$rule = self::rule( $line );

			if ( null !== $rule ) {
				$rules[] = $rule;
			}
		}

		return $rules;
	}

	/**
	 * The numbers (from 1) of the lines that are neither empty nor a rule.
	 *
	 * @param string $text The rules.
	 * @return list<int>
	 */
	public static function invalid_lines( string $text ): array {
		$invalid = array();

		foreach ( self::lines( $text ) as $index => $line ) {
			if ( '' !== $line && null === self::rule( $line ) ) {
				$invalid[] = $index + 1;
			}
		}

		return $invalid;
	}

	/**
	 * The text in one form: trimmed lines with ` = ` and `|` without spaces
	 * around them, and the weight with a point.
	 *
	 * @param string $text The rules; every line must be a rule or empty.
	 */
	public static function normalize( string $text ): string {
		$lines = array();

		foreach ( self::parse( $text ) as $rule ) {
			$lines[] = implode( '|', $rule['words'] ) . ' = ' . self::kg( $rule['grams'] );
		}

		return implode( "\n", $lines );
	}

	/**
	 * The weight in grams the rules give a name; null when no rule fits.
	 *
	 * @param string      $name  The base product's name.
	 * @param string|null $rules The rules; null for the stored ones.
	 */
	public static function guess( string $name, ?string $rules = null ): ?int {
		$name = mb_strtolower( $name );

		foreach ( self::parse( $rules ?? Settings::designer_weight_rules() ) as $rule ) {
			foreach ( $rule['words'] as $word ) {
				if ( self::contains( $name, $word ) ) {
					return $rule['grams'];
				}
			}
		}

		return null;
	}

	/**
	 * Grams of a weight in kg such as `0.35` or `0,35`; null when it is not
	 * 0.001–100 kg with at most three decimals.
	 *
	 * @param string $kg The weight.
	 */
	public static function grams( string $kg ): ?int {
		$text = str_replace( ',', '.', trim( $kg ) );

		if ( 1 !== preg_match( '/^\d{1,3}(\.\d{1,3})?$/', $text ) ) {
			return null;
		}

		$grams = (int) round( (float) $text * 1000 );

		return $grams >= 1 && $grams <= BaseProduct::MAX_WEIGHT_GRAMS ? $grams : null;
	}

	/**
	 * A weight in grams as kg with a point and no trailing zeros, such as
	 * `0.35` or `1`.
	 *
	 * @param int $grams The weight.
	 */
	public static function kg( int $grams ): string {
		return rtrim( rtrim( number_format( $grams / 1000, 3, '.', '' ), '0' ), '.' );
	}

	/**
	 * The trimmed lines of a text.
	 *
	 * @param string $text The rules.
	 * @return list<string>
	 */
	private static function lines( string $text ): array {
		$lines = preg_split( '/\r\n|\r|\n/', $text );

		return array_map( 'trim', false === $lines ? array() : $lines );
	}

	/**
	 * One rule, or null when the line is not one.
	 *
	 * @param string $line A trimmed line.
	 * @return array{words: list<string>, grams: int}|null
	 */
	private static function rule( string $line ): ?array {
		$at = strrpos( $line, '=' );

		if ( false === $at ) {
			return null;
		}

		$grams = self::grams( substr( $line, $at + 1 ) );
		$words = array_values( array_unique( array_filter( array_map( static fn( string $word ): string => trim( (string) preg_replace( '/\s+/u', ' ', $word ) ), explode( '|', mb_strtolower( substr( $line, 0, $at ) ) ) ), static fn( string $word ): bool => '' !== $word ) ) );

		return null === $grams || array() === $words ? null : array(
			'words' => $words,
			'grams' => $grams,
		);
	}

	/**
	 * Whether a word of a rule stands at the start of a word of the name, or,
	 * when it has four or more letters, at the end of one.
	 *
	 * @param string $name A lower-case name.
	 * @param string $word A lower-case word.
	 */
	private static function contains( string $name, string $word ): bool {
		$quoted = preg_quote( $word, '/' );

		if ( 1 === preg_match( '/(?<![\p{L}\p{N}])' . $quoted . '/u', $name ) ) {
			return true;
		}

		return mb_strlen( $word ) >= self::END_LENGTH && 1 === preg_match( '/' . $quoted . '(?![\p{L}\p{N}])/u', $name );
	}
}
