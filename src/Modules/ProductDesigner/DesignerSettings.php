<?php
/**
 * The product designer's switches.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\Bases\WeightRules;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;

defined( 'ABSPATH' ) || exit;

/**
 * The kill switches of the product designer (ADR-080), Printful (ADR-081),
 * Gelato (ADR-082), Prodigi (ADR-084), Printify (ADR-087) and Podbase (ADR-147). All are off by default. Only users with
 * `merchboard_manage_designer` change them, and every changed switch is
 * audited (`settings_updated`) in the same transaction as the option.
 */
class DesignerSettings {

	/**
	 * The switches, in the order shown.
	 */
	public const SWITCHES = array( Settings::DESIGNER_ENABLED, Settings::PRINTFUL_ENABLED, Settings::GELATO_ENABLED, Settings::GELATO_STITCHED, Settings::PRODIGI_ENABLED, Settings::PRINTIFY_ENABLED, Settings::PODBASE_ENABLED );

	/**
	 * After a commit that changed the weight rules (phase 71).
	 */
	public const WEIGHT_RULES_CHANGED = 'merchboard_designer_weight_rules_changed';

	/**
	 * Constructor.
	 *
	 * @param AuditTrail  $audit       Audit trail.
	 * @param Transaction $transaction Transaction.
	 */
	public function __construct( private AuditTrail $audit, private Transaction $transaction ) {
	}

	/**
	 * Saves the switches.
	 *
	 * @param array<string, bool> $values Switch => on, for keys of SWITCHES (others are ignored; missing ones are off).
	 * @return list<string> The switches that changed.
	 * @throws DesignerException When the current user may not manage the designer.
	 * @throws DatabaseException When the change cannot be stored (nothing is kept).
	 */
	public function save( array $values ): array {
		self::authorize();

		$settings = Settings::all();
		$changed  = array();

		foreach ( self::SWITCHES as $key ) {
			$value = true === ( $values[ $key ] ?? false );

			if ( $settings[ $key ] !== $value ) {
				$changed[ $key ]  = array( $settings[ $key ], $value );
				$settings[ $key ] = $value;
			}
		}

		if ( array() === $changed ) {
			return array();
		}

		$this->transaction->run(
			function () use ( $settings, $changed ): void {
				foreach ( $changed as $key => [ $previous, $value ] ) {
					$this->audit->record(
						AuditAction::SettingsUpdated,
						null,
						array(
							'setting'        => $key,
							'previous_value' => $previous,
							'value'          => $value,
						)
					);
				}

				if ( ! Settings::save( $settings ) ) {
					throw new DatabaseException( 'Could not save settings.' );
				}
			}
		);

		return array_keys( $changed );
	}

	/**
	 * Saves the rows of an uploaded CSV of Podbase's print sizes, used instead
	 * of the plugin's own (ADR-148); null goes back to the plugin's own.
	 * Audited with the number of rows; base products change at their next
	 * import only.
	 *
	 * @param list<list<string>>|null $rows Rows from PodbaseSpecs::csv_rows(), or null.
	 * @return bool Whether something changed.
	 * @throws DesignerException When the user may not.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function save_podbase_specs( ?array $rows ): bool {
		self::authorize();

		if ( null === $rows && false === get_option( PodbaseSpecs::OPTION, false ) ) {
			return false;
		}

		$this->transaction->run(
			function () use ( $rows ): void {
				$this->audit->record(
					AuditAction::SettingsUpdated,
					null,
					array(
						'setting' => 'podbase_specs',
						'value'   => null === $rows ? 'removed' : count( $rows ),
					)
				);

				if ( null === $rows ) {
					delete_option( PodbaseSpecs::OPTION );

					return;
				}

				update_option(
					PodbaseSpecs::OPTION,
					array(
						'format' => PodbaseSpecs::FORMAT,
						'date'   => gmdate( 'Y-m-d' ),
						'rows'   => $rows,
					),
					false
				);
			}
		);

		PodbaseSpecs::reset();

		return true;
	}

	/**
	 * The dpi of Podbase's "Full file area" files, checked (ADR-148).
	 *
	 * @param mixed $dpi A whole number, or its digits as text.
	 * @return int The dpi.
	 * @throws DesignerException When it is not within Settings::PODBASE_DPI_MIN and _MAX.
	 */
	public static function check_podbase_dpi( mixed $dpi ): int {
		$dpi = is_string( $dpi ) && 1 === preg_match( '/^\d{1,5}$/D', trim( $dpi ) ) ? (int) trim( $dpi ) : $dpi;

		if ( ! Settings::valid_podbase_dpi( $dpi ) || ! is_int( $dpi ) ) {
			throw new DesignerException( DesignerException::PODBASE_DPI );
		}

		return $dpi;
	}

	/**
	 * Saves the dpi of Podbase's "Full file area" print files (ADR-148). It
	 * counts from the next import; base products keep their sizes.
	 *
	 * @param mixed $dpi A whole number within Settings::PODBASE_DPI_MIN and _MAX (digits as text are read).
	 * @return bool Whether it changed.
	 * @throws DesignerException When the user may not or the dpi is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function save_podbase_dpi( mixed $dpi ): bool {
		self::authorize();

		$dpi = self::check_podbase_dpi( $dpi );

		$settings = Settings::all();
		$previous = $settings[ Settings::PODBASE_FULL_DPI ];

		if ( $previous === $dpi ) {
			return false;
		}

		$settings[ Settings::PODBASE_FULL_DPI ] = $dpi;

		$this->transaction->run(
			function () use ( $settings, $previous, $dpi ): void {
				$this->audit->record(
					AuditAction::SettingsUpdated,
					null,
					array(
						'setting'        => Settings::PODBASE_FULL_DPI,
						'previous_value' => $previous,
						'value'          => $dpi,
					)
				);

				if ( ! Settings::save( $settings ) ) {
					throw new DatabaseException( 'Could not save settings.' );
				}
			}
		);

		return true;
	}

	/**
	 * Saves the weight rules of base products (phase 71), in one form
	 * (WeightRules::normalize()), audited in the same transaction. After a
	 * change, WEIGHT_RULES_CHANGED gives base products without a weight the
	 * new rules' weight.
	 *
	 * @param string $text The rules, one per line.
	 * @return bool Whether they changed.
	 * @throws DesignerException When the user may not, or a line is not a rule.
	 * @throws DatabaseException When the change cannot be stored (nothing is kept).
	 */
	public function save_weight_rules( string $text ): bool {
		self::authorize();
		self::check_weight_rules( $text );

		$rules    = WeightRules::normalize( $text );
		$settings = Settings::all();

		if ( $settings[ Settings::DESIGNER_WEIGHT_RULES ] === $rules ) {
			return false;
		}

		$settings[ Settings::DESIGNER_WEIGHT_RULES ] = $rules;

		$this->transaction->run(
			function () use ( $settings, $rules ): void {
				$this->audit->record( AuditAction::DesignerWeightRulesChanged, null, array( 'rules' => count( WeightRules::parse( $rules ) ) ) );

				if ( ! Settings::save( $settings ) ) {
					throw new DatabaseException( 'Could not save settings.' );
				}
			}
		);

		do_action( 'merchboard_designer_weight_rules_changed' );

		return true;
	}

	/**
	 * Saves where Prodigi's variants may be made, in order of priority, and
	 * the mode (ADR-139), audited in the same transaction. At least one place
	 * must be chosen; a refused choice changes nothing.
	 *
	 * @param mixed $regions The chosen places, in order.
	 * @param mixed $mode    ProdigiRegions::ONLY or PREFER.
	 * @return bool Whether they changed.
	 * @throws DesignerException When the user may not, or no place is chosen.
	 * @throws DatabaseException When the change cannot be stored (nothing is kept).
	 */
	public function save_prodigi_regions( mixed $regions, mixed $mode ): bool {
		self::authorize();

		$regions  = ProdigiRegions::chosen( $regions );
		$mode     = ProdigiRegions::mode( $mode );
		$settings = Settings::all();

		if ( $settings[ Settings::PRODIGI_REGIONS ] === $regions && $settings[ Settings::PRODIGI_REGION_MODE ] === $mode ) {
			return false;
		}

		$previous                                  = array( $settings[ Settings::PRODIGI_REGIONS ], $settings[ Settings::PRODIGI_REGION_MODE ] );
		$settings[ Settings::PRODIGI_REGIONS ]     = $regions;
		$settings[ Settings::PRODIGI_REGION_MODE ] = $mode;

		$this->transaction->run(
			function () use ( $settings, $previous, $regions, $mode ): void {
				$this->audit->record(
					AuditAction::SettingsUpdated,
					null,
					array(
						'setting'        => Settings::PRODIGI_REGIONS,
						'previous_value' => implode( ',', $previous[0] ) . ' ' . $previous[1],
						'value'          => implode( ',', $regions ) . ' ' . $mode,
					)
				);

				if ( ! Settings::save( $settings ) ) {
					throw new DatabaseException( 'Could not save settings.' );
				}
			}
		);

		return true;
	}

	/**
	 * Refuses weight rules that cannot be stored or have a line that is not
	 * a rule. The length counts a browser's CRLF as one character and is
	 * checked again in the stored form, so rules accepted here are never
	 * replaced by the defaults when they are saved (review 2.13.0).
	 *
	 * @param string $text The rules.
	 * @throws DesignerException When they are refused.
	 */
	public static function check_weight_rules( string $text ): void {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		if ( ! Settings::valid_weight_rules( $text ) || array() !== WeightRules::invalid_lines( $text ) || ! Settings::valid_weight_rules( WeightRules::normalize( $text ) ) ) {
			throw new DesignerException( DesignerException::WEIGHT_RULES );
		}
	}

	/**
	 * Requires `merchboard_manage_designer`.
	 *
	 * @throws DesignerException When the current user lacks it.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			throw new DesignerException( DesignerException::NOT_AUTHORIZED );
		}
	}
}
