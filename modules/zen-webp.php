<?php
/**
 * WebP рядом с каждой картинкой.
 *
 * Отдаёт их nginx, а не PHP: в конфиге объявлена карта по заголовку Accept и
 * локация с try_files $uri$zen_webp $uri. Браузер сам сообщает, понимает ли он
 * формат, — угадывать по строке User-Agent ничего не нужно, а тот, кто не
 * понимает, молча получает исходный JPEG. Модулю остаётся только вовремя
 * положить файл рядом.
 *
 * Имя намеренно с добавленным расширением: photo.jpg -> photo.jpg.webp. Так
 * nginx собирает путь одной подстановкой, а исходник остаётся на месте.
 *
 * Почему не готовый плагин. Robin Image Optimizer на сервере есть, но у него
 * нет локальной обработки: ни Imagick, ни imagewebp в коде, зато есть запросы
 * к dashboard.robinoptimizer.com за лицензией и остатком квоты — то есть все
 * снимки уезжают на чужой сервер. Отдаёт он их переписыванием разметки в
 * <picture>, а у нас отдача уже сделана уровнем ниже и работает в том числе
 * для картинок, вставленных в текст руками. Оставалась одна недостающая
 * деталь — вот она.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Качество для фотографий. Проверено на архиве: вдвое легче JPEG. */
defined( 'ZEN_WEBP_QUALITY' ) || define( 'ZEN_WEBP_QUALITY', (int) zen_setting( 'webp_quality' ) );

/** Готов ли сервер вообще. */
function zen_webp_ready() {
	static $ok = null;
	if ( null === $ok ) {
		$ok = extension_loaded( 'imagick' ) && in_array( 'WEBP', (array) Imagick::queryFormats( 'WEBP' ), true );
	}
	return $ok;
}

/**
 * Собрать WebP для одного файла.
 *
 * @param string $path Полный путь к jpg или png.
 * @return bool Создан ли файл.
 */
function zen_webp_make( $path ) {
	if ( ! zen_webp_ready() || ! is_readable( $path ) ) {
		return false;
	}
	if ( ! preg_match( '~\.(jpe?g|png)$~i', $path ) ) {
		return false;
	}
	// Резервные копии чужого плагина сайту не отдаются — незачем их и жать.
	if ( false !== strpos( $path, '/wio_backup/' ) ) {
		return false;
	}

	$webp = $path . '.webp';
	if ( is_file( $webp ) && filemtime( $webp ) >= filemtime( $path ) ) {
		return false;
	}

	try {
		$im = new Imagick( $path );
		$im->setImageFormat( 'webp' );
		// Прозрачность у PNG бережём без потерь, фотографии жмём с потерями.
		if ( preg_match( '~\.png$~i', $path ) && $im->getImageAlphaChannel() ) {
			$im->setOption( 'webp:lossless', 'true' );
		} else {
			$im->setImageCompressionQuality( ZEN_WEBP_QUALITY );
			$im->setOption( 'webp:method', '5' );
		}
		$blob = $im->getImageBlob();
		$im->clear();
		$im->destroy();
	} catch ( Exception $e ) {
		return false;
	}

	// На уже сжатых мелких нарезках WebP иногда проигрывает. Держать заведомо
	// худший файл незачем: без соседа nginx отдаст исходник, и это правильно.
	if ( strlen( $blob ) >= filesize( $path ) ) {
		if ( is_file( $webp ) ) {
			@unlink( $webp );
		}
		return false;
	}

	if ( false === @file_put_contents( $webp, $blob ) ) {
		return false;
	}
	@chmod( $webp, 0644 );
	return true;
}

/**
 * Все файлы вложения: оригинал и каждая нарезка.
 *
 * @param array  $meta Метаданные вложения.
 * @param string $file Полный путь к оригиналу.
 * @return string[]
 */
function zen_webp_files_of( $meta, $file ) {
	$out = array( $file );
	$dir = dirname( $file );
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) {
		if ( ! empty( $s['file'] ) ) {
			$out[] = $dir . '/' . $s['file'];
		}
	}
	// У большого снимка WordPress держит ещё и полноразмерный original_image.
	if ( ! empty( $meta['original_image'] ) ) {
		$out[] = $dir . '/' . $meta['original_image'];
	}
	return array_unique( $out );
}

/**
 * Собрать WebP сразу после того, как ядро нарезало размеры.
 *
 * Вешаемся именно на этот фильтр, а не на add_attachment: нарезки к моменту
 * add_attachment ещё не существуют.
 */
function zen_webp_on_upload( $meta, $attachment_id ) {
	if ( ! zen_webp_ready() || empty( $meta['file'] ) ) {
		return $meta;
	}
	$file = get_attached_file( $attachment_id );
	if ( ! $file ) {
		return $meta;
	}
	foreach ( zen_webp_files_of( $meta, $file ) as $f ) {
		zen_webp_make( $f );
	}
	return $meta;
}
add_filter( 'wp_generate_attachment_metadata', 'zen_webp_on_upload', 20, 2 );

/**
 * Удалять соседа вместе с картинкой.
 *
 * Без этого осиротевший .webp остаётся лежать и — что хуже — будет отдан
 * вместо новой картинки, если позже загрузят файл с тем же именем.
 */
function zen_webp_on_delete( $file ) {
	$webp = $file . '.webp';
	if ( is_file( $webp ) ) {
		@unlink( $webp );
	}
	return $file;
}
add_filter( 'wp_delete_file', 'zen_webp_on_delete' );

/**
 * Подмести за вложением всё, о чём ядро не знает.
 *
 * `wp_delete_file` выше снимает двойник у каждого файла, который удаляет само
 * ядро, — и этого достаточно ровно до тех пор, пока список размеров в
 * `_wp_attachment_metadata` совпадает с тем, что лежит на диске. На практике не
 * совпадает: размеры, зарегистрированные прежней темой, остаются файлами, но из
 * метаданных пропадают вместе с темой. Ядро их не видит и не трогает, хук не
 * срабатывает ни разу.
 *
 * Так после удаления вложения 566 на диске остался `websanya-final-1170x400.jpg`
 * вместе с двойником: размер 1170×400 когда-то регистрировала старая тема.
 *
 * Что удаляем. Только то, что доказуемо принадлежит этому вложению: сам файл и
 * имена вида `имя-800x600.jpg`, плюс наши собственные размеры из
 * `zen-gallery-sizes`. Всё остальное — например `имя-2.jpg` — принадлежать
 * может уже другому вложению, поэтому такие файлы не трогаем, а возвращаем
 * списком: пусть решает человек.
 *
 * @param int $post_id Идентификатор удаляемого вложения.
 * @return array Что удалено и что осталось подозрительным.
 */
function zen_webp_sweep_attachment( $post_id ) {
	$rel = get_post_meta( $post_id, '_wp_attached_file', true );
	if ( ! $rel ) {
		return array( 'удалено' => array(), 'оставлено' => array() );
	}
	$base = wp_get_upload_dir()['basedir'] ?? '';
	$full = $base . '/' . $rel;
	$dir  = dirname( $full );
	if ( ! is_dir( $dir ) ) {
		return array( 'удалено' => array(), 'оставлено' => array() );
	}

	$file = basename( $rel );
	$ext  = pathinfo( $file, PATHINFO_EXTENSION );
	$name = pathinfo( $file, PATHINFO_FILENAME );

	// Наши собственные размеры — их имена известны, чужие суффиксы не угадываем.
	$own = array( 'zen-tile', 'zen-tile-sm', 'zen-tile-2x', 'zen-tile-15' );
	$suffix = '(?:-\d+x\d+|-' . implode( '|-', array_map( 'preg_quote', $own ) ) . ')?';
	$re = '~^' . preg_quote( $name, '~' ) . $suffix . '\.' . preg_quote( $ext, '~' ) . '(?:\.webp)?$~i';

	// Похоже на этот файл, но по правилу не подходит — только показать.
	$loose = '~^' . preg_quote( $name, '~' ) . '[-.]~i';

	$killed = array();
	$kept   = array();
	foreach ( (array) scandir( $dir ) as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$path = $dir . '/' . $entry;
		if ( ! is_file( $path ) ) {
			continue;
		}
		if ( preg_match( $re, $entry ) ) {
			if ( @unlink( $path ) ) {
				$killed[] = $entry;
			}
		} elseif ( preg_match( $loose, $entry ) ) {
			$kept[] = $entry;
		}
	}
	return array( 'удалено' => $killed, 'оставлено' => $kept );
}
add_action( 'delete_attachment', 'zen_webp_sweep_attachment' );

/**
 * Найти и убрать двойники, потерявшие оригинал.
 *
 * Такой файл не отдаётся никогда: nginx подставляет `.webp` только к
 * существующему пути (`try_files $uri$zen_webp $uri`). То есть он не вреден, а
 * просто занимает место — до тех пор, пока кто-нибудь не загрузит картинку с
 * тем же именем. Тогда посетитель получит старое изображение вместо нового, и
 * причину будут искать в кэше.
 *
 * Накопились они за то время, пока хука на удаление ещё не было.
 *
 *   sudo -u www-data -H env HOME=/tmp wp eval 'print_r(zen_webp_prune_orphans());'
 *   sudo -u www-data -H env HOME=/tmp wp eval 'print_r(zen_webp_prune_orphans(false));'
 *
 * @param bool $dry Только показать, ничего не удаляя.
 * @return array Счётчики и список.
 */
function zen_webp_prune_orphans( $dry = true ) {
	$dir = wp_get_upload_dir()['basedir'] ?? '';
	if ( ! $dir || ! is_dir( $dir ) ) {
		return array( 'error' => 'каталог загрузок не найден' );
	}
	// Всё, что числится файлом вложения или его размером, — неприкосновенно.
	$protected = array();
	global $wpdb;
	$rows = $wpdb->get_results(
		"SELECT pm.post_id, pm.meta_key, pm.meta_value
		   FROM {$wpdb->postmeta} pm
		  WHERE pm.meta_key IN ('_wp_attached_file','_wp_attachment_metadata')"
	);
	foreach ( (array) $rows as $row ) {
		if ( '_wp_attached_file' === $row->meta_key ) {
			$protected[] = $row->meta_value;
			continue;
		}
		$meta = maybe_unserialize( $row->meta_value );
		if ( ! is_array( $meta ) || empty( $meta['file'] ) ) {
			continue;
		}
		$sub = dirname( $meta['file'] );
		$sub = ( '.' === $sub ) ? '' : $sub . '/';
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$protected[] = $sub . $size['file'];
			}
		}
	}
	$protected = array_unique( $protected );

	$found = array();
	$bytes = 0;
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST,
		RecursiveIteratorIterator::CATCH_GET_CHILD
	);
	foreach ( $it as $f ) {
		if ( ! $f->isFile() || 'webp' !== strtolower( $f->getExtension() ) ) {
			continue;
		}
		$path = $f->getPathname();
		$rel  = substr( $path, strlen( $dir ) + 1 );
		// Наши двойники называются «имя.jpg.webp»: отбросив .webp, должен
		// остаться существующий файл. Если его нет — двойник осиротел.
		$origin = substr( $path, 0, -5 );
		if ( is_file( $origin ) ) {
			continue;
		}
		// ⚠️⚠️ Самая опасная проверка, и её не хватало.
		//
		// Файл может НАЗЫВАТЬСЯ как наш двойник и при этом быть настоящим
		// вложением. Так на этом сайте лежат две картинки, загруженные сразу в
		// webp: `lady-gaga-artpop-foil-cover.webp` и — что коварнее —
		// `dr-neon-red-white-blue-acoustic.jpg.webp`, у которого имя совпадает
		// с нашей схемой буква в букву. Оригинального jpg рядом нет и не было,
		// потому что webp тут не двойник, а сам файл вложения.
		//
		// 16.08.2026 я снёс оба, решив, что это сироты. Обе картинки стояли в
		// опубликованных записях. Поэтому: сначала спрашиваем базу, и только
		// потом трогаем диск.
		if ( in_array( $rel, $protected, true ) ) {
			continue;
		}
		// Самостоятельные .webp без «второго» расширения не наши по определению.
		if ( ! preg_match( '~\.(jpe?g|png)$~i', $origin ) ) {
			continue;
		}
		$found[] = $rel;
		$bytes  += $f->getSize();
		if ( ! $dry ) {
			@unlink( $path );
		}
	}
	sort( $found );
	return array(
		'режим'  => $dry ? 'только показ' : 'удаление',
		'найдено' => count( $found ),
		'объём'  => size_format( $bytes ),
		'файлы'  => $found,
	);
}

/**
 * Разовая сборка по всему архиву.
 *
 * Нужна после переноса сайта или если модуль включили не сразу. Запуск —
 * обязательно от пользователя веб-сервера, иначе файлы просто не запишутся:
 *
 *   sudo -u www-data -H env HOME=/tmp wp eval 'zen_webp_build_all();'
 *
 * @param int $limit Сколько файлов обработать за проход, 0 — все.
 * @return array Счётчики.
 */
function zen_webp_build_all( $limit = 0 ) {
	$dir = wp_get_upload_dir()['basedir'] ?? '';
	if ( ! $dir || ! is_dir( $dir ) ) {
		return array( 'error' => 'каталог загрузок не найден' );
	}
	$made = 0;
	$seen = 0;
	$it   = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST,
		RecursiveIteratorIterator::CATCH_GET_CHILD
	);
	foreach ( $it as $f ) {
		if ( ! $f->isFile() || ! preg_match( '~\.(jpe?g|png)$~i', $f->getFilename() ) ) {
			continue;
		}
		$seen++;
		if ( zen_webp_make( $f->getPathname() ) ) {
			$made++;
		}
		if ( $limit && $made >= $limit ) {
			break;
		}
	}
	return array( 'просмотрено' => $seen, 'создано' => $made );
}
