<?php
/**
 * Unit tests for the parts of Generator that don't need WordPress.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Tests;

use PHPUnit\Framework\TestCase;
use PulseQuestion\Claude\Generator;
use PulseQuestion\Settings;
use PulseQuestionPostsStub as Wp;

require_once __DIR__ . '/stubs/wp-posts.php';

final class GeneratorTest extends TestCase {

	protected function setUp(): void {
		Wp::reset();
		$GLOBALS['wpdb'] = new \PulseQuestionWpdbStub();
		// Settings keep their store (and its cache) in a static: start each test with a fresh one.
		$store = new \ReflectionProperty( Settings::class, 'store' );
		$store->setValue( null, null );
	}

	/** @param array<string, mixed> $settings */
	private function settings( array $settings ): void {
		Wp::$options[ Settings::OPTION ] = $settings;
		( new \ReflectionProperty( Settings::class, 'store' ) )->setValue( null, null );
	}

	public function testRepeatsMatchWhateverThePunctuationAndCase(): void {
		$this->assertSame( Generator::normalize( 'What makes a place feel like home?' ), Generator::normalize( 'what makes a place feel like HOME' ) );
		$this->assertSame( Generator::normalize( "What's your earliest memory?" ), Generator::normalize( 'Whats your earliest memory' ) );
		$this->assertNotSame( Generator::normalize( 'What makes a place feel like home?' ), Generator::normalize( 'What makes a person feel like home?' ) );
		$this->assertSame( 'quétalvidaenespaña', Generator::normalize( '¿Qué tal vida en España?' ) );
		$this->assertSame( '', Generator::normalize( '  ?!  ' ) );
	}

	public function testSchemaIsStrict(): void {
		$schema = Generator::schema();
		$item   = $schema['properties']['questions']['items'];
		$this->assertFalse( $schema['additionalProperties'] );
		$this->assertFalse( $item['additionalProperties'] );
		$this->assertSame( array( 'questions' ), $schema['required'] );
		$this->assertSame( array( 'question', 'background', 'category' ), $item['required'] );
		$this->assertSame( array_keys( $item['properties'] ), $item['required'] );
	}

	public function testDefaultGuidanceKeepsPoliticsRare(): void {
		$this->assertStringContainsString( 'politics', Generator::DEFAULT_GUIDANCE );
		$this->assertStringContainsString( 'rare occasions', Generator::DEFAULT_GUIDANCE );
		$this->assertStringContainsString( 'Big variety', Generator::DEFAULT_GUIDANCE );
	}

	public function testQuestionsAreTheDefaultKind(): void {
		$this->assertSame( 'questions', Generator::kind() );
		$this->assertSame( 'questions', Settings::defaults()['claude_kind'] );
		$this->settings( array( 'claude_kind' => 'tips' ) );
		$this->assertSame( 'tips', Generator::kind() );
	}

	public function testAnUnknownKindMeansQuestions(): void {
		$this->settings( array( 'claude_kind' => 'poems' ) );
		$this->assertSame( 'questions', Generator::kind() );
	}

	public function testQuestionsPromptIsUnchanged(): void {
		$prompt = Generator::systemPrompt( 'questions', 'Cats only.' );
		$this->assertStringContainsString( 'one sentence ending in a question mark', $prompt );
		$this->assertStringContainsString( 'background line', $prompt );
		$this->assertStringEndsWith( "Guidance from the site owner:\nCats only.", $prompt );
		$this->assertStringEndsWith( Generator::DEFAULT_GUIDANCE, Generator::systemPrompt( 'questions', '' ) );
		$this->assertSame( Generator::systemPrompt( 'questions', 'x' ), Generator::systemPrompt( null, 'x' ) );
	}

	public function testTipsPromptAsksForAFullTip(): void {
		$prompt = Generator::systemPrompt( 'tips', 'Cat care for indoor cats.' );
		$this->assertStringNotContainsString( 'ending in a question mark', $prompt );
		$this->assertStringContainsString( 'no question mark', $prompt );
		$this->assertStringContainsString( 'one or two sentences', $prompt );
		$this->assertStringContainsString( 'two or three short <p> paragraphs', $prompt );
		$this->assertStringContainsString( '<p><strong>Try this:</strong> …</p>', $prompt );
		$this->assertStringContainsString( 'category', $prompt );
		$this->assertStringEndsWith( "Guidance from the site owner:\nCat care for indoor cats.", $prompt );
		$this->assertStringEndsWith( Generator::DEFAULT_TIPS_GUIDANCE, Generator::systemPrompt( 'tips', '  ' ) );
	}

	public function testUserPromptNamesTheKind(): void {
		$tips = Generator::userPrompt( 5, 'grooming', 'tips', array( 'Health' ), array( 'Brush your cat weekly' ) );
		$this->assertStringStartsWith( 'Write 5 new tips. Theme for this batch: grooming.', $tips );
		$this->assertStringContainsString( 'Categories in use (reuse one when it fits; otherwise make a new short one): Health.', $tips );
		$this->assertStringContainsString( "Tips the site already has. Don't repeat or closely paraphrase any of them:\n- Brush your cat weekly", $tips );

		$questions = Generator::userPrompt( 3, '', 'questions', array(), array( 'What makes a place feel like home?' ) );
		$this->assertStringStartsWith( 'Write 3 new questions.', $questions );
		$this->assertStringContainsString( 'No categories exist yet', $questions );
		$this->assertStringContainsString( "Questions the site already has. Don't repeat", $questions );
	}

	public function testTipsSchemaIsStrict(): void {
		$schema = Generator::schema( 'tips' );
		$item   = $schema['properties']['tips']['items'];
		$this->assertFalse( $schema['additionalProperties'] );
		$this->assertFalse( $item['additionalProperties'] );
		$this->assertSame( array( 'tips' ), $schema['required'] );
		$this->assertSame( array( 'title', 'short', 'body', 'category' ), $item['required'] );
		$this->assertSame( array_keys( $item['properties'] ), $item['required'] );
		$this->assertSame( Generator::schema(), Generator::schema( 'questions' ) );
	}

	public function testTipsAreSavedWithExcerptAndHtmlBody(): void {
		$result = Generator::save(
			array(
				array(
					'title'    => 'Brush your cat a little every day',
					'short'    => 'A short daily brush keeps the coat healthy.',
					'body'     => '<p>Brushing removes loose fur.</p><p>It also builds trust.</p><p><strong>Try this:</strong> brush for one minute tonight.</p><script>alert(1)</script>',
					'category' => 'Grooming',
				),
			),
			'tips'
		);
		$this->assertSame( array( 1 ), $result['added'] );
		$this->assertSame( 0, $result['skipped'] );
		$post = Wp::$posts[1];
		$this->assertSame( 'Brush your cat a little every day', $post['post_title'] );
		$this->assertSame( 'A short daily brush keeps the coat healthy.', $post['post_excerpt'] );
		$this->assertSame( '<p>Brushing removes loose fur.</p><p>It also builds trust.</p><p><strong>Try this:</strong> brush for one minute tonight.</p>', $post['post_content'] );
		$this->assertSame( 'pending', $post['pulse_question_status'] );
		$this->assertSame( 'claude', $post['meta'][ \PulseQuestion\Questions::META_SOURCE ] );
		$this->assertSame( 'Grooming', Wp::$terms[1] );
	}

	public function testTipRepeatsAndEmptyTipsAreSkipped(): void {
		Wp::$posts[1] = array( 'post_title' => 'Brush your cat a little every day' );
		$tip          = static fn ( string $title, string $body = '<p>Body.</p>' ): array => array(
			'title'    => $title,
			'short'    => 'Short.',
			'body'     => $body,
			'category' => 'Grooming',
		);
		$result       = Generator::save(
			array(
				$tip( 'Brush your cat a little, every day!' ),
				$tip( 'Keep the litter tray clean' ),
				$tip( 'Keep the litter tray clean.' ),
				$tip( 'Play before meals', '<p> </p>' ),
				$tip( '' ),
			),
			'tips'
		);
		$this->assertSame( array( 2 ), $result['added'] );
		$this->assertSame( 4, $result['skipped'] );
	}

	public function testQuestionsAreSavedAsBefore(): void {
		$this->settings( array( 'claude_auto_approve' => 1 ) );
		$result = Generator::save(
			array(
				array(
					'question'   => 'What makes a place feel like home?',
					'background' => 'Think of a <b>smell</b> or a sound.',
					'category'   => 'Home',
				),
				'not an item',
			),
			'questions'
		);
		$this->assertSame( array( 1 ), $result['added'] );
		$this->assertSame( 0, $result['skipped'] );
		$post = Wp::$posts[1];
		$this->assertSame( 'What makes a place feel like home?', $post['post_title'] );
		$this->assertSame( 'Think of a smell or a sound.', $post['post_content'] );
		$this->assertSame( '', $post['post_excerpt'] );
		$this->assertSame( 'approved', $post['pulse_question_status'] );
	}
}
