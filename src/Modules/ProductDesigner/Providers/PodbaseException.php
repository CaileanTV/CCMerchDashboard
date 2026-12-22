<?php
/**
 * A refused or failed Podbase call.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Providers;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Why a Podbase call did not give a result (ADR-147). Messages and contexts
 * never hold the API key.
 */
final class PodbaseException extends RuntimeException {

	/** Podbase is switched off or has no key. */
	public const NOT_CONFIGURED = 'podbase_not_configured';

	/** The key was refused (401/403). */
	public const UNAUTHORIZED = 'podbase_unauthorized';

	/** Too many calls (429, more than 100 a minute): try again after retry_after seconds. */
	public const RATE_LIMITED = 'podbase_rate_limited';

	/** No answer, another status or an unreadable answer. */
	public const FAILED = 'podbase_failed';

	/** An answer that is not what we accept. */
	public const INVALID = 'podbase_invalid';

	/**
	 * Constructor.
	 *
	 * @param string $reason      Reason constant.
	 * @param int    $retry_after Seconds to wait (rate limited).
	 * @param string $call        The refused call, for the administrator.
	 * @param string $detail      Podbase's own error message, shortened (never holds the key).
	 */
	public function __construct( private string $reason, public readonly int $retry_after = 0, public readonly string $call = '', public readonly string $detail = '' ) {
		parent::__construct( 'Podbase call failed: ' . $reason );
	}

	/**
	 * The reason constant.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
