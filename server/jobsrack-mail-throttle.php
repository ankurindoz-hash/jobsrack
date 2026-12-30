// JobsRack: hourly email limit, so the four sites together stay under the host's 500 emails/hour for jobsrack.com.
// - Every email counts toward this site's hourly total.
// - Emails sent by scheduled jobs (WP-Cron: job alerts, recommended jobs, weekly employer mail, newsletters) go out
//   straight away while the site is under its limit (100/hour). Over the limit they wait in a queue and go out in
//   later hours, oldest first. Queued emails older than 3 days are dropped (stale alerts).
// - Emails people trigger themselves (sign-up, password reset, applications, messages) are never held back.
// - Dashboard box "Email sending" shows sent this hour and how many are waiting.

function jr_mq_limit() { return (int) apply_filters( 'jr_mail_hourly_limit', 100 ); }
function jr_mq_key() { return 'jr_mq_count_' . gmdate( 'YmdH' ); }
function jr_mq_count() { return (int) get_transient( jr_mq_key() ); }
function jr_mq_bump() { set_transient( jr_mq_key(), jr_mq_count() + 1, 2 * HOUR_IN_SECONDS ); }
function jr_mq_table() { global $wpdb; return $wpdb->prefix . 'jr_mail_queue'; }

function jr_mq_install() {
	if ( get_option( 'jr_mq_db' ) === '1' ) return;
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . jr_mq_table() . ' (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		created datetime NOT NULL,
		mail longtext NOT NULL,
		PRIMARY KEY  (id)
	) ' . $wpdb->get_charset_collate() . ';' );
	update_option( 'jr_mq_db', '1', true );
}
add_action( 'init', 'jr_mq_install', 1 );

add_filter( 'pre_wp_mail', function ( $short, $atts ) {
	if ( null !== $short ) return $short;
	if ( ! empty( $GLOBALS['jr_mq_flushing'] ) ) { jr_mq_bump(); return null; }
	$bulk = ( defined( 'DOING_CRON' ) && DOING_CRON ) || ! empty( $GLOBALS['jr_mq_force_bulk'] );
	if ( ! $bulk || ! empty( $atts['attachments'] ) || jr_mq_count() < jr_mq_limit() ) { jr_mq_bump(); return null; }
	global $wpdb;
	jr_mq_install();
	$ok = $wpdb->insert( jr_mq_table(), array( 'created' => current_time( 'mysql', true ), 'mail' => wp_json_encode( array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'], 'headers' => $atts['headers'] ) ) ) );
	if ( ! $ok ) { jr_mq_bump(); return null; } // could not queue: send it rather than lose it
	if ( ! wp_next_scheduled( 'jr_mq_flush' ) ) wp_schedule_single_event( time() + 600, 'jr_mq_flush' );
	return true;
}, 10, 2 );

function jr_mq_flush() {
	global $wpdb;
	$t = jr_mq_table();
	$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) ) );
	$room = jr_mq_limit() - jr_mq_count();
	if ( $room > 0 ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, mail FROM $t ORDER BY id ASC LIMIT %d", $room ) );
		$GLOBALS['jr_mq_flushing'] = true;
		foreach ( $rows as $r ) {
			$m = json_decode( $r->mail, true );
			$wpdb->delete( $t, array( 'id' => $r->id ) );
			if ( is_array( $m ) ) wp_mail( $m['to'], $m['subject'], $m['message'], $m['headers'] );
		}
		$GLOBALS['jr_mq_flushing'] = false;
	}
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) > 0 && ! wp_next_scheduled( 'jr_mq_flush' ) ) {
		wp_schedule_single_event( time() + 600, 'jr_mq_flush' );
	}
}
add_action( 'jr_mq_flush', 'jr_mq_flush' );

add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'manage_options' ) ) return;
	wp_add_dashboard_widget( 'jr_mq_box', 'Email sending', function () {
		global $wpdb;
		$waiting = get_option( 'jr_mq_db' ) === '1' ? (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . jr_mq_table() ) : 0;
		echo '<p><strong>' . jr_mq_count() . '</strong> of ' . jr_mq_limit() . ' emails sent this hour &middot; <strong>' . $waiting . '</strong> scheduled emails waiting for the next hour.</p>';
		echo '<p style="color:#646970">The host allows 500 emails an hour for all JobsRack sites together, so each site sends at most ' . jr_mq_limit() . ' an hour. Emails people trigger themselves (sign-ups, password resets, applications) always go straight out.</p>';
	} );
} );

// Self-test for admins: /wp-admin/admin-post.php?action=jr_mq_selftest
// Queues one email to the site admin address with the limit set to 0, then flushes it with the limit restored.
add_action( 'admin_post_jr_mq_selftest', function () {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'no' );
	global $wpdb;
	jr_mq_install();
	$t = jr_mq_table();
	$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
	$zero = function () { return 0; };
	add_filter( 'jr_mail_hourly_limit', $zero );
	$GLOBALS['jr_mq_force_bulk'] = true;
	$r1 = wp_mail( get_option( 'admin_email' ), 'JobsRack email limit self-test', 'This is a test of the JobsRack hourly email limit. You can delete it.' );
	$GLOBALS['jr_mq_force_bulk'] = false;
	$queued = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
	remove_filter( 'jr_mail_hourly_limit', $zero );
	$failed = '';
	$cb = function ( $e ) use ( &$failed ) { $failed = $e->get_error_message(); };
	add_action( 'wp_mail_failed', $cb );
	jr_mq_flush();
	$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
	wp_send_json( array( 'queued_ok' => $r1 && $queued === $before + 1, 'flushed_ok' => $after <= $before && '' === $failed, 'before' => $before, 'queued' => $queued, 'after' => $after, 'send_error' => $failed, 'count_this_hour' => jr_mq_count(), 'limit' => jr_mq_limit() ) );
} );
