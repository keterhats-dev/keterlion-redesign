<?php
/**
 * KL: SEO and AI for product pages (22.12.2026)
 * Rank Math builds the meta description and the Product schema from the short description,
 * glued with no spaces ("יותר.רקמה בחזית"), and with nothing at all when the short description is empty.
 * 1. A clean description: lines joined with ". ", the image disclaimer left out
 * 2. Products with no short description get a factual fallback (name + brand + shipping facts from the site)
 * 3. Product schema gets brand, sku and material (material only where it is a known fact)
 * A description typed by hand in Rank Math for a product is never touched.
 */

function kl_seo_lines( $p ) {
	$raw   = (string) $p->get_short_description();
	$raw   = preg_replace( '/<br\s*\/?>|<\/p>|<\/li>|<\/div>/i', "\n", $raw );
	$raw   = html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' );
	$lines = array();
	foreach ( preg_split( '/\r?\n/', $raw ) as $l ) {
		$l = trim( preg_replace( '/\s+/u', ' ', $l ) );
		if ( $l === '' ) { continue; }
		if ( mb_strpos( $l, 'התמונות הן הדמיה' ) === 0 ) { continue; } /* disclaimer: true, but not what Google should show */
		$lines[] = $l;
	}
	return $lines;
}

function kl_seo_desc( $p, $max = 0 ) {
	$lines = kl_seo_lines( $p );
	if ( $lines ) {
		$out = '';
		foreach ( $lines as $l ) {
			$out .= ( $out === '' ? '' : ( preg_match( '/[.!?:]$/u', $out ) ? ' ' : '. ' ) ) . $l;
		}
		if ( ! preg_match( '/[.!?]$/u', $out ) ) { $out .= '.'; }
	} else {
		$name = trim( preg_replace( '/\s*,\s*/u', ', ', $p->get_name() ) );
		$name = preg_replace( '/,?\s*כתרליון,?\s*KETERLION\s*$/u', '', $name );
		$out  = $name . ', מבית כתרליון (KETERLION), מותג כובעים ואופנה ישראלי מתל אביב. משלוח עד 4 ימי עסקים, חינם מעל ₪249, או איסוף עצמי מנחלת בנימין 13.';
	}
	if ( $max && mb_strlen( $out ) > $max ) {
		$cut = mb_substr( $out, 0, $max );
		$sp  = mb_strrpos( $cut, ' ' );
		$out = rtrim( mb_substr( $cut, 0, $sp ? $sp : $max ), " ,.·" ) . '…';
	}
	return $out;
}

function kl_seo_product() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) { return null; }
	$p = wc_get_product( get_queried_object_id() );
	if ( ! $p ) { return null; }
	if ( trim( (string) get_post_meta( $p->get_id(), 'rank_math_description', true ) ) !== '' ) { return null; }
	return $p;
}

foreach ( array( 'rank_math/frontend/description', 'rank_math/opengraph/facebook/og_description', 'rank_math/opengraph/twitter/twitter_description' ) as $kl_hook ) {
	add_filter( $kl_hook, function ( $d ) {
		$p = kl_seo_product();
		return $p ? kl_seo_desc( $p, 158 ) : $d;
	}, 99 );
}

/* validFrom on every Offer (single, list, or inside an AggregateOffer): the day the product was last updated */
function kl_seo_valid_from( $o, $day ) {
	if ( isset( $o['@type'] ) && $o['@type'] === 'Offer' && empty( $o['validFrom'] ) ) { $o['validFrom'] = $day; }
	foreach ( $o as $i => $v ) {
		if ( is_array( $v ) && ( is_int( $i ) || $i === 'offers' ) ) { $o[ $i ] = kl_seo_valid_from( $v, $day ); }
	}
	return $o;
}

add_filter( 'rank_math/json_ld', function ( $data ) {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) { return $data; }
	$p = wc_get_product( get_queried_object_id() );
	if ( ! $p ) { return $data; }
	$hand = trim( (string) get_post_meta( $p->get_id(), 'rank_math_description', true ) ) !== '';
	foreach ( $data as $k => $e ) {
		if ( ! is_array( $e ) || ! isset( $e['@type'] ) ) { continue; }
		$t = (array) $e['@type'];
		if ( ! in_array( 'Product', $t, true ) ) { continue; }
		if ( ! $hand ) { $data[ $k ]['description'] = kl_seo_desc( $p ); }
		$data[ $k ]['brand'] = array( '@type' => 'Brand', 'name' => 'כתרליון KETERLION' );
		if ( $p->get_sku() ) { $data[ $k ]['sku'] = $p->get_sku(); }
		/* Search Console, 23.12.2026: Rank Math prints "a > b" escaped, so join with /; offers had no validFrom */
		if ( isset( $e['category'] ) && is_string( $e['category'] ) ) {
			$data[ $k ]['category'] = str_replace( ' > ', ' / ', html_entity_decode( $e['category'], ENT_QUOTES, 'UTF-8' ) );
		}
		$mod = $p->get_date_modified();
		if ( $mod && ! empty( $e['offers'] ) && is_array( $e['offers'] ) ) {
			$data[ $k ]['offers'] = kl_seo_valid_from( $e['offers'], $mod->date( 'Y-m-d' ) );
		}
		/* material: only where it is a known fact (user, 21.12.2026: Dad Caps are 100% cotton), or the description says so */
		$text = $p->get_name() . ' ' . $p->get_short_description();
		if ( stripos( $text, 'Dad Cap' ) !== false || mb_strpos( $text, '100% כותנה' ) !== false ) {
			$data[ $k ]['material'] = '100% כותנה';
		} elseif ( preg_match( '/בייסבול|baseball|חולצ/iu', $p->get_name() ) ) {
			/* user, 22.12.2026: "גם הבייסבול זה כותנה וגם החולצות" + "100 אחוז" */
			$data[ $k ]['material'] = '100% כותנה';
		}
	}
	return $data;
}, 99 );
