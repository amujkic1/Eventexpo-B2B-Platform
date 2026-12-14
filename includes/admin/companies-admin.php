<?php
/** The private company database uses WordPress's list, search and paging. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_company_admin_url( $id ) { return admin_url( 'post.php?post=' . (int) $id . '&action=edit' ); }
function b2b_company_access_url( $ids, $action ) {
    return add_query_arg( array( 'page' => 'b2b-company-access', 'companies' => implode( ',', array_map( 'absint', (array) $ids ) ), 'access' => $action ), admin_url( 'admin.php' ) );
}
function b2b_company_status_badge( $status ) {
    return '<span class="ee-account-status ee-account-' . esc_attr( $status ) . '">' . esc_html( b2b_company_status_labels()[ $status ] ?? ucfirst( str_replace( '_', ' ', $status ) ) ) . '</span>';
}
add_filter( 'manage_company_posts_columns', function () {
    return array( 'cb' => '<input type="checkbox">', 'title' => __( 'Company', 'eventexpo' ), 'taxonomy-industry' => __( 'Industry', 'eventexpo' ), 'country' => __( 'Country', 'eventexpo' ), 'account_status' => __( 'Account status', 'eventexpo' ), 'registered' => __( 'Registered', 'eventexpo' ), 'events' => __( 'Events', 'eventexpo' ) );
} );
add_filter( 'manage_edit-company_sortable_columns', function () { return array( 'title' => 'title', 'country' => 'country', 'registered' => 'registered' ); } );
add_filter( 'edit_company_per_page', function () { return 20; } );
add_action( 'manage_company_posts_custom_column', function ( $column, $id ) {
    if ( 'country' === $column ) { echo esc_html( get_post_meta( $id, 'country', true ) ); }
    if ( 'account_status' === $column ) { echo b2b_company_status_badge( b2b_company_account_status( $id ) ); }
    if ( 'registered' === $column ) {
        $owner = b2b_company_owner( $id );
        echo $owner ? esc_html( b2b_local_date( b2b_date_format( 'j M Y' ), strtotime( $owner->user_registered . ' UTC' ) ) ) : '—';
    }
    if ( 'events' === $column ) { global $b2b_admin_company_counts; echo (int) ( $b2b_admin_company_counts[ $id ] ?? 0 ); }
}, 10, 2 );
// Prime counts for the current page in one query, and all owners in one user query.
add_filter( 'the_posts', function ( $posts, $query ) {
    if ( ! is_admin() || ! $query->is_main_query() || 'company' !== $query->get( 'post_type' ) || ! $posts ) { return $posts; }
    global $wpdb, $b2b_admin_company_counts;
    $ids = implode( ',', array_map( 'intval', wp_list_pluck( $posts, 'ID' ) ) );
    get_users( array( 'include' => array_unique( wp_list_pluck( $posts, 'post_author' ) ) ) );
    $b2b_admin_company_counts = array();
    if ( b2b_company_registrations_ready() ) {
        foreach ( $wpdb->get_results( 'SELECT company_id, COUNT(*) AS n FROM ' . b2b_company_registration_table() . " WHERE status = 'active' AND company_id IN ($ids) GROUP BY company_id" ) as $row ) { $b2b_admin_company_counts[ $row->company_id ] = (int) $row->n; }
    }
    return $posts;
}, 10, 2 );
add_filter( 'post_row_actions', function ( $actions, $post ) {
    if ( 'company' !== $post->post_type || ! current_user_can( 'manage_options' ) ) { return $actions; }
    unset( $actions['inline hide-if-no-js'] );
    $owner = b2b_company_owner( $post->ID );
    if ( $owner && ! user_can( $owner, 'manage_options' ) ) {
        $action = 'deactivated' === b2b_company_account_status( $post->ID ) ? 'reactivate' : 'deactivate';
        $actions['b2b_access'] = '<a href="' . esc_url( b2b_company_access_url( $post->ID, $action ) ) . '">' . esc_html( b2b_display_label( $action ) ) . '</a>';
    }
    return $actions;
}, 10, 2 );
// A logo alongside each native title, without changing the title's accessible name.
add_action( 'admin_head-edit.php', function () {
    if ( 'company' !== ( $_GET['post_type'] ?? '' ) ) { return; }
    echo '<style>.column-title .ee-company-logo{float:left;margin-right:10px;width:36px;height:36px;object-fit:contain}</style>';
} );
add_filter( 'display_post_states', function ( $states, $post ) {
    if ( is_admin() && 'company' === $post->post_type && has_post_thumbnail( $post ) ) {
        echo get_the_post_thumbnail( $post, array( 36, 36 ), array( 'class' => 'ee-company-logo', 'alt' => '' ) );
    }
    return $states;
}, 10, 2 );

function b2b_admin_filter_value( $key ) { return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; }
add_action( 'restrict_manage_posts', function ( $type, $which ) {
    if ( 'company' !== $type || 'top' !== $which ) { return; }
    global $wpdb;
    wp_dropdown_categories( array( 'taxonomy' => 'industry', 'name' => 'b2b_industry', 'show_option_all' => __( 'All industries', 'eventexpo' ), 'hide_empty' => false,
        'selected' => absint( b2b_admin_filter_value( 'b2b_industry' ) ), 'value_field' => 'term_id' ) );
    $countries = $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM $wpdb->postmeta m INNER JOIN $wpdb->posts p ON p.ID=m.post_id WHERE p.post_type='company' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_key='country' AND m.meta_value<>'' ORDER BY m.meta_value" );
    foreach ( array( 'b2b_country' => array_combine( $countries, $countries ), 'b2b_account_status' => b2b_company_status_labels() ) as $name => $options ) {
        echo '<label class="screen-reader-text" for="' . esc_attr( $name ) . '">' . ( 'b2b_country' === $name ? __( 'Country', 'eventexpo' ) : __( 'Account status', 'eventexpo' ) ) . '</label><select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"><option value="">' . ( 'b2b_country' === $name ? __( 'All countries', 'eventexpo' ) : __( 'All account statuses', 'eventexpo' ) ) . '</option>';
        foreach ( $options as $value => $label ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( b2b_admin_filter_value( $name ), $value, false ) . '>' . esc_html( $label ) . '</option>'; }
        echo '</select>';
    }
}, 10, 2 );
add_action( 'pre_get_posts', function ( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() || 'company' !== $query->get( 'post_type' ) ) { return; }
    $query->set( 'posts_per_page', 20 );
    $query->set( 'search_columns', array( 'post_title' ) );
    $meta = (array) $query->get( 'meta_query' );
    foreach ( array( 'b2b_country' => 'country', 'b2b_account_status' => '_b2b_account_status' ) as $arg => $key ) {
        if ( '' !== b2b_admin_filter_value( $arg ) ) { $meta[] = array( 'key' => $key, 'value' => b2b_admin_filter_value( $arg ) ); }
    }
    $query->set( 'meta_query', $meta );
    if ( absint( b2b_admin_filter_value( 'b2b_industry' ) ) ) { $query->set( 'tax_query', array( array( 'taxonomy' => 'industry', 'terms' => absint( b2b_admin_filter_value( 'b2b_industry' ) ) ) ) ); }
    $orderby = $query->get( 'orderby' );
    if ( ! $orderby || in_array( $orderby, array( 'registered', 'country' ), true ) ) {
        $key = 'country' === $orderby ? 'country' : '_b2b_registered_at';
        $query->set( 'meta_key', $key ); $query->set( 'orderby', array( 'meta_value' => $query->get( 'order' ) ?: 'DESC', 'ID' => 'DESC' ) );
    }
} );

/** The native post editor becomes a read-only company detail screen. */
add_action( 'add_meta_boxes_company', function ( $post ) {
    remove_meta_box( 'submitdiv', 'company', 'side' ); remove_meta_box( 'industrydiv', 'company', 'side' );
    remove_meta_box( 'postimagediv', 'company', 'side' ); remove_meta_box( 'slugdiv', 'company', 'normal' );
    add_meta_box( 'b2b-company-details', __( 'Company details', 'eventexpo' ), 'b2b_admin_company_details', 'company', 'normal', 'high' );
    add_meta_box( 'b2b-company-account', __( 'Account', 'eventexpo' ), 'b2b_admin_company_account', 'company', 'side', 'high' );
    add_meta_box( 'b2b-company-events', __( 'Events', 'eventexpo' ), 'b2b_admin_company_events', 'company', 'normal' );
    add_meta_box( 'b2b-company-history', __( 'History', 'eventexpo' ), 'b2b_admin_company_history', 'company', 'normal' );
    remove_post_type_support( 'company', 'editor' ); remove_post_type_support( 'company', 'title' ); remove_post_type_support( 'company', 'thumbnail' );
} );
function b2b_admin_company_details( $post ) {
    $data = b2b_get_company_data( $post->ID );
    echo '<h2>' . esc_html( $post->post_title ) . '</h2>' . get_the_post_thumbnail( $post, 'thumbnail' );
    $terms = wp_get_post_terms( $post->ID, 'industry' );
    $fields = array( __( 'Industry', 'eventexpo' ) => is_wp_error( $terms ) ? '' : implode( ', ', array_map( 'b2b_term_name', $terms ) ), __( 'Description', 'eventexpo' ) => wp_strip_all_tags( $post->post_content ) );
    $labels = array(
        'business_activities' => __( 'Business activities', 'eventexpo' ), 'products_services' => __( 'Products and services', 'eventexpo' ),
        'country' => __( 'Country', 'eventexpo' ), 'city' => __( 'City', 'eventexpo' ), 'address' => __( 'Address', 'eventexpo' ),
        'website' => __( 'Website', 'eventexpo' ), 'email' => __( 'Email', 'eventexpo' ), 'phone' => __( 'Phone', 'eventexpo' ),
        'tax_id' => __( 'Company ID / tax number', 'eventexpo' ),
    );
    foreach ( $labels as $key => $label ) { $fields[ $label ] = $data[ $key ]; }
    echo '<dl class="ee-company-fields">';
    foreach ( $fields as $label => $value ) { echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . nl2br( esc_html( $value ?: '—' ) ) . '</dd>'; }
    echo ( '</dl><p>' . __( 'Company profiles are maintained by their owners.', 'eventexpo' ) . '</p>' );
}
function b2b_admin_company_account( $post ) {
    $owner = b2b_company_owner( $post->ID );
    echo b2b_company_status_badge( b2b_company_account_status( $post->ID ) );
    if ( ! $owner ) { return; }
    echo '<p>' . esc_html( trim( $owner->first_name . ' ' . $owner->last_name ) ?: $owner->display_name ) . '<br>' . esc_html( $owner->user_email ) . ( '</p><p>' . esc_html__( 'Registered:', 'eventexpo' ) . ' ' ) . esc_html( b2b_local_date( b2b_date_format( 'j M Y H:i' ), strtotime( $owner->user_registered . ' UTC' ) ) ) . '</p>';
    b2b_company_review_buttons( $post->ID );
    if ( ! user_can( $owner, 'manage_options' ) && ! in_array( b2b_company_account_status( $post->ID ), array( 'awaiting_email_confirmation', 'awaiting_admin_review', 'rejected' ), true ) ) {
        $action = 'deactivated' === b2b_company_account_status( $post->ID ) ? 'reactivate' : 'deactivate';
        echo '<a class="button" href="' . esc_url( b2b_company_access_url( $post->ID, $action ) ) . '">' . esc_html( b2b_display_label( $action ) ) . '</a>';
    }
}
function b2b_admin_company_event_rows( $company_id ) {
    global $wpdb;
    if ( ! b2b_company_registrations_ready() ) { return array(); }
    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . b2b_company_registration_table() . ' WHERE company_id=%d ORDER BY registered_at DESC, id DESC', $company_id ) );
    $counts = array();
    if ( b2b_meetings_ready() ) {
        $sql = 'SELECT event_id, COUNT(*) AS n FROM ' . b2b_meeting_table() . " WHERE (sender_company_id=%d OR receiver_company_id=%d) AND status='accepted' AND end_at>%s GROUP BY event_id";
        foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $company_id, $company_id, b2b_meeting_utc( time() ) ) ) as $count ) { $counts[ $count->event_id ] = (int) $count->n; }
    }
    foreach ( $rows as $row ) {
        $row->start = b2b_event_timestamp( $row->event_id, 'start' ) ?? 0;
        $row->upcoming = in_array( b2b_get_event_status( $row->event_id ), array( 'published', 'in_progress' ), true );
        $row->meetings = $counts[ $row->event_id ] ?? 0;
    }
    usort( $rows, function ( $a, $b ) { return $a->upcoming !== $b->upcoming ? ( $a->upcoming ? -1 : 1 ) : ( $a->upcoming ? $a->start <=> $b->start : $b->start <=> $a->start ); } );
    return $rows;
}
function b2b_admin_company_events( $post ) {
    $rows = b2b_admin_company_event_rows( $post->ID ); $all = '1' === b2b_admin_filter_value( 'show_all_events' );
    echo ( '<table class="widefat striped"><thead><tr><th>' . __( 'Event', 'eventexpo' ) . '</th><th>' . __( 'Dates', 'eventexpo' ) . '</th><th>' . __( 'Status', 'eventexpo' ) . '</th><th>' . __( 'Registered', 'eventexpo' ) . '</th><th>' . __( 'Confirmed meetings', 'eventexpo' ) . '</th></tr></thead><tbody>' );
    foreach ( $all ? $rows : array_slice( $rows, 0, 20 ) as $row ) {
        $date = function ( $ts ) { return $ts ? b2b_local_date( b2b_date_format( 'j M Y H:i' ), $ts ) : '—'; };
        echo '<tr><td><a href="' . esc_url( b2b_get_manage_event_url( $row->event_id ) ) . '">' . esc_html( get_the_title( $row->event_id ) ?: __( '(deleted event)', 'eventexpo' ) ) . '</a></td><td>' . esc_html( $date( $row->start ) . ' – ' . $date( b2b_event_timestamp( $row->event_id, 'end' ) ) ) . '</td><td>' . esc_html( b2b_display_label( $row->status ) );
        if ( $row->cancelled_at ) { echo ( '<br>' . __( 'Cancelled', 'eventexpo' ) . ' ' ) . esc_html( $date( strtotime( $row->cancelled_at . ' UTC' ) ) ); }
        echo '</td><td>' . esc_html( $date( strtotime( $row->registered_at . ' UTC' ) ) ) . '</td><td>' . (int) $row->meetings . '</td></tr>';
    }
    if ( ! $rows ) { echo ( '<tr><td colspan="5">' . __( 'No event registrations.', 'eventexpo' ) . '</td></tr>' ); }
    echo '</tbody></table>';
    if ( ! $all && count( $rows ) > 20 ) { echo '<p><a href="' . esc_url( add_query_arg( 'show_all_events', 1, b2b_company_admin_url( $post->ID ) ) ) . '#b2b-company-events">' . esc_html__( 'Show all', 'eventexpo' ) . ' (' . count( $rows ) . ')</a></p>'; }
}
function b2b_admin_company_history( $post ) {
    $history = array_reverse( get_post_meta( $post->ID, '_b2b_access_history' ) );
    if ( ! $history ) { echo ( '<p>' . __( 'No account access changes recorded.', 'eventexpo' ) . '</p>' ); return; }
    echo '<ul>';
    foreach ( $history as $entry ) {
        $actor = get_userdata( $entry['actor'] );
        echo '<li><strong>' . esc_html( b2b_display_label( $entry['action'] ) ) . '</strong> — ' . esc_html( b2b_local_date( b2b_date_format( 'j M Y H:i' ), strtotime( $entry['at'] . ' UTC' ) ) . ' · ' . ( $actor ? $actor->display_name : __( 'Deleted administrator', 'eventexpo' ) ) ) . '<br>' . nl2br( esc_html( $entry['reason'] ?: __( 'No reason given.', 'eventexpo' ) ) );
        foreach ( $entry['skipped'] as $skipped ) { echo '<br>' . esc_html( get_the_title( $skipped['event_id'] ) . ': ' . $skipped['reason'] ); }
        echo '</li>';
    }
    echo '</ul>';
}

add_filter( 'bulk_actions-edit-company', function ( $actions ) { $actions['b2b_deactivate'] = __( 'Deactivate', 'eventexpo' ); $actions['b2b_reactivate'] = __( 'Reactivate', 'eventexpo' ); unset( $actions['edit'] ); return $actions; } );
add_filter( 'handle_bulk_actions-edit-company', function ( $redirect, $action, $ids ) {
    if ( ! in_array( $action, array( 'b2b_deactivate', 'b2b_reactivate' ), true ) ) { return $redirect; }
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    return b2b_company_access_url( $ids, 'b2b_deactivate' === $action ? 'deactivate' : 'reactivate' );
}, 10, 3 );
function b2b_company_access_ids( $value ) {
    return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', is_string( $value ) ? $value : '' ) ) ) ) );
}
function b2b_admin_company_access_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $ids = b2b_company_access_ids( b2b_admin_filter_value( 'companies' ) ); $action = b2b_admin_filter_value( 'access' );
    if ( ! $ids || ! in_array( $action, array( 'deactivate', 'reactivate' ), true ) ) { wp_die( __( 'Invalid account action.', 'eventexpo' ), '', array( 'response' => 400 ) ); }
    echo '<div class="wrap"><h1>' . esc_html( 'deactivate' === $action ? __( 'Deactivate companies', 'eventexpo' ) : __( 'Reactivate companies', 'eventexpo' ) ) . '</h1><ul>';
    foreach ( $ids as $id ) { echo '<li>' . esc_html( get_the_title( $id ) ) . '</li>'; }
    echo '</ul><p>' . ( 'deactivate' === $action ? __( 'The accounts will lose access, all sessions will end, active registrations will be paused, and future invitations and confirmed meetings will be cancelled. Other companies will receive cancellation notices.', 'eventexpo' ) : __( 'Access will be restored. Paused registrations will be restored where the event has places and has not ended or been cancelled. Meetings stay cancelled.', 'eventexpo' ) ) . ( '</p><p>' . __( 'The company will receive an email about this change.', 'eventexpo' ) . '</p><form method="post" action="' ) . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'b2b_company_access_' . $action . '_' . implode( ',', $ids ) );
    echo '<input type="hidden" name="action" value="b2b_company_access"><input type="hidden" name="companies" value="' . esc_attr( implode( ',', $ids ) ) . '"><input type="hidden" name="access" value="' . esc_attr( $action ) . ( '"><p><label for="access-reason">' . __( 'Reason (optional)', 'eventexpo' ) . '</label><br><textarea id="access-reason" name="reason" maxlength="1000" rows="4" class="large-text"></textarea></p><p><label><input type="checkbox" name="confirmed" value="1" required> ' . __( 'I confirm this account change.', 'eventexpo' ) . '</label></p><p><button type="submit" class="button button-primary">' . __( 'Confirm', 'eventexpo' ) . ' ' ) . esc_html( b2b_display_label( $action ) ) . '</button> <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=company' ) ) . ( '">' . __( 'Cancel', 'eventexpo' ) . '</a></p></form></div>' );
}
function b2b_store_access_notice( $results ) {
    $lines = array();
    foreach ( $results as $id => $result ) {
        if ( is_wp_error( $result ) ) { $lines[] = get_the_title( $id ) . ': ' . $result->get_error_message(); }
        else {
            $lines[] = get_the_title( $id ) . ': ' . ( $result['changed'] ? __( 'Account updated.', 'eventexpo' ) : __( 'Account already has this status.', 'eventexpo' ) );
            foreach ( $result['skipped'] as $row ) { $lines[] = get_the_title( $row['event_id'] ) . __( ': registration remains paused.', 'eventexpo' ) . ' ' . $row['reason']; }
        }
    }
    set_transient( 'b2b_access_notice_' . get_current_user_id(), $lines, 5 * MINUTE_IN_SECONDS );
}
function b2b_handle_company_access() {
    $ids = b2b_company_access_ids( $_POST['companies'] ?? '' );
    $action = isset( $_POST['access'] ) && is_string( $_POST['access'] ) ? sanitize_key( $_POST['access'] ) : '';
    $nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
    if ( ! current_user_can( 'manage_options' ) || ! $ids || ! in_array( $action, array( 'deactivate', 'reactivate' ), true ) || '1' !== ( $_POST['confirmed'] ?? '' )
        || ! wp_verify_nonce( $nonce, 'b2b_company_access_' . $action . '_' . implode( ',', $ids ) ) ) { wp_die( __( 'You are not allowed to change these accounts.', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $reason = isset( $_POST['reason'] ) && is_string( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
    $results = array();
    foreach ( $ids as $id ) { $results[ $id ] = b2b_set_company_access( $id, 'deactivate' === $action, $reason ); }
    b2b_store_access_notice( $results );
    wp_safe_redirect( count( $ids ) === 1 ? b2b_company_admin_url( $ids[0] ) : admin_url( 'edit.php?post_type=company' ) ); exit;
}
add_action( 'admin_post_b2b_company_access', 'b2b_handle_company_access' );
add_action( 'admin_post_nopriv_b2b_company_access', 'b2b_handle_company_access' );
add_action( 'admin_notices', function () {
    $key = 'b2b_access_notice_' . get_current_user_id(); $lines = get_transient( $key );
    if ( ! current_user_can( 'manage_options' ) || ! $lines ) { return; }
    delete_transient( $key ); echo '<div class="notice notice-info"><p>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p></div>';
} );

// Keep native editor/quick-edit POSTs consistent with the read-only detail screen.
add_action( 'admin_init', function () {
    $action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? sanitize_key( $_POST['action'] ) : '';
    $id = absint( $_POST['post_ID'] ?? 0 );
    if ( in_array( $action, array( 'editpost', 'inline-save' ), true ) && 'company' === get_post_type( $id ) ) {
        wp_die( __( 'Company profiles are maintained by their owners.', 'eventexpo' ), '', array( 'response' => 403 ) );
    }
} );
