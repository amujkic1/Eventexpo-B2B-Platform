<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Handle the existing status POST from the event workspace. */
function b2b_handle_registration_status_request( $event_id ) {
    $message = '';
    $GLOBALS['b2b_registration_status_updated'] = false;
    if ( ! current_user_can( 'manage_options' ) || ! b2b_user_can_manage_event( get_current_user_id(), $event_id ) ) { return __( 'Access denied.', 'eventexpo' ); }
    if (
        isset( $_SERVER['REQUEST_METHOD'] ) &&
        'POST' === $_SERVER['REQUEST_METHOD'] &&
        isset( $_POST['b2b_update_registration_status'] )
    ) {
        $registration_id = isset( $_POST['registration_id'] )
            ? absint( $_POST['registration_id'] )
            : 0;

        $new_status = isset( $_POST['new_status'] )
            && is_string( $_POST['new_status'] )
            ? sanitize_key( wp_unslash( $_POST['new_status'] ) )
            : '';

        $nonce = isset( $_POST['b2b_status_nonce'] )
            && is_string( $_POST['b2b_status_nonce'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['b2b_status_nonce'] )
            )
            : '';

        if (
            ! wp_verify_nonce(
                $nonce,
                'b2b_update_registration_' . $registration_id
            )
        ) {
            $message = __( 'Security check failed.', 'eventexpo' );
        } elseif (
            (int) get_post_meta( $registration_id, 'event_id', true )
            !== (int) $event_id
        ) {
            $message = __( 'Invalid registration for this event.', 'eventexpo' );
        } else {
            $result = b2b_update_registration_status(
                $registration_id,
                $new_status
            );

            $GLOBALS['b2b_registration_status_updated'] = ! is_wp_error( $result );
            $message = is_wp_error( $result )
                ? $result->get_error_message()
                : __( 'Registration status updated successfully.', 'eventexpo' );
        }
    }

    return $message;
}

/** Process builder POSTs before output, then redirect on success (PRG). */
function b2b_handle_registration_field_request() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['b2b_field_action'] ) ) { return; }
    if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) { return; }
    $event_value = $_GET['event_id'] ?? '';
    $event_id = is_string( $event_value ) && preg_match( '/^[1-9][0-9]*$/D', $event_value ) ? (int) $event_value : 0;
    $action = isset( $_POST['b2b_field_action'] ) && is_string( $_POST['b2b_field_action'] ) ? wp_unslash( $_POST['b2b_field_action'] ) : '';
    $name = isset( $_POST['field_name'] ) && is_string( $_POST['field_name'] ) ? wp_unslash( $_POST['field_name'] ) : '';
    $nonce = isset( $_POST['b2b_field_nonce'] ) && is_string( $_POST['b2b_field_nonce'] ) ? wp_unslash( $_POST['b2b_field_nonce'] ) : '';
    $values = array(
        'label' => isset( $_POST['field_label'] ) && is_string( $_POST['field_label'] ) ? sanitize_text_field( wp_unslash( $_POST['field_label'] ) ) : '',
        'type' => isset( $_POST['field_type'] ) && is_string( $_POST['field_type'] ) ? wp_unslash( $_POST['field_type'] ) : '',
        'required' => isset( $_POST['field_required'] ),
    );
    $error = '';
    if ( ! $event_id || ! is_user_logged_in() || ! b2b_user_can_edit_event( get_current_user_id(), $event_id ) ) {
        $error = __( 'You are not authorized to manage these fields.', 'eventexpo' );
    } elseif ( ! wp_verify_nonce( $nonce, 'b2b_registration_field_' . $event_id . '_' . $action . '_' . $name ) ) {
        $error = __( 'Security check failed. Reload the page and try again.', 'eventexpo' );
    } elseif ( isset( $_POST['field_required'] ) && ( ! is_string( $_POST['field_required'] ) || '1' !== $_POST['field_required'] ) ) {
        $error = __( 'Invalid required setting.', 'eventexpo' );
    } elseif ( 'delete' === $action && ( $_POST['confirm_delete'] ?? null ) !== '1' ) {
        $error = __( 'Confirm deletion before deleting this field.', 'eventexpo' );
    } elseif ( isset( $_POST['field_name'] ) && ! is_string( $_POST['field_name'] ) ) {
        $error = __( 'Invalid field identifier.', 'eventexpo' );
    } else {
        $result = b2b_mutate_registration_field( $event_id, $action, $name, $values );
        if ( is_wp_error( $result ) ) { $error = $result->get_error_message(); }
    }
    if ( $error ) {
        $GLOBALS['b2b_field_failure'] = array( 'message' => $error, 'name' => $name, 'action' => $action, 'values' => $values );
        nocache_headers();
        return;
    }
    $results = array( 'add' => 'added', 'edit' => 'updated', 'delete' => 'deleted' );
    wp_safe_redirect( add_query_arg( 'field_result', $results[ $action ], b2b_admin_event_return_url( $event_id, 'fields', $_GET ) ) . '#ee-registration-fields', 303 );
    exit;
}
