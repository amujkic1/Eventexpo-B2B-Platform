<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_meeting_request_url( $event_id, $company_id ) { return add_query_arg( array( 'view' => 'request-meeting', 'company' => (int) $company_id ), get_permalink( $event_id ) ); }
function b2b_requested_meeting_form() { return isset( $_GET['view'] ) && 'request-meeting' === $_GET['view']; }
function b2b_meeting_scalar( array $source, $key ) { return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? (string) wp_unslash( $source[ $key ] ) : ''; }
function b2b_meeting_request_page( $event_id ) {
    $receiver = absint( b2b_meeting_scalar( $_GET, 'company' ) ); $user = get_current_user_id();
    if ( ! b2b_can_request_meeting( $user, $event_id, $receiver ) ) { return b2b_render_app( 'shared/message', array( 'message' => __( 'Both companies must be registered for this event to request a meeting.', 'eventexpo' ) ), 'events' ); }
    $input = array( 'type' => '1' === get_post_meta( $event_id, 'meetings_in_person', true ) ? 'in_person' : 'online', 'slot' => '', 'date' => '', 'time' => '09:00', 'message' => '' );
    $error = null;
    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['b2b_send_meeting'] ) ) {
        foreach ( array_keys( $input ) as $key ) { $input[ $key ] = b2b_meeting_scalar( $_POST, $key ); }
        if ( ! wp_verify_nonce( b2b_meeting_scalar( $_POST, 'b2b_meeting_nonce' ), 'b2b_send_meeting_' . $event_id . '_' . $receiver ) ) { $error = b2b_meeting_error( 'confirmation' ); }
        else {
            $date = b2b_parse_meeting_local( $input['date'], $input['time'] );
            $start = 'in_person' === $input['type'] ? (int) $input['slot'] : ( $date ? $date->getTimestamp() : 0 );
            $result = b2b_send_meeting_invitation( $user, $event_id, $receiver, $input['type'], $start, $input['message'] );
            $error = is_wp_error( $result ) ? $result : null;
            if ( ! $error ) { $GLOBALS['b2b_meeting_sent'] = $result; }
        }
    }
    $slots = array(); $sender = b2b_get_user_company_id( $user );
    foreach ( b2b_get_meeting_slots( $event_id ) as $slot ) {
        if ( $slot['start'] <= time() || is_wp_error( b2b_meeting_availability( $event_id, $sender, $receiver, 'in_person', $slot['start'] ) ) ) { continue; }
        $slots[ b2b_meeting_date( 'Y-m-d', $slot['start'] ) ][] = $slot;
    }
    return b2b_render_app( 'meetings/request', array( 'event_id' => $event_id, 'profile' => b2b_get_participant_profile( $receiver ), 'receiver' => $receiver, 'input' => $input, 'error' => $error, 'slots' => $slots,
        'sent' => $GLOBALS['b2b_meeting_sent'] ?? 0 ), 'events' );
}
/** Process form early so a successful POST uses PRG before the theme outputs. */
add_action( 'template_redirect', function () {
    if ( ! is_singular( 'event' ) || ! b2b_requested_meeting_form() ) { return; }
    nocache_headers();
    if ( ! b2b_can_request_meeting( get_current_user_id(), get_queried_object_id(), absint( b2b_meeting_scalar( $_GET, 'company' ) ) ) ) { status_header( 403 ); return; }
    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        $GLOBALS['b2b_meeting_form_html'] = b2b_meeting_request_page( get_queried_object_id() );
        if ( ! empty( $GLOBALS['b2b_meeting_sent'] ) ) { wp_safe_redirect( add_query_arg( 'meeting_result', 'sent', b2b_my_meetings_url( $GLOBALS['b2b_meeting_sent'] ) ), 303 ); exit; }
    }
}, 3 );
function b2b_company_meetings( $user_id, $tab = 'incoming', $page = 1, $meeting_id = 0, $week = '' ) {
    global $wpdb;
    $company = b2b_get_user_company_id( $user_id ); $empty = array( 'items' => array(), 'total' => 0, 'pages' => 0 );
    if ( ! $company || ! b2b_user_is_company( $user_id ) || ! b2b_meetings_ready() ) { return $empty; }
    $table = b2b_meeting_table(); $status = b2b_meeting_status_sql();
    $where = $wpdb->prepare( '(sender_company_id = %d OR receiver_company_id = %d)', $company, $company );
    if ( $meeting_id ) { $where .= $wpdb->prepare( ' AND id = %d', $meeting_id ); }
    elseif ( 'incoming' === $tab ) { $where .= $wpdb->prepare( " AND receiver_company_id = %d AND ($status) = 'pending'", $company ); }
    elseif ( 'sent' === $tab ) { $where .= $wpdb->prepare( " AND sender_company_id = %d AND (($status) = 'pending' OR (($status) IN ('declined','expired') AND COALESCE(responded_at,start_at) >= %s))", $company, b2b_meeting_utc( time() - 30 * DAY_IN_SECONDS ) ); }
    elseif ( 'confirmed' === $tab ) { $where .= " AND ($status) = 'accepted'"; }
    else { $where .= " AND ($status) IN ('completed','cancelled','declined','expired')"; }
    if ( $week && ! $meeting_id ) {
        $start = b2b_parse_meeting_local( $week, '00:00' );
        if ( $start ) { $where .= $wpdb->prepare( ' AND start_at >= %s AND start_at < %s', b2b_meeting_utc( $start->getTimestamp() ), b2b_meeting_utc( $start->modify( '+7 days' )->getTimestamp() ) ); }
    }
    $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where" );
    $order = in_array( $tab, array( 'incoming', 'confirmed' ), true ) ? 'ASC' : 'DESC';
    // Calendar fetches one bounded week; normal lists always page in SQL.
    $limit = $week ? '' : $wpdb->prepare( ' LIMIT 20 OFFSET %d', ( max( 1, (int) $page ) - 1 ) * 20 );
    $items = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY start_at $order, id $order" . $limit );
    foreach ( $items as $item ) { $item->status = b2b_meeting_status( $item ); }
    return array( 'items' => $items, 'total' => $total, 'pages' => (int) ceil( $total / 20 ) );
}
function b2b_my_meetings_page() {
    $user = get_current_user_id();
    if ( ! b2b_get_user_company_id( $user ) || ! b2b_user_is_company( $user ) ) { return b2b_render_app( 'shared/message', array( 'message' => __( 'Log in with a company account to see your meetings.', 'eventexpo' ) ) ); }
    $tab = sanitize_key( b2b_meeting_scalar( $_GET, 'tab' ) );
    if ( ! in_array( $tab, array( 'incoming', 'sent', 'confirmed', 'history' ), true ) ) { $tab = 'incoming'; }
    $id = absint( b2b_meeting_scalar( $_GET, 'meeting' ) ); $page = max( 1, absint( b2b_meeting_scalar( $_GET, 'pg' ) ) );
    $calendar = 'confirmed' === $tab && 'calendar' === b2b_meeting_scalar( $_GET, 'display' ) && ! $id;
    $week = b2b_meeting_scalar( $_GET, 'week' ); $date = b2b_parse_meeting_local( $week, '00:00' );
    $date = $date ?: new DateTimeImmutable( 'today', b2b_meeting_timezone() );
    $date = $date->modify( '-' . ( (int) $date->format( 'N' ) - 1 ) . ' days' ); $week = $date->format( 'Y-m-d' );
    $result = b2b_company_meetings( $user, $tab, $page, $id, $calendar ? $week : '' );
    return b2b_render_app( 'meetings/my-meetings', array_merge( $result, array( 'tab' => $tab, 'page' => $page, 'company' => b2b_get_user_company_id( $user ), 'calendar' => $calendar, 'week' => $date, 'selected_id' => $id ) ), 'meetings' );
}
add_shortcode( 'b2b_my_meetings', 'b2b_my_meetings_page' );
function b2b_handle_meeting_action() {
    $id = absint( b2b_meeting_scalar( $_POST, 'meeting_id' ) ); $action = sanitize_key( b2b_meeting_scalar( $_POST, 'meeting_action' ) );
    $return = b2b_my_meetings_url( $id );
    if ( ! is_user_logged_in() ) { wp_safe_redirect( b2b_event_login_url( $return ) ); exit; }
    $meeting = b2b_get_meeting( $id );
    if ( $meeting && current_user_can( 'manage_options' ) && 'cancel' === $action ) { $return = b2b_admin_event_return_url( $meeting->event_id, 'meetings', $_POST ); }
    if ( ! wp_verify_nonce( b2b_meeting_scalar( $_POST, 'b2b_meeting_nonce' ), 'b2b_meeting_' . $action . '_' . $id ) || '1' !== b2b_meeting_scalar( $_POST, 'confirm' ) ) { $result = b2b_meeting_error( 'confirmation' ); }
    else { $result = b2b_act_on_meeting( get_current_user_id(), $id, $action, b2b_meeting_scalar( $_POST, 'value' ) ); }
    $token = wp_generate_password( 24, false );
    set_transient( 'b2b_meeting_result_' . get_current_user_id() . '_' . $token, array( 'error' => is_wp_error( $result ), 'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Meeting updated.', 'eventexpo' ) ), 5 * MINUTE_IN_SECONDS );
    wp_safe_redirect( add_query_arg( 'meeting_result', $token, $return ), 303 ); exit;
}
add_action( 'admin_post_b2b_meeting_action', 'b2b_handle_meeting_action' );
add_action( 'admin_post_nopriv_b2b_meeting_action', 'b2b_handle_meeting_action' );
function b2b_meeting_result_notice() {
    $token = sanitize_key( b2b_meeting_scalar( $_GET, 'meeting_result' ) );
    if ( 'sent' === $token ) { return '<div class="ee-notice" role="status">' . esc_html__( 'Invitation sent. The time is reserved when the recipient accepts.', 'eventexpo' ) . '</div>'; }
    // Preserve case in random tokens while allowing only alphanumerics.
    $token = preg_replace( '/[^a-zA-Z0-9]/', '', b2b_meeting_scalar( $_GET, 'meeting_result' ) );
    $key = 'b2b_meeting_result_' . get_current_user_id() . '_' . $token; $notice = get_transient( $key ); delete_transient( $key );
    return $notice ? '<div class="ee-notice ' . ( $notice['error'] ? 'ee-notice-error' : '' ) . '" role="' . ( $notice['error'] ? 'alert' : 'status' ) . '">' . esc_html( $notice['message'] ) . '</div>' : '';
}
