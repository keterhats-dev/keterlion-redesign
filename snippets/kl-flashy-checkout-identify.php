<?php
/**
 * KL: guest identification in Flashy at checkout (abandoned cart, 24.12.2026)
 * The Flashy plugin calls setCustomer only for logged-in users, so a guest who types an
 * email and leaves is anonymous and the abandoned-cart flow (69084) never reaches them.
 * Once the email is valid AND the Flashy newsletter box is ticked, add the contact to Main List (27.12.2026).
 * Without the tick nothing is sent (decision 16.12.2026). Once per address. Not on staging.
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
		var c = { email: email };
		if (first) { c.first_name = first; }
		if (phone) { c.phone = phone; }
		/* Main List (22684) = "approved marketing"; without it flow 69084 skips the contact.
		   Flashy creates the contact first and only then sends the stored cart events. */
		function onlyIdentify() { window.flashy('setCustomer', { email: email }); }
		try {
			window.flashy.contacts.createOrUpdate(c, 22684).catch(onlyIdentify);
		} catch (e) { onlyIdentify(); }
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
