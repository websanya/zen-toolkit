<?php
/**
 * Определение окружения.
 *
 * Два модуля раньше знали абсолютные пути своего сервера: журнал входов писал
 * в /var/www/admin-audit-logs, сброс кэша чистил /var/cache/nginx/test_websanya.
 * При переносе плагина на другой сайт оба молча переставали работать — файл
 * есть, галочка стоит, а толку нет.
 *
 * Здесь пути ищутся сами. Порядок всегда один:
 *   1. константа в wp-config.php — последнее слово за админом сервера;
 *   2. значение, вписанное руками на странице настроек;
 *   3. автоопределение по признакам;
 *   4. запасной вариант внутри wp-content, который точно доступен на запись.
 *
 * Результат автоопределения кладётся в транзиент на 12 часов: перебирать
 * каталоги на каждый запрос ни к чему, а меняются они раз в жизнь.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Ручные переопределения со страницы настроек. */
function zen_env_overrides() {
	$o = get_option( ZEN_ENV_OPTION, array() );
	return is_array( $o ) ? $o : array();
}

/**
 * Каталог кэша nginx.
 *
 * Ищем так: в /var/cache/nginx/ лежат каталоги по одному на сайт. Имя каталога
 * заранее не известно — у нас это test_websanya, а могло быть что угодно.
 * Поэтому сначала пробуем угадать по имени хоста, а если не вышло — заглядываем
 * внутрь: в файле кэша nginx хранится сам ответ, и в заголовках виден домен.
 */
function zen_env_nginx_cache_dir() {
	if ( defined( 'ZEN_NGINX_CACHE_DIR' ) && ZEN_NGINX_CACHE_DIR ) {
		return ZEN_NGINX_CACHE_DIR;
	}
	$ov = zen_env_overrides();
	if ( ! empty( $ov['nginx_cache_dir'] ) ) {
		return $ov['nginx_cache_dir'];
	}
	$cached = get_transient( 'zen_env_nginx_dir' );
	if ( false !== $cached ) {
		return $cached ?: '';
	}
	$found = zen_env_detect_nginx_dir();
	set_transient( 'zen_env_nginx_dir', $found ?: '', 12 * HOUR_IN_SECONDS );
	return $found;
}

/** Собственно перебор. Отдельной функцией, чтобы её мог дёрнуть «Определить заново». */
function zen_env_detect_nginx_dir() {
	$roots = array( '/var/cache/nginx', '/var/cache/nginx-fastcgi', '/var/run/nginx-cache' );
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $host ) {
		return '';
	}
	// Имя каталога чаще всего собрано из хоста: точки в подчёркивания, tld отброшен.
	$hints = array(
		str_replace( array( '.', '-' ), '_', $host ),
		preg_replace( '/\.[a-z]+$/', '', str_replace( array( '.', '-' ), '_', $host ) ),
		str_replace( '.', '', $host ),
	);

	$candidates = array();
	foreach ( $roots as $root ) {
		if ( ! is_dir( $root ) || ! is_readable( $root ) ) {
			continue;
		}
		foreach ( (array) glob( $root . '/*', GLOB_ONLYDIR ) as $dir ) {
			$base = basename( $dir );
			// Служебные каталоги nginx: client_temp, fastcgi_temp и прочие.
			if ( preg_match( '/_temp$/', $base ) ) {
				continue;
			}
			if ( ! is_writable( $dir ) ) {
				continue;
			}
			$candidates[] = $dir;
			foreach ( $hints as $h ) {
				if ( $h && false !== stripos( $base, $h ) ) {
					return $dir;   // имя совпало — дальше не ищем
				}
			}
		}
	}

	// По имени не нашли. Заглядываем внутрь: берём несколько файлов кэша и
	// смотрим, не наш ли домен в них записан. Ограничиваем себя жёстко, чтобы
	// не обойти миллион файлов на большом сайте.
	foreach ( $candidates as $dir ) {
		if ( zen_env_dir_mentions_host( $dir, $host, 40 ) ) {
			return $dir;
		}
	}
	return '';
}

/** Есть ли упоминание хоста в первых $limit файлах каталога. */
function zen_env_dir_mentions_host( $dir, $host, $limit = 40 ) {
	$seen = 0;
	try {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( ! $file->isFile() || ++$seen > $limit ) {
				if ( $seen > $limit ) {
					break;
				}
				continue;
			}
			$head = @file_get_contents( $file->getPathname(), false, null, 0, 2048 );
			if ( $head && false !== stripos( $head, $host ) ) {
				return true;
			}
		}
	} catch ( Exception $e ) {
		return false;
	}
	return false;
}

/**
 * Каталог для журнала входов.
 *
 * Общий каталог на несколько сайтов — удобно, когда он есть и доступен на
 * запись. Если его нет, заводим свой внутри uploads и закрываем от чужих глаз:
 * WordPress-у всё равно нужен доступ на запись только туда.
 */
function zen_env_audit_dir() {
	if ( defined( 'ZEN_AUDIT_DIR' ) && ZEN_AUDIT_DIR ) {
		return ZEN_AUDIT_DIR;
	}
	$ov = zen_env_overrides();
	if ( ! empty( $ov['audit_dir'] ) ) {
		return $ov['audit_dir'];
	}
	$shared = '/var/www/admin-audit-logs';
	if ( is_dir( $shared ) && is_writable( $shared ) ) {
		return $shared;
	}
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'zen-audit';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	// Закрываем каталог: пустой index.php от листинга, .htaccess на случай Apache.
	// На nginx это не сработает, поэтому в описании модуля сказано про правило.
	if ( is_dir( $dir ) ) {
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php // Тишина.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
		}
	}
	return $dir;
}

/** Сводка для страницы настроек: что нашлось и откуда. */
function zen_env_report() {
	$ov = zen_env_overrides();
	return array(
		'nginx_cache_dir' => array(
			'label'  => 'Каталог кэша nginx',
			'value'  => zen_env_nginx_cache_dir(),
			'source' => defined( 'ZEN_NGINX_CACHE_DIR' ) ? 'константа в wp-config.php'
				: ( ! empty( $ov['nginx_cache_dir'] ) ? 'вписано руками' : 'найдено автоматически' ),
			'ok'     => (bool) ( zen_env_nginx_cache_dir() && is_dir( zen_env_nginx_cache_dir() ) ),
			'hint'   => 'Если пусто — кэша nginx на сервере нет либо он недоступен PHP. Тогда модуль сброса можно выключить.',
		),
		'audit_dir' => array(
			'label'  => 'Каталог журнала входов',
			'value'  => zen_env_audit_dir(),
			'source' => defined( 'ZEN_AUDIT_DIR' ) ? 'константа в wp-config.php'
				: ( ! empty( $ov['audit_dir'] ) ? 'вписано руками'
				: ( '/var/www/admin-audit-logs' === zen_env_audit_dir() ? 'общий каталог сервера' : 'свой каталог в uploads' ) ),
			'ok'     => is_writable( zen_env_audit_dir() ),
			'hint'   => 'Каталог должен быть доступен PHP на запись и закрыт снаружи по HTTP.',
		),
	);
}
