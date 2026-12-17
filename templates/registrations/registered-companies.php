<?php
/**
 * Registered companies for administrators (EVT-09), with CSV export.
 *
 * @var int    $event_id
 * @var array  $company_rows   b2b_get_event_registration_rows().
 * @var string $company_status active, cancelled or all.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$base = b2b_get_manage_event_url( $event_id );
?>
<div class="ee-panel">
    <form method="get" action="<?php echo esc_url( strtok( $base, '?' ) ); ?>#ee-companies" class="ee-registration-toolbar">
        <input type="hidden" name="page" value="b2b-event-registrations"><input type="hidden" name="section" value="companies">
        <input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
        <label><span class="screen-reader-text"><?php echo esc_html__( 'Registration status', 'eventexpo' ); ?></span>
            <select name="company_status">
                <?php foreach ( array( 'active' => __( 'Registered', 'eventexpo' ), 'paused' => __( 'Paused', 'eventexpo' ), 'cancelled' => __( 'Cancelled', 'eventexpo' ), 'all' => __( 'All', 'eventexpo' ) ) as $value => $label ) : ?>
                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $company_status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="button" type="submit"><?php echo esc_html__( 'Show', 'eventexpo' ); ?></button>
        <a class="button button-primary" href="<?php echo esc_url( b2b_registration_export_url( $event_id, 'all' === $company_status ? '' : $company_status ) ); ?>"><?php echo esc_html__( 'Export CSV', 'eventexpo' ); ?></a>
    </form>
    <?php if ( $company_rows ) : ?>
        <div class="ee-table-scroll" tabindex="0" role="region" aria-label="<?php echo esc_attr__( 'Registered companies', 'eventexpo' ); ?>">
            <table class="widefat striped">
                <thead><tr><th><?php echo esc_html__( 'Company', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Contact person', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Email', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Phone', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Status', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Registered', 'eventexpo' ); ?></th></tr></thead>
                <tbody>
                <?php foreach ( $company_rows as $row ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $row['company'] ); ?></strong><?php if ( $row['industry'] || $row['city'] ) : ?><br><span class="ee-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $row['industry'], $row['city'] ) ) ) ); ?></span><?php endif; ?></td>
                        <td><?php echo esc_html( $row['contact'] ); ?></td>
                        <td><?php if ( $row['email'] ) : ?><a href="<?php echo esc_url( 'mailto:' . $row['email'] ); ?>"><?php echo esc_html( $row['email'] ); ?></a><?php endif; ?></td>
                        <td><?php echo esc_html( $row['phone'] ); ?></td>
                        <td><span class="ee-badge ee-badge-<?php echo esc_attr( 'active' === $row['status'] ? 'approved' : 'rejected' ); ?>"><?php echo esc_html( 'active' === $row['status'] ? __( 'Registered', 'eventexpo' ) : ( 'paused' === $row['status'] ? __( 'Paused', 'eventexpo' ) : __( 'Cancelled', 'eventexpo' ) ) ); ?></span></td>
                        <td><?php echo esc_html( $row['registered_at'] ); ?><?php if ( $row['cancelled_at'] ) : ?><br><span class="ee-meta"><?php echo esc_html__( 'Cancelled', 'eventexpo' ); ?> <?php echo esc_html( $row['cancelled_at'] ); ?></span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else : ?>
        <div class="ee-empty"><h2><?php echo esc_html__( 'No companies here yet', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'Companies appear here when they register for this event.', 'eventexpo' ); ?></p></div>
    <?php endif; ?>
</div>
