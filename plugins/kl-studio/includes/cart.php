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
	return '<img src="' . esc_url( $url ) . '" alt="' . ( kls_is_shirt( $line['kls']['design'] ?? null ) ? 'החולצה שעיצבתם' : 'הכובע שעיצבתם' ) . '" width="300" height="200" style="object-fit:contain;background:#fff">';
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
	return kls_is_shirt( $design ) ? 'חולצות' : 'כובעים';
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
	}
	if ( ! $any ) {
		return;
	}
	echo '<div class="kls-promise" style="border:1px solid #DDD3BD;border-radius:4px;padding:10px 12px;margin:0 0 16px;font-size:14px;line-height:1.5">'
		. '<div>✓ ' . esc_html( $shirt ? 'עיצוב אישי: שולחים לכם סקיצה ב-WhatsApp לאישור, ומתחילים רק אחרי שתאשרו' : 'עיצוב אישי: שולחים לכם סקיצה ב-WhatsApp לאישור, ורוקמים רק אחרי שתאשרו' ) . '</div>'
		. '<div>✓ ' . esc_html( kls_settings()['delivery'] ) . '</div></div>';
}
add_action( 'woocommerce_review_order_before_payment', 'kls_checkout_promise' );
add_action( 'woocommerce_before_cart_totals', 'kls_checkout_promise' );
