<?php
/**
 * Достроить страницу Instant View до полноценной.
 *
 * Плагин tg-instantview отдаёт боту Telegram отдельную, очень короткую версию
 * страницы — разметку для Instant View. В ней есть og:title, og:description и
 * og:image, но НЕТ трёх вещей: `<title>`, `og:url` и `og:type`. Из-за этого
 * @WebpageBot отвечает «link successfully updated», а карточка у ссылки не
 * появляется: обновить-то он обновил, а собирать превью не из чего.
 *
 * Само по себе Instant View при этом работает — шаблон для домена опубликован,
 * и статьи открываются в читалке Telegram. Поэтому плагин нужен; чинить надо
 * не его наличие, а неполноту его разметки.
 *
 * ПОЧЕМУ СНАРУЖИ, А НЕ ПРАВКОЙ ПЛАГИНА
 *
 * У плагина нет ни фильтра, ни действия: массив тегов собирается в
 * tg-display.php и печатается на месте. Правка в его файлах пропала бы при
 * первом же обновлении — молча, и обнаружилось бы это через полгода по
 * пропавшим превью. Поэтому перехватываем вывод: включаем буфер до того, как
 * плагин отработает, и дописываем недостающее перед `</head>`.
 *
 * Буфер трогает страницу, только если узнал её по метке tg:site_verification,
 * которую печатает сам плагин. Обычные страницы через него проходят нетронутыми,
 * даже если плагин выключат.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Готовим значения и включаем буфер.
 *
 * Приоритет 0: плагин висит на template_redirect с приоритетом 1, буфер надо
 * открыть раньше. Значения считаем здесь же, пока есть полноценный контекст
 * запроса, — в обработчике буфера он уже наполовину разобран.
 */
function zen_tgiv_catch_output() {
	/*
	 * Читалка — только для записей.
	 *
	 * Instant View выбрасывает вёрстку и показывает текст. Статье это на
	 * пользу, странице — во вред: у /consulting/ вся работа в форме обратной
	 * связи, а форм читалка не умеет и молча их выбрасывает. Человек дочитал
	 * бы до «обсудим на созвоне» и не нашёл, чем написать. Главная в читалке
	 * теряет навигацию, /talks/ — свою структуру.
	 *
	 * Снимаем обработчик плагина: он висит на этом же событии с приоритетом 1,
	 * мы на нулевом, то есть успеваем раньше. Сам плагин остаётся включённым и
	 * продолжает работать там, где нужен.
	 *
	 * Побочно чинится /home/: это слаг страницы, назначенной главной, обычному
	 * посетителю WordPress отдаёт с него перенаправление на «/», но делает это
	 * на приоритете 10 — позже плагина. Тот успевал отрисовать страницу и
	 * закончить работу, и в читалке существовал адрес-двойник, которого на
	 * сайте нет.
	 */
	if ( ! is_singular( 'post' ) ) {
		remove_action( 'template_redirect', 'tgiv_instanview', 1 );
		return;
	}

	$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
	$test = '1' === (string) get_query_var( 'tg-instantview' );
	if ( ! $test && false === strpos( $ua, 'TelegramBot' ) ) {
		return;
	}

	$id = get_queried_object_id();
	if ( ! $id ) {
		return;
	}

	$add = array(
		'title'      => wp_strip_all_tags( get_the_title( $id ) ),
		'og:url'     => get_permalink( $id ),
		'og:type'    => 'article', // Сюда доходят только записи, см. выше.
		'og:locale'  => str_replace( '-', '_', get_bloginfo( 'language' ) ),
	);

	ob_start(
		function ( $html ) use ( $add ) {
			return zen_tgiv_complete_head( $html, $add );
		}
	);
}
add_action( 'template_redirect', 'zen_tgiv_catch_output', 0 );

/**
 * Дописать недостающие теги перед `</head>`.
 *
 * @param string $html Готовая страница.
 * @param array  $add  Что дописать: ключ «title» — это тег, остальные — meta.
 * @return string
 */
function zen_tgiv_complete_head( $html, $add ) {
	// Не наша страница — не трогаем. Метку печатает сам плагин.
	if ( false === strpos( $html, 'tg:site_verification' ) ) {
		return $html;
	}
	$pos = stripos( $html, '</head>' );
	if ( false === $pos ) {
		return $html;
	}

	$ins = '';
	foreach ( $add as $key => $value ) {
		if ( '' === (string) $value ) {
			continue;
		}
		if ( 'title' === $key ) {
			// Тег уже есть — значит это обычная страница, а не наша короткая.
			if ( false !== stripos( substr( $html, 0, $pos ), '<title' ) ) {
				continue;
			}
			$ins .= "\t<title>" . esc_html( $value ) . "</title>\n";
			continue;
		}
		if ( false !== strpos( $html, 'property="' . $key . '"' ) ) {
			continue;
		}
		$ins .= "\t<meta property=\"" . esc_attr( $key ) . '" content="' . esc_attr( $value ) . "\" />\n";
	}

	if ( '' !== $ins ) {
		$html = substr( $html, 0, $pos ) . $ins . substr( $html, $pos );
	}
	return zen_tgiv_drop_credit( zen_tgiv_drop_tags( zen_tgiv_label_cats( $html ) ) );
}

/**
 * Подписать список рубрик в подвале читалки.
 *
 * Плагин печатает рубрики голыми ссылками: «Жизнь, Музыка». Разделитель есть,
 * а пояснения нет, и в читалке это выглядит как две случайные ссылки в конце
 * статьи — непонятно, куда они ведут и почему их две. На самом сайте такой
 * список подписан («Рубрики:»), здесь подпись просто некому было поставить.
 *
 * Вставляем текстом внутрь того же блока, а не отдельным элементом: разборщик
 * Telegram собирает Instant View по шаблону домена, и лишний узел пришлось бы
 * в этом шаблоне описывать заново.
 *
 * @param string $html Готовая страница.
 * @return string
 */
function zen_tgiv_label_cats( $html ) {
	if ( false === strpos( $html, 'cat-links' ) ) {
		return $html;
	}
	// Уже подписано — второй раз не надо (буфер может отработать не один раз).
	if ( false !== strpos( $html, 'zen-iv-label' ) ) {
		return $html;
	}
	return (string) preg_replace(
		'~(<div class="cat-links">)\s*~i',
		'$1' . "\n\t\t<span class=\"zen-iv-label\">Рубрики:</span> ",
		$html,
		1
	);
}

/**
 * Убрать список меток из подвала читалки.
 *
 * На сайте метки читателю не показываются намеренно: их четырнадцать штук по
 * три-девять записей, и каждая открывала бы тощий архив, который приходится
 * прятать от поиска (см. kadence_zen_post_taxonomies в теме). Метки заведены
 * ради блока «Ещё по теме», а не ради навигации.
 *
 * Шаблон плагина про это решение не знает и печатает их сам — в читалке внизу
 * статьи оставалась одинокая ссылка «техника», ведущая ровно туда, куда
 * читателя не звали. Убираем ради согласия с сайтом.
 *
 * @param string $html Готовая страница.
 * @return string
 */
function zen_tgiv_drop_tags( $html ) {
	if ( false === strpos( $html, 'tags-links' ) ) {
		return $html;
	}
	return (string) preg_replace(
		'~\s*<div class="tags-links">.*?</div>~is',
		'',
		$html,
		1
	);
}

/**
 * Убрать подпись плагина из подвала страницы Instant View.
 *
 * Плагин печатает внизу «Telegram InstantView triggered by TG-InstantView
 * plugin» со ссылкой на свою страницу в каталоге. На личном сайте это лишнее:
 * читатель открыл статью, а не рекламу инструмента.
 *
 * Режем в выводе, а не в файлах плагина — правка в чужом коде пропала бы при
 * первом обновлении, причём молча. Заодно убираем два переноса, которые стояли
 * перед подписью и без неё висели бы пустотой.
 *
 * Лицензия GPL требует сохранять сведения об авторстве в исходном коде, а не в
 * выводе страницы; файлы плагина остаются нетронутыми.
 *
 * @param string $html Готовая страница.
 * @return string
 */
function zen_tgiv_drop_credit( $html ) {
	if ( false === strpos( $html, 'tl_copyright_field' ) ) {
		return $html;
	}
	$html = (string) preg_replace(
		'~(?:\s*<br\s*/?>){0,2}\s*<div class="tl_copyright_field">.*?</div>~is',
		'',
		$html,
		1
	);

	/*
	 * Заодно закрываем документ.
	 *
	 * Плагин открывает <html> и никогда его не закрывает — его шаблон
	 * обрывается на </body>. Браузеры такое прощают, а страницу читает строгий
	 * разборщик Telegram, и незакрытый корневой тег ему не подарок. Это не
	 * следствие вырезанной подписи: так было всегда.
	 */
	if ( false !== stripos( $html, '<html' ) && false === stripos( $html, '</html>' ) ) {
		$html = rtrim( $html ) . "\n</html>\n";
	}

	return $html;
}
