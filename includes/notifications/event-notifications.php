<?php
/**
 * Company notifications for event registration (PRD §7): email plus in-app.
 *
 * - Successful event registration: the user who registered.
 * - Event cancelled or changed: every company with an active registration.
 *
 * Listeners run after the change is saved; a delivery failure never undoes it.
 * Failures are logged with IDs and fixed codes only.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Plain event title for email subjects and bodies. */
function b2b_notification_event_title( $event_id ) {
    return sanitize_text_field( wp_specialchars_decode( wp_strip_all_tags( get_the_title( $event_id ) ), ENT_QUOTES ) );
}

/** Send one best-effort plain-text email to a user. */
function b2b_send_company_email( $user_id, $subject, $body, $context ) {
    $user = get_userdata( $user_id );
    $failure = '';
    try {
        if ( ! $user || ! is_email( $user->user_email ) ) {
            $failure = 'invalid_recipient';
        } elseif ( ! wp_mail( $user->user_email, __( 'EventExpo B2B:', 'eventexpo' ) . ' ' . $subject, $body . "\n\nEventExpo B2B", array(
            'From: EventExpo B2B <info@eventexpo.ba>',
            'Content-Type: text/plain; charset=UTF-8',
        ) ) ) {
            $failure = 'mail_failed';
        }
    } catch ( Throwable $error ) {
        $failure = 'mail_exception';
    }
    if ( $failure ) {
        error_log( sprintf( 'EventExpo notification: user=%d context=%s error=%s', $user_id, $context, $failure ) );
    }
    return ! $failure;
}

/** The users to tell about an event: whoever registered each active company, else the company's owner. */
function b2b_event_notification_recipients( $event_id ) {
    global $wpdb;
    if ( ! b2b_company_registrations_ready() ) {
        return array();
    }
    $table = b2b_company_registration_table();
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT company_id, user_id FROM $table WHERE event_id = %d AND status = 'active'", $event_id ) );
    $users = array();
    foreach ( $rows as $row ) {
        $user_id = get_userdata( (int) $row->user_id ) ? (int) $row->user_id : (int) get_post_field( 'post_author', (int) $row->company_id );
        if ( $user_id ) {
            $users[ $user_id ] = $user_id;
        }
    }
    return array_values( $users );
}

function b2b_notify_company_registered( $registration_id, $event_id, $company_id, $user_id ) {
    return b2b_with_user_locale( $user_id, function () use ( $registration_id, $event_id, $company_id, $user_id ) {
    $title = b2b_notification_event_title( $event_id );
    $data = b2b_get_event_data( $event_id );
    b2b_add_notification( $user_id, 'registration_confirmed', sprintf( __( 'Your company is registered for %s.', 'eventexpo' ), $title ), $event_id );
    b2b_send_company_email( $user_id, __( 'Registration confirmed', 'eventexpo' ), sprintf(
        __( 'Your company %s is registered for %s.

When: %s
Where: %s

See the event: %s
Your registrations: %s', 'eventexpo' ),
        b2b_notification_event_title( $company_id ), $title,
        b2b_format_event_range( $data['start_at'], $data['end_at'] ),
        'online' === $data['format'] ? __( 'Online', 'eventexpo' ) : ( implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ) ?: __( 'To be announced', 'eventexpo' ) ),
        get_permalink( $event_id ), b2b_page_url( 'b2b_my_registrations', 'my-registrations' )
    ), 'registration_confirmed:' . $registration_id );
    } );

}
add_action( 'b2b_company_registered', 'b2b_notify_company_registered', 10, 4 );

function b2b_notify_event_cancelled( $event_id ) {
    $title = b2b_notification_event_title( $event_id );
    foreach ( b2b_event_notification_recipients( $event_id ) as $user_id ) {
        b2b_with_user_locale( $user_id, function () use ( $user_id, $event_id, $title ) {
        b2b_add_notification( $user_id, 'event_cancelled', sprintf( __( '%s has been cancelled.', 'eventexpo' ), $title ), $event_id );
        b2b_send_company_email( $user_id, __( 'Event cancelled', 'eventexpo' ), sprintf(
            __( '%s has been cancelled. Your company\'s registration no longer applies.

See the event: %s', 'eventexpo' ), $title, get_permalink( $event_id )
        ), 'event_cancelled:' . $event_id );
        } );
    }
}
add_action( 'b2b_event_cancelled', 'b2b_notify_event_cancelled' );

/** Labels for the details whose change is worth telling registered companies about. */
function b2b_event_change_labels() {
    return array(
        'title'    => __( 'name', 'eventexpo' ),
        'start'    => __( 'start', 'eventexpo' ),
        'end'      => __( 'end', 'eventexpo' ),
        'deadline' => __( 'registration deadline', 'eventexpo' ),
        'format'   => __( 'format', 'eventexpo' ),
        'location' => __( 'location', 'eventexpo' ),
    );
}

/** Which notable details differ between two b2b_stored_event_details() snapshots (plus 'title'). */
function b2b_event_changes( array $before, array $after ) {
    $groups = array(
        'title'    => array( 'title' ),
        'start'    => array( 'start_date', 'start_time' ),
        'end'      => array( 'end_date', 'end_time' ),
        'deadline' => array( 'deadline_date', 'deadline_time' ),
        'format'   => array( 'format' ),
        'location' => array( 'location', 'city', 'country' ),
    );
    $changed = array();
    foreach ( $groups as $group => $keys ) {
        foreach ( $keys as $key ) {
            if ( (string) ( $before[ $key ] ?? '' ) !== (string) ( $after[ $key ] ?? '' ) ) {
                $changed[] = $group;
                break;
            }
        }
    }
    return $changed;
}

function b2b_notify_event_changed( $event_id, array $changed ) {
    $labels = array_intersect_key( b2b_event_change_labels(), array_flip( $changed ) );
    if ( ! $labels ) {
        return;
    }
    $title = b2b_notification_event_title( $event_id );
    $data = b2b_get_event_data( $event_id );
    foreach ( b2b_event_notification_recipients( $event_id ) as $user_id ) {
        b2b_with_user_locale( $user_id, function () use ( $user_id, $event_id, $title, $data, $changed ) {
        $what = implode( ', ', array_intersect_key( b2b_event_change_labels(), array_flip( $changed ) ) );
        b2b_add_notification( $user_id, 'event_changed', sprintf( __( '%s has changed: %s.', 'eventexpo' ), $title, $what ), $event_id );
        b2b_send_company_email( $user_id, __( 'Event changed', 'eventexpo' ), sprintf(
            __( '%s has changed: %s.

When: %s
Where: %s
Registration deadline: %s

See the event: %s', 'eventexpo' ),
            $title, $what, b2b_format_event_range( $data['start_at'], $data['end_at'] ),
            'online' === $data['format'] ? __( 'Online', 'eventexpo' ) : ( implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ) ?: __( 'To be announced', 'eventexpo' ) ),
            $data['registration_deadline'] ? b2b_format_event_range( $data['registration_deadline'], '' ) : __( 'None', 'eventexpo' ), get_permalink( $event_id )
        ), 'event_changed:' . $event_id );
        } );
    }
}
add_action( 'b2b_event_changed', 'b2b_notify_event_changed', 10, 2 );
