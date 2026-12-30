<?php
/**
 * KL: Gift Card (1.12.2026, approved: "בא נבנה את הגיפט כארד"). One Code Snippet, "Run everywhere".
 * Product 25801 (PW WooCommerce Gift Cards). Mockup: https://claude.ai/artifact/3jyWtoqqB2kSwX5URkWtEw
 * - /gift-card/ (the old "coming soon" page) → 301 to the product, only while the product is published
 * - amount as buttons instead of a dropdown, Hebrew labels for recipient / sender / greeting
 * - the "have a gift card?" box in cart and checkout in the site's look
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}
if ( ! defined( 'KL_GIFT_CARD_ID' ) ) {
	define( 'KL_GIFT_CARD_ID', 25801 );
}

/* ---------- custom amount ("סכום אחר", variation 25823). PW issues the card for the cart item's regular price ---------- */
if ( ! defined( 'KL_GC_CUSTOM_VAR' ) ) {
	define( 'KL_GC_CUSTOM_VAR', 25823 );
	define( 'KL_GC_MIN', 50 );
	define( 'KL_GC_MAX', 2000 );
}
if ( ! function_exists( 'kl_gc_posted_amount' ) ) {
	function kl_gc_posted_amount() {
		if ( ! isset( $_REQUEST['kl_gc_amount'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return 0;
		}
		return round( (float) str_replace( array( ',', '₪', ' ' ), '', wp_unslash( $_REQUEST['kl_gc_amount'] ) ) ); // phpcs:ignore
	}
}
add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $product_id, $qty, $variation_id = 0 ) {
	if ( (int) $variation_id !== KL_GC_CUSTOM_VAR ) {
		return $ok;
	}
	$a = kl_gc_posted_amount();
	if ( $a < KL_GC_MIN || $a > KL_GC_MAX ) {
		wc_add_notice( sprintf( 'בחרו סכום בין ₪%d ל-₪%s', KL_GC_MIN, number_format( KL_GC_MAX ) ), 'error' );
		return false;
	}
	return $ok;
}, 10, 4 );
add_filter( 'woocommerce_add_cart_item_data', function ( $data, $product_id, $variation_id ) {
	if ( (int) $variation_id === KL_GC_CUSTOM_VAR ) {
		$data['kl_gc_amount'] = kl_gc_posted_amount();
	}
	return $data;
}, 10, 3 );
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	foreach ( $cart->get_cart() as $item ) {
		if ( ! empty( $item['kl_gc_amount'] ) ) {
			$item['data']->set_regular_price( $item['kl_gc_amount'] );
			$item['data']->set_price( $item['kl_gc_amount'] );
		}
	}
}, 20 );
add_filter( 'woocommerce_get_item_data', function ( $rows, $item ) {
	if ( ! empty( $item['kl_gc_amount'] ) ) {
		$rows[] = array( 'name' => 'סכום', 'value' => wc_price( $item['kl_gc_amount'] ) );
	}
	return $rows;
}, 10, 2 );

add_action( 'template_redirect', function () {
	if ( is_page( 'gift-card' ) && 'publish' === get_post_status( KL_GIFT_CARD_ID ) ) {
		wp_safe_redirect( get_permalink( KL_GIFT_CARD_ID ), 301 );
		exit;
	}
} );

add_action( 'wp_head', function () {
	$on_product = is_singular( 'product' ) && (int) get_queried_object_id() === KL_GIFT_CARD_ID;
	$on_cc      = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() );
	if ( ! $on_product && ! $on_cc ) {
		return;
	}
	?>
<style id="kl-gift-card">
.kl-gc-chips{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;max-width:420px;margin:6px 0 14px}
.kl-gc-chips button{height:44px;min-width:0;margin:0 !important;padding:0 8px;border:1px solid #171717;border-radius:4px;background:#fff;color:#171717;font-family:Heebo,sans-serif;font-weight:700;font-size:16px;cursor:pointer}
.kl-gc-chips button[aria-pressed="true"]{background:#171717;color:#fff}
.kl-gc-chips button:focus-visible{outline:3px solid #AE8E42;outline-offset:1px}
.kl-gc-other{display:grid;gap:4px;margin:-4px 0 14px;max-width:260px}
.kl-gc-other[hidden]{display:none}
.kl-gc-other label{font-family:Heebo,sans-serif;font-weight:500;font-size:14px;color:#171717}
.kl-gc-other input{min-height:46px;border:1px solid #171717;border-radius:4px;padding:0 12px;font-size:18px;font-weight:700;font-family:Heebo,sans-serif;direction:ltr;text-align:left}
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> table.variations select,
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> table.variations .reset_variations{position:absolute !important;width:1px !important;height:1px !important;opacity:0 !important;pointer-events:none}
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> .pwgc-field-container{margin:0 0 12px}
/* no shipping lines on the gift card (it arrives by email) */
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> :is([data-id="10cfd71"],[data-id="890d6da"],[data-id="9fc619e"]){display:none !important}
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> .pwgc-label{display:block;font-family:Heebo,sans-serif;font-weight:500;font-size:14px;margin:0 0 4px;color:#171717}
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> :is(.pwgc-input-text,#pwgc-message){width:100%;min-height:46px;border:1px solid #BFB6A3;border-radius:4px;padding:8px 12px;font-family:Heebo,sans-serif;font-size:16px;background:#fff}
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> #pwgc-to{direction:ltr;text-align:left}
.single-product.postid-<?php echo (int) KL_GIFT_CARD_ID; ?> #pwgc-message{min-height:84px}
#pwgc-redeem-gift-card-form,#pwgc-redeem-gift-card-container{border:1px dashed #171717;border-radius:4px;padding:12px 14px;margin:12px 0;background:#fff;font-family:Heebo,sans-serif}
#pwgc-redeem-gift-card-form label,#pwgc-redeem-gift-card-container label{font-weight:700;font-size:15px;color:#171717;display:block;margin:0 0 6px}
#pwgc-redeem-form{display:flex;flex-wrap:wrap;gap:6px;align-items:stretch;margin:0}
#pwgc-redeem-form label,#pwgc-redeem-error{flex-basis:100%}
#pwgc-redeem-gift-card-number{flex:1;min-width:0;min-height:44px;border:1px solid #BFB6A3 !important;border-radius:4px !important;padding:0 12px;direction:ltr;text-align:left;font-size:16px}
#pwgc-redeem-button{margin:0 !important;min-height:44px;padding:0 16px;border:0;border-radius:4px;background:#171717;color:#fff;font-weight:700;font-family:Heebo,sans-serif;cursor:pointer}
</style>
	<?php
}, 40 );

add_action( 'wp_footer', function () {
	$on_product = is_singular( 'product' ) && (int) get_queried_object_id() === KL_GIFT_CARD_ID;
	$on_cc      = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() );
	if ( ! $on_product && ! $on_cc ) {
		return;
	}
	?>
<script id="kl-gift-card-js">
jQuery(function ($) {
	function hebrewRedeem() {
		$('label[for="pwgc-redeem-gift-card-number"]').text('יש לכם Gift Card?');
		$('#pwgc-redeem-gift-card-number').attr('placeholder', 'הקוד מהמייל');
		$('#pwgc-redeem-button').val('מימוש');
	}
	hebrewRedeem();
	$(document.body).on('updated_checkout updated_cart_totals', hebrewRedeem);

	var $sel = $('form.variations_form select[name="attribute_gift-card-amount"]');
	if (!$sel.length) { return; }
	var $chips = $('<div class="kl-gc-chips" role="group" aria-label="סכום"></div>');
	$sel.find('option').each(function () {
		var v = this.value; if (!v) { return; }
		$('<button type="button"></button>').text(v).attr('data-v', v).attr('aria-pressed', 'false').appendTo($chips);
	});
	$sel.after($chips);
	var $other = $('<div class="kl-gc-other" hidden><label for="kl_gc_amount">הסכום (₪50 עד ₪2,000)</label><input type="number" id="kl_gc_amount" name="kl_gc_amount" min="50" max="2000" step="1" inputmode="numeric" placeholder="למשל 250"></div>');
	$chips.after($other);
	function sync() {
		var cur = $sel.val();
		$chips.find('button').each(function () { $(this).attr('aria-pressed', $(this).data('v') === cur ? 'true' : 'false'); });
		var custom = cur === 'סכום אחר';
		$other.prop('hidden', !custom);
		$other.find('input').prop('required', custom);
		if (custom) { setTimeout(function () { $other.find('input').trigger('focus'); }, 50); }
	}
	$other.on('input', 'input', function () {
		var v = parseInt(this.value, 10);
		$('form.variations_form .single_variation .price').html(v ? '<span class="woocommerce-Price-amount amount">₪' + v.toLocaleString('he-IL') + '</span>' : '');
	});
	$chips.on('click', 'button', function () { $sel.val($(this).data('v')).trigger('change'); sync(); });
	$sel.on('change', sync); sync();

	$('label[for="pwgc-to"]').text('האימייל של מקבל המתנה');
	$('#pwgc-to').attr({ placeholder: 'name@example.com', inputmode: 'email', autocomplete: 'off' });
	$('label[for="pwgc-from"]').text('ממי? (השם שלכם)');
	$('#pwgc-from').attr('placeholder', 'למשל: נועה');
	$('label[for="pwgc-message"]').text('ברכה (לא חובה)');
	$('#pwgc-message').attr('placeholder', 'למשל: חג שמח! תבחר משהו שמתאים לך');
});
</script>
	<?php
}, 40 );
