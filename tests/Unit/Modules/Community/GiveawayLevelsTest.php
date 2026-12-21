<?php
/**
 * The names of the variants a giveaway can cover up to (version 2.16.3).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\Community;

use Brain\Monkey\Functions;
use MerchBoard\Modules\Community\Giveaways\GiveawayCost;
use MerchBoard\Tests\Unit\TestCase;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

#[CoversClass( GiveawayCost::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class GiveawayLevelsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'taxonomy_exists' )->alias( static fn( string $name ): bool => 'pa_size' === $name );
		Functions\when( 'get_term_by' )->alias(
			static function ( string $field, string $value ): object {
				/**
				 * A term as WordPress gives it.
				 *
				 * @var \WP_Term $term
				 */
				$term       = Mockery::mock( 'WP_Term' );
				$term->name = '11-oz' === $value ? '11 oz' : '15 oz';

				return $term;
			}
		);
	}

	/**
	 * A variant with these attributes.
	 *
	 * @param array<string, string> $attributes Attributes.
	 */
	private static function variant( array $attributes ): object {
		$variant = Mockery::mock( 'WC_Product' );
		$variant->allows( 'get_attributes' )->andReturn( $attributes );

		return $variant;
	}

	/**
	 * The name of variants of one price.
	 *
	 * @param object[] $variants Variants.
	 */
	private static function label( array $variants ): string {
		return (string) ( new ReflectionMethod( GiveawayCost::class, 'label' ) )->invoke( null, $variants );
	}

	public function test_a_price_is_named_by_what_its_variants_share(): void {
		self::assertSame(
			'11 oz',
			self::label(
				array(
					self::variant(
						array(
							'pa_size' => '11-oz',
							'color'   => 'White',
						)
					),
					self::variant(
						array(
							'pa_size' => '11-oz',
							'color'   => 'Black',
						)
					),
				)
			)
		);
	}

	public function test_variants_sharing_nothing_are_named_by_the_first(): void {
		self::assertSame(
			'15 oz / Black',
			self::label(
				array(
					self::variant(
						array(
							'pa_size' => '15-oz',
							'color'   => 'Black',
						)
					),
					self::variant(
						array(
							'pa_size' => '11-oz',
							'color'   => 'White',
						)
					),
				)
			)
		);
	}

	public function test_a_value_for_any_is_left_out(): void {
		self::assertSame(
			'Black',
			self::label(
				array(
					self::variant(
						array(
							'pa_size' => '',
							'color'   => 'Black',
						)
					),
				)
			)
		);
	}
}
