<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$account_name = $account->display_name ?: $account->user_login;
$login_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'login' ) : '';
$login_url = $login_url ?: wp_login_url();
$signup_url = function_exists( 'um_get_core_page' ) ? um_get_core_page( 'register' ) : '';
?>
<div <?php echo b2b_ui_language_attributes(); ?> class="ee-app ee-view-<?php echo esc_attr( sanitize_html_class( $active ?: 'public' ) ); ?>">
    <header class="ee-header">
        <div class="ee-header-in">
            <a class="ee-brand" href="<?php echo esc_url( b2b_page_url( 'b2b_events', 'events' ) ); ?>"><span class="ee-mark">EE</span><span>EventExpo</span><small>B2B</small></a>
            <?php echo b2b_language_switcher(); ?>
            <button class="ee-icon-button ee-menu-toggle" type="button" aria-label="<?php echo esc_attr__( 'Toggle navigation', 'eventexpo' ); ?>" aria-expanded="false" data-ee-menu><?php echo b2b_icon( 'menu' ); ?></button>
            <nav class="ee-nav" aria-label="EventExpo">
                <?php foreach ( $navigation as $key => $item ) : ?>
                    <a href="<?php echo esc_url( $item['url'] ); ?>" <?php echo $active === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ( is_user_logged_in() ) : ?>
                <?php if ( $notifications ) : ?>
                    <a class="ee-bell" href="<?php echo esc_url( $notifications['url'] ); ?>" <?php echo 'notifications' === $active ? 'aria-current="page"' : ''; ?> aria-label="<?php echo esc_attr( $notifications['unread'] ? sprintf( _n( 'Notifications, %s unread', 'Notifications, %s unread', $notifications['unread'], 'eventexpo' ), number_format_i18n( $notifications['unread'] ) ) : __( 'Notifications', 'eventexpo' ) ); ?>"><?php echo b2b_icon( 'bell' ); ?><?php if ( $notifications['unread'] ) : ?><span class="ee-bell-count" aria-hidden="true"><?php echo esc_html( $notifications['unread'] > 99 ? '99+' : $notifications['unread'] ); ?></span><?php endif; ?></a>
                <?php endif; ?>
                <a class="ee-user" href="<?php echo esc_url( $profile_url ); ?>" aria-label="<?php echo esc_attr__( 'My company profile', 'eventexpo' ); ?>"><span class="ee-account-name"><?php echo esc_html( $account_name ); ?></span><span class="ee-avatar"><?php echo esc_html( b2b_initials( $account_name ) ); ?></span></a>
            <?php else : ?>
                <div class="ee-actions"><a class="ee-button ee-button-outline" href="<?php echo esc_url( $login_url ); ?>"><?php echo esc_html__( 'Log in', 'eventexpo' ); ?></a><?php if ( $signup_url ) : ?><a class="ee-button" href="<?php echo esc_url( $signup_url ); ?>"><?php echo esc_html__( 'Register company', 'eventexpo' ); ?></a><?php endif; ?></div>
            <?php endif; ?>
        </div>
    </header>
    <div class="ee-main">
        <?php echo $content; ?>
    </div>
    <footer class="ee-footer"><div class="ee-footer-in"><span>&copy; <?php echo esc_html( b2b_local_date( 'Y' ) ); ?> EventExpo B2B</span><nav aria-label="<?php echo esc_attr__( 'Footer', 'eventexpo' ); ?>"><a href="<?php echo esc_url( $profile_url ); ?>"><?php echo esc_html__( 'My company', 'eventexpo' ); ?></a><?php if ( get_privacy_policy_url() ) : ?><a href="<?php echo esc_url( get_privacy_policy_url() ); ?>"><?php echo esc_html__( 'Privacy', 'eventexpo' ); ?></a><?php endif; ?><?php if ( is_user_logged_in() ) : ?><a href="<?php echo esc_url( wp_logout_url( $login_url ) ); ?>"><?php echo esc_html__( 'Log out', 'eventexpo' ); ?></a><?php endif; ?></nav></div></footer>
</div>
