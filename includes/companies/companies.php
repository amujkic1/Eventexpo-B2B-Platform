<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the Company custom post type.
 */
function b2b_register_company_post_type() {

    $labels = array(
        'name'          => __( 'Companies', 'eventexpo' ),
        'singular_name' => __( 'Company', 'eventexpo' ),
        'add_new'       => __( 'Add New', 'eventexpo' ),
        'add_new_item'  => __( 'Add New Company', 'eventexpo' ),
        'edit_item'     => __( 'Edit Company', 'eventexpo' ),
        'new_item'      => __( 'New Company', 'eventexpo' ),
        'view_item'     => __( 'View Company', 'eventexpo' ),
        'search_items'  => __( 'Search Companies', 'eventexpo' ),
        'not_found'     => __( 'No companies found', 'eventexpo' ),
    );

    $args = array(
        'labels'       => $labels,
        'public'       => false,
        'publicly_queryable' => false,
        'exclude_from_search' => true,
        'show_ui'      => true,
        'show_in_menu' => 'b2b-overview',
        'show_in_rest' => false,
        'has_archive'  => false,
        'rewrite'      => false,
        'query_var'    => false,
        'capability_type' => array( 'b2b_company', 'b2b_companies' ),
        'map_meta_cap' => true,
        'capabilities' => array_fill_keys( array(
            'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts',
            'delete_posts', 'delete_private_posts', 'delete_published_posts',
            'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts',
        ), 'manage_options' ),
        'menu_icon'    => 'dashicons-building',
        'supports'     => array( 'title', 'editor', 'thumbnail' ),
    );

    // Company profiles are created at signup and maintained by their owners.
    $args['capabilities']['create_posts'] = 'do_not_allow';
    register_post_type( 'company', $args );
}

add_action( 'init', 'b2b_register_company_post_type' );


/**
 * Register the Industry taxonomy for companies.
 */
function b2b_register_industry_taxonomy() {

    $labels = array(
        'name'              => __( 'Industries', 'eventexpo' ),
        'singular_name'     => __( 'Industry', 'eventexpo' ),
        'search_items'      => __( 'Search Industries', 'eventexpo' ),
        'all_items'         => __( 'All Industries', 'eventexpo' ),
        'parent_item'       => __( 'Parent Industry', 'eventexpo' ),
        'parent_item_colon' => __( 'Parent Industry:', 'eventexpo' ),
        'edit_item'         => __( 'Edit Industry', 'eventexpo' ),
        'update_item'       => __( 'Update Industry', 'eventexpo' ),
        'add_new_item'      => __( 'Add New Industry', 'eventexpo' ),
        'new_item_name'     => __( 'New Industry Name', 'eventexpo' ),
        'menu_name'         => __( 'Industries', 'eventexpo' ),
    );

    $args = array(
        'labels'            => $labels,
        'public'            => false,
        'publicly_queryable' => false,
        'show_ui'           => true,
        'hierarchical'      => true,
        'show_admin_column' => true,
        'show_in_rest'      => false,
        'capabilities'      => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), 'manage_options' ),
        'rewrite'           => false,
        'query_var'         => false,
    );

    register_taxonomy(
        'industry',
        array( 'company' ),
        $args
    );
}

add_action( 'init', 'b2b_register_industry_taxonomy' );

/** Close legacy rewrite routes too, before canonical redirects or theme rendering. */
add_action( 'template_redirect', function () {
    $object = get_queried_object();
    if ( ( $object instanceof WP_Post && 'company' === $object->post_type )
        || ( $object instanceof WP_Term && 'industry' === $object->taxonomy ) ) {
        nocache_headers();
        wp_die( __( 'Not found.', 'eventexpo' ), __( 'Not found', 'eventexpo' ), array( 'response' => 404 ) );
    }
}, 0 );
