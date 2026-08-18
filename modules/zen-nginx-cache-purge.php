<?php
/**
 * Plugin Name: Nginx FastCGI cache purge
 * Description: Empties the nginx fastcgi_cache directory when published content changes, so edits appear immediately instead of waiting out the 60-minute cache validity. Ignores autosaves, revisions and draft-to-draft edits, which change nothing a visitor can see.
 */

/**
 * Каталог кэша ищет слой окружения (includes/zen-env.php): константа в
 * wp-config.php, затем поле настроек, затем автоопределение. Раньше путь был
 * зашит сюда строкой и молча переставал совпадать при переносе на другой сайт.
 */
function zen_purge_cache_dir() {
	return function_exists( 'zen_env_nginx_cache_dir' ) ? zen_env_nginx_cache_dir() : '';
}

function zen_purge_nginx_cache() {
	$dir = zen_purge_cache_dir();
	// is_dir() истинно и для каталога, который нельзя прочитать. Каталог кэша
	// принадлежит www-data с правами 0700, поэтому из-под другого пользователя
	// (wp-cli запускают от имени владельца сайта) обход падает исключением, а
	// не возвращает пустоту. Ловили это на сохранении записи через wp-cli:
	// фатал прерывал команду уже ПОСЛЕ записи в базу, на середине списка.
	if ( ! $dir || ! is_dir( $dir ) || ! is_readable( $dir ) ) {
		return;
	}
	try {
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST,
			// Нечитаемый подкаталог пропускаем, а не роняем весь обход.
			RecursiveIteratorIterator::CATCH_GET_CHILD
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() );
			} else {
				@unlink( $item->getPathname() );
			}
		}
	} catch ( Exception $e ) {
		// Кэш не сбросился — неприятно, но это не повод ронять сохранение
		// записи. Устаревшая страница проживёт до истечения срока хранения.
		return;
	}
}

/**
 * Only a change a visitor could see is worth throwing the whole zone away.
 *
 * save_post fires on every autosave and on every revision, and the editor
 * autosaves about once a minute while a draft is open. Each one emptied the
 * cache for the whole site, so a long writing session kept it near empty and
 * every visitor paid the ~590 ms of PHP generation. Drafts are not served to
 * anonymous visitors, so they cannot make a cached page wrong either.
 */
function zen_purge_on_post_change( $post_id, $post = null ) {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! $post instanceof WP_Post ) {
		$post = get_post( $post_id );
	}
	if ( ! $post instanceof WP_Post ) {
		return;
	}
	if ( in_array( $post->post_type, array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache' ), true ) ) {
		return;
	}
	// Publishing, editing a published post, and unpublishing all matter.
	// Draft to draft does not. $GLOBALS holds the status from before the write.
	$before = isset( $GLOBALS['zen_post_status_before'] ) ? $GLOBALS['zen_post_status_before'] : null;
	if ( 'publish' !== $post->post_status && 'publish' !== $before ) {
		return;
	}
	zen_purge_nginx_cache();
}

// Remember the status before the write, so publish -> draft also purges.
add_action( 'pre_post_update', function ( $post_id ) {
	$old = get_post( $post_id );
	$GLOBALS['zen_post_status_before'] = $old instanceof WP_Post ? $old->post_status : null;
} );

add_action( 'save_post', 'zen_purge_on_post_change', 10, 2 );

/**
 * An unapproved comment is not rendered anywhere, so it cannot make a cached
 * page stale. comment_post passes the approval flag; edit_comment does not,
 * so there the status has to be looked up.
 */
function zen_purge_on_comment( $comment_id, $approved = null ) {
	if ( null === $approved ) {
		$c        = get_comment( $comment_id );
		$approved = $c ? $c->comment_approved : 0;
	}
	if ( '1' !== (string) $approved && 'approve' !== $approved ) {
		return;
	}
	zen_purge_nginx_cache();
}
add_action( 'comment_post', 'zen_purge_on_comment', 10, 2 );
add_action( 'edit_comment', 'zen_purge_on_comment', 10, 1 );
add_action( 'wp_set_comment_status', 'zen_purge_nginx_cache' );

foreach ( array(
	'deleted_post',
	'trashed_post',
	'switch_theme',
	'customize_save_after',
	'wp_update_nav_menu',
) as $hook ) {
	add_action( $hook, 'zen_purge_nginx_cache' );
}
