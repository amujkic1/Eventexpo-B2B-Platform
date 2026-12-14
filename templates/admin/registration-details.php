<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<p><strong><?php esc_html_e( 'Event:', 'eventexpo' ); ?></strong> <?php echo esc_html( $event_title ); ?></p>
<p><strong><?php esc_html_e( 'Status:', 'eventexpo' ); ?></strong> <?php echo esc_html( $status ?: 'pending' ); ?></p>
<hr>
<h3><?php echo esc_html__( 'Submitted Answers', 'eventexpo' ); ?></h3>
<?php if ( ! $has_answers ) : ?>
    <p><?php echo esc_html__( 'No answers available.', 'eventexpo' ); ?></p>
<?php else : ?>
    <?php echo b2b_render_template( 'registrations/registration-answers', compact( 'answer_rows' ) ); ?>
<?php endif; ?>
