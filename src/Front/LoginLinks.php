<?php
/**
 * Log-in, sign-up and Google links on the site's pages.
 *
 * Each link points at one plain address for the whole site (no redirect_to), so search engines
 * don't find a separate log-in address for every question, and carries rel="nofollow". The page
 * to come back to travels in data-pq-back: assets/login-links.js adds it as redirect_to when the
 * link is used. Without the script, the log-in, sign-up and Google pages fall back to the page
 * the visitor came from (the referer), but only for links marked with RETURN, so a plain visit
 * to wp-login.php still works as WordPress makes it.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Front;

use PulseQuestion\App;

final class LoginLinks {

	/** Query argument on our links: "send me back to the page I came from". */
	public const RETURN = 'pulse_question_return';

	private const SCRIPT = 'pulse-question-login-links';

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'register' ) );
		add_action( 'login_form_login', array( self::class, 'fromReferer' ) );
		add_action( 'login_form_register', array( self::class, 'fromReferer' ) );
	}

	public static function register(): void {
		wp_register_script( self::SCRIPT, App::url( 'assets/login-links.js' ), array(), App::version(), true );
	}

	/** The log-in page's address, the same on every page. */
	public static function loginUrl(): string {
		return add_query_arg( self::RETURN, '1', wp_login_url() );
	}

	/** The sign-up page's address, the same on every page. */
	public static function registerUrl(): string {
		return add_query_arg( self::RETURN, '1', wp_registration_url() );
	}

	/** Attributes for one of these links: nofollow, and the page to come back to. */
	public static function attrs( string $back ): string {
		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			self::register();
		}
		wp_enqueue_script( self::SCRIPT );
		return ' rel="nofollow" data-pq-back="' . esc_url( $back ) . '"';
	}

	/** On wp-login.php: a link of ours with no redirect_to (no script) comes back to the referer. */
	public static function fromReferer(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks where to go afterwards; WordPress validates it again.
		if ( isset( $_REQUEST['redirect_to'] ) || empty( $_GET[ self::RETURN ] ) ) {
			return;
		}
		// phpcs:enable
		$back = self::referer();
		if ( '' !== $back ) {
			$_REQUEST['redirect_to'] = $back;
		}
	}

	/** The page the visitor came from, if it's a page of this site to come back to; else ''. */
	public static function referer(): string {
		$ref = wp_get_raw_referer();
		if ( ! is_string( $ref ) || ! self::returnable( $ref, home_url( '/' ) ) ) {
			return '';
		}
		return wp_validate_redirect( esc_url_raw( $ref ), '' );
	}

	/** Whether $url is a page of the site at $home worth coming back to (not a log-in or admin page). */
	public static function returnable( string $url, string $home ): bool {
		$parts = wp_parse_url( $url );
		$site  = wp_parse_url( $home );
		if ( ! is_array( $parts ) || ! is_array( $site ) || empty( $parts['host'] ) || empty( $site['host'] ) ) {
			return false;
		}
		if ( strtolower( $parts['host'] ) !== strtolower( $site['host'] ) ) {
			return false;
		}
		$path = strtolower( $parts['path'] ?? '/' );
		foreach ( array( '/wp-login.php', '/wp-admin', '/admin-post.php', '/admin-ajax.php', '/xmlrpc.php' ) as $skip ) {
			if ( str_contains( $path, $skip ) ) {
				return false;
			}
		}
		return true;
	}
}
