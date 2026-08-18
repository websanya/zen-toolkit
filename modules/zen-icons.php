<?php
/**
 * Три иконки на три разных места.
 *
 * WordPress считает, что иконка у сайта одна: из настройки «Иконка сайта» он
 * делает и favicon во вкладке браузера, и apple-touch-icon для плитки на
 * домашнем экране телефона. Плагин ActivityPub берёт оттуда же аватар профиля
 * в Fediverse.
 *
 * Нам нужно иначе. В крошечном favicon фотография превращается в пятно, и там
 * должен остаться прежний пиксельный знак — он узнаваемый и в шестнадцати
 * пикселях читается. А плитка на телефоне и аватар в Mastodon показываются
 * крупно, там уместно лицо.
 *
 * Поэтому настройку «Иконка сайта» не трогаем вовсе — favicon остаётся
 * прежним, — а две другие точки перехватываем фильтрами:
 *
 * - `site_icon_meta_tags` — массив готовых тегов из wp_site_icon(); правим
 *   только строку с apple-touch-icon, остальные оставляем как есть;
 * - `activitypub_activity_object_array` — массив актора блога перед отдачей;
 *   подменяем `icon`. Своего фильтра на аватар у плагина нет, а этот
 *   документирован и вызывается для всех объектов, поэтому сверяемся с типом;
 * - `render_block` — блок «Подписаться» рисуется на сервере и читает модель
 *   напрямую, мимо фильтров.
 *
 * Сами картинки выбираются и обрезаются на странице «Картинки» встроенным
 * кадровщиком WordPress. Здесь только их раздача.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Настройка с номером вложения-аватара. */
const ZEN_AVATAR_OPTION = 'zen_avatar_id';

/**
 * Размеры иконки для домашнего экрана.
 *
 * Apple сегодня говорит, что хватает одной 180×180 — система уменьшит сама.
 * Но уменьшает она обычным сглаживанием, а заранее подготовленный кадр
 * получается чище; к тому же устройства постарше ищут свой размер и, не найдя,
 * берут первый попавшийся, то есть тянут самый большой файл ради иконки в
 * 120 пикселей.
 *
 * Отсюда четыре размера:
 *   180 — iPhone с тройной плотностью, сегодняшний основной;
 *   167 — iPad Pro;
 *   152 — iPad с двойной плотностью;
 *   120 — iPhone с двойной плотностью.
 *
 * Меньше 120 не делаем: 76 и 60 — это iPad и iPhone без ретины, таких
 * устройств в живой природе уже нет.
 *
 * Формат остаётся исходным (JPEG): на фотографии он легче PNG при том же виде,
 * а прозрачность иконке не нужна — система сама скруглит углы.
 */
const ZEN_TOUCH_SIZES = array( 180, 167, 152, 120 );

/**
 * Размер для Android и плитки Windows.
 *
 * У них один и тот же смысл, что у apple-touch-icon: ярлык на домашнем экране
 * или в меню «Пуск». Разница только в том, какими тегами их просят — Android
 * читает `rel="icon" sizes="192x192"`, Windows `msapplication-TileImage`.
 * Значит и картинка должна быть та же, что на iPhone: лицо, а не значок из
 * вкладки браузера.
 */
const ZEN_TILE_SIZE = 192;

/**
 * Объявляем размеры WordPress, чтобы он нарезал их сам.
 *
 * Обрезка по центру: аватар уже квадратный, но если однажды на его место
 * положат прямоугольник, лучше обрезать, чем сплющить.
 */
function zen_icons_sizes() {
	foreach ( array_merge( ZEN_TOUCH_SIZES, array( ZEN_TILE_SIZE ) ) as $px ) {
		add_image_size( 'zen-touch-' . $px, $px, $px, true );
	}
}
add_action( 'after_setup_theme', 'zen_icons_sizes' );

/**
 * Адрес аватара или пустая строка, если вложения нет.
 *
 * @return string
 */
function zen_avatar_url() {
	static $url = null;
	if ( null !== $url ) {
		return $url;
	}
	$id  = (int) get_option( ZEN_AVATAR_OPTION );
	$url = $id ? (string) wp_get_attachment_url( $id ) : '';
	return $url;
}

/**
 * Плитка на домашнем экране — с лицом, а не со знаком.
 *
 * @param string[] $tags Готовые теги иконок.
 * @return string[]
 */
function zen_icons_touch( $tags ) {
	$id = (int) get_option( ZEN_AVATAR_OPTION );
	if ( ! $id ) {
		return $tags;
	}

	/*
	 * Собираем свой набор тегов и выкидываем чужой.
	 *
	 * Раньше здесь подменялся адрес в теге, который печатал WordPress, а размер
	 * в нём оставался прежним — 180×180. Получался подлог: тег обещал 180, а
	 * отдавал файл 512×512, и устройство тянуло вчетверо больше нужного.
	 */
	$mine = array();
	foreach ( ZEN_TOUCH_SIZES as $px ) {
		$src = wp_get_attachment_image_src( $id, 'zen-touch-' . $px );
		// Размер мог не нарезаться (картинка меньше или метаданные битые) —
		// такой пропускаем, лучше меньше тегов, чем тег с враньём.
		if ( ! $src || (int) $src[1] !== $px ) {
			continue;
		}
		$mine[] = sprintf(
			'<link rel="apple-touch-icon" sizes="%1$dx%1$d" href="%2$s" />',
			$px,
			esc_url( $src[0] )
		);
	}
	if ( ! $mine ) {
		return $tags;
	}

	/*
	 * Иконку Android (rel="icon" sizes="192x192") и плитку Windows
	 * (msapplication-TileImage) тоже подменяем: это ярлык на домашнем экране,
	 * тот же случай, что и apple-touch-icon.
	 *
	 * А вот `sizes="32x32"` не трогаем — это значок во вкладке браузера, и там
	 * фотография в шестнадцать пикселей превращается в пятно. Там остаётся
	 * прежний знак.
	 */
	$tile = wp_get_attachment_image_src( $id, 'zen-touch-' . ZEN_TILE_SIZE );
	$tile = ( $tile && (int) $tile[1] === ZEN_TILE_SIZE ) ? $tile[0] : '';

	$out = array();
	foreach ( $tags as $tag ) {
		if ( false !== strpos( $tag, 'apple-touch-icon' ) ) {
			continue;   // свои соберём ниже
		}
		if ( '' !== $tile && false !== strpos( $tag, 'sizes="192x192"' ) ) {
			$out[] = sprintf(
				'<link rel="icon" href="%s" sizes="192x192" />',
				esc_url( $tile )
			);
			continue;
		}
		if ( '' !== $tile && false !== strpos( $tag, 'msapplication-TileImage' ) ) {
			$out[] = sprintf(
				'<meta name="msapplication-TileImage" content="%s" />',
				esc_url( $tile )
			);
			continue;
		}
		$out[] = $tag;
	}
	return array_merge( $out, $mine );
}
add_filter( 'site_icon_meta_tags', 'zen_icons_touch' );

/**
 * Аватар профиля в Fediverse.
 *
 * @param array  $array Массив объекта.
 * @param string $class Тип объекта: для актора блога это «blog».
 * @return array
 */
function zen_icons_actor( $array, $class = '' ) {
	if ( 'blog' !== $class || ! isset( $array['icon'] ) ) {
		return $array;
	}
	$url = zen_avatar_url();
	if ( '' === $url ) {
		return $array;
	}
	$array['icon'] = array(
		'type'      => 'Image',
		'url'       => $url,
		'mediaType' => 'image/jpeg',
	);
	return $array;
}
add_filter( 'activitypub_activity_object_array', 'zen_icons_actor', 10, 2 );

/**
 * Аватар в блоке «Подписаться» на самой странице.
 *
 * Блок рисуется на сервере и берёт картинку прямо из модели —
 * `$actor->get_icon()['url']`, — а не из массива, который уходит наружу.
 * Фильтра там нет, поэтому правим готовую разметку блока: меняем адрес у
 * картинки с классом `activitypub-profile__avatar`.
 *
 * Правка узкая — только этот блок и только один атрибут. Разбирать чужой вывод
 * не любим, но альтернатива хуже: подменять настройку «Иконка сайта» целиком
 * значило бы задеть и вкладку браузера, и админку.
 *
 * @param string $html  Разметка блока.
 * @param array  $block Описание блока.
 * @return string
 */
function zen_icons_follow_block( $html, $block ) {
	if ( empty( $block['blockName'] ) || 'activitypub/follow-me' !== $block['blockName'] ) {
		return $html;
	}
	$url = zen_avatar_url();
	if ( '' === $url || false === strpos( $html, 'activitypub-profile__avatar' ) ) {
		return $html;
	}
	return (string) preg_replace(
		'~(class="[^"]*activitypub-profile__avatar[^"]*"\s+src=")[^"]*(")~',
		'${1}' . esc_url( $url ) . '${2}',
		$html,
		1
	);
}
add_filter( 'render_block', 'zen_icons_follow_block', 10, 2 );
