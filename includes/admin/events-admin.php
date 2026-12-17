<?php
/** Event administration lives exclusively in WordPress Admin. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Canonical links; callers never need to know the menu or tab implementation. */
function b2b_get_admin_event_url( $event_id, $section = 'companies' ) {
    $section = in_array( $section, array( 'companies', 'historical', 'fields', 'meetings' ), true ) ? $section : 'companies';
    return add_query_arg( array(
        'page' => 'meetings' === $section ? 'b2b-event-meetings' : 'b2b-event-registrations',
        'event_id' => absint( $event_id ),
        'section' => $section,
    ), admin_url( 'admin.php' ) );
}

/** Keep only supported scalar filters when returning from a successful write. */
function b2b_admin_event_return_url( $event_id, $section, array $source ) {
    $args = array();
    $keys = 'meetings' === $section ? array( 'meeting_status', 'meeting_type', 'meeting_company', 'meeting_page' ) : array( 'company_status', 'registration_search', 'registration_status', 'registration_page' );
    foreach ( $keys as $key ) {
        if ( isset( $source[ $key ] ) && is_string( $source[ $key ] ) ) {
            $args[ $key ] = sanitize_text_field( wp_unslash( $source[ $key ] ) );
        }
    }
    return add_query_arg( $args, b2b_get_admin_event_url( $event_id, $section ) );
}

function b2b_admin_event_section() {
    if ( 'b2b-event-meetings' === b2b_meeting_scalar( $_GET, 'page' ) ) { return 'meetings'; }
    $section = b2b_meeting_scalar( $_GET, 'section' );
    return in_array( $section, array( 'historical', 'fields' ), true ) ? $section : 'companies';
}

// Deny company accounts before Ultimate Member redirects them out of WP Admin.
add_action( 'init', function () {
    if ( is_admin() && is_user_logged_in() && in_array( b2b_meeting_scalar( $_GET, 'page' ), array( 'b2b-event-registrations', 'b2b-event-meetings' ), true ) && ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) );
    }
}, 20 );

/** Runs on load-* before output; field validation failures keep the submitted values. */
function b2b_load_admin_event_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $event_id = absint( b2b_meeting_scalar( $_GET, 'event_id' ) );
    if ( ! $event_id || 'event' !== get_post_type( $event_id ) ) { wp_die( esc_html__( 'Invalid event.', 'eventexpo' ), '', array( 'response' => 404 ) ); }
    if ( ! b2b_user_can_manage_event( get_current_user_id(), $event_id ) ) { wp_die( esc_html__( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    nocache_headers();
    $GLOBALS['title'] = get_the_title( $event_id );
    // The hidden menu container would otherwise override our active parent in menu-header.php.
    remove_submenu_page( '', 'b2b-event-registrations' );
    remove_submenu_page( '', 'b2b-event-meetings' );
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { return; }
    $section = b2b_admin_event_section();
    if ( 'fields' === $section && isset( $_POST['b2b_field_action'] ) ) {
        b2b_handle_registration_field_request();
    } elseif ( 'historical' === $section && isset( $_POST['b2b_update_registration_status'] ) ) {
        $message = b2b_handle_registration_status_request( $event_id );
        if ( ! empty( $GLOBALS['b2b_registration_status_updated'] ) ) {
            wp_safe_redirect( add_query_arg( 'registration_result', 'updated', b2b_admin_event_return_url( $event_id, $section, $_GET ) ), 303 );
            exit;
        }
        $GLOBALS['b2b_admin_event_error'] = $message;
    } else {
        wp_die( esc_html__( 'Forbidden', 'eventexpo' ), '', array( 'response' => 405 ) );
    }
}

add_action( 'admin_menu', function () {
    foreach ( array( 'b2b-event-registrations' => __( 'Registrations', 'eventexpo' ), 'b2b-event-meetings' => __( 'Meetings', 'eventexpo' ) ) as $slug => $title ) {
        $hook = add_submenu_page( '', $title, $title, 'manage_options', $slug, 'b2b_admin_event_page' );
        add_action( 'load-' . $hook, 'b2b_load_admin_event_page' );
        // Event-scoped pages are reached through the native Events list.
    }
    add_submenu_page( 'b2b-overview', __( 'Industries', 'eventexpo' ), __( 'Industries', 'eventexpo' ), 'manage_options', 'edit-tags.php?taxonomy=industry&post_type=company' );
    add_submenu_page( 'b2b-overview', __( 'Event Types', 'eventexpo' ), __( 'Event Types', 'eventexpo' ), 'manage_options', 'edit-tags.php?taxonomy=event_type&post_type=event' );
}, 30 );

add_filter( 'submenu_file', function ( $file ) {
    $screen = get_current_screen();
    if ( $screen && in_array( $screen->taxonomy, array( 'industry', 'event_type' ), true ) ) {
        return 'edit-tags.php?taxonomy=' . $screen->taxonomy . '&post_type=' . ( 'industry' === $screen->taxonomy ? 'company' : 'event' );
    }
    return in_array( b2b_meeting_scalar( $_GET, 'page' ), array( 'b2b-event-registrations', 'b2b-event-meetings' ), true ) ? 'edit.php?post_type=event' : $file;
} );
add_filter( 'parent_file', function ( $file ) {
    $screen = get_current_screen();
    return ( $screen && in_array( $screen->taxonomy, array( 'industry', 'event_type' ), true ) ) || in_array( b2b_meeting_scalar( $_GET, 'page' ), array( 'b2b-event-registrations', 'b2b-event-meetings' ), true ) ? 'b2b-overview' : $file;
} );
add_action( 'admin_menu', function () {
    global $submenu;
    if ( empty( $submenu['b2b-overview'] ) ) { return; }
    $order = array( 'b2b-overview', 'edit.php?post_type=event', 'edit.php?post_type=company', 'b2b-landing', 'edit-tags.php?taxonomy=industry&post_type=company', 'edit-tags.php?taxonomy=event_type&post_type=event' );
    usort( $submenu['b2b-overview'], static function ( $a, $b ) use ( $order ) {
        $first = array_search( $a[2], $order, true ); $second = array_search( $b[2], $order, true );
        return ( false === $first ? 99 : $first ) <=> ( false === $second ? 99 : $second );
    } );
}, 100 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
    if ( 'event' === $post->post_type && 'trash' !== $post->post_status && b2b_user_can_manage_event( get_current_user_id(), $post->ID ) ) {
        $actions['b2b_registrations'] = '<a href="' . esc_url( b2b_get_admin_event_url( $post->ID ) ) . '">' . esc_html__( 'Registrations', 'eventexpo' ) . '</a>';
        $actions['b2b_meetings'] = '<a href="' . esc_url( b2b_get_admin_event_url( $post->ID, 'meetings' ) ) . '">' . esc_html__( 'Meetings', 'eventexpo' ) . '</a>';
    }
    return $actions;
}, 10, 2 );

add_action( 'admin_enqueue_scripts', function () {
    $screen = get_current_screen();
    if ( $screen && ( false !== strpos( $screen->id, 'b2b-event-registrations' ) || false !== strpos( $screen->id, 'b2b-event-meetings' ) ) ) {
        wp_enqueue_style( 'eventexpo-admin', b2b_asset_url( 'css/admin.css' ), array(), filemtime( dirname( __DIR__, 2 ) . '/assets/css/admin.css' ) );
    }
} );

function b2b_admin_event_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $event_id = absint( b2b_meeting_scalar( $_GET, 'event_id' ) );
    if ( ! b2b_user_can_manage_event( get_current_user_id(), $event_id ) ) { wp_die( esc_html__( 'Invalid event.', 'eventexpo' ), '', array( 'response' => 404 ) ); }
    $section = b2b_admin_event_section();
    $data = b2b_get_event_data( $event_id );
    $event = $data['event'];
    $message = $GLOBALS['b2b_admin_event_error'] ?? '';
    $field_failure = $GLOBALS['b2b_field_failure'] ?? array();
    if ( $field_failure ) { $message = $field_failure['message']; }
    $is_error = (bool) $message;
    $field_messages = array( 'added' => __( 'Registration field added successfully.', 'eventexpo' ), 'updated' => __( 'Registration field updated successfully.', 'eventexpo' ), 'deleted' => __( 'Registration field deleted. Historical answers are preserved.', 'eventexpo' ) );
    if ( ! $is_error && 'fields' === $section ) { $message = $field_messages[ b2b_meeting_scalar( $_GET, 'field_result' ) ] ?? ''; }
    if ( ! $is_error && 'historical' === $section && 'updated' === b2b_meeting_scalar( $_GET, 'registration_result' ) ) { $message = __( 'Registration status updated successfully.', 'eventexpo' ); }
    $context = compact( 'event_id', 'event', 'data', 'section', 'message', 'is_error', 'field_failure' );
    if ( 'companies' === $section ) {
        $company_status = b2b_meeting_scalar( $_GET, 'company_status' );
        if ( ! in_array( $company_status, array( 'active', 'paused', 'cancelled', 'all' ), true ) ) { $company_status = 'active'; }
        $company_rows = b2b_get_event_registration_rows( $event_id, 'all' === $company_status ? '' : $company_status );
        $context += compact( 'company_rows', 'company_status' );
    } elseif ( 'historical' === $section ) {
        $registration_search = sanitize_text_field( b2b_meeting_scalar( $_GET, 'registration_search' ) );
        $registration_status = b2b_meeting_scalar( $_GET, 'registration_status' );
        if ( ! in_array( $registration_status, array( 'approved', 'pending', 'rejected' ), true ) ) { $registration_status = ''; }
        $registration_results = b2b_get_event_registrations( $event_id, max( 1, absint( b2b_meeting_scalar( $_GET, 'registration_page' ) ) ), $registration_search, $registration_status );
        $registration_url = add_query_arg( array( 'registration_search' => $registration_search, 'registration_status' => $registration_status, 'registration_page' => $registration_results['page'] ), b2b_get_admin_event_url( $event_id, 'historical' ) );
        $registration_rows = array();
        foreach ( $registration_results['posts'] as $registration ) {
            $registration_rows[] = array( 'id' => $registration->ID, 'date' => get_the_date( 'Y-m-d H:i', $registration ), 'status' => get_post_meta( $registration->ID, 'registration_status', true ), 'answers' => b2b_get_registration_answer_rows( $registration->ID, $event_id ) );
        }
        $context += compact( 'registration_search', 'registration_status', 'registration_results', 'registration_url', 'registration_rows' );
    } elseif ( 'fields' === $section ) {
        $context['registration_fields'] = b2b_get_event_registration_fields( $event_id );
        $context['can_edit_fields'] = b2b_user_can_edit_event( get_current_user_id(), $event_id );
    }
    echo b2b_render_template( 'admin/event-workspace', $context );
}

/** Legacy GET bookmarks are redirects only; retired forms can never write. */
function b2b_redirect_retired_event_management() {
    $path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
    $legacy_path = wp_parse_url( home_url( '/' . trim( apply_filters( 'b2b_manage_event_page_path', 'manage-event' ), '/' ) . '/' ), PHP_URL_PATH );
    $page = get_queried_object();
    $matches = $path && untrailingslashit( $path ) === untrailingslashit( $legacy_path );
    if ( is_page() && $page instanceof WP_Post && preg_match_all( '/' . get_shortcode_regex( array( 'b2b_manage_event' ) ) . '/s', $page->post_content, $shortcodes, PREG_SET_ORDER ) ) {
        foreach ( $shortcodes as $shortcode ) {
            if ( '[' !== $shortcode[1] || ']' !== $shortcode[6] ) { $matches = true; break; }
        }
    }
    if ( ! $matches ) { return; }
    nocache_headers();
    if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) { wp_die( esc_html__( 'Forbidden', 'eventexpo' ), '', array( 'response' => 405 ) ); }
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Access denied.', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $value = b2b_meeting_scalar( $_GET, 'event_id' );
    if ( ! isset( $_GET['event_id'] ) ) { wp_safe_redirect( admin_url( 'edit.php?post_type=event' ), 302 ); exit; }
    if ( ! preg_match( '/^[1-9][0-9]*$/D', $value ) || ! b2b_user_can_manage_event( get_current_user_id(), (int) $value ) ) {
        wp_die( esc_html__( 'Invalid event.', 'eventexpo' ), '', array( 'response' => 404 ) );
    }
    wp_safe_redirect( b2b_get_admin_event_url( (int) $value ), 302 ); exit;
}
add_action( 'template_redirect', 'b2b_redirect_retired_event_management', 0 );
