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
        } elseif ( ! wp_mail( $user->user_email, 'EventExpo B2B: ' . $subject, $body . "\n\nEventExpo B2B", array(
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
    $title = b2b_notification_event_title( $event_id );
    $data = b2b_get_event_data( $event_id );
    b2b_add_notification( $user_id, 'registration_confirmed', sprintf( 'Your company is registered for %s.', $title ), $event_id );
    b2b_send_company_email( $user_id, 'Registration confirmed', sprintf(
        "Your company %s is registered for %s.\n\nWhen: %s\nWhere: %s\n\nSee the event: %s\nYour registrations: %s",
        b2b_notification_event_title( $company_id ), $title,
        b2b_format_event_range( $data['start_at'], $data['end_at'] ),
        'online' === $data['format'] ? 'Online' : ( implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ) ?: 'To be announced' ),
        get_permalink( $event_id ), b2b_page_url( 'b2b_my_registrations', 'my-registrations' )
    ), 'registration_confirmed:' . $registration_id );
}
add_action( 'b2b_company_registered', 'b2b_notify_company_registered', 10, 4 );

function b2b_notify_event_cancelled( $event_id ) {
    $title = b2b_notification_event_title( $event_id );
    foreach ( b2b_event_notification_recipients( $event_id ) as $user_id ) {
        b2b_add_notification( $user_id, 'event_cancelled', sprintf( '%s has been cancelled.', $title ), $event_id );
        b2b_send_company_email( $user_id, 'Event cancelled', sprintf(
            "%s has been cancelled. Your company's registration no longer applies.\n\nSee the event: %s", $title, get_permalink( $event_id )
        ), 'event_cancelled:' . $event_id );
    }
}
add_action( 'b2b_event_cancelled', 'b2b_notify_event_cancelled' );

/** Labels for the details whose change is worth telling registered companies about. */
function b2b_event_change_labels() {
    return array(
        'title'    => 'name',
        'start'    => 'start',
        'end'      => 'end',
        'deadline' => 'registration deadline',
        'format'   => 'format',
        'location' => 'location',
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
    $what = implode( ', ', $labels );
    foreach ( b2b_event_notification_recipients( $event_id ) as $user_id ) {
        b2b_add_notification( $user_id, 'event_changed', sprintf( '%s has changed: %s.', $title, $what ), $event_id );
        b2b_send_company_email( $user_id, 'Event changed', sprintf(
            "%s has changed: %s.\n\nWhen: %s\nWhere: %s\nRegistration deadline: %s\n\nSee the event: %s",
            $title, $what, b2b_format_event_range( $data['start_at'], $data['end_at'] ),
            'online' === $data['format'] ? 'Online' : ( implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ) ?: 'To be announced' ),
            $data['registration_deadline'] ? b2b_format_event_range( $data['registration_deadline'], '' ) : 'None', get_permalink( $event_id )
        ), 'event_changed:' . $event_id );
    }
}
add_action( 'b2b_event_changed', 'b2b_notify_event_changed', 10, 2 );
