<?php
/**
 * KL: no add-to-cart by bots (7.12.2026, approved: "טוב").
 * Found in Meta Events Manager: of ~1,000 AddToCart events since 1.12, ~960 came only from the server (no browser),
 * i.e. bots following the "?add-to-cart=ID" links behind the shop buttons (robots.txt already disallows them).
 *
 * 1. Shop and category buttons link to the product page. People still add with one click: the button works by AJAX
 *    (data-product_id, a POST to wc-ajax=add_to_cart), so the link itself is only followed by bots and no-JS visitors.
 * 2. A plain GET "?add-to-cart=" from outside the site (no referer from keterlion.com) adds nothing.
 *    Real adds are POSTs: product pages (KL fast add to cart), shop buttons (AJAX), Zakeke, the cart upsell.
 * Turn the snippet off to undo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

add_filter( 'woocommerce_product_add_to_cart_url', function ( $url, $product ) {
	if ( is_admin() || wp_doing_ajax() || ! $product || false === strpos( (string) $url, 'add-to-cart=' ) ) {
		return $url;
	}
	return $product->get_permalink();
}, 20, 2 );

add_filter( 'woocommerce_add_to_cart_validation', function ( $ok ) {
	if ( 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! isset( $_GET['add-to-cart'] ) ) { // phpcs:ignore
		return $ok;
	}
	$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : ''; // phpcs:ignore
	$host = $ref ? wp_parse_url( $ref, PHP_URL_HOST ) : '';
	if ( $host !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
		return false;
	}
	return $ok;
}, 1 );
