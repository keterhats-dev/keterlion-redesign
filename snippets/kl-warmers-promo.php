<?php
/**
 * KL: מבצע חימומים – קונים פוטר או חולצה ארוכה מהקולקציה, מקבלים כובע צמר מתנה. כובע אחד בהזמנה, עד 31.12.2026 23:59 (שעון ישראל).
 * Approved 15.12.2026 ("כן, לבנות"). Code Snippets, "Run everywhere". Ends by itself (PHP checks the date; the browser
 * checks it too, so pages left in the LiteSpeed cache stop showing the texts). The snippet can be deleted after 1.1.2027.
 *
 * Cart: when a qualifying product is in the cart, one beanie (default black) is added at ₪0 with the flag kl_warm_gift.
 * The customer picks the colour with swatches under the gift line. No qualifying product → the gift leaves the cart.
 * If the customer removes the gift themselves, it is not added again in that session.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! function_exists( 'kl_warm_on' ) ) {
	function kl_warm_on() {
		$end = new DateTime( '2026-12-31 23:59:59', new DateTimeZone( 'Asia/Jerusalem' ) );
		return time() <= $end->getTimestamp();
	}
	function kl_warm_qualifying() {
		return array( 25644, 25630, 25616, 25602, 25674, 25666, 25658 ); // 4 פוטרים + 3 חולצות ארוכות (קולקציה)
	}
	function kl_warm_colors() {
		return array( 25684 => '#171717', 25685 => '#8a8a88', 25686 => '#6d1f2b', 25687 => '#a77b4f', 25688 => '#5b5e3a' );
	}
	define( 'KL_WARM_BEANIE', 25682 );
}

if ( ! kl_warm_on() ) {
	return;
}

/* ---------- cart sync ---------- */
function kl_warm_sync() {
	static $busy = false;
	if ( $busy || ! function_exists( 'WC' ) || ! WC()->cart || is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	$busy = true;
	$cart = WC()->cart;
	$has  = false;
	$gift = array();
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( ! empty( $item['kl_warm_gift'] ) ) {
			$gift[] = $key;
		} elseif ( in_array( (int) $item['product_id'], kl_warm_qualifying(), true ) ) {
			$has = true;
		}
	}
	$declined = WC()->session ? WC()->session->get( 'kl_warm_declined' ) : false;
	if ( ! $has ) {
		foreach ( $gift as $k ) {
			$cart->remove_cart_item( $k );
		}
		if ( WC()->session ) {
			WC()->session->set( 'kl_warm_declined', false );
		}
	} elseif ( ! $gift && ! $declined ) {
		kl_warm_add( 25684 );
	} elseif ( count( $gift ) > 1 ) {
		foreach ( array_slice( $gift, 1 ) as $k ) {
			$cart->remove_cart_item( $k );
		}
	}
	$busy = false;
}

function kl_warm_add( $variation_id ) {
	$v = wc_get_product( $variation_id );
	if ( ! $v || ! $v->is_in_stock() ) {
		foreach ( array_keys( kl_warm_colors() ) as $id ) { // the chosen colour is out of stock → first one in stock
			$v = wc_get_product( $id );
			if ( $v && $v->is_in_stock() ) {
				break;
			}
			$v = null;
		}
	}
	if ( $v ) {
		WC()->cart->add_to_cart( KL_WARM_BEANIE, 1, $v->get_id(), $v->get_variation_attributes(), array( 'kl_warm_gift' => 1 ) );
	}
}

add_action( 'woocommerce_add_to_cart', function () {
	if ( WC()->session ) {
		WC()->session->set( 'kl_warm_declined', false );
	}
	kl_warm_sync();
}, 20 );
add_action( 'woocommerce_cart_item_removed', function ( $key, $cart ) {
	$r = $cart->removed_cart_contents[ $key ] ?? array();
	if ( ! empty( $r['kl_warm_gift'] ) ) {
		foreach ( $cart->get_cart() as $item ) {
			if ( in_array( (int) $item['product_id'], kl_warm_qualifying(), true ) && WC()->session ) {
				WC()->session->set( 'kl_warm_declined', true );
				break;
			}
		}
	}
	kl_warm_sync();
}, 20, 2 );
add_action( 'woocommerce_after_cart_item_quantity_update', 'kl_warm_sync', 20, 0 );
add_action( 'woocommerce_cart_loaded_from_session', function () {
	add_action( 'wp_loaded', 'kl_warm_sync', 30 );
} );

// Price ₪0, quantity 1.
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	foreach ( $cart->cart_contents as $key => $item ) {
		if ( ! empty( $item['kl_warm_gift'] ) ) {
			$item['data']->set_price( 0 );
			if ( 1 !== (int) $item['quantity'] ) {
				$cart->cart_contents[ $key ]['quantity'] = 1;
			}
		}
	}
}, 5 );
add_filter( 'woocommerce_cart_item_quantity', function ( $html, $key, $item ) {
	return ! empty( $item['kl_warm_gift'] ) ? '1' : $html;
}, 10, 3 );
add_filter( 'woocommerce_cart_item_name', function ( $name, $item ) {
	return ! empty( $item['kl_warm_gift'] ) ? $name . ' · <strong>מתנה</strong>' : $name;
}, 10, 2 );
add_filter( 'woocommerce_cart_item_price', function ( $price, $item ) {
	return ! empty( $item['kl_warm_gift'] ) ? '<del>' . wc_price( 99 ) . '</del> ' . wc_price( 0 ) : $price;
}, 10, 2 );

// Colour swatches under the gift line (cart page).
add_action( 'woocommerce_after_cart_item_name', function ( $item ) {
	if ( empty( $item['kl_warm_gift'] ) ) {
		return;
	}
	echo '<div class="kl-warm-sw" style="display:flex;gap:8px;margin-top:8px;align-items:center"><span style="font-size:13px;color:#6B6B69">צבע הכובע:</span>';
	foreach ( kl_warm_colors() as $id => $hex ) {
		$v = wc_get_product( $id );
		if ( ! $v || ! $v->is_in_stock() ) {
			continue;
		}
		$on  = (int) $item['variation_id'] === $id;
		$url = wp_nonce_url( add_query_arg( 'kl_warm_color', $id, wc_get_cart_url() ), 'kl_warm_color' );
		$lbl = esc_attr( implode( ' ', $v->get_variation_attributes() ) );
		printf(
			'<a href="%s" title="%s" aria-label="%s" style="width:22px;height:22px;border-radius:50%%;display:block;background:%s;border:1px solid #DDD3BD;%s"></a>',
			esc_url( $url ), $lbl, $lbl, $hex, $on ? 'outline:2px solid #171717;outline-offset:2px' : ''
		);
	}
	echo '</div>';
} );
add_action( 'wp_loaded', function () {
	if ( empty( $_GET['kl_warm_color'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}
	if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'kl_warm_color' ) ) {
		return;
	}
	$id = (int) $_GET['kl_warm_color'];
	if ( ! isset( kl_warm_colors()[ $id ] ) ) {
		return;
	}
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( ! empty( $item['kl_warm_gift'] ) ) {
			if ( (int) $item['variation_id'] !== $id ) {
				WC()->cart->remove_cart_item( $key );
				kl_warm_add( $id );
			}
			break;
		}
	}
	wp_safe_redirect( wc_get_cart_url() );
	exit;
}, 40 );

// Order line: keep the flag so the shop sees it was the gift.
add_action( 'woocommerce_checkout_create_order_line_item', function ( $line, $key, $values ) {
	if ( ! empty( $values['kl_warm_gift'] ) ) {
		$line->add_meta_data( 'מבצע חימומים', 'מתנה' );
	}
}, 10, 3 );

// Cart note.
add_action( 'woocommerce_before_cart_table', function () {
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( ! empty( $item['kl_warm_gift'] ) ) {
			echo '<div class="kl-warm" style="background:#F4EEE1;margin:0 0 16px;padding:12px 14px;font-size:14px;line-height:1.5"><strong>מבצע חימומים:</strong> כובע הצמר עלינו. בוחרים צבע מתחת לכובע.</div>';
			return;
		}
	}
}, 5 );

/* ---------- product page ---------- */
add_action( 'woocommerce_before_add_to_cart_form', function () {
	global $product;
	if ( ! $product || ! in_array( $product->get_id(), kl_warm_qualifying(), true ) ) {
		return;
	}
	$img = wp_get_attachment_image_url( get_post_thumbnail_id( KL_WARM_BEANIE ), 'thumbnail' );
	echo '<div class="kl-warm" style="border:1px solid #DDD3BD;display:flex;gap:10px;padding:10px;align-items:center;margin:0 0 14px">';
	if ( $img ) {
		echo '<img src="' . esc_url( $img ) . '" alt="" width="64" height="64" style="width:64px;height:64px;object-fit:cover;flex:none">';
	}
	echo '<div><strong style="display:block;font-size:15px">+ כובע צמר מתנה (₪99)</strong><small style="color:#6B6B69;font-size:13px;line-height:1.45;display:block">מבצע חימומים: בוחרים את צבע הכובע בסל. כובע אחד בהזמנה, עד 31.12.</small></div></div>';
} );

/* ---------- bar + archive tags (browser, date-checked for cached pages) ---------- */
add_action( 'wp_head', function () {
	$links = array();
	foreach ( kl_warm_qualifying() as $id ) {
		$links[] = wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
	}
	?>
<style>.kl-warm-tag{position:absolute;top:8px;right:8px;z-index:3;background:#171717;color:#AE8E42;font:700 12px/1.3 Heebo,sans-serif;padding:3px 8px;pointer-events:none}</style>
<script id="kl-warmers-2026">
(function () {
	var END = Date.parse('2026-12-31T23:59:59+02:00');
	var LINKS = <?php echo wp_json_encode( $links ); ?>;
	var BAR = 'מבצע חימומים  ✱  פוטר או חולצה ארוכה + כובע צמר מתנה  ✱  עד 31.12';
	function dec(p) { try { return decodeURIComponent(p); } catch (e) { return p; } }
	var L = LINKS.map(dec);
	function run() {
		if (Date.now() > END) {
			document.querySelectorAll('.kl-warm').forEach(function (e) { e.style.display = 'none'; });
			return;
		}
		var w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null), n;
		while ((n = w.nextNode())) {
			var t = n.nodeValue.replace(/ /g, ' ');
			if (/משלוח חינם מעל ₪249\s*✱\s*איסוף עצמי מנחלת בנימין 13\s*✱\s*עיצוב אישי/.test(t)) {
				n.nodeValue = t.replace(/משלוח חינם מעל ₪249\s*✱\s*איסוף עצמי מנחלת בנימין 13\s*✱\s*עיצוב אישי/, BAR);
			}
		}
		if (/(^| )(single-product|woocommerce-cart|woocommerce-checkout)( |$)/.test(document.body.className)) { return; }
		document.querySelectorAll('a[href]').forEach(function (a) {
			var p = dec(a.pathname || '');
			if (L.indexOf(p) === -1) { return; }
			if (a.closest('.elementor-menu-cart__container, .widget_shopping_cart, .woocommerce-mini-cart, .cart_item')) { return; }
			var img = a.querySelector('img');
			if (!img) { return; }
			var box = img.parentElement;
			if (box.querySelector('.kl-warm-tag')) { return; }
			if (getComputedStyle(box).position === 'static') { box.style.position = 'relative'; }
			var s = document.createElement('span');
			s.className = 'kl-warm-tag';
			s.textContent = '+ כובע צמר מתנה';
			box.appendChild(s);
		});
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
</script>
	<?php
}, 2 );
