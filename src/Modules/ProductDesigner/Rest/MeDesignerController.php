<?php
/**
 * The creator's designer API.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Rest;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Http\RestController;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Alerts\Fonts\AlertFont;
use MerchBoard\Modules\Alerts\Fonts\AlertFonts;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\ProductDesigner\Bases\BasePriceSchedule;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BlankImages;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\Bases\BaseView;
use MerchBoard\Modules\ProductDesigner\Bases\ModelFrames;
use MerchBoard\Modules\ProductDesigner\Bases\ModelShapes;
use MerchBoard\Modules\ProductDesigner\Bases\ShapeGroups;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerDrafts;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerNames;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerProductRepository;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerShop;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerVariations;
use MerchBoard\Modules\ProductDesigner\Designs\DesignerSubmissions;
use MerchBoard\Modules\ProductDesigner\Designs\DesignValidator;
use MerchBoard\Modules\ProductDesigner\Designs\SubmissionFiles;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerImages;
use MerchBoard\Modules\ProductDesigner\Shop\DesignerMedia;
use MerchBoard\Modules\ProductDesigner\Files\Clipart;
use MerchBoard\Modules\ProductDesigner\Files\ClipartRules;
use MerchBoard\Modules\ProductDesigner\Files\CreatorUploads;
use MerchBoard\Modules\ProductDesigner\Files\DesignerAssetRepository;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoException;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseCatalog;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulException;
use MerchBoard\Modules\ProductDesigner\Providers\CatalogPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PreviewQuota;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyException;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyMockups;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyModelPhotos;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiMockups;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;
use MerchBoard\Modules\WooCommerce\Sales\SalesAmount;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/me/designer` (step 30.8, ADR-080 pkt. 1, 4–5), for the creator that
 * CreatorContext resolves (ADR-007), only while the designer is switched on
 * (404 `merchboard_designer_disabled` otherwise):
 *
 * - `GET /me/designer`: the active base products (price, colours, sizes,
 *   sides with their template layers), the cliparts, the creator's uploads,
 *   the approved fonts, the creator's designer products and the limits.
 * - `POST /me/designer/uploads` (multipart `file`), `DELETE …/uploads/{id}`
 *   (answers the state, as does deleting a product).
 * - `GET /me/designer/assets/{id}`: a file the creator may see, sent as the
 *   image itself (no-store, nosniff); the dashboard shows it as `data:`.
 * - `GET /me/designer/products` (step 30.14): every designer product of the
 *   creator with its state for the section Products: in the shop (price
 *   and link), waiting for approval (new or a change), rejected (the
 *   administrator's note), taken out of the shop, or a draft.
 * - `POST /me/designer/products` `{ base_id }`, `GET|PUT|DELETE
 *   /me/designer/products/{id}`: start, read, save the draft of and delete a
 *   designer product.
 * - `POST …/products/{id}/files` (multipart `file` and `slot`, or `slot`
 *   and `same`: a copy of an alike colour's mockup, phase 78), `POST
 *   …/submit`, `POST …/withdraw` (step 30.9): the submission's files, the
 *   submission and its withdrawal (DesignerSubmissions); each answers the
 *   product. During "view as creator" the administrator may send them in the
 *   creator's name (phase 64); the audit trail names the administrator.
 * - `POST …/products/{id}/change` (step 30.10): a new draft of a live
 *   product. The product answers its live version and the note of a
 *   rejection that a draft continues.
 */
final class MeDesignerController extends RestController {

	private const ROUTE = '/me/designer';

	/**
	 * The routes whose successful GET is the image itself, sent by
	 * serve_file(): an asset, a card picture and a deleted design's picture.
	 */
	private const FILE_ROUTES = array(
		'/merchboard/v1/me/designer/assets/(?P<id>[1-9][0-9]{0,18})',
		'/merchboard/v1/me/designer/products/(?P<id>[1-9][0-9]{0,18})/card',
		'/merchboard/v1/me/designer/deleted/(?P<id>[1-9][0-9]{0,18})/preview',
	);

	/**
	 * Constructor.
	 *
	 * @param CreatorContext            $context     The current creator.
	 * @param BaseProductRepository     $bases       Base products.
	 * @param DesignerProductRepository $products    Designer products.
	 * @param DesignerDrafts            $drafts      Drafts.
	 * @param DesignerSubmissions       $submissions Submissions.
	 * @param DesignerAssetRepository   $assets      File records.
	 * @param DesignerFiles             $files       Files.
	 * @param CreatorUploads            $uploads     The creator's uploads.
	 * @param AlertFonts                $fonts       Approved fonts.
	 * @param Logger                    $logger      Technical log.
	 * @param DesignerShop              $shop        The creator's decisions about the shop.
	 * @param PrintfulMockups|null      $mockups     Printful's mockups (the preview, the stitch colours).
	 * @param ProdigiMockups|null       $prodigi     Prodigi's mockups (the preview, ADR-102).
	 * @param PreviewQuota|null         $quota       Previews per creator a day (ADR-116); null for none.
	 * @param GelatoMockups|null        $gelato      Gelato's preview of a draft (ADR-119); null for none.
	 * @param PrintifyMockups|null      $printify    Printify's preview of a draft (ADR-122); null for none.
	 */
	public function __construct(
		private CreatorContext $context,
		private BaseProductRepository $bases,
		private DesignerProductRepository $products,
		private DesignerDrafts $drafts,
		private DesignerSubmissions $submissions,
		private DesignerAssetRepository $assets,
		private DesignerFiles $files,
		private CreatorUploads $uploads,
		private AlertFonts $fonts,
		Logger $logger,
		private DesignerShop $shop,
		private ?PrintfulMockups $mockups = null,
		private ?ProdigiMockups $prodigi = null,
		private ?PreviewQuota $quota = null,
		private ?GelatoMockups $gelato = null,
		private ?PrintifyMockups $printify = null
	) {
		parent::__construct( $logger );
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		$routes = array(
			''                                            => array(
				WP_REST_Server::READABLE => 'overview',
			),
			'/uploads'                                    => array(
				WP_REST_Server::CREATABLE => 'upload',
			),
			'/uploads/(?P<id>[1-9][0-9]{0,18})'           => array(
				WP_REST_Server::DELETABLE => 'delete_upload',
			),
			'/assets/(?P<id>[1-9][0-9]{0,18})'            => array(
				WP_REST_Server::READABLE => 'asset',
			),
			'/products'                                   => array(
				WP_REST_Server::READABLE  => 'products',
				WP_REST_Server::CREATABLE => 'create_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})'          => array(
				WP_REST_Server::READABLE  => 'product',
				WP_REST_Server::EDITABLE  => 'save_product',
				WP_REST_Server::DELETABLE => 'delete_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/copy'     => array(
				WP_REST_Server::CREATABLE => 'copy_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/move'     => array(
				WP_REST_Server::READABLE  => 'move_targets',
				WP_REST_Server::CREATABLE => 'move_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/import'   => array(
				WP_REST_Server::READABLE  => 'import_sources',
				WP_REST_Server::CREATABLE => 'import_design',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/image'    => array(
				WP_REST_Server::CREATABLE => 'set_image',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/card'     => array(
				WP_REST_Server::READABLE  => 'card',
				WP_REST_Server::CREATABLE => 'set_card',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/files'    => array(
				WP_REST_Server::CREATABLE => 'attach_file',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/submit'   => array(
				WP_REST_Server::CREATABLE => 'submit_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/preview'  => array(
				WP_REST_Server::READABLE  => 'read_preview',
				WP_REST_Server::CREATABLE => 'start_preview',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/withdraw' => array(
				WP_REST_Server::CREATABLE => 'withdraw_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/change'   => array(
				WP_REST_Server::CREATABLE => 'change_product',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/discard'  => array(
				WP_REST_Server::CREATABLE => 'discard_change',
			),
			'/products/(?P<id>[1-9][0-9]{0,18})/shop'     => array(
				WP_REST_Server::CREATABLE => 'set_shop',
			),
			'/deleted/(?P<id>[1-9][0-9]{0,18})'           => array(
				WP_REST_Server::DELETABLE => 'purge_design',
			),
			'/deleted/(?P<id>[1-9][0-9]{0,18})/preview'   => array(
				WP_REST_Server::READABLE => 'deleted_preview',
			),
		);

		foreach ( $routes as $path => $methods ) {
			$endpoints = array();

			foreach ( $methods as $method => $callback ) {
				$endpoints[] = array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(),
				);
			}

			register_rest_route( self::NAMESPACE, self::ROUTE . $path, $endpoints );
		}

		add_filter( 'rest_pre_serve_request', array( $this, 'serve_file' ), 10, 3 );
	}

	/**
	 * Permission callback: an active creator for the current user.
	 */
	public function permission(): bool|WP_Error {
		$creator = $this->require_creator( $this->context );

		return $creator instanceof WP_Error ? $creator : true;
	}

	/**
	 * `GET /me/designer`.
	 */
	public function overview(): WP_REST_Response|WP_Error {
		return $this->with_creator( self::ROUTE, fn( Creator $creator ): WP_REST_Response => new WP_REST_Response( $this->describe( $creator ), 200 ) );
	}

	/**
	 * `GET /me/designer/products` (step 30.14).
	 */
	public function products(): WP_REST_Response|WP_Error {
		return $this->with_creator( self::ROUTE . '/products', fn( Creator $creator ): WP_REST_Response => new WP_REST_Response( $this->states( $creator ), 200 ) );
	}

	/**
	 * `POST /me/designer/uploads`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function upload( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/uploads',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$files = $request->get_file_params();

				try {
					$asset = $this->uploads->add( $creator->id, is_array( $files['file'] ?? null ) ? $files['file'] : array() );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response( self::asset_data( $asset ), 201 );
			}
		);
	}

	/**
	 * `DELETE /me/designer/uploads/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function delete_upload( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/uploads/{id}',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					$this->uploads->delete( $creator->id, (int) $request->get_param( 'id' ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response( $this->describe( $creator ), 200 );
			}
		);
	}

	/**
	 * `GET /me/designer/assets/{id}`: the file, sent by serve_file(). With
	 * `atlas=1` a clipart's parts and fixed layers (ADR-121), always a PNG.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function asset( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/assets/{id}',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$asset = $this->assets->find( (int) $request->get_param( 'id' ) );
				$file  = null === $asset ? null : $asset['file'];

				if ( null !== $asset && '1' === (string) $request->get_param( 'atlas' ) ) {
					$atlas = ClipartRules::is_clipart( $asset ) ? $this->assets->find_clipart( $asset['id'] )?->definition?->atlas : null;
					$file  = $atlas['file'] ?? null;

					$asset['mime'] = 'image/png';
				}

				$path = null === $asset || null === $file || ! $this->visible( $creator, $asset ) ? null : $this->files->path( $file );
				$body = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of at most 25 MB.

				if ( null === $asset || false === $body ) {
					return self::error( 'merchboard_not_found', __( 'Not found.', 'merchboard' ), 404 );
				}

				$response = new WP_REST_Response( $body, 200 );
				$response->set_headers(
					array(
						'Content-Type'           => $asset['mime'],
						'Content-Disposition'    => 'inline',
						'Cache-Control'          => 'private, no-store',
						'X-Content-Type-Options' => 'nosniff',
					)
				);

				return $response;
			}
		);
	}

	/**
	 * Whether the creator may fetch an asset. A clipart (ADR-121 pkt. 11) while
	 * it is offered on an active base product or is in one of the creator's
	 * own designs.
	 *
	 * @param Creator                                            $creator The creator.
	 * @param array{id: int, kind: string, creator_id: int|null} $asset   Asset record.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function visible( Creator $creator, array $asset ): bool {
		if ( ! ClipartRules::is_clipart( $asset ) ) {
			return CreatorUploads::may_see( $creator->id, $asset ) && $this->layer_visible( $creator, $asset );
		}

		$clipart = $this->assets->find_clipart( $asset['id'] );

		if ( null === $clipart || ! $clipart->readable() ) {
			return false;
		}

		if ( null === $clipart->retired_at ) {
			// A clipart from before is offered on every base product.
			if ( DesignerAssetRepository::CLIPART === $clipart->kind ) {
				return true;
			}

			$open = $this->bases->open_to( $creator->id );

			foreach ( $this->bases->all() as $base ) {
				if ( BaseProduct::ACTIVE === $base->status && isset( $open[ (int) $base->id ] ) && $clipart->offered_on( (int) $base->id ) ) {
					return true;
				}
			}
		}

		return in_array( $clipart->id, ClipartRules::used( ...$this->products->designs_naming( $creator->id, $clipart->id ) ), true );
	}

	/**
	 * Whether a template layer belongs to a base product the creator may see:
	 * an active one, or one the creator has a design on (review 30.15). The
	 * administrator's catalog image counts as one of its layers (phase 65).
	 * Any other asset is not a layer and passes.
	 *
	 * @param Creator                                            $creator The creator.
	 * @param array{id: int, kind: string, creator_id: int|null} $asset   Asset record.
	 * @throws DatabaseException When the base products cannot be read.
	 */
	private function layer_visible( Creator $creator, array $asset ): bool {
		if ( DesignerAssetRepository::LAYER !== $asset['kind'] ) {
			return true;
		}

		$own  = array_flip( array_map( static fn( array $row ): int => (int) $row['base_id'], $this->products->for_creator( $creator->id ) ) );
		$open = $this->bases->open_to( $creator->id );

		foreach ( $this->bases->all() as $base ) {
			// Phase 80 (ADR-142): an active one only while it is open to the creator.
			if ( ( ( BaseProduct::ACTIVE === $base->status && isset( $open[ (int) $base->id ] ) ) || isset( $own[ (int) $base->id ] ) ) && ( $asset['id'] === $base->catalog_image || in_array( $asset['id'], array_merge( $base->layer_assets(), BlankImages::assets( $base ), CatalogPhotos::assets( $base ), PrintifyModelPhotos::assets( $base ), array_values( $this->guide_figures( $base ) ) ), true ) || in_array( $asset['id'], $this->scene_atlases( $base ), true ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The atlases of a Podbase base product's model scenes (step 85.5): the
	 * creator's browser draws each model's mockup from them.
	 *
	 * @param BaseProduct $base Base product.
	 * @return list<int>
	 * @throws DatabaseException When the provider data cannot be read.
	 */
	private function scene_atlases( BaseProduct $base ): array {
		if ( PodbaseCatalog::SOURCE !== $base->source || null === $base->id ) {
			return array();
		}

		return PodbaseScenes::assets( $this->bases->provider( (int) $base->id )['model_scenes'] ?? array() );
	}

	/**
	 * `POST /me/designer/products` `{ base_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function create_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$base  = $request->get_param( 'base_id' );
				$color = $request->get_param( 'color' );

				try {
					// Phase 65: the colour chosen on the product page is the draft's colour.
					$id = $this->drafts->create( $creator, is_int( $base ) ? $base : 0, is_string( $color ) ? $color : null );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 201 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/copy`: a new product with the setup of
	 * this one (ADR-096 pkt. 7).
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function copy_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/copy',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					$id = $this->drafts->duplicate( $creator, (int) $request->get_param( 'id' ), $this->validator( $creator ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 201 );
			}
		);
	}

	/**
	 * `GET /me/designer/products/{id}/move`: the base products the design
	 * can be used on (phase 74): the same provider, embroidered sides.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function move_targets( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/move',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					$targets = $this->drafts->transfer_targets( $creator, (int) $request->get_param( 'id' ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response(
					array(
						'bases' => array_map(
							static fn( BaseProduct $base ): array => array(
								'id'   => (int) $base->id,
								'name' => $base->name,
							),
							$targets
						),
					),
					200
				);
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/move` with `base_id`: "Use on another
	 * product" (phase 74, ADR-133), a new product on that base product with
	 * the embroidered design in the same millimetres. The answer is the new
	 * product with `moved`: the sides left out and the sides made smaller.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function move_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/move',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$target = self::positive_id( $request->get_param( 'base_id' ) );

				if ( null === $target ) {
					return self::refused( new DesignerException( DesignerException::DESIGN_TRANSFER ) );
				}

				try {
					$moved = $this->drafts->transfer( $creator, (int) $request->get_param( 'id' ), $target, $this->validator( $creator ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return self::with_moved( $this->product_response( $creator, $moved['id'], 201 ), $moved );
			}
		);
	}

	/**
	 * `GET /me/designer/products/{id}/import`: the creator's other products
	 * whose embroidered design can come into this one (phase 74).
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function import_sources( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/import',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					$sources = $this->drafts->import_sources( $creator, (int) $request->get_param( 'id' ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response( array( 'products' => $sources ), 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/import` with `from`: "Get the design
	 * from another product" (phase 74, ADR-133). The embroidered design of
	 * that product goes into this draft in the same millimetres; the answer
	 * is this product with `moved`, as for "Use on another product".
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function import_design( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/import',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$source = self::positive_id( $request->get_param( 'from' ) );

				if ( null === $source ) {
					return self::refused( new DesignerException( DesignerException::DESIGN_TRANSFER ) );
				}

				$id = (int) $request->get_param( 'id' );

				try {
					$moved = $this->drafts->import( $creator, $id, $source, $this->validator( $creator ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return self::with_moved( $this->product_response( $creator, $id, 200 ), $moved );
			}
		);
	}

	/**
	 * A product answer with what did not come along as it was (phase 74).
	 *
	 * @param WP_REST_Response|WP_Error                           $response The product answer.
	 * @param array{dropped: list<string>, smaller: list<string>} $moved    Sides left out and made smaller.
	 */
	private static function with_moved( WP_REST_Response|WP_Error $response, array $moved ): WP_REST_Response|WP_Error {
		if ( $response instanceof WP_REST_Response && is_array( $response->get_data() ) ) {
			$response->set_data(
				array_merge(
					$response->get_data(),
					array(
						'moved' => array(
							'dropped' => $moved['dropped'],
							'smaller' => $moved['smaller'],
						),
					)
				)
			);
		}

		return $response;
	}

	/**
	 * A positive id from a request parameter, or null.
	 *
	 * @param mixed $value Parameter.
	 */
	private static function positive_id( mixed $value ): ?int {
		if ( is_int( $value ) && $value > 0 ) {
			return $value;
		}

		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,18}$/', $value ) ? (int) $value : null;
	}

	/**
	 * `GET /me/designer/products/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator( self::ROUTE . '/products/{id}', fn( Creator $creator ): WP_REST_Response|WP_Error => $this->product_response( $creator, (int) $request->get_param( 'id' ), 200 ) );
	}

	/**
	 * `PUT /me/designer/products/{id}`: saves the draft.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function save_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id = (int) $request->get_param( 'id' );
				try {
					// The JSON body's fields (the route's id is ignored by the service).
					$this->drafts->save( $creator, $id, $request->get_params(), $this->validator( $creator ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `DELETE /me/designer/products/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function delete_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					$this->shop->remove( $creator, (int) $request->get_param( 'id' ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response( $this->describe( $creator ), 200 );
			}
		);
	}

	/**
	 * `DELETE /me/designer/deleted/{id}`: deletes a deleted design for good.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function purge_design( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/deleted/{id}',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					$this->shop->purge( $creator, (int) $request->get_param( 'id' ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response( $this->describe( $creator ), 200 );
			}
		);
	}

	/**
	 * `GET /me/designer/deleted/{id}/preview`: the image of a deleted design.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function deleted_preview( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/deleted/{id}/preview',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id   = (int) $request->get_param( 'id' );
				$own  = in_array( $id, array_map( static fn( array $row ): int => (int) $row['id'], $this->products->deleted_for_creator( $creator->id ) ), true );
				$name = $own ? $this->products->preview_file( $id ) : null;
				$path = null === $name ? null : $this->files->path( $name );
				$body = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A private file of the plugin's own directory.

				if ( null === $name || false === $body ) {
					return self::error( 'merchboard_not_found', __( 'Not found.', 'merchboard' ), 404 );
				}

				$response = new WP_REST_Response( $body, 200 );
				$response->set_headers(
					array(
						'Content-Type'           => self::image_type( $name ),
						'Content-Disposition'    => 'inline',
						'Cache-Control'          => 'private, no-store',
						'X-Content-Type-Options' => 'nosniff',
					)
				);

				return $response;
			}
		);
	}

	/**
	 * `GET /me/designer/products/{id}/card`: the picture of one of the
	 * creator's designs on its card in "My designs" (phase 65).
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function card( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/card',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id   = (int) $request->get_param( 'id' );
				$name = null === $this->products->find( $creator->id, $id ) ? null : $this->products->card_image( $id );
				$path = null === $name ? null : $this->files->path( $name );
				$body = null === $path ? false : file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A private file of the plugin's own directory.

				if ( null === $name || false === $body ) {
					return self::error( 'merchboard_not_found', __( 'Not found.', 'merchboard' ), 404 );
				}

				$response = new WP_REST_Response( $body, 200 );
				$response->set_headers(
					array(
						'Content-Type'           => self::image_type( $name ),
						'Content-Disposition'    => 'inline',
						'Cache-Control'          => 'private, no-store',
						'X-Content-Type-Options' => 'nosniff',
					)
				);

				return $response;
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/card` (`file`): the small picture of a
	 * draft the creator's browser drew when it was saved (phase 65), a JPEG
	 * of at most DesignerDrafts::PREVIEW_PIXELS; it replaces the one before. Only the
	 * creator sees it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function set_card( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/card',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id    = (int) $request->get_param( 'id' );
				$files = $request->get_file_params();

				try {
					// Only the creator's own product: no file is stored for another's.
					if ( null === $this->products->find( $creator->id, $id ) ) {
						throw new DesignerException( DesignerException::DESIGN_UNKNOWN );
					}

					$this->drafts->set_preview( $creator, $id, is_array( $files['file'] ?? null ) ? $files['file'] : array() );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return new WP_REST_Response( array( 'saved' => true ), 200 );
			}
		);
	}

	/**
	 * The picture on a design's card in "My designs" (phase 65): its type, or
	 * null without one, and a key that changes with it.
	 *
	 * @param string|null $name File name.
	 * @return array{image: string|null, image_key: string|null}
	 */
	private static function card_fields( ?string $name ): array {
		return array(
			'image'     => self::image_type( $name ),
			'image_key' => null === $name ? null : substr( md5( $name ), 0, 12 ),
		);
	}

	/**
	 * The type of a stored image.
	 *
	 * @param string|null $name File name.
	 */
	private static function image_type( ?string $name ): ?string {
		return match ( null === $name ? null : pathinfo( $name, PATHINFO_EXTENSION ) ) {
			null   => null,
			'png'  => 'image/png',
			'webp' => 'image/webp',
			default => 'image/jpeg',
		};
	}

	/**
	 * `POST /me/designer/products/{id}/discard`: drops the change of a product in the shop.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function discard_change( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/discard',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id = (int) $request->get_param( 'id' );

				try {
					$this->shop->discard( $creator, $id );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/shop`: takes a product out of the shop or puts it back.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function set_shop( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/shop',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id = (int) $request->get_param( 'id' );

				try {
					$this->shop->set_published( $creator, $id, true === $request->get_param( 'published' ) );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/image`: another image for a product in
	 * the shop, `{ image: "<side>:<colour>" }` (ADR-096).
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function set_image( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/image',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id    = (int) $request->get_param( 'id' );
				$image = $request->get_param( 'image' );

				try {
					$this->shop->set_primary_image( $creator, $id, is_string( $image ) ? $image : '' );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/files`: one file of the submission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function attach_file( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/files',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id    = (int) $request->get_param( 'id' );
				$files = $request->get_file_params();
				$slot  = $request->get_param( 'slot' );
				// Phase 78: a copy of the mockup of a colour that looks the same, instead of a file.
				$same = $request->get_param( 'same' );

				try {
					$this->submissions->attach( $creator, $id, is_string( $slot ) ? $slot : '', is_array( $files['file'] ?? null ) ? $files['file'] : array(), is_string( $same ) ? $same : '' );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/preview`: starts the finished
	 * product's photos of the draft, whose files are sent first.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function start_preview( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/preview',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					[ $draft, $previewer, $base ] = $this->preview_draft( $creator, (int) $request->get_param( 'id' ) );

					if ( ! SubmissionFiles::complete( $draft, $base ) ) {
						throw new DesignerException( DesignerException::SUBMISSION_FILES );
					}

					// Each start is a task at the provider: at most PreviewQuota::PER_DAY a day.
					if ( null !== $this->quota && ! $this->quota->take( $creator->id ) ) {
						throw new DesignerException( DesignerException::PREVIEW_QUOTA );
					}

					// A colour of the draft's, to choose the main image among its views (step 57.22).
					$color = $request->get_param( 'color' );
					$color = is_string( $color ) && 1 === preg_match( '/^[a-z0-9%_-]{1,32}$/', $color ) ? $color : null;

					// Phase 83: a size of the draft, e.g. a phone model.
					$size = $request->get_param( 'size' );
					$size = is_string( $size ) && '' !== $size && mb_strlen( $size ) <= 60 ? $size : null;

					if ( $previewer instanceof PrintifyMockups ) {
						$previewer->start_preview( (int) $draft['id'], $color, $size );
					} elseif ( $previewer instanceof PrintfulMockups ) {
						$previewer->start_preview( (int) $draft['id'], $color );
					} else {
						$previewer->start_preview( (int) $draft['id'] );
					}
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				} catch ( PrintfulException | ProdigiException | GelatoException | PrintifyException $e ) {
					if ( ! self::rate_limited( $e ) ) {
						// The provider's answer for the administrator; the creator reads only that it failed.
						$this->logger->warning(
							'A preview of a draft could not be started.',
							array(
								'draft_id'  => (int) $request->get_param( 'id' ),
								'exception' => $e::class,
								'reason'    => $e->getMessage(),
								'detail'    => $e instanceof PrintifyException ? mb_substr( $e->detail, 0, 300 ) : '',
							)
						);
					}

					return self::refused( new DesignerException( self::rate_limited( $e ) ? DesignerException::PREVIEW_BUSY : DesignerException::PREVIEW_FAILED ) );
				}

				return new WP_REST_Response( array( 'status' => 'pending' ), 200 );
			}
		);
	}

	/**
	 * `GET /me/designer/products/{id}/preview`: the preview's state and images.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function read_preview( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/preview',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				try {
					[ $draft, $previewer, $base ] = $this->preview_draft( $creator, (int) $request->get_param( 'id' ) );
					$state                        = $previewer->preview( (int) $draft['id'] );
					$state['images']              = self::named_images( $state['images'], $base );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				} catch ( PrintfulException | ProdigiException | GelatoException | PrintifyException $e ) {
					if ( self::rate_limited( $e ) ) {
						return new WP_REST_Response(
							array(
								'status' => 'pending',
								'images' => array(),
							),
							200
						);
					}

					return self::refused( new DesignerException( DesignerException::PREVIEW_FAILED ) );
				}

				return new WP_REST_Response( $state, 200 );
			}
		);
	}

	/**
	 * A preview's images with what a creator reads for each (step 57.22):
	 * a camera's name (Front, Left side …), a side's name, or "Product
	 * photo n" for a photo the administrator chose; the provider is never
	 * named. Only an image that is a main image (`choice`) gets one.
	 *
	 * @param array<mixed> $images The provider's images.
	 * @param BaseProduct  $base   Base product.
	 * @return list<array<string, mixed>>
	 */
	private static function named_images( array $images, BaseProduct $base ): array {
		$sides = array_column( array_map( static fn( BaseView $view ): array => array( $view->key, $view->name ), $base->views ), 1, 0 );
		$named = array();
		$photo = 0;

		foreach ( $images as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}

			$choice = is_string( $image['choice'] ?? null ) ? $image['choice'] : '';

			if ( '' !== $choice ) {
				if ( is_string( $image['name'] ?? null ) && '' !== $image['name'] ) {
					$image['label'] = self::view_name( $image['name'] );
				} elseif ( str_starts_with( $choice, SubmissionFiles::PHOTO ) ) {
					/* translators: %d: number of the product photo. */
					$image['label'] = sprintf( __( 'Product photo %d', 'merchboard' ), ++$photo );
				} else {
					$image['label'] = (string) ( $sides[ $choice ] ?? $choice );
				}
			}

			unset( $image['name'] );
			$named[] = $image;
		}

		return $named;
	}

	/**
	 * Whether a provider asked us to wait.
	 *
	 * @param PrintfulException|ProdigiException|GelatoException|PrintifyException $e The refusal.
	 */
	private static function rate_limited( PrintfulException|ProdigiException|GelatoException|PrintifyException $e ): bool {
		return in_array( $e->reason(), array( PrintfulException::RATE_LIMITED, ProdigiException::RATE_LIMITED, GelatoException::RATE_LIMITED, PrintifyException::RATE_LIMITED ), true );
	}

	/**
	 * Who makes a base product's preview: Printful or Prodigi (ADR-102),
	 * Gelato (ADR-119), or nobody.
	 *
	 * @param BaseProduct $base Base product.
	 */
	private function previewer( BaseProduct $base ): PrintfulMockups|ProdigiMockups|GelatoMockups|PrintifyMockups|null {
		foreach ( array( $this->mockups, $this->prodigi, $this->gelato, $this->printify ) as $previewer ) {
			if ( null !== $previewer && $previewer->can_preview( $base ) ) {
				return $previewer;
			}
		}

		return null;
	}

	/**
	 * The creator's draft of a product that can be previewed, who previews it and its base product.
	 *
	 * @param Creator $creator The creator.
	 * @param int     $id      Designer product.
	 * @return array{0: array<string, mixed>, 1: PrintfulMockups|ProdigiMockups|GelatoMockups|PrintifyMockups, 2: BaseProduct}
	 * @throws DesignerException When there is none or it cannot be previewed.
	 */
	private function preview_draft( Creator $creator, int $id ): array {
		$row   = $this->products->find( $creator->id, $id );
		$draft = null === $row ? null : $this->products->draft( $id );
		$base  = null === $row ? null : $this->bases->find( (int) $row['base_id'] );

		if ( null === $row ) {
			throw new DesignerException( DesignerException::DESIGN_UNKNOWN );
		}

		if ( null === $draft ) {
			throw new DesignerException( DesignerException::DESIGN_NOT_DRAFT );
		}

		$previewer = null === $base ? null : $this->previewer( $base );

		if ( null === $previewer ) {
			throw new DesignerException( DesignerException::PREVIEW_UNAVAILABLE );
		}

		return array( $draft, $previewer, $base );
	}

	/**
	 * `POST /me/designer/products/{id}/submit`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function submit_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/submit',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id = (int) $request->get_param( 'id' );

				try {
					$this->submissions->submit( $creator, $id );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/withdraw`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function withdraw_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/withdraw',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id = (int) $request->get_param( 'id' );

				try {
					$this->submissions->withdraw( $creator, $id );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `POST /me/designer/products/{id}/change`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function change_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			self::ROUTE . '/products/{id}/change',
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$id = (int) $request->get_param( 'id' );

				try {
					$this->submissions->change( $creator, $id );
				} catch ( DesignerException $e ) {
					return self::refused( $e );
				}

				return $this->product_response( $creator, $id, 200 );
			}
		);
	}

	/**
	 * `rest_pre_serve_request`: sends a successful response of a FILE_ROUTES
	 * route as the image itself instead of JSON (the card and deleted-design
	 * pictures were JSON-encoded until 2.12.1, so they never showed); every
	 * other response is left to the server.
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 *
	 * @param mixed           $served  Whether the request was already served.
	 * @param mixed           $result  The response.
	 * @param WP_REST_Request $request Request.
	 */
	public function serve_file( mixed $served, mixed $result, WP_REST_Request $request ): bool {
		$served = (bool) $served;

		if ( $served || ! $result instanceof WP_REST_Response || 'GET' !== $request->get_method() || 200 !== $result->get_status()
			|| ! in_array( $result->get_matched_route(), self::FILE_ROUTES, true ) || ! in_array( $result->get_headers()['Content-Type'] ?? null, DesignerFiles::TYPES, true ) ) {
			return $served;
		}

		$body = $result->get_data();

		if ( ! is_string( $body ) ) {
			return $served;
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An image the server validated, sent with its type and nosniff.

		return true;
	}

	/**
	 * The design check for a creator: own uploads and cliparts, approved fonts.
	 *
	 * @param Creator $creator The creator.
	 */
	private function validator( Creator $creator ): DesignValidator {
		return new DesignValidator(
			function ( int $asset_id, int $base_id, array $kept ) use ( $creator ): bool|Clipart {
				$asset = $this->assets->find( $asset_id );

				if ( null === $asset || ! ClipartRules::is_clipart( $asset ) ) {
					return null !== $asset && CreatorUploads::may_use( $creator->id, $asset );
				}

				$clipart = $this->assets->find_clipart( $asset_id );

				if ( null === $clipart || ! ClipartRules::may_use( $clipart, $base_id, $kept ) ) {
					// Its own reason: the image is there, it is only not to be chosen here.
					throw new DesignerException( DesignerException::DESIGN_CLIPART );
				}

				return $clipart;
			},
			array_values( array_map( static fn( AlertFont $font ): string => $font->family, $this->fonts->approved() ) )
		);
	}

	/**
	 * The designer's state for the creator.
	 *
	 * @param Creator $creator The creator.
	 * @return array<string, mixed>
	 * @throws DatabaseException When it cannot be read.
	 */
	private function describe( Creator $creator ): array {
		// Phase 80 (ADR-142): the active base products open to the creator, and those the creator already has designs on (`open` false), so their drafts still open.
		$open  = $this->bases->open_to( $creator->id );
		$own   = array_flip( array_map( static fn( array $row ): int => (int) $row['base_id'], $this->products->for_creator( $creator->id ) ) );
		$bases = array_values( array_filter( $this->bases->all(), static fn( BaseProduct $base ): bool => BaseProduct::ACTIVE === $base->status && ( isset( $open[ (int) $base->id ] ) || isset( $own[ (int) $base->id ] ) ) ) );

		return array(
			'creator'  => $creator->display_name,
			'bases'    => array_map( fn( BaseProduct $base ): array => $this->base_data( $base ) + array( 'open' => isset( $open[ (int) $base->id ] ) ), $bases ),
			'cliparts' => array_values( array_map( self::clipart_data( ... ), array_filter( $this->assets->cliparts(), static fn( Clipart $clipart ): bool => self::in_library( $clipart, $bases ) ) ) ),
			'uploads'  => array_map( self::asset_data( ... ), $this->assets->owned( $creator->id, CreatorUploads::UPLOAD ) ),
			'fonts'    => array_values( array_map( static fn( AlertFont $font ): array => $font->to_array(), $this->fonts->approved() ) ),
			'products' => array_map(
				fn( array $row ): array => array(
					'id'         => (int) $row['id'],
					'base_id'    => (int) $row['base_id'],
					'title'      => (string) $row['title'],
					'status'     => (string) $row['version_status'],
					'state'      => $this->state( $row ),
					'change'     => null !== $this->products->live( (int) $row['id'] ) && DesignerProductRepository::DRAFT === $row['version_status'],
					'in_shop'    => null !== $row['wc_product_id'],
					'updated_at' => mysql_to_rfc3339( (string) $row['updated_at'] ),
				) + self::card_fields( $this->products->card_image( (int) $row['id'] ) ),
				$this->products->for_creator( $creator->id )
			),
			'deleted'  => array_map(
				fn( array $row ): array => array(
					'id'         => (int) $row['id'],
					'title'      => (string) $row['title'],
					'base'       => (string) ( $this->bases->find( (int) $row['base_id'] )->name ?? '' ),
					'preview'    => self::image_type( $this->products->preview_file( (int) $row['id'] ) ),
					'in_shop'    => null !== $row['wc_product_id'],
					'deleted_at' => mysql_to_rfc3339( (string) $row['updated_at'] ),
				),
				$this->products->deleted_for_creator( $creator->id )
			),
			'limits'   => array(
				'max_upload_bytes' => DesignerFiles::max_bytes(),
				'max_uploads'      => CreatorUploads::MAX_FILES,
				'max_objects'      => DesignValidator::MAX_OBJECTS,
				'price_decimals'   => function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2,
				'digitization_fee' => SalesAmount::format( Settings::digitization_fee_units() ),
			),
		);
	}

	/**
	 * A product's state: `retired` (taken out of the shop with its base
	 * product), `in_shop` (a live version in the shop), `hidden` (a live
	 * version the creator took out of the shop), `waiting` (a new product
	 * waiting for approval), `rejected` (the last decision was a rejection) or
	 * `draft`. A change next to a live version does not change it.
	 *
	 * @param array<string, mixed> $row The product: `id`, `status`, `wc_product_id`.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function state( array $row ): string {
		$id    = (int) $row['id'];
		$wc_id = is_numeric( $row['wc_product_id'] ?? null ) ? (int) $row['wc_product_id'] : 0;

		return match ( true ) {
			DesignerProductRepository::RETIRED === $row['status'] => 'retired',
			null !== $this->products->live( $id ) => $wc_id > 0 && 'publish' === get_post_status( $wc_id ) ? 'in_shop' : 'hidden',
			null !== $this->products->pending( $id ) => 'waiting',
			$this->products->waiting_for_live( $id ) => 'approved',
			null !== $this->products->last_rejection( $id ) => 'rejected',
			default => 'draft',
		};
	}

	/**
	 * The creator's designer products with their state, newest first. A
	 * product in the shop can have a change waiting or rejected next to it.
	 *
	 * @param Creator $creator The creator.
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When it cannot be read.
	 */
	private function states( Creator $creator ): array {
		$currencies = array();
		$states     = array();
		$price      = static fn( mixed $value ): ?string => null === $value ? null : SalesAmount::format( SalesAmount::parse( (string) $value ) );

		foreach ( $this->bases->all() as $base ) {
			$currencies[ (int) $base->id ] = $base->currency;
		}

		foreach ( $this->products->for_creator( $creator->id ) as $row ) {
			$id       = (int) $row['id'];
			$product  = $this->products->find( $creator->id, $id );
			$live     = $this->products->live( $id );
			$pending  = $this->products->pending( $id );
			$refusal  = $this->products->last_rejection( $id );
			$wc_id    = is_numeric( $product['wc_product_id'] ?? null ) ? (int) $product['wc_product_id'] : 0;
			$retired  = DesignerProductRepository::RETIRED === ( $product['status'] ?? null );
			$state    = $this->state( $row );
			$url      = 'in_shop' === $state && $wc_id > 0 && 'publish' === get_post_status( $wc_id ) ? get_permalink( $wc_id ) : false;
			$states[] = array(
				'id'        => $id,
				'title'     => (string) ( $live['title'] ?? $row['title'] ),
				'state'     => $state,
				'currency'  => $currencies[ (int) $row['base_id'] ] ?? '',
				'price'     => null === $live ? null : $price( $product['shop_price'] ?? $live['quoted_price'] ),
				'url'       => is_string( $url ) ? $url : null,
				'pending'   => null === $pending || $retired ? null : array(
					'number'       => (int) $pending['number'],
					'price'        => $price( $pending['quoted_price'] ),
					'submitted_at' => mysql_to_rfc3339( (string) $pending['submitted_at'] ),
				),
				'rejection' => null === $refusal || null !== $pending || $retired ? null : array(
					'number'     => (int) $refusal['number'],
					'note'       => (string) $refusal['note'],
					'decided_at' => mysql_to_rfc3339( (string) $refusal['decided_at'] ),
				),
				'draft'     => null !== $this->products->draft( $id ),
			);
		}

		return $states;
	}

	/**
	 * A designer product with its draft.
	 *
	 * @param Creator $creator The creator.
	 * @param int     $id      Designer product.
	 * @param int     $status  HTTP status.
	 * @throws DatabaseException When it cannot be read.
	 */
	private function product_response( Creator $creator, int $id, int $status ): WP_REST_Response|WP_Error {
		$product = $this->products->find( $creator->id, $id );
		$draft   = null === $product ? null : $this->products->draft( $id );
		$pending = null === $product ? null : $this->products->pending( $id );
		$live    = null === $product ? null : $this->products->live( $id );
		$refusal = null === $product ? null : $this->products->last_rejection( $id );
		$price   = static fn( mixed $value ): ?string => null === $value ? null : SalesAmount::format( SalesAmount::parse( (string) $value ) );

		if ( null === $product ) {
			return self::error( 'merchboard_not_found', __( 'Not found.', 'merchboard' ), 404 );
		}

		$base      = $this->bases->find( (int) $product['base_id'] );
		$base_name = (string) ( $base->name ?? '' );

		$json = static function ( mixed $value ): mixed {
			$decoded = is_string( $value ) ? json_decode( $value, true ) : null;

			return is_array( $decoded ) ? $decoded : array();
		};

		return new WP_REST_Response(
			array(
				'id'        => (int) $product['id'],
				'base_id'   => (int) $product['base_id'],
				'in_shop'   => null !== $product['wc_product_id'],
				'state'     => $this->state( $product ),
				'draft'     => null === $draft ? null : array(
					'number'        => (int) $draft['number'],
					'title'         => (string) $draft['title'],
					'postfix'       => DesignerNames::postfix( (string) $draft['title'], DesignerNames::prefix( $creator->display_name, $base_name ), $base_name ),
					'description'   => (string) $draft['description'],
					'colors'        => $json( $draft['colors'] ),
					'sizes'         => $json( $draft['sizes'] ),
					// Phase 81: the values of the third choice the creator ticked; null for all.
					'extras'        => is_string( $draft['extras'] ?? null ) ? $json( $draft['extras'] ) : null,
					'design'        => $json( $draft['design'] ),
					'profit_kind'   => (string) $draft['profit_kind'],
					'profit_value'  => (string) $draft['profit_value'],
					'price'         => null === $draft['quoted_price'] ? null : SalesAmount::format( SalesAmount::parse( (string) $draft['quoted_price'] ) ),
					'base_version'  => (int) $draft['base_version'],
					'primary_image' => is_string( $draft['primary_image'] ?? null ) ? $draft['primary_image'] : null,
					'updated_at'    => mysql_to_rfc3339( (string) $draft['updated_at'] ),
				),
				'pending'   => null === $pending ? null : array(
					'number'       => (int) $pending['number'],
					'title'        => (string) $pending['title'],
					'price'        => $price( $pending['quoted_price'] ),
					'submitted_at' => mysql_to_rfc3339( (string) $pending['submitted_at'] ),
				),
				'live'      => null === $live ? null : array(
					'number'        => (int) $live['number'],
					'title'         => (string) $live['title'],
					'price'         => $price( $live['quoted_price'] ),
					// The images the product's image can be (ADR-096); a provider is never named.
					'images'        => null === $base ? array() : $this->live_images( $live, $base ),
					'primary_image' => is_string( $live['primary_image'] ?? null ) ? $live['primary_image'] : null,
				),
				'rejection' => null === $refusal ? null : array(
					'number'     => (int) $refusal['number'],
					'note'       => (string) $refusal['note'],
					'decided_at' => mysql_to_rfc3339( (string) $refusal['decided_at'] ),
				),
				// The draft's cliparts, also those no longer in the library (ADR-121 pkt. 7).
				'assets'    => null === $draft ? array() : $this->kept_cliparts( $draft['design'] ),
			),
			$status
		);
	}

	/**
	 * The readable cliparts of a stored design.
	 *
	 * @param mixed $design The design as stored.
	 * @return list<array<string, mixed>>
	 * @throws DatabaseException When they cannot be read.
	 */
	private function kept_cliparts( mixed $design ): array {
		$found = array();

		foreach ( ClipartRules::used( $design ) as $id ) {
			$asset   = $this->assets->find( $id );
			$clipart = null !== $asset && ClipartRules::is_clipart( $asset ) ? $this->assets->find_clipart( $id ) : null;

			if ( null !== $clipart && $clipart->readable() ) {
				$found[] = self::clipart_data( $clipart );
			}
		}

		return $found;
	}

	/**
	 * Whether a clipart is in the library: not removed, and a clipart from
	 * before or one offered on an active base product.
	 *
	 * @param Clipart       $clipart The clipart.
	 * @param BaseProduct[] $bases   The active base products.
	 */
	private static function in_library( Clipart $clipart, array $bases ): bool {
		if ( null !== $clipart->retired_at || ! $clipart->readable() ) {
			return false;
		}

		foreach ( $bases as $base ) {
			if ( $clipart->offered_on( (int) $base->id ) ) {
				return true;
			}
		}

		return DesignerAssetRepository::CLIPART === $clipart->kind;
	}

	/**
	 * A clipart for the designer. One with a definition also has its base
	 * products and, with parts, how it is drawn; the atlas' file is fetched
	 * by the asset route.
	 *
	 * @param Clipart $clipart The clipart.
	 * @return array<string, mixed>
	 */
	private static function clipart_data( Clipart $clipart ): array {
		$data       = array(
			'id'     => $clipart->id,
			'name'   => $clipart->name,
			'width'  => $clipart->width,
			'height' => $clipart->height,
			'mime'   => $clipart->mime,
		);
		$definition = $clipart->definition;

		if ( null === $definition ) {
			return $data;
		}

		$data['bases']  = $definition->bases;
		$data['locked'] = $definition->locked;

		if ( null !== $definition->atlas ) {
			$data['art'] = array(
				'parts'   => $definition->parts,
				'steps'   => $definition->steps,
				'atlas'   => array(
					'width'  => $definition->atlas['width'],
					'height' => $definition->atlas['height'],
				),
				'palette' => $definition->palette,
			);
		}

		return $data;
	}

	/**
	 * The mockups of a live version that can be the product's image, with a
	 * name of colour and side; a chosen photo is "Product photo n" (ADR-096).
	 *
	 * @param array<string, mixed> $live Live version.
	 * @param BaseProduct          $base Its base product.
	 * @return list<array{image: string, label: string, url: string|null, large: string|null}>
	 */
	private function live_images( array $live, BaseProduct $base ): array {
		$design = json_decode( (string) $live['design'], true );
		$design = is_array( $design ) ? $design : array();
		$colors = json_decode( (string) $live['colors'], true );
		$colors = is_array( $colors ) ? array_values( array_filter( $colors, 'is_string' ) ) : array();
		$names  = array_column( $base->colors, 'name', 'key' );
		$sides  = array();
		$photo  = 0;
		$images = array();

		foreach ( $base->views as $view ) {
			$sides[ $view->key ] = $view->name;
		}

		$files   = SubmissionFiles::decode( is_string( $live['files'] ?? null ) ? $live['files'] : null );
		$mockups = $files['mockups'];
		// The approved images in the media library, shown in the gallery.
		$media = ( new DesignerMedia( $this->files ) )->imported( (int) $live['id'], $files );

		foreach ( array_keys( $mockups ) as $key ) {
			$key = (string) $key;

			if ( SubmissionFiles::is_close( $key ) ) {
				continue;
			}

			if ( SubmissionFiles::is_scene( $key ) ) {
				/* translators: %d: number of the environment photo, e.g. a poster on a wall. */
				$side = sprintf( __( 'Environment %d', 'merchboard' ), (int) substr( $key, strlen( SubmissionFiles::SCENE ) ) + 1 );
			} else {
				/* translators: %d: number of the product photo. */
				$side = str_starts_with( $key, SubmissionFiles::PHOTO ) ? sprintf( __( 'Product photo %d', 'merchboard' ), ++$photo ) : ( $sides[ $key ] ?? $key );
			}

			foreach ( $colors as $color ) {
				$image = $key . ':' . $color;

				// Only a mockup the version has: a photo or a provider's replacement may cover some colours only (review 34.12).
				if ( isset( $mockups[ $key ][ $color ] ) && DesignerImages::valid( $image, $design, $colors ) ) {
					$attachment = $media[ SubmissionFiles::MOCKUP . ':' . $image ] ?? 0;
					$url        = $attachment > 0 ? wp_get_attachment_image_url( $attachment, 'medium' ) : false;
					$large      = $attachment > 0 ? wp_get_attachment_image_url( $attachment, 'large' ) : false;
					$images[]   = array(
						'image' => $image,
						'label' => ( $names[ $color ] ?? $color ) . ' – ' . $side,
						'url'   => is_string( $url ) ? $url : null,
						'large' => is_string( $large ) ? $large : null,
					);
				}
			}
		}

		return $images;
	}

	/**
	 * A base product for the designer.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, mixed>
	 */
	private function base_data( BaseProduct $base ): array {
		$figures   = $this->guide_figures( $base );
		$previewer = $this->previewer( $base );
		$stored    = null === $base->id ? null : $this->bases->provider( $base->id );
		$shapes    = ShapeGroups::of( $base, $stored );
		$provider  = $previewer instanceof PrintifyMockups ? $stored : null;
		// Phase 84 (ADR-146): the sides whose sizes are phone models, each model's approved shape, and what merged sides were.
		$models = ModelFrames::sides( $base, (string) ( $stored['source'] ?? '' ) );
		$shown  = ModelShapes::shown( $stored );
		$merged = $stored['merged_sides'] ?? array();
		// Step 85.5 (ADR-149): each model's scenes from the scene pack (Podbase).
		$scenes = PodbaseScenes::map( $stored['model_scenes'] ?? null );

		return array(
			'id'               => (int) $base->id,
			'preview'          => null !== $previewer,
			// Phases 83 and 84: whether the finished product can be shown per model (a size); only Printify takes one.
			'preview_models'   => $previewer instanceof PrintifyMockups && ( array() !== $shapes || array() !== $models ),
			// Step 57.22: the main image among the provider's photos; Printify only with views for the shop.
			'preview_choice'   => $previewer instanceof PrintfulMockups || ( $previewer instanceof PrintifyMockups && array() !== ( $provider['printify_photos'] ?? null ) ),
			'stitches'         => null === $this->mockups ? array() : $this->mockups->stitches( $base ),
			// Phase 69: the embroidered sides whose preview is the provider's stitched image, not the browser's drawing.
			'stitched_preview' => $previewer instanceof GelatoMockups ? $previewer->stitched_sides( $base ) : array(),
			'name'             => $base->name,
			'description'      => $base->description,
			'note'             => trim( $base->note . "\n\n" . BasePriceSchedule::notice( $base ) ),
			'size_prices'      => (object) array_map( array( SalesAmount::class, 'format' ), $base->size_prices ),
			'base_price'       => SalesAmount::format( $base->base_units ),
			'extra_side_price' => SalesAmount::format( $base->extra_side_units ),
			'small_side_price' => SalesAmount::format( $base->small_side_units ),
			'background_color' => $base->background_color,
			// The first axis's name, e.g. "Orientation" (ADR-115); '' for colours.
			'color_label'      => $stored['axes']['color'] ?? '',
			// ADR-118: whether the formats of a poster can share one design.
			// Phase 83 (ADR-145): also the shapes of a phone case's models.
			'share_formats'    => ( array() !== array_filter( $base->views, static fn( BaseView $view ): bool => array() !== $view->formats && ! isset( $models[ $view->key ] ) ) || array() !== $shapes ) && ( $stored['share_formats'] ?? false ),
			// Phase 78: the sizes made of each colour key, null when every pair is made; and the most variations.
			'pairs'            => self::pairs( $base, $stored ),
			'max_variations'   => DesignerVariations::MAX,
			// Phase 81 (ADR-143): the third choice, e.g. a screen protector; null for none.
			'extra'            => self::extra_data( $base ),
			'currency'         => $base->currency,
			// Phase 65: the colour the catalog shows the blank product in, and the administrator's own image.
			'default_color'    => $base->default_color,
			'catalog_image'    => $this->catalog_image( $base ),
			// The pictures of the blank product the administrator's browser made (JPEG asset ids).
			'blank_images'     => self::blank_images( $base ),
			// The provider's photos of the blank product per colour and the start colour (phases 65 and 70), else null.
			'provider_photos'  => CatalogPhotos::shown( $base ),
			// Phase 82 (ADR-144): each model's photo of the blank product, per colour.
			'model_photos'     => PrintifyModelPhotos::shown( $base ),
			'colors'           => $base->colors,
			'sizes'            => $base->sizes,
			'version'          => $base->version,
			'views'            => array_map( static fn( BaseView $view ): array => self::view_data( $base, $view, $figures, $shapes[ $view->key ] ?? null, isset( $models[ $view->key ] ) ? self::models_data( $view, $shown, null !== $stored && ModelShapes::wraps( $base, $stored ), $scenes ) : null, $merged[ $view->key ] ?? null ), $base->views ),
		);
	}

	/**
	 * The third choice for the designer (phase 81): each value with what it
	 * adds to the base price and the sizes it is in (null for every size).
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{name: string, creator_chooses: bool, values: list<array{key: string, name: string, price: string, sizes: list<string>|null}>}|null
	 */
	private static function extra_data( BaseProduct $base ): ?array {
		return $base->extra?->to_array();
	}

	/**
	 * The sizes made of each colour key as a JSON object, or null when every
	 * colour is made in every size (phase 78).
	 *
	 * @param BaseProduct               $base   Base product.
	 * @param array<string, mixed>|null $stored Its provider data.
	 */
	private static function pairs( BaseProduct $base, ?array $stored ): ?object {
		$pairs = DesignerVariations::pairs( $base, $stored );

		return null === $pairs ? null : (object) $pairs;
	}

	/**
	 * The administrator's catalog image of a base product (phase 65), or null
	 * without one (also when its file is gone).
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{id: int, mime: string}|null
	 * @throws DatabaseException When it cannot be read.
	 */
	private function catalog_image( BaseProduct $base ): ?array {
		$asset = $base->catalog_image > 0 ? $this->assets->find( $base->catalog_image ) : null;

		return null === $asset || DesignerAssetRepository::LAYER !== $asset['kind'] ? null : array(
			'id'   => $asset['id'],
			'mime' => $asset['mime'],
		);
	}

	/**
	 * The pictures of a base product's blank product (phase 65): the card's
	 * and each side's in each colour, by `<side>:<colour>`.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array{card: int|null, sides: object}
	 */
	private static function blank_images( BaseProduct $base ): array {
		$shown = BlankImages::shown( $base );

		return array(
			'card'  => $shown['card'],
			'sides' => (object) $shown['sides'],
		);
	}

	/**
	 * A model side's models for the designer (phase 84, ADR-146): each size
	 * with its print size, its approved shape (null: a plain outline),
	 * whether the print wraps around the case's edges, and its scenes (step
	 * 85.5: the front first; none without a scene pack).
	 *
	 * @param BaseView                                                                                                                                                               $view  The model side.
	 * @param array<string, array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}> $shown Approved shapes by size.
	 * @param bool                                                                                                                                                                   $wrap  Whether the print wraps around the edges.
	 * @param array<string, list<array{asset: int, scene: array<string, mixed>, name: string}>>                                                                                      $scenes Scenes by size (PodbaseScenes::map()).
	 * @return list<array{size: string, width_mm: float, height_mm: float, across: float, down: float, shape: array{outline: list<array{0: float, 1: float}>, holes: list<list<array{0: float, 1: float}>>, safe: float, safe_path?: list<array{0: float, 1: float}>}|null, wrap: bool, scenes: list<array{asset: int, scene: array<string, mixed>, name: string}>}>
	 */
	private static function models_data( BaseView $view, array $shown, bool $wrap = false, array $scenes = array() ): array {
		$models = array();

		foreach ( $view->formats as $size => $format ) {
			// What the model keeps of the print area when it fills its frame ("Fill", ADR-115).
			[ $across, $down ] = $view->kept( (string) $size );

			$models[] = array(
				'size'      => (string) $size,
				'width_mm'  => $format['width_mm'],
				'height_mm' => $format['height_mm'],
				'across'    => round( $across, 5 ),
				'down'      => round( $down, 5 ),
				'shape'     => $shown[ (string) $size ] ?? null,
				'wrap'      => $wrap,
				'scenes'    => array_map(
					static fn( array $scene ): array => array(
						'asset' => $scene['asset'],
						'scene' => $scene['scene'],
						'name'  => $scene['name'],
					),
					$scenes[ (string) $size ] ?? array()
				),
			);
		}

		return $models;
	}

	/**
	 * A side of a base product as the designer draws it (also the admin's
	 * images without background, ADR-114).
	 *
	 * @param BaseProduct                                                                                                                                 $base    Base product.
	 * @param BaseView                                                                                                                                    $view    The side.
	 * @param array<string, int>                                                                                                                          $figures The photos under the guides by camera name (ADR-122).
	 * @param string|null                                                                                                                                 $shape   The side's shape group (phase 83, ShapeGroups); null for none.
	 * @param list<array{size: string, width_mm: float, height_mm: float, across: float, down: float, shape: array<string, mixed>|null, wrap: bool}>|null $models A model side's models (phase 84); null for any other side.
	 * @param array{width: int, height: int, link: string, keys: list<string>, prints: array<string, array{0: int, 1: int}>, version: int}|null           $merged What the merged sides' designs were drawn at (phase 84); null for none.
	 * @return array<string, mixed>
	 */
	public static function view_data( BaseProduct $base, BaseView $view, array $figures = array(), ?string $shape = null, ?array $models = null, ?array $merged = null ): array {
		[ $print_width, $print_height ] = $view->print_pixels();

		$pack = '' === $view->thread_pack ? null : ThreadPacks::find( $view->thread_pack );

		return array(
			'key'          => $view->key,
			'name'         => $view->name,
			'width'        => $view->width,
			'height'       => $view->height,
			'layers'       => (object) $view->layers,
			'area'         => $view->area,
			'print_width'  => $print_width,
			'print_height' => $print_height,
			'dpi'          => $view->dpi,
			'flat'         => $view->flat,
			'sizes'        => $view->sizes,
			// ADR-115: the values the side belongs to, and where each of its sizes is cut.
			'colors'       => $view->colors,
			// Phase 84: a model side draws each model's frame instead of the cuts.
			'trims'        => (object) ( null === $models ? $view->trims() : array() ),
			// ADR-118: a format side can share a design with the other formats of its value.
			'format'       => array() !== $view->formats && null === $models,
			// Phase 83: the placement whose other shapes can share the side's design.
			'shape_group'  => $shape,
			// Phase 84 (ADR-146): a model side's models with their print sizes and shapes; null for any other side.
			'models'       => $models,
			// Phase 84: the print size and link the designs of the sides merged into this one had; null for none.
			'merged'       => $merged,
			'small'        => $view->small,
			'scene'        => $view->scene,
			// ADR-122: where the views of a print around the product face, with their names and photos.
			'guides'       => array_map(
				static fn( array $guide ): array => array(
					'x'      => $guide['x'],
					'label'  => self::view_name( $guide['label'] ),
					'figure' => $guide['figure'] > 0 ? $guide['figure'] : ( $figures[ $guide['label'] ] ?? 0 ),
					// Step 57.19: on the drawing, the part of the print the view shows and where the sheet starts.
					'box'    => $guide['box'],
					'seam'   => $guide['seam'],
				),
				$view->guides
			),
			'embroidery'   => null === $pack ? null : array(
				'max'      => $pack['max'],
				'threads'  => $pack['threads'],
				'stitched' => $base->stitched( $view ),
			),
		);
	}

	/**
	 * The images under the guides of a base product's sides (ADR-122): the
	 * provider's drawings of the guides' camera names (step 57.19), else
	 * their thumbnails. Creators may see them like the sides' layers.
	 *
	 * @param BaseProduct $base Base product.
	 * @return array<string, int> Asset id by camera name.
	 * @throws DatabaseException When the provider cannot be read.
	 */
	private function guide_figures( BaseProduct $base ): array {
		$names = array();

		foreach ( $base->views as $view ) {
			foreach ( $view->guides as $guide ) {
				$names[ $guide['label'] ] = true;
			}
		}

		if ( array() === $names || null === $base->id ) {
			return array();
		}

		$provider = $this->bases->provider( (int) $base->id );

		return array_intersect_key( ( $provider['printify_drawings'] ?? array() ) + ( $provider['printify_thumbs'] ?? array() ), $names );
	}

	/**
	 * A provider's camera name as creators read it (ADR-122): the known views
	 * in their language, any other with spaces and a capital.
	 *
	 * @param string $camera Camera name, e.g. `left-side`.
	 */
	public static function view_name( string $camera ): string {
		// A room or a model, numbered (step 57.22): context-1, person-2 and so on.
		if ( 1 === preg_match( '/^(context|person)-([0-9]{1,3})$/', $camera, $match ) ) {
			return 'context' === $match[1]
				/* translators: %d: number of the environment photo, e.g. a poster on a wall. */
				? sprintf( __( 'Environment %d', 'merchboard' ), (int) $match[2] )
				/* translators: %d: number of a photo of the product worn by a model. */
				: sprintf( __( 'Model %d', 'merchboard' ), (int) $match[2] );
		}

		return match ( $camera ) {
			'front'      => __( 'Front', 'merchboard' ),
			'back'       => __( 'Back', 'merchboard' ),
			'left', 'left-side' => __( 'Left side', 'merchboard' ),
			'right', 'right-side' => __( 'Right side', 'merchboard' ),
			default      => ucfirst( str_replace( array( '-', '_' ), ' ', $camera ) ),
		};
	}


	/**
	 * An asset for the designer.
	 *
	 * @param array{id: int, name: string, width: int, height: int, mime: string} $asset Asset record.
	 * @return array{id: int, name: string, width: int, height: int, mime: string}
	 */
	private static function asset_data( array $asset ): array {
		return array(
			'id'     => $asset['id'],
			'name'   => $asset['name'],
			'width'  => $asset['width'],
			'height' => $asset['height'],
			'mime'   => $asset['mime'],
		);
	}

	/**
	 * Runs an endpoint for the current creator while the designer is on.
	 *
	 * @param string                                         $route    Route for the log.
	 * @param callable(Creator): (WP_REST_Response|WP_Error) $callback Endpoint body.
	 */
	private function with_creator( string $route, callable $callback ): WP_REST_Response|WP_Error {
		return $this->run(
			$route,
			function () use ( $callback ): WP_REST_Response|WP_Error {
				if ( ! Settings::designer_enabled() ) {
					return self::error( 'merchboard_designer_disabled', __( 'The product designer is not available.', 'merchboard' ), 404 );
				}

				$creator = $this->require_creator( $this->context );

				return $creator instanceof WP_Error ? $creator : $callback( $creator );
			}
		);
	}

	/**
	 * A refusal as an error with the reason as code.
	 *
	 * @param DesignerException $e Refusal.
	 */
	private static function refused( DesignerException $e ): WP_Error {
		$reason = $e->reason();
		$status = match ( true ) {
			in_array( $reason, array( DesignerException::DESIGN_UNKNOWN, DesignerException::UPLOAD_UNKNOWN, DesignerException::BASE_UNKNOWN ), true ) => 404,
			DesignerException::PREVIEW_QUOTA === $reason => 429,
			default => 400,
		};

		return self::error( 'merchboard_designer_refused', __( 'The product designer refused the change.', 'merchboard' ), $status, array( 'reason' => $reason ) );
	}
}
