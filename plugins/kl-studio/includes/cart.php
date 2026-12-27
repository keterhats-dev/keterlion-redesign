<?php
/**
 * Cart: the price of a designed cap, what the customer sees on each line, and the quantity limit.
 */
defined( 'ABSPATH' ) || exit;

/** Price every designed cap from its design and the line quantity (the server's calculation, not the browser's). */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	foreach ( $cart->get_cart() as $line ) {
		if ( empty( $line['kls']['design'] ) ) {
			continue;
		}
		$fresh = wc_get_product( $line['variation_id'] );
		if ( ! $fresh ) {
			continue;
		}
		$line['data']->set_price( kls_unit_price( $line['kls']['design'], $line['quantity'], (float) $fresh->get_price( 'edit' ) ) );
	}
}, 20 );

/** Lines under the product name: one per decorated side. */
add_filter( 'woocommerce_get_item_data', function ( $data, $line ) {
	if ( empty( $line['kls']['design'] ) ) {
		return $data;
	}
	$labels = kls_sides();
	foreach ( $line['kls']['design']['items'] as $side => $it ) {
		$data[] = array( 'key' => kls_side_label( $side, $line['kls']['design'] ), 'value' => esc_html( kls_describe( $it, false ) ), 'display' => esc_html( kls_describe( $it, false ) ) );
	}
	return $data;
}, 10, 2 );

/** The cart thumbnail is the designed cap, not the blank one. */
add_filter( 'woocommerce_cart_item_thumbnail', function ( $thumb, $line ) {
	if ( empty( $line['kls']['previews'] ) ) {
		return $thumb;
	}
	$p   = $line['kls']['previews'];
	$url = $p['front'] ?? reset( $p );
	return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( kls_word( $line['kls']['design'] ?? null, 'the' ) . ' שעיצבתם' ) . '" width="300" height="200" style="object-fit:contain;background:#fff">';
}, 10, 2 );

/** Quantity limit for designed caps (above it: the B2B price list). */
add_filter( 'woocommerce_update_cart_validation', function ( $ok, $key, $values, $qty ) {
	$max = (int) kls_settings()['max_qty'];
	if ( ! empty( $values['kls'] ) && $qty > $max ) {
		wc_add_notice( sprintf( 'בעיצוב אישי אפשר להזמין עד %d %s בשורה. לכמות גדולה יותר יש מחירון לעסקים.', $max, kls_units( $values['kls']['design'] ?? null ) ), 'error' );
		return false;
	}
	return $ok;
}, 10, 4 );

/** The same limit in the block cart (Store API): the quantity picker stops at max_qty and a bigger update is refused. */
add_filter( 'woocommerce_store_api_product_quantity_maximum', function ( $max, $product, $cart_item = null ) {
	if ( is_array( $cart_item ) && ! empty( $cart_item['kls'] ) ) {
		return min( (int) $max, (int) kls_settings()['max_qty'] );
	}
	return $max;
}, 10, 3 );

/** Classic cart: the quantity field itself stops at max_qty. */
add_filter( 'woocommerce_cart_item_quantity', function ( $html, $key, $line ) {
	if ( empty( $line['kls'] ) ) {
		return $html;
	}
	return preg_replace( '/max="\d*"/', 'max="' . (int) kls_settings()['max_qty'] . '"', $html );
}, 10, 3 );

/** Safety net (any other way the quantity grows): trim a designed line back to max_qty before totals. */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	static $busy = false;
	if ( $busy ) {
		return;
	}
	$max = (int) kls_settings()['max_qty'];
	foreach ( $cart->get_cart() as $key => $line ) {
		if ( ! empty( $line['kls'] ) && (int) $line['quantity'] > $max ) {
			$busy = true;
			$cart->set_quantity( $key, $max, false );
			$busy = false;
			wc_add_notice( sprintf( 'בעיצוב אישי אפשר להזמין עד %d %s בשורה. לכמות גדולה יותר יש מחירון לעסקים.', $max, kls_units( $line['kls']['design'] ?? null ) ), 'notice' );
		}
	}
}, 5 );

/** "כובעים" or "חולצות", for the messages about a designed line. */
function kls_units( $design ) {
	return kls_word( $design, 'plural' );
}

/**
 * Before paying: a designed line whose logo file is gone (a cart left over a month) cannot be made, so say so
 * and stop the checkout, instead of an order without the logo (test 6.12).
 */
add_action( 'woocommerce_check_cart_items', function () {
	if ( ! WC()->cart ) {
		return;
	}
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		foreach ( (array) ( $line['kls']['design']['items'] ?? array() ) as $it ) {
			if ( 'logo' === ( $it['type'] ?? '' ) && ! kls_upload_path( $it['token'] ?? '' ) ) {
				wc_add_notice( 'הלוגו של אחד העיצובים בסל כבר לא שמור אצלנו. מסירים את השורה מהסל ומעצבים אותה שוב עם הלוגו.', 'error' );
				return;
			}
		}
	}
} );

/** At checkout, with a designed product in the cart: the sketch first, and when it is ready (UX review 6.12: nothing said so there). */
function kls_checkout_promise() {
	if ( ! WC()->cart ) {
		return;
	}
	$shirt = false;
	$any   = false;
	foreach ( WC()->cart->get_cart() as $line ) {
		if ( ! empty( $line['kls']['design'] ) ) {
			$any   = true;
			$shirt = $shirt || kls_is_shirt( $line['kls']['design'] );
		}
		$any = $any || ! empty( $line['kls_extra'] ); // 22.12: a ready cap with the extra embroidery
	}
	if ( ! $any ) {
		return;
	}
	echo '<div class="kls-promise" style="border:1px solid #DDD3BD;border-radius:4px;padding:10px 12px;margin:0 0 16px;font-size:14px;line-height:1.5">'
		. '<div>✓ ' . esc_html( $shirt ? 'עיצוב אישי: אם משהו בעיצוב לא יסתדר בהדפסה, נחזור אליכם ב-WhatsApp לפני שמדפיסים' : 'עיצוב אישי: אם משהו בעיצוב לא יסתדר ברקמה, נחזור אליכם ב-WhatsApp לפני שרוקמים' ) . '</div>'
		. '<div>✓ ' . esc_html( kls_settings()['delivery'] ) . '</div></div>';
}
add_action( 'woocommerce_review_order_before_payment', 'kls_checkout_promise' );
add_action( 'woocommerce_before_cart_totals', 'kls_checkout_promise' );

/* ======================================================================================================================
 * Ready caps from the embroidery book (22.12.2026, the owner approved mockups/product-addons: "כן, לבנות").
 * On the page of a ready cap whose embroidery is from the book:
 *  1. a small embroidery of the customer's own, up to 4 letters, on the side without the lion or at the back, +₪39
 *     ("מקום אחד או צד או גב", ready in 2 business days). A fee per line, so the cap keeps its ₪149 and stays in the
 *     quantity deal (snippet kl-bundle-deal counts lines at ₪149).
 *  2. "the same embroidery on another cap": the design's real stitched picture on the plain photos of the studio's caps,
 *     drawn in the browser like the 10 published caps (mockups/embroidery-products); a tap adds that cap to the cart as a
 *     studio design (the book design on the front, ₪149), or opens the tool with it (/studio/?v=<cap>&book=<design>-<thread>).
 * Which design a product has: its _kls_book meta ("88437-2149", "88437-2149-dad", or "0" for none), else read from its name.
 * The code lives here because the plugin editor (how the plugin is updated) can't add new files.
 * ====================================================================================================================== */

define( 'KLS_LION', '88443' ); // the lion on the side of every ready cap: not a design to match

function kls_x_price() {
	return (float) apply_filters( 'kls_extra_price', 39 );
}
/** The extra embroidery's fonts (Hebrew ones for Hebrew, English ones for English) and threads, as in the mockup */
function kls_x_fonts() {
	return array_column( kls_fonts(), 'id' ); // all the tool's fonts (the owner, 22.12: 'not enough fonts and colors')
}
function kls_x_threads() {
	return array_column( kls_threads(), 'code' );
}
function kls_x_max() {
	return 4;
}
/** Letter height of the extra embroidery, cm */
function kls_x_h() {
	return 1.5;
}
function kls_x_places() {
	return array( 'left' => 'בצד, מול האריה', 'back' => 'מאחור, מעל הפתח' );
}

function kls_book_norm( $s ) {
	$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s ) : strtolower( (string) $s );
	$s = preg_replace( '/[\.\,\!\?\:\;\(\)\"\'׳״\-–_\/]+/u', ' ', $s );
	return trim( preg_replace( '/\s+/u', ' ', $s ) );
}

/** Thread by the word after "רקמה" in the name ("עם רקמה לבנה") */
function kls_book_thread_words() {
	return array( 'לבנ' => '2149', 'לבן' => '2149', 'שחור' => '2150', 'בז' => '2275', 'שמנת' => '2275', 'נייבי' => '2073', 'כחול' => '2073', 'חומ' => '2135', 'חום' => '2135', 'אדומ' => '2182', 'ורוד' => '2166', 'ירוק' => '2242', 'צהוב' => '2005', 'כתומ' => '2050', 'סגול' => '2084', 'אפור' => '2296', 'כסופ' => '2296' );
}

/**
 * The book design of a ready cap: [ id, thread ('' if unknown), shape, v (the studio cap of its colour, 0 if none), from ('meta'|'name') ], or null.
 */
function kls_book_for_product( $product ) {
	static $cache = array();
	$p = $product instanceof WC_Product ? $product : wc_get_product( $product );
	if ( ! $p || $p->is_type( 'variation' ) ) {
		return null;
	}
	$pid = $p->get_id();
	if ( array_key_exists( $pid, $cache ) ) {
		return $cache[ $pid ];
	}
	$cache[ $pid ] = null;
	if ( $pid === (int) kls_settings()['product_id'] ) {
		return null;
	}
	$meta = trim( (string) $p->get_meta( '_kls_book' ) );
	if ( '0' === $meta ) {
		return null;
	}
	$name  = $p->get_name();
	$shape = preg_match( '/dad\s*cap/i', $name ) ? 'dad' : ( preg_match( '/בייסבול|baseball/iu', $name ) ? 'baseball' : '' );
	$gal   = kls_gallery();
	$id    = '';
	$thr   = '';
	$from  = 'name';
	if ( preg_match( '/^(\d+)(?:-(\d{4}))?(?:-(dad|baseball))?$/', $meta, $m ) && isset( $gal[ $m[1] ] ) ) {
		$id    = $m[1];
		$thr   = $m[2] ?? '';
		$shape = ! empty( $m[3] ) ? $m[3] : $shape;
		$from  = 'meta';
	}
	if ( ! $id ) { // the longest book name that is a whole phrase of the product's name
		$hay = ' ' . kls_book_norm( $name ) . ' ';
		$len = 0;
		foreach ( $gal as $gid => $g ) {
			if ( KLS_LION === (string) $gid ) {
				continue;
			}
			foreach ( preg_split( '/\s+-\s+/u', (string) $g['n'] ) as $part ) {
				$n = kls_book_norm( preg_replace( '/\s*\d+(\.\d+)?\s*cm$/i', '', $part ) );
				$l = function_exists( 'mb_strlen' ) ? mb_strlen( $n ) : strlen( $n );
				if ( $l >= 2 && ! in_array( $n, array( 'כובע', 'כובע אבא', 'cap', 'dad cap', 'בייסבול', 'baseball', 'כתרליון', 'keterlion', 'רקמה', 'דגם' ), true ) && $l > $len && false !== strpos( $hay, ' ' . $n . ' ' ) ) {
					$id  = (string) $gid;
					$len = $l;
				}
			}
		}
	}
	if ( ! $id || ! $shape ) {
		return null;
	}
	if ( ! $thr && empty( $gal[ $id ]['m'] ) ) {
		$thr = ''; // a design in its own colours
	} elseif ( ! $thr && preg_match( '/רקמה\s+(?:בצבע\s+|בגוון\s+|בגווני\s+)?(?:ב)?([\p{Hebrew}׳\']+)/u', $name, $m ) ) {
		foreach ( kls_book_thread_words() as $w => $code ) {
			if ( 0 === strpos( $m[1], $w ) ) {
				$thr = $code;
				break;
			}
		}
	}
	$vid = 0;
	if ( preg_match( '/(?:בצבע|בגוון|בגווני)\s+(.+?)(?:\s+עם\s|,|$)/u', $name, $m ) ) {
		$c   = kls_book_norm( $m[1] );
		$len = 0;
		foreach ( kls_variants() as $v ) {
			$vn = kls_book_norm( $v['name'] );
			$l  = strlen( $vn );
			if ( $v['shape'] === $shape && '' !== $vn && 0 === strpos( $c, $vn ) && $l > $len ) {
				$vid = $v['id'];
				$len = $l;
			}
		}
	}
	if ( ! $vid ) { // "Dad Cap ורוד" without "בצבע" (26012): a cap color anywhere in the name, the longest one; then its first word ("ורוד אפרסק" → ורוד חזק)
		$hay = ' ' . kls_book_norm( preg_replace( '/רקמה\s+\S+/u', ' ', $name ) ) . ' ';
		$len = 0;
		foreach ( kls_variants() as $v ) {
			$vn = kls_book_norm( $v['name'] );
			if ( $v['shape'] === $shape && '' !== $vn && false !== strpos( $hay, ' ' . $vn . ' ' ) && strlen( $vn ) > $len ) {
				$vid = $v['id'];
				$len = strlen( $vn );
			}
		}
		if ( ! $vid ) {
			foreach ( kls_variants() as $v ) {
				foreach ( array_diff( explode( ' ', kls_book_norm( $v['name'] ) ), array( '', 'בהיר', 'כהה', 'חזק', 'עתיק', 'פסטל' ) ) as $w ) { // any colour word: "נייבי" is "כחול נייבי" (26014 came out black)
					if ( $v['shape'] === $shape && false !== strpos( $hay, ' ' . $w . ' ' ) ) {
						$vid = $v['id'];
						break 2;
					}
				}
			}
		}
	}
	$own = kls_book_cap_colors()[ $pid ] ?? null;
	if ( $own && '' === $own[1] && isset( kls_variants()[ $own[0] ] ) ) { // this very studio cap, whatever the name says
		$vid = $own[0];
	}
	if ( ! $thr && ! empty( $gal[ $id ]['m'] ) ) { // the name doesn't say: white on a dark cap, black on a light one (check in WooCommerce → כובעים מספר הרקמות)
		$hex  = $vid ? ltrim( kls_variants()[ $vid ]['hex'], '#' ) : '222222';
		$lum  = ( 0.2126 * hexdec( substr( $hex, 0, 2 ) ) + 0.7152 * hexdec( substr( $hex, 2, 2 ) ) + 0.0722 * hexdec( substr( $hex, 4, 2 ) ) ) / 255;
		$thr  = $lum < 0.55 ? '2149' : '2150';
		$from = 'meta' === $from ? 'meta' : 'guess';
	}
	$cw = isset( $c ) ? preg_split( '/[\s\-]+/u', $c )[0] : '';
	return $cache[ $pid ] = array( 'pid' => $pid, 'id' => $id, 'thread' => $thr, 'shape' => $shape, 'v' => $vid, 'from' => $from, 'cw' => $cw );
}

/**
 * The owner, 27.12: the side and back pictures must be the colour of the cap itself.
 * product => [ the nearest studio cap (links to the tool), the colour measured in the product's photo ('' = the studio cap is that very cap) ].
 */
function kls_book_cap_colors() {
	return array(
		26014 => array( 22551, '' ), 25912 => array( 22596, '' ), 26008 => array( 22594, '' ), 22145 => array( 22603, '452823' ), 18758 => array( 22605, '867c63' ),
		75 => array( 22552, 'c2022b' ), 22298 => array( 22599, 'c64916' ), 22026 => array( 22605, 'a18f67' ), 23509 => array( 22568, '999975' ), 22130 => array( 22602, 'da2e5d' ),
		23503 => array( 22568, '969571' ), 22158 => array( 22599, 'af3818' ), 22139 => array( 22568, '777f6b' ), 22304 => array( 22595, 'c0acf6' ), 22080 => array( 22605, '9b8363' ),
		22323 => array( 22607, 'a34862' ), 22118 => array( 22602, 'fa4e88' ), 18792 => array( 22596, '5a6692' ), 22113 => array( 22607, '9b4f5d' ), 15339 => array( 22607, 'a2415e' ),
		22207 => array( 22564, '5bbbfa' ), 22184 => array( 22565, '575c67' ), 22097 => array( 22605, '9a9280' ), 23493 => array( 22565, '111217' ), 23498 => array( 22565, '131418' ),
		22314 => array( 22598, '004435' ), 18844 => array( 22599, '975c33' ), 22309 => array( 22598, '06432e' ), 22150 => array( 22599, '965d33' ), 15709 => array( 22565, '15171b' ),
		16115 => array( 22565, '18191e' ), 21970 => array( 22606, '97252d' ), 22124 => array( 22602, 'fdb1a6' ), 19095 => array( 22596, '112043' ), 15409 => array( 22565, '4b5057' ),
		22135 => array( 22602, 'fca192' ), 23472 => array( 22604, 'aca586' ), 23462 => array( 22607, '803642' ), 23521 => array( 22565, '4b4b4a' ), 21950 => array( 22596, '404b6b' ),
		23513 => array( 22565, '494a4b' ), 20660 => array( 22565, '4a4a49' ), 23467 => array( 22602, 'f1a5a5' ), 22318 => array( 22600, '917b75' ), 22002 => array( 22600, '745c51' ),
		22170 => array( 22595, '9f6eb5' ), 15708 => array( 22565, '454544' ), 23484 => array( 22604, 'c0af8e' ), 22092 => array( 22604, 'b5ab9a' ), 22012 => array( 22604, 'c6b68e' ),
		23479 => array( 22600, '897450' ), 21977 => array( 22565, '394048' ), 22190 => array( 22565, '373d47' ), 22197 => array( 22565, '303937' ), 22164 => array( 22563, 'd9dacb' ),
		3199 => array( 22563, 'e0d7d2' ), 34 => array( 23336, 'camo' ),
	);
}
/** The colour to paint the side and back pictures in: the product's own, else by the colour word when the tool has no such cap. '' = no painting */
function kls_book_tint( $b ) {
	$t = kls_book_cap_colors()[ $b['pid'] ] ?? null;
	if ( $t ) {
		return $t[1];
	}
	if ( ! $b['v'] ) {
		foreach ( array( 'כתומ' => 'c64916', 'כתום' => 'c64916', 'חאקי' => 'a18f67', 'אפור' => '575c67', 'אדומ' => 'c2022b', 'אדום' => 'c2022b', 'ורוד' => 'dda6ae', 'צבאי' => 'camo' ) as $w => $hex ) {
			if ( false !== strpos( preg_replace( '/רקמה\s+\S+/u', ' ', get_the_title( $b['pid'] ) ), $w ) ) {
				return $hex;
			}
		}
	}
	return '';
}
/** The picture that is painted: a strong-coloured cap, so the cap is told from its background, shadow and buckle by saturation */
function kls_book_tint_base( $shape ) {
	return kls_variants()[ 'dad' === $shape ? 22606 : 22552 ] ?? null;
}

/** A studio cap to draw the extra embroidery on: the product's colour, else the first of its shape */
function kls_book_preview_variant( $b ) {
	$vs = kls_variants();
	$t  = kls_book_cap_colors()[ $b['pid'] ] ?? null;
	if ( $t && isset( $vs[ $t[0] ] ) ) {
		return $vs[ $t[0] ];
	}
	if ( $b['v'] && isset( $vs[ $b['v'] ] ) ) {
		return $vs[ $b['v'] ];
	}
	// the cap's color isn't in the tool (dark grey, denim...): its first word ("כחול" → navy), else a cap the thread shows on, not a random red one (22.12)
	if ( ! empty( $b['cw'] ) ) {
		foreach ( $vs as $v ) {
			if ( $v['shape'] === $b['shape'] && 0 === strpos( kls_book_norm( $v['name'] ), $b['cw'] ) ) {
				return $v;
			}
		}
	}
	$lum = function ( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		return strlen( $hex ) < 6 ? 0.5 : ( 0.2126 * hexdec( substr( $hex, 0, 2 ) ) + 0.7152 * hexdec( substr( $hex, 2, 2 ) ) + 0.0722 * hexdec( substr( $hex, 4, 2 ) ) ) / 255;
	};
	$t     = $b['thread'] ? kls_find( kls_threads(), 'code', $b['thread'] ) : null;
	$dark  = ! $t || $lum( $t['hex'] ?? '#ffffff' ) > 0.5; // a light thread wants a dark cap
	$best  = null;
	$score = -1;
	foreach ( $vs as $v ) {
		if ( $v['shape'] !== $b['shape'] ) {
			continue;
		}
		$s = $dark ? 1 - $lum( $v['hex'] ) : $lum( $v['hex'] );
		if ( $s > $score ) {
			$best  = $v;
			$score = $s;
		}
	}
	return $best;
}

/** Where a side sits in a cap's photo (the studio's 1024px frame): the crop, the area's centre and px per cm */
function kls_book_geo( $v, $side ) {
	$sd = kls_cap_model()['shapes'][ $v['shape'] ]['sides'][ $side ];
	$c  = 'front' === $side ? $v['front'] : ( $v['c'][ $side ] ?? array( $sd['cx'], $sd['cy'] ) );
	return array(
		'img'  => $v['img'][ $side ],
		'vb'   => array_map( 'floatval', $v['vb'][ $side ] ?? $sd['vb'] ),
		'cx'   => 512 + (float) $c[0],
		'cy'   => 512 + (float) $c[1],
		'k'    => (float) ( $v['ppcm'][ $side ] ?? $sd['ppcm'] ),
		'maxW' => (float) $sd['maxW'],
		'maxH' => (float) $sd['maxH'],
	);
}

/** The stitched picture of a book design in a thread: media "kl-stitch-<design>-<thread>" (uploaded from mockups/embroidery-products/zk) */
function kls_book_stitched( $id, $thread ) {
	return kls_media_url( 'kl-stitch-' . $id . '-' . ( $thread ? $thread : 'own' ) );
}

/** No stitched picture in this thread: the same design stitched in another thread, to recolour in the browser ('' if none) */
function kls_book_stitched_other( $id ) {
	global $wpdb;
	$slug = $wpdb->get_var( $wpdb->prepare( "SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_name LIKE %s ORDER BY ID LIMIT 1", $wpdb->esc_like( 'kl-stitch-' . $id . '-' ) . '%' ) );
	return $slug ? kls_media_url( $slug ) : '';
}

/** The data both parts need, for the page's script */
function kls_book_page_data( $p, $b ) {
	$gal  = kls_gallery();
	$g    = $gal[ $b['id'] ];
	$s    = kls_settings();
	$pv   = kls_book_preview_variant( $b );
	$tint = $pv ? kls_book_tint( $b ) : '';
	$xb   = $tint ? kls_book_tint_base( $b['shape'] ) : null;
	$xv   = $xb ? $xb : $pv; // the pictures of the extra embroidery
	$caps = array();
	foreach ( kls_variants() as $v ) {
		if ( ! $v['stock'] || (int) $v['id'] === (int) $b['v'] ) {
			continue;
		}
		$caps[] = array(
			'id'    => $v['id'],
			'shape' => $v['shape'],
			'name'  => $v['name'],
			'hex'   => $v['hex'],
			'price' => $v['price'] + (float) $s['type_price']['gallery'],
			'geo'   => kls_book_geo( $v, 'front' ),
		);
	}
	$fonts = array();
	foreach ( kls_x_fonts() as $fid ) {
		$f = kls_find( kls_fonts(), 'id', $fid );
		if ( $f ) {
			$fonts[] = array( 'id' => $f['id'], 'name' => $f['name'], 'css' => $f['css'], 'w' => $f['w'], 'he' => ! empty( $f['he'] ), 'en' => ! empty( $f['en'] ) );
		}
	}
	$threads = array();
	foreach ( kls_x_threads() as $code ) {
		$t = kls_find( kls_threads(), 'code', $code );
		if ( $t ) {
			$threads[] = $t;
		}
	}
	$t = $b['thread'] ? kls_find( kls_threads(), 'code', $b['thread'] ) : null;
	return array(
		'design'   => array( 'id' => $b['id'], 'name' => kls_design_name( $g ), 'm' => ! empty( $g['m'] ), 'mm' => $g['mm'] ?? null, 's' => $g['s'] ),
		'thread'   => $t ? $t : null,
		'alts'     => array_values( array_filter( array_map( function ( $c ) { return kls_find( kls_threads(), 'code', $c ); }, array( '2149', '2150', '2275', '2073' ) ) ) ), // the owner, 22.12: a cap the thread would vanish on comes with another thread
		'stitched' => $st = kls_book_stitched( $b['id'], $b['thread'] ),
		'recolor'  => ( ! $st && $b['thread'] ) ? kls_book_stitched_other( $b['id'] ) : '', // the owner, 22.12: real stitches, not drawings
		'shape'    => $b['shape'],
		'shapes'   => array( 'dad' => 'Dad Cap', 'baseball' => 'בייסבול' ),
		'maxF'     => array( 'dad' => kls_cap_model()['shapes']['dad']['sides']['front'], 'baseball' => kls_cap_model()['shapes']['baseball']['sides']['front'] ),
		'caps'     => $caps,
		'x'        => $pv ? array(
			'price'   => kls_x_price(),
			'max'     => kls_x_max(),
			'h'       => kls_x_h(),
			'places'  => array( 'left' => kls_book_geo( $xv, 'left' ), 'back' => kls_book_geo( $xv, 'back' ) ),
			'tint'    => $xb ? $tint : '',
			'fonts'   => $fonts,
			'threads' => $threads,
		) : null,
		'ajax'     => WC_AJAX::get_endpoint( 'kls_add_to_cart' ),
		'nonce'    => wp_create_nonce( 'kls' ),
		'studio'   => add_query_arg( 'kiosk', '1', home_url( '/studio/' ) ), // the tool itself, not the landing
		'cart'     => wc_get_cart_url(),
	);
}

/* ---------- 1. the extra embroidery: the block in the add-to-cart form ---------- */
add_action( 'woocommerce_before_add_to_cart_button', function () {
	global $product;
	$b = $product ? kls_book_for_product( $product ) : null;
	if ( ! $b || ! kls_book_preview_variant( $b ) ) {
		return;
	}
	$price = wc_price( kls_x_price(), array( 'decimals' => 0 ) );
	?>
	<div class="klx" id="klx">
		<label class="klx-on"><input type="checkbox" name="kls_x" value="1" id="klx-on"><span class="klx-h"><b>להוסיף רקמה קטנה משלכם</b><small>ראשי תיבות, שם או מילה, עד <?php echo (int) kls_x_max(); ?> אותיות</small></span><span class="klx-plus">+<?php echo wp_kses_post( $price ); ?></span></label>
		<div class="klx-body" hidden>
			<div class="klx-prev" id="klx-prev" aria-hidden="true"></div>
			<div class="klx-lbl">איפה רוקמים?</div>
			<div class="klx-seg" id="klx-place">
				<button type="button" data-p="left" class="on" aria-pressed="true">בצד<small>מול האריה</small></button>
				<button type="button" data-p="back" aria-pressed="false">מאחור<small>מעל הפתח</small></button>
			</div>
			<div class="klx-lbl">מה רוקמים? <small id="klx-cnt">0/<?php echo (int) kls_x_max(); ?></small></div>
			<input class="klx-txt" id="klx-txt" name="kls_x_text" maxlength="<?php echo (int) kls_x_max(); ?>" placeholder="למשל: א.ב או TLV" autocomplete="off">
			<div class="klx-lbl">גופן</div>
			<div class="klx-fonts" id="klx-fonts"></div>
			<div class="klx-lbl">צבע חוט <small id="klx-thr-name"></small></div>
			<div class="klx-threads" id="klx-threads"></div>
			<div class="klx-when">כובע עם רקמה נוספת יוצא תוך 2 ימי עסקים</div>
			<?php
			$pv   = kls_book_preview_variant( $b );
			$more = add_query_arg( array( 'kiosk' => '1', 'v' => $pv['id'], 'book' => $b['id'] . '-' . $b['thread'] ), home_url( '/studio/' ) );
			?>
			<a class="klx-more" href="<?php echo esc_url( $more ); ?>">רוצים יותר מזה? גם בצד וגם מאחור, לוגו או צבעים אחרים <b>לעיצוב אישי ←</b></a>
			<input type="hidden" name="kls_x_place" id="klx-place-in" value="left">
			<input type="hidden" name="kls_x_font" id="klx-font-in" value="">
			<input type="hidden" name="kls_x_thread" id="klx-thread-in" value="">
			<input type="hidden" name="kls_x_png" id="klx-png" value="">
		</div>
	</div>
	<?php
} );

/** The extra embroidery as posted, checked: [ place, text, font, thread ] or WP_Error, or null when not asked for */
function kls_x_from_post( $product_id ) {
	if ( empty( $_POST['kls_x'] ) ) { // phpcs:ignore
		return null;
	}
	if ( ! kls_book_for_product( $product_id ) ) {
		return new WP_Error( 'kls', 'אי אפשר להוסיף רקמה לכובע הזה.' );
	}
	$text  = kls_clean_text( $_POST['kls_x_text'] ?? '' ); // phpcs:ignore
	$place = kls_str( wp_unslash( $_POST['kls_x_place'] ?? '' ) ); // phpcs:ignore
	$font  = kls_str( wp_unslash( $_POST['kls_x_font'] ?? '' ) ); // phpcs:ignore
	$thr   = kls_str( wp_unslash( $_POST['kls_x_thread'] ?? '' ) ); // phpcs:ignore
	$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	if ( '' === $text ) {
		return new WP_Error( 'kls', 'כתבו מה לרקום, או בטלו את הרקמה הנוספת.' );
	}
	if ( $len > kls_x_max() ) {
		return new WP_Error( 'kls', sprintf( 'ברקמה הנוספת עד %d אותיות. לטקסט ארוך יותר יש את העיצוב האישי.', kls_x_max() ) );
	}
	$f = in_array( $font, kls_x_fonts(), true ) ? kls_find( kls_fonts(), 'id', $font ) : null;
	if ( ! isset( kls_x_places()[ $place ] ) || ! $f || ! in_array( $thr, kls_x_threads(), true ) ) {
		return new WP_Error( 'kls', 'בחרו מקום, גופן וצבע חוט לרקמה הנוספת.' );
	}
	$he = preg_match( '/\p{Hebrew}/u', $text );
	$en = preg_match( '/[A-Za-z]/', $text );
	if ( $he && $en ) {
		return new WP_Error( 'kls', 'ברקמה הנוספת עברית או אנגלית, לא את שתיהן יחד.' );
	}
	if ( ( $he && empty( $f['he'] ) ) || ( $en && empty( $f['en'] ) ) ) {
		return new WP_Error( 'kls', sprintf( 'בגופן %s אין את האותיות האלה. בחרו גופן אחר.', $f['name'] ) );
	}
	return array( 'place' => $place, 'text' => $text, 'font' => $font, 'thread' => $thr, 'h' => kls_x_h() );
}

add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $product_id ) {
	$x = kls_x_from_post( $product_id );
	if ( is_wp_error( $x ) ) {
		wc_add_notice( $x->get_error_message(), 'error' );
		return false;
	}
	if ( is_array( $x ) && WC()->cart ) { // one extra embroidery per cap: side OR back, never both (the owner, 22.12)
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! empty( $line['kls_extra'] ) && (int) $line['product_id'] === (int) $product_id ) {
				$b    = kls_book_for_product( wc_get_product( $product_id ) );
				$pv   = $b ? kls_book_preview_variant( $b ) : null;
				$more = $pv ? add_query_arg( array( 'kiosk' => '1', 'v' => $pv['id'], 'book' => $b['id'] . '-' . $b['thread'] ), home_url( '/studio/' ) ) : add_query_arg( 'kiosk', '1', home_url( '/studio/' ) );
				wc_add_notice( 'הכובע הזה כבר בסל עם רקמה נוספת. בכל כובע אפשר רקמה נוספת אחת, בצד או מאחור. רוצים גם בצד וגם מאחור, או עוד דברים? <a href="' . esc_url( $more ) . '">עצבו אותו בעיצוב אישי</a>', 'error' );
				return false;
			}
		}
	}
	return $ok;
}, 10, 2 );

add_filter( 'woocommerce_add_cart_item_data', function ( $data, $product_id ) {
	$x = kls_x_from_post( $product_id );
	if ( is_array( $x ) ) {
		$png = isset( $_POST['kls_x_png'] ) ? kls_save_previews( array( 'x' => wp_unslash( $_POST['kls_x_png'] ) ), array( 'x' ) ) : array(); // phpcs:ignore
		if ( ! empty( $png['x'] ) && false !== strpos( $png['x'], '.png' ) ) {
			$x['png'] = kls_path_to_url( $png['x'] );
		}
		$x['key']          = kls_token(); // its own cart line
		$data['kls_extra'] = $x;
	}
	return $data;
}, 10, 2 );

/** The customer's words for the extra embroidery; $staff adds the Hatch font, the thread code and the letter height */
function kls_x_describe( $x, $staff = false ) {
	$f = kls_find( kls_fonts(), 'id', $x['font'] );
	$t = kls_find( kls_threads(), 'code', $x['thread'] );
	return '"' . $x['text'] . '" ' . ( kls_x_places()[ $x['place'] ] ?? '' )
		. ', גופן ' . ( $f ? $f['name'] . ( $staff ? ' (ב-Hatch: ' . $f['hatch'] . ')' : '' ) : $x['font'] )
		. ', חוט ' . ( $t ? $t['name'] . ( $staff ? ' ' . $t['code'] : '' ) : $x['thread'] )
		. ( $staff ? ', אות ' . $x['h'] . ' ס״מ' . ( 'back' === $x['place'] ? '' : ', בצד שבלי האריה (left בכלי)' ) : '' ); // 22.12: "מאחור" said "in the side" too
}

add_filter( 'woocommerce_get_item_data', function ( $data, $line ) {
	if ( ! empty( $line['kls_extra'] ) ) {
		$x = $line['kls_extra'];
		$f = kls_find( kls_fonts(), 'id', $x['font'] );
		$t = kls_find( kls_threads(), 'code', $x['thread'] );
		$data[] = array( 'key' => '+ רקמה נוספת', 'value' => '<b>"' . esc_html( $x['text'] ) . '"</b> · ' . ( 'back' === $x['place'] ? 'מאחור' : 'בצד' ) . ' · ' . esc_html( $f ? $f['name'] : '' ) . ' · חוט ' . esc_html( $t ? $t['name'] : '' ) . ' · ₪' . (int) kls_x_price() );
		$data[] = array( 'key' => 'יוצא', 'value' => 'תוך 2 ימי עסקים' );
	}
	return $data;
}, 10, 2 );

/* the line's price in the cart shows the extra too: "₪149 + ₪39 רקמה" (the ₪39 itself is the fee below, so the bundle deal still sees ₪149 caps) */
add_filter( 'woocommerce_cart_item_subtotal', function ( $html, $line ) {
	if ( ! empty( $line['kls_extra'] ) ) {
		$html .= '<small class="kls-x-sub" style="display:block;font-size:12px;color:#6B6B69;font-weight:400;white-space:nowrap">+ ₪' . (int) ( kls_x_price() * (int) $line['quantity'] ) . ' רקמה</small>';
	}
	return $html;
}, 20, 2 );

add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	$n = 0;
	foreach ( $cart->get_cart() as $line ) {
		if ( ! empty( $line['kls_extra'] ) ) {
			$n += (int) $line['quantity'];
		}
	}
	if ( $n ) {
		$cart->add_fee( 'רקמה נוספת' . ( $n > 1 ? ' (' . $n . ' כובעים)' : '' ), kls_x_price() * $n, false );
	}
}, 15 );

// the bundle deal paints every fee row green (a discount look). The extra embroidery is a charge: black.
add_filter( 'woocommerce_cart_totals_fee_html', function ( $html, $fee ) {
	return ( isset( $fee->amount ) && $fee->amount > 0 ) ? '<span class="kls-fee-plus">' . $html . '</span>' : $html;
}, 10, 2 );
add_action( 'wp_head', function () {
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
		echo '<style id="kls-fee-css">html body tr.fee:has(.kls-fee-plus) td,html body tr.fee:has(.kls-fee-plus) th{color:#171717!important;font-weight:500}</style>';
	}
}, 40 );

add_action( 'woocommerce_checkout_create_order_line_item', function ( $item, $cart_key, $values ) {
	if ( empty( $values['kls_extra'] ) ) {
		return;
	}
	$x = $values['kls_extra'];
	if ( ! empty( $x['png'] ) ) { // out of the temporary folder, into the order's
		$b   = kls_base_dir();
		$src = str_replace( $b['url'], $b['dir'], $x['png'] );
		$dir = kls_storage_dirs()['dir'] . '/orders/' . gmdate( 'Y-m' ) . '-' . preg_replace( '/[^a-f0-9]/', '', (string) $x['key'] );
		wp_mkdir_p( $dir );
		if ( false === strpos( $src, '..' ) && file_exists( $src ) && copy( $src, $dir . '/extra.png' ) ) {
			$x['png'] = kls_path_to_url( $dir . '/extra.png' );
		}
	}
	$item->add_meta_data( 'רקמה נוספת (+₪' . (int) kls_x_price() . ')', esc_html( kls_x_describe( $x ) ) );
	$item->add_meta_data( '_kls_extra', wp_json_encode( $x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
}, 10, 3 );

add_filter( 'woocommerce_hidden_order_itemmeta', function ( $keys ) {
	return array_merge( (array) $keys, array( '_kls_extra' ) );
} );

/** Staff: under the line on the admin order screen, what to embroider and the PNG */
add_action( 'woocommerce_after_order_itemmeta', function ( $item_id, $item ) {
	$x = json_decode( (string) $item->get_meta( '_kls_extra' ), true );
	if ( $x ) {
		echo '<div style="margin-top:6px;padding:6px 8px;border:1px solid #DDD3BD;border-radius:4px"><b>רקמה נוספת להפקה:</b> ' . esc_html( kls_x_describe( $x, true ) )
			. ( ! empty( $x['png'] ) ? ' · <a href="' . esc_url( $x['png'] ) . '" target="_blank">הטקסט (PNG שקוף)</a>' : '' ) . '</div>';
	}
}, 10, 2 );

/** The order mail to the shop: lines with the extra embroidery, with its PNG */
function kls_notify_extra( $order_id ) {
	$to    = sanitize_email( kls_settings()['notify_email'] );
	$order = wc_get_order( $order_id );
	if ( ! $to || ! $order || $order->get_meta( '_kls_x_notified' ) ) {
		return;
	}
	$body = '';
	$att  = array();
	$base = kls_base_dir();
	foreach ( $order->get_items() as $item ) {
		$x = json_decode( (string) $item->get_meta( '_kls_extra' ), true );
		if ( ! $x ) {
			continue;
		}
		$body .= '<h3 style="margin:18px 0 6px">' . esc_html( $item->get_name() ) . ' × ' . (int) $item->get_quantity() . '</h3><p style="margin:0">רקמה נוספת: ' . esc_html( kls_x_describe( $x, true ) )
			. ( ! empty( $x['png'] ) ? '<br><a href="' . esc_url( $x['png'] ) . '">הטקסט (PNG שקוף)</a>' : '' ) . '</p>';
		if ( ! empty( $x['png'] ) ) {
			$f = str_replace( $base['url'], $base['dir'], $x['png'] );
			if ( false === strpos( $f, '..' ) && file_exists( $f ) ) {
				$att[] = $f;
			}
		}
	}
	if ( ! $body ) {
		return;
	}
	$order->update_meta_data( '_kls_x_notified', time() );
	$order->save();
	$html = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:15px;color:#171717">'
		. '<p>הזמנה עם רקמה נוספת על כובע מוכן: <a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>, ' . esc_html( $order->get_formatted_billing_full_name() ) . '. יוצא תוך 2 ימי עסקים.</p>'
		. $body . '</div>';
	wp_mail( $to, 'רקמה נוספת: הזמנה #' . $order->get_order_number(), $html, array( 'Content-Type: text/html; charset=UTF-8' ), $att );
}
add_action( 'woocommerce_order_status_processing', 'kls_notify_extra' );
add_action( 'woocommerce_order_status_on-hold', 'kls_notify_extra' );

/* ---------- admin: the design of a product, by hand ---------- */
add_action( 'woocommerce_product_options_general_product_data', function () {
	global $post;
	$b = kls_book_for_product( $post->ID );
	woocommerce_wp_text_input( array(
		'id'          => '_kls_book',
		'label'       => 'רקמה מספר הרקמות',
		'placeholder' => $b ? $b['id'] . ( $b['thread'] ? '-' . $b['thread'] : '' ) . ' (זוהה מהשם)' : 'לא זוהה',
		'desc_tip'    => true,
		'description' => 'מספר העיצוב בספר הרקמות וקוד החוט, למשל 88437-2149. ריק: מזהים מהשם. 0: בלי רקמה נוספת ובלי "אותה רקמה על כובע אחר".',
	) );
} );
add_action( 'woocommerce_admin_process_product_object', function ( $p ) {
	if ( isset( $_POST['_kls_book'] ) ) { // phpcs:ignore
		$v = preg_replace( '/[^0-9a-z\-]/', '', strtolower( wp_unslash( $_POST['_kls_book'] ) ) ); // phpcs:ignore
		'' === $v ? $p->delete_meta_data( '_kls_book' ) : $p->update_meta_data( '_kls_book', $v );
	}
} );

/** WooCommerce → כובעים מספר הרקמות: which ready caps were recognised, to check */
add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', 'כובעים מספר הרקמות', 'כובעים מספר הרקמות', 'manage_woocommerce', 'kls-book', function () {
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'fields' => 'ids' ) );
		echo '<div class="wrap" dir="rtl"><h1>כובעים מספר הרקמות</h1><p>הכובעים שיש להם רקמה נוספת ב-₪' . (int) kls_x_price() . ' ו"אותה רקמה על כובע אחר". מתקנים בעמוד המוצר, בשדה "רקמה מספר הרקמות".</p>';
		echo '<table class="widefat striped"><thead><tr><th>מוצר</th><th>רקמה</th><th>חוט</th><th>גזרה</th><th>צבע הכובע בכלי</th><th>מקור</th></tr></thead><tbody>';
		$vs  = kls_variants();
		$gal = kls_gallery();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || ! preg_match( '/dad\s*cap|בייסבול|baseball/iu', $p->get_name() ) ) {
				continue;
			}
			$b = kls_book_for_product( $p );
			$t = $b && $b['thread'] ? kls_find( kls_threads(), 'code', $b['thread'] ) : null;
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $p->get_name() ) . '</a>' . ( 'publish' !== $p->get_status() ? ' (טיוטה)' : '' ) . '</td>'
				. '<td>' . ( $b ? esc_html( kls_design_name( $gal[ $b['id'] ] ) . ' · ' . $b['id'] ) : '<b>לא זוהה</b>' ) . '</td>'
				. '<td>' . esc_html( $t ? $t['name'] : ( $b ? ( $b['thread'] ? $b['thread'] : '—, אין "אותה רקמה על כובע אחר"' ) : '' ) ) . '</td>'
				. '<td>' . esc_html( $b ? $b['shape'] : '' ) . '</td>'
				. '<td>' . esc_html( $b && $b['v'] && isset( $vs[ $b['v'] ] ) ? $vs[ $b['v'] ]['name'] : ( $b ? '— (לא נמצא, התצוגה על כובע אחר)' : '' ) ) . '</td>'
				. '<td>' . esc_html( $b ? ( 'meta' === $b['from'] ? 'ידני' : ( 'guess' === $b['from'] ? 'מהשם, החוט ניחוש' : 'מהשם' ) ) : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	} );
}, 20 );

/* ---------- 2. the same embroidery on other caps + the page's script ---------- */
add_action( 'woocommerce_after_add_to_cart_form', function () {
	global $product;
	$b = $product ? kls_book_for_product( $product ) : null;
	if ( ! $b ) {
		return;
	}
	$d = kls_book_page_data( $product, $b );
	$f = array();
	foreach ( kls_x_fonts() as $fid ) {
		$ff = kls_find( kls_fonts(), 'id', $fid );
		if ( $ff && 0 !== strpos( $ff['g'], 'Heebo' ) ) {
			$f[] = 'family=' . $ff['g'];
		}
	}
	echo '<link rel="stylesheet" href="' . esc_url( 'https://fonts.googleapis.com/css2?' . implode( '&', array_unique( $f ) ) . '&display=swap' ) . '">';
	echo '<style>@font-face{font-family:"Stam Ashkenaz CLM";src:url(' . esc_url( add_query_arg( array( 'kls_font' => 'stam', 'ver' => KLS_VERSION ), home_url( '/' ) ) ) . ') format("truetype");font-display:swap}</style>';
	if ( $d['thread'] || ! $d['design']['m'] ) {
		echo '<section class="klb" id="klb" hidden><div class="klb-hd"><div class="klb-kick">אותה רקמה, כובע אחר</div>'
			. '<h3>אהבתם את הרקמה? היא מגיעה גם בצבעים אחרים<i>.</i></h3>'
			. '<p>בוחרים כובע ומוסיפים לסל, או פותחים בעיצוב אישי ומשנים מה שרוצים</p><div class="klb-types" id="klb-types"></div></div>'
			. '<div class="klb-rail"><div class="klb-arrows"><button type="button" id="klb-prev" aria-label="הקודם">→</button><button type="button" id="klb-next" aria-label="הבא">←</button></div><div class="klb-track" id="klb-track"></div></div></section>'
			. '<div class="klb-sheet" id="klb-sheet" hidden><div class="klb-box" role="dialog" aria-modal="true"><div class="klb-im" id="klb-im"></div><div class="klb-in">'
			. '<button type="button" class="klb-x" id="klb-x" aria-label="סגירה">✕</button><h4 id="klb-t"></h4><div class="klb-meta" id="klb-meta"></div><div class="klb-cols" id="klb-cols"></div>'
			. '<div class="klb-two"><button type="button" class="klb-a" id="klb-add"></button><a class="klb-b" id="klb-edit" href="#">לשנות בעיצוב אישי</a></div>'
			. '<div class="klb-fine">רקמה מוכנה מהספר על כובע בצבע שבחרתם · יוצא תוך 2 ימי עסקים</div></div></div></div>';
	}
	echo '<script>window.KLB=' . wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ';</script>';
	echo '<style>' . kls_book_css() . '</style><script>' . kls_book_js() . '</script>'; // phpcs:ignore
} );

function kls_book_css() {
	return <<<'CSS'
form.cart:has(.klx){flex-wrap:wrap!important}
.klx{order:-1;flex:0 0 100%!important;max-width:100%;box-sizing:border-box;border:1px solid #171717;border-radius:4px;margin:0 0 14px;width:100%;background:#fff;color:#171717;font-family:Heebo,sans-serif}
.klx-on{display:flex;gap:12px;align-items:center;padding:12px 14px;cursor:pointer;margin:0}
.klx-on input{width:22px;height:22px;accent-color:#171717;flex:none;margin:0}
.klx-h{flex:1;line-height:1.35}.klx-h b{display:block;font-weight:700}.klx-h small{color:#6B6B69;font-size:13px}
.klx-plus{font-weight:700;white-space:nowrap}
.klx-body{border-top:1px solid #DDD3BD;padding:12px 14px 14px}
.klx-prev{aspect-ratio:1.9;max-height:240px;background:#fff;margin:-4px 0 6px;overflow:hidden}.klx-prev svg{width:100%;height:100%;display:block}
.klx-lbl{font-weight:500;margin:10px 0 6px;display:flex;justify-content:space-between}.klx-lbl small{color:#6B6B69;font-weight:400}
.klx-seg{display:flex;gap:8px}
.klx-seg button,.klx-fonts button{flex:1;border:1px solid #DDD3BD;background:#fff;color:#171717;border-radius:4px;padding:8px 6px;cursor:pointer;line-height:1.15;font:inherit;text-transform:none;letter-spacing:0;min-height:0}
.klx-seg button small{display:block;color:#6B6B69;font-size:12px}
.klx-seg button.on{border-color:#171717;background:#171717;color:#fff}.klx-seg button.on small{color:#DDD3BD}.klx-seg button.on:before{content:"✓ ";font-weight:700}
.klx-fonts button.on{border-color:#171717;box-shadow:inset 0 0 0 1px #171717;background:#fff;color:#171717;position:relative}.klx-fonts button.on:after{content:"✓";position:absolute;top:3px;left:5px;font-size:12px;font-weight:700;font-family:Heebo,sans-serif}
.klx-fonts .klx-fmore{grid-column:1/-1;border-style:dashed;color:#171717;font-weight:500;padding:8px}
.klx-txt{width:100%;border:1px solid #DDD3BD;border-radius:4px;padding:10px 12px;font-size:18px;font-weight:700;letter-spacing:2px;text-align:center;background:#fff;color:#171717}
.klx-txt:focus{outline:2px solid #AE8E42;outline-offset:1px;border-color:#171717}
.klx-fonts{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.klx-fonts button span{display:block;font-size:20px;min-height:26px;white-space:nowrap;overflow:hidden;text-overflow:clip}.klx-fonts button small{color:#6B6B69;font-size:11px;font-family:Heebo,sans-serif}
.klx-fonts button[disabled]{opacity:.35;cursor:not-allowed}
.klx-threads{display:flex;gap:9px;flex-wrap:wrap}
.klx-threads button{width:30px;height:30px;border-radius:50%;border:1px solid #DDD3BD;cursor:pointer;padding:0;min-height:0}
.klx-threads button.on{box-shadow:0 0 0 2px #fff,0 0 0 4px #171717}
.klx-when{margin-top:12px;background:#F4EEE1;padding:8px 10px;font-size:13px}
.klx-more{display:block;margin-top:10px;font-size:13px;color:#6B6B69;text-decoration:none;line-height:1.5}.klx-more b{color:#171717;font-weight:700;border-bottom:1px solid #171717;white-space:nowrap}
.klb{border-top:1px solid #DDD3BD;padding:28px 0 30px;margin:24px 0 0;color:#171717;font-family:Heebo,sans-serif;direction:rtl;clear:both;width:100%}
.klb-hd{padding:0 16px}
.klb-kick{display:flex;align-items:center;gap:8px;color:#6B6B69;font-size:13px;font-weight:500}.klb-kick:before{content:"";width:18px;height:2px;background:#AE8E42}
.klb h3{font-size:26px;font-weight:900;margin:4px 0;line-height:1.15;color:#171717}.klb h3 i{color:#AE8E42;font-style:normal}
.klb-hd p{margin:0 0 14px;color:#6B6B69}
.klb-types{display:flex;gap:8px;margin-bottom:14px}
.klb-types button{border:1px solid #DDD3BD;background:#fff;color:#171717;border-radius:4px;padding:6px 12px;cursor:pointer;font:inherit;min-height:0;text-transform:none;letter-spacing:0}
.klb-types button.on{background:#171717;color:#fff;border-color:#171717}.klb-types small{opacity:.7}
.klb-rail{position:relative}
.klb-track{display:flex;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;padding:0 16px 4px;scroll-padding:0 16px}
.klb-track::-webkit-scrollbar{display:none}
.klb-card{flex:0 0 calc((100% - 80px)/5);scroll-snap-align:start;border:0;background:#fff;padding:0;text-align:right;cursor:pointer;color:#171717;font:inherit;min-height:0;text-transform:none;letter-spacing:0}
@media (max-width:767px){.klb-card{flex-basis:62%}.klb h3{font-size:21px}.klb-arrows{display:none!important}}
.klb.klb-sum{margin:6px 0 0;padding:18px 0 20px;border-bottom:1px solid #DDD3BD}.klb-sum .klb-hd{padding:0}.klb-sum h3{font-size:20px}.klb-sum .klb-hd p{font-size:14px;margin-bottom:10px}.klb-sum .klb-track{padding:0 0 4px;scroll-padding:0}.klb-sum .klb-card{flex-basis:calc((100% - 24px)/2.6)}
@media (max-width:767px){.klb-sum .klb-card{flex-basis:44%}}
.klb-card .im{aspect-ratio:1;background:#fff;overflow:hidden;display:block}
.klb-card canvas,.klb-card img{width:100%;height:100%;object-fit:contain;display:block}
.klb-card .nm{display:block;font-weight:500;margin-top:6px}
.klb-card .pr{display:flex;justify-content:space-between;align-items:center;margin-top:2px}.klb-card .pr span{font-weight:700}
.klb-card .pr em{font-style:normal;font-size:13px;border-bottom:1px solid #171717}
.klb-card.diy .im{background:#171717;color:#fff;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;padding:18px;gap:8px}
.klb-card.diy .im b{font-size:22px;font-weight:900;line-height:1.1}.klb-card.diy .im small{color:#cfcfcf}
.klb-card.diy .im .go{margin-top:6px;background:#fff;color:#171717;border-radius:4px;padding:8px 12px;font-weight:700;font-size:14px}
.klb-thr{display:block;font-weight:400;color:#6B6B69;font-size:.85em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.klb-sum .klb-card.diy .im{padding:12px;gap:6px;overflow:hidden}.klb-sum .klb-card.diy .im b{font-size:17px}.klb-sum .klb-card.diy .im small{font-size:12px;line-height:1.35}.klb-sum .klb-card.diy .im .go{margin-top:2px;padding:7px 10px;font-size:13px}
@media (max-width:420px){.klb-sum .klb-card.diy .im b{font-size:15px}.klb-sum .klb-card.diy .im small{font-size:11px}}
.klb-arrows{position:absolute;top:-52px;left:16px;display:flex;gap:6px}
.klb-arrows button{width:38px;height:38px;background:#171717;color:#fff;border:0;border-radius:4px;cursor:pointer;font-size:18px;padding:0;min-height:0}
.klb-sheet{position:fixed;inset:0;background:rgba(23,23,23,.45);display:flex;align-items:center;justify-content:center;z-index:99999;direction:rtl;font-family:Heebo,sans-serif}
.klb-sheet[hidden]{display:none}
@media (max-width:767px){.klb-sheet{align-items:flex-end}}
.klb-box{background:#fff;width:min(440px,100vw);border-radius:4px;overflow:hidden;color:#171717;max-height:96vh;overflow-y:auto}
.klb-im{aspect-ratio:1.2;background:#fff}.klb-im img{width:100%;height:100%;object-fit:contain;display:block}
.klb-in{padding:14px 16px 16px;border-top:1px solid #DDD3BD}
.klb-in h4{margin:0;font-size:19px;font-weight:900;color:#171717}
.klb-meta{color:#6B6B69;font-size:14px;margin:2px 0 10px}
.klb-cols{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap}
.klb-cols button{width:30px;height:30px;border-radius:50%;border:1px solid #DDD3BD;cursor:pointer;padding:0;min-height:0}
.klb-cols button.on{box-shadow:0 0 0 2px #fff,0 0 0 3px #171717}
.klb-two{display:flex;gap:8px}
.klb-two .klb-a,.klb-two .klb-b{flex:1;border-radius:4px;padding:12px;font-weight:700;cursor:pointer;font:inherit;font-weight:700;text-align:center;text-decoration:none;line-height:1.3;min-height:0;text-transform:none;letter-spacing:0}
.klb-a{background:#171717;color:#fff;border:0}.klb-a[disabled]{opacity:.6}
.klb-b{background:#fff;color:#171717;border:1px solid #171717}
.klb-x{float:left;border:0;background:none;font-size:20px;cursor:pointer;line-height:1;color:#171717;padding:0;min-height:0}
.klb-fine{color:#6B6B69;font-size:12px;margin-top:8px}
.klb-ok{color:#171717;font-weight:500;margin-top:8px}.klb-ok a{color:#171717;text-decoration:underline}
CSS;
}

function kls_book_js() {
	return <<<'JS'
(function () {
  var D = window.KLB; if (!D) return;
  var $ = function (id) { return document.getElementById(id); }, IMG = 1024;
  var load = function (src) { return new Promise(function (ok, no) { var i = new Image(); i.onload = function () { ok(i); }; i.onerror = function () { no(src); }; i.src = src; }); };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var money = function (n) { return '₪' + Math.round(n); };

  /* ---------- 1. the extra embroidery ---------- */
  var X = D.x, xs = { on: false, place: 'left', text: '', font: '', thread: X && X.threads[0] ? X.threads[0].code : '' };
  function xFont() { return X.fonts.find(function (f) { return f.id === xs.font; }); }
  function xThread() { return X.threads.find(function (t) { return t.code === xs.thread; }); }
  var FMORE = false, FSHOW = 6;
  function fontList() { // Hebrew letters: Hebrew fonts; English: English ones; nothing yet: Hebrew
    var he = /[\u0590-\u05FF]/.test(xs.text), en = /[A-Za-z]/.test(xs.text);
    var l = X.fonts.filter(function (q) { return (he || !en ? q.he : true) && (en ? q.en : true); });
    return l.length ? l : X.fonts.filter(function (q) { return he ? q.he : q.en; });
  }
  function renderFonts() { // each font shows the customer's own letters
    var l = fontList(), sample = xs.text || (l[0] && !l[0].he ? 'AB' : 'אב'), i = l.findIndex(function (q) { return q.id === xs.font; });
    if (i >= FSHOW) FMORE = true;
    var shown = FMORE ? l : l.slice(0, FSHOW);
    $('klx-fonts').innerHTML = shown.map(function (f) { return '<button type="button" data-f="' + f.id + '"' + (f.id === xs.font ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"') + '><span style="font-family:' + esc(f.css) + ';font-weight:' + f.w + '">' + esc(sample) + '</span><small>' + esc(f.name) + '</small></button>'; }).join('')
      + (l.length > FSHOW ? '<button type="button" class="klx-fmore" id="klx-fmore">' + (FMORE ? 'פחות גופנים ▴' : 'עוד ' + (l.length - FSHOW) + ' גופנים ▾') + '</button>' : '');
    $('klx-fonts').querySelectorAll('button[data-f]').forEach(function (b) { b.onclick = function () { pickFont(b.dataset.f); }; });
    if ($('klx-fmore')) $('klx-fmore').onclick = function () { FMORE = !FMORE; renderFonts(); };
  }
  function fitFont() {
    var l = fontList(); if (!l.some(function (q) { return q.id === xs.font; }) && l[0]) { xs.font = l[0].id; $('klx-font-in').value = xs.font; }
    renderFonts(); drawX();
  }
  function pickFont(id) { xs.font = id; $('klx-font-in').value = id; renderFonts(); drawX(); }
  // the owner, 27.12: the side and back in the cap's own colour. Paints the saturated base picture; background, shadow and buckle stay
  function paintCap(im, hex) {
    var c = document.createElement('canvas'); c.width = im.naturalWidth; c.height = im.naturalHeight; var x = c.getContext('2d'); x.drawImage(im, 0, 0);
    var d = x.getImageData(0, 0, c.width, c.height), A = d.data, W = c.width, camo = hex === 'camo', T = camo ? [0, 0, 0] : [0, 2, 4].map(function (k) { return parseInt(hex.substr(k, 2), 16); }), v = [], i, k;
    var sat = function (i) { return Math.max(A[i], A[i + 1], A[i + 2]) - Math.min(A[i], A[i + 1], A[i + 2]); };
    for (i = 0; i < A.length; i += 16) if (sat(i) > 70) v.push(A[i]);
    v.sort(function (a, b) { return a - b; }); var m = v[v.length >> 1] || 150, g = (.3 * T[0] + .59 * T[1] + .11 * T[2]) / 255 > .6 ? .75 : 1;
    var n = function (X, Y, s) { return Math.sin(X / s + 2.1 * Math.sin(Y / s * .9)) + Math.sin(Y / s * 1.3 + 1.7 * Math.sin(X / s * .7 + 1)); }, C = [[38, 34, 28], [86, 58, 36], [74, 82, 48], [150, 122, 84]];
    for (i = 0; i < A.length; i += 4) {
      var a = Math.min(1, Math.max(0, (sat(i) - 14) / 40)); if (!a) continue; var t = T;
      if (camo) { var p = i / 4, X0 = p % W, Y0 = p / W | 0, q = n(X0, Y0, W / 42); t = q > .7 ? C[0] : n(X0 + 300, Y0 + 90, W / 55) > .8 ? C[1] : q < -1 ? C[3] : C[2]; }
      var f = Math.pow(Math.max(.2, A[i] / m), g); for (k = 0; k < 3; k++) A[i + k] = A[i + k] * (1 - a) + Math.min(255, t[k] * f + (f > 1 ? (f - 1) * 50 : 0)) * a;
    }
    x.putImageData(d, 0, 0); return c.toDataURL('image/jpeg', .9);
  }
  function drawX() {
    var G = X.places[xs.place], f = xFont(), t = xThread(); if (!G || !f || !t) return;
    if (X.tint && !G.painted) { // not before the box is opened: no picture is loaded for nothing
      if (xs.on && !G.busy) { G.busy = true; load(G.img).then(function (im) { G.img = paintCap(im, X.tint); G.painted = true; drawX(); }).catch(function () { G.busy = false; }); }
      return;
    }
    var fs = X.h * G.k / 0.72, txt = xs.text || (/[A-Za-z]/.test(xs.text) ? 'AB' : '');
    $('klx-prev').innerHTML = '<svg viewBox="' + G.vb.join(' ') + '"><image href="' + G.img + '" width="' + IMG + '" height="' + IMG + '"/>' +
      (xs.text ? '<text x="' + G.cx + '" y="' + G.cy + '" text-anchor="middle" dominant-baseline="central" direction="' + (/[\u0590-\u05FF]/.test(xs.text) ? 'rtl' : 'ltr') + '" style="font-family:' + esc(f.css).replace(/&quot;/g, "'") + ';font-weight:' + f.w + ';font-size:' + fs.toFixed(1) + 'px;fill:' + t.hex + ';filter:drop-shadow(0 1px 1px rgba(0,0,0,.45))">' + esc(xs.text) + '</text>' : '') + '</svg>';
    clearTimeout(drawX.t); drawX.t = setTimeout(makePng, 250);
  }
  function makePng() { // the letters alone, transparent, 300 dpi of their real height: for the order mail and Hatch
    var f = xFont(), t = xThread(); if (!xs.on || !xs.text || !f || !t) { $('klx-png').value = ''; return; }
    var px = Math.round(X.h / 2.54 * 300), c = document.createElement('canvas'), x = c.getContext('2d'), font = f.w + ' ' + Math.round(px / 0.72) + 'px ' + f.css;
    if (document.fonts && !document.fonts.check(font, xs.text)) { document.fonts.load(font, xs.text).then(function () { makePng(); }, function () {}); } // 22.12: a font not loaded yet (STaM) came out in the fallback: draw again once it is in
    x.font = font; var w = Math.ceil(x.measureText(xs.text).width) + px; c.width = w; c.height = Math.round(px * 2);
    x.font = font; x.fillStyle = t.hex; x.textAlign = 'center'; x.textBaseline = 'middle'; x.direction = /[\u0590-\u05FF]/.test(xs.text) ? 'rtl' : 'ltr';
    x.fillText(xs.text, w / 2, c.height / 2);
    try { $('klx-png').value = c.toDataURL('image/png'); } catch (e) { $('klx-png').value = ''; }
  }
  if (X && $('klx')) {
    $('klx-threads').innerHTML = X.threads.map(function (t) { return '<button type="button" data-c="' + t.code + '" title="' + esc(t.name) + '" style="background:' + t.hex + '"></button>'; }).join('');
    // fonts: renderFonts()
    var pickThread = function (code) { xs.thread = code; $('klx-thread-in').value = code; $('klx-thr-name').textContent = xThread().name; $('klx-threads').querySelectorAll('button').forEach(function (b) { b.classList.toggle('on', b.dataset.c === code); }); drawX(); };
    $('klx-threads').querySelectorAll('button').forEach(function (b) { b.onclick = function () { pickThread(b.dataset.c); }; });
    $('klx-place').querySelectorAll('button').forEach(function (b) { b.onclick = function () { xs.place = b.dataset.p; $('klx-place-in').value = xs.place; $('klx-place').querySelectorAll('button').forEach(function (q) { q.classList.toggle('on', q === b); q.setAttribute('aria-pressed', q === b ? 'true' : 'false'); }); drawX(); }; });
    $('klx-txt').addEventListener('input', function () { xs.text = this.value.trim(); $('klx-cnt').textContent = this.value.length + '/' + X.max; fitFont(); drawX(); });
    fitFont(); pickThread(D.thread && X.threads.some(function (t) { return t.code === D.thread.code; }) ? D.thread.code : xs.thread); // the thread of the cap's own embroidery first
    var form = $('klx').closest('form'), priceEl = document.querySelector('.elementor-widget-woocommerce-product-price .price, .summary .price'), price0 = priceEl ? priceEl.innerHTML : '';
    $('klx-on').addEventListener('change', function () {
      xs.on = this.checked; $('klx').querySelector('.klx-body').hidden = !xs.on; drawX();
      if (priceEl) priceEl.innerHTML = xs.on ? price0 + ' <small style="font-size:.6em;font-weight:500;color:#6B6B69">+ ' + money(X.price) + ' רקמה</small>' : price0;
      if (xs.on) setTimeout(function () { $('klx-txt').focus(); }, 50);
      stickyX();
    });
    // the phone's low bar (product page 2026, snippet #48) shows the price: add the ₪39 there too
    function stickyX() { setTimeout(function () { if (window.klPpUpd) window.klPpUpd(); var s = document.querySelector('.kl-pp-sticky .t span'); var q = parseInt(((form && form.querySelector('input.qty')) || {}).value || '1', 10) || 1; if (s && xs.on) s.textContent += ' + ' + money(X.price * q) + ' רקמה'; }, 0); }
    if (form) form.addEventListener('change', function (e) { if (e.target && e.target.classList.contains('qty')) stickyX(); });
    if (form) form.addEventListener('input', function (e) { if (e.target && e.target.classList.contains('qty')) stickyX(); });
    document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.kl-bd')) stickyX(); });
    if (form) form.addEventListener('submit', function (e) {
      if (xs.on && !xs.text) { e.preventDefault(); e.stopImmediatePropagation(); $('klx-txt').focus(); $('klx-txt').style.borderColor = '#C21A1A'; return; }
      if (xs.on && !form.klsFontOk && document.fonts) { var f0 = xFont(), ft = f0 && (f0.w + ' 100px ' + f0.css); if (ft && !document.fonts.check(ft, xs.text)) { e.preventDefault(); e.stopImmediatePropagation(); var btn = form.querySelector('[type=submit]'); document.fonts.load(ft, xs.text).catch(function () {}).then(function () { makePng(); form.klsFontOk = 1; btn ? btn.click() : form.submit(); setTimeout(function () { form.klsFontOk = 0; }, 1500); }); return; } }
      if (xs.on) makePng();
    }, true);
  }

  /* ---------- 2. the same embroidery on other caps ---------- */
  var sec = $('klb'); if (!sec) return;
  var rel = document.querySelector('.elementor-widget-woocommerce-product-related, .related.products, .up-sells');
  var top = rel && (rel.closest('.e-con.e-parent') || rel.closest('.elementor-top-section') || rel);
  var hd = [].slice.call(document.querySelectorAll('h2,h3')).find(function (w) { return /אולי יעניין|מוצרים קשורים/.test(w.textContent); }); // the new product page (#48): the related heading sits in its own box beside the grid
  if (hd && rel) { while (hd.parentElement && !hd.parentElement.contains(rel)) hd = hd.parentElement; if (hd.contains(rel)) hd = null; }
  // the owner, 22.12: right under "add to cart" (after its ✓ shipping lines), the story and details after it
  var atc = (document.querySelector("form.cart") || {}).closest ? document.querySelector("form.cart").closest(".elementor-widget, .summary") : null, aft = atc;
  if (atc && atc.nextElementSibling && /משלוח|איסוף/.test(atc.nextElementSibling.textContent) && atc.nextElementSibling.textContent.length < 300) aft = atc.nextElementSibling;
  if (aft && aft.parentNode) { aft.parentNode.insertBefore(sec, aft.nextSibling); sec.classList.add("klb-sum"); }
  else if (hd && hd.parentNode) hd.parentNode.insertBefore(sec, hd); else if (top && top.parentNode) top.parentNode.insertBefore(sec, top); else { var main = document.querySelector(".elementor-location-single, .product"); if (main) main.appendChild(sec); }
  var thr = D.thread, hex = thr ? thr.hex : '#ffffff';
  function lum(h) { h = h.replace('#', ''); var r = parseInt(h.substr(0, 2), 16) / 255, g = parseInt(h.substr(2, 2), 16) / 255, b = parseInt(h.substr(4, 2), 16) / 255; return 0.2126 * r + 0.7152 * g + 0.0722 * b; }
  var near = function (a, b) { return Math.abs(lum(a) - lum(b)) <= 0.36; };
  var caps = D.caps.map(function (c) { // the thread must show on the cap: where it would not (white on white), the cap comes with another thread (the owner, 22.12)
    var t = thr; if (thr && near(c.hex, hex)) t = (D.alts || []).filter(function (a) { return a.code !== thr.code && !near(c.hex, a.hex); })[0] || null;
    if (thr && !t) return null; c.t = t; return c;
  }).filter(Boolean);
  if (!caps.length) return;
  var shapes = ['dad', 'baseball'].filter(function (s) { return caps.some(function (c) { return c.shape === s; }); }), shape = shapes.indexOf(D.shape) >= 0 ? D.shape : shapes[0];
  // the same design stitched in another thread: keep its stitches' light and shade, in this thread's colour
  function recolor(img, to) {
    var c = document.createElement('canvas'); c.width = img.naturalWidth || img.width; c.height = img.naturalHeight || img.height;
    var x = c.getContext('2d'); x.drawImage(img, 0, 0); var d = x.getImageData(0, 0, c.width, c.height), A = d.data, i, s = 0, n = 0;
    var L = function (i) { return 0.299 * A[i] + 0.587 * A[i + 1] + 0.114 * A[i + 2]; };
    for (i = 0; i < A.length; i += 4) if (A[i + 3] > 128) { s += L(i); n++; }
    var m = Math.max(8, s / Math.max(1, n)), h = to.replace('#', ''), T = [0, 2, 4].map(function (k) { return parseInt(h.substr(k, 2), 16); });
    for (i = 0; i < A.length; i += 4) { if (!A[i + 3]) continue; var f = Math.min(1.3, Math.max(0.45, L(i) / m)); for (var k = 0; k < 3; k++) A[i + k] = Math.min(255, T[k] * f + (f > 1 ? (f - 1) * 60 : 0)); }
    x.putImageData(d, 0, 0); return c;
  }
  var stitched = D.stitched ? load(D.stitched).catch(function () { return null; })
    : (D.recolor && thr ? load(D.recolor).then(function (i) { return recolor(i, hex); }).catch(function () { return null; }) : Promise.resolve(null));
  var stCache = {};
  function stitchFor(t) { // the stitched photo in the cap's own thread: the original one, or recolored to the other thread
    if (!t || t === thr) return stitched; if (stCache[t.code]) return stCache[t.code];
    var src = D.stitched || D.recolor; return stCache[t.code] = src ? load(src).then(function (i) { return recolor(i, t.hex); }).catch(function () { return null; }) : Promise.resolve(null);
  }
  // no stitched picture at all: the drawing gets satin stitches (fine slanted threads, a raised edge), so it reads as embroidery
  function satin(art, w, h) {
    var S = 2, W = Math.max(2, Math.round(w * S)), H = Math.max(2, Math.round(h * S)), c = document.createElement('canvas'); c.width = W; c.height = H;
    var x = c.getContext('2d'); x.drawImage(art, 0, 0, W, H);
    var m = document.createElement('canvas'); m.width = W; m.height = H; var mx = m.getContext('2d'); mx.filter = 'blur(' + (1.6 * S) + 'px)'; mx.drawImage(c, 0, 0); var B = mx.getImageData(0, 0, W, H).data;
    var d = x.getImageData(0, 0, W, H), A = d.data, P = 3.2 * S;
    for (var y = 0; y < H; y++) for (var q = 0; q < W; q++) { var i = (y * W + q) * 4; if (!A[i + 3]) continue;
      var t = ((q * 0.55 + y) % P) / P, st = 0.86 + 0.22 * Math.sin(t * Math.PI), edge = B[i + 3] / 255, f = st * (0.78 + 0.22 * edge);
      for (var k = 0; k < 3; k++) A[i + k] = Math.max(0, Math.min(255, A[i + k] * f + (st - 0.86) * 70)); }
    x.putImageData(d, 0, 0); return c;
  }
  var svgArt = function (h) { h = h || hex; var s = D.design.s.replace(/currentColor/g, h); if (!/fill=/.test(s)) s = s.replace('<svg', '<svg fill="' + h + '"'); return load('data:image/svg+xml;charset=utf-8,' + encodeURIComponent(s)); };
  var vbOf = function () { var m = D.design.s.match(/viewBox="([^"]+)"/); return m ? m[1].trim().split(/[\s,]+/).map(Number) : [0, 0, 100, 30]; };

  // the stitches take the fabric's light, a little of its weave and grain, and sink in (mockups/embroidery-products, 7.12)
  function embed(ctx, img, x, y, w, h) {
    var P = 10, X0 = Math.floor(x) - P, Y0 = Math.floor(y) - P, W = Math.ceil(w) + P * 2 + 1, H = Math.ceil(h) + P * 2 + 1;
    var fab = ctx.getImageData(X0, Y0, W, H), fc = document.createElement('canvas'); fc.width = W; fc.height = H; fc.getContext('2d').putImageData(fab, 0, 0);
    var lc = document.createElement('canvas'); lc.width = W; lc.height = H; var lx = lc.getContext('2d'); lx.filter = 'blur(5px)'; lx.drawImage(fc, 0, 0); var light = lx.getImageData(0, 0, W, H).data;
    var dc = document.createElement('canvas'); dc.width = W; dc.height = H; var dx = dc.getContext('2d'); dx.drawImage(img, x - X0, y - Y0, w, h); var Dd = dx.getImageData(0, 0, W, H);
    var A = Dd.data, F = fab.data, L = function (d, i) { return 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]; }, sum = 0, n = 0, i;
    for (i = 0; i < A.length; i += 4) if (A[i + 3] > 128) { sum += L(light, i); n++; }
    var mean = Math.max(8, sum / Math.max(1, n));
    for (i = 0; i < A.length; i += 4) { if (!A[i + 3]) continue; var s = Math.pow(Math.min(1.25, Math.max(0.7, L(light, i) / mean)), 0.85), wv = (L(F, i) - L(light, i)) * 0.35, gr = (Math.random() - 0.5) * 6; for (var c = 0; c < 3; c++) A[i + c] = Math.max(0, Math.min(255, A[i + c] * s * 0.95 + wv + gr)); }
    dx.putImageData(Dd, 0, 0);
    ctx.save(); ctx.shadowColor = 'rgba(0,0,0,0.22)'; ctx.shadowBlur = 5; ctx.shadowOffsetX = 10000; ctx.shadowOffsetY = 2; ctx.drawImage(dc, X0 - 10000, Y0);
    ctx.shadowColor = 'rgba(0,0,0,0.35)'; ctx.shadowBlur = 1.2; ctx.shadowOffsetX = 10000.4; ctx.shadowOffsetY = 0.8; ctx.drawImage(dc, X0 - 10000, Y0); ctx.restore();
    ctx.drawImage(dc, X0, Y0);
  }
  var OUT = 600, made = {};
  function make(c) { // the cap's plain photo + the design on the front, as a canvas
    if (made[c.id]) return made[c.id];
    return made[c.id] = Promise.all([load(c.geo.img), stitchFor(c.t)]).then(function (r) {
      var photo = r[0], real = r[1], G = c.geo, vb = G.vb, sc = OUT / vb[2], cv = document.createElement('canvas'); cv.width = cv.height = OUT;
      var ctx = cv.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, OUT, OUT); ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(photo, -vb[0] * sc, -vb[1] * sc, IMG * sc, IMG * sc);
      var mf = D.maxF[c.shape] || { maxW: 12, maxH: 6 }, wcm = Math.min(mf.maxW, D.design.mm ? D.design.mm[0] / 10 : 6), ratio = real ? real.height / real.width : vbOf()[3] / vbOf()[2], hcm = wcm * ratio;
      if (hcm > mf.maxH) { hcm = mf.maxH; wcm = hcm / ratio; }
      c.wcm = Math.round(wcm * 10) / 10;
      var w = wcm * G.k * sc, h = hcm * G.k * sc, x = (G.cx - vb[0]) * sc - w / 2, y = (G.cy - vb[1]) * sc - h / 2;
      if (real) { try { embed(ctx, real, x, y, w, h); } catch (e) { ctx.drawImage(real, x, y, w, h); } return cv; }
      return svgArt(c.t ? c.t.hex : hex).then(function (art) { try { embed(ctx, satin(art, w, h), x, y, w, h); } catch (e) { ctx.save(); ctx.shadowColor = 'rgba(0,0,0,.4)'; ctx.shadowBlur = 2; ctx.shadowOffsetY = 1.2; ctx.drawImage(art, x, y, w, h); ctx.restore(); } return cv; });
    });
  }
  function fill() {
    var list = caps.filter(function (c) { return c.shape === shape; });
    $('klb-track').innerHTML = list.map(function (c) {
      return '<button type="button" class="klb-card" data-id="' + c.id + '"><span class="im" data-im="' + c.id + '"></span><span class="nm">' + esc(D.shapes[c.shape] + ' · ' + c.name) + (c.t && c.t !== thr ? '<small class="klb-thr">חוט ' + esc(c.t.name) + '</small>' : '') + '</span><span class="pr"><span>' + money(c.price) + '</span><em>לבחור</em></span></button>';
    }).join('') + '<a class="klb-card diy" href="' + esc(D.studio + '&book=' + D.design.id + '-' + (thr ? thr.code : '')) + '"><span class="im"><b>רוצים לשנות משהו?</b><small>אותה רקמה, ובוחרים בעצמכם כובע, צבע חוט ומה להוסיף</small><span class="go">לעיצוב אישי ←</span></span><span class="nm">עיצוב אישי</span><span class="pr"><span>מ-' + money(Math.min.apply(null, caps.map(function (c) { return c.price; }))) + '</span><em>לעצב</em></span></a>';
    $('klb-track').scrollLeft = 0;
    var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { io.unobserve(e.target); draw(e.target); } }); }, { root: $('klb-track'), rootMargin: '0px 400px' }) : null;
    $('klb-track').querySelectorAll('[data-im]').forEach(function (el) { if (io) io.observe(el); else draw(el); });
    $('klb-track').querySelectorAll('.klb-card[data-id]').forEach(function (b) { b.onclick = function () { open(+b.dataset.id); }; });
  }
  function draw(el) { var c = caps.find(function (q) { return q.id === +el.dataset.im; }); make(c).then(function (cv) { el.innerHTML = ''; el.appendChild(cv); }).catch(function () { el.innerHTML = '<img src="' + c.geo.img + '" alt="">'; }); }
  if (shapes.length > 1) {
    $('klb-types').innerHTML = shapes.map(function (s) { var n = caps.filter(function (c) { return c.shape === s; }).length; return '<button type="button" data-s="' + s + '" class="' + (s === shape ? 'on' : '') + '">' + D.shapes[s] + ' <small>' + n + ' צבעים</small></button>'; }).join('');
    $('klb-types').querySelectorAll('button').forEach(function (b) { b.onclick = function () { shape = b.dataset.s; $('klb-types').querySelectorAll('button').forEach(function (q) { q.classList.toggle('on', q === b); }); fill(); }; });
  }
  $('klb-prev').onclick = function () { $('klb-track').scrollBy({ left: $('klb-track').clientWidth * 0.6, behavior: 'smooth' }); };
  $('klb-next').onclick = function () { $('klb-track').scrollBy({ left: -$('klb-track').clientWidth * 0.6, behavior: 'smooth' }); };
  sec.hidden = false; fill();

  var pick = null, busy = false;
  function open(id) {
    pick = caps.find(function (c) { return c.id === id; }); if (!pick) return;
    $('klb-im').innerHTML = ''; make(pick).then(function (cv) { var i = new Image(); try { i.src = cv.toDataURL('image/jpeg', .9); } catch (e) { i.src = pick.geo.img; } $('klb-im').appendChild(i); });
    $('klb-t').textContent = D.design.name + ' · ' + D.shapes[pick.shape];
    $('klb-meta').textContent = (pick.t ? 'רקמה ב' + pick.t.name + ' · ' : '') + 'כובע ' + pick.name + ' · ' + money(pick.price);
    $('klb-cols').innerHTML = caps.filter(function (c) { return c.shape === pick.shape; }).map(function (c) { return '<button type="button" data-id="' + c.id + '" title="' + esc(c.name) + '" style="background:' + c.hex + '" class="' + (c.id === pick.id ? 'on' : '') + '"></button>'; }).join('');
    $('klb-cols').querySelectorAll('button').forEach(function (b) { b.onclick = function () { open(+b.dataset.id); }; });
    $('klb-add').textContent = 'הוספה לסל · ' + money(pick.price); $('klb-add').disabled = false;
    $('klb-edit').href = D.studio + '&v=' + pick.id + '&book=' + D.design.id + '-' + (pick.t ? pick.t.code : '');
    var ok = $('klb-sheet').querySelector('.klb-ok'); if (ok) ok.remove();
    $('klb-sheet').hidden = false;
  }
  function close() { $('klb-sheet').hidden = true; }
  $('klb-x').onclick = close; $('klb-sheet').onclick = function (e) { if (e.target === this) close(); };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !$('klb-sheet').hidden) close(); });
  $('klb-add').onclick = function () {
    if (busy || !pick) return; busy = true; var b = this; b.disabled = true; b.textContent = 'מוסיפים...';
    make(pick).then(function (cv) {
      var prev = ''; try { prev = cv.toDataURL('image/jpeg', .85); } catch (e) {}
      var fd = new FormData();
      fd.append('nonce', D.nonce);
      fd.append('design', JSON.stringify({ variation: pick.id, qty: 1, items: { front: { type: 'gallery', id: D.design.id, thread: pick.t ? pick.t.code : '', w: pick.wcm || 6, dx: 0, dy: 0, rot: 0 } } }));
      if (prev) fd.append('previews', JSON.stringify({ front: prev }));
      return fetch(D.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }).then(function (r) {
      busy = false;
      if (!r || !r.success) { b.disabled = false; b.textContent = 'הוספה לסל · ' + money(pick.price); alert((r && r.data && r.data.message) || 'לא הצלחנו להוסיף לסל. נסו שוב.'); return; }
      b.textContent = 'נוסף לסל ✓';
      $('klb-sheet').querySelector('.klb-in').insertAdjacentHTML('beforeend', '<div class="klb-ok">הכובע בסל. <a href="' + esc(D.cart) + '">לסל ולתשלום</a></div>');
      if (window.jQuery) window.jQuery(document.body).trigger('wc_fragment_refresh');
    }).catch(function () { busy = false; b.disabled = false; b.textContent = 'הוספה לסל · ' + money(pick.price); alert('לא הצלחנו להוסיף לסל. נסו שוב.'); });
  };
})();
JS;
}

/* The STaM font (Culmus, free for the web) for the product page: the plugin editor cannot add the .ttf file, so it is served from the copy inside the tool's page */
add_action( 'init', function () {
	if ( ! isset( $_GET['kls_font'] ) || 'stam' !== $_GET['kls_font'] ) { // phpcs:ignore
		return;
	}
	$b64 = get_transient( 'kls_stam_' . KLS_VERSION );
	if ( ! $b64 ) {
		$src = (string) file_get_contents( KLS_DIR . 'includes/front.php' ); // phpcs:ignore
		$b64 = preg_match( "/STAM_FONT = 'data:font\/ttf;base64,([A-Za-z0-9+\/=]+)'/", $src, $m ) ? $m[1] : '';
		set_transient( 'kls_stam_' . KLS_VERSION, $b64, MONTH_IN_SECONDS );
	}
	if ( ! $b64 ) {
		status_header( 404 );
		exit;
	}
	header( 'Content-Type: font/ttf' );
	header( 'Cache-Control: public, max-age=31536000, immutable' );
	header( 'Access-Control-Allow-Origin: *' );
	echo base64_decode( $b64 ); // phpcs:ignore
	exit;
}, 1 );
