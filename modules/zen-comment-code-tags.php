<?php
/**
 * Plugin Name: Comment code tags
 * Description: WordPress does not allow <pre>, lists or <br> in comments by default, so a multi-line code block from a reader collapses into one line. This audience posts code.
 */

add_filter( 'wp_kses_allowed_html', function ( $tags, $context ) {
	if ( 'pre_comment_content' !== $context ) {
		return $tags;
	}
	$tags['pre'] = array( 'class' => true, 'lang' => true );
	$tags['br']  = array();
	$tags['ul']  = array();
	$tags['ol']  = array( 'start' => true );
	$tags['li']  = array();
	if ( isset( $tags['code'] ) ) {
		$tags['code']['class'] = true;
	}
	return $tags;
}, 10, 2 );
