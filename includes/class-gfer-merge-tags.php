<?php
/**
 * {event_reminder_date} and {event_reminder_days}.
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Merge_Tags {

	private const TAG_DATE = '{event_reminder_date}';
	private const TAG_DAYS = '{event_reminder_days}';

	public static function init(): void {
		add_filter( 'gform_custom_merge_tags', array( __CLASS__, 'register' ), 10, 4 );
		add_filter( 'gform_replace_merge_tags', array( __CLASS__, 'replace' ), 10, 3 );
		// Runs before GF replaces merge tags in a notification; also covers manual "Resend".
		add_filter( 'gform_notification', array( __CLASS__, 'filter_notification' ), 5, 3 );
	}

	public static function register( $merge_tags, $form_id = 0, $fields = array(), $element_id = '' ) {
		$merge_tags[] = array( 'label' => __( 'Event reminder date', 'gf-event-reminders' ), 'tag' => self::TAG_DATE );
		$merge_tags[] = array( 'label' => __( 'Days until event', 'gf-event-reminders' ), 'tag' => self::TAG_DAYS );
		return $merge_tags;
	}

	/** Generic replacement while the scheduler is sending. */
	public static function replace( $text, $form = null, $entry = null ) {
		if ( ! is_string( $text ) || ! str_contains( $text, '{event_reminder_' ) ) {
			return $text;
		}
		$ctx = GFER_Scheduler::context();
		return self::apply( $text, $ctx['date'] ?? null );
	}

	/**
	 * Resolve the tags inside the notification itself. While the scheduler is sending we use its
	 * date; otherwise (e.g. admin clicks "Resend notifications" on an entry) we use the
	 * notification's next upcoming date.
	 */
	public static function filter_notification( $notification, $form, $entry ) {
		if ( ! is_array( $notification ) || ! GFER_Schedule::is_scheduled_notification( $notification ) ) {
			return $notification;
		}
		$ctx  = GFER_Scheduler::context();
		$date = ( $ctx && (string) $ctx['notification_id'] === (string) rgar( $notification, 'id' ) )
			? $ctx['date']
			: self::next_date( $notification );

		foreach ( $notification as $key => $value ) {
			if ( is_string( $value ) && str_contains( $value, '{event_reminder_' ) ) {
				$notification[ $key ] = self::apply( $value, $date );
			}
		}
		return $notification;
	}

	private static function apply( string $text, ?string $date ): string {
		$date_str = $date ? GFER_Scheduler::format_date( $date ) : '';
		$days_str = $date ? (string) GFER_Schedule::days_until( $date, new DateTimeImmutable( 'now', wp_timezone() ) ) : '';
		return str_replace( array( self::TAG_DATE, self::TAG_DAYS ), array( $date_str, $days_str ), $text );
	}

	private static function next_date( array $notification ): ?string {
		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		foreach ( GFER_Schedule::get_config( $notification )['dates'] as $d ) {
			if ( $d >= $today ) {
				return $d;
			}
		}
		return null;
	}
}
