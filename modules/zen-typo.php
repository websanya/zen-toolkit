<?php
/**
 * Plugin Name: Неразрывные пробелы
 * Description: Расставляет неразрывные пробелы по русским правилам при выводе: тире не начинает строку, короткие слова не остаются в конце, число не отрывается от того, к чему относится. Хранимый текст не меняется.
 *
 * Why not a plugin from wordpress.org: wp-Typography was installed and
 * measured first. It costs nothing (765 ms against 771 on a cold page, i.e.
 * noise), but out of the box it hyphenates Russian text with en-US rules —
 * eighteen soft hyphens in the wrong places on /talks/ alone — and produces no
 * non-breaking spaces at all, which is the only thing missing here. Its widow
 * control is English-shaped and does not know that a Russian dash must never
 * begin a line. CL Typograf sends the text to a third-party service and
 * rewrites what is stored, which would fight the owner's own edits.
 *
 * Runs at output, so nothing in the database changes and an edit in the editor
 * is never overwritten.
 *
 * Only text nodes are touched: markup, attributes, and the contents of
 * script, style, pre, code, textarea are left exactly as they were.
 */

const ZEN_NBSP = "\xC2\xA0";

/**
 * Split HTML into tags and text, and hand only the text to the typographer.
 */
function zen_typo( $html ) {
	if ( ! is_string( $html ) || '' === $html || is_admin() ) {
		return $html;
	}

	$parts = preg_split( '/(<[^>]*+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! $parts ) {
		return $html;
	}

	$skip  = 0;
	$out   = '';
	$mute  = array( 'script', 'style', 'pre', 'code', 'textarea', 'kbd', 'samp' );

	foreach ( $parts as $part ) {
		if ( '' === $part ) {
			continue;
		}
		if ( '<' === $part[0] ) {
			if ( preg_match( '#^</\s*([a-z0-9]+)#i', $part, $m ) && in_array( strtolower( $m[1] ), $mute, true ) ) {
				$skip = max( 0, $skip - 1 );
			} elseif ( preg_match( '#^<\s*([a-z0-9]+)#i', $part, $m ) && in_array( strtolower( $m[1] ), $mute, true )
				&& '/>' !== substr( $part, -2 ) ) {
				$skip++;
			}
			$out .= $part;
			continue;
		}
		$out .= $skip > 0 ? $part : zen_typo_text( $part );
	}

	return $out;
}

/**
 * The rules themselves. Deliberately few: each one fixes a break that was
 * measured on this site, and nothing is guessed at.
 */
function zen_typo_text( $t ) {
	if ( '' === trim( $t ) ) {
		return $t;
	}
	$nb = ZEN_NBSP;

	// A dash may end a line but must never start one, so it binds to the word
	// before it. Covers the em dash and the en dash used in ranges.
	$t = preg_replace( '/\x20+([—–])/u', $nb . '$1', $t );

	// One and two letter words — prepositions, conjunctions, particles — must
	// not be left hanging at the end of a line. Only before a letter or digit,
	// so "и." at the end of a sentence is untouched.
	$t = preg_replace(
		'/(^|[\s(«"\x{2013}\x{2014}])([a-zA-Zа-яёА-ЯЁ]{1,2})\x20+(?=[\wа-яёА-ЯЁ«])/u',
		'$1$2' . $nb,
		$t
	);

	// Groups inside a number: 1 200 -> 1 200.
	$t = preg_replace( '/(\d)\x20+(?=\d{3}\b)/u', '$1' . $nb, $t );

	// A number must not be torn from what it counts.
	$units = 'год|года|году|годов|лет|раз|раза|мин|сек|ч|мс|КБ|МБ|ГБ|px|%|₽|руб';
	$t = preg_replace( '/(\d)\x20+(' . $units . ')(?![\wа-яё])/ui', '$1' . $nb . '$2', $t );

	// An initial stays with its surname: А. Гончаров.
	$t = preg_replace( '/([А-ЯЁ]\.)\x20+(?=[А-ЯЁ])/u', '$1' . $nb, $t );

	return $t;
}

foreach ( array( 'the_content', 'the_excerpt', 'the_title', 'widget_text', 'comment_text' ) as $hook ) {
	// Late, so it sees the final text rather than shortcodes and raw markup.
	add_filter( $hook, 'zen_typo', 40 );
}
