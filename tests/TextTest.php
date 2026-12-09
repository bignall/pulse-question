<?php
/**
 * Unit tests for Text::plain (plain PHP, no WordPress needed).
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Text;

final class TextTest extends TestCase {

	public function testDecodesTexturizedQuotes(): void {
		$this->assertSame( "If you had to eat one country\u{2019}s food?", Text::plain( 'If you had to eat one country&#8217;s food?' ) );
	}

	public function testDecodesNamedAndBasicEntities(): void {
		$this->assertSame( 'Tom & Jerry say "hi" \'there\' …', Text::plain( 'Tom &amp; Jerry say &quot;hi&quot; &#039;there&#039; &hellip;' ) );
	}

	public function testShortTextIsTheExcerptWhenThereIsOne(): void {
		$short = Text::short( ' Quick tip. ', '<p>The whole tip, with much more to say.</p>' );
		$this->assertSame(
			array(
				'text' => 'Quick tip.',
				'more' => true,
				'whole' => false,
			),
			$short
		);
		$this->assertFalse( Text::short( 'Same.', '<p>Same.</p>' )['more'], 'Nothing more to read.' );
		$this->assertFalse( Text::short( 'Only this.', '' )['more'] );
	}

	public function testShortTextIsTheWholeTextWhenItIsShort(): void {
		$short = Text::short( '', "<p>A line of background.</p>\n<p>And a <a href=\"#\">second</a>.</p>" );
		$this->assertSame(
			array(
				'text' => 'A line of background. And a second.',
				'more' => false,
				'whole' => true,
			),
			$short
		);
		$this->assertSame(
			array(
				'text' => '',
				'more' => false,
				'whole' => true,
			),
			Text::short( '', '' )
		);
	}

	public function testLongTextIsCutAtASentence(): void {
		$first = 'Water your plants in the early morning so the leaves dry before the sun gets hot and the roots get a long drink.';
		$short = Text::short( '', '<p>' . $first . ' ' . str_repeat( 'More words here. ', 20 ) . '</p>', 30 );
		$this->assertSame( $first . ' More words here. More words here.', $short['text'], 'The last whole sentence within 30 words.' );
		$this->assertTrue( $short['more'] );
	}

	public function testLongTextWithoutAnEarlyEnoughSentenceGetsAnEllipsis(): void {
		$short = Text::short( '', 'Short. ' . str_repeat( 'café, ', 50 ), 10 );
		$this->assertSame( "Short. café, café, café, café, café, café, café, café, café\u{2026}", $short['text'] );
		$this->assertTrue( $short['more'] );
	}
}
