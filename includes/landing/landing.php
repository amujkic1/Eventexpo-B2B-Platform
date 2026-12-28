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
function b2b_landing_defaults() {
    return array(
        'headline'    => __( 'Where companies meet the right partners', 'eventexpo' ),
        'intro'       => __( 'We organise trade fairs, conferences, business forums and networking events. Register your company once, join our events and arrange B2B meetings with other participants.', 'eventexpo' ),
        'hero_image'  => 0,
        'about_heading' => __( 'Connecting companies across the region', 'eventexpo' ),
        'about'       => '',
        'about_image' => 0,
        'types'       => array(
            array( 'title' => __( 'Trade fairs', 'eventexpo' ), 'text' => __( 'Exhibit your products and meet buyers and suppliers face to face.', 'eventexpo' ), 'image' => 0 ),
            array( 'title' => __( 'Conferences', 'eventexpo' ), 'text' => __( 'Talks and panels on the topics that shape your industry.', 'eventexpo' ), 'image' => 0 ),
            array( 'title' => __( 'Business forums', 'eventexpo' ), 'text' => __( 'Focused discussions between companies, institutions and experts.', 'eventexpo' ), 'image' => 0 ),
            array( 'title' => __( 'Networking events', 'eventexpo' ), 'text' => __( 'Informal evenings to meet people from other companies.', 'eventexpo' ), 'image' => 0 ),
        ),
        'gallery'     => array(),
        'address'     => '',
        'phone'       => '',
        'email'       => '',
        'hours'       => '',
        'map_url'     => '',
    );
}
function b2b_landing_content( $localized = true ) {
    $defaults = $localized ? b2b_landing_defaults() : b2b_with_locale( 'bs_BA', 'b2b_landing_defaults' );
    $english_defaults = b2b_with_locale( 'en_US', 'b2b_landing_defaults' );
    $stored = get_option( B2B_LANDING_OPTION, array() );
    $stored = is_array( $stored ) ? $stored : array();
    foreach ( array( 'headline', 'intro', 'about_heading', 'about', 'address', 'hours' ) as $key ) {
        $defaults[ $key . '_en' ] = $stored[ $key ] ?? $english_defaults[ $key ];
    }
    $content = array_merge( $defaults, is_array( $stored ) ? array_intersect_key( $stored, $defaults ) : array() );
    $types = is_array( $content['types'] ) ? array_values( $content['types'] ) : array();
    $content['types'] = array();
    for ( $i = 0; $i < B2B_LANDING_TYPE_COUNT; $i++ ) {
        $type = array_merge( $defaults['types'][ $i ], isset( $types[ $i ] ) && is_array( $types[ $i ] ) ? $types[ $i ] : array() );
        foreach ( array( 'title', 'text' ) as $key ) {
            $type[ $key . '_en' ] = $type[ $key . '_en' ] ?? ( $types[ $i ][ $key ] ?? $english_defaults['types'][ $i ][ $key ] );
            if ( $localized && 'en_US' === determine_locale() && '' !== $type[ $key . '_en' ] ) { $type[ $key ] = $type[ $key . '_en' ]; }
        }
        $content['types'][] = $type;
    }
    $content['gallery'] = array_values( array_filter( array_map( 'absint', (array) $content['gallery'] ) ) );
    if ( $localized && 'en_US' === determine_locale() ) {
        foreach ( array( 'headline', 'intro', 'about_heading', 'about', 'address', 'hours' ) as $key ) {
            if ( '' !== $content[ $key . '_en' ] ) { $content[ $key ] = $content[ $key . '_en' ]; }
        }
    }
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
        'events_url'    => is_user_logged_in() ? b2b_page_url( 'b2b_events', 'events' ) : '',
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
        $page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => __( 'Home', 'eventexpo' ), 'post_name' => 'home', 'post_content' => '[b2b_landing]' ), true );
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

/** Repoint role URLs left at the former dashboard/front page to Events. */
function b2b_landing_repoint_company_redirects() {
    $url = b2b_page_url( 'b2b_events', 'events' );
    $meta = get_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta' );
    if ( ! is_array( $meta ) ) { return; }
    $changed = false;
    foreach ( array( '_um_url_email_activate', '_um_login_redirect_url' ) as $key ) {
        if ( isset( $meta[ $key ] ) && ( untrailingslashit( (string) $meta[ $key ] ) === untrailingslashit( home_url() ) || b2b_is_company_dashboard_url( (string) $meta[ $key ] ) ) ) {
            $meta[ $key ] = $url; $changed = true;
        }
    }
    if ( $changed ) { update_option( 'um_role_' . B2B_COMPANY_ROLE . '_meta', $meta ); }
}
