<?php
/**
 * Signing up on a multisite network.
 *
 * There, WordPress sends wp-login.php?action=register to the network's own wp-signup.php, which
 * has no mailing list boxes and always belongs to the main site. So this shows and handles the
 * ordinary sign-up form on each site instead, with the same hooks as WordPress's (register_form,
 * registration_errors, user_register), so spam protection and forms that post to it keep working.
 *
 * Accounts are shared by every site of the network. When someone signs up with an address that
 * already has one, they get a link by email: it proves the address is theirs, makes them a member
 * of this site too and applies the boxes they ticked, for this site only.
 *
 * Needs new accounts to be allowed under Network Admin → Settings → Registration Settings.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

final class Registration {

	public static function init(): void {
		if ( is_multisite() ) {
			// After LoginLinks::fromReferer().
			add_action( 'login_form_register', array( self::class, 'page' ), 20 );
		}
	}

	/** Make a member of the network a member of this site, while people can sign up. */
	public static function addToSite( int $user_id ): void {
		if ( ! is_multisite() || $user_id <= 0 || ! get_option( 'users_can_register' ) || is_super_admin( $user_id ) || is_user_member_of_blog( $user_id ) ) {
			return;
		}
		add_user_to_blog( get_current_blog_id(), $user_id, (string) get_option( 'default_role', 'subscriber' ) );
	}

	/** wp-login.php?action=register. */
	public static function page(): void {
		if ( ! get_option( 'users_can_register' ) ) {
			wp_safe_redirect( site_url( 'wp-login.php?registration=disabled' ) );
			exit;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- as WordPress's own sign-up form, which has no nonce.
		$post   = isset( $_SERVER['REQUEST_METHOD'] ) && 'post' === sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) );
		$login  = isset( $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
		$email  = isset( $_POST['user_email'] ) && is_string( $_POST['user_email'] ) ? sanitize_text_field( wp_unslash( $_POST['user_email'] ) ) : '';
		$to     = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		$errors = new \WP_Error();
		// phpcs:enable
		if ( $post ) {
			$user   = is_email( $email ) ? get_user_by( 'email', $email ) : false;
			$result = $user instanceof \WP_User ? self::existing( $user, $login, $to ) : self::create( $login, $email );
			if ( ! is_wp_error( $result ) ) {
				wp_safe_redirect( '' !== $to ? $to : 'wp-login.php?checkemail=registered' );
				exit;
			}
			$errors = $result;
		}
		self::form( $login, $email, $to, $errors );
		exit;
	}

	/** A new account. WordPress emails a link to set the password. */
	private static function create( string $login, string $email ): int|\WP_Error {
		add_filter( 'wp_new_user_notification_email', array( self::class, 'linkToThisSite' ) );
		return register_new_user( $login, $email );
	}

	/**
	 * WordPress's email links to the main site's log-in page: use this site's, where they joined.
	 *
	 * @param array<string, mixed> $email The email.
	 * @return array<string, mixed>
	 */
	public static function linkToThisSite( array $email ): array {
		$email['message'] = str_replace( network_site_url( 'wp-login.php', 'login' ), site_url( 'wp-login.php', 'login' ), (string) ( $email['message'] ?? '' ) );
		return $email;
	}

	/** An address that already has an account: ask its owner, by email. */
	private static function existing( \WP_User $user, string $login, string $to ): int|\WP_Error {
		$errors = new \WP_Error();
		// The checks a new sign-up gets, so spam protection covers this too.
		do_action( 'register_post', $login, $user->user_email, $errors ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		$errors = apply_filters( 'registration_errors', $errors, $login, $user->user_email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		if ( $errors->has_errors() ) {
			return $errors;
		}
		if ( get_current_user_id() === $user->ID ) {
			// Logged in with this address already: nothing to prove.
			self::addToSite( $user->ID );
			Members::fromForm( $user->ID );
			Members::goToConfirmedPage( $user->ID );
			return $user->ID;
		}
		if ( ! EmailLink::canMail( $user->user_email ) ) {
			return new \WP_Error( 'pulse_question_limit', __( 'We\'ve sent several emails to this address already today. Please use the link in one of them, or try again tomorrow.', 'pulse-question' ) );
		}
		$choices = Members::postedChoices();
		$page    = Members::confirmedPage();
		$body    = sprintf(
			/* translators: 1: site name, 2: the link. */
			__( "Someone (hopefully you) signed up on %1\$s with this email address. You already have an account with us, and it works here too. Confirm it's you:\n\n%2\$s\n\nThe link works once, for 3 days.", 'pulse-question' ),
			EmailLink::siteName(),
			EmailLink::url( $user->ID, 'join', EmailLink::JOIN_TTL, '' !== $page ? $page : $to, 0, $choices )
		);
		if ( '' !== $choices ) {
			$body .= ' ' . __( 'Confirming also starts the emails you asked for.', 'pulse-question' );
		}
		$body .= "\n\n" . __( 'If it wasn\'t you, you can ignore this email.', 'pulse-question' );
		EmailLink::mail( $user->user_email, __( 'Confirm your sign-up', 'pulse-question' ), $body );
		return $user->ID;
	}

	/** The sign-up form, as WordPress shows it on a single site. */
	private static function form( string $login, string $email, string $to, \WP_Error $errors ): void {
		$network = get_network();
		$message = sprintf(
			/* translators: 1: site name, 2: network name. */
			__( 'Join %1$s. If you have an account on another %2$s site, you can log in with it here.', 'pulse-question' ),
			EmailLink::siteName(),
			$network ? $network->site_name : EmailLink::siteName()
		);
		login_header( __( 'Sign up', 'pulse-question' ), '<p class="message register">' . esc_html( $message ) . '</p>', $errors );
		echo '<form name="registerform" id="registerform" action="' . esc_url( site_url( 'wp-login.php?action=register', 'login_post' ) ) . '" method="post" novalidate="novalidate">'
			. '<p><label for="user_login">' . esc_html__( 'Username', 'pulse-question' ) . '</label>'
			. '<input type="text" name="user_login" id="user_login" class="input" value="' . esc_attr( $login ) . '" size="20" autocapitalize="off" autocomplete="username" required="required" /></p>'
			. '<p><label for="user_email">' . esc_html__( 'Email', 'pulse-question' ) . '</label>'
			. '<input type="email" name="user_email" id="user_email" class="input" value="' . esc_attr( $email ) . '" size="25" autocomplete="email" required="required" /></p>';
		do_action( 'register_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		echo '<p id="reg_passmail">' . esc_html__( 'We\'ll email you a link to finish signing up.', 'pulse-question' ) . '</p><br class="clear" />'
			. '<input type="hidden" name="redirect_to" value="' . esc_attr( $to ) . '" />'
			. '<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="' . esc_attr__( 'Sign up', 'pulse-question' ) . '" /></p></form>'
			. '<p id="nav"><a href="' . esc_url( wp_login_url( $to ) ) . '" rel="nofollow">' . esc_html__( 'Log in', 'pulse-question' ) . '</a> | <a href="' . esc_url( wp_lostpassword_url() ) . '">' . esc_html__( 'Lost your password?', 'pulse-question' ) . '</a></p>';
		login_footer( 'user_login' );
	}
}
