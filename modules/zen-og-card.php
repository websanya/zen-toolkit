<?php
/**
 * Карточка для соцсетей, собранная из полей владельца.
 *
 * Раньше это был PNG, нарисованный руками и загруженный в медиатеку: чтобы
 * поменять в нём слово, нужен был графический редактор. Здесь она рисуется
 * заново при каждом изменении данных владельца — Imagick, шрифт сайта,
 * 1200×630, тот же формат, что понимают все соцсети.
 *
 * Файл кладётся в uploads и отдаётся как обычная статика: генерация происходит
 * при сохранении настроек, а не на каждый запрос.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

const ZEN_CARD_W = 1200;
const ZEN_CARD_H = 630;
/*
 * Порог, ниже которого своя обложка записи заменяется карточкой.
 *
 * Отдельные константы, а не ZEN_CARD_W/H: те задают размер самой карточки, и
 * пока порог был ими же, опустить его без изменения генерации было нельзя.
 *
 * 600x315 — задокументированный минимум, с которого Facebook разворачивает
 * ссылку крупным превью, а не строчкой с миниатюрой сбоку. Telegram и ВКонтакте
 * снисходительнее. Прежние 1200x630 — это рекомендуемый размер, а не граница
 * между крупным превью и мелким, и как порог он был слишком строг: под него не
 * проходили четырнадцать записей, у которых обложка вполне годная, просто
 * снятая до эпохи ретины.
 */
const ZEN_CARD_MIN_W = 600;
const ZEN_CARD_MIN_H = 315;
// Доля высоты между полями, которую занимает снимок. 1.0 — во всю высоту.
const ZEN_CARD_PHOTO_SCALE = 0.55;
// Ширина колонки с текстом.
const ZEN_CARD_TEXT_W = 770;

/** Версия рисовалки. Меняется — карточка получает новое имя. */
const ZEN_CARD_REV = 4;

/**
 * Куда пишем. Имя файла зависит от содержимого.
 *
 * Раньше карточка всегда звалась og-card.jpg. Поменяешь имя, должность или
 * саму вёрстку — файл перезаписывается, а адрес прежний. Соцсети при этом
 * продолжают показывать старую картинку из своего кэша, и заставить их
 * перечитать нечем: у Facebook для этого есть отладчик, у X с 2023 года
 * ничего, у Telegram отдельный бот. То есть правка доходила бы месяцами.
 *
 * Теперь в имя входит отпечаток от всего, что видно на карточке, плюс версия
 * рисовалки. Изменилось что угодно — изменился адрес, и для соцсети это новая
 * картинка, которую она обязана скачать.
 */
function zen_card_paths() {
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'zen-card';
	$key = implode( '|', array(
		zen_owner( 'name' ),
		zen_owner( 'alt' ),
		zen_owner( 'job_title' ),
		zen_owner( 'org_name' ),
		implode( '·', (array) zen_card_topics() ),
		(string) zen_card_photo_path(),
		(string) ZEN_CARD_REV,
		(string) ZEN_CARD_PHOTO_SCALE,
		(string) ZEN_CARD_TEXT_W,
	) );
	$name = 'og-card-' . substr( md5( $key ), 0, 10 ) . '.jpg';
	return array(
		'dir'  => $dir,
		'file' => $dir . '/' . $name,
		'url'  => trailingslashit( $up['baseurl'] ) . 'zen-card/' . $name,
	);
}

/**
 * Убрать карточки прошлых версий.
 *
 * Вызывается после успешной отрисовки новой: старые адреса больше никому не
 * нужны, а соцсети уже получили новый.
 */
function zen_card_sweep( $keep ) {
	foreach ( (array) glob( dirname( $keep ) . '/og-card*' ) as $old ) {
		// И .webp тоже: рядом с картинкой nginx держит облегчённую копию, и
		// без этой строки от каждой прошлой карточки оставался бы двойник.
		if ( $old !== $keep && $old !== $keep . '.webp' ) {
			@unlink( $old );
		}
	}
}

/** Шрифт нужного начертания. */
function zen_card_font( $weight = 400 ) {
	return ZEN_DIR . 'assets/fonts/NunitoSans-' . ( 600 === $weight ? '600' : '400' ) . '.ttf';
}

/**
 * Строка тем внизу карточки.
 *
 * По умолчанию собирается из первых четырёх пунктов экспертизы: они и так
 * описывают, чем человек занимается. Если хочется другого набора или порядка —
 * поле «Темы на карточке» перебивает это.
 */
function zen_card_topics() {
	$manual = trim( (string) zen_owner( 'card_topics' ) );
	if ( '' !== $manual ) {
		return array_map( 'trim', explode( '·', $manual ) );
	}
	$items = zen_owner_lines( 'expertise' );
	return array_map(
		static function ( $s ) {
			// «Микрофронтенды» -> «микрофронтенды», аббревиатуры не трогаем.
			if ( preg_match( '/^[A-ZА-ЯЁ]{2,}/u', $s ) ) {
				return $s;
			}
			return mb_strtolower( mb_substr( $s, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $s, 1, null, 'UTF-8' );
		},
		$items
	);
}

/**
 * Собрать строку тем по ширине.
 *
 * Раньше строка резалась по переносу и обрывалась на полуслове — «…во все
 * процессы в ИТ и». Теперь пункты добавляются целиком, пока влезают, и лишние
 * просто не попадают на карточку.
 */
function zen_card_topics_line( Imagick $img, ImagickDraw $d, array $items, $max_width ) {
	$line = '';
	foreach ( $items as $item ) {
		$try = '' === $line ? $item : $line . ' · ' . $item;
		if ( $img->queryFontMetrics( $d, $try )['textWidth'] > $max_width ) {
			break;
		}
		$line = $try;
	}
	return $line;
}


/** Разбить строку на строки по ширине. */
function zen_card_wrap( Imagick $img, ImagickDraw $d, $text, $max_width ) {
	$words = preg_split( '/\s+/u', trim( $text ) );
	$lines = array();
	$cur   = '';
	foreach ( $words as $w ) {
		$try = '' === $cur ? $w : $cur . ' ' . $w;
		$m   = $img->queryFontMetrics( $d, $try );
		if ( $m['textWidth'] > $max_width && '' !== $cur ) {
			$lines[] = $cur;
			$cur     = $w;
		} else {
			$cur = $try;
		}
	}
	if ( '' !== $cur ) {
		$lines[] = $cur;
	}
	return $lines;
}

/**
 * Нарисовать карточку.
 *
 * @return string|WP_Error Путь к файлу или ошибка.
 */
function zen_card_render() {
	if ( ! class_exists( 'Imagick' ) ) {
		return new WP_Error( 'no_imagick', 'На сервере нет расширения Imagick — рисовать нечем.' );
	}
	if ( ! is_readable( zen_card_font( 400 ) ) || ! is_readable( zen_card_font( 600 ) ) ) {
		return new WP_Error( 'no_font', 'Не найден файл шрифта в assets/fonts.' );
	}

	$p = zen_card_paths();
	if ( ! is_dir( $p['dir'] ) && ! wp_mkdir_p( $p['dir'] ) ) {
		return new WP_Error( 'no_dir', 'Не удалось создать каталог ' . $p['dir'] );
	}

	// Поля страницы. От них считается всё: отступы текста слева, сторона
	// квадрата с фотографией и нижняя граница строки тем.
	$pad = 48;

	// Фотография — квадратом, а не полосой во всю высоту: снимки в медиатеке
	// чаще всего квадратные, и растягивать их на 630 пикселей значит срезать
	// бока. Квадрат ставим справа по центру, текст занимает остаток.
	$photo = zen_card_photo_path();
	// Снимок занимает 70% доступной по высоте площади, а не всю её: во всю
	// высоту он перевешивал текст. Уменьшённый квадрат прижат к правому полю
	// и центрирован по вертикали — сверху и снизу от него поровну.
	$photo_sz = (int) round( ( ZEN_CARD_H - $pad * 2 ) * ZEN_CARD_PHOTO_SCALE );
	$photo_x  = ZEN_CARD_W - $pad - $photo_sz;
	$photo_y  = (int) round( ( ZEN_CARD_H - $photo_sz ) / 2 );
	// Ширина текстовой колонки задана числом, а не вычисляется от позиции
	// снимка: иначе стоит уменьшить фото, и колонка расширяется, а кегль имени
	// подскакивает до потолка. Размер имени должен зависеть от длины имени,
	// а не от размера картинки рядом.
	$maxw     = ZEN_CARD_TEXT_W;

	try {
		$img = new Imagick();
		$img->newImage( ZEN_CARD_W, ZEN_CARD_H, new ImagickPixel( '#ffffff' ) );
		// JPEG, а не PNG: с фотографией PNG весил 245 КБ против ~80 КБ здесь при
		// том же виде. Фон белый — прозрачность карточке не нужна.
		$img->setImageFormat( 'jpeg' );
		$img->setImageCompression( Imagick::COMPRESSION_JPEG );

		if ( $photo ) {
			$ph = new Imagick( $photo );
			$ph->setImageBackgroundColor( new ImagickPixel( '#ffffff' ) );
			$ph = $ph->flattenImages();
			$ph->cropThumbnailImage( $photo_sz, $photo_sz );
			$img->compositeImage( $ph, Imagick::COMPOSITE_OVER, $photo_x, $photo_y );
			$ph->destroy();
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		// --- адрес сайта ---
		$d = new ImagickDraw();
		$d->setFont( zen_card_font( 400 ) );
		$d->setFontSize( 30 );
		$d->setFillColor( new ImagickPixel( '#6b6b6b' ) );
		// Верхнее поле раньше было зашито числом 118 и не следовало за $pad:
		// стоило уменьшить поля, и верх с низом разъезжались. Считаем базовую
		// линию от поля плюс высота надстрочной части — тогда видимый край
		// текста ровно на $pad, как и нижний край строки тем.
		$hm     = $img->queryFontMetrics( $d, (string) $host );
		$host_y = (int) round( $pad + $hm["ascender"] );
		$d->annotation( $pad, $host_y, (string) $host );
		$img->drawImage( $d );

		// --- имя: подбираем кегль, чтобы уместиться в одну строку ---
		$d = new ImagickDraw();
		$d->setFont( zen_card_font( 600 ) );
		$d->setFillColor( new ImagickPixel( '#0d0d0d' ) );
		/*
		 * Кегль имени подбираем под ДВЕ строки, а не под одну.
		 *
		 * Прежняя версия ужимала имя, лишь бы оно легло в строку: при колонке
		 * 550 пикселей «Александр Гончаров» на 72 не помещался (725 пикселей),
		 * и цикл опускал кегль примерно до 54. В ленте карточка показывается
		 * втрое мельче, и 54 превращались в 18 — имя ещё читалось, а всё
		 * остальное сливалось в серую кашу.
		 *
		 * Крупные две строки читаются с расстояния лучше, чем мелкая одна,
		 * поэтому берём самый большой кегль, при котором имя укладывается
		 * максимум в две строки.
		 */
		$name = zen_owner( 'name' );
		$size = 88;
		while ( $size > 60 ) {
			$d->setFontSize( $size );
			if ( count( zen_card_wrap( $img, $d, $name, $maxw ) ) <= 2 ) {
				break;
			}
			$size -= 4;
		}
		$d->setFontSize( $size );
		$name_lines = zen_card_wrap( $img, $d, $name, $maxw );
		$lh         = (int) round( $size * 1.12 );

		// Раскладку считаем сверху вниз и проверяем, что всё влезло по высоте.
		// Прошлая версия рисовала вслепую, и строка тем уезжала за нижний край.
		// Расстояние от адреса до имени оставляем прежним (132), чтобы менялись
		// поля, а не внутренний ритм блока.
		$y = $host_y + 132;
		foreach ( $name_lines as $line ) {
			$d->annotation( $pad, $y, $line );
			$y += $lh;
		}
		$img->drawImage( $d );

		// --- псевдоним ---
		// Со знаком @: без него «websanya» под именем читается как повтор домена
		// из верхней строки, а с ним — как имя аккаунта.
		$alias = trim( zen_owner( 'alt' ) );
		if ( '' !== $alias ) {
			if ( ! str_starts_with( $alias, '@' ) ) {
				$alias = '@' . $alias;
			}
			$da = new ImagickDraw();
			$da->setFont( zen_card_font( 400 ) );
			$da->setFontSize( 34 );
			$da->setFillColor( new ImagickPixel( '#6b6b6b' ) );
			/*
			 * Ставим псевдоним от базовой линии ФАМИЛИИ, а не от конца блока.
			 * После цикла $y уже сдвинут на целую строку вниз, и псевдоним
			 * повисал в пустоте на добрую сотню пикселей ниже имени. Теперь
			 * отступ считается от последней строки имени и равен 54 пикселям —
			 * псевдоним читается как подпись к имени, а не как отдельный блок.
			 */
			$alias_y = $y - $lh + 54;
			$da->annotation( $pad, $alias_y, $alias );
			$img->drawImage( $da );
			$y = $alias_y;    // базовая линия псевдонима
			$gap_after = 34;  // от неё до линейки
		}

		// --- линия ---
		// Раньше отступ вычислялся из кегля имени, и после появления псевдонима
		// линейка легла прямо на него. Теперь считаем от последней строки.
		$rule_y = $y + ( isset( $gap_after ) ? $gap_after : (int) round( $lh * 0.30 ) );
		$d = new ImagickDraw();
		$d->setStrokeColor( new ImagickPixel( '#dddddd' ) );
		$d->setStrokeWidth( 1 );
		$d->line( $pad, $rule_y, $photo ? $photo_x - 40 : ZEN_CARD_W - $pad, $rule_y );
		$img->drawImage( $d );

		// --- должность и работодатель ---
		$d = new ImagickDraw();
		// Полужирная, а не обычная: на превью вес читается раньше кегля.
		$d->setFont( zen_card_font( 600 ) );
		$d->setFillColor( new ImagickPixel( '#1f1f1f' ) );
		$sub = array_filter( array( trim( zen_owner( 'job_title' ) ), trim( zen_owner( 'org_name' ) ) ) );
		// Кегль подбираем так, чтобы должность легла в одну строку: иначе
		// «Заместитель технического / директора» переносится и последнее слово
		// висит в одиночестве.
		$ssize = 40;
		while ( $ssize > 32 ) {
			$d->setFontSize( $ssize );
			$fits = true;
			foreach ( $sub as $part ) {
				if ( $img->queryFontMetrics( $d, $part )['textWidth'] > $maxw ) {
					$fits = false;
					break;
				}
			}
			if ( $fits ) {
				break;
			}
			$ssize -= 2;
		}
		$d->setFontSize( $ssize );
		$slh = (int) round( $ssize * 1.35 );
		$y   = $rule_y + 58;
		foreach ( $sub as $part ) {
			foreach ( zen_card_wrap( $img, $d, $part, $maxw ) as $line ) {
				$d->annotation( $pad, $y, $line );
				$y += $slh;
			}
		}
		$img->drawImage( $d );

		// --- темы: прижаты к низу, но никогда не за край ---
		$items = zen_card_topics();
		if ( $items ) {
			$d = new ImagickDraw();
			// Полужирная и тёмная: строка тем — не сноска, а перечисление
			// того, чем человек занимается, и на превью она должна читаться.
			$d->setFont( zen_card_font( 600 ) );
			$d->setFillColor( new ImagickPixel( '#3a3a3a' ) );
			// Сначала пробуем уместить все темы мельче, и только если и так не
			// влезают — отбрасываем лишние. Иначе последний пункт пропадал молча.
			$tsize = 32;
			$all   = implode( ' · ', $items );
			while ( $tsize > 25 ) {
				$d->setFontSize( $tsize );
				if ( $img->queryFontMetrics( $d, $all )['textWidth'] <= $maxw ) {
					break;
				}
				$tsize -= 1;
			}
			$d->setFontSize( $tsize );
			$line = zen_card_topics_line( $img, $d, $items, $maxw );

			// Нижнее поле такое же, как верхнее: базовую линию поднимаем на
			// величину нижних выносных элементов, чтобы «у» и «р» не свисали
			// ниже условной границы.
			$dm   = $img->queryFontMetrics( $d, $line ?: 'x' );
			$ty   = (int) round( ZEN_CARD_H - $pad - abs( $dm['descender'] ) );
			$ty   = max( $ty, $y + 30 );
			if ( '' !== $line && $ty > $y ) {
				$d->annotation( $pad, $ty, $line );
				$img->drawImage( $d );
			}
		}

		$img->setImageCompressionQuality( 88 );
		$img->setSamplingFactors( array( '2x2', '1x1', '1x1' ) );
		$img->stripImage();
		$ok = $img->writeImage( $p['file'] );
		$img->destroy();
		if ( $ok ) {
			zen_card_sweep( $p['file'] );
		}
		if ( ! $ok ) {
			return new WP_Error( 'write_failed', 'Не удалось записать ' . $p['file'] );
		}
	} catch ( Exception $e ) {
		return new WP_Error( 'imagick', 'Imagick: ' . $e->getMessage() );
	}

	update_option( 'zen_card_built', time(), false );
	return $p['file'];
}

/** Путь к фотографии для карточки, если задана. */
function zen_card_photo_path() {
	$id = (int) zen_owner( 'card_photo' );
	if ( ! $id ) {
		return '';
	}
	$file = get_attached_file( $id );
	return ( $file && is_readable( $file ) ) ? $file : '';
}

/** Перерисовать при изменении данных владельца. */
function zen_card_rebuild() {
	zen_card_render();
}
add_action( 'zen_owner_saved', 'zen_card_rebuild' );

/**
 * Подставить карточку вместо дефолтной картинки Yoast.
 *
 * Своя обложка у записи и первая картинка из текста остаются нетронутыми — там
 * они уместнее общей карточки. Заменяем только тот случай, когда Yoast дошёл до
 * конца своей цепочки и подставил картинку по умолчанию: как раз её карточка и
 * должна собой заменить.
 */
function zen_card_as_default( $image ) {
	$p = zen_card_paths();
	if ( ! is_readable( $p['file'] ) ) {
		return $image;
	}
	if ( empty( $image ) ) {
		return $p['url'];
	}
	$social  = (array) get_option( 'wpseo_social', array() );
	$default = isset( $social['og_default_image'] ) ? (string) $social['og_default_image'] : '';
	if ( '' !== $default && untrailingslashit( $image ) === untrailingslashit( $default ) ) {
		return $p['url'];
	}
	// Картинка меньше порога разворачивается в соцсетях не крупной карточкой,
	// а строчкой с миниатюрой сбоку — то есть ссылка теряет весь смысл превью.
	// Порог — ZEN_CARD_MIN_W/H, см. комментарий при объявлении. Отдаём вместо
	// маленькой обложки свою карточку, она всегда ровно 1200×630.
	if ( ! zen_card_image_big_enough( $image ) ) {
		return $p['url'];
	}
	return $image;
}

/**
 * Достаточно ли картинка велика для крупной карточки в соцсетях.
 *
 * Размеры берём из метаданных вложения, а не запросом к файлу: адрес приходит
 * уже с нужной нарезкой, и по нему вложение находится обычным поиском ядра.
 * Не нашли — считаем, что велика: пропустить чужую картинку лучше, чем подменить
 * её своей по ошибке.
 *
 * @param string $url Адрес картинки.
 * @return bool
 */
function zen_card_image_big_enough( $url ) {
	$id = attachment_url_to_postid( $url );
	if ( ! $id ) {
		return true;
	}
	$base = basename( wp_parse_url( $url, PHP_URL_PATH ) );
	$meta = wp_get_attachment_metadata( $id );
	if ( ! $meta ) {
		return true;
	}
	$w = (int) ( $meta['width'] ?? 0 );
	$h = (int) ( $meta['height'] ?? 0 );
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) {
		if ( isset( $s['file'] ) && $s['file'] === $base ) {
			$w = (int) $s['width'];
			$h = (int) $s['height'];
			break;
		}
	}
	return $w >= ZEN_CARD_MIN_W && $h >= ZEN_CARD_MIN_H;
}
add_filter( 'wpseo_opengraph_image', 'zen_card_as_default', 20 );
/**
 * twitter:image — тот же файл, что и в og:image.
 *
 * Раньше на этот фильтр не вешались вовсе, и это было верно: Yoast возвращает
 * в него пустую строку осознанно, чтобы тег не печатался и X взял og:image.
 * А прежняя попытка его заполнить принимала эту пустоту за «Yoast ничего не
 * нашёл» и подставляла ОБЩУЮ карточку — 50 страниц из 50 выглядели в X
 * одинаково, хотя og:image у 41 из них свой.
 *
 * Возвращаемся к этому по другой причине и другим способом. X перестал
 * показывать карточки совсем: на запрос предпросмотра его собственный бэкенд
 * отдаёт пустую строку. С нашей стороны всё в порядке — Twitterbot получает и
 * страницу, и картинку, 200 на GET, HEAD и Range, — но проверить его
 * инструментами нельзя, валидатор карточек закрыт в 2023 году. Поэтому убираем
 * лишнюю переменную: пусть адрес картинки будет назван прямо, а не выведен из
 * og:image.
 *
 * Старая ошибка не повторяется: берём не общую карточку, а ровно тот адрес,
 * который ушёл в og:image ЭТОЙ страницы, — его запомнил zen_card_remember_image
 * на приоритете 99. Нечего вернуть — возвращаем пустоту, как было.
 *
 * @param string $image Значение, посчитанное Yoast (обычно пустая строка).
 * @return string
 */
function zen_card_twitter_image( $image ) {
	if ( ! empty( $GLOBALS['zen_card_og_image'] ) ) {
		return (string) $GLOBALS['zen_card_og_image'];
	}
	return $image;
}
add_filter( 'wpseo_twitter_image', 'zen_card_twitter_image', 99 );

/* ==========================================================================
   Превью в настройках
   ========================================================================== */

/**
 * Показать готовую карточку под её полями.
 *
 * Адрес дополняем меткой времени файла: иначе браузер показывал бы прошлую
 * версию из кэша, и правка выглядела бы как «ничего не изменилось».
 */
function zen_card_preview( $section ) {
	if ( 'Карточка для соцсетей' !== $section ) {
		return;
	}
	$p     = zen_card_paths();
	$exists = is_readable( $p['file'] );
	$url   = $exists ? add_query_arg( 'v', (int) filemtime( $p['file'] ), $p['url'] ) : '';
	$built = (int) get_option( 'zen_card_built', 0 );
	?>
	<div class="zen-preview">
		<?php if ( $exists ) : ?>
			<img src="<?php echo esc_url( $url ); ?>" alt="Карточка для соцсетей" />
			<p class="description">
				1200×630, <?php echo esc_html( size_format( filesize( $p['file'] ) ) ); ?>.
				<?php if ( $built ) : ?>
					Собрана <?php echo esc_html( wp_date( 'j F Y, H:i', $built ) ); ?>.
				<?php endif; ?>
				Перерисовывается сама при каждом сохранении этой страницы.
			</p>
		<?php else : ?>
			<p class="zen-missing"><strong>Карточка ещё не нарисована.</strong>
				Сохраните страницу или нажмите «Перерисовать».</p>
		<?php endif; ?>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=zen_card_rebuild' ), 'zen_card_rebuild' ) ); ?>">Перерисовать сейчас</a>
		</p>
	</div>
	<?php
}
add_action( 'zen_owner_section_after', 'zen_card_preview' );

/** Кнопка «Перерисовать». */
function zen_card_rebuild_request() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'zen_card_rebuild' ) ) {
		wp_die( 'Недостаточно прав.' );
	}
	$r   = zen_card_render();
	$arg = is_wp_error( $r ) ? array( 'zen_card' => 'error', 'zen_msg' => rawurlencode( $r->get_error_message() ) )
	                         : array( 'zen_card' => 'ok' );
	wp_safe_redirect( add_query_arg( $arg, admin_url( 'admin.php?page=' . ZEN_SLUG . '-owner' ) ) );
	exit;
}
add_action( 'admin_post_zen_card_rebuild', 'zen_card_rebuild_request' );

/** Сообщение о результате. */
function zen_card_notice() {
	if ( ! isset( $_GET['zen_card'] ) ) {
		return;
	}
	if ( 'ok' === $_GET['zen_card'] ) {
		echo '<div class="notice notice-success is-dismissible"><p>Карточка перерисована.</p></div>';
		return;
	}
	$msg = isset( $_GET['zen_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['zen_msg'] ) ) ) : '';
	echo '<div class="notice notice-error"><p>Не удалось нарисовать карточку. ' . esc_html( $msg ) . '</p></div>';
}
add_action( 'admin_notices', 'zen_card_notice' );

/*
 * Подпись к картинке в соцсетях: og:image:alt. (А-38)
 *
 * Тега не было ни на одной из 54 страниц, и дело не в пустых alt у вложений:
 * Yoast этой версии его не печатает в принципе. В презентере картинки
 * (src/presenters/open-graph/image-presenter.php) список дополнительных тегов
 * задан жёстко — width, height, type, — и фильтра под него нет.
 *
 * Поэтому печатаем сами, сразу за выводом Yoast: он отдаёт свой блок на
 * wp_head с приоритетом 1, мы встаём следом. Адрес картинки берём из того же
 * фильтра, которым подменяем мелкие обложки, — так подпись гарантированно
 * относится к той картинке, что реально ушла в тег.
 *
 * Текст — заголовок страницы: это ровно то, что на карточке изображено, и для
 * нарисованной карточки, и для обложки записи.
 */
function zen_card_remember_image( $image ) {
	$GLOBALS['zen_card_og_image'] = $image;
	return $image;
}
add_filter( 'wpseo_opengraph_image', 'zen_card_remember_image', 99 );

/* ==========================================================================
   Сведения о картинке — про ту, что реально ушла
   ========================================================================== */

/**
 * Тип, ширина и высота og:image берутся у подменённой картинки, а не у исходной.
 *
 * Yoast печатает og:image:type, og:image:width и og:image:height отдельными
 * тегами и берёт их у той картинки, которую нашёл САМ, — до того, как фильтр
 * wpseo_opengraph_image подменил адрес на нашу карточку. Пока обе картинки
 * совпадали по размеру, расхождение было видно только в типе: адрес вёл на
 * og-card.jpg, а тег объявлял image/png, потому что запасная картинка в
 * настройках Yoast — PNG.
 *
 * Это не косметика. Facebook сверяет заявленный тип с тем, что приходит, и при
 * несовпадении картинку отбрасывает: в журнале сервера видно, что за всё время
 * он ни разу не скачал og-card.jpg, хотя именно она стояла в og:image, — и
 * показывал пустое превью, подобрав вместо неё аватарку со страницы.
 *
 * Поэтому все три значения считаем заново, по файлу, который действительно
 * указан в og:image. Адрес запомнил zen_card_remember_image на приоритете 99,
 * то есть после всех подмен.
 */
function zen_card_real_image_data() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache = array();
	$url   = isset( $GLOBALS['zen_card_og_image'] ) ? (string) $GLOBALS['zen_card_og_image'] : '';
	if ( '' === $url ) {
		return $cache;
	}
	$up = wp_get_upload_dir();
	if ( empty( $up['baseurl'] ) || 0 !== strpos( $url, $up['baseurl'] ) ) {
		return $cache; // не наш файл — не выдумываем
	}
	$file = $up['basedir'] . substr( strtok( $url, '?#' ), strlen( $up['baseurl'] ) );
	if ( ! is_readable( $file ) ) {
		return $cache;
	}
	$size = @getimagesize( $file );
	if ( ! $size ) {
		return $cache;
	}
	$cache = array(
		'type'   => isset( $size['mime'] ) ? (string) $size['mime'] : '',
		'width'  => (int) $size[0],
		'height' => (int) $size[1],
	);
	return $cache;
}

/**
 * @param string $type Тип, который посчитал Yoast.
 * @return string
 */
function zen_card_fix_image_type( $type ) {
	$real = zen_card_real_image_data();
	return ! empty( $real['type'] ) ? $real['type'] : $type;
}
add_filter( 'wpseo_opengraph_image_type', 'zen_card_fix_image_type', 99 );

/**
 * @param int|string $width Ширина, которую посчитал Yoast.
 * @return int|string
 */
function zen_card_fix_image_width( $width ) {
	$real = zen_card_real_image_data();
	return ! empty( $real['width'] ) ? $real['width'] : $width;
}
add_filter( 'wpseo_opengraph_image_width', 'zen_card_fix_image_width', 99 );

/**
 * @param int|string $height Высота, которую посчитал Yoast.
 * @return int|string
 */
function zen_card_fix_image_height( $height ) {
	$real = zen_card_real_image_data();
	return ! empty( $real['height'] ) ? $real['height'] : $height;
}
add_filter( 'wpseo_opengraph_image_height', 'zen_card_fix_image_height', 99 );

function zen_card_print_image_alt() {
	if ( empty( $GLOBALS['zen_card_og_image'] ) ) {
		return;
	}
	$title = is_singular() ? get_the_title() : get_bloginfo( 'name' );
	$title = trim( wp_strip_all_tags( (string) $title ) );
	if ( '' === $title ) {
		return;
	}
	printf( "\t<meta property=\"og:image:alt\" content=\"%s\" />\n", esc_attr( $title ) );
}
add_action( 'wp_head', 'zen_card_print_image_alt', 2 );
