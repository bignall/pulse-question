<?php
/**
 * Members: answers come from accounts (made for visitors who answer with just their email, see
 * Guests), and every new member is offered the mailing list.
 *
 * The sign-up form (wp-login.php?action=register) gets a "send me the question of the day" box
 * and a marketing box, both optional and unticked unless a setting ticks them. Members who signed up before
 * (or elsewhere) see the same boxes once, with their first answer. The choice is recorded on the
 * user (for this site only, on a multisite network: see SiteMeta) and passed to MailingList.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

use PulseQuestion\Settings;

final class Members {

	public const META_JOINED    = '_pulse_question_joined';
	public const META_MARKETING = '_pulse_question_marketing';
	/** When the member was offered the boxes, whatever they chose. */
	public const META_ASKED = '_pulse_question_join_asked';
	/** When the member proved their address by using an emailed link (EmailLink). */
	public const META_CONFIRMED = '_pulse_question_email_confirmed';
	/** Choices waiting for the member to prove their address: list, marketing or both. */
	public const META_DEFERRED = '_pulse_question_join_deferred';

	/**
	 * Optional field in a sign-up form: the page to go to, instead of redirect_to, when the member's
	 * address is already confirmed in FluentCRM and so no confirmation email is coming.
	 */
	public const CONFIRMED_FIELD = 'pulse_question_confirmed_to';

	public static function init(): void {
		add_action( 'register_form', array( self::class, 'signupFields' ) );
		add_action( 'user_register', array( self::class, 'signedUp' ) );
	}

	public static function hasJoined( int $user_id ): bool {
		return $user_id > 0 && '' !== SiteMeta::get( $user_id, self::META_JOINED );
	}

	/** Whether the member has seen the boxes (and so isn't offered them again). */
	public static function wasAsked( int $user_id ): bool {
		return self::hasJoined( $user_id ) || '' !== SiteMeta::get( $user_id, self::META_ASKED );
	}

	/** Record the member's choice and subscribe them to what they chose. */
	public static function join( int $user_id, bool $marketing, bool $list = true ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		Registration::addToSite( $user_id );
		SiteMeta::set( $user_id, self::META_ASKED, current_time( 'mysql', true ) );
		SiteMeta::set( $user_id, self::META_MARKETING, $marketing ? 1 : 0 );
		if ( $list ) {
			SiteMeta::set( $user_id, self::META_JOINED, current_time( 'mysql', true ) );
		}
		if ( ! $list && ! $marketing ) {
			return;
		}
		MailingList::subscribe( $user_id, $marketing, $list );
		/**
		 * Fires when a member chooses the daily question email, marketing email or both.
		 *
		 * @param int  $user_id   The member.
		 * @param bool $marketing Whether they chose marketing email.
		 * @param bool $list      Whether they chose the daily question email.
		 */
		do_action( 'pulse_question_member_joined', $user_id, $marketing, $list );
	}

	/** Whether the member proved their address with an emailed link. */
	public static function emailConfirmed( int $user_id ): bool {
		return $user_id > 0 && '' !== (string) get_user_meta( $user_id, self::META_CONFIRMED, true );
	}

	/**
	 * Record the member's choice now, but subscribe them only once they've proved their address
	 * (confirmEmail()). For visitors who answered with an email nobody has confirmed yet, while
	 * double opt-in is on: the link we email them counts as the confirmation.
	 */
	public static function defer( int $user_id, bool $marketing, bool $list ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		if ( ! $list && ! $marketing ) {
			self::join( $user_id, false, false );
			return;
		}
		SiteMeta::set( $user_id, self::META_ASKED, current_time( 'mysql', true ) );
		SiteMeta::set( $user_id, self::META_MARKETING, $marketing ? 1 : 0 );
		SiteMeta::set( $user_id, self::META_DEFERRED, $list ? ( $marketing ? 'both' : 'list' ) : 'marketing' );
	}

	/** The member used an emailed link: their address is theirs. Deferred choices go through. */
	public static function confirmEmail( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		if ( ! self::emailConfirmed( $user_id ) ) {
			update_user_meta( $user_id, self::META_CONFIRMED, current_time( 'mysql', true ) );
		}
		$deferred = SiteMeta::get( $user_id, self::META_DEFERRED );
		if ( '' !== $deferred ) {
			SiteMeta::delete( $user_id, self::META_DEFERRED );
			self::join( $user_id, 'list' !== $deferred, 'marketing' !== $deferred );
		}
	}

	/** The two boxes (unticked unless the setting ticks them), for the sign-up form and the first answer. */
	public static function fields(): string {
		$list      = (string) Settings::get( 'list_label' );
		$marketing = (string) Settings::get( 'marketing_label' );
		$checked   = Settings::get( 'join_prechecked' ) ? ' checked' : '';
		$html      = '<input type="hidden" name="pulse_question_join_offered" value="1" />';
		$html     .= '<p class="pq-join"><label><input type="checkbox" name="pulse_question_join" value="1"' . $checked . ' /> ' . esc_html( $list ) . '</label></p>';
		if ( '' !== $marketing ) {
			$html .= '<p class="pq-join"><label><input type="checkbox" name="pulse_question_marketing" value="1"' . $checked . ' /> ' . esc_html( $marketing ) . '</label></p>';
		}
		return $html;
	}

	public static function signupFields(): void {
		echo self::fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
	}

	/** Apply the boxes from a submitted form, if the form showed them. */
	public static function fromForm( int $user_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WordPress's own registration and comment forms.
		if ( ! empty( $_POST['pulse_question_join_offered'] ) ) {
			self::join( $user_id, ! empty( $_POST['pulse_question_marketing'] ), ! empty( $_POST['pulse_question_join'] ) );
		}
		// phpcs:enable
	}

	/** The boxes ticked in the submitted form: l (daily email), m (marketing), lm, or '' for none. */
	public static function postedChoices(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WordPress's own registration form.
		if ( empty( $_POST['pulse_question_join_offered'] ) ) {
			return '';
		}
		return ( empty( $_POST['pulse_question_join'] ) ? '' : 'l' ) . ( empty( $_POST['pulse_question_marketing'] ) ? '' : 'm' );
		// phpcs:enable
	}

	public static function signedUp( int $user_id ): void {
		if ( Guests::creating() ) {
			return; // Guests applies the boxes itself (they may wait for the emailed link).
		}
		self::fromForm( $user_id );
		self::goToConfirmedPage( $user_id );
	}

	/** Send a finished sign-up to the form's page for confirmed members, if FluentCRM says they are one. */
	public static function goToConfirmedPage( int $user_id ): void {
		if ( MailingList::isConfirmed( $user_id ) && '' !== self::confirmedPage() ) {
			// WordPress has no hook of its own for where a finished sign-up goes.
			add_filter( 'wp_redirect', array( self::class, 'confirmedRedirect' ) );
		}
	}

	/** Where a finished sign-up goes when the address is already confirmed. */
	public static function confirmedRedirect( string $location ): string {
		$page = self::confirmedPage();
		return '' !== $page ? $page : $location;
	}

	/** The page the sign-up form gave for confirmed members, if it's on this site; '' otherwise. */
	public static function confirmedPage(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress's own registration form; only picks where to go next.
		$page = isset( $_POST[ self::CONFIRMED_FIELD ] ) && is_string( $_POST[ self::CONFIRMED_FIELD ] ) ? esc_url_raw( wp_unslash( $_POST[ self::CONFIRMED_FIELD ] ) ) : '';
		return '' !== $page ? wp_validate_redirect( $page, '' ) : '';
	}
}
