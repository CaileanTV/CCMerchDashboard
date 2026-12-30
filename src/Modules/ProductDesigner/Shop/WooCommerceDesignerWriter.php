<?php
/**
 * The only writer of designer products' WooCommerce data and prices.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Shop;

use InvalidArgumentException;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\WooCommerce\GoLive\CreatorShopVisibility;
use MerchBoard\Modules\WooCommerce\Pricing\PricingMath;
use MerchBoard\Modules\WooCommerce\ProductSkus;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-080 pkt. 6–7, the exception to ADR-049 pkt. 1: Merch Dashboard writes
 * WooCommerce products and prices, but only here and only for designer
 * products. An architecture test fails when a price is written anywhere
 * else.
 *
 * - create_draft() creates the hidden draft of a new designer product with
 *   the row's token as pending meta, then DesignerProductGuard claims and
 *   marks it. Repeated after an interruption it finds the same draft, so no
 *   second product is created.
 * - Every write to an existing product takes a GuardedProduct, the guard's
 *   proof; a legacy product can never be passed.
 * - Prices are written only when the store enters prices including VAT
 *   (base price and profit are incl. VAT), as the regular price of every
 *   variation; a sale price, which only the company sets, is left alone.
 * - set_content() (step 30.10) writes an approved version: title,
 *   description, categories, images, the local attributes colour and size,
 *   a published variation per combination with its colour's image and the
 *   price, and makes variations that are no longer offered private (never
 *   deleted: orders keep pointing at them). The attribute names are chosen
 *   once per product and kept, so a variation keeps its attributes.
 * - publish() puts a designer product in the shop; the apply pipeline calls
 *   it at a first approval only after the price used for the settlement is
 *   stored (review 30.15), so no sale is made before it.
 * - unpublish() takes a designer product out of the shop (draft).
 * - set_tags() gives a product in the shop its base product's product tags
 *   (ADR-100); set_content() does the same with an approved version. Tags
 *   set by hand stay: only the tags the plugin set itself are removed.
 *
 * WooCommerce CRUD only, no direct SQL; no transaction around WooCommerce
 * saves (HPOS commits outer transactions); every step can be repeated.
 */
class WooCommerceDesignerWriter {

	/**
	 * Product meta: the names of the colour and size attributes (JSON list).
	 */
	public const ATTRIBUTES_META = '_merchboard_designer_attributes';

	/**
	 * Product meta: the product tags the plugin set from the base product
	 * (JSON list, ADR-100), so only those are removed again.
	 */
	public const TAGS_META = '_merchboard_designer_tags';

	/**
	 * The most variations one call of set_content() or set_prices() saves
	 * (phase 78): a product with thousands of variations is written over
	 * several runs of its job. Unchanged variations are not saved and do not count.
	 */
	public const BATCH = 200;

	/**
	 * Constructor.
	 *
	 * @param DesignerProductGuard $guard The legacy guard.
	 */
	public function __construct( private DesignerProductGuard $guard ) {
	}

	/**
	 * The designer product's WooCommerce draft: the one created earlier for
	 * the row, or a new hidden draft of a variable product.
	 *
	 * @param int    $design_product_id Row in `merchboard_designer_products`.
	 * @param string $name              Product name.
	 * @throws DesignerException When the row cannot get a product (unknown, or it names a product that is not its own).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function create_draft( int $design_product_id, string $name ): GuardedProduct {
		$existing = $this->guard->for_row( $design_product_id );

		if ( null !== $existing ) {
			return $existing;
		}

		$token = $this->guard->token( $design_product_id );

		return $this->guard->claim( $design_product_id, $this->pending( $token ) ?? self::new_draft( $token, $name ) );
	}

	/**
	 * Sets the price of a designer product: on the product when it is simple,
	 * otherwise on every variation.
	 *
	 * @param GuardedProduct                    $product     The guard's proof.
	 * @param int                               $price_units Price per unit incl. VAT in 1/10 000 units (base + profit).
	 * @param int                               $decimals    Store price decimals.
	 * @param array<string, int>                $size_prices Price by size; empty with one price for all.
	 * @param array<string, array<string, int>> $color_prices Price by colour key and size; empty unless colours have designs of their own (ADR-096).
	 * @param int                               $budget       The most variations to save (BATCH in a job).
	 * @return bool Whether every variation has its price; false: call again.
	 * @throws DesignerException When the store enters prices excluding VAT, or the product is neither simple nor variable.
	 * @throws DatabaseException When it cannot be saved.
	 * @throws InvalidArgumentException When the price cannot be written with the store precision.
	 */
	public function set_prices( GuardedProduct $product, int $price_units, int $decimals, array $size_prices = array(), array $color_prices = array(), int $budget = PHP_INT_MAX ): bool {
		if ( wc_tax_enabled() && ! wc_prices_include_tax() ) {
			self::refuse( DesignerException::PRICES_EXCL_TAX );
		}

		$price  = PricingMath::price_string( $price_units, $decimals );
		$parent = wc_get_product( $product->wc_product_id );

		if ( $parent instanceof WC_Product_Simple ) {
			if ( $parent->get_regular_price( 'edit' ) !== $price ) {
				$parent->set_regular_price( $price );
				self::save( $parent );
			}

			return true;
		}

		if ( ! $parent instanceof WC_Product_Variable ) {
			self::refuse( DesignerException::NOT_DESIGNER_PRODUCT );
		}

		if ( array() !== $color_prices ) {
			return $this->set_color_prices( $parent, $color_prices, $decimals, $budget );
		}

		if ( array() !== $size_prices ) {
			return $this->set_size_prices( $parent, $size_prices, $decimals, $budget );
		}

		$saved = 0;

		foreach ( $parent->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( $variation instanceof WC_Product_Variation && $variation->get_parent_id( 'edit' ) === $product->wc_product_id && $variation->get_regular_price( 'edit' ) !== $price ) {
				if ( $saved >= $budget ) {
					WC_Product_Variable::sync( $product->wc_product_id );

					return false;
				}

				$variation->set_regular_price( $price );
				$variation->save();
				++$saved;
			}
		}

		WC_Product_Variable::sync( $product->wc_product_id );

		return true;
	}

	/**
	 * Writes an approved version to the designer product. One colour and one
	 * size make a simple product. Otherwise it is variable, and a choice with
	 * one value is shown on the product but is no variation (the owner's
	 * choice, 2026-10-31). A simple product that gets more values becomes
	 * variable. A variable product stays so: orders point at its variations.
	 *
	 * Phase 78: only the colour × size pairs the provider makes become
	 * variations (DesignerContent::$pairs), and at most `$budget` variations
	 * are saved per call; unchanged ones are not saved. Variations no longer
	 * offered are hidden only when all the others are written.
	 *
	 * @param GuardedProduct  $product The guard's proof.
	 * @param DesignerContent $content The version's content.
	 * @param int             $budget  The most variations to save (BATCH in a job).
	 * @return bool Whether the whole content is written; false: call again.
	 * @throws DesignerException When the store enters prices excluding VAT or the product is neither simple nor variable.
	 * @throws DatabaseException When a product cannot be saved.
	 */
	public function set_content( GuardedProduct $product, DesignerContent $content, int $budget = PHP_INT_MAX ): bool {
		if ( wc_tax_enabled() && ! wc_prices_include_tax() ) {
			self::refuse( DesignerException::PRICES_EXCL_TAX );
		}

		$color_names = array_column( $content->colors, 'name', 'key' );
		// Phase 81 (ADR-143): the third choice's offered values, by key.
		$extra_names = null === $content->extra ? array() : array_intersect_key( array_column( $content->extra->values, 'name', 'key' ), array_flip( $content->extra->offered( $content->extras ) ) );
		$single      = 1 === count( $color_names ) && 1 === count( $content->sizes ) && count( $extra_names ) < 2;
		$parent      = self::of_type( wc_get_product( $product->wc_product_id ), $single );

		[ $color_name, $size_name ] = self::attribute_names( $parent, $content->color_label );

		$parent->set_name( $content->name );
		$parent->set_description( $content->description );
		$parent->set_category_ids( $content->category_ids );

		if ( null !== $content->tag_ids ) {
			self::apply_tags( $parent, $content->tag_ids );
		}

		$weight = null === $content->weight_grams ? null : self::weight( $content->weight_grams );

		if ( null !== $weight ) {
			$parent->set_weight( $weight );
		}

		$parent->set_image_id( $content->images[0] ?? 0 );
		$parent->set_gallery_image_ids( array_slice( $content->images, 1 ) );

		if ( $content->publish ) {
			$parent->set_status( 'publish' );
		}

		$price = PricingMath::price_string( $content->price_units, $content->decimals );

		if ( $parent instanceof WC_Product_Simple ) {
			$parent->set_attributes(
				array_merge(
					array(
						self::attribute( $color_name, array_values( $color_names ), 0, false ),
						self::attribute( $size_name, $content->sizes, 1, false ),
					),
					null === $content->extra ? array() : array( self::attribute( $content->extra->name, array_values( $extra_names ), 2, false ) )
				)
			);

			if ( $parent->get_regular_price( 'edit' ) !== $price ) {
				$parent->set_regular_price( $price );
			}

			ProductSkus::fill( $parent );
			self::save( $parent );

			return true;
		}

		// A variable product that has come down to one of each keeps its variation.
		$vary_color = $single || count( $color_names ) > 1;
		$vary_size  = $single || count( $content->sizes ) > 1;
		$vary_extra = count( $extra_names ) > 1;
		$color_slug = sanitize_title( $color_name );
		$size_slug  = sanitize_title( $size_name );
		$extra_slug = null === $content->extra ? '' : sanitize_title( $content->extra->name );

		$parent->set_attributes(
			array_merge(
				array(
					self::attribute( $color_name, array_values( $color_names ), 0, $vary_color ),
					self::attribute( $size_name, $content->sizes, 1, $vary_size ),
				),
				array() === $extra_names ? array() : array( self::attribute( $content->extra->name, array_values( $extra_names ), 2, $vary_extra ) )
			)
		);
		// Phase 59: the variant shown first, only of an attribute that varies; none clears it.
		$parent->set_default_attributes(
			array_merge(
				$vary_color && isset( $color_names[ $content->default_color ] ) ? array( $color_slug => $color_names[ $content->default_color ] ) : array(),
				$vary_size && in_array( $content->default_size, $content->sizes, true ) ? array( $size_slug => $content->default_size ) : array()
			)
		);
		ProductSkus::fill( $parent );
		self::save( $parent );

		$skus     = array();
		$key      = static fn( string $color, string $size, string $extra = '' ): string => ( $vary_color ? $color : '' ) . "\0" . ( $vary_size ? $size : '' ) . "\0" . ( $vary_extra ? $extra : '' );
		$existing = array();
		$retired  = array();

		foreach ( $parent->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( $variation instanceof WC_Product_Variation && $variation->get_parent_id( 'edit' ) === $product->wc_product_id ) {
				$skus[]     = $variation->get_sku( 'edit' );
				$attributes = $variation->get_attributes( 'edit' );
				$size       = (string) ( $attributes[ $size_slug ] ?? '' );
				// Phase 81 review: matched by the value's key, which survives a renamed value. A variation from before the choice is the
				// standard; one of a value no longer offered (or of a removed choice) matches nothing and is hidden below.
				$value = (string) $variation->get_meta( DesignerPrices::EXTRA_META, true );
				$found = $key( (string) ( $attributes[ $color_slug ] ?? '' ), $size, '' === $value && null !== $content->extra ? $content->extra->first() : $value );

				if ( '' !== $value && ! in_array( $value, null === $content->extra ? array() : $content->extra->offered( $content->extras ), true ) ) {
					$found .= "\0gone\0" . $value;
				}
				// Down to one size, the variation that already has it is kept, so its open orders keep their size (30.15 review).
				$keeps = ! $vary_size && 1 === count( $content->sizes ) && $size === $content->sizes[0];

				if ( isset( $existing[ $found ] ) && ! $keeps ) {
					$retired[] = $variation;
				} else {
					if ( isset( $existing[ $found ] ) ) {
						$retired[] = $existing[ $found ];
					}

					$existing[ $found ] = $variation;
				}
			}
		}

		$saved = 0;
		// ADR-162: each variation the product's SKU with a number.
		$numbers = new ProductSkus( $parent->get_sku( 'edit' ), $skus, max( count( $skus ), count( $color_names ) * count( $content->sizes ) * max( 1, count( $extra_names ) ) ) );

		foreach ( $color_names as $color_key => $name ) {
			foreach ( $content->sizes as $size ) {
				// Phase 78: a pair the provider does not make is no variation (an existing one is hidden below).
				if ( null !== $content->pairs && ! in_array( $size, $content->pairs[ (string) $color_key ] ?? array(), true ) ) {
					continue;
				}

				// Phase 81: one variation per value of the third choice the size has; none without a choice.
				foreach ( null === $content->extra ? array( '' ) : $content->extra->in_size( $size, $content->extras ) as $extra_key ) {
					// ADR-157: a screen protector not made for this model in this finish.
					if ( null !== $content->extra && in_array( $content->extra->price_key( $size, $extra_key ), $content->unmade[ (string) $color_key ] ?? array(), true ) ) {
						continue;
					}

					$extra_name = (string) ( $extra_names[ $extra_key ] ?? '' );
					$found      = $key( $name, $size, $extra_key );
					$variation  = $existing[ $found ] ?? new WC_Product_Variation();
					unset( $existing[ $found ] );

					// Phase 78: each value is compared with the stored one, so an unchanged variation is not saved again.
					$changed    = 0 === $variation->get_id();
					$attributes = array_merge( $vary_color ? array( $color_slug => $name ) : array(), $vary_size ? array( $size_slug => $size ) : array(), $vary_extra ? array( $extra_slug => $extra_name ) : array() );
					// Phase 82: a model's own photo by its size and value; else the size's, else the colour's.
					$model_key = null === $content->extra || '' === $extra_key ? $size : $content->extra->price_key( $size, $extra_key );
					$image     = (int) ( $content->size_images[ $model_key ][ $color_key ] ?? $content->size_images[ $size ][ $color_key ] ?? $content->color_images[ $color_key ] ?? 0 );

					if ( $changed ) {
						$variation->set_parent_id( $product->wc_product_id );
					}

					if ( $changed || ! self::same_attributes( $variation->get_attributes( 'edit' ), $attributes ) ) {
						$variation->set_attributes( $attributes );
						$changed = true;
					}

					if ( $changed || 'publish' !== $variation->get_status( 'edit' ) ) {
						$variation->set_status( 'publish' );
						$changed = true;
					}

					if ( $changed || (int) $variation->get_image_id( 'edit' ) !== $image ) {
						$variation->set_image_id( $image );
						$changed = true;
					}

					// Phase 81: a value's price is kept under its own key beside the size's.
					$priced = null === $content->extra ? $size : $content->extra->price_key( $size, $extra_key );
					$units  = $content->color_prices[ $color_key ][ $priced ] ?? $content->size_prices[ $priced ] ?? $content->color_prices[ $color_key ][ $size ] ?? $content->size_prices[ $size ] ?? null;
					$own    = null === $units ? $price : PricingMath::price_string( $units, $content->decimals );

					if ( $variation->get_regular_price( 'edit' ) !== $own ) {
						$variation->set_regular_price( $own );
						$changed = true;
					}

					$meta = array( DesignerPrices::COLOR_META => (string) $color_key );

					// An order line finds its price and its print file by this size and colour (ADR-096), and by the value of the third choice (phase 81).
					if ( array() !== $content->size_prices || array() !== $content->size_images || array() !== $content->color_prices || null !== $content->extra ) {
						$meta = array( DesignerPrices::SIZE_META => $size ) + $meta;
					}

					if ( null !== $content->extra ) {
						$meta[ DesignerPrices::EXTRA_META ] = $extra_key;
					} elseif ( '' !== (string) $variation->get_meta( DesignerPrices::EXTRA_META, true ) ) {
						// The choice was removed: the variation kept is the plain one.
						$variation->delete_meta_data( DesignerPrices::EXTRA_META );
						$changed = true;
					}

					foreach ( $meta as $meta_key => $value ) {
						if ( (string) $variation->get_meta( $meta_key, true ) !== $value ) {
							$variation->update_meta_data( $meta_key, $value );
							$changed = true;
						}
					}

					if ( null !== $weight && $variation->get_weight( 'edit' ) !== $weight ) {
						$variation->set_weight( $weight );
						$changed = true;
					}

					$lacks = $numbers->lacks( $variation );

					// Phase 78: an unchanged variation is not saved again, and a call saves at most $budget.
					if ( ! $changed && ! $lacks ) {
						continue;
					}

					if ( $saved >= $budget ) {
						WC_Product_Variable::sync( $product->wc_product_id );

						return false;
					}

					if ( $lacks ) {
						$numbers->give( $variation );
					}

					self::save( $variation );
					++$saved;
				}
			}
		}

		// No longer offered: hidden, never deleted (orders point at them).
		foreach ( array_merge( array_values( $existing ), $retired ) as $variation ) {
			if ( 'private' !== $variation->get_status( 'edit' ) ) {
				$variation->set_status( 'private' );
				self::save( $variation );
			}
		}

		WC_Product_Variable::sync( $product->wc_product_id );

		return true;
	}

	/**
	 * Sets each variation's price from its colour and size (ADR-096), both
	 * read from the meta the variation was written with. A variation whose
	 * colour or size is not priced keeps its price.
	 *
	 * @param WC_Product_Variable               $product      The product.
	 * @param array<string, array<string, int>> $color_prices Price by colour key and size.
	 * @param int                               $decimals     Store price decimals.
	 * @param int                               $budget       The most variations to save.
	 * @return bool Whether every variation has its price.
	 * @throws DatabaseException When a variation cannot be saved.
	 * @throws InvalidArgumentException When a price cannot be written with the store precision.
	 */
	private function set_color_prices( WC_Product_Variable $product, array $color_prices, int $decimals, int $budget ): bool {
		$saved = 0;

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( ! $variation instanceof WC_Product_Variation ) {
				continue;
			}

			$color = (string) $variation->get_meta( DesignerPrices::COLOR_META, true );
			$size  = (string) $variation->get_meta( DesignerPrices::SIZE_META, true );
			$units = $color_prices[ $color ][ DesignerPrices::price_key( $size, (string) $variation->get_meta( DesignerPrices::EXTRA_META, true ) ) ] ?? $color_prices[ $color ][ $size ] ?? null;
			$price = null === $units ? null : PricingMath::price_string( $units, $decimals );

			// Phase 78: an unchanged price is not saved again.
			if ( null !== $price && $variation->get_regular_price( 'edit' ) !== $price ) {
				if ( $saved >= $budget ) {
					WC_Product_Variable::sync( $product->get_id() );

					return false;
				}

				$variation->set_regular_price( $price );
				self::save( $variation );
				++$saved;
			}
		}

		WC_Product_Variable::sync( $product->get_id() );

		return true;
	}

	/**
	 * Sets each variation's price from its size.
	 *
	 * @param WC_Product_Variable $product     The product.
	 * @param array<string, int>  $size_prices Price by size.
	 * @param int                 $decimals    Store price decimals.
	 * @param int                 $budget      The most variations to save.
	 * @return bool Whether every variation has its price.
	 * @throws DatabaseException When a variation cannot be saved.
	 * @throws InvalidArgumentException When a price cannot be written with the store precision.
	 */
	private function set_size_prices( WC_Product_Variable $product, array $size_prices, int $decimals, int $budget ): bool {
		$size_slug = sanitize_title( self::attribute_names( $product )[1] );
		$saved     = 0;

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( ! $variation instanceof WC_Product_Variation ) {
				continue;
			}

			$size = (string) ( $variation->get_attributes( 'edit' )[ $size_slug ] ?? '' );
			// Phase 81: a variation with a value of the third choice is written with its size.
			$size  = '' === $size ? (string) $variation->get_meta( DesignerPrices::SIZE_META, true ) : $size;
			$units = $size_prices[ DesignerPrices::price_key( $size, (string) $variation->get_meta( DesignerPrices::EXTRA_META, true ) ) ] ?? $size_prices[ $size ] ?? ( 1 === count( $size_prices ) ? reset( $size_prices ) : null );

			if ( null === $units ) {
				continue;
			}

			$price = PricingMath::price_string( $units, $decimals );
			$meta  = '' === $size ? (string) array_key_first( $size_prices ) : $size;

			// Phase 78: an unchanged price is not saved again.
			if ( $variation->get_regular_price( 'edit' ) === $price && (string) $variation->get_meta( DesignerPrices::SIZE_META, true ) === $meta ) {
				continue;
			}

			if ( $saved >= $budget ) {
				WC_Product_Variable::sync( $product->get_id() );

				return false;
			}

			$variation->set_regular_price( $price );
			$variation->update_meta_data( DesignerPrices::SIZE_META, $meta );
			self::save( $variation );
			++$saved;
		}

		WC_Product_Variable::sync( $product->get_id() );

		return true;
	}

	/**
	 * Gives a designer product and its variations the SKUs they lack
	 * (ADR-162), at most `$budget` variations per call.
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @param int            $budget  The most variations to save.
	 * @return bool Whether all are done; false: call again.
	 * @throws DatabaseException When one cannot be saved.
	 */
	public function fill_skus( GuardedProduct $product, int $budget ): bool {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ! $parent instanceof WC_Product_Variable && ! $parent instanceof WC_Product_Simple ) {
			return true;
		}

		if ( ProductSkus::fill( $parent ) ) {
			self::save( $parent );
		}

		if ( $parent instanceof WC_Product_Simple ) {
			return true;
		}

		$variations = array_filter( array_map( static fn( mixed $id ): mixed => wc_get_product( (int) $id ), $parent->get_children() ), static fn( mixed $child ): bool => $child instanceof WC_Product_Variation && $child->get_parent_id( 'edit' ) === $product->wc_product_id );
		$numbers    = new ProductSkus( $parent->get_sku( 'edit' ), array_values( array_map( static fn( WC_Product_Variation $variation ): string => $variation->get_sku( 'edit' ), $variations ) ), count( $variations ) );
		$saved      = 0;

		foreach ( $variations as $variation ) {
			if ( ! $numbers->lacks( $variation ) ) {
				continue;
			}

			if ( $saved >= $budget ) {
				return false;
			}

			$numbers->give( $variation );
			self::save( $variation );
			++$saved;
		}

		return true;
	}

	/**
	 * Renames a designer product.
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @param string         $name    Its name.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function set_name( GuardedProduct $product, string $name ): void {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ( $parent instanceof WC_Product_Variable || $parent instanceof WC_Product_Simple ) && $parent->get_name( 'edit' ) !== $name ) {
			$parent->set_name( $name );
			self::save( $parent );
		}
	}

	/**
	 * Puts a designer product in the shop (published).
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function publish( GuardedProduct $product ): void {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ( $parent instanceof WC_Product_Variable || $parent instanceof WC_Product_Simple ) && 'publish' !== $parent->get_status( 'edit' ) ) {
			$parent->set_status( 'publish' );
			self::save( $parent );
		}
	}

	/**
	 * Sets a designer product's image and gallery, nothing else (ADR-096).
	 *
	 * @phpstan-param list<int> $images
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @param int[]          $images  Attachments: the first is the product image, the rest the gallery.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function set_images( GuardedProduct $product, array $images ): void {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ! $parent instanceof WC_Product_Variable && ! $parent instanceof WC_Product_Simple ) {
			return;
		}

		$parent->set_image_id( $images[0] ?? 0 );
		$parent->set_gallery_image_ids( array_slice( $images, 1 ) );
		self::save( $parent );
	}

	/**
	 * Sets the colour a variable designer product shows first (phase 59),
	 * nothing else: when the creator chooses another main image. The size
	 * shown first is kept. A colour that is not a choice of the product is
	 * none.
	 *
	 * @param GuardedProduct $product    The guard's proof.
	 * @param string         $color_name The colour's name as the product offers it; '' for none.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function set_default_color( GuardedProduct $product, string $color_name ): void {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ! $parent instanceof WC_Product_Variable ) {
			return;
		}

		[ $color_attribute ] = self::attribute_names( $parent );
		$slug                = sanitize_title( $color_attribute );
		$defaults            = $parent->get_default_attributes( 'edit' );
		$attribute           = null;

		foreach ( $parent->get_attributes( 'edit' ) as $candidate ) {
			if ( $candidate instanceof WC_Product_Attribute && sanitize_title( (string) $candidate->get_name() ) === $slug ) {
				$attribute = $candidate;
			}
		}

		unset( $defaults[ $slug ] );

		if ( $attribute instanceof WC_Product_Attribute && $attribute->get_variation() && in_array( $color_name, $attribute->get_options(), true ) ) {
			$defaults[ $slug ] = $color_name;
		}

		if ( $defaults === $parent->get_default_attributes( 'edit' ) ) {
			return;
		}

		$parent->set_default_attributes( $defaults );
		self::save( $parent );
	}

	/**
	 * Replaces images of a designer product where they are used: the product
	 * image, the gallery and the variations' images, each in its place
	 * (ADR-114: the images without background and back).
	 *
	 * @param GuardedProduct  $product The guard's proof.
	 * @param array<int, int> $swap    New attachment by old attachment.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function swap_images( GuardedProduct $product, array $swap ): void {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ! $parent instanceof WC_Product_Variable && ! $parent instanceof WC_Product_Simple ) {
			return;
		}

		$swapped = static fn( int $id ): int => $swap[ $id ] ?? $id;

		$parent->set_image_id( $swapped( (int) $parent->get_image_id( 'edit' ) ) );
		$parent->set_gallery_image_ids( array_map( $swapped, array_map( 'intval', $parent->get_gallery_image_ids( 'edit' ) ) ) );
		self::save( $parent );

		if ( ! $parent instanceof WC_Product_Variable ) {
			return;
		}

		foreach ( $parent->get_children() as $child ) {
			$variation = wc_get_product( $child );
			$image     = $variation instanceof WC_Product_Variation ? (int) $variation->get_image_id( 'edit' ) : 0;

			if ( $variation instanceof WC_Product_Variation && isset( $swap[ $image ] ) ) {
				$variation->set_image_id( $swap[ $image ] );
				self::save( $variation );
			}
		}
	}

	/**
	 * Gives a designer product and each of its variations its base product's
	 * shipping weight (phase 71), in the store's weight unit. Hidden
	 * variations get it too, as a variation can be shown again.
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @param int|null       $grams   The weight in grams; null removes it.
	 * @return bool Whether anything changed.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function set_weight( GuardedProduct $product, ?int $grams ): bool {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ! $parent instanceof WC_Product_Variable && ! $parent instanceof WC_Product_Simple ) {
			return false;
		}

		$weight  = self::weight( $grams );
		$changed = false;

		if ( $parent->get_weight( 'edit' ) !== $weight ) {
			$parent->set_weight( $weight );
			self::save( $parent );
			$changed = true;
		}

		if ( ! $parent instanceof WC_Product_Variable ) {
			return $changed;
		}

		foreach ( $parent->get_children() as $child ) {
			$variation = wc_get_product( $child );

			if ( $variation instanceof WC_Product_Variation && $variation->get_parent_id( 'edit' ) === $product->wc_product_id && $variation->get_weight( 'edit' ) !== $weight ) {
				$variation->set_weight( $weight );
				self::save( $variation );
				$changed = true;
			}
		}

		return $changed;
	}

	/**
	 * A weight in grams in the store's weight unit, as WooCommerce keeps it;
	 * '' for none.
	 *
	 * @param int|null $grams The weight.
	 */
	private static function weight( ?int $grams ): string {
		if ( null === $grams ) {
			return '';
		}

		$unit = get_option( 'woocommerce_weight_unit', 'kg' );

		return wc_format_decimal( wc_get_weight( $grams, is_string( $unit ) && '' !== $unit ? $unit : 'kg', 'g' ), 3, true );
	}

	/**
	 * Gives a designer product its base product's product tags (ADR-100).
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @param int[]          $tags    The base product's product tags.
	 * @return bool Whether the tags changed.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function set_tags( GuardedProduct $product, array $tags ): bool {
		$parent = wc_get_product( $product->wc_product_id );

		if ( ! $parent instanceof WC_Product_Variable && ! $parent instanceof WC_Product_Simple ) {
			return false;
		}

		if ( ! self::apply_tags( $parent, $tags ) ) {
			return false;
		}

		self::save( $parent );

		return true;
	}

	/**
	 * Sets the base product's tags on the product: the tags the plugin set
	 * before and the base product has no more are removed; the others, also
	 * tags set by hand, stay.
	 *
	 * @param WC_Product_Simple|WC_Product_Variable $product The product.
	 * @param int[]                                 $tags    The base product's product tags.
	 * @return bool Whether the tags or what the plugin set changed.
	 */
	private static function apply_tags( WC_Product_Simple|WC_Product_Variable $product, array $tags ): bool {
		$stored  = (string) $product->get_meta( self::TAGS_META, true, 'edit' );
		$ours    = json_decode( $stored, true );
		$ours    = is_array( $ours ) ? array_map( 'intval', $ours ) : array();
		$current = array_map( 'intval', $product->get_tag_ids( 'edit' ) );
		$kept    = array_diff( $current, array_diff( $ours, $tags ) );
		$next    = array_values( array_unique( array_merge( $kept, $tags ) ) );
		$json    = (string) wp_json_encode( array_values( $tags ) );

		sort( $next );
		sort( $current );

		if ( $next === $current && $json === $stored ) {
			return false;
		}

		$product->set_tag_ids( $next );
		$product->update_meta_data( self::TAGS_META, $json );

		return true;
	}

	/**
	 * Takes a designer product out of the shop (a draft again).
	 *
	 * @param GuardedProduct $product The guard's proof.
	 * @throws DatabaseException When it cannot be saved.
	 */
	public function unpublish( GuardedProduct $product ): void {
		// On purpose: it stays out when a creator who is off the website comes back (ADR-156).
		delete_post_meta( $product->wc_product_id, CreatorShopVisibility::HIDDEN_KEY );
		$parent = wc_get_product( $product->wc_product_id );

		if ( ( $parent instanceof WC_Product_Variable || $parent instanceof WC_Product_Simple ) && 'draft' !== $parent->get_status( 'edit' ) ) {
			$parent->set_status( 'draft' );
			self::save( $parent );
		}
	}

	/**
	 * The product in the type its content needs. A variable product without
	 * variations is still the draft of a first approval. Saving makes
	 * WooCommerce store the new type on the same id.
	 *
	 * @param mixed $product The product as WooCommerce read it.
	 * @param bool  $single  Whether the content has one colour and one size.
	 * @return WC_Product_Simple|WC_Product_Variable
	 * @throws DesignerException When it is neither simple nor variable.
	 */
	private static function of_type( mixed $product, bool $single ): WC_Product_Simple|WC_Product_Variable {
		if ( $product instanceof WC_Product_Simple ) {
			return $single ? $product : new WC_Product_Variable( $product->get_id() );
		}

		if ( ! $product instanceof WC_Product_Variable ) {
			self::refuse( DesignerException::NOT_DESIGNER_PRODUCT );
		}

		return $single && array() === $product->get_children() ? new WC_Product_Simple( $product->get_id() ) : $product;
	}

	/**
	 * The names of the colour and size attributes: chosen at the first
	 * write, in the site's language, and kept on the product after that. A
	 * Gelato template's first axis has its own name, e.g. "Orientation"
	 * (ADR-115).
	 *
	 * @param WC_Product_Simple|WC_Product_Variable $variable    The product.
	 * @param string                                $color_label The first axis's name; '' for "Colour".
	 * @return array{0: string, 1: string}
	 */
	private static function attribute_names( WC_Product_Simple|WC_Product_Variable $variable, string $color_label = '' ): array {
		$stored = json_decode( (string) $variable->get_meta( self::ATTRIBUTES_META, true, 'edit' ), true );

		if ( is_array( $stored ) && 2 === count( $stored ) && is_string( $stored[0] ?? null ) && is_string( $stored[1] ?? null ) && '' !== $stored[0] && '' !== $stored[1] ) {
			return array( $stored[0], $stored[1] );
		}

		$names = array( '' === $color_label ? __( 'Colour', 'merchboard' ) : $color_label, __( 'Size', 'merchboard' ) );
		$variable->update_meta_data( self::ATTRIBUTES_META, (string) wp_json_encode( $names ) );

		return $names;
	}

	/**
	 * A local attribute.
	 *
	 * @phpstan-param list<string> $options
	 *
	 * @param string   $name      Name.
	 * @param string[] $options   Values.
	 * @param int      $position  Position.
	 * @param bool     $variation Whether it is a choice in the shop.
	 */
	private static function attribute( string $name, array $options, int $position, bool $variation ): WC_Product_Attribute {
		$attribute = new WC_Product_Attribute();
		$attribute->set_id( 0 );
		$attribute->set_name( $name );
		$attribute->set_options( $options );
		$attribute->set_position( $position );
		$attribute->set_visible( true );
		$attribute->set_variation( $variation );

		return $attribute;
	}

	/**
	 * Whether a variation's stored attributes are the wanted ones, in any
	 * order: WooCommerce reads them back in the order of the product's
	 * attributes (phase 78).
	 *
	 * @param array<int|string, mixed> $stored The stored attributes.
	 * @param array<string, string>    $wanted The wanted attributes.
	 */
	private static function same_attributes( array $stored, array $wanted ): bool {
		$stored = array_map( static fn( mixed $value ): string => is_scalar( $value ) ? (string) $value : '', $stored );

		ksort( $stored );
		ksort( $wanted );

		return $stored === $wanted;
	}

	/**
	 * Saves a product or variation.
	 *
	 * @param WC_Product_Simple|WC_Product_Variable|WC_Product_Variation $product Product.
	 * @throws DatabaseException When it is not saved.
	 */
	private static function save( WC_Product_Simple|WC_Product_Variable|WC_Product_Variation $product ): void {
		if ( (int) $product->save() < 1 ) {
			throw new DatabaseException( 'Could not save the designer product.' );
		}
	}

	/**
	 * A draft created earlier for a token and not claimed yet.
	 *
	 * @param string $token Creation token.
	 */
	private function pending( string $token ): ?int {
		$ids = get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => 'any',
				'fields'           => 'ids',
				'numberposts'      => 2,
				'suppress_filters' => true,
				'meta_key'         => DesignerProductGuard::PENDING_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once per new designer product.
				'meta_value'       => $token, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Once per new designer product.
			)
		);

		return 1 === count( $ids ) ? (int) $ids[0] : null;
	}

	/**
	 * A new hidden draft of a variable product carrying the pending token.
	 *
	 * @param string $token Creation token.
	 * @param string $name  Product name.
	 * @throws DatabaseException When WooCommerce cannot save it.
	 */
	private static function new_draft( string $token, string $name ): int {
		$product = new WC_Product_Variable();
		$product->set_name( $name );
		$product->set_status( 'draft' );
		$product->update_meta_data( DesignerProductGuard::PENDING_KEY, $token );
		$id = (int) $product->save();

		if ( $id < 1 ) {
			throw new DatabaseException( 'Could not create the designer product draft.' );
		}

		return $id;
	}

	/**
	 * Refuses a write.
	 *
	 * @param string $reason DesignerException reason.
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}
}
