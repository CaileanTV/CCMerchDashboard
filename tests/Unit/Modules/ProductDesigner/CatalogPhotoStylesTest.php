<?php
/**
 * The name of a Printful photo's scene and view for the administrator only (the stg test of 2.22.0).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( CatalogPhotos::class )]
final class CatalogPhotoStylesTest extends TestCase {

	public function test_the_style_is_kept_but_only_the_administrator_gets_it(): void {
		$base = new BaseProduct(
			1,
			BaseProduct::DRAFT,
			'printful',
			'Tough Case',
			'',
			19900,
			'DKK',
			null,
			array(
				array(
					'key'  => 'black',
					'name' => 'Black',
					'hex'  => '#000000',
				),
			),
			array(),
			array(),
			provider_photos: array(
				'photos' => array(
					'black' => array(
						array(
							'asset' => 7,
							'label' => '',
							'style' => '8064',
						),
						array(
							'asset' => 8,
							'label' => '',
						),
					),
				),
			)
		);

		self::assertSame(
			array(
				array(
					'id'    => 7,
					'label' => '',
				),
				array(
					'id'    => 8,
					'label' => '',
				),
			),
			CatalogPhotos::shown( $base )['colors']['black'] ?? null,
			'Creators never get the style.'
		);
		self::assertSame(
			array(
				array(
					'id'    => 7,
					'label' => '',
					'style' => '8064',
				),
				array(
					'id'    => 8,
					'label' => '',
					'style' => '',
				),
			),
			CatalogPhotos::shown( $base, true )['colors']['black'] ?? null,
			'Photos made before the change have no style.'
		);
	}
}
