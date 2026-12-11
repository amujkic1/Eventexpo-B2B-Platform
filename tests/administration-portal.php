<?php
/** Local integration tests: company lifecycle, UM integration, history and dashboard. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local WP-CLI tests only.' ); }
$check = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } WP_CLI::log( 'PASS: ' . $label ); };
global $wpdb;
$users = array(); $companies = array(); $events = array(); $mail = array();
$capture = static function ( $return, $atts ) use ( &$mail ) { $mail[] = $atts; return true; };
add_filter( 'pre_wp_mail', $capture, 10, 2 );
$admin = get_user_by( 'login', 'localadmin' )->ID;
$regs = b2b_company_registration_table(); $meetings = b2b_meeting_table();
$new_event = static function ( $days ) use ( &$events ) {
    $date = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( "+$days days" )->setTime( 10, 0 );
    $id = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Admin fixture ' . wp_generate_uuid4(), 'post_content' => 'Details' ) );
    b2b_save_event_details_meta( $id, array( 'short_description' => 'Summary', 'start_date' => $date->format( 'Y-m-d' ), 'start_time' => '10:00', 'end_date' => $date->format( 'Y-m-d' ), 'end_time' => '18:00', 'deadline_date' => $date->modify( '-1 day' )->format( 'Y-m-d' ), 'deadline_time' => '10:00', 'format' => 'online', 'location' => '', 'city' => '', 'country' => '', 'max_companies' => '2', 'meetings_in_person' => false, 'meetings_online' => true ) );
    $events[] = $id; return $id;
};
$new_company = static function ( $name ) use ( &$users, &$companies ) {
    $id = wp_insert_user( array( 'user_login' => 'ee-admin-' . wp_generate_uuid4(), 'user_email' => 'ee-admin-' . wp_generate_uuid4() . '@example.com', 'role' => B2B_COMPANY_ROLE, 'user_pass' => wp_generate_password() ) );
    update_user_meta( $id, 'account_status', 'approved' ); update_user_meta( $id, 'company_name', $name );
    $users[] = $id; $companies[] = b2b_create_company_after_registration( $id ); return $id;
};
try {
    $a = $new_company( 'Admin Alpha' ); $b = $new_company( 'Admin Beta' ); $c = $new_company( 'Admin Gamma' );
    list( $ca, $cb, $cc ) = $companies;
    $event = $new_event( 30 ); $full = $new_event( 35 ); $over = $new_event( 40 ); $cancelled = $new_event( 45 );
    foreach ( $events as $e ) { $check( ! is_wp_error( b2b_register_company_for_event( $a, $e ) ), 'fixture registration created' ); }
    b2b_register_company_for_event( $b, $event );
    $start = ( new DateTimeImmutable( '+20 days', b2b_meeting_timezone() ) )->setTime( 10, 0 )->getTimestamp();
    $pending = b2b_send_meeting_invitation( $a, $event, $cb, 'online', $start );
    $confirmed = b2b_send_meeting_invitation( $b, $event, $ca, 'online', $start + 3600 );
    $check( ! is_wp_error( $pending ) && ! is_wp_error( $confirmed ) && true === b2b_act_on_meeting( $a, $confirmed, 'accept' ), 'pending and confirmed meetings created' );
    $token = WP_Session_Tokens::get_instance( $a )->create( time() + HOUR_IN_SECONDS );
    wp_set_current_user( $b );
    $check( is_wp_error( b2b_set_company_access( $ca, true ) ), 'companies cannot change account access' );
    wp_set_current_user( $admin );
    $mail = array();
    $check( ! is_wp_error( b2b_set_company_access( $ca, true, 'Admin reason' ) ), 'administrator deactivates a company' );
    $check( 'inactive' === get_user_meta( $a, 'account_status', true ) && 'deactivated' === get_post_meta( $ca, '_b2b_account_status', true ), 'UM and denormalized company status agree' );
    $check( ! WP_Session_Tokens::get_instance( $a )->verify( $token ) && is_wp_error( b2b_refuse_inactive_auth( get_userdata( $a ) ) ), 'deactivation ends all sessions and refuses login' );
    $check( ! b2b_user_is_company( $a ) && ! b2b_user_can_view_participant( $b, $event, $ca ) && ! b2b_can_request_meeting( $b, $event, $ca ) && ! in_array( $ca, b2b_get_event_company_ids( $event ), true ), 'inactive company is hidden and cannot be invited' );
    $check( 4 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $regs WHERE company_id=%d AND status='paused' AND active_company_id IS NULL", $ca ) ) && 1 === b2b_count_active_registrations( $event ), 'registrations pause and release capacity' );
    $check( 'cancelled' === b2b_get_meeting( $pending )->status && 'cancelled' === b2b_get_meeting( $confirmed )->status, 'future pending and confirmed meetings are cancelled' );
    $to_b = array_filter( $mail, function ( $m ) use ( $b ) { return get_userdata( $b )->user_email === $m['to']; } );
    $check( 2 === count( $to_b ) && 1 === count( array_filter( $mail, function ( $m ) { return false !== strpos( $m['subject'], 'Your account was deactivated' ) && in_array( 'From: EventExpo B2B <info@eventexpo.ba>', $m['headers'], true ); } ) ), 'other company gets cancellation notices and owner gets account email from info address' );
    $history = get_post_meta( $ca, '_b2b_access_history' );
    $check( 1 === count( $history ) && $admin === $history[0]['actor'] && 'Admin reason' === $history[0]['reason'], 'history records administrator, time and reason' );
    b2b_set_company_access( $ca, true );
    $check( 1 === count( get_post_meta( $ca, '_b2b_access_history' ) ), 'repeated deactivation does not repeat history or notices' );
    b2b_register_company_for_event( $b, $full ); b2b_register_company_for_event( $c, $full );
    update_post_meta( $over, '_b2b_end_ts', time() - 1 ); b2b_cancel_event( $cancelled );
    $result = b2b_set_company_access( $ca, false, 'Restored' );
    $check( ! is_wp_error( $result ) && 3 === count( $result['skipped'] ) && b2b_get_active_registration( $event, $ca ) && ! b2b_get_active_registration( $full, $ca ), 'reactivation restores eligible registration and reports full, ended and cancelled events' );
    $check( 'approved' === get_user_meta( $a, 'account_status', true ) && ! is_wp_error( b2b_refuse_inactive_auth( get_userdata( $a ) ) ) && b2b_user_can_view_participant( $b, $event, $ca ) && 'cancelled' === b2b_get_meeting( $confirmed )->status, 'reactivation restores access and visibility while meetings stay cancelled' );
    // UM's own screen writes account_status: the metadata interception must apply every effect.
    $check( UM()->common()->users()->set_status( $a, 'inactive' ) && ! b2b_get_active_registration( $event, $ca ) && 'deactivated' === get_post_meta( $ca, '_b2b_account_status', true ), 'Ultimate Member status change uses the lifecycle service' );
    $check( UM()->common()->users()->set_status( $a, 'approved' ) && b2b_get_active_registration( $event, $ca ), 'Ultimate Member reactivation restores registrations too' );
    // A failed history write must roll back status, registrations and cancellations.
    $rollback_meeting = b2b_send_meeting_invitation( $a, $event, $cb, 'online', $start + 7200 );
    $history_count = count( get_post_meta( $ca, '_b2b_access_history' ) ); $before_mail = count( $mail );
    $fail_history = static function ( $check, $id, $key ) { return '_b2b_access_history' === $key ? false : $check; };
    add_filter( 'add_post_metadata', $fail_history, 10, 3 );
    $failed = b2b_set_company_access( $ca, true, 'Must roll back' );
    remove_filter( 'add_post_metadata', $fail_history, 10 );
    $check( is_wp_error( $failed ) && 'approved' === get_user_meta( $a, 'account_status', true ) && 'active' === get_post_meta( $ca, '_b2b_account_status', true )
        && b2b_get_active_registration( $event, $ca ) && 'pending' === b2b_get_meeting( $rollback_meeting )->status
        && $history_count === count( get_post_meta( $ca, '_b2b_access_history' ) ) && $before_mail === count( $mail ), 'failed action rolls back every database effect and sends no notices' );
    $owner_admin = $new_company( 'Protected administrator' ); get_userdata( $owner_admin )->set_role( 'administrator' );
    $check( is_wp_error( b2b_set_company_access( end( $companies ), true ) ) && false === update_user_meta( $owner_admin, 'account_status', 'inactive' ), 'administrator accounts cannot be deactivated through either entry point' );
    update_user_meta( $c, 'account_status', 'awaiting_email_confirmation' );
    $check( 'awaiting_email_confirmation' === get_post_meta( $cc, '_b2b_account_status', true ), 'email confirmation status changes synchronize to the list' );
    $orphan = wp_insert_post( array( 'post_type' => 'company', 'post_status' => 'publish', 'post_title' => 'No linked account', 'post_author' => $admin ) ); $companies[] = $orphan;
    $check( 'no_account' === b2b_company_account_status( $orphan ) && 'no_account' === get_post_meta( $orphan, '_b2b_account_status', true ), 'old companies without linked accounts remain visible as No account' );
    delete_post_meta( $cc, '_b2b_account_status' ); delete_post_meta( $orphan, '_b2b_registered_at' );
    delete_option( 'b2b_admin_company_version' ); b2b_setup_admin_companies();
    $check( 1 === (int) get_option( 'b2b_admin_company_version' ) && 'awaiting_email_confirmation' === get_post_meta( $cc, '_b2b_account_status', true ) && metadata_exists( 'post', $orphan, '_b2b_registered_at' ), 'one-time setup backfills existing companies and unlinked accounts' );
    $check( apply_filters( 'um_disable_email_notification_sending', false, get_userdata( $a )->user_email, 'inactive_email', array( 'fetch_user_id' => $a ) )
        && apply_filters( 'um_disable_email_notification_sending', false, get_userdata( $a )->user_email, 'welcome_email', array( 'fetch_user_id' => $a ) )
        && ! apply_filters( 'um_disable_email_notification_sending', false, get_userdata( $c )->user_email, 'welcome_email', array( 'fetch_user_id' => $c ) ), 'UM duplicate status emails are suppressed while signup welcome email stays enabled' );
    $data = b2b_admin_overview_figures();
    $check( false !== get_transient( 'b2b_admin_overview' ), 'dashboard counts are cached' );
    $direct_companies = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_b2b_account_status' WHERE p.post_type='company' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_value='active'" );
    $upcoming = b2b_admin_upcoming_event_ids(); $in = implode( ',', array_map( 'intval', $upcoming ) ) ?: '0';
    $direct_regs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $regs WHERE status='active' AND event_id IN ($in)" );
    $direct_meetings = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $meetings WHERE status='accepted' AND end_at>%s AND event_id IN ($in)", b2b_meeting_utc( time() ) ) );
    $check( $direct_companies === $data['companies'] && count( $upcoming ) === $data['events'] && $direct_regs === $data['registrations'] && $direct_meetings === $data['meetings'], 'all four dashboard figures match direct counts excluding paused, cancelled and expired records' );
    $wpdb->update( $meetings, array( 'status' => 'expired' ), array( 'id' => $pending ) );
    $check( false === get_transient( 'b2b_admin_overview' ), 'direct meeting writes invalidate the overview cache' );
    b2b_admin_overview_figures(); b2b_register_company_for_event( $b, $new_event( 50 ) );
    $check( false === get_transient( 'b2b_admin_overview' ), 'new registrations invalidate the overview cache' );
} finally {
    wp_set_current_user( $admin );
    if ( $events ) { $in = implode( ',', array_map( 'intval', $events ) ); $wpdb->query( "DELETE FROM $regs WHERE event_id IN ($in)" ); $wpdb->query( "DELETE FROM $meetings WHERE event_id IN ($in)" ); $wpdb->query( 'DELETE FROM ' . b2b_interval_table() . " WHERE event_id IN ($in)" ); }
    if ( $users ) { $wpdb->query( 'DELETE FROM ' . b2b_notification_table() . ' WHERE user_id IN (' . implode( ',', array_map( 'intval', $users ) ) . ')' ); }
    foreach ( array_merge( $companies, $events ) as $id ) { wp_delete_post( $id, true ); }
    require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( $users as $id ) { wp_delete_user( $id ); }
    remove_filter( 'pre_wp_mail', $capture, 10 ); b2b_clear_admin_overview();
}
