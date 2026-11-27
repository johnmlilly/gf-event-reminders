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

		$fields[] = array(
			'title'       => esc_html__( 'Reminder schedule', 'gf-event-reminders' ),
			'description' => esc_html__( 'Everyone who filled out this form will get this email before each date you add below.', 'gf-event-reminders' ),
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
					'placeholder'         => '2026-12-31',
					'description'         => self::dates_description( $notification ),
					'validation_callback' => array( __CLASS__, 'validate_dates' ),
				),
				array(
					'name'                => GFER_Schedule::FIELD_DAYS,
					'label'               => esc_html__( 'How many days before?', 'gf-event-reminders' ),
					'type'                => 'text',
					'input_type'          => 'number',
					'min'                 => 0,
					'class'               => 'small',
					'default_value'       => (string) GFER_Schedule::DEFAULT_DAYS,
					'description'         => esc_html__( 'Enter 0 to send it on the day of the event.', 'gf-event-reminders' ),
					'validation_callback' => array( __CLASS__, 'validate_days' ),
				),
				array(
					'name'          => GFER_Schedule::FIELD_HOUR,
					'label'         => esc_html__( 'What time?', 'gf-event-reminders' ),
					'type'          => 'select',
					'choices'       => $hours,
					'default_value' => (string) GFER_Schedule::DEFAULT_HOUR,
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
			$field->set_error( sprintf( esc_html__( 'These dates could not be read: %s. Please pick them again with the date picker.', 'gf-event-reminders' ), esc_html( implode( ', ', $parsed['invalid'] ) ) ) );
			return;
		}
		if ( $parsed['duplicates'] ) {
			/* translators: %s: list of duplicate dates */
			$field->set_error( sprintf( esc_html__( 'This date is listed more than once: %s. Please remove the extra one.', 'gf-event-reminders' ), esc_html( implode( ', ', $parsed['duplicates'] ) ) ) );
			return;
		}
		if ( ! $parsed['valid'] ) {
			$field->set_error( esc_html__( 'Please add at least one date.', 'gf-event-reminders' ) );
		}
	}

	public static function validate_days( $field, $value ): void {
		if ( ! self::posted_event_is_ours() ) {
			return;
		}
		if ( ! preg_match( '/^\d+$/', trim( (string) $value ) ) ) {
			$field->set_error( esc_html__( 'Please enter a whole number, like 1 or 7.', 'gf-event-reminders' ) );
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

		$html = esc_html__( 'The dates of your event. Add as many as you need.', 'gf-event-reminders' );

		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$past  = array_filter( GFER_Schedule::parse_dates( $raw )['valid'], static fn( $d ) => $d < $today );

		if ( $past ) {
			$html .= '<br><strong style="color:#b32d2e">' . sprintf(
				/* translators: %s: list of dates */
				esc_html__( 'These dates have already passed, so no reminder will be sent for them: %s', 'gf-event-reminders' ),
				esc_html( implode( ', ', array_map( array( 'GFER_Scheduler', 'format_date' ), $past ) ) )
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
			'add'       => __( 'Add a date', 'gf-event-reminders' ),
			'remove'    => __( 'Remove', 'gf-event-reminders' ),
			'empty'     => __( 'No dates yet.', 'gf-event-reminders' ),
			'pick'      => __( 'Pick a date', 'gf-event-reminders' ),
			/* translators: %s: date and time */
			'sends'     => __( 'Reminder sends %s', 'gf-event-reminders' ),
			'past'      => __( 'This date has passed, so no reminder will be sent', 'gf-event-reminders' ),
			'dup'       => __( 'This date is already in the list', 'gf-event-reminders' ),
			'dateLabel' => __( 'Event date', 'gf-event-reminders' ),
		) );
	}
}
