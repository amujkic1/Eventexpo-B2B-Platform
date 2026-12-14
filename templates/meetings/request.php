<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$in_person = '1' === get_post_meta( $event_id, 'meetings_in_person', true );
$online = '1' === get_post_meta( $event_id, 'meetings_online', true );
$profile_url = add_query_arg( 'participant', $receiver, get_permalink( $event_id ) );
?>
<div class="ee-crumb ee-meeting-crumb"><a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php echo esc_html( get_the_title( $event_id ) ); ?></a><?php echo b2b_icon( 'chevron-right' ); ?><a href="<?php echo esc_url( b2b_event_participants_url( $event_id ) ); ?>"><?php esc_html_e( 'Participants', 'eventexpo' ); ?></a><?php echo b2b_icon( 'chevron-right' ); ?><span><?php esc_html_e( 'Request a meeting', 'eventexpo' ); ?></span></div>
<form method="post" action="<?php echo esc_url( b2b_meeting_request_url( $event_id, $receiver ) ); ?>" class="ee-meeting-request" data-ee-meeting-request data-timezone-label="<?php echo esc_attr__( 'Sarajevo', 'eventexpo' ); ?>" data-online-label="<?php esc_attr_e( 'Online', 'eventexpo' ); ?>" data-person-label="<?php esc_attr_e( 'In person · B2B area', 'eventexpo' ); ?>" data-choose-online="<?php esc_attr_e( 'Choose a date and time', 'eventexpo' ); ?>" data-choose-slot="<?php esc_attr_e( 'Choose a time slot', 'eventexpo' ); ?>" data-free-label="<?php esc_attr_e( 'Free', 'eventexpo' ); ?>" data-selected-label="<?php esc_attr_e( 'Selected', 'eventexpo' ); ?>">
    <?php wp_nonce_field( 'b2b_send_meeting_' . $event_id . '_' . $receiver, 'b2b_meeting_nonce' ); ?>
    <input type="hidden" name="b2b_send_meeting" value="1">
    <div class="ee-meeting-fields">
        <?php if ( $error ) : ?><div class="ee-notice ee-notice-error" role="alert" tabindex="-1" data-ee-error-summary><p><?php echo esc_html( $error->get_error_message() ); ?></p><a href="#meeting-type"><?php esc_html_e( 'Review meeting details', 'eventexpo' ); ?></a></div><?php endif; ?>
        <div class="ee-meeting-company"><span class="ee-meeting-avatar" aria-hidden="true"><?php echo $profile['logo'] ?: esc_html( b2b_initials( $profile['name'] ) ); ?></span><div><h1><?php echo esc_html( sprintf( __( 'Request a meeting with %s', 'eventexpo' ), $profile['name'] ) ); ?></h1><p><?php echo esc_html( implode( ' · ', array_filter( array( $profile['industry'], implode( ', ', array_filter( array( $profile['city'], $profile['country'] ) ) ) ) ) ) ); ?> <a href="<?php echo esc_url( $profile_url ); ?>"><?php esc_html_e( 'View profile', 'eventexpo' ); ?></a></p></div></div>
        <fieldset id="meeting-type"><legend><?php esc_html_e( 'Meeting type', 'eventexpo' ); ?></legend><div class="ee-meeting-types">
            <?php foreach ( array( 'in_person' => __( 'In person', 'eventexpo' ), 'online' => __( 'Online', 'eventexpo' ) ) as $type => $label ) : if ( ( 'in_person' === $type && ! $in_person ) || ( 'online' === $type && ! $online ) ) { continue; } ?>
            <label class="ee-meeting-type"><input type="radio" name="type" value="<?php echo esc_attr( $type ); ?>" <?php checked( $input['type'], $type ); ?> required><span><?php echo b2b_icon( 'in_person' === $type ? 'users' : 'globe' ); ?><strong><?php echo esc_html( $label ); ?></strong><small><?php echo esc_html( 'in_person' === $type ? __( "At the B2B meeting area, in one of the event's time slots", 'eventexpo' ) : __( 'Any future time; one of you adds the meeting link', 'eventexpo' ) ); ?></small></span></label>
            <?php endforeach; ?>
        </div></fieldset>
        <?php if ( $in_person ) : ?><fieldset data-meeting-panel="in_person"><legend><?php esc_html_e( 'Choose a time slot', 'eventexpo' ); ?></legend>
            <?php if ( ! $slots ) : ?><p role="status"><?php esc_html_e( 'No free in-person slots remain. Check again later or choose online if available.', 'eventexpo' ); ?></p><?php endif; ?>
            <div class="ee-meeting-day-picker" data-meeting-days hidden></div>
            <?php foreach ( $slots as $day => $day_slots ) : ?><section class="ee-meeting-day" data-day="<?php echo esc_attr( $day ); ?>" data-label="<?php echo esc_attr( b2b_meeting_date( 'D j M', $day_slots[0]['start'] ) ); ?>"><h3><?php echo esc_html( b2b_meeting_date( 'l j F Y', $day_slots[0]['start'] ) ); ?></h3><div class="ee-meeting-slots">
                <?php foreach ( $day_slots as $slot ) : $label = b2b_meeting_date( 'H:i T', $slot['start'] ) . '–' . b2b_meeting_date( 'H:i T', $slot['end'] ); ?><label class="ee-meeting-slot"><input type="radio" name="slot" value="<?php echo esc_attr( $slot['start'] ); ?>" data-summary="<?php echo esc_attr( b2b_meeting_date( 'D j M, H:i T', $slot['start'] ) ); ?>" <?php checked( $input['slot'], (string) $slot['start'] ); ?>><span><?php echo esc_html( $label ); ?><small><?php esc_html_e( 'Free', 'eventexpo' ); ?></small></span></label><?php endforeach; ?>
            </div></section><?php endforeach; ?>
            <p class="ee-meta"><?php esc_html_e( 'Only free slots are shown. Pending invitations do not reserve time. Times use Europe/Sarajevo.', 'eventexpo' ); ?></p>
        </fieldset><?php endif; ?>
        <?php if ( $online ) : ?><fieldset data-meeting-panel="online"><legend><?php esc_html_e( 'Choose a date and time', 'eventexpo' ); ?></legend><div class="ee-meeting-online-fields">
            <label for="meeting-date"><?php esc_html_e( 'Date', 'eventexpo' ); ?><input id="meeting-date" type="date" name="date" min="<?php echo esc_attr( b2b_meeting_date( 'Y-m-d', time() ) ); ?>" value="<?php echo esc_attr( $input['date'] ); ?>"></label>
            <label for="meeting-time"><?php esc_html_e( 'Start time', 'eventexpo' ); ?><select id="meeting-time" name="time"><?php for ( $minutes = 480; $minutes <= 1200; $minutes += 30 ) : $clock = sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 ); ?><option value="<?php echo esc_attr( $clock ); ?>" <?php selected( $input['time'], $clock ); ?>><?php echo esc_html( $clock ); ?></option><?php endfor; ?></select></label>
        </div><p class="ee-meta"><?php esc_html_e( 'Europe/Sarajevo time (CET/CEST). Start times on the hour or half hour, 08:00–20:00. The meeting lasts 30 minutes.', 'eventexpo' ); ?></p></fieldset><?php endif; ?>
        <label class="ee-meeting-message" for="meeting-message"><span><?php esc_html_e( 'Message', 'eventexpo' ); ?> <small><?php esc_html_e( '(optional)', 'eventexpo' ); ?></small></span><textarea id="meeting-message" name="message" rows="4" maxlength="500" aria-describedby="meeting-message-count"><?php echo esc_textarea( $input['message'] ); ?></textarea><small id="meeting-message-count" data-message-count><?php echo esc_html( mb_strlen( $input['message'] ) ); ?> / 500</small></label>
    </div>
    <aside class="ee-meeting-summary" aria-label="<?php esc_attr_e( 'Meeting summary', 'eventexpo' ); ?>"><h2><?php esc_html_e( 'Meeting summary', 'eventexpo' ); ?></h2><dl>
        <div><dt><?php esc_html_e( 'With', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $profile['name'] ); ?></dd></div>
        <div><dt><?php esc_html_e( 'Event', 'eventexpo' ); ?></dt><dd><?php echo esc_html( get_the_title( $event_id ) ); ?></dd></div>
        <div><dt><?php esc_html_e( 'Type', 'eventexpo' ); ?></dt><dd data-meeting-type-summary><?php echo esc_html( 'online' === $input['type'] ? __( 'Online', 'eventexpo' ) : __( 'In person · B2B area', 'eventexpo' ) ); ?></dd></div>
        <div><dt><?php esc_html_e( 'Duration', 'eventexpo' ); ?></dt><dd><?php esc_html_e( '30 minutes', 'eventexpo' ); ?></dd></div>
        <div><dt><?php esc_html_e( 'When', 'eventexpo' ); ?></dt><dd class="ee-meeting-when" data-meeting-when><?php esc_html_e( 'Choose a time', 'eventexpo' ); ?></dd></div>
    </dl><button type="submit" class="ee-button"><?php esc_html_e( 'Send invitation', 'eventexpo' ); ?></button><p><?php echo esc_html( sprintf( __( '%s can accept or decline until the meeting starts. The time is held only once they accept.', 'eventexpo' ), $profile['name'] ) ); ?></p></aside>
</form>
