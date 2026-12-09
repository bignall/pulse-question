<?php
/**
 * Text helpers.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion;

final class Text {

	/**
	 * Plain text from WordPress's display text: titles and the site name come with HTML entities
	 * (wptexturize turns ' into &#8217;), which emails, share links and social posts would show as is.
	 */
	public static function plain( string $text ): string {
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** Words a question's text can have and still be shown whole where space is short. */
	public const SHORT_WORDS = 40;

	/**
	 * The short version of a question or tip, for cards, the home page, emails and shares.
	 *
	 * The excerpt if there is one; otherwise the text itself if it's short; otherwise its first
	 * words, ending at a sentence if one ends late enough. "more" says whether the full text has
	 * more to read than the short version.
	 *
	 * @param string $excerpt The excerpt (the "short version").
	 * @param string $content The text (HTML allowed).
	 * @param int    $words   Most words in a short version made from the text.
	 * @return array{text: string, more: bool, whole: bool} Plain text; whole is true when the text itself is the short version.
	 */
	public static function short( string $excerpt, string $content, int $words = self::SHORT_WORDS ): array {
		$full    = self::flat( $content );
		$excerpt = self::flat( $excerpt );
		if ( '' !== $excerpt ) {
			return array(
				'text'  => $excerpt,
				'more'  => '' !== $full && $full !== $excerpt,
				'whole' => false,
			);
		}
		$list = '' === $full ? array() : preg_split( '/\s+/u', $full );
		if ( count( $list ) <= $words ) {
			return array(
				'text'  => $full,
				'more'  => false,
				'whole' => true,
			);
		}
		$cut = implode( ' ', array_slice( $list, 0, $words ) );
		// End at the last sentence in it, if that keeps at least half.
		if ( preg_match( '/^(.*[.!?]["\x{201D}\x{2019})]?)\s/us', $cut . ' ', $m ) && count( (array) preg_split( '/\s+/u', $m[1] ) ) >= intdiv( $words, 2 ) ) {
			$cut = $m[1];
		} else {
			$cut = (string) preg_replace( '/[\s,;:\x{2013}\x{2014}-]+$/u', '', $cut ) . "\u{2026}";
		}
		return array(
			'text'  => $cut,
			'more'  => true,
			'whole' => false,
		);
	}

	/** Plain text on one line: no tags, entities decoded, spaces collapsed. */
	private static function flat( string $html ): string {
		$html = str_replace( array( '</p>', '<br>', '<br />', '<br/>' ), ' ', $html );
		$text = self::plain( strip_tags( $html ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Plain PHP, tested without WordPress.
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
