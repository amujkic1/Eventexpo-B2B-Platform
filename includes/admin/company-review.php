<?php
/** Company application review in the existing administrator database. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_company_review_url( $ids, $action, $user_id = 0 ) {
    return add_query_arg( array( 'page' => 'b2b-company-review', 'companies' => implode( ',', array_map( 'absint', (array) $ids ) ), 'review' => $action, 'user_id' => (int) $user_id ), admin_url( 'admin.php' ) );
}
function b2b_company_review_actions( $company_id ) {
    $owner = b2b_company_owner( $company_id );
    if ( ! $owner || user_can( $owner, 'manage_options' ) ) { return array(); }
    $state = b2b_company_application_state( $owner->ID );
    return 'pending' === $state ? array( 'approve' => __( 'Approve', 'eventexpo' ), 'reject' => __( 'Reject', 'eventexpo' ) ) : ( 'rejected' === $state ? array( 'reopen' => __( 'Reopen review', 'eventexpo' ) ) : array() );
}
add_filter( 'post_row_actions', function ( $actions, $post ) {
    if ( 'company' !== $post->post_type || ! current_user_can( 'manage_options' ) ) { return $actions; }
    if ( in_array( b2b_company_account_status( $post->ID ), array( 'awaiting_email_confirmation', 'awaiting_admin_review', 'rejected' ), true ) ) { unset( $actions['b2b_access'] ); }
    foreach ( b2b_company_review_actions( $post->ID ) as $action => $label ) { $actions[ 'b2b_' . $action ] = '<a href="' . esc_url( b2b_company_review_url( $post->ID, $action ) ) . '">' . esc_html( $label ) . '</a>'; }
    return $actions;
}, 20, 2 );
function b2b_company_review_buttons( $company_id ) {
    $owner = b2b_company_owner( $company_id );
    foreach ( b2b_company_review_actions( $company_id ) as $action => $label ) { echo '<p><a class="button" href="' . esc_url( b2b_company_review_url( $company_id, $action ) ) . '">' . esc_html( $label ) . '</a></p>'; }
    if ( $owner && get_user_meta( $owner->ID, '_b2b_email_verified_at', true ) ) { echo ( '<p>' . __( 'Email verified:', 'eventexpo' ) . ' ' ) . esc_html( b2b_local_date( b2b_date_format( 'j M Y H:i' ), strtotime( get_user_meta( $owner->ID, '_b2b_email_verified_at', true ) . ' UTC' ) ) ) . '</p>'; }
}
function b2b_company_pending_review_count() {
    global $wpdb;
    return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_b2b_account_status' AND m.meta_value='awaiting_admin_review' WHERE p.post_type='company' AND p.post_status NOT IN ('trash','auto-draft')" );
}
add_filter( 'views_edit-company', function ( $views ) {
    $count = b2b_company_pending_review_count();
    $views['b2b_review'] = '<a href="' . esc_url( admin_url( 'edit.php?post_type=company&b2b_account_status=awaiting_admin_review' ) ) . ( '">' . __( 'Awaiting review', 'eventexpo' ) . ' <span class="count">(' ) . (int) $count . ')</span></a>';
    return $views;
} );
add_action( 'admin_menu', function () { $hook = add_submenu_page( '', __( 'Review company application', 'eventexpo' ), __( 'Review company application', 'eventexpo' ), 'manage_options', 'b2b-company-review', 'b2b_admin_company_review_page' ); add_action( 'load-' . $hook, function () { $GLOBALS['title'] = __( 'Review company application', 'eventexpo' ); } ); } );
add_filter( 'bulk_actions-edit-company', function ( $actions ) { $actions['b2b_approve'] = __( 'Approve applications', 'eventexpo' ); return $actions; } );
add_filter( 'handle_bulk_actions-edit-company', function ( $url, $action, $ids ) {
    return 'b2b_approve' === $action && current_user_can( 'manage_options' ) ? b2b_company_review_url( $ids, 'approve' ) : $url;
}, 20, 3 );
function b2b_admin_company_review_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $ids = b2b_company_access_ids( b2b_admin_filter_value( 'companies' ) );
    $action = b2b_admin_filter_value( 'review' ); $user_id = absint( b2b_admin_filter_value( 'user_id' ) );
    if ( ! in_array( $action, array( 'approve', 'reject', 'reopen', 'retry' ), true ) || ( 'retry' === $action ? ! $user_id : ! $ids ) || ( 'approve' !== $action && count( $ids ) > 1 ) ) { wp_die( __( 'Invalid review action. Only approval supports multiple companies.', 'eventexpo' ), '', array( 'response' => 400 ) ); }
    $labels = array( 'approve' => __( 'Approve applications', 'eventexpo' ), 'reject' => __( 'Reject application', 'eventexpo' ), 'reopen' => __( 'Reopen review', 'eventexpo' ), 'retry' => __( 'Retry company setup', 'eventexpo' ) );
    echo '<div class="wrap"><h1>' . esc_html( $labels[ $action ] ) . '</h1><ul>';
    foreach ( $ids as $id ) { echo '<li>' . esc_html( get_the_title( $id ) ) . '</li>'; }
    if ( 'retry' === $action ) { $user = get_userdata( $user_id ); echo '<li>' . esc_html( $user ? $user->display_name : __( 'Missing account', 'eventexpo' ) ) . '</li>'; }
    $messages = array( 'approve' => __( 'Verified companies will gain access and receive an approval email. Applications which are not eligible will be skipped and reported.', 'eventexpo' ), 'reject' => __( 'The account will stay blocked. The rejection reason is required and will be emailed to the company. Its profile, email and tax ID will be retained.', 'eventexpo' ), 'reopen' => __( 'The account will stay blocked while its application is reviewed again. Email verification is required before approval.', 'eventexpo' ), 'retry' => __( 'Retry creation of this account’s company using its saved signup fields. This does not approve the account.', 'eventexpo' ) );
    echo '</ul><p>' . esc_html( $messages[ $action ] ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'b2b_review_' . $action . '_' . implode( ',', $ids ) . '_' . $user_id );
    echo '<input type="hidden" name="action" value="b2b_company_review"><input type="hidden" name="companies" value="' . esc_attr( implode( ',', $ids ) ) . '"><input type="hidden" name="review" value="' . esc_attr( $action ) . '"><input type="hidden" name="user_id" value="' . esc_attr( $user_id ) . '">';
    if ( 'reject' === $action || 'reopen' === $action ) { echo ( '<p><label for="review-reason">' . __( 'Reason (', 'eventexpo' ) ) . ( 'reject' === $action ? __( 'required; emailed to the company', 'eventexpo' ) : 'optional' ) . ')</label><br><textarea name="reason" id="review-reason" maxlength="1000" rows="4" class="large-text" ' . ( 'reject' === $action ? 'required' : '' ) . '></textarea></p>'; }
    echo ( '<p><label><input type="checkbox" name="confirmed" value="1" required> ' . __( 'I confirm this review action.', 'eventexpo' ) . '</label></p><p><button class="button button-primary" type="submit">' . __( 'Confirm', 'eventexpo' ) . '</button> <a class="button" href="' ) . esc_url( admin_url( 'edit.php?post_type=company' ) ) . ( '">' . __( 'Cancel', 'eventexpo' ) . '</a></p></form></div>' );
}
function b2b_store_review_notice( $results ) {
    $lines = array();
    foreach ( $results as $id => $result ) {
        $title = $id ? get_the_title( $id ) : __( 'Company application', 'eventexpo' );
        $lines[] = $title . ': ' . ( is_wp_error( $result ) ? $result->get_error_message() : ( $result['changed'] ? __( 'Review action completed.', 'eventexpo' ) : __( 'Already has this decision; no change made.', 'eventexpo' ) ) );
        if ( ! is_wp_error( $result ) && ! empty( $result['mail_failed'] ) ) { $lines[] = __( 'The decision was saved, but its email could not be sent. Check mail delivery before contacting the company.', 'eventexpo' ); }
    }
    set_transient( 'b2b_access_notice_' . get_current_user_id(), $lines, 5 * MINUTE_IN_SECONDS );
}
function b2b_retry_company_application_setup( $user_id ) {
    if ( ! current_user_can( 'manage_options' ) || user_can( $user_id, 'manage_options' ) || ! b2b_company_application_state( $user_id ) ) { return new WP_Error( 'forbidden', __( 'This account cannot be retried here.', 'eventexpo' ) ); }
    return b2b_with_company_review_lock( $user_id, function () use ( $user_id ) {
        if ( b2b_get_user_company_id( $user_id ) ) { return new WP_Error( 'exists', __( 'This account already has a company profile.', 'eventexpo' ) ); }
        $company = b2b_create_company_after_registration( $user_id ); b2b_record_company_setup_result( $user_id, $company );
        if ( is_wp_error( $company ) ) { return $company; }
        b2b_sync_company_account( $company );
        $sent = 'pending' !== b2b_company_application_state( $user_id ) || b2b_notify_company_ready_for_review( $user_id, $company );
        return array( 'changed' => true, 'skipped' => array(), 'mail_failed' => ! $sent );
    } );
}
function b2b_handle_company_review() {
    $ids = b2b_company_access_ids( $_POST['companies'] ?? '' ); $action = b2b_meeting_scalar( $_POST, 'review' );
    $user_id = absint( b2b_meeting_scalar( $_POST, 'user_id' ) );
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! in_array( $action, array( 'approve', 'reject', 'reopen', 'retry' ), true )
        || ( 'retry' === $action ? ! $user_id : ! $ids ) || ( 'approve' !== $action && count( $ids ) > 1 ) || '1' !== b2b_meeting_scalar( $_POST, 'confirmed' )
        || ! wp_verify_nonce( b2b_meeting_scalar( $_POST, '_wpnonce' ), 'b2b_review_' . $action . '_' . implode( ',', $ids ) . '_' . $user_id ) ) { wp_die( __( 'You are not allowed to review these applications.', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $results = array();
    if ( 'retry' === $action ) { $results[0] = b2b_retry_company_application_setup( $user_id ); }
    else { foreach ( $ids as $id ) { $results[ $id ] = b2b_review_company_application( $id, $action, b2b_meeting_scalar( $_POST, 'reason' ) ); } }
    b2b_store_review_notice( $results );
    wp_safe_redirect( 'retry' === $action ? admin_url( 'user-edit.php?user_id=' . $user_id ) : ( count( $ids ) === 1 ? b2b_company_admin_url( $ids[0] ) : admin_url( 'edit.php?post_type=company&b2b_account_status=awaiting_admin_review' ) ) ); exit;
}
add_action( 'admin_post_b2b_company_review', 'b2b_handle_company_review' );
add_action( 'admin_post_nopriv_b2b_company_review', 'b2b_handle_company_review' );
function b2b_admin_company_review_user_profile( $user ) {
    if ( ! current_user_can( 'manage_options' ) || ! b2b_company_application_state( $user->ID ) || user_can( $user, 'manage_options' ) ) { return; }
    $company = b2b_get_user_company_id( $user->ID );
    echo ( '<h2>' . __( 'Company application', 'eventexpo' ) . '</h2>' );
    if ( ! $company ) { echo ( '<p>' . __( 'The company profile is missing. Approval is blocked until setup succeeds.', 'eventexpo' ) . '</p><a class="button" href="' ) . esc_url( b2b_company_review_url( array(), 'retry', $user->ID ) ) . ( '">' . __( 'Retry company setup', 'eventexpo' ) . '</a>' ); }
    else { echo '<p><a href="' . esc_url( b2b_company_admin_url( $company ) ) . ( '">' . __( 'Review company details and history', 'eventexpo' ) . '</a></p>' ); b2b_company_review_buttons( $company ); }
}
add_action( 'edit_user_profile', 'b2b_admin_company_review_user_profile' );
add_action( 'show_user_profile', 'b2b_admin_company_review_user_profile' );

// UM's native individual actions lead to the same explicit confirmation/reason form.
add_action( 'admin_init', function () {
    $native = b2b_meeting_scalar( $_REQUEST, 'um_adm_action' ); $user = absint( b2b_meeting_scalar( $_REQUEST, 'uid' ) );
    if ( in_array( $native, array( 'approve_user', 'reject_user', 'put_user_as_pending' ), true ) && $user && in_array( b2b_company_application_state( $user ), array( 'pending_email', 'pending', 'rejected' ), true ) ) {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
        check_admin_referer( $native . $user );
        $company = b2b_get_user_company_id( $user );
        wp_safe_redirect( $company ? b2b_company_review_url( $company, array( 'approve_user' => 'approve', 'reject_user' => 'reject', 'put_user_as_pending' => 'reopen' )[ $native ] ) : admin_url( 'user-edit.php?user_id=' . $user ) ); exit;
    }
    // Intercept UM bulk review before its handler; individual rejection always needs its own reason.
    $bulk = b2b_meeting_scalar( $_REQUEST, 'action' ); if ( '-1' === $bulk ) { $bulk = b2b_meeting_scalar( $_REQUEST, 'action2' ); }
    if ( ! in_array( $bulk, array( 'um_approve_membership', 'um_reject_membership' ), true ) || empty( $_REQUEST['users'] ) || ! is_array( $_REQUEST['users'] ) ) { return; }
    $companies = array();
    foreach ( array_map( 'absint', $_REQUEST['users'] ) as $id ) { if ( in_array( b2b_company_application_state( $id ), array( 'pending_email', 'pending', 'rejected' ), true ) ) { $companies[] = b2b_get_user_company_id( $id ); } }
    if ( ! $companies ) { return; }
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    check_admin_referer( 'bulk-users' );
    if ( 'um_approve_membership' !== $bulk ) { wp_die( __( 'Reject company applications individually in EventExpo → Companies, providing a reason.', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    wp_safe_redirect( b2b_company_review_url( $companies, 'approve' ) ); exit;
}, 0 );
