<?php
/** @var string $login_content UM login form, from the page content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// One notice above the form: our own review results, then the account and link errors UM sends here as ?err=.
$notices = array(
    'pending'                     => array( 'info', __( 'Your email is verified. Your company account is awaiting administrator approval.', 'eventexpo' ) ),
    'verification_failed'         => array( 'error', __( 'Email verification could not be completed. Please try your verification link again or contact info@eventexpo.ba.', 'eventexpo' ) ),
    'activation_link_used'        => array( 'info', __( 'This confirmation link was already used or has expired. If you have confirmed your email, log in below.', 'eventexpo' ) ),
    'activation_link_expired'     => array( 'error', __( 'This confirmation link has expired. Write to info@eventexpo.ba and we will send you a new one.', 'eventexpo' ) ),
    'awaiting_email_confirmation' => array( 'info', __( 'Confirm your email first: open the link we sent to your business email.', 'eventexpo' ) ),
    'awaiting_admin_review'       => array( 'info', __( 'Your company account is awaiting administrator approval. We will email you when it is approved.', 'eventexpo' ) ),
    'rejected'                    => array( 'error', __( 'Your company registration was not approved. Write to info@eventexpo.ba if you have questions.', 'eventexpo' ) ),
    'inactive'                    => array( 'error', __( 'This account is deactivated. Write to info@eventexpo.ba if you think this is a mistake.', 'eventexpo' ) ),
    'invalid_nonce'               => array( 'error', __( 'Your session expired. Please log in again.', 'eventexpo' ) ),
);
$code = '';
foreach ( array( 'b2b_review', 'err' ) as $param ) {
    if ( isset( $_GET[ $param ] ) && is_string( $_GET[ $param ] ) && isset( $notices[ sanitize_key( $_GET[ $param ] ) ] ) ) {
        $code = sanitize_key( $_GET[ $param ] );
        break;
    }
}
$notice = '';
if ( is_user_logged_in() ) {
    // The form stays below: UM logs the current account out before logging another one in.
    $current = wp_get_current_user();
    if ( current_user_can( 'manage_options' ) ) {
        $continue = array( admin_url( 'admin.php?page=b2b-overview' ), __( 'Continue to the admin portal', 'eventexpo' ) );
    } else {
        $continue = array( b2b_page_url( 'b2b_events', 'events' ), __( 'Continue to events', 'eventexpo' ) );
    }
    $login_page = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
    $notice = '<div class="ee-login-notice is-info" role="status">' . b2b_icon( 'check' ) . '<p><strong>'
        . esc_html( sprintf( __( "You're already logged in as %s.", 'eventexpo' ), $current->display_name ) ) . '</strong> '
        . sprintf(
            /* translators: 1: link to continue, 2: log out link */
            esc_html__( '%1$s or %2$s to use another account.', 'eventexpo' ),
            '<a href="' . esc_url( $continue[0] ) . '">' . esc_html( $continue[1] ) . '</a>',
            '<a href="' . esc_url( wp_logout_url( $login_page ?: wp_login_url() ) ) . '">' . esc_html__( 'log out', 'eventexpo' ) . '</a>'
        ) . '</p></div>';
} elseif ( $code ) {
    list( $type, $message ) = $notices[ $code ];
    $notice = '<div class="ee-login-notice is-' . esc_attr( $type ) . '" role="' . ( 'error' === $type ? 'alert' : 'status' ) . '">' . b2b_icon( 'error' === $type ? 'x' : 'check' ) . '<p>' . esc_html( $message ) . '</p></div>';
}

$signup_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'register' ) : '';
ob_start();
?>
<div class="ee-login-aside-text">
    <h2><?php echo esc_html__( 'New to EventExpo?', 'eventexpo' ); ?></h2>
    <p><?php echo esc_html__( 'Register your company to join published events and meet other companies.', 'eventexpo' ); ?></p>
</div>
<ol class="ee-login-steps" aria-label="<?php echo esc_attr__( 'How access works', 'eventexpo' ); ?>">
    <li><strong><?php echo esc_html__( 'Register your company', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'Company details and a contact person.', 'eventexpo' ); ?></span></li>
    <li><strong><?php echo esc_html__( 'Confirm your email', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'Open the link we send you.', 'eventexpo' ); ?></span></li>
    <li><strong><?php echo esc_html__( 'Get approved', 'eventexpo' ); ?></strong><span><?php echo esc_html__( 'An administrator reviews your company.', 'eventexpo' ); ?></span></li>
</ol>
<?php if ( $signup_url ) : ?>
    <a class="ee-button ee-button-outline ee-login-register" href="<?php echo esc_url( $signup_url ); ?>"><?php echo esc_html__( 'Register company', 'eventexpo' ); ?><?php echo b2b_icon( 'arrow-right' ); ?></a>
<?php endif; ?>
<?php
echo b2b_render_template( 'auth/layout', array(
    'view'   => 'login',
    'title'  => __( 'Log in', 'eventexpo' ),
    'intro'  => __( 'Use the business email you registered with.', 'eventexpo' ),
    'form'   => $notice . $login_content,
    'aside'  => ob_get_clean(),
    'notice' => (bool) $notice,
    'help'   => sprintf(
        /* translators: %s: support email address, linked */
        esc_html__( 'Trouble logging in? Write to %s', 'eventexpo' ),
        '<a href="mailto:info@eventexpo.ba">info@eventexpo.ba</a>'
    ),
) );
