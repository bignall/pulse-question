<?php
/**
 * Unit tests for Migrations::unescape (plain PHP, no WordPress needed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Migrations;

final class MigrationsTest extends TestCase {

	public function testUndoesAnyNumberOfLayers(): void {
		$text = "I don't \"get\" R&D <em>it</em>";
		$bad  = $text;
		for ( $i = 0; $i < 4; $i++ ) {
			$bad = htmlspecialchars( $bad, ENT_QUOTES );
			$this->assertSame( $text, Migrations::unescape( $bad ) );
		}
	}

	public function testLeavesOrdinaryTextAlone(): void {
		foreach ( array( "Don't & won't", 'Salt &amp; pepper', 'Use &lt;b&gt; for bold', 'It&#8217;s', '' ) as $text ) {
			$this->assertSame( $text, Migrations::unescape( $text ) );
		}
	}
}
