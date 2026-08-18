<?php
/**
 * Названия у встроенных плееров.
 *
 * Плеер вставляется как <iframe>, а у iframe без атрибута title нет доступного
 * имени. Скринридер объявляет такой кадр обезличенно, и в списке ориентиров
 * страницы получается несколько одинаковых безымянных пунктов подряд — на
 * записи про дабстеп их четыре. Это нарушение WCAG 4.1.2, и axe отмечает его
 * как serious (правило frame-title).
 *
 * Чиним на выводе, а не в тексте записей: в архиве 14 таких плееров с 2014
 * года, и правка содержимого не помогла бы будущим вставкам. Уже проставленный
 * вручную title мы не трогаем — он всегда точнее автоматического.
 *
 * Заодно снимаем устаревшие атрибуты, которые oEmbed-провайдеры до сих пор
 * кладут в разметку: frameborder, scrolling, marginwidth, marginheight,
 * allowtransparency. В HTML5 их нет — всё это делает CSS. У SoundCloud вдобавок
 * frameborder="no": такое значение невалидно даже по старым правилам, где
 * допускались только 0 и 1.
 *
 * Нумерация появляется только когда плееров с одного сервиса на странице
 * несколько: «Аудиозапись SoundCloud» понятнее, чем «Аудиозапись SoundCloud,
 * 1 из 1», а вот четыре одинаковых имени подряд бесполезны.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Атрибуты, которых в HTML5 нет: их работу выполняет CSS. */
const ZEN_EMBED_DEAD_ATTRS = array( 'frameborder', 'scrolling', 'marginwidth', 'marginheight', 'allowtransparency' );

/**
 * Снять устаревшие атрибуты с тега.
 *
 * Границу атрибута ищем строго: имя, знак равенства и значение в кавычках.
 * Без кавычек такие атрибуты в разметке oEmbed не встречаются, а вольный
 * разбор рискует зацепить чужую подстроку внутри src.
 */
function zen_embed_strip_dead_attrs( $tag ) {
	foreach ( ZEN_EMBED_DEAD_ATTRS as $attr ) {
		$tag = preg_replace( '~\s+' . $attr . '\s*=\s*(["\'])[^"\']*\1~i', '', $tag );
	}
	return $tag;
}

/** Узнаваемые сервисы. Ключ — часть имени хоста в src. */
function zen_embed_titles_map() {
	return array(
		'soundcloud.com' => 'Аудиозапись SoundCloud',
		'vimeo.com'      => 'Видео Vimeo',
		'youtube.com'    => 'Видео YouTube',
		'youtu.be'       => 'Видео YouTube',
		'vk.com'         => 'Видео ВКонтакте',
		'rutube.ru'      => 'Видео RuTube',
		'yandex.ru'      => 'Карта Яндекса',
		'google.com'     => 'Карта Google',
	);
}

/**
 * Подставить title всем безымянным iframe в тексте.
 *
 * @param string $content Текст записи.
 * @return string
 */
function zen_embed_titles( $content ) {
	if ( false === stripos( $content, '<iframe' ) ) {
		return $content;
	}

	$map = zen_embed_titles_map();

	// Первый проход — посчитать, сколько плееров у каждого сервиса: от этого
	// зависит, нужна ли нумерация.
	$counts = array();
	if ( preg_match_all( '~<iframe\b[^>]*>~i', $content, $found ) ) {
		foreach ( $found[0] as $tag ) {
			$label = zen_embed_title_for( $tag, $map );
			if ( $label && ! preg_match( '~\stitle\s*=~i', $tag ) ) {
				$counts[ $label ] = ( $counts[ $label ] ?? 0 ) + 1;
			}
		}
	}
	// Раннего выхода «нет безымянных плееров — нечего делать» здесь больше нет:
	// устаревшие атрибуты снимаются и с тех кадров, у которых название своё.

	$seen = array();

	return preg_replace_callback(
		'~<iframe\b[^>]*>~i',
		static function ( $m ) use ( $map, $counts, &$seen ) {
			$tag = $m[0];

			$tag = zen_embed_strip_dead_attrs( $tag );

			// Своё название важнее нашего.
			if ( preg_match( '~\stitle\s*=~i', $tag ) ) {
				return $tag;
			}

			$label = zen_embed_title_for( $tag, $map );
			if ( ! $label ) {
				return $tag;
			}

			if ( $counts[ $label ] > 1 ) {
				$seen[ $label ] = ( $seen[ $label ] ?? 0 ) + 1;
				$label          = sprintf( '%s, %d из %d', $label, $seen[ $label ], $counts[ $label ] );
			}

			return preg_replace( '~^<iframe\b~i', '<iframe title="' . esc_attr( $label ) . '"', $tag, 1 );
		},
		$content
	);
}
add_filter( 'the_content', 'zen_embed_titles', 25 );

/**
 * Название по адресу в src.
 *
 * Неизвестный сервис тоже получает имя: «встроенное содержимое» с именем узла
 * всё равно полезнее пустоты — по нему хотя бы понятно, пропускать ли кадр.
 *
 * @param string $tag Тег iframe целиком.
 * @param array  $map Карта сервисов.
 * @return string Пустая строка, если src нет вовсе.
 */
function zen_embed_title_for( $tag, $map ) {
	if ( ! preg_match( '~\ssrc\s*=\s*["\']([^"\']+)["\']~i', $tag, $s ) ) {
		return '';
	}
	$host = (string) wp_parse_url( $s[1], PHP_URL_HOST );
	if ( '' === $host ) {
		return '';
	}
	foreach ( $map as $needle => $label ) {
		if ( false !== stripos( $host, $needle ) ) {
			return $label;
		}
	}
	return 'Встроенное содержимое: ' . preg_replace( '~^www\.~', '', $host );
}
