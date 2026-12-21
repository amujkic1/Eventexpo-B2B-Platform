<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$in_person = '1' === get_post_meta( $event_id, 'meetings_in_person', true );
$online = '1' === get_post_meta( $event_id, 'meetings_online', true );
$profile_url = add_query_arg( 'participant', $receiver, get_permalink( $event_id ) );
$sender_user = wp_get_current_user();
$sender_company = b2b_get_user_company_id( $sender_user->ID );
$sender_label = implode( ' · ', array_filter( array( $sender_user->display_name, $sender_company ? get_the_title( $sender_company ) : '' ) ) );
$place = implode( ', ', array_filter( array( $profile['city'], $profile['country'] ) ) );
$types = array(
    'in_person' => array( 'label' => __( 'In person', 'eventexpo' ), 'desc' => __( "At the event's B2B meeting area", 'eventexpo' ), 'icon' => 'users', 'summary' => __( 'In person · B2B meeting area · 30 min', 'eventexpo' ) ),
    'online' => array( 'label' => __( 'Online', 'eventexpo' ), 'desc' => __( 'Video call; one of you adds the link', 'eventexpo' ), 'icon' => 'video', 'summary' => __( 'Online · video call · 30 min', 'eventexpo' ) ),
);
?>
<form method="post" action="<?php echo esc_url( b2b_meeting_request_url( $event_id, $receiver ) ); ?>" class="ee-meeting-request" data-ee-meeting-request data-timezone-label="<?php esc_attr_e( 'Sarajevo time', 'eventexpo' ); ?>" data-online-label="<?php echo esc_attr( $types['online']['summary'] ); ?>" data-person-label="<?php echo esc_attr( $types['in_person']['summary'] ); ?>" data-empty-label="<?php esc_attr_e( 'Not chosen yet', 'eventexpo' ); ?>" data-hint-slot="<?php esc_attr_e( 'Choose a time slot to continue', 'eventexpo' ); ?>" data-hint-online="<?php esc_attr_e( 'Choose a date to continue', 'eventexpo' ); ?>">
    <?php wp_nonce_field( 'b2b_send_meeting_' . $event_id . '_' . $receiver, 'b2b_meeting_nonce' ); ?>
    <input type="hidden" name="b2b_send_meeting" value="1">
    <div class="ee-meeting-fields">
        <?php if ( $error ) : ?><div class="ee-notice ee-notice-error" role="alert" tabindex="-1" data-ee-error-summary><p><?php echo esc_html( $error->get_error_message() ); ?></p><a href="#meeting-type"><?php esc_html_e( 'Review meeting details', 'eventexpo' ); ?></a></div><?php endif; ?>
        <div class="ee-meeting-company">
            <span class="ee-meeting-avatar" aria-hidden="true"><?php echo $profile['logo'] ?: esc_html( b2b_initials( $profile['name'] ) ); ?></span>
            <div>
                <p class="ee-meeting-eyebrow"><?php esc_html_e( 'Request a meeting with', 'eventexpo' ); ?></p>
                <h1><?php echo esc_html( $profile['name'] ); ?></h1>
                <p class="ee-meeting-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $profile['industry'], $place ) ) ) ); ?><?php echo $profile['industry'] || $place ? ' · ' : ''; ?><a href="<?php echo esc_url( $profile_url ); ?>"><?php esc_html_e( 'View profile', 'eventexpo' ); ?></a></p>
            </div>
        </div>
        <fieldset id="meeting-type"><legend><?php esc_html_e( 'Meeting type', 'eventexpo' ); ?></legend><div class="ee-meeting-types">
            <?php foreach ( $types as $type => $meta ) : if ( ( 'in_person' === $type && ! $in_person ) || ( 'online' === $type && ! $online ) ) { continue; } ?>
            <label class="ee-meeting-type"><input type="radio" name="type" value="<?php echo esc_attr( $type ); ?>" <?php checked( $input['type'], $type ); ?> required><?php echo b2b_icon( $meta['icon'] ); ?><span class="ee-meeting-type-text"><strong><?php echo esc_html( $meta['label'] ); ?></strong><small><?php echo esc_html( $meta['desc'] ); ?></small></span><span class="ee-meeting-check"><?php echo b2b_icon( 'check' ); ?></span></label>
            <?php endforeach; ?>
        </div></fieldset>
        <?php if ( $in_person ) : ?><fieldset data-meeting-panel="in_person"><legend><?php esc_html_e( 'Choose a time slot', 'eventexpo' ); ?></legend>
            <?php if ( ! $slots ) : ?><p role="status" class="ee-meeting-empty"><?php esc_html_e( 'No free in-person slots remain. Check again later or choose online if available.', 'eventexpo' ); ?></p><?php endif; ?>
            <div class="ee-meeting-day-picker" data-meeting-days hidden></div>
            <?php foreach ( $slots as $day => $day_slots ) : ?><section class="ee-meeting-day" data-day="<?php echo esc_attr( $day ); ?>" data-label="<?php echo esc_attr( b2b_meeting_date( 'D j M', $day_slots[0]['start'] ) ); ?>"><h3><?php echo esc_html( b2b_meeting_date( 'l j F Y', $day_slots[0]['start'] ) . ' · ' . sprintf( __( 'Sarajevo time (%s)', 'eventexpo' ), b2b_meeting_date( 'T', $day_slots[0]['start'] ) ) ); ?></h3><div class="ee-meeting-slots">
                <?php foreach ( $day_slots as $slot ) : $label = b2b_meeting_date( 'H:i', $slot['start'] ) . '–' . b2b_meeting_date( 'H:i', $slot['end'] ); ?><label class="ee-meeting-slot"><input type="radio" name="slot" value="<?php echo esc_attr( $slot['start'] ); ?>" data-summary="<?php echo esc_attr( b2b_meeting_date( 'D j M', $slot['start'] ) . ' · ' . $label . ' ' . b2b_meeting_date( 'T', $slot['start'] ) ); ?>" <?php checked( $input['slot'], (string) $slot['start'] ); ?>><span><?php echo b2b_icon( 'check' ); ?><?php echo esc_html( $label ); ?></span></label><?php endforeach; ?>
            </div></section><?php endforeach; ?>
            <p class="ee-meeting-note"><?php esc_html_e( 'Only open slots are shown. The time is reserved only once they accept.', 'eventexpo' ); ?></p>
        </fieldset><?php endif; ?>
        <?php if ( $online ) : ?><fieldset data-meeting-panel="online"><legend><?php esc_html_e( 'Choose a date and time', 'eventexpo' ); ?></legend><div class="ee-meeting-online-fields">
            <label for="meeting-date"><?php esc_html_e( 'Date', 'eventexpo' ); ?><input id="meeting-date" type="date" name="date" data-ee-date min="<?php echo esc_attr( b2b_meeting_date( 'Y-m-d', time() ) ); ?>" value="<?php echo esc_attr( $input['date'] ); ?>"></label>
            <label for="meeting-time"><?php esc_html_e( 'Start time', 'eventexpo' ); ?><select id="meeting-time" name="time" data-ee-select><?php for ( $minutes = 480; $minutes <= 1200; $minutes += 30 ) : $clock = sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 ); ?><option value="<?php echo esc_attr( $clock ); ?>" <?php selected( $input['time'], $clock ); ?>><?php echo esc_html( $clock ); ?></option><?php endfor; ?></select></label>
        </div><p class="ee-meeting-note"><?php esc_html_e( 'Sarajevo time, on the hour or half hour between 08:00 and 20:00. The meeting lasts 30 minutes.', 'eventexpo' ); ?></p></fieldset><?php endif; ?>
        <div class="ee-meeting-message">
            <label for="meeting-message"><?php esc_html_e( 'Message', 'eventexpo' ); ?> <small><?php esc_html_e( '(optional)', 'eventexpo' ); ?></small></label>
            <textarea id="meeting-message" name="message" rows="5" maxlength="500" aria-describedby="meeting-message-count" placeholder="<?php esc_attr_e( 'Introduce your company and say what you would like to discuss.', 'eventexpo' ); ?>"><?php echo esc_textarea( $input['message'] ); ?></textarea>
            <small id="meeting-message-count" data-message-count aria-live="polite"><?php echo esc_html( mb_strlen( $input['message'] ) ); ?> / 500</small>
        </div>
    </div>
    <aside class="ee-meeting-summary" aria-labelledby="meeting-summary-title"><h2 id="meeting-summary-title"><?php esc_html_e( 'Meeting summary', 'eventexpo' ); ?></h2><dl>
        <div><dt><?php esc_html_e( 'With', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $profile['name'] ); ?></dd></div>
        <?php if ( $sender_label ) : ?><div><dt><?php esc_html_e( 'From', 'eventexpo' ); ?></dt><dd><?php echo esc_html( $sender_label ); ?></dd></div><?php endif; ?>
        <div><dt><?php esc_html_e( 'Event', 'eventexpo' ); ?></dt><dd><?php echo esc_html( get_the_title( $event_id ) ); ?></dd></div>
        <div><dt><?php esc_html_e( 'Format', 'eventexpo' ); ?></dt><dd data-meeting-type-summary><?php echo esc_html( $types[ 'online' === $input['type'] ? 'online' : 'in_person' ]['summary'] ); ?></dd></div>
        <div><dt><?php esc_html_e( 'When', 'eventexpo' ); ?></dt><dd class="ee-meeting-when is-empty" data-meeting-when><?php esc_html_e( 'Not chosen yet', 'eventexpo' ); ?></dd></div>
    </dl><div class="ee-meeting-submit"><button type="submit" class="ee-button"><?php esc_html_e( 'Send meeting request', 'eventexpo' ); ?></button><p class="ee-meeting-hint" data-meeting-hint hidden></p></div>
    <p class="ee-meeting-after"><?php esc_html_e( 'They can accept or decline until the meeting starts. We will email you if they accept, and you can follow the status in My meetings.', 'eventexpo' ); ?></p></aside>
</form>
