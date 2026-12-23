<?php
/**
 * Markdown-версия страниц: тот же адрес с окончанием .md
 *
 * Зачем. Агенты и модели читают страницу ради текста, а получают разметку
 * темы: меню, подвал, переключатель тем, скрипты. Markdown отдаёт то же
 * содержимое в несколько раз компактнее и без разбора HTML на их стороне.
 *
 * Почему адресами, а не заголовком Accept. Согласование по Accept выглядит
 * изящнее, но на этом сайте опасно: ключ кэша nginx собран без учёта Accept,
 * и первый же агент, попросивший text/markdown, положил бы в кэш markdown
 * под обычным адресом — дальше его получали бы все посетители. Отдельный
 * адрес кэшируется отдельно и такой возможности не создаёт. Та же ловушка
 * была с WebP, там она решена на уровне nginx.
 *
 * Что отдаём: заголовок, дату, адрес оригинала, рубрики — и текст записи,
 * пропущенный через the_content, то есть уже с раскрытыми блоками и
 * шорткодами. Плееры превращаются в ссылки: проигрывать их всё равно некому.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Типы записей, у которых есть markdown-версия. По умолчанию post и page. */
function zen_md_post_types() {
	return (array) apply_filters( 'zen_markdown_post_types', array( 'post', 'page' ) );
}


/** Сколько держать готовый markdown. Ключ включает дату правки записи. */
defined( 'ZEN_MD_TTL' ) || define( 'ZEN_MD_TTL', (int) zen_setting( 'md_ttl' ) * HOUR_IN_SECONDS );

/**
 * Правило адреса.
 *
 * Ловим любой путь, оканчивающийся на .md, и кладём его в запрос целиком —
 * разбираться, какая это запись, будем через url_to_postid(), который знает
 * про все виды постоянных ссылок. Своя разборка пути сломалась бы на первой
 * же нестандартной структуре.
 */
function zen_md_rewrite() {
	add_rewrite_rule( '^(.+)\.md$', 'index.php?zen_md=$matches[1]', 'top' );
}
add_action( 'init', 'zen_md_rewrite' );

/** Свой параметр запроса. */
function zen_md_query_var( $vars ) {
	$vars[] = 'zen_md';
	return $vars;
}
add_filter( 'query_vars', 'zen_md_query_var' );

/**
 * Отдать markdown.
 *
 * Работаем на template_redirect с нулевым приоритетом: до того, как WordPress
 * начнёт выбирать шаблон и что-либо печатать.
 */
function zen_md_render() {
	$path = get_query_var( 'zen_md' );
	if ( '' === $path || null === $path ) {
		return;
	}

	// Главная может быть лентой posts без page_on_front: queried object тогда
	// случайно указывает на последнюю запись, а не на содержимое front-page.php.
	if ( 'index' === trim( $path, '/' ) ) {
		$front = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		if ( $front && '' !== (string) $front->post_password ) {
			zen_md_forbidden();
		}
		zen_md_send( zen_md_build_front(), home_url( '/' ) );
	}

	$id = url_to_postid( home_url( '/' . ltrim( $path, '/' ) . '/' ) );
	if ( ! $id ) {
		$id = url_to_postid( home_url( '/' . ltrim( $path, '/' ) ) );
	}
	// url_to_postid() не резолвит произвольные CPT (у uwebdesign выпуски —
	// CPT videos с адресами в корне) — добираем по слагу среди разрешённых типов.
	if ( ! $id ) {
		$zen_md_maybe = get_page_by_path( trim( $path, '/' ), OBJECT, zen_md_post_types() );
		if ( $zen_md_maybe instanceof WP_Post ) {
			$id = (int) $zen_md_maybe->ID;
		}
	}

	// Страница записей — не запись, а архив: url_to_postid() возвращает для неё
	// ноль, и без этой ветки /blog.md отдавал бы 404. Отдаём оглавление: агенту
	// список из сорока адресов с датами полезнее, чем пустая страница.
	$blog_id = (int) get_option( 'page_for_posts' );
	if ( ! $id && $blog_id ) {
		$blog_path = trim( (string) wp_make_link_relative( get_permalink( $blog_id ) ), '/' );
		if ( $blog_path === trim( $path, '/' ) ) {
			$id = $blog_id;
		}
	}

	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, zen_md_post_types(), true ) ) {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo "404 — такой страницы нет.\n";
		exit;
	}

	if ( '' !== (string) $post->post_password ) {
		zen_md_forbidden();
	}

	$md = ( $blog_id === (int) $post->ID ) ? zen_md_build_index( $blog_id ) : zen_md_cached( $post );

	zen_md_send( $md, get_permalink( $post ) );
}

/**
 * Отдать готовый markdown и закончить запрос.
 *
 * @param string $md        Текст.
 * @param string $canonical Адрес оригинала.
 */
function zen_md_send( $md, $canonical ) {
	status_header( 200 );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' ); // Дубликат содержимого: в индексе нужен HTML.
	/*
	 * Обратная ссылка — alternate, а НЕ canonical.
	 *
	 * Раньше здесь стоял canonical, и это было противоречие: одним заголовком
	 * мы просим не индексировать страницу, другим — считать её тем же самым,
	 * что HTML-версия. Канонический адрес объединяет сигналы двух адресов в
	 * один, и вместе с ними на цель способен переехать noindex. Целью здесь
	 * выступает настоящая страница записи — то есть в худшем случае мы своими
	 * руками просили бы выкинуть её из выдачи.
	 *
	 * alternate выражает ровно то, что нужно: «то же содержимое в другом
	 * виде», — не трогая индексацию. Направление, которое читают поисковики,
	 * и так объявлено на HTML-странице встречной ссылкой.
	 */
	header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="alternate"; type="text/html"' );
	echo $md; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text response.
	exit;
}

function zen_md_forbidden() {
	status_header( 403 );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo "403 — защищённая страница доступна только в HTML.\n";
	exit;
}

/** Главная: собственный шаблон, статическая страница или обычная лента. */
function zen_md_build_front() {
	$custom = apply_filters( 'zen_markdown_front_content', '' );
	if ( is_string( $custom ) && '' !== trim( $custom ) ) {
		return $custom;
	}
	if ( 'page' === get_option( 'show_on_front' ) ) {
		$front = (int) get_option( 'page_on_front' );
		$post  = $front ? get_post( $front ) : null;
		if ( $post && 'publish' === $post->post_status ) {
			return zen_md_cached( $post );
		}
	}
	return zen_md_build_index( 0 );
}

/**
 * Оглавление блога: все записи с датами, адресами и кратким описанием.
 *
 * @param int $blog_id Идентификатор страницы записей.
 * @return string
 */
function zen_md_build_index( $blog_id ) {
	$title = $blog_id ? get_the_title( $blog_id ) : get_bloginfo( 'name' );
	$url   = $blog_id ? get_permalink( $blog_id ) : home_url( '/' );
	$out   = '# ' . zen_md_text( $title ) . "\n\n";
	if ( ! $blog_id && get_bloginfo( 'description' ) ) {
		$out .= '> ' . zen_md_text( get_bloginfo( 'description' ) ) . "\n\n";
	}
	$out .= '- Адрес: ' . $url . "\n";
	$out .= '- Лента: ' . get_feed_link() . "\n\n";
	$out .= "Оглавление блога. У каждой записи есть markdown-версия: тот же адрес с окончанием .md\n\n---\n\n";

	$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1 ) );
	$out  .= '## Записи: ' . count( $posts ) . "\n\n";
	foreach ( $posts as $p ) {
		$cats = wp_get_post_terms( $p->ID, 'category', array( 'fields' => 'names' ) );
		$out .= sprintf(
			"- **[%s](%s)** — %s%s  \n  %s  \n  markdown: %s\n",
			zen_md_text( get_the_title( $p ) ),
			get_permalink( $p ),
			get_the_date( 'Y-m-d', $p ),
			( ! is_wp_error( $cats ) && $cats ) ? ', ' . implode( ', ', $cats ) : '',
			zen_md_text( wp_strip_all_tags( get_the_excerpt( $p ) ) ),
			zen_md_url( $p )
		);
	}
	return $out;
}
add_action( 'template_redirect', 'zen_md_render', 0 );

/**
 * Собрать markdown записи целиком: шапка с фактами и текст.
 *
 * @param WP_Post $post Запись.
 * @return string
 */
function zen_md_build( $post ) {
	$cats = wp_get_post_terms( $post->ID, 'category', array( 'fields' => 'names' ) );

	$head  = '# ' . zen_md_text( get_the_title( $post ) ) . "\n\n";
	$head .= '> ' . zen_md_text( wp_strip_all_tags( get_the_excerpt( $post ) ) ) . "\n\n";
	$head .= '- Адрес: ' . get_permalink( $post ) . "\n";
	$head .= '- Опубликовано: ' . get_the_date( 'Y-m-d', $post ) . "\n";
	if ( $post->post_modified !== $post->post_date ) {
		$head .= '- Изменено: ' . get_the_modified_date( 'Y-m-d', $post ) . "\n";
	}
	if ( ! is_wp_error( $cats ) && $cats ) {
		$head .= '- Рубрики: ' . implode( ', ', $cats ) . "\n";
	}
	$head .= "\n---\n\n";

	// Через the_content, чтобы блоки и шорткоды уже были раскрыты.
	// Наши же фильтры вывода (названия плееров, заглушки) тут не мешают.
	$html = apply_filters( 'the_content', $post->post_content );

	return $head . zen_md_from_html( $html ) . "\n";
}

/** Экранировать то, что markdown принял бы за разметку. */
function zen_md_text( $s ) {
	$s = html_entity_decode( (string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '~\s+~u', ' ', $s ) );
}

/**
 * Перевести HTML в markdown.
 *
 * Обходим дерево, а не режем регулярками: вложенные списки, ссылки внутри
 * подписей и картинки внутри ссылок регуляркой не разбираются — проверено
 * на этом же сайте, где в текстах 2014 года встречается всё сразу.
 *
 * @param string $html Готовый HTML записи.
 * @return string
 */
function zen_md_from_html( $html ) {
	if ( '' === trim( $html ) ) {
		return '';
	}

	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?><div id="zen-md-root">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR );
	libxml_clear_errors();

	$root = $dom->getElementById( 'zen-md-root' );
	if ( ! $root ) {
		return zen_md_text( wp_strip_all_tags( $html ) );
	}

	$out = zen_md_walk( $root );
	$out = preg_replace( '~\n{3,}~', "\n\n", $out );
	return trim( $out );
}

/**
 * Рекурсивный обход узла.
 *
 * @param DOMNode $node Узел.
 * @return string
 */
function zen_md_walk( $node ) {
	$out = '';

	foreach ( $node->childNodes as $child ) {
		if ( XML_TEXT_NODE === $child->nodeType ) {
			$out .= preg_replace( '~\s+~u', ' ', $child->nodeValue );
			continue;
		}
		if ( XML_ELEMENT_NODE !== $child->nodeType ) {
			continue;
		}

		$tag   = strtolower( $child->nodeName );
		$inner = zen_md_walk( $child );

		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$out .= "\n\n" . str_repeat( '#', (int) substr( $tag, 1 ) ) . ' ' . trim( $inner ) . "\n\n";
				break;

			case 'p':
				$t = trim( $inner );
				if ( '' !== $t ) {
					$out .= "\n\n" . $t . "\n\n";
				}
				break;

			case 'br':
				$out .= "  \n";
				break;

			case 'strong':
			case 'b':
				$t = trim( $inner );
				$out .= '' === $t ? '' : '**' . $t . '**';
				break;

			case 'em':
			case 'i':
				$t = trim( $inner );
				$out .= '' === $t ? '' : '*' . $t . '*';
				break;

			case 'code':
				$out .= '`' . trim( $inner ) . '`';
				break;

			case 'pre':
				$out .= "\n\n```\n" . trim( $child->textContent ) . "\n```\n\n";
				break;

			case 'a':
				$href = $child->getAttribute( 'href' );
				$t    = trim( $inner );
				if ( '' === $t ) {
					$t = $href;
				}
				$out .= ( '' === $href ) ? $t : '[' . $t . '](' . $href . ')';
				break;

			case 'img':
				$alt = trim( $child->getAttribute( 'alt' ) );
				$src = $child->getAttribute( 'src' );
				$out .= '![' . $alt . '](' . $src . ')';
				break;

			case 'figure':
				$out .= "\n\n" . trim( $inner ) . "\n\n";
				break;

			case 'figcaption':
				$t = trim( $inner );
				$out .= '' === $t ? '' : "\n*" . $t . '*';
				break;

			case 'blockquote':
				$t = trim( $inner );
				$out .= "\n\n> " . str_replace( "\n", "\n> ", $t ) . "\n\n";
				break;

			case 'ul':
			case 'ol':
				$out .= "\n" . zen_md_list( $child, $tag ) . "\n";
				break;

			case 'li': // Обрабатывается в zen_md_list, сюда попадает только вне списка.
				$out .= "\n- " . trim( $inner );
				break;

			case 'hr':
				$out .= "\n\n---\n\n";
				break;

			case 'iframe':
				// Плеер проигрывать некому: отдаём адрес и название, если оно есть.
				$src   = $child->getAttribute( 'src' );
				$title = trim( $child->getAttribute( 'title' ) );
				if ( $src ) {
					$out .= "\n\n[" . ( $title ? $title : 'Встроенное содержимое' ) . '](' . $src . ")\n\n";
				}
				break;

			case 'table':
				$out .= "\n\n" . zen_md_table( $child ) . "\n\n";
				break;

			case 'script':
			case 'style':
			case 'noscript':
				break;

			default:
				$out .= $inner;
		}
	}

	return $out;
}

/**
 * Список с учётом вложенности.
 *
 * @param DOMElement $el  Узел ul или ol.
 * @param string     $tag Имя тега.
 * @param int        $depth Уровень вложенности.
 * @return string
 */
function zen_md_list( $el, $tag, $depth = 0 ) {
	$out = '';
	$n   = 1;
	$pad = str_repeat( '  ', $depth );

	foreach ( $el->childNodes as $li ) {
		if ( XML_ELEMENT_NODE !== $li->nodeType || 'li' !== strtolower( $li->nodeName ) ) {
			continue;
		}
		$marker = ( 'ol' === $tag ) ? ( $n . '. ' ) : '- ';
		$nested = '';
		foreach ( $li->childNodes as $sub ) {
			if ( XML_ELEMENT_NODE === $sub->nodeType && in_array( strtolower( $sub->nodeName ), array( 'ul', 'ol' ), true ) ) {
				$nested .= "\n" . zen_md_list( $sub, strtolower( $sub->nodeName ), $depth + 1 );
				$sub->parentNode->removeChild( $sub );
			}
		}
		$text = trim( preg_replace( '~\s+~u', ' ', zen_md_walk( $li ) ) );
		$out .= $pad . $marker . $text . $nested . "\n";
		$n++;
	}

	return $out;
}

/**
 * Таблица. Разметка markdown требует шапку, поэтому первую строку берём за неё.
 *
 * @param DOMElement $el Узел table.
 * @return string
 */
function zen_md_table( $el ) {
	$rows = array();
	foreach ( $el->getElementsByTagName( 'tr' ) as $tr ) {
		$cells = array();
		foreach ( $tr->childNodes as $td ) {
			if ( XML_ELEMENT_NODE === $td->nodeType && in_array( strtolower( $td->nodeName ), array( 'td', 'th' ), true ) ) {
				$cells[] = trim( preg_replace( '~\s+~u', ' ', zen_md_walk( $td ) ) );
			}
		}
		if ( $cells ) {
			$rows[] = $cells;
		}
	}
	if ( ! $rows ) {
		return '';
	}

	$head = array_shift( $rows );
	$out  = '| ' . implode( ' | ', $head ) . " |\n";
	$out .= '| ' . implode( ' | ', array_fill( 0, count( $head ), '---' ) ) . " |\n";
	foreach ( $rows as $r ) {
		$r = array_pad( $r, count( $head ), '' );
		$out .= '| ' . implode( ' | ', array_slice( $r, 0, count( $head ) ) ) . " |\n";
	}
	return $out;
}

/**
 * Адрес markdown-версии записи.
 *
 * @param int|WP_Post $post Запись.
 * @return string
 */
function zen_md_url( $post ) {
	$post = get_post( $post );
	if ( ! $post || '' !== (string) $post->post_password ) {
		return '';
	}
	$link = get_permalink( $post );
	if ( ! $link ) {
		return '';
	}
	/*
	 * У главной страницы постоянная ссылка — корень сайта, и общее правило
	 * «отрезать слэш, дописать .md» давало «https://websanya.ru.md»: другой
	 * домен, а не другой файл. Поэтому у неё имя фиксированное — index.md,
	 * его же ждёт агент, если станет угадывать.
	 */
	$front = (int) get_option( 'page_on_front' );
	$id    = $post instanceof WP_Post ? $post->ID : (int) $post;
	if ( $front && $front === $id ) {
		return home_url( '/index.md' );
	}
	return untrailingslashit( $link ) . '.md';
}

/** URL текущего HTML, а не записи, случайно выбранной основным запросом. */
function zen_md_current_url() {
	if ( is_front_page() ) {
		$front = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		if ( $front && '' !== (string) $front->post_password ) {
			return '';
		}
		$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		// Пользовательский endpoint вроде /llms.txt может сохранить is_home.
		return untrailingslashit( (string) $path ) === untrailingslashit( (string) $home )
			? home_url( '/index.md' ) : '';
	}
	return is_singular( zen_md_post_types() ) ? zen_md_url( get_queried_object_id() ) : '';
}

function zen_md_head_link() {
	$url = zen_md_current_url();
	if ( $url ) {
		printf( '<link rel="alternate" type="text/markdown" href="%s" />' . "\n", esc_url( $url ) );
	}
}
add_action( 'wp_head', 'zen_md_head_link', 4 );

/** Тот же адрес заголовком ответа. */
function zen_md_send_header( $headers ) {
	$url = zen_md_current_url();
	if ( $url ) {
		$headers['Link'] = '<' . $url . '>; rel="alternate"; type="text/markdown"';
	}
	return $headers;
}
add_filter( 'wp_headers', 'zen_md_send_header' );

/* ==========================================================================
   Готовность к запросу: сборка при сохранении, а не при первом обращении
   ========================================================================== */
/**
 * Имя транзиента для записи.
 *
 * Без хэша от даты правки: мы сами сбрасываем его на сохранении, а хэш
 * оставлял бы в таблице опций по транзиенту на каждую редакцию — они живут
 * до истечения срока и никем не убираются.
 *
 * @param int $id Идентификатор записи.
 * @return string
 */
function zen_md_key( $id ) {
	return 'zen_md_' . (int) $id;
}

/**
 * Взять из кэша или собрать.
 *
 * @param WP_Post $post Запись.
 * @return string
 */
function zen_md_cached( $post ) {
	$key = zen_md_key( $post->ID );
	if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
		delete_transient( $key );
		return '';
	}
	$md  = get_transient( $key );
	if ( false === $md ) {
		$md = zen_md_build( $post );
		set_transient( $key, $md, ZEN_MD_TTL );
	}
	return $md;
}

/**
 * Пересобрать markdown сразу после сохранения записи.
 *
 * Без этого первый после правки запрос к .md платил бы за полную сборку:
 * прогон the_content со всеми фильтрами и обход дерева. Тут это происходит
 * в админке, где лишние сто миллисекунд никому не мешают, и к моменту, когда
 * придёт агент, ответ уже готов.
 *
 * Черновики, автосохранения и ревизии пропускаем: у них нет публичного адреса.
 * Снятие с публикации тоже обрабатываем — просто чистим, не собирая заново.
 *
 * @param int     $post_id Идентификатор.
 * @param WP_Post $post    Запись.
 */
function zen_md_refresh( $post_id, $post = null ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	$post = $post ? $post : get_post( $post_id );
	if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, zen_md_post_types(), true ) ) {
		return;
	}

	delete_transient( zen_md_key( $post->ID ) );

	if ( 'publish' !== $post->post_status ) {
		return; // Сняли с публикации — .md отдаст 404, собирать нечего.
	}

	// Оглавление блога перечисляет все записи: любая правка его меняет.
	$blog_id = (int) get_option( 'page_for_posts' );
	if ( $blog_id ) {
		delete_transient( zen_md_key( $blog_id ) );
	}

	zen_md_cached( $post );
}
add_action( 'save_post', 'zen_md_refresh', 20, 2 );
add_action( 'edit_attachment', 'zen_md_refresh', 20 );

/**
 * Убрать за удалённой записью.
 *
 * @param int $post_id Идентификатор.
 */
function zen_md_forget( $post_id ) {
	delete_transient( zen_md_key( $post_id ) );
	$blog_id = (int) get_option( 'page_for_posts' );
	if ( $blog_id ) {
		delete_transient( zen_md_key( $blog_id ) );
	}
}
add_action( 'before_delete_post', 'zen_md_forget' );
add_action( 'trashed_post', 'zen_md_forget' );

/**
 * Собрать всё разом.
 *
 * Нужно после массовых правок и после переезда: транзиенты в дамп попадают,
 * но адреса внутри них останутся старыми. Вызывается руками:
 * wp eval 'print_r( zen_md_build_all() );'
 *
 * @return array Сколько собрано и сколько пропущено.
 */
function zen_md_build_all() {
	$ids  = get_posts( array(
		'post_type'   => zen_md_post_types(),
		'post_status' => 'publish',
		'numberposts' => -1,
		'fields'      => 'ids',
	) );
	$done = 0;
	foreach ( $ids as $id ) {
		delete_transient( zen_md_key( $id ) );
		$p = get_post( $id );
		if ( $p ) {
			zen_md_cached( $p );
			$done++;
		}
	}
	$blog_id = (int) get_option( 'page_for_posts' );
	if ( $blog_id ) {
		delete_transient( zen_md_key( $blog_id ) );
	}
	return array( 'собрано' => $done, 'всего' => count( $ids ) );
}
