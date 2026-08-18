<?php
/**
 * Внешние зависимости модулей.
 *
 * Часть модулей чинит или дополняет чужой код: разметку Yoast, профиль
 * ActivityPub, читалку tg-instantview, вёрстку темы Kadence. Без этих плагинов
 * такой модуль не падает — он просто ничего не делает: его фильтры висят на
 * событиях, которых никто не вызывает. Это хуже поломки: галочка включена,
 * а работы нет, и понять это по админке нельзя.
 *
 * Поэтому зависимости объявляются в реестре ключом 'requires', а здесь лежат
 * способы их проверить и человеческие названия для карточки модуля.
 *
 * ДВА ВИДА ЗАВИСИМОСТЕЙ
 *
 * 'hard' — без неё модуль падает с фатальной ошибкой (Imagick). Такие
 *          проверяются при загрузке, и модуль просто не подключается.
 * 'soft' — без неё модуль загружается и молчит. Проверяется только в админке,
 *          чтобы показать «сейчас бездействует».
 *
 * ПОЧЕМУ SOFT НЕ ПРОВЕРЯЮТСЯ ПРИ ЗАГРУЗКЕ
 *
 * Модули подключаются сразу при загрузке плагина. В этот момент чужие плагины
 * могут быть ещё не загружены (порядок в active_plugins — не алфавит), а тема
 * не загружена гарантированно: её functions.php читается позже, между
 * plugins_loaded и after_setup_theme. Проверка там дала бы ложное «нет».
 * В админке же к моменту отрисовки страницы загружено всё.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Что от чего зависит.
 *
 * 'label' — как называется в интерфейсе.
 * 'kind'  — 'hard' или 'soft', см. выше.
 * 'probe' — функция, отвечающая, доступна ли зависимость.
 * 'hint'  — что делать, если её нет.
 *
 * @return array
 */
function zen_deps() {
	return array(
		'imagick' => array(
			'label' => 'расширение PHP Imagick',
			'kind'  => 'hard',
			'probe' => static function () {
				return extension_loaded( 'imagick' ) && class_exists( 'Imagick' );
			},
			'hint'  => 'установите php-imagick или выключите модуль',
		),
		'yoast' => array(
			'label' => 'плагин Yoast SEO',
			'kind'  => 'soft',
			'probe' => static function () {
				return defined( 'WPSEO_VERSION' );
			},
			'hint'  => 'модуль правит разметку, которую строит Yoast',
		),
		'activitypub' => array(
			'label' => 'плагин ActivityPub',
			'kind'  => 'soft',
			'probe' => static function () {
				return class_exists( '\Activitypub\Collection\Actors' );
			},
			'hint'  => 'модуль подменяет картинку в профиле Fediverse',
		),
		'tg-instantview' => array(
			'label' => 'плагин TG-InstantView',
			'kind'  => 'soft',
			'probe' => static function () {
				return function_exists( 'tgiv_instanview' );
			},
			'hint'  => 'модуль достраивает страницу, которую отдаёт этот плагин',
		),
		'powerpress' => array(
			'label' => 'плагин PowerPress',
			'kind'  => 'soft',
			'probe' => static function () {
				return defined( 'POWERPRESS_VERSION' ) || function_exists( 'powerpress_get_settings' );
			},
			'hint'  => 'модуль правит ленту подкаста, которую делает PowerPress',
		),
		'kadence' => array(
			'label' => 'тема Kadence',
			'kind'  => 'soft',
			'probe' => static function () {
				// get_template() отдаёт родительскую тему и доступен всегда,
				// в отличие от её функций.
				return 'kadence' === get_template();
			},
			'hint'  => 'модуль встраивается в разметку этой темы',
		),
	);
}

/**
 * Доступна ли зависимость.
 *
 * @param string $slug Ключ из zen_deps().
 * @return bool Неизвестная зависимость считается доступной: незнакомый ключ —
 *              это опечатка в реестре, и она не должна гасить рабочий модуль.
 */
function zen_dep_ok( $slug ) {
	$all = zen_deps();
	if ( ! isset( $all[ $slug ]['probe'] ) ) {
		return true;
	}
	return (bool) call_user_func( $all[ $slug ]['probe'] );
}

/**
 * Каких зависимостей модуля не хватает.
 *
 * @param array  $module Запись модуля из реестра.
 * @param string $kind   'hard', 'soft' или '' для любых.
 * @return array Ключи недостающих зависимостей.
 */
function zen_deps_missing( $module, $kind = '' ) {
	$all  = zen_deps();
	$out  = array();
	$need = (array) ( $module['requires'] ?? array() );
	foreach ( $need as $slug ) {
		if ( ! isset( $all[ $slug ] ) ) {
			continue;
		}
		if ( '' !== $kind && $all[ $slug ]['kind'] !== $kind ) {
			continue;
		}
		if ( ! zen_dep_ok( $slug ) ) {
			$out[] = $slug;
		}
	}
	return $out;
}
