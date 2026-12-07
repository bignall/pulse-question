<?php
/**
 * Unit tests for answering with just an email: the name shown and the rate limits
 * (plain PHP, no WordPress needed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Members\Guests;
use PulseQuestion\Members\RateLimit;

final class GuestsTest extends TestCase {

	public function testTheTypedNameIsShown(): void {
		$this->assertSame( 'Ana B', Guests::displayName( "  Ana \t B ", 'ana@example.com' ) );
	}

	public function testNoNameShowsTheStartOfTheAddress(): void {
		$this->assertSame( 'jo.smith', Guests::displayName( '', 'jo.smith@example.com' ) );
		$this->assertSame( 'jo', Guests::displayName( '   ', 'jo@example.com' ) );
	}

	public function testANameThatIsAnAddressShowsOnlyItsStart(): void {
		$this->assertSame( 'someone', Guests::displayName( 'someone@example.org', 'jo@example.com' ) );
	}

	public function testLongNamesAreCut(): void {
		$this->assertSame( 50, mb_strlen( Guests::displayName( str_repeat( 'é', 80 ), 'jo@example.com' ) ) );
	}

	public function testRateLimitCountsOnlyTheWindow(): void {
		$now  = 10000;
		$hits = array( $now - 4000, $now - 100, $now - 50 );

		$this->assertSame( array( $now - 100, $now - 50 ), RateLimit::prune( $hits, $now, 3600 ) );
		$this->assertTrue( RateLimit::allows( $hits, $now, 3600, 3 ) );
		$this->assertFalse( RateLimit::allows( array_merge( $hits, array( $now - 10 ) ), $now, 3600, 3 ) );
		$this->assertTrue( RateLimit::allows( array(), $now, 3600, 1 ) );
	}
}
