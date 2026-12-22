<?php
/**
 * KL: כותרות נקיות ו-H1 אחד (SEO שלב ד׳, 22.12.2026)
 *
 * 1. Rank Math builds default titles as "%title% %sep% %sitename%", and the WP
 *    site name is "כתרליון, KETERLION" with "," as separator, so pages without a
 *    manual title end with " , כתרליון, KETERLION". Replace that tail with
 *    " | כתרליון" in the <title>, og:title and twitter:title.
 * 2. /studio/ (page 26021) printed two H1s: the theme's page title (hidden with
 *    CSS) and the studio tool's own H1. Turn the theme title off there.
 */

function kl_seo_clean_title( $title ) {
	if ( ! is_string( $title ) ) {
		return $title;
	}
	return preg_replace( '/\s*,\s*כתרליון,\s*KETERLION\s*$/u', ' | כתרליון', $title );
}
add_filter( 'rank_math/frontend/title', 'kl_seo_clean_title', 99 );
add_filter( 'rank_math/opengraph/facebook/og_title', 'kl_seo_clean_title', 99 );
add_filter( 'rank_math/opengraph/twitter/twitter_title', 'kl_seo_clean_title', 99 );

add_filter( 'hello_elementor_page_title', function ( $show ) {
	if ( is_page( 26021 ) ) {
		return false;
	}
	return $show;
}, 99 );
