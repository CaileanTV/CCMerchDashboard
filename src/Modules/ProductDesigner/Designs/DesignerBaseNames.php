<?php
/**
 * The names a base product has had.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;

defined( 'ABSPATH' ) || exit;

/**
 * A designer product keeps its stored name when its base product is
 * renamed (DesignerBaseRename), so the creator's addition is found with the
 * base product's former names too, and whatever the hyphens, spaces and
 * case. Otherwise the designer showed the whole stored name as the addition,
 * and saving doubled it: "Creator Zip-Hoodie - Creator Zip Hoodie" (the
 * owner, 2026-12-30).
 */
class DesignerBaseNames {

	/**
	 * The names already read, by base product.
	 *
	 * @var array<int, list<string>>
	 */
	private array $read = array();

	/**
	 * Constructor.
	 *
	 * @param AuditRepository $history The base products' former names.
	 */
	public function __construct( private AuditRepository $history ) {
	}

	/**
	 * The creator's addition in a stored name, '' for none, also when the
	 * name has a former name of the base product or an old name was saved as
	 * the addition.
	 *
	 * @param string      $title   The stored name.
	 * @param string      $creator The creator's name.
	 * @param BaseProduct $base    Base product.
	 */
	public function addition( string $title, string $creator, BaseProduct $base ): string {
		$addition = DesignerNames::postfix( $title, DesignerNames::prefix( $creator, $base->name ), $base->name );

		// Only a name that begins with the creator's can be an old whole name.
		if ( '' === DesignerNames::key( $creator ) || ! str_starts_with( DesignerNames::key( $addition ), DesignerNames::key( $creator ) ) ) {
			return $addition;
		}

		$id = (int) $base->id;

		try {
			$this->read[ $id ] ??= self::of( $this->history, $base );
		} catch ( DatabaseException ) {
			return $addition;
		}

		return DesignerNames::known_addition( $addition, $creator, $this->read[ $id ] ) ?? $addition;
	}

	/**
	 * The base product's names: the current one and those the audit log
	 * holds, longest first (a longer old name wins over a shorter one it
	 * starts with).
	 *
	 * @param AuditRepository $history Audit log.
	 * @param BaseProduct     $base    Base product.
	 * @return list<string>
	 * @throws DatabaseException When the audit log cannot be read.
	 */
	public static function of( AuditRepository $history, BaseProduct $base ): array {
		$names = array( $base->name );

		foreach ( array( AuditAction::DesignerBaseCreated, AuditAction::DesignerBaseChanged ) as $action ) {
			foreach ( $history->contexts( $action, 'base_id', (int) $base->id ) as $context ) {
				if ( is_string( $context['base_name'] ?? null ) && '' !== trim( $context['base_name'] ) ) {
					$names[] = trim( $context['base_name'] );
				}
			}
		}

		$names = array_values( array_unique( $names ) );
		usort( $names, static fn( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

		return $names;
	}
}
