<?php
/**
 * Public landing page.
 *
 * @var array  $content       b2b_landing_content() values.
 * @var string $name          Association name (site title).
 * @var array  $contact       Non-empty contact values: address, phone, email, hours.
 * @var string $map_url       Validated Google Maps embed URL, or ''.
 * @var string $login_url
 * @var string $signup_url    '' when UM has no registration page.
 * @var string $dashboard_url Set for signed-in visitors only.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$image = static function ( $id, $size, $sizes, $class = '' ) {
    $id = b2b_landing_image_id( $id );
    return $id ? wp_get_attachment_image( $id, $size, false, array( 'class' => $class, 'sizes' => $sizes, 'loading' => 'lazy', 'decoding' => 'async' ) ) : '';
};
$hero = b2b_landing_image_id( $content['hero_image'] )
    ? wp_get_attachment_image( $content['hero_image'], 'full', false, array( 'class' => 'ee-landing-hero-image', 'sizes' => '100vw', 'fetchpriority' => 'high', 'decoding' => 'async' ) )
    : '';
$types = array_values( array_filter( $content['types'], static function ( $type ) { return '' !== trim( (string) $type['title'] ); } ) );
$sections = array( 'about' => 'About us' );
if ( $types ) { $sections['events'] = 'Events'; }
if ( $content['gallery'] ) { $sections['gallery'] = 'Gallery'; }
if ( $contact || $map_url ) { $sections['contact'] = 'Contact'; }
$contact_rows = array(
    'address' => array( 'map-pin', 'Address' ),
    'phone'   => array( 'phone', 'Phone' ),
    'email'   => array( 'mail', 'Email' ),
    'hours'   => array( 'calendar-days', 'Working hours' ),
);
$account_links = static function ( $class = '' ) use ( $dashboard_url, $login_url, $signup_url ) {
    if ( $dashboard_url ) {
        return '<div class="ee-actions ' . esc_attr( $class ) . '"><a class="ee-button" href="' . esc_url( $dashboard_url ) . '">Go to dashboard</a></div>';
    }
    $html = '<div class="ee-actions ' . esc_attr( $class ) . '"><a class="ee-button ee-button-outline" href="' . esc_url( $login_url ) . '">Log in</a>';
    if ( $signup_url ) {
        $html .= '<a class="ee-button" href="' . esc_url( $signup_url ) . '">Register company</a>';
    }
    return $html . '</div>';
};
?>
<div class="ee-app ee-view-landing">
    <a class="ee-skip-link" href="#ee-landing-main">Skip to content</a>
    <header class="ee-header">
        <div class="ee-header-in">
            <a class="ee-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="ee-mark">EE</span><span>EventExpo</span><small>B2B</small></a>
            <button class="ee-icon-button ee-menu-toggle" type="button" aria-label="Toggle navigation" aria-expanded="false" data-ee-menu><?php echo b2b_icon( 'menu' ); ?></button>
            <nav class="ee-nav" aria-label="Page sections">
                <?php foreach ( $sections as $id => $label ) : ?>
                    <a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php echo $account_links( 'ee-landing-account' ); ?>
        </div>
    </header>

    <main id="ee-landing-main" tabindex="-1">
        <section class="ee-landing-hero" aria-labelledby="ee-landing-heading">
            <?php echo $hero; ?>
            <div class="ee-landing-hero-in">
                <div class="ee-landing-hero-card">
                    <p class="ee-landing-eyebrow"><?php echo esc_html( $name ); ?></p>
                    <h1 id="ee-landing-heading"><?php echo esc_html( $content['headline'] ); ?></h1>
                    <?php if ( '' !== trim( $content['intro'] ) ) : ?>
                        <p class="ee-landing-lead"><?php echo esc_html( $content['intro'] ); ?></p>
                    <?php endif; ?>
                    <div class="ee-landing-hero-actions">
                        <?php if ( $dashboard_url ) : ?>
                            <a class="ee-landing-hero-cta" href="<?php echo esc_url( $dashboard_url ); ?>">Go to dashboard</a>
                        <?php else : ?>
                            <?php if ( $signup_url ) : ?>
                                <a class="ee-landing-hero-cta" href="<?php echo esc_url( $signup_url ); ?>">Register your company</a>
                            <?php endif; ?>
                            <a href="<?php echo esc_url( $login_url ); ?>">Already registered? Log in</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section id="about" class="ee-landing-about ee-landing-wrap" aria-labelledby="ee-landing-about-heading">
            <div class="ee-landing-media"><?php echo $image( $content['about_image'], 'large', '(max-width: 1000px) 100vw, 560px' ); ?></div>
            <div class="ee-landing-about-text">
                <p class="ee-landing-eyebrow">About us</p>
                <h2 id="ee-landing-about-heading"><?php echo esc_html( $name ); ?></h2>
                <?php foreach ( b2b_landing_lines( $content['about'] ) as $paragraph ) : ?>
                    <p><?php echo esc_html( $paragraph ); ?></p>
                <?php endforeach; ?>
                <p>Throughout the year we bring companies together at trade fairs, conferences, business forums and networking events, and help them find suppliers, customers and partners.</p>
            </div>
        </section>

        <?php if ( $types ) : ?>
            <section id="events" class="ee-landing-band" aria-labelledby="ee-landing-events-heading">
                <div class="ee-landing-wrap">
                    <div class="ee-landing-heading">
                        <h2 id="ee-landing-events-heading">Events we organise</h2>
                        <p>Registered companies see the full programme, dates and participants after logging in.</p>
                    </div>
                    <div class="ee-landing-types">
                        <?php foreach ( $types as $type ) : ?>
                            <article class="ee-landing-type">
                                <div class="ee-landing-media"><?php echo $image( $type['image'], 'medium_large', '(max-width: 600px) 100vw, 300px' ); ?></div>
                                <div class="ee-landing-type-text">
                                    <h3><?php echo esc_html( $type['title'] ); ?></h3>
                                    <?php if ( '' !== trim( (string) $type['text'] ) ) : ?><p><?php echo esc_html( $type['text'] ); ?></p><?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="ee-landing-wrap ee-landing-steps-section" aria-labelledby="ee-landing-how-heading">
            <h2 id="ee-landing-how-heading" class="ee-landing-center">How it works</h2>
            <ol class="ee-landing-steps">
                <li><span aria-hidden="true">1</span><h3>Register your company</h3><p>Fill in your company details once and confirm your email address. Your company profile is ready straight away.</p></li>
                <li><span aria-hidden="true">2</span><h3>Join our events</h3><p>See upcoming events and register with one click. Your place is confirmed immediately.</p></li>
                <li><span aria-hidden="true">3</span><h3>Arrange B2B meetings</h3><p>See who else is taking part and invite them to 30-minute meetings, in person at the event or online.</p></li>
            </ol>
        </section>

        <?php if ( $content['gallery'] ) : ?>
            <section id="gallery" class="ee-landing-gallery-section" aria-labelledby="ee-landing-gallery-heading">
                <div class="ee-landing-heading">
                    <p>From our past events</p>
                    <h2 id="ee-landing-gallery-heading">Gallery</h2>
                </div>
                <ul class="ee-landing-gallery">
                    <?php foreach ( $content['gallery'] as $id ) : ?>
                        <li>
                            <figure>
                                <?php echo $image( $id, 'medium_large', '(max-width: 600px) 100vw, 360px' ); ?>
                                <?php $caption = wp_get_attachment_caption( $id ); if ( $caption ) : ?><figcaption><?php echo esc_html( $caption ); ?></figcaption><?php endif; ?>
                            </figure>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ( ! $dashboard_url ) : ?>
            <section class="ee-landing-cta" aria-labelledby="ee-landing-cta-heading">
                <div class="ee-landing-wrap">
                    <div>
                        <h2 id="ee-landing-cta-heading">Ready to meet new business partners?</h2>
                        <p>Registration is free and takes a few minutes.</p>
                    </div>
                    <?php echo $account_links(); ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ( isset( $sections['contact'] ) ) : ?>
            <section id="contact" class="ee-landing-wrap ee-landing-contact-section" aria-labelledby="ee-landing-contact-heading">
                <div class="ee-landing-heading">
                    <h2 id="ee-landing-contact-heading">Get in touch with us</h2>
                    <p>Questions about our events or your company account? Write or call us.</p>
                </div>
                <div class="ee-landing-contact<?php echo $map_url ? '' : ' ee-landing-contact-single'; ?>">
                    <?php if ( $contact ) : ?>
                        <address>
                            <?php foreach ( $contact_rows as $key => $row ) : if ( ! isset( $contact[ $key ] ) ) { continue; } ?>
                                <div class="ee-landing-contact-row">
                                    <?php echo b2b_icon( $row[0] ); ?>
                                    <div>
                                        <h3><?php echo esc_html( $row[1] ); ?></h3>
                                        <?php if ( 'email' === $key ) : ?>
                                            <p><a href="<?php echo esc_url( 'mailto:' . antispambot( $contact['email'] ) ); ?>"><?php echo esc_html( antispambot( $contact['email'] ) ); ?></a></p>
                                        <?php elseif ( 'phone' === $key ) : ?>
                                            <p><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $contact['phone'] ) ); ?>"><?php echo esc_html( $contact['phone'] ); ?></a></p>
                                        <?php else : ?>
                                            <p><?php echo nl2br( esc_html( $contact[ $key ] ) ); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </address>
                    <?php endif; ?>
                    <?php if ( $map_url ) : ?>
                        <iframe class="ee-landing-map" src="<?php echo esc_url( $map_url ); ?>" title="Map: <?php echo esc_attr( $name ); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <footer class="ee-landing-footer">
        <div class="ee-landing-wrap ee-landing-footer-in">
            <div>
                <p class="ee-landing-footer-name">EventExpo B2B</p>
                <p><?php echo esc_html( $name ); ?><?php if ( isset( $contact['address'] ) ) : ?><br><?php echo nl2br( esc_html( $contact['address'] ) ); ?><?php endif; ?></p>
            </div>
            <nav aria-label="Footer sections">
                <span>Links</span>
                <?php foreach ( $sections as $id => $label ) : ?>
                    <a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
            <nav aria-label="Footer account">
                <span>Account</span>
                <?php if ( $dashboard_url ) : ?>
                    <a href="<?php echo esc_url( $dashboard_url ); ?>">Dashboard</a>
                <?php else : ?>
                    <a href="<?php echo esc_url( $login_url ); ?>">Log in</a>
                    <?php if ( $signup_url ) : ?><a href="<?php echo esc_url( $signup_url ); ?>">Register company</a><?php endif; ?>
                <?php endif; ?>
                <?php if ( get_privacy_policy_url() ) : ?><a href="<?php echo esc_url( get_privacy_policy_url() ); ?>">Privacy policy</a><?php endif; ?>
            </nav>
        </div>
        <div class="ee-landing-wrap ee-landing-copy">&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> EventExpo B2B. All rights reserved.</div>
    </footer>
</div>
