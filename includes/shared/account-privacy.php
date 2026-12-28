<?php
/**
 * Keep account names private: WordPress and Ultimate Member publish user logins
 * and display names in several places (REST users, author archives, UM profiles,
 * oEmbed, feeds, wp-login errors). The app never uses those pages, so they are
 * closed to everyone who cannot manage users.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_can_see_accounts() { return current_user_can( 'list_users' ); }

// REST: /wp/v2/users lists logins (slugs) of anyone with published posts.
add_filter( 'rest_endpoints', function ( $endpoints ) {
    if ( b2b_can_see_accounts() ) { return $endpoints; }
    foreach ( array_keys( $endpoints ) as $route ) {
        if ( 0 === strpos( $route, '/wp/v2/users' ) ) { unset( $endpoints[ $route ] ); }
    }
    return $endpoints;
} );

// Author archives, ?author=N and UM profile/member pages reveal logins; send visitors home.
// Runs on parse_request, before the main query, where UM's page restrictions redirect
// to the login page with the requested profile URL in redirect_to.
add_action( 'parse_request', function ( $wp ) {
    if ( b2b_can_see_accounts() ) { return; }
    $vars = $wp->query_vars;
    $hit  = isset( $_GET['author'] ) || ! empty( $vars['author'] ) || ! empty( $vars['author_name'] ) || ! empty( $vars['um_user'] );
    if ( ! $hit && function_exists( 'UM' ) ) {
        $page = ! empty( $vars['page_id'] ) ? (int) $vars['page_id'] : 0;
        if ( ! $page && ! empty( $vars['pagename'] ) ) { $found = get_page_by_path( $vars['pagename'] ); $page = $found ? (int) $found->ID : 0; }
        $hit = $page && in_array( $page, array( (int) UM()->options()->get( 'core_user' ), (int) UM()->options()->get( 'core_members' ) ), true );
    }
    if ( $hit ) {
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }
}, 0 );

// WordPress core sitemaps list author URLs.
add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
    return 'users' === $name ? false : $provider;
}, 10, 2 );

// oEmbed responses carry the author's display name and archive link.
add_filter( 'oembed_response_data', function ( $data ) {
    unset( $data['author_name'], $data['author_url'] );
    return $data;
} );

// Feeds print the author's display name for each post.
add_filter( 'the_author', function ( $name ) {
    return is_feed() ? get_bloginfo( 'name' ) : $name;
} );

// wp-login.php says whether a username exists; give one message for every failed login.
add_filter( 'authenticate', function ( $user ) {
    if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
        return new WP_Error( 'incorrect_password', __( 'The email, username or password is incorrect.', 'eventexpo' ) );
    }
    return $user;
}, 100 );

// wp-login.php lost-password says when no account matches; the UM reset page does not, so use it.
add_action( 'login_form_lostpassword', function () {
    $reset = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'password-reset' ) : '';
    if ( $reset ) { wp_safe_redirect( $reset ); exit; }
} );

// XML-RPC accepts unlimited password guesses per request; the app does not use it.
add_filter( 'xmlrpc_enabled', '__return_false' );
