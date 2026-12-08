<?php
/**
 * The rules of the creators' product wishes.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Wishes;

use Closure;
use MerchBoard\Core\Audit\AuditAction;
use MerchBoard\Core\Audit\AuditTrail;
use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Database\NamedLock;
use MerchBoard\Core\Database\Transaction;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProduct;
use MerchBoard\Modules\ProductDesigner\Bases\BaseProductRepository;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerNotifications;
use MerchBoard\Modules\ProductDesigner\Files\DesignerFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Phase 75 (ADR-135): a creator wishes for a new blank product (a kind, a
 * description, an optional https link and one private image), at most
 * DAILY_LIMIT a day, and sees only their own wishes. The administrator sees
 * every wish on "Proposals → Product wishes", answers with a status and a
 * note, groups the same wish from several creators (+1) and links the blank
 * product it is made as. An answer goes to every wish of the group, and each
 * creator gets a notification; a wish "Being made" whose blank product is
 * activated becomes "Made", and its creators are told. A step's rows are
 * written in one transaction, and its notifications are sent after it.
 */
final class ProductWishes {

	public const NEW = 'new';

	public const CONSIDERING = 'considering';

	public const MAKING = 'making';

	public const NOT_NOW = 'not_now';

	public const DONE = 'done';

	/**
	 * Every status, in the order of the administrator's choice.
	 */
	public const STATUSES = array( self::NEW, self::CONSIDERING, self::MAKING, self::NOT_NOW, self::DONE );

	/**
	 * The statuses of a wish that is not closed.
	 */
	public const OPEN = array( self::NEW, self::CONSIDERING, self::MAKING );

	/**
	 * Wishes a creator may send in 24 hours.
	 */
	public const DAILY_LIMIT = 5;

	public const MAX_PRODUCT_TYPE = 100;

	public const MAX_DESCRIPTION = 2000;

	public const MAX_LINK = 500;

	public const MAX_NOTE = 1000;

	/**
	 * The current UTC time as `Y-m-d H:i:s`.
	 *
	 * @var Closure(): string
	 */
	private Closure $now;

	/**
	 * Constructor.
	 *
	 * @param ProductWishRepository    $wishes      Wishes.
	 * @param DesignerFiles            $files       The designer's private files.
	 * @param BaseProductRepository    $bases       Base products.
	 * @param AuditTrail               $audit       Audit trail.
	 * @param Transaction              $transaction Database transaction.
	 * @param NamedLock|null           $lock        A lock per creator around the daily limit (none: no lock).
	 * @param (Closure(): string)|null $now         The current UTC time (tests).
	 */
	public function __construct( private ProductWishRepository $wishes, private DesignerFiles $files, private BaseProductRepository $bases, private AuditTrail $audit, private Transaction $transaction, private ?NamedLock $lock = null, ?Closure $now = null ) {
		$this->now = $now ?? static fn(): string => gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * The creator's state: whether a wish can be sent and their own wishes.
	 *
	 * @param int $creator_id Creator.
	 * @return array{available: bool, limit: int, wishes: list<array<string, mixed>>}
	 * @throws DatabaseException When it cannot be read.
	 */
	public function state( int $creator_id ): array {
		$names = array();

		// A blank product that is no longer active is not shown: it cannot be designed on.
		foreach ( $this->bases->all() as $base ) {
			if ( BaseProduct::ACTIVE === $base->status ) {
				$names[ (int) $base->id ] = $base->name;
			}
		}

		return array(
			'available' => $this->sent_today( $creator_id ) < self::DAILY_LIMIT,
			'limit'     => self::DAILY_LIMIT,
			'wishes'    => array_map(
				static fn( ProductWish $wish ): array => array(
					'id'           => $wish->id,
					'product_type' => $wish->product_type,
					'description'  => $wish->description,
					'link'         => $wish->link,
					'has_image'    => null !== $wish->image,
					'status'       => $wish->status,
					'note'         => $wish->note,
					'product'      => self::DONE === $wish->status && null !== $wish->base_id ? ( $names[ $wish->base_id ] ?? null ) : null,
					'created_at'   => gmdate( 'c', (int) strtotime( $wish->created_at . ' UTC' ) ),
				),
				$this->wishes->for_creator( $creator_id )
			),
		);
	}

	/**
	 * Stores a creator's wish and tells the administrator.
	 *
	 * @param int                  $creator_id Creator.
	 * @param array<string, mixed> $input      `product_type`, `description`, `link`.
	 * @param array<string, mixed> $file       The uploaded image (`$_FILES` entry), or empty.
	 * @return int The wish.
	 * @throws DesignerException When it is refused (a DatabaseException when it cannot be stored).
	 */
	public function submit( int $creator_id, array $input, array $file ): int {
		$type        = self::clean( $input['product_type'] ?? null, false );
		$description = self::clean( $input['description'] ?? null, true );
		$link        = self::link( $input['link'] ?? null );

		if ( '' === $type || mb_strlen( $type ) > self::MAX_PRODUCT_TYPE ) {
			throw new DesignerException( DesignerException::WISH_PRODUCT_TYPE );
		}

		if ( '' === $description || mb_strlen( $description ) > self::MAX_DESCRIPTION ) {
			throw new DesignerException( DesignerException::WISH_DESCRIPTION );
		}

		// The count and the insert under one lock per creator, so parallel requests cannot pass the
		// limit together. Without named locks (Playground) or after waiting it goes on: the limit
		// keeps spam out; it is no guarantee.
		$name   = 'merchboard_wish_' . $creator_id;
		$locked = null !== $this->lock && $this->lock->acquire( $name, 5 );

		try {
			$stored = $this->store( $creator_id, $type, $description, $link, $file );
		} finally {
			if ( $locked ) {
				$this->lock->release( $name );
			}
		}

		$this->audit->record(
			AuditAction::DesignerWishSubmitted,
			$creator_id,
			array(
				'wish_id'   => $stored['id'],
				'has_image' => $stored['image'],
			)
		);
		do_action( 'merchboard_notify', DesignerNotifications::WISH_SUBMITTED, $creator_id, array( 'title' => $type ), 'product_wish:' . $stored['id'] );

		return $stored['id'];
	}

	/**
	 * The administrator's answer to a wish and its group: a status, a note to
	 * the creators and the blank product it is made as (0 for none). "Made"
	 * needs a blank product: an active one makes it now, a draft makes it
	 * "Being made" until it is activated.
	 *
	 * @param int    $id      A wish of the group.
	 * @param string $status  One of STATUSES.
	 * @param string $note    Note to the creators ('' for none).
	 * @param int    $base_id Blank product, or 0.
	 * @throws DesignerException When the user may not, the wish or blank product is unknown, the status invalid or "Made" has no blank product (a DatabaseException when it cannot be read or stored).
	 */
	public function answer( int $id, string $status, string $note, int $base_id ): void {
		self::authorize();

		$wish = $this->wishes->find( $id ) ?? throw new DesignerException( DesignerException::WISH_UNKNOWN );
		$note = self::clean( $note, true );
		$base = 0 === $base_id ? null : ( $this->bases->find( $base_id ) ?? throw new DesignerException( DesignerException::BASE_UNKNOWN ) );

		if ( ! in_array( $status, self::STATUSES, true ) || mb_strlen( $note ) > self::MAX_NOTE ) {
			throw new DesignerException( DesignerException::WISH_STATUS );
		}

		if ( self::DONE === $status && null === $base ) {
			throw new DesignerException( DesignerException::WISH_BASE );
		}

		// Made needs a blank product that creators can design on; until then it is being made.
		if ( in_array( $status, array( self::MAKING, self::DONE ), true ) && null !== $base ) {
			$status = BaseProduct::ACTIVE === $base->status ? self::DONE : self::MAKING;
		}

		$now  = ( $this->now )();
		$tell = $this->transaction->run(
			function () use ( $wish, $status, $note, $base, $now ): array {
				$tell = array();

				foreach ( $this->wishes->group( $wish->primary() ) as $member ) {
					$changed = $member->status !== $status || ( $member->note ?? '' ) !== $note || $member->base_id !== $base?->id;

					$this->wishes->update(
						array( $member->id ),
						array(
							'status'     => $status,
							'note'       => '' === $note ? null : $note,
							'base_id'    => $base?->id,
							'decided_at' => $now,
							'decided_by' => get_current_user_id(),
							'done_at'    => self::DONE === $status ? ( $member->done_at ?? $now ) : null,
						)
					);

					if ( ! $changed ) {
						continue;
					}

					$this->audit->record(
						AuditAction::DesignerWishAnswered,
						$member->creator_id,
						array(
							'wish_id' => $member->id,
							'status'  => $status,
							'base_id' => $base?->id,
						)
					);
					$tell[] = self::message( $member, $status, $note, $base, $now );
				}

				return $tell;
			}
		);

		self::send( $tell );
	}

	/**
	 * Groups a wish (and the wishes the same as it) with another one: the
	 * same wish from several creators. The group takes the other's answer.
	 *
	 * @param int $id   The wish.
	 * @param int $into A wish of the group it joins.
	 * @throws DesignerException When the user may not, a wish is unknown or it is the same group (a DatabaseException when it cannot be read or stored).
	 */
	public function group( int $id, int $into ): void {
		self::authorize();

		$wish   = $this->wishes->find( $id ) ?? throw new DesignerException( DesignerException::WISH_UNKNOWN );
		$target = $this->wishes->find( $into ) ?? throw new DesignerException( DesignerException::WISH_UNKNOWN );
		$from   = $wish->primary();
		$to     = $target->primary();

		if ( $from === $to ) {
			throw new DesignerException( DesignerException::WISH_GROUP );
		}

		// The group's answer is its own wish's.
		$head = $this->wishes->find( $to ) ?? $target;
		$base = null === $head->base_id ? null : $this->bases->find( $head->base_id );
		$now  = ( $this->now )();

		$tell = $this->transaction->run(
			function () use ( $wish, $from, $to, $head, $base, $now ): array {
				$tell  = array();
				$moved = $this->wishes->group( $from );

				$this->wishes->regroup( $from, $to );
				$this->wishes->update( array( $from ), array( 'group_id' => $to ) );

				// The joining wishes take the group's answer; their creators are told when it is new to them.
				foreach ( $moved as $member ) {
					$this->wishes->update(
						array( $member->id ),
						array(
							'status'  => $head->status,
							'note'    => $head->note,
							'base_id' => $head->base_id,
							'done_at' => self::DONE === $head->status ? ( $member->done_at ?? $now ) : null,
						)
					);

					if ( $member->status !== $head->status || $member->note !== $head->note || $member->base_id !== $head->base_id ) {
						$tell[] = self::message( $member, $head->status, $head->note ?? '', $base, $now );
					}
				}

				$this->audit->record(
					AuditAction::DesignerWishAnswered,
					$wish->creator_id,
					array(
						'wish_id'  => $from,
						'group_id' => $to,
					)
				);

				return $tell;
			}
		);

		self::send( $tell );
	}

	/**
	 * Takes a wish out of its group (or, for the group's own wish, frees the
	 * wishes the same as it).
	 *
	 * @param int $id The wish.
	 * @throws DesignerException When the user may not or it is unknown (a DatabaseException when it cannot be read or stored).
	 */
	public function ungroup( int $id ): void {
		self::authorize();

		$wish = $this->wishes->find( $id ) ?? throw new DesignerException( DesignerException::WISH_UNKNOWN );

		$this->transaction->run(
			function () use ( $wish ): void {
				if ( null === $wish->group_id ) {
					$this->wishes->ungroup_members( $wish->id );
				} else {
					$this->wishes->update( array( $wish->id ), array( 'group_id' => null ) );
				}

				$this->audit->record(
					AuditAction::DesignerWishAnswered,
					$wish->creator_id,
					array(
						'wish_id'  => $wish->id,
						'group_id' => null,
					)
				);
			}
		);
	}

	/**
	 * A blank product was activated: the wishes being made as it are made,
	 * and their creators are told (BaseProductService::ACTIVATED).
	 *
	 * @param int $base_id Base product.
	 * @throws DatabaseException When it cannot be read or stored.
	 */
	public function base_activated( int $base_id ): void {
		$base = $this->bases->find( $base_id );

		if ( null === $base || BaseProduct::ACTIVE !== $base->status ) {
			return;
		}

		$now  = ( $this->now )();
		$tell = $this->transaction->run(
			function () use ( $base, $base_id, $now ): array {
				$tell = array();

				foreach ( $this->wishes->for_base( $base_id, self::MAKING ) as $wish ) {
					$this->wishes->update(
						array( $wish->id ),
						array(
							'status'  => self::DONE,
							'done_at' => $now,
						)
					);
					$this->audit->record_system(
						AuditAction::DesignerWishAnswered,
						$wish->creator_id,
						array(
							'wish_id' => $wish->id,
							'status'  => self::DONE,
							'base_id' => $base_id,
						)
					);
					$tell[] = self::message( $wish, self::DONE, $wish->note ?? '', $base, $now );
				}

				return $tell;
			}
		);

		self::send( $tell );
	}

	/**
	 * A wish's image for the administrator.
	 *
	 * @param int $id The wish.
	 * @return array{path: string, mime: string}|null
	 * @throws DatabaseException When it cannot be read.
	 */
	public function image( int $id ): ?array {
		$wish = $this->wishes->find( $id );
		$path = null === $wish || null === $wish->image ? null : $this->files->path( $wish->image );

		return null === $wish || null === $path ? null : array(
			'path' => $path,
			'mime' => (string) $wish->image_mime,
		);
	}

	/**
	 * The status as the creator reads it.
	 *
	 * @param string $status Status.
	 */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			self::CONSIDERING => __( 'Being considered', 'merchboard' ),
			self::MAKING      => __( 'Being made', 'merchboard' ),
			self::NOT_NOW     => __( 'Not now', 'merchboard' ),
			self::DONE        => __( 'Made', 'merchboard' ),
			default           => __( 'Sent', 'merchboard' ),
		};
	}

	/**
	 * Checks the daily limit, stores the image and inserts the wish.
	 *
	 * @param int                  $creator_id  Creator.
	 * @param string               $type        Kind of product.
	 * @param string               $description Description.
	 * @param string|null          $link        Link.
	 * @param array<string, mixed> $file        The uploaded image, or empty.
	 * @return array{id: int, image: bool}
	 * @throws DesignerException When it is over the limit or the image is refused.
	 * @throws DatabaseException When it cannot be stored.
	 */
	private function store( int $creator_id, string $type, string $description, ?string $link, array $file ): array {
		if ( $this->sent_today( $creator_id ) >= self::DAILY_LIMIT ) {
			throw new DesignerException( DesignerException::WISH_LIMIT );
		}

		$image = self::has_file( $file ) ? $this->files->store( $file ) : null;

		try {
			$id = $this->wishes->insert(
				array(
					'creator_id'   => $creator_id,
					'product_type' => $type,
					'description'  => $description,
					'link'         => $link,
					'image'        => null === $image ? null : $image['file'],
					'image_mime'   => null === $image ? null : $image['mime'],
					'status'       => self::NEW,
					'created_at'   => ( $this->now )(),
				)
			);
		} catch ( DatabaseException $e ) {
			if ( null !== $image ) {
				$this->files->delete( $image['file'] );
			}

			throw $e;
		}

		return array(
			'id'    => $id,
			'image' => null !== $image,
		);
	}

	/**
	 * The notification telling a wish's creator about its answer: made (the
	 * first time as this blank product), or a new status, note or product.
	 * A wish set back to "Sent" without a note says nothing. The dedupe key
	 * holds the answer's time, so a later answer is never taken for this one.
	 *
	 * @param ProductWish      $wish   The wish (before the answer).
	 * @param string           $status Its new status.
	 * @param string           $note   Its note.
	 * @param BaseProduct|null $base   The blank product it is made as.
	 * @param string           $now    The answer's time.
	 * @return array{0: string, 1: int, 2: array<string, string>, 3: string}|null
	 */
	private static function message( ProductWish $wish, string $status, string $note, ?BaseProduct $base, string $now ): ?array {
		$key = $wish->id . ':' . $now;

		if ( self::DONE === $status && null !== $base && ! ( self::DONE === $wish->status && $wish->base_id === (int) $base->id ) ) {
			return array(
				DesignerNotifications::WISH_MADE,
				$wish->creator_id,
				array(
					'title'   => $wish->product_type,
					'product' => $base->name,
					'note'    => $note,
				),
				'product_wish_made:' . $key . ':' . $base->id,
			);
		}

		if ( self::NEW === $status && '' === $note ) {
			return null;
		}

		return array(
			DesignerNotifications::WISH_ANSWERED,
			$wish->creator_id,
			array(
				'title'  => $wish->product_type,
				'status' => self::status_label( $status ),
				'note'   => $note,
			),
			'product_wish:' . $key . ':' . $status . ':' . md5( $note ),
		);
	}

	/**
	 * Sends the notifications of a step, after its transaction.
	 *
	 * @param array<array{0: string, 1: int, 2: array<string, string>, 3: string}|null> $messages Notifications.
	 */
	private static function send( array $messages ): void {
		foreach ( $messages as $message ) {
			if ( null !== $message ) {
				do_action( 'merchboard_notify', ...$message );
			}
		}
	}

	/**
	 * How many wishes the creator sent in the last 24 hours.
	 *
	 * @param int $creator_id Creator.
	 * @throws DatabaseException When they cannot be counted.
	 */
	private function sent_today( int $creator_id ): int {
		return $this->wishes->count_since( $creator_id, gmdate( 'Y-m-d H:i:s', (int) strtotime( ( $this->now )() . ' UTC' ) - DAY_IN_SECONDS ) );
	}

	/**
	 * A text field: trimmed plain text without markup. Every output escapes
	 * it, so a lone "<" (e.g. "width < 50 cm") stays a "<", not "&lt;".
	 *
	 * @param mixed $value     Value.
	 * @param bool  $multiline Whether line breaks are kept.
	 */
	private static function clean( mixed $value, bool $multiline ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return trim( str_replace( '&lt;', '<', $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) ) );
	}

	/**
	 * The link: null when empty, else an https address.
	 *
	 * @param mixed $value Value.
	 * @throws DesignerException When it is not an https address.
	 */
	private static function link( mixed $value ): ?string {
		$link = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $link ) {
			return null;
		}

		$parts = wp_parse_url( $link );

		if ( mb_strlen( $link ) > self::MAX_LINK || ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || '' === (string) ( $parts['host'] ?? '' ) || esc_url_raw( $link, array( 'https' ) ) !== $link ) {
			throw new DesignerException( DesignerException::WISH_LINK );
		}

		return $link;
	}

	/**
	 * Whether an upload was sent at all (an empty file field is none).
	 *
	 * @param array<string, mixed> $file `$_FILES` entry.
	 */
	private static function has_file( array $file ): bool {
		return array() !== $file && UPLOAD_ERR_NO_FILE !== ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
	}

	/**
	 * Refuses a user who may not manage the designer.
	 *
	 * @throws DesignerException When the user may not.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			throw new DesignerException( DesignerException::NOT_AUTHORIZED );
		}
	}
}
