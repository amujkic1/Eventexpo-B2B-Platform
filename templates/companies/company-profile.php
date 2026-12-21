<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$location_values = array( 'country' => $country, 'city' => $city, 'address' => $address );
$industry_name = '';
if ( ! is_wp_error( $industries ) ) {
    foreach ( $industries as $industry ) {
        if ( (int) $selected_industry === (int) $industry->term_id ) { $industry_name = b2b_term_name( $industry ); }
    }
}
$place = implode( ', ', array_filter( array( $city, $country ) ) );
?>
<div class="ee-page-heading"><h1><?php echo esc_html__( 'My company', 'eventexpo' ); ?></h1></div>
<?php if ( $message ) : ?><div class="ee-notice" role="status"><?php echo esc_html( $message ); ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="ee-form ee-company-form">
    <?php wp_nonce_field( 'b2b_update_company', 'b2b_company_nonce' ); ?>

    <section class="ee-company-id" aria-label="<?php esc_attr_e( 'Company logo', 'eventexpo' ); ?>">
        <div class="ee-logo ee-logo-large" data-ee-logo-preview><?php echo has_post_thumbnail( $company_id ) ? get_the_post_thumbnail( $company_id, 'medium' ) : esc_html( b2b_initials( $company->post_title ) ); ?></div>
        <div class="ee-company-id-text">
            <p class="ee-company-id-name"><?php echo esc_html( $company->post_title ); ?></p>
            <?php if ( $industry_name || $place ) : ?><p class="ee-company-id-meta">
                <?php if ( $industry_name ) : ?><span><?php echo b2b_icon( 'building-2' ); ?><?php echo esc_html( $industry_name ); ?></span><?php endif; ?>
                <?php if ( $place ) : ?><span><?php echo b2b_icon( 'map-pin' ); ?><?php echo esc_html( $place ); ?></span><?php endif; ?>
            </p><?php endif; ?>
        </div>
        <div class="ee-company-id-upload">
            <label class="ee-button ee-button-outline" for="company_logo"><?php echo b2b_icon( 'image' ); ?><?php echo esc_html__( 'Upload logo', 'eventexpo' ); ?></label>
            <input type="file" id="company_logo" name="company_logo" accept="image/*" aria-describedby="company_logo_help" data-ee-logo-input>
            <small id="company_logo_help"><?php echo esc_html__( 'Square image, PNG or JPG', 'eventexpo' ); ?></small>
        </div>
    </section>

    <section class="ee-company-section" aria-labelledby="ee-company-info">
        <h2 id="ee-company-info"><?php echo esc_html__( 'Company information', 'eventexpo' ); ?></h2>
        <div class="ee-fields">
            <div class="ee-field<?php echo $tax_id ? '' : ' ee-field-full'; ?>"><label for="company_name"><?php echo esc_html__( 'Company name', 'eventexpo' ); ?> <span class="ee-required" aria-hidden="true">*</span></label><input type="text" id="company_name" name="company_name" value="<?php echo esc_attr( $company->post_title ); ?>" required></div>
            <?php if ( $tax_id ) : ?><div class="ee-field"><label for="tax_id"><?php echo esc_html__( 'Company ID / tax number', 'eventexpo' ); ?></label><input type="text" id="tax_id" value="<?php echo esc_attr( $tax_id ); ?>" readonly aria-describedby="tax_id_help"><p class="ee-field-help" id="tax_id_help"><?php echo esc_html__( 'Contact EventExpo to change it.', 'eventexpo' ); ?></p></div><?php endif; ?>
            <div class="ee-field"><label for="industry"><?php echo esc_html__( 'Industry', 'eventexpo' ); ?></label><select id="industry" name="industry" data-ee-select><option value=""><?php echo esc_html__( 'Select industry', 'eventexpo' ); ?></option><?php if ( ! is_wp_error( $industries ) ) : foreach ( $industries as $industry ) : ?><option value="<?php echo esc_attr( $industry->term_id ); ?>" <?php selected( $selected_industry, $industry->term_id ); ?>><?php echo esc_html( b2b_term_name( $industry ) ); ?></option><?php endforeach; endif; ?></select></div>
            <div class="ee-field"><label for="website"><?php echo esc_html__( 'Website', 'eventexpo' ); ?></label><input type="url" id="website" name="website" value="<?php echo esc_attr( $website ); ?>" placeholder="https://example.com"></div>
            <div class="ee-field ee-field-full"><label for="company_description"><?php echo esc_html__( 'Description', 'eventexpo' ); ?></label><textarea id="company_description" name="company_description" rows="5"><?php echo esc_textarea( $company->post_content ); ?></textarea></div>
            <div class="ee-field ee-field-full"><label for="products_services"><?php echo esc_html__( 'Products and services', 'eventexpo' ); ?></label><textarea id="products_services" name="products_services" rows="3"><?php echo esc_textarea( $products_services ); ?></textarea></div>
            <div class="ee-field ee-field-full"><label for="business_activities"><?php echo esc_html__( 'Business activities', 'eventexpo' ); ?></label><input type="text" id="business_activities" name="business_activities" value="<?php echo esc_attr( $business_activities ); ?>" aria-describedby="business_activities_help"><p class="ee-field-help" id="business_activities_help"><?php echo esc_html__( 'For example: furniture production, export, contract manufacturing.', 'eventexpo' ); ?></p></div>
        </div>
    </section>

    <section class="ee-company-section" aria-labelledby="ee-company-location">
        <h2 id="ee-company-location"><?php echo esc_html__( 'Location', 'eventexpo' ); ?></h2>
        <div class="ee-fields">
            <?php foreach ( array( 'country' => __( 'Country', 'eventexpo' ), 'city' => __( 'City', 'eventexpo' ), 'address' => __( 'Address', 'eventexpo' ) ) as $field => $label ) : ?>
                <div class="ee-field<?php echo 'address' === $field ? ' ee-field-full' : ''; ?>"><label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label><input type="text" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $location_values[ $field ] ); ?>" <?php if ( 'country' === $field ) : ?>list="ee-company-countries" autocomplete="country-name"<?php endif; ?>></div>
            <?php endforeach; ?>
            <?php echo b2b_country_datalist( 'ee-company-countries' ); ?>
        </div>
    </section>

    <section class="ee-company-section" aria-labelledby="ee-company-contact">
        <h2 id="ee-company-contact"><?php echo esc_html__( 'Contact', 'eventexpo' ); ?></h2>
        <div class="ee-fields">
            <div class="ee-field"><label for="email"><?php echo esc_html__( 'Company email', 'eventexpo' ); ?></label><input type="email" id="email" name="email" value="<?php echo esc_attr( $email ); ?>"></div>
            <div class="ee-field"><label for="phone"><?php echo esc_html__( 'Phone', 'eventexpo' ); ?></label><input type="tel" id="phone" name="phone" value="<?php echo esc_attr( $phone ); ?>"></div>
        </div>
    </section>

    <section class="ee-company-section" aria-labelledby="ee-company-preferences">
        <h2 id="ee-company-preferences"><?php echo esc_html__( 'Preferences', 'eventexpo' ); ?></h2>
        <div class="ee-fields">
            <div class="ee-field"><label for="company-language"><?php esc_html_e( 'Language', 'eventexpo' ); ?></label><select id="company-language" name="b2b_locale" data-ee-select><?php foreach ( b2b_languages() as $locale => $label ) : ?><option value="<?php echo esc_attr( $locale ); ?>" <?php selected( b2b_user_locale( get_current_user_id() ), $locale ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
        </div>
    </section>

    <div class="ee-company-actions"><div class="ee-company-actions-in">
        <a class="ee-company-cancel" href="<?php echo esc_url( b2b_page_url( 'b2b_my_company', 'my-company' ) ); ?>"><?php echo esc_html__( 'Cancel', 'eventexpo' ); ?></a>
        <button class="ee-button" type="submit"><?php echo b2b_icon( 'check' ); ?><?php echo esc_html__( 'Save changes', 'eventexpo' ); ?></button>
    </div></div>
</form>
