<?php
/**
 * Unit tests for LinkTokens, the one-time tokens in emailed links (plain PHP, no WordPress needed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Members\LinkTokens;

final class LinkTokensTest extends TestCase {

	public function testATokenIsFoundUntilItExpires(): void {
		[ $token, $record ] = LinkTokens::create( 1000, 60, array( 'p' => 'login' ) );
		$records            = LinkTokens::add( array(), $record, 1000 );

		$this->assertSame( 0, LinkTokens::find( $records, $token, 1059 ) );
		$this->assertNull( LinkTokens::find( $records, $token, 1060 ) );
		$this->assertSame( 'login', $records[0]['p'] );
	}

	public function testOnlyAHashIsKept(): void {
		[ $token, $record ] = LinkTokens::create( 1000, 60 );

		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{32}$/', $token );
		$this->assertNotContains( $token, $record );
		$this->assertSame( hash( 'sha256', $token ), $record['h'] );
	}

	public function testWrongOrEmptyTokensAreNotFound(): void {
		[ , $record ] = LinkTokens::create( 1000, 60 );
		$records      = array( $record );

		$this->assertNull( LinkTokens::find( $records, 'not-the-token', 1001 ) );
		$this->assertNull( LinkTokens::find( $records, '', 1001 ) );
		$this->assertNull( LinkTokens::find( array( 'junk', array( 'h' => 'x' ) ), 'x', 1001 ) );
	}

	public function testATokenWorksOnce(): void {
		[ $first, $a ]  = LinkTokens::create( 1000, 60 );
		[ $second, $b ] = LinkTokens::create( 1000, 60 );
		$records        = LinkTokens::add( LinkTokens::add( array(), $a, 1000 ), $b, 1000 );

		$records = LinkTokens::spend( $records, (int) LinkTokens::find( $records, $first, 1001 ), 1001 );

		$this->assertNull( LinkTokens::find( $records, $first, 1001 ) );
		$this->assertSame( 0, LinkTokens::find( $records, $second, 1001 ) );
	}

	public function testOldAndExpiredRecordsAreDropped(): void {
		$records = array();
		$tokens  = array();
		for ( $i = 0; $i < LinkTokens::MAX + 2; $i++ ) {
			[ $tokens[], $record ] = LinkTokens::create( 1000, 60 );
			$records               = LinkTokens::add( $records, $record, 1000 );
		}
		$this->assertCount( LinkTokens::MAX, $records );
		$this->assertNull( LinkTokens::find( $records, $tokens[0], 1001 ) );
		$this->assertNotNull( LinkTokens::find( $records, $tokens[ LinkTokens::MAX + 1 ], 1001 ) );

		[ , $late ] = LinkTokens::create( 2000, 60 );
		$this->assertCount( 1, LinkTokens::add( $records, $late, 2000 ) );
	}
}
