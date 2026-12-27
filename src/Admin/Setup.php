<?php
/**
 * Questions → Setup Checklist: what's left to set up, with progress in the menu.
 *
 * Steps tick themselves when they're done. Those that can also be done some other way (such as
 * showing the question in a page builder), or that aren't for everyone, can be ticked by hand.
 * Once every step is ticked, or when the owner hides it, the checklist leaves the menu; Help and
 * About still link to it.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Admin;

use PulseQuestion\App;
use PulseQuestion\Branding;
use PulseQuestion\Claude\Generator;
use PulseQuestion\Members\MailingList;
use PulseQuestion\Questions;
use PulseQuestion\Settings;

final class Setup {

	public const SLUG = 'pulse-question-setup';

	/** Steps ticked by hand, whether it's hidden or has been opened, and the last count of steps done. */
	public const OPTION = 'pulse_question_setup';

	private const ACTION = 'pulse_question_setup';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 97 );
		add_action( 'admin_head', array( self::class, 'menuProgress' ) );
		add_action( 'adminmenu', array( self::class, 'moveFirst' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function url(): string {
		return admin_url( self::parent() . '&page=' . self::SLUG );
	}

	private static function parent(): string {
		return 'edit.php?post_type=' . Questions::POST_TYPE;
	}

	/** @return array{done: list<string>, hidden: bool, seen: bool, progress: list<int>} */
	private static function state(): array {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'done'     => array_values( array_map( 'strval', (array) ( $state['done'] ?? array() ) ) ),
			'hidden'   => ! empty( $state['hidden'] ),
			'seen'     => ! empty( $state['seen'] ),
			'progress' => array_values( array_map( 'intval', (array) ( $state['progress'] ?? array() ) ) ),
		);
	}

	/** @param array{done: list<string>, hidden: bool, seen: bool, progress: list<int>} $state */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	public static function menu(): void {
		add_submenu_page( self::parent(), __( 'Pulse Question Setup Checklist', 'pulse-question' ), __( 'Setup Checklist', 'pulse-question' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	private static function isCurrent(): bool {
		$screen = get_current_screen();
		return null !== $screen && Questions::POST_TYPE . '_page_' . self::SLUG === $screen->id;
	}

	/**
	 * Just before the menu is printed: add the progress bar, or take the checklist out of the menu
	 * when it's finished or hidden. (Taking it out any earlier would stop the page from opening.)
	 */
	public static function menuProgress(): void {
		global $submenu;
		if ( ! current_user_can( 'manage_options' ) || empty( $submenu[ self::parent() ] ) ) {
			return;
		}
		$state = self::state();
		if ( ! $state['hidden'] ) {
			// Only counted afresh on our own screens, so other screens don't pay for it.
			if ( 2 !== count( $state['progress'] ) || Footer::isOurs() ) {
				$progress = self::progress( self::groups() );
				if ( $progress !== $state['progress'] ) {
					$state['progress'] = $progress;
					self::save( $state );
				}
			}
			list( $done, $total ) = $state['progress'];
			if ( $done < $total || self::isCurrent() ) {
				foreach ( $submenu[ self::parent() ] as $i => $item ) {
					if ( self::SLUG === $item[2] ) {
						$submenu[ self::parent() ][ $i ][0] .= self::bar( $done, $total ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- no other way to update a menu title.
					}
				}
				return;
			}
		}
		remove_submenu_page( self::parent(), self::SLUG );
	}

	/** Steps done as a bar, and in words for screen readers. */
	private static function bar( int $done, int $total ): string {
		return sprintf(
			'<span class="pq-setup-bar" aria-hidden="true"><span style="width:%1$d%%"></span></span><span class="screen-reader-text"> %2$s</span>',
			$total > 0 ? (int) round( 100 * $done / $total ) : 0,
			esc_html( self::count( $done, $total ) )
		);
	}

	private static function count( int $done, int $total ): string {
		/* translators: 1: number of steps done, 2: number of steps */
		return sprintf( __( '%1$s of %2$s done', 'pulse-question' ), number_format_i18n( $done ), number_format_i18n( $total ) );
	}

	/**
	 * Right after the menu is printed: move the checklist to the top of ours. Registering it first
	 * would also make "Questions" itself open the checklist.
	 */
	public static function moveFirst(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_print_inline_script_tag(
			'(function(){var a=document.querySelector(\'#adminmenu .wp-submenu a[href$="page=' . self::SLUG . '"]\');if(!a){return;}'
			. 'var li=a.parentNode,ul=li.parentNode,head=ul.querySelector(".wp-submenu-head");ul.insertBefore(li,head?head.nextSibling:ul.firstChild);})();'
		);
	}

	public static function assets( string $hook ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// The menu, on every screen.
		wp_register_style( 'pulse-question-setup-menu', false, array(), App::version() );
		wp_enqueue_style( 'pulse-question-setup-menu' );
		wp_add_inline_style(
			'pulse-question-setup-menu',
			'#adminmenu .pq-setup-bar{display:block;height:4px;margin:7px 0 3px;border-radius:2px;background:rgba(140,143,148,.4);overflow:hidden}'
			. '#adminmenu .pq-setup-bar span{display:block;height:100%;border-radius:2px;background:#4ab866}'
		);
		if ( Questions::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			// About's styles too, for "Made with ♥" at the bottom.
			wp_enqueue_style( 'pulse-question-about', App::url( 'assets/about.css' ), array(), App::version() );
			wp_enqueue_style( 'pulse-question-setup', App::url( 'assets/setup.css' ), array( 'dashicons' ), App::version() );
		}
	}

	/**
	 * The steps, in order. "manual" is the text of the link that ticks a step by hand, or '' for
	 * steps that can only tick themselves.
	 *
	 * @return list<array{key: string, group: string, title: string, text: string, done: bool, ticked: bool, optional: bool, link: string, action: string, manual: string}>
	 */
	public static function steps(): array {
		$ask   = __( 'Start asking questions', 'pulse-question' );
		$join  = __( 'Let people join in', 'pulse-question' );
		$yours = __( 'Make it yours and spread the word', 'pulse-question' );
		$other = __( 'I’ve done this another way', 'pulse-question' );
		$skip  = __( 'Skip this', 'pulse-question' );
		$steps = array(
			array(
				'key'      => 'questions',
				'group'    => $ask,
				'title'    => __( 'Add your first questions', 'pulse-question' ),
				'text'     => __( 'Type a few in the Queue, one per line. A week’s worth is a good start.', 'pulse-question' ),
				'done'     => self::hasQuestions(),
				'optional' => false,
				'link'     => admin_url( 'edit.php?post_type=' . Questions::POST_TYPE . '&page=pulse-question-queue' ),
				'action'   => __( 'Open the Queue', 'pulse-question' ),
				'manual'   => '',
			),
			array(
				'key'      => 'page',
				'group'    => $ask,
				'title'    => __( 'Show today\'s question on your site', 'pulse-question' ),
				'text'     => __( 'Make a page with today\'s question and past questions (and make it the home page if you like), or use the blocks or a page builder.', 'pulse-question' ),
				'done'     => self::hasPage(),
				'optional' => false,
				'link'     => self::settingsUrl( 'pq-show' ),
				'action'   => __( 'Make the page', 'pulse-question' ),
				'manual'   => $other,
			),
			array(
				'key'      => 'claude',
				'group'    => $ask,
				'title'    => __( 'Add a Claude API key', 'pulse-question' ),
				'text'     => __( 'For questions written by Claude and automatic checks of every answer. Without one, you write the questions and answers wait for you.', 'pulse-question' ),
				'done'     => Generator::isConfigured(),
				'optional' => true,
				'link'     => self::settingsUrl( 'pq-claude' ),
				'action'   => __( 'Add the key', 'pulse-question' ),
				'manual'   => $skip,
			),
			array(
				'key'      => 'register',
				'group'    => $join,
				'title'    => __( 'Let visitors join', 'pulse-question' ),
				'text'     => is_multisite()
					? __( 'Members answer, vote and get the daily email. In Network Admin → Settings, choose "User accounts may be registered". It covers every site on the network.', 'pulse-question' )
					: __( 'Members answer, vote and get the daily email. Turn on "Anyone can register", with Subscriber as the new user role.', 'pulse-question' ),
				'done'     => (bool) get_option( 'users_can_register' ),
				'optional' => false,
				'link'     => is_multisite() ? network_admin_url( 'settings.php' ) : admin_url( 'options-general.php' ),
				'action'   => is_multisite() ? __( 'Open Network Settings', 'pulse-question' ) : __( 'Open Settings → General', 'pulse-question' ),
				'manual'   => __( 'I don’t need this', 'pulse-question' ),
			),
			array(
				'key'      => 'list',
				'group'    => $join,
				'title'    => __( 'Connect your mailing list', 'pulse-question' ),
				'text'     => __( 'FluentCRM on this site or another. Without it, members\' choices are kept on the site and the built-in sender emails them.', 'pulse-question' ),
				'done'     => 'none' !== MailingList::provider(),
				'optional' => true,
				'link'     => self::settingsUrl( 'pq-mailing-list' ),
				'action'   => __( 'Connect', 'pulse-question' ),
				'manual'   => $skip,
			),
			array(
				'key'      => 'email',
				'group'    => $join,
				'title'    => __( 'Turn on the daily email', 'pulse-question' ),
				'text'     => __( 'Each new question goes to the mailing list, with yesterday\'s top answers.', 'pulse-question' ),
				'done'     => (bool) Settings::get( 'email_enabled' ),
				'optional' => true,
				'link'     => self::settingsUrl( 'pq-email' ),
				'action'   => __( 'Set it up', 'pulse-question' ),
				'manual'   => $skip,
			),
			array(
				'key'      => 'brand',
				'group'    => $yours,
				'title'    => __( 'Choose your logo and colours', 'pulse-question' ),
				'text'     => __( 'For share images and the daily email.', 'pulse-question' ),
				'done'     => 0 !== (int) Settings::get( 'brand_logo' ) || Branding::hasCustomColors() || 'none' !== Branding::automaticSource(),
				'optional' => true,
				'link'     => self::settingsUrl( 'pq-brand' ),
				'action'   => __( 'Choose', 'pulse-question' ),
				'manual'   => $skip,
			),
			array(
				'key'      => 'social',
				'group'    => $yours,
				'title'    => __( 'Post new questions to social media', 'pulse-question' ),
				'text'     => __( 'Through Zapier, Make, n8n or another automation tool.', 'pulse-question' ),
				'done'     => '' !== (string) Settings::get( 'social_webhook_url' ),
				'optional' => true,
				'link'     => self::settingsUrl( 'pq-social' ),
				'action'   => __( 'Set it up', 'pulse-question' ),
				'manual'   => $skip,
			),
		);
		/**
		 * The setup checklist steps.
		 *
		 * @param list<array<string, mixed>> $steps Steps.
		 */
		$steps  = (array) apply_filters( 'pulse_question_setup_steps', $steps );
		$marked = self::state()['done'];
		foreach ( $steps as $i => $step ) {
			// Steps added by other plugins may leave some of these out.
			$step += array(
				'group'    => $yours,
				'text'     => '',
				'done'     => false,
				'optional' => false,
				'manual'   => empty( $step['markable'] ) ? '' : $other,
			);

			$step['ticked'] = ! $step['done'] && '' !== $step['manual'] && in_array( $step['key'], $marked, true );
			$steps[ $i ]    = $step;
		}
		return array_values( $steps );
	}

	/** @return array<string, list<array<string, mixed>>> The steps by group. */
	private static function groups(): array {
		$groups = array();
		foreach ( self::steps() as $step ) {
			$groups[ $step['group'] ][] = $step;
		}
		return $groups;
	}

	private static function hasQuestions(): bool {
		return count( Questions::queue() ) + count( Questions::asked() ) > 0;
	}

	/** Whether a published page shows today's question (block or shortcode). */
	public static function hasPage(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post','wp_template','wp_template_part','wp_block')
			AND ( post_content LIKE '%wp:pulse-question/today%' OR post_content LIKE '%[pulse\\_question%' ) LIMIT 1"
		);
	}

	/** A tab of Settings. */
	private static function settingsUrl( string $anchor ): string {
		return admin_url( self::parent() . '&page=' . SettingsPage::SLUG ) . '#' . $anchor;
	}

	/**
	 * @param array<string, list<array<string, mixed>>> $groups
	 * @return array{0: int, 1: int} Steps done or ticked, and all steps.
	 */
	private static function progress( array $groups ): array {
		$steps = array_merge( ...array_values( $groups ) );
		return array( count( array_filter( $steps, array( self::class, 'isDone' ) ) ), count( $steps ) );
	}

	/** @param array<string, mixed> $step */
	private static function isDone( array $step ): bool {
		return $step['done'] || $step['ticked'];
	}

	public static function render(): void {
		$state = self::state();
		if ( ! $state['seen'] ) {
			$state['seen'] = true;
			self::save( $state );
		}
		$groups               = self::groups();
		list( $done, $total ) = self::progress( $groups );
		?>
		<div class="wrap pq-about pq-setup">
			<header class="pq-setup__top">
				<img src="<?php echo esc_url( App::url( 'assets/img/logo.png' ) ); ?>" alt="" width="110" height="66" />
				<div>
					<h1><?php esc_html_e( 'Pulse Question Setup Checklist', 'pulse-question' ); ?></h1>
					<p>
						<?php
						echo esc_html(
							$done < $total
								? __( 'Steps tick themselves as you finish them. Do them in any order.', 'pulse-question' )
								: __( 'You’re all set! This checklist now leaves the menu. You can open it again from Help or About.', 'pulse-question' )
						);
						?>
					</p>
				</div>
			</header>
			<hr class="wp-header-end" />
			<div class="pq-setup__progress">
				<span class="pq-setup__track" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) (int) round( 100 * $done / $total ) ); ?>%"></span></span>
				<strong><?php echo esc_html( self::count( $done, $total ) ); ?></strong>
			</div>

			<?php
			foreach ( $groups as $title => $steps ) {
				self::group( $title, $steps );
			}
			self::plugins();
			?>

			<?php if ( $done < $total ) : ?>
				<p class="pq-setup__hide">
					<?php if ( $state['hidden'] ) : ?>
						<a href="<?php echo esc_url( self::actionUrl( 'show' ) ); ?>"><?php esc_html_e( 'Show this checklist in the menu', 'pulse-question' ); ?></a>
					<?php else : ?>
						<a href="<?php echo esc_url( self::actionUrl( 'hide' ) ); ?>"><?php esc_html_e( 'Hide this checklist from the menu', 'pulse-question' ); ?></a>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php AboutPage::madeBy(); ?>
		</div>
		<?php
	}

	/** @param list<array<string, mixed>> $steps */
	private static function group( string $title, array $steps ): void {
		$complete = count( $steps ) === count( array_filter( $steps, array( self::class, 'isDone' ) ) );
		?>
		<details class="pq-setup__card"<?php echo $complete ? '' : ' open'; ?>>
			<summary>
				<h2><?php echo esc_html( $title ); ?></h2>
				<span class="pq-setup__pill<?php echo $complete ? ' pq-setup__pill--done' : ''; ?>"><?php echo esc_html( $complete ? __( 'Complete', 'pulse-question' ) : __( 'Incomplete', 'pulse-question' ) ); ?></span>
			</summary>
			<ul class="pq-setup__steps">
				<?php foreach ( $steps as $step ) : ?>
					<li>
						<span class="pq-setup__mark<?php echo self::isDone( $step ) ? ' pq-setup__mark--done dashicons dashicons-yes' : ''; ?>" aria-hidden="true"></span>
						<div class="pq-setup__text">
							<h3>
								<?php echo esc_html( $step['title'] ); ?>
								<?php if ( $step['optional'] ) : ?>
									<span class="pq-setup__optional"><?php esc_html_e( '(optional)', 'pulse-question' ); ?></span>
								<?php endif; ?>
								<?php if ( self::isDone( $step ) ) : ?>
									<span class="screen-reader-text"><?php esc_html_e( '(done)', 'pulse-question' ); ?></span>
								<?php endif; ?>
							</h3>
							<p><?php echo esc_html( $step['text'] ); ?></p>
						</div>
						<?php if ( ! $step['done'] ) : ?>
							<div class="pq-setup__do">
								<?php if ( $step['ticked'] ) : ?>
									<a href="<?php echo esc_url( self::actionUrl( 'untick', $step['key'] ) ); ?>"><?php esc_html_e( 'Untick', 'pulse-question' ); ?><span class="screen-reader-text"> <?php echo esc_html( $step['title'] ); ?></span></a>
								<?php else : ?>
									<a class="button" href="<?php echo esc_url( $step['link'] ); ?>"><?php echo esc_html( $step['action'] ); ?></a>
									<?php if ( '' !== $step['manual'] ) : ?>
										<a href="<?php echo esc_url( self::actionUrl( 'tick', $step['key'] ) ); ?>"><?php echo esc_html( $step['manual'] ); ?><span class="screen-reader-text"> <?php echo esc_html( $step['title'] ); ?></span></a>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php
	}

	/** The free plugins that work with this one. They don't count towards being set up. */
	private static function plugins(): void {
		?>
		<details class="pq-setup__card" open>
			<summary>
				<h2><?php esc_html_e( 'Do more with free plugins', 'pulse-question' ); ?></h2>
				<span class="pq-setup__note"><?php esc_html_e( 'Only if you want them. They don’t count towards your progress.', 'pulse-question' ); ?></span>
			</summary>
			<ul class="pq-setup__plugins">
				<?php foreach ( AboutPage::companions() as $card ) : ?>
					<?php $state = AboutPage::pluginState( $card['repo'] . '.php' ); ?>
					<li>
						<h3><?php echo esc_html( $card['name'] ); ?></h3>
						<p><?php echo esc_html( $card['about'] ); ?></p>
						<p class="pq-setup__links">
							<?php
							if ( 'active' === $state['status'] ) {
								echo '<span class="pq-about__status--active">' . esc_html__( 'Active', 'pulse-question' ) . '</span> ';
							} elseif ( 'inactive' === $state['status'] ) {
								echo AboutPage::activateButton( $state['file'], $card['name'], '' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in activateButton().
							} else {
								echo AboutPage::anchor( AboutPage::releaseUrl( $card['repo'] ), __( 'Download', 'pulse-question' ), '', $card['name'] ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
							}
							echo AboutPage::anchor( $card['url'], __( 'Learn more', 'pulse-question' ), '', $card['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
							?>
						</p>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php AboutPage::howToInstall(); ?>
		</details>
		<?php
	}

	private static function actionUrl( string $change, string $step = '' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'change' => $change,
					'step'   => $step,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/** Tick or untick a step, or hide or show the checklist. */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'pulse-question' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$change = isset( $_GET['change'] ) ? sanitize_key( wp_unslash( $_GET['change'] ) ) : '';
		$step   = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$state  = self::state();
		if ( 'tick' === $change && in_array( $step, array_column( array_merge( ...array_values( self::groups() ) ), 'key' ), true ) ) {
			$state['done'] = array_values( array_unique( array_merge( $state['done'], array( $step ) ) ) );
		} elseif ( 'untick' === $change ) {
			$state['done'] = array_values( array_diff( $state['done'], array( $step ) ) );
		} elseif ( 'hide' === $change || 'show' === $change ) {
			$state['hidden'] = 'hide' === $change;
		}
		self::save( $state );
		wp_safe_redirect( self::url() );
		exit;
	}

	/** On a new site, a notice that leads to the checklist, until it's been opened. */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( null === $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = self::state();
		if ( $state['seen'] || $state['hidden'] || self::hasQuestions() ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a> &nbsp;<a href="%5$s">%6$s</a></p></div>',
			esc_html__( 'Pulse Question is ready to set up.', 'pulse-question' ),
			esc_html__( 'A short checklist takes you from here to your first question.', 'pulse-question' ),
			esc_url( self::url() ),
			esc_html__( 'Open the checklist', 'pulse-question' ),
			esc_url( self::actionUrl( 'hide' ) ),
			esc_html__( 'No thanks', 'pulse-question' )
		);
	}
}
