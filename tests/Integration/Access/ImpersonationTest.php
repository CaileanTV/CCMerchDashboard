<?php
/**
 * "View as creator" (phase 27, step 27.2, ADR-075).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Integration\Access;

use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditRepository;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\Tables;
use MerchBoard\Core\Security\ImpersonationSession;
use MerchBoard\Modules\Access\CreatorContext;
use MerchBoard\Modules\Access\Impersonation;
use MerchBoard\Modules\Access\ImpersonationActions;
use MerchBoard\Modules\Access\ImpersonationException;
use MerchBoard\Modules\Access\ImpersonationGuard;
use MerchBoard\Modules\Creators\Admin\CreatorsAdminPage;
use MerchBoard\Modules\Creators\Proposals\CategoryProposal;
use MerchBoard\Modules\Creators\Proposals\CategoryProposals;
use MerchBoard\Modules\Creators\CreatorService;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\Dashboard\DashboardRoute;
use MerchBoard\Modules\Dashboard\DashboardSections;
use MerchBoard\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_REST_Request;
use WP_REST_Response;

/**
 * An administrator with `merchboard_manage_creators` views and acts as an
 * active creator for at most an hour; start and end are audited, changes
 * are marked, and what must stay the creator's own is refused.
 */
#[CoversClass( Impersonation::class )]
#[CoversClass( ImpersonationGuard::class )]
#[CoversClass( ImpersonationSession::class )]
final class ImpersonationTest extends IntegrationTestCase {

	private int $nova;

	private int $nova_user;

	/**
	 * Stand-in REST routes (the real ones need WooCommerce or more setup).
	 *
	 * @var callable|null
	 */
	private $register = null;

	protected function setUp(): void {
		parent::setUp();
		$this->install();
		$this->nova_user = $this->create_user( 'nova' );
		$this->nova      = $this->service( CreatorService::class )->create( 'Nova', CreatorStatus::Active, $this->nova_user )->id;

		$this->register = static function (): void {
			$routes = array(
				array( '/me/payouts', 'POST' ),
				array( '/me/payouts/(?P<id>\d+)/cancel', 'POST' ),
				array( '/me/payouts/(?P<id>\d+)/gift-card', 'GET' ),
				array( '/me/payouts/(?P<id>\d+)/settlement-document', 'GET' ),
				array( '/me/billing-details', 'POST' ),
				array( '/me/billing-details/cvr/(?P<cvr>\d{8})', 'GET' ),
				array( '/me/community/twitch-sub-discount', 'PUT' ),
				array( '/me/community/twitch-gifting', 'POST' ),
				array( '/me/community/twitch-gifting/pause', 'POST' ),
				array( '/me/community/twitch-gifting/start', 'POST' ),
				array( '/me/community/giveaways', 'POST' ),
				array( '/me/community/giveaways/(?P<id>\d+)/start', 'POST' ),
				array( '/me/community/giveaways/(?P<id>\d+)/cancel', 'POST' ),
				array( '/me/alerts/chatbot/(?P<platform>twitch|kick|youtube)/connect', 'POST' ),
				array( '/me/alerts/chatbot/(?P<platform>twitch|kick|youtube)/terms', 'POST' ),
				array( '/me/alerts/chatbot/(?P<platform>twitch|kick|youtube)/test', 'POST' ),
				array( '/me/alerts/api/keys', 'POST' ),
				array( '/me/alerts/api/webhooks', 'POST' ),
				array( '/me/alerts/api/webhooks/(?P<id>\d+)/secret', 'POST' ),
				array( '/me/alerts/api/webhooks/(?P<id>\d+)', 'PATCH' ),
				array( '/me/designer/products/(?P<id>\d+)/submit', 'POST' ),
				array( '/me/designer/products/(?P<id>\d+)/files', 'POST' ),
			);

			register_rest_route(
				'merchboard/v1',
				'/me/test-change',
				array(
					'methods'             => 'POST',
					'callback'            => static function (): WP_REST_Response {
						( new AuditTrail( new AuditRepository( $GLOBALS['wpdb'] ), ImpersonationSession::acting_creator_id( ... ) ) )->record( AuditAction::CreatorUpdated, 1, array( 'changed_fields' => array( 'bio' ) ) );

						return new WP_REST_Response( array( 'ok' => true ), 200 );
					},
					'permission_callback' => '__return_true',
				)
			);

			foreach ( $routes as [ $route, $method ] ) {
				register_rest_route(
					'merchboard/v1',
					$route,
					array(
						'methods'             => $method,
						'callback'            => static fn(): WP_REST_Response => new WP_REST_Response( array( 'ok' => true ), 200 ),
						'permission_callback' => '__return_true',
					)
				);
			}
		};
		add_action( 'rest_api_init', $this->register );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server per test.
		rest_get_server();
	}

	protected function tearDown(): void {
		if ( null !== $this->register ) {
			remove_action( 'rest_api_init', $this->register );
		}

		// Its stand-in routes (e.g. /me/designer/products/{id}/submit) must not stay for later tests (CI seed 1796474002).
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh REST server after the test.
		delete_user_meta( 1, ImpersonationSession::META );
		ImpersonationSession::act( false );
		parent::tearDown();
	}

	public function test_an_administrator_views_as_the_creator_until_it_ends(): void {
		$context = $this->service( CreatorContext::class );
		self::assertNull( $this->service( CreatorContext::class )->current(), 'The administrator is no creator.' );

		$this->impersonation()->start( $this->nova );

		self::assertSame( $this->nova, $context->current()?->id );
		self::assertSame( $this->nova, ImpersonationSession::creator_id() );
		$session = ImpersonationSession::stored( 1 );
		self::assertNotNull( $session );
		self::assertSame( ImpersonationSession::TTL, $session['expires_at'] - $session['started_at'] );
		self::assertNotSame( array(), $this->service( DashboardSections::class )->for_current_user(), 'The creator\'s menu, although the administrator lacks the dashboard capability.' );

		// Elsewhere (wp-admin) a change is not marked; on a creator-facing request it is the administrator's, marked.
		$this->service( AuditTrail::class )->record( AuditAction::CreatorUpdated, $this->nova, array( 'changed_fields' => array( 'bio' ) ) );
		self::assertArrayNotHasKey( 'impersonating', (array) json_decode( (string) $this->last_row()['context'], true ) );
		self::assertSame( 200, $this->call( 'POST', '/merchboard/v1/me/test-change', array() )->get_status() );
		$last = $this->last_row();
		self::assertSame( array( 'creator_updated', '1', $this->nova ), array( $last['action'], (string) $last['actor_user_id'], json_decode( (string) $last['context'], true )['impersonating'] ?? null ) );
		ImpersonationSession::act( false );

		// The profile can be edited as the creator: a proposal like the creator's own (ADR-077).
		$proposed = $this->service( CategoryProposals::class )->propose( $this->find_nova(), array( 'display_name' => 'Nova by support' ) );
		self::assertSame( array( 'Nova by support' ), array_map( static fn( CategoryProposal $p ): string => $p->value, $proposed ) );

		// Another login session (another device, an application password) is never the creator.
		$stored          = (array) get_user_meta( 1, ImpersonationSession::META, true );
		$stored['token'] = hash( 'sha256', 'another-session' );
		update_user_meta( 1, ImpersonationSession::META, $stored );
		self::assertNull( ImpersonationSession::creator_id() );
		$stored['token'] = ImpersonationSession::token();
		update_user_meta( 1, ImpersonationSession::META, $stored );

		self::assertSame( $this->nova, $this->impersonation()->end( Impersonation::ENDED_BY_ADMIN ) );
		self::assertNull( $context->current() );
		self::assertSame( '', get_user_meta( 1, ImpersonationSession::META, true ) );
		self::assertSame( array( 'creator_impersonation_started', 'creator_impersonation_ended' ), array_values( array_filter( array_column( $this->audit_rows(), 'action' ), static fn( string $action ): bool => str_starts_with( $action, 'creator_impersonation' ) ) ) );
		self::assertSame( array( 'reason' => 'stopped' ), json_decode( (string) $this->last_row()['context'], true ) );
		self::assertNull( $this->impersonation()->end( Impersonation::ENDED_BY_ADMIN ), 'Ending again does nothing.' );
	}

	public function test_only_administrators_and_only_active_creators(): void {
		wp_set_current_user( $this->nova_user );
		self::assertSame( ImpersonationException::NOT_AUTHORIZED, $this->refusal( $this->nova ), 'A creator can never view as another creator.' );

		wp_set_current_user( 1 );
		self::assertSame( ImpersonationException::UNAVAILABLE, $this->refusal( 999999 ) );
		$this->service( CreatorService::class )->set_status( $this->nova, CreatorStatus::Inactive );
		self::assertSame( ImpersonationException::UNAVAILABLE, $this->refusal( $this->nova ) );
		self::assertNull( ImpersonationSession::stored( 1 ) );

		// A session of a user without the capability counts for nothing.
		update_user_meta( $this->nova_user, ImpersonationSession::META, array( 'creator_id' => $this->nova, 'started_at' => time(), 'expires_at' => time() + 60, 'token' => ImpersonationSession::token() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		wp_set_current_user( $this->nova_user );
		self::assertNull( ImpersonationSession::creator_id() );
		delete_user_meta( $this->nova_user, ImpersonationSession::META );
	}

	public function test_an_active_creator_without_a_user_can_be_viewed(): void {
		$orion = $this->service( CreatorService::class )->create( 'Orion', CreatorStatus::Active, null )->id;

		$this->impersonation()->start( $orion );

		self::assertSame( $orion, $this->service( CreatorContext::class )->current()?->id );
		self::assertNotSame( array(), $this->service( DashboardSections::class )->for_current_user() );
		self::assertSame( 200, $this->call( 'POST', '/merchboard/v1/me/test-change', array() )->get_status() );
		self::assertSame( $orion, json_decode( (string) $this->last_row()['context'], true )['impersonating'] ?? null );
		self::assertSame( $orion, $this->impersonation()->end( Impersonation::ENDED_BY_ADMIN ) );
	}

	public function test_a_deactivated_creator_or_an_expired_session_ends_the_view(): void {
		$context = $this->service( CreatorContext::class );
		$this->impersonation()->start( $this->nova );
		$this->service( CreatorService::class )->set_status( $this->nova, CreatorStatus::Inactive );
		self::assertNull( $context->current(), 'Fail closed: an inactive creator is never shown.' );
		$this->service( CreatorService::class )->set_status( $this->nova, CreatorStatus::Active );

		update_user_meta( 1, ImpersonationSession::META, array( 'creator_id' => $this->nova, 'started_at' => time() - 3700, 'expires_at' => time() - 100, 'token' => ImpersonationSession::token() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertNull( ImpersonationSession::creator_id() );
		self::assertNull( $context->current() );

		$this->impersonation()->expire();
		self::assertSame( '', get_user_meta( 1, ImpersonationSession::META, true ) );
		self::assertSame( array( 'reason' => 'expired' ), json_decode( (string) $this->last_row()['context'], true ) );
	}

	public function test_viewing_another_creator_ends_the_first_session(): void {
		$orion_user = $this->create_user( 'orion' );
		$orion      = $this->service( CreatorService::class )->create( 'Orion', CreatorStatus::Active, $orion_user )->id;
		$this->impersonation()->start( $this->nova );
		$this->impersonation()->start( $orion );

		self::assertSame( $orion, ImpersonationSession::creator_id() );
		$ended = array_values( array_filter( $this->audit_rows(), static fn( array $row ): bool => 'creator_impersonation_ended' === $row['action'] ) );
		self::assertSame( array( array( $this->nova, array( 'reason' => 'switched' ) ) ), array_map( static fn( array $row ): array => array( (int) $row['creator_id'], json_decode( (string) $row['context'], true ) ), $ended ) );
	}

	public function test_what_must_stay_the_creators_own_is_refused(): void {
		$routes = array(
			array( 'POST', '/merchboard/v1/me/payouts', array() ),
			array( 'POST', '/merchboard/v1/me/payouts/5/cancel', array() ),
			array( 'GET', '/merchboard/v1/me/payouts/5/gift-card', array() ),
			array( 'POST', '/merchboard/v1/me/billing-details', array() ),
			array( 'GET', '/merchboard/v1/me/billing-details/cvr/12345678', array() ),
			array( 'PUT', '/merchboard/v1/me/community/twitch-sub-discount', array() ),
			array( 'POST', '/merchboard/v1/me/community/twitch-gifting', array() ),
			array( 'POST', '/merchboard/v1/me/community/twitch-gifting/pause', array() ),
			array( 'POST', '/merchboard/v1/me/community/twitch-gifting/Start', array() ),
			array( 'POST', '/merchboard/v1/me/community/giveaways', array() ),
			array( 'POST', '/merchboard/v1/me/community/giveaways/4/start', array() ),
			array( 'POST', '/merchboard/v1/me/community/giveaways/4/Cancel', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/chatbot/twitch/connect', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/chatbot/youtube/terms', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/api/keys', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/api/webhooks/3/secret', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/api/webhooks', array( 'format' => 'json', 'secret' => '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'POST', '/merchboard/v1/me/Payouts', array() ),
			array( 'GET', '/Merchboard/V1/me/payouts/5/Gift-Card', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/chatbot/twitch/Connect', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/api/Keys', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/api/Webhooks', array( 'format' => 'json' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		);
		// Non-string JSON values become empty in the webhook controller.
		foreach ( array( true, false, 1, 0, 1.5, null, array(), array( 'value' ) ) as $secret ) {
			$routes[] = array( 'POST', '/merchboard/v1/me/alerts/api/webhooks', array( 'format' => 'json', 'secret' => $secret ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Compact request fixture.
		}

		$allowed = array(
			array( 'GET', '/merchboard/v1/me/payouts/5/settlement-document', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/chatbot/twitch/test', array() ),
			array( 'PATCH', '/merchboard/v1/me/alerts/api/webhooks/3', array() ),
			array( 'POST', '/merchboard/v1/me/alerts/api/webhooks', array( 'format' => 'json', 'secret' => 'from-sparkybot' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'POST', '/merchboard/v1/me/alerts/api/webhooks', array( 'format' => 'discord' ) ),
			// The administrator sends a design in the creator's name (owner's decision 2026-12-01, phase 64).
			array( 'POST', '/merchboard/v1/me/designer/products/5/submit', array() ),
			array( 'POST', '/merchboard/v1/me/designer/products/5/Files', array() ),
		);

		foreach ( $routes as [ $method, $route, $body ] ) {
			self::assertSame( 200, $this->call( $method, $route, $body )->get_status(), 'Without a session: ' . $route );
		}

		$this->impersonation()->start( $this->nova );

		foreach ( $routes as [ $method, $route, $body ] ) {
			$response = $this->call( $method, $route, $body );
			self::assertSame( array( 403, ImpersonationGuard::BLOCKED ), array( $response->get_status(), $response->as_error()?->get_error_code() ), $method . ' ' . $route );
		}

		foreach ( $allowed as [ $method, $route, $body ] ) {
			self::assertSame( 200, $this->call( $method, $route, $body )->get_status(), 'Allowed as the creator: ' . $method . ' ' . $route );
		}
	}

	public function test_the_admin_links_start_and_end_with_a_nonce(): void {
		$actions = $this->service( ImpersonationActions::class );
		parse_str( (string) wp_parse_url( ImpersonationActions::start_url( $this->nova ), PHP_URL_QUERY ), $start );

		self::assertSame( $this->service( DashboardRoute::class )->url(), $actions->start( $start ) );
		self::assertSame( $this->nova, ImpersonationSession::creator_id() );

		parse_str( (string) wp_parse_url( ImpersonationActions::end_url(), PHP_URL_QUERY ), $end );
		self::assertStringContainsString( CreatorsAdminPage::NOTICE_ARG . '=' . ImpersonationActions::ENDED_NOTICE, $actions->end( $end ) );
		self::assertNull( ImpersonationSession::creator_id() );

		$start['creator']  = (string) $this->service( CreatorService::class )->create( 'Ghost', CreatorStatus::Inactive, null )->id;
		$start['_wpnonce'] = wp_create_nonce( ImpersonationActions::START . '_' . $start['creator'] );
		self::assertStringContainsString( CreatorsAdminPage::NOTICE_ARG . '=' . ImpersonationException::UNAVAILABLE, $actions->start( $start ) );
	}

	/**
	 * Nova as stored now.
	 */
	private function find_nova(): \MerchBoard\Modules\Creators\Creator {
		$creator = $this->service( \MerchBoard\Modules\Creators\CreatorRepository::class )->find( $this->nova );
		self::assertNotNull( $creator );

		return $creator;
	}

	/**
	 * The impersonation service.
	 */
	private function impersonation(): Impersonation {
		return $this->service( Impersonation::class );
	}

	/**
	 * Why starting was refused.
	 *
	 * @param int $creator_id Creator.
	 */
	private function refusal( int $creator_id ): string {
		try {
			$this->impersonation()->start( $creator_id );
		} catch ( ImpersonationException $e ) {
			return $e->reason();
		}

		self::fail( 'Not refused.' );
	}

	/**
	 * The audit log, oldest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function audit_rows(): array {
		return $this->rows( Tables::AUDIT_LOG );
	}

	/**
	 * The newest audit record.
	 *
	 * @return array<string, mixed>
	 */
	private function last_row(): array {
		$rows = $this->audit_rows();
		self::assertNotSame( array(), $rows );

		return $rows[ count( $rows ) - 1 ];
	}

	/**
	 * Dispatches a request with a JSON body.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function call( string $method, string $route, array $body ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );

		if ( array() !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}

		return rest_do_request( $request );
	}
}
