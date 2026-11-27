<?php
/**
 * Custom notification event + "Schedule" section on the notification settings screen.
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Notification_Settings {

	public static function init(): void {
		add_filter( 'gform_notification_events', array( __CLASS__, 'register_event' ), 10, 2 );
		add_filter( 'gform_notification_settings_fields', array( __CLASS__, 'add_fields' ), 10, 3 );
		add_filter( 'gform_pre_notification_save', array( __CLASS__, 'normalize_on_save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function register_event( $events, $form = array() ) {
		$events[ GFER_EVENT ] = __( 'Scheduled reminder', 'gf-event-reminders' );
		return $events;
	}

	public static function add_fields( $fields, $notification, $form ) {
		$hours = array();
		for ( $h = 0; $h < 24; $h++ ) {
			$hours[] = array( 'label' => GFER_Schedule::hour_label( $h ), 'value' => (string) $h );
		}

		$tz_name = wp_timezone_string();

		$fields[] = array(
			'title'       => esc_html__( 'Reminder Schedule', 'gf-event-reminders' ),
			'description' => esc_html__( 'This notification is sent to every entry on this form before each event date below (the conditional logic above still applies). Registrants never see these dates.', 'gf-event-reminders' ),
			'dependency'  => array(
				'live'   => true,
				'fields' => array(
					array( 'field' => 'event', 'values' => array( GFER_EVENT ) ),
				),
			),
			'fields'      => array(
				array(
					'name'                => GFER_Schedule::FIELD_DATES,
					'label'               => esc_html__( 'Event dates', 'gf-event-reminders' ),
					'type'                => 'textarea',
					'class'               => 'gfer-dates',
					'description'         => self::dates_description( $notification ),
					'validation_callback' => array( __CLASS__, 'validate_dates' ),
				),
				array(
					'name'                => GFER_Schedule::FIELD_DAYS,
					'label'               => esc_html__( 'Days before', 'gf-event-reminders' ),
					'type'                => 'text',
					'input_type'          => 'number',
					'min'                 => 0,
					'class'               => 'small',
					'default_value'       => (string) GFER_Schedule::DEFAULT_DAYS,
					'description'         => esc_html__( 'How many days before each event date to send. 0 = on the day of the event.', 'gf-event-reminders' ),
					'validation_callback' => array( __CLASS__, 'validate_days' ),
				),
				array(
					'name'          => GFER_Schedule::FIELD_HOUR,
					'label'         => esc_html__( 'Send time', 'gf-event-reminders' ),
					'type'          => 'select',
					'choices'       => $hours,
					'default_value' => (string) GFER_Schedule::DEFAULT_HOUR,
					/* translators: %s: timezone name */
					'description'   => sprintf( esc_html__( 'Site timezone: %s (Settings > General).', 'gf-event-reminders' ), esc_html( $tz_name ) ),
				),
			),
		);

		return $fields;
	}

	/** Is the notification being saved using our event? */
	private static function posted_event_is_ours(): bool {
		return GFER_EVENT === rgpost( '_gform_setting_event' );
	}

	public static function validate_dates( $field, $value ): void {
		if ( ! self::posted_event_is_ours() ) {
			return;
		}
		$parsed = GFER_Schedule::parse_dates( (string) $value );

		if ( $parsed['invalid'] ) {
			/* translators: %s: list of invalid values */
			$field->set_error( sprintf( esc_html__( 'Invalid date(s): %s. Use the format YYYY-MM-DD.', 'gf-event-reminders' ), esc_html( implode( ', ', $parsed['invalid'] ) ) ) );
			return;
		}
		if ( $parsed['duplicates'] ) {
			/* translators: %s: list of duplicate dates */
			$field->set_error( sprintf( esc_html__( 'Duplicate date(s): %s. Each date may only be listed once.', 'gf-event-reminders' ), esc_html( implode( ', ', $parsed['duplicates'] ) ) ) );
			return;
		}
		if ( ! $parsed['valid'] ) {
			$field->set_error( esc_html__( 'Add at least one event date.', 'gf-event-reminders' ) );
		}
	}

	public static function validate_days( $field, $value ): void {
		if ( ! self::posted_event_is_ours() ) {
			return;
		}
		if ( ! preg_match( '/^\d+$/', trim( (string) $value ) ) ) {
			$field->set_error( esc_html__( 'Enter a whole number of 0 or more.', 'gf-event-reminders' ) );
		}
	}

	/**
	 * Field description, including a non-blocking warning for dates already passed.
	 * Uses the posted value when the form is being saved so the warning reflects the new data.
	 */
	private static function dates_description( $notification ): string {
		$raw = isset( $_POST['_gform_setting_' . GFER_Schedule::FIELD_DATES ] ) // phpcs:ignore WordPress.Security.NonceVerification
			? sanitize_textarea_field( wp_unslash( $_POST['_gform_setting_' . GFER_Schedule::FIELD_DATES ] ) ) // phpcs:ignore WordPress.Security.NonceVerification
			: (string) rgar( (array) $notification, GFER_Schedule::FIELD_DATES );

		$html = esc_html__( 'One date per line (YYYY-MM-DD). Use the date pickers to add or remove dates.', 'gf-event-reminders' )
			. '<br>' . esc_html__( 'Merge tags: {event_reminder_date} and {event_reminder_days}.', 'gf-event-reminders' );

		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$past  = array_filter( GFER_Schedule::parse_dates( $raw )['valid'], static fn( $d ) => $d < $today );

		if ( $past ) {
			$html .= '<br><strong style="color:#b32d2e">' . sprintf(
				/* translators: %s: list of dates */
				esc_html__( 'Warning: these dates have already passed and will not be sent: %s', 'gf-event-reminders' ),
				esc_html( implode( ', ', $past ) )
			) . '</strong>';
		}
		return $html;
	}

	/** Store dates sorted, one per line. */
	public static function normalize_on_save( $notification, $form ) {
		if ( GFER_Schedule::is_scheduled_notification( $notification ) ) {
			$parsed = GFER_Schedule::parse_dates( (string) rgar( $notification, GFER_Schedule::FIELD_DATES ) );
			$notification[ GFER_Schedule::FIELD_DATES ] = implode( "\n", $parsed['valid'] );
			$notification[ GFER_Schedule::FIELD_DAYS ]  = (string) max( 0, (int) rgar( $notification, GFER_Schedule::FIELD_DAYS ) );
		}
		return $notification;
	}

	public static function enqueue(): void {
		if ( 'gf_edit_forms' !== rgget( 'page' ) || 'notification' !== rgget( 'subview' ) ) {
			return;
		}
		wp_enqueue_script( 'gfer-dates', GFER_URL . 'assets/js/dates.js', array(), GFER_VERSION, true );
		wp_localize_script( 'gfer-dates', 'gferDates', array(
			'today'  => ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ),
			'add'    => __( 'Add date', 'gf-event-reminders' ),
			'remove' => __( 'Remove', 'gf-event-reminders' ),
			'past'   => __( 'Already passed — will not be sent', 'gf-event-reminders' ),
			'dup'    => __( 'Duplicate', 'gf-event-reminders' ),
		) );
	}
}
