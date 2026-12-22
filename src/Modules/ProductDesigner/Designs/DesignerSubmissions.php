<?php
/**
 * Submitting a design for approval.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Designs;

use InvalidArgumentException;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\DesignerPrices;
use MerchBoard\Modules\ProductDesigner\Fees\DesignerFees;
use MerchBoard\Modules\ProductDesigner\Files\Clipart;
use MerchBoard\Modules\ProductDesigner\Files\ClipartRules;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use OverflowException;

defined( 'ABSPATH' ) || exit;

/**
 * The creator's submission (step 30.9, ADR-080 pkt. 3 and 5), for the
 * creator CreatorContext resolved (ADR-007); during "view as creator" the
 * administrator sends in the creator's name (phase 64; the audit trail
 * names the administrator).
 *
 * 1. attach(): the creator's browser renders the files of the saved draft and
 *    sends them one by one: a transparent PNG per used side in the side's
 *    exact print size and a mockup (PNG, JPG or WebP) per used side and
 *    chosen colour in the template's exact size (SubmissionFiles). A file of
 *    an earlier state of the draft is replaced.
 * 2. submit(): the draft waits for approval (`pending`) when its base product
 *    is active and unchanged, its design shows something, its cliparts are
 *    as a save stores them (ADR-121 pkt. 11) and its files are complete.
 *    The price is computed again from the base price now. At most
 *    one version per product waits (`pending_key`). The administrator gets
 *    "new product" or "change" (when a version is in the shop) and the
 *    creator a receipt, after the commit.
 * 3. withdraw(): the waiting version is withdrawn and continued as a new
 *    draft with the same content and files.
 * 4. change() (step 30.10): a live product gets a new draft with the live
 *    version's content; the shop keeps the live version until the change
 *    is approved and applied.
 */
class DesignerSubmissions {

	/**
	 * Constructor.
	 *
	 * @param DesignerProductRepository    $products    Designer products.
	 * @param BaseProductRepository        $bases       Base products.
	 * @param DesignerFiles                $files       Files.
	 * @param AuditTrail                   $audit       Audit trail.
	 * @param Transaction                  $transaction Transaction.
	 * @param int                          $decimals    Store price decimals.
	 * @param DesignerFees|null            $fees        The digitization fee (ADR-086).
	 * @param DesignerAssetRepository|null $assets      The cliparts checked at submission (ADR-121).
	 */
	public function __construct(
		private DesignerProductRepository $products,
		private BaseProductRepository $bases,
		private DesignerFiles $files,
		private AuditTrail $audit,
		private Transaction $transaction,
		private int $decimals,
		private ?DesignerFees $fees = null,
		private ?DesignerAssetRepository $assets = null
	) {
	}

	/**
	 * A clipart by asset, or null for any other asset. Only the administrator's
	 * cliparts are checked at submission: uploads are as before.
	 *
	 * @param int $asset_id Asset.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function clipart( int $asset_id ): ?Clipart {
		$asset = $this->assets?->find( $asset_id );

		return null === $asset || ! ClipartRules::is_clipart( $asset ) ? null : $this->assets->find_clipart( $asset_id );
	}

	/**
	 * Whether a print file keeps to the side's embroidery pack. A printed
	 * side has none and is not looked at.
	 *
	 * @param BaseView $view The side.
	 * @param string   $name The stored file.
	 */
	private function keeps_to_pack( BaseView $view, string $name ): bool {
		$pack = '' === $view->thread_pack ? null : ThreadPacks::find( $view->thread_pack );
		$path = null === $pack ? null : $this->files->path( $name );

		return null === $pack || null === $path || ThreadPacks::check( $path, $pack );
	}

	/**
	 * Stores one file of the draft's submission.
	 *
	 * @param Creator              $creator The creator.
	 * @param int                  $product Designer product.
	 * @param string               $slot    `print:<side>`, `mockup:<side>:<colour>` or `model:<n>:<colour>` (step 85.5).
	 * @param array<string, mixed> $upload  The upload (`$_FILES` entry); not used with $same.
	 * @param string               $same    Phase 78: the mockup slot of a colour that looks the same on the side, whose file is copied instead of an upload; '' for an upload.
	 * @throws DesignerException When the product, slot or file is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function attach( Creator $creator, int $product, string $slot, array $upload, string $same = '' ): void {
		$row   = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );
		$parts = SubmissionFiles::slot( $slot ) ?? self::refuse( DesignerException::SUBMISSION_FILE );
		$draft = $this->products->draft( $product ) ?? self::refuse( DesignerException::DESIGN_NOT_DRAFT );
		$base  = $this->current_base( (int) $row['base_id'], $draft );
		$close = SubmissionFiles::is_close( $parts[1] );
		$model = SubmissionFiles::MODEL === $parts[0] ? $this->model_of( $base, $draft, $parts ) : null;
		$view  = $model['view'] ?? $this->used_view( $base, $draft, array( $parts[0], SubmissionFiles::side_of( $parts[1] ), $parts[2] ) );

		if ( null !== $model ) {
			// Stored under the model's size, by colour (as Printify's photos, phase 82).
			$parts = array( SubmissionFiles::MODEL, $model['size'], $parts[2] );

			if ( '' !== $same ) {
				self::refuse( DesignerException::SUBMISSION_FILE );
			}
		}

		if ( $close && ! $base->stitched( $view ) ) {
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		$size  = SubmissionFiles::PRINT === $parts[0] ? $view->print_pixels() : $view->mockup_size();
		$size  = $close ? array( SubmissionFiles::CLOSE_SIZE, SubmissionFiles::CLOSE_SIZE ) : $size;
		$sizes = null === $model ? array( $size ) : array( $model['image'] );

		// Step 85.5: a model side's main mockup is drawn from a chosen model's scene.
		if ( SubmissionFiles::MOCKUP === $parts[0] && ! $close ) {
			$sizes = array_merge( $sizes, $this->scene_sizes( $base, $view ) );
		}

		$file  = '' === $same ? $this->files->store( $upload, SubmissionFiles::PRINT === $parts[0] && ! $view->flat, SubmissionFiles::PRINT === $parts[0] ) : $this->copy_alike( $base, $draft, $parts, $same );
		$stamp = SubmissionFiles::stamp( $draft );

		if ( ! in_array( array( $file['width'], $file['height'] ), $sizes, true ) ) {
			$this->files->delete( $file['file'] );
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		if ( SubmissionFiles::PRINT === $parts[0] && ! $this->keeps_to_pack( $view, $file['file'] ) ) {
			$this->files->delete( $file['file'] );
			self::refuse( DesignerException::PRINT_THREADS );
		}

		$kept = false;

		try {
			$replaced = $this->transaction->run(
				function () use ( $product, $parts, $file, $stamp ): array {
					$locked = $this->products->draft( $product, true );

					if ( null === $locked || SubmissionFiles::stamp( $locked ) !== $stamp ) {
						throw new DesignerException( DesignerException::DESIGN_STALE );
					}

					$files    = SubmissionFiles::decode( is_string( $locked['files'] ) ? $locked['files'] : null );
					$replaced = array();

					if ( $files['stamp'] !== $stamp ) {
						$replaced = SubmissionFiles::names( is_string( $locked['files'] ) ? $locked['files'] : null );
						$files    = array(
							'stamp'   => $stamp,
							'print'   => array(),
							'designs' => array(),
							'mockups' => array(),
						);
					}

					if ( SubmissionFiles::PRINT === $parts[0] && null !== $parts[2] ) {
						// A colour design's print file (ADR-096).
						$replaced[]                                 = $files['designs'][ $parts[2] ][ $parts[1] ]['file'] ?? null;
						$files['designs'][ $parts[2] ][ $parts[1] ] = $file;
					} elseif ( SubmissionFiles::PRINT === $parts[0] ) {
						$replaced[]                  = $files['print'][ $parts[1] ]['file'] ?? null;
						$files['print'][ $parts[1] ] = $file;
					} elseif ( SubmissionFiles::MODEL === $parts[0] ) {
						$replaced[] = $files['models'][ (string) $parts[2] ][ $parts[1] ]['file'] ?? null;
						$files['models'][ (string) $parts[2] ][ $parts[1] ] = $file;
					} else {
						$replaced[] = $files['mockups'][ $parts[1] ][ (string) $parts[2] ]['file'] ?? null;
						$files['mockups'][ $parts[1] ][ (string) $parts[2] ] = $file;
					}

					$this->products->set_files( (int) $locked['id'], self::json( $files ) );

					return $replaced;
				}
			);
			$kept     = true;
		} finally {
			// A refused or failed attach leaves no file behind.
			if ( ! $kept ) {
				$this->files->delete( $file['file'] );
			}
		}

		foreach ( array_filter( $replaced, 'is_string' ) as $name ) {
			$this->files->delete( $name );
		}
	}

	/**
	 * Submits the draft for approval.
	 *
	 * @param Creator $creator The creator.
	 * @param int     $product Designer product.
	 * @throws DesignerException When it cannot be submitted.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function submit( Creator $creator, int $product ): void {
		$row = $this->products->find( $creator->id, $product ) ?? self::refuse( DesignerException::DESIGN_UNKNOWN );

		$submitted = $this->transaction->run(
			function () use ( $creator, $product, $row ): array {
				$draft = $this->products->draft( $product, true ) ?? self::refuse( DesignerException::DESIGN_NOT_DRAFT );

				if ( null !== $this->products->pending( $product, true ) ) {
					self::refuse( DesignerException::SUBMISSION_PENDING );
				}

				$base   = $this->current_base( (int) $row['base_id'], $draft );
				$design = json_decode( (string) $draft['design'], true );
				$design = is_array( $design ) ? $design : array();
				$colors = json_decode( (string) $draft['colors'], true );
				$colors = is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array();
				$sizes  = json_decode( (string) $draft['sizes'], true );
				$sizes  = is_array( $sizes ) ? array_values( array_filter( $sizes, 'is_string' ) ) : array();

				// Every design the colours use must show something and cover the sizes, and with sides per colour its colours (ADR-096, ADR-115).
				foreach ( ColorDesigns::parts( $design, $colors ) as $id => $part_colors ) {
					$used = SubmissionFiles::used_sides( ColorDesigns::part( $design, (string) $id ) );

					if ( array() === $used ) {
						self::refuse( DesignerException::DESIGN_EMPTY );
					}

					if ( ! $base->covers( $used, $sizes, $part_colors ) ) {
						self::refuse( DesignerException::DESIGN_SIZES );
					}
				}

				// The files are drawn from the saved cliparts: those must be as a save stores them now.
				if ( null !== $this->assets && ! ClipartObjects::as_saved( $design, $base, $this->clipart( ... ) ) ) {
					self::refuse( DesignerException::DESIGN_STALE );
				}

				if ( ! SubmissionFiles::complete( $draft, $base ) ) {
					self::refuse( DesignerException::SUBMISSION_FILES );
				}

				$price = $this->price( $base, $draft );
				$this->products->submit( (int) $draft['id'], $product, $price, $this->fees?->quote( $base, SubmissionFiles::all_used_sides( $design, $colors ) ) );
				$this->audit->record(
					AuditAction::DesignerVersionSubmitted,
					$creator->id,
					array(
						'design_product_id' => $product,
						'version_id'        => (int) $draft['id'],
						'number'            => (int) $draft['number'],
						'price'             => $price,
					)
				);

				return array(
					'version' => (int) $draft['id'],
					'title'   => (string) $draft['title'],
					'number'  => (int) $draft['number'],
					'price'   => $price,
				);
			}
		);

		$data  = array(
			'title'    => $submitted['title'],
			'number'   => (string) $submitted['number'],
			'price'    => $submitted['price'],
			'currency' => $this->currency( (int) $row['base_id'] ),
		);
		$dedup = 'designer_version:' . $submitted['version'];

		do_action( 'merchboard_notify', null === $row['live_version_id'] ? DesignerNotifications::SUBMITTED : DesignerNotifications::CHANGE_SUBMITTED, $creator->id, $data, $dedup );
		do_action( 'merchboard_notify', DesignerNotifications::RECEIPT, $creator->id, $data, $dedup );
		// A provider's mockups (Printful, step 30.12) replace the browser's after the commit.
		do_action( 'merchboard_designer_submitted', $submitted['version'] );
	}

	/**
	 * Withdraws the waiting version; a new draft continues it.
	 *
	 * @param Creator $creator The creator.
	 * @param int     $product Designer product.
	 * @throws DesignerException When nothing waits.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function withdraw( Creator $creator, int $product ): void {
		if ( null === $this->products->find( $creator->id, $product ) ) {
			self::refuse( DesignerException::DESIGN_UNKNOWN );
		}

		$this->transaction->run(
			function () use ( $creator, $product ): void {
				$pending = $this->products->pending( $product, true ) ?? self::refuse( DesignerException::NOT_PENDING );

				$this->products->withdraw( $pending );
				$this->audit->record(
					AuditAction::DesignerVersionWithdrawn,
					$creator->id,
					array(
						'design_product_id' => $product,
						'version_id'        => (int) $pending['id'],
						'number'            => (int) $pending['number'],
					)
				);
			}
		);
	}

	/**
	 * Starts a change of a live product: a new draft with the live version's
	 * content (step 30.10). The live version keeps its files (orders point at
	 * them); the change gets new ones when it is sent.
	 *
	 * @param Creator $creator The creator.
	 * @param int     $product Designer product.
	 * @throws DesignerException When it is not live, or a draft or a pending version exists.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function change( Creator $creator, int $product ): void {
		if ( null === $this->products->find( $creator->id, $product ) ) {
			self::refuse( DesignerException::DESIGN_UNKNOWN );
		}

		$this->transaction->run(
			function () use ( $creator, $product ): void {
				if ( null !== $this->products->draft( $product, true ) || null !== $this->products->pending( $product, true ) ) {
					self::refuse( DesignerException::SUBMISSION_PENDING );
				}

				$live = $this->products->live( $product ) ?? self::refuse( DesignerException::NOT_LIVE );
				$base = $this->bases->find( (int) $live['base_id'] );

				if ( null === $base || BaseProduct::ACTIVE !== $base->status ) {
					self::refuse( DesignerException::BASE_RETIRED );
				}
				$this->audit->record(
					AuditAction::DesignerChangeStarted,
					$creator->id,
					array(
						'design_product_id' => $product,
						'version_id'        => $this->products->copy_as_draft( $live, false ),
					)
				);
			}
		);
	}

	/**
	 * The draft's base product: active and in the version the draft was made on.
	 *
	 * @param int                  $base_id Base product.
	 * @param array<string, mixed> $draft   Draft version.
	 * @throws DesignerException When it is gone, inactive or changed since the draft was saved.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function current_base( int $base_id, array $draft ): BaseProduct {
		$base = $this->bases->find( $base_id );

		if ( null === $base || BaseProduct::ACTIVE !== $base->status || $base->version !== (int) $draft['base_version'] ) {
			self::refuse( DesignerException::DESIGN_STALE );
		}

		return $base;
	}

	/**
	 * A copy of the mockup of a colour that looks the same on the side
	 * (phase 78): the same hex, the same own background and the same design.
	 * The browser draws such colours once; each still gets a file of its own.
	 *
	 * @param BaseProduct                                 $base  Base product.
	 * @param array<string, mixed>                        $draft Draft version.
	 * @param array{0: string, 1: string, 2: string|null} $parts The slot to fill.
	 * @param string                                      $same  The slot to copy.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}
	 * @throws DesignerException When the colours do not look the same or the mockup is not sent yet.
	 */
	private function copy_alike( BaseProduct $base, array $draft, array $parts, string $same ): array {
		$from = SubmissionFiles::slot( $same );

		if ( null === $from || SubmissionFiles::MOCKUP !== $parts[0] || SubmissionFiles::MOCKUP !== $from[0] || $from[1] !== $parts[1] || SubmissionFiles::is_close( $parts[1] ) || null === $parts[2] || null === $from[2] || $from[2] === $parts[2] ) {
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		$view   = $this->used_view( $base, $draft, $from );
		$design = json_decode( (string) $draft['design'], true );
		$design = is_array( $design ) ? $design : array();
		$hex    = array_column( $base->colors, 'hex', 'key' );
		$own    = $view->color_backgrounds();

		if ( ( $hex[ $parts[2] ] ?? null ) !== ( $hex[ $from[2] ] ?? '' ) || ( $own[ $parts[2] ] ?? null ) !== ( $own[ $from[2] ] ?? null ) || ColorDesigns::part_of( $design, $parts[2] ) !== ColorDesigns::part_of( $design, $from[2] ) ) {
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		$files  = SubmissionFiles::decode( is_string( $draft['files'] ?? null ) ? $draft['files'] : null );
		$source = SubmissionFiles::stamp( $draft ) === $files['stamp'] ? ( $files['mockups'][ $from[1] ][ $from[2] ] ?? null ) : null;
		$path   = is_string( $source['file'] ?? null ) ? $this->files->path( $source['file'] ) : null;
		$body   = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A private file of the plugin.

		if ( ! is_array( $source ) || false === $body || '' === $body ) {
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		$name = bin2hex( random_bytes( 16 ) ) . ( 'image/png' === ( $source['mime'] ?? '' ) ? '.png' : '.jpg' );
		$this->files->write( $name, $body );

		return array(
			'file'   => $name,
			'mime'   => (string) $source['mime'],
			'width'  => (int) $source['width'],
			'height' => (int) $source['height'],
			'bytes'  => strlen( $body ),
		);
	}

	/**
	 * The side of a slot: a used side of the draft (and a chosen colour).
	 *
	 * @param BaseProduct                                 $base  Base product.
	 * @param array<string, mixed>                        $draft Draft version.
	 * @param array{0: string, 1: string, 2: string|null} $parts Slot.
	 * @throws DesignerException When the slot is not part of the submission.
	 */
	private function used_view( BaseProduct $base, array $draft, array $parts ): BaseView {
		$design = json_decode( (string) $draft['design'], true );
		$design = is_array( $design ) ? $design : array();
		$colors = json_decode( (string) $draft['colors'], true );
		$colors = is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array();

		if ( SubmissionFiles::PRINT === $parts[0] ) {
			// A print file of a design some chosen colour uses (ADR-096).
			$id    = $parts[2] ?? ColorDesigns::SHARED;
			$known = array_key_exists( $id, ColorDesigns::parts( $design, $colors ) );
			$used  = $known && in_array( $parts[1], SubmissionFiles::used_sides( ColorDesigns::part( $design, $id ) ), true );
		} else {
			// A mockup of a chosen colour on a used side of its design.
			$used = null !== $parts[2] && in_array( $parts[2], $colors, true ) && in_array( $parts[1], SubmissionFiles::used_sides_of( $design, $parts[2], $base ), true );
		}

		if ( ! $used ) {
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		foreach ( $base->views as $view ) {
			if ( $view->key === $parts[1] ) {
				return $view;
			}
		}

		self::refuse( DesignerException::SUBMISSION_FILE );
	}

	/**
	 * The model a `model:<n>:<colour>` slot names (step 85.5): a chosen size
	 * of a chosen colour with a scene, on a used model side of the colour's
	 * design; with the size its front scene is drawn at.
	 *
	 * @param BaseProduct                                 $base  Base product.
	 * @param array<string, mixed>                        $draft Draft version.
	 * @param array{0: string, 1: string, 2: string|null} $parts The slot's parts.
	 * @return array{view: BaseView, size: string, image: array{0: int, 1: int}}
	 * @throws DesignerException When the slot names no such model.
	 */
	private function model_of( BaseProduct $base, array $draft, array $parts ): array {
		$size     = $base->sizes[ (int) $parts[1] ] ?? null;
		$provider = null === $base->id ? null : $this->bases->provider( $base->id );
		$scene    = null === $size ? null : ( PodbaseScenes::map( $provider['model_scenes'] ?? null )[ $size ][0]['scene'] ?? null );
		$design   = json_decode( (string) $draft['design'], true );
		$colors   = json_decode( (string) $draft['colors'], true );
		$sizes    = json_decode( (string) $draft['sizes'], true );
		$color    = (string) $parts[2];

		if ( null === $scene || ! is_array( $design ) || ! is_array( $colors ) || ! in_array( $color, $colors, true ) || ! is_array( $sizes ) || ! in_array( $size, $sizes, true ) ) {
			self::refuse( DesignerException::SUBMISSION_FILE );
		}

		$used = SubmissionFiles::used_sides_of( $design, $color, $base );

		foreach ( ModelFrames::sides( $base, (string) ( $provider['source'] ?? '' ) ) as $key => $view ) {
			if ( in_array( (string) $key, $used, true ) ) {
				return array(
					'view'  => $view,
					'size'  => $size,
					'image' => array( (int) $scene['width'], (int) $scene['height'] ),
				);
			}
		}

		self::refuse( DesignerException::SUBMISSION_FILE );
	}

	/**
	 * The sizes a model side's main mockup may have when it is drawn from a
	 * model's front scene (step 85.5); none for any other side.
	 *
	 * @param BaseProduct $base Base product.
	 * @param BaseView    $view The side.
	 * @return list<array{0: int, 1: int}>
	 */
	private function scene_sizes( BaseProduct $base, BaseView $view ): array {
		$provider = null === $base->id ? null : $this->bases->provider( $base->id );

		if ( ! isset( ModelFrames::sides( $base, (string) ( $provider['source'] ?? '' ) )[ $view->key ] ) ) {
			return array();
		}

		$sizes = array();

		foreach ( PodbaseScenes::map( $provider['model_scenes'] ?? null ) as $scenes ) {
			$sizes[] = array( (int) $scenes[0]['scene']['width'], (int) $scenes[0]['scene']['height'] );
		}

		return array_values( array_unique( $sizes, SORT_REGULAR ) );
	}

	/**
	 * The customer's price of a draft from the base price now.
	 *
	 * @param BaseProduct          $base  Base product.
	 * @param array<string, mixed> $draft Draft version.
	 * @throws DesignerException When it cannot be priced.
	 */
	private function price( BaseProduct $base, array $draft ): string {
		try {
			$price = DesignerPrices::compute( 1, SalesAmount::format( DesignerPrices::secured_base( $base, (string) $draft['design'], (string) $draft['sizes'], null, (string) $draft['colors'] ) ), (string) $draft['profit_kind'], SalesAmount::format( SalesAmount::parse( (string) $draft['profit_value'] ) ), $base->currency, $this->decimals );
		} catch ( InvalidArgumentException | OverflowException ) {
			self::refuse( DesignerException::DESIGN_PROFIT );
		}

		return SalesAmount::format( $price->price_units() );
	}

	/**
	 * The currency of a base product ('' when it is gone).
	 *
	 * @param int $base_id Base product.
	 */
	private function currency( int $base_id ): string {
		try {
			return $this->bases->find( $base_id )->currency ?? '';
		} catch ( DatabaseException ) {
			return '';
		}
	}

	/**
	 * Files as stored JSON.
	 *
	 * @param array<string, mixed> $files Files.
	 * @throws DatabaseException When they cannot be encoded.
	 */
	private static function json( array $files ): string {
		$json = wp_json_encode( $files );

		if ( false === $json ) {
			throw new DatabaseException( 'Could not encode the files of the design.' );
		}

		return $json;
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
