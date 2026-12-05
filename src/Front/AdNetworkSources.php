<?php
/**
 * Recent answers and past questions as Ad Network content sources.
 *
 * With Ad Network (0.5.0+) active, each page view shows a random pick from the newest answers and
 * questions, with newer ones more likely; how many to pick from and how strongly to favour new
 * ones are set in Ads → Settings → Content sources. Ad Network picks again in the browser when
 * the page came from a cache, so cached pages vary too. Without Ad Network, Render shows the
 * newest as before.
 *
 * Past questions is a source of posts, so with Ad Network 0.7.0+ any post loop can use it:
 * adn_random = pulse-question/past-questions in an Etch loop, or "Random pick" in a Query Loop
 * block (with the post type set to Questions).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Front;

use PulseQuestion\Daily;
use PulseQuestion\Questions;

final class AdNetworkSources {

	public const RECENT_ANSWERS = 'pulse-question/recent-answers';
	public const PAST_QUESTIONS = 'pulse-question/past-questions';

	/** Most items a page may ask to leave out. */
	private const MAX_EXCLUDE = 50;

	public static function init(): void {
		add_action( 'adn_register_sources', array( self::class, 'register' ) );
	}

	/**
	 * A source's spot, or null when Ad Network isn't there to show it (so Render uses its own list).
	 *
	 * @param array<string, mixed> $args Args for the source.
	 */
	public static function spot( string $source, int $count, array $args ): ?string {
		if ( ! function_exists( 'adn_source_spot' ) ) {
			return null;
		}
		$html = (string) adn_source_spot( $source, $count, $args );
		return '' !== $html ? $html : null;
	}

	public static function register(): void {
		if ( ! function_exists( 'adn_register_source' ) ) {
			return;
		}
		adn_register_source(
			self::RECENT_ANSWERS,
			array(
				'label'       => __( 'Recent answers (Pulse Question)', 'pulse-question' ),
				'description' => __( 'The "Recent answers" list under today\'s question and in [pulse_question_recent_answers].', 'pulse-question' ),
				'type'        => 'comments',
				'items'       => array( self::class, 'answerItems' ),
				'render'      => array( self::class, 'renderAnswers' ),
				'args'        => array( self::class, 'answerArgs' ),
				'defaults'    => array(
					'pool'      => 50,
					'half_life' => 3,
				),
			)
		);
		adn_register_source(
			self::PAST_QUESTIONS,
			array(
				'label'       => __( 'Past questions (Pulse Question)', 'pulse-question' ),
				'description' => __( 'The past question cards in [pulse_question_past] and the Past Questions block (shown without page links), and post loops that use this source.', 'pulse-question' ),
				// Its IDs are posts, so Ad Network 0.7.0+ can use it in any post loop.
				'type'        => 'posts',
				'items'       => array( self::class, 'questionItems' ),
				'render'      => array( self::class, 'renderQuestions' ),
				'args'        => array( self::class, 'questionArgs' ),
				'defaults'    => array(
					'pool'      => 60,
					'half_life' => 14,
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $raw Args from the page.
	 * @return array{exclude: list<int>}
	 */
	public static function answerArgs( array $raw ): array {
		$ids = array_values( array_filter( array_map( 'absint', (array) ( $raw['exclude'] ?? array() ) ) ) );
		return array( 'exclude' => array_slice( array_unique( $ids ), 0, self::MAX_EXCLUDE ) );
	}

	/**
	 * @param array<string, mixed> $raw Args from the page.
	 * @return array{category: int}
	 */
	public static function questionArgs( array $raw ): array {
		$category = absint( $raw['category'] ?? 0 );
		return array( 'category' => $category > 0 && term_exists( $category, Questions::TAXONOMY ) ? $category : 0 );
	}

	/**
	 * The newest published answers, newest first.
	 *
	 * @param int                  $pool How many (0 = all).
	 * @param array<string, mixed> $args Cleaned args.
	 * @return list<array{id: int, time: int}>
	 */
	public static function answerItems( int $pool, array $args ): array {
		$answers = get_comments(
			array(
				'post_type'       => Questions::POST_TYPE,
				'status'          => 'approve',
				'parent'          => 0,
				'type'            => 'comment',
				'number'          => $pool > 0 ? $pool : '',
				'comment__not_in' => (array) ( $args['exclude'] ?? array() ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams
				'orderby'         => 'comment_date_gmt',
				'order'           => 'DESC',
			)
		);
		$out = array();
		foreach ( (array) $answers as $answer ) {
			$out[] = array(
				'id'   => (int) $answer->comment_ID,
				'time' => (int) strtotime( $answer->comment_date_gmt . ' UTC' ),
			);
		}
		return $out;
	}

	/**
	 * @param list<int>            $ids  Picked answers, in the order to show.
	 * @param array<string, mixed> $args Cleaned args.
	 */
	public static function renderAnswers( array $ids, array $args ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$answers = get_comments(
			array(
				'comment__in' => array_map( 'intval', $ids ),
				'orderby'     => 'comment__in',
				'status'      => 'approve',
			)
		);
		return Render::answerList( (array) $answers );
	}

	/**
	 * The most recently asked questions before today, most recent first.
	 *
	 * @param int                  $pool How many (0 = all).
	 * @param array<string, mixed> $args Cleaned args.
	 * @return list<array{id: int, time: int}>
	 */
	public static function questionItems( int $pool, array $args ): array {
		$today = Daily::stored();
		$query = array(
			'post_type'              => Questions::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => $pool > 0 ? $pool : -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_key'               => Questions::META_LAST, // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'                => array(
				'meta_value' => 'DESC', // phpcs:ignore WordPress.DB.SlowDBQuery
				'ID'         => 'DESC',
			),
			'post__not_in'           => $today ? array( $today['id'] ) : array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams
		);
		$category = (int) ( $args['category'] ?? 0 );
		if ( $category > 0 ) {
			$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => Questions::TAXONOMY,
					'terms'    => $category,
				),
			);
		}
		$ids = ( new \WP_Query( $query ) )->posts;
		update_meta_cache( 'post', $ids );

		$zone = wp_timezone();
		$out  = array();
		foreach ( $ids as $id ) {
			$day  = (string) get_post_meta( (int) $id, Questions::META_LAST, true );
			$date = '' !== $day ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $day, $zone ) : false;
			$out[] = array(
				'id'   => (int) $id,
				'time' => $date ? $date->getTimestamp() : (int) get_post_time( 'U', true, (int) $id ),
			);
		}
		return $out;
	}

	/**
	 * @param list<int>            $ids  Picked questions, in the order to show.
	 * @param array<string, mixed> $args Cleaned args.
	 */
	public static function renderQuestions( array $ids, array $args ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$posts = get_posts(
			array(
				'post_type'      => Questions::POST_TYPE,
				'post__in'       => array_map( 'intval', $ids ),
				'orderby'        => 'post__in',
				'posts_per_page' => count( $ids ),
			)
		);
		return $posts ? '<div class="pq-past">' . Render::cardList( $posts ) . '</div>' : '';
	}
}
