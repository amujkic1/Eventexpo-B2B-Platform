<?php
/**
 * A participant's business profile, seen through a shared event (CMP-08).
 * Business fields only: no account data, tax ID, email or phone.
 *
 * @var int    $event_id
 * @var string $event_title
 * @var array  $profile  b2b_get_participant_profile().
 * @var bool   $is_own
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="ee-crumb"><a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php echo esc_html( $event_title ); ?></a><?php echo b2b_icon( 'chevron-right' ); ?><a href="<?php echo esc_url( b2b_event_participants_url( $event_id ) ); ?>"><?php echo esc_html__( 'Participants', 'eventexpo' ); ?></a></div>
<div class="ee-page-heading ee-participant-heading">
    <div class="ee-row">
        <?php if ( $profile['logo'] ) : ?><div class="ee-participant-logo"><?php echo $profile['logo']; ?></div><?php else : ?><div class="ee-participant-logo ee-participant-initials" aria-hidden="true"><?php echo esc_html( b2b_initials( $profile['name'] ) ); ?></div><?php endif; ?>
        <div>
            <h1><?php echo esc_html( $profile['name'] ); ?><?php if ( $is_own ) : ?> <span class="ee-badge"><?php echo esc_html__( 'Your company', 'eventexpo' ); ?></span><?php endif; ?></h1>
            <div class="ee-meta">
                <?php if ( $profile['industry'] ) : ?><span><?php echo b2b_icon( 'building-2' ); ?><?php echo esc_html( $profile['industry'] ); ?></span><?php endif; ?>
                <?php if ( $profile['city'] || $profile['country'] ) : ?><span><?php echo b2b_icon( 'map-pin' ); ?><?php echo esc_html( implode( ', ', array_filter( array( $profile['city'], $profile['country'] ) ) ) ); ?></span><?php endif; ?>
                <?php if ( $profile['website'] ) : ?><a href="<?php echo esc_url( $profile['website'] ); ?>" rel="noopener nofollow" target="_blank"><?php echo b2b_icon( 'globe' ); ?><?php echo esc_html( preg_replace( '#^https?://#', '', untrailingslashit( $profile['website'] ) ) ); ?><span class="screen-reader-text"> <?php echo esc_html__( '(opens in a new tab)', 'eventexpo' ); ?></span></a><?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php if ( b2b_can_request_meeting( get_current_user_id(), $event_id, $profile['id'] ) ) : ?><p><a class="ee-button" href="<?php echo esc_url( b2b_meeting_request_url( $event_id, $profile['id'] ) ); ?>"><?php esc_html_e( 'Request a meeting', 'eventexpo' ); ?></a></p><?php endif; ?>

<div class="ee-grid ee-two-column">
    <div class="ee-stack">
        <section class="ee-section"><h2><?php echo esc_html__( 'About', 'eventexpo' ); ?></h2><div class="ee-prose"><?php echo $profile['description'] ? wp_kses_post( wpautop( $profile['description'] ) ) : esc_html( __( 'No description yet.', 'eventexpo' ) ); ?></div></section>
        <?php if ( $profile['products_services'] ) : ?><section class="ee-section"><h2><?php echo esc_html__( 'Products and services', 'eventexpo' ); ?></h2><div class="ee-prose"><?php echo wp_kses_post( wpautop( esc_html( $profile['products_services'] ) ) ); ?></div></section><?php endif; ?>
    </div>
    <aside class="ee-stack">
        <?php if ( $profile['business_activities'] ) : ?><section class="ee-card"><h2><?php echo esc_html__( 'Business activities', 'eventexpo' ); ?></h2><p><?php echo esc_html( $profile['business_activities'] ); ?></p></section><?php endif; ?>
        <section class="ee-card"><h2><?php echo esc_html__( 'Participating in', 'eventexpo' ); ?></h2><p><a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>"><?php echo esc_html( $event_title ); ?></a></p></section>
    </aside>
</div>
