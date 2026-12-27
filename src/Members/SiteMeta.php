<?php
/**
 * What a member chose on this site (the daily email, marketing, whether they were asked), kept
 * apart from their choices on other sites of the network.
 *
 * On a multisite network, people have one account for every site, and WordPress keeps user meta
 * once for the whole network. So there the keys end in the site's id: _pulse_question_joined_3.
 * On a single site they're plain: _pulse_question_joined.
 *
 * Details about the person rather than the site (address proved, Google id, log-in links) aren't
 * kept here: they hold on every site.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

final class SiteMeta {

	/** Every key kept per site. */
	public const KEYS = array(
		Members::META_JOINED,
		Members::META_MARKETING,
		Members::META_ASKED,
		Members::META_DEFERRED,
		MailingList::META_PENDING,
	);

	/** Set once this site has its own copy of choices made before keys were per site. */
	public const COPIED = 'pulse_question_site_choices';

	public static function init(): void {
		if ( ! is_multisite() ) {
			return;
		}
		self::copyShared();
		add_action( 'remove_user_from_blog', array( self::class, 'forget' ) );
	}

	/** The meta key for this site. */
	public static function key( string $key ): string {
		return is_multisite() ? $key . '_' . get_current_blog_id() : $key;
	}

	public static function get( int $user_id, string $key ): string {
		return (string) get_user_meta( $user_id, self::key( $key ), true );
	}

	public static function set( int $user_id, string $key, string|int $value ): void {
		update_user_meta( $user_id, self::key( $key ), $value );
	}

	public static function delete( int $user_id, string $key ): void {
		delete_user_meta( $user_id, self::key( $key ) );
	}

	/** A member was removed from this site (WordPress has switched to it): its emails stop. */
	public static function forget( int|string $user_id ): void {
		foreach ( self::KEYS as $key ) {
			self::delete( (int) $user_id, $key );
		}
		if ( false !== get_option( 'pulse_question_version' ) ) {
			\PulseQuestion\Answers\Votes::forgetUser( (int) $user_id );
		}
	}

	/** A new install has no earlier choices to copy. */
	public static function nothingToCopy(): void {
		update_option( self::COPIED, 1 );
	}

	/**
	 * Once per site: choices saved without a site id (before 0.19.0, or before the site became a
	 * network) go to the site for its own members. The shared ones stay for the other sites to copy.
	 */
	private static function copyShared(): void {
		if ( get_option( self::COPIED ) ) {
			return;
		}
		foreach ( self::KEYS as $key ) {
			$users = get_users(
				array(
					'meta_key'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_compare' => 'EXISTS',
					'fields'       => 'ID',
				)
			);
			foreach ( array_map( 'intval', $users ) as $user_id ) {
				// add_user_meta() with unique: a choice already made on this site wins.
				add_user_meta( $user_id, self::key( $key ), get_user_meta( $user_id, $key, true ), true );
			}
		}
		update_option( self::COPIED, 1 );
	}
}
