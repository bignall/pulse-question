<?php
/**
 * Unit tests for Pills::filled (plain PHP, no WordPress needed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Admin\Pills;

final class PillsTest extends TestCase {

	public function testTextCounts(): void {
		$this->assertTrue( Pills::filled( '<p>A line of background.</p>' ) );
		$this->assertTrue( Pills::filled( '0' ) );
	}

	public function testEmptyMarkupDoesNot(): void {
		$this->assertFalse( Pills::filled( '' ) );
		$this->assertFalse( Pills::filled( "<p>&nbsp;</p>\n<p> </p>" ) );
	}
}
