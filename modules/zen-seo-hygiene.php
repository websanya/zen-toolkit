<?php
/**
 * Plugin Name: SEO hygiene
 * Description: Caps social images at 1200px, restores the empty channel <link>
 *              in the RSS/podcast feeds, and keeps Kadence template fragments
 *              out of the sitemap.
 * Author:      websanya
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/* ==========================================================================
   Social images
   ========================================================================== */

/**
 * Картинка для og:image / twitter:image — ровно 1200x630.
 *
 * Раньше здесь было «вписать в 1200x1200 без обрезки»: пропорции оригинала
 * сохранялись, и в соцсети уходило что придётся. Обложка главной — квадрат
 * 853x853, и ВКонтакте показывал из неё горизонтальную полосу по центру: одно
 * туловище без головы. Каждая сеть режет по-своему и по своим правилам, так
 * что единственный способ знать, что увидит человек, — отдавать уже готовую
 * карточку нужной формы.
 *
 * 1200x630 — это 1.91:1, форма, которую ждут Facebook, ВКонтакте, X и Telegram.
 * Обрезка от центра: предсказуемо и не зависит от того, что на снимке. Там, где
 * центр не годится (портрет на главной), картинка задаётся руками — для этого
 * у страницы есть своё поле в Yoast.
 *
 * Оригинал меньше 1200px по ширине WordPress не растягивает: получится, скажем,
 * 853x448 — те же 1.9:1, просто мельче. Это нормально, порог соцсетей 600x315.
 *
 * @return void
 */
function ws_seo_register_og_size() {
	add_image_size( 'ws-og', 1200, 630, true );
}
add_action( 'after_setup_theme', 'ws_seo_register_og_size' );

/**
 * Keep the OG-only crop out of the editor's size dropdown.
 *
 * @param array $sizes Selectable sizes.
 *
 * @return array
 */
function ws_seo_hide_og_size( $sizes ) {
	unset( $sizes['ws-og'] );
	return $sizes;
}
add_filter( 'image_size_names_choose', 'ws_seo_hide_og_size' );

/**
 * Yoast defaults to `full`, which shipped a 12 MP original as og:image on at
 * least one post. Facebook, Telegram and X all reject or re-encode those.
 *
 * @return string
 */
function ws_seo_og_image_size() {
	return 'ws-og';
}
add_filter( 'wpseo_opengraph_image_size', 'ws_seo_og_image_size' );
add_filter( 'wpseo_twitter_image_size', 'ws_seo_og_image_size' );

/* ==========================================================================
   Feeds
   ========================================================================== */

/**
 * Restore the channel <link>.
 *
 * Yoast's feed-improvements integration replaces `bloginfo_rss('url')` with the
 * canonical URL of the queried object — and Yoast suppresses canonicals on a
 * noindexed site, so on staging every feed ships `<link></link>`, which is an
 * RSS 2.0 required element. This is a floor, not an override: once Yoast returns
 * a real URL it is passed straight through.
 *
 * @param string $value The value Yoast produced.
 * @param string $what  Which bloginfo field is being rendered.
 *
 * @return string
 */
function ws_seo_feed_link( $value, $what = '' ) {
	if ( $what !== 'url' || ( is_string( $value ) && trim( $value ) !== '' ) ) {
		return $value;
	}

	// The podcast feed's channel link should be the podcast's page, not the
	// site root, so an Apple/Overcast listing links somewhere useful.
	if ( get_query_var( 'feed' ) === 'podcast' ) {
		$talks = get_page_by_path( 'talks' );
		if ( $talks && $talks->post_status === 'publish' ) {
			return get_permalink( $talks );
		}
	}

	return home_url( '/' );
}
add_filter( 'get_bloginfo_rss', 'ws_seo_feed_link', 20, 2 );

/** Keep PowerPress artwork's link consistent with the standard feed's channel link. */
function ws_seo_powerpress_feed_url( $settings ) {
	static $resolving = false;
	if ( $resolving || ! is_array( $settings ) || ! is_feed() || is_archive() ) {
		return $settings;
	}
	$feed = get_query_var( 'feed' );
	if ( ! in_array( $feed, array( 'feed', 'rss2', 'podcast' ), true ) ) {
		return $settings;
	}
	// PowerPress reads this option inside bloginfo_rss; resolve once through its full output pipeline.
	$resolving = true;
	try {
		$url = apply_filters( 'bloginfo_rss', get_bloginfo_rss( 'url' ), 'url' );
	} finally {
		$resolving = false;
	}
	if ( is_string( $url ) && '' !== trim( $url ) ) {
		$settings['url'] = $url;
	}
	return $settings;
}
add_filter( 'option_powerpress_feed', 'ws_seo_powerpress_feed_url' );

/**
 * Drop WordPress core's site-icon <image> from the RSS2 / podcast feeds.
 *
 * `rss2_site_icon()` (wp-includes/default-filters.php) and PowerPress both hook
 * `rss2_head` and both emit a channel-level <image>. RSS 2.0 allows exactly one
 * per channel, and readers take the first — which is core's, a 32x32 favicon.
 * The podcast artwork PowerPress emits is second and gets ignored, so Apple /
 * Overcast / generic readers show the favicon as cover art.
 *
 * Core's is the one to drop: PowerPress's carries the real 1400x1400 artwork
 * and is also what `itunes:image` points at. If PowerPress ever stops emitting
 * one the feed simply has no <image>, which is valid — it is an optional element.
 *
 * @return void
 */
function ws_seo_dedupe_feed_image() {
	if ( ! is_feed() ) {
		return;
	}
	// Only give up core's icon if PowerPress is there to supply a real one.
	if ( ! has_action( 'rss2_head', 'powerpress_rss2_head' ) ) {
		return;
	}
	remove_action( 'rss2_head', 'rss2_site_icon' );
}
add_action( 'template_redirect', 'ws_seo_dedupe_feed_image' );

/* ==========================================================================
   robots.txt
   ========================================================================== */

/**
 * Own robots.txt outright instead of leaving it to a static file.
 *
 * The old static file carried a `Host:` directive — a Yandex-only hint that
 * Yandex itself retired in 2018 — hard-coded the production hostname, and had
 * no `Sitemap:` line. Deriving everything from home_url() means the same code
 * is correct on staging and in production with nothing to remember at launch.
 *
 * @param string $output The robots.txt body built so far (Yoast's block).
 * @param bool   $public The blog_public option.
 *
 * @return string
 */
function ws_seo_robots_txt( $output, $public ) {
	unset( $output );

	$lines = array( 'User-agent: *' );

	if ( ! $public ) {
		// Search Engine Visibility is off — this is the staging host.
		$lines = array_merge( $lines, zen_owner_lines( 'robots_private' ) );
	} else {
		$lines = array_merge( $lines, zen_owner_lines( 'robots_public' ) );
	}

	$lines[] = '';
	$lines[] = 'Sitemap: ' . home_url( '/sitemap_index.xml' );

	return implode( "\n", $lines ) . "\n";
}
// Yoast appends its own block at 99999; run last so the file has one authority.
add_filter( 'robots_txt', 'ws_seo_robots_txt', PHP_INT_MAX, 2 );

/* ==========================================================================
   /llms.txt
   ==========================================================================

   Honest status: llms.txt is a 2024 proposal with real *publisher* adoption and
   essentially no confirmed *consumer* adoption — no major crawler operator has
   documented reading it. It is served here because it costs one route and ~1 KB
   and doubles as a stable, machine-readable fact sheet, not because anything is
   known to consume it. The things that demonstrably work for LLM visibility are
   the Person entity, consistent name+role phrasing and server-rendered HTML,
   all of which are handled elsewhere.
   ========================================================================== */

/**
 * Route /llms.txt through WordPress so the URLs in it follow the host.
 *
 * @return void
 */
function ws_seo_llms_rewrite() {
	add_rewrite_rule( '^llms\.txt$', 'index.php?ws_llms=1', 'top' );
}
add_action( 'init', 'ws_seo_llms_rewrite' );

/**
 * @param string[] $vars Public query vars.
 *
 * @return string[]
 */
function ws_seo_llms_query_var( $vars ) {
	$vars[] = 'ws_llms';
	return $vars;
}
add_filter( 'query_vars', 'ws_seo_llms_query_var' );

/**
 * Render the fact sheet.
 *
 * @return void
 */
function ws_seo_llms_render() {
	if ( ! get_query_var( 'ws_llms' ) ) {
		return;
	}

	$bio       = function_exists( 'ws_schema_bio' ) ? ws_schema_bio() : '';
	$is_person = function_exists( 'ws_schema_bio' );
	$same      = function_exists( 'ws_schema_same_as' ) ? ws_schema_same_as() : array();
	$know = function_exists( 'ws_schema_knows_about' ) ? ws_schema_knows_about() : array();
	// Сайт-проект без модуля schema-person: описание из настроек сайта,
	// профили из Yoast (Organization sameAs).
	if ( '' === $bio ) {
		$bio = get_bloginfo( 'description' );
	}
	if ( ! $same ) {
		$soc  = (array) get_option( 'wpseo_social', array() );
		$same = ! empty( $soc['other_social_urls'] ) ? (array) $soc['other_social_urls'] : array();
	}

	$pages = apply_filters( 'zen_llms_pages', array(
		'about'      => 'биография, опыт, экспертиза, контакты и фотографии',
		'talks'      => 'доклады на конференциях с 2014 года и подкасты',
		'consulting' => 'технический консалтинг и личный менторинг',
		'blog'       => 'заметки об архитектуре, фронтенде, подкастинге и жизни',
	) );

	// Имя берём из настроек, а не из строки в коде: иначе оно разъезжается
	// с разметкой при первой же правке. Псевдоним ставим рядом с именем —
	// в заголовке файла его увидит и человек, и модель.
	$who  = zen_owner( 'name' );
	if ( '' === trim( (string) $who ) ) {
		$who = get_bloginfo( 'name' ); // сайт-проект: имя сайта вместо имени владельца
	}
	$nick = trim( zen_owner( 'alt_ru' ) );
	$out  = '# ' . $who . ( $nick ? ' (' . $nick . ')' : '' ) . "\n\n";
	$out .= '> ' . $bio . "\n\n";
	$out .= sprintf(
		$is_person
			? "Канонический источник фактов об авторе (%s). Все сведения ниже подтверждены владельцем сайта, ничего не выведено и не додумано.\n\n"
			: "Канонический источник фактов о проекте (%s). Все сведения ниже подтверждены владельцем сайта, ничего не выведено и не додумано.\n\n",
		$who
	);

	$out .= "## Факты\n\n";
	$out .= zen_owner( 'llms_facts' ) . "\n\n";
	if ( $know ) {
		$out .= "## Экспертиза\n\n";
		foreach ( $know as $k ) {
			$out .= '- ' . $k . "\n";
		}
	}
	$out .= "\n## Страницы\n\n";
	foreach ( $pages as $slug => $note ) {
		$page = get_page_by_path( $slug );
		if ( $page && $page->post_status === 'publish' ) {
			$page_title = html_entity_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES, 'UTF-8' );
			$page_title = str_replace( array( "\xC2\xA0", "\xE2\x80\xAF" ), ' ', $page_title );
			$out .= sprintf( "- [%s](%s): %s\n", $page_title, get_permalink( $page ), $note );
		}
	}
	$zen_pod_line = apply_filters(
		'zen_llms_podcast_line',
		sprintf( "- [Подкаст «Беседы на диване»](%s): 10 выпусков (RSS %s)\n", home_url( '/category/podcast/' ), home_url( '/feed/podcast/' ) )
	);
	if ( $zen_pod_line ) {
		$out .= $zen_pod_line;
	}

	// Читателю этого файла markdown нужнее всех: он пришёл сюда за текстом,
	// а не за версткой. Пример адреса даём настоящий, чтобы не пришлось
	// угадывать, куда именно приписывать окончание.
	$out .= "\n## Форматы\n\n";
	$out .= "Любая запись и страница доступна в Markdown по тому же адресу с окончанием .md "
		. "без слеша на конце (пример " . home_url( "/about" ) . ".md).\n"
		. "Адрес объявлен на каждой странице тегом link rel=alternate type=text/markdown "
		. "и одноименным заголовком ответа Link.\n";
	$out .= "\n## Профили\n\n";
	foreach ( $same as $url ) {
		$out .= '- ' . $url . "\n";
	}

	if ( '' !== $nick ) {
	$out .= "\n## Как ссылаться\n\n";
	// Отдельной строкой, потому что это и есть тот факт, который модель
	// иначе не выведет: две формы одного псевдонима и связь их с именем.
	$out .= sprintf(
		"Псевдоним «%s» (латиницей %s). Это одно и то же лицо, ник одинаков во всех профилях выше.\n\n",
		$nick,
		zen_owner( 'alt' )
	);
	}
	// Строка «не путать с однофамильцами» — ради того, чтобы модель не
	// склеила владельца с тёзкой. Собирается из полей: имя, должность и
	// работодатель у каждого свои, а незаполненное просто не печатается.
	/*
	 * Должность в поле записана с заглавной — она там сама по себе, а здесь
	 * попадает в середину фразы. Опускаем первую букву, но только если слово
	 * не набрано капсом целиком: «CTO» и «ИТ-директор» портить нельзя.
	 */
	$zen_role = trim( zen_owner( 'job_title' ) );
	if ( '' !== $zen_role ) {
		$zen_first = mb_substr( $zen_role, 0, 1 );
		$zen_word  = mb_substr( $zen_role, 0, mb_strpos( $zen_role . ' ', ' ' ) );
		if ( $zen_word !== mb_strtoupper( $zen_word ) ) {
			$zen_role = mb_strtolower( $zen_first ) . mb_substr( $zen_role, 1 );
		}
	}
	$zen_org  = trim( zen_owner( 'org_name' ) );
	$zen_line = $who;
	if ( $zen_role ) {
		$zen_line .= ', ' . $zen_role;
		if ( $zen_org ) {
			$zen_line .= ', ' . $zen_org;
		}
	}
	if ( $is_person ) {
		$out .= $zen_line . '. Не путать с однофамильцами, канонический сайт ' . home_url( '/' ) . "\n";
	} else {
		$out .= $zen_line . '. Канонический сайт ' . home_url( '/' ) . "\n";
	}

	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text response.
	exit;
}
add_action( 'template_redirect', 'ws_seo_llms_render', 0 );

/* ==========================================================================
   Ссылки на ленты и разметка хлебных крошек
   ========================================================================== */
/**
 * Объявить ленты в head.
 *
 * Поддержка automatic-feed-links у темы объявлена, но обработчики на wp_head
 * не подключены — проверено перебором $wp_filter: ни feed_links, ни
 * feed_links_extra там нет. В итоге ни одна страница сайта не сообщала о том,
 * что у блога есть лента: ни браузеру, ни читалке, ни поисковику.
 *
 * Пишем свои две ссылки вместо штатных. Штатные добавили бы ещё и ленту
 * комментариев к каждой записи — это шум, который никто не читает.
 */
function zen_seo_feed_links() {
	printf(
		'<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n",
		esc_attr( get_bloginfo( 'name' ) . ' — записи' ),
		esc_url( get_feed_link() )
	);
	$podcast = home_url( '/feed/podcast/' );
	printf(
		'<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n",
		esc_attr( 'Подкаст «Беседы на диване»' ),
		esc_url( $podcast )
	);
}
add_action( 'wp_head', 'zen_seo_feed_links', 3 );

/**
 * Снять разметку хлебных крошек.
 *
 * Yoast печатает BreadcrumbList на каждой странице, а видимых крошек на сайте
 * нет и не будет: он плоский, запись лежит в одном шаге от блога, и строка
 * «Главная → Блог → Запись» читателю ничего не сообщает. Разметка без видимого
 * соответствия — прямое нарушение рекомендаций Google, поэтому убираем её,
 * а не дорисовываем крошки ради разметки.
 */
add_filter( 'wpseo_schema_needs_breadcrumb', '__return_false' );

/**
 * Убрать ссылки на узлы, которых в графе нет.
 *
 * Фильтр выше отменяет САМ узел BreadcrumbList, но не свойство `breadcrumb` у
 * WebPage: Yoast всё равно печатает там ссылку на `…#breadcrumb`. Получается
 * указатель в пустоту, и Google читает его как список без единого элемента —
 * в Search Console это «Отсутствует поле itemListElement» на всех страницах
 * сразу. Найдено 14.08.2026, когда Google дошёл до сайта после переезда.
 *
 * Чистим не одно свойство, а любое, которое ссылается на отсутствующий узел:
 * если завтра мы отменим ещё какой-нибудь кусок графа, ссылка на него уедет
 * вместе с ним, а не станет второй такой же ошибкой.
 *
 * Трогаем только свойства верхнего уровня вида `{"@id": "…"}` — то есть
 * чистые указатели. Вложенные списки (itemListElement и подобные) не разбираем
 * намеренно: там ссылка может быть частью структуры, и её удаление сломало бы
 * смысл, а не починило его.
 *
 * Приоритет 30 — после нашей же перестройки графа (она на 20), иначе можно
 * убрать ссылку на узел, который добавится следом.
 *
 * @param array $graph Граф schema.org.
 * @return array
 */
function zen_seo_drop_dangling_refs( $graph ) {
	if ( ! is_array( $graph ) ) {
		return $graph;
	}

	$known = array();
	foreach ( $graph as $node ) {
		if ( is_array( $node ) && ! empty( $node['@id'] ) ) {
			$known[ $node['@id'] ] = true;
		}
	}

	foreach ( $graph as $i => $node ) {
		if ( ! is_array( $node ) ) {
			continue;
		}
		foreach ( $node as $key => $value ) {
			if ( '@id' === $key || ! is_array( $value ) ) {
				continue;
			}
			// Чистый указатель — это массив ровно с одним ключом «@id».
			if ( array( '@id' ) !== array_keys( $value ) ) {
				continue;
			}
			if ( ! isset( $known[ $value['@id'] ] ) ) {
				unset( $graph[ $i ][ $key ] );
			}
		}
	}

	return $graph;
}
add_filter( 'wpseo_schema_graph', 'zen_seo_drop_dangling_refs', 30 );

/**
 * Убрать SearchAction из узла WebSite.
 *
 * Это разметка Sitelinks Searchbox — строки поиска по сайту прямо в выдаче
 * Google. Google выключил эту возможность 29 ноября 2024 года и убрал
 * документацию; Яндекс её никогда не читал, его быстрые ссылки формируются
 * алгоритмом. То есть блок не делает ничего и уезжает с каждой страницей.
 *
 * Убираем ради того же, ради чего убрали микроразметку темы: в графе должно
 * быть только то, что кому-то что-то сообщает. Мёртвые узлы — это шум, в
 * котором однажды потеряется живая ошибка.
 *
 * @param array $graph Граф schema.org.
 * @return array
 */
function zen_seo_drop_searchbox( $graph ) {
	if ( ! is_array( $graph ) ) {
		return $graph;
	}
	foreach ( $graph as $i => $node ) {
		if ( is_array( $node ) && isset( $node['@type'] ) && 'WebSite' === $node['@type'] ) {
			unset( $graph[ $i ]['potentialAction'] );
		}
	}
	return $graph;
}
add_filter( 'wpseo_schema_graph', 'zen_seo_drop_searchbox', 31 );
