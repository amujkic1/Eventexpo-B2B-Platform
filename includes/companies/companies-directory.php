<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Retired shortcode: keep existing pages from exposing raw shortcode text. */
function b2b_companies_directory() {
    return b2b_render_app( 'shared/message', array( 'message' => __( 'The company directory is no longer available.', 'eventexpo' ) ) );
}
add_shortcode( 'b2b_companies_directory', 'b2b_companies_directory' );

add_action( 'template_redirect', function () {
    $page = get_queried_object();
    if ( is_page() && $page instanceof WP_Post && has_shortcode( $page->post_content, 'b2b_companies_directory' ) ) {
        status_header( 410 );
        nocache_headers();
    }
    if ( is_page() && $page instanceof WP_Post && has_shortcode( $page->post_content, 'b2b_manage_event' ) && ! current_user_can( 'manage_options' ) ) {
        status_header( 403 );
        nocache_headers();
    }
    if ( is_user_logged_in() && b2b_is_app_page() ) { nocache_headers(); }
} );
