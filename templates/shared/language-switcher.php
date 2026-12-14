<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<form class="ee-language-switcher" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" aria-label="<?php echo esc_attr__( 'Language', 'eventexpo' ); ?>">
    <input type="hidden" name="action" value="b2b_change_language">
    <?php wp_nonce_field( 'b2b_change_language', 'b2b_language_nonce' ); ?>
    <?php foreach ( b2b_languages() as $locale => $label ) : ?>
        <button type="submit" name="locale" value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( str_replace( '_', '-', $locale ) ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo $locale === $selected_locale ? 'true' : 'false'; ?>"><?php echo 'bs_BA' === $locale ? 'BS' : 'EN'; ?></button>
    <?php endforeach; ?>
</form>
