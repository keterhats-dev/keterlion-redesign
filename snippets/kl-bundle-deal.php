<?php
/**
 * KL: quantity deal (21.12.2026, mockup approved: https://claude.ai/artifact/3N8WriWUukf8f4Lg8fjSdS, "תבנה את הכל שיהיה באתר").
 * One Code Snippet, "Run everywhere". Turn the snippet off to undo all of it.
 *
 * Group A: ready hats at ₪149 (any child of "סוג כובע", not on sale, not custom design).
 *          1 = ₪149, 2 = ₪249, 3 = ₪319 (more: groups of 3, then 2, then 1).
 * Group B: plain Keterlion T-shirts at ₪119. 1 = ₪119, 2 = ₪219.
 * Group C (27.12.2026, the owner: "מבצע לחולצות מודפסות כרגע שלוש ב 399"): printed shirts at ₪149. 3 = ₪399, no price for 2. Until then they were in group A.
 * The discount is one negative fee line in the cart. No coupon code.
 * Coupons (club 10%, birthday 15%) do not apply to items that are getting the deal (2+ in their group).
 * Gift cards (PW) are not coupons and still work.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

define( 'KL_BD_HAT_CAT', 203 ); // סוג כובע
define( 'KL_BD_NO_CATS', array( 740 ) ); // כתרליון בהתאמה אישית
define( 'KL_BD_PRINTED', array( 23763, 23760, 22429, 26568, 26588, 26608, 26628, 26649, 26567, 26587, 26607, 26627, 26647, 26671, 26672, 26675, 26701, 26703, 26707, 26731, 26734, 26741, 26757 ) ); // שושן צחור, ורד מכלוא, "מי", ומ-27.12: גמל, מטבעות, ציפורים
define( 'KL_BD_PLAIN', array( 22524, 22521, 22519, 22516, 22513, 22510, 22508, 22487, 26424, 26434, 26444, 26454, 26464, 26474, 26484, 26494, 26504 ) ); // טישרט כתרליון, והחדשות מ-27.12
define( 'KL_BD_TIERS', array(
	'A' => array( 3 => 319, 2 => 249, 1 => 149 ),
	'B' => array( 2 => 219, 1 => 119 ),
	'C' => array( 3 => 399, 1 => 149 ),
) );

/** which deal group a product belongs to: 'A', 'B', 'C' or ''. */
function kl_bd_group( $product_id, $product = null ) {
	$product_id = (int) $product_id;
	if ( in_array( $product_id, KL_BD_PLAIN, true ) ) {
		return 'B';
	}
	if ( in_array( $product_id, KL_BD_PRINTED, true ) ) {
		return 'C';
	}
	$product = $product ? $product : wc_get_product( $product_id );
	if ( ! $product || (float) $product->get_price() !== 149.0 || $product->is_on_sale() ) {
		return '';
	}
	$cats = wc_get_product_term_ids( $product_id, 'product_cat' );
	if ( array_intersect( $cats, KL_BD_NO_CATS ) ) {
		return '';
	}
	foreach ( $cats as $c ) {
		if ( (int) $c === KL_BD_HAT_CAT || in_array( KL_BD_HAT_CAT, get_ancestors( $c, 'product_cat' ), true ) ) {
			return 'A';
		}
	}
	return '';
}

/** Cart item belongs to the deal (no custom design, no free gift lines). */
function kl_bd_item_group( $item ) {
	if ( empty( $item['data'] ) || ! empty( $item['kl_warm_gift'] ) ) {
		return '';
	}
	foreach ( array_keys( $item ) as $k ) {
		if ( false !== stripos( $k, 'zakeke' ) || false !== stripos( $k, 'kl_studio' ) ) {
			return '';
		}
	}
	$g = kl_bd_group( $item['product_id'], $item['data'] );
	if ( 'B' === $g && (float) $item['data']->get_price() !== 119.0 ) {
		return '';
	}
	if ( in_array( $g, array( 'A', 'C' ), true ) && (float) $item['data']->get_price() !== 149.0 ) {
		return '';
	}
	return $g;
}

/** Deal price for n items of a group. */
function kl_bd_price( $g, $n ) {
	$sum = 0;
	foreach ( KL_BD_TIERS[ $g ] as $q => $p ) {
		while ( $n >= $q ) {
			$sum += $p;
			$n   -= $q;
		}
	}
	return $sum;
}

/** Counts in the cart: array( 'A' => n, 'B' => n, 'C' => n ). */
function kl_bd_counts() {
	$c = array( 'A' => 0, 'B' => 0, 'C' => 0 );
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $c;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		$g = kl_bd_item_group( $item );
		if ( $g ) {
			$c[ $g ] += (int) $item['quantity'];
		}
	}
	return $c;
}

/* ---------- the discount line ---------- */
add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	$c = kl_bd_counts();
	foreach ( array( 'A' => 149, 'B' => 119, 'C' => 149 ) as $g => $unit ) {
		if ( $c[ $g ] < 2 ) {
			continue;
		}
		$off = $unit * $c[ $g ] - kl_bd_price( $g, $c[ $g ] );
		if ( $off > 0 ) {
			$labels = array( 'A' => 'מבצע כמות', 'B' => 'מבצע חולצות חלקות', 'C' => 'מבצע חולצות מודפסות' );
			$cart->add_fee( $labels[ $g ] . ' (' . $c[ $g ] . ' פריטים)', -$off, false );
		}
	}
}, 20 );

/* ---------- no coupon on top of the deal ---------- */
add_filter( 'woocommerce_coupon_is_valid_for_product', function ( $valid, $product, $coupon, $values ) {
	if ( ! $valid || empty( $values ) ) {
		return $valid;
	}
	$g = kl_bd_item_group( $values );
	if ( $g ) {
		$c = kl_bd_counts();
		if ( $c[ $g ] >= ( 'C' === $g ? 3 : 2 ) ) {
			return false;
		}
	}
	return $valid;
}, 20, 4 );

add_filter( 'woocommerce_coupon_error', function ( $msg, $code ) {
	if ( 109 === (int) $code ) { // not applicable to selected products
		$c = kl_bd_counts();
		if ( $c['A'] >= 2 || $c['B'] >= 2 || $c['C'] >= 3 ) {
			return 'הקופון לא מצטרף למבצע הכמות. מחיר המבצע כבר בסל.';
		}
	}
	return $msg;
}, 20, 2 );

/* ---------- product page: the deal box ---------- */
add_action( 'woocommerce_before_add_to_cart_form', function () { // Elementor product template fires this, not single_product_summary
	global $product;
	if ( ! $product ) {
		return;
	}
	$g = kl_bd_group( $product->get_id(), $product );
	if ( ! $g ) {
		return;
	}
	$titles = array( 'A' => 'מבצע כמות על כובעים מוכנים', 'B' => 'מבצע חולצות חלקות', 'C' => 'מבצע חולצות מודפסות' );
	$title  = $titles[ $g ];
	$tiers = '';
	foreach ( array_reverse( KL_BD_TIERS[ $g ], true ) as $q => $p ) {
		$tiers .= '<span>' . $q . ' ב-₪' . $p . '</span>';
	}
	echo '<div class="kl-bd"><b>' . esc_html( $title ) . '</b><div class="kl-bd-t">' . $tiers . '</div><small>המחיר יורד לבד בסל. אפשר לשלב דגמים.</small></div>'; // phpcs:ignore
} );

/* ---------- cart: one line on what the next item gives ---------- */
function kl_bd_nudge_text() {
	$c = kl_bd_counts();
	if ( 1 === $c['A'] ) {
		return '<b>עוד כובע מוכן</b> ומשלמים ₪249 על שניים, עם משלוח חינם';
	}
	if ( 2 === $c['A'] ) {
		return '<b>עוד אחד</b> ומשלמים ₪319 על שלושה. חוסכים עוד ₪79';
	}
	if ( 1 === $c['B'] ) {
		return '<b>עוד חולצה חלקה</b> ומשלמים ₪219 על שתיים';
	}
	if ( $c['C'] % 3 ) {
		return 1 === $c['C'] % 3 ? '<b>עוד 2 חולצות מודפסות</b> ומשלמים ₪399 על שלוש' : '<b>עוד חולצה מודפסת</b> ומשלמים ₪399 על שלוש. חוסכים ₪48';
	}
	return '';
}
add_action( 'woocommerce_before_cart_totals', function () {
	$t = kl_bd_nudge_text();
	if ( $t ) {
		$c = kl_bd_counts();
		$u = in_array( $c['A'], array( 1, 2 ), true ) ? '/product-category/סוג-כובע/' : '/product-category/shirts/';
		echo '<div class="kl-bd-nudge"><a href="' . esc_url( home_url( $u ) ) . '">' . $t . ' ←</a></div>'; // phpcs:ignore
	}
} );

/* ---------- styles ---------- */
add_action( 'wp_head', function () {
	?>
<style id="kl-bd-css">
html body .kl-bd{border:1px solid #171717;border-radius:4px;padding:10px 12px;margin:0 0 14px;font-family:Heebo,sans-serif;color:#171717;max-width:520px}
html body .kl-bd b{display:block;font-weight:700;font-size:15px}
html body .kl-bd-t{display:flex;gap:6px;margin:6px 0 4px}
html body .kl-bd-t span{flex:1;border:1px solid #DDD3BD;border-radius:4px;text-align:center;padding:6px 4px;font-size:14px;font-weight:500}
html body .kl-bd small{display:block;font-size:12px;color:#6B6B69}
html body .kl-bd-nudge{background:#F4EEE1;padding:10px 12px;margin:0 0 12px;font-size:14px;font-family:Heebo,sans-serif}
html body .kl-bd-nudge a{color:#171717;text-decoration:none}
html body .kl-bd-nudge b{font-weight:700}
html body .cart_totals tr.fee td,html body .woocommerce-checkout-review-order-table tr.fee td{color:#2F5A2A;font-weight:700}
</style>
	<?php
}, 30 );

/* ---------- top bar from 1.1.2027 (21.12.2026: "רוצה שזה ירוץ כמבצע באתר", no ads) ----------
 * Replaces the default bar text in the browser, date-checked so cached pages switch too.
 * Until 31.12 the warmers promo (#43) owns the bar. Test before 1.1 with ?kl_bd_bar=1. */
add_action( 'wp_head', function () {
	?>
<script id="kl-bd-bar">
(function () {
	var START = Date.parse('2027-01-01T00:00:00+02:00');
	var BAR = '2 כובעים ב-₪249  ✱  3 ב-₪319  ✱  משלוח חינם מ-₪249';
	var RX = /משלוח חינם מעל ₪249\s*✱\s*איסוף עצמי מנחלת בנימין 13\s*✱\s*עיצוב אישי|מבצע חימומים\s*✱[^✱]*✱\s*עד 31\.12/;
	function run() {
		if (Date.now() < START && location.search.indexOf('kl_bd_bar=1') === -1) { return; }
		var w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null), n;
		while ((n = w.nextNode())) {
			var t = n.nodeValue.replace(/ /g, ' ');
			if (RX.test(t)) { n.nodeValue = t.replace(RX, BAR); }
		}
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
</script>
	<?php
}, 3 );
