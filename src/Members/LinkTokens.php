<?php
/**
 * One-time tokens for email links (log in, confirm an answer, welcome). Plain PHP, no WordPress,
 * so it can be tested: EmailLink keeps the records in user meta.
 *
 * Only a hash of each token is kept, so a copy of the database can't be used to log in. A token
 * works once and until it expires.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

final class LinkTokens {

	/** The most links kept per member: older ones stop working. */
	public const MAX = 5;

	/**
	 * A new token and its record.
	 *
	 * @param array<string, int|string> $extra Kept with the record (purpose, answer id, where to go).
	 * @return array{0: string, 1: array<string, int|string>} The token (for the link) and the record (to keep).
	 */
	public static function create( int $now, int $ttl, array $extra = array() ): array {
		$token = rtrim( strtr( base64_encode( random_bytes( 24 ) ), '+/', '-_' ), '=' );
		return array(
			$token,
			array(
				'h' => self::hash( $token ),
				'e' => $now + $ttl,
			) + $extra,
		);
	}

	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Add a record, dropping expired ones and the oldest beyond MAX.
	 *
	 * @param list<array<string, int|string>> $records Kept records.
	 * @param array<string, int|string>       $record  The new one.
	 * @return list<array<string, int|string>>
	 */
	public static function add( array $records, array $record, int $now ): array {
		$records   = self::live( $records, $now );
		$records[] = $record;
		return array_values( array_slice( $records, -self::MAX ) );
	}

	/**
	 * The records that haven't expired.
	 *
	 * @param list<array<string, int|string>> $records Kept records.
	 * @return list<array<string, int|string>>
	 */
	public static function live( array $records, int $now ): array {
		return array_values(
			array_filter(
				$records,
				static fn ( $r ): bool => is_array( $r ) && isset( $r['h'], $r['e'] ) && (int) $r['e'] > $now
			)
		);
	}

	/**
	 * Find the record for a token.
	 *
	 * @param list<array<string, int|string>> $records Kept records.
	 * @return int|null Its index, or null if the token is wrong or expired.
	 */
	public static function find( array $records, string $token, int $now ): ?int {
		if ( '' === $token ) {
			return null;
		}
		$hash  = self::hash( $token );
		$found = null;
		foreach ( $records as $i => $r ) {
			// Compare every record, so the time taken doesn't hint at a match.
			if ( is_array( $r ) && isset( $r['h'], $r['e'] ) && hash_equals( (string) $r['h'], $hash ) && (int) $r['e'] > $now ) {
				$found = (int) $i;
			}
		}
		return $found;
	}

	/**
	 * Use up a token: the records without it (and without expired ones).
	 *
	 * @param list<array<string, int|string>> $records Kept records.
	 * @return list<array<string, int|string>>
	 */
	public static function spend( array $records, int $index, int $now ): array {
		unset( $records[ $index ] );
		return self::live( array_values( $records ), $now );
	}
}
