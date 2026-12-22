<?php
/**
 * The Podbase API (the catalog only).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use Closure;
use MerchBoard\Core\Settings\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-147: the only Podbase call Merch Dashboard makes is
 * `GET https://open-api.podbase.com/catalog` with the key in the header
 * `x-api-key`. Never orders or webhooks: the Lumise addon sends orders.
 *
 * The catalog is products with variants (`PBV-…`, the model's name and
 * whether it is in stock); it has no print areas, prices or pictures. It is
 * cached for an hour, so an import and the admin's lists make one call.
 * Podbase allows 100 calls a minute; a 429 throws RATE_LIMITED and nothing
 * is tried again on its own. Every call uses `wp_safe_remote_*` with no
 * redirects; the HTTP function can be replaced in tests. Nothing runs while
 * Podbase is switched off or has no key.
 */
class PodbaseApi {

	public const BASE = 'https://open-api.podbase.com';

	/**
	 * The cached catalog (a transient).
	 */
	public const CACHE = 'merchboard_podbase_catalog';

	/**
	 * How long the catalog is cached.
	 */
	public const CACHE_SECONDS = 3600;

	/**
	 * A variant's id, e.g. `PBV-4EY-2LR-225P`.
	 */
	public const VARIANT = '/^PBV-[A-Z0-9]{2,10}(?:-[A-Z0-9]{2,10}){1,4}$/D';

	/**
	 * A product's id (not documented: letters, digits, `-` and `_`).
	 */
	public const PRODUCT = '/^[A-Za-z0-9_-]{1,64}$/D';

	private const TIMEOUT = 30;

	/**
	 * The largest answer read (481 variants are some 50 kB).
	 */
	private const MAX_ANSWER = 8388608;

	/**
	 * The most products and variants kept.
	 */
	private const MAX_PRODUCTS = 500;

	private const MAX_VARIANTS = 1000;

	private const USER_AGENT = 'MerchDashboard';

	/**
	 * The HTTP call: (method, url, args) → WordPress response or WP_Error.
	 *
	 * @var Closure(string, string, array<string, mixed>): (array<string, mixed>|WP_Error)
	 */
	private Closure $http;

	/**
	 * Constructor.
	 *
	 * @param PodbaseAccount $account The key.
	 * @param Closure|null   $http    HTTP call (tests); wp_safe_remote_request by default.
	 *
	 * @phpstan-param (Closure(string, string, array<string, mixed>): (array<string, mixed>|WP_Error))|null $http
	 */
	public function __construct( private PodbaseAccount $account, ?Closure $http = null ) {
		$this->http = $http ?? static function ( string $method, string $url, array $args ): array|WP_Error {
			return wp_safe_remote_request( $url, array_merge( $args, array( 'method' => $method ) ) );
		};
	}

	/**
	 * Whether Podbase may be used: switched on and a key stored.
	 */
	public function available(): bool {
		return Settings::podbase_enabled() && $this->account->configured();
	}

	/**
	 * The catalog: products with their variants, in Podbase's order. Variants
	 * without a valid id and products without variants are left out.
	 *
	 * @param bool $fresh Ask Podbase even when a cached copy exists ("Test the connection").
	 * @return list<array{id: string, title: string, variants: list<array{id: string, name: string, in_stock: bool}>}>
	 * @throws PodbaseException When the call fails.
	 */
	public function catalog( bool $fresh = false ): array {
		if ( ! $this->available() ) {
			self::fail( PodbaseException::NOT_CONFIGURED );
		}

		$cached = $fresh ? false : get_transient( self::CACHE );

		if ( is_array( $cached ) ) {
			return self::products( $cached );
		}

		$products = self::products( $this->call( '/catalog' ) );

		if ( array() === $products ) {
			self::fail( PodbaseException::INVALID, 'GET /catalog', 'no products' );
		}

		set_transient( self::CACHE, $products, self::CACHE_SECONDS );

		return $products;
	}

	/**
	 * Forgets the cached catalog (a new import asks Podbase again).
	 */
	public static function forget(): void {
		delete_transient( self::CACHE );
	}

	/**
	 * The products of an answer, checked: `[{ id, title, variants: [{ id,
	 * name, inStock }] }]`, also inside `data` or `products`.
	 *
	 * @param array<mixed> $answer The decoded answer, or the cached list.
	 * @return list<array{id: string, title: string, variants: list<array{id: string, name: string, in_stock: bool}>}>
	 */
	public static function products( array $answer ): array {
		$list = array_is_list( $answer ) ? $answer : ( $answer['data'] ?? $answer['products'] ?? array() );
		$out  = array();
		$seen = array();
		$kept = 0;

		foreach ( is_array( $list ) ? array_slice( $list, 0, self::MAX_PRODUCTS ) : array() as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$id    = is_int( $product['id'] ?? null ) ? (string) $product['id'] : ( is_string( $product['id'] ?? null ) ? trim( $product['id'] ) : '' );
			$title = is_string( $product['title'] ?? null ) ? self::text( $product['title'] ) : '';

			if ( 1 !== preg_match( self::PRODUCT, $id ) || '' === $title ) {
				continue;
			}

			$variants = array();

			foreach ( is_array( $product['variants'] ?? null ) ? $product['variants'] : array() as $variant ) {
				if ( ! is_array( $variant ) || $kept >= self::MAX_VARIANTS ) {
					continue;
				}

				$vid  = is_string( $variant['id'] ?? null ) ? strtoupper( trim( $variant['id'] ) ) : '';
				$name = is_string( $variant['name'] ?? null ) ? self::text( $variant['name'] ) : '';

				if ( 1 !== preg_match( self::VARIANT, $vid ) || '' === $name || isset( $seen[ $vid ] ) ) {
					continue;
				}

				$seen[ $vid ] = true;
				++$kept;
				$variants[] = array(
					'id'       => $vid,
					'name'     => $name,
					// A cached list keeps in_stock; Podbase says inStock.
					'in_stock' => false !== ( $variant['inStock'] ?? $variant['in_stock'] ?? true ),
				);
			}

			if ( array() !== $variants ) {
				$out[] = array(
					'id'       => $id,
					'title'    => $title,
					'variants' => $variants,
				);
			}
		}

		return $out;
	}

	/**
	 * A name as one line of plain text of at most 120 characters.
	 *
	 * @param string $value Value.
	 */
	private static function text( string $value ): string {
		return mb_substr( trim( sanitize_text_field( $value ) ), 0, 120 );
	}

	/**
	 * A GET of the API, decoded.
	 *
	 * @param string $path Path.
	 * @return array<mixed>
	 * @throws PodbaseException When it fails.
	 */
	private function call( string $path ): array {
		$args = array(
			'timeout'             => self::TIMEOUT,
			'redirection'         => 0,
			'user-agent'          => self::USER_AGENT,
			'limit_response_size' => self::MAX_ANSWER,
			'headers'             => array(
				'x-api-key' => (string) $this->account->key(),
				'Accept'    => 'application/json',
			),
		);

		$response = ( $this->http )( 'GET', self::BASE . $path, $args );
		$call     = 'GET ' . $path;

		if ( $response instanceof WP_Error ) {
			self::fail( PodbaseException::FAILED, $call );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$detail  = self::detail( $status, $decoded );

		if ( 429 === $status ) {
			$wait = wp_remote_retrieve_header( $response, 'retry-after' );

			throw new PodbaseException( PodbaseException::RATE_LIMITED, is_numeric( $wait ) ? max( 1, (int) $wait ) : 60, $call, $detail );
		}

		if ( 401 === $status || 403 === $status ) {
			self::fail( PodbaseException::UNAUTHORIZED, $call, $detail );
		}

		if ( $status < 200 || $status > 299 || ! is_array( $decoded ) ) {
			self::fail( PodbaseException::FAILED, $call, $detail );
		}

		return $decoded;
	}

	/**
	 * The status and Podbase's own message of a call, shortened and as plain text.
	 *
	 * @param int   $status  HTTP status.
	 * @param mixed $decoded Decoded answer.
	 */
	private static function detail( int $status, mixed $decoded ): string {
		$message = '';

		if ( is_array( $decoded ) ) {
			$message = is_string( $decoded['message'] ?? null ) ? $decoded['message'] : ( is_string( $decoded['error'] ?? null ) ? $decoded['error'] : '' );
		}

		return mb_substr( trim( 'HTTP ' . $status . ' ' . sanitize_text_field( $message ) ), 0, 300 );
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason PodbaseException reason.
	 * @param string $call   The call.
	 * @param string $detail Podbase's message.
	 * @throws PodbaseException Always.
	 */
	private static function fail( string $reason, string $call = '', string $detail = '' ): never {
		throw new PodbaseException( $reason, 0, $call, $detail );
	}
}
