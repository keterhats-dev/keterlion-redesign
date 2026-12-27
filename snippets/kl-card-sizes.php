<?php
/**
 * KL: choose a size on the product card (Code Snippets, global)
 * 27.12.2026, the user: "להוסיף לסל חולצה או ביגוד לא רק דרך עמוד המוצר", then "לבנות" (mockups/shop-filter).
 *
 * Clothing cards (ביגוד 768, חולצות 777, פוטרים 822, חולצות שרוול ארוך 823) get a "בחירת מידה" button instead of "בחר אפשרויות".
 * It opens a small window with the photo, name, price and sizes; one tap on a size adds to the cart and opens the side cart.
 * Sweatshirts and long sleeves choose a model first (חלק / עם כיתוב KETERLION), and the photo changes with it.
 * The photo and the name on the card still open the product page.
 *
 * - Only products whose choices are a size (pa_hat-size), or a size and one more plain choice. Custom-design shirts also have a
 *   shirt colour (pa_shirt-color), so they keep their link to the design page.
 * - Adding goes through ?wc-ajax=kl_add_to_cart (kl-fast-add-to-cart.php), like the product page, with the size sent as an attribute
 *   too, because the older shirts have one variation for every size.
 * - Product details come from the card gallery (window.KLP, kl-search-products.html); stock comes from the Store API when the window opens.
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
<style id="kl-cs-css">
#kl-cs{border:0;padding:0;margin:auto auto 0;width:100%;max-width:520px;max-height:92vh;overflow:auto;overscroll-behavior:contain;background:#fff;color:#171717;border-top:1px solid #DDD3BD;font:400 16px/1.4 Heebo,sans-serif;direction:rtl;text-align:right}
#kl-cs::backdrop{background:rgba(23,23,23,.45)}
#kl-cs *{box-sizing:border-box}
#kl-cs .kl-cs-in{padding:8px 16px calc(20px + env(safe-area-inset-bottom))}
#kl-cs .kl-cs-top{display:flex;justify-content:space-between;align-items:center;font-weight:700}
#kl-cs button{font-family:Heebo,sans-serif;color:#171717;background:#fff;box-shadow:none;margin:0;cursor:pointer;touch-action:manipulation}
#kl-cs .kl-cs-x{width:44px;height:44px;border:0;padding:0;font-size:24px;line-height:1;margin-inline-end:-12px}
#kl-cs .kl-cs-sum{display:grid;grid-template-columns:88px minmax(0,1fr);gap:14px;align-items:center;margin:0 0 16px}
#kl-cs .kl-cs-sum img{display:block;width:88px;height:110px;object-fit:contain;background:#fff}
#kl-cs .kl-cs-sum a{color:#171717;text-decoration:none;font-weight:500;display:block}
#kl-cs .kl-cs-price{margin-top:4px;font-weight:900}
#kl-cs .kl-cs-price .amount{display:inline-block;direction:ltr;unicode-bidi:isolate}
#kl-cs .kl-cs-price del{font-weight:400;color:#6B6B69;margin-inline-end:6px}
#kl-cs .kl-cs-price ins{text-decoration:none;background:none}
#kl-cs .kl-cs-g{display:grid;gap:8px;margin:0 0 12px}
#kl-cs .kl-cs-g.two{grid-template-columns:repeat(2,minmax(0,1fr))}
#kl-cs .kl-cs-g.three{grid-template-columns:repeat(3,minmax(0,1fr));margin-bottom:0}
#kl-cs .kl-cs-g button{min-height:50px;padding:0 6px;border:1px solid #DDD3BD;border-radius:4px;font-size:16px;font-weight:500;line-height:1.2}
#kl-cs .kl-cs-g button.on,#kl-cs .kl-cs-g button.busy{background:#171717;border-color:#171717;color:#fff}
#kl-cs .kl-cs-g button:disabled:not(.busy){color:#9b9b98;text-decoration:line-through;cursor:not-allowed}
#kl-cs .kl-cs-g.wait button:not(.busy){opacity:.45}
#kl-cs button:focus-visible,#kl-cs a:focus-visible{outline:2px solid #AE8E42;outline-offset:2px}
#kl-cs .kl-cs-msg{margin:12px 0 0;font-size:14px;color:#C21A1A}
#kl-cs .kl-cs-msg:empty{display:none}
@media (hover:hover){#kl-cs .kl-cs-g button:not(:disabled):hover{border-color:#171717}}
@media (min-width:700px){#kl-cs{margin:auto;border:0}}
</style>
<script data-no-optimize="1" data-no-defer="1">
(function(){
  if(!window.fetch||!window.HTMLDialogElement||!HTMLDialogElement.prototype.showModal) return;
  var ADD=<?php echo wp_json_encode( WC_AJAX::get_endpoint( 'kl_add_to_cart' ) ); ?>, API=<?php echo wp_json_encode( rest_url( 'wc/store/v1/products' ) ); ?>;
  var ORDER=['xs','s','m','l','xl','xxl','2xl','3xl','4xl'], stock={}, dlg=null, busy=false;
  function el(t,c,x){ var e=document.createElement(t); if(c) e.className=c; if(x!=null) e.textContent=x; return e; }
  function plain(h){ var d=document.createElement('textarea'); d.innerHTML=h||''; return d.value; }
  function product(id){ var p=(window.KLP||{})[id]; return p?Promise.resolve(p):fetch(API+'/'+id).then(function(r){ if(!r.ok) throw r; return r.json(); }).then(function(p){ (window.KLP=window.KLP||{})[id]=p; return p; }); }
  /* one row per variation: is it in stock, and its photo */
  function rows(id){ if(!stock[id]) stock[id]=fetch(API+'?type=variation&parent='+id+'&per_page=100').then(function(r){ if(!r.ok) throw r; return r.json(); }).then(function(l){ var m={}; l.forEach(function(v){ m[v.id]={ok:v.is_in_stock&&v.is_purchasable,img:v.images&&v.images[0]&&(v.images[0].thumbnail||v.images[0].src)}; }); return m; }).catch(function(){ delete stock[id]; return {}; }); return stock[id]; }
  function find(p,want){ return (p.variations||[]).filter(function(v){ return v.attributes.every(function(a){ return a.value==null||a.value===''||want[a.name]==null||a.value===want[a.name]; }); }); }
  function box(){ if(dlg) return dlg; dlg=el('dialog'); dlg.id='kl-cs'; dlg.setAttribute('aria-label','בחירת מידה'); document.body.appendChild(dlg); dlg.addEventListener('click',function(e){ if(e.target===dlg) dlg.close(); }); return dlg; }

  function open(p,btn){
    var at=(p.attributes||[]).filter(function(a){ return a.has_variations; }), size=at.filter(function(a){ return a.taxonomy==='pa_hat-size'; })[0], model=at.filter(function(a){ return a!==size; })[0];
    if(!size||!size.terms.length||at.length>2) throw 'not a size product';
    var d=box(), box1=el('div','kl-cs-in'), top=el('div','kl-cs-top'), x=el('button','kl-cs-x','×'), sum=el('div','kl-cs-sum'), pic=el('a'), img=el('img'), tx=el('div'), name=el('a','',plain(p.name)), price=el('div','kl-cs-price'), msg=el('div','kl-cs-msg'), info={}, want={}, pics=(p.images||[]).map(function(i){ return i.thumbnail||i.src; });
    x.type='button'; x.setAttribute('aria-label','סגירה'); x.onclick=function(){ d.close(); };
    pic.href=name.href=p.permalink; img.src=pics[0]||''; img.alt=''; pic.setAttribute('aria-hidden','true'); pic.tabIndex=-1; price.innerHTML=p.price_html; msg.setAttribute('role','alert');
    top.append(el('span','',model?'בחירת דגם ומידה':'בחירת מידה'),x); pic.append(img); tx.append(name,price); sum.append(pic,tx); box1.append(top,sum);
    var models=null, sizes=el('div','kl-cs-g three');
    if(model){ want[model.name]=model.terms[0].slug; models=el('div','kl-cs-g two');
      model.terms.forEach(function(t,i){ var b=el('button',i?'':'on',plain(t.name)); b.type='button'; b.setAttribute('aria-pressed',i?'false':'true'); b.onclick=function(){ if(busy) return; want[model.name]=t.slug; [].forEach.call(models.children,function(c){ c.classList.toggle('on',c===b); c.setAttribute('aria-pressed',c===b); }); mark(); }; models.append(b); });
      box1.append(models); }
    size.terms.slice().sort(function(a,b){ var i=ORDER.indexOf(a.slug), j=ORDER.indexOf(b.slug); return (i<0?99:i)-(j<0?99:j); }).forEach(function(t){ var b=el('button','',plain(t.name)); b.type='button'; b.dataset.s=t.slug; b.onclick=function(){ add(t,b); }; sizes.append(b); });
    box1.append(sizes,msg); d.replaceChildren(box1);
    function pick(slug){ var w={}; for(var k in want) w[k]=want[k]; w[size.name]=slug; return find(p,w)[0]; }
    function mark(){ [].forEach.call(sizes.children,function(b){ var v=pick(b.dataset.s), r=v&&info[v.id]; b.disabled=!v||(r&&!r.ok); });
      if(model){ var v=find(p,want)[0], r=v&&info[v.id]; if(r&&r.img) img.src=r.img; } }
    mark(); rows(p.id).then(function(m){ info=m; if(!busy) mark(); });
    function add(t,b){ if(busy) return; var v=pick(t.slug); if(!v) return; busy=true; msg.textContent=''; b.classList.add('busy'); sizes.classList.add('wait'); sizes.setAttribute('aria-busy','true');
      var fd=new FormData(); fd.append('add-to-cart',p.id); fd.append('product_id',p.id); fd.append('variation_id',v.id); fd.append('quantity','1'); fd.append('attribute_pa_hat-size',t.slug);
      if(model) fd.append('attribute_'+encodeURIComponent(model.name).toLowerCase(),want[model.name]);
      fetch(ADD,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){ if(r.redirected){ location.href=r.url; throw 'redirected'; } return r.json(); }).then(function(j){
        if(j.error){ msg.textContent=plain((j.notices||'').replace(/<a[^>]*>.*?<\/a>/g,'').replace(/<[^>]+>/g,' ')).replace(/\s+/g,' ').trim()||'לא הצלחנו להוסיף לסל. אפשר לנסות שוב או לפתוח את עמוד המוצר.'; return; }
        d.close(); var $=window.jQuery; if($){ if(j.fragments) Object.keys(j.fragments).forEach(function(s){ $(s).replaceWith(j.fragments[s]); }); $(document.body).trigger('added_to_cart',[j.fragments,j.cart_hash,$(btn)]); }
        var old=btn.textContent; btn.textContent='✓ נוסף לסל, '+plain(t.name); setTimeout(function(){ btn.textContent=old; },2500);
      }).catch(function(e){ /* it may already be in the cart, so never send again: show the real cart */ if(e!=='redirected') location.reload(); }).then(function(){ busy=false; b.classList.remove('busy'); sizes.classList.remove('wait'); sizes.removeAttribute('aria-busy'); mark(); }); }
    d.showModal(); d.scrollTop=0;
  }
  document.addEventListener('click',function(e){ var a=e.target.closest&&e.target.closest('a.kl-size-btn'); if(!a||e.ctrlKey||e.metaKey||e.shiftKey||e.button) return; var id=a.getAttribute('data-product_id'); if(!id) return;
    e.preventDefault(); if(busy||a.dataset.wait) return; a.dataset.wait='1'; rows(id);
    product(id).then(function(p){ open(p,a); }).catch(function(){ location.href=a.href; }).then(function(){ delete a.dataset.wait; }); });
})();
</script>
	<?php
}, 99 );
