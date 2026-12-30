<?php
/**
 * KL: פינוקים לחורף, באנרים (30.12.2026, המשתמש: "כן, לבנות"). הדמיה: mockups/winter-deals/site-banners.html
 * Code Snippet, "Run everywhere". כיבוי ה-snippet מסיר הכול. הפס העליון נמצא ב-kl-bundle-deal-winter.php.
 *
 * 1. דף הבית: אזור עם ארבעת הזוגות, לפני "כל סוגי הכובעים" (0bc64e3). נוסף בצד השרת, כדי שגוגל יקרא אותו.
 * 2. עמודי ביגוד, פוטרים ושרוול ארוך: פס מחירים מעל רשימת המוצרים.
 * מופיע רק כשהמבצע באמת פעיל: פוטר עולה ₪219, ולפני 28.2.2027 23:59. ב-staging אין מוצרי חורף, ולכן שם הוא תמיד מוצג.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

function kl_wb_on() {
	if ( time() > strtotime( '2027-02-28 23:59:59 Asia/Jerusalem' ) ) {
		return false;
	}
	if ( false !== strpos( home_url(), '/staging' ) ) {
		return true;
	}
	$p = function_exists( 'wc_get_product' ) ? wc_get_product( 25644 ) : null;
	return $p && 219.0 === (float) $p->get_price();
}

function kl_wb_home() {
	$up   = 'https://keterlion.com/wp-content/uploads/2026/11/';
	$sw   = home_url( '/product-category/shirts/sweatshirts/' );
	$ls   = home_url( '/product-category/shirts/long-sleeve/' );
	$all  = home_url( '/product-category/shirts/' );
	$rows = array(
		array( 'פוטר + כובע', 299, 368, $sw, 'sweat-grn-2-print.jpg', 'פוטר כתרליון ירוק', 'kl-card-22251.jpg', 'כובע כתרליון ירוק וכתום' ),
		array( '2 פוטרים', 369, 438, $sw, 'sweat-brn-2-print.jpg', 'פוטר כתרליון חום', 'sweat-gry-2-print.jpg', 'פוטר כתרליון אפור' ),
		array( '2 חולצות ארוכות', 299, 338, $ls, 'ls-blk-1-front.jpg', 'חולצה ארוכה שחורה', 'ls-bge-1-front.jpg', 'חולצה ארוכה בז׳' ),
		array( 'פוטר + חולצה ארוכה', 329, 388, $all, 'sweat-blk-2-print.jpg', 'פוטר כתרליון שחור', 'ls-wht-1-front.jpg', 'חולצה ארוכה לבנה' ),
	);
	$h = '';
	foreach ( $rows as $i => $r ) {
		$img = '';
		foreach ( array( array( $r[4], $r[5] ), array( $r[6], $r[7] ) ) as $m ) {
			$img .= '<img src="' . esc_url( $up . str_replace( '.jpg', '-300x300.jpg', $m[0] ) ) . '" alt="' . esc_attr( $m[1] ) . '" width="300" height="300" loading="lazy">';
		}
		$h .= '<a href="' . esc_url( $r[3] ) . '"><span class="kl-wb-im">' . $img . '</span><span class="kl-wb-n">' . $r[0] . '</span><span class="kl-wb-p">₪' . $r[1] . '<small>במקום ₪' . $r[2] . '</small></span></a>';
	}
	return '<section class="kl-wb" data-kl-winter><div class="kl-wb-h"><div><span class="kl-wb-k">עד 28.2</span><h2>פינוקים לחורף<i>.</i></h2><p>פוטר ₪219 · חולצה ארוכה ₪169. בזוגות יוצא פחות, וההנחה נכנסת לבד בסל.</p></div><a class="kl-wb-b" href="' . esc_url( $all ) . '">לכל הביגוד ←</a></div><div class="kl-wb-g">' . $h . '</div><a class="kl-wb-b kl-wb-bm" href="' . esc_url( $all ) . '">לכל הביגוד ←</a></section>';
}

add_filter( 'elementor/frontend/the_content', function ( $html ) {
	if ( is_admin() || ! is_front_page() || false !== strpos( $html, 'data-kl-winter' ) || ! kl_wb_on() ) {
		return $html;
	}
	return preg_replace_callback( '/<section\b[^>]*data-id="0bc64e3"/', function ( $m ) {
		return kl_wb_home() . $m[0];
	}, $html, 1 );
}, 50 );

add_filter( 'elementor/widget/render_content', function ( $html, $widget ) {
	if ( 'woocommerce-archive-products' !== $widget->get_name() || ! is_product_category( array( 'shirts', 'sweatshirts', 'long-sleeve' ) ) || ! kl_wb_on() ) {
		return $html;
	}
	return '<div class="kl-ws" data-kl-winter><span><b>פינוקים לחורף<i>.</i></b> עד 28.2</span><span>2 פוטרים <b>₪369</b></span><span>2 ארוכות <b>₪299</b></span><span>פוטר + ארוכה <b>₪329</b></span><span>פוטר + כובע <b>₪299</b></span></div>' . $html;
}, 5, 2 );

add_action( 'wp_head', function () {
	if ( ! ( is_front_page() || is_product_category( array( 'shirts', 'sweatshirts', 'long-sleeve' ) ) ) || ! kl_wb_on() ) {
		return;
	}
	?>
<style id="kl-wb-css">
html body .kl-wb{padding:44px 40px;border-bottom:1px solid #DDD3BD;background:#fff;color:#171717;font-family:Heebo,sans-serif;direction:rtl;width:100%}
html body .kl-wb i,html body .kl-ws i{font-style:normal;color:#AE8E42}
html body .kl-wb-h{display:flex;justify-content:space-between;align-items:flex-end;gap:24px;margin-bottom:26px}
html body .kl-wb-k{font-size:15px;display:flex;align-items:center;gap:12px;margin-bottom:10px}
html body .kl-wb-k:before{content:"";width:28px;height:3px;background:#AE8E42}
html body .kl-wb h2{margin:0;font:900 60px/1 Heebo,sans-serif;letter-spacing:-2px;color:#171717}
html body .kl-wb p{margin:10px 0 0;font-size:17px;line-height:1.5;color:#6B6B69}
html body .kl-wb a.kl-wb-b{background:#171717;color:#fff;border-radius:4px;padding:14px 24px;font-weight:500;font-size:16px;white-space:nowrap;text-align:center;text-decoration:none}
html body .kl-wb a.kl-wb-bm{display:none}
html body .kl-wb-g{display:grid;grid-template-columns:repeat(4,1fr);gap:1px;background:#DDD3BD;border:1px solid #DDD3BD}
html body .kl-wb-g a{background:#fff;padding:14px 18px 18px;color:#171717;text-decoration:none;display:block;min-width:0}
html body .kl-wb-im{display:flex;margin-bottom:8px}
html body .kl-wb-im img{width:50%;height:auto;aspect-ratio:1;object-fit:contain;display:block}
html body .kl-wb-n{display:block;font-size:17px;font-weight:500;line-height:1.4}
html body .kl-wb-p{display:block;font-weight:900;font-size:38px;line-height:1.1;letter-spacing:-1px}
html body .kl-wb-p small{font-weight:400;font-size:15px;color:#6B6B69;letter-spacing:0;margin-right:8px}
html body .kl-ws{display:flex;flex-wrap:wrap;justify-content:space-between;gap:6px 20px;border:1px solid #DDD3BD;padding:14px 18px;margin:0 0 20px;font:400 16px/1.5 Heebo,sans-serif;color:#171717;direction:rtl}
html body .kl-ws b{font-weight:900}
@media(max-width:900px){html body .kl-wb-g{grid-template-columns:1fr 1fr}}
@media(max-width:767px){html body .kl-wb{padding:30px 16px}html body .kl-wb h2{font-size:46px}html body .kl-wb-h{display:block;margin-bottom:20px}html body .kl-wb-h .kl-wb-b{display:none}html body .kl-wb a.kl-wb-bm{display:block;margin-top:16px}html body .kl-wb-g a{padding:8px 12px 14px}html body .kl-wb-n{font-size:15px}html body .kl-wb-p{font-size:30px}html body .kl-wb-p small{display:block;margin:2px 0 0}html body .kl-ws{display:grid;grid-template-columns:1fr 1fr;font-size:15px;padding:12px 14px}html body .kl-ws span:first-child{grid-column:1/-1}}
</style>
<script id="kl-wb-end">/* עמוד שנשאר במטמון אחרי סוף המבצע */
if(Date.now()>Date.parse('2027-02-28T23:59:59+02:00')){document.write('<style>[data-kl-winter]{display:none!important}</style>')}</script>
	<?php
}, 31 );
