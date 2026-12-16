<?php
/** Local regression checks for retirement of the former notification feature. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local tests only.' ); }
$check = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } WP_CLI::log( 'PASS: ' . $label ); };
global $wpdb;
$previous_user = get_current_user_id(); $pages = array();
$table = $wpdb->prefix . 'b2b_notifications';
$exists = static function () use ( $wpdb, $table ) { return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; };
$tag = wp_generate_uuid4();
$block_trash = null; $fail_drop = null;
try {
    foreach ( array( 'b2b_add_notification', 'b2b_get_notifications', 'b2b_mark_notifications_read', 'b2b_count_unread_notifications', 'b2b_install_notifications', 'b2b_notification_table' ) as $function ) {
        $check( ! function_exists( $function ), 'retired API is absent: ' . $function );
    }
    $check( ! shortcode_exists( 'b2b_notifications' ) && ! isset( b2b_company_pages()['b2b_notifications'] ), 'notification shortcode and automatic page setup are removed' );
    foreach ( array( 'admin_post_b2b_open_notification', 'admin_post_nopriv_b2b_open_notification', 'admin_post_b2b_read_all_notifications' ) as $hook ) {
        $check( ! has_action( $hook ), 'retired action has no handler: ' . $hook );
    }
    $wpdb->query( $wpdb->prepare( 'CREATE TABLE IF NOT EXISTS %i (id bigint unsigned NOT NULL)', $table ) );
    update_option( 'b2b_notification_schema', 2 ); delete_option( 'b2b_in_app_notifications_removed' );
    $content = '<p>Keep this company information.</p>' . "\n" . '[b2b_notifications]' . "\n" . '[b2b_events]';
    foreach ( array( 'only' => '[b2b_notifications page_size="20"]', 'mixed' => $content, 'escaped' => '[[b2b_notifications]]', 'other' => 'Unrelated content' ) as $key => $value ) {
        $pages[ $key ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Retired notification fixture ' . $tag . ' ' . $key, 'post_content' => wp_slash( $value ) ) );
    }
    wp_set_current_user( 0 ); b2b_retire_in_app_notifications();
    $check( $exists() && ! get_option( 'b2b_in_app_notifications_removed' ) && 'publish' === get_post_status( $pages['only'] ), 'guests cannot trigger data or page cleanup' );
    wp_set_current_user( get_user_by( 'login', 'localadmin' )->ID );
    $block_trash = static function ( $result, $post ) use ( $pages ) { return $post->ID === $pages['only'] ? false : $result; };
    add_filter( 'pre_trash_post', $block_trash, 10, 2 );
    b2b_retire_in_app_notifications();
    $check( $exists() && ! get_option( 'b2b_in_app_notifications_removed' ), 'page retirement failure leaves cleanup retryable and retains history' );
    remove_filter( 'pre_trash_post', $block_trash, 10 );
    $fail_drop = static function ( $sql ) use ( $tag ) { return str_starts_with( $sql, 'DROP TABLE IF EXISTS' ) ? 'SELECT * FROM missing_retirement_fixture_' . str_replace( '-', '', $tag ) : $sql; };
    add_filter( 'query', $fail_drop ); $suppressed = $wpdb->suppress_errors( true );
    try { b2b_retire_in_app_notifications(); } finally { $wpdb->suppress_errors( $suppressed ); remove_filter( 'query', $fail_drop ); }
    $check( $exists() && ! get_option( 'b2b_in_app_notifications_removed' ) && 2 === (int) get_option( 'b2b_notification_schema' ), 'failed table cleanup does not record completion or discard the old schema marker' );
    b2b_retire_in_app_notifications();
    $check( ! $exists() && false === get_option( 'b2b_notification_schema' ) && 1 === (int) get_option( 'b2b_in_app_notifications_removed' ), 'successful cleanup removes history and its schema marker' );
    $check( 'trash' === get_post_status( $pages['only'] ), 'standalone legacy notification pages are trashed' );
    $check( 'publish' === get_post_status( $pages['mixed'] ) && str_replace( '[b2b_notifications]', '', $content ) === get_post_field( 'post_content', $pages['mixed'] ), 'shared pages retain their content and other shortcodes' );
    $check( '[[b2b_notifications]]' === get_post_field( 'post_content', $pages['escaped'] ) && 'Unrelated content' === get_post_field( 'post_content', $pages['other'] ), 'escaped examples and unrelated pages remain intact' );
    $queries = $wpdb->num_queries; b2b_retire_in_app_notifications();
    $check( $queries === $wpdb->num_queries, 'completed cleanup performs no further database work' );
    $html = b2b_render_app( 'shared/message', array( 'message' => 'Retirement fixture' ) );
    $check( ! str_contains( $html, 'ee-bell' ) && ! str_contains( $html, 'b2b_notifications' ), 'the authenticated app header has no notification UI' );
} finally {
    if ( $block_trash ) { remove_filter( 'pre_trash_post', $block_trash, 10 ); }
    if ( $fail_drop ) { remove_filter( 'query', $fail_drop ); }
    foreach ( $pages as $id ) { wp_delete_post( $id, true ); }
    wp_set_current_user( $previous_user );
}
