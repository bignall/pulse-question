<?php
/**
 * Unit tests for ShareTags::withImage (plain PHP, no WordPress needed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Social\ShareTags;

final class ShareTagsTest extends TestCase {

	private const IMAGE = array(
		'url'    => 'https://example.com/q16.png',
		'width'  => 1200,
		'height' => 630,
	);

	public function testReplacesTheSiteImageWithTheQuestionImage(): void {
		$tags = array(
			array( 'property', 'og:title', 'Is honesty always the best policy?' ),
			array( 'property', 'og:image', 'https://example.com/site.jpg' ),
			array( 'property', 'og:image:width', '1200' ),
			array( 'property', 'og:image:height', '630' ),
			array( 'property', 'og:image:alt', 'Site' ),
			array( 'name', 'twitter:card', 'summary_large_image' ),
			array( 'name', 'twitter:image', 'https://example.com/site.jpg' ),
			array( 'name', 'twitter:image:alt', 'Site' ),
		);
		$out  = ShareTags::withImage( $tags, self::IMAGE, 'Is honesty always the best policy?' );

		$images = array_values( array_filter( $out, static fn( $t ) => in_array( $t[1], array( 'og:image', 'twitter:image' ), true ) ) );
		$this->assertSame(
			array(
				array( 'property', 'og:image', 'https://example.com/q16.png' ),
				array( 'name', 'twitter:image', 'https://example.com/q16.png' ),
			),
			$images
		);
		$this->assertContains( array( 'property', 'og:title', 'Is honesty always the best policy?' ), $out );
		$this->assertContains( array( 'property', 'og:image:alt', 'Is honesty always the best policy?' ), $out );
		$this->assertNotContains( array( 'property', 'og:image:alt', 'Site' ), $out );
	}

	public function testAddsTheImageAndLargeCardWhenThereWasNone(): void {
		$out = ShareTags::withImage(
			array( array( 'name', 'twitter:card', 'summary' ) ),
			self::IMAGE,
			'Q'
		);
		$this->assertContains( array( 'name', 'twitter:card', 'summary_large_image' ), $out );
		$this->assertContains( array( 'property', 'og:image', 'https://example.com/q16.png' ), $out );
		$this->assertContains( array( 'property', 'og:image:width', '1200' ), $out );
	}

	public function testSkipsSizeTagsWhenTheSizeIsUnknown(): void {
		$out  = ShareTags::withImage(
			array(),
			array(
				'url' => 'https://example.com/q.png',
				'width' => 0,
				'height' => 0,
			),
			'Q'
		);
		$keys = array_column( $out, 1 );
		$this->assertNotContains( 'og:image:width', $keys );
		$this->assertContains( 'og:image', $keys );
	}
}
