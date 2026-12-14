<?php
/**
 * Cancel registration button. ui.js asks for confirmation before submitting.
 *
 * @var int    $registration_id
 * @var string $event_title
 * @var string $return_to
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ee-confirm="<?php echo esc_attr( sprintf( __( 'Cancel your registration for %s? Your place will be released.', 'eventexpo' ), $event_title ) ); ?>">
    <input type="hidden" name="action" value="b2b_cancel_registration">
    <input type="hidden" name="registration_id" value="<?php echo esc_attr( $registration_id ); ?>">
    <input type="hidden" name="return_to" value="<?php echo esc_url( $return_to ); ?>">
    <?php wp_nonce_field( 'b2b_cancel_registration_' . $registration_id, 'b2b_cancel_nonce', false ); ?>
    <button class="ee-button ee-button-outline" type="submit" aria-label="<?php echo esc_attr( sprintf( __( 'Cancel registration for %s', 'eventexpo' ), $event_title ) ); ?>"><?php echo esc_html__( 'Cancel registration', 'eventexpo' ); ?></button>
</form>
