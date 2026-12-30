<?php
/* KL: עמוד מוצר 2026 (הדמיה מ-21.12.2026, mockups/product-page-2026/)
   - שם קצר בכותרת, ומתחתיו שורה של גזרה וצבע. השם המלא נשאר ב-<title> ובגוגל
     שם קצר ידני: שדה מותאם _kl_short_name במוצר. בלי השדה: מה שלפני הפסיק הראשון, בלי "כובע"
   - תיאור קצר: הפסקה הראשונה היא "הסיפור". שורות "תווית: ערך" הופכות לטבלת "פרטים"
   - בטלפון: גלריה בלי מסגרת ובלי תמונות קטנות, עם נקודות. מבצע הכמות בשורה אחת, ולחיצה עליו קובעת כמות.
     הטופס כבר לא דבוק למטה, ובמקומו פס נמוך (שם, מחיר, כפתור) שמופיע רק כשהכפתור הראשי יוצא מהמסך
   - מידות (חולצות): כפתורים במקום רשימה נפתחת
   - תיבת העיצוב האישי: נוסח של חולצה בעמודי ביגוד */

function kl_pp_short_name( $p ) {
	$s = trim( (string) get_post_meta( $p->get_id(), '_kl_short_name', true ) );
	if ( $s !== '' ) { return $s; }
	$name  = $p->get_name();
	$first = trim( explode( ',', $name )[0] );
	$first = preg_replace( '/^כובע\s+/u', '', $first );
	$first = preg_replace( '/^[\s\'"׳״]+|[\s\'"׳״]+$/u', '', $first );
	/* English-only names come in lower case ("piece of god"): title case, small words stay small */
	if ( $first !== '' && ! preg_match( '/\p{Hebrew}/u', $first ) && $first === strtolower( $first ) ) {
		$w = explode( ' ', $first );
		foreach ( $w as $i => $x ) { $w[ $i ] = ( $i > 0 && in_array( $x, array( 'of', 'a', 'an', 'the', 'and' ), true ) ) ? $x : ucfirst( $x ); }
		$first = implode( ' ', $w );
	}
	return $first !== '' ? $first : $name;
}
function kl_pp_sub( $p ) {
	$parts = array_map( 'trim', explode( ',', $p->get_name() ) );
	array_shift( $parts );
	$parts = array_filter( $parts );
	/* the word "כובע" left the big line, so it opens the small one: every search word stays in the H1 */
	if ( preg_match( '/^\s*כובע\s/u', $p->get_name() ) ) { array_unshift( $parts, 'כובע' ); }
	return implode( ' · ', $parts );
}
function kl_pp_is_hat( $p ) {
	return has_term( array( 218, 72, 91, 221, 769, 739, 766, 220 ), 'product_cat', $p->get_id() );
}

add_filter( 'elementor/widget/render_content', function ( $content, $widget ) {
	if ( ! is_product() ) { return $content; }
	$p = wc_get_product( get_queried_object_id() );
	if ( ! $p ) { return $content; }
	$name = $widget->get_name();
	if ( $name === 'woocommerce-product-title' ) {
		$full  = esc_html( $p->get_name() );
		$short = esc_html( kl_pp_short_name( $p ) );
		$sub   = kl_pp_sub( $p );
		/* one H1 with all the words (SEO), shown as a big short name and a small line under it */
		$h1 = '<span class="kl-pp-main">' . $short . '</span>' . ( $sub ? '<span class="kl-pp-sub">' . esc_html( $sub ) . '</span>' : '' );
		/* replace the whole inside of the H1: the printed name can differ from get_name() (it's → it&#8217;s) */
		$content = preg_replace_callback( '/(<h1[^>]*>)(.*?)(<\/h1>)/s', function ( $m ) use ( $h1 ) { return $m[1] . $h1 . $m[3]; }, $content, 1 );
	}
	if ( $name === 'woocommerce-product-price' && kl_pp_is_hat( $p ) && $p->is_in_stock() ) {
		$content .= '<div class="kl-pp-stock">במלאי · נרקם אצלנו ונשלח תוך 2 ימי עסקים</div>';
	}
	return $content;
}, 10, 2 );

/* תיאור קצר: סיפור + טבלת פרטים */
add_filter( 'woocommerce_short_description', function ( $html ) {
	if ( ! is_product() || trim( wp_strip_all_tags( $html ) ) === '' ) { return $html; }
	$text  = preg_replace( '/<br\s*\/?>/i', "\n", $html );
	$text  = preg_replace( '/<\/(p|li|div)>/i', "\n", $text );
	$lines = array_values( array_filter( array_map( function ( $l ) { return trim( html_entity_decode( wp_strip_all_tags( $l ) ) ); }, explode( "\n", $text ) ) ) );
	if ( ! $lines ) { return $html; }
	$story = array(); $rows = array(); $notes = array();
	foreach ( $lines as $i => $l ) {
		if ( preg_match( '/^([^:]{2,18}):\s*(.+)$/u', $l, $m ) && ! preg_match( '/^https?/', $m[1] ) ) { $rows[] = array( $m[1], $m[2] ); }
		elseif ( ! $rows && $i < 3 ) { $story[] = $l; }
		else { $notes[] = $l; }
	}
	if ( ! $rows ) { return $html; }
	$o = '<div class="kl-pp-desc">';
	if ( $story ) { $o .= '<div class="kl-pp-h">הסיפור</div><p class="kl-pp-story">' . esc_html( implode( ' ', $story ) ) . '</p><div class="kl-pp-from">מתוך ספר הרקמות של כתרליון</div>'; }
	$o .= '<details class="kl-pp-acc"><summary class="kl-pp-h">פרטים</summary><dl class="kl-pp-dl">'; // the owner, 22.12: details fold open, so the offers sit higher
	foreach ( $rows as $r ) { $o .= '<dt>' . esc_html( $r[0] ) . '</dt><dd>' . esc_html( $r[1] ) . '</dd>'; }
	$o .= '</dl>';
	if ( $notes ) { $o .= '<ul class="kl-pp-notes"><li>' . implode( '</li><li>', array_map( 'esc_html', $notes ) ) . '</li></ul>'; }
	$o .= '</details>';
	return $o . '</div>';
}, 20 );

add_action( 'wp_head', function () {
	if ( ! is_product() ) { return; } ?>
<style id="kl-pp-css">
.kl-pp-main{display:block}
.kl-pp-sub{display:block;font-family:Heebo,sans-serif;font-size:15px!important;color:#6B6B69;margin-top:6px;font-weight:400!important;line-height:1.4!important;letter-spacing:0}
.kl-pp-stock{font-size:13px;color:#6B6B69;margin-top:6px;display:flex;align-items:center;gap:6px}
.kl-pp-stock:before{content:"";width:7px;height:7px;border-radius:50%;background:#2e7d32;flex:0 0 7px}
.kl-pp-desc{font-family:Heebo,sans-serif;color:#171717}
.kl-pp-h{font-weight:500;font-size:16px;margin:16px 0 6px;padding-top:14px;border-top:1px solid #DDD3BD}
.kl-pp-story{font-size:16px;line-height:1.6;margin:0}
.kl-pp-from{font-size:12px;color:#6B6B69;margin-top:4px}
.kl-pp-dl{display:grid;grid-template-columns:110px 1fr;row-gap:7px;font-size:14px;margin:0}
.kl-pp-dl dt{color:#6B6B69;font-weight:400}.kl-pp-dl dd{margin:0}
.kl-pp-notes{list-style:none;padding:0;margin:10px 0 0;font-size:13px;color:#6B6B69}
.kl-pp-acc>summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:center}.kl-pp-acc>summary::-webkit-details-marker{display:none}.kl-pp-acc>summary:after{content:"+";font-size:22px;font-weight:300;line-height:1}.kl-pp-acc[open]>summary:after{content:"−"}.kl-pp-acc[open]{padding-bottom:6px}
.kl-pp-sizes{display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 8px}
.kl-pp-sizes button{min-width:48px;height:40px;border:1px solid #cfcfcf;border-radius:4px;background:#fff;color:#171717;font:500 14px Heebo,sans-serif;cursor:pointer;padding:0 10px}
.kl-pp-sizes button.on{border-color:#171717;background:#171717;color:#fff}
.kl-pp-sizes button:disabled{opacity:.35;text-decoration:line-through;cursor:default}
.kl-pp-hide-select,html body form.cart .variations select.kl-pp-hide-select,html body .elementor-widget-woocommerce-product-add-to-cart .variations select.kl-pp-hide-select{display:none!important}
.kl-bd-t span{cursor:pointer}
.kl-bd-t span.on{background:#171717;color:#fff;border-color:#171717!important}
.kl-pp-sticky{display:none}
@media (max-width:767px){
  body.single-product .elementor-widget-woocommerce-breadcrumb{display:none}
  body.single-product .woocommerce-product-gallery .flex-viewport,body.single-product .woocommerce-product-gallery__wrapper,body.single-product .woocommerce-product-gallery__image,body.single-product .woocommerce-product-gallery img{border:0!important;box-shadow:none!important}
  body.single-product .woocommerce-product-gallery .flex-control-thumbs{display:none!important}
  .kl-pp-dots{display:flex;justify-content:center;gap:6px;margin:8px 0 0}
  .kl-pp-dots i{width:6px;height:6px;border-radius:50%;background:#cfcfcf}
  .kl-pp-dots i.on{background:#171717}
  body.single-product .elementor-widget-woocommerce-product-title .product_title{font-size:28px!important;line-height:1.1!important;font-weight:900!important}
  html body.single-product .elementor-widget-woocommerce-product-add-to-cart{position:static!important;bottom:auto!important;left:auto!important;right:auto!important;transform:none!important;box-shadow:none!important;padding:0!important;background:transparent!important;z-index:auto!important;width:auto!important}
  html body .kl-bd{display:flex;align-items:center;gap:8px;border:0;border-top:1px solid #DDD3BD;border-bottom:1px solid #DDD3BD;border-radius:0;padding:10px 0;max-width:none}
  html body .kl-bd b{font-size:13px;font-weight:500;white-space:nowrap}
  html body .elementor .kl-bd b,html body form.cart .kl-bd b,html body .kl-bd > b{font-size:0!important}
  html body .kl-bd > b:before{content:"מבצע כמות";font-size:13px!important}
  html body .kl-bd-t{flex:1;margin:0}
  html body .kl-bd-t span{font-size:13px;padding:6px 2px;white-space:nowrap}
  html body .kl-bd small{display:none}
  .kl-pp-sticky{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:9990;background:#fff;border-top:1px solid #DDD3BD;padding:8px 12px calc(8px + env(safe-area-inset-bottom));align-items:center;gap:10px;transform:translateY(110%);transition:transform .25s;font-family:Heebo,sans-serif}
  .kl-pp-sticky.show{transform:none}
  .kl-pp-sticky img{width:44px;height:44px;object-fit:contain}
  .kl-pp-sticky .t{flex:1;line-height:1.2;min-width:0}
  .kl-pp-sticky .t b{display:block;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .kl-pp-sticky .t span{font-size:13px;color:#6B6B69}
  .kl-pp-sticky button{flex:0 0 140px;height:44px;background:#171717;color:#fff;border:0;border-radius:4px;font:700 15px Heebo,sans-serif}
  body.single-product .pojo-a11y-toolbar-right{bottom:76px!important;top:auto!important}
}
</style>
<?php }, 99 );

add_action( 'wp_footer', function () {
	if ( ! is_product() ) { return; }
	$p = wc_get_product( get_queried_object_id() );
	if ( ! $p ) { return; }
	$apparel = has_term( array( 768, 777, 823, 822 ), 'product_cat', $p->get_id() );
	$img = wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' );
	$data = array(
		'name'    => kl_pp_short_name( $p ),
		'price'   => '₪' . wc_format_decimal( $p->get_price(), 0 ),
		'img'     => $img ? $img : '',
		'apparel' => $apparel,
	); ?>
<script id="kl-pp-js">
(function(){
var D=<?php echo wp_json_encode( $data ); ?>;
function ready(f){document.readyState!=='loading'?f():document.addEventListener('DOMContentLoaded',f)}
ready(function(){
  var form=document.querySelector('form.cart'); if(!form) return;
  var qty=form.querySelector('input.qty'); var btn=form.querySelector('.single_add_to_cart_button');
  /* deal chips set quantity */
  var chips=[].slice.call(document.querySelectorAll('.kl-bd-t span'));
  function mark(){var q=qty?parseInt(qty.value||'1',10):1;chips.forEach(function(c,i){c.classList.toggle('on',i===Math.min(q,3)-1)});upd()}
  chips.forEach(function(c,i){c.addEventListener('click',function(){if(!qty)return;qty.value=i+1;qty.dispatchEvent(new Event('change',{bubbles:true}));jQuery&&jQuery(qty).trigger('change');mark()})});
  if(qty){qty.addEventListener('change',mark);qty.addEventListener('input',mark)}
  /* sizes as buttons */
  [].forEach.call(form.querySelectorAll('.variations select'),function(sel){
    if(sel.name==='attribute_gift-card-amount') return; /* the gift card has its own amount buttons (kl-gift-card.php) */
    var wrap=document.createElement('div');wrap.className='kl-pp-sizes';
    function build(){wrap.innerHTML='';[].forEach.call(sel.options,function(o){if(!o.value)return;var b=document.createElement('button');b.type='button';b.textContent=o.text;b.disabled=o.disabled;if(sel.value===o.value)b.className='on';b.onclick=function(){sel.value=(sel.value===o.value)?'':o.value;sel.dispatchEvent(new Event('change',{bubbles:true}));if(window.jQuery)jQuery(sel).trigger('change');build()};wrap.appendChild(b)})}
    sel.classList.add('kl-pp-hide-select');sel.parentNode.insertBefore(wrap,sel);build();
    if(window.jQuery){jQuery(form).on('woocommerce_update_variation_values reset_data',function(){setTimeout(build,0)})}
  });
  /* custom-design box wording on apparel pages */
  if(D.apparel){var w=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT,null),n;while((n=w.nextNode())){if(/רוצים כובע עם טקסט משלכם\?/.test(n.nodeValue))n.nodeValue=n.nodeValue.replace('רוצים כובע עם טקסט משלכם?','רוצים חולצה עם טקסט משלכם?');if(/גם כובע אחד/.test(n.nodeValue))n.nodeValue=n.nodeValue.replace('גם כובע אחד','גם חולצה אחת')}}
  if(window.matchMedia('(max-width:767px)').matches===false) return;
  /* gallery dots */
  var gal=document.querySelector('.woocommerce-product-gallery');
  if(gal){var slides=gal.querySelectorAll('.woocommerce-product-gallery__image');if(slides.length>1){var dots=document.createElement('div');dots.className='kl-pp-dots';for(var i=0;i<slides.length;i++)dots.appendChild(document.createElement('i'));gal.appendChild(dots);
    var sync=function(){var a=gal.querySelector('.woocommerce-product-gallery__image.flex-active-slide'),k=[].indexOf.call(slides,a);[].forEach.call(dots.children,function(d,j){d.classList.toggle('on',j===(k<0?0:k))})};sync();new MutationObserver(sync).observe(gal,{subtree:true,attributes:true,attributeFilter:['class']})}}
  /* sticky bar */
  var bar=document.createElement('div');bar.className='kl-pp-sticky';
  bar.innerHTML=(D.img?'<img alt="" src="'+D.img+'">':'')+'<div class="t"><b></b><span></span></div><button type="button">הוספה לסל</button>';
  bar.querySelector('b').textContent=D.name;document.body.appendChild(bar);
  var sp=bar.querySelector('span');
  window.klPpUpd=upd;function upd(){if(!sp)return;var q=qty?parseInt(qty.value||'1',10):1;var t={1:149,2:249,3:319};sp.textContent=(D.price==='₪149'&&q>=2)?(q+' ב-₪'+(q>=3?319+(q-3)*149:t[q])):(D.price+(D.price==='₪149'?' · 2 ב-₪249':''))}
  upd();
  bar.querySelector('button').onclick=function(){var needs=form.querySelector('.variations select')&&!form.querySelector('input.variation_id[value]:not([value=""]):not([value="0"])');if(needs||btn.classList.contains('disabled')){form.scrollIntoView({behavior:'smooth',block:'center'});return}btn.click()};
  if('IntersectionObserver' in window&&btn){new IntersectionObserver(function(e){var r=e[0];bar.classList.toggle('show',!r.isIntersecting&&r.boundingClientRect.top<0)}).observe(btn)}
});
})();
</script>
<?php }, 30 );
