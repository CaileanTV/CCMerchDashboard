<?php
/**
 * A transparent print file of a size for a provider's photos of a blank
 * product (phase 65).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /merchboard/v1/designer-blank/{width}x{height}?expires=…&signature=…`
 * sends a fully transparent PNG of that size: what Printful's mockup
 * generator v2 fetches to photograph a blank product (it refuses a file whose
 * shape is off the print area's by more than 2 %). The PNG is made on the
 * fly and holds nothing, but the URL is signed (its own HMAC domain, an hour)
 * so the route cannot be used to make the server draw images for anyone.
 */
final class BlankPrintFiles {

	public const ROUTE = '/designer-blank/(?P<width>[1-9][0-9]{0,4})x(?P<height>[1-9][0-9]{0,4})';

	private const MATCHED = '/merchboard/v1' . self::ROUTE;

	public const TTL = 3600;

	/**
	 * Registers the route and the raw output.
	 */
	public function register_routes(): void {
		register_rest_route(
			'merchboard/v1',
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'serve' ),
				// Public by design: the signature is the authorization, as for print files (ADR-081 pkt. 4).
				'permission_callback' => '__return_true',
				'args'                => array(),
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'send' ), 10, 2 );
	}

	/**
	 * A signed URL of a transparent PNG, valid for an hour.
	 *
	 * @param int      $width  Width in pixels.
	 * @param int      $height Height in pixels.
	 * @param int|null $now    Now (tests).
	 */
	public static function url( int $width, int $height, ?int $now = null ): string {
		$expires = ( $now ?? time() ) + self::TTL;

		return add_query_arg(
			array(
				'expires'   => $expires,
				'signature' => self::signature( $width, $height, $expires ),
			),
			rest_url( 'merchboard/v1/designer-blank/' . $width . 'x' . $height )
		);
	}

	/**
	 * The PNG, or 404.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function serve( WP_REST_Request $request ): WP_REST_Response {
		$width     = (int) $request->get_param( 'width' );
		$height    = (int) $request->get_param( 'height' );
		$expires   = $request->get_param( 'expires' );
		$signature = $request->get_param( 'signature' );
		$png       = is_numeric( $expires ) && is_string( $signature ) && (int) $expires >= time() && hash_equals( self::signature( $width, $height, (int) $expires ), $signature ) ? ProdigiMasks::reference( $width, $height, true ) : null;

		if ( null === $png ) {
			return new WP_REST_Response( array( 'code' => 'merchboard_not_found' ), 404 );
		}

		$response = new WP_REST_Response( $png, 200 );
		$response->set_headers(
			array(
				'Content-Type'           => 'image/png',
				'Cache-Control'          => 'private, no-store',
				'X-Content-Type-Options' => 'nosniff',
			)
		);

		return $response;
	}

	/**
	 * `rest_pre_serve_request`: sends the PNG as the image itself.
	 *
	 * @param mixed $served Whether it was already served.
	 * @param mixed $result The response.
	 */
	public function send( mixed $served, mixed $result ): bool {
		$served = (bool) $served;

		if ( $served || ! $result instanceof WP_REST_Response || 200 !== $result->get_status() || self::MATCHED !== $result->get_matched_route() || 'image/png' !== ( $result->get_headers()['Content-Type'] ?? null ) ) {
			return $served;
		}

		$body = $result->get_data();

		if ( ! is_string( $body ) ) {
			return $served;
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A transparent PNG the server made, sent as an image with nosniff.

		return true;
	}

	/**
	 * The HMAC of a URL: its own domain, so no other signature fits.
	 *
	 * @param int $width   Width.
	 * @param int $height  Height.
	 * @param int $expires Expiry.
	 */
	private static function signature( int $width, int $height, int $expires ): string {
		return hash_hmac( 'sha256', 'merchboard-designer-blank-v1|' . $width . '|' . $height . '|' . $expires, hash( 'sha256', 'merchboard-designer-blank|' . wp_salt( 'auth' ), true ) );
	}
}
