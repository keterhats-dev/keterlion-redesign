<?php
/**
 * KL: זיהוי אורח ב-Flashy כבר בקופה (עגלה נטושה, טיוטה 22.12.2026, עוד לא באתר)
 *
 * Why: the Flashy plugin calls setCustomer only for logged-in users. Most buyers
 * check out as guests, so a guest who types an email and leaves before paying is
 * anonymous to Flashy, and the abandoned-cart flow (69084) never reaches them
 * (23 entered since 9.11, 0 sales).
 *
 * What: on the checkout page, once the email field holds a valid address AND the
 * Flashy newsletter box ("רוצה לקבל דרופים והטבות") is ticked, tell Flashy who
 * this visitor is: flashy('setCustomer', {email}) so the cart that Flashy already
 * tracks (UpdateCart via the flashy_cart cookie) belongs to that contact, and
 * flashy.contacts.create(...) so a new address becomes a contact on the main list.
 * Without the tick nothing is sent (decision 16.12: email from checkout goes to
 * Flashy only with consent).
 *
 * Runs once per address. Not on staging.
 */
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
		return;
	}
	if ( strpos( home_url(), '/staging' ) !== false && ! defined( 'KL_FLASHY_ID_ON_STAGING' ) ) {
		return;
	}
	?>
<script id="kl-flashy-checkout-identify">
(function () {
	var sent = {};
	function consentBox() {
		var boxes = document.querySelectorAll('form.checkout input[type=checkbox]');
		for (var i = 0; i < boxes.length; i++) {
			var b = boxes[i];
			var label = b.closest('label') || document.querySelector('label[for="' + b.id + '"]');
			var txt = ((label && label.textContent) || '') + ' ' + (b.name || '') + ' ' + (b.id || '');
			if (/flashy|דרופים|הטבות|newsletter/i.test(txt)) { return b; }
		}
		return null;
	}
	function tryIdentify() {
		var f = document.getElementById('billing_email');
		var box = consentBox();
		if (!f || !box || !box.checked) { return; }
		var email = (f.value || '').trim().toLowerCase();
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email) || sent[email]) { return; }
		if (typeof window.flashy !== 'function') { return; }
		sent[email] = true;
		var first = (document.getElementById('billing_first_name') || {}).value || '';
		var phone = (document.getElementById('billing_phone') || {}).value || '';
		window.flashy('setCustomer', { email: email });
		try {
			if (window.flashy.contacts && window.flashy.contacts.create) {
				var c = { email: email };
				if (first) { c.first_name = first; }
				if (phone) { c.phone = phone; }
				window.flashy.contacts.create(c).catch(function () {});
			}
		} catch (e) {}
	}
	document.addEventListener('change', function (e) {
		var t = e.target;
		if (t && (t.id === 'billing_email' || t.type === 'checkbox')) { tryIdentify(); }
	}, true);
	document.addEventListener('focusout', function (e) {
		if (e.target && e.target.id === 'billing_email') { tryIdentify(); }
	}, true);
})();
</script>
	<?php
}, 99 );
