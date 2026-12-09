<?php
/**
 * Share tags (Open Graph and X/Twitter cards) on each question's page, so a shared link shows
 * the question, its background and the share image.
 *
 * With Yoast SEO, Rank Math or EtchwpKits SEO active, they write the tags; the plugin only gives
 * them the share image. Other SEO plugins that write their own tags are left alone.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Social;

use PulseQuestion\Questions;
use PulseQuestion\Settings;

final class ShareTags {

	public static function init(): void {
		add_action( 'wp_head', array( self::class, 'tags' ), 5 );
		// Yoast SEO.
		add_action( 'wpseo_add_opengraph_images', array( self::class, 'yoastImage' ) );
		add_filter( 'wpseo_twitter_image', array( self::class, 'imageUrl' ) );
		// Rank Math.
		add_filter( 'rank_math/opengraph/facebook/image', array( self::class, 'imageUrl' ) );
		add_filter( 'rank_math/opengraph/twitter/image', array( self::class, 'imageUrl' ) );
		// EtchwpKits SEO.
		add_filter( 'ewkc_seo_head_tags', array( self::class, 'etchwpkitsTags' ) );
		add_action( 'before_delete_post', array( self::class, 'forget' ) );
	}

	/** Whether an SEO plugin that writes share tags is active. */
	public static function seoPlugin(): string {
		$plugins = array(
			'WPSEO_VERSION'         => 'Yoast SEO',
			'RANK_MATH_VERSION'     => 'Rank Math',
			'AIOSEO_VERSION'        => 'All in One SEO',
			'SEOPRESS_VERSION'      => 'SEOPress',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
			'SLIM_SEO_VER'          => 'Slim SEO',
		);
		foreach ( $plugins as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		if ( self::etchwpkitsWritesTags() ) {
			return 'EtchwpKits SEO';
		}
		/** @param string $name Name of an SEO plugin writing share tags, or '' for none. */
		return (string) apply_filters( 'pulse_question_seo_plugin', '' );
	}

	/** Whether EtchwpKits SEO is on and writing share tags. */
	private static function etchwpkitsWritesTags(): bool {
		if ( ! class_exists( 'EWKC_Seo' ) || false === has_action( 'wp_head', array( 'EWKC_Seo', 'print_tags' ) ) ) {
			return false;
		}
		return ! method_exists( 'EWKC_Seo', 'part_on' ) || (bool) \EWKC_Seo::part_on( 'social' );
	}

	private static function questionId(): int {
		return is_singular( Questions::POST_TYPE ) ? (int) get_queried_object_id() : 0;
	}

	public static function tags(): void {
		$id = self::questionId();
		if ( ! $id || ! Settings::get( 'share_tags' ) || '' !== self::seoPlugin() ) {
			return;
		}
		$post  = get_post( $id );
		$title = \PulseQuestion\Text::plain( get_the_title( $post ) );
		$desc  = trim( wp_strip_all_tags( (string) $post->post_content ) );
		if ( '' === $desc ) {
			$desc = sprintf(
				/* translators: 1: label such as "Question of the day", 2: site name. */
				__( '%1$s on %2$s. Share your answer.', 'pulse-question' ),
				(string) Settings::get( 'label' ),
				\PulseQuestion\Text::plain( (string) get_bloginfo( 'name' ) )
			);
		}
		$desc  = wp_html_excerpt( $desc, 200, '…' );
		$image = ShareImage::forQuestion( $id );
		$meta  = array(
			array( 'property', 'og:type', 'article' ),
			array( 'property', 'og:site_name', \PulseQuestion\Text::plain( (string) get_bloginfo( 'name' ) ) ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:description', $desc ),
			array( 'property', 'og:url', (string) get_permalink( $post ) ),
			array( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' ),
			array( 'name', 'twitter:title', $title ),
			array( 'name', 'twitter:description', $desc ),
		);
		if ( $image ) {
			$meta[] = array( 'property', 'og:image', $image['url'] );
			$meta[] = array( 'property', 'og:image:width', (string) $image['width'] );
			$meta[] = array( 'property', 'og:image:height', (string) $image['height'] );
			$meta[] = array( 'property', 'og:image:alt', $title );
			$meta[] = array( 'name', 'twitter:image', $image['url'] );
		}
		echo "\n<!-- Pulse Question share tags -->\n";
		foreach ( $meta as [ $attr, $key, $value ] ) {
			printf( '<meta %s="%s" content="%s" />' . "\n", esc_attr( $attr ), esc_attr( $key ), esc_attr( $value ) );
		}
	}

	/** Yoast: add the share image when the question has no image of its own. */
	public static function yoastImage( $container ): void {
		$id = self::questionId();
		if ( $id && is_object( $container ) && method_exists( $container, 'has_images' ) && ! $container->has_images() && method_exists( $container, 'add_image_by_url' ) ) {
			$image = ShareImage::forQuestion( $id );
			if ( $image ) {
				$container->add_image_by_url( $image['url'] );
			}
		}
	}

	/** Rank Math and Yoast's X image: the share image on question pages. */
	public static function imageUrl( $url ) {
		$id = self::questionId();
		if ( $id && ( empty( $url ) || ! get_post_thumbnail_id( $id ) ) ) {
			$image = ShareImage::forQuestion( $id );
			if ( $image ) {
				return $image['url'];
			}
		}
		return $url;
	}

	/**
	 * EtchwpKits SEO: on question pages, share the question's image (its featured image, or the
	 * generated one) instead of the site image.
	 *
	 * @param mixed $tags Tags as [ 'name'|'property', key, value ].
	 * @return mixed
	 */
	public static function etchwpkitsTags( $tags ) {
		$id = self::questionId();
		if ( ! $id || ! is_array( $tags ) ) {
			return $tags;
		}
		$image = ShareImage::forQuestion( $id );
		if ( ! $image ) {
			return $tags;
		}
		return self::withImage( $tags, $image, \PulseQuestion\Text::plain( get_the_title( $id ) ) );
	}

	/**
	 * Replace the image tags in a list of share tags with one image, and use the large card.
	 *
	 * @param array<int, mixed>                              $tags  Tags as [ 'name'|'property', key, value ].
	 * @param array{url: string, width: int, height: int} $image Image (url, width, height).
	 * @param string                                         $alt   Alt text.
	 * @return array<int, mixed>
	 */
	public static function withImage( array $tags, array $image, string $alt ): array {
		$drop = array( 'og:image', 'og:image:url', 'og:image:secure_url', 'og:image:width', 'og:image:height', 'og:image:alt', 'og:image:type', 'twitter:image', 'twitter:image:alt' );
		$out  = array();
		foreach ( $tags as $tag ) {
			$key = is_array( $tag ) && isset( $tag[1] ) && is_string( $tag[1] ) ? $tag[1] : '';
			if ( in_array( $key, $drop, true ) ) {
				continue;
			}
			if ( 'twitter:card' === $key ) {
				$tag[2] = 'summary_large_image';
			}
			$out[] = $tag;
		}
		$out[] = array( 'property', 'og:image', (string) $image['url'] );
		if ( (int) $image['width'] > 0 && (int) $image['height'] > 0 ) {
			$out[] = array( 'property', 'og:image:width', (string) $image['width'] );
			$out[] = array( 'property', 'og:image:height', (string) $image['height'] );
		}
		$out[] = array( 'property', 'og:image:alt', $alt );
		$out[] = array( 'name', 'twitter:image', (string) $image['url'] );
		$out[] = array( 'name', 'twitter:image:alt', $alt );
		return $out;
	}

	public static function forget( int $post_id ): void {
		if ( get_post_type( $post_id ) === Questions::POST_TYPE ) {
			ShareImage::forget( $post_id );
		}
	}
}
