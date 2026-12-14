<?php
/** Company access lifecycle. Ultimate Member stores Deactivated as `inactive`. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_company_owner( $company_id ) {
    $post = get_post( $company_id );
    $user = $post && 'company' === $post->post_type ? get_userdata( (int) $post->post_author ) : false;
    return $user && b2b_get_user_company_id( $user->ID ) === (int) $company_id ? $user : false;
}
function b2b_company_account_status( $company_id ) {
    $owner = b2b_company_owner( $company_id );
    if ( ! $owner ) { return 'no_account'; }
    $state = b2b_company_application_state( $owner->ID );
    if ( in_array( $state, array( 'pending_email', 'pending', 'rejected' ), true ) ) { return array( 'pending_email' => 'awaiting_email_confirmation', 'pending' => 'awaiting_admin_review', 'rejected' => 'rejected' )[ $state ]; }
    $status = get_user_meta( $owner->ID, 'account_status', true );
    if ( 'inactive' === $status ) { return 'deactivated'; }
    if ( 'awaiting_email_confirmation' === $status ) { return 'awaiting_email_confirmation'; }
    return '' === $status || 'approved' === $status ? 'active' : $status;
}
function b2b_company_status_labels() {
    return array( 'active' => __( 'Active', 'eventexpo' ), 'awaiting_email_confirmation' => __( 'Awaiting email confirmation', 'eventexpo' ),
        'deactivated' => __( 'Deactivated', 'eventexpo' ), 'no_account' => __( 'No account', 'eventexpo' ), 'awaiting_admin_review' => __( 'Awaiting review', 'eventexpo' ), 'rejected' => __( 'Rejected', 'eventexpo' ) );
}
function b2b_sync_company_account( $company_id ) {
    if ( 'company' !== get_post_type( $company_id ) ) { return; }
    $owner = b2b_company_owner( $company_id );
    update_post_meta( $company_id, '_b2b_account_status', b2b_company_account_status( $company_id ) );
    update_post_meta( $company_id, '_b2b_registered_at', $owner ? $owner->user_registered : get_post_field( 'post_date_gmt', $company_id ) );
    // Empty values must exist too, so country sorting never drops old companies.
    if ( ! metadata_exists( 'post', $company_id, 'country' ) ) { update_post_meta( $company_id, 'country', '' ); }
    b2b_clear_admin_overview();
}
add_action( 'save_post_company', 'b2b_sync_company_account', 20 );
function b2b_sync_company_user_meta( $meta_id, $user_id, $key ) {
    if ( ! in_array( $key, array( 'account_status', 'company_id' ), true ) ) { return; }
    foreach ( get_posts( array( 'post_type' => 'company', 'post_status' => 'any', 'author' => $user_id, 'numberposts' => -1, 'fields' => 'ids' ) ) as $company ) { b2b_sync_company_account( $company ); }
}
foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $hook ) { add_action( $hook, 'b2b_sync_company_user_meta', 20, 3 ); }
add_action( 'profile_update', function ( $user_id ) { $company = b2b_get_user_company_id( $user_id ); if ( $company ) { b2b_sync_company_account( $company ); } } );
add_action( 'delete_user', function ( $user_id ) {
    $GLOBALS['b2b_deleted_owner_companies'][ $user_id ] = get_posts( array( 'post_type' => 'company', 'post_status' => 'any', 'author' => $user_id, 'numberposts' => -1, 'fields' => 'ids' ) );
} );
add_action( 'deleted_user', function ( $user_id ) {
    foreach ( $GLOBALS['b2b_deleted_owner_companies'][ $user_id ] ?? array() as $id ) { b2b_sync_company_account( $id ); }
    unset( $GLOBALS['b2b_deleted_owner_companies'][ $user_id ] );
} );
function b2b_setup_admin_companies() {
    if ( ! current_user_can( 'manage_options' ) || 1 === (int) get_option( 'b2b_admin_company_version' ) ) { return; }
    $page = 1;
    do {
        $ids = get_posts( array( 'post_type' => 'company', 'post_status' => 'any', 'posts_per_page' => 200, 'paged' => $page++, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
        foreach ( $ids as $id ) { b2b_sync_company_account( $id ); }
    } while ( count( $ids ) === 200 );
    update_option( 'b2b_admin_company_version', 1, false );
}
add_action( 'admin_init', 'b2b_setup_admin_companies', 25 );

/** Serialises account transitions with new registrations, before taking event locks. */
function b2b_with_company_access_lock( $company_id, callable $callback ) {
    global $wpdb;
    $key = 'ee-company-access-' . md5( $wpdb->prefix . ':' . (int) $company_id );
    $reconnect_retries = $wpdb->reconnect_retries;
    $wpdb->reconnect_retries = 0;
    $held = false;
    try {
        $held = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $key ) );
        if ( ! $held ) { return new WP_Error( 'busy', __( 'Company access is busy. Please try again.', 'eventexpo' ) ); }
        return $callback();
    } finally {
        if ( $held ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
        $wpdb->reconnect_retries = $reconnect_retries;
    }
}

/** Acquire all event locks in numeric order; other writers use these same locks. */
function b2b_with_company_event_locks( array $events, callable $callback ) {
    if ( ! $events ) { return $callback(); }
    $event = array_shift( $events );
    return b2b_with_meeting_locks( $event, array(), function () use ( $events, $callback ) { return b2b_with_company_event_locks( $events, $callback ); } );
}

/** Admin-only service; all database effects commit together, deliveries follow the commit. */
function b2b_set_company_access( $company_id, $deactivate, $reason = '', $actor = null ) {
    global $wpdb;
    $actor = null === $actor ? get_current_user_id() : (int) $actor;
    $owner = b2b_company_owner( $company_id );
    if ( ! user_can( $actor, 'manage_options' ) || ! $owner || user_can( $owner, 'manage_options' ) ) {
        return new WP_Error( 'forbidden', __( 'Only administrators can change a company account. Administrator accounts are protected.', 'eventexpo' ) );
    }
    if ( ( b2b_company_application_state( $owner->ID ) && 'approved' !== b2b_company_application_state( $owner->ID ) )
        || in_array( get_user_meta( $owner->ID, 'account_status', true ), array( 'awaiting_email_confirmation', 'awaiting_admin_review', 'rejected' ), true ) ) { return new WP_Error( 'review_required', __( 'Use application review for this company. Deactivation and reactivation apply to previously active accounts.', 'eventexpo' ) ); }
    if ( ! b2b_company_registrations_ready() || ! b2b_meetings_ready() ) { return new WP_Error( 'unavailable', __( 'Registration and meeting storage must be installed first.', 'eventexpo' ) ); }
    $reason = sanitize_textarea_field( $reason );
    if ( mb_strlen( $reason ) > 1000 ) { return new WP_Error( 'reason', __( 'Keep the reason to 1,000 characters.', 'eventexpo' ) ); }
    return b2b_with_company_access_lock( $company_id, function () use ( $wpdb, $company_id, $deactivate, $reason, $actor, $owner ) {
        clean_user_cache( $owner->ID );
        $old = get_user_meta( $owner->ID, 'account_status', true );
        if ( $deactivate === ( 'inactive' === $old ) ) { return array( 'skipped' => array(), 'changed' => false ); }
        $regs = b2b_company_registration_table(); $meetings = b2b_meeting_table();
        $events = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT event_id FROM $regs WHERE company_id = %d AND status IN ('active','paused') UNION SELECT event_id FROM $meetings WHERE (sender_company_id = %d OR receiver_company_id = %d) AND status IN ('pending','accepted')", $company_id, $company_id, $company_id ) ) );
        if ( $wpdb->last_error ) { return new WP_Error( 'storage', __( 'Could not read company registrations.', 'eventexpo' ) ); }
        sort( $events, SORT_NUMERIC );
        $result = b2b_with_company_event_locks( $events, function () use ( $wpdb, $company_id, $deactivate, $reason, $actor, $owner, $old, $regs, $events ) {
            $cancelled = array(); $skipped = array();
            if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'storage', __( 'Could not start the account change.', 'eventexpo' ) ); }
            $GLOBALS['b2b_changing_company_access'] = true;
            try {
                update_user_meta( $owner->ID, 'account_status', $deactivate ? 'inactive' : 'approved' );
                if ( get_user_meta( $owner->ID, 'account_status', true ) !== ( $deactivate ? 'inactive' : 'approved' ) ) { throw new RuntimeException( __( 'Account status could not be saved.', 'eventexpo' ) ); }
                if ( $deactivate ) {
                    if ( false === $wpdb->query( $wpdb->prepare( "UPDATE $regs SET status = 'paused', active_company_id = NULL WHERE company_id = %d AND status = 'active'", $company_id ) ) ) { throw new RuntimeException( __( 'Registrations could not be paused.', 'eventexpo' ) ); }
                    foreach ( $events as $event ) {
                        $ids = b2b_cancel_event_meetings( $event, $company_id, $actor, __( 'Company account deactivated.', 'eventexpo' ), false );
                        if ( is_wp_error( $ids ) ) { throw new RuntimeException( $ids->get_error_message() ); }
                        $cancelled = array_merge( $cancelled, $ids );
                    }
                } else {
                    $paused = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $regs WHERE company_id = %d AND status = 'paused' ORDER BY registered_at, id", $company_id ) );
                    if ( $wpdb->last_error ) { throw new RuntimeException( __( 'Registrations could not be read.', 'eventexpo' ) ); }
                    foreach ( $paused as $row ) {
                        $event = (int) $row->event_id;
                        $status = b2b_get_event_status( $event );
                        $why = ! in_array( $status, array( 'published', 'in_progress' ), true ) ? __( 'Event is cancelled, over or unpublished.', 'eventexpo' ) : '';
                        if ( ! $why && b2b_get_active_registration( $event, $company_id ) ) { $why = __( 'Company already has an active registration.', 'eventexpo' ); }
                        if ( ! $why && 0 === b2b_event_places_left( $event ) ) { $why = __( 'Event is full.', 'eventexpo' ); }
                        if ( $why ) { $skipped[] = array( 'event_id' => $event, 'reason' => $why ); continue; }
                        if ( 1 !== $wpdb->update( $regs, array( 'status' => 'active', 'active_company_id' => $company_id ), array( 'id' => $row->id, 'status' => 'paused' ) ) ) { throw new RuntimeException( __( 'Registration could not be restored.', 'eventexpo' ) ); }
                    }
                }
                b2b_sync_company_account( $company_id );
                if ( get_post_meta( $company_id, '_b2b_account_status', true ) !== ( $deactivate ? 'deactivated' : 'active' ) ) { throw new RuntimeException( __( 'Company status could not be saved.', 'eventexpo' ) ); }
                $history = array( 'action' => $deactivate ? 'deactivated' : 'reactivated', 'actor' => $actor,
                    'at' => current_time( 'mysql', true ), 'reason' => $reason, 'previous_status' => $old, 'skipped' => $skipped );
                if ( ! add_post_meta( $company_id, '_b2b_access_history', $history ) ) { throw new RuntimeException( __( 'History could not be saved.', 'eventexpo' ) ); }
                if ( false === $wpdb->query( 'COMMIT' ) ) { throw new RuntimeException( __( 'Account change could not be committed.', 'eventexpo' ) ); }
            } catch ( Throwable $error ) {
                $wpdb->query( 'ROLLBACK' );
                clean_user_cache( $owner->ID ); clean_post_cache( $company_id );
                return new WP_Error( 'storage', $error->getMessage() );
            } finally { $GLOBALS['b2b_changing_company_access'] = false; }
            if ( $deactivate ) { WP_Session_Tokens::get_instance( $owner->ID )->destroy_all(); }
            if ( function_exists( 'UM' ) ) { UM()->common()->users()->remove_cache( $owner->ID ); }
            foreach ( $cancelled as $id ) { b2b_notify_meeting( b2b_get_meeting( $id ), 'cancel', $owner->ID ); }
        $sent = b2b_with_user_locale( $owner->ID, function () use ( $owner, $deactivate, $reason ) {
            $subject = $deactivate ? __( 'Your account was deactivated', 'eventexpo' ) : __( 'Your account is active again', 'eventexpo' );
            $body = $subject . '. ' . ( $deactivate ? __( 'Your event registrations are paused and future meetings have been cancelled.', 'eventexpo' ) : __( 'Eligible event registrations have been restored. Cancelled meetings are not restored.', 'eventexpo' ) );
            if ( $reason ) { $body .= sprintf( __( "\n\nReason: %s", 'eventexpo' ), $reason ); }
            return b2b_send_company_email( $owner->ID, $subject, $body . '

' . __( 'Contact: info@eventexpo.ba', 'eventexpo' ), 'company_access' );
        } );
            b2b_clear_admin_overview();
            do_action( 'b2b_company_access_changed', $company_id, $deactivate, $skipped );
            return array( 'changed' => true, 'skipped' => $skipped );
        } );
        return $result;
    } );
}

/** Intercept UM's status write so its own admin screen uses the same atomic service. */
add_filter( 'update_user_metadata', function ( $check, $user_id, $key, $value ) {
    if ( null !== $check || 'account_status' !== $key || ! empty( $GLOBALS['b2b_changing_company_access'] ) ) { return $check; }
    $company = b2b_get_user_company_id( $user_id );
    if ( ! $company || ( 'inactive' !== $value && 'inactive' !== get_user_meta( $user_id, $key, true ) ) ) { return $check; }
    if ( ! in_array( $value, array( 'inactive', 'approved' ), true ) ) { return false; }
    $result = b2b_set_company_access( $company, 'inactive' === $value );
    if ( current_user_can( 'manage_options' ) ) { b2b_store_access_notice( array( $company => $result ) ); }
    return ! is_wp_error( $result );
}, 10, 4 );

/** Defence in depth for native login, application passwords and stale sessions. */
function b2b_refuse_inactive_auth( $user ) {
    if ( $user instanceof WP_User && 'inactive' === get_user_meta( $user->ID, 'account_status', true ) && b2b_get_user_company_id( $user->ID ) ) {
        return new WP_Error( 'inactive', __( 'Your company account is deactivated. Contact info@eventexpo.ba.', 'eventexpo' ) );
    }
    return $user;
}
add_filter( 'authenticate', 'b2b_refuse_inactive_auth', 100 );
add_filter( 'wp_authenticate_user', 'b2b_refuse_inactive_auth', 100 );
add_filter( 'determine_current_user', function ( $id ) {
    return $id && 'inactive' === get_user_meta( $id, 'account_status', true ) && b2b_get_user_company_id( $id ) ? 0 : $id;
}, 100 );

// UM may queue its own status email after the intercepted write. The service
// already sends the account notice with the administrator's reason and contact.
add_filter( 'um_disable_email_notification_sending', function ( $disabled, $email, $template, $args ) {
    if ( $disabled || ! in_array( $template, array( 'inactive_email', 'welcome_email' ), true ) ) { return $disabled; }
    $user = ! empty( $args['fetch_user_id'] ) ? get_userdata( (int) $args['fetch_user_id'] ) : get_user_by( 'email', $email );
    $company = $user ? b2b_get_user_company_id( $user->ID ) : 0;
    if ( ! $company ) { return $disabled; }
    $history = get_post_meta( $company, '_b2b_access_history' );
    $last = $history ? end( $history ) : array();
    return 'inactive_email' === $template || ( 'reactivated' === ( $last['action'] ?? '' ) );
}, 10, 4 );
