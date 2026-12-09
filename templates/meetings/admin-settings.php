<?php if ( ! defined( 'ABSPATH' ) ) { exit; } $rows = $details['meeting_intervals'] ?? array(); ?>
<div data-meeting-settings data-add-label="<?php esc_attr_e( 'Add interval', 'eventexpo' ); ?>" data-preview-unavailable="<?php esc_attr_e( 'Preview unavailable. Save the event to validate these times.', 'eventexpo' ); ?>" data-preview-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-preview-nonce="<?php echo esc_attr( wp_create_nonce( 'b2b_meeting_preview_' . $event_id ) ); ?>" data-event-id="<?php echo esc_attr( $event_id ); ?>" <?php echo empty( $details['meetings_in_person'] ) ? 'hidden' : ''; ?>>
<h3><?php esc_html_e( 'B2B meeting times', 'eventexpo' ); ?></h3>
<p><?php esc_html_e( 'Add intervals for each event day. Times use Europe/Sarajevo. Only complete 30-minute slots are offered.', 'eventexpo' ); ?></p>
<div class="b2b-field"><label for="meeting_capacity"><?php esc_html_e( 'Simultaneous meetings', 'eventexpo' ); ?></label><input id="meeting_capacity" type="number" name="meeting_capacity" min="1" step="1" value="<?php echo esc_attr( $details['meeting_capacity'] ?? '' ); ?>"><p class="b2b-help"><?php esc_html_e( 'Leave empty for no limit.', 'eventexpo' ); ?></p><?php if ( isset( $errors['meeting_capacity'] ) ) : ?><p class="b2b-field-error"><?php echo esc_html( $errors['meeting_capacity'] ); ?></p><?php endif; ?></div>
<div data-meeting-intervals>
<?php foreach ( $rows as $i => $row ) : ?><div class="b2b-meeting-interval" data-interval-row>
<?php foreach ( array( 'date' => __( 'Day', 'eventexpo' ), 'start' => __( 'Starts', 'eventexpo' ), 'end' => __( 'Ends', 'eventexpo' ) ) as $key => $label ) : ?><label><?php echo esc_html( $label ); ?><input type="<?php echo 'date' === $key ? 'date' : 'time'; ?>" name="meeting_intervals[<?php echo esc_attr( $i ); ?>][<?php echo esc_attr( $key ); ?>]" data-interval-field="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $row[ $key ] ); ?>" <?php echo isset( $errors['meeting_interval_' . $i] ) ? 'aria-invalid="true"' : ''; ?>></label><?php endforeach; ?>
<button class="button" type="button" data-remove-interval><?php esc_html_e( 'Remove interval', 'eventexpo' ); ?></button><p data-interval-preview aria-live="polite"></p>
<?php if ( isset( $errors['meeting_interval_' . $i] ) ) : ?><p class="b2b-field-error"><?php echo esc_html( $errors['meeting_interval_' . $i] ); ?></p><?php endif; ?></div><?php endforeach; ?>
</div>
<div data-meeting-add-days></div>
<button type="button" class="button" data-add-interval><?php esc_html_e( 'Add interval', 'eventexpo' ); ?></button>
<?php if ( isset( $errors['meeting_intervals'] ) ) : ?><p class="b2b-field-error"><?php echo esc_html( $errors['meeting_intervals'] ); ?></p><?php endif; ?>
<?php $outside = b2b_meetings_outside_settings( $event_id, $details ); ?>

<template data-interval-template><div class="b2b-meeting-interval" data-interval-row><label><?php esc_html_e( 'Day', 'eventexpo' ); ?><input type="date" data-interval-field="date"></label><label><?php esc_html_e( 'Starts', 'eventexpo' ); ?><input type="time" data-interval-field="start"></label><label><?php esc_html_e( 'Ends', 'eventexpo' ); ?><input type="time" data-interval-field="end"></label><button type="button" class="button" data-remove-interval><?php esc_html_e( 'Remove interval', 'eventexpo' ); ?></button><p data-interval-preview aria-live="polite"></p></div></template>

</div>
<p class="b2b-help" data-outside-meetings><?php echo esc_html( sprintf( __( '%d confirmed meetings fall outside the current times. Existing meetings are kept when times change; review them in the event workspace.', 'eventexpo' ), $outside ) ); ?></p>
<style>.b2b-meeting-interval {display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin:16px 0;padding:12px;border:1px solid #dcdcde}.b2b-meeting-interval label {display:grid;gap:4px}.b2b-meeting-interval p {width:100%;margin:0}.b2b-meeting-day-heading {margin:16px 0 4px}</style>
