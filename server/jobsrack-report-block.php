// JobsRack: report and block in the app (Apple App Review Guideline 1.2, user-generated content).
// Adds, without changing the other snippets:
//   POST /jobsrack/v1/messages/{key}/report   report a conversation (emails support with the last messages)
//   POST /jobsrack/v1/messages/{key}/block    block or unblock the other person ({"on": true|false})
//   POST /jobsrack/v1/review/{id}/report      report a company review (emails support; hidden after 3 reports)
// Blocking: a blocked person cannot send you messages, and the conversation leaves your Messages list.
// Company reviews in the app gain an "id" so they can be reported.

function jrrb_blocked( $uid ) {
	$l = get_user_meta( (int) $uid, 'jr_blocked', true );
	return is_array( $l ) ? array_map( 'intval', $l ) : array();
}
function jrrb_other( $key, $uid ) {
	if ( ! function_exists( 'jr19_thread_parties' ) ) return 0;
	$p = jr19_thread_parties( $key );
	if ( ! $p ) return 0;
	return (int) $uid === (int) $p[1] ? (int) $p[2] : (int) $p[1];
}
function jrrb_rate( $what, $max ) {
	$k = 'jrrb_' . $what . '_' . get_current_user_id() . '_' . md5( $_SERVER['REMOTE_ADDR'] ?? '' );
	$n = (int) get_transient( $k );
	if ( $n >= $max ) return false;
	set_transient( $k, $n + 1, HOUR_IN_SECONDS );
	return true;
}

add_action( 'rest_api_init', function () {
	$auth = function () { return function_exists( 'jr19_auth' ) ? jr19_auth() : is_user_logged_in(); };

	register_rest_route( 'jobsrack/v1', '/messages/(?P<key>d?\d+-\d+)/report', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => function ( WP_REST_Request $r ) {
		$uid = get_current_user_id();
		$key = (string) $r['key'];
		if ( ! function_exists( 'jr19_can_thread' ) || ! jr19_can_thread( $key, $uid ) ) return new WP_Error( 'jr', 'You cannot report this conversation.', array( 'status' => 403 ) );
		$reason = sanitize_text_field( (string) $r->get_param( 'reason' ) );
		if ( '' === $reason ) return new WP_Error( 'jr', 'Please choose a reason.', array( 'status' => 400 ) );
		if ( ! jrrb_rate( 'msgrep', 10 ) ) return new WP_Error( 'jr', 'Too many reports. Please try again later.', array( 'status' => 429 ) );
		$details = sanitize_textarea_field( (string) $r->get_param( 'details' ) );
		$me      = get_userdata( $uid );
		$other   = get_userdata( jrrb_other( $key, $uid ) );
		$lines   = array();
		foreach ( array_slice( jr19_thread_msgs( $key ), -15 ) as $m ) {
			$a       = get_userdata( (int) $m->post_author );
			$lines[] = '[' . get_post_time( 'Y-m-d H:i', true, $m ) . ' UTC] ' . ( $a ? $a->display_name . ' <' . $a->user_email . '>' : 'user ' . $m->post_author ) . ': ' . mb_substr( $m->post_content, 0, 500 );
		}
		$body = 'A conversation was reported in the JobsRack app (' . home_url() . ")\n\nReported by: " . ( $me ? $me->display_name . ' <' . $me->user_email . '>' : $uid ) . "\nReported person: " . ( $other ? $other->display_name . ' <' . $other->user_email . '> (user ' . $other->ID . ')' : '-' ) . "\nConversation: $key\nReason: $reason\nDetails: " . ( $details ?: '-' ) . "\n\nLast messages:\n" . implode( "\n", $lines ) . "\n\nPlease act within 24 hours (remove content or the user's access if it breaks the rules).\n";
		wp_mail( 'support@jobsrack.com', 'Conversation reported: ' . $reason, $body, $me ? array( 'Reply-To: ' . $me->user_email ) : array() );
		return array( 'ok' => true, 'message' => 'Thank you. Our team will review this conversation within 24 hours.' );
	} ) );

	register_rest_route( 'jobsrack/v1', '/messages/(?P<key>d?\d+-\d+)/block', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => function ( WP_REST_Request $r ) {
		$uid = get_current_user_id();
		$key = (string) $r['key'];
		if ( ! function_exists( 'jr19_can_thread' ) || ! jr19_can_thread( $key, $uid ) ) return new WP_Error( 'jr', 'You cannot change this conversation.', array( 'status' => 403 ) );
		$other = jrrb_other( $key, $uid );
		if ( ! $other || $other === $uid ) return new WP_Error( 'jr', 'Nobody to block here.', array( 'status' => 400 ) );
		$on   = false !== $r->get_param( 'on' ) && 'false' !== (string) $r->get_param( 'on' ) && '0' !== (string) $r->get_param( 'on' );
		$list = array_values( array_diff( jrrb_blocked( $uid ), array( $other ) ) );
		if ( $on ) $list[] = $other;
		update_user_meta( $uid, 'jr_blocked', $list );
		return array( 'ok' => true, 'blocked' => $on, 'message' => $on ? 'Blocked. They can no longer message you.' : 'Unblocked.' );
	} ) );

	register_rest_route( 'jobsrack/v1', '/review/(?P<id>\d+)/report', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( 'jr_review' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) return new WP_Error( 'jr', 'This review is no longer available.', array( 'status' => 404 ) );
		$reason = sanitize_text_field( (string) $r->get_param( 'reason' ) );
		if ( '' === $reason ) return new WP_Error( 'jr', 'Please choose a reason.', array( 'status' => 400 ) );
		if ( ! jrrb_rate( 'revrep', 10 ) ) return new WP_Error( 'jr', 'Too many reports. Please try again later.', array( 'status' => 429 ) );
		$n = (int) get_post_meta( $id, 'jr_reports', true ) + 1;
		update_post_meta( $id, 'jr_reports', $n );
		$hidden = false;
		if ( $n >= 3 ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) ); $hidden = true; }
		$u    = wp_get_current_user();
		$body = 'A company review was reported in the JobsRack app (' . home_url() . ")\n\nReview: " . get_the_title( $id ) . "\n" . mb_substr( wp_strip_all_tags( get_post_field( 'post_content', $id ) ), 0, 800 ) . "\nEdit: " . admin_url( 'post.php?post=' . $id . '&action=edit' ) . "\n\nReason: $reason\nReporter: " . ( $u->ID ? $u->user_email : 'not signed in' ) . "\nReports on this review: $n" . ( $hidden ? "\nThe review has been hidden (set to Pending) until you check it." : '' ) . "\n";
		wp_mail( 'support@jobsrack.com', 'Review reported: ' . get_the_title( $id ), $body, $u->ID ? array( 'Reply-To: ' . $u->user_email ) : array() );
		return array( 'ok' => true, 'message' => 'Thank you. We will review it within 24 hours.' );
	} ) );
} );

// A blocked person cannot send messages to the person who blocked them, and you cannot write to someone you blocked.
add_filter( 'rest_pre_dispatch', function ( $res, $server, $req ) {
	if ( null !== $res || 'POST' !== $req->get_method() ) return $res;
	$route = $req->get_route();
	$uid   = get_current_user_id();
	if ( ! $uid ) return $res;
	$other = 0;
	if ( preg_match( '#^/jobsrack/v1/messages/(d?\d+-\d+)$#', $route, $m ) ) {
		$other = jrrb_other( $m[1], $uid );
	} elseif ( '/jobsrack/v1/messages' === $route ) {
		$other = (int) $req->get_param( 'to' );
	}
	if ( ! $other ) return $res;
	if ( in_array( $other, jrrb_blocked( $uid ), true ) ) return new WP_Error( 'jr', 'You blocked this person. Unblock them to send a message.', array( 'status' => 403 ) );
	if ( in_array( $uid, jrrb_blocked( $other ), true ) ) return new WP_Error( 'jr', 'This person is not accepting messages from you.', array( 'status' => 403 ) );
	return $res;
}, 10, 3 );

// Messages list hides blocked people; a conversation says whether you blocked them; reviews carry their id.
add_filter( 'rest_request_after_callbacks', function ( $res, $handler, $req ) {
	if ( is_wp_error( $res ) || 'GET' !== $req->get_method() ) return $res;
	$route = $req->get_route();
	$uid   = get_current_user_id();
	$data  = $res instanceof WP_REST_Response ? $res->get_data() : $res;
	if ( '/jobsrack/v1/messages' === $route && $uid && is_array( $data ) ) {
		$bl   = jrrb_blocked( $uid );
		$data = array_values( array_filter( $data, function ( $t ) use ( $uid, $bl ) { return ! in_array( jrrb_other( $t['id'] ?? '', $uid ), $bl, true ); } ) );
	} elseif ( preg_match( '#^/jobsrack/v1/messages/(d?\d+-\d+)$#', $route, $m ) && $uid && isset( $data['thread'] ) ) {
		$data['thread']['blocked'] = in_array( jrrb_other( $m[1], $uid ), jrrb_blocked( $uid ), true );
	} elseif ( preg_match( '#^/jobsrack/v1/compan(y|ies)/#', $route ) && isset( $data['review_list'] ) && is_array( $data['review_list'] ) ) {
		$slug = sanitize_title( (string) ( $req['slug'] ?? $req['id'] ?? '' ) );
		$ids  = $slug ? get_posts( array( 'post_type' => 'jr_review', 'post_status' => 'publish', 'posts_per_page' => 50, 'meta_key' => 'jr_co', 'meta_value' => $slug, 'fields' => 'ids' ) ) : array();
		foreach ( $data['review_list'] as $i => $rv ) $data['review_list'][ $i ]['id'] = isset( $ids[ $i ] ) ? (int) $ids[ $i ] : 0;
	}
	if ( $res instanceof WP_REST_Response ) { $res->set_data( $data ); return $res; }
	return $data;
}, 10, 3 );
