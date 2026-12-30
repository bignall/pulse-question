<?php
/**
 * Questions → Help: answers to common questions, with links to the settings that fix them, and
 * what to include when asking for help.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Admin;

use PulseQuestion\App;
use PulseQuestion\Questions;

final class HelpPage {

	public const SLUG = 'pulse-question-help';

	private const ISSUES = 'https://github.com/bignall/pulse-question/issues';

	/** What an answer may contain. */
	private const HTML = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'span'   => array( 'class' => true ),
		'strong' => array(),
		'code'   => array(),
	);

	public static function init(): void {
		// Just before About, which is the last in the menu.
		add_action( 'admin_menu', array( self::class, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	public static function url(): string {
		return self::page( self::SLUG );
	}

	/** One of our pages in the Questions menu. */
	private static function page( string $slug ): string {
		return admin_url( 'edit.php?post_type=' . Questions::POST_TYPE . '&page=' . $slug );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Questions::POST_TYPE, __( 'Pulse Question Help', 'pulse-question' ), __( 'Help', 'pulse-question' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( Questions::POST_TYPE . '_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'pulse-question-help', App::url( 'assets/help.css' ), array(), App::version() );
		wp_enqueue_script( 'pulse-question-help', App::url( 'assets/help.js' ), array(), App::version(), true );
		wp_localize_script(
			'pulse-question-help',
			'pulseQuestionHelp',
			array(
				'copied' => __( 'Copied.', 'pulse-question' ),
				'manual' => __( 'Selected. Press Ctrl+C (or ⌘C on a Mac) to copy.', 'pulse-question' ),
			)
		);
	}

	public static function render(): void {
		?>
		<div class="wrap pq-help">
			<h1><?php esc_html_e( 'Pulse Question Help', 'pulse-question' ); ?></h1>
			<hr class="wp-header-end" />
			<p class="pq-help__lead">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: link to the guides, 2: link to the "Still stuck?" section */
						__( 'Click a question to see the answer. For step-by-step instructions, %1$s. If your question isn’t here, see %2$s', 'pulse-question' ),
						AboutPage::anchor( AboutPage::GUIDE, __( 'read the guides', 'pulse-question' ) ),
						'<a href="#pq-help-stuck">' . esc_html__( 'Still stuck?', 'pulse-question' ) . '</a>'
					),
					self::HTML
				);
				?>
			</p>
			<div class="pq-help__groups">
				<?php foreach ( self::groups() as $title => $questions ) : ?>
					<section class="pq-help__group">
						<h2><?php echo esc_html( $title ); ?></h2>
						<?php foreach ( $questions as $question => $paragraphs ) : ?>
							<details>
								<summary><?php echo esc_html( $question ); ?></summary>
								<div class="pq-help__answer">
									<?php foreach ( $paragraphs as $paragraph ) : ?>
										<p><?php echo wp_kses( $paragraph, self::HTML ); ?></p>
									<?php endforeach; ?>
								</div>
							</details>
						<?php endforeach; ?>
					</section>
				<?php endforeach; ?>
			</div>
			<?php self::stuck(); ?>
		</div>
		<?php
	}

	/** @return array<string, array<string, list<string>>> Section title => question => the answer's paragraphs, as HTML. */
	private static function groups(): array {
		$queue    = self::to( self::page( QueuePage::SLUG ), __( 'Queue', 'pulse-question' ) );
		$general  = self::settings( 'pq-general', __( 'Settings → General', 'pulse-question' ) );
		$claude   = self::settings( 'pq-claude', __( 'Settings → Claude', 'pulse-question' ) );
		$answers  = self::settings( 'pq-answers-settings', __( 'Settings → Answers', 'pulse-question' ) );
		$list     = self::settings( 'pq-mailing-list', __( 'Settings → Mailing list', 'pulse-question' ) );
		$email    = self::settings( 'pq-email', __( 'Settings → Daily email', 'pulse-question' ) );
		$social   = self::settings( 'pq-social', __( 'Settings → Social', 'pulse-question' ) );
		$branding = self::settings( 'pq-brand', __( 'Settings → Branding', 'pulse-question' ) );
		$archive  = (string) get_post_type_archive_link( Questions::POST_TYPE );

		return array(
			__( 'Getting started', 'pulse-question' )     => array(
				__( 'What should I do first?', 'pulse-question' ) => array(
					/* translators: 1: link to the Setup Checklist, 2: Queue */
					sprintf( __( 'Follow the %1$s. It starts with adding a few questions in the %2$s, and ticks off each step as you finish it.', 'pulse-question' ), self::to( Setup::url(), __( 'Setup Checklist', 'pulse-question' ) ), $queue ),
				),
				__( 'How do I show today’s question on my site?', 'pulse-question' ) => array(
					/* translators: %s: Settings → General */
					sprintf( __( 'The quickest way is the <strong>Create a page</strong> button under %s. Or add the <strong>Question of the day</strong> and <strong>Past questions</strong> blocks to any page.', 'pulse-question' ), $general ),
					__( 'In a page builder, use the shortcodes <code>[pulse_question]</code> and <code>[pulse_question_past]</code>.', 'pulse-question' ),
				),
				__( 'Where are the past questions?', 'pulse-question' ) => array(
					/* translators: %s: address of the page listing all asked questions */
					sprintf( __( 'Every question that has been asked is listed here: %s. Each one also has its own page.', 'pulse-question' ), AboutPage::anchor( $archive, $archive ) ),
				),
				__( 'Can I post a daily tip instead of a question?', 'pulse-question' ) => array(
					/* translators: 1: Settings → Claude, 2: link to the instructions */
					sprintf( __( 'Yes. Write your tips in the same queue, or choose <strong>Tips</strong> under %1$s to have Claude write them. %2$s.', 'pulse-question' ), $claude, self::guide( 'questions.html#tips-instead-of-questions', __( 'See how tips work', 'pulse-question' ) ) ),
				),
			),
			__( 'Questions and the queue', 'pulse-question' ) => array(
				__( 'Why hasn’t today’s question changed?', 'pulse-question' ) => array(
					/* translators: %s: Settings → General */
					sprintf( __( 'Check the time under %s. It’s in your site’s own time zone, and the question changes on the first visit or hourly check after it.', 'pulse-question' ), $general ),
					__( 'If the time is right, you may be seeing a saved copy of the page. Clear the cache in your caching plugin or your web host’s tools.', 'pulse-question' ),
				),
				__( 'Why isn’t my question on the site yet?', 'pulse-question' ) => array(
					/* translators: %s: Queue */
					sprintf( __( 'A question appears once it has been asked. The %s shows the day each one is due, and any that are waiting for your approval.', 'pulse-question' ), $queue ),
				),
				__( 'How do I change the order, or ask one today?', 'pulse-question' ) => array(
					/* translators: %s: Queue */
					sprintf( __( 'Drag the questions into order in the %s. To replace today’s question, move the one you want to the top and click <strong>Ask the next one now</strong>.', 'pulse-question' ), $queue ),
				),
				__( 'What happens when I run out of questions?', 'pulse-question' ) => array(
					__( 'The question asked longest ago is asked again, so there’s always one on your site.', 'pulse-question' ),
					/* translators: %s: Settings → Claude */
					sprintf( __( 'With an Anthropic API key, Claude can write more when the queue gets short. Turn that on under %s.', 'pulse-question' ), $claude ),
				),
				__( 'What does Claude cost?', 'pulse-question' ) => array(
					/* translators: %s: Settings → Claude */
					sprintf( __( 'It’s optional. It uses your own Anthropic API key, and Anthropic bills you for what you use: a few cents for a batch of 10 questions, and about half a cent to check an answer, with the models set to begin with. You can change the one that writes under %s.', 'pulse-question' ), $claude ),
				),
			),
			__( 'Answers and members', 'pulse-question' ) => array(
				__( 'Why can’t visitors join or answer?', 'pulse-question' ) => array(
					is_multisite()
						/* translators: %s: Network Admin → Settings */
						? sprintf( __( 'Under %s, choose <strong>User accounts may be registered</strong>. It covers every site on the network.', 'pulse-question' ), self::to( network_admin_url( 'settings.php' ), __( 'Network Admin → Settings', 'pulse-question' ) ) )
						/* translators: %s: WordPress's Settings → General */
						: sprintf( __( 'In WordPress’s own %s, tick <strong>Anyone can register</strong> and set the new user role to <strong>Subscriber</strong>.', 'pulse-question' ), self::to( admin_url( 'options-general.php' ), __( 'Settings → General', 'pulse-question' ) ) ),
					/* translators: %s: Settings → Answers */
					sprintf( __( 'Then check that answers are turned on under %s.', 'pulse-question' ), $answers ),
				),
				__( 'Do people have to sign up before they answer?', 'pulse-question' ) => array(
					/* translators: %s: Settings → Members */
					sprintf( __( 'No, if <strong>Answer with email</strong> is ticked under %s. They type their email address with their answer, and an account is made for them.', 'pulse-question' ), self::settings( 'pq-members', __( 'Settings → Members', 'pulse-question' ) ) ),
				),
				__( 'Why isn’t an answer showing?', 'pulse-question' ) => array(
					/* translators: %s: Comments → Pending */
					sprintf( __( 'It’s probably waiting for you under %s, where the <strong>Check</strong> column says why.', 'pulse-question' ), self::to( admin_url( 'edit-comments.php?comment_status=moderated' ), __( 'Comments → Pending', 'pulse-question' ) ) ),
					__( 'If the visitor used the email address of an existing account, their answer isn’t posted until they click the link sent to that address.', 'pulse-question' ),
				),
				__( 'Why is every answer held for me?', 'pulse-question' ) => array(
					/* translators: 1: Settings → Claude, 2: Settings → Answers */
					sprintf( __( 'Without an Anthropic API key, every answer waits for you unless you choose another way. Add a key under %1$s to have answers checked automatically, or change <strong>Moderation</strong> under %2$s.', 'pulse-question' ), $claude, $answers ),
				),
				__( 'Why wasn’t a new member added to my mailing list?', 'pulse-question' ) => array(
					/* translators: %s: Settings → Mailing list */
					sprintf( __( 'They’re only added if they tick the box, and with double opt-in on, they must also click the link in the confirmation email. To check the rest, click <strong>Test connection</strong> under %s. It tells you which step fails.', 'pulse-question' ), $list ),
				),
			),
			__( 'Email and social media', 'pulse-question' ) => array(
				__( 'Why didn’t the daily email go out?', 'pulse-question' ) => array(
					/* translators: %s: Settings → Daily email */
					sprintf( __( 'Look at <strong>Today</strong> under %s. It says whether today’s email was sent, and what went wrong if it wasn’t. A failed email is tried again automatically.', 'pulse-question' ), $email ),
					__( 'If you’ve only just turned it on, emails start with the next question. To send today’s, click <strong>Send today’s email now</strong>.', 'pulse-question' ),
				),
				__( 'Do I need FluentCRM for the daily email?', 'pulse-question' ) => array(
					__( 'No. Pulse Question can send it through your site’s own email, which is fine for a few hundred members. For more, use FluentCRM with an email service.', 'pulse-question' ),
				),
				__( 'How do I post each new question to social media?', 'pulse-question' ) => array(
					/* translators: 1: Settings → Social, 2: link to the instructions */
					sprintf( __( 'Pulse Question sends it to an automation tool such as Zapier, Make or n8n, and that posts it for you. Paste the tool’s webhook address under %1$s. %2$s.', 'pulse-question' ), $social, self::guide( 'social-sharing.html#automatic-posts', __( 'Follow the steps', 'pulse-question' ) ) ),
				),
				__( 'How do I change the logo or colours on emails and share images?', 'pulse-question' ) => array(
					/* translators: %s: Settings → Branding */
					sprintf( __( 'Under %s. The logo is used on share images, and the two colours on your site, in the daily email and on share images.', 'pulse-question' ), $branding ),
				),
			),
			__( 'Display, updating and removing', 'pulse-question' ) => array(
				__( 'Why do I get “Page not found” for my questions?', 'pulse-question' ) => array(
					/* translators: %s: Settings → Permalinks */
					sprintf( __( 'Go to %s, choose anything except “Plain”, and click <strong>Save Changes</strong>, even if you didn’t change anything. That makes WordPress rebuild its page addresses.', 'pulse-question' ), self::to( admin_url( 'options-permalink.php' ), __( 'Settings → Permalinks', 'pulse-question' ) ) ),
					__( 'If it’s one question, it may not have been asked yet.', 'pulse-question' ),
				),
				__( 'Can I style it myself, for example in Etch?', 'pulse-question' ) => array(
					/* translators: 1: Settings → Branding, 2: link to the instructions */
					sprintf( __( 'Yes. Untick <strong>Use the plugin’s styles</strong> under %1$s. %2$s.', 'pulse-question' ), $branding, self::guide( 'branding-and-design.html#etch-and-other-page-builders', __( 'See how it works with page builders', 'pulse-question' ) ) ),
				),
				__( 'How do I show my questions on another site?', 'pulse-question' ) => array(
					/* translators: 1: Settings → Sharing, 2: link to the instructions */
					sprintf( __( 'Make a key under %1$s, and use it in the free Pulse Question Companion plugin on the other site. %2$s.', 'pulse-question' ), self::settings( 'pq-sharing', __( 'Settings → Sharing', 'pulse-question' ) ), self::guide( 'sharing-with-other-sites.html', __( 'Follow the steps', 'pulse-question' ) ) ),
				),
				__( 'Will I lose my questions if I deactivate or delete the plugin?', 'pulse-question' ) => array(
					/* translators: %s: Settings → General */
					sprintf( __( 'No. Your questions and their answers are kept, and come back when you install it again. They’re only deleted if you delete the plugin after ticking <strong>Delete all questions, their categories and these settings</strong> under %s.', 'pulse-question' ), self::settings( 'pq-uninstall', __( 'Settings → Uninstall', 'pulse-question' ) ) ),
				),
			),
		);
	}

	/** Where to ask, and the details to include. */
	private static function stuck(): void {
		?>
		<section class="pq-help__stuck" id="pq-help-stuck" aria-labelledby="pq-help-stuck-title">
			<div>
				<h2 id="pq-help-stuck-title"><?php esc_html_e( 'Still stuck?', 'pulse-question' ); ?></h2>
				<p><?php esc_html_e( 'Ask on the plugin’s GitHub page (you need a free GitHub account). Click New issue, say what you expected, what happened instead, and which page it’s on, and include these details about your site.', 'pulse-question' ); ?></p>
				<p><?php esc_html_e( 'Everyone can read what’s posted there, so don’t include passwords, API keys or anything private.', 'pulse-question' ); ?></p>
				<p><?php echo wp_kses_post( AboutPage::anchor( self::ISSUES, __( 'Ask on GitHub', 'pulse-question' ), 'button button-primary' ) ); ?></p>
			</div>
			<div>
				<label for="pq-help-details"><?php esc_html_e( 'Details to include', 'pulse-question' ); ?></label>
				<textarea id="pq-help-details" rows="8" readonly><?php echo esc_textarea( self::details() ); ?></textarea>
				<p><button type="button" class="button" id="pq-help-copy"><?php esc_html_e( 'Copy details', 'pulse-question' ); ?></button> <span id="pq-help-copied" role="status"></span></p>
			</div>
		</section>
		<?php
	}

	/** Versions and the theme. In English, for GitHub, and without the site's address. */
	private static function details(): string {
		$theme = wp_get_theme();
		$lines = array(
			'Pulse Question: ' . App::version(),
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Permalinks: ' . ( '' === (string) get_option( 'permalink_structure' ) ? 'Plain' : 'OK' ),
		);
		// Plugins it works with. Matched by main file, whatever their folder is called.
		$others = array( 'pulse-question-companion.php', 'todo-hub.php', 'ad-network.php', 'ad-network-bridge.php', 'fluent-crm.php' );
		foreach ( get_plugins() as $file => $plugin ) {
			if ( in_array( basename( $file ), $others, true ) && is_plugin_active( $file ) ) {
				$lines[] = $plugin['Name'] . ': ' . $plugin['Version'];
			}
		}
		return implode( "\n", $lines );
	}

	/** A link to another admin screen. */
	private static function to( string $url, string $text ): string {
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/** A link to a tab of Settings. */
	private static function settings( string $tab, string $text ): string {
		return self::to( self::page( SettingsPage::SLUG ) . '#' . $tab, $text );
	}

	/** A link to one of the guides. */
	private static function guide( string $page, string $text ): string {
		return AboutPage::anchor( AboutPage::GUIDE . $page, $text );
	}
}
