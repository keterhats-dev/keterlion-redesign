<?php
/**
 * KL: fast cart and checkout (1.12.2026, mockup approved: https://claude.ai/artifact/9BbbEsUmRFKGokaLDem5ky).
 * One Code Snippet, "Run everywhere". Turn the snippet off to undo all of it.
 * The classic WooCommerce cart/checkout shortcodes stay; Takbull, Bit, PayPal, Google Pay, DataLogics,
 * snippet 19 (kl-quick-checkout-fixes) and the GA4 / Meta tracking keep working as before.
 *
 * Cart:     qty − / + with auto update, coupon folded into a link, one "shipping: chosen next step" line,
 *           3 products that complete ₪249 when under it, fixed bottom bar on phones, eager product images.
 * Checkout: "how to get it?" cards first (they click the real shipping radios), country only for abroad,
 *           order summary folded at the top on phones, step headings, fixed pay bar on phones, WhatsApp help.
 * Rates:    "Free shipping" → "שליח עד הבית"; the ₪29 courier (₪35 until 21.12.2026) is hidden when free delivery applies;
 *           "International Delivery" → "משלוח לחו״ל".
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}
if ( ! defined( 'KL_FREE_SHIPPING_MIN' ) ) {
	define( 'KL_FREE_SHIPPING_MIN', 249 );
}
if ( ! defined( 'KL_UPSELL_IDS' ) ) {
	define( 'KL_UPSELL_IDS', '23763,25682,25602' ); // חולצת שושן צחור, כובע צמר, פוטר אפור
}

/* ---------- shipping rates: Hebrew names, no paid courier next to the free one ---------- */
add_filter( 'woocommerce_package_rates', function ( $rates ) {
	$has_free = false;
	foreach ( $rates as $rate ) {
		if ( 'free_shipping' === $rate->get_method_id() ) {
			$has_free = true;
		}
	}
	foreach ( $rates as $id => $rate ) {
		$m = $rate->get_method_id();
		if ( 'free_shipping' === $m ) {
			$rate->set_label( 'שליח עד הבית' );
		} elseif ( 'datalogics_door2door' === $m ) {
			if ( $has_free ) {
				unset( $rates[ $id ] );
				continue;
			}
			$rate->set_label( 'שליח עד הבית' );
		} elseif ( 'flat_rate' === $m && false !== stripos( $rate->get_label(), 'international' ) ) {
			$rate->set_label( 'משלוח לחו״ל' );
		}
	}
	return $rates;
}, 100 );

/* ---------- checkout: phone and email first (21.12.2026), so an abandoned checkout still leaves contact details ---------- */
add_filter( 'woocommerce_checkout_fields', function ( $f ) {
	foreach ( array( 'billing_phone' => 1, 'billing_email' => 2 ) as $k => $p ) {
		if ( isset( $f['billing'][ $k ] ) ) {
			$f['billing'][ $k ]['priority'] = $p;
			$f['billing'][ $k ]['class']    = array( 'form-row-wide' );
		}
	}
	return $f;
}, 1000 );

/* ---------- cart: product images load at once ---------- */
add_filter( 'woocommerce_cart_item_thumbnail', function ( $html ) {
	return str_replace( 'loading="lazy"', 'loading="eager" fetchpriority="high"', $html );
} );

/* ---------- cart: one shipping line instead of the method list ---------- */
add_action( 'woocommerce_cart_totals_before_order_total', function () {
	$promo = function_exists( 'kl_chanuka_on' ) && kl_chanuka_on();
	$small = ! $promo
		? 'איסוף מהחנות חינם · שליח ₪29 · חינם מעל ₪' . (int) KL_FREE_SHIPPING_MIN
		: 'איסוף מהחנות או שליח עד הבית, חינם';
	echo '<tr class="kl-ship-later"><th>משלוח</th><td data-title="משלוח">נבחר בשלב הבא<small>' . esc_html( $small ) . '</small></td></tr>';
} );

/* ---------- cart: products that complete the free-delivery amount ---------- */
add_action( 'woocommerce_after_cart_table', function () {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	$sub  = (float) WC()->cart->get_displayed_subtotal();
	if ( function_exists( 'kl_chanuka_on' ) && kl_chanuka_on() ) {
		return; // Hanukkah: every order ships free
	}
	$left = KL_FREE_SHIPPING_MIN - $sub;
	if ( $left <= 0 ) {
		return;
	}
	$in_cart = array();
	foreach ( WC()->cart->get_cart() as $item ) {
		$in_cart[] = (int) $item['product_id'];
	}
	$cards = '';
	foreach ( array_map( 'intval', explode( ',', KL_UPSELL_IDS ) ) as $id ) {
		if ( in_array( $id, $in_cart, true ) ) {
			continue;
		}
		$p = wc_get_product( $id );
		if ( ! $p || 'publish' !== $p->get_status() || ! $p->is_purchasable() || ! $p->is_in_stock() ) {
			continue;
		}
		$price = (float) $p->get_price();
		$hint  = $price >= $left ? '<span class="ok">משלוח חינם</span>' : 'חסר ' . wc_price( $left - $price );
		if ( $p->is_type( 'simple' ) ) {
			$btn = '<a href="' . esc_url( $p->add_to_cart_url() ) . '" data-quantity="1" data-product_id="' . $id . '" class="kl-up-btn add_to_cart_button ajax_add_to_cart" rel="nofollow">+ הוספה</a>';
		} else {
			$btn = '<a href="' . esc_url( $p->get_permalink() ) . '" class="kl-up-btn">+ הוספה</a>';
		}
		$cards .= '<div class="kl-up-card"><a href="' . esc_url( $p->get_permalink() ) . '" class="kl-up-img">' . $p->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ) . '</a>'
			. '<a href="' . esc_url( $p->get_permalink() ) . '" class="kl-up-name">' . esc_html( $p->get_name() ) . '</a>'
			. '<div class="kl-up-price">' . wc_price( $price ) . ' · ' . $hint . '</div>' . $btn . '</div>';
	}
	if ( $cards ) {
		echo '<section class="kl-upsell" aria-label="להשלים למשלוח חינם"><h3>להשלים ל-₪' . (int) KL_FREE_SHIPPING_MIN . ' ולקבל משלוח חינם</h3><div class="kl-up-row">' . $cards . '</div></section>'; // phpcs:ignore
	}
} );

/* ---------- checkout: "how to get it?" block above the details ---------- */
add_action( 'woocommerce_checkout_before_customer_details', function () {
	echo '<div id="kl-sumtop"><button type="button" id="kl-sumbar" aria-expanded="false"><span>סיכום הזמנה <em></em> ▾</span><b></b></button><div id="kl-sumbody"></div></div>';
	echo '<section id="kl-deliver" class="kl-blk"><h3><i>1</i>איך לקבל את ההזמנה?</h3><div class="kl-opts" role="radiogroup" aria-label="איך לקבל את ההזמנה"></div>'
		. '<p class="kl-pick-note" hidden>איסוף מהחנות בנחלת בנימין 13, תל אביב. 10:00–19:00, שישי עד 15:00. אין צורך בכתובת.</p>'
		. '<p class="kl-abroad-note" hidden>בחרו מדינה בפרטים למטה, והמחיר יתעדכן.</p></section>';
} );

/* ---------- checkout: help line under the pay button ---------- */
add_action( 'woocommerce_review_order_after_submit', function () {
	echo '<p class="kl-help">שאלה לפני שמזמינים? <a href="https://wa.me/97239385005" target="_blank" rel="noopener">כתבו לנו ב-WhatsApp</a></p>';
} );

/* ---------- styles and scripts (cart and checkout only) ---------- */
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || ( is_checkout() && ! is_order_received_page() ) ) ) {
		return;
	}
	?>
<style id="kl-fast-cc">
/* header area: steps in one line, trust lines only on desktop (they repeat in the footer strip) */
html body:is(.woocommerce-cart,.woocommerce-checkout) .kl-steps{flex-wrap:nowrap;gap:6px;font-size:12px;margin:0 0 14px}
html body:is(.woocommerce-cart,.woocommerce-checkout) .kl-steps span{padding:4px 8px}
html body:is(.woocommerce-cart,.woocommerce-checkout) .kl-steps i{flex-basis:10px}
@media (max-width:767px){
  html body:is(.woocommerce-cart,.woocommerce-checkout) .kl-trust{display:none}
  html body:is(.woocommerce-cart,.woocommerce-checkout) [data-elementor-type="wp-page"] .elementor-heading-title{font-size:30px !important}
}
/* cart: qty stepper */
html body.woocommerce-cart .kl-qty{display:inline-flex;align-items:stretch;border:1px solid #171717;border-radius:4px;overflow:hidden;height:40px}
html body.woocommerce-cart .kl-qty button{width:36px;border:0;background:#fff;color:#171717;font-size:18px;line-height:1;cursor:pointer;padding:0}
html body.woocommerce-cart .kl-qty button:hover{background:#F4EEE1}
html body.woocommerce-cart .kl-qty .quantity input.qty{width:40px !important;min-height:38px !important;border:0 !important;border-radius:0 !important;padding:0 !important;-moz-appearance:textfield}
html body.woocommerce-cart .kl-qty input.qty::-webkit-inner-spin-button,html body.woocommerce-cart .kl-qty input.qty::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}
html body.woocommerce-cart .kl-qty .quantity{margin:0;display:flex;align-items:center}
html body.woocommerce-cart .kl-qty .quantity br{display:none}
html body.woocommerce-cart button[name="update_cart"]{display:none !important}
/* cart: coupon folded */
html body.woocommerce-cart td.actions .coupon{display:none !important}
html body.woocommerce-cart td.actions.kl-coupon-open .coupon{display:flex !important}
html body .kl-link{background:none !important;border:0 !important;padding:0 !important;min-height:0 !important;font:inherit;font-size:14px !important;font-weight:500 !important;color:#171717 !important;text-decoration:underline !important;text-decoration-color:#AE8E42 !important;text-underline-offset:3px;cursor:pointer}
html body.woocommerce-cart td.actions.kl-coupon-open .kl-link{display:none}
/* cart: shipping line */
html body.woocommerce-cart .cart_totals tr.woocommerce-shipping-totals{display:none !important}
html body.woocommerce-cart .cart_totals tr.kl-ship-later td{text-align:left;font-weight:500}
html body.woocommerce-cart .cart_totals tr.kl-ship-later small{display:block;font-size:12px;font-weight:400;color:#6B6B69}
/* cart: upsell */
html body .kl-upsell{margin:18px 0 8px}
html body .kl-upsell h3{font-family:Heebo,sans-serif;font-weight:500;font-size:16px;margin:0 0 10px;color:#171717}
html body .kl-up-row{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(150px,1fr);gap:10px;overflow-x:auto;padding-bottom:4px}
html body .kl-up-card{border:1px solid #DDD3BD;padding:8px;display:grid;gap:4px;align-content:start;min-width:0;background:#fff}
html body .kl-up-img img{width:100%;aspect-ratio:1;object-fit:contain;display:block}
html body .kl-up-name{font-size:13px;font-weight:500;line-height:1.3;color:#171717;text-decoration:none}
html body .kl-up-price{font-size:13px;font-weight:700}
html body .kl-up-price .ok{color:#2F5A2A}
html body a.kl-up-btn{margin-top:4px;display:flex;align-items:center;justify-content:center;height:34px;border:1px solid #171717;border-radius:4px;background:#fff;color:#171717;font-weight:700;font-size:13px;text-decoration:none}
html body a.kl-up-btn:hover{background:#171717;color:#fff}
html body .kl-upsell a.added_to_cart{display:none}
/* fixed bottom bar on phones (cart and checkout) */
#kl-bar{display:none}
#kl-bar.kl-off{display:none !important}
@media (max-width:767px){
  #kl-bar{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:9980;gap:12px;align-items:center;background:#fff;border-top:1px solid #171717;padding:10px 16px calc(10px + env(safe-area-inset-bottom,0px));font-family:Heebo,sans-serif;transition:transform .2s ease}
  #kl-bar.kl-hide{transform:translateY(110%)}
  #kl-bar .t{display:grid;line-height:1.15}
  #kl-bar .t small{font-size:12px;color:#6B6B69}
  #kl-bar .t b{font-weight:900;font-size:20px;color:#171717}
  #kl-bar a,#kl-bar button{flex:1;height:48px;border:0;border-radius:4px;background:#171717;color:#fff;font-weight:700;font-size:16px;display:flex;align-items:center;justify-content:center;text-decoration:none;font-family:Heebo,sans-serif}
  html body.woocommerce-cart .wc-proceed-to-checkout{position:static !important;border-top:0 !important}
  html body:is(.woocommerce-cart,.woocommerce-checkout) .site-footer, html body:is(.woocommerce-cart,.woocommerce-checkout) footer{padding-bottom:72px}
}
/* checkout: blocks */
html body.woocommerce-checkout .kl-blk h3, html body.woocommerce-checkout .kl-h3{display:flex;gap:8px;align-items:baseline;font-family:Heebo,sans-serif !important;font-weight:500 !important;font-size:19px !important;margin:18px 0 10px !important}
html body.woocommerce-checkout .kl-blk h3 i, html body.woocommerce-checkout .kl-h3 i{font-style:normal;font-weight:900;color:#AE8E42;font-size:15px}
html body.woocommerce-checkout .kl-opts{display:grid;gap:8px}
html body.woocommerce-checkout .kl-opt{display:grid;grid-template-columns:22px 1fr auto;gap:10px;align-items:start;border:1px solid #DDD3BD;border-radius:4px;padding:12px 14px;background:#fff;text-align:right;width:100%;font-family:Heebo,sans-serif;font-size:15px;color:#171717;cursor:pointer;min-height:0}
html body.woocommerce-checkout .kl-opt .rd{width:18px;height:18px;border-radius:50%;border:1.5px solid #171717;margin-top:2px;display:grid;place-items:center}
html body.woocommerce-checkout .kl-opt[aria-checked="true"]{border-color:#171717;background:#F4EEE1}
html body.woocommerce-checkout .kl-opt[aria-checked="true"] .rd::after{content:"";width:9px;height:9px;border-radius:50%;background:#171717}
html body.woocommerce-checkout .kl-opt .ttl{font-weight:500;display:block}
html body.woocommerce-checkout .kl-opt small{display:block;font-size:13px;color:#6B6B69;line-height:1.4}
html body.woocommerce-checkout .kl-opt .px{font-weight:700;white-space:nowrap}
html body.woocommerce-checkout .kl-opt .px.free{color:#2F5A2A}
html body.woocommerce-checkout .kl-opt:focus-visible{outline:3px solid #AE8E42;outline-offset:1px}
html body.woocommerce-checkout :is(.kl-pick-note,.kl-abroad-note){margin:8px 0 0;font-size:14px;background:#F4EEE1;padding:10px 12px;border-right:2px solid #AE8E42}
html body.woocommerce-checkout #kl-pickup-note{display:none !important}
html body.woocommerce-checkout #order_review tr.woocommerce-shipping-totals{display:none !important}
html body.woocommerce-checkout form.checkout > .kl-free-ship{display:none !important}
html body.woocommerce-checkout:not(.kl-abroad) #billing_country_field{display:none !important}
html body.woocommerce-checkout.kl-pickup .woocommerce-shipping-fields{display:none}
html body.woocommerce-checkout .woocommerce-form-coupon-toggle .woocommerce-info{border:0 !important;padding:0 !important;background:none !important;font-weight:400 !important;font-size:14px;margin:0 0 12px !important}
html body.woocommerce-checkout .woocommerce-form-coupon-toggle .woocommerce-info::before{display:none}
html body.woocommerce-checkout .kl-help{font-size:13px;color:#6B6B69;margin:12px 0 0;text-align:center}
html body.woocommerce-checkout .kl-help a{color:#171717;font-weight:500;text-decoration:underline;text-decoration-color:#AE8E42;text-underline-offset:3px}
html body.woocommerce-checkout form.checkout #kl-sumtop, html body.woocommerce-checkout form.checkout #kl-deliver{grid-column:1}
#kl-sumtop{display:none}
@media (max-width:900px){
  #kl-sumtop{display:block;margin:0 0 6px}
  #kl-sumbar{display:flex;justify-content:space-between;align-items:center;width:100%;border:1px solid #DDD3BD;background:#fff;padding:12px 14px;font-family:Heebo,sans-serif;font-size:15px;color:#171717;border-radius:0;min-height:0;cursor:pointer}
  #kl-sumbar em{font-style:normal;color:#6B6B69}
  #kl-sumbar b{font-weight:900}
  #kl-sumbody{display:none;border:1px solid #DDD3BD;border-top:0;padding:4px 14px 10px}
  #kl-sumtop.open #kl-sumbody{display:block}
  html body.woocommerce-checkout #order_review_heading{display:none}
  html body.woocommerce-checkout form.checkout #order_review{border:0 !important;padding:0 !important}
}
</style>
	<?php
}, 30 );

add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || ( is_checkout() && ! is_order_received_page() ) ) ) {
		return;
	}
	?>
<script id="kl-fast-cc-js">
jQuery(function ($) {
	var isCart = $('body').hasClass('woocommerce-cart');
	var phone = window.matchMedia('(max-width:767px)');
	var narrow = window.matchMedia('(max-width:900px)');
	function totalText(sel) { var $a = $(sel).last(); return $a.length ? $.trim($a.text()) : ''; }

	/* fixed bottom bar: hides while the real button is on screen */
	var $bar = $('<div id="kl-bar" role="region" aria-label="סיכום ומעבר לתשלום"><div class="t"><small></small><b></b></div></div>').appendTo('body');
	var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (es) {
		es.forEach(function (e) { $bar.toggleClass('kl-hide', e.isIntersecting); });
	}) : null;
	function watch(el) { if (io && el) { io.disconnect(); io.observe(el); } }

	if (isCart) {
		/* qty − / + and auto update */
		var t;
		function initQty() {
			$('.woocommerce-cart-form .quantity').each(function () {
				var $q = $(this), $in = $q.find('input.qty');
				if (!$in.length || $in.attr('type') === 'hidden' || $q.parent().hasClass('kl-qty')) { return; }
				$q.wrap('<span class="kl-qty"></span>');
				$q.before('<button type="button" class="kl-minus" aria-label="פחות">−</button>');
				$q.after('<button type="button" class="kl-plus" aria-label="עוד">+</button>');
			});
			var $act = $('.woocommerce-cart-form td.actions');
			if ($act.length && !$act.find('.kl-link').length) {
				$act.prepend('<button type="button" class="kl-link kl-coupon-link">יש לכם קוד הנחה?</button>');
			}
		}
		$(document).on('click', '.kl-qty button', function () {
			var $in = $(this).closest('.kl-qty').find('input.qty');
			var v = parseInt($in.val(), 10) || 0, min = parseInt($in.attr('min'), 10) || 0, max = parseInt($in.attr('max'), 10) || 999;
			v = $(this).hasClass('kl-plus') ? Math.min(max, v + 1) : Math.max(min, v - 1);
			$in.val(v).trigger('change');
			clearTimeout(t);
			t = setTimeout(function () { $('[name="update_cart"]').prop('disabled', false).trigger('click'); }, 500);
		});
		$(document).on('change', '.woocommerce-cart-form input.qty', function (e) {
			if (e.originalEvent) { clearTimeout(t); t = setTimeout(function () { $('[name="update_cart"]').prop('disabled', false).trigger('click'); }, 700); }
		});
		$(document).on('click', '.kl-coupon-link', function () {
			$(this).closest('td.actions').addClass('kl-coupon-open').find('#coupon_code').trigger('focus');
		});
		function cartBar() {
			$bar.find('small').text('סה"כ');
			$bar.find('b').text(totalText('.cart_totals .order-total .amount'));
			if (!$bar.find('a').length) { $bar.append('<a></a>'); }
			$bar.find('a').attr('href', $('.wc-proceed-to-checkout a.checkout-button').attr('href') || '/checkout/').text('מעבר לתשלום');
			$bar.toggleClass('kl-off', !$('.woocommerce-cart-form').length);
			watch($('.wc-proceed-to-checkout a.checkout-button')[0]);
		}
		initQty(); cartBar();
		$(document.body).on('updated_wc_div updated_cart_totals wc_fragments_refreshed', function () { initQty(); cartBar(); });
		$(document.body).on('added_to_cart', function () { $('[name="update_cart"]').prop('disabled', false).trigger('click'); });
		return;
	}

	/* ===== checkout ===== */
	var abroad = false;
	var $deliver = $('#kl-deliver'), $opts = $deliver.find('.kl-opts');
	var TITLES = {
		local_pickup: ['איסוף עצמי מהחנות', 'נחלת בנימין 13, תל אביב'],
		free_shipping: ['שליח עד הבית', 'עד 4 ימי עסקים'],
		datalogics_door2door: ['שליח עד הבית', 'עד 4 ימי עסקים · חינם מעל ₪249'],
		flat_rate: ['משלוח לחו״ל', 'לפי המדינה שבחרתם']
	};
	function country() { return String($('#billing_country').val() || 'IL'); }
	function methods() {
		return $('form.checkout input[name^="shipping_method"]').map(function () {
			var v = String(this.value), key = v.split(':')[0];
			var $lab = $('label[for="' + this.id + '"]'), price = $.trim($lab.find('.amount').last().text());
			var t = TITLES[key] || [$.trim($lab.text()), ''];
			return { val: v, key: key, input: this, checked: this.checked || this.type === 'hidden', title: t[0], sub: t[1], price: price || 'חינם', free: !price };
		}).get();
	}
	function card(o, on) {
		return '<button type="button" class="kl-opt" role="radio" aria-checked="' + (on ? 'true' : 'false') + '" data-val="' + o.val + '"><span class="rd"></span><span><span class="ttl">' + o.title + '</span><small>' + o.sub + '</small></span><span class="px' + (o.free ? ' free' : '') + '">' + o.price + '</span></button>';
	}
	function paintDeliver() {
		var ms = methods(), html = '', il = country() === 'IL', pickup = false, any = false;
		ms.forEach(function (o) {
			if (il && o.key === 'flat_rate') { return; }
			var on = o.checked && !(abroad && il);
			if (on && o.key === 'local_pickup') { pickup = true; }
			any = any || on;
			html += card(o, on);
		});
		if (il) {
			html += '<button type="button" class="kl-opt" role="radio" aria-checked="' + (abroad ? 'true' : 'false') + '" data-val="kl-abroad"><span class="rd"></span><span><span class="ttl">משלוח לחו״ל</span><small>בוחרים מדינה, והמחיר מתעדכן</small></span><span class="px"></span></button>';
		}
		$opts.html(html);
		$deliver.find('.kl-pick-note').prop('hidden', !pickup);
		$deliver.find('.kl-abroad-note').prop('hidden', !(abroad && il));
		$('body').toggleClass('kl-pickup', pickup).toggleClass('kl-abroad', abroad || !il);
	}
	$(document).on('click', '.kl-opt', function () {
		var v = $(this).data('val');
		if (v === 'kl-abroad') {
			abroad = true; paintDeliver();
			var $c = $('#billing_country');
			$('html,body').animate({ scrollTop: $('#billing_country_field').offset().top - 120 }, 250);
			setTimeout(function () { if ($c.data('select2')) { $c.select2('open'); } else { $c.trigger('focus'); } }, 300);
			return;
		}
		abroad = false;
		if (country() !== 'IL' && v.indexOf('flat_rate') !== 0) {
			$('#billing_country').val('IL').trigger('change');
		}
		var $in = $('form.checkout input[name^="shipping_method"][value="' + v + '"]');
		if ($in.length && !$in.prop('checked')) { $in.prop('checked', true).trigger('change'); }
		paintDeliver();
	});

	/* step headings */
	var $bill = $('.woocommerce-billing-fields > h3').first();
	if ($bill.length) { $bill.addClass('kl-h3').html('<i>2</i>הפרטים שלכם'); }
	function payHeading() { if (!$('#kl-pay-h').length) { $('#payment').before('<h3 id="kl-pay-h" class="kl-h3"><i>3</i>תשלום</h3>'); } }
	payHeading();

	/* order summary: folded at the top on phones, in the side column on desktop */
	var $sumtop = $('#kl-sumtop');
	$('#kl-sumbar').on('click', function () {
		var open = !$sumtop.hasClass('open');
		$sumtop.toggleClass('open', open); $(this).attr('aria-expanded', open ? 'true' : 'false');
	});
	function placeSummary() {
		var $tbl = $('.woocommerce-checkout-review-order-table');
		if (narrow.matches) { if (!$tbl.parent().is('#kl-sumbody')) { $tbl.appendTo('#kl-sumbody'); } }
		else if ($tbl.parent().is('#kl-sumbody')) { $tbl.insertBefore('#kl-pay-h'); }
		var n = 0; $tbl.find('.cart_item .product-quantity').each(function () { n += parseInt($(this).text().replace(/\D/g, ''), 10) || 0; });
		$('#kl-sumbar em').text(n ? '· ' + n + ' פריטים' : '');
		$('#kl-sumbar b').text(totalText('.order-total .amount'));
	}
	function payBar() {
		var tot = totalText('.order-total .amount');
		$bar.find('small').text('סה"כ');
		$bar.find('b').text(tot);
		if (!$bar.find('button').length) { $bar.append('<button type="button"></button>'); }
		$bar.find('button').text('לתשלום ' + tot);
		watch(document.getElementById('place_order'));
	}
	$bar.on('click', 'button', function () { $('#place_order').trigger('click'); });

	/* phone and email first (21.12.2026): the DataLogics plugin moves the phone to the end, so put them back on top */
	function contactFirst() {
		var $w = $('.woocommerce-billing-fields__field-wrapper');
		if ($w.children().first().is('#billing_phone_field') && $w.children().eq(1).is('#billing_email_field')) { return; }
		$('#billing_email_field').prependTo($w); $('#billing_phone_field').prependTo($w);
	}
	function all() { contactFirst(); payHeading(); paintDeliver(); placeSummary(); payBar(); }
	setTimeout(contactFirst, 1500);
	$(document.body).on('updated_checkout', all);
	$(document).on('change', '#billing_country', function () { if (country() === 'IL') { abroad = false; } });
	if (narrow.addEventListener) { narrow.addEventListener('change', placeSummary); }
	all();
});
</script>
	<?php
}, 30 );
