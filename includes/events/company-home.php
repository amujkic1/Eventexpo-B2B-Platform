<?php
/** Events replaces the retired company dashboard; administrator Overview is separate. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_is_company_dashboard_url( $url ) {
    $id = url_to_postid( $url );
    $page = $id ? get_post( $id ) : null;
    return ( $page && 'page' === $page->post_type && has_shortcode( $page->post_content, 'b2b_dashboard' ) )
        || untrailingslashit( strtok( $url, '?' ) ) === untrailingslashit( home_url( '/b2b-dashboard/' ) );
}

// Preserve old shortcode embeds, but render the event list instead of a dashboard.
add_shortcode( 'b2b_dashboard', 'b2b_events_list' );
add_action( 'template_redirect', function () {
    $page = is_page() ? get_queried_object() : null;
    if ( ! $page instanceof WP_Post || ! has_shortcode( $page->post_content, 'b2b_dashboard' ) ) { return; }
    $events = b2b_page_url( 'b2b_events', 'events' );
    if ( untrailingslashit( get_permalink( $page ) ) !== untrailingslashit( $events ) ) {
        nocache_headers(); wp_safe_redirect( $events ); exit;
    }
}, 0 );

/** Set the company role's default once; runtime filters also cover the first request after deployment. */
function b2b_setup_company_events_home() {
    if ( ! current_user_can( 'manage_options' ) || 1 === (int) get_option( 'b2b_company_events_home_version' ) ) { return; }
    $meta = get_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta', array() );
    if ( is_array( $meta ) ) {
        $meta['_um_after_login'] = 'redirect_url';
        $meta['_um_login_redirect_url'] = b2b_page_url( 'b2b_events', 'events' );
        $meta['_um_url_email_activate'] = b2b_page_url( 'b2b_events', 'events' );
        update_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta', $meta );
    }
    update_option( 'b2b_company_events_home_version', 1, false );
}
add_action( 'admin_init', 'b2b_setup_company_events_home', 30 );
add_filter( 'um_login_redirect_url', function ( $url, $user_id ) {
    $requested = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
    return b2b_company_login_redirect( $url, $requested, get_userdata( $user_id ) );
}, 15, 2 );
