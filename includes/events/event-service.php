<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Event information used by public pages and the administrator workspace. */
function b2b_get_event_data( $event_id ) {
    return array(
        'event'      => get_post( $event_id ),
        'start_date' => get_post_meta( $event_id, 'start_date', true ),
        'end_date'   => get_post_meta( $event_id, 'end_date', true ),
        'location'   => get_post_meta( $event_id, 'location', true ),
        'city'       => get_post_meta( $event_id, 'city', true ),
        'country'    => get_post_meta( $event_id, 'country', true ),
    );
}

/** Historical organizer metadata never grants event access. */
function b2b_user_can_manage_event( $user_id, $event_id ) {
    return 'event' === get_post_type( $event_id ) && user_can( $user_id, 'manage_options' );
}

/** Retained for the administrator-only registration field editor. */
function b2b_user_can_edit_event( $user_id, $event_id ) {
    return b2b_user_can_manage_event( $user_id, $event_id );
}

function b2b_get_manage_event_url( $event_id ) {
    return add_query_arg( 'event_id', absint( $event_id ), b2b_page_url( 'b2b_manage_event', 'manage-event' ) );
}

function b2b_get_manageable_events( $user_id ) {
    if ( ! user_can( $user_id, 'manage_options' ) ) { return array(); }
    return get_posts( array(
        'post_type' => 'event', 'post_status' => array( 'publish', 'draft', 'pending' ),
        'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC',
    ) );
}

function b2b_validate_event_dates( $start_date, $end_date, $saved_dates ) {
    
}