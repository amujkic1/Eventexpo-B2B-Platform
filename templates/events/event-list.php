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
    <h1><?php echo esc_html__( 'Events', 'eventexpo' ); ?></h1>
</div>
<?php if ( $notice ) : ?>
    <div class="ee-notice<?php echo $notice['error'] ? ' ee-notice-error' : ' ee-notice-success'; ?>" role="<?php echo $notice['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $notice['message'] ); ?></div>
<?php endif; ?>
<form method="get" class="ee-event-filters ee-elist-filters" aria-label="<?php echo esc_attr__( 'Filter events', 'eventexpo' ); ?>">
    <label class="ee-elist-type"><span><?php echo esc_html__( 'Event type', 'eventexpo' ); ?></span>
        <select name="event_type" data-ee-select>
            <option value=""><?php echo esc_html__( 'All types', 'eventexpo' ); ?></option>
            <?php foreach ( is_array( $types ) ? $types : array() as $type ) : ?>
                <option value="<?php echo esc_attr( $type->term_id ); ?>" <?php selected( $filters['type'], $type->term_id ); ?>><?php echo esc_html( b2b_term_name( $type ) ); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <fieldset class="ee-elist-range" data-ee-daterange>
        <legend><?php echo esc_html__( 'Start date', 'eventexpo' ); ?></legend>
        <div>
            <label><span class="screen-reader-text"><?php echo esc_html__( 'From', 'eventexpo' ); ?></span><input type="date" name="from" value="<?php echo esc_attr( $filters['from'] ); ?>"></label>
            <span aria-hidden="true">–</span>
            <label><span class="screen-reader-text"><?php echo esc_html__( 'To', 'eventexpo' ); ?></span><input type="date" name="to" value="<?php echo esc_attr( $filters['to'] ); ?>"></label>
        </div>
    </fieldset>
    <div class="ee-actions">
        <button class="ee-button" type="submit"><?php echo esc_html__( 'Apply filters', 'eventexpo' ); ?></button>
        <?php if ( $filtered ) : ?><a class="ee-elist-clear" href="<?php echo esc_url( strtok( $page_url, '?' ) ); ?>"><?php echo esc_html__( 'Clear', 'eventexpo' ); ?></a><?php endif; ?>
    </div>
</form>
<p class="ee-result-count screen-reader-text" role="status"><?php echo esc_html( sprintf( _n( '%s event', '%s events', $total, 'eventexpo' ), number_format_i18n( $total ) ) ); ?></p>
<?php if ( $events ) : ?>
    <div class="ee-elist">
        <?php foreach ( $events as $event ) : ?>
            <article class="ee-elist-card" id="ee-event-<?php echo esc_attr( $event['id'] ); ?>">
                <a class="ee-elist-media<?php echo $event['image'] ? '' : ' is-empty'; ?>" href="<?php echo esc_url( $event['url'] ); ?>" tabindex="-1" aria-hidden="true">
                    <?php echo $event['image'] ?: b2b_icon( 'image' ); ?>
                    <span class="ee-elist-date"><span><?php echo esc_html( $event['date_parts']['month'] ); ?></span><strong><?php echo esc_html( $event['date_parts']['day'] ); ?></strong></span>
                </a>
                <div class="ee-elist-body">
                    <?php if ( $event['type'] ) : ?><p class="ee-eyebrow"><?php echo esc_html( $event['type'] ); ?></p><?php endif; ?>
                    <h2><a href="<?php echo esc_url( $event['url'] ); ?>"><?php echo esc_html( $event['title'] ); ?></a></h2>
                    <?php if ( $event['short'] ) : ?><p class="ee-elist-summary"><?php echo esc_html( $event['short'] ); ?></p><?php endif; ?>
                    <div class="ee-meta ee-elist-meta">
                        <span><?php echo b2b_icon( 'calendar-days' ); ?><time><?php echo esc_html( $event['date_short'] ); ?></time></span>
                        <span><?php echo b2b_icon( 'online' === $event['format'] ? 'globe' : 'map-pin' ); ?><?php echo esc_html( $event['location'] ?: __( 'Location to be announced', 'eventexpo' ) ); ?></span>
                        <?php if ( $event['format_label'] && 'online' !== $event['format'] ) : ?><span><?php echo b2b_icon( 'users' ); ?><?php echo esc_html( $event['format_label'] ); ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="ee-elist-side">
                    <?php echo b2b_render_template( 'events/registration-action', array( 'event' => $event, 'return_to' => $page_url ) ); ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ( $pages > 1 ) : ?>
        <nav class="ee-pagination" aria-label="<?php echo esc_attr__( 'Event pages', 'eventexpo' ); ?>">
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
    <div class="ee-empty"><?php echo b2b_icon( 'calendar-days' ); ?><h2><?php echo esc_html( $filtered ? __( 'No events match these filters', 'eventexpo' ) : __( 'No upcoming events', 'eventexpo' ) ); ?></h2><p><?php echo esc_html( $filtered ? __( 'Try another type or date range.', 'eventexpo' ) : __( 'New events appear here when they are published.', 'eventexpo' ) ); ?></p></div>
<?php endif; ?>
