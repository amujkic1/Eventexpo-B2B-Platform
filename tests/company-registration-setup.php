<?php
/** Local regression check; run with the seeded localadmin and organizer accounts. */
if ( 'local' !== wp_get_environment_type() || ! function_exists( 'UM' ) ) {
    throw new RuntimeException( 'Run only in the local WordPress environment with Ultimate Member active.' );
}
$check = static function ( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    echo 'PASS: ' . $label . "\n";
};

$page_id = (int) UM()->config()->permalinks['register'];
$form_id = (int) get_option( 'um_core_forms' )['register'];
$reset = static function () use ( $page_id ) {
    wp_update_post( array( 'ID' => $page_id, 'post_name' => 'register-2' ) );
    delete_option( 'b2b_company_registration_configured' );
    delete_option( 'b2b_company_registration_version' );
};
$reset();
foreach ( array( 0, get_user_by( 'login', 'organizer' )->ID ) as $user_id ) {
    wp_set_current_user( $user_id );
    b2b_update_company_registration_page();
    if ( 'register-2' !== get_post_field( 'post_name', $page_id ) ) {
        throw new RuntimeException( 'An unauthorized user changed the signup configuration.' );
    }
}
$check( true, 'anonymous users and company accounts cannot run the setup' );

wp_set_current_user( get_user_by( 'login', 'localadmin' )->ID );
$conflict_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish',
    'post_title' => 'Disposable signup slug conflict', 'post_name' => 'register-company' ) );
try {
    b2b_update_company_registration_page();
    $check( 'register-2' === get_post_field( 'post_name', $page_id ) && ! get_option( 'b2b_company_registration_version' ),
        'occupied URL leaves the assigned registration page untouched' );
} finally {
    wp_delete_post( $conflict_id, true );
}

b2b_update_company_registration_page();
$check( 'register-company' === get_post_field( 'post_name', $page_id )
    && B2B_SIGNUP_FORM_VERSION === (int) get_option( 'b2b_company_registration_version' )
    && $form_id === (int) get_option( 'b2b_company_signup_form_id' ), 'administrator setup renames the page and records the form version' );

$fields = get_post_meta( $form_id, '_um_custom_fields', true );
$required = array( 'company_name', 'company_tax_id', 'company_industry', 'country', 'company_city',
    'first_name', 'last_name', 'user_email', 'phone_number', 'user_password', 'b2b_terms' );
foreach ( $required as $key ) {
    $check( ! empty( $fields[ $key ]['required'] ), $key . ' is required' );
}
foreach ( array( 'company_website', 'company_description' ) as $key ) {
    $check( isset( $fields[ $key ] ) && empty( $fields[ $key ]['required'] ), $key . ' is optional' );
}
$check( ! isset( $fields['user_login'] ), 'the username field is removed; accounts log in by email' );
$check( ! empty( $fields['user_password']['force_confirm_pass'] ), 'password confirmation is required' );
$check( 'b2b_email_validation' === ( $fields['user_email']['custom_validate'] ?? '' ), 'business email uses the EventExpo validator' );
$check( b2b_industry_options() === $fields['company_industry']['options'], 'industry options come from the Industry taxonomy' );
$check( B2B_COMPANY_ROLE === get_post_meta( $form_id, '_um_register_role', true ), 'new accounts receive the company role' );

try {
    $customized_fields = $fields;
    $customized_fields['user_email']['label'] = 'Administrator customization';
    update_post_meta( $form_id, '_um_custom_fields', wp_slash( $customized_fields ) );
    b2b_update_company_registration_page();
    $check( 'Administrator customization' === get_post_meta( $form_id, '_um_custom_fields', true )['user_email']['label'],
        'a completed setup does not repeat or overwrite later administrator changes' );

    // A site configured by version 1 is upgraded once, without renaming the page again.
    delete_option( 'b2b_company_registration_version' );
    update_option( 'b2b_company_registration_configured', 1 );
    b2b_update_company_registration_page();
    $upgraded = get_post_meta( $form_id, '_um_custom_fields', true );
    $check( 'Business email' === $upgraded['user_email']['label'] && isset( $upgraded['company_tax_id'] )
        && 'register-company' === get_post_field( 'post_name', $page_id ), 'a version 1 site is upgraded to the PRD form' );
} finally {
    update_post_meta( $form_id, '_um_custom_fields', wp_slash( $fields ) );
    update_option( 'b2b_company_registration_version', B2B_SIGNUP_FORM_VERSION, false );
}
