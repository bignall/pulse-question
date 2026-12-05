<?php
/**
 * A query argument for page builders and custom code: pulse_question_view.
 *
 *     new WP_Query( [ 'post_type' => 'pulse_question', 'pulse_question_view' => 'today' ] );   // today's question
 *     new WP_Query( [ 'post_type' => 'pulse_question', 'pulse_question_view' => 'past', 'posts_per_page' => 12 ] );
 *     new WP_Query( [ 'post_type' => 'pulse_question', 'pulse_question_view' => 'random', 'posts_per_page' => 12 ] );
 *
 * Before 0.6.0 these were post type pq_question, taxonomy pq_category and pq_view. Queries
 * that still use those names (an Etch loop set up earlier, say) keep working.
 *
 * "today" finds the question of the day (none before the first one). "past" finds asked questions
 * except today's, last asked first. "random" (with Ad Network 0.5.1+) is a random pick of past
 * questions, newer ones more likely, set under Ads → Settings → Content sources (which also sets
 * whether they are shown in random order or last asked first); without Ad Network it is the same as "past". Anything that passes WP_Query arguments through, such as an
 * Etch WP Query loop, can use it.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Front;

use PulseQuestion\Daily;
use PulseQuestion\Questions;
use PulseQuestion\Settings;

final class QueryViews {

	public const VAR = 'pulse_question_view';

	public static function init(): void {
		add_action( 'pre_get_posts', array( self::class, 'oldNames' ), 0 );
		add_action( 'pre_get_posts', array( self::class, 'apply' ) );
	}

	/** Queries using the names from before 0.6.0 get today's names. */
	public static function oldNames( \WP_Query $query ): void {
		$type = $query->get( 'post_type' );
		if ( 'pq_question' === $type ) {
			$query->set( 'post_type', Questions::POST_TYPE );
		} elseif ( is_array( $type ) && in_array( 'pq_question', $type, true ) ) {
			$query->set( 'post_type', array_values( array_unique( array_map( static fn ( $t ) => 'pq_question' === $t ? Questions::POST_TYPE : $t, $type ) ) ) );
		}
		$old_view = $query->get( 'pq_view' );
		if ( is_string( $old_view ) && '' !== $old_view && '' === (string) $query->get( self::VAR ) ) {
			$query->set( self::VAR, $old_view );
		}
		$old_cat = $query->get( 'pq_category' );
		if ( '' !== $old_cat && null !== $old_cat && '' === (string) $query->get( Questions::TAXONOMY ) ) {
			$query->set( Questions::TAXONOMY, $old_cat );
		}
		$tax = $query->get( 'tax_query' );
		if ( is_array( $tax ) ) {
			array_walk_recursive(
				$tax,
				static function ( &$value, $key ): void {
					if ( 'taxonomy' === $key && 'pq_category' === $value ) {
						$value = Questions::TAXONOMY;
					}
				}
			);
			$query->set( 'tax_query', $tax );
		}
	}

	public static function apply( \WP_Query $query ): void {
		$view = $query->get( self::VAR );
		if ( ! is_string( $view ) || '' === $view ) {
			return;
		}
		$query->set( 'post_type', Questions::POST_TYPE );
		$query->set( 'post_status', 'publish' );
		$query->set( 'ignore_sticky_posts', true );

		if ( 'today' === $view ) {
			$today = Daily::current();
			// No question yet: match nothing.
			$query->set( 'post__in', array( null !== $today ? $today['id'] : 0 ) );
			$query->set( 'posts_per_page', 1 );
			return;
		}
		if ( 'random' === $view && self::random( $query ) ) {
			return;
		}
		if ( 'past' === $view || 'random' === $view ) {
			$today = Daily::stored();
			if ( null !== $today ) {
				$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), array( $today['id'] ) ) );
			}
			$query->set(
				'orderby',
				array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				)
			);
		}
	}

	/**
	 * Narrow a "random" query to questions picked by Ad Network's past-questions source.
	 *
	 * @return bool False when Ad Network can't pick (the query then works like "past").
	 */
	private static function random( \WP_Query $query ): bool {
		if ( ! function_exists( 'adn_source_pick' ) ) {
			return false;
		}
		$count = (int) $query->get( 'posts_per_page' );
		$count = $count > 0 ? $count : (int) Settings::get( 'per_page' );
		$ids   = adn_source_pick( AdNetworkSources::PAST_QUESTIONS, $count, array( 'category' => self::category( $query ) ) );
		$ids   = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( ! $ids ) {
			return false;
		}
		$query->set( 'post__in', $ids );
		$query->set( 'orderby', 'post__in' );
		$query->set( 'posts_per_page', count( $ids ) );
		$query->set( 'paged', 1 );
		return true;
	}

	/**
	 * The category a query asks for, as a term ID (0 for none): by the taxonomy's query var (a
	 * slug, as WordPress reads it) or by a tax_query clause on it (IDs or slugs; the first term).
	 */
	private static function category( \WP_Query $query ): int {
		$slug = $query->get( Questions::TAXONOMY );
		$slug = is_array( $slug ) ? (string) reset( $slug ) : (string) $slug;
		if ( '' !== trim( $slug ) ) {
			$term = get_term_by( 'slug', sanitize_title( strtok( $slug, ',+' ) ), Questions::TAXONOMY );
			return $term instanceof \WP_Term ? (int) $term->term_id : 0;
		}
		foreach ( (array) $query->get( 'tax_query' ) as $clause ) {
			if ( ! is_array( $clause ) || Questions::TAXONOMY !== ( $clause['taxonomy'] ?? '' ) || empty( $clause['terms'] ) ) {
				continue;
			}
			$first = ( (array) $clause['terms'] )[0];
			$field = (string) ( $clause['field'] ?? 'term_id' );
			$term  = in_array( $field, array( 'term_id', 'id' ), true ) ? get_term( (int) $first, Questions::TAXONOMY ) : get_term_by( 'slug' === $field ? 'slug' : 'name', (string) $first, Questions::TAXONOMY );
			return $term instanceof \WP_Term ? (int) $term->term_id : 0;
		}
		return 0;
	}
}
