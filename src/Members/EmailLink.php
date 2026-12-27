<?php
/**
 * Logging in with an emailed link, instead of (or as well as) a password.
 *
 * - The log-in page gets "Email me a log-in link": the member types their address and gets a
 *   link that works once, for 20 minutes.
 * - Visitors who answer with just their email get a link too (Guests): to confirm the answer
 *   (an address that already has an account) or to log in to their new account.
 *
 * Links go to wp-login.php?action=pulse_question_link (never page-cached). Opening one shows a
 * button; only pressing it uses the link, so mail scanners that open links don't use them up.
 * Accounts that can edit posts (staff) are never logged in by a link: they keep their password.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

use PulseQuestion\Settings;

final class EmailLink {

	public const META   = '_pulse_question_links';
	public const ACTION = 'pulse_question_link';

	public const LOGIN_TTL   = 20 * MINUTE_IN_SECONDS;
	public const ANSWER_TTL  = 3 * DAY_IN_SECONDS;
	public const WELCOME_TTL = 7 * DAY_IN_SECONDS;
	public const JOIN_TTL    = 3 * DAY_IN_SECONDS;

	/** Emails one address can be sent a day, and one visitor (IP) can cause an hour. */
	private const MAIL_PER_ADDRESS = 5;
	private const MAIL_PER_IP      = 10;

	public static function init(): void {
		add_action( 'login_form_' . self::ACTION, array( self::class, 'page' ) );
		add_action( 'login_form', array( self::class, 'loginLink' ), 20 );
	}

	public static function loginEnabled(): bool {
		return (bool) Settings::get( 'email_login' );
	}

	/**
	 * Accounts that keep logging in with their password. On a network, staff of any site: logging
	 * in to one site logs them in to all.
	 */
	public static function isStaff( int $user_id ): bool {
		if ( user_can( $user_id, 'edit_posts' ) ) {
			return true;
		}
		if ( ! is_multisite() ) {
			return false;
		}
		foreach ( array_keys( get_blogs_of_user( $user_id, true ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$staff = user_can( $user_id, 'edit_posts' );
			restore_current_blog();
			if ( $staff ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A new link for a member.
	 *
	 * @param string $purpose login, answer, welcome or join.
	 * @param string $to      Where to go afterwards (validated again when used).
	 * @param int    $answer  For purpose answer: the answer it confirms.
	 * @param string $choices For purpose join: the mailing list boxes ticked (l, m or lm).
	 */
	public static function url( int $user_id, string $purpose, int $ttl, string $to = '', int $answer = 0, string $choices = '' ): string {
		$extra = array( 'p' => $purpose );
		if ( '' !== $to ) {
			$extra['r'] = $to;
		}
		if ( $answer > 0 ) {
			$extra['c'] = $answer;
		}
		if ( '' !== $choices ) {
			$extra['j'] = $choices;
		}
		if ( is_multisite() ) {
			$extra['b'] = get_current_blog_id(); // It works on this site only.
		}
		[ $token, $record ] = LinkTokens::create( time(), $ttl, $extra );
		update_user_meta( $user_id, self::META, LinkTokens::add( self::records( $user_id ), $record, time() ) );
		return self::address(
			array(
				'u' => $user_id,
				't' => $token,
			)
		);
	}

	/** @return list<array<string, int|string>> */
	private static function records( int $user_id ): array {
		$records = get_user_meta( $user_id, self::META, true );
		return is_array( $records ) ? array_values( $records ) : array();
	}

	/**
	 * The link page's address (through wp_login_url(), so a renamed log-in page still works).
	 *
	 * @param array<string, int|string> $args Query arguments.
	 */
	public static function address( array $args = array() ): string {
		$base = remove_query_arg( array( 'redirect_to', 'reauth' ), wp_login_url() );
		return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', array( 'action' => self::ACTION ) + $args ) ), $base );
	}

	/** Whether this address can be sent another email now (doesn't count it). */
	public static function canMail( string $email ): bool {
		return RateLimit::check( 'mail:' . strtolower( $email ), self::MAIL_PER_ADDRESS, DAY_IN_SECONDS )
			&& RateLimit::check( 'mail-ip:' . RateLimit::ip(), self::MAIL_PER_IP, HOUR_IN_SECONDS );
	}

	/** Send a plain-text email, counted against the limits. */
	public static function mail( string $email, string $subject, string $body ): bool {
		RateLimit::hit( 'mail:' . strtolower( $email ), DAY_IN_SECONDS );
		RateLimit::hit( 'mail-ip:' . RateLimit::ip(), HOUR_IN_SECONDS );
		return wp_mail( $email, '[' . self::siteName() . '] ' . $subject, $body );
	}

	public static function siteName(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/** On the log-in form: "Email me a log-in link instead". */
	public static function loginLink(): void {
		if ( ! self::loginEnabled() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- where to go afterwards; validated when used.
		$to   = isset( $_REQUEST['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ), '' ) : '';
		$args = '' !== $to ? array( 'redirect_to' => $to ) : array();
		echo '<p class="pq-email-login" style="margin:0 0 16px"><a href="' . esc_url( self::address( $args ) ) . '" rel="nofollow">' . esc_html__( 'Email me a log-in link instead', 'pulse-question' ) . '</a></p>';
	}

	/** wp-login.php?action=pulse_question_link: ask for a link, or use one. */
	public static function page(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- the token is the proof; the request form checks its nonce below.
		$user_id = isset( $_REQUEST['u'] ) ? absint( $_REQUEST['u'] ) : 0;
		$token   = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['t'] ) ) : '';
		$post    = isset( $_SERVER['REQUEST_METHOD'] ) && 'post' === sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) );
		// phpcs:enable
		nocache_headers();
		if ( $user_id > 0 && '' !== $token ) {
			if ( $post ) {
				self::useLink( $user_id, $token );
			} else {
				self::confirmPage( $user_id, $token );
			}
			exit;
		}
		self::requestPage( $post );
		exit;
	}

	/** The button that uses the link. */
	private static function confirmPage( int $user_id, string $token ): void {
		$record = self::peek( $user_id, $token );
		if ( null === $record ) {
			self::expired();
			return;
		}
		$label = match ( $record['p'] ?? '' ) {
			'answer' => __( 'Confirm my answer', 'pulse-question' ),
			'join'   => __( 'Confirm my sign-up', 'pulse-question' ),
			default  => __( 'Log me in', 'pulse-question' ),
		};
		login_header( $label );
		echo '<form method="post" action="' . esc_url( self::address() ) . '">'
			. '<input type="hidden" name="u" value="' . esc_attr( (string) $user_id ) . '" />'
			. '<input type="hidden" name="t" value="' . esc_attr( $token ) . '" />'
			. '<p class="submit"><button type="submit" class="button button-primary button-large" style="width:100%">' . esc_html( $label ) . '</button></p></form>';
		login_footer();
	}

	/**
	 * The record for a token, without using it.
	 *
	 * @return array<string, int|string>|null
	 */
	private static function peek( int $user_id, string $token ): ?array {
		$records = self::records( $user_id );
		$i       = self::find( $records, $token );
		return null === $i ? null : $records[ $i ];
	}

	/**
	 * A token's record, if it was made on this site.
	 *
	 * @param list<array<string, int|string>> $records The member's records.
	 */
	private static function find( array $records, string $token ): ?int {
		$i = LinkTokens::find( $records, $token, time() );
		return null !== $i && is_multisite() && get_current_blog_id() !== (int) ( $records[ $i ]['b'] ?? get_main_site_id() ) ? null : $i;
	}

	private static function useLink( int $user_id, string $token ): void {
		$records = self::records( $user_id );
		$i       = self::find( $records, $token );
		$user    = get_userdata( $user_id );
		if ( null === $i || ! $user instanceof \WP_User ) {
			self::expired();
			return;
		}
		$record = $records[ $i ];
		update_user_meta( $user_id, self::META, LinkTokens::spend( $records, $i, time() ) );

		// The link proves the address: deferred mailing list choices go through now.
		Registration::addToSite( $user_id );
		Members::confirmEmail( $user_id );
		$choices = (string) ( $record['j'] ?? '' );
		if ( '' !== $choices ) {
			Members::join( $user_id, str_contains( $choices, 'm' ) || '1' === SiteMeta::get( $user_id, Members::META_MARKETING ), str_contains( $choices, 'l' ) );
		}

		$to = isset( $record['r'] ) ? wp_validate_redirect( (string) $record['r'], home_url( '/' ) ) : home_url( '/' );
		if ( 'answer' === ( $record['p'] ?? '' ) && ! empty( $record['c'] ) ) {
			$to = Guests::confirmAnswer( (int) $record['c'], $user_id );
		}

		if ( self::isStaff( $user_id ) ) {
			login_header( __( 'Thanks', 'pulse-question' ), '<p class="message">' . esc_html__( 'Done. This account logs in with its password.', 'pulse-question' ) . '</p>' );
			echo '<p><a href="' . esc_url( $to ) . '">' . esc_html__( 'Back to the site', 'pulse-question' ) . ' &rarr;</a></p>';
			login_footer();
			return;
		}
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );
		/** WordPress's own hook, so other plugins see the log-in. */
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		wp_safe_redirect( $to );
	}

	private static function expired(): void {
		login_header( __( 'Link expired', 'pulse-question' ), '<p class="message">' . esc_html__( 'This link has expired or was already used.', 'pulse-question' ) . '</p>' );
		if ( self::loginEnabled() ) {
			echo '<p><a href="' . esc_url( self::address() ) . '">' . esc_html__( 'Email me a new log-in link', 'pulse-question' ) . '</a></p>';
		}
		login_footer();
	}

	/** Ask for a log-in link. The same answer whether or not the address has an account. */
	private static function requestPage( bool $post ): void {
		if ( ! self::loginEnabled() ) {
			wp_safe_redirect( wp_login_url() );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on submit.
		$to = isset( $_REQUEST['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ), '' ) : '';
		if ( $post && check_admin_referer( self::ACTION ) ) {
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
			if ( is_email( $email ) ) {
				self::sendLogin( $email, $to );
				login_header( __( 'Check your email', 'pulse-question' ), '<p class="message">' . esc_html__( 'If that address has an account, a log-in link is on its way. It works once, for 20 minutes.', 'pulse-question' ) . '</p>' );
				login_footer();
				return;
			}
		}
		login_header( __( 'Email me a log-in link', 'pulse-question' ), '<p class="message">' . esc_html__( 'Type your email address and we\'ll send you a link that logs you in. No password needed.', 'pulse-question' ) . '</p>' );
		echo '<form method="post" action="' . esc_url( self::address() ) . '">'
			. wp_nonce_field( self::ACTION, '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes it.
			. '<input type="hidden" name="redirect_to" value="' . esc_attr( $to ) . '" />'
			. '<p><label for="pq-link-email">' . esc_html__( 'Email address', 'pulse-question' ) . '</label>'
			. '<input type="email" name="email" id="pq-link-email" class="input" autocomplete="email" required /></p>'
			. '<p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Send the link', 'pulse-question' ) . '</button></p></form>';
		echo '<p id="nav"><a href="' . esc_url( wp_login_url( $to ) ) . '" rel="nofollow">' . esc_html__( 'Log in with a password', 'pulse-question' ) . '</a></p>';
		login_footer();
	}

	private static function sendLogin( string $email, string $to ): void {
		$user = get_user_by( 'email', $email );
		if ( ! $user instanceof \WP_User || self::isStaff( $user->ID ) || ! self::canMail( $email ) ) {
			return;
		}
		$link = self::url( $user->ID, 'login', self::LOGIN_TTL, $to );
		self::mail(
			$user->user_email,
			__( 'Your log-in link', 'pulse-question' ),
			sprintf(
				/* translators: 1: site name, 2: the link. */
				__( "Here's your link to log in to %1\$s:\n\n%2\$s\n\nIt works once, for 20 minutes. If you didn't ask for it, you can ignore this email.", 'pulse-question' ),
				self::siteName(),
				$link
			)
		);
	}
}
