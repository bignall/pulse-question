<?php
/**
 * The Anthropic client: the request it sends, retries, and the errors it reports.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Claude\Api;
use PulseQuestion\Claude\ApiException;
use PulseQuestion\Claude\Generator;
use PulseQuestionHttpStub as Http;

require_once __DIR__ . '/stubs/wp-http.php';

final class ApiTest extends TestCase {

	protected function setUp(): void {
		Http::reset();
	}

	public function testSendsTheMessagesRequest(): void {
		Http::$responses[] = Http::response(
			200,
			array(
				'stop_reason' => 'end_turn',
				'content' => array(),
			)
		);

		$message = Api::messages(
			array(
				'model' => 'claude-opus-5-5',
				'max_tokens' => 10,
			),
			array( 'server-side-fallback-2026-07-01' ),
			25,
			1
		);

		$this->assertSame( 'end_turn', $message['stop_reason'] );
		$this->assertCount( 1, Http::$requests );
		$request = Http::$requests[0];
		$this->assertSame( 'https://api.anthropic.com/v1/messages', $request['url'] );
		$this->assertSame( 'POST', $request['args']['method'] );
		$this->assertSame( 25, $request['args']['timeout'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertSame( 'test-key', $request['args']['headers']['x-api-key'] );
		$this->assertSame( '2023-06-01', $request['args']['headers']['anthropic-version'] );
		$this->assertSame( 'application/json', $request['args']['headers']['content-type'] );
		$this->assertSame( 'server-side-fallback-2026-07-01', $request['args']['headers']['anthropic-beta'] );
		$this->assertSame(
			array(
				'model' => 'claude-opus-5-5',
				'max_tokens' => 10,
			),
			json_decode( $request['args']['body'], true )
		);
	}

	public function testBaseUrlFilter(): void {
		Http::$filters['pulse_question_claude_base_url'] = 'https://gateway.example/anthropic/';
		Http::$responses[]                                = Http::response( 200, array( 'content' => array() ) );

		Api::messages( array(), array(), 10, 0 );

		$this->assertSame( 'https://gateway.example/anthropic/v1/messages', Http::$requests[0]['url'] );
		$this->assertArrayNotHasKey( 'anthropic-beta', Http::$requests[0]['args']['headers'] );
	}

	public function testRetriesOverloadThenSucceeds(): void {
		Http::$responses[] = Http::response(
			529,
			array(
				'error' => array(
					'type' => 'overloaded_error',
					'message' => 'Overloaded',
				),
			),
			array( 'retry-after' => '0' )
		);
		Http::$responses[] = Http::response( 200, array( 'content' => array() ) );

		Api::messages( array(), array(), 10, 1 );

		$this->assertCount( 2, Http::$requests );
	}

	public function testDoesNotRetryAClientError(): void {
		Http::$responses[] = Http::response(
			400,
			array(
				'error' => array(
					'type' => 'invalid_request_error',
					'message' => 'max_tokens: required',
				),
			)
		);

		try {
			Api::messages( array(), array(), 10, 2 );
			$this->fail( 'Expected an ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 400, $e->status );
			$this->assertSame( 'invalid_request_error', $e->type );
			$this->assertSame( 'max_tokens: required', $e->getMessage() );
		}
		$this->assertCount( 1, Http::$requests );
	}

	public function testShouldRetryHeaderWins(): void {
		Http::$responses[] = Http::response( 500, '', array( 'x-should-retry' => 'false' ) );

		try {
			Api::messages( array(), array(), 10, 2 );
			$this->fail( 'Expected an ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 500, $e->status );
			$this->assertSame( '', $e->getMessage() );
		}
		$this->assertCount( 1, Http::$requests );
	}

	public function testNetworkErrorHasStatusZero(): void {
		Http::$responses[] = new \WP_Error( 'http_request_failed', 'cURL error 28: timed out' );

		try {
			Api::messages( array(), array(), 10, 0 );
			$this->fail( 'Expected an ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 0, $e->status );
			$this->assertSame( 'cURL error 28: timed out', $e->getMessage() );
		}
	}

	public function testGeneratorErrorMessages(): void {
		$code = static fn ( int $status, string $message = '' ): string => Generator::apiError( new ApiException( $message, $status ) )->get_error_code();

		$this->assertSame( 'pulse_question_claude_connect', $code( 0, 'timed out' ) );
		$this->assertSame( 'pulse_question_claude_auth', $code( 401 ) );
		$this->assertSame( 'pulse_question_claude_rate', $code( 429 ) );
		$this->assertSame( 'pulse_question_claude_busy', $code( 529 ) );
		$this->assertSame( 'pulse_question_claude_api', $code( 400, 'bad' ) );
		$this->assertStringContainsString( 'bad', Generator::apiError( new ApiException( 'bad', 400 ) )->get_error_message() );
		$this->assertStringContainsString( 'HTTP 403', Generator::apiError( new ApiException( '', 403 ) )->get_error_message() );
	}
}
