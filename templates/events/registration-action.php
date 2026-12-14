<?php
/**
 * A company's registration state on an event list card, with the Register button when open.
 * The event page uses events/registration-card.
 *
 * @var array  $event     b2b_event_summary().
 * @var string $return_to Where the register action returns.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$registration = $event['registration'];
$state = $registration['state'];
$places = $registration['places_left'];
$labels = array( 'registered' => __( 'Registered', 'eventexpo' ), 'full' => __( 'Full', 'eventexpo' ), 'closed' => __( 'Closed', 'eventexpo' ), 'cancelled' => __( 'Cancelled', 'eventexpo' ) );
?>
<div class="ee-registration ee-registration-<?php echo esc_attr( $state ); ?>">
    <?php if ( 'open' === $state ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="b2b_register_event">
            <input type="hidden" name="event_id" value="<?php echo esc_attr( $event['id'] ); ?>">
            <input type="hidden" name="return_to" value="<?php echo esc_url( $return_to ); ?>">
            <?php wp_nonce_field( 'b2b_register_event_' . $event['id'], 'b2b_register_nonce', false ); ?>
            <button class="ee-button" type="submit" aria-label="<?php echo esc_attr( sprintf( __( 'Register for %s', 'eventexpo' ), $event['title'] ) ); ?>"><?php echo esc_html__( 'Register', 'eventexpo' ); ?></button>
        </form>
    <?php elseif ( isset( $labels[ $state ] ) ) : ?>
        <span class="ee-badge ee-badge-<?php echo esc_attr( 'registered' === $state ? 'approved' : ( 'cancelled' === $state ? 'rejected' : 'draft' ) ); ?>"><?php echo esc_html( $labels[ $state ] ); ?></span>
    <?php endif; ?>
    <?php if ( null !== $places && in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true ) ) : ?>
        <p class="ee-places"><?php echo esc_html( 0 === $places ? __( 'No places left', 'eventexpo' ) : sprintf( _n( '%s place left', '%s places left', $places, 'eventexpo' ), number_format_i18n( $places ) ) ); ?></p>
    <?php endif; ?>
</div>
