<?php
/**
 * Podbase's catalog with fixed answers (phase 85, ADR-147).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use Brain\Monkey\Functions;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Database\TransactionSupport;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\Alerts\Chatbot\ChatCipher;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseApi;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Tests\Unit\Support\FakeDatabase;
use MerchBoard\Tests\Unit\Support\InMemoryOptions;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Error;

require_once dirname( __DIR__, 3 ) . '/Fixtures/wp-rest.php';

#[CoversClass( PodbaseApi::class )]
#[CoversClass( PodbaseAccount::class )]
#[CoversClass( PodbaseException::class )]
final class PodbaseApiTest extends TestCase {

	private const KEY = 'pb_live_0123456789abcdef0123';

	private InMemoryOptions $options;

	private ChatCipher $cipher;

	private FakeDatabase $db;

	/**
	 * The calls made: [method, url, args].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $calls = array();

	protected function setUp(): void {
		parent::setUp();

		$this->options = InMemoryOptions::install();
		$this->cipher  = new ChatCipher( PodbaseAccount::CONTEXT, 'test-salt' );
		$this->db      = new FakeDatabase();

		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'current_time' )->justReturn( '2026-12-22 12:00:00' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		Functions\when( 'sanitize_text_field' )->alias( static fn( string $text ): string => trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $text ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stand-in.
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( static fn( array $response ): int => (int) ( $response['response']['code'] ?? 0 ) );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static fn( array $response ): string => (string) ( $response['body'] ?? '' ) );
		Functions\when( 'wp_remote_retrieve_header' )->alias( static fn( array $response, string $name ): string => (string) ( $response['headers'][ $name ] ?? '' ) );
		Functions\when( 'current_user_can' )->justReturn( true );
	}

	/**
	 * The account on the fake database.
	 */
	private function account(): PodbaseAccount {
		return new PodbaseAccount( new AuditTrail( new AuditRepository( $this->db ) ), new Transaction( $this->db, new TransactionSupport( $this->db ) ), $this->cipher );
	}

	/**
	 * Switches Podbase on and stores the key.
	 */
	private function configure(): void {
		$this->options->options[ Settings::OPTION ]           = array( Settings::PODBASE_ENABLED => true );
		$this->options->options[ PodbaseAccount::KEY_OPTION ] = (string) $this->cipher->encrypt( self::KEY );
	}

	/**
	 * The API with an HTTP stand-in that answers with the status and body.
	 *
	 * @param int                   $status  HTTP status.
	 * @param mixed                 $body    Body (encoded as JSON unless a string).
	 * @param array<string, string> $headers Headers.
	 */
	private function api( int $status, mixed $body, array $headers = array() ): PodbaseApi {
		$account = $this->account();

		return new PodbaseApi(
			$account,
			function ( string $method, string $url, array $args ) use ( $status, $body, $headers ): array {
				$this->calls[] = array( $method, $url, $args );

				return array(
					'response' => array( 'code' => $status ),
					'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
					'headers'  => $headers,
				);
			}
		);
	}

	/**
	 * Podbase's catalog as the spec shows it (two products, model names as variants).
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function catalog(): array {
		return array(
			array(
				'id'       => 'PB-TOUGH',
				'title'    => 'Tough Phone Case',
				'variants' => array(
					array(
						'id'      => 'PBV-4EY-2LR-225P',
						'name'    => 'iPhone 17',
						'inStock' => true,
					),
					array(
						'id'      => 'PBV-9AA-3BC-100X',
						'name'    => 'Galaxy S24 Ultra',
						'inStock' => false,
					),
					array(
						'id'   => 'not-a-variant',
						'name' => 'Broken',
					),
				),
			),
			array(
				'id'       => 'PB-EMPTY',
				'title'    => 'No variants',
				'variants' => array(),
			),
		);
	}

	public function test_nothing_is_called_while_switched_off_or_without_a_key(): void {
		$api = $this->api( 200, self::catalog() );

		try {
			$api->catalog();
			self::fail( 'Expected NOT_CONFIGURED.' );
		} catch ( PodbaseException $e ) {
			self::assertSame( PodbaseException::NOT_CONFIGURED, $e->reason() );
		}

		$this->options->options[ Settings::OPTION ] = array( Settings::PODBASE_ENABLED => true );
		self::assertFalse( $api->available() );
		self::assertSame( array(), $this->calls );
	}

	public function test_the_catalog_is_read_checked_and_cached(): void {
		$this->configure();
		$api = $this->api( 200, self::catalog() );

		$products = $api->catalog();

		self::assertSame(
			array(
				array(
					'id'       => 'PB-TOUGH',
					'title'    => 'Tough Phone Case',
					'variants' => array(
						array(
							'id'       => 'PBV-4EY-2LR-225P',
							'name'     => 'iPhone 17',
							'in_stock' => true,
						),
						array(
							'id'       => 'PBV-9AA-3BC-100X',
							'name'     => 'Galaxy S24 Ultra',
							'in_stock' => false,
						),
					),
				),
			),
			$products
		);
		self::assertCount( 1, $this->calls );
		self::assertSame( 'GET', $this->calls[0][0] );
		self::assertSame( 'https://open-api.podbase.com/catalog', $this->calls[0][1] );
		self::assertSame( self::KEY, $this->calls[0][2]['headers']['x-api-key'] );
		self::assertSame( 0, $this->calls[0][2]['redirection'] );

		// The cache answers the next time; "Test the connection" asks again.
		self::assertSame( $products, $api->catalog() );
		self::assertCount( 1, $this->calls );
		self::assertSame( $products, $api->catalog( true ) );
		self::assertCount( 2, $this->calls );
	}

	public function test_a_wrapped_answer_is_read(): void {
		self::assertSame( 'PB-TOUGH', PodbaseApi::products( array( 'data' => self::catalog() ) )[0]['id'] );
		self::assertSame( array(), PodbaseApi::products( array( 'message' => 'nothing' ) ) );
	}

	public function test_a_refused_key_and_a_rate_limit_are_told_apart(): void {
		$this->configure();

		try {
			$this->api( 401, array( 'message' => 'Invalid API key' ) )->catalog();
			self::fail( 'Expected UNAUTHORIZED.' );
		} catch ( PodbaseException $e ) {
			self::assertSame( PodbaseException::UNAUTHORIZED, $e->reason() );
			self::assertSame( 'GET /catalog', $e->call );
			self::assertSame( 'HTTP 401 Invalid API key', $e->detail );
			self::assertStringNotContainsString( self::KEY, $e->getMessage() . $e->detail );
		}

		try {
			$this->api( 429, array( 'message' => 'Too many requests' ), array( 'retry-after' => '30' ) )->catalog();
			self::fail( 'Expected RATE_LIMITED.' );
		} catch ( PodbaseException $e ) {
			self::assertSame( PodbaseException::RATE_LIMITED, $e->reason() );
			self::assertSame( 30, $e->retry_after );
		}

		try {
			$this->api( 200, array() )->catalog();
			self::fail( 'Expected INVALID.' );
		} catch ( PodbaseException $e ) {
			self::assertSame( PodbaseException::INVALID, $e->reason() );
		}

		try {
			$this->api( 500, 'oops' )->catalog();
			self::fail( 'Expected FAILED.' );
		} catch ( PodbaseException $e ) {
			self::assertSame( PodbaseException::FAILED, $e->reason() );
		}
	}

	public function test_no_answer_fails(): void {
		$this->configure();
		$account = $this->account();
		$api     = new PodbaseApi( $account, static fn(): WP_Error => new WP_Error( 'http_request_failed', 'timeout' ) );

		$this->expectException( PodbaseException::class );
		$api->catalog();
	}

	public function test_the_key_is_stored_encrypted_and_audited_as_set(): void {
		$account = $this->account();

		self::assertFalse( $account->set( '  ' ) );
		self::assertTrue( $account->set( ' ' . self::KEY . ' ' ) );
		self::assertNotSame( self::KEY, $this->options->options[ PodbaseAccount::KEY_OPTION ] );
		self::assertSame( self::KEY, $account->key() );

		$audit = $this->db->rows( 'merchboard_audit_log' );
		self::assertCount( 1, $audit );
		self::assertStringContainsString( '"podbase_key"', (string) $audit[0]['context'] );
		self::assertStringNotContainsString( self::KEY, (string) wp_json_encode( $audit ) );

		$this->expectException( DesignerException::class );
		$account->set( 'too short' );
	}
}
