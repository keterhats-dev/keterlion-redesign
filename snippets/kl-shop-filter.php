<?php
/**
 * KL: filter bar on "כל המוצרים" (Code Snippets, front-end)
 * 27.12.2026, the user: "תעשה שם סרגל סינון כובעים חולצות חורף משקפי שמש וכו", then "לבנות" and "אין צורך לרשום כמה מוצרים" (mockups/shop-filter).
 *
 * Page 17534. The bar replaces the old row of buttons (9f73791), which only led to other pages. All the products are already on the
 * page, so a tap filters at once, with no loading: every card gets classes (ks-hats, ks-dad...), and CSS hides the rest.
 * Hats and winter open a second row. The bar stays under the header while scrolling, and the choice is kept in the address (#hats/dad),
 * so "back" from a product returns to it.
 * The buttons are real links to the category pages (for Google, and without JavaScript). A group with no products is not shown.
 * "כובעים" is everything that is not clothing, sunglasses, accessories or custom design, so hats without a hat type are found too.
 * To undo: switch this snippet off and purge the LiteSpeed cache.
 */
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! function_exists( 'kl_sf_page' ) ) {
	function kl_sf_page() {
		return function_exists( 'is_page' ) && is_page( 17534 );
	}

	/** key => name, category id (0 = none), other page */
	function kl_sf_main() {
		return array(
			'hats'   => array( 'כובעים', 203, '' ),
			'tees'   => array( 'חולצות', 777, '' ),
			'winter' => array( 'חורף', 822, '' ),
			'sun'    => array( 'משקפי שמש', 820, '' ),
			'acc'    => array( 'אקססוריז', 821, '' ),
			'custom' => array( 'עיצוב אישי', 0, '/studio/' ),
			'sale'   => array( 'SALE', 0, '/sale/' ),
		);
	}

	function kl_sf_sub() {
		return array(
			'hats'   => array(
				'dad'    => array( 'דד קאפ', 218 ),
				'base'   => array( 'בייסבול', 72 ),
				'snap'   => array( 'סנאפבק', 91 ),
				'bucket' => array( 'באקט', 221 ),
				'five'   => array( '5 פאנל', 769 ),
				'nobrim' => array( 'ללא מצחייה', 766 ),
			),
			'winter' => array(
				'hood' => array( 'פוטרים', 822 ),
				'long' => array( 'חולצות ארוכות', 823 ),
				'wool' => array( 'כובעי צמר', 262 ),
			),
		);
	}

	function kl_sf_link( $cat, $page = '' ) {
		if ( $page ) {
			return home_url( $page );
		}
		$link = get_term_link( (int) $cat, 'product_cat' );
		return is_wp_error( $link ) ? get_permalink( 17534 ) : $link;
	}
}

/* what each card is */
add_filter( 'woocommerce_post_class', function ( $classes, $product ) {
	if ( ! $product instanceof WC_Product || ! kl_sf_page() ) {
		return $classes;
	}
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	$c     = is_array( $terms ) ? array_fill_keys( wp_list_pluck( $terms, 'term_id' ), true ) : array();
	$has   = function () use ( $c ) {
		foreach ( func_get_args() as $id ) {
			if ( isset( $c[ $id ] ) ) {
				return true;
			}
		}
		return false;
	};

	$custom = $has( 740 );
	if ( ! $custom && $product->is_type( 'variable' ) ) {
		$attributes = $product->get_attributes();
		$custom     = isset( $attributes['pa_shirt-color'] ); // the custom-design shirts
	}
	$clothes = $has( 768, 777, 822, 823 );
	$sun     = $has( 820 );
	$acc     = ! $sun && $has( 821, 776 );
	$out     = array();
	if ( ! $clothes && ! $sun && ! $acc && ! $custom ) {
		$out[] = 'ks-hats';
		$types = array( 'ks-bucket' => array( 221 ), 'ks-nobrim' => array( 766 ), 'ks-snap' => array( 91 ), 'ks-dad' => array( 218 ), 'ks-five' => array( 769, 739 ), 'ks-base' => array( 72, 219, 220 ) );
		foreach ( $types as $class => $ids ) {
			if ( call_user_func_array( $has, $ids ) ) {
				$out[] = $class;
			}
		}
	}
	if ( $has( 777, 823 ) || ( $has( 768 ) && ! $has( 822 ) ) ) {
		$out[] = 'ks-tees';
	}
	if ( $has( 822, 823, 262 ) ) {
		$out[] = 'ks-winter';
		$out[] = $has( 822 ) ? 'ks-hood' : ( $has( 823 ) ? 'ks-long' : 'ks-wool' );
	}
	if ( $sun ) {
		$out[] = 'ks-sun';
	}
	if ( $acc ) {
		$out[] = 'ks-acc';
	}
	if ( $custom ) {
		$out[] = 'ks-custom';
	}
	if ( $product->is_on_sale() ) {
		$out[] = 'ks-sale';
	}
	return array_merge( $classes, $out );
}, 20, 2 );

add_action( 'wp_head', function () {
	if ( ! kl_sf_page() ) {
		return;
	}
	$css = '';
	$one = 'html body[data-ks%1$s="%2$s"] .elementor-element-8d0f2d4 ul.products li.product:not(.ks-%2$s){display:none !important}';
	foreach ( kl_sf_main() as $key => $x ) {
		$css .= sprintf( $one, '', $key );
	}
	foreach ( kl_sf_sub() as $list ) {
		foreach ( $list as $key => $x ) {
			$css .= sprintf( $one, 2, $key );
		}
	}
	?>
<style id="kl-sf-css">
.elementor-element-9f73791{display:none !important}
.elementor-element-8d0f2d4 > .elementor-widget-container{overflow:visible !important}
.ksf{position:sticky;top:var(--ksf-top,106px);z-index:50;margin:0 -16px 24px;padding:10px 0;background:#fff;border-bottom:1px solid #DDD3BD;font-family:Heebo,sans-serif;direction:rtl}
.ksf-r{display:flex;gap:8px;overflow-x:auto;scrollbar-width:none;padding:2px 16px;-webkit-overflow-scrolling:touch}
.ksf-r::-webkit-scrollbar{display:none}
.ksf-r + .ksf-r{margin-top:8px}
.ksf-r[hidden]{display:none}
html body .ksf a{flex:0 0 auto;display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border:1px solid #171717;border-radius:4px;background:#fff;color:#171717;font-size:15px;font-weight:500;line-height:1;white-space:nowrap;text-decoration:none}
html body .ksf .ksf-s a{min-height:40px;padding:0 14px;border-color:#DDD3BD;font-size:14px}
html body .ksf a.on{background:#171717;border-color:#171717;color:#fff}
html body .ksf a:focus-visible{outline:2px solid #AE8E42;outline-offset:2px}
@media (hover:hover){html body .ksf a:not(.on):hover{background:#FAF8F3;border-color:#171717}}
@media (min-width:1025px){.ksf{margin-inline:0}.ksf-r{flex-wrap:wrap;overflow:visible;padding-inline:0}}
.ksf-live{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
<?php echo $css; // phpcs:ignore ?>
</style>
	<?php
}, 99 );

add_filter( 'elementor/widget/render_content', function ( $html, $widget ) {
	if ( '8d0f2d4' !== $widget->get_id() || ! kl_sf_page() || false !== strpos( $html, 'class="ksf"' ) ) {
		return $html;
	}
	$in = function ( $key ) use ( $html ) {
		return (bool) preg_match( '/class="[^"]*\bks-' . $key . '\b/', $html );
	};
	$a = function ( $key, $name, $url ) {
		return '<a href="' . esc_url( $url ) . '" data-k="' . esc_attr( $key ) . '">' . esc_html( $name ) . '</a>';
	};
	$row = $a( '', 'הכל', get_permalink( 17534 ) );
	$sub = '';
	$all = array( 'hats' => 'כל הכובעים', 'winter' => 'כל החורף' );
	$two = kl_sf_sub();
	foreach ( kl_sf_main() as $key => $x ) {
		if ( ! $in( $key ) ) {
			continue;
		}
		$row .= $a( $key, $x[0], kl_sf_link( $x[1], $x[2] ) );
		if ( empty( $two[ $key ] ) ) {
			continue;
		}
		$items = '';
		$count = 0;
		foreach ( $two[ $key ] as $k => $y ) {
			if ( $in( $k ) ) {
				$items .= $a( $k, $y[0], kl_sf_link( $y[1] ) );
				$count++;
			}
		}
		if ( $count > 1 ) {
			$sub .= '<div class="ksf-r ksf-s" data-m="' . esc_attr( $key ) . '" hidden>' . $a( '', $all[ $key ], kl_sf_link( $x[1] ) ) . $items . '</div>';
		}
	}
	ob_start();
	?>
<nav class="ksf" aria-label="סינון מוצרים"><div class="ksf-r ksf-m"><?php echo $row; // phpcs:ignore ?></div><?php echo $sub; // phpcs:ignore ?><span class="ksf-live" role="status"></span></nav>
<script data-no-optimize="1" data-no-defer="1">
(function(){
  var bar=document.querySelector('.ksf'), body=document.body; if(!bar) return;
  var main=bar.querySelector('.ksf-m'), subs=[].slice.call(bar.querySelectorAll('.ksf-s')), head=document.querySelector('header.elementor-location-header, .elementor-location-header'), cur=['',''];
  function has(row,k){ return [].some.call(row.children,function(a){ return a.dataset.k===k; }); }
  function subOf(m){ return subs.filter(function(r){ return r.dataset.m===m; })[0]; }
  function paint(row,k){ [].forEach.call(row.children,function(a){ var on=a.dataset.k===k; a.classList.toggle('on',on); if(on) a.setAttribute('aria-current','true'); else a.removeAttribute('aria-current'); });
    var on=row.querySelector('.on'); if(!on||row.scrollWidth<=row.clientWidth) return; var a=on.getBoundingClientRect(), r=row.getBoundingClientRect(); if(a.left<r.left+16) row.scrollLeft-=r.left+16-a.left; else if(a.right>r.right-16) row.scrollLeft+=a.right-r.right+16; }
  function show(m,s){ cur=[m,s]; if(m) body.dataset.ks=m; else delete body.dataset.ks; if(s) body.dataset.ks2=s; else delete body.dataset.ks2;
    subs.forEach(function(r){ r.hidden=r.dataset.m!==m; if(!r.hidden) paint(r,s); }); paint(main,m); }
  function read(){ var h=location.hash.slice(1).split('/'), m=has(main,h[0])?h[0]:'', r=subOf(m); show(m,r&&h[1]&&has(r,h[1])?h[1]:''); }
  function top(){ if(head) bar.style.setProperty('--ksf-top',(getComputedStyle(head).position==='sticky'||getComputedStyle(head).position==='fixed'?head.offsetHeight:0)+'px'); }
  bar.addEventListener('click',function(e){ var a=e.target.closest('a'); if(!a||e.ctrlKey||e.metaKey||e.shiftKey||e.button) return; e.preventDefault();
    var row=a.parentNode, m=row===main?a.dataset.k:cur[0], s=row===main?'':a.dataset.k; show(m,s);
    try{ history.replaceState(history.state,'',location.pathname+location.search+(m?'#'+m+(s?'/'+s:''):'')); }catch(x){}
    var list=bar.parentNode.querySelector('ul.products'), n=0; if(list){ [].forEach.call(list.children,function(li){ if(li.offsetParent) n++; });
      bar.querySelector('.ksf-live').textContent=n+' מוצרים';
      var y=list.getBoundingClientRect().top+pageYOffset-(head?head.offsetHeight:0)-bar.offsetHeight-24; if(pageYOffset>y) window.scrollTo(0,Math.max(0,y)); } });
  window.addEventListener('hashchange',read); window.addEventListener('resize',top); window.addEventListener('load',top); top(); read();
})();
</script>
	<?php
	return ob_get_clean() . $html;
}, 20, 2 );
