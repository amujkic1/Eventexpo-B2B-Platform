<?php
/**
 * Public layout for the login and company signup pages:
 * header, cream banner with breadcrumb, the UM form beside a short aside, and footer.
 *
 * @var string $view    login|signup
 * @var string $title   Page heading.
 * @var string $intro   One line under the heading.
 * @var string $form    UM form markup (already filtered page content).
 * @var string $aside   Aside markup.
 * @var string $panel   Optional: a single centred panel shown instead of the banner, form and aside.
 * @var bool   $notice  Optional: the form starts with our own notice, so UM's duplicate error is hidden.
 * @var string $help    Optional, login only: one line of escaped markup under the card.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$login_url  = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
$login_url  = $login_url ?: wp_login_url();
$signup_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'register' ) : '';
// Login is one card (form beside the signup pitch) with no banner or header buttons.
$is_card    = 'login' === $view && empty( $panel );
?>
<div <?php echo b2b_ui_language_attributes(); ?> class="ee-app ee-view-auth ee-view-<?php echo esc_attr( $view ); ?>">
    <header class="ee-header">
        <div class="ee-header-in">
            <a class="ee-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="ee-mark">EE</span><span>EventExpo</span><small>B2B</small></a>
            <?php echo b2b_language_switcher(); ?>
            <?php if ( $is_card ) : ?>
            <?php elseif ( ! empty( $panel ) ) : ?>
                <a class="ee-button ee-button-outline" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html__( 'Back to home', 'eventexpo' ); ?></a>
            <?php else : ?>
            <div class="ee-actions ee-auth-switch">
                <a class="ee-button ee-button-outline" href="<?php echo esc_url( $login_url ); ?>" <?php echo 'login' === $view ? 'aria-current="page"' : ''; ?>><?php echo esc_html__( 'Log in', 'eventexpo' ); ?></a>
                <?php if ( $signup_url ) : ?>
                    <a class="ee-button" href="<?php echo esc_url( $signup_url ); ?>" <?php echo 'signup' === $view ? 'aria-current="page"' : ''; ?>><?php echo esc_html__( 'Register company', 'eventexpo' ); ?></a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </header>
    <?php if ( ! empty( $panel ) ) : ?>
    <main class="ee-main ee-auth-panel"><?php echo $panel; ?></main>
    <?php elseif ( $is_card ) : ?>
    <main class="ee-main ee-login-main">
        <div class="ee-login-card">
            <section class="ee-auth-form ee-login-form<?php echo empty( $notice ) ? '' : ' ee-has-notice'; ?>" aria-labelledby="ee-auth-heading">
                <div class="ee-login-heading">
                    <h1 id="ee-auth-heading"><?php echo esc_html( $title ); ?></h1>
                    <p class="ee-auth-intro"><?php echo esc_html( $intro ); ?></p>
                </div>
                <?php echo $form; ?>
            </section>
            <aside class="ee-auth-aside ee-login-aside"><?php echo $aside; ?></aside>
        </div>
        <?php if ( ! empty( $help ) ) : ?><p class="ee-login-help"><?php echo $help; ?></p><?php endif; ?>
    </main>
    <?php else : ?>
    <section class="ee-banner" aria-labelledby="ee-auth-heading">
        <h1 id="ee-auth-heading"><?php echo esc_html( $title ); ?></h1>
        <nav class="ee-breadcrumb" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'eventexpo' ); ?>">
            <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html__( 'Home', 'eventexpo' ); ?></a>
            <?php echo b2b_icon( 'chevron-right' ); ?>
            <span aria-current="page"><?php echo esc_html( $title ); ?></span>
        </nav>
    </section>
    <main class="ee-main">
        <div class="ee-auth-layout">
            <section class="ee-auth-form" aria-label="<?php echo esc_attr( sprintf( __( '%s form', 'eventexpo' ), $title ) ); ?>">
                <p class="ee-auth-intro"><?php echo esc_html( $intro ); ?></p>
                <?php echo $form; ?>
            </section>
            <aside class="ee-auth-aside"><?php echo $aside; ?></aside>
        </div>
    </main>
    <?php endif; ?>
    <footer class="ee-footer"><div class="ee-footer-in"><span>&copy; <?php echo esc_html( b2b_local_date( 'Y' ) ); ?> EventExpo B2B</span><nav aria-label="<?php echo esc_attr__( 'Footer', 'eventexpo' ); ?>"><?php if ( get_privacy_policy_url() ) : ?><a href="<?php echo esc_url( get_privacy_policy_url() ); ?>"><?php echo esc_html__( 'Privacy', 'eventexpo' ); ?></a><?php endif; ?><?php if ( 'login' !== $view ) : ?><a href="<?php echo esc_url( $login_url ); ?>"><?php echo esc_html__( 'Log in', 'eventexpo' ); ?></a><?php endif; ?><?php if ( $signup_url ) : ?><a href="<?php echo esc_url( $signup_url ); ?>"><?php echo esc_html__( 'Register company', 'eventexpo' ); ?></a><?php endif; ?></nav></div></footer>
</div>
