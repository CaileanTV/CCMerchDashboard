<?php
/**
 * The product designer's notifications.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner;

use Closure;
use MerchBoard\Modules\Notifications\EmailMessage;
use MerchBoard\Modules\Notifications\NotificationData;
use MerchBoard\Modules\Notifications\NotificationType;
use MerchBoard\Modules\Notifications\NotificationTypes;
use MerchBoard\Modules\ProductDesigner\Admin\DesignerMenu;
use MerchBoard\Modules\ProductDesigner\Admin\ProductWishesPage;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoException;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyException;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiException;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulException;

defined( 'ABSPATH' ) || exit;

/**
 * The designer's notification types (ADR-080 pkt. 3, the owner's choice
 * 2026-10-28): defined here, added to ADR-079's catalog through
 * `merchboard_notification_types` in the group `designer`, and switched on
 * and off on Merch Dashboard → Designs (tab Notifications), not on the
 * Notifications page. Sending, the bell, the queue and the creator's e-mail
 * choices are phase 29's.
 *
 * Step 30.9: a new product or a change waiting for approval (to the
 * administrator) and the creator's receipt. Step 30.10: approved and in the
 * shop, change approved, rejected with the note (to the creator) and "could
 * not be put in the shop" (to the administrator). Step 30.11: a new price
 * after a new base price and "taken out of the shop" (a retired base
 * product), to the creator. Step 30.12: "mockups could not be made"
 * (Printful), to the administrator. Review 30.15: "a base product could not
 * be imported" from a catalog, to the administrator. The data never hold files,
 * only the product's title, the version, the price and its currency (and
 * the note or the reason).
 */
final class DesignerNotifications {

	public const GROUP = 'designer';

	public const SUBMITTED = 'admin_designer_submitted';

	public const CHANGE_SUBMITTED = 'admin_designer_change_submitted';

	public const RECEIPT = 'designer_submitted';

	public const APPROVED = 'designer_approved';

	public const CHANGE_APPROVED = 'designer_change_approved';

	public const REJECTED = 'designer_rejected';

	public const APPLY_FAILED = 'admin_designer_apply_failed';

	public const PRICE_CHANGED = 'designer_price_changed';

	public const PRICE_INCREASE = 'designer_price_increase';

	public const UNPUBLISHED = 'designer_unpublished';

	public const MOCKUPS_FAILED = 'admin_designer_mockups_failed';

	public const IMPORT_FAILED = 'admin_designer_import_failed';

	/** Phase 75 (ADR-135): a creator wished for a new product (to the administrator). */
	public const WISH_SUBMITTED = 'admin_designer_wish_submitted';

	/** A product wish got an answer: a status or a note (to the creator). */
	public const WISH_ANSWERED = 'designer_wish_answered';

	/** A product wish was made: its blank product can be designed on (to the creator). */
	public const WISH_MADE = 'designer_wish_made';

	/**
	 * Adds the types to the catalog.
	 */
	public static function register(): void {
		add_filter(
			NotificationTypes::FILTER,
			static fn( mixed $types ): array => array_merge( is_array( $types ) ? $types : array(), self::all() )
		);
	}

	/**
	 * The designer's types: the creator's first.
	 *
	 * @return list<NotificationType>
	 */
	public static function all(): array {
		return array(
			self::receipt(),
			self::approved( false ),
			self::approved( true ),
			self::rejected(),
			self::price_changed(),
			self::price_increase(),
			self::unpublished(),
			self::wish_answered(),
			self::wish_made(),
			self::submitted(),
			self::change_submitted(),
			self::mockups_failed(),
			self::import_failed(),
			self::apply_failed(),
			self::wish_submitted(),
		);
	}

	/**
	 * The sample data of every type.
	 *
	 * @return array<string, string>
	 */
	private static function sample(): array {
		return array(
			'creator'  => 'Nova',
			'title'    => 'Stream tee',
			'number'   => '1',
			'price'    => '249.00',
			'currency' => 'DKK',
		);
	}

	/**
	 * A product wish got an answer (phase 75): its status and our note.
	 */
	private static function wish_answered(): NotificationType {
		return new NotificationType(
			self::WISH_ANSWERED,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'Answer to a product wish', 'merchboard' ),
			static fn(): string => __( 'When an administrator answers the creator\'s wish for a new product: a new status or a note.', 'merchboard' ),
			true,
			true,
			false,
			'designer',
			array(
				'title'  => 'Zip hoodie',
				'status' => 'Being considered',
				'note'   => 'We are looking for a supplier.',
			),
			static fn( NotificationData $d ): string => '' === $d->text( 'note' )
				/* translators: 1: the kind of product wished for, 2: its status. */
				? sprintf( __( 'Your wish for %1$s: %2$s.', 'merchboard' ), $d->text( 'title' ), $d->text( 'status' ) )
				/* translators: 1: the kind of product wished for, 2: its status, 3: the administrator's note. */
				: sprintf( __( 'Your wish for %1$s: %2$s. %3$s', 'merchboard' ), $d->text( 'title' ), $d->text( 'status' ), $d->text( 'note' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: the kind of product wished for. */
				sprintf( __( 'Answer to your wish for %s', 'merchboard' ), $d->text( 'title' ) ),
				__( 'We have looked at your product wish', 'merchboard' ),
				array( __( 'Thank you for your wish for a new product. You can follow it under "Product wishes" in the designer.', 'merchboard' ) ),
				array(
					array( __( 'Wish', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Status', 'merchboard' ), $d->text( 'status' ) ),
				),
				null,
				'' === $d->text( 'note' ) ? null : array( __( 'Note', 'merchboard' ), $d->text( 'note' ) ),
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * A product wish was made (phase 75): the blank product can be designed on.
	 */
	private static function wish_made(): NotificationType {
		return new NotificationType(
			self::WISH_MADE,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'Product wish made', 'merchboard' ),
			static fn(): string => __( 'When the new product the creator wished for is in the designer\'s catalog.', 'merchboard' ),
			true,
			true,
			false,
			'designer',
			array(
				'title'   => 'Zip hoodie',
				'product' => 'Zip Hoodie',
				'note'    => '',
			),
			/* translators: 1: the kind of product wished for, 2: the new product's name. */
			static fn( NotificationData $d ): string => sprintf( __( 'Your wish for %1$s is made: %2$s is in the designer\'s catalog now.', 'merchboard' ), $d->text( 'title' ), $d->text( 'product' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: the new product's name. */
				sprintf( __( '%s is ready to design', 'merchboard' ), $d->text( 'product' ) ),
				__( 'Your product wish is made', 'merchboard' ),
				array( __( 'The product you wished for is in the designer\'s catalog now. You can design on it right away.', 'merchboard' ) ),
				array(
					array( __( 'Wish', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Product', 'merchboard' ), $d->text( 'product' ) ),
				),
				null,
				'' === $d->text( 'note' ) ? null : array( __( 'Note', 'merchboard' ), $d->text( 'note' ) ),
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * The creator's receipt for a submission.
	 */
	private static function receipt(): NotificationType {
		return new NotificationType(
			self::RECEIPT,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'Design sent for approval', 'merchboard' ),
			static fn(): string => __( 'When the creator sends a new product or a change from the designer for approval (a receipt).', 'merchboard' ),
			true,
			true,
			false,
			'designer',
			self::sample(),
			/* translators: %s: product title. */
			static fn( NotificationData $d ): string => sprintf( __( '%s was sent for approval. We will let you know when it has been reviewed.', 'merchboard' ), $d->text( 'title' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: product title. */
				sprintf( __( '%s was sent for approval', 'merchboard' ), $d->text( 'title' ) ),
				__( 'Your design was sent for approval', 'merchboard' ),
				array( __( 'Thank you! We review your design and let you know when it is approved. Until then, nothing changes in the shop. You can withdraw it in the designer while it waits.', 'merchboard' ) ),
				array(
					array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Customer price incl. VAT', 'merchboard' ), $d->money( 'price' ) ),
				),
				null,
				null,
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * A version was approved and is in the shop (a new product or a change).
	 *
	 * @param bool $change Whether it changed a product in the shop.
	 */
	private static function approved( bool $change ): NotificationType {
		$label   = $change ? static fn(): string => __( 'Designer product change approved', 'merchboard' ) : static fn(): string => __( 'Designer product approved', 'merchboard' );
		$heading = $change ? __( 'Your change is in the shop', 'merchboard' ) : __( 'Your product is in the shop', 'merchboard' );

		return new NotificationType(
			$change ? self::CHANGE_APPROVED : self::APPROVED,
			NotificationType::CREATOR,
			self::GROUP,
			$label,
			$change
				? static fn(): string => __( 'When an administrator approves a change of the creator\'s designer product and it is in the shop.', 'merchboard' )
				: static fn(): string => __( 'When an administrator approves the creator\'s new designer product and it is in the shop.', 'merchboard' ),
			true,
			true,
			false,
			'designer',
			self::sample(),
			static fn( NotificationData $d ): string => $change
				/* translators: %s: product title. */
				? sprintf( __( 'Your change of %s was approved and is in the shop.', 'merchboard' ), $d->text( 'title' ) )
				/* translators: %s: product title. */
				: sprintf( __( '%s was approved and is in the shop.', 'merchboard' ), $d->text( 'title' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				$change
					/* translators: %s: product title. */
					? sprintf( __( 'Your change of %s is in the shop', 'merchboard' ), $d->text( 'title' ) )
					/* translators: %s: product title. */
					: sprintf( __( '%s is in the shop', 'merchboard' ), $d->text( 'title' ) ),
				$heading,
				array( $change ? __( 'We approved your change. The product in the shop shows it now.', 'merchboard' ) : __( 'We approved your design, and the product is now for sale in the shop.', 'merchboard' ) ),
				array(
					array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Customer price incl. VAT', 'merchboard' ), $d->money( 'price' ) ),
				),
				null,
				null,
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * A version was rejected, with the administrator's note.
	 */
	private static function rejected(): NotificationType {
		return new NotificationType(
			self::REJECTED,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'Design rejected', 'merchboard' ),
			static fn(): string => __( 'When an administrator rejects a design the creator sent, with the note.', 'merchboard' ),
			true,
			true,
			false,
			'designer',
			array_merge( self::sample(), array( 'note' => 'Please use a picture with a higher resolution.' ) ),
			/* translators: 1: product title, 2: the administrator's note. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s was not approved: %2$s', 'merchboard' ), $d->text( 'title' ), $d->text( 'note' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: product title. */
				sprintf( __( '%s was not approved', 'merchboard' ), $d->text( 'title' ) ),
				__( 'Your design was not approved', 'merchboard' ),
				array( __( 'We could not approve your design as it is. Our note is below. You can change the design in the designer and send it again.', 'merchboard' ) ),
				array( array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ) ),
				null,
				array( __( 'Note', 'merchboard' ), $d->text( 'note' ) ),
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * A product in the shop has a new price: the base price changed, the
	 * creator's percent or amount stays.
	 */
	private static function price_changed(): NotificationType {
		return new NotificationType(
			self::PRICE_CHANGED,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'New price of a designer product', 'merchboard' ),
			static fn(): string => __( 'When the base price of a designer product changes, so the customer\'s price in the shop changes too. The creator\'s percent or amount stays the same.', 'merchboard' ),
			true,
			true,
			false,
			'designer',
			array_merge( self::sample(), array( 'previous_price' => '229.00' ) ),
			/* translators: 1: product title, 2: new price, 3: previous price. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s now costs %2$s in the shop (before: %3$s), because its base price changed.', 'merchboard' ), $d->text( 'title' ), $d->money( 'price' ), $d->money( 'previous_price' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: product title. */
				sprintf( __( 'New price of %s', 'merchboard' ), $d->text( 'title' ) ),
				__( 'Your product has a new price', 'merchboard' ),
				array( __( 'The base price of your product changed, so its price in the shop changed too. Your profit setting (percent or amount) is the same. Orders placed before keep their price.', 'merchboard' ) ),
				array(
					array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'New customer price incl. VAT', 'merchboard' ), $d->money( 'price' ) ),
					array( __( 'Before', 'merchboard' ), $d->money( 'previous_price' ) ),
				),
				null,
				null,
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * A price increase of a base product the creator designs on, 14 days
	 * before it applies (ADR-094).
	 */
	private static function price_increase(): NotificationType {
		return new NotificationType(
			self::PRICE_INCREASE,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'Coming price increase', 'merchboard' ),
			static fn(): string => __( 'At least 14 days before a base product the creator designs on gets a higher price.', 'merchboard' ),
			true,
			true,
			true,
			'designer',
			array_merge(
				self::sample(),
				array(
					'date'        => '2026-12-01',
					'before'      => '229.00',
					'base_raised' => true,
				)
			),
			/* translators: 1: base product, 2: date. */
			static fn( NotificationData $d ): string => sprintf( __( 'The price of %1$s goes up on %2$s. Your products in the shop follow on that date.', 'merchboard' ), $d->text( 'title' ), $d->text( 'date' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: base product. */
				sprintf( __( 'The price of %s goes up', 'merchboard' ), $d->text( 'title' ) ),
				__( 'A price goes up', 'merchboard' ),
				array( __( 'A price of a product you design on goes up: the base price, the price of a size or the price of an extra design area. As agreed, we tell you at least 14 days before. On that date, the customer price of your products in the shop follows; your profit setting (percent or amount) stays the same.', 'merchboard' ) ),
				array_merge(
					array(
						array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ),
						array( __( 'From', 'merchboard' ), $d->text( 'date' ) ),
					),
					$d->flag( 'base_raised' ) ? array(
						array( __( 'New base price incl. VAT', 'merchboard' ), $d->money( 'price' ) ),
						array( __( 'Before', 'merchboard' ), $d->money( 'before' ) ),
					) : array()
				),
				null,
				null,
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * A product was taken out of the shop because its base product is retired.
	 */
	private static function unpublished(): NotificationType {
		return new NotificationType(
			self::UNPUBLISHED,
			NotificationType::CREATOR,
			self::GROUP,
			static fn(): string => __( 'Designer product taken out of the shop', 'merchboard' ),
			static fn(): string => __( 'When a designer product leaves the shop because its base product is no longer offered.', 'merchboard' ),
			true,
			true,
			true,
			'designer',
			self::sample(),
			/* translators: %s: product title. */
			static fn( NotificationData $d ): string => sprintf( __( '%s was taken out of the shop: its base product is no longer offered.', 'merchboard' ), $d->text( 'title' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: product title. */
				sprintf( __( '%s was taken out of the shop', 'merchboard' ), $d->text( 'title' ) ),
				__( 'Your product was taken out of the shop', 'merchboard' ),
				array( __( 'We no longer offer the base product of your design, so the product was taken out of the shop. Your earnings from earlier orders are not affected. You are welcome to design on another product.', 'merchboard' ) ),
				array( array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ) ),
				null,
				null,
				__( 'Open the designer', 'merchboard' ),
				'',
				__( 'Thank you for creating with us.', 'merchboard' )
			)
		);
	}

	/**
	 * An approved version could not be put in the shop.
	 */
	private static function apply_failed(): NotificationType {
		return new NotificationType(
			self::APPLY_FAILED,
			NotificationType::ADMIN,
			self::GROUP,
			static fn(): string => __( 'Designer product could not be put in the shop', 'merchboard' ),
			static fn(): string => __( 'When an approved designer product or change could not be put in the shop. It can be tried again under Designs.', 'merchboard' ),
			true,
			false,
			false,
			DesignerMenu::LINK_DESIGNS,
			array_merge( self::sample(), array( 'reason' => 'prices_excl_tax' ) ),
			/* translators: 1: product title, 2: creator name. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s by %2$s could not be put in the shop.', 'merchboard' ), $d->text( 'title' ), $d->text( 'creator' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: product title. */
				sprintf( __( '%s could not be put in the shop', 'merchboard' ), $d->text( 'title' ) ),
				__( 'A designer product could not be put in the shop', 'merchboard' ),
				array( __( 'An approved design could not be put in the shop. Nothing in the shop changed for it. Fix the cause and choose "Try again" under Designs.', 'merchboard' ) ),
				array(
					array( __( 'Creator', 'merchboard' ), $d->text( 'creator' ) ),
					array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Reason', 'merchboard' ), self::reason( $d->text( 'reason' ) ) ),
				),
				null,
				null,
				__( 'Open Designs', 'merchboard' ),
				'',
				__( 'This message was sent by Merch Dashboard.', 'merchboard' ),
				false
			)
		);
	}

	/**
	 * Printful or Gelato could not make the mockups of a submitted design.
	 */
	private static function mockups_failed(): NotificationType {
		return new NotificationType(
			self::MOCKUPS_FAILED,
			NotificationType::ADMIN,
			self::GROUP,
			static fn(): string => __( 'Mockups could not be made', 'merchboard' ),
			static fn(): string => __( 'When Printful or Gelato could not make the mockups of a submitted design. The mockups the creator\'s browser made stay, and the design can still be approved.', 'merchboard' ),
			true,
			false,
			false,
			DesignerMenu::LINK_DESIGNS,
			array_merge(
				self::sample(),
				array(
					'reason'   => PrintfulException::FAILED,
					'provider' => 'Printful',
				)
			),
			/* translators: 1: Printful or Gelato, 2: product title, 3: creator name. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s could not make the mockups of %2$s by %3$s.', 'merchboard' ), self::provider( $d ), $d->text( 'title' ), $d->text( 'creator' ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: product title. */
				sprintf( __( 'Mockups of %s could not be made', 'merchboard' ), $d->text( 'title' ) ),
				/* translators: %s: Printful or Gelato. */
				sprintf( __( '%s could not make the mockups', 'merchboard' ), self::provider( $d ) ),
				/* translators: %s: Printful or Gelato. */
				array( sprintf( __( '%s could not make the mockups of a design waiting for approval. The mockups the creator\'s browser made are used instead; check them under Designs before you approve.', 'merchboard' ), self::provider( $d ) ) ),
				array(
					array( __( 'Creator', 'merchboard' ), $d->text( 'creator' ) ),
					array( __( 'Product', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Reason', 'merchboard' ), self::reason( $d->text( 'reason' ) ) ),
				),
				null,
				null,
				__( 'Open Designs', 'merchboard' ),
				'',
				__( 'This message was sent by Merch Dashboard.', 'merchboard' ),
				false
			)
		);
	}

	/**
	 * Printful or Gelato could not import a base product from its catalog (review 30.15).
	 */
	private static function import_failed(): NotificationType {
		return new NotificationType(
			self::IMPORT_FAILED,
			NotificationType::ADMIN,
			self::GROUP,
			static fn(): string => __( 'Base product could not be imported', 'merchboard' ),
			static fn(): string => __( 'When the photos and print areas of a base product picked in Printful\'s or Gelato\'s catalog could not be imported. It can be tried again under Base products.', 'merchboard' ),
			true,
			false,
			false,
			DesignerMenu::LINK_BASES,
			array(
				'title'    => 'Stream tee',
				'reason'   => DesignerException::IMPORT_TIMEOUT,
				'provider' => 'Gelato',
			),
			/* translators: 1: base product name, 2: Printful or Gelato. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s could not be imported from %2$s.', 'merchboard' ), $d->text( 'title' ), self::provider( $d ) ),
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				/* translators: %s: base product name. */
				sprintf( __( '%s could not be imported', 'merchboard' ), $d->text( 'title' ) ),
				/* translators: %s: Printful or Gelato. */
				sprintf( __( 'A base product could not be imported from %s', 'merchboard' ), self::provider( $d ) ),
				array( __( 'The base product stays a draft without photos. Open it under Base products to see the reason and the provider\'s answer, and choose "Try again".', 'merchboard' ) ),
				array(
					array( __( 'Base product', 'merchboard' ), $d->text( 'title' ) ),
					array( __( 'Reason', 'merchboard' ), self::reason( $d->text( 'reason' ) ) ),
				),
				null,
				null,
				__( 'Open Base products', 'merchboard' ),
				'',
				__( 'This message was sent by Merch Dashboard.', 'merchboard' ),
				false
			)
		);
	}

	/**
	 * The provider of a mockups notification (Printful before step 30.13).
	 *
	 * @param NotificationData $d Data.
	 */
	private static function provider( NotificationData $d ): string {
		return in_array( $d->text( 'provider' ), array( 'Gelato', 'Prodigi', 'Printify' ), true ) ? $d->text( 'provider' ) : 'Printful';
	}

	/**
	 * Why an apply failed, in words.
	 *
	 * @param string $reason Code (a DesignerException reason or "error").
	 */
	public static function reason( string $reason ): string {
		return match ( $reason ) {
			DesignerException::PRICES_EXCL_TAX      => __( 'The shop enters prices excluding VAT (WooCommerce → Settings → Tax); designer prices include VAT.', 'merchboard' ),
			DesignerException::BASE_UNKNOWN         => __( 'The base product no longer exists.', 'merchboard' ),
			DesignerException::NOT_DESIGNER_PRODUCT => __( 'The product in the shop is no longer the designer product (changed or deleted in WooCommerce).', 'merchboard' ),
			'creator'                               => __( 'The creator is no longer active.', 'merchboard' ),
			'link'                                  => __( 'The product could not be linked to the creator.', 'merchboard' ),
			'reprice'                               => __( 'The new base price could not be written to the product; it keeps its earlier price.', 'merchboard' ),
			PrintfulException::NOT_CONFIGURED       => __( 'Printful is switched off or has no API token (Settings → Product designer).', 'merchboard' ),
			PrintfulException::UNAUTHORIZED         => __( 'Printful refused the API token. Enter a new one under Settings → Product designer.', 'merchboard' ),
			PrintfulException::NOT_FOUND            => __( 'Printful does not know the product.', 'merchboard' ),
			PrintfulException::INVALID              => __( 'Printful answered with something that cannot be used.', 'merchboard' ),
			PrintfulException::FAILED              => __( 'Printful could not be reached or answered with an error.', 'merchboard' ),
			PrintfulException::V2_REQUIRED         => __( 'An all-over product can only be imported through Printful\'s newest API, which failed. Please try again later.', 'merchboard' ),
			'task'                                  => __( 'Printful could not make a mockup (or took too long).', 'merchboard' ),
			'queue'                                 => __( 'The mockups could not be queued (Action Scheduler is not available).', 'merchboard' ),
			GelatoException::NOT_CONFIGURED         => __( 'Gelato is switched off or has no API key or store id (Settings → Product designer).', 'merchboard' ),
			GelatoException::UNAUTHORIZED           => __( 'Gelato refused the API key. Enter a new one under Settings → Product designer.', 'merchboard' ),
			GelatoException::NOT_FOUND              => __( 'Gelato does not know the template or the product.', 'merchboard' ),
			GelatoException::INVALID                => __( 'Gelato answered with something that cannot be used.', 'merchboard' ),
			GelatoException::FAILED                 => __( 'Gelato could not be reached or answered with an error.', 'merchboard' ),
			'gelato_task'                           => __( 'Gelato could not make the product\'s images (or took too long).', 'merchboard' ),
			ProdigiException::NOT_CONFIGURED        => __( 'Prodigi is switched off or has no API key (Settings → Product designer).', 'merchboard' ),
			ProdigiException::UNAUTHORIZED          => __( 'Prodigi refused the API key. Enter a new one under Settings → Product designer.', 'merchboard' ),
			ProdigiException::NOT_FOUND             => __( 'Prodigi does not know the product.', 'merchboard' ),
			ProdigiException::INVALID               => __( 'Prodigi answered with something that cannot be used.', 'merchboard' ),
			ProdigiException::FAILED                => __( 'Prodigi could not be reached or answered with an error.', 'merchboard' ),
			ProdigiException::NO_SKUS               => __( 'Prodigi\'s catalogue lists no SKUs for the product.', 'merchboard' ),
			ProdigiException::NO_MOCKUPS            => __( 'No variant of the Prodigi product has mockups by the mockup list.', 'merchboard' ),
			PrintifyException::NOT_CONFIGURED       => __( 'Printify is switched off or has no access token (Settings → Product designer).', 'merchboard' ),
			PrintifyException::UNAUTHORIZED         => __( 'Printify refused the access token. Enter a new one under Settings → Product designer.', 'merchboard' ),
			PrintifyException::NOT_FOUND            => __( 'Printify does not know the product.', 'merchboard' ),
			PrintifyException::INVALID              => __( 'Printify answered with something that cannot be used.', 'merchboard' ),
			PrintifyException::FAILED               => __( 'Printify could not be reached or answered with an error.', 'merchboard' ),
			'prodigi_task'                          => __( 'Prodigi could not make the mockups (or took too long).', 'merchboard' ),
			'printify_task'                         => __( 'Printify could not make the mockups (or took too long).', 'merchboard' ),
			DesignerException::IMPORT_RENDER        => __( 'The provider could not render the product; its own message is shown on the base product.', 'merchboard' ),
			DesignerException::IMPORT_TIMEOUT       => __( 'The provider took too long to render the product.', 'merchboard' ),
			DesignerException::IMPORT_NO_AREA       => __( 'The print areas could not be found on the provider\'s photos.', 'merchboard' ),
			DesignerException::IMPORT_NO_PHOTOS     => __( 'The provider gave no photos of the same side to compare. "Show the provider\'s answer" shows what it sent.', 'merchboard' ),
			DesignerException::IMPORT_IMAGE         => __( 'A photo from the provider could not be read.', 'merchboard' ),
			DesignerException::IMPORT_GD            => __( 'The server cannot measure images (the PHP extension GD is missing).', 'merchboard' ),
			DesignerException::IMPORT_QUEUE         => __( 'The import could not be queued (Action Scheduler is not available).', 'merchboard' ),
			DesignerException::NOT_AUTHORIZED       => __( 'The administrator who started it may no longer manage the product designer.', 'merchboard' ),
			default                                 => __( 'A technical error; the log has the details.', 'merchboard' ),
		};
	}

	/**
	 * A new designer product waits for approval.
	 */
	private static function submitted(): NotificationType {
		return self::admin_type(
			self::SUBMITTED,
			static fn(): string => __( 'New designer product to approve', 'merchboard' ),
			static fn(): string => __( 'When a creator sends a new designer product for approval.', 'merchboard' ),
			/* translators: 1: creator name, 2: product title. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s sent the new product %2$s for approval.', 'merchboard' ), $d->text( 'creator' ), $d->text( 'title' ) ),
			/* translators: %s: creator name. */
			static fn( NotificationData $d ): string => sprintf( __( 'New designer product from %s to approve', 'merchboard' ), $d->text( 'creator' ) ),
			static fn(): string => __( 'A creator designed a new product. It is not in the shop until you approve it.', 'merchboard' )
		);
	}

	/**
	 * A creator wished for a new product (phase 75).
	 */
	private static function wish_submitted(): NotificationType {
		return self::admin_type(
			self::WISH_SUBMITTED,
			static fn(): string => __( 'New product wish', 'merchboard' ),
			static fn(): string => __( 'When a creator wishes for a new product to design on.', 'merchboard' ),
			/* translators: 1: creator name, 2: the kind of product wished for. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s wished for a new product: %2$s.', 'merchboard' ), $d->text( 'creator' ), $d->text( 'title' ) ),
			/* translators: %s: creator name. */
			static fn( NotificationData $d ): string => sprintf( __( 'New product wish from %s', 'merchboard' ), $d->text( 'creator' ) ),
			static fn(): string => __( 'A creator wished for a new product to design on. Answer it on Proposals → Product wishes; the creator sees your answer.', 'merchboard' ),
			ProductWishesPage::SLUG,
			array(
				'creator' => 'Nova',
				'title'   => 'Zip hoodie',
			),
			static fn(): string => __( 'Wish', 'merchboard' ),
			static fn(): string => __( 'Open product wishes', 'merchboard' )
		);
	}

	/**
	 * A change of a designer product in the shop waits for approval.
	 */
	private static function change_submitted(): NotificationType {
		return self::admin_type(
			self::CHANGE_SUBMITTED,
			static fn(): string => __( 'Designer product change to approve', 'merchboard' ),
			static fn(): string => __( 'When a creator sends a change of a designer product in the shop for approval. The shop keeps the approved version until you approve the change.', 'merchboard' ),
			/* translators: 1: creator name, 2: product title. */
			static fn( NotificationData $d ): string => sprintf( __( '%1$s sent a change of %2$s for approval.', 'merchboard' ), $d->text( 'creator' ), $d->text( 'title' ) ),
			/* translators: %s: creator name. */
			static fn( NotificationData $d ): string => sprintf( __( 'Designer product change from %s to approve', 'merchboard' ), $d->text( 'creator' ) ),
			static fn(): string => __( 'A creator changed a designer product in the shop. The shop keeps the approved version until you approve the change.', 'merchboard' )
		);
	}

	/**
	 * An administrator type: e-mail only, a plain message with the facts and
	 * a button to Designs.
	 *
	 * @param string                     $key       Key.
	 * @param Closure                    $label     Admin name (also the e-mail's heading).
	 * @param Closure                    $describe  When it is sent.
	 * @param Closure                    $text      One-line summary.
	 * @param Closure                    $subject   E-mail subject.
	 * @param Closure                    $paragraph E-mail text.
	 * @param string                     $link      The admin page's slug.
	 * @param array<string, string>|null $sample Sample data (null: a product's).
	 * @param Closure|null               $title  The name of the title line (null: Product).
	 * @param Closure|null               $button The button's text (null: Open Designs).
	 *
	 * @phpstan-param Closure(): string $label
	 * @phpstan-param Closure(): string $describe
	 * @phpstan-param Closure(NotificationData): string $text
	 * @phpstan-param Closure(NotificationData): string $subject
	 * @phpstan-param Closure(): string $paragraph
	 * @phpstan-param (Closure(): string)|null $title
	 * @phpstan-param (Closure(): string)|null $button
	 */
	private static function admin_type( string $key, Closure $label, Closure $describe, Closure $text, Closure $subject, Closure $paragraph, string $link = DesignerMenu::LINK_DESIGNS, ?array $sample = null, ?Closure $title = null, ?Closure $button = null ): NotificationType {
		return new NotificationType(
			$key,
			NotificationType::ADMIN,
			self::GROUP,
			$label,
			$describe,
			true,
			false,
			false,
			$link,
			$sample ?? self::sample(),
			$text,
			static fn( NotificationData $d ): EmailMessage => new EmailMessage(
				$subject( $d ),
				$label(),
				array( $paragraph() ),
				array_values(
					array_filter(
						array(
							array( __( 'Creator', 'merchboard' ), $d->text( 'creator' ) ),
							array( null === $title ? __( 'Product', 'merchboard' ) : $title(), $d->text( 'title' ) ),
							array( __( 'Customer price incl. VAT', 'merchboard' ), $d->money( 'price' ) ),
						),
						static fn( array $line ): bool => '' !== $line[1]
					)
				),
				null,
				null,
				null === $button ? __( 'Open Designs', 'merchboard' ) : $button(),
				'',
				__( 'This message was sent by Merch Dashboard.', 'merchboard' ),
				false
			)
		);
	}
}
