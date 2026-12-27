<?php
/**
 * Questions → About: a welcome, registration and support, what the plugin can do, the free plugins
 * that work with it, and what else RB Creative Solutions makes.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Admin;

use PulseQuestion\App;
use PulseQuestion\Bootstrap;
use PulseQuestion\Questions;

final class AboutPage {

	public const SLUG = 'pulse-question-about';

	private const SITE = 'https://rbcreativesolutions.net/';

	private const GITHUB = 'https://github.com/bignall/';

	private const GUIDE = 'https://bignall.github.io/pulse-question/';

	public static function init(): void {
		// After the other pages, so it's the last in the menu.
		add_action( 'admin_menu', array( self::class, 'menu' ), 100 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_footer_text', array( self::class, 'footerText' ), 20 );
		add_filter( 'update_footer', array( self::class, 'footerVersion' ), 20 );
	}

	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . Questions::POST_TYPE . '&page=' . self::SLUG );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Questions::POST_TYPE, __( 'About Pulse Question', 'pulse-question' ), __( 'About', 'pulse-question' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( Questions::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'pulse-question-about', App::url( 'assets/about.css' ), array(), App::version() );
		}
	}

	private static function settingsUrl(): string {
		return admin_url( 'edit.php?post_type=' . Questions::POST_TYPE . '&page=' . SettingsPage::SLUG );
	}

	public static function render(): void {
		$support = Bootstrap::support()->withText(
			__( 'Help keep Pulse Question free', 'pulse-question' ),
			__( 'Every feature is free, with nothing locked away. If it brings your visitors back, you can help pay for updates, fixes and new features, once or monthly.', 'pulse-question' )
		);
		?>
		<div class="wrap pq-about">
			<header class="pq-about__top">
				<div>
					<h1>
						<?php
						/* translators: %s: version number */
						echo esc_html( sprintf( __( 'Pulse Question %s', 'pulse-question' ), App::version() ) );
						?>
					</h1>
					<p class="pq-about__lead"><?php esc_html_e( 'Thank you for choosing Pulse Question! I hope it gives your visitors a reason to come back each day, and gets them talking to you and to each other.', 'pulse-question' ); ?></p>
					<p class="pq-about__actions">
						<a class="button button-primary" href="<?php echo esc_url( QueuePage::url() ); ?>"><?php esc_html_e( 'Add questions', 'pulse-question' ); ?></a>
						<a class="button" href="<?php echo esc_url( self::settingsUrl() ); ?>"><?php esc_html_e( 'Open settings', 'pulse-question' ); ?></a>
						<?php self::link( self::GUIDE . 'getting-started.html', __( 'Read the guide', 'pulse-question' ), 'button' ); ?>
					</p>
				</div>
				<a class="pq-about__logo" href="<?php echo esc_url( self::SITE . 'pulse-question/' ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( App::url( 'assets/img/logo.png' ) ); ?>" alt="<?php esc_attr_e( 'Pulse Question website (opens in a new tab)', 'pulse-question' ); ?>" width="200" height="120" /></a>
			</header>
			<hr class="wp-header-end" />

			<?php
			// Always here, even for someone who hid the box on the other screens.
			echo $support->render( App::plugin() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().

			self::features();
			self::cards( __( 'Works well with', 'pulse-question' ), self::companions(), __( 'More plugins', 'pulse-question' ), 'pq-about__cards--pairs' );
			self::howToInstall();
			self::cards( __( 'More from RB Creative Solutions', 'pulse-question' ), self::more(), __( 'More projects', 'pulse-question' ) );
			self::madeBy();
			?>
		</div>
		<?php
	}

	/** The big panel: parts of the plugin that are easy to miss, each with its guide. */
	private static function features(): void {
		$features = array(
			array( __( 'Questions written for you', 'pulse-question' ), __( 'Claude writes a batch when you ask, or whenever the queue runs low. They wait for your approval unless you say otherwise.', 'pulse-question' ), 'questions' ),
			array( __( 'Answers checked first', 'pulse-question' ), __( 'Claude checks each answer against your guidelines, publishes the good ones and holds anything doubtful for you.', 'pulse-question' ), 'answers-and-moderation' ),
			array( __( 'An email every day', 'pulse-question' ), __( 'Each new question goes to your mailing list with yesterday\'s top answers, through FluentCRM or the built-in sender.', 'pulse-question' ), 'daily-email' ),
			array( __( 'Ready to share', 'pulse-question' ), __( 'Every question gets its own share image, and can be posted for you through Zapier, Make, n8n and others.', 'pulse-question' ), 'social-sharing' ),
			array( __( 'Tips instead of questions', 'pulse-question' ), __( 'Run a daily tip site instead: Claude can write a short title, a short version and the full tip.', 'pulse-question' ), 'questions', 'tips-instead-of-questions' ),
			array( __( 'Your logo and colours', 'pulse-question' ), __( 'Used on share images, in the email and on your site, which keeps your theme\'s own fonts.', 'pulse-question' ), 'branding-and-design' ),
		);
		?>
		<section class="pq-about__panel" aria-labelledby="pq-about-features">
			<p class="pq-about__tag"><?php esc_html_e( 'All included, all free', 'pulse-question' ); ?></p>
			<h2 id="pq-about-features"><?php esc_html_e( 'Get more from your daily question', 'pulse-question' ); ?></h2>
			<p class="pq-about__intro"><?php esc_html_e( 'Turn on what suits your site and leave the rest. The parts that use Claude need your own Anthropic API key, and you pay Anthropic for what you use.', 'pulse-question' ); ?></p>
			<p>
				<a class="pq-about__button" href="<?php echo esc_url( self::settingsUrl() ); ?>"><?php esc_html_e( 'Choose what to turn on', 'pulse-question' ); ?></a>
				<?php self::link( self::GUIDE, __( 'All the guides', 'pulse-question' ), 'pq-about__plain' ); ?>
			</p>
			<ul class="pq-about__features">
				<?php foreach ( $features as $feature ) : ?>
					<?php
					list( $title, $text, $guide ) = $feature;
					$anchor                       = isset( $feature[3] ) ? '#' . $feature[3] : '';
					?>
					<li>
						<h3><?php echo esc_html( $title ); ?></h3>
						<p><?php echo esc_html( $text ); ?></p>
						<p class="pq-about__more"><?php self::link( self::GUIDE . $guide . '.html' . $anchor, __( 'How it works', 'pulse-question' ), '', $title ); ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/** @return list<array{name: string, about: string, url: string, repo: string}> Plugins that link up with this one. */
	private static function companions(): array {
		return array(
			array(
				'name'  => __( 'Pulse Question Companion', 'pulse-question' ),
				'about' => __( 'Shows the latest questions or tips from this site on your other WordPress sites, as cards that link back here. Install it on the other site.', 'pulse-question' ),
				'url'   => self::GITHUB . 'pulse-question-companion',
				'repo'  => 'pulse-question-companion',
			),
			array(
				'name'  => __( 'To-do Hub', 'pulse-question' ),
				'about' => __( 'One to-do list for your site. Pulse Question adds a task when the queue gets short, when something is waiting for your approval, or when an email or social post fails.', 'pulse-question' ),
				'url'   => self::SITE . 'projects/todo-hub/',
				'repo'  => 'todo-hub',
			),
			array(
				'name'  => __( 'Ad Network', 'pulse-question' ),
				'about' => __( 'Runs your own ads on your site. It can also show a fresh pick of recent answers and past questions each time a page is viewed.', 'pulse-question' ),
				'url'   => self::SITE . 'projects/ad-network/',
				'repo'  => 'ad-network',
			),
			array(
				'name'  => __( 'Ad Network Bridge', 'pulse-question' ),
				'about' => __( 'Makes an ad from every question, plus one that always shows today\'s, to run on your sites. Needs Ad Network.', 'pulse-question' ),
				'url'   => self::GITHUB . 'ad-network-bridge',
				'repo'  => 'ad-network-bridge',
			),
		);
	}

	/** @return list<array{name: string, about: string, url: string, kind?: string, button?: string, repo?: string}> Things that don't need this plugin. */
	private static function more(): array {
		$course = __( 'Free email course', 'pulse-question' );
		return array(
			array(
				'name'   => __( 'The Honest Affiliate', 'pulse-question' ),
				'about'  => __( 'Ten days on affiliate marketing built on trust: choosing programs that fit your readers, disclosing clearly and writing honest reviews.', 'pulse-question' ),
				'url'    => self::SITE . 'honest-affiliate/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'pulse-question' ),
			),
			array(
				'name'   => __( 'The Welcome List', 'pulse-question' ),
				'about'  => __( 'Ten days to an email list people are glad to be on, from your first form to a welcome sequence and selling without being pushy.', 'pulse-question' ),
				'url'    => self::SITE . 'welcome-list/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'pulse-question' ),
			),
			array(
				'name'   => __( 'Find Your Power Niche', 'pulse-question' ),
				'about'  => __( 'Seven days to narrow a big market down to a corner you can own, and test it in two weeks.', 'pulse-question' ),
				'url'    => self::SITE . 'power-niches/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'pulse-question' ),
			),
			array(
				'name'   => __( '$5 A Day', 'pulse-question' ),
				'about'  => __( 'Seven days on building one small online project that earns a little each day, then repeating what works.', 'pulse-question' ),
				'url'    => self::SITE . 'five-dollars-a-day/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'pulse-question' ),
			),
			array(
				'name'  => __( 'Recommendation Shelf', 'pulse-question' ),
				'about' => __( 'A home for the things you recommend, with your links to get them and the disclosures built in.', 'pulse-question' ),
				'url'   => self::SITE . 'bignall-recommendation-shelf/',
				'repo'  => 'bignall-recommendation-shelf',
			),
			array(
				'name'   => __( 'Websites and custom software', 'pulse-question' ),
				'about'  => __( 'Need more than a plugin? I design and build simple, fast websites and custom tools for small businesses.', 'pulse-question' ),
				'url'    => self::SITE,
				'kind'   => __( 'Services', 'pulse-question' ),
				'button' => __( 'See services', 'pulse-question' ),
			),
		);
	}

	/**
	 * Where a plugin stands on this site.
	 *
	 * @param string $main Its main file's name, such as "todo-hub.php", whatever its folder is called.
	 * @return array{status: string, file: string} "active", "inactive" or "missing", and its plugin file.
	 */
	private static function pluginState( string $main ): array {
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( basename( $file ) === $main ) {
				return array(
					'status' => is_plugin_active( $file ) ? 'active' : 'inactive',
					'file'   => $file,
				);
			}
		}
		return array(
			'status' => 'missing',
			'file'   => '',
		);
	}

	/** Its newest release on GitHub, with the zip to download. */
	private static function releaseUrl( string $repo ): string {
		return self::GITHUB . $repo . '/releases/latest';
	}

	/** How to install a downloaded plugin. WordPress can't fetch these itself: they're on GitHub. */
	private static function howToInstall(): void {
		if ( ! current_user_can( 'upload_plugins' ) ) {
			return;
		}
		printf(
			'<p class="pq-about__how">%s</p>',
			sprintf(
				/* translators: %s: link to the Upload Plugin screen */
				esc_html__( 'To install a plugin you’ve downloaded, choose its zip file under %s.', 'pulse-question' ),
				'<a href="' . esc_url( admin_url( 'plugin-install.php?tab=upload' ) ) . '">' . esc_html__( 'Plugins → Add Plugin → Upload Plugin', 'pulse-question' ) . '</a>'
			)
		);
	}

	/** "Activate" for an installed plugin, or "" when this user can't. */
	private static function activateButton( string $file, string $name, string $css_class ): string {
		if ( ! current_user_can( 'activate_plugin', $file ) ) {
			return '';
		}
		return sprintf(
			'<a class="%1$s" href="%2$s">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_attr( $css_class ),
			esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file ) ),
			esc_html__( 'Activate', 'pulse-question' ),
			esc_html( $name )
		);
	}

	/**
	 * @param list<array{name: string, about: string, url: string, kind?: string, button?: string, repo?: string}> $cards Cards. A plugin's has its GitHub repo; others have what they are and the button's text.
	 * @param string $more Text of the link to all projects, after the cards.
	 * @param string $layout Extra class for the list.
	 */
	private static function cards( string $title, array $cards, string $more, string $layout = '' ): void {
		$labels = array(
			'active'   => __( 'Active', 'pulse-question' ),
			'inactive' => __( 'Installed, not active', 'pulse-question' ),
			'missing'  => __( 'Not installed', 'pulse-question' ),
		);
		?>
		<section class="pq-about__section">
			<h2><?php echo esc_html( $title ); ?></h2>
			<ul class="<?php echo esc_attr( trim( 'pq-about__cards ' . $layout ) ); ?>">
				<?php
				foreach ( $cards as $card ) :
					$state = isset( $card['repo'] ) ? self::pluginState( $card['repo'] . '.php' ) : null;
					?>
					<li>
						<div class="pq-about__body">
							<h3><?php echo esc_html( $card['name'] ); ?></h3>
							<p><?php echo esc_html( $card['about'] ); ?></p>
							<?php if ( null !== $state ) : ?>
								<p><?php self::link( $card['url'], __( 'Learn more', 'pulse-question' ), '', $card['name'] ); ?></p>
							<?php endif; ?>
						</div>
						<div class="pq-about__foot">
							<?php if ( null === $state ) : ?>
								<span><?php echo esc_html( $card['kind'] ?? '' ); ?></span>
								<?php self::link( $card['url'], $card['button'] ?? '', 'button button-primary', $card['name'] ); ?>
							<?php else : ?>
								<span><strong><?php esc_html_e( 'Status:', 'pulse-question' ); ?></strong> <span class="pq-about__status pq-about__status--<?php echo esc_attr( $state['status'] ); ?>"><?php echo esc_html( $labels[ $state['status'] ] ); ?></span></span>
								<?php
								if ( 'missing' === $state['status'] ) {
									self::link( self::releaseUrl( $card['repo'] ), __( 'Download plugin', 'pulse-question' ), 'button button-primary', $card['name'] );
								} elseif ( 'inactive' === $state['status'] ) {
									echo self::activateButton( $state['file'], $card['name'], 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in activateButton().
								}
								?>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="pq-about__all"><?php self::link( self::SITE . 'projects/', $more ); ?></p>
		</section>
		<?php
	}

	/** "Made with ♥", and the support, guide and plugins links. */
	private static function madeBy(): void {
		?>
		<footer class="pq-about__made">
			<p class="pq-about__love">
				<?php
				printf(
					/* translators: 1: a heart, 2: RB Creative Solutions */
					esc_html__( 'Made with %1$s by %2$s', 'pulse-question' ),
					'<span class="pq-about__heart" aria-hidden="true">♥</span><span class="screen-reader-text">' . esc_html__( 'love', 'pulse-question' ) . '</span>',
					self::anchor( self::SITE, 'RB Creative Solutions' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
				);
				?>
			</p>
			<ul>
				<li><?php self::link( Bootstrap::SUPPORT_URL, __( 'Support', 'pulse-question' ) ); ?></li>
				<li><?php self::link( self::GUIDE, __( 'Guides', 'pulse-question' ) ); ?></li>
				<li><?php self::link( self::SITE . 'projects/', __( 'Free plugins', 'pulse-question' ) ); ?></li>
			</ul>
		</footer>
		<?php
	}

	private static function isCurrent(): bool {
		$screen = get_current_screen();
		return null !== $screen && Questions::POST_TYPE . '_page_' . self::SLUG === $screen->id;
	}

	/**
	 * On this page, a thank-you where WordPress says "Thank you for creating with WordPress". (It
	 * can ask for a review once the plugin is on WordPress.org.)
	 *
	 * @param mixed $text Footer text.
	 * @return mixed
	 */
	public static function footerText( $text ) {
		return self::isCurrent() ? esc_html__( 'Thank you for using Pulse Question, from RB Creative Solutions!', 'pulse-question' ) : $text;
	}

	/**
	 * On this page, this plugin's version where WordPress shows its own.
	 *
	 * @param mixed $text Footer text.
	 * @return mixed
	 */
	public static function footerVersion( $text ) {
		return self::isCurrent() ? esc_html( 'Pulse Question ' . App::version() ) : $text;
	}

	/** Print a link that opens in a new tab. $about says what it's about, for screen readers. */
	private static function link( string $url, string $text, string $css_class = '', string $about = '' ): void {
		echo self::anchor( $url, $text, $css_class, $about ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
	}

	private static function anchor( string $url, string $text, string $css_class = '', string $about = '' ): string {
		return sprintf(
			'<a href="%1$s"%2$s target="_blank" rel="noopener">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( $url ),
			'' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '',
			esc_html( $text ),
			esc_html( trim( $about . ' ' . __( '(opens in a new tab)', 'pulse-question' ) ) )
		);
	}
}
