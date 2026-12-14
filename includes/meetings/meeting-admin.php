<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Admin query is authorized here as well as in its page/export handlers. */
function b2b_admin_meetings( $user_id, $event_id, array $filters = array(), $page = 1, $export = false ) {
    global $wpdb;
    $empty = array( 'items' => array(), 'counts' => array_fill_keys( array_keys( b2b_meeting_status_labels() ), 0 ), 'total' => 0, 'pages' => 0 );
    if ( ! b2b_user_can_manage_event( $user_id, $event_id ) || ! b2b_meetings_ready() ) { return $empty; }
    $table = b2b_meeting_table(); $status = b2b_meeting_status_sql();
    $where = $wpdb->prepare( 'event_id = %d', $event_id );
    foreach ( $wpdb->get_results( "SELECT ($status) AS effective_status, COUNT(*) AS total FROM $table WHERE $where GROUP BY effective_status" ) as $count ) { $empty['counts'][ $count->effective_status ] = (int) $count->total; }
    if ( isset( b2b_meeting_status_labels()[ $filters['status'] ?? '' ] ) ) { $where .= $wpdb->prepare( " AND ($status) = %s", $filters['status'] ); }
    if ( in_array( $filters['type'] ?? '', array( 'in_person', 'online' ), true ) ) { $where .= $wpdb->prepare( ' AND type = %s', $filters['type'] ); }
    if ( ! empty( $filters['company'] ) ) { $where .= $wpdb->prepare( ' AND (sender_company_id = %d OR receiver_company_id = %d)', $filters['company'], $filters['company'] ); }
    $empty['total'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where" );
    $limit = $export ? '' : $wpdb->prepare( ' LIMIT 20 OFFSET %d', ( max( 1, (int) $page ) - 1 ) * 20 );
    $empty['items'] = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY start_at ASC, id ASC" . $limit );
    $empty['pages'] = (int) ceil( $empty['total'] / 20 );
    return $empty;
}
function b2b_meeting_admin_filters( array $source ) {
    return array( 'status' => sanitize_key( b2b_meeting_scalar( $source, 'meeting_status' ) ), 'type' => sanitize_key( b2b_meeting_scalar( $source, 'meeting_type' ) ), 'company' => absint( b2b_meeting_scalar( $source, 'meeting_company' ) ) );
}
function b2b_admin_meetings_section( $event_id ) {
    if ( ! current_user_can( 'manage_options' ) ) { return ''; }
    $filters = b2b_meeting_admin_filters( $_GET ); $page = max( 1, absint( b2b_meeting_scalar( $_GET, 'meeting_page' ) ) );
    $result = b2b_admin_meetings( get_current_user_id(), $event_id, $filters, $page );
    return b2b_render_template( 'meetings/admin-list', array_merge( $result, compact( 'event_id', 'filters', 'page' ) ) );
}
function b2b_meeting_export_url( $event_id, array $filters ) {
    return wp_nonce_url( add_query_arg( array( 'action' => 'b2b_export_meetings', 'event_id' => $event_id, 'meeting_status' => $filters['status'], 'meeting_type' => $filters['type'], 'meeting_company' => $filters['company'] ), admin_url( 'admin-post.php' ) ), 'b2b_export_meetings_' . $event_id );
}
function b2b_handle_export_meetings() {
    $event_id = absint( b2b_meeting_scalar( $_GET, 'event_id' ) );
    if ( ! b2b_user_can_manage_event( get_current_user_id(), $event_id ) || ! wp_verify_nonce( b2b_meeting_scalar( $_GET, '_wpnonce' ), 'b2b_export_meetings_' . $event_id ) ) { wp_die( esc_html__( 'You are not allowed to export these meetings.', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $result = b2b_admin_meetings( get_current_user_id(), $event_id, b2b_meeting_admin_filters( $_GET ), 1, true );
    nocache_headers(); header( 'Content-Type: text/csv; charset=UTF-8' ); header( 'Content-Disposition: attachment; filename="event-' . $event_id . '-meetings.csv"' ); header( 'X-Content-Type-Options: nosniff' );
    $out = fopen( 'php://output', 'w' ); fwrite( $out, "\xEF\xBB\xBF" );
    fputcsv( $out, array( __( 'Meeting ID', 'eventexpo' ), __( 'Event', 'eventexpo' ), __( 'Sender', 'eventexpo' ), __( 'Recipient', 'eventexpo' ), __( 'Type', 'eventexpo' ), __( 'Start (Europe/Sarajevo)', 'eventexpo' ), __( 'End (Europe/Sarajevo)', 'eventexpo' ), __( 'Status', 'eventexpo' ), __( 'Place or link', 'eventexpo' ), __( 'Message', 'eventexpo' ), __( 'Cancellation reason', 'eventexpo' ) ), ',', '"', '' );
    foreach ( $result['items'] as $m ) {
        fputcsv( $out, array_map( 'b2b_csv_cell', array( $m->id, b2b_notification_event_title( $m->event_id ), b2b_notification_event_title( $m->sender_company_id ), b2b_notification_event_title( $m->receiver_company_id ), $m->type,
            b2b_meeting_date( 'Y-m-d H:i T', b2b_meeting_timestamp( $m->start_at ) ), b2b_meeting_date( 'Y-m-d H:i T', b2b_meeting_timestamp( $m->end_at ) ), b2b_meeting_status( $m ),
            'online' === $m->type ? $m->link : get_post_meta( $event_id, 'location', true ), $m->message, $m->cancellation_reason ) ), ',', '"', '' );
    }
    fclose( $out ); exit;
}
add_action( 'admin_post_b2b_export_meetings', 'b2b_handle_export_meetings' );
// Explicitly deny guests rather than redirecting an export to a login response.
add_action( 'admin_post_nopriv_b2b_export_meetings', 'b2b_handle_export_meetings' );
function b2b_render_meeting_settings( $event_id, $details, $errors ) { return b2b_render_template( 'meetings/admin-settings', compact( 'event_id', 'details', 'errors' ) ); }
add_action( 'admin_enqueue_scripts', function () {
    $screen = get_current_screen();
    if ( $screen && 'event' === $screen->post_type && 'post' === $screen->base ) {
        wp_enqueue_script( 'b2b-meeting-intervals', b2b_asset_url( 'js/meeting-intervals.js' ), array(), filemtime( dirname( __DIR__, 2 ) . '/assets/js/meeting-intervals.js' ), true );
    }
} );
/** Preview uses the same UTC slot generator as invitation validation, including DST. */
add_action( 'wp_ajax_b2b_meeting_preview', function () {
    $event = absint( b2b_meeting_scalar( $_POST, 'event_id' ) );
    if ( ! b2b_user_can_manage_event( get_current_user_id(), $event ) || ! wp_verify_nonce( b2b_meeting_scalar( $_POST, 'nonce' ), 'b2b_meeting_preview_' . $event ) ) { wp_send_json_error( null, 403 ); }
    $details = b2b_read_event_details_input( $_POST );
    $errors = b2b_validate_meeting_settings( $details ); $previews = array();
    foreach ( $details['meeting_intervals'] as $i => $row ) {
        if ( isset( $errors[ 'meeting_interval_' . $i ] ) ) { $previews[] = array( 'error' => true, 'text' => $errors[ 'meeting_interval_' . $i ] ); continue; }
        $start = b2b_parse_meeting_local( $row['date'], $row['start'] ); $end = b2b_parse_meeting_local( $row['date'], $row['end'] );
        if ( ! $start || ! $end ) { $previews[] = array( 'error' => true, 'text' => __( 'Enter valid interval times.', 'eventexpo' ) ); continue; }
        $slots = b2b_generate_meeting_slots( array( (object) array( 'start_at' => b2b_meeting_utc( $start->getTimestamp() ), 'end_at' => b2b_meeting_utc( $end->getTimestamp() ) ) ) );
        $labels = array_map( static function ( $slot ) { return b2b_meeting_date( 'H:i T', $slot['start'] ) . '–' . b2b_meeting_date( 'H:i T', $slot['end'] ); }, $slots );
        $unused = ( $end->getTimestamp() - $start->getTimestamp() ) % 1800;
        $previews[] = array( 'error' => false, 'text' => implode( ', ', $labels ) . ( $unused ? ' · ' . sprintf( __( 'Last %d minutes unused.', 'eventexpo' ), $unused / 60 ) : '' ) );
    }
    wp_send_json_success( array( 'previews' => $previews, 'outside' => sprintf( __( '%d confirmed meetings fall outside the proposed times. Existing meetings are kept; review and cancel them in the event workspace if needed.', 'eventexpo' ), b2b_meetings_outside_settings( $event, $details ) ) ) );
} );
