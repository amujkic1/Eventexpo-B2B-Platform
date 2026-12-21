<?php
/**
 * Participant list on the event's Participants page (REG-08, REG-09): companies with an active
 * registration, searchable by name and filterable by industry, 20 per page.
 *
 * @var int   $event_id
 * @var array $participants posts, total, pages, search, industry, page, industries, own, base_url.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$p = $participants;
$filtered = '' !== $p['search'] || $p['industry'];
$page_link = static function ( $page ) use ( $p ) {
    return add_query_arg( array_filter( array( 'participant_search' => $p['search'], 'participant_industry' => $p['industry'] ?: null, 'participant_page' => $page > 1 ? $page : null ) ), $p['base_url'] ) . '#ee-participants';
};
?>
<section class="ee-participants" id="ee-participants" aria-label="<?php echo esc_attr__( 'Participant list', 'eventexpo' ); ?>">
    <form method="get" action="<?php echo esc_url( $p['base_url'] . '#ee-participants' ); ?>" class="ee-event-filters ee-plist-filters" role="search" aria-label="<?php echo esc_attr__( 'Filter participants', 'eventexpo' ); ?>">
        <label class="ee-plist-search"><span><?php echo esc_html__( 'Company name', 'eventexpo' ); ?></span>
            <span class="ee-plist-search-field"><?php echo b2b_icon( 'search' ); ?><input type="search" name="participant_search" value="<?php echo esc_attr( $p['search'] ); ?>" placeholder="<?php echo esc_attr__( 'Search companies', 'eventexpo' ); ?>"></span>
        </label>
        <label class="ee-plist-industry"><span><?php echo esc_html__( 'Industry', 'eventexpo' ); ?></span>
            <select name="participant_industry" data-ee-select>
                <option value=""><?php echo esc_html__( 'All industries', 'eventexpo' ); ?></option>
                <?php foreach ( is_array( $p['industries'] ) ? $p['industries'] : array() as $term ) : ?>
                    <option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $p['industry'], $term->term_id ); ?>><?php echo esc_html( wp_specialchars_decode( b2b_term_name( $term ) ) ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="ee-actions">
            <button class="ee-button" type="submit"><?php echo esc_html__( 'Search', 'eventexpo' ); ?></button>
            <?php if ( $filtered ) : ?><a class="ee-elist-clear" href="<?php echo esc_url( $p['base_url'] . '#ee-participants' ); ?>"><?php echo esc_html__( 'Clear', 'eventexpo' ); ?></a><?php endif; ?>
        </div>
    </form>
    <p class="ee-result-count" role="status"><?php echo wp_kses( sprintf( _n( '<strong>%s</strong> company', '<strong>%s</strong> companies', $p['total'], 'eventexpo' ), number_format_i18n( $p['total'] ) ), array( 'strong' => array() ) ); ?></p>
    <?php if ( $p['posts'] ) : ?>
        <ul class="ee-plist">
            <?php foreach ( $p['posts'] as $company ) :
                $is_own      = (int) $company->ID === (int) $p['own'];
                $profile_url = add_query_arg( 'participant', $company->ID, $p['base_url'] );
                $industries  = wp_get_post_terms( $company->ID, 'industry' );
                $industry    = is_wp_error( $industries ) ? '' : implode( ', ', array_map( 'b2b_term_name', $industries ) );
                $place       = implode( ', ', array_filter( array( get_post_meta( $company->ID, 'city', true ), get_post_meta( $company->ID, 'country', true ) ) ) );
                $summary     = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $company->post_content ) ), 40 );
                $logo        = get_the_post_thumbnail( $company->ID, 'thumbnail', array( 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async' ) ); ?>
                <li>
                    <article class="ee-plist-card<?php echo $is_own ? ' is-own' : ''; ?>">
                        <div class="ee-plist-head">
                            <?php if ( $logo ) : ?><span class="ee-plist-logo" aria-hidden="true"><?php echo $logo; ?></span><?php else : ?><span class="ee-plist-logo is-initials" aria-hidden="true"><?php echo esc_html( b2b_initials( $company->post_title ) ); ?></span><?php endif; ?>
                            <div class="ee-plist-title">
                                <h2><a href="<?php echo esc_url( $profile_url ); ?>"><?php echo esc_html( $company->post_title ); ?></a><?php if ( $is_own ) : ?> <span class="ee-plist-own"><?php echo esc_html__( 'Your company', 'eventexpo' ); ?></span><?php endif; ?></h2>
                                <?php if ( $industry || $place ) : ?>
                                    <p class="ee-meta ee-plist-meta">
                                        <?php if ( $industry ) : ?><span><?php echo b2b_icon( 'building-2' ); ?><?php echo esc_html( $industry ); ?></span><?php endif; ?>
                                        <?php if ( $place ) : ?><span><?php echo b2b_icon( 'map-pin' ); ?><?php echo esc_html( $place ); ?></span><?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ( $summary ) : ?><p class="ee-plist-summary"><?php echo esc_html( $summary ); ?></p><?php endif; ?>
                        <div class="ee-plist-actions">
                            <a class="ee-plist-profile" href="<?php echo esc_url( $profile_url ); ?>"><?php echo esc_html( $is_own ? __( 'View your profile', 'eventexpo' ) : __( 'View profile', 'eventexpo' ) ); ?><?php echo b2b_icon( 'arrow-right' ); ?><span class="screen-reader-text"><?php echo esc_html( ': ' . $company->post_title ); ?></span></a>
                            <?php if ( b2b_can_request_meeting( get_current_user_id(), $event_id, $company->ID ) ) : ?>
                                <a class="ee-button ee-button-outline ee-plist-request" href="<?php echo esc_url( b2b_meeting_request_url( $event_id, $company->ID ) ); ?>"><?php echo b2b_icon( 'calendar-days' ); ?><?php esc_html_e( 'Request a meeting', 'eventexpo' ); ?><span class="screen-reader-text"><?php echo esc_html( ': ' . $company->post_title ); ?></span></a>
                            <?php endif; ?>
                        </div>
                    </article>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ( $p['pages'] > 1 ) : ?>
            <nav class="ee-pagination ee-plist-pages" aria-label="<?php echo esc_attr__( 'Participant pages', 'eventexpo' ); ?>">
                <?php for ( $page = 1; $page <= $p['pages']; $page++ ) : ?>
                    <?php if ( $page === $p['page'] ) : ?><span aria-current="page"><?php echo esc_html( $page ); ?></span><?php else : ?><a href="<?php echo esc_url( $page_link( $page ) ); ?>"><?php echo esc_html( $page ); ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ( $p['page'] < $p['pages'] ) : ?><a class="ee-plist-next" href="<?php echo esc_url( $page_link( $p['page'] + 1 ) ); ?>"><?php echo esc_html__( 'Next', 'eventexpo' ); ?><?php echo b2b_icon( 'chevron-right' ); ?></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php else : ?>
        <p class="ee-plist-empty"><?php echo esc_html( $filtered ? __( 'No participants match these filters.', 'eventexpo' ) : __( 'No companies have registered yet.', 'eventexpo' ) ); ?></p>
    <?php endif; ?>
</section>
