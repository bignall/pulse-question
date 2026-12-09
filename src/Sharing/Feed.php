<?php
/**
 * The recent questions as one JSON document, for the sharing feed.
 *
 *   {
 *     "format": "pulse-question/questions", "version": 1,
 *     "site": { "name": "...", "url": "https://...", "label": "Question of the day" },
 *     "generated": "2026-12-09T10:00:00+00:00",
 *     "items": [ {
 *       "uid": "example.com:42", "id": 42, "title": "...", "url": "https://...",
 *       "short": "Plain text for cards", "more": true, "content": "<p>The full text</p>",
 *       "image": { "url": "https://...", "width": 1024, "height": 683, "alt": "...",
 *                  "thumb": { "url": "https://...", "width": 768, "height": 512 } } | null,
 *       "categories": [ { "slug": "food", "name": "Food" } ],
 *       "asked": "2026-12-09", "answers": 12, "modified": "2026-12-01T09:00:00+00:00"
 *     } ]
 *   }
 *
 * Items are the questions asked most recently, newest first, today's included. Questions waiting
 * in the queue never leave the site, and nor do answers or who gave them: only their number.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Sharing;

use PulseQuestion\Questions;
use PulseQuestion\Settings;
use PulseQuestion\Text;

final class Feed {

	public const FORMAT  = 'pulse-question/questions';
	public const VERSION = 1;

	/** Questions in the feed, unless filtered. */
	public const COUNT = 30;

	/**
	 * The feed.
	 *
	 * @return array<string, mixed>
	 */
	public static function build(): array {
		/**
		 * How many of the latest asked questions the sharing feed holds.
		 *
		 * @param int $count Default 30, at most 100.
		 */
		$count = max( 1, min( 100, (int) apply_filters( 'pulse_question_feed_count', self::COUNT ) ) );
		$posts = get_posts(
			array(
				'post_type'        => Questions::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => $count,
				'meta_key'         => Questions::META_LAST, // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'          => array(
					'meta_value' => 'DESC',
					'ID'         => 'DESC',
				),
				'suppress_filters' => true,
			)
		);
		return array(
			'format'    => self::FORMAT,
			'version'   => self::VERSION,
			'site'      => array(
				'name'  => Text::plain( (string) get_bloginfo( 'name' ) ),
				'url'   => home_url( '/' ),
				'label' => (string) Settings::get( 'label' ),
			),
			'generated' => gmdate( 'c' ),
			'items'     => array_map( array( self::class, 'item' ), $posts ),
		);
	}

	/**
	 * One question.
	 *
	 * @return array<string, mixed>
	 */
	public static function item( \WP_Post $post ): array {
		$short = Questions::short( $post );
		$terms = get_the_terms( $post, Questions::TAXONOMY );
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		/**
		 * One question in the sharing feed.
		 *
		 * @param array<string, mixed> $item The item.
		 * @param \WP_Post             $post The question.
		 */
		return (array) apply_filters(
			'pulse_question_feed_item',
			array(
				'uid'        => $host . ':' . $post->ID,
				'id'         => (int) $post->ID,
				'title'      => Text::plain( get_the_title( $post ) ),
				'url'        => (string) get_permalink( $post ),
				'short'      => $short['text'],
				'more'       => $short['more'],
				'content'    => wp_kses_post( wpautop( wptexturize( (string) $post->post_content ) ) ),
				'image'      => self::image( (int) $post->ID ),
				'categories' => is_array( $terms ) ? array_map(
					static fn ( \WP_Term $t ): array => array(
						'slug' => $t->slug,
						'name' => Text::plain( $t->name ),
						'url'  => is_string( get_term_link( $t ) ) ? (string) get_term_link( $t ) : '',
					),
					array_values( $terms )
				) : array(),
				'asked'      => (string) get_post_meta( $post->ID, Questions::META_LAST, true ),
				'answers'    => (int) get_comments_number( $post ),
				'modified'   => (string) get_post_modified_time( 'c', true, $post ),
			),
			$post
		);
	}

	/**
	 * The featured image, large, with a smaller copy for cards; null without one.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function image( int $post_id ): ?array {
		$id    = (int) get_post_thumbnail_id( $post_id );
		$large = $id ? wp_get_attachment_image_src( $id, 'large' ) : false;
		if ( ! $large ) {
			return null;
		}
		$thumb = wp_get_attachment_image_src( $id, 'medium_large' ) ?: $large;
		return array(
			'url'    => (string) $large[0],
			'width'  => (int) $large[1],
			'height' => (int) $large[2],
			'alt'    => trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
			'thumb'  => array(
				'url'    => (string) $thumb[0],
				'width'  => (int) $thumb[1],
				'height' => (int) $thumb[2],
			),
		);
	}
}
