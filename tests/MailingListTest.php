<?php
/**
 * Unit tests for telling new contacts from ones FluentCRM already has as subscribed, and for where
 * the sign-up form sends each (WordPress and FluentCRM are stubbed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PulseQuestion\Members\MailingList;
use PulseQuestion\Members\Members;
use PulseQuestion\Settings;
use PulseQuestionHttpStub as Http;
use PulseQuestionMembersStub as Wp;
use PulseQuestionPostsStub as Options;

require_once __DIR__ . '/stubs/wp-members.php';

final class MailingListTest extends TestCase {

	private const USER = 7;
	private const PAGE = 'https://cats.example.org/email-confirmed/';
	private const HOME = 'https://cats.example.org/?joined=1';

	protected function setUp(): void {
		Http::reset();
		Options::reset();
		Wp::reset();
		$_POST = array();
		( new \ReflectionProperty( MailingList::class, 'statuses' ) )->setValue( null, array() );
		Wp::$users[ self::USER ] = (object) array(
			'user_email' => 'ana@example.com',
			'first_name' => '',
			'last_name'  => '',
		);
		$this->provider( 'fluentcrm_remote' );
	}

	protected function tearDown(): void {
		$_POST = array();
	}

	private function provider( string $provider ): void {
		Options::$options[ Settings::OPTION ] = array(
			'list_provider'        => $provider,
			'list_ids'             => '11',
			'list_tag_ids'         => '25',
			'list_remote_url'      => 'https://crm.example.net',
			'list_remote_user'     => 'cats',
			'list_remote_password' => 'secret',
		);
		( new \ReflectionProperty( Settings::class, 'store' ) )->setValue( null, null );
	}

	/** FluentCRM's answer to POST /fluent-crm/v2/subscribers (3.3.7). */
	private function answer( string $status, string $action = 'updated' ): void {
		Http::$responses[] = Http::response(
			200,
			array(
				'message'     => 'The contact has been ' . $action . '.',
				'contact'     => array(
					'id'     => 42,
					'email'  => 'ana@example.com',
					'status' => $status,
				),
				'action_type' => $action,
			)
		);
	}

	/** Submit the sign-up form and return where the visitor goes. */
	private function signUp( ?string $page = self::PAGE, bool $box = true ): string {
		$_POST = array( 'pulse_question_join_offered' => '1' );
		if ( $box ) {
			$_POST['pulse_question_join'] = '1';
		}
		if ( null !== $page ) {
			$_POST[ Members::CONFIRMED_FIELD ] = $page;
		}
		Members::signedUp( self::USER );
		$location = self::HOME;
		foreach ( Wp::$added['wp_redirect'] ?? array() as $filter ) {
			$location = $filter( $location );
		}
		return $location;
	}

	public function testAnExistingSubscribedContactIsConfirmed(): void {
		$this->answer( 'subscribed' );
		$this->assertTrue( MailingList::subscribe( self::USER, false ) );
		$this->assertTrue( MailingList::isConfirmed( self::USER ) );
		$sent = json_decode( Http::$requests[0]['args']['body'], true );
		$this->assertSame( 'pending', $sent['status'] );
		$this->assertTrue( $sent['double_optin'] );
	}

	public function testANewContactIsNotConfirmed(): void {
		$this->answer( 'pending', 'created' );
		$this->assertTrue( MailingList::subscribe( self::USER, false ) );
		$this->assertFalse( MailingList::isConfirmed( self::USER ) );
		$this->assertTrue( MailingList::history()[0]['ok'] );
	}

	public function testAnAnswerWithoutAStatusStillCountsAsAdded(): void {
		Http::$responses[] = Http::response( 200, array( 'id' => 42 ) );
		$this->assertTrue( MailingList::subscribe( self::USER, false ) );
		$this->assertFalse( MailingList::isConfirmed( self::USER ) );
	}

	public function testAFailureIsNotConfirmedAndIsRetriedLater(): void {
		$this->answer( 'subscribed' );
		MailingList::subscribe( self::USER, false );
		Http::$responses[] = Http::response( 500, array( 'message' => 'Down' ) );
		$this->assertFalse( MailingList::subscribe( self::USER, false ) );
		$this->assertFalse( MailingList::isConfirmed( self::USER ) );
		$this->assertSame( 'list', get_user_meta( self::USER, MailingList::META_PENDING, true ) );
		$this->assertFalse( MailingList::history()[0]['ok'] );
		$this->assertStringContainsString( 'Down', MailingList::history()[0]['error'] );
	}

	public function testFluentCrmOnThisSite(): void {
		$this->provider( 'fluentcrm' );
		Wp::$crm = static fn () => Wp::subscriber( 'subscribed' );
		$this->assertTrue( MailingList::subscribe( self::USER, false ) );
		$this->assertTrue( MailingList::isConfirmed( self::USER ) );
		$this->assertSame( 0, Wp::$optins );

		Wp::$crm = static fn () => Wp::subscriber( 'pending' );
		$this->assertTrue( MailingList::subscribe( self::USER, false ) );
		$this->assertFalse( MailingList::isConfirmed( self::USER ) );
		$this->assertSame( 1, Wp::$optins );

		Wp::$crm = static fn () => throw new \RuntimeException();
		$this->assertFalse( MailingList::subscribe( self::USER, false ) );
		$this->assertSame( 'RuntimeException', MailingList::history()[0]['error'] );
	}

	public function testConfirmedPeopleGoToTheConfirmationPage(): void {
		$this->answer( 'subscribed' );
		$this->assertSame( self::PAGE, $this->signUp() );
	}

	public function testNewPeopleAreToldToCheckTheirInbox(): void {
		$this->answer( 'pending', 'created' );
		$this->assertSame( self::HOME, $this->signUp() );
	}

	public function testAFailedSignUpGoesWhereItDid(): void {
		$this->assertSame( self::HOME, $this->signUp() );
	}

	public function testWithoutTheBoxNothingIsSent(): void {
		$this->assertSame( self::HOME, $this->signUp( self::PAGE, false ) );
		$this->assertSame( array(), Http::$requests );
	}

	/** @return array<string, array{string|null}> */
	public static function unusablePages(): array {
		return array(
			'form without the field' => array( null ),
			'empty'                  => array( '' ),
			'another site'           => array( 'https://evil.example.com/' ),
			'not a web address'      => array( 'javascript:alert(1)' ),
		);
	}

	#[DataProvider( 'unusablePages' )]
	public function testOnlyAPageOnThisSiteIsUsed( ?string $page ): void {
		$this->answer( 'subscribed' );
		$this->assertSame( self::HOME, $this->signUp( $page ) );
	}
}
