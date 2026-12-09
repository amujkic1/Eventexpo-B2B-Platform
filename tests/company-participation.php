<?php
/**
 * Local checks for Phase 4: my registrations, cancellation, participants and
 * their profiles, notifications and emails, and the admin CSV cells
 * (REG-06 to REG-09, CMP-08, EVT-09, PRD §7). Creates and removes its own fixtures.
 */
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
$type = (int) wp_insert_term( 'Participation fixture ' . $tag, 'event_type' )['term_id'];
$industry = (int) wp_insert_term( 'Participation industry ' . $tag, 'industry' )['term_id'];
$other_industry = (int) wp_insert_term( 'Participation other ' . $tag, 'industry' )['term_id'];
$terms = array( array( $type, 'event_type' ), array( $industry, 'industry' ), array( $other_industry, 'industry' ) );

// Capture mail instead of sending it.
$mail = array();
$capture = static function ( $return, $atts ) use ( &$mail ) {
    $mail[] = $atts;
    return true;
};
add_filter( 'pre_wp_mail', $capture, 10, 2 );

$new_event = static function ( $days, array $overrides = array() ) use ( &$events, $type, $tag ) {
    $start = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->setTime( 10, 0 );
    $details = array_merge( array(
        'short_description' => 'Fixture', 'start_date' => $start->format( 'Y-m-d' ), 'start_time' => '10:00',
        'end_date' => $start->format( 'Y-m-d' ), 'end_time' => '18:00', 'deadline_date' => $start->modify( '-1 day' )->format( 'Y-m-d' ),
        'deadline_time' => '10:00', 'format' => 'in_person', 'location' => 'Hall A', 'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina',
        'max_companies' => '', 'meetings_in_person' => true, 'meetings_online' => false,
        'meeting_capacity' => '', 'meeting_intervals' => array( array( 'date' => $start->format( 'Y-m-d' ), 'start' => '10:00', 'end' => '12:00' ) ),
    ), $overrides );
    $id = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Participation fixture ' . $tag . ' ' . count( $events ), 'post_content' => 'Fixture' ) );
    b2b_save_event_details_meta( $id, $details );
    wp_set_object_terms( $id, array( $type ), 'event_type' );
    $events[] = $id;
    return $id;
};
$new_company = static function ( $name, $industry_id = 0 ) use ( &$users, &$companies ) {
    $id = wp_insert_user( array( 'user_login' => 'ee-part-' . wp_generate_uuid4(), 'user_email' => 'ee-part-' . wp_generate_uuid4() . '@example.com',
        'user_pass' => wp_generate_password(), 'role' => B2B_COMPANY_ROLE ) );
    $users[] = $id;
    update_user_meta( $id, 'company_name', $name );
    $company = b2b_create_company_after_registration( $id );
    update_post_meta( $company, 'tax_id', '4200000000001' );
    update_post_meta( $company, 'phone', '+387 33 000 000' );
    if ( $industry_id ) { wp_set_object_terms( $company, array( $industry_id ), 'industry' ); }
    $companies[] = $company;
    return $id;
};
$notes = static function ( $user_id ) {
    return wp_list_pluck( b2b_get_notifications( $user_id )['items'], 'type' );
};
$code = static function ( $result ) {
    return is_wp_error( $result ) ? $result->get_error_code() : 'ok';
};

try {
    $check( b2b_notifications_ready(), 'the notifications table is installed' );
    $alpha = $new_company( 'Alpha ' . $tag, $industry );
    $beta = $new_company( 'Beta ' . $tag, $other_industry );
    $gamma = $new_company( 'Gamma ' . $tag, $industry );
    $outsider = $new_company( 'Outsider ' . $tag );
    $event = $new_event( 30, array( 'max_companies' => '2' ) );

    // Registration confirmation: in-app and by email to the user who registered.
    $mail = array();
    $alpha_reg = b2b_register_company_for_event( $alpha, $event );
    $check( array( 'registration_confirmed' ) === $notes( $alpha ) && 1 === b2b_count_unread_notifications( $alpha ),
        'registering adds an unread confirmation notification for the user who registered' );
    $check( 1 === count( $mail ) && get_userdata( $alpha )->user_email === $mail[0]['to'] && false !== strpos( $mail[0]['subject'], 'Registration confirmed' )
        && false !== strpos( $mail[0]['message'], get_the_title( $event ) ) && false !== strpos( $mail[0]['message'], 'Hall A, Sarajevo' ),
        'registering emails a confirmation with the event and its place' );
    b2b_register_company_for_event( $beta, $event );

    // My registrations.
    $past = $new_event( -10, array( 'deadline_date' => gmdate( 'Y-m-d', time() - 12 * DAY_IN_SECONDS ) ) );
    $wpdb->insert( $table, array( 'event_id' => $past, 'company_id' => b2b_get_user_company_id( $alpha ), 'user_id' => $alpha, 'status' => 'active',
        'active_company_id' => b2b_get_user_company_id( $alpha ), 'registered_at' => gmdate( 'Y-m-d H:i:s', time() - 20 * DAY_IN_SECONDS ) ) );
    $sooner = $new_event( 5 );
    b2b_register_company_for_event( $alpha, $sooner );
    $mine = b2b_get_company_registrations( b2b_get_user_company_id( $alpha ) );
    $check( array( $sooner, $event, $past ) === wp_list_pluck( $mine, 'event_id' ) && array( true, true, false ) === wp_list_pluck( $mine, 'upcoming' )
        && array( true, true, false ) === wp_list_pluck( $mine, 'can_cancel' ), 'my registrations lists upcoming events soonest first, then past ones, with cancel only before the start' );
    $check( array() === b2b_get_company_registrations( b2b_get_user_company_id( $outsider ) ), 'a company with no registrations sees an empty list' );

    // Participants: who may see them.
    $check( b2b_user_can_view_participants( $alpha, $event ) && b2b_user_can_view_participants( $admin, $event ), 'registered companies and administrators see the participant list' );
    $check( ! b2b_user_can_view_participants( $gamma, $event ) && ! b2b_user_can_view_participants( $outsider, $event ) && ! b2b_user_can_view_participants( 0, $event ),
        'unregistered companies and guests do not see the participant list' );
    $beta_company = b2b_get_user_company_id( $beta );
    $gamma_company = b2b_get_user_company_id( $gamma );
    $check( b2b_user_can_view_participant( $alpha, $event, $beta_company ) && b2b_user_can_view_participant( $admin, $event, $beta_company ),
        'a registered company can open another participant\'s profile through the shared event' );
    $check( ! b2b_user_can_view_participant( $alpha, $event, $gamma_company ) && ! b2b_user_can_view_participant( $gamma, $event, $beta_company )
        && ! b2b_user_can_view_participant( $alpha, $event, $event ) && ! b2b_user_can_view_participant( $alpha, $sooner, $beta_company ),
        'profiles of companies outside the event, or seen through another event, stay hidden' );

    // Participants: search, industry filter, paging.
    b2b_register_company_for_event( $gamma, $sooner );
    $list = b2b_get_event_participants( $event );
    $check( 2 === $list['total'] && array( 'Alpha ' . $tag, 'Beta ' . $tag ) === wp_list_pluck( $list['posts'], 'post_title' ), 'the participant list shows active registrations sorted by name' );
    $check( array( 'Beta ' . $tag ) === wp_list_pluck( b2b_get_event_participants( $event, 'beta' )['posts'], 'post_title' )
        && 0 === b2b_get_event_participants( $event, 'Hall' )['total'], 'participants are searched by company name only' );
    $check( array( 'Alpha ' . $tag ) === wp_list_pluck( b2b_get_event_participants( $event, '', $industry )['posts'], 'post_title' ), 'participants are filtered by industry' );
    $paged = b2b_get_event_participants( $event, '', 0, 2, 1 );
    $check( 2 === $paged['pages'] && array( 'Beta ' . $tag ) === wp_list_pluck( $paged['posts'], 'post_title' ), 'the participant list is paginated' );

    // Profile fields.
    $profile = b2b_get_participant_profile( $beta_company );
    $flat = wp_json_encode( $profile );
    $check( 'Beta ' . $tag === $profile['name'] && false === strpos( $flat, '4200000000001' ) && false === strpos( $flat, '+387 33' )
        && false === strpos( $flat, get_userdata( $beta )->user_email ) && ! isset( $profile['tax_id'], $profile['email'], $profile['phone'] ),
        'participant profiles show business fields only: no tax ID, phone or email' );

    // Cancelling.
    $check( 'registration_not_found' === $code( b2b_cancel_company_registration( $beta, $alpha_reg ) ) && 'registration_not_found' === $code( b2b_cancel_company_registration( $admin, $alpha_reg ) ),
        'a company cannot cancel another company\'s registration' );
    $fired = array();
    $listener = static function () use ( &$fired ) { $fired[] = func_get_args(); };
    add_action( 'b2b_registration_cancelled', $listener, 10, 4 );
    $check( 'ok' === $code( b2b_cancel_company_registration( $alpha, $alpha_reg ) ), 'a company cancels its registration before the event starts' );
    remove_action( 'b2b_registration_cancelled', $listener, 10 );
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $alpha_reg ) );
    $check( 'cancelled' === $row->status && null === $row->active_company_id && $row->cancelled_at
        && array( array( $alpha_reg, $event, b2b_get_user_company_id( $alpha ), $alpha ) ) === $fired, 'the row stays as history and b2b_registration_cancelled fires once' );
    $check( 'registration_not_found' === $code( b2b_cancel_company_registration( $alpha, $alpha_reg ) ), 'a cancelled registration cannot be cancelled again' );
    $check( 1 === b2b_event_places_left( $event ) && ! b2b_user_can_view_participants( $alpha, $event ) && ! b2b_user_can_view_participant( $beta, $event, b2b_get_user_company_id( $alpha ) ),
        'cancelling frees the place and removes access to the participant list both ways' );
    $mine = b2b_get_company_registrations( b2b_get_user_company_id( $alpha ) );
    $cancelled_item = wp_list_filter( $mine, array( 'id' => $alpha_reg ) );
    $check( 1 === count( $cancelled_item ) && ! reset( $cancelled_item )['upcoming'], 'my registrations moves a cancelled registration to the past list' );
    $check( 'ok' === $code( b2b_register_company_for_event( $alpha, $event ) ), 'a company can register again after cancelling' );
    $past_reg = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE event_id = %d", $past ) );
    $check( 'cancel_closed' === $code( b2b_cancel_company_registration( $alpha, $past_reg ) ), 'a registration cannot be cancelled once the event has started or ended' );

    // Event changes.
    $check( array() === b2b_event_changes( array( 'title' => 'A', 'start_date' => '2030-01-01', 'max_companies' => '5' ), array( 'title' => 'A', 'start_date' => '2030-01-01', 'max_companies' => '9' ) )
        && array( 'title', 'start', 'location' ) === b2b_event_changes( array( 'title' => 'A', 'start_time' => '10:00', 'city' => 'X' ), array( 'title' => 'B', 'start_time' => '11:00', 'city' => 'Y' ) ),
        'only notable details count as an event change' );
    wp_set_current_user( $admin );
    $details = b2b_stored_event_details( $event );
    $fields = array_merge( $details, array( 'event_format' => $details['format'], 'city' => 'Mostar', 'meetings_in_person' => '1' ) );
    unset( $fields['meetings_online'] );
    $mail = array();
    $_POST = wp_slash( array_merge( $fields, array( 'post_ID' => $event, 'b2b_event_details_nonce' => wp_create_nonce( 'b2b_save_event_details' ) ) ) );
    wp_update_post( wp_slash( array( 'ID' => $event, 'post_status' => 'publish', 'tax_input' => array( 'event_type' => array( $type ) ) ) ) );
    $_POST = array();
    $recipients = wp_list_pluck( $mail, 'to' );
    sort( $recipients );
    $expected = array( get_userdata( $alpha )->user_email, get_userdata( $beta )->user_email );
    sort( $expected );
    $check( 'Mostar' === get_post_meta( $event, 'city', true ) && $expected === $recipients && false !== strpos( $mail[0]['message'], 'has changed: location' ),
        'changing the location of a live event emails every registered company' );
    $check( 'event_changed' === $notes( $beta )[0] && 'event_changed' === $notes( $alpha )[0] && ! in_array( 'event_changed', $notes( $gamma ), true ),
        'registered companies get an in-app notice of the change; others do not' );
    $mail = array();
    $_POST = wp_slash( array_merge( $fields, array( 'post_ID' => $event, 'b2b_event_details_nonce' => wp_create_nonce( 'b2b_save_event_details' ) ) ) );
    wp_update_post( wp_slash( array( 'ID' => $event, 'post_status' => 'publish', 'tax_input' => array( 'event_type' => array( $type ) ) ) ) );
    $_POST = array();
    $check( array() === $mail, 'saving without notable changes sends nothing' );

    // Event cancelled.
    $mail = array();
    b2b_cancel_event( $event );
    $check( 2 === count( $mail ) && 'event_cancelled' === $notes( $beta )[0] && false !== strpos( $mail[0]['subject'], 'Event cancelled' ),
        'cancelling an event tells every registered company by email and in-app' );
    $check( 'cancel_closed' === $code( b2b_cancel_company_registration( $beta, (int) b2b_get_active_registration( $event, $beta_company )->id ) ),
        'registrations for a cancelled event cannot be cancelled' );

    // Mail failure never undoes the registration.
    remove_filter( 'pre_wp_mail', $capture, 10 );
    add_filter( 'pre_wp_mail', '__return_false' );
    $fail_event = $new_event( 15 );
    $check( 'ok' === $code( b2b_register_company_for_event( $gamma, $fail_event ) ) && b2b_get_active_registration( $fail_event, $gamma_company ),
        'a failed email does not undo the registration' );
    remove_filter( 'pre_wp_mail', '__return_false' );
    add_filter( 'pre_wp_mail', $capture, 10, 2 );

    // Notifications: read state and ownership.
    $unread = b2b_count_unread_notifications( $beta );
    $first = b2b_get_notifications( $beta )['items'][0];
    $check( 0 === b2b_mark_notifications_read( $alpha, $first->id ) && $unread === b2b_count_unread_notifications( $beta ), 'a user cannot mark another user\'s notification as read' );
    $check( 1 === b2b_mark_notifications_read( $beta, $first->id ) && $unread - 1 === b2b_count_unread_notifications( $beta ), 'opening one notification marks only it read' );
    b2b_mark_notifications_read( $beta );
    $check( 0 === b2b_count_unread_notifications( $beta ), 'mark all as read clears the unread count' );
    for ( $i = 0; $i < 21; $i++ ) { b2b_add_notification( $outsider, 'test', 'Note ' . $i, 0 ); }
    $page_two = b2b_get_notifications( $outsider, 2 );
    $check( 21 === $page_two['total'] && 2 === $page_two['pages'] && 1 === count( $page_two['items'] ) && 'Note 0' === $page_two['items'][0]->message,
        'notifications are listed newest first, 20 per page' );
    $plain = b2b_add_notification( $outsider, 'test', '<b>Plain</b> <script>x</script>text' );
    $check( 'Plain text' === $wpdb->get_var( $wpdb->prepare( 'SELECT message FROM ' . b2b_notification_table() . ' WHERE id = %d', $plain ) ),
        'notification messages are stored as plain text' );

    // Admin rows and CSV cells.
    $rows = b2b_get_event_registration_rows( $event );
    $check( 3 === count( $rows ) && array( 'cancelled', 'active', 'active' ) === wp_list_pluck( $rows, 'status' ) && 2 === count( b2b_get_event_registration_rows( $event, 'active' ) )
        && 1 === count( b2b_get_event_registration_rows( $event, 'cancelled' ) ) && '4200000000001' === $rows[0]['tax_id'],
        'administrators get every registration, filterable by status, with contact details' );
    $check( "'=HYPERLINK(1)" === b2b_csv_cell( '=HYPERLINK(1)' ) && "'+1" === b2b_csv_cell( '+1' ) && "'-2" === b2b_csv_cell( '-2' ) && "'@x" === b2b_csv_cell( '@x' )
        && 'Alpha' === b2b_csv_cell( 'Alpha' ) && '' === b2b_csv_cell( '' ), 'CSV cells that spreadsheets would run as formulas are kept as text' );
} finally {
    $_POST = array();
    wp_set_current_user( 0 );
    remove_filter( 'pre_wp_mail', $capture, 10 );
    remove_filter( 'pre_wp_mail', '__return_false' );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    if ( $events ) {
        $wpdb->query( "DELETE FROM $table WHERE event_id IN (" . implode( ',', array_map( 'intval', $events ) ) . ')' );
    }
    if ( $users && b2b_notifications_ready() ) {
        $wpdb->query( 'DELETE FROM ' . b2b_notification_table() . ' WHERE user_id IN (' . implode( ',', array_map( 'intval', $users ) ) . ')' );
    }
    foreach ( $events as $id ) { $wpdb->delete( b2b_interval_table(), array( 'event_id' => $id ) ); }
    foreach ( array_merge( $events, $companies ) as $id ) { if ( $id && ! is_wp_error( $id ) ) { wp_delete_post( $id, true ); } }
    foreach ( $users as $id ) { if ( $id && ! is_wp_error( $id ) && get_userdata( $id ) ) { wp_delete_user( $id ); } }
    foreach ( $terms as $term ) { wp_delete_term( $term[0], $term[1] ); }
}
