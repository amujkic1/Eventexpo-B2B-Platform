<?php
/** [b2b_my_registrations]: the company's event registrations (REG-06), with cancellation (REG-07). */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b2b_my_registrations_page() {
    $user_id = get_current_user_id();
    $company_id = b2b_get_user_company_id( $user_id );
    if ( ! $company_id || ! b2b_user_is_company( $user_id ) ) {
        return b2b_render_app( 'shared/message', array( 'message' => __( 'Event registrations are available to registered companies.', 'eventexpo' ) ) );
    }
    $items = array_map( static function ( $item ) use ( $user_id ) {
        return array_merge( $item, array( 'event' => b2b_event_summary( $item['event_id'], $user_id ) ) );
    }, b2b_get_company_registrations( $company_id ) );
    return b2b_render_app( 'registrations/my-registrations', array(
        'upcoming' => array_values( array_filter( $items, static function ( $item ) { return $item['upcoming']; } ) ),
        'past'     => array_values( array_filter( $items, static function ( $item ) { return ! $item['upcoming']; } ) ),
        'notice'   => b2b_registration_result_notice(),
        'page_url' => remove_query_arg( 'b2b_registration' ),
        'events_url' => b2b_page_url( 'b2b_events', 'events' ),
    ), 'registrations' );
}
add_shortcode( 'b2b_my_registrations', 'b2b_my_registrations_page' );
