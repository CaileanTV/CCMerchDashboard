<?php
/**
 * Creating, changing and deleting base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Bases;

use InvalidArgumentException;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariations;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\ImageProbe;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseApi;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseShapes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiScenes;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;
use MerchBoard\Modules\WooCommerce\Pricing\PricingMath;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use OverflowException;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * The only write path of base products (ADR-080 pkt. 2), for
 * `merchboard_manage_designer`, each change audited in the same
 * transaction as the row.
 *
 * - **Template layers** are PNG files, stored before the transaction and
 *   recorded inside it; when the change is refused they are deleted again.
 *   All layers of a side have the same size, which is the template's size.
 *   A replaced or removed layer is deleted after the change is stored.
 * - **Version:** a change of a side's template or print area raises
 *   `version`; designs made on an earlier version must be saved and sent
 *   again. A new base price does not (step 30.11): it fires
 *   `merchboard_designer_base_price_changed` after the commit, and the
 *   designer products in the shop are repriced (DesignerRepricing). A
 *   higher price of a base product creators design on waits 14 days
 *   (ADR-094, BasePriceSchedule): the row keeps the prices, and the new set
 *   is planned instead.
 * - **Status:** a new base product is a draft; it is activated only with
 *   colours, sizes and sides. A base product with designs is never
 *   deleted; it is retired (step 30.11, final): `merchboard_designer_base_retired`
 *   takes its products out of the shop (DesignerRetirement). A retired base
 *   product cannot be changed or activated again.
 */
class BaseProductService {

	/**
	 * Fired after a base product's price changed: `( int $base_id )`.
	 */
	public const PRICE_CHANGED = 'merchboard_designer_base_price_changed';

	/**
	 * Most creators chosen for one base product (phase 80).
	 */
	private const MAX_CHOSEN = 5000;

	/**
	 * After a commit that changed a base product's product tags (ADR-100):
	 * its products in the shop get them (DesignerTagSync).
	 */
	public const TAGS_CHANGED = 'merchboard_designer_base_tags_changed';

	/**
	 * After a commit that changed a base product's weight (phase 71): its
	 * products in the shop get it (DesignerWeightSync).
	 */
	public const WEIGHT_CHANGED = 'merchboard_designer_base_weight_changed';

	/**
	 * After a commit that changed which of a Prodigi base product's variants
	 * may be used (step 79.3, its production locations): its products in the
	 * shop show and hide their variations (DesignerVariantSync).
	 */
	public const VARIANTS_CHANGED = 'merchboard_designer_base_variants_changed';

	/**
	 * Fired after a base product was retired: `( int $base_id )`.
	 */
	public const RETIRED = 'merchboard_designer_base_retired';

	/**
	 * Fired after a commit that activated a base product for designs (phase
	 * 75: the product wishes made as it): `( int $base_id )`.
	 */
	public const ACTIVATED = 'merchboard_designer_base_activated';

	/**
	 * The longest side of the administrator's catalog image (phase 65): the
	 * dashboard loads it whole for every creator who opens the catalog.
	 */
	public const CATALOG_PIXELS = 2000;

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository   $bases       Base products.
	 * @param DesignerAssetRepository $assets      File records.
	 * @param DesignerFiles           $files       Files.
	 * @param AuditTrail              $audit       Audit trail.
	 * @param Transaction             $transaction Transaction.
	 * @param int                     $decimals    Store price decimals.
	 * @param string                  $currency    Store currency.
	 * @param BasePriceSchedule|null  $schedule    Price increases with notice (ADR-094); null: at once.
	 */
	public function __construct(
		private BaseProductRepository $bases,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private AuditTrail $audit,
		private Transaction $transaction,
		private int $decimals,
		private string $currency,
		private ?BasePriceSchedule $schedule = null
	) {
	}

	/**
	 * Creates or changes a base product.
	 *
	 * Fields: `name`, `description`, `base_price` (decimal, comma or point),
	 * `category_id`, `colors` (one per line: name and #rrggbb), `sizes`
	 * (separated by commas or new lines), `extra_side_price` (the price of
	 * each used side after the first; empty is 0, left out keeps it), `note`
	 * (what creators read in the designer; left out keeps it), `size_prices`
	 * (JSON, the base price of a size that has its own; left out keeps them).
	 * Each side: `key` (empty for a new
	 * one), `name`, `x`, `y`, `width`, `height` (print area in template px),
	 * `width_mm`, `height_mm`, `dpi`, `remove` (bool), `uploads` (upload
	 * arrays by layer) and `clear` (layers to remove).
	 *
	 * @param int|null                   $id    Base product; null for a new one.
	 * @param array<string, string>      $fields General fields.
	 * @param list<array<string, mixed>> $views  Sides.
	 * @return int The base product's id.
	 * @throws DesignerException When the user may not, or a value or file is refused (nothing is kept).
	 * @throws DatabaseException When it cannot be stored (nothing is kept).
	 */
	public function save( ?int $id, array $fields, array $views ): int {
		self::authorize();

		$existing = null === $id ? null : $this->existing( $id );

		if ( BaseProduct::RETIRED === ( $existing->status ?? '' ) ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		$name     = trim( sanitize_text_field( $fields['name'] ?? '' ) );
		$price    = $this->price( $fields['base_price'] ?? '' );
		$category = self::category( $fields['category_id'] ?? '' );
		$colors   = self::colors( $fields['colors'] ?? '', array_column( array_map( static fn( array $color ): array => array( mb_strtolower( $color['name'] ), $color['key'] ), $existing->colors ?? array() ), 1, 0 ) );
		$sizes    = self::sizes( $fields['sizes'] ?? '' );
		$extra    = isset( $fields['extra_side_price'] ) ? $this->extra_price( $fields['extra_side_price'] ) : ( $existing->extra_side_units ?? 0 );
		$by_size  = isset( $fields['size_prices'] ) ? $this->size_prices( $fields['size_prices'], $sizes ) : array_intersect_key( $existing->size_prices ?? array(), array_flip( $sizes ) );
		$small    = isset( $fields['small_side_price'] ) ? $this->extra_price( $fields['small_side_price'] ) : ( $existing->small_side_units ?? 0 );
		// Left out keeps them (a save without the admin form's field).
		$tags = isset( $fields['tag_ids'] ) ? self::tags( $fields['tag_ids'] ) : ( $existing->tag_ids ?? array() );

		if ( '' === $name || mb_strlen( $name ) > 191 ) {
			self::reject( DesignerException::BASE_NAME );
		}

		$weight = self::weight( $existing, $name, $fields );

		$stored  = array();
		$planned = null;

		try {
			$plans = $this->plan_views( $existing, $views, $stored, array_column( $colors, 'key' ), $sizes );

			// Prices that go up on a base product creators design on wait 14 days (ADR-094); the rest of the save applies now.
			if ( null !== $existing && null !== $this->schedule && $this->schedule->applies( (int) $id ) ) {
				$sides   = array_intersect_key( array_column( $plans, 'small', 'key' ), array_flip( array_map( static fn( BaseView $view ): string => $view->key, $existing->views ) ) );
				$planned = BasePriceSchedule::increases( $existing, $price, $by_size, $sizes, $extra, $small, $sides );

				if ( null !== $planned ) {
					$price = null === $planned['base'] ? $price : $existing->base_units;
					$extra = null === $planned['large'] ? $extra : $existing->extra_side_units;
					$small = null === $planned['small'] ? $small : $existing->small_side_units;

					foreach ( array_keys( $planned['sizes'] ) as $size ) {
						if ( isset( $existing->size_prices[ $size ] ) ) {
							$by_size[ $size ] = $existing->size_prices[ $size ];
						} else {
							unset( $by_size[ $size ] );
						}
					}

					foreach ( $plans as $index => $plan ) {
						if ( in_array( $plan['key'], $planned['large_sides'], true ) ) {
							$plans[ $index ]['small'] = true;
						}
					}
				}
			}

			$saved = $this->transaction->run(
				function () use ( $id, $existing, $name, $fields, $price, $extra, $by_size, $small, $category, $colors, $sizes, $plans, $tags, $weight ): array {
					$sides = array();

					foreach ( $plans as $plan ) {
						$layers = $plan['layers'];

						foreach ( $plan['new'] as $layer => $file ) {
							$layers[ $layer ] = $this->assets->insert( DesignerAssetRepository::LAYER, $name . ' – ' . $plan['name'] . ' – ' . $layer, $file );
						}

						$sides[] = $this->view( $plan, $layers );
					}

					$base = $this->base( $existing, $name, $fields, $price, $category, $colors, $sizes, $sides, $extra, $by_size, $small, $tags );

					if ( null === $existing ) {
						$new_id = $this->bases->insert( $base );
						$this->audit->record(
							AuditAction::DesignerBaseCreated,
							null,
							array(
								'base_id'   => $new_id,
								'base_name' => $base->name,
								'version'   => $base->version,
							)
						);

						if ( null !== $weight ) {
							$this->bases->set_weight( $new_id, $weight );
						}

						return array( $new_id, array() );
					}

					$this->bases->update( (int) $id, $base );

					if ( $existing->weight_grams !== $weight ) {
						$this->bases->set_weight( (int) $id, $weight );
						$this->audit_weight( (int) $id, $base->name, $existing->weight_grams, $weight );
					}
					$this->audit->record(
						AuditAction::DesignerBaseChanged,
						null,
						array(
							'base_id'        => (int) $id,
							'base_name'      => $base->name,
							'version'        => $base->version,
							'changed_fields' => self::changes( $existing, $base ),
							'status'         => $base->status,
						)
					);

					return array( (int) $id, array_values( array_diff( $existing->layer_assets(), $base->layer_assets() ) ) );
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			foreach ( $stored as $file ) {
				$this->files->delete( $file['file'] );
			}

			throw $e;
		}

		$this->forget_layers( $saved[1] );

		if ( null !== $planned && null !== $existing && null !== $this->schedule ) {
			$this->schedule->schedule( $this->bases->find( $saved[0] ) ?? $existing, $planned );
		}

		if ( null !== $existing && ( $existing->base_units !== $price || $existing->extra_side_units !== $extra || $existing->size_prices !== $by_size || $existing->small_side_units !== $small || self::small_sides( $existing->views ) !== array_keys( array_filter( array_column( $plans, 'small', 'key' ) ) ) ) ) {
			do_action( 'merchboard_designer_base_price_changed', $saved[0] );
		}

		if ( null !== $existing && $existing->tag_ids !== $tags ) {
			do_action( 'merchboard_designer_base_tags_changed', $saved[0] );
		}

		if ( null !== $existing && $existing->weight_grams !== $weight ) {
			do_action( 'merchboard_designer_base_weight_changed', $saved[0] );
		}

		// Other colours or sizes: the photos per model are made again (phase 82).
		if ( null !== $existing && ( array_column( $existing->colors, 'key' ) !== array_column( $colors, 'key' ) || $existing->sizes !== $sizes ) ) {
			do_action( 'merchboard_designer_printify_models_changed', $saved[0] );
		}

		return $saved[0];
	}

	/**
	 * Gives base products without a weight the weight of the rules (phase
	 * 71): a one-off job after the update and the button on the list. Those
	 * no rule fits keep none. Audited per base product; their products in
	 * the shop get it through WEIGHT_CHANGED.
	 *
	 * @param int $after The last base product of the previous call; 0 at first.
	 * @param int $limit The most base products in one call.
	 * @return int|null The last base product looked at; null when there were none left.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function fill_weights( int $after, int $limit ): ?int {
		$missing = $this->bases->without_weight( $after, $limit );
		$last    = null;

		foreach ( $missing as $base ) {
			$id    = (int) $base->id;
			$last  = $id;
			$grams = WeightRules::guess( $base->name );

			if ( null === $grams ) {
				continue;
			}

			$set = $this->transaction->run(
				function () use ( $id, $base, $grams ): bool {
					// A weight the administrator saved since the read is kept.
					if ( ! $this->bases->set_weight_if_missing( $id, $grams ) ) {
						return false;
					}

					$this->audit_weight( $id, $base->name, null, $grams );

					return true;
				}
			);

			if ( true === $set ) {
				do_action( 'merchboard_designer_base_weight_changed', $id );
			}
		}

		return $last;
	}

	/**
	 * The weight in grams a save gives: the field when it is sent (empty is
	 * none, on a new base product the rules' guess), otherwise the stored
	 * one, or for a new base product the guess.
	 *
	 * @param BaseProduct|null      $existing The stored base product.
	 * @param string                $name     The new name.
	 * @param array<string, string> $fields   General fields.
	 * @throws DesignerException When the weight is not 0.001–100 kg.
	 */
	private static function weight( ?BaseProduct $existing, string $name, array $fields ): ?int {
		$text = trim( $fields['weight'] ?? '' );

		if ( '' !== $text ) {
			return WeightRules::grams( $text ) ?? self::reject( DesignerException::BASE_WEIGHT );
		}

		if ( null === $existing ) {
			return WeightRules::guess( $name );
		}

		return isset( $fields['weight'] ) ? null : $existing->weight_grams;
	}

	/**
	 * Audits a changed weight.
	 *
	 * @param int      $id     Base product.
	 * @param string   $name   Its name.
	 * @param int|null $before Grams before; null for none.
	 * @param int|null $after  Grams after; null for none.
	 */
	private function audit_weight( int $id, string $name, ?int $before, ?int $after ): void {
		$this->audit->record(
			AuditAction::DesignerBaseWeightChanged,
			null,
			array(
				'base_id'   => $id,
				'base_name' => $name,
				'before'    => $before,
				'after'     => $after,
			)
		);
	}

	/**
	 * Activates a base product for designs, or takes it back to draft.
	 *
	 * @param int  $id     Base product.
	 * @param bool $active Whether creators may design on it.
	 * @throws DesignerException When the user may not, it is unknown or incomplete.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_active( int $id, bool $active ): void {
		self::authorize();

		$base   = $this->existing( $id );
		$status = $active ? BaseProduct::ACTIVE : BaseProduct::DRAFT;

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		if ( $status === $base->status ) {
			return;
		}

		$changed = $this->with_status( $base, $status );

		$this->transaction->run(
			function () use ( $id, $changed ): void {
				$this->bases->update( $id, $changed );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $changed->name,
						'version'        => $changed->version,
						'changed_fields' => array( 'status' ),
						'status'         => $changed->status,
					)
				);
			}
		);

		if ( $active ) {
			do_action( 'merchboard_designer_base_activated', $id );
		}
	}

	/**
	 * Moves one of a base product's photos in their order, which only the
	 * administrator sets. Designs already sent keep theirs.
	 *
	 * @param int    $id    Base product.
	 * @param string $photo The photo (mockup style).
	 * @param int    $step  -1 for earlier, 1 for later.
	 * @throws DesignerException When the user may not or it is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function move_photo( int $id, string $photo, int $step ): void {
		self::authorize();

		$base   = $this->existing( $id );
		$photos = $this->bases->provider( $id )['photos'] ?? array();
		$index  = array_search( $photo, $photos, true );

		if ( false === $index || ! isset( $photos[ $index + $step ] ) ) {
			return;
		}

		[ $photos[ $index ], $photos[ $index + $step ] ] = array( $photos[ $index + $step ], $photos[ $index ] );

		$this->transaction->run(
			function () use ( $id, $base, $photos ): void {
				$this->bases->set_photos( $id, array_values( $photos ) );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'photos' ),
					)
				);
			}
		);
	}

	/**
	 * A thumbnail of each of a Gelato template's images, by position, or of
	 * each of Printify's cameras, by name (ADR-122), as template assets
	 * (ADR-119); the import's earlier thumbnails go. Called by the import as
	 * the administrator who started it.
	 *
	 * @param int                      $id     Base product.
	 * @param array<int|string, mixed> $stored Stored file by position or camera name (DesignerFiles::store()).
	 * @param array<string, int>       $old    The thumbnails before, by position or name.
	 * @param string                   $label  The provider's name in the assets' names (admin only).
	 * @return array<string, int> Asset id by position.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function thumbnails( int $id, array $stored, array $old, string $label = 'Gelato' ): array {
		self::authorize();

		$base = $this->existing( $id );
		$ids  = array();

		foreach ( $stored as $position => $file ) {
			if ( is_array( $file ) && is_string( $file['file'] ?? null ) ) {
				$ids[ (string) $position ] = $this->assets->insert(
					DesignerAssetRepository::LAYER,
					$base->name . ' – ' . $label . ' ' . ( is_int( $position ) ? (string) ( $position + 1 ) : (string) $position ),
					array(
						'file'   => $file['file'],
						'mime'   => is_string( $file['mime'] ?? null ) ? $file['mime'] : 'image/png',
						'width'  => is_numeric( $file['width'] ?? null ) ? (int) $file['width'] : 0,
						'height' => is_numeric( $file['height'] ?? null ) ? (int) $file['height'] : 0,
						'bytes'  => is_numeric( $file['bytes'] ?? null ) ? (int) $file['bytes'] : 0,
					)
				);
			}
		}

		if ( array() !== $stored ) {
			$this->forget_layers( array_values( array_diff( $old, $ids ) ) );
		}

		return array() === $stored ? $old : $ids;
	}

	/**
	 * Which of a Gelato template's images make the mockups (ADR-119): the
	 * positions the administrator ticked, among the thumbnails there are.
	 * Nothing a design was made on changes: no new version.
	 *
	 * @phpstan-param list<int> $positions
	 *
	 * @param int   $id        Base product.
	 * @param int[] $positions Ticked positions.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_gelato_photos( int $id, array $positions ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || array() === $provider['gelato_thumbs'] ) {
			return;
		}

		$chosen = array_values( array_intersect( array_map( 'intval', array_keys( $provider['gelato_thumbs'] ) ), $positions ) );
		sort( $chosen );

		$before = $provider['gelato_photos'] ?? array_map( 'intval', array_keys( $provider['gelato_thumbs'] ) );

		if ( $before === $chosen ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $chosen, $base ): void {
				$this->bases->set_gelato_photos( $id, $chosen );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'gelato_photos' ),
						'status'         => $base->status,
					)
				);
			}
		);
	}

	/**
	 * Who may start designs on a base product (phase 80, ADR-142): every
	 * creator, none, or the chosen ones. What creators already made on it is
	 * not touched (the owner's choice 2026-12-13): no new version.
	 *
	 * @param int        $id       Base product.
	 * @param string     $mode     BaseProductRepository::ACCESS_ALL, ACCESS_NONE or ACCESS_CHOSEN.
	 * @param array<int> $creators The chosen creators' ids (kept for `chosen` only to show again).
	 * @throws DesignerException When the user may not, the base product is unknown or the choice is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_access( int $id, string $mode, array $creators ): void {
		self::authorize();

		$this->existing( $id );

		if ( ! in_array( $mode, array( BaseProductRepository::ACCESS_ALL, BaseProductRepository::ACCESS_NONE, BaseProductRepository::ACCESS_CHOSEN ), true ) ) {
			self::reject( DesignerException::BASE_ACCESS );
		}

		$chosen = array_values( array_unique( array_filter( array_map( 'intval', $creators ), static fn( int $creator ): bool => $creator > 0 ) ) );

		if ( count( $chosen ) > self::MAX_CHOSEN ) {
			self::reject( DesignerException::BASE_ACCESS );
		}

		$this->transaction->run(
			function () use ( $id, $mode, $chosen ): void {
				$this->bases->set_access( $id, $mode, $chosen );
			}
		);
	}

	/**
	 * The sheet of the blank product's Prodigi photos, white or transparent
	 * (the owner on stg, 2026-12-13). Nothing a design was made on changes:
	 * no new version.
	 *
	 * @param int    $id    Base product.
	 * @param string $sheet BaseProductRepository::SHEET_WHITE or SHEET_CLEAR.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_prodigi_sheet( int $id, string $sheet ): void {
		self::authorize();

		$this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] || $provider['prodigi_sheet'] === $sheet ) {
			return;
		}

		$this->bases->set_prodigi_sheet( $id, $sheet );
	}

	/**
	 * Which of Prodigi's scenes make the mockups (step 62.4): the ticked
	 * ones among the product's scenes (ProdigiScenes::offered(), step 78.4),
	 * in their order. Nothing a design was made
	 * on changes: no new version.
	 *
	 * @phpstan-param list<string> $scenes
	 *
	 * @param int      $id     Base product.
	 * @param string[] $scenes Ticked scene names.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_prodigi_scenes( int $id, array $scenes ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		// Step 78.4: the product's own scenes, in their order.
		$offered = ProdigiScenes::offered( $provider );
		$chosen  = array_values( array_intersect( $offered, $scenes ) );
		// Before the administrator chose, the page shows the product's first scene ticked.
		$before = $provider['prodigi_scenes'] ?? array_slice( $offered, 0, 1 );

		if ( $before === $chosen ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $chosen, $base ): void {
				$this->bases->set_prodigi_scenes( $id, $chosen );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'prodigi_scenes' ),
						'status'         => $base->status,
					)
				);
			}
		);
	}

	/**
	 * Sets or removes the third choice of a base product (phase 81, ADR-143),
	 * e.g. "Skærmbeskyttelse" with "Uden" and "Med". `values` are rows of
	 * `key` (kept from the form; a new row gets one from its name), `name`,
	 * `price` (what it adds to the base price; empty is 0) and `sizes` (the
	 * ticked sizes; `all` = '1' for every size). Empty rows are skipped. The
	 * first value is the standard and is in every size. The products in the
	 * shop get the new variations and prices in the background. A higher
	 * surcharge of a value the choice has waits 14 days on a base product
	 * creators design on, and they are told (ADR-094).
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $input `remove`, `name`, `creator_chooses` ('1' or '0') and `values`.
	 * @throws DesignerException When the user may not, the base product is unknown or retired, or the choice is incomplete.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_extra( int $id, array $input ): void {
		self::authorize();

		$base = $this->existing( $id );

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		$extra   = '1' === ( $input['remove'] ?? '' ) ? null : $this->extra_of( $input, $base->sizes );
		$planned = array();

		// ADR-094 (the owner's choice 2026-12-22): a higher surcharge on a base product creators design on waits 14 days; the rest applies now.
		if ( null !== $extra && null !== $base->extra && null !== $this->schedule && $this->schedule->applies( $id ) ) {
			$planned = BasePriceSchedule::extra_increases( $base->extra, $extra );
			$now     = array_map( static fn( array $value ): int => $value['units'], array_column( $base->extra->values, null, 'key' ) );
			$extra   = $extra->with_units( array_intersect_key( $now, $planned ) );
		}

		if ( wp_json_encode( $extra?->to_array() ) !== wp_json_encode( $base->extra?->to_array() ) ) {
			$this->store_extra( $base, $extra );
		}

		if ( array() !== $planned && null !== $this->schedule ) {
			$this->schedule->schedule(
				$this->bases->find( $id ) ?? $base,
				array(
					'base'        => null,
					'large'       => null,
					'small'       => null,
					'sizes'       => array(),
					'large_sides' => array(),
					'extras'      => $planned,
				)
			);
		}
	}

	/**
	 * Stores a changed third choice (set_extra()) and lets the products in
	 * the shop follow.
	 *
	 * @param BaseProduct    $base  The base product now.
	 * @param BaseExtra|null $extra The choice to store; null removes it.
	 * @throws DesignerException When a product in the shop would get too many variants.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function store_extra( BaseProduct $base, ?BaseExtra $extra ): void {
		$id = (int) $base->id;

		// Review: the products in the shop keep within the most variants of one product (phase 78).
		if ( null !== $extra ) {
			$pairs = DesignerVariations::pairs( $base, $this->bases->provider( $id ) );

			foreach ( $this->bases->shop_choices( $id ) as $shop ) {
				$colors = json_decode( $shop['colors'], true );
				$sizes  = json_decode( $shop['sizes'], true );

				if ( is_array( $colors ) && is_array( $sizes ) && DesignerVariations::count( array_values( array_map( 'strval', $colors ) ), array_values( array_map( 'strval', $sizes ) ), $pairs, $extra, DesignerPrices::extras( $shop['extras'] ) ) > DesignerVariations::MAX ) {
					self::reject( DesignerException::BASE_EXTRA_TOO_MANY );
				}
			}
		}

		$this->transaction->run(
			function () use ( $id, $extra, $base ): void {
				$this->bases->set_extra( $id, $extra );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'extra_choice' ),
						'status'         => $base->status,
					)
				);
			}
		);

		// After the commit: the products in the shop write their variations and prices again.
		do_action( 'merchboard_designer_base_variants_changed', $id );
		do_action( 'merchboard_designer_base_price_changed', $id );
	}

	/**
	 * The third choice from the form (set_extra()).
	 *
	 * @param array<string, mixed> $input Form fields.
	 * @param string[]             $sizes The base product's sizes.
	 * @throws DesignerException When it is incomplete.
	 */
	private function extra_of( array $input, array $sizes ): BaseExtra {
		$values = array();
		$keys   = array();

		foreach ( is_array( $input['values'] ?? null ) ? $input['values'] : array() as $row ) {
			$name = is_array( $row ) && is_string( $row['name'] ?? null ) ? trim( sanitize_text_field( $row['name'] ) ) : '';

			if ( '' === $name ) {
				continue;
			}

			$key = is_string( $row['key'] ?? null ) ? sanitize_key( $row['key'] ) : '';
			$key = '' === $key || 1 !== preg_match( '/^[a-z0-9][a-z0-9-]{0,31}$/', $key ) ? substr( sanitize_title( $name ), 0, 32 ) : $key;
			$key = '' === trim( $key, '-' ) ? 'v' . ( count( $values ) + 1 ) : trim( $key, '-' );

			// Two rows may not share a key: the second gets a number.
			$own    = $key;
			$number = 1;

			while ( in_array( $own, $keys, true ) ) {
				++$number;
				$own = substr( $key, 0, 28 ) . '-' . $number;
			}

			$ticked = is_array( $row['sizes'] ?? null ) ? array_values( array_intersect( $sizes, array_map( 'strval', array_filter( $row['sizes'], 'is_scalar' ) ) ) ) : array();
			// The standard is in every size; ticked sizes win over "Every size" (review: a size limit is never dropped without a word).
			$all      = array() === $values || ( array() === $ticked && '1' === ( $row['all'] ?? '' ) );
			$keys[]   = $own;
			$values[] = array(
				'key'   => $own,
				'name'  => mb_substr( $name, 0, BaseExtra::MAX_NAME ),
				'units' => array() === $values ? 0 : $this->extra_value_price( is_scalar( $row['price'] ?? null ) ? (string) $row['price'] : '' ),
				'sizes' => $all ? null : $ticked,
			);
		}

		$name    = mb_substr( trim( sanitize_text_field( is_string( $input['name'] ?? null ) ? $input['name'] : '' ) ), 0, BaseExtra::MAX_NAME );
		$chooses = $input['creator_chooses'] ?? '1';

		try {
			return new BaseExtra( $name, $values, '0' !== $chooses );
		} catch ( InvalidArgumentException ) {
			self::reject( DesignerException::BASE_EXTRA_CHOICE );
		}
	}

	/**
	 * What a value of the third choice adds to the base price, in units at
	 * the store precision; empty is 0.
	 *
	 * @param string $text Decimal as entered.
	 * @throws DesignerException When it is not a price of at least 0 at the store precision.
	 */
	private function extra_value_price( string $text ): int {
		$text = str_replace( ',', '.', trim( $text ) );

		if ( '' === $text ) {
			return 0;
		}

		try {
			$units = SalesAmount::parse( $text );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::reject( DesignerException::BASE_EXTRA_CHOICE );
		}

		if ( $units < 0 || ! PricingMath::fits_precision( $units, $this->decimals ) ) {
			self::reject( DesignerException::BASE_EXTRA_CHOICE );
		}

		return $units;
	}

	/**
	 * Where a Prodigi base product's variants may be made, in order, and the
	 * mode (step 79.3, ADR-139). Variants switched off are no longer offered
	 * to creators, and the products in the shop hide them (never deleted) in
	 * the background (VARIANTS_CHANGED); switched on again, they come back.
	 * A choice without places, or one that leaves no variant in use, is
	 * refused and changes nothing.
	 *
	 * @param int    $id      Base product.
	 * @param mixed  $regions The ticked places, in order.
	 * @param string $mode    ProdigiRegions::ONLY or PREFER.
	 * @throws DesignerException When the user may not, the base product is unknown or retired, no place is ticked or no variant is left.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_prodigi_regions( int $id, mixed $regions, string $mode ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );
		$chosen   = ProdigiRegions::chosen( $regions );
		$mode     = ProdigiRegions::mode( $mode );

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		$before = ProdigiRegions::of( $provider );

		if ( $before['own'] && $before['regions'] === $chosen && $before['mode'] === $mode ) {
			return;
		}

		$after = array(
			'prodigi_regions'     => $chosen,
			'prodigi_region_mode' => $mode,
		) + $provider;

		if ( 0 === ProdigiRegions::used( $after ) ) {
			self::reject( DesignerException::PRODIGI_SKUS );
		}

		$this->transaction->run(
			function () use ( $id, $chosen, $mode, $base ): void {
				$this->bases->set_prodigi_regions( $id, $chosen, $mode );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'prodigi_regions' ),
						'status'         => $base->status,
					)
				);
			}
		);

		// The products in the shop show and hide their variants after the commit.
		do_action( 'merchboard_designer_base_variants_changed', $id );
	}

	/**
	 * The SKUs of a Prodigi base product the administrator switches on or
	 * off by hand (step 79.3a), whatever its production location says; two
	 * empty lists follow the production location again. Like a changed
	 * location, the products in the shop hide or show the variants in the
	 * background (never deleted). A choice that leaves no variant in use is
	 * refused and changes nothing.
	 *
	 * @param int   $id  Base product.
	 * @param mixed $on  SKUs switched on.
	 * @param mixed $off SKUs switched off.
	 * @throws DesignerException When the user may not, the base product is unknown or retired, or no variant is left.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_prodigi_skus( int $id, mixed $on, mixed $off ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		$manual = ProdigiRegions::manual( $provider, $on, $off );

		if ( $manual['on'] === $provider['prodigi_sku_on'] && $manual['off'] === $provider['prodigi_sku_off'] ) {
			return;
		}

		$after = array(
			'prodigi_sku_on'  => $manual['on'],
			'prodigi_sku_off' => $manual['off'],
		) + $provider;

		if ( 0 === ProdigiRegions::used( $after ) ) {
			self::reject( DesignerException::PRODIGI_SKUS );
		}

		$this->transaction->run(
			function () use ( $id, $manual, $base ): void {
				$this->bases->set_prodigi_skus( $id, $manual['on'], $manual['off'] );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'prodigi_skus' ),
						'status'         => $base->status,
					)
				);
			}
		);

		do_action( 'merchboard_designer_base_variants_changed', $id );
	}

	/**
	 * Forgets the shapes of Prodigi's scenes (phase 63) and deletes their
	 * files: the next submission makes them again, e.g. after Prodigi changed
	 * a scene. Nothing a design was made on changes: no new version.
	 *
	 * @param int $id Base product.
	 * @return int How many there were.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function reset_prodigi_masks( int $id ): int {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );
		$masks    = $provider['prodigi_masks'] ?? array();

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] || array() === $masks ) {
			return 0;
		}

		$this->transaction->run(
			function () use ( $id, $base ): void {
				$this->bases->clear_prodigi_masks( $id );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'prodigi_masks' ),
						'status'         => $base->status,
					)
				);
			}
		);

		foreach ( array_filter( $masks ) as $file ) {
			$this->files->delete( $file );
		}

		return count( $masks );
	}

	/**
	 * Which of Printify's cameras make the mockups (ADR-122): the names the
	 * administrator ticked, among the thumbnails there are.
	 * Nothing a design was made on changes: no new version.
	 *
	 * @phpstan-param list<string> $names
	 *
	 * @param int      $id        Base product.
	 * @param string[] $names     Ticked camera names.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_printify_photos( int $id, array $names ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || array() === $provider['printify_thumbs'] ) {
			return;
		}

		$chosen = array_values( array_intersect( array_map( 'strval', array_keys( $provider['printify_thumbs'] ) ), $names ) );
		sort( $chosen );

		$before = $provider['printify_photos'] ?? array_map( 'strval', array_keys( $provider['printify_thumbs'] ) );
		sort( $before );

		if ( $before === $chosen ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $chosen, $base ): void {
				$this->bases->set_printify_photos( $id, $chosen );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'printify_photos' ),
						'status'         => $base->status,
					)
				);
			}
		);
	}

	/**
	 * Phase 82 (ADR-144): whether a Printify base product's photos are made
	 * per model, and the order of cameras for a model's photo, among the
	 * cameras there are (the thumbnails and those the models were seen
	 * with). Applies to designs sent in from now on; the catalog's photos
	 * per model are made again (`merchboard_designer_printify_models_changed`).
	 * Nothing a design was made on changes: no new version.
	 *
	 * @phpstan-param list<string> $order
	 *
	 * @param int      $id    Base product.
	 * @param bool     $on    Per model.
	 * @param string[] $order Camera names in order.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_printify_models( int $id, bool $on, array $order ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || PrintifyCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		$known  = array_merge( array_map( 'strval', array_keys( $provider['printify_thumbs'] ) ), $provider['printify_cameras'] );
		$chosen = array_slice( array_values( array_unique( array_intersect( $order, $known ) ) ), 0, PrintifyModels::MAX_ORDER );

		if ( $on === $provider['printify_models'] && $chosen === $provider['printify_main'] ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $on, $chosen, $base ): void {
				$this->bases->set_printify_models( $id, $on, $chosen );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'printify_models' ),
						'status'         => $base->status,
					)
				);
			}
		);

		// After the commit: the catalog's photos per model follow.
		do_action( 'merchboard_designer_printify_models_changed', $id );
	}

	/**
	 * Stores Printify's template of each size (phase 83, ADR-145): an
	 * overlay in the designer, never printed. The templates before that are
	 * not kept go after the commit.
	 *
	 * @param int                                             $id        Base product.
	 * @param array<string, int>                              $templates Asset by size.
	 * @param array{files: list<string>, sizes: list<string>} $misses    Files without a size and sizes without a template.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_printify_templates( int $id, array $templates, array $misses ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		// Only a Printify base product has templates (PrintifyTemplates checked it before reading them).
		if ( null === $provider || PrintifyCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		$before = $provider['printify_templates'];

		$this->transaction->run(
			function () use ( $id, $templates, $misses, $base ): void {
				$this->bases->set_printify_templates( $id, $templates, $misses );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'printify_templates' ),
						'status'         => $base->status,
					)
				);
			}
		);

		$this->forget_layers( array_values( array_diff( $before, $templates ) ) );
	}

	/**
	 * Stores shapes of models from an automatic source (phase 84, ADR-146):
	 * a manual or approved shape stays unless `forced` (the administrator
	 * asked for these models), and a manual one stays anyway. A stored shape
	 * clears the model's note. Only a Printify base product's models.
	 *
	 * @param int                                 $id     Base product.
	 * @param array<string, array<string, mixed>> $shapes Shapes by size.
	 * @param bool                                $forced Whether the administrator asked for these models.
	 * @param array<string, string>               $notes  Why other models have none, by size.
	 * @return int The shapes stored.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function store_model_shapes( int $id, array $shapes, bool $forced, array $notes = array() ): int {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || PrintifyCatalog::SOURCE !== $provider['source'] ) {
			return 0;
		}

		$stored = ModelShapes::put( $this->bases, $id, $base->sizes, $shapes, $forced, $notes );

		$this->audit_shapes( $base, $id );

		return $stored;
	}

	/**
	 * The administrator's own shape of a model (phase 84): stored approved
	 * and never replaced by an automatic source; null removes the model's
	 * shape (its note too), so it shows the plain outline.
	 *
	 * @param int                       $id    Base product.
	 * @param string                    $size  The model.
	 * @param array<string, mixed>|null $shape The shape (outline, holes, safe); null to remove.
	 * @throws DesignerException When the user may not, the model is unknown or the shape is not sound.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_model_shape( int $id, string $size, ?array $shape ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );
		$parsed   = null === $shape ? null : ModelShapes::parse(
			array_merge(
				$shape,
				array(
					'source' => ModelShapes::MANUAL,
					'at'     => time(),
				)
			)
		);

		if ( null === $provider || ! in_array( $provider['source'], ModelFrames::SOURCES, true ) || ! in_array( $size, $base->sizes, true ) || ( null !== $shape && null === $parsed ) ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		$this->bases->change_model_shapes(
			$id,
			static function ( array $shapes, array $notes ) use ( $size, $parsed ): array {
				unset( $notes[ $size ] );

				if ( null === $parsed ) {
					unset( $shapes[ $size ] );
				} else {
					$shapes[ $size ] = $parsed;
				}

				return array( $shapes, $notes );
			}
		);
		$this->audit_shapes( $base, $id );
	}

	/**
	 * Approves the shapes of models (phase 84): creators see only approved
	 * shapes.
	 *
	 * @phpstan-param list<string>|null $sizes
	 *
	 * @param int           $id    Base product.
	 * @param string[]|null $sizes The models; null for every model with a shape.
	 * @return int The shapes approved.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function approve_model_shapes( int $id, ?array $sizes ): int {
		self::authorize();

		$base     = $this->existing( $id );
		$approved = 0;

		$this->bases->change_model_shapes(
			$id,
			static function ( array $shapes, array $notes ) use ( $sizes, &$approved ): ?array {
				foreach ( $shapes as $size => $shape ) {
					if ( true !== ( $shape['approved'] ?? false ) && ( null === $sizes || in_array( (string) $size, $sizes, true ) ) ) {
						$shapes[ $size ]['approved'] = true;
						++$approved;
					}
				}

				return 0 === $approved ? null : array( $shapes, $notes );
			}
		);

		if ( $approved > 0 ) {
			$this->audit_shapes( $base, $id );
		}

		return $approved;
	}

	/**
	 * Records a change of the models' shapes.
	 *
	 * @param BaseProduct $base Base product.
	 * @param int         $id   Its id.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function audit_shapes( BaseProduct $base, int $id ): void {
		$this->audit->record(
			AuditAction::DesignerBaseChanged,
			null,
			array(
				'base_id'        => $id,
				'base_name'      => $base->name,
				'version'        => $base->version,
				'changed_fields' => array( 'model_shapes' ),
				'status'         => $base->status,
			)
		);

		// Step 85.6: a Podbase Clear model is sold only with an approved shape, so the shop's variations follow.
		if ( PodbaseCatalog::SOURCE === ( $this->bases->provider( $id )['source'] ?? null ) ) {
			do_action( 'merchboard_designer_base_variants_changed', $id );
		}
	}

	/**
	 * Merges a Printify base product's sides of shapes into model sides
	 * (phase 84, ADR-146): each new side replaces the sides of its keys, the
	 * first key's side keeps its place, and what the designs of the merged
	 * sides were drawn at is kept so the designer can move them. A design's
	 * sides change, so the base product gets a new version.
	 *
	 * @param int                                                                                                                                           $id     Base product.
	 * @param array<string, array{view: BaseView, keys: list<string>, prints: array<string, array{0: int, 1: int}>, width: int, height: int, link: string}> $merges By the new side's key.
	 * @throws DesignerException When the user may not or a side is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function merge_model_sides( int $id, array $merges ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );
		$views    = array();
		$gone     = array();

		if ( null === $provider || PrintifyCatalog::SOURCE !== $provider['source'] || array() === $merges ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		foreach ( $base->views as $view ) {
			$merge = null;

			foreach ( $merges as $key => $candidate ) {
				if ( in_array( $view->key, $candidate['keys'], true ) ) {
					$merge = array( $key, $candidate );
				}
			}

			if ( null === $merge ) {
				$views[] = $view;
			} elseif ( $merge[1]['keys'][0] === $view->key ) {
				$views[] = $merge[1]['view'];
			} else {
				$gone = array_merge( $gone, array_values( array_diff( $view->layers, $merge[1]['view']->layers ) ) );
			}
		}

		try {
			$changed = new BaseProduct( $base->id, $base->status, $base->source, $base->name, $base->description, $base->base_units, $base->currency, $base->category_id, $base->colors, $base->sizes, $views, $base->version + 1, $base->extra_side_units, $base->note, $base->size_prices, $base->small_side_units, $base->background_color, $base->tag_ids, $base->default_color, $base->default_size );
		} catch ( InvalidArgumentException ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		$merged = $provider['merged_sides'];

		foreach ( $merges as $key => $merge ) {
			$merged[ (string) $key ] = array(
				'width'   => $merge['width'],
				'height'  => $merge['height'],
				'link'    => $merge['link'],
				'keys'    => $merge['keys'],
				'prints'  => $merge['prints'],
				'version' => $changed->version,
			);
		}

		$this->transaction->run(
			function () use ( $id, $changed, $merged ): void {
				$this->bases->update( $id, $changed );
				$this->bases->set_merged_sides( $id, $merged );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $changed->name,
						'version'        => $changed->version,
						'changed_fields' => array( 'views' ),
						'status'         => $changed->status,
					)
				);
			}
		);

		$this->forget_layers( array_values( array_unique( array_map( 'intval', $gone ) ) ) );
	}

	/**
	 * Whether creators can share one design among a poster's formats
	 * (ADR-118). Nothing a design was made on changes: no new version.
	 *
	 * @param int  $id Base product.
	 * @param bool $on Whether they can.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_share_formats( int $id, bool $on ): void {
		self::authorize();

		$base = $this->existing( $id );

		$provider = $this->bases->provider( $id );

		if ( null === $provider || $provider['share_formats'] === $on ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $on, $base ): void {
				$this->bases->set_share_formats( $id, $on );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'share_formats' ),
						'status'         => $base->status,
					)
				);
			}
		);
	}

	/**
	 * Whether a base product's print wraps around the case's edges (phase
	 * 84); null to tell by its name and description. Nothing a design was
	 * made on changes: no new version.
	 *
	 * @param int       $id   Base product.
	 * @param bool|null $wrap Whether it wraps.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_model_wrap( int $id, ?bool $wrap ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );

		if ( null === $provider || $provider['model_wrap'] === $wrap ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $wrap, $base ): void {
				$this->bases->set_model_wrap( $id, $wrap );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'model_wrap' ),
						'status'         => $base->status,
					)
				);
			}
		);
	}

	/**
	 * Checks a Podbase base product against Podbase's catalog now (step
	 * 85.3, ADR-147) and stores the variants it no longer has.
	 *
	 * @param int            $id      Base product.
	 * @param PodbaseCatalog $podbase Podbase's catalog.
	 * @return list<string> The variants Podbase no longer has.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws PodbaseException When Podbase refuses or fails.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function check_podbase( int $id, PodbaseCatalog $podbase ): array {
		self::authorize();

		$provider = $this->bases->provider( $id );

		if ( null === $provider || PodbaseCatalog::SOURCE !== $provider['source'] ) {
			return array();
		}

		$gone = $podbase->compare( $provider )['gone'];

		$this->set_podbase_gone( $id, $gone );
		// Step 85.4: a newer pack (plugin version) gives models without a shape theirs.
		PodbaseShapes::apply( $this->bases, $id );

		return $gone;
	}

	/**
	 * The variants of a Podbase base product that Podbase no longer has, by
	 * a check of its catalog (step 85.3, ADR-147). They are no longer offered
	 * to creators, and the products in the shop hide them (never deleted) in
	 * the background (VARIANTS_CHANGED); when Podbase has them again, they
	 * come back. A check that leaves no variant is stored too: the base
	 * product then makes nothing, and the administrator sees why.
	 *
	 * @param int   $id   Base product.
	 * @param mixed $gone Variant ids.
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_podbase_gone( int $id, mixed $gone ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );
		$gone     = array_values( array_unique( array_filter( is_array( $gone ) ? $gone : array(), static fn( mixed $one ): bool => is_string( $one ) && 1 === preg_match( PodbaseApi::VARIANT, $one ) ) ) );

		sort( $gone );

		if ( null === $provider || PodbaseCatalog::SOURCE !== $provider['source'] || $provider['podbase_gone'] === $gone ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $gone, $base ): void {
				$this->bases->set_podbase_gone( $id, $gone );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'podbase_gone' ),
						'status'         => $base->status,
					)
				);
			}
		);

		// The products in the shop show and hide their variants after the commit.
		do_action( 'merchboard_designer_base_variants_changed', $id );
	}

	/**
	 * Stores a Podbase base product's scenes per model (step 85.5, ADR-149,
	 * PodbaseScenes). A model without a scene is not sold, so the products
	 * in the shop show and hide their variants after the commit; atlases no
	 * scene uses any more are deleted.
	 *
	 * @param int   $id     Base product.
	 * @param mixed $scenes Scenes by size (PodbaseScenes::map()).
	 * @throws DesignerException When the user may not or the base product is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_model_scenes( int $id, mixed $scenes ): void {
		self::authorize();

		$base     = $this->existing( $id );
		$provider = $this->bases->provider( $id );
		$scenes   = PodbaseScenes::map( $scenes );

		if ( null === $provider || PodbaseCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		$before = PodbaseScenes::assets( $provider['model_scenes'] );

		$this->transaction->run(
			function () use ( $id, $scenes, $base ): void {
				$this->bases->set_model_scenes( $id, $scenes );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $base->name,
						'version'        => $base->version,
						'changed_fields' => array( 'model_scenes' ),
						'status'         => $base->status,
					)
				);
			}
		);

		$this->forget_layers( array_values( array_diff( $before, PodbaseScenes::assets( $scenes ) ) ) );
		do_action( 'merchboard_designer_base_variants_changed', $id );
	}

	/**
	 * Gives sides other formats: each size's print size and bleed (ADR-115,
	 * "Hent bleed fra Gelato"). Nothing a design was made on changes, so the
	 * base product keeps its version.
	 *
	 * @param int                                                                                                       $id      Base product.
	 * @param array<string, array<string, array{width_mm: float, height_mm: float, bleed?: array{0: float, 1: float}}>> $formats Formats by side key.
	 * @throws DesignerException When the user may not, or a side or format is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_formats( int $id, array $formats ): void {
		self::authorize();

		$base = $this->existing( $id );

		try {
			$views = array_map( static fn( BaseView $view ): BaseView => isset( $formats[ $view->key ] ) ? $view->with_formats( $formats[ $view->key ] ) : $view, $base->views );

			foreach ( $views as $view ) {
				if ( array() !== array_diff( array_map( 'strval', array_keys( $view->formats ) ), $base->sizes ) ) {
					self::reject( DesignerException::BASE_VIEW );
				}
			}

			$changed = new BaseProduct( $base->id, $base->status, $base->source, $base->name, $base->description, $base->base_units, $base->currency, $base->category_id, $base->colors, $base->sizes, $views, $base->version, $base->extra_side_units, $base->note, $base->size_prices, $base->small_side_units, $base->background_color, $base->tag_ids, $base->default_color, $base->default_size );
		} catch ( InvalidArgumentException ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		$this->transaction->run(
			function () use ( $id, $changed ): void {
				$this->bases->update( $id, $changed );
				$this->audit->record(
					AuditAction::DesignerBaseChanged,
					null,
					array(
						'base_id'        => $id,
						'base_name'      => $changed->name,
						'version'        => $changed->version,
						'changed_fields' => array( 'formats' ),
						'status'         => $changed->status,
					)
				);
			}
		);
	}

	/**
	 * Adds a batch of photos to a side, each the own background of the colour
	 * it is named after, and replaces what the colour had. The browser sends
	 * many photos in batches, as one request may hold only a few files. A
	 * batch is kept whole or not at all.
	 *
	 * @param int                                 $id     Base product.
	 * @param string                              $side   The side's key or name.
	 * @param array<string, array<string, mixed>> $photos Upload arrays by colour name.
	 * @throws DesignerException When the user may not, or a side, colour or file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function add_color_photos( int $id, string $side, array $photos ): void {
		self::authorize();

		$base = $this->existing( $id );

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		$index = null;

		foreach ( $base->views as $position => $view ) {
			if ( $side === $view->key || $side === $view->name ) {
				$index = $position;
				break;
			}
		}

		if ( null === $index || array() === $photos ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		$view   = $base->views[ $index ];
		$keys   = array_column( array_map( static fn( array $color ): array => array( mb_strtolower( $color['name'] ), $color['key'] ), $base->colors ), 1, 0 );
		$stored = array();
		$new    = array();

		try {
			foreach ( $photos as $color => $upload ) {
				$key = $keys[ mb_strtolower( trim( (string) $color ) ) ] ?? null;

				if ( null === $key ) {
					self::reject( DesignerException::BASE_COLORS );
				}

				$file     = $this->files->store( $upload, true );
				$stored[] = $file;

				if ( $file['width'] !== $view->width || $file['height'] !== $view->height ) {
					self::reject( DesignerException::BASE_LAYER_SIZE );
				}

				$new[ BaseView::color_layer( $key ) ] = $file;
			}

			$replaced = $this->transaction->run(
				function () use ( $id, $base, $view, $index, $new ): array {
					$layers = $view->layers;

					foreach ( $new as $layer => $file ) {
						$layers[ $layer ] = $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – ' . $view->name . ' – ' . $layer, $file );
					}

					$changed = $this->with_layers( $base, $index, $layers );

					$this->bases->update( $id, $changed );
					$this->audit->record(
						AuditAction::DesignerBaseChanged,
						null,
						array(
							'base_id'        => $id,
							'base_name'      => $changed->name,
							'version'        => $changed->version,
							'changed_fields' => array( 'views' ),
							'status'         => $changed->status,
						)
					);

					return array_values( array_diff( $base->layer_assets(), $changed->layer_assets() ) );
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			foreach ( $stored as $file ) {
				$this->files->delete( $file['file'] );
			}

			throw $e;
		}

		$this->forget_layers( $replaced );
	}

	/**
	 * Gives a side its silhouette (ADR-114): a PNG of the side's size with a
	 * transparent background, e.g. made from the template's photo or exported
	 * from the PSD. It changes nothing a design was made on, so the base
	 * product keeps its version and waiting designs stay valid.
	 *
	 * @param int          $id     Base product.
	 * @param string       $side   The side's key.
	 * @param array<mixed> $upload The PNG (one entry of $_FILES).
	 * @throws DesignerException When the user may not, the side is unknown or a PSD scene, or the file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_silhouette( int $id, string $side, array $upload ): void {
		self::authorize();

		$base  = $this->existing( $id );
		$index = null;

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		foreach ( $base->views as $position => $view ) {
			if ( $side === $view->key && null === $view->scene ) {
				$index = $position;
			}
		}

		if ( null === $index ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		$view = $base->views[ $index ];
		$file = $this->files->store( $upload, true );

		try {
			$path = $this->files->path( $file['file'] );
			$body = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The file just stored in the plugin's own folder.

			if ( $file['width'] !== $view->width || $file['height'] !== $view->height ) {
				self::reject( DesignerException::BASE_LAYER_SIZE );
			}

			// Without transparent pixels it is no outline.
			if ( false === $body || ! ImageProbe::transparent( $body ) ) {
				self::reject( DesignerException::FILE_TYPE );
			}

			$replaced = $this->transaction->run(
				function () use ( $id, $base, $view, $index, $file ): array {
					$layers                         = $view->layers;
					$layers[ BaseView::SILHOUETTE ] = $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – ' . $view->name . ' – ' . BaseView::SILHOUETTE, $file );
					$changed                        = $this->with_layers( $base, $index, $layers, false );

					$this->bases->update( $id, $changed );
					$this->audit->record(
						AuditAction::DesignerBaseChanged,
						null,
						array(
							'base_id'        => $id,
							'base_name'      => $changed->name,
							'version'        => $changed->version,
							'changed_fields' => array( 'silhouette' ),
							'status'         => $changed->status,
						)
					);

					return array_values( array_diff( $base->layer_assets(), $changed->layer_assets() ) );
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			$this->files->delete( $file['file'] );

			throw $e;
		}

		$this->forget_layers( $replaced );
	}

	/**
	 * Gives a base product the administrator's own image for the creators'
	 * catalog (phase 65): a PNG or JPEG of at most CATALOG_PIXELS on each side,
	 * shown instead of the blank product the dashboard draws. It changes
	 * nothing a design was made on, so the version stays. The image it
	 * replaces is deleted.
	 *
	 * @param int          $id     Base product.
	 * @param array<mixed> $upload The image (one entry of $_FILES).
	 * @throws DesignerException When the user may not, the base product is retired or the file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_catalog_image( int $id, array $upload ): void {
		self::authorize();

		$base = $this->existing( $id );

		if ( BaseProduct::RETIRED === $base->status ) {
			self::reject( DesignerException::BASE_RETIRED );
		}

		$file = $this->files->store( $upload );

		try {
			if ( ! in_array( $file['mime'], array( 'image/png', 'image/jpeg' ), true ) ) {
				self::reject( DesignerException::FILE_TYPE );
			}

			if ( $file['width'] > self::CATALOG_PIXELS || $file['height'] > self::CATALOG_PIXELS ) {
				self::reject( DesignerException::FILE_TOO_LARGE );
			}

			$this->transaction->run(
				function () use ( $id, $base, $file ): void {
					$this->bases->set_catalog_image( $id, $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – catalog', $file ) );
					$this->audit_catalog_image( $base );
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			$this->files->delete( $file['file'] );

			throw $e;
		}

		if ( $base->catalog_image > 0 ) {
			$this->forget_layers( array( $base->catalog_image ) );
		}
	}

	/**
	 * Removes the administrator's catalog image of a base product (phase 65):
	 * the dashboard draws the blank product again.
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When the user may not or it is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function remove_catalog_image( int $id ): void {
		self::authorize();

		$base = $this->existing( $id );

		if ( 0 === $base->catalog_image ) {
			return;
		}

		$this->transaction->run(
			function () use ( $id, $base ): void {
				$this->bases->set_catalog_image( $id, 0 );
				$this->audit_catalog_image( $base );
			}
		);

		$this->forget_layers( array( $base->catalog_image ) );
	}

	/**
	 * Records a change of a base product's catalog image.
	 *
	 * @param BaseProduct $base The base product before.
	 * @throws DatabaseException When it cannot be recorded.
	 */
	private function audit_catalog_image( BaseProduct $base ): void {
		$this->audit->record(
			AuditAction::DesignerBaseChanged,
			null,
			array(
				'base_id'        => (int) $base->id,
				'base_name'      => $base->name,
				'version'        => $base->version,
				'changed_fields' => array( 'catalog_image' ),
				'status'         => $base->status,
			)
		);
	}

	/**
	 * Retires a base product for good: no new designs, its products are
	 * taken out of the shop and its waiting designs rejected (after the
	 * commit, `merchboard_designer_base_retired`).
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When the user may not or it is unknown.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function retire( int $id ): void {
		self::authorize();

		$base = $this->existing( $id );

		if ( BaseProduct::RETIRED === $base->status ) {
			return;
		}

		$changed = $this->with_status( $base, BaseProduct::RETIRED );

		$this->transaction->run(
			function () use ( $id, $changed ): void {
				$this->bases->update( $id, $changed );
				$this->audit->record(
					AuditAction::DesignerBaseRetired,
					null,
					array(
						'base_id'   => $id,
						'base_name' => $changed->name,
					)
				);
			}
		);

		do_action( 'merchboard_designer_base_retired', $id );
	}

	/**
	 * Deletes a base product without designs, with its template files.
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When the user may not, it is unknown or has designs.
	 * @throws DatabaseException When it cannot be deleted.
	 */
	public function delete( int $id ): void {
		self::authorize();

		$base = $this->existing( $id );
		// ADR-119: the thumbnails of a Gelato template's images go with it; ADR-122: Printify's thumbnails and drawings too.
		$provider = $this->bases->provider( $id );
		$thumbs   = array_merge( array_values( $provider['gelato_thumbs'] ?? array() ), array_values( $provider['printify_thumbs'] ?? array() ), array_values( $provider['printify_drawings'] ?? array() ), array_values( $provider['printify_templates'] ?? array() ), PodbaseScenes::assets( $provider['model_scenes'] ?? array() ) );

		$this->transaction->run(
			function () use ( $id, $base ): void {
				if ( $this->bases->products( $id ) > 0 ) {
					throw new DesignerException( DesignerException::BASE_IN_USE );
				}

				$this->bases->delete( $id );
				$this->audit->record(
					AuditAction::DesignerBaseDeleted,
					null,
					array(
						'base_id'   => $id,
						'base_name' => $base->name,
					)
				);
			}
		);

		// Phase 65: the administrator's catalog image and the pictures of the blank product go with it.
		$this->forget_layers( array_merge( $base->layer_assets(), $thumbs, array_filter( array( $base->catalog_image ) ), BlankImages::assets( $base ), CatalogPhotos::assets( $base ), PrintifyModelPhotos::assets( $base ) ) );
		// Phase 82: the photos per model went with them.
		PrintifyModelPhotos::remove( $id );

		// Phase 63: the shapes of Prodigi's scenes go with it.
		foreach ( array_filter( $provider['prodigi_masks'] ?? array() ) as $file ) {
			$this->files->delete( $file );
		}
	}

	/**
	 * The colours of a text: one per line, a name and a #rrggbb colour.
	 *
	 * Phase 78: a key is the name's slug cut to 32 characters. Long names that cut to the same
	 * key (Prodigi's combinations such as "Black / Gloss / 2.4mm Snow White Mount …") get the
	 * first 25 characters and a short hash of the whole slug instead of being refused, and a
	 * name the base product already has keeps its key, so removing a colour never renames another.
	 *
	 * @param string                $text  Text.
	 * @param array<string, string> $known Keys the base product already has, by lower-case name.
	 * @return list<array{key: string, name: string, hex: string}>
	 * @throws DesignerException When a line is not a name and a colour, or names repeat.
	 */
	public static function colors( string $text, array $known = array() ): array {
		$rows = array();

		$lines = preg_split( '/\R/u', $text );

		foreach ( false === $lines ? array() : $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			if ( 1 !== preg_match( '/^(.+?)[\s,;]+#?([0-9a-fA-F]{6})$/u', $line, $match ) ) {
				self::reject( DesignerException::BASE_COLORS );
			}

			$name  = trim( sanitize_text_field( $match[1] ) );
			$lower = mb_strtolower( $name );
			// sanitize_title() keeps what remove_accents() does not know as octets ("g/m²" ends in %c2%b2), and a key has none.
			$slug = trim( (string) preg_replace( '/-{2,}/', '-', (string) preg_replace( '/%[0-9a-f]{2}/', '', sanitize_title( $name ) ) ), '-' );
			$slug = '' === $slug && '' !== $name ? 'c-' . substr( md5( $lower ), 0, 8 ) : $slug;

			if ( '' === $name || '' === $slug || isset( $rows[ $lower ] ) ) {
				self::reject( DesignerException::BASE_COLORS );
			}

			$rows[ $lower ] = array( $name, $slug, '#' . strtolower( $match[2] ) );
		}

		// The names the base product already has take their keys first, then the new ones.
		$keys = array();

		foreach ( $rows as $lower => $row ) {
			if ( isset( $known[ $lower ] ) && ! in_array( $known[ $lower ], $keys, true ) ) {
				$keys[ $lower ] = $known[ $lower ];
			}
		}

		foreach ( $rows as $lower => $row ) {
			if ( isset( $keys[ $lower ] ) ) {
				continue;
			}

			$key = substr( $row[1], 0, 32 );

			if ( in_array( $key, $keys, true ) ) {
				$key = substr( $row[1], 0, 25 ) . '-' . substr( md5( $row[1] ), 0, 6 );
			}

			if ( in_array( $key, $keys, true ) ) {
				self::reject( DesignerException::BASE_COLORS );
			}

			$keys[ $lower ] = $key;
		}

		$colors = array();

		foreach ( $rows as $lower => $row ) {
			$colors[] = array(
				'key'  => $keys[ $lower ],
				'name' => $row[0],
				'hex'  => $row[2],
			);
		}

		return $colors;
	}

	/**
	 * The sizes of a text, separated by commas or new lines.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 * @throws DesignerException When sizes repeat.
	 */
	public static function sizes( string $text ): array {
		$sizes = array();

		$parts = preg_split( '/[\r\n,]+/u', $text );

		foreach ( false === $parts ? array() : $parts as $part ) {
			$size = trim( sanitize_text_field( $part ) );

			if ( '' === $size ) {
				continue;
			}

			if ( in_array( $size, $sizes, true ) || mb_strlen( $size ) > BaseProduct::MAX_SIZE_LENGTH ) {
				self::reject( DesignerException::BASE_SIZES );
			}

			$sizes[] = $size;
		}

		return $sizes;
	}

	/**
	 * The sides to store: the existing layers kept, the new files stored.
	 *
	 * @param BaseProduct|null                                                             $existing Stored base product.
	 * @param list<array<string, mixed>>                                                   $views    Sides as entered.
	 * @param list<array{file: string, mime: string, width: int, height: int, bytes: int}> $stored   Files stored so far (for clean-up).
	 * @param string[]                                                                     $colors   Colour keys of the base product (a colour's own background).
	 * @param string[]                                                                     $sizes   The base product's sizes (a side keeps to them).
	 * @param-out list<array{file: string, mime: string, width: int, height: int, bytes: int}> $stored
	 * @return list<array{key: string, name: string, width: int, height: int, layers: array<string, int>, new: array<string, array{file: string, mime: string, width: int, height: int, bytes: int}>, input: array<string, mixed>, pack: string, sizes: list<string>, flat: bool, scene: array<string, mixed>|null, small: bool, colors: list<string>, formats: array<string, array{width_mm: float, height_mm: float, bleed?: array{0: float, 1: float}}>, guides: list<array{x: float, label: string, figure: int, box: array{x: float, y: float, width: float, height: float}|null, seam: float|null}>}>
	 * @throws DesignerException When a side or file is refused.
	 */
	private function plan_views( ?BaseProduct $existing, array $views, array &$stored, array $colors = array(), array $sizes = array() ): array {
		$current = array();

		foreach ( $existing->views ?? array() as $view ) {
			$current[ $view->key ] = $view;
		}

		$plans = array();
		$keys  = array();

		foreach ( $views as $input ) {
			$key  = is_string( $input['key'] ?? null ) ? $input['key'] : '';
			$old  = '' === $key ? null : ( $current[ $key ] ?? self::reject( DesignerException::BASE_VIEW ) );
			$name = trim( sanitize_text_field( is_string( $input['name'] ?? null ) ? $input['name'] : '' ) );

			if ( true === ( $input['remove'] ?? false ) ) {
				continue;
			}

			if ( null === $old ) {
				$key = BaseView::key_of( $name );
			}

			if ( '' === $name || '' === $key || isset( $keys[ $key ] ) ) {
				self::reject( DesignerException::BASE_VIEW );
			}

			$keys[ $key ] = true;
			$layers       = $old->layers ?? array();
			$clear        = is_array( $input['clear'] ?? null ) ? $input['clear'] : array();

			foreach ( $clear as $layer ) {
				unset( $layers[ (string) $layer ] );
			}

			$new     = array();
			$uploads = is_array( $input['uploads'] ?? null ) ? $input['uploads'] : array();

			// A colour's own background (`background:<key>`) only for a colour of the base product.
			foreach ( array_keys( $layers ) as $layer ) {
				if ( str_starts_with( $layer, BaseView::COLOR_BACKGROUND ) && ! in_array( substr( $layer, strlen( BaseView::COLOR_BACKGROUND ) ), $colors, true ) ) {
					unset( $layers[ $layer ] );
				}
			}

			foreach ( array_merge( BaseView::LAYERS, array( BaseView::SCENE ), array_map( static fn( string $color ): string => BaseView::color_layer( $color ), $colors ) ) as $layer ) {
				$upload = $uploads[ $layer ] ?? null;

				if ( is_array( $upload ) && UPLOAD_ERR_NO_FILE !== ( $upload['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
					$file          = $this->files->store( $upload, true );
					$stored[]      = $file;
					$new[ $layer ] = $file;
					unset( $layers[ $layer ] );
				}
			}

			[ $width, $height ] = $this->template_size( $old, array_diff_key( $layers, array( BaseView::SCENE => true ) ), array_diff_key( $new, array( BaseView::SCENE => true ) ) );

			// A new image comes with its scene, and a removed one takes the scene along.
			$scene = isset( $layers[ BaseView::SCENE ] ) ? $old?->scene : null;

			if ( isset( $new[ BaseView::SCENE ] ) ) {
				$scene = json_decode( is_string( $input['scene'] ?? null ) ? $input['scene'] : '', true );

				if ( ! is_array( $scene ) ) {
					self::reject( DesignerException::BASE_VIEW );
				}
			}

			if ( null !== $scene && array_key_exists( 'scene_preview', $input ) ) {
				$scene['preview'] = '1' === $input['scene_preview'];
			}

			// A field left out keeps its value.
			$pack = is_string( $input['thread_pack'] ?? null ) ? $input['thread_pack'] : ( $old->thread_pack ?? '' );

			if ( '' !== $pack && null === ThreadPacks::find( $pack ) ) {
				self::reject( DesignerException::THREAD_PACK );
			}

			// Sides per size: an own product's, or an import's where the print size follows the size (the owner's choice 2026-11-02).
			$kept = array_values( array_intersect( $old->sizes ?? array(), $sizes ) );
			$only = is_array( $input['sizes'] ?? null ) ? array_values( array_filter( $input['sizes'], 'is_string' ) ) : $kept;

			if ( array() !== array_diff( $only, $sizes ) || ( array() === $only && ! is_array( $input['sizes'] ?? null ) && array() !== ( $old->sizes ?? array() ) ) ) {
				self::reject( DesignerException::BASE_VIEW );
			}

			// A side's values of the first axis and its formats (ADR-115): entered, else kept while they are still the product's.
			$values  = is_array( $input['colors'] ?? null ) ? array_values( array_filter( $input['colors'], 'is_string' ) ) : array_values( array_intersect( $old->colors ?? array(), $colors ) );
			$formats = array_key_exists( 'formats', $input ) ? BaseView::formats_of( $input['formats'] ) : array_intersect_key( $old->formats ?? array(), array_flip( $sizes ) );

			if ( array() !== array_diff( $values, $colors ) || array() !== array_diff( array_map( 'strval', array_keys( $formats ) ), $sizes ) ) {
				self::reject( DesignerException::BASE_VIEW );
			}

			$plans[] = array(
				'key'     => $key,
				'name'    => $name,
				'width'   => $width,
				'height'  => $height,
				'layers'  => $layers,
				'new'     => $new,
				'input'   => $input,
				'pack'    => $pack,
				'sizes'   => $only,
				// A flat side stays flat; only an import makes one.
				'flat'    => true === ( $input['flat'] ?? false ) || true === $old?->flat,
				'scene'   => $scene,
				// A small design area has the price of small extra areas; a field left out keeps its value.
				'small'   => is_scalar( $input['small'] ?? null ) ? '1' === (string) $input['small'] : true === $old?->small,
				'colors'  => $values,
				'formats' => $formats,
				// ADR-122: the views around the product, entered (the import), else kept.
				'guides'  => array_key_exists( 'guides', $input ) ? BaseView::guides_of( $input['guides'] ) : ( $old->guides ?? array() ),
			);
		}

		return $plans;
	}

	/**
	 * The template size of a side: every layer has the same size.
	 *
	 * @param BaseView|null                                                                         $old    Stored side.
	 * @param array<string, int>                                                                    $layers Kept layers (asset ids).
	 * @param array<string, array{file: string, mime: string, width: int, height: int, bytes: int}> $added  New layers.
	 * @return array{0: int, 1: int}
	 * @throws DesignerException When the sizes differ or the side has no layer.
	 * @throws DatabaseException When a kept layer cannot be read.
	 */
	private function template_size( ?BaseView $old, array $layers, array $added ): array {
		$sizes = array();

		foreach ( $added as $file ) {
			$sizes[] = $file['width'] . 'x' . $file['height'];
		}

		if ( array() !== $layers && null !== $old ) {
			$sizes[] = $old->width . 'x' . $old->height;
		}

		if ( array() === $sizes ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		if ( 1 !== count( array_unique( $sizes ) ) ) {
			self::reject( DesignerException::BASE_LAYER_SIZE );
		}

		[ $width, $height ] = array_map( 'intval', explode( 'x', $sizes[0] ) );

		return array( $width, $height );
	}

	/**
	 * A side from its plan.
	 *
	 * @param array{key: string, name: string, width: int, height: int, layers: array<string, int>, new: array<string, mixed>, input: array<string, mixed>, pack: string, sizes: list<string>, flat: bool, scene: array<string, mixed>|null, small: bool, colors: list<string>, formats: array<string, array{width_mm: float, height_mm: float, bleed?: array{0: float, 1: float}}>, guides: list<array{x: float, label: string, figure: int, box: array{x: float, y: float, width: float, height: float}|null, seam: float|null}>} $plan   Plan.
	 * @param array<string, int>                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    $layers Asset id by layer.
	 * @throws DesignerException When the side is invalid.
	 */
	private function view( array $plan, array $layers ): BaseView {
		$number = static fn( string $field ): int => is_scalar( $plan['input'][ $field ] ?? null ) && 1 === preg_match( '/^\d{1,5}$/', trim( (string) $plan['input'][ $field ] ) ) ? (int) trim( (string) $plan['input'][ $field ] ) : -1;
		$sorted = array();

		foreach ( array_merge( BaseView::LAYERS, array( BaseView::SCENE ) ) as $layer ) {
			if ( isset( $layers[ $layer ] ) ) {
				$sorted[ $layer ] = $layers[ $layer ];
			}
		}

		// The colours' own backgrounds after the shared layers.
		foreach ( $layers as $layer => $asset ) {
			if ( str_starts_with( $layer, BaseView::COLOR_BACKGROUND ) ) {
				$sorted[ $layer ] = $asset;
			}
		}

		try {
			$view = new BaseView(
				$plan['key'],
				$plan['name'],
				$plan['width'],
				$plan['height'],
				$sorted,
				array(
					'x'      => $number( 'x' ),
					'y'      => $number( 'y' ),
					'width'  => $number( 'width' ),
					'height' => $number( 'height' ),
				),
				$number( 'width_mm' ),
				$number( 'height_mm' ),
				$number( 'dpi' ),
				$plan['pack'],
				$plan['flat'],
				$plan['scene'],
				$plan['sizes'],
				$plan['small'],
				$plan['colors'],
				$plan['formats'],
				$plan['guides']
			);
		} catch ( InvalidArgumentException ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		// The creator's browser renders the print file, which is stored like any designer file (step 30.9).
		if ( ! DesignerFiles::print_fits( ...$view->print_pixels() ) ) {
			self::reject( DesignerException::BASE_VIEW );
		}

		return $view;
	}

	/**
	 * The base product to store.
	 *
	 * @param BaseProduct|null      $existing Stored base product.
	 * @param string                $name     Name.
	 * @param array<string, string> $fields   General fields.
	 * @param int                   $price    Base price in units.
	 * @param int|null              $category Category.
	 * @phpstan-param list<array{key: string, name: string, hex: string}> $colors
	 * @phpstan-param list<string> $sizes
	 * @phpstan-param list<BaseView> $views
	 *
	 * @param array[]               $colors   Colours.
	 * @param string[]              $sizes    Sizes.
	 * @param BaseView[]            $views    Sides.
	 * @param int                   $extra    Price of each used side after the first.
	 * @param array<string, int>    $size_prices The price of a size that has its own.
	 * @param int                   $small    Price of each further used small side.
	 * @param int[]                 $tags     Product tags (ADR-100).
	 * @throws DesignerException When the base product is invalid (an active one must stay complete).
	 */
	private function base( ?BaseProduct $existing, string $name, array $fields, int $price, ?int $category, array $colors, array $sizes, array $views, int $extra, array $size_prices = array(), int $small = 0, array $tags = array() ): BaseProduct {
		$version = $existing->version ?? 1;

		// A changed template, or a colour or size that is renamed or removed (the owner's choice
		// 2026-10-29, review 30.15), makes waiting designs outdated. A new colour or size does not.
		if ( null !== $existing && ( self::templates( $existing->views ) !== self::templates( $views ) || array() !== array_diff( array_map( static fn( array $color ): string => $color['key'] . '|' . $color['name'], $existing->colors ), array_map( static fn( array $color ): string => $color['key'] . '|' . $color['name'], $colors ) ) || array() !== array_diff( $existing->sizes, $sizes ) ) ) {
			++$version;
		}

		try {
			return new BaseProduct(
				$existing->id ?? null,
				$existing->status ?? BaseProduct::DRAFT,
				$existing->source ?? 'own',
				$name,
				sanitize_textarea_field( $fields['description'] ?? '' ),
				$price,
				$this->currency,
				$category,
				$colors,
				$sizes,
				$views,
				$version,
				$extra,
				mb_substr( sanitize_textarea_field( $fields['note'] ?? $existing->note ?? '' ), 0, 1000 ),
				$size_prices,
				$small,
				// Left out keeps it (e.g. a save without the admin form's tick).
				isset( $fields['background_color'] ) ? '1' === (string) $fields['background_color'] : ( $existing->background_color ?? false ),
				$tags,
				// Phase 59: a fixed default colour and size, kept when left out; one the product no longer has is none.
				self::default_of( $fields['default_color'] ?? $existing->default_color ?? '', array_column( $colors, 'key' ) ),
				self::default_of( $fields['default_size'] ?? $existing->default_size ?? '', $sizes )
			);
		} catch ( InvalidArgumentException ) {
			self::reject( BaseProduct::ACTIVE === ( $existing->status ?? '' ) ? DesignerException::BASE_INCOMPLETE : DesignerException::BASE_VIEW );
		}
	}

	/**
	 * A fixed default (phase 59): one of the base product's colour keys or
	 * sizes, else '' (none).
	 *
	 * @param mixed    $value   The value given or kept.
	 * @param string[] $offered The colour keys or sizes.
	 */
	private static function default_of( mixed $value, array $offered ): string {
		return is_string( $value ) && in_array( $value, $offered, true ) ? $value : '';
	}

	/**
	 * The same base product with another status.
	 *
	 * @param BaseProduct $base   Base product.
	 * @param string      $status New status.
	 * @throws DesignerException When it is incomplete for the status.
	 */
	private function with_status( BaseProduct $base, string $status ): BaseProduct {
		try {
			return new BaseProduct( $base->id, $status, $base->source, $base->name, $base->description, $base->base_units, $base->currency, $base->category_id, $base->colors, $base->sizes, $base->views, $base->version, $base->extra_side_units, $base->note, $base->size_prices, $base->small_side_units, $base->background_color, $base->tag_ids, $base->default_color, $base->default_size );
		} catch ( InvalidArgumentException ) {
			self::reject( DesignerException::BASE_INCOMPLETE );
		}
	}

	/**
	 * The same base product with other layers on a side, as a new version.
	 *
	 * @param BaseProduct        $base   Base product.
	 * @param int                $index  The side's place.
	 * @param array<string, int> $layers      Asset id by layer.
	 * @param bool               $new_version Whether it is a new version (a silhouette is not).
	 * @throws DesignerException When the side is invalid.
	 */
	private function with_layers( BaseProduct $base, int $index, array $layers, bool $new_version = true ): BaseProduct {
		$view = $base->views[ $index ];

		try {
			$side  = $view->with_layers( $layers );
			$views = array_map( static fn( BaseView $other ): BaseView => $other->key === $side->key ? $side : $other, $base->views );

			return new BaseProduct( $base->id, $base->status, $base->source, $base->name, $base->description, $base->base_units, $base->currency, $base->category_id, $base->colors, $base->sizes, $views, $new_version ? $base->version + 1 : $base->version, $base->extra_side_units, $base->note, $base->size_prices, $base->small_side_units, $base->background_color, $base->tag_ids, $base->default_color, $base->default_size );
		} catch ( InvalidArgumentException ) {
			self::reject( DesignerException::BASE_VIEW );
		}
	}

	/**
	 * The prices per size in units: a size left empty has none of its own.
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param string   $json  JSON: the price as entered by size.
	 * @param string[] $sizes The base product's sizes.
	 * @return array<string, int>
	 * @throws DesignerException When a price is invalid.
	 */
	private function size_prices( string $json, array $sizes ): array {
		$entered = json_decode( $json, true );
		$units   = array();

		foreach ( is_array( $entered ) ? $entered : array() as $size => $text ) {
			if ( is_scalar( $text ) && '' !== trim( (string) $text ) && in_array( (string) $size, $sizes, true ) ) {
				$units[ (string) $size ] = $this->price( (string) $text );
			}
		}

		return $units;
	}

	/**
	 * The price of an extra design area in units at the store precision; 0 is allowed.
	 *
	 * @param string $text Decimal as entered; empty is 0.
	 * @throws DesignerException When it is not a price of at least 0 at the store precision.
	 */
	private function extra_price( string $text ): int {
		$text = str_replace( ',', '.', trim( $text ) );

		if ( '' === $text ) {
			return 0;
		}

		try {
			$units = SalesAmount::parse( $text );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::reject( DesignerException::BASE_EXTRA );
		}

		if ( $units < 0 || ! PricingMath::fits_precision( $units, $this->decimals ) ) {
			self::reject( DesignerException::BASE_EXTRA );
		}

		return $units;
	}

	/**
	 * The base price in units at the store precision.
	 *
	 * @param string $text Decimal as entered.
	 * @throws DesignerException When it is not a positive price at the store precision.
	 */
	private function price( string $text ): int {
		$text = str_replace( ',', '.', trim( $text ) );

		try {
			$units = SalesAmount::parse( $text );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::reject( DesignerException::BASE_PRICE );
		}

		if ( $units < 1 || ! PricingMath::fits_precision( $units, $this->decimals ) ) {
			self::reject( DesignerException::BASE_PRICE );
		}

		return $units;
	}

	/**
	 * The default product category, or null.
	 *
	 * @param string $value Term id as entered.
	 * @throws DesignerException When it is not a product category.
	 */
	private static function category( string $value ): ?int {
		$id = absint( $value );

		if ( 0 === $id ) {
			return null;
		}

		$term = get_term( $id, 'product_cat' );

		if ( ! $term instanceof WP_Term ) {
			self::reject( DesignerException::BASE_CATEGORY );
		}

		return $id;
	}

	/**
	 * The product tags as chosen (ADR-100): existing `product_tag` terms
	 * only, in id order; the plugin never creates a tag (ADR-033).
	 *
	 * @param string $value Term ids as JSON.
	 * @return list<int>
	 * @throws DesignerException When one is not a product tag.
	 */
	private static function tags( string $value ): array {
		$decoded = json_decode( $value, true );
		$ids     = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $id ) {
			$id = is_numeric( $id ) ? (int) $id : 0;

			if ( $id < 1 || ! get_term( $id, 'product_tag' ) instanceof WP_Term ) {
				self::reject( DesignerException::BASE_TAG );
			}

			$ids[] = $id;
		}

		$ids = array_values( array_unique( $ids ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * A stored base product.
	 *
	 * @param int $id Id.
	 * @throws DesignerException When it does not exist.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function existing( int $id ): BaseProduct {
		$base = $this->bases->find( $id );

		if ( null === $base ) {
			self::reject( DesignerException::BASE_UNKNOWN );
		}

		return $base;
	}

	/**
	 * Deletes layer records and files no side uses any more. A failure is
	 * left as an orphan file (never a broken template).
	 *
	 * @phpstan-param list<int> $ids
	 *
	 * @param int[] $ids Asset ids.
	 */
	private function forget_layers( array $ids ): void {
		foreach ( $ids as $id ) {
			try {
				$asset = $this->assets->find( $id );

				if ( null !== $asset && DesignerAssetRepository::LAYER === $asset['kind'] ) {
					$this->assets->delete( $id );
					$this->files->delete( $asset['file'] );
				}
			} catch ( DatabaseException ) {
				continue;
			}
		}
	}

	/**
	 * The keys of the small design areas.
	 *
	 * @param BaseView[] $views Sides.
	 * @return list<string>
	 */
	private static function small_sides( array $views ): array {
		return array_values( array_map( static fn( BaseView $view ): string => $view->key, array_filter( $views, static fn( BaseView $view ): bool => $view->small ) ) );
	}

	/**
	 * The cutout layer of each side (ADR-099), by side key.
	 *
	 * @param BaseView[] $views Sides.
	 * @return array<string, int>
	 */
	private static function cutouts( array $views ): array {
		$cutouts = array();

		foreach ( $views as $view ) {
			if ( isset( $view->layers[ BaseView::CUTOUT ] ) ) {
				$cutouts[ $view->key ] = $view->layers[ BaseView::CUTOUT ];
			}
		}

		return $cutouts;
	}

	/**
	 * What changed, for the audit (field names only).
	 *
	 * @param BaseProduct $before Before.
	 * @param BaseProduct $after  After.
	 * @return list<string>
	 */
	private static function changes( BaseProduct $before, BaseProduct $after ): array {
		$fields = array(
			'name'             => array( $before->name, $after->name ),
			'description'      => array( $before->description, $after->description ),
			'note'             => array( $before->note, $after->note ),
			'size_prices'      => array( $before->size_prices, $after->size_prices ),
			'base_price'       => array( $before->base_units, $after->base_units ),
			'extra_side_price' => array( $before->extra_side_units, $after->extra_side_units ),
			'small_side_price' => array( $before->small_side_units, $after->small_side_units ),
			'background_color' => array( $before->background_color, $after->background_color ),
			'small_sides'      => array( self::small_sides( $before->views ), self::small_sides( $after->views ) ),
			'category_id'      => array( $before->category_id, $after->category_id ),
			'tag_ids'          => array( $before->tag_ids, $after->tag_ids ),
			// Phase 59: what the shop shows first; no new version.
			'default_color'    => array( $before->default_color, $after->default_color ),
			'default_size'     => array( $before->default_size, $after->default_size ),
			'colors'           => array( $before->colors, $after->colors ),
			'sizes'            => array( $before->sizes, $after->sizes ),
			'views'            => array( self::templates( $before->views ), self::templates( $after->views ) ),
			// Not part of the templates (ADR-099), audited on its own.
			'cutout'           => array( self::cutouts( $before->views ), self::cutouts( $after->views ) ),
		);

		return array_keys( array_filter( $fields, static fn( array $pair ): bool => $pair[0] !== $pair[1] ) );
	}

	/**
	 * The sides as comparable arrays.
	 *
	 * @phpstan-param list<BaseView> $views
	 *
	 * @param BaseView[] $views Sides.
	 * @return list<array<string, mixed>>
	 */
	private static function templates( array $views ): array {
		// The switch of the preview, the cutout (ADR-099: only the mockups), the silhouette (ADR-114: only the images without background) and the order of the sides change nothing a design was made on.
		$templates = array_map(
			static function ( BaseView $view ): array {
				$template = $view->to_array();

				unset( $template['scene']['preview'], $template['layers'][ BaseView::CUTOUT ], $template['layers'][ BaseView::SILHOUETTE ] );

				return $template;
			},
			$views
		);

		usort( $templates, static fn( array $a, array $b ): int => $a['key'] <=> $b['key'] );

		return $templates;
	}

	/**
	 * Refuses with a reason.
	 *
	 * @param string $reason DesignerException reason.
	 * @throws DesignerException Always.
	 */
	private static function reject( string $reason ): never {
		throw new DesignerException( $reason );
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
