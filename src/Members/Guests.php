<?php
/**
 * Answering with just an email address: visitors don't have to sign up first.
 *
 * The answer form for logged-out visitors asks for an email address (and, optionally, a name to
 * show), with the usual mailing list boxes. When they post:
 *
 * - A new address: an account is made for it and the answer goes to moderation as usual. The
 *   visitor isn't logged in (anyone could type any address); we email a link that logs them in,
 *   plus a link to set a password if they want one.
 * - An address that already has an account: the answer is kept out of sight (status
 *   pq-unconfirmed, not shown or counted anywhere) until the owner clicks the link we email
 *   them, so nobody can post as a member. The link logs them in and sends the answer to
 *   moderation. Unconfirmed answers are deleted after 7 days.
 *
 * Mailing list boxes are never ticked for anyone. While double opt-in is on, a new address's
 * choices wait for the emailed link (which proves the address, so FluentCRM's own confirmation
 * isn't sent as well). With double opt-in off they apply straight away, as for members who join.
 *
 * Spam caught by Akismet or disallowed words makes no account and sends no email. New accounts
 * and emails are limited per visitor and per address (RateLimit), and a hidden field catches bots.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

use PulseQuestion\Answers\Moderator;
use PulseQuestion\Daily;
use PulseQuestion\Questions;
use PulseQuestion\Settings;

final class Guests {

	/** The status of an answer waiting for its emailed link. */
	public const STATUS = 'pq-unconfirmed';
	/** On an unconfirmed answer: the mailing list choices to apply when it's confirmed. */
	public const META_CHOICES = '_pulse_question_guest_choices';
	/** On members made from an answer. */
	public const META_GUEST = '_pulse_question_guest_joined';
	/** A field people leave empty (it's hidden); bots fill it in. */
	public const TRAP = 'pulse_question_website';

	private const ACCOUNTS_PER_HOUR = 3;
	private const ACCOUNTS_PER_DAY  = 10;
	private const KEEP_UNCONFIRMED  = 7 * 86400; // 7 days.

	/** @var array<string, mixed>|null The answer being posted, between check() and posted(). */
	private static ?array $pending = null;
	/** posted, held or confirm: what happened to the guest's answer, for the page after. */
	private static ?string $outcome = null;
	private static bool $creating = false;

	public static function init(): void {
		add_action( 'pre_comment_on_post', array( self::class, 'relax' ), 1 );
		add_filter( 'pre_comment_approved', array( self::class, 'hold' ), 30, 2 );
		add_action( 'comment_post', array( self::class, 'posted' ), 5, 3 );
		add_action( Daily::CRON_HOOK, array( self::class, 'cleanup' ), 45 );
	}

	/** Visitors can answer with their email while the setting and Anyone can register are on. */
	public static function enabled(): bool {
		return (bool) Settings::get( 'guest_answers' ) && (bool) get_option( 'users_can_register' );
	}

	/** Whether the answer being posted waits for its emailed link. */
	public static function holding(): bool {
		return null !== self::$pending && empty( self::$pending['new'] );
	}

	/** Whether an account is being made for a guest (so the sign-up hooks leave it alone). */
	public static function creating(): bool {
		return self::$creating;
	}

	public static function outcome(): ?string {
		return self::$outcome;
	}

	/**
	 * The name shown with a guest's answer: the name they typed, else the start of their address.
	 * A name that is itself an email address shows only its start too.
	 */
	public static function displayName( string $name, string $email ): string {
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		if ( preg_match( '/^([^@\s]+)@[^@\s]+$/', $name, $m ) ) {
			$name = $m[1];
		}
		if ( '' === $name ) {
			$at   = strpos( $email, '@' );
			$name = false === $at ? '' : substr( $email, 0, $at );
		}
		return mb_substr( $name, 0, 50 );
	}

	/** The extra fields in the answer form for logged-out visitors. */
	public static function fields( string $suffix ): string {
		$html  = '<p class="pq-answer-form__field"><label for="pq-email' . esc_attr( $suffix ) . '">' . esc_html__( 'Your email', 'pulse-question' ) . '</label> '
			. '<input type="email" id="pq-email' . esc_attr( $suffix ) . '" name="email" autocomplete="email" required /> '
			. '<span class="pq-answer-form__help">' . esc_html__( 'Never shown. No password needed: we\'ll email you a link to log in.', 'pulse-question' ) . '</span></p>';
		$html .= '<p class="pq-answer-form__field"><label for="pq-name' . esc_attr( $suffix ) . '">' . esc_html__( 'Name to show (optional)', 'pulse-question' ) . '</label> '
			. '<input type="text" id="pq-name' . esc_attr( $suffix ) . '" name="author" autocomplete="nickname" maxlength="50" /></p>';
		$html .= '<p class="pq-answer-form__trap" aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">'
			. '<label>' . esc_html__( 'Leave this empty', 'pulse-question' ) . ' <input type="text" name="' . self::TRAP . '" tabindex="-1" autocomplete="off" /></label></p>';
		return $html . Members::fields();
	}

	/**
	 * Before WordPress checks a comment: on a question, a logged-out visitor doesn't need to be
	 * registered or give a name (the address is checked in check()).
	 */
	public static function relax( int|string $post_id ): void {
		if ( is_user_logged_in() || ! self::enabled() || get_post_type( (int) $post_id ) !== Questions::POST_TYPE ) {
			return;
		}
		add_filter( 'pre_option_comment_registration', '__return_zero' );
		add_filter( 'pre_option_require_name_email', '__return_zero' );
	}

	/**
	 * A logged-out visitor's answer, from Answers::check(): the address, the limits, the name.
	 *
	 * @param array<string, mixed> $data Comment data.
	 * @return array<string, mixed>
	 */
	public static function check( array $data ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WordPress's comment form.
		if ( ! empty( $_POST[ self::TRAP ] ) ) {
			self::stop( __( 'Something went wrong. Please try again.', 'pulse-question' ), 400 );
		}
		$offered   = ! empty( $_POST['pulse_question_join_offered'] );
		$list      = $offered && ! empty( $_POST['pulse_question_join'] );
		$marketing = $offered && ! empty( $_POST['pulse_question_marketing'] );
		// phpcs:enable
		$email = sanitize_email( (string) ( $data['comment_author_email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			self::stop( __( 'Please type your email address, so we can send you a link to log in next time.', 'pulse-question' ), 400 );
		}
		if ( ! EmailLink::canMail( $email ) ) {
			self::stop( __( 'We\'ve sent several emails to this address already today. Please use the link in one of them, or try again tomorrow.', 'pulse-question' ), 429 );
		}
		$user = get_user_by( 'email', $email );
		if ( $user instanceof \WP_User ) {
			self::$pending                = array(
				'new'       => false,
				'user'      => $user->ID,
				'offered'   => $offered,
				'list'      => $list,
				'marketing' => $marketing,
			);
			$data['comment_author']       = $user->display_name;
			$data['comment_author_email'] = $user->user_email;
		} else {
			if ( ! RateLimit::check( 'account:' . RateLimit::ip(), self::ACCOUNTS_PER_HOUR, HOUR_IN_SECONDS ) || ! RateLimit::check( 'account-day:' . RateLimit::ip(), self::ACCOUNTS_PER_DAY, DAY_IN_SECONDS ) ) {
				self::stop( __( 'Too many new accounts have been made from your connection. Please try again later.', 'pulse-question' ), 429 );
			}
			$name                         = self::displayName( sanitize_text_field( (string) ( $data['comment_author'] ?? '' ) ), $email );
			self::$pending                = array(
				'new'       => true,
				'email'     => $email,
				'name'      => $name,
				'offered'   => $offered,
				'list'      => $list,
				'marketing' => $marketing,
			);
			$data['comment_author']       = $name;
			$data['comment_author_email'] = $email;
		}
		$data['comment_author_url'] = '';
		return $data;
	}

	/**
	 * An answer from an address that already has an account waits for its link (spam stays spam).
	 *
	 * @param int|string|\WP_Error $approved WordPress's decision so far.
	 * @param array<string, mixed> $data     The comment.
	 * @return int|string|\WP_Error
	 */
	public static function hold( int|string|\WP_Error $approved, array $data ): int|string|\WP_Error {
		if ( ! self::holding() || is_wp_error( $approved ) || in_array( $approved, array( 'spam', 'trash' ), true ) ) {
			return $approved;
		}
		return self::STATUS;
	}

	/**
	 * The answer is saved: make the account or send the confirmation link.
	 *
	 * @param array<string, mixed> $data Comment data.
	 */
	public static function posted( int $comment_id, int|string $approved, array $data ): void {
		$p             = self::$pending;
		self::$pending = null;
		if ( null === $p ) {
			return;
		}
		if ( in_array( $approved, array( 'spam', 'trash' ), true ) ) {
			self::$outcome = 'held'; // No account and no email for spam; it looks the same to the sender.
			return;
		}
		$link_to = (string) get_permalink( (int) ( $data['comment_post_ID'] ?? 0 ) );

		if ( empty( $p['new'] ) ) {
			$user = get_userdata( (int) $p['user'] );
			if ( ! $user instanceof \WP_User ) {
				return;
			}
			self::attach( $comment_id, $user->ID, '' );
			if ( $p['offered'] && ! Members::wasAsked( $user->ID ) ) {
				add_comment_meta( $comment_id, self::META_CHOICES, ( $p['list'] ? 'l' : '' ) . ( $p['marketing'] ? 'm' : '' ), true );
			}
			EmailLink::mail(
				$user->user_email,
				__( 'Confirm your answer', 'pulse-question' ),
				sprintf(
					/* translators: 1: site name, 2: the link. */
					__( "Someone (hopefully you) answered a question on %1\$s with this email address. To post the answer, confirm it here:\n\n%2\$s\n\nThe link works once, for 3 days, and logs you in. If it wasn't you, ignore this email and the answer will be deleted.", 'pulse-question' ),
					EmailLink::siteName(),
					EmailLink::url( $user->ID, 'answer', EmailLink::ANSWER_TTL, $link_to, $comment_id )
				)
			);
			self::$outcome = 'confirm';
			return;
		}

		$user_id = self::createAccount( (string) $p['email'], (string) $p['name'] );
		self::$outcome = '1' === (string) $approved ? 'posted' : 'held';
		if ( is_wp_error( $user_id ) ) {
			return; // The answer stays, from a visitor without an account.
		}
		self::attach( $comment_id, $user_id, (string) $p['name'] );
		if ( $p['offered'] ) {
			if ( Settings::get( 'list_double_optin' ) ) {
				Members::defer( $user_id, (bool) $p['marketing'], (bool) $p['list'] );
			} else {
				Members::join( $user_id, (bool) $p['marketing'], (bool) $p['list'] );
			}
		}
		self::welcome( $user_id, '' !== $link_to ? $link_to . '#comment-' . $comment_id : '', (bool) get_user_meta( $user_id, Members::META_DEFERRED, true ) );
	}

	/** A member for a new address. */
	private static function createAccount( string $email, string $name ): int|\WP_Error {
		self::$creating = true;
		$user_id        = wp_insert_user(
			array(
				'user_login'   => GoogleLogin::username( $email ),
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $name,
				'nickname'     => $name,
				'role'         => (string) get_option( 'default_role', 'subscriber' ),
			)
		);
		self::$creating = false;
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		RateLimit::hit( 'account:' . RateLimit::ip(), HOUR_IN_SECONDS );
		RateLimit::hit( 'account-day:' . RateLimit::ip(), DAY_IN_SECONDS );
		update_user_meta( $user_id, self::META_GUEST, current_time( 'mysql', true ) );
		/**
		 * Fires when an account is made for a visitor who answered with their email.
		 *
		 * @param int $user_id The new member.
		 */
		do_action( 'pulse_question_guest_joined', $user_id );
		return $user_id;
	}

	/** The welcome email: a link to log in (which also confirms the address) and one to set a password. */
	private static function welcome( int $user_id, string $to, bool $deferred ): void {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$body = sprintf(
			/* translators: 1: site name, 2: the log-in link. */
			__( "Thanks for answering on %1\$s! We've made you a free account with this address, so next time you can answer, vote and reply without typing it again.\n\nConfirm your email and log in (the link works once, for 7 days):\n%2\$s", 'pulse-question' ),
			EmailLink::siteName(),
			EmailLink::url( $user_id, 'welcome', EmailLink::WELCOME_TTL, $to )
		);
		if ( $deferred ) {
			$body .= "\n" . __( 'Confirming also starts the emails you asked for.', 'pulse-question' );
		}
		$key = get_password_reset_key( $user );
		if ( ! is_wp_error( $key ) ) {
			$body .= "\n\n" . sprintf(
				/* translators: %s: the set-password link. */
				__( "Want a password as well? Set one here (this link works for a day):\n%s", 'pulse-question' ),
				network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' )
			);
		}
		$body .= "\n\n" . __( 'Any time, the log-in page can email you a new log-in link. If this wasn\'t you, you can ignore this email.', 'pulse-question' );
		EmailLink::mail( $user->user_email, __( 'Thanks for your answer', 'pulse-question' ), $body );
	}

	/** Put the answer under the member (and their name, if given). */
	private static function attach( int $comment_id, int $user_id, string $name ): void {
		global $wpdb;
		$fields = array( 'user_id' => $user_id );
		if ( '' !== $name ) {
			$fields['comment_author'] = $name;
		}
		$wpdb->update( $wpdb->comments, $fields, array( 'comment_ID' => $comment_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_comment() would refilter the whole comment.
		clean_comment_cache( $comment_id );
	}

	/**
	 * The member clicked the link for an unconfirmed answer: moderate it as usual.
	 *
	 * @return string Where to go next.
	 */
	public static function confirmAnswer( int $comment_id, int $user_id ): string {
		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof \WP_Comment || (int) $comment->user_id !== $user_id ) {
			return home_url( '/' );
		}
		$url = (string) get_permalink( (int) $comment->comment_post_ID );
		if ( self::STATUS === $comment->comment_approved ) {
			$choices = (string) get_comment_meta( $comment_id, self::META_CHOICES, true );
			delete_comment_meta( $comment_id, self::META_CHOICES );
			if ( '' !== $choices && ! Members::wasAsked( $user_id ) ) {
				Members::join( $user_id, str_contains( $choices, 'm' ), str_contains( $choices, 'l' ) );
			}
			Moderator::moderate( $comment );
			$comment = get_comment( $comment_id );
		}
		if ( $comment instanceof \WP_Comment && '1' === $comment->comment_approved ) {
			return $url . '#comment-' . $comment_id;
		}
		return add_query_arg( 'pulse_question_held', $comment_id, $url ) . '#pq-answers';
	}

	/** Delete answers nobody confirmed within 7 days. */
	public static function cleanup(): void {
		$ids = get_comments(
			array(
				'status'     => self::STATUS,
				'number'     => 50,
				'fields'     => 'ids',
				'date_query' => array(
					array(
						'column' => 'comment_date_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', time() - self::KEEP_UNCONFIRMED ),
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_comment( (int) $id, true );
		}
	}

	private static function stop( string $message, int $code ): never {
		wp_die(
			esc_html( $message ),
			esc_html__( 'Your answer wasn\'t posted', 'pulse-question' ),
			array(
				'response'  => (int) $code,
				'back_link' => true,
			)
		);
	}
}
