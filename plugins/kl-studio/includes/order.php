<?php
/**
 * Order: when the order is created, every designed cap gets a folder with what the embroidery needs
 * (an SVG per side at real size, the customer's logo, the previews), and the order line keeps the design.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_checkout_create_order_line_item', function ( $item, $cart_key, $values ) {
	if ( empty( $values['kls']['design'] ) ) {
		return;
	}
	$design = $values['kls']['design'];
	$labels = kls_sides();
	foreach ( $design['items'] as $side => $it ) {
		$item->add_meta_data( kls_side_label( $side, $design ), esc_html( kls_describe( $it, false ) ) ); // escaped: WooCommerce shows meta through wp_kses, which cut "<3"
	}
	$files = kls_build_order_files( $design, $values['kls']['previews'] ?? array(), $values['kls']['key'], $values['kls']['designs'] ?? array() );
	$item->add_meta_data( '_kls_design', wp_json_encode( $design, JSON_UNESCAPED_UNICODE ) );
	$item->add_meta_data( '_kls_files', wp_json_encode( $files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
}, 10, 3 );

/** Copies logos and previews out of the temporary folders and writes the production SVGs. Returns [ side => [svg, preview, logo] urls ]. */
function kls_build_order_files( $design, $previews, $key, $designs = array() ) {
	$b   = kls_storage_dirs();
	$key = preg_replace( '/[^a-f0-9]/', '', (string) $key ) ?: kls_token();
	$dir = $b['dir'] . '/orders/' . gmdate( 'Y-m' ) . '-' . $key;
	wp_mkdir_p( $dir );
	$out   = array();
	$model = kls_cap_model();
	$v     = null;
	foreach ( $model['variants'] as $row ) {
		if ( (int) $row['id'] === (int) $design['variation'] ) {
			$v = $row;
		}
	}
	$shape = kls_is_shirt( $design ) ? array( 'sides' => kls_shirt_area() ) : $model['shapes'][ $v ? $v['shape'] : 'dad' ];
	foreach ( $design['items'] as $side => $it ) {
		$row = array();
		if ( 'logo' === $it['type'] ) {
			$src = kls_upload_path( $it['token'] );
			if ( $src ) {
				$dst = $dir . '/' . $side . '-logo.' . pathinfo( $src, PATHINFO_EXTENSION );
				copy( $src, $dst );
				$row['logo'] = kls_path_to_url( $dst );
				$it['file']  = $dst;
			}
		}
		if ( ! empty( $previews[ $side ] ) ) {
			$src = str_replace( $b['url'], $b['dir'], $previews[ $side ] );
			if ( file_exists( $src ) ) {
				$dst = $dir . '/' . $side . '-preview.' . ( preg_match( '/\.jpe?g$/i', $src ) ? 'jpg' : 'png' );
				copy( $src, $dst );
				$row['preview'] = kls_path_to_url( $dst );
			}
		}
		if ( ! empty( $designs[ $side ] ) ) { // 20.12: the design alone, transparent PNG
			$src = str_replace( $b['url'], $b['dir'], $designs[ $side ] );
			if ( file_exists( $src ) && copy( $src, $dir . '/' . $side . '-design.png' ) ) {
				$row['design'] = kls_path_to_url( $dir . '/' . $side . '-design.png' );
			}
		}
		$svg = kls_production_svg( $side, $it, $shape['sides'][ $side ] );
		if ( $svg ) {
			file_put_contents( $dir . '/' . $side . '.svg', $svg ); // phpcs:ignore
			$row['svg'] = kls_path_to_url( $dir . '/' . $side . '.svg' );
			$place      = kls_placement_svg( $side, $it, $shape['sides'][ $side ], $svg );
			if ( $place ) {
				file_put_contents( $dir . '/' . $side . '-placement.svg', $place ); // phpcs:ignore
				$row['placement'] = kls_path_to_url( $dir . '/' . $side . '-placement.svg' );
			}
		}
		$out[ $side ] = $row;
	}
	return $out;
}

/** One side at real size (mm). Text stays text: the digitiser sets it in the matching embroidery font. */
function kls_production_svg( $side, $it, $area ) {
	$maxW = (float) $area['maxW'] * 10;
	$maxH = (float) $area['maxH'] * 10;
	$t    = kls_colour( $it['thread'] ?? '' );
	$col  = $t ? $t['hex'] : '#000000';
	$head = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<!-- KETERLION · ' . str_replace( '--', '- -', esc_html( kls_side_label( $side, empty( $it['print'] ) ? null : array( 'product' => 'shirt' ) ) . ( empty( $it['print'] ) ? ' · רקמה' : ' · הדפסה' ) . ' · ' . kls_describe( $it ) ) ) . ' -->' . "\n";
	if ( 'gallery' === $it['type'] ) {
		$g = kls_gallery()[ $it['id'] ] ?? null;
		if ( ! $g || ! preg_match( '/viewBox="([^"]+)"/', $g['s'], $m ) ) {
			return '';
		}
		$vb = array_map( 'floatval', preg_split( '/[\s,]+/', trim( $m[1] ) ) );
		$w  = min( (float) $it['w'] * 10, $maxW );
		$h  = $w * $vb[3] / $vb[2];
		if ( $h > $maxH ) {
			$h = $maxH;
			$w = $h * $vb[2] / $vb[3];
		}
		$inner = str_replace( 'currentColor', $col, $g['s'] );
		$inner = preg_replace( '/<svg\b/', '<svg x="0" y="0" width="' . round( $w, 2 ) . '" height="' . round( $h, 2 ) . '"', $inner, 1 );
		return $head . '<svg xmlns="http://www.w3.org/2000/svg" width="' . round( $w, 2 ) . 'mm" height="' . round( $h, 2 ) . 'mm" viewBox="0 0 ' . round( $w, 2 ) . ' ' . round( $h, 2 ) . '">' . $inner . '</svg>';
	}
	if ( 'text' === $it['type'] ) {
		$f    = kls_find( kls_fonts(), 'id', $it['font'] );
		$fs   = (float) $it['h'] * 10 / 0.72;
		$lh   = (float) $it['h'] * 10;
		$two  = ! empty( $it['text2'] );
		$arc  = $two ? 0 : (int) ( $it['arc'] ?? 0 );
		$tw   = ! empty( $it['w'] ) ? min( (float) $it['w'] * 10, $maxW ) : $maxW; // the text's width as the customer sized it
		$sag  = abs( $arc ) / 100 * $tw * 0.32;
		$h    = $two ? max( $lh * 2.32 + $lh * 0.6, 10 ) : max( $fs * 1.3 + $sag, 10 );
		$W    = $maxW;
		// right to left only for Hebrew (3.12: in English a full stop at the end came out at the start)
		$attr = ' text-anchor="middle" direction="' . ( preg_match( '/\p{Hebrew}/u', $it['text'] . ( $it['text2'] ?? '' ) ) ? 'rtl' : 'ltr' ) . '" font-family="' . esc_attr( $f ? "'" . $f['hatch'] . "'," . $f['css'] : 'Arial' ) . '" font-weight="' . ( $f ? (int) $f['w'] : 900 ) . '" font-size="' . round( $fs, 2 ) . '" fill="' . esc_attr( $col ) . '"';
		$body = '';
		if ( $two ) { // two lines, the second under the first (kiosk: gap of 0.32 of a line)
			$y1    = $h / 2 - ( $lh * 1.32 ) / 2;
			$body .= '<text x="' . ( $W / 2 ) . '" y="' . round( $y1, 2 ) . '" dominant-baseline="central"' . $attr . '>' . esc_html( $it['text'] ) . '</text>';
			$body .= '<text x="' . ( $W / 2 ) . '" y="' . round( $y1 + $lh * 1.32, 2 ) . '" dominant-baseline="central"' . $attr . '>' . esc_html( $it['text2'] ) . '</text>';
		} elseif ( $arc ) { // one line on an arc: a curve through the middle of the letters, up or down by the sag
			$x0    = ( $W - $tw ) / 2;
			$x1    = $x0 + $tw;
			$ym    = $h / 2 + ( $arc > 0 ? $sag / 2 : -$sag / 2 );
			$yc    = $ym + ( $arc > 0 ? -2 * $sag : 2 * $sag );
			$body .= '<defs><path id="kls-arc" d="M' . round( $x0, 2 ) . ',' . round( $ym, 2 ) . ' Q' . round( $W / 2, 2 ) . ',' . round( $yc, 2 ) . ' ' . round( $x1, 2 ) . ',' . round( $ym, 2 ) . '"/></defs>';
			$body .= '<text dominant-baseline="central"' . preg_replace( '/ direction="(rtl|ltr)"/', '', $attr ) . '><textPath href="#kls-arc" startOffset="50%">' . esc_html( $it['text'] ) . '</textPath></text>';
		} else {
			$body .= '<text x="' . ( $W / 2 ) . '" y="' . round( $h / 2, 2 ) . '" dominant-baseline="central"' . $attr . '>' . esc_html( $it['text'] ) . '</text>';
		}
		return $head . '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . 'mm" height="' . round( $h, 2 ) . 'mm" viewBox="0 0 ' . $W . ' ' . round( $h, 2 ) . '">' . $body . '</svg>';
	}
	if ( 'logo' === $it['type'] && ! empty( $it['file'] ) && file_exists( $it['file'] ) ) {
		$info = getimagesize( $it['file'] );
		$ar   = $info ? $info[0] / max( 1, $info[1] ) : 1;
		$w    = min( (float) $it['w'] * 10, $maxW );
		$h    = $w / $ar;
		if ( $h > $maxH ) {
			$h = $maxH;
			$w = $h * $ar;
		}
		$mime = $info ? $info['mime'] : 'image/png';
		$data = base64_encode( file_get_contents( $it['file'] ) ); // phpcs:ignore
		return $head . '<svg xmlns="http://www.w3.org/2000/svg" width="' . round( $w, 2 ) . 'mm" height="' . round( $h, 2 ) . 'mm" viewBox="0 0 ' . round( $w, 2 ) . ' ' . round( $h, 2 ) . '"><image href="data:' . $mime . ';base64,' . $data . '" x="0" y="0" width="' . round( $w, 2 ) . '" height="' . round( $h, 2 ) . '" preserveAspectRatio="xMidYMid meet"/></svg>';
	}
	return '';
}

/** The whole embroidery area at real size (mm), dashed, with the design where the customer put it. */
function kls_placement_svg( $side, $it, $area, $design_svg ) {
	$W = (float) $area['maxW'] * 10;
	$H = (float) $area['maxH'] * 10;
	if ( ! preg_match( '/<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg" width="([\d.]+)mm" height="([\d.]+)mm"/', $design_svg, $m ) ) {
		return '';
	}
	$w     = (float) $m[1];
	$h     = (float) $m[2];
	$x     = $W / 2 + (float) ( $it['dx'] ?? 0 ) * 10 - $w / 2;
	$y     = $H / 2 + (float) ( $it['dy'] ?? 0 ) * 10 - $h / 2;
	$inner = preg_replace( '/^.*?(<svg xmlns)/s', '$1', $design_svg );
	$inner = preg_replace( '/width="[\d.]+mm" height="[\d.]+mm"/', 'x="' . round( $x, 2 ) . '" y="' . round( $y, 2 ) . '" width="' . $w . '" height="' . $h . '"', $inner, 1 );
	return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<!-- KETERLION · ' . str_replace( '--', '- -', esc_html( kls_side_label( $side, empty( $it['print'] ) ? null : array( 'product' => 'shirt' ) ) . ( empty( $it['print'] ) ? ' · אזור הרקמה ' : ' · אזור ההדפס ' ) . $area['maxW'] . '×' . $area['maxH'] . ' ס״מ · ' . kls_position_text( $it ) ) ) . ' -->' . "\n"
		. '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . 'mm" height="' . $H . 'mm" viewBox="0 0 ' . $W . ' ' . $H . '">'
		. '<rect x="0.25" y="0.25" width="' . ( $W - 0.5 ) . '" height="' . ( $H - 0.5 ) . '" fill="none" stroke="#999" stroke-width="0.5" stroke-dasharray="2 2"/>'
		. '<path d="M' . ( $W / 2 ) . ',0 V' . $H . ' M0,' . ( $H / 2 ) . ' H' . $W . '" stroke="#ccc" stroke-width="0.3"/>'
		. ( empty( $it['rot'] ) ? $inner : '<g transform="rotate(' . (int) $it['rot'] . ' ' . round( $x + $w / 2, 2 ) . ' ' . round( $y + $h / 2, 2 ) . ')">' . $inner . '</g>' ) . '</svg>'; // turned as on the cap (7.12)
}

/** In the admin order screen: previews and files under each designed cap. */
add_action( 'woocommerce_after_order_itemmeta', function ( $item_id, $item ) {
	$files = json_decode( (string) $item->get_meta( '_kls_files' ), true );
	if ( ! $files ) {
		return;
	}
	$labels = kls_sides();
	echo '<div class="kls-admin-files" style="display:flex;gap:12px;flex-wrap:wrap;margin-top:8px">';
	foreach ( $files as $side => $f ) {
		echo '<div style="border:1px solid #ddd;padding:6px;width:180px;text-align:center;background:#fff">';
		echo '<strong>' . esc_html( kls_side_label( $side, json_decode( (string) $item->get_meta( '_kls_design' ), true ) ) ) . '</strong><br>';
		$dz = json_decode( (string) $item->get_meta( '_kls_design' ), true ); // for production: the Hatch font and the thread code (the customer sees the plain line)
		if ( ! empty( $dz['items'][ $side ] ) ) {
			echo '<small style="display:block;text-align:start;margin:4px 0">' . esc_html( kls_describe( $dz['items'][ $side ] ) ) . '</small>';
		}
		if ( ! empty( $f['preview'] ) ) {
			echo '<a href="' . esc_url( $f['preview'] ) . '" target="_blank"><img src="' . esc_url( $f['preview'] ) . '" style="width:100%;height:auto" alt=""></a><br>';
		}
		if ( ! empty( $f['svg'] ) ) {
			echo '<a href="' . esc_url( $f['svg'] ) . '" download>קובץ להפקה (SVG)</a><br>';
		}
		if ( ! empty( $f['placement'] ) ) {
			echo '<a href="' . esc_url( $f['placement'] ) . '" download>מיקום באזור (SVG)</a><br>';
		}
		if ( ! empty( $f['design'] ) ) {
			echo '<a href="' . esc_url( $f['design'] ) . '" download>העיצוב לבד (PNG שקוף)</a><br>';
		}
		if ( ! empty( $f['logo'] ) ) {
			echo '<a href="' . esc_url( $f['logo'] ) . '" download>הלוגו המקורי</a>';
		}
		echo '</div>';
	}
	echo '</div>';
}, 10, 2 );

/** In the customer's emails and account: the designed cap's front preview instead of the blank cap. */
add_filter( 'woocommerce_order_item_thumbnail', function ( $img, $item ) {
	$files = json_decode( (string) $item->get_meta( '_kls_files' ), true );
	if ( ! $files ) {
		return $img;
	}
	$f = $files['front'] ?? reset( $files );
	return empty( $f['preview'] ) ? $img : '<img src="' . esc_url( $f['preview'] ) . '" width="120" alt="">';
}, 10, 2 );

/**
 * The settings' "מייל להתראות" (test 6.12: it was saved and never used). Once an order with a designed product is
 * paid or on hold, one mail with every designed line, what goes on each side and the links to its production files.
 */
function kls_notify_order( $order_id ) {
	$to    = sanitize_email( kls_settings()['notify_email'] );
	$order = wc_get_order( $order_id );
	if ( ! $to || ! $order || $order->get_meta( '_kls_notified' ) ) {
		return;
	}
	$names = array( 'svg' => 'קובץ הפקה', 'placement' => 'מיקום על המוצר', 'preview' => 'תמונה', 'logo' => 'הלוגו', 'design' => 'העיצוב לבד (PNG שקוף)' );
	$body  = '';
	$att   = array(); // 20.12, the owner: every order mail comes with PNG files (the product with the design, the logo, the design alone)
	$base  = kls_base_dir();
	foreach ( $order->get_items() as $item ) {
		$design = json_decode( (string) $item->get_meta( '_kls_design' ), true );
		if ( ! $design ) {
			continue;
		}
		$files = (array) json_decode( (string) $item->get_meta( '_kls_files' ), true );
		$body .= '<h3 style="margin:18px 0 6px">' . esc_html( $item->get_name() ) . ' × ' . (int) $item->get_quantity() . '</h3><ul style="margin:0;padding-inline-start:18px">';
		foreach ( (array) $design['items'] as $side => $it ) {
			$links = array();
			foreach ( (array) ( $files[ $side ] ?? array() ) as $k => $url ) {
				$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $names[ $k ] ?? $k ) . '</a>';
				if ( in_array( $k, array( 'preview', 'logo', 'design' ), true ) ) {
					$f = kls_mail_png( str_replace( $base['url'], $base['dir'], $url ) );
					if ( $f ) {
						$att[] = $f;
					}
				}
			}
			$body .= '<li><b>' . esc_html( kls_side_label( $side, $design ) ) . ':</b> ' . esc_html( kls_describe( $it ) ) . ( $links ? '<br>' . implode( ' · ', $links ) : '' ) . '</li>';
		}
		$body .= '</ul>';
	}
	if ( ! $body ) {
		return;
	}
	$order->update_meta_data( '_kls_notified', time() );
	$order->save();
	$link = admin_url( 'post.php?post=' . (int) $order_id . '&action=edit' );
	$html = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:15px;color:#171717">'
		. '<p>הזמנה חדשה עם עיצוב אישי: <a href="' . esc_url( $order->get_edit_order_url() ?: $link ) . '">#' . esc_html( $order->get_order_number() ) . '</a>, ' . esc_html( $order->get_formatted_billing_full_name() ) . '.</p>'
		. $body . '<p style="color:#6B6B69">סקיצה ללקוח רק אם יש בעיה בעיצוב, למשל לוגו שלא מתאים לרקמה (הלקוח לא מחכה לסקיצה).</p></div>';
	wp_mail( $to, 'עיצוב אישי: הזמנה #' . $order->get_order_number(), $html, array( 'Content-Type: text/html; charset=UTF-8' ), $att );
}

/** A file of the order folder as a PNG for the mail: a PNG as it is, a JPEG (the preview) or WEBP turned into a PNG next to it. */
function kls_mail_png( $f ) {
	if ( ! $f || false !== strpos( $f, '..' ) || ! file_exists( $f ) ) {
		return '';
	}
	$ext = strtolower( pathinfo( $f, PATHINFO_EXTENSION ) );
	if ( 'png' === $ext ) {
		return $f;
	}
	$png = preg_replace( '/\.[a-z]+$/i', '.png', $f );
	if ( file_exists( $png ) ) {
		return $png;
	}
	$im = null;
	if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) && function_exists( 'imagecreatefromjpeg' ) ) {
		$im = @imagecreatefromjpeg( $f ); // phpcs:ignore
	} elseif ( 'webp' === $ext && function_exists( 'imagecreatefromwebp' ) ) {
		$im = @imagecreatefromwebp( $f ); // phpcs:ignore
	}
	if ( ! $im ) {
		return $f; // can't turn it: the file as it is is better than none
	}
	$ok = imagepng( $im, $png );
	imagedestroy( $im );
	return $ok ? $png : $f;
}
add_action( 'woocommerce_order_status_processing', 'kls_notify_order' );
add_action( 'woocommerce_order_status_on-hold', 'kls_notify_order' );

/** The design JSON and the file list are for the code, not for people: hidden on the admin order screen (the box below the line shows them properly). Full test order 6.12 */
add_filter( 'woocommerce_hidden_order_itemmeta', function ( $keys ) {
	return array_merge( (array) $keys, array( '_kls_design', '_kls_files' ) );
} );

/** On KL Studio lines: a variation value like "שחור 1" shows as "שחור", and a label saved as "מידה:" doesn't show "מידה::". Thank-you page, emails, my account and admin */
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function ( $meta, $item ) {
	if ( ! is_callable( array( $item, 'get_meta' ) ) || ! $item->get_meta( '_kls_design' ) ) {
		return $meta;
	}
	$p     = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
	$attrs = $p ? array_map( 'strval', array_keys( (array) $p->get_attributes() ) ) : array();
	foreach ( $meta as $m ) {
		$m->display_key = preg_replace( '/[:\s]+$/u', '', (string) $m->display_key );
		if ( in_array( (string) $m->key, $attrs, true ) || taxonomy_exists( (string) $m->key ) ) { // only variation attributes, never the design lines (a text like "TLV 2026" stays)
			$m->display_value = preg_replace( '/(?<=\S)[\s\-]+\d+(?=\s*(<\/p>)?\s*$)/u', '', (string) $m->display_value );
		}
	}
	return $meta;
}, 10, 2 );
