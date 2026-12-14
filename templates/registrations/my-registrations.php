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
$labels = array( 'active' => __( 'Registered', 'eventexpo' ), 'cancelled' => __( 'Cancelled by you', 'eventexpo' ) );
$row = static function ( $item, $page_url ) use ( $labels ) {
    $event = $item['event'];
    $status = 'active' === $item['status'] ? ( 'cancelled' === $item['event_status'] ? __( 'Event cancelled', 'eventexpo' ) : ( 'completed' === $item['event_status'] ? __( 'Event ended', 'eventexpo' ) : __( 'Registered', 'eventexpo' ) ) ) : $labels['cancelled'];
    $badge = __( 'Registered', 'eventexpo' ) === $status ? 'approved' : ( __( 'Event ended', 'eventexpo' ) === $status ? 'draft' : 'rejected' );
    ob_start();
    ?>
    <article class="ee-event-card" id="ee-registration-<?php echo esc_attr( $item['id'] ); ?>">
        <div class="ee-date"><span><?php echo esc_html( $event['date_parts']['month'] ); ?></span><strong><?php echo esc_html( $event['date_parts']['day'] ); ?></strong></div>
        <div class="ee-event-card-body">
            <?php if ( $event['type'] ) : ?><p class="ee-eyebrow"><?php echo esc_html( $event['type'] ); ?></p><?php endif; ?>
            <h3><a href="<?php echo esc_url( $event['url'] ); ?>"><?php echo esc_html( $event['title'] ); ?></a></h3>
            <div class="ee-meta">
                <span><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $event['date_label'] ); ?></span>
                <span><?php echo b2b_icon( 'online' === $event['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $event['location'] ?: __( 'Location to be announced', 'eventexpo' ) ); ?></span>
                <span><?php echo esc_html( sprintf( __( 'Registered on %s', 'eventexpo' ), b2b_local_date( b2b_date_format( 'j M Y' ), $item['registered_at'] ) ) ); ?></span>
                <?php if ( $item['cancelled_at'] ) : ?><span><?php echo esc_html( sprintf( __( 'Cancelled on %s', 'eventexpo' ), b2b_local_date( b2b_date_format( 'j M Y' ), $item['cancelled_at'] ) ) ); ?></span><?php endif; ?>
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
    <div><h1><?php echo esc_html__( 'My registrations', 'eventexpo' ); ?></h1><p><?php echo esc_html__( 'Events your company has registered for.', 'eventexpo' ); ?></p></div>
    <a class="ee-button ee-button-outline" href="<?php echo esc_url( $events_url ); ?>"><?php echo esc_html__( 'Browse events', 'eventexpo' ); ?></a>
</div>
<?php if ( $notice ) : ?>
    <div class="ee-notice<?php echo $notice['error'] ? ' ee-notice-error' : ' ee-notice-success'; ?>" role="<?php echo $notice['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $notice['message'] ); ?></div>
<?php endif; ?>
<section class="ee-section" aria-labelledby="ee-upcoming-heading">
    <h2 id="ee-upcoming-heading"><?php echo esc_html__( 'Upcoming', 'eventexpo' ); ?></h2>
    <?php if ( $upcoming ) : ?>
        <div class="ee-event-cards"><?php foreach ( $upcoming as $item ) { echo $row( $item, $page_url ); } ?></div>
    <?php else : ?>
        <div class="ee-empty"><?php echo b2b_icon( 'calendar-days' ); ?><h3><?php echo esc_html__( 'No upcoming registrations', 'eventexpo' ); ?></h3><p><?php echo wp_kses_post( sprintf( __( '%s to register your company.', 'eventexpo' ), '<a href="' . esc_url( $events_url ) . '">' . esc_html__( 'Browse events', 'eventexpo' ) . '</a>' ) ); ?></p></div>
    <?php endif; ?>
</section>
<?php if ( $past ) : ?>
    <section class="ee-section" aria-labelledby="ee-past-heading">
        <h2 id="ee-past-heading"><?php echo esc_html__( 'Past and cancelled', 'eventexpo' ); ?></h2>
        <div class="ee-event-cards"><?php foreach ( $past as $item ) { echo $row( $item, $page_url ); } ?></div>
    </section>
<?php endif; ?>
