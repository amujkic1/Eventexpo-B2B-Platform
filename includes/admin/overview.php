<?php
/** Read-only administrator overview. Counts are cached, never the rendered page. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_clear_admin_overview() { delete_transient( 'b2b_admin_overview' ); }
foreach ( array( 'b2b_company_registered', 'b2b_registration_cancelled', 'b2b_company_access_changed', 'b2b_event_changed', 'b2b_event_cancelled', 'b2b_meeting_statuses', 'save_post_event', 'save_post_company', 'deleted_post' ) as $hook ) { add_action( $hook, 'b2b_clear_admin_overview', 100 ); }
// Meeting writers and retained admin registration tools also update these tables directly.
add_filter( 'query', function ( $sql ) {
    global $wpdb;
    if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql )
        && ( false !== strpos( $sql, $wpdb->prefix . 'b2b_meetings' ) || false !== strpos( $sql, $wpdb->prefix . 'b2b_event_company_registrations' ) ) ) { b2b_clear_admin_overview(); }
    return $sql;
} );
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
    add_action( $hook, function ( $mid, $id, $key ) {
        if ( in_array( $key, array( '_b2b_account_status', '_b2b_end_ts', '_b2b_start_ts', 'b2b_cancelled_at', 'max_companies', 'start_date', 'end_date' ), true ) ) { b2b_clear_admin_overview(); }
    }, 10, 3 );
}
add_action( 'admin_menu', function () {
    add_menu_page( __( 'EventExpo overview', 'eventexpo' ), 'EventExpo', 'manage_options', 'b2b-overview', 'b2b_admin_overview_page', 'dashicons-chart-bar', 25 );
    add_submenu_page( 'b2b-overview', __( 'Overview', 'eventexpo' ), __( 'Overview', 'eventexpo' ), 'manage_options', 'b2b-overview', 'b2b_admin_overview_page' );
    $hook = add_submenu_page( '', __( 'Change company access', 'eventexpo' ), __( 'Change company access', 'eventexpo' ), 'manage_options', 'b2b-company-access', 'b2b_admin_company_access_page' );
    add_action( 'load-' . $hook, function () { $GLOBALS['title'] = __( 'Change company access', 'eventexpo' ); } );
}, 5 );
add_filter( 'login_redirect', function ( $redirect, $requested, $user ) {
    return $user instanceof WP_User && user_can( $user, 'manage_options' ) && ( ! $requested || untrailingslashit( $requested ) === untrailingslashit( admin_url() ) ) ? admin_url( 'admin.php?page=b2b-overview' ) : $redirect;
}, 20, 3 );
add_filter( 'um_login_redirect_url', function ( $url, $user_id ) { return user_can( $user_id, 'manage_options' ) ? admin_url( 'admin.php?page=b2b-overview' ) : $url; }, 20, 2 );
add_action( 'load-index.php', function () { if ( current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url( 'admin.php?page=b2b-overview' ) ); exit; } } );
add_action( 'admin_enqueue_scripts', function () {
    $screen = get_current_screen();
    if ( $screen && ( 'company' === $screen->post_type || false !== strpos( $screen->id, 'b2b-overview' ) || false !== strpos( $screen->id, 'b2b-company-access' ) ) ) {
        $file = dirname( __DIR__, 2 ) . '/assets/css/admin.css';
        wp_enqueue_style( 'eventexpo-admin', b2b_asset_url( 'css/admin.css' ), array(), filemtime( $file ) );
    }
} );

/** SQL shared by counts and event selection; date-only events use site time. */
function b2b_admin_upcoming_events_sql() {
    global $wpdb;
    return $wpdb->prepare( "SELECT e.ID FROM $wpdb->posts e WHERE e.post_type='event' AND e.post_status='publish'
        AND NOT EXISTS (SELECT 1 FROM $wpdb->postmeta c WHERE c.post_id=e.ID AND c.meta_key='b2b_cancelled_at' AND c.meta_value NOT IN ('','0'))
        AND (EXISTS (SELECT 1 FROM $wpdb->postmeta t WHERE t.post_id=e.ID AND t.meta_key='_b2b_end_ts' AND CAST(t.meta_value AS SIGNED)>%d)
            OR (NOT EXISTS (SELECT 1 FROM $wpdb->postmeta t WHERE t.post_id=e.ID AND t.meta_key='_b2b_end_ts')
                AND EXISTS (SELECT 1 FROM $wpdb->postmeta d WHERE d.post_id=e.ID AND d.meta_key='end_date' AND d.meta_value<>'' AND CONCAT(d.meta_value, ' 23:59')>%s)))",
        time(), b2b_local_date( 'Y-m-d H:i' ) );
}
function b2b_admin_upcoming_event_ids() {
    global $wpdb;
    $ids = array_map( 'intval', $wpdb->get_col( b2b_admin_upcoming_events_sql() ) );
    update_meta_cache( 'post', $ids );
    return $ids;
}
function b2b_admin_overview_figures() {
    $cached = get_transient( 'b2b_admin_overview' );
    if ( is_array( $cached ) ) { return $cached; }
    global $wpdb;
    $event_sql = b2b_admin_upcoming_events_sql();
    $event_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ($event_sql) upcoming" );
    $upcoming = b2b_admin_upcoming_event_ids(); $in = $upcoming ? implode( ',', array_map( 'intval', $upcoming ) ) : '0';
    $statuses = $wpdb->get_results( "SELECT m.meta_value AS status, COUNT(DISTINCT p.ID) AS n FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_b2b_account_status' WHERE p.post_type='company' AND p.post_status NOT IN ('trash','auto-draft') GROUP BY m.meta_value", OBJECT_K );
    $regs = b2b_company_registrations_ready() ? $wpdb->get_row( 'SELECT SUM(event_id IN (' . $in . ')) AS upcoming, COUNT(*) AS total FROM ' . b2b_company_registration_table() . " WHERE status='active'" ) : null;
    $meetings = b2b_meetings_ready() ? $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(event_id IN (' . $in . ") AND status='accepted' AND end_at>%s) AS upcoming, COUNT(*) AS total FROM " . b2b_meeting_table() . " WHERE status IN ('accepted','completed')", b2b_meeting_utc( time() ) ) ) : null;
    usort( $upcoming, function ( $a, $b ) { return ( b2b_event_timestamp( $a, 'start' ) ?? PHP_INT_MAX ) <=> ( b2b_event_timestamp( $b, 'start' ) ?? PHP_INT_MAX ); } );
    $next = array_slice( $upcoming, 0, 5 ); $counts = array();
    if ( $next && b2b_company_registrations_ready() ) {
        $next_in = implode( ',', array_map( 'intval', $next ) );
        foreach ( $wpdb->get_results( 'SELECT event_id, COUNT(*) AS n FROM ' . b2b_company_registration_table() . " WHERE status='active' AND event_id IN ($next_in) GROUP BY event_id" ) as $row ) { $counts[ $row->event_id ] = (int) $row->n; }
    }
    $data = array( 'companies' => (int) ( $statuses['active']->n ?? 0 ), 'awaiting' => (int) ( $statuses['awaiting_email_confirmation']->n ?? 0 ), 'review' => (int) ( $statuses['awaiting_admin_review']->n ?? 0 ), 'deactivated' => (int) ( $statuses['deactivated']->n ?? 0 ),
        'events' => $event_count, 'registrations' => (int) ( $regs->upcoming ?? 0 ), 'registrations_total' => (int) ( $regs->total ?? 0 ),
        'meetings' => (int) ( $meetings->upcoming ?? 0 ), 'meetings_total' => (int) ( $meetings->total ?? 0 ), 'next' => $next, 'next_counts' => $counts );
    set_transient( 'b2b_admin_overview', $data, 5 * MINUTE_IN_SECONDS );
    return $data;
}
function b2b_admin_overview_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Forbidden', 'eventexpo' ), '', array( 'response' => 403 ) ); }
    $data = b2b_admin_overview_figures(); $companies = admin_url( 'edit.php?post_type=company' );
    $manage = b2b_page_url( 'b2b_manage_event', 'manage-event' );
    echo ( '<div class="wrap ee-admin-overview"><h1>' . __( 'EventExpo overview', 'eventexpo' ) . '</h1><p>' . __( 'Upcoming events are published events that have not ended, excluding cancelled events.', 'eventexpo' ) . '</p><div class="ee-admin-figures">' );
    $cards = array(
        array( __( 'Registered companies', 'eventexpo' ), $data['companies'], add_query_arg( 'b2b_account_status', 'active', $companies ), '<a href="' . esc_url( add_query_arg( 'b2b_account_status', 'awaiting_email_confirmation', $companies ) ) . '">' . $data['awaiting'] . ( ' ' . __( 'awaiting confirmation', 'eventexpo' ) . '</a> · <a href="' ) . esc_url( add_query_arg( 'b2b_account_status', 'awaiting_admin_review', $companies ) ) . '">' . ( $data['review'] ?? 0 ) . ( ' ' . __( 'awaiting review', 'eventexpo' ) . '</a> · <a href="' ) . esc_url( add_query_arg( 'b2b_account_status', 'deactivated', $companies ) ) . '">' . $data['deactivated'] . ( ' ' . esc_html__( 'deactivated', 'eventexpo' ) . '</a>' ) ),
        array( __( 'Upcoming events', 'eventexpo' ), $data['events'], admin_url( 'edit.php?post_type=event' ), __( 'Published and in progress', 'eventexpo' ) ),
        array( __( 'Event registrations', 'eventexpo' ), $data['registrations'], $manage, number_format_i18n( $data['registrations_total'] ) . ' ' . __( 'active all time', 'eventexpo' ) ),
        array( __( 'Confirmed B2B meetings', 'eventexpo' ), $data['meetings'], $manage . '#ee-meetings', number_format_i18n( $data['meetings_total'] ) . ' ' . __( 'confirmed all time (including completed)', 'eventexpo' ) ),
    );
    foreach ( $cards as $card ) { echo '<article class="ee-admin-card"><h2><a href="' . esc_url( $card[2] ) . '">' . esc_html( $card[0] ) . '</a></h2><strong class="ee-admin-number">' . esc_html( number_format_i18n( $card[1] ) ) . '</strong><p>' . wp_kses_post( $card[3] ) . '</p></article>'; }
    echo ( '</div><h2>' . __( 'Next events', 'eventexpo' ) . '</h2><table class="widefat striped"><thead><tr><th>' . __( 'Event', 'eventexpo' ) . '</th><th>' . __( 'Date', 'eventexpo' ) . '</th><th>' . __( 'Registrations', 'eventexpo' ) . '</th><th>' . __( 'Places left', 'eventexpo' ) . '</th><th>' . __( 'Administration', 'eventexpo' ) . '</th></tr></thead><tbody>' );
    foreach ( $data['next'] as $id ) {
        $count = $data['next_counts'][ $id ] ?? 0; $max = get_post_meta( $id, 'max_companies', true ); $start = b2b_event_timestamp( $id, 'start' );
        echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></td><td>' . esc_html( $start ? b2b_local_date( b2b_date_format( 'j M Y H:i' ), $start ) : '—' ) . '</td><td>' . (int) $count . '</td><td>' . esc_html( '' === $max ? __( 'Unlimited', 'eventexpo' ) : max( 0, (int) $max - $count ) ) . '</td><td><a href="' . esc_url( b2b_get_manage_event_url( $id ) ) . ( '#ee-companies">' . __( 'Registrations', 'eventexpo' ) . '</a> · <a href="' ) . esc_url( b2b_get_manage_event_url( $id ) ) . ( '#ee-meetings">' . __( 'Meetings', 'eventexpo' ) . '</a></td></tr>' );
    }
    if ( ! $data['next'] ) { echo ( '<tr><td colspan="5">' . __( 'No upcoming events.', 'eventexpo' ) . '</td></tr>' ); }
    echo '</tbody></table></div>';
}
