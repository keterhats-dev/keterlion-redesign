<?php
/**
 * KL: Hanukkah 2026 – free shipping on every order until 12.12.2026 23:59 (Israel time).
 * Approved 1.12.2026 ("משלוח חינם בכל הזמנה"). Code Snippets, priority 1 (runs before #19 and #36), "Run everywhere".
 * Ends by itself: after the date the free-shipping rule stops (PHP) and the texts stop changing (the browser checks the date,
 * so pages left in the LiteSpeed cache go back to the normal texts too). The snippet can be deleted after 13.12.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! function_exists( 'kl_chanuka_on' ) ) {
	function kl_chanuka_on() {
		$end = new DateTime( '2026-12-12 23:59:59', new DateTimeZone( 'Asia/Jerusalem' ) );
		return time() <= $end->getTimestamp();
	}
}

if ( kl_chanuka_on() ) {
	// Snippets #19 (free-shipping bar) and #36 (upsell, cart line) read this: 0 = every order is free.
	if ( ! defined( 'KL_FREE_SHIPPING_MIN' ) ) {
		define( 'KL_FREE_SHIPPING_MIN', 0 );
	}
	// The "free shipping" method (free_shipping:8, min ₪249) is available for every order in Israel.
	add_filter( 'woocommerce_shipping_free_shipping_is_available', '__return_true', 100 );

	// Snippet #19's "₪X more for free shipping" bar → one holiday line instead.
	add_action( 'wp', function () {
		foreach ( array( 'woocommerce_before_cart_table', 'woocommerce_widget_shopping_cart_before_buttons', 'woocommerce_checkout_before_order_review' ) as $hook ) {
			remove_action( $hook, 'kl_free_shipping_notice' );
		}
		$line = function () {
			if ( function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() ) {
				echo '<div class="kl-free-ship" style="margin:0 0 16px;padding:12px 14px;font-size:14px;line-height:1.5"><strong>חנוכה: משלוח חינם בכל הזמנה</strong>, עד 12.12</div>';
			}
		};
		add_action( 'woocommerce_before_cart_table', $line );
		add_action( 'woocommerce_widget_shopping_cart_before_buttons', $line );
	} );
}

// Texts: the browser swaps them only until the end date (cached pages included).
add_action( 'wp_head', function () {
	if ( ! kl_chanuka_on() ) {
		return;
	}
	?>
<script id="kl-chanuka-2026">
(function () {
	var END = Date.parse('2026-12-12T23:59:59+02:00');
	if (Date.now() > END) { return; }
	var BAR = 'חנוכה  ✱  משלוח חינם בכל הזמנה עד 12.12  ✱  Gift Card במייל';
	var SWAPS = [
		[/משלוח חינם מעל ₪249\s*✱\s*איסוף עצמי מנחלת בנימין 13\s*✱\s*עיצוב אישי/, BAR],
		[/חינם בהזמנה מעל ₪249/g, 'חינם בכל הזמנה עד 12.12'],
		[/בהזמנה מעל ₪249/g, 'בכל הזמנה עד 12.12'],
		[/חינם מעל ₪249/g, 'חינם בכל הזמנה עד 12.12'],
		[/משלוח חינם מעל ₪249/g, 'משלוח חינם בכל הזמנה עד 12.12']
	];
	function run() {
		var w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null), n, t;
		while ((n = w.nextNode())) {
			t = n.nodeValue;
			if (t.indexOf('249') === -1) { continue; }
			if (n.parentNode && /^(SCRIPT|STYLE|TEXTAREA)$/.test(n.parentNode.nodeName)) { continue; }
			var s = t.replace(/ /g, ' ');
			for (var i = 0; i < SWAPS.length; i++) { s = s.replace(SWAPS[i][0], SWAPS[i][1]); }
			if (s !== t.replace(/ /g, ' ')) { n.nodeValue = s; }
		}
	}
	function init() {
		run();
		if (window.jQuery) { jQuery(document.body).on('updated_checkout updated_cart_totals updated_wc_div wc_fragments_refreshed', run); }
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
</script>
	<?php
}, 1 );
