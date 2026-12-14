<?php
/** @var string $registration_content UM register form, from the page content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$login_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
$login_url = $login_url ?: wp_login_url();
// UM returns here with ?message=checkmail once the signup is saved: show the next steps instead of the form.
if ( isset( $_GET['message'] ) && 'checkmail' === $_GET['message'] ) {
    echo b2b_render_template( 'auth/layout', array(
        'view'  => 'checkmail',
        'title' => 'Check your email',
        'panel' => b2b_render_template( 'auth/check-email' ),
    ) );
    return;
}
ob_start();
?>
<h2>After you register</h2>
<ol class="ee-steps">
    <li><strong>Confirm your email</strong><span>Open the verification link sent to your business email.</span></li>
    <li><strong>Wait for approval</strong><span>An administrator reviews your company. We email you the decision before you can log in.</span></li>
    <li><strong>Complete your profile</strong><span>Add products, services and business activities so other companies can find you.</span></li>
    <li><strong>Join events</strong><span>Published events are visible to registered companies.</span></li>
</ol>
<div class="ee-auth-switch-note">
    <p>Already registered?</p>
    <a class="ee-button ee-button-outline" href="<?php echo esc_url( $login_url ); ?>">Log in</a>
</div>
<?php
echo b2b_render_template( 'auth/layout', array(
    'view'  => 'signup',
    'title' => 'Register company',
    'intro' => 'One account per company. Website and description are optional; everything else is required.',
    'form'  => $registration_content,
    'aside' => ob_get_clean(),
) );
