<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$profile_url = b2b_page_url( 'b2b_my_company', 'my-company' );
$completion = (int) round( count( array_filter( $profile_checks ) ) / count( $profile_checks ) * 100 );
?>
<div class="ee-page-heading">
    <div><h1>Welcome, <?php echo esc_html( $user->first_name ?: $user->display_name ); ?></h1><p><?php echo esc_html( $company_title ?: 'Your EventExpo workspace' ); ?><?php if ( $company_industry ) : ?> &middot; <?php echo esc_html( $company_industry ); ?><?php endif; ?></p></div>
</div>
<?php if ( $setup_message ) : ?><div class="ee-notice" role="status"><?php echo esc_html( $setup_message ); ?></div><?php endif; ?>
<?php if ( $company_id ) : ?>
<div class="ee-grid ee-two-column">
    <section class="ee-card"><h2>Your company</h2><p class="ee-muted"><?php echo esc_html( $company_title ); ?></p><p>Keep your company information up to date.</p><a class="ee-button ee-button-outline" href="<?php echo esc_url( $profile_url ); ?>">Edit company profile <?php echo b2b_icon( 'arrow-right' ); ?></a></section>
    <aside class="ee-stack">
        <section class="ee-card"><h2>Profile completeness</h2><div class="ee-progress-value"><?php echo esc_html( $completion ); ?>%</div><progress class="ee-progress" value="<?php echo esc_attr( $completion ); ?>" max="100" aria-label="Company profile completeness"></progress><ul class="ee-checklist">
        <?php foreach ( $profile_checks as $label => $complete ) : ?><li><?php echo b2b_icon( $complete ? 'check' : 'plus' ); ?><span><?php echo esc_html( $label ); ?></span><span class="screen-reader-text"><?php echo $complete ? 'Complete' : 'Incomplete'; ?></span></li><?php endforeach; ?>
        </ul></section>
    </aside>
</div>
<?php elseif ( $setup_failed ) : ?><div class="ee-empty"><?php echo b2b_icon( 'building-2' ); ?><h2>Your company profile was not created</h2><p>Your account is active, but we could not create your company profile. Try again, or contact EventExpo if this keeps happening.</p>
    <form method="post"><?php wp_nonce_field( 'b2b_retry_company_setup_' . $user->ID, 'b2b_setup_nonce' ); ?><button class="ee-button" type="submit" name="b2b_retry_company_setup" value="1"><?php echo b2b_icon( 'rotate-ccw' ); ?>Try again</button></form></div>
<?php else : ?><div class="ee-empty"><?php echo b2b_icon( 'building-2' ); ?><h2>No company connected</h2><p>No company profile is connected to your account.</p></div><?php endif; ?>
