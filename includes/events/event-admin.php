<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/*
 * Event administration in WP Admin (PRD §4.4).
 *
 * Saving rules:
 * - Drafts save whatever is entered; missing or invalid details are listed as
 *   warnings, because they are needed only before publishing.
 * - Publishing an event that is not live yet with invalid details saves it as a
 *   draft instead, and lists what to fix.
 * - Updating a live event with invalid details keeps it live with its last valid
 *   details, title, description and type, and lists what was not saved.
 */

function b2b_add_event_details_meta_box() {
    add_meta_box( 'b2b_event_details', __( 'Event details', 'eventexpo' ), 'b2b_render_event_details_meta_box', 'event', 'normal', 'high' );
    // The event image sits right under Publish, where administrators look for it.
    remove_meta_box( 'postimagediv', 'event', 'side' );
    add_meta_box( 'postimagediv', __( 'Event image', 'eventexpo' ), 'post_thumbnail_meta_box', 'event', 'side', 'high' );
}
add_action( 'add_meta_boxes', 'b2b_add_event_details_meta_box' );

function b2b_render_event_details_meta_box( $post ) {
    $details = b2b_stored_event_details( $post->ID );
    $status  = b2b_get_event_status( $post->ID );
    echo b2b_render_template( 'admin/event-details', array(
        'event_id'          => $post->ID,
        'details'           => $details,
        'status'            => $status,
        'status_label'      => b2b_event_status_labels()[ $status ],
        'cancelled_at'      => (int) get_post_meta( $post->ID, 'b2b_cancelled_at', true ),
        'has_registrations' => b2b_event_has_registrations( $post->ID ),
        'errors'            => b2b_event_save_errors( $post->ID )['errors'],
        'formats'           => b2b_event_formats(),
    ) );
}

/** The meta box was submitted for this post with a valid nonce. */
function b2b_event_details_submitted( $post_id ) {
    return isset( $_POST['b2b_event_details_nonce'], $_POST['post_ID'] )
        && (int) $_POST['post_ID'] === (int) $post_id
        && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['b2b_event_details_nonce'] ) ), 'b2b_save_event_details' );
}

/** Per-request outcome of an event save, shared between the hooks below. */
function b2b_event_save_state( $post_id, $state = null ) {
    static $states = array();
    if ( null !== $state ) {
        $states[ (int) $post_id ] = $state;
    }
    return $states[ (int) $post_id ] ?? null;
}

/**
 * Validate before WordPress writes the post, so the status can still change.
 * Runs for the edit screen and for Quick Edit; other code paths are trusted.
 */
function b2b_validate_event_before_save( $data, $postarr ) {
    $post_id = (int) ( $postarr['ID'] ?? 0 );
    if ( 'event' !== $data['post_type'] || ! $post_id || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id )
        || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || 'auto-draft' === $data['post_status'] ) {
        return $data;
    }
    $submitted  = b2b_event_details_submitted( $post_id );
    $quick_edit = wp_doing_ajax() && isset( $_POST['_inline_edit'] );
    $bulk_edit  = isset( $_REQUEST['bulk_edit'] ) && is_admin();
    if ( ! $submitted && ! $quick_edit && ! $bulk_edit ) {
        return $data;
    }

    $previous     = get_post( $post_id );
    $was_live     = $previous && in_array( $previous->post_status, array( 'publish', 'future' ), true );
    $going_live   = in_array( $data['post_status'], array( 'publish', 'future' ), true );
    $details      = $submitted ? b2b_read_event_details_input( $_POST ) : b2b_stored_event_details( $post_id );
    $type_ids     = $submitted && isset( $postarr['tax_input']['event_type'] )
        ? array_filter( array_map( 'absint', (array) $postarr['tax_input']['event_type'] ) )
        : wp_get_object_terms( $post_id, 'event_type', array( 'fields' => 'ids' ) );
    $errors = b2b_validate_event_details( $details, array(
        'post_title'   => wp_unslash( $data['post_title'] ),
        'post_content' => wp_unslash( $data['post_content'] ),
        'event_types'  => is_wp_error( $type_ids ) ? array() : $type_ids,
    ) );

    $mode = 'save';
    if ( $errors && $going_live ) {
        if ( $was_live ) {
            $mode = 'keep';
            $data['post_status']  = $previous->post_status;
            $data['post_title']   = wp_slash( $previous->post_title );
            $data['post_content'] = wp_slash( $previous->post_content );
        } else {
            $mode = 'draft';
            $data['post_status'] = 'draft';
        }
    }
    b2b_event_save_state( $post_id, array(
        'mode'      => $mode,
        'errors'    => $errors,
        'submitted' => $submitted,
        'details'   => $details,
        'types'     => wp_get_object_terms( $post_id, 'event_type', array( 'fields' => 'ids' ) ),
        // A valid update of a live event notifies registered companies of what changed.
        'notify'    => $submitted && $was_live && 'save' === $mode && 'publish' === $data['post_status'],
        'before'    => $was_live ? array_merge( b2b_stored_event_details( $post_id ), array( 'title' => $previous->post_title ) ) : array(),
        'title'     => wp_unslash( $data['post_title'] ),
    ) );
    return $data;
}
add_filter( 'wp_insert_post_data', 'b2b_validate_event_before_save', 10, 2 );

function b2b_save_event_details( $post_id ) {
    $state = b2b_event_save_state( $post_id );
    if ( ! $state || ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    if ( 'keep' === $state['mode'] ) {
        // wp_insert_post() has already applied the submitted types; restore the live ones.
        if ( ! is_wp_error( $state['types'] ) ) {
            wp_set_object_terms( $post_id, $state['types'], 'event_type' );
        }
    } elseif ( $state['submitted'] ) {
        $saved_details = b2b_save_event_details_meta( $post_id, $state['details'] );
        if ( is_wp_error( $saved_details ) ) {
            $state['errors']['meeting_intervals'] = $saved_details->get_error_message();
            $state['notify'] = false;
        }
    }

    $cancelling = $state['submitted'] && ! empty( $_POST['b2b_cancel_event'] );
    if ( $cancelling ) {
        $cancelled = b2b_cancel_event( $post_id );
        if ( is_wp_error( $cancelled ) ) {
            $state['errors']['cancel'] = $cancelled->get_error_message();
        }
    }
    // A cancellation sends its own notice, so changes saved with it are not announced twice.
    if ( $state['notify'] && ! $cancelling && 'cancelled' !== b2b_get_event_status( $post_id ) ) {
        $changes = b2b_event_changes( $state['before'], array_merge( $state['details'], array( 'title' => $state['title'] ) ) );
        if ( $changes ) {
            /** Registered companies are told by email and in-app (event-notifications.php). */
            do_action( 'b2b_event_changed', $post_id, $changes );
        }
    }
    $key = 'b2b_event_errors_' . get_current_user_id() . '_' . $post_id;
    b2b_event_save_errors( $post_id, true );
    if ( $state['errors'] ) {
        set_transient( $key, array( 'mode' => $state['mode'], 'errors' => $state['errors'] ), 5 * MINUTE_IN_SECONDS );
    } else {
        delete_transient( $key );
    }
}
add_action( 'save_post_event', 'b2b_save_event_details' );

/** The last save's messages for the current user: read once, then cleared, but kept for this request. */
function b2b_event_save_errors( $post_id, $reset = false ) {
    static $read = array();
    $post_id = (int) $post_id;
    if ( $reset ) {
        unset( $read[ $post_id ] );
        return null;
    }
    if ( ! isset( $read[ $post_id ] ) ) {
        $key = 'b2b_event_errors_' . get_current_user_id() . '_' . $post_id;
        $value = get_transient( $key );
        delete_transient( $key );
        $read[ $post_id ] = is_array( $value ) ? $value : array( 'mode' => '', 'errors' => array() );
    }
    return $read[ $post_id ];
}

/** A demoted save must not report "Post published". */
function b2b_event_redirect_message( $location, $post_id ) {
    $state = b2b_event_save_state( $post_id );
    if ( $state && 'draft' === $state['mode'] ) {
        $location = add_query_arg( 'message', 10, $location );
    }
    return $location;
}
add_filter( 'redirect_post_location', 'b2b_event_redirect_message', 10, 2 );

function b2b_event_admin_notice() {
    $screen = get_current_screen();
    if ( ! $screen || 'event' !== $screen->post_type || 'post' !== $screen->base || empty( $_GET['post'] ) ) {
        return;
    }
    $saved = b2b_event_save_errors( absint( $_GET['post'] ) );
    if ( ! $saved['errors'] ) {
        return;
    }
    $intro = array(
        'draft' => __( 'The event was saved as a draft, not published. Fix these details to publish it:', 'eventexpo' ),
        'keep'  => __( 'The event is still published with its previous details. These changes were not saved:', 'eventexpo' ),
        'save'  => __( 'Saved. Before this event can be published, fix these details:', 'eventexpo' ),
    );
    echo '<div class="notice notice-' . ( 'save' === $saved['mode'] ? 'warning' : 'error' ) . '"><p><strong>'
        . esc_html( $intro[ $saved['mode'] ] ?? $intro['save'] ) . '</strong></p><ul style="list-style:disc;padding-left:20px">';
    foreach ( $saved['errors'] as $message ) {
        echo '<li>' . esc_html( $message ) . '</li>';
    }
    echo '</ul></div>';
}
add_action( 'admin_notices', 'b2b_event_admin_notice' );

/** Events with registrations can be cancelled, not deleted (PRD §4.4 recommendation). */
function b2b_restrict_event_deletion( $caps, $cap, $user_id, $args ) {
    if ( 'delete_post' === $cap && ! empty( $args[0] ) && 'event' === get_post_type( $args[0] ) && b2b_event_has_registrations( $args[0] ) ) {
        $caps[] = 'do_not_allow';
    }
    return $caps;
}
add_filter( 'map_meta_cap', 'b2b_restrict_event_deletion', 10, 4 );

function b2b_event_admin_columns( $columns ) {
    $date = $columns['date'] ?? null;
    unset( $columns['date'] );
    $columns['b2b_starts'] = __( 'Starts', 'eventexpo' );
    $columns['b2b_status'] = __( 'Event status', 'eventexpo' );
    if ( $date ) {
        $columns['date'] = $date;
    }
    return $columns;
}
add_filter( 'manage_event_posts_columns', 'b2b_event_admin_columns' );

function b2b_event_admin_column( $column, $post_id ) {
    if ( 'b2b_starts' === $column ) {
        $data = b2b_get_event_data( $post_id );
        echo esc_html( $data['start_at'] ? b2b_format_event_range( $data['start_at'], '' ) : '—' );
    } elseif ( 'b2b_status' === $column ) {
        echo esc_html( b2b_event_status_labels()[ b2b_get_event_status( $post_id ) ] );
    }
}
add_action( 'manage_event_posts_custom_column', 'b2b_event_admin_column', 10, 2 );
