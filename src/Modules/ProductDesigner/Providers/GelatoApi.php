<?php
/**
 * The Gelato API (templates and template products only).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use Closure;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-082 pkt. 1 and 5: the Gelato calls Merch Dashboard makes, with the
 * key as `X-API-KEY`:
 *
 * - on `https://ecommerce.gelatoapis.com`: `GET /v1/templates/{templateId}`,
 *   `POST /v1/stores/{storeId}/products:create-from-template` and
 *   `GET /v1/stores/{storeId}/products/{productId}`;
 * - on `https://product.gelatoapis.com`: `GET /v3/products/{productUid}`,
 *   the finished size of a catalog product (the bleed, ADR-115 pkt. 8),
 *   kept 30 days per product; a failure is not kept;
 * - a download of a file Gelato returned (https, any host Gelato names);
 * - on `https://order.gelatoapis.com` (ADR-128): `POST /v4/orders` with
 *   `orderType: draft` only, `GET /v4/orders/{orderId}` and
 *   `DELETE /v4/orders/{orderId}` of a draft. A draft is never confirmed:
 *   there is no call that turns it into an order. It always ships to
 *   CCMerch's own address, and it is deleted only after Gelato confirms it
 *   is still a draft.
 *
 * The template names the products (`productUid`), variants and image
 * placeholders. Every call uses `wp_safe_remote_*` with a 15 s timeout and
 * no redirects; the HTTP function can be replaced in tests. A 429 throws
 * RATE_LIMITED; a refused call names the call and Gelato's own message.
 * Nothing runs while Gelato is switched off or has no key and store.
 */
class GelatoApi {

	public const BASE = 'https://ecommerce.gelatoapis.com';

	public const PRODUCTS = 'https://product.gelatoapis.com';

	public const ORDERS = 'https://order.gelatoapis.com';

	/**
	 * The only order type Merch Dashboard sends (ADR-128).
	 */
	public const DRAFT = 'draft';

	/**
	 * Where every draft ships (the project owner's rule, ADR-128): CCMerch
	 * itself, never a customer. A draft is never produced.
	 *
	 * @var array<string, string>
	 */
	public const DRAFT_ADDRESS = array(
		'companyName'  => 'CCMerch',
		'firstName'    => 'CCMerch',
		'lastName'     => 'CCMerch',
		'addressLine1' => 'Himmerlandsgade 22',
		'addressLine2' => '2. TV',
		'city'         => 'Aalborg',
		'postCode'     => '9000',
		'country'      => 'DK',
		'email'        => 'info@ccmerch.dk',
		'phone'        => '+4529274706',
	);

	/**
	 * The prefix of a product's kept finished size.
	 */
	private const DIMENSIONS = 'merchboard_gelato_dim_';

	private const TIMEOUT = 15;

	/**
	 * The HTTP call: (method, url, args) → WordPress response or WP_Error.
	 *
	 * @var Closure(string, string, array<string, mixed>): (array<string, mixed>|WP_Error)
	 */
	private Closure $http;

	/**
	 * Constructor.
	 *
	 * @param GelatoAccount $account Key and store.
	 * @param Closure|null  $http    HTTP call (tests); wp_safe_remote_request by default.
	 *
	 * @phpstan-param (Closure(string, string, array<string, mixed>): (array<string, mixed>|WP_Error))|null $http
	 */
	public function __construct( private GelatoAccount $account, ?Closure $http = null ) {
		$this->http = $http ?? static function ( string $method, string $url, array $args ): array|WP_Error {
			return wp_safe_remote_request( $url, array_merge( $args, array( 'method' => $method ) ) );
		};
	}

	/**
	 * Whether Gelato may be used: switched on, a key and a store stored.
	 */
	public function available(): bool {
		return Settings::gelato_enabled() && $this->account->configured();
	}

	/**
	 * A template made in the Gelato dashboard (`variants` with
	 * `variantOptions` and `imagePlaceholders`).
	 *
	 * @param string $id Template id.
	 * @return array<string, mixed>
	 * @throws GelatoException When the call fails.
	 */
	public function template( string $id ): array {
		return $this->call( 'GET', '/v1/templates/' . self::id( $id ) );
	}

	/**
	 * Creates a product in the store from a template (mockups follow in the background).
	 *
	 * @param array<string, mixed> $body `templateId`, `title`, `description`, `variants`.
	 * @return array<string, mixed>
	 * @throws GelatoException When the call fails.
	 */
	public function create_from_template( array $body ): array {
		return $this->call( 'POST', '/v1/stores/' . (string) $this->account->store() . '/products:create-from-template', $body );
	}

	/**
	 * A product of the store (`status`, `previewUrl`, `productImages`, `variants`).
	 *
	 * @param string $id Product id.
	 * @return array<string, mixed>
	 * @throws GelatoException When the call fails.
	 */
	public function product( string $id ): array {
		return $this->call( 'GET', '/v1/stores/' . (string) $this->account->store() . '/products/' . self::id( $id ) );
	}

	/**
	 * Creates a draft order (ADR-128): one item per entry, each with its
	 * files. The body is built here: the order type is always `draft`, the
	 * address always CCMerch's own. Gelato draws the items' stitched previews
	 * in the background.
	 *
	 * @param string                                                                               $reference Our reference (letters, digits, `-`).
	 * @param list<array{ref: string, uid: string, files: list<array{type: string, url: string}>}> $items     Items.
	 * @return array<string, mixed> The order (`id`, `items`).
	 * @throws GelatoException When the call fails or Gelato did not keep it as a draft.
	 */
	public function create_draft( string $reference, array $items ): array {
		$lines = array();

		foreach ( $items as $item ) {
			$files = array();

			foreach ( $item['files'] as $file ) {
				if ( 1 !== preg_match( '/^[a-z0-9-]{1,60}$/', $file['type'] ) || 'https' !== wp_parse_url( $file['url'], PHP_URL_SCHEME ) ) {
					self::fail( GelatoException::INVALID );
				}

				$files[] = array(
					'type' => $file['type'],
					'url'  => $file['url'],
				);
			}

			if ( array() === $files || 1 !== preg_match( '/^[A-Za-z0-9_.-]{5,200}$/', $item['uid'] ) ) {
				self::fail( GelatoException::INVALID );
			}

			$lines[] = array(
				'itemReferenceId' => self::id( $item['ref'] ),
				'productUid'      => $item['uid'],
				'quantity'        => 1,
				'files'           => $files,
			);
		}

		if ( array() === $lines ) {
			self::fail( GelatoException::INVALID );
		}

		$answer = $this->call(
			'POST',
			'/v4/orders',
			array(
				'orderType'           => self::DRAFT,
				'orderReferenceId'    => self::id( $reference ),
				'customerReferenceId' => 'merchboard',
				'currency'            => 'DKK',
				'items'               => $lines,
				'shippingAddress'     => self::DRAFT_ADDRESS,
			),
			self::ORDERS
		);

		if ( self::DRAFT !== ( $answer['orderType'] ?? null ) || ! is_string( $answer['id'] ?? null ) ) {
			self::fail( GelatoException::FAILED, 'POST order.gelatoapis.com/v4/orders', 'not kept as a draft' );
		}

		return $answer;
	}

	/**
	 * An order (`orderType`, `fulfillmentStatus`, `items` with `previews`).
	 *
	 * @param string $id Order id.
	 * @return array<string, mixed>
	 * @throws GelatoException When the call fails.
	 */
	public function order( string $id ): array {
		return $this->call( 'GET', '/v4/orders/' . self::id( $id ), null, self::ORDERS );
	}

	/**
	 * Deletes a draft. It reads the order first and deletes it only while
	 * Gelato still has it as a draft; one already gone counts as deleted.
	 *
	 * @param string $id Order id.
	 * @throws GelatoException When the call fails or the order is not a draft.
	 */
	public function delete_draft( string $id ): void {
		try {
			$order = $this->order( $id );
		} catch ( GelatoException $e ) {
			if ( GelatoException::NOT_FOUND === $e->reason() ) {
				return;
			}

			throw $e;
		}

		if ( self::DRAFT !== ( $order['orderType'] ?? null ) || self::DRAFT !== ( $order['fulfillmentStatus'] ?? null ) ) {
			self::fail( GelatoException::INVALID, 'DELETE order.gelatoapis.com/v4/orders', 'not a draft' );
		}

		$this->call( 'DELETE', '/v4/orders/' . self::id( $id ), null, self::ORDERS );
	}

	/**
	 * A catalog product's finished size in mm, [width, height] (`dimensions`
	 * Width and Height in mm), or null when Gelato names none. Kept 30 days,
	 * also "none"; a failed call is not kept.
	 *
	 * @param string $uid The product's `productUid`.
	 * @return array{0: float, 1: float}|null
	 * @throws GelatoException When the call fails.
	 */
	public function dimensions( string $uid ): ?array {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_.-]{5,200}$/', $uid ) ) {
			return null;
		}

		$key  = self::DIMENSIONS . md5( $uid );
		$kept = get_transient( $key );

		if ( is_array( $kept ) ) {
			return 2 === count( $kept ) ? array( (float) $kept[0], (float) $kept[1] ) : null;
		}

		$answer = $this->call( 'GET', '/v3/products/' . rawurlencode( $uid ), null, self::PRODUCTS );
		$found  = is_array( $answer['dimensions'] ?? null ) ? $answer['dimensions'] : array();
		$size   = array();

		foreach ( array( 'Width', 'Height' ) as $axis ) {
			$entry = is_array( $found[ $axis ] ?? null ) ? $found[ $axis ] : array();
			$value = is_numeric( $entry['value'] ?? null ) ? (float) $entry['value'] : 0.0;

			if ( $value <= 0 || 'mm' !== strtolower( is_string( $entry['measureUnit'] ?? null ) ? $entry['measureUnit'] : '' ) ) {
				$size = array();
				break;
			}

			$size[] = $value;
		}

		set_transient( $key, $size, 30 * DAY_IN_SECONDS );

		return 2 === count( $size ) ? array( $size[0], $size[1] ) : null;
	}

	/**
	 * A file Gelato returned: https only, at most the designer's file size.
	 *
	 * @param string $url URL from a Gelato answer.
	 * @return string Bytes.
	 * @throws GelatoException When it cannot be downloaded.
	 */
	public function download( string $url ): string {
		$this->require_available();

		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! is_string( wp_parse_url( $url, PHP_URL_HOST ) ) ) {
			self::fail( GelatoException::INVALID );
		}

		$response = ( $this->http )(
			'GET',
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => DesignerFiles::MAX_BYTES,
			)
		);

		if ( $response instanceof WP_Error || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			self::fail( GelatoException::FAILED );
		}

		$body = wp_remote_retrieve_body( $response );

		if ( '' === $body || strlen( $body ) >= DesignerFiles::MAX_BYTES ) {
			self::fail( GelatoException::INVALID );
		}

		return $body;
	}

	/**
	 * Calls the API and returns its JSON object.
	 *
	 * @param string                    $method Method.
	 * @param string                    $path   Path.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @param string                    $base   The API's address.
	 * @return array<string, mixed>
	 * @throws GelatoException When the call fails.
	 */
	private function call( string $method, string $path, ?array $body = null, string $base = self::BASE ): array {
		$this->require_available();

		$args = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'headers'     => array(
				'X-API-KEY' => (string) $this->account->key(),
				'Accept'    => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}

		$response = ( $this->http )( $method, $base . $path, $args );
		$call     = $method . ' ' . (string) wp_parse_url( $base, PHP_URL_HOST ) . $path;

		if ( $response instanceof WP_Error ) {
			self::fail( GelatoException::FAILED, $call );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$detail  = self::detail( $status, $decoded );

		if ( 429 === $status ) {
			$wait = wp_remote_retrieve_header( $response, 'retry-after' );

			throw new GelatoException( GelatoException::RATE_LIMITED, is_numeric( $wait ) ? max( 1, (int) $wait ) : 60, $call, $detail );
		}

		if ( 401 === $status || 403 === $status ) {
			self::fail( GelatoException::UNAUTHORIZED, $call, $detail );
		}

		if ( 404 === $status ) {
			self::fail( GelatoException::NOT_FOUND, $call, $detail );
		}

		if ( $status < 200 || $status > 299 || ! is_array( $decoded ) ) {
			self::fail( GelatoException::FAILED, $call, $detail );
		}

		return $decoded;
	}

	/**
	 * The status and Gelato's own message of a call (`message`), shortened
	 * and as plain text.
	 *
	 * @param int   $status  HTTP status.
	 * @param mixed $decoded Decoded answer.
	 */
	private static function detail( int $status, mixed $decoded ): string {
		$message = is_array( $decoded ) && is_string( $decoded['message'] ?? null ) ? $decoded['message'] : '';

		return mb_substr( trim( 'HTTP ' . $status . ' ' . sanitize_text_field( $message ) ), 0, 300 );
	}

	/**
	 * Refuses while Gelato is switched off or has no key and store.
	 *
	 * @throws GelatoException When it is not available.
	 */
	private function require_available(): void {
		if ( ! $this->available() ) {
			self::fail( GelatoException::NOT_CONFIGURED );
		}
	}

	/**
	 * An id for a path: letters, digits and `-`.
	 *
	 * @param string $id Id.
	 * @throws GelatoException When it is not an id.
	 */
	private static function id( string $id ): string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9-]{1,100}$/', $id ) ) {
			self::fail( GelatoException::INVALID );
		}

		return $id;
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason GelatoException reason.
	 * @param string $call   The call.
	 * @param string $detail Gelato's message.
	 * @throws GelatoException Always.
	 */
	private static function fail( string $reason, string $call = '', string $detail = '' ): never {
		throw new GelatoException( $reason, 0, $call, $detail );
	}
}
