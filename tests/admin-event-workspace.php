<?php
/** Local regression: admin-only event screens, routing and historical data. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local tests only.' ); }
$check = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } WP_CLI::log( 'PASS: ' . $label ); };
$admin = get_user_by( 'login', 'localadmin' )->ID;
$original_user = get_current_user_id(); $original_get = $_GET; $original_post = $_POST;
$original_method = $_SERVER['REQUEST_METHOD'] ?? null;
$event = 0; $other = 0; $registration = 0;
try {
    $event = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Admin workspace fixture' ) );
    $other = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'draft', 'post_title' => 'Other admin event' ) );
    $check( ! shortcode_exists( 'b2b_manage_event' ) && ! function_exists( 'b2b_manage_event_shortcode' ), 'frontend management shortcode and controller are retired' );
    foreach ( array( 'companies', 'historical', 'fields', 'meetings' ) as $section ) {
        $url = b2b_get_admin_event_url( $event, $section ); parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $args );
        $check( str_starts_with( $url, admin_url() ) && $args['section'] === $section && (int) $args['event_id'] === $event, 'canonical admin URL: ' . $section );
        $_GET = $args;
        $check( b2b_admin_event_section() === $section, 'admin screen selects the intended section: ' . $section );
    }
    $check( b2b_get_manage_event_url( $event ) === b2b_get_admin_event_url( $event ), 'legacy URL helper targets registered companies in WP Admin' );
    $url = b2b_admin_event_return_url( $event, 'meetings', array( 'meeting_status' => 'accepted', 'meeting_page' => '2', 'meeting_type' => array( 'bad' ), 'redirect_to' => 'https://example.com', 'page' => 'evil' ) );
    parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $args );
    $check( 'accepted' === $args['meeting_status'] && '2' === $args['meeting_page'] && ! isset( $args['redirect_to'] ) && ! isset( $args['meeting_type'] ) && 'b2b-event-meetings' === $args['page'], 'action return URL preserves list filters and rejects unrelated or non-scalar input' );
    wp_set_current_user( $admin );
    $identity = b2b_attendee_email_field_name( $event );
    $registration = b2b_save_unique_registration( $event, array( $identity => 'admin-workspace-' . wp_generate_uuid4() . '@example.test' ) );
    $check( ! is_wp_error( $registration ), 'historical fixture saved' );
    foreach ( array( 'companies', 'historical', 'fields', 'meetings' ) as $section ) {
        parse_str( wp_parse_url( b2b_get_admin_event_url( $event, $section ), PHP_URL_QUERY ), $_GET );
        ob_start(); b2b_admin_event_page(); $html = ob_get_clean();
        $check( str_contains( $html, 'Admin workspace fixture' ) && str_contains( $html, 'nav-tab-active' ) && ! str_contains( $html, 'ee-app' ) && ! str_contains( $html, '/manage-event/' ), 'native admin section renders without the app shell: ' . $section );
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array( 'b2b_update_registration_status' => '1', 'registration_id' => $registration, 'new_status' => 'approved', 'b2b_status_nonce' => wp_create_nonce( 'b2b_update_registration_' . $registration ) );
    b2b_handle_registration_status_request( $other );
    $check( 'pending' === get_post_meta( $registration, 'registration_status', true ) && ! $GLOBALS['b2b_registration_status_updated'], 'a valid nonce cannot change a registration belonging to another event' );
    $_POST['b2b_status_nonce'] = 'forged'; b2b_handle_registration_status_request( $event );
    $check( 'pending' === get_post_meta( $registration, 'registration_status', true ), 'forged historical status nonce cannot write' );
    wp_set_current_user( 0 ); $_POST['b2b_status_nonce'] = wp_create_nonce( 'b2b_update_registration_' . $registration );
    b2b_handle_registration_status_request( $event );
    $check( 'pending' === get_post_meta( $registration, 'registration_status', true ), 'status handler itself denies guests' );
    $before = get_post_meta( $event, 'registration_fields', true );
    $_POST = array( 'b2b_field_action' => 'add', 'field_label' => 'Forbidden field', 'field_type' => 'text' );
    b2b_handle_registration_field_request();
    $check( $before === get_post_meta( $event, 'registration_fields', true ), 'retired frontend field handler cannot write outside WP Admin' );
    wp_set_current_user( $admin );
    $actions = apply_filters( 'post_row_actions', array(), get_post( $event ) );
    $check( str_contains( $actions['b2b_registrations'], 'b2b-event-registrations' ) && str_contains( $actions['b2b_meetings'], 'b2b-event-meetings' ), 'native event rows link to registrations and meetings' );
} finally {
    global $wpdb;
    if ( is_int( $registration ) && $registration ) { wp_delete_post( $registration, true ); }
    if ( $event ) { $wpdb->delete( b2b_email_table(), array( 'event_id' => $event ) ); wp_delete_post( $event, true ); }
    if ( $other ) { wp_delete_post( $other, true ); }
    $_GET = $original_get; $_POST = $original_post;
    if ( null === $original_method ) { unset( $_SERVER['REQUEST_METHOD'] ); } else { $_SERVER['REQUEST_METHOD'] = $original_method; }
    unset( $GLOBALS['b2b_registration_status_updated'] ); wp_set_current_user( $original_user );
}
