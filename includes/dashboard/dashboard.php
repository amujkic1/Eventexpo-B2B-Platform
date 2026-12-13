<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Display the B2B user dashboard.
 */
function b2b_dashboard() {

    if ( ! is_user_logged_in() || ! b2b_company_account_has_access( get_current_user_id() ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => 'Please log in to access your B2B dashboard.' ) );
    }

    $user = wp_get_current_user();
    $setup_message = b2b_handle_company_setup_retry( $user->ID );

    $company_id = get_user_meta(
        $user->ID,
        'company_id',
        true
    );

    $company = $company_id ? get_post( $company_id ) : null;
    if ( ! $company || 'company' !== $company->post_type || (int) $company->post_author !== (int) $user->ID ) {
        $company_id = 0;
    }
    $company_title = $company_id ? get_the_title( $company_id ) : '';
    $company_data = $company_id ? b2b_get_company_data( $company_id ) : array();
    $company_industries = $company_id ? get_the_terms( $company_id, 'industry' ) : array();
    $company_industry = ! empty( $company_industries ) && ! is_wp_error( $company_industries ) ? $company_industries[0]->name : '';
    $profile_checks = array(
        'Logo and description' => $company_id && has_post_thumbnail( $company_id ) && ! empty( $company_data['company']->post_content ),
        'Industry' => '' !== $company_industry,
        'Location' => ! empty( $company_data['city'] ) && ! empty( $company_data['country'] ),
        'Products and services' => ! empty( $company_data['products_services'] ),
        'Contact information' => ! empty( $company_data['email'] ) || ! empty( $company_data['phone'] ),
    );
    $setup_failed = ! $company_id && '' !== (string) get_user_meta( $user->ID, 'b2b_company_setup_error', true );
    return b2b_render_app(
        'dashboard/dashboard',
        compact( 'user', 'company_id', 'company_title', 'company_industry', 'profile_checks', 'setup_failed', 'setup_message' ),
        'dashboard'
    );
}

add_shortcode(
    'b2b_dashboard',
    'b2b_dashboard'
);

/** Retry a failed company setup for the signed-in user (POST from their dashboard). */
function b2b_handle_company_setup_retry( $user_id ) {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['b2b_retry_company_setup'] ) ) { return ''; }
    $nonce = isset( $_POST['b2b_setup_nonce'] ) && is_string( $_POST['b2b_setup_nonce'] ) ? wp_unslash( $_POST['b2b_setup_nonce'] ) : '';
    if ( ! wp_verify_nonce( $nonce, 'b2b_retry_company_setup_' . $user_id ) ) {
        return 'Security check failed. Reload the page and try again.';
    }
    $result = b2b_create_company_after_registration( $user_id );
    b2b_record_company_setup_result( $user_id, $result );
    return is_wp_error( $result ) ? $result->get_error_message() : 'Your company profile has been created.';
}
