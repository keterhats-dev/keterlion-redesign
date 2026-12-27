<?php
/**
 * KL: custom design rule (27.12.2026, user: "אין החזרות אחרי שהכובע נרקם ובוצע").
 * Shows the rule in the cart and at checkout, only when the cart has a custom design item. Not live yet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

function kl_cnr_in_cart() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		foreach ( array_keys( $item ) as $k ) {
			if ( 0 === strpos( $k, 'kls' ) || false !== stripos( $k, 'zakeke' ) ) {
				return true;
			}
		}
		if ( has_term( 740, 'product_cat', $item['product_id'] ) ) { // כתרליון בהתאמה אישית
			return true;
		}
	}
	return false;
}

function kl_cnr_notice() {
	if ( ! kl_cnr_in_cart() ) {
		return;
	}
	$page = get_permalink( 6988 ); // החזרות / ביטולים
	echo '<div class="kl-cnr" style="border:1px solid #DDD3BD;padding:10px 12px;margin:0 0 14px;font-family:Heebo,sans-serif;font-size:14px;line-height:1.5;color:#171717"><b>עיצוב אישי: אין החזרות.</b> המוצר נעשה במיוחד בשבילך, ולכן אחרי שהוא נרקם או הודפס אי אפשר להחזיר, להחליף או לבטל. הגיע פגום או שונה ממה שהזמנת? נטפל בזה. <a href="' . esc_url( $page ) . '" target="_blank" style="color:inherit;text-decoration:underline">מדיניות ההחזרות</a></div>'; // phpcs:ignore
}
add_action( 'woocommerce_before_cart_totals', 'kl_cnr_notice', 5 );
add_action( 'woocommerce_review_order_before_submit', 'kl_cnr_notice', 5 );
