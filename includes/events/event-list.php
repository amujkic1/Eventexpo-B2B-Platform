<?php
/**
 * [b2b_events]: published events for registered companies and administrators
 * (REG-01, REG-02). Lists events that have not ended, soonest first, 12 per page
 * (NFR-11), filtered by event type and a start-date range.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const B2B_EVENTS_PER_PAGE = 12;

/** Read the list filters from the query string; invalid values are dropped. */
function b2b_event_list_filters( array $source ) {
    $date = static function ( $key ) use ( $source ) {
        $value = isset( $source[ $key ] ) ? sanitize_text_field( wp_unslash( $source[ $key ] ) ) : '';
        return b2b_parse_event_datetime( $value, '00:00' ) ? $value : '';
    };
    $type = isset( $source['event_type'] ) ? absint( $source['event_type'] ) : 0;
    return array(
        'type' => $type && term_exists( $type, 'event_type' ) ? $type : 0,
        'from' => $date( 'from' ),
        'to'   => $date( 'to' ),
        'page' => isset( $source['pg'] ) ? max( 1, (int) $source['pg'] ) : 1,
    );
}

/** One page of events that have not ended, soonest first. */
function b2b_query_event_list( array $filters, $now = null ) {
    $now  = null === $now ? time() : (int) $now;
    $meta = array(
        'relation' => 'AND',
        // Only events with complete Phase 2 dates are listed.
        'start' => array( 'key' => '_b2b_start_ts', 'type' => 'NUMERIC', 'compare' => 'EXISTS' ),
        array( 'key' => '_b2b_end_ts', 'value' => $now, 'type' => 'NUMERIC', 'compare' => '>' ),
    );
    if ( $filters['from'] ) {
        $meta[] = array( 'key' => '_b2b_start_ts', 'value' => b2b_parse_event_datetime( $filters['from'], '00:00' )->getTimestamp(), 'type' => 'NUMERIC', 'compare' => '>=' );
    }
    if ( $filters['to'] ) {
        $meta[] = array( 'key' => '_b2b_start_ts', 'value' => b2b_parse_event_datetime( $filters['to'], '00:00' )->modify( '+1 day' )->getTimestamp(), 'type' => 'NUMERIC', 'compare' => '<' );
    }
    $args = array(
        'post_type'      => 'event',
        'post_status'    => 'publish',
        'posts_per_page' => B2B_EVENTS_PER_PAGE,
        'paged'          => $filters['page'],
        'meta_query'     => $meta,
        'orderby'        => array( 'start' => 'ASC', 'ID' => 'ASC' ),
    );
    if ( $filters['type'] ) {
        $args['tax_query'] = array( array( 'taxonomy' => 'event_type', 'terms' => $filters['type'] ) );
    }
    return new WP_Query( $args );
}

/** Everything a card or the event page needs to show for one event. */
function b2b_event_summary( $event_id, $user_id ) {
    $data    = b2b_get_event_data( $event_id );
    $formats = b2b_event_formats();
    $types   = get_the_terms( $event_id, 'event_type' );
    return array(
        'id'           => $event_id,
        'title'        => get_the_title( $event_id ),
        'url'          => get_permalink( $event_id ),
        'type'         => $types && ! is_wp_error( $types ) ? b2b_term_name( $types[0] ) : '',
        'short'        => $data['short_description'],
        'date_label'   => b2b_format_event_range( $data['start_at'], $data['end_at'] ),
        'date_short'   => b2b_format_event_span( $data['start_at'], $data['end_at'] ),
        'image'        => has_post_thumbnail( $event_id ) ? get_the_post_thumbnail( $event_id, 'medium_large', array( 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(max-width: 760px) 100vw, 240px' ) ) : '',
        'date_parts'   => b2b_date_parts( $data['start_date'] ),
        'format'       => $data['format'],
        'format_label' => $formats[ $data['format'] ] ?? '',
        'location'     => 'online' === $data['format'] ? __( 'Online', 'eventexpo' ) : implode( ', ', array_filter( array( $data['city'], $data['country'] ) ) ),
        'deadline'     => $data['registration_deadline'] ? b2b_format_event_range( $data['registration_deadline'], '' ) : '',
        'max'          => $data['max_companies'],
        'registration' => b2b_event_registration_state( $event_id, $user_id ),
    );
}

function b2b_events_list() {
    $user_id = get_current_user_id();
    if ( ! b2b_user_can_view_events( $user_id ) ) {
        // The page itself is guarded too; this covers the shortcode used elsewhere.
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Events are available to registered companies. Please log in.', 'eventexpo' ) ) );
    }
    $filters = b2b_event_list_filters( $_GET );
    $query   = b2b_query_event_list( $filters );
    $events  = array_map( static function ( $event ) use ( $user_id ) {
        return b2b_event_summary( $event->ID, $user_id );
    }, $query->posts );
    $page_url = remove_query_arg( array( 'pg', 'b2b_registration' ) );
    return b2b_render_app( 'events/event-list', array(
        'events'     => $events,
        'filters'    => $filters,
        'types'      => get_terms( array( 'taxonomy' => 'event_type', 'hide_empty' => false ) ),
        'total'      => (int) $query->found_posts,
        'pages'      => (int) $query->max_num_pages,
        'page_url'   => $page_url,
        'notice'     => b2b_registration_result_notice(),
        'is_company' => (bool) b2b_get_user_company_id( $user_id ),
    ), 'events' );
}
add_shortcode( 'b2b_events', 'b2b_events_list' );

/** Shortcode pages for companies: created once each, and guests are sent to log in. */
function b2b_company_pages() {
    return array(
        'b2b_events'           => array( __( 'Events', 'eventexpo' ), 'events' ),
        'b2b_my_registrations' => array( __( 'My registrations', 'eventexpo' ), 'my-registrations' ),
        'b2b_my_meetings' => array( __( 'My meetings', 'eventexpo' ), 'my-meetings' ),
    );
}

function b2b_guard_event_list_page() {
    if ( is_user_logged_in() || ! is_page() ) {
        return;
    }
    $page = get_queried_object();
    foreach ( array_keys( b2b_company_pages() ) as $shortcode ) {
        if ( $page instanceof WP_Post && has_shortcode( $page->post_content, $shortcode ) ) {
            wp_safe_redirect( b2b_event_login_url( get_permalink( $page ) ) );
            exit;
        }
    }
}
add_action( 'template_redirect', 'b2b_guard_event_list_page', 1 );

const B2B_EVENT_LIST_PAGE_VERSION = 3;

/** Create each company page once, unless a page already holds its shortcode. */
function b2b_setup_event_list_page() {
    if ( ! current_user_can( 'manage_options' ) || (int) get_option( 'b2b_event_list_page_version' ) >= B2B_EVENT_LIST_PAGE_VERSION ) {
        return;
    }
    foreach ( b2b_company_pages() as $shortcode => $page ) {
        $existing = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 's' => '[' . $shortcode, 'posts_per_page' => -1 ) );
        $found = array_filter( $existing, static function ( $post ) use ( $shortcode ) {
            return has_shortcode( $post->post_content, $shortcode );
        } );
        if ( ! $found && is_wp_error( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $page[0],
            'post_name' => $page[1], 'post_content' => '[' . $shortcode . ']' ), true ) ) ) {
            return;
        }
    }
    update_option( 'b2b_event_list_page_version', B2B_EVENT_LIST_PAGE_VERSION, false );
}
add_action( 'admin_init', 'b2b_setup_event_list_page', 6 );
