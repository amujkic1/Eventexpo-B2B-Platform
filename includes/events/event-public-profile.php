<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Display the public profile of an event.
 */
function b2b_event_public_profile( $event_id ) {

    $user_id = get_current_user_id();

    // Same rule as the request guard, so no other caller can show an event to the wrong user.
    if ( ! b2b_user_can_view_event( $user_id, $event_id ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Event not found.', 'eventexpo' ) ) );
    }

    if ( b2b_requested_meeting_form() ) { return $GLOBALS['b2b_meeting_form_html'] ?? b2b_meeting_request_page( $event_id ); }

    // A participant's profile, reached through this event (CMP-08).
    $participant = b2b_requested_participant();
    if ( $participant ) {
        if ( ! b2b_user_can_view_participant( $user_id, $event_id, $participant ) ) {
            return b2b_render_app( 'shared/message', array( 'message' => __( 'Company not found.', 'eventexpo' ) ), 'events' );
        }
        return b2b_render_app( 'events/participant-profile', array(
            'event_id'    => $event_id,
            'event_title' => get_the_title( $event_id ),
            'profile'     => b2b_get_participant_profile( $participant ),
            'is_own'      => b2b_get_user_company_id( $user_id ) === $participant,
        ), 'events' );
    }

    // The participant list has its own page (REG-08, REG-09), linked from the event page.
    if ( b2b_requested_participants_view() ) {
        if ( ! b2b_user_can_view_participants( $user_id, $event_id ) ) {
            return b2b_render_app( 'shared/message', array( 'message' => __( 'Participants are shown to companies registered for this event.', 'eventexpo' ) ), 'events' );
        }
        $base     = b2b_event_participants_url( $event_id );
        $search   = isset( $_GET['participant_search'] ) ? sanitize_text_field( wp_unslash( $_GET['participant_search'] ) ) : '';
        $industry = isset( $_GET['participant_industry'] ) ? absint( $_GET['participant_industry'] ) : 0;
        $page     = isset( $_GET['participant_page'] ) ? max( 1, (int) $_GET['participant_page'] ) : 1;
        $own      = b2b_get_user_company_id( $user_id );
        $result   = b2b_get_event_participants( $event_id, $search, $industry, $page, 20, $own );
        return b2b_render_app( 'events/event-participants', array(
            'event_id'     => $event_id,
            'event_title'  => get_the_title( $event_id ),
            'events_url'   => b2b_page_url( 'b2b_events', 'events' ),
            'participants' => array_merge( $result, array(
                'search'     => $search,
                'industry'   => $industry,
                'page'       => $page,
                'industries' => get_terms( array( 'taxonomy' => 'industry', 'hide_empty' => false ) ),
                'own'        => $own,
                'base_url'   => $base,
            ) ),
        ), 'events' );
    }

    $data       = b2b_get_event_data( $event_id );
    $event      = $data['event'];
    $can_manage = b2b_user_can_manage_event( $user_id, $event_id );
    $formats    = b2b_event_formats();
    $can_see_participants = b2b_user_can_view_participants( $user_id, $event_id );

    return b2b_render_app(
        'events/event-public',
        array(
            'event_id'      => $event_id,
            'event'         => $event,
            'can_manage'    => $can_manage,
            'data'          => $data,
            'status_label'  => b2b_event_status_labels()[ $data['status'] ],
            'format_label'  => $formats[ $data['format'] ] ?? '',
            'date_label'    => b2b_format_event_range( $data['start_at'], $data['end_at'] ),
            'events_url'    => b2b_page_url( 'b2b_events', 'events' ),
            'deadline'      => $data['registration_deadline'] ? b2b_format_event_range( $data['registration_deadline'], '' ) : '',
            'deadline_passed' => ( b2b_event_timestamp( $event_id, 'deadline' ) ?? PHP_INT_MAX ) <= time(),
            'location'      => 'online' === $data['format'] ? __( 'Online', 'eventexpo' ) : implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ),
            'event_types'   => get_the_terms( $event_id, 'event_type' ),
            'summary'       => b2b_event_summary( $event_id, $user_id ),
            'notice'        => b2b_registration_result_notice(),
            'registered_count' => $can_manage ? b2b_count_active_registrations( $event_id ) : null,
            'participants_url'   => $can_see_participants ? b2b_event_participants_url( $event_id ) : '',
            'participants_count' => $can_see_participants ? b2b_count_active_registrations( $event_id ) : 0,
        ),
        'events'
    );
}

/** The ?participant=<company ID> of an event URL, or 0. */
function b2b_requested_participant() {
    return isset( $_GET['participant'] ) ? absint( $_GET['participant'] ) : 0;
}

/** The event's participant list page: the event URL with ?view=participants. */
function b2b_event_participants_url( $event_id ) {
    return add_query_arg( 'view', 'participants', get_permalink( $event_id ) );
}

function b2b_requested_participants_view() {
    return isset( $_GET['view'] ) && 'participants' === $_GET['view'];
}

/**
 * Answer before any output when a participant profile or the participant list
 * is not visible: 404 for a profile, so nothing confirms the company exists,
 * and 403 for the list of an event the user can see but is not registered for.
 */
function b2b_guard_participant_profile() {
    if ( ! is_singular( 'event' ) ) {
        return;
    }
    $user_id     = get_current_user_id();
    $event_id    = get_queried_object_id();
    $participant = b2b_requested_participant();
    if ( $participant && ! b2b_user_can_view_participant( $user_id, $event_id, $participant ) ) {
        status_header( 404 );
        nocache_headers();
    } elseif ( ! $participant && b2b_requested_participants_view() && b2b_user_can_view_event( $user_id, $event_id ) && ! b2b_user_can_view_participants( $user_id, $event_id ) ) {
        status_header( 403 );
        nocache_headers();
    }
}
add_action( 'template_redirect', 'b2b_guard_participant_profile', 2 );

/**
 * Use the custom template for single event pages.
 */
function b2b_event_single_template( $template ) {

    if ( is_singular( 'event' ) ) {

        $custom_template = trailingslashit( dirname( __DIR__, 2 ) )
            . 'templates/events/single-event.php';

        if ( file_exists( $custom_template ) ) {
            return $custom_template;
        }
    }

    return $template;
}

add_filter(
    'single_template',
    'b2b_event_single_template'
);
