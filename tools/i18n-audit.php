<?php
/** Run with PHP: find display-like literals outside gettext, including HTML attributes. */
$root = dirname( __DIR__ );
$allowed = json_decode( file_get_contents( __DIR__ . '/i18n-machine-strings.json' ), true ) ?: array();
$findings = array();
$catalog = array(); $message = ''; $reading_id = false;
foreach ( file( $root . '/languages/eventexpo.pot', FILE_IGNORE_NEW_LINES ) as $line ) {
    if ( preg_match( '/^msgid (".*")$/', $line, $match ) ) {
        if ( $reading_id ) { $catalog[ $message ] = true; }
        $message = json_decode( $match[1] ); $reading_id = true;
    } elseif ( $reading_id && str_starts_with( $line, '"' ) ) {
        $message .= json_decode( $line );
    } elseif ( $reading_id ) { $catalog[ $message ] = true; $reading_id = false; }
}
$source_messages = array();
$gettext = array( '__', '_e', '_x', '_n', '_nx', 'esc_html__', 'esc_attr__', 'esc_html_e', 'esc_attr_e', 'esc_html_x', 'esc_attr_x' );
function b2b_audit_text( $text ) {
    $text = trim( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
    return preg_match( '/[A-Za-z]{2}/', $text ) && ! in_array( $text, array( 'EE', 'B2B', 'EventExpo', 'EventExpo B2B', 'BS', 'EN', 'Bosanski', 'English' ), true );
}
foreach ( array( 'includes', 'templates' ) as $directory ) {
    foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$directory" ) ) as $file ) {
        if ( 'php' !== $file->getExtension() ) { continue; }
        $relative = substr( $file->getPathname(), strlen( $root ) + 1 );
        $stack = array(); $previous = ''; $line = 1;
        foreach ( token_get_all( file_get_contents( $file->getPathname() ) ) as $token ) {
            $kind = is_array( $token ) ? $token[0] : null;
            $text = is_array( $token ) ? $token[1] : $token;
            $candidates = array();
            if ( T_CONSTANT_ENCAPSED_STRING === $kind && '(' === $previous && in_array( end( $stack ), $gettext, true ) ) {
                $source_messages[] = array( $relative, $line, eval( 'return ' . $text . ';' ) );
            }
            if ( T_INLINE_HTML === $kind ) {
                preg_match_all( '/(?:aria-label|title|alt|placeholder|data-ee-confirm)="([^"<>]*)/', $text, $attributes );
                $candidates = $attributes[1];
                // Partial tags continue across PHP blocks; only complete text nodes count here.
                preg_match_all( '/(?:^|>)([^<]+)(?=<|$)/', $text, $nodes );
                $candidates = array_merge( $candidates, $nodes[1] );
            } elseif ( T_CONSTANT_ENCAPSED_STRING === $kind && ! array_intersect( $stack, $gettext ) ) {
                $literal = eval( 'return ' . $text . ';' ); // Only PHP tokenizer-verified constant strings.
                if ( preg_match( '/<[a-z\/]/i', $literal ) ) {
                    preg_match_all( '/(?:^|>)([^<]+)(?=<|$)/', $literal, $nodes );
                    $candidates = $nodes[1];
                } elseif ( preg_match( '/\s|^[A-Z][a-z]/', $literal ) ) {
                    $candidates[] = $literal;
                }
            }
            foreach ( $candidates as $candidate ) {
                $candidate = trim( html_entity_decode( $candidate, ENT_QUOTES, 'UTF-8' ) );
                if ( b2b_audit_text( $candidate ) && ! isset( $allowed[ $candidate ] ) ) { $findings[] = array( $relative, $line, $candidate ); }
            }
            if ( '(' === $text ) { $stack[] = $previous; }
            if ( ')' === $text ) { array_pop( $stack ); }
            if ( ! in_array( $kind, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) { $previous = $text; }
            $line += substr_count( $text, "\n" );
        }
    }
}
foreach ( $source_messages as $message ) {
    if ( ! isset( $catalog[ $message[2] ] ) ) { $findings[] = array( $message[0], $message[1], 'Missing from POT: ' . $message[2] ); }
}
if ( in_array( '--json', $argv, true ) ) { echo json_encode( $findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); }
else {
    foreach ( $findings as $finding ) { echo "$finding[0]:$finding[1]: $finding[2]\n"; }
    echo count( $findings ) ? 'FAIL: untranslated display text.' : 'PASS: display text uses gettext.';
    echo "\n";
}
exit( $findings ? 1 : 0 );
