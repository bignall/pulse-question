<?php
/**
 * The line at the bottom of every Pulse Question screen, where WordPress says "Thank you for
 * creating with WordPress", and this plugin's version.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Admin;

use PulseQuestion\App;
use PulseQuestion\Questions;

final class Footer {

	public static function init(): void {
		// After the shared support box's own footer line.
		add_filter( 'admin_footer_text', array( self::class, 'text' ), 20 );
		add_filter( 'update_footer', array( self::class, 'version' ), 20 );
	}

	/** Whether this is one of our screens: questions, their categories, and every page in our menu. */
	private static function isOurs(): bool {
		$screen = get_current_screen();
		return null !== $screen
			&& ( Questions::POST_TYPE === $screen->post_type || str_starts_with( $screen->id, Questions::POST_TYPE . '_page_' ) );
	}

	/**
	 * A thank-you. (It can ask for a review once the plugin is on WordPress.org.)
	 *
	 * @param mixed $text Footer text.
	 * @return mixed
	 */
	public static function text( $text ) {
		if ( ! self::isOurs() ) {
			return $text;
		}
		$line = sprintf(
			/* translators: 1: Pulse Question, 2: link to RB Creative Solutions */
			esc_html__( 'Thank you for using %1$s, from %2$s!', 'pulse-question' ),
			'<strong>Pulse Question</strong>',
			AboutPage::anchor( AboutPage::SITE, 'RB Creative Solutions' )
		);
		// Someone who hid the support box gets "Show the support box" in the line this replaces, and
		// nowhere else: keep it.
		if ( is_string( $text ) && preg_match( '#<a [^>]*admin-post\.php\?action=[^>]*>.*?</a>#s', $text, $show ) ) {
			$line .= ' ' . $show[0];
		}
		return $line;
	}

	/**
	 * This plugin's version, where WordPress shows its own.
	 *
	 * @param mixed $text Footer text.
	 * @return mixed
	 */
	public static function version( $text ) {
		return self::isOurs() ? esc_html( 'Pulse Question ' . App::version() ) : $text;
	}
}
