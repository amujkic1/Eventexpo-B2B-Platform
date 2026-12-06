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
    'open'       => 'Join this event',
    'registered' => 'You are registered',
    'full'       => 'Fully booked',
    'closed'     => 'Registration closed',
    'cancelled'  => 'Event cancelled',
    'admin'      => 'Registrations',
);
$notes = array(
    'registered' => 'Your company is registered for this event.',
    'cancelled'  => 'This event has been cancelled.',
    'closed'     => $registration['message'],
    'full'       => 'All places have been taken.',
    'admin'      => 'Companies register here. Administrators cannot register.',
    'none'       => 'Only registered companies can register.',
);
// Taken places follow from the places left, so companies see no more than before.
$taken = $max ? $max - $places : $registered_count;
?>
<div class="ee-registration-receipt ee-registration-<?php echo esc_attr( $state ); ?>">
    <h3><?php echo esc_html( $headings[ $state ] ?? 'Join this event' ); ?></h3>
    <?php if ( null !== $taken || in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true ) ) : ?>
        <dl class="ee-receipt-rows">
            <?php if ( null !== $taken ) : ?>
                <div><dt>Registered companies</dt><dd><?php echo esc_html( $max ? sprintf( '%s of %s', number_format_i18n( $taken ), number_format_i18n( $max ) ) : number_format_i18n( $taken ) ); ?></dd></div>
            <?php endif; ?>
            <?php if ( in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true ) ) : ?>
                <div class="ee-receipt-total"><dt>Places left</dt><dd><?php echo esc_html( null === $places ? 'No limit' : number_format_i18n( $places ) ); ?></dd></div>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php if ( 'open' === $state ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="b2b_register_event">
            <input type="hidden" name="event_id" value="<?php echo esc_attr( $event['id'] ); ?>">
            <input type="hidden" name="return_to" value="<?php echo esc_url( $return_to ); ?>">
            <?php wp_nonce_field( 'b2b_register_event_' . $event['id'], 'b2b_register_nonce', false ); ?>
            <button class="ee-button ee-receipt-button" type="submit" aria-label="Register for <?php echo esc_attr( $event['title'] ); ?>">Register</button>
        </form>
        <p class="ee-receipt-note ee-receipt-confirmed"><?php echo b2b_icon( 'check' ); ?>Confirmed straight away</p>
    <?php else : ?>
        <?php if ( ! empty( $notes[ $state ] ) ) : ?><p class="ee-receipt-note"><?php echo esc_html( $notes[ $state ] ); ?></p><?php endif; ?>
        <?php if ( 'registered' === $state && $registration['can_cancel'] ) : ?>
            <?php // Return to this card, where the result notice is shown. ?>
            <?php echo b2b_render_template( 'registrations/cancel-form', array( 'registration_id' => $registration['registration_id'], 'event_title' => $event['title'], 'return_to' => $return_to . '#ee-event-' . $event['id'] ) ); ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
