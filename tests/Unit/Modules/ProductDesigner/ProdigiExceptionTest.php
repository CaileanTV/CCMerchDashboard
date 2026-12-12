<?php
/**
 * Tests for which failed Prodigi calls are asked again (step 79.4, ADR-140).
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Tests\Unit\Modules\ProductDesigner;

use MerchBoard\Modules\ProductDesigner\Providers\ProdigiException;
use MerchBoard\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass( ProdigiException::class )]
final class ProdigiExceptionTest extends TestCase {

	public function test_no_answer_a_5xx_a_429_and_a_409_are_asked_again(): void {
		self::assertTrue( ( new ProdigiException( ProdigiException::FAILED, 0, 'GET /x', '', true ) )->retryable(), 'A timeout.' );
		self::assertTrue( ( new ProdigiException( ProdigiException::FAILED, 0, 'GET /x', '', false, 503 ) )->retryable() );
		self::assertTrue( ( new ProdigiException( ProdigiException::RATE_LIMITED, 30 ) )->retryable() );
		self::assertTrue( ( new ProdigiException( ProdigiException::NOT_READY ) )->retryable() );
	}

	public function test_a_refusal_or_a_bad_request_is_final(): void {
		self::assertFalse( ( new ProdigiException( ProdigiException::FAILED, 0, 'POST /x', '', false, 400 ) )->retryable() );
		self::assertFalse( ( new ProdigiException( ProdigiException::UNAVAILABLE, 0, '', '', false, 422 ) )->retryable() );
		self::assertFalse( ( new ProdigiException( ProdigiException::UNAUTHORIZED ) )->retryable() );
		self::assertFalse( ( new ProdigiException( ProdigiException::NOT_CONFIGURED ) )->retryable() );
	}
}
