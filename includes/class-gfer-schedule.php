<?php
/**
 * Pure schedule helpers (no Gravity Forms dependency, unit-testable).
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Schedule {

	public const FIELD_DATES  = 'gfer_dates';
	public const FIELD_DAYS   = 'gfer_days_before';
	public const FIELD_HOUR   = 'gfer_send_hour';
	public const DEFAULT_DAYS = 1;
	public const DEFAULT_HOUR = 9;

	/**
	 * Parse a newline/comma separated list of Y-m-d dates.
	 *
	 * @return array{valid: string[], invalid: string[], duplicates: string[]}
	 */
	public static function parse_dates( string $raw ): array {
		$valid = $invalid = $duplicates = array();
		$parts = preg_split( '/[\r\n,]+/', $raw ) ?: array();

		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			if ( ! self::is_valid_date( $part ) ) {
				$invalid[] = $part;
				continue;
			}
			if ( in_array( $part, $valid, true ) ) {
				$duplicates[] = $part;
				continue;
			}
			$valid[] = $part;
		}
		sort( $valid );

		return array(
			'valid'      => $valid,
			'invalid'    => $invalid,
			'duplicates' => array_values( array_unique( $duplicates ) ),
		);
	}

	public static function is_valid_date( string $date ): bool {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}
		[ $y, $m, $d ] = array_map( 'intval', explode( '-', $date ) );
		return checkdate( $m, $d, $y );
	}

	public static function is_scheduled_notification( array $notification ): bool {
		return GFER_EVENT === ( $notification['event'] ?? '' );
	}

	public static function is_active( array $notification ): bool {
		// GF treats a missing isActive as active.
		return ! isset( $notification['isActive'] ) || (bool) $notification['isActive'];
	}

	/**
	 * @return array{dates: string[], days_before: int, send_hour: int}
	 */
	public static function get_config( array $notification ): array {
		$dates = self::parse_dates( (string) ( $notification[ self::FIELD_DATES ] ?? '' ) )['valid'];

		$days = $notification[ self::FIELD_DAYS ] ?? self::DEFAULT_DAYS;
		$days = is_numeric( $days ) ? max( 0, (int) $days ) : self::DEFAULT_DAYS;

		$hour = $notification[ self::FIELD_HOUR ] ?? self::DEFAULT_HOUR;
		$hour = is_numeric( $hour ) ? min( 23, max( 0, (int) $hour ) ) : self::DEFAULT_HOUR;

		return array(
			'dates'       => $dates,
			'days_before' => $days,
			'send_hour'   => $hour,
		);
	}

	public static function send_at( string $date, int $days_before, int $hour, DateTimeZone $tz ): DateTimeImmutable {
		return ( new DateTimeImmutable( $date . ' 00:00:00', $tz ) )
			->modify( '-' . $days_before . ' days' )
			->setTime( $hour, 0, 0 );
	}

	/** First moment after the event date (midnight of the following day, site time). */
	public static function event_end( string $date, DateTimeZone $tz ): DateTimeImmutable {
		return ( new DateTimeImmutable( $date . ' 00:00:00', $tz ) )->modify( '+1 day' );
	}

	public static function is_due( string $date, int $days_before, int $hour, DateTimeImmutable $now ): bool {
		$tz = $now->getTimezone();
		return $now >= self::send_at( $date, $days_before, $hour, $tz ) && $now < self::event_end( $date, $tz );
	}

	/** Whole calendar days from "today" (site time) until the event date. */
	public static function days_until( string $date, DateTimeImmutable $now ): int {
		$tz    = $now->getTimezone();
		$today = new DateTimeImmutable( $now->format( 'Y-m-d' ) . ' 00:00:00', $tz );
		$event = new DateTimeImmutable( $date . ' 00:00:00', $tz );
		return (int) $today->diff( $event )->format( '%r%a' );
	}

	/** Entry date_created is stored in UTC. */
	public static function entry_created_before_end( string $date_created_utc, string $date, DateTimeZone $tz ): bool {
		if ( '' === $date_created_utc ) {
			return false;
		}
		$created = new DateTimeImmutable( $date_created_utc, new DateTimeZone( 'UTC' ) );
		return $created < self::event_end( $date, $tz );
	}

	public static function meta_key( $notification_id, string $date ): string {
		return 'gfer_sent_' . $notification_id . '_' . $date;
	}

	public static function hour_label( int $hour ): string {
		$h12 = $hour % 12 ?: 12;
		return sprintf( '%d:00 %s', $h12, $hour < 12 ? 'AM' : 'PM' );
	}
}
