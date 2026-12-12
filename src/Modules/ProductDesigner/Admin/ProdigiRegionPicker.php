<?php
/**
 * The "Production location" choice of Prodigi's variants.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;

defined( 'ABSPATH' ) || exit;

/**
 * Step 79.3 (ADR-139): one multi-select in three places (the Prodigi
 * settings, the top of the import list and each base product). Each place
 * is a tick box with its Danish name and code; the order of the list is the
 * priority, changed with up and down arrows. "Choose all" and "Clear" tick
 * or untick every place. The form sends the ticked places in the list's
 * order (`prodigi_regions[]`) and the mode (`prodigi_region_mode`). The
 * server refuses a choice without places; the script says so before the
 * form is sent. Without the script the boxes work, only the order is fixed.
 * Only administrators see it.
 */
final class ProdigiRegionPicker {

	public const SCRIPT = 'merchboard-prodigi-regions';

	/**
	 * Loads the script (once per page).
	 */
	public static function enqueue(): void {
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/js/prodigi-regions.js', dirname( __DIR__, 4 ) . '/merchboard.php' ), array(), defined( 'MERCHBOARD_VERSION' ) ? (string) constant( 'MERCHBOARD_VERSION' ) : false, true );
	}

	/**
	 * The places to show: the chosen ones first in their order, then the
	 * other places of the data.
	 *
	 * @phpstan-param list<string> $options
	 * @phpstan-param list<string> $chosen
	 *
	 * @param string[] $options The places of the data, in ProdigiRegions::options() order.
	 * @param string[] $chosen  The chosen places, in order.
	 * @return list<string>
	 */
	public static function ordered( array $options, array $chosen ): array {
		return array_values( array_unique( array_merge( $chosen, $options ) ) );
	}

	/**
	 * Prints the choice. Everything is escaped.
	 *
	 * @phpstan-param list<string> $options
	 * @phpstan-param list<string> $chosen
	 *
	 * @param string   $id      The element's id.
	 * @param string[] $options The places of the data.
	 * @param string[] $chosen  The chosen places, in order.
	 * @param string   $mode    ProdigiRegions::ONLY or PREFER.
	 * @param string   $filter  The id of a list to filter at once (the import list); '' for none.
	 */
	public static function render( string $id, array $options, array $chosen, string $mode, string $filter = '' ): void {
		self::enqueue();

		echo '<fieldset class="merchboard-prodigi-regions" id="' . esc_attr( $id ) . '"'
			. ( '' === $filter ? '' : ' data-filter="' . esc_attr( $filter ) . '"' )
			. ' data-empty="' . esc_attr__( 'Choose at least one production location.', 'merchboard' ) . '"'
			. ' data-up="' . esc_attr__( 'Move up', 'merchboard' ) . '" data-down="' . esc_attr__( 'Move down', 'merchboard' ) . '">';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Production location', 'merchboard' ) . '</legend>';
		echo '<ol style="margin:0 0 6px 1.5em">';

		foreach ( self::ordered( $options, $chosen ) as $place ) {
			echo '<li data-place="' . esc_attr( $place ) . '" style="margin:2px 0"><label><input type="checkbox" name="prodigi_regions[]" value="' . esc_attr( $place ) . '"' . checked( in_array( $place, $chosen, true ), true, false ) . '> ' . esc_html( ProdigiRegions::label( $place ) ) . '</label>';
			echo ' <button type="button" class="button-link" data-move="up" aria-label="' . esc_attr__( 'Move up', 'merchboard' ) . '">&uarr;</button>';
			echo ' <button type="button" class="button-link" data-move="down" aria-label="' . esc_attr__( 'Move down', 'merchboard' ) . '">&darr;</button></li>';
		}

		echo '</ol>';
		echo '<p style="margin:0 0 6px"><button type="button" class="button button-small" data-all="1">' . esc_html__( 'Choose all', 'merchboard' ) . '</button> ';
		echo '<button type="button" class="button button-small" data-clear="1">' . esc_html__( 'Clear', 'merchboard' ) . '</button></p>';
		echo '<p class="merchboard-prodigi-regions-error" role="alert" style="color:#b32d2e;margin:0 0 6px" hidden></p>';
		echo '<p style="margin:0"><label><input type="radio" name="prodigi_region_mode" value="' . esc_attr( ProdigiRegions::ONLY ) . '"' . checked( ProdigiRegions::PREFER !== $mode, true, false ) . '> ' . esc_html__( 'Only the chosen', 'merchboard' ) . '</label> &nbsp; ';
		echo '<label><input type="radio" name="prodigi_region_mode" value="' . esc_attr( ProdigiRegions::PREFER ) . '"' . checked( ProdigiRegions::PREFER === $mode, true, false ) . '> ' . esc_html__( 'Prefer the chosen', 'merchboard' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'The order is the priority: the first location is preferred. "Only the chosen" offers only variants made there; "Prefer the chosen" offers all, made in the chosen locations first. A location in the EU (e.g. DE) counts as EU. Customers never see where a product is made.', 'merchboard' ) . '</p>';
		echo '</fieldset>';
	}
}
