<?php
/**
 * What a designer product shows in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Shop;

use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;

defined( 'ABSPATH' ) || exit;

/**
 * The content of an approved design version for WooCommerceDesignerWriter
 * (ADR-080 pkt. 6): title, description, categories, product images (the
 * mockups in the media library), the colours and sizes (one variation each
 * combination) and the customer's price incl. VAT.
 */
final readonly class DesignerContent {

	/**
	 * Constructor.
	 *
	 * @phpstan-param list<int> $category_ids
	 * @phpstan-param list<array{key: string, name: string}> $colors
	 * @phpstan-param list<string> $sizes
	 * @phpstan-param list<int> $images
	 * @phpstan-param array<string, int> $color_images
	 *
	 * @param string                                  $name         Title.
	 * @param string                                  $description  Description (plain text).
	 * @param int[]                                   $category_ids Product categories.
	 * @param array<array{key: string, name: string}> $colors     Colours, in order.
	 * @param string[]                                $sizes        Sizes, in order.
	 * @param int[]                                   $images       Attachments: the first is the product image, the rest the gallery.
	 * @param array<string, int>                      $color_images A variation's image by colour key.
	 * @param int                                     $price_units  Customer's price incl. VAT in units (SalesAmount).
	 * @param int                                     $decimals     Store price decimals.
	 * @param bool                                    $publish      Whether to publish the product (its first approval).
	 * @param array<string, int>                      $size_prices  Customer's price by size; empty with one price for all.
	 * @param array<string, array<string, int>>       $size_images  A variation's image by size and colour key; empty unless sides belong to sizes.
	 * @param array<string, array<string, int>>       $color_prices Customer's price by colour key and size; empty unless colours have designs of their own (ADR-096).
	 * @param int[]|null                              $tag_ids      The base product's product tags (ADR-100); null leaves the tags alone.
	 * @param string                                  $color_label  The first axis's attribute name, e.g. "Orientation" (ADR-115); '' for "Colour".
	 * @param string                                  $default_color The colour key the product shows first (phase 59); '' for none.
	 * @param string                                  $default_size  The size it shows first; '' for none.
	 * @param int|null                                $weight_grams  The base product's shipping weight in grams (phase 71); null leaves the weight alone.
	 * @param array<string, list<string>>|null        $pairs         The sizes the provider makes of each colour key (phase 78); null: every colour in every size.
	 * @param BaseExtra|null                          $extra         The base product's third choice (phase 81, ADR-143); null for none.
	 * @param list<string>|null                       $extras        The values the creator ticked; null for all.
	 * @param array<string, list<string>>             $unmade        By colour key, the price keys (a size, or a size with a value of the third choice) that are no variation (ADR-157).
	 */
	public function __construct(
		public string $name,
		public string $description,
		public array $category_ids,
		public array $colors,
		public array $sizes,
		public array $images,
		public array $color_images,
		public int $price_units,
		public int $decimals,
		public bool $publish,
		public array $size_prices = array(),
		public array $size_images = array(),
		public array $color_prices = array(),
		public ?array $tag_ids = null,
		public string $color_label = '',
		public string $default_color = '',
		public string $default_size = '',
		public ?int $weight_grams = null,
		public ?array $pairs = null,
		public ?BaseExtra $extra = null,
		public ?array $extras = null,
		public array $unmade = array()
	) {
	}
}
