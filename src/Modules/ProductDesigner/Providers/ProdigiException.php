<?php
/**
 * A refused or failed Prodigi call.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Why a Prodigi call did not give a result (ADR-084). Messages and contexts
 * never hold the API key.
 */
final class ProdigiException extends RuntimeException {

	/** Prodigi is switched off or has no key. */
	public const NOT_CONFIGURED = 'prodigi_not_configured';

	/** The key was refused (401/403). */
	public const UNAUTHORIZED = 'prodigi_unauthorized';

	/** The product, asset or mockup does not exist (404). */
	public const NOT_FOUND = 'prodigi_not_found';

	/** Too many calls (429): try again after retry_after seconds. */
	public const RATE_LIMITED = 'prodigi_rate_limited';

	/** No answer, another status or an unreadable answer. */
	public const FAILED = 'prodigi_failed';

	/** The asset's previews are still being made (409 `asset_not_ready`): try again in a few seconds. */
	public const NOT_READY = 'prodigi_not_ready';

	/** Prodigi has no mockup of this variant and print area (422 `mockup_unavailable`). */
	public const UNAVAILABLE = 'prodigi_unavailable';

	/** A download or answer that is not what we accept. */
	public const INVALID = 'prodigi_invalid';

	/** Prodigi's catalogue lists no SKU with a print area for this product (phase 78): nothing to make. */
	public const NO_SKUS = 'prodigi_no_skus';

	/** No SKU of the product has mockups by the owner's list (step 79.2, ADR-138): it cannot be a base product. */
	public const NO_MOCKUPS = 'prodigi_no_mockups';

	/** Step 79.3 (ADR-139): none of the ticked variants is made in the chosen places. */
	public const NO_REGION = 'prodigi_no_region';

	/**
	 * Constructor.
	 *
	 * @param string $reason      Reason constant.
	 * @param int    $retry_after Seconds to wait (rate limited).
	 * @param string $call        The refused call, for the administrator.
	 * @param string $detail      Prodigi's own error message, shortened (never holds the key).
	 * @param bool   $unreachable No answer came at all (a timeout or a dropped connection, with FAILED): worth trying again (phase 64).
	 * @param int    $status      The HTTP status of a FAILED answer (step 79.4); 0 when none.
	 */
	public function __construct( private string $reason, public readonly int $retry_after = 0, public readonly string $call = '', public readonly string $detail = '', public readonly bool $unreachable = false, public readonly int $status = 0 ) {
		parent::__construct( 'Prodigi call failed: ' . $reason );
	}

	/**
	 * Whether the same call may well work later (step 79.4, ADR-140): no
	 * answer, a 5xx, a 429 or an asset not ready yet (409).
	 */
	public function retryable(): bool {
		return $this->unreachable || $this->status >= 500 || in_array( $this->reason, array( self::RATE_LIMITED, self::NOT_READY ), true );
	}

	/**
	 * The reason constant.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
