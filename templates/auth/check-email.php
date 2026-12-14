<?php
/** Shown on the signup page after a successful signup (UM's ?message=checkmail). */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$steps = array(
    array( 'label' => 'Registered', 'state' => 'done' ),
    array( 'label' => 'Confirm your email', 'state' => 'current' ),
    array( 'label' => 'Approval', 'state' => 'next' ),
    array( 'label' => 'Join events', 'state' => 'next' ),
);
?>
<section class="ee-checkmail" aria-labelledby="ee-checkmail-heading">
    <span class="ee-checkmail-icon" aria-hidden="true"><?php echo b2b_icon( 'mail' ); ?><span class="ee-checkmail-tick"><?php echo b2b_icon( 'check' ); ?></span></span>
    <h1 id="ee-checkmail-heading">Check your email</h1>
    <p class="ee-checkmail-lead">Open the link we sent to your business email to confirm your address.</p>
    <ol class="ee-checkmail-steps" aria-label="Your registration">
        <?php foreach ( $steps as $index => $step ) : ?>
            <li class="ee-checkmail-step is-<?php echo esc_attr( $step['state'] ); ?>"<?php echo 'current' === $step['state'] ? ' aria-current="step"' : ''; ?>>
                <span class="ee-checkmail-dot" aria-hidden="true"><?php echo 'done' === $step['state'] ? b2b_icon( 'check' ) : esc_html( $index + 1 ); ?></span>
                <strong><?php echo esc_html( $step['label'] ); ?><?php if ( 'done' === $step['state'] ) : ?><span class="screen-reader-text"> (done)</span><?php endif; ?></strong>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
<p class="ee-checkmail-help">No email? Check your spam folder or write to <a href="mailto:info@eventexpo.ba">info@eventexpo.ba</a>.</p>
