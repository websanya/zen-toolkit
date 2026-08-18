<?php
/**
 * Plugin Name: Harden REST (user enumeration)
 * Description: Hides the wp/v2/users endpoints from anonymous requests. Logged-in editors keep full access, so Gutenberg and Yoast are unaffected.
 */

add_filter( 'rest_endpoints', function ( $endpoints ) {
	if ( is_user_logged_in() ) {
		return $endpoints;
	}
	foreach ( array( '/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)' ) as $route ) {
		if ( isset( $endpoints[ $route ] ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
} );

/*
 * Тот же логин утекал в обход закрытого /wp/v2/users — через oembed.
 *
 * Ответ /wp-json/oembed/1.0/embed содержал author_url вида /author/username/,
 * то есть ровно то имя, ради сокрытия которого закрыт REST и настроен редирект
 * с ?author=1. Дыра неочевидная: маршрут oembed отдельный, к users отношения
 * не имеет, и в проверках его обычно не смотрят.
 *
 * Убираем оба поля об авторе. Смысл вставки от этого не страдает: карточку
 * записи на чужом сайте рисуют title, thumbnail и provider_name — они на месте.
 */
add_filter( 'oembed_response_data', function ( $data ) {
	unset( $data['author_url'], $data['author_name'] );
	return $data;
}, 20 );
