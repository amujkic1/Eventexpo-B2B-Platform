<?php
/** @var string $login_content UM login form, from the page content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$review_message = isset( $_GET['b2b_review'] ) && is_string( $_GET['b2b_review'] ) ? sanitize_key( $_GET['b2b_review'] ) : '';
if ( 'pending' === $review_message ) { $login_content = '<div class="ee-notice" role="status">Your email is verified. Your company account is awaiting administrator approval.</div>' . $login_content; }
if ( 'verification_failed' === $review_message ) { $login_content = '<div class="ee-notice" role="status">Email verification could not be completed. Please try your verification link again or contact info@eventexpo.ba.</div>' . $login_content; }
$signup_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'register' ) : '';
ob_start();
?>
<h2>New to EventExpo?</h2>
<p>Register your company to see published events, sign up for them and meet other companies.</p>
<?php if ( $signup_url ) : ?>
    <a class="ee-button ee-button-outline" href="<?php echo esc_url( $signup_url ); ?>">Register company</a>
<?php endif; ?>
<p class="ee-auth-note">Just registered? Verify your email and wait for administrator approval before logging in.</p>
<?php
echo b2b_render_template( 'auth/layout', array(
    'view'  => 'login',
    'title' => 'Log in',
    'intro' => 'Log in with the business email you registered with.',
    'form'  => $login_content,
    'aside' => ob_get_clean(),
) );
