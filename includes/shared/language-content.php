<?php
/** Bilingual names do not change taxonomy identities or existing signup values. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function b2b_term_name( $term ) {
    $locale = 'en_US' === determine_locale() ? 'en' : 'bs';
    $translated = get_term_meta( $term->term_id, 'b2b_name_' . $locale, true );
    return wp_specialchars_decode( '' !== $translated ? $translated : $term->name, ENT_QUOTES );
}
function b2b_term_language_fields( $term = null ) {
    foreach ( array( 'bs' => 'Bosanski', 'en' => 'English' ) as $code => $label ) {
        $id = $term instanceof WP_Term ? $term->term_id : 0;
        $value = $id ? get_term_meta( $id, 'b2b_name_' . $code, true ) : '';
        $field = '<label for="b2b_name_' . esc_attr( $code ) . '">' . esc_html( $label ) . '</label>';
        $input = '<input type="text" id="b2b_name_' . esc_attr( $code ) . '" name="b2b_name_' . esc_attr( $code ) . '" value="' . esc_attr( $value ) . '">';
        echo $id ? '<tr class="form-field"><th>' . $field . '</th><td>' . $input . '</td></tr>' : '<div class="form-field">' . $field . $input . '</div>';
    }
    wp_nonce_field( 'b2b_term_languages', 'b2b_term_languages_nonce' );
}
function b2b_save_term_languages( $id ) {
    $nonce = $_POST['b2b_term_languages_nonce'] ?? '';
    if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'b2b_term_languages' ) || ! current_user_can( 'manage_options' ) ) { return; }
    foreach ( array( 'bs', 'en' ) as $code ) {
        $value = $_POST[ 'b2b_name_' . $code ] ?? '';
        if ( is_string( $value ) ) { update_term_meta( $id, 'b2b_name_' . $code, sanitize_text_field( wp_unslash( $value ) ) ); }
    }
}
foreach ( array( 'industry', 'event_type' ) as $taxonomy ) {
    add_action( $taxonomy . '_add_form_fields', 'b2b_term_language_fields' );
    add_action( $taxonomy . '_edit_form_fields', 'b2b_term_language_fields' );
    add_action( 'created_' . $taxonomy, 'b2b_save_term_languages' );
    add_action( 'edited_' . $taxonomy, 'b2b_save_term_languages' );
}
