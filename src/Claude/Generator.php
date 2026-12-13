<?php
/**
 * Writes questions with Claude (the Anthropic API), on demand or to keep the queue topped up.
 *
 * One request per batch: the guidance from Settings, the categories in use and the most recent
 * questions (so it doesn't repeat itself) go in; a JSON list of questions, each with a short
 * background line and a category, comes back through structured output. The questions are added
 * as waiting for approval, or approved if Settings says so.
 *
 * Two kinds of writing, chosen in Settings (claude_kind): questions (the default: a question with a
 * short background line) or tips, for sites that post a daily tip: a statement title, a short
 * version saved as the excerpt and a full HTML body ending in a "Try this:" line.
 *
 * The API key comes from the PULSE_QUESTION_ANTHROPIC_API_KEY constant (wp-config.php) or
 * Settings. Requests use server-side fallbacks, so a request the model declines for policy
 * reasons is retried on a fallback model instead of failing.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Claude;

use PulseQuestion\Questions;
use PulseQuestion\Settings;

final class Generator {

	public const SOURCE    = 'claude';
	public const LOG       = 'pulse_question_claude_log';
	private const LOG_SIZE = 30;

	/** How many recent questions Claude sees, to avoid repeats. */
	private const RECENT = 300;

	/** What Claude writes: questions (a question and a background line) or tips (a full tip). */
	public const KINDS = array( 'questions', 'tips' );

	/** Default guidance for tips, used when the guidance setting is empty on a tips site. */
	public const DEFAULT_TIPS_GUIDANCE = "Big variety of practical, everyday subjects. Accurate, specific and kind; nothing risky, and suggest asking a professional when something could be serious.\nWarm and encouraging, never preachy or alarming.";

	/** Default guidance: big variety, politics only on rare occasions. */
	public const DEFAULT_GUIDANCE = "Big variety. Mix personal memories, hypotheticals, values and character, relationships, work and money, creativity, childhood, the future, nature and science, food and travel, culture, small everyday pleasures, playful and funny questions, and the occasional deep philosophical one.\nThought-provoking but answerable by anyone, in a sentence or a paragraph, without special knowledge.\nWarm and curious, never preachy. Nothing that could embarrass, shame or upset people who answer in public.\nStay away from politics, parties, elections and divisive current events. On rare occasions (no more than about one question in fifty), a civic or political question is fine if it invites personal reflection rather than taking sides.";

	public static function apiKey(): string {
		if ( defined( 'PULSE_QUESTION_ANTHROPIC_API_KEY' ) && is_string( PULSE_QUESTION_ANTHROPIC_API_KEY ) && '' !== PULSE_QUESTION_ANTHROPIC_API_KEY ) {
			return PULSE_QUESTION_ANTHROPIC_API_KEY;
		}
		return (string) Settings::get( 'claude_api_key' );
	}

	public static function keyFromConstant(): bool {
		return defined( 'PULSE_QUESTION_ANTHROPIC_API_KEY' ) && '' !== (string) PULSE_QUESTION_ANTHROPIC_API_KEY;
	}

	public static function isConfigured(): bool {
		return '' !== self::apiKey();
	}

	/**
	 * Write $count questions and add them.
	 *
	 * @param string $theme   Optional theme for this batch ("winter", "food and family").
	 * @param string $trigger manual or auto, for the log.
	 * @return array{added: list<int>, skipped: int, model: string}|\WP_Error
	 */
	public static function generate( int $count, string $theme = '', string $trigger = 'manual' ): array|\WP_Error {
		$count = max( 1, min( 30, $count ) );
		if ( ! self::isConfigured() ) {
			return self::fail( $trigger, new \WP_Error( 'pulse_question_claude_no_key', __( 'Add an Anthropic API key in Questions → Settings first.', 'pulse-question' ) ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a batch can take a minute or two.
		}

		$model = (string) Settings::get( 'claude_model' );
		$kind  = self::kind();
		try {
			/**
			 * Seconds to wait for the Anthropic API. Writing a batch of questions can take a minute or two.
			 *
			 * @param int $timeout Default 180.
			 */
			$timeout = (int) apply_filters( 'pulse_question_claude_timeout', 180 );
			$message = Api::messages(
				array(
					'model'         => $model,
					'max_tokens'    => 16000,
					'system'        => self::systemPrompt( $kind ),
					'messages'      => array(
						array(
							'role'    => 'user',
							'content' => self::userPrompt( $count, $theme, $kind ),
						),
					),
					'output_config' => array(
						'effort' => (string) Settings::get( 'claude_effort' ),
						'format' => array(
							'type'   => 'json_schema',
							'schema' => self::schema( $kind ),
						),
					),
					'fallbacks'     => 'default',
				),
				array( 'server-side-fallback-2026-07-01' ),
				$timeout,
				2
			);
		} catch ( ApiException $e ) {
			return self::fail( $trigger, self::apiError( $e ) );
		} catch ( \Throwable $e ) {
			/* translators: %s: error message. */
			return self::fail( $trigger, new \WP_Error( 'pulse_question_claude_error', sprintf( __( 'Writing questions failed: %s', 'pulse-question' ), $e->getMessage() ) ) );
		}

		$stop = (string) ( $message['stop_reason'] ?? '' );
		if ( 'refusal' === $stop ) {
			return self::fail( $trigger, new \WP_Error( 'pulse_question_claude_refusal', __( 'Claude declined this request. Try a different theme or adjust the guidance in Settings.', 'pulse-question' ) ) );
		}

		$json = '';
		$used = $model;
		foreach ( (array) ( $message['content'] ?? array() ) as $block ) {
			$type = is_array( $block ) ? (string) ( $block['type'] ?? '' ) : '';
			if ( 'text' === $type ) {
				$json .= (string) ( $block['text'] ?? '' );
			} elseif ( 'fallback' === $type ) {
				$used = (string) ( $block['to']['model'] ?? $used );
			}
		}
		$data = json_decode( $json, true );
		$list = 'tips' === $kind ? 'tips' : 'questions';
		if ( ! is_array( $data ) || ! isset( $data[ $list ] ) || ! is_array( $data[ $list ] ) ) {
			$why = 'max_tokens' === $stop ? __( 'The answer was cut off.', 'pulse-question' ) : __( 'The answer wasn\'t in the expected format.', 'pulse-question' );
			/* translators: %s: reason. */
			return self::fail( $trigger, new \WP_Error( 'pulse_question_claude_format', sprintf( __( 'Writing questions failed: %s', 'pulse-question' ), $why ) ) );
		}

		$result = self::save( $data[ $list ], $kind );
		self::log(
			array(
				'trigger' => $trigger,
				'added'   => count( $result['added'] ),
				'skipped' => $result['skipped'],
				'model'   => $used,
				'input'   => (int) ( $message['usage']['input_tokens'] ?? 0 ),
				'output'  => (int) ( $message['usage']['output_tokens'] ?? 0 ),
				'error'   => '',
			)
		);
		/**
		 * Fires after Claude has written a batch of questions.
		 *
		 * @param list<int> $ids     The questions added.
		 * @param string    $trigger manual or auto.
		 */
		do_action( 'pulse_question_claude_wrote', $result['added'], $trigger );
		return $result + array( 'model' => $used );
	}

	/**
	 * The message to show for a failed API call.
	 */
	public static function apiError( ApiException $e ): \WP_Error {
		$status = $e->status;
		if ( 0 === $status ) {
			/* translators: %s: error message. */
			return new \WP_Error( 'pulse_question_claude_connect', sprintf( __( 'Couldn\'t reach the Anthropic API: %s', 'pulse-question' ), $e->getMessage() ) );
		}
		if ( 401 === $status ) {
			return new \WP_Error( 'pulse_question_claude_auth', __( 'The Anthropic API key was refused. Check it in Questions → Settings.', 'pulse-question' ) );
		}
		if ( 429 === $status ) {
			return new \WP_Error( 'pulse_question_claude_rate', __( 'The Anthropic API is busy (rate limit). Try again in a few minutes.', 'pulse-question' ) );
		}
		if ( $status >= 500 ) {
			// 5xx, including 529 overloaded: already retried.
			return new \WP_Error( 'pulse_question_claude_busy', __( 'Anthropic\'s servers are busy or having trouble right now. Try again in a few minutes.', 'pulse-question' ) );
		}
		$detail = '' !== $e->getMessage() ? $e->getMessage() : sprintf( 'HTTP %d', $status );
		/* translators: %s: error from the Anthropic API. */
		return new \WP_Error( 'pulse_question_claude_api', sprintf( __( 'The Anthropic API returned an error: %s', 'pulse-question' ), $detail ) );
	}

	/** What Claude writes on this site: questions or tips (Settings, claude_kind). */
	public static function kind(): string {
		$kind = (string) Settings::get( 'claude_kind' );
		return in_array( $kind, self::KINDS, true ) ? $kind : 'questions';
	}

	/**
	 * Add the questions or tips Claude wrote, skipping repeats (by title).
	 *
	 * @param array<mixed> $items Decoded questions or tips.
	 * @param string|null  $kind  questions or tips; null for the setting.
	 * @return array{added: list<int>, skipped: int}
	 */
	public static function save( array $items, ?string $kind = null ): array {
		$kind = $kind ?? self::kind();
		$seen = array();
		foreach ( self::existingTitles( 0 ) as $title ) {
			$seen[ self::normalize( $title ) ] = true;
		}
		$status  = Settings::get( 'claude_auto_approve' ) ? 'approved' : 'pending';
		$added   = array();
		$skipped = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$entry = self::entry( $item, $kind );
			if ( null === $entry ) {
				++$skipped;
				continue;
			}
			$key = self::normalize( $entry['title'] );
			if ( isset( $seen[ $key ] ) ) {
				++$skipped;
				continue;
			}
			$seen[ $key ] = true;
			$id           = Questions::add( $entry['title'], $status, self::SOURCE, $entry['content'], $entry['excerpt'] );
			if ( is_wp_error( $id ) ) {
				++$skipped;
				continue;
			}
			if ( '' !== $entry['category'] ) {
				wp_set_object_terms( $id, $entry['category'], Questions::TAXONOMY );
			}
			$added[] = $id;
		}
		return array(
			'added'   => $added,
			'skipped' => $skipped,
		);
	}

	/**
	 * One item from Claude as the post to add, or null when it's unusable (no title, too long, no
	 * tip body). Questions: the background line is the content and there's no excerpt. Tips: the
	 * short version is the excerpt and the HTML body is the content (kept to what posts allow).
	 *
	 * @param array<mixed> $item A decoded question or tip.
	 * @return array{title: string, content: string, excerpt: string, category: string}|null
	 */
	public static function entry( array $item, string $kind ): ?array {
		$tips  = 'tips' === $kind;
		// Questions are checked as written (Questions::add() cleans them), as they always were.
		$title = $tips ? trim( sanitize_text_field( (string) ( $item['title'] ?? '' ) ) ) : trim( (string) ( $item['question'] ?? '' ) );
		if ( '' === self::normalize( $title ) || mb_strlen( $title ) > 300 ) {
			return null;
		}
		$category = trim( sanitize_text_field( (string) ( $item['category'] ?? '' ) ) );
		$category = mb_strlen( $category ) <= 40 ? $category : '';
		if ( ! $tips ) {
			return array(
				'title'    => $title,
				'content'  => sanitize_text_field( (string) ( $item['background'] ?? '' ) ),
				'excerpt'  => '',
				'category' => $category,
			);
		}
		$body = trim( wp_kses_post( (string) ( $item['body'] ?? '' ) ) );
		if ( '' === trim( wp_strip_all_tags( $body ) ) ) {
			return null;
		}
		return array(
			'title'    => $title,
			'content'  => $body,
			'excerpt'  => trim( sanitize_text_field( (string) ( $item['short'] ?? '' ) ) ),
			'category' => $category,
		);
	}

	/** For spotting repeats: lowercase, letters and digits only. */
	public static function normalize( string $text ): string {
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', mb_strtolower( $text ) );
	}

	/**
	 * @param string|null $kind     questions or tips; null for the setting.
	 * @param string|null $guidance The owner's guidance; null for the setting.
	 */
	public static function systemPrompt( ?string $kind = null, ?string $guidance = null ): string {
		$kind     = $kind ?? self::kind();
		$guidance = trim( $guidance ?? (string) Settings::get( 'claude_guidance' ) );
		if ( 'tips' === $kind ) {
			if ( '' === $guidance ) {
				$guidance = self::DEFAULT_TIPS_GUIDANCE;
			}
			return "You write tips for a website that posts one helpful tip each day. Anyone can read it, so each tip should be practical, accurate and easy to act on.\n\n"
				. "Each tip has four parts:\n"
				. "- title: a short statement of the tip, usually 4 to 12 words, in plain, warm English. It is not a question and has no question mark.\n"
				. "- short: a short version in one or two sentences, shown on cards, the home page, emails and shares. Plain text, no HTML.\n"
				. "- body: the full tip in HTML: two or three short <p> paragraphs that explain what to do and why, then a last paragraph that starts with <strong>Try this:</strong> and gives one small, concrete thing to do today, like <p><strong>Try this:</strong> …</p>. Use only <p>, <strong> and <em>; no headings, lists, links or images.\n"
				. "- category: a short category name (one to three words).\n\n"
				. "Make every tip in a batch different in subject, and different from the tips the site already has.\n\n"
				. "Guidance from the site owner:\n" . $guidance;
		}
		if ( '' === $guidance ) {
			$guidance = self::DEFAULT_GUIDANCE;
		}
		return "You write questions for Pulse Question, a website that asks one thought-provoking question each day. Anyone can read it, and visitors answer in public, so each question should invite a personal, honest answer and be interesting to read other people's answers to.\n\n"
			. "Each question is one sentence ending in a question mark, usually 6 to 20 words, in plain, warm English. Each comes with a background line: one or two short sentences shown under the question that add a nudge, an angle or a little context. They must never answer the question or lecture. Each also gets a short category name (one to three words).\n\n"
			. "Make every question in a batch different in subject, style and length, and different from the questions the site has already asked.\n\n"
			. "Guidance from the site owner:\n" . $guidance;
	}

	/**
	 * @param string|null       $kind       questions or tips; null for the setting.
	 * @param list<string>|null $categories Category names in use; null to look them up.
	 * @param list<string>|null $recent     The site's titles, newest first; null to look them up.
	 */
	public static function userPrompt( int $count, string $theme = '', ?string $kind = null, ?array $categories = null, ?array $recent = null ): string {
		$kind = $kind ?? self::kind();
		if ( null === $categories ) {
			$categories = get_terms(
				array(
					'taxonomy'   => Questions::TAXONOMY,
					'hide_empty' => false,
					'fields'     => 'names',
				)
			);
			$categories = is_array( $categories ) ? $categories : array();
		}
		$recent = $recent ?? self::existingTitles( self::RECENT );
		$tips   = 'tips' === $kind;

		$text = sprintf( $tips ? 'Write %d new tips.' : 'Write %d new questions.', $count );
		if ( '' !== trim( $theme ) ) {
			$text .= ' Theme for this batch: ' . trim( sanitize_text_field( $theme ) ) . '. Keep variety within the theme.';
		}
		$text .= "\n\n" . ( $categories
			? 'Categories in use (reuse one when it fits; otherwise make a new short one): ' . implode( ', ', $categories ) . '.'
			: 'No categories exist yet: make short, reusable ones.' );
		if ( $recent ) {
			$text .= "\n\n" . ( $tips ? 'Tips the site already has' : 'Questions the site already has' ) . ". Don't repeat or closely paraphrase any of them:\n- " . implode( "\n- ", $recent );
		}
		return $text;
	}

	/**
	 * The JSON Claude answers with.
	 *
	 * @param string|null $kind questions or tips; null for the setting.
	 * @return array<string, mixed>
	 */
	public static function schema( ?string $kind = null ): array {
		if ( 'tips' === ( $kind ?? self::kind() ) ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'tips' => array(
						'type'  => 'array',
						'items' => array(
							'type'                 => 'object',
							'properties'           => array(
								'title'    => array(
									'type'        => 'string',
									'description' => 'The tip as a short statement, with no question mark.',
								),
								'short'    => array(
									'type'        => 'string',
									'description' => 'A short version in one or two sentences, plain text.',
								),
								'body'     => array(
									'type'        => 'string',
									'description' => 'The full tip: two or three short <p> paragraphs, then <p><strong>Try this:</strong> …</p>.',
								),
								'category' => array(
									'type'        => 'string',
									'description' => 'A short category name, one to three words.',
								),
							),
							'required'             => array( 'title', 'short', 'body', 'category' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'tips' ),
				'additionalProperties' => false,
			);
		}
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'questions' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'question'   => array(
								'type'        => 'string',
								'description' => 'The question, one sentence ending in a question mark.',
							),
							'background' => array(
								'type'        => 'string',
								'description' => 'One or two short sentences shown under the question.',
							),
							'category'   => array(
								'type'        => 'string',
								'description' => 'A short category name, one to three words.',
							),
						),
						'required'             => array( 'question', 'background', 'category' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'questions' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Titles of the site's questions, newest first (every status but trash).
	 *
	 * @return list<string>
	 */
	public static function existingTitles( int $limit ): array {
		$ids = get_posts(
			array(
				'post_type'        => Questions::POST_TYPE,
				'post_status'      => array( 'publish', Questions::STATUS_APPROVED, 'pending', 'draft' ),
				'numberposts'      => $limit > 0 ? $limit : -1,
				'fields'           => 'ids',
				'orderby'          => 'date',
				'order'            => 'DESC',
			)
		);
		return array_values( array_filter( array_map( static fn ( $id ) => (string) get_the_title( (int) $id ), $ids ) ) );
	}

	/**
	 * Recent runs, newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function history(): array {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	/** @param array<string, mixed> $entry Run details. */
	private static function log( array $entry ): void {
		$log = self::history();
		array_unshift( $log, $entry + array( 'time' => time() ) );
		update_option( self::LOG, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	private static function fail( string $trigger, \WP_Error $error ): \WP_Error {
		self::log(
			array(
				'trigger' => $trigger,
				'added'   => 0,
				'skipped' => 0,
				'model'   => (string) Settings::get( 'claude_model' ),
				'input'   => 0,
				'output'  => 0,
				'error'   => $error->get_error_message(),
			)
		);
		return $error;
	}
}
