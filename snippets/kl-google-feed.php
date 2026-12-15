<?php
/**
 * KL: רשימת מוצרים ל-Google Merchant Center (15.12.2026)
 * Code Snippets, scope: global.
 * כתובת: https://keterlion.com/?kl_feed=google
 * כל עוד KL_FEED_PUBLIC = false, רק מנהל מחובר רואה אותה (תצוגה מקדימה).
 *
 * שורה לכל מוצר פשוט ולכל וריאציה (item_group_id = מספר מוצר האב).
 * לא נכנסים: מוצרים מוסתרים מהחנות, מחיר 0 או ריק, noindex ב-Rank Math, Gift Card.
 */
if ( ! defined( 'KL_FEED_PUBLIC' ) ) define( 'KL_FEED_PUBLIC', false );

add_action( 'wp_loaded', function () {
	if ( ! isset( $_GET['kl_feed'] ) || $_GET['kl_feed'] !== 'google' ) return;
	if ( ! KL_FEED_PUBLIC && ! current_user_can( 'manage_woocommerce' ) ) {
		status_header( 404 );
		exit;
	}
	if ( ! function_exists( 'wc_get_products' ) ) return;
	do_action( 'litespeed_control_set_nocache', 'kl google feed' );
	nocache_headers();
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex' );
	echo kl_feed_xml();
	exit;
}, 1 );

function kl_feed_x( $s ) {
	$s = html_entity_decode( (string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return htmlspecialchars( trim( $s ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

function kl_feed_text( $html ) {
	$t = wp_strip_all_tags( strip_shortcodes( (string) $html ) );
	$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $t ) );
}

/** כל מספרי הקטגוריות של המוצר, כולל קטגוריות אב */
function kl_feed_cat_ids( $pid ) {
	$ids = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
	if ( is_wp_error( $ids ) ) return array();
	$all = $ids;
	foreach ( $ids as $id ) $all = array_merge( $all, get_ancestors( $id, 'product_cat' ) );
	return array_unique( array_map( 'intval', $all ) );
}

function kl_feed_xml() {
	$HATS = 203; $CLOTHES = 768; $SUNGLASSES = 820;
	$items = array();

	$products = wc_get_products( array(
		'status' => 'publish',
		'limit'  => -1,
		'type'   => array( 'simple', 'variable' ),
	) );

	foreach ( $products as $p ) {
		if ( $p->get_catalog_visibility() === 'hidden' ) continue;
		if ( $p->get_post_password() ) continue;
		$robots = get_post_meta( $p->get_id(), 'rank_math_robots', true );
		if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) continue;

		$pid  = $p->get_id();
		$cats = kl_feed_cat_ids( $pid );

		// קטגוריה של גוגל ופרטי ביגוד
		$gcat = ''; $apparel = false;
		if ( in_array( $HATS, $cats, true ) )            { $gcat = '173'; $apparel = true; } // Hats
		elseif ( in_array( $CLOTHES, $cats, true ) )     { $gcat = '212'; $apparel = true; } // Shirts & Tops
		elseif ( in_array( $SUNGLASSES, $cats, true ) )  { $gcat = '178'; }                  // Sunglasses
		elseif ( mb_strpos( $p->get_name(), 'כובע' ) !== false ) { $gcat = '173'; $apparel = true; }

		// סוג מוצר באתר: הקטגוריה הכי עמוקה מתחת לסוג כובע / ביגוד, אחרת הראשונה
		$ptype = '';
		foreach ( wp_get_post_terms( $pid, 'product_cat' ) as $t ) {
			$path = array_reverse( array_map( function ( $id ) { return get_term( $id, 'product_cat' )->name; }, get_ancestors( $t->term_id, 'product_cat' ) ) );
			$path[] = $t->name;
			$s = implode( ' > ', $path );
			if ( $ptype === '' || in_array( (int) $t->parent, array( $HATS, $CLOTHES ), true ) ) $ptype = $s;
		}

		// מותג: מאפיין "מותג:" אם יש, אחרת KETERLION
		$brand = 'KETERLION';
		$bt = wp_get_post_terms( $pid, 'pa_hat-brand', array( 'fields' => 'names' ) );
		if ( ! is_wp_error( $bt ) && ! empty( $bt[0] ) ) $brand = $bt[0];
		$nm = $p->get_name();
		if ( preg_match( '/keterlion|כתרליון/iu', $brand ) ) $brand = 'KETERLION';
		if ( in_array( 209, $cats, true ) || preg_match( '/goorin|גורין/iu', $nm ) ) $brand = 'Goorin Bros';
		elseif ( preg_match( '/columbia|colombia|קולומביה/iu', $nm ) ) $brand = 'Columbia';
		elseif ( preg_match( '/moomin/iu', $nm ) ) $brand = 'Moomin';

		// תיאור: התיאור המלא, אחרת הקצר, אחרת שם + סוג
		$desc = kl_feed_text( $p->get_description() );
		if ( mb_strlen( $desc ) < 20 ) $desc = kl_feed_text( $p->get_short_description() );
		if ( mb_strlen( $desc ) < 20 ) {
			$desc = kl_feed_text( $p->get_name() ) . '. ' . ( $ptype ? str_replace( ' > ', ', ', $ptype ) . '. ' : '' ) . 'מבית כתרליון, KETERLION. משלוח עד הבית או איסוף מהחנות בנחלת בנימין 13, תל אביב.';
		}
		$desc = mb_substr( $desc, 0, 4900 );

		// תמונות
		$img  = wp_get_attachment_url( $p->get_image_id() );
		$more = array();
		foreach ( array_slice( $p->get_gallery_image_ids(), 0, 10 ) as $gid ) {
			$u = wp_get_attachment_url( $gid );
			if ( $u ) $more[] = $u;
		}

		$base = array(
			'title' => kl_feed_text( $p->get_name() ), 'desc' => $desc, 'brand' => $brand,
			'gcat' => $gcat, 'ptype' => $ptype, 'apparel' => $apparel, 'more' => $more,
		);

		if ( $p->is_type( 'variable' ) ) {
			foreach ( $p->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( ! $v || ! $v->is_purchasable() || (float) $v->get_price() <= 0 ) continue;
				if ( $v->get_status() !== 'publish' ) continue;
				$vals = array();
				foreach ( $v->get_variation_attributes() as $tax => $val ) {
					if ( $val === '' ) continue;
					$tx = str_replace( 'attribute_', '', $tax );
					$term = taxonomy_exists( $tx ) ? get_term_by( 'slug', $val, $tx ) : false;
					$vals[] = kl_feed_text( $term ? $term->name : urldecode( $val ) );
				}
				$title = $base['title'];
				foreach ( $vals as $vv ) if ( $vv !== '' && mb_stripos( $title, $vv ) === false ) $title .= ' – ' . $vv;
				$vimg = $v->get_image_id() ? wp_get_attachment_url( $v->get_image_id() ) : $img;
				$items[] = kl_feed_item( $v, $pid, $title, $vimg, $base );
			}
		} else {
			if ( (float) $p->get_price() <= 0 ) continue;
			$items[] = kl_feed_item( $p, 0, $base['title'], $img, $base );
		}
	}

	$o  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$o .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' . "\n";
	$o .= '<title>כתרליון, KETERLION</title><link>' . esc_url( home_url( '/' ) ) . '</link><description>כובעים ואופנה ישראלית</description>' . "\n";
	$o .= implode( "\n", array_filter( $items ) );
	$o .= "\n</channel></rss>";
	return $o;
}

function kl_feed_item( $prod, $group, $title, $img, $b ) {
	if ( ! $img ) return '';
	$id  = 'kl-' . $prod->get_id(); // לא מק"ט: חלק מהמק"טים כפולים או לא תקינים
	$reg = (float) $prod->get_regular_price();
	$now = (float) $prod->get_price();
	if ( $reg <= 0 ) $reg = $now;
	$st  = $prod->get_stock_status();
	$av  = $st === 'instock' ? 'in_stock' : ( $st === 'onbackorder' ? 'backorder' : 'out_of_stock' );

	$x  = '<item>';
	$x .= '<g:id>' . kl_feed_x( $id ) . '</g:id>';
	if ( $group ) $x .= '<g:item_group_id>' . (int) $group . '</g:item_group_id>';
	$x .= '<g:title>' . kl_feed_x( mb_substr( $title, 0, 150 ) ) . '</g:title>';
	$x .= '<g:description>' . kl_feed_x( $b['desc'] ) . '</g:description>';
	$x .= '<g:link>' . kl_feed_x( $prod->get_permalink() ) . '</g:link>';
	$x .= '<g:image_link>' . kl_feed_x( $img ) . '</g:image_link>';
	foreach ( $b['more'] as $m ) if ( $m !== $img ) $x .= '<g:additional_image_link>' . kl_feed_x( $m ) . '</g:additional_image_link>';
	$x .= '<g:availability>' . $av . '</g:availability>';
	$x .= '<g:price>' . number_format( $reg, 2, '.', '' ) . ' ILS</g:price>';
	if ( $now > 0 && $now < $reg ) $x .= '<g:sale_price>' . number_format( $now, 2, '.', '' ) . ' ILS</g:sale_price>';
	$x .= '<g:brand>' . kl_feed_x( $b['brand'] ) . '</g:brand>';
	$x .= '<g:condition>new</g:condition>';
	$x .= '<g:identifier_exists>no</g:identifier_exists>';
	if ( $b['gcat'] ) $x .= '<g:google_product_category>' . $b['gcat'] . '</g:google_product_category>';
	if ( $b['ptype'] ) $x .= '<g:product_type>' . kl_feed_x( $b['ptype'] ) . '</g:product_type>';
	if ( $b['apparel'] ) $x .= '<g:gender>unisex</g:gender><g:age_group>adult</g:age_group>';
	$x .= '</item>';
	return $x;
}
