<?php
/**
 * The creator's designer drafts.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use InvalidArgumentException;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\ShapeGroups;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\Files\ClipartRules;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerImages;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use OverflowException;

defined( 'ABSPATH' ) || exit;

/**
 * The creator's side of the designer before submission (step 30.8,
 * ADR-080 pkt. 3–4): start a designer product on an active base product,
 * save its draft and delete a product that never left the draft. The
 * creator is the one the caller resolved through CreatorContext (ADR-007);
 * every product is looked up with the creator, so another creator's product
 * is "not found". An administrator viewing as a creator (ADR-075) may edit
 * drafts, submit them (phase 64) and decide like the creator (DesignerShop).
 *
 * A draft holds the title, description, chosen colours and sizes, the
 * profit (a percent of the base price or a fixed amount, incl. VAT, never
 * below 0), the design (DesignValidator) and the price it gives now.
 */
class DesignerDrafts {

	/**
	 * Largest profit value (a percent or an amount).
	 */
	public const MAX_PROFIT = 100000;

	/**
	 * The longest side of a draft's small picture (phase 65).
	 */
	public const PREVIEW_PIXELS = 480;

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository $products    Designer products.
	 * @param BaseProductRepository     $bases       Base products.
	 * @param AuditTrail                $audit       Audit trail.
	 * @param Transaction               $transaction Transaction.
	 * @param int                       $decimals    Store price decimals.
	 * @param DesignerFiles             $files       Files (a deleted product's submission files).
	 * @param DesignerBaseNames|null    $names       The base products' former names; null for the current ones only.
	 */
	public function __construct(
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private AuditTrail $audit,
		private Transaction $transaction,
		private int $decimals,
		private DesignerFiles $files,
		private ?DesignerBaseNames $names = null
	) {
	}

	/**
	 * The creator's addition in a stored name.
	 *
	 * @param string      $title   The stored name.
	 * @param Creator     $creator The creator.
	 * @param BaseProduct $base    The base product it was made on.
	 */
	public function addition( string $title, Creator $creator, BaseProduct $base ): string {
		return $this->names?->addition( $title, $creator, $base ) ?? DesignerNames::postfix( $title, DesignerNames::prefix( $creator->display_name, $base->name ), $base->name );
	}

	/**
	 * The names a base product has had, longest first.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<string>
	 * @throws DatabaseException When they cannot be read.
	 */
	public function base_names( BaseProduct $base ): array {
		return $this->names?->names( $base ) ?? array( $base->name );
	}

	/**
	 * Keeps the small picture of one of the creator's drafts their browser
	 * drew after a save (phase 65): a JPEG of at most PREVIEW_PIXELS. It
	 * replaces the one before under the product's lock; the new file goes
	 * when anything fails, the old one after the commit.
	 *
	 * @param Creator      $creator The creator.
	 * @param int          $product Designer product.
	 * @param array<mixed> $upload  The JPEG (one entry of $_FILES).
	 * @throws DesignerException When it is not theirs or the file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function set_preview( Creator $creator, int $product, array $upload ): void {
		$file = $this->files->store( $upload );

		try {
			if ( 'image/jpeg' !== $file['mime'] ) {
				self::refuse( DesignerException::FILE_TYPE );
			}

			if ( max( $file['width'], $file['height'] ) > self::PREVIEW_PIXELS ) {
				self::refuse( DesignerException::BASE_LAYER_SIZE );
			}

			$old = $this->transaction->run(
				function () use ( $creator, $product, $file ): ?string {
					$row = $this->products->locked_draft_preview( $product, $creator->id ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );

					$this->products->set_draft_preview( $product, $file['file'] );

					return $row['preview'];
				}
			);
		} catch ( DesignerException | DatabaseException $e ) {
			$this->files->delete( $file['file'] );

			throw $e;
		}

		if ( null !== $old ) {
			$this->files->delete( $old );
		}
	}

	/**
	 * Starts a designer product on an active base product.
	 *
	 * @param Creator     $creator The creator.
	 * @param int         $base_id Base product.
	 * @param string|null $color   The colour the creator chose on the product page (phase 65); the first colour when it is none of the base product's.
	 * @return int The designer product's id.
	 * @throws DesignerException When the base product is not active.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function create( Creator $creator, int $base_id, ?string $color = null ): int {
		$base  = $this->active_base( $base_id, $creator );
		$first = in_array( $color, array_column( $base->colors, 'key' ), true ) ? (string) $color : ( $base->colors[0]['key'] ?? '' );

		return $this->transaction->run(
			function () use ( $creator, $base, $first ): int {
				[ $product ] = $this->products->create(
					$creator->id,
					(int) $base->id,
					$this->fields(
						$base,
						DesignerNames::prefix( $creator->display_name, $base->name ),
						$base->description,
						$this->colors_of( array( $first ), $base ),
						// ADR-160: a phone case's main image starts on the model the base product shows first.
						$this->sizes_of( array_merge( array( $base->default_size ), $base->sizes ), $base ),
						'fixed',
						0,
						array(
							'version' => DesignValidator::VERSION,
							'sides'   => array(),
						)
					)
				);
				$this->audit->record(
					AuditAction::DesignerProductCreated,
					$creator->id,
					array(
						'design_product_id' => $product,
						'base_id'           => (int) $base->id,
					)
				);

				return $product;
			}
		);
	}

	/**
	 * "Copy design" (ADR-096 pkt. 7): a new designer product whose first
	 * draft has the setup of the newest version of one of the creator's
	 * products, in any status. The design is checked again against the base
	 * product as it is now (its sides, colours and sizes); files are not
	 * copied, so the copy renders its own at submission.
	 *
	 * @param Creator         $creator   The creator.
	 * @param int             $product   The designer product to copy.
	 * @param DesignValidator $validator The design check for this creator.
	 * @return int The new designer product's id.
	 * @throws DesignerException When the product is unknown, its base product is not active or its setup is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function duplicate( Creator $creator, int $product, DesignValidator $validator ): int {
		$row     = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$version = $this->products->newest( $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$base    = $this->active_base( (int) $row['base_id'], $creator );
		$prefix  = DesignerNames::prefix( $creator->display_name, $base->name );
		$design  = json_decode( (string) $version['design'], true );
		$offered = array_column( $base->colors, 'key' );
		$colors  = $this->colors_of( json_decode( (string) $version['colors'], true ), $base );
		$sizes   = $this->sizes_of( json_decode( (string) $version['sizes'], true ), $base );
		$kind    = in_array( $version['profit_kind'], array( 'percent', 'fixed' ), true ) ? (string) $version['profit_kind'] : 'fixed';
		$colors  = array() === $colors ? array( $offered[0] ?? '' ) : $colors;

		$fields = $this->fields(
			$base,
			$this->copy_title( $prefix, $this->addition( (string) $version['title'], $creator, $base ) ),
			(string) $version['description'],
			$colors,
			array() === $sizes ? $base->sizes : $sizes,
			$kind,
			$this->profit_units( $version['profit_value'] ),
			$validator->validate( self::known_sides( is_array( $design ) ? $design : array(), $base ), $base, $this->bases->provider( (int) $base->id )['stitches'] ?? array(), $colors, ClipartRules::used( $version['design'] ), ShapeGroups::of( $base, $this->bases->provider( (int) $base->id ) ) ),
			$version['extras'] ?? null
		);

		$fields['primary_image'] = DesignerImages::valid( $version['primary_image'] ?? null, $fields['design'], $colors ) ? $version['primary_image'] : null;

		return $this->transaction->run(
			function () use ( $creator, $base, $fields, $product ): int {
				[ $copy ] = $this->products->create( $creator->id, (int) $base->id, $fields );
				$this->audit->record(
					AuditAction::DesignerProductCreated,
					$creator->id,
					array(
						'design_product_id' => $copy,
						'base_id'           => (int) $base->id,
						'copied_from'       => $product,
					)
				);

				return $copy;
			}
		);
	}

	/**
	 * "Use on another product" (phase 74, ADR-133): a new designer product
	 * on another base product of the same provider whose first draft has the
	 * embroidered design of the newest version of one of the creator's
	 * products, each side in the same millimetres (DesignTransfer). Colours
	 * and sizes with the same keys stay chosen; files are not copied.
	 *
	 * @param Creator         $creator   The creator.
	 * @param int             $product   The designer product whose design moves.
	 * @param int             $target    The target base product.
	 * @param DesignValidator $validator The design check for this creator.
	 * @return array{id: int, dropped: list<string>, smaller: list<string>} The new product, the sides left out and the sides made smaller.
	 * @throws DesignerException When the product is unknown, the target is not active or not allowed, or nothing can move.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function transfer( Creator $creator, int $product, int $target, DesignValidator $validator ): array {
		$row     = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$version = $this->products->newest( $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$from    = $this->bases->find( (int) $row['base_id'] ) ?? self::refuse( DesignerException::BASE_UNKNOWN );
		$base    = $this->active_base( $target, $creator );

		$groups = array( $this->cover_group( $from ), $this->cover_group( $base ) );

		if ( ! DesignTransfer::allowed( $from, $base, ...$groups ) ) {
			self::refuse( DesignerException::DESIGN_TRANSFER );
		}

		$stored   = json_decode( (string) $version['design'], true );
		$stitches = $this->bases->provider( (int) $base->id )['stitches'] ?? array();
		$moved    = DesignTransfer::move( is_array( $stored ) ? $stored : array(), $from, $base, $stitches, DesignTransfer::covers( $from, $base, ...$groups ) );

		if ( array() === $moved['moved'] ) {
			self::refuse( DesignerException::DESIGN_TRANSFER );
		}

		$prefix  = DesignerNames::prefix( $creator->display_name, $base->name );
		$offered = array_column( $base->colors, 'key' );
		$colors  = $this->colors_of( json_decode( (string) $version['colors'], true ), $base );
		$sizes   = $this->sizes_of( json_decode( (string) $version['sizes'], true ), $base );
		$kind    = in_array( $version['profit_kind'], array( 'percent', 'fixed' ), true ) ? (string) $version['profit_kind'] : 'fixed';
		$colors  = array() === $colors ? array( $offered[0] ?? '' ) : $colors;
		$postfix = $this->addition( (string) $version['title'], $creator, $from );
		// The same name on the other product, e.g. "Nova Cap - Stream", unless that is taken.
		$title  = DesignerNames::full( $prefix, $postfix );
		$title  = $this->products->name_taken( $title, 0 ) ? $this->copy_title( $prefix, $postfix ) : $title;
		$fields = $this->fields(
			$base,
			$title,
			(string) $version['description'],
			$colors,
			array() === $sizes ? $base->sizes : $sizes,
			$kind,
			$this->profit_units( $version['profit_value'] ),
			// A clipart comes along only where it is offered (ADR-121): another base product does not keep it.
			$validator->validate( $moved['design'], $base, $stitches, $colors, array(), ShapeGroups::of( $base, $this->bases->provider( (int) $base->id ) ) )
		);

		$id = $this->transaction->run(
			function () use ( $creator, $base, $fields, $product ): int {
				[ $copy ] = $this->products->create( $creator->id, (int) $base->id, $fields );
				$this->audit->record(
					AuditAction::DesignerProductCreated,
					$creator->id,
					array(
						'design_product_id' => $copy,
						'base_id'           => (int) $base->id,
						'copied_from'       => $product,
					)
				);

				return $copy;
			}
		);

		return array(
			'id'      => $id,
			'dropped' => $moved['dropped'],
			'smaller' => $moved['smaller'],
		);
	}

	/**
	 * "Get the design from another product" (phase 74): the embroidered
	 * design of another of the creator's products into this draft, in the
	 * same millimetres. It replaces what the draft has on the sides it lands
	 * on; the draft's other sides, colours, sizes and profit stay.
	 *
	 * @param Creator         $creator   The creator.
	 * @param int             $product   The draft's designer product.
	 * @param int             $source    The product the design comes from.
	 * @param DesignValidator $validator The design check for this creator.
	 * @return array{dropped: list<string>, smaller: list<string>}
	 * @throws DesignerException When a product is unknown, this one has no draft, or the design cannot come along.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function import( Creator $creator, int $product, int $source, DesignValidator $validator ): array {
		$row     = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$draft   = $this->products->draft( $product ) ?? self::refuse( DesignerException::DESIGN_NOT_DRAFT );
		$base    = $this->bases->find( (int) $row['base_id'] ) ?? self::refuse( DesignerException::BASE_UNKNOWN );
		$other   = $this->products->find( $creator->id, $source ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$version = $this->products->newest( $source ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$from    = $this->bases->find( (int) $other['base_id'] ) ?? self::refuse( DesignerException::BASE_UNKNOWN );

		$groups = array( $this->cover_group( $from ), $this->cover_group( $base ) );

		if ( $source === $product || ! DesignTransfer::importable( $from, $base, ...$groups ) ) {
			self::refuse( DesignerException::DESIGN_TRANSFER );
		}

		$stored   = json_decode( (string) $version['design'], true );
		$stitches = $this->bases->provider( (int) $base->id )['stitches'] ?? array();
		// Phase 87: a cover's design from another product on the same cover or a linked one.
		$moved = DesignTransfer::move( is_array( $stored ) ? $stored : array(), $from, $base, $stitches, $from->id === $base->id || DesignTransfer::covers( $from, $base, ...$groups ) );

		if ( array() === $moved['moved'] ) {
			self::refuse( DesignerException::DESIGN_TRANSFER );
		}

		$current = json_decode( (string) $draft['design'], true );
		$merged  = DesignTransfer::merge( is_array( $current ) ? $current : array(), $moved['design'] );
		$colors  = $this->colors_of( json_decode( (string) $draft['colors'], true ), $base );
		// What the draft and the live version have stays (ADR-121 pkt. 7); the other product's cliparts only on the same base product.
		$kept   = ClipartRules::used( $draft['design'] ?? null, $this->products->live( $product )['design'] ?? null, $from->id === $base->id ? $version['design'] : null );
		$fields = $this->fields(
			$base,
			(string) $draft['title'],
			(string) $draft['description'],
			$colors,
			$this->sizes_of( json_decode( (string) $draft['sizes'], true ), $base ),
			in_array( $draft['profit_kind'], array( 'percent', 'fixed' ), true ) ? (string) $draft['profit_kind'] : 'fixed',
			$this->profit_units( $draft['profit_value'] ),
			$validator->validate( $merged, $base, $stitches, $colors, $kept, ShapeGroups::of( $base, $this->bases->provider( (int) $base->id ) ) ),
			$draft['extras'] ?? null
		);

		$fields['primary_image'] = DesignerImages::valid( $draft['primary_image'] ?? null, $fields['design'], $colors ) ? $draft['primary_image'] : null;

		$this->products->save_draft( (int) $draft['id'], $fields );

		return array(
			'dropped' => $moved['dropped'],
			'smaller' => $moved['smaller'],
		);
	}

	/**
	 * The creator's other products whose embroidered design can come into
	 * this one (phase 74), newest first.
	 *
	 * @param Creator $creator The creator.
	 * @param int     $product The designer product.
	 * @return list<array{id: int, title: string}>
	 * @throws DesignerException When the product is unknown.
	 * @throws DatabaseException When they cannot be read.
	 */
	public function import_sources( Creator $creator, int $product ): array {
		$row  = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$base = $this->bases->find( (int) $row['base_id'] );

		if ( null === $base ) {
			return array();
		}

		$bases   = array();
		$sources = array();

		foreach ( $this->products->for_creator( $creator->id ) as $other ) {
			$id      = (int) $other['id'];
			$base_id = (int) $other['base_id'];

			if ( $id === $product ) {
				continue;
			}

			if ( ! array_key_exists( $base_id, $bases ) ) {
				$bases[ $base_id ] = $this->bases->find( $base_id );
			}

			$from   = $bases[ $base_id ];
			$groups = null === $from ? array( '', '' ) : array( $this->cover_group( $from ), $this->cover_group( $base ) );
			$design = null === $from || ! DesignTransfer::importable( $from, $base, ...$groups ) ? null : json_decode( (string) ( $this->products->version( (int) $other['version_id'] )['design'] ?? '' ), true );
			// Only a design with embroidery to bring, or a cover's design from the same or a linked cover (phase 87).
			$cover = null !== $from && ( $from->id === $base->id || DesignTransfer::covers( $from, $base, ...$groups ) );

			if ( null !== $from && is_array( $design ) && ( DesignTransfer::has_embroidery( $design, $from ) || ( $cover && DesignTransfer::has_cover( $design, $from ) ) ) ) {
				$sources[] = array(
					'id'    => $id,
					'title' => (string) $other['title'],
				);
			}
		}

		return $sources;
	}

	/**
	 * The base products a creator's design can move to (phase 74).
	 *
	 * @param Creator $creator The creator.
	 * @param int     $product The designer product.
	 * @return list<BaseProduct>
	 * @throws DesignerException When the product is unknown.
	 * @throws DatabaseException When it cannot be read.
	 */
	public function transfer_targets( Creator $creator, int $product ): array {
		$row  = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$from = $this->bases->find( (int) $row['base_id'] );

		if ( null === $from ) {
			return array();
		}

		// Phase 80 (ADR-142): only base products open to the creator.
		$open = $this->bases->open_to( $creator->id );

		$group = $this->cover_group( $from );

		return array_values( array_filter( $this->bases->all(), fn( BaseProduct $base ): bool => BaseProduct::ACTIVE === $base->status && isset( $open[ (int) $base->id ] ) && DesignTransfer::allowed( $from, $base, $group, $this->cover_group( $base ) ) ) );
	}

	/**
	 * A base product's cover group (phase 87, ADR-151): the name the
	 * administrator gave the covers whose designs can go between them; ''
	 * for none.
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function cover_group( BaseProduct $base ): string {
		return null === $base->id ? '' : DesignTransfer::group( $this->bases->provider( $base->id )['cover_group'] ?? '' );
	}

	/**
	 * Saves the draft of a creator's designer product.
	 *
	 * @param Creator              $creator   The creator.
	 * @param int                  $product   Designer product.
	 * @param array<string, mixed> $input     `title` (the creator's addition to the name), `colors`, `sizes`, `profit_kind`, `profit_value` (decimal string), `design`, `primary_image`, `same_name` (true: the creator confirmed a name another product has), `title_base` (the addition the editor opened with: an unchanged `title` keeps the stored name).
	 * @param DesignValidator      $validator The design check for this creator.
	 * @throws DesignerException When the product or its draft is unknown, or a value is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function save( Creator $creator, int $product, array $input, DesignValidator $validator ): void {
		$row    = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$draft  = $this->products->draft( $product ) ?? self::refuse( DesignerException::DESIGN_NOT_DRAFT );
		$base   = $this->bases->find( (int) $row['base_id'] ) ?? self::refuse( DesignerException::BASE_UNKNOWN );
		$prefix = DesignerNames::prefix( $creator->display_name, $base->name );
		$stored = (string) $draft['title'];
		$typed  = is_string( $input['title'] ?? null ) ? $input['title'] : '';
		// An editor that did not touch the name it opened with keeps the stored addition (an administrator may have renamed it, ADR-124), after the base product's current name.
		$title = is_string( $input['title_base'] ?? null ) && $typed === $input['title_base']
			? DesignerNames::full( $prefix, $this->addition( $stored, $creator, $base ) )
			: DesignerNames::full( $prefix, sanitize_text_field( $typed ) );

		if ( mb_strlen( $title ) > 120 ) {
			self::refuse( DesignerException::DESIGN_TITLE );
		}

		// Another product's name only once confirmed (`same_name`), or the draft already has it (ADR-124).
		$kept = $title === $stored && $title !== $prefix;

		if ( ! $kept && true !== ( $input['same_name'] ?? null ) && $this->products->name_taken( $title, $product ) ) {
			self::refuse( DesignerException::DESIGN_NAME_TAKEN );
		}

		$kind  = $input['profit_kind'] ?? null;
		$value = $this->profit_units( $input['profit_value'] ?? null );

		if ( ! in_array( $kind, array( 'percent', 'fixed' ), true ) ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}

		// What the saved draft and the live version have, stays (ADR-121 pkt. 7).
		$kept   = ClipartRules::used( $draft['design'] ?? null, $this->products->live( $product )['design'] ?? null );
		$colors = $this->colors_of( $input['colors'] ?? null, $base );
		$fields = $this->fields(
			$base,
			$title,
			$base->description,
			$colors,
			$this->sizes_of( $input['sizes'] ?? null, $base ),
			$kind,
			$value,
			$validator->validate( $input['design'] ?? null, $base, $this->bases->provider( (int) $row['base_id'] )['stitches'] ?? array(), $colors, $kept, ShapeGroups::of( $base, $this->bases->provider( (int) $row['base_id'] ) ) ),
			// Phase 81: left out keeps what the draft has.
			array_key_exists( 'extras', $input ) ? $input['extras'] : ( $draft['extras'] ?? null )
		);

		// The image the creator chose, kept only while it names a mockup of the design (ADR-096).
		$fields['primary_image'] = DesignerImages::valid( $input['primary_image'] ?? null, $fields['design'], $colors ) ? $input['primary_image'] : null;

		$this->products->save_draft( (int) $draft['id'], $fields );
	}

	/**
	 * Deletes a designer product that never reached the shop, for good.
	 *
	 * @param Creator     $creator The creator.
	 * @param int         $product Designer product.
	 * @param AuditAction $action  What the audit trail records (an administrator's own, ADR-124).
	 * @throws DesignerException When it is unknown or has been submitted.
	 * @throws DatabaseException When it cannot be deleted.
	 */
	public function delete( Creator $creator, int $product, AuditAction $action = AuditAction::DesignerProductDeleted ): void {
		$row = $this->products->product( $product );

		if ( null === $row || $creator->id !== (int) $row['creator_id'] ) {
			self::refuse( DesignerException::DESIGN_UNKNOWN );
		}

		$files = $this->transaction->run(
			function () use ( $creator, $product, $action ): array {
				// Locked first, so a submission or an attached file cannot slip in between (review 30.15).
				$this->products->lock_versions( $product );
				$files = $this->products->files_of( $product );

				if ( ! $this->products->delete_draft_product( $product ) ) {
					throw new DesignerException( DesignerException::DESIGN_NOT_DRAFT );
				}

				$this->audit->record( $action, $creator->id, array( 'design_product_id' => $product ) );

				return $files;
			}
		);

		// The submission files of its drafts and withdrawn versions (step 30.9), once the rows are gone.
		foreach ( $files as $name ) {
			$this->files->delete( $name );
		}
	}

	/**
	 * The draft fields with the price they give now.
	 *
	 * @phpstan-param list<string> $colors
	 * @phpstan-param list<string> $sizes
	 *
	 * @param BaseProduct                                                           $base        Base product.
	 * @param string                                                                $title       Title.
	 * @param string                                                                $description Description.
	 * @param string[]                                                              $colors      Colour keys.
	 * @param string[]                                                              $sizes       Sizes.
	 * @param string                                                                $kind        `percent` or `fixed`.
	 * @param int                                                                   $value       Profit value in units (a percent × 10 000 or an amount).
	 * @param array{version: int, sides: array<string, list<array<string, mixed>>>} $design Design.
	 * @param mixed                                                                 $extras The values of the third choice the creator ticked (phase 81); null for all.
	 * @return array<string, mixed>
	 * @throws DesignerException When the colours, sizes or price are invalid.
	 */
	private function fields( BaseProduct $base, string $title, string $description, array $colors, array $sizes, string $kind, int $value, array $design, mixed $extras = null ): array {
		if ( array() === $colors || in_array( '', $colors, true ) || array() === $sizes ) {
			self::refuse( DesignerException::DESIGN_OPTIONS );
		}

		$extras = self::ticked( $base, $extras );

		// Phase 78: only the pairs the provider makes are variations, and at most DesignerVariations::MAX; phase 81: each value of the third choice too.
		$variations = DesignerVariations::count( $colors, $sizes, DesignerVariations::pairs( $base, null === $base->id ? null : $this->bases->provider( $base->id ) ), $base->extra, $extras );

		if ( 0 === $variations ) {
			self::refuse( DesignerException::DESIGN_OPTIONS );
		}

		if ( $variations > DesignerVariations::MAX ) {
			self::refuse( DesignerException::DESIGN_VARIATIONS );
		}

		try {
			$price = DesignerPrices::compute( 1, SalesAmount::format( DesignerPrices::secured_base( $base, $design, $sizes, null, $colors ) ), $kind, SalesAmount::format( $value ), $base->currency, $this->decimals );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}

		return array(
			'base_version' => $base->version,
			'title'        => $title,
			'description'  => $description,
			'colors'       => $colors,
			'sizes'        => $sizes,
			'sides'        => self::all_sides( $design ),
			'design'       => $design,
			'profit_kind'  => $kind,
			'profit_value' => SalesAmount::format( $value ),
			'quoted_price' => SalesAmount::format( $price->price_units() ),
			'extras'       => $extras,
		);
	}

	/**
	 * The values of the third choice a design offers (phase 81, ADR-143): the
	 * ticked ones in the choice's order with the standard always, or null
	 * for all of them when the creator does not choose. A value the base
	 * product no longer has is dropped.
	 *
	 * @param BaseProduct $base   Base product.
	 * @param mixed       $extras The ticked keys (a list or its JSON); null for all.
	 * @return list<string>|null
	 */
	private static function ticked( BaseProduct $base, mixed $extras ): ?array {
		$decoded = is_string( $extras ) ? json_decode( $extras, true ) : $extras;

		if ( null === $base->extra || ! $base->extra->creator_chooses || ! is_array( $decoded ) ) {
			return null;
		}

		return $base->extra->offered( array_values( array_filter( $decoded, 'is_string' ) ) );
	}

	/**
	 * A free name for a copy: the original's addition followed by "(copy)",
	 * "(copy 2)" … within the name's length.
	 *
	 * @param string $prefix  The fixed part of the name.
	 * @param string $postfix The original's addition.
	 * @throws DatabaseException When the names cannot be read.
	 */
	private function copy_title( string $prefix, string $postfix ): string {
		$title = '';

		for ( $number = 1; $number <= 20; $number++ ) {
			$mark = __( '(copy)', 'merchboard' );

			if ( $number > 1 ) {
				/* translators: %d: the number of the copy (2 or more). */
				$mark = sprintf( __( '(copy %d)', 'merchboard' ), $number );
			}

			$room  = max( 0, 120 - mb_strlen( $prefix ) - mb_strlen( DesignerNames::SEPARATOR ) - mb_strlen( $mark ) - 1 );
			$title = DesignerNames::full( $prefix, trim( mb_substr( $postfix, 0, $room ) . ' ' . $mark ) );

			if ( ! $this->products->name_taken( $title, 0 ) ) {
				break;
			}
		}

		return $title;
	}

	/**
	 * A design without the sides, colours and threads of sides the base
	 * product no longer has, so a copy of an old design is not refused.
	 *
	 * @param array<mixed, mixed> $design The stored design.
	 * @param BaseProduct         $base   The base product as it is now.
	 * @return array<mixed, mixed>
	 */
	private static function known_sides( array $design, BaseProduct $base ): array {
		$keys = array_flip( array_map( static fn( $view ): string => $view->key, $base->views ) );
		$keep = static function ( array $part ) use ( $keys ): array {
			foreach ( array( 'sides', 'background', 'threads' ) as $field ) {
				if ( isset( $part[ $field ] ) && is_array( $part[ $field ] ) ) {
					$part[ $field ] = array_intersect_key( $part[ $field ], $keys );
				}
			}

			return $part;
		};

		$design = $keep( $design );

		if ( isset( $design['designs'] ) && is_array( $design['designs'] ) ) {
			$design['designs'] = array_map( static fn( mixed $item ): mixed => is_array( $item ) ? $keep( $item ) : $item, $design['designs'] );
		}

		return $design;
	}

	/**
	 * The sides of every design of a product (the shared one and the
	 * colour designs, ADR-096), in the order first met.
	 *
	 * @param array<string, mixed> $design Validated design.
	 * @return list<string>
	 */
	private static function all_sides( array $design ): array {
		$sides = array_keys( (array) ( $design['sides'] ?? array() ) );

		foreach ( (array) ( $design['designs'] ?? array() ) as $item ) {
			$sides = array_merge( $sides, array_keys( (array) ( is_array( $item ) ? ( $item['sides'] ?? array() ) : array() ) ) );
		}

		return array_values( array_unique( array_map( 'strval', $sides ) ) );
	}

	/**
	 * An active base product the creator may start designs on (phase 80,
	 * ADR-142: one hidden from the creator is unknown to them).
	 *
	 * @param int     $base_id Base product.
	 * @param Creator $creator The creator starting a design on it.
	 * @throws DesignerException When it is unknown, not active or not open to the creator.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function active_base( int $base_id, Creator $creator ): BaseProduct {
		$base = $this->bases->find( $base_id );

		if ( null === $base || BaseProduct::ACTIVE !== $base->status || ! $this->bases->open_for( (int) $base->id, $creator->id ) ) {
			self::refuse( DesignerException::BASE_UNKNOWN );
		}

		return $base;
	}

	/**
	 * A profit value in units: a decimal, at least 0.
	 *
	 * @param mixed $value Decimal string or number.
	 * @throws DesignerException When it is invalid.
	 */
	private function profit_units( mixed $value ): int {
		$text = is_int( $value ) ? (string) $value : ( is_string( $value ) ? str_replace( ',', '.', trim( $value ) ) : '' );

		try {
			$units = SalesAmount::parse( $text );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}

		if ( $units < 0 || $units > self::MAX_PROFIT * 10000 ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}

		return $units;
	}

	/**
	 * The sizes of a draft: the chosen ones the base product offers, and on
	 * a phone case always every model (ADR-159).
	 *
	 * @param mixed       $chosen Chosen sizes.
	 * @param BaseProduct $base   Base product.
	 * @return list<string>
	 * @throws DatabaseException When the base product's provider cannot be read.
	 */
	private function sizes_of( mixed $chosen, BaseProduct $base ): array {
		return DesignerVariations::sizes( $chosen, $base, null === $base->id ? null : $this->bases->provider( $base->id ) );
	}


	/**
	 * The colours of a draft: the chosen ones in the creator's order, and on
	 * a phone case always every one (ADR-157).
	 *
	 * @param mixed       $chosen Chosen colour keys.
	 * @param BaseProduct $base   Base product.
	 * @return list<string>
	 * @throws DatabaseException When the base product's provider cannot be read.
	 */
	private function colors_of( mixed $chosen, BaseProduct $base ): array {
		return DesignerVariations::colors( $chosen, $base, null === $base->id ? null : $this->bases->provider( $base->id ) );
	}

	/**
	 * Refuses with a reason.
	 *
	 * @param string $reason DesignerException reason.
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}
}
