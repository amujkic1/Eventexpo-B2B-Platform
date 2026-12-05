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
    if ( ! $company_id || ! b2b_company_registrations_ready() ) {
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
        'registered'       => 'Your company is registered for this event.',
        'not_company'      => 'Only registered companies can register for events.',
        'invalid_event'    => 'This event is not available.',
        'event_cancelled'  => 'This event has been cancelled.',
        'event_started'    => 'Registration has closed: the event has already started.',
        'not_open'         => 'Registration is not open for this event.',
        'deadline_passed'  => 'The registration deadline has passed.',
        'already_registered' => 'Your company is already registered for this event.',
        'event_full'       => 'This event is full.',
        'unavailable'      => 'Registration is temporarily unavailable. Please try again.',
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
    global $wpdb;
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
    /** Email and in-app notifications hook in here in phase 4. */
    do_action( 'b2b_company_registered', $registration_id, $event_id, $company_id, $user_id );
    return $registration_id;
}

/**
 * What a user sees for an event: one of registered, open, full, closed,
 * cancelled, admin or none (not a company). Includes the message for closed states.
 */
function b2b_event_registration_state( $event_id, $user_id ) {
    $places = b2b_event_places_left( $event_id );
    $state  = array( 'state' => 'none', 'places_left' => $places, 'message' => '' );
    $closed = b2b_event_registration_closed_reason( $event_id );
    $company_id = b2b_get_user_company_id( $user_id );

    if ( $company_id && b2b_user_is_company( $user_id ) && b2b_get_active_registration( $event_id, $company_id ) ) {
        $state['state'] = 'event_cancelled' === $closed ? 'cancelled' : 'registered';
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
    return isset( $messages[ $code ] ) ? array( 'message' => $messages[ $code ], 'error' => 'registered' !== $code ) : null;
}
