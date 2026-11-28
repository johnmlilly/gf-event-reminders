<?php
/**
 * Forms > Settings > Event Reminders: overview, "Send due reminders now" and "Dry run".
 */

defined( 'ABSPATH' ) || exit;

class GFER_AddOn extends GFAddOn {

	protected $_version                    = GFER_VERSION;
	protected $_min_gravityforms_version   = '2.7';
	protected $_slug                       = 'gf-event-reminders';
	protected $_path                       = 'gf-event-reminders/gf-event-reminders.php';
	protected $_full_path                  = GFER_FILE;
	protected $_title                      = 'GF Event Reminders';
	protected $_short_title                = 'Event Reminders';
	protected $_capabilities_settings_page = 'gravityforms_edit_settings';

	private const NONCE = 'gfer_tools';

	private static ?GFER_AddOn $_instance = null;

	public static function get_instance(): GFER_AddOn {
		return self::$_instance ??= new self();
	}

	public function get_menu_icon() {
		return 'dashicons-clock';
	}

	/** Fully custom page (no settings to save), so our buttons aren't nested in GF's settings form. */
	public function plugin_settings_page() {
		// GF's own check: honours gravityforms_edit_settings and gform_full_access (what admins usually have).
		if ( ! GFCommon::current_user_can_any( 'gravityforms_edit_settings' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'gf-event-reminders' ) . '</p>';
			return;
		}

		$result = null;
		$mode   = null;
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['gfer_action'] ) ) {
			check_admin_referer( self::NONCE );
			$mode   = 'dry' === $_POST['gfer_action'] ? 'dry' : 'send';
			$result = GFER_Scheduler::run( 'dry' === $mode );
		}
		?>
		<div class="gform-settings-panel">
			<header class="gform-settings-panel__header"><h4 class="gform-settings-panel__title"><?php esc_html_e( 'Event Reminders', 'gf-event-reminders' ); ?></h4></header>
			<div class="gform-settings-panel__content">
				<?php $this->render_status(); ?>
				<p style="margin:16px 0 8px;color:#50575e">
					<?php esc_html_e( 'Reminders send automatically. Use these buttons only if you want to check or send them yourself.', 'gf-event-reminders' ); ?><br>
					<strong><?php esc_html_e( 'Dry run', 'gf-event-reminders' ); ?></strong> — <?php esc_html_e( 'shows who would get a reminder right now. Nothing is sent.', 'gf-event-reminders' ); ?><br>
					<strong><?php esc_html_e( 'Send due reminders now', 'gf-event-reminders' ); ?></strong> — <?php esc_html_e( 'sends any reminders that are due now instead of waiting for the next automatic check. People never get the same reminder twice.', 'gf-event-reminders' ); ?>
				</p>
				<form method="post" style="margin:0 0 16px;display:flex;gap:8px">
					<?php wp_nonce_field( self::NONCE ); ?>
					<button type="submit" name="gfer_action" value="dry" class="button"><?php esc_html_e( 'Dry run', 'gf-event-reminders' ); ?></button>
					<?php // Explicit colours: GF's settings CSS hides WP's .button-primary text until hover. ?>
					<button type="submit" name="gfer_action" value="send" class="button"
						style="background:#2271b1;border-color:#2271b1;color:#fff"
						onclick="return confirm('<?php echo esc_js( __( 'Send all reminders that are due now?', 'gf-event-reminders' ) ); ?>');">
						<?php esc_html_e( 'Send due reminders now', 'gf-event-reminders' ); ?></button>
				</form>
				<?php if ( $result ) { $this->render_result( $result, $mode ); } ?>
				<?php $this->render_overview(); ?>
			</div>
		</div>
		<?php
	}

	private function render_status(): void {
		$next = wp_next_scheduled( GFER_CRON_HOOK );
		$last = get_option( 'gfer_last_run' );
		$fmt  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		echo '<p>';
		echo esc_html__( 'Next automatic check:', 'gf-event-reminders' ) . ' <strong>' . esc_html( $next ? wp_date( $fmt, $next ) : __( 'not scheduled', 'gf-event-reminders' ) ) . '</strong><br>';
		if ( is_array( $last ) ) {
			printf(
				/* translators: 1: datetime, 2: count */
				esc_html__( 'Last run: %1$s — %2$d reminder(s) sent.', 'gf-event-reminders' ),
				esc_html( wp_date( $fmt, (int) $last['time'] ) ),
				(int) $last['sent']
			);
		}
		echo '</p>';
	}

	private function render_result( array $r, string $mode ): void {
		if ( $r['locked'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'A reminder run is already in progress. Try again in a few minutes.', 'gf-event-reminders' ) . '</p></div>';
			return;
		}

		$msg = 'dry' === $mode
			/* translators: %d: count */
			? sprintf( _n( 'Dry run: %d reminder would be sent. Nothing was sent.', 'Dry run: %d reminders would be sent. Nothing was sent.', $r['sent'], 'gf-event-reminders' ), $r['sent'] )
			/* translators: %d: count */
			: sprintf( _n( '%d reminder sent.', '%d reminders sent.', $r['sent'], 'gf-event-reminders' ), $r['sent'] );
		if ( $r['skipped_logic'] ) {
			/* translators: %d: count */
			$msg .= ' ' . sprintf( __( '%d entries skipped by conditional logic.', 'gf-event-reminders' ), $r['skipped_logic'] );
		}
		if ( $r['timed_out'] ) {
			$msg .= ' ' . __( 'Time limit reached; the rest will be handled on the next run.', 'gf-event-reminders' );
		}
		if ( ! $r['due'] ) {
			$msg .= ' ' . __( 'No reminders are due right now.', 'gf-event-reminders' );
		}
		echo '<div class="notice notice-success inline"><p>' . esc_html( $msg ) . '</p></div>';

		if ( 'dry' === $mode && $r['rows'] ) {
			echo '<table class="widefat striped" style="margin:12px 0"><thead><tr>';
			foreach ( array( __( 'Form', 'gf-event-reminders' ), __( 'Notification', 'gf-event-reminders' ), __( 'Event date', 'gf-event-reminders' ), __( 'Entry', 'gf-event-reminders' ), __( 'Recipient', 'gf-event-reminders' ) ) as $h ) {
				echo '<th>' . esc_html( $h ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $r['rows'] as $row ) {
				echo '<tr><td>' . esc_html( $row['form'] ) . '</td><td>' . esc_html( $row['notification'] ) . '</td><td>'
					. esc_html( GFER_Scheduler::format_date( $row['date'] ) ) . '</td><td>#' . (int) $row['entry_id'] . '</td><td>'
					. esc_html( $row['recipients'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/** Read-only list of every scheduled-reminder notification and its upcoming send times. */
	private function render_overview(): void {
		$tz   = wp_timezone();
		$now  = new DateTimeImmutable( 'now', $tz );
		$fmt  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$rows = array();

		foreach ( (array) GFAPI::get_forms( true, false ) as $form ) {
			foreach ( (array) rgar( $form, 'notifications' ) as $n ) {
				if ( ! is_array( $n ) || ! GFER_Schedule::is_scheduled_notification( $n ) ) {
					continue;
				}
				$cfg = GFER_Schedule::get_config( $n );
				foreach ( $cfg['dates'] as $date ) {
					if ( $now >= GFER_Schedule::event_end( $date, $tz ) ) {
						continue;
					}
					$send_at = GFER_Schedule::send_at( $date, $cfg['days_before'], $cfg['send_hour'], $tz );
					$rows[]  = array(
						$form['title'],
						rgar( $n, 'name' ) . ( GFER_Schedule::is_active( $n ) ? '' : ' (' . __( 'inactive', 'gf-event-reminders' ) . ')' ),
						GFER_Scheduler::format_date( $date ),
						$now >= $send_at ? __( 'Due now', 'gf-event-reminders' ) : wp_date( $fmt, $send_at->getTimestamp() ),
					);
				}
			}
		}

		echo '<h3>' . esc_html__( 'Upcoming reminders', 'gf-event-reminders' ) . '</h3>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'None. To add one, edit a form\'s notification and set "Event" to "Scheduled reminder".', 'gf-event-reminders' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Form', 'gf-event-reminders' ) . '</th><th>' . esc_html__( 'Notification', 'gf-event-reminders' ) . '</th><th>' . esc_html__( 'Event date', 'gf-event-reminders' ) . '</th><th>' . esc_html__( 'Sends', 'gf-event-reminders' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . implode( '</td><td>', array_map( 'esc_html', $row ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
