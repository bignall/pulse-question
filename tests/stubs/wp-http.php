<?php
/**
 * Just enough of WordPress (HTTP API, filters, errors) to test the Anthropic client without it.
 * wp_remote_request() answers from a queue the test fills, and records each request.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

// phpcs:disable

if ( ! defined( 'PULSE_QUESTION_ANTHROPIC_API_KEY' ) ) {
	define( 'PULSE_QUESTION_ANTHROPIC_API_KEY', 'test-key' );
}

final class PulseQuestionHttpStub {
	/** @var list<array<string, mixed>|WP_Error> */
	public static array $responses = array();
	/** @var list<array{url: string, args: array<string, mixed>}> */
	public static array $requests = array();
	/** @var array<string, mixed> */
	public static array $filters = array();

	public static function reset(): void {
		self::$responses = array();
		self::$requests  = array();
		self::$filters   = array();
	}

	/**
	 * @param array<string, string> $headers Response headers.
	 * @return array<string, mixed>
	 */
	public static function response( int $code, mixed $body, array $headers = array() ): array {
		return array(
			'response' => array( 'code' => $code, 'message' => '' ),
			'headers'  => array_change_key_case( $headers ),
			'body'     => is_string( $body ) ? $body : json_encode( $body ),
		);
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct( private string $code = '', private string $message = '' ) {}
		public function get_error_code(): string {
			return $this->code;
		}
		public function get_error_message(): string {
			return $this->message;
		}
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
		return array_key_exists( $hook, PulseQuestionHttpStub::$filters ) ? PulseQuestionHttpStub::$filters[ $hook ] : $value;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( mixed $data ): string|false {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $thing ): bool {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'wp_remote_request' ) ) {
	function wp_remote_request( string $url, array $args = array() ): array|WP_Error {
		PulseQuestionHttpStub::$requests[] = array( 'url' => $url, 'args' => $args );
		return array_shift( PulseQuestionHttpStub::$responses ) ?? new WP_Error( 'http_request_failed', 'No response queued' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( array|WP_Error $response ): int|string {
		return is_array( $response ) ? (int) $response['response']['code'] : '';
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( array|WP_Error $response ): string {
		return is_array( $response ) ? (string) $response['body'] : '';
	}
}
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	function wp_remote_retrieve_header( array|WP_Error $response, string $header ): string {
		return is_array( $response ) ? (string) ( $response['headers'][ strtolower( $header ) ] ?? '' ) : '';
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}
