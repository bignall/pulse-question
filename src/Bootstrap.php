<?php
/**
 * Plugin definition: lifecycle handled by WP Foundation.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion;

use PulseQuestion\Vendor\Bignall\WPFoundation\Plugin;
use PulseQuestion\Vendor\Bignall\WPFoundation\Support\Handlers\RemoteRegistrationHandler;
use PulseQuestion\Vendor\Bignall\WPFoundation\Support\Support;

final class Bootstrap {

	public const PREFIX = 'pulse_question';

	public const SUPPORT_URL  = 'https://rbcreativesolutions.net/support/';
	public const PRIVACY_URL  = 'https://rbcreativesolutions.net/privacy-policy/';
	public const REGISTER_URL = 'https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register';

	/** The support box on the Settings and Queue screens, with free registration shared with RB Creative Solutions' other plugins. */
	public static function support(): Support {
		return Support::make( self::SUPPORT_URL )
			->author( 'RB Creative Solutions' )
			->group( 'rb-creative-solutions' )
			->registration(
				new RemoteRegistrationHandler( self::REGISTER_URL ),
				perks: array(
					__( 'Priority email support', 'pulse-question' ),
					__( 'Early access to new versions', 'pulse-question' ),
					__( 'Ideas for getting more people answering', 'pulse-question' ),
				),
				privacyUrl: self::PRIVACY_URL,
				confirmByEmail: true
			)
			->screens( Questions::POST_TYPE . '_page_' . Admin\QueuePage::SLUG )
			// Not on WordPress.org yet, so no review link in the footer.
			->reviewUrl( '' );
	}

	public static function plugin( string $file ): Plugin {
		// Data saved before 0.6.0 used the prefix pq_; move it before WP Foundation reads its version.
		PrefixMigration::maybeRun();
		return Plugin::create( $file, self::PREFIX )
			->requires( php: '8.1', wp: '6.4' )
			->settings( Settings::store() )
			->options(
				array(
					Daily::OPTION => array(),
					Claude\Generator::LOG => array(),
					Members\MailingList::LOG => array(),
					Email\DailyEmail::STATE => array(),
					Email\DailyEmail::LOG => array(),
					Social\Webhook::STATE => array(),
					Social\Webhook::LOG => array(),
					'pulse_question_social_secret'       => '',
					Sharing\Share::ID . '_share_keys'   => array(), // Sharing keys (hashes only).
					Admin\Setup::OPTION     => array(),
				)
			)
			->tables( new Answers\VotesTable() )
			->task( new LifecycleTask() )
			->capabilities(
				array(
					'administrator' => array( Questions::CAPABILITY ),
					'editor' => array( Questions::CAPABILITY ),
				)
			)
			->cron( Daily::CRON_HOOK, 'hourly' )
			->postTypes( Questions::POST_TYPE )
			->taxonomies( Questions::TAXONOMY )
			->flushRewriteRules()
			->migration( '0.14.1', array( Migrations::class, 'repairShortVersions' ) )
			->deactivationSurvey()
			->deleteDataOnUninstall( static fn (): bool => (bool) Settings::get( 'remove_data' ) )
			->onReady( static fn ( Plugin $plugin ) => App::boot( $plugin ) )
			// On init, so its translated text isn't loaded too early.
			->onReady(
				static function ( Plugin $plugin ): void {
					add_action( 'init', static fn () => $plugin->support( self::support() ) );
				}
			);
	}
}
