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
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;

defined( 'ABSPATH' ) || exit;

/**
 * A designer product keeps its stored name when its base product is
 * renamed (DesignerBaseRename), so the creator's addition is found with the
 * base product's former names too, whatever the hyphens, spaces and case,
 * and also when the creator has had another name. Otherwise the designer showed the whole stored name as the addition,
 * and saving doubled it: "Creator Zip-Hoodie - Creator Zip Hoodie" (the
 * owner, 2026-12-30).
 */
class DesignerBaseNames {

	/**
	 * The names already read, by base product and its current name.
	 *
	 * @var array<string, list<string>>
	 */
	private array $read = array();

	/**
	 * Whether a creator has had another name, by creator.
	 *
	 * @var array<int, bool>
	 */
	private array $renamed = array();

	/**
	 * Constructor.
	 *
	 * @param AuditRepository $history The base products' former names.
	 */
	public function __construct( private AuditRepository $history ) {
	}

	/**
	 * The creator's addition in a stored name, '' for none, also when the
	 * name has a former name of the base product or the creator, or an old
	 * name was saved as the addition.
	 *
	 * @param string      $title   The stored name.
	 * @param Creator     $creator The creator.
	 * @param BaseProduct $base    Base product.
	 */
	public function addition( string $title, Creator $creator, BaseProduct $base ): string {
		$name     = $creator->display_name;
		$addition = DesignerNames::postfix( $title, DesignerNames::prefix( $name, $base->name ), $base->name );

		// The usual name: nothing old in it.
		if ( '' === $addition || ( $addition !== $title && ! str_starts_with( DesignerNames::key( $addition ), DesignerNames::key( $name ) ) ) ) {
			return $addition;
		}

		try {
			// Only a whole stored name can begin with a former name of the creator.
			return DesignerNames::known_addition( $addition, $name, $this->names( $base ), $addition === $title && $this->renamed( $creator->id ) ) ?? $addition;
		} catch ( DatabaseException ) {
			return $addition;
		}
	}

	/**
	 * A stored name with the creator's and the base product's current names,
	 * or null when it has them already or cannot be recognised.
	 *
	 * @param string      $title   The stored name.
	 * @param Creator     $creator The creator.
	 * @param BaseProduct $base    Base product.
	 * @throws DatabaseException When the audit log cannot be read.
	 */
	public function current( string $title, Creator $creator, BaseProduct $base ): ?string {
		$wanted = DesignerBaseRename::wanted( $title, $creator->display_name, $base->name, $this->names( $base ), $this->renamed( $creator->id ) );

		return '' === $wanted ? null : $wanted;
	}

	/**
	 * The base product's names (of()), read once in a request.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<string>
	 * @throws DatabaseException When the audit log cannot be read.
	 */
	public function names( BaseProduct $base ): array {
		return $this->read[ (int) $base->id . '|' . $base->name ] ??= self::of( $this->history, $base );
	}

	/**
	 * Whether a creator has had another name, read once in a request.
	 *
	 * @param int $creator_id Creator.
	 * @throws DatabaseException When the audit log cannot be read.
	 */
	private function renamed( int $creator_id ): bool {
		return $this->renamed[ $creator_id ] ??= $this->history->creator_renamed( $creator_id );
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
