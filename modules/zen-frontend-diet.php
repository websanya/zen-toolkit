<?php
/**
 * Plugin Name: Zen Frontend Diet
 * Description: Убирает запросы, которые страница делает зря: YouTube-плеер до клика, comment-reply без комментариев, отдельный файл fonts.css, легаси-ссылки в head.
 * Version: 1.0.0
 *
 * Живет в mu-plugins, а не в functions.php, чтобы не пересекаться с другими
 * правками темы. Ничего в теме не меняется.
 *
 * @package kadence-zen
 */

defined( 'ABSPATH' ) || exit;

/* ==========================================================================
   1. YouTube — плеер грузится по клику, а не вместе со страницей
   --------------------------------------------------------------------------
   kadence_zen_yt_markup() отдает <iframe src="https://www.youtube-nocookie.com/…"
   с loading="lazy". Порог ленивой загрузки в Chrome — несколько экранов, и на
   посте обычной длины видео попадает в него сразу. Замерено на
   /podcast-10-couch-talks-lake-house/ (CDP, Target.setAutoAttach, чтобы видеть
   запросы внутри OOPIF):

     desktop: 30 запросов / 1930 КБ, из них 12 / 1120 КБ — youtube-nocookie.com,
              i.ytimg.com, www.google.com, fonts.gstatic.com; load 3997 мс
     mobile:  31 запроса / 680 КБ, из них 14 / 417 КБ; load 1129 мс

   То есть страница, которую владелец хочет видеть «как статическую», тянет
   больше мегабайта чужого JS с четырех доменов до того, как посетитель хоть
   раз нажал play. Из России эти домены еще и отвечают через раз.

   Здесь iframe заменяется настоящей ссылкой на youtube.com (работает без JS),
   а JS подменяет ее на iframe по клику. Коробка 16:9 уже задана в
   .zen-embed__frame, поэтому подмена не двигает верстку — CLS не растет.
   ========================================================================== */

/**
 * Найти в разметке айфрейм, который построил kadence_zen_yt_markup().
 *
 * @param string $html HTML записи.
 * @return string
 */
function zen_diet_yt_facade( $html ) {
	// В ленте подкаста и в админке контент должен остаться как был.
	if ( is_feed() || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $html;
	}
	if ( false === stripos( $html, 'zen-embed__iframe' ) ) {
		return $html;
	}

	return preg_replace_callback(
		'~<iframe\b([^>]*\bclass="zen-embed__iframe"[^>]*)>\s*</iframe>~i',
		static function ( $m ) {
			$attrs = $m[1];
			if ( ! preg_match( '~\bdata-zen-yt="([A-Za-z0-9_-]+)"~', $attrs, $vid ) ) {
				return $m[0];
			}
			if ( ! preg_match( '~\bsrc="([^"]+)"~', $attrs, $src ) ) {
				return $m[0];
			}
			$id    = $vid[1];
			$embed = html_entity_decode( $src[1], ENT_QUOTES, 'UTF-8' );

			// Ссылка ведет на обычный watch-адрес: без JS клик просто уходит
			// на YouTube, как это было бы у любой другой внешней ссылки.
			$watch = 'https://www.youtube.com/watch?v=' . rawurlencode( $id );
			$start = 0;
			if ( preg_match( '~[?&]start=(\d+)~', $embed, $s ) ) {
				$start  = (int) $s[1];
				$watch .= '&t=' . $start;
			}

			zen_diet_yt_seen( true );

			return sprintf(
				'<a class="zen-embed__poster" href="%1$s" data-zen-yt="%2$s" data-zen-yt-src="%3$s"' .
				' rel="noopener" target="_blank">' .
				'<span class="zen-embed__play" aria-hidden="true"></span>' .
				'<span class="zen-embed__note">%4$s</span></a>',
				esc_url( $watch ),
				esc_attr( $id ),
				esc_attr( $embed ),
				esc_html__( 'Смотреть видео. Загрузится с YouTube по клику', 'kadence-zen' )
			);
		},
		$html
	);
}
// Приоритет 20: после kadence_zen_yt_normalise (9) и kadence_zen_prepend_player (12),
// то есть после того, как весь YouTube на странице уже приведен к одному виду.
add_filter( 'the_content', 'zen_diet_yt_facade', 20 );

/**
 * Флаг «на этой странице есть фасад» — чтобы инлайновый скрипт печатался
 * только там, где он нужен.
 *
 * @param bool $set Поднять флаг.
 * @return bool
 */
function zen_diet_yt_seen( $set = false ) {
	static $seen = false;
	if ( $set ) {
		$seen = true;
	}
	return $seen;
}

/** Styles belong in head, including embeds rendered after wp_head. */
function zen_diet_yt_css() {
	$css = '.entry-content a.zen-embed__poster:not(.wp-block-button__link):not(.wp-element-button)' .
		'{position:absolute;top:0;right:0;bottom:0;left:0;inset:0;display:flex;flex-direction:column;align-items:center;' .
		'justify-content:center;gap:14px;padding:16px;text-align:center;text-decoration:none;' .
		'border-bottom:0;color:var(--muted);background:var(--surface);font-size:14px;line-height:1.4;' .
		'transition:color .3s ease}' .
		'.entry-content a.zen-embed__poster:not(.wp-block-button__link):not(.wp-element-button):hover,' .
		'.entry-content a.zen-embed__poster:not(.wp-block-button__link):not(.wp-element-button):focus-visible' .
		'{color:var(--text);border-bottom:0}' .
		'.zen-embed__play{flex:none;width:56px;height:56px;border:1px solid currentColor;' .
		'border-radius:50%;position:relative}' .
		'.zen-embed__play::before{content:"";position:absolute;top:50%;left:50%;' .
		'transform:translate(-38%,-50%);border-style:solid;border-width:9px 0 9px 15px;' .
		'border-color:transparent transparent transparent currentColor}';

	$css .= '.zen-external-embed{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:1rem;padding:1.25rem;border:1px solid var(--rule);background:var(--surface);text-align:center}' .
		'.zen-external-embed:has(>iframe){display:block;padding:0;border:0;background:transparent}' .
		'.zen-external-frame{display:block;width:100%;border:0}' .
		'.zen-external-embed>iframe+a{display:block;margin-top:.5rem}' .
		'.zen-external-note{font-size:.875em;color:var(--muted)}';
	return '<style id="zen-embed-facade">' . $css . '</style>';
}
function zen_diet_embed_css_head() {
	if ( ! is_feed() ) {
		echo zen_diet_yt_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	}
}
add_action( 'wp_head', 'zen_diet_embed_css_head', 30 );

/** Preserve the original player as inert markup until the visitor requests it. */
function zen_diet_external_embeds( $html ) {
	if ( is_feed() || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $html;
	}
	$html = preg_replace_callback( '~<iframe\b[^>]*>\s*</iframe>~i', static function ( $match ) {
		$tags = new WP_HTML_Tag_Processor( $match[0] );
		if ( ! $tags->next_tag( 'IFRAME' ) ) { return $match[0]; }
		$src = $tags->get_attribute( 'src' );
		if ( ! is_string( $src ) || 'w.soundcloud.com' !== strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) ) ) {
			return $match[0];
		}
		zen_diet_external_seen( true );
		$height = max( 150, min( 500, (int) $tags->get_attribute( 'height' ) ) );
		$tags->remove_attribute( 'width' );
		$tags->add_class( 'zen-external-frame' );
		return sprintf(
			'<span class="zen-external-embed" style="min-height:%1$dpx"><button type="button" class="zen-external-load">%2$s</button><span class="zen-external-note">%3$s</span><a href="%4$s" target="_blank" rel="noopener">%5$s</a><template>%6$s</template></span>',
			$height, esc_html__( 'Загрузить SoundCloud', 'zen-toolkit' ),
			esc_html__( 'Плеер подключится к SoundCloud после нажатия.', 'zen-toolkit' ),
			esc_url( $src ), esc_html__( 'Открыть плеер SoundCloud', 'zen-toolkit' ), $tags->get_updated_html()
		);
	}, $html );
	// Archive quotes already include their text and a link to the original tweet.
	$html = preg_replace( '~<script\b[^>]*\bsrc=["\'](?:https?:)?//platform\.twitter\.com/widgets\.js[^"\']*["\'][^>]*>\s*</script>~i', '', $html );
	return $html;
}
add_filter( 'the_content', 'zen_diet_external_embeds', 21 );

function zen_diet_external_seen( $set = false ) {
	static $seen = false;
	if ( $set ) { $seen = true; }
	return $seen;
}
function zen_diet_external_embed_js() {
	if ( ! zen_diet_external_seen() ) { return; }
	ob_start();
	?>
<script id="zen-external-embed-js">
(function(){
	'use strict';
	document.addEventListener('click', function(event){
		var button = event.target.closest && event.target.closest('.zen-external-load');
		if (!button) { return; }
		var box = button.closest('.zen-external-embed');
		var template = box.querySelector('template');
		var frame = template && template.content.querySelector('iframe');
		if (!frame) { return; }
		var source = box.querySelector('a');
		box.replaceChildren(frame.cloneNode(true));
		if (source) { box.appendChild(source); }
		var player = box.querySelector('iframe');
		player.setAttribute('tabindex', '0');
		player.focus();
	});
}());
</script>
	<?php
	$markup = ob_get_clean();
	$start = strpos( $markup, '>' ) + 1;
	$end = strrpos( $markup, '</script>' );
	wp_print_inline_script_tag( substr( $markup, $start, $end - $start ), array( 'id' => 'zen-external-embed-js' ) );
}
add_action( 'wp_footer', 'zen_diet_external_embed_js', 31 );

/**
 * JS фасада. Печатается инлайном в подвале и только если фасад реально
 * отрисован: отдельный файл стоил бы того самого запроса, ради экономии
 * которого все и затевалось.
 *
 * Тайм-коды. На странице выпуска их забирает zen-audio.js (аудиоплеер),
 * туда мы не лезем. На остальных страницах их раньше забирал zen.js через
 * postMessage к уже загруженному плееру — теперь плеера при загрузке нет,
 * поэтому handshake переехал сюда: первый клик по тайм-коду создает плеер
 * сразу с нужной секунды, последующие перематывают уже созданный.
 */
function zen_diet_yt_js() {
	if ( ! zen_diet_yt_seen() ) {
		return;
	}
	ob_start();
	?>
<script id="zen-embed-facade-js">
(function(){
	'use strict';
	var ORIGIN = 'https://www.youtube-nocookie.com';
	var frame = null, ready = false;

	function post( func, args ) {
		if ( ! frame || ! frame.contentWindow ) { return false; }
		try {
			frame.contentWindow.postMessage(
				JSON.stringify( { event: 'command', func: func, args: args || [] } ), ORIGIN );
			return true;
		} catch ( e ) { return false; }
	}
	function handshake() {
		if ( ! frame || ! frame.contentWindow ) { return; }
		try {
			frame.contentWindow.postMessage(
				JSON.stringify( { event: 'listening', id: frame.id, channel: 'widget' } ), ORIGIN );
		} catch ( e ) {}
	}
	window.addEventListener( 'message', function ( ev ) {
		if ( frame && ev.origin === ORIGIN && ev.source === frame.contentWindow ) { ready = true; }
	} );

	function load( poster, start ) {
		var src = poster.getAttribute( 'data-zen-yt-src' );
		if ( ! src ) { return null; }
		src += ( src.indexOf( '?' ) > -1 ? '&' : '?' ) + 'autoplay=1';
		if ( start > 0 ) { src = src.replace( /([?&])start=\d+/, '$1start=' + start ); }
		if ( start > 0 && src.indexOf( 'start=' ) === -1 ) { src += '&start=' + start; }
		var f = document.createElement( 'iframe' );
		f.id = 'zen-yt-' + poster.getAttribute( 'data-zen-yt' );
		f.className = 'zen-embed__iframe';
		f.setAttribute( 'data-zen-yt', poster.getAttribute( 'data-zen-yt' ) );
		f.setAttribute( 'title', <?php echo wp_json_encode( __( 'Видео на YouTube', 'kadence-zen' ) ); ?> );
		f.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
		f.setAttribute( 'allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share' );
		f.setAttribute( 'allowfullscreen', '' );
		f.setAttribute( 'frameborder', '0' );
		f.src = src;
		poster.parentNode.replaceChild( f, poster );
		frame = f;
		f.addEventListener( 'load', function () { handshake(); setTimeout( handshake, 600 ); } );
		return f;
	}

	document.addEventListener( 'click', function ( ev ) {
		if ( ! ev.target.closest ) { return; }
		var poster = ev.target.closest( 'a.zen-embed__poster' );
		if ( poster ) {
			// Ctrl/Cmd/средняя кнопка — пусть открывается на YouTube, как обычная ссылка.
			if ( ev.metaKey || ev.ctrlKey || ev.shiftKey || 1 === ev.button ) { return; }
			ev.preventDefault();
			load( poster, 0 );
			return;
		}
		var tc = ev.target.closest( 'a.zen-tc' );
		if ( ! tc ) { return; }
		// На выпуске тайм-коды принадлежат аудиоплееру (zen-audio.js).
		if ( document.querySelector( '.zen-audio' ) ) { return; }
		var sec = parseInt( tc.getAttribute( 'data-t' ), 10 );
		if ( isNaN( sec ) ) { return; }
		if ( ! frame ) {
			var p = document.querySelector( 'a.zen-embed__poster' );
			if ( ! p ) { return; }
			ev.preventDefault();
			var f = load( p, sec );
			if ( f ) { f.scrollIntoView( { block: 'center', behavior: 'smooth' } ); }
			return;
		}
		if ( ! ready || ! post( 'seekTo', [ sec, true ] ) ) { return; }
		post( 'playVideo' );
		ev.preventDefault();
		frame.scrollIntoView( { block: 'center', behavior: 'smooth' } );
	} );
}());
</script>
	<?php
	$markup = ob_get_clean();
	$start = strpos( $markup, '>' ) + 1;
	$end = strrpos( $markup, '</script>' );
	wp_print_inline_script_tag( substr( $markup, $start, $end - $start ), array( 'id' => 'zen-embed-facade-js' ) );
}
add_action( 'wp_footer', 'zen_diet_yt_js', 30 );

/* ==========================================================================
   2. comment-reply.min.js — грузился там, где отвечать не на что
   --------------------------------------------------------------------------
   Ядро вешает скрипт в comments_template() по условию
   is_singular() && thread_comments && comments_open() — количество
   комментариев его не интересует. На сайте 179 одобренных комментариев,
   но они лежат на 18 записях из 45 опубликованных: на остальных 27
   страниц скрипт приезжал, не имея ни одной ссылки «Ответить», которую
   он мог бы перехватить. Форма «оставить комментарий» работает без него,
   comment-reply отвечает только за ответ на существующий комментарий.

   Проверено на семи шаблонах: /podcast-10-…/ (comment_count = 0) скрипт
   больше не грузит, /catch-the-moment/ (comment_count = 3) грузит как
   раньше. Условие самовосстанавливающееся: первый же комментарий вернет
   скрипт на страницу сам.
   ========================================================================== */

/**
 * Снять comment-reply, когда отвечать не на что.
 */
function zen_diet_drop_comment_reply() {
	if ( get_comments_number() < 1 ) {
		wp_dequeue_script( 'comment-reply' );
	}
}
// 19, а не wp_enqueue_scripts: ядро ставит скрипт из comments_template(),
// то есть уже после wp_enqueue_scripts, но до wp_print_footer_scripts (20).
add_action( 'wp_footer', 'zen_diet_drop_comment_reply', 19 );

/* ==========================================================================
   3. fonts.css — минус запрос и минус звено в цепочке шрифтов
   --------------------------------------------------------------------------
   Было: HTML -> fonts.css -> woff2, три сетевых хопа, шрифт стартует только
   после того, как скачан и разобран отдельный файл. Предзагрузки не было ни
   на одном из семи шаблонов (grep по rel="preload" — ноль совпадений),
   вопреки тому, что записано в проектных заметках.

   Стало: @font-face инлайном в самом начале head + preload двух подмножеств,
   которые по замеру грузятся на всех семи шаблонах — normal-cyrillic и
   normal-latin. Курсив (italic-*) грузится только на двух синглах и не
   участвует в первой отрисовке, поэтому он не предзагружается: preload того,
   что не нужно этой странице, — такая же потеря, как лишний запрос.
   ========================================================================== */

/**
 * Прочитать fonts.css один раз, с абсолютными адресами и без комментариев.
 *
 * @return string Пустая строка, если файл не читается.
 */
function zen_diet_fonts_css() {
	static $css = null;
	if ( null !== $css ) {
		return $css;
	}
	$file = get_stylesheet_directory() . '/fonts/fonts.css';
	$raw  = is_readable( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $raw ) {
		$css = '';
		return $css;
	}
	$raw = str_replace( 'url(nunitosans-', 'url(' . get_stylesheet_directory_uri() . '/fonts/nunitosans-', $raw );
	$raw = preg_replace( '~/\*.*?\*/~s', '', $raw );
	$raw = preg_replace( '~\s*([{}:;,])\s*~', '$1', $raw );
	$css = trim( preg_replace( '~\s+~', ' ', $raw ) );
	return $css;
}

/**
 * Снять отдельный файл — только если инлайн реально есть чем заполнить.
 */
function zen_diet_dequeue_fonts_css() {
	if ( zen_diet_fonts_css() ) {
		wp_dequeue_style( 'kadence-zen-fonts' );
		wp_deregister_style( 'kadence-zen-fonts' );
	}
}
add_action( 'wp_enqueue_scripts', 'zen_diet_dequeue_fonts_css', 100 );

/**
 * Preload + инлайновый @font-face. Приоритет 2 — раньше, чем wp_print_styles
 * (8), то есть первое, что браузер видит после <meta>.
 */
function zen_diet_fonts_head() {
	$css = zen_diet_fonts_css();
	if ( ! $css ) {
		return;
	}
	$base = get_stylesheet_directory_uri() . '/fonts/';
	foreach ( array( 'nunitosans-normal-cyrillic.woff2', 'nunitosans-normal-latin.woff2' ) as $f ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( $base . $f )
		);
	}
	echo '<style id="zen-fonts-inline">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'wp_head', 'zen_diet_fonts_head', 2 );

/* ==========================================================================
   4. Легаси-ссылки в head
   --------------------------------------------------------------------------
   Запросов не добавляют, но и смысла не несут: RSD (ведет на xmlrpc.php,
   который отдает 403), generator (заодно перестает объявлять версию ядра),
   shortlink (короткие ссылки продолжают работать, просто не рекламируются).
   Вместе — 226 байт в каждом ответе.

   oEmbed discovery отсюда УБРАН НАМЕРЕННО и возвращен обратно в head. Он тут
   был по ошибочной посылке «сайт никто не встраивает»: во-первых, это не
   замер, а догадка; во-вторых, снятие тегов ничего не закрывает — эндпоинт
   /wp-json/oembed/1.0/embed открыт независимо от них, и логин в author_url
   он отдает в любом случае (а тот же логин и так публичен в подкаст-ленте,
   в обязательном itunes:owner). Цена была реальной: ссылка на запись,
   вставленная в редактор чужого сайта на WordPress, не разворачивалась в
   карточку. 425 байт того не стоят.
   ========================================================================== */

/**
 * Убрать из head то, чем этот сайт не пользуется.
 */
/**
 * Не отправлять уведомление самому себе.
 *
 * Когда одна запись ссылается на другую на этом же сайте, WordPress шлёт
 * пингбэк — и в комментариях появляется запись «[…] Описание на сайте […]»
 * со ссылкой на собственную страницу. Читателю она не сообщает ничего:
 * ссылка и так есть в тексте, откуда пингбэк и взялся.
 *
 * Все три пингбэка, что накопились на сайте, были именно такими. Чужих
 * не было ни одного — их и не могло быть: xmlrpc.php, единственный вход
 * для пингбэков, отдаёт 403 и на стейджинге, и на боевом.
 *
 * Настройки мы тоже закрыли, но настройка живёт в базе и переживает не
 * всякий переезд, а эта проверка — в коде.
 */
function zen_diet_no_self_ping( &$links ) {
	$home = home_url();
	foreach ( $links as $k => $link ) {
		if ( 0 === strpos( $link, $home ) ) {
			unset( $links[ $k ] );
		}
	}
}
add_action( 'pre_ping', 'zen_diet_no_self_ping' );

function zen_diet_head_cleanup() {
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
	remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
}
add_action( 'init', 'zen_diet_head_cleanup' );
