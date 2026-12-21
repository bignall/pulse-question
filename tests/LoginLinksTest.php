<?php
/**
 * Unit tests for LoginLinks::returnable(), which picks the pages a log-in link may come back to.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Front\LoginLinks;

require_once __DIR__ . '/stubs/wp-http.php';

final class LoginLinksTest extends TestCase {

	private const HOME = 'https://pulsequestion.com/';

	public function testAPageOfTheSiteIsReturnable(): void {
		$this->assertTrue( LoginLinks::returnable( 'https://pulsequestion.com/question/which-christmas-song/', self::HOME ) );
		$this->assertTrue( LoginLinks::returnable( 'https://PulseQuestion.com/', self::HOME ) );
	}

	public function testAnotherSiteIsNot(): void {
		$this->assertFalse( LoginLinks::returnable( 'https://example.com/question/x/', self::HOME ) );
		$this->assertFalse( LoginLinks::returnable( 'https://evil.pulsequestion.com.example.com/', self::HOME ) );
		$this->assertFalse( LoginLinks::returnable( '/question/x/', self::HOME ) );
	}

	public function testLogInAndAdminPagesAreNot(): void {
		$this->assertFalse( LoginLinks::returnable( 'https://pulsequestion.com/wp-login.php?action=register', self::HOME ) );
		$this->assertFalse( LoginLinks::returnable( 'https://pulsequestion.com/wp-admin/profile.php', self::HOME ) );
		$this->assertFalse( LoginLinks::returnable( 'https://pulsequestion.com/wp-admin/admin-post.php?action=pulse_question_google', self::HOME ) );
	}
}
