<?php
/**
 * Registered companies for administrators (EVT-09, PRD §6.3): the list in the
 * event workspace and its CSV export. Administrators only.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Rows for one event: company, contact person and registration dates. $status: active, cancelled or '' for all. */
function b2b_get_event_registration_rows( $event_id, $status = '' ) {
    global $wpdb;
    if ( ! b2b_company_registrations_ready() ) {
        return array();
    }
    $table = b2b_company_registration_table();
    $sql = "SELECT * FROM $table WHERE event_id = %d";
    $args = array( $event_id );
    if ( in_array( $status, array( 'active', 'paused', 'cancelled' ), true ) ) {
        $sql .= ' AND status = %s';
        $args[] = $status;
    }
    $rows = $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY registered_at ASC, id ASC', $args ) );
    $out = array();
    foreach ( $rows as $row ) {
        $company_id = (int) $row->company_id;
        $user = get_userdata( (int) $row->user_id );
        $industries = wp_get_post_terms( $company_id, 'industry' );
        $out[] = array(
            'id'            => (int) $row->id,
            'company_id'    => $company_id,
            'company'       => 'company' === get_post_type( $company_id ) ? get_the_title( $company_id ) : __( '(deleted company)', 'eventexpo' ),
            'tax_id'        => get_post_meta( $company_id, 'tax_id', true ),
            'industry'      => is_wp_error( $industries ) ? '' : implode( ', ', array_map( 'b2b_term_name', $industries ) ),
            'city'          => get_post_meta( $company_id, 'city', true ),
            'country'       => get_post_meta( $company_id, 'country', true ),
            'contact'       => $user ? ( trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name ) : '',
            'email'         => $user ? $user->user_email : get_post_meta( $company_id, 'email', true ),
            'phone'         => get_post_meta( $company_id, 'phone', true ),
            'status'        => $row->status,
            'registered_at' => $row->registered_at ? b2b_local_date( b2b_date_format( 'Y-m-d H:i' ), strtotime( $row->registered_at . ' UTC' ) ) : '',
            'cancelled_at'  => $row->cancelled_at ? b2b_local_date( b2b_date_format( 'Y-m-d H:i' ), strtotime( $row->cancelled_at . ' UTC' ) ) : '',
        );
    }
    return $out;
}

function b2b_registration_export_url( $event_id, $status = '' ) {
    return wp_nonce_url( add_query_arg( array_filter( array( 'action' => 'b2b_export_registrations', 'event_id' => (int) $event_id, 'status' => $status ) ), admin_url( 'admin-post.php' ) ),
        'b2b_export_registrations_' . (int) $event_id );
}

/** Spreadsheet apps run cells starting with these characters as formulas; prefix them so they stay text. */
function b2b_csv_cell( $value ) {
    $value = (string) $value;
    return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $value : $value;
}

function b2b_handle_export_registrations() {
    $event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
    $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
    if ( ! current_user_can( 'manage_options' ) || ! b2b_user_can_manage_event( get_current_user_id(), $event_id )
        || ! wp_verify_nonce( $nonce, 'b2b_export_registrations_' . $event_id ) ) {
        wp_die( esc_html( __( 'You are not allowed to export these registrations.', 'eventexpo' ) ), '', array( 'response' => 403 ) );
    }
    $status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
    $rows = b2b_get_event_registration_rows( $event_id, $status );
    $filename = sanitize_file_name( get_post_field( 'post_name', $event_id ) ?: 'event-' . $event_id ) . '-registrations.csv';
    nocache_headers();
    header( 'Content-Type: text/csv; charset=UTF-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    header( 'X-Content-Type-Options: nosniff' );
    $out = fopen( 'php://output', 'w' );
    fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 byte order mark, so Excel reads the encoding.
    $columns = array( 'company' => __( 'Company', 'eventexpo' ), 'tax_id' => __( 'Company ID / tax number', 'eventexpo' ), 'industry' => __( 'Industry', 'eventexpo' ), 'city' => __( 'City', 'eventexpo' ), 'country' => __( 'Country', 'eventexpo' ),
        'contact' => __( 'Contact person', 'eventexpo' ), 'email' => __( 'Email', 'eventexpo' ), 'phone' => __( 'Phone', 'eventexpo' ), 'status' => __( 'Status', 'eventexpo' ), 'registered_at' => __( 'Registered at', 'eventexpo' ), 'cancelled_at' => __( 'Cancelled at', 'eventexpo' ) );
    fputcsv( $out, array_values( $columns ), ',', '"', '' );
    foreach ( $rows as $row ) {
        fputcsv( $out, array_map( 'b2b_csv_cell', array_values( array_intersect_key( array_replace( $columns, $row ), $columns ) ) ), ',', '"', '' );
    }
    fclose( $out );
    exit;
}
add_action( 'admin_post_b2b_export_registrations', 'b2b_handle_export_registrations' );
add_action( 'admin_post_nopriv_b2b_export_registrations', 'b2b_handle_export_registrations' );
