<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Version of the signup form below; raising it re-applies the form on the next admin visit. */
const B2B_SIGNUP_FORM_VERSION = 2;
const B2B_TERMS_VERSION = '2026-12';

/** The UM registration form assigned to the register page, or 0. */
function b2b_company_signup_form_id() {
    if ( ! function_exists( 'UM' ) ) { return 0; }
    $page_id = (int) ( UM()->config()->permalinks['register'] ?? 0 );
    $page = $page_id ? get_post( $page_id ) : null;
    if ( ! $page || 'page' !== $page->post_type
        || ! preg_match( '/' . get_shortcode_regex( array( 'ultimatemember' ) ) . '/', $page->post_content, $match ) ) {
        return 0;
    }
    $attributes = shortcode_parse_atts( $match[3] );
    $form_id = absint( $attributes['form_id'] ?? 0 );
    if ( 'um_form' !== get_post_type( $form_id ) || 'register' !== get_post_meta( $form_id, '_um_mode', true ) ) {
        return 0;
    }
    return $form_id;
}

/** The PRD §4.2 signup form as Ultimate Member field definitions, in display order. */
function b2b_company_signup_fields() {
    $core = UM()->config()->core_form_meta['register']['_um_custom_fields'];
    $place = static function ( array $field, $row, $position ) {
        return array_merge( $field, array( 'position' => (string) $position, 'in_row' => $row,
            'in_sub_row' => '0', 'in_column' => '1', 'in_group' => '' ) );
    };
    $custom = static function ( $key, $type, $label, $required, array $extra = array() ) {
        return array_merge( array( 'title' => $label, 'metakey' => $key, 'type' => $type, 'label' => $label,
            'required' => $required ? 1 : 0, 'public' => 0, 'editable' => true ), $extra );
    };
    $row = static function ( $id, $heading ) use ( $core ) {
        return array_merge( $core['_um_row_1'], array( 'id' => $id, 'origin' => $id,
            'heading' => 1, 'heading_text' => $heading ) );
    };
    $country = UM()->builtin()->predefined_fields['country'] ?? array( 'title' => __( 'Country', 'eventexpo' ), 'metakey' => 'country',
        'type' => 'select', 'options' => UM()->builtin()->get( 'countries' ) );

    $company = array(
        'company_name' => $custom( 'company_name', 'text', __( 'Company name', 'eventexpo' ), true ),
        'company_tax_id' => $custom( 'company_tax_id', 'text', __( 'Company ID / tax identification number', 'eventexpo' ), true,
            array( 'help' => __( 'Your company registration or tax number. One account is allowed per company.', 'eventexpo' ) ) ),
        'company_industry' => $custom( 'company_industry', 'select', __( 'Industry', 'eventexpo' ), true,
            array( 'options' => b2b_industry_options(), 'placeholder' => __( 'Select industry', 'eventexpo' ) ) ),
        'country' => array_merge( $country, array( 'label' => __( 'Country', 'eventexpo' ), 'placeholder' => __( 'Select country', 'eventexpo' ), 'required' => 1, 'public' => 0 ) ),
        'company_city' => $custom( 'company_city', 'text', __( 'City', 'eventexpo' ), true ),
        'company_website' => $custom( 'company_website', 'url', __( 'Company website', 'eventexpo' ), false,
            array( 'validate' => 'url', 'url_target' => '_blank', 'placeholder' => 'https://example.com' ) ),
        'company_description' => $custom( 'company_description', 'textarea', __( 'Company description', 'eventexpo' ), false,
            array( 'height' => '120px', 'max_chars' => 2000 ) ),
    );
    $representative = array(
        'first_name' => array_merge( $core['first_name'], array( 'label' => __( 'First name', 'eventexpo' ), 'required' => 1 ) ),
        'last_name' => array_merge( $core['last_name'], array( 'label' => __( 'Last name', 'eventexpo' ), 'required' => 1 ) ),
        'user_email' => array_merge( $core['user_email'], array( 'label' => __( 'Business email', 'eventexpo' ), 'required' => 1,
            'validate' => 'custom', 'custom_validate' => 'b2b_email_validation' ) ),
        'phone_number' => $custom( 'phone_number', 'text', __( 'Phone number', 'eventexpo' ), true, array( 'validate' => 'phone_number' ) ),
        'user_password' => array_merge( $core['user_password'], array( 'label' => __( 'Password', 'eventexpo' ), 'required' => 1,
            'force_confirm_pass' => 1, 'label_confirm_pass' => __( 'Confirm password', 'eventexpo' ) ) ),
        'b2b_terms' => $custom( 'b2b_terms', 'checkbox', __( 'Terms and privacy', 'eventexpo' ), true,
            array( 'options' => array( __( 'I accept the terms of use and privacy policy', 'eventexpo' ) ) ) ),
    );

    $fields = array( '_um_row_1' => $row( '_um_row_1', __( 'Company information', 'eventexpo' ) ),
        '_um_row_2' => $row( '_um_row_2', __( 'Company representative', 'eventexpo' ) ) );
    $position = 1;
    foreach ( $company as $key => $field ) { $fields[ $key ] = $place( $field, '_um_row_1', $position++ ); }
    foreach ( $representative as $key => $field ) { $fields[ $key ] = $place( $field, '_um_row_2', $position++ ); }
    return $fields;
}

/**
 * Apply the signup page and form for the current version. Version 1 renamed the page
 * and added the company name; version 2 replaces the field set with the PRD form, so
 * earlier administrator edits to the form fields are replaced once.
 */
function b2b_update_company_registration_page() {
    if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'UM' ) ) {
        return;
    }
    $version = (int) get_option( 'b2b_company_registration_version', get_option( 'b2b_company_registration_configured' ) ? 1 : 0 );
    if ( $version >= B2B_SIGNUP_FORM_VERSION ) { return; }

    $form_id = b2b_company_signup_form_id();
    if ( ! $form_id || ! is_array( get_post_meta( $form_id, '_um_custom_fields', true ) ) ) { return; }
    $page_id = (int) UM()->config()->permalinks['register'];
    $page = get_post( $page_id );

    if ( $version < 1 && ( 'register-company' !== wp_unique_post_slug( 'register-company', $page_id, $page->post_status, 'page', $page->post_parent )
        || is_wp_error( wp_update_post( array( 'ID' => $page_id, 'post_name' => 'register-company' ), true ) ) ) ) {
        add_action( 'admin_notices', function () {
            echo ( '<div class="notice notice-error"><p>' . __( 'EventExpo could not rename the registration page. Check whether another page already uses register-company.', 'eventexpo' ) . '</p></div>' );
        } );
        return;
    }

    b2b_add_company_role();
    $fields = b2b_company_signup_fields();
    update_post_meta( $form_id, '_um_custom_fields', wp_slash( $fields ) );
    if ( get_post_meta( $form_id, '_um_custom_fields', true ) !== $fields ) { return; }
    update_post_meta( $form_id, '_um_register_use_custom_settings', 1 );
    update_post_meta( $form_id, '_um_register_role', B2B_COMPANY_ROLE );
    update_post_meta( $form_id, '_um_register_primary_btn_word', __( 'Register company', 'eventexpo' ) );
    update_post_meta( $form_id, '_um_register_secondary_btn', 1 );
    update_post_meta( $form_id, '_um_register_secondary_btn_word', __( 'Log in', 'eventexpo' ) );
    update_option( 'b2b_company_signup_form_id', $form_id, false );
    update_option( 'b2b_company_registration_configured', 1, false );
    update_option( 'b2b_company_registration_version', B2B_SIGNUP_FORM_VERSION, false );
}
// After b2b_setup_company_accounts (priority 5), which seeds the industry list this form offers.
add_action( 'admin_init', 'b2b_update_company_registration_page' );

/** Keep the signup Industry options in step with the Industry taxonomy. */
function b2b_sync_signup_industry_options() {
    $form_id = (int) get_option( 'b2b_company_signup_form_id' );
    $fields = $form_id ? get_post_meta( $form_id, '_um_custom_fields', true ) : null;
    if ( ! is_array( $fields ) || ! isset( $fields['company_industry'] ) ) { return; }
    $fields['company_industry']['options'] = b2b_industry_options();
    update_post_meta( $form_id, '_um_custom_fields', wp_slash( $fields ) );
}
add_action( 'created_industry', 'b2b_sync_signup_industry_options' );
add_action( 'edited_industry', 'b2b_sync_signup_industry_options' );
add_action( 'delete_industry', 'b2b_sync_signup_industry_options' );

/** Normalised tax ID whose lock this request holds until the company is created. */
function b2b_signup_tax_lock( $tax_id = null ) {
    static $held = '';
    if ( null !== $tax_id ) { $held = $tax_id; }
    return $held;
}

/**
 * UM validates before creating the WordPress account (AUTH-06, AUTH-08). A valid,
 * unused tax ID stays locked until the company is saved, so two simultaneous
 * signups cannot both claim it.
 */
function b2b_validate_company_signup( $submitted, $form_data ) {
    // UM passes the form's fields serialized.
    $fields = maybe_unserialize( $form_data['custom_fields'] ?? array() );
    if ( ! is_array( $fields ) || empty( $fields['company_name'] ) ) { return; }
    foreach ( array( 'company_name' => __( 'Company name', 'eventexpo' ), 'company_city' => __( 'City', 'eventexpo' ) ) as $key => $label ) {
        if ( isset( $fields[ $key ] ) ) {
            $value = $submitted[ $key ] ?? '';
            if ( ! is_string( $value ) || '' === sanitize_text_field( $value ) ) {
                UM()->form()->add_error( $key, sprintf( __( '%s is required.', 'eventexpo' ), $label ) );
            }
        }
    }

    if ( ! empty( $submitted['company_website'] ) ) {
        $url = is_string( $submitted['company_website'] ) ? trim( $submitted['company_website'] ) : '';
        if ( ! wp_http_validate_url( $url ) || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
            UM()->form()->add_error( 'company_website', __( 'Enter a website address starting with http:// or https://.', 'eventexpo' ) );
        }
    }

    if ( ! isset( $fields['company_tax_id'] ) ) { return; }
    $tax_id = b2b_normalize_tax_id( $submitted['company_tax_id'] ?? '' );
    if ( ! b2b_is_valid_tax_id( $tax_id ) ) {
        UM()->form()->add_error( 'company_tax_id', __( 'Enter a company ID / tax number of 5 to 20 letters or digits.', 'eventexpo' ) );
        return;
    }
    if ( b2b_signup_tax_lock() !== $tax_id ) {
        if ( ! b2b_lock_tax_id( $tax_id ) ) {
            UM()->form()->add_error( 'company_tax_id', __( 'Registration is busy. Please try again.', 'eventexpo' ) );
            return;
        }
        b2b_signup_tax_lock( $tax_id );
    }
    if ( b2b_find_company_by_tax_id( $tax_id ) ) {
        UM()->form()->add_error( 'company_tax_id', __( 'A company with this company ID / tax number is already registered. Log in or contact EventExpo.', 'eventexpo' ) );
    }
}
add_action( 'um_submit_form_errors_hook__registration', 'b2b_validate_company_signup', 20, 2 );

/** Release the signup tax ID lock; MySQL also releases it when the request ends. */
function b2b_release_signup_tax_lock() {
    $tax_id = b2b_signup_tax_lock();
    if ( '' !== $tax_id ) {
        b2b_unlock_tax_id( $tax_id );
        b2b_signup_tax_lock( '' );
    }
}

/**
 * After UM saves the account and its field values: create the company, record the
 * terms acceptance, and keep a failure visible so it can be retried (AUTH-02, NFR-14).
 * Runs before UM's status redirect at priority 100.
 */
function b2b_complete_company_signup( $user_id, $args ) {
    update_user_meta( $user_id, 'b2b_signup_version', (string) B2B_SIGNUP_FORM_VERSION );
    $terms = get_user_meta( $user_id, 'b2b_terms', true );
    if ( ! empty( $terms ) ) {
        update_user_meta( $user_id, 'b2b_terms_accepted_at', gmdate( 'c' ) );
        update_user_meta( $user_id, 'b2b_terms_version', B2B_TERMS_VERSION );
    }
    try {
        $result = b2b_create_company_after_registration( $user_id, $args );
    } finally {
        b2b_release_signup_tax_lock();
    }
    b2b_record_company_setup_result( $user_id, $result );
}
add_action( 'um_registration_complete', 'b2b_complete_company_signup', 10, 2 );

/** Remember a failed company setup and tell administrators, with IDs and codes only. */
function b2b_record_company_setup_result( $user_id, $result ) {
    if ( ! is_wp_error( $result ) ) {
        delete_user_meta( $user_id, 'b2b_company_setup_error' );
        return;
    }
    update_user_meta( $user_id, 'b2b_company_setup_error', $result->get_error_code() );
    $admin = get_user_by( 'email', get_option( 'admin_email' ) );
    b2b_with_user_locale( $admin ? $admin->ID : 0, function () use ( $user_id, $result ) {
    $body = sprintf( __( 'A company account was created, but its company profile was not.

User ID: %d
Error: %s

%s

%s', 'eventexpo' ),
        $user_id, $result->get_error_code(), admin_url( 'user-edit.php?user_id=' . (int) $user_id ),
        b2b_company_application_state( $user_id ) ? __( 'An administrator can retry company setup from this user\'s profile. The application cannot be approved until its company exists.', 'eventexpo' ) : __( 'The user can retry from My company.', 'eventexpo' ) );
    if ( ! wp_mail( get_option( 'admin_email' ), __( 'EventExpo B2B: company setup failed', 'eventexpo' ), $body ) ) {
        error_log( sprintf( 'EventExpo signup: user=%d error=setup_failure_mail_failed', $user_id ) );
    }
    } );
}

/** Native wp-login.php remains usable; UM's own redirect is configured per role. */
function b2b_company_login_redirect( $redirect, $requested_redirect, $user ) {
    if ( ! $user instanceof WP_User || user_can( $user, 'manage_options' ) ) { return $redirect; }
    // Return companies to the page they asked for, such as an event, but never to WP Admin.
    if ( $requested_redirect && wp_validate_redirect( $requested_redirect, false )
        && 0 !== strpos( $requested_redirect, admin_url() ) && ! b2b_is_company_dashboard_url( $requested_redirect ) ) {
        return $requested_redirect;
    }
    $company_id = (int) get_user_meta( $user->ID, 'company_id', true );
    $company = $company_id ? get_post( $company_id ) : null;
    if ( ( $company && 'company' === $company->post_type && (int) $company->post_author === (int) $user->ID )
        || in_array( B2B_COMPANY_ROLE, (array) $user->roles, true ) ) {
        return b2b_page_url( 'b2b_events', 'events' );
    }
    return $redirect;
}
add_filter( 'login_redirect', 'b2b_company_login_redirect', 10, 3 );


/**
 * Validate the business email during Ultimate Member registration.
 */
function b2b_validate_email( $key, $array, $args ) {

    if ( empty( $args[ $key ] ) ) {
        return;
    }

    $email = sanitize_email( $args[ $key ] );

    if ( ! is_email( $email ) ) {
        UM()->form()->add_error(
            $key,
            __( 'Please enter a valid email address.', 'eventexpo' )
        );

        return;
    }

    if ( email_exists( $email ) ) {
        UM()->form()->add_error(
            $key,
            __( 'An account with this email address already exists. Please log in or reset your password.', 'eventexpo' )
        );
    }
}

add_action(
    'um_custom_field_validation_b2b_email_validation',
    'b2b_validate_email',
    10,
    3
);

/**
 * Login form wording: companies log in with their business email
 * (UM still accepts a username, for administrators).
 */
function b2b_login_username_label( $label ) {
    return __( 'Business email', 'eventexpo' );
}
add_filter( 'um_edit_label_username', 'b2b_login_username_label' );

function b2b_login_primary_button( $word ) {
    return __( 'Log in', 'eventexpo' );
}
add_filter( 'um_login_form_button_one', 'b2b_login_primary_button' );

function b2b_login_secondary_button( $word ) {
    return __( 'Register company', 'eventexpo' );
}
add_filter( 'um_login_form_button_two', 'b2b_login_secondary_button' );

/** On the login page UM swaps the form for its "logged in" box; keep the form so another account can log in (UM logs the current one out first). */
add_filter( 'um_shortcode_args_filter', function ( $args ) {
    if ( isset( $args['mode'], $args['template'] ) && 'login' === $args['mode'] && 'logout' === $args['template']
        && function_exists( 'um_is_core_page' ) && um_is_core_page( 'login' ) ) {
        $args['template'] = 'login';
    }
    return $args;
}, 100 );

/**
 * Switching accounts from that form: UM logs the current account out before it checks the
 * form nonce, which was made for that account, so the check would always fail. Check it here
 * first, while still logged in, and let UM skip its own check only when this one passed.
 */
function b2b_login_switch_nonce_verified( $set = null ) {
    static $verified = false;
    if ( null !== $set ) { $verified = (bool) $set; }
    return $verified;
}
add_action( 'template_redirect', function () {
    if ( ! is_user_logged_in() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['form_id'] ) || ! is_numeric( $_POST['form_id'] ) ) { return; }
    $form_id = absint( $_POST['form_id'] );
    if ( 'um_form' !== get_post_type( $form_id ) || 'login' !== get_post_meta( $form_id, '_um_mode', true ) ) { return; }
    $nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
    if ( ! $nonce || ! wp_verify_nonce( $nonce, 'um_login_form' . $form_id ) ) {
        // Stop here, before UM would log the current account out for a request that then fails.
        wp_safe_redirect( add_query_arg( 'err', 'invalid_nonce', wp_get_referer() ?: ( function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : wp_login_url() ) ) );
        exit;
    }
    b2b_login_switch_nonce_verified( true );
}, 1 );
add_filter( 'um_login_allow_nonce_verification', function ( $allow ) {
    return b2b_login_switch_nonce_verified() ? false : $allow;
} );
