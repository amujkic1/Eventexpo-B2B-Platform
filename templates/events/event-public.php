<?php
/**
 * Event page for registered companies and administrators.
 *
 * @var int    $event_id
 * @var WP_Post $event
 * @var bool   $can_manage
 * @var array  $data          b2b_get_event_data().
 * @var string $status_label
 * @var string $format_label
 * @var string $date_label
 * @var string $deadline
 * @var bool   $deadline_passed
 * @var string $location
 * @var array|false|WP_Error $event_types
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$status = $data['status'];
$badge  = array( 'draft' => 'draft', 'published' => 'publish', 'in_progress' => 'publish', 'cancelled' => 'rejected' )[ $status ] ?? '';
?>
<div class="ee-page-heading">
    <div>
        <h1><?php echo esc_html( $event->post_title ); ?></h1>
        <div class="ee-meta">
            <?php if ( 'published' !== $status ) : ?><span class="ee-badge<?php echo $badge ? ' ee-badge-' . esc_attr( $badge ) : ''; ?>"><?php echo esc_html( $status_label ); ?></span><?php endif; ?>
            <?php if ( ! empty( $event_types ) && ! is_wp_error( $event_types ) ) : ?><span class="ee-badge"><?php echo esc_html( $event_types[0]->name ); ?></span><?php endif; ?>
            <span><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $date_label ); ?></span>
            <span><?php echo b2b_icon( 'online' === $data['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $location ?: 'Location to be announced' ); ?></span>
            <?php if ( $format_label && 'online' !== $data['format'] ) : ?><span><?php echo esc_html( $format_label ); ?></span><?php endif; ?>
        </div>
        <?php if ( $data['short_description'] ) : ?><p class="ee-lead"><?php echo esc_html( $data['short_description'] ); ?></p><?php endif; ?>
    </div>
    <?php if ( $can_manage ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( get_edit_post_link( $event_id ) ?: b2b_get_manage_event_url( $event_id ) ); ?>"><?php echo b2b_icon( 'settings-2' ); ?>Edit event</a><?php endif; ?>
</div>
<?php if ( 'cancelled' === $status ) : ?>
    <div class="ee-notice ee-notice-error" role="status">This event has been cancelled.</div>
<?php endif; ?>
<div class="ee-grid ee-two-column">
    <div class="ee-stack">
        <?php if ( has_post_thumbnail( $event_id ) ) : ?><figure class="ee-event-image"><?php echo get_the_post_thumbnail( $event_id, 'large' ); ?></figure><?php endif; ?>
        <section class="ee-section"><h2>About this event</h2><div class="ee-prose"><?php echo $event->post_content ? wp_kses_post( wpautop( $event->post_content ) ) : 'No event description provided.'; ?></div></section>
    </div>
    <aside class="ee-stack">
        <section class="ee-card">
            <h2>Event registration</h2>
            <?php if ( 'cancelled' === $status ) : ?>
                <p>Registration is closed because the event was cancelled.</p>
            <?php elseif ( 'completed' === $status ) : ?>
                <p>This event has ended.</p>
            <?php else : ?>
                <p>Registration for this event is currently unavailable.</p>
            <?php endif; ?>
            <dl class="ee-facts">
                <?php if ( $deadline ) : ?><dt>Registration deadline</dt><dd><?php echo esc_html( $deadline ); ?><?php echo $deadline_passed ? ' (passed)' : ''; ?></dd><?php endif; ?>
                <?php if ( $data['max_companies'] ) : ?><dt>Places</dt><dd><?php echo esc_html( number_format_i18n( (int) $data['max_companies'] ) ); ?> companies</dd><?php endif; ?>
                <?php if ( $data['meetings_in_person'] || $data['meetings_online'] ) : ?>
                    <dt>B2B meetings</dt><dd><?php echo esc_html( implode( ' and ', array_filter( array( $data['meetings_in_person'] ? 'In person' : '', $data['meetings_online'] ? 'Online' : '' ) ) ) ); ?></dd>
                <?php endif; ?>
            </dl>
        </section>
    </aside>
</div>
