<?php
/**
 * Adds members to the mailing list: FluentCRM on this site, FluentCRM on another site (its REST
 * API, with an application password), or nothing (hook pulse_question_member_joined to use
 * another service).
 *
 * New contacts are added as "pending" by default, so FluentCRM sends its double opt-in email and
 * only confirmed addresses get mail. Members who proved their address with one of our emailed
 * links (EmailLink) are added as "subscribed": that link was the confirmation. A subscription that can't be sent (the other site is down)
 * is retried on the hourly check.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Members;

use PulseQuestion\Daily;
use PulseQuestion\Settings;

final class MailingList {

	/** On the user while a subscription still has to be sent. */
	public const META_PENDING = '_pulse_question_list_pending';
	public const LOG          = 'pulse_question_list_log';

	/** @var array<int, string> FluentCRM's status for each contact added in this request, by user id. */
	private static array $statuses = array();

	public static function init(): void {
		add_action( Daily::CRON_HOOK, array( self::class, 'retry' ), 40 );
	}

	public static function provider(): string {
		$p = (string) Settings::get( 'list_provider' );
		return in_array( $p, array( 'none', 'fluentcrm', 'fluentcrm_remote' ), true ) ? $p : 'none';
	}

	public static function localAvailable(): bool {
		return function_exists( 'FluentCrmApi' );
	}

	/**
	 * @return list<int> List ids from a "3, 7" setting.
	 */
	private static function ids( string $setting ): array {
		return array_values( array_filter( array_map( 'intval', preg_split( '/[\s,]+/', (string) Settings::get( $setting ) ) ?: array() ) ) );
	}

	/** @return array<string, mixed> */
	public static function contact( int $user_id, bool $marketing, bool $list = true ): array {
		$user  = get_userdata( $user_id );
		$lists = $list ? self::ids( 'list_ids' ) : array();
		if ( $marketing ) {
			$lists = array_values( array_unique( array_merge( $lists, self::ids( 'marketing_list_ids' ) ) ) );
		}
		return array(
			'email'         => $user ? $user->user_email : '',
			'first_name'    => $user ? (string) $user->first_name : '',
			'last_name'     => $user ? (string) $user->last_name : '',
			'status'        => self::status( $user_id ),
			'lists'         => $lists,
			'tags'          => self::ids( 'list_tag_ids' ),
			// For a "Signup site" contact field (slug signup_site), so one FluentCRM shared by
			// several sites can say which one in its emails: {{contact.custom.signup_site}}.
			// FluentCRM ignores it if there's no such field.
			'custom_values' => array( 'signup_site' => self::siteName() ),
		);
	}

	/**
	 * Pending (FluentCRM sends its confirmation email) while double opt-in is on, unless the
	 * member already proved their address with one of our emailed links.
	 */
	public static function status( int $user_id ): string {
		return Settings::get( 'list_double_optin' ) && ! Members::emailConfirmed( $user_id ) ? 'pending' : 'subscribed';
	}

	/** The site name sent with each contact, for FluentCRM's "Signup site" field. */
	public static function siteName(): string {
		$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return trim( (string) apply_filters( 'pulse_question_signup_site', $name ) );
	}

	/**
	 * Whether FluentCRM, asked in this request, said the member is already subscribed. It sends no
	 * confirmation email then, so they shouldn't be told to look for one.
	 */
	public static function isConfirmed( int $user_id ): bool {
		return 'subscribed' === ( self::$statuses[ $user_id ] ?? '' );
	}

	public static function subscribe( int $user_id, bool $marketing, bool $list = true ): bool {
		$provider = self::provider();
		if ( 'none' === $provider ) {
			return true;
		}
		$contact = self::contact( $user_id, $marketing, $list );
		if ( '' === $contact['email'] ) {
			return false;
		}
		unset( self::$statuses[ $user_id ] );
		$result = 'fluentcrm' === $provider ? self::local( $contact ) : self::remote( $contact );
		self::log( $user_id, is_array( $result ) ? '' : $result );
		if ( is_array( $result ) ) {
			self::$statuses[ $user_id ] = $result['status'];
			SiteMeta::delete( $user_id, self::META_PENDING );
			return true;
		}
		SiteMeta::set( $user_id, self::META_PENDING, $list ? ( $marketing ? 'marketing' : 'list' ) : 'marketing_only' );
		return false;
	}

	/**
	 * FluentCRM on this site.
	 *
	 * @param array<string, mixed> $contact Contact.
	 * @return array{status: string}|string The contact's status now, or what went wrong.
	 */
	private static function local( array $contact ): array|string {
		if ( ! self::localAvailable() ) {
			return __( 'FluentCRM isn\'t active on this site.', 'pulse-question' );
		}
		try {
			$subscriber = FluentCrmApi( 'contacts' )->createOrUpdate( $contact );
			if ( $subscriber && 'pending' === ( $subscriber->status ?? '' ) && method_exists( $subscriber, 'sendDoubleOptinEmail' ) ) {
				$subscriber->sendDoubleOptinEmail();
			}
			return $subscriber ? array( 'status' => (string) ( $subscriber->status ?? '' ) ) : __( 'FluentCRM didn\'t add the contact.', 'pulse-question' );
		} catch ( \Throwable $e ) {
			return '' !== $e->getMessage() ? $e->getMessage() : get_class( $e );
		}
	}

	/**
	 * FluentCRM on another site, through its REST API. It answers with the saved contact, whose
	 * status stays "subscribed" if it was, even though we ask for "pending".
	 *
	 * @param array<string, mixed> $contact Contact.
	 * @return array{status: string}|string The contact's status now ('' if not given), or what went wrong.
	 */
	private static function remote( array $contact ): array|string {
		$url  = untrailingslashit( (string) Settings::get( 'list_remote_url' ) );
		$user = (string) Settings::get( 'list_remote_user' );
		$pass = (string) Settings::get( 'list_remote_password' );
		if ( '' === $url || '' === $user || '' === $pass ) {
			return __( 'The other site\'s address, user name or application password is missing in Settings.', 'pulse-question' );
		}
		// ?rest_route= works whatever the other site's permalink settings are.
		$response = wp_remote_post(
			add_query_arg( 'rest_route', '/fluent-crm/v2/subscribers', $url . '/' ),
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $user . ':' . $pass ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'Content-Type'  => 'application/json',
				),
				// FluentCRM only sends its confirmation email over REST when asked to.
				'body'    => (string) wp_json_encode(
					$contact + array(
						'__force_update' => 'yes',
						'double_optin' => 'pending' === $contact['status'],
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		// Only a FluentCRM answer counts (a 200 page from a site without FluentCRM doesn't).
		if ( $code >= 200 && $code < 300 && is_array( $body ) && ( isset( $body['contact'] ) || isset( $body['subscriber'] ) || isset( $body['id'] ) ) ) {
			$saved  = $body['contact'] ?? $body['subscriber'] ?? $body;
			$status = is_array( $saved ) ? ( $saved['status'] ?? '' ) : '';
			return array( 'status' => is_string( $status ) ? $status : '' );
		}
		if ( $code >= 200 && $code < 300 ) {
			return __( 'The other site answered, but not like FluentCRM. Check the address and that FluentCRM is active there.', 'pulse-question' );
		}
		$why = sprintf(
			/* translators: 1: HTTP status code, 2: message. */
			__( 'The other site answered HTTP %1$d: %2$s', 'pulse-question' ),
			$code,
			is_array( $body ) && isset( $body['message'] ) ? (string) $body['message'] : ''
		);
		if ( 401 === $code || 403 === $code ) {
			$why .= ' ' . __( '(Test connection, above, finds out why.)', 'pulse-question' );
		}
		return $why;
	}

	/** Send subscriptions that failed before. */
	public static function retry(): void {
		if ( 'none' === self::provider() ) {
			return;
		}
		$users = get_users(
			array(
				'blog_id'  => 0, // The key is this site's; they may not be a member of it.
				'meta_key' => SiteMeta::key( self::META_PENDING ), // phpcs:ignore WordPress.DB.SlowDBQuery
				'number'   => 20,
				'fields'   => 'ids',
			)
		);
		foreach ( $users as $user_id ) {
			$pending = SiteMeta::get( (int) $user_id, self::META_PENDING );
			self::subscribe( (int) $user_id, 'list' !== $pending, 'marketing_only' !== $pending );
		}
	}

	/** @return list<array{time: int, user: int, ok: bool, error: string}> */
	public static function history(): array {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	private static function log( int $user_id, string $error ): void {
		$log = self::history();
		array_unshift(
			$log,
			array(
				'time'  => time(),
				'user'  => $user_id,
				'ok'    => '' === $error,
				'error' => $error,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 20 ), false );
	}
}
