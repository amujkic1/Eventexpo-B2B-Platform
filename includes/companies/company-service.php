<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Company ID / tax number in comparable form: letters and digits only, upper case. */
function b2b_normalize_tax_id( $value ) {
    return is_string( $value ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $value ) ) : '';
}

function b2b_is_valid_tax_id( $tax_id ) {
    return is_string( $tax_id ) && (bool) preg_match( '/^[A-Z0-9]{5,20}$/D', $tax_id );
}

/** The company holding a normalised tax ID, ignoring one company (its owner's), or 0. */
function b2b_find_company_by_tax_id( $tax_id, $exclude_company_id = 0 ) {
    if ( '' === $tax_id ) { return 0; }
    $ids = get_posts( array(
        'post_type' => 'company', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1,
        'no_found_rows' => true, 'suppress_filters' => true,
        'post__not_in' => $exclude_company_id ? array( (int) $exclude_company_id ) : array(),
        'meta_query' => array( array( 'key' => 'tax_id', 'value' => $tax_id ) ),
    ) );
    return $ids ? (int) $ids[0] : 0;
}

/**
 * Serialise work on one tax ID across requests. Connection-scoped: MySQL releases it
 * if the request dies. Locks nest, so each successful acquire needs one release.
 */
function b2b_lock_tax_id( $tax_id ) {
    global $wpdb;
    $suppressed = $wpdb->suppress_errors( true );
    $locked = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', 'ee-tax-' . md5( $wpdb->prefix . ':' . $tax_id ) ) );
    $wpdb->suppress_errors( $suppressed );
    return $locked;
}

function b2b_unlock_tax_id( $tax_id ) {
    global $wpdb;
    $suppressed = $wpdb->suppress_errors( true );
    $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'ee-tax-' . md5( $wpdb->prefix . ':' . $tax_id ) ) );
    $wpdb->suppress_errors( $suppressed );
}

/** Sign-up values saved on the user by Ultimate Member, as company fields. */
function b2b_get_signup_company_values( $user_id ) {
    $text = static function ( $key ) use ( $user_id ) {
        $value = get_user_meta( $user_id, $key, true );
        return is_string( $value ) ? sanitize_text_field( $value ) : '';
    };
    $description = get_user_meta( $user_id, 'company_description', true );
    $website = get_user_meta( $user_id, 'company_website', true );
    $user = get_userdata( $user_id );
    return array(
        'company_name' => $text( 'company_name' ),
        'tax_id' => b2b_normalize_tax_id( get_user_meta( $user_id, 'company_tax_id', true ) ),
        'industry' => $text( 'company_industry' ),
        'country' => $text( 'country' ),
        'city' => $text( 'company_city' ),
        'website' => is_string( $website ) ? esc_url_raw( $website, array( 'http', 'https' ) ) : '',
        'description' => is_string( $description ) ? sanitize_textarea_field( $description ) : '',
        'phone' => $text( 'phone_number' ),
        'email' => $user ? $user->user_email : '',
    );
}

/**
 * Create the user's company from their sign-up values. Idempotent: an existing
 * owned company is returned or relinked, never duplicated. Safe to call again
 * after a failure, because every value is read from the user's saved meta.
 */
function b2b_create_company_after_registration( $user_id, $args = array() ) {
    if ( ! get_userdata( $user_id ) ) { return new WP_Error( 'invalid_user', __( 'A registered user is required.', 'eventexpo' ) ); }
    $company_id = (int) get_user_meta( $user_id, 'company_id', true );
    $company = $company_id ? get_post( $company_id ) : null;
    if ( $company && 'company' === $company->post_type && (int) $company->post_author === (int) $user_id ) {
        return $company_id;
    }

    $values = b2b_get_signup_company_values( $user_id );
    if ( '' === $values['company_name'] ) { return new WP_Error( 'missing_company_name', __( 'Company name is required.', 'eventexpo' ) ); }

    // Recover an existing owned company if the user link was lost; do not duplicate it.
    $owned = get_posts( array( 'post_type' => 'company', 'post_status' => 'any',
        'author' => $user_id, 'posts_per_page' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
    if ( $owned ) {
        return b2b_link_company( $user_id, (int) $owned[0], false );
    }

    $tax_id = $values['tax_id'];
    if ( '' !== $tax_id && ! b2b_lock_tax_id( $tax_id ) ) {
        return new WP_Error( 'tax_id_busy', __( 'Your company could not be created right now. Please try again.', 'eventexpo' ) );
    }
    try {
        // Checked again under the lock: sign-up validation may have run in another request.
        if ( '' !== $tax_id && b2b_find_company_by_tax_id( $tax_id ) ) {
            error_log( sprintf( 'EventExpo signup: user=%d error=duplicate_tax_id', $user_id ) );
            return new WP_Error( 'duplicate_tax_id', __( 'A company with this company ID / tax number is already registered.', 'eventexpo' ) );
        }
        $company_id = wp_insert_post( wp_slash( array(
            'post_type' => 'company', 'post_title' => $values['company_name'],
            'post_content' => $values['description'], 'post_status' => 'publish', 'post_author' => $user_id,
        ) ), true );
        if ( is_wp_error( $company_id ) ) {
            error_log( sprintf( 'EventExpo signup: user=%d error=company_insert_failed', $user_id ) );
            return $company_id;
        }
        foreach ( array( 'tax_id', 'website', 'country', 'city', 'phone', 'email' ) as $key ) {
            if ( '' !== $values[ $key ] ) { update_post_meta( $company_id, $key, $values[ $key ] ); }
        }
    } finally {
        if ( '' !== $tax_id ) { b2b_unlock_tax_id( $tax_id ); }
    }

    $industry = '' !== $values['industry'] ? get_term_by( 'name', $values['industry'], 'industry' ) : false;
    if ( $industry ) { wp_set_object_terms( $company_id, array( (int) $industry->term_id ), 'industry' ); }

    return b2b_link_company( $user_id, $company_id, true );
}

/** Point the user at their company; a new company is removed if the link cannot be saved. */
function b2b_link_company( $user_id, $company_id, $is_new ) {
    update_user_meta( $user_id, 'company_id', $company_id );
    if ( (int) get_user_meta( $user_id, 'company_id', true ) !== $company_id ) {
        if ( $is_new ) { wp_delete_post( $company_id, true ); }
        error_log( sprintf( 'EventExpo signup: user=%d error=company_link_failed', $user_id ) );
        return new WP_Error( 'company_link_failed', __( 'Your company profile could not be connected. Please contact EventExpo.', 'eventexpo' ) );
    }
    return $company_id;
}

/** Save an authorized profile using sanitized values supplied by its handler. */
function b2b_update_company_profile( $company_id, array $data, $upload_logo ) {
    $result = wp_update_post( array(
        'ID' => $company_id,
        'post_title' => $data['company_name'],
        'post_content' => $data['company_description'],
    ), true );
    if ( is_wp_error( $result ) ) {
        return new WP_Error( 'save_failed', __( 'The company profile could not be updated.', 'eventexpo' ) );
    }
    foreach ( array( 'website', 'email', 'phone', 'country', 'city', 'address', 'products_services', 'business_activities' ) as $key ) {
        update_post_meta( $company_id, $key, $data[ $key ] );
    }
    if ( $upload_logo ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $logo_id = media_handle_upload( 'company_logo', $company_id );
        if ( ! is_wp_error( $logo_id ) ) { set_post_thumbnail( $company_id, $logo_id ); }
    }
    wp_set_object_terms( $company_id, $data['industry_id'] ? array( $data['industry_id'] ) : array(), 'industry' );
    return true;
}


/**
 * Get company profile data.
 *
 * @param int $company_id Company post ID.
 * @return array Company profile data.
 */
function b2b_get_company_data( $company_id ) {

    return array(
        'company' => get_post( $company_id ),
        'website' => get_post_meta( $company_id, 'website', true ),
        'email'   => get_post_meta( $company_id, 'email', true ),
        'phone'   => get_post_meta( $company_id, 'phone', true ),
        'country' => get_post_meta( $company_id, 'country', true ),
        'city'    => get_post_meta( $company_id, 'city', true ),
        'address' => get_post_meta( $company_id, 'address', true ),
        'tax_id'  => get_post_meta( $company_id, 'tax_id', true ),
        'products_services'   => get_post_meta( $company_id, 'products_services', true ),
        'business_activities' => get_post_meta( $company_id, 'business_activities', true ),
    );
}
