<?php
/**
 * The event page's registration card, laid out like a receipt: a heading for
 * the company's state, the places taken and left, then Register or Cancel.
 *
 * @var array    $event            b2b_event_summary().
 * @var string   $return_to        Where the register and cancel actions return.
 * @var int|null $registered_count Active registrations, for administrators.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$registration = $event['registration'];
$state  = $registration['state'];
$places = $registration['places_left'];
$max    = null === $places ? 0 : (int) $event['max'];
$headings = array(
    'open'       => __( 'Join this event', 'eventexpo' ),
    'registered' => __( 'You are registered', 'eventexpo' ),
    'full'       => __( 'Fully booked', 'eventexpo' ),
    'closed'     => __( 'Registration closed', 'eventexpo' ),
    'cancelled'  => __( 'Event cancelled', 'eventexpo' ),
    'admin'      => __( 'Registrations', 'eventexpo' ),
);
$notes = array(
    'cancelled'  => __( 'This event has been cancelled.', 'eventexpo' ),
    'closed'     => $registration['message'],
    'full'       => __( 'All places have been taken.', 'eventexpo' ),
    'admin'      => __( 'Companies register here. Administrators cannot register.', 'eventexpo' ),
    'none'       => __( 'Only registered companies can register.', 'eventexpo' ),
);
// Taken places follow from the places left, so companies see no more than before.
$taken = $max ? $max - $places : $registered_count;
?>
<div class="ee-registration-receipt ee-registration-<?php echo esc_attr( $state ); ?>">
    <h3><?php echo esc_html( $headings[ $state ] ?? __( 'Join this event', 'eventexpo' ) ); ?></h3>
    <?php if ( null !== $taken || in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true ) ) : ?>
        <dl class="ee-receipt-rows">
            <?php if ( null !== $taken ) : ?>
                <div><dt><?php echo esc_html__( 'Registered companies', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $max ? sprintf( __( '%s of %s', 'eventexpo' ), number_format_i18n( $taken ), number_format_i18n( $max ) ) : number_format_i18n( $taken ) ); ?></dd></div>
            <?php endif; ?>
            <?php if ( in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true ) ) : ?>
                <div class="ee-receipt-total"><dt><?php echo esc_html__( 'Places left', 'eventexpo' ); ?></dt><dd><?php echo esc_html( null === $places ? __( 'No limit', 'eventexpo' ) : number_format_i18n( $places ) ); ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php if ( 'open' === $state ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="b2b_register_event">
            <input type="hidden" name="event_id" value="<?php echo esc_attr( $event['id'] ); ?>">
            <input type="hidden" name="return_to" value="<?php echo esc_url( $return_to ); ?>">
            <?php wp_nonce_field( 'b2b_register_event_' . $event['id'], 'b2b_register_nonce', false ); ?>
            <button class="ee-button ee-receipt-button" type="submit" aria-label="<?php echo esc_attr( sprintf( __( 'Register for %s', 'eventexpo' ), $event['title'] ) ); ?>"><?php echo esc_html__( 'Register', 'eventexpo' ); ?></button>
        </form>
        <p class="ee-receipt-note ee-receipt-confirmed"><?php echo b2b_icon( 'check' ); ?><?php echo esc_html__( 'Confirmed straight away', 'eventexpo' ); ?></p>
    <?php else : ?>
        <?php if ( ! empty( $notes[ $state ] ) ) : ?><p class="ee-receipt-note"><?php echo esc_html( $notes[ $state ] ); ?></p><?php endif; ?>
        <?php if ( 'registered' === $state && $registration['can_cancel'] ) : ?>
            <?php // Return to this card, where the result notice is shown. ?>
            <?php echo b2b_render_template( 'registrations/cancel-form', array( 'registration_id' => $registration['registration_id'], 'event_title' => $event['title'], 'return_to' => $return_to . '#ee-event-' . $event['id'] ) ); ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
