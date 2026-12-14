<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
echo ( '<div class="wrap"><h1>' . __( 'Registration email review', 'eventexpo' ) . '</h1><p>' . __( 'Migration preserves all historical answers and reserves every usable legacy email. Multiple possible addresses and existing duplicates require manual review. Missing addresses cannot be matched retrospectively.', 'eventexpo' ) . '</p>' );
if ( 'complete' === $result ) { echo ( '<div class="notice notice-success"><p>' . __( 'Migration complete. Review any records listed below.', 'eventexpo' ) . '</p></div>' ); }
if ( 'failed' === $result || $last_error ) {
    echo ( '<div class="notice notice-error"><p>' . __( 'Migration could not finish. Existing registrations remain intact.', 'eventexpo' ) . '</p>' );
    if ( is_array( $last_error ) && isset( $last_error['message'], $last_error['code'] ) ) {
        echo '<p><strong>' . esc_html__( 'Reason:', 'eventexpo' ) . '</strong> ' . esc_html( $last_error['message'] ) . ' <code>' . esc_html( $last_error['code'] ) . '</code></p>';
    }
    echo '</div>';
}
echo ( '<h2>' . __( 'Database checks (read only)', 'eventexpo' ) . '</h2><ul>' );
foreach ( $storage_diagnostics as $role => $engine ) {
    echo '<li>' . esc_html( $role ) . ': <strong>' . esc_html( $engine ) . '</strong></li>';
}
echo ( '</ul><p>' . __( 'All three tables must use InnoDB. An unavailable email index before the first successful installation may indicate missing CREATE permissions. These checks do not alter table engines.', 'eventexpo' ) . '</p>' );
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
wp_nonce_field( 'b2b_migrate_emails' );
echo '<input type="hidden" name="action" value="b2b_migrate_emails">';
submit_button( __( 'Run or resume email migration', 'eventexpo' ) );
echo ( '</form><p>' . __( 'For large sites use', 'eventexpo' ) . ' <code>' . 'wp eventexpo registrations-migrate' . '</code>' . __( '. Pause other registration imports and writers during migration.', 'eventexpo' ) . '</p>' );
echo ( '<h2>' . __( 'Records requiring review (', 'eventexpo' ) ) . esc_html( $total ) . ')</h2><ul>';
foreach ( $review_rows as $row ) {
    echo '<li><a href="' . esc_url( $row['edit_url'] ) . '">' . esc_html__( 'Registration', 'eventexpo' ) . ' ' . esc_html( $row['id'] ) . '</a>: ' . esc_html( $row['issues'] ) . '</li>';
}
echo '</ul>';
if ( $previous_url ) { echo '<a href="' . esc_url( $previous_url ) . ( '">' . __( 'Previous', 'eventexpo' ) . '</a> ' ); }
if ( $next_url ) { echo '<a href="' . esc_url( $next_url ) . ( '">' . __( 'Next', 'eventexpo' ) . '</a>' ); }
echo '</div>';
