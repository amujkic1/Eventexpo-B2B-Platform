<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Display the B2B user dashboard.
 */
function b2b_dashboard() {

    if ( ! is_user_logged_in() ) {
        return b2b_render_app( 'shared/message', array( 'message' => 'Please log in to access your B2B dashboard.' ) );
    }

    $user = wp_get_current_user();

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
        'Contact information' => ! empty( $company_data['email'] ) || ! empty( $company_data['phone'] ),
    );
    return b2b_render_app(
        'dashboard/dashboard',
        compact( 'user', 'company_id', 'company_title', 'company_industry', 'profile_checks' ),
        'dashboard'
    );
}

add_shortcode(
    'b2b_dashboard',
    'b2b_dashboard'
);
