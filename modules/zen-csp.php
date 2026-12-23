<?php
/** CSP hashes for trusted WordPress output, kept with the cached HTML response. */
defined( 'ABSPATH' ) || exit;

function zen_csp_hash( $script ) {
	return "'sha256-" . base64_encode( hash( 'sha256', str_replace( array( "\r\n", "\r" ), "\n", $script ), true ) ) . "'";
}

function zen_csp_inline_attributes( $attributes, $data ) {
	if ( empty( $GLOBALS['zen_csp_active'] ) ) { return $attributes; }
	// Match the HTML processor's escaping rather than hashing an earlier representation.
	$p = new WP_HTML_Tag_Processor( '<script></script>' );
	$p->next_tag();
	if ( $p->set_modifiable_text( $data ) ) {
		$body = substr( $p->get_updated_html(), 8, -9 );
		$GLOBALS['zen_csp_hashes'][ zen_csp_hash( $body ) ] = true;
	}
	return $attributes;
}
add_filter( 'wp_inline_script_attributes', 'zen_csp_inline_attributes', PHP_INT_MAX, 2 );

/** Exact legacy templates only; an arbitrary inline script never gains trust here. */
function zen_csp_legacy_trusted( $script ) {
	if ( trim( $script ) === "document.documentElement.classList.remove( 'no-js' );" ) { return true; }
	if ( class_exists( 'Antispam_Bee', false ) && preg_match(
		'~\Adocument\.getElementById\("comment"\)\.setAttribute\( "id", "a[a-f0-9]{31}" \);document\.getElementById\("[a-z][a-f0-9]{8,40}"\)\.setAttribute\( "id", "comment" \);\z~D', $script
	) ) { return true; }
	return false;
}

/** Capture only the output of this trusted PHP callback, never arbitrary post HTML. */
function zen_csp_powerpress_header() {
	if ( empty( $GLOBALS['zen_csp_active'] ) ) { powerpress_header(); return; }
	ob_start();
	powerpress_header();
	$markup = ob_get_clean();
	$p = new WP_HTML_Tag_Processor( $markup );
	while ( $p->next_tag( 'SCRIPT' ) ) {
		if ( $p->get_attribute( 'src' ) === null ) {
			$GLOBALS['zen_csp_hashes'][ zen_csp_hash( $p->get_modifiable_text() ) ] = true;
		}
	}
	echo $markup;
}
function zen_csp_prepare_powerpress() {
	if ( empty( $_SERVER['ZEN_CSP_TEMPLATE'] ) || is_admin() ) { return; }
	$priority = has_action( 'wp_head', 'powerpress_header' );
	if ( $priority !== false ) {
		remove_action( 'wp_head', 'powerpress_header', $priority );
		add_action( 'wp_head', 'zen_csp_powerpress_header', $priority );
	}
}
add_action( 'wp_loaded', 'zen_csp_prepare_powerpress' );

function zen_csp_response( $html, $phase = PHP_OUTPUT_HANDLER_FINAL ) {
	if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) || headers_sent() ) { return $html; }
	$type = '';
	foreach ( headers_list() as $header ) {
		if ( stripos( $header, 'Content-Type:' ) === 0 ) { $type = trim( substr( $header, 13 ) ); }
	}
	if ( stripos( $type, 'text/html' ) !== 0 ) { return $html; }
	$processor = new WP_HTML_Tag_Processor( $html );
	while ( $processor->next_tag( 'SCRIPT' ) ) {
		if ( $processor->get_attribute( 'src' ) !== null ) { continue; }
		$script = $processor->get_modifiable_text();
		if ( zen_csp_legacy_trusted( $script ) ) { $GLOBALS['zen_csp_hashes'][ zen_csp_hash( $script ) ] = true; }
	}
	$hashes = array_keys( $GLOBALS['zen_csp_hashes'] ?? array() );
	sort( $hashes );
	$policy = str_replace( '__ZEN_CSP_HASHES__', implode( ' ', $hashes ), $GLOBALS['zen_csp_template'] );
	header( 'X-Zen-CSP: ' . $policy );
	return $html;
}

function zen_csp_start() {
	$template = isset( $_SERVER['ZEN_CSP_TEMPLATE'] ) ? wp_unslash( $_SERVER['ZEN_CSP_TEMPLATE'] ) : '';
	if ( ! is_string( $template ) || strpos( $template, '__ZEN_CSP_HASHES__' ) === false || strpbrk( $template, "\r\n" ) !== false
		|| is_admin() || is_feed() || is_trackback() || is_robots() || wp_doing_ajax()
		|| ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
	if ( is_user_logged_in() ) { header( 'X-Zen-CSP-Exempt: 1' ); return; }
	$GLOBALS['zen_csp_template'] = $template;
	$GLOBALS['zen_csp_hashes'] = array();
	$GLOBALS['zen_csp_active'] = true;
	ob_start( 'zen_csp_response', 0, PHP_OUTPUT_HANDLER_STDFLAGS ^ PHP_OUTPUT_HANDLER_FLUSHABLE );
}
add_action( 'template_redirect', 'zen_csp_start', -100 );
