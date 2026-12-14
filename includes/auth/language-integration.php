<?php
/** Ultimate Member stores form labels in the database; resolve them per request. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
add_filter( 'um_get_form_fields', function ( $fields ) {
    if ( ! isset( $fields['company_name'] ) ) { return $fields; }
    $localized = b2b_company_signup_fields();
    foreach ( $fields as $key => &$field ) {
        if ( ! isset( $localized[ $key ] ) ) { continue; }
        foreach ( array( 'title', 'label', 'heading_text', 'help', 'placeholder', 'label_confirm_pass' ) as $property ) {
            if ( isset( $localized[ $key ][ $property ] ) ) { $field[ $property ] = $localized[ $key ][ $property ]; }
        }
    }
    if ( isset( $fields['company_industry'] ) ) { $fields['company_industry']['options'] = b2b_signup_industry_pairs(); }
    unset( $field );
    return $fields;
}, 100 );
function b2b_signup_industry_pairs() {
    $terms = get_terms( array( 'taxonomy' => 'industry', 'hide_empty' => false ) );
    $options = array();
    if ( ! is_wp_error( $terms ) ) {
        foreach ( $terms as $term ) { $options[ wp_specialchars_decode( $term->name, ENT_QUOTES ) ] = b2b_term_name( $term ); }
    }
    return $options;
}
add_filter( 'um_select_options_pair', function ( $pair, $data ) {
    return 'company_industry' === ( $data['metakey'] ?? '' ) ? true : $pair;
}, 20, 2 );
add_filter( 'um_field_checkbox_item_title', function ( $title, $key ) {
    return 'b2b_terms' === $key ? __( 'I accept the terms of use and privacy policy', 'eventexpo' ) : $title;
}, 20, 2 );
add_filter( 'um_register_form_button_one', 'b2b_login_secondary_button' );
add_filter( 'um_register_form_button_two', 'b2b_login_primary_button' );

/** The mail hooks carry the recipient before subject/template rendering. */
add_action( 'um_before_email_notification_sending', function ( $email, $template, $args ) {
    $user = ! empty( $args['fetch_user_id'] ) ? get_userdata( (int) $args['fetch_user_id'] ) : get_user_by( 'email', $email );
    $GLOBALS['b2b_um_mail_locales'][] = switch_to_locale( $user ? b2b_user_locale( $user->ID ) : get_option( 'WPLANG', 'bs_BA' ) );
}, 1, 3 );
add_action( 'um_after_email_notification_sending', function () {
    if ( ! empty( $GLOBALS['b2b_um_mail_locales'] ) && array_pop( $GLOBALS['b2b_um_mail_locales'] ) ) { restore_previous_locale(); }
}, PHP_INT_MAX );
function b2b_um_email_text( $template ) {
    $messages = array(
        'checkmail_email' => array( __( 'Activate your company account', 'eventexpo' ), __( 'Thank you for registering. Verify your email using the link below. Your application will then be reviewed by an administrator.', 'eventexpo' ), '{account_activation_link}', __( 'Verify email', 'eventexpo' ) ),
        'welcome_email' => array( __( 'Welcome to EventExpo', 'eventexpo' ), __( 'Your company account is ready. Log in to join events and arrange B2B meetings.', 'eventexpo' ), '{login_url}', __( 'Log in', 'eventexpo' ) ),
        'resetpw_email' => array( __( 'Reset your password', 'eventexpo' ), __( 'We received a password reset request for your account. Use the link below to choose a new password. If you did not request this, ignore this email.', 'eventexpo' ), '{password_reset_link}', __( 'Reset your password', 'eventexpo' ) ),
        'changedpw_email' => array( __( 'Your password has changed', 'eventexpo' ), __( 'Your account password has been changed. If you did not make this change, contact EventExpo.', 'eventexpo' ), '{site_url}', __( 'Contact', 'eventexpo' ) ),
    );
    return $messages[ $template ] ?? null;
}
add_filter( 'um_email_send_subject', function ( $subject, $template ) {
    $message = b2b_um_email_text( $template );
    return $message ? 'EventExpo B2B: ' . $message[0] : $subject;
}, 20, 2 );
add_filter( 'um_email_send_message_content', function ( $content, $template ) {
    $message = b2b_um_email_text( $template );
    if ( ! $message ) { return $content; }
    $text = esc_html( $message[1] );
    $url = 'welcome_email' === $template ? b2b_event_login_url( '' ) : $message[2];
    if ( UM()->options()->get( 'email_html' ) ) {
        return '<div lang="' . esc_attr( str_replace( '_', '-', determine_locale() ) ) . '"><h1>' . esc_html( $message[0] ) . '</h1><p>' . $text . '</p><p><a href="' . esc_attr( $url ) . '">' . esc_html( $message[3] ) . '</a></p><p>EventExpo B2B · info@eventexpo.ba</p></div>';
    }
    return $message[0] . "\n\n" . $message[1] . "\n\n" . $url . "\n\nEventExpo B2B · info@eventexpo.ba";
}, 20, 2 );

add_filter( 'gettext', function ( $translation, $text, $domain ) {
    if ( 'default' === $domain && 'Only fill in if you are not human' === $text ) {
        return __( 'Only fill in if you are not human', 'eventexpo' );
    }
    return $translation;
}, 20, 3 );
