<?php
/**
 * KL: מדידת לחיצות וואטסאפ ו"צור קשר" ב-Google Ads (22.12.2026)
 *
 * The old Tag Manager container (GTM-N3CPWJ4) fires these two Google Ads
 * conversions only on the OLD site's markup: a click on an element with the
 * class "fab fa-whatsapp", and a click on the text "Contact us". The new site
 * (live since 2.11.2026) has neither, so both actions show "הגדרה לא תקינה".
 * Last recorded WhatsApp conversion: 27.2.2026.
 *
 * This sends the same two conversions from the new site's real links:
 *  - Whatsapp Click        -> any link to wa.me / api.whatsapp.com / whatsapp://
 *  - Click Contact Button  -> a link to /contact/ or a tel: link
 *
 * Conversion account: AW-10964767108 (the one the actions belong to).
 * Front end only, live site only (never on /staging/).
 */

add_action( 'wp_footer', function () {
	if ( is_admin() ) {
		return;
	}
	if ( strpos( home_url(), '/staging' ) !== false ) {
		return;
	}
	?>
<script id="kl-ads-click-conversions">
(function () {
	var AW = 'AW-10964767108';
	var LABEL_WA = 'AW-10964767108/9ALWCNb7sa8ZEISjtOwo';
	var LABEL_CONTACT = 'AW-10964767108/PdLHCNP7sa8ZEISjtOwo';
	window.dataLayer = window.dataLayer || [];
	function g() { window.dataLayer.push(arguments); }
	if (typeof window.gtag !== 'function') { window.gtag = g; }
	window.gtag('config', AW, { send_page_view: false });

	function kind(a) {
		var h = (a.getAttribute('href') || '').toLowerCase();
		if (/wa\.me\/|api\.whatsapp\.com|^whatsapp:/.test(h)) { return 'wa'; }
		if (/^tel:/.test(h) || /\/contact\/?(\?|#|$)/.test(h)) { return 'contact'; }
		return '';
	}

	document.addEventListener('click', function (e) {
		var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
		if (!a) { return; }
		var k = kind(a);
		if (!k) { return; }
		window.gtag('event', 'conversion', {
			send_to: k === 'wa' ? LABEL_WA : LABEL_CONTACT,
			transport_type: 'beacon'
		});
	}, true);
})();
</script>
	<?php
}, 99 );
