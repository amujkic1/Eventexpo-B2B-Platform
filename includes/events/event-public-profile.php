<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Display the public profile of an event.
 */
function b2b_event_public_profile( $event_id ) {

    $data = b2b_get_event_data( $event_id );

    $event = $data['event'];

    $can_manage = b2b_user_can_manage_event(
        get_current_user_id(),
        $event_id
    );

    if (
        ! $event ||
        'event' !== $event->post_type ||
        ( 'publish' !== $event->post_status && ! $can_manage )
    ) {
        return b2b_render_app( 'shared/message', array( 'message' => 'Event not found.' ) );
    }

    $start_date = $data['start_date'];
    $end_date   = $data['end_date'];
    $location   = $data['location'];
    $city       = $data['city'];
    $country    = $data['country'];

    $event_types = get_the_terms(
        $event_id,
        'event_type'
    );

    return b2b_render_app(
        'events/event-public',
        compact( 'event_id', 'event', 'can_manage', 'start_date', 'end_date', 'location', 'city', 'country', 'event_types' ),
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
