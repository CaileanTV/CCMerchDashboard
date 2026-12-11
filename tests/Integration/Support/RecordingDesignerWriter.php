<?php
/**
 * A designer writer that records instead of writing WooCommerce products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\Support;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerContent;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerProductGuard;
use MerchBoard\Modules\ProductDesigner\Shop\GuardedProduct;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;

/**
 * The integration database has no WooCommerce. The draft is a real
 * `product` post claimed through the real legacy guard (marker and token);
 * the content is recorded, and publishing sets the post's status. set_content() can be made to
 * fail a number of times, to test an interrupted apply.
 */
final class RecordingDesignerWriter extends WooCommerceDesignerWriter {

	/**
	 * Every written content, in order.
	 *
	 * @var list<array{0: int, 1: DesignerContent}>
	 */
	public array $contents = array();

	/**
	 * Written prices: [WooCommerce product, units].
	 *
	 * @var list<array{0: int, 1: int}>
	 */
	public array $prices = array();

	/**
	 * The prices by size of each set_prices().
	 *
	 * @var list<array<string, int>>
	 */
	public array $size_prices = array();

	/**
	 * Prices by colour and size of set_prices() (ADR-096).
	 *
	 * @var list<array<string, array<string, int>>>
	 */
	public array $color_prices = array();

	/**
	 * Published products.
	 *
	 * @var list<int>
	 */
	public array $published = array();

	/**
	 * The images of each set_images() (ADR-096).
	 *
	 * @var list<array{0: int, 1: list<int>}>
	 */
	public array $images = array();

	/**
	 * The colour of each set_default_color() (phase 59).
	 *
	 * @var list<array{0: int, 1: string}>
	 */
	public array $default_colors = array();

	/**
	 * The swaps of each swap_images() (ADR-114).
	 *
	 * @var list<array{0: int, 1: array<int, int>}>
	 */
	public array $swaps = array();

	/**
	 * Product tags written (ADR-100).
	 *
	 * @var list<array{0: int, 1: array<int>}>
	 */
	public array $tags = array();

	/**
	 * Weights by product: [product id, grams or null].
	 *
	 * @var list<array{0: int, 1: int|null}>
	 */
	public array $weights = array();

	/**
	 * Unpublished products.
	 *
	 * @var list<int>
	 */
	public array $unpublished = array();

	/**
	 * Names written: [WooCommerce product, name].
	 *
	 * @var list<array{0: int, 1: string}>
	 */
	public array $names = array();

	/**
	 * Drafts created (not found again).
	 *
	 * @var list<int>
	 */
	public array $created = array();

	/**
	 * Calls of set_content() that fail before one succeeds.
	 *
	 * @var int
	 */
	public int $fail_content = 0;

	/**
	 * Calls of set_content() that write a portion and leave the rest for the
	 * next one (phase 78); below 0, every call does.
	 *
	 * @var int
	 */
	public int $portions = 0;

	/**
	 * The budget of each set_content() (phase 78).
	 *
	 * @var list<int>
	 */
	public array $budgets = array();

	/**
	 * Constructor.
	 *
	 * @param DesignerProductGuard $proof The real guard.
	 * @param ProductPosts         $posts Test posts.
	 */
	public function __construct( private DesignerProductGuard $proof, private ProductPosts $posts ) {
		parent::__construct( $proof );
	}

	/**
	 * The row's product, or a new `product` draft claimed by the guard.
	 *
	 * @param int    $design_product_id Row.
	 * @param string $name              Name.
	 */
	public function create_draft( int $design_product_id, string $name ): GuardedProduct {
		$existing = $this->proof->for_row( $design_product_id );

		if ( null !== $existing ) {
			return $existing;
		}

		$draft = $this->posts->add( $name, 'draft', array() );
		$this->posts->meta( $draft, DesignerProductGuard::PENDING_KEY, $this->proof->token( $design_product_id ) );
		$this->created[] = $draft;

		return $this->proof->claim( $design_product_id, $draft );
	}

	/**
	 * Records the content, or fails while $fail_content is above 0; writes
	 * only a portion while $portions is not 0 and the budget is not unlimited.
	 *
	 * @param GuardedProduct  $product Proof.
	 * @param DesignerContent $content Content.
	 * @param int             $budget  The most variations saved.
	 * @throws DatabaseException While failing.
	 */
	public function set_content( GuardedProduct $product, DesignerContent $content, int $budget = PHP_INT_MAX ): bool {
		if ( $this->fail_content > 0 ) {
			--$this->fail_content;
			throw new DatabaseException( 'Interrupted.' );
		}

		$this->budgets[] = $budget;

		if ( 0 !== $this->portions && PHP_INT_MAX !== $budget ) {
			--$this->portions;

			return false;
		}

		$this->contents[] = array( $product->wc_product_id, $content );

		return true;
	}

	/**
	 * Records a price.
	 *
	 * @param GuardedProduct                    $product     Proof.
	 * @param int                               $price_units Price in units.
	 * @param int                               $decimals    Decimals.
	 * @param array<string, int>                $size_prices Price by size.
	 * @param array<string, array<string, int>> $color_prices Price by colour and size.
	 * @param int                               $budget       Not used: all at once.
	 */
	public function set_prices( GuardedProduct $product, int $price_units, int $decimals, array $size_prices = array(), array $color_prices = array(), int $budget = PHP_INT_MAX ): bool {
		unset( $budget );

		$this->prices[]       = array( $product->wc_product_id, $price_units );
		$this->size_prices[]  = $size_prices;
		$this->color_prices[] = $color_prices;

		return true;
	}

	/**
	 * Records the name.
	 *
	 * @param GuardedProduct $product Proof.
	 * @param string         $name    Name.
	 */
	public function set_name( GuardedProduct $product, string $name ): void {
		$this->names[] = array( $product->wc_product_id, $name );
	}

	/**
	 * Records a new order of the images.
	 *
	 * @phpstan-param list<int> $images
	 *
	 * @param GuardedProduct $product Proof.
	 * @param int[]          $images  Attachments.
	 */
	public function set_images( GuardedProduct $product, array $images ): void {
		$this->images[] = array( $product->wc_product_id, $images );
	}

	/**
	 * Records the colour shown first (phase 59).
	 *
	 * @param GuardedProduct $product    Proof.
	 * @param string         $color_name The colour's name; '' for none.
	 */
	public function set_default_color( GuardedProduct $product, string $color_name ): void {
		$this->default_colors[] = array( $product->wc_product_id, $color_name );
	}

	/**
	 * Records the swapped images.
	 *
	 * @param GuardedProduct  $product Proof.
	 * @param array<int, int> $swap    New attachment by old attachment.
	 */
	public function swap_images( GuardedProduct $product, array $swap ): void {
		$this->swaps[] = array( $product->wc_product_id, $swap );
	}

	/**
	 * Records the weight.
	 *
	 * @param GuardedProduct $product Proof.
	 * @param int|null       $grams   Grams.
	 */
	public function set_weight( GuardedProduct $product, ?int $grams ): bool {
		$this->weights[] = array( $product->wc_product_id, $grams );

		return true;
	}

	/**
	 * Records the product tags.
	 *
	 * @param GuardedProduct $product Proof.
	 * @param int[]          $tags    Product tags.
	 */
	public function set_tags( GuardedProduct $product, array $tags ): bool {
		$this->tags[] = array( $product->wc_product_id, $tags );

		return true;
	}

	/**
	 * Records the product.
	 *
	 * @param GuardedProduct $product Proof.
	 */
	public function publish( GuardedProduct $product ): void {
		$this->published[] = $product->wc_product_id;
		wp_update_post(
			array(
				'ID'          => $product->wc_product_id,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Records the product.
	 *
	 * @param GuardedProduct $product Proof.
	 */
	public function unpublish( GuardedProduct $product ): void {
		$this->unpublished[] = $product->wc_product_id;
		wp_update_post(
			array(
				'ID'          => $product->wc_product_id,
				'post_status' => 'draft',
			)
		);
	}
}
