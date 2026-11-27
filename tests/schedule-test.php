<?php
/**
 * Standalone tests for the schedule math. Run: php tests/schedule-test.php
 */

define( 'ABSPATH', __DIR__ );
const GFER_EVENT = 'gfer_scheduled';
require __DIR__ . '/../includes/class-gfer-schedule.php';

$fail = 0;
function check( string $name, $actual, $expected ): void {
	global $fail;
	if ( $actual === $expected ) {
		echo "ok   $name\n";
	} else {
		$fail++;
		echo "FAIL $name: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n";
	}
}

$tz = new DateTimeZone( 'America/New_York' );
$at = static fn( string $s ) => new DateTimeImmutable( $s, $tz );

// Parsing.
$p = GFER_Schedule::parse_dates( "2026-12-10\n2026-12-01\r\n\n2026-02-30\n2026-12-10\nfoo" );
check( 'valid sorted', $p['valid'], array( '2026-12-01', '2026-12-10' ) );
check( 'invalid', $p['invalid'], array( '2026-02-30', 'foo' ) );
check( 'duplicates', $p['duplicates'], array( '2026-12-10' ) );

// Config defaults / clamping.
$c = GFER_Schedule::get_config( array( 'gfer_dates' => '2026-12-10', 'gfer_days_before' => '-3', 'gfer_send_hour' => '99' ) );
check( 'days clamp', $c['days_before'], 0 );
check( 'hour clamp', $c['send_hour'], 23 );
$c = GFER_Schedule::get_config( array() );
check( 'default days', $c['days_before'], 1 );
check( 'default hour', $c['send_hour'], 9 );

// Due window: event 2026-12-10, 2 days before at 9:00 -> 2026-12-08 09:00 until 2026-12-11 00:00.
check( 'before send_at', GFER_Schedule::is_due( '2026-12-10', 2, 9, $at( '2026-12-08 08:59:59' ) ), false );
check( 'at send_at', GFER_Schedule::is_due( '2026-12-10', 2, 9, $at( '2026-12-08 09:00:00' ) ), true );
check( 'event day late', GFER_Schedule::is_due( '2026-12-10', 2, 9, $at( '2026-12-10 23:59:59' ) ), true );
check( 'after event', GFER_Schedule::is_due( '2026-12-10', 2, 9, $at( '2026-12-11 00:00:00' ) ), false );
check( 'days 0', GFER_Schedule::is_due( '2026-12-10', 0, 9, $at( '2026-12-10 09:30' ) ), true );
// DST: 2026-11-01 is fall-back day in New York.
check( 'dst send_at', GFER_Schedule::send_at( '2026-11-02', 1, 9, $tz )->format( 'Y-m-d H:i T' ), '2026-11-01 09:00 EST' );

// Days until.
check( 'days_until 2', GFER_Schedule::days_until( '2026-12-10', $at( '2026-12-08 23:00' ) ), 2 );
check( 'days_until 0', GFER_Schedule::days_until( '2026-12-10', $at( '2026-12-10 01:00' ) ), 0 );

// Entry created (UTC) vs end of event (site tz). 2026-12-11 04:59:59 UTC = 23:59:59 EST on the 10th.
check( 'created just before end', GFER_Schedule::entry_created_before_end( '2026-12-11 04:59:59', '2026-12-10', $tz ), true );
check( 'created at end', GFER_Schedule::entry_created_before_end( '2026-12-11 05:00:00', '2026-12-10', $tz ), false );

check( 'meta key', GFER_Schedule::meta_key( '5f1a', '2026-12-10' ), 'gfer_sent_5f1a_2026-12-10' );
check( 'hour label 0', GFER_Schedule::hour_label( 0 ), '12:00 AM' );
check( 'hour label 13', GFER_Schedule::hour_label( 13 ), '1:00 PM' );

echo $fail ? "\n$fail failure(s)\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
