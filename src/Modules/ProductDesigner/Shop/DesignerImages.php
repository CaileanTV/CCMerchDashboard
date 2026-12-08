<?php
/**
 * The order of a designer product's images in the shop.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Shop;

use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Which image is the product's and in which order the gallery follows: the
 * colours in the creator's order, each with its sides in the base product's
 * order (a chosen photo first, a provider's environment photos after all
 * sides, ADR-117). A side's close-up (`_close-<side>`, the embroidery alone)
 * is never a product image: the owner's choice 2026-12-08 (phase 77); it is
 * shown in the review and the dashboard only. The image the
 * creator chose (ADR-096), `<side>:<colour>`, comes first; when a provider
 * replaced it with photos, that colour's first image does. Pure.
 */
final class DesignerImages {

	/**
	 * The product's images and each colour's first image.
	 *
	 * @param BaseProduct        $base    The base product.
	 * @param array<string>      $chosen  The chosen colour keys, in the creator's order.
	 * @param array<int|string>  $sides   The keys among the version's mockups.
	 * @param array<string, int> $media   Attachment by slot (`mockup:<key>:<colour>`).
	 * @param string|null        $primary The image the creator chose, `<key>:<colour>`, or null.
	 * @return array{images: list<int>, first: array<string, int>}
	 */
	public static function order( BaseProduct $base, array $chosen, array $sides, array $media, ?string $primary ): array {
		$chosen = array_values( $chosen );
		$colors = array_values( array_intersect( $chosen, array_column( $base->colors, 'key' ) ) );
		$order  = array_flip( array_map( static fn( BaseView $view ): string => $view->key, $base->views ) );
		$sides  = array_values( array_filter( array_map( 'strval', $sides ), static fn( string $key ): bool => ! SubmissionFiles::is_close( $key ) ) );
		// An environment photo comes after every side, in its own order.
		$rank = static fn( string $key ): int => SubmissionFiles::is_scene( $key ) ? count( $order ) + (int) substr( $key, strlen( SubmissionFiles::SCENE ) ) : ( $order[ SubmissionFiles::side_of( $key ) ] ?? -1 );

		usort( $sides, static fn( string $a, string $b ): int => $rank( $a ) <=> $rank( $b ) );

		$images = array();
		$first  = array();

		foreach ( $colors as $color ) {
			foreach ( $sides as $side ) {
				$attachment = $media[ SubmissionFiles::MOCKUP . ':' . $side . ':' . $color ] ?? null;

				if ( null !== $attachment ) {
					$images[]          = $attachment;
					$first[ $color ] ??= $attachment;
				}
			}
		}

		$main = self::main( $primary, $media, $first );

		if ( null !== $main ) {
			$images = array_merge( array( $main ), array_values( array_diff( $images, array( $main ) ) ) );
		}

		return array(
			'images' => $images,
			'first'  => $first,
		);
	}

	/**
	 * Whether a choice names a mockup of the version: `<key>:<colour>` with a
	 * chosen colour, the key a used side of that colour's design, a photo, an
	 * environment photo (ADR-117), or a provider's view chosen before its
	 * photo is stored (`_view-<camera>`, step 57.22).
	 *
	 * @param mixed         $primary The choice.
	 * @param array<mixed>  $design  The version's design.
	 * @param array<string> $colors  The chosen colours.
	 */
	public static function valid( mixed $primary, array $design, array $colors ): bool {
		// The column holds 64 characters (migration 47).
		if ( ! is_string( $primary ) || strlen( $primary ) > 64 || 1 !== preg_match( '/^([a-z0-9][a-z0-9-]{0,31}|_photo-[0-9]{1,18}|_scene-[0-9]{1,3}|_view-[a-z0-9_-]{1,24}):([a-z0-9%_-]{1,32})$/', $primary, $match ) ) {
			return false;
		}

		return in_array( $match[2], $colors, true ) && ( str_starts_with( $match[1], SubmissionFiles::PHOTO ) || str_starts_with( $match[1], SubmissionFiles::VIEW ) || SubmissionFiles::is_scene( $match[1] ) || in_array( $match[1], SubmissionFiles::used_sides_of( $design, $match[2] ), true ) );
	}

	/**
	 * The attachment of the chosen image, or of its colour's first image.
	 *
	 * @param string|null        $primary The choice.
	 * @param array<string, int> $media   Attachment by slot.
	 * @param array<string, int> $first   Each colour's first image.
	 */
	private static function main( ?string $primary, array $media, array $first ): ?int {
		if ( null === $primary || ! str_contains( $primary, ':' ) ) {
			return null;
		}

		$color = substr( $primary, (int) strrpos( $primary, ':' ) + 1 );

		return $media[ SubmissionFiles::MOCKUP . ':' . $primary ] ?? $first[ $color ] ?? null;
	}
}
