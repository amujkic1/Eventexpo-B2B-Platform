<?php
/**
 * The participant list page of one event, for registered companies and
 * administrators: the event page's breadcrumb band, then the list.
 *
 * @var int    $event_id
 * @var string $event_title
 * @var string $events_url
 * @var array  $participants See events/participants.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<nav class="ee-event-band" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'eventexpo' ); ?>">
    <div class="ee-event-band-in">
        <a href="<?php echo esc_url( $events_url ); ?>"><?php echo esc_html__( 'Events', 'eventexpo' ); ?></a>
        <?php echo b2b_icon( 'chevron-right' ); ?>
        <a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php echo esc_html( $event_title ); ?></a>
        <?php echo b2b_icon( 'chevron-right' ); ?>
        <span aria-current="page"><?php echo esc_html__( 'Participants', 'eventexpo' ); ?></span>
    </div>
</nav>
<div class="ee-participants-page">
    <h1><?php echo esc_html__( 'Participants', 'eventexpo' ); ?></h1>
    <p class="ee-participants-event"><?php echo esc_html( $event_title ); ?></p>
    <?php echo b2b_render_template( 'events/participants', array( 'event_id' => $event_id, 'participants' => $participants ) ); ?>
</div>
