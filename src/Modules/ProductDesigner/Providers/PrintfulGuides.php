<?php
/**
 * Each phone model's own template from Printful (phase 86).
 *
 * @package MerchBoard
 */

declare(strict_types=1);

namespace MerchBoard\Modules\ProductDesigner\Providers;

use GdImage;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\WooCommerce\JobQueue;
use Throwable;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Step 86.2 (ADR-150): on a Printful phone case's model side, each model
 * shows Printful's own template of it over the print area: an overlay
 * without text (the edges of the case striped, the safe area dashed, the
 * camera hole grey; on a clear case a photo of the case). We draw nothing
 * ourselves (the owner's choice 2026-12-23). The template is cut to the
 * print area and kept as our own asset, so creators never see Printful's
 * address; the dashed line Printful draws out to the side is kept as a
 * place (the side and height), where the designer writes "Safe print
 * area", and a striped template is marked, where it writes "Edges of the
 * case". Guides only: never part of a print file or mockup.
 *
 * The job `merchboard_designer_printful_guides` (a lock per base product, a
 * token per job) reads the product's templates once (a catalog GET) and
 * downloads PER_RUN models' templates per round. A model takes the first
 * template of one of its variants whose print area is see-through (a photo
 * of the flat product is no overlay). Started when an import is ready, when
 * the variants change and by the administrator ("Fetch the templates
 * again"). The templates before stay shown until the job is done. The state
 * is an option per base product. Never throws.
 */
final class PrintfulGuides {

	public const HOOK = 'merchboard_designer_printful_guides';

	public const RUNNING = 'running';

	public const READY = 'ready';

	public const FAILED = 'failed';

	/**
	 * Templates downloaded per round.
	 */
	public const PER_RUN = 5;

	/**
	 * The least see-through share of a template's print area.
	 */
	private const SEE_THROUGH = 0.2;

	/**
	 * The most a see-through pixel covers: the glass of some clear cases is tinted up to a third (ADR-158).
	 */
	private const TINT = 0.4;

	/**
	 * How much of a clear case's picture is kept around its print area, as a
	 * share of the area's width: its edges and buttons (at most 11 %).
	 */
	private const AROUND = 0.14;

	/**
	 * What the white around a clear case is multiplied with, so its white and
	 * see-through edges are seen.
	 */
	private const BACKDROP = array( 203, 210, 220 );

	/**
	 * The least share of the print area the stripes of a drawn template cover.
	 */
	private const STRIPED = 0.12;

	/**
	 * The longest side of a kept template.
	 */
	private const PIXELS = 1200;

	/**
	 * Printful's file host, the only one templates are downloaded from.
	 */
	private const HOST = 'files.cdn.printful.com';

	private const OPTION = 'merchboard_printful_guides_';

	private const LOCK = 'merchboard_printful_guides_';

	private const RETRY_DELAY = 30;

	/** Seconds without a step after which a running job counts as lost. */
	private const STALE = 3600;

	/**
	 * Constructor.
	 *
	 * @param wpdb                    $wpdb   Database (the lock).
	 * @param BaseProductRepository   $bases  Base products.
	 * @param DesignerAssetRepository $assets Asset records.
	 * @param DesignerFiles           $files  Private files.
	 * @param JobQueue                $queue  Background jobs.
	 * @param Logger                  $logger Logger.
	 * @param PrintfulApi|null        $api    Printful.
	 */
	public function __construct(
		private wpdb $wpdb,
		private BaseProductRepository $bases,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private JobQueue $queue,
		private Logger $logger,
		private ?PrintfulApi $api = null
	) {
	}

	/**
	 * Fetches the templates after an import or a change of the variants;
	 * never throws.
	 *
	 * @param mixed $base_id Base product.
	 */
	public function changed( mixed $base_id ): void {
		$id = is_numeric( $base_id ) ? (int) $base_id : 0;

		try {
			$state = self::state( $id );

			if ( $id > 0 && ( self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['touched'] ?? 0 ) < time() - self::STALE ) ) {
				$this->start( $id );
			}
		} catch ( Throwable $e ) {
			$this->logger->warning(
				'The templates of a base product\'s models could not be fetched.',
				array(
					'base_id'   => $id,
					'exception' => $e::class,
				)
			);
		}
	}

	/**
	 * Starts a new job (the one before ends at its next step).
	 *
	 * @param int $id Base product.
	 * @return int The models to fetch (0: nothing started).
	 * @throws DatabaseException When it cannot be read.
	 */
	public function start( int $id ): int {
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base || null === $provider || PrintfulCatalog::SOURCE !== $provider['source'] || BaseProduct::RETIRED === $base->status || null === $this->api || ! $this->api->available() ) {
			return 0;
		}

		$entries = self::entries( $base, $provider );

		if ( array() === $entries ) {
			return 0;
		}

		$before = self::state( $id );
		$token  = random_int( 1, PHP_INT_MAX );

		self::save(
			$id,
			array(
				'state'     => self::RUNNING,
				'job'       => $token,
				'side'      => (string) array_key_first( ModelFrames::sides( $base, PrintfulCatalog::SOURCE ) ),
				'entries'   => $entries,
				'total'     => count( $entries ),
				'templates' => null,
				'guides'    => array(),
				'previous'  => self::guides_of( $before['guides'] ?? null ) + self::guides_of( $before['previous'] ?? null ),
				'missing'   => array(),
				'error'     => '',
				'touched'   => time(),
			)
		);
		$this->schedule( $id, $token, 0 );

		return count( $entries );
	}

	/**
	 * The models of a base product's first model side (Printful's phone
	 * cases have one placement), each with its variants (every colour's)
	 * and the side's placement.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Provider data.
	 * @return list<array{size: string, variants: list<int>, placement: string}>
	 */
	public static function entries( BaseProduct $base, array $provider ): array {
		$variants = is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array();
		$entries  = array();

		foreach ( array_slice( ModelFrames::sides( $base, PrintfulCatalog::SOURCE ), 0, 1 ) as $view ) {
			$placement = is_array( $provider['placements'] ?? null ) && is_string( $provider['placements'][ $view->key ] ?? null ) ? $provider['placements'][ $view->key ] : '';

			foreach ( array_keys( $view->formats ) as $size ) {
				$size = (string) $size;
				$ids  = array();

				foreach ( array_column( $base->colors, 'key' ) as $color ) {
					$variant = $variants[ $color ][ $size ] ?? null;

					if ( is_numeric( $variant ) && (int) $variant > 0 ) {
						$ids[] = (int) $variant;
					}
				}

				if ( array() !== $ids && ! isset( $entries[ $size ] ) ) {
					$entries[ $size ] = array(
						'size'      => $size,
						'variants'  => $ids,
						'placement' => $placement,
					);
				}
			}
		}

		return array_values( $entries );
	}

	/**
	 * The job: one step, under a lock per base product; never throws.
	 *
	 * @param mixed $base_id Base product.
	 * @param mixed $token   The job's token.
	 */
	public function run( mixed $base_id, mixed $token = 0 ): void {
		$id    = is_numeric( $base_id ) ? (int) $base_id : 0;
		$token = is_numeric( $token ) ? (int) $token : 0;
		$state = $id > 0 ? self::state( $id ) : array();

		if ( self::RUNNING !== ( $state['state'] ?? '' ) || (int) ( $state['job'] ?? 0 ) !== $token ) {
			return;
		}

		$wpdb     = $this->wpdb;
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK . $id, 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A named lock; never cached.

		if ( null !== $acquired && ( ! is_numeric( $acquired ) || 1 !== (int) $acquired ) ) {
			$this->schedule( $id, $token, self::RETRY_DELAY );

			return;
		}

		try {
			$this->step( $id, $token );
		} catch ( PrintfulException $e ) {
			if ( PrintfulException::RATE_LIMITED === $e->reason() ) {
				$this->schedule( $id, $token, max( self::RETRY_DELAY, $e->retry_after ) );
			} else {
				$this->fail( $id, $token, $e->reason() );
			}
		} catch ( Throwable $e ) {
			$this->logger->error(
				'The templates of a base product\'s models could not be fetched.',
				array(
					'base_id'   => $id,
					'exception' => $e::class,
				)
			);
			$this->fail( $id, $token, 'error' );
		} finally {
			if ( null !== $acquired ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the named lock.
			}
		}
	}

	/**
	 * Each model's template as creators see it: the asset, where the
	 * dashed line out to the side is (null without one) and whether the
	 * edges are striped. The job's new ones, else those before.
	 *
	 * @param BaseProduct $base Base product.
	 * @param string      $side A side's key: only the templates of the side they were fetched for; '' for any.
	 * @return array<string, array{asset: int, line: array{side: string, y: float, length: float}|null, edges: bool, box?: array{x: float, y: float, width: float, height: float}}>
	 */
	public static function shown( BaseProduct $base, string $side = '' ): array {
		$state = null === $base->id ? array() : self::state( $base->id );

		if ( '' !== $side && is_string( $state['side'] ?? null ) && '' !== $state['side'] && $side !== $state['side'] ) {
			return array();
		}

		return self::guides_of( $state['guides'] ?? null ) + self::guides_of( $state['previous'] ?? null );
	}

	/**
	 * Every asset of the templates (they go with the base product).
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<int>
	 */
	public static function assets( BaseProduct $base ): array {
		$state = null === $base->id ? array() : self::state( $base->id );

		return array_values( array_unique( array_merge( array_column( self::guides_of( $state['guides'] ?? null ), 'asset' ), array_column( self::guides_of( $state['previous'] ?? null ), 'asset' ) ) ) );
	}

	/**
	 * How far the job got: the state, models done, of how many, the models
	 * without a template and why it failed; null before any job.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{state: string, done: int, total: int, missing: list<string>, error: string}|null
	 */
	public static function summary( BaseProduct $base ): ?array {
		$state = null === $base->id ? array() : self::state( $base->id );

		if ( array() === $state ) {
			return null;
		}

		$missing = array_values( array_filter( is_array( $state['missing'] ?? null ) ? $state['missing'] : array(), 'is_string' ) );

		return array(
			'state'   => is_string( $state['state'] ?? null ) ? $state['state'] : '',
			'done'    => count( self::guides_of( $state['guides'] ?? null ) ) + count( $missing ),
			'total'   => (int) ( $state['total'] ?? 0 ),
			'missing' => $missing,
			'error'   => is_string( $state['error'] ?? null ) ? $state['error'] : '',
		);
	}

	/**
	 * Forgets the state of a deleted base product (its assets go with it).
	 *
	 * @param int $id Base product.
	 */
	public static function remove( int $id ): void {
		delete_option( self::OPTION . $id );
	}

	/**
	 * Deletes every base product's state (on uninstall; the files go with the uploads folder).
	 *
	 * @param wpdb $wpdb WordPress database object.
	 */
	public static function remove_all( wpdb $wpdb ): void {
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( self::OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One option per base product; read once on uninstall.

		foreach ( $names as $name ) {
			delete_option( (string) $name );
		}
	}

	/**
	 * A template cut to its print area as a PNG, with the dashed line out
	 * to the side and whether its edges are striped; null when it is no
	 * overlay (its print area is not see-through) or the area does not fit.
	 * A clear case's overlay (`overlay`) is kept with the whole case instead,
	 * and `box` is where it lies, as shares of the print area.
	 *
	 * @param GdImage      $image The template.
	 * @param array<mixed> $row   Its row (`template_width`, `print_area_*`).
	 * @return array{png: string, line: array{side: string, y: float, length: float}|null, edges: bool, box?: array{x: float, y: float, width: float, height: float}}|null
	 */
	public static function guide( GdImage $image, array $row ): ?array {
		if ( ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
		}

		$template = is_numeric( $row['template_width'] ?? null ) ? (float) $row['template_width'] : 0.0;
		$scale    = $template > 0 ? imagesx( $image ) / $template : 0.0;
		$x        = (int) round( (float) ( $row['print_area_left'] ?? 0 ) * $scale );
		$y        = (int) round( (float) ( $row['print_area_top'] ?? 0 ) * $scale );
		$width    = (int) round( (float) ( $row['print_area_width'] ?? 0 ) * $scale );
		$height   = (int) round( (float) ( $row['print_area_height'] ?? 0 ) * $scale );

		if ( $width < 20 || $height < 20 || $x < 0 || $y < 0 || $x + $width > imagesx( $image ) || $y + $height > imagesy( $image ) ) {
			return null;
		}

		$seen    = 0;
		$clear   = 0;
		$striped = 0;

		for ( $py = $y; $py < $y + $height; $py += 2 ) {
			for ( $px = $x; $px < $x + $width; $px += 2 ) {
				[ $cover, $light ] = self::pixel( $image, $px, $py );
				$shown             = $cover * $light + ( 1 - $cover ) * 255;
				++$seen;

				if ( $cover < self::TINT ) {
					++$clear;
				}

				if ( $cover >= 0.15 && $shown >= 165 && $shown <= 205 ) {
					// The stripes' light grey on white; the camera's darker grey is not counted.
					++$striped;
				}
			}
		}

		if ( $clear < self::SEE_THROUGH * $seen ) {
			return null;
		}

		if ( true === ( $row['overlay'] ?? false ) ) {
			return self::whole_case(
				$image,
				(float) ( $row['print_area_left'] ?? 0 ) * $scale,
				(float) ( $row['print_area_top'] ?? 0 ) * $scale,
				(float) ( $row['print_area_width'] ?? 0 ) * $scale,
				(float) ( $row['print_area_height'] ?? 0 ) * $scale
			);
		}

		$png = self::cut( $image, $x, $y, $width, $height );

		return null === $png ? null : array(
			'png'   => $png,
			'line'  => self::line( $image, $x, $y, $width, $height ),
			'edges' => $striped >= self::STRIPED * $seen,
		);
	}

	/**
	 * The dashed line Printful draws from the safe area out to one side of
	 * the print area: the row with the most dark dashes outside it, as the
	 * side, its height (a share of the print area) and how far it reaches
	 * out (a share of the print area's width). Null without one (a photo's
	 * edge is no dashed line).
	 *
	 * @param GdImage $image  The template.
	 * @param int     $x      Print area left.
	 * @param int     $y      Print area top.
	 * @param int     $width  Print area width.
	 * @param int     $height Print area height.
	 * @return array{side: string, y: float, length: float}|null
	 */
	private static function line( GdImage $image, int $x, int $y, int $width, int $height ): ?array {
		$best = null;

		foreach ( array( 'right', 'left' ) as $side ) {
			$from = 'right' === $side ? $x + $width + 2 : $x - 3;
			$to   = 'right' === $side ? imagesx( $image ) - 1 : 0;
			$step = 'right' === $side ? 1 : -1;

			if ( ( $to - $from ) * $step < 8 ) {
				continue;
			}

			for ( $py = $y; $py < $y + $height; $py++ ) {
				$dark   = 0;
				$dashes = 0;
				$far    = 0;
				$was    = false;

				for ( $px = $from; ( $to - $px ) * $step >= 0; $px += $step ) {
					[ $cover, $light ] = self::pixel( $image, $px, $py );
					$is                = $cover * $light + ( 1 - $cover ) * 255 < 200;

					if ( $is ) {
						++$dark;
						$far = abs( $px - $from ) + 2;
					}

					$dashes += $is && ! $was ? 1 : 0;
					$was     = $is;
				}

				if ( $dashes >= 4 && $far >= 0.08 * $width && ( null === $best || $dark > $best['dark'] ) ) {
					$best = array(
						'dark'   => $dark,
						'side'   => $side,
						'y'      => round( ( $py - $y + 0.5 ) / $height, 4 ),
						'length' => round( $far / $width, 4 ),
					);
				}
			}
		}

		return null === $best ? null : array(
			'side'   => $best['side'],
			'y'      => $best['y'],
			'length' => min( 1.0, $best['length'] ),
		);
	}

	/**
	 * A pixel's cover (0 see-through, 1 solid) and lightness (0–255).
	 *
	 * @param GdImage $image Image.
	 * @param int     $x     Left.
	 * @param int     $y     Top.
	 * @return array{0: float, 1: float}
	 */
	private static function pixel( GdImage $image, int $x, int $y ): array {
		$pixel = imagecolorat( $image, $x, $y );

		return array(
			1 - ( ( $pixel >> 24 ) & 127 ) / 127,
			( ( ( $pixel >> 16 ) & 255 ) + ( ( $pixel >> 8 ) & 255 ) + ( $pixel & 255 ) ) / 3,
		);
	}

	/**
	 * A clear case's overlay with the whole case around the print area. The
	 * white around the case is greyed, so the edges are seen; it covers the
	 * corners of the print area outside the case as Printful's does.
	 *
	 * @param GdImage $image  The overlay.
	 * @param float   $x      Print area left.
	 * @param float   $y      Print area top.
	 * @param float   $width  Print area width.
	 * @param float   $height Print area height.
	 * @return array{png: string, line: null, edges: false, box: array{x: float, y: float, width: float, height: float}}|null
	 */
	private static function whole_case( GdImage $image, float $x, float $y, float $width, float $height ): ?array {
		$room   = self::AROUND * $width;
		$left   = (int) floor( round( $x - $room, 3 ) );
		$top    = (int) floor( round( $y - $room, 3 ) );
		$out_w  = max( 1, (int) ceil( round( $x + $width + $room, 3 ) ) - $left );
		$out_h  = max( 1, (int) ceil( round( $y + $height + $room, 3 ) ) - $top );
		$canvas = imagecreatetruecolor( $out_w, $out_h );

		if ( false === $canvas ) {
			return null;
		}

		imagealphablending( $canvas, false );
		imagesavealpha( $canvas, true );
		imagefill( $canvas, 0, 0, 0xFFFFFF );

		// Some cases stand so near the picture's edge that the room reaches outside it: that stays white.
		$from_x = max( 0, $left );
		$from_y = max( 0, $top );
		imagecopy( $canvas, $image, $from_x - $left, $from_y - $top, $from_x, $from_y, min( imagesx( $image ), $left + $out_w ) - $from_x, min( imagesy( $image ), $top + $out_h ) - $from_y );
		self::grey_around( $canvas, (int) ceil( $y + $height + 0.02 * $width ) - $top );
		ob_start();
		imagepng( $canvas );

		$png = (string) ob_get_clean();

		return '' === $png ? null : array(
			'png'   => $png,
			'line'  => null,
			'edges' => false,
			'box'   => array(
				'x'      => ( $left - $x ) / $width,
				'y'      => ( $top - $y ) / $height,
				'width'  => $out_w / $width,
				'height' => $out_h / $height,
			),
		);
	}

	/**
	 * Greys the white around a case, from the picture's edges in to the
	 * case; under it the soft shadow too.
	 *
	 * @param GdImage $canvas The picture.
	 * @param int     $under  The row the shadow starts at.
	 */
	private static function grey_around( GdImage $canvas, int $under ): void {
		$width  = imagesx( $canvas );
		$height = imagesy( $canvas );
		$seen   = str_repeat( '0', $width * $height );
		$queue  = array();

		for ( $x = 0; $x < $width; $x++ ) {
			array_push( $queue, $x, ( $height - 1 ) * $width + $x );
		}

		for ( $y = 0; $y < $height; $y++ ) {
			array_push( $queue, $y * $width, $y * $width + $width - 1 );
		}

		while ( array() !== $queue ) {
			$at = array_pop( $queue );

			if ( '1' === $seen[ $at ] ) {
				continue;
			}

			$seen[ $at ] = '1';
			$x           = $at % $width;
			$y           = intdiv( $at, $width );
			$pixel       = imagecolorat( $canvas, $x, $y );
			$rgb         = array( ( $pixel >> 16 ) & 255, ( $pixel >> 8 ) & 255, $pixel & 255 );

			if ( ( ( $pixel >> 24 ) & 127 ) > 10 || min( $rgb ) < ( $y > $under ? 190 : 252 ) ) {
				continue;
			}

			imagesetpixel( $canvas, $x, $y, ( intdiv( $rgb[0] * self::BACKDROP[0], 255 ) << 16 ) | ( intdiv( $rgb[1] * self::BACKDROP[1], 255 ) << 8 ) | intdiv( $rgb[2] * self::BACKDROP[2], 255 ) );

			foreach ( array( $x > 0 ? $at - 1 : -1, $x < $width - 1 ? $at + 1 : -1, $at - $width, $at + $width ) as $next ) {
				if ( $next >= 0 && $next < $width * $height && '0' === $seen[ $next ] ) {
					$queue[] = $next;
				}
			}
		}
	}

	/**
	 * The print area as a PNG with its see-through parts, at most PIXELS high.
	 *
	 * @param GdImage $image  The template.
	 * @param int     $x      Left.
	 * @param int     $y      Top.
	 * @param int     $width  Width.
	 * @param int     $height Height.
	 */
	private static function cut( GdImage $image, int $x, int $y, int $width, int $height ): ?string {
		$factor = min( 1, self::PIXELS / max( $width, $height ) );
		$out_w  = max( 1, (int) round( $width * $factor ) );
		$out_h  = max( 1, (int) round( $height * $factor ) );
		$canvas = imagecreatetruecolor( $out_w, $out_h );

		if ( false === $canvas ) {
			return null;
		}

		imagealphablending( $canvas, false );
		imagesavealpha( $canvas, true );
		imagefill( $canvas, 0, 0, (int) imagecolorallocatealpha( $canvas, 0, 0, 0, 127 ) );
		imagecopyresampled( $canvas, $image, 0, 0, $x, $y, $out_w, $out_h, $width, $height );
		ob_start();
		imagepng( $canvas );

		$png = (string) ob_get_clean();

		return '' === $png ? null : $png;
	}

	/**
	 * One step: the product's templates, or a few models' templates.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @throws Throwable When Printful refuses or fails, or a template cannot be read or stored.
	 */
	private function step( int $id, int $token ): void {
		$state    = self::state( $id );
		$base     = $this->bases->find( $id );
		$provider = null === $base ? null : $this->bases->provider( $id );

		if ( null === $base || null === $provider || PrintfulCatalog::SOURCE !== $provider['source'] ) {
			$this->fail( $id, $token, 'unknown' );

			return;
		}

		if ( ! is_array( $state['templates'] ?? null ) ) {
			$state['templates'] = self::templates( $this->api()->mockup_templates( (int) $provider['ref'], PrintfulCatalog::REGION ) );
			$this->touch( $id, $state, $token, 0 );

			return;
		}

		$entries = is_array( $state['entries'] ?? null ) ? array_values( $state['entries'] ) : array();
		$guides  = self::guides_of( $state['guides'] ?? null );
		$missing = array_values( array_filter( is_array( $state['missing'] ?? null ) ? $state['missing'] : array(), 'is_string' ) );
		$made    = array();

		try {
			foreach ( array_splice( $entries, 0, self::PER_RUN ) as $entry ) {
				$size  = is_array( $entry ) ? (string) ( $entry['size'] ?? '' ) : '';
				$guide = '' === $size ? null : $this->fetch( $base, $state['templates'], array_map( 'intval', is_array( $entry['variants'] ?? null ) ? $entry['variants'] : array() ), (string) ( $entry['placement'] ?? '' ) );

				if ( null === $guide ) {
					$missing[] = $size;
					continue;
				}

				$made[]          = $guide['asset'];
				$guides[ $size ] = $guide;
			}
		} catch ( Throwable $e ) {
			$this->forget( $made );

			throw $e;
		}

		$state['entries'] = $entries;
		$state['guides']  = $guides;
		$state['missing'] = $missing;

		if ( array() === $entries ) {
			$this->finish( $id, $token, $state );

			return;
		}

		$this->touch( $id, $state, $token, 0 );
	}

	/**
	 * A model's template: the first one of its variants (on the side's
	 * placement) that is an overlay. A template Printful refuses to send is
	 * passed over, so one missing file never stops the other models.
	 *
	 * @param BaseProduct  $base      Base product.
	 * @param array<mixed> $templates The product's templates.
	 * @param int[]        $variants  The model's variants.
	 * @param string       $placement The side's placement; '' for any.
	 * @return array{asset: int, line: array{side: string, y: float, length: float}|null, edges: bool, box?: array{x: float, y: float, width: float, height: float}}|null
	 * @throws PrintfulException When Printful is not set up, refuses the key or asks to wait.
	 * @throws DesignerException When it cannot be stored (also DatabaseException).
	 */
	private function fetch( BaseProduct $base, array $templates, array $variants, string $placement = '' ): ?array {
		foreach ( $templates as $row ) {
			if ( ! is_array( $row ) || array() === array_intersect( $variants, is_array( $row['ids'] ?? null ) ? $row['ids'] : array() ) || ( '' !== $placement && '' !== ( $row['placement'] ?? '' ) && $placement !== $row['placement'] ) ) {
				continue;
			}

			try {
				$bytes = $this->api()->download( (string) $row['url'] );
			} catch ( PrintfulException $e ) {
				if ( in_array( $e->reason(), array( PrintfulException::RATE_LIMITED, PrintfulException::NOT_CONFIGURED, PrintfulException::UNAUTHORIZED ), true ) ) {
					throw $e;
				}

				continue;
			}

			$image = function_exists( 'imagecreatefromstring' ) ? @imagecreatefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A provider's image; failure is checked.
			$guide = false === $image ? null : self::guide( $image, $row );

			if ( null === $guide ) {
				continue;
			}

			$path = DesignerFiles::temporary_path( 'merchboard-guide' );

			if ( false === file_put_contents( $path, $guide['png'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the template.
				throw new DesignerException( DesignerException::FILE_MISSING );
			}

			try {
				$file = $this->files->store(
					array(
						'name'     => 'guide.png',
						'tmp_name' => $path,
						'error'    => UPLOAD_ERR_OK,
						'size'     => strlen( $guide['png'] ),
					),
					true
				);
			} finally {
				if ( is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}

			$asset = 0;

			try {
				$asset = $this->assets->insert( DesignerAssetRepository::LAYER, $base->name . ' – model template', $file );
			} finally {
				if ( 0 === $asset ) {
					$this->files->delete( $file['file'] );
				}
			}

			return array(
				'asset' => $asset,
				'line'  => $guide['line'],
				'edges' => $guide['edges'],
			) + ( isset( $guide['box'] ) ? array( 'box' => $guide['box'] ) : array() );
		}

		return null;
	}

	/**
	 * The templates as kept: the variants, the picture's address (only
	 * Printful's file host, https) and the print area. A product with no
	 * templates of its own (a clear case) has the overlays of its phones.
	 *
	 * @param array<mixed> $rows Printful's templates.
	 * @return list<array{ids: list<int>, url: string, placement: string, template_width: int, print_area_left: int, print_area_top: int, print_area_width: int, print_area_height: int, overlay: bool}>
	 */
	public static function templates( array $rows ): array {
		$kept = array();
		$own  = array() !== array_filter( $rows, static fn( mixed $row ): bool => is_array( $row ) && 'template' === ( $row['role'] ?? 'template' ) );

		foreach ( $rows as $row ) {
			$url = is_array( $row ) && is_string( $row['image_url'] ?? null ) ? str_replace( ' ', '%20', $row['image_url'] ) : '';

			if ( '' === $url || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || self::HOST !== wp_parse_url( $url, PHP_URL_HOST ) || ! ( 'template' === ( $row['role'] ?? 'template' ) || ( ! $own && PrintfulCatalog::overlay( $row ) ) ) || ! is_array( $row['catalog_variant_ids'] ?? null ) ) {
				continue;
			}

			$kept[] = array(
				'ids'               => array_values( array_map( 'intval', $row['catalog_variant_ids'] ) ),
				'url'               => $url,
				'placement'         => is_string( $row['placement'] ?? null ) ? $row['placement'] : '',
				'template_width'    => (int) ( $row['template_width'] ?? 0 ),
				'print_area_left'   => (int) ( $row['print_area_left'] ?? 0 ),
				'print_area_top'    => (int) ( $row['print_area_top'] ?? 0 ),
				'print_area_width'  => (int) ( $row['print_area_width'] ?? 0 ),
				'print_area_height' => (int) ( $row['print_area_height'] ?? 0 ),
				'overlay'           => ! $own,
			);
		}

		return $kept;
	}

	/**
	 * Ends a job: the templates before that were not made again go.
	 *
	 * @param int                  $id    Base product.
	 * @param int                  $token The job's token.
	 * @param array<string, mixed> $state State.
	 */
	private function finish( int $id, int $token, array $state ): void {
		$stored = self::state( $id );

		if ( (int) ( $stored['job'] ?? 0 ) !== $token ) {
			// Started again meanwhile: what the new job shows as before stays.
			$this->forget( array_diff( array_column( self::guides_of( $state['guides'] ?? null ), 'asset' ), array_column( self::guides_of( $stored['guides'] ?? null ), 'asset' ), array_column( self::guides_of( $stored['previous'] ?? null ), 'asset' ) ) );

			return;
		}

		$guides   = self::guides_of( $state['guides'] ?? null );
		$previous = self::guides_of( $state['previous'] ?? null );

		$state['state']     = array() === $guides ? self::FAILED : self::READY;
		$state['error']     = array() === $guides ? 'no_templates' : '';
		$state['previous']  = array();
		$state['templates'] = null;
		$state['touched']   = time();
		self::save( $id, $state );

		$this->forget( array_diff( array_column( $previous, 'asset' ), array_column( $guides, 'asset' ) ) );
	}

	/**
	 * Ends a job that failed: the templates before and those it made stay shown.
	 *
	 * @param int    $id     Base product.
	 * @param int    $token  The job's token.
	 * @param string $reason Why.
	 */
	private function fail( int $id, int $token, string $reason ): void {
		$state = self::state( $id );

		if ( (int) ( $state['job'] ?? 0 ) !== $token ) {
			return;
		}

		$state['state']     = self::FAILED;
		$state['error']     = mb_substr( $reason, 0, 60 );
		$state['templates'] = null;
		$state['touched']   = time();
		self::save( $id, $state );

		$this->logger->warning(
			'Printful\'s templates of a base product\'s models could not be fetched.',
			array(
				'base_id' => $id,
				'reason'  => $reason,
			)
		);
	}

	/**
	 * Stores the state and queues the next step, unless another job started meanwhile.
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $state State.
	 * @param int                  $token The job's token.
	 * @param int                  $delay Seconds.
	 */
	private function touch( int $id, array $state, int $token, int $delay ): void {
		$stored = self::state( $id );

		if ( (int) ( $stored['job'] ?? 0 ) !== $token ) {
			// Started again meanwhile: what this step made goes.
			$this->forget( array_diff( array_column( self::guides_of( $state['guides'] ?? null ), 'asset' ), array_column( self::guides_of( $stored['guides'] ?? null ), 'asset' ), array_column( self::guides_of( $stored['previous'] ?? null ), 'asset' ) ) );

			return;
		}

		$state['touched'] = time();
		self::save( $id, $state );
		$this->schedule( $id, $token, $delay );
	}

	/**
	 * Deletes templates' assets and files.
	 *
	 * @param array<int|string, int> $ids Asset ids.
	 */
	private function forget( array $ids ): void {
		foreach ( $ids as $asset_id ) {
			try {
				$asset = $this->assets->find( $asset_id );

				if ( null !== $asset && DesignerAssetRepository::LAYER === $asset['kind'] ) {
					$this->assets->delete( $asset['id'] );
					$this->files->delete( $asset['file'] );
				}
			} catch ( DatabaseException ) {
				continue;
			}
		}
	}

	/**
	 * Printful.
	 *
	 * @throws PrintfulException When it is not set up.
	 */
	private function api(): PrintfulApi {
		if ( null === $this->api ) {
			throw new PrintfulException( PrintfulException::NOT_CONFIGURED );
		}

		return $this->api;
	}

	/**
	 * Queues the next step.
	 *
	 * @param int $id    Base product.
	 * @param int $token The job's token.
	 * @param int $delay Seconds.
	 */
	private function schedule( int $id, int $token, int $delay ): void {
		if ( ! $this->queue->enqueue( self::HOOK, array( $id, $token ), $delay ) ) {
			$this->logger->warning( 'The templates of a base product\'s models could not be queued.', array( 'base_id' => $id ) );
		}
	}

	/**
	 * A base product's state.
	 *
	 * @param int $id Base product.
	 * @return array<string, mixed>
	 */
	private static function state( int $id ): array {
		$state = get_option( self::OPTION . $id, array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Stores a base product's state.
	 *
	 * @param int                  $id    Base product.
	 * @param array<string, mixed> $state State.
	 */
	private static function save( int $id, array $state ): void {
		update_option( self::OPTION . $id, $state, false );
	}

	/**
	 * Stored templates by size, the unsound ones left out.
	 *
	 * @param mixed $value Stored map.
	 * @return array<string, array{asset: int, line: array{side: string, y: float, length: float}|null, edges: bool, box?: array{x: float, y: float, width: float, height: float}}>
	 */
	private static function guides_of( mixed $value ): array {
		$guides = array();

		foreach ( is_array( $value ) ? $value : array() as $size => $guide ) {
			if ( ! is_array( $guide ) || ! is_int( $guide['asset'] ?? null ) || $guide['asset'] < 1 ) {
				continue;
			}

			$line = $guide['line'] ?? null;

			$guides[ (string) $size ] = array(
				'asset' => $guide['asset'],
				'line'  => is_array( $line ) && in_array( $line['side'] ?? null, array( 'left', 'right' ), true ) && is_numeric( $line['y'] ?? null ) && is_numeric( $line['length'] ?? null ) ? array(
					'side'   => (string) $line['side'],
					'y'      => max( 0.0, min( 1.0, (float) $line['y'] ) ),
					'length' => max( 0.0, min( 1.0, (float) $line['length'] ) ),
				) : null,
				'edges' => true === ( $guide['edges'] ?? false ),
			);

			$box = $guide['box'] ?? null;

			// ADR-158: a clear case's picture reaches outside the print area.
			if ( is_array( $box ) && is_numeric( $box['x'] ?? null ) && is_numeric( $box['y'] ?? null ) && is_numeric( $box['width'] ?? null ) && is_numeric( $box['height'] ?? null ) && $box['width'] > 0 && $box['height'] > 0 ) {
				$guides[ (string) $size ]['box'] = array_map( 'floatval', array_intersect_key( $box, array_flip( array( 'x', 'y', 'width', 'height' ) ) ) );
			}
		}

		return $guides;
	}
}
