<?php
/**
 * Questions → Queue, in tabs: today's question, the queue in order, with the day each will be
 * asked (drag to reorder), approving waiting ones, adding questions (one per line), and Claude.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Admin;

use PulseQuestion\App;
use PulseQuestion\Claude\Generator;
use PulseQuestion\Claude\TopUp;
use PulseQuestion\Daily;
use PulseQuestion\Front\Render;
use PulseQuestion\Questions;
use PulseQuestion\Settings;
use PulseQuestion\Vendor\Bignall\WPFoundation\Admin\Tabs;
use PulseQuestion\Vendor\Bignall\WPFoundation\Plugin;

final class QueuePage {

	public const SLUG = 'pulse-question-queue';

	/** The tabs. Each id is also the tab's #anchor. */
	public const TAB_TODAY   = 'pq-tab-today';
	public const TAB_NEXT    = 'pq-tab-next';
	public const TAB_WAITING = 'pq-tab-waiting';
	public const TAB_ADD     = 'pq-tab-add';
	public const TAB_CLAUDE  = 'pq-tab-claude';

	private const ACTIONS = array( 'pulse_question_add', 'pulse_question_approve', 'pulse_question_approve_all', 'pulse_question_reorder', 'pulse_question_ask_now', 'pulse_question_trash', 'pulse_question_claude' );

	public static function init( Plugin $plugin ): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 9 );
		add_action( 'admin_menu', array( self::class, 'menuOrder' ), 99 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_' . $action, array( self::class, 'handle' ) );
		}
		add_filter( 'plugin_action_links_' . $plugin->basename(), array( self::class, 'pluginLinks' ) );
	}

	/**
	 * The Queue's address.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @param string               $tab  Tab to open, one of the TAB_ constants. '' for the first.
	 */
	public static function url( array $args = array(), string $tab = '' ): string {
		return add_query_arg( $args, admin_url( 'edit.php?post_type=' . Questions::POST_TYPE . '&page=' . self::SLUG ) ) . ( '' !== $tab ? '#' . $tab : '' );
	}

	public static function menu(): void {
		$waiting = count( Questions::waiting() );
		$bubble  = $waiting ? ' <span class="awaiting-mod"><span class="pending-count">' . number_format_i18n( $waiting ) . '</span></span>' : '';
		add_submenu_page( 'edit.php?post_type=' . Questions::POST_TYPE, __( 'Question Queue', 'pulse-question' ), __( 'Queue', 'pulse-question' ) . $bubble, Questions::CAPABILITY, self::SLUG, array( self::class, 'render' ) );
	}

	/** Put Queue first under Questions. */
	public static function menuOrder(): void {
		global $submenu;
		$parent = 'edit.php?post_type=' . Questions::POST_TYPE;
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}
		foreach ( $submenu[ $parent ] as $i => $item ) {
			if ( self::SLUG === ( $item[2] ?? '' ) ) {
				unset( $submenu[ $parent ][ $i ] );
				array_unshift( $submenu[ $parent ], $item );
				break;
			}
		}
	}

	/**
	 * @param array<string, string> $links Action links.
	 * @return array<string, string>
	 */
	public static function pluginLinks( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Queue', 'pulse-question' ) . '</a>' );
		return $links;
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || Questions::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'pq-admin', App::url( 'assets/admin.css' ), array(), App::version() );
		if ( str_ends_with( $hook, self::SLUG ) ) {
			wp_enqueue_script( 'pulse-question-queue', App::url( 'assets/queue.js' ), array( 'jquery', 'jquery-ui-sortable', Tabs::enqueue() ), App::version(), true );
		}
	}

	private static function actionUrl( string $action, int $id = 0 ): string {
		$args = array( 'action' => $action );
		if ( $id ) {
			$args['question'] = $id;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $action . ( $id ? '_' . $id : '' ) );
	}

	public static function render(): void {
		if ( ! current_user_can( Questions::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage questions.', 'pulse-question' ) );
		}
		$today   = Daily::current();
		$queue   = Questions::queue();
		$waiting = Questions::waiting();
		Pills::prime( array_merge( $queue, $waiting ) );
		?>
		<div class="wrap pq-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Question Queue', 'pulse-question' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . Questions::POST_TYPE ) ); ?>"><?php esc_html_e( 'Add Question with details', 'pulse-question' ); ?></a>
			<hr class="wp-header-end" />
			<?php
			( new Tabs( 'pq-queue-tabs', __( 'Queue sections', 'pulse-question' ) ) )
				->tab(
					self::TAB_TODAY,
					__( 'Today', 'pulse-question' ),
					static function () use ( $today ): void {
						self::title( __( 'Today\'s question', 'pulse-question' ) );
						self::notice( self::TAB_TODAY );
						self::todayPanel( $today );
					}
				)
				->tab(
					self::TAB_NEXT,
					__( 'Up next', 'pulse-question' ),
					static function () use ( $today, $queue ): void {
						self::title( __( 'Up next', 'pulse-question' ) );
						self::notice( self::TAB_NEXT );
						self::nextPanel( $today, $queue );
					},
					badge: number_format_i18n( count( $queue ) ),
					attention: self::isLow( count( $queue ) )
				)
				->tab(
					self::TAB_WAITING,
					__( 'Waiting for approval', 'pulse-question' ),
					static function () use ( $waiting ): void {
						self::title(
							__( 'Waiting for approval', 'pulse-question' ),
							$waiting ? self::actionUrl( 'pulse_question_approve_all' ) : '',
							__( 'Approve all', 'pulse-question' )
						);
						self::notice( self::TAB_WAITING );
						self::waitingPanel( $waiting );
					},
					badge: $waiting ? number_format_i18n( count( $waiting ) ) : ''
				)
				->tab(
					self::TAB_ADD,
					__( 'Add questions', 'pulse-question' ),
					static function (): void {
						self::title( __( 'Add questions', 'pulse-question' ) );
						self::notice( self::TAB_ADD );
						self::addPanel();
					}
				)
				->tab(
					self::TAB_CLAUDE,
					__( 'Write with Claude', 'pulse-question' ),
					static function (): void {
						self::title( __( 'Write with Claude', 'pulse-question' ) );
						self::notice( self::TAB_CLAUDE );
						self::claudePanel();
					}
				)
				->render();
			?>
		</div>
		<?php
	}

	/**
	 * A tab's title, with a button beside it if there's an address for one.
	 *
	 * @param string $title  Title.
	 * @param string $url    Where the button goes. '' for no button.
	 * @param string $button The button's text.
	 */
	private static function title( string $title, string $url = '', string $button = '' ): void {
		echo '<h2 class="pq-title">' . esc_html( $title );
		if ( '' !== $url ) {
			echo ' <a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( $button ) . '</a>';
		}
		echo '</h2>';
	}

	/** Whether the queue is shorter than the warning set in Settings. */
	private static function isLow( int $count ): bool {
		$warn = (int) Settings::get( 'low_queue_days' );
		return $warn > 0 && $count < $warn;
	}

	/** A day as "Sun, Dec 27". */
	private static function shortDay( string $day ): string {
		return (string) wp_date( 'D, M j', ( new \DateTimeImmutable( $day . ' 12:00', wp_timezone() ) )->getTimestamp() );
	}

	/**
	 * The Up next tab: the queue in order.
	 *
	 * @param array{id: int, day: string, reused: bool}|null $today Today's question.
	 * @param list<int>                                      $queue The queue.
	 */
	private static function nextPanel( ?array $today, array $queue ): void {
		if ( self::isLow( count( $queue ) ) ) :
			?>
			<div class="notice notice-warning inline"><p>
				<?php
				echo esc_html(
					$queue
						/* translators: %s: number of days. */
						? sprintf( _n( 'Only %s day of questions left.', 'Only %s days of questions left.', count( $queue ), 'pulse-question' ), number_format_i18n( count( $queue ) ) )
						: __( 'The queue is empty, so questions already asked will be asked again, longest ago first.', 'pulse-question' )
				);
				?>
				<a href="#<?php echo esc_attr( self::TAB_ADD ); ?>"><?php esc_html_e( 'Add questions', 'pulse-question' ); ?></a>
			</p></div>
			<?php
		elseif ( ! $queue ) :
			?>
			<p><?php esc_html_e( 'The queue is empty.', 'pulse-question' ); ?> <a href="#<?php echo esc_attr( self::TAB_ADD ); ?>"><?php esc_html_e( 'Add questions', 'pulse-question' ); ?></a></p>
			<?php
		endif;
		if ( ! $queue ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pulse_question_reorder" />
			<?php wp_nonce_field( 'pulse_question_reorder' ); ?>
			<p class="description pq-intro"><?php esc_html_e( 'Drag to change the order, then save.', 'pulse-question' ); ?></p>
			<div class="pq-row pq-row--head" aria-hidden="true">
				<span class="pq-row__handle dashicons"></span>
				<span class="pq-row__day"><?php esc_html_e( 'Day', 'pulse-question' ); ?></span>
				<span class="pq-row__title"><?php esc_html_e( 'Question', 'pulse-question' ); ?></span>
				<span class="pq-row__status"><?php esc_html_e( 'Status', 'pulse-question' ); ?></span>
				<span class="pq-row__actions"></span>
			</div>
			<ol class="pq-list pq-queue">
				<?php
				$day = null !== $today ? $today['day'] : Daily::day();
				foreach ( $queue as $i => $id ) :
					$when = ( new \DateTimeImmutable( $day, wp_timezone() ) )->modify( '+' . ( $i + ( null !== $today ? 1 : 0 ) ) . ' days' )->format( 'Y-m-d' );
					?>
					<li class="pq-row" data-id="<?php echo esc_attr( (string) $id ); ?>">
						<input type="hidden" name="order[]" value="<?php echo esc_attr( (string) $id ); ?>" />
						<span class="pq-row__handle dashicons dashicons-menu" aria-hidden="true"></span>
						<span class="pq-row__day"><?php echo esc_html( self::shortDay( $when ) ); ?></span>
						<span class="pq-row__title"><?php echo esc_html( get_the_title( $id ) ); ?><?php self::badge( $id ); ?></span>
						<span class="pq-row__status"><?php Pills::render( $id ); ?></span>
						<span class="pq-row__actions">
							<a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><?php esc_html_e( 'Edit', 'pulse-question' ); ?></a>
							<a href="<?php echo esc_url( self::actionUrl( 'pulse_question_ask_now', $id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Make this today\'s question now?', 'pulse-question' ) ); ?>');"><?php esc_html_e( 'Ask now', 'pulse-question' ); ?></a>
						</span>
					</li>
				<?php endforeach; ?>
			</ol>
			<div class="pq-savebar">
				<?php submit_button( __( 'Save order', 'pulse-question' ), 'secondary', 'submit', false ); ?>
				<span class="pq-savebar__note"><?php esc_html_e( 'The new order isn\'t saved yet.', 'pulse-question' ); ?></span>
			</div>
		</form>
		<?php
	}

	/**
	 * The Waiting for approval tab.
	 *
	 * @param list<int> $waiting Questions waiting.
	 */
	private static function waitingPanel( array $waiting ): void {
		if ( ! $waiting ) {
			echo '<p>' . esc_html__( 'Nothing is waiting for approval.', 'pulse-question' ) . '</p>';
			return;
		}
		?>
		<ul class="pq-list">
			<?php foreach ( $waiting as $id ) : ?>
				<li class="pq-row">
					<span class="pq-row__title"><?php echo esc_html( get_the_title( $id ) ); ?><?php self::badge( $id ); ?></span>
					<span class="pq-row__status"><?php Pills::render( $id ); ?></span>
					<span class="pq-row__actions">
						<a class="button button-small button-primary" href="<?php echo esc_url( self::actionUrl( 'pulse_question_approve', $id ) ); ?>"><?php esc_html_e( 'Approve', 'pulse-question' ); ?></a>
						<a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><?php esc_html_e( 'Edit', 'pulse-question' ); ?></a>
						<a class="pq-delete" href="<?php echo esc_url( self::actionUrl( 'pulse_question_trash', $id ) ); ?>"><?php esc_html_e( 'Reject', 'pulse-question' ); ?></a>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/** The Add questions tab. */
	private static function addPanel(): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pulse_question_add" />
			<?php wp_nonce_field( 'pulse_question_add' ); ?>
			<p class="pq-intro"><label for="pq-new"><?php esc_html_e( 'Questions, one per line', 'pulse-question' ); ?></label></p>
			<textarea id="pq-new" name="questions" rows="8" class="large-text"></textarea>
			<p>
				<?php submit_button( __( 'Add to the queue', 'pulse-question' ), 'primary', 'submit', false ); ?>
				<span class="description">
					<?php
					echo esc_html(
						Settings::get( 'approve_mine' )
							? __( 'They go straight into the queue, at the end.', 'pulse-question' )
							: __( 'They wait for approval first (see Settings).', 'pulse-question' )
					);
					?>
				</span>
			</p>
		</form>
		<?php
	}

	/**
	 * The Today tab.
	 *
	 * @param array{id: int, day: string, reused: bool}|null $today Today's question.
	 */
	private static function todayPanel( ?array $today ): void {
		if ( null === $today ) :
			?>
			<p>
				<?php esc_html_e( 'No question yet. The first one you add is asked straight away.', 'pulse-question' ); ?>
				<a href="#<?php echo esc_attr( self::TAB_ADD ); ?>"><?php esc_html_e( 'Add questions', 'pulse-question' ); ?></a>
			</p>
			<?php
			return;
		endif;
		?>
		<p class="pq-today"><a href="<?php echo esc_url( (string) get_permalink( $today['id'] ) ); ?>"><?php echo esc_html( get_the_title( $today['id'] ) ); ?></a></p>
		<p class="description">
			<?php
			echo esc_html( Render::dayLabel( $today['day'] ) );
			if ( $today['reused'] ) {
				echo ' · ' . esc_html__( 'asked again, because the queue was empty', 'pulse-question' );
			}
			?>
		</p>
		<p><a class="button" href="<?php echo esc_url( self::actionUrl( 'pulse_question_ask_now' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Replace today\'s question with the next one in the queue?', 'pulse-question' ) ); ?>');"><?php esc_html_e( 'Ask the next one now', 'pulse-question' ); ?></a></p>
		<?php
	}

	/** "Claude" after a question Claude wrote, with its background line as a tooltip. */
	private static function badge( int $id ): void {
		if ( Generator::SOURCE === get_post_meta( $id, Questions::META_SOURCE, true ) ) {
			$background = wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) );
			echo ' <span class="pq-badge" title="' . esc_attr( $background ) . '">' . esc_html__( 'Claude', 'pulse-question' ) . '</span>';
		}
	}

	/** The Write with Claude tab. */
	private static function claudePanel(): void {
		?>
		<?php if ( ! Generator::isConfigured() ) : ?>
			<p>
				<?php esc_html_e( 'Add an Anthropic API key in Settings and Claude can write entries for you, on demand or whenever the queue gets short.', 'pulse-question' ); ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Questions::POST_TYPE . '&page=' . SettingsPage::SLUG ) ); ?>"><?php esc_html_e( 'Settings', 'pulse-question' ); ?></a>
			</p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pq-claude-form" onsubmit="this.querySelector('[type=submit]').disabled=true;this.querySelector('.spinner').classList.add('is-active');">
				<input type="hidden" name="action" value="pulse_question_claude" />
				<?php wp_nonce_field( 'pulse_question_claude' ); ?>
				<label><?php esc_html_e( 'How many', 'pulse-question' ); ?>
					<input type="number" name="count" min="1" max="30" class="small-text" value="<?php echo esc_attr( (string) Settings::get( 'claude_batch' ) ); ?>" /></label>
				<label><?php esc_html_e( 'Theme (optional)', 'pulse-question' ); ?>
					<input type="text" name="theme" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. winter, food and family, the future', 'pulse-question' ); ?>" /></label>
				<?php submit_button( __( 'Write entries', 'pulse-question' ), 'secondary', 'submit', false ); ?>
				<span class="spinner" style="float:none"></span>
			</form>
			<p class="description">
				<?php
				echo esc_html(
					Settings::get( 'claude_auto_approve' )
						? __( 'They go straight into the queue (approval is off for Claude\'s entries in Settings). It takes up to a minute or two.', 'pulse-question' )
						: __( 'They wait for your approval first. It takes up to a minute or two.', 'pulse-question' )
				);
				if ( TopUp::enabled() ) {
					echo ' ' . esc_html(
						sprintf(
							/* translators: %s: number of days. */
							__( 'Automatic top-up is on: Claude writes more when fewer than %s days are in hand.', 'pulse-question' ),
							number_format_i18n( (int) Settings::get( 'claude_target_days' ) )
						)
					);
				}
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * What the last action did, in the tab the page came back to. The page scrolls to the tabs, so
	 * at the top of the screen it could be out of sight.
	 *
	 * @param string $tab The tab being printed.
	 */
	private static function notice( string $tab ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ( isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '' ) !== $tab ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg   = isset( $_GET['pulse_question_msg'] ) ? sanitize_key( $_GET['pulse_question_msg'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$count = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		$texts = array(
			/* translators: %s: number of entries. */
			'added'    => sprintf( _n( '%s question added.', '%s questions added.', $count, 'pulse-question' ), number_format_i18n( $count ) ),
			/* translators: %s: number of entries. */
			'approved' => sprintf( _n( '%s question approved.', '%s questions approved.', $count, 'pulse-question' ), number_format_i18n( $count ) ),
			'reordered' => __( 'Queue order saved.', 'pulse-question' ),
			'asked'    => __( 'Today\'s question changed.', 'pulse-question' ),
			'trashed'  => __( 'Question moved to the trash.', 'pulse-question' ),
			'none'     => __( 'Nothing to do.', 'pulse-question' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$skipped = isset( $_GET['s'] ) ? absint( $_GET['s'] ) : 0;
		if ( 'claude' === $msg && 0 === $count ) {
			echo '<div class="notice notice-warning inline is-dismissible"><p>' . esc_html(
				$skipped
					/* translators: %s: number of entries. */
					? sprintf( _n( 'Claude\'s %s entry was a repeat of one you already have, so nothing was added. Try a theme.', 'Claude\'s %s entries were all repeats of ones you already have, so nothing was added. Try a theme.', $skipped, 'pulse-question' ), number_format_i18n( $skipped ) )
					: __( 'Claude didn\'t write any entries this time. Try again, or try a theme.', 'pulse-question' )
			) . '</p></div>';
			return;
		}
		if ( 'claude' === $msg ) {
			$texts['claude'] = ( $skipped
				/* translators: %s: number of entries. */
				? sprintf( _n( '%s repeat was left out.', '%s repeats were left out.', $skipped, 'pulse-question' ), number_format_i18n( $skipped ) ) . ' '
				: '' );
			$texts['claude'] = ( Settings::get( 'claude_auto_approve' )
				/* translators: %s: number of entries. */
				? sprintf( _n( 'Claude wrote %s entry; it\'s in the queue.', 'Claude wrote %s entries; they\'re in the queue.', $count, 'pulse-question' ), number_format_i18n( $count ) )
				/* translators: %s: number of entries. */
				: sprintf( _n( 'Claude wrote %s entry; it\'s waiting for your approval.', 'Claude wrote %s entries; they\'re waiting for your approval.', $count, 'pulse-question' ), number_format_i18n( $count ) ) ) . ' ' . $texts['claude'];
		}
		if ( 'claude_error' === $msg ) {
			$error = (string) get_transient( 'pulse_question_claude_error_' . get_current_user_id() );
			delete_transient( 'pulse_question_claude_error_' . get_current_user_id() );
			echo '<div class="notice notice-error inline is-dismissible"><p>' . esc_html( '' !== $error ? $error : __( 'Writing entries failed.', 'pulse-question' ) ) . '</p></div>';
			return;
		}
		if ( isset( $texts[ $msg ] ) ) {
			echo '<div class="notice notice-success inline is-dismissible"><p>' . esc_html( $texts[ $msg ] ) . '</p></div>';
		}
	}

	public static function handle(): void {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		$id     = isset( $_REQUEST['question'] ) ? absint( $_REQUEST['question'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		if ( ! in_array( $action, self::ACTIONS, true ) || ! current_user_can( Questions::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'pulse-question' ), 403 );
		}
		check_admin_referer( $action . ( $id ? '_' . $id : '' ) );

		$args = array( 'pulse_question_msg' => 'none' );
		$tab  = self::TAB_NEXT;
		switch ( $action ) {
			case 'pulse_question_add':
				$lines  = preg_split( '/\R/', (string) wp_unslash( $_POST['questions'] ?? '' ) ) ?: array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per line in Questions::add().
				$status = Settings::get( 'approve_mine' ) ? 'approved' : 'pending';
				$n      = 0;
				foreach ( $lines as $line ) {
					if ( '' !== trim( $line ) && ! is_wp_error( Questions::add( $line, $status ) ) ) {
						++$n;
					}
				}
				$args = array(
					'pulse_question_msg' => $n ? 'added' : 'none',
					'n'      => $n,
				);
				if ( ! $n ) {
					$tab = self::TAB_ADD;
				} elseif ( 'pending' === $status ) {
					$tab = self::TAB_WAITING;
				}
				break;
			case 'pulse_question_approve':
				$tab  = self::TAB_WAITING;
				$args = array(
					'pulse_question_msg' => Questions::approve( $id ) ? 'approved' : 'none',
					'n'      => 1,
				);
				break;
			case 'pulse_question_approve_all':
				$n = 0;
				foreach ( Questions::waiting() as $wid ) {
					$n += Questions::approve( $wid ) ? 1 : 0;
				}
				$args = array(
					'pulse_question_msg' => 'approved',
					'n'      => $n,
				);
				break;
			case 'pulse_question_reorder':
				Questions::reorder( array_map( 'absint', (array) wp_unslash( $_POST['order'] ?? array() ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint.
				$args = array( 'pulse_question_msg' => 'reordered' );
				break;
			case 'pulse_question_ask_now':
				$tab  = self::TAB_TODAY;
				$args = array( 'pulse_question_msg' => null !== Daily::askNow( $id ) ? 'asked' : 'none' );
				break;
			case 'pulse_question_claude':
				$result = Generator::generate( absint( $_POST['count'] ?? 10 ), sanitize_text_field( wp_unslash( (string) ( $_POST['theme'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast and sanitized.
				if ( is_wp_error( $result ) ) {
					set_transient( 'pulse_question_claude_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
					$args = array( 'pulse_question_msg' => 'claude_error' );
					$tab  = self::TAB_CLAUDE;
				} else {
					$args = array(
						'pulse_question_msg' => 'claude',
						'n'      => count( $result['added'] ),
						's'      => $result['skipped'],
					);
					if ( ! $result['added'] ) {
						$tab = self::TAB_CLAUDE;
					} elseif ( ! Settings::get( 'claude_auto_approve' ) ) {
						$tab = self::TAB_WAITING;
					}
				}
				break;
			case 'pulse_question_trash':
				$tab  = self::TAB_WAITING;
				$args = array( 'pulse_question_msg' => $id && get_post_type( $id ) === Questions::POST_TYPE && wp_trash_post( $id ) ? 'trashed' : 'none' );
				break;
		}
		wp_safe_redirect( self::url( $args + array( 'tab' => $tab ), $tab ) );
		exit;
	}
}
