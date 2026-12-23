<?php
/**
 * Plugin Name: Schema — Person, Organization & podcast
 * Description: Чинит граф schema.org, который строит Yoast. Делает
 *              представителя сайта человеком с одним типом, должностью и
 *              работодателем; добавляет отдельный узел организации; помечает
 *              страницу «Обо мне» как ProfilePage; заводит PodcastSeries и
 *              PodcastEpisode для записей, у которых есть вложенный звук;
 *              раскодирует HTML-сущности, чтобы наружу не уходило `&amp;`
 *              посреди названия.
 *
 *              Данные берутся со страницы «Владелец», в коде их нет.
 * Version:     1.0.0
 * Author:      websanya
 *
 * @package websanya-seo
 */

defined( 'ABSPATH' ) || exit;

/* ==========================================================================
   Canonical identity — single source of truth for every schema string.
   ========================================================================== */

/**
 * The canonical bio. Third person, used verbatim in user meta, schema and the
 * press kit so an aggregator that sees two of them sees the same sentence.
 *
 * @return string
 */
function ws_schema_bio() {
	return zen_owner( 'bio' );
}


/**
 * @id of the employer node this plugin adds.
 *
 * @return string
 */
function ws_schema_org_id() {
	// Внутренний адрес узла. Каким он будет, разметке безразлично — важно лишь,
	// чтобы узел и ссылки на него совпадали. Раньше здесь стояло имя конкретного
	// работодателя, и на чужом сайте это выглядело бы странно.
	return home_url( '/#/schema/organization' );
}

/**
 * @id of the podcast series node.
 *
 * @return string
 */
function ws_schema_series_id() {
	return home_url( '/#/schema/podcast-series' );
}

/**
 * Verified profiles only. The site's own URL belongs in `url`, not `sameAs`,
 * and the previous x.com entry was never verified, so it is not carried over.
 *
 * @return string[]
 */
function ws_schema_same_as() {
	// Профили, для которых у Yoast есть поля, заполняются в профиле
	// пользователя — он подставит их сам. Здесь то, для чего поля нет.
	return zen_owner_lines( 'profiles' );
}

/**
 * Все профили владельца одним списком — и наши, и заполненные в Yoast.
 *
 * Нужен для rel="me": микроразметке хватает того, что Yoast соберёт сам, а
 * тегам в <head> надо перечислить всё, иначе подтвердится половина.
 *
 * Ник в поле X Yoast хранит без адреса — приводим к ссылке. Остальные поля
 * там уже полные адреса.
 */
function ws_profile_urls() {
	$out = array();

	$titles = (array) get_option( 'wpseo_titles' );
	$uid    = (int) ( $titles['company_or_person_user_id'] ?? 0 );
	if ( $uid ) {
		foreach ( array( 'facebook', 'instagram', 'linkedin', 'youtube', 'soundcloud', 'tumblr', 'pinterest', 'wikipedia' ) as $key ) {
			$v = trim( (string) get_user_meta( $uid, $key, true ) );
			if ( '' !== $v ) {
				$out[] = $v;
			}
		}
		$tw = trim( (string) get_user_meta( $uid, 'twitter', true ) );
		if ( '' !== $tw ) {
			$out[] = preg_match( '~^https?://~i', $tw ) ? $tw : 'https://x.com/' . ltrim( $tw, '@' );
		}
	}

	$out = array_merge( $out, zen_owner_lines( 'profiles' ) );

	// Только http(s): mailto в rel="me" некоторые проверяльщики принимают, но
	// Mastodon по нему подтвердить не может, а лишний тег путает.
	$out = array_values( array_unique( array_filter( $out, static function ( $u ) {
		return (bool) preg_match( '~^https?://~i', $u );
	} ) ) );

	return $out;
}

/**
 * rel="me" в <head>.
 *
 * Это способ сказать «вот другие мои места» так, чтобы машина поверила.
 * Mastodon по такой ссылке ставит зелёную галочку у поля в профиле, IndieAuth
 * пускает по ней в чужие сервисы, а поисковик получает ещё одно подтверждение,
 * что Person на сайте и профиль на Хабре — один человек.
 *
 * ⚠️ Подтверждение ДВУСТОРОННЕЕ. Пока в самом профиле нет обратной ссылки на
 * websanya.ru, наш тег остаётся заявкой, а не доказательством. Обратные ссылки
 * ставит владелец руками в каждом профиле.
 *
 * Ссылки в <head>, а не в тексте страницы: видимого списка профилей на сайте
 * нет, а придумывать его ради разметки — менять содержание ради машины.
 * Mastodon и IndieAuth одинаково принимают и <link> в <head>, и <a> в теле.
 */
function ws_rel_me() {
	$urls = ws_profile_urls();

	/*
	 * Ссылка на самого себя — не описка.
	 *
	 * В Fediverse сайт и есть учётная запись: адрес актора указывает на
	 * websanya.ru. Mastodon ставит галочку у поля профиля так: берёт адрес из
	 * поля, идёт по нему и ищет на странице rel="me" обратно на профиль. Для
	 * поля «Сайт» и то, и другое — этот сайт, поэтому обратная ссылка ведёт
	 * сюда же. Доказательством при этом остаётся владение доменом: актора
	 * отдаёт он сам.
	 *
	 * Остальные поля профиля подтверждаются обычным двусторонним способом:
	 * у GitHub обратная ссылка уже стоит, у Telegram её поставить негде.
	 */
	/*
	 * Оба написания. Mastodon сверяет адрес из ссылки с адресом профиля, а у
	 * профиля он объявлен без завершающего слэша (`url` актора —
	 * `https://websanya.ru`), тогда как home_url('/') даёт со слэшем. Сверка
	 * может оказаться посимвольной, поэтому кладём и то, и другое: лишний тег
	 * ничего не стоит, а несовпадение на один символ стоило бы галочки.
	 */
	array_unshift( $urls, home_url( '/' ), untrailingslashit( home_url( '/' ) ) );

	foreach ( array_unique( $urls ) as $url ) {
		printf( '<link rel="me" href="%s" />' . "\n", esc_url( $url ) );
	}
}
add_action( 'wp_head', 'ws_rel_me', 3 );



/**
 * Actual working areas, not keyword spam.
 *
 * @return string[]
 */
function ws_schema_knows_about() {
	return zen_owner_lines( 'expertise' );
}


/* ==========================================================================
   Person
   ========================================================================== */

/**
 * Rebuild the site representative.
 *
 * Yoast ships this node as `["Person","Organization"]`, which asserts that a
 * human being is also a company, and drags in `logo` — an Organization-only
 * property that is invalid on a Person once the dual type is dropped.
 *
 * @param array $data    The Person piece.
 * @param mixed $context Yoast meta tags context (unused, kept for the signature).
 *
 * @return array
 */
function ws_schema_person( $data, $context = null ) {
	unset( $context );

	if ( ! is_array( $data ) ) {
		return $data;
	}

	$data['@type'] = 'Person';
	unset( $data['logo'] );

	$data['name']       = zen_owner( 'name' );
	$data['givenName']  = zen_owner( 'given' );
	$data['familyName'] = zen_owner( 'family' );
	// The handle is the same on every profile in sameAs, so it is the strongest
	// disambiguator from namesakes — and Google's Profile Page rich result reads
	// alternateName as the account handle.
	//
	// Both spellings go out together. People search for the Cyrillic form and the
	// profiles all carry the Latin one; listing them side by side is the only way
	// a search engine learns they name the same person. Schema.org allows an array
	// here, and a single value stays a string so nothing changes when the second
	// field is left empty.
	$alt = array_values( array_filter( array_map( 'trim', array( zen_owner( 'alt_ru' ), zen_owner( 'alt' ) ) ) ) );
	if ( $alt ) {
		$data['alternateName'] = ( 1 === count( $alt ) ) ? $alt[0] : $alt;
	}
	$data['url']         = home_url( '/' );
	$data['email']       = zen_owner( 'email' );
	$data['jobTitle']    = zen_owner( 'job_title' );
	$data['description'] = ws_schema_bio();
	$data['worksFor']    = array( '@id' => ws_schema_org_id() );


	$data['knowsAbout'] = ws_schema_knows_about();



	// Профили держит Yoast: «Пользователи → Профиль → соцсети». Раньше список
	// был зашит здесь и ЗАТИРАЛ настройки — заполняй их сколько угодно, толку
	// ноль. Теперь только дополняем тем, для чего у Yoast поля нет (телеграм,
	// страница на сайте работодателя), и убираем возможные повторы.
	$data['sameAs'] = array_values( array_unique( array_merge(
		(array) ( $data['sameAs'] ?? array() ),
		ws_schema_same_as()
	) ) );

	return $data;
}
add_filter( 'wpseo_schema_person', 'ws_schema_person', 10, 2 );

/* ==========================================================================
   Graph assembly
   ========================================================================== */

/**
 * Find the @id of the Person node Yoast put in the graph.
 *
 * @param array $graph The schema graph.
 *
 * @return string Empty string when the graph has no Person.
 */
function ws_schema_find_person_id( array $graph ) {
	foreach ( $graph as $piece ) {
		if ( ! is_array( $piece ) || empty( $piece['@id'] ) || ! isset( $piece['@type'] ) ) {
			continue;
		}
		$types = (array) $piece['@type'];
		if ( in_array( 'Person', $types, true ) ) {
			return (string) $piece['@id'];
		}
	}
	return '';
}

/**
 * The employer node. Referenced from Person.worksFor.
 *
 * @return array
 */
function ws_schema_organization_node() {
	$node = array(
		'@type'         => 'Organization',
		'@id'           => ws_schema_org_id(),
		'name'          => zen_owner( 'org_name' ),
		'alternateName' => zen_owner( 'org_alt' ),
		'url'           => zen_owner( 'org_url' ),
	);
	return $node;
}

/* ==========================================================================
   Podcast — «Беседы на диване»
   ========================================================================== */

/**
 * Parse the WordPress `enclosure` post meta into url / length / mime / extras.
 *
 * @param int $post_id Post ID.
 *
 * @return array|null Null when the post has no audio enclosure — i.e. it is not
 *                    a podcast episode and must not get podcast schema.
 */
function ws_schema_enclosure( $post_id ) {
	$raw = get_post_meta( $post_id, 'enclosure', true );
	if ( ! is_string( $raw ) || $raw === '' ) {
		return null;
	}

	$parts = explode( "\n", $raw );
	$url   = isset( $parts[0] ) ? trim( $parts[0] ) : '';
	$mime  = isset( $parts[2] ) ? trim( $parts[2] ) : '';

	if ( $url === '' || strpos( $mime, 'audio/' ) !== 0 ) {
		return null;
	}

	// The fourth "line" is a serialized array whose own values contain newlines,
	// so everything from index 3 onwards has to be glued back together first.
	$extra = array();
	if ( isset( $parts[3] ) ) {
		$serialized = trim( implode( "\n", array_slice( $parts, 3 ) ) );
		$maybe = is_serialized( $serialized ) ? @unserialize( $serialized, array( 'allowed_classes' => false ) ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- legacy enclosure array.
		if ( is_array( $maybe ) ) {
			$extra = $maybe;
		}
	}

	return array(
		// The old enclosures were written before the site moved to TLS.
		'url'      => set_url_scheme( $url, 'https' ),
		'length'   => isset( $parts[1] ) ? (int) trim( $parts[1] ) : 0,
		'mime'     => $mime,
		'duration' => isset( $extra['duration'] ) && is_scalar( $extra['duration'] ) ? (string) $extra['duration'] : '',
	);
}

/**
 * `01:30:22` / `55:22` -> `PT1H30M22S`.
 *
 * @param string $hms Clock-style duration.
 *
 * @return string Empty string when it cannot be parsed.
 */
function ws_schema_iso_duration( $hms ) {
	if ( ! preg_match( '/^(?:(\d+):)?(\d+):(\d+)$/', trim( $hms ), $m ) ) {
		return '';
	}
	$h = (int) ( $m[1] !== '' ? $m[1] : 0 );
	$i = (int) $m[2];
	$s = (int) $m[3];

	$out = 'PT';
	if ( $h ) {
		$out .= $h . 'H';
	}
	if ( $i ) {
		$out .= $i . 'M';
	}
	if ( $s || $out === 'PT' ) {
		$out .= $s . 'S';
	}
	return $out;
}

/**
 * The series node. Its home is the podcast category archive; its feed is the
 * PowerPress feed that Apple Podcasts already subscribes to.
 *
 * @param string $person_id Person @id.
 *
 * @return array
 */
function ws_schema_series_node( $person_id ) {
	$node = array(
		'@type'       => 'PodcastSeries',
		'@id'         => ws_schema_series_id(),
		'name'        => 'Беседы на диване',
		'url'         => home_url( '/category/podcast/' ),
		// Описание берём у самого сайта: своего поля заводить не стали — подкаст
		// есть далеко не у каждого, а лишнее поле в админке дороже точности.
		'description' => get_bloginfo( 'description' ),
		'webFeed'     => home_url( '/feed/podcast/' ),
		'inLanguage'  => 'ru-RU',
	);
	if ( $person_id !== '' ) {
		$node['author']    = array( '@id' => $person_id );
		$node['publisher'] = array( '@id' => $person_id );
	}
	return $node;
}

/**
 * The episode node for a single podcast post.
 *
 * @param WP_Post $post       The episode post.
 * @param array   $enclosure  Parsed enclosure.
 * @param string  $person_id  Person @id.
 * @param string  $webpage_id WebPage @id of the post, for mainEntityOfPage.
 *
 * @return array
 */
function ws_schema_episode_node( $post, array $enclosure, $person_id, $webpage_id = '' ) {
	$permalink = get_permalink( $post );

	$audio = array(
		'@type'      => 'AudioObject',
		'contentUrl' => $enclosure['url'],
	);
	if ( $enclosure['mime'] !== '' ) {
		$audio['encodingFormat'] = $enclosure['mime'];
	}
	if ( $enclosure['length'] > 0 ) {
		$audio['contentSize'] = (string) $enclosure['length'];
	}

	$iso = ws_schema_iso_duration( $enclosure['duration'] );
	if ( $iso !== '' ) {
		$audio['duration'] = $iso;
	}

	$node = array(
		'@type'           => 'PodcastEpisode',
		'@id'             => $permalink . '#podcast-episode',
		'name'            => get_the_title( $post ),
		'url'             => $permalink,
		'datePublished'   => get_post_time( DATE_W3C, false, $post ),
		'inLanguage'      => 'ru-RU',
		'partOfSeries'    => array( '@id' => ws_schema_series_id() ),
		'associatedMedia' => $audio,
	);

	if ( $webpage_id !== '' ) {
		$node['mainEntityOfPage'] = array( '@id' => $webpage_id );
	}

	if ( $iso !== '' ) {
		$node['duration'] = $iso;
	}

	// Episode numbers live in the titles: "… #10", "… подкаст #3".
	if ( preg_match_all( '/#\s*(\d+)/u', get_the_title( $post ), $m ) ) {
		$node['episodeNumber'] = (int) end( $m[1] );
	}

	$excerpt = get_the_excerpt( $post );
	if ( is_string( $excerpt ) && $excerpt !== '' ) {
		$node['description'] = wp_strip_all_tags( $excerpt );
	}

	if ( $person_id !== '' ) {
		$node['author'] = array( '@id' => $person_id );
	}

	return $node;
}

/* ==========================================================================
   Hygiene
   ========================================================================== */

/**
 * Decode HTML entities everywhere in the graph.
 *
 * JSON-LD is not HTML: a literal `&amp;` in a schema string is read as those
 * five characters by every consumer. The loop is bounded because the source of
 * this bug was a double-encoded user bio, and a single pass would leave `&amp;`
 * behind.
 *
 * @param mixed $value Any graph fragment.
 *
 * @return mixed
 */
function ws_schema_decode_entities( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'ws_schema_decode_entities', $value );
	}
	if ( ! is_string( $value ) || strpos( $value, '&' ) === false ) {
		return $value;
	}
	for ( $i = 0; $i < 3; $i++ ) {
		$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $decoded === $value ) {
			break;
		}
		$value = $decoded;
	}
	return $value;
}

/**
 * Assemble everything this plugin adds, then run the decode pass over the
 * finished graph so Yoast's own strings are covered too.
 *
 * @param array $graph   The schema graph.
 * @param mixed $context Yoast meta tags context (unused).
 *
 * @return array
 */
function ws_schema_graph( $graph, $context = null ) {
	unset( $context );

	if ( ! is_array( $graph ) ) {
		return $graph;
	}

	$person_id = ws_schema_find_person_id( $graph );

	if ( $person_id !== '' ) {
		$graph[] = ws_schema_organization_node();
	}

	// Locate Yoast's WebPage piece once; both branches below need it.
	$webpage_index = null;
	$webpage_id    = '';
	foreach ( $graph as $i => $piece ) {
		if ( is_array( $piece ) && isset( $piece['@type'] ) && in_array( 'WebPage', (array) $piece['@type'], true ) ) {
			$webpage_index = $i;
			$webpage_id    = isset( $piece['@id'] ) ? (string) $piece['@id'] : '';
			break;
		}
	}


	// Тип ProfilePage назначается настройкой Yoast (вкладка «Схема» у страницы).
	// Сам Yoast mainEntity не добавляет, а для ProfilePage он обязателен: именно
	// он говорит, о ком профиль. Ставим везде, где тип назначен, без привязки
	// к конкретному слагу.
	if ( $webpage_index !== null && $person_id !== '' ) {
		$types = (array) ( $graph[ $webpage_index ]['@type'] ?? array() );
		if ( in_array( 'ProfilePage', $types, true ) && empty( $graph[ $webpage_index ]['mainEntity'] ) ) {
			$graph[ $webpage_index ]['mainEntity'] = array( '@id' => $person_id );
		}
	}
	// Podcast: episodes only, plus the series on its own archive.
	if ( is_singular( 'post' ) ) {
		$post      = get_post();
		$enclosure = $post ? ws_schema_enclosure( $post->ID ) : null;
		if ( $enclosure ) {
			$graph[] = ws_schema_series_node( $person_id );
			$graph[] = ws_schema_episode_node( $post, $enclosure, $person_id, $webpage_id );
		}
	} elseif ( is_category( 'podcast' ) ) {
		$graph[] = ws_schema_series_node( $person_id );
		// Point the archive's CollectionPage at the series so the node is not
		// left dangling in the graph.
		foreach ( $graph as $i => $piece ) {
			if ( is_array( $piece ) && isset( $piece['@type'] ) && in_array( 'CollectionPage', (array) $piece['@type'], true ) ) {
				$graph[ $i ]['mainEntity'] = array( '@id' => ws_schema_series_id() );
				break;
			}
		}
	}

	return ws_schema_decode_entities( $graph );
}
add_filter( 'wpseo_schema_graph', 'ws_schema_graph', 20, 2 );

/**
 * Guarantee a sane dateModified on posts.
 *
 * @param array $data    The Article/BlogPosting piece.
 * @param mixed $context Yoast meta tags context (unused).
 *
 * @return array
 */
function ws_schema_article( $data, $context = null ) {
	unset( $context );

	if ( ! is_array( $data ) ) {
		return $data;
	}

	// Yoast emits ["Article","BlogPosting"]. BlogPosting is a subclass of
	// Article, so the pair says nothing the narrower type does not.
	if ( isset( $data['@type'] ) && in_array( 'BlogPosting', (array) $data['@type'], true ) ) {
		$data['@type'] = 'BlogPosting';
	}

	$post = get_post();
	if ( ! $post ) {
		return $data;
	}

	if ( empty( $data['datePublished'] ) ) {
		$data['datePublished'] = get_post_time( DATE_W3C, false, $post );
	}
	// A missing or backwards dateModified is worse than none: fall back to the
	// publication date rather than emitting something a crawler will distrust.
	if ( empty( $data['dateModified'] ) || strtotime( $data['dateModified'] ) < strtotime( $data['datePublished'] ) ) {
		$data['dateModified'] = $data['datePublished'];
	}

	return $data;
}
add_filter( 'wpseo_schema_article', 'ws_schema_article', 10, 2 );
