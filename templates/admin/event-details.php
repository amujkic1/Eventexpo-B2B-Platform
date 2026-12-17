<?php
/**
 * Event details meta box (PRD §4.4). Times are in the site time zone.
 *
 * @var int    $event_id
 * @var array  $details           b2b_stored_event_details() shape.
 * @var string $status            Lifecycle key.
 * @var string $status_label
 * @var int    $cancelled_at
 * @var bool   $has_registrations
 * @var array  $errors            Messages keyed by field, from the last save.
 * @var array  $formats
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$error = static function ( $key ) use ( $errors ) {
    return isset( $errors[ $key ] ) ? '<p class="b2b-field-error" id="b2b-error-' . esc_attr( $key ) . '">' . esc_html( $errors[ $key ] ) . '</p>' : '';
};
$invalid = static function ( $key ) use ( $errors ) {
    return isset( $errors[ $key ] ) ? ' ' . 'aria-invalid="true" aria-describedby="b2b-error-' . esc_attr( $key ) . '"' : '';
};
$timezone = wp_timezone_string();
?>
<style>
    #b2b_event_details .b2b-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px 24px; margin: 0 0 20px; }
    #b2b_event_details .b2b-field label, #b2b_event_details legend { display: block; font-weight: 600; margin-bottom: 4px; padding: 0; }
    #b2b_event_details .b2b-field input[type=text], #b2b_event_details .b2b-field input[type=number], #b2b_event_details textarea, #b2b_event_details select { width: 100%; max-width: 100%; }
    #b2b_event_details .b2b-pair { display: flex; gap: 8px; }
    #b2b_event_details .b2b-pair input { flex: 1; min-width: 0; }
    #b2b_event_details .b2b-help { color: #646970; margin: 4px 0 0; }
    #b2b_event_details .b2b-field-error { color: #b32d2e; margin: 4px 0 0; }
    #b2b_event_details [aria-invalid=true] { border-color: #b32d2e; }
    #b2b_event_details h3 { margin: 24px 0 12px; padding-bottom: 6px; border-bottom: 1px solid #dcdcde; font-size: 14px; }
    #b2b_event_details fieldset { margin: 0; padding: 0; border: 0; }
    #b2b_event_details .b2b-status { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
</style>
<?php wp_nonce_field( 'b2b_save_event_details', 'b2b_event_details_nonce' ); ?>
<p class="b2b-help"><?php echo wp_kses_post( sprintf( __( 'Fields marked * are required before the event can be published. Times use the site time zone (%1$s). Add a cover image in the %2$s box in the sidebar; a landscape photo at least 1600 px wide works best.', 'eventexpo' ), esc_html( $timezone ), '<strong>' . esc_html__( 'Event image', 'eventexpo' ) . '</strong>' ) ); ?></p>

<div class="b2b-field">
    <label for="short_description"><?php echo esc_html__( 'Short description *', 'eventexpo' ); ?></label>
    <textarea id="short_description" name="short_description" rows="2" maxlength="300"<?php echo $invalid( 'short_description' ); ?>><?php echo esc_textarea( $details['short_description'] ); ?></textarea>
    <p class="b2b-help"><?php echo esc_html__( 'Shown on event lists. Up to 300 characters; use the editor above for the detailed description.', 'eventexpo' ); ?></p>
    <?php echo $error( 'short_description' ); ?>
</div>

<h3><?php echo esc_html__( 'Date and registration', 'eventexpo' ); ?></h3>
<div class="b2b-grid">
    <?php foreach ( array( 'start' => __( 'Starts', 'eventexpo' ), 'end' => __( 'Ends', 'eventexpo' ), 'deadline' => __( 'Registration deadline', 'eventexpo' ) ) as $key => $label ) : ?>
        <fieldset class="b2b-field">
            <legend><?php echo esc_html( $label ); ?> *</legend>
            <div class="b2b-pair">
                <input type="date" id="<?php echo esc_attr( $key ); ?>_date" name="<?php echo esc_attr( $key ); ?>_date" aria-label="<?php echo esc_attr( sprintf( __( '%s date', 'eventexpo' ), $label ) ); ?>" value="<?php echo esc_attr( $details[ $key . '_date' ] ); ?>"<?php echo $invalid( $key ); ?>>
                <input type="time" id="<?php echo esc_attr( $key ); ?>_time" name="<?php echo esc_attr( $key ); ?>_time" aria-label="<?php echo esc_attr( sprintf( __( '%s time', 'eventexpo' ), $label ) ); ?>" value="<?php echo esc_attr( $details[ $key . '_time' ] ); ?>"<?php echo $invalid( $key ); ?>>
            </div>
            <?php if ( 'deadline' === $key ) : ?><p class="b2b-help"><?php echo esc_html__( 'Companies can register until this time. It must be before the event starts.', 'eventexpo' ); ?></p><?php endif; ?>
            <?php echo $error( $key ); ?>
        </fieldset>
    <?php endforeach; ?>
    <div class="b2b-field">
        <label for="max_companies"><?php echo esc_html__( 'Maximum number of companies', 'eventexpo' ); ?></label>
        <input type="number" id="max_companies" name="max_companies" min="1" step="1" value="<?php echo esc_attr( $details['max_companies'] ); ?>"<?php echo $invalid( 'max_companies' ); ?>>
        <p class="b2b-help"><?php echo esc_html__( 'Leave empty for no limit.', 'eventexpo' ); ?></p>
        <?php echo $error( 'max_companies' ); ?>
    </div>
</div>

<h3><?php echo esc_html__( 'Format and location', 'eventexpo' ); ?></h3>
<div class="b2b-grid">
    <div class="b2b-field">
        <label for="event_format"><?php echo esc_html__( 'Format *', 'eventexpo' ); ?></label>
        <select id="event_format" name="event_format"<?php echo $invalid( 'format' ); ?>>
            <option value=""><?php echo esc_html__( 'Choose a format', 'eventexpo' ); ?></option>
            <?php foreach ( $formats as $value => $label ) : ?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $details['format'], $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <?php echo $error( 'format' ); ?>
    </div>
    <div class="b2b-field">
        <label for="location"><?php echo esc_html__( 'Venue', 'eventexpo' ); ?></label>
        <input type="text" id="location" name="location" value="<?php echo esc_attr( $details['location'] ); ?>"<?php echo $invalid( 'location' ); ?>>
        <?php echo $error( 'location' ); ?>
    </div>
    <div class="b2b-field">
        <label for="city"><?php echo esc_html__( 'City', 'eventexpo' ); ?></label>
        <input type="text" id="city" name="city" value="<?php echo esc_attr( $details['city'] ); ?>"<?php echo $invalid( 'city' ); ?>>
        <?php echo $error( 'city' ); ?>
    </div>
    <div class="b2b-field">
        <label for="country"><?php echo esc_html__( 'Country', 'eventexpo' ); ?></label>
        <input type="text" id="country" name="country" list="ee-admin-event-countries" autocomplete="country-name" value="<?php echo esc_attr( $details['country'] ); ?>"<?php echo $invalid( 'country' ); ?>>
        <?php echo b2b_country_datalist( 'ee-admin-event-countries' ); ?>
        <?php echo $error( 'country' ); ?>
    </div>
</div>
<p class="b2b-help"><?php echo esc_html__( 'Venue, city and country are required unless the event is online.', 'eventexpo' ); ?></p>

<h3><?php echo esc_html__( 'B2B meetings', 'eventexpo' ); ?></h3>
<fieldset class="b2b-field">
    <legend class="screen-reader-text"><?php echo esc_html__( 'B2B meetings', 'eventexpo' ); ?></legend>
    <p><label><input type="checkbox" name="meetings_in_person" value="1" <?php checked( $details['meetings_in_person'] ); ?>> <?php echo esc_html__( 'In-person B2B meetings enabled', 'eventexpo' ); ?></label></p>
    <?php echo $error( 'meetings_in_person' ); ?>
    <p><label><input type="checkbox" name="meetings_online" value="1" <?php checked( $details['meetings_online'] ); ?>> <?php echo esc_html__( 'Online B2B meetings enabled', 'eventexpo' ); ?></label></p>
</fieldset>

<?php echo b2b_render_meeting_settings( $event_id, $details, $errors ); ?>

<h3><?php echo esc_html__( 'Event status', 'eventexpo' ); ?></h3>
<div class="b2b-status">
    <span><strong><?php echo esc_html( $status_label ); ?></strong><?php if ( $cancelled_at ) : ?> <?php echo esc_html( sprintf( __( 'on %s', 'eventexpo' ), b2b_local_date( b2b_date_format( 'j M Y, H:i' ), $cancelled_at ) ) ); ?><?php endif; ?></span>
    <?php if ( in_array( $status, array( 'published', 'in_progress' ), true ) ) : ?>
        <label><input type="checkbox" name="b2b_cancel_event" value="1"> <?php echo esc_html__( 'Cancel this event when I click Update', 'eventexpo' ); ?></label>
    <?php endif; ?>
</div>
<p class="b2b-help">
    <?php if ( 'cancelled' === $status ) : ?>
        <?php echo esc_html__( 'Cancellation is final. Companies see this event as cancelled.', 'eventexpo' ); ?>
    <?php elseif ( in_array( $status, array( 'published', 'in_progress' ), true ) ) : ?>
        <?php echo esc_html__( 'Companies will see the event as cancelled. Cancellation cannot be undone.', 'eventexpo' ); ?>
    <?php else : ?>
        <?php echo esc_html__( 'In progress and Completed follow from the dates once the event is published.', 'eventexpo' ); ?>
    <?php endif; ?>
    <?php if ( $has_registrations ) : ?><?php echo esc_html__( 'This event has registrations, so it can be cancelled but not deleted.', 'eventexpo' ); ?><?php endif; ?>
</p>
<?php echo $error( 'cancel' ); ?>
<p><a href="<?php echo esc_url( b2b_get_admin_event_url( $event_id, 'historical' ) ); ?>"><?php echo esc_html__( 'Manage historical registrations and registration fields', 'eventexpo' ); ?></a></p>
