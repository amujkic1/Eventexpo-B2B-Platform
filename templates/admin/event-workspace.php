<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<div class="wrap ee-admin-event">
    <h1><?php echo esc_html( $event->post_title ); ?></h1>
    <p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=event' ) ); ?>"><?php esc_html_e( 'Events', 'eventexpo' ); ?></a> · <a href="<?php echo esc_url( get_edit_post_link( $event_id ) ); ?>"><?php esc_html_e( 'Edit event', 'eventexpo' ); ?></a><?php if ( 'publish' === $event->post_status ) : ?> · <a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php esc_html_e( 'View event', 'eventexpo' ); ?></a><?php endif; ?></p>
    <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Event management', 'eventexpo' ); ?>">
        <?php foreach ( array( 'companies' => __( 'Registered companies', 'eventexpo' ), 'historical' => __( 'Historical registrations', 'eventexpo' ), 'fields' => __( 'Registration form', 'eventexpo' ), 'meetings' => __( 'B2B meetings', 'eventexpo' ) ) as $key => $label ) : ?>
            <a class="nav-tab <?php echo $section === $key ? 'nav-tab-active' : ''; ?>" <?php echo $section === $key ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( b2b_get_admin_event_url( $event_id, $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ( $message ) : ?><div class="notice <?php echo $is_error ? 'notice-error' : 'notice-success'; ?>" role="<?php echo $is_error ? 'alert' : 'status'; ?>"><p><?php echo esc_html( $message ); ?></p></div><?php endif; ?>
    <?php if ( 'companies' === $section ) : ?>
        <p><?php echo esc_html__( 'Registered companies', 'eventexpo' ) . ': ' . esc_html( b2b_count_active_registrations( $event_id ) ); ?> · <?php echo esc_html__( 'Places', 'eventexpo' ) . ': ' . esc_html( $data['max_companies'] ?: __( 'No limit', 'eventexpo' ) ); ?></p>
        <section id="ee-companies"><?php echo b2b_render_template( 'registrations/registered-companies', compact( 'event_id', 'company_rows', 'company_status' ) ); ?></section>
    <?php elseif ( 'historical' === $section ) : ?>
        <section id="ee-registrations"><h2><?php esc_html_e( 'Historical registrations', 'eventexpo' ); ?></h2><?php echo b2b_render_template( 'registrations/event-registrations', compact( 'event_id', 'registration_rows', 'registration_results', 'registration_search', 'registration_status', 'registration_url' ) ); ?></section>
    <?php elseif ( 'fields' === $section ) : ?>
        <section id="ee-registration-fields"><?php echo b2b_render_template( 'registrations/event-registration-fields', compact( 'event_id', 'registration_fields', 'field_failure', 'can_edit_fields' ) ); ?></section>
    <?php else : ?>
        <?php echo b2b_admin_meetings_section( $event_id ); ?>
    <?php endif; ?>
</div>
