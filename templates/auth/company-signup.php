<?php
/** @var string $registration_content UM register form, from the page content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$login_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
$login_url = $login_url ?: wp_login_url();
// UM returns here with ?message=checkmail once the signup is saved: show the next steps instead of the form.
if ( isset( $_GET['message'] ) && 'checkmail' === $_GET['message'] ) {
    echo b2b_render_template( 'auth/layout', array(
        'view'  => 'checkmail',
        'title' => __( 'Check your email', 'eventexpo' ),
        'panel' => b2b_render_template( 'auth/check-email' ),
    ) );
    return;
}
ob_start();
?>
<h2><?php echo esc_html__( 'After you register', 'eventexpo' ); ?></h2>
<ol class="ee-steps">
    <li><strong><?php echo esc_html__( 'Confirm your email', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'Open the verification link sent to your business email.', 'eventexpo' ); ?></span></li>
    <li><strong><?php echo esc_html__( 'Wait for approval', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'An administrator reviews your company. We email you the decision before you can log in.', 'eventexpo' ); ?></span></li>
    <li><strong><?php echo esc_html__( 'Complete your profile', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'Add products, services and business activities so other companies can find you.', 'eventexpo' ); ?></span></li>
    <li><strong><?php echo esc_html__( 'Join events', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'Published events are visible to registered companies.', 'eventexpo' ); ?></span></li>
</ol>
<div class="ee-auth-switch-note">
    <p><?php echo esc_html__( 'Already registered?', 'eventexpo' ); ?></p>
    <a class="ee-button ee-button-outline" href="<?php echo esc_url( $login_url ); ?>"><?php echo esc_html__( 'Log in', 'eventexpo' ); ?></a>
</div>
<?php
echo b2b_render_template( 'auth/layout', array(
    'view'  => 'signup',
    'title' => __( 'Register company', 'eventexpo' ),
    'intro' => __( 'One account per company. Website and description are optional; everything else is required.', 'eventexpo' ),
    'form'  => $registration_content,
    'aside' => ob_get_clean(),
) );
