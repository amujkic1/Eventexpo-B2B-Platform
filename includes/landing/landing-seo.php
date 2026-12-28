<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/*
 * Search and share details for the landing page, in the visitor's language:
 * title, description, image and locale. SiteSEO reads them through its post
 * meta when its own fields for the page are empty. Without an SEO plugin they
 * are printed here. Other SEO plugins are left alone.
 */

/** Title, description, share image and locale of the landing page. */
function b2b_landing_seo() {
    static $cache = array();
    $locale = determine_locale();
    if ( isset( $cache[ $locale ] ) ) {
        return $cache[ $locale ];
    }
    $content = b2b_landing_content();
    $name = get_bloginfo( 'name' ) ?: 'EventExpo B2B';
    $headline = trim( (string) $content['headline'] );
    $description = trim( preg_replace( '/\s+/u', ' ', (string) $content['intro'] ) );
    if ( mb_strlen( $description ) > 160 ) {
        $cut = mb_substr( $description, 0, 157 );
        $space = mb_strrpos( $cut, ' ' );
        $description = rtrim( false !== $space ? mb_substr( $cut, 0, $space ) : $cut, ' ,.;:' ) . '…';
    }
    $image_id = b2b_landing_image_id( $content['hero_image'] ) ?: b2b_landing_image_id( $content['about_image'] );
    $image = $image_id ? wp_get_attachment_image_src( $image_id, 'large' ) : false;
    return $cache[ $locale ] = array(
        'title'        => '' !== $headline ? $headline . ' | ' . $name : $name,
        'description'  => $description,
        'image'        => $image ? $image[0] : b2b_asset_url( 'images/og-default.png' ),
        'image_width'  => $image ? (int) $image[1] : 1200,
        'image_height' => $image ? (int) $image[2] : 630,
        'locale'       => $locale,
    );
}

function b2b_landing_seo_plugin() {
    if ( defined( 'SITESEO_VERSION' ) ) {
        return 'siteseo';
    }
    return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ? 'other' : '';
}

function b2b_landing_seo_applies() {
    return ! is_admin() && ! is_feed() && b2b_is_landing_page();
}

/** SiteSEO: fill the page's empty SEO fields with the landing values. */
function b2b_landing_siteseo_meta( $value, $object_id, $meta_key, $single ) {
    $fields = array( '_siteseo_titles_title' => 'title', '_siteseo_titles_desc' => 'description', '_siteseo_social_fb_img' => 'image' );
    if ( ! isset( $fields[ $meta_key ] ) || ! b2b_landing_seo_applies() || (int) $object_id !== (int) get_queried_object_id() ) {
        return $value;
    }
    remove_filter( 'get_post_metadata', 'b2b_landing_siteseo_meta', 10 );
    $stored = get_post_meta( $object_id, $meta_key, true );
    add_filter( 'get_post_metadata', 'b2b_landing_siteseo_meta', 10, 4 );
    if ( '' !== trim( (string) $stored ) ) {
        return $value;
    }
    return array( b2b_landing_seo()[ $fields[ $meta_key ] ] );
}

/** SiteSEO prints og:locale from get_locale(): give it the visitor's language while its tags print. */
function b2b_landing_siteseo_locale_start() {
    if ( b2b_landing_seo_applies() ) {
        add_filter( 'locale', 'b2b_request_locale', 99 );
    }
}
function b2b_landing_siteseo_locale_end() {
    remove_filter( 'locale', 'b2b_request_locale', 99 );
}

function b2b_landing_document_title( $title ) {
    return b2b_landing_seo_applies() ? b2b_landing_seo()['title'] : $title;
}

function b2b_landing_print_meta() {
    if ( ! b2b_landing_seo_applies() ) {
        return;
    }
    $seo = b2b_landing_seo();
    $tags = array(
        array( 'name', 'description', $seo['description'] ),
        array( 'property', 'og:type', 'website' ),
        array( 'property', 'og:site_name', get_bloginfo( 'name' ) ?: 'EventExpo B2B' ),
        array( 'property', 'og:locale', $seo['locale'] ),
        array( 'property', 'og:url', home_url( '/' ) ),
        array( 'property', 'og:title', $seo['title'] ),
        array( 'property', 'og:description', $seo['description'] ),
        array( 'property', 'og:image', $seo['image'] ),
        array( 'property', 'og:image:width', (string) $seo['image_width'] ),
        array( 'property', 'og:image:height', (string) $seo['image_height'] ),
        array( 'name', 'twitter:card', 'summary_large_image' ),
    );
    foreach ( $tags as $tag ) {
        if ( '' !== $tag[2] ) {
            printf( '<meta %s="%s" content="%s">' . "\n", $tag[0], esc_attr( $tag[1] ), esc_attr( $tag[2] ) );
        }
    }
}

function b2b_landing_seo_hooks() {
    $plugin = b2b_landing_seo_plugin();
    if ( 'siteseo' === $plugin ) {
        add_filter( 'get_post_metadata', 'b2b_landing_siteseo_meta', 10, 4 );
        add_action( 'wp_head', 'b2b_landing_siteseo_locale_start', 0 );
        add_action( 'wp_head', 'b2b_landing_siteseo_locale_end', 2 );
    } elseif ( '' === $plugin ) {
        add_filter( 'pre_get_document_title', 'b2b_landing_document_title', 20 );
        add_action( 'wp_head', 'b2b_landing_print_meta', 1 );
    }
}
add_action( 'plugins_loaded', 'b2b_landing_seo_hooks' );
