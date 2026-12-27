<?php
/**
 * KL: choose a size on the product card (Code Snippets, global)
 * 27.12.2026, the user: "להוסיף לסל חולצה או ביגוד לא רק דרך עמוד המוצר", then "לבנות" (mockups/shop-filter).
 *
 * Clothing cards (ביגוד 768, חולצות 777, פוטרים 822, חולצות שרוול ארוך 823) get a "בחירת מידה" button instead of "בחר אפשרויות".
 * The sizes come up in a small white panel with beige lines over the lower part of the photo, inside the card and without a window; one tap on a size adds it to the cart, and the button
 * says so for two seconds and is ready for another size. 27.12.2026, the user: "קצת מיושן, תן משהו יותר קליקי", then "מגניב, קצת פחות קופצני"
 * (mockups/card-size-2, way א׳), then "העיצוב לבן עם זהוב היה טוב, מה שלא היה טוב זה שזה השתלט על כל המסך": the white look of the window, in the card only. The earlier window is in git, commit bd79b01.
 * Sweatshirts and long sleeves choose a model first (חלק / עם כיתוב KETERLION), and the photo changes with it.
 * The photo and the name on the card still open the product page.
 *
 * Hats and other one-size products keep their usual button; since 27.12.2026 their photo also flies to the cart (the user: "אתה יכול לעשות גם לכובעים כזה").
 *
 * - Only products whose choices are a size (pa_hat-size), or a size and one more plain choice. Custom-design shirts also have a
 *   shirt colour (pa_shirt-color), so they keep their link to the design page.
 * - Adding goes through ?wc-ajax=kl_add_to_cart (kl-fast-add-to-cart.php), like the product page, with the size sent as an attribute
 *   too, because the older shirts have one variation for every size.
 * - Product details come from the card gallery (window.KLP, kl-search-products.html); stock comes from the Store API when the keys open.
 * - If anything is missing, the button is a normal link to the product page.
 * To undo: switch this snippet off and purge the LiteSpeed cache.
 */
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! function_exists( 'kl_cs_fits' ) ) {
	function kl_cs_fits( $product ) {
		static $memo = array();
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return false;
		}
		$id = $product->get_id();
		if ( isset( $memo[ $id ] ) ) {
			return $memo[ $id ];
		}
		$memo[ $id ] = false;
		if ( ! has_term( array( 768, 777, 822, 823 ), 'product_cat', $id ) || ! $product->is_in_stock() ) {
			return false;
		}
		$size  = false;
		$other = 0;
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}
			if ( 'pa_hat-size' === $attribute->get_name() ) {
				$size = true;
			} elseif ( $attribute->is_taxonomy() ) {
				return false;
			} else {
				$other++;
			}
		}
		$memo[ $id ] = $size && $other < 2;
		return $memo[ $id ];
	}
}

add_filter( 'woocommerce_product_add_to_cart_text', function ( $text, $product ) {
	return kl_cs_fits( $product ) ? 'בחירת מידה' : $text;
}, 20, 2 );

add_filter( 'woocommerce_loop_add_to_cart_args', function ( $args, $product ) {
	if ( ! kl_cs_fits( $product ) ) {
		return $args;
	}
	$args['class'] = ( isset( $args['class'] ) ? $args['class'] : 'button' ) . ' kl-size-btn';
	$args['attributes']['aria-label'] = 'בחירת מידה והוספה לסל: ' . wp_strip_all_tags( $product->get_name() );
	unset( $args['aria-describedby_text'] );
	return $args;
}, 20, 2 );

add_action( 'wp_footer', function () {
	if ( is_admin() || ! class_exists( 'WC_AJAX' ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
		return;
	}
	?>
<style id="kl-k-css">
li.product.kl-k-on{position:relative;isolation:isolate}
.kl-k{position:absolute;z-index:5;display:flex;flex-direction:column;justify-content:flex-end;pointer-events:none;direction:rtl;font-family:Heebo,sans-serif}
.kl-k *{box-sizing:border-box}
html body .kl-k .kl-k-p{position:absolute;inset:0;display:block;width:100%!important;height:100%!important;max-width:none!important;margin:0!important;border:0!important;object-fit:contain;background:#fff}
.kl-k-g{position:relative;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;padding:6px;border:1px solid #DDD3BD;border-radius:4px;background:#fff;pointer-events:auto;animation:kl-k-in .24s cubic-bezier(.2,.7,.3,1) backwards}
.kl-k-g.one{grid-template-columns:minmax(0,1fr)}
html body .kl-k button{display:block;width:100%;min-width:0;min-height:46px;margin:0;padding:4px;border:1px solid #DDD3BD;border-radius:4px;background:#fff;color:#171717;font:500 16px/1.15 Heebo,sans-serif;letter-spacing:0;text-transform:none;box-shadow:none;cursor:pointer;touch-action:manipulation;-webkit-tap-highlight-color:transparent;transition:background .2s,color .2s,border-color .2s,opacity .2s}
@keyframes kl-k-in{from{opacity:0;transform:translateY(8px)}}
html body .kl-k button:focus,html body .kl-k button:hover{background:#fff;color:#171717}
html body .kl-k button:active,html body .kl-k button.on{background:#171717;border-color:#171717;color:#fff}
.kl-k-g.wait button:not(.on){opacity:.45}
html body .kl-k button:disabled:not(.on){background:#fff;border-color:#DDD3BD;color:#767673;font-weight:400;text-decoration:line-through;cursor:not-allowed}
html body .kl-k button:focus-visible{outline:2px solid #AE8E42;outline-offset:2px}
.kl-k-m{position:relative;padding:8px;background:#fff;color:#C21A1A;font-size:14px;line-height:1.35;pointer-events:auto}
.kl-k-m:empty{display:none}
html body ul.products li.product a.kl-size-btn.kl-k-open,html body ul.products li.product a.kl-size-btn.kl-k-ok{background:#fff!important;color:#171717!important;border:1px solid #171717!important}
a.kl-size-btn[data-wait]{opacity:.7}
html body ul.products li.product.product a.kl-size-btn ~ a.added_to_cart.added_to_cart{display:none!important}
.kl-k-fly{position:fixed;z-index:99998;object-fit:contain;background:#fff;pointer-events:none}
#kl-k-live{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
@media (hover:hover){html body .kl-k button:not(:disabled):hover{border-color:#171717}}
@media (prefers-reduced-motion:reduce){.kl-k-g{animation:none}html body .kl-k button{transition:none}}
</style>
<script data-no-optimize="1" data-no-defer="1">
(function(){
  if(!window.fetch||!window.Promise||!Element.prototype.closest) return;
  var ADD=<?php echo wp_json_encode( WC_AJAX::get_endpoint( 'kl_add_to_cart' ) ); ?>, API=<?php echo wp_json_encode( rest_url( 'wc/store/v1/products' ) ); ?>;
  var ORDER=['xs','s','m','l','xl','xxl','2xl','3xl','4xl'], stock={}, now=null, busy=false, live=null;
  function el(t,c,x){ var e=document.createElement(t); if(c) e.className=c; if(x!=null) e.textContent=x; return e; }
  function plain(h){ var d=document.createElement('textarea'); d.innerHTML=h||''; return d.value; }
  function product(id){ var p=(window.KLP||{})[id]; return p?Promise.resolve(p):fetch(API+'/'+id).then(function(r){ if(!r.ok) throw r; return r.json(); }).then(function(p){ (window.KLP=window.KLP||{})[id]=p; return p; }); }
  /* one row per variation: is it in stock, and its photo */
  function rows(id){ if(!stock[id]) stock[id]=fetch(API+'?type=variation&parent='+id+'&per_page=100').then(function(r){ if(!r.ok) throw r; return r.json(); }).then(function(l){ var m={}; l.forEach(function(v){ m[v.id]={ok:v.is_in_stock&&v.is_purchasable,img:v.images&&v.images[0]&&(v.images[0].thumbnail||v.images[0].src)}; }); return m; }).catch(function(){ delete stock[id]; return {}; }); return stock[id]; }
  function find(p,want){ return (p.variations||[]).filter(function(v){ return v.attributes.every(function(a){ return a.value==null||a.value===''||want[a.name]==null||a.value===want[a.name]; }); }); }
  function say(t){ if(!live){ live=el('div'); live.id='kl-k-live'; live.setAttribute('role','status'); document.body.appendChild(live); } live.textContent=t; }
  function label(b,t){ if(b.klName==null) b.klName=(b.getAttribute('aria-label')||'').replace(/^[^:]*:\s*/,''); b.textContent=t; b.setAttribute('aria-label',t+(b.klName?': '+b.klName:'')); }
  function photo(li){ return li.querySelector('.klg-track')||li.querySelector('.klg')||li.querySelector('a img'); }
  function place(c){ var ph=photo(c.li); if(!ph) return; var a=c.li.getBoundingClientRect(), b=ph.getBoundingClientRect(), s=c.wrap.style; s.top=(b.top-a.top-c.li.clientTop)+'px'; s.left=(b.left-a.left-c.li.clientLeft)+'px'; s.width=b.width+'px'; s.height=b.height+'px'; }
  function close(){ if(!now) return; var c=now; now=null; c.wrap.remove(); c.li.classList.remove('kl-k-on'); c.btn.classList.remove('kl-k-open'); c.btn.setAttribute('aria-expanded','false'); label(c.btn,'בחירת מידה'); }

  /* the top row must not hide under the header or the filter bar */
  function reveal(c){ var r=c.wrap.lastChild.getBoundingClientRect(), x=r.left+r.width/2, y=0, e; while(y<innerHeight/2){ e=document.elementFromPoint(x,y); if(e&&c.li.contains(e)) break; y+=6; }
    if(y<innerHeight/2&&r.top<y+8) scrollBy({top:r.top-y-60,behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'auto':'smooth'}); }

  /* the photo on the screen moves to the cart and fades out */
  function fly(c){
    var cart=[].filter.call(document.querySelectorAll('.elementor-menu-cart__toggle_button'),function(e){ var r=e.getBoundingClientRect(); return r.width&&r.bottom>0&&r.top<innerHeight; })[0], ph=photo(c.li);
    if(!cart||!ph||!ph.animate||matchMedia('(prefers-reduced-motion:reduce)').matches) return;
    var a=ph.getBoundingClientRect(), b=cart.getBoundingClientRect(), src=c.shot?c.shot.src:'';
    if(!src){ var im=ph.matches('img')?[ph]:[].slice.call(ph.querySelectorAll('img')); im.sort(function(x,y){ return Math.abs(x.getBoundingClientRect().left-a.left)-Math.abs(y.getBoundingClientRect().left-a.left); }); src=im[0]&&(im[0].currentSrc||im[0].src); }
    if(!src) return;
    var g=el('img','kl-k-fly'), dx=b.left+b.width/2-a.left-a.width/2, dy=b.top+b.height/2-a.top-a.height/2, s=30/a.width;
    g.alt=''; g.src=src; g.style.left=a.left+'px'; g.style.top=a.top+'px'; g.style.width=a.width+'px'; g.style.height=a.height+'px'; document.body.appendChild(g);
    var done=function(){ g.remove(); };
    g.animate([{transform:'none',opacity:1},{transform:'translate('+dx*.5+'px,'+dy*.72+'px) scale('+(1+s)/2.6+')',opacity:.9,offset:.5},{transform:'translate('+dx+'px,'+dy+'px) scale('+s+')',opacity:0}],{duration:560,easing:'cubic-bezier(.4,0,.2,1)'}).onfinish=done; setTimeout(done,1200);
  }

  function open(p,btn){
    var at=(p.attributes||[]).filter(function(a){ return a.has_variations; }), size=at.filter(function(a){ return a.taxonomy==='pa_hat-size'; })[0], model=at.filter(function(a){ return a!==size; })[0], li=btn.closest('li.product');
    if(!size||!size.terms.length||at.length>2||!li||!photo(li)) throw 'not a size product';
    close();
    var c={li:li,btn:btn,model:model,step:'',shot:null,wrap:el('div','kl-k')}, keys=el('div','kl-k-g'), msg=el('div','kl-k-m'), info={}, want={};
    msg.setAttribute('role','alert'); keys.setAttribute('role','group'); c.wrap.append(msg,keys); now=c;
    li.classList.add('kl-k-on'); li.append(c.wrap); place(c);
    btn.classList.remove('kl-k-ok'); btn.classList.add('kl-k-open'); btn.setAttribute('role','button'); btn.setAttribute('aria-expanded','true');
    var sizes=size.terms.slice().sort(function(a,b){ var i=ORDER.indexOf(a.slug), j=ORDER.indexOf(b.slug); return (i<0?99:i)-(j<0?99:j); });
    function fits(slug,m){ var w={}; w[size.name]=slug; if(model) w[model.name]=m||want[model.name]; return find(p,w)[0]; }
    function out(slug,m){ var v=fits(slug,m), r=v&&info[v.id]; return !v||!!(r&&!r.ok); }
    function mark(){ [].forEach.call(keys.children,function(b){ b.disabled=c.step==='model'?sizes.every(function(t){ return out(t.slug,b.dataset.s); }):out(b.dataset.s); }); }
    function face(){ var v=model&&want[model.name]&&find(p,want)[0], r=v&&info[v.id]; if(!r||!r.img) return; if(!c.shot){ c.shot=el('img','kl-k-p'); c.shot.alt=''; c.wrap.prepend(c.shot); } if(c.shot.src!==r.img) c.shot.src=r.img; }
    c.go=function(step){ c.step=step; msg.textContent=''; keys.className='kl-k-g'+(step==='model'?' one':''); keys.setAttribute('aria-label',step==='model'?'בחירת דגם':'בחירת מידה');
      label(btn,step==='size'&&model?'החלפת דגם':'סגירה');
      keys.replaceChildren.apply(keys,(step==='model'?model.terms:sizes).map(function(t){ var b=el('button','',plain(t.name)); b.type='button'; b.dataset.s=t.slug;
        b.onclick=step==='model'?function(){ want[model.name]=t.slug; face(); c.go('size'); var f=keys.querySelector('button:not(:disabled)'); if(f) f.focus({preventScroll:true}); }:function(){ add(t,b); }; return b; }));
      mark(); };
    c.go(model?'model':'size'); reveal(c);
    rows(p.id).then(function(m){ info=m; if(now===c&&!busy){ mark(); face(); } });

    function add(t,b){ if(busy) return; var v=fits(t.slug); if(!v) return; busy=true; msg.textContent=''; b.classList.add('on'); keys.classList.add('wait'); keys.setAttribute('aria-busy','true');
      var fd=new FormData(); fd.append('add-to-cart',p.id); fd.append('product_id',p.id); fd.append('variation_id',v.id); fd.append('quantity','1'); fd.append('attribute_pa_hat-size',t.slug);
      if(model) fd.append('attribute_'+encodeURIComponent(model.name).toLowerCase(),want[model.name]);
      fetch(ADD,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){ if(r.redirected){ location.href=r.url; throw 'redirected'; } return r.json(); }).then(function(j){
        if(j.error){ msg.textContent=plain((j.notices||'').replace(/<a[^>]*>.*?<\/a>/g,'').replace(/<[^>]+>/g,' ')).replace(/\s+/g,' ').trim()||'לא הצלחנו להוסיף לסל. אפשר לנסות שוב או לפתוח את עמוד המוצר.'; return; }
        var $=window.jQuery; if($){ if(j.fragments) Object.keys(j.fragments).forEach(function(s){ $(s).replaceWith(j.fragments[s]); }); $(document.body).trigger('added_to_cart',[j.fragments,j.cart_hash,$(btn)]); }
        btn.classList.remove('added','loading'); [].forEach.call(li.querySelectorAll('a.added_to_cart'),function(x){ x.remove(); }); fly(c); close();
        var ok='✓ מידה '+plain(t.name)+' בסל'; label(btn,ok); btn.classList.add('kl-k-ok'); say(ok+(btn.klName?', '+btn.klName:'')); btn.focus({preventScroll:true});
        setTimeout(function(){ btn.classList.remove('kl-k-ok'); if(!now||now.btn!==btn) label(btn,'בחירת מידה'); },2200);
      }).catch(function(e){ /* it may already be in the cart, so never send again: show the real cart */ if(e!=='redirected') location.reload(); }).then(function(){ busy=false; b.classList.remove('on'); keys.classList.remove('wait'); keys.removeAttribute('aria-busy'); }); }
  }
  /* hats and other one-size products: WooCommerce adds them by itself, so only the same flight to the cart is added here */
  var hooked=false;
  function hook(){ if(hooked||!window.jQuery) return; hooked=true; jQuery(document.body).on('added_to_cart',function(e,f,h,b){ var x=b&&b[0], li=x&&!x.classList.contains('kl-size-btn')&&x.closest('li.product'); if(li&&photo(li)) fly({li:li}); }); }

  document.addEventListener('click',function(e){ if(!hooked&&e.target.closest&&e.target.closest('.add_to_cart_button')) hook();
    var a=e.target.closest&&e.target.closest('a.kl-size-btn');
    if(!a){ if(now&&!busy&&e.target.isConnected&&!now.li.contains(e.target)) close(); return; }
    if(e.ctrlKey||e.metaKey||e.shiftKey||e.button) return; var id=a.getAttribute('data-product_id'); if(!id) return;
    e.preventDefault(); if(busy||a.dataset.wait) return;
    if(now&&now.btn===a){ if(now.model&&now.step==='size') now.go('model'); else close(); return; }
    a.dataset.wait='1'; rows(id); if(!(window.KLP||{})[id]) label(a,'רגע...');
    product(id).then(function(p){ open(p,a); }).catch(function(){ location.href=a.href; }).then(function(){ delete a.dataset.wait; }); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape'&&now&&!busy){ var b=now.btn; close(); b.focus({preventScroll:true}); } });
  addEventListener('resize',function(){ if(now) place(now); });
})();
</script>
	<?php
}, 99 );
