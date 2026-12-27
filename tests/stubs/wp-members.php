<?php
/**
 * Just enough of WordPress (users, user meta, hooks, redirects) and FluentCRM to test sign-ups
 * without them. Members go into PulseQuestionMembersStub; the other site's answers come from
 * PulseQuestionHttpStub.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

// phpcs:disable

require_once __DIR__ . '/wp-posts.php';

final class PulseQuestionMembersStub {
	/** @var array<int, object> */
	public static array $users = array();
	/** @var array<int, array<string, mixed>> */
	public static array $meta = array();
	/** @var array<string, list<callable>> Filters added. */
	public static array $added = array();
	/** FluentCRM on this site: returns what createOrUpdate() should. */
	public static ?\Closure $crm = null;
	public static int $optins = 0;
	/** The current site's id on a network; 0 for a single site. */
	public static int $site = 0;

	public static function reset(): void {
		self::$users  = array();
		self::$meta   = array();
		self::$added  = array();
		self::$crm    = null;
		self::$optins = 0;
		self::$site   = 0;
	}

	/** A contact as FluentCRM returns it. */
	public static function subscriber( string $status ): object {
		return new class( $status ) {
			public function __construct( public string $status ) {}
			public function sendDoubleOptinEmail(): bool {
				++PulseQuestionMembersStub::$optins;
				return true;
			}
		};
	}
}

if ( ! function_exists( 'FluentCrmApi' ) ) {
	function FluentCrmApi( string $key ): object {
		return new class() {
			public function createOrUpdate( array $data ): mixed {
				return ( PulseQuestionMembersStub::$crm )( $data );
			}
		};
	}
}
if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite(): bool {
		return PulseQuestionMembersStub::$site > 0;
	}
	function get_current_blog_id(): int {
		return max( 1, PulseQuestionMembersStub::$site );
	}
	function is_super_admin( int $id ): bool {
		return false;
	}
	function is_user_member_of_blog( int $id ): bool {
		return true;
	}
}
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( int $id ): object|false {
		return PulseQuestionMembersStub::$users[ $id ] ?? false;
	}
}
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( int $id, string $key, bool $single = false ): mixed {
		return PulseQuestionMembersStub::$meta[ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'update_user_meta' ) ) {
	function update_user_meta( int $id, string $key, mixed $value ): bool {
		PulseQuestionMembersStub::$meta[ $id ][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_user_meta' ) ) {
	function delete_user_meta( int $id, string $key ): bool {
		unset( PulseQuestionMembersStub::$meta[ $id ][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
		PulseQuestionPostsStub::$options[ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook, callable $callback, int $priority = 10, int $args = 1 ): bool {
		PulseQuestionMembersStub::$added[ $hook ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook, mixed ...$args ): void {}
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( string $type, bool $gmt = false ): string {
		return '2026-12-22 12:00:00';
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( string $show = '' ): string {
		return 'Cats TipWorld';
	}
}
if ( ! function_exists( 'wp_specialchars_decode' ) ) {
	function wp_specialchars_decode( string $text, mixed $flags = ENT_NOQUOTES ): string {
		return htmlspecialchars_decode( $text, ENT_QUOTES );
	}
}
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( string $text ): string {
		return rtrim( $text, '/\\' );
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( string $key, string $value, string $url ): string {
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $key . '=' . $value;
	}
}
if ( ! function_exists( 'wp_remote_post' ) ) {
	function wp_remote_post( string $url, array $args = array() ): array|WP_Error {
		return wp_remote_request( $url, array( 'method' => 'POST' ) + $args );
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( mixed $value ): mixed {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( string $url ): string {
		return preg_match( '#^(https?://|/)#', $url ) ? $url : '';
	}
}
if ( ! function_exists( 'wp_validate_redirect' ) ) {
	// As WordPress does: only this site's addresses, else the fallback.
	function wp_validate_redirect( string $location, string $fallback = '' ): string {
		$host = parse_url( $location, PHP_URL_HOST );
		return null === $host && ! str_starts_with( $location, '//' ) || 'cats.example.org' === $host ? $location : $fallback;
	}
}
