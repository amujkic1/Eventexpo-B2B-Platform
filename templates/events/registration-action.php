<?php
/**
 * A company's registration state for one event, with the Register button when open.
 *
 * @var array  $event     b2b_event_summary().
 * @var string $return_to Where the register action returns.
 * @var bool   $detailed  Show deadline and places (event page) rather than the compact card form.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$registration = $event['registration'];
$state = $registration['state'];
$places = $registration['places_left'];
$labels = array( 'registered' => 'Registered', 'full' => 'Full', 'closed' => 'Closed', 'cancelled' => 'Cancelled' );
?>
<div class="ee-registration ee-registration-<?php echo esc_attr( $state ); ?>">
    <?php if ( 'open' === $state ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="b2b_register_event">
            <input type="hidden" name="event_id" value="<?php echo esc_attr( $event['id'] ); ?>">
            <input type="hidden" name="return_to" value="<?php echo esc_url( $return_to ); ?>">
            <?php wp_nonce_field( 'b2b_register_event_' . $event['id'], 'b2b_register_nonce', false ); ?>
            <button class="ee-button" type="submit" aria-label="Register for <?php echo esc_attr( $event['title'] ); ?>">Register</button>
        </form>
    <?php elseif ( isset( $labels[ $state ] ) ) : ?>
        <span class="ee-badge ee-badge-<?php echo esc_attr( 'registered' === $state ? 'approved' : ( 'cancelled' === $state ? 'rejected' : 'draft' ) ); ?>"><?php echo esc_html( $labels[ $state ] ); ?></span>
    <?php endif; ?>
    <?php if ( $detailed ) : ?>
        <p class="ee-registration-note">
            <?php
            if ( 'registered' === $state ) {
                echo esc_html( 'Your company is registered for this event.' );
            } elseif ( 'cancelled' === $state ) {
                echo esc_html( 'This event has been cancelled.' );
            } elseif ( 'closed' === $state ) {
                echo esc_html( $registration['message'] );
            } elseif ( 'full' === $state ) {
                echo esc_html( 'All places have been taken.' );
            } elseif ( 'open' === $state ) {
                echo esc_html( 'Registration is confirmed straight away.' );
            } elseif ( 'admin' === $state ) {
                echo esc_html( 'Companies register here. Administrators cannot register.' );
            } else {
                echo esc_html( 'Only registered companies can register.' );
            }
            ?>
        </p>
    <?php endif; ?>
    <?php if ( $detailed && 'registered' === $state && $registration['can_cancel'] ) : ?>
        <?php echo b2b_render_template( 'registrations/cancel-form', array( 'registration_id' => $registration['registration_id'], 'event_title' => $event['title'], 'return_to' => $return_to ) ); ?>
    <?php endif; ?>
    <?php if ( null !== $places && in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true ) ) : ?>
        <p class="ee-places"><?php echo esc_html( 0 === $places ? 'No places left' : sprintf( _n( '%s place left', '%s places left', $places ), number_format_i18n( $places ) ) ); ?></p>
    <?php endif; ?>
</div>
