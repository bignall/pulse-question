<?php
/**
 * Just enough of WordPress (options, posts, terms, sanitizing) to test what Generator saves
 * without it. Posts and terms go into PulseQuestionPostsStub, which the test reads.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

// phpcs:disable

require_once __DIR__ . '/wp-http.php';
require_once dirname( __DIR__, 2 ) . '/vendor-prefixed/autoload.php';

final class PulseQuestionPostsStub {
	/** @var array<string, mixed> */
	public static array $options = array();
	/** @var array<int, array<string, mixed>> */
	public static array $posts = array();
	/** @var array<int, string> */
	public static array $terms = array();

	public static function reset(): void {
		self::$options = array();
		self::$posts   = array();
		self::$terms   = array();
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, mixed $default = false ): mixed {
		return PulseQuestionPostsStub::$options[ $name ] ?? $default;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $text ) ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( string $html ): string {
		// Close enough for tests: drop scripts and any tag posts don't allow here.
		$html = (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
		return strip_tags( $html, '<p><strong><em><a><ul><ol><li><br>' );
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text ): string {
		return trim( strip_tags( $text ) );
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( array $args = array() ): array {
		return array_reverse( array_keys( PulseQuestionPostsStub::$posts ) );
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( int $id ): string {
		return (string) ( PulseQuestionPostsStub::$posts[ $id ]['post_title'] ?? '' );
	}
}
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( array $post, bool $wp_error = false ): int {
		$id                                = count( PulseQuestionPostsStub::$posts ) + 1;
		PulseQuestionPostsStub::$posts[ $id ] = $post;
		return $id;
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $id, string $key, mixed $value ): bool {
		PulseQuestionPostsStub::$posts[ $id ]['meta'][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'wp_set_object_terms' ) ) {
	function wp_set_object_terms( int $id, string $term, string $taxonomy ): array {
		PulseQuestionPostsStub::$terms[ $id ] = $term;
		return array();
	}
}

if ( ! class_exists( 'PulseQuestionWpdbStub' ) ) {
	final class PulseQuestionWpdbStub {
		public string $posts = 'wp_posts';
		public function prepare( string $query, mixed ...$args ): string {
			return $query;
		}
		public function get_var( string $query ): int {
			return count( PulseQuestionPostsStub::$posts );
		}
	}
}
