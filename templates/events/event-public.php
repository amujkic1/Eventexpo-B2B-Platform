<?php
/**
 * Event page for registered companies and administrators, laid out as in the
 * Furniro design: cream breadcrumb band, cover image beside the title, date,
 * place, summary and the link to the participants, then the description and
 * the registration card beside the event details.
 *
 * @var int    $event_id
 * @var WP_Post $event
 * @var bool   $can_manage
 * @var array  $data          b2b_get_event_data().
 * @var string $status_label
 * @var string $format_label
 * @var string $date_label
 * @var string $events_url
 * @var string $deadline
 * @var bool   $deadline_passed
 * @var string $location
 * @var array|false|WP_Error $event_types
 * @var array  $summary        b2b_event_summary(), including the registration state.
 * @var array|null $notice     Result of the last register action.
 * @var int|null $registered_count Active registrations, for administrators.
 * @var string $participants_url   The participant list page, for registered companies and administrators; '' otherwise.
 * @var int    $participants_count Active registrations, when $participants_url is set.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$status = $data['status'];
$type   = ! empty( $event_types ) && ! is_wp_error( $event_types ) ? b2b_term_name( $event_types[0] ) : '';
$meetings = implode( ' ' . _x( 'and', 'meeting formats', 'eventexpo' ) . ' ', array_filter( array( $data['meetings_in_person'] ? __( 'In person', 'eventexpo' ) : '', $data['meetings_online'] ? __( 'Online', 'eventexpo' ) : '' ) ) );
?>
<nav class="ee-event-band" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'eventexpo' ); ?>">
    <div class="ee-event-band-in">
        <a href="<?php echo esc_url( $events_url ); ?>"><?php echo esc_html__( 'Events', 'eventexpo' ); ?></a>
        <?php echo b2b_icon( 'chevron-right' ); ?>
        <span aria-current="page"><?php echo esc_html( $event->post_title ); ?></span>
    </div>
</nav>
<?php if ( 'cancelled' === $status ) : ?>
    <div class="ee-notice ee-notice-error" role="status"><?php echo esc_html__( 'This event has been cancelled.', 'eventexpo' ); ?></div>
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
        <h1><?php echo esc_html( $event->post_title ); ?></h1>
        <ul class="ee-event-when">
            <li><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $date_label ); ?></li>
            <li><?php echo b2b_icon( 'online' === $data['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $location ?: __( 'Location to be announced', 'eventexpo' ) ); ?></li>
        </ul>
        <?php if ( $data['short_description'] ) : ?><p class="ee-event-summary"><?php echo esc_html( $data['short_description'] ); ?></p><?php endif; ?>
        <?php if ( $participants_url ) : ?>
            <a class="ee-button ee-event-participants-link" href="<?php echo esc_url( $participants_url ); ?>"><?php echo esc_html__( 'See participants', 'eventexpo' ); ?><span class="ee-count"><?php echo esc_html( number_format_i18n( $participants_count ) ); ?></span><?php echo b2b_icon( 'arrow-right' ); ?></a>
        <?php endif; ?>
    </div>
</div>

<section class="ee-event-about" aria-labelledby="ee-about-heading">
    <h2 id="ee-about-heading"><?php echo esc_html__( 'About this event', 'eventexpo' ); ?></h2>
    <div class="ee-event-prose"><?php echo $event->post_content ? wp_kses_post( wpautop( $event->post_content ) ) : ( '<p>' . __( 'No event description provided.', 'eventexpo' ) . '</p>' ); ?></div>
</section>

<section class="ee-event-register" id="ee-event-<?php echo esc_attr( $event_id ); ?>" aria-labelledby="ee-registration-heading">
    <h2 id="ee-registration-heading"><?php echo esc_html__( 'Event registration', 'eventexpo' ); ?></h2>
    <?php if ( $notice ) : ?>
        <?php // The register action returns to this section, so its result is shown here. ?>
        <div class="ee-notice<?php echo $notice['error'] ? ' ee-notice-error' : ' ee-notice-success'; ?>" role="<?php echo $notice['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $notice['message'] ); ?></div>
    <?php endif; ?>
    <div class="ee-event-register-in">
        <?php echo b2b_render_template( 'events/registration-card', array( 'event' => $summary, 'return_to' => get_permalink( $event_id ), 'registered_count' => $registered_count ) ); ?>
        <div class="ee-event-details">
            <dl class="ee-event-facts">
                <?php if ( 'published' !== $status ) : ?><div><dt><?php echo esc_html__( 'Status', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $status_label ); ?></dd></div><?php endif; ?>
                <?php if ( $type ) : ?><div><dt><?php echo esc_html__( 'Type', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $type ); ?></dd></div><?php endif; ?>
                <?php if ( $deadline ) : ?><div><dt><?php echo esc_html__( 'Registration deadline', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $deadline ); ?><?php echo $deadline_passed ? ' ' . __( '(passed)', 'eventexpo' ) : ''; ?></dd></div><?php endif; ?>
                <?php if ( $format_label ) : ?><div><dt><?php echo esc_html__( 'Format', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $format_label ); ?></dd></div><?php endif; ?>
                <?php if ( $data['max_companies'] ) : ?><div><dt><?php echo esc_html__( 'Places', 'eventexpo' ); ?></dt><dd><?php echo esc_html( sprintf( _n( '%s company', '%s companies', (int) $data['max_companies'], 'eventexpo' ), number_format_i18n( (int) $data['max_companies'] ) ) ); ?></dd></div><?php endif; ?>
                <?php if ( $meetings ) : ?><div><dt><?php echo esc_html__( 'B2B meetings', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $meetings ); ?></dd></div><?php endif; ?>
            </dl>
            <?php if ( $can_manage ) : ?>
                <div class="ee-actions"><a class="ee-button ee-button-outline" href="<?php echo esc_url( get_edit_post_link( $event_id ) ?: b2b_get_manage_event_url( $event_id ) ); ?>"><?php echo b2b_icon( 'settings-2' ); ?><?php echo esc_html__( 'Edit event', 'eventexpo' ); ?></a></div>
            <?php endif; ?>
        </div>
    </div>
</section>
