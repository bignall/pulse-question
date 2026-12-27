<?php
/**
 * Wires the plugin's runtime services once WP Foundation says it's ready.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion;

use PulseQuestion\Vendor\Bignall\WPFoundation\Plugin;

final class App {

	private static ?Plugin $plugin = null;

	public static function boot( Plugin $plugin ): void {
		self::$plugin = $plugin;

		Questions::init();
		Daily::init();
		Todo::init();
		Claude\TopUp::init();
		Answers\Answers::init();
		Answers\Moderator::init();
		Answers\Actions::init();
		Members\SiteMeta::init();
		Members\Members::init();
		Members\Registration::init();
		Members\GoogleLogin::init();
		Members\Guests::init();
		Members\EmailLink::init();
		Members\MailingList::init();
		Email\DailyEmail::init();
		Social\Webhook::init();
		Social\ShareTags::init();
		Sharing\Share::init();
		Branding::init();
		Front\AnswersView::init();
		Front\LoginLinks::init();
		Front\Render::init();
		Front\AdNetworkSources::init();
		Front\Shortcodes::init();
		Front\Blocks::init();
		Front\Templates::init();
		Front\QueryViews::init();

		if ( is_admin() ) {
			Admin\QueuePage::init( $plugin );
			Admin\QuestionEditor::init();
			Admin\SettingsPage::init( $plugin );
			Admin\Setup::init();
			Admin\AnswersAdmin::init();
			Admin\HelpPage::init();
			Admin\AboutPage::init();
			Admin\Footer::init();
		}
	}

	public static function plugin(): Plugin {
		return self::$plugin;
	}

	public static function url( string $path = '' ): string {
		return plugins_url( $path, PULSE_QUESTION_FILE );
	}

	public static function version(): string {
		return null !== self::$plugin ? self::$plugin->currentVersion() : '0';
	}
}
