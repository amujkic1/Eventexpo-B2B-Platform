<?php
/** Request language, account preference and recipient-scoped translations. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_languages() {
    return array( 'bs_BA' => 'Bosanski', 'en_US' => 'English' );
}
function b2b_valid_locale( $locale ) {
    return is_string( $locale ) && isset( b2b_languages()[ $locale ] );
}
function b2b_user_locale( $user_id ) {
    $locale = get_user_meta( $user_id, 'locale', true );
    return apply_filters( 'b2b_user_locale', b2b_valid_locale( $locale ) ? $locale : 'bs_BA', $user_id );
}
function b2b_visitor_locale() {
    $locale = $_COOKIE['b2b_language'] ?? '';
    return b2b_valid_locale( $locale ) ? $locale : 'bs_BA';
}
function b2b_request_locale( $locale ) {
    if ( ! empty( $GLOBALS['wp_locale_switcher'] ) && is_locale_switched() ) { return $locale; }
    // CLI maintenance and native WordPress administration retain WordPress's locale rules.
    if ( ( defined( 'WP_CLI' ) && WP_CLI ) || is_admin() ) { return $locale; }
    return is_user_logged_in() ? b2b_user_locale( get_current_user_id() ) : b2b_visitor_locale();
}
add_filter( 'determine_locale', 'b2b_request_locale', 20 );

function b2b_load_languages() {
    $path = dirname( plugin_basename( dirname( __DIR__, 2 ) . '/eventexpo-b2b-core.php' ) ) . '/languages';
    load_plugin_textdomain( 'eventexpo', false, $path );
    // Company-facing fallback until an official Bosnian UM pack is available.
    if ( ! is_file( WP_LANG_DIR . '/plugins/ultimate-member-bs_BA.mo' ) ) {
        load_plugin_textdomain( 'ultimate-member', false, $path );
    }
}
add_action( 'init', 'b2b_load_languages', -20 );

/** Never translate an already built sentence: construct it inside this callback. */
function b2b_with_locale( $locale, callable $callback ) {
    $switched = switch_to_locale( $locale );
    try { return $callback(); }
    finally { if ( $switched ) { restore_previous_locale(); } }
}
function b2b_with_user_locale( $user_id, callable $callback ) {
    return b2b_with_locale( b2b_user_locale( $user_id ), $callback );
}
function b2b_set_language_cookie( $locale ) {
    setcookie( 'b2b_language', $locale, array(
        'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ?: '/',
        'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ) );
    $_COOKIE['b2b_language'] = $locale;
}
function b2b_handle_language_change() {
    check_admin_referer( 'b2b_change_language', 'b2b_language_nonce' );
    $locale = isset( $_POST['locale'] ) ? wp_unslash( $_POST['locale'] ) : '';
    if ( ! b2b_valid_locale( $locale ) ) { wp_die( esc_html__( 'Invalid language.', 'eventexpo' ), '', array( 'response' => 400 ) ); }
    if ( is_user_logged_in() ) { update_user_meta( get_current_user_id(), 'locale', $locale ); }
    b2b_set_language_cookie( $locale );
    nocache_headers();
    wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
    exit;
}
add_action( 'admin_post_b2b_change_language', 'b2b_handle_language_change' );
add_action( 'admin_post_nopriv_b2b_change_language', 'b2b_handle_language_change' );
add_action( 'user_register', function ( $user_id ) {
    // Runs before UM builds activation mail. Never replace an explicit account preference.
    if ( ! get_user_meta( $user_id, 'locale', true ) ) { update_user_meta( $user_id, 'locale', b2b_visitor_locale() ); }
}, 0 );
add_action( 'wp_login', function ( $login, $user ) { b2b_set_language_cookie( b2b_user_locale( $user->ID ) ); }, 10, 2 );

function b2b_language_switcher() {
    return b2b_render_template( 'shared/language-switcher', array( 'selected_locale' => determine_locale() ) );
}
add_action( 'login_footer', function () { echo b2b_language_switcher(); } );
add_action( 'admin_notices', function () { echo b2b_language_switcher(); } );
add_action( 'template_redirect', function () {
    if ( b2b_is_app_page() ) {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
        nocache_headers();
    }
} );
add_filter( 'language_attributes', function ( $attributes ) {
    return preg_replace( '/\blang="[^"]*"/', 'lang="' . esc_attr( str_replace( '_', '-', determine_locale() ) ) . '"', $attributes );
} );

/** Localize display formats only; storage, HTML date inputs and CSV formats stay stable. */
function b2b_date_format( $format ) {
    if ( ! preg_match( '/[jdlDMF]/', $format ) || false !== strpos( $format, 'Y-m-d' ) ) { return $format; }
    if ( 'bs_BA' === determine_locale() ) {
        return str_replace( array( 'j M Y', 'j F Y', 'j M', 'j F' ), array( 'j. F Y.', 'j. F Y.', 'j. M', 'j. F' ), $format );
    }
    return str_replace( 'j M Y', 'j F Y', $format );
}

function b2b_local_date( $format, $timestamp = null, $timezone = null ) {
    $format = b2b_date_format( $format );
    if ( 'bs_BA' === determine_locale() && preg_match( '/[FMlD]/', $format ) ) {
        $format = b2b_bs_date_names( $format, $timestamp ?? time(), $timezone );
    }
    return wp_date( $format, $timestamp, $timezone );
}

/**
 * Bosnian month and day names come from WordPress's core bs_BA language pack, which a
 * site may not have installed; the app spells them out itself so dates never fall back
 * to English. Replaces F, M, l and D with escaped literals; escaped characters stay as they are.
 */
function b2b_bs_date_names( $format, $timestamp, $timezone = null ) {
    static $names = array(
        'F' => array( 'januar', 'februar', 'mart', 'april', 'maj', 'juni', 'juli', 'august', 'septembar', 'oktobar', 'novembar', 'decembar' ),
        'M' => array( 'jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec' ),
        'l' => array( 'Ponedjeljak', 'Utorak', 'Srijeda', 'Četvrtak', 'Petak', 'Subota', 'Nedjelja' ),
        'D' => array( 'pon', 'uto', 'sri', 'čet', 'pet', 'sub', 'ned' ),
    );
    $month = (int) wp_date( 'n', $timestamp, $timezone ) - 1;
    $day = (int) wp_date( 'N', $timestamp, $timezone ) - 1;
    $out = '';
    for ( $i = 0, $length = strlen( $format ); $i < $length; $i++ ) {
        $char = $format[ $i ];
        if ( '\\' === $char ) { $out .= $char . ( $format[ ++$i ] ?? '' ); continue; }
        if ( ! isset( $names[ $char ] ) ) { $out .= $char; continue; }
        $name = $names[ $char ][ in_array( $char, array( 'F', 'M' ), true ) ? $month : $day ];
        $out .= '\\' . implode( '\\', preg_split( '//u', $name, -1, PREG_SPLIT_NO_EMPTY ) );
    }
    return $out;
}

/** Shortcode page titles are application chrome; event and company titles remain authored content. */
add_filter( 'document_title_parts', function ( $parts ) {
    if ( ! is_page() ) { return $parts; }
    $page = get_queried_object();
    $titles = array(
        'b2b_landing' => __( 'Home', 'eventexpo' ), 'b2b_events' => __( 'Events', 'eventexpo' ),
        'b2b_my_company' => __( 'My company', 'eventexpo' ), 'b2b_my_registrations' => __( 'My registrations', 'eventexpo' ),
        'b2b_my_meetings' => __( 'My meetings', 'eventexpo' ),
    );
    foreach ( $titles as $shortcode => $title ) {
        if ( has_shortcode( $page->post_content, $shortcode ) ) { $parts['title'] = $title; }
    }
    if ( function_exists( 'um_is_core_page' ) ) {
        foreach ( array( 'login' => __( 'Log in', 'eventexpo' ), 'register' => __( 'Register company', 'eventexpo' ), 'password-reset' => __( 'Reset your password', 'eventexpo' ), 'account' => __( 'Account', 'eventexpo' ) ) as $route => $title ) {
            if ( um_is_core_page( $route ) ) { $parts['title'] = $title; }
        }
    }
    return $parts;
} );

/** Save the profile language before the document's lang attribute and head are rendered. */
add_action( 'template_redirect', function () {
    if ( ! is_user_logged_in() || ! b2b_company_account_has_access( get_current_user_id() ) || ! b2b_is_app_page() ) { return; }
    $locale = $_POST['b2b_locale'] ?? '';
    $nonce = $_POST['b2b_company_nonce'] ?? '';
    if ( ! b2b_valid_locale( $locale ) || ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'b2b_update_company' ) ) { return; }
    switch_to_locale( $locale );
    update_user_meta( get_current_user_id(), 'locale', $locale );
    b2b_set_language_cookie( $locale );
}, 1 );

add_action( 'admin_notices', function () {
    if ( current_user_can( 'manage_options' ) && ! in_array( 'bs_BA', get_available_languages(), true ) ) {
        echo '<div class="notice notice-warning"><p>' . esc_html__( 'Install the Bosnian WordPress language pack in Settings → General before enabling Bosnian emails.', 'eventexpo' ) . '</p></div>';
    }
} );
