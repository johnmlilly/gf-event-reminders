<?php
/**
 * Entry detail sidebar box: each scheduled reminder date and its status.
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Entry_Sidebar {

	public static function init(): void {
		add_action( 'gform_entry_detail_sidebar_middle', array( __CLASS__, 'render' ), 10, 2 );
	}

	public static function render( $form, $entry ): void {
		$notifications = array_filter(
			(array) rgar( $form, 'notifications' ),
			static fn( $n ) => is_array( $n ) && GFER_Schedule::is_scheduled_notification( $n )
		);
		if ( ! $notifications ) {
			return;
		}

		$now = new DateTimeImmutable( 'now', wp_timezone() );
		$tz  = $now->getTimezone();
		$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<div class="postbox">
			<h3 class="hndle"><span><?php esc_html_e( 'Event Reminders', 'gf-event-reminders' ); ?></span></h3>
			<div class="inside">
			<?php foreach ( $notifications as $n ) :
				$cfg   = GFER_Schedule::get_config( $n );
				$logic = GFCommon::evaluate_conditional_logic( rgar( $n, 'conditionalLogic' ), $form, $entry );
				?>
				<p><strong><?php echo esc_html( rgar( $n, 'name' ) ); ?></strong>
				<?php if ( ! GFER_Schedule::is_active( $n ) ) : ?>
					<em>(<?php esc_html_e( 'inactive', 'gf-event-reminders' ); ?>)</em>
				<?php endif; ?></p>
				<?php if ( ! $cfg['dates'] ) : ?>
					<p><em><?php esc_html_e( 'No dates set.', 'gf-event-reminders' ); ?></em></p>
				<?php else : ?>
				<ul style="margin-top:0">
				<?php foreach ( $cfg['dates'] as $date ) :
					$sent = gform_get_meta( $entry['id'], GFER_Schedule::meta_key( $n['id'], $date ) );
					if ( $sent ) {
						/* translators: %s: datetime */
						$status = sprintf( __( 'Sent %s', 'gf-event-reminders' ), wp_date( $fmt, strtotime( $sent . ' UTC' ) ) );
						$color  = '#008a20';
					} elseif ( ! GFER_Schedule::entry_created_before_end( (string) rgar( $entry, 'date_created' ), $date, $tz ) ) {
						$status = __( 'Not applicable (registered after event)', 'gf-event-reminders' );
						$color  = '#787c82';
					} elseif ( $now >= GFER_Schedule::event_end( $date, $tz ) ) {
						$status = __( 'Not sent (event passed)', 'gf-event-reminders' );
						$color  = '#b32d2e';
					} elseif ( ! $logic ) {
						$status = __( 'Not sent (conditional logic not met)', 'gf-event-reminders' );
						$color  = '#996800';
					} else {
						$send_at = GFER_Schedule::send_at( $date, $cfg['days_before'], $cfg['send_hour'], $tz );
						$status  = $now >= $send_at
							? __( 'Due — sends on next run', 'gf-event-reminders' )
							/* translators: %s: datetime */
							: sprintf( __( 'Scheduled for %s', 'gf-event-reminders' ), wp_date( $fmt, $send_at->getTimestamp() ) );
						$color   = '#2271b1';
					}
					?>
					<li><?php echo esc_html( GFER_Scheduler::format_date( $date ) ); ?>:
						<span style="color:<?php echo esc_attr( $color ); ?>"><?php echo esc_html( $status ); ?></span></li>
				<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
