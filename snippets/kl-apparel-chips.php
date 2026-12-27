<?php
// Code Snippets "KL apparel chips" (front-end). Approved by the user 26.11.2026 ("כן תשנה גם את זה").
// 27.12.2026 ("כן אבל לא צריך מספרים"): also on the shirt collections מטבעות 829 and ציפורים 830, a breadcrumb through
// ביגוד / חולצות, and "ממשיכים מכאן" links after the products. No product counts.
// The hat-type chips row (3736f5d in KL Archive 2026, 23976) shows clothing categories on these pages.
// A new shirt collection: add its id to kl_apparel_items() and kl_apparel_next().
// To undo: deactivate the snippet and purge the LiteSpeed cache.
function kl_apparel_items() {
	return array( 768 => 'כל הביגוד', 777 => 'כל החולצות', 829 => 'מטבעות', 830 => 'ציפורים', 823 => 'שרוול ארוך', 822 => 'פוטרים' );
}
function kl_apparel_next() {
	return array(
		829 => array( 777, 830, 768 ),
		830 => array( 777, 829, 768 ),
		777 => array( 829, 830, 768 ),
		822 => array( 823, 777, 768 ),
		823 => array( 822, 777, 768 ),
		768 => array( 777, 822, 823 ),
	);
}
function kl_is_apparel() {
	return function_exists( 'is_product_category' ) && is_product_category( array_keys( kl_apparel_items() ) );
}
add_action( 'wp_head', function () {
	if ( ! kl_is_apparel() ) return;
	echo '<style id="kl-apparel-chips-css">.elementor-element-3736f5d{visibility:hidden}.elementor-element-3736f5d.kl-ready{visibility:visible}.elementor-element-3736f5d a.kl-cur{background:#171717!important;color:#fff!important;border-color:#171717!important}'
		. '.kl-next{direction:rtl;font-family:Heebo,sans-serif;margin:36px 0 48px;border-bottom:1px solid #DDD3BD}.kl-next p{margin:0 0 14px;font-size:22px;line-height:1.3;font-weight:900;color:#171717}.kl-next p i{color:#AE8E42;font-style:normal}'
		. '.kl-next a{display:flex;align-items:center;justify-content:space-between;border-top:1px solid #DDD3BD;padding:14px 0;color:#171717;font-weight:500;font-size:20px;text-decoration:none}.kl-next a:hover{color:#171717;text-decoration:underline}.kl-next a:focus-visible{outline:2px solid #AE8E42;outline-offset:2px}'
		. '.kl-next span{width:44px;height:44px;border-radius:4px;background:#171717;color:#fff;display:grid;place-items:center;flex:none}'
		. '@media(min-width:768px){.kl-next{display:grid;grid-template-columns:repeat(3,1fr);column-gap:28px}.kl-next p{grid-column:1/-1}}</style>';
}, 99 );
/* breadcrumb of the shirt collections: home / clothing / shirts / collection (on the page and in the schema) */
function kl_apparel_crumbs( $crumbs ) {
	if ( ! function_exists( 'is_product_category' ) || ! is_product_category( array( 829, 830 ) ) || count( $crumbs ) < 2 ) return $crumbs;
	$mid = array();
	foreach ( array( 768 => 'ביגוד', 777 => 'חולצות' ) as $id => $name ) {
		$link = get_term_link( $id, 'product_cat' );
		if ( ! is_wp_error( $link ) ) $mid[] = array( $name, $link );
	}
	return array_merge( array( reset( $crumbs ) ), $mid, array( end( $crumbs ) ) );
}
add_filter( 'woocommerce_get_breadcrumb', 'kl_apparel_crumbs', 99 );
add_filter( 'rank_math/frontend/breadcrumb/items', 'kl_apparel_crumbs', 99 );
/* links after the products */
add_filter( 'elementor/widget/render_content', function ( $html, $widget ) {
	if ( '11c6bb9' !== $widget->get_id() || ! kl_is_apparel() ) return $html;
	$names = kl_apparel_items();
	$next  = kl_apparel_next()[ get_queried_object_id() ] ?? array();
	$out   = '';
	foreach ( $next as $id ) {
		$link = get_term_link( $id, 'product_cat' );
		if ( ! is_wp_error( $link ) ) $out .= '<a href="' . esc_url( $link ) . '">' . esc_html( $names[ $id ] ) . '<span aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12H4m7-7-7 7 7 7"/></svg></span></a>';
	}
	return $out ? $html . '<nav class="kl-next" aria-label="ממשיכים מכאן"><p>ממשיכים מכאן<i>.</i></p>' . $out . '</nav>' : $html;
}, 10, 2 );
add_action( 'wp_footer', function () {
	if ( ! kl_is_apparel() ) return;
	$cur = get_queried_object_id();
	$out = array();
	foreach ( kl_apparel_items() as $id => $name ) {
		$link = get_term_link( $id, 'product_cat' );
		if ( is_wp_error( $link ) ) continue;
		$out[] = array( 't' => $name, 'u' => $link, 'c' => ( $id === (int) $cur ) );
	}
	?>
<script id="kl-apparel-chips-js">
(function(){
  var row=document.querySelector('.elementor-element-3736f5d'); if(!row) return;
  var tpl=row.querySelector('a'); var items=<?php echo wp_json_encode( $out ); ?>;
  if(tpl&&items.length){ row.innerHTML=''; items.forEach(function(it){ var a=tpl.cloneNode(false); a.textContent=it.t; a.href=it.u; if(it.c){a.className+=' kl-cur'; a.setAttribute('aria-current','page');} row.appendChild(a); }); }
  row.classList.add('kl-ready');
  var cur=row.querySelector('.kl-cur'); if(cur){ var d=cur.getBoundingClientRect(), r=row.getBoundingClientRect(); if(d.left<r.left) row.scrollLeft-=(r.left-d.left)+16; else if(d.right>r.right) row.scrollLeft+=(d.right-r.right)+16; }
})();
</script>
	<?php
}, 99 );
