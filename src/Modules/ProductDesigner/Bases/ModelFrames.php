<?php
/**
 * The part of a model side's print file each phone model prints (phase 84).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Bases;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 84 (ADR-146): a provider product whose sizes are things of their own
 * with print areas of other shapes (e.g. WOYC's Tough Cases with 74 phone
 * models) has one side per placement: a "model side". Each size is a format
 * of the side (ADR-115) with its own print size, and the side's print file
 * (the master) is as large as the largest of them. A model prints the
 * frame of the master that has its shape, by default in the middle and as
 * large as it can be ("Fill"); the creator can zoom and move the frame per
 * model. The adjustments are stored in the design part as
 * `models: { side: { size: { zoom, x, y } } }`: zoom from 1 to MAX_ZOOM and
 * the frame's centre as shares of the print area.
 */
final class ModelFrames {

	/**
	 * The furthest a creator can zoom into a model's part of the design.
	 */
	public const MAX_ZOOM = 2.0;

	/**
	 * The most models a side's adjustments name.
	 */
	public const MAX_MODELS = BaseProduct::MAX_SIZES;

	/**
	 * The sources whose sides of formats are model sides.
	 */
	public const SOURCES = array( 'printify', 'podbase' );

	/**
	 * Whether a side is a model side: the provider's sides of sizes with
	 * print areas of other shapes (Printify, phase 84; Podbase, step 85.3).
	 *
	 * @param BaseView $view   Side.
	 * @param string   $source The base product's source.
	 */
	public static function is_model_side( BaseView $view, string $source ): bool {
		return in_array( $source, self::SOURCES, true ) && array() !== $view->formats && '' === $view->thread_pack;
	}

	/**
	 * The model sides of a base product by key.
	 *
	 * @param BaseProduct $base   Base product.
	 * @param string      $source Its source.
	 * @return array<string, BaseView>
	 */
	public static function sides( BaseProduct $base, string $source ): array {
		$sides = array();

		foreach ( $base->views as $view ) {
			if ( self::is_model_side( $view, $source ) ) {
				$sides[ $view->key ] = $view;
			}
		}

		return $sides;
	}

	/**
	 * The frame a model prints, as shares of the side's print area.
	 *
	 * @param BaseView                                    $view   Side.
	 * @param string                                      $size   The model.
	 * @param array{zoom: float, x: float, y: float}|null $adjust The creator's adjustment; null for "Fill".
	 * @return array{x: float, y: float, width: float, height: float}
	 */
	public static function frame( BaseView $view, string $size, ?array $adjust = null ): array {
		[ $across, $down ] = $view->kept( $size );

		$zoom   = null === $adjust ? 1.0 : min( self::MAX_ZOOM, max( 1.0, $adjust['zoom'] ) );
		$width  = $across / $zoom;
		$height = $down / $zoom;
		$x      = null === $adjust ? 0.5 : $adjust['x'];
		$y      = null === $adjust ? 0.5 : $adjust['y'];

		return array(
			'x'      => round( min( max( $x - $width / 2, 0.0 ), 1 - $width ), 5 ),
			'y'      => round( min( max( $y - $height / 2, 0.0 ), 1 - $height ), 5 ),
			'width'  => round( $width, 5 ),
			'height' => round( $height, 5 ),
		);
	}

	/**
	 * Where the provider places the master on a model's print area so the
	 * model prints its frame: the image's centre as shares of the print
	 * area and its width as a share of the print area's width.
	 *
	 * @param array{x: float, y: float, width: float, height: float} $frame Frame.
	 * @return array{x: float, y: float, scale: float}
	 */
	public static function placement( array $frame ): array {
		return array(
			'x'     => round( 0.5 + ( 0.5 - ( $frame['x'] + $frame['width'] / 2 ) ) / $frame['width'], 5 ),
			'y'     => round( 0.5 + ( 0.5 - ( $frame['y'] + $frame['height'] / 2 ) ) / $frame['height'], 5 ),
			'scale' => round( 1 / $frame['width'], 5 ),
		);
	}

	/**
	 * A design part's adjustment of a model on a side; null for "Fill".
	 *
	 * @param array<mixed> $part Design part (the shared design or a colour's).
	 * @param string       $side Side key.
	 * @param string       $size The model.
	 * @return array{zoom: float, x: float, y: float}|null
	 */
	public static function adjustment( array $part, string $side, string $size ): ?array {
		$value = $part['models'][ $side ][ $size ] ?? null;

		return is_array( $value ) ? self::adjust_of( $value ) : null;
	}

	/**
	 * A part's adjustments as stored: only the model sides' models, sound
	 * values, and none that is "Fill".
	 *
	 * @param mixed                   $value Input.
	 * @param array<string, BaseView> $sides The model sides by key.
	 * @return array<string, array<string, array{zoom: float, x: float, y: float}>>
	 */
	public static function normalize( mixed $value, array $sides ): array {
		$models = array();

		if ( ! is_array( $value ) ) {
			return $models;
		}

		foreach ( $value as $side => $sizes ) {
			$view = $sides[ (string) $side ] ?? null;

			if ( null === $view || ! is_array( $sizes ) ) {
				continue;
			}

			foreach ( $sizes as $size => $adjust ) {
				$adjust = is_array( $adjust ) ? self::adjust_of( $adjust ) : null;

				if ( null === $adjust || ! isset( $view->formats[ (string) $size ] ) || count( $models[ (string) $side ] ?? array() ) >= self::MAX_MODELS ) {
					continue;
				}

				if ( self::frame( $view, (string) $size, $adjust ) !== self::frame( $view, (string) $size ) ) {
					$models[ (string) $side ][ (string) $size ] = $adjust;
				}
			}
		}

		return $models;
	}

	/**
	 * An adjustment from input; null when it is not one.
	 *
	 * @param array<mixed> $value Input.
	 * @return array{zoom: float, x: float, y: float}|null
	 */
	private static function adjust_of( array $value ): ?array {
		$zoom = $value['zoom'] ?? null;
		$x    = $value['x'] ?? null;
		$y    = $value['y'] ?? null;

		if ( ! ( is_int( $zoom ) || is_float( $zoom ) ) || ! ( is_int( $x ) || is_float( $x ) ) || ! ( is_int( $y ) || is_float( $y ) ) ) {
			return null;
		}

		if ( ! is_finite( (float) $zoom ) || $zoom < 1 || $zoom > self::MAX_ZOOM || $x < 0 || $x > 1 || $y < 0 || $y > 1 ) {
			return null;
		}

		return array(
			'zoom' => round( (float) $zoom, 4 ),
			'x'    => round( (float) $x, 5 ),
			'y'    => round( (float) $y, 5 ),
		);
	}

	/**
	 * Each size's print size at the provider in mm, the side's print size
	 * (the largest width and the largest height) and its sizes: what an
	 * import makes a model side of.
	 *
	 * @param array<string, array{0: int, 1: int}> $pixels Each size's print area in pixels.
	 * @param int                                  $dpi    The provider's resolution.
	 * @return array{width_mm: int, height_mm: int, formats: array<string, array{width_mm: float, height_mm: float}>}
	 */
	public static function formats( array $pixels, int $dpi ): array {
		$formats = array();
		$width   = 0;
		$height  = 0;

		foreach ( $pixels as $size => [ $px_w, $px_h ] ) {
			$mm_w = round( $px_w * 25.4 / $dpi, 1 );
			$mm_h = round( $px_h * 25.4 / $dpi, 1 );

			if ( $mm_w <= 0 || $mm_h <= 0 ) {
				continue;
			}

			$formats[ (string) $size ] = array(
				'width_mm'  => $mm_w,
				'height_mm' => $mm_h,
			);
			$width                     = max( $width, (int) ceil( $mm_w ) );
			$height                    = max( $height, (int) ceil( $mm_h ) );
		}

		return array(
			'width_mm'  => $width,
			'height_mm' => $height,
			'formats'   => $formats,
		);
	}
}
