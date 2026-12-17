<?php
/** Local localization integration tests; mail is captured and all fixtures are removed. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local tests only.' ); }
$check = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } WP_CLI::log( 'PASS: ' . $label ); };
$users = array(); $companies = array(); $event = 0; $term = 0; $mail = array();
$original_get = $_GET; $original_user = get_current_user_id(); $landing = get_option( B2B_LANDING_OPTION ); $cookie = $_COOKIE['b2b_language'] ?? null;
$capture = static function ( $result, $atts ) use ( &$mail ) { $mail[] = $atts; return true; };
add_filter( 'pre_wp_mail', $capture, 10, 2 );
global $wpdb;
try {
    $check( in_array( 'bs_BA', get_available_languages(), true ), 'Bosnian core language is installed' );
    $check( b2b_with_locale( 'bs_BA', static function () { return __( 'Events', 'eventexpo' ); } ) === 'Događaji', 'the Bosnian catalog loads' );
    $check( b2b_with_locale( 'en_US', static function () { return __( 'Events', 'eventexpo' ); } ) === 'Events', 'English uses the source catalog' );
    $before = determine_locale();
    try { b2b_with_locale( 'bs_BA', static function () { throw new RuntimeException( 'expected' ); } ); } catch ( RuntimeException $error ) {}
    $check( $before === determine_locale() && ! is_locale_switched(), 'locale is restored when construction throws' );
    $check( b2b_with_locale( 'bs_BA', static function () {
        return sprintf( _n( '%s place left', '%s places left', 1, 'eventexpo' ), 1 ) === 'Još 1 slobodno mjesto'
            && sprintf( _n( '%s place left', '%s places left', 2, 'eventexpo' ), 2 ) === 'Još 2 slobodna mjesta'
            && sprintf( _n( '%s place left', '%s places left', 5, 'eventexpo' ), 5 ) === 'Još 5 slobodnih mjesta'
            && sprintf( _n( '%s place left', '%s places left', 11, 'eventexpo' ), 11 ) === 'Još 11 slobodnih mjesta'
            && sprintf( _n( '%s place left', '%s places left', 22, 'eventexpo' ), 22 ) === 'Još 22 slobodna mjesta';
    } ), 'Bosnian plural forms handle 1, 2, 5, 11 and 22' );
    $check( b2b_with_locale( 'bs_BA', static function () {
        return b2b_local_date( 'j M Y', strtotime( '2027-01-15 UTC' ) ) === '15. januar 2027.' && number_format_i18n( 1234.5, 1 ) === '1.234,5';
    } ), 'Bosnian dates and decimal separators are localized' );
    $check( b2b_with_locale( 'en_US', static function () { return b2b_local_date( 'j M Y', strtotime( '2027-01-15 UTC' ) ) === '15 January 2027'; } ), 'English dates use full month names' );

    foreach ( array( 'en_US', 'bs_BA' ) as $locale ) {
        $_COOKIE['b2b_language'] = $locale;
        $tag = wp_generate_uuid4();
        $id = wp_insert_user( array( 'user_login' => 'language-' . $tag, 'user_email' => 'language-' . $tag . '@example.test', 'user_pass' => wp_generate_password(), 'role' => B2B_COMPANY_ROLE ) );
        $users[ $locale ] = $id;
        $check( get_user_meta( $id, 'locale', true ) === $locale, 'signup inherits the visitor language: ' . $locale );
        update_user_meta( $id, 'company_name', 'Language company ' . $locale );
        $companies[ $locale ] = b2b_create_company_after_registration( $id );
    }
    $_COOKIE['b2b_language'] = array( 'invalid' );
    $check( 'bs_BA' === b2b_visitor_locale(), 'malformed language cookies fall back to Bosnian' );
    $day = ( new DateTimeImmutable( '+30 days', wp_timezone() ) )->format( 'Y-m-d' );
    $event = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Untranslated authored event', 'post_content' => 'Authored description' ) );
    b2b_save_event_details_meta( $event, array( 'short_description' => 'Fixture', 'start_date' => $day, 'start_time' => '09:00', 'end_date' => $day, 'end_time' => '18:00', 'deadline_date' => $day, 'deadline_time' => '08:00', 'format' => 'online', 'location' => '', 'city' => '', 'country' => '', 'max_companies' => '', 'meetings_in_person' => false, 'meetings_online' => true ) );
    foreach ( $users as $locale => $user ) {
        wp_set_current_user( $users[ 'bs_BA' === $locale ? 'en_US' : 'bs_BA' ] );
        $mail = array();
        $registration = b2b_register_company_for_event( $user, $event );
        $check( is_int( $registration ), 'fixture company registers: ' . $locale );
        $expected = 'en_US' === $locale ? 'Registration confirmed' : 'Prijava je potvrđena';
        $check( count( $mail ) === 1 && str_contains( $mail[0]['subject'], $expected ), 'registration email follows the recipient, opposite to the actor: ' . $locale );
    }
    $mail = array();
    b2b_with_locale( 'bs_BA', static function () use ( $event ) { b2b_notify_event_changed( $event, array( 'deadline', 'start' ) ); } );
    $check( count( $mail ) === 2 && str_contains( $mail[0]['subject'], 'Event changed' ) && str_contains( $mail[0]['message'], 'registration deadline' ) && str_contains( $mail[1]['subject'], 'Događaj je promijenjen' ) && str_contains( $mail[1]['message'], 'rok za prijavu' ), 'event changes translate labels independently for each recipient' );
    $mail = array();
    $start = b2b_parse_meeting_local( $day, '10:00' )->getTimestamp();
    $meeting = b2b_send_meeting_invitation( $users['bs_BA'], $event, $companies['en_US'], 'online', $start );
    $check( is_int( $meeting ) && str_contains( $mail[0]['subject'], 'New B2B invitation' ), 'Bosnian sender produces an English invitation for an English recipient' );
    $mail = array();
    b2b_act_on_meeting( $users['en_US'], $meeting, 'accept' );
    $check( str_contains( $mail[0]['subject'], 'Poziv je prihvaćen' ), 'English recipient produces a Bosnian acceptance for the sender' );
    $mail = array();
    b2b_notify_meeting( b2b_get_meeting( $meeting ), 'reminder' );
    $check( count( $mail ) === 2 && str_contains( $mail[0]['subject'], 'Predstojeći sastanak' ) && str_contains( $mail[1]['subject'], 'Upcoming meeting' ), 'meeting reminders follow each recipient language' );
    foreach ( $users as $locale => $user ) {
        foreach ( array( 'resetpw_email' => array( 'Reset your password', 'Obnovite lozinku' ), 'checkmail_email' => array( 'Activate your company account', 'Aktivirajte račun kompanije' ), 'welcome_email' => array( 'Welcome to EventExpo', 'Dobro došli na EventExpo' ) ) as $template => $subjects ) {
            $enabled = UM()->options()->get( $template . '_on' );
            UM()->options()->update( $template . '_on', true );
            try {
                $mail = array();
                UM()->mail()->send( get_userdata( $user )->user_email, $template, array( 'fetch_user_id' => $user, 'password_reset_link' => 'https://example.test/reset' ) );
                $expected = $subjects[ 'en_US' === $locale ? 0 : 1 ];
                $check( count( $mail ) === 1 && str_contains( $mail[0]['subject'], $expected ) && ! is_locale_switched(), 'Ultimate Member ' . $template . ' uses recipient language and restores locale: ' . $locale );
            } finally { UM()->options()->update( $template . '_on', $enabled ); }
        }
    }
    $term = (int) wp_insert_term( 'Stable industry ' . wp_generate_uuid4(), 'industry' )['term_id'];
    update_term_meta( $term, 'b2b_name_bs', 'Drvo' ); update_term_meta( $term, 'b2b_name_en', 'Wood' );
    $check( b2b_with_locale( 'bs_BA', static function () use ( $term ) { return b2b_term_name( get_term( $term ) ); } ) === 'Drvo' && b2b_with_locale( 'en_US', static function () use ( $term ) { return b2b_term_name( get_term( $term ) ); } ) === 'Wood', 'industry display names follow locale without changing the stable name' );
    wp_set_object_terms( $companies['en_US'], array( $term ), 'industry' );
    $check( b2b_with_locale( 'bs_BA', static function () use ( $event, $companies, $term ) {
        $rows = b2b_get_event_registration_rows( $event );
        $export = array_values( array_filter( $rows, static function ( $row ) use ( $companies ) { return (int) $row['company_id'] === $companies['en_US']; } ) );
        $participants = array( 'posts' => array( get_post( $companies['en_US'] ) ), 'total' => 1, 'pages' => 1, 'search' => '', 'industry' => 0, 'page' => 1, 'industries' => array( get_term( $term ) ), 'own' => $companies['en_US'], 'base_url' => get_permalink( $event ) );
        $html = b2b_render_template( 'events/participants', array( 'event_id' => $event, 'participants' => $participants ) );
        return $export[0]['industry'] === 'Drvo' && str_contains( $html, 'Drvo' ) && ! str_contains( $html, 'Stable industry' );
    } ), 'participant rows and registration exports show translated industry names' );
    $check( b2b_with_locale( 'bs_BA', static function () use ( $companies ) {
        $html = b2b_render_template( 'meetings/calendar', array( 'base' => b2b_my_meetings_url(), 'week' => new DateTimeImmutable( '2027-01-11', b2b_meeting_timezone() ), 'items' => array(), 'company' => $companies['en_US'] ) );
        return str_contains( $html, '11. januar 2027.' ) && ! str_contains( $html, 'Jan 2027' );
    } ), 'meeting calendar week headings use Bosnian dates' );
    $input = b2b_sanitize_landing_content( array( 'headline' => 'Bosanski naslov', 'headline_en' => 'English headline', 'intro' => 'Bosanski uvod', 'intro_en' => 'English intro', 'types' => array( array( 'title' => 'Sajam', 'title_en' => 'Fair' ) ) ) );
    update_option( B2B_LANDING_OPTION, $input );
    $check( b2b_with_locale( 'bs_BA', static function () { return b2b_landing_content()['headline']; } ) === 'Bosanski naslov' && b2b_with_locale( 'en_US', static function () { return b2b_landing_content()['headline']; } ) === 'English headline', 'landing text follows the chosen language' );
    $check( b2b_with_locale( 'en_US', static function () { return b2b_landing_content()['types'][0]['title']; } ) === 'Fair', 'landing event cards have English fields' );
    unset( $input['headline_en'] ); update_option( B2B_LANDING_OPTION, $input );
    $check( b2b_with_locale( 'en_US', static function () { return b2b_landing_content()['headline']; } ) === 'Bosanski naslov', 'legacy landing content survives without English fields' );
    $check( get_the_title( $event ) === 'Untranslated authored event', 'admin-authored event content is preserved' );
    delete_option( B2B_LANDING_OPTION );
    $check( b2b_with_locale( 'en_US', static function () { return b2b_landing_content( false )['headline']; } ) === 'Mjesto gdje kompanije pronalaze prave partnere', 'English administrators edit Bosnian main-field defaults' );
    wp_set_current_user( get_user_by( 'login', 'localadmin' )->ID );
    foreach ( array( 'bs_BA' => array( 'Prijavljene kompanije', 'Ranije prijave', 'Obrazac za prijavu', 'B2B sastanci' ), 'en_US' => array( 'Registered companies', 'Historical registrations', 'Registration form', 'B2B meetings' ) ) as $locale => $labels ) {
        $check( b2b_with_locale( $locale, static function () use ( $event, $labels ) {
            foreach ( array( 'companies', 'historical', 'fields', 'meetings' ) as $section ) {
                parse_str( wp_parse_url( b2b_get_admin_event_url( $event, $section ), PHP_URL_QUERY ), $_GET );
                ob_start(); b2b_admin_event_page(); $html = ob_get_clean();
                foreach ( $labels as $label ) { if ( ! str_contains( $html, $label ) ) { return false; } }
                if ( ! str_contains( $html, 'Untranslated authored event' ) ) { return false; }
            }
            return true;
        } ), 'WP Admin event tabs and authored content render in ' . $locale );
    }
} finally {
    $_GET = $original_get;
    remove_filter( 'pre_wp_mail', $capture, 10 );
    if ( $event ) {
        $wpdb->delete( b2b_meeting_table(), array( 'event_id' => $event ) );
        $wpdb->delete( b2b_company_registration_table(), array( 'event_id' => $event ) );
        delete_post_meta( $event, 'b2b_cancelled_at' ); wp_delete_post( $event, true );
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $users as $user ) { wp_delete_user( $user ); }
    foreach ( $companies as $company ) { if ( is_int( $company ) ) { wp_delete_post( $company, true ); } }
    if ( $term ) { wp_delete_term( $term, 'industry' ); }
    false === $landing ? delete_option( B2B_LANDING_OPTION ) : update_option( B2B_LANDING_OPTION, $landing );
    if ( null === $cookie ) { unset( $_COOKIE['b2b_language'] ); } else { $_COOKIE['b2b_language'] = $cookie; }
    wp_set_current_user( $original_user );
}
