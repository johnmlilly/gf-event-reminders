<?php
/**
 * Dismissible notice recommending a real server cron when WP-Cron runs on page loads.
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Admin_Notice {

	private const USER_META = 'gfer_dismissed_cron_notice';
	private const ACTION    = 'gfer_dismiss_cron_notice';

	public static function init(): void {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'dismiss' ) );
	}

	public static function render(): void {
		if ( ( defined( 'DISABLE_WP_CRON' ) && true === DISABLE_WP_CRON )
			|| ! GFCommon::current_user_can_any( 'gravityforms_edit_settings' )
			|| get_user_meta( get_current_user_id(), self::USER_META, true ) ) {
			return;
		}
		$nonce = wp_create_nonce( self::ACTION );
		?>
		<div class="notice notice-warning is-dismissible" id="gfer-cron-notice">
			<p><strong><?php esc_html_e( 'GF Event Reminders:', 'gf-event-reminders' ); ?></strong>
			<?php esc_html_e( 'WordPress is running scheduled tasks only when someone visits the site, so reminders can be sent late on low-traffic sites. For on-time reminders, ask your host to set up a real server cron job and add define( \'DISABLE_WP_CRON\', true ); to wp-config.php. Example cron (every 5 minutes):', 'gf-event-reminders' ); ?></p>
			<p><code>*/5 * * * * wget -q -O - <?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?> &gt;/dev/null 2&gt;&amp;1</code></p>
		</div>
		<script>
		( function () {
			var n = document.getElementById( 'gfer-cron-notice' );
			if ( ! n ) { return; }
			n.addEventListener( 'click', function ( e ) {
				if ( ! e.target.classList.contains( 'notice-dismiss' ) ) { return; }
				var body = new FormData();
				body.append( 'action', <?php echo wp_json_encode( self::ACTION ); ?> );
				body.append( '_ajax_nonce', <?php echo wp_json_encode( $nonce ); ?> );
				fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: body, credentials: 'same-origin' } );
			} );
		} )();
		</script>
		<?php
	}

	public static function dismiss(): void {
		check_ajax_referer( self::ACTION );
		if ( ! GFCommon::current_user_can_any( 'gravityforms_edit_settings' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::USER_META, 1 );
		wp_send_json_success();
	}
}
