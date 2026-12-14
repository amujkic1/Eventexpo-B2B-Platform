<?php
/** Shown on the signup page after a successful signup (UM's ?message=checkmail). */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$steps = array(
    array( 'label' => __( 'Registered', 'eventexpo' ), 'state' => 'done' ),
    array( 'label' => __( 'Confirm your email', 'eventexpo' ), 'state' => 'current' ),
    array( 'label' => __( 'Approval', 'eventexpo' ), 'state' => 'next' ),
    array( 'label' => __( 'Join events', 'eventexpo' ), 'state' => 'next' ),
);
?>
<section class="ee-checkmail" aria-labelledby="ee-checkmail-heading">
    <span class="ee-checkmail-icon" aria-hidden="true"><?php echo b2b_icon( 'mail' ); ?><span class="ee-checkmail-tick"><?php echo b2b_icon( 'check' ); ?></span></span>
    <h1 id="ee-checkmail-heading"><?php echo esc_html__( 'Check your email', 'eventexpo' ); ?></h1>
    <p class="ee-checkmail-lead"><?php echo esc_html__( 'Open the link we sent to your business email to confirm your address.', 'eventexpo' ); ?></p>
    <ol class="ee-checkmail-steps" aria-label="<?php echo esc_attr__( 'Your registration', 'eventexpo' ); ?>">
        <?php foreach ( $steps as $index => $step ) : ?>
            <li class="ee-checkmail-step is-<?php echo esc_attr( $step['state'] ); ?>"<?php echo 'current' === $step['state'] ? ' aria-current="step"' : ''; ?>>
                <span class="ee-checkmail-dot" aria-hidden="true"><?php echo 'done' === $step['state'] ? b2b_icon( 'check' ) : esc_html( $index + 1 ); ?></span>
                <strong><?php echo esc_html( $step['label'] ); ?><?php if ( 'done' === $step['state'] ) : ?><span class="screen-reader-text"> <?php echo esc_html__( '(done)', 'eventexpo' ); ?></span><?php endif; ?></strong>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
<p class="ee-checkmail-help"><?php echo esc_html__( 'No email? Check your spam folder or write to', 'eventexpo' ); ?> <a href="mailto:info@eventexpo.ba">info@eventexpo.ba</a>.</p>
