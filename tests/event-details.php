<?php
/** Local checks for event data, validation, lifecycle, deletion and visibility (PRD §4.4, §9.1). Creates and removes its own fixtures. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
    throw new RuntimeException( 'Local WP-CLI tests only.' );
}
$check = static function ( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    WP_CLI::log( 'PASS: ' . $label );
};
$events = array(); $users = array(); $posts = array();
$timezone = get_option( 'timezone_string' ); $offset = get_option( 'gmt_offset' );
$admin = get_user_by( 'login', 'localadmin' )->ID;
$type = (int) get_terms( array( 'taxonomy' => 'event_type', 'hide_empty' => false, 'number' => 1, 'fields' => 'ids' ) )[0];
$valid = array(
    'short_description' => 'Two days of meetings', 'start_date' => '2031-06-10', 'start_time' => '09:00',
    'end_date' => '2031-06-11', 'end_time' => '17:30', 'deadline_date' => '2031-06-01', 'deadline_time' => '23:59',
    'format' => 'in_person', 'location' => 'Expo hall', 'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina',
    'max_companies' => '120', 'meetings_in_person' => true, 'meetings_online' => false,
    'meeting_capacity' => '', 'meeting_intervals' => array( array( 'date' => '2031-06-10', 'start' => '09:00', 'end' => '12:00' ) ),
);
$post = array( 'post_title' => 'Fixture', 'post_content' => 'Detailed description', 'event_types' => array( $type ) );
$new_event = static function ( $status = 'publish', array $args = array() ) use ( &$events ) {
    $id = wp_insert_post( array_merge( array( 'post_type' => 'event', 'post_status' => $status, 'post_title' => 'Event details fixture',
        'post_content' => 'Detailed description' ), $args ) );
    $events[] = $id;
    return $id;
};
$new_user = static function ( $role, array $meta = array() ) use ( &$users ) {
    $tag = wp_generate_uuid4();
    $id = wp_insert_user( array( 'user_login' => 'ee-evt-' . $tag, 'user_email' => 'ee-evt-' . $tag . '@example.com', 'user_pass' => wp_generate_password(), 'role' => $role ) );
    $users[] = $id;
    foreach ( $meta as $key => $value ) { update_user_meta( $id, $key, $value ); }
    return $id;
};
/** Submit the meta box as WP Admin would, through wp_update_post(). */
$admin_save = static function ( $event_id, $status, array $details, array $postarr = array() ) use ( $type ) {
    $fields = $details;
    $fields['event_format'] = $details['format'];
    foreach ( array( 'meetings_in_person', 'meetings_online' ) as $key ) {
        if ( empty( $details[ $key ] ) ) { unset( $fields[ $key ] ); } else { $fields[ $key ] = '1'; }
    }
    $_POST = wp_slash( array_merge( $fields, array( 'post_ID' => $event_id, 'b2b_event_details_nonce' => wp_create_nonce( 'b2b_save_event_details' ) ) ) );
    wp_update_post( wp_slash( array_merge( array( 'ID' => $event_id, 'post_status' => $status, 'tax_input' => array( 'event_type' => array( $type ) ) ), $postarr ) ) );
    $_POST = array();
    return b2b_event_save_errors( $event_id );
};

try {
    update_option( 'timezone_string', 'Europe/Sarajevo' );

    // Validation.
    $check( array() === b2b_validate_event_details( $valid, $post ), 'a complete in-person event is valid' );
    $online = array_merge( $valid, array( 'format' => 'online', 'location' => '', 'city' => '', 'country' => '', 'meetings_in_person' => false, 'meetings_online' => true ) );
    $check( array() === b2b_validate_event_details( $online, $post ), 'an online event needs no location' );
    $empty = array_map( static function ( $value ) { return is_bool( $value ) ? false : ''; }, $valid );
    $errors = b2b_validate_event_details( $empty, array( 'post_title' => ' ', 'post_content' => '<p> </p>', 'event_types' => array() ) );
    $check( array( 'title', 'content', 'event_type', 'short_description', 'start', 'end', 'deadline', 'format' ) === array_keys( $errors ),
        'name, description, type, short description, dates and format are required' );
    $errors = b2b_validate_event_details( array_merge( $valid, array( 'end_date' => '2031-06-10', 'end_time' => '09:00', 'deadline_date' => '2031-06-10', 'deadline_time' => '09:01' ) ), $post );
    $check( array( 'end', 'deadline', 'meeting_interval_0' ) === array_keys( $errors ), 'the end must follow the start and the deadline must not be after the start' );
    $check( array() === b2b_validate_event_details( array_merge( $valid, array( 'deadline_date' => '2031-06-10', 'deadline_time' => '09:00' ) ), $post ),
        'registration can close exactly when the event starts' );
    $errors = b2b_validate_event_details( array_merge( $valid, array( 'start_date' => '2031-02-30', 'location' => '', 'max_companies' => '0' ) ), $post );
    $check( array( 'start', 'location', 'max_companies', 'meeting_interval_0' ) === array_keys( $errors ), 'impossible dates, a missing venue and zero capacity are refused' );
    foreach ( array( '1.5', '-3', 'ten', '1000000' ) as $capacity ) {
        $check( isset( b2b_validate_event_details( array_merge( $valid, array( 'max_companies' => $capacity ) ), $post )['max_companies'] ),
            'capacity "' . $capacity . '" is refused' );
    }
    $check( isset( b2b_validate_event_details( array_merge( $online, array( 'meetings_in_person' => true ) ), $post )['meetings_in_person'] ),
        'in-person meetings need an in-person or hybrid event' );

    // Storage in the site time zone (NFR-13).
    $event = $new_event();
    b2b_save_event_details_meta( $event, $valid );
    $data = b2b_get_event_data( $event );
    $check( '2031-06-10 09:00' === $data['start_at'] && '2031-06-10' === $data['start_date'] && '2031-06-01 23:59' === $data['registration_deadline'],
        'dates are stored as entered, in site time, with the date-only fields kept in sync' );
    $check( gmmktime( 7, 0, 0, 6, 10, 2031 ) === b2b_event_timestamp( $event, 'start' ) && gmmktime( 21, 59, 0, 6, 1, 2031 ) === b2b_event_timestamp( $event, 'deadline' ),
        'timestamps are UTC instants of the site-time values (Sarajevo is UTC+2 in June)' );
    $check( array_merge( $valid, array( 'meetings_in_person' => true ) ) == b2b_stored_event_details( $event ), 'stored details read back as entered' );
    $check( '10 June 2031, 09:00 – 11 June 2031, 17:30' === b2b_format_event_range( $data['start_at'], $data['end_at'] )
        && '10 June 2031, 09:00 – 17:00' === b2b_format_event_range( '2031-06-10 09:00', '2031-06-10 17:00' ), 'date ranges read naturally' );

    // Lifecycle.
    $start = b2b_event_timestamp( $event, 'start' );
    $end = b2b_event_timestamp( $event, 'end' );
    $check( 'published' === b2b_get_event_status( $event, $start - 1 ) && 'in_progress' === b2b_get_event_status( $event, $start )
        && 'completed' === b2b_get_event_status( $event, $end ), 'published events move to in progress and completed with the dates' );
    $draft = $new_event( 'draft' );
    b2b_save_event_details_meta( $draft, $valid );
    $check( 'draft' === b2b_get_event_status( $draft ) && is_wp_error( b2b_cancel_event( $draft ) ), 'drafts stay drafts and cannot be cancelled' );
    $legacy = $new_event();
    update_post_meta( $legacy, 'start_date', '2020-01-01' );
    update_post_meta( $legacy, 'end_date', '2020-01-02' );
    $check( 'completed' === b2b_get_event_status( $legacy ), 'events saved before times existed use their dates' );
    $fired = 0;
    $listener = static function () use ( &$fired ) { $fired++; };
    add_action( 'b2b_event_cancelled', $listener );
    $check( true === b2b_cancel_event( $event ) && 'cancelled' === b2b_get_event_status( $event ) && 1 === $fired, 'an administrator can cancel a published event, which notifies listeners' );
    $check( is_wp_error( b2b_cancel_event( $event ) ) && 1 === $fired, 'cancellation is final and happens once' );
    remove_action( 'b2b_event_cancelled', $listener );

    // WP Admin saves.
    wp_set_current_user( $admin );
    $fresh = $new_event( 'draft', array( 'post_title' => 'Admin save fixture' ) );
    $saved = $admin_save( $fresh, 'publish', array_merge( $valid, array( 'short_description' => '', 'end_date' => '2031-06-09' ) ) );
    $check( 'draft' === get_post_status( $fresh ) && 'draft' === $saved['mode'] && isset( $saved['errors']['short_description'], $saved['errors']['end'] ),
        'publishing an incomplete event saves it as a draft and lists what to fix' );
    $check( '2031-06-09' === get_post_meta( $fresh, 'end_date', true ), 'the draft keeps what the administrator entered' );
    $saved = $admin_save( $fresh, 'publish', $valid );
    $check( 'publish' === get_post_status( $fresh ) && ! $saved['errors'] && '120' === get_post_meta( $fresh, 'max_companies', true ),
        'a complete event is published with its details' );
    $other_type = (int) wp_insert_term( 'Fixture type ' . wp_generate_uuid4(), 'event_type' )['term_id'];
    $saved = $admin_save( $fresh, 'publish', array_merge( $valid, array( 'deadline_date' => '2031-07-01', 'city' => 'Mostar' ) ),
        array( 'post_title' => 'Renamed fixture', 'post_content' => '', 'tax_input' => array( 'event_type' => array( $other_type ) ) ) );
    wp_delete_term( $other_type, 'event_type' );
    $check( 'publish' === get_post_status( $fresh ) && 'keep' === $saved['mode'] && 'Sarajevo' === get_post_meta( $fresh, 'city', true )
        && 'Admin save fixture' === get_the_title( $fresh ) && 'Detailed description' === get_post_field( 'post_content', $fresh )
        && array( $type ) === wp_get_object_terms( $fresh, 'event_type', array( 'fields' => 'ids' ) ),
        'an invalid update keeps a live event online with its previous details, title, description and type' );
    $saved = $admin_save( $fresh, 'draft', array_merge( $valid, array( 'format' => '' ) ) );
    $check( 'draft' === get_post_status( $fresh ) && 'save' === $saved['mode'] && isset( $saved['errors']['format'] ) && '' === get_post_meta( $fresh, 'event_format', true ),
        'a draft saves as entered and warns what publishing needs' );
    $check( 'publish' === get_post_status( $event ) && $event === wp_update_post( array( 'ID' => $event, 'post_title' => 'Code path fixture' ) ),
        'code outside the edit screen is not validated' );

    // Deletion.
    $check( current_user_can( 'delete_post', $fresh ), 'an event without registrations can be deleted' );
    $registration = wp_insert_post( array( 'post_type' => 'event_registration', 'post_status' => 'publish', 'post_title' => 'Fixture registration' ) );
    $posts[] = $registration;
    update_post_meta( $registration, 'event_id', $fresh );
    $check( b2b_event_has_registrations( $fresh ) && ! current_user_can( 'delete_post', $fresh ) && current_user_can( 'edit_post', $fresh ),
        'an event with registrations can be edited and cancelled but not deleted' );
    wp_set_current_user( 0 );

    // Visibility (PRD §9.1).
    $published = $new_event();
    $subscriber = $new_user( 'subscriber' );
    $company_role = $new_user( B2B_COMPANY_ROLE );
    $owner = $new_user( 'subscriber', array( 'company_name' => 'Event visibility fixture' ) );
    $posts[] = b2b_create_company_after_registration( $owner );
    $check( ! b2b_user_can_view_event( 0, $published ) && ! b2b_user_can_view_event( $subscriber, $published ), 'guests and accounts without a company cannot see events' );
    $check( b2b_user_can_view_event( $company_role, $published ) && b2b_user_can_view_event( $owner, $published ) && b2b_user_can_view_event( $admin, $published ),
        'companies (by role or by owning a company) and administrators see published events' );
    $check( ! b2b_user_can_view_event( $company_role, $draft ) && b2b_user_can_view_event( $admin, $draft ), 'only administrators see drafts' );
    $check( b2b_user_can_view_event( $company_role, $event ), 'companies still see a cancelled event' );
    $check( ! get_post_type_object( 'event' )->show_in_rest && ! get_taxonomy( 'event_type' )->show_in_rest && ! get_taxonomy( 'event_type' )->public
        && get_post_type_object( 'event' )->exclude_from_search, 'events and event types have no REST routes or search, and event types have no public pages' );

    // Event types.
    $count = (int) wp_count_terms( array( 'taxonomy' => 'event_type', 'hide_empty' => false ) );
    delete_option( 'b2b_events_version' );
    wp_set_current_user( $admin );
    b2b_setup_events();
    wp_set_current_user( 0 );
    $check( B2B_EVENTS_VERSION === (int) get_option( 'b2b_events_version' ) && $count === (int) wp_count_terms( array( 'taxonomy' => 'event_type', 'hide_empty' => false ) ),
        'event types are seeded only into an empty list' );
} finally {
    $_POST = array();
    wp_set_current_user( 0 );
    update_option( 'timezone_string', $timezone );
    update_option( 'gmt_offset', $offset );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    global $wpdb;
    foreach ( $events as $id ) { $wpdb->delete( b2b_interval_table(), array( 'event_id' => $id ) ); }
    foreach ( array_merge( $events, $posts ) as $id ) { if ( $id && ! is_wp_error( $id ) ) { wp_delete_post( $id, true ); } }
    foreach ( $users as $id ) { if ( get_userdata( $id ) ) { wp_delete_user( $id ); } }
}
