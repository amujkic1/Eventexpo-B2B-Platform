<?php
/** Company role, Ultimate Member account settings, industry seeds and unverified-account cleanup. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const B2B_COMPANY_ROLE = 'company';
const B2B_COMPANY_ACCOUNTS_VERSION = 3;

/** Runs on activation and every init, so the role exists before Ultimate Member reads it. */
function b2b_add_company_role() {
    if ( ! get_role( B2B_COMPANY_ROLE ) ) {
        add_role( B2B_COMPANY_ROLE, __( 'Company', 'eventexpo' ), array( 'read' => true ) );
    }
}
add_action( 'init', 'b2b_add_company_role', 0 );

/**
 * One-time account setup, versioned so later releases can extend it. Requires an
 * administrator request, as the signup form setup does.
 */
function b2b_setup_company_accounts() {
    if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'UM' )
        || (int) get_option( 'b2b_company_accounts_version', 0 ) >= B2B_COMPANY_ACCOUNTS_VERSION ) {
        return;
    }
    b2b_add_company_role();

    // AUTH-09/10: verification is followed by administrator review.
    $events = b2b_page_url( 'b2b_events', 'events' );
    $role_meta = get_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta', array() );
    $base = get_option( 'um_role_subscriber_meta', array() );
    update_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta', array_merge( is_array( $base ) ? $base : array(), is_array( $role_meta ) ? $role_meta : array(), array(
        '_um_can_access_wpadmin' => 0,
        '_um_can_not_see_adminbar' => 1,
        '_um_status' => 'checkmail',
        '_um_checkmail_action' => 'show_message',
        '_um_checkmail_message' => __( 'Thank you for registering your company. We have sent an activation link to your business email. Verify your email, then wait for administrator approval before logging in.', 'eventexpo' ),
        '_um_login_email_activate' => 0,
        '_um_url_email_activate' => $events,
        '_um_after_login' => 'redirect_url',
        '_um_login_redirect_url' => $events,
    ) ) );
    UM()->options()->update( 'checkmail_email_on', true );
    UM()->options()->update( 'welcome_email_on', true );

    // Existing company owners move from Subscriber to Company.
    $users = get_users( array( 'role' => 'subscriber', 'meta_key' => 'company_id', 'fields' => 'all', 'number' => -1 ) );
    foreach ( $users as $user ) {
        $company = get_post( (int) get_user_meta( $user->ID, 'company_id', true ) );
        if ( $company && 'company' === $company->post_type && (int) $company->post_author === $user->ID ) {
            $user->set_role( B2B_COMPANY_ROLE );
        }
    }

    b2b_seed_industries();
    update_option( 'b2b_company_accounts_version', B2B_COMPANY_ACCOUNTS_VERSION, false );
}
add_action( 'admin_init', 'b2b_setup_company_accounts', 5 );

/** Starting list for the signup Industry field; only used when no industry exists yet. */
function b2b_seed_industries() {
    $existing = get_terms( array( 'taxonomy' => 'industry', 'hide_empty' => false, 'fields' => 'ids', 'number' => 1 ) );
    if ( is_wp_error( $existing ) || $existing ) { return; }
    $industries = apply_filters( 'b2b_default_industries', array(
        __( 'Agriculture', 'eventexpo' ), __( 'Construction', 'eventexpo' ), __( 'Energy', 'eventexpo' ), __( 'Food and beverage', 'eventexpo' ), __( 'IT and telecommunications', 'eventexpo' ),
        __( 'Manufacturing', 'eventexpo' ), __( 'Metal industry', 'eventexpo' ), __( 'Services', 'eventexpo' ), __( 'Tourism and hospitality', 'eventexpo' ), __( 'Trade', 'eventexpo' ),
        __( 'Transport and logistics', 'eventexpo' ), __( 'Wood industry', 'eventexpo' ), __( 'Other', 'eventexpo' ),
    ) );
    foreach ( $industries as $name ) {
        wp_insert_term( $name, 'industry' );
    }
}

/** Industry names offered at signup, in alphabetical order. */
function b2b_industry_options() {
    $terms = get_terms( array( 'taxonomy' => 'industry', 'hide_empty' => false, 'orderby' => 'name', 'fields' => 'names' ) );
    // Term names are stored HTML-encoded ("&amp;"); the form shows and submits plain text.
    return is_wp_error( $terms ) ? array() : array_values( array_map( 'wp_specialchars_decode', $terms ) );
}

/*
 * Unverified accounts (AUTH-09). Accounts created by the new signup that never open their
 * activation link are removed with their company after 7 days (filter
 * b2b_unverified_account_days). Older accounts are never touched.
 */
function b2b_schedule_unverified_account_cleanup() {
    if ( ! wp_next_scheduled( 'b2b_cleanup_unverified_accounts' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'b2b_cleanup_unverified_accounts' );
    }
}
add_action( 'init', 'b2b_schedule_unverified_account_cleanup' );

function b2b_cleanup_unverified_accounts() {
    $days = max( 1, (int) apply_filters( 'b2b_unverified_account_days', 7 ) );
    $user_ids = get_users( array(
        'role' => B2B_COMPANY_ROLE, 'fields' => 'ids', 'number' => 100,
        'date_query' => array( array( 'column' => 'user_registered', 'before' => $days . ' days ago' ) ),
        'meta_query' => array(
            array( 'key' => 'account_status', 'value' => 'awaiting_email_confirmation' ),
            array( 'key' => 'b2b_signup_version', 'value' => '2' ),
        ),
    ) );
    if ( ! $user_ids ) { return 0; }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $user_ids as $user_id ) {
        $company_id = (int) get_user_meta( $user_id, 'company_id', true );
        $company = $company_id ? get_post( $company_id ) : null;
        if ( $company && 'company' === $company->post_type && (int) $company->post_author === (int) $user_id ) {
            wp_delete_post( $company_id, true );
        }
        wp_delete_user( $user_id );
    }
    return count( $user_ids );
}
add_action( 'b2b_cleanup_unverified_accounts', 'b2b_cleanup_unverified_accounts' );
