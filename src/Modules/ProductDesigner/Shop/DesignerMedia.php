<?php
/**
 * The mockups of an approved version in the media library.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Shop;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\ImageProbe;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-080 pkt. 5: the mockups an administrator approved become the product
 * images. Each is copied from the private designer folder into the media
 * library once: the attachment carries `_merchboard_designer_mockup` =
 * `<version id>:<slot>`, so a repeated apply finds it instead of a second
 * copy. Print files never leave the private folder.
 */
class DesignerMedia {

	public const META = '_merchboard_designer_mockup';

	/**
	 * Marks a product image without background (ADR-114): a PNG mockup is
	 * only the product, so the merch ad and the Twitch panel show it as it is.
	 */
	public const TRANSPARENT = '_merchboard_transparent';

	/**
	 * The most photos per model (phase 82) copied in one run of the apply;
	 * the next run goes on.
	 */
	public const MODELS_PER_RUN = 40;

	/**
	 * Constructor.
	 *
	 * @param DesignerFiles $files The private files.
	 */
	public function __construct( private DesignerFiles $files ) {
	}

	/**
	 * The attachment of every mockup of a version, by slot
	 * (`mockup:<side>:<colour>`), importing those not imported yet.
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $files      SubmissionFiles::decode() of the version.
	 * @param int                  $owner      Product the attachments belong to.
	 * @param string               $title      Product title (the images' title and alt text).
	 * @return array<string, int>
	 * @throws DatabaseException When a mockup is missing or cannot be imported.
	 */
	public function import( int $version_id, array $files, int $owner, string $title ): array {
		$attachments = array();
		$mockups     = is_array( $files['mockups'] ?? null ) ? $files['mockups'] : array();

		foreach ( $mockups as $side => $colors ) {
			foreach ( is_array( $colors ) ? $colors : array() as $color => $file ) {
				$slot                 = SubmissionFiles::MOCKUP . ':' . $side . ':' . $color;
				$attachments[ $slot ] = $this->existing( $version_id, $slot ) ?? $this->copy( $version_id, $slot, is_array( $file ) ? $file : array(), $owner, $title );
			}
		}

		return $attachments + $this->models( $version_id, $files, $owner, $title, PHP_INT_MAX )[0];
	}

	/**
	 * Copies at most `$most` photos per model not copied yet (phase 82).
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $files      SubmissionFiles::decode() of the version.
	 * @param int                  $owner      Product the attachments belong to.
	 * @param string               $title      Product title.
	 * @param int                  $most       The most copies.
	 * @return bool Whether every photo per model is copied; false: call again.
	 * @throws DatabaseException When a photo is missing or cannot be imported.
	 */
	public function import_models( int $version_id, array $files, int $owner, string $title, int $most ): bool {
		return $this->models( $version_id, $files, $owner, $title, $most )[1];
	}

	/**
	 * Copies one file into the media library as a slot's image, also when
	 * the slot has one (ADR-114: an image without background; the caller
	 * moves the old one to another slot first).
	 *
	 * @param int                  $version_id Version.
	 * @param string               $slot       Slot.
	 * @param array<string, mixed> $file       Stored file.
	 * @param int                  $owner      Product the attachment belongs to.
	 * @param string               $title      Product title.
	 * @throws DatabaseException When it cannot be copied.
	 */
	public function add( int $version_id, string $slot, array $file, int $owner, string $title ): int {
		return $this->copy( $version_id, $slot, $file, $owner, $title );
	}

	/**
	 * The attachment of a slot, or null.
	 *
	 * @param int    $version_id Version.
	 * @param string $slot       Slot.
	 */
	public function find( int $version_id, string $slot ): ?int {
		return $this->existing( $version_id, $slot );
	}

	/**
	 * Moves an attachment to another slot of its version (ADR-114: the
	 * replaced image is kept for "Undo").
	 *
	 * @param int    $attachment Attachment.
	 * @param int    $version_id Version.
	 * @param string $slot       Slot.
	 */
	public function relabel( int $attachment, int $version_id, string $slot ): void {
		update_post_meta( $attachment, self::META, $version_id . ':' . $slot );
	}

	/**
	 * A private copy of a replaced image from the media library, as a
	 * version's file; null when it is gone.
	 *
	 * @param int $attachment Attachment.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}|null
	 * @throws DesignerException When it cannot be written.
	 */
	public function restore( int $attachment ): ?array {
		$path = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $attachment ) : false;
		$path = is_string( $path ) && is_file( $path ) ? $path : get_attached_file( $attachment );
		$body = is_string( $path ) && is_file( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local image of the media library.
		$size = false === $body ? false : wp_getimagesize( (string) $path );

		if ( false === $body || ! is_array( $size ) || ! in_array( $size[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG ), true ) ) {
			return null;
		}

		$jpeg = IMAGETYPE_JPEG === $size[2];
		$name = bin2hex( random_bytes( 16 ) ) . ( $jpeg ? '.jpg' : '.png' );
		$this->files->write( $name, $body );

		return array(
			'file'   => $name,
			'mime'   => $jpeg ? 'image/jpeg' : 'image/png',
			'width'  => (int) $size[0],
			'height' => (int) $size[1],
			'bytes'  => strlen( $body ),
		);
	}

	/**
	 * The attachment imported earlier for a slot, or null.
	 *
	 * @param int    $version_id Version.
	 * @param string $slot       Slot.
	 */
	private function existing( int $version_id, string $slot ): ?int {
		$ids = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'fields'           => 'ids',
				'numberposts'      => 1,
				'suppress_filters' => true,
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once per mockup and apply.
				'meta_value'       => $version_id . ':' . $slot, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Once per mockup and apply.
			)
		);

		return array() === $ids ? null : (int) $ids[0];
	}

	/**
	 * The attachments a version's mockups already have, by slot, without
	 * copying anything (ADR-096: a new product image of a live product).
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $files      SubmissionFiles::decode() of the version.
	 * @return array<string, int> Attachment by slot.
	 */
	public function imported( int $version_id, array $files ): array {
		$media = array();

		foreach ( is_array( $files['mockups'] ?? null ) ? $files['mockups'] : array() as $side => $colors ) {
			foreach ( array_keys( is_array( $colors ) ? $colors : array() ) as $color ) {
				$slot = SubmissionFiles::MOCKUP . ':' . $side . ':' . $color;
				$id   = $this->existing( $version_id, $slot );

				if ( null !== $id ) {
					$media[ $slot ] = $id;
				}
			}
		}

		// Phase 82: each model's photo.
		return $media + $this->models( $version_id, $files, 0, '', 0 )[0];
	}

	/**
	 * Phase 82 (ADR-144): each model's photo, a variation's image only
	 * (never in the gallery), by slot; at most `$most` copied now.
	 *
	 * @param int                  $version_id Version.
	 * @param array<string, mixed> $files      SubmissionFiles::decode() of the version.
	 * @param int                  $owner      Product the attachments belong to.
	 * @param string               $title      Product title.
	 * @param int                  $most       The most copies.
	 * @return array{0: array<string, int>, 1: bool} The attachments and whether every photo has one.
	 * @throws DatabaseException When a photo is missing or cannot be imported.
	 */
	private function models( int $version_id, array $files, int $owner, string $title, int $most ): array {
		$models = is_array( $files['models'] ?? null ) ? $files['models'] : array();

		if ( array() === $models ) {
			return array( array(), true );
		}

		// One query for all of them: a version can have hundreds of models.
		$found = array();
		$ids   = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Once per apply run.
					array(
						'key'     => self::META,
						'value'   => '^' . $version_id . ':' . PrintifyModels::SLOT . ':',
						'compare' => 'REGEXP',
					),
				),
			)
		);

		foreach ( $ids as $attachment ) {
			$slot = explode( ':', (string) get_post_meta( (int) $attachment, self::META, true ), 2 )[1] ?? '';

			// The newest first.
			if ( '' !== $slot && ! isset( $found[ $slot ] ) ) {
				$found[ $slot ] = (int) $attachment;
			}
		}

		$attachments = array();
		$done        = true;

		foreach ( $models as $color => $by_key ) {
			foreach ( is_array( $by_key ) ? $by_key : array() as $key => $file ) {
				$slot = PrintifyModels::slot( (string) $color, (string) $key );

				if ( isset( $found[ $slot ] ) ) {
					$attachments[ $slot ] = $found[ $slot ];
				} elseif ( $most > 0 ) {
					$attachments[ $slot ] = $this->copy( $version_id, $slot, is_array( $file ) ? $file : array(), $owner, $title );
					--$most;
				} else {
					$done = false;
				}
			}
		}

		return array( $attachments, $done );
	}

	/**
	 * Copies a mockup into the media library.
	 *
	 * @param int                  $version_id Version.
	 * @param string               $slot       Slot.
	 * @param array<string, mixed> $file       Stored file.
	 * @param int                  $owner      Product.
	 * @param string               $title      Title.
	 * @throws DatabaseException When it cannot be copied.
	 */
	private function copy( int $version_id, string $slot, array $file, int $owner, string $title ): int {
		$path = is_string( $file['file'] ?? null ) ? $this->files->path( $file['file'] ) : null;
		$body = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of at most 25 MB.

		if ( false === $body ) {
			throw new DatabaseException( 'A mockup of the design is missing.', array( 'version_id' => $version_id ) );
		}

		$extension = 'image/png' === ( $file['mime'] ?? '' ) ? 'png' : ( 'image/webp' === ( $file['mime'] ?? '' ) ? 'webp' : 'jpg' );
		$name      = sanitize_file_name( sanitize_title( $title ) . '-' . str_replace( ':', '-', substr( $slot, (int) strpos( $slot, ':' ) + 1 ) ) . '.' . $extension );
		$upload    = wp_upload_bits( '' === $name ? 'mockup.jpg' : $name, null, $body );

		if ( false !== $upload['error'] ) {
			throw new DatabaseException( 'Could not store a mockup in the media library.', array( 'version_id' => $version_id ) );
		}

		$id = wp_insert_attachment(
			array(
				'post_mime_type' => (string) ( $file['mime'] ?? 'image/jpeg' ),
				'post_title'     => $title,
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$owner,
			true
		);

		if ( ! is_int( $id ) ) {
			wp_delete_file( $upload['file'] );
			throw new DatabaseException( 'Could not add a mockup to the media library.', array( 'version_id' => $version_id ) );
		}

		update_post_meta( $id, self::META, $version_id . ':' . $slot );
		update_post_meta( $id, '_wp_attachment_image_alt', $title );

		// A provider's PNG can still have a background: only real transparency counts.
		if ( 'png' === $extension && ImageProbe::transparent( $body ) ) {
			update_post_meta( $id, self::TRANSPARENT, '1' );
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );

		return $id;
	}
}
