<?php
/**
 * Puts an approved design version in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use Closure;
use InvalidArgumentException;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerContent;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerDefaults;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerImages;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Shop\GuardedProduct;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Modules\WooCommerce\CreatorCategoryRepository;
use MerchBoard\Modules\WooCommerce\Pricing\DesignerPrice;
use MerchBoard\Modules\WooCommerce\ProductCreatorLinkException;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use OverflowException;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * The apply pipeline (step 30.10, ADR-080 pkt. 6), run by Action Scheduler
 * (`merchboard_designer_apply`, one version) under the named lock of its
 * product, shared with the repricing and the retirement (review 30.15; a
 * busy product queues the version again):
 *
 * 1. `product`: the WooCommerce draft of the designer product, behind the
 *    legacy guard (WooCommerceDesignerWriter::create_draft()).
 * 2. `link`: the product is linked to the creator with the origin
 *    `designer` (before it gets a category, so the category reconciliation
 *    never links it first).
 * 3. `media`: the mockups are copied into the media library (once each).
 * 4. `content`: title, description, category (the creator's first, else the
 *    base product's), images, colour × size variations and the price from
 *    the base price now and the version's profit (step 30.11: the shop
 *    follows a new base price).
 * 5. `live`: the base product and the creator are checked again; the version
 *    becomes the live one (older approved versions are superseded), and the
 *    shop's price and its base price are stored for the settlement.
 * 6. `publish`: a first approval is published only now, so no sale is made
 *    before the price used for the settlement is stored (review 30.15).
 *    Then the version is done and the creator is notified. A base price that
 *    changed meanwhile reprices the product.
 *
 * A version that a newer live version overtook (e.g. a failed one tried
 * again after a later change) is put aside, never applied. A version of a
 * creator who signed up and is not live yet waits (`waiting`) without any
 * step, until going live queues it (ADR-091).
 *
 * Every step can be repeated: an interrupted or failed run continues where
 * it stopped when it runs again ("Try again" under Designs). No transaction
 * around WooCommerce saves (HPOS commits outer transactions). A failure
 * leaves the version `failed` with the step and a reason, and notifies the
 * administrator once per version, step and reason. It never throws.
 */
class DesignerApply {

	public const HOOK = 'merchboard_designer_apply';

	/**
	 * The lock of a designer product, shared with the repricing and the retirement.
	 */
	private const LOCK = 'merchboard_designer_product_';

	/**
	 * The most runs that write a portion of the variations (phase 78): the
	 * portions of DesignerVariations::MAX and two more. Later runs write the
	 * rest at once.
	 */
	public const ROUNDS = 12;

	/**
	 * Constructor.
	 *
	 * @param wpdb                      $wpdb        Database (the named lock).
	 * @param DesignerProductRepository $products    Designer products.
	 * @param BaseProductRepository     $bases       Base products.
	 * @param CreatorRepository         $creators    Creators.
	 * @param CreatorCategoryRepository $categories  Creators' categories.
	 * @param WooCommerceDesignerWriter $writer      The only writer of designer products.
	 * @param DesignerMedia             $media       Mockups in the media library.
	 * @param Closure                   $link        Links the product to its creator (ProductCreatorLink::apply_designer_link()).
	 * @param AuditTrail                $audit       Audit trail.
	 * @param Transaction               $transaction Transaction.
	 * @param Logger                    $logger      Technical log.
	 * @param int                       $decimals    Store price decimals.
	 * @param Closure|null              $reprice     Reprices a product (DesignerRepricing::schedule()).
	 * @param Closure|null              $requeue     Queues a version again a little later (its product was busy).
	 *
	 * @phpstan-param Closure(int, int, array<string, mixed>): mixed $link
	 * @phpstan-param (Closure(int): void)|null $reprice
	 * @phpstan-param (Closure(int): void)|null $requeue
	 */
	public function __construct(
		private wpdb $wpdb,
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private CreatorRepository $creators,
		private CreatorCategoryRepository $categories,
		private WooCommerceDesignerWriter $writer,
		private DesignerMedia $media,
		private Closure $link,
		private AuditTrail $audit,
		private Transaction $transaction,
		private Logger $logger,
		private int $decimals,
		private ?Closure $reprice = null,
		private ?Closure $requeue = null
	) {
	}

	/**
	 * Applies an approved version (the job); never throws.
	 *
	 * @param mixed $version_id Version.
	 */
	public function run( mixed $version_id ): void {
		$id = is_numeric( $version_id ) ? (int) $version_id : 0;

		try {
			$version = $id > 0 ? $this->products->version( $id ) : null;
		} catch ( Throwable $e ) {
			$this->failed( $id, 'start', $e );

			return;
		}

		if ( null === $version ) {
			return;
		}

		$product_id = (int) $version['design_product_id'];

		// One lock per product with the repricing and the retirement (review 30.15); a busy product is tried again.
		if ( ! $this->lock( $product_id ) ) {
			if ( null !== $this->requeue ) {
				( $this->requeue )( $id );
			}

			return;
		}

		$step = 'start';

		try {
			$this->apply( $id, $step );
		} catch ( Throwable $e ) {
			$this->failed( $id, $step, $e );
		} finally {
			$wpdb = $this->wpdb;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
		}
	}

	/**
	 * The steps.
	 *
	 * @param int    $id   Version.
	 * @param string $step The running step (for the failure).
	 * @throws DesignerException When a step is refused.
	 * @throws DatabaseException When a step cannot be stored.
	 * @throws ProductCreatorLinkException When the link is refused.
	 */
	private function apply( int $id, string &$step ): void {
		$version = $this->products->version( $id );

		if ( null === $version || DesignerProductRepository::APPROVED !== $version['status'] || DesignerProductRepository::APPLY_DONE === $version['apply_state'] ) {
			return;
		}

		$product_id = (int) $version['design_product_id'];
		$creator_id = (int) $version['creator_id'];

		// A newer version is live already (e.g. a failed version tried again after a later change): this one is put aside.
		$live = null === $version['live_version_id'] || (int) $version['live_version_id'] === $id ? null : $this->products->version( (int) $version['live_version_id'] );

		if ( null !== $live && (int) $live['number'] > (int) $version['number'] ) {
			$this->products->supersede( $id );

			return;
		}

		// A creator who signed up is not in the shop yet: the version waits until they go live (ADR-091).
		if ( $this->awaiting_live( $creator_id ) ) {
			$this->products->set_apply( $id, DesignerProductRepository::APPLY_WAITING, null, null );

			// Went live meanwhile, after the waiting versions were released: this one goes on now (review 32.7).
			if ( $this->awaiting_live( $creator_id ) ) {
				return;
			}
		}

		$base = $this->current_base( $version );

		$price = $this->price( $version, $base );
		$this->require_creator( $creator_id );

		$title = (string) $version['title'];

		$step    = $this->step( $id, 'product' );
		$product = $this->writer->create_draft( $product_id, $title );

		$step = $this->step( $id, 'link' );
		( $this->link )( $product->wc_product_id, $creator_id, array( 'design_product_id' => $product_id ) );

		$step  = $this->step( $id, 'media' );
		$files = SubmissionFiles::decode( is_string( $version['files'] ) ? $version['files'] : null );

		// Phase 82: hundreds of photos per model are copied in portions, one per run, like the variations.
		$copied = 1 === preg_match( '/^media-(\d+)$/', (string) ( $version['apply_step'] ?? '' ), $match ) ? (int) $match[1] : 0;

		while ( ! $this->media->import_models( $id, $files, $product->wc_product_id, $title, $copied < self::ROUNDS ? DesignerMedia::MODELS_PER_RUN : PHP_INT_MAX ) ) {
			++$copied;
			$step = $this->step( $id, 'media-' . $copied );

			if ( null !== $this->requeue ) {
				( $this->requeue )( $id );

				return;
			}
		}

		$media = $this->media->import( $id, $files, $product->wc_product_id, $title );

		$step    = $this->step( $id, 'content' );
		$content = $this->content( $version, $base, $files, $media, $creator_id, $price->price_units() );

		// Phase 78: thousands of variations are written in portions, one per run; the next run goes on (every step before repeats harmlessly).
		// The round is kept in the step; after ROUNDS the rest is written at once, so a version can never be queued again for ever.
		$round = self::round( $version );

		while ( ! $this->writer->set_content( $product, $content, $round < self::ROUNDS ? WooCommerceDesignerWriter::BATCH : PHP_INT_MAX ) ) {
			++$round;
			$step = $this->step( $id, 'content-' . $round );

			if ( null !== $this->requeue ) {
				( $this->requeue )( $id );

				return;
			}
		}

		// Checked again under the lock: retired or deactivated meanwhile, the product is not put in the shop.
		$step = $this->step( $id, 'live' );
		$this->current_base( $version );
		$this->require_creator( $creator_id );
		$colored = $this->color_prices( $version, $base );
		$this->go_live( $version, $product, $price, array() === $colored ? DesignerPrices::size_bases( $this->size_prices( $version, $base ) ) : DesignerPrices::color_bases( $colored ) );

		// A first approval is published only now, with the price used for the settlement stored (review 30.15).
		if ( null === $version['live_version_id'] ) {
			$step = $this->step( $id, 'publish' );
			$this->writer->publish( $product );
		}

		$this->products->set_apply( $id, DesignerProductRepository::APPLY_DONE, null, null );
		$this->notify_live( $version, $price );

		$now = $this->bases->find( $base->id ?? 0 );

		// A price changed while the version was applied (also a size's own price or a side's area, 30.15): the shop gets it now.
		if ( null !== $now && $now->price_terms() !== $base->price_terms() && null !== $this->reprice ) {
			( $this->reprice )( $product_id );
		}

		// Product tags changed while it was applied (review 37.11): the products in the shop, now also this one, get them.
		if ( null !== $now && $now->tag_ids !== $base->tag_ids ) {
			do_action( 'merchboard_designer_base_tags_changed', $now->id );
		}
	}

	/**
	 * Writes a live version's content again (step 79.3): the variations its
	 * base product allows now are shown, the others hidden (never deleted).
	 * Unchanged values are not saved again. The caller holds the product's
	 * lock (DesignerVariantSync).
	 *
	 * @param array<string, mixed> $live     The live version (DesignerProductRepository::live()).
	 * @param GuardedProduct       $product  The guard's proof.
	 * @param bool                 $portions Whether to save at most a portion (WooCommerceDesignerWriter::BATCH).
	 * @return bool Whether all are written; false: call again.
	 * @throws DesignerException When the base product is retired or gone, or it cannot be priced or written.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function write_variations( array $live, GuardedProduct $product, bool $portions ): bool {
		$base    = $this->current_base( $live );
		$price   = $this->price( $live, $base );
		$files   = SubmissionFiles::decode( is_string( $live['files'] ) ? $live['files'] : null );
		$media   = $this->media->import( (int) $live['id'], $files, $product->wc_product_id, (string) $live['title'] );
		$content = $this->content( $live, $base, $files, $media, (int) $live['creator_id'], $price->price_units() );

		return $this->writer->set_content( $product, $content, $portions ? WooCommerceDesignerWriter::BATCH : PHP_INT_MAX );
	}

	/**
	 * What the shop shows of a version.
	 *
	 * @param array<string, mixed>                                                                                                                          $version Version.
	 * @param BaseProduct                                                                                                                                   $base    Base product.
	 * @param array{stamp: string, print: array<string, mixed>, mockups: array<string, array<string, mixed>>, models?: array<string, array<string, mixed>>} $files Files.
	 * @param array<string, int>                                                                                                                            $media   Attachment by slot.
	 * @param int                                                                                                                                           $creator_id Creator.
	 * @param int                                                                                                                                           $price      Customer's price in units.
	 * @throws DatabaseException When the creator's categories cannot be read.
	 */
	private function content( array $version, BaseProduct $base, array $files, array $media, int $creator_id, int $price ): DesignerContent {
		$chosen = json_decode( (string) $version['colors'], true );
		$sizes  = json_decode( (string) $version['sizes'], true );
		$chosen = is_array( $chosen ) ? array_values( array_filter( $chosen, 'is_string' ) ) : array();
		// In the creator's order: the first colour is the product's first image.
		$colors = array_values( array_intersect_key( array_column( $base->colors, null, 'key' ), array_flip( $chosen ) ) );

		usort( $colors, static fn( array $a, array $b ): int => array_search( $a['key'], $chosen, true ) <=> array_search( $b['key'], $chosen, true ) );

		// The first colour's sides first, then the other colours; the image the creator chose comes first (ADR-096).
		$ordered = DesignerImages::order( $base, $chosen, array_keys( $files['mockups'] ), $media, is_string( $version['primary_image'] ?? null ) ? $version['primary_image'] : null );
		$images  = $ordered['images'];
		$first   = $ordered['first'];

		// With sides per size, a variation shows the image of its own size.
		$size_images = array();

		foreach ( $base->sized() && is_array( $sizes ) ? array_filter( $sizes, 'is_string' ) : array() as $size ) {
			foreach ( $colors as $color ) {
				foreach ( $base->sides_of( $size, (string) $color['key'] ) as $side ) {
					$attachment = $media[ SubmissionFiles::MOCKUP . ':' . $side . ':' . $color['key'] ] ?? null;

					if ( null !== $attachment ) {
						$size_images[ $size ][ $color['key'] ] ??= $attachment;
					}
				}
			}
		}

		// Phase 82 (ADR-144): each model's own photo (Printify) is its variations' image; a value of the third choice without one shows the standard's.
		foreach ( $files['models'] ?? array() as $color => $models ) {
			foreach ( array_keys( $models ) as $key ) {
				$attachment = $media[ PrintifyModels::slot( (string) $color, (string) $key ) ] ?? null;

				if ( null !== $attachment ) {
					$size_images[ (string) $key ][ (string) $color ] = $attachment;
				}
			}
		}

		$category = array_map( static fn( $category ): int => $category->term_id, $this->categories->for_creator( $creator_id ) );
		$category = array() !== $category ? array( min( $category ) ) : ( null === $base->category_id ? array() : array( $base->category_id ) );
		$in_order = self::in_base_order( is_array( $sizes ) ? array_values( array_filter( $sizes, 'is_string' ) ) : array(), $base );
		$provider = null === $base->id ? null : $this->bases->provider( $base->id );
		// Phase 59: what the shop shows first.
		$defaults = DesignerDefaults::of( $base, $chosen, $in_order, is_string( $version['primary_image'] ?? null ) ? $version['primary_image'] : null );

		// ADR-160: a phone case that opens on a model opens on the one of its main image.
		if ( '' !== $defaults['size'] && DesignerVariations::every_size( $base, $provider ) && in_array( $sizes[0] ?? null, $in_order, true ) ) {
			$defaults['size'] = (string) $sizes[0];
		}

		return new DesignerContent(
			(string) $version['title'],
			(string) $version['description'],
			$category,
			array_map(
				static fn( array $color ): array => array(
					'key'  => $color['key'],
					'name' => $color['name'],
				),
				$colors
			),
			$in_order,
			$images,
			$first,
			$price,
			$this->decimals,
			// Published separately after `live` (review 30.15).
			false,
			array_map( static fn( DesignerPrice $size ): int => $size->price_units(), $this->size_prices( $version, $base ) ),
			$size_images,
			// A colour's price is the one of its own design (ADR-096).
			array_map( static fn( array $sizes ): array => array_map( static fn( DesignerPrice $size ): int => $size->price_units(), $sizes ), $this->color_prices( $version, $base ) ),
			// The base product's product tags; tags set by hand stay (ADR-100).
			$base->tag_ids,
			// A Gelato template's first axis, e.g. "Orientation" (ADR-115).
			$provider['axes']['color'] ?? '',
			$defaults['color'],
			$defaults['size'],
			// Phase 71: the shipping weight on the product and every variation.
			$base->weight_grams,
			// Phase 78: only the colour × size pairs Prodigi makes.
			DesignerVariations::pairs( $base, $provider ),
			// Phase 81 (ADR-143): the third choice and the values the creator ticked.
			$base->extra,
			DesignerPrices::extras( is_string( $version['extras'] ?? null ) ? $version['extras'] : null ),
			// ADR-157: a phone model's values of the third choice not imported in a finish.
			DesignerVariations::unmade( $base, $provider )
		);
	}

	/**
	 * The sizes in the base product's order, which can change after a design
	 * was saved. A size it no longer has comes last.
	 *
	 * @phpstan-param list<string> $sizes
	 *
	 * @param string[]    $sizes The version's sizes.
	 * @param BaseProduct $base  The base product.
	 * @return list<string>
	 */
	private static function in_base_order( array $sizes, BaseProduct $base ): array {
		return array_values( array_unique( array_merge( array_intersect( $base->sizes, $sizes ), $sizes ) ) );
	}

	/**
	 * The prices per size of a version; empty with one price for all.
	 *
	 * @param array<string, mixed> $version Version.
	 * @param BaseProduct          $base    Base product.
	 * @return array<string, DesignerPrice>
	 * @throws DesignerException When it cannot be priced.
	 */
	private function size_prices( array $version, BaseProduct $base ): array {
		try {
			return DesignerPrices::size_prices( $base, (int) $version['creator_id'], (string) $version['design'], (string) $version['sizes'], (string) $version['profit_kind'], (string) $version['profit_value'], $this->decimals, is_string( $version['extras'] ?? null ) ? $version['extras'] : null );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}
	}

	/**
	 * The prices per colour and size of a version whose colours have designs
	 * of their own (ADR-096); empty otherwise.
	 *
	 * @param array<string, mixed> $version Version.
	 * @param BaseProduct          $base    Base product.
	 * @return array<string, array<string, DesignerPrice>>
	 * @throws DesignerException When it cannot be priced.
	 */
	private function color_prices( array $version, BaseProduct $base ): array {
		try {
			return DesignerPrices::color_prices( $base, (int) $version['creator_id'], (string) $version['design'], (string) $version['sizes'], (string) $version['colors'], (string) $version['profit_kind'], (string) $version['profit_value'], $this->decimals, is_string( $version['extras'] ?? null ) ? $version['extras'] : null );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}
	}

	/**
	 * Makes the version live and stores the shop's price for the settlement.
	 *
	 * @param array<string, mixed> $version Version.
	 * @param GuardedProduct       $product The product in the shop.
	 * @param DesignerPrice        $price   The price written to the shop.
	 * @param string|null          $bases   The base price by size, or null.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function go_live( array $version, GuardedProduct $product, DesignerPrice $price, ?string $bases ): void {
		$id = (int) $version['id'];

		$this->transaction->run(
			function () use ( $version, $id, $product, $price, $bases ): void {
				$this->products->go_live( (int) $version['design_product_id'], $id, (int) $version['number'] );
				$this->products->set_shop_price( (int) $version['design_product_id'], SalesAmount::format( $price->price_units() ), SalesAmount::format( $price->base_units ), $bases );
				$this->audit->record_system(
					AuditAction::DesignerVersionApplied,
					(int) $version['creator_id'],
					array(
						'design_product_id' => (int) $version['design_product_id'],
						'version_id'        => $id,
						'number'            => (int) $version['number'],
						'product_id'        => $product->wc_product_id,
					)
				);
			}
		);
	}

	/**
	 * Tells the creator the version is in the shop (once per version).
	 *
	 * @param array<string, mixed> $version Version.
	 * @param DesignerPrice        $price   The price written to the shop.
	 */
	private function notify_live( array $version, DesignerPrice $price ): void {
		$id = (int) $version['id'];

		do_action(
			'merchboard_notify',
			null !== $version['live_version_id'] ? DesignerNotifications::CHANGE_APPROVED : DesignerNotifications::APPROVED,
			(int) $version['creator_id'],
			array(
				'title'    => (string) $version['title'],
				'price'    => SalesAmount::format( $price->price_units() ),
				'currency' => $this->currency( (int) $version['base_id'] ),
			),
			'designer_version:' . $id
		);
	}

	/**
	 * The version's base product, refused when it is gone or retired.
	 *
	 * @param array<string, mixed> $version Version.
	 * @throws DesignerException When it is gone or retired.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function current_base( array $version ): BaseProduct {
		$base = $this->bases->find( (int) $version['base_id'] ) ?? self::refuse( DesignerException::BASE_UNKNOWN );

		if ( BaseProduct::RETIRED === $base->status ) {
			self::refuse( DesignerException::BASE_RETIRED );
		}

		return $base;
	}

	/**
	 * Whether the creator signed up and has not gone live yet (ADR-091).
	 *
	 * @param int $creator_id Creator.
	 * @throws DatabaseException When the creator cannot be read.
	 * @phpstan-impure
	 */
	private function awaiting_live( int $creator_id ): bool {
		$creator = $this->creators->find( $creator_id );

		return null !== $creator && ! $creator->is_live();
	}

	/**
	 * Refuses a creator who is gone or not active.
	 *
	 * @param int $creator_id Creator.
	 * @throws DesignerException When the creator is not active.
	 * @throws DatabaseException When the creator cannot be read.
	 */
	private function require_creator( int $creator_id ): void {
		$creator = $this->creators->find( $creator_id );

		if ( null === $creator || $creator->is_deleted() || CreatorStatus::Active !== $creator->status ) {
			self::refuse( 'creator' );
		}
	}

	/**
	 * The customer's price from the base price now and the version's profit.
	 *
	 * @param array<string, mixed> $version Version.
	 * @param BaseProduct          $base    Base product.
	 * @throws DesignerException When it cannot be priced.
	 */
	private function price( array $version, BaseProduct $base ): DesignerPrice {
		try {
			return DesignerPrices::compute( (int) $version['creator_id'], SalesAmount::format( DesignerPrices::secured_base( $base, (string) $version['design'], (string) $version['sizes'], null, (string) $version['colors'] ) ), (string) $version['profit_kind'], SalesAmount::format( SalesAmount::parse( (string) $version['profit_value'] ) ), $base->currency, $this->decimals );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}
	}

	/**
	 * How many portions of variations earlier runs wrote (phase 78): the
	 * round kept in the step, "content-3".
	 *
	 * @param array<string, mixed> $version The version as the run found it.
	 */
	private static function round( array $version ): int {
		return 1 === preg_match( '/^content-(\d+)$/', (string) ( $version['apply_step'] ?? '' ), $match ) ? (int) $match[1] : 0;
	}

	/**
	 * Records the step that runs now.
	 *
	 * @param int    $id   Version.
	 * @param string $step Step.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function step( int $id, string $step ): string {
		$this->products->set_apply( $id, DesignerProductRepository::APPLY_RUNNING, $step, null );

		return $step;
	}

	/**
	 * Records a failure, logs it and notifies the administrator.
	 *
	 * @param int       $id   Version.
	 * @param string    $step Step.
	 * @param Throwable $e    Cause.
	 */
	private function failed( int $id, string $step, Throwable $e ): void {
		$reason = $e instanceof DesignerException ? $e->reason() : ( $e instanceof ProductCreatorLinkException ? 'link' : 'error' );

		$this->logger->error(
			'A designer product could not be put in the shop.',
			array_merge(
				$e instanceof DatabaseException ? $e->context() : array(),
				array(
					'version_id' => $id,
					'step'       => $step,
					'reason'     => $reason,
					'exception'  => $e::class,
				)
			)
		);

		try {
			$this->products->set_apply( $id, DesignerProductRepository::APPLY_FAILED, $step, $reason );
			$version = $this->products->version( $id );
		} catch ( Throwable ) {
			return;
		}

		if ( null !== $version ) {
			do_action(
				'merchboard_notify',
				DesignerNotifications::APPLY_FAILED,
				(int) $version['creator_id'],
				array(
					'title'  => (string) $version['title'],
					'reason' => $reason,
				),
				'designer_apply:' . $id . ':' . $step . ':' . $reason
			);
		}
	}

	/**
	 * Takes the product's lock (one job per product at a time).
	 *
	 * @param int $id Designer product.
	 */
	private function lock( int $id ): bool {
		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		return is_numeric( $acquired ) && 1 === (int) $acquired;
	}

	/**
	 * The currency of a base product ('' when it is gone).
	 *
	 * @param int $base_id Base product.
	 */
	private function currency( int $base_id ): string {
		try {
			return $this->bases->find( $base_id )->currency ?? '';
		} catch ( DatabaseException ) {
			return '';
		}
	}

	/**
	 * Refuses with a reason.
	 *
	 * @param string $reason DesignerException reason (or "creator").
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}
}
