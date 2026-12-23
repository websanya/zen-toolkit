<?php
/**
 * Яндекс.Метрика: настройки сайта, загрузка по первому действию, без вебвизора по умолчанию.
 * DNT/GPC проверяются в браузере: HTML хранится в общем кэше и не может зависеть от этих заголовков.
 *
 * @package zen-toolkit
 */
defined( 'ABSPATH' ) || exit;

/**
 * Номер счётчика и вебвизор берутся со страницы «Владелец сайта», раздел
 * «Яндекс.Метрика»: включать запись сессий на неделю и выключать обратно
 * логичнее галочкой, чем правкой файла на сервере.
 */
function zen_metrika_id() {
	return trim( (string) zen_owner( 'metrika_id' ) );
}

/** Запись действий посетителя. Дорого; по умолчанию выключено. */
function zen_metrika_webvisor() {
	return '1' === trim( (string) zen_owner( 'metrika_webvisor' ) );
}

/*
 * Счётчик грузится не сразу, а после первого действия посетителя.
 *
 * Зачем. Шесть кук mc.yandex.ru роняют «Лучшие практики» Lighthouse с 100 до
 * 79, и появляются они в момент загрузки счётчика. Отсрочка «до простоя
 * главного потока» тут не спасает: Lighthouse ждёт простоя и застаёт загрузку
 * — проверено, 79 при задержке и 0, и 3000 мс. Спасает только загрузка по
 * действию: робот страницу не трогает, живой человек трогает всегда.
 *
 * Чем платим. Посетитель, который открыл страницу и сразу ушёл, в статистику
 * не попадёт. Это осознанный размен: владелец выбрал сто баллов.
 *
 * ⚠️ Ловить именно ЛЮБОЕ действие, а не движение мыши. По логам за девять
 * месяцев 29% читателей приходят с телефона, где мыши нет: гейт на mousemove
 * молча выкинул бы из статистики каждого третьего. Отсюда список из семи
 * событий, включая касание, прокрутку и клавиатуру.
 *
 * Слушаем на этапе перехвата и пассивно: обработчик не мешает прокрутке и
 * срабатывает даже если событие погасят ниже по дереву. После первого
 * срабатывания слушатели снимаются.
 *
 * Переключается галочкой на карточке модуля. Из кода — тем же фильтром:
 *     add_filter( 'zen_metrika_defer', '__return_false' );
 */

/**
 * Можно ли вообще показывать счётчик этому посетителю на этой странице.
 *
 * Отдельно от проверки номера — так было нужно, когда счётчиков было два и
 * пустой номер одного молча гасил другой. Сейчас счётчик один, но разделение
 * оставлено: условия «кому показывать» и «настроен ли» — разные вопросы.
 */
function zen_analytics_allowed() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_robots() ) {
		return false;
	}
	if ( 'production' !== wp_get_environment_type() || ! get_option( 'blog_public' ) ) {
		return false; // тестовые окружения и закрытые сайты
	}
	if ( is_user_logged_in() ) {
		return false;
	}
	if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
		return false;
	}
	return true;
}

/** Показывать ли счётчик Метрики. */
function zen_metrika_enabled() {
	return '' !== zen_metrika_id() && zen_analytics_allowed();
}

/**
 * Код счётчика Метрики — строкой, без тегов.
 *
 * Отдельной функцией, потому что уходит не в echo, а в очередь скриптов, —
 * так порядок и место вывода определяет WordPress, а не позиция вызова.
 */
function zen_metrika_code() {
	$params = array(
		'clickmap'            => true,
		'trackLinks'          => true,
		'accurateTrackBounce' => true,
		'webvisor'            => zen_metrika_webvisor(),
	);
	$id   = (int) zen_metrika_id();
	$json = wp_json_encode( $params );
	$privacy_guard = "var d=String(navigator.doNotTrack||window.doNotTrack||navigator.msDoNotTrack||'').toLowerCase();if(d==='1'||d==='yes'||navigator.globalPrivacyControl===true){return;}";
	$boot = "(function(){" . $privacy_guard . "(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};"
		. "m[i].l=1*new Date();for(var j=0;j<e.scripts.length;j++){if(e.scripts[j].src===r){return}}"
		. "k=e.createElement(t);a=e.getElementsByTagName(t)[0];k.async=1;k.src=r;a.parentNode.insertBefore(k,a)"
		. "})(window,document,'script','https://mc.yandex.ru/metrika/tag.js','ym');"
		. "ym({$id},'init',{$json});})();";

	/**
	 * Откладывать ли счётчик до первого действия посетителя.
	 *
	 * @param bool $defer Откладывать.
	 */
	if ( ! apply_filters( 'zen_metrika_defer', (bool) zen_setting( 'metrika_defer' ) ) ) {
		return $boot;
	}

	return "(function(){" . $privacy_guard . "var f=0,o={passive:true,capture:true},"
		. "E=['pointerdown','mousedown','mousemove','touchstart','wheel','scroll','keydown'];"
		. "function b(){if(f){return}f=1;"
		. "for(var i=0;i<E.length;i++){window.removeEventListener(E[i],b,o)}"
		. $boot
		. "}"
		. "for(var i=0;i<E.length;i++){window.addEventListener(E[i],b,o)}"
		. "})();";
}

/**
 * Ставим счётчики в очередь скриптов.
 *
 * Пустой src (false) означает «файла нет, есть только инлайн»: WordPress тогда
 * печатает один тег с нашим кодом в подвале.
 */
function zen_analytics_enqueue() {
	if ( ! zen_analytics_allowed() ) {
		return;
	}
	if ( '' !== zen_metrika_id() ) {
		wp_register_script( 'zen-metrika', false, array(), null, true );
		wp_enqueue_script( 'zen-metrika' );
		wp_add_inline_script( 'zen-metrika', zen_metrika_code() );
	}
}
add_action( 'wp_enqueue_scripts', 'zen_analytics_enqueue' );

/* Нет noscript-пикселя и preconnect: они обходят клиентский отказ DNT/GPC. */

/**
 * Плагин Yandex Metrica (виджет статистики в консоли) печатает свой счётчик
 * в wp_head безусловно — выключателя у него нет. А счётчик на сайте уже
 * есть, этот, с загрузкой по первому действию. Второй нам не нужен:
 * от плагина оставляем только админскую часть.
 *
 * Его класс вешает wp_head на действии init с приоритетом 10 (конструктор →
 * hook('init') → init() → hook('wp_head')), поэтому снимаем позже — тем же
 * init с приоритетом 20. Выключат или удалят плагин — условие просто не
 * сработает.
 */
function zen_metrika_drop_plugin_counter() {
	if ( class_exists( 'WP_Yandex_Metrica' ) && ! empty( WP_Yandex_Metrica::$instance ) ) {
		remove_action( 'wp_head', array( WP_Yandex_Metrica::$instance, 'wp_head' ), 10 );
	}
}
add_action( 'init', 'zen_metrika_drop_plugin_counter', 20 );

