<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<?php if ( $registration_results['counts']['total'] ) : ?>
<div class="ee-panel">
    <form method="get" action="#ee-registrations" class="ee-registration-toolbar">
        <input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
        <?php if ( null !== $registration_page_id ) : ?><input type="hidden" name="page_id" value="<?php echo esc_attr( $registration_page_id ); ?>"><?php endif; ?>
        <label class="ee-search"><span class="screen-reader-text"><?php echo esc_html__( 'Search registration answers or number', 'eventexpo' ); ?></span><?php echo b2b_icon( 'search' ); ?><input type="search" name="registration_search" value="<?php echo esc_attr( $registration_search ); ?>" placeholder="<?php echo esc_attr__( 'Search answers or #number…', 'eventexpo' ); ?>"></label>
        <label><span class="screen-reader-text"><?php echo esc_html__( 'Registration status', 'eventexpo' ); ?></span><select name="registration_status"><?php foreach ( array( '' => __( 'All statuses', 'eventexpo' ), 'approved' => __( 'Approved', 'eventexpo' ), 'pending' => __( 'Pending', 'eventexpo' ), 'rejected' => __( 'Rejected', 'eventexpo' ) ) as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $registration_status, $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
        <button class="ee-button" type="submit"><?php echo esc_html__( 'Search', 'eventexpo' ); ?></button>
    </form>
    <div class="ee-table-scroll" tabindex="0" role="region" aria-label="<?php echo esc_attr__( 'Event registrations', 'eventexpo' ); ?>">
        <table class="ee-table"><thead><tr><th><?php echo esc_html__( 'Registration', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Date', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Submitted answers', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Status', 'eventexpo' ); ?></th><th><?php echo esc_html__( 'Actions', 'eventexpo' ); ?></th></tr></thead><tbody>
        <?php foreach ( $registration_rows as $registration ) : $status = $registration['status'] ?: 'pending'; ?>
            <tr data-ee-registration-row data-status="<?php echo esc_attr( $status ); ?>">
                <td><strong>#<?php echo esc_html( $registration['id'] ); ?></strong></td>
                <td><?php echo esc_html( $registration['date'] ); ?></td>
                <td class="ee-answer"><?php echo b2b_render_template( 'registrations/registration-answers', array( 'answer_rows' => $registration['answers'] ) ); ?></td>
                <td><span class="ee-badge ee-badge-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( b2b_display_label( $status ) ); ?></span></td>
                <td><div class="ee-actions">
                    <?php foreach ( array( 'approved' => array( __( 'Approve', 'eventexpo' ), 'check' ), 'rejected' => array( __( 'Reject', 'eventexpo' ), 'x' ), 'pending' => array( __( 'Reset to pending', 'eventexpo' ), 'rotate-ccw' ) ) as $action_status => $action ) : ?>
                    <form method="post" action="<?php echo esc_url( $registration_url . '#ee-registrations' ); ?>">
                        <?php wp_nonce_field( 'b2b_update_registration_' . $registration['id'], 'b2b_status_nonce' ); ?>
                        <input type="hidden" name="b2b_update_registration_status" value="1">
                        <input type="hidden" name="registration_id" value="<?php echo esc_attr( $registration['id'] ); ?>">
                        <input type="hidden" name="new_status" value="<?php echo esc_attr( $action_status ); ?>">
                        <button type="submit" class="ee-icon-button" title="<?php echo esc_attr( $action[0] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%1$s registration %2$s', 'eventexpo' ), $action[0], $registration['id'] ) ); ?>" <?php disabled( $status, $action_status ); ?>><?php echo b2b_icon( $action[1] ); ?></button>
                    </form>
                    <?php endforeach; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>
    <?php if ( ! $registration_rows ) : ?><p class="ee-filter-empty"><?php echo esc_html__( 'No registrations match your filters.', 'eventexpo' ); ?></p><?php endif; ?>
</div>
<p class="ee-muted ee-small" style="margin-top:12px"><?php echo esc_html( sprintf( __( '%1$s shown · %2$s matching registrations', 'eventexpo' ), number_format_i18n( count( $registration_rows ) ), number_format_i18n( $registration_results['total'] ) ) ); ?></p>
<?php if ( $registration_results['pages'] > 1 ) : ?><nav class="ee-actions" aria-label="<?php echo esc_attr__( 'Registration pages', 'eventexpo' ); ?>" style="margin-top:16px">
    <?php if ( $registration_results['page'] > 1 ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( add_query_arg( 'registration_page', $registration_results['page'] - 1, $registration_url ) . '#ee-registrations' ); ?>"><?php echo esc_html__( 'Previous', 'eventexpo' ); ?></a><?php endif; ?>
    <span><?php echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'eventexpo' ), $registration_results['page'], $registration_results['pages'] ) ); ?></span>
    <?php if ( $registration_results['page'] < $registration_results['pages'] ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( add_query_arg( 'registration_page', $registration_results['page'] + 1, $registration_url ) . '#ee-registrations' ); ?>"><?php echo esc_html__( 'Next', 'eventexpo' ); ?></a><?php endif; ?>
</nav><?php endif; ?>
<?php else : ?><div class="ee-empty"><?php echo b2b_icon( 'users' ); ?><h2><?php echo esc_html__( 'No registrations yet', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'Submitted registrations will appear here.', 'eventexpo' ); ?></p></div><?php endif; ?>
