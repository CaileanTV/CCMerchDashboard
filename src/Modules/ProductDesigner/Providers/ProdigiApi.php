<?php
/**
 * The Prodigi API (catalogue and mockups only).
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
 * ADR-084: the only Prodigi calls Merch Dashboard makes, on
 * `https://api.prodigi.com/v5` with the key as `X-API-Key`:
 *
 * - `GET /catalogue/search`, `/catalogue/products`, `/catalogue/categories`,
 *   `/catalogue/products/{id}` and `/catalogue/products/{id}/variants`;
 * - `POST /assets:ingest`, `GET` and `DELETE /assets/{id}`;
 * - `POST /assets` and a `PUT` to the upload URL it gives on Prodigi's own
 *   host: only a one-colour reference of a scene's shape (phase 63);
 * - `POST /assets/{id}/mockups:fromConfig`, `GET` and `DELETE /assets/{id}/mockups/{mockupId}`
 *   (phase 62; `fromProduct` and its saved product still fail at Prodigi,
 *   2026-11-28);
 * - `DELETE /products/{id}`: only what a version before 2.7.0 saved;
 * - `POST /quotes/order`: an estimate of where one SKU would be made for a
 *   customer in Denmark, when the administrator asks (step 79.3, ADR-139);
 * - a download of a file Prodigi returned (https, any host Prodigi names).
 *
 * Never orders, sales channels, billing or account settings: Prodigi
 * produces nothing for us. Every call uses `wp_safe_remote_*` with a 15 s
 * timeout and no redirects; the HTTP function can be replaced in tests. A 429
 * throws RATE_LIMITED; a refused call names the call and Prodigi's own
 * message. Nothing runs while Prodigi is switched off or has no key.
 *
 * Checked against Prodigi on 2026-11-28 (catalogue, assets and
 * `fromConfig`, live and sandbox).
 */
class ProdigiApi {

	public const BASE = 'https://api.prodigi.com/v5';

	private const TIMEOUT = 15;

	// Making a mockup may take longer than other calls; three such calls ended without an answer on live, 2026-12-01 (phase 64).
	private const TIMEOUT_MOCKUP = 30;

	/**
	 * Rows of a page (Prodigi's largest).
	 */
	private const PAGE = 100;

	/**
	 * Most rows read of one list.
	 */
	public const MAX_ROWS = 1000;

	/**
	 * The HTTP call: (method, url, args) → WordPress response or WP_Error.
	 *
	 * @var Closure(string, string, array<string, mixed>): (array<string, mixed>|WP_Error)
	 */
	private Closure $http;

	/**
	 * Whether the last list read stopped at MAX_ROWS (step 79.5, ADR-141).
	 *
	 * @var bool
	 */
	private bool $capped = false;

	/**
	 * Constructor.
	 *
	 * @param ProdigiAccount $account The key.
	 * @param Closure|null   $http    HTTP call (tests); wp_safe_remote_request by default.
	 *
	 * @phpstan-param (Closure(string, string, array<string, mixed>): (array<string, mixed>|WP_Error))|null $http
	 */
	public function __construct( private ProdigiAccount $account, ?Closure $http = null ) {
		$this->http = $http ?? static function ( string $method, string $url, array $args ): array|WP_Error {
			return wp_safe_remote_request( $url, array_merge( $args, array( 'method' => $method ) ) );
		};
	}

	/**
	 * Whether the last list read stopped at the most rows read, so rows may
	 * be missing (step 79.5, ADR-141).
	 */
	public function capped(): bool {
		return $this->capped;
	}

	/**
	 * Whether Prodigi may be used: switched on and a key stored.
	 */
	public function available(): bool {
		return Settings::prodigi_enabled() && $this->account->configured();
	}

	/**
	 * The first page of a search of the catalogue.
	 *
	 * @param string $query Words.
	 * @return list<mixed>
	 * @throws ProdigiException When the call fails.
	 */
	public function search( string $query ): array {
		$answer = $this->call( 'GET', '/catalogue/search?q=' . rawurlencode( $query ) . '&limit=' . self::PAGE );

		return is_array( $answer['data'] ?? null ) ? array_values( $answer['data'] ) : array();
	}

	/**
	 * The catalogue's products in a category and its subcategories.
	 *
	 * @param string $category The category's id (its full slug).
	 * @return list<mixed>
	 * @throws ProdigiException When a call fails.
	 */
	public function products( string $category ): array {
		return $this->paged( '/catalogue/products?category=' . rawurlencode( $category ) );
	}

	/**
	 * Every product of the catalogue (`id`, `name`, `category`), the
	 * catalogue's overview (ADR-102).
	 *
	 * @return list<mixed>
	 * @throws ProdigiException When a call fails.
	 */
	public function all_products(): array {
		return $this->paged( '/catalogue/products' );
	}

	/**
	 * The catalogue's categories (`id`, `name`, `parentId`).
	 *
	 * @return list<mixed>
	 * @throws ProdigiException When a call fails.
	 */
	public function categories(): array {
		return $this->paged( '/catalogue/categories' );
	}

	/**
	 * A catalogue product (`name`, `description`, `attributes`, `shipsTo`,
	 * `manufacturingRegions`).
	 *
	 * @param string $id Catalogue product.
	 * @return array<mixed>
	 * @throws ProdigiException When the call fails.
	 */
	public function product( string $id ): array {
		$answer = $this->call( 'GET', '/catalogue/products/' . self::id( $id ) );

		return is_array( $answer['data'] ?? null ) ? $answer['data'] : array();
	}

	/**
	 * A catalogue product's SKUs (`id`, `sku`, `attributes`,
	 * `attributeOptions`, `sizeLabel`, `printAreas`, `manufacturingRegions`).
	 *
	 * @param string $id Catalogue product.
	 * @return list<mixed>
	 * @throws ProdigiException When a call fails.
	 */
	public function variants( string $id ): array {
		return $this->paged( '/catalogue/products/' . self::id( $id ) . '/variants' );
	}

	/**
	 * Saves a file from a public URL as an asset.
	 *
	 * @param string $url  URL.
	 * @param string $name Name.
	 * @return string The asset's id.
	 * @throws ProdigiException When the call fails.
	 */
	public function ingest_asset( string $url, string $name ): string {
		return self::new_id(
			$this->call(
				'POST',
				'/assets:ingest',
				array(
					'url'  => $url,
					'name' => mb_substr( $name, 0, 200 ),
				)
			)
		);
	}

	/**
	 * Uploads a file the plugin made as an asset (phase 63: the reference of
	 * a scene's shape): `POST /assets` names it and gives an upload URL on
	 * Prodigi's own host, and a `PUT` of the bytes there makes the asset
	 * (`ready` at once, tried 2026-11-28).
	 *
	 * @param string $bytes The file (PNG).
	 * @param string $name  File name.
	 * @return string The asset's id.
	 * @throws ProdigiException When a call fails or the upload URL is not Prodigi's.
	 */
	public function upload_asset( string $bytes, string $name ): string {
		$answer = $this->call(
			'POST',
			'/assets',
			array(
				'filename'  => mb_substr( $name, 0, 200 ),
				'mimeType'  => 'image/png',
				'sizeBytes' => strlen( $bytes ),
			)
		);
		$url    = is_string( $answer['uploadUrl'] ?? null ) ? $answer['uploadUrl'] : '';
		$host   = (string) wp_parse_url( $url, PHP_URL_HOST );

		// The key goes along, so only to Prodigi's own hosts: the upload host it used on 2026-11-28 (live and sandbox), or prodigi.com (review 63: no other azurewebsites.net name).
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || 1 !== preg_match( '/^(?:prodigi-v5-func-live\.azurewebsites\.net|(?:[a-z0-9-]+\.)*prodigi\.com)$/D', $host ) ) {
			self::fail( ProdigiException::INVALID, 'POST /assets' );
		}

		$response = ( $this->http )(
			'PUT',
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'X-API-Key'    => (string) $this->account->key(),
					'Accept'       => 'application/json',
					'Content-Type' => 'application/octet-stream',
				),
				'body'        => $bytes,
			)
		);

		return self::new_id( self::answer( $response, 'PUT /assets/uploads', (string) $this->account->key() ) );
	}

	/**
	 * An asset's status (`pending`, `processing`, `ready`, `failed`).
	 *
	 * @param string $id Asset.
	 * @throws ProdigiException When the call fails.
	 */
	public function asset_status( string $id ): string {
		$answer = $this->call( 'GET', '/assets/' . self::id( $id ) );
		$data   = is_array( $answer['data'] ?? null ) ? $answer['data'] : array();
		$status = is_string( $data['status'] ?? null ) ? $data['status'] : '';
		$width  = is_array( $data['dimensions'] ?? null ) ? (int) ( $data['dimensions']['widthPx'] ?? 0 ) : 0;

		// Until 2026-11 Prodigi's v5 never said `ready` and an asset was done once its dimensions were known; since then it says `ready` at once.
		return 'failed' !== $status && $width > 0 ? 'ready' : $status;
	}

	/**
	 * Deletes an asset.
	 *
	 * @param string $id Asset.
	 * @throws ProdigiException When the call fails.
	 */
	public function delete_asset( string $id ): void {
		$this->call( 'DELETE', '/assets/' . self::id( $id ) );
	}

	/**
	 * Deletes a product an earlier version saved for its mockups (before
	 * 2.7.0); nothing is saved any more.
	 *
	 * @param string $id Saved product.
	 * @throws ProdigiException When the call fails.
	 */
	public function delete_product( string $id ): void {
		$this->call( 'DELETE', '/products/' . self::id( $id ) );
	}

	/**
	 * Starts a mockup of an asset on a catalogue variant's print area
	 * (`mockups:fromConfig`, phase 62). It cannot choose an attribute such as
	 * the colour: Prodigi's own colour is shown (the owner's choice
	 * 2026-11-28).
	 *
	 * @param string $asset      Asset.
	 * @param string $sku        Catalogue variant.
	 * @param string $print_area Print area.
	 * @param string $scene      Prodigi's scene, such as `Angled`; empty for Prodigi's default.
	 * @return string The mockup's id.
	 * @throws ProdigiException When the call fails: NOT_READY while the asset's previews are made (try again shortly), UNAVAILABLE when Prodigi has no mockup of it.
	 */
	public function create_mockup( string $asset, string $sku, string $print_area, string $scene = '' ): string {
		$body = array(
			'catalogueVariantId' => $sku,
			'printArea'          => $print_area,
		);

		if ( '' !== $scene ) {
			$body['scene'] = $scene;
		}

		// The longer wait only in the background job: the creator's preview runs in a REST request (phase 64 review).
		$timeout = wp_is_serving_rest_request() ? self::TIMEOUT : self::TIMEOUT_MOCKUP;

		return self::new_id( $this->call( 'POST', '/assets/' . self::id( $asset ) . '/mockups:fromConfig', $body, $timeout ) );
	}

	/**
	 * Deletes a mockup; it outlives its asset at Prodigi (tried 2026-11-28).
	 *
	 * @param string $asset  Asset.
	 * @param string $mockup Mockup.
	 * @throws ProdigiException When the call fails.
	 */
	public function delete_mockup( string $asset, string $mockup ): void {
		$this->call( 'DELETE', '/assets/' . self::id( $asset ) . '/mockups/' . self::id( $mockup ) );
	}

	/**
	 * A mockup (`status`: pending, processing, completed or failed, `result.url`).
	 *
	 * @param string $asset  Asset.
	 * @param string $mockup Mockup.
	 * @return array<mixed>
	 * @throws ProdigiException When the call fails.
	 */
	public function mockup( string $asset, string $mockup ): array {
		$answer = $this->call( 'GET', '/assets/' . self::id( $asset ) . '/mockups/' . self::id( $mockup ) );

		return is_array( $answer['data'] ?? null ) ? $answer['data'] : array();
	}

	/**
	 * An asset's mockups (`GET /assets/{id}/mockups`, the first page): what a
	 * `fromConfig` that got no answer may have made all the same (the
	 * owner's draft on stg, 2026-12-13, timed out after 15 seconds).
	 *
	 * @param string $asset Asset.
	 * @return list<array{id: string, sku: string, scene: string, status: string}>
	 * @throws ProdigiException When the call fails.
	 */
	public function asset_mockups( string $asset ): array {
		$answer = $this->call( 'GET', '/assets/' . self::id( $asset ) . '/mockups?limit=' . self::PAGE );
		$found  = array();

		foreach ( is_array( $answer['data'] ?? null ) ? $answer['data'] : array() as $row ) {
			if ( is_array( $row ) && is_scalar( $row['id'] ?? null ) && '' !== (string) $row['id'] ) {
				$found[] = array(
					'id'     => self::id( (string) $row['id'] ),
					'sku'    => is_string( $row['catalogueVariantId'] ?? null ) ? $row['catalogueVariantId'] : '',
					'scene'  => is_string( $row['scene'] ?? null ) ? $row['scene'] : '',
					'status' => is_string( $row['status'] ?? null ) ? $row['status'] : '',
				);
			}
		}

		return $found;
	}

	/**
	 * Where Prodigi would make one SKU for an address (step 79.3, ADR-139):
	 * `POST /quotes/order`, an estimate without an order. The parcels'
	 * `fulfillmentLocation` (`countryCode`, `labCode`), once each.
	 *
	 * @param string                $sku        Catalogue variant.
	 * @param string                $print_area Print area ('' for Prodigi's default).
	 * @param array<string, string> $address   `line1`, `townOrCity`, `postalOrZipCode`, `countryCode`.
	 * @return list<array{country: string, lab: string}>
	 * @throws ProdigiException When the call fails.
	 */
	public function fulfillment( string $sku, string $print_area, array $address ): array {
		$item = array(
			'catalogueVariantId' => $sku,
			'quantity'           => 1,
		);

		if ( '' !== $print_area ) {
			$item['assets'] = array( array( 'printArea' => $print_area ) );
		}

		$answer = $this->call(
			'POST',
			'/quotes/order',
			array(
				'items'           => array( $item ),
				'shippingAddress' => $address,
			)
		);
		$places = array();

		foreach ( is_array( $answer['data']['shipments'] ?? null ) ? $answer['data']['shipments'] : array() as $shipment ) {
			$location = is_array( $shipment ) && is_array( $shipment['fulfillmentLocation'] ?? null ) ? $shipment['fulfillmentLocation'] : array();
			$place    = array(
				'country' => is_string( $location['countryCode'] ?? null ) ? $location['countryCode'] : '',
				'lab'     => is_string( $location['labCode'] ?? null ) ? $location['labCode'] : '',
			);

			if ( '' !== $place['country'] . $place['lab'] && ! in_array( $place, $places, true ) ) {
				$places[] = $place;
			}
		}

		return $places;
	}

	/**
	 * A file Prodigi returned: https only, at most the designer's file size.
	 *
	 * @param string $url URL from a Prodigi answer.
	 * @return string Bytes.
	 * @throws ProdigiException When it cannot be downloaded.
	 */
	public function download( string $url ): string {
		$this->require_available();

		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! is_string( wp_parse_url( $url, PHP_URL_HOST ) ) ) {
			self::fail( ProdigiException::INVALID );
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

		// A mockup is `completed` 5–26 s before its image exists (BlobNotFound 404, tried 2026-11-28): not there yet.
		if ( ! $response instanceof WP_Error && 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
			self::fail( ProdigiException::NOT_READY );
		}

		if ( $response instanceof WP_Error ) {
			self::unreachable( $response, 'GET mockup image', (string) $this->account->key() );
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			self::fail( ProdigiException::FAILED );
		}

		$body = wp_remote_retrieve_body( $response );

		if ( '' === $body || strlen( $body ) >= DesignerFiles::MAX_BYTES ) {
			self::fail( ProdigiException::INVALID );
		}

		return $body;
	}

	/**
	 * Every row of a list, page by page.
	 *
	 * @param string $path Path, with or without a query.
	 * @return list<mixed>
	 * @throws ProdigiException When a call fails.
	 */
	private function paged( string $path ): array {
		$join   = str_contains( $path, '?' ) ? '&' : '?';
		$rows   = array();
		$capped = true;

		for ( $offset = 0; $offset < self::MAX_ROWS; $offset += self::PAGE ) {
			$answer = $this->call( 'GET', $path . $join . 'limit=' . self::PAGE . '&offset=' . $offset );
			$page   = is_array( $answer['data'] ?? null ) ? array_values( $answer['data'] ) : array();
			$rows   = array_merge( $rows, $page );

			// Without a total, the docs say to stop at an empty page; a short one is the last too.
			if ( count( $page ) < self::PAGE ) {
				$capped = false;
				break;
			}
		}

		$this->capped = $capped;

		return $rows;
	}

	/**
	 * Calls the API and returns its JSON object.
	 *
	 * @param string                    $method  Method.
	 * @param string                    $path    Path (one of the approved endpoints).
	 * @param array<string, mixed>|null $body    JSON body.
	 * @param int                       $timeout Seconds to wait for the answer.
	 * @return array<mixed>
	 * @throws ProdigiException When the call fails.
	 */
	private function call( string $method, string $path, ?array $body = null, int $timeout = self::TIMEOUT ): array {
		$this->require_available();

		$args = array(
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'X-API-Key' => (string) $this->account->key(),
				'Accept'    => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}

		return self::answer( ( $this->http )( $method, self::BASE . $path, $args ), $method . ' ' . (string) strtok( $path, '?' ), (string) $this->account->key() );
	}

	/**
	 * A response's JSON object, or the failure it names.
	 *
	 * @param array<string, mixed>|WP_Error $response The response.
	 * @param string                        $call     The call, for the log.
	 * @param string                        $key      The key, kept out of the log.
	 * @return array<mixed>
	 * @throws ProdigiException When the call failed.
	 */
	private static function answer( array|WP_Error $response, string $call, string $key ): array {
		if ( $response instanceof WP_Error ) {
			self::unreachable( $response, $call, $key );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		$detail  = self::detail( $status, $decoded );

		if ( 429 === $status ) {
			$wait = wp_remote_retrieve_header( $response, 'retry-after' );

			throw new ProdigiException( ProdigiException::RATE_LIMITED, is_numeric( $wait ) ? max( 1, (int) $wait ) : 60, $call, $detail );
		}

		if ( 401 === $status || 403 === $status ) {
			self::fail( ProdigiException::UNAUTHORIZED, $call, $detail );
		}

		if ( 404 === $status ) {
			self::fail( ProdigiException::NOT_FOUND, $call, $detail );
		}

		// `asset_not_ready` while an asset's previews are made, `mockup_unavailable` when there is no mockup of it (Prodigi's spec, 2026-11-28); by Prodigi's own type, so another 409 or 422 stays a failure.
		$type = is_array( $decoded ) && is_string( $decoded['type'] ?? null ) ? $decoded['type'] : '';

		if ( 409 === $status && 'asset_not_ready' === $type ) {
			self::fail( ProdigiException::NOT_READY, $call, $detail );
		}

		if ( 422 === $status && 'mockup_unavailable' === $type ) {
			self::fail( ProdigiException::UNAVAILABLE, $call, $detail );
		}

		// Step 78.4: a mockup of a variant, print area or scene Prodigi refuses outright is no mockup either; the creator's image stays.
		if ( 400 === $status && str_ends_with( $call, '/mockups:fromConfig' ) ) {
			self::fail( ProdigiException::UNAVAILABLE, $call, $detail );
		}

		// Step 79.4: the status goes with it, so a 5xx can be asked again (ProdigiException::retryable()).
		if ( $status < 200 || $status > 299 ) {
			throw new ProdigiException( ProdigiException::FAILED, 0, $call, $detail, false, $status );
		}

		// A delete answers without a body.
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * The id of what a call created.
	 *
	 * @param array<mixed> $answer Answer.
	 * @throws ProdigiException When it has none.
	 */
	private static function new_id( array $answer ): string {
		$id = is_array( $answer['data'] ?? null ) && is_scalar( $answer['data']['id'] ?? null ) ? (string) $answer['data']['id'] : '';

		return self::id( $id );
	}

	/**
	 * The status and Prodigi's own message of a call, shortened and as plain text.
	 *
	 * @param int   $status  HTTP status.
	 * @param mixed $decoded Decoded answer.
	 */
	private static function detail( int $status, mixed $decoded ): string {
		$message = is_array( $decoded ) && is_string( $decoded['message'] ?? null ) ? $decoded['message'] : '';

		return mb_substr( trim( 'HTTP ' . $status . ' ' . sanitize_text_field( $message ) ), 0, 300 );
	}

	/**
	 * Refuses while Prodigi is switched off or has no key.
	 *
	 * @throws ProdigiException When it is not available.
	 */
	private function require_available(): void {
		if ( ! $this->available() ) {
			self::fail( ProdigiException::NOT_CONFIGURED );
		}
	}

	/**
	 * An id for a path, as Prodigi's own pattern has it.
	 *
	 * @param string $id Id.
	 * @throws ProdigiException When it is not an id.
	 */
	private static function id( string $id ): string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9~_-]{1,120}$/', $id ) ) {
			self::fail( ProdigiException::INVALID );
		}

		return $id;
	}

	/**
	 * Fails with a reason.
	 *
	 * @param string $reason ProdigiException reason.
	 * @param string $call   The call.
	 * @param string $detail Prodigi's message.
	 * @throws ProdigiException Always.
	 */
	private static function fail( string $reason, string $call = '', string $detail = '' ): never {
		throw new ProdigiException( $reason, 0, $call, $detail );
	}

	/**
	 * Fails a call that got no answer at all (a timeout or a dropped
	 * connection): FAILED, marked as worth trying again, with WordPress' own
	 * message as plain text so the log shows the cause (phase 64; before, the
	 * detail was empty).
	 *
	 * @param WP_Error $error The transport error.
	 * @param string   $call  The call.
	 * @param string   $key   The key, never let into the log.
	 * @throws ProdigiException Always.
	 */
	private static function unreachable( WP_Error $error, string $call, string $key ): never {
		$detail = sanitize_text_field( $error->get_error_code() . ': ' . $error->get_error_message() );

		if ( '' !== $key ) {
			$detail = str_replace( $key, '[redacted]', $detail );
		}

		throw new ProdigiException( ProdigiException::FAILED, 0, $call, mb_substr( $detail, 0, 300 ), true );
	}
}
