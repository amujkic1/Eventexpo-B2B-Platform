<?php
/** Remove the retired in-app notification data and generated pages on an admin visit. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_remove_retired_notification_content( $content ) {
    // Use an explicit regex: has_shortcode() ignores unregistered shortcodes.
    return preg_replace_callback( '/' . get_shortcode_regex( array( 'b2b_notifications' ) ) . '/s', static function ( $match ) {
        return '[' === $match[1] && ']' === $match[6] ? $match[0] : '';
    }, $content );
}

function b2b_retire_in_app_notifications() {
    if ( ! current_user_can( 'manage_options' ) || 1 === (int) get_option( 'b2b_in_app_notifications_removed' ) ) { return; }
    $pages = get_posts( array(
        'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
        'posts_per_page' => -1, 's' => '[b2b_notifications',
    ) );
    foreach ( $pages as $page ) {
        $content = b2b_remove_retired_notification_content( $page->post_content );
        if ( $content === $page->post_content ) { continue; }
        if ( '' === trim( $content ) ) {
            if ( ! wp_trash_post( $page->ID ) ) { return; }
        } elseif ( is_wp_error( wp_update_post( array( 'ID' => $page->ID, 'post_content' => wp_slash( $content ) ), true ) ) ) {
            return;
        }
    }
    global $wpdb;
    if ( false === $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'b2b_notifications' ) ) ) { return; }
    delete_option( 'b2b_notification_schema' );
    update_option( 'b2b_in_app_notifications_removed', 1, false );
}
add_action( 'admin_init', 'b2b_retire_in_app_notifications', 5 );
