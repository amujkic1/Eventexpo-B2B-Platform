<?php
/** @var int $user_id @var bool $setup_failed @var string $setup_message */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="ee-page-heading"><h1><?php echo esc_html__( 'My company', 'eventexpo' ); ?></h1></div>
<?php if ( $setup_message ) : ?><div class="ee-notice" role="status"><?php echo esc_html( $setup_message ); ?></div><?php endif; ?>
<div class="ee-empty">
    <?php echo b2b_icon( 'building-2' ); ?>
    <?php if ( $setup_failed ) : ?>
        <h2><?php echo esc_html__( 'Your company profile was not created', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'Try again, or contact EventExpo if this keeps happening.', 'eventexpo' ); ?></p>
        <form method="post"><?php wp_nonce_field( 'b2b_retry_company_setup_' . $user_id, 'b2b_setup_nonce' ); ?><button class="ee-button" type="submit" name="b2b_retry_company_setup" value="1"><?php echo esc_html__( 'Try again', 'eventexpo' ); ?></button></form>
    <?php else : ?>
        <h2><?php echo esc_html__( 'No company connected', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'No company profile is connected to your account.', 'eventexpo' ); ?></p>
    <?php endif; ?>
</div>
