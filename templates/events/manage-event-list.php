<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="ee-page-heading"><div><h1><?php echo esc_html__( 'Event administration', 'eventexpo' ); ?></h1><p><?php echo esc_html__( 'Historical registrations and registration fields', 'eventexpo' ); ?></p></div><a class="ee-button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=event' ) ); ?>"><?php echo esc_html__( 'Create event in WordPress Admin', 'eventexpo' ); ?></a></div>
<?php if ( $events ) : ?>
<div class="ee-event-list">
    <?php foreach ( $events as $event ) : $date = b2b_date_parts( $event_dates[ $event->ID ] ); ?>
    <article class="ee-card ee-event-item">
        <div class="ee-date"><span><?php echo esc_html( $date['month'] ); ?></span><strong><?php echo esc_html( $date['day'] ); ?></strong></div>
        <div class="ee-grow"><div class="ee-row"><h2><?php echo esc_html( $event->post_title ); ?></h2><span class="ee-badge ee-badge-<?php echo esc_attr( $event->post_status ); ?>"><?php echo esc_html( b2b_status_label( $event->post_status ) ); ?></span></div><div class="ee-meta"><span><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $date['label'] ); ?></span></div></div>
        <div class="ee-actions"><?php if ( 'publish' === $event->post_status ) : ?><a class="ee-button ee-button-subtle" href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>"><?php echo esc_html__( 'View event', 'eventexpo' ); ?></a><?php endif; ?><a class="ee-button" href="<?php echo esc_url( b2b_get_manage_event_url( $event->ID ) ); ?>"><?php echo esc_html__( 'Manage', 'eventexpo' ); ?> <?php echo b2b_icon( 'arrow-right' ); ?></a></div>
    </article>
    <?php endforeach; ?>
</div>
<?php else : ?><div class="ee-empty"><?php echo b2b_icon( 'calendar-days' ); ?><h2><?php echo esc_html__( 'No events to manage', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'Create an event in WordPress Admin.', 'eventexpo' ); ?></p></div><?php endif; ?>
