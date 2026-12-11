<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_meeting_error( $code ) {
    $messages = array(
        'forbidden' => __( 'This meeting is not available to your company.', 'eventexpo' ),
        'registration' => __( 'Both companies must have an active registration for this event.', 'eventexpo' ),
        'self' => __( 'Choose another company for your meeting.', 'eventexpo' ),
        'type' => __( 'This meeting type is not available for the event.', 'eventexpo' ),
        'time' => __( 'Choose a future start time on the hour or half hour, between 08:00 and 20:00 Sarajevo time.', 'eventexpo' ),
        'slot' => __( 'Choose one of the available event time slots.', 'eventexpo' ),
        'busy' => __( 'One of the companies already has a confirmed meeting at this time. The invitation remains pending if it has already been sent.', 'eventexpo' ),
        'full' => __( 'The meeting area is full at this time. Choose another slot.', 'eventexpo' ),
        'duplicate' => __( 'You have already sent this company an invitation for this time.', 'eventexpo' ),
        'message' => __( 'Keep your message to 500 characters.', 'eventexpo' ),
        'status' => __( 'This action is no longer available. Refresh to see the current meeting status.', 'eventexpo' ),
        'link' => __( 'Enter a valid meeting link starting with https:// or http://.', 'eventexpo' ),
        'reason' => __( 'Enter a reason for cancelling this meeting (up to 500 characters).', 'eventexpo' ),
        'unavailable' => __( 'Meetings are temporarily unavailable. Please try again.', 'eventexpo' ),
        'confirmation' => __( 'Confirm this action and try again.', 'eventexpo' ),
    );
    return new WP_Error( $code, $messages[ $code ] ?? $messages['unavailable'] );
}
function b2b_can_request_meeting( $user_id, $event_id, $receiver ) {
    $sender = b2b_get_user_company_id( $user_id );
    return b2b_meetings_ready() && $sender && $sender !== (int) $receiver && b2b_user_is_company( $user_id )
        && b2b_user_can_view_participant( $user_id, $event_id, $receiver )
        && 'cancelled' !== b2b_get_event_status( $event_id )
        && ( '1' === get_post_meta( $event_id, 'meetings_in_person', true ) || '1' === get_post_meta( $event_id, 'meetings_online', true ) );
}
/** Half-open intervals allow adjacent meetings. Availability always spans all events. */
function b2b_meeting_availability( $event_id, $sender, $receiver, $type, $start, $exclude = 0 ) {
    global $wpdb;
    $table = b2b_meeting_table(); $a = b2b_meeting_utc( $start ); $b = b2b_meeting_utc( $start + 1800 );
    $busy = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE status = 'accepted' AND id <> %d AND start_at < %s AND end_at > %s AND (sender_company_id IN (%d,%d) OR receiver_company_id IN (%d,%d)) LIMIT 1", $exclude, $b, $a, $sender, $receiver, $sender, $receiver ) );
    if ( $wpdb->last_error ) { return b2b_meeting_error( 'unavailable' ); }
    if ( $busy ) { return b2b_meeting_error( 'busy' ); }
    $max = get_post_meta( $event_id, 'meeting_capacity', true );
    if ( 'in_person' === $type && '' !== $max && ctype_digit( (string) $max ) ) {
        // Check every endpoint within the proposed slot, also counting kept meetings after interval edits.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT start_at,end_at FROM $table WHERE event_id = %d AND type = 'in_person' AND status = 'accepted' AND id <> %d AND start_at < %s AND end_at > %s", $event_id, $exclude, $b, $a ) );
        if ( $wpdb->last_error ) { return b2b_meeting_error( 'unavailable' ); }
        $points = array( $start );
        foreach ( $rows as $row ) { $points[] = max( $start, b2b_meeting_timestamp( $row->start_at ) ); }
        foreach ( $points as $point ) {
            $count = 0;
            foreach ( $rows as $row ) { if ( b2b_meeting_timestamp( $row->start_at ) <= $point && b2b_meeting_timestamp( $row->end_at ) > $point ) { $count++; } }
            if ( $count >= (int) $max ) { return b2b_meeting_error( 'full' ); }
        }
    }
    return true;
}
function b2b_validate_meeting_time( $event_id, $type, $start ) {
    if ( ! in_array( $type, array( 'in_person', 'online' ), true ) || '1' !== get_post_meta( $event_id, 'meetings_' . $type, true ) ) { return b2b_meeting_error( 'type' ); }
    if ( $start <= time() ) { return b2b_meeting_error( 'time' ); }
    if ( 'in_person' === $type ) {
        if ( ! in_array( $start, array_column( b2b_get_meeting_slots( $event_id ), 'start' ), true ) ) { return b2b_meeting_error( 'slot' ); }
    } else {
        $clock = b2b_meeting_date( 'H:i:s', $start );
        if ( ! preg_match( '/^\d{2}:(00|30):00$/', $clock ) || $clock < '08:00:00' || $clock > '20:00:00' ) { return b2b_meeting_error( 'time' ); }
    }
    return true;
}
function b2b_send_meeting_invitation( $user_id, $event_id, $receiver, $type, $start, $message = '' ) {
    global $wpdb;
    $event_id = absint( $event_id ); $receiver = absint( $receiver ); $start = (int) $start;
    $sender = b2b_get_user_company_id( $user_id );
    if ( $sender && $sender === $receiver ) { return b2b_meeting_error( 'self' ); }
    if ( ! b2b_can_request_meeting( $user_id, $event_id, $receiver ) ) { return b2b_meeting_error( 'registration' ); }
    $message = sanitize_textarea_field( $message );
    if ( mb_strlen( $message ) > 500 ) { return b2b_meeting_error( 'message' ); }
    $result = b2b_with_meeting_locks( $event_id, array( $sender, $receiver ), function () use ( $wpdb, $user_id, $event_id, $sender, $receiver, $type, $start, $message ) {
        if ( ! b2b_can_request_meeting( $user_id, $event_id, $receiver ) ) { return b2b_meeting_error( 'registration' ); }
        $valid = b2b_validate_meeting_time( $event_id, $type, $start ); if ( is_wp_error( $valid ) ) { return $valid; }
        $valid = b2b_meeting_availability( $event_id, $sender, $receiver, $type, $start ); if ( is_wp_error( $valid ) ) { return $valid; }
        $key = hash( 'sha256', implode( ':', array( $sender, $receiver, $start ) ) );
        $table = b2b_meeting_table();
        if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE pending_key = %s", $key ) ) ) { return b2b_meeting_error( 'duplicate' ); }
        $now = b2b_meeting_utc( time() );
        $saved = $wpdb->insert( $table, array( 'event_id' => $event_id, 'sender_company_id' => $sender, 'receiver_company_id' => $receiver,
            'sender_user_id' => $user_id, 'type' => $type, 'start_at' => b2b_meeting_utc( $start ), 'end_at' => b2b_meeting_utc( $start + 1800 ),
            'status' => 'pending', 'message' => $message, 'link' => '', 'cancellation_reason' => '', 'pending_key' => $key, 'created_at' => $now, 'updated_at' => $now ) );
        return $saved ? (int) $wpdb->insert_id : b2b_meeting_error( 'unavailable' );
    } );
    if ( ! is_wp_error( $result ) ) { b2b_notify_meeting( b2b_get_meeting( $result ), 'invited', $user_id ); }
    return $result;
}
/** Service authorization is independent of HTTP nonces. Admins may cancel only. */
function b2b_act_on_meeting( $user_id, $meeting_id, $action, $value = '' ) {
    global $wpdb;
    $meeting = b2b_get_meeting( $meeting_id );
    if ( ! $meeting ) { return b2b_meeting_error( 'forbidden' ); }
    $company = b2b_get_user_company_id( $user_id );
    $member = $company && b2b_user_is_company( $user_id ) && in_array( $company, array( (int) $meeting->sender_company_id, (int) $meeting->receiver_company_id ), true );
    $admin_cancel = 'cancel' === $action && user_can( $user_id, 'manage_options' );
    if ( ! $member && ! $admin_cancel ) { return b2b_meeting_error( 'forbidden' ); }
    $result = b2b_with_meeting_locks( $meeting->event_id, array( $meeting->sender_company_id, $meeting->receiver_company_id ), function () use ( $wpdb, $user_id, $meeting_id, $company, $action, $value, $admin_cancel ) {
        $m = b2b_get_meeting( $meeting_id ); $status = b2b_meeting_status( $m ); $future = b2b_meeting_timestamp( $m->start_at ) > time();
        $changes = array( 'updated_at' => b2b_meeting_utc( time() ) );
        if ( in_array( $action, array( 'accept', 'decline' ), true ) ) {
            if ( $company !== (int) $m->receiver_company_id ) { return b2b_meeting_error( 'forbidden' ); }
            if ( 'pending' !== $status || ! $future ) { return b2b_meeting_error( 'status' ); }
            if ( 'accept' === $action ) {
                if ( ! b2b_can_request_meeting( $m->sender_user_id, $m->event_id, (int) $m->receiver_company_id ) ) { return b2b_meeting_error( 'registration' ); }
                $valid = b2b_validate_meeting_time( $m->event_id, $m->type, b2b_meeting_timestamp( $m->start_at ) ); if ( is_wp_error( $valid ) ) { return $valid; }
                $valid = b2b_meeting_availability( $m->event_id, $m->sender_company_id, $m->receiver_company_id, $m->type, b2b_meeting_timestamp( $m->start_at ), $m->id ); if ( is_wp_error( $valid ) ) { return $valid; }
            }
            $changes += array( 'status' => 'accept' === $action ? 'accepted' : 'declined', 'responded_at' => b2b_meeting_utc( time() ), 'pending_key' => null );
        } elseif ( 'withdraw' === $action ) {
            if ( $company !== (int) $m->sender_company_id ) { return b2b_meeting_error( 'forbidden' ); }
            if ( 'pending' !== $status ) { return b2b_meeting_error( 'status' ); }
            $changes += array( 'status' => 'cancelled', 'cancelled_by' => $user_id, 'pending_key' => null );
        } elseif ( 'cancel' === $action ) {
            if ( 'accepted' !== $status || ! $future ) { return b2b_meeting_error( 'status' ); }
            $reason = sanitize_textarea_field( $value );
            if ( $admin_cancel && ( '' === trim( $reason ) || mb_strlen( $reason ) > 500 ) ) { return b2b_meeting_error( 'reason' ); }
            $changes += array( 'status' => 'cancelled', 'cancelled_by' => $user_id, 'cancellation_reason' => $admin_cancel ? $reason : '', 'pending_key' => null );
        } elseif ( 'link' === $action ) {
            if ( 'accepted' !== $status || 'online' !== $m->type ) { return b2b_meeting_error( 'status' ); }
            $url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
            if ( ! $url || ! wp_http_validate_url( $url ) ) { return b2b_meeting_error( 'link' ); }
            $changes['link'] = $url;
        } else { return b2b_meeting_error( 'status' ); }
        $updated = $wpdb->update( b2b_meeting_table(), $changes, array( 'id' => $m->id, 'status' => $m->status ) );
        if ( false === $updated || ( 0 === $updated && 'link' !== $action ) ) { return b2b_meeting_error( 'unavailable' ); }
        return true;
    } );
    if ( ! is_wp_error( $result ) && 'link' !== $action ) { b2b_notify_meeting( b2b_get_meeting( $meeting_id ), $action, $user_id, $admin_cancel ); }
    return $result;
}
/** Caller holds the event lock; conditional writes ensure each cancellation notifies once. */
function b2b_cancel_event_meetings( $event_id, $company_id = 0, $user_id = 0, $reason = '', $notify = true ) {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return array(); }
    $changed = b2b_with_meeting_locks( $event_id, array(), function () use ( $wpdb, $event_id, $company_id, $user_id, $reason ) {
        $table = b2b_meeting_table();
        $sql = $wpdb->prepare( "SELECT * FROM $table WHERE event_id = %d AND status IN ('pending','accepted') AND start_at > %s", $event_id, b2b_meeting_utc( time() ) );
        if ( $company_id ) { $sql .= $wpdb->prepare( ' AND (sender_company_id = %d OR receiver_company_id = %d)', $company_id, $company_id ); }
        $out = array();
        $rows = $wpdb->get_results( $sql );
        if ( $wpdb->last_error ) { return b2b_meeting_error( 'unavailable' ); }
        foreach ( $rows as $row ) {
            $updated = $wpdb->update( $table, array( 'status' => 'cancelled', 'pending_key' => null, 'cancelled_by' => $user_id ?: null,
                'updated_at' => b2b_meeting_utc( time() ), 'cancellation_reason' => $reason ?: ( $company_id ? __( 'Event registration cancelled.', 'eventexpo' ) : __( 'Event cancelled.', 'eventexpo' ) ) ), array( 'id' => $row->id, 'status' => $row->status ) );
            if ( false === $updated ) { return b2b_meeting_error( 'unavailable' ); }
            if ( 1 === $updated ) { $out[] = (int) $row->id; }
        }
        return $out;
    } );
    if ( is_wp_error( $changed ) ) { return $changed; }
    if ( $notify ) { foreach ( $changed as $id ) { b2b_notify_meeting( b2b_get_meeting( $id ), 'cancel', $user_id, ! $company_id ); } }
    b2b_clear_admin_overview();
    return $changed;
}
add_action( 'b2b_registration_cancelled', function ( $registration, $event, $company, $user ) { b2b_cancel_event_meetings( $event, $company, $user ); }, 10, 4 );
add_action( 'b2b_event_cancelled', function ( $event ) { b2b_cancel_event_meetings( $event ); } );
