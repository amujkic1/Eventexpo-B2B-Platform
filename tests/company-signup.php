<?php
/** Local checks for company signup services (PRD §4.2). Creates and removes its own fixtures. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! function_exists( 'UM' ) ) {
    throw new RuntimeException( 'Local WP-CLI tests with Ultimate Member only.' );
}
$check = static function ( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    WP_CLI::log( 'PASS: ' . $label );
};
$users = array(); $companies = array(); $mail = array();
$new_user = static function ( array $meta = array(), $role = B2B_COMPANY_ROLE ) use ( &$users ) {
    $tag = wp_generate_uuid4();
    $id = wp_insert_user( array( 'user_login' => 'ee-signup-' . $tag, 'user_email' => 'ee-signup-' . $tag . '@example.com',
        'user_pass' => wp_generate_password(), 'role' => $role ) );
    if ( is_wp_error( $id ) ) { throw new RuntimeException( 'Could not create fixture user.' ); }
    $users[] = $id;
    foreach ( $meta as $key => $value ) { update_user_meta( $id, $key, $value ); }
    return $id;
};
$capture = static function ( $result, $args ) use ( &$mail ) { $mail[] = $args; return true; };
add_filter( 'pre_wp_mail', $capture, 99, 2 );
$tax = 'TEST' . strtoupper( substr( md5( wp_generate_uuid4() ), 0, 10 ) );
$industry = get_terms( array( 'taxonomy' => 'industry', 'hide_empty' => false, 'number' => 1 ) )[0];

try {
    $check( 'BA4200123450007' === b2b_normalize_tax_id( ' ba-4200 1234.5000/7 ' ), 'tax IDs are compared without spaces, punctuation or case' );
    $check( b2b_is_valid_tax_id( 'BA12345' ) && ! b2b_is_valid_tax_id( '1234' ) && ! b2b_is_valid_tax_id( str_repeat( '1', 21 ) ),
        'tax IDs must have 5 to 20 letters or digits' );

    $owner = $new_user( array( 'company_name' => 'Signup fixture company', 'company_tax_id' => strtolower( $tax ),
        'company_industry' => wp_specialchars_decode( $industry->name ), 'country' => 'Bosnia and Herzegovina',
        'company_city' => 'Sarajevo', 'company_website' => 'https://example.com', 'company_description' => 'Fixture description',
        'phone_number' => '+38761000000' ) );
    $company_id = b2b_create_company_after_registration( $owner );
    $companies[] = $company_id;
    $data = b2b_get_company_data( $company_id );
    $check( ! is_wp_error( $company_id ) && 'Signup fixture company' === get_the_title( $company_id )
        && 'Fixture description' === $data['company']->post_content, 'company name and description come from signup' );
    $check( $tax === $data['tax_id'] && 'https://example.com' === $data['website'] && 'Sarajevo' === $data['city']
        && 'Bosnia and Herzegovina' === $data['country'] && '+38761000000' === $data['phone']
        && get_userdata( $owner )->user_email === $data['email'], 'tax ID, website, location, phone and email reach the company' );
    $check( array( $industry->term_id ) === wp_get_post_terms( $company_id, 'industry', array( 'fields' => 'ids' ) ),
        'the selected industry is assigned, including names with an ampersand' );
    $check( $company_id === b2b_create_company_after_registration( $owner ), 'company creation stays idempotent' );
    $check( $company_id === b2b_find_company_by_tax_id( $tax ) && 0 === b2b_find_company_by_tax_id( $tax, $company_id ),
        'a registered tax ID is found, and a company can be excluded from the search' );

    $duplicate = $new_user( array( 'company_name' => 'Duplicate fixture', 'company_tax_id' => $tax ) );
    $result = b2b_create_company_after_registration( $duplicate );
    $check( is_wp_error( $result ) && 'duplicate_tax_id' === $result->get_error_code() && ! get_user_meta( $duplicate, 'company_id', true ),
        'a second company with the same tax ID is refused at creation' );

    $mail = array();
    b2b_record_company_setup_result( $duplicate, $result );
    $check( 'duplicate_tax_id' === get_user_meta( $duplicate, 'b2b_company_setup_error', true ) && 1 === count( $mail )
        && get_option( 'admin_email' ) === $mail[0]['to'] && false === strpos( $mail[0]['message'], 'Duplicate fixture' ),
        'a failed setup is recorded and administrators are told with IDs and codes only' );
    update_user_meta( $duplicate, 'company_tax_id', $tax . 'X' );
    $retry = b2b_create_company_after_registration( $duplicate );
    $companies[] = $retry;
    b2b_record_company_setup_result( $duplicate, $retry );
    $check( ! is_wp_error( $retry ) && '' === get_user_meta( $duplicate, 'b2b_company_setup_error', true ), 'a retry clears the failure' );

    $legacy = $new_user( array( 'company_name' => 'Legacy subscriber company' ), 'subscriber' );
    $legacy_company = b2b_create_company_after_registration( $legacy );
    $companies[] = $legacy_company;
    $plain = $new_user( array(), 'subscriber' );
    wp_set_current_user( get_user_by( 'login', 'localadmin' )->ID );
    delete_option( 'b2b_company_accounts_version' );
    b2b_setup_company_accounts();
    $check( in_array( B2B_COMPANY_ROLE, get_userdata( $legacy )->roles, true ) && in_array( 'subscriber', get_userdata( $plain )->roles, true ),
        'subscribers who own a company move to the company role; others are untouched' );
    $role = get_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta' );
    $check( 'checkmail' === $role['_um_status'] && empty( $role['_um_login_email_activate'] ) && UM()->options()->get( 'checkmail_email_on' ),
        'company accounts require email verification and remain logged out until administrator approval' );
    $check( b2b_company_login_redirect( '/wp-admin/', '', get_userdata( $owner ) ) === b2b_page_url( 'b2b_dashboard', 'b2b-dashboard' ),
        'company accounts are redirected to the dashboard after login' );

    $stale = $new_user( array( 'company_name' => 'Stale unverified', 'account_status' => 'awaiting_email_confirmation', 'b2b_signup_version' => '2' ) );
    $stale_company = b2b_create_company_after_registration( $stale );
    $recent = $new_user( array( 'account_status' => 'awaiting_email_confirmation', 'b2b_signup_version' => '2' ) );
    $old_signup = $new_user( array( 'account_status' => 'awaiting_email_confirmation' ) );
    foreach ( array( $stale, $old_signup ) as $id ) {
        wp_update_user( array( 'ID' => $id, 'user_registered' => gmdate( 'Y-m-d H:i:s', time() - 9 * DAY_IN_SECONDS ) ) );
    }
    b2b_cleanup_unverified_accounts();
    $check( ! get_userdata( $stale ) && ! get_post( $stale_company ), 'unverified signups older than 7 days are removed with their company' );
    $check( get_userdata( $recent ) && get_userdata( $old_signup ), 'recent signups and accounts from before this release are kept' );
} finally {
    remove_filter( 'pre_wp_mail', $capture, 99 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $companies as $id ) { if ( $id && ! is_wp_error( $id ) ) { wp_delete_post( $id, true ); } }
    foreach ( $users as $id ) { if ( get_userdata( $id ) ) { wp_delete_user( $id ); } }
}
