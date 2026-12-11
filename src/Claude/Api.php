<?php
/**
 * Calls Anthropic's Messages API with the plugin's key, over WordPress's HTTP API (question
 * writing and answer moderation). Requests use the site's own HTTP settings: proxies, SSL
 * certificates and the http_request_args filters.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Claude;

final class Api {

	private const BASE_URL = 'https://api.anthropic.com';
	private const VERSION  = '2023-06-01';

	/** Longest wait between retries, in seconds. */
	private const MAX_RETRY_DELAY = 8;

	/**
	 * Create a message.
	 *
	 * Retries network errors, 408, 409, 429 and 5xx, unless the API says not to.
	 *
	 * @param array<string, mixed> $body        Request body, with the API's own field names.
	 * @param list<string>         $betas       Beta features, sent in the anthropic-beta header.
	 * @param int                  $timeout     Seconds to wait for each try.
	 * @param int                  $max_retries Retries after the first try.
	 * @return array<string, mixed> The decoded message.
	 * @throws ApiException When the request fails.
	 */
	public static function messages( array $body, array $betas = array(), int $timeout = 180, int $max_retries = 2 ): array {
		/**
		 * The Anthropic API address (for a proxy or gateway). Null for the default.
		 *
		 * @param string|null $url Default null.
		 */
		$base = (string) apply_filters( 'pulse_question_claude_base_url', null );
		$url  = rtrim( '' !== $base ? $base : self::BASE_URL, '/' ) . '/v1/messages';

		$headers = array(
			'x-api-key'         => Generator::apiKey(),
			'anthropic-version' => self::VERSION,
			'content-type'      => 'application/json',
			'accept'            => 'application/json',
		);
		if ( $betas ) {
			$headers['anthropic-beta'] = implode( ',', $betas );
		}
		$args = array(
			'method'      => 'POST',
			'timeout'     => max( 1, $timeout ),
			'redirection' => 0,
			'httpversion' => '1.1',
			'headers'     => $headers,
			'body'        => (string) wp_json_encode( $body ),
		);

		for ( $try = 0; ; $try++ ) {
			$response = wp_remote_request( $url, $args );
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$data     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );

			if ( $status >= 200 && $status < 300 && is_array( $data ) ) {
				return $data;
			}
			if ( $try < $max_retries && self::shouldRetry( $response, $status ) ) {
				sleep( self::retryDelay( $response, $try ) );
				continue;
			}
			if ( is_wp_error( $response ) ) {
				throw new ApiException( $response->get_error_message(), 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; shown escaped where caught.
			}
			$error = is_array( $data ) && is_array( $data['error'] ?? null ) ? $data['error'] : array();
			throw new ApiException( (string) ( $error['message'] ?? '' ), $status, (string) ( $error['type'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; shown escaped where caught.
		}
	}

	/**
	 * @param array<string, mixed>|\WP_Error $response Response.
	 * @param int                            $status   HTTP status, 0 for a network error.
	 */
	private static function shouldRetry( array|\WP_Error $response, int $status ): bool {
		if ( 0 === $status ) {
			return true;
		}
		$header = strtolower( (string) wp_remote_retrieve_header( $response, 'x-should-retry' ) );
		if ( 'true' === $header ) {
			return true;
		}
		if ( 'false' === $header ) {
			return false;
		}
		return in_array( $status, array( 408, 409, 429 ), true ) || $status >= 500;
	}

	/**
	 * Seconds to wait before the next try: what the API asks for, else 1, 2, 4… seconds.
	 *
	 * @param array<string, mixed>|\WP_Error $response Response.
	 * @param int                            $try      Tries so far, from 0.
	 */
	private static function retryDelay( array|\WP_Error $response, int $try ): int {
		$after = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'retry-after' );
		if ( is_numeric( $after ) ) {
			return max( 1, min( (int) ceil( (float) $after ), self::MAX_RETRY_DELAY ) );
		}
		return min( 2 ** $try, self::MAX_RETRY_DELAY );
	}
}
