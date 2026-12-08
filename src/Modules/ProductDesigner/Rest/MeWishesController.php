<?php
/**
 * The creator's product wishes API.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Rest;

use MerchBoard\Core\Http\RestController;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Wishes\ProductWishes;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/me/designer/wishes` (phase 75, ADR-135), for the creator that
 * CreatorContext resolves (ADR-007), only while the designer is switched on
 * (404 `merchboard_designer_disabled` otherwise):
 *
 * - `GET`: whether a wish can be sent now, the daily limit and the creator's
 *   own wishes with our answer, newest first.
 * - `POST` (multipart `product_type`, `description`, `link`, optional
 *   `file`): a new wish; answers 201 with the state. A refusal is 400
 *   `merchboard_designer_refused` with `data.reason` (`wish_*`, `file_*`).
 */
final class MeWishesController extends RestController {

	private const ROUTE = '/me/designer/wishes';

	/**
	 * Constructor.
	 *
	 * @param CreatorContext $context The current creator.
	 * @param ProductWishes  $wishes  The rules.
	 * @param Logger         $logger  Technical log.
	 */
	public function __construct( private CreatorContext $context, private ProductWishes $wishes, Logger $logger ) {
		parent::__construct( $logger );
	}

	/**
	 * Registers the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'state' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'submit' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(),
				),
			)
		);
	}

	/**
	 * Permission callback: an active creator for the current user.
	 */
	public function permission(): bool|WP_Error {
		$creator = $this->require_creator( $this->context );

		return $creator instanceof WP_Error ? $creator : true;
	}

	/**
	 * `GET /me/designer/wishes`.
	 */
	public function state(): WP_REST_Response|WP_Error {
		return $this->with_creator( fn( Creator $creator ): WP_REST_Response => new WP_REST_Response( $this->wishes->state( $creator->id ), 200 ) );
	}

	/**
	 * `POST /me/designer/wishes`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->with_creator(
			function ( Creator $creator ) use ( $request ): WP_REST_Response|WP_Error {
				$files = $request->get_file_params();

				try {
					$this->wishes->submit(
						$creator->id,
						array(
							'product_type' => $request->get_param( 'product_type' ),
							'description'  => $request->get_param( 'description' ),
							'link'         => $request->get_param( 'link' ),
						),
						is_array( $files['file'] ?? null ) ? $files['file'] : array()
					);
				} catch ( DesignerException $e ) {
					return self::error( 'merchboard_designer_refused', __( 'The product designer refused the change.', 'merchboard' ), DesignerException::WISH_LIMIT === $e->reason() ? 429 : 400, array( 'reason' => $e->reason() ) );
				}

				return new WP_REST_Response( $this->wishes->state( $creator->id ), 201 );
			}
		);
	}

	/**
	 * Runs an endpoint for the current creator while the designer is on.
	 *
	 * @param callable(Creator): (WP_REST_Response|WP_Error) $callback Endpoint body.
	 */
	private function with_creator( callable $callback ): WP_REST_Response|WP_Error {
		return $this->run(
			self::ROUTE,
			function () use ( $callback ): WP_REST_Response|WP_Error {
				if ( ! Settings::designer_enabled() ) {
					return self::error( 'merchboard_designer_disabled', __( 'The product designer is not available.', 'merchboard' ), 404 );
				}

				$creator = $this->require_creator( $this->context );

				return $creator instanceof WP_Error ? $creator : $callback( $creator );
			}
		);
	}
}
