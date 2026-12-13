<?php
/** Local company review integration checks, with disposable accounts and intercepted mail. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local WP-CLI tests only.' ); }
$check = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } WP_CLI::log( 'PASS: ' . $label ); };
global $wpdb;
$users = array(); $companies = array(); $mail = array(); $admin = get_user_by( 'login', 'localadmin' )->ID;
$capture = static function ( $pre, $args ) use ( &$mail ) { $mail[] = $args; return true; };
add_filter( 'pre_wp_mail', $capture, 99, 2 );
$new_user = static function ( $profile = true, $enroll = true ) use ( &$users, &$companies ) {
    $tag = wp_generate_uuid4();
    $id = wp_insert_user( array( 'user_login' => 'ee-review-' . $tag, 'user_email' => 'ee-review-' . $tag . '@example.com', 'role' => B2B_COMPANY_ROLE, 'user_pass' => wp_generate_password() ) );
    $users[] = $id; update_user_meta( $id, 'company_name', 'Review fixture ' . $tag ); update_user_meta( $id, 'account_status', 'awaiting_email_confirmation' );
    if ( $enroll ) { b2b_enroll_company_application( $id ); }
    if ( $profile ) { $company = b2b_create_company_after_registration( $id ); $companies[] = $company; }
    update_user_meta( $id, 'account_secret_hash', str_repeat( substr( md5( $tag ), 0, 1 ), 40 ) ); update_user_meta( $id, 'account_secret_hash_expiry', time() + HOUR_IN_SECONDS );
    return $id;
};
$verify = static function ( $user ) { $_REQUEST['hash'] = get_user_meta( $user, 'account_secret_hash', true ); return b2b_confirm_company_email( $user ); };
try {
    wp_set_current_user( $admin );
    $u = $new_user(); $c = b2b_get_user_company_id( $u );
    $check( 'pending_email' === b2b_company_application_state( $u ) && ! b2b_company_account_has_access( $u ), 'signup enrolls an application with access blocked' );
    $check( is_wp_error( b2b_review_company_application( $c, 'approve' ) ) && is_wp_error( b2b_set_company_access( $c, false ) ), 'approval and reactivation cannot bypass email verification' );
    $check( false === update_user_meta( $u, '_b2b_application_state', 'approved' ) && false === update_user_meta( $u, '_b2b_email_verified_at', '2026-01-01 00:00:00' ) && false === delete_user_meta( $u, 'account_status' ), 'ordinary metadata writes cannot forge a decision or verification evidence' );
    $_REQUEST['hash'] = 'invalid';
    $check( is_wp_error( b2b_confirm_company_email( $u ) ), 'invalid email token is refused' );
    update_user_meta( $u, 'account_secret_hash_expiry', time() - 1 ); $_REQUEST['hash'] = get_user_meta( $u, 'account_secret_hash', true );
    $check( is_wp_error( b2b_confirm_company_email( $u ) ), 'expired email token is refused' ); update_user_meta( $u, 'account_secret_hash_expiry', time() + HOUR_IN_SECONDS );
    $mail = array(); $token = $_REQUEST['hash'];
    $check( true === $verify( $u ) && 'pending' === b2b_company_application_state( $u ) && 'awaiting_admin_review' === get_user_meta( $u, 'account_status', true ) && 'awaiting_admin_review' === b2b_company_account_status( $c ), 'verification queues review and synchronizes both statuses' );
    $check( 2 === count( $mail ) && get_option( 'admin_email' ) === $mail[1]['to'] && false !== strpos( $mail[1]['message'], b2b_company_admin_url( $c ) ), 'verification notifies the company and configured admin with a detail link' );
    $_REQUEST['hash'] = $token; b2b_confirm_company_email( $u );
    $check( 2 === count( $mail ) && ! get_user_meta( $u, 'account_secret_hash', true ), 'verification consumes its link and replay sends no duplicate notices' );
    $check( ! b2b_company_account_has_access( $u ) && ! b2b_user_is_company( $u ) && is_wp_error( b2b_refuse_unapproved_company_auth( get_userdata( $u ) ) ), 'pending account cannot authenticate or use company services' );
    wp_set_current_user( $u );
    $check( is_wp_error( b2b_review_company_application( $c, 'approve' ) ) && false === update_user_meta( $u, 'account_status', 'approved' ), 'company cannot approve itself through service or UM status write' );
    wp_set_current_user( $admin );
    $check( is_wp_error( b2b_review_company_application( $c, 'reject', '  ' ) ) && false === update_user_meta( $u, 'account_status', 'rejected' ), 'rejection requires a reason and cannot bypass the review service' );
    $before = count( $mail );
    $result = b2b_review_company_application( $c, 'reject', 'Company information could not be verified.' );
    $check( ! is_wp_error( $result ) && 'rejected' === b2b_company_application_state( $u ) && 'rejected' === get_user_meta( $u, 'account_status', true ) && ! b2b_company_account_has_access( $u ), 'rejection retains the application and blocks access' );
    $check( $before + 1 === count( $mail ) && false !== strpos( end( $mail )['message'], 'Company information could not be verified.' ) && in_array( 'From: EventExpo B2B <info@eventexpo.ba>', end( $mail )['headers'], true ), 'rejection email includes the required reason and contact sender' );
    $history = get_post_meta( $c, '_b2b_access_history' );
    $check( 1 === count( $history ) && $admin === $history[0]['actor'] && 'rejected' === $history[0]['action'] && $history[0]['at'], 'history records the actor, rejection and timestamp' );
    b2b_review_company_application( $c, 'reject', 'Repeated rejection' );
    $check( $before + 1 === count( $mail ) && 1 === count( get_post_meta( $c, '_b2b_access_history' ) ), 'repeated rejection is idempotent' );
    $check( is_wp_error( b2b_review_company_application( $c, 'approve' ) ), 'rejected application must be reopened before approval' );
    b2b_review_company_application( $c, 'reopen', 'Reconsidered' );
    $check( 'pending' === b2b_company_application_state( $u ) && ! b2b_company_account_has_access( $u ), 'reopened application remains blocked while awaiting review' );
    $before = count( $mail ); $fail = static function ( $check, $id, $key ) { return '_b2b_access_history' === $key ? false : $check; };
    add_filter( 'add_post_metadata', $fail, 10, 3 ); $failed = b2b_review_company_application( $c, 'approve' ); remove_filter( 'add_post_metadata', $fail, 10 );
    $check( is_wp_error( $failed ) && 'pending' === b2b_company_application_state( $u ) && 'awaiting_admin_review' === get_user_meta( $u, 'account_status', true ) && $before === count( $mail ), 'failed history write rolls back decision and status and sends no email' );
    $check( UM()->common()->users()->set_status( $u, 'approved' ) && b2b_company_account_has_access( $u ) && 'active' === get_post_meta( $c, '_b2b_account_status', true ), 'UM approval uses the shared service and grants access to verified owner' );
    $check( $before + 1 === count( $mail ) && false !== strpos( end( $mail )['message'], 'log in' ), 'approval sends one email with a login link' );
    b2b_review_company_application( $c, 'approve' );
    $check( $before + 1 === count( $mail ) && 3 === count( get_post_meta( $c, '_b2b_access_history' ) ), 'repeated approval produces no duplicate history or mail' );
    $check( ! is_wp_error( b2b_set_company_access( $c, true ) ) && ! b2b_company_account_has_access( $u ) && ! is_wp_error( b2b_set_company_access( $c, false ) ) && b2b_company_account_has_access( $u ), 'deactivation and reactivation still work for approved accounts' );
    $check( apply_filters( 'um_disable_email_notification_sending', false, get_userdata( $u )->user_email, 'approved_email', array( 'fetch_user_id' => $u ) ) && ! apply_filters( 'um_disable_email_notification_sending', false, get_userdata( $u )->user_email, 'checkmail_email', array( 'fetch_user_id' => $u ) ), 'duplicate UM review mail is suppressed while verification email is retained' );
    $missing = $new_user( false ); $verify( $missing );
    $check( is_wp_error( b2b_review_company_application( 0, 'approve' ) ), 'missing company profile cannot be approved' );
    $retried = b2b_retry_company_application_setup( $missing ); $mc = b2b_get_user_company_id( $missing ); $companies[] = $mc;
    $check( ! is_wp_error( $retried ) && $mc && 'awaiting_admin_review' === b2b_company_account_status( $mc ) && ! b2b_company_account_has_access( $missing ), 'admin retry creates missing company without approving it' );
    $check( is_wp_error( b2b_retry_company_application_setup( $missing ) ), 'repeated setup retry does not duplicate company or review alert' );
    $legacy = $new_user( true, false ); $lc = b2b_get_user_company_id( $legacy );
    // Simulate an already activated account and a pre-existing unverified account.
    b2b_with_review_writes( function () use ( $legacy ) { update_user_meta( $legacy, 'account_status', 'approved' ); } );
    $unverified = $new_user( true, false );
    delete_option( 'b2b_company_approval_version' ); b2b_setup_company_approval();
    $check( '' === b2b_company_application_state( $legacy ) && b2b_company_account_has_access( $legacy ) && 'pending_email' === b2b_company_application_state( $unverified ), 'migration preserves active companies and enrolls existing unverified accounts' );
    $before = get_user_meta( $unverified, 'account_secret_hash', true ); $verify( $unverified );
    $check( $before && 'pending' === b2b_company_application_state( $unverified ), 'pre-migration email links still verify into review' );
    $rejected = $new_user(); $verify( $rejected ); $rc = b2b_get_user_company_id( $rejected ); b2b_review_company_application( $rc, 'reject', 'Rejected fixture' );
    foreach ( array( $unverified, $rejected ) as $id ) { update_user_meta( $id, 'b2b_signup_version', '2' ); wp_update_user( array( 'ID' => $id, 'user_registered' => gmdate( 'Y-m-d H:i:s', time() - 9 * DAY_IN_SECONDS ) ) ); }
    b2b_cleanup_unverified_accounts();
    $check( get_userdata( $unverified ) && get_userdata( $rejected ), 'cleanup retains old pending reviews and rejected accounts' );
    $mail_failure = $new_user(); $verify( $mail_failure ); $fc = b2b_get_user_company_id( $mail_failure );
    add_filter( 'pre_wp_mail', '__return_false', 100 ); $result = b2b_review_company_application( $fc, 'approve' ); remove_filter( 'pre_wp_mail', '__return_false', 100 );
    $check( ! is_wp_error( $result ) && $result['mail_failed'] && b2b_company_account_has_access( $mail_failure ), 'mail failure is reported without reversing an approved decision' );
    $imported = $new_user( true, false ); $ic = b2b_get_user_company_id( $imported );
    update_user_meta( $imported, 'account_status', 'rejected' ); b2b_enroll_company_application( $imported );
    $reopened = b2b_review_company_application( $ic, 'reopen' );
    $check( ! is_wp_error( $reopened ) && 'pending_email' === b2b_company_application_state( $imported ) && get_user_meta( $imported, 'account_secret_hash', true ) && ! b2b_company_account_has_access( $imported ), 'reopening imported rejection requires verification when no evidence exists' );
    $verify( $imported );
    $check( 'pending' === b2b_company_application_state( $imported ), 'new verification link moves reopened imported account into review' );
    $protected = $new_user(); $pc = b2b_get_user_company_id( $protected ); get_userdata( $protected )->set_role( 'administrator' );
    $check( is_wp_error( b2b_review_company_application( $pc, 'approve' ) ) && is_wp_error( b2b_review_company_application( $pc, 'reject', 'Denied' ) ), 'administrator accounts are protected from review actions' );
    $figures = b2b_admin_overview_figures();
    $check( $figures['review'] === b2b_company_pending_review_count(), 'overview and company queue show the same awaiting-review count' );
} finally {
    $_REQUEST = array(); wp_set_current_user( $admin ); require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $companies as $id ) { if ( $id ) { wp_delete_post( $id, true ); } }
    foreach ( $users as $id ) { wp_delete_user( $id ); }
    delete_transient( 'b2b_access_notice_' . $admin ); remove_filter( 'pre_wp_mail', $capture, 99 ); b2b_clear_admin_overview();
}
