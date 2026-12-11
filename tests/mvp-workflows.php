<?php
/** Local integration checks for administrator-only events and retained history. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    throw new RuntimeException( 'Local WP-CLI tests only.' );
}
$check = static function ( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    WP_CLI::log( 'PASS: ' . $label );
};
$original_user = get_current_user_id();
$user_id = wp_insert_user( array( 'user_login' => 'ee-cleanup-' . wp_generate_uuid4(),
    'user_email' => 'ee-cleanup-' . wp_generate_uuid4() . '@example.com',
    'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
if ( is_wp_error( $user_id ) ) { throw new RuntimeException( 'Could not create fixture user.' ); }
$company_id = 0; $event_id = 0; $registration_id = 0; $mail = array();
$capture = static function ( $result, $args ) use ( &$mail, $check ) {
    global $wpdb;
    $check( '0' === (string) $wpdb->get_var( 'SELECT @@in_transaction' ), 'Mail runs after the transaction' );
    $check( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', 'ee-email-migrate-' . md5( $wpdb->prefix ) ) ), 'Mail runs after releasing the write lock' );
    $mail[] = $args;
    return true;
};
add_filter( 'pre_wp_mail', $capture, 99, 2 );
try {
    update_user_meta( $user_id, 'company_name', 'Cleanup fixture company' );
    $company_id = b2b_create_company_after_registration( $user_id, array() );
    $check( ! is_wp_error( $company_id ) && $company_id === b2b_create_company_after_registration( $user_id, array() ), 'Company creation stays idempotent' );
    wp_set_current_user( $user_id );
    $check( b2b_company_login_redirect( '/wp-admin/', '', get_userdata( $user_id ) ) === b2b_page_url( 'b2b_dashboard', 'b2b-dashboard' ), 'Company login still redirects to its dashboard' );
    $event_id = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Cleanup fixture event' ) );
    update_post_meta( $event_id, 'organizer_company_id', $company_id );
    $admin = get_user_by( 'login', 'localadmin' );
    $check( ! b2b_user_can_manage_event( $user_id, $event_id ) && ! b2b_user_can_edit_event( $user_id, $event_id ), 'Historical organizer ownership grants no access' );
    $check( array() === b2b_get_manageable_events( $user_id ) && array() === b2b_get_manageable_events( 0 ), 'Companies and guests cannot list manageable events' );
    $check( ! user_can( $user_id, 'edit_post', $company_id ) && user_can( $admin->ID, 'edit_post', $company_id ), 'Native company editing is administrator-only; owner uses their profile form' );
    foreach ( array( 'event', 'company', 'event_registration' ) as $type ) {
        $caps = get_post_type_object( $type )->cap;
        $check( ! user_can( $user_id, $caps->create_posts ) && ! user_can( $user_id, 'edit_post', $event_id ), $type . ' native creation is restricted' );
        $check( 'company' === $type ? ! user_can( $admin->ID, $caps->create_posts ) : user_can( $admin->ID, $caps->create_posts ),
            'company' === $type ? 'Company creation stays in signup; the administrator database is read only' : 'Administrator retains native ' . $type . ' creation' );
    }
    $check( ! function_exists( 'b2b_create_event_draft' ) && ! function_exists( 'b2b_submit_event_for_approval' ) && ! function_exists( 'b2b_update_event_details' ), 'Frontend event lifecycle services removed' );
    $check( false === has_action( 'template_redirect', 'b2b_handle_event_registration_request' ) && ! function_exists( 'b2b_render_event_registration_form' ), 'Public registration handler and renderer removed' );
    $check( is_wp_error( b2b_mutate_registration_field( $event_id, 'add', '', array( 'label' => 'Blocked', 'type' => 'text', 'required' => false ) ) ), 'Company cannot edit registration fields' );
    $check( ! get_post_type_object( 'company' )->publicly_queryable && ! get_post_type_object( 'company' )->show_in_rest && ! get_taxonomy( 'industry' )->public, 'Company pages, REST and industry archives are private' );
    $check( false === strpos( b2b_dashboard(), 'Cleanup fixture event' ) && false === strpos( b2b_dashboard(), 'View public profile' ), 'Dashboard exposes no organizer events or public profile links' );
    $check( false === strpos( b2b_companies_directory(), 'Cleanup fixture company' ), 'Retired directory exposes no company data' );

    // Model a saved historical registration; public HTTP writes are disabled.
    $identity = b2b_attendee_email_field_name( $event_id );
    $registration_id = b2b_save_unique_registration( $event_id, array( $identity => 'cleanup-attendee@example.com' ) );
    $check( ! is_wp_error( $registration_id ), 'Legacy storage remains available for controlled integrations' );
    $answers = get_post_meta( $registration_id, 'registration_answers', true );
    $check( is_wp_error( b2b_update_registration_status( $registration_id, 'approved' ) ) && ! $mail, 'Company cannot change historical registration status or send mail' );
    $check( 0 === b2b_get_event_registrations( $event_id )['total'], 'Company cannot read historical registration answers' );
    wp_set_current_user( $admin->ID );
    foreach ( array( 'draft', 'pending', 'publish' ) as $status ) {
        wp_update_post( array( 'ID' => $event_id, 'post_status' => $status ) );
        $check( b2b_user_can_manage_event( $admin->ID, $event_id ) && b2b_user_can_edit_event( $admin->ID, $event_id ), 'Administrator can manage ' . $status . ' events' );
    }
    $check( true === b2b_mutate_registration_field( $event_id, 'add', '', array( 'label' => 'Admin field', 'type' => 'text', 'required' => false ) ), 'Administrator can still edit registration fields' );
    $check( 1 === b2b_get_event_registrations( $event_id )['total'], 'Administrator can read historical registrations' );
    foreach ( array( 'approved', 'rejected', 'pending' ) as $status ) {
        $before = count( $mail );
        $check( true === b2b_update_registration_status( $registration_id, $status ) && $before + 1 === count( $mail ), $status . ' sends one attendee notification' );
        $check( true === b2b_update_registration_status( $registration_id, $status ) && $before + 1 === count( $mail ), 'Unchanged status sends no duplicate mail' );
    }
    $check( 'cleanup-attendee@example.com' === end( $mail )['to'] && $answers === get_post_meta( $registration_id, 'registration_answers', true ), 'Historical answers and attendee recipient are preserved' );
    $fail_mail = static function () { return false; };
    add_filter( 'pre_wp_mail', $fail_mail, 100 );
    try {
        $check( true === b2b_update_registration_status( $registration_id, 'approved' ) && 'approved' === get_post_meta( $registration_id, 'registration_status', true ), 'Mail failure does not undo status changes' );
    } finally { remove_filter( 'pre_wp_mail', $fail_mail, 100 ); }
    $check( (int) $company_id === (int) get_post_meta( $event_id, 'organizer_company_id', true ), 'Historical organizer metadata stays intact' );
    WP_CLI::success( 'Cleanup workflow checks passed.' );
} finally {
    remove_filter( 'pre_wp_mail', $capture, 99 );
    if ( $registration_id && ! is_wp_error( $registration_id ) ) { wp_delete_post( $registration_id, true ); }
    if ( $event_id && ! is_wp_error( $event_id ) ) {
        global $wpdb;
        $wpdb->delete( b2b_email_table(), array( 'event_id' => $event_id ), array( '%d' ) );
        wp_delete_post( $event_id, true );
    }
    if ( $company_id && ! is_wp_error( $company_id ) ) { wp_delete_post( $company_id, true ); }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user( $user_id );
    wp_set_current_user( $original_user );
}
