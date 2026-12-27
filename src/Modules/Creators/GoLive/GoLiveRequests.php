<?php
/**
 * Creators who signed up ask to go live; an administrator decides.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\Creators\GoLive;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\Creators\Agreement\Agreement;
use MerchBoard\Modules\Creators\Creator;
use MerchBoard\Modules\Creators\CreatorMetaStore;
use MerchBoard\Modules\Creators\CreatorRepository;
use MerchBoard\Modules\Creators\CreatorStatus;
use MerchBoard\Modules\Creators\Signup\FrontGroup;
use MerchBoard\Modules\Creators\Signup\SignupSettings;

defined( 'ABSPATH' ) || exit;

/**
 * ADR-091 pkt. 9 and ADR-093:
 * - A creator who is not live asks once the agreement is accepted; one
 *   request is pending at a time. The administrator is told.
 * - Approving needs the shop (no parent category: without one the category
 *   is at the top level, ADR-101): the creator goes live
 *   (in one transaction with the decision and the audit record), then the
 *   shop creates the category and sets the markup. Once the category is
 *   there, `merchboard_creator_went_live` lets the designer put the waiting
 *   designs in the shop, also when the markup was not set (review 32.7). If
 *   the category cannot be made, the creator is live without it and the
 *   administrator tries again from the Go-live tab.
 * - Declining needs a note, which the creator gets; they can ask again.
 * - An administrator can take a creator off the website again (ADR-156): the
 *   creator is not live, `merchboard_creator_taken_offline` lets the shop
 *   hide what is theirs, and nothing is deleted. It is refused while a
 *   giveaway, a gift or an unused prize is open. Back on the website, by the
 *   administrator or by approving a new request, the category, markup and
 *   products are the ones from before.
 */
class GoLiveRequests {

	public const WENT_LIVE = 'merchboard_creator_went_live';

	/** Fired with the creator id once the creator is off the website. */
	public const TAKEN_OFFLINE = 'merchboard_creator_taken_offline';

	/** Filter: what must end first, `giveaways` and `gifts` => count (default an empty array, creator id). */
	public const OPEN_PRIZES = 'merchboard_creator_open_prizes';

	/** The category was made and the markup set. */
	public const PROVISIONED = 'provisioned';

	/** The category was made; the markup was not set. */
	public const NO_MARKUP = 'no_markup';

	/** The category could not be made (try again). */
	public const NO_CATEGORY = 'no_category';

	private const MAX_NOTE = 500;

	/**
	 * Current time.
	 *
	 * @var Closure(): DateTimeImmutable
	 */
	private Closure $clock;

	/**
	 * Constructor.
	 *
	 * @param GoLiveRepository  $requests    Requests.
	 * @param CreatorRepository $creators    Creators.
	 * @param Agreement         $agreement   The agreement.
	 * @param Closure           $shop        The shop side (resolved when needed).
	 * @param AuditTrail        $audit       Audit trail.
	 * @param Transaction       $transaction Transactions.
	 * @param CreatorMetaStore  $meta        Creator meta (the front-page group, ADR-097).
	 * @param Closure|null      $clock       Current time (tests).
	 * @phpstan-param Closure(): GoLiveShop $shop
	 * @phpstan-param (Closure(): DateTimeImmutable)|null $clock
	 */
	public function __construct( private GoLiveRepository $requests, private CreatorRepository $creators, private Agreement $agreement, private Closure $shop, private AuditTrail $audit, private Transaction $transaction, private CreatorMetaStore $meta, ?Closure $clock = null ) {
		$this->clock = $clock ?? static fn(): DateTimeImmutable => new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Where a creator stands: live, the newest request and whether the
	 * agreement allows asking.
	 *
	 * @param Creator $creator Creator.
	 * @return array{live: bool, agreement: bool, offline: array{at: string, note: string}|null, request: array{status: string, note: string, requested_at: string}|null}
	 * @throws DatabaseException When it cannot be read.
	 */
	public function status( Creator $creator ): array {
		$latest = $creator->is_live() ? null : $this->requests->latest_for( $creator->id );

		return array(
			'live'      => $creator->is_live(),
			'agreement' => $this->agreement->satisfied( $creator ),
			'offline'   => $creator->is_live() ? null : $this->offline( $creator->id ),
			'request'   => null === $latest ? null : array(
				'status'       => $latest['status'],
				'note'         => GoLiveRepository::DECLINED === $latest['status'] ? $latest['note'] : '',
				'requested_at' => $latest['requested_at'],
			),
		);
	}

	/**
	 * A creator asks to go live.
	 *
	 * @param Creator  $creator Creator.
	 * @param int|null $user_id Who asks.
	 * @throws GoLiveException When it is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function request( Creator $creator, ?int $user_id ): void {
		if ( $creator->is_live() ) {
			self::refuse( GoLiveException::ALREADY_LIVE );
		}

		if ( ! $this->agreement->satisfied( $creator ) ) {
			self::refuse( GoLiveException::AGREEMENT );
		}

		$stored = $this->transaction->run(
			function () use ( $creator, $user_id ): bool {
				if ( ! $this->requests->insert( $creator->id, $user_id, ( $this->clock )() ) ) {
					return false;
				}

				$this->audit->record( AuditAction::GoLiveRequested, $creator->id );

				return true;
			}
		);

		if ( ! $stored ) {
			self::refuse( GoLiveException::PENDING );
		}

		do_action( 'merchboard_notify', 'admin_go_live_requested', $creator->id, array(), 'go_live:' . $creator->id . ':' . ( $this->clock )()->getTimestamp() );
	}

	/**
	 * Approves a pending request.
	 *
	 * @param int    $id       Request.
	 * @param string $name     Category name.
	 * @param string $percent  Markup percentage.
	 * @param string $group    Front-page group (FrontGroup) the administrator chose.
	 * @return string One of PROVISIONED, NO_MARKUP and NO_CATEGORY: the creator is live in all three.
	 * @throws GoLiveException When it is refused (nothing changed).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function approve( int $id, string $name, string $percent, string $group ): string {
		self::authorize();
		$request = $this->requests->find( $id );

		if ( null === $request || GoLiveRepository::PENDING !== $request['status'] ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		$creator = $this->creators->find( $request['creator_id'] );
		$name    = trim( sanitize_text_field( $name ) );
		$shop    = ( $this->shop )();

		if ( null === $creator || CreatorStatus::Active !== $creator->status ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		// Back on the website (ADR-156): the category, group and markup are the ones from before.
		if ( null !== $this->offline( $creator->id ) ) {
			$this->back_online( $creator, $id );

			return self::PROVISIONED;
		}

		if ( ! $shop->available() ) {
			self::refuse( GoLiveException::SHOP_UNAVAILABLE );
		}

		if ( '' === $name || mb_strlen( $name ) > 191 ) {
			self::refuse( GoLiveException::NAME );
		}

		$shop->check_markup( $percent );
		self::check_front_group( $group );

		$decided = $this->transaction->run(
			function () use ( $id, $creator, $group ): bool {
				$user = get_current_user_id();

				if ( ! $this->requests->decide( $id, GoLiveRepository::APPROVED, null, $user > 0 ? $user : null, ( $this->clock )() ) ) {
					return false;
				}

				$this->creators->go_live( $creator->id );
				$this->meta->set( $creator->id, CreatorMetaStore::FRONT_GROUP, $group );
				$this->audit->record( AuditAction::GoLiveApproved, $creator->id, array( 'front_group' => $group ) );

				return true;
			}
		);

		if ( ! $decided ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		do_action( 'merchboard_notify', 'account_live_approved', $creator->id, array(), 'go_live_approved:' . $id );

		return $this->provision( $creator->id, $name, $percent, $group );
	}

	/**
	 * Since when a creator is off the website and the note they got; null for
	 * a creator who is live or has never been (ADR-156).
	 *
	 * @param int $creator_id Creator.
	 * @return array{at: string, note: string}|null
	 */
	public function offline( int $creator_id ): ?array {
		$stored = $this->meta->get( $creator_id, CreatorMetaStore::OFFLINE );

		return is_array( $stored ) ? array(
			'at'   => is_string( $stored['at'] ?? null ) ? $stored['at'] : '',
			'note' => is_string( $stored['note'] ?? null ) ? $stored['note'] : '',
		) : null;
	}

	/**
	 * What must end before a creator can be taken off the website: open
	 * giveaways, open gifts and prizes that are not used yet.
	 *
	 * @param int $creator_id Creator.
	 * @return array{giveaways: int, gifts: int}
	 * @throws DatabaseException When it cannot be read.
	 */
	public function open_prizes( int $creator_id ): array {
		$open = apply_filters( 'merchboard_creator_open_prizes', array(), $creator_id ); // Same as self::OPEN_PRIZES.
		$open = is_array( $open ) ? $open : array();

		return array(
			'giveaways' => is_int( $open['giveaways'] ?? null ) ? $open['giveaways'] : 0,
			'gifts'     => is_int( $open['gifts'] ?? null ) ? $open['gifts'] : 0,
		);
	}

	/**
	 * Takes a live creator off the website (ADR-156). The creator keeps the
	 * dashboard, the sales and the balance.
	 *
	 * @param int    $creator_id Creator.
	 * @param string $note       Note to the creator ('' for none).
	 * @throws GoLiveException When it is refused (nothing changed).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function take_offline( int $creator_id, string $note ): void {
		self::authorize();
		$note    = trim( sanitize_textarea_field( $note ) );
		$creator = $creator_id > 0 ? $this->creators->find( $creator_id ) : null;

		if ( null === $creator || $creator->is_deleted() ) {
			self::refuse( GoLiveException::NOT_FOUND );
		}

		if ( ! $creator->is_live() ) {
			self::refuse( GoLiveException::ALREADY_OFFLINE );
		}

		if ( mb_strlen( $note ) > self::MAX_NOTE ) {
			self::refuse( GoLiveException::NOTE_TOO_LONG );
		}

		if ( array_sum( $this->open_prizes( $creator->id ) ) > 0 ) {
			self::refuse( GoLiveException::PRIZES_OPEN );
		}

		$at      = ( $this->clock )()->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$changed = $this->transaction->run(
			function () use ( $creator, $at, $note ): bool {
				if ( ! $this->creators->take_offline( $creator->id ) ) {
					return false;
				}

				$this->meta->set(
					$creator->id,
					CreatorMetaStore::OFFLINE,
					array(
						'at'   => $at,
						'note' => $note,
					)
				);
				$this->audit->record( AuditAction::CreatorTakenOffline, $creator->id );

				return true;
			}
		);

		if ( ! $changed ) {
			self::refuse( GoLiveException::ALREADY_OFFLINE );
		}

		// New ones are refused from now on; one that began just before puts the creator back.
		if ( array_sum( $this->open_prizes( $creator->id ) ) > 0 ) {
			$this->mark_online( $creator->id, null );
			self::refuse( GoLiveException::PRIZES_OPEN );
		}

		do_action( 'merchboard_creator_taken_offline', $creator->id ); // Same as self::TAKEN_OFFLINE.
		do_action( 'merchboard_notify', 'account_taken_offline', $creator->id, array( 'note' => $note ), 'taken_offline:' . $creator->id . ':' . $at );
	}

	/**
	 * Puts a creator who was taken off the website back on it (ADR-156); a
	 * request that waits is approved with it.
	 *
	 * @param int $creator_id Creator.
	 * @throws GoLiveException When it is refused (nothing changed).
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function bring_back( int $creator_id ): void {
		self::authorize();
		$creator = $creator_id > 0 ? $this->creators->find( $creator_id ) : null;

		if ( null === $creator || $creator->is_deleted() ) {
			self::refuse( GoLiveException::NOT_FOUND );
		}

		if ( $creator->is_live() ) {
			self::refuse( GoLiveException::ALREADY_LIVE );
		}

		// One who signed up and was never live goes live from Proposals, with a category and a markup.
		if ( null === $this->offline( $creator->id ) ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		if ( CreatorStatus::Active !== $creator->status ) {
			self::refuse( GoLiveException::INACTIVE );
		}

		$this->back_online( $creator, $this->requests->pending_for( $creator->id )['id'] ?? null );
	}

	/**
	 * Puts the creator back, then the shop and the waiting designs.
	 *
	 * @param Creator  $creator    Creator.
	 * @param int|null $request_id The request approved with it.
	 * @throws GoLiveException When the request or the creator changed meanwhile.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function back_online( Creator $creator, ?int $request_id ): void {
		if ( ! $this->mark_online( $creator->id, $request_id ) ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		do_action( 'merchboard_creator_went_live', $creator->id ); // Same as self::WENT_LIVE.
		do_action( 'merchboard_notify', 'account_live_approved', $creator->id, array(), 'back_online:' . $creator->id . ':' . ( $this->clock )()->getTimestamp() );
	}

	/**
	 * Stores that a creator is back, with the request and the audit record.
	 *
	 * @param int      $creator_id Creator.
	 * @param int|null $request_id The request approved with it.
	 * @return bool Whether it was stored (false: the request was decided or the creator put back meanwhile).
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function mark_online( int $creator_id, ?int $request_id ): bool {
		return $this->transaction->run(
			function () use ( $creator_id, $request_id ): bool {
				$user = get_current_user_id();

				if ( null !== $request_id && ! $this->requests->decide( $request_id, GoLiveRepository::APPROVED, null, $user > 0 ? $user : null, ( $this->clock )() ) ) {
					return false;
				}

				if ( ! $this->creators->go_live( $creator_id ) && null === $request_id ) {
					return false;
				}

				$this->meta->set( $creator_id, CreatorMetaStore::OFFLINE, array() );
				$this->audit->record( AuditAction::CreatorBackOnline, $creator_id );

				return true;
			}
		);
	}

	/**
	 * Tries again to make the category of a creator who went live without it.
	 *
	 * @param int    $creator_id Creator.
	 * @param string $name       Category name.
	 * @param string $percent    Markup percentage.
	 * @param string $group      Front-page group (FrontGroup).
	 * @return string One of PROVISIONED, NO_MARKUP and NO_CATEGORY.
	 * @throws GoLiveException When it is refused.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function retry_category( int $creator_id, string $name, string $percent, string $group ): string {
		self::authorize();
		$creator = $this->creators->find( $creator_id );
		$name    = trim( sanitize_text_field( $name ) );

		if ( null === $creator || ! $creator->is_live() || ( $this->shop )()->has_category( $creator_id ) ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		if ( '' === $name ) {
			self::refuse( GoLiveException::NAME );
		}

		( $this->shop )()->check_markup( $percent );
		self::check_front_group( $group );
		$before = $this->front_group( $creator_id );

		if ( $before !== $group ) {
			$this->transaction->run(
				function () use ( $creator_id, $before, $group ): void {
					$this->meta->set( $creator_id, CreatorMetaStore::FRONT_GROUP, $group );
					$this->audit->record(
						AuditAction::CreatorFrontGroupChanged,
						$creator_id,
						array(
							'from' => $before,
							'to'   => $group,
						)
					);
				}
			);
		}

		return $this->provision( $creator_id, $name, $percent, $group );
	}

	/**
	 * The creator's front-page group: their choice at sign-up or the
	 * administrator's at go-live; Content creator when there is none.
	 *
	 * @param int $creator_id Creator.
	 */
	public function front_group( int $creator_id ): string {
		return FrontGroup::or_default( $this->meta->get( $creator_id, CreatorMetaStore::FRONT_GROUP ) );
	}

	/**
	 * Declines a pending request with a note to the creator.
	 *
	 * @param int    $id   Request.
	 * @param string $note Note (required).
	 * @throws GoLiveException When it is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	public function decline( int $id, string $note ): void {
		self::authorize();
		$note    = trim( sanitize_textarea_field( $note ) );
		$request = $this->requests->find( $id );

		if ( '' === $note || mb_strlen( $note ) > self::MAX_NOTE ) {
			self::refuse( GoLiveException::NOTE );
		}

		if ( null === $request || GoLiveRepository::PENDING !== $request['status'] ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		$decided = $this->transaction->run(
			function () use ( $id, $note, $request ): bool {
				$user = get_current_user_id();

				if ( ! $this->requests->decide( $id, GoLiveRepository::DECLINED, $note, $user > 0 ? $user : null, ( $this->clock )() ) ) {
					return false;
				}

				$this->audit->record( AuditAction::GoLiveDeclined, $request['creator_id'] );

				return true;
			}
		);

		if ( ! $decided ) {
			self::refuse( GoLiveException::NOT_PENDING );
		}

		do_action( 'merchboard_notify', 'account_live_declined', $request['creator_id'], array( 'note' => $note ), 'go_live_declined:' . $id );
	}

	/**
	 * The shop side of going live; then the designer's waiting designs.
	 *
	 * @param int    $creator_id Creator.
	 * @param string $name       Category name.
	 * @param string $percent    Markup percentage.
	 * @param string $group      Front-page group.
	 * @return string One of PROVISIONED, NO_MARKUP and NO_CATEGORY.
	 */
	private function provision( int $creator_id, string $name, string $percent, string $group ): string {
		try {
			$markup = ( $this->shop )()->provision( $creator_id, $name, SignupSettings::parent_category(), $percent, $group );
		} catch ( GoLiveException ) {
			return self::NO_CATEGORY;
		}

		do_action( 'merchboard_creator_went_live', $creator_id ); // Same as self::WENT_LIVE. // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- merchboard_creator_went_live.

		return $markup ? self::PROVISIONED : self::NO_MARKUP;
	}

	/**
	 * Refuses a front-page group that is not one of the two.
	 *
	 * @param string $group Value.
	 * @throws GoLiveException When it is not.
	 */
	private static function check_front_group( string $group ): void {
		if ( ! FrontGroup::is_valid( $group ) ) {
			self::refuse( GoLiveException::FRONT_GROUP );
		}
	}

	/**
	 * Requires the capability to manage creators.
	 *
	 * @throws GoLiveException When the user lacks it.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Capabilities::MANAGE_CREATORS ) ) {
			self::refuse( GoLiveException::NOT_AUTHORIZED );
		}
	}

	/**
	 * Refuses a request.
	 *
	 * @param string $reason One of GoLiveException's constants.
	 * @throws GoLiveException Always.
	 */
	private static function refuse( string $reason ): never {
		throw new GoLiveException( $reason );
	}
}
