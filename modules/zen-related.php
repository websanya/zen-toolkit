<?php
/**
 * Блок «Ещё по теме»: соседи по смыслу, а не по дате.
 *
 * Существующая навигация ведёт по хронологии — дочитал про дабстеп, попал
 * на подкаст о работе в поликлинике. Этот блок ведёт по смыслу.
 *
 * Как считается похожесть. Общая метка — 3 очка, общая рубрика — 1, каждое
 * совпавшее значимое слово заголовка — 1. Метка «uwebdesign» намеренно весит
 * 1: она стоит на девяти записях, восемь из которых подкасты, и с полным
 * весом замкнула бы подкасты друг на друга — то есть выродилась бы ровно
 * в ту хронологию, от которой мы уходим. Дата в счёт не входит совсем,
 * она только разрешает ничьи: иначе свежие записи вытесняли бы подходящие.
 *
 * Если у лучшего кандидата меньше трёх очков — блока нет. Пустой блок честнее
 * трёх случайных карточек: они обесценивают его, и в следующий раз читатель
 * туда не посмотрит.
 *
 * Результат лежит в постмете: едет с дампом, виден в базе глазами и не
 * зависит от кэша. Пересчитывается весь разом при каждом сохранении — сорок
 * записей считаются за доли секунды, а частичный пересчёт оставлял бы
 * односторонние связи.
 *
 * @package zen-toolkit
 */

defined( 'ABSPATH' ) || exit;

/** Сколько карточек показываем. */
defined( 'ZEN_REL_COUNT' ) || define( 'ZEN_REL_COUNT', (int) zen_setting( 'rel_count' ) );

/** Порог: ниже — блока нет. */
defined( 'ZEN_REL_MIN_SCORE' ) || define( 'ZEN_REL_MIN_SCORE', (int) zen_setting( 'rel_min_score' ) );

/** Веса. */
defined( 'ZEN_REL_W_TAG' ) || define( 'ZEN_REL_W_TAG', (int) zen_setting( 'rel_w_tag' ) );
defined( 'ZEN_REL_W_CAT' ) || define( 'ZEN_REL_W_CAT', (int) zen_setting( 'rel_w_cat' ) );
defined( 'ZEN_REL_W_TITLE' ) || define( 'ZEN_REL_W_TITLE', (int) zen_setting( 'rel_w_title' ) );

/** Метки-«места действия»: связывают слабо, вес как у рубрики. */
function zen_rel_weak_tags() {
	return (array) apply_filters( 'zen_rel_weak_tags', array( 'uwebdesign' ) );
}

/** Постмета. */
const ZEN_REL_META  = '_zen_related';
const ZEN_REL_PIN   = '_zen_related_pin';
const ZEN_REL_BLOCK = '_zen_related_block';

/**
 * Слова заголовка, по которым имеет смысл сравнивать.
 *
 * Русский язык словоизменителен: «музыка» и «музыкальный» — одно слово для
 * читателя и два разных для строкового сравнения. Полноценная лемматизация
 * тут избыточна, поэтому длинные слова обрезаются до пяти букв: этого хватает,
 * чтобы «музык» встретился в обоих, и мало, чтобы склеились разные корни.
 *
 * @param string $title Заголовок.
 * @return array Набор основ.
 */
function zen_rel_title_stems( $title ) {
	$stop = array(
		'как', 'что', 'это', 'или', 'для', 'про', 'все', 'еще', 'уже', 'так',
		'его', 'она', 'они', 'наш', 'мой', 'при', 'над', 'под', 'без', 'меня',
		'нас', 'год', 'года', 'году', 'нибудь', 'почему', 'зачем', 'когда',
		'куда', 'если', 'чтобы', 'быть', 'есть', 'один', 'два', 'три',
		'новый', 'новая', 'новое', 'самый', 'очень', 'также', 'таки',
		'the', 'and', 'for', 'with', 'you', 'your',
	);

	$t = mb_strtolower( wp_strip_all_tags( $title ), 'UTF-8' );
	$t = preg_replace( '~[^\p{L}\p{N}\s]+~u', ' ', $t );
	$out = array();
	foreach ( preg_split( '~\s+~u', trim( $t ) ) as $w ) {
		if ( '' === $w || mb_strlen( $w ) < 4 || in_array( $w, $stop, true ) ) {
			continue;
		}
		$out[] = ( mb_strlen( $w ) > 5 ) ? mb_substr( $w, 0, 5 ) : $w;
	}
	return array_values( array_unique( $out ) );
}

/**
 * Пересчитать соседей у всех записей.
 *
 * Данные читаются один раз, сравнение идёт в памяти: сорок записей — это
 * 780 пар, считать их дешевле, чем ходить в базу за каждой.
 *
 * @return array Сводка.
 */
function zen_rel_rebuild_all() {
	$posts = get_posts( array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'numberposts' => -1,
	) );

	$data = array();
	foreach ( $posts as $p ) {
		$data[ $p->ID ] = array(
			'tags'  => wp_get_post_terms( $p->ID, 'post_tag', array( 'fields' => 'slugs' ) ),
			'names' => wp_get_post_terms( $p->ID, 'post_tag', array( 'fields' => 'names' ) ),
			'cats'  => wp_get_post_terms( $p->ID, 'category', array( 'fields' => 'ids' ) ),
			'stems' => zen_rel_title_stems( $p->post_title ),
			'time'  => (int) get_post_time( 'U', true, $p ),
		);
	}

	$weak = array_map( 'mb_strtolower', zen_rel_weak_tags() );
	$with = 0;

	foreach ( $data as $id => $a ) {
		$pinned  = array_map( 'intval', (array) get_post_meta( $id, ZEN_REL_PIN, true ) );
		$blocked = array_map( 'intval', (array) get_post_meta( $id, ZEN_REL_BLOCK, true ) );

		$scored = array();
		foreach ( $data as $other => $b ) {
			if ( $other === $id || in_array( $other, $blocked, true ) ) {
				continue;
			}

			$score = 0;
			foreach ( array_intersect( $a['names'], $b['names'] ) as $name ) {
				$score += in_array( mb_strtolower( $name ), $weak, true ) ? ZEN_REL_W_CAT : ZEN_REL_W_TAG;
			}
			$score += count( array_intersect( $a['cats'], $b['cats'] ) ) * ZEN_REL_W_CAT;
			$score += count( array_intersect( $a['stems'], $b['stems'] ) ) * ZEN_REL_W_TITLE;

			if ( $score > 0 ) {
				$scored[ $other ] = array( 'score' => $score, 'gap' => abs( $a['time'] - $b['time'] ) );
			}
		}

		// Сортировка: сначала очки, при равенстве — кто ближе по времени.
		uasort(
			$scored,
			static function ( $x, $y ) {
				if ( $x['score'] !== $y['score'] ) {
					return $y['score'] <=> $x['score'];
				}
				return $x['gap'] <=> $y['gap'];
			}
		);

		$list = array();

		// Прибитые руками идут первыми и порога не спрашивают.
		foreach ( $pinned as $pin ) {
			if ( isset( $data[ $pin ] ) && ! in_array( $pin, $blocked, true ) ) {
				$list[] = $pin;
			}
		}

		// Порог спрашивается у КАЖДОГО кандидата, а не только у лучшего.
		// Иначе к одному сильному соседу добирались бы двое случайных —
		// с единственным очком за общую рубрику, то есть ни за что.
		// Лучше показать одну карточку, чем три, из которых две наугад.
		foreach ( $scored as $cand => $info ) {
			if ( count( $list ) >= ZEN_REL_COUNT ) {
				break;
			}
			if ( $info['score'] < ZEN_REL_MIN_SCORE ) {
				break; // Список отсортирован: дальше только хуже.
			}
			if ( ! in_array( $cand, $list, true ) ) {
				$list[] = $cand;
			}
		}

		$list = array_slice( $list, 0, ZEN_REL_COUNT );
		if ( $list ) {
			update_post_meta( $id, ZEN_REL_META, $list );
			$with++;
		} else {
			delete_post_meta( $id, ZEN_REL_META );
		}
	}

	return array( 'записей' => count( $data ), 'с блоком' => $with, 'без блока' => count( $data ) - $with );
}

/**
 * Пересчёт при сохранении.
 *
 * Считаем всё: новая запись меняет соседей не только себе. Пост про Челябинск
 * должен появиться в блоке у «Лилии», а не ждать, пока «Лилию» тоже сохранят.
 *
 * @param int     $post_id Идентификатор.
 * @param WP_Post $post    Запись.
 */
function zen_rel_on_save( $post_id, $post = null ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	$post = $post ? $post : get_post( $post_id );
	if ( ! $post || wp_is_post_revision( $post ) || 'post' !== $post->post_type ) {
		return;
	}
	zen_rel_rebuild_all();
}
add_action( 'save_post', 'zen_rel_on_save', 30, 2 );
add_action( 'before_delete_post', 'zen_rel_on_save', 30 );

/* ==========================================================================
   Вывод
   ========================================================================== */
/**
 * Показать блок под записью.
 */
function zen_rel_render() {
	if ( ! is_singular( 'post' ) ) {
		return;
	}
	$ids = array_filter( array_map( 'intval', (array) get_post_meta( get_the_ID(), ZEN_REL_META, true ) ) );
	if ( ! $ids ) {
		return;
	}

	$cards = '';
	foreach ( $ids as $id ) {
		$p = get_post( $id );
		if ( ! $p || 'publish' !== $p->post_status ) {
			continue;
		}
		// alt не задаём: WordPress подставит описание вложения. Раньше здесь
		// стояла пустая строка — картинка карточки считалась декоративной, раз
		// заголовок записи стоит рядом. Владелец решил, что обложка тоже
		// содержание и должна быть описана везде, включая ленту и этот блок.
		$thumb = get_the_post_thumbnail( $p, 'zen-index-700', array( 'loading' => 'lazy' ) );
		$cards .= sprintf(
			'<li class="zen-rel__item"><a class="zen-rel__link" href="%1$s">%2$s<span class="zen-rel__text"><span class="zen-rel__title">%3$s</span><time class="zen-rel__date" datetime="%4$s">%5$s</time></span></a></li>',
			esc_url( get_permalink( $p ) ),
			$thumb ? '<span class="zen-rel__pic">' . $thumb . '</span>' : '',
			esc_html( get_the_title( $p ) ),
			esc_attr( get_the_date( DATE_W3C, $p ) ),
			esc_html( get_the_date( 'd.m.Y', $p ) )
		);
	}
	if ( '' === $cards ) {
		return;
	}

	printf(
		'<section class="zen-rel" aria-labelledby="zen-rel-title"><h2 class="zen-rel__head" id="zen-rel-title">%1$s</h2><ul class="zen-rel__list">%2$s</ul></section>',
		esc_html__( 'Ещё по теме', 'zen-toolkit' ),
		$cards // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- собрано выше с экранированием.
	);
}
// Хук kadence_single_after_inner_content печатает ВНУТРИ <article>, рядом
// со строкой рубрик. Но подборка чужих записей — не часть этой статьи:
// article описывает один самостоятельный материал, а рекомендации к нему
// не относятся, их нельзя вынуть вместе со статьёй и переиспользовать.
// kadence_single_after_content печатает сразу за </article> — там место
// собственной секции, соседней со статьёй и с комментариями.
add_action( 'kadence_single_after_content', 'zen_rel_render', 10 );

/* ==========================================================================
   Ручная правка в редакторе
   ========================================================================== */
/**
 * Блок в редакторе записи.
 */
function zen_rel_metabox() {
	add_meta_box( 'zen-related', 'Ещё по теме', 'zen_rel_metabox_render', 'post', 'side', 'default' );
}
add_action( 'add_meta_boxes', 'zen_rel_metabox' );

/**
 * Содержимое блока: что подобрано, что можно убрать, что добавить.
 *
 * @param WP_Post $post Запись.
 */
function zen_rel_metabox_render( $post ) {
	wp_nonce_field( 'zen_rel_save', 'zen_rel_nonce' );

	$current = array_filter( array_map( 'intval', (array) get_post_meta( $post->ID, ZEN_REL_META, true ) ) );
	$pinned  = array_filter( array_map( 'intval', (array) get_post_meta( $post->ID, ZEN_REL_PIN, true ) ) );
	$blocked = array_filter( array_map( 'intval', (array) get_post_meta( $post->ID, ZEN_REL_BLOCK, true ) ) );

	echo '<p style="margin-top:0;color:#666">Подобрано автоматически. Снимите галочку, чтобы убрать запись навсегда, или выберите свою — она встанет первой.</p>';

	if ( $current ) {
		echo '<ul style="margin:0 0 12px">';
		foreach ( $current as $id ) {
			printf(
				'<li style="margin:0 0 6px"><label><input type="checkbox" name="zen_rel_keep[]" value="%1$d" checked> %2$s%3$s</label></li>',
				(int) $id,
				esc_html( get_the_title( $id ) ),
				in_array( $id, $pinned, true ) ? ' <em style="color:#666">(прибита)</em>' : ''
			);
		}
		echo '</ul>';
	} else {
		echo '<p><em>Похожих не нашлось — блок не показывается.</em></p>';
	}

	// Сорок записей: обычный список честнее и быстрее живого поиска.
	$all = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'exclude' => array( $post->ID ) ) );
	echo '<p><label for="zen_rel_add"><strong>Добавить свою</strong></label><br>';
	echo '<select name="zen_rel_add" id="zen_rel_add" style="width:100%"><option value="">— не добавлять —</option>';
	foreach ( $all as $p ) {
		printf( '<option value="%d">%s</option>', (int) $p->ID, esc_html( get_the_title( $p ) ) );
	}
	echo '</select></p>';

	if ( $blocked ) {
		echo '<p style="color:#666"><strong>Убраны:</strong><br>';
		foreach ( $blocked as $id ) {
			printf(
				'<label style="display:block"><input type="checkbox" name="zen_rel_unblock[]" value="%d"> вернуть «%s»</label>',
				(int) $id,
				esc_html( get_the_title( $id ) )
			);
		}
		echo '</p>';
	}
}

/**
 * Сохранить правки.
 *
 * @param int $post_id Идентификатор.
 */
function zen_rel_metabox_save( $post_id ) {
	if ( ! isset( $_POST['zen_rel_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['zen_rel_nonce'] ) ), 'zen_rel_save' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$shown   = array_filter( array_map( 'intval', (array) get_post_meta( $post_id, ZEN_REL_META, true ) ) );
	$keep    = isset( $_POST['zen_rel_keep'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['zen_rel_keep'] ) ) : array();
	$pinned  = array_filter( array_map( 'intval', (array) get_post_meta( $post_id, ZEN_REL_PIN, true ) ) );
	$blocked = array_filter( array_map( 'intval', (array) get_post_meta( $post_id, ZEN_REL_BLOCK, true ) ) );

	// Снятая галочка — запрет: иначе автоматика вернёт запись на место.
	foreach ( array_diff( $shown, $keep ) as $off ) {
		$blocked[] = (int) $off;
		$pinned    = array_diff( $pinned, array( (int) $off ) );
	}

	if ( isset( $_POST['zen_rel_unblock'] ) ) {
		$blocked = array_diff( $blocked, array_map( 'intval', (array) wp_unslash( $_POST['zen_rel_unblock'] ) ) );
	}

	$add = isset( $_POST['zen_rel_add'] ) ? (int) $_POST['zen_rel_add'] : 0;
	if ( $add && $add !== (int) $post_id ) {
		$pinned[] = $add;
		$blocked  = array_diff( $blocked, array( $add ) );
	}

	update_post_meta( $post_id, ZEN_REL_PIN, array_values( array_unique( $pinned ) ) );
	update_post_meta( $post_id, ZEN_REL_BLOCK, array_values( array_unique( $blocked ) ) );
}
add_action( 'save_post', 'zen_rel_metabox_save', 10 );
