<?php
/** In-person intervals are editable; generated slots never own meeting records. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_stored_meeting_intervals( $event_id ) {
    $rows = get_post_meta( $event_id, 'b2b_meeting_intervals_input', true );
    return is_array( $rows ) ? $rows : array();
}
function b2b_parse_meeting_local( $date, $time ) {
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) || ! preg_match( '/^\d{2}:\d{2}$/D', $time ) ) { return null; }
    $value = $date . ' ' . $time;
    $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, b2b_meeting_timezone() );
    return $parsed && $parsed->format( 'Y-m-d H:i' ) === $value ? $parsed : null;
}
function b2b_read_meeting_settings( array $source ) {
    $rows = array();
    foreach ( (array) ( $source['meeting_intervals'] ?? array() ) as $row ) {
        if ( ! is_array( $row ) ) { continue; }
        $clean = array();
        foreach ( array( 'date', 'start', 'end' ) as $key ) { $clean[ $key ] = isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? sanitize_text_field( wp_unslash( $row[ $key ] ) ) : ''; }
        $rows[] = $clean;
    }
    return array( 'meeting_intervals' => $rows, 'meeting_capacity' => isset( $source['meeting_capacity'] ) && is_scalar( $source['meeting_capacity'] ) ? sanitize_text_field( wp_unslash( $source['meeting_capacity'] ) ) : '' );
}
function b2b_validate_meeting_settings( array $details ) {
    $errors = array(); $ranges = array();
    $capacity = $details['meeting_capacity'] ?? '';
    if ( '' !== $capacity && ! preg_match( '/^[1-9][0-9]{0,5}$/', $capacity ) ) { $errors['meeting_capacity'] = __( 'Enter a whole number above zero, or leave empty for no limit.', 'eventexpo' ); }
    if ( empty( $details['meetings_in_person'] ) ) { return $errors; }
    $rows = $details['meeting_intervals'] ?? array();
    if ( ! $rows ) { $errors['meeting_intervals'] = __( 'Add at least one B2B meeting interval before publishing.', 'eventexpo' ); }
    $event_start = b2b_parse_event_datetime( $details['start_date'], $details['start_time'] );
    $event_end = b2b_parse_event_datetime( $details['end_date'], $details['end_time'] );
    foreach ( $rows as $i => $row ) {
        $key = 'meeting_interval_' . $i;
        $start = b2b_parse_meeting_local( $row['date'], $row['start'] ); $end = b2b_parse_meeting_local( $row['date'], $row['end'] );
        if ( ! $start || ! $end || $end <= $start ) { $errors[ $key ] = __( 'Enter valid times with the end after the start.', 'eventexpo' ); continue; }
        if ( ! $event_start || ! $event_end || $start < $event_start || $end > $event_end ) { $errors[ $key ] = __( 'The interval must fall within the event dates and times.', 'eventexpo' ); }
        if ( $end->getTimestamp() - $start->getTimestamp() < 1800 ) { $errors[ $key ] = __( 'An interval must contain at least one complete 30-minute slot.', 'eventexpo' ); }
        foreach ( $ranges as $j => $range ) {
            if ( $start < $range[1] && $end > $range[0] ) {
                $errors[ $key ] = $errors[ 'meeting_interval_' . $j ] = __( 'Meeting intervals must not overlap.', 'eventexpo' );
            }
        }
        $ranges[ $i ] = array( $start, $end );
    }
    return $errors;
}
/** Fixed elapsed 30 minutes, including clock changes; UTC keys distinguish repeated hours. */
function b2b_generate_meeting_slots( array $intervals ) {
    $slots = array();
    foreach ( $intervals as $row ) {
        $start = b2b_meeting_timestamp( $row->start_at ); $end = b2b_meeting_timestamp( $row->end_at );
        for ( $at = $start; $at + 1800 <= $end; $at += 1800 ) { $slots[ $at ] = array( 'start' => $at, 'end' => $at + 1800 ); }
    }
    ksort( $slots ); return array_values( $slots );
}
function b2b_get_meeting_slots( $event_id ) {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return array(); }
    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . b2b_interval_table() . ' WHERE event_id = %d ORDER BY start_at', $event_id ) );
    return is_array( $rows ) ? b2b_generate_meeting_slots( $rows ) : array();
}
function b2b_save_meeting_settings( $event_id, array $details ) {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return b2b_meeting_error( 'unavailable' ); }
    $table = b2b_interval_table();
    if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return b2b_meeting_error( 'unavailable' ); }
    try {
        if ( false === $wpdb->delete( $table, array( 'event_id' => $event_id ) ) ) { throw new RuntimeException( 'interval_delete' ); }
        if ( ! b2b_validate_meeting_settings( $details ) && ! empty( $details['meetings_in_person'] ) ) {
            foreach ( $details['meeting_intervals'] ?? array() as $row ) {
                $start = b2b_parse_meeting_local( $row['date'], $row['start'] ); $end = b2b_parse_meeting_local( $row['date'], $row['end'] );
                if ( false === $wpdb->insert( $table, array( 'event_id' => $event_id, 'start_at' => b2b_meeting_utc( $start->getTimestamp() ), 'end_at' => b2b_meeting_utc( $end->getTimestamp() ) ) ) ) { throw new RuntimeException( 'interval_insert' ); }
            }
        }
        if ( false === $wpdb->query( 'COMMIT' ) ) { throw new RuntimeException( 'interval_commit' ); }
    } catch ( Throwable $error ) {
        $wpdb->query( 'ROLLBACK' );
        error_log( 'EventExpo meeting intervals: event=' . (int) $event_id . ' error=storage_failed' );
        return b2b_meeting_error( 'unavailable' );
    }
    // Preserve draft input, including invalid rows, for the editor to repair.
    update_post_meta( $event_id, 'b2b_meeting_intervals_input', $details['meeting_intervals'] ?? array() );
    update_post_meta( $event_id, 'meeting_capacity', $details['meeting_capacity'] ?? '' );
    return true;
}
function b2b_meetings_outside_settings( $event_id, array $details ) {
    global $wpdb;
    if ( ! b2b_meetings_ready() ) { return 0; }
    $valid = array();
    foreach ( $details['meeting_intervals'] ?? array() as $row ) {
        $a = b2b_parse_meeting_local( $row['date'], $row['start'] ); $b = b2b_parse_meeting_local( $row['date'], $row['end'] );
        if ( $a && $b ) { $valid[] = (object) array( 'start_at' => b2b_meeting_utc( $a->getTimestamp() ), 'end_at' => b2b_meeting_utc( $b->getTimestamp() ) ); }
    }
    $starts = array_column( b2b_generate_meeting_slots( $valid ), 'start' ); $count = 0;
    $event_start = b2b_parse_event_datetime( $details['start_date'], $details['start_time'] ); $event_end = b2b_parse_event_datetime( $details['end_date'], $details['end_time'] );
    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . b2b_meeting_table() . " WHERE event_id = %d AND type = 'in_person' AND status = 'accepted' AND end_at > %s", $event_id, b2b_meeting_utc( time() ) ) );
    foreach ( $rows as $row ) {
        $start = b2b_meeting_timestamp( $row->start_at ); $end = b2b_meeting_timestamp( $row->end_at );
        if ( empty( $details['meetings_in_person'] ) || ! in_array( $start, $starts, true ) || ! $event_start || ! $event_end || $start < $event_start->getTimestamp() || $end > $event_end->getTimestamp() ) { $count++; }
    }
    return $count;
}
