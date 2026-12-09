<?php
/** Local rule, authorization, lifecycle and notification regressions for all four phases. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local WP-CLI only.' ); }
$check = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } WP_CLI::log( 'PASS: ' . $label ); };
$code = static function ( $result ) { return is_wp_error( $result ) ? $result->get_error_code() : 'ok'; };
$events = array(); $users = array(); $companies = array(); $mail = array();
$timezone = get_option( 'timezone_string' );
$capture = static function ( $return, $atts ) use ( &$mail ) { $mail[] = $atts; return true; };
add_filter( 'pre_wp_mail', $capture, 10, 2 );
global $wpdb;
$new_event = static function () use ( &$events ) {
    $day = ( new DateTimeImmutable( '+30 days', b2b_meeting_timezone() ) )->format( 'Y-m-d' );
    $event = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Meeting fixture ' . wp_generate_uuid4(), 'post_content' => 'Description' ) );
    $events[] = $event;
    b2b_save_event_details_meta( $event, array( 'short_description' => 'Meetings', 'start_date' => $day, 'start_time' => '08:00', 'end_date' => $day, 'end_time' => '18:00',
        'deadline_date' => $day, 'deadline_time' => '07:00', 'format' => 'hybrid', 'location' => 'Hall A', 'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina', 'max_companies' => '',
        'meetings_in_person' => true, 'meetings_online' => true, 'meeting_capacity' => '', 'meeting_intervals' => array( array( 'date' => $day, 'start' => '09:00', 'end' => '12:15' ), array( 'date' => $day, 'start' => '14:00', 'end' => '16:00' ) ) ) );
    return $event;
};
try {
    update_option( 'timezone_string', 'Europe/Sarajevo' );
    $check( b2b_install_meetings() && b2b_meetings_ready(), 'versioned InnoDB meeting tables install idempotently' );
    $admin = get_user_by( 'login', 'localadmin' )->ID;
    foreach ( array( 'A', 'B', 'C', 'D', 'Outsider' ) as $name ) {
        $tag = wp_generate_uuid4(); $user = wp_insert_user( array( 'user_login' => 'meeting-' . $tag, 'user_email' => 'meeting-' . $tag . '@example.com', 'user_pass' => wp_generate_password(), 'role' => B2B_COMPANY_ROLE ) );
        $users[ $name ] = $user; update_user_meta( $user, 'company_name', 'Meeting ' . $name ); $companies[ $name ] = b2b_create_company_after_registration( $user );
    }
    $event = $new_event(); $other_event = $new_event();
    foreach ( array( $event, $other_event ) as $e ) { foreach ( array( 'A', 'B', 'C', 'D' ) as $name ) { b2b_register_company_for_event( $users[ $name ], $e ); } }
    $slots = b2b_get_meeting_slots( $event ); $start = $slots[0]['start'];
    $check( 10 === count( $slots ) && 1800 === $slots[0]['end'] - $start, 'slots omit trailing 15 minutes and support several intervals per day' );
    $details = b2b_stored_event_details( $event );
    $check( ! b2b_validate_meeting_settings( $details ), 'valid event intervals and unlimited capacity pass' );
    foreach ( array( '0', '-1', '2.5', 'x' ) as $bad ) { $check( isset( b2b_validate_meeting_settings( array_merge( $details, array( 'meeting_capacity' => $bad ) ) )['meeting_capacity'] ), 'invalid meeting capacity ' . $bad . ' is refused' ); }
    $changed = $details; $changed['meeting_intervals'][] = $changed['meeting_intervals'][0];
    $check( isset( b2b_validate_meeting_settings( $changed )['meeting_interval_2'] ), 'overlapping intervals are refused' );
    $changed['meeting_intervals'] = array();
    $check( isset( b2b_validate_meeting_settings( $changed )['meeting_intervals'] ), 'in-person publishing needs at least one interval' );
    $changed['meeting_intervals'] = array( array( 'date' => '2020-01-01', 'start' => '09:00', 'end' => '08:00' ) );
    $check( isset( b2b_validate_meeting_settings( $changed )['meeting_interval_0'] ), 'reversed intervals are refused' );
    $changed['meeting_intervals'][0]['end'] = '12:00';
    $check( isset( b2b_validate_meeting_settings( $changed )['meeting_interval_0'] ), 'intervals outside event dates are refused' );
    $check( null === b2b_parse_meeting_local( "2030-01-01\0", '09:00' ), 'malformed date input is refused without a parser exception' );
    $check( null === b2b_parse_meeting_local( '2030-03-31', '02:30' ), 'nonexistent Sarajevo spring-forward times are refused' );
    foreach ( array( array( '2030-03-31', 4 ), array( '2030-10-27', 8 ) ) as $dst ) {
        $a = b2b_parse_meeting_local( $dst[0], '01:00' ); $b = b2b_parse_meeting_local( $dst[0], '04:00' );
        $generated = b2b_generate_meeting_slots( array( (object) array( 'start_at' => b2b_meeting_utc( $a->getTimestamp() ), 'end_at' => b2b_meeting_utc( $b->getTimestamp() ) ) ) );
        $check( $dst[1] === count( $generated ) && count( array_unique( array_column( $generated, 'start' ) ) ) === count( $generated ), 'DST ' . $dst[0] . ' produces unique UTC slots of 30 elapsed minutes' );
    }
    $send = static function ( $from, $to, $at, $type = 'in_person', $e = null, $message = '' ) use ( $users, $companies, $event ) { return b2b_send_meeting_invitation( $users[ $from ], $e ?? $event, $companies[ $to ], $type, $at, $message ); };
    $check( 'self' === $code( $send( 'A', 'A', $start ) ), 'self invitations are refused' );
    $check( 'registration' === $code( $send( 'A', 'Outsider', $start ) ) && 'registration' === $code( $send( 'Outsider', 'A', $start ) ), 'both companies need registration' );
    $check( 'registration' === $code( b2b_send_meeting_invitation( 0, $event, $companies['B'], 'online', $start ) ), 'guests cannot invite' );
    $check( 'time' === $code( $send( 'A', 'B', time() - 1800, 'online' ) ) && 'time' === $code( $send( 'A', 'B', $start + 1, 'online' ) ), 'past and off-grid online times are refused' );
    $check( 'slot' === $code( $send( 'A', 'B', $start + 60 ) ), 'in-person time must be an event slot' );
    $check( 'type' === $code( $send( 'A', 'B', $start, 'other' ) ), 'unknown types are refused' );
    $check( 'message' === $code( $send( 'A', 'B', $start, 'online', null, str_repeat( 'é', 501 ) ) ), 'message limit counts Unicode characters' );
    $check( wp_next_scheduled( 'b2b_meeting_statuses' ) && wp_next_scheduled( 'b2b_meeting_reminders' ), 'daily statuses and hourly reminders are scheduled' );
    $mail = array(); $one = $send( 'A', 'B', $start, 'in_person', null, 'Private invitation' );
    $check( is_int( $one ) && 'pending' === b2b_get_meeting( $one )->status && count( $mail ) === 1, 'invitation persists pending and emails once' );
    $check( 'duplicate' === $code( $send( 'A', 'B', $start ) ), 'duplicate pending invitations are refused' );
    $check( 'duplicate' === $code( $send( 'A', 'B', $start, 'in_person', $other_event ) ), 'duplicate pending invitations across events are refused' );
    foreach ( array( 'cancel', 'link' ) as $action ) { $check( 'status' === $code( b2b_act_on_meeting( $users['A'], $one, $action, 'https://example.com' ) ), 'pending meeting refuses ' . $action ); }
    $two = $send( 'C', 'B', $start );
    $check( is_int( $two ), 'pending invitations are soft reservations' );
    foreach ( array( 'accept', 'decline', 'withdraw', 'cancel', 'link' ) as $action ) { $check( 'forbidden' === $code( b2b_act_on_meeting( $users['D'], $one, $action, 'https://example.com' ) ), 'outsider cannot ' . $action ); }
    $check( 'forbidden' === $code( b2b_act_on_meeting( $users['A'], $one, 'accept' ) ) && 'forbidden' === $code( b2b_act_on_meeting( $users['B'], $one, 'withdraw' ) ), 'only recipient accepts and sender withdraws' );
    $check( 'ok' === $code( b2b_act_on_meeting( $users['B'], $one, 'accept' ) ), 'recipient accepts a free invitation' );
    foreach ( array( array( 'B', 'accept' ), array( 'B', 'decline' ), array( 'A', 'withdraw' ) ) as $refusal ) { $check( 'status' === $code( b2b_act_on_meeting( $users[ $refusal[0] ], $one, $refusal[1] ) ), 'confirmed meeting refuses ' . $refusal[1] ); }
    $check( 'busy' === $code( b2b_act_on_meeting( $users['B'], $two, 'accept' ) ) && 'pending' === b2b_get_meeting( $two )->status, 'conflicting acceptance keeps invitation pending' );
    $check( 'busy' === $code( $send( 'B', 'D', $start, 'online', $other_event ) ), 'overlap applies across all events and meeting types' );
    $check( 'busy' === $code( $send( 'B', 'D', $start + 60, 'in_person', $other_event ) ) || 'slot' === $code( $send( 'B', 'D', $start + 60, 'in_person', $other_event ) ), 'non-slot overlap cannot bypass validation' );
    $adjacent = $send( 'A', 'B', $start + 1800 );
    $check( is_int( $adjacent ) && 'ok' === $code( b2b_act_on_meeting( $users['B'], $adjacent, 'accept' ) ), 'same company pair may confirm adjacent meetings' );
    update_post_meta( $event, 'meeting_capacity', '1' );
    $check( 'full' === $code( $send( 'C', 'D', $start ) ), 'in-person capacity applies to otherwise free companies' );
    $check( 'ok' === $code( b2b_act_on_meeting( $users['A'], $one, 'cancel' ) ) && is_int( $send( 'C', 'D', $start ) ), 'company cancellation releases time and capacity' );
    $check( 'status' === $code( b2b_act_on_meeting( $users['B'], $one, 'accept' ) ), 'cancelled meeting cannot be accepted' );
    $mail = array();
    $check( 'ok' === $code( b2b_act_on_meeting( $users['B'], $two, 'decline' ) ), 'recipient declines' );
    $check( ! $mail, 'decline sends an in-app notice without email' );
    $decline = b2b_get_meeting( $two ); $check( $decline->responded_at && null === $decline->pending_key, 'decline records response and frees duplicate key' );
    $online_time = $start + 5 * DAY_IN_SECONDS; // independent of event dates, same Sarajevo clock in this fixture.
    $online_time = b2b_parse_meeting_local( b2b_meeting_date( 'Y-m-d', $online_time ), '11:00' )->getTimestamp();
    $online = $send( 'A', 'B', $online_time, 'online' );
    $check( is_int( $online ) && 'ok' === $code( b2b_act_on_meeting( $users['B'], $online, 'accept' ) ), 'online meeting may be after event dates' );
    $check( 'link' === $code( b2b_act_on_meeting( $users['A'], $online, 'link', 'javascript:alert(1)' ) ), 'unsafe meeting links are refused' );
    $check( 'ok' === $code( b2b_act_on_meeting( $users['B'], $online, 'link', 'https://example.com/meeting' ) ) && 'https://example.com/meeting' === b2b_get_meeting( $online )->link, 'either company can add an online link' );
    $check( 'status' === $code( b2b_act_on_meeting( $users['A'], $adjacent, 'link', 'https://example.com' ) ), 'in-person meetings cannot receive online links' );
    $check( 'forbidden' === $code( b2b_act_on_meeting( $admin, $online, 'accept' ) ) && 'reason' === $code( b2b_act_on_meeting( $admin, $online, 'cancel' ) ), 'admin can only cancel and must give a reason' );
    $mail = array();
    $check( 'ok' === $code( b2b_act_on_meeting( $admin, $online, 'cancel', 'Venue change' ) ) && 2 === count( $mail ), 'admin cancellation notifies both companies' );
    $withdraw = $send( 'A', 'B', $online_time + 1800, 'online' );
    $check( 'ok' === $code( b2b_act_on_meeting( $users['A'], $withdraw, 'withdraw' ) ) && 'cancelled' === b2b_get_meeting( $withdraw )->status, 'sender withdraws a pending invitation' );
    $check( 0 === b2b_company_meetings( $users['D'], 'history', 1, $one )['total'] && 1 === b2b_company_meetings( $users['A'], 'history', 1, $one )['total'], 'direct meeting reads enforce company ownership' );
    $check( 0 === b2b_admin_meetings( $users['A'], $event )['total'] && b2b_admin_meetings( $admin, $event )['total'] > 0, 'admin query denies companies and exposes admin counts' );
    $stale = $send( 'C', 'B', $start + 3600 );
    $changed = $details; $changed['meeting_intervals'] = array( array( 'date' => $details['start_date'], 'start' => '14:00', 'end' => '16:00' ) );
    $check( b2b_meetings_outside_settings( $event, $changed ) >= 1, 'admin is warned about kept meetings outside proposed intervals' );
    b2b_save_event_details_meta( $event, $changed );
    $check( 'accepted' === b2b_get_meeting( $adjacent )->status, 'interval edits keep existing confirmed meetings' );
    $check( 'slot' === $code( b2b_act_on_meeting( $users['B'], $stale, 'accept' ) ), 'pending acceptance revalidates slots after an interval edit' );
    b2b_act_on_meeting( $users['C'], $stale, 'withdraw' );
    b2b_save_event_details_meta( $event, $details );
    $expired = $send( 'C', 'B', $start + 3600 );
    $wpdb->update( b2b_meeting_table(), array( 'start_at' => b2b_meeting_utc( time() - 60 ), 'end_at' => b2b_meeting_utc( time() + 1740 ) ), array( 'id' => $expired ) );
    $check( 'expired' === b2b_meeting_status( b2b_get_meeting( $expired ) ) && 'status' === $code( b2b_act_on_meeting( $users['B'], $expired, 'accept' ) ), 'expiry is immediate on read and blocks acceptance' );
    $wpdb->update( b2b_meeting_table(), array( 'start_at' => b2b_meeting_utc( time() - 60 ), 'end_at' => b2b_meeting_utc( time() + 1740 ) ), array( 'id' => $adjacent ) );
    $check( 'status' === $code( b2b_act_on_meeting( $users['A'], $adjacent, 'cancel' ) ), 'a started confirmed meeting cannot be cancelled' );
    $wpdb->update( b2b_meeting_table(), array( 'end_at' => b2b_meeting_utc( time() - 60 ) ), array( 'id' => $adjacent ) );
    $check( 'completed' === b2b_meeting_status( b2b_get_meeting( $adjacent ) ), 'completion follows end time without cron' );
    b2b_refresh_meeting_statuses();
    $check( 'expired' === b2b_get_meeting( $expired )->status && 'completed' === b2b_get_meeting( $adjacent )->status, 'daily cron persists effective statuses' );
    $reminder = $send( 'A', 'B', $online_time, 'online' ); b2b_act_on_meeting( $users['B'], $reminder, 'accept' );
    $wpdb->update( b2b_meeting_table(), array( 'start_at' => b2b_meeting_utc( time() + DAY_IN_SECONDS - 30 ), 'end_at' => b2b_meeting_utc( time() + DAY_IN_SECONDS + 1770 ) ), array( 'id' => $reminder ) );
    $mail = array(); b2b_send_meeting_reminders(); b2b_send_meeting_reminders();
    $check( 2 === count( $mail ) && b2b_get_meeting( $reminder )->reminded_at, 'repeated reminder runs notify both sides exactly once' );
    $before = b2b_get_notifications( $users['B'] )['items'];
    $meeting_notes = array_filter( $before, static function ( $n ) { return (int) $n->meeting_id > 0; } );
    $check( count( $meeting_notes ) > 0, 'meeting notifications retain a meeting deep link' );
    for ( $i = 0; $i < 21; $i++ ) {
        $day = b2b_meeting_date( 'Y-m-d', $online_time + ( $i + 1 ) * DAY_IN_SECONDS );
        $at = b2b_parse_meeting_local( $day, '11:00' )->getTimestamp();
        $send( 'D', 'C', $at, 'online', $other_event );
    }
    $page_two = b2b_company_meetings( $users['C'], 'incoming', 2 );
    $check( 21 === $page_two['total'] && 2 === $page_two['pages'] && 1 === count( $page_two['items'] ), 'company meeting lists paginate in SQL at 20 rows' );
    $check( array() === b2b_stored_meeting_intervals( $other_event + 1000000 ), 'older events without interval metadata read as an empty list' );
    $registration = b2b_get_active_registration( $event, $companies['A'] );
    b2b_cancel_company_registration( $users['A'], $registration->id );
    $check( 'cancelled' === b2b_get_meeting( $reminder )->status && 'completed' === b2b_get_meeting( $adjacent )->status, 'registration cancellation cleans future meetings and keeps history' );
    $pending = $send( 'C', 'D', $start + 5400 );
    b2b_cancel_event( $event );
    $check( 'cancelled' === b2b_get_meeting( $pending )->status && 'registration' === $code( $send( 'C', 'D', $start + 7200 ) ), 'event cancellation cleans future meetings and prevents new invitations' );
    $check( "'=SUM(1)" === b2b_csv_cell( '=SUM(1)' ), 'meeting CSV reuses formula-safe cells' );
} finally {
    update_option( 'timezone_string', $timezone ); remove_filter( 'pre_wp_mail', $capture, 10 ); wp_set_current_user( 0 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $events as $id ) { $wpdb->delete( b2b_meeting_table(), array( 'event_id' => $id ) ); $wpdb->delete( b2b_interval_table(), array( 'event_id' => $id ) ); $wpdb->delete( b2b_company_registration_table(), array( 'event_id' => $id ) ); wp_delete_post( $id, true ); }
    foreach ( $companies as $id ) { wp_delete_post( $id, true ); }
    foreach ( $users as $id ) { $wpdb->delete( b2b_notification_table(), array( 'user_id' => $id ) ); wp_delete_user( $id ); }
}
