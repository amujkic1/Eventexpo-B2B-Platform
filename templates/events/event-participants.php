<?php
/**
 * The participant list page of one event, for registered companies and
 * administrators: heading, then the list.
 *
 * @var int    $event_id
 * @var string $event_title
 * @var array  $participants See events/participants.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="ee-participants-page">
    <h1><?php echo esc_html__( 'Participants', 'eventexpo' ); ?></h1>
    <p class="ee-participants-event"><?php
        /* translators: %s: event name, linked to the event page */
        printf( esc_html__( 'Companies registered for %s', 'eventexpo' ), '<a href="' . esc_url( get_permalink( $event_id ) ) . '">' . esc_html( $event_title ) . '</a>' );
    ?></p>
    <?php echo b2b_render_template( 'events/participants', array( 'event_id' => $event_id, 'participants' => $participants ) ); ?>
</div>
