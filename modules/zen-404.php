<?php
/**
 * Страница 404: подбор похожего адреса и журнал ненайденного.
 *
 * Две вещи, которые удобно держать вместе, потому что кормятся одним и тем же
 * событием — запросом, на который сайту нечего ответить.
 *
 * ПОДБОР. Человек пришёл по устаревшей ссылке. Вместо тупика показываем записи,
 * адрес которых похож на запрошенный. Сравниваем слаг со слагом, а не с
 * заголовком: заголовки здесь русские, а в ссылке всегда латиница, и искать
 * «Ляпис Трубецкой» по строке «lyapis» бессмысленно.
 *
 * ЖУРНАЛ. Записываем, какие адреса не нашлись и откуда на них пришли. Нужно это
 * редко, но в один момент — очень: сразу после переезда на другой домен видно,
 * какие старые ссылки осыпались и куда ставить редиректы. Без журнала об этом
 * узнаёшь из чужих жалоб через полгода.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Номер схемы таблицы. Меняется только при правке набора столбцов. */
const ZEN_404_SCHEMA = 1;

/** Сколько строк держим в журнале. Остальное срезается по убыванию попаданий. */
defined( 'ZEN_404_KEEP' ) || define( 'ZEN_404_KEEP', (int) zen_setting( 'nf_keep' ) );

/** Имя таблицы журнала. */
function zen_404_table() {
	global $wpdb;
	return $wpdb->prefix . 'zen_404_log';
}

/**
 * Создание таблицы.
 *
 * Проверяем не наличие таблицы (это лишний запрос к базе на каждой странице),
 * а номер схемы в автозагружаемой настройке — она уже лежит в памяти.
 */
function zen_404_maybe_install() {
	if ( (int) get_option( 'zen_404_schema' ) === ZEN_404_SCHEMA ) {
		return;
	}

	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = zen_404_table();
	$collate = $wpdb->get_charset_collate();

	// 190 символов — предел для столбца под уникальным ключом при utf8mb4.
	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			path varchar(190) NOT NULL DEFAULT '',
			referer varchar(190) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY path (path),
			KEY hits (hits)
		) {$collate};"
	);

	update_option( 'zen_404_schema', ZEN_404_SCHEMA, true );
}
add_action( 'init', 'zen_404_maybe_install' );

/**
 * Что в журнал не пишем.
 *
 * Сканеры круглосуточно перебирают чужие движки, забытые бэкапы и конфиги. Это
 * не битые ссылки, а фон, в котором тонет то единственное, ради чего журнал и
 * заведён, — настоящие переходы по мёртвым адресам.
 */
function zen_404_is_noise( $path ) {
	// Чужие движки, дампы, бэкапы, конфиги.
	if ( preg_match( '~\.(php|phtml|php\d|asp|aspx|jsp|cgi|pl|env|ini|conf|sql|zip|gz|tgz|tar|rar|bak|old|log|yml|yaml|swp)$~i', $path ) ) {
		return true;
	}

	// Служебные каталоги и типовые цели перебора.
	if ( preg_match( '~(^|/)(wp-admin|wp-includes|wp-login|xmlrpc|vendor|node_modules|cgi-bin|autodiscover|owa|\.git|\.env|\.aws|\.well-known)(/|$)~i', $path ) ) {
		return true;
	}

	// Это браузеры и приложения просят сами, даже когда файла нет. К намерениям
	// посетителя отношения не имеет.
	if ( preg_match( '~(^|/)(favicon\.ico|apple-touch-icon[^/]*\.png|browserconfig\.xml|ads\.txt|security\.txt|sitemap[^/]*\.xml)$~i', $path ) ) {
		return true;
	}

	return false;
}

/**
 * Запись в журнал.
 *
 * Строка на адрес, а не на попадание: иначе один настойчивый бот вытеснит из
 * журнала всё осмысленное. Реферер перезаписываем только непустым — так
 * сохраняется след живого перехода, даже если после него пришли десять ботов.
 */
function zen_404_log_hit() {
	if ( ! is_404() || is_robots() || is_feed() || wp_doing_ajax() ) {
		return;
	}

	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( ! is_string( $uri ) || '' === $uri ) {
		return;
	}

	$path = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	$path = wp_check_invalid_utf8( $path );

	if ( strlen( $path ) < 2 || strlen( $path ) > 190 || zen_404_is_noise( $path ) ) {
		return;
	}

	$referer = '';
	if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
		$referer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		$referer = substr( $referer, 0, 190 );
	}

	global $wpdb;
	// Время храним по Гринвичу: чистка журнала считает срок от time(), и при
	// местном времени порог уезжал бы на часовой пояс. Переводим при показе.
	$now = current_time( 'mysql', true );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- своя таблица, кэшу не подлежит.
	$wpdb->query(
		$wpdb->prepare(
			'INSERT INTO ' . zen_404_table() . ' (path, referer, hits, first_seen, last_seen)
			 VALUES (%s, %s, 1, %s, %s)
			 ON DUPLICATE KEY UPDATE
				hits = hits + 1,
				last_seen = VALUES(last_seen),
				referer = IF(VALUES(referer) = %s, referer, VALUES(referer))',
			$path,
			$referer,
			$now,
			$now,
			''
		)
	);
}
add_action( 'template_redirect', 'zen_404_log_hit', 20 );

/**
 * Страница пагинации за пределами последней — не тупик, а на страницу без номера.
 *
 * Зачем. При переезде лента переехала с главной на /blog/, а заодно сменилось
 * число записей на странице: на старом сайте их было 5 и страниц выходило 8, на
 * новом 7 и страниц 6. Значит /page/7/ и /page/8/ вести некуда. Правило в nginx
 * этого решить не может — существует страница или нет, знает только WordPress,
 * и любое зашитое в vhost число протухнет при следующем изменении.
 *
 * Поэтому nginx просто переписывает /page/N/ в /blog/page/N/, а разбирается
 * здесь. Заодно закрывается общий случай: кто угодно наберёт /blog/page/99/.
 *
 * Куда ведём. Не на /blog/ жёстко, а на тот же адрес без хвоста /page/N/.
 * Тогда /blog/page/99/ уходит на /blog/, а /about/page/5/ — на /about/, и
 * пришедший остаётся там, куда шёл. Жёсткая отправка всех на ленту увела бы
 * человека с материала, который он открывал.
 *
 * Почему не по max_num_pages. У запроса за пределами выдачи found_posts = 0, и
 * max_num_pages тоже 0 — сравнивать не с чем. Замерено: у страницы 1 значения
 * 37 и 6, у страницы 7 — нули. Поэтому смотрим на сам адрес.
 *
 * Приоритет 5 — раньше журнала (20): такие адреса не ошибки, и засорять ими
 * список осыпавшихся ссылок после переезда незачем.
 */
function zen_404_paged_overflow() {
	if ( ! is_404() || is_robots() || is_feed() || wp_doing_ajax() || is_admin() ) {
		return;
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( ! is_string( $uri ) || '' === $uri ) {
		return;
	}
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	if ( ! preg_match( '~^(/.*?)/page/\d+/?$~', $path, $m ) ) {
		return;
	}
	// «/page/2/» без основы даёт пустую строку — это главная.
	$base = '' === $m[1] ? '/' : trailingslashit( $m[1] );
	$to   = home_url( $base );
	// Петля невозможна: в цели уже нет /page/N/, но проверка дешевле разбора.
	if ( untrailingslashit( $to ) === untrailingslashit( home_url( $path ) ) ) {
		return;
	}
	wp_safe_redirect( $to, 301, 'zen-paged-overflow' );
	exit;
}
add_action( 'template_redirect', 'zen_404_paged_overflow', 5 );

/**
 * Чистка журнала раз в сутки.
 *
 * Одиночные попадания старше трёх месяцев — почти наверняка сканер, который
 * больше не вернётся. Плюс жёсткий потолок на случай, если кто-то устроит
 * перебор по тысяче несуществующих адресов за ночь.
 */
function zen_404_prune() {
	global $wpdb;
	$table = zen_404_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM ' . $table . ' WHERE hits < 3 AND last_seen < %s',
			gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS )
		)
	);

	// Своя таблица в подзапросе DELETE требует обёртки в производную таблицу.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$wpdb->query(
		'DELETE FROM ' . $table . ' WHERE id NOT IN (
			SELECT id FROM ( SELECT id FROM ' . $table . ' ORDER BY hits DESC, last_seen DESC LIMIT ' . (int) ZEN_404_KEEP . ' ) keeper
		)'
	);
}
add_action( 'zen_404_prune_event', 'zen_404_prune' );

/** Постановка ежесуточной чистки. */
function zen_404_schedule() {
	if ( ! wp_next_scheduled( 'zen_404_prune_event' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'zen_404_prune_event' );
	}
}
add_action( 'init', 'zen_404_schedule' );

/**
 * Слаг, который человек пытался открыть.
 *
 * Берём последний осмысленный кусок пути. Хвосты вроде /page/2/, /amp/ и
 * /feed/ отбрасываем: они говорят о способе показа, а не о том, что искали.
 */
function zen_404_requested_slug() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( ! is_string( $uri ) ) {
		return '';
	}

	$path  = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	$parts = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
	$tail  = array( 'amp', 'feed', 'embed', 'page', 'attachment', 'trackback', 'comment-page-1' );

	while ( $parts ) {
		$last = strtolower( end( $parts ) );
		if ( in_array( $last, $tail, true ) || ctype_digit( $last ) ) {
			array_pop( $parts );
			continue;
		}
		break;
	}

	return $parts ? (string) end( $parts ) : '';
}

/** Значимые слова слага: короткие обрубки совпадают у всего подряд. */
function zen_404_tokens( $slug ) {
	$parts = preg_split( '~[-_]+~', strtolower( $slug ), -1, PREG_SPLIT_NO_EMPTY );
	return array_values(
		array_filter(
			(array) $parts,
			static function ( $t ) {
				return mb_strlen( $t ) >= 4;
			}
		)
	);
}

/**
 * Записи с похожим адресом.
 *
 * Оценка складывается из двух несогласных между собой мер, и это намеренно:
 * похожесть строк ловит опечатки («lindsy-stirling»), совпадение слов ловит
 * переименование («lindsey-stirling-review» → «lindsey-stirling»). Порознь
 * каждая из них ошибается, вместе — редко.
 *
 * Точное совпадение слага получает заведомо недосягаемый вес: значит, запись
 * просто переехала в другой раздел, и это не догадка, а ответ.
 *
 * @param int $limit Сколько показать.
 * @return array Массив ['url' => …, 'title' => …].
 */
function zen_404_suggestions( $limit = 3 ) {
	$slug = zen_404_requested_slug();

	// Мусорные и слишком короткие запросы не угадываем: подсказка наугад хуже,
	// чем её отсутствие.
	if ( mb_strlen( $slug ) < 3 || ! preg_match( '~^[\w-]{3,120}$~u', $slug ) ) {
		return array();
	}

	$types = zen_404_post_types();
	$cache = 'zen404_v2_' . md5( $slug . '|' . (int) $limit . '|' . serialize( $types ) );
	$ids   = get_transient( $cache );

	if ( ! is_array( $ids ) ) {
		$ids = zen_404_match( $slug, (int) $limit, $types );
		// Полсуток: боты долбят один и тот же мёртвый адрес сотнями запросов,
		// и каждый раз перебирать все слаги сайта незачем.
		set_transient( $cache, $ids, 12 * HOUR_IN_SECONDS );
	}

	$out = array();
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( zen_404_is_public_match( $post, $types ) ) {
			$out[] = array(
				'url'   => get_permalink( $post ),
				'title' => get_the_title( $post ),
			);
		}
	}

	return $out;
}

/** Разрешённые типы в устойчивом порядке для ключей кэша. */
function zen_404_post_types() {
	$types = array_filter( (array) apply_filters( 'zen_404_post_types', array( 'post', 'page' ) ), static function ( $type ) {
		return is_string( $type ) && '' !== $type;
	} );
	$types = array_values( array_unique( $types ) );
	sort( $types, SORT_STRING );
	return $types;
}

/** Проверяем актуальные свойства записи даже при попадании в кэш. */
function zen_404_is_public_match( $post, $types ) {
	return $post && 'publish' === $post->post_status && '' === $post->post_password && in_array( $post->post_type, $types, true );
}

/** Собственно перебор. Вынесен отдельно, чтобы кэш обёртки читался. */
function zen_404_match( $slug, $limit, $types = null ) {
	global $wpdb;

	$types = null === $types ? zen_404_post_types() : $types;
	if ( ! $types ) {
		return array();
	}
	$cache = 'zen_404_slugs_v2_' . md5( serialize( $types ) );
	$rows  = wp_cache_get( $cache, 'zen-toolkit' );
	if ( false === $rows ) {
		$in = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT ID, post_name FROM {$wpdb->posts}
			 WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in) AND post_name <> ''
			 LIMIT 2000"
		);
		wp_cache_set( $cache, $rows, 'zen-toolkit', 5 * MINUTE_IN_SECONDS );
	}

	$want   = zen_404_tokens( $slug );
	$scored = array();

	foreach ( (array) $rows as $row ) {
		$name = (string) $row->post_name;

		if ( $name === $slug ) {
			$scored[ (int) $row->ID ] = 1000;
			continue;
		}

		$shared = array_intersect( $want, zen_404_tokens( $name ) );
		$sim    = 0.0;
		similar_text( $slug, $name, $sim );

		// Ни общего слова, ни внятной похожести — мимо.
		if ( ! $shared && $sim < 65 ) {
			continue;
		}
		// Общее слово есть, но строки всё равно чужие друг другу.
		if ( $shared && $sim < 30 ) {
			continue;
		}

		$score = $sim + count( $shared ) * 25;
		if ( $score >= 55 ) {
			$scored[ (int) $row->ID ] = $score;
		}
	}

	arsort( $scored );

	// Кандидаты, сильно уступающие лучшему, — это шум от одного общего слова.
	// Проверено на настоящих слагах: запрос south-park-19-season подтягивал
	// elementary-6-season просто потому, что в обоих есть «season».
	$best   = $scored ? reset( $scored ) : 0;
	$scored = array_filter( $scored, static function ( $s ) use ( $best ) {
		return $s >= $best * 0.6;
	} );

	return array_map( 'intval', array_keys( array_slice( $scored, 0, max( 1, $limit ), true ) ) );
}

/*
 * ---------------------------------------------------------------------------
 * Админка: журнал
 * ---------------------------------------------------------------------------
 */

/** Пункт меню. Приоритет 20 — чтобы встать после страниц групп. */
function zen_404_admin_menu() {
	add_submenu_page(
		ZEN_SLUG,
		'Журнал 404',
		'Журнал 404',
		'manage_options',
		ZEN_SLUG . '-404',
		'zen_404_render_log'
	);
}
add_action( 'admin_menu', 'zen_404_admin_menu', 20 );

/** Очистка журнала по кнопке. */
function zen_404_handle_actions() {
	if ( ! isset( $_POST['zen_404_action'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'zen_404_log' );

	global $wpdb;
	$action = sanitize_key( wp_unslash( $_POST['zen_404_action'] ) );

	if ( 'clear' === $action ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'TRUNCATE TABLE ' . zen_404_table() );
		add_settings_error( 'zen_404', 'cleared', 'Журнал очищен.', 'success' );
	}

	if ( 'forget' === $action && ! empty( $_POST['path'] ) ) {
		$path = sanitize_text_field( wp_unslash( $_POST['path'] ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( zen_404_table(), array( 'path' => $path ), array( '%s' ) );
		add_settings_error( 'zen_404', 'forgot', 'Строка удалена.', 'success' );
	}
}
add_action( 'admin_init', 'zen_404_handle_actions' );

/**
 * Подсказка для строки журнала.
 *
 * В админке запроса нет, поэтому подбор по адресу из журнала считаем отдельно,
 * не через zen_404_suggestions(): та берёт адрес из $_SERVER.
 */
function zen_404_guess_for_path( $path ) {
	$parts = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
	if ( ! $parts ) {
		return null;
	}
	$slug = (string) end( $parts );
	if ( mb_strlen( $slug ) < 3 || ! preg_match( '~^[\w-]{3,120}$~u', $slug ) ) {
		return null;
	}
	$types = zen_404_post_types();
	$ids   = zen_404_match( $slug, 1, $types );
	if ( ! $ids ) {
		return null;
	}
	$post = get_post( $ids[0] );
	return zen_404_is_public_match( $post, $types ) ? array( 'url' => get_permalink( $post ), 'title' => get_the_title( $post ) ) : null;
}

/** Страница журнала. */
function zen_404_render_log() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	global $wpdb;
	$table = zen_404_table();

	$per_page = 50;
	$page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
	$offset   = ( $page - 1 ) * $per_page;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $table );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT path, referer, hits, first_seen, last_seen FROM ' . $table . '
			 ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d',
			$per_page,
			$offset
		)
	);

	$home = home_url( '/' );
	?>
	<div class="wrap zen-wrap">
		<h1>Журнал 404</h1>
		<p class="zen-lede">
			Адреса, по которым к сайту приходили, а показать было нечего. Одна строка на адрес,
			счётчик — сколько раз спросили. Служебный шум (сканеры, чужие движки, favicon)
			в журнал не попадает, иначе в нём было бы не найти настоящих переходов.
		</p>
		<p class="zen-lede">
			Смотреть сюда стоит в первую неделю после переезда на другой домен: колонка
			«откуда пришли» показывает, кто ещё ссылается на старый адрес, а «похоже на» —
			куда, скорее всего, надо поставить редирект.
		</p>

		<?php settings_errors( 'zen_404' ); ?>

		<?php if ( ! $rows ) : ?>
			<p><strong>Журнал пуст.</strong> Либо битых ссылок нет, либо модуль включили только что.</p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Адрес</th>
						<th style="width:5em">Раз</th>
						<th>Откуда пришли</th>
						<th>Похоже на</th>
						<th style="width:12em">Когда</th>
						<th style="width:6em"></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php $guess = zen_404_guess_for_path( $row->path ); ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( home_url( $row->path ) ); ?>" target="_blank" rel="noopener">
								<code><?php echo esc_html( $row->path ); ?></code>
							</a>
						</td>
						<td><?php echo (int) $row->hits; ?></td>
						<td>
							<?php if ( $row->referer ) : ?>
								<a href="<?php echo esc_url( $row->referer ); ?>" target="_blank" rel="noopener nofollow">
									<?php echo esc_html( preg_replace( '~^https?://~', '', $row->referer ) ); ?>
								</a>
							<?php else : ?>
								<span style="color:#777">прямой заход</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $guess ) : ?>
								<a href="<?php echo esc_url( $guess['url'] ); ?>"><?php echo esc_html( $guess['title'] ); ?></a>
								<br /><code><?php echo esc_html( str_replace( $home, '/', $guess['url'] ) ); ?></code>
							<?php else : ?>
								<span style="color:#777">не угадали</span>
							<?php endif; ?>
						</td>
						<td>
							<?php echo esc_html( mysql2date( 'j M Y, H:i', get_date_from_gmt( $row->last_seen ) ) ); ?>
							<br /><span style="color:#777">впервые <?php echo esc_html( mysql2date( 'j M Y', get_date_from_gmt( $row->first_seen ) ) ); ?></span>
						</td>
						<td>
							<form method="post" style="margin:0">
								<?php wp_nonce_field( 'zen_404_log' ); ?>
								<input type="hidden" name="zen_404_action" value="forget" />
								<input type="hidden" name="path" value="<?php echo esc_attr( $row->path ); ?>" />
								<button type="submit" class="button-link">забыть</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$pages = (int) ceil( $total / $per_page );
			if ( $pages > 1 ) {
				echo '<p class="tablenav-pages" style="margin-top:1em">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $page,
							'total'   => $pages,
						)
					)
				);
				echo '</p>';
			}
			?>

			<form method="post" style="margin-top:1.5em">
				<?php wp_nonce_field( 'zen_404_log' ); ?>
				<input type="hidden" name="zen_404_action" value="clear" />
				<button type="submit" class="button">Очистить журнал</button>
				<span style="color:#777">Всего строк: <?php echo (int) $total; ?>. Одиночные записи старше трёх месяцев удаляются сами.</span>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
