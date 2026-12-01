<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<p><a href="<?php echo esc_url( b2b_get_manage_event_url( $event_id ) ); ?>">Manage historical registrations and registration fields</a></p>
<?php wp_nonce_field( 'b2b_save_event_details', 'b2b_event_details_nonce' ); ?>

    <p>
        <label for="start_date">
            <strong>Start Date</strong>
        </label>
        <br>

        <input
            type="date"
            id="start_date"
            name="start_date"
            value="<?php echo esc_attr( $start_date ); ?>"
        >
    </p>

    <p>
        <label for="end_date">
            <strong>End Date</strong>
        </label>
        <br>

        <input
            type="date"
            id="end_date"
            name="end_date"
            value="<?php echo esc_attr( $end_date ); ?>"
        >
    </p>

    <p>
        <label for="location">
            <strong>Location</strong>
        </label>
        <br>

        <input
            type="text"
            id="location"
            name="location"
            value="<?php echo esc_attr( $location ); ?>"
        >
    </p>

    <p>
        <label for="city">
            <strong>City</strong>
        </label>
        <br>

        <input
            type="text"
            id="city"
            name="city"
            value="<?php echo esc_attr( $city ); ?>"
        >
    </p>

    <p>
        <label for="country">
            <strong>Country</strong>
        </label>
        <br>

        <input
            type="text"
            id="country"
            name="country"
            list="ee-admin-event-countries"
            autocomplete="country-name"
            value="<?php echo esc_attr( $country ); ?>"
        >
        <?php echo b2b_country_datalist( 'ee-admin-event-countries' ); ?>
    </p>
