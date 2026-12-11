<?php
/**
 * [pulse_question]                          today's question
 * [pulse_question background="0"]           without its background text
 * [pulse_question answers="5"]              with its five top answers (0 = none)
 * [pulse_question recent="0" box="0"]       without recent answers or the answer box
 * [pulse_question_answer_box]              the answer box for today's question
 * [pulse_question_top_answers count="3"]    today's top answers (yesterday's until today has some)
 * [pulse_question_recent_answers count="5"] the newest answers to any question
 * [pulse_question_answers_button id="12"]   a question's answers button, as on the cards (for page builders)
 * [pulse_question_share id="12"]           a question's share links (today's without an id)
 * [pulse_question_image id="12"]           a question's featured image, or nothing without one (for page builders)
 * [pulse_question_image size="medium_large" class="pq-card__image" loading="lazy"]
 * [pulse_question_image fallback="logo"]   the site's logo on a soft panel when there's no image (wide screens only)
 * [pulse_question_short id="12"]           a question's short text, with "Read more" when its page has more
 * [pulse_question_short format="text"]     the short text alone, as plain text (inside a builder's own <p>)
 * [pulse_question_past]                     cards of past questions, with page links
 * [pulse_question_past count="6" paged="0"] the six latest, no page links
 * [pulse_question_past category="ethics"]   one category (slug or id)
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Front;

use PulseQuestion\Questions;

final class Shortcodes {

	public static function init(): void {
		add_shortcode( 'pulse_question', array( self::class, 'today' ) );
		add_shortcode( 'pulse_question_past', array( self::class, 'past' ) );
		add_shortcode( 'pulse_question_answer_box', static fn (): string => Render::answerBox() );
		add_shortcode( 'pulse_question_top_answers', static fn ( $atts = array() ): string => Render::topAnswers( self::count( $atts, 'home_top_answers', 10 ) ) );
		add_shortcode( 'pulse_question_recent_answers', static fn ( $atts = array() ): string => Render::recentAnswers( self::count( $atts, 'home_recent_answers', 20 ) ) );
		add_shortcode(
			'pulse_question_share',
			static function ( $atts = array() ): string {
				$id = (int) ( ( (array) $atts )['id'] ?? 0 );
				if ( $id <= 0 ) {
					$today = \PulseQuestion\Daily::current();
					$id    = null !== $today ? (int) $today['id'] : 0;
				}
				return $id > 0 && Questions::POST_TYPE === get_post_type( $id ) ? Render::shareLinks( $id ) : '';
			}
		);
		add_shortcode( 'pulse_question_image', array( self::class, 'image' ) );
		add_shortcode( 'pulse_question_short', array( self::class, 'short' ) );
		add_shortcode(
			'pulse_question_answers_button',
			static function ( $atts = array() ): string {
				$id = (int) ( ( (array) $atts )['id'] ?? 0 );
				$id = $id > 0 ? $id : (int) get_the_ID();
				return Questions::POST_TYPE === get_post_type( $id ) ? Render::cardButton( $id ) : '';
			}
		);
	}

	/** @param array<string, string>|string $atts Attributes. */
	public static function today( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'background' => '1',
				'answers'    => '',
				'recent'     => '',
				'box'        => '',
			),
			(array) $atts,
			'pulse_question'
		);
		$num = static fn ( string $v ): int => '' === $v ? -1 : max( 0, (int) $v );
		return Render::today( '0' !== $atts['background'], $num( $atts['answers'] ), $num( $atts['recent'] ), $num( $atts['box'] ) > 0 ? 1 : $num( $atts['box'] ) );
	}

	/**
	 * A question's featured image in a figure, or '' without one.
	 *
	 * @param array<string, string>|string $atts id (the current question, else today's), size, class, loading (lazy or eager).
	 */
	public static function image( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'       => '0',
				'size'     => 'large',
				'class'    => 'pq-image',
				'loading'  => 'lazy',
				'fallback' => '',
			),
			(array) $atts,
			'pulse_question_image'
		);
		$id = self::questionId( (string) $atts['id'] );
		if ( ! $id ) {
			return '';
		}
		Render::style();
		$classes = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $atts['class'] ) ?: array() ) ) );
		$classes = '' !== $classes ? $classes : 'pq-image';
		$image   = Render::image( $id, sanitize_key( (string) $atts['size'] ) ?: 'large', $classes, 'eager' === $atts['loading'] );
		return '' === $image && 'logo' === $atts['fallback'] ? Render::imageFallback( $classes ) : $image;
	}

	/**
	 * A question's short text (see Questions::short()).
	 *
	 * @param array<string, string>|string $atts id (the current question, else today's); format "html" (default: the text with a "Read more" link when there's more) or "text" (plain text alone); more="0" leaves the link out.
	 */
	public static function short( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'     => '0',
				'format' => 'html',
				'more'   => '1',
			),
			(array) $atts,
			'pulse_question_short'
		);
		$id   = self::questionId( (string) $atts['id'] );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		$short = Questions::short( $post );
		if ( 'text' === $atts['format'] ) {
			return esc_html( $short['text'] );
		}
		Render::style();
		$html = $short['html'];
		if ( $short['more'] && '0' !== $atts['more'] ) {
			$html .= '<p class="pq-read-more"><a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html__( 'Read more', 'pulse-question' ) . ' &rarr;</a></p>';
		}
		return $html;
	}

	/**
	 * The question an attribute names: its id; else the one being shown (in a loop or on its page); else today's.
	 */
	private static function questionId( string $value ): int {
		$id = (int) $value;
		if ( $id <= 0 && Questions::POST_TYPE === get_post_type() ) {
			$id = (int) get_the_ID();
		}
		if ( $id <= 0 ) {
			$today = \PulseQuestion\Daily::current();
			$id    = null !== $today ? (int) $today['id'] : 0;
		}
		return $id > 0 && Questions::POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/** @param array<string, string>|string $atts Attributes. */
	public static function past( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'count'    => '0',
				'category' => '',
				'paged'    => '1',
			),
			(array) $atts,
			'pulse_question_past'
		);
		return Render::past( (int) $atts['count'], self::categoryId( (string) $atts['category'] ), '0' !== $atts['paged'] );
	}

	/**
	 * A count attribute, or the setting when it's missing.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	private static function count( array|string $atts, string $setting, int $max ): int {
		$atts = (array) $atts;
		return isset( $atts['count'] ) && '' !== $atts['count'] ? max( 0, min( $max, (int) $atts['count'] ) ) : (int) \PulseQuestion\Settings::get( $setting );
	}

	public static function categoryId( string $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		if ( ctype_digit( $value ) ) {
			return (int) $value;
		}
		$term = get_term_by( 'slug', sanitize_title( $value ), Questions::TAXONOMY );
		return $term instanceof \WP_Term ? $term->term_id : -1;
	}
}
