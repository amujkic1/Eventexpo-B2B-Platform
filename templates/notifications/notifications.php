<?php
/**
 * Notification list (PRD §7): newest first, unread ones highlighted.
 *
 * @var array  $items    Rows from b2b_get_notifications().
 * @var int    $total
 * @var int    $pages
 * @var int    $page
 * @var int    $unread
 * @var string $page_url
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="ee-page-heading">
    <div><h1><?php echo esc_html__( 'Notifications', 'eventexpo' ); ?></h1><p><?php echo esc_html( $unread ? sprintf( _n( '%s unread notification', '%s unread notifications', $unread, 'eventexpo' ), number_format_i18n( $unread ) ) : __( 'You are up to date.', 'eventexpo' ) ); ?></p></div>
    <?php if ( $unread ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="b2b_read_all_notifications">
            <?php wp_nonce_field( 'b2b_read_all_notifications', 'b2b_notifications_nonce', false ); ?>
            <button class="ee-button ee-button-outline" type="submit"><?php echo b2b_icon( 'check' ); ?><?php echo esc_html__( 'Mark all as read', 'eventexpo' ); ?></button>
        </form>
    <?php endif; ?>
</div>
<?php if ( $items ) : ?>
    <ul class="ee-notification-list">
        <?php foreach ( $items as $item ) : $read = (bool) (int) $item->is_read; ?>
            <li class="<?php echo $read ? 'is-read' : 'is-unread'; ?>">
                <a href="<?php echo esc_url( b2b_notification_open_url( $item->id ) ); ?>">
                    <?php if ( ! $read ) : ?><span class="screen-reader-text"><?php esc_html_e( 'Unread:', 'eventexpo' ); ?> </span><?php endif; ?>
                    <span class="ee-notification-message"><?php echo esc_html( $item->message ); ?></span>
                    <time datetime="<?php echo esc_attr( gmdate( 'c', strtotime( $item->created_at . ' UTC' ) ) ); ?>"><?php echo esc_html( b2b_local_date( b2b_date_format( 'j M Y, H:i' ), strtotime( $item->created_at . ' UTC' ) ) ); ?></time>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ( $pages > 1 ) : ?>
        <nav class="ee-pagination" aria-label="<?php echo esc_attr__( 'Notification pages', 'eventexpo' ); ?>">
            <?php for ( $number = 1; $number <= $pages; $number++ ) : ?>
                <?php if ( $number === $page ) : ?><span aria-current="page"><?php echo esc_html( $number ); ?></span><?php else : ?><a href="<?php echo esc_url( 1 === $number ? $page_url : add_query_arg( 'pg', $number, $page_url ) ); ?>"><?php echo esc_html( $number ); ?></a><?php endif; ?>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php else : ?>
    <div class="ee-empty"><?php echo b2b_icon( 'bell' ); ?><h2><?php echo esc_html__( 'No notifications yet', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'Registration confirmations and event updates appear here.', 'eventexpo' ); ?></p></div>
<?php endif; ?>
