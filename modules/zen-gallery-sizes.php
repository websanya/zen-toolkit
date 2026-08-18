<?php
/**
 * Plugin Name: Квадратные плитки галереи
 * Description: Галерея на /about/ отдает заранее нарезанные квадраты вместо обрезки полноразмерных снимков средствами CSS. Меньше вес и нет растягивания горизонтальных кадров.
 *
 * The grid shows 23 photographs of eight different shapes as equal squares.
 * With `object-fit: cover` doing the crop in the browser, the bytes were spent
 * twice over: the cropped-away parts were downloaded anyway, and because
 * srcset picks a candidate by WIDTH alone, a landscape frame had to arrive
 * very wide before it had enough HEIGHT to fill the square. Measured: eight
 * tiles upscaled, three of them by 1.78x, and 1840 KB of images on a phone.
 *
 * Server-side square crops (zen-tile 380 / 560 / 760, hard crop) fix both:
 * every pixel downloaded is a pixel shown, and height is guaranteed.
 *
 * Runs on the_content at 20 — srcset and sizes are added by
 * wp_filter_content_tags at priority 12, so anything earlier sees nothing to
 * rewrite. An attempt on render_block silently matched zero images.
 *
 * Falls through untouched for any attachment whose crops were not generated
 * (a source smaller than the target is left alone rather than upscaled).
 */

add_filter( 'the_content', function ( $content ) {
	$at = strpos( $content, 'is-style-grid' );
	if ( false === $at ) {
		$at = strpos( $content, 'zen-gallery' );
	}
	if ( false === $at ) {
		return $content;
	}

	$head = substr( $content, 0, $at );
	$tail = substr( $content, $at );

	$tail = preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) {
		$tag = $m[0];

		if ( ! preg_match( '/wp-image-(\d+)/', $tag, $hit ) ) {
			return $tag;
		}
		$id   = (int) $hit[1];
		$meta = wp_get_attachment_metadata( $id );
		if ( empty( $meta['sizes'] ) ) {
			return $tag;
		}

		$base = trailingslashit( dirname( wp_get_attachment_url( $id ) ) );
		$cand = array();
		foreach ( array( 'zen-tile-sm', 'zen-tile', 'zen-tile-15', 'zen-tile-2x' ) as $name ) {
			if ( isset( $meta['sizes'][ $name ] ) ) {
				$s              = $meta['sizes'][ $name ];
				$cand[ (int) $s['width'] ] = $base . $s['file'];
			}
		}
		if ( ! $cand ) {
			return $tag; // кропов нет — не трогаем
		}
		ksort( $cand );

		$widths = array_keys( $cand );
		$small  = $widths[0];
		$srcset = array();
		foreach ( $cand as $w => $u ) {
			$srcset[] = $u . ' ' . $w . 'w';
		}

		// Tile widths from W2-2 in the child theme: 2 columns below 600px,
		// 3 columns above inside a content column fixed at 600px.
		$sizes = '(max-width: 599px) 45vw, 190px';

		$tag = preg_replace( '/\ssrc=(["\']).*?\1/i',  ' src="' . esc_url( $cand[ $small ] ) . '"', $tag, 1 );
		$tag = preg_replace( '/\ssrcset=(["\']).*?\1/i', ' srcset="' . esc_attr( implode( ', ', $srcset ) ) . '"', $tag, 1 );
		if ( preg_match( '/\ssizes=(["\']).*?\1/i', $tag ) ) {
			$tag = preg_replace( '/\ssizes=(["\']).*?\1/i', ' sizes="' . $sizes . '"', $tag, 1 );
		} else {
			$tag = preg_replace( '/\ssrcset=/i', ' sizes="' . $sizes . '" srcset=', $tag, 1 );
		}
		// The intrinsic ratio is now genuinely square, so the reserved box
		// matches what arrives and nothing shifts on decode.
		$tag = preg_replace( '/\swidth=(["\']).*?\1/i',  ' width="' . $small . '"', $tag, 1 );
		$tag = preg_replace( '/\sheight=(["\']).*?\1/i', ' height="' . $small . '"', $tag, 1 );

		return $tag;
	}, $tail );

	return $head . $tail;
}, 20 );
