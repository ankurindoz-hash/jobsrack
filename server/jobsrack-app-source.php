// JobsRack: tag sign-ups and job applications that come from the mobile app, and show them in wp-admin.
// - Users created from the app get user meta jr_source = 'app' (plus jr_source_os = ios/android when known).
// - Applications sent from the app add the job to user meta jr_app_applied (job id => time).
// - wp-admin: a "Joined via" column and an "App sign-ups" filter on Users, and a Dashboard box
//   "JobsRack app activity" with counts and the latest app sign-ups and applications.
// How an app request is recognised: the app's own header X-JR-App, the form field jr_from_app,
// a signed-in app token (jr_app_token), or the app's network user agent (CFNetwork/okhttp, never a browser).

function jrsrc_is_app() {
	static $r = null;
	if ( null !== $r ) return $r;
	$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
	$r  = ! empty( $_SERVER['HTTP_X_JR_APP'] ) || ! empty( $_POST['jr_from_app'] ) || ! empty( $_POST['jr_app_token'] )
		|| ( '' !== $ua && false === stripos( $ua, 'Mozilla' ) && preg_match( '/CFNetwork|okhttp|Expo|Dalvik|JobsRack/i', $ua ) );
	return (bool) $r;
}
function jrsrc_os() {
	$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
	if ( ! empty( $_POST['jr_from_app'] ) && in_array( $_POST['jr_from_app'], array( 'ios', 'android' ), true ) ) return $_POST['jr_from_app'];
	if ( preg_match( '/CFNetwork|Darwin|iPhone|iOS/i', $ua ) ) return 'ios';
	if ( preg_match( '/okhttp|Dalvik|Android/i', $ua ) ) return 'android';
	return '';
}
function jrsrc_mark_applied( $uid, $job ) {
	$uid = (int) $uid; $job = (int) $job;
	if ( ! $uid || ! $job ) return;
	$list = get_user_meta( $uid, 'jr_app_applied', true );
	$list = is_array( $list ) ? $list : array();
	if ( isset( $list[ $job ] ) ) return;
	$list[ $job ] = time();
	update_user_meta( $uid, 'jr_app_applied', $list );
	$n = (int) get_option( 'jr_app_applied_count', 0 );
	update_option( 'jr_app_applied_count', $n + 1, false );
}

// New users created during an app request (app sign-up, or a guest application from the app).
add_action( 'user_register', function ( $uid ) {
	if ( ! jrsrc_is_app() ) return;
	update_user_meta( $uid, 'jr_source', 'app' );
	if ( $os = jrsrc_os() ) update_user_meta( $uid, 'jr_source_os', $os );
}, 20 );

// Applications: the app's own REST apply, and the theme's apply hook when it fires from the app.
add_action( 'jobhunt_user_job_applied', function ( $post, $uid ) {
	if ( ! jrsrc_is_app() ) return;
	jrsrc_mark_applied( $uid, (int) ( is_array( $post ) ? ( $post['post_id'] ?? 0 ) : 0 ) );
}, 20, 2 );

// Guest applications from the app go through admin-ajax (action jr_guest_apply). After the handler has run,
// find the applicant by email and record the job. Runs on shutdown because the handler ends the request.
add_action( 'wp_ajax_nopriv_jr_guest_apply', 'jrsrc_guest_watch', 1 );
add_action( 'wp_ajax_jr_guest_apply', 'jrsrc_guest_watch', 1 );
function jrsrc_guest_watch() {
	if ( ! jrsrc_is_app() ) return;
	$email = sanitize_email( (string) ( $_POST['email'] ?? '' ) );
	$job   = (int) ( $_POST['post_id'] ?? 0 );
	add_action( 'shutdown', function () use ( $email, $job ) {
		$u = is_user_logged_in() ? wp_get_current_user() : ( $email ? get_user_by( 'email', $email ) : false );
		if ( ! $u || ! $u->ID ) return;
		$applied = (array) get_user_meta( $u->ID, 'cs-jobs-applied', true );
		if ( in_array( (string) $job, array_map( 'strval', $applied ), true ) ) jrsrc_mark_applied( $u->ID, $job );
	}, 1 );
}

/* ---------- wp-admin ---------- */

add_filter( 'manage_users_columns', function ( $c ) { $c['jr_source'] = 'Joined via'; return $c; } );
add_filter( 'manage_users_custom_column', function ( $v, $col, $uid ) {
	if ( 'jr_source' !== $col ) return $v;
	$app = get_user_meta( $uid, 'jr_source', true ) === 'app' || get_user_meta( $uid, 'jr_app_signup', true );
	if ( ! $app ) return 'Website';
	$os  = get_user_meta( $uid, 'jr_source_os', true );
	$list = get_user_meta( $uid, 'jr_app_applied', true );
	$n   = is_array( $list ) ? count( $list ) : 0;
	return '<strong>App</strong>' . ( $os ? ' (' . ( 'ios' === $os ? 'iPhone' : 'Android' ) . ')' : '' ) . ( $n ? '<br>' . $n . ' app application' . ( 1 === $n ? '' : 's' ) : '' );
}, 10, 3 );

add_filter( 'views_users', function ( $views ) {
	$n = count( get_users( array( 'fields' => 'ID', 'meta_query' => array( 'relation' => 'OR', array( 'key' => 'jr_source', 'value' => 'app' ), array( 'key' => 'jr_app_signup', 'compare' => 'EXISTS' ) ) ) ) );
	$cur = isset( $_GET['jr_src'] ) && 'app' === $_GET['jr_src'] ? ' class="current"' : '';
	$views['jr_app'] = '<a href="' . esc_url( admin_url( 'users.php?jr_src=app' ) ) . '"' . $cur . '>App sign-ups <span class="count">(' . $n . ')</span></a>';
	return $views;
} );
add_action( 'pre_get_users', function ( $q ) {
	if ( ! is_admin() || ! isset( $_GET['jr_src'] ) || 'app' !== $_GET['jr_src'] ) return;
	$q->set( 'meta_query', array( 'relation' => 'OR', array( 'key' => 'jr_source', 'value' => 'app' ), array( 'key' => 'jr_app_signup', 'compare' => 'EXISTS' ) ) );
} );

add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'list_users' ) ) return;
	wp_add_dashboard_widget( 'jr_app_activity', 'JobsRack app activity', function () {
		$users = get_users( array( 'number' => 200, 'orderby' => 'registered', 'order' => 'DESC', 'meta_query' => array( 'relation' => 'OR', array( 'key' => 'jr_source', 'value' => 'app' ), array( 'key' => 'jr_app_signup', 'compare' => 'EXISTS' ) ) ) );
		$month = 0; foreach ( $users as $u ) if ( strtotime( $u->user_registered ) > time() - 30 * DAY_IN_SECONDS ) $month++;
		$apps = get_users( array( 'number' => 200, 'meta_key' => 'jr_app_applied', 'meta_compare' => 'EXISTS' ) );
		$rows = array();
		foreach ( $apps as $u ) foreach ( ( is_array( $l = get_user_meta( $u->ID, 'jr_app_applied', true ) ) ? $l : array() ) as $job => $t ) $rows[] = array( $t, $u, (int) $job );
		usort( $rows, function ( $a, $b ) { return $b[0] <=> $a[0]; } );
		echo '<p><strong>' . count( $users ) . '</strong> app sign-ups (' . $month . ' in the last 30 days) &middot; <strong>' . count( $rows ) . '</strong> applications sent from the app. <a href="' . esc_url( admin_url( 'users.php?jr_src=app' ) ) . '">See all app sign-ups</a></p>';
		echo '<h4 style="margin:12px 0 4px">Latest app sign-ups</h4><ul style="margin:0">';
		foreach ( array_slice( $users, 0, 8 ) as $u ) echo '<li>' . esc_html( $u->display_name ) . ' &lt;' . esc_html( $u->user_email ) . '&gt; &middot; ' . esc_html( human_time_diff( strtotime( $u->user_registered ) ) ) . ' ago</li>';
		if ( ! $users ) echo '<li>None yet.</li>';
		echo '</ul><h4 style="margin:12px 0 4px">Latest applications from the app</h4><ul style="margin:0">';
		foreach ( array_slice( $rows, 0, 8 ) as $r ) echo '<li>' . esc_html( $r[1]->display_name ) . ' &rarr; ' . esc_html( get_the_title( $r[2] ) ?: ( 'Job #' . $r[2] ) ) . ' &middot; ' . esc_html( human_time_diff( $r[0] ) ) . ' ago</li>';
		if ( ! $rows ) echo '<li>None recorded yet (tracking started ' . esc_html( gmdate( 'M j, Y' ) ) . ').</li>';
		echo '</ul>';
	} );
} );
