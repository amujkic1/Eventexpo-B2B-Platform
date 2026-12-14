<?php
/** Verified email + an explicit administrator decision are required for public company signup. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_is_company_account( $user_id ) {
    $user = get_userdata( $user_id );
    return $user && ( in_array( B2B_COMPANY_ROLE, (array) $user->roles, true ) || b2b_get_user_company_id( $user_id ) );
}
function b2b_company_application_state( $user_id ) {
    return (string) get_user_meta( $user_id, '_b2b_application_state', true );
}
function b2b_company_account_has_access( $user_id ) {
    if ( user_can( $user_id, 'manage_options' ) || ! b2b_is_company_account( $user_id ) ) { return true; }
    if ( get_user_meta( $user_id, '_um_registration_in_progress', true ) ) { return false; }
    $status = get_user_meta( $user_id, 'account_status', true );
    $state = b2b_company_application_state( $user_id );
    return in_array( $status, array( '', 'approved' ), true )
        && ( '' === $state || ( 'approved' === $state && get_user_meta( $user_id, '_b2b_email_verified_at', true ) ) );
}
function b2b_with_review_writes( callable $callback ) {
    $previous = $GLOBALS['b2b_changing_company_review'] ?? false;
    $GLOBALS['b2b_changing_company_review'] = true;
    try { return $callback(); } finally { $GLOBALS['b2b_changing_company_review'] = $previous; }
}
function b2b_review_meta( $user_id, $key, $value ) {
    update_user_meta( $user_id, $key, $value );
    if ( (string) get_user_meta( $user_id, $key, true ) !== (string) $value ) { throw new RuntimeException( __( 'The review record could not be saved.', 'eventexpo' ) ); }
}
function b2b_review_status( $user_id, $status ) {
    if ( function_exists( 'UM' ) ) { UM()->common()->users()->set_status( $user_id, $status ); }
    else { update_user_meta( $user_id, 'account_status', $status ); }
    if ( $status !== get_user_meta( $user_id, 'account_status', true ) ) { throw new RuntimeException( __( 'The account status could not be saved.', 'eventexpo' ) ); }
}
/** A stable owner lock also covers verification while a missing company is being repaired. */
function b2b_with_company_review_lock( $user_id, callable $callback ) {
    return b2b_with_company_access_lock( -$user_id, function () use ( $user_id, $callback ) {
        clean_user_cache( $user_id );
        $company = b2b_get_user_company_id( $user_id );
        return $company ? b2b_with_company_access_lock( $company, function () use ( $callback, $company ) { return $callback( $company ); } ) : $callback( 0 );
    } );
}
function b2b_enroll_company_application( $user_id ) {
    if ( ! b2b_is_company_account( $user_id ) || user_can( $user_id, 'manage_options' ) || b2b_company_application_state( $user_id ) ) { return false; }
    return b2b_with_company_review_lock( $user_id, function () use ( $user_id ) {
        if ( b2b_company_application_state( $user_id ) ) { return false; }
        b2b_with_review_writes( function () use ( $user_id ) {
            b2b_review_meta( $user_id, '_b2b_application_state', 'rejected' === get_user_meta( $user_id, 'account_status', true ) ? 'rejected' : 'pending_email' );
        } );
        return true;
    } );
}
// Enroll public UM signups as soon as WordPress has saved the account, before UM can approve it.
add_action( 'user_register', function ( $user_id ) {
    if ( get_user_meta( $user_id, '_um_registration_in_progress', true ) ) { b2b_enroll_company_application( $user_id ); }
}, 1 );
add_action( 'um_registration_complete', 'b2b_enroll_company_application', 1 );

/** Versioned enrollment of pre-existing unactivated accounts; activated/deactivated owners stay as they are. */
function b2b_setup_company_approval() {
    if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'UM' ) || 1 === (int) get_option( 'b2b_company_approval_version' ) ) { return; }
    global $wpdb;
    $last_id = 0;
    do {
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT u.ID FROM $wpdb->users u INNER JOIN $wpdb->usermeta m ON m.user_id=u.ID AND m.meta_key='account_status' WHERE u.ID>%d AND m.meta_value IN ('awaiting_email_confirmation','awaiting_admin_review','rejected') ORDER BY u.ID LIMIT 100", $last_id ) );
        if ( $wpdb->last_error ) { return; }
        foreach ( $ids as $id ) {
            $last_id = (int) $id;
            if ( ! b2b_is_company_account( $id ) || user_can( $id, 'manage_options' ) ) { continue; }
            $result = b2b_with_company_review_lock( $id, function ( $company ) use ( $id ) {
                $old = get_user_meta( $id, 'account_status', true );
                $state = b2b_company_application_state( $id );
                if ( ! $state ) { b2b_enroll_company_application( $id ); $state = b2b_company_application_state( $id ); }
                // Imported review accounts need proof of email ownership. This also resumes interrupted setup.
                if ( 'awaiting_admin_review' === $old && 'pending_email' === $state ) {
                    b2b_with_review_writes( function () use ( $id ) { b2b_review_status( $id, 'awaiting_email_confirmation' ); } );
                    UM()->common()->users()->send_activation( $id, true );
                }
                if ( $company ) { b2b_sync_company_account( $company ); }
                return true;
            } );
            if ( is_wp_error( $result ) ) { return; }
        }
    } while ( count( $ids ) === 100 );
    update_option( 'b2b_company_approval_version', 1, false );
}
add_action( 'admin_init', 'b2b_setup_company_approval', 6 );

/** Recheck the validated UM token under the company lock, consume it and queue review exactly once. */
function b2b_confirm_company_email( $user_id ) {
    if ( ! b2b_is_company_account( $user_id ) || user_can( $user_id, 'manage_options' ) ) { return; }
    return b2b_with_company_review_lock( $user_id, function ( $company ) use ( $user_id ) {
        global $wpdb;
        clean_user_cache( $user_id );
        $hash = get_user_meta( $user_id, 'account_secret_hash', true );
        $submitted = isset( $_REQUEST['hash'] ) && is_string( $_REQUEST['hash'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['hash'] ) ) : '';
        $expiry = (int) get_user_meta( $user_id, 'account_secret_hash_expiry', true );
        if ( ! $hash || ! hash_equals( strtolower( $hash ), strtolower( $submitted ) ) || ( $expiry && $expiry < time() ) ) { return new WP_Error( 'verification', __( 'The email verification link is invalid or expired.', 'eventexpo' ) ); }
        if ( ! b2b_company_application_state( $user_id ) && 'awaiting_email_confirmation' === get_user_meta( $user_id, 'account_status', true ) ) { b2b_enroll_company_application( $user_id ); }
        if ( 'pending_email' !== b2b_company_application_state( $user_id ) ) { return; }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'storage', __( 'Could not start email verification.', 'eventexpo' ) ); }
        try {
            b2b_with_review_writes( function () use ( $user_id ) {
                b2b_review_meta( $user_id, '_b2b_email_verified_at', current_time( 'mysql', true ) );
                b2b_review_meta( $user_id, '_b2b_application_state', 'pending' );
                b2b_review_status( $user_id, 'awaiting_admin_review' );
                delete_user_meta( $user_id, 'account_secret_hash' ); delete_user_meta( $user_id, 'account_secret_hash_expiry' );
                if ( get_user_meta( $user_id, 'account_secret_hash', true ) ) { throw new RuntimeException( __( 'The verification link could not be consumed.', 'eventexpo' ) ); }
            } );
            if ( $company ) { b2b_sync_company_account( $company ); }
            if ( false === $wpdb->query( 'COMMIT' ) ) { throw new RuntimeException( __( 'Email verification could not be committed.', 'eventexpo' ) ); }
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' ); clean_user_cache( $user_id ); if ( $company ) { clean_post_cache( $company ); }
            return new WP_Error( 'storage', $error->getMessage() );
        }
        WP_Session_Tokens::get_instance( $user_id )->destroy_all();
        UM()->common()->users()->remove_cache( $user_id );
        b2b_with_user_locale( $user_id, function () use ( $user_id ) {
        b2b_send_company_email( $user_id, __( 'Your account is awaiting review', 'eventexpo' ), __( 'Your email is verified. Your company account is awaiting administrator approval. We will email you when a decision is made.', 'eventexpo' ) . "\n\n" . __( 'Contact: info@eventexpo.ba', 'eventexpo' ), 'company_review_pending' );
        } );
        if ( $company ) { b2b_notify_company_ready_for_review( $user_id, $company ); }
        return true;
    } );
}
add_action( 'um_approve_user_on_email_confirmation', 'b2b_confirm_company_email', 1 );
// Compatibility with UM versions before the pre-approval hook. Access still requires an explicit decision.
add_action( 'um_after_email_confirmation', 'b2b_confirm_company_email', 1 );
add_filter( 'um_after_email_confirmation_redirect', function ( $url, $user_id ) {
    return b2b_company_application_state( $user_id ) ? add_query_arg( 'b2b_review', get_user_meta( $user_id, '_b2b_email_verified_at', true ) ? 'pending' : 'verification_failed', b2b_event_login_url( '' ) ) : $url;
}, 20, 2 );

function b2b_notify_company_ready_for_review( $user_id, $company_id ) {
    $admin = get_user_by( 'email', get_option( 'admin_email' ) );
    return b2b_with_user_locale( $admin ? $admin->ID : 0, function () use ( $user_id, $company_id ) {
    $sent = false;
    try {
        $sent = wp_mail( get_option( 'admin_email' ), __( 'EventExpo B2B: company awaiting review', 'eventexpo' ),
            __( 'A verified company application is ready for review:', 'eventexpo' ) . ' ' . b2b_notification_event_title( $company_id ) . "\n\n" . b2b_company_admin_url( $company_id ),
            array( 'From: EventExpo B2B <info@eventexpo.ba>', 'Content-Type: text/plain; charset=UTF-8' ) );
    } catch ( Throwable $error ) { $sent = false; }
    if ( ! $sent ) { error_log( sprintf( 'EventExpo review: user=%d context=admin_review_ready error=mail_failed', $user_id ) ); }
    return (bool) $sent;
    } );
}

/** One shared, idempotent review service. All state changes and history commit together. */
function b2b_review_company_application( $company_id, $action, $reason = '', $actor = null ) {
    $actor = null === $actor ? get_current_user_id() : (int) $actor;
    $owner = b2b_company_owner( $company_id );
    if ( ! user_can( $actor, 'manage_options' ) || ! $owner || user_can( $owner, 'manage_options' ) ) { return new WP_Error( 'forbidden', __( 'Only administrators can review company applications. Administrator accounts are protected.', 'eventexpo' ) ); }
    if ( ! in_array( $action, array( 'approve', 'reject', 'reopen' ), true ) ) { return new WP_Error( 'action', __( 'Invalid review action.', 'eventexpo' ) ); }
    $reason = sanitize_textarea_field( $reason );
    if ( mb_strlen( $reason ) > 1000 || ( 'reject' === $action && '' === trim( $reason ) ) ) { return new WP_Error( 'reason', __( 'Rejection requires a reason of up to 1,000 characters.', 'eventexpo' ) ); }
    return b2b_with_company_review_lock( $owner->ID, function ( $locked_company ) use ( $owner, $company_id, $action, $reason, $actor ) {
        if ( (int) $locked_company !== (int) $company_id ) { return new WP_Error( 'owner', __( 'Company ownership changed. Reload and review the application again.', 'eventexpo' ) ); }
        global $wpdb;
        clean_user_cache( $owner->ID ); clean_post_cache( $company_id );
        $state = b2b_company_application_state( $owner->ID );
        $verified = (bool) get_user_meta( $owner->ID, '_b2b_email_verified_at', true );
        $target = array( 'approve' => 'approved', 'reject' => 'rejected', 'reopen' => $verified ? 'pending' : 'pending_email' )[ $action ];
        if ( $state === $target ) { return array( 'changed' => false, 'skipped' => array(), 'mail_failed' => false ); }
        if ( ( 'reopen' === $action && 'rejected' !== $state ) || ( 'reopen' !== $action && ( 'pending' !== $state || ! $verified ) ) ) { return new WP_Error( 'state', __( 'This application is not eligible for this action. Email verification and an open review are required before approval or rejection.', 'eventexpo' ) ); }
        $old = get_user_meta( $owner->ID, 'account_status', true );
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'storage', __( 'Could not start the review.', 'eventexpo' ) ); }
        try {
            b2b_with_review_writes( function () use ( $owner, $target ) {
                b2b_review_meta( $owner->ID, '_b2b_application_state', $target );
                b2b_review_status( $owner->ID, array( 'approved' => 'approved', 'rejected' => 'rejected', 'pending' => 'awaiting_admin_review', 'pending_email' => 'awaiting_email_confirmation' )[ $target ] );
            } );
            b2b_sync_company_account( $company_id );
            $expected = array( 'approved' => 'active', 'rejected' => 'rejected', 'pending' => 'awaiting_admin_review', 'pending_email' => 'awaiting_email_confirmation' )[ $target ];
            if ( $expected !== get_post_meta( $company_id, '_b2b_account_status', true ) ) { throw new RuntimeException( __( 'The company status could not be saved.', 'eventexpo' ) ); }
            if ( ! add_post_meta( $company_id, '_b2b_access_history', array( 'action' => array( 'approve' => 'approved', 'reject' => 'rejected', 'reopen' => 'review reopened' )[ $action ], 'actor' => $actor, 'at' => current_time( 'mysql', true ), 'reason' => $reason, 'previous_status' => $old, 'skipped' => array() ) ) ) { throw new RuntimeException( __( 'Review history could not be saved.', 'eventexpo' ) ); }
            if ( false === $wpdb->query( 'COMMIT' ) ) { throw new RuntimeException( __( 'The review could not be committed.', 'eventexpo' ) ); }
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' ); clean_user_cache( $owner->ID ); clean_post_cache( $company_id );
            if ( function_exists( 'UM' ) ) { UM()->common()->users()->remove_cache( $owner->ID ); }
            return new WP_Error( 'storage', $error->getMessage() );
        }
        if ( function_exists( 'UM' ) ) { UM()->common()->users()->remove_cache( $owner->ID ); }
        if ( 'approved' !== $target ) { WP_Session_Tokens::get_instance( $owner->ID )->destroy_all(); }
        $sent = b2b_with_user_locale( $owner->ID, function () use ( $owner, $action, $reason ) {
        $subject = array( 'approve' => __( 'Your company account is approved', 'eventexpo' ), 'reject' => __( 'Your company application was rejected', 'eventexpo' ), 'reopen' => __( 'Your company application is under review again', 'eventexpo' ) )[ $action ];
        $body = 'approve' === $action ? __( 'Your company account is approved. You can now log in:', 'eventexpo' ) . ' ' . b2b_event_login_url( '' )
            : ( 'reject' === $action ? __( 'Your application was not approved.

Reason:', 'eventexpo' ) . ' ' . $reason : __( 'Your application has been reopened. We will email you when a decision is made.', 'eventexpo' ) );
        return b2b_send_company_email( $owner->ID, $subject, $body . '

' . __( 'Contact: info@eventexpo.ba', 'eventexpo' ), 'company_review_' . $action );
        } );
        if ( 'pending_email' === $target && function_exists( 'UM' ) ) { UM()->common()->users()->send_activation( $owner->ID, true ); }
        b2b_clear_admin_overview();
        return array( 'changed' => true, 'skipped' => array(), 'mail_failed' => ! $sent );
    } );
}

/** Protect the explicit decision and verification evidence from ordinary profile/meta updates. */
function b2b_guard_company_review_meta( $check, $user_id, $key, $value = null ) {
    if ( null !== $check || ! empty( $GLOBALS['b2b_changing_company_review'] ) ) { return $check; }
    if ( in_array( $key, array( '_b2b_application_state', '_b2b_email_verified_at' ), true ) ) { return false; }
    if ( 'account_status' !== $key || ! b2b_is_company_account( $user_id ) || user_can( $user_id, 'manage_options' ) ) { return $check; }
    $state = b2b_company_application_state( $user_id );
    $old = get_user_meta( $user_id, 'account_status', true );
    if ( ! $state && 'approved' === $value && 'awaiting_email_confirmation' === $old ) { b2b_enroll_company_application( $user_id ); $state = b2b_company_application_state( $user_id ); }
    if ( ! $state ) { return $check; }
    if ( 'approved' === $state ) { return in_array( $value, array( 'approved', 'inactive' ), true ) ? $check : false; }
    $expected = array( 'pending_email' => 'awaiting_email_confirmation', 'pending' => 'awaiting_admin_review', 'rejected' => 'rejected' )[ $state ] ?? '';
    if ( $expected === $value ) { return $check; }
    if ( 'approved' === $value && 'pending' === $state && current_user_can( 'manage_options' ) ) {
        $result = b2b_review_company_application( b2b_get_user_company_id( $user_id ), 'approve' );
        b2b_store_review_notice( array( b2b_get_user_company_id( $user_id ) => $result ) );
        return ! is_wp_error( $result );
    }
    return false;
}
add_filter( 'update_user_metadata', 'b2b_guard_company_review_meta', 5, 4 );
add_filter( 'add_user_metadata', 'b2b_guard_company_review_meta', 5, 4 );
add_filter( 'delete_user_metadata', function ( $check, $user_id, $key ) {
    return empty( $GLOBALS['b2b_changing_company_review'] ) && ( in_array( $key, array( '_b2b_application_state', '_b2b_email_verified_at' ), true ) || ( 'account_status' === $key && b2b_company_application_state( $user_id ) ) ) ? false : $check;
}, 5, 3 );
function b2b_refuse_unapproved_company_auth( $user ) {
    if ( ! $user instanceof WP_User || b2b_company_account_has_access( $user->ID ) ) { return $user; }
    $state = b2b_company_application_state( $user->ID );
    $status = get_user_meta( $user->ID, 'account_status', true );
    $message = __( 'Your company account is awaiting administrator approval. We will email you when a decision is made.', 'eventexpo' );
    if ( 'pending_email' === $state || 'awaiting_email_confirmation' === $status ) { $message = __( 'Your company account is awaiting email verification. Open the verification link in your email, then wait for administrator approval.', 'eventexpo' ); }
    if ( 'rejected' === $state || 'rejected' === $status ) { $message = __( 'Your company application was rejected. Check your email for the reason or contact info@eventexpo.ba.', 'eventexpo' ); }
    if ( 'inactive' === $status ) { $message = __( 'Your company account is deactivated. Contact info@eventexpo.ba.', 'eventexpo' ); }
    return new WP_Error( 'company_approval', $message );
}
add_filter( 'authenticate', 'b2b_refuse_unapproved_company_auth', 110 );
add_filter( 'wp_authenticate_user', 'b2b_refuse_unapproved_company_auth', 110 );
add_filter( 'determine_current_user', function ( $id ) { return $id && ! b2b_company_account_has_access( $id ) ? 0 : $id; }, 110 );
add_filter( 'send_auth_cookies', function ( $send, $expire, $expiration, $user_id ) { return $send && b2b_company_account_has_access( $user_id ); }, 20, 4 );
// Company workflow emails are owned by this module; UM still sends activation and reset emails.
add_filter( 'um_disable_email_notification_sending', function ( $disabled, $email, $template, $args ) {
    if ( $disabled ) { return true; }
    $user = ! empty( $args['fetch_user_id'] ) ? get_userdata( (int) $args['fetch_user_id'] ) : get_user_by( 'email', $email );
    if ( ! $user || ! b2b_company_application_state( $user->ID ) ) { return $disabled; }
    return in_array( $template, array( 'welcome_email', 'approved_email', 'rejected_email', 'pending_email', 'notification_review', 'notification_new_user' ), true );
}, 20, 4 );
