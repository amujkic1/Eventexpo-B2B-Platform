<?php
/**
 * Event page for registered companies and administrators, laid out as in the
 * Furniro design: cream breadcrumb band, cover image beside the event summary
 * and registration, then the full description and the participants.
 *
 * @var int    $event_id
 * @var WP_Post $event
 * @var bool   $can_manage
 * @var array  $data          b2b_get_event_data().
 * @var string $status_label
 * @var string $format_label
 * @var string $date_label
 * @var string $start_label
 * @var string $end_label
 * @var string $events_url
 * @var string $deadline
 * @var bool   $deadline_passed
 * @var string $location
 * @var array|false|WP_Error $event_types
 * @var array  $summary        b2b_event_summary(), including the registration state.
 * @var array|null $notice     Result of the last register action.
 * @var int|null $registered_count Active registrations, for administrators.
 * @var array|null $participants   The participant list, for registered companies and administrators.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$status = $data['status'];
$badge  = array( 'draft' => 'draft', 'published' => 'publish', 'in_progress' => 'publish', 'cancelled' => 'rejected' )[ $status ] ?? '';
$type   = ! empty( $event_types ) && ! is_wp_error( $event_types ) ? $event_types[0]->name : '';
$meetings = implode( ' and ', array_filter( array( $data['meetings_in_person'] ? 'In person' : '', $data['meetings_online'] ? 'Online' : '' ) ) );
?>
<nav class="ee-event-band" aria-label="Breadcrumb">
    <div class="ee-event-band-in">
        <a href="<?php echo esc_url( $events_url ); ?>">Events</a>
        <?php echo b2b_icon( 'chevron-right' ); ?>
        <span aria-current="page"><?php echo esc_html( $event->post_title ); ?></span>
    </div>
</nav>
<?php if ( $notice ) : ?>
    <div class="ee-notice<?php echo $notice['error'] ? ' ee-notice-error' : ' ee-notice-success'; ?>" role="<?php echo $notice['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $notice['message'] ); ?></div>
<?php endif; ?>
<?php if ( 'cancelled' === $status ) : ?>
    <div class="ee-notice ee-notice-error" role="status">This event has been cancelled.</div>
<?php endif; ?>

<div class="ee-event-hero">
    <figure class="ee-event-cover<?php echo has_post_thumbnail( $event_id ) ? '' : ' ee-event-cover-empty'; ?>">
        <?php if ( has_post_thumbnail( $event_id ) ) : ?>
            <?php
            // The cover is the first thing on the page: load it at once and keep lazy-load plugins away from it.
            echo get_the_post_thumbnail( $event_id, 'large', array(
                'alt' => '', 'class' => 'skip-lazy no-lazy', 'loading' => 'eager', 'fetchpriority' => 'high',
                'decoding' => 'async', 'data-skip-lazy' => '1', 'data-no-lazy' => '1',
            ) );
            ?>
        <?php else : ?>
            <?php echo b2b_icon( 'image' ); ?>
        <?php endif; ?>
    </figure>

    <div class="ee-event-intro">
        <div class="ee-event-tags">
            <?php if ( $type ) : ?><span class="ee-event-type"><?php echo esc_html( $type ); ?></span><?php endif; ?>
            <?php if ( 'published' !== $status ) : ?><span class="ee-badge<?php echo $badge ? ' ee-badge-' . esc_attr( $badge ) : ''; ?>"><?php echo esc_html( $status_label ); ?></span><?php endif; ?>
        </div>
        <h1><?php echo esc_html( $event->post_title ); ?></h1>
        <ul class="ee-event-when">
            <li><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $date_label ); ?></li>
            <li><?php echo b2b_icon( 'online' === $data['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $location ?: 'Location to be announced' ); ?></li>
        </ul>
        <?php if ( $data['short_description'] ) : ?><p class="ee-event-summary"><?php echo esc_html( $data['short_description'] ); ?></p><?php endif; ?>

        <section class="ee-event-register" id="ee-event-<?php echo esc_attr( $event_id ); ?>" aria-labelledby="ee-registration-heading">
            <h2 id="ee-registration-heading">Event registration</h2>
            <?php echo b2b_render_template( 'events/registration-action', array( 'event' => $summary, 'return_to' => get_permalink( $event_id ), 'detailed' => true ) ); ?>
        </section>

        <dl class="ee-event-facts">
            <?php if ( $type ) : ?><dt>Type</dt><dd><?php echo esc_html( $type ); ?></dd><?php endif; ?>
            <?php if ( $start_label ) : ?><dt>Starts</dt><dd><?php echo esc_html( $start_label ); ?></dd><?php endif; ?>
            <?php if ( $end_label ) : ?><dt>Ends</dt><dd><?php echo esc_html( $end_label ); ?></dd><?php endif; ?>
            <?php if ( $format_label ) : ?><dt>Format</dt><dd><?php echo esc_html( $format_label ); ?></dd><?php endif; ?>
            <?php if ( $deadline ) : ?><dt>Registration deadline</dt><dd><?php echo esc_html( $deadline ); ?><?php echo $deadline_passed ? ' (passed)' : ''; ?></dd><?php endif; ?>
            <?php if ( $data['max_companies'] ) : ?><dt>Places</dt><dd><?php echo esc_html( number_format_i18n( (int) $data['max_companies'] ) ); ?> companies</dd><?php endif; ?>
            <?php if ( null !== $registered_count ) : ?><dt>Registered companies</dt><dd><?php echo esc_html( number_format_i18n( $registered_count ) ); ?></dd><?php endif; ?>
            <?php if ( $meetings ) : ?><dt>B2B meetings</dt><dd><?php echo esc_html( $meetings ); ?></dd><?php endif; ?>
        </dl>

        <?php if ( $can_manage ) : ?>
            <div class="ee-actions"><a class="ee-button ee-button-outline" href="<?php echo esc_url( get_edit_post_link( $event_id ) ?: b2b_get_manage_event_url( $event_id ) ); ?>"><?php echo b2b_icon( 'settings-2' ); ?>Edit event</a></div>
        <?php endif; ?>
    </div>
</div>

<section class="ee-event-about" aria-labelledby="ee-about-heading">
    <h2 id="ee-about-heading">About this event</h2>
    <div class="ee-event-prose"><?php echo $event->post_content ? wp_kses_post( wpautop( $event->post_content ) ) : '<p>No event description provided.</p>'; ?></div>
</section>

<?php if ( $participants ) : ?>
    <div class="ee-event-participants"><?php echo b2b_render_template( 'events/participants', array( 'event_id' => $event_id, 'participants' => $participants ) ); ?></div>
<?php endif; ?>
