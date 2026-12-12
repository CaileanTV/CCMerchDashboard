<?php
/**
 * Where Prodigi would make a base product for a customer in Denmark.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;

defined( 'ABSPATH' ) || exit;

/**
 * Step 79.3 (ADR-139): Prodigi chooses where an order is made. When the
 * administrator asks, one SKU per production location of the base product
 * is quoted for an address in Denmark (`POST /quotes/order`, an estimate:
 * no order is made), and the parcels' `fulfillmentLocation` (country and
 * lab) is stored on the base product and shown in wp-admin only. The
 * address is the shop's own when it is in Denmark, else a public address
 * in Copenhagen. At most MAX quotes per check; a refused quote is kept as
 * the row's error, a rate limit ends the check.
 */
final class ProdigiFulfillment {

	/**
	 * The most quotes of one check.
	 */
	public const MAX = 8;

	/**
	 * Constructor.
	 *
	 * @param ProdigiApi            $api    Prodigi.
	 * @param BaseProductRepository $bases  Base products.
	 * @param Logger                $logger Technical log.
	 */
	public function __construct( private ProdigiApi $api, private BaseProductRepository $bases, private Logger $logger ) {
	}

	/**
	 * Quotes one SKU per production location and stores where Prodigi would
	 * make it. A DatabaseException passes on when it cannot be stored.
	 *
	 * @param int $id Base product.
	 * @throws DesignerException When the user may not.
	 * @throws ProdigiException When Prodigi is switched off or has no key.
	 */
	public function check( int $id ): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			throw new DesignerException( DesignerException::NOT_AUTHORIZED );
		}

		$provider = $this->bases->provider( $id );

		if ( null === $provider || ProdigiCatalog::SOURCE !== $provider['source'] ) {
			return;
		}

		if ( ! $this->api->available() ) {
			throw new ProdigiException( ProdigiException::NOT_CONFIGURED );
		}

		$address = self::address();
		$rows    = array();

		foreach ( array_slice( self::one_per_place( $provider ), 0, self::MAX, true ) as $place => $sku ) {
			$area = ProdigiScenes::area( $provider['ref'], $sku );
			$row  = array(
				'place'   => (string) $place,
				'sku'     => $sku,
				'country' => '',
				'lab'     => '',
				'error'   => '',
			);

			try {
				$found          = $this->api->fulfillment( $sku, '' === $area ? (string) ( array_values( $provider['placements'] )[0] ?? '' ) : $area, $address );
				$row['country'] = $found[0]['country'] ?? '';
				$row['lab']     = implode( ', ', array_unique( array_filter( array_column( $found, 'lab' ) ) ) );
			} catch ( ProdigiException $e ) {
				$row['error'] = trim( $e->reason() . ' ' . $e->detail );
				$this->logger->warning(
					'Prodigi refused a quote of where a product is made.',
					array(
						'base_id' => $id,
						'sku'     => $sku,
						'reason'  => $e->reason(),
					)
				);

				if ( ProdigiException::RATE_LIMITED === $e->reason() ) {
					$rows[] = $row;
					break;
				}
			}

			$rows[] = $row;
		}

		$this->bases->set_prodigi_fulfillment( $id, $rows, time() );
	}

	/**
	 * The first SKU of the base product made in each place, in the order of
	 * the places (EU, GB, US, CA, AU, then the others); '' for SKUs whose
	 * places are not known (a base product from before 2.16).
	 *
	 * @param array<string, mixed> $provider The base product's provider data.
	 * @return array<string, string> SKU by place.
	 */
	public static function one_per_place( array $provider ): array {
		$made_in = is_array( $provider['sku_regions'] ?? null ) ? $provider['sku_regions'] : array();
		$found   = array();

		foreach ( ProdigiScenes::provider_skus( $provider ) as $sku ) {
			$codes  = is_array( $made_in[ $sku ] ?? null ) ? array_values( array_filter( $made_in[ $sku ], 'is_string' ) ) : array();
			$places = ProdigiRegions::places( $codes );

			foreach ( array() === $places ? array( '' ) : $places as $place ) {
				$found[ $place ] ??= $sku;
			}
		}

		$order  = ProdigiRegions::options( array_map( static fn( string $place ): array => array( $place ), array_values( array_filter( array_map( 'strval', array_keys( $found ) ) ) ) ) );
		$sorted = array();

		foreach ( $order as $place ) {
			$sorted[ $place ] = $found[ $place ];
		}

		if ( isset( $found[''] ) && array() === $sorted ) {
			$sorted[''] = $found[''];
		}

		return $sorted;
	}

	/**
	 * The address of the quote: the shop's when it is in Denmark, else a
	 * public address in Copenhagen (Rådhuspladsen 1). Never a customer's.
	 *
	 * @return array<string, string>
	 */
	private static function address(): array {
		$country = (string) get_option( 'woocommerce_default_country', '' );
		$line    = trim( (string) get_option( 'woocommerce_store_address', '' ) );
		$city    = trim( (string) get_option( 'woocommerce_store_city', '' ) );
		$code    = trim( (string) get_option( 'woocommerce_store_postcode', '' ) );

		if ( 'DK' === strtok( $country, ':' ) && '' !== $line && '' !== $city && '' !== $code ) {
			return array(
				'line1'           => mb_substr( $line, 0, 100 ),
				'townOrCity'      => mb_substr( $city, 0, 50 ),
				'postalOrZipCode' => mb_substr( $code, 0, 20 ),
				'countryCode'     => 'DK',
			);
		}

		return array(
			'line1'           => 'Rådhuspladsen 1',
			'townOrCity'      => 'København V',
			'postalOrZipCode' => '1550',
			'countryCode'     => 'DK',
		);
	}
}
