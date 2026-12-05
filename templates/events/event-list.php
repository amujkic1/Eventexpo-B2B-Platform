<?php
/**
 * Event list for companies (REG-01, REG-02).
 *
 * @var array  $events    b2b_event_summary() rows.
 * @var array  $filters   type, from, to, page.
 * @var array  $types     Event type terms.
 * @var int    $total
 * @var int    $pages
 * @var string $page_url  Current URL without pagination.
 * @var array|null $notice Result of the last register action.
 * @var bool   $is_company
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$filtered = $filters['type'] || $filters['from'] || $filters['to'];
?>
<div class="ee-page-heading">
    <div>
        <h1>Events</h1>
        <p><?php echo esc_html( $is_company ? 'Upcoming events your company can register for.' : 'Upcoming published events.' ); ?></p>
    </div>
</div>
<?php if ( $notice ) : ?>
    <div class="ee-notice<?php echo $notice['error'] ? ' ee-notice-error' : ' ee-notice-success'; ?>" role="<?php echo $notice['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $notice['message'] ); ?></div>
<?php endif; ?>
<form method="get" class="ee-event-filters" aria-label="Filter events">
    <label><span>Event type</span>
        <select name="event_type">
            <option value="">All types</option>
            <?php foreach ( is_array( $types ) ? $types : array() as $type ) : ?>
                <option value="<?php echo esc_attr( $type->term_id ); ?>" <?php selected( $filters['type'], $type->term_id ); ?>><?php echo esc_html( $type->name ); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label><span>Starting from</span><input type="date" name="from" value="<?php echo esc_attr( $filters['from'] ); ?>"></label>
    <label><span>Starting by</span><input type="date" name="to" value="<?php echo esc_attr( $filters['to'] ); ?>"></label>
    <div class="ee-actions">
        <button class="ee-button" type="submit">Filter</button>
        <?php if ( $filtered ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( strtok( $page_url, '?' ) ); ?>">Clear</a><?php endif; ?>
    </div>
</form>
<p class="ee-result-count" role="status"><?php echo esc_html( sprintf( _n( '%s event', '%s events', $total ), number_format_i18n( $total ) ) ); ?></p>
<?php if ( $events ) : ?>
    <div class="ee-event-cards">
        <?php foreach ( $events as $event ) : ?>
            <article class="ee-event-card" id="ee-event-<?php echo esc_attr( $event['id'] ); ?>">
                <div class="ee-date"><span><?php echo esc_html( $event['date_parts']['month'] ); ?></span><strong><?php echo esc_html( $event['date_parts']['day'] ); ?></strong></div>
                <div class="ee-event-card-body">
                    <?php if ( $event['type'] ) : ?><p class="ee-eyebrow"><?php echo esc_html( $event['type'] ); ?></p><?php endif; ?>
                    <h2><a href="<?php echo esc_url( $event['url'] ); ?>"><?php echo esc_html( $event['title'] ); ?></a></h2>
                    <?php if ( $event['short'] ) : ?><p class="ee-event-card-summary"><?php echo esc_html( $event['short'] ); ?></p><?php endif; ?>
                    <div class="ee-meta">
                        <span><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $event['date_label'] ); ?></span>
                        <span><?php echo b2b_icon( 'online' === $event['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $event['location'] ?: 'Location to be announced' ); ?></span>
                        <?php if ( $event['format_label'] && 'online' !== $event['format'] ) : ?><span><?php echo esc_html( $event['format_label'] ); ?></span><?php endif; ?>
                        <?php if ( $event['deadline'] && in_array( $event['registration']['state'], array( 'open', 'full' ), true ) ) : ?><span>Register by <?php echo esc_html( $event['deadline'] ); ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="ee-event-card-action">
                    <?php echo b2b_render_template( 'events/registration-action', array( 'event' => $event, 'return_to' => $page_url, 'detailed' => false ) ); ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ( $pages > 1 ) : ?>
        <nav class="ee-pagination" aria-label="Event pages">
            <?php for ( $page = 1; $page <= $pages; $page++ ) : ?>
                <?php if ( $page === $filters['page'] ) : ?>
                    <span aria-current="page"><?php echo esc_html( $page ); ?></span>
                <?php else : ?>
                    <a href="<?php echo esc_url( 1 === $page ? $page_url : add_query_arg( 'pg', $page, $page_url ) ); ?>"><?php echo esc_html( $page ); ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php else : ?>
    <div class="ee-empty"><?php echo b2b_icon( 'calendar-days' ); ?><h2><?php echo esc_html( $filtered ? 'No events match these filters' : 'No upcoming events' ); ?></h2><p><?php echo esc_html( $filtered ? 'Try another type or date range.' : 'New events appear here when they are published.' ); ?></p></div>
<?php endif; ?>
