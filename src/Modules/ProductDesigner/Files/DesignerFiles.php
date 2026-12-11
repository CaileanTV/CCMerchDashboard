<?php
/**
 * The product designer's private files.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Files;

use Closure;
use MerchBoard\Modules\ProductDesigner\DesignerException;

defined( 'ABSPATH' ) || exit;

/**
 * Images of the product designer (ADR-080 pkt. 5): the layers of the base
 * products' mockup templates and the administrator's cliparts (step 30.6);
 * creators' uploads, print files and mockups follow.
 *
 * - **Upload:** PNG, JPG or WebP (never SVG); layers PNG only, so masks and
 *   shading keep their transparency. The extension and the file's real type
 *   are checked before the file is moved; the file must then read as an
 *   image of that type of at most MAX_BYTES and MAX_PIXELS. A refused file
 *   is deleted at once.
 * - **Storage:** in `uploads/merchboard-designer/` under a random name (32
 *   hex characters), next to an `index.php` and a `.htaccess` that denies
 *   access (and the nginx rule in the docs); never in the Media Library and
 *   never linked publicly. Served only through endpoints that check access.
 */
class DesignerFiles {

	/**
	 * Folder under the uploads folder.
	 */
	public const DIRECTORY = 'merchboard-designer';

	/**
	 * Largest file (25 MB).
	 */
	public const MAX_BYTES = 26214400;

	/**
	 * Largest width and height in pixels.
	 */
	public const MAX_PIXELS = 8000;

	/**
	 * A print file's longest edge in pixels (phase 78): a duvet cover or a
	 * pillow sham is long and low, so it may be longer than MAX_PIXELS as long
	 * as it has no more pixels than MAX_PRINT_AREA.
	 */
	public const MAX_PRINT_EDGE = 12000;

	/**
	 * A print file's pixels in all: as many as a file of MAX_PIXELS ×
	 * MAX_PIXELS, so the designer's browser needs no more memory than before.
	 */
	public const MAX_PRINT_AREA = 64000000;

	/**
	 * Whether a print file of a size can be made and stored.
	 *
	 * @param int $width  Width in pixels.
	 * @param int $height Height in pixels.
	 */
	public static function print_fits( int $width, int $height ): bool {
		return $width > 0 && $height > 0 && max( $width, $height ) <= self::MAX_PRINT_EDGE && $width * $height <= self::MAX_PRINT_AREA;
	}

	/**
	 * A stored file's name.
	 */
	public const NAME_PATTERN = '/^[a-f0-9]{32}\.(png|jpg|webp)$/';

	/**
	 * Allowed extensions and types.
	 */
	public const TYPES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);

	/**
	 * The image type (getimagesize()) and extension of each MIME type.
	 */
	private const IMAGE_TYPES = array(
		'image/jpeg' => array( IMAGETYPE_JPEG, 'jpg' ),
		'image/png'  => array( IMAGETYPE_PNG, 'png' ),
		'image/webp' => array( IMAGETYPE_WEBP, 'webp' ),
	);

	/**
	 * Moves an uploaded file to its place; true on success.
	 *
	 * @var Closure(string, string): bool
	 */
	private Closure $move;

	/**
	 * Constructor.
	 *
	 * @param (Closure(string, string): bool)|null $move File move; defaults to move_uploaded_file().
	 * @param bool                                 $own  Whether the files are our own downloads (a provider's
	 *                                                   mockups, its templates): limited to MAX_BYTES, not to the
	 *                                                   site's upload limit (review 30.15).
	 */
	public function __construct( ?Closure $move = null, private bool $own = false ) {
		$this->move = $move ?? static fn( string $from, string $to ): bool => move_uploaded_file( $from, $to );
	}

	/**
	 * The largest file this site accepts.
	 */
	public static function max_bytes(): int {
		$site = (int) wp_max_upload_size();

		return $site > 0 ? min( self::MAX_BYTES, $site ) : self::MAX_BYTES;
	}

	/**
	 * The folder.
	 */
	public static function directory(): string {
		return rtrim( (string) wp_upload_dir( null, false )['basedir'], '/\\' ) . '/' . self::DIRECTORY;
	}

	/**
	 * Validates an uploaded image and stores it.
	 *
	 * @param array<mixed> $file     Upload (one entry of $_FILES).
	 * @param bool         $png_only Whether only PNG is accepted (template layers).
	 * @param bool         $is_print Whether it is a print file, which may be as large as print_fits() allows.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}
	 * @throws DesignerException When the file is refused (it is deleted again).
	 */
	public function store( array $file, bool $png_only = false, bool $is_print = false ): array {
		$error = $file['error'] ?? null;

		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			self::refuse( DesignerException::FILE_TOO_LARGE );
		}

		if ( UPLOAD_ERR_OK !== $error || ! is_string( $file['tmp_name'] ?? null ) || ! is_string( $file['name'] ?? null ) || '' === $file['tmp_name'] ) {
			self::refuse( DesignerException::FILE_MISSING );
		}

		$size = (int) filesize( $file['tmp_name'] );

		if ( $size <= 0 ) {
			self::refuse( DesignerException::FILE_MISSING );
		}

		if ( $size > ( $this->own ? self::MAX_BYTES : self::max_bytes() ) ) {
			self::refuse( DesignerException::FILE_TOO_LARGE );
		}

		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::TYPES );
		$type  = $check['type'];

		if ( ! is_string( $type ) || ! isset( self::IMAGE_TYPES[ $type ] ) || ( $png_only && 'image/png' !== $type ) ) {
			self::refuse( DesignerException::FILE_TYPE );
		}

		$name = bin2hex( random_bytes( 16 ) ) . '.' . self::IMAGE_TYPES[ $type ][1];
		$path = self::prepare_directory() . '/' . $name;

		if ( ! ( $this->move )( $file['tmp_name'], $path ) ) {
			self::refuse( DesignerException::FILE_MISSING );
		}

		$image = wp_getimagesize( $path );

		$fits = is_array( $image ) && ( $is_print ? self::print_fits( (int) $image[0], (int) $image[1] ) : $image[0] > 0 && $image[1] > 0 && $image[0] <= self::MAX_PIXELS && $image[1] <= self::MAX_PIXELS );

		if ( ! is_array( $image ) || self::IMAGE_TYPES[ $type ][0] !== $image[2] || ! $fits ) {
			wp_delete_file( $path );
			self::refuse( is_array( $image ) && self::IMAGE_TYPES[ $type ][0] === $image[2] ? DesignerException::FILE_TOO_LARGE : DesignerException::FILE_TYPE );
		}

		return array(
			'file'   => $name,
			'mime'   => $type,
			'width'  => (int) $image[0],
			'height' => (int) $image[1],
			'bytes'  => $size,
		);
	}

	/**
	 * A stored image scaled and cut from the middle to a size, in place: the
	 * largest part of it with the size's proportions.
	 *
	 * @param array{file: string, mime: string, width: int, height: int, bytes: int} $file Stored file.
	 * @param array{0: int, 1: int}                                                  $size Width and height.
	 * @return array{file: string, mime: string, width: int, height: int, bytes: int}
	 * @throws DesignerException When it cannot be read or written.
	 */
	public function fit( array $file, array $size ): array {
		[ $width, $height ] = $size;

		if ( $width === $file['width'] && $height === $file['height'] ) {
			return $file;
		}

		$path = $this->path( $file['file'] );
		$edit = null === $path ? null : wp_get_image_editor( $path );

		if ( null === $path || $width <= 0 || $height <= 0 || ! $edit instanceof \WP_Image_Editor ) {
			self::refuse( DesignerException::FILE_TYPE );
		}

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
	 * The path of a stored file, or null when it is not there.
	 *
	 * @param string $name Stored name.
	 */
	public function path( string $name ): ?string {
		$path = self::directory() . '/' . $name;

		return 1 === preg_match( self::NAME_PATTERN, $name ) && is_file( $path ) ? $path : null;
	}

	/**
	 * A temporary file for a download. Background jobs run without
	 * wp-admin's includes, where wp_tempnam() lives.
	 *
	 * @param string $prefix File name prefix.
	 */
	public static function temporary_path( string $prefix ): string {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return wp_tempnam( $prefix );
	}

	/**
	 * Stores bytes the plugin made itself under a name of the folder's
	 * pattern (e.g. a cached small picture).
	 *
	 * @param string $name  Name (NAME_PATTERN).
	 * @param string $bytes Contents.
	 * @throws DesignerException When the name is refused or it cannot be written.
	 */
	public function write( string $name, string $bytes ): void {
		if ( 1 !== preg_match( self::NAME_PATTERN, $name ) || '' === $bytes ) {
			self::refuse( DesignerException::FILE_MISSING );
		}

		if ( false === file_put_contents( self::prepare_directory() . '/' . $name, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A file the plugin made, in its own folder.
			self::refuse( DesignerException::FILE_MISSING );
		}
	}

	/**
	 * Deletes a stored file (nothing when it is gone).
	 *
	 * @param string $name Stored name.
	 */
	public function delete( string $name ): void {
		$path = $this->path( $name );

		if ( null !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Deletes the folder (uninstall). Idempotent.
	 */
	public static function remove_all(): void {
		$directory = self::directory();

		if ( ! is_dir( $directory ) ) {
			return;
		}

		foreach ( (array) glob( $directory . '/{,.}*', GLOB_BRACE ) as $path ) {
			if ( is_string( $path ) && is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}

		rmdir( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The plugin's own, now empty folder.
	}

	/**
	 * The folder, created with its guards when missing.
	 *
	 * @throws DesignerException When it cannot be created.
	 */
	private static function prepare_directory(): string {
		$directory = self::directory();

		if ( ! wp_mkdir_p( $directory ) ) {
			self::refuse( DesignerException::FILE_MISSING );
		}

		$guards = array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
		);

		foreach ( $guards as $name => $contents ) {
			if ( ! is_file( $directory . '/' . $name ) && false === file_put_contents( $directory . '/' . $name, $contents ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A fixed guard file in the plugin's own folder.
				self::refuse( DesignerException::FILE_MISSING );
			}
		}

		return $directory;
	}

	/**
	 * Refuses a file.
	 *
	 * @param string $reason DesignerException reason.
	 * @throws DesignerException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new DesignerException( $reason );
	}
}
