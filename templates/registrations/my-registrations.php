<?php
/**
 * My registrations (REG-06).
 *
 * @var array  $upcoming   Active registrations for events still to come, soonest first.
 * @var array  $past       Past, cancelled and cancelled-event registrations, most recent first.
 * @var array|null $notice
 * @var string $page_url
 * @var string $events_url
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$labels = array( 'active' => 'Registered', 'cancelled' => 'Cancelled by you' );
$row = static function ( $item, $page_url ) use ( $labels ) {
    $event = $item['event'];
    $status = 'active' === $item['status'] ? ( 'cancelled' === $item['event_status'] ? 'Event cancelled' : ( 'completed' === $item['event_status'] ? 'Event ended' : 'Registered' ) ) : $labels['cancelled'];
    $badge = 'Registered' === $status ? 'approved' : ( 'Event ended' === $status ? 'draft' : 'rejected' );
    ob_start();
    ?>
    <article class="ee-event-card" id="ee-registration-<?php echo esc_attr( $item['id'] ); ?>">
        <div class="ee-date"><span><?php echo esc_html( $event['date_parts']['month'] ); ?></span><strong><?php echo esc_html( $event['date_parts']['day'] ); ?></strong></div>
        <div class="ee-event-card-body">
            <?php if ( $event['type'] ) : ?><p class="ee-eyebrow"><?php echo esc_html( $event['type'] ); ?></p><?php endif; ?>
            <h3><a href="<?php echo esc_url( $event['url'] ); ?>"><?php echo esc_html( $event['title'] ); ?></a></h3>
            <div class="ee-meta">
                <span><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $event['date_label'] ); ?></span>
                <span><?php echo b2b_icon( 'online' === $event['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $event['location'] ?: 'Location to be announced' ); ?></span>
                <span>Registered on <?php echo esc_html( wp_date( 'j M Y', $item['registered_at'] ) ); ?></span>
                <?php if ( $item['cancelled_at'] ) : ?><span>Cancelled on <?php echo esc_html( wp_date( 'j M Y', $item['cancelled_at'] ) ); ?></span><?php endif; ?>
            </div>
        </div>
        <div class="ee-event-card-action">
            <div class="ee-registration">
                <span class="ee-badge ee-badge-<?php echo esc_attr( $badge ); ?>"><?php echo esc_html( $status ); ?></span>
                <?php if ( $item['can_cancel'] ) : ?>
                    <?php echo b2b_render_template( 'registrations/cancel-form', array( 'registration_id' => $item['id'], 'event_title' => $event['title'], 'return_to' => $page_url ) ); ?>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php
    return ob_get_clean();
};
?>
<div class="ee-page-heading">
    <div><h1>My registrations</h1><p>Events your company has registered for.</p></div>
    <a class="ee-button ee-button-outline" href="<?php echo esc_url( $events_url ); ?>">Browse events</a>
</div>
<?php if ( $notice ) : ?>
    <div class="ee-notice<?php echo $notice['error'] ? ' ee-notice-error' : ' ee-notice-success'; ?>" role="<?php echo $notice['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $notice['message'] ); ?></div>
<?php endif; ?>
<section class="ee-section" aria-labelledby="ee-upcoming-heading">
    <h2 id="ee-upcoming-heading">Upcoming</h2>
    <?php if ( $upcoming ) : ?>
        <div class="ee-event-cards"><?php foreach ( $upcoming as $item ) { echo $row( $item, $page_url ); } ?></div>
    <?php else : ?>
        <div class="ee-empty"><?php echo b2b_icon( 'calendar-days' ); ?><h3>No upcoming registrations</h3><p><a href="<?php echo esc_url( $events_url ); ?>">Browse events</a> to register your company.</p></div>
    <?php endif; ?>
</section>
<?php if ( $past ) : ?>
    <section class="ee-section" aria-labelledby="ee-past-heading">
        <h2 id="ee-past-heading">Past and cancelled</h2>
        <div class="ee-event-cards"><?php foreach ( $past as $item ) { echo $row( $item, $page_url ); } ?></div>
    </section>
<?php endif; ?>
