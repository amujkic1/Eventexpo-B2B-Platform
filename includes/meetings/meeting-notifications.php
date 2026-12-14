<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_my_meetings_url( $id = 0 ) {
    $url = b2b_page_url( 'b2b_my_meetings', 'my-meetings' );
    return $id ? add_query_arg( 'meeting', (int) $id, $url ) . '#meeting-' . (int) $id : $url;
}
function b2b_meeting_recipient_user( $meeting, $company_id ) {
    if ( (int) $company_id === (int) $meeting->sender_company_id && b2b_get_user_company_id( (int) $meeting->sender_user_id ) === (int) $company_id ) { return (int) $meeting->sender_user_id; }
    $registration = b2b_get_active_registration( $meeting->event_id, $company_id );
    if ( $registration && b2b_get_user_company_id( (int) $registration->user_id ) === (int) $company_id ) { return (int) $registration->user_id; }
    return (int) get_post_field( 'post_author', $company_id );
}
/** Called only after successful state changes (or a conditional reminder claim). */
function b2b_notify_meeting( $meeting, $action, $actor = 0, $both = false ) {
    if ( ! $meeting ) { return; }
    if ( ! in_array( $action, array( 'invited', 'accept', 'decline', 'withdraw', 'cancel', 'reminder' ), true ) ) { return; }
    $companies = array( (int) $meeting->sender_company_id, (int) $meeting->receiver_company_id );
    if ( 'invited' === $action ) { $companies = array( (int) $meeting->receiver_company_id ); }
    elseif ( in_array( $action, array( 'accept', 'decline' ), true ) ) { $companies = array( (int) $meeting->sender_company_id ); }
    elseif ( ! $both && 'reminder' !== $action ) { $companies = array_diff( $companies, array( b2b_get_user_company_id( $actor ) ) ); }
    foreach ( $companies as $company ) {
        $user = b2b_meeting_recipient_user( $meeting, $company ); if ( ! $user ) { continue; }
        b2b_with_user_locale( $user, function () use ( $meeting, $action, $company, $user ) {
    $labels = array(
        'invited' => __( 'New B2B invitation', 'eventexpo' ), 'accept' => __( 'Invitation accepted', 'eventexpo' ),
        'decline' => __( 'Invitation declined', 'eventexpo' ), 'withdraw' => __( 'Meeting cancelled', 'eventexpo' ),
        'cancel' => __( 'Meeting cancelled', 'eventexpo' ), 'reminder' => __( 'Upcoming meeting', 'eventexpo' ),
    );
        $other = (int) $company === (int) $meeting->sender_company_id ? $meeting->receiver_company_id : $meeting->sender_company_id;
        $summary = sprintf( __( '%1$s: meeting with %2$s for %3$s on %4$s (Europe/Sarajevo).', 'eventexpo' ), $labels[ $action ],
            b2b_notification_event_title( $other ), b2b_notification_event_title( $meeting->event_id ), b2b_meeting_date( 'j M Y, H:i T', b2b_meeting_timestamp( $meeting->start_at ) ) );
        b2b_add_notification( $user, 'meeting_' . $action, $summary, $meeting->event_id, $meeting->id );
        if ( 'decline' !== $action ) {
            $place = 'online' === $meeting->type ? ( $meeting->link ?: __( 'Online; meeting link to follow.', 'eventexpo' ) ) : get_post_meta( $meeting->event_id, 'location', true );
            b2b_send_company_email( $user, $labels[ $action ], $summary . "\n\n" . $place . "\n" . $meeting->cancellation_reason . "\n\n" . b2b_my_meetings_url( $meeting->id ), 'meeting_' . $action . ':' . $meeting->id );
        }
        } );
    }
}
function b2b_refresh_meeting_statuses() {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return; }
    $table = b2b_meeting_table(); $now = b2b_meeting_utc( time() );
    $wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'expired', pending_key = NULL, updated_at = %s WHERE status = 'pending' AND start_at <= %s", $now, $now ) );
    $wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'completed', updated_at = %s WHERE status = 'accepted' AND end_at <= %s", $now, $now ) );
}
add_action( 'b2b_meeting_statuses', 'b2b_refresh_meeting_statuses' );
function b2b_send_meeting_reminders() {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return; }
    $table = b2b_meeting_table();
    // Include overdue reminders after a quiet period; never remind about a started meeting.
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE status = 'accepted' AND reminded_at IS NULL AND start_at > %s AND start_at <= %s ORDER BY start_at", b2b_meeting_utc( time() ), b2b_meeting_utc( time() + DAY_IN_SECONDS ) ) );
    foreach ( $ids as $id ) {
        $m = b2b_get_meeting( $id );
        b2b_with_meeting_locks( $m->event_id, array(), function () use ( $wpdb, $table, $id ) {
            $m = b2b_get_meeting( $id );
            if ( 'accepted' !== b2b_meeting_status( $m ) || b2b_meeting_timestamp( $m->start_at ) <= time() ) { return; }
            if ( 1 === $wpdb->query( $wpdb->prepare( "UPDATE $table SET reminded_at = %s WHERE id = %d AND status = 'accepted' AND reminded_at IS NULL", b2b_meeting_utc( time() ), $id ) ) ) {
                b2b_notify_meeting( $m, 'reminder', 0, true );
            }
        } );
    }
}
add_action( 'b2b_meeting_reminders', 'b2b_send_meeting_reminders' );
add_action( 'init', function () {
    if ( ! b2b_meetings_ready() ) { return; }
    if ( ! wp_next_scheduled( 'b2b_meeting_statuses' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'b2b_meeting_statuses' ); }
    if ( ! wp_next_scheduled( 'b2b_meeting_reminders' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'b2b_meeting_reminders' ); }
} );
