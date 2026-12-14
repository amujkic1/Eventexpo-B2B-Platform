<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$date = b2b_date_parts( $data['start_date'] );
?>
<div class="ee-crumb"><a href="<?php echo esc_url( b2b_page_url( 'b2b_manage_event', 'manage-event' ) ); ?>"><?php echo esc_html__( 'Event administration', 'eventexpo' ); ?></a><?php echo b2b_icon( 'chevron-right' ); ?><span><?php echo esc_html( $event->post_title ); ?></span></div>
<div class="ee-page-heading"><div><h1><?php echo esc_html( $event->post_title ); ?></h1><div class="ee-meta"><span><?php echo b2b_icon( 'calendar-days' ); ?><?php echo esc_html( $date['label'] ); ?></span><span><?php echo b2b_icon( 'map-pin' ); ?><?php echo esc_html( implode( ', ', array_filter( array( $data['location'], $data['city'], $data['country'] ) ) ) ?: __( 'Location to be announced', 'eventexpo' ) ); ?></span><span class="ee-badge ee-badge-<?php echo esc_attr( $event->post_status ); ?>"><?php echo esc_html( b2b_status_label( $event->post_status ) ); ?></span></div></div><div class="ee-actions"><?php if ( current_user_can( 'manage_options' ) ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( get_edit_post_link( $event_id ) ); ?>"><?php echo esc_html__( 'Edit in WordPress Admin', 'eventexpo' ); ?></a><?php endif; ?><?php if ( 'publish' === $event->post_status ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php echo b2b_icon( 'external-link' ); ?><?php echo esc_html__( 'View event', 'eventexpo' ); ?></a><?php endif; ?></div></div>
<?php if ( $message ) : ?><div class="ee-notice <?php echo $field_failure ? 'ee-notice-error' : ''; ?>" role="<?php echo $field_failure ? 'alert' : 'status'; ?>"><?php echo esc_html( $message ); ?></div><?php endif; ?>

<div class="ee-stats"><div class="ee-stat"><span><?php echo esc_html__( 'Registered companies', 'eventexpo' ); ?></span><strong><?php echo esc_html( $company_counts['active'] ); ?></strong></div><div class="ee-stat"><span><?php echo esc_html__( 'Places', 'eventexpo' ); ?></span><strong><?php echo esc_html( $data['max_companies'] ? $data['max_companies'] : __( 'No limit', 'eventexpo' ) ); ?></strong></div><div class="ee-stat"><span><?php echo esc_html__( 'Cancelled registrations', 'eventexpo' ); ?></span><strong><?php echo esc_html( $company_counts['cancelled'] ); ?></strong></div></div>
<div data-ee-tabs>
    <div class="ee-tabs" role="tablist" aria-label="<?php echo esc_attr__( 'Event management', 'eventexpo' ); ?>">
        <button type="button" id="ee-companies-tab" role="tab" aria-controls="ee-companies" aria-selected="true"><?php echo esc_html__( 'Registered companies', 'eventexpo' ); ?> <span class="ee-count"><?php echo esc_html( $company_counts['active'] ); ?></span></button>
        <button type="button" id="ee-registrations-tab" role="tab" aria-controls="ee-registrations" aria-selected="false"><?php echo esc_html__( 'Historical registrations', 'eventexpo' ); ?> <span class="ee-count"><?php echo esc_html( $registration_results['counts']['total'] ); ?></span></button>
        <button type="button" id="ee-fields-tab" role="tab" aria-controls="ee-registration-fields" aria-selected="false"><?php echo esc_html__( 'Registration form', 'eventexpo' ); ?> <span class="ee-count"><?php echo esc_html( count( $registration_fields ) ); ?></span></button>
    </div>
    <section id="ee-companies" role="tabpanel" aria-labelledby="ee-companies-tab">
        <?php echo b2b_render_template( 'registrations/registered-companies', compact( 'event_id', 'company_rows', 'company_status' ) ); ?>
    </section>
    <section id="ee-registrations" role="tabpanel" aria-labelledby="ee-registrations-tab">
        <?php echo b2b_render_template( 'registrations/event-registrations', compact( 'event_id', 'registration_rows', 'registration_results', 'registration_search', 'registration_status', 'registration_url', 'registration_page_id' ) ); ?>
    </section>
    <section id="ee-registration-fields" role="tabpanel" aria-labelledby="ee-fields-tab">
        <?php echo b2b_render_template( 'registrations/event-registration-fields', compact( 'event_id', 'registration_fields', 'field_failure', 'can_edit_fields' ) ); ?>
    </section>
</div>

<?php echo b2b_admin_meetings_section( $event_id ); ?>
