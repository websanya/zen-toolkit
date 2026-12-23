<?php
// Run with WP-CLI on an isolated WordPress installation: wp eval-file tests/404-suggestions.php
if ( ! function_exists( 'zen_404_suggestions' ) ) {
	require_once WP_PLUGIN_DIR . '/zen-toolkit/modules/zen-404.php';
}
function zen_404_check( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
$suffix = strtolower( wp_generate_password( 8, false, false ) );
$slugs = array();
$ids = array();
$old_uri = $_SERVER['REQUEST_URI'] ?? null;
$types = array( 'post', 'video' );
$filter = static function () use ( &$types ) { return $types; };
add_filter( 'zen_404_post_types', $filter );
try {
	// A temporary type keeps this check independent of the active theme.
	register_post_type( 'video', array( 'public' => true ) );
	foreach ( array(
		'open'      => array( 'post_type' => 'video', 'post_status' => 'publish' ),
		'protected' => array( 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => 'secret' ),
		'draft'     => array( 'post_type' => 'post', 'post_status' => 'draft' ),
		'private'   => array( 'post_type' => 'post', 'post_status' => 'private' ),
		'change'    => array( 'post_type' => 'post', 'post_status' => 'publish' ),
	) as $name => $args ) {
		$slug = array( 'open' => 'orchestralvideoperformance', 'protected' => 'secretgeologyresearch', 'draft' => 'unpublishedantiquities', 'private' => 'hiddenbotanicalcollection', 'change' => 'changingpermissionstutorial' )[ $name ] . $suffix;
		$slugs[ $name ] = $slug;
		$id = wp_insert_post( array_merge( $args, array( 'post_name' => $slug, 'post_title' => $slug ) ), true );
		zen_404_check( ! is_wp_error( $id ), 'Could not create fixture: ' . $name );
		$ids[ $name ] = $id;
	}
	$request = static function ( $name ) use ( &$slugs ) {
		$_SERVER['REQUEST_URI'] = '/' . $slugs[ $name ] . '/';
		return zen_404_suggestions();
	};
	set_transient( 'zen404_' . md5( $slugs['open'] . '|3' ), array(), HOUR_IN_SECONDS );
	wp_cache_set( 'zen_404_slugs', array(), 'zen-toolkit', HOUR_IN_SECONDS );
	zen_404_check( count( $request( 'open' ) ) === 1, 'Open video must be suggested' );
	foreach ( array( 'protected', 'draft', 'private' ) as $name ) {
		zen_404_check( ! $request( $name ), $name . ' must not be suggested' );
	}
	zen_404_check( count( $request( 'change' ) ) === 1, 'Open post must be suggested' );
	wp_update_post( array( 'ID' => $ids['change'], 'post_password' => 'secret' ) );
	zen_404_check( ! $request( 'change' ), 'Cached post must disappear after adding a password' );
	zen_404_check( null === zen_404_guess_for_path( '/' . $slugs['change'] . '/' ), 'Cached admin guess must respect password' );
	$types = array( 'post' );
	zen_404_check( ! $request( 'open' ), 'Video must disappear when its type is excluded' );
	$types = array( 'video', 'post', 'video' );
	zen_404_check( count( $request( 'open' ) ) === 1, 'Video must return when its type is restored' );
	$types = array();
	zen_404_check( ! $request( 'open' ), 'Empty type list must not match anything' );
} finally {
	remove_filter( 'zen_404_post_types', $filter );
	delete_transient( 'zen404_' . md5( $slugs['open'] . '|3' ) );
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	if ( null === $old_uri ) {
		unset( $_SERVER['REQUEST_URI'] );
	} else {
		$_SERVER['REQUEST_URI'] = $old_uri;
	}
}
echo "404 suggestions self-check complete\n";
