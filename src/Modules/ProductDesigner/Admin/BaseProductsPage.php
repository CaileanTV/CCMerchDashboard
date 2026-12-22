<?php
/**
 * Merch Dashboard → Base products.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseExtra;
use MerchBoard\Modules\ProductDesigner\Bases\BasePriceSchedule;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductService;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Bases\ShapeGroups;
use MerchBoard\Modules\ProductDesigner\Bases\WeightRules;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\Files\Clipart;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogImport;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogRenderer;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoException;
use MerchBoard\Modules\ProductDesigner\Providers\ImageProbe;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelSides;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModels;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyShapes;
use MerchBoard\Modules\ProductDesigner\Providers\ShapeMeasure;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyTemplates;
use MerchBoard\Modules\ProductDesigner\Providers\SizeUnits;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiApi;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulException;
use MerchBoard\Modules\ProductDesigner\Rest\MeDesignerController;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;
use MerchBoard\Modules\WooCommerce\Pricing\PricingMath;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;

defined( 'ABSPATH' ) || exit;

/**
 * The base products and cliparts of the product designer (step 30.6,
 * ADR-080 pkt. 2), for `merchboard_manage_designer`:
 *
 * - **Base products:** the list (status, price, colours, sizes, sides,
 *   version, designs) and the form: name, description, base price incl. VAT,
 *   default category, colours, sizes and per side the template layers (PNG)
 *   and the print area in px, mm and dpi; activate, back to draft, delete.
 * - **Cliparts:** upload and delete.
 *
 * Every change goes through BaseProductActions; files are shown through
 * DesignerAssetDownload. PSD import follows in step 30.7, Printful and
 * Gelato in 30.12–30.13. From review 30.15 a new base product can be
 * searched and picked in Printful's or Gelato's catalog (read-only GET
 * requests; the provider's answers are escaped), and an imported one shows
 * its import's state, a failure's reason with "Try again" and, on request,
 * the provider's answers.
 */
final class BaseProductsPage {

	/**
	 * The page slug.
	 */
	/**
	 * Query argument: outcome code after a redirect.
	 */
	public const RESULT_ARG = 'merchboard_base_result';

	/**
	 * `admin_menu` priority: after "News" (28), with "Campaigns" (29).
	 */
	public const PRIORITY = 29;

	/**
	 * The admin-ajax action with an import's status.
	 */
	public const STATUS_ACTION = 'merchboard_base_import_status';

	/**
	 * The admin-ajax action of the bar of the photos from the provider.
	 */
	public const PHOTO_STATUS_ACTION = 'merchboard_base_photo_status';

	/**
	 * The most colour photos of one request; PHP's own limit may be lower.
	 */
	private const PHOTOS_PER_REQUEST = 10;

	/**
	 * Seconds without a round before a running import is shown as stuck.
	 */
	private const STALE_IMPORT = 300;

	/**
	 * Constructor.
	 *
	 * @param BaseProductRepository   $bases    Base products.
	 * @param DesignerAssetRepository $assets   File records.
	 * @param int                     $decimals   Store price decimals.
	 * @param string                  $currency   Store currency.
	 * @param string                  $plugin_dir Plugin directory with a trailing slash (the PSD import bundle).
	 * @param string                  $plugin_url Plugin URL with a trailing slash.
	 * @param bool                    $printful_ready Whether a Printful token is stored.
	 * @param bool                    $gelato_ready   Whether a Gelato key and store are stored.
	 * @param CatalogImport|null      $catalog        The catalog import (review 30.15).
	 * @param PrintfulCatalog|null    $printful       Printful's catalog.
	 * @param GelatoCatalog|null      $gelato         Gelato's catalogs and templates.
	 * @param ProdigiCatalog|null     $prodigi        Prodigi's catalogue.
	 * @param bool                    $prodigi_ready  Whether a Prodigi key is stored.
	 * @param PrintifyCatalog|null    $printify       Printify's catalog.
	 * @param bool                    $printify_ready Whether a Printify token is stored.
	 * @param CreatorRepository|null  $creators       The creators, for the access to a base product (phase 80).
	 * @param PodbaseCatalog|null     $podbase        Podbase's catalog (step 85.3).
	 */
	public function __construct( private BaseProductRepository $bases, private DesignerAssetRepository $assets, private int $decimals, private string $currency, private string $plugin_dir = '', private string $plugin_url = '', private bool $printful_ready = false, private bool $gelato_ready = false, private ?CatalogImport $catalog = null, private ?PrintfulCatalog $printful = null, private ?GelatoCatalog $gelato = null, private ?ProdigiCatalog $prodigi = null, private bool $prodigi_ready = false, private ?PrintifyCatalog $printify = null, private bool $printify_ready = false, private ?CreatorRepository $creators = null, private ?PodbaseCatalog $podbase = null ) {
	}

	/**
	 * WordPress entry point of the import's status (logged-in users only).
	 */
	public function handle_status(): void {
		// The nonce is verified in import_status() before any input is used.
		$result = $this->import_status( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in import_status().

		if ( 200 === $result['status'] ) {
			wp_send_json_success( $result['data'] );
		}

		wp_send_json_error( null, $result['status'] );
	}

	/**
	 * An import's status as escaped HTML. Order of checks: capability → nonce.
	 *
	 * @param array<mixed> $input Unslashed request data (`base`, `nonce`).
	 * @return array{status: int, data: array{state?: string, html?: string}}
	 */
	public function import_status( array $input ): array {
		$nonce = is_scalar( $input['nonce'] ?? null ) ? (string) $input['nonce'] : '';

		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) || 1 !== wp_verify_nonce( $nonce, self::STATUS_ACTION ) ) {
			return array(
				'status' => 403,
				'data'   => array(),
			);
		}

		$base_id = absint( is_scalar( $input['base'] ?? null ) ? $input['base'] : 0 );

		try {
			$import = $this->bases->import( $base_id );
		} catch ( DatabaseException ) {
			$import = null;
		}

		if ( null === $import ) {
			return array(
				'status' => 404,
				'data'   => array(),
			);
		}

		return array(
			'status' => 200,
			'data'   => array(
				'state' => $import['state'],
				'html'  => self::import_progress( $import['state'], $import['data'], $base_id ),
			),
		);
	}

	/**
	 * The list's URL.
	 *
	 * @param string $result Outcome code.
	 */
	public static function url( string $result = '' ): string {
		return self::page_url( array(), $result );
	}

	/**
	 * The form's URL: a new base product, or one to change.
	 *
	 * @param int    $id     Base product; 0 for a new one.
	 * @param string $result Outcome code.
	 */
	public static function edit_url( int $id = 0, string $result = '' ): string {
		return self::page_url( $id > 0 ? array( 'base' => $id ) : array( 'view' => 'new' ), $result );
	}

	/**
	 * Printify's catalog's URL (2.16.4).
	 *
	 * @param string $result Outcome code.
	 */
	public static function printify_url( string $result = '' ): string {
		return self::page_url(
			array(
				'view'   => 'new',
				'source' => PrintifyCatalog::SOURCE,
			),
			$result
		);
	}

	/**
	 * The cliparts tab's URL.
	 *
	 * @param string $result Outcome code.
	 */
	public static function cliparts_url( string $result = '' ): string {
		return self::page_url( array( 'view' => 'cliparts' ), $result );
	}

	/**
	 * The row of photos per model of a Printify base product (phase 82, ADR-144).
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 */
	private static function render_printify_models( BaseProduct $base, array $provider ): void {
		$order   = PrintifyModels::order( $provider );
		$cameras = array_values( array_unique( array_merge( array_map( 'strval', array_keys( is_array( $provider['printify_thumbs'] ?? null ) ? $provider['printify_thumbs'] : array() ) ), is_array( $provider['printify_cameras'] ?? null ) ? array_map( 'strval', $provider['printify_cameras'] ) : array(), $order ) ) );
		sort( $cameras );

		echo '<tr><th scope="row">' . esc_html__( 'Photos per model', 'merchboard' ) . '</th><td><input type="hidden" name="printify_models_shown" value="1">';
		echo '<p><label><input type="checkbox" name="printify_models" value="1"' . checked( PrintifyModels::enabled( $provider ), true, false ) . '> ' . esc_html__( 'Show each size\'s own photo (e.g. each phone model) in the catalog and on the shop\'s variations', 'merchboard' ) . '</label></p>';
		echo '<p>' . esc_html__( 'Camera of each model\'s photo, in order:', 'merchboard' ) . '</p><ol>';

		for ( $index = 0; $index < PrintifyModels::MAX_ORDER; $index++ ) {
			$current = $order[ $index ] ?? '';

			/* translators: %d: place in the order, from 1. */
			echo '<li><select name="printify_main[]" aria-label="' . esc_attr( sprintf( __( 'Camera %d', 'merchboard' ), $index + 1 ) ) . '"><option value="">' . esc_html__( '(none)', 'merchboard' ) . '</option>';

			foreach ( $cameras as $camera ) {
				echo '<option value="' . esc_attr( $camera ) . '"' . selected( $current, $camera, false ) . '>' . esc_html( ucfirst( str_replace( array( '-', '_' ), ' ', $camera ) ) ) . '</option>';
			}

			echo '</select></li>';
		}

		echo '</ol>';

		$made = PrintifyModelPhotos::summary( $base );

		if ( null !== $made ) {
			/* translators: 1: models with a photo, 2: models. */
			echo '<p>' . esc_html( sprintf( __( 'Catalog photos per model: %1$d of %2$d models.', 'merchboard' ), $made['done'], $made['total'] ) ) . ( PrintifyModelPhotos::RUNNING === $made['state'] ? ' ' . esc_html__( 'Being made…', 'merchboard' ) : '' ) . '</p>';
		}

		echo '<p class="description">' . esc_html__( 'Each model shows the first camera of the list it has; a model with none of them shows Printify\'s own main photo. A value of the extra choice (e.g. with a screen protector) with none of them shows the photo of the same model without it, never its packaging. The list of cameras grows once the catalog photos per model are made. Applies to designs sent in from now on.', 'merchboard' ) . '</p></td></tr>';
	}

	/**
	 * The shape of each phone model (phase 84, ADR-146): the list with each
	 * model's shape and state, approving, measuring again, the editor of
	 * the administrator's own shape, Printify's ZIP of templates and the
	 * merge of phase 83's sides of shapes.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 */
	private static function render_model_shapes( BaseProduct $base, array $provider ): void {
		$sides = ModelFrames::sides( $base, $base->source );
		// Step 85.4: Podbase's shapes come from the pack; nothing is measured.
		$pack   = PodbaseCatalog::SOURCE === $base->source;
		$merge  = PrintifyModelSides::mergeable( $base, $provider );
		$shapes = ModelShapes::all( $provider );
		$notes  = ModelShapes::notes( $provider );
		$action = '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';

		if ( array() === $sides && array() === $merge ) {
			return;
		}

		echo '<hr><h3 id="merchboard-model-shapes">' . esc_html__( 'Shapes of the models', 'merchboard' ) . '</h3>';

		if ( array() !== $merge ) {
			echo '<p>' . esc_html__( 'This base product was imported with a side per shape of print area. Merge them into one side, where creators design once and check and adjust the design per model. Drafts are moved onto the new side when they are opened; products already in the shop keep their files.', 'merchboard' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $action . '<input type="hidden" name="do" value="model_sides_merge">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Merge the sides of shapes', 'merchboard' ) . '</button></p></form>';

			return;
		}

		echo '<p class="description">' . esc_html( $pack ? __( 'Creators see a model\'s shape (camera hole, edges, safe area) over the design once it is approved; a model without one shows a plain outline. The shapes come from the provider\'s layouts, which come with the plugin, or are drawn here. Your own shapes are never replaced.', 'merchboard' ) : __( 'Creators see a model\'s shape (camera hole, edges, safe area) over the design once it is approved; a model without one shows a plain outline. Shapes are measured from the provider\'s photos after an import, traced from a ZIP of templates or drawn here. Your own shapes are never replaced.', 'merchboard' ) ) . '</p>';

		$running = $pack ? null : PrintifyShapes::summary( $base );

		if ( null !== $running ) {
			/* translators: 1: models measured, 2: models to measure. */
			$line = sprintf( __( 'Measurement: %1$d of %2$d models.', 'merchboard' ), $running['done'], $running['total'] );

			if ( PrintifyShapes::RUNNING === $running['state'] ) {
				$line .= ' ' . __( 'Being measured…', 'merchboard' );
			} elseif ( PrintifyShapes::FAILED === $running['state'] ) {
				$line .= ' ' . __( 'It stopped; measure again to finish.', 'merchboard' );
			}

			echo '<p>' . esc_html( $line ) . '</p>';
		}

		$models = array();

		foreach ( $sides as $view ) {
			foreach ( $view->formats as $size => $format ) {
				$models[ (string) $size ] = array(
					'size'      => (string) $size,
					'width_mm'  => $format['width_mm'],
					'height_mm' => $format['height_mm'],
					'shape'     => $shapes[ (string) $size ] ?? null,
				);
			}
		}

		$states  = array(
			'approved'            => __( 'Approved', 'merchboard' ),
			'unapproved'          => __( 'Awaiting approval', 'merchboard' ),
			ModelShapes::UNSURE   => __( 'Missing shape (the measurement was unsure)', 'merchboard' ),
			ModelShapes::NO_FRONT => __( 'Missing shape (no photo from the front)', 'merchboard' ),
			ModelShapes::FAILED   => __( 'Missing shape (the measurement failed)', 'merchboard' ),
			'missing'             => __( 'Missing shape', 'merchboard' ),
		);
		$sources = array(
			ModelShapes::MANUAL   => __( 'Your own', 'merchboard' ),
			ModelShapes::MEASURED => __( 'Measured', 'merchboard' ),
			ModelShapes::TEMPLATE => __( 'From templates', 'merchboard' ),
		);
		$counts  = array_count_values( array_map( static fn( array $model ): string => ModelShapes::state( $model['shape'], $notes[ $model['size'] ] ?? null ), $models ) );

		/* translators: 1: approved shapes, 2: shapes awaiting approval, 3: models without a shape. */
		echo '<p><strong>' . esc_html( sprintf( __( '%1$d approved, %2$d awaiting approval, %3$d without a shape.', 'merchboard' ), $counts['approved'] ?? 0, $counts['unapproved'] ?? 0, count( $models ) - ( $counts['approved'] ?? 0 ) - ( $counts['unapproved'] ?? 0 ) ) ) . '</strong></p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $action . '<input type="hidden" name="do" value="model_shapes">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<div style="max-height:32em;overflow:auto"><table class="widefat striped"><thead><tr><td class="check-column"></td><th>' . esc_html__( 'Model', 'merchboard' ) . '</th><th>' . esc_html__( 'Shape', 'merchboard' ) . '</th><th>' . esc_html__( 'State', 'merchboard' ) . '</th><th>' . esc_html__( 'Source', 'merchboard' ) . '</th><th>' . esc_html__( 'Template', 'merchboard' ) . '</th></tr></thead><tbody>';

		foreach ( $models as $model ) {
			$state = ModelShapes::state( $model['shape'], $notes[ $model['size'] ] ?? null );

			echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="sizes[]" value="' . esc_attr( $model['size'] ) . '" aria-label="' . esc_attr( $model['size'] ) . '"></th>';
			echo '<td>' . esc_html( $model['size'] ) . '<br><span class="description">' . esc_html( sprintf( '%s × %s mm', number_format_i18n( $model['width_mm'], 1 ), number_format_i18n( $model['height_mm'], 1 ) ) ) . '</span></td>';
			echo '<td>' . ModelShapes::svg( $model['shape'], $model['width_mm'], $model['height_mm'], 64 ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Our own SVG of numbers.
			$why = ModelShapes::UNSURE === $state ? ( $running['why'][ $model['size'] ] ?? null ) : null;
			echo '<td>' . esc_html( $states[ $state ] ?? $state );

			if ( is_array( $why ) && array() !== $why ) {
				// Which check failed (phase 84): at least 5 lines each way, straying at most 1.5 px or 3 % of the spacing, the scales within 2 % (6 % on a turned photo), 35–80 % shown, a hole.
				/* translators: 1: lines across, 2: lines down, 3: straying in photo pixels, 4: the most straying, 5: skew in per cent, 6: the most skew in per cent, 7: share shown in per cent, 8: holes. */
				echo '<br><span class="description">' . esc_html( sprintf( __( 'Lines %1$d across and %2$d down (at least 5), straying %3$s px (at most %4$s), skew %5$s %% (at most %6$s), %7$s %% shown (35–80), %8$d holes (at least 1).', 'merchboard' ), (int) ( $why['lines_x'] ?? 0 ), (int) ( $why['lines_y'] ?? 0 ), number_format_i18n( (float) ( $why['stray'] ?? 0 ), 2 ), number_format_i18n( (float) ( $why['most_stray'] ?? ShapeMeasure::MAX_STRAY ), 1 ), number_format_i18n( 100 * (float) ( $why['skew'] ?? 0 ), 1 ), number_format_i18n( 100 * (float) ( $why['most_skew'] ?? ShapeMeasure::MAX_SKEW ), 0 ), number_format_i18n( 100 * (float) ( $why['shown'] ?? 0 ), 0 ), (int) ( $why['holes'] ?? 0 ) ) ) . '</span>';
			}

			echo '</td>';
			echo '<td>' . esc_html( null === $model['shape'] ? '–' : ( $sources[ $model['shape']['source'] ] ?? '' ) ) . '</td>';
			echo '<td><a href="' . esc_url( ModelTemplateDownload::url( $base->id ?? 0, $model['size'], 'png' ) ) . '">PNG</a> · <a href="' . esc_url( ModelTemplateDownload::url( $base->id ?? 0, $model['size'], 'svg' ) ) . '">SVG</a></td></tr>';
		}

		echo '</tbody></table></div>';
		echo '<p><button type="submit" class="button" name="shapes_do" value="approve">' . esc_html__( 'Approve the chosen', 'merchboard' ) . '</button> ';
		echo '<button type="submit" class="button button-primary" name="shapes_do" value="approve_all">' . esc_html__( 'Approve all', 'merchboard' ) . '</button> ';
		if ( $pack ) {
			echo '</p></form>';
		} else {
			echo '<button type="submit" class="button" name="shapes_do" value="measure">' . esc_html__( 'Measure shapes again', 'merchboard' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Measuring again takes the chosen models, or every model when none is chosen; it replaces measured and traced shapes, never your own. It makes a temporary product at Printify that is deleted again.', 'merchboard' ) . '</p></form>';
		}
		// Some cases print around their edges (the owner's note 2026-12-22): outside the outline is printed, not cut.
		$wrap  = $provider['model_wrap'] ?? null;
		$found = ModelShapes::says_wrap( $base->name . ' ' . $base->description );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $action . '<input type="hidden" name="do" value="model_wrap">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><label>' . esc_html__( 'The print wraps around the edges', 'merchboard' ) . ' <select name="model_wrap">';
		echo '<option value="auto"' . selected( null, $wrap, false ) . '>' . esc_html( $found ? __( 'Automatic (yes: the description says so)', 'merchboard' ) : __( 'Automatic (no: the description does not say so)', 'merchboard' ) ) . '</option>';
		echo '<option value="on"' . selected( true, $wrap, false ) . '>' . esc_html__( 'Yes', 'merchboard' ) . '</option>';
		echo '<option value="off"' . selected( false, $wrap, false ) . '>' . esc_html__( 'No', 'merchboard' ) . '</option>';
		echo '</select></label> <button type="submit" class="button">' . esc_html__( 'Save', 'merchboard' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'On a case printed around its edges, what lies outside a model\'s outline is printed on the edge, not cut away: creators and the templates show it lighter, and the checks keep text the safe distance inside the outline.', 'merchboard' ) . '</p></form>';
		// Our own templates (owner's wish 2026-12-22): drawn from the shapes, for every model, without text.
		echo '<p><a class="button" href="' . esc_url( ModelTemplateDownload::url( $base->id ?? 0 ) ) . '">' . esc_html__( 'Download all templates (ZIP)', 'merchboard' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Our own templates of every model in its print size at 300 dpi, drawn from the shapes above (the plain outline for a model without one) and without any text: what is not printed and the camera holes are shaded, the safe distance is a dashed red line. The PNG is see-through where it is printed, so it can lie over a design.', 'merchboard' ) . '</p>';

		// The editor (base-products-admin.ts) shows the form; without it, the shapes are approved or measured only.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-merchboard-shape-editor="' . esc_attr( (string) wp_json_encode( array_values( $models ) ) ) . '" hidden>' . $action . '<input type="hidden" name="do" value="model_shape"><input type="hidden" name="shape" value="">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<h4>' . esc_html__( 'Draw a model\'s shape', 'merchboard' ) . '</h4></form>';

		$unmatched = PrintifyTemplates::unmatched( $provider );

		echo '<h4 id="merchboard-printify-templates">' . esc_html__( 'Templates (optional)', 'merchboard' ) . '</h4>';
		echo '<p class="description">' . esc_html__( 'Printify offers a ZIP of templates on many products\' pages (a PNG per phone model). Each file that matches a model by name and pixels is traced into its shape, to approve as any other. The pictures are not kept.', 'merchboard' ) . '</p>';

		if ( null !== $unmatched && array() !== $unmatched ) {
			echo '<details><summary>' . esc_html( sprintf( /* translators: %d: number of files. */ __( 'Files that matched no model by name and pixels (%d)', 'merchboard' ), count( $unmatched ) ) ) . '</summary><p>' . esc_html( implode( ', ', $unmatched ) ) . '</p></details>';
		}

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $action . '<input type="hidden" name="do" value="printify_templates">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><label>' . esc_html__( 'Link to the ZIP', 'merchboard' ) . ' <input type="url" name="templates_url" class="regular-text" placeholder="https://images.printify.com/api/catalog/…"></label></p>';
		/* translators: %s: largest file size, e.g. "25 MB". */
		echo '<p><label>' . esc_html( sprintf( __( 'Or the ZIP itself (at most %s)', 'merchboard' ), size_format( DesignerFiles::max_bytes() ) ) ) . ' <input type="file" name="templates_zip" accept=".zip,application/zip"></label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Read templates', 'merchboard' ) . '</button>';

		if ( null !== $unmatched ) {
			echo ' <button type="submit" class="button" name="templates_remove" value="1">' . esc_html__( 'Forget the list of files', 'merchboard' ) . '</button>';
		}

		echo '</p></form>';
	}

	/**
	 * What a planned price increase raises, in words.
	 *
	 * @param array{at: int, base: int|null, large: int|null, small: int|null, sizes: array<string, int>, large_sides: list<string>, extras: array<string, int>, scheduled_at: int} $planned  The plan.
	 * @param string                                                                                                                                                                $currency Currency.
	 * @param BaseExtra|null                                                                                                                                                        $extra    The base product's third choice (phase 81).
	 */
	private static function planned_prices( array $planned, string $currency, ?BaseExtra $extra = null ): string {
		$parts = array();

		if ( null !== $planned['base'] ) {
			/* translators: 1: price, 2: currency. */
			$parts[] = sprintf( __( 'base price %1$s %2$s', 'merchboard' ), SalesAmount::format( $planned['base'] ), $currency );
		}

		foreach ( $planned['sizes'] as $size => $units ) {
			/* translators: 1: size, 2: price, 3: currency. */
			$parts[] = sprintf( __( 'size %1$s %2$s %3$s', 'merchboard' ), $size, SalesAmount::format( $units ), $currency );
		}

		if ( null !== $planned['large'] ) {
			/* translators: 1: price, 2: currency. */
			$parts[] = sprintf( __( 'extra large area %1$s %2$s', 'merchboard' ), SalesAmount::format( $planned['large'] ), $currency );
		}

		if ( null !== $planned['small'] ) {
			/* translators: 1: price, 2: currency. */
			$parts[] = sprintf( __( 'extra small area %1$s %2$s', 'merchboard' ), SalesAmount::format( $planned['small'] ), $currency );
		}

		if ( array() !== $planned['large_sides'] ) {
			/* translators: %s: side keys. */
			$parts[] = sprintf( __( 'sides that become large areas: %s', 'merchboard' ), implode( ', ', $planned['large_sides'] ) );
		}

		foreach ( $planned['extras'] as $key => $units ) {
			$value = $extra?->value( $key );

			if ( null !== $value ) {
				/* translators: 1: choice, e.g. Screen protector, 2: value, e.g. With, 3: surcharge, 4: currency. */
				$parts[] = sprintf( __( '%1$s "%2$s" +%3$s %4$s', 'merchboard' ), $extra->name, $value['name'], SalesAmount::format( $units ), $currency );
			}
		}

		return implode( '; ', $parts );
	}

	/**
	 * Message and notice type for an outcome code; null for unknown codes.
	 *
	 * @param string $code Outcome code.
	 * @return array{0: string, 1: string}|null
	 */
	public static function result_message( string $code ): ?array {
		$size = size_format( DesignerFiles::max_bytes() );

		return match ( $code ) {
			'saved'                                 => array( __( 'The base product was saved. A new base price reaches the designer products in the shop in the background.', 'merchboard' ), 'success' ),
			'templates_read'                        => array( __( 'The templates were read. The shapes traced from them await your approval below.', 'merchboard' ), 'success' ),
			'templates_removed'                     => array( __( 'The list of files without a model was forgotten. The shapes stay.', 'merchboard' ), 'success' ),
			'shapes_measuring'                      => array( __( 'The shapes are being measured in the background. Reload the page in a few minutes.', 'merchboard' ), 'success' ),
			'shapes_nothing'                        => array( __( 'There was nothing to approve or measure.', 'merchboard' ), 'warning' ),
			'shapes_approved'                       => array( __( 'The shapes were approved. Creators see them in the designer.', 'merchboard' ), 'success' ),
			'wrap_saved'                            => array( __( 'Saved. Creators see the edge of the models as you chose.', 'merchboard' ), 'success' ),
			'shape_saved'                           => array( __( 'Your shape of the model was saved and approved.', 'merchboard' ), 'success' ),
			'shape_removed'                         => array( __( 'The model\'s shape was removed. Creators see a plain outline until it gets a new one.', 'merchboard' ), 'success' ),
			'sides_merged'                          => array( __( 'The sides were merged. The shapes of the models are being measured.', 'merchboard' ), 'success' ),
			'templates_unreadable'                  => array( __( 'The templates could not be read. Give the link of the ZIP from Printify\'s product page or the ZIP itself.', 'merchboard' ), 'error' ),
			'templates_unmatched'                   => array( __( 'No file of the ZIP matched a model by name and pixels. Nothing was changed.', 'merchboard' ), 'error' ),
			'price_scheduled'                       => array( __( 'The base product was saved. Prices that go up apply in 14 days, and the creators who design on it were told; everything else applies now.', 'merchboard' ), 'warning' ),
			'price_cancelled'                       => array( __( 'The planned price increase was cancelled.', 'merchboard' ), 'success' ),
			'price_applied'                         => array( __( 'The new prices are set; products in the shop follow.', 'merchboard' ), 'success' ),
			'price_not_planned'                     => array( __( 'Nothing was changed: no price increase is planned.', 'merchboard' ), 'warning' ),
			'catalog_photos_started'                => array( __( 'The provider makes the photos of the blank product now. Reload the page in a minute.', 'merchboard' ), 'success' ),
			'catalog_photos_test_started'           => array( __( 'Prodigi makes the mockups of the visible test sheet now. Follow them under "Photos from the provider".', 'merchboard' ), 'success' ),
			'catalog_photos_unavailable'            => array( __( 'The photos cannot be fetched: the provider is not set up, or the base product is retired or has no colours.', 'merchboard' ), 'warning' ),
			'catalog_photos_all_started'            => array( __( 'The providers make the photos of the base products that lacked them. It takes a few minutes.', 'merchboard' ), 'success' ),
			'catalog_image_saved'                   => array( __( 'The catalog image was saved. Creators see it in the catalog instead of the drawn product.', 'merchboard' ), 'success' ),
			'catalog_image_removed'                 => array( __( 'The catalog image was removed. Creators see the product drawn in its default colour again.', 'merchboard' ), 'success' ),
			'photo_moved'                           => array( __( 'The order of the mockups was saved. It is used for designs sent from now on.', 'merchboard' ), 'success' ),
			'product_names_none'                    => array( __( 'No designer product uses this base product, so there was no name to update.', 'merchboard' ), 'info' ),
			'product_names_started'                 => array( __( 'The designer products get the base product\'s current name in the background, in the shop too. The creators\' names and additions stay.', 'merchboard' ), 'success' ),
			DesignerException::NAMES_UNAVAILABLE    => array( __( 'The product names cannot be updated: the background jobs of WooCommerce are not available.', 'merchboard' ), 'error' ),
			'bleed_fetched'                         => array( __( 'The bleed was fetched from Gelato. Creators see where each size can be cut off.', 'merchboard' ), 'success' ),
			'activated'                             => array( __( 'The base product is active: creators can design on it.', 'merchboard' ), 'success' ),
			'deactivated'                           => array( __( 'The base product is a draft again: creators cannot start new designs on it. Products in the shop are not affected.', 'merchboard' ), 'success' ),
			'deleted'                               => array( __( 'The base product was deleted.', 'merchboard' ), 'success' ),
			'importing'                             => array( __( 'The base product was created as a draft. Its photos and print areas are imported in the background; this takes a few minutes.', 'merchboard' ), 'success' ),
			DesignerException::BASE_PICK            => array( __( 'Tick at least one colour, one size and one side.', 'merchboard' ), 'error' ),
			DesignerException::IMPORT_RUNNING       => array( __( 'The base product is being imported. Wait until the import is done.', 'merchboard' ), 'error' ),
			PrintfulException::NOT_CONFIGURED       => array( __( 'Printful is switched off or has no API token.', 'merchboard' ), 'error' ),
			PrintfulException::UNAUTHORIZED         => array( __( 'Printful refused the API token. Enter a new one under Settings → Product designer.', 'merchboard' ), 'error' ),
			PrintfulException::NOT_FOUND            => array( __( 'Printful does not know that product.', 'merchboard' ), 'error' ),
			PrintfulException::RATE_LIMITED         => array( __( 'Printful asks us to wait a minute. Please try again shortly.', 'merchboard' ), 'error' ),
			PrintfulException::INVALID              => array( __( 'The Printful product has no variants or print files that can be used.', 'merchboard' ), 'error' ),
			PrintfulException::FAILED               => array( __( 'Printful could not be reached. Please try again later.', 'merchboard' ), 'error' ),
			PrintfulException::NOT_IN_EU            => array( __( 'No variant of this product is in stock in Europe, so it cannot be offered.', 'merchboard' ), 'error' ),
			PrintfulException::UNSUPPORTED          => array( __( 'Knitted products cannot be designed yet.', 'merchboard' ), 'error' ),
			PrintfulException::V2_REQUIRED          => array( __( 'An all-over product can only be imported through Printful\'s newest API, which failed. Please try again later.', 'merchboard' ), 'error' ),
			GelatoException::NOT_CONFIGURED         => array( __( 'Gelato is switched off or has no API key or store id.', 'merchboard' ), 'error' ),
			GelatoException::UNAUTHORIZED           => array( __( 'Gelato refused the API key. Enter a new one under Settings → Product designer.', 'merchboard' ), 'error' ),
			GelatoException::NOT_FOUND              => array( __( 'Gelato does not know that template id.', 'merchboard' ), 'error' ),
			GelatoException::RATE_LIMITED           => array( __( 'Gelato asks us to wait a minute. Please try again shortly.', 'merchboard' ), 'error' ),
			GelatoException::INVALID                => array( __( 'The Gelato template has no usable variants or image placeholders.', 'merchboard' ), 'error' ),
			GelatoException::SAME_NAMES             => array( __( 'Several print areas of the Gelato template have an image with the same name, so only one of them could get the design. In Gelato, give each print area an image file with its own name (e.g. front.png, back.png) and import again.', 'merchboard' ), 'error' ),
			GelatoException::FAILED                 => array( __( 'Gelato could not be reached. Please try again later.', 'merchboard' ), 'error' ),
			PrintifyException::NOT_CONFIGURED       => array( __( 'Printify is switched off or has no access token.', 'merchboard' ), 'error' ),
			PrintifyException::UNAUTHORIZED         => array( __( 'Printify refused the access token. Enter a new one under Settings → Product designer.', 'merchboard' ), 'error' ),
			PrintifyException::NOT_FOUND            => array( __( 'Printify does not know that product or producer.', 'merchboard' ), 'error' ),
			PrintifyException::RATE_LIMITED         => array( __( 'Printify asks us to wait a minute. Please try again shortly.', 'merchboard' ), 'error' ),
			PrintifyException::INVALID              => array( __( 'The Printify product has no variants or print areas that can be used.', 'merchboard' ), 'error' ),
			PrintifyException::FAILED               => array( __( 'Printify could not be reached. Please try again later.', 'merchboard' ), 'error' ),
			PodbaseException::NOT_CONFIGURED        => array( __( 'Podbase is switched off or has no API key.', 'merchboard' ), 'error' ),
			PodbaseException::UNAUTHORIZED          => array( __( 'Podbase refused the API key. Enter a new one under Settings → Product designer.', 'merchboard' ), 'error' ),
			PodbaseException::RATE_LIMITED          => array( __( 'Podbase asks us to wait a minute. Please try again shortly.', 'merchboard' ), 'error' ),
			PodbaseException::INVALID               => array( __( 'The Podbase product has no phone models with a print size, or cannot be imported yet. Check the print sizes under Settings → Product designer.', 'merchboard' ), 'error' ),
			PodbaseException::FAILED                => array( __( 'Podbase could not be reached. Please try again later.', 'merchboard' ), 'error' ),
			'podbase_checked'                       => array( __( 'Podbase still has every model of the base product.', 'merchboard' ), 'success' ),
			'scenes_read'                           => array( __( 'The scenes were read. Models without a scene are not sold; they are listed below.', 'merchboard' ), 'success' ),
			'scenes_none'                           => array( __( 'The ZIP has no scene for the models of this base product. Is it the pack of another product?', 'merchboard' ), 'warning' ),
			'scenes_removed'                        => array( __( 'The scenes were removed. No model is sold until it has a scene again.', 'merchboard' ), 'success' ),
			'podbase_gone'                          => array( __( 'Podbase no longer has some models. They are switched off, and the products in the shop hide them in the background; they come back when Podbase has them again.', 'merchboard' ), 'warning' ),
			ProdigiException::NOT_CONFIGURED        => array( __( 'Prodigi is switched off or has no API key.', 'merchboard' ), 'error' ),
			ProdigiException::UNAUTHORIZED          => array( __( 'Prodigi refused the API key. Enter a new one under Settings → Product designer.', 'merchboard' ), 'error' ),
			ProdigiException::NOT_FOUND             => array( __( 'Prodigi does not know that product.', 'merchboard' ), 'error' ),
			ProdigiException::RATE_LIMITED          => array( __( 'Prodigi asks us to wait a minute. Please try again shortly.', 'merchboard' ), 'error' ),
			ProdigiException::INVALID               => array( __( 'The Prodigi product has no SKUs or print areas that can be used.', 'merchboard' ), 'error' ),
			ProdigiException::FAILED                => array( __( 'Prodigi could not be reached. Please try again later.', 'merchboard' ), 'error' ),
			ProdigiException::NO_SKUS               => array( __( 'Prodigi\'s catalogue lists no SKUs for this product, so it cannot be made. Ask Prodigi whether it can still be ordered.', 'merchboard' ), 'error' ),
			ProdigiException::NO_MOCKUPS            => array( __( 'No variant of this Prodigi product has mockups by the mockup list, so it cannot be a base product. If Prodigi added variants, run the mockup list again.', 'merchboard' ), 'error' ),
			ProdigiException::NO_REGION             => array( __( 'None of the ticked variants is made in the chosen production locations. Choose more locations, "Prefer the chosen", or other variants.', 'merchboard' ), 'error' ),
			DesignerException::PRODIGI_REGIONS      => array( __( 'Choose at least one production location. Nothing was saved.', 'merchboard' ), 'error' ),
			DesignerException::PRODIGI_SKUS         => array( __( 'Keep at least one variant in use. Nothing was saved.', 'merchboard' ), 'error' ),
			'access_saved'                          => array( __( 'The access for creators was saved.', 'merchboard' ), 'success' ),
			'extra_scheduled'                       => array( __( 'The extra choice was saved. Surcharges that go up apply in 14 days, and the creators who design on it were told; everything else applies now.', 'merchboard' ), 'warning' ),
			'extra_saved'                           => array( __( 'The extra choice was saved. Products in the shop get their variations and prices in the background.', 'merchboard' ), 'success' ),
			DesignerException::BASE_EXTRA_TOO_MANY  => array( __( 'The extra choice was not saved: a product in the shop would get more variants than one product can have. Limit the sizes of the values.', 'merchboard' ), 'error' ),
			DesignerException::BASE_EXTRA_CHOICE    => array( __( 'Check the extra choice: it needs a name and 2–10 values with different names, prices of at least 0, and at least one size for each value after the first.', 'merchboard' ), 'error' ),
			'printify_place_saved'                  => array( __( 'The producer\'s country was saved. The EU filter uses it at once.', 'merchboard' ), 'success' ),
			'printify_place_invalid'                => array( __( 'Choose a producer and a country in the EU.', 'merchboard' ), 'error' ),
			'regions_saved'                         => array( __( 'The production locations were saved. Products in the shop show or hide their variants in the background.', 'merchboard' ), 'success' ),
			'skus_saved'                            => array( __( 'The variants in use were saved. Products in the shop show or hide them in the background.', 'merchboard' ), 'success' ),
			'fulfillment_checked'                   => array( __( 'Prodigi\'s quotes for a customer in Denmark are shown under Production location. No order was made.', 'merchboard' ), 'success' ),
			'retired'                              => array( __( 'The base product is retired. Its products are being taken out of the shop, and the creators are told.', 'merchboard' ), 'success' ),
			'retire_unconfirmed'                    => array( __( 'Tick the confirmation to retire the base product.', 'merchboard' ), 'error' ),
			DesignerException::BASE_RETIRED         => array( __( 'The base product is retired and cannot be changed.', 'merchboard' ), 'error' ),
			'clipart_added'                         => array( __( 'The clipart was added.', 'merchboard' ), 'success' ),
			'clipart_changed'                       => array( __( 'The products of the clipart were saved.', 'merchboard' ), 'success' ),
			'clipart_too_large'                     => array( __( 'The upload was larger than the server takes. Make the PSD smaller, or ask your host to raise post_max_size.', 'merchboard' ), 'error' ),
			'clipart_retired'                       => array( __( 'The clipart was removed. Designs that use it keep it, and new designs cannot choose it.', 'merchboard' ), 'success' ),
			DesignerException::BASE_NAME            => array( __( 'Enter a name of at most 191 characters.', 'merchboard' ), 'error' ),
			DesignerException::BASE_PRICE           => array( __( 'Enter a base price above 0 with at most the store\'s decimals.', 'merchboard' ), 'error' ),
			DesignerException::BASE_EXTRA           => array( __( 'Enter a price for extra design areas of at least 0 with at most the store\'s decimals.', 'merchboard' ), 'error' ),
			DesignerException::BASE_CATEGORY        => array( __( 'The category is not a product category.', 'merchboard' ), 'error' ),
			DesignerException::BASE_TAG             => array( __( 'A product tag no longer exists. Choose the tags again.', 'merchboard' ), 'error' ),
			DesignerException::BASE_WEIGHT          => array( __( 'Enter a weight in kg between 0.001 and 100, such as 0.35, or leave it empty.', 'merchboard' ), 'error' ),
			DesignerException::BASE_COLORS          => array( __( 'Enter one colour per line: a name and a colour code such as #1a2b3c. Names must differ.', 'merchboard' ), 'error' ),
			DesignerException::BASE_SIZES           => array( __( 'Sizes must differ and have at most 60 characters.', 'merchboard' ), 'error' ),
			DesignerException::BASE_VIEW            => array( __( 'Check the sides: each needs a unique name, a background or colour mask, a print area inside the template and a print size of 1–5000 mm at 72–600 dpi that gives a print file of at most 12000 pixels on the longest edge and 64 megapixels in all.', 'merchboard' ), 'error' ),
			DesignerException::BASE_LAYER_SIZE      => array( __( 'All layers of a side must have the same size in pixels.', 'merchboard' ), 'error' ),
			DesignerException::BASE_INCOMPLETE      => array( __( 'An active base product needs at least one colour, one size and one side.', 'merchboard' ), 'error' ),
			DesignerException::BASE_ACCESS          => array( __( 'Choose all creators, no creators or the chosen creators.', 'merchboard' ), 'error' ),
			DesignerException::BASE_UNKNOWN         => array( __( 'The base product no longer exists.', 'merchboard' ), 'error' ),
			DesignerException::BASE_IN_USE          => array( __( 'The base product has designs and cannot be deleted.', 'merchboard' ), 'error' ),
			DesignerException::THREAD_PACK          => array( __( 'The embroidery pack does not exist.', 'merchboard' ), 'error' ),
			DesignerException::CLIPART_NAME         => array( __( 'Enter a name of at most 100 characters for the clipart.', 'merchboard' ), 'error' ),
			DesignerException::CLIPART_BASES        => array( __( 'Choose the base products, or all of them.', 'merchboard' ), 'error' ),
			DesignerException::CLIPART_DEFINITION   => array( __( 'The clipart could not be read. Read the PSD again and save once more.', 'merchboard' ), 'error' ),
			DesignerException::CLIPART_UNKNOWN      => array( __( 'The clipart no longer exists.', 'merchboard' ), 'error' ),
			DesignerException::FILE_MISSING         => array( __( 'The file could not be uploaded. Please try again.', 'merchboard' ), 'error' ),
			/* translators: %s: largest file size, e.g. "25 MB". */
			DesignerException::FILE_TOO_LARGE       => array( sprintf( __( 'The image is too large: at most %s and 8000 × 8000 pixels.', 'merchboard' ), (string) $size ), 'error' ),
			DesignerException::FILE_TYPE            => array( __( 'Use PNG, JPG or WebP images; template layers must be PNG.', 'merchboard' ), 'error' ),
			DesignerException::NOT_AUTHORIZED       => array( __( 'You are not allowed to manage the product designer.', 'merchboard' ), 'error' ),
			'error'                                 => array( __( 'A technical error occurred. Nothing was changed.', 'merchboard' ), 'error' ),
			default                                 => null,
		};
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		// Read-only parameters; nothing is changed by this request.
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$id     = isset( $_GET['base'] ) ? absint( $_GET['base'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$code   = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = self::result_message( $code );

		if ( null !== $notice ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $notice[1] ), esc_html( $notice[0] ) );
		}

		if ( '' === $view && 0 === $id ) {
			echo '<p><a class="button" href="' . esc_url( self::edit_url() ) . '">' . esc_html__( 'New base product', 'merchboard' ) . '</a></p>';
		}

		try {
			if ( 'cliparts' === $view ) {
				$this->render_cliparts();
			} elseif ( 'new' === $view ) {
				$this->render_new();
			} elseif ( $id > 0 ) {
				$base = $this->bases->find( $id );

				if ( null === $base ) {
					echo '<p>' . esc_html__( 'The base product no longer exists.', 'merchboard' ) . '</p>';
				} else {
					$this->render_form( $base );
				}
			} else {
				$this->render_list();
			}
		} catch ( DatabaseException ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The product designer\'s data could not be read. Please try again later.', 'merchboard' ) . '</p></div>';
		}
	}

	/**
	 * The list.
	 *
	 * @throws DatabaseException When the base products cannot be read.
	 */
	private function render_list(): void {
		echo '<p>' . esc_html__( 'The products creators design on. The base price incl. VAT is what the company always keeps outside its own campaigns; the creator\'s profit comes on top. A base product is a draft until it is activated.', 'merchboard' ) . '</p>';

		$bases = $this->bases->all();

		if ( array() === $bases ) {
			echo '<p>' . esc_html__( 'No base products yet.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'merchboard' ) . '</th><th>' . esc_html__( 'Status', 'merchboard' ) . '</th><th>' . esc_html__( 'Base price', 'merchboard' ) . '</th><th>' . esc_html__( 'Colours', 'merchboard' ) . '</th><th>' . esc_html__( 'Sizes', 'merchboard' ) . '</th><th>' . esc_html__( 'Weight', 'merchboard' ) . '</th><th>' . esc_html__( 'Sides', 'merchboard' ) . '</th><th>' . esc_html__( 'Version', 'merchboard' ) . '</th><th>' . esc_html__( 'Designs', 'merchboard' ) . '</th></tr></thead><tbody>';

		// Phase 80 (ADR-142): who may start designs on each.
		$accesses = $this->bases->accesses();

		foreach ( $bases as $base ) {
			printf(
				'<tr><td><a href="%1$s"><strong>%2$s</strong></a></td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%10$s</td><td>%7$s</td><td>%8$s</td><td>%9$s</td></tr>',
				esc_url( self::edit_url( (int) $base->id ) ),
				esc_html( $base->name ),
				esc_html( self::status( $base->status ) . self::import_label( $this->bases->import( (int) $base->id )['state'] ?? CatalogImport::NONE ) . self::access_label( $accesses[ (int) $base->id ] ?? null ) ),
				esc_html( $this->money( $base->base_units ) . ' ' . $base->currency . ( $base->extra_side_units > 0 ? ' + ' . $this->money( $base->extra_side_units ) : '' ) . ( $base->small_side_units > 0 ? ' / ' . $this->money( $base->small_side_units ) : '' ) ),
				esc_html( (string) count( $base->colors ) ),
				esc_html( implode( ', ', $base->sizes ) ),
				esc_html( implode( ', ', array_map( static fn( BaseView $view ): string => $view->name, $base->views ) ) ),
				esc_html( (string) $base->version ),
				esc_html( (string) $this->bases->products( (int) $base->id ) ),
				// Phase 71: one without a weight stands out.
				null === $base->weight_grams ? '<strong style="color:#b32d2e">' . esc_html__( 'None', 'merchboard' ) . '</strong>' : esc_html( WeightRules::kg( $base->weight_grams ) . ' kg' )
			);
		}

		echo '</tbody></table>';

		// Phase 65: the provider's photos of the blank products, for every base product that lacks them.
		$lacking = count( array_filter( $bases, fn( BaseProduct $base ): bool => null !== $base->id && CatalogPhotos::stale( $base, $this->bases->provider( $base->id ) ) ) );

		if ( $lacking > 0 ) {
			echo '<h2>' . esc_html__( 'Photos from the providers', 'merchboard' ) . '</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
			/* translators: %d: number of base products. */
			echo esc_html( sprintf( _n( '%d imported base product lacks the provider\'s photos of the blank product.', '%d imported base products lack the provider\'s photos of the blank product.', $lacking, 'merchboard' ), $lacking ) ) . ' ';
			echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="catalog_photos_all"><input type="hidden" name="base_id" value="0">';
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Fetch the photos for all', 'merchboard' ) . '</button></p></form>';
		}

		// Phase 65: the pictures of the blank products that are missing or of an older template, for every base product at once.
		$waiting = array();

		foreach ( $bases as $base ) {
			if ( BaseProduct::RETIRED !== $base->status && array() !== BlankImages::stale( $base, null === $base->id ? null : $this->bases->provider( $base->id ) ) ) {
				$waiting[] = BlankImagesActions::urls( (int) $base->id );
			}
		}

		if ( array() !== $waiting && $this->enqueue_psd_import() ) {
			echo '<h2>' . esc_html__( 'Pictures in the catalog', 'merchboard' ) . '</h2>';
			echo '<div data-merchboard-blank-images data-bases="' . esc_attr( (string) wp_json_encode( $waiting ) ) . '">';
			/* translators: %d: number of base products. */
			echo '<p data-merchboard-blank-status role="status">' . esc_html( sprintf( _n( '%d base product lacks pictures of the blank product for the creators\' catalog.', '%d base products lack pictures of the blank product for the creators\' catalog.', count( $waiting ), 'merchboard' ), count( $waiting ) ) ) . '</p>';
			echo '<p><button type="button" class="button button-primary" data-merchboard-blank-redo>' . esc_html__( 'Make the missing pictures', 'merchboard' ) . '</button> <span class="description">' . esc_html__( 'Keep this page open until it is done.', 'merchboard' ) . '</span></p></div>';
		}
	}

	/**
	 * The form.
	 *
	 * @param BaseProduct|null $base The base product; null for a new one.
	 * @throws DatabaseException When its designs cannot be counted.
	 */
	private function render_form( ?BaseProduct $base ): void {
		$id      = (int) ( $base->id ?? 0 );
		$designs = null === $base ? 0 : $this->bases->products( $id );
		$colors  = implode( "\n", array_map( static fn( array $color ): string => $color['name'] . ' ' . $color['hex'], $base->colors ?? array() ) );
		$psd     = $this->enqueue_psd_import();

		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← All base products', 'merchboard' ) . '</a></p>';

		if ( null !== $base ) {
			/* translators: 1: status, 2: version, 3: number of designs. */
			echo '<p>' . esc_html( sprintf( __( 'Status: %1$s · Version %2$d · %3$d designs', 'merchboard' ), self::status( $base->status ), $base->version, $designs ) ) . '</p>';
		}

		$planned = null === $base ? null : BasePriceSchedule::scheduled( $id );

		if ( null !== $planned ) {
			$due  = $planned['at'] <= time();
			$date = (string) wp_date( (string) get_option( 'date_format' ), $planned['at'] );
			echo '<div class="notice notice-warning inline"><p>' . esc_html(
				$due
					? sprintf(
						/* translators: 1: date, 2: what goes up. */
						__( 'The planned price increase from %1$s has not been set yet: %2$s. It is set at the next check; "Change the price now" sets it at once.', 'merchboard' ),
						$date,
						self::planned_prices( $planned, $base->currency, $base->extra )
					)
					: sprintf(
						/* translators: 1: date, 2: what goes up. */
						__( 'A price increase is planned from %1$s: %2$s. Creators were told; the prices below apply until then.', 'merchboard' ),
						$date,
						self::planned_prices( $planned, $base->currency, $base->extra )
					)
			) . '</p>';

			// After the date it sets what the automatic check has not set yet; before the date it overrides the 14 days' notice.
			$confirm = $due
				? __( 'Set the new prices now? Products in the shop follow at once.', 'merchboard' )
				: __( 'Creators were promised 14 days\' notice of a price increase. Set the new prices now anyway? Products in the shop follow at once, and the creators are told.', 'merchboard' );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px" onsubmit="return confirm(this.dataset.confirm)" data-confirm="' . esc_attr( $confirm ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="price_now"><input type="hidden" name="base_id" value="' . esc_attr( (string) $id ) . '">';
			wp_nonce_field( BaseProductActions::ACTION );
			submit_button( __( 'Change the price now', 'merchboard' ), $due ? 'primary small' : 'secondary small', 'submit', false );
			echo '</form>';

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block">';
			echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="price_cancel"><input type="hidden" name="base_id" value="' . esc_attr( (string) $id ) . '">';
			wp_nonce_field( BaseProductActions::ACTION );
			submit_button( __( 'Cancel the planned price increase', 'merchboard' ), 'secondary small', 'submit', false );
			echo '</form></div>';
		}

		if ( null !== $base ) {
			$this->render_import( $base );
			$this->render_photo_order( $base );
		}

		if ( $designs > 0 ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Creators have designs on this base product. A new base price or template raises the version; the designer products are repriced in a later step, and sales already registered keep their amounts.', 'merchboard' ) . '</p></div>';
		}

		// What one request may hold, for the script that sends a side's colour photos in batches.
		$limits = ' data-photo-files="' . esc_attr( (string) min( self::PHOTOS_PER_REQUEST, max( 1, (int) ini_get( 'max_file_uploads' ) ) ) ) . '" data-photo-bytes="' . esc_attr( (string) wp_max_upload_size() ) . '" data-result-arg="' . esc_attr( self::RESULT_ARG ) . '"';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $limits . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="save">';
		echo '<input type="hidden" name="base_id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="merchboard-base-name">' . esc_html__( 'Name', 'merchboard' ) . '</label></th><td><input type="text" id="merchboard-base-name" name="name" class="regular-text" maxlength="191" required value="' . esc_attr( $base->name ?? '' ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="merchboard-base-description">' . esc_html__( 'Description', 'merchboard' ) . '</label></th><td><textarea id="merchboard-base-description" name="description" rows="4" class="large-text">' . esc_textarea( $base->description ?? '' ) . '</textarea></td></tr>';
		echo '<tr><th scope="row"><label for="merchboard-base-note">' . esc_html__( 'Note in the designer', 'merchboard' ) . '</label></th><td><textarea id="merchboard-base-note" name="note" rows="3" maxlength="1000" class="large-text">' . esc_textarea( $base->note ?? '' ) . '</textarea><p class="description">' . esc_html__( 'Shown to creators while they design this product. Leave it empty to show nothing.', 'merchboard' ) . '</p></td></tr>';
		/* translators: %s: currency code, e.g. "DKK". */
		echo '<tr><th scope="row"><label for="merchboard-base-price">' . esc_html( sprintf( __( 'Base price incl. VAT (%s)', 'merchboard' ), $this->currency ) ) . '</label></th><td><input type="text" inputmode="decimal" id="merchboard-base-price" name="base_price" required value="' . esc_attr( null === $base ? '' : $this->money( $base->base_units ) ) . '"><p class="description">' . esc_html__( 'What the company keeps per unit outside its own campaigns, with one design area included. Creators add their profit on top.', 'merchboard' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Background colour (AOP)', 'merchboard' ) . '</th><td><label><input type="checkbox" name="background_color" value="1"' . checked( $base->background_color ?? false, true, false ) . '> ' . esc_html__( 'Creators can give the design a background colour', 'merchboard' ) . '</label><p class="description">' . esc_html__( 'For all-over products such as jerseys: the colour fills the whole print area of each side under the design, also in the print file. A side with only a colour is printed but costs nothing extra. Embroidered sides have no background.', 'merchboard' ) . '</p></td></tr>';
		// Phase 59: what a designer product shows first in the shop; only once the base product has colours and sizes.
		if ( null !== $base && null !== $base->id && array() !== $base->colors && array() !== $base->sizes ) {
			echo '<tr><th scope="row">' . esc_html__( 'Preselected in the shop', 'merchboard' ) . '</th><td><input type="hidden" name="defaults_shown" value="1">';
			echo '<label for="merchboard-base-default-color">' . esc_html__( 'Colour', 'merchboard' ) . '</label> <select id="merchboard-base-default-color" name="default_color"><option value="">' . esc_html__( 'The colour of the main image', 'merchboard' ) . '</option>';

			foreach ( $base->colors as $color ) {
				echo '<option value="' . esc_attr( $color['key'] ) . '"' . selected( $base->default_color, $color['key'], false ) . '>' . esc_html( $color['name'] ) . '</option>';
			}

			echo '</select> <label for="merchboard-base-default-size">' . esc_html__( 'Size', 'merchboard' ) . '</label> <select id="merchboard-base-default-size" name="default_size"><option value="">' . esc_html__( 'None (the customer chooses)', 'merchboard' ) . '</option>';

			foreach ( $base->sizes as $size ) {
				echo '<option value="' . esc_attr( $size ) . '"' . selected( $base->default_size, $size, false ) . '>' . esc_html( $size ) . '</option>';
			}

			echo '</select><p class="description">' . esc_html__( 'The variant a creator\'s product shows first. Without a fixed colour it is the colour of the creator\'s main image; a product with one size always shows it. A colour or size the creator did not choose is not preselected.', 'merchboard' ) . '</p></td></tr>';
		}

		// ADR-118: on a base product with formats (a poster), whether they can share one design.
		if ( null !== $base && null !== $base->id && array() !== array_filter( $base->views, static fn( BaseView $view ): bool => array() !== $view->formats && ! ModelFrames::is_model_side( $view, $base->source ) ) ) {
			$share = $this->bases->provider( (int) $base->id )['share_formats'] ?? true;

			echo '<tr><th scope="row">' . esc_html__( 'Shared design across formats', 'merchboard' ) . '</th><td><input type="hidden" name="formats_shown" value="1"><label><input type="checkbox" name="share_formats" value="1"' . checked( $share, true, false ) . '> ' . esc_html__( 'Creators can use one design for all formats', 'merchboard' ) . '</label><p class="description">' . esc_html__( 'The design is fitted to each format automatically, per orientation, and a creator can still give a format its own design. Without the tick, each format is designed on its own.', 'merchboard' ) . '</p></td></tr>';
		} elseif ( null !== $base && null !== $base->id && array() !== ShapeGroups::of( $base, $this->bases->provider( (int) $base->id ) ) ) {
			// Phase 83 (ADR-145): sides of one placement in other shapes, e.g. a phone case's models.
			$share = $this->bases->provider( (int) $base->id )['share_formats'] ?? true;

			echo '<tr><th scope="row">' . esc_html__( 'Shared design across shapes', 'merchboard' ) . '</th><td><input type="hidden" name="formats_shown" value="1"><label><input type="checkbox" name="share_formats" value="1"' . checked( $share, true, false ) . '> ' . esc_html__( 'Creators design once for every shape of print area', 'merchboard' ) . '</label><p class="description">' . esc_html__( 'The sizes have print areas of other shapes (e.g. phone models). The design fills each shape automatically, centred, and a creator can still give a shape its own design. Without the tick, each shape is designed on its own.', 'merchboard' ) . '</p></td></tr>';
		}

		// ADR-119: which of a Gelato template's images make the mockups.
		$gelato = null !== $base && null !== $base->id ? $this->bases->provider( (int) $base->id ) : null;

		if ( null !== $gelato && GelatoCatalog::SOURCE === $gelato['source'] && array() !== $gelato['gelato_thumbs'] ) {
			$names = array_column( array_map( static fn( BaseView $view ): array => array( $view->key, array() !== $view->formats ), $base->views ), 1, 0 );

			echo '<tr><th scope="row">' . esc_html__( 'Mockups from Gelato', 'merchboard' ) . '</th><td><input type="hidden" name="gelato_photos_shown" value="1"><div style="display:flex;flex-wrap:wrap;gap:12px">';

			foreach ( $gelato['gelato_thumbs'] as $position => $asset ) {
				$own   = array_keys( array_filter( $gelato['slots'], static fn( string $slot ): bool => (string) $position === $slot ) );
				$label = array() === $own
					? __( 'Environment or extra photo', 'merchboard' )
					: ( true === ( $names[ $own[0] ] ?? false ) ? __( 'The flat poster', 'merchboard' ) : __( 'Photo of the side', 'merchboard' ) );

				echo '<label style="display:grid;gap:4px;justify-items:center;max-width:160px;text-align:center"><img src="' . esc_url( DesignerAssetDownload::url( $asset ) ) . '" alt="" style="width:140px;height:140px;object-fit:contain;border:1px solid #dcdcde;background:#fff"><span><input type="checkbox" name="gelato_photos[]" value="' . esc_attr( (string) $position ) . '"' . checked( null === $gelato['gelato_photos'] || in_array( (int) $position, $gelato['gelato_photos'], true ), true, false ) . '> ' . esc_html( $label ) . '</span></label>';
			}

			echo '</div><p class="description">' . esc_html__( 'Ticked photos are made with each design and shown in the shop. Unticked, the side keeps the image drawn by the designer and the environment is left out. Change the scenes in the Gelato template and import again to get others.', 'merchboard' ) . '</p></td></tr>';
		}

		// Step 62.4: which of Prodigi's scenes make the mockups.
		if ( null !== $gelato && ProdigiCatalog::SOURCE === $gelato['source'] ) {
			// Step 79.1 (ADR-138): the scenes of the base product's SKUs by the owner's list.
			$offered = ProdigiScenes::offered( $gelato );
			$chosen  = $gelato['prodigi_scenes'] ?? array_slice( $offered, 0, 1 );

			echo '<tr><th scope="row">' . esc_html__( 'Mockups from Prodigi', 'merchboard' ) . '</th><td>';

			if ( ProdigiScenes::none( $gelato['ref'] ) || array() === $offered ) {
				echo '<p class="description">' . esc_html__( 'Prodigi makes no mockups of this product: the designer\'s images are used.', 'merchboard' ) . '</p>';
			} else {
				echo '<input type="hidden" name="prodigi_scenes_shown" value="1"><fieldset>';

				foreach ( $offered as $scene ) {
					echo '<label style="display:block;margin-bottom:4px"><input type="checkbox" name="prodigi_scenes[]" value="' . esc_attr( $scene ) . '"' . checked( in_array( $scene, $chosen, true ), true, false ) . '> ' . esc_html( ProdigiScenes::label( $scene ) ) . '</label>';
				}

				echo '</fieldset>';
			}

			echo '<p class="description">' . esc_html__( 'Prodigi makes the ticked scenes of each design that is sent in, and they are shown in the shop. The first ticked scene replaces the image drawn by the designer; the others are added after it. A scene Prodigi has no photo of for a variant is left out and not asked for again. With none ticked, the designer\'s images are used. Applies to designs sent in from now on.', 'merchboard' ) . '</p>';

			// Step 79.2 (ADR-138): the variants the import left out, and any of the base product the list gives no mockups (imported before 2.16).
			$without = array();

			foreach ( ProdigiScenes::provider_skus( $gelato ) as $sku ) {
				$status = ProdigiScenes::status( $gelato['ref'], $sku );

				if ( ProdigiScenes::USABLE !== $status ) {
					$without[ $sku ] = $status;
				}
			}

			self::render_removed( $gelato['prodigi_removed'] );
			self::render_removed( $without, true );
			self::render_warnings( $gelato['prodigi_warnings'] );

			// Phase 63: the fixed shapes that cut the backdrop away.
			// A scene without background ('') cuts nothing: only the stored shapes count.
			$shapes = count( array_filter( $gelato['prodigi_masks'] ) );

			echo '<p>' . esc_html(
				sprintf(
					/* translators: %d: number of stored shapes. */
					_n( '%d shape without background stored.', '%d shapes without background stored.', $shapes, 'merchboard' ),
					$shapes
				)
			) . '</p>';

			if ( array() !== $gelato['prodigi_masks'] ) {
				echo '<label><input type="checkbox" name="prodigi_masks_reset" value="1"> ' . esc_html__( 'Make the shapes again', 'merchboard' ) . '</label>';
			}

			echo '<p class="description">' . esc_html__( 'Prodigi\'s photos are stored without their background, cut by a fixed shape per size and scene, so the design never changes what is cut. The shapes are made with the first design sent in. Make them again if Prodigi changes a scene. A scene without background (the close-up) is kept as it is.', 'merchboard' ) . '</p></td></tr>';
		}

		// ADR-122: which of Printify's views make the mockups.
		if ( null !== $gelato && PrintifyCatalog::SOURCE === $gelato['source'] && array() !== $gelato['printify_thumbs'] ) {
			echo '<tr><th scope="row">' . esc_html__( 'Mockups from Printify', 'merchboard' ) . '</th><td><input type="hidden" name="printify_photos_shown" value="1"><div style="display:flex;flex-wrap:wrap;gap:12px">';

			foreach ( $gelato['printify_thumbs'] as $camera => $asset ) {
				$label = ucfirst( str_replace( array( '-', '_' ), ' ', (string) $camera ) );

				echo '<label style="display:grid;gap:4px;justify-items:center;max-width:160px;text-align:center"><img src="' . esc_url( DesignerAssetDownload::url( $asset ) ) . '" alt="" style="width:140px;height:140px;object-fit:contain;border:1px solid #dcdcde;background:#fff"><span><input type="checkbox" name="printify_photos[]" value="' . esc_attr( (string) $camera ) . '"' . checked( null === $gelato['printify_photos'] || in_array( (string) $camera, $gelato['printify_photos'], true ), true, false ) . '> ' . esc_html( $label ) . '</span></label>';
			}

			echo '</div><p class="description">' . esc_html__( 'Printify makes the ticked views of each design that is sent in, in every chosen colour, and they are shown in the shop. The view of a side replaces the image drawn by the designer; the others are added after it. Applies to designs sent in from now on.', 'merchboard' ) . '</p></td></tr>';
		}

		// Phase 82 (ADR-144): photos per model, each by the first camera of the order the model has.
		if ( null !== $gelato && PrintifyCatalog::SOURCE === $gelato['source'] ) {
			self::render_printify_models( $base, $gelato );
		}

		echo '<tr><th scope="row">' . esc_html__( 'Price per size', 'merchboard' ) . '</th><td><label><input type="checkbox" id="merchboard-base-size-priced" name="size_priced" value="1"' . checked( array() !== ( $base->size_prices ?? array() ), true, false ) . '> ' . esc_html__( 'Different base prices per size', 'merchboard' ) . '</label>';
		echo '<div id="merchboard-base-size-prices" data-currency="' . esc_attr( $this->currency ) . '" data-prices="' . esc_attr( (string) wp_json_encode( array_map( array( $this, 'money' ), $base->size_prices ?? array() ) ) ) . '"></div>';
		echo '<p class="description">' . esc_html__( 'Without the tick, every size has the base price above. With it, a size left empty has that price too. A creator\'s percent is taken of each size\'s price; a fixed profit is the same for every size.', 'merchboard' ) . '</p></td></tr>';
		/* translators: %s: currency code, e.g. "DKK". */
		echo '<tr><th scope="row"><label for="merchboard-base-extra">' . esc_html( sprintf( __( 'Price per extra large design area incl. VAT (%s)', 'merchboard' ), $this->currency ) ) . '</label></th><td><input type="text" inputmode="decimal" id="merchboard-base-extra" name="extra_side_price" value="' . esc_attr( null === $base ? '0' : $this->money( $base->extra_side_units ) ) . '"><p class="description">' . esc_html__( 'What the company keeps for each further large design area. The most expensive area used is included in the base price. 0 means extra areas cost nothing.', 'merchboard' ) . '</p></td></tr>';
		/* translators: %s: currency code, e.g. "DKK". */
		echo '<tr><th scope="row"><label for="merchboard-base-small">' . esc_html( sprintf( __( 'Price per extra small design area incl. VAT (%s)', 'merchboard' ), $this->currency ) ) . '</label></th><td><input type="text" inputmode="decimal" id="merchboard-base-small" name="small_side_price" value="' . esc_attr( null === $base ? '0' : $this->money( $base->small_side_units ) ) . '"><p class="description">' . esc_html__( 'The same for each further small design area, e.g. a sleeve or the neck. Each side is large or small under Sides.', 'merchboard' ) . '</p></td></tr>';
		$grams  = $base?->weight_grams;
		$weight = null === $grams ? '' : WeightRules::kg( $grams );
		echo '<tr><th scope="row"><label for="merchboard-base-weight">' . esc_html__( 'Weight (kg)', 'merchboard' ) . '</label></th><td><input type="text" inputmode="decimal" id="merchboard-base-weight" name="weight" style="width:8rem" value="' . esc_attr( $weight ) . '"><p class="description">' . esc_html( null === $base ? __( 'The shipping weight of one product, e.g. 0.35. Left empty, it is taken from the weight rules under Settings when one fits.', 'merchboard' ) : __( 'The shipping weight of one product, e.g. 0.35. Every designer product of this base product gets it on the product and each variant; products in the shop get a change in the background. Empty removes it.', 'merchboard' ) ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="merchboard-base-category">' . esc_html__( 'Default category', 'merchboard' ) . '</label></th><td>' . $this->category_select( $base->category_id ?? null ) . '<p class="description">' . esc_html__( 'Used for a creator without their own product category.', 'merchboard' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- category_select() escapes.
		echo '<tr><th scope="row">' . esc_html__( 'Product tags', 'merchboard' ) . '</th><td>' . $this->tag_choices( $base->tag_ids ?? array() ) . '<p class="description">' . esc_html__( 'Every designer product of this base product gets the ticked WooCommerce product tags, e.g. for features on the product page. Products in the shop get a change in the background; tags set by hand in WooCommerce stay. Creators do not see them.', 'merchboard' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tag_choices() escapes.
		echo '<tr><th scope="row"><label for="merchboard-base-colors">' . esc_html__( 'Colours', 'merchboard' ) . '</label></th><td><textarea id="merchboard-base-colors" name="colors" rows="5" class="large-text code">' . esc_textarea( $colors ) . '</textarea><p class="description">' . esc_html__( 'One per line: a name and a colour code, e.g. "Black #111111".', 'merchboard' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="merchboard-base-sizes">' . esc_html__( 'Sizes', 'merchboard' ) . '</label></th><td><input type="text" id="merchboard-base-sizes" name="sizes" class="regular-text" value="' . esc_attr( implode( ', ', $base->sizes ?? array() ) ) . '"><p class="description">' . esc_html__( 'Separated by commas, e.g. "S, M, L, XL". Creators and customers see them in this order.', 'merchboard' ) . '</p><div id="merchboard-base-size-order"></div></td></tr>';
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Sides', 'merchboard' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Each side has a mockup template of PNG layers of the same size: the background, the colour mask (tinted in the product colour), the shading and the highlight, and optionally a cutout, where the product lies in front of the design. The print area is where the design is placed on the template (in pixels) and its real size when printed (millimetres at a resolution in dpi).', 'merchboard' ) . '</p>';

		$index = 0;

		foreach ( $base->views ?? array() as $view ) {
			$this->render_view( $index++, $view, $psd, $base->colors ?? array(), 'own' === ( $base->source ?? 'own' ), ProdigiCatalog::SOURCE === ( $base->source ?? '' ) );
		}

		$this->render_view( $index, null, $psd, $base->colors ?? array(), 'own' === ( $base->source ?? 'own' ) );

		echo '<p><button type="submit" class="button button-primary">' . esc_html( null === $base ? __( 'Create base product', 'merchboard' ) : __( 'Save base product', 'merchboard' ) ) . '</button></p>';
		echo '</form>';

		if ( null !== $base ) {
			$this->render_prodigi_regions( $base );
			self::render_podbase( $base, $gelato );
			$this->render_catalog_image( $base );
			$this->render_product_names( $base, $designs );
			self::render_extra_choice( $base, $this->decimals );

			// Phase 84 (ADR-146): the shape of each phone model (step 85.4: Podbase's too).
			if ( null !== $gelato && in_array( $gelato['source'], ModelFrames::SOURCES, true ) ) {
				self::render_model_shapes( $base, $gelato );
			}

			$this->render_creator_access( $base );
			$this->render_status( $base, $designs );
		}
	}

	/**
	 * The third choice (phase 81, ADR-143), e.g. "Skærmbeskyttelse" with
	 * "Uden" and "Med": a name, values with what each adds to the base price,
	 * the sizes each value after the first is in, and whether the creator
	 * ticks the values. A further empty row adds a value.
	 *
	 * @param BaseProduct $base     Base product.
	 * @param int         $decimals Store price decimals.
	 */
	private static function render_extra_choice( BaseProduct $base, int $decimals ): void {
		if ( BaseProduct::RETIRED === $base->status ) {
			return;
		}

		$extra  = $base->extra;
		$values = null === $extra ? array() : $extra->values;
		$rows   = max( BaseExtra::MIN_VALUES, min( BaseExtra::MAX_VALUES, count( $values ) + 1 ) );

		echo '<hr><h3 id="merchboard-extra-choice">' . esc_html__( 'Extra choice', 'merchboard' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'A third choice beside colour and size on the product page, e.g. "Screen protector" with "Without" and "With". Each value adds its price to the base price of the variant, and the creator\'s profit is worked out as usual. The first value is the standard and exists in every size; the others can be limited to some sizes.', 'merchboard' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="extra_choice"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><label>' . esc_html__( 'Name of the choice', 'merchboard' ) . ' <input type="text" name="extra_name" class="regular-text" maxlength="' . esc_attr( (string) BaseExtra::MAX_NAME ) . '" value="' . esc_attr( $extra->name ?? '' ) . '" placeholder="' . esc_attr__( 'Screen protector', 'merchboard' ) . '"></label></p>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Who chooses the values', 'merchboard' ) . '</legend>';
		echo '<p><label><input type="radio" name="extra_creator_chooses" value="1"' . checked( $extra->creator_chooses ?? true, true, false ) . '> ' . esc_html__( 'The creator chooses which values a product offers', 'merchboard' ) . '</label><br>';
		echo '<label><input type="radio" name="extra_creator_chooses" value="0"' . checked( $extra->creator_chooses ?? true, false, false ) . '> ' . esc_html__( 'Every product offers all values', 'merchboard' ) . '</label></p></fieldset>';
		echo '<table class="widefat striped" style="max-width:60rem"><thead><tr><th>' . esc_html__( 'Value', 'merchboard' ) . '</th><th>' . esc_html( sprintf( /* translators: %s: currency code. */ __( 'Adds to the base price (%s)', 'merchboard' ), $base->currency ) ) . '</th><th>' . esc_html__( 'Sizes', 'merchboard' ) . '</th></tr></thead><tbody>';

		for ( $index = 0; $index < $rows; $index++ ) {
			$value = $values[ $index ] ?? null;
			$name  = 'extra_values[' . $index . ']';
			$sizes = null === $value ? null : $value['sizes'];

			echo '<tr><td><input type="hidden" name="' . esc_attr( $name . '[key]' ) . '" value="' . esc_attr( $value['key'] ?? '' ) . '"><input type="text" name="' . esc_attr( $name . '[name]' ) . '" maxlength="' . esc_attr( (string) BaseExtra::MAX_NAME ) . '" value="' . esc_attr( $value['name'] ?? '' ) . '" placeholder="' . esc_attr( 0 === $index ? __( 'Without', 'merchboard' ) : __( 'With', 'merchboard' ) ) . '" aria-label="' . esc_attr__( 'Value', 'merchboard' ) . '"></td>';
			// The standard value costs the base price itself (review): only the others add to it.
			echo 0 === $index ? '<td>0</td><td>' : '<td><input type="text" inputmode="decimal" name="' . esc_attr( $name . '[price]' ) . '" size="8" value="' . esc_attr( null === $value || 0 === $value['units'] ? '' : PricingMath::price_string( $value['units'], $decimals ) ) . '" placeholder="0" aria-label="' . esc_attr__( 'Adds to the base price', 'merchboard' ) . '"></td><td>';

			if ( 0 === $index ) {
				echo esc_html__( 'Every size (the standard)', 'merchboard' );
			} else {
				echo '<label><input type="checkbox" name="' . esc_attr( $name . '[all]' ) . '" value="1"' . checked( null !== $value && null === $sizes, true, false ) . '> ' . esc_html__( 'Every size', 'merchboard' ) . '</label>';
				echo '<details><summary>' . esc_html( sprintf( /* translators: %d: number of ticked sizes. */ __( 'Only these sizes (%d ticked)', 'merchboard' ), count( $sizes ?? array() ) ) ) . '</summary><div style="max-height:14rem;overflow:auto;columns:2">';

				foreach ( $base->sizes as $size ) {
					echo '<label style="display:block"><input type="checkbox" name="' . esc_attr( $name . '[sizes][]' ) . '" value="' . esc_attr( $size ) . '"' . checked( in_array( $size, $sizes ?? array(), true ), true, false ) . '> ' . esc_html( $size ) . '</label>';
				}

				echo '</div></details>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'A value without a name is left out. Ticked sizes win over "Every size". Save to get a further empty row. The products in the shop get the new variations and prices in the background.', 'merchboard' ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save extra choice', 'merchboard' ) . '</button>';

		if ( null !== $extra ) {
			echo ' <button type="submit" class="button-link button-link-delete" name="extra_remove" value="1">' . esc_html__( 'Remove the extra choice', 'merchboard' ) . '</button>';
		}

		echo '</p></form>';
	}

	/**
	 * Who may start designs on the base product (phase 80, ADR-142): all
	 * creators, none, or the ticked ones. The list is searched by the
	 * browser; ticks are kept while another mode is chosen.
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function render_creator_access( BaseProduct $base ): void {
		if ( BaseProduct::RETIRED === $base->status ) {
			return;
		}

		$access   = $this->bases->access( (int) $base->id );
		$chosen   = array_flip( $access['creators'] );
		$creators = null === $this->creators ? array() : $this->creators->all();
		$modes    = array(
			BaseProductRepository::ACCESS_ALL    => __( 'All creators', 'merchboard' ),
			BaseProductRepository::ACCESS_NONE   => __( 'No creators (hidden)', 'merchboard' ),
			BaseProductRepository::ACCESS_CHOSEN => __( 'Chosen creators', 'merchboard' ),
		);

		echo '<hr><h3 id="merchboard-creator-access">' . esc_html__( 'Access for creators', 'merchboard' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="creator_access"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Access for creators', 'merchboard' ) . '</legend>';

		foreach ( $modes as $mode => $label ) {
			echo '<p><label><input type="radio" name="creator_access" value="' . esc_attr( $mode ) . '"' . checked( $access['mode'], $mode, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}

		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'Only who may start new designs on it. What creators already made on it stays: their drafts can still be finished and sent, and their products stay in the shop.', 'merchboard' ) . '</p>';

		if ( array() === $creators ) {
			echo '<p>' . esc_html__( 'There are no creators yet.', 'merchboard' ) . '</p>';
		} else {
			/* translators: 1: chosen creators, 2: all creators. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Chosen creators (%1$d of %2$d), used with "Chosen creators":', 'merchboard' ), count( array_intersect_key( $chosen, array_flip( array_map( static fn( Creator $creator ): int => $creator->id, $creators ) ) ) ), count( $creators ) ) ) . '</strong></p>';
			echo '<p><input type="search" class="regular-text" data-merchboard-access-search placeholder="' . esc_attr__( 'Search creators', 'merchboard' ) . '" aria-label="' . esc_attr__( 'Search creators', 'merchboard' ) . '"></p>';
			echo '<ul data-merchboard-access-list style="max-height:18rem;overflow:auto;border:1px solid #c3c4c7;padding:6px 12px;background:#fff;max-width:40rem">';

			foreach ( $creators as $creator ) {
				$name = $creator->is_active() ? $creator->display_name : sprintf(
					/* translators: %s: creator name. */
					__( '%s (inactive)', 'merchboard' ),
					$creator->display_name
				);

				echo '<li data-name="' . esc_attr( mb_strtolower( $creator->display_name ) ) . '"><label><input type="checkbox" name="access_creators[]" value="' . esc_attr( (string) $creator->id ) . '"' . checked( isset( $chosen[ $creator->id ] ), true, false ) . '> ' . esc_html( $name ) . '</label></li>';
			}

			echo '</ul>';
			// The search only hides rows: every tick is still sent.
			wp_print_inline_script_tag( 'document.querySelectorAll("[data-merchboard-access-search]").forEach(function(f){var l=f.closest("form").querySelector("[data-merchboard-access-list]");f.addEventListener("input",function(){var q=f.value.trim().toLowerCase();l.querySelectorAll("li").forEach(function(r){r.hidden=q!==""&&r.dataset.name.indexOf(q)<0;});});});' );
		}

		echo '<p><button type="submit" class="button">' . esc_html__( 'Save access', 'merchboard' ) . '</button></p></form>';
	}

	/**
	 * The provider's photos of the blank product in every colour (phase 65,
	 * every colour since phase 70): their state and a button to fetch them
	 * (again).
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When its provider data cannot be read.
	 */
	private function render_provider_photos( BaseProduct $base ): void {
		if ( ! CatalogPhotos::offered( $base ) ) {
			return;
		}

		echo '<h3>' . esc_html__( 'Photos from the provider', 'merchboard' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'The finished product as the provider photographs it (the mockups, a poster\'s environment photos, a mouse mat\'s scenes) in every colour, without a design. Creators see them first in the catalog; a colour without photos shows the drawn pictures. Prodigi can only photograph the start colour, and a colour with other sides than the start colour keeps the drawn pictures.', 'merchboard' ) . '</p>';
		// Everything is escaped in photo_status().
		echo '<div id="merchboard-photo-status" aria-live="polite">' . $this->photo_status( $base ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- photo_status() escapes.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="catalog_photos"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );

		// The owner on stg, 2026-12-13: Prodigi drew the transparent sheet black on a notebook, so the sheet is chosen.
		if ( ProdigiCatalog::SOURCE === $base->source ) {
			$sheet = $this->bases->provider( (int) $base->id )['prodigi_sheet'] ?? BaseProductRepository::SHEET_WHITE;

			echo '<label for="merchboard-prodigi-sheet">' . esc_html__( 'Sheet for the photos', 'merchboard' ) . '</label> <select id="merchboard-prodigi-sheet" name="prodigi_sheet">';
			echo '<option value="' . esc_attr( BaseProductRepository::SHEET_WHITE ) . '"' . selected( $sheet, BaseProductRepository::SHEET_WHITE, false ) . '>' . esc_html__( 'White', 'merchboard' ) . '</option>';
			echo '<option value="' . esc_attr( BaseProductRepository::SHEET_CLEAR ) . '"' . selected( $sheet, BaseProductRepository::SHEET_CLEAR, false ) . '>' . esc_html__( 'Transparent', 'merchboard' ) . '</option>';
			echo '</select> ';
		}

		echo '<button type="submit" class="button">' . esc_html__( 'Fetch the photos from the provider', 'merchboard' ) . '</button>';

		if ( ProdigiCatalog::SOURCE === $base->source ) {
			echo ' <span class="description">' . esc_html__( 'White shows the blank product as it is printed; transparent lets the product show through, but Prodigi draws it black on some products (a notebook).', 'merchboard' ) . '</span>';
		}

		echo '</p></form>';

		// The stg test 2026-12-12: whether Prodigi finishes mockups of a visible sheet when the blank one hangs.
		if ( ProdigiCatalog::SOURCE === $base->source ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
			echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="catalog_photos_test"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<button type="submit" class="button">' . esc_html__( 'Test with a visible sheet', 'merchboard' ) . '</button> <span class="description">' . esc_html__( 'Asks Prodigi for the same mockups of a coloured sheet instead of the white one, to see whether Prodigi finishes them. The test photos are never kept and are deleted at Prodigi.', 'merchboard' ) . '</span></p></form>';

			// The stg test 2026-12-12: SKUs Prodigi never finished a mockup of (every graph notebook).
			$hung = $this->bases->provider( (int) $base->id )['prodigi_hung'] ?? array();

			if ( array() !== $hung ) {
				/* translators: %s: Prodigi's SKUs. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Prodigi never finished a mockup of %s. These SKUs are passed over for the photos and the creators\' mockups; a colour whose every SKU hung borrows the same size of another colour.', 'merchboard' ), implode( ', ', $hung ) ) ) . '</p>';
			}
		}

		$this->render_provider_photo_list( $base );

		if ( CatalogPhotos::RUNNING === ( $base->provider_photos['state'] ?? '' ) ) {
			$this->enqueue_photo_status( (int) $base->id );
		}
	}

	/**
	 * The state of a base product's photos from the provider as escaped HTML:
	 * while a job runs, a bar with how far it is and about how long is left
	 * (CatalogPhotos::progress()).
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When its provider data cannot be read.
	 */
	private function photo_status( BaseProduct $base ): string {
		$state  = $base->provider_photos;
		$count  = CatalogPhotos::colors_with_photos( $base );
		$all    = count( $base->colors );
		$status = match ( $state['state'] ?? '' ) {
			CatalogPhotos::RUNNING => __( 'The provider is making the photos.', 'merchboard' ),
			/* translators: 1: date and time, 2: this try, 3: all tries. */
			CatalogPhotos::WAITING => sprintf( __( 'The provider had no photos yet. They are asked for again at %1$s (try %2$d of %3$d).', 'merchboard' ), wp_date( (string) get_option( 'time_format' ), (int) ( $state['retry_at'] ?? 0 ) ), (int) ( $state['empty'] ?? 0 ), count( CatalogPhotos::EMPTY_DELAYS ) ),
			CatalogPhotos::FAILED => match ( $state['error'] ?? '' ) {
				'no_photos' => __( 'The provider has no photos of this variant. The drawn pictures are shown.', 'merchboard' ),
				/* translators: %s: the scenes Prodigi finished. */
				CatalogPhotos::TEST_SHEET => sprintf( __( 'Test with a visible sheet: Prodigi finished %s. The test photos were not kept, and the drawn pictures are shown.', 'merchboard' ), is_string( $state['detail'] ?? null ) ? $state['detail'] : '' ),
				// The provider's last answer follows the code (the stg test 2026-12-12), e.g. "timeout: Angled: processing".
				/* translators: %s: reason code and the provider's last answer. */
				default => sprintf( __( 'The provider refused the photos (%s). The drawn pictures are shown until they are made.', 'merchboard' ), (string) ( $state['error'] ?? '' ) . ( is_string( $state['detail'] ?? null ) && '' !== $state['detail'] ? ': ' . $state['detail'] : '' ) ),
			},
			/* translators: 1: colours with photos, 2: all colours. */
			CatalogPhotos::READY => sprintf( _n( '%1$d of %2$d colour has photos from the provider in the catalog.', '%1$d of %2$d colours have photos from the provider in the catalog.', $all, 'merchboard' ), $count, $all ),
			default => __( 'No photos from the provider yet: the drawn pictures are shown.', 'merchboard' ),
		};

		if ( CatalogPhotos::READY === ( $state['state'] ?? '' ) && CatalogPhotos::stale( $base, $this->bases->provider( (int) $base->id ) ) ) {
			$status .= ' ' . __( 'The colours or the choice of photos changed since: fetch them again.', 'merchboard' );
		}

		$progress = CatalogPhotos::progress( $base );
		$trace    = self::photo_trace( $base );

		if ( null === $progress ) {
			return '<p>' . esc_html( $status ) . '</p>' . $trace;
		}

		$minutes = (int) ceil( $progress['seconds'] / 60 );
		$left    = $progress['seconds'] < 60
			? __( 'less than a minute left', 'merchboard' )
			/* translators: %d: minutes. */
			: sprintf( _n( 'about %d minute left', 'about %d minutes left', $minutes, 'merchboard' ), $minutes );
		/* translators: 1: percent done, 2: time left, 3: steps taken, 4: the most steps (the poll budget). */
		$detail = sprintf( __( '%1$d %% · %2$s (step %3$d of at most %4$d)', 'merchboard' ), $progress['percent'], $left, (int) ( $state['attempts'] ?? 0 ) + (int) ( $state['downloads'] ?? 0 ), CatalogPhotos::budget( $state ) );

		return '<p>' . esc_html( $status ) . '</p><p style="display:flex;flex-wrap:wrap;align-items:center;gap:8px"><progress max="100" value="' . esc_attr( (string) $progress['percent'] ) . '" style="width:min(24rem,100%)" aria-label="' . esc_attr__( 'Photos from the provider', 'merchboard' ) . '">' . esc_html( $progress['percent'] . ' %' ) . '</progress> <span>' . esc_html( $detail ) . '</span></p>' . $trace;
	}

	/**
	 * What Prodigi answered during the photos' job, step by step (the stg
	 * test 2026-12-12), as escaped HTML; '' without a trace. Only in wp-admin.
	 *
	 * @param BaseProduct $base Base product.
	 */
	private static function photo_trace( BaseProduct $base ): string {
		$lines = CatalogPhotos::trace( $base );

		if ( array() === $lines ) {
			return '';
		}

		$items = '';

		foreach ( $lines as [ $first, $last, $count, $text ] ) {
			$when = wp_date( 'H:i:s', $first ) . ( $last > $first ? '–' . wp_date( 'H:i:s', $last ) : '' );
			/* translators: %d: how many times the same answer came. */
			$items .= '<li><code>' . esc_html( (string) $when ) . '</code> ' . esc_html( $text ) . ( $count > 1 ? ' ' . esc_html( sprintf( __( '(%d times)', 'merchboard' ), $count ) ) : '' ) . '</li>';
		}

		return '<details><summary>' . esc_html__( 'What the provider answered (diagnosis)', 'merchboard' ) . '</summary><ol style="max-height:20rem;overflow:auto">' . $items . '</ol></details>';
	}

	/**
	 * The state of a base product's photos for the script that keeps it up to
	 * date. Order of checks: capability → nonce.
	 *
	 * @param array<mixed> $input Unslashed request data (`base`, `nonce`).
	 * @return array{status: int, data: array{state?: string, html?: string}}
	 */
	public function photo_status_response( array $input ): array {
		$nonce = is_scalar( $input['nonce'] ?? null ) ? (string) $input['nonce'] : '';

		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) || 1 !== wp_verify_nonce( $nonce, self::PHOTO_STATUS_ACTION ) ) {
			return array(
				'status' => 403,
				'data'   => array(),
			);
		}

		try {
			$base = $this->bases->find( absint( is_scalar( $input['base'] ?? null ) ? $input['base'] : 0 ) );

			if ( null === $base ) {
				return array(
					'status' => 404,
					'data'   => array(),
				);
			}

			return array(
				'status' => 200,
				'data'   => array(
					'state' => is_string( $base->provider_photos['state'] ?? null ) ? $base->provider_photos['state'] : '',
					'html'  => $this->photo_status( $base ),
				),
			);
		} catch ( DatabaseException ) {
			return array(
				'status' => 500,
				'data'   => array(),
			);
		}
	}

	/**
	 * Answers the script that keeps the photos' bar up to date
	 * (admin-ajax.php, PHOTO_STATUS_ACTION).
	 */
	public function handle_photo_status(): void {
		$result = $this->photo_status_response( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in photo_status_response().

		if ( 200 === $result['status'] ) {
			wp_send_json_success( $result['data'] );
		}

		wp_send_json_error( null, $result['status'] );
	}

	/**
	 * Loads the script that keeps the photos' bar up to date while the job
	 * runs; the page works without it (reload to see the state).
	 *
	 * @param int $id Base product.
	 */
	private function enqueue_photo_status( int $id ): void {
		if ( '' === $this->plugin_url ) {
			return;
		}

		wp_enqueue_script( 'merchboard-photo-status', $this->plugin_url . 'assets/js/designer-photo-status.js', array(), defined( 'MERCHBOARD_VERSION' ) ? (string) constant( 'MERCHBOARD_VERSION' ) : false, true );
		wp_add_inline_script(
			'merchboard-photo-status',
			'window.merchboardPhotoStatus = ' . (string) wp_json_encode(
				array(
					'url'    => admin_url( 'admin-ajax.php' ),
					'action' => self::PHOTO_STATUS_ACTION,
					'nonce'  => wp_create_nonce( self::PHOTO_STATUS_ACTION ),
					'base'   => $id,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The provider's photos of the blank product that creators see in the
	 * catalog, per colour with their labels (Prodigi's scene names), so the
	 * administrator sees them too. Only in wp-admin.
	 *
	 * @param BaseProduct $base Base product.
	 */
	private function render_provider_photo_list( BaseProduct $base ): void {
		$shown = CatalogPhotos::shown( $base );

		if ( null === $shown ) {
			return;
		}

		$names = array_column( $base->colors, 'name', 'key' );

		foreach ( $shown['colors'] as $color => $photos ) {
			echo '<p><strong>' . esc_html( (string) ( $names[ $color ] ?? $color ) ) . '</strong></p><div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:12px">';

			foreach ( $photos as $photo ) {
				$label = ProdigiCatalog::SOURCE === $base->source ? ProdigiScenes::label( $photo['label'] ) : $photo['label'];

				echo '<figure style="display:grid;gap:4px;justify-items:center;max-width:160px;margin:0;text-align:center"><a href="' . esc_url( DesignerAssetDownload::url( $photo['id'] ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( DesignerAssetDownload::url( $photo['id'] ) ) . '" alt="' . esc_attr( $label ) . '" style="width:140px;height:140px;object-fit:contain;border:1px solid #dcdcde;background:#fff"></a>';

				if ( '' !== $label ) {
					echo '<figcaption>' . esc_html( $label ) . '</figcaption>';
				}

				echo '</figure>';
			}

			echo '</div>';
		}
	}

	/**
	 * A Prodigi base product's production locations (step 79.3, ADR-139):
	 * the choice, the variants it switches off, where each variant is made
	 * and where Prodigi would make it for a customer in Denmark. Only in
	 * wp-admin; customers never see it.
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When its provider data cannot be read.
	 */
	private function render_prodigi_regions( BaseProduct $base ): void {
		$provider = $this->bases->provider( (int) $base->id );

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		$choice  = ProdigiRegions::of( $provider );
		$made_in = $provider['sku_regions'];

		echo '<h3 id="merchboard-production-location">' . esc_html__( 'Production location', 'merchboard' ) . '</h3>';

		if ( array() === $made_in ) {
			echo '<p class="description">' . esc_html__( 'This base product was imported before the production locations were known, so all its variants can be used. Import it again to choose where they are made.', 'merchboard' ) . '</p>';
		}

		echo '<p class="description">' . esc_html( $choice['own'] ? __( 'This base product has its own choice.', 'merchboard' ) : __( 'This base product follows the default under Settings → Product designer until you save a choice here.', 'merchboard' ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="prodigi_regions"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		ProdigiRegionPicker::render( 'merchboard-prodigi-base-regions', ProdigiRegions::options( array_values( $made_in ) ), $choice['regions'], $choice['mode'] );
		echo '<p class="description">' . esc_html__( 'Variants made only outside the chosen locations are no longer offered to creators, and the products in the shop hide them in the background (they are never deleted). Chosen again, they come back. Your own choices of SKUs below stay.', 'merchboard' ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save production location', 'merchboard' ) . '</button></p></form>';

		$this->render_prodigi_skus( $base, $provider );

		// Where Prodigi would make it for a customer in Denmark: a quote, never an order.
		$checked = $provider['prodigi_fulfillment'];

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="prodigi_fulfillment"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Check production location for DK', 'merchboard' ) . '</button> <span class="description">' . esc_html__( 'Asks Prodigi for a price quote (no order) of one variant per production location, delivered to Denmark, and shows where Prodigi would make it.', 'merchboard' ) . '</span></p></form>';

		if ( null !== $checked ) {
			/* translators: %s: date and time. */
			echo '<p>' . esc_html( sprintf( __( 'Checked %s:', 'merchboard' ), wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $checked['at'] ) ) ) . '</p>';
			echo '<table class="widefat striped" style="max-width:60rem"><thead><tr><th>' . esc_html__( 'Production location', 'merchboard' ) . '</th><th>SKU</th><th>' . esc_html__( 'Made in (country)', 'merchboard' ) . '</th><th>' . esc_html__( 'Lab', 'merchboard' ) . '</th></tr></thead><tbody>';

			foreach ( $checked['rows'] as $row ) {
				echo '<tr><td>' . esc_html( '' === $row['place'] ? __( 'Not known', 'merchboard' ) : ProdigiRegions::label( $row['place'] ) ) . '</td><td><code>' . esc_html( $row['sku'] ) . '</code></td>';
				echo '' === $row['error']
					? '<td>' . esc_html( $row['country'] ) . '</td><td>' . esc_html( $row['lab'] ) . '</td></tr>'
					/* translators: %s: Prodigi's reason. */
					: '<td colspan="2">' . esc_html( sprintf( __( 'Prodigi refused the quote: %s', 'merchboard' ), $row['error'] ) ) . '</td></tr>';
			}

			echo '</tbody></table>';
		}
	}

	/**
	 * A Prodigi base product's SKUs (step 79.3a): where each is made, whether
	 * it is in use, and a tick box to switch it on or off by hand, whatever
	 * the production location says. The script pages, searches and filters
	 * the table, counts what is in use and sends the changes as one field
	 * (no limit on the number of form fields is reached). Only in wp-admin.
	 *
	 * @param BaseProduct          $base     Base product.
	 * @param array<string, mixed> $provider Its provider data.
	 */
	private function render_prodigi_skus( BaseProduct $base, array $provider ): void {
		$names    = array_column( $base->colors, 'name', 'key' );
		$made_in  = is_array( $provider['sku_regions'] ?? null ) ? $provider['sku_regions'] : array();
		$by_place = ProdigiRegions::off_by_place( $provider );
		$on_hand  = array_flip( ProdigiRegions::skus( $provider['prodigi_sku_on'] ?? null ) );
		$off_hand = array_flip( ProdigiRegions::skus( $provider['prodigi_sku_off'] ?? null ) );
		$labels   = array(
			'used'      => __( 'In use', 'merchboard' ),
			'off-place' => __( 'Switched off by the production location', 'merchboard' ),
			'off-hand'  => __( 'Switched off by hand', 'merchboard' ),
			'on-hand'   => __( 'Switched on by hand', 'merchboard' ),
		);
		$skus     = array();

		foreach ( is_array( $provider['variants'] ?? null ) ? $provider['variants'] : array() as $color => $sizes ) {
			foreach ( is_array( $sizes ) ? $sizes : array() as $size => $sku ) {
				if ( is_string( $sku ) && '' !== $sku ) {
					$skus[ $sku ][] = (string) ( $names[ $color ] ?? $color ) . ' / ' . $size;
				}
			}
		}

		if ( array() === $skus ) {
			return;
		}

		$rows     = array();
		$counts   = array_fill_keys( array_keys( $labels ), 0 );
		$variants = 0;
		$in_use   = 0;
		$unknown  = false;
		$lists    = array();

		foreach ( $skus as $sku => $pairs ) {
			$sku     = (string) $sku;
			$codes   = is_array( $made_in[ $sku ] ?? null ) ? array_values( array_filter( $made_in[ $sku ], 'is_string' ) ) : array();
			$status  = isset( $off_hand[ $sku ] ) ? 'off-hand' : ( isset( $by_place[ $sku ] ) ? ( isset( $on_hand[ $sku ] ) ? 'on-hand' : 'off-place' ) : 'used' );
			$rows[]  = array( $sku, $pairs, $codes, $status );
			$lists[] = $codes;
			++$counts[ $status ];
			$variants += count( $pairs );
			$in_use   += in_array( $status, array( 'used', 'on-hand' ), true ) ? count( $pairs ) : 0;
			$unknown   = $unknown || array() === $codes;
		}

		$used = $counts['used'] + $counts['on-hand'];
		/* translators: 1: SKUs in use, 2: all SKUs, 3: variants in use, 4: all variants. */
		$format = __( '%1$d of %2$d SKUs in use (%3$d of %4$d variants)', 'merchboard' );

		if ( $counts['off-place'] + $counts['off-hand'] > 0 ) {
			/* translators: 1: SKUs switched off by the production location, 2: SKUs switched off by hand. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Switched off: %1$d by the production location and %2$d by hand. Filter the table below on "Switched off" to see them.', 'merchboard' ), $counts['off-place'], $counts['off-hand'] ) ) . '</p></div>';
		}

		ProdigiRegionPicker::enqueue();
		/* translators: %d: number of SKUs. */
		echo '<details id="merchboard-prodigi-skus" style="margin:8px 0"><summary>' . esc_html( sprintf( _n( 'Variants: the %d SKU, where it is made and whether it is used', 'Variants: the %d SKUs, where they are made and whether they are used', count( $rows ), 'merchboard' ), count( $rows ) ) ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'Untick an SKU to stop using it, or tick one the production location switched off to use it anyway. Your own choices stay when the production location changes. Variants no longer used are not offered to creators, and the products in the shop hide them in the background (they are never deleted).', 'merchboard' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="prodigi_skus"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '"><input type="hidden" name="prodigi_skus" value="">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<div class="merchboard-prodigi-skus" data-page="200" data-count="' . esc_attr( $format ) . '" data-empty="' . esc_attr__( 'Keep at least one variant in use. Nothing was saved.', 'merchboard' ) . '" data-labels="' . esc_attr( (string) wp_json_encode( $labels ) ) . '">';
		echo '<p><label>' . esc_html__( 'Search', 'merchboard' ) . ' <input type="search" data-search placeholder="' . esc_attr__( 'SKU, colour or size', 'merchboard' ) . '"></label> ';
		echo '<label>' . esc_html__( 'Show', 'merchboard' ) . ' <select data-status><option value="">' . esc_html__( 'All', 'merchboard' ) . '</option><option value="in">' . esc_html__( 'In use', 'merchboard' ) . '</option><option value="out">' . esc_html__( 'Switched off', 'merchboard' ) . '</option>';

		foreach ( $labels as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}

		echo '</select></label> <label>' . esc_html__( 'Made in', 'merchboard' ) . ' <select data-place><option value="">' . esc_html__( 'Anywhere', 'merchboard' ) . '</option>';

		foreach ( ProdigiRegions::options( $lists ) as $place ) {
			echo '<option value="' . esc_attr( $place ) . '">' . esc_html( ProdigiRegions::label( $place ) ) . '</option>';
		}

		echo $unknown ? '<option value="-">' . esc_html__( 'Not known', 'merchboard' ) . '</option>' : '';
		echo '</select></label></p>';
		echo '<p data-counter><strong>' . esc_html( sprintf( $format, $used, count( $rows ), $in_use, $variants ) ) . '</strong></p>';
		echo '<div class="notice notice-error inline merchboard-prodigi-skus-error" hidden><p></p></div>';
		echo '<table class="widefat striped" style="max-width:70rem"><thead><tr><th style="width:4em">' . esc_html__( 'Use', 'merchboard' ) . '</th><th>SKU</th><th>' . esc_html__( 'Variants', 'merchboard' ) . '</th><th>' . esc_html__( 'Made in', 'merchboard' ) . '</th><th>' . esc_html__( 'Status', 'merchboard' ) . '</th></tr></thead><tbody>';

		foreach ( $rows as [ $sku, $pairs, $codes, $status ] ) {
			$where = ProdigiRegions::made_in( $codes );
			$shown = implode( ', ', array_slice( $pairs, 0, 4 ) );
			/* translators: %d: more variants. */
			$shown .= count( $pairs ) > 4 ? ' ' . sprintf( __( '+%d more', 'merchboard' ), count( $pairs ) - 4 ) : '';

			echo '<tr data-sku="' . esc_attr( $sku ) . '" data-place-off="' . ( isset( $by_place[ $sku ] ) ? '1' : '0' ) . '" data-places="' . esc_attr( '' === $where ? '-' : implode( ' ', ProdigiRegions::places( $codes ) ) ) . '" data-variants="' . esc_attr( (string) count( $pairs ) ) . '" data-search="' . esc_attr( mb_strtolower( $sku . ' ' . implode( ' ', $pairs ) ) ) . '">';
			/* translators: %s: SKU. */
			echo '<td><input type="checkbox" aria-label="' . esc_attr( sprintf( __( 'Use %s', 'merchboard' ), $sku ) ) . '"' . checked( in_array( $status, array( 'used', 'on-hand' ), true ), true, false ) . '></td>';
			/* translators: %s: where the variant is made, e.g. "EU, GB". */
			echo '<td><code>' . esc_html( $sku ) . '</code></td><td>' . esc_html( $shown ) . '</td><td>' . esc_html( '' === $where ? __( 'Not known', 'merchboard' ) : sprintf( __( 'Made in: %s', 'merchboard' ), $where ) ) . '</td><td data-status-text>' . esc_html( $labels[ $status ] ) . '</td></tr>';
		}

		echo '</tbody></table>';
		echo '<p><button type="button" class="button" data-more hidden>' . esc_html__( 'Show more', 'merchboard' ) . '</button></p>';
		echo '</div>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save variants', 'merchboard' ) . '</button> ';
		echo '<button type="submit" class="button" name="reset" value="1" formnovalidate>' . esc_html__( 'Follow the production location again', 'merchboard' ) . '</button></p>';
		echo '</form></details>';
	}

	/**
	 * The button that gives the designer products the base product's current
	 * name (phase 72), shown once creators have designs on it.
	 *
	 * @param BaseProduct $base    Base product.
	 * @param int         $designs Its designs.
	 */
	private function render_product_names( BaseProduct $base, int $designs ): void {
		if ( $designs < 1 ) {
			return;
		}

		echo '<h3>' . esc_html__( 'Product names', 'merchboard' ) . '</h3>';
		/* translators: %s: the base product's name. */
		echo '<p class="description">' . esc_html( sprintf( __( 'A designer product is named after the creator, the base product and the creator\'s own addition. Renaming the base product does not rename the products made before. This gives them all "%s" in place of the earlier name, in the shop too; the creator\'s name and addition stay. A name another product already has, or one without a name of this base product, is left as it is.', 'merchboard' ), $base->name ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(this.dataset.confirm)" data-confirm="' . esc_attr__( 'Rename every designer product of this base product after its current name, also in the shop?', 'merchboard' ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="product_names"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Update product names', 'merchboard' ) . '</button></p></form>';
	}

	/**
	 * The administrator's own image for the creators' catalog (phase 65):
	 * without one, the dashboard draws the blank product in its default colour.
	 *
	 * @param BaseProduct $base Base product.
	 */
	private function render_catalog_image( BaseProduct $base ): void {
		if ( BaseProduct::RETIRED === $base->status ) {
			return;
		}

		// Phase 78: counted in looks, the pictures the browser draws (colours that look alike share one).
		$looks    = array();
		$provider = null === $base->id ? null : $this->bases->provider( $base->id );
		$stale    = array_flip( BlankImages::stale( $base, $provider ) );

		foreach ( BlankImages::slots( $base, $provider ) as $key => $slot ) {
			$look           = BlankImages::look( $slot );
			$looks[ $look ] = ( $looks[ $look ] ?? true ) && ! isset( $stale[ $key ] );
		}

		$made = count( array_filter( $looks ) );

		echo '<hr><h2>' . esc_html__( 'Pictures in the catalog', 'merchboard' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Creators see the blank product on every side in every colour before they start a design. Your browser draws the pictures once, as the designer draws the product, when the base product is saved; creators only load the finished pictures.', 'merchboard' ) . '</p>';
		$urls = BlankImagesActions::urls( (int) $base->id );
		/* translators: 1: pictures made, 2: pictures needed. */
		echo '<div data-merchboard-blank-images data-auto="1" data-job="' . esc_url( $urls['job'] ) . '" data-upload="' . esc_url( $urls['upload'] ) . '"><p data-merchboard-blank-status role="status">' . esc_html( sprintf( __( '%1$d of %2$d pictures are made.', 'merchboard' ), $made, count( $looks ) ) ) . '</p>';
		echo '<p><button type="button" class="button" data-merchboard-blank-redo>' . esc_html__( 'Make all pictures again', 'merchboard' ) . '</button></p></div>';

		$this->render_provider_photos( $base );

		echo '<h3>' . esc_html__( 'Catalog image', 'merchboard' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'What creators see of this product in their catalog before they start a design. Without an own image the product is drawn automatically from its sides in the default colour.', 'merchboard' ) . '</p>';

		if ( $base->catalog_image > 0 ) {
			echo '<p><img src="' . esc_url( DesignerAssetDownload::url( $base->catalog_image ) ) . '" alt="" style="display:block;max-width:12rem;max-height:12rem;object-fit:contain"></p>';
		}

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		/* translators: %d: the longest side in pixels. */
		echo '<p><label for="merchboard-base-catalog-image">' . esc_html( sprintf( __( 'PNG or JPEG, at most %d pixels on each side', 'merchboard' ), BaseProductService::CATALOG_PIXELS ) ) . '</label><br><input type="file" id="merchboard-base-catalog-image" name="catalog_image" accept="image/png,image/jpeg" required></p>';
		echo '<p><button type="submit" name="do" value="catalog_image" class="button">' . esc_html( $base->catalog_image > 0 ? __( 'Replace catalog image', 'merchboard' ) : __( 'Upload catalog image', 'merchboard' ) ) . '</button></p>';
		echo '</form>';

		if ( $base->catalog_image > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="catalog_image_remove"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<p><button type="submit" class="button-link button-link-delete">' . esc_html__( 'Remove catalog image', 'merchboard' ) . '</button></p>';
			echo '</form>';
		}
	}

	/**
	 * One side of the form; null for the empty "new side".
	 *
	 * @phpstan-param list<array{key: string, name: string, hex: string}> $colors
	 *
	 * @param int           $index  Index in the form.
	 * @param BaseView|null $view   The side.
	 * @param bool          $psd    Whether the PSD import is loaded.
	 * @param array[]       $colors The base product's colours (a background per colour).
	 * @param bool          $own    Whether the base product is an own one (sides per size).
	 * @param bool          $no_bleed Whether the side is from Prodigi, which names no bleed (step 79.5).
	 */
	private function render_view( int $index, ?BaseView $view, bool $psd, array $colors = array(), bool $own = false, bool $no_bleed = false ): void {
		$field = static fn( string $name ): string => 'views[' . $index . '][' . $name . ']';
		$value = static fn( ?int $number ): string => null === $number ? '' : (string) $number;

		// The script gives a stored side its arrows; the form sends the sides in this order.
		echo '<fieldset class="card" style="max-width:none;margin-bottom:1em"' . ( null === $view ? '' : ' data-merchboard-side="' . esc_attr( $view->name ) . '"' ) . '><legend><strong>' . esc_html( null === $view ? __( 'New side', 'merchboard' ) : $view->name ) . '</strong></legend>';
		echo '<input type="hidden" name="' . esc_attr( $field( 'key' ) ) . '" value="' . esc_attr( $view->key ?? '' ) . '">';
		echo '<p><label>' . esc_html__( 'Name', 'merchboard' ) . ' <input type="text" name="' . esc_attr( $field( 'name' ) ) . '" maxlength="60" value="' . esc_attr( $view->name ?? '' ) . '"></label>';

		if ( null === $view ) {
			echo ' <span class="description">' . esc_html__( 'Leave empty to add no side.', 'merchboard' ) . '</span>';
		} else {
			/* translators: 1: width in px, 2: height in px. */
			echo ' <span class="description">' . esc_html( sprintf( __( 'Template %1$d × %2$d px', 'merchboard' ), $view->width, $view->height ) ) . '</span>';
		}

		echo '</p>';

		if ( $psd ) {
			// Read in the browser only: the field has no name, so the PSD is never sent.
			echo '<p><label>' . esc_html__( 'Import from PSD', 'merchboard' ) . ' <input type="file" accept=".psd,image/vnd.adobe.photoshop" data-merchboard-psd="' . esc_attr( (string) $index ) . '"></label> ';
			echo '<span class="description" id="' . esc_attr( 'merchboard-psd-status-' . $index ) . '" aria-live="polite">' . esc_html__( 'Layers mb_background, mb_color, mb_shading, mb_highlight, mb_cutout (optional) and mb_print_area. The PSD stays on your computer; only the PNG layers are uploaded when you save.', 'merchboard' ) . '</span></p>';
			// The field has no name: the script sends the photos in batches when the form is saved.
			echo '<p><label>' . esc_html__( 'Colour photos', 'merchboard' ) . ' <input type="file" multiple accept="image/png" data-merchboard-photos="' . esc_attr( (string) $index ) . '"></label> ';
			echo '<span class="description" id="' . esc_attr( 'merchboard-photos-status-' . $index ) . '" aria-live="polite">' . esc_html__( 'Choose all the PNG photos of this side at once. A file named after a colour, e.g. "Black.png", becomes that colour\'s background, and a new colour is added to the list. Check the small pictures: exactly these are uploaded when you save.', 'merchboard' ) . '</span></p>';
			echo '<div id="' . esc_attr( 'merchboard-photos-preview-' . $index ) . '"></div>';
		}

		echo '<table class="widefat" style="max-width:60rem"><tbody>';

		foreach ( BaseView::LAYERS as $layer ) {
			$asset = $view->layers[ $layer ] ?? null;
			echo '<tr><th scope="row" style="width:12rem">' . esc_html( self::layer( $layer ) ) . '</th><td>';

			if ( null !== $asset ) {
				echo '<img src="' . esc_url( DesignerAssetDownload::url( $asset ) ) . '" alt="" style="max-width:80px;max-height:80px;vertical-align:middle;background:repeating-conic-gradient(#ccc 0 25%,#fff 0 50%) 0 0/16px 16px"> ';
				echo '<label><input type="checkbox" name="' . esc_attr( $field( 'clear' ) ) . '[]" value="' . esc_attr( $layer ) . '"> ' . esc_html__( 'Remove', 'merchboard' ) . '</label> ';
			}

			echo '<input type="file" name="' . esc_attr( 'layer_' . $index . '_' . $layer ) . '" accept="image/png">';

			if ( BaseView::CUTOUT === $layer ) {
				echo '<p class="description">' . esc_html__( 'Where this PNG is opaque, the product is shown in front of the design, e.g. the strings of a hoodie (a mask.png). It has the size of the other layers. The print file is not changed, and designs waiting for approval stay valid.', 'merchboard' ) . '</p>';
			}

			if ( BaseView::SILHOUETTE === $layer ) {
				echo '<p class="description">' . esc_html__( 'The product\'s outline: where this PNG is opaque, the product images without background keep the product; everything else becomes transparent. Without it the colour mask is used. Sides with colour photos only need it. It has the size of the other layers.', 'merchboard' ) . '</p>';
				echo '<p><button type="button" class="button merchboard-silhouette-auto" data-index="' . esc_attr( (string) $index ) . '">' . esc_html__( 'Make it from the background', 'merchboard' ) . '</button> <span class="merchboard-silhouette-auto__status" aria-live="polite"></span></p>';
			}

			echo '</td></tr>';
		}

		// A colour's own background (a photo of the product in that colour; review 30.15): used instead of the background and the tinted mask.
		foreach ( $colors as $color ) {
			$layer = BaseView::color_layer( $color['key'] );
			$asset = $view->layers[ $layer ] ?? null;
			/* translators: %s: colour name. */
			echo '<tr><th scope="row" style="width:12rem">' . esc_html( sprintf( __( 'Background in %s', 'merchboard' ), $color['name'] ) ) . '</th><td>';

			if ( null !== $asset ) {
				echo '<img src="' . esc_url( DesignerAssetDownload::url( $asset ) ) . '" alt="" style="max-width:80px;max-height:80px;vertical-align:middle"> ';
				echo '<label><input type="checkbox" name="' . esc_attr( $field( 'clear' ) ) . '[]" value="' . esc_attr( $layer ) . '"> ' . esc_html__( 'Remove', 'merchboard' ) . '</label> ';
			}

			echo '<input type="file" name="' . esc_attr( 'layer_' . $index . '_bg_' . $color['key'] ) . '" accept="image/png"></td></tr>';
		}

		if ( $psd ) {
			$this->render_scene( $index, $view );
		}

		echo '</tbody></table>';
		echo '<p>' . esc_html__( 'Print area in the template (px):', 'merchboard' ) . ' ';

		foreach ( array(
			'x'      => 'X',
			'y'      => 'Y',
			'width'  => __( 'Width', 'merchboard' ),
			'height' => __( 'Height', 'merchboard' ),
		) as $key => $label ) {
			echo '<label>' . esc_html( $label ) . ' <input type="number" min="0" max="8000" step="1" style="width:6rem" name="' . esc_attr( $field( $key ) ) . '" value="' . esc_attr( $value( $view->area[ $key ] ?? null ) ) . '"></label> ';
		}

		echo '</p>';

		if ( $psd ) {
			// A colour's photo first: a white sheet from an import shows nothing to draw on.
			$template = array_values( null === $view ? array() : $view->color_backgrounds() )[0] ?? $view->layers['background'] ?? $view->layers['color'] ?? null;

			echo '<div data-merchboard-area="' . esc_attr( (string) $index ) . '" data-url="' . esc_attr( null === $template ? '' : DesignerAssetDownload::url( $template ) ) . '"></div>';
		}

		echo '<p>' . esc_html__( 'Print size:', 'merchboard' ) . ' ';
		echo '<label>' . esc_html__( 'Width (mm)', 'merchboard' ) . ' <input type="number" min="1" max="' . esc_attr( (string) BaseView::MAX_MM ) . '" step="1" style="width:6rem" name="' . esc_attr( $field( 'width_mm' ) ) . '" value="' . esc_attr( $value( $view->width_mm ?? null ) ) . '"></label> ';
		echo '<label>' . esc_html__( 'Height (mm)', 'merchboard' ) . ' <input type="number" min="1" max="' . esc_attr( (string) BaseView::MAX_MM ) . '" step="1" style="width:6rem" name="' . esc_attr( $field( 'height_mm' ) ) . '" value="' . esc_attr( $value( $view->height_mm ?? null ) ) . '"></label> ';
		echo '<label>' . esc_html__( 'Resolution (dpi)', 'merchboard' ) . ' <input type="number" min="' . esc_attr( (string) BaseView::MIN_DPI ) . '" max="' . esc_attr( (string) BaseView::MAX_DPI ) . '" step="1" style="width:6rem" name="' . esc_attr( $field( 'dpi' ) ) . '" value="' . esc_attr( $value( $view->dpi ?? 300 ) ) . '"></label>';

		if ( null !== $view ) {
			[ $width, $height ] = $view->print_pixels();
			/* translators: 1: width in px, 2: height in px. */
			echo ' <span class="description">' . esc_html( sprintf( __( 'Print file: %1$d × %2$d px', 'merchboard' ), $width, $height ) ) . '</span>';
		}

		// Step 79.5 (ADR-141): Prodigi names no bleed for its print areas.
		if ( $no_bleed ) {
			echo ' <strong>' . esc_html__( 'Without bleed', 'merchboard' ) . '</strong> <span class="description">' . esc_html__( 'Prodigi names no bleed for its print areas: the design field is the print area itself.', 'merchboard' ) . '</span>';
		}

		echo '</p><p><label>' . esc_html__( 'Embroidery pack', 'merchboard' ) . ' ' . self::pack_select( $field( 'thread_pack' ), $view->thread_pack ?? '' ) . '</label> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pack_select() escapes.
		echo '<span class="description">' . esc_html__( 'On an embroidered side, the design keeps to the threads of the pack.', 'merchboard' ) . '</span>';

		// A small design area costs the price of small extra areas (the owner's choice 2026-11-03).
		$small = true === $view?->small;

		echo '</p><p>' . esc_html__( 'Design area:', 'merchboard' ) . ' ';
		echo '<label><input type="radio" name="' . esc_attr( $field( 'small' ) ) . '" value="0"' . checked( $small, false, false ) . '> ' . esc_html__( 'Large', 'merchboard' ) . '</label> ';
		echo '<label><input type="radio" name="' . esc_attr( $field( 'small' ) ) . '" value="1"' . checked( $small, true, false ) . '> ' . esc_html__( 'Small', 'merchboard' ) . '</label> ';
		echo '<span class="description">' . esc_html__( 'As an extra design area, the side costs the base product\'s price for a large or a small area. The most expensive area used is included in the base price.', 'merchboard' ) . '</span>';

		if ( $psd && $own ) {
			echo '</p><div data-merchboard-side-sizes="' . esc_attr( 'views[' . $index . ']' ) . '" data-chosen="' . esc_attr( (string) wp_json_encode( $view->sizes ?? array() ) ) . '"></div><p>';
		} elseif ( null !== $view && array() !== $view->sizes ) {
			// An import's sides per size are set by the provider's print sizes.
			/* translators: %s: sizes. */
			echo '</p><p class="description">' . esc_html( sprintf( __( 'Only for these sizes: %s', 'merchboard' ), implode( ', ', $view->sizes ) ) ) . '</p><p>';
		}

		// ADR-122: where the views of a print around the product face, measured by the import.
		if ( null !== $view && array() !== $view->guides ) {
			$faces = array_map( static fn( array $guide ): string => MeDesignerController::view_name( $guide['label'] ) . ' ' . (string) round( $guide['x'] * 100 ) . ' %', $view->guides );

			/* translators: %s: views with where they face, e.g. "Back 0 %, Front 50 %". */
			echo '</p><p class="description">' . esc_html( sprintf( __( 'Guides for creators (the print goes around the product): %s', 'merchboard' ), implode( ', ', $faces ) ) ) . '</p><p>';
		}

		if ( null !== $view ) {
			echo '</p><p><label><input type="checkbox" name="' . esc_attr( $field( 'remove' ) ) . '" value="1"> ' . esc_html__( 'Remove this side', 'merchboard' ) . '</label>';
		}

		echo '</p></fieldset>';
	}

	/**
	 * The choice of a side's embroidery pack.
	 *
	 * @param string $name    Field name.
	 * @param string $current The chosen pack.
	 * @return string Escaped HTML.
	 */
	private static function pack_select( string $name, string $current ): string {
		$html = '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html__( 'No embroidery', 'merchboard' ) . '</option>';

		foreach ( ThreadPacks::all() as $pack ) {
			$html .= '<option value="' . esc_attr( $pack['id'] ) . '"' . selected( $current, $pack['id'], false ) . '>' . esc_html( $pack['name'] ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * Activate, back to draft and delete.
	 *
	 * @param BaseProduct $base    Base product.
	 * @param int         $designs Number of designs.
	 */
	private function render_status( BaseProduct $base, int $designs ): void {
		echo '<hr><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );

		if ( BaseProduct::RETIRED === $base->status ) {
			echo '<p>' . esc_html__( 'This base product is retired: its products are out of the shop, and it cannot be changed or activated again.', 'merchboard' ) . '</p></form>';

			return;
		}

		if ( BaseProduct::ACTIVE === $base->status ) {
			echo '<p><button type="submit" name="do" value="deactivate" class="button">' . esc_html__( 'Back to draft', 'merchboard' ) . '</button> <span class="description">' . esc_html__( 'Creators can no longer start designs on it. Products in the shop are not affected.', 'merchboard' ) . '</span></p>';
		} else {
			echo '<p><button type="submit" name="do" value="activate" class="button button-primary">' . esc_html__( 'Activate', 'merchboard' ) . '</button> <span class="description">' . esc_html__( 'Creators can design on it.', 'merchboard' ) . '</span></p>';
		}

		if ( 0 === $designs ) {
			echo '<p><button type="submit" name="do" value="delete" class="button-link button-link-delete">' . esc_html__( 'Delete base product', 'merchboard' ) . '</button></p>';
		} else {
			echo '<fieldset style="margin-top:12px;padding:8px 12px;border:1px solid #d63638"><legend>' . esc_html__( 'Retire', 'merchboard' ) . '</legend>';
			echo '<p>' . esc_html__( 'Retiring takes every product of this base product out of the shop (they become drafts and stay for the order history), rejects the designs waiting for approval and tells the creators. It cannot be undone.', 'merchboard' ) . '</p>';
			echo '<p><label><input type="checkbox" name="confirm_retire" value="1"> ' . esc_html__( 'Yes, retire this base product for good.', 'merchboard' ) . '</label></p>';
			echo '<p><button type="submit" name="do" value="retire" class="button button-link-delete">' . esc_html__( 'Retire base product', 'merchboard' ) . '</button></p>';
			echo '</fieldset>';
		}

		echo '</form>';
	}

	/**
	 * "New base product": an own one, or one picked in Printful's or
	 * Gelato's catalog (review 30.15).
	 *
	 * @throws DatabaseException When a base product cannot be read.
	 */
	private function render_new(): void {
		// Read-only parameters; nothing is changed by this request.
		$source  = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$sources = array( '' => __( 'Own base product', 'merchboard' ) );

		if ( Settings::printful_enabled() && null !== $this->printful ) {
			$sources[ PrintfulCatalog::SOURCE ] = __( 'From Printful\'s catalog', 'merchboard' );
		}

		if ( Settings::gelato_enabled() && null !== $this->gelato ) {
			$sources[ GelatoCatalog::SOURCE ] = __( 'From a Gelato template', 'merchboard' );
		}

		if ( Settings::prodigi_enabled() && null !== $this->prodigi ) {
			$sources[ ProdigiCatalog::SOURCE ] = __( 'From Prodigi\'s catalogue', 'merchboard' );
		}

		if ( Settings::printify_enabled() && null !== $this->printify ) {
			$sources[ PrintifyCatalog::SOURCE ] = __( 'From Printify\'s catalog', 'merchboard' );
		}

		if ( Settings::podbase_enabled() && null !== $this->podbase ) {
			$sources[ PodbaseCatalog::SOURCE ] = __( 'From Podbase\'s catalog', 'merchboard' );
		}

		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← All base products', 'merchboard' ) . '</a></p>';

		if ( count( $sources ) > 1 ) {
			$links = array();

			foreach ( $sources as $key => $label ) {
				$links[] = $key === $source ? '<strong>' . esc_html( $label ) . '</strong>' : '<a href="' . esc_url( self::new_url( array( 'source' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
			}

			echo '<p class="subsubsub" style="float:none">' . implode( ' | ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}

		if ( PrintfulCatalog::SOURCE === $source && null !== $this->printful && isset( $sources[ $source ] ) ) {
			$this->render_printful_catalog( $this->printful );
		} elseif ( GelatoCatalog::SOURCE === $source && null !== $this->gelato && isset( $sources[ $source ] ) ) {
			$this->render_gelato_template( $this->gelato );
		} elseif ( ProdigiCatalog::SOURCE === $source && null !== $this->prodigi && isset( $sources[ $source ] ) ) {
			$this->render_prodigi_catalog( $this->prodigi );
		} elseif ( PrintifyCatalog::SOURCE === $source && null !== $this->printify && isset( $sources[ $source ] ) ) {
			$this->render_printify_catalog( $this->printify );
		} elseif ( PodbaseCatalog::SOURCE === $source && null !== $this->podbase && isset( $sources[ $source ] ) ) {
			$this->render_podbase_catalog( $this->podbase );
		} else {
			$this->render_form( null );
		}
	}

	/**
	 * Printful's catalog: search by words and category, then pick a product.
	 *
	 * @param PrintfulCatalog $printful Printful's catalog.
	 */
	private function render_printful_catalog( PrintfulCatalog $printful ): void {
		if ( ! $this->printful_ready ) {
			echo '<p>' . esc_html__( 'Enter the Printful API token under Settings → Product designer first.', 'merchboard' ) . '</p>';

			return;
		}

		// Read-only parameters; nothing is changed by this request.
		$query     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$category  = isset( $_GET['category'] ) ? absint( $_GET['category'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$pick      = isset( $_GET['pick'] ) ? absint( $_GET['pick'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$group     = isset( $_GET['group'] ) ? absint( $_GET['group'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$technique = isset( $_GET['technique'] ) ? sanitize_key( wp_unslash( $_GET['technique'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$page      = isset( $_GET['catalog_page'] ) ? absint( $_GET['catalog_page'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		$search = array(
			'source'       => PrintfulCatalog::SOURCE,
			'q'            => $query,
			'category'     => $category,
			'technique'    => $technique,
			'catalog_page' => $page > 1 ? $page : 0,
		);

		if ( $pick > 0 ) {
			$this->render_pick( $printful, PrintfulCatalog::SOURCE, (string) $pick, $group, $search, self::new_url( $search ) );

			return;
		}

		try {
			$labels     = $printful->category_labels();
			$techniques = $printful->techniques();
			$technique  = in_array( $technique, $techniques, true ) ? $technique : '';
			$found      = $printful->browse( $query, isset( $labels[ $category ] ) ? $category : 0, $technique, $page );
			$limited    = $printful->limited_to_eu();
		} catch ( PrintfulException $e ) {
			$this->provider_error( $e->reason(), $e->call, $e->detail );

			return;
		}

		echo '<p>' . esc_html__( 'Pick the product. Only products sold in Europe that can be sent to Denmark are listed. Printful renders it without a design in every colour you tick; those photos are what creators design on, and the print areas are measured on them. All-over products are designed on their flat sewing pattern instead.', 'merchboard' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( DesignerMenu::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( DesignerMenu::BASES ) . '"><input type="hidden" name="view" value="new"><input type="hidden" name="source" value="' . esc_attr( PrintfulCatalog::SOURCE ) . '">';
		echo '<p><label>' . esc_html__( 'Search', 'merchboard' ) . ' <input type="search" name="q" value="' . esc_attr( $query ) . '" class="regular-text"></label> ';
		echo '<label>' . esc_html__( 'Category', 'merchboard' ) . ' <select name="category"><option value="0">' . esc_html__( '— All —', 'merchboard' ) . '</option>';

		foreach ( $labels as $id => $label ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $category, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}

		echo '</select></label> ';

		if ( array() !== $techniques ) {
			echo '<label>' . esc_html__( 'Technique', 'merchboard' ) . ' <select name="technique"><option value="">' . esc_html__( '— All —', 'merchboard' ) . '</option>';

			foreach ( $techniques as $key ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $technique, $key, false ) . '>' . esc_html( self::technique_label( $key ) ) . '</option>';
			}

			echo '</select></label> ';
		}

		echo '<button type="submit" class="button">' . esc_html__( 'Show', 'merchboard' ) . '</button></p></form>';

		if ( ! $limited ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Printful\'s newest API does not answer right now, so the list is not limited to Europe. A product you pick is still checked.', 'merchboard' ) . '</p></div>';
		}

		/* translators: %d: number of products. */
		echo '<p class="description">' . esc_html( sprintf( _n( '%d product.', '%d products.', $found['total'], 'merchboard' ), $found['total'] ) ) . '</p>';

		if ( array() === $found['products'] ) {
			echo '<p>' . esc_html__( 'No products found.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<ul style="display:grid;grid-template-columns:repeat(auto-fill,minmax(10rem,1fr));gap:12px;list-style:none;margin:1em 0;padding:0">';

		foreach ( $found['products'] as $product ) {
			echo '<li class="card" style="margin:0;padding:8px;min-width:0"><a href="' . esc_url( self::new_url( array_merge( $search, array( 'pick' => $product['id'] ) ) ) ) . '" style="display:block;text-decoration:none">';

			if ( '' !== $product['image'] ) {
				echo '<img src="' . esc_url( $product['image'] ) . '" alt="" loading="lazy" style="display:block;width:100%;height:auto;aspect-ratio:1;object-fit:contain">';
			}

			echo '<strong style="display:block;margin-top:6px">' . esc_html( $product['title'] ) . '</strong><span class="description">' . esc_html( trim( $product['brand'] . ' ' . $product['model'] ) ) . '</span>';

			if ( array() !== $product['techniques'] ) {
				echo '<p class="description" style="margin:4px 0 0;font-size:12px">' . esc_html( implode( ', ', array_map( array( self::class, 'technique_label' ), $product['techniques'] ) ) ) . '</p>';
			}

			echo '</a></li>';
		}

		echo '</ul>';
		echo self::pager( $search, $found['page'], $found['pages'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pager() escapes.
	}

	/**
	 * A technique of Printful's for the administrator.
	 *
	 * @param string $key Technique key.
	 */
	private static function technique_label( string $key ): string {
		return match ( $key ) {
			'dtg'         => __( 'Direct-to-garment print', 'merchboard' ),
			'embroidery'  => __( 'Embroidery', 'merchboard' ),
			'cut-sew'     => __( 'All-over print (cut and sewn)', 'merchboard' ),
			'sublimation' => __( 'Sublimation', 'merchboard' ),
			'dtfilm'      => __( 'Print on film (DTF)', 'merchboard' ),
			'digital'     => __( 'Digital print', 'merchboard' ),
			'uv'          => __( 'UV print', 'merchboard' ),
			'knitwear'    => __( 'Knitwear', 'merchboard' ),
			default       => ucfirst( str_replace( array( '-', '_' ), ' ', $key ) ),
		};
	}

	/**
	 * Links to the previous and next page of a catalog.
	 *
	 * @param array<string, int|string> $args  The catalog's query arguments.
	 * @param int                       $page  Page.
	 * @param int                       $pages Pages.
	 */
	private static function pager( array $args, int $page, int $pages ): string {
		if ( $pages < 2 ) {
			return '';
		}

		$links = array();

		if ( $page > 1 ) {
			$links[] = '<a class="button" href="' . esc_url( self::new_url( array_merge( $args, array( 'catalog_page' => $page - 1 ) ) ) ) . '">' . esc_html__( '← Previous', 'merchboard' ) . '</a>';
		}

		/* translators: 1: page, 2: pages. */
		$links[] = '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'merchboard' ), $page, $pages ) ) . '</span>';

		if ( $page < $pages ) {
			$links[] = '<a class="button" href="' . esc_url( self::new_url( array_merge( $args, array( 'catalog_page' => $page + 1 ) ) ) ) . '">' . esc_html__( 'Next →', 'merchboard' ) . '</a>';
		}

		return '<p style="display:flex;gap:1em;align-items:center">' . implode( ' ', $links ) . '</p>';
	}

	/**
	 * Prodigi's catalogue as an overview (ADR-102): every product, by words
	 * and category; then pick a product. Only products with an SKU with
	 * mockups by the owner's list are listed (step 79.2, ADR-138).
	 *
	 * @param ProdigiCatalog $prodigi Prodigi's catalogue.
	 */
	private function render_prodigi_catalog( ProdigiCatalog $prodigi ): void {
		if ( ! $this->prodigi_ready ) {
			echo '<p>' . esc_html__( 'Enter the Prodigi API key under Settings → Product designer first.', 'merchboard' ) . '</p>';

			return;
		}

		// Read-only parameters; nothing is changed by this request.
		$query    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$category = isset( $_GET['category'] ) ? sanitize_text_field( wp_unslash( $_GET['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$pick     = isset( $_GET['pick'] ) ? sanitize_text_field( wp_unslash( $_GET['pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$group    = isset( $_GET['group'] ) ? absint( $_GET['group'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$page     = isset( $_GET['catalog_page'] ) ? absint( $_GET['catalog_page'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		$search = array(
			'source'       => ProdigiCatalog::SOURCE,
			'q'            => $query,
			'category'     => $category,
			'catalog_page' => $page > 1 ? $page : 0,
		);

		if ( '' !== $pick ) {
			$this->render_pick( $prodigi, ProdigiCatalog::SOURCE, $pick, $group, $search, self::new_url( $search ) );

			return;
		}

		try {
			$labels   = $prodigi->category_labels();
			$category = isset( $labels[ $category ] ) ? $category : '';
			$found    = $prodigi->browse( $query, $category, $page );
		} catch ( ProdigiException $e ) {
			$this->provider_error( $e->reason(), $e->call, $e->detail );

			return;
		}

		echo '<p>' . esc_html__( 'Prodigi\'s products with mockups: search or pick a category, then pick the product. Only the variants the mockup list gives mockups can be used; products without any are not shown. Creators design on a white sheet in the shape of the print area, and Prodigi makes the mockups. The product\'s page shows its colours, sizes and print areas before you import it.', 'merchboard' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( DesignerMenu::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( DesignerMenu::BASES ) . '"><input type="hidden" name="view" value="new"><input type="hidden" name="source" value="' . esc_attr( ProdigiCatalog::SOURCE ) . '">';
		echo '<p><label>' . esc_html__( 'Search', 'merchboard' ) . ' <input type="search" name="q" value="' . esc_attr( $query ) . '" class="regular-text"></label> ';
		echo '<label>' . esc_html__( 'Category', 'merchboard' ) . ' <select name="category"><option value="">' . esc_html__( '— All —', 'merchboard' ) . '</option>';

		foreach ( $labels as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $category, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}

		echo '</select></label> <button type="submit" class="button">' . esc_html__( 'Show', 'merchboard' ) . '</button></p></form>';
		/* translators: %d: number of products. */
		echo '<p class="description">' . esc_html( sprintf( _n( '%d product.', '%d products.', $found['total'], 'merchboard' ), $found['total'] ) ) . '</p>';

		if ( array() === $found['products'] ) {
			echo '<p>' . esc_html__( 'No products found.', 'merchboard' ) . '</p>';

			return;
		}

		// Step 79.3 (ADR-139): where the variants may be made, from the settings; the choice filters the list at once and goes with the product picked (it is not saved here).
		$regions = ProdigiRegions::of( null );

		echo '<h3 style="margin-bottom:4px">' . esc_html__( 'Production location', 'merchboard' ) . '</h3>';
		ProdigiRegionPicker::render( 'merchboard-prodigi-import-regions', ProdigiRegions::options( ProdigiScenes::region_lists() ), $regions['regions'], $regions['mode'], 'merchboard-prodigi-products' );
		/* translators: 1: variants that can be used, 2: all variants. Kept as written: the list's script fills in the numbers. */
		$count = __( '%1$d of %2$d variants can be used', 'merchboard' );

		echo '<ul id="merchboard-prodigi-products" data-count="' . esc_attr( $count ) . '" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(12rem,1fr));gap:12px;list-style:none;margin:1em 0;padding:0">';

		foreach ( $found['products'] as $product ) {
			$usable = ProdigiRegions::usable_count( $product['places'], $regions['regions'], $regions['mode'] );

			echo '<li class="card" data-places="' . esc_attr( (string) wp_json_encode( (object) $product['places'] ) ) . '" data-total="' . esc_attr( (string) $product['total'] ) . '" style="margin:0;padding:8px;min-width:0"' . ( 0 === $usable ? ' hidden' : '' ) . '><a href="' . esc_url( self::new_url( array_merge( $search, array( 'pick' => $product['id'] ) ) ) ) . '" style="display:block;text-decoration:none">';
			echo '<strong style="display:block">' . esc_html( $product['title'] ) . '</strong>';
			echo '<span class="description" style="display:block;font-size:12px">' . esc_html( $labels[ $product['category'] ] ?? $product['category'] ) . '</span>';
			echo '<code style="display:block;margin-top:4px;font-size:11px;overflow-wrap:anywhere">' . esc_html( $product['id'] ) . '</code>';
			echo '<span data-usable style="display:block;margin-top:4px;font-size:12px">' . esc_html( sprintf( $count, $usable, $product['total'] ) ) . '</span>';
			echo '</a></li>';
		}

		echo '</ul>';
		echo '<p class="description" data-none-shown hidden>' . esc_html__( 'No product on this page has variants made in the chosen production locations.', 'merchboard' ) . '</p>';
		echo self::pager( $search, $found['page'], $found['pages'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pager() escapes.
	}

	/**
	 * Prodigi's variants that cannot be used, by why (step 79.2, ADR-138):
	 * no mockups by the owner's list, unknown to the list, or without a print
	 * area at Prodigi.
	 *
	 * @param array<mixed> $removed    Why, by SKU.
	 * @param bool         $on_product The variants are on the base product (one imported before 2.16).
	 */
	private static function render_removed( array $removed, bool $on_product = false ): void {
		$reasons = array(
			ProdigiScenes::NONE     => __( 'No mockups by the mockup list', 'merchboard' ),
			ProdigiScenes::UNKNOWN  => __( 'New variant at the provider – run the mockup list again', 'merchboard' ),
			ProdigiCatalog::NO_AREA => __( 'No print area at the provider', 'merchboard' ),
		);
		$by      = array();

		foreach ( $removed as $sku => $why ) {
			if ( is_string( $why ) && isset( $reasons[ $why ] ) ) {
				$by[ $why ][] = (string) $sku;
			}
		}

		$count = array_sum( array_map( 'count', $by ) );

		if ( 0 === $count ) {
			return;
		}

		echo '<p>' . esc_html(
			$on_product
				/* translators: %d: number of variants. */
				? sprintf( _n( '%d variant of this base product gets no mockups: its side keeps the designer\'s image.', '%d variants of this base product get no mockups: their sides keep the designer\'s images.', $count, 'merchboard' ), $count )
				/* translators: %d: number of variants. */
				: sprintf( _n( '%d variant cannot be used and is left out:', '%d variants cannot be used and are left out:', $count, 'merchboard' ), $count )
		) . '</p>';

		foreach ( $by as $why => $skus ) {
			echo '<details style="margin-bottom:6px"><summary>' . esc_html( $reasons[ $why ] . ' (' . count( $skus ) . ')' ) . '</summary><p><code style="overflow-wrap:anywhere">' . esc_html( implode( ', ', $skus ) ) . '</code></p></details>';
		}
	}

	/**
	 * What a Prodigi import left out besides whole variants (step 79.5,
	 * ADR-141): sides beyond the most sides, print areas too large to print,
	 * groups of sizes beyond the most sides, and a list of SKUs cut short.
	 *
	 * @param array<mixed> $warnings The import's warnings.
	 */
	private static function render_warnings( array $warnings ): void {
		$lines = array();

		foreach ( $warnings as $one ) {
			if ( ! is_array( $one ) || ! is_string( $one['code'] ?? null ) ) {
				continue;
			}

			$name = is_string( $one['name'] ?? null ) ? $one['name'] : '';
			$size = is_int( $one['width_mm'] ?? null ) && is_int( $one['height_mm'] ?? null ) && $one['width_mm'] > 0 && $one['height_mm'] > 0
				/* translators: 1: a side, 2: width in mm, 3: height in mm. */
				? sprintf( __( '%1$s (%2$d × %3$d mm)', 'merchboard' ), $name, $one['width_mm'], $one['height_mm'] )
				: $name;
			$sizes = is_array( $one['sizes'] ?? null ) ? implode( ', ', array_filter( $one['sizes'], 'is_string' ) ) : '';
			$line  = match ( $one['code'] ) {
				/* translators: 1: a side with its print size, 2: the most sides. */
				ProdigiCatalog::WARN_SIDES     => sprintf( __( '%1$s is left out: a base product from Prodigi has at most %2$d sides.', 'merchboard' ), $size, ProdigiCatalog::MAX_SIDES ),
				/* translators: 1: a side with its print size, 2: the largest print size in mm. */
				ProdigiCatalog::WARN_TOO_LARGE => sprintf( __( '%1$s is left out: it is larger than %2$d mm, or its print file would be too large.', 'merchboard' ), $size, BaseView::MAX_MM ),
				/* translators: 1: a group of sizes, 2: the most sides. */
				ProdigiCatalog::WARN_VIEWS     => sprintf( __( '%1$s is left out: a base product has at most %2$d sides.', 'merchboard' ), $size, BaseProduct::MAX_VIEWS ),
				/* translators: %d: the most SKUs read. */
				ProdigiCatalog::WARN_ROWS      => sprintf( __( 'Prodigi lists more than %d SKUs of this product: only those were read, so variants may be missing.', 'merchboard' ), ProdigiApi::MAX_ROWS ),
				default                        => '',
			};

			if ( '' !== $line ) {
				/* translators: %s: sizes. */
				$lines[] = '' === $sizes ? $line : $line . ' ' . sprintf( __( 'Sizes: %s', 'merchboard' ), $sizes );
			}
		}

		if ( array() === $lines ) {
			return;
		}

		echo '<p>' . esc_html__( 'The import left this out:', 'merchboard' ) . '</p><ul style="list-style:disc;margin-left:1.5em">';

		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}

		echo '</ul>';
	}

	/**
	 * Printify's catalog: search the words, pick a product, then its producer.
	 * Producers anywhere are offered, the ones in the EU first.
	 *
	 * @param PrintifyCatalog $printify Printify's catalog.
	 */
	private function render_printify_catalog( PrintifyCatalog $printify ): void {
		if ( ! $this->printify_ready ) {
			echo '<p>' . esc_html__( 'Enter the Printify access token under Settings → Product designer first.', 'merchboard' ) . '</p>';

			return;
		}

		// Read-only parameters; nothing is changed by this request.
		$query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$pick  = isset( $_GET['pick'] ) ? sanitize_text_field( wp_unslash( $_GET['pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		// Not "blueprint": WooCommerce stops every admin page with that parameter.
		$blueprint = isset( $_GET['printify_product'] ) ? absint( $_GET['printify_product'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$group     = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$eu_only   = isset( $_GET['eu'] ) && '1' === $_GET['eu']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$page      = isset( $_GET['catalog_page'] ) ? absint( $_GET['catalog_page'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$producer  = isset( $_GET['producer'] ) ? absint( $_GET['producer'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$groups    = self::printify_groups();
		$group     = isset( $groups[ $group ] ) ? $group : '';
		$args      = array(
			'source'       => PrintifyCatalog::SOURCE,
			'q'            => $query,
			'group'        => $group,
			'eu'           => $eu_only ? '1' : '',
			'producer'     => $producer,
			'catalog_page' => $page > 1 ? $page : 0,
		);

		if ( '' !== $pick ) {
			// From the producers of a product back to them, else back to the catalog.
			$this->render_pick( $printify, PrintifyCatalog::SOURCE, $pick, 0, array(), self::new_url( array_merge( $args, array( 'printify_product' => $blueprint ) ) ) );

			return;
		}

		try {
			if ( $blueprint > 0 ) {
				$this->render_printify_producers( $printify, $blueprint, $eu_only, $args );

				return;
			}

			$producers = $printify->all_producers( $eu_only );
			$producer  = in_array( $producer, array_column( $producers, 'id' ), true ) ? $producer : 0;
			$found     = $printify->browse( $query, $group, $eu_only, $page, $producer );
		} catch ( PrintifyException $e ) {
			$this->provider_error( $e->reason(), $e->call, $e->detail );

			return;
		}

		echo '<p>' . esc_html__( 'Pick a product, then its producer. The import brings the colours, sizes and print areas. You add your own photos afterwards and draw the print area on them.', 'merchboard' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( DesignerMenu::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( DesignerMenu::BASES ) . '"><input type="hidden" name="view" value="new"><input type="hidden" name="source" value="' . esc_attr( PrintifyCatalog::SOURCE ) . '">';
		echo '<p><label>' . esc_html__( 'Search', 'merchboard' ) . ' <input type="search" name="q" value="' . esc_attr( $query ) . '" class="regular-text"></label> ';
		echo '<label>' . esc_html__( 'Category', 'merchboard' ) . ' <select name="group"><option value="">' . esc_html__( '— All —', 'merchboard' ) . '</option>';

		foreach ( $groups as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $group, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}

		echo '</select></label> <label>' . esc_html__( 'Producer', 'merchboard' ) . ' <select name="producer"><option value="">' . esc_html__( '— All —', 'merchboard' ) . '</option>';

		foreach ( $producers as $entry ) {
			echo '<option value="' . esc_attr( (string) $entry['id'] ) . '"' . selected( $producer, $entry['id'], false ) . '>' . esc_html( self::with_country( $entry['title'], $entry['country'] ) ) . '</option>';
		}

		echo '</select></label> <label><input type="checkbox" name="eu" value="1"' . checked( $eu_only, true, false ) . '> ' . esc_html__( 'Only producers in the EU', 'merchboard' ) . '</label> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Show', 'merchboard' ) . '</button></p></form>';

		self::render_printify_places( $eu_only ? $printify->all_producers() : $producers );

		/* translators: %d: number of products. */
		echo '<p class="description">' . esc_html( sprintf( _n( '%d product.', '%d products.', $found['total'], 'merchboard' ), $found['total'] ) ) . ( $eu_only ? ' ' . esc_html__( 'A producer is in the EU by the address Printify shows for it, or by the country chosen under "Producers that make the products in the EU".', 'merchboard' ) : '' ) . '</p>';

		if ( ! $found['complete'] ) {
			echo '<p class="description">' . esc_html__( 'The producers are being read in the background. Reload the page in a minute to see all of them on the products.', 'merchboard' ) . '</p>';
		}

		if ( array() === $found['products'] ) {
			echo '<p>' . esc_html__( 'No products found.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<ul style="display:grid;grid-template-columns:repeat(auto-fill,minmax(10rem,1fr));gap:12px;list-style:none;margin:1em 0;padding:0">';

		foreach ( $found['products'] as $product ) {
			// With a producer chosen, a product goes straight to the import.
			$target = array_merge( $args, $producer > 0 ? array( 'pick' => $product['id'] . '-' . $producer ) : array( 'printify_product' => $product['id'] ) );

			echo '<li class="card" style="margin:0;padding:8px;min-width:0"><a href="' . esc_url( self::new_url( $target ) ) . '" style="display:block;text-decoration:none">';
			echo '<img src="' . esc_url( PrintifyThumbnails::url( $product['id'] ) ) . '" alt="" loading="lazy" width="' . esc_attr( (string) PrintifyCatalog::THUMB ) . '" height="' . esc_attr( (string) PrintifyCatalog::THUMB ) . '" style="display:block;width:100%;height:auto;aspect-ratio:1;object-fit:contain">';
			echo '<strong style="display:block;margin-top:6px">' . esc_html( $product['title'] ) . '</strong><span class="description">' . esc_html( $product['brand'] ) . '</span></a>';
			echo self::producer_line( $product['producers'] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- producer_line() escapes.
		}

		echo '</ul>';

		echo self::pager( $args, $found['page'], $found['pages'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pager() escapes.
	}

	/**
	 * The administrator's own country for producers that make the products
	 * in the EU away from their address at Printify (2.16.4).
	 *
	 * @param array<array{id: int, title: string, country: string, city: string, eu: bool}> $producers Every producer.
	 */
	private static function render_printify_places( array $producers ): void {
		$chosen = PrintifyCatalog::chosen_places();
		$names  = array_column( $producers, 'title', 'id' );
		$start  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="printify_place">' . wp_nonce_field( BaseProductActions::ACTION, '_wpnonce', true, false );

		usort( $producers, static fn( array $a, array $b ): int => strcasecmp( $a['title'], $b['title'] ) );

		echo '<details' . ( array() === $chosen ? '' : ' open' ) . ' style="margin:0 0 1em"><summary><strong>' . esc_html__( 'Producers that make the products in the EU', 'merchboard' ) . '</strong></summary>';
		echo '<p class="description">' . esc_html__( 'Printify shows one address per producer, which is not always where it makes the products: a producer can have its address in the US and make phone cases in Italy. The country chosen here is used by the EU filter and shown at the producer.', 'merchboard' ) . '</p>';

		if ( array() !== $chosen ) {
			echo '<ul>';

			foreach ( $chosen as $id => $country ) {
				echo '<li>' . esc_html( ( $names[ $id ] ?? '#' . $id ) . ': ' . $country ) . ' ' . $start . '<input type="hidden" name="producer" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="country" value=""><button type="submit" class="button-link">' . esc_html__( 'Use Printify\'s address again', 'merchboard' ) . '</button></form></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $start is escaped above.
			}

			echo '</ul>';
		}

		echo '<p>' . $start . '<label>' . esc_html__( 'Producer', 'merchboard' ) . ' <select name="producer" required><option value="">' . esc_html__( '— Choose —', 'merchboard' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $start is escaped above.

		foreach ( $producers as $entry ) {
			echo '<option value="' . esc_attr( (string) $entry['id'] ) . '">' . esc_html( self::with_country( $entry['title'], $entry['country'] ) ) . '</option>';
		}

		echo '</select></label> <label>' . esc_html__( 'Makes the products in', 'merchboard' ) . ' <select name="country" required><option value="">' . esc_html__( '— Choose —', 'merchboard' ) . '</option>';

		foreach ( PrintifyCatalog::eu_countries() as $code ) {
			echo '<option value="' . esc_attr( $code ) . '">' . esc_html( self::country_name( $code ) ) . '</option>';
		}

		echo '</select></label> <button type="submit" class="button">' . esc_html__( 'Save', 'merchboard' ) . '</button></form></p></details>';
	}

	/**
	 * A country's name in the store's language when WooCommerce knows it, else
	 * its code.
	 *
	 * @param string $code Country code.
	 */
	private static function country_name( string $code ): string {
		$list  = function_exists( 'WC' ) ? WC()->countries : null;
		$names = is_object( $list ) && method_exists( $list, 'get_countries' ) ? $list->get_countries() : array();
		$names = is_array( $names ) ? $names : array();
		$name  = is_string( $names[ $code ] ?? null ) ? $names[ $code ] : '';

		return '' === $name ? $code : html_entity_decode( $name, ENT_QUOTES ) . ' (' . $code . ')';
	}

	/**
	 * The producers of a product on its card: the first three with their
	 * country, the ones in the EU first, and how many more there are.
	 *
	 * @param array<array{id: int, title: string, country: string, eu: bool}> $producers Producers.
	 */
	private static function producer_line( array $producers ): string {
		if ( array() === $producers ) {
			return '';
		}

		$names = array_map( static fn( array $producer ): string => self::with_country( $producer['title'], $producer['country'] ), array_slice( $producers, 0, 3 ) );
		$more  = count( $producers ) - count( $names );

		/* translators: %d: number of further producers. */
		return '<p class="description" style="margin:4px 0 0;font-size:12px">' . esc_html( implode( ', ', $names ) . ( $more > 0 ? ' ' . sprintf( __( '+%d more', 'merchboard' ), $more ) : '' ) ) . '</p>';
	}

	/**
	 * A button one step back while a base product is made.
	 *
	 * @param string $url The step before.
	 */
	private static function back_button( string $url ): string {
		return '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( '← Back', 'merchboard' ) . '</a></p>';
	}

	/**
	 * A producer's name with its country, when it has one.
	 *
	 * @param string $title   Name.
	 * @param string $country Country code.
	 */
	private static function with_country( string $title, string $country ): string {
		return '' === $country ? $title : $title . ' (' . $country . ')';
	}

	/**
	 * The groups of Printify's catalog by name, for the administrator.
	 *
	 * @return array<string, string>
	 */
	private static function printify_groups(): array {
		return array(
			'tshirts'     => __( 'T-shirts', 'merchboard' ),
			'hoodies'     => __( 'Hoodies', 'merchboard' ),
			'sweatshirts' => __( 'Sweatshirts', 'merchboard' ),
			'clothing'    => __( 'Other clothing and shoes', 'merchboard' ),
			'headwear'    => __( 'Caps and hats', 'merchboard' ),
			'drinkware'   => __( 'Mugs and bottles', 'merchboard' ),
			'bags'        => __( 'Bags', 'merchboard' ),
			'wall'        => __( 'Posters and wall art', 'merchboard' ),
			'tech'        => __( 'Phone and tech', 'merchboard' ),
			'home'        => __( 'Home and kitchen', 'merchboard' ),
			'paper'       => __( 'Stickers and paper', 'merchboard' ),
			'accessories' => __( 'Jewellery and accessories', 'merchboard' ),
			'pets'        => __( 'Pets', 'merchboard' ),
			'other'       => __( 'Other', 'merchboard' ),
		);
	}

	/**
	 * The producers of a Printify product.
	 *
	 * @param PrintifyCatalog $printify  Printify's catalog.
	 * @param int             $blueprint The product.
	 * @param bool            $eu_only   Only producers in the EU.
	 * @param array           $args      The catalog's filters, which go along.
	 * @throws PrintifyException When Printify refuses or fails.
	 *
	 * @phpstan-param array<string, int|string> $args
	 */
	private function render_printify_producers( PrintifyCatalog $printify, int $blueprint, bool $eu_only, array $args ): void {
		$producers = $printify->producers( $blueprint, $eu_only );

		echo self::back_button( self::new_url( $args ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- back_button() escapes.
		echo '<img src="' . esc_url( PrintifyThumbnails::url( $blueprint ) ) . '" alt="" width="' . esc_attr( (string) PrintifyCatalog::THUMB ) . '" height="' . esc_attr( (string) PrintifyCatalog::THUMB ) . '" style="max-width:100%;height:auto">';

		if ( array() === $producers ) {
			echo '<p>' . esc_html__( 'No producer makes this product.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<p>' . esc_html__( 'Choose the producer. Colours, sizes and print areas differ between them. The ones in the EU are listed first; the place is the address Printify shows for the producer.', 'merchboard' ) . '</p><ul>';

		foreach ( $producers as $producer ) {
			echo '<li><a href="' . esc_url( self::new_url( array_merge( $args, array( 'printify_product' => $blueprint, 'pick' => $blueprint . '-' . $producer['id'] ) ) ) ) . '">' . esc_html( $producer['title'] ) . '</a> ' . esc_html( trim( $producer['city'] . ', ' . $producer['country'], ', ' ) ) . '</li>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}

		echo '</ul>';
	}

	/**
	 * A Gelato template by its id: Gelato has no call that lists templates or
	 * shows its products, and only a template can be rendered.
	 *
	 * @param GelatoCatalog $gelato Gelato.
	 */
	private function render_gelato_template( GelatoCatalog $gelato ): void {
		if ( ! $this->gelato_ready ) {
			echo '<p>' . esc_html__( 'Enter the Gelato API key and store id under Settings → Product designer first.', 'merchboard' ) . '</p>';

			return;
		}

		// A read-only parameter; nothing is changed by this request.
		$template = isset( $_GET['template'] ) ? sanitize_text_field( wp_unslash( $_GET['template'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		if ( '' !== $template ) {
			$this->render_pick( $gelato, GelatoCatalog::SOURCE, $template, 0, array(), self::new_url( array( 'source' => GelatoCatalog::SOURCE ) ) );

			return;
		}

		echo '<p>' . esc_html__( 'Gelato renders products only from a template. Make one template in the Gelato dashboard of the product you want, with the colours and sizes creators may choose, one named image layer per side and at least one mockup: Gelato makes the photos from the mockups in the template. Any design in it is never shown: we replace it with an empty file and later with the creators\' print files. The template id is in the template\'s address at Gelato.', 'merchboard' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( DesignerMenu::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( DesignerMenu::BASES ) . '"><input type="hidden" name="view" value="new"><input type="hidden" name="source" value="' . esc_attr( GelatoCatalog::SOURCE ) . '">';
		echo '<p><label>' . esc_html__( 'Gelato template id', 'merchboard' ) . ' <input type="text" name="template" required class="regular-text" pattern="[A-Za-z0-9-]{1,100}" autocomplete="off"></label> <button type="submit" class="button">' . esc_html__( 'Fetch', 'merchboard' ) . '</button></p></form>';
	}

	/**
	 * The picked product: tick its colours, sizes and sides, set the base
	 * price and create it.
	 *
	 * @param CatalogRenderer $renderer The provider.
	 * @param string          $source   `printful` or `gelato`.
	 * @param string          $ref      The provider's product or template.
	 * @param int             $group    The group of sizes with the same print sizes.
	 * @param array           $keep     Query arguments that go along to another group of sizes.
	 * @param string          $back     The step before; '' for no button.
	 *
	 * @phpstan-param array<string, int|string> $keep
	 */
	private function render_pick( CatalogRenderer $renderer, string $source, string $ref, int $group = 0, array $keep = array(), string $back = '' ): void {
		if ( '' !== $back ) {
			echo self::back_button( $back ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- back_button() escapes.
		}

		try {
			$choice = $renderer->choice( $ref, $group );
		} catch ( PrintfulException | GelatoException | ProdigiException | PrintifyException | PodbaseException $e ) {
			$this->provider_error( $e->reason(), $e->call, $e->detail );

			return;
		}

		$flat    = true === ( $choice['flat'] ?? false );
		$printed = true === ( $choice['printed'] ?? false );
		// Sizes in inches are shown in centimetres unless inches are asked for (the owner's choice 2026-11-02).
		$inches = in_array( $source, array( PrintfulCatalog::SOURCE, PrintifyCatalog::SOURCE ), true ) && SizeUnits::has_inches( $choice['sizes'] );
		$in_cm  = $inches && ! ( isset( $_GET['units'] ) && 'in' === $_GET['units'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$choice = $in_cm ? SizeUnits::choice( $choice ) : $choice;

		$defaults = array_values( array_intersect( array( 'front', 'back' ), array_column( $choice['sides'], 'placement' ) ) );
		$defaults = PrintfulCatalog::SOURCE === $source && true !== ( $choice['flat'] ?? false ) ? $defaults : array_column( $choice['sides'], 'placement' );
		$defaults = array() === $defaults ? array_slice( array_column( $choice['sides'], 'placement' ), 0, 1 ) : $defaults;

		echo '<h2>' . esc_html( $choice['name'] ) . '</h2>';

		if ( $inches ) {
			$link = $in_cm ? '<a href="' . esc_url( add_query_arg( 'units', 'in' ) ) . '">' . esc_html__( 'Show the sizes in inches', 'merchboard' ) . '</a>' : '<a href="' . esc_url( remove_query_arg( 'units' ) ) . '">' . esc_html__( 'Show the sizes in centimetres', 'merchboard' ) . '</a>';
			$note = $in_cm && SizeUnits::has_inches( $choice['sizes'] ) ? __( 'Two sizes would get the same name in whole centimetres, so they stay in inches.', 'merchboard' ) : ( $in_cm ? __( 'The sizes are shown in whole centimetres.', 'merchboard' ) : __( 'The sizes are shown in inches.', 'merchboard' ) );

			echo '<p>' . esc_html( $note ) . ' ' . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}

		if ( '' !== $choice['image'] && 'https' === wp_parse_url( $choice['image'], PHP_URL_SCHEME ) ) {
			echo '<img src="' . esc_url( $choice['image'] ) . '" alt="" style="max-width:12rem;max-height:12rem;object-fit:contain">';
		}

		if ( array() !== ( $choice['groups'] ?? array() ) ) {
			$links = array();

			foreach ( $choice['groups'] as $index => $label ) {
				$links[] = ( $choice['group'] ?? 0 ) === $index ? '<strong>' . esc_html( $label ) . '</strong>' : '<a href="' . esc_url( self::new_url( array_merge( $keep, array( 'source' => $source, 'pick' => $ref, 'group' => $index ) ) ) ) . '">' . esc_html( $label ) . '</a>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}

			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The print size depends on the size. A base product holds one print size: make one base product per size you want to offer.', 'merchboard' ) . '</p><p>' . implode( ' | ', $links ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}

		$grouped = true === ( $choice['grouped'] ?? false );
		$axes    = is_array( $choice['axes'] ?? null ) ? $choice['axes'] : array();

		if ( (int) ( $choice['duplicates'] ?? 0 ) > 0 ) {
			/* translators: %d: how many variants of the template repeat another's values. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%d variant has the same values as another and is left out. Check the template in Gelato.', '%d variants have the same values as others and are left out. Check the template in Gelato.', (int) $choice['duplicates'], 'merchboard' ), (int) $choice['duplicates'] ) ) . '</p></div>';
		}

		if ( $grouped ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The sizes of each value are grouped by the shape of their print area (at most 3 % apart). Each group is a side of its own with its own photo, so creators make one design per group, and every size is offered. The print file has the largest size of its group and is cut to the shape of each size.', 'merchboard' ) . '</p></div>';
		}

		if ( (int) ( $choice['left_out'] ?? 0 ) > 0 ) {
			/* translators: 1: variants left out, 2: the most sides of a base product. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%1$d variant is left out: its print area would be side number %2$d or more, or it is too large to print.', '%1$d variants are left out: their print areas would be side number %2$d or more, or they are too large to print.', (int) $choice['left_out'], 'merchboard' ), (int) $choice['left_out'], BaseProduct::MAX_VIEWS + 1 ) ) . '</p></div>';
		}

		// Step 79.2 (ADR-138): Prodigi's variants without mockups are left out, never silently.
		if ( is_array( $choice['removed'] ?? null ) && array() !== $choice['removed'] ) {
			echo '<div class="notice notice-info inline">';
			self::render_removed( $choice['removed'] );
			echo '</div>';
		}

		// Step 79.5 (ADR-141): what else the import leaves out, never silently.
		if ( is_array( $choice['warnings'] ?? null ) && array() !== $choice['warnings'] ) {
			echo '<div class="notice notice-warning inline">';
			self::render_warnings( $choice['warnings'] );
			echo '</div>';
		}

		// Phase 78: how big the whole product is (Prodigi's frames have thousands of variants).
		$pairs = array_sum( array_map( static fn( mixed $by_size ): int => is_array( $by_size ) ? count( $by_size ) : 0, is_array( $choice['variants'] ?? null ) ? $choice['variants'] : array() ) );

		if ( $pairs > 0 ) {
			/* translators: 1: values of the first axis, 2: sizes, 3: sides, 4: variants that exist. */
			echo '<p>' . esc_html( sprintf( __( 'In all: %1$d values, %2$d sizes, %3$d sides and %4$d variants that can be made.', 'merchboard' ), count( $choice['colors'] ), count( $choice['sizes'] ), count( $choice['sides'] ), $pairs ) ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="catalog_create">';
		echo '<input type="hidden" name="source" value="' . esc_attr( $source ) . '"><input type="hidden" name="ref" value="' . esc_attr( $ref ) . '"><input type="hidden" name="group" value="' . esc_attr( (string) ( $choice['group'] ?? 0 ) ) . '"><input type="hidden" name="units" value="' . esc_attr( $in_cm ? 'cm' : 'in' ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html( is_string( $axes['color'] ?? null ) ? $axes['color'] : __( 'Colours', 'merchboard' ) ) . '</th><td>';

		foreach ( $choice['colors'] as $color ) {
			echo '<label style="display:inline-block;margin:0 1em .4em 0"><input type="checkbox" name="colors[]" value="' . esc_attr( $color['name'] ) . '" checked> <span style="display:inline-block;width:1em;height:1em;vertical-align:middle;border:1px solid #8c8f94;background:' . esc_attr( $color['hex'] ) . '"></span> ' . esc_html( $color['name'] ) . '</label>';
		}

		echo '</td></tr><tr><th scope="row">' . esc_html( is_string( $axes['size'] ?? null ) ? $axes['size'] : __( 'Sizes', 'merchboard' ) ) . '</th><td>';

		foreach ( $choice['sizes'] as $size ) {
			echo '<label style="display:inline-block;margin:0 1em .4em 0"><input type="checkbox" name="sizes[]" value="' . esc_attr( $size ) . '" checked> ' . esc_html( $size ) . '</label>';
		}

		echo '</td></tr>';

		// Phase 81 (ADR-143): sizes "X with Y" beside "X" are suggested as a third choice.
		$suggested = PrintifyCatalog::SOURCE === $source ? PrintifyCatalog::extra_pairs( $choice['sizes'] ) : null;

		if ( null !== $suggested ) {
			echo '<tr><th scope="row">' . esc_html__( 'Extra choice', 'merchboard' ) . '</th><td><label><input type="checkbox" name="extra_suggestion" value="1" checked> ';
			/* translators: 1: name of the choice, e.g. Screen protector, 2: number of sizes that have it. */
			echo esc_html( sprintf( _n( 'Make "%1$s" (Without/With) a choice of its own on the product page instead of sizes: %2$d size has it.', 'Make "%1$s" (Without/With) a choice of its own on the product page instead of sizes: %2$d sizes have it.', count( $suggested['pairs'] ), 'merchboard' ), $suggested['name'], count( $suggested['pairs'] ) ) ) . '</label>';
			echo '<p class="description">' . esc_html__( 'The sizes named "… with …" are then left out of the list above. Set the price of "With" on the base product afterwards. Without the tick they stay sizes of their own.', 'merchboard' ) . '</p></td></tr>';
		}

		echo '<tr><th scope="row">' . esc_html__( 'Sides', 'merchboard' ) . '</th><td>';

		$by_placement = array();

		// One tick per placement: a placement with sides per group of sizes takes them all.
		foreach ( $choice['sides'] as $side ) {
			$by_placement[ $side['placement'] ][] = $side;
		}

		foreach ( $by_placement as $group ) {
			$side = $group[0];
			/* translators: 1: side name, 2: width in mm, 3: height in mm. */
			$label    = $grouped ? GelatoCatalog::side_label( $side['placement'] ) : implode( '; ', array_map( static fn( array $one ): string => sprintf( __( '%1$s (%2$d × %3$d mm)', 'merchboard' ), $one['name'], $one['width_mm'], $one['height_mm'] ), $group ) );
			$stitched = GelatoCatalog::SOURCE === $source && 1 === preg_match( '/embroider/i', $side['name'] . ' ' . $side['placement'] );
			$first    = ThreadPacks::all()[0]['id'];
			echo '<p style="margin:0 0 .4em"><label><input type="checkbox" name="sides[]" value="' . esc_attr( $side['placement'] ) . '"' . checked( in_array( $side['placement'], $defaults, true ), true, false ) . '> ' . esc_html( $label ) . '</label> ';

			if ( ! $flat ) {
				echo '<label>' . esc_html__( 'Embroidery pack', 'merchboard' ) . ' ' . self::pack_select( 'packs[' . $side['placement'] . ']', $stitched ? $first : '' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pack_select() escapes.
			}

			echo '</p>';

			// A format group per line: its print size and the sizes it covers.
			if ( $grouped ) {
				echo '<ul style="margin:0 0 .8em 1.6em;list-style:disc">';

				foreach ( $group as $one ) {
					/* translators: 1: side name, 2: width in mm, 3: height in mm, 4: the sizes of the side. */
					echo '<li>' . esc_html( sprintf( __( '%1$s (%2$d × %3$d mm): %4$s', 'merchboard' ), $one['name'], $one['width_mm'], $one['height_mm'], implode( ', ', is_array( $one['sizes'] ?? null ) ? $one['sizes'] : array() ) ) ) . '</li>';
				}

				echo '</ul>';
			}
		}

		if ( ! $grouped && count( $choice['sides'] ) > count( ImageProbe::MARKERS ) ) {
			/* translators: 1: sides of the product, 2: the most sides of a base product. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'The product has %1$d sides with its groups of sizes, and a base product holds %2$d. Only the first ones of the ticked placements are imported: untick a placement you do not need.', 'merchboard' ), count( $choice['sides'] ), count( ImageProbe::MARKERS ) ) ) . '</p></div>';
		}

		echo '<p class="description">' . esc_html( $printed ? __( 'At most six sides. Each starts as a white sheet with the smallest print size of the sizes you can choose, which fits them all at 300 dpi.', 'merchboard' ) : ( $flat ? __( 'Each side is a flat part of the sewing pattern. Keep every part you want printed: an unticked part stays white on the product.', 'merchboard' ) : __( 'At most six sides. Each is rendered and measured; a side whose print area cannot be found on the photos is left out.', 'merchboard' ) ) ) . '</p></td></tr>';

		$this->render_photos( $choice['photos'] ?? array() );

		// Step 79.3 (ADR-139): where the variants may be made, from the import list's choice (the settings' by default).
		if ( ProdigiCatalog::SOURCE === $source ) {
			$regions = self::requested_regions();
			$made_in = is_array( $choice['sku_regions'] ?? null ) ? array_values( array_map( static fn( mixed $codes ): array => is_array( $codes ) ? array_values( array_filter( $codes, 'is_string' ) ) : array(), $choice['sku_regions'] ) ) : array();

			echo '<tr><th scope="row">' . esc_html__( 'Production location', 'merchboard' ) . '</th><td>';
			ProdigiRegionPicker::render( 'merchboard-prodigi-pick-regions', ProdigiRegions::options( $made_in ), $regions['regions'], $regions['mode'] );
			echo '</td></tr>';
		}

		if ( GelatoCatalog::SOURCE === $source ) {
			$layers = array_map(
				/* translators: 1: side name, 2: width in mm, 3: height in mm. */
				static fn( array $side ): string => sprintf( __( '%1$s (%2$d × %3$d mm)', 'merchboard' ), $side['name'], $side['width_mm'], $side['height_mm'] ),
				$choice['sides']
			);

			/* translators: %s: the template's image layers with their sizes. */
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( sprintf( __( 'Image layers in the template: %s', 'merchboard' ), implode( ', ', $layers ) ) ) . '</strong></p>';
			echo '<p>' . esc_html__( 'Check in Gelato that each image layer fills the whole print area. Creators can only design on this size, and we cannot check it ourselves, because Gelato does not tell us the largest area. If you change the template, make a new import.', 'merchboard' ) . '</p></div>';
		}

		/* translators: %s: currency code, e.g. "DKK". */
		echo '<tr><th scope="row"><label for="merchboard-base-price">' . esc_html( sprintf( __( 'Base price incl. VAT (%s)', 'merchboard' ), $this->currency ) ) . '</label></th><td><input type="text" inputmode="decimal" id="merchboard-base-price" name="base_price" required></td></tr>';
		/* translators: %s: currency code, e.g. "DKK". */
		echo '<tr><th scope="row"><label for="merchboard-base-extra">' . esc_html( sprintf( __( 'Price per extra design area incl. VAT (%s)', 'merchboard' ), $this->currency ) ) . '</label></th><td><input type="text" inputmode="decimal" id="merchboard-base-extra" name="extra_side_price" value="0"><p class="description">' . esc_html( $flat ? __( 'What the company keeps for each part after the first. An all-over design usually covers every part: 0 means they cost nothing extra.', 'merchboard' ) : __( 'What the company keeps for each design area after the first. 0 means extra areas cost nothing.', 'merchboard' ) ) . '</p></td></tr>';
		echo '</tbody></table>';
		echo '<p>' . esc_html( $printed ? __( 'The base product is created as a draft at once. Then choose your own photos on each side and draw the print area on them.', 'merchboard' ) : ( $flat ? __( 'The base product is created as a draft at once. Its sewing patterns, if it has any, are fetched in the background. Creators design on the flat parts; the provider makes their mockups when they are sent for approval.', 'merchboard' ) : __( 'The base product is created as a draft at once. The provider then renders its photos without a design and with a marker per side, from which the photos per colour and the print areas are taken, in the background (a few minutes). Check them and activate it.', 'merchboard' ) ) ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Create and import', 'merchboard' ) . '</button></p></form>';
	}

	/**
	 * Podbase's catalog (step 85.3, ADR-147): its products, those with phone
	 * models with a print size first; only phone cases can be imported now.
	 *
	 * @param PodbaseCatalog $podbase Podbase's catalog.
	 */
	private function render_podbase_catalog( PodbaseCatalog $podbase ): void {
		if ( ! $podbase->available() ) {
			echo '<p>' . esc_html__( 'Enter the Podbase API key under Settings → Product designer first.', 'merchboard' ) . '</p>';

			return;
		}

		// Read-only parameters; nothing is changed by this request.
		$query  = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$pick   = isset( $_GET['pick'] ) ? sanitize_text_field( wp_unslash( $_GET['pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$search = array(
			'source' => PodbaseCatalog::SOURCE,
			'q'      => $query,
		);

		if ( '' !== $pick ) {
			$this->render_pick( $podbase, PodbaseCatalog::SOURCE, $pick, 0, $search, self::new_url( $search ) );

			return;
		}

		try {
			$products = $podbase->products( $query );
		} catch ( PodbaseException $e ) {
			$this->provider_error( $e->reason(), $e->call, $e->detail );

			return;
		}

		usort( $products, static fn( array $a, array $b ): int => array( ! $a['importable'], $a['title'] ) <=> array( ! $b['importable'], $b['title'] ) );

		echo '<p>' . esc_html__( 'Podbase\'s products. Phone cases can be imported now: each phone model becomes a size, and creators design on a white sheet in the shape of the model. A model without a print size under Settings → Product designer is left out. Other products come later.', 'merchboard' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( DesignerMenu::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( DesignerMenu::BASES ) . '"><input type="hidden" name="view" value="new"><input type="hidden" name="source" value="' . esc_attr( PodbaseCatalog::SOURCE ) . '">';
		echo '<p><label>' . esc_html__( 'Search', 'merchboard' ) . ' <input type="search" name="q" value="' . esc_attr( $query ) . '" class="regular-text"></label> <button type="submit" class="button">' . esc_html__( 'Show', 'merchboard' ) . '</button></p></form>';

		if ( array() === $products ) {
			echo '<p>' . esc_html__( 'No products found.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Product', 'merchboard' ) . '</th><th>' . esc_html__( 'Models with a print size', 'merchboard' ) . '</th><th></th></tr></thead><tbody>';

		foreach ( $products as $product ) {
			/* translators: 1: models with a print size, 2: all models. */
			echo '<tr><td>' . esc_html( $product['title'] ) . '</td><td>' . esc_html( sprintf( __( '%1$d of %2$d', 'merchboard' ), $product['usable'], $product['models'] ) ) . '</td><td>';
			echo $product['importable'] ? '<a class="button" href="' . esc_url( self::new_url( $search + array( 'pick' => $product['id'] ) ) ) . '">' . esc_html__( 'Choose', 'merchboard' ) . '</a>' : '<span class="description">' . esc_html__( 'Coming later', 'merchboard' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * A Podbase base product's models (step 85.3, ADR-147): each model's
	 * SKU, those Podbase no longer has, and a check against its catalog.
	 *
	 * @param BaseProduct               $base     Base product.
	 * @param array<string, mixed>|null $provider Provider data.
	 */
	private static function render_podbase( BaseProduct $base, ?array $provider ): void {
		if ( null === $provider || PodbaseCatalog::SOURCE !== ( $provider['source'] ?? '' ) ) {
			return;
		}

		$podbase = is_array( $provider['podbase'] ?? null ) ? $provider['podbase'] : array();
		$skus    = is_array( $podbase['skus'] ?? null ) ? $podbase['skus'] : array();
		$gone    = PodbaseCatalog::off( $provider );
		$ids     = is_array( $provider['variants'] ?? null ) ? (array) reset( $provider['variants'] ) : array();
		$scenes  = PodbaseScenes::map( $provider['model_scenes'] ?? null );
		$missing = PodbaseScenes::missing( $base, $provider );
		$retired = array_fill_keys( is_array( $provider['podbase_gone'] ?? null ) ? $provider['podbase_gone'] : array(), true );

		echo '<h2>' . esc_html__( 'Models at Podbase', 'merchboard' ) . '</h2>';
		echo '<p>' . esc_html( PodbaseSpecs::CUTOUT === ( $podbase['type'] ?? '' ) ? __( 'Cut-out: printed at 300 dpi in the shape of the case, not around its edges.', 'merchboard' ) : __( 'Full file area: printed at the dpi under Settings → Product designer, around the edges of the case.', 'merchboard' ) ) . '</p>';
		echo '<details><summary>' . esc_html(
			sprintf(
				/* translators: 1: models, 2: models Podbase no longer has, 3: models without a scene. */
				__( '%1$d models, %2$d no longer at Podbase, %3$d without a scene', 'merchboard' ),
				count( $base->sizes ),
				count( $retired ),
				count( $missing )
			)
		) . '</summary><table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Model', 'merchboard' ) . '</th><th>' . esc_html__( 'Variant', 'merchboard' ) . '</th><th>SKU</th><th>' . esc_html__( 'Scenes', 'merchboard' ) . '</th><th></th></tr></thead><tbody>';

		foreach ( $base->sizes as $size ) {
			$id = is_string( $ids[ $size ] ?? null ) ? $ids[ $size ] : '';

			$names = array_map( static fn( array $scene ): string => $scene['name'] . ( $scene['fallback'] ? '*' : '' ), $scenes[ $size ] ?? array() );
			$state = isset( $retired[ $id ] ) ? __( 'No longer at Podbase: switched off', 'merchboard' ) : ( isset( $gone[ $id ] ) ? __( 'No scene: not sold', 'merchboard' ) : '' );

			echo '<tr><td>' . esc_html( $size ) . '</td><td><code>' . esc_html( $id ) . '</code></td><td><code>' . esc_html( is_string( $skus[ $size ] ?? null ) ? $skus[ $size ] : '' ) . '</code></td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>' . esc_html( $state ) . '</td></tr>';
		}

		echo '</tbody></table></details>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '"><input type="hidden" name="do" value="podbase_check">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Check against Podbase', 'merchboard' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Models Podbase no longer has are switched off: creators can no longer choose them, and the products in the shop hide them (never deleted). They come back when Podbase has them again.', 'merchboard' ) . '</p></form>';

		self::render_podbase_scenes( $base, $scenes, $missing );
	}

	/**
	 * The scenes per model (step 85.5, ADR-149): the scene pack's ZIPs are
	 * uploaded here, and the models without a scene are listed (not sold).
	 *
	 * @param BaseProduct                                              $base    Base product.
	 * @param array<string, list<array{name: string, fallback: bool}>> $scenes  PodbaseScenes::map().
	 * @param array<string>                                            $missing Models without a scene.
	 * @phpstan-param list<string> $missing
	 */
	private static function render_podbase_scenes( BaseProduct $base, array $scenes, array $missing ): void {
		$limit = min( DesignerFiles::max_bytes(), PodbaseScenes::MAX_ZIP );

		echo '<h3>' . esc_html__( 'Mockup scenes', 'merchboard' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Podbase has no mockup service: its own mockup files are made into scenes ahead (bin/podbase-scenes.mjs) and packed in ZIP files per product. Upload the ZIPs of this product; each scene goes to the models it was made for, and a scene with the same name is replaced. A scene marked * is borrowed from the Tough case for a model without one of its own.', 'merchboard' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '"><input type="hidden" name="do" value="podbase_scenes">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><label>' . esc_html(
			sprintf(
				/* translators: 1: largest file, 2: largest request. */
				__( 'ZIP files of the scene pack (each at most %1$s, together at most %2$s)', 'merchboard' ),
				size_format( $limit ),
				size_format( BaseProductActions::post_limit() )
			)
		) . ' <input type="file" name="scenes_zip[]" accept=".zip,application/zip" multiple required></label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Read the scenes', 'merchboard' ) . '</button></p></form>';

		if ( array() !== $missing ) {
			echo '<p><strong>' . esc_html(
				sprintf(
					/* translators: %d: models. */
					_n( '%d model has no scene and is not sold:', '%d models have no scene and are not sold:', count( $missing ), 'merchboard' ),
					count( $missing )
				)
			) . '</strong> ' . esc_html( implode( ', ', $missing ) ) . '</p>';
		}

		if ( array() !== $scenes ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '"><input type="hidden" name="do" value="podbase_scenes"><input type="hidden" name="scenes_remove" value="1">';
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<p><button type="submit" class="button button-link-delete" onclick="return confirm(this.dataset.confirm)" data-confirm="' . esc_attr__( 'Remove all scenes of this base product? No model is sold until it has a scene again.', 'merchboard' ) . '">' . esc_html__( 'Remove the scenes', 'merchboard' ) . '</button></p></form>';
		}
	}

	/**
	 * The places the import list chose (step 79.3), carried in the link to
	 * the product; the settings' when there are none.
	 *
	 * @return array{regions: list<string>, mode: string}
	 */
	private static function requested_regions(): array {
		$default = ProdigiRegions::of( null );
		// Read-only parameters; nothing is changed by this request.
		$regions = ProdigiRegions::sanitize( isset( $_GET['prodigi_regions'] ) ? wp_unslash( $_GET['prodigi_regions'] ) : null ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Display only; checked as two-letter codes.
		$mode    = isset( $_GET['prodigi_region_mode'] ) ? ProdigiRegions::mode( sanitize_key( wp_unslash( $_GET['prodigi_region_mode'] ) ) ) : $default['mode']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		return array(
			'regions' => array() === $regions ? $default['regions'] : $regions,
			'mode'    => $mode,
		);
	}

	/**
	 * The photos Printful can make of the product's designs, by category.
	 *
	 * @param array<array{id: int, category: string, view: string, default: bool}> $photos What the product offers.
	 */
	private function render_photos( array $photos ): void {
		if ( array() === $photos ) {
			return;
		}

		$categories = array();

		foreach ( $photos as $photo ) {
			$categories[ $photo['category'] ][] = $photo;
		}

		echo '<tr><th scope="row">' . esc_html__( 'Mockups', 'merchboard' ) . '</th><td>';

		foreach ( $categories as $category => $rows ) {
			$open = array() !== array_filter( array_column( $rows, 'default' ) );

			echo '<details style="margin:0 0 .4em"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( (string) $category ) . '</summary>';

			foreach ( $rows as $photo ) {
				echo '<label style="display:inline-block;margin:.2em 1em .2em 0"><input type="checkbox" name="photos[]" value="' . esc_attr( (string) $photo['id'] ) . '"' . checked( $photo['default'], true, false ) . '> ' . esc_html( $photo['view'] ) . '</label>';
			}

			echo '</details>';
		}

		/* translators: %d: the most photos of a design. */
		echo '<p class="description">' . esc_html( sprintf( __( 'The photos Printful makes of each design sent for approval. They become the product\'s images in the shop, in place of the mockups the creator\'s browser made, and each is made per colour. At most %d: more are left out.', 'merchboard' ), CatalogImport::MAX_PHOTOS ) ) . '</p></td></tr>';
	}

	/**
	 * A side's mockup PSD: read in the browser only, which fills the hidden
	 * fields with the scene and its image. The PSD itself is never sent.
	 *
	 * @param int           $index The side's index in the form.
	 * @param BaseView|null $view  The side.
	 */
	private function render_scene( int $index, ?BaseView $view ): void {
		$asset = $view->layers[ BaseView::SCENE ] ?? null;

		echo '<tr><th scope="row" style="width:12rem">' . esc_html__( 'Mockup PSD', 'merchboard' ) . '</th><td>';

		if ( null !== $asset ) {
			echo '<strong>' . esc_html__( 'Imported.', 'merchboard' ) . '</strong> ';
			echo '<label><input type="checkbox" name="' . esc_attr( 'views[' . $index . '][clear]' ) . '[]" value="' . esc_attr( BaseView::SCENE ) . '"> ' . esc_html__( 'Remove', 'merchboard' ) . '</label> ';
		}

		echo '<input type="file" accept=".psd,image/vnd.adobe.photoshop" data-merchboard-scene="' . esc_attr( (string) $index ) . '">';
		echo '<input type="file" name="' . esc_attr( 'layer_' . $index . '_' . BaseView::SCENE ) . '" accept="image/png" hidden>';
		echo '<input type="hidden" name="' . esc_attr( 'views[' . $index . '][scene]' ) . '" value="">';
		echo '<p><input type="hidden" name="' . esc_attr( 'views[' . $index . '][scene_preview]' ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( 'views[' . $index . '][scene_preview]' ) . '" value="1"' . checked( true === ( $view->scene['preview'] ?? false ), true, false ) . '> ' . esc_html__( 'Let creators see this mockup while they design ("See the finished product")', 'merchboard' ) . '</label></p>';
		echo '<p class="description" id="' . esc_attr( 'merchboard-scene-status-' . $index ) . '" aria-live="polite">' . esc_html__( 'For a product whose mockup wraps the design, like a mug. Smart objects with "design" in their name take the print file: "højre" shows its right end, "venstre" its left end. Each design then gets this mockup instead of the one drawn on the template.', 'merchboard' ) . '</p></td></tr>';
	}

	/**
	 * The order of the photos Printful makes of a design: only the
	 * administrator sets it, and it can be changed at any time.
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When its photos cannot be read.
	 */
	private function render_photo_order( BaseProduct $base ): void {
		$provider = $this->bases->provider( (int) $base->id );
		$photos   = $provider['photos'] ?? array();

		if ( 2 > count( $photos ) ) {
			return;
		}

		try {
			$names = null === $this->printful ? array() : $this->printful->style_names( (int) ( $provider['ref'] ?? 0 ) );
		} catch ( PrintfulException ) {
			$names = array();
		}

		echo '<h2>' . esc_html__( 'Order of the mockups', 'merchboard' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The order of the photos in the shop. The first is the main image. Designs already sent keep theirs.', 'merchboard' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="photo_move">';
		echo '<input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<ol>';

		foreach ( $photos as $index => $photo ) {
			/* translators: %s: the photo's id. */
			$name = $names[ $photo ] ?? sprintf( __( 'Mockup %s', 'merchboard' ), $photo );

			echo '<li>' . esc_html( $name ) . ' ';
			/* translators: %s: the photo's name. */
			echo '<button type="submit" class="button button-small" name="move" value="' . esc_attr( $photo . ':up' ) . '" aria-label="' . esc_attr( sprintf( __( 'Move %s up', 'merchboard' ), $name ) ) . '"' . disabled( 0 === $index, true, false ) . '>↑</button> ';
			/* translators: %s: the photo's name. */
			echo '<button type="submit" class="button button-small" name="move" value="' . esc_attr( $photo . ':down' ) . '" aria-label="' . esc_attr( sprintf( __( 'Move %s down', 'merchboard' ), $name ) ) . '"' . disabled( count( $photos ) - 1 === $index, true, false ) . '>↓</button></li>';
		}

		echo '</ol></form>';
	}

	/**
	 * The import of a base product from a catalog: its state, a failure's
	 * reason with "Try again", and on request the provider's answers.
	 *
	 * @param BaseProduct $base Base product.
	 * @throws DatabaseException When the import cannot be read.
	 */
	private function render_import( BaseProduct $base ): void {
		$import = $this->bases->import( (int) $base->id );
		$state  = $import['state'] ?? CatalogImport::NONE;
		$data   = $import['data'] ?? array();
		$name   = CatalogImport::provider_name( (string) ( $data['source'] ?? $base->source ) );

		if ( CatalogImport::NONE === $state ) {
			return;
		}

		if ( CatalogImport::RUNNING === $state ) {
			/* translators: %s: Printful or Gelato. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'The photos and print areas are being imported from %s in the background. The status below updates by itself; the base product cannot be activated meanwhile.', 'merchboard' ), $name ) ) . '</p></div>';
			$this->enqueue_import_status( (int) $base->id );
		} elseif ( CatalogImport::FAILED === $state ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( /* translators: 1: Printful or Gelato, 2: reason. */ __( 'The import from %1$s failed: %2$s', 'merchboard' ), $name, DesignerNotifications::reason( is_string( $data['error'] ?? null ) ? $data['error'] : 'error' ) ) ) . '</p>';

			foreach ( array( 'call', 'detail' ) as $field ) {
				if ( is_string( $data[ $field ] ?? null ) && '' !== $data[ $field ] ) {
					echo '<p><code>' . esc_html( $data[ $field ] ) . '</code></p>';
				}
			}

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="import_retry"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Try again', 'merchboard' ) . '</button></p></form></div>';
		} else {
			/* translators: %s: Printful or Gelato. */
			echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( true === ( $data['printed'] ?? false ) ? __( 'Imported from %s: colours, sizes and print sizes. Add your own photos on each side, draw the print area on them, and check everything before you activate the base product.', 'merchboard' ) : ( true === ( $data['flat'] ?? false ) ? __( 'Imported from %s: the flat parts with their print areas. Check them before you activate the base product.', 'merchboard' ) : __( 'Imported from %s: one photo per colour and a measured print area per side. Check each print area before you activate the base product.', 'merchboard' ) ), $name ) ) . '</p>';

			// ADR-122: white sheets from Printify because no shop is chosen (or the sizes have print areas of other shapes).
			if ( true === ( $data['printed'] ?? false ) && PrintifyCatalog::SOURCE === $base->source ) {
				echo '<p>' . esc_html__( 'Photos and print areas come from Printify by themselves when a Printify shop for photos is chosen under Settings → Product designer, and the print areas of the sizes have one shape. Delete this base product and import it again to get them.', 'merchboard' ) . '</p>';
			}

			if ( is_array( $data['skipped'] ?? null ) && array() !== $data['skipped'] ) {
				/* translators: 1: names of sides, 2: Printful or Gelato. */
				echo '<p>' . esc_html( sprintf( __( 'Left out because %2$s\'s photos do not show them: %1$s.', 'merchboard' ), implode( ', ', array_filter( $data['skipped'], 'is_string' ) ), $name ) ) . '</p>';
			}

			// ADR-115: the cutting line in the designer, also for a product imported before 2.3.0.
			if ( GelatoCatalog::SOURCE === $base->source ) {
				$bled = 0;

				foreach ( $base->views as $view ) {
					$bled += count( array_filter( $view->formats, static fn( array $format ): bool => isset( $format['bleed'] ) ) );
				}

				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="gelato_bleed"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base->id ) . '">';
				wp_nonce_field( BaseProductActions::ACTION );
				/* translators: %d: how many sizes of the sides have a bleed. */
				echo '<p><button type="submit" class="button">' . esc_html__( 'Fetch the bleed from Gelato', 'merchboard' ) . '</button> <span class="description">' . esc_html( sprintf( _n( '%d size of the sides has a bleed. Creators see a red line where the print can be cut off.', '%d sizes of the sides have a bleed. Creators see a red line where the print can be cut off.', $bled, 'merchboard' ), $bled ) ) . '</span></p></form>';
			}

			echo '</div>';
		}

		// Everything is escaped in import_progress().
		echo '<div id="merchboard-import-status">' . self::import_progress( $state, $data, (int) $base->id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- import_progress() escapes.

		// Read-only parameter; nothing is changed by this request.
		$diagnose = isset( $_GET['diagnose'] ) && '1' === $_GET['diagnose']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		if ( ! $diagnose || null === $this->catalog ) {
			echo '<p><a href="' . esc_url( add_query_arg( 'diagnose', '1', self::edit_url( (int) $base->id ) ) ) . '">' . esc_html__( 'Show the provider\'s answer', 'merchboard' ) . '</a></p>';

			return;
		}

		try {
			$answer = $this->catalog->diagnose( (int) $base->id );
		} catch ( DesignerException $e ) {
			$notice = self::result_message( $e->reason() );
			echo '<div class="notice notice-error inline"><p>' . esc_html( $notice[0] ?? $e->reason() ) . '</p></div>';

			return;
		}

		echo '<details open><summary>' . esc_html__( 'The provider\'s answer (no keys)', 'merchboard' ) . '</summary><pre style="max-height:30rem;overflow:auto;background:#f6f7f7;padding:1em">' . esc_html( (string) wp_json_encode( $answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
	}

	/**
	 * Loads the script that keeps the import's status up to date; the page
	 * works without it (reload to see the status).
	 *
	 * @param int $id Base product.
	 */
	private function enqueue_import_status( int $id ): void {
		if ( '' === $this->plugin_url ) {
			return;
		}

		wp_enqueue_script( 'merchboard-import-status', $this->plugin_url . 'assets/js/designer-import-status.js', array(), defined( 'MERCHBOARD_VERSION' ) ? (string) constant( 'MERCHBOARD_VERSION' ) : false, true );
		wp_add_inline_script(
			'merchboard-import-status',
			'window.merchboardImportStatus = ' . (string) wp_json_encode(
				array(
					'url'    => admin_url( 'admin-ajax.php' ),
					'action' => self::STATUS_ACTION,
					'nonce'  => wp_create_nonce( self::STATUS_ACTION ),
					'base'   => $id,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The import's progress: the steps and each render with the provider's
	 * own state and picture. Everything is escaped.
	 *
	 * @param string               $state   Import state.
	 * @param array<string, mixed> $data    Import data.
	 * @param int                  $base_id Base product.
	 */
	private static function import_progress( string $state, array $data, int $base_id ): string {
		$phase   = is_string( $data['phase'] ?? null ) ? $data['phase'] : 'render';
		$steps   = array(
			'render'   => __( 'The provider renders the product', 'merchboard' ),
			'measure'  => __( 'The print areas are measured', 'merchboard' ),
			'download' => __( 'The photos are downloaded', 'merchboard' ),
			'save'     => __( 'The sides are saved', 'merchboard' ),
		);
		$current = CatalogImport::RUNNING === $state ? array_search( $phase, array_keys( $steps ), true ) : false;
		$html    = '<ol>';
		$index   = 0;

		foreach ( $steps as $label ) {
			$html .= '<li>' . ( $index === $current ? '<strong>' . esc_html( $label ) . ' …</strong>' : esc_html( $label ) ) . '</li>';
			++$index;
		}

		$html   .= '</ol>';
		$renders = is_array( $data['renders'] ?? null ) ? $data['renders'] : array();

		if ( array() !== $renders ) {
			$html .= '<table class="widefat striped" style="max-width:50rem"><thead><tr><th>' . esc_html__( 'Render', 'merchboard' ) . '</th><th>' . esc_html__( 'Status', 'merchboard' ) . '</th><th>' . esc_html__( 'The provider says', 'merchboard' ) . '</th><th>' . esc_html__( 'Picture', 'merchboard' ) . '</th></tr></thead><tbody>';

			foreach ( $renders as $kind => $render ) {
				if ( is_array( $render ) ) {
					$html .= self::import_render_row( (string) $kind, $render );
				}
			}

			$html .= '</tbody></table>';
		}

		$updated = is_numeric( $data['updated'] ?? null ) ? time() - (int) $data['updated'] : 0;

		if ( CatalogImport::RUNNING === $state && $updated > self::STALE_IMPORT ) {
			/* translators: %d: minutes. */
			$html .= '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'The background job has not run for %d minutes. Check that WP-Cron or Action Scheduler runs on this site.', 'merchboard' ), (int) floor( $updated / 60 ) ) ) . '</p>';

			// A round that died queues no next one: after a while the import can be started over (30.15 review).
			if ( $updated > CatalogImport::STALE ) {
				$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="import_retry"><input type="hidden" name="base_id" value="' . esc_attr( (string) $base_id ) . '">' . wp_nonce_field( BaseProductActions::ACTION, '_wpnonce', true, false ) . '<p><button type="submit" class="button">' . esc_html__( 'Start the import over', 'merchboard' ) . '</button></p></form>';
			}

			$html .= '</div>';
		}

		return $html;
	}

	/**
	 * One render of the import's progress.
	 *
	 * @param string       $kind   `marker`, `marker#<side>`, `blank` or `blank:<colour key>`.
	 * @param array<mixed> $render Render.
	 */
	private static function import_render_row( string $kind, array $render ): string {
		$label = str_starts_with( $kind, 'marker' ) ? __( 'Product with markers', 'merchboard' ) : __( 'Blank product', 'merchboard' );

		if ( str_starts_with( $kind, 'blank:' ) ) {
			$label .= ': ' . substr( $kind, 6 );
		}

		// Phase 73: one render per side, numbered from 1.
		if ( str_starts_with( $kind, 'marker#' ) ) {
			/* translators: %d: number of a side, from 1. */
			$label = sprintf( __( 'Product with the marker of side %d', 'merchboard' ), (int) substr( $kind, 7 ) + 1 );
		}

		$done  = 'done' === ( $render['status'] ?? '' );
		$polls = is_numeric( $render['polls'] ?? null ) ? (int) $render['polls'] : 0;
		$image = is_string( $render['image'] ?? null ) && 'https' === wp_parse_url( $render['image'], PHP_URL_SCHEME ) ? $render['image'] : '';
		$note  = is_string( $render['note'] ?? null ) ? $render['note'] : '';
		/* translators: 1: looks so far, 2: most looks. */
		$status = $done ? __( 'Ready', 'merchboard' ) : sprintf( __( 'Waiting (look %1$d of %2$d)', 'merchboard' ), $polls, CatalogImport::MAX_POLLS );

		return '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( $status ) . '</td><td><code>' . esc_html( $note ) . '</code></td><td>' . ( '' === $image ? '' : '<a href="' . esc_url( $image ) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url( $image ) . '" alt="" style="width:64px;height:64px;object-fit:contain"></a>' ) . '</td></tr>';
	}

	/**
	 * A provider's refusal with the call and its own message.
	 *
	 * @param string $reason The provider exception's reason.
	 * @param string $call   The call.
	 * @param string $detail The provider's message.
	 */
	private function provider_error( string $reason, string $call, string $detail ): void {
		$notice = self::result_message( $reason );

		echo '<div class="notice notice-error inline"><p>' . esc_html( $notice[0] ?? $reason ) . '</p>';

		if ( '' !== $call || '' !== $detail ) {
			echo '<p><code>' . esc_html( trim( $call . ' · ' . $detail, ' ·' ) ) . '</code></p>';
		}

		echo '</div>';
	}

	/**
	 * A URL of "New base product" with query arguments.
	 *
	 * @param array<string, int|string> $args Query arguments.
	 */
	private static function new_url( array $args ): string {
		return self::page_url( array_merge( array( 'view' => 'new' ), array_filter( $args, static fn( int|string $value ): bool => '' !== $value && 0 !== $value ) ), '' );
	}

	/**
	 * Who may start designs on it, after the status in the list (phase 80):
	 * '' for all creators.
	 *
	 * @param array{mode: string, chosen: int}|null $access Its access.
	 */
	private static function access_label( ?array $access ): string {
		if ( null === $access || BaseProductRepository::ACCESS_ALL === $access['mode'] ) {
			return '';
		}

		if ( BaseProductRepository::ACCESS_NONE === $access['mode'] ) {
			return ' · ' . __( 'hidden from creators', 'merchboard' );
		}

		/* translators: %d: number of chosen creators. */
		return ' · ' . sprintf( _n( '%d chosen creator', '%d chosen creators', $access['chosen'], 'merchboard' ), $access['chosen'] );
	}

	/**
	 * The import's state after the status in the list, or ''.
	 *
	 * @param string $state Import state.
	 */
	private static function import_label( string $state ): string {
		return match ( $state ) {
			CatalogImport::RUNNING => ' · ' . __( 'importing…', 'merchboard' ),
			CatalogImport::FAILED  => ' · ' . __( 'import failed', 'merchboard' ),
			default                => '',
		};
	}

	/**
	 * Loads the PSD import (build/base-products-admin.js); false without a
	 * build, when the form works without it.
	 */
	private function enqueue_psd_import(): bool {
		$file  = $this->plugin_dir . 'build/base-products-admin.asset.php';
		$asset = '' !== $this->plugin_dir && is_readable( $file ) && is_readable( $this->plugin_dir . 'build/base-products-admin.js' ) ? require $file : null;

		if ( ! is_array( $asset ) || ! is_string( $asset['version'] ?? null ) || ! is_array( $asset['dependencies'] ?? null ) ) {
			return false;
		}

		$dependencies = array_values( array_filter( $asset['dependencies'], static fn( mixed $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) );

		wp_enqueue_script( 'merchboard-base-products-admin', $this->plugin_url . 'build/base-products-admin.js', $dependencies, $asset['version'], true );
		wp_set_script_translations( 'merchboard-base-products-admin', 'merchboard', $this->plugin_dir . 'languages' );

		return true;
	}

	/**
	 * The cliparts tab.
	 *
	 * @throws DatabaseException When the cliparts cannot be read.
	 */
	private function render_cliparts(): void {
		echo '<h2>' . esc_html__( 'Image for all products', 'merchboard' ) . '</h2>';
		echo '<p>' . esc_html__( 'Images every creator can use in the designer. PNG, JPG or WebP; use PNG for transparency.', 'merchboard' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="clipart_add">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<p><label>' . esc_html__( 'Name', 'merchboard' ) . ' <input type="text" name="clipart_name" maxlength="100" required></label> ';
		echo '<input type="file" name="clipart" accept="image/png,image/jpeg,image/webp" required> ';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Add clipart', 'merchboard' ) . '</button></p></form>';

		$bases = array_values( array_filter( $this->bases->all(), static fn( BaseProduct $base ): bool => BaseProduct::RETIRED !== $base->status ) );

		if ( $this->enqueue_psd_import() ) {
			$this->render_artwork_form( $bases );
		}

		echo '<h2>' . esc_html__( 'Cliparts', 'merchboard' ) . '</h2>';

		$cliparts = array_values( array_filter( $this->assets->cliparts(), static fn( Clipart $clipart ): bool => null === $clipart->retired_at ) );

		if ( array() === $cliparts ) {
			echo '<p>' . esc_html__( 'No cliparts yet.', 'merchboard' ) . '</p>';

			return;
		}

		echo '<div style="display:flex;flex-wrap:wrap;gap:1em">';

		foreach ( $cliparts as $clipart ) {
			$wide = null === $clipart->definition ? '10rem' : '16rem';

			echo '<div class="card" style="margin:0;width:' . esc_attr( $wide ) . ';text-align:center">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="clipart_retire"><input type="hidden" name="asset_id" value="' . esc_attr( (string) $clipart->id ) . '">';
			wp_nonce_field( BaseProductActions::ACTION );
			echo '<img src="' . esc_url( DesignerAssetDownload::url( $clipart->id ) ) . '" alt="" style="max-width:100%;max-height:8rem;background:repeating-conic-gradient(#ccc 0 25%,#fff 0 50%) 0 0/16px 16px">';
			echo '<p>' . esc_html( $clipart->name ) . '<br><span class="description">' . esc_html( $clipart->width . ' × ' . $clipart->height . ' px' ) . '</span>';

			if ( null !== $clipart->definition ) {
				echo '<br><span class="description">' . esc_html( self::clipart_summary( $clipart, $bases ) ) . '</span>';
			}

			echo '</p><p><button type="submit" class="button-link button-link-delete">' . esc_html__( 'Remove', 'merchboard' ) . '</button></p></form>';

			if ( null !== $clipart->definition ) {
				$this->render_clipart_bases( $clipart, $bases );
			}

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * What a clipart with a definition is: its products, parts and lock.
	 *
	 * @param Clipart       $clipart The clipart.
	 * @param BaseProduct[] $bases   The base products that are not retired.
	 */
	private static function clipart_summary( Clipart $clipart, array $bases ): string {
		$definition = $clipart->definition;

		if ( null === $definition ) {
			return '';
		}

		$names = array();

		foreach ( $bases as $base ) {
			if ( in_array( (int) $base->id, $definition->bases ?? array(), true ) ) {
				$names[] = $base->name;
			}
		}

		$count = count( $definition->parts );
		$parts = array(
			null === $definition->bases ? __( 'All products', 'merchboard' ) : ( array() === $names ? __( 'No current products', 'merchboard' ) : implode( ', ', $names ) ),
			/* translators: %d: number of parts the creator colours. */
			sprintf( _n( '%d part', '%d parts', $count, 'merchboard' ), $count ),
		);

		if ( null !== $definition->palette ) {
			$parts[] = __( 'Palette', 'merchboard' );
		}

		if ( $definition->locked ) {
			$parts[] = __( 'Locked', 'merchboard' );
		}

		return implode( ' · ', $parts );
	}

	/**
	 * The choice of base products for a clipart with a definition: the only
	 * thing of it that can change (ADR-121 pkt. 2).
	 *
	 * @param Clipart       $clipart The clipart.
	 * @param BaseProduct[] $bases   The base products that are not retired.
	 */
	private function render_clipart_bases( Clipart $clipart, array $bases ): void {
		$chosen = $clipart->definition->bases ?? null;

		/* translators: %s: clipart name. */
		echo '<details style="text-align:left"><summary>' . esc_html( sprintf( __( 'Products of %s', 'merchboard' ), $clipart->name ) ) . '</summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="clipart_bases"><input type="hidden" name="asset_id" value="' . esc_attr( (string) $clipart->id ) . '">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo self::bases_choice( $bases, $chosen ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in bases_choice().
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save products', 'merchboard' ) . '</button></p></form></details>';
	}

	/**
	 * The upload of a clipart from a PSD (ADR-121): the browser reads and
	 * bakes the PSD, which is never sent, and fills the preview, the atlas
	 * and the definition. It knows the sides of the base products for its
	 * warnings: the dpi of a locked clipart and the threads of embroidery.
	 *
	 * @param BaseProduct[] $bases The base products that are not retired.
	 */
	private function render_artwork_form( array $bases ): void {
		$sides = array();

		foreach ( $bases as $base ) {
			$views = array();

			foreach ( $base->views as $view ) {
				$pack    = '' === $view->thread_pack ? null : ThreadPacks::find( $view->thread_pack );
				$size    = $view->print_pixels();
				$views[] = array(
					'name'   => $view->name,
					'width'  => $size[0],
					'height' => $size[1],
					'dpi'    => $view->dpi,
					'pack'   => null === $pack ? null : array(
						'max'     => $pack['max'],
						'threads' => $pack['threads'],
					),
				);
			}

			$sides[] = array(
				'id'    => (int) $base->id,
				'name'  => $base->name,
				'views' => $views,
			);
		}

		echo '<h2>' . esc_html__( 'Clipart with parts from a PSD', 'merchboard' ) . '</h2>';
		echo '<p>' . esc_html__( 'Layers whose name begins with "farvet lag" become parts the creator colours; the rest of the name is the part\'s name. Their stroke and the other layers never change. The PSD stays on your computer: only the clipart is saved, and nothing of it can be changed later except its products.', 'merchboard' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-merchboard-clipart-form="' . esc_attr( (string) wp_json_encode( $sides ) ) . '" data-merchboard-post-max="' . esc_attr( (string) BaseProductActions::post_limit() ) . '" data-merchboard-file-max="' . esc_attr( (string) DesignerFiles::max_bytes() ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( BaseProductActions::ACTION ) . '"><input type="hidden" name="do" value="clipart_artwork">';
		wp_nonce_field( BaseProductActions::ACTION );
		echo '<input type="file" name="clipart_preview" accept="image/png" hidden><input type="file" name="clipart_atlas" accept="image/png" hidden><input type="hidden" name="clipart_definition" value="">';
		echo '<p><label>' . esc_html__( 'Name', 'merchboard' ) . ' <input type="text" name="clipart_name" maxlength="100" required></label></p>';
		echo '<p><label>' . esc_html__( 'PSD file', 'merchboard' ) . ' <input type="file" accept=".psd,image/vnd.adobe.photoshop" data-merchboard-clipart></label></p>';
		echo '<div data-merchboard-clipart-result aria-live="polite"></div>';
		echo self::bases_choice( $bases, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in bases_choice().
		echo '<fieldset><legend>' . esc_html__( 'Colours', 'merchboard' ) . '</legend>';
		echo '<p><label><input type="radio" name="clipart_colors" value="free" checked> ' . esc_html__( 'Any colour', 'merchboard' ) . '</label><br>';
		echo '<label><input type="radio" name="clipart_colors" value="palette"> ' . esc_html__( 'Only these colours, also for gradients:', 'merchboard' ) . '</label><br>';
		echo '<textarea name="clipart_palette" rows="2" cols="60" placeholder="#ffffff #000000"></textarea><br><span class="description">' . esc_html__( 'Colours as #rrggbb. The file\'s own colours are always included. Embroidered sides use their threads instead.', 'merchboard' ) . '</span></p></fieldset>';
		echo '<p><label><input type="checkbox" name="clipart_locked" value="1"> ' . esc_html__( 'Locked: the clipart fills the print area from top to bottom in the middle, and the creator can only move it sideways', 'merchboard' ) . '</label></p>';
		echo '<p data-merchboard-clipart-warnings aria-live="polite"></p>';
		echo '<p><label hidden data-merchboard-clipart-confirm><input type="checkbox"> ' . esc_html__( 'Save even though the clipart differs from the PSD', 'merchboard' ) . '</label></p>';
		echo '<p><button type="submit" class="button button-primary" disabled>' . esc_html__( 'Add clipart', 'merchboard' ) . '</button></p></form>';
	}

	/**
	 * The choice between all base products and chosen ones.
	 *
	 * @param BaseProduct[]   $bases  The base products that are not retired.
	 * @param int[]|null|bool $chosen The chosen ids; null for all; false for a new clipart.
	 */
	private static function bases_choice( array $bases, array|null|bool $chosen ): string {
		$all   = null === $chosen;
		$html  = '<fieldset><legend>' . esc_html__( 'Products', 'merchboard' ) . '</legend>';
		$html .= '<p><label><input type="radio" name="clipart_scope" value="all"' . checked( $all, true, false ) . '> ' . esc_html__( 'All base products, also new ones', 'merchboard' ) . '</label><br>';
		$html .= '<label><input type="radio" name="clipart_scope" value="chosen"' . checked( $all, false, false ) . '> ' . esc_html__( 'Only these base products:', 'merchboard' ) . '</label></p><p>';

		foreach ( $bases as $base ) {
			$html .= '<label style="display:inline-block;margin-right:1em"><input type="checkbox" name="clipart_bases[]" value="' . esc_attr( (string) $base->id ) . '"' . checked( is_array( $chosen ) && in_array( (int) $base->id, $chosen, true ), true, false ) . '> ' . esc_html( $base->name ) . '</label>';
		}

		return $html . '</p></fieldset>';
	}

	/**
	 * The product tags to tick (ADR-100): every existing `product_tag` term.
	 *
	 * @param int[] $selected Ticked terms.
	 */
	private function tag_choices( array $selected ): string {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_tag',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);

		if ( ! is_array( $terms ) || array() === $terms ) {
			return '<p>' . esc_html__( 'There are no product tags in WooCommerce yet.', 'merchboard' ) . '</p>';
		}

		$html = '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Product tags', 'merchboard' ) . '</legend>';

		foreach ( $terms as $term ) {
			$html .= '<label style="display:inline-block;margin:0 1em .25em 0"><input type="checkbox" name="tag_ids[]" value="' . esc_attr( (string) $term->term_id ) . '"' . checked( in_array( $term->term_id, $selected, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
		}

		return $html . '</fieldset>';
	}

	/**
	 * The default category select.
	 *
	 * @param int|null $selected Selected term.
	 */
	private function category_select( ?int $selected ): string {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$html  = '<select id="merchboard-base-category" name="category_id"><option value="0">' . esc_html__( '— None —', 'merchboard' ) . '</option>';

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$html .= '<option value="' . esc_attr( (string) $term->term_id ) . '"' . selected( $selected, $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * An amount at the store precision.
	 *
	 * @param int $units Units.
	 */
	private function money( int $units ): string {
		return PricingMath::fits_precision( $units, $this->decimals ) ? PricingMath::price_string( $units, $this->decimals ) : (string) ( $units / 10000 );
	}

	/**
	 * A status in words.
	 *
	 * @param string $status Status.
	 */
	private static function status( string $status ): string {
		return match ( $status ) {
			BaseProduct::ACTIVE  => __( 'Active', 'merchboard' ),
			BaseProduct::RETIRED => __( 'Retired', 'merchboard' ),
			default              => __( 'Draft', 'merchboard' ),
		};
	}

	/**
	 * A layer in words.
	 *
	 * @param string $layer Layer.
	 */
	private static function layer( string $layer ): string {
		return match ( $layer ) {
			'background' => __( 'Background', 'merchboard' ),
			'color'      => __( 'Colour mask', 'merchboard' ),
			'shading'    => __( 'Shading', 'merchboard' ),
			'cutout'     => __( 'Cutout (e.g. strings on a hoodie)', 'merchboard' ),
			'silhouette' => __( 'Silhouette (images without background)', 'merchboard' ),
			default      => __( 'Highlight', 'merchboard' ),
		};
	}

	/**
	 * A URL of the page.
	 *
	 * @param array<string, int|string> $args   Query arguments.
	 * @param string                    $result Outcome code.
	 */
	private static function page_url( array $args, string $result ): string {
		if ( '' !== $result ) {
			$args[ self::RESULT_ARG ] = $result;
		}

		return DesignerMenu::url( 'cliparts' === ( $args['view'] ?? '' ) ? DesignerMenu::CLIPARTS : DesignerMenu::BASES, $args );
	}
}
