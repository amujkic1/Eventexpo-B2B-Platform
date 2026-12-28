<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Render a plugin template with data supplied by its handler.
 */
function b2b_render_template( $template, array $context = array() ) {

    if ( ! preg_match( '/\A[a-z0-9]+(?:[-\/][a-z0-9]+)*\z/', $template ) ) {
        throw new InvalidArgumentException( __( 'Invalid template name.', 'eventexpo' ) );
    }

    $template_path = dirname( __DIR__, 2 ) . '/templates/' . $template . '.php';

    if ( ! is_file( $template_path ) ) {
        throw new InvalidArgumentException( __( 'Template not found:', 'eventexpo' ) . ' ' . $template );
    }

    extract( $context, EXTR_SKIP );

    $buffer_level = ob_get_level();
    ob_start();

    try {
        require $template_path;
        return ob_get_clean();
    } catch ( Throwable $error ) {
        while ( ob_get_level() > $buffer_level ) {
            ob_end_clean();
        }

        throw $error;
    }
}

function b2b_asset_url( $file ) {
    return plugins_url( 'assets/' . $file, dirname( __DIR__, 2 ) . '/eventexpo-b2b-core.php' );
}

/** Native country suggestions; keep text values compatible with existing metadata. */
function b2b_country_datalist( $id, $countries = null ) {
    if ( null === $countries ) {
        $countries = function_exists( 'UM' ) ? UM()->builtin()->get( 'countries' ) : array();
    }
    $html = '<datalist id="' . esc_attr( $id ) . '">';
    foreach ( $countries as $country ) {
        $html .= '<option value="' . esc_attr( $country ) . '"></option>';
    }
    return $html . '</datalist>';
}

function b2b_enqueue_assets() {
    wp_enqueue_style( 'eventexpo-b2b', b2b_asset_url( 'css/ui.css' ), array(), filemtime( dirname( __DIR__, 2 ) . '/assets/css/ui.css' ) );
    wp_enqueue_style( 'eventexpo-global', b2b_asset_url( 'css/global.css' ), array( 'eventexpo-b2b' ), filemtime( dirname( __DIR__, 2 ) . '/assets/css/global.css' ) );
    wp_enqueue_script( 'eventexpo-b2b', b2b_asset_url( 'js/ui.js' ), array(), filemtime( dirname( __DIR__, 2 ) . '/assets/js/ui.js' ), true );
    wp_enqueue_script( 'eventexpo-filters', b2b_asset_url( 'js/filters.js' ), array(), filemtime( dirname( __DIR__, 2 ) . '/assets/js/filters.js' ), true );
}
add_action( 'wp_enqueue_scripts', 'b2b_enqueue_assets' );

/** Identify app routes by their content, so custom page slugs also work. */
function b2b_is_app_page() {
    if ( is_singular( 'event' ) ) {
        return true;
    }
    if ( ! is_page() ) {
        return false;
    }
    // Use UM's assigned pages, so login and registration also work with custom slugs.
    if ( function_exists( 'um_is_core_page' ) && ( um_is_core_page( 'register' ) || um_is_core_page( 'login' ) || um_is_core_page( 'password-reset' ) || um_is_core_page( 'account' ) ) ) {
        return true;
    }
    $page = get_queried_object();
    if ( ! $page instanceof WP_Post ) {
        return false;
    }
    foreach ( array( 'b2b_dashboard', 'b2b_companies_directory', 'b2b_my_company', 'b2b_events', 'b2b_my_registrations', 'b2b_my_meetings', 'b2b_landing' ) as $shortcode ) {
        if ( has_shortcode( $page->post_content, $shortcode ) ) {
            return true;
        }
    }
    return false;
}

/** Keep theme headers, page titles and content wrappers outside the app. */
function b2b_app_page_template( $template ) {
    return b2b_is_app_page()
        ? dirname( __DIR__, 2 ) . '/templates/shared/document.php'
        : $template;
}
add_filter( 'template_include', 'b2b_app_page_template', 99 );

function b2b_app_body_class( $classes ) {
    if ( b2b_is_app_page() ) {
        $classes[] = 'ee-app-page';
    }
    return $classes;
}
add_filter( 'body_class', 'b2b_app_body_class' );

/**
 * Resolve navigation against published shortcode pages, including custom slugs.
 */
function b2b_page_url( $shortcode, $fallback ) {
    if ( 'b2b_dashboard' === $shortcode ) { return b2b_page_url( 'b2b_events', 'events' ); }
    static $urls = array();
    if ( 'b2b_manage_event' === $shortcode ) { return admin_url( 'edit.php?post_type=event' ); }
    if ( ! isset( $urls[ $shortcode ] ) ) {
        $urls[ $shortcode ] = home_url( '/' . $fallback . '/' );
        $pages = get_posts( array(
            'post_type' => 'page', 'post_status' => 'publish',
            'posts_per_page' => -1, 's' => '[' . $shortcode,
        ) );
        foreach ( $pages as $page ) {
            if ( has_shortcode( $page->post_content, $shortcode ) ) {
                $urls[ $shortcode ] = get_permalink( $page->ID );
                break;
            }
        }
    }
    return apply_filters( 'b2b_page_url', $urls[ $shortcode ], $shortcode );
}

function b2b_render_app( $template, array $context = array(), $active = '' ) {
    $content = b2b_render_template( $template, $context );
    $account = wp_get_current_user();
    $navigation = array();
    $user_id = get_current_user_id();
    if ( b2b_user_can_view_events( $user_id ) ) {
        $navigation['events'] = array( 'label' => __( 'Events', 'eventexpo' ), 'url' => b2b_page_url( 'b2b_events', 'events' ) );
    }
    $navigation['company'] = array( 'label' => __( 'My company', 'eventexpo' ), 'url' => b2b_page_url( 'b2b_my_company', 'my-company' ) );
    if ( b2b_get_user_company_id( $user_id ) && b2b_user_is_company( $user_id ) ) {
        $navigation['meetings'] = array( 'label' => __( 'My meetings', 'eventexpo' ), 'url' => b2b_my_meetings_url() );
        $navigation['registrations'] = array( 'label' => __( 'My registrations', 'eventexpo' ), 'url' => b2b_page_url( 'b2b_my_registrations', 'my-registrations' ) );
    }
    $profile_url = b2b_page_url( 'b2b_my_company', 'my-company' );
    return b2b_render_template( 'shared/app', compact( 'content', 'account', 'navigation', 'profile_url', 'active' ) );
}

function b2b_initials( $name ) {
    $words = preg_split( '/\s+/u', trim( wp_strip_all_tags( $name ) ), -1, PREG_SPLIT_NO_EMPTY );
    $initials = '';
    if ( 1 === count( $words ) ) {
        $initials = function_exists( 'mb_substr' ) ? mb_substr( $words[0], 0, 2 ) : substr( $words[0], 0, 2 );
        return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initials ) : strtoupper( $initials );
    }
    foreach ( array_slice( $words, 0, 2 ) as $word ) {
        $initials .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 );
    }
    return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initials ) : strtoupper( $initials );
}

function b2b_icon( $name ) {
    $icons = array( 'arrow-right', 'arrow-left', 'building-2', 'download', 'calendar-days', 'check', 'chevron-right', 'external-link', 'globe', 'image', 'log-out', 'mail', 'map-pin', 'menu', 'phone', 'plus', 'rotate-ccw', 'save', 'search', 'settings-2', 'users', 'video', 'x' );
    if ( ! in_array( $name, $icons, true ) ) {
        return '';
    }
    // Versioned like the stylesheets, so caching servers fetch new icons after a deploy.
    static $sprite = null;
    if ( null === $sprite ) {
        $file = dirname( __DIR__, 2 ) . '/assets/icons/lucide.svg';
        $sprite = add_query_arg( 'ver', file_exists( $file ) ? filemtime( $file ) : 1, b2b_asset_url( 'icons/lucide.svg' ) );
    }
    return '<svg class="ee-icon" width="18" height="18" aria-hidden="true" focusable="false"><use href="' . esc_url( $sprite . '#' . $name ) . '"></use></svg>';
}

function b2b_date_parts( $value ) {
    $date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $value );
    if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
        return array( 'month' => __( 'TBA', 'eventexpo' ), 'day' => '-', 'label' => __( 'Date to be announced', 'eventexpo' ) );
    }
    return array( 'month' => b2b_local_date( b2b_date_format( 'M' ), $date->getTimestamp() ), 'day' => $date->format( 'j' ), 'label' => b2b_local_date( b2b_date_format( 'j M Y' ), $date->getTimestamp() ) );
}

function b2b_status_label( $status ) {
    $labels = array( 'publish' => __( 'Published', 'eventexpo' ), 'pending' => __( 'Pending', 'eventexpo' ), 'draft' => __( 'Draft', 'eventexpo' ) );
    return $labels[ $status ] ?? b2b_display_label( $status );
}

/** Labels for stored enum values; database keys and history stay language independent. */
function b2b_display_label( $value ) {
    $labels = array(
        'pending' => __( 'Pending', 'eventexpo' ), 'approved' => __( 'Approved', 'eventexpo' ),
        'active' => __( 'Active', 'eventexpo' ), 'rejected' => __( 'Rejected', 'eventexpo' ),
        'cancelled' => __( 'Cancelled', 'eventexpo' ), 'paused' => __( 'Paused', 'eventexpo' ),
        'deactivated' => __( 'Deactivated', 'eventexpo' ), 'reactivated' => __( 'Reactivated', 'eventexpo' ),
        'deactivate' => __( 'Deactivate', 'eventexpo' ), 'reactivate' => __( 'Reactivate', 'eventexpo' ),
        'review reopened' => __( 'Review reopened', 'eventexpo' ), 'text' => __( 'Text', 'eventexpo' ),
        'email' => __( 'Email', 'eventexpo' ), 'number' => __( 'Number', 'eventexpo' ),
    );
    return $labels[ $value ] ?? ucfirst( $value );
}

function b2b_ui_language_attributes() {
    $labels = array(
        'showPassword' => __( 'Show password', 'eventexpo' ), 'hidePassword' => __( 'Hide password', 'eventexpo' ),
        'logo' => __( 'Selected company logo', 'eventexpo' ), 'timezone' => __( 'Sarajevo', 'eventexpo' ),
        // Dropdown and date pickers (assets/js/filters.js).
        'anyDate' => __( 'Any date', 'eventexpo' ), 'thisMonth' => __( 'This month', 'eventexpo' ),
        'nextMonth' => __( 'Next month', 'eventexpo' ), 'nextThreeMonths' => __( 'Next 3 months', 'eventexpo' ),
        'previousMonthView' => __( 'Previous month', 'eventexpo' ), 'nextMonthView' => __( 'Following month', 'eventexpo' ),
        /* translators: %s: a date */
        'fromDate' => __( 'From %s', 'eventexpo' ),
        /* translators: %s: a date */
        'untilDate' => __( 'Until %s', 'eventexpo' ),
        'chooseDate' => __( 'Select a date', 'eventexpo' ), 'clearDates' => __( 'Clear dates', 'eventexpo' ), 'clear' => __( 'Clear', 'eventexpo' ), 'apply' => __( 'Apply', 'eventexpo' ),
    );
    // Browsers ship little or no Bosnian date data, so the picker takes WordPress's names (Monday first).
    if ( 'bs_BA' === determine_locale() ) {
        $names = array( array(), array(), array(), array() );
        for ( $i = 0; $i < 12; $i++ ) {
            $time = gmmktime( 12, 0, 0, $i + 1, 1, 2026 );
            $names[0][] = mb_strtolower( b2b_local_date( 'F', $time, new DateTimeZone( 'UTC' ) ) );
            $names[1][] = mb_strtolower( b2b_local_date( 'M', $time, new DateTimeZone( 'UTC' ) ) );
        }
        for ( $i = 0; $i < 7; $i++ ) {
            $time = gmmktime( 12, 0, 0, 1, 5 + $i, 2026 );
            $names[2][] = mb_strtolower( b2b_local_date( 'l', $time, new DateTimeZone( 'UTC' ) ) );
            $names[3][] = mb_strtolower( b2b_local_date( 'D', $time, new DateTimeZone( 'UTC' ) ) );
        }
        $labels['dateNames'] = implode( '|', array_map( function ( $list ) { return implode( ',', $list ); }, $names ) );
    }
    $attributes = array();
    foreach ( $labels as $name => $label ) { $attributes[] = 'data-ee-' . strtolower( preg_replace( '/([A-Z])/', '-$1', $name ) ) . '="' . esc_attr( $label ) . '"'; }
    return implode( ' ', $attributes );
}
