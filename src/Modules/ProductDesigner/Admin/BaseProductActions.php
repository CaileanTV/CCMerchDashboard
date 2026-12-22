<?php
/**
 * The admin-post handler of base products and cliparts.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BasePriceSchedule;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerBaseRename;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogImport;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoBleed;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoException;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyException;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelSides;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyShapes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyTemplates;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiFulfillment;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulException;
use MerchBoard\Modules\ProductDesigner\Files\ClipartLibrary;

defined( 'ABSPATH' ) || exit;

/**
 * Saves, activates, deactivates, retires (step 30.11, with a confirmation)
 * and deletes base products, takes a side's colour photos in batches,
 * creates one from Printful's or Gelato's
 * catalog and tries a failed import again (review 30.15; nothing is
 * activated or deleted while it is imported) and adds and deletes cliparts
 * (step 30.6). Order of checks: capability
 * `merchboard_manage_designer` → nonce → the services (which check again
 * and validate every value and file). Post/Redirect/Get with an outcome.
 */
final class BaseProductActions {

	/**
	 * The admin-post action.
	 */
	public const ACTION = 'merchboard_base_product';

	/**
	 * Constructor.
	 *
	 * @param BaseProductService      $bases    Base products.
	 * @param ClipartLibrary          $cliparts Cliparts.
	 * @param Logger                  $logger   Technical log.
	 * @param CatalogImport|null      $catalog  The catalog import (review 30.15).
	 * @param BasePriceSchedule|null  $schedule Planned price increases (ADR-094).
	 * @param GelatoBleed|null        $bleed    Fetches a Gelato base product's bleed (ADR-115).
	 * @param CatalogPhotos|null      $photos   The provider's photos of the blank product (phase 65).
	 * @param DesignerBaseRename|null $names   The product names after the base product's name (phase 72).
	 * @param ProdigiFulfillment|null $fulfillment Where Prodigi makes a product for Denmark (step 79.3).
	 * @param PrintifyTemplates|null  $templates Printify's templates of the models (phase 83).
	 * @param PrintifyShapes|null     $shapes   The measurement of the models' shapes (phase 84).
	 * @param PrintifyModelSides|null $sides    Merges phase 83's sides of shapes (phase 84).
	 * @param PodbaseCatalog|null     $podbase  Podbase's catalog, for the check of its models (step 85.3).
	 * @param PodbaseScenes|null      $scenes   The scenes per model from the scene pack (step 85.5).
	 */
	public function __construct( private BaseProductService $bases, private ClipartLibrary $cliparts, private Logger $logger, private ?CatalogImport $catalog = null, private ?BasePriceSchedule $schedule = null, private ?GelatoBleed $bleed = null, private ?CatalogPhotos $photos = null, private ?DesignerBaseRename $names = null, private ?ProdigiFulfillment $fulfillment = null, private ?PrintifyTemplates $templates = null, private ?PrintifyShapes $shapes = null, private ?PrintifyModelSides $sides = null, private ?PodbaseCatalog $podbase = null, private ?PodbaseScenes $scenes = null ) {
	}

	/**
	 * Registers the admin-post handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'admin_post', array( $this, 'handle_too_large' ) );
	}

	/**
	 * A request larger than post_max_size reaches admin-post.php without its
	 * fields, so without its action (ADR-121): an upload of a clipart from the
	 * cliparts tab goes back there with the reason, not "the link expired".
	 * Nothing is changed, so no nonce is needed.
	 */
	public function handle_too_large(): void {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? absint( $_SERVER['CONTENT_LENGTH'] ) : 0;
		$from   = (string) wp_get_referer();
		$limit  = self::post_limit();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only whether fields arrived is read.
		if ( array() !== $_POST || $limit < 1 || $length <= $limit || ! current_user_can( Capabilities::MANAGE_DESIGNER ) || ! str_contains( $from, 'view=cliparts' ) ) {
			return;
		}

		wp_safe_redirect( BaseProductsPage::cliparts_url( 'clipart_too_large' ) );
		exit;
	}

	/**
	 * The largest request PHP takes, in bytes; 0 for no limit.
	 */
	public static function post_limit(): int {
		return (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
	}

	/**
	 * The files of a file field, one or more (`name="field[]" multiple`).
	 * A field left empty gives none.
	 *
	 * @param mixed $field One entry of $_FILES.
	 * @return list<array<string, mixed>>
	 */
	public static function uploads( mixed $field ): array {
		if ( ! is_array( $field ) ) {
			return array();
		}

		$names = is_array( $field['name'] ?? null ) ? array_keys( $field['name'] ) : array( null );
		$files = array();

		foreach ( $names as $key ) {
			$file = array();

			foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $part ) {
				$file[ $part ] = null === $key ? ( $field[ $part ] ?? null ) : ( is_array( $field[ $part ] ?? null ) ? ( $field[ $part ][ $key ] ?? null ) : null );
			}

			if ( UPLOAD_ERR_NO_FILE !== ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
				$files[] = $file;
			}
		}

		return $files;
	}

	/**
	 * WordPress entry point.
	 */
	public function handle_request(): void {
		// The nonce is verified in handle() before any input is used.
		wp_safe_redirect( $this->handle( wp_unslash( $_POST ), $_FILES ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in handle(); the services validate and sanitize.
		exit;
	}

	/**
	 * Processes a request.
	 *
	 * @param array<mixed> $input Unslashed request data.
	 * @param array<mixed> $files Uploads ($_FILES).
	 * @return string Redirect URL.
	 */
	public function handle( array $input, array $files ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$text  = static fn( string $key ): string => is_string( $input[ $key ] ?? null ) ? $input[ $key ] : '';
		$id    = absint( $text( 'base_id' ) );
		$do    = sanitize_key( $text( 'do' ) );
		$nonce = $text( '_wpnonce' );

		if ( 1 !== wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		// While an import runs it replaces the sides: changes made meanwhile would be lost (30.15 review).
		if ( $id > 0 && in_array( $do, array( 'save', 'color_photos', 'photo_move', 'retire', 'price_now', 'catalog_image', 'catalog_image_remove', 'extra_choice', 'printify_templates', 'model_shapes', 'model_shape', 'model_sides_merge', 'prodigi_regions', 'prodigi_skus', 'prodigi_fulfillment', 'podbase_scenes' ), true ) && true === $this->catalog?->running( $id ) ) {
			return BaseProductsPage::edit_url( $id, DesignerException::IMPORT_RUNNING );
		}

		try {
			switch ( $do ) {
				case 'save':
					$fields = array();

					foreach ( array( 'name', 'description', 'note', 'base_price', 'extra_side_price', 'small_side_price', 'category_id', 'colors', 'sizes' ) as $key ) {
						$fields[ $key ] = $text( $key );
					}

					$fields['background_color'] = '1' === $text( 'background_color' ) ? '1' : '0';

					// Phase 71: a form without the field keeps the weight; an empty field removes it.
					if ( isset( $input['weight'] ) ) {
						$fields['weight'] = $text( 'weight' );
					}

					// Phase 59: only a form that shows the defaults changes them; left out keeps them.
					if ( '1' === $text( 'defaults_shown' ) ) {
						$fields['default_color'] = $text( 'default_color' );
						$fields['default_size']  = $text( 'default_size' );
					}
					// The ticked product tags (ADR-100); none ticked removes them all.
					$fields['tag_ids']     = (string) wp_json_encode( array_values( array_map( 'absint', is_array( $input['tag_ids'] ?? null ) ? $input['tag_ids'] : array() ) ) );
					$fields['size_prices'] = (string) wp_json_encode( '1' === $text( 'size_priced' ) ? self::entered_size_prices( $input ) : array() );

					$before = $id > 0 ? BasePriceSchedule::scheduled( $id ) : null;
					$saved  = $this->bases->save( $id > 0 ? $id : null, $fields, self::views( $input, $files ) );

					// ADR-118: only a base product with formats shows the tick.
					if ( '1' === $text( 'formats_shown' ) ) {
						$this->bases->set_share_formats( $saved, '1' === $text( 'share_formats' ) );
					}

					// ADR-119: the Gelato images ticked for mockups.
					if ( '1' === $text( 'gelato_photos_shown' ) ) {
						$this->bases->set_gelato_photos( $saved, array_values( array_map( 'intval', array_filter( is_array( $input['gelato_photos'] ?? null ) ? $input['gelato_photos'] : array(), 'is_numeric' ) ) ) );
					}

					// Step 62.4: the Prodigi scenes ticked for mockups.
					if ( '1' === $text( 'prodigi_scenes_shown' ) ) {
						$this->bases->set_prodigi_scenes( $saved, array_values( array_filter( is_array( $input['prodigi_scenes'] ?? null ) ? $input['prodigi_scenes'] : array(), 'is_string' ) ) );
					}

					// Phase 63: the shapes of Prodigi's scenes are made again with the next design.
					if ( '1' === $text( 'prodigi_masks_reset' ) ) {
						$this->bases->reset_prodigi_masks( $saved );
					}

					// ADR-122: the Printify views ticked for mockups.
					if ( '1' === $text( 'printify_photos_shown' ) ) {
						$this->bases->set_printify_photos( $saved, array_values( array_filter( is_array( $input['printify_photos'] ?? null ) ? $input['printify_photos'] : array(), static fn( mixed $name ): bool => is_string( $name ) && 1 === preg_match( BaseProductRepository::CAMERA, $name ) ) ) );
					}

					// Phase 82 (ADR-144): photos per model and the order of cameras for each model's photo.
					if ( '1' === $text( 'printify_models_shown' ) ) {
						$this->bases->set_printify_models( $saved, '1' === $text( 'printify_models' ), array_values( array_filter( is_array( $input['printify_main'] ?? null ) ? $input['printify_main'] : array(), static fn( mixed $name ): bool => is_string( $name ) && 1 === preg_match( BaseProductRepository::CAMERA, $name ) ) ) );
					}
					$after = BasePriceSchedule::scheduled( $saved );

					return BaseProductsPage::edit_url( $saved, null !== $after && $after !== $before ? 'price_scheduled' : 'saved' );
				case 'color_photos':
					$photos = array();

					foreach ( is_array( $input['photo_colors'] ?? null ) ? $input['photo_colors'] : array() as $index => $color ) {
						$upload = $files[ 'photo_' . $index ] ?? null;

						if ( is_string( $color ) ) {
							$photos[ $color ] = is_array( $upload ) ? $upload : array();
						}
					}

					$this->bases->add_color_photos( $id, $text( 'side' ), $photos );

					return BaseProductsPage::edit_url( $id, 'saved' );
				case 'catalog_image':
					// Phase 65: the administrator's own image in the creators' catalog.
					$this->bases->set_catalog_image( $id, is_array( $files['catalog_image'] ?? null ) ? $files['catalog_image'] : array() );

					return BaseProductsPage::edit_url( $id, 'catalog_image_saved' );
				case 'catalog_image_remove':
					$this->bases->remove_catalog_image( $id );

					return BaseProductsPage::edit_url( $id, 'catalog_image_removed' );
				case 'catalog_photos':
					// The owner on stg, 2026-12-13: Prodigi's photos on a white or a transparent sheet, chosen with the button.
					if ( '' !== $text( 'prodigi_sheet' ) ) {
						$this->bases->set_prodigi_sheet( $id, $text( 'prodigi_sheet' ) );
					}

					// Phase 65: the provider's photos of the blank product in the start colour.
					return BaseProductsPage::edit_url( $id, true === $this->photos?->start( $id ) ? 'catalog_photos_started' : 'catalog_photos_unavailable' );
				case 'catalog_photos_test':
					// The stg test 2026-12-12: the same mockups of a visible sheet; shown, never kept.
					return BaseProductsPage::edit_url( $id, true === $this->photos?->start( $id, false, true ) ? 'catalog_photos_test_started' : 'catalog_photos_unavailable' );
				case 'catalog_photos_all':
					return add_query_arg( 'started', $this->photos?->start_stale() ?? 0, BaseProductsPage::url( 'catalog_photos_all_started' ) );
				case 'product_names':
					// Phase 72: every designer product gets the base product's current name.
					if ( null === $this->names ) {
						return BaseProductsPage::edit_url( $id, DesignerException::NAMES_UNAVAILABLE );
					}

					return BaseProductsPage::edit_url( $id, 0 < $this->names->start( $id ) ? 'product_names_started' : 'product_names_none' );
				case 'price_cancel':
					$this->schedule?->cancel( $id );

					return BaseProductsPage::edit_url( $id, 'price_cancelled' );
				case 'price_now':
					return BaseProductsPage::edit_url( $id, true === $this->schedule?->apply_now( $id ) ? 'price_applied' : 'price_not_planned' );
				case 'activate':
				case 'deactivate':
					if ( true === $this->catalog?->running( $id ) ) {
						return BaseProductsPage::edit_url( $id, DesignerException::IMPORT_RUNNING );
					}

					$this->bases->set_active( $id, 'activate' === $do );

					return BaseProductsPage::edit_url( $id, 'activate' === $do ? 'activated' : 'deactivated' );
				case 'catalog_create':
					if ( null === $this->catalog ) {
						return BaseProductsPage::url( PrintfulException::NOT_CONFIGURED );
					}

					$picked = array(
						'colors'           => is_array( $input['colors'] ?? null ) ? $input['colors'] : array(),
						'sizes'            => is_array( $input['sizes'] ?? null ) ? $input['sizes'] : array(),
						'sides'            => is_array( $input['sides'] ?? null ) ? $input['sides'] : array(),
						'packs'            => is_array( $input['packs'] ?? null ) ? $input['packs'] : array(),
						'photos'           => is_array( $input['photos'] ?? null ) ? $input['photos'] : array(),
						'base_price'       => $text( 'base_price' ),
						'extra_side_price' => $text( 'extra_side_price' ),
						'group'            => absint( $text( 'group' ) ),
						'units'            => $text( 'units' ),
						// Phase 81: keep the suggested third choice.
						'extra_suggestion' => $text( 'extra_suggestion' ),
					);

					// Step 79.3: a form with the production location sends it; none ticked is refused (ADR-139).
					if ( isset( $input['prodigi_region_mode'] ) ) {
						$picked['prodigi_regions']     = is_array( $input['prodigi_regions'] ?? null ) ? $input['prodigi_regions'] : array();
						$picked['prodigi_region_mode'] = $text( 'prodigi_region_mode' );
					}

					return BaseProductsPage::edit_url( $this->catalog->create( sanitize_key( $text( 'source' ) ), trim( $text( 'ref' ) ), $picked ), 'importing' );
				case 'extra_choice':
					// Phase 81 (ADR-143): the third choice, e.g. a screen protector; a higher surcharge waits 14 days (ADR-094).
					$before = BasePriceSchedule::scheduled( $id );
					$this->bases->set_extra(
						$id,
						array(
							'remove'          => $text( 'extra_remove' ),
							'name'            => $text( 'extra_name' ),
							'creator_chooses' => $text( 'extra_creator_chooses' ),
							'values'          => is_array( $input['extra_values'] ?? null ) ? $input['extra_values'] : array(),
						)
					);

					$after = BasePriceSchedule::scheduled( $id );

					return BaseProductsPage::edit_url( $id, null !== $after && $after !== $before ? 'extra_scheduled' : 'extra_saved' );
				case 'creator_access':
					// Phase 80 (ADR-142): all creators, none, or the ticked ones.
					$this->bases->set_access( $id, sanitize_key( $text( 'creator_access' ) ), array_map( 'absint', array_filter( is_array( $input['access_creators'] ?? null ) ? $input['access_creators'] : array(), 'is_numeric' ) ) );

					return BaseProductsPage::edit_url( $id, 'access_saved' );
				case 'prodigi_regions':
					// Step 79.3 (ADR-139): the base product's own production locations; none ticked changes nothing.
					$this->bases->set_prodigi_regions( $id, is_array( $input['prodigi_regions'] ?? null ) ? $input['prodigi_regions'] : array(), $text( 'prodigi_region_mode' ) );

					return BaseProductsPage::edit_url( $id, 'regions_saved' );
				case 'prodigi_skus':
					// Step 79.3a: SKUs switched on or off by hand, sent by the table's script as one JSON field ({on: [], off: []}); "reset" follows the location again.
					$skus = '' !== $text( 'reset' ) ? array() : json_decode( $text( 'prodigi_skus' ), true );

					if ( ! is_array( $skus ) ) {
						return BaseProductsPage::edit_url( $id, DesignerException::PRODIGI_SKUS );
					}

					$this->bases->set_prodigi_skus( $id, $skus['on'] ?? array(), $skus['off'] ?? array() );

					return BaseProductsPage::edit_url( $id, 'skus_saved' );
				case 'prodigi_fulfillment':
					// Step 79.3: a quote per place for a customer in Denmark (no order).
					if ( null === $this->fulfillment ) {
						return BaseProductsPage::edit_url( $id, ProdigiException::NOT_CONFIGURED );
					}

					$this->fulfillment->check( $id );

					return BaseProductsPage::edit_url( $id, 'fulfillment_checked' );
				case 'printify_templates':
					// Phase 83 (ADR-145): Printify's templates from a link or an uploaded ZIP, or none.
					if ( null === $this->templates ) {
						return BaseProductsPage::edit_url( $id, PrintifyException::NOT_CONFIGURED );
					}

					if ( '1' === $text( 'templates_remove' ) ) {
						$this->templates->remove( $id );

						return BaseProductsPage::edit_url( $id, 'templates_removed' );
					}

					$zip = is_array( $files['templates_zip'] ?? null ) ? $files['templates_zip'] : array();

					try {
						if ( UPLOAD_ERR_NO_FILE !== ( $zip['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
							$this->templates->from_upload( $id, $zip );
						} else {
							$this->templates->from_url( $id, $text( 'templates_url' ) );
						}
					} catch ( PrintifyException $e ) {
						return BaseProductsPage::edit_url( $id, PrintifyException::INVALID === $e->reason() ? DesignerException::TEMPLATES_UNREADABLE : $e->reason() );
					}

					return BaseProductsPage::edit_url( $id, 'templates_read' );
				case 'model_shapes':
					// Phase 84 (ADR-146): approve the chosen models' shapes, or measure them again (all when none is chosen).
					$sizes = array_values( array_filter( is_array( $input['sizes'] ?? null ) ? $input['sizes'] : array(), 'is_string' ) );

					if ( 'measure' === $text( 'shapes_do' ) ) {
						if ( null === $this->shapes ) {
							return BaseProductsPage::edit_url( $id, PrintifyException::NOT_CONFIGURED );
						}

						return BaseProductsPage::edit_url( $id, $this->shapes->start( $id, array() === $sizes ? null : $sizes, true ) > 0 ? 'shapes_measuring' : 'shapes_nothing' );
					}

					$approved = $this->bases->approve_model_shapes( $id, 'approve_all' === $text( 'shapes_do' ) ? null : $sizes );

					return BaseProductsPage::edit_url( $id, $approved > 0 ? 'shapes_approved' : 'shapes_nothing' );
				case 'model_shape':
					// Phase 84: the administrator's own shape of a model from the editor, or none.
					$size = sanitize_text_field( $text( 'size' ) );

					if ( '1' === $text( 'shape_remove' ) ) {
						$this->bases->set_model_shape( $id, $size, null );

						return BaseProductsPage::edit_url( $id, 'shape_removed' );
					}

					$shape = json_decode( $text( 'shape' ), true );

					$this->bases->set_model_shape( $id, $size, is_array( $shape ) ? $shape : array() );

					return BaseProductsPage::edit_url( $id, 'shape_saved' );
				case 'model_wrap':
					// Phase 84 (the owner's note 2026-12-22): some cases print around their edges.
					$this->bases->set_model_wrap(
						$id,
						match ( $text( 'model_wrap' ) ) {
						'on' => true,
						'off' => false,
						default => null,
						}
					);

					return BaseProductsPage::edit_url( $id, 'wrap_saved' );
				case 'model_sides_merge':
					// Phase 84 (the owner's choice 2026-12-22): phase 83's sides of shapes become one model side per placement.
					if ( null === $this->sides ) {
						return BaseProductsPage::edit_url( $id, PrintifyException::NOT_CONFIGURED );
					}

					$this->sides->merge( $id );
					$this->shapes?->changed( $id );

					return BaseProductsPage::edit_url( $id, 'sides_merged' );
				case 'printify_place':
					// 2.16.4: a producer that makes the products in the EU, away from its address at Printify.
					return BaseProductsPage::printify_url( PrintifyCatalog::set_place( absint( $text( 'producer' ) ), sanitize_text_field( $text( 'country' ) ) ) ? 'printify_place_saved' : 'printify_place_invalid' );
				case 'photo_move':
					$move = $text( 'move' );

					$this->bases->move_photo( $id, explode( ':', $move )[0], str_ends_with( $move, ':down' ) ? 1 : -1 );

					return BaseProductsPage::edit_url( $id, 'photo_moved' );
				case 'podbase_check':
					// Step 85.3 (ADR-147): the models Podbase no longer has are switched off, and back on when it has them again.
					if ( null === $this->podbase || ! $this->podbase->available() ) {
						return BaseProductsPage::edit_url( $id, PodbaseException::NOT_CONFIGURED );
					}

					$gone = $this->bases->check_podbase( $id, $this->podbase );

					return BaseProductsPage::edit_url( $id, array() === $gone ? 'podbase_checked' : 'podbase_gone' );
				case 'podbase_scenes':
					// Step 85.5 (ADR-149): the scene pack's ZIPs, one or more at a time; or all scenes removed.
					if ( null === $this->scenes ) {
						return BaseProductsPage::edit_url( $id, DesignerException::BASE_UNKNOWN );
					}

					if ( '1' === $text( 'scenes_remove' ) ) {
						$this->scenes->remove( $id );

						return BaseProductsPage::edit_url( $id, 'scenes_removed' );
					}

					$read = 0;

					foreach ( self::uploads( $files['scenes_zip'] ?? null ) as $zip ) {
						$read += $this->scenes->from_upload( $id, $zip )['scenes'];
					}

					return BaseProductsPage::edit_url( $id, $read > 0 ? 'scenes_read' : 'scenes_none' );
				case 'import_retry':
					$this->catalog?->retry( $id );

					return BaseProductsPage::edit_url( $id, 'importing' );
				case 'gelato_bleed':
					if ( null === $this->bleed || true === $this->catalog?->running( $id ) ) {
						return BaseProductsPage::edit_url( $id, DesignerException::IMPORT_RUNNING );
					}

					$this->bleed->fetch( $id );

					return BaseProductsPage::edit_url( $id, 'bleed_fetched' );
				case 'retire':
					if ( '1' !== $text( 'confirm_retire' ) ) {
						return BaseProductsPage::edit_url( $id, 'retire_unconfirmed' );
					}

					$this->bases->retire( $id );

					return BaseProductsPage::edit_url( $id, 'retired' );
				case 'delete':
					if ( true === $this->catalog?->running( $id ) ) {
						return BaseProductsPage::edit_url( $id, DesignerException::IMPORT_RUNNING );
					}

					$this->bases->delete( $id );

					return BaseProductsPage::url( 'deleted' );
				case 'clipart_add':
					$this->cliparts->add( $text( 'clipart_name' ), is_array( $files['clipart'] ?? null ) ? $files['clipart'] : array() );

					return BaseProductsPage::cliparts_url( 'clipart_added' );
				// The old name: a page opened before 2.5.0 still sends it.
				case 'clipart_artwork':
					$this->cliparts->add_artwork(
						$text( 'clipart_name' ),
						is_array( $files['clipart_preview'] ?? null ) ? $files['clipart_preview'] : array(),
						is_array( $files['clipart_atlas'] ?? null ) ? $files['clipart_atlas'] : array(),
						$text( 'clipart_definition' )
					);

					return BaseProductsPage::cliparts_url( 'clipart_added' );
				case 'clipart_bases':
					$this->cliparts->set_bases(
						absint( $text( 'asset_id' ) ),
						'all' === $text( 'clipart_scope' ) ? null : array_map( 'intval', array_filter( is_array( $input['clipart_bases'] ?? null ) ? $input['clipart_bases'] : array(), 'is_numeric' ) )
					);

					return BaseProductsPage::cliparts_url( 'clipart_changed' );
				case 'clipart_delete':
				case 'clipart_retire':
					$this->cliparts->retire( absint( $text( 'asset_id' ) ) );

					return BaseProductsPage::cliparts_url( 'clipart_retired' );
				default:
					return BaseProductsPage::url( 'error' );
			}
		} catch ( PrintfulException | GelatoException | ProdigiException | PrintifyException $e ) {
			return BaseProductsPage::url( $e->reason() );
		} catch ( PodbaseException $e ) {
			return 'podbase_check' === $do ? BaseProductsPage::edit_url( $id, $e->reason() ) : BaseProductsPage::url( $e->reason() );
		} catch ( DesignerException $e ) {
			if ( 'catalog_create' === $do ) {
				return BaseProductsPage::url( $e->reason() );
			}

			if ( str_starts_with( $do, 'clipart_' ) ) {
				return BaseProductsPage::cliparts_url( $e->reason() );
			}

			return DesignerException::BASE_UNKNOWN === $e->reason() ? BaseProductsPage::url( $e->reason() ) : BaseProductsPage::edit_url( $id, $e->reason() );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'Changing a base product or clipart failed.', array_merge( $e->context(), array( 'base_id' => $id ) ) );

			return BaseProductsPage::url( 'error' );
		}
	}

	/**
	 * The entered prices by size. The form sends each size's name as a value
	 * (`size_price_names[i]` beside `size_prices[i]`), because a multipart
	 * form escapes a quote in a field name (`8x12"` arrives as `8x12%22`).
	 * Without the names, `size_prices` is read as keyed by size.
	 *
	 * @param array<mixed> $input Request data.
	 * @return array<mixed>
	 */
	public static function entered_size_prices( array $input ): array {
		$prices = is_array( $input['size_prices'] ?? null ) ? $input['size_prices'] : array();
		$names  = $input['size_price_names'] ?? null;

		if ( ! is_array( $names ) ) {
			return $prices;
		}

		$entered = array();

		foreach ( $names as $index => $name ) {
			if ( is_string( $name ) && is_scalar( $prices[ $index ] ?? null ) ) {
				$entered[ $name ] = (string) $prices[ $index ];
			}
		}

		return $entered;
	}

	/**
	 * The sides of the form with their uploads. The empty "new side" is
	 * left out.
	 *
	 * @param array<mixed> $input Request data.
	 * @param array<mixed> $files Uploads.
	 * @return list<array<string, mixed>>
	 */
	private static function views( array $input, array $files ): array {
		$views = array();

		foreach ( is_array( $input['views'] ?? null ) ? $input['views'] : array() as $index => $view ) {
			if ( ! is_array( $view ) || ! is_int( $index ) ) {
				continue;
			}

			$value = static fn( string $key ): string => is_string( $view[ $key ] ?? null ) ? $view[ $key ] : '';

			if ( '' === $value( 'key' ) && '' === trim( $value( 'name' ) ) ) {
				continue;
			}

			$uploads = array();

			foreach ( array_merge( BaseView::LAYERS, array( BaseView::SCENE ) ) as $layer ) {
				$upload = $files[ 'layer_' . $index . '_' . $layer ] ?? null;

				if ( is_array( $upload ) ) {
					$uploads[ $layer ] = $upload;
				}
			}

			// A colour's own background (`layer_<side>_bg_<colour key>`).
			foreach ( $files as $name => $upload ) {
				$prefix = 'layer_' . $index . '_bg_';

				if ( is_string( $name ) && is_array( $upload ) && str_starts_with( $name, $prefix ) && BaseView::valid_layer( BaseView::color_layer( substr( $name, strlen( $prefix ) ) ) ) ) {
					$uploads[ BaseView::color_layer( substr( $name, strlen( $prefix ) ) ) ] = $upload;
				}
			}

			$views[] = array(
				'key'           => $value( 'key' ),
				'name'          => $value( 'name' ),
				'x'             => $value( 'x' ),
				'y'             => $value( 'y' ),
				'width'         => $value( 'width' ),
				'height'        => $value( 'height' ),
				'width_mm'      => $value( 'width_mm' ),
				'height_mm'     => $value( 'height_mm' ),
				'dpi'           => $value( 'dpi' ),
				'remove'        => '1' === $value( 'remove' ),
				'clear'         => array_values( array_filter( is_array( $view['clear'] ?? null ) ? $view['clear'] : array(), static fn( mixed $layer ): bool => is_string( $layer ) && BaseView::valid_layer( $layer ) ) ),
				'uploads'       => $uploads,
				'scene'         => $value( 'scene' ),
				'scene_preview' => $value( 'scene_preview' ),
			);

			if ( array_key_exists( 'small', $view ) ) {
				$views[ array_key_last( $views ) ]['small'] = $value( 'small' );
			}

			if ( array_key_exists( 'thread_pack', $view ) ) {
				$views[ array_key_last( $views ) ]['thread_pack'] = sanitize_key( $value( 'thread_pack' ) );
			}

			// Sent by the form's script: without it the side keeps its sizes.
			if ( '1' === $value( 'sized' ) ) {
				$views[ array_key_last( $views ) ]['sizes'] = array_values( array_filter( is_array( $view['sizes'] ?? null ) ? $view['sizes'] : array(), 'is_string' ) );
			}
		}

		return $views;
	}
}
