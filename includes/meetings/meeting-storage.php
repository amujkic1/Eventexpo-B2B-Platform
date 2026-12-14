<?php
/** UTC storage and ordered advisory locks shared by all meeting writers. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const B2B_MEETING_SCHEMA = 1;
function b2b_meeting_table() { global $wpdb; return $wpdb->prefix . 'b2b_meetings'; }
function b2b_interval_table() { global $wpdb; return $wpdb->prefix . 'b2b_meeting_intervals'; }
function b2b_meetings_ready() { return B2B_MEETING_SCHEMA === (int) get_option( 'b2b_meeting_schema' ); }
function b2b_install_meetings() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $collate = $wpdb->get_charset_collate();
    $intervals = b2b_interval_table(); $meetings = b2b_meeting_table();
    dbDelta( "CREATE TABLE $intervals (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        event_id bigint(20) unsigned NOT NULL,
        start_at datetime NOT NULL,
        end_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY event_start (event_id,start_at)
    ) ENGINE=InnoDB $collate;" );
    dbDelta( "CREATE TABLE $meetings (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        event_id bigint(20) unsigned NOT NULL,
        sender_company_id bigint(20) unsigned NOT NULL,
        receiver_company_id bigint(20) unsigned NOT NULL,
        sender_user_id bigint(20) unsigned NOT NULL,
        type varchar(20) NOT NULL,
        start_at datetime NOT NULL,
        end_at datetime NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        message text NOT NULL,
        link text NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        responded_at datetime NULL DEFAULT NULL,
        cancelled_by bigint(20) unsigned NULL DEFAULT NULL,
        cancellation_reason text NOT NULL,
        pending_key varchar(64) NULL DEFAULT NULL,
        reminded_at datetime NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY one_pending (pending_key),
        KEY sender_time (sender_company_id,status,start_at,end_at),
        KEY receiver_time (receiver_company_id,status,start_at,end_at),
        KEY event_time (event_id,status,start_at,end_at),
        KEY reminder (status,reminded_at,start_at)
    ) ENGINE=InnoDB $collate;" );
    foreach ( array( $intervals, $meetings ) as $table ) {
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { return false; }
        if ( 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ) ) { return false; }
    }
    update_option( 'b2b_meeting_schema', B2B_MEETING_SCHEMA, false );
    return true;
}
add_action( 'admin_init', function () { if ( current_user_can( 'manage_options' ) && ! b2b_meetings_ready() ) { b2b_install_meetings(); } }, 5 );

/** Event lock first (also used by registration), then company locks in numeric order. */
function b2b_with_meeting_locks( $event_id, array $companies, callable $callback ) {
    global $wpdb;
    $companies = array_unique( array_map( 'intval', $companies ) ); sort( $companies, SORT_NUMERIC );
    $names = array( 'ee-event-reg-' . md5( $wpdb->prefix . ':' . (int) $event_id ) );
    foreach ( $companies as $id ) { $names[] = 'ee-meeting-company-' . md5( $wpdb->prefix . ':' . $id ); }
    $held = array();
    $reconnect_retries = $wpdb->reconnect_retries;
    $wpdb->reconnect_retries = 0; // Reconnecting would silently discard every advisory lock.
    try {
        foreach ( $names as $name ) {
            if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) {
                return b2b_meeting_error( 'unavailable' );
            }
            $held[] = $name;
        }
        clean_post_cache( $event_id );
        return $callback();
    } finally {
        foreach ( array_reverse( $held ) as $name ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); }
        $wpdb->reconnect_retries = $reconnect_retries;
    }
}
function b2b_meeting_utc( $timestamp ) { return gmdate( 'Y-m-d H:i:s', $timestamp ); }
function b2b_meeting_timestamp( $value ) { return strtotime( $value . ' UTC' ); }
function b2b_meeting_timezone() { return new DateTimeZone( 'Europe/Sarajevo' ); }
function b2b_meeting_date( $format, $timestamp ) { return b2b_local_date( b2b_date_format( $format ), $timestamp, b2b_meeting_timezone() ); }
function b2b_meeting_status( $meeting, $now = null ) {
    $now = $now ?? time();
    if ( 'pending' === $meeting->status && b2b_meeting_timestamp( $meeting->start_at ) <= $now ) { return 'expired'; }
    if ( 'accepted' === $meeting->status && b2b_meeting_timestamp( $meeting->end_at ) <= $now ) { return 'completed'; }
    return $meeting->status;
}
/** SQL expression keeps pagination, filters and exports correct before cron runs. */
function b2b_meeting_status_sql() {
    global $wpdb;
    $now = b2b_meeting_utc( time() );
    return $wpdb->prepare( "CASE WHEN status = 'pending' AND start_at <= %s THEN 'expired' WHEN status = 'accepted' AND end_at <= %s THEN 'completed' ELSE status END", $now, $now );
}
function b2b_get_meeting( $id ) {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return null; }
    return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . b2b_meeting_table() . ' WHERE id = %d', $id ) );
}
function b2b_meeting_status_labels() {
    return array( 'pending' => __( 'Pending', 'eventexpo' ), 'accepted' => __( 'Confirmed', 'eventexpo' ), 'declined' => __( 'Declined', 'eventexpo' ), 'cancelled' => __( 'Cancelled', 'eventexpo' ), 'expired' => __( 'Expired', 'eventexpo' ), 'completed' => __( 'Completed', 'eventexpo' ) );
}
