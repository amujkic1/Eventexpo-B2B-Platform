<?php
/**
 * Company event registration (PRD §4.5, REG-01 to REG-05 and REG-10).
 *
 * One row per registration. `active_company_id` holds the company ID while the
 * registration is active and NULL once cancelled, so the unique key on
 * (event_id, active_company_id) allows one active registration per company and
 * event, while keeping cancelled rows as history. A per-event advisory lock
 * serialises the capacity check and the insert, so two companies cannot both
 * take the last place.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const B2B_COMPANY_REGISTRATION_SCHEMA = 1;

function b2b_company_registration_table() {
    global $wpdb;
    return $wpdb->prefix . 'b2b_event_company_registrations';
}

function b2b_install_company_registrations() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = b2b_company_registration_table();
    dbDelta( "CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        event_id bigint(20) unsigned NOT NULL,
        company_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'active',
        active_company_id bigint(20) unsigned NULL DEFAULT NULL,
        registered_at datetime NOT NULL,
        cancelled_at datetime NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY one_active (event_id,active_company_id),
        KEY company_id (company_id,status),
        KEY event_status (event_id,status)
    ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';' );
    $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
    if ( $exists ) {
        update_option( 'b2b_company_registration_schema', B2B_COMPANY_REGISTRATION_SCHEMA, false );
    }
    return $exists;
}

function b2b_company_registrations_ready() {
    return B2B_COMPANY_REGISTRATION_SCHEMA === (int) get_option( 'b2b_company_registration_schema' );
}

/** Create or upgrade the table when an administrator opens WP Admin, and on activation. */
function b2b_maybe_install_company_registrations() {
    if ( current_user_can( 'manage_options' ) && ! b2b_company_registrations_ready() ) {
        b2b_install_company_registrations();
    }
}
add_action( 'admin_init', 'b2b_maybe_install_company_registrations', 5 );

/** The company a user owns, or 0. */
function b2b_get_user_company_id( $user_id ) {
    $company_id = (int) get_user_meta( $user_id, 'company_id', true );
    return $company_id && 'company' === get_post_type( $company_id ) && (int) get_post_field( 'post_author', $company_id ) === (int) $user_id
        ? $company_id : 0;
}

function b2b_count_active_registrations( $event_id ) {
    global $wpdb;
    if ( ! b2b_company_registrations_ready() ) {
        return 0;
    }
    $table = b2b_company_registration_table();
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE event_id = %d AND status = 'active'", $event_id ) );
}

/** The company's active registration for an event, or null. */
function b2b_get_active_registration( $event_id, $company_id ) {
    global $wpdb;
    if ( ! $company_id || ! b2b_company_registrations_ready() || in_array( b2b_company_account_status( $company_id ), array( 'deactivated', 'awaiting_email_confirmation', 'awaiting_admin_review', 'rejected' ), true ) ) {
        return null;
    }
    $table = b2b_company_registration_table();
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE event_id = %d AND active_company_id = %d", $event_id, $company_id ) ) ?: null;
}

/** Places left, or null when the event has no limit. */
function b2b_event_places_left( $event_id ) {
    $max = get_post_meta( $event_id, 'max_companies', true );
    return '' === $max || ! ctype_digit( (string) $max ) ? null : max( 0, (int) $max - b2b_count_active_registrations( $event_id ) );
}

/**
 * Why an event takes no registrations, regardless of who asks; null when it does.
 * The deadline is required for registration to open, so events saved before
 * Phase 2 stay closed until an administrator completes them.
 */
function b2b_event_registration_closed_reason( $event_id, $now = null ) {
    $now = null === $now ? time() : (int) $now;
    if ( 'event' !== get_post_type( $event_id ) || 'publish' !== get_post_status( $event_id ) ) {
        return 'invalid_event';
    }
    $status = b2b_get_event_status( $event_id, $now );
    if ( 'cancelled' === $status ) {
        return 'event_cancelled';
    }
    if ( 'published' !== $status ) {
        return 'event_started';
    }
    $deadline = b2b_event_timestamp( $event_id, 'deadline' );
    if ( null === $deadline ) {
        return 'not_open';
    }
    return $deadline <= $now ? 'deadline_passed' : null;
}

function b2b_registration_messages() {
    return array(
        'registered'       => __( 'Your company is registered for this event.', 'eventexpo' ),
        'not_company'      => __( 'Only registered companies can register for events.', 'eventexpo' ),
        'invalid_event'    => __( 'This event is not available.', 'eventexpo' ),
        'event_cancelled'  => __( 'This event has been cancelled.', 'eventexpo' ),
        'event_started'    => __( 'Registration has closed: the event has already started.', 'eventexpo' ),
        'not_open'         => __( 'Registration is not open for this event.', 'eventexpo' ),
        'deadline_passed'  => __( 'The registration deadline has passed.', 'eventexpo' ),
        'already_registered' => __( 'Your company is already registered for this event.', 'eventexpo' ),
        'event_full'       => __( 'This event is full.', 'eventexpo' ),
        'unavailable'      => __( 'Registration is temporarily unavailable. Please try again.', 'eventexpo' ),
        'registration_cancelled' => __( 'Your registration has been cancelled.', 'eventexpo' ),
        'registration_not_found' => __( 'This registration could not be found or is already cancelled.', 'eventexpo' ),
        'cancel_closed'    => __( 'This registration can no longer be cancelled: the event has started or was cancelled.', 'eventexpo' ),
    );
}

function b2b_registration_error( $code ) {
    return new WP_Error( $code, b2b_registration_messages()[ $code ] ?? b2b_registration_messages()['unavailable'] );
}

/**
 * Register the user's company for an event (REG-03, REG-04, REG-05, REG-10).
 * Returns the registration ID or a WP_Error whose code is a key of b2b_registration_messages().
 */
function b2b_register_company_for_event( $user_id, $event_id ) {
    return b2b_with_company_access_lock( b2b_get_user_company_id( $user_id ), function () use ( $user_id, $event_id ) {
        return b2b_register_company_for_event_locked( $user_id, $event_id );
    } );
}

function b2b_register_company_for_event_locked( $user_id, $event_id ) {
    global $wpdb;
    clean_user_cache( $user_id );
    $event_id   = absint( $event_id );
    $company_id = b2b_get_user_company_id( $user_id );
    if ( ! $company_id || ! b2b_user_is_company( $user_id ) ) {
        return b2b_registration_error( 'not_company' );
    }
    if ( ! b2b_user_can_view_event( $user_id, $event_id ) ) {
        return b2b_registration_error( 'invalid_event' );
    }
    if ( ! b2b_company_registrations_ready() ) {
        return b2b_registration_error( 'unavailable' );
    }

    $lock = 'ee-event-reg-' . md5( $wpdb->prefix . ':' . $event_id );
    $suppressed = $wpdb->suppress_errors( true );
    if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
        $wpdb->suppress_errors( $suppressed );
        return b2b_registration_error( 'unavailable' );
    }
    try {
        // Another request may have changed the event while this one waited.
        clean_post_cache( $event_id );
        $closed = b2b_event_registration_closed_reason( $event_id );
        if ( $closed ) {
            return b2b_registration_error( $closed );
        }
        if ( b2b_get_active_registration( $event_id, $company_id ) ) {
            return b2b_registration_error( 'already_registered' );
        }
        if ( 0 === b2b_event_places_left( $event_id ) ) {
            return b2b_registration_error( 'event_full' );
        }
        $table = b2b_company_registration_table();
        $inserted = $wpdb->query( $wpdb->prepare(
            "INSERT INTO $table (event_id, company_id, user_id, status, active_company_id, registered_at) VALUES (%d, %d, %d, 'active', %d, %s)",
            $event_id, $company_id, $user_id, $company_id, current_time( 'mysql', true )
        ) );
        if ( 1 !== $inserted ) {
            // The unique key refuses a second active registration even without the lock.
            return b2b_get_active_registration( $event_id, $company_id ) ? b2b_registration_error( 'already_registered' ) : b2b_registration_error( 'unavailable' );
        }
        $registration_id = (int) $wpdb->insert_id;
    } finally {
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        $wpdb->suppress_errors( $suppressed );
    }
    /** Registration confirmation emails hook in here. */
    do_action( 'b2b_company_registered', $registration_id, $event_id, $company_id, $user_id );
    return $registration_id;
}

/**
 * What a user sees for an event: one of registered, open, full, closed,
 * cancelled, admin or none (not a company). Includes the message for closed states.
 */
function b2b_event_registration_state( $event_id, $user_id ) {
    $places = b2b_event_places_left( $event_id );
    $state  = array( 'state' => 'none', 'places_left' => $places, 'message' => '', 'registration_id' => 0, 'can_cancel' => false );
    $closed = b2b_event_registration_closed_reason( $event_id );
    $company_id = b2b_get_user_company_id( $user_id );

    $active = $company_id && b2b_user_is_company( $user_id ) ? b2b_get_active_registration( $event_id, $company_id ) : null;
    if ( $active ) {
        $state['state'] = 'event_cancelled' === $closed ? 'cancelled' : 'registered';
        $state['registration_id'] = (int) $active->id;
        $state['can_cancel'] = b2b_registration_can_be_cancelled( $event_id );
    } elseif ( 'event_cancelled' === $closed ) {
        $state['state'] = 'cancelled';
    } elseif ( $closed ) {
        $state['state'] = 'closed';
    } elseif ( 0 === $places ) {
        $state['state'] = 'full';
    } elseif ( $company_id && b2b_user_is_company( $user_id ) ) {
        $state['state'] = 'open';
    } elseif ( user_can( $user_id, 'manage_options' ) ) {
        $state['state'] = 'admin';
    }
    if ( $closed ) {
        $state['message'] = b2b_registration_messages()[ $closed ] ?? '';
    }
    return $state;
}

/** Events with any company registration, active or cancelled, cannot be deleted. */
function b2b_company_registrations_block_deletion( $has_registrations, $event_id ) {
    global $wpdb;
    if ( $has_registrations || ! b2b_company_registrations_ready() ) {
        return $has_registrations;
    }
    $table = b2b_company_registration_table();
    return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $table WHERE event_id = %d LIMIT 1", $event_id ) );
}
add_filter( 'b2b_event_has_registrations', 'b2b_company_registrations_block_deletion', 10, 2 );

/*
 * Register action (post/redirect/get). The form posts to admin-post.php; the
 * result returns to the page it came from as ?b2b_registration=<code>.
 */
function b2b_handle_register_event() {
    $event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
    $fallback = $event_id && 'event' === get_post_type( $event_id ) ? get_permalink( $event_id ) : b2b_page_url( 'b2b_events', 'events' );
    $return   = isset( $_POST['return_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return_to'] ) ), $fallback ) : $fallback;
    $return   = remove_query_arg( 'b2b_registration', $return );

    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( b2b_event_login_url( $fallback ) );
        exit;
    }
    $nonce = isset( $_POST['b2b_register_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['b2b_register_nonce'] ) ) : '';
    if ( ! $event_id || ! wp_verify_nonce( $nonce, 'b2b_register_event_' . $event_id ) ) {
        wp_safe_redirect( add_query_arg( 'b2b_registration', 'unavailable', $return ) );
        exit;
    }
    $result = b2b_register_company_for_event( get_current_user_id(), $event_id );
    $code   = is_wp_error( $result ) ? $result->get_error_code() : 'registered';
    wp_safe_redirect( add_query_arg( 'b2b_registration', $code, $return ) . '#ee-event-' . $event_id );
    exit;
}
add_action( 'admin_post_b2b_register_event', 'b2b_handle_register_event' );
add_action( 'admin_post_nopriv_b2b_register_event', 'b2b_handle_register_event' );

/** The message for a ?b2b_registration=<code> result, with whether it is an error. */
function b2b_registration_result_notice() {
    $code = isset( $_GET['b2b_registration'] ) ? sanitize_key( wp_unslash( $_GET['b2b_registration'] ) ) : '';
    $messages = b2b_registration_messages();
    return isset( $messages[ $code ] ) ? array( 'message' => $messages[ $code ], 'error' => ! in_array( $code, array( 'registered', 'registration_cancelled' ), true ) ) : null;
}

/*
 * Phase 4: my registrations, cancellation, participants (REG-06 to REG-09, CMP-08).
 */

/** Cancelling is allowed until the event starts, while the event itself is not cancelled. */
function b2b_registration_can_be_cancelled( $event_id, $now = null ) {
    return 'published' === b2b_get_event_status( $event_id, $now );
}

/**
 * Cancel one of the user's company's registrations (REG-07). Frees the place,
 * keeps the row as history and fires b2b_registration_cancelled.
 */
function b2b_cancel_company_registration( $user_id, $registration_id ) {
    global $wpdb;
    $company_id = b2b_get_user_company_id( $user_id );
    if ( ! $company_id || ! b2b_company_registrations_ready() ) {
        return new WP_Error( 'registration_not_found', b2b_registration_messages()['registration_not_found'] );
    }
    $table = b2b_company_registration_table();
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d AND company_id = %d AND status = 'active'", $registration_id, $company_id ) );
    if ( ! $row ) {
        return new WP_Error( 'registration_not_found', b2b_registration_messages()['registration_not_found'] );
    }
    return b2b_with_meeting_locks( $row->event_id, array(), function () use ( $wpdb, $row, $table, $company_id, $user_id ) {
        if ( ! b2b_registration_can_be_cancelled( (int) $row->event_id ) ) {
            return new WP_Error( 'cancel_closed', b2b_registration_messages()['cancel_closed'] );
        }
        $updated = $wpdb->query( $wpdb->prepare(
            "UPDATE $table SET status = 'cancelled', active_company_id = NULL, cancelled_at = %s WHERE id = %d AND status = 'active'",
            current_time( 'mysql', true ), $row->id
        ) );
        if ( 1 !== $updated ) {
            return new WP_Error( 'registration_not_found', b2b_registration_messages()['registration_not_found'] );
        }
        /** Meetings and invitations for this registration are cancelled from here (BR-M12). */
        do_action( 'b2b_registration_cancelled', (int) $row->id, (int) $row->event_id, $company_id, (int) $user_id );
        return true;
    } );
}

/**
 * A company's registrations with their events (REG-06): events still to come
 * first, soonest first; then past and cancelled ones, most recent first.
 */
function b2b_get_company_registrations( $company_id, $now = null ) {
    global $wpdb;
    if ( ! $company_id || ! b2b_company_registrations_ready() ) {
        return array();
    }
    $now = null === $now ? time() : (int) $now;
    $table = b2b_company_registration_table();
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE company_id = %d ORDER BY registered_at DESC, id DESC", $company_id ) );
    $items = array();
    foreach ( $rows as $row ) {
        $event_id = (int) $row->event_id;
        if ( 'event' !== get_post_type( $event_id ) || 'publish' !== get_post_status( $event_id ) ) {
            continue;
        }
        $end = b2b_event_timestamp( $event_id, 'end' );
        $items[] = array(
            'id'            => (int) $row->id,
            'event_id'      => $event_id,
            'status'        => $row->status,
            'registered_at' => strtotime( $row->registered_at . ' UTC' ),
            'cancelled_at'  => $row->cancelled_at ? strtotime( $row->cancelled_at . ' UTC' ) : 0,
            'event_status'  => b2b_get_event_status( $event_id, $now ),
            'upcoming'      => 'active' === $row->status && ( null === $end || $end > $now ) && 'cancelled' !== b2b_get_event_status( $event_id, $now ),
            'start'         => b2b_event_timestamp( $event_id, 'start' ) ?? PHP_INT_MAX,
            'can_cancel'    => 'active' === $row->status && b2b_registration_can_be_cancelled( $event_id, $now ),
        );
    }
    usort( $items, static function ( $a, $b ) {
        if ( $a['upcoming'] !== $b['upcoming'] ) {
            return $a['upcoming'] ? -1 : 1;
        }
        return $a['upcoming'] ? $a['start'] <=> $b['start'] : $b['start'] <=> $a['start'];
    } );
    return $items;
}

/** Companies with an active registration for the event (IDs only). */
function b2b_get_event_company_ids( $event_id ) {
    global $wpdb;
    if ( ! b2b_company_registrations_ready() ) {
        return array();
    }
    $table = b2b_company_registration_table();
    return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT r.company_id FROM $table r WHERE r.event_id = %d AND r.status = 'active'
        AND NOT EXISTS (SELECT 1 FROM $wpdb->postmeta s WHERE s.post_id = r.company_id AND s.meta_key = '_b2b_account_status' AND s.meta_value IN ('deactivated','awaiting_email_confirmation','awaiting_admin_review','rejected'))", $event_id ) ) );
}

/** REG-08: administrators, and companies with an active registration for this event. */
function b2b_user_can_view_participants( $user_id, $event_id ) {
    if ( ! b2b_user_can_view_event( $user_id, $event_id ) ) {
        return false;
    }
    if ( user_can( $user_id, 'manage_options' ) ) {
        return true;
    }
    $company_id = b2b_get_user_company_id( $user_id );
    return $company_id && b2b_user_is_company( $user_id ) && b2b_get_active_registration( $event_id, $company_id );
}

/**
 * CMP-08: a company profile is visible to administrators and, through a shared
 * event, to a company when both companies hold an active registration for it.
 */
function b2b_user_can_view_participant( $user_id, $event_id, $company_id ) {
    if ( ! b2b_user_can_view_participants( $user_id, $event_id ) || 'company' !== get_post_type( $company_id ) ) {
        return false;
    }
    return (bool) b2b_get_active_registration( $event_id, $company_id );
}

/**
 * One page of an event's participants (REG-09), filtered by company name and industry.
 * Returns posts, total and pages.
 */
/** $pin: a company listed first (the viewer's own), still subject to search, filters and paging. */
function b2b_get_event_participants( $event_id, $search = '', $industry = 0, $page = 1, $per_page = 20, $pin = 0 ) {
    $ids = b2b_get_event_company_ids( $event_id );
    if ( ! $ids ) {
        return array( 'posts' => array(), 'total' => 0, 'pages' => 0 );
    }
    $args = array(
        'post_type' => 'company', 'post_status' => 'any', 'post__in' => $ids, 'orderby' => 'title', 'order' => 'ASC',
        'posts_per_page' => $per_page, 'paged' => max( 1, (int) $page ),
    );
    if ( '' !== $search ) {
        $args['s'] = $search;
        $args['search_columns'] = array( 'post_title' );
    }
    if ( $industry ) {
        $args['tax_query'] = array( array( 'taxonomy' => 'industry', 'terms' => (int) $industry ) );
    }
    $pin = (int) $pin;
    $pin_first = static function ( $orderby ) use ( $pin ) {
        global $wpdb;
        return $wpdb->prepare( "{$wpdb->posts}.ID = %d DESC, ", $pin ) . $orderby;
    };
    if ( $pin && in_array( $pin, array_map( 'intval', $ids ), true ) ) {
        add_filter( 'posts_orderby', $pin_first );
    }
    $query = new WP_Query( $args );
    remove_filter( 'posts_orderby', $pin_first );
    return array( 'posts' => $query->posts, 'total' => (int) $query->found_posts, 'pages' => (int) $query->max_num_pages );
}

/** Business fields only: never account data, the tax ID or private contact details. */
function b2b_get_participant_profile( $company_id ) {
    $data = b2b_get_company_data( $company_id );
    $industries = wp_get_post_terms( $company_id, 'industry' );
    return array(
        'id'                  => (int) $company_id,
        'name'                => get_the_title( $company_id ),
        'description'         => $data['company']->post_content,
        'logo'                => get_the_post_thumbnail( $company_id, 'medium', array( 'class' => 'ee-company-logo', 'alt' => '' ) ),
        'industry'            => is_wp_error( $industries ) ? '' : implode( ', ', array_map( 'b2b_term_name', $industries ) ),
        'city'                => $data['city'],
        'country'             => $data['country'],
        'website'             => $data['website'],
        'products_services'   => $data['products_services'],
        'business_activities' => $data['business_activities'],
    );
}

function b2b_handle_cancel_registration() {
    $registration_id = isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0;
    $fallback = b2b_page_url( 'b2b_my_registrations', 'my-registrations' );
    $return = isset( $_POST['return_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return_to'] ) ), $fallback ) : $fallback;
    $return = remove_query_arg( 'b2b_registration', $return );
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( b2b_event_login_url( $fallback ) );
        exit;
    }
    $nonce = isset( $_POST['b2b_cancel_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['b2b_cancel_nonce'] ) ) : '';
    if ( ! $registration_id || ! wp_verify_nonce( $nonce, 'b2b_cancel_registration_' . $registration_id ) ) {
        wp_safe_redirect( add_query_arg( 'b2b_registration', 'unavailable', $return ) );
        exit;
    }
    $result = b2b_cancel_company_registration( get_current_user_id(), $registration_id );
    wp_safe_redirect( add_query_arg( 'b2b_registration', is_wp_error( $result ) ? $result->get_error_code() : 'registration_cancelled', $return ) );
    exit;
}
add_action( 'admin_post_b2b_cancel_registration', 'b2b_handle_cancel_registration' );
add_action( 'admin_post_nopriv_b2b_cancel_registration', 'b2b_handle_cancel_registration' );
