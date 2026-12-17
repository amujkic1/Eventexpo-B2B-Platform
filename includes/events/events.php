<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the Event custom post type.
 */
function b2b_register_event_post_type() {

    $labels = array(
        'name'              => __( 'Events', 'eventexpo' ),
        'singular_name'     => __( 'Event', 'eventexpo' ),
        'search_items'      => __( 'Search Events', 'eventexpo' ),
        'all_items'         => __( 'All Events', 'eventexpo' ),
        'edit_item'         => __( 'Edit Event', 'eventexpo' ),
        'add_new_item'      => __( 'Add New Event', 'eventexpo' ),
        'new_item_name'     => __( 'New Event', 'eventexpo' ),
        'menu_name'         => __( 'Events', 'eventexpo' ),
        // The featured image is the event's cover image on the event page.
        'featured_image'        => __( 'Event image', 'eventexpo' ),
        'set_featured_image'    => __( 'Set event image', 'eventexpo' ),
        'remove_featured_image' => __( 'Remove event image', 'eventexpo' ),
        'use_featured_image'    => __( 'Use as event image', 'eventexpo' ),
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
        'show_in_menu' => 'b2b-overview',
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
        'name'              => __( 'Event Types', 'eventexpo' ),
        'singular_name'     => __( 'Event Type', 'eventexpo' ),
        'search_items'      => __( 'Search Event Types', 'eventexpo' ),
        'all_items'         => __( 'All Event Types', 'eventexpo' ),
        'parent_item'       => __( 'Parent Event Type', 'eventexpo' ),
        'parent_item_colon' => __( 'Parent Event Type:', 'eventexpo' ),
        'edit_item'         => __( 'Edit Event Type', 'eventexpo' ),
        'update_item'       => __( 'Update Event Type', 'eventexpo' ),
        'add_new_item'      => __( 'Add New Event Type', 'eventexpo' ),
        'new_item_name'     => __( 'New Event Type Name', 'eventexpo' ),
        'menu_name'         => __( 'Event Types', 'eventexpo' ),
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
        $types = apply_filters( 'b2b_default_event_types', array( __( 'Trade fair', 'eventexpo' ), __( 'Conference', 'eventexpo' ), __( 'Business forum', 'eventexpo' ), __( 'Workshop', 'eventexpo' ), __( 'Networking event', 'eventexpo' ), __( 'Other', 'eventexpo' ) ) );
        foreach ( $types as $type ) {
            wp_insert_term( $type, 'event_type' );
        }
    }
    update_option( 'b2b_events_version', B2B_EVENTS_VERSION, false );
}
add_action( 'admin_init', 'b2b_setup_events', 5 );
