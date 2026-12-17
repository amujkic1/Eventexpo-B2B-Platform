<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<details class="ee-meeting-action"><summary><?php echo esc_html( $label ); ?></summary>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <input type="hidden" name="action" value="b2b_meeting_action"><input type="hidden" name="meeting_id" value="<?php echo esc_attr( $meeting->id ); ?>"><input type="hidden" name="meeting_action" value="<?php echo esc_attr( $action ); ?>">
    <?php if ( ! empty( $admin ) ) : foreach ( array( 'meeting_status', 'meeting_type', 'meeting_company', 'meeting_page' ) as $filter ) : ?><input type="hidden" name="<?php echo esc_attr( $filter ); ?>" value="<?php echo esc_attr( b2b_meeting_scalar( $_GET, $filter ) ); ?>"><?php endforeach; endif; ?>
    <?php wp_nonce_field( 'b2b_meeting_' . $action . '_' . $meeting->id, 'b2b_meeting_nonce' ); ?>
    <?php if ( 'link' === $action ) : ?><label><?php esc_html_e( 'Meeting link', 'eventexpo' ); ?><input type="url" name="value" value="<?php echo esc_attr( $meeting->link ); ?>" placeholder="https://" required></label><?php endif; ?>
    <?php if ( ! empty( $admin ) && 'cancel' === $action ) : ?><label><?php esc_html_e( 'Cancellation reason', 'eventexpo' ); ?><textarea name="value" maxlength="500" rows="2" required></textarea></label><?php endif; ?>
    <label class="ee-meeting-confirm"><input type="checkbox" name="confirm" value="1" required><?php echo esc_html( sprintf( __( 'Confirm: %s', 'eventexpo' ), $label ) ); ?></label>
    <button type="submit" class="<?php echo ! empty( $admin ) ? 'button button-primary' : 'ee-button'; ?>"><?php echo esc_html( $label ); ?></button>
</form></details>
