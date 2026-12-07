<?php
/**
 * Simple limits on how often something can happen (new accounts from one address, emails to one
 * inbox), so the answer form can't be used to flood the user table or someone's inbox.
 *
 * Each limit is a list of times in a transient. allows() and prune() are plain PHP, for tests.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

final class RateLimit {

	/**
	 * The times still inside the window.
	 *
	 * @param array<mixed> $hits Times (Unix seconds).
	 * @return list<int>
	 */
	public static function prune( array $hits, int $now, int $window ): array {
		return array_values( array_filter( array_map( 'intval', $hits ), static fn ( int $t ): bool => $t > $now - $window ) );
	}

	/**
	 * Whether one more is allowed.
	 *
	 * @param array<mixed> $hits Times (Unix seconds).
	 */
	public static function allows( array $hits, int $now, int $window, int $max ): bool {
		return count( self::prune( $hits, $now, $window ) ) < $max;
	}

	/** Whether one more is allowed for this key (doesn't count it: hit() does). */
	public static function check( string $key, int $max, int $window ): bool {
		$hits = get_transient( self::name( $key ) );
		return self::allows( is_array( $hits ) ? $hits : array(), time(), $window, $max );
	}

	/** Count one for this key. */
	public static function hit( string $key, int $window ): void {
		$name   = self::name( $key );
		$hits   = get_transient( $name );
		$hits   = self::prune( is_array( $hits ) ? $hits : array(), time(), $window );
		$hits[] = time();
		set_transient( $name, $hits, $window );
	}

	/** The visitor's IP address, for limits only (never stored as is). */
	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		return '' !== $ip ? $ip : 'unknown';
	}

	/** A short, hashed transient name, so neither addresses nor IPs are stored readable. */
	private static function name( string $key ): string {
		return 'pulse_question_rl_' . substr( hash( 'sha256', wp_salt( 'nonce' ) . $key ), 0, 32 );
	}
}
