<?php
/**
 * In-app notifications (PRD §7): one row per recipient, with a read/unread state
 * and a link to the related event. Shown as a bell with the unread count in the
 * header and listed on the [b2b_notifications] page.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const B2B_NOTIFICATION_SCHEMA = 2;
const B2B_NOTIFICATIONS_PER_PAGE = 20;

function b2b_notification_table() {
    global $wpdb;
    return $wpdb->prefix . 'b2b_notifications';
}

function b2b_install_notifications() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = b2b_notification_table();
    dbDelta( "CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        type varchar(40) NOT NULL,
        message text NOT NULL,
        event_id bigint(20) unsigned NOT NULL DEFAULT 0,
        meeting_id bigint(20) unsigned NOT NULL DEFAULT 0,
        is_read tinyint(1) NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY user_unread (user_id,is_read),
        KEY event_id (event_id)
    ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';' );
    $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
    if ( $exists ) {
        update_option( 'b2b_notification_schema', B2B_NOTIFICATION_SCHEMA, false );
    }
    return $exists;
}

function b2b_notifications_ready() {
    return B2B_NOTIFICATION_SCHEMA === (int) get_option( 'b2b_notification_schema' );
}

function b2b_maybe_install_notifications() {
    if ( current_user_can( 'manage_options' ) && ! b2b_notifications_ready() ) {
        b2b_install_notifications();
    }
}
add_action( 'admin_init', 'b2b_maybe_install_notifications', 5 );

/** Store one notification; returns its ID or 0. Messages are plain text. */
function b2b_add_notification( $user_id, $type, $message, $event_id = 0, $meeting_id = 0 ) {
    global $wpdb;
    if ( ! $user_id || ! b2b_notifications_ready() ) {
        return 0;
    }
    $saved = $wpdb->insert( b2b_notification_table(), array(
        'user_id' => (int) $user_id, 'type' => sanitize_key( $type ), 'message' => sanitize_text_field( $message ),
        'event_id' => (int) $event_id, 'meeting_id' => (int) $meeting_id, 'is_read' => 0, 'created_at' => current_time( 'mysql', true ),
    ), array( '%d', '%s', '%s', '%d', '%d', '%d', '%s' ) );
    return $saved ? (int) $wpdb->insert_id : 0;
}

function b2b_count_unread_notifications( $user_id ) {
    global $wpdb;
    if ( ! $user_id || ! b2b_notifications_ready() ) {
        return 0;
    }
    $table = b2b_notification_table();
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE user_id = %d AND is_read = 0", $user_id ) );
}

/** One page of the user's notifications, newest first. */
function b2b_get_notifications( $user_id, $page = 1 ) {
    global $wpdb;
    if ( ! $user_id || ! b2b_notifications_ready() ) {
        return array( 'items' => array(), 'total' => 0, 'pages' => 0 );
    }
    $table = b2b_notification_table();
    $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE user_id = %d", $user_id ) );
    $items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
        $user_id, B2B_NOTIFICATIONS_PER_PAGE, ( max( 1, (int) $page ) - 1 ) * B2B_NOTIFICATIONS_PER_PAGE ) );
    return array( 'items' => $items, 'total' => $total, 'pages' => (int) ceil( $total / B2B_NOTIFICATIONS_PER_PAGE ) );
}

/** Mark one of the user's notifications, or all of them when $id is 0, as read. */
function b2b_mark_notifications_read( $user_id, $id = 0 ) {
    global $wpdb;
    if ( ! $user_id || ! b2b_notifications_ready() ) {
        return 0;
    }
    $table = b2b_notification_table();
    return (int) ( $id
        ? $wpdb->query( $wpdb->prepare( "UPDATE $table SET is_read = 1 WHERE id = %d AND user_id = %d", $id, $user_id ) )
        : $wpdb->query( $wpdb->prepare( "UPDATE $table SET is_read = 1 WHERE user_id = %d AND is_read = 0", $user_id ) ) );
}

/** Opening a notification marks it read, then follows its link. Only the recipient can open it. */
function b2b_handle_open_notification() {
    $list = b2b_page_url( 'b2b_notifications', 'notifications' );
    $id = isset( $_GET['notification'] ) ? absint( $_GET['notification'] ) : 0;
    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        wp_safe_redirect( b2b_event_login_url( $list ) );
        exit;
    }
    if ( ! $id || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'b2b_open_notification_' . $id ) ) {
        wp_safe_redirect( $list );
        exit;
    }
    global $wpdb;
    $table = b2b_notification_table();
    $row = b2b_notifications_ready() ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d AND user_id = %d", $id, $user_id ) ) : null;
    if ( ! $row ) {
        wp_safe_redirect( $list );
        exit;
    }
    b2b_mark_notifications_read( $user_id, $id );
    $target = $row->event_id && b2b_user_can_view_event( $user_id, (int) $row->event_id ) ? get_permalink( (int) $row->event_id ) : $list;
    if ( $row->meeting_id ) { $target = b2b_my_meetings_url( $row->meeting_id ); }
    wp_safe_redirect( $target );
    exit;
}
add_action( 'admin_post_b2b_open_notification', 'b2b_handle_open_notification' );
add_action( 'admin_post_nopriv_b2b_open_notification', 'b2b_handle_open_notification' );

function b2b_handle_read_all_notifications() {
    $list = b2b_page_url( 'b2b_notifications', 'notifications' );
    if ( is_user_logged_in() && isset( $_POST['b2b_notifications_nonce'] )
        && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['b2b_notifications_nonce'] ) ), 'b2b_read_all_notifications' ) ) {
        b2b_mark_notifications_read( get_current_user_id() );
    }
    wp_safe_redirect( $list );
    exit;
}
add_action( 'admin_post_b2b_read_all_notifications', 'b2b_handle_read_all_notifications' );

function b2b_notification_open_url( $id ) {
    return wp_nonce_url( add_query_arg( array( 'action' => 'b2b_open_notification', 'notification' => (int) $id ), admin_url( 'admin-post.php' ) ), 'b2b_open_notification_' . (int) $id );
}

function b2b_notifications_page() {
    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Please log in to see your notifications.', 'eventexpo' ) ) );
    }
    $page = isset( $_GET['pg'] ) ? max( 1, (int) $_GET['pg'] ) : 1;
    $result = b2b_get_notifications( $user_id, $page );
    return b2b_render_app( 'notifications/notifications', array(
        'items'  => $result['items'],
        'total'  => $result['total'],
        'pages'  => $result['pages'],
        'page'   => $page,
        'unread' => b2b_count_unread_notifications( $user_id ),
        'page_url' => remove_query_arg( 'pg' ),
    ), 'notifications' );
}
add_shortcode( 'b2b_notifications', 'b2b_notifications_page' );
