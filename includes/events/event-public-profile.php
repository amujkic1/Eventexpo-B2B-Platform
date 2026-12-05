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
        return b2b_render_app( 'shared/message', array( 'message' => 'Event not found.' ) );
    }

    $data       = b2b_get_event_data( $event_id );
    $event      = $data['event'];
    $can_manage = b2b_user_can_manage_event( $user_id, $event_id );
    $formats    = b2b_event_formats();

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
            'deadline'      => $data['registration_deadline'] ? b2b_format_event_range( $data['registration_deadline'], '' ) : '',
            'deadline_passed' => ( b2b_event_timestamp( $event_id, 'deadline' ) ?? PHP_INT_MAX ) <= time(),
            'location'      => 'online' === $data['format'] ? 'Online' : implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ),
            'event_types'   => get_the_terms( $event_id, 'event_type' ),
            'summary'       => b2b_event_summary( $event_id, $user_id ),
            'notice'        => b2b_registration_result_notice(),
            'registered_count' => $can_manage ? b2b_count_active_registrations( $event_id ) : null,
        ),
        'events'
    );
}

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
