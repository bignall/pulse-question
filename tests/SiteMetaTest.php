<?php
/**
 * Unit tests for keeping members' choices apart on a multisite network (WordPress is stubbed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Members\Members;
use PulseQuestion\Members\SiteMeta;
use PulseQuestion\Settings;
use PulseQuestionMembersStub as Wp;
use PulseQuestionPostsStub as Options;

require_once __DIR__ . '/stubs/wp-members.php';

final class SiteMetaTest extends TestCase {

	private const USER = 7;

	protected function setUp(): void {
		Options::reset();
		Wp::reset();
		Options::$options[ Settings::OPTION ] = array( 'list_provider' => 'none' );
		( new \ReflectionProperty( Settings::class, 'store' ) )->setValue( null, null );
		$_POST = array();
	}

	protected function tearDown(): void {
		Wp::reset();
		$_POST = array();
	}

	public function testASingleSiteKeepsThePlainKeys(): void {
		Members::join( self::USER, true );
		self::assertArrayHasKey( Members::META_JOINED, Wp::$meta[ self::USER ] );
		self::assertTrue( Members::hasJoined( self::USER ) );
	}

	public function testJoiningOneSiteIsNotJoiningAnother(): void {
		Wp::$site = 2;
		Members::join( self::USER, false );
		self::assertTrue( Members::hasJoined( self::USER ) );
		self::assertArrayNotHasKey( Members::META_JOINED, Wp::$meta[ self::USER ] );

		Wp::$site = 3;
		self::assertFalse( Members::hasJoined( self::USER ) );
		self::assertFalse( Members::wasAsked( self::USER ) );
	}

	public function testLeavingOneSiteKeepsTheOther(): void {
		Wp::$site = 2;
		Members::join( self::USER, false );
		Wp::$site = 3;
		Members::join( self::USER, false );
		SiteMeta::delete( self::USER, Members::META_JOINED );
		self::assertFalse( Members::hasJoined( self::USER ) );
		Wp::$site = 2;
		self::assertTrue( Members::hasJoined( self::USER ) );
	}

	public function testWaitingChoicesGoThroughOnTheirOwnSiteOnly(): void {
		Wp::$site = 2;
		Members::defer( self::USER, false, true );
		Wp::$site = 3;
		Members::confirmEmail( self::USER );
		self::assertFalse( Members::hasJoined( self::USER ) );
		Wp::$site = 2;
		self::assertFalse( Members::hasJoined( self::USER ) );
		Members::confirmEmail( self::USER );
		self::assertTrue( Members::hasJoined( self::USER ) );
	}

	public function testAProvedAddressCountsEverywhere(): void {
		Wp::$site = 2;
		Members::confirmEmail( self::USER );
		Wp::$site = 3;
		self::assertTrue( Members::emailConfirmed( self::USER ) );
	}

	public function testPostedChoices(): void {
		self::assertSame( '', Members::postedChoices() );
		$_POST = array( 'pulse_question_join' => '1' );
		self::assertSame( '', Members::postedChoices() ); // The boxes weren't in the form.
		$_POST['pulse_question_join_offered'] = '1';
		self::assertSame( 'l', Members::postedChoices() );
		$_POST['pulse_question_marketing'] = '1';
		self::assertSame( 'lm', Members::postedChoices() );
	}
}
