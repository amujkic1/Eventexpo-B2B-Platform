<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the Event custom post type.
 */
function b2b_register_event_post_type() {

    $labels = array(
        'name'              => 'Events',
        'singular_name'     => 'Event',
        'search_items'      => 'Search Events',
        'all_items'         => 'All Events',
        'edit_item'         => 'Edit Event',
        'add_new_item'      => 'Add New Event',
        'new_item_name'     => 'New Event',
        'menu_name'         => 'Events',
        // The featured image is the event's cover image on the event page.
        'featured_image'        => 'Event image',
        'set_featured_image'    => 'Set event image',
        'remove_featured_image' => 'Remove event image',
        'use_featured_image'    => 'Use as event image',
    );

    $args = array(
        'labels'       => $labels,
        // Single pages are public URLs, guarded in event-access.php (PRD §9.1).
        'public'              => true,
        'exclude_from_search' => true,
        'show_in_nav_menus'   => false,
        // No REST routes: events are read through the app, never the API.
        // This also gives events the classic editor, which validates on save.
        'show_in_rest' => false,
        'has_archive'  => false,
        'rewrite'      => array( 'slug' => 'events' ),
        'menu_icon'    => 'dashicons-calendar-alt',
        // Event creation and editing are restricted to administrators.
        'capability_type' => array( 'b2b_event', 'b2b_events' ),
        'map_meta_cap' => true,
        'capabilities' => array_fill_keys( array(
            'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts',
            'delete_posts', 'delete_private_posts', 'delete_published_posts',
            'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts',
        ), 'manage_options' ),
        'supports'     => array(
            'title',
            'editor',
            'thumbnail',
        ),
    );

    register_post_type(
        'event',
        $args
    );
}

add_action(
    'init',
    'b2b_register_event_post_type'
);

function b2b_register_event_type_taxonomy() {

    $labels = array(
        'name'              => 'Event Types',
        'singular_name'     => 'Event Type',
        'search_items'      => 'Search Event Types',
        'all_items'         => 'All Event Types',
        'parent_item'       => 'Parent Event Type',
        'parent_item_colon' => 'Parent Event Type:',
        'edit_item'         => 'Edit Event Type',
        'update_item'       => 'Update Event Type',
        'add_new_item'      => 'Add New Event Type',
        'new_item_name'     => 'New Event Type Name',
        'menu_name'         => 'Event Types',
    );

    $args = array(
        'labels'            => $labels,
        // Admin-only categories: no archive pages, REST routes or menu entries.
        'public'            => false,
        'show_ui'           => true,
        'hierarchical'      => true,
        'show_admin_column' => true,
        'show_in_rest'      => false,
        'capabilities'      => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), 'manage_options' ),
        'rewrite'           => false,
    );

    register_taxonomy(
        'event_type',
        array( 'event' ),
        $args
    );

}

add_action(
    'init',
    'b2b_register_event_type_taxonomy'
);

const B2B_EVENTS_VERSION = 1;

/** Seed the PRD's suggested event types once, only while the list is empty. */
function b2b_setup_events() {
    if ( ! current_user_can( 'manage_options' ) || (int) get_option( 'b2b_events_version' ) >= B2B_EVENTS_VERSION ) {
        return;
    }
    if ( ! get_terms( array( 'taxonomy' => 'event_type', 'hide_empty' => false, 'number' => 1, 'fields' => 'ids' ) ) ) {
        $types = apply_filters( 'b2b_default_event_types', array( 'Trade fair', 'Conference', 'Business forum', 'Workshop', 'Networking event', 'Other' ) );
        foreach ( $types as $type ) {
            wp_insert_term( $type, 'event_type' );
        }
    }
    update_option( 'b2b_events_version', B2B_EVENTS_VERSION, false );
}
add_action( 'admin_init', 'b2b_setup_events', 5 );
