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
<nav class="ee-event-band ee-plist-crumbs" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'eventexpo' ); ?>">
    <ol class="ee-event-band-in">
        <li><a href="<?php echo esc_url( $events_url ); ?>"><?php echo esc_html__( 'Events', 'eventexpo' ); ?></a></li>
        <li aria-hidden="true"><?php echo b2b_icon( 'chevron-right' ); ?></li>
        <li><a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php echo esc_html( $event_title ); ?></a></li>
        <li aria-hidden="true"><?php echo b2b_icon( 'chevron-right' ); ?></li>
        <li aria-current="page"><?php echo esc_html__( 'Participants', 'eventexpo' ); ?></li>
    </ol>
</nav>
<div class="ee-participants-page">
    <h1><?php echo esc_html__( 'Participants', 'eventexpo' ); ?></h1>
    <p class="ee-participants-event"><?php
        /* translators: %s: event name, linked to the event page */
        printf( esc_html__( 'Companies registered for %s', 'eventexpo' ), '<a href="' . esc_url( get_permalink( $event_id ) ) . '">' . esc_html( $event_title ) . '</a>' );
    ?></p>
    <?php echo b2b_render_template( 'events/participants', array( 'event_id' => $event_id, 'participants' => $participants ) ); ?>
</div>
