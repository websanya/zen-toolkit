<?php
/**
 * Plugin Name:  Вебсаня Дзен
 * Plugin URI:   https://websanya.ru/
 * Description:  Свои доработки сайта, собранные в один плагин: безопасность, скорость, микроразметка, типографика. Каждый модуль включается отдельно.
 * Version:      2.10.0
 * Author:       Александр Гончаров
 * Author URI:   https://websanya.ru/
 * Text Domain:  zen-toolkit
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP: 8.0
 * Update URI:   https://github.com/websanya/zen-toolkit
 *
 * Раньше это были девять mu-плагинов: грузились всегда и не отключались.
 * Здесь они стали модулями с галочкой, разложенными по четырём страницам.
 *
 * Плагин рассчитан на перенос между сайтами, поэтому пути к каталогам не зашиты
 * в код, а определяются на месте — см. includes/zen-env.php. Что осталось
 * привязанным к владельцу, помечено в реестре ключом 'bound' и показано на
 * карточке модуля.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'ZEN_FILE', __FILE__ );
define( 'ZEN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZEN_OPTION', 'zen_modules' );
define( 'ZEN_ENV_OPTION', 'zen_env' );
define( 'ZEN_OWNER_OPTION', 'zen_owner' );
define( 'ZEN_SLUG', 'zen-toolkit' );

require_once ZEN_DIR . 'includes/zen-env.php';
require_once ZEN_DIR . 'includes/zen-deps.php';
require_once ZEN_DIR . 'includes/zen-registry.php';
require_once ZEN_DIR . 'includes/zen-settings.php';
require_once ZEN_DIR . 'includes/zen-owner.php';

/**
 * Загрузка модулей.
 *
 * Подключаем сразу, а не по хуку: mu-плагины грузились до обычных, и часть
 * модулей вешается на after_setup_theme, который срабатывает уже после
 * подключения плагинов. Так порядок остаётся прежним.
 *
 * Очередь считаем заранее: модули подключаются в глобальной области, поэтому
 * переменную цикла модуль теоретически может затереть.
 */
$zen_queue = array();
foreach ( zen_states() as $zen_slug => $zen_on ) {
	if ( ! $zen_on ) {
		continue;
	}
	$zen_all = zen_modules();
	/*
	 * Жёсткая зависимость — расширение PHP, без которого модуль падает
	 * с фатальной ошибкой. Такой модуль не подключаем вовсе.
	 *
	 * Мягкие зависимости (чужие плагины, тема) здесь НЕ проверяются: в момент
	 * загрузки плагина их может быть ещё не видно, а тема не загружена
	 * гарантированно. Модуль без них не падает, а молчит; в админке это
	 * показано на карточке. Подробности — includes/zen-deps.php.
	 */
	if ( zen_deps_missing( $zen_all[ $zen_slug ], 'hard' ) ) {
		continue;
	}
	$zen_path = ZEN_DIR . 'modules/' . $zen_all[ $zen_slug ]['file'];
	if ( is_readable( $zen_path ) ) {
		$zen_queue[] = $zen_path;
	}
}
unset( $zen_slug, $zen_on, $zen_all, $zen_path );

while ( $zen_queue ) {
	require_once array_shift( $zen_queue );
}
unset( $zen_queue );

if ( is_admin() ) {
	require_once ZEN_DIR . 'admin/zen-admin.php';
	require_once ZEN_DIR . 'admin/zen-images-admin.php';
}

require_once ZEN_DIR . 'includes/zen-updater.php';

/** При включении плагина сбрасываем найденные пути: сервер мог смениться. */
function zen_on_activate() {
	delete_transient( 'zen_env_nginx_dir' );
}
register_activation_hook( __FILE__, 'zen_on_activate' );
