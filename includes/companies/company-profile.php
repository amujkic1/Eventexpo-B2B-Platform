<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Display and edit the company profile
 * connected to the currently logged-in user.
 */
function b2b_my_company() {

    if ( ! is_user_logged_in() || ! b2b_company_account_has_access( get_current_user_id() ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Please log in to view your company.', 'eventexpo' ) ) );
    }

    $user_id = get_current_user_id();
    $setup_message = b2b_handle_company_setup_retry( $user_id );

     /*
     * Read company data.
     */
    $company_id = b2b_get_user_company_id( $user_id );

    if ( empty( $company_id ) ) {
        $setup_failed = '' !== (string) get_user_meta( $user_id, 'b2b_company_setup_error', true );
        return b2b_render_app( 'companies/company-setup', compact( 'user_id', 'setup_failed', 'setup_message' ), 'company' );
    }

    $data = b2b_get_company_data( $company_id );

    $company = $data['company'];

    if (
        ! $company ||
        'company' !== $company->post_type ||
        (int) $company->post_author !== $user_id
    ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'You do not have permission to access this company.', 'eventexpo' ) ) );
    }

    $website = $data['website'];
    $email   = $data['email'];
    $phone   = $data['phone'];
    $country = $data['country'];
    $city    = $data['city'];
    $address = $data['address'];
    $tax_id  = $data['tax_id'];
    $products_services   = $data['products_services'];
    $business_activities = $data['business_activities'];

    $industries = get_terms(
    array(
        'taxonomy'   => 'industry',
        'hide_empty' => false,
    )
    );

    $company_industries = wp_get_post_terms(
        $company_id,
        'industry',
        array(
            'fields' => 'ids',
        )
    );

    $selected_industry = ! empty( $company_industries )
        ? $company_industries[0]
        : 0;

    $message = $setup_message;

    /*
     * Check and process form submission.
     */
    if (
        'POST' === $_SERVER['REQUEST_METHOD'] &&
        isset( $_POST['b2b_company_nonce'] )
    ) {

        $nonce = sanitize_text_field(
            wp_unslash( $_POST['b2b_company_nonce'] )
        );

        if (
            wp_verify_nonce(
                $nonce,
                'b2b_update_company'
            )
        ) {

            $company_name = isset( $_POST['company_name'] )
                ? sanitize_text_field(
                    wp_unslash( $_POST['company_name'] )
                )
                : '';

            $company_description = isset( $_POST['company_description'] )
                ? sanitize_textarea_field(
                    wp_unslash( $_POST['company_description'] )
                )
                : '';

            $industry_id = isset( $_POST['industry'] )
                ? absint( $_POST['industry'] )
                : 0;

            $website = isset( $_POST['website'] )
                ? esc_url_raw(
                    wp_unslash( $_POST['website'] )
                )
                : '';

            $email = isset( $_POST['email'] )
                ? sanitize_email(
                    wp_unslash( $_POST['email'] )
                )
                : '';

            $phone = isset( $_POST['phone'] )
                ? sanitize_text_field(
                    wp_unslash( $_POST['phone'] )
                )
                : '';

            $country = isset( $_POST['country'] )
                ? sanitize_text_field(
                    wp_unslash( $_POST['country'] )
                )
                : '';

            $city = isset( $_POST['city'] )
                ? sanitize_text_field(
                    wp_unslash( $_POST['city'] )
                )
                : '';

            $products_services = isset( $_POST['products_services'] )
                ? sanitize_textarea_field(
                    wp_unslash( $_POST['products_services'] )
                )
                : '';

            $business_activities = isset( $_POST['business_activities'] )
                ? sanitize_text_field(
                    wp_unslash( $_POST['business_activities'] )
                )
                : '';

            $address = isset( $_POST['address'] )
                ? sanitize_text_field(
                    wp_unslash( $_POST['address'] )
                )
                : '';

            /*
             * Update company data.
             */
            if ( ! empty( $company_name ) ) {

                $result = b2b_update_company_profile(
                    $company_id,
                    compact( 'company_name', 'company_description', 'website', 'email', 'phone', 'country', 'city', 'address', 'industry_id', 'products_services', 'business_activities' ),
                    ! empty( $_FILES['company_logo']['name'] )
                );
                if ( is_wp_error( $result ) ) {
                    $message = $result->get_error_message();
                } else {
                    $message = __( 'Company profile updated successfully.', 'eventexpo' );
                    $company = get_post( $company_id );
                }

            } else {

                $message = __( 'Company name is required.', 'eventexpo' );
            }
        }
    }

    return b2b_render_app(
        'companies/company-profile',
        compact( 'company_id', 'company', 'tax_id', 'website', 'email', 'phone', 'country', 'city', 'address', 'products_services', 'business_activities', 'industries', 'selected_industry', 'message' ),
        'company'
    );
}

add_shortcode(
    'b2b_my_company',
    'b2b_my_company'
);

/** Retry a failed company setup for the signed-in user (POST from My company). */
function b2b_handle_company_setup_retry( $user_id ) {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['b2b_retry_company_setup'] ) ) { return ''; }
    $nonce = isset( $_POST['b2b_setup_nonce'] ) && is_string( $_POST['b2b_setup_nonce'] ) ? wp_unslash( $_POST['b2b_setup_nonce'] ) : '';
    if ( ! wp_verify_nonce( $nonce, 'b2b_retry_company_setup_' . $user_id ) ) {
        return __( 'Security check failed. Reload the page and try again.', 'eventexpo' );
    }
    $result = b2b_create_company_after_registration( $user_id );
    b2b_record_company_setup_result( $user_id, $result );
    return is_wp_error( $result ) ? $result->get_error_message() : __( 'Your company profile has been created.', 'eventexpo' );
}
