<?php
/** Local checks for company event registration and the event list (REG-01 to REG-05, REG-10). Creates and removes its own fixtures. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    throw new RuntimeException( 'Local WP-CLI tests only.' );
}
$check = static function ( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    WP_CLI::log( 'PASS: ' . $label );
};
global $wpdb;
$events = array(); $users = array(); $companies = array(); $terms = array();
$admin = get_user_by( 'login', 'localadmin' )->ID;
$table = b2b_company_registration_table();
$tag = substr( md5( wp_generate_uuid4() ), 0, 8 );
$type = (int) wp_insert_term( 'Registration fixture ' . $tag, 'event_type' )['term_id'];
$other_type = (int) wp_insert_term( 'Registration other ' . $tag, 'event_type' )['term_id'];
$terms = array( $type, $other_type );

/** A published event starting $days from now, with a deadline one day before. */
$new_event = static function ( $days, array $overrides = array(), $status = 'publish', $event_type = null ) use ( &$events, $type, $tag ) {
    $start = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->setTime( 10, 0 );
    $details = array_merge( array(
        'short_description' => 'Fixture', 'start_date' => $start->format( 'Y-m-d' ), 'start_time' => '10:00',
        'end_date' => $start->format( 'Y-m-d' ), 'end_time' => '18:00', 'deadline_date' => $start->modify( '-1 day' )->format( 'Y-m-d' ),
        'deadline_time' => '10:00', 'format' => 'online', 'location' => '', 'city' => '', 'country' => '', 'max_companies' => '',
        'meetings_in_person' => false, 'meetings_online' => true,
    ), $overrides );
    $id = wp_insert_post( array( 'post_type' => 'event', 'post_status' => $status, 'post_title' => 'Registration fixture ' . $tag . ' ' . count( $events ), 'post_content' => 'Fixture' ) );
    b2b_save_event_details_meta( $id, $details );
    wp_set_object_terms( $id, array( $event_type ?: $type ), 'event_type' );
    $events[] = $id;
    return $id;
};
$new_company = static function ( $role = B2B_COMPANY_ROLE ) use ( &$users, &$companies ) {
    $id = wp_insert_user( array( 'user_login' => 'ee-reg-' . wp_generate_uuid4(), 'user_email' => 'ee-reg-' . wp_generate_uuid4() . '@example.com',
        'user_pass' => wp_generate_password(), 'role' => $role ) );
    $users[] = $id;
    update_user_meta( $id, 'company_name', 'Registration fixture company' );
    $companies[] = b2b_create_company_after_registration( $id );
    return $id;
};
$code = static function ( $result ) {
    return is_wp_error( $result ) ? $result->get_error_code() : 'registered';
};

try {
    $check( b2b_company_registrations_ready(), 'the registration table is installed' );
    $one = $new_company();
    $two = $new_company();
    $event = $new_event( 30, array( 'max_companies' => '2' ) );

    $id = b2b_register_company_for_event( $one, $event );
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
    $check( is_int( $id ) && $row && (int) $row->company_id === b2b_get_user_company_id( $one ) && (int) $row->user_id === $one
        && 'active' === $row->status && (int) $row->active_company_id === (int) $row->company_id, 'a company registers in one step and the registration is active' );
    $check( 'registered' === b2b_event_registration_state( $event, $one )['state'] && 'open' === b2b_event_registration_state( $event, $two )['state']
        && 1 === b2b_event_places_left( $event ), 'the registering company sees Registered; the others still see Register, with places left' );
    $check( 'already_registered' === $code( b2b_register_company_for_event( $one, $event ) ), 'a second registration by the same company is refused' );
    $duplicate = $wpdb->query( $wpdb->prepare( "INSERT INTO $table (event_id, company_id, user_id, status, active_company_id, registered_at) VALUES (%d, %d, %d, 'active', %d, %s)",
        $event, $row->company_id, $one, $row->company_id, current_time( 'mysql', true ) ) );
    $check( false === $duplicate, 'the database refuses a second active registration even without the service' );

    $check( 'registered' === $code( b2b_register_company_for_event( $two, $event ) ), 'a second company takes the last place' );
    $three = $new_company();
    $check( 'event_full' === $code( b2b_register_company_for_event( $three, $event ) ) && 'full' === b2b_event_registration_state( $event, $three )['state'],
        'a full event refuses further companies and shows Full' );

    // Cancelled rows stay as history and free the place (cancellation itself is phase 4).
    $wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'cancelled', active_company_id = NULL, cancelled_at = %s WHERE id = %d", current_time( 'mysql', true ), $id ) );
    $check( 1 === b2b_event_places_left( $event ) && 'registered' === $code( b2b_register_company_for_event( $three, $event ) )
        && 'event_full' === $code( b2b_register_company_for_event( $one, $event ) ), 'a cancelled registration frees its place for another company' );
    $check( 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE event_id = %d AND status = 'active'", $event ) )
        && 3 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE event_id = %d", $event ) ), 'capacity counts only active registrations' );

    // Who may register.
    $subscriber = wp_insert_user( array( 'user_login' => 'ee-reg-sub-' . $tag, 'user_email' => 'ee-reg-sub-' . $tag . '@example.com', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
    $users[] = $subscriber;
    $no_company = wp_insert_user( array( 'user_login' => 'ee-reg-nc-' . $tag, 'user_email' => 'ee-reg-nc-' . $tag . '@example.com', 'user_pass' => wp_generate_password(), 'role' => B2B_COMPANY_ROLE ) );
    $users[] = $no_company;
    $open = $new_event( 20 );
    $check( 'not_company' === $code( b2b_register_company_for_event( $subscriber, $open ) ) && 'not_company' === $code( b2b_register_company_for_event( $no_company, $open ) )
        && 'not_company' === $code( b2b_register_company_for_event( $admin, $open ) ), 'accounts without a company, including administrators, cannot register' );
    $check( 'admin' === b2b_event_registration_state( $open, $admin )['state'], 'administrators see the state without a Register button' );
    $legacy_owner = $new_company( 'subscriber' );
    $check( 'registered' === $code( b2b_register_company_for_event( $legacy_owner, $open ) ), 'an account that owns its company can register without the company role' );

    // When an event takes registrations.
    $draft = $new_event( 20, array(), 'draft' );
    $check( 'invalid_event' === $code( b2b_register_company_for_event( $one, $draft ) ) && 'invalid_event' === $code( b2b_register_company_for_event( $one, 999999999 ) ),
        'drafts and unknown events cannot be registered for' );
    $cancelled = $new_event( 20 );
    b2b_register_company_for_event( $one, $cancelled );
    b2b_cancel_event( $cancelled );
    $check( 'event_cancelled' === $code( b2b_register_company_for_event( $two, $cancelled ) ) && 'cancelled' === b2b_event_registration_state( $cancelled, $one )['state']
        && 'cancelled' === b2b_event_registration_state( $cancelled, $two )['state'], 'a cancelled event takes no registrations and shows Cancelled' );
    $past_deadline = $new_event( 1, array( 'deadline_date' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ) );
    $check( 'deadline_passed' === $code( b2b_register_company_for_event( $one, $past_deadline ) ) && 'closed' === b2b_event_registration_state( $past_deadline, $one )['state'],
        'registration after the deadline is refused and shows Closed' );
    $running = $new_event( 0, array( 'start_time' => '00:00', 'end_time' => '23:59', 'deadline_date' => gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ) ) );
    $check( 'event_started' === $code( b2b_register_company_for_event( $one, $running ) ), 'an event in progress takes no registrations' );
    $legacy = $new_event( 20 );
    delete_post_meta( $legacy, 'registration_deadline' );
    delete_post_meta( $legacy, '_b2b_deadline_ts' );
    $check( 'not_open' === $code( b2b_register_company_for_event( $one, $legacy ) ), 'an event without a registration deadline is not open yet' );
    $check( 'open' === b2b_event_registration_state( $open, $one )['state'] && null === b2b_event_places_left( $open ), 'an event without a limit has unlimited places' );

    // Deletion is blocked once any company registered.
    wp_set_current_user( $admin );
    $check( ! current_user_can( 'delete_post', $event ) && current_user_can( 'delete_post', $legacy ), 'events with company registrations cannot be deleted' );
    wp_set_current_user( 0 );

    // Event list.
    $later = $new_event( 40, array(), 'publish', $other_type );
    $sooner = $new_event( 10 );
    $ended = $new_event( -5, array( 'deadline_date' => gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ) ) );
    $listed = static function ( array $filters ) {
        $query = b2b_query_event_list( array_merge( array( 'type' => 0, 'from' => '', 'to' => '', 'page' => 1 ), $filters ) );
        return wp_list_pluck( $query->posts, 'ID' );
    };
    $ours = array_values( array_intersect( $listed( array() ), $events ) );
    $check( array( $running, $past_deadline, $sooner, $open, $cancelled, $legacy, $event, $later ) === $ours,
        'the list shows published events that have not ended, soonest first, and no drafts' );
    $check( array( $later ) === array_values( array_intersect( $listed( array( 'type' => $other_type ) ), $events ) ), 'the list filters by event type' );
    $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+25 days' )->format( 'Y-m-d' );
    $to = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+35 days' )->format( 'Y-m-d' );
    $check( array( $event ) === array_values( array_intersect( $listed( array( 'from' => $from, 'to' => $to ) ), $events ) ), 'the list filters by start date range' );
    $check( array( 'type' => 0, 'from' => '', 'to' => '', 'page' => 1 ) === b2b_event_list_filters( array( 'event_type' => '999999999', 'from' => '2031-02-30', 'to' => 'x', 'pg' => '-4' ) ),
        'invalid filters are ignored' );
    for ( $i = 0; $i < 12; $i++ ) { $new_event( 50 + $i, array(), 'publish', $other_type ); }
    $page_one = b2b_query_event_list( array( 'type' => $other_type, 'from' => '', 'to' => '', 'page' => 1 ) );
    $page_two = b2b_query_event_list( array( 'type' => $other_type, 'from' => '', 'to' => '', 'page' => 2 ) );
    $check( 12 === count( $page_one->posts ) && 1 === count( $page_two->posts ) && 13 === (int) $page_one->found_posts, 'the list shows 12 events per page' );
} finally {
    wp_set_current_user( 0 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    if ( $events ) {
        $wpdb->query( "DELETE FROM $table WHERE event_id IN (" . implode( ',', array_map( 'intval', $events ) ) . ')' );
    }
    foreach ( array_merge( $events, $companies ) as $id ) { if ( $id && ! is_wp_error( $id ) ) { wp_delete_post( $id, true ); } }
    foreach ( $users as $id ) { if ( $id && ! is_wp_error( $id ) && get_userdata( $id ) ) { wp_delete_user( $id ); } }
    foreach ( $terms as $term ) { wp_delete_term( $term, 'event_type' ); }
}
