<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/*
 * Public landing page (PRD §4.1, LP-01 to LP-08). The [b2b_landing] page is the
 * site's front page. Its texts, photos and contact details are edited under
 * Settings → Landing page; sections without content are left out. Events are
 * never listed here: they are visible to registered companies only (PRD §9.1).
 */

const B2B_LANDING_OPTION = 'b2b_landing';
const B2B_LANDING_PAGE_VERSION = 1;
const B2B_LANDING_TYPE_COUNT = 4;

/** Stored values merged over the defaults; every key is always present. */
function b2b_landing_content() {
    $defaults = array(
        'headline'    => 'Where companies meet the right partners',
        'intro'       => 'We organise trade fairs, conferences, business forums and networking events. Register your company once, join our events and arrange B2B meetings with other participants.',
        'hero_image'  => 0,
        'about'       => '',
        'about_image' => 0,
        'types'       => array(
            array( 'title' => 'Trade fairs', 'text' => 'Exhibit your products and meet buyers and suppliers face to face.', 'image' => 0 ),
            array( 'title' => 'Conferences', 'text' => 'Talks and panels on the topics that shape your industry.', 'image' => 0 ),
            array( 'title' => 'Business forums', 'text' => 'Focused discussions between companies, institutions and experts.', 'image' => 0 ),
            array( 'title' => 'Networking events', 'text' => 'Informal evenings to meet people from other companies.', 'image' => 0 ),
        ),
        'gallery'     => array(),
        'address'     => '',
        'phone'       => '',
        'email'       => '',
        'hours'       => '',
        'map_url'     => '',
    );
    $stored = get_option( B2B_LANDING_OPTION, array() );
    $content = array_merge( $defaults, is_array( $stored ) ? array_intersect_key( $stored, $defaults ) : array() );
    $types = is_array( $content['types'] ) ? array_values( $content['types'] ) : array();
    $content['types'] = array();
    for ( $i = 0; $i < B2B_LANDING_TYPE_COUNT; $i++ ) {
        $content['types'][] = array_merge( $defaults['types'][ $i ], isset( $types[ $i ] ) && is_array( $types[ $i ] ) ? $types[ $i ] : array() );
    }
    $content['gallery'] = array_values( array_filter( array_map( 'absint', (array) $content['gallery'] ) ) );
    return apply_filters( 'b2b_landing_content', $content );
}

/** Lines of a textarea value, without blanks. */
function b2b_landing_lines( $value ) {
    return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $value ) ), 'strlen' ) );
}

/** Only Google Maps embed URLs may be framed. */
function b2b_landing_map_url( $url ) {
    $url = trim( (string) $url );
    return preg_match( '#\Ahttps://www\.google\.com/maps/embed\?[^\s"<>]+\z#', $url ) ? $url : '';
}

function b2b_landing_image_id( $id ) {
    $id = absint( $id );
    return $id && wp_attachment_is_image( $id ) ? $id : 0;
}

function b2b_landing_shortcode() {
    $content = b2b_landing_content();
    $login_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
    $content['gallery'] = array_values( array_filter( array_map( 'b2b_landing_image_id', $content['gallery'] ) ) );
    $contact = array_filter( array(
        'address' => trim( $content['address'] ),
        'phone'   => trim( $content['phone'] ),
        'email'   => is_email( $content['email'] ) ? $content['email'] : '',
        'hours'   => trim( $content['hours'] ),
    ), 'strlen' );
    return b2b_render_template( 'landing/landing', array(
        'content'       => $content,
        'name'          => get_bloginfo( 'name' ) ?: 'EventExpo B2B',
        'contact'       => $contact,
        'map_url'       => b2b_landing_map_url( $content['map_url'] ),
        'login_url'     => $login_url ?: wp_login_url(),
        'signup_url'    => function_exists( 'um_get_core_page' ) ? um_get_core_page( 'register' ) : '',
        'dashboard_url' => is_user_logged_in() ? b2b_page_url( 'b2b_dashboard', 'b2b-dashboard' ) : '',
    ) );
}
add_shortcode( 'b2b_landing', 'b2b_landing_shortcode' );

function b2b_is_landing_page() {
    $page = is_page() ? get_queried_object() : null;
    return $page instanceof WP_Post && has_shortcode( $page->post_content, 'b2b_landing' );
}

function b2b_enqueue_landing_assets() {
    if ( b2b_is_landing_page() ) {
        $file = dirname( __DIR__, 2 ) . '/assets/css/landing.css';
        wp_enqueue_style( 'eventexpo-landing', b2b_asset_url( 'css/landing.css' ), array( 'eventexpo-global' ), filemtime( $file ) );
    }
}
add_action( 'wp_enqueue_scripts', 'b2b_enqueue_landing_assets' );

/**
 * Create the Home page once and make it the front page, unless the site
 * already shows another page there that is not the dashboard.
 */
function b2b_setup_landing_page() {
    if ( ! current_user_can( 'manage_options' ) || (int) get_option( 'b2b_landing_page_version' ) >= B2B_LANDING_PAGE_VERSION ) {
        return;
    }
    $page_id = 0;
    foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 's' => '[b2b_landing', 'posts_per_page' => -1 ) ) as $page ) {
        if ( has_shortcode( $page->post_content, 'b2b_landing' ) ) {
            $page_id = $page->ID;
            break;
        }
    }
    if ( ! $page_id ) {
        $page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Home', 'post_name' => 'home', 'post_content' => '[b2b_landing]' ), true );
        if ( is_wp_error( $page_id ) ) {
            return;
        }
    }
    $front = (int) get_option( 'page_on_front' );
    $front_post = $front ? get_post( $front ) : null;
    $replaceable = 'page' !== get_option( 'show_on_front' ) || ! $front_post || 'publish' !== $front_post->post_status
        || has_shortcode( $front_post->post_content, 'b2b_dashboard' );
    if ( $replaceable && 'publish' === get_post_status( $page_id ) ) {
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', (int) $page_id );
    }
    b2b_landing_repoint_company_redirects();
    update_option( 'b2b_landing_page_version', B2B_LANDING_PAGE_VERSION, false );
}
add_action( 'admin_init', 'b2b_setup_landing_page', 6 );

/**
 * Ultimate Member stores the company role's after-login and after-activation
 * URLs. While the dashboard was the front page they were saved as the site
 * root, which is now the landing page: point them at the dashboard page.
 */
function b2b_landing_repoint_company_redirects() {
    $dashboard = 0;
    foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[b2b_dashboard', 'posts_per_page' => -1 ) ) as $page ) {
        if ( has_shortcode( $page->post_content, 'b2b_dashboard' ) ) {
            $dashboard = $page->ID;
            break;
        }
    }
    $url = $dashboard ? get_permalink( $dashboard ) : '';
    $meta = get_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta' );
    if ( ! $url || untrailingslashit( $url ) === untrailingslashit( home_url() ) || ! is_array( $meta ) ) {
        return;
    }
    $changed = false;
    foreach ( array( '_um_url_email_activate', '_um_login_redirect_url' ) as $key ) {
        if ( isset( $meta[ $key ] ) && untrailingslashit( (string) $meta[ $key ] ) === untrailingslashit( home_url() ) ) {
            $meta[ $key ] = $url;
            $changed = true;
        }
    }
    if ( $changed ) {
        update_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta', $meta );
    }
}
