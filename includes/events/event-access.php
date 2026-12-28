<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/*
 * Event visibility (PRD §9.1): published events are visible to registered
 * companies and administrators; unpublished events to administrators only.
 * Anonymous visitors are sent to log in. Events have no REST routes (see
 * events.php) and are kept out of search, feeds, sitemaps and embeds.
 */

/** A registered company: the company role, or an account that owns its linked company. */
function b2b_user_is_company( $user_id ) {
    $user = get_userdata( $user_id );
    if ( ! $user || ! b2b_company_account_has_access( $user_id ) ) {
        return false;
    }
    if ( in_array( B2B_COMPANY_ROLE, (array) $user->roles, true ) ) {
        return true;
    }
    $company_id = (int) get_user_meta( $user_id, 'company_id', true );
    return $company_id && 'company' === get_post_type( $company_id ) && (int) get_post_field( 'post_author', $company_id ) === (int) $user_id;
}

function b2b_user_can_view_events( $user_id ) {
    $allowed = $user_id && ( user_can( $user_id, 'manage_options' ) || b2b_user_is_company( $user_id ) );
    return (bool) apply_filters( 'b2b_user_can_view_events', $allowed, (int) $user_id );
}

/** Companies see published events (including cancelled ones); administrators see every event. */
function b2b_user_can_view_event( $user_id, $event_id ) {
    if ( 'event' !== get_post_type( $event_id ) ) {
        return false;
    }
    if ( b2b_user_can_manage_event( $user_id, $event_id ) ) {
        return true;
    }
    return 'publish' === get_post_status( $event_id ) && b2b_user_can_view_events( $user_id );
}

/** True when the main query asks for events (single, archive, feed or embed). */
function b2b_is_event_request() {
    if ( is_singular( 'event' ) || is_post_type_archive( 'event' ) ) {
        return true;
    }
    $types = (array) get_query_var( 'post_type' );
    return in_array( 'event', $types, true );
}

function b2b_event_login_url( $redirect_to ) {
    $login = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
    if ( ! $login ) { return wp_login_url( $redirect_to ); }
    return '' === (string) $redirect_to ? $login : add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $login );
}

function b2b_guard_event_requests() {
    if ( ! b2b_is_event_request() ) {
        return;
    }
    nocache_headers();
    $user_id = get_current_user_id();
    // Event feeds are never offered, whoever asks.
    if ( is_feed() ) {
        b2b_event_not_found();
        return;
    }
    if ( is_singular( 'event' ) ? b2b_user_can_view_event( $user_id, get_queried_object_id() ) : b2b_user_can_view_events( $user_id ) ) {
        return;
    }
    if ( ! $user_id && is_singular( 'event' ) && ! is_embed() ) {
        wp_safe_redirect( b2b_event_login_url( get_permalink( get_queried_object_id() ) ) );
        exit;
    }
    b2b_event_not_found();
}
add_action( 'template_redirect', 'b2b_guard_event_requests', 1 );

/**
 * Answer with the theme's 404 page. set_404() keeps the feed and embed flags, so
 * they are cleared and the queried events removed; otherwise those templates print them.
 */
function b2b_event_not_found() {
    global $wp_query, $post;
    $wp_query->set_404();
    $wp_query->is_feed  = false;
    $wp_query->is_embed = false;
    $wp_query->posts    = array();
    $wp_query->post     = null;
    $wp_query->post_count = 0;
    $wp_query->queried_object = null;
    $wp_query->queried_object_id = 0;
    $post = null;
    status_header( 404 );
}

/** Embeds are rendered without the viewer's session, so events are never embedded. */
function b2b_block_event_oembed( $post_id ) {
    return $post_id && 'event' === get_post_type( $post_id ) && ! b2b_user_can_view_event( get_current_user_id(), $post_id ) ? 0 : $post_id;
}
add_filter( 'oembed_request_post_id', 'b2b_block_event_oembed' );

function b2b_remove_events_from_sitemaps( $post_types ) {
    unset( $post_types['event'] );
    return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'b2b_remove_events_from_sitemaps' );
