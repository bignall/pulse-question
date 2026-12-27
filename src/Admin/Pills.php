<?php
/**
 * Small pills saying what a question has: an image, text, a short version, an ad. Shown in the
 * Status column of the Queue and All Questions; what a question doesn't have shows nothing.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Admin;

final class Pills {

	/** Where Ad Network Bridge keeps the id of the ad it made from a question. */
	private const META_AD = '_adn_bridge_ad';

	/**
	 * Load the questions, with their meta, in one go rather than one at a time.
	 *
	 * @param list<int> $ids Questions.
	 */
	public static function prime( array $ids ): void {
		if ( ! $ids ) {
			return;
		}
		_prime_post_caches( $ids, false, true );
		$ads = array_filter( array_map( static fn ( int $id ): int => (int) get_post_meta( $id, self::META_AD, true ), $ids ) );
		if ( $ads ) {
			_prime_post_caches( array_values( $ads ), false, false );
		}
	}

	/**
	 * What a question has.
	 *
	 * @param int $id Question.
	 * @return array<string, array{label: string, title: string}>
	 */
	public static function of( int $id ): array {
		$pills = array();
		if ( has_post_thumbnail( $id ) ) {
			$pills['image'] = array(
				'label' => __( 'Image', 'pulse-question' ),
				'title' => __( 'Has a featured image', 'pulse-question' ),
			);
		}
		if ( self::filled( (string) get_post_field( 'post_content', $id, 'raw' ) ) ) {
			$pills['long'] = array(
				'label' => __( 'Long', 'pulse-question' ),
				'title' => __( 'Has text (the long version)', 'pulse-question' ),
			);
		}
		if ( self::filled( (string) get_post_field( 'post_excerpt', $id, 'raw' ) ) ) {
			$pills['short'] = array(
				'label' => __( 'Short', 'pulse-question' ),
				'title' => __( 'Has its own short version', 'pulse-question' ),
			);
		}
		if ( self::hasAd( $id ) ) {
			$pills['ad'] = array(
				'label' => __( 'Ad', 'pulse-question' ),
				'title' => __( 'Has an ad, made by Ad Network Bridge', 'pulse-question' ),
			);
		}
		/**
		 * The pills shown for a question in the Queue and on All Questions.
		 *
		 * @param array<string, array{label: string, title: string}> $pills What it has.
		 * @param int                                                $id    The question.
		 */
		return (array) apply_filters( 'pulse_question_pills', $pills, $id );
	}

	public static function render( int $id ): void {
		echo '<span class="pq-pills">';
		foreach ( self::of( $id ) as $key => $pill ) {
			echo '<span class="pq-pill pq-pill--' . esc_attr( (string) $key ) . '" title="' . esc_attr( $pill['title'] ) . '">' . esc_html( $pill['label'] ) . '</span> ';
		}
		echo '</span>';
	}

	/** Whether there's anything to read in it, once tags and spaces are gone. */
	public static function filled( string $html ): bool {
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Plain PHP, tested without WordPress.
		return 1 === preg_match( '/[^\s\x{00A0}]/u', $text );
	}

	/** An ad in the trash doesn't count, nor does one left behind when the Bridge is turned off. */
	private static function hasAd( int $id ): bool {
		if ( ! class_exists( '\\AdNetworkBridge\\Ads\\Maker' ) ) {
			return false;
		}
		$ad = (int) get_post_meta( $id, self::META_AD, true );
		return $ad > 0 && ! in_array( get_post_status( $ad ), array( false, 'trash' ), true );
	}
}
