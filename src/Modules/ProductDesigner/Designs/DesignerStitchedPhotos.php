<?php
/**
 * The print provider's stitched image of an embroidered side, put in by hand.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Gelato makes its stitched image of an embroidery only in its own design
 * tool, with no API (ADR-127). The administrator can put that image on a
 * pending design by hand, one per embroidered side and colour:
 *
 * - it takes the place of the side's mockup of that colour (the product's
 *   main image of the colour), scaled and cut from the middle to the
 *   mockup's size, and is marked `by: admin`;
 * - the browser's drawn close-up of that side and colour goes, so the shop
 *   never shows two looks of one embroidery;
 * - the approval copies it to the shop like any mockup.
 *
 * Only while the version is pending and no provider is making its mockups;
 * in one transaction with its audit record on the locked version. Files
 * that are no longer used are deleted after the commit.
 */
class DesignerStitchedPhotos {

	/**
	 * The field of a stored file that says who put it there.
	 */
	public const BY = 'by';

	/**
	 * Its value for the administrator's image.
	 */
	public const ADMIN = 'admin';

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository $products    Designer products.
	 * @param BaseProductRepository     $bases       Base products.
	 * @param DesignerFiles             $files       Private files.
	 * @param AuditTrail                $audit       Audit trail.
	 * @param Transaction               $transaction Transaction.
	 */
	public function __construct(
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private DesignerFiles $files,
		private AuditTrail $audit,
		private Transaction $transaction
	) {
	}

	/**
	 * The embroidered sides of a version with the colours they are shown in.
	 *
	 * @param array<string, mixed> $version Version row.
	 * @param BaseProduct|null     $base    Its base product.
	 * @return array<string, list<string>> Colour keys by side key.
	 */
	public static function slots( array $version, ?BaseProduct $base ): array {
		if ( null === $base ) {
			return array();
		}

		$design   = json_decode( (string) ( $version['design'] ?? '' ), true );
		$design   = is_array( $design ) ? $design : array();
		$colors   = json_decode( (string) ( $version['colors'] ?? '' ), true );
		$stitched = array();

		foreach ( $base->views as $view ) {
			if ( $base->stitched( $view ) ) {
				$stitched[] = $view->key;
			}
		}

		$slots = array();

		foreach ( is_array( $colors ) ? array_map( 'strval', $colors ) : array() as $color ) {
			foreach ( array_intersect( SubmissionFiles::used_sides_of( $design, $color, $base ), $stitched ) as $side ) {
				$slots[ $side ][] = $color;
			}
		}

		return $slots;
	}

	/**
	 * Whether a stored file is the administrator's image.
	 *
	 * @param array<string, mixed> $file Stored file.
	 */
	public static function by_admin( array $file ): bool {
		return self::ADMIN === ( $file[ self::BY ] ?? null );
	}

	/**
	 * Puts the administrator's image in place of a side's mockup of a colour.
	 *
	 * @param int          $version_id Pending version.
	 * @param string       $side       Embroidered side.
	 * @param string       $color      Chosen colour.
	 * @param array<mixed> $upload     Upload (one entry of $_FILES).
	 * @throws DesignerException When it may not be done or the file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function replace( int $version_id, string $side, string $color, array $upload ): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			self::refuse( DesignerException::NOT_AUTHORIZED );
		}

		$version = $this->products->version( $version_id );

		if ( null === $version || DesignerProductRepository::PENDING !== $version['status'] ) {
			self::refuse( DesignerException::NOT_PENDING );
		}

		$view = $this->view( $version, $side, $color );
		$file = $this->files->store( $upload );
		$done = false;

		try {
			$file     = $this->fit( $file, $view->mockup_size() );
			$replaced = $this->transaction->run(
				function () use ( $version_id, $side, $color, $file ): array {
					$version = $this->products->version( $version_id, true );

					if ( null === $version || DesignerProductRepository::PENDING !== $version['status'] ) {
						self::refuse( DesignerException::NOT_PENDING );
					}

					// The provider's job writes the same files; wait until it is done.
					if ( 'running' === ( $version['mockup_state'] ?? '' ) && ! $this->products->mockups_stale( $version_id, DesignerReview::STALE_MOCKUPS ) ) {
						self::refuse( DesignerException::MOCKUPS_PENDING );
					}

					$files    = SubmissionFiles::decode( is_string( $version['files'] ?? null ) ? $version['files'] : null );
					$close    = SubmissionFiles::CLOSE . $side;
					$replaced = array(
						$files['mockups'][ $side ][ $color ]['file'] ?? null,
						$files['mockups'][ $close ][ $color ]['file'] ?? null,
					);

					$files['mockups'][ $side ][ $color ] = array_merge( $file, array( self::BY => self::ADMIN ) );
					unset( $files['mockups'][ $close ][ $color ] );

					if ( array() === ( $files['mockups'][ $close ] ?? null ) ) {
						unset( $files['mockups'][ $close ] );
					}

					if ( ! $this->products->set_pending_files( $version_id, (string) wp_json_encode( $files ) ) ) {
						self::refuse( DesignerException::NOT_PENDING );
					}

					$this->audit->record(
						AuditAction::DesignerStitchedPhotoReplaced,
						(int) $version['creator_id'],
						array(
							'design_product_id' => (int) $version['design_product_id'],
							'version_id'        => $version_id,
							'side'              => $side,
							'color'             => $color,
						)
					);

					return array_values( array_filter( $replaced, 'is_string' ) );
				}
			);
			$done     = true;
		} finally {
			if ( ! $done ) {
				$this->files->delete( $file['file'] );
			}
		}

		foreach ( $replaced as $name ) {
			$this->files->delete( $name );
		}
	}

	/**
	 * The side of a version an image may go on.
	 *
	 * @param array<string, mixed> $version Version row.
	 * @param string               $side    Side key.
	 * @param string               $color   Colour key.
	 * @throws DesignerException When the side is not an embroidered side shown in that colour.
	 * @throws DatabaseException When the base product cannot be read.
	 */
	private function view( array $version, string $side, string $color ): BaseView {
		$base = $this->bases->find( (int) $version['base_id'] );

		if ( null !== $base && in_array( $color, self::slots( $version, $base )[ $side ] ?? array(), true ) ) {
			foreach ( $base->views as $view ) {
				if ( $view->key === $side ) {
					return $view;
				}
			}
		}

		self::refuse( DesignerException::SUBMISSION_FILE );
	}

	/**
	 * A stored image scaled and cut from the middle to a size, in place.
	 *
	 * @param array{file: string, mime: string, width: int, height: int, bytes: int} $file Stored file.
	 * @param array{0: int, 1: int}                                                  $size Width and height.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}
	 * @throws DesignerException When it cannot be read or written.
	 */
	private function fit( array $file, array $size ): array {
		[ $width, $height ] = $size;

		if ( $width === $file['width'] && $height === $file['height'] ) {
			return $file;
		}

		$path = $this->files->path( $file['file'] );
		$edit = null === $path ? null : wp_get_image_editor( $path );

		if ( null === $path || $width <= 0 || $height <= 0 || ! $edit instanceof \WP_Image_Editor ) {
			self::refuse( DesignerException::FILE_TYPE );
		}

		// The largest part of the image with the mockup's proportions, from its middle.
		$scale = min( $file['width'] / $width, $file['height'] / $height );
		$cut_w = max( 1, (int) round( $width * $scale ) );
		$cut_h = max( 1, (int) round( $height * $scale ) );
		$done  = $edit->crop( intdiv( $file['width'] - $cut_w, 2 ), intdiv( $file['height'] - $cut_h, 2 ), $cut_w, $cut_h, $width, $height );
		$saved = true === $done ? $edit->save( $path, $file['mime'] ) : $done;

		if ( ! is_array( $saved ) ) {
			self::refuse( DesignerException::FILE_TYPE );
		}

		clearstatcache( true, $path );

		return array_merge(
			$file,
			array(
				'width'  => $width,
				'height' => $height,
				'bytes'  => (int) filesize( $path ),
			)
		);
	}

	/**
	 * Refuses with a reason.
	 *
	 * @param string $reason DesignerException reason.
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}
}
