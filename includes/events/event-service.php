<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/*
 * Event data (PRD §4.4). Dates are entered and stored in the site time zone as
 * 'Y-m-d H:i' (start_at, end_at, registration_deadline); matching UTC timestamps
 * (_b2b_*_ts) are kept for comparisons and queries (NFR-13). start_date and
 * end_date ('Y-m-d') stay in sync for older readers.
 */

function b2b_event_formats() {
    return array( 'in_person' => __( 'In person', 'eventexpo' ), 'online' => __( 'Online', 'eventexpo' ), 'hybrid' => __( 'Hybrid', 'eventexpo' ) );
}

function b2b_event_status_labels() {
    return array(
        'draft'       => __( 'Draft', 'eventexpo' ),
        'published'   => __( 'Published', 'eventexpo' ),
        'in_progress' => __( 'In progress', 'eventexpo' ),
        'completed'   => __( 'Completed', 'eventexpo' ),
        'cancelled'   => __( 'Cancelled', 'eventexpo' ),
    );
}

/** Parse a site-time date and time ('Y-m-d' plus 'H:i'). Returns null when invalid. */
function b2b_parse_event_datetime( $date, $time ) {
    $value = trim( (string) $date ) . ' ' . trim( (string) $time );
    $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() );
    return $parsed && $parsed->format( 'Y-m-d H:i' ) === $value ? $parsed : null;
}

/** Split a stored 'Y-m-d H:i' value into its date and time parts. */
function b2b_split_event_datetime( $value ) {
    $parts = explode( ' ', (string) $value, 2 );
    return array( $parts[0] ?? '', $parts[1] ?? '' );
}

/** Event information used by event pages and the administrator workspace. */
function b2b_get_event_data( $event_id ) {
    $meta = static function ( $key ) use ( $event_id ) {
        return get_post_meta( $event_id, $key, true );
    };
    $start_date = $meta( 'start_date' );
    $end_date   = $meta( 'end_date' );
    return array(
        'event'                 => get_post( $event_id ),
        'start_date'            => $start_date,
        'end_date'              => $end_date,
        // Events saved before times existed have a date only.
        'start_at'              => $meta( 'start_at' ) ?: ( $start_date ? $start_date . ' 00:00' : '' ),
        'end_at'                => $meta( 'end_at' ) ?: ( $end_date ? $end_date . ' 23:59' : '' ),
        'registration_deadline' => $meta( 'registration_deadline' ),
        'short_description'     => $meta( 'short_description' ),
        'format'                => $meta( 'event_format' ),
        'location'              => $meta( 'location' ),
        'city'                  => $meta( 'city' ),
        'country'               => $meta( 'country' ),
        'max_companies'         => $meta( 'max_companies' ),
        'meetings_in_person'    => '1' === $meta( 'meetings_in_person' ),
        'meetings_online'       => '1' === $meta( 'meetings_online' ),
        'cancelled_at'          => (int) $meta( 'b2b_cancelled_at' ),
        'status'                => b2b_get_event_status( $event_id ),
    );
}

/** Admin-entered details, as the meta box submits them (unslashed, sanitized, not validated). */
function b2b_read_event_details_input( array $source ) {
    $text = static function ( $key ) use ( $source ) {
        return isset( $source[ $key ] ) ? sanitize_text_field( wp_unslash( $source[ $key ] ) ) : '';
    };
    $format = $text( 'event_format' );
    return array(
        'short_description'  => isset( $source['short_description'] ) ? sanitize_textarea_field( wp_unslash( $source['short_description'] ) ) : '',
        'start_date'         => $text( 'start_date' ),
        'start_time'         => $text( 'start_time' ),
        'end_date'           => $text( 'end_date' ),
        'end_time'           => $text( 'end_time' ),
        'deadline_date'      => $text( 'deadline_date' ),
        'deadline_time'      => $text( 'deadline_time' ),
        'format'             => isset( b2b_event_formats()[ $format ] ) ? $format : '',
        'location'           => $text( 'location' ),
        'city'               => $text( 'city' ),
        'country'            => $text( 'country' ),
        'max_companies'      => $text( 'max_companies' ),
        'meetings_in_person' => ! empty( $source['meetings_in_person'] ),
        'meetings_online'    => ! empty( $source['meetings_online'] ),
    ) + b2b_read_meeting_settings( $source );
}

/** The same shape as b2b_read_event_details_input(), from what is stored. */
function b2b_stored_event_details( $event_id ) {
    $data = b2b_get_event_data( $event_id );
    list( $start_date, $start_time ) = b2b_split_event_datetime( get_post_meta( $event_id, 'start_at', true ) ?: $data['start_date'] );
    list( $end_date, $end_time )     = b2b_split_event_datetime( get_post_meta( $event_id, 'end_at', true ) ?: $data['end_date'] );
    list( $deadline_date, $deadline_time ) = b2b_split_event_datetime( $data['registration_deadline'] );
    return array(
        'short_description'  => $data['short_description'],
        'start_date'         => $start_date,
        'start_time'         => $start_time,
        'end_date'           => $end_date,
        'end_time'           => $end_time,
        'deadline_date'      => $deadline_date,
        'deadline_time'      => $deadline_time,
        'format'             => $data['format'],
        'location'           => $data['location'],
        'city'               => $data['city'],
        'country'            => $data['country'],
        'max_companies'      => $data['max_companies'],
        'meetings_in_person' => $data['meetings_in_person'],
        'meetings_online'    => $data['meetings_online'],
        'meeting_intervals' => b2b_stored_meeting_intervals( $event_id ),
        'meeting_capacity' => get_post_meta( $event_id, 'meeting_capacity', true ),
    );
}

/**
 * Date rules (EVT-06): end after start, registration deadline no later than the start.
 * Arguments are DateTimeImmutable or null; returns messages keyed by field.
 */
function b2b_validate_event_dates( $start, $end, $deadline ) {
    $errors = array();
    if ( $start && $end && $end <= $start ) {
        $errors['end'] = __( 'The event must end after it starts.', 'eventexpo' );
    }
    if ( $start && $deadline && $deadline > $start ) {
        $errors['deadline'] = __( 'The registration deadline must be before the event starts.', 'eventexpo' );
    }
    return $errors;
}

/**
 * Everything an event needs before companies can see it (PRD §4.4).
 * $post holds post_title, post_content and the event type term IDs.
 * Returns messages keyed by field; empty when the event can be published.
 */
function b2b_validate_event_details( array $details, array $post ) {
    $errors = array();
    if ( '' === trim( (string) ( $post['post_title'] ?? '' ) ) ) {
        $errors['title'] = __( 'Enter the event name.', 'eventexpo' );
    }
    if ( '' === trim( wp_strip_all_tags( (string) ( $post['post_content'] ?? '' ) ) ) ) {
        $errors['content'] = __( 'Enter the detailed description.', 'eventexpo' );
    }
    if ( empty( $post['event_types'] ) ) {
        $errors['event_type'] = __( 'Choose an event type.', 'eventexpo' );
    }
    if ( '' === trim( $details['short_description'] ) ) {
        $errors['short_description'] = __( 'Enter a short description.', 'eventexpo' );
    } elseif ( mb_strlen( $details['short_description'] ) > 300 ) {
        $errors['short_description'] = __( 'Keep the short description to 300 characters.', 'eventexpo' );
    }

    $dates = array( 'start' => __( 'start', 'eventexpo' ), 'end' => __( 'end', 'eventexpo' ), 'deadline' => __( 'registration deadline', 'eventexpo' ) );
    $parsed = array();
    foreach ( $dates as $key => $label ) {
        $parsed[ $key ] = b2b_parse_event_datetime( $details[ $key . '_date' ], $details[ $key . '_time' ] );
        if ( ! $parsed[ $key ] ) {
            $errors[ $key ] = '' === $details[ $key . '_date' ] && '' === $details[ $key . '_time' ]
                ? sprintf( __( 'Enter the %s date and time.', 'eventexpo' ), $label )
                : sprintf( __( 'Enter a valid %s date and time.', 'eventexpo' ), $label );
        }
    }
    $errors += b2b_validate_event_dates( $parsed['start'], $parsed['end'], $parsed['deadline'] );

    if ( '' === $details['format'] ) {
        $errors['format'] = __( 'Choose the event format.', 'eventexpo' );
    } elseif ( 'online' !== $details['format'] ) {
        foreach ( array( 'location' => __( 'venue', 'eventexpo' ), 'city' => __( 'city', 'eventexpo' ), 'country' => __( 'country', 'eventexpo' ) ) as $key => $label ) {
            if ( '' === trim( $details[ $key ] ) ) {
                $errors[ $key ] = sprintf( __( 'Enter the %s: it is required unless the event is online.', 'eventexpo' ), $label );
            }
        }
    }
    if ( $details['meetings_in_person'] && 'online' === $details['format'] ) {
        $errors['meetings_in_person'] = __( 'In-person meetings need an in-person or hybrid event.', 'eventexpo' );
    }
    if ( '' !== $details['max_companies'] && ! preg_match( '/^[1-9][0-9]{0,5}$/', $details['max_companies'] ) ) {
        $errors['max_companies'] = __( 'Enter the maximum number of companies as a whole number above zero, or leave it empty.', 'eventexpo' );
    }
    return $errors + b2b_validate_meeting_settings( $details );
}

/** Store details; invalid or missing dates are stored as entered, without timestamps. */
function b2b_save_event_details_meta( $event_id, array $details ) {
    return b2b_with_meeting_locks( $event_id, array(), function () use ( $event_id, $details ) {
        return b2b_save_event_details_meta_locked( $event_id, $details );
    } );
}
function b2b_save_event_details_meta_locked( $event_id, array $details ) {
    $meeting_settings = b2b_save_meeting_settings( $event_id, $details );
    if ( is_wp_error( $meeting_settings ) ) { return $meeting_settings; }
    $text = array(
        'short_description' => $details['short_description'],
        'event_format'      => $details['format'],
        'location'          => $details['location'],
        'city'              => $details['city'],
        'country'           => $details['country'],
        'max_companies'     => $details['max_companies'],
        'meetings_in_person' => $details['meetings_in_person'] ? '1' : '0',
        'meetings_online'   => $details['meetings_online'] ? '1' : '0',
        'start_date'        => $details['start_date'],
        'end_date'          => $details['end_date'],
    );
    foreach ( $text as $key => $value ) {
        update_post_meta( $event_id, $key, $value );
    }
    foreach ( array( 'start' => 'start_at', 'end' => 'end_at', 'deadline' => 'registration_deadline' ) as $key => $meta_key ) {
        $date = b2b_parse_event_datetime( $details[ $key . '_date' ], $details[ $key . '_time' ] );
        if ( $date ) {
            update_post_meta( $event_id, $meta_key, $date->format( 'Y-m-d H:i' ) );
            update_post_meta( $event_id, '_b2b_' . $key . '_ts', $date->getTimestamp() );
        } else {
            delete_post_meta( $event_id, $meta_key );
            delete_post_meta( $event_id, '_b2b_' . $key . '_ts' );
        }
    }
}

/** A UTC timestamp for start, end or deadline; legacy date-only events fall back to their dates. */
function b2b_event_timestamp( $event_id, $key ) {
    $stored = get_post_meta( $event_id, '_b2b_' . $key . '_ts', true );
    if ( '' !== $stored ) {
        return (int) $stored;
    }
    $fallback = array( 'start' => array( 'start_date', '00:00' ), 'end' => array( 'end_date', '23:59' ) );
    if ( ! isset( $fallback[ $key ] ) ) {
        return null;
    }
    $date = b2b_parse_event_datetime( get_post_meta( $event_id, $fallback[ $key ][0], true ), $fallback[ $key ][1] );
    return $date ? $date->getTimestamp() : null;
}

/**
 * Lifecycle (PRD §4.4): Draft until published; then Published, In progress and
 * Completed follow the dates; Cancelled is set by an administrator and is final.
 */
function b2b_get_event_status( $event_id, $now = null ) {
    $now = null === $now ? time() : (int) $now;
    if ( 'publish' !== get_post_status( $event_id ) ) {
        return 'draft';
    }
    if ( get_post_meta( $event_id, 'b2b_cancelled_at', true ) ) {
        return 'cancelled';
    }
    $end = b2b_event_timestamp( $event_id, 'end' );
    if ( null !== $end && $end <= $now ) {
        return 'completed';
    }
    $start = b2b_event_timestamp( $event_id, 'start' );
    if ( null !== $start && $start <= $now ) {
        return 'in_progress';
    }
    return 'published';
}

/** Cancel a published or running event (EVT-10). Returns true or WP_Error. */
function b2b_cancel_event( $event_id ) {
    return b2b_with_meeting_locks( $event_id, array(), function () use ( $event_id ) { return b2b_cancel_event_locked( $event_id ); } );
}
function b2b_cancel_event_locked( $event_id ) {
    $status = b2b_get_event_status( $event_id );
    if ( ! in_array( $status, array( 'published', 'in_progress' ), true ) ) {
        return new WP_Error( 'event_not_cancellable', __( 'Only a published or running event can be cancelled.', 'eventexpo' ) );
    }
    update_post_meta( $event_id, 'b2b_cancelled_at', time() );
    /** Registered companies are notified from here in phase 4. */
    do_action( 'b2b_event_cancelled', $event_id );
    return true;
}

/**
 * Whether any company or attendee registered. Covers the historical email-keyed
 * registrations; the company registration module adds its own through the filter.
 */
function b2b_event_has_registrations( $event_id ) {
    $legacy = get_posts( array(
        'post_type' => 'event_registration', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1,
        'no_found_rows' => true, 'meta_query' => array( array( 'key' => 'event_id', 'value' => (int) $event_id, 'type' => 'NUMERIC' ) ),
    ) );
    return (bool) apply_filters( 'b2b_event_has_registrations', ! empty( $legacy ), (int) $event_id );
}

/** "12 Jun 2030, 09:00 – 17:00", or with both dates when the event spans days. */
function b2b_format_event_range( $start_at, $end_at ) {
    $start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) $start_at, wp_timezone() );
    $end   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) $end_at, wp_timezone() );
    if ( ! $start ) {
        return __( 'Date to be announced', 'eventexpo' );
    }
    $label = b2b_local_date( b2b_date_format( 'j M Y, H:i' ), $start->getTimestamp() );
    if ( ! $end ) {
        return $label;
    }
    return $label . ' – ' . ( $end->format( 'Y-m-d' ) === $start->format( 'Y-m-d' ) ? $end->format( 'H:i' ) : b2b_local_date( b2b_date_format( 'j M Y, H:i' ), $end->getTimestamp() ) );
}

/**
 * Compact span for lists: "21–23 December 2026 · 09:00–16:00", "30 January – 2 February 2027 · …",
 * or one day "14 March 2027 · 10:00–15:00". Bosnian formats come from b2b_date_format().
 */
function b2b_format_event_span( $start_at, $end_at ) {
    $start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) $start_at, wp_timezone() );
    $end   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) $end_at, wp_timezone() );
    if ( ! $start ) {
        return __( 'Date to be announced', 'eventexpo' );
    }
    if ( ! $end ) {
        return b2b_local_date( b2b_date_format( 'j M Y' ), $start->getTimestamp() ) . ' · ' . $start->format( 'H:i' );
    }
    $full = b2b_local_date( b2b_date_format( 'j M Y' ), $end->getTimestamp() );
    if ( $start->format( 'Y-m-d' ) === $end->format( 'Y-m-d' ) ) {
        $days = $full;
    } elseif ( $start->format( 'Y-m' ) === $end->format( 'Y-m' ) ) {
        $days = b2b_local_date( 'bs_BA' === determine_locale() ? 'j.' : 'j', $start->getTimestamp() ) . '–' . $full;
    } else {
        $days = b2b_local_date( $start->format( 'Y' ) === $end->format( 'Y' ) ? 'j F' : 'j M Y', $start->getTimestamp() ) . ' – ' . $full;
    }
    return $days . ' · ' . $start->format( 'H:i' ) . '–' . $end->format( 'H:i' );
}

/** Historical organizer metadata never grants event access. */
function b2b_user_can_manage_event( $user_id, $event_id ) {
    return 'event' === get_post_type( $event_id ) && user_can( $user_id, 'manage_options' );
}

/** Retained for the administrator-only registration field editor. */
function b2b_user_can_edit_event( $user_id, $event_id ) {
    return b2b_user_can_manage_event( $user_id, $event_id );
}

function b2b_get_manage_event_url( $event_id ) {
    return b2b_get_admin_event_url( $event_id );
}

function b2b_get_manageable_events( $user_id ) {
    if ( ! user_can( $user_id, 'manage_options' ) ) { return array(); }
    return get_posts( array(
        'post_type' => 'event', 'post_status' => array( 'publish', 'draft', 'pending' ),
        'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC',
    ) );
}
