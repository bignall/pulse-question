<?php
/**
 * Versioned upgrades, run by WP Foundation when the plugin version goes up.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion;

final class Migrations {

	/**
	 * 0.14.2: until 0.14.1, each save on the edit screen escaped the short version once more, so
	 * "don't" became "don&#039;t", then "don&amp;#039;t". Put the characters back.
	 */
	public static function repairShortVersions(): void {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_excerpt FROM {$wpdb->posts} WHERE post_type = %s AND post_excerpt LIKE %s", Questions::POST_TYPE, '%' . $wpdb->esc_like( '&' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			$fixed = self::unescape( (string) $row->post_excerpt );
			if ( $fixed === $row->post_excerpt ) {
				continue;
			}
			// Anything that's a tag again goes through the same check as a saved short version.
			$fixed = str_contains( $fixed, '<' ) ? wp_kses_post( $fixed ) : $fixed;
			$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $fixed ), array( 'ID' => (int) $row->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( (int) $row->ID );
		}
	}

	/**
	 * Undo repeated escaping, with the apostrophe as &#039; or as &#39;, which is what WordPress
	 * makes of it when a scheduled job publishes the question. Only text with something nobody types, such as &#039; or &amp;amp;, is
	 * changed: a single &amp; or &lt; may be meant.
	 */
	public static function unescape( string $text ): string {
		if ( ! preg_match( '/&(amp;)*(#0*39|quot);|&(amp;)+(amp|lt|gt);/', $text ) ) {
			return $text;
		}
		for ( $i = 0; $i < 50; $i++ ) {
			$next = htmlspecialchars_decode( $text, ENT_QUOTES );
			if ( $next === $text ) {
				break;
			}
			$text = $next;
		}
		return $text;
	}
}
