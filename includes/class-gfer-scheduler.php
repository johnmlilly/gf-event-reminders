<?php
/**
 * Finds due reminders and sends them, one notification + one date + one entry at a time.
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Scheduler {

	private const LOCK      = 'gfer_run_lock';
	private const LOCK_TTL  = 15 * MINUTE_IN_SECONDS;
	private const PAGE_SIZE = 100;
	private const MAX_ROWS  = 1000; // Dry-run display cap.

	/** @var array{notification_id: string, date: string}|null Currently-sending reminder (read by merge tags). */
	private static ?array $context = null;

	public static function context(): ?array {
		return self::$context;
	}

	public static function cron_run(): void {
		self::run( false );
	}

	/**
	 * @return array{sent:int, skipped_logic:int, rows:array, locked:bool, timed_out:bool, due:array}
	 */
	public static function run( bool $dry_run = false, ?DateTimeImmutable $now = null ): array {
		$result = array(
			'sent'          => 0,
			'skipped_logic' => 0,
			'rows'          => array(),
			'locked'        => false,
			'timed_out'     => false,
			'due'           => array(),
		);

		if ( ! $dry_run ) {
			if ( get_transient( self::LOCK ) ) {
				$result['locked'] = true;
				return $result;
			}
			set_transient( self::LOCK, time(), self::LOCK_TTL );
		}

		$now      = $now ?? new DateTimeImmutable( 'now', wp_timezone() );
		$deadline = microtime( true ) + (int) apply_filters( 'gfer_time_limit', wp_doing_cron() ? 50 : 25, $dry_run );

		try {
			$forms = GFAPI::get_forms( true, false );
			foreach ( (array) $forms as $form ) {
				foreach ( (array) rgar( $form, 'notifications' ) as $notification ) {
					if ( ! is_array( $notification ) || ! GFER_Schedule::is_scheduled_notification( $notification ) || ! GFER_Schedule::is_active( $notification ) ) {
						continue;
					}
					$cfg = GFER_Schedule::get_config( $notification );
					foreach ( $cfg['dates'] as $date ) {
						if ( ! GFER_Schedule::is_due( $date, $cfg['days_before'], $cfg['send_hour'], $now ) ) {
							continue;
						}
						$result['due'][] = sprintf( '%s / %s / %s', rgar( $form, 'title' ), rgar( $notification, 'name' ), $date );

						self::process( $form, $notification, $date, $dry_run, $now, $deadline, $result );

						if ( $result['timed_out'] ) {
							break 3;
						}
					}
				}
			}
		} finally {
			if ( ! $dry_run ) {
				delete_transient( self::LOCK );
				update_option( 'gfer_last_run', array(
					'time'      => time(),
					'sent'      => $result['sent'],
					'timed_out' => $result['timed_out'],
				), false );
			}
		}

		return $result;
	}

	private static function process( array $form, array $notification, string $date, bool $dry_run, DateTimeImmutable $now, float $deadline, array &$result ): void {
		$tz       = $now->getTimezone();
		$nid      = (string) $notification['id'];
		$meta_key = GFER_Schedule::meta_key( $nid, $date );
		$offset   = 0;

		do {
			$total   = 0;
			$entries = GFAPI::get_entries(
				$form['id'],
				array( 'status' => 'active' ), // Excludes spam and trash.
				array( 'key' => 'id', 'direction' => 'ASC', 'is_numeric' => true ),
				array( 'offset' => $offset, 'page_size' => self::PAGE_SIZE ),
				$total
			);
			if ( is_wp_error( $entries ) || ! $entries ) {
				return;
			}

			foreach ( $entries as $entry ) {
				if ( microtime( true ) > $deadline ) {
					$result['timed_out'] = true; // Remaining entries go out on the next run.
					return;
				}
				if ( ! GFER_Schedule::entry_created_before_end( (string) rgar( $entry, 'date_created' ), $date, $tz ) ) {
					continue;
				}
				if ( gform_get_meta( $entry['id'], $meta_key ) ) {
					continue;
				}
				// Not marked as sent: the entry may be edited to match later and get picked up then.
				if ( ! GFCommon::evaluate_conditional_logic( rgar( $notification, 'conditionalLogic' ), $form, $entry ) ) {
					$result['skipped_logic']++;
					continue;
				}

				if ( $dry_run ) {
					if ( count( $result['rows'] ) < self::MAX_ROWS ) {
						$result['rows'][] = array(
							'form'         => rgar( $form, 'title' ),
							'notification' => rgar( $notification, 'name' ),
							'date'         => $date,
							'entry_id'     => $entry['id'],
							'recipients'   => GFER_Recipients::get( $notification, $form, $entry ),
						);
					}
					$result['sent']++; // "Would send".
					continue;
				}

				self::send( $form, $nid, $entry, $date );
				gform_update_meta( $entry['id'], $meta_key, gmdate( 'Y-m-d H:i:s' ), $form['id'] );
				/* translators: %s: event date */
				$note = sprintf( __( 'Reminder sent for %s', 'gf-event-reminders' ), self::format_date( $date ) ) . ' (' . rgar( $notification, 'name' ) . ')';
				GFAPI::add_note( $entry['id'], 0, __( 'Event Reminders', 'gf-event-reminders' ), $note, 'gf-event-reminders', 'success' );
				$result['sent']++;
			}

			$offset += self::PAGE_SIZE;
		} while ( count( $entries ) === self::PAGE_SIZE );
	}

	/**
	 * Send exactly one notification for one entry.
	 *
	 * GFCommon::send_notifications() takes an explicit list of notification IDs, so only this
	 * notification is sent (unlike GFAPI::send_notifications(), which sends every notification
	 * attached to an event). Conditional logic is already checked above and is checked again
	 * inside GF ($do_conditional_logic = true), and the gform_disable_notification /
	 * gform_notification filters still run as normal.
	 */
	private static function send( array $form, string $nid, array $entry, string $date ): void {
		self::$context = array( 'notification_id' => $nid, 'date' => $date );
		add_filter( 'gform_is_asynchronous_notifications_enabled', '__return_false', 999 );
		try {
			GFCommon::send_notifications( array( $nid ), $form, $entry, true, GFER_EVENT, array( 'gfer_date' => $date ) );
		} finally {
			remove_filter( 'gform_is_asynchronous_notifications_enabled', '__return_false', 999 );
			self::$context = null;
		}
	}

	public static function format_date( string $date ): string {
		$dt = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
		return wp_date( get_option( 'date_format' ), $dt->getTimestamp() );
	}
}
