<?php
/**
 * Registration column of an event list card: status, places, deadline and the action.
 * The event page uses events/registration-card.
 *
 * @var array  $event     b2b_event_summary().
 * @var string $return_to Where the register action returns.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$registration = $event['registration'];
$state  = $registration['state'];
$places = $registration['places_left'];
$max    = (int) $event['max'];
$badges = array(
    'open'       => array( __( 'Open', 'eventexpo' ), 'open' ),
    'registered' => array( __( 'Registered', 'eventexpo' ), 'registered' ),
    'full'       => array( __( 'Full', 'eventexpo' ), 'muted' ),
    'closed'     => array( __( 'Registration closed', 'eventexpo' ), 'muted' ),
    'cancelled'  => array( __( 'Event cancelled', 'eventexpo' ), 'cancelled' ),
);
$show_places = null !== $places && $max > 0 && in_array( $state, array( 'open', 'registered', 'full', 'admin' ), true );
$taken = $show_places ? max( 0, min( 100, (int) round( ( $max - $places ) / $max * 100 ) ) ) : 0;
?>
<div class="ee-registration ee-registration-<?php echo esc_attr( $state ); ?>">
    <?php if ( isset( $badges[ $state ] ) ) : ?>
        <span class="ee-elist-badge is-<?php echo esc_attr( $badges[ $state ][1] ); ?>"><?php echo 'registered' === $state ? b2b_icon( 'check' ) : ''; ?><?php echo esc_html( $badges[ $state ][0] ); ?></span>
    <?php endif; ?>
    <?php if ( $show_places ) : ?>
        <div class="ee-elist-places">
            <p class="ee-places"><?php
                echo 0 === $places
                    ? esc_html__( 'No places left', 'eventexpo' )
                    /* translators: 1: places left, 2: capacity */
                    : wp_kses( sprintf( _n( '<strong>%1$s</strong> of %2$s place left', '<strong>%1$s</strong> of %2$s places left', $places, 'eventexpo' ), number_format_i18n( $places ), number_format_i18n( $max ) ), array( 'strong' => array() ) );
            ?></p>
            <span class="ee-elist-bar" role="img" aria-label="<?php echo esc_attr( sprintf( __( '%s%% of places taken', 'eventexpo' ), $taken ) ); ?>"><span style="width: <?php echo esc_attr( $taken ); ?>%"></span></span>
        </div>
    <?php endif; ?>
    <?php if ( $event['deadline'] && 'open' === $state ) : ?>
        <p class="ee-elist-deadline"><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( sprintf( __( 'Registration closes %s', 'eventexpo' ), $event['deadline'] ) ); ?></p>
    <?php endif; ?>
    <div class="ee-elist-action">
        <?php if ( 'open' === $state ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="b2b_register_event">
                <input type="hidden" name="event_id" value="<?php echo esc_attr( $event['id'] ); ?>">
                <input type="hidden" name="return_to" value="<?php echo esc_url( $return_to ); ?>">
                <?php wp_nonce_field( 'b2b_register_event_' . $event['id'], 'b2b_register_nonce', false ); ?>
                <button class="ee-button" type="submit" aria-label="<?php echo esc_attr( sprintf( __( 'Register for %s', 'eventexpo' ), $event['title'] ) ); ?>"><?php echo esc_html__( 'Register', 'eventexpo' ); ?></button>
            </form>
        <?php elseif ( 'full' === $state ) : ?>
            <button class="ee-button ee-button-outline" type="button" disabled><?php echo esc_html__( 'Registration full', 'eventexpo' ); ?></button>
        <?php else : ?>
            <a class="ee-button ee-button-outline" href="<?php echo esc_url( $event['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'View event: %s', 'eventexpo' ), $event['title'] ) ); ?>"><?php echo esc_html__( 'View event', 'eventexpo' ); ?><?php echo b2b_icon( 'arrow-right' ); ?></a>
        <?php endif; ?>
    </div>
</div>
