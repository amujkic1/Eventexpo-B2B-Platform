<?php
/** Existing English assertion suites opt in only while the local runner installs this helper. */
if ( 'local' !== wp_get_environment_type() ) { return; }
add_filter( 'locale', static function () { return 'en_US'; }, PHP_INT_MAX );
add_filter( 'determine_locale', static function () { return 'en_US'; }, PHP_INT_MAX );
add_filter( 'b2b_user_locale', static function () { return 'en_US'; } );
add_action( 'user_register', static function ( $id ) { update_user_meta( $id, 'locale', 'en_US' ); }, 5 );
