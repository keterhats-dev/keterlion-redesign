<?php
/**
 * KL: פסקאות פתיחה לקטגוריות (15.12.2026, SEO שלב ב')
 * Code Snippets #40. המקור: snippets/kl-category-intro.php ב-repository.
 *
 * 1. שורת פתיחה קצרה מתחת לכותרת (H1) בעמודי הקטגוריה שברשימה. נוספת בצד השרת
 *    אחרי הווידג'ט theme-archive-title של התבנית product-archive (23976), כך שגוגל רואה אותה בלי JS.
 * 2. הבלוק .kl-about בתחתית: כותרת, הפסקה מתיאור הקטגוריה (טקסט בלבד) וכפתורי קישור. נוסף בצד השרת אחרי רשימת
 *    המוצרים (הווידג'ט woocommerce-archive-products, 11c6bb9). ווידג'ט התיאור (7284e50) מוסתר בקטגוריות האלה. האתר מסנן HTML בתיאורי קטגוריה, לכן הכותרת והקישורים כאן.
 * הטקסטים הקודמים: tools/seo/category-descriptions-before-2026-12-15.md
 */

function kl_cat_intros() {
	return array(
		218 => 'כובע Dad Cap: גזרה נמוכה, מצחייה מעוגלת ובד רך שיושב קרוב לראש. רוב הכובעים שלנו בגזרה הזאת.',
		221 => 'כובעי טמבל באקט רחבי שוליים עם רקמה: של כתרליון בצבעים שקטים, ושל Goorin Bros עם החיות.',
		262 => 'כובע צמר (כובע גרב) עם רקמת כתרליון, לימים הקרים.',
		72  => 'כובעי בייסבול עם מצחייה מעוגלת ורקמה, בעיצוב ישראלי: חביבי, מגן דוד, Piece Of God ועוד.',
		768 => 'חולצות טי, חולצות שרוול ארוך ופוטרים של כתרליון, וגם חולצה ופוטר בעיצוב אישי.',
	);
}

/* הבלוק בתחתית: כותרת וקישורים. הפסקה עצמה היא תיאור הקטגוריה (טקסט בלבד, כי האתר מסנן HTML בתיאורים). */
function kl_cat_about() {
	$dad    = array( 'דד קאפ', '/product-category/סוג-כובע/dad-cap/' );
	$base   = array( 'כובע בייסבול', '/product-category/סוג-כובע/מצחיה-מעוגלת-כובע-בייסבול/' );
	$snap   = array( 'כובע סנאפבק', '/product-category/סוג-כובע/כובע-מצחייה-שטוחה/' );
	$sweat  = array( 'פוטרים', '/product-category/shirts/sweatshirts/' );
	$hats   = array( 'כובעים', '/product-category/סוג-כובע/' );
	$custom = array( 'כובע בעיצוב אישי, גם כובע אחד', '/product/customize/' );
	$shirt  = array( 'חולצה בעיצוב אישי', '/product/custom-shirt/' );
	return array(
		218 => array( 'מה זה כובע Dad Cap', array( $base, $snap ), $custom ),
		221 => array( 'כובע טמבל, באקט, איך שתקראו לו', array( $dad, $base ), $custom ),
		262 => array( 'כובע צמר לחורף', array( $sweat, $dad ), $custom ),
		72  => array( 'כובע בייסבול עם אמירה', array( $dad, $snap ), $custom ),
		768 => array( 'הביגוד של כתרליון', array( $hats ), $shirt ),
	);
}

add_filter( 'elementor/widget/render_content', function ( $content, $widget ) {
	if ( is_admin() || ! function_exists( 'is_product_category' ) || ! is_product_category() ) { return $content; }
	$term = get_queried_object();
	if ( ! $term || empty( $term->term_id ) ) { return $content; }
	$name = $widget->get_name();
	if ( 'theme-archive-title' === $name ) {
		$intros = kl_cat_intros();
		if ( empty( $intros[ $term->term_id ] ) ) { return $content; }
		return $content . '<p class="kl-intro">' . esc_html( $intros[ $term->term_id ] ) . '</p>';
	}
	if ( 'woocommerce-archive-products' === $name ) {
		return $content . kl_cat_about_html( $term->term_id );
	}
	return $content;
}, 10, 2 );

/* התוכן הפנימי של הבלוק (כותרת, פסקה, קישורים), או מחרוזת ריקה לקטגוריה שאין לה טקסט */
function kl_cat_about_inner( $term_id ) {
	$about = kl_cat_about();
	if ( empty( $about[ $term_id ] ) ) { return ''; }
	list( $h2, $links, $cta ) = $about[ $term_id ];
	$a = '';
	foreach ( $links as $l ) { $a .= '<a href="' . esc_url( home_url( $l[1] ) ) . '">' . esc_html( $l[0] ) . '</a>'; }
	$a .= '<a class="kl-cta" href="' . esc_url( home_url( $cta[1] ) ) . '">' . esc_html( $cta[0] ) . '</a>';
	return '<h2>' . esc_html( $h2 ) . '</h2><p>' . esc_html( wp_strip_all_tags( term_description( $term_id, 'product_cat' ) ) ) . '</p><p class="kl-links">' . $a . '</p>';
}
function kl_cat_about_html( $term_id ) {
	$in = kl_cat_about_inner( $term_id );
	return $in ? '<div class="kl-about">' . $in . '</div>' : '';
}

/* 15.12: סינון הכובעים (kl-hat-filters) מחליף סוג כובע בלי לטעון את העמוד מחדש (history.pushState).
   כאן מחליפים גם את שורת הפתיחה ואת הבלוק לפי הכתובת החדשה, ומסתירים אותם כשאין טקסט (כל הכובעים, סוג + קולקציה). */
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_product_category' ) || ! is_product_category() ) { return; }
	$map = array();
	foreach ( kl_cat_intros() as $id => $intro ) {
		$t = get_term( $id, 'product_cat' );
		if ( ! $t || is_wp_error( $t ) ) { continue; }
		$map[ urldecode( $t->slug ) ] = array( 'i' => $intro, 'a' => kl_cat_about_inner( $id ) );
	}
	/* 15.12: הפירורים ושם הלשונית אחרי החלפה בסינון. לכל סוג כובע (203 וילדיו): השם כמו בפירורים של השרת,
	   ושם הלשונית כמו בשרת: הכותרת מ-Rank Math אם נכתבה, אחרת "שם , כתרליון, KETERLION" */
	$hats = array();
	$root = get_term( 203, 'product_cat' );
	$kids = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 203, 'hide_empty' => false ) );
	foreach ( array_merge( ( $root && ! is_wp_error( $root ) ) ? array( $root ) : array(), is_array( $kids ) ? $kids : array() ) as $t ) {
		$rt = get_term_meta( $t->term_id, 'rank_math_title', true );
		$hats[ urldecode( $t->slug ) ] = array(
			'n' => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
			't' => ( $rt && false === strpos( $rt, '%' ) ) ? $rt : html_entity_decode( $t->name . ' , ' . get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		);
	}
	$root_url  = ( $root && ! is_wp_error( $root ) ) ? get_term_link( $root ) : '';
	$root_name = ( $root && ! is_wp_error( $root ) ) ? html_entity_decode( $root->name, ENT_QUOTES, 'UTF-8' ) : '';
	?>
<script id="kl-category-intro-js">
(function(){
var M=<?php echo wp_json_encode( $map ); ?>, T=<?php echo wp_json_encode( $hats ); ?>, RU=<?php echo wp_json_encode( is_wp_error( $root_url ) ? '' : $root_url ); ?>, RN=<?php echo wp_json_encode( $root_name ); ?>;
function el(sel,parentSel,tag,cls){ var e=document.querySelector(sel); if(e) return e; var p=document.querySelector(parentSel); if(!p) return null; e=document.createElement(tag); e.className=cls; p.appendChild(e); return e; }
function crumbs(s){
  var nav=document.querySelector('.woocommerce-breadcrumb'), home=nav&&nav.querySelector('a'); if(!nav||!home||!RU||!(s in T||s.indexOf('+')>0)) return;
  var sep=' / ', h=home.cloneNode(true); nav.textContent=''; nav.appendChild(h);
  if(T[s]&&decodeURIComponent(RU).replace(/\/$/,'').split('/').pop()===s){ nav.appendChild(document.createTextNode(sep+RN)); return; }
  var r=document.createElement('a'); r.href=RU; r.textContent=RN; nav.appendChild(document.createTextNode(sep)); nav.appendChild(r);
  var h1=document.querySelector('h1'); nav.appendChild(document.createTextNode(sep+(T[s]?T[s].n:(h1?h1.textContent:''))));
}
function apply(){
  var s=decodeURIComponent(location.pathname).split('/').filter(Boolean), last=s[s.length-1]||'', d=M[last]||null;
  var i=el('.kl-intro','.elementor-widget-theme-archive-title .elementor-widget-container, .elementor-widget-theme-archive-title','p','kl-intro');
  if(i){ i.textContent=d?d.i:''; i.hidden=!d; }
  var a=el('.kl-about','.elementor-element-11c6bb9 .elementor-widget-container, .elementor-element-11c6bb9','div','kl-about');
  if(a){ a.innerHTML=d?d.a:''; a.hidden=!d; }
  crumbs(last);
  var h1=document.querySelector('h1');
  if(T[last]) document.title=T[last].t; else if(last.indexOf('+')>0&&h1) document.title=h1.textContent+' | כתרליון';
}
var push=history.pushState; history.pushState=function(){ var r=push.apply(this,arguments); try{ apply(); }catch(e){} return r; };
})();
</script>
	<?php
} );

add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_product_category' ) || ! is_product_category() ) { return; }
	?>
<style id="kl-category-intro">
body:is(.term-218,.term-221,.term-262,.term-72,.term-768) .elementor-widget-woocommerce-archive-description{display:none !important}
.kl-intro{font-family:Heebo,sans-serif;color:#6B6B69;font-size:16px;line-height:1.55;max-width:640px;margin:6px 0 0}
.kl-about{font-family:Heebo,sans-serif;border-top:1px solid #DDD3BD;margin-top:40px;padding:32px 0 44px;text-align:right}
.kl-about h2{font-family:Heebo,sans-serif;font-weight:900;font-size:26px;line-height:1.15;margin:0 0 10px;color:#171717}
.kl-about h2::after{content:".";color:#AE8E42}
.kl-about p{font-size:16px;line-height:1.65;color:#171717;max-width:720px;margin:0 0 16px}
.kl-about p.kl-links{display:flex;flex-wrap:wrap;gap:8px;margin:0;max-width:none}
.kl-about p.kl-links a{font-weight:500;font-size:14px;line-height:1.3;border:1px solid #171717;border-radius:4px;padding:9px 16px;color:#171717;background:#fff;text-decoration:none}
.kl-about p.kl-links a:hover{background:#171717;color:#fff}
.kl-about p.kl-links a.kl-cta{background:#171717;color:#fff}
.kl-about p.kl-links br{display:none}
@media(max-width:767px){.kl-intro{font-size:15px}.kl-about{margin-top:28px;padding:26px 0 34px}.kl-about h2{font-size:22px}.kl-about p{font-size:15px}}
</style>
	<?php
} );
