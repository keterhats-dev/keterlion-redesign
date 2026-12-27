<?php
/**
 * Validating a design that comes from the browser, and the price of one cap.
 * The browser shows the same calculation (studio.js perCap), but only this one counts.
 */
defined( 'ABSPATH' ) || exit;

/**
 * Cleans a design posted by studio.js. Returns the clean design or WP_Error.
 * Clean design: [ 'variation' => int, 'items' => [ side => [...] ] ] with sizes clamped to the side's area.
 */
function kls_clean_design( $raw ) {
	if ( ! is_array( $raw ) ) {
		return new WP_Error( 'kls', 'העיצוב לא הגיע. רעננו את הדף ונסו שוב.' );
	}
	if ( kls_is_shirt( $raw ) ) { // the shirt (3.12): its own variations, sides and colours (below)
		return kls_clean_shirt( $raw );
	}
	$variants = kls_variants();
	$vid      = isset( $raw['variation'] ) ? (int) $raw['variation'] : 0;
	if ( ! isset( $variants[ $vid ] ) ) {
		return new WP_Error( 'kls', 'הכובע שבחרתם כבר לא זמין. בחרו צבע אחר.' );
	}
	if ( ! $variants[ $vid ]['stock'] ) {
		return new WP_Error( 'kls', 'הצבע הזה אזל מהמלאי. בחרו צבע אחר.' );
	}
	$s       = kls_settings();
	$model   = kls_cap_model();
	$shape   = $model['shapes'][ $variants[ $vid ]['shape'] ];
	$gallery = kls_gallery();
	$items   = array();
	foreach ( kls_sides() as $side => $label ) {
		if ( empty( $raw['items'][ $side ] ) || ! is_array( $raw['items'][ $side ] ) ) {
			continue;
		}
		$it   = $raw['items'][ $side ];
		$maxW = (float) $shape['sides'][ $side ]['maxW'];
		$maxH = (float) $shape['sides'][ $side ]['maxH'];
		$type = kls_str( $it['type'] ?? '' );
		$thr  = kls_str( $it['thread'] ?? '' );
		if ( 'gallery' === $type ) {
			$id = kls_str( $it['id'] ?? '' );
			if ( ! isset( $gallery[ $id ] ) ) {
				return new WP_Error( 'kls', 'אחד העיצובים מספר הרקמות כבר לא קיים. בחרו עיצוב אחר.' );
			}
			if ( $gallery[ $id ]['m'] && ! kls_find( kls_threads(), 'code', $thr ) ) {
				return new WP_Error( 'kls', 'צבע החוט לא תקין.' );
			}
			$items[ $side ] = array(
				'type'   => 'gallery',
				'id'     => $id,
				'thread' => $gallery[ $id ]['m'] ? $thr : '',
				'w'      => kls_clamp( $it['w'] ?? 0, 1.5, $maxW ),
			);
		} elseif ( 'text' === $type ) {
			$text  = kls_clean_text( $it['text'] ?? '' );
			$text2 = kls_clean_text( $it['text2'] ?? '' ); // the kiosk's second line (3.12)
			if ( '' === $text ) {
				$text  = $text2;
				$text2 = '';
			}
			if ( '' === $text ) {
				continue;
			}
			foreach ( array( $text, $text2 ) as $line ) {
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $line ) : strlen( $line );
				if ( $len > (int) $s['text_max'] ) {
					return new WP_Error( 'kls', sprintf( 'כל שורה עד %d תווים.', (int) $s['text_max'] ) );
				}
			}
			$all = $text . ' ' . $text2;
			$fnt = kls_find( kls_fonts(), 'id', $it['font'] ?? '' );
			if ( ! $fnt || ! kls_find( kls_threads(), 'code', $thr ) ) {
				return new WP_Error( 'kls', 'הגופן או צבע החוט לא תקינים.' );
			}
			if ( empty( $fnt['he'] ) && preg_match( '/\p{Hebrew}/u', $all ) ) {
				return new WP_Error( 'kls', sprintf( 'בגופן %s אין אותיות בעברית. בחרו גופן אחר.', $fnt['name'] ) );
			}
			if ( empty( $fnt['en'] ) && preg_match( '/[A-Za-z]/', $all ) ) {
				return new WP_Error( 'kls', sprintf( 'בגופן %s אין אותיות באנגלית. בחרו גופן אחר, או כתבו רק בעברית.', $fnt['name'] ) );
			}
			if ( preg_match( '/\p{Hebrew}/u', $all ) && preg_match( '/[A-Za-z]/', $all ) ) {
				return new WP_Error( 'kls', 'אפשר לרקום עברית או אנגלית, לא את שתיהן יחד.' );
			}
			$two            = '' !== $text2;
			$items[ $side ] = array(
				'type'   => 'text',
				'text'   => $text,
				'text2'  => $text2,
				'font'   => kls_str( $it['font'] ),
				'thread' => $thr,
				// letter height; two lines share the area's height
				'h'      => kls_clamp( $it['h'] ?? 0, (float) $s['min_letter'], $two ? $maxH / 2.32 : $maxH ),
				// one line on an arc: -100..100 (up is positive), as the customer set it
				'arc'    => $two ? 0 : (int) kls_clamp( $it['arc'] ?? 0, -100, 100 ),
				'w'      => kls_clamp( $it['w'] ?? 0, 0.5, $maxW ),
			);
		} elseif ( 'logo' === $type ) {
			$token = kls_str( $it['token'] ?? '' );
			$file  = kls_upload_path( $token );
			if ( ! $file ) {
				return new WP_Error( 'kls', 'הלוגו שהעליתם לא נמצא. העלו אותו שוב.' );
			}
			if ( empty( $it['ok'] ) ) {
				return new WP_Error( 'kls', 'צריך לאשר את כללי הלוגו לפני ההוספה לסל.' );
			}
			$items[ $side ] = array(
				'type'  => 'logo',
				'token' => $token,
				'w'     => kls_clamp( $it['w'] ?? 0, 1.5, $maxW ),
			);
		}
	}
	if ( ! $items ) {
		return new WP_Error( 'kls', 'עוד לא בחרתם עיצוב לכובע.' );
	}
	// Where the customer dragged the design: cm from the centre of the area (right and down are positive).
	foreach ( $items as $side => &$it ) {
		$it['dx'] = kls_clamp( $raw['items'][ $side ]['dx'] ?? 0, -(float) $shape['sides'][ $side ]['maxW'] / 2, (float) $shape['sides'][ $side ]['maxW'] / 2 );
		$it['dy'] = kls_clamp( $raw['items'][ $side ]['dy'] ?? 0, -(float) $shape['sides'][ $side ]['maxH'] / 2, (float) $shape['sides'][ $side ]['maxH'] / 2 );
		$it['rot'] = (int) round( kls_clamp( $raw['items'][ $side ]['rot'] ?? 0, -180, 180 ) ); // turning, back in "מיקום" (7.12, the owner)
	}
	unset( $it );
	return array( 'variation' => $vid, 'items' => $items );
}

function kls_clamp( $v, $min, $max ) {
	$v = is_numeric( $v ) ? (float) $v : $min;
	return round( max( $min, min( $max, $v ) ), 1 );
}

/** Price of one cap: the cap itself + decoration, by quantity. */
function kls_unit_price( $design, $qty, $base ) {
	$s     = kls_settings();
	if ( kls_is_shirt( $design ) ) { // the print by quantity, and the second side +shirt_extra (the owner, 15.12.2026)
		if ( ! $design['items'] ) {
			return (float) $base;
		}
		$print = (float) $s['shirt_print'];
		if ( (int) $qty > 1 ) {
			foreach ( kls_parse_tiers( $s['shirt_tiers'] ) as $t ) {
				if ( (int) $qty >= $t['min'] ) {
					$print = $t['add']; // the last tier at or below the quantity
				}
			}
		}
		return (float) $base + $print + (float) $s['shirt_extra'] * ( count( $design['items'] ) - 1 );
	}
	$items = $design['items'];
	if ( ! $items ) {
		return (float) $base;
	}
	$qty = max( 1, (int) $qty );
	if ( 1 === $qty ) {
		// one cap: the dearest design costs its type price; every other side +extra, but another logo costs the logo price (user, 15.12.2026)
		$prices = array();
		foreach ( $items as $side => $it ) { // keyed by side
			$prices[ $side ] = (float) $s['type_price'][ $it['type'] ];
		}
		$lead = array_search( max( $prices ), $prices, true );
		$sum  = 0;
		foreach ( $items as $i => $it ) {
			$sum += $i === $lead ? $prices[ $i ] : ( 'logo' === $it['type'] ? (float) $s['type_price']['logo'] : (float) $s['extra'] );
		}
		return (float) $base + $sum;
	} else {
		$first = 0; // more caps: the dearest type at its quantity price, one side included
		foreach ( $items as $it ) {
			$tiers = kls_tiers( $it['type'] );
			$add   = null;
			foreach ( $tiers as $t ) {
				if ( $qty >= $t['min'] && $qty <= $t['max'] ) {
					$add = $t['add'];
				}
			}
			$last = end( $tiers );
			if ( null === $add && $last && $qty > $last['max'] ) {
				$add = $last['add'];
			}
			$first = max( $first, (float) $add );
		}
	}
	return (float) $base + $first + (float) $s['extra'] * ( count( $items ) - 1 );
}

/** "מוזז 1.2 ס״מ ימינה ו-0.5 ס״מ למעלה", or '' when the design is centred. */
function kls_position_text( $side_item ) {
	$dx    = (float) ( $side_item['dx'] ?? 0 );
	$dy    = (float) ( $side_item['dy'] ?? 0 );
	$parts = array();
	if ( abs( $dx ) >= 0.1 ) {
		$parts[] = abs( $dx ) . ' ס״מ ' . ( $dx > 0 ? 'ימינה' : 'שמאלה' );
	}
	if ( abs( $dy ) >= 0.1 ) {
		$parts[] = abs( $dy ) . ' ס״מ ' . ( $dy > 0 ? 'למטה' : 'למעלה' );
	}
	$rot = (int) ( $side_item['rot'] ?? 0 );
	return ( $parts ? 'מוזז מהמרכז ' . implode( ' ו-', $parts ) : 'במרכז' )
		. ( $rot ? ', מסובב ' . abs( $rot ) . '° ' . ( $rot > 0 ? 'עם כיוון השעון' : 'נגד כיוון השעון' ) : '' );
}

/**
 * One readable line per decorated side. $staff: with what production needs (the Hatch font, the thread code, the ink's hex);
 * the customer's cart, checkout, emails and account get the plain version (UX review 6.12: they saw "ב-Hatch: 1-Ariel").
 */
function kls_describe( $side_item, $staff = true ) {
	return kls_describe_design( $side_item, $staff ) . ', ' . kls_position_text( $side_item );
}

function kls_describe_design( $side_item, $staff = true ) {
	$t     = kls_colour( $side_item['thread'] ?? '' );
	$lines = function () use ( $side_item ) {
		return '"' . $side_item['text'] . '"' . ( ! empty( $side_item['text2'] ) ? ' / "' . $side_item['text2'] . '" (שתי שורות)' : '' );
	};
	$arc   = (int) ( $side_item['arc'] ?? 0 );
	$arcs  = $arc ? ', בקשת ' . ( $arc > 0 ? 'למעלה' : 'למטה' ) . ( $staff ? ' ' . abs( $arc ) . '%' : '' ) : '';
	$f     = 'text' === $side_item['type'] ? kls_find( kls_fonts(), 'id', $side_item['font'] ) : null;
	if ( ! empty( $side_item['print'] ) ) { // a shirt: printed in full colour
		if ( 'logo' === $side_item['type'] ) {
			return $staff ? 'הדפסה: הלוגו של הלקוח בצבע מלא, רוחב עד ' . $side_item['w'] . ' ס״מ (לבדוק שמתאים להדפסה)' : 'הדפסה: הלוגו שלכם בצבע מלא, רוחב עד ' . $side_item['w'] . ' ס״מ';
		}
		return 'הדפסה: ' . $lines() . $arcs . ', גופן ' . ( $f ? $f['name'] : $side_item['font'] ) . ', צבע ' . ( $t ? $t['name'] . ( $staff ? ' ' . $t['hex'] : '' ) : '' ) . ( $staff ? ', אות ' . $side_item['h'] . ' ס״מ' : '' ) . ', רוחב ' . $side_item['w'] . ' ס״מ';
	}
	switch ( $side_item['type'] ) {
		case 'gallery':
			$g = kls_gallery()[ $side_item['id'] ] ?? null;
			return 'ספר הרקמות: ' . ( $g ? kls_design_name( $g ) : $side_item['id'] ) . ( $t ? ', חוט ' . $t['name'] . ( $staff ? ' ' . $t['code'] : '' ) : ', בצבעים שלו' ) . ', רוחב ' . $side_item['w'] . ' ס״מ';
		case 'text':
			return 'טקסט: ' . $lines() . $arcs . ', גופן ' . ( $f ? $f['name'] . ( $staff ? ' (ב-Hatch: ' . $f['hatch'] . ')' : '' ) : $side_item['font'] ) . ', חוט ' . ( $t ? $t['name'] . ( $staff ? ' ' . $t['code'] : '' ) : '' ) . ', אות ' . $side_item['h'] . ' ס״מ';
		case 'logo':
			return $staff ? 'הלוגו של הלקוח, רוחב עד ' . $side_item['w'] . ' ס״מ (לבדוק שמתאים לרקמה)' : 'הלוגו שלכם, רוחב עד ' . $side_item['w'] . ' ס״מ';
	}
	return '';
}


/**
 * The shirt in the same tool (3.12.2026, the owner approved mockups/studio-shirt/v2: "כן, לבנות").
 * Product "חולצה בעיצוב אישי" (slug custom-shirt): 6 colours × S–3XL, each a variation.
 * Front and back only; a text or a logo, printed in full colour (no embroidery book); the print costs the same on one side
 * or both until 15.12.2026; since then shirt_print (one shirt), shirt_tiers (more) and shirt_extra (the second side).
 */

/** The print area of the shirt, in cm (A3). Same keys as the cap model's sides. */
function kls_shirt_area() {
	return array(
		'front' => array( 'maxW' => 30, 'maxH' => 40 ),
		'back'  => array( 'maxW' => 30, 'maxH' => 40 ),
	);
}

/** The print's colours: the thread names with a P before the code, and gold. The kiosk keeps the same list. */
function kls_inks() {
	$out = array();
	foreach ( kls_threads() as $t ) {
		$out[] = array( 'code' => 'P' . $t['code'], 'name' => $t['name'], 'hex' => $t['hex'] );
	}
	$out[] = array( 'code' => 'PGLD', 'name' => 'זהב', 'hex' => '#AE8E42' );
	return $out;
}

/** A thread or an ink, by its code. */
function kls_colour( $code ) {
	return kls_find( kls_threads(), 'code', $code ) ?: kls_find( kls_inks(), 'code', $code );
}

/**
 * The garments (15.12.2026, the owner: "אתה יכול להוסיף את הפוטרים והכל"): the shirt, the sweatshirt and the long sleeve,
 * each a variable product with pa_shirt-color × pa_hat-size, printed the same way (A3, front and back, one price for the print).
 * 'word' / 'plural' / 'per': for the messages; 'dir': the plugin's photos when the media library has none.
 */
function kls_garments() {
	return apply_filters( 'kls_garments', array(
		'shirt' => array( 'slug' => 'custom-shirt', 'name' => 'חולצה', 'the' => 'החולצה', 'plural' => 'חולצות', 'per' => 'לחולצה', 'dir' => 'shirts', 'media' => 'kl-shirt' ),
		'sweat' => array( 'slug' => 'custom-sweatshirt', 'name' => 'פוטר', 'the' => 'הפוטר', 'plural' => 'פוטרים', 'per' => 'לפוטר', 'dir' => 'sweats', 'media' => 'kl-sweat' ),
		'ls'    => array( 'slug' => 'custom-long-sleeve', 'name' => 'שרוול ארוך', 'the' => 'החולצה', 'plural' => 'חולצות', 'per' => 'לחולצה', 'dir' => 'longsleeves', 'media' => 'kl-ls' ),
	) );
}

/** The design's garment key ('shirt', 'sweat', 'ls'), or '' for a cap. */
function kls_garment( $design ) {
	$g = is_array( $design ) ? (string) ( $design['product'] ?? '' ) : '';
	return isset( kls_garments()[ $g ] ) ? $g : '';
}

function kls_is_shirt( $design ) { // any garment
	return '' !== kls_garment( $design );
}

/** A word about the designed product: 'plural' ("כובעים" / "פוטרים"), 'per' ("לכובע" / "לפוטר"), 'the' ("הכובע" / "הפוטר"). */
function kls_word( $design, $key ) {
	$g = kls_garment( $design );
	if ( $g ) {
		return kls_garments()[ $g ][ $key ];
	}
	$cap = array( 'plural' => 'כובעים', 'per' => 'לכובע', 'the' => 'הכובע', 'name' => 'כובע' );
	return $cap[ $key ];
}

/** A side's name: on a shirt the back is "גב". */
function kls_side_label( $side, $design = null ) {
	if ( 'back' === $side && kls_is_shirt( $design ) ) {
		return 'גב';
	}
	$l = kls_sides();
	return $l[ $side ] ?? $side;
}

function kls_shirt_product( $g = 'shirt' ) {
	static $cache = array();
	if ( ! array_key_exists( $g, $cache ) ) {
		$gs = kls_garments();
		$id = (int) apply_filters( 'kls_shirt_product_id', 0, $g );
		if ( ! $id && isset( $gs[ $g ] ) ) {
			$post = get_page_by_path( $gs[ $g ]['slug'], OBJECT, 'product' );
			$id   = $post ? $post->ID : 0;
		}
		$p = $id ? wc_get_product( $id ) : false;
		if ( $p && ( ! $p->is_type( 'variable' ) || 'publish' !== $p->get_status() ) ) {
			$p = false;
		}
		$cache[ $g ] = $p;
	}
	return $cache[ $g ];
}

/** [ variation id => [ colour, colour_name, size, stock, price ] ], in the product's order. */
function kls_shirt_variants( $g = 'shirt' ) {
	static $cache = array();
	if ( isset( $cache[ $g ] ) ) {
		return $cache[ $g ];
	}
	$out = array();
	$p   = kls_shirt_product( $g );
	if ( ! $p ) {
		return $cache[ $g ] = $out;
	}
	$size_names = array( 's' => 'S', 'm' => 'M', 'l' => 'L', 'xl' => 'XL', 'xxl' => '2XL', '2xl' => '2XL', '3xl' => '3XL', 'xxxl' => '3XL' );
	foreach ( $p->get_children() as $vid ) {
		$v = wc_get_product( $vid );
		if ( ! $v || ! $v->is_purchasable() || 'publish' !== get_post_status( $vid ) ) {
			continue;
		}
		$a      = $v->get_attributes();
		$colour = (string) ( $a['pa_shirt-color'] ?? '' );
		$size   = (string) ( $a['pa_hat-size'] ?? '' );
		if ( '' === $colour || '' === $size ) {
			continue;
		}
		$term        = get_term_by( 'slug', $colour, 'pa_shirt-color' );
		$out[ $vid ] = array(
			'colour'      => $colour,
			'colour_name' => $term ? $term->name : $colour,
			'size'        => $size_names[ strtolower( $size ) ] ?? strtoupper( $size ),
			'stock'       => $v->is_in_stock(),
			'price'       => (float) $v->get_price(),
		);
	}
	return $cache[ $g ] = $out;
}

/** For the kiosk: the garment's colours, each with its photos, sizes (variation ids) and stock. */
function kls_shirt_colors( $g = 'shirt' ) {
	$hex = array( 'black' => '#171717', 'white' => '#F4F4F2', 'brown' => '#563E32', 'sage' => '#B3B19C', 'skyblue' => '#B1C4DA', 'lavender' => '#B9B6CA', 'grey' => '#8C8C8A', 'green' => '#2F5E45', 'beige' => '#D9CBB8' );
	if ( 'shirt' === $g ) { // 27.12: the new shirts, measured from their photos
		$hex = array_merge( $hex, array( 'black' => '#2B292A', 'brown' => '#4D322B', 'skyblue' => '#A7BCD9', 'lavender' => '#B7AABB', 'grey' => '#645F60', 'beige' => '#D3BAA3', 'blue' => '#41426B', 'light-green' => '#BFB28F' ) );
	}
	if ( 'sweat' === $g ) { // the sweatshirts' own shades (washed cotton)
		$hex = array_merge( $hex, array( 'black' => '#1E1E1E', 'brown' => '#5A4234' ) );
	}
	$gs  = kls_garments();
	$out = array();
	foreach ( kls_shirt_variants( $g ) as $vid => $v ) {
		$c = $v['colour'];
		if ( ! isset( $out[ $c ] ) ) {
			$img = array();
			foreach ( array( 'front', 'back' ) as $side ) { // photos in the media library: kl-shirt-black-front.jpg …, else the plugin's
				$img[ $side ] = kls_media_url( $gs[ $g ]['media'] . '-' . $c . '-' . $side ) ?: KLS_URL . 'assets/' . $gs[ $g ]['dir'] . '/' . $c . '-' . $side . '.jpg';
			}
			$out[ $c ] = array( 'slug' => $c, 'name' => $v['colour_name'], 'hex' => $hex[ $c ] ?? '#DDDDDD', 'price' => $v['price'], 'img' => $img, 'sizes' => array(), 'stock' => array(), 'prices' => array() );
		}
		$out[ $c ]['sizes'][ $v['size'] ] = $vid;
		$out[ $c ]['stock'][ $v['size'] ] = $v['stock'];
		$out[ $c ]['prices'][ $v['size'] ] = $v['price']; // 2XL/3XL may cost more
	}
	return array_values( $out );
}

/** A shirt design from the kiosk, checked. Same shape as a cap's, with 'product' => 'shirt'. */
function kls_clean_shirt( $raw ) {
	$g        = kls_garment( $raw ) ?: 'shirt';
	$variants = kls_shirt_variants( $g );
	$vid      = isset( $raw['variation'] ) ? (int) $raw['variation'] : 0;
	if ( ! isset( $variants[ $vid ] ) ) {
		return new WP_Error( 'kls', kls_garments()[ $g ]['the'] . ' שבחרתם כבר לא זמינ' . ( 'sweat' === $g ? '' : 'ה' ) . '. בחרו צבע או מידה אחרים.' );
	}
	if ( ! $variants[ $vid ]['stock'] ) {
		return new WP_Error( 'kls', 'המידה הזאת אזלה בצבע הזה. בחרו מידה אחרת.' );
	}
	$s     = kls_settings();
	$area  = kls_shirt_area();
	$items = array();
	foreach ( $area as $side => $a ) {
		if ( empty( $raw['items'][ $side ] ) || ! is_array( $raw['items'][ $side ] ) ) {
			continue;
		}
		$it   = $raw['items'][ $side ];
		$type = kls_str( $it['type'] ?? '' );
		if ( 'text' === $type ) {
			$text  = kls_clean_text( $it['text'] ?? '' );
			$text2 = kls_clean_text( $it['text2'] ?? '' );
			if ( '' === $text ) {
				$text  = $text2;
				$text2 = '';
			}
			if ( '' === $text ) {
				continue;
			}
			foreach ( array( $text, $text2 ) as $line ) {
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $line ) : strlen( $line );
				if ( $len > (int) $s['text_max'] ) {
					return new WP_Error( 'kls', sprintf( 'כל שורה עד %d תווים.', (int) $s['text_max'] ) );
				}
			}
			$all = $text . ' ' . $text2;
			$fnt = kls_find( kls_fonts(), 'id', $it['font'] ?? '' );
			$ink = (string) ( $it['thread'] ?? '' );
			if ( ! $fnt || ! kls_find( kls_inks(), 'code', $ink ) ) {
				return new WP_Error( 'kls', 'הגופן או הצבע לא תקינים.' );
			}
			if ( preg_match( '/\p{Hebrew}/u', $all ) && preg_match( '/[A-Za-z]/', $all ) ) {
				return new WP_Error( 'kls', 'אפשר להדפיס עברית או אנגלית, לא את שתיהן יחד.' );
			}
			if ( ( empty( $fnt['he'] ) && preg_match( '/\p{Hebrew}/u', $all ) ) || ( empty( $fnt['en'] ) && preg_match( '/[A-Za-z]/', $all ) ) ) {
				return new WP_Error( 'kls', sprintf( 'בגופן %s אין את האותיות האלה. בחרו גופן אחר.', $fnt['name'] ) );
			}
			$two            = '' !== $text2;
			$items[ $side ] = array(
				'type'   => 'text',
				'print'  => 1,
				'text'   => $text,
				'text2'  => $text2,
				'font'   => kls_str( $it['font'] ),
				'thread' => $ink,
				'h'      => kls_clamp( $it['h'] ?? 0, 0.5, $two ? $a['maxH'] / 2.32 : $a['maxH'] ),
				'arc'    => $two ? 0 : (int) kls_clamp( $it['arc'] ?? 0, -100, 100 ),
				'w'      => kls_clamp( $it['w'] ?? 0, 0.5, $a['maxW'] ),
			);
		} elseif ( 'logo' === $type ) {
			$token = kls_str( $it['token'] ?? '' );
			if ( ! kls_upload_path( $token ) ) {
				return new WP_Error( 'kls', 'הלוגו שהעליתם לא נמצא. העלו אותו שוב.' );
			}
			$items[ $side ] = array(
				'type'  => 'logo',
				'print' => 1,
				'token' => $token,
				'w'     => kls_clamp( $it['w'] ?? 0, 1.5, $a['maxW'] ),
			);
		} elseif ( '' !== $type ) {
			return new WP_Error( 'kls', 'על ' . kls_garments()[ $g ]['name'] . ' מדפיסים טקסט או לוגו.' );
		}
	}
	if ( ! $items ) {
		return new WP_Error( 'kls', 'עוד לא בחרתם מה להדפיס על ' . kls_garments()[ $g ]['the'] . '.' );
	}
	foreach ( $items as $side => &$it ) {
		$it['dx'] = kls_clamp( $raw['items'][ $side ]['dx'] ?? 0, -$area[ $side ]['maxW'] / 2, $area[ $side ]['maxW'] / 2 );
		$it['dy'] = kls_clamp( $raw['items'][ $side ]['dy'] ?? 0, -$area[ $side ]['maxH'] / 2, $area[ $side ]['maxH'] / 2 );
		$it['rot'] = (int) round( kls_clamp( $raw['items'][ $side ]['rot'] ?? 0, -180, 180 ) );
	}
	unset( $it );
	return array( 'product' => $g, 'variation' => $vid, 'items' => $items );
}

/** A value from the browser as a string; an array or object becomes '' (no "Array", no warning). */
function kls_str( $v ) {
	return is_scalar( $v ) ? (string) $v : '';
}

/**
 * A line of text to embroider or print, kept as the customer typed it: "I <3 TLV" stays whole
 * (sanitize_text_field cut everything after "<"). Control characters and extra spaces go; every output escapes it.
 */
function kls_clean_text( $v ) {
	$v = wp_check_invalid_utf8( wp_unslash( kls_str( $v ) ) );
	$v = preg_replace( '/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $v );
	return trim( preg_replace( '/\s+/u', ' ', (string) $v ) );
}
