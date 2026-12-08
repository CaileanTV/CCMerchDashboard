<?php
/**
 * A creator's wish for a new blank product.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Wishes;

defined( 'ABSPATH' ) || exit;

/**
 * One row of `merchboard_product_wishes` (phase 75, ADR-135). Times are UTC
 * `Y-m-d H:i:s`.
 */
final class ProductWish {

	/**
	 * Constructor.
	 *
	 * @param int         $id           Id.
	 * @param int         $creator_id   The creator who wished for it.
	 * @param string      $product_type The kind of product.
	 * @param string      $description  The creator's description.
	 * @param string|null $link         An https link to a product like it.
	 * @param string|null $image        Private designer file name.
	 * @param string|null $image_mime   Its type.
	 * @param string      $status       One of ProductWishes::STATUSES.
	 * @param string|null $note         The administrator's answer.
	 * @param int|null    $group_id     The wish this one is the same as.
	 * @param int|null    $base_id      The blank product it is made as.
	 * @param string      $created_at   Sent (UTC).
	 * @param string|null $done_at      Made (UTC).
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $creator_id,
		public readonly string $product_type,
		public readonly string $description,
		public readonly ?string $link,
		public readonly ?string $image,
		public readonly ?string $image_mime,
		public readonly string $status,
		public readonly ?string $note,
		public readonly ?int $group_id,
		public readonly ?int $base_id,
		public readonly string $created_at,
		public readonly ?string $done_at
	) {
	}

	/**
	 * The wish its group is named by: itself, or the one it is the same as.
	 */
	public function primary(): int {
		return $this->group_id ?? $this->id;
	}
}
