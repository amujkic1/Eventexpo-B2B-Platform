<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$other = (int) $meeting->sender_company_id === $company ? (int) $meeting->receiver_company_id : (int) $meeting->sender_company_id;
$can_profile = b2b_user_can_view_participant( get_current_user_id(), $meeting->event_id, $other );
$status = b2b_meeting_status( $meeting );
?>
<article class="ee-card ee-meeting-row" id="meeting-<?php echo esc_attr( $meeting->id ); ?>">
    <div class="ee-meeting-row-head"><h2><?php if ( $can_profile ) : ?><a href="<?php echo esc_url( add_query_arg( 'participant', $other, get_permalink( $meeting->event_id ) ) ); ?>"><?php echo esc_html( get_the_title( $other ) ); ?></a><?php else : echo esc_html( get_the_title( $other ) ?: __( 'Former participant', 'eventexpo' ) ); endif; ?></h2><span class="ee-badge"><?php echo esc_html( b2b_meeting_status_labels()[ $status ] ); ?></span></div>
    <p><a href="<?php echo esc_url( get_permalink( $meeting->event_id ) ); ?>"><?php echo esc_html( get_the_title( $meeting->event_id ) ); ?></a></p>
    <p class="ee-meta"><?php echo esc_html( b2b_meeting_date( 'D j M Y, H:i T', b2b_meeting_timestamp( $meeting->start_at ) ) . ' – ' . b2b_meeting_date( 'H:i T', b2b_meeting_timestamp( $meeting->end_at ) ) ); ?> · <?php echo esc_html( 'online' === $meeting->type ? __( 'Online', 'eventexpo' ) : __( 'In person', 'eventexpo' ) ); ?></p>
    <?php if ( 'online' === $meeting->type ) : ?>
        <?php if ( $meeting->link ) : ?><p><a href="<?php echo esc_url( $meeting->link, array( 'http', 'https' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open meeting link', 'eventexpo' ); ?><?php echo b2b_icon( 'external-link' ); ?></a></p><?php else : ?><p><?php esc_html_e( 'Meeting link to follow.', 'eventexpo' ); ?></p><?php endif; ?>
    <?php else : ?><p><?php echo esc_html( get_post_meta( $meeting->event_id, 'location', true ) ); ?></p><?php endif; ?>
    <?php if ( $meeting->message ) : ?><blockquote><?php echo nl2br( esc_html( $meeting->message ) ); ?></blockquote><?php endif; ?>
    <?php if ( $meeting->cancellation_reason ) : ?><p><?php echo esc_html( $meeting->cancellation_reason ); ?></p><?php endif; ?>
    <div class="ee-actions">
    <?php
    $actions = array();
    if ( 'pending' === $status ) { $actions = $company === (int) $meeting->receiver_company_id ? array( 'accept' => __( 'Accept', 'eventexpo' ), 'decline' => __( 'Decline', 'eventexpo' ) ) : array( 'withdraw' => __( 'Withdraw', 'eventexpo' ) ); }
    if ( 'accepted' === $status ) {
        if ( b2b_meeting_timestamp( $meeting->start_at ) > time() ) { $actions['cancel'] = __( 'Cancel meeting', 'eventexpo' ); }
        if ( 'online' === $meeting->type ) { $actions['link'] = __( 'Add or change link', 'eventexpo' ); }
    }
    foreach ( $actions as $action => $label ) { echo b2b_render_template( 'meetings/action', compact( 'meeting', 'action', 'label' ) ); }
    ?>
    </div>
</article>
