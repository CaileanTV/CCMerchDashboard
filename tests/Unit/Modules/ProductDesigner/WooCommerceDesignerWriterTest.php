<?php
/**
 * Tests for the only writer of designer products (ADR-080 pkt. 6–7, steps 30.5 and 30.10).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerContent;
use MerchBoard\Modules\ProductDesigner\Shop\GuardedProduct;
use MerchBoard\Modules\ProductDesigner\Shop\WooCommerceDesignerWriter;
use MerchBoard\Tests\Unit\Support\RecordingDesignerGuard;
use MerchBoard\Tests\Unit\Support\WcProductStorage;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use WC_Product;

#[CoversClass( WooCommerceDesignerWriter::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class WooCommerceDesignerWriterTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__, 3 ) . '/Fixtures/woocommerce-product.php';

		WcProductStorage::$products = array();
		WcProductStorage::$meta     = array();
		WcProductStorage::$setters  = array();
		WcProductStorage::$synced   = array();
		WcProductStorage::$saved    = array();

		Functions\when( 'wc_tax_enabled' )->justReturn( true );
		Functions\when( 'wc_prices_include_tax' )->justReturn( true );
	}

	public function test_the_price_is_written_on_the_designer_product_s_own_variations_only(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		WcProductStorage::add( 12, array(), 'variation', 10 );
		WcProductStorage::set( 12, array( 'regular_price' => '200.00', 'sale_price' => '180', 'price' => '180' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::add( 20, array(), 'variable', 0, 'Legacy' );
		WcProductStorage::add( 21, array(), 'variation', 20 );

		$this->writer()->set_prices( new GuardedProduct( 3, 10, 7 ), 2000000, 2 );

		self::assertSame( array( array( 11, 'regular_price', '200.00' ) ), WcProductStorage::$setters, 'Only the variation whose price differs; never a sale price, never another product.' );
		self::assertSame( '180', WcProductStorage::$products[12]['sale_price'] ?? null, 'The company\'s sale price is left alone.' );
		self::assertSame( array( 10 ), WcProductStorage::$synced );
	}

	public function test_nothing_is_written_when_the_store_enters_prices_excluding_vat(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		Functions\when( 'wc_prices_include_tax' )->justReturn( false );

		try {
			$this->writer()->set_prices( new GuardedProduct( 3, 10, 7 ), 2000000, 2 );
			self::fail( 'Base price and profit are incl. VAT.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PRICES_EXCL_TAX, $e->reason() );
		}

		self::assertSame( array(), WcProductStorage::$setters );
	}

	public function test_a_variation_itself_is_refused(): void {
		WcProductStorage::add( 10, array(), 'variation', 0, 'Tee' );

		$this->expectException( DesignerException::class );
		$this->writer()->set_prices( new GuardedProduct( 3, 10, 7 ), 2000000, 2 );
	}

	public function test_a_simple_product_gets_its_price_on_itself(): void {
		WcProductStorage::add( 10, array(), 'simple', 0, 'Tee' );

		$this->writer()->set_prices( new GuardedProduct( 3, 10, 7 ), 2000000, 2 );

		self::assertSame( '200.00', WcProductStorage::$products[10]['regular_price'] ?? null );
		self::assertSame( array(), WcProductStorage::$synced );
	}

	public function test_one_colour_and_one_size_make_a_simple_product(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, array( 'black' ), array( 'One size' ) ) );

		$product = WcProductStorage::$products[10];

		self::assertSame( array( 'simple', '249.00', 'publish' ), array( $product['type'], $product['regular_price'] ?? null, $product['status'] ) );
		self::assertSame( array( false, false ), array_map( self::variation_flag( ... ), $product['attributes'] ?? array() ) );
		self::assertSame( array( 10 ), array_keys( WcProductStorage::$products ), 'No variations.' );
	}

	public function test_a_choice_with_one_value_is_no_variation(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, array( 'black', 'sand' ), array( 'One size' ) ) );

		$product = WcProductStorage::$products[10];

		self::assertSame( array( true, false ), array_map( self::variation_flag( ... ), $product['attributes'] ?? array() ), 'Only the colours are chosen.' );

		$variations = array_values( array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) );

		self::assertSame(
			array( array( 'colour' => 'Black' ), array( 'colour' => 'Sand' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array_column( $variations, 'attributes' )
		);
	}

	public function test_a_simple_product_with_more_values_becomes_variable_on_the_same_id(): void {
		WcProductStorage::add( 10, array(), 'simple', 0, 'Tee', '', 'publish' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false ) );

		self::assertSame( array( 'variable', 'publish' ), array( WcProductStorage::$products[10]['type'], WcProductStorage::$products[10]['status'] ) );
		self::assertCount( 4, array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) );
	}

	public function test_a_variable_product_stays_variable_and_its_extra_variations_are_hidden(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		WcProductStorage::set( 11, array( 'attributes' => array( 'colour' => 'Black', 'size' => 'S' ), 'regular_price' => '200.00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::add( 12, array(), 'variation', 10 );
		WcProductStorage::set( 12, array( 'attributes' => array( 'colour' => 'Black', 'size' => 'M' ), 'regular_price' => '200.00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false, array( 'black' ), array( 'S' ) ) );

		self::assertSame( 'variable', WcProductStorage::$products[10]['type'] );
		self::assertSame( array( 'publish', 'private' ), array( WcProductStorage::$products[11]['status'], WcProductStorage::$products[12]['status'] ) );
	}

	public function test_each_size_gets_its_price_and_a_variation_knows_its_size(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		WcProductStorage::set( 11, array( 'attributes' => array( 'colour' => 'Black', 'size' => 'S' ), 'regular_price' => '200.00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::add( 12, array(), 'variation', 10 );
		WcProductStorage::set( 12, array( 'attributes' => array( 'colour' => 'Black', 'size' => 'M' ), 'regular_price' => '200.00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->attribute_stubs();

		$this->writer()->set_prices( new GuardedProduct( 3, 10, 7 ), 2000000, 2, array( 'S' => 1800000, 'M' => 2400000 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		self::assertSame( '180.00', self::variation( 11 )->get_regular_price( 'edit' ) );
		self::assertSame( '240.00', self::variation( 12 )->get_regular_price( 'edit' ) );
		self::assertSame( 'M', self::variation( 12 )->get_meta( DesignerPrices::SIZE_META, true, 'edit' ) );
		self::assertSame( array( 10 ), WcProductStorage::$synced );
	}

	public function test_a_new_version_writes_each_size_s_price(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		$this->attribute_stubs();

		$content = self::content( false, array( 'black' ), array( 'S', 'M' ) );

		$this->writer()->set_content(
			new GuardedProduct( 3, 10, 7 ),
			new DesignerContent( $content->name, $content->description, $content->category_ids, $content->colors, $content->sizes, $content->images, $content->color_images, $content->price_units, $content->decimals, $content->publish, array( 'S' => 1800000, 'M' => 2400000 ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		);

		$prices = array();

		foreach ( WcProductStorage::$products as $id => $row ) {
			if ( 'variation' === $row['type'] ) {
				$prices[] = array( $row['attributes']['size'] ?? null, $row['regular_price'] ?? null, self::variation( $id )->get_meta( DesignerPrices::SIZE_META, true, 'edit' ) );
			}
		}

		self::assertSame( array( array( 'S', '180.00', 'S' ), array( 'M', '240.00', 'M' ) ), $prices );
	}

	public function test_a_draft_created_earlier_is_claimed_again_instead_of_a_second_product(): void {
		$guard = new RecordingDesignerGuard( null );
		Functions\expect( 'get_posts' )->once()->andReturn( array( 10 ) );

		$proof = ( new WooCommerceDesignerWriter( $guard ) )->create_draft( 3, 'Tee' );

		self::assertSame( 10, $proof->wc_product_id );
		self::assertSame( array( 'for_row 3', 'token 3', 'claim 3 10' ), $guard->calls );
	}

	public function test_a_row_with_its_product_gets_the_same_product(): void {
		$proof = new GuardedProduct( 3, 10, 7 );
		$guard = new RecordingDesignerGuard( $proof );

		self::assertSame( $proof, ( new WooCommerceDesignerWriter( $guard ) )->create_draft( 3, 'Tee' ) );
		self::assertSame( array( 'for_row 3' ), $guard->calls, 'No new draft, no claim.' );
	}

	public function test_an_approved_version_writes_its_content_and_a_variation_per_colour_and_size(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		Functions\when( 'sanitize_title' )->alias( static fn( string $title ): string => strtolower( $title ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( '__' )->returnArg();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true ) );

		$product = WcProductStorage::$products[10];
		self::assertSame( array( 'Stream tee', 'Soft.', array( 42 ), 501, array( 502, 503 ), 'publish' ), array( $product['name'], $product['description'] ?? null, $product['categories'], $product['image_id'] ?? null, $product['gallery'] ?? null, $product['status'] ) );
		$data  = static fn( mixed $attribute ): array => is_object( $attribute ) && property_exists( $attribute, 'data' ) && is_array( $attribute->data ) ? $attribute->data : array();
		$color = $data( $product['attributes'][0] ?? null );
		self::assertSame( array( 'Black', 'Sand' ), $color['options'] ?? null );
		self::assertSame( array( 'S', 'M' ), $data( $product['attributes'][1] ?? null )['options'] ?? null );
		self::assertTrue( $color['variation'] ?? null );
		self::assertSame( '["Colour","Size"]', WcProductStorage::$meta[10][0]['value'] ?? null, 'The attribute names are kept on the product.' );

		$variations = array_values( array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) );
		self::assertSame(
			array(
				array(
					array(
						'colour' => 'Black',
						'size'   => 'S',
					),
					'publish',
					501,
					'249.00',
				),
				array(
					array(
						'colour' => 'Black',
						'size'   => 'M',
					),
					'publish',
					501,
					'249.00',
				),
				array(
					array(
						'colour' => 'Sand',
						'size'   => 'S',
					),
					'publish',
					503,
					'249.00',
				),
				array(
					array(
						'colour' => 'Sand',
						'size'   => 'M',
					),
					'publish',
					503,
					'249.00',
				),
			),
			array_map( static fn( array $row ): array => array( $row['attributes'] ?? null, $row['status'], $row['image_id'] ?? null, $row['regular_price'] ?? null ), $variations )
		);
		self::assertSame( array( 10 ), WcProductStorage::$synced );
	}

	public function test_a_colour_with_a_design_of_its_own_has_its_own_price_and_every_variation_knows_its_colour(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		Functions\when( 'sanitize_title' )->alias( static fn( string $title ): string => strtolower( $title ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( '__' )->returnArg();

		$plain   = self::content( true );
		$content = new DesignerContent(
			$plain->name,
			$plain->description,
			$plain->category_ids,
			$plain->colors,
			$plain->sizes,
			$plain->images,
			$plain->color_images,
			$plain->price_units,
			$plain->decimals,
			true,
			array(),
			array(),
			array(
				'black' => array(
					'S' => 2490000,
					'M' => 2490000,
				),
				'sand'  => array(
					'S' => 2990000,
					'M' => 2990000,
				),
			)
		);
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), $content );

		$variations = array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] );
		$meta       = static fn( int $id, string $key ): mixed => array_values( array_filter( WcProductStorage::$meta[ $id ] ?? array(), static fn( array $row ): bool => $key === $row['key'] ) )[0]['value'] ?? null;

		self::assertSame( array( '249.00', '249.00', '299.00', '299.00' ), array_values( array_map( static fn( array $row ): mixed => $row['regular_price'] ?? null, $variations ) ) );
		self::assertSame( array( 'black', 'black', 'sand', 'sand' ), array_map( static fn( int $id ): mixed => $meta( $id, DesignerPrices::COLOR_META ), array_keys( $variations ) ) );
		self::assertSame( array( 'S', 'M', 'S', 'M' ), array_map( static fn( int $id ): mixed => $meta( $id, DesignerPrices::SIZE_META ), array_keys( $variations ) ) );
	}

	public function test_a_change_updates_the_variations_and_hides_those_no_longer_offered(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		WcProductStorage::set( 11, array( 'attributes' => array( 'colour' => 'Black', 'size' => 'S' ), 'regular_price' => '200.00', 'sale_price' => '180', 'price' => '180' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::add( 12, array(), 'variation', 10 );
		WcProductStorage::set( 12, array( 'attributes' => array( 'colour' => 'Red', 'size' => 'S' ), 'regular_price' => '200.00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::$meta[10] = array( array( 'id' => 1, 'key' => WooCommerceDesignerWriter::ATTRIBUTES_META, 'value' => '["Colour","Size"]' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::add( 20, array(), 'variable', 0, 'Legacy' );
		WcProductStorage::add( 21, array(), 'variation', 20 );
		Functions\when( 'sanitize_title' )->alias( static fn( string $title ): string => strtolower( $title ) );

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false ) );

		self::assertSame( 'publish', WcProductStorage::$products[10]['status'], 'A change keeps the product\'s status.' );
		self::assertSame( array( 'publish', '249.00', '180' ), array( WcProductStorage::$products[11]['status'], WcProductStorage::$products[11]['regular_price'] ?? null, WcProductStorage::$products[11]['sale_price'] ?? null ), 'The same variation, a new price; the company\'s sale price is kept.' );
		self::assertSame( 'private', WcProductStorage::$products[12]['status'], 'No longer offered: hidden, never deleted.' );
		self::assertNotContains( 20, WcProductStorage::$saved, 'Another product is never written.' );
		self::assertNotContains( 21, WcProductStorage::$saved );
	}

	public function test_the_variations_are_written_in_portions_and_an_unchanged_one_is_not_saved_again(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$writer  = $this->writer();
		$proof   = new GuardedProduct( 3, 10, 7 );
		$content = self::content( true );

		self::assertFalse( $writer->set_content( $proof, $content, 3 ), 'Four variations, three per portion.' );
		self::assertCount( 3, self::variations() );
		self::assertTrue( $writer->set_content( $proof, $content, 3 ) );
		self::assertCount( 4, self::variations() );

		WcProductStorage::$saved = array();

		self::assertTrue( $writer->set_content( $proof, $content, 0 ), 'Nothing left to write.' );
		self::assertSame( array( 10 ), WcProductStorage::$saved, 'Only the product itself.' );
	}

	public function test_attributes_read_back_in_another_order_are_unchanged(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::add( 11, array(), 'variation', 10, '', '', 'publish' );
		WcProductStorage::set( 11, array( 'attributes' => array( 'size' => 'S', 'colour' => 'Black' ), 'regular_price' => '249.00', 'image_id' => 501 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		WcProductStorage::$meta[11] = array( array( 'id' => 1, 'key' => DesignerPrices::COLOR_META, 'value' => 'black' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->attribute_stubs();

		self::assertTrue( $this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false, array( 'black' ), array( 'S' ) ), 0 ) );
		self::assertNotContains( 11, WcProductStorage::$saved );
	}

	public function test_only_the_pairs_the_provider_makes_become_variations(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$plain = self::content( true );
		$this->writer()->set_content(
			new GuardedProduct( 3, 10, 7 ),
			new DesignerContent(
				$plain->name,
				$plain->description,
				$plain->category_ids,
				$plain->colors,
				$plain->sizes,
				$plain->images,
				$plain->color_images,
				$plain->price_units,
				$plain->decimals,
				true,
				pairs: array(
					'black' => array( 'M' ),
					'sand'  => array( 'S', 'M' ),
				)
			)
		);

		self::assertSame(
			array( array( 'Black', 'M' ), array( 'Sand', 'S' ), array( 'Sand', 'M' ) ),
			array_map( static fn( array $row ): array => array( $row['attributes']['colour'] ?? null, $row['attributes']['size'] ?? null ), self::variations() )
		);
	}

	public function test_the_third_choice_makes_only_the_variations_that_exist_with_their_own_price(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::with_pocket( self::pocket() ) );

		$variations = self::variations();
		$meta       = static fn( int $id, string $key ): mixed => array_values( array_filter( WcProductStorage::$meta[ $id ] ?? array(), static fn( array $row ): bool => $key === $row['key'] ) )[0]['value'] ?? null;

		self::assertSame(
			array( array( 'Black', 'S', 'Uden', '249.00' ), array( 'Black', 'M', 'Uden', '249.00' ), array( 'Black', 'M', 'Med', '279.00' ), array( 'Sand', 'S', 'Uden', '249.00' ), array( 'Sand', 'M', 'Uden', '249.00' ), array( 'Sand', 'M', 'Med', '279.00' ) ),
			array_map( static fn( array $row ): array => array( $row['attributes']['colour'] ?? null, $row['attributes']['size'] ?? null, $row['attributes']['lomme'] ?? null, $row['regular_price'] ?? null ), $variations ),
			'S has no pocket.'
		);
		self::assertSame( array( 'uden', 'uden', 'med', 'uden', 'uden', 'med' ), array_map( static fn( int $id ): mixed => $meta( $id, DesignerPrices::EXTRA_META ), array_keys( array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) ) ) );
	}

	public function test_a_new_or_renamed_choice_keeps_the_variations_in_the_shop(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::add( 11, array(), 'variation', 10, '', '', 'publish' );
		WcProductStorage::set( 11, array( 'attributes' => array( 'colour' => 'Black', 'size' => 'M' ), 'regular_price' => '249.00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->attribute_stubs();

		// A variation from before the choice is its standard value.
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::with_pocket( self::pocket(), array( 'black' ) ) );
		self::assertSame( array( 'publish', 'Uden' ), array( WcProductStorage::$products[11]['status'], WcProductStorage::$products[11]['attributes']['lomme'] ?? null ) );
		$with = array_key_last( array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) );
		self::assertIsInt( $with );

		// A renamed value keeps its variation.
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::with_pocket( self::pocket( 'Med lynlås' ), array( 'black' ) ) );
		self::assertSame( array( 'publish', 'Med lynlås' ), array( WcProductStorage::$products[ $with ]['status'], WcProductStorage::$products[ $with ]['attributes']['lomme'] ?? null ) );

		// A value the creator no longer ticks is hidden, never given to another value.
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::with_pocket( self::pocket(), array( 'black' ), array() ) );
		self::assertSame( array( 'publish', 'private' ), array( WcProductStorage::$products[11]['status'], WcProductStorage::$products[ $with ]['status'] ) );
	}

	public function test_each_model_shows_its_own_photo_and_a_value_without_one_the_standards(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		// Phase 82: Printify's photo of each model; M with the pocket has its own, black S none (the colour's image).
		$this->writer()->set_content(
			new GuardedProduct( 3, 10, 7 ),
			self::with_pocket(
				self::pocket(),
				array( 'black', 'sand' ),
				null,
				array(
					'M'        => array(
						'black' => 701,
						'sand'  => 801,
					),
					"M\x1Fmed" => array( 'black' => 702 ),
				)
			)
		);

		self::assertSame(
			array( array( 'Black', 'S', 'Uden', 501 ), array( 'Black', 'M', 'Uden', 701 ), array( 'Black', 'M', 'Med', 702 ), array( 'Sand', 'S', 'Uden', 503 ), array( 'Sand', 'M', 'Uden', 801 ), array( 'Sand', 'M', 'Med', 801 ) ),
			array_map( static fn( array $row ): array => array( $row['attributes']['colour'] ?? null, $row['attributes']['size'] ?? null, $row['attributes']['lomme'] ?? null, (int) ( $row['image_id'] ?? 0 ) ), self::variations() )
		);
	}

	/**
	 * "Lomme" with "Uden" everywhere and "Med" (+30) in M.
	 *
	 * @param string $with The name of "Med".
	 */
	private static function pocket( string $with = 'Med' ): BaseExtra {
		return new BaseExtra(
			'Lomme',
			array(
				array(
					'key'   => 'uden',
					'name'  => 'Uden',
					'units' => 0,
					'sizes' => null,
				),
				array(
					'key'   => 'med',
					'name'  => $with,
					'units' => 300000,
					'sizes' => array( 'M' ),
				),
			)
		);
	}

	/**
	 * The plain content with the third choice and its prices.
	 *
	 * @phpstan-param list<string> $colors
	 *
	 * @param BaseExtra                         $extra       The choice.
	 * @param array<int, string>                $colors      Colour keys.
	 * @param list<string>|null                 $extras      The ticked values; null for all.
	 * @param array<string, array<string, int>> $size_images A variation's image by size (or size and value) and colour.
	 */
	private static function with_pocket( BaseExtra $extra, array $colors = array( 'black', 'sand' ), ?array $extras = null, array $size_images = array() ): DesignerContent {
		$plain = self::content( true, $colors );

		return new DesignerContent(
			$plain->name,
			$plain->description,
			$plain->category_ids,
			$plain->colors,
			$plain->sizes,
			$plain->images,
			$plain->color_images,
			$plain->price_units,
			$plain->decimals,
			true,
			array(
				'S'        => 2490000,
				'M'        => 2490000,
				"M\x1Fmed" => 2790000,
			),
			$size_images,
			extra: $extra,
			extras: $extras
		);
	}

	/**
	 * The stored variations of any product.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function variations(): array {
		return array_values( array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) );
	}

	public function test_content_is_refused_when_the_store_enters_prices_excluding_vat(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee' );
		Functions\when( 'wc_prices_include_tax' )->justReturn( false );

		try {
			$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true ) );
			self::fail( 'Base price and profit are incl. VAT.' );
		} catch ( DesignerException $e ) {
			self::assertSame( DesignerException::PRICES_EXCL_TAX, $e->reason() );
		}

		self::assertSame( array(), WcProductStorage::$saved );
	}

	public function test_unpublish_makes_the_product_a_draft_once(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		Functions\expect( 'delete_post_meta' )->twice()->with( 10, '_merchboard_offline' );

		$this->writer()->unpublish( new GuardedProduct( 3, 10, 7 ) );
		$this->writer()->unpublish( new GuardedProduct( 3, 10, 7 ) );

		self::assertSame( 'draft', WcProductStorage::$products[10]['status'] );
		self::assertSame( array( 10 ), WcProductStorage::$saved );
	}

	public function test_the_base_product_s_tags_are_added_and_only_its_own_are_removed(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::$products[10]['tags'] = array( 7 );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		$writer = $this->writer();
		$proof  = new GuardedProduct( 3, 10, 7 );

		self::assertTrue( $writer->set_tags( $proof, array( 20, 21 ) ) );
		self::assertSame( array( 7, 20, 21 ), WcProductStorage::$products[10]['tags'], 'A tag set by hand stays (ADR-100).' );
		self::assertFalse( $writer->set_tags( $proof, array( 20, 21 ) ), 'Nothing changed: nothing is saved.' );

		self::assertTrue( $writer->set_tags( $proof, array( 21 ) ) );
		self::assertSame( array( 7, 21 ), WcProductStorage::$products[10]['tags'], 'Only the tag the plugin set is removed.' );
		self::assertSame( array( 10, 10 ), WcProductStorage::$saved );
	}

	public function test_the_weight_is_written_on_the_product_and_each_variation_in_the_store_s_unit(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', '', 'publish' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		WcProductStorage::add( 12, array(), 'variation', 10, '', '', 'private' );
		WcProductStorage::add( 13, array(), 'variation', 99 );
		$this->weight_stubs( 'kg' );

		$writer = $this->writer();
		$proof  = new GuardedProduct( 3, 10, 7 );

		self::assertTrue( $writer->set_weight( $proof, 650 ) );
		self::assertSame( array( '0.65', '0.65', '0.65', '' ), array_map( self::weight( ... ), array( 10, 11, 12, 13 ) ), 'A hidden variation too; never another product\'s.' );
		self::assertFalse( $writer->set_weight( $proof, 650 ), 'Unchanged: nothing is saved.' );
		self::assertSame( array( 10, 11, 12 ), WcProductStorage::$saved );

		self::assertTrue( $writer->set_weight( $proof, null ) );
		self::assertSame( array( '', '' ), array( self::weight( 10 ), self::weight( 11 ) ), 'None removes it.' );
	}

	public function test_the_weight_follows_the_store_s_weight_unit(): void {
		foreach ( array(
			'g'   => '650',
			'lbs' => '1.433',
			'oz'  => '22.928',
		) as $unit => $expected ) {
			WcProductStorage::$products = array();
			WcProductStorage::add( 20, array(), 'simple', 0, 'Mug', '', 'publish' );
			$this->weight_stubs( $unit );

			$this->writer()->set_weight( new GuardedProduct( 3, 20, 7 ), 650 );
			self::assertSame( $expected, self::weight( 20 ), $unit );
		}
	}

	public function test_an_approved_version_gets_the_weight_on_the_product_and_its_variations(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();
		$this->weight_stubs( 'kg' );

		$content = self::content( false );
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), new DesignerContent( $content->name, $content->description, $content->category_ids, $content->colors, $content->sizes, $content->images, $content->color_images, $content->price_units, $content->decimals, $content->publish, weight_grams: 120 ) );

		$weights = array_map( self::weight( ... ), array_keys( WcProductStorage::$products ) );
		self::assertCount( 5, $weights, 'The product and four variations.' );
		self::assertSame( array( '0.12' ), array_values( array_unique( $weights ) ) );

		// Content without a weight leaves it alone.
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false ) );
		self::assertSame( '0.12', self::weight( 10 ) );
	}

	/**
	 * The stored weight of a product, '' when it has none.
	 *
	 * @param int $id Product id.
	 */
	private static function weight( int $id ): string {
		return WcProductStorage::$products[ $id ]['weight'] ?? '';
	}

	public function test_an_approved_version_gets_the_base_product_s_tags_and_keeps_tags_set_by_hand(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		WcProductStorage::$products[10]['tags'] = array( 7 );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false, tags: array( 20 ) ) );
		self::assertSame( array( 7, 20 ), WcProductStorage::$products[10]['tags'] );

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( false ) );
		self::assertSame( array( 7, 20 ), WcProductStorage::$products[10]['tags'], 'Content without tags leaves them alone.' );
	}

	public function test_the_colour_of_the_main_image_is_shown_first_and_no_size_when_there_are_several(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, default_color: 'sand' ) );

		self::assertSame( array( 'colour' => 'Sand' ), self::defaults(), 'The customer chooses the size.' );
	}

	public function test_a_fixed_size_is_shown_first_with_the_colour(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, default_color: 'black', default_size: 'M' ) );

		self::assertSame(
			array(
				'colour' => 'Black',
				'size'   => 'M',
			),
			self::defaults()
		);
	}

	public function test_only_an_attribute_that_varies_gets_a_default(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, array( 'black', 'sand' ), array( 'One size' ), default_color: 'sand', default_size: 'One size' ) );

		self::assertSame( array( 'colour' => 'Sand' ), self::defaults(), 'The only size is no choice in the shop.' );
	}

	public function test_a_colour_or_size_not_offered_is_never_a_default_and_an_empty_default_clears_it(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		WcProductStorage::set( 10, array( 'default_attributes' => array( 'colour' => 'Sand' ) ) );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, default_color: 'pink', default_size: 'XL' ) );

		self::assertSame( array(), self::defaults() );
	}

	public function test_a_simple_product_gets_no_default(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, array( 'black' ), array( 'One size' ), default_color: 'black', default_size: 'One size' ) );

		self::assertArrayNotHasKey( 'default_attributes', WcProductStorage::$products[10] );
	}

	public function test_a_new_main_image_changes_only_the_default_colour(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, default_color: 'black', default_size: 'M' ) );

		$this->writer()->set_default_color( new GuardedProduct( 3, 10, 7 ), 'Sand' );

		self::assertSame(
			array(
				'size'   => 'M',
				'colour' => 'Sand',
			),
			self::defaults(),
			'The size stays.'
		);

		$this->writer()->set_default_color( new GuardedProduct( 3, 10, 7 ), 'Pink' );

		self::assertSame( array( 'size' => 'M' ), self::defaults(), 'A colour not offered clears the colour.' );
	}

	public function test_a_phone_model_is_sold_only_in_the_finishes_and_with_the_protector_it_was_imported_in(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$extra = new BaseExtra(
			'Protector',
			array(
				array(
					'key'   => 'without',
					'name'  => 'Without',
					'units' => 0,
					'sizes' => null,
				),
				array(
					'key'   => 'with',
					'name'  => 'With',
					'units' => 490000,
					'sizes' => null,
				),
			)
		);

		$this->writer()->set_content(
			new GuardedProduct( 3, 10, 7 ),
			new DesignerContent(
				'Case',
				'',
				array( 42 ),
				array(
					array(
						'key'  => 'glossy',
						'name' => 'Glossy',
					),
					array(
						'key'  => 'matte',
						'name' => 'Matte',
					),
				),
				array( 'iPhone 15', 'iPhone 16' ),
				array( 501 ),
				array(),
				2490000,
				2,
				true,
				pairs: array(
					'glossy' => array( 'iPhone 15', 'iPhone 16' ),
					'matte'  => array( 'iPhone 15' ),
				),
				extra: $extra,
				unmade: array( 'matte' => array( $extra->price_key( 'iPhone 15', 'with' ), 'iPhone 16' ) )
			)
		);

		$made = array_filter( WcProductStorage::$products, static fn( array $product ): bool => 'variation' === $product['type'] );

		self::assertCount( 5, $made, 'Two models with and without in glossy; in matte only iPhone 15 without.' );
	}

	public function test_a_new_main_image_on_a_simple_product_changes_nothing(): void {
		WcProductStorage::add( 10, array(), 'simple', 0, 'Tee', '', 'publish' );
		WcProductStorage::$saved = array();

		$this->writer()->set_default_color( new GuardedProduct( 3, 10, 7 ), 'Sand' );

		self::assertArrayNotHasKey( 'default_attributes', WcProductStorage::$products[10] );
		self::assertSame( array(), WcProductStorage::$saved );
	}

	/**
	 * The content of an approved version.
	 *
	 * @phpstan-param list<string> $colors
	 * @phpstan-param list<string> $sizes
	 *
	 * @param bool               $publish       Whether it is the first approval.
	 * @param array<int, string> $colors        Colour keys.
	 * @param array<int, string> $sizes         Sizes.
	 * @param int[]|null         $tags          Product tags; null leaves them alone.
	 * @param string             $default_color The colour key shown first.
	 * @param string             $default_size  The size shown first.
	 */
	private static function content( bool $publish, array $colors = array( 'black', 'sand' ), array $sizes = array( 'S', 'M' ), ?array $tags = null, string $default_color = '', string $default_size = '' ): DesignerContent {
		$names = array(
			'black' => 'Black',
			'sand'  => 'Sand',
		);

		return new DesignerContent(
			'Stream tee',
			'Soft.',
			array( 42 ),
			array_map(
				static fn( string $key ): array => array(
					'key'  => $key,
					'name' => $names[ $key ],
				),
				$colors
			),
			$sizes,
			array( 501, 502, 503 ),
			array(
				'black' => 501,
				'sand'  => 503,
			),
			2490000,
			2,
			$publish,
			array(),
			array(),
			array(),
			$tags,
			'',
			$default_color,
			$default_size
		);
	}

	/**
	 * Whether an attribute is a choice in the shop.
	 *
	 * @param mixed $attribute The fixture's attribute.
	 */
	private static function variation_flag( mixed $attribute ): mixed {
		$data = is_object( $attribute ) && property_exists( $attribute, 'data' ) ? $attribute->data : array();

		return is_array( $data ) ? ( $data['variation'] ?? null ) : null;
	}

	/**
	 * The functions the attributes need.
	 */
	public function test_a_product_and_its_variations_get_skus_in_the_sku_plugins_format(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();
		$this->sku_plugin();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true ) );

		self::assertSame( 'CCM1111110', WcProductStorage::$products[10]['sku'] ?? null, 'Prefix, five digits and the product id.' );
		self::assertSame( array( 'CCM1111110_var_01', 'CCM1111110_var_02', 'CCM1111110_var_03', 'CCM1111110_var_04' ), self::variation_skus() );

		// The same content again changes nothing.
		WcProductStorage::$saved = array();
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true ) );
		self::assertSame( array( 10 ), WcProductStorage::$saved );

		// A new size continues the numbers; the ones given stay.
		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true, array( 'black', 'sand' ), array( 'S', 'M', 'L' ) ) );
		$skus = self::variation_skus();
		sort( $skus );
		self::assertSame( array( 'CCM1111110_var_01', 'CCM1111110_var_02', 'CCM1111110_var_03', 'CCM1111110_var_04', 'CCM1111110_var_05', 'CCM1111110_var_06' ), $skus );
	}

	public function test_a_number_in_use_is_never_given_again(): void {
		WcProductStorage::add( 10, array(), 'simple', 0, 'Draft', '', 'draft' );
		$this->sku_plugin();
		$rolls = array( 0, 0, 0, 0, 0, 1, 1, 1, 1, 1 );
		Functions\when( 'wp_rand' )->alias(
			static function () use ( &$rolls ): int {
				return (int) array_shift( $rolls );
			}
		);
		// CCM1111110 is on a product in the trash, which WooCommerce' own check leaves out.
		Functions\when( 'get_posts' )->alias( static fn( array $args ): array => 'CCM1111110' === $args['meta_value'] && in_array( 'trash', $args['post_status'], true ) ? array( 99 ) : array() );

		self::assertTrue( $this->writer()->fill_skus( new GuardedProduct( 3, 10, 7 ), 10 ) );
		self::assertSame( 'CCM2222210', WcProductStorage::$products[10]['sku'] ?? null );
	}

	public function test_without_the_sku_plugin_no_sku_is_written(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Draft', '', 'draft' );
		$this->attribute_stubs();

		$this->writer()->set_content( new GuardedProduct( 3, 10, 7 ), self::content( true ) );

		self::assertSame( array( '', '', '', '', '' ), array_column( WcProductStorage::$products, 'sku' ) );
	}

	public function test_products_from_before_get_the_skus_they_lack_in_portions(): void {
		WcProductStorage::add( 10, array(), 'variable', 0, 'Tee', 'OWN-1' );
		WcProductStorage::add( 11, array(), 'variation', 10 );
		WcProductStorage::add( 12, array(), 'variation', 10, '', 'OWN-1_var_07' );
		WcProductStorage::add( 13, array(), 'variation', 10 );
		WcProductStorage::add( 20, array(), 'simple', 0, 'Other', 'OWN-1_var_08' );
		$this->sku_plugin();
		$proof = new GuardedProduct( 3, 10, 7 );

		self::assertFalse( $this->writer()->fill_skus( $proof, 1 ) );
		self::assertTrue( $this->writer()->fill_skus( $proof, 1 ) );
		self::assertSame( array( 11 => 'OWN-1_var_09', 12 => 'OWN-1_var_07', 13 => 'OWN-1_var_10' ), array_combine( array( 11, 12, 13 ), self::variation_skus() ), 'An SKU is never changed, and one another product has is passed over.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( 'OWN-1', WcProductStorage::$products[10]['sku'] ?? null );
	}

	/**
	 * Easy Auto SKU Generator for WooCommerce with the shop's settings; every random digit is 1.
	 */
	private function sku_plugin(): void {
		$options = array(
			'skuautoffxf_auto_prefix'         => 'CCM',
			'skuautoffxf_auto_number'         => '5',
			'skuautoffxf_auto_ID'             => 'yes',
			'skuautoffxf_letters_and_numbers' => 'ffxf_numbers',
			'skuautoffxf_variation_settings'  => 'yes',
			'skuautoffxf_variation_separator' => '_var_',
		);
		Functions\when( 'skuautoffxf_all_settings' )->justReturn( array() );
		Functions\when( 'get_option' )->alias( static fn( string $name, mixed $fallback = false ): mixed => $options[ $name ] ?? $fallback );
		Functions\when( 'wp_rand' )->justReturn( 0 );
		Functions\when( 'get_posts' )->justReturn( array() );
		Functions\when( 'wc_get_product_id_by_sku' )->alias( static fn( string $sku ): int => (int) array_search( $sku, array_map( static fn( array $row ): string => $row['sku'], WcProductStorage::$products ), true ) );
	}

	/**
	 * The variations' SKUs, by id.
	 *
	 * @return list<string>
	 */
	private static function variation_skus(): array {
		return array_values( array_map( static fn( array $row ): string => $row['sku'], array_filter( WcProductStorage::$products, static fn( array $row ): bool => 'variation' === $row['type'] ) ) );
	}

	/**
	 * The store's weight unit and WooCommerce's conversion and formatting.
	 *
	 * @param string $unit The weight unit.
	 */
	private function weight_stubs( string $unit ): void {
		Functions\when( 'get_option' )->alias(
			static function ( string $name, mixed $fallback = false ) use ( $unit ): mixed {
				return 'woocommerce_weight_unit' === $name ? $unit : $fallback;
			}
		);
		// As wc_get_weight(): to kg first, then to the unit.
		Functions\when( 'wc_get_weight' )->alias(
			static function ( float|int $weight, string $to, string $from ): float {
				$kg = 'g' === $from ? $weight * 0.001 : (float) $weight;

				return match ( $to ) {
					'g' => $kg * 1000,
					'lbs' => $kg / 0.45359237,
					'oz' => $kg / 0.02834952,
					default => $kg,
				};
			}
		);
		Functions\when( 'wc_format_decimal' )->alias( static fn( float $number, int $dp, bool $trim ): string => $trim ? rtrim( rtrim( number_format( $number, $dp, '.', '' ), '0' ), '.' ) : number_format( $number, $dp, '.', '' ) );
	}

	private function attribute_stubs(): void {
		Functions\when( 'sanitize_title' )->alias( static fn( string $title ): string => strtolower( $title ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( '__' )->returnArg();
	}

	/**
	 * A stored variation.
	 *
	 * @param int $id Id.
	 */
	private static function variation( int $id ): WC_Product {
		$product = wc_get_product( $id );

		self::assertInstanceOf( WC_Product::class, $product );

		return $product;
	}

	/**
	 * The variant product 10 shows first, as stored; null when never set.
	 */
	private static function defaults(): mixed {
		return WcProductStorage::$products[10]['default_attributes'] ?? null;
	}

	/**
	 * A writer whose guard is not used by set_prices().
	 */
	private function writer(): WooCommerceDesignerWriter {
		return new WooCommerceDesignerWriter( new RecordingDesignerGuard( null ) );
	}
}
