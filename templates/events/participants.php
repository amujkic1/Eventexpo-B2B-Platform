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
    <form method="get" action="<?php echo esc_url( $p['base_url'] . '#ee-participants' ); ?>" class="ee-event-filters" aria-label="<?php echo esc_attr__( 'Filter participants', 'eventexpo' ); ?>">
        <label><span><?php echo esc_html__( 'Company name', 'eventexpo' ); ?></span><input type="search" name="participant_search" value="<?php echo esc_attr( $p['search'] ); ?>"></label>
        <label><span><?php echo esc_html__( 'Industry', 'eventexpo' ); ?></span>
            <select name="participant_industry">
                <option value=""><?php echo esc_html__( 'All industries', 'eventexpo' ); ?></option>
                <?php foreach ( is_array( $p['industries'] ) ? $p['industries'] : array() as $term ) : ?>
                    <option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $p['industry'], $term->term_id ); ?>><?php echo esc_html( wp_specialchars_decode( b2b_term_name( $term ) ) ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="ee-actions">
            <button class="ee-button" type="submit"><?php echo esc_html__( 'Search', 'eventexpo' ); ?></button>
            <?php if ( $filtered ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( $p['base_url'] . '#ee-participants' ); ?>"><?php echo esc_html__( 'Clear', 'eventexpo' ); ?></a><?php endif; ?>
        </div>
    </form>
    <p class="ee-result-count" role="status"><?php echo esc_html( sprintf( _n( '%s company', '%s companies', $p['total'], 'eventexpo' ), number_format_i18n( $p['total'] ) ) ); ?></p>
    <?php if ( $p['posts'] ) : ?>
        <ul class="ee-participant-list">
            <?php foreach ( $p['posts'] as $company ) :
                $industries = wp_get_post_terms( $company->ID, 'industry' );
                $place = implode( ', ', array_filter( array( get_post_meta( $company->ID, 'city', true ), get_post_meta( $company->ID, 'country', true ) ) ) ); ?>
                <li>
                    <a href="<?php echo esc_url( add_query_arg( 'participant', $company->ID, $p['base_url'] ) ); ?>"><?php echo esc_html( $company->post_title ); ?></a>
                    <?php if ( (int) $company->ID === (int) $p['own'] ) : ?><span class="ee-badge"><?php echo esc_html__( 'Your company', 'eventexpo' ); ?></span><?php endif; ?>
                    <span class="ee-meta"><?php echo esc_html( implode( ' · ', array_filter( array( is_wp_error( $industries ) ? '' : implode( ', ', array_map( 'b2b_term_name', $industries ) ), $place ) ) ) ); ?></span>
                    <?php if ( b2b_can_request_meeting( get_current_user_id(), $event_id, $company->ID ) ) : ?><a class="ee-button ee-button-outline" href="<?php echo esc_url( b2b_meeting_request_url( $event_id, $company->ID ) ); ?>"><?php esc_html_e( 'Request a meeting', 'eventexpo' ); ?></a><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ( $p['pages'] > 1 ) : ?>
            <nav class="ee-pagination" aria-label="<?php echo esc_attr__( 'Participant pages', 'eventexpo' ); ?>">
                <?php for ( $page = 1; $page <= $p['pages']; $page++ ) : ?>
                    <?php if ( $page === $p['page'] ) : ?><span aria-current="page"><?php echo esc_html( $page ); ?></span><?php else : ?><a href="<?php echo esc_url( $page_link( $page ) ); ?>"><?php echo esc_html( $page ); ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php else : ?>
        <p><?php echo esc_html( $filtered ? __( 'No participants match these filters.', 'eventexpo' ) : __( 'No companies have registered yet.', 'eventexpo' ) ); ?></p>
    <?php endif; ?>
</section>
