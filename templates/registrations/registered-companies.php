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
        <input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
        <label><span class="screen-reader-text">Registration status</span>
            <select name="company_status">
                <?php foreach ( array( 'active' => 'Registered', 'paused' => 'Paused', 'cancelled' => 'Cancelled', 'all' => 'All' ) as $value => $label ) : ?>
                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $company_status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="ee-button ee-button-outline" type="submit">Show</button>
        <a class="ee-button" href="<?php echo esc_url( b2b_registration_export_url( $event_id, 'all' === $company_status ? '' : $company_status ) ); ?>"><?php echo b2b_icon( 'download' ); ?>Export CSV</a>
    </form>
    <?php if ( $company_rows ) : ?>
        <div class="ee-table-scroll" tabindex="0" role="region" aria-label="Registered companies">
            <table class="ee-table">
                <thead><tr><th>Company</th><th>Contact person</th><th>Email</th><th>Phone</th><th>Status</th><th>Registered</th></tr></thead>
                <tbody>
                <?php foreach ( $company_rows as $row ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $row['company'] ); ?></strong><?php if ( $row['industry'] || $row['city'] ) : ?><br><span class="ee-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $row['industry'], $row['city'] ) ) ) ); ?></span><?php endif; ?></td>
                        <td><?php echo esc_html( $row['contact'] ); ?></td>
                        <td><?php if ( $row['email'] ) : ?><a href="<?php echo esc_url( 'mailto:' . $row['email'] ); ?>"><?php echo esc_html( $row['email'] ); ?></a><?php endif; ?></td>
                        <td><?php echo esc_html( $row['phone'] ); ?></td>
                        <td><span class="ee-badge ee-badge-<?php echo esc_attr( 'active' === $row['status'] ? 'approved' : 'rejected' ); ?>"><?php echo esc_html( 'active' === $row['status'] ? 'Registered' : ( 'paused' === $row['status'] ? 'Paused' : 'Cancelled' ) ); ?></span></td>
                        <td><?php echo esc_html( $row['registered_at'] ); ?><?php if ( $row['cancelled_at'] ) : ?><br><span class="ee-meta">Cancelled <?php echo esc_html( $row['cancelled_at'] ); ?></span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else : ?>
        <div class="ee-empty"><?php echo b2b_icon( 'users' ); ?><h2>No companies here yet</h2><p>Companies appear here when they register for this event.</p></div>
    <?php endif; ?>
</div>
