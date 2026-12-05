<?php
/** @var string $login_content UM login form, from the page content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$signup_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'register' ) : '';
ob_start();
?>
<h2>New to EventExpo?</h2>
<p>Register your company to see published events, sign up for them and meet other companies.</p>
<?php if ( $signup_url ) : ?>
    <a class="ee-button ee-button-outline" href="<?php echo esc_url( $signup_url ); ?>">Register company</a>
<?php endif; ?>
<p class="ee-auth-note">Just registered? Open the activation link in your email before logging in.</p>
<?php
echo b2b_render_template( 'auth/layout', array(
    'view'  => 'login',
    'title' => 'Log in',
    'intro' => 'Log in with the business email you registered with.',
    'form'  => $login_content,
    'aside' => ob_get_clean(),
) );
