<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * List the events the current user can manage.
 */
function b2b_manage_event_list() {

    $events = b2b_get_manageable_events( get_current_user_id() );
    if ( ! current_user_can( 'manage_options' ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Access denied.', 'eventexpo' ) ) );
    }

    $event_dates = array();
    foreach ( $events as $event ) {
        $event_dates[ $event->ID ] = get_post_meta( $event->ID, 'start_date', true );
    }

    return b2b_render_app(
        'events/manage-event-list',
        compact( 'events', 'event_dates' ),
        'manage'
    );
}

/**
 * Frontend event management.
 */
function b2b_manage_event_shortcode() {

    if ( ! is_user_logged_in() ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Please log in to manage an event.', 'eventexpo' ) ) );
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Access denied.', 'eventexpo' ) ) );
    }
    nocache_headers();

    $event_id = isset( $_GET['event_id'] )
        ? absint( $_GET['event_id'] )
        : 0;

    if ( ! $event_id ) {
        return b2b_manage_event_list();
    }

    if ( get_post_type( $event_id ) !== 'event' ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Invalid event.', 'eventexpo' ) ) );
    }

    if ( ! b2b_user_can_manage_event(
        get_current_user_id(),
        $event_id
    ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Access denied.', 'eventexpo' ) ) );
    }

    $message = b2b_handle_registration_status_request( $event_id );
    $data = b2b_get_event_data( $event_id );
    $event = $data['event'];

    $field_messages = array(
        'added' => __( 'Registration field added successfully.', 'eventexpo' ),
        'updated' => __( 'Registration field updated successfully.', 'eventexpo' ),
        'deleted' => __( 'Registration field deleted. Historical answers are preserved.', 'eventexpo' ),
    );
    $field_result = isset( $_GET['field_result'] ) && is_string( $_GET['field_result'] ) ? $_GET['field_result'] : '';
    if ( isset( $field_messages[ $field_result ] ) ) { $message = $field_messages[ $field_result ]; }
    $field_failure = $GLOBALS['b2b_field_failure'] ?? array();
    if ( $field_failure ) { $message = $field_failure['message']; }
    $registration_fields = b2b_get_event_registration_fields( $event_id );
    $registration_search = isset( $_GET['registration_search'] ) && is_string( $_GET['registration_search'] ) ? sanitize_text_field( wp_unslash( $_GET['registration_search'] ) ) : '';
    $registration_status = isset( $_GET['registration_status'] ) && is_string( $_GET['registration_status'] ) ? sanitize_key( wp_unslash( $_GET['registration_status'] ) ) : '';
    if ( ! in_array( $registration_status, array( 'approved', 'pending', 'rejected' ), true ) ) { $registration_status = ''; }
    $registration_page = isset( $_GET['registration_page'] ) ? max( 1, absint( $_GET['registration_page'] ) ) : 1;
    $registration_results = b2b_get_event_registrations( $event_id, $registration_page, $registration_search, $registration_status );
    $registration_url = add_query_arg( array( 'registration_search' => $registration_search, 'registration_status' => $registration_status, 'registration_page' => $registration_results['page'] ), b2b_get_manage_event_url( $event_id ) );
    $registration_rows = array();
    foreach ( $registration_results['posts'] as $registration ) {
        $registration_rows[] = array(
            'id'      => $registration->ID,
            'date'    => get_the_date( 'Y-m-d H:i', $registration ),
            'status'  => get_post_meta( $registration->ID, 'registration_status', true ),
            'answers' => b2b_get_registration_answer_rows( $registration->ID, $event_id ),
        );
    }

    $company_status = isset( $_GET['company_status'] ) ? sanitize_key( wp_unslash( $_GET['company_status'] ) ) : 'active';
    if ( ! in_array( $company_status, array( 'active', 'paused', 'cancelled', 'all' ), true ) ) { $company_status = 'active'; }
    $company_rows = b2b_get_event_registration_rows( $event_id, 'all' === $company_status ? '' : $company_status );
    $company_counts = array(
        'active'    => b2b_count_active_registrations( $event_id ),
        'cancelled' => count( b2b_get_event_registration_rows( $event_id, 'cancelled' ) ),
    );

    $can_edit_fields = b2b_user_can_edit_event( get_current_user_id(), $event_id );
    $registration_page_id = isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : null;

    return b2b_render_app(
        'events/manage-event',
        compact( 'event_id', 'event', 'data', 'message', 'company_rows', 'company_status', 'company_counts', 'registration_fields', 'registration_rows', 'registration_results', 'registration_search', 'registration_status', 'registration_url', 'registration_page_id', 'field_failure', 'can_edit_fields' ),
        'manage'
    );
}

add_shortcode( 'b2b_manage_event', 'b2b_manage_event_shortcode' );
