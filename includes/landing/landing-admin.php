<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* EventExpo → Landing page: administrators edit the landing page content. */

function b2b_landing_admin_menu() {
    $hook = add_submenu_page( 'b2b-overview', 'Landing page', 'Landing page', 'manage_options', 'b2b-landing', 'b2b_landing_settings_page' );
    add_action( 'admin_enqueue_scripts', static function ( $current ) use ( $hook ) {
        if ( $current !== $hook ) {
            return;
        }
        wp_enqueue_media();
        $file = dirname( __DIR__, 2 ) . '/assets/js/landing-admin.js';
        wp_enqueue_script( 'eventexpo-landing-admin', b2b_asset_url( 'js/landing-admin.js' ), array( 'jquery' ), filemtime( $file ), true );
    } );
}
add_action( 'admin_menu', 'b2b_landing_admin_menu' );

function b2b_register_landing_setting() {
    register_setting( 'b2b_landing', B2B_LANDING_OPTION, array(
        'type'              => 'array',
        'sanitize_callback' => 'b2b_sanitize_landing_content',
        'show_in_rest'      => false,
        'default'           => array(),
    ) );
}
add_action( 'admin_init', 'b2b_register_landing_setting' );

function b2b_landing_image_ids( $value ) {
    $ids = is_array( $value ) ? $value : explode( ',', (string) $value );
    return array_values( array_unique( array_filter( array_map( 'b2b_landing_image_id', $ids ) ) ) );
}

function b2b_sanitize_landing_content( $input ) {
    $input = is_array( $input ) ? $input : array();
    $text = static function ( $key, $max = 200 ) use ( $input ) {
        return mb_substr( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ), 0, $max );
    };
    $area = static function ( $key ) use ( $input ) {
        return mb_substr( sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) ), 0, 2000 );
    };
    $email = sanitize_email( (string) ( $input['email'] ?? '' ) );
    $map = trim( (string) ( $input['map_url'] ?? '' ) );
    if ( preg_match( '/<iframe[^>]+src=["\']([^"\']+)/i', $map, $match ) ) {
        $map = html_entity_decode( $match[1] ); // The whole embed code was pasted.
    }
    $map = esc_url_raw( $map, array( 'https' ) );
    if ( '' !== $map && '' === b2b_landing_map_url( $map ) ) {
        add_settings_error( B2B_LANDING_OPTION, 'map_url', 'The map link was not saved. Use the embed link from Google Maps (Share → Embed a map), starting with https://www.google.com/maps/embed.' );
        $map = '';
    }
    if ( '' !== trim( (string) ( $input['email'] ?? '' ) ) && ! is_email( $email ) ) {
        add_settings_error( B2B_LANDING_OPTION, 'email', 'The email address was not saved because it is not valid.' );
        $email = '';
    }
    $types = array();
    for ( $i = 0; $i < B2B_LANDING_TYPE_COUNT; $i++ ) {
        $type = isset( $input['types'][ $i ] ) && is_array( $input['types'][ $i ] ) ? $input['types'][ $i ] : array();
        $types[] = array(
            'title' => mb_substr( sanitize_text_field( (string) ( $type['title'] ?? '' ) ), 0, 80 ),
            'text'  => mb_substr( sanitize_text_field( (string) ( $type['text'] ?? '' ) ), 0, 240 ),
            'image' => b2b_landing_image_id( $type['image'] ?? 0 ),
        );
    }
    return array(
        'headline'    => $text( 'headline', 120 ),
        'intro'       => $area( 'intro' ),
        'hero_image'  => b2b_landing_image_id( $input['hero_image'] ?? 0 ),
        'about'       => $area( 'about' ),
        'about_image' => b2b_landing_image_id( $input['about_image'] ?? 0 ),
        'types'       => $types,
        'gallery'     => array_slice( b2b_landing_image_ids( $input['gallery'] ?? '' ), 0, 24 ),
        'address'     => $area( 'address' ),
        'phone'       => $text( 'phone', 40 ),
        'email'       => $email,
        'hours'       => $text( 'hours', 120 ),
        'map_url'     => $map,
    );
}

/** A media-library picker: hidden ID input, previews and choose/remove buttons. */
function b2b_landing_image_field( $name, $ids, $multiple = false ) {
    $ids = array_filter( array_map( 'b2b_landing_image_id', (array) $ids ) );
    $previews = '';
    foreach ( $ids as $id ) {
        $previews .= wp_get_attachment_image( $id, 'thumbnail', false, array( 'style' => 'width:80px;height:80px;object-fit:cover;border-radius:4px' ) );
    }
    printf(
        '<div class="b2b-landing-media" data-multiple="%1$s"><input type="hidden" name="%2$s" value="%3$s"><div class="b2b-landing-previews" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:8px">%4$s</div><button type="button" class="button b2b-landing-choose">%5$s</button> <button type="button" class="button-link b2b-landing-remove"%6$s>Remove</button></div>',
        $multiple ? '1' : '0',
        esc_attr( $name ),
        esc_attr( implode( ',', $ids ) ),
        $previews,
        $multiple ? 'Choose photos' : 'Choose photo',
        $ids ? '' : ' hidden'
    );
}

function b2b_landing_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $c = b2b_landing_content();
    $o = B2B_LANDING_OPTION;
    $text = static function ( $key, $label, $help = '' ) use ( $c, $o ) {
        printf( '<tr><th scope="row"><label for="b2b-%1$s">%2$s</label></th><td><input class="regular-text" id="b2b-%1$s" name="%3$s[%1$s]" value="%4$s">%5$s</td></tr>',
            esc_attr( $key ), esc_html( $label ), esc_attr( $o ), esc_attr( $c[ $key ] ), $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' );
    };
    $area = static function ( $key, $label, $help = '' ) use ( $c, $o ) {
        printf( '<tr><th scope="row"><label for="b2b-%1$s">%2$s</label></th><td><textarea class="large-text" rows="4" id="b2b-%1$s" name="%3$s[%1$s]">%4$s</textarea>%5$s</td></tr>',
            esc_attr( $key ), esc_html( $label ), esc_attr( $o ), esc_textarea( $c[ $key ] ), $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' );
    };
    $front = (int) get_option( 'page_on_front' );
    $is_front = 'page' === get_option( 'show_on_front' ) && $front && has_shortcode( (string) get_post_field( 'post_content', $front ), 'b2b_landing' );
    ?>
    <div class="wrap">
        <h1>Landing page</h1>
        <p>The public home page of the site. The association name is the site title (<a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">Settings → General</a>). Sections without content are not shown; events are never listed publicly.</p>
        <?php if ( ! $is_front ) : ?>
            <div class="notice notice-warning inline"><p>The landing page is not the site's front page. Choose the page with <code>[b2b_landing]</code> under <a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">Settings → Reading</a>.</p></div>
        <?php endif; ?>
        <form method="post" action="options.php">
            <?php settings_fields( 'b2b_landing' ); ?>
            <h2>Hero</h2>
            <table class="form-table" role="presentation">
                <?php $text( 'headline', 'Headline' ); ?>
                <?php $area( 'intro', 'Introduction' ); ?>
                <tr><th scope="row">Background photo</th><td><?php b2b_landing_image_field( $o . '[hero_image]', $c['hero_image'] ); ?></td></tr>
            </table>
            <h2>About us</h2>
            <table class="form-table" role="presentation">
                <?php $area( 'about', 'About the association', 'One paragraph per line: when it was founded, who its members are, which region it serves.' ); ?>
                <tr><th scope="row">Photo</th><td><?php b2b_landing_image_field( $o . '[about_image]', $c['about_image'] ); ?></td></tr>
            </table>
            <h2>Event types</h2>
            <p>Leave a title empty to hide that card.</p>
            <table class="form-table" role="presentation">
                <?php foreach ( $c['types'] as $i => $type ) : ?>
                    <tr>
                        <th scope="row">Type <?php echo (int) $i + 1; ?></th>
                        <td>
                            <p><label>Title<br><input class="regular-text" name="<?php echo esc_attr( $o ); ?>[types][<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr( $type['title'] ); ?>"></label></p>
                            <p><label>Description<br><input class="large-text" name="<?php echo esc_attr( $o ); ?>[types][<?php echo (int) $i; ?>][text]" value="<?php echo esc_attr( $type['text'] ); ?>"></label></p>
                            <?php b2b_landing_image_field( $o . '[types][' . $i . '][image]', $type['image'] ); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
            <h2>Gallery</h2>
            <p>Photos from past events, up to 24. The photo caption from the media library is shown under each photo.</p>
            <?php b2b_landing_image_field( $o . '[gallery]', $c['gallery'], true ); ?>
            <h2>Contact</h2>
            <table class="form-table" role="presentation">
                <?php $area( 'address', 'Address' ); ?>
                <?php $text( 'phone', 'Phone' ); ?>
                <?php $text( 'email', 'Email' ); ?>
                <?php $text( 'hours', 'Working hours', 'For example: Monday–Friday, 9:00–17:00' ); ?>
                <?php $text( 'map_url', 'Map embed link', 'Optional. In Google Maps choose Share → Embed a map and paste the link from the src="…" part.' ); ?>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
