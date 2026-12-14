<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$link = static function ( $offset ) use ( $base, $week ) { return add_query_arg( array( 'tab' => 'confirmed', 'display' => 'calendar', 'week' => $week->modify( $offset . ' days' )->format( 'Y-m-d' ) ), $base ); };
$first = 16; $last = 41;
foreach ( $items as $item ) {
    $at = b2b_meeting_timestamp( $item->start_at );
    $midnight = b2b_parse_meeting_local( b2b_meeting_date( 'Y-m-d', $at ), '00:00' )->getTimestamp();
    $half = ( $at - $midnight ) / 1800;
    $first = min( $first, (int) floor( $half ) ); $last = max( $last, (int) ceil( $half + 1 ) );
}
?>
<nav class="ee-meeting-week-nav" aria-label="<?php esc_attr_e( 'Calendar week', 'eventexpo' ); ?>"><a class="ee-button ee-button-outline" href="<?php echo esc_url( $link( -7 ) ); ?>"><?php esc_html_e( 'Previous week', 'eventexpo' ); ?></a><strong><?php echo esc_html( b2b_meeting_date( 'j M Y', $week->getTimestamp() ) . ' – ' . b2b_meeting_date( 'j M Y', $week->modify( '+6 days' )->getTimestamp() ) ); ?></strong><a class="ee-button ee-button-outline" href="<?php echo esc_url( $link( 7 ) ); ?>"><?php esc_html_e( 'Next week', 'eventexpo' ); ?></a></nav>
<p class="ee-meta"><?php esc_html_e( 'Confirmed meetings · Europe/Sarajevo · 30-minute rows', 'eventexpo' ); ?></p>
<div class="ee-meeting-calendar" style="--meeting-rows:<?php echo esc_attr( $last - $first ); ?>">
    <?php for ( $d = 0; $d < 7; $d++ ) : $day = $week->modify( '+' . $d . ' days' ); ?>
    <section class="ee-meeting-calendar-day"><h2><?php echo esc_html( b2b_meeting_date( 'D j M', $day->getTimestamp() ) ); ?></h2><div class="ee-meeting-calendar-track">
        <?php for ( $half = $first; $half < $last; $half++ ) : ?><span class="ee-meeting-calendar-tick" style="grid-row:<?php echo esc_attr( $half - $first + 1 ); ?>"><?php echo esc_html( b2b_meeting_date( 'H:i T', $day->getTimestamp() + $half * 1800 ) ); ?></span><?php endfor; ?>
        <?php $has = false; foreach ( $items as $meeting ) : $at = b2b_meeting_timestamp( $meeting->start_at ); if ( b2b_meeting_date( 'Y-m-d', $at ) !== $day->format( 'Y-m-d' ) ) { continue; } $has = true;
            $row = ( $at - $day->getTimestamp() ) / 1800 - $first + 1;
            $other = (int) $meeting->sender_company_id === $company ? $meeting->receiver_company_id : $meeting->sender_company_id; ?>
            <a class="ee-meeting-calendar-item ee-meeting-calendar-<?php echo esc_attr( $meeting->type ); ?>" style="grid-row:<?php echo esc_attr( floor( $row ) ); ?> / span 1" href="<?php echo esc_url( b2b_my_meetings_url( $meeting->id ) ); ?>"><strong><?php echo esc_html( b2b_meeting_date( 'H:i T', $at ) ); ?> · <?php echo esc_html( get_the_title( $other ) ); ?></strong><span><?php echo esc_html( 'online' === $meeting->type ? __( 'Online', 'eventexpo' ) : __( 'In person', 'eventexpo' ) ); ?></span></a>
        <?php endforeach; ?>
        <?php if ( ! $has ) : ?><p class="ee-meeting-calendar-empty"><?php esc_html_e( 'No meetings', 'eventexpo' ); ?></p><?php endif; ?>
    </div></section><?php endfor; ?>
</div>
