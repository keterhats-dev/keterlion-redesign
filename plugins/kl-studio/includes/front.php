<?php
/**
 * The [kl_studio] shortcode: the tool's container, its configuration and its assets.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'kl_studio', 'kls_shortcode' );

/** Is the current page the studio page (shortcode in the content or in an Elementor widget)? */
function kls_is_studio_page() {
	global $post;
	if ( ! is_singular() || ! $post ) {
		return false;
	}
	return has_shortcode( (string) $post->post_content, 'kl_studio' ) || false !== strpos( (string) get_post_meta( $post->ID, '_elementor_data', true ), 'kl_studio' );
}

/** A body class on the studio page, so the theme's own page title can be hidden there (the tool has its own). */
add_filter( 'body_class', function ( $classes ) {
	if ( kls_is_studio_page() ) {
		$classes[] = 'kls-page';
	}
	return $classes;
} );

// 3.12: the studio page is the custom-design page (kls_shortcode below); the old in-theme tool's assets are not loaded any more
add_action( 'wp_enqueue_scripts', function () {
	if ( kls_is_studio_page() ) {
		wp_enqueue_style( 'kls-landing-fonts', 'https://fonts.googleapis.com/css2?family=Heebo:wght@400;500;700;900&family=Suez+One&display=swap', array(), null );
	}
} );

function kls_fonts_url() {
	$families = array();
	foreach ( kls_fonts() as $f ) {
		if ( 0 !== strpos( $f['g'], 'Heebo' ) ) { // Heebo is loaded once below, with all weights
			$families[] = 'family=' . $f['g'];
		}
	}
	$families[] = 'family=Heebo:wght@400;500;600;700;800;900';
	$families[] = 'family=Suez+One';
	return 'https://fonts.googleapis.com/css2?' . implode( '&', array_unique( $families ) ) . '&display=swap';
}

function kls_enqueue() {
	wp_enqueue_style( 'kls-fonts', kls_fonts_url(), array(), null );
	wp_enqueue_style( 'kls-studio', KLS_URL . 'assets/studio.css', array(), KLS_VERSION );
	wp_enqueue_script( 'kls-studio', KLS_URL . 'assets/studio.js', array(), KLS_VERSION, true );
}

/**
 * The shirt (3.12): until our own shirt tool is built, the custom shirt is the Zakeke product page. Its photos are
 * media-library images found by their slug (uploaded 3.12): kl-landing-shirt-1..3. Used by the page and by the tool's
 * "change product" sheet.
 */
function kls_media_url( $slug ) {
	$a = get_posts( array( 'post_type' => 'attachment', 'name' => $slug, 'numberposts' => 1, 'post_status' => 'inherit' ) );
	return $a ? wp_get_attachment_url( $a[0]->ID ) : '';
}

/** The free-shipping threshold of the shipping zones (the lowest enabled "free shipping" with a minimum), 0 if none. */
function kls_free_ship_min() {
	if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
		return 0;
	}
	$min = 0;
	foreach ( WC_Shipping_Zones::get_zones() as $z ) {
		foreach ( $z['shipping_methods'] as $m ) {
			if ( 'free_shipping' === $m->id && 'yes' === $m->enabled && (float) $m->get_option( 'min_amount' ) > 0 ) {
				$v   = (float) $m->get_option( 'min_amount' );
				$min = $min ? min( $min, $v ) : $v;
			}
		}
	}
	return $min;
}

function kls_shirt_info() {
	$cols = kls_shirt_colors();
	$from = $cols ? min( array_map( function ( $c ) { return (float) $c['price']; }, $cols ) ) : 119.0;
	return array(
		'url'   => apply_filters( 'kls_landing_shirt_url', home_url( '/product/custom-shirt/' ) ),
		'imgs'  => array_values( apply_filters( 'kls_landing_shirt_imgs', array_filter( array( kls_media_url( 'kl-landing-shirt-4' ) /* 16.12: a real order, #25833 "2007" */, kls_media_url( 'kl-landing-shirt-1' ), kls_media_url( 'kl-landing-shirt-2' ), kls_media_url( 'kl-landing-shirt-3' ) ) ) ) ),
		'price' => $from, // the cheapest shirt, and with the print (settings 'shirt_print'): ₪119 + ₪100 by default
		'total' => $from + (float) kls_settings()['shirt_print'],
		'colors' => $cols, // the shirt in the tool itself (3.12, pricing.php)
	);
}

/**
 * What the custom-design page offers (15.12.2026): the caps by cut and the garments, each colour in stock with its photo and
 * price, so the block on the page is drawn at once (no wait for the tool). The ids are what the tool opens with (?v=).
 */
function kls_landing_data() {
	$model = kls_cap_model();
	$s     = kls_settings();
	$caps  = array();
	foreach ( kls_variants() as $v ) {
		if ( ! $v['stock'] ) {
			continue;
		}
		$k = $v['shape'];
		if ( ! isset( $caps[ $k ] ) ) {
			$caps[ $k ] = array( 'k' => $k, 'name' => $model['shapes'][ $k ]['name'] ?? $k, 'price' => (float) $v['price'], 'colors' => array() );
		}
		$caps[ $k ]['price']    = min( $caps[ $k ]['price'], (float) $v['price'] );
		$caps[ $k ]['colors'][] = array( 'id' => $v['id'], 'name' => $v['name'], 'hex' => $v['hex'], 'img' => $v['img']['front'], 'price' => (float) $v['price'] );
	}
	$garm = array();
	foreach ( kls_garments() as $g => $info ) {
		$cols = array();
		foreach ( kls_shirt_colors( $g ) as $c ) {
			if ( ! $c['sizes'] || ! array_filter( $c['stock'] ) ) {
				continue;
			}
			$cols[] = array( 'id' => (int) reset( $c['sizes'] ), 'name' => $c['name'], 'hex' => $c['hex'], 'img' => $c['img']['front'], 'back' => $c['img']['back'], 'price' => (float) $c['price'], 'prices' => $c['prices'], 'stock' => $c['stock'] );
		}
		if ( $cols ) {
			$garm[] = array( 'k' => $g, 'name' => $info['name'], 'colors' => $cols );
		}
	}
	return array(
		'caps'       => array_values( $caps ),
		'garments'   => $garm,
		'embroidery' => (float) min( $s['type_price'] ), // the cheapest embroidery, shown as "+ רקמה מ-₪…"
		'print'      => (float) $s['shirt_print'],
	);
}

/**
 * The custom-design page. 15.12.2026 (the owner: "כן, להעלות"): one block in the old custom page's style, pick what to design,
 * the cut, colour and size, and "התחילו לעצב" opens the tool full screen with it (?v=, ?size=). Under it the sliders, small.
 * The sliders are drawn from the tool's own lists (window.klsTiles in a hidden frame) and a tap opens that cap in the tool.
 * (3.12–15.12 it was a photo strip and two big ways in, a cap or a shirt.)
 */
function kls_shortcode() {
	if ( ! function_exists( 'WC' ) ) {
		return '';
	}
	$shirt = kls_shirt_info();
	if ( $shirt['colors'] ) { // the shirt opens in our tool now (3.12), not in the Zakeke page
		$shirt['url'] = add_query_arg( array( 'kiosk' => '1', 'make' => 'shirt' ), get_permalink() );
	}
	$repl = array(
		'{{DATA}}'      => wp_json_encode( kls_landing_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ),
		'{{KIOSKBASE}}' => esc_url( add_query_arg( 'kiosk', '1', get_permalink() ) ),
		'{{TOOL}}'      => esc_url( add_query_arg( 'embed', '1', get_permalink() ) ),
		'{{KIOSK}}'     => esc_url( add_query_arg( array( 'kiosk' => '1', 'make' => 'cap' ), get_permalink() ) ),
		'{{SHIRT}}'     => esc_url( $shirt['url'] ),
		'{{STAM}}'      => esc_url_raw( add_query_arg( array( 'kls_font' => 'stam', 'ver' => KLS_VERSION ), home_url( '/' ) ) ),
		'{{SHIRTIMGS}}' => implode( '', array_map( function ( $u ) use ( $shirt ) { return '<a class="card" href="' . esc_url( $shirt['url'] ) . '"><span class="img"><img src="' . esc_url( $u ) . '" alt="" loading="lazy"></span></a>'; }, $shirt['imgs'] ) ),
	);
	return strtr( kls_landing_html(), $repl );
}

function kls_landing_html() {
	return <<<'KLSLANDING'
<div class="kll" dir="rtl">
<style>
body.kls-page .page-header,body.kls-page .entry-title{display:none} /* the block has its own title */
body.kls-page .site-main,body.kls-page .page-content{margin-top:0;padding-top:0}
.kll{--ink:#171717;--gold:#AE8E42;--cream:#F4EEE1;--line:#DDD3BD;--sub:#6B6B69;--muted:#BDB7AA;font-family:Heebo,system-ui,sans-serif;color:var(--ink);margin:0 calc(50% - 50vw);width:100vw;overflow:hidden;overflow:clip}
.kll *{box-sizing:border-box}.kll a{color:inherit;text-decoration:none}
.kll .w{max-width:1240px;margin:0 auto;padding:0 16px}
/* the one block (15.12.2026, the owner: "כן, להעלות"): the old custom-design page's style, the start goes into the tool */
.kll .one{padding:26px 0 8px}
.kll .one h1{font-size:40px;font-weight:900;line-height:1.05;margin:0 0 6px;letter-spacing:-.02em}
.kll .one h1 i,.kll .one h2 i{font-style:normal;color:var(--gold)}
.kll .one .sub{font-size:17px;font-weight:500;color:var(--sub);margin:0 0 18px}
.kll .one .lbl{font-weight:900;font-size:15px;margin:0 0 10px}
.kll .one .lbl span{color:var(--sub);font-weight:500}
.kll .kl-tag{display:inline-block;background:var(--ink);color:var(--gold);font-size:11px;font-weight:700;padding:1px 7px;line-height:1.6}
.kll .kinds{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:0 0 24px}
.kll .kind{position:relative;display:flex;align-items:center;gap:10px;border:1px solid var(--line);border-radius:4px;background:#fff;padding:8px 10px;cursor:pointer;font:inherit;color:var(--ink);text-align:right}
.kll .kind img{width:56px;height:56px;object-fit:contain;flex:0 0 56px}
.kll .kind b{display:block;font-size:17px;font-weight:900;line-height:1.1}
.kll .kind small{display:block;font-size:12px;color:var(--sub);margin-top:2px}
.kll .kind .kl-tag{position:absolute;top:-10px;left:10px}
.kll .kind .ck{position:absolute;top:6px;left:6px;width:20px;height:20px;border-radius:50%;background:var(--ink);color:#fff;font-size:11px;font-weight:700;display:none;place-items:center}
.kll .kind.on{border-color:var(--ink);box-shadow:inset 0 0 0 1px var(--ink)}
.kll .kind.on .ck{display:grid}
.kll .kind.on .kl-tag{display:none}
.kll .kind:hover{border-color:var(--ink)}
.kll .main{display:grid;grid-template-columns:1fr 1.1fr;gap:48px;align-items:start}
.kll .main>.opts{grid-column:1;grid-row:1}.kll .main>.pv{grid-column:2;grid-row:1} /* RTL: the options on the right, the product on the left */
.kll .pv{position:relative;aspect-ratio:1/1;border:1px solid #EEE9DD;display:grid;place-items:center;background:#fff}
.kll .pv img{width:86%;height:86%;object-fit:contain;transition:opacity .18s}
.kll .pv img.out{opacity:0}
.kll .chip{position:absolute;top:12px;right:12px;background:var(--ink);color:#fff;font-size:13px;font-weight:700;padding:6px 12px;display:flex;align-items:center;gap:8px}
.kll .chip i{width:14px;height:14px;border-radius:50%;box-shadow:0 0 0 1.5px #fff}
.kll .side{position:absolute;top:12px;left:12px;display:flex;border:1px solid var(--ink);border-radius:4px;overflow:hidden}
.kll .side:empty{display:none}
.kll .side button{border:0;background:#fff;color:var(--ink);font:inherit;font-size:13px;font-weight:700;padding:5px 12px;cursor:pointer}
.kll .side button.on{background:var(--ink);color:#fff}
.kll .opts h2{font-size:28px;font-weight:900;margin:0 0 4px;line-height:1.1}
.kll .opts .what{font-size:15px;color:var(--sub);margin:0 0 20px}
.kll .step{margin-bottom:20px}
.kll .seg{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.kll .seg button{min-height:52px;border:1px solid var(--ink);border-radius:4px;background:#fff;color:var(--ink);font:inherit;cursor:pointer;display:flex;align-items:center;justify-content:space-between;padding:0 14px}
.kll .seg button b{font-size:16px;font-weight:700}
.kll .seg button em{font-style:normal;font-size:14px}
.kll .seg button.on{background:var(--ink);color:#fff}
.kll .hint{font-size:13px;color:var(--sub);margin-top:6px}
.kll .colors{display:flex;flex-wrap:wrap;gap:9px}
.kll .color{position:relative;width:42px;height:42px;border-radius:50%;border:0;padding:3px;background:#fff;box-shadow:inset 0 0 0 1px #CFC6B2;cursor:pointer;flex:0 0 42px}
.kll .color i{display:block;width:100%;height:100%;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.08)}
.kll .color.on{box-shadow:0 0 0 3px #fff,0 0 0 5px var(--ink)}
.kll .sizes{display:grid;grid-template-columns:repeat(6,1fr);gap:8px}
.kll .size{min-height:46px;border:1px solid var(--ink);border-radius:4px;background:#fff;color:var(--ink);font:inherit;font-weight:700;font-size:15px;cursor:pointer;padding:0}
.kll .size.on{background:var(--ink);color:#fff}
.kll .size:disabled{border-color:#D6D6D3;color:#BDBDBA;cursor:default;text-decoration:line-through}
.kll .bar{display:flex;align-items:center;gap:16px;margin-top:6px}
.kll .price{font-size:24px;font-weight:900;white-space:nowrap}
.kll .price small{display:block;font-size:12px;font-weight:400;color:var(--sub)}
.kll .start{flex:1;max-width:340px;min-height:58px;border:1px solid var(--ink);border-radius:4px;background:var(--ink);color:#fff;font:inherit;font-weight:700;font-size:17px;cursor:pointer}
.kll .start:disabled{background:#BDBDBA;border-color:#BDBDBA;cursor:default}
.kll .list{margin-top:22px;border-top:1px solid var(--line);border-bottom:1px solid var(--line);padding:12px 0;font-size:14px;line-height:2}
.kll .help{display:flex;align-items:center;justify-content:center;gap:8px;max-width:340px;min-height:48px;margin-top:10px;border:1px solid var(--ink);border-radius:4px;background:#fff;color:var(--ink);font-weight:500;font-size:15px}
.kll .help svg{width:20px;height:20px;flex:none}
.kll .help:hover{background:var(--ink);color:#fff}
@media (max-width:767px){.kll .help{max-width:none}}
.kll button:focus-visible{outline:3px solid var(--gold);outline-offset:2px}
@media (max-width:900px){.kll .main{gap:28px}}
@media (max-width:767px){
  .kll .one{padding-top:18px}
  .kll .one h1{font-size:30px}
  .kll .one .sub{font-size:15px;margin-bottom:14px}
  .kll .kinds{gap:6px;margin-bottom:14px}
  .kll .kind{flex-direction:column;gap:2px;padding:6px 4px 7px;text-align:center}
  .kll .kind img{width:52px;height:52px;flex-basis:auto}
  .kll .kind b{font-size:13px}
  .kll .kind small{display:none}
  .kll .kind .kl-tag{top:-9px;left:auto;right:3px;font-size:10px;padding:0 5px}
  .kll .kind .ck{top:3px;left:3px;width:16px;height:16px;font-size:9px}
  .kll .main{display:block}
  .kll .pv{margin-bottom:16px}
  .kll .opts h2,.kll .opts .what{display:none}
  .kll .colors{flex-wrap:nowrap;overflow-x:auto;padding:6px 6px 8px;scrollbar-width:none}
  .kll .colors::-webkit-scrollbar{display:none}
  .kll .color{width:38px;height:38px;flex-basis:38px}
  .kll .sizes{gap:5px}
  .kll .size{min-height:44px;font-size:13px}
  /* 16.12 audit: sticky did not hold (its column starts below the first screen), so the button sat below the fold; now it is always at the bottom. The end padding keeps the price clear of the accessibility button */
  .kll .bar{margin-top:16px} /* 16.12 (the owner: "אני לא רוצה את זה צף"): a plain button in the page, under the options, on a phone too */

  .kll .start{max-width:none}
}
.kll .sticker{position:absolute;top:-10px;left:-6px;width:62px;height:62px;border-radius:50%;background:var(--ink);color:#fff;font:400 12px/1.05 'Suez One',serif;display:grid;place-items:center;text-align:center;transform:rotate(-12deg);z-index:2}
.kll .facts{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px 12px;margin-top:14px;padding:10px 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line);font-size:12.5px;color:var(--sub)}
.kll .facts span{display:flex;align-items:center;gap:5px}.kll .facts span::before{content:"✱";color:var(--gold);font-size:11px}
/* the sliders, small */
.kll .sec{padding:16px 0 2px}
.kll .hd{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:8px}
.kll .hd h3{font-weight:500;font-size:17px;margin:0}
.kll .more{font-size:13px;box-shadow:inset 0 -1px var(--gold);padding-bottom:2px;white-space:nowrap}
.kll .rail{display:flex;gap:8px;overflow-x:auto;scrollbar-width:none;padding:0 16px 6px;margin:0 -16px;scroll-snap-type:x proximity}
.kll .rail::-webkit-scrollbar{display:none}
.kll .card{display:block;flex:0 0 104px;min-width:0;scroll-snap-align:start;cursor:pointer;border:0;background:none;padding:0;font:inherit;text-align:right;color:inherit}
.kll .card .img{display:block;position:relative;aspect-ratio:1;overflow:hidden;background:#fff;box-shadow:inset 0 0 0 1px var(--line)}
.kll .card .img>svg{width:100%;height:100%;display:block}
.kll .card .img>img{width:100%;height:100%;object-fit:contain;display:block}
.kll .card .img.idea img{position:absolute;display:block;max-width:none;height:auto;object-fit:fill}.kll .card .img.idea img.art{object-fit:contain}
.kll .card b{display:block;font-weight:500;font-size:12.5px;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.kll .card small{display:none}
.kll .cats{display:flex;gap:5px;overflow-x:auto;scrollbar-width:none;margin:0 -16px 8px;padding:0 16px}.kll .cats button{flex:none;border:1px solid var(--ink);border-radius:4px;padding:4px 10px;font:500 12.5px Heebo,sans-serif;background:#fff;color:var(--ink);cursor:pointer}.kll .cats button.on{background:var(--ink);color:#fff}
.kll .wait{min-height:104px;display:grid;place-items:center;color:var(--sub);font-size:13px;width:100%}
.kll .end{height:26px}
.kll .hidden-tool{position:fixed;width:390px;height:700px;left:0;top:0;border:0;visibility:hidden;pointer-events:none;z-index:-1} /* loaded only to draw the sliders */
@media (min-width:821px){.kll .w{padding:0 20px}.kll .strip{height:160px}.kll .strip h1{font-size:40px}.kll .pick{padding-top:28px}.kll .pick h2{font-size:32px}.kll .two{max-width:640px;gap:16px}.kll .go .im{aspect-ratio:4/3}.kll .facts{max-width:640px}.kll .card{flex-basis:150px}.kll .rail{margin:0;padding:0 0 6px}.kll .cats{margin:0 0 8px;padding:0}}
/* 16.12.2026, style 3 "לילה" (the owner chose it from mockups/studio-landing-v3, with his own words on top): a black band with
   the title and the products on white tiles, the block on white, a gold marquee, and the strips on black. The products stay in black. */
.kll .band{background:var(--ink);color:#fff}
.kll .top{position:relative;padding:30px 0 18px;padding-left:100px}
.kll .top h1{font-size:72px;font-weight:900;line-height:.95;letter-spacing:-.02em;margin:0}
.kll .top h1 i{font-style:normal;color:var(--gold)}
.kll .top h1 span{display:block;font-size:.5em;line-height:1.1;color:var(--cream);margin-top:10px;letter-spacing:-.01em}
.kll .top .sub{font-size:17px;color:#cfcfcf;margin:12px 0 0}
.kll .top .sticker{top:30px;left:0;width:80px;height:80px;font-size:14px;background:var(--gold);color:var(--ink)}
.kll .band .lbl{font-weight:500;font-size:15px;color:#bbb;margin:0 0 10px}
.kll .band .kinds{margin:0;padding-bottom:24px}
.kll .band .kind{flex-direction:column;gap:4px;padding:10px 8px 12px;text-align:center;border:0;outline:1px solid transparent}
.kll .band .kind img{width:70%;height:auto;aspect-ratio:1;flex:none;max-width:150px}
.kll .band .kind:hover{border:0;outline-color:#bbb}
.kll .band .kind.on{outline:3px solid var(--gold);outline-offset:-3px;box-shadow:none}
.kll .band .kind .ck{background:var(--gold);color:var(--ink)}
.kll .band .kind .kl-tag{top:8px;left:auto;right:8px}
.kll .band .kind.on .kl-tag{display:inline-block}
.kll .one{padding-top:24px}
.kll .one .lbl em{font-style:normal;color:var(--gold);font-weight:900;margin-left:4px}
.kll .seg button{flex-direction:column;align-items:stretch;justify-content:center;gap:3px;padding:10px 14px;min-height:64px;text-align:right}
.kll .seg .cn{display:flex;justify-content:space-between;align-items:baseline;gap:8px}
.kll .seg small{font-size:13px;color:var(--sub)}
.kll .seg button.on small{color:#cfcfcf}
.kll .mq{overflow:hidden;white-space:nowrap;background:var(--gold);color:var(--ink);font-weight:500;font-size:14px;padding:9px 0;margin-top:26px}
.kll .mq span{display:inline-block;animation:kllmq 28s linear infinite}
.kll .mq i{font-style:normal;color:#fff;margin:0 14px}
@keyframes kllmq{from{transform:translateX(0)}to{transform:translateX(50%)}}
@media (prefers-reduced-motion:reduce){.kll .mq span{animation:none}}
.kll .night{background:var(--ink);color:#fff;padding:10px 0 12px}
.kll .night .cats button{background:transparent;color:#fff;border-color:#fff}
.kll .night .cats button.on{background:#fff;color:var(--ink)}
.kll .night .wait{color:#aaa}
/* 16.12, second note ("מחובר לתחתית במקום להיות חלק מהדף"): on a computer not a full-width strip but a box in the options column that sticks to the bottom of the screen while scrolling the options */
@media (min-width:768px){
  .kll .bar{margin-top:16px}
}
/* 16.12 (the owner: "לא צריך לרשום את המחיר שם בתוך הכפתור"): the floating bar is only the button, on a phone and a computer */
.kll .bar .price{display:none}
.kll .bar .start{flex:1;max-width:none}
@media (max-width:767px){
  .kll .top{padding:22px 0 14px;padding-left:70px}
  .kll .top h1{font-size:46px}
  .kll .top h1 span{font-size:.44em;margin-top:8px}
  .kll .top .sub{font-size:15px}
  .kll .top .sticker{top:22px;width:62px;height:62px;font-size:12px}
  .kll .band .kinds{gap:6px;padding-bottom:18px}
  .kll .band .kind{padding:6px 3px 8px}
  .kll .band .kind img{width:88%}
  .kll .band .kind .kl-tag{top:3px;right:3px}
  .kll .one{padding-top:18px}
  .kll .mq{margin-top:18px}
}
</style>
<div id="kll-one">
<div class="band"><div class="w">
  <div class="top">
    <h1>עיצוב אישי<i>.</i><span>רוקמים לכם כובע בעיצוב אישי</span></h1>
    <p class="sub">הלוגו או הטקסט שלכם, ברקמה על כובע</p>
    <div class="sticker" aria-hidden="true">גם כובע<br>אחד</div>
  </div>
  <div class="lbl">מה מעצבים?</div>
  <div class="kinds" role="radiogroup" aria-label="מה מעצבים"></div>
</div></div>
<div class="w">
<section class="one">
  <div class="main">
    <div class="pv"><img id="kll-img" alt=""><div class="chip"><i id="kll-dot"></i><span id="kll-cname"></span></div><div class="side" id="kll-side"></div></div>
    <div class="opts">
      <h2><span id="kll-title"></span><i>.</i></h2>
      <p class="what" id="kll-what"></p>
      <div id="kll-steps"></div>
      <div class="bar"><div class="price" id="kll-price"></div><button type="button" class="start" id="kll-go"></button></div>
      <a class="help" href="https://wa.me/97239385005?text=%D7%94%D7%99%D7%99%2C%20%D7%90%D7%A9%D7%9E%D7%97%20%D7%9C%D7%A2%D7%96%D7%A8%D7%94%20%D7%91%D7%A2%D7%99%D7%A6%D7%95%D7%91%20%D7%90%D7%99%D7%A9%D7%99" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3c-.2.3-.9.9-.9 2.2s.9 2.5 1 2.7c.1.2 1.8 2.8 4.4 3.9 1.6.7 2.3.8 3.1.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.2-.2-.5-.3z"/></svg>צריכים עזרה? כתבו לנו ב-WhatsApp</a>
      <div class="list">✓ בלי מינימום, גם פריט אחד<br>✓ מוכן תוך 2 ימי עסקים מההזמנה<br>✓ משלוח עד 4 ימי עסקים</div>
    </div>
  </div>
</section>
</div>
</div>
<div class="mq" aria-hidden="true"><span>גם כובע אחד <i>✱</i> בלי מינימום <i>✱</i> מוכן תוך 2 ימי עסקים מההזמנה <i>✱</i> משלוח עד 4 ימי עסקים <i>✱</i> נחלת בנימין 13 <i>✱</i> גם כובע אחד <i>✱</i> בלי מינימום <i>✱</i> מוכן תוך 2 ימי עסקים מההזמנה <i>✱</i> משלוח עד 4 ימי עסקים <i>✱</i> נחלת בנימין 13 <i>✱</i></span></div>
<script>
(function () {
  // the products, prices and stock come from the site (kls_landing_data); "התחילו לעצב" opens the tool with that product
  var D = {{DATA}}, BASE = '{{KIOSKBASE}}'.replace(/&(amp|#038);/g, '&');
  var DESC = { dad: "גזרה נמוכה, בד רך ונוח", baseball: "גזרה גבוהה ומובנית" }, BOTH = "בשתי הגזרות: 100% כותנה ורצועה אחורית מתכווננת"; // 16.12: from the cap pages on the site
  var LONG = { ls: 'חולצת שרוול ארוך' };
  var root = document.getElementById('kll-one'); if (!root || !D) return;
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  var kinds = [];
  if (D.caps.length) kinds.push({ k: 'cap', n: 'כובע', small: D.caps.map(function (c) { return c.name; }).join(' או '), img: D.caps[0].colors[black(D.caps[0].colors)].img });
  D.garments.forEach(function (g, i) { kinds.push({ k: g.k, n: g.name, small: 'הדפס בחזית ובגב', img: g.colors[black(g.colors, g.k)].img, isNew: g.k !== 'shirt', gi: i }); });
  if (!kinds.length) { root.hidden = true; return; }
  function black(list, k) { // 16.12 (the owner): the cap in black, the shirt in white, the long sleeve in beige (cream), the hoodie in grey
    var names = list.map(function (c) { return c.name; }), want = { shirt: "לבן", sweat: "אפור", ls: "בז'" }[k] || "שחור", i = names.indexOf(want);
    if (i < 0) i = names.indexOf("שחור"); return i < 0 ? 0 : i; }
  var st = { k: kinds[0].k, shape: 0, c: D.caps.length ? black(D.caps[0].colors) : 0, g: 0, side: "front", size: null };
  var kw = root.querySelector('.kinds');
  kinds.forEach(function (it) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'kind'; b.dataset.k = it.k; b.setAttribute('role', 'radio');
    b.innerHTML = (it.isNew ? '<span class="kl-tag">חדש</span>' : '') + '<span class="ck">✓</span><img src="' + esc(it.img) + '" alt=""><span><b>' + esc(it.n) + '</b><small>' + esc(it.small) + '</small></span>';
    b.onclick = function () { if (st.k === it.k) return; st.k = it.k; st.c = black(it.gi != null ? D.garments[it.gi].colors : D.caps[st.shape].colors, it.k); st.side = 'front'; st.size = null; if (it.gi != null) st.g = it.gi; render(); };
    kw.appendChild(b);
  });
  function setImg(src, alt) {
    var img = $('kll-img'); if (img.dataset.src === src) return;
    img.dataset.src = src; img.classList.add('out');
    var pre = new Image(); pre.onload = pre.onerror = function () { if (img.dataset.src !== src) return; img.src = src; img.alt = alt; requestAnimationFrame(function () { img.classList.remove("out"); }); }; pre.src = src; // a later pick wins
  }
  function colorRow(list, cur, pick) {
    var w = document.createElement('div'); w.className = 'colors'; w.setAttribute('role', 'radiogroup'); w.setAttribute('aria-label', 'צבע');
    list.forEach(function (c, i) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'color' + (i === cur ? ' on' : '');
      b.setAttribute('role', 'radio'); b.setAttribute('aria-checked', i === cur); b.setAttribute('aria-label', c.name); b.title = c.name;
      b.innerHTML = '<i style="background:' + esc(c.hex) + '"></i>'; b.onclick = function () { pick(i); }; w.appendChild(b);
    });
    return w;
  }
  function step(label, el) { var s = document.createElement('div'); s.className = 'step'; s.innerHTML = '<div class="lbl">' + label + '</div>'; s.appendChild(el); return s; }
  function go(id, size) { location.href = BASE + (BASE.indexOf('?') < 0 ? '?' : '&') + 'v=' + id + (size ? '&size=' + encodeURIComponent(size) : ''); }
  function render() {
    kw.querySelectorAll('.kind').forEach(function (b) { var on = b.dataset.k === st.k; b.classList.toggle('on', on); b.setAttribute('aria-checked', on); });
    var steps = $('kll-steps'), sd = $('kll-side'), btn = $('kll-go'); steps.innerHTML = ''; sd.innerHTML = '';
    if (st.k === 'cap') {
      var sh = D.caps[st.shape], c = sh.colors[st.c];
      $('kll-title').textContent = 'כובע בעיצוב אישי'; $('kll-what').textContent = kinds[0].small;
      if (D.caps.length > 1) {
        var seg = document.createElement('div'); seg.className = 'seg'; seg.setAttribute('role', 'radiogroup');
        D.caps.forEach(function (s, i) {
          var b = document.createElement('button'); b.type = 'button'; b.className = i === st.shape ? 'on' : '';
          b.innerHTML = "<span class=\"cn\"><b>" + esc(s.name) + "</b><em>₪" + Math.round(s.price) + "</em></span>" + (DESC[s.k] ? "<small>" + esc(DESC[s.k]) + "</small>" : "");
          b.onclick = function () { var name = sh.colors[st.c].name; st.shape = i; var j = s.colors.map(function (x) { return x.name; }).indexOf(name); st.c = j < 0 ? 0 : j; render(); };
          seg.appendChild(b);
        });
        var s1 = step("<em>1</em> בוחרים גזרה", seg);
        var h = document.createElement("div"); h.className = "hint"; h.textContent = BOTH; s1.appendChild(h);
        steps.appendChild(s1);
      }
      steps.appendChild(step((D.caps.length > 1 ? "<em>2</em> " : "<em>1</em> ") + 'בוחרים צבע <span>· ' + esc(c.name) + '</span>', colorRow(sh.colors, st.c, function (i) { st.c = i; render(); })));
      setImg(c.img, sh.name + ', ' + c.name);
      $('kll-dot').style.background = c.hex; $('kll-cname').textContent = sh.name + ' · ' + c.name;
      $('kll-price').innerHTML = '₪' + Math.round(c.price) + (D.embroidery ? '<small>+ רקמה מ-₪' + Math.round(D.embroidery) + '</small>' : '');
      btn.disabled = false; btn.textContent = 'התחילו לעצב ←';
      btn.onclick = function () { go(c.id); };
    } else {
      var g = D.garments[st.g], gc = g.colors[st.c];
      $('kll-title').textContent = (LONG[g.k] || g.name) + ' בעיצוב אישי'; $('kll-what').textContent = (LONG[g.k] || g.name) + ' · הדפס בחזית ובגב';
      [['front', 'חזית'], ['back', 'גב']].forEach(function (s) {
        if (s[0] === 'back' && !gc.back) return;
        var b = document.createElement('button'); b.type = 'button'; b.textContent = s[1]; b.className = st.side === s[0] ? 'on' : '';
        b.onclick = function () { st.side = s[0]; render(); }; sd.appendChild(b);
      });
      steps.appendChild(step('<em>1</em> בוחרים צבע <span>· ' + esc(gc.name) + '</span>', colorRow(g.colors, st.c, function (i) { st.c = i; if (st.size && !g.colors[i].stock[st.size]) st.size = null; render(); })));
      var sz = document.createElement('div'); sz.className = 'sizes'; sz.setAttribute('role', 'radiogroup');
      Object.keys(gc.stock).forEach(function (s) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'size' + (st.size === s ? ' on' : ''); b.textContent = s;
        if (!gc.stock[s]) { b.disabled = true; b.setAttribute('aria-label', s + ' אזל'); }
        b.onclick = function () { st.size = s; render(); }; sz.appendChild(b);
      });
      steps.appendChild(step("<em>2</em> בוחרים מידה" + (st.size ? ' <span>· ' + esc(st.size) + '</span>' : ''), sz));
      setImg(st.side === 'back' && gc.back ? gc.back : gc.img, g.name + ', ' + gc.name);
      $('kll-dot').style.background = gc.hex; $('kll-cname').textContent = g.name + ' · ' + gc.name;
      var p = st.size && gc.prices && gc.prices[st.size] ? gc.prices[st.size] : gc.price;
      $('kll-price').innerHTML = '₪' + Math.round(p) + (D.print ? '<small>+ ₪' + Math.round(D.print) + ' הדפס</small>' : '');
      btn.disabled = !st.size; btn.textContent = st.size ? 'התחילו לעצב ←' : 'בחרו מידה';
      btn.onclick = function () { if (st.size) go(gc.id, st.size); };
    }
  }
  render();
})();
</script>
<div class="night"><div class="w">
  <section class="sec"><div class="hd"><h3>נרקמו אצלנו לאחרונה</h3></div><div class="rail" id="kll-real"><div class="wait">טוענים…</div></div></section>
  <section class="sec"><div class="hd"><h3>השראה מספר הרקמות</h3></div><div class="cats" id="kll-cats"></div><div class="rail" id="kll-ideas"><div class="wait">טוענים…</div></div></section>
  <section class="sec"><div class="hd"><h3>חולצות שהדפסנו</h3><a class="more" href="{{SHIRT}}">לעצב חולצה</a></div><div class="rail">{{SHIRTIMGS}}</div></section>
  <div class="end"></div>
</div></div>
<iframe class="hidden-tool" id="kll-tool" data-src="{{TOOL}}" title="" aria-hidden="true" tabindex="-1"></iframe>
<script>
(function () {
  var f = document.getElementById('kll-tool'), tries = 0, KIOSK = '{{KIOSK}}'.replace(/&(amp|#038);/g, '&'); // the tool is loaded hidden only to draw the sliders from its lists
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function card(t, kind, i) { return '<button type="button" class="card" data-k="' + kind + '" data-i="' + i + '"><span class="img' + (kind === 'idea' ? ' idea' : '') + '">' + t.html + '</span><b>' + esc(t.title) + '</b><small>' + esc(t.sub) + '</small></button>'; }
  function draw() {
    var w = f.contentWindow; if (!w || !w.klsReady || !w.klsTiles) { if (tries++ < 150) setTimeout(draw, 200); return; }
    if (draw.done) return; draw.done = true;
    var d = w.klsTiles(), real = document.getElementById('kll-real'), ideas = document.getElementById('kll-ideas'), cats = document.getElementById('kll-cats'), cur = 'הכול';
    if (d.fonts) { var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = d.fonts; document.head.appendChild(l); }
    if (d.stam) { var fs = document.createElement('style'); fs.textContent = '@font-face{font-family:"Stam Ashkenaz CLM";src:url({{STAM}}) format("truetype");font-display:swap}'; document.head.appendChild(fs); }
    real.innerHTML = d.real.map(function (t, i) { return card(t, 'real', i); }).join('');
    function drawIdeas() { ideas.innerHTML = d.ideas.map(function (t, i) { return cur === 'הכול' || t.cat === cur ? card(t, 'idea', i) : ''; }).join(''); }
    cats.innerHTML = ['הכול'].concat(d.cats).map(function (c) { return '<button type="button" class="' + (c === cur ? 'on' : '') + '">' + esc(c) + '</button>'; }).join('');
    cats.onclick = function (e) { var b = e.target.closest('button'); if (!b) return; cur = b.textContent; [].forEach.call(cats.children, function (x) { x.classList.toggle('on', x === b); }); drawIdeas(); };
    drawIdeas();
    document.querySelector('.kll').addEventListener('click', function (e) {
      var b = e.target.closest('button.card'); if (!b) return;
      // a tap on a cap opens the tool full screen with that cap
      location.href = KIOSK + (KIOSK.indexOf('?') < 0 ? '?' : '&') + 'start=' + (b.dataset.k === 'real' ? 'real' : 'idea') + '-' + b.dataset.i;
    });
  }
  // 29.12: the hidden tool is heavy, so it waits until the sliders are about 800 px away, or 6 s after the page has loaded
  function go() { if (f.getAttribute('src')) return; f.addEventListener('load', draw); f.src = f.getAttribute('data-src'); draw(); }
  if (window.IntersectionObserver) {
    var io = new IntersectionObserver(function (es) { if (es.some(function (e) { return e.isIntersecting; })) { io.disconnect(); go(); } }, { rootMargin: '800px 0px' });
    io.observe(document.getElementById('kll-real'));
    var later = function () { setTimeout(go, 6000); };
    if (document.readyState === 'complete') later(); else window.addEventListener('load', later);
  } else go();
})();
</script>
</div>
KLSLANDING;
}

/**
 * Take over from Zakeke: the base product page (where every "עיצוב אישי" link points) sends visitors to the studio page.
 * Off by default. Turning the setting off brings the product page with Zakeke straight back.
 */
add_action( 'template_redirect', function () {
	$s = kls_settings();
	if ( empty( $s['take_over'] ) || empty( $s['page_id'] ) || ! is_singular( 'product' ) ) {
		return;
	}
	if ( (int) get_queried_object_id() !== (int) $s['product_id'] || 'publish' !== get_post_status( (int) $s['page_id'] ) ) {
		return;
	}
	wp_safe_redirect( get_permalink( (int) $s['page_id'] ), 302 );
	exit;
}, 1 );

/**
 * 16.12.2026 (the owner: "all the fixes", audit items 2 and 3): the same take-over for the garments, and the old custom page.
 * - The shirt, hoodie and long-sleeve product pages (still Zakeke) open the tool on that garment (?kiosk=1&make=...).
 * - The old landing page (/custom-2026/, also reached from /custom/ and /keterlion-by-you/) moves to the studio page for good.
 * Both follow the take_over setting, so turning it off brings the old pages back.
 */
add_action( 'template_redirect', function () {
	$s = kls_settings();
	if ( empty( $s['take_over'] ) || empty( $s['page_id'] ) || 'publish' !== get_post_status( (int) $s['page_id'] ) ) {
		return;
	}
	$studio = get_permalink( (int) $s['page_id'] );
	if ( is_singular( 'product' ) ) {
		$slug = get_post_field( 'post_name', get_queried_object_id() );
		foreach ( kls_garments() as $key => $g ) {
			if ( $g['slug'] === $slug ) {
				wp_safe_redirect( add_query_arg( array( 'kiosk' => '1', 'make' => $key ), $studio ), 302 );
				exit;
			}
		}
		return;
	}
	if ( is_page() && in_array( (int) get_queried_object_id(), array_map( 'intval', (array) apply_filters( 'kls_old_pages', array( 23988 ) ) ), true ) ) {
		wp_safe_redirect( $studio, 301 );
		exit;
	}
}, 1 );

/**
 * Page cache (29.12.2026, the owner: the speed "is the most important"). The custom-design page itself holds nothing personal and
 * no nonce of ours: only photos, prices and the colours in stock. So guests get it from the cache, like the home page.
 * The tool (?kiosk, ?embed, ?d, ?o) and ?classic carry a nonce, the cart and live stock, and stay out of the cache. So do signed-in users.
 * Turn it off with: add_filter( 'kls_cache_page', '__return_false' );
 */
add_action( 'template_redirect', function () {
	if ( ! kls_is_studio_page() ) {
		return;
	}
	$tool = array_intersect_key( $_GET, array_flip( array( 'kiosk', 'embed', 'd', 'o', 'classic' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $tool || is_user_logged_in() || ! apply_filters( 'kls_cache_page', true ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'kl-studio page' );
		return;
	}
	do_action( 'litespeed_control_set_ttl', 12 * HOUR_IN_SECONDS );
} );

/** A new price, stock or product: the cached custom-design page is dropped, once per request. */
function kls_purge_page() {
	static $done = false;
	$s  = kls_settings();
	$id = empty( $s['page_id'] ) ? 0 : (int) $s['page_id'];
	if ( ! $done && $id ) {
		$done = true;
		do_action( 'litespeed_purge_post', $id );
	}
}
foreach ( array( 'woocommerce_update_product', 'woocommerce_update_product_variation', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'update_option_kls_settings' ) as $kls_hook ) {
	add_action( $kls_hook, 'kls_purge_page', 10, 0 );
}

/**
 * The studio as a standalone app (25.11.2026, the owner approved "build it outside WordPress, then connect it"):
 * the plugin prints the studio page itself, without the theme, Elementor or other plugins' scripts, so the tool owns
 * the whole screen. It stays on the same site, so the cart, the session and the wc-ajax endpoints work as before.
 * Turn it off with: add_filter( 'kls_standalone', '__return_false' ); — then the page renders inside the theme again.
 * Other code can print into the head (for example analytics) through the 'kls_standalone_head' action.
 */
add_action( 'template_redirect', function () {
	if ( ! function_exists( 'WC' ) || ! kls_is_studio_page() || ! apply_filters( 'kls_standalone', true ) ) {
		return;
	}
	// The kiosk studio (approved 3.12.2026: "כן" to step 3) is the studio page. The older flow stays reachable at ?classic for now,
	// as a fallback while the kiosk is checked on phones; remove it once the kiosk is live.
	// 3.12: /studio/ is the custom-design page in the site's theme (kls_shortcode). The tool is printed on its own at ?embed=1
	// (inside that page's frame, no brand bar) and at ?kiosk (full screen, with the brand bar); the older flow at ?classic.
	$embed = isset( $_GET['embed'] ); // phpcs:ignore WordPress.Security.NonceVerification
	// 7.12: a design link (/studio/?d=7Hk2pQ, share.php) opens the tool full screen too
	if ( $embed || isset( $_GET['kiosk'] ) || isset( $_GET['d'] ) || isset( $_GET['o'] ) ) { // ?o=: ordering again from an earlier order (16.12) // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'kl-studio kiosk' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		// 3.12: the kiosk adds to the real cart. It gets the endpoints, a nonce, the live price and stock of every cap, and the limits
		$s    = kls_settings();
		$caps = array();
		foreach ( kls_variants() as $v ) {
			$caps[ $v['id'] ] = array( 'price' => $v['price'], 'stock' => $v['stock'] );
		}
		$cfg = array(
			'ajax'   => array( 'upload' => WC_AJAX::get_endpoint( 'kls_upload' ), 'add' => WC_AJAX::get_endpoint( 'kls_add_to_cart' ), 'cart' => WC_AJAX::get_endpoint( 'kls_cart' ), 'share' => WC_AJAX::get_endpoint( 'kls_share' ), 'shared' => WC_AJAX::get_endpoint( 'kls_shared' ), 'save' => WC_AJAX::get_endpoint( 'kls_save' ), 'loginCode' => WC_AJAX::get_endpoint( 'kls_login_code' ), 'loginVerify' => WC_AJAX::get_endpoint( 'kls_login_verify' ), 'orderDesign' => WC_AJAX::get_endpoint( 'kls_order_design' ) ),
			'user'   => is_user_logged_in(), // 16.12: saving designs in the account
			'designsUrl' => wc_get_account_endpoint_url( 'my-designs' ),
			'nonce'  => wp_create_nonce( 'kls' ),
			'caps'   => (object) $caps,
			'maxQty' => (int) $s['max_qty'],
			'cart'   => wc_get_cart_url(),
			'embed'  => $embed,
			'full'   => add_query_arg( 'kiosk', '1', get_permalink() ), // inside the page, the next step opens the tool here, full screen
			// the brand bar (3.12): home page, the site's logo files (the header's lion and wordmark, uploaded 10.2026), items in the cart
			'home'      => home_url( '/' ),
			'cartCount' => WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0,
			'shirt'     => kls_shirt_info(), // "change product" (3.12): the shirt next to the caps
			'garments'  => array_map( function ( $g ) { return array( 'colors' => kls_shirt_colors( $g ) ); }, array_combine( array_keys( kls_garments() ), array_keys( kls_garments() ) ) ), // + the sweatshirt and the long sleeve (15.12)
			// the prices and limits shown in the tool come from the settings too (test 6.12: they were fixed in the tool)
			'price'     => array( 'type' => $s['type_price'], 'extra' => (float) $s['extra'], 'shirtPrint' => (float) $s['shirt_print'], 'shirtTiers' => kls_parse_tiers( $s['shirt_tiers'] ), 'shirtExtra' => (float) $s['shirt_extra'], 'tiers' => kls_tiers(), 'typeTiers' => array( 'gallery' => kls_tiers( 'gallery' ), 'text' => kls_tiers( 'text' ), 'logo' => kls_tiers( 'logo' ) ) ),
			'minLetter' => (float) $s['min_letter'],
			'textMax'   => (int) $s['text_max'],
			'delivery'  => (string) $s['delivery'],
			'freeShip'  => kls_free_ship_min(), // 16.12 audit: "₪X more for free shipping" in the cart
			'b2b'       => $s['b2b_url'] ?: ( ( $b2b = get_page_by_path( 'b2b-2026' ) ) ? get_permalink( $b2b ) : '' ), // "24 ומעלה" links here (UX review 6.12)
			'shirtSizes' => kls_shirt_sizes(),
			// the site's header in the tool (7.12, option B): its main menu and the running strip above it (from 900 px)
			'nav'       => kls_site_nav(),
			'strip'     => (string) apply_filters( 'kls_strip', 'משלוח חינם מעל ₪249  ✱  איסוף עצמי מנחלת בנימין 13  ✱  עיצוב אישי' ),
		);
		$up = wp_upload_dir();
		foreach ( array( 'lion' => '2026/10/kl-lion-black.png', 'mark' => '2026/10/kl-wordmark-black.png' ) as $k => $rel ) {
			$file = apply_filters( 'kls_brand_' . $k, $rel );
			if ( $file && file_exists( trailingslashit( $up['basedir'] ) . $file ) ) {
				$cfg[ $k ] = trailingslashit( $up['baseurl'] ) . $file;
			}
		}
		$boot = '<script>window.KLS_BASE=' . wp_json_encode( KLS_URL . 'assets/' ) . ';window.KLS_VER=' . wp_json_encode( KLS_VERSION ) . ';window.KLS_CFG=' . wp_json_encode( $cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>';
		// the page's own head: title, canonical, icon, noindex while the site is hidden from search, and whatever other code
		// prints through 'kls_standalone_head' (analytics and pixels go there before the kiosk goes live)
		$icon = get_site_icon_url( 192 );
		$head = '<title>' . esc_html( get_the_title() . ' | ' . get_bloginfo( 'name' ) ) . '</title>'
			. ( get_option( 'blog_public' ) ? '' : '<meta name="robots" content="noindex,nofollow">' )
			. '<link rel="canonical" href="' . esc_url( get_permalink() ) . '">'
			. ( $icon ? '<link rel="icon" href="' . esc_url( $icon ) . '">' : '' );
		ob_start();
		do_action( 'kls_standalone_head' );
		$head .= ob_get_clean();
		$html  = preg_replace( '#<title>.*?</title>#s', '', kls_kiosk_prototype_html(), 1 );
		echo str_replace( '<meta charset="utf-8">', '<meta charset="utf-8">' . $boot . $head, $html ); // phpcs:ignore
		exit;
	}
	if ( ! isset( $_GET['classic'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return; // the custom-design page itself: the theme prints it, with the shortcode
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // live prices, stock and a nonce
	}
	do_action( 'litespeed_control_set_nocache', 'kl-studio standalone' );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	$cfg              = kls_front_config();
	$cfg['standalone'] = true;
	$json              = wp_json_encode( $cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
	$icon              = get_site_icon_url( 192 );
	?><!doctype html>
<html lang="he" dir="rtl" class="kls-standalone">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?php echo esc_html( get_the_title() . ' | ' . get_bloginfo( 'name' ) ); ?></title>
<?php if ( ! get_option( 'blog_public' ) ) : ?><meta name="robots" content="noindex,nofollow">
<?php endif; ?>
<link rel="canonical" href="<?php echo esc_url( get_permalink() ); ?>">
<?php if ( $icon ) : ?><link rel="icon" href="<?php echo esc_url( $icon ); ?>">
<?php endif; ?>
<meta name="theme-color" content="#ffffff">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url( kls_fonts_url() ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( KLS_URL . 'assets/studio.css?ver=' . KLS_VERSION ); ?>">
<?php do_action( 'kls_standalone_head' ); ?>
</head>
<body>
<div id="kl-studio" class="kls"><noscript>כדי לעצב כובע צריך להפעיל JavaScript בדפדפן.</noscript></div>
<script type="application/json" id="kls-config"><?php echo $json; // phpcs:ignore -- JSON with tags escaped ?></script>
<script src="<?php echo esc_url( KLS_URL . 'assets/studio.js?ver=' . KLS_VERSION ); ?>"></script>
</body>
</html>
<?php
	exit;
}, 5 );

/** The kiosk studio page (mockups/studio-kiosk/index.html, built 1.12–3.12.2026), served at /studio/. Edit the mockup and copy it here. */
function kls_kiosk_prototype_html() {
	return <<<'KLSKIOSK'
<!doctype html>
<html lang="he" dir="rtl">
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>עיצוב אישי לכובעים | כתרליון</title>
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Heebo:wght@400;500;600;700;800;900&family=Arimo:wght@700&family=Frank+Ruhl+Libre:wght@700;900&family=David+Libre:wght@700&family=Assistant:wght@700&family=Noto+Sans+Hebrew:wght@700&family=Suez+One&family=Secular+One&family=Rubik:wght@700&family=Bellefair&family=Playpen+Sans+Hebrew:wght@700&family=Archivo:wght@800&family=Tinos:wght@700&family=Anton&family=Arvo:wght@700&family=Fredoka:wght@700&family=IBM+Plex+Sans+Hebrew:wght@700&family=Karantina:wght@700&family=Miriam+Libre:wght@700&family=Bona+Nova:wght@700&family=Amatic+SC:wght@700&family=Noto+Serif+Hebrew:wght@700&family=UnifrakturMaguntia&family=Graduate&family=Pacifico&family=Jost:wght@700&family=Bodoni+Moda:wght@700&family=EB+Garamond:wght@700&family=Courier+Prime:wght@700&family=Michroma&family=Permanent+Marker&family=Racing+Sans+One&family=Allerta+Stencil&display=swap">
<style>
/* KIOSK prototype (1.12.2026, the owner: "it should feel like McDonald's on a touch screen where you order a custom cap";
   then: "the direction is good, only the design is a bit old and not modern").
   One question per screen · big tiles · one tap chooses · one big button moves on · "my order" always in view.
   Modern skin: white, hairlines and soft shadows, big right-aligned titles, a thin progress bar, a pill button with the price. */
:root{--ink:#111;--sub:#6E6E6A;--line:#ECEAE5;--soft:#F5F4F1;--gold:#AE8E42;--white:#fff;--r:22px;--ease:cubic-bezier(.2,.8,.2,1);color-scheme:light}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{height:100%;margin:0;background:var(--white);color:var(--ink);font-family:'Heebo',system-ui,sans-serif;direction:rtl;overflow:hidden;overscroll-behavior:none;-webkit-font-smoothing:antialiased}
button,input{font:inherit;color:inherit}
button{cursor:pointer}
[hidden]{display:none!important}
.app{position:fixed;inset:0;display:flex;flex-direction:column;padding-bottom:env(safe-area-inset-bottom,0px)}
/* header */
.top{flex:none;display:flex;align-items:center;gap:10px;height:56px;padding:0 12px;padding-top:env(safe-area-inset-top,0px)}
.ib{width:40px;height:40px;border:0;background:none;border-radius:50%;display:grid;place-items:center;flex:none;color:var(--ink)}
.ib:active{background:var(--soft)}
.ib:disabled{visibility:hidden}
.stepl{flex:1;font-size:13px;font-weight:500;color:var(--sub);letter-spacing:.02em}
.order{flex:none;border:1px solid var(--line);background:var(--white);border-radius:999px;height:40px;padding:0 6px 0 14px;display:flex;align-items:center;gap:8px;font-weight:600;font-size:14px;box-shadow:0 1px 2px rgba(0,0,0,.04)}
.order i{font-style:normal;background:var(--ink);color:var(--white);border-radius:999px;height:30px;min-width:30px;padding:0 10px;display:grid;place-items:center;font-size:13px;font-weight:700;font-variant-numeric:tabular-nums}
/* the steps (3.12, the owner: "a way for the customer to understand in the experience what they will choose later"):
   all five always in view, the current one dark, the ones done with a tick (a tap goes back to them), the rest still ahead */
.prog{flex:none;display:flex;margin:0 10px;padding:2px 0 4px}
.ps{flex:1;position:relative;display:flex;flex-direction:column;align-items:center;gap:3px;border:0;background:none;padding:0;font-size:11px;font-weight:500;color:var(--sub);min-width:0}
.ps::before{content:"";position:absolute;top:9px;left:50%;width:100%;height:1px;background:var(--line);z-index:0}
.ps:first-child::before{display:none}
.ps.done::before,.ps.now::before{background:var(--ink)}
.ps i{position:relative;z-index:1;width:18px;height:18px;border-radius:50%;border:1px solid var(--line);background:var(--white);display:grid;place-items:center;font-style:normal;font-size:10px;font-weight:700;line-height:1;transition:background .25s var(--ease),border-color .25s var(--ease)}
.ps.now{color:var(--ink);font-weight:700}
.ps.now i{border-color:var(--ink);box-shadow:0 0 0 3px rgba(17,17,17,.08)}
.ps.now i::after{content:"";width:8px;height:8px;border-radius:50%;background:var(--ink)}
.ps.done{color:var(--ink)}
.ps.done i{background:var(--ink);border-color:var(--ink);color:var(--white)}
.ps:disabled{cursor:default}
/* the cap: always in view, the live result of every tap */
.preview{flex:none;position:relative;height:31vh;min-height:170px;max-height:310px;display:flex;justify-content:center;margin-top:4px}
.preview::after{content:"";position:absolute;bottom:14px;left:50%;width:46%;height:16px;transform:translateX(-50%);background:radial-gradient(closest-side,rgba(0,0,0,.10),transparent);pointer-events:none}
.preview svg{position:relative;z-index:1;height:100%;aspect-ratio:1;display:block}
/* 3.12: no mix-blend-mode on the cap photos (they are on white anyway): it made the phone recomposite on every tap */
.ptag{position:absolute;z-index:2;bottom:0;left:50%;transform:translateX(-50%);font-size:12px;color:var(--sub);white-space:nowrap;font-variant-numeric:tabular-nums}
.pop{animation:pop .3s var(--ease) both;transform-box:fill-box;transform-origin:center}
@keyframes pop{from{opacity:0;transform:scale(.8)}to{opacity:1;transform:none}}
/* the question */
.q{flex:none;padding:14px 18px 10px}
.q h1{font-size:27px;font-weight:800;margin:0;line-height:1.12;letter-spacing:-.02em}
.q p{margin:5px 0 0;color:var(--sub);font-size:14.5px;line-height:1.4}
/* the answers */
.tiles{flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:6px 16px 16px;-webkit-overflow-scrolling:touch;scrollbar-width:none}
.tiles::-webkit-scrollbar{display:none}
.grid{display:grid;gap:10px}
.g2{grid-template-columns:repeat(2,minmax(0,1fr))}
.g3{grid-template-columns:repeat(3,minmax(0,1fr))}
.g4{grid-template-columns:repeat(4,minmax(0,1fr))}
.tile{position:relative;border:1px solid var(--line);background:var(--white);border-radius:var(--r);padding:8px 8px 10px;display:flex;flex-direction:column;align-items:center;gap:3px;text-align:center;min-width:0;box-shadow:0 1px 2px rgba(0,0,0,.03);transition:transform .15s var(--ease),box-shadow .2s,border-color .2s;animation:rise .35s var(--ease) both;animation-delay:calc(min(var(--i,0), 10) * 25ms)}
@keyframes rise{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
.tile:active{transform:scale(.97)}
.tile.on{border-color:var(--ink);box-shadow:0 0 0 1px var(--ink),0 10px 24px rgba(0,0,0,.08)}
.tile.on::after{content:"";position:absolute;top:8px;left:8px;width:22px;height:22px;border-radius:50%;background:var(--ink) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M6 12.5l4 4 8-9' fill='none' stroke='white' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center/14px no-repeat}
.tile b{font-size:14px;font-weight:600;line-height:1.25;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.tile small{font-size:12px;color:var(--sub);line-height:1.25}
.tile .pr{font-size:12.5px;font-weight:500;color:var(--sub);font-variant-numeric:tabular-nums}
.tile .img{width:100%;aspect-ratio:1;display:grid;place-items:center;overflow:hidden}
.tile .img svg{width:100%;height:100%;display:block}
.tile .art{width:100%;aspect-ratio:1.35;display:grid;place-items:center;color:var(--ink)}
.tile .art svg,.tile .art img{max-width:72%;max-height:72%}
/* list rows (the first question, "more"): modern cards with an icon, a title and the price */
.rows{display:flex;flex-direction:column;gap:10px}
.row{position:relative;display:flex;align-items:center;gap:14px;border:1px solid var(--line);background:var(--white);border-radius:var(--r);padding:14px 16px;text-align:right;box-shadow:0 1px 2px rgba(0,0,0,.03);transition:transform .15s var(--ease),box-shadow .2s,border-color .2s;animation:rise .35s var(--ease) both;animation-delay:calc(var(--i,0) * 40ms)}
.row:active{transform:scale(.98)}
.row.on{border-color:var(--ink);box-shadow:0 0 0 1px var(--ink),0 10px 24px rgba(0,0,0,.08)}
.row .ico{width:52px;height:52px;border-radius:16px;background:var(--soft);display:grid;place-items:center;flex:none}
.row .ico svg{width:26px;height:26px}
.row .ico.cap{width:64px;height:64px;background:var(--white)}
.row .ico.cap svg{width:100%;height:100%}
.row .tx{flex:1;min-width:0;display:flex;flex-direction:column;gap:1px}
.row .tx b{font-size:17px;font-weight:700}
.row .tx small{font-size:13px;color:var(--sub)}
.row .pr{font-size:14px;font-weight:600;font-variant-numeric:tabular-nums}
.row .chev{color:var(--sub);flex:none}
.sw{width:100%;max-width:54px;aspect-ratio:1;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.1);margin:4px 0 2px}
.fontsample{font-size:24px;line-height:1.3;height:44px;display:grid;place-items:center;max-width:100%;overflow:hidden;white-space:nowrap}
/* category chips */
.cats{display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;padding:2px 0 12px;position:sticky;top:-6px;background:linear-gradient(var(--white) 80%,rgba(255,255,255,0));z-index:2}
.cats::-webkit-scrollbar{display:none}
.cat{flex:none;border:1px solid var(--line);background:var(--white);border-radius:999px;padding:8px 15px;font-size:14px;font-weight:500;white-space:nowrap;transition:background .2s,color .2s}
.cat.on{background:var(--ink);border-color:var(--ink);color:var(--white)}
.field{width:100%;border:1px solid var(--line);border-radius:18px;padding:16px 18px;font-size:20px;font-weight:600;text-align:center;margin-bottom:12px;background:var(--soft);transition:border-color .2s,background .2s}
.field:focus{outline:none;border-color:var(--ink);background:var(--white)}
.upload{width:100%;border:1.5px dashed #CFCBC2;border-radius:var(--r);background:var(--soft);padding:28px 14px;display:flex;flex-direction:column;align-items:center;gap:6px;cursor:pointer}
.upload .ico{width:56px;height:56px;border-radius:50%;background:var(--white);display:grid;place-items:center;box-shadow:0 2px 8px rgba(0,0,0,.06)}
.upload .ico svg{width:26px;height:26px}
.upload b{font-size:17px}
.upload small{color:var(--sub);font-size:12.5px;text-align:center}
.hint{font-size:13px;color:var(--sub);text-align:center;margin:12px 0 0}
.hint .b2b{color:var(--ink);text-decoration:underline;text-underline-offset:3px;font-weight:500}
.szc{margin:-2px 0 10px;font-size:13px}.szc summary{cursor:pointer;text-decoration:underline;text-underline-offset:3px;color:var(--ink);width:max-content}
.szc table{width:100%;border-collapse:collapse;margin-top:6px}.szc th,.szc td{border-bottom:1px solid var(--line);padding:6px 4px;text-align:start}.szc th{width:56px;font-weight:700}
.promise{display:grid;gap:6px;margin:12px 0 0;padding:10px 12px;border:1px solid var(--line);border-radius:4px;font-size:13px;line-height:1.35;color:var(--ink);text-align:start}
.promise span{display:flex;gap:8px;align-items:flex-start}.promise i{font-style:normal;font-weight:700}
#cartf .promise{margin:0 0 10px}
.warn{color:#C21A1A}
/* quantity */
.qty{display:flex;align-items:center;justify-content:center;gap:22px;margin:2px 0 16px}
.qty button{width:58px;height:58px;border-radius:50%;border:1px solid var(--line);background:var(--white);font-size:26px;line-height:1;box-shadow:0 1px 2px rgba(0,0,0,.04)}
.qty button:active{background:var(--soft)}
.qty output{font-size:46px;font-weight:800;min-width:70px;text-align:center;font-variant-numeric:tabular-nums;letter-spacing:-.02em}
/* summary */
.lines{border:1px solid var(--line);border-radius:var(--r);padding:4px 16px}
.line{display:flex;align-items:center;gap:10px;padding:12px 0;border-bottom:1px solid var(--line);font-size:15px}
.line:last-child{border-bottom:0}
.line .t{flex:1;min-width:0;font-weight:600}
.line .t small{display:block;color:var(--sub);font-size:12.5px;font-weight:400}
.line .p{font-weight:600;font-variant-numeric:tabular-nums}
.edit{border:0;background:var(--soft);border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600}
.total{display:flex;justify-content:space-between;font-size:21px;font-weight:800;padding:14px 4px 0;letter-spacing:-.01em}
/* bottom: one big pill button with the price */
.bar{flex:none;padding:10px 16px 14px;background:linear-gradient(rgba(255,255,255,0),var(--white) 30%)}
.go{width:100%;border:0;background:var(--ink);color:var(--white);border-radius:999px;min-height:58px;padding:0 10px 0 24px;font-size:17px;font-weight:700;display:flex;align-items:center;justify-content:space-between;gap:10px;box-shadow:0 10px 24px rgba(0,0,0,.18);transition:opacity .2s,transform .15s var(--ease)}
.go:active{transform:scale(.98)}
.go:disabled{opacity:.25;box-shadow:none}
.go .gp{background:rgba(255,255,255,.14);border-radius:999px;height:42px;padding:0 16px;display:grid;place-items:center;font-variant-numeric:tabular-nums;font-size:16px}
.go.gold{background:var(--gold);color:var(--ink)}
.go.gold .gp{background:rgba(0,0,0,.1)}
/* my order (sheet) */
.sheetbg{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:20;display:flex;align-items:flex-end;animation:fade .2s both}
@keyframes fade{from{opacity:0}}
.sheet{background:var(--white);width:100%;border-radius:26px 26px 0 0;padding:20px 16px calc(18px + env(safe-area-inset-bottom,0px));max-height:85%;overflow:auto;animation:up .3s var(--ease) both}
@keyframes up{from{transform:translateY(40px);opacity:.5}}
.sheet h2{margin:0 0 12px;font-size:24px;font-weight:800;letter-spacing:-.02em}
.loading{position:fixed;inset:0;display:grid;place-items:center;color:var(--sub);font-size:15px;background:var(--white);z-index:30}
.toast{position:fixed;left:0;right:0;margin-inline:auto;bottom:100px;background:var(--ink);color:var(--white);padding:11px 18px;border-radius:16px;font-size:14px;z-index:25;white-space:normal;max-width:calc(100vw - 32px);width:max-content;text-align:center;line-height:1.35;animation:up .3s var(--ease) both}
/* size and position: a bigger cap to work on, a slider, quick position chips */
.preview.placing{cursor:grab} /* 3.12 (the owner, with phone screenshots): the cap keeps one size on every screen; it used to grow by half on size and position, so the front looked close-up next to the other screens */
.preview .handle{cursor:nesw-resize}
.slider{display:flex;align-items:center;gap:10px;padding:6px 2px 4px}
.slider span{font-size:13px;color:var(--sub);flex:none}
.slider input{flex:1;accent-color:var(--ink);height:28px}
.rotsl>span{min-width:34px}.rotsl .cat{flex:none;height:32px;padding:0 12px}.rotsl output{min-width:34px;font-size:13px;font-variant-numeric:tabular-nums;text-align:center}
.slider output{flex:none;min-width:58px;text-align:center;font-weight:600;font-variant-numeric:tabular-nums;font-size:14px}
.poschips{display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin-top:10px}
/* (the size-and-position screen no longer has its own height) */
@media (max-height:700px){.preview{height:26vh;min-height:150px}.q{padding-top:8px}.q h1{font-size:23px}.q p{font-size:13px}.go{min-height:52px}}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
/* tablet / computer: the cap on one side, the answers on the other */
@media (min-width:820px){
  .app{display:grid;grid-template-columns:1.1fr 1fr;grid-template-rows:auto auto auto 1fr auto;max-width:1120px;margin:0 auto;column-gap:24px}
  .top,.prog{grid-column:1/-1}
  .preview{grid-column:1;grid-row:3/6;height:auto;max-height:none;align-items:center}
  .preview svg{width:88%;height:auto}
  .q{grid-column:2;grid-row:3}
  .tiles{grid-column:2;grid-row:4}
  .bar{grid-column:2;grid-row:5}
}
/* 1.12 (the owner: "the choices under the cap are a bit small on the phone... bigger, but not at the cost of the cap";
   "the thread colour circles look a bit dated"): less empty space around the cap (same cap size), slimmer header,
   question and button, and bigger tiles: 2 per row on a phone */
.top{height:50px}
.preview{height:33vh;max-height:330px;margin-top:2px}
.preview::after{bottom:6px}
.q{padding:8px 18px 6px}
.q h1{font-size:24px}
.q p{font-size:13.5px;margin-top:3px}
.tiles{padding:4px 14px 12px}
.bar{padding:8px 14px 10px;display:flex;gap:8px;align-items:stretch}
.bar .go{flex:1;min-width:0}
.back2{flex:none;width:62px;border:1px solid var(--ink);background:var(--white);color:var(--ink);border-radius:999px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;font-size:11px;font-weight:600;padding:0}
.back2:active{background:var(--soft)}
.go{min-height:54px}
.gbig{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
@media (min-width:600px){.gbig{grid-template-columns:repeat(3,minmax(0,1fr))}}
.gbig .tile{padding:6px 6px 10px}
.gbig .tile b{font-size:15px}
.gbig .tile .art{aspect-ratio:1.25}
.gbig .tile .art svg,.gbig .tile .art img{max-width:86%;max-height:86%}
.tile .art img{width:86%;height:86%;object-fit:contain;display:block}
.gbig .fontsample{font-size:30px;height:58px}
.gbig .tile small{font-size:13px}
/* thread colours: cards that look like thread, not plain dots */
.gthr{grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.gthr .tile{padding:5px 5px 8px;gap:6px}
.chip{display:block;width:100%;aspect-ratio:1.15;border-radius:14px;background-color:var(--c);
  background-image:repeating-linear-gradient(118deg,rgba(255,255,255,.13) 0 1.5px,rgba(0,0,0,0) 1.5px 5px),linear-gradient(155deg,rgba(255,255,255,.35),rgba(255,255,255,0) 45%,rgba(0,0,0,.14));
  box-shadow:inset 0 0 0 1px rgba(0,0,0,.08),inset 0 -6px 10px rgba(0,0,0,.08)}
.gthr .tile small{font-size:12.5px;font-weight:500;color:var(--ink)}
.gthr .tile.on::after{top:10px;left:10px}
@media (max-height:700px){.preview{height:28vh}.q h1{font-size:21px}}
/* the size label sits under the cap, not on it */
.preview{padding-bottom:20px;box-sizing:border-box}
.preview::after{bottom:16px}
@media (min-width:820px){.preview{padding-bottom:24px}.preview svg{width:auto;height:auto;max-width:88%;max-height:calc(100vh - 150px)}}
@media (min-width:820px){
  .preview,.preview.placing{height:auto;max-height:none;min-height:0;align-items:center;justify-content:center;overflow:hidden}
  .preview svg{width:auto;height:auto;max-width:92%;max-height:calc(100vh - 140px)}
}
/* − / + on the cap, and the one-time hint */
.zoom{position:absolute;z-index:3;left:14px;bottom:24px;display:flex;flex-direction:column;gap:6px}
.zoom button{width:38px;height:38px;border-radius:50%;border:1px solid var(--line);background:rgba(255,255,255,.95);font-size:20px;line-height:1;display:grid;place-items:center;box-shadow:0 2px 8px rgba(0,0,0,.08);color:var(--ink)}
.zoom button:active{transform:scale(.94)}
.phint{position:absolute;z-index:3;top:6px;left:50%;transform:translateX(-50%);background:var(--ink);color:#fff;font-size:12.5px;padding:6px 12px;border-radius:999px;white-space:nowrap;pointer-events:none;animation:up .4s var(--ease) both}
/* 3.12 (the owner: "sometimes I tap back and the screen zooms in, and it is hard to get out"): a quick second tap was a double-tap zoom. Like an app: no double-tap zoom anywhere, no page pinch (Safari ignores maximum-scale, so gesturestart is stopped too); the cap keeps its own pinch */
html,body,button,input,label,.tiles{touch-action:manipulation}
.preview{touch-action:none}
/* curved text: three small choices under the field */
.arcs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:-2px 0 8px}
.arc{border:1px solid var(--line);background:var(--white);border-radius:16px;padding:8px 4px;display:flex;flex-direction:column;align-items:center;gap:2px;font-size:13px;font-weight:500;color:var(--sub);transition:border-color .2s,color .2s}
.arc.on{border-color:var(--ink);color:var(--ink);box-shadow:0 0 0 1px var(--ink)}
#arcrow{margin:-2px 0 8px}
/* the first design on any side: a quiet segmented row above the choices */
.sidepick{display:flex;gap:2px;background:var(--soft);border-radius:999px;padding:3px;margin:0 0 12px}
.sp{flex:1;border:0;background:transparent;border-radius:999px;padding:8px 2px;font-size:13px;font-weight:500;color:var(--sub);white-space:nowrap}
.sp.on{background:var(--white);color:var(--ink);box-shadow:0 1px 3px rgba(0,0,0,.1)}
/* 1.12: warnings, two lines, text under a design, logo background, caps designed here, recommended threads, undo */
.undo{flex:none;border:1px solid var(--line);background:var(--white);border-radius:999px;height:34px;padding:0 12px;font-size:13px;font-weight:600;color:var(--ink)}
.undo:active{background:var(--soft)}
/* 3.12 (the owner: "always a button at the top to undo and go back to the start"; "an option to download or send a picture
   of the design"): three small icon buttons with a word under each, always there; undo is greyed when there is nothing to undo */
.top{gap:2px}
.tb{width:46px;height:46px;border-radius:12px;display:flex;flex-direction:column;gap:1px;align-items:center;justify-content:center}
.tb span{font-size:10px;font-weight:500;line-height:1;color:var(--sub)}
.tb:disabled{visibility:visible;opacity:.3}
.stepl{min-width:0;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.order{margin-inline-start:6px}
@media (max-width:480px){.stepl{flex:1 1 0;visibility:hidden}}
.shot{display:block;width:100%;border-radius:12px;border:1px solid var(--line);margin:4px 0 12px}
.shotbtns{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.shotbtns .go{min-height:50px;justify-content:center;padding:0 12px;text-align:center}
.shotbtns .sec{background:var(--white);color:var(--ink);border:1px solid var(--ink)}
/* 3.12 (the owner): the change-cap row sits at the top of every screen; the cap types are a small two-way switch, not tiles
   like the colours; a screen drawn again after a tap has no entrance animation */
.capswap{display:flex;align-items:center;gap:8px;width:100%;margin:0 0 10px;padding:7px 12px;border:0;border-radius:10px;background:var(--soft);font:inherit;font-size:13.5px;color:var(--ink);text-align:start}
.capswap .dot{width:16px;height:16px;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.15);flex:none}
.capswap .cn{min-width:0;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.capswap b{margin-inline-start:auto;flex:none;font-weight:600;text-decoration:underline;text-decoration-color:#AE8E42;text-underline-offset:3px}
.shapes{display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:4px;margin-bottom:12px;background:var(--soft);border-radius:14px}
.shp{display:flex;align-items:center;gap:6px;padding:6px 8px;border:0;border-radius:11px;background:none;text-align:start;min-width:0;color:var(--sub);transition:background .2s,box-shadow .2s}
.shp .img{flex:none;width:52px;height:30px;display:block}
.shp .img svg{width:52px;height:30px;display:block}
.shp .tx{display:flex;flex-direction:column;min-width:0;line-height:1.2}
.shp b{font-size:14px;font-weight:700;color:var(--ink)}
.shp small{font-size:11.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.shp .pr{font-size:12px;font-weight:600;color:var(--ink)}
.shp.on{background:var(--white);color:var(--ink);box-shadow:0 1px 4px rgba(0,0,0,.12)}
.still .tile,.still .row,.still .qt{animation:none}
.gbig .tile{content-visibility:auto;contain-intrinsic-size:auto 170px} /* designs below the screen are drawn only when scrolled to (3.12) */
.gbig .tile{animation:none} /* 3.12 (the owner: "the first tap is slow"): the book's 67 tiles appear at once, ready to tap; the rise ran up to 1.7 s and the lower tiles were still invisible or moving */
/* 3.12 (the owner: "in the book on the phone, the pictures a bit smaller, say 3 in a row"): the book only (the fonts stay 2) */
.gbig.gbook{grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.gbook .tile{padding:4px 4px 7px;contain-intrinsic-size:auto 125px}
.gbook .tile .art{aspect-ratio:1.1}
.gbook .tile b{font-size:12.5px;line-height:1.2}
/* 3.12 (the owner: "always be able to browse between all four sides"): arrows on both sides of the cap, four dots on top */
.vnav{position:absolute;z-index:3;top:50%;transform:translateY(-50%);width:36px;height:36px;border-radius:50%;border:1px solid var(--line);background:rgba(255,255,255,.92);color:var(--ink);display:grid;place-items:center;padding:0;box-shadow:0 1px 4px rgba(0,0,0,.1)}
.vnav:active{background:var(--soft)}
.vprev{right:10px}.vnext{left:10px}
.vdots{position:absolute;z-index:3;top:4px;left:50%;transform:translateX(-50%);display:flex;gap:6px;pointer-events:none}
.vdots i{width:7px;height:7px;border-radius:50%;background:var(--line);box-sizing:border-box}
.vdots i.has{background:none;border:1.5px solid var(--ink)}
.vdots i.on{background:var(--ink);border:0;width:18px;border-radius:4px}
.ptag.back{cursor:pointer;color:#fff;background:var(--ink);font-weight:600;font-size:13px;padding:6px 14px;border-radius:999px;bottom:-4px;pointer-events:auto;box-shadow:0 2px 8px rgba(0,0,0,.18)}
.ptag.warn{color:#B4231B;font-weight:600}
.warnbox{display:flex;flex-direction:column;gap:8px;background:#FFF5F3;border:1px solid #F3CFC9;border-radius:16px;padding:10px 12px;margin:0 0 10px;font-size:13px;color:#8A1F17;line-height:1.4}
.warnbox button{align-self:flex-start;border:0;background:#B4231B;color:#fff;border-radius:999px;padding:7px 14px;font-size:13px;font-weight:600}
.addline{border:1px dashed #CFCBC2;background:var(--white);border-radius:14px;padding:10px 14px;width:100%;font-size:14px;font-weight:500;color:var(--ink);margin:0 0 10px;text-align:center}
.capfield{position:relative;margin-bottom:10px}
.capfield .field{margin-bottom:0;padding-left:44px}
.field.small{font-size:16px;padding:12px 14px 12px 44px}
.xbtn{position:absolute;left:8px;top:50%;transform:translateY(-50%);width:30px;height:30px;border-radius:50%;border:0;background:var(--line);font-size:13px;color:var(--ink)}
.upload.has{padding:14px;flex-direction:row;justify-content:center;gap:10px}
.upload.has .ico{width:40px;height:40px}
.upload.has small{display:none}
.bgpick{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}
.bgopt{border:1px solid var(--line);background:var(--white);border-radius:16px;padding:8px;display:flex;flex-direction:column;align-items:center;gap:6px;font-size:13px;font-weight:500;color:var(--sub)}
.bgopt.on{border-color:var(--ink);box-shadow:0 0 0 1px var(--ink);color:var(--ink)}
.chk{width:100%;aspect-ratio:1.6;border-radius:10px;display:grid;place-items:center;background:#2B2B2B repeating-conic-gradient(#333 0 25%,#262626 0 50%) 0 0/14px 14px}
.chk img{max-width:80%;max-height:80%}
.qhead{font-size:15px;font-weight:700;margin:16px 2px 8px;display:flex;flex-direction:column;gap:1px}
.qhead small{font-size:12.5px;font-weight:400;color:var(--sub)}
.quick{display:flex;gap:10px;overflow-x:auto;scrollbar-width:none;padding:2px 2px 6px;margin:0 -14px;padding-inline:14px;scroll-snap-type:x proximity}
.quick::-webkit-scrollbar{display:none}
.qt{flex:0 0 42%;max-width:170px;border:1px solid var(--line);background:var(--white);border-radius:var(--r);padding:6px 6px 10px;display:flex;flex-direction:column;align-items:center;gap:2px;scroll-snap-align:start;animation:rise .35s var(--ease) both;animation-delay:calc(var(--i,0) * 30ms)}
.qt:active{transform:scale(.97)}
.qt .img{width:100%;aspect-ratio:1}
.qt .img svg{width:100%;height:100%;display:block}
.qt b{font-size:14px;font-weight:600;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.qt small{font-size:12px;color:var(--sub)}
.qt .img.idea{position:relative;overflow:hidden;display:block}
.qt .idea img{position:absolute;display:block;max-width:none}
.qt .idea img.art{object-fit:contain}
.qt.more .img{display:grid;place-items:center;background:var(--soft);border-radius:10px;font-size:15px;font-weight:700;line-height:1.3;text-align:center}
.chip{position:relative}
.chip i{position:absolute;bottom:5px;left:50%;transform:translateX(-50%);font-style:normal;font-size:10px;font-weight:700;padding:2px 7px;border-radius:999px;white-space:nowrap}
.chip i.rec{background:var(--white);color:var(--ink);box-shadow:0 1px 3px rgba(0,0,0,.2)}
.chip i.low{background:rgba(0,0,0,.55);color:#fff}
.restart{display:block;margin:12px auto 0;border:0;background:none;color:var(--sub);font-size:13px;text-decoration:underline}
/* 3.12 (the owner: "the top bar needs more precision in its design"): back on its own, the three tools in one light frame of
   even buttons, a slimmer order button, a hairline under the bar and more room for the steps */
.top{height:56px;gap:8px;padding:0 10px;border-bottom:1px solid var(--line)}
.top>.ib#back{width:38px;height:38px;border-radius:12px}
.tools{display:flex;align-items:center;background:var(--soft);border-radius:14px;padding:3px;gap:2px;flex:none}
.tools .tb{width:50px;height:42px;border-radius:11px;gap:2px;color:var(--ink)}
.tools .tb svg{width:19px;height:19px}
.tools .tb span{font-size:10px;font-weight:600;color:var(--sub);letter-spacing:.01em}
.tools .tb:not(:disabled):active{background:var(--white)}
.tools .tb:disabled{opacity:.35}
.order{height:38px;padding:0 4px 0 12px;gap:7px;font-size:13.5px;font-weight:600;box-shadow:none;margin-inline-start:0}
.order i{height:30px;padding:0 10px;font-size:13.5px}
.prog{padding:10px 0 6px}
@media (max-width:360px){.tools .tb{width:44px}}
/* 3.12 (the owner: "it looks like a page that is not part of the site, you can't go back to the site's pages"): a thin black
   brand bar like the site's: back to the page you came from, the logo to the home page, and the site's cart */
.brand{position:relative;flex:none;height:40px;background:var(--ink);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 12px;padding-top:env(safe-area-inset-top,0px);box-sizing:content-box}
.brand a{color:#fff;text-decoration:none;display:flex;align-items:center}
.bexit{gap:6px;font-size:13px;font-weight:500;opacity:.92;min-width:96px}
.blogo{direction:ltr;gap:7px;position:absolute;left:50%;transform:translateX(-50%)}
.blogo #blion{height:22px;width:auto;filter:invert(1)}
.blogo #bmark{height:12px;width:auto;filter:invert(1)}
.blogo .btxt{font:700 14px Arvo,Rockwell,serif;letter-spacing:.06em}
.gdot{width:5px;height:5px;border-radius:50%;background:#AE8E42;align-self:flex-end;margin-bottom:5px}
.bcart{position:relative;min-width:96px;justify-content:flex-end}
.bcart i{position:absolute;top:-6px;left:auto;right:-7px;min-width:16px;height:16px;border-radius:999px;background:#fff;color:var(--ink);font:700 10px/16px Heebo;text-align:center;font-style:normal;padding:0 3px;box-sizing:border-box}
.top{padding-top:0}
html.embed .brand{display:none} /* inside the custom-design page (3.12) */
/* 7.12: sharing a link to the design (mockups/studio-share) */
.shopts{display:flex;flex-direction:column;gap:10px;margin-top:6px}
.shopts button{display:grid;grid-template-columns:44px 1fr;gap:2px 12px;align-items:center;text-align:start;width:100%;border:1px solid var(--line);border-radius:14px;background:#fff;padding:14px;font:inherit;color:var(--ink);cursor:pointer}
.shopts button i{grid-row:1/3;width:44px;height:44px;border-radius:12px;background:var(--soft);display:grid;place-items:center;font-style:normal}
.shopts button b{font-size:15.5px;font-weight:700}
.shopts button em{font-style:normal;font-size:11px;font-weight:700;background:#171717;color:#AE8E42;padding:2px 6px;border-radius:4px;margin-inline-start:6px;vertical-align:2px}
.shopts button small{font-size:13px;color:var(--sub);line-height:1.45}
.linkbox{direction:ltr;text-align:left;background:var(--soft);border-radius:10px;padding:12px 14px;font-size:14px;word-break:break-all;margin:12px 0;user-select:all}
a.go{display:flex;align-items:center;justify-content:center;text-decoration:none}
.lgin{width:100%;height:50px;border:1px solid #cfcfcf;border-radius:12px;padding:0 14px;font:16px Heebo,sans-serif;margin:4px 0 8px;text-align:left}
.lgmsg{color:#C21A1A;min-height:1.2em;text-align:start;margin:2px 0 10px}.lgmsg.ok{color:#2F7A4A}
.shbanner{position:fixed;z-index:40;left:50%;transform:translateX(-50%);width:min(92vw,440px);display:flex;align-items:center;gap:10px;background:#171717;color:#fff;border-radius:14px;padding:10px 12px;box-shadow:0 6px 20px rgba(0,0,0,.2);animation:fade .25s} /* no fill: shown even where the animation does not run */
.shbanner i{flex:none;width:26px;height:26px;border-radius:50%;background:#AE8E42;color:#171717;display:grid;place-items:center;font-style:normal;font-weight:800}
.shbanner span{flex:1;font-size:13px;line-height:1.4;opacity:.9}.shbanner span b{display:block;font-size:14.5px;opacity:1}
.shbanner button{flex:none;width:32px;height:32px;border:0;background:none;color:#fff;font-size:15px;cursor:pointer}
/* 3.12 (the owner: "the top bar still needs precision in the centring and the design"; "the cart icon runs over something"):
   both bars are three columns that never overlap. Brand bar: back to the site · logo · cart. Top bar: back · the tools,
   centred · my order. The tools and the order are one family: the same 44 px height, light grey, rounded 14 px */
.brand{display:grid;grid-template-columns:1fr auto 1fr;gap:8px}
.brand .bexit{justify-self:start;min-width:0;white-space:nowrap}
.brand .blogo{position:static;transform:none;justify-self:center}
.brand .bcart{justify-self:end;min-width:0;width:36px;height:36px;justify-content:center}
.brand .bcart i{top:2px;right:0}
.blogo #bmark{height:11px}.blogo #blion{height:20px}
/* 7.12 (the owner: "why don't the cart, back to the site and the bar on top belong, exactly like the site?"; option B of
   mockups/studio-header): the site's own header. White, 60 px, a beige line under it, the black logo with the gold dot and the
   site's black cart square with the number in gold. On a phone "→ לאתר" stands where the menu is; from 900 px the site's
   menu itself, with the running strip above it, as on every page of the site */
.brand{height:60px;background:#fff;color:var(--ink);border-bottom:1px solid #DDD3BD;padding-inline:12px}
.brand a{color:var(--ink)}
.brand .bexit{opacity:1;height:40px;padding:0 10px;border:1px solid #171717;border-radius:4px;gap:5px;font-size:13px;font-weight:500}
.blogo #blion,.blogo #bmark{filter:none}
.blogo #blion{height:28px}.blogo #bmark{height:12px}
.brand .bcart{width:44px;height:40px;background:#171717;color:#fff;border-radius:4px}
.brand .bcart svg{width:22px;height:22px}
.brand .bcart i{top:-7px;right:-7px;min-width:18px;height:18px;font:700 10.5px/18px Heebo;background:#AE8E42;color:#171717}
.bnav,.bstrip{display:none}
/* 15.12 (the owner: a WhatsApp button for help): next to the cart, the site's own number (as at the checkout) */
.brand .bwa{grid-column:3;grid-row:1;justify-self:end;margin-inline-end:52px;width:40px;height:40px;justify-content:center;border:1px solid #171717;border-radius:4px;color:var(--ink)}
.brand .bwa svg{width:20px;height:20px}.brand .bwa b{display:none}
html.embed .bwa{display:none}
.brand .bcart{grid-column:3;grid-row:1} /* the cart and the help share the last cell */
@media (min-width:900px){
  .brand{display:flex;flex-wrap:wrap;height:auto;padding:0;gap:0}
  .bstrip{display:block;flex:0 0 100%;background:#171717;color:#AE8E42;font-size:12.5px;text-align:center;padding:7px 12px;line-height:1.4}
  .bstrip:empty{display:none}
  .brand .bexit{display:none}
  .brand .blogo{margin:0 22px}
  .brand>.blogo,.brand>.bnav,.brand>.bcart{height:72px}
  .bnav{display:flex;align-items:center;gap:22px;margin-inline-end:auto;font-size:15px;font-weight:500}
  .bnav a{color:var(--ink);text-decoration:none;padding:4px 0;border-bottom:2px solid transparent}
  .bnav a:hover,.bnav a[aria-current]{border-bottom-color:#AE8E42}
  .brand>.bcart{height:40px;align-self:center;margin:16px 22px}
  .brand>.bwa{width:auto;height:40px;align-self:center;margin:16px 0;padding:0 12px;gap:6px;font-size:14px}.brand>.bwa b{display:inline;font-weight:500}
}
.top{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:6px;height:60px;padding:0 10px}
.top>#back{justify-self:start}
.top>.tools{justify-self:center;height:44px;box-sizing:border-box}
.top>.stepl{display:none}
.top>.order{justify-self:end;height:44px;min-width:64px;border:0;background:var(--ink);color:var(--white);border-radius:14px;padding:0 12px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;box-shadow:none}
.top>.order>span{order:2;font-size:9.5px;font-weight:500;line-height:1;opacity:.75;white-space:nowrap}
.top>.order i{order:1;height:auto;min-width:0;padding:0;background:none;border-radius:0;font-size:15px;font-weight:800;line-height:1}
.tools .tb{width:48px;height:38px;gap:3px}
.tools .tb span{font-size:9.5px;line-height:1}
@media (max-width:380px){.tools .tb{width:44px}.top>.order{padding:0 9px}}
@media (min-width:820px){
  .app{grid-template-rows:auto auto auto auto 1fr auto}
  .brand{grid-column:1/-1}
  .preview{grid-row:4/7}.q{grid-row:4}.tiles{grid-row:5}.bar{grid-row:6}
}
/* 3.12 (the owner: "the structure we built, but exactly in the style of the mockup", mockups/studio-sheet): the four sides as
   thumbnails on top, the cap big on white with the tools floating on it, the step in a sheet from below with its step bar,
   handles on the design (✕ and a gold resize). The steps themselves are the same */
.thumbs{flex:none;display:flex;gap:6px;padding:8px 10px 6px;background:#fff}
.thumbs button{flex:1;max-width:84px;height:58px;padding:0;border:0;background:#fff;box-shadow:inset 0 0 0 1px var(--line);border-bottom:3px solid transparent;position:relative;overflow:hidden;cursor:pointer}
.thumbs button.on{border-bottom-color:var(--ink);box-shadow:inset 0 0 0 1px var(--ink)}
.thumbs button svg{position:absolute;inset:0;width:100%;height:100%}
.thumbs button i{position:absolute;top:3px;right:3px;width:7px;height:7px;border-radius:50%;background:var(--gold)}
.stagew{flex:none;position:relative;background:#fff}
.stagew .preview{height:36vh;max-height:360px;margin:0}
.vdots{display:none!important}
.stagew .ptag{bottom:16px}
.stagew>.top{position:absolute;z-index:4;inset:8px 10px auto 10px;height:auto;display:flex;justify-content:space-between;align-items:flex-start;padding:0;border:0;background:none;pointer-events:none;grid-template-columns:none}
.stagew>.top>*{pointer-events:auto}
.stagew>.top>#back,.stagew>.top>.stepl{display:none!important}
.stagew>.top>.tools{order:2;background:none;padding:0;gap:6px;height:auto;flex-direction:row}
.stagew>.top>.tools .tb{width:46px;height:46px;border-radius:12px;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.12)}
.stagew>.top>.order{order:1;height:46px;min-width:62px;border-radius:12px;box-shadow:0 2px 6px rgba(0,0,0,.18)}
.sheetp{flex:1;min-height:0;display:flex;flex-direction:column;background:#fff;border-radius:22px 22px 0 0;box-shadow:0 -6px 24px rgba(0,0,0,.10);margin-top:-12px;position:relative;z-index:5}
.grabl{display:block;width:44px;height:5px;border-radius:3px;background:#DDD;margin:8px auto 2px;flex:none}
.sheetp .prog{padding:6px 0 2px}
.sheetp .q{padding-top:6px}
.sheetp .bar{border-top:1px solid var(--line);padding-top:8px}
@media (min-width:820px){
  .app{display:grid;grid-template-columns:1.15fr 1fr;grid-template-rows:auto auto 1fr;column-gap:0;max-width:1240px}
  .app>.brand{grid-column:1/-1;grid-row:1}
  .app>.thumbs{grid-column:1;grid-row:2;justify-content:center}
  .app>.stagew{grid-column:1;grid-row:3;display:flex;flex-direction:column;min-height:0}
  .stagew .preview{flex:1;height:auto;max-height:none}
  .app>.sheetp{grid-column:2;grid-row:2/4;border-radius:22px 0 0 0;margin:0;box-shadow:-6px 0 24px rgba(0,0,0,.08)}
}
/* 3.12 (the owner: "stick to the hatstore mockups, the bottom comes out cramped"; "go on with everything we built, just in the
   design of the hatstore I sent"): exactly mockups/studio-sheet. The cap fills the screen. What to embroider, the text, the
   thread, the place, the cap and the order each open in a small sheet from below, with the tools as a row of tabs (no step
   bar, no big headings). After "סיום" the cap stands alone with two links, the price, and three fixed actions at the bottom */
.stagew{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}
.stagew .preview{flex:1 1 auto;height:auto;max-height:none;min-height:0;margin:0;padding:0 0 calc(var(--sh,0px) + 4px);box-sizing:border-box}
.stagew .preview svg{width:100%;height:100%;aspect-ratio:auto;max-width:100%}
.stagew .preview::after{display:none}
.stagew .ptag{bottom:calc(var(--sh,0px) + 6px)}
.app[data-step=view] .stagew .preview{padding-bottom:24px}
.app[data-step=view] .stagew .ptag{bottom:4px}
.stagew>.top{inset:10px 10px auto auto;display:block}
.stagew>.top>.tools{flex-direction:column;gap:8px}
.stagew>.top>.tools .tb{width:52px;height:50px;border-radius:10px;gap:3px;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.12)}
.stagew>.top>.tools .tb span{font-size:11px;color:var(--ink)} /* 16.12 audit: 8.5px could not be read on a phone */
.stagew>.top>.order{display:none!important}
html.embed #ideasTop{display:none}
.stagew .vnav{width:40px;height:50px;border-radius:0;border:0;box-shadow:none;background:rgba(255,255,255,.9)}
.stagew .vprev{right:0}.stagew .vnext{left:0}
/* 3.12 (the owner, hatstore again): no sheet until + is tapped; the cap starts alone with the dashed area and the bottom bar */
/* the sheet */
.sheetp{position:absolute;left:0;right:0;bottom:0;margin:0;flex:none;max-height:62%;padding-bottom:env(safe-area-inset-bottom,0px);border-radius:22px 22px 0 0;box-shadow:0 -6px 24px rgba(0,0,0,.12);z-index:6}
.app[data-step=cap] .sheetp,.app[data-step=sum] .sheetp{max-height:calc(100% - 110px);height:calc(100% - 110px)}
.grabl{margin:9px auto 6px;position:relative;cursor:pointer;touch-action:none}
.grabl::before{content:"";position:absolute;inset:-14px -60px} /* a big area to tap or pull the sheet down */
.sheetp .q{touch-action:none}
.sdone{position:absolute;top:8px;left:12px;z-index:3;border:0;background:var(--soft);border-radius:999px;padding:6px 14px;font:700 13.5px Heebo;color:var(--ink)}
.sdone[hidden]{display:none}
.sheetp:has(.sdone:not([hidden])) .grabl{margin-bottom:24px} /* a row of its own for "סיום", so it covers nothing */
.app[data-step=cap] .stagew .ptag,.app[data-step=sum] .stagew .ptag{display:none}
.sheetp{max-height:56%}
.stagew .ptag{white-space:normal;text-align:center;width:max-content;max-width:calc(100% - 130px);line-height:1.3}
/* the thread colours as round spools in a compact grid (as in the hatstore screenshots), the chosen one with ✓ */
.sheetp .gthr{grid-template-columns:repeat(5,minmax(0,1fr));gap:4px 6px}
.sheetp .gthr .tile{border:0;box-shadow:none;padding:2px 0 4px;background:none}
.sheetp .gthr .chip{width:100%;max-width:56px;aspect-ratio:1;border-radius:50%;margin:0 auto}
.sheetp .gthr .tile.on .chip{outline:2px solid var(--ink);outline-offset:2px}
.sheetp .gthr .tile.on::after{top:16px;left:50%;transform:translateX(-50%)}
.sheetp .gthr .chip i{font-size:8.5px;padding:1px 5px;bottom:-3px}
.sheetp .gthr .tile small{font-size:11.5px}
.sheetp .q{padding:2px 16px 4px;text-align:center}
.sheetp .q h1{font-size:21px;font-weight:900;letter-spacing:0}
.sheetp .q p{font-size:14px;margin-top:2px}
.app[data-step=cap] .sheetp .q{text-align:start}
.app[data-step=design] .sheetp .q,.app[data-step=thread] .sheetp .q,.app[data-step=place] .sheetp .q{display:none}
.sheetp .tiles{padding:6px 16px 10px}
.app[data-step=design] .sheetp .tiles,.app[data-step=thread] .sheetp .tiles,.app[data-step=place] .sheetp .tiles{padding-top:2px}
.sheetp .prog{display:flex;gap:6px;margin:0;padding:6px 16px 12px;overflow-x:auto;scrollbar-width:none;flex:none;border-top:0}
.sheetp .prog::-webkit-scrollbar{display:none}
.sheetp .prog:empty{display:none}
.tb2{flex:1 0 auto;min-width:64px;padding:9px 6px 6px;border-radius:10px;background:var(--soft);display:flex;flex-direction:column;align-items:center;gap:4px;font:500 12.5px Heebo;color:var(--ink);border:1px solid transparent;border-bottom:3px solid transparent;white-space:nowrap}
.tb2 svg{width:20px;height:20px}
.tb2 em{font-style:normal;font-weight:700;font-size:17px;line-height:20px;height:20px}
.tb2.on{background:#fff;border-color:var(--line);border-bottom-color:var(--ink)}
.tb2:disabled{opacity:.35}
/* 16.12 (the owner: the tool's buttons black, so they stand apart from the open sheet and are easy to find). The open one is white, joined to the sheet */
.tb2{background:var(--ink);color:#fff;border-color:var(--ink)}
.tb2.on{background:#fff;color:var(--ink);border:1px solid var(--ink);border-bottom:3px solid var(--ink)}
.tb2:disabled{opacity:.3}
.sheetp .bar{background:#fff;border-top:1px solid var(--line);padding:10px 16px 12px}
.app:not([data-step=sum]) .sheetp .bar{display:none}
.app[data-step=view] .sheetp{display:none}
/* what to embroider: three tiles in a row */
.three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:8px}
.three.tw2{grid-template-columns:repeat(2,minmax(0,1fr))}
.sizes{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:6px;margin:4px 0 10px}
.sizes button{height:44px;border:1px solid var(--ink);border-radius:4px;background:#fff;font:700 14px Heebo,sans-serif;color:var(--ink)}
.sizes button.on{background:var(--ink);color:#fff}
.sizes button:disabled{opacity:.3;text-decoration:line-through}
.sizel{display:flex;justify-content:space-between;font-size:13px;color:var(--sub);margin-top:4px}
.three button{border:1px solid transparent;background:var(--soft);border-radius:14px;padding:14px 4px 12px;display:flex;flex-direction:column;align-items:center;gap:5px;font:inherit;color:var(--ink);text-align:center}
.three button.on{background:#fff;border-color:var(--ink)}
.three .ico{width:26px;height:26px;display:grid;place-items:center}
.three .ico svg{width:24px;height:24px}
.three b{font-size:15px;font-weight:700}
.three small{font-size:12px;color:var(--sub);line-height:1.3}
.three .tp{font-style:normal;font-weight:700;font-size:13px;color:var(--ink);margin-top:2px}
/* 16.12 (the owner: "הכפתורים ספר הרקמות, טקסט והלוגו שלכם תחליף לשחורים") */
.three button{background:var(--ink);color:#fff}
.three button small{color:#c9c9c9}
.three button.on{background:var(--ink);border-color:#fff;box-shadow:0 0 0 2px var(--ink)}
.three button .tp{color:#fff}
/* the text: field, font and size */
.sheetp .field{border-radius:10px;border-color:transparent;padding:13px 14px;font-size:18px;text-align:start;margin-bottom:8px}
.ctl{display:grid;grid-template-columns:1fr auto;gap:8px}
.dd{border:0;background:var(--soft);border-radius:10px;padding:0 14px;height:48px;font-size:16px;display:flex;justify-content:space-between;align-items:center;color:var(--ink);min-width:0}
.dd span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dd i{font-style:normal;color:var(--sub);font-family:Heebo}
.stp{display:flex;align-items:center;background:var(--soft);border-radius:10px;padding:4px}
.stp button{width:42px;height:40px;border:0;background:none;font:400 22px Heebo;color:var(--ink)}
.stp output{min-width:50px;height:40px;display:grid;place-items:center;background:#fff;border-radius:6px;font-weight:700;font-size:16px;font-variant-numeric:tabular-nums}
.stp .u{font-size:12px;color:var(--sub);margin:0 6px 0 2px}
.sheetp .warnbox{margin:8px 0 0}
.arcrow{display:flex;justify-content:space-between;align-items:center;margin:6px 2px 2px;font-size:17px;font-weight:600}
.arcrow span{display:flex;align-items:center;gap:8px}
.arcrow output{font-weight:500;font-variant-numeric:tabular-nums}
.arcr{width:100%;accent-color:var(--ink);height:32px;margin:4px 0 0}
.arcl{display:flex;justify-content:space-between;font-size:12px;color:var(--sub);direction:ltr}
/* the cap: type, colours, the caps */
.ctype{display:flex;gap:6px;margin-top:4px}
.ctype button{border:1px solid var(--ink);background:#fff;border-radius:4px;padding:8px 13px;font:500 13.5px Heebo;color:var(--ink)}
.ctype button.on{background:var(--ink);color:#fff}
.cdots{display:flex;gap:9px;flex-wrap:wrap;margin:12px 0 0}
.cdots button{width:30px;height:30px;border-radius:50%;border:0;padding:0;box-shadow:inset 0 0 0 1px rgba(0,0,0,.15)}
.cdots button.on{outline:2px solid var(--ink);outline-offset:2px}
.cnt{display:flex;justify-content:space-between;margin:12px 0 8px;font-size:13px;color:var(--sub)}
.gcap{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.gcap button{position:relative;border:0;background:#fff;padding:0;text-align:start;font:inherit;color:var(--ink)}
.gcap .img{display:block;aspect-ratio:1}
.gcap .img svg{width:100%;height:100%;display:block}
.gcap b{display:block;font-size:14px;padding:4px 8px 0}
.gcap small{display:block;font-size:12.5px;color:var(--sub);padding:0 8px 6px}
.gcap .ok{position:absolute;top:8px;right:8px;width:26px;height:26px;border-radius:50%;background:var(--ink);color:#fff;display:grid;place-items:center;font-size:13px}
/* "change product" (3.12): caps and the shirt as cards with a picture and a price */
.ptype{display:flex;gap:6px;margin-top:4px}
.ptype button{flex:1;min-width:0;border:1px solid var(--line);background:#fff;border-radius:10px;padding:7px 4px 6px;display:flex;flex-direction:column;align-items:center;gap:1px;font:500 13px Heebo;color:var(--ink)}
.ptype button img{height:40px;width:40px;object-fit:contain}.ptype button img[src*="caps/"]{width:66px;object-fit:cover}
.ptype button small{font-size:11.5px;color:var(--sub);font-weight:400}
.ptype button.on{border:2px solid var(--ink);padding:6px 3px 5px}
.gshirt{display:grid;grid-template-columns:repeat(3,1fr);gap:6px}.gshirt img{width:100%;aspect-ratio:1;object-fit:contain;display:block;background:#fff}
.shirtgo{margin-top:12px;height:52px;border-radius:4px;background:var(--ink);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 18px;font:700 16px Heebo;text-decoration:none}
.shirtgo span{width:28px;height:28px;border-radius:4px;background:#fff;color:var(--ink);display:grid;place-items:center}
/* after editing: links, price and three fixed actions */
.below{flex:none;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:4px 14px 8px;background:#fff}
.below .links{display:flex;flex-direction:column;gap:6px;min-width:0}
.below .links button{display:flex;align-items:center;gap:10px;border:0;background:none;padding:0;font:500 15px Heebo;color:var(--ink);text-align:start}
.below .links i{width:34px;height:34px;flex:none;display:grid;place-items:center;font-style:normal;background:var(--soft);border-radius:8px}
.below .links i svg{width:18px;height:18px}
.below .pr{border:0;background:none;padding:0;text-align:left;color:var(--ink);flex:none}
.below .pr b{display:block;font-size:26px;font-weight:700;font-variant-numeric:tabular-nums;line-height:1.1}
.below .pr small{font-size:12.5px;color:var(--sub);text-decoration:underline;text-underline-offset:3px}
.bar3{flex:none;display:grid;grid-template-columns:1fr 1fr 1.25fr;height:66px;background:#fff;border-top:1px solid var(--line)}
.bar3 button{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;border:0;border-left:1px solid var(--line);background:#fff;font:500 13px Heebo;color:var(--ink)}
.bar3 .buy{flex-direction:row;background:var(--ink);color:#fff;font-size:16px;font-weight:700;border:0}
.app:not([data-step=view]) .below,.app:not([data-step=view]) .bar3{display:none}
/* the cart as a drawer in the tool (3.12, the owner, with hatstore screenshots): adding opens it with the real cart, the
   brand bar's bag opens it too, and nothing takes you out of the design until checkout */
.cartbg{position:fixed;inset:0;z-index:30;background:rgba(0,0,0,.4);animation:fade .2s both}
.cartbg[hidden]{display:none}
.cartp{position:absolute;top:0;bottom:0;left:0;width:88%;max-width:420px;background:#fff;display:flex;flex-direction:column;box-shadow:6px 0 30px rgba(0,0,0,.2);animation:slin .28s var(--ease) both}
@keyframes slin{from{transform:translateX(-100%)}to{transform:none}}
.cartp header{flex:none;display:flex;align-items:center;justify-content:space-between;height:56px;padding:0 16px;border-bottom:1px solid var(--line);padding-top:env(safe-area-inset-top,0px)}
.cartp header b{font-size:20px;font-weight:700}
.cartp .cx{width:40px;height:40px;border:0;background:var(--soft);border-radius:50%;font-size:16px;color:var(--ink)}
.cartl{flex:1;min-height:0;overflow-y:auto;padding:6px 16px}
.cline{display:grid;grid-template-columns:96px 1fr;gap:12px;padding:14px 0;border-bottom:1px solid var(--line)}
.cline img{width:96px;height:96px;object-fit:contain;background:#fff;box-shadow:inset 0 0 0 1px var(--line)}
.cline b{display:block;font-size:15px;font-weight:700;line-height:1.3}
.cline .s{font-size:13px;color:var(--sub);line-height:1.4}
.cline .p{font-size:15px;font-weight:700;margin-top:4px}
.cline .p small{font-weight:400;color:var(--sub);font-size:12.5px;margin-inline-start:6px}
.cline .act{grid-column:1/-1;display:flex;justify-content:space-between;align-items:center}
.cline .del{width:42px;height:42px;border:0;background:var(--soft);border-radius:4px;display:grid;place-items:center;color:var(--ink)}
.cline .cq{display:flex;align-items:center;background:var(--soft);border-radius:4px}
.cline .cq button{width:42px;height:42px;border:0;background:none;font:400 20px Heebo;color:var(--ink)}
.cline .cq button:disabled{opacity:.3}
.cline .cq output{min-width:40px;text-align:center;font-weight:700;font-variant-numeric:tabular-nums}
.cartf{flex:none;background:var(--soft);padding:16px 16px calc(16px + env(safe-area-inset-bottom,0px));display:flex;flex-direction:column;gap:10px}
.cartf .tot{text-align:center;font-size:18px;font-weight:700}
.cartf .free{text-align:center;font-size:13.5px;line-height:1.4;background:var(--soft);border-radius:10px;padding:8px 10px;margin-bottom:8px}
.cartf .free.ok{background:none;color:var(--sub)}
.cartf a,.cartf button{display:flex;align-items:center;justify-content:center;height:54px;border-radius:4px;font:700 16px Heebo;text-decoration:none}
.cartf .ck{background:var(--ink);color:#fff;border:0}
.cartf .more{background:#fff;color:var(--ink);border:1px solid var(--ink)}
.cartf .all{height:auto;font-weight:500;font-size:13.5px;color:var(--sub);text-decoration:underline;text-underline-offset:3px}
.cartl .hint{margin-top:30px}
/* the order sheet as a quantity table (as in hatstore): the price per cap by quantity, an arrow on the row of the chosen quantity */
.qtab{width:100%;max-width:330px;margin:4px auto 0;border-collapse:collapse;font-size:14.5px;font-variant-numeric:tabular-nums}
.qtab td{padding:9px 12px;text-align:center}
.qtab tr:nth-child(even) td{background:var(--soft)}
.qtab tr.on td{background:var(--ink);color:#fff;font-weight:700}
.qtab tr{cursor:pointer}
.qtab td.a{width:24px;padding:0;background:none!important;color:var(--gold);font-weight:700;font-size:18px}
.qtw{position:relative;margin:0 22px}
.qtw .ar{position:absolute;color:var(--gold);font-weight:700;font-size:18px;transition:top .2s}
.qrow{display:flex;align-items:center;justify-content:space-between;background:var(--soft);border-radius:4px;padding:6px 6px 6px 14px;margin:14px 0 0}
.qrow>span{font-size:15px;font-weight:500;padding-inline-start:8px}
.qrow .cq{display:flex;align-items:center}
.qrow .cq button{width:44px;height:44px;border:0;background:#fff;border-radius:4px;font:400 22px Heebo;color:var(--ink)}
.qrow .cq output{min-width:44px;text-align:center;font-weight:700;font-size:18px}
.qsum{margin:12px 0 0;font-size:15px}
.qsum div{display:flex;justify-content:space-between;padding:3px 2px}
.qsum .big{font-size:22px;font-weight:700}
@media (min-width:820px){
  .app{grid-template-rows:auto auto 1fr auto auto}
  .app>.stagew{grid-row:3/6}
  .stagew .preview{padding-bottom:10px}
  .stagew .ptag{bottom:8px}
  .app>.sheetp{position:relative;grid-column:2;grid-row:2/6;max-height:none;height:auto}
  .app[data-step=cap] .sheetp,.app[data-step=sum] .sheetp{max-height:none;height:auto}
  .app>.below{grid-column:2;grid-row:4;padding:16px 24px}
  .app>.bar3{grid-column:2;grid-row:5}
  .app.first[data-step=type] .stagew::after{display:none}
}
/* on a computer (3.12, the owner: "the desktop version is not fitted well"; approved mockups/studio-desktop): the sides in a
   column, the cap big, and a panel always open beside it (no sheet from below, no bar of three): what you design is in the
   panel, the tabs above its content, and the price with "add to cart" always at its foot */
@media (min-width:900px){
  .app{display:grid;grid-template-columns:440px minmax(0,1fr) 100px;grid-template-rows:auto minmax(0,1fr) auto auto;max-width:none;margin:0;column-gap:0}
  .app>.brand{grid-column:1/-1;grid-row:1}
  .app>.thumbs{grid-column:3;grid-row:2/5;flex-direction:column;justify-content:flex-start;align-items:center;gap:10px;padding:22px 14px}
  .app>.thumbs button{flex:none;width:68px;max-width:none;height:68px;border-bottom:0;border-radius:6px}
  .app>.stagew{grid-column:2;grid-row:2/5;min-height:0}
  .stagew>.top{inset:16px auto auto 16px}
  .app>.sheetp{grid-column:1;grid-row:2;position:relative;left:auto;right:auto;bottom:auto;display:flex;max-height:none;height:auto;min-height:0;margin:0;border-radius:0;box-shadow:none;border-inline-end:1px solid var(--line);transform:none!important;transition:none;z-index:1}
  .app[data-step=view]>.sheetp{display:flex}
  .app[data-step=cap]>.sheetp,.app[data-step=sum]>.sheetp{max-height:none;height:auto}
  .app[data-step=sum]>.sheetp{grid-row:2/5}
  .app>.sheetp .grabl{display:none}
  .app[data-step]>.sheetp .q{order:1;display:block;text-align:start;padding:24px 28px 8px}
  .app>.sheetp .q h1{font-size:26px}
  .app>.sheetp .prog{order:2;padding:4px 28px 12px;border-bottom:1px solid var(--line);flex-wrap:wrap}
  .app>.sheetp .tiles{order:3;flex:1;min-height:0;overflow-y:auto;padding:14px 28px 20px}
  .app>.sheetp .bar{order:4;padding:12px 28px 18px}
  .app>.sheetp .sdone{top:22px;left:24px}
  .app>.below,.app:not([data-step=view])>.below{grid-column:1;grid-row:3;display:flex;padding:14px 28px 4px;border-inline-end:1px solid var(--line);border-top:1px solid var(--line)}
  .app>.below .links{display:none}
  .app>.bar3,.app:not([data-step=view])>.bar3{grid-column:1;grid-row:4;display:block;height:auto;padding:8px 28px 20px;border:0;border-inline-end:1px solid var(--line)}
  .app>.bar3 #bmore,.app>.bar3 #bcap{display:none}
  .app>.bar3 .buy{width:100%;height:54px;border-radius:4px}
  .app[data-step=sum]>.below,.app[data-step=sum]>.bar3{display:none}
  .dsec{border-top:1px solid var(--line);padding:16px 0 6px;margin-top:10px}
  .dsec:first-child{border:0;margin:0;padding-top:2px}
  .dsec h2{display:flex;justify-content:space-between;align-items:baseline;margin:0 0 10px;font:500 16px Heebo;color:var(--ink)}
  .dsec h2 small{font-size:13px;font-weight:400;color:var(--sub)}
  .dsec .three{margin:0}
  .drow{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #eee;font-size:14.5px}
  .drow:last-child{border-bottom:0}
  .drow b{font-weight:500;min-width:70px}
  .drow span{flex:1;min-width:0;color:var(--sub);font-size:13.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .drow button{flex:none;border:1px solid var(--ink);background:#fff;border-radius:4px;padding:6px 12px;font:700 13px Heebo;color:var(--ink);cursor:pointer}
  .drow.on{background:var(--soft);margin:0 -10px;padding:10px;border-radius:6px;border-bottom:0}
}
</style>

<div class="loading" id="loading">טוענים…</div>
<div class="app" id="app">
  <div class="brand"><div class="bstrip" id="bstrip"></div><a class="bexit" id="bexit" href="../../"><span aria-hidden="true">→</span><b style="font-weight:500">לאתר</b></a><a class="blogo" id="blogo" href="../../" aria-label="כתרליון, לדף הבית"><img id="blion" alt="" hidden><img id="bmark" alt="KETERLION" hidden><b class="btxt">KETERLION</b><i class="gdot"></i></a><nav class="bnav" id="bnav" aria-label="תפריט האתר"></nav><a class="bwa" id="bwa" href="https://wa.me/97239385005?text=%D7%94%D7%99%D7%99%2C%20%D7%90%D7%A9%D7%9E%D7%97%20%D7%9C%D7%A2%D7%96%D7%A8%D7%94%20%D7%91%D7%A2%D7%99%D7%A6%D7%95%D7%91%20%D7%90%D7%99%D7%A9%D7%99" target="_blank" rel="noopener" aria-label="עזרה ב-WhatsApp"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3c-.2.3-.9.9-.9 2.2s.9 2.5 1 2.7c.1.2 1.8 2.8 4.4 3.9 1.6.7 2.3.8 3.1.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.2-.2-.5-.3z"/></svg><b>עזרה</b></a><a class="bcart" id="bcart" href="../../" aria-label="הסל"><svg viewBox="0 0 1000 1000" fill="currentColor" aria-hidden="true"><path d="M333 292L333 208C339 100 397 43 501 43 605 43 662 100 667 209V292H750C796 292 833 329 833 375V875C833 921 796 958 750 958H250C204 958 167 921 167 875V375C167 329 204 292 250 292H333ZM375 292H625L625 210C622 125 582 85 501 85 420 85 380 125 375 209L375 292ZM333 333H250C227 333 208 352 208 375V875C208 898 227 917 250 917H750C773 917 792 898 792 875V375C792 352 773 333 750 333H667V454C667 466 658 475 646 475S625 466 625 454L625 333H375L375 454C375 466 366 475 354 475 343 475 333 466 333 454L333 333Z"/></svg><i id="bcount" hidden></i></a></div>
  <div class="thumbs" id="thumbs" aria-label="הצדדים של הכובע"></div>
  <div class="stagew" id="stagew">
  <div class="top">
    <button class="ib" id="back" hidden aria-label="חזרה"><svg viewBox="0 0 24 24" width="24" height="24"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <span class="tools" role="group" aria-label="כלים"><button class="ib tb" id="ideasTop" aria-label="רעיונות: כובעים מוכנים לשנות" title="רעיונות"><svg viewBox="0 0 24 24" width="21" height="21"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="9" cy="10" r="1.2" fill="currentColor"/><circle cx="15" cy="10" r="1.2" fill="currentColor"/><path d="M8.5 14.5c1.8 2 5.2 2 7 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg><span>רעיונות</span></button><button class="ib tb" id="undo" disabled aria-label="ביטול הפעולה האחרונה" title="ביטול"><svg viewBox="0 0 24 24" width="21" height="21"><path d="M9 14L4 9l5-5M4 9h10.5a5.5 5.5 0 010 11H11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>ביטול</span></button>
    <button class="ib tb" id="restartTop" aria-label="להתחיל מחדש" title="להתחיל מחדש"><svg viewBox="0 0 24 24" width="21" height="21"><path d="M4 12a8 8 0 108-8 8.3 8.3 0 00-5.7 2.3L4 8.5M4 4v4.5h4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>מההתחלה</span></button>
    <button class="ib tb" id="shareTop" aria-label="לשתף את העיצוב: קישור או תמונה" title="לשתף את העיצוב"><svg viewBox="0 0 24 24" width="21" height="21"><path d="M12 15V3m0 0L7.5 7.5M12 3l4.5 4.5M5 13v5a2 2 0 002 2h10a2 2 0 002-2v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>שיתוף</span></button>
    <button class="ib tb" id="saveTop" aria-label="לשמור את העיצוב בחשבון" title="לשמור את העיצוב"><svg viewBox="0 0 24 24" width="21" height="21"><path d="M6 3h12v18l-6-4.5L6 21z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><span>לשמור</span></button></span>
    <span class="stepl" id="stepl"></span>
    <button class="order" id="order" hidden><span>ההזמנה שלי</span><i id="orderp"></i></button>
  </div>
  <div class="preview" id="preview"></div>
  </div>
  <div class="below" id="below"><div class="links" id="blinks"></div><button type="button" class="pr" id="bprice"><b id="bp"></b><small>הנחה מ-2 כובעים</small></button></div>
  <div class="bar3" id="bar3"><button type="button" id="bmore"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>עוד רקמה</button><button type="button" id="bcap"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M4 12a8 8 0 108-8 8.3 8.3 0 00-5.7 2.3L4 8.5M4 4v4.5h4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>להחליף מוצר</button><button type="button" class="buy" id="bbuy">לסיכום העיצוב ‹</button></div>
  <div class="sheetp" id="sheetp"><span class="grabl" aria-hidden="true"></span><button type="button" class="sdone" id="sdone"></button>
  <div class="q"><h1 id="qt"></h1><p id="qs"></p></div>
  <div class="tiles" id="tiles"></div>
  <nav class="prog" id="prog" aria-label="כלים"></nav>
  <div class="bar"><button class="back2" id="back2" hidden aria-label="חזרה"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>חזרה</span></button><button class="go" id="go"></button></div>
  </div>
</div>
<div class="sheetbg" id="sheet" hidden><div class="sheet" id="sheetin"></div></div>
<div class="cartbg" id="cartd" hidden><aside class="cartp" role="dialog" aria-label="הסל"><header><b>הסל</b><button type="button" class="cx" id="cartx" aria-label="סגירה">✕</button></header><div class="cartl" id="cartl"></div><footer class="cartf" id="cartf"></footer></aside></div>

<script>
(function () {
  'use strict';
  var BASE = window.KLS_BASE || '../../plugins/kl-studio/assets/';
  var IMG = 1024, MIN_LETTER = (window.KLS_CFG && +KLS_CFG.minLetter) || 0.8, TEXT_MAX = (window.KLS_CFG && +KLS_CFG.textMax) || 18; // cm: smaller letters do not read as embroidery
  var THREADS = [['2149','לבן','#F6F6F2'],['2150','שחור','#141414'],['2275','בז׳','#D9C49A'],['2296','כסף','#8E9196'],['2290','חום בהיר','#A57A4E'],['2135','חום','#5A3A22'],['2050','כתום','#EE7A1E'],['2005','צהוב ניאון','#DDEB1C'],['2182','אדום','#D8343A'],['2166','ורוד','#EE86B2'],['2084','סגול','#6A3C99'],['2069','כחול רויאל','#1F4FB5'],['2066','תכלת','#3E7BD8'],['2073','נייבי','#1E2848'],['2242','ירוק','#1E7A3C'],['2250','ירוק עלה','#6BAE3A']].map(function (t) { return { code: t[0], name: t[1], hex: t[2] }; });
  /* 20.12 (the owner: "STaM, the writing of a Torah scribe"): Stam Ashkenaz CLM from Culmus 0.140 (GPL with the font exception,
     free for web use; assets/fonts). 15KB, so it is inside the page: no extra file to upload, and the pictures (share, cart) can use it */
  var STAM_FONT = 'data:font/ttf;base64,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AHMAZgAuAG4AZQB0ACkACgAKAEMAbwBwAHkAcgBpAGcAaAB0ACAALgAyADAAMAA3AC0AMgAwADEAMAAgAGIAeQAgAFkAbwByAGEAbQAgAEcAbgBhAHQACgAoAHkAbwByAGEAbQAuAGcAbgBhAHQAQABnAG0AYQBpAGwALgBjAG8AbQApAC4AIABEAGkAcwB0AHIAaQBiAHUAdABlAGQAIAB1AG4AZABlAHIAIAB0AGgAZQAgAHQAZQByAG0AcwAgAG8AZgAgAEcATgBVACAARwBlAG4AZQByAGEAbAAgAFAAdQBiAGwAaQBjACAATABpAGMAZQBuAHMAZQAgAHYAZQByAHMAaQBvAG4AIAAyACgAaAB0AHQAcAA6AC8ALwB3AHcAdwAuAGcAbgB1AC4AbwByAGcALwBsAGkAYwBlAG4AcwBlAHMALwBnAHAAbAAuAGgAdABtAGwAKQAuAAoACgAKAEEAcwAgAGEAIABzAHAAZQBjAGkAYQBsACAAZQB4AGMAZQBwAHQAaQBvAG4ALAAgAGkAZgAgAHkAbwB1ACAAYwByAGUAYQB0AGUAIABhACAAZABvAGMAdQBtAGUAbgB0ACAAdwBoAGkAYwBoACAAdQBzAGUAcwAgAHQAaABpAHMAIABmAG8AbgB0ACwAIABhAG4AZAAgAGUAbQBiAGUAZAAgAHQAaABpAHMAIABmAG8AbgB0ACAAbwByACAAdQBuAGEAbAB0AGUAcgBlAGQAIABwAG8AcgB0AGkAbwBuAHMAIABvAGYAIAB0AGgAaQBzACAAZgBvAG4AdAAgAGkAbgB0AG8AIAB0AGgAZQAgAGQAbwBjAHUAbQBlAG4AdAAsACAAdABoAGkAcwAgAGYAbwBuAHQAIABkAG8AZQBzACAAbgBvAHQAIABiAHkAIABpAHQAcwBlAGwAZgAgAGMAYQB1AHMAZQAgAHQAaABlACAAcgBlAHMAdQBsAHQAaQBuAGcAIABkAG8AYwB1AG0AZQBuAHQAIAB0AG8AIABiAGUAIABjAG8AdgBlAHIAZQBkACAAYgB5ACAAdABoAGUAIABHAE4AVQAgAEcAZQBuAGUAcgBhAGwAIABQAHUAYgBsAGkAYwAgAEwAaQBjAGUAbgBzAGUALgAgAFQAaABpAHMAIABlAHgAYwBlAHAAdABpAG8AbgAgAGQAbwBlAHMAIABuAG8AdAAgAGgAbwB3AGUAdgBlAHIAIABpAG4AdgBhAGwAaQBkAGEAdABlACAAYQBuAHkAIABvAHQAaABlAHIAIAByAGUAYQBzAG8AbgBzACAAdwBoAHkAIAB0AGgAZQAgAGQAbwBjAHUAbQBlAG4AdAAgAG0AaQBnAGgAdAAgAGIAZQAgAGMAbwB2AGUAcgBlAGQAIABiAHkAIAB0AGgAZQAgAEcATgBVACAARwBlAG4AZQByAGEAbAAgAFAAdQBiAGwAaQBjACAATABpAGMAZQBuAHMAZQAuACAASQBmACAAeQBvAHUAIABtAG8AZABpAGYAeQAgAHQAaABpAHMAIABmAG8AbgB0ACwAIAB5AG8AdQAgAG0AYQB5ACAAZQB4AHQAZQBuAGQAIAB0AGgAaQBzACAAZQB4AGMAZQBwAHQAaQBvAG4AIAB0AG8AIAB5AG8AdQByACAAdgBlAHIAcwBpAG8AbgAgAG8AZgAgAHQAaABlACAAZgBvAG4AdAAsACAAYgB1AHQAIAB5AG8AdQAgAGEAcgBlACAAbgBvAHQAIABvAGIAbABpAGcAYQB0AGUAZAAgAHQAbwAgAGQAbwAgAHMAbwAuACAASQBmACAAeQBvAHUAIABkAG8AIABuAG8AdAAgAHcAaQBzAGgAIAB0AG8AIABkAG8AIABzAG8ALAAgAGQAZQBsAGUAdABlACAAdABoAGkAcwAgAGUAeABjAGUAcAB0AGkAbwBuACAAcwB0AGEAdABlAG0AZQBuAHQAIABmAHIAbwBtACAAeQBvAHUAcgAgAHYAZQByAHMAaQBvAG4ALgAgAABDcmVhdGVkIGJ5IFlvcmFtIEduYXQgd2l0aCBGb250Rm9yZ2UgKGh0dHA6Ly9mb250Zm9yZ2Uuc2YubmV0KQoKQ29weXJpZ2h0IC4yMDA3LTIwMTAgYnkgWW9yYW0gR25hdAooeW9yYW0uZ25hdEBnbWFpbC5jb20pLiBEaXN0cmlidXRlZCB1bmRlciB0aGUgdGVybXMgb2YgR05VIEdlbmVyYWwgUHVibGljIExpY2Vuc2UgdmVyc2lvbiAyKGh0dHA6Ly93d3cuZ251Lm9yZy9saWNlbnNlcy9ncGwuaHRtbCkuCgoKQXMgYSBzcGVjaWFsIGV4Y2VwdGlvbiwgaWYgeW91IGNyZWF0ZSBhIGRvY3VtZW50IHdoaWNoIHVzZXMgdGhpcyBmb250LCBhbmQgZW1iZWQgdGhpcyBmb250IG9yIHVuYWx0ZXJlZCBwb3J0aW9ucyBvZiB0aGlzIGZvbnQgaW50byB0aGUgZG9jdW1lbnQsIHRoaXMgZm9udCBkb2VzIG5vdCBieSBpdHNlbGYgY2F1c2UgdGhlIHJlc3VsdGluZyBkb2N1bWVudCB0byBiZSBjb3ZlcmVkIGJ5IHRoZSBHTlUgR2VuZXJhbCBQdWJsaWMgTGljZW5zZS4gVGhpcyBleGNlcHRpb24gZG9lcyBub3QgaG93ZXZlciBpbnZhbGlkYXRlIGFueSBvdGhlciByZWFzb25zIHdoeSB0aGUgZG9jdW1lbnQgbWlnaHQgYmUgY292ZXJlZCBieSB0aGUgR05VIEdlbmVyYWwgUHVibGljIExpY2Vuc2UuIElmIHlvdSBtb2RpZnkgdGhpcyBmb250LCB5b3UgbWF5IGV4dGVuZCB0aGlzIGV4Y2VwdGlvbiB0byB5b3VyIHZlcnNpb24gb2YgdGhlIGZvbnQsIGJ1dCB5b3UgYXJlIG5vdCBvYmxpZ2F0ZWQgdG8gZG8gc28uIElmIHlvdSBkbyBub3Qgd2lzaCB0byBkbyBzbywgZGVsZXRlIHRoaXMgZXhjZXB0aW9uIHN0YXRlbWVudCBmcm9tIHlvdXIgdmVyc2lvbi4gAABTAHQAYQBtACAAQQBzAGgAawBlAG4AYQB6ACAAQwBMAE0AAFN0YW0gQXNoa2VuYXogQ0xNAABNAGUAZABpAHUAbQAATWVkaXVtAABGAG8AbgB0AEYAbwByAGcAZQAgADIALgAwACAAOgAgAFMAdABhAG0AIABBAHMAaABrAGUAbgBhAHoAIABDAEwATQAgADoAIAA5AC0AMQAwAC0AMgAwADEAMAAARm9udEZvcmdlIDIuMCA6IFN0YW0gQXNoa2VuYXogQ0xNIDogOS0xMC0yMDEwAABTAHQAYQBtACAAQQBzAGgAawBlAG4AYQB6ACAAQwBMAE0AAFN0YW0gQXNoa2VuYXogQ0xNAABWAGUAcgBzAGkAbwBuACAAMAAuADEAMQAwACAAAFZlcnNpb24gMC4xMTAgAABTAHQAYQBtAEEAcwBoAGsAZQBuAGEAegBDAEwATQAAU3RhbUFzaGtlbmF6Q0xNAAAAAgAAAAAAAP9qAGQAAAAAAAAAAAAAAAAAAAAAAAAAAAB7AAAAAQACAAMABAAFAAYABwAIAAkACgALAAwADQAOAA8AEAARABIAEwAUABUAFgAXABgAGQAaABsAHAAdAB4AHwAgACEAIgAjAD4APwBAAEEAQgECAQMBBAEFAQYBBwEIAQkBCgELAQwBDQEOAQ8BEAERARIBEwEUARUBFgEXARgBGQEaARsBHAEdAR4BHwEgASEBIgEjASQBJQEmAScBKAEpASoBKwEsAS0BLgEvATABMQEyATMBNAE1ATYBNwE4ATkBOgE7ATwBPQE+AT8BQAFBAUIBQwFEAUUBRgFHAUgBSQFKAUsBTAFNAU4BTwFQAVEBUgFTB3VuaTA1OTEHdW5pMDU5Mgd1bmkwNTkzB3VuaTA1OTQHdW5pMDU5NQd1bmkwNTk2B3VuaTA1OTcHdW5pMDU5OAd1bmkwNTk5B3VuaTA1OUEHdW5pMDU5Qgd1bmkwNTlDB3VuaTA1OUQHdW5pMDU5RQd1bmkwNTlGB3VuaTA1QTAHdW5pMDVBMQd1bmkwNUEyB3VuaTA1QTMHdW5pMDVBNAd1bmkwNUE1B3VuaTA1QTYHdW5pMDVBNwd1bmkwNUE4B3VuaTA1QTkHdW5pMDVBQQd1bmkwNUFCB3VuaTA1QUMHdW5pMDVBRAd1bmkwNUFFB3VuaTA1QUYJYWZpaTU3Nzk5CWFmaWk1NzgwMQlhZmlpNTc4MDAJYWZpaTU3ODAyCWFmaWk1Nzc5MwlhZmlpNTc3OTQJYWZpaTU3Nzk1CWFmaWk1Nzc5OAlhZmlpNTc3OTcJYWZpaTU3ODA2B3VuaTA1QkEJYWZpaTU3Nzk2CWFmaWk1NzgwNwlhZmlpNTc4MzkJYWZpaTU3NjQ1CWFmaWk1Nzg0MQlhZmlpNTc4NDIJYWZpaTU3ODA0CWFmaWk1NzgwMwlhZmlpNTc2NTgHdW5pMDVDNAd1bmkwNUM1B3VuaTA1QzYHdW5pMDVDNwlhZmlpNTc2NjQJYWZpaTU3NjY1CWFmaWk1NzY2NglhZmlpNTc2NjcJYWZpaTU3NjY4CWFmaWk1NzY2OQlhZmlpNTc2NzAJYWZpaTU3NjcxCWFmaWk1NzY3MglhZmlpNTc2NzMJYWZpaTU3Njc0CWFmaWk1NzY3NQlhZmlpNTc2NzYJYWZpaTU3Njc3CWFmaWk1NzY3OAlhZmlpNTc2NzkJYWZpaTU3NjgwCWFmaWk1NzY4MQlhZmlpNTc2ODIJYWZpaTU3NjgzCWFmaWk1NzY4NAlhZmlpNTc2ODUJYWZpaTU3Njg2CWFmaWk1NzY4NwlhZmlpNTc2ODgJYWZpaTU3Njg5CWFmaWk1NzY5MAAAAAMACAAAABAAAf//AAMAAQAAAA4AAAAkACwAAAACAAMAAwBbAAEAXABcAAMAXQB6AAEABAAAAAIAAAABAAAAAQAAAAEAAAAKABwAHgABaGVicgAIAAQAAAAA//8AAAAAAAAAAQAAAAoAHgAsAAFoZWJyAAgABAAAAAD//wABAAAAAW1hcmsACAAAAAEAAAABAAQABAABAAEACAABAPAA5gABAPYADAAbADgAPgBEAEoAUABWAFwAYgBoAG4AdAB6AIAAhgCMAJIAmACeAKQAqgCwALYAvADCAMgAzgDUAAEB7QAAAAECRAAAAAEBdQAyAAECZQAAAAECSAAAAAEA9gAAAAEBDAAAAAECVAAEAAECeAAAAAEA8wAAAAEB0AAAAAECGwAAAAECHgAAAAECTQAAAAECegAAAAEBEQAAAAEBZAAAAAECQQAAAAEC1AAAAAECPwAAAAECTwAAAAECZwAAAAECVwAAAAECCgAAAAECOQAAAAEChwAAAAECQwAAAAIAAQBgAHoAAAABAAEAXAABAAAABgABAAAAAAAAAAAAAQAAAADH/rDfAAAAAMFFcz4AAAAAyNYxkA==';
  (function () { var s = document.createElement('style'); s.textContent = "@font-face{font-family:'Stam Ashkenaz CLM';src:url(" + STAM_FONT + ") format('truetype');font-display:block}"; document.head.appendChild(s); })();
  var FONTS = [['אריאל',"'Arimo',sans-serif",700,1],['אהרוני',"'Heebo',sans-serif",800,1],['פרנק',"'Frank Ruhl Libre',serif",700,1],['דוד',"'David Libre',serif",700,1],['נרקיס',"'Assistant',sans-serif",700,1],['הצבי',"'Suez One',serif",400,1],['שרון',"'Secular One',sans-serif",400,1],['מנואל',"'Rubik',sans-serif",700,1],['מנטובה',"'Bellefair',serif",400,1],['סת״ם',"'Stam Ashkenaz CLM','Frank Ruhl Libre',serif",400,1],['כתב יד',"'Playpen Sans Hebrew',cursive",700,1],['Block',"'Archivo',sans-serif",800,0],['Arial',"'Arimo',sans-serif",700,0],['Times',"'Tinos',serif",700,0],['Impact',"'Anton',sans-serif",400,0],['Rockwell',"'Arvo',serif",700,0],['קרן',"'Fredoka',sans-serif",700,1],['קו',"'IBM Plex Sans Hebrew',sans-serif",700,1],['חיים',"'Karantina',sans-serif",700,1],['עדי',"'Miriam Libre',sans-serif",700,1],['דרוגולין',"'Bona Nova',serif",700,1],['מכחול',"'Amatic SC',cursive",700,1],['וילנא',"'Noto Serif Hebrew',serif",700,1],['Old English',"'UnifrakturMaguntia',serif",400,0],['College',"'Graduate',serif",400,0],['Script',"'Pacifico',cursive",400,0],['Futura',"'Jost',sans-serif",700,0],['Bodoni',"'Bodoni Moda',serif",700,0],['Garamond',"'EB Garamond',serif",700,0],['Typewriter',"'Courier Prime',monospace",700,0],['Microgramma',"'Michroma',sans-serif",400,0],['Felt Tip',"'Permanent Marker',cursive",400,0],['Racer',"'Racing Sans One',sans-serif",400,0],['Stencil',"'Allerta Stencil',sans-serif",400,0]]
    .map(function (f) { return { name: f[0], css: f[1], w: f[2], he: !!f[3] }; });
  var SIDES = ['front', 'right', 'left', 'back'], LABEL = { front: 'חזית', right: 'צד ימין', left: 'צד שמאל', back: 'מאחור' }, ON = { front: 'בחזית', right: 'בצד הימני', left: 'בצד השמאלי', back: 'מאחור' };
  var PRICE = { dad: 100, baseball: 109 }, ADD = { gallery: 50, text: 79, logo: 129 }, EXTRA = 35;
  var M, VAR = [], GAL = [], CATS = [], CFG = window.KLS_CFG || null; // CFG: set by the plugin (cart endpoints, nonce, live prices and stock)
  // the kiosk's fonts, in order, as the plugin knows them (settings.php kls_fonts ids)
  var FONT_IDS = ['ariel', 'aharoni', 'frank', 'david', 'narkis', 'hazvi', 'sharon', 'manuel', 'mantova', 'stam', 'guttman', 'block2', 'arial', 'times', 'impact', 'rockwell', 'keren', 'kav', 'haim', 'adii', 'drogolin', 'yadbrush', 'vilna', 'oldenglish', 'college', 'script2', 'futura', 'bodoni', 'garamond', 'typewriter', 'microgramma', 'felttip', 'racer', 'stencil'];
  var S = { shape: 'dad', variant: null, items: {}, side: 'front', qty: 1, cat: 'הכול', capTab: 'dad' };
  var LOGOS = {}; // id → { orig, clean, w, h, cw, ch } (kept out of the items, so undo and saving stay light)
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function rgb(hex) { var n = parseInt(hex.slice(1), 16); return [n >> 16, n >> 8 & 255, n & 255]; }
  function light(hex) { var c = rgb(hex); return (c[0] * 299 + c[1] * 587 + c[2] * 114) / 1000 > 150; }
  function lum(hex) { return rgb(hex).map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }).reduce(function (a, v, i) { return a + v * [0.2126, 0.7152, 0.0722][i]; }, 0); }
  function contrast(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
  function cur() { return VAR.find(function (v) { return v.id === S.variant; }); }
  function thr(code) { return THREADS.find(function (t) { return t.code === code; }) || INKS.find(function (t) { return t.code === code; }) || THREADS[0]; }
  function it() { return S.items[S.side]; }
  function lines(x) { return [(x.text || '').trim(), (x.text2 || '').trim()].filter(Boolean); }
  function hasCap() { return false; } // text under a design was taken out (1.12)
  function filled(x) { return !!x && (x.type === 'gallery' ? !!x.id : x.type === 'text' ? lines(x).length > 0 : !!x.logoId); }
  function done() { return SIDES.filter(function (s) { return filled(S.items[s]); }); }
  function hasHeb(t) { return /[֐-׿]/.test(t || ''); }
  function hasLat(t) { return /[A-Za-z]/.test(t || ''); }
  function fontsFor(t) { return hasHeb(t) ? FONTS.filter(function (f) { return f.he; }) : hasLat(t) ? FONTS.filter(function (f) { return !f.he; }) : FONTS; }
  function logoSrc(x) { var L = LOGOS[x.logoId]; return L ? (x.clean !== false && L.clean ? L.clean : L.orig) : ''; }
  function logoAr(x) { var L = LOGOS[x.logoId]; return L ? (x.clean !== false && L.clean ? L.cw / L.ch : L.w / L.h) : 1; }
  // one thing per place: a book design, a text or a logo (1.12, the owner: no text under a design or a logo)
  function typePrice(x) { return ADD[x.type]; }
  // the shirt in "change product" (3.12): its page and photos come from the site (KLS_CFG.shirt); here, the local mockup's
  // a computer: the panel beside the cap instead of the sheet from below (3.12, mockups/studio-desktop)
  var DESK = window.matchMedia('(min-width:900px)'), tabFor = null; // tabFor: the product whose tab the panel last showed
  function sideDesc(o) { if (o.type === 'gallery') { var g = GAL.find(function (q2) { return q2.id === o.id; }); return 'ספר הרקמות: ' + (g ? g.short : ''); } return o.type === 'text' ? '"' + lines(o).join(' / ') + '"' : 'הלוגו שלכם'; }
  function shirtCfg() {
    var c = (window.KLS_CFG && KLS_CFG.shirt) || { url: '/product/custom-shirt/', imgs: ['../zakeke-shirts/out/black-front.jpg', '../zakeke-shirts/out/sage-front.jpg', '../zakeke-shirts/out/white-back.jpg'] };
    return { url: c.url, imgs: c.imgs || [], price: c.price || 119, total: c.total || 219 };
  }
  /* ---------- the shirt in the same tool (3.12, the owner approved mockups/studio-shirt/v2) ----------
     Front and back only; a text or a logo, printed in full colour (no book: the book is embroidery); one price for the print,
     on one side or both. Sizes S–3XL, each a variation of the shirt product. On the site the colours, photos, sizes and stock
     come from the plugin (KLS_CFG.shirt.colors); here, the local photos. */
  var CAP_SIDES = SIDES.slice(), SHIRT_PRINT = 60, SHIRT_TIERS = [[2, 2, 50], [3, 5, 40], [6, 9, 30], [10, 23, 20]], SHIRT_EXTRA = 35, SIZES = ['S', 'M', 'L', 'XL', '2XL', '3XL'];
  var TIERS = [[2, 2, 50], [3, 5, 50], [6, 9, 10], [10, 23, 0]]; // quantity: added to the cap price, one design included (the plugin's tiers)
  var TTIERS = { gallery: [[2, 2, 40], [3, 5, 30], [6, 9, 25], [10, 23, 0]], text: [[2, 2, 60], [3, 5, 50], [6, 9, 35], [10, 23, 5]], logo: [[2, 2, 100], [3, 5, 80], [6, 9, 50], [10, 23, 10]] }; // the same, by design type (the owner, 15.12.2026: logo 229 / 200 / 180 / 150 / 110)
  // on the site the prices come from the plugin's settings (3.12 test: they were fixed here, so a change there showed one price and charged another)
  if (CFG && CFG.price) { var cp = CFG.price; if (cp.type) Object.keys(ADD).forEach(function (k) { if (cp.type[k] != null) ADD[k] = +cp.type[k]; }); if (cp.extra != null) EXTRA = +cp.extra; if (cp.shirtPrint != null) SHIRT_PRINT = +cp.shirtPrint; if (cp.shirtTiers && cp.shirtTiers.length) SHIRT_TIERS = cp.shirtTiers.map(function (t) { return [+t.min, +t.max, +t.add]; }); if (cp.shirtExtra != null) SHIRT_EXTRA = +cp.shirtExtra; if (cp.tiers && cp.tiers.length) TIERS = cp.tiers.map(function (t) { return [+t.min, +t.max, +t.add]; }); if (cp.typeTiers) Object.keys(cp.typeTiers).forEach(function (k) { var a = cp.typeTiers[k]; if (a && a.length) TTIERS[k] = a.map(function (t) { return [+t.min, +t.max, +t.add]; }); }); }
  function printAt(q) { if (q < 2) return SHIRT_PRINT; var a = SHIRT_PRINT; SHIRT_TIERS.forEach(function (t) { if (q >= t[0]) a = t[2]; }); return a; } // one shirt: the print price; more: the tier (the last one above it)
  function tierAdd(q, ty) { var T = (ty && TTIERS[ty]) || TIERS, a = null; T.forEach(function (t) { if (q >= t[0] && q <= t[1]) a = t[2]; }); if (a == null && T.length && q > T[T.length - 1][1]) a = T[T.length - 1][2]; return a == null ? 0 : a; }
  function shirtBase(v) { return +((v.prices && S.size && v.prices[S.size]) || v.price); } // a size may cost more (2XL, 3XL)
  function basePrice(v) { return isShirt(v) ? shirtBase(v) : (v.price || PRICE[v.shape]); }
  var SHIRT_SHAPE = { name: 'חולצה', sides: {
    front: { maxW: 30, maxH: 40, ppcm: 9.5, cx: 0, cy: -30, vb: [60, 60, 904, 904], letter: 6 },
    back: { maxW: 30, maxH: 40, ppcm: 9.5, cx: 0, cy: -70, vb: [60, 60, 904, 904], letter: 6 } } };
  var SHIRT_LOCAL = [['black', 'שחור', '#171717'], ['white', 'לבן', '#F4F4F2'], ['brown', 'חום', '#563E32'], ['sage', 'ירוק מרווה', '#B3B19C'], ['skyblue', 'תכלת', '#B1C4DA'], ['lavender', 'סגול בהיר', '#B9B6CA']];
  // the sweatshirt and the long sleeve (15.12, the owner: "אתה יכול להוסיף את הפוטרים והכל"): the same print, their own photos
  var GARM = {
    shirt: { name: 'חולצה', dir: 'shirts', price: 119, shape: SHIRT_SHAPE },
    sweat: { name: 'פוטר', dir: 'sweats', price: 270, shape: { name: 'פוטר', sides: {
      front: { maxW: 30, maxH: 40, ppcm: 9, cx: 0, cy: -100, vb: [60, 60, 904, 904], letter: 6 },
      back: { maxW: 30, maxH: 40, ppcm: 9, cx: 0, cy: -120, vb: [60, 60, 904, 904], letter: 6 } } } },
    ls: { name: 'שרוול ארוך', dir: 'longsleeves', price: 219, shape: { name: 'שרוול ארוך', sides: {
      front: { maxW: 30, maxH: 40, ppcm: 9.5, cx: 0, cy: -50, vb: [60, 60, 904, 904], letter: 6 },
      back: { maxW: 30, maxH: 40, ppcm: 9.5, cx: 0, cy: -120, vb: [60, 60, 904, 904], letter: 6 } } } }
  };
  var GARM_LOCAL = { shirt: SHIRT_LOCAL, sweat: [['black', 'שחור', '#1E1E1E'], ['grey', 'אפור', '#8C8C8A'], ['green', 'ירוק', '#2F5E45'], ['brown', 'חום', '#5A4234']], ls: [['white', 'לבן', '#F4F4F2'], ['black', 'שחור', '#171717'], ['beige', "בז'", '#D9CBB8']] };
  function isG(k) { return !!GARM[k]; }
  // the print's colours: the same names as the threads, and gold (any colour prints; these keep the choice short)
  var INKS = THREADS.map(function (t) { return { code: 'P' + t.code, name: t.name, hex: t.hex }; }).concat([{ code: 'PGLD', name: 'זהב', hex: '#AE8E42' }]);
  function isShirt(v) { v = v || cur(); return !!v && isG(v.shape); } // any garment: the shirt, the sweatshirt, the long sleeve
  // the cap's word, the shirt's word; on a sweatshirt the shirt's words become the sweatshirt's (a long sleeve is a shirt too)
  function P(a, b) { if (!isShirt()) return a; return cur().shape === 'sweat' ? b.replace(/חולצה אחת/g, 'פוטר אחד').replace(/חולצות/g, 'פוטרים').replace(/חולצה/g, 'פוטר') : b; }
  function COLS() { return isShirt() ? INKS : THREADS; }
  function KINDS() { return isShirt() ? ['text', 'logo'] : ['gallery', 'text', 'logo']; }
  function syncSides() { // the shirt has two places, the cap four (the same array, so every list that holds it follows)
    var want = isShirt() ? ['front', 'back'] : CAP_SIDES;
    if (SIDES.join() !== want.join()) { SIDES.length = 0; Array.prototype.push.apply(SIDES, want); }
    LABEL.back = isShirt() ? 'גב' : 'מאחור'; ON.back = isShirt() ? 'בגב' : 'מאחור';
    var th = document.getElementById('thumbs'); if (th) th.setAttribute('aria-label', P('הצדדים של הכובע', 'הצדדים של החולצה'));
    if (SIDES.indexOf(S.side) < 0) S.side = 'front';
  }
  function imgOf(v, side) { return v.img ? v.img[side] : BASE + 'caps/' + v.id + '-' + side + '.jpg'; }
  function nearestCol(list, hex) { var c = rgb(hex); return list.map(function (t) { var d = rgb(t.hex); return { t: t, d: Math.pow(d[0] - c[0], 2) + Math.pow(d[1] - c[1], 2) + Math.pow(d[2] - c[2], 2) }; }).sort(function (a, b) { return a.d - b.d; })[0].t.code; }
  function shirtVars() { // every garment: on the site from the plugin (KLS_CFG.garments; before 15.12 KLS_CFG.shirt), here the local photos
    var out = [];
    Object.keys(GARM).forEach(function (g, gi) {
      if (CFG) { // on the site: only what the site sells
        var src = (CFG.garments && CFG.garments[g]) || (g === 'shirt' && CFG.shirt), c = src && src.colors;
        if (c) out = out.concat(c.filter(function (o) { return o.sizes && Object.keys(o.sizes).some(function (k) { return o.stock[k]; }); }).map(function (o) {
          return { id: +o.sizes[Object.keys(o.sizes)[0]], shape: g, slug: o.slug, name: o.name, hex: o.hex, img: o.img, sizes: o.sizes, stock: o.stock, price: +o.price || GARM[g].price, prices: o.prices || null };
        }));
        return;
      }
      GARM_LOCAL[g].forEach(function (o, i) { // the mockup: made-up ids, every size in stock
        var sz = {}, st = {}; SIZES.forEach(function (s, j) { sz[s] = 990000 + gi * 1000 + i * 10 + j; st[s] = true; });
        out.push({ id: sz.S, shape: g, slug: o[0], name: o[1], hex: o[2], img: { front: BASE + GARM[g].dir + '/' + o[0] + '-front.jpg', back: BASE + GARM[g].dir + '/' + o[0] + '-back.jpg' }, sizes: sz, stock: st, price: GARM[g].price });
      });
    });
    return out;
  }
  // a new product: the cap and the shirt carry the design over, except the book (embroidery only); colours go to the nearest
  function setVariant(id) {
    var was = cur(), wasShirt = isShirt(was); S.variant = id; var v = cur(); S.shape = v.shape;
    if (was && wasShirt !== isShirt(v)) {
      var lost = false;
      Object.keys(S.items).forEach(function (s) {
        var x = S.items[s]; if (!x) return;
        // on a shirt: no book (embroidery only) and no sides of a cap; undo brings them back (3.12 test: they used to come back on the cap unseen, and be charged)
        if (isShirt(v) && (x.type === 'gallery' || (s !== 'front' && s !== 'back'))) { delete S.items[s]; lost = lost || filled(x); return; }
        if (x.thread) x.thread = nearestCol(isShirt(v) ? INKS : THREADS, thr(x.thread).hex);
      });
      if (lost) toast('ספר הרקמות והרקמה בצדי הכובע זמינים רק בכובע, ולכן לא עברו ל' + (M.shapes[v.shape] ? M.shapes[v.shape].name : 'חולצה') + ' · ↶ ביטול מחזיר', 5000);
    }
    if (was && was.id !== v.id) { // a colour that won't show on the new product (white print on a white shirt) moves to the one that stands out most (full test order 6.12)
      var swapped = false;
      Object.keys(S.items).forEach(function (s) {
        var x = S.items[s]; if (!x || !x.thread || contrast(thr(x.thread).hex, v.hex) >= 1.45) return;
        x.thread = COLS().slice().sort(function (a, b) { return contrast(b.hex, v.hex) - contrast(a.hex, v.hex); })[0].code; swapped = true;
      });
      if (swapped) toast(P('החוט', 'ההדפס') + ' לא היה בולט על ' + v.name + ', אז החלפנו לצבע שבולט · ↶ ביטול מחזיר');
    }
    if (!isShirt(v)) S.size = null;
    syncSides();
  }

  /* ---------- the cap with its embroidery (same geometry as the plugin, from cap-model.json) ---------- */
  function geo(v, side) {
    var sh = (isG(v.shape) ? GARM[v.shape].shape : M.shapes[v.shape]).sides[side], c = (side === 'front' ? v.front : v.c && v.c[side]) || [sh.cx, sh.cy]; // per photo when measured (back: centred, above the strap opening)
    var vb = (v.vb && v.vb[side]) || sh.vb || [112, 112, 800, 800], p = vb[2] * 0.025;
    return { cx: IMG / 2 + c[0], cy: IMG / 2 + c[1], k: (v.ppcm && v.ppcm[side]) || sh.ppcm, vb: [vb[0] - p, vb[1] - p, vb[2] + 2 * p, vb[3] + 2 * p], maxW: sh.maxW, maxH: sh.maxH, letter: sh.letter || 2.4 };
  }
  var measure = document.createElement('canvas').getContext('2d');
  function tw(txt, fo, fs) { measure.font = fo.w + ' ' + fs + 'px ' + fo.css; return measure.measureText(txt).width; }
  function capFont(t) { return hasLat(t) && !hasHeb(t) ? 11 : 1; } // a caption: Aharoni for Hebrew, Block for English
  /* the design's box in photo px, at x.scale (0.25–1) of the biggest that fits the embroidery area.
     Text: one or two lines (letters up to 2.4 cm), or one line on an arc. Book design / logo: may carry a caption under it. */
  function sizeOf(x, G) {
    var aw = G.maxW * G.k, ah = G.maxH * G.k, f = x.scale || 0.72;
    if (x.type === 'text') {
      var fo = FONTS[x.font] || FONTS[0], ls = lines(x); if (!ls.length) ls = [fo.he ? 'הטקסט שלכם' : 'Your text'];
      var two = ls.length > 1, gapK = 0.32, fs = Math.min(two ? ah / (2 + gapK) : ah, G.letter * G.k) / 0.72;
      var wmax = Math.max.apply(null, ls.map(function (l) { return tw(l, fo, fs); }));
      if (wmax > aw) { fs *= aw / wmax; wmax = aw; }
      var sag = two ? 0 : Math.abs(x.arc || 0) / 100 * wmax * 0.32, lh = fs * 0.72, th = two ? lh * (2 + gapK) : lh + sag;
      if (th > ah) { var k = ah / th; fs *= k; wmax *= k; sag *= k; lh *= k; th = ah; }
      if (f > 1) f = Math.max(1, Math.min(f, aw / wmax, ah / th)); // grown past 2.4 cm (3.12): never past the area, whatever is typed
      return { w: wmax * f, h: th * f, fs: fs * f, fo: fo, ls: ls, sag: sag * f, lh: lh * f, gap: lh * gapK * f };
    }
    var dw, dh, g = null;
    if (x.type === 'gallery') { g = GAL.find(function (q) { return q.id === x.id; }); if (!g) return null; dw = g.vb[2]; dh = g.vb[3]; }
    else { var ar = logoAr(x); dw = ar; dh = 1; }
    var cap = hasCap(x), avH = cap ? ah * 0.66 : ah, w = aw, h = w * dh / dw; if (h > avH) { h = avH; w = h * dw / dh; }
    var out = { w: w, h: h, g: g, dW: w, dH: h };
    if (cap) { // the caption: letters about a quarter of the area's height, never wider than the area
      var cfo = FONTS[x.cap.font != null ? x.cap.font : capFont(x.cap.text)], cfs = ah * 0.22 / 0.72, ctw = tw(x.cap.text.trim(), cfo, cfs);
      if (ctw > aw) { cfs *= aw / ctw; ctw = aw; }
      var cgap = ah * 0.06, clh = cfs * 0.72;
      out = { w: Math.max(w, ctw), h: h + cgap + clh, g: g, dW: w, dH: h, cfo: cfo, cfs: cfs, clh: clh, cgap: cgap, ctw: ctw };
    }
    ['w', 'h', 'dW', 'dH', 'cfs', 'clh', 'cgap', 'ctw'].forEach(function (k2) { if (out[k2] != null) out[k2] *= f; });
    return out;
  }
  // the smallest letter in the design, in cm (null when there are no letters)
  function letterCm(x, G) {
    var sz = sizeOf(x, G); if (!sz) return null;
    if (x.type === 'text') return sz.lh / G.k;
    return hasCap(x) ? sz.clh / G.k : null;
  }
  function turned(x, sz) { var a = (x.rot || 0) * Math.PI / 180, c = Math.abs(Math.cos(a)), s = Math.abs(Math.sin(a)); return { w: sz.w * c + sz.h * s, h: sz.w * s + sz.h * c }; }
  function room(x, G) { var sz = sizeOf(x, G); if (!sz) return { x: 0, y: 0 }; var b = turned(x, sz); return { x: Math.max(0, (G.maxW * G.k - b.w) / 2 / G.k), y: Math.max(0, (G.maxH * G.k - b.h) / 2 / G.k) }; }
  function rotTo(x, deg) { deg = ((deg + 540) % 360) - 180; if (Math.abs(deg) < 4) deg = 0; x.rot = Math.round(deg); }
  var POS = [['c', 'באמצע', 0, 0], ['u', 'למעלה', 0, -1], ['d', 'למטה', 0, 1], ['r', 'ימינה', 1, 0], ['l', 'שמאלה', -1, 0]];
  function placeAt(x, G, p) { var r = room(x, G); x.dx = p[2] * r.x; x.dy = p[3] * r.y; x.pos = p[0]; }
  function fitInside(x, G) { var r = room(x, G); x.dx = Math.max(-r.x, Math.min(r.x, x.dx || 0)); x.dy = Math.max(-r.y, Math.min(r.y, x.dy || 0)); }
  function decoSVG(x, G) {
    var d = decoInner(x, G); if (!d || !x.rot) return d;
    return '<g transform="rotate(' + x.rot + ' ' + (G.cx + (x.dx || 0) * G.k) + ' ' + (G.cy + (x.dy || 0) * G.k) + ')">' + d + '</g>';
  }
  var SH = 'filter:drop-shadow(0 1.2px 1.2px rgba(0,0,0,.4))';
  function textEl(txt, fo, fs, px, py, col, extra) {
    return '<text x="' + px + '" y="' + py + '" text-anchor="middle" dominant-baseline="central" direction="' + (hasHeb(txt) ? 'rtl' : 'ltr') + '" font-family="' + esc(fo.css) + '" font-weight="' + fo.w + '" font-size="' + fs.toFixed(1) + '" fill="' + col + '"' + (extra || '') + '>' + esc(txt) + '</text>';
  }
  function decoInner(x, G) {
    if (!x || !x.type) return '';
    var sz = sizeOf(x, G); if (!sz) return '';
    var col = thr(x.thread).hex, cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k, top = cy - sz.h / 2;
    if (x.type !== 'text') {
      var dcy = top + sz.dH / 2, out;
      if (x.type === 'gallery') out = '<g style="color:' + (sz.g.m ? col : 'inherit') + '">' + sz.g.s.replace('<svg', '<svg x="' + (cx - sz.dW / 2) + '" y="' + (dcy - sz.dH / 2) + '" width="' + sz.dW + '" height="' + sz.dH + '"') + '</g>';
      else out = logoSrc(x) ? '<image href="' + logoSrc(x) + '" x="' + (cx - sz.dW / 2) + '" y="' + (dcy - sz.dH / 2) + '" width="' + sz.dW + '" height="' + sz.dH + '"/>' : '';
      if (hasCap(x)) out += textEl(x.cap.text.trim(), sz.cfo, sz.cfs, cx, top + sz.dH + sz.cgap + sz.clh / 2, col);
      return '<g class="deco" style="' + SH + '">' + out + '</g>';
    }
    var dim = lines(x).length ? '' : ' opacity=".45"';
    if (sz.ls.length === 2) { // two lines, one under the other
      return '<g class="deco" style="' + SH + '"' + dim + '>' + textEl(sz.ls[0], sz.fo, sz.fs, cx, top + sz.lh / 2, col) + textEl(sz.ls[1], sz.fo, sz.fs, cx, top + sz.lh * 1.5 + sz.gap, col) + '</g>';
    }
    if (x.arc && sz.sag > 0.5) {
      /* the letters on an arc, placed one by one (Hebrew on an SVG textPath came out reversed on some phones).
         Visual order is worked out here: Hebrew runs right to left, digit/Latin runs keep their own order. */
      var up = x.arc > 0, s = sz.sag, w = sz.w, R = (w * w / 4 + s * s) / (2 * s);
      var toks = sz.ls[0].match(/[0-9A-Za-z]+|[\s\S]/g) || [], vis = (hasHeb(sz.ls[0]) ? toks.reverse() : toks).join('');
      var chars = Array.from(vis), ws = chars.map(function (c) { return tw(c, sz.fo, sz.fs); }), sum = ws.reduce(function (a, b) { return a + b; }, 0) || 1, k = w / sum;
      var ccy = up ? cy - s / 2 + R : cy + s / 2 - R, pos = -w / 2, o = '';
      chars.forEach(function (c, i) {
        var cw = ws[i] * k, d = pos + cw / 2, th = d / R; pos += cw;
        if (!c.trim()) return;
        var px = cx + R * Math.sin(th), py = up ? ccy - R * Math.cos(th) : ccy + R * Math.cos(th), deg = (up ? th : -th) * 180 / Math.PI;
        o += '<text x="' + px.toFixed(1) + '" y="' + py.toFixed(1) + '" text-anchor="middle" dominant-baseline="central" transform="rotate(' + deg.toFixed(2) + ' ' + px.toFixed(1) + ' ' + py.toFixed(1) + ')">' + esc(c) + '</text>';
      });
      return '<g class="deco" font-family="' + esc(sz.fo.css) + '" font-weight="' + sz.fo.w + '" font-size="' + sz.fs.toFixed(1) + '" fill="' + col + '" style="' + SH + '"' + dim + '>' + o + '</g>';
    }
    return '<g class="deco" style="' + SH + '"' + dim + '>' + textEl(sz.ls[0], sz.fo, sz.fs, cx, cy, col) + '</g>';
  }
  function capSVG(v, side, x, cls) {
    var G = geo(v, side);
    return '<svg viewBox="' + G.vb.join(' ') + '" aria-hidden="true"><image href="' + imgOf(v, side) + '" width="' + IMG + '" height="' + IMG + '"/>' + (x ? decoSVG(x, G).replace('class="deco"', 'class="deco ' + (cls || '') + '"') : '') + '</svg>';
  }
  function placing() { return STEPS[stepI] === 'place' && !!it(); }
  // the design can be moved, resized and turned on the cap from the moment it is there
  function editable() { var st = STEPS[stepI], x = it(); if (viewSide && viewSide !== S.side) return false; return['design', 'cap', 'thread', 'place'].indexOf(st) >= 0 && !!x && (x.type === 'gallery' ? !!x.id : x.type === 'logo' ? !!x.logoId : true); }
  /* the cap stays clean: only while the design is touched (or on the size-and-position screen) a thin frame with one small
     corner circle shows (drag it: size and angle together); the embroidery area shows only while moving */
  var sel = false, selT = 0;
  function showSel() { clearTimeout(selT); sel = true; }
  function hideSelLater() { clearTimeout(selT); selT = setTimeout(function () { sel = false; if (!drag && !pinch) drawPreview(false); }, 2200); }
  function smallWarn(x, G) { if (isShirt()) return 0; var lc = x && letterCm(x, G); return lc != null && lc < MIN_LETTER - 0.01 ? lc : 0; }
  // all four photos of the chosen cap are loaded ahead (3.12, the owner: "I wanted to design the side too and the cap had no
  // picture there"): each side used to load only when turned to, and on a slow phone the cap stayed empty for a moment
  var preloaded = {};
  function preloadSides(v) { if (!v || preloaded[v.id]) return; preloaded[v.id] = SIDES.map(function (s) { var im = new Image(); im.decoding = 'async'; im.src = imgOf(v, s); return im; }); }
  // photo px per screen px: the cap fills the stage now, so the photo is fitted inside it (the smaller of width and height)
  function unitPx(G) {
    var p = $('preview'), r = p.querySelector('svg'), b = r ? r.getBoundingClientRect() : { width: p.clientWidth, height: p.clientHeight };
    var k = Math.min((b.width || 300) / G.vb[2], (b.height || 300) / G.vb[3]); return k > 0 ? 1 / k : 1;
  }
  function drawPreview(pop) {
    var vs = viewSide || S.side, look = vs !== S.side; // looking at another place of the cap (3.12): its design, nothing to edit
    preloadSides(cur());
    var v = cur(), x = S.items[vs], G = geo(v, vs), sz = x && x.type && filled(x) && sizeOf(x, G), svg = capSVG(v, vs, x, pop ? 'pop' : ''), vbw = G.vb[2];
    if (editable() && sz && (sel || placing())) {
      var u = unitPx(G);
      var aw = G.maxW * G.k, ah = G.maxH * G.k, cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k, pad = 4 * u;
      var ink = light(v.hex) ? 'rgba(0,0,0,.35)' : 'rgba(255,255,255,.55)', line = light(v.hex) ? 'rgba(17,17,17,.7)' : 'rgba(255,255,255,.9)';
      var hx = cx + sz.w / 2 + pad, hy = cy + sz.h / 2 + pad, moving = !!(drag || pinch);
      var cut = svg.lastIndexOf('</svg>'); // before the cap's own closing tag (a book design is an svg of its own)
      svg = svg.slice(0, cut) +
        (moving || placing() ? '<rect x="' + (G.cx - aw / 2) + '" y="' + (G.cy - ah / 2) + '" width="' + aw + '" height="' + ah + '" fill="none" stroke="' + ink + '" stroke-width="' + u + '" stroke-dasharray="' + 4 * u + ' ' + 4 * u + '" rx="' + 6 * u + '"/>' : '') +
        '<g transform="rotate(' + (x.rot || 0) + ' ' + cx + ' ' + cy + ')">' +
        '<rect x="' + (cx - sz.w / 2 - pad) + '" y="' + (cy - sz.h / 2 - pad) + '" width="' + (sz.w + 2 * pad) + '" height="' + (sz.h + 2 * pad) + '" fill="none" stroke="' + line + '" stroke-width="' + u + '" rx="' + 4 * u + '"/>' +
        '<g class="handle"><circle cx="' + hx + '" cy="' + hy + '" r="' + 18 * u + '" fill="rgba(0,0,0,0)"/>' +
        '<circle cx="' + hx + '" cy="' + hy + '" r="' + 9 * u + '" fill="#AE8E42" style="filter:drop-shadow(0 1px 3px rgba(0,0,0,.3))"/>' + // gold, as in the mockup
        '<path d="M' + (hx - 3 * u) + ',' + (hy - 3 * u) + ' L' + (hx + 3 * u) + ',' + (hy + 3 * u) + ' M' + (hx - 3 * u) + ',' + (hy - 0.6 * u) + ' V' + (hy - 3 * u) + ' H' + (hx - 0.6 * u) + ' M' + (hx + 3 * u) + ',' + (hy + 0.6 * u) + ' V' + (hy + 3 * u) + ' H' + (hx + 0.6 * u) + '" stroke="#fff" stroke-width="' + 1.3 * u + '" fill="none" stroke-linecap="round" stroke-linejoin="round"/></g>' + // a resize arrow (3.12: the circle only resizes)
        // ✕ on the other corner deletes this design (3.12, the mockup's handles)
        '<g class="hdel"><circle cx="' + hx + '" cy="' + (cy - sz.h / 2 - pad) + '" r="' + 18 * u + '" fill="rgba(0,0,0,0)"/><circle cx="' + hx + '" cy="' + (cy - sz.h / 2 - pad) + '" r="' + 9 * u + '" fill="#171717" style="filter:drop-shadow(0 1px 3px rgba(0,0,0,.3))"/>' +
        '<path d="M' + (hx - 3 * u) + ',' + (cy - sz.h / 2 - pad - 3 * u) + ' l' + 6 * u + ',' + 6 * u + ' m0,' + (-6 * u) + ' l' + (-6 * u) + ',' + 6 * u + '" stroke="#fff" stroke-width="' + 1.3 * u + '" stroke-linecap="round"/></g>' +
        '</g></svg>';
    }
    // an empty place after "סיום": the area dashed in gold with a +, a tap embroiders there (the mockup's fourth screen)
    if (STEPS[stepI] === 'view' && !sz) {
      var u2 = unitPx(G), aw2 = G.maxW * G.k, ah2 = G.maxH * G.k, c2 = svg.lastIndexOf('</svg>');
      svg = svg.slice(0, c2) + '<g class="addhere"><rect x="' + (G.cx - aw2 / 2) + '" y="' + (G.cy - ah2 / 2) + '" width="' + aw2 + '" height="' + ah2 + '" fill="rgba(255,255,255,.55)" stroke="#AE8E42" stroke-width="' + 1.5 * u2 + '" stroke-dasharray="' + 5 * u2 + ' ' + 4 * u2 + '"/>' +
        '<path d="M' + (G.cx - 11 * u2) + ',' + G.cy + ' H' + (G.cx + 11 * u2) + ' M' + G.cx + ',' + (G.cy - 11 * u2) + ' V' + (G.cy + 11 * u2) + '" stroke="#171717" stroke-width="' + 1.4 * u2 + '"/>' +
        '<text x="' + G.cx + '" y="' + (G.cy + ah2 / 2 + 15 * u2) + '" text-anchor="middle" dominant-baseline="central" font-family="Heebo,sans-serif" font-weight="500" font-size="' + 12.5 * u2 + '" fill="' + (light(v.hex) ? '#171717' : '#fff') + '">' + P('לרקום כאן', 'להדפיס כאן') + '</text></g></svg>';
    }
    var tagT = LABEL[vs] + (sz ? ' · ' + (sz.w / G.k).toFixed(1) + ' × ' + (sz.h / G.k).toFixed(1) + ' ס״מ' : P(' · אזור רקמה עד ', ' · אזור הדפס עד ') + G.maxW + ' × ' + G.maxH + ' ס״מ'), warnTag = false;
    if (editable() && sz && !S.touched) tagT = touch ? 'נוגעים בעיצוב כדי להזיז · מהעיגול בפינה מגדילים ומקטינים' : 'מעבירים את העכבר על העיצוב · גלגלת או העיגול בפינה משנים גודל';
    var sw = x && filled(x) && smallWarn(x, G);
    if (sw) { tagT = 'האותיות קטנות מדי לרקמה (' + sw.toFixed(1) + ' ס״מ, צריך לפחות ' + MIN_LETTER + ')'; warnTag = true; }
    if (edge && (drag || pinch)) tagT = P('זה הגבול של אזור הרקמה · כדי להזיז עוד, מקטינים את העיצוב', 'זה הגבול של אזור ההדפס · כדי להזיז עוד, מקטינים את העיצוב');
    // another place of the cap: a button to design it (3.12, the owner: "someone who turns to a side and wants to design it, let them")
    if (look) { tagT = sz ? P('✎ לשנות את הרקמה ', '✎ לשנות את ההדפס ') + ON[vs] : P('+ לרקום ', '+ להדפיס ') + ON[vs]; warnTag = false; }
    // the four places of the cap, always (3.12, the owner: "browse between all four sides"): arrows, a swipe, and four dots
    // (a filled dot = the place shown; a ring = a place with a design)
    var nav = '<button class="vnav vprev" data-vstep="-1" aria-label="הצד הקודם"><svg viewBox="0 0 24 24" width="20" height="20"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
      '<button class="vnav vnext" data-vstep="1" aria-label="הצד הבא"><svg viewBox="0 0 24 24" width="20" height="20"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
      '<span class="vdots" aria-hidden="true">' + SIDES.map(function (s) { return '<i class="' + (s === vs ? 'on' : '') + (filled(S.items[s]) ? ' has' : '') + '"></i>'; }).join('') + '</span>';
    $('preview').innerHTML = svg + nav + '<span class="ptag' + (warnTag ? ' warn' : '') + (look ? ' back' : '') + '"' + (look ? ' data-vback="1" role="button"' : '') + '>' + tagT + '</span>';
    $('preview').classList.toggle('placing', placing());
    var rs = $('rot'); if (rs && x) { rs.value = x.rot || 0; $('rotv').textContent = (x.rot || 0) + '°'; }
    if (look) return; // the slider and the letters box belong to the place being designed
    var sl = $('scale'); if (sl && x) { sl.value = Math.round((x.scale || 0.72) * 100); $('scalev').textContent = sz ? (sz.w / G.k).toFixed(1) + ' ס״מ' : ''; }
    var sb = $('smallbox'); if (sb) sb.innerHTML = smallBox(x, G);
    var sv = $('szv'); if (sv && sz) sv.textContent = (sz.w / G.k).toFixed(1);
  }
  // the "letters too small" note in the panel, with a button that makes them just big enough (or says to shorten the text)
  function smallBox(x, G) {
    var lc = x && filled(x) && smallWarn(x, G); if (!lc) return '';
    var need = (x.scale || 0.72) * MIN_LETTER / lc;
    return '<div class="warnbox"><span>האותיות יוצאות ' + lc.toFixed(1) + ' ס״מ, ופחות מ-' + MIN_LETTER + ' ס״מ הן לא נקראות ברקמה.</span>' +
      (need <= 1.001 ? '<button type="button" id="fixsmall">להגדיל למינימום</button>' : '<span>' + (x.type === 'text' ? 'הטקסט ארוך מדי למקום הזה. מקצרים אותו, או עוברים לשורה אחת.' : 'הטקסט מתחת לעיצוב ארוך מדי. מקצרים אותו.') + '</span>') + '</div>';
  }

  // what happens after the order, and when it is ready: in the order sheet and in the cart (UX review 6.12). The time comes from the
  // plugin's settings ("זמן אספקה"); here, what the owner said on 1.12.2026
  var DELIVERY = (CFG && CFG.delivery) || 'מוכן תוך 2 ימי עסקים מההזמנה · משלוח עד 4 ימי עסקים';
  // more than the tool takes: a link to the B2B page (UX review 6.12: it was plain text). The page comes from the plugin
  function b2bHTML() {
    var u = CFG && CFG.b2b, n = ((CFG && CFG.maxQty) || 23) + 1;
    return '<p class="hint">' + n + ' ומעלה? ' + (u ? '<a class="b2b" href="' + esc(u) + '" target="_top">יש מחירון לעסקים ←</a>' : 'יש מחירון לעסקים') + '</p>';
  }
  // the shirt's size chart, as the owner writes it in the settings (one line a size: "S: רוחב 50, אורך 70"); none, no link
  function sizeChart() {
    var rows = (CFG && CFG.shirtSizes) || [];
    if (!rows.length) return '';
    return '<details class="szc"><summary>טבלת מידות</summary><table><tbody>' + rows.map(function (r) { return '<tr><th>' + esc(r[0]) + '</th><td>' + esc(r[1]) + '</td></tr>'; }).join('') + '</tbody></table></details>';
  }
  function promiseHTML() {
    return '<div class="promise"><span><i>✓</i>' + P('אם משהו בעיצוב לא יסתדר ברקמה, נחזור אליכם ב-WhatsApp לפני שרוקמים', 'אם משהו בעיצוב לא יסתדר בהדפסה, נחזור אליכם ב-WhatsApp לפני שמדפיסים') + '</span><span><i>✓</i>' + esc(DELIVERY) + '</span></div>';
  }

  /* ---------- price (as in the plugin) ---------- */
  function perCap() {
    var v = cur(), l = done(); if (!l.length) return v.price || PRICE[v.shape];
    if (isShirt(v)) return shirtBase(v) + printAt(S.qty) + SHIRT_EXTRA * (l.length - 1); // the shirt: the print by quantity, a second side +SHIRT_EXTRA (the owner, 15.12.2026)
    if (S.qty === 1) return (v.price || PRICE[v.shape]) + oneCost(l.map(function (s) { return S.items[s].type; }));
    return (v.price || PRICE[v.shape]) + qtyAdd(l.map(function (s) { return S.items[s].type; })) + EXTRA * (l.length - 1);
  }
  // one cap: the dearest design at its type price; every other side +EXTRA, but another logo costs the logo price (the owner, 15.12.2026)
  function leadOf(types) { var b = 0; types.forEach(function (t, j) { if (ADD[t] > ADD[types[b]]) b = j; }); return b; }
  function sideCost(types, j) { return j === leadOf(types) ? ADD[types[j]] : types[j] === 'logo' ? ADD.logo : EXTRA; }
  // more caps: the dearest type at its quantity price, one side included
  function qtyAdd(types) { return Math.max.apply(null, types.map(function (t) { return tierAdd(S.qty, t); })); }
  function oneCost(types) { return types.reduce(function (a, t, j) { return a + sideCost(types, j); }, 0); }

  // the price per cap (or shirt) by quantity, the chosen row black with arrows (as in hatstore, 3.12; shirts too since 15.12)
  function qtabHTML() {
    var one = P('כובע אחד', 'חולצה אחת'), many = P(' כובעים', ' חולצות'), per = P(' לכובע', ' לחולצה');
    return '<table class="qtab"><tbody>' + [[1, 1, one]].concat(TIERS.map(function (t) { return [t[0], t[1], (t[0] === t[1] ? t[0] : t[0] + '–' + t[1]) + many]; })).map(function (t) {
      var save = S.qty, p, on = S.qty >= t[0] && S.qty <= t[1]; S.qty = t[0]; p = perCap(); S.qty = save;
      return '<tr class="' + (on ? 'on' : '') + '" data-qset="' + t[0] + '"><td class="a">' + (on ? '←' : '') + '</td><td>' + t[2] + '</td><td>₪' + p + per + '</td><td class="a">' + (on ? '→' : '') + '</td></tr>';
    }).join('') + '</tbody></table>';
  }
  // what one more design of this type adds to the price now (a second side costs EXTRA, a dearer type lifts the first)
  // the tile's price, in the phone's sheet and the computer's panel alike (UX review 6.12: the phone showed none)
  function incFor(t) {
    var l = done(); if (S.qty > 1) { var tq = l.map(function (s) { return S.items[s].type; }); return l.length ? qtyAdd(tq.concat(t)) - qtyAdd(tq) + EXTRA : tierAdd(S.qty, t); }
    var ts = l.map(function (s) { return S.items[s].type; });
    return oneCost(ts.concat(t)) - oneCost(ts);
  }

  /* ---------- saving (4): the design is kept in this browser, so coming back continues where it stopped ---------- */
  var KEY = 'kls-kiosk-v1', LKEY = 'kls-kiosk-logos-v1';
  function persist() {
    if (addedSnap && addedSnap === snapState()) return; // already in the cart: the next visit starts fresh
    try { localStorage.setItem(KEY, JSON.stringify({ S: S, stepI: stepI, stack: stack, t: Date.now() })); } catch (e) {}
  }
  // the logos the design still uses (now or in the undo history) are kept; the rest go (3.12 test: a second upload used to wipe the first)
  function usedLogos() { var u = {}, scan = function (items) { Object.keys(items || {}).forEach(function (s) { var x = items[s]; if (x && x.logoId) u[x.logoId] = 1; }); }; scan(S.items); hist.forEach(function (h) { try { scan(JSON.parse(h).items); } catch (e) {} }); return u; }
  function persistLogos() { var u = usedLogos(); Object.keys(LOGOS).forEach(function (k) { if (!u[k]) delete LOGOS[k]; }); try { localStorage.setItem(LKEY, JSON.stringify(LOGOS)); } catch (e) {} } // full storage: the last saved copy stays
  function restore() {
    try {
      var d = JSON.parse(localStorage.getItem(KEY) || 'null'); if (!d || !d.S || Date.now() - (d.t || 0) > 30 * 864e5) return false;
      LOGOS = JSON.parse(localStorage.getItem(LKEY) || '{}') || {};
      if (!VAR.some(function (v) { return v.id === d.S.variant; })) return false;
      S = d.S;
      // the owner, 30.12: a new cap opened at the price of 3, the quantity of the design before it (it looked like the cart's total). Only a reload or "back" keeps the quantity
      var nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0] || {}).type;
      if ((nav !== 'reload' && nav !== 'back_forward') || /[?&](make|v|book|start)=/.test(location.search)) S.qty = 1;
      stepI = Math.max(0, Math.min(STEPS.length - 1, d.stepI || 0)); stack = d.stack || [];
      // turning is back (7.12, the owner: "in the place button you do need to give the option to turn")
      SIDES.forEach(function (s) { var x = S.items[s]; if (x && x.type === 'logo' && x.logoId && !LOGOS[x.logoId]) delete S.items[s]; });
      return true;
    } catch (e) { return false; }
  }
  function startOver() { try { localStorage.removeItem(KEY); localStorage.removeItem(LKEY); } catch (e) {} location.reload(); }

  /* ---------- undo (8): a light history of the designs and the cap ---------- */
  var hist = [];
  function snapState() { var it2 = {}; Object.keys(S.items).forEach(function (s) { if (filled(S.items[s])) it2[s] = S.items[s]; }); return JSON.stringify({ items: it2, variant: S.variant, shape: S.shape }); } // only what shows: undo never steps through an empty choice
  function commit() { var s = snapState(); if (s !== hist[hist.length - 1]) { hist.push(s); if (hist.length > 40) hist.shift(); } $('undo').disabled = hist.length < 2; persist(); renderThumbs(); }
  function undo() {
    if (hist.length < 2) return; hist.pop(); var d = JSON.parse(hist[hist.length - 1]);
    S.items = d.items; S.variant = d.variant; S.shape = d.shape;
    syncSides(); // the product undone to may have other sides (3.12 test: undo from a cap to a shirt crashed)
    if (!it() && ['design', 'cap', 'thread', 'place'].indexOf(STEPS[stepI]) >= 0) stepI = STEPS.indexOf('view');
    render(true); toast('בוטל');
  }

  /* ---------- the screens: one question each ---------- */
  // 3.12 (the hatstore mockup): "view" is the cap alone with the fixed actions; "sum" is the order with the quantity
  var STEPS = ['type', 'design', 'cap', 'thread', 'place', 'view', 'sum'], stepI = 5, stack = [];
  var STEP_NAME = { type: 'הרקמה', design: 'הרקמה', cap: 'הכובע', thread: 'צבע החוט', place: 'גודל ומיקום', view: 'העיצוב', sum: 'סיכום' };
  function needThread() { var x = it(); if (!x) return false; if (x.type === 'logo') return hasCap(x); if (x.type === 'gallery') { var g = GAL.find(function (q) { return q.id === x.id; }); return !!(g && g.m) || hasCap(x); } return true; }
  function show(name, noPush) {
    if (!noPush && STEPS[stepI] !== name) stack.push({ step: STEPS[stepI], side: S.side });
    stepI = STEPS.indexOf(name); render(true);
    $('tiles').scrollTop = 0;
  }
  function nextAfter(name) {
    if (name === 'type') return 'design';
    return 'view'; // the rest is tabs in the sheet, and "סיום" closes it (the hatstore mockup)
  }
  var ICON = {
    gallery: '<svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>',
    text: '<svg viewBox="0 0 24 24"><path d="M5 6h14M12 6v13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    logo: '<svg viewBox="0 0 24 24"><path d="M12 16V5m0 0l-4 4m4-4l4 4M5 19h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
  };
  var CHEV = '<svg class="chev" viewBox="0 0 24 24" width="20" height="20"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  /* the cap types as line drawings from the side (3.12, the owner: "the photos look like the colours, the difference is still not clear"): low and soft against tall and structured, a gold mark for the height */
  var SHAPE_ICON = {
    dad: '<svg viewBox="0 4 104 64" width="120" height="70"><path d="M4 58 H102" stroke="#DDD3BD" stroke-width="1"/><path d="M98 56 C98 40 84 30 64 30 C46 30 36 38 33 52 L33 56 Z" fill="#fff" stroke="#171717" stroke-width="2.4" stroke-linejoin="round"/><path d="M64 30 C58 38 56 47 57 56" fill="none" stroke="#171717" stroke-width="1.4"/><path d="M34 54 C24 55 14 58 8 64 C18 62 28 60 38 58" fill="#fff" stroke="#171717" stroke-width="2.4" stroke-linejoin="round"/><circle cx="66" cy="29.5" r="2" fill="#171717"/></svg>',
    baseball: '<svg viewBox="0 4 104 64" width="120" height="70"><path d="M4 58 H102" stroke="#DDD3BD" stroke-width="1"/><path d="M98 56 C98 30 86 12 62 12 C48 12 40 18 38 26 L36 56 Z" fill="#fff" stroke="#171717" stroke-width="2.4" stroke-linejoin="round"/><path d="M62 12 C56 24 54 40 55 56" fill="none" stroke="#171717" stroke-width="1.4"/><path d="M37 54 L6 57 L8 61 L40 58" fill="#fff" stroke="#171717" stroke-width="2.4" stroke-linejoin="round"/><circle cx="64" cy="11.5" r="2" fill="#171717"/></svg>'
  };
  var n = 0;
  function tile(attrs, on, inner) { return '<button class="tile' + (on ? ' on' : '') + '" style="--i:' + (n++) + '" ' + attrs + '>' + inner + '</button>'; }
  function row(attrs, on, ico, title, sub, price) { return '<button class="row' + (on ? ' on' : '') + '" style="--i:' + (n++) + '" ' + attrs + '>' + ico + '<span class="tx"><b>' + title + '</b><small>' + sub + '</small></span><span class="pr">' + price + '</span>' + CHEV + '</button>'; }
  function fontTiles(x) {
    var all = lines(x).join(' '), fl = fontsFor(all), sample = (x.text || '').trim() || 'כתרליון';
    return fl.map(function (f) { var i = FONTS.indexOf(f); return tile('data-font="' + i + '"', x.font === i, '<span class="fontsample" style="font-family:' + esc(f.css) + ';font-weight:' + f.w + '">' + esc(f.he || hasLat(sample) ? (sample.length > 8 ? sample.slice(0, 7).trim() + '…' : sample) : 'Abc') + '</span><small>' + esc(f.name) + '</small>'); }).join('');
  }
  /* (7) quick start: ready-made caps. The choice of designs and colours is a placeholder until the owner picks the best sellers */
  /* "caps designed here" (1.12, the owner: "show caps people designed, ready made from what they designed"): a tap loads the
     same design onto the cap. In the prototype these are EXAMPLES put together from the book; in the real tool they come from
     real orders the owner picks, with the customer's consent. */
  /* the book's tiles show each design as an image (3.12, the owner: "the first tap is still delayed"): 67 inline drawings
     (~800KB) kept the phone busy right after the book opened, so the first tap waited. An image is decoded off the main
     thread and only when it scrolls into view. Made once per design, in the ink colour; the cap itself keeps the drawing. */
  function galImg(g) {
    if (!g.img) {
      var s = g.s.replace(/currentColor/g, '#171717');
      if (s.indexOf('xmlns=') < 0) s = s.replace('<svg', '<svg xmlns="http://www.w3.org/2000/svg"');
      g.img = URL.createObjectURL(new Blob([s], { type: 'image/svg+xml' }));
    }
    return g.img;
  }
  function capNamed(name) { return VAR.find(function (q) { return q.shape === 'dad' && q.name.indexOf(name) === 0; }) || VAR[0]; }
  /* 3.12 (the owner: "take from Zakeke real designs people made, there is consent"; "yes, the 10"): caps customers ordered
     through Zakeke, rebuilt from our book or as text in our nearest font (orders 25531, 25310, 23656, 23619, 23606, 23605, 23579,
     23569, 23555, 23619). No private names and no other brands' logos. The crown of order 23527 is not in our book, so the
     second cap of order 23619 ("HUBBY") took its place. Fonts: "51" Times, WIFEY / HUBBY / Keep it simple Arial, "A" Block,
     the Hebrew lines Ariel (the English handwriting of "Keep it simple" has no match among our embroidery fonts). */
  /* 31.12: the last caps ordered in our own tool come first, as ordered
     (w = the width in cm, dx/dy = the place). General lines only: no names, no pictures customers uploaded. */
  var REAL = [
    [22564, { type: 'text', text: 'תן בי את השלווה', font: 10, thread: '2149', w: 10.1 }],
    [22602, { type: 'text', text: 'IM NOT 40', text2: 'IM THIRTY-TEN', font: 11, thread: '2135', w: 12.7 }, 'IM NOT 40'],
    [22600, { type: 'gallery', id: '88473', thread: '2149', w: 5.1 }, 'גל'],
    [22604, { type: 'text', text: 'I did the math.', text2: 'She\'s right.', font: 29, thread: '2150', w: 10.1 }, 'I did the math'],
    [22605, { type: 'text', text: 'Asirut toda', font: 31, thread: '2149', w: 10.1 }],
    [23336, { type: 'text', text: 'בס"ד', font: 9, thread: '2149', w: 5.6, dx: 4.2, dy: -2.1, pos: 'free' }],
    [22605, { type: 'text', text: 'מדריך ירי', font: 1, thread: '2182', w: 9.8 }],
    [22603, { type: 'gallery', id: '88462', thread: '2149', w: 9.9 }, 'It\'s all in your head'], // 25835, through Zakeke
    [22565, { type: 'text', text: '51', font: 13, thread: '2149', scale: 0.8 }],
    [22605, { type: 'gallery', id: '88424', thread: '2149', scale: 0.34 }, 'ציפור'],
    [22606, { type: 'gallery', id: '88454', thread: '2149', scale: 0.3 }, 'מגן דוד'],
    [22604, { type: 'text', text: 'WIFEY', font: 12, thread: '2149', scale: 0.5 }],
    [22604, { type: 'text', text: 'להתרגש', text2: 'ממה שיש', font: 0, thread: '2242', scale: 0.55 }],
    [22565, { type: 'gallery', id: '88455', thread: '2150', scale: 0.55 }, 'מנורה'],
    [22594, { type: 'text', text: 'Keep it simple', font: 12, thread: '2149', scale: 0.62 }],
    [22564, { type: 'gallery', id: '88479', thread: '2149', scale: 0.52 }, 'חמסה'],
    [22604, { type: 'text', text: 'A', font: 11, thread: '2149', scale: 0.95 }],
    [22603, { type: 'text', text: 'HUBBY', font: 12, thread: '2149', scale: 0.5 }]
  ];
  /* ideas from the book: every design once, on Dad Caps of many colours (the categories take turns, so the row is varied),
     with the thread that stands out most among the usual ones; multicoloured designs go on light caps. Shown as two images
     (the cap photo and the design in its thread colour), so 60+ caps stay light on a phone. */
  var IDEAS = null;
  function bookIdeas() {
    if (IDEAS) return IDEAS;
    var caps = VAR.filter(function (v) { return v.shape === 'dad'; }), lightCaps = caps.filter(function (v) { return light(v.hex); });
    var byCat = {}; GAL.forEach(function (g) { (byCat[g.c] = byCat[g.c] || []).push(g); });
    var order = [], more = true, k = 0;
    while (more) { more = false; CATS.forEach(function (c) { if (byCat[c] && byCat[c][k]) { order.push(byCat[c][k]); more = true; } }); k++; }
    var usual = ['2149', '2150', '2275', '2073', '2182', '2005', '2166'];
    IDEAS = order.map(function (g, i) {
      var pool = g.m ? caps : (lightCaps.length ? lightCaps : caps); if (!pool.length) return null;
      var v = pool[(i * 7) % pool.length];
      var thread = usual.map(function (c) { return thr(c); }).sort(function (a, b) { return contrast(b.hex, v.hex) - contrast(a.hex, v.hex); })[0].code;
      var o = newItem('gallery'); o.id = g.id; o.thread = thread; o.scale = galScale(g.id, geo(cur(), S.side));
      return { v: v, item: o, g: g, title: g.short };
    }).filter(Boolean);
    return IDEAS;
  }
  function galImgIn(g, hex) { // the design as an image in a thread colour (one blob per design and colour)
    var key = 'img' + hex; if (!g[key]) { var s = g.s.replace(/currentColor/g, hex); if (s.indexOf('xmlns=') < 0) s = s.replace('<svg', '<svg xmlns="http://www.w3.org/2000/svg"'); g[key] = URL.createObjectURL(new Blob([s], { type: 'image/svg+xml' })); }
    return g[key];
  }
  function ideaArt(p) { // the cap photo cropped like the preview, and the design on it, in % of the frame
    var G = geo(p.v, 'front'), vb = G.vb, sz = sizeOf(p.item, G); if (!sz) return '';
    var pc = function (a, b) { return (a / b * 100).toFixed(2) + '%'; };
    return '<img class="cap" alt="" decoding="async" loading="lazy" src="' + BASE + 'caps/' + p.v.id + '-front.jpg" style="width:' + pc(IMG, vb[2]) + ';left:' + pc(-vb[0], vb[2]) + ';top:' + pc(-vb[1], vb[3]) + '">' +
      '<img class="art" alt="" decoding="async" src="' + galImgIn(p.g, thr(p.item.thread).hex) + '" style="width:' + pc(sz.w, vb[2]) + ';height:' + pc(sz.h, vb[3]) + ';left:' + pc(G.cx - sz.w / 2 - vb[0], vb[2]) + ';top:' + pc(G.cy - sz.h / 2 - vb[1], vb[3]) + '">';
  }
  function quickPicks() {
    return REAL.map(function (r) {
      var v = VAR.find(function (q) { return q.id === r[0]; }); if (!v) return null; // a cap that is not on sale now is left out
      if (r[1].type === 'gallery' && !GAL.some(function (g) { return g.id === r[1].id; })) return null;
      var o = newItem(r[1].type); Object.keys(r[1]).forEach(function (k) { o[k] = r[1][k]; });
      if (o.w) { var G = geo(v, 'front'), z = (o.scale = 1, sizeOf(o, G)); o.scale = Math.max(0.05, o.w * G.k / z.w); delete o.w; } // an order's real width
      return { v: v, item: o, title: r[2] || '"' + [o.text, o.text2].filter(Boolean).join(' ') + '"' };
    }).filter(Boolean);
  }

  var lastScreen = '', shownAt = 0;
  var viewSide = null; // a place of the cap shown only to look at (3.12); null = the place being designed
  function turnView(d) { var i = SIDES.indexOf(S.side); goSide(SIDES[(i + d + SIDES.length) % SIDES.length]); }
  // the products and their colours: in "change product" (with every colour as a cap) and in the computer's panel (3.12)
  function productHTML(v, grid) {
    // the other product's photos show its front, with the design when it can go there (not a book design on a shirt)
    var other = isG(S.capTab) !== isShirt(v), gs = other && S.side !== 'back' ? 'front' : S.side, gx = S.items[gs];
    if (gx && isG(S.capTab) && gx.type === 'gallery') gx = null;
    if (gx && other) { gx = JSON.parse(JSON.stringify(gx)); gx.thread = nearestCol(isG(S.capTab) ? INKS : THREADS, thr(gx.thread).hex); }
    var capsOf = VAR.filter(function (q2) { return q2.shape === S.capTab; }), sh1 = v.shape === S.capTab ? v : (capsOf.find(function (q2) { return q2.name === v.name; }) || capsOf[0]);
    var h = '<div class="ptype">' + Object.keys(M.shapes).filter(function (k) { return !isG(k); }).map(function (k) {
        var pv = VAR.find(function (q2) { return q2.shape === k && q2.name === v.name; }) || VAR.find(function (q2) { return q2.shape === k; });
        return '<button type="button" class="' + (S.capTab === k ? 'on' : '') + '" data-captab="' + k + '" aria-pressed="' + (S.capTab === k) + '"><img alt="" src="' + BASE + 'caps/' + pv.id + '-front.jpg">' + esc(M.shapes[k].name) + '<small>₪' + PRICE[k] + '</small></button>';
      }).join('') + Object.keys(GARM).map(function (g) { // the shirt, the sweatshirt, the long sleeve (15.12)
        var pool = VAR.filter(function (q2) { return q2.shape === g; }); if (!pool.length) return '';
        var pv = (v.shape === g && v) || pool.find(function (q2) { return q2.name === v.name; }) || pool[0];
        return '<button type="button" class="' + (S.capTab === g ? 'on' : '') + '" data-captab="' + g + '" aria-pressed="' + (S.capTab === g) + '"><img alt="" src="' + esc(pv.img.front) + '">' + esc(GARM[g].name) + '<small>₪' + basePrice(pv) + '</small></button>';
      }).join('') + '</div>';
    h +=
      '<div class="cdots">' + capsOf.map(function (cv) { return '<button type="button" class="' + (cv.id === S.variant ? 'on' : '') + '" data-variant="' + cv.id + '" style="background:' + cv.hex + '" aria-label="' + esc(cv.name) + '"></button>'; }).join('') + '</div>' +
      (isG(S.capTab) ? '<div class="cnt"><span>' + capsOf.length + ' צבעים · S עד 3XL</span><span>עם הדפסה · ₪' + (basePrice(sh1) + SHIRT_PRINT) + '</span></div>' :
      '<div class="cnt"><span>' + capsOf.length + ' צבעים</span><span>העיצוב שלכם עובר איתכם</span></div>') +
      (grid ? '<div class="gcap">' + capsOf.map(function (cv) {
        return '<button type="button" data-variant="' + cv.id + '">' + (cv.id === S.variant ? '<span class="ok">✓</span>' : '') + '<span class="img">' + capSVG(cv, gs, gx) + '</span><b>' + esc(M.shapes[cv.shape].name) + '</b><small>' + esc(cv.name) + '</small></button>';
      }).join('') + '</div>' : '');
    return h;
  }
  function render(pop) {
    if (STEPS[stepI] !== lastScreen) viewSide = null; // a new screen shows the place being designed
    syncSides();
    $('ideasTop').hidden = isShirt(); // the ideas are caps: on a shirt a tap took the customer to a cap (UX review 6.12)
    // a screen of one design with no design on this side (after undo, a reload or a new product): back to the product itself
    if (['design', 'thread', 'place'].indexOf(STEPS[stepI]) >= 0 && !it()) { stepI = STEPS.indexOf('view'); stack = []; }
    var name = STEPS[stepI], v = cur(), x = it(), h = '', q = ['', ''], go = 'המשך', goOn = true, gold = false, G = geo(v, S.side);
    n = 0;
    if (name === 'type') {
      var others = done().filter(function (s) { return s !== S.side; }).length, firstOne = !done().length;
      // the mockup's first sheet: three tiles in a row (the ready caps moved to the "רעיונות" tool on the cap)
      q = firstOne ? [P('מה רוקמים?', 'מה מדפיסים?'), ''] : [P('מה רוקמים ', 'מה מדפיסים ') + ON[S.side] + '?', ''];
      h = '<div class="three' + (isShirt() ? ' tw2' : '') + '">' + KINDS().map(function (k) { return k === 'gallery' ? ['gallery', 'ספר הרקמות', GAL.length + ' עיצובים'] : k === 'text' ? ['text', 'טקסט', P('שם, תאריך, מילה', 'שם, מילה, משפט')] : ['logo', 'הלוגו שלכם', P('מעלים קובץ', 'מעלים קובץ · בצבע מלא')]; }).map(function (t) {
        return '<button type="button" class="' + (x && x.type === t[0] ? 'on' : '') + '" data-type="' + t[0] + '"><span class="ico">' + ICON[t[0]] + '</span><b>' + t[1] + '</b><small>' + t[2] + '</small>' + '</button>'; // 7.12 (the owner, after Hatstore): no price on the tiles, the price lives in one place, the bar, and in the cart
      }).join('') + '</div>';
      goOn = false; go = 'בוחרים אחת למעלה';
    }
    if (name === 'design' && x.type === 'gallery') {
      q = ['בחרו עיצוב', 'לוחצים על עיצוב ורואים אותו על הכובע'];
      var list = GAL.filter(function (g) { return S.cat === 'הכול' || g.c === S.cat; });
      h =
        '<div class="cats">' + ['הכול'].concat(CATS).map(function (c) { return '<button class="cat' + (c === S.cat ? ' on' : '') + '" data-cat="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '</div>' +
        '<div class="grid gbig gbook">' + list.map(function (g) { return tile('data-id="' + g.id + '"', x.id === g.id, '<span class="art"><img src="' + galImg(g) + '" alt="" decoding="async"></span><b>' + esc(g.short) + '</b>'); }).join('') + '</div>';
      goOn = !!x.id; go = x.id ? 'בחרתי' : 'בוחרים עיצוב';
    }
    if (name === 'design' && x.type === 'text') {
      // the mockup's text sheet, one tool at a time: the text with its font and size, the font list, the arc, a second line
      var two = !!(x.text2 || '').trim(), tab = S.tab || 'text', szT = sizeOf(x, G), cm = szT ? (szT.w / G.k).toFixed(1) : '';
      q = ['מה כותבים?', ''];
      if (tab === 'text') h = '<input class="field" id="txt" dir="auto" maxlength="' + TEXT_MAX + '" placeholder="כותבים כאן" value="' + esc(x.text || '') + '" autocomplete="off" enterkeyhint="done">' +
        '<div class="ctl"><button type="button" class="dd" id="fdd" aria-label="גופן: ' + esc(FONTS[x.font].name) + '"><span style="font-family:' + esc(FONTS[x.font].css) + ';font-weight:' + FONTS[x.font].w + '">' + esc(FONTS[x.font].name) + '</span><i>⌄</i></button>' +
        '<div class="stp" role="group" aria-label="רוחב בס״מ"><button type="button" data-sz="-1" aria-label="קטן יותר">−</button><output id="szv">' + cm + '</output><small class="u">ס״מ</small><button type="button" data-sz="1" aria-label="גדול יותר">+</button></div></div>';
      if (tab === 'font') h = '<div class="grid gbig" id="fontgrid">' + fontTiles(x) + '</div>';
      if (tab === 'arc') h = two ? '<p class="hint">קשת אפשר רק בטקסט של שורה אחת</p>' :
        '<div class="arcrow"><span><svg viewBox="0 0 32 24" width="26" height="20"><path d="M4,18 Q16,4 28,18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>קשת</span><output id="arcv">' + (x.arc || 0) + '</output></div>' +
        '<input type="range" class="arcr" id="arcamt" dir="ltr" min="-100" max="100" step="1" value="' + (x.arc || 0) + '" aria-label="קשת"><div class="arcl"><span>קשת למטה</span><span>ישר</span><span>קשת למעלה</span></div>';
      if (tab === 'two') h = '<input class="field" id="txt2" dir="auto" maxlength="' + TEXT_MAX + '" placeholder="שורה שנייה" value="' + esc(x.text2 || '') + '" autocomplete="off" enterkeyhint="done">' +
        (two ? '<button type="button" class="addline" id="del2">✕ להסיר את השורה השנייה</button>' : '<p class="hint">שורה מתחת לשורה הראשונה' + (x.arc ? '. בשתי שורות אין קשת' : '') + '</p>');
      h += '<div id="smallbox">' + smallBox(x, G) + '</div><p class="hint warn" id="mixwarn"' + (mixed(x) ? '' : ' hidden') + '>עברית או אנגלית, לא שתיהן יחד</p>';
      goOn = textOk(x); go = goOn ? 'בחרתי' : 'כותבים קודם';
    }
    if (name === 'design' && x.type === 'logo') {
      q = ['הלוגו שלכם', P('PNG או JPG. אנחנו מכינים אותו לרקמה', 'PNG או JPG, מדפיסים בצבע מלא')];
      var L = LOGOS[x.logoId];
      h = '<label class="upload' + (L ? ' has' : '') + '"><input type="file" id="file" accept="image/*,.svg,.pdf,.ai,application/pdf" hidden><span class="ico">' + ICON.logo + '</span><b>' + (L ? 'להחליף לוגו' : 'לוחצים להעלאת לוגו') + '</b><small>' + P('PNG, JPG, SVG, PDF או AI · אותיות בגובה 0.8 ס״מ לפחות · עד 4 צבעים', 'PNG, JPG, SVG, PDF או AI · מדפיסים בצבע מלא') + '</small></label>';
      if (L) {
        if (L.clean) h += '<div class="bgpick">' + [[true, 'רקע נוקה', L.clean], [false, 'מקורי', L.orig]].map(function (o) {
          return '<button class="bgopt' + ((x.clean !== false) === o[0] ? ' on' : '') + '" data-clean="' + o[0] + '"><span class="chk"><img src="' + o[2] + '" alt=""></span><span>' + o[1] + '</span></button>';
        }).join('') + '</div><p class="hint">' + P('הסרנו את הרקע הלבן כדי שהלוגו ייראה נכון על הכובע', 'הסרנו את הרקע הלבן כדי שהלוגו ייראה נכון על החולצה') + '</p>';
        if (L.lowq) h += '<div class="warnbox"><span>הקובץ קטן (' + L.w + '×' + L.h + ' פיקסלים), והלוגו עלול לצאת לא חד. אם יש לכם קובץ גדול יותר (לפחות 600 פיקסלים), עדיף להעלות אותו. אפשר גם להמשיך, ונחזור אליכם ב-WhatsApp אם יהיה צריך.</span></div>';
        h += '';
      }
      h += '<p class="hint">' + P('אם הלוגו לא יתאים לרקמה, נחזור אליכם ב-WhatsApp', 'אם הלוגו לא יתאים להדפסה, נחזור אליכם ב-WhatsApp') + '</p>';
      goOn = !!x.logoId; go = x.logoId ? 'בחרתי' : 'מעלים קודם';
    }
    if (name === 'cap') {
      // the mockup's change-cap sheet: the type with its price, the colours as dots, the caps with the design on them
      // 3.12 (the owner): "change cap" is "change product": the shirt (and any other product we design) sits next to the caps
      q = ['להחליף מוצר', ''];
      h = productHTML(v, true);
    }
    if (name === 'view' && DESK.matches) {
      // on a computer (3.12, the owner approved mockups/studio-desktop): no sheet from below, a panel always open beside the cap
      // with the product, what to embroider here, and every side; the price and the cart at its foot
      if (S.variant !== tabFor) { S.capTab = v.shape; tabFor = S.variant; } // a new product (also by undo) shows its own tab; a tapped tab stays
      q = ['עיצוב אישי', M.shapes[v.shape].name + ' · ' + v.name + P(' · גם כובע אחד', ' · גם חולצה אחת')];
      h = '<section class="dsec"><h2>המוצר</h2>' + productHTML(v, false) + '</section>';
      if (!filled(x)) h += '<section class="dsec"><h2>' + P('מה רוקמים ', 'מה מדפיסים ') + ON[S.side] + '?</h2><div class="three' + (isShirt() ? ' tw2' : '') + '">' + KINDS().map(function (k) { return [k, { gallery: 'ספר הרקמות', text: 'טקסט', logo: 'הלוגו שלכם' }[k]]; }).map(function (t) {
          return '<button type="button" data-type="' + t[0] + '"><span class="ico">' + ICON[t[0]] + '</span><b>' + t[1] + '</b><small>' + { gallery: GAL.length + ' עיצובים', text: P('שם, תאריך, מילה', 'שם, מילה, משפט'), logo: 'מעלים קובץ' }[t[0]] + '</small></button>'; // no price here (7.12), it is in the bar
        }).join('') + '</div></section>';
      h += '<section class="dsec"><h2>הצדדים <small>' + P('אפשר לרקום בכל צד', 'אפשר להדפיס בחזית ובגב') + '</small></h2><div class="drows">' + SIDES.map(function (s) {
          var o = S.items[s], f = filled(o);
          return '<div class="drow' + (s === S.side ? ' on' : '') + '"><b>' + LABEL[s] + '</b><span>' + (f ? esc(sideDesc(o)) : 'ריק') + '</span><button type="button" data-dside="' + s + '">' + (f ? 'לשנות' : P('+ לרקום', '+ להדפיס')) + '</button></div>';
        }).join('') + '</div></section><p class="hint">' + P('אם משהו בעיצוב לא יסתדר ברקמה, נחזור אליכם ב-WhatsApp לפני שרוקמים', 'אם משהו בעיצוב לא יסתדר בהדפסה, נחזור אליכם ב-WhatsApp לפני שמדפיסים') + '</p>';
    }
    if (name === 'thread') {
      // (9) recommended: the threads that stand out most on this cap; "won't show" for the ones too close to it
      q = [P('באיזה צבע לרקום?', 'באיזה צבע להדפיס?'), 'סימנו את הצבעים שהכי בולטים על ' + v.name];
      var ranked = COLS().map(function (t) { return { t: t, c: contrast(t.hex, v.hex) }; }).sort(function (a, b) { return b.c - a.c; }), top = ranked.slice(0, 4).map(function (r) { return r.t.code; });
      h = '<div class="grid gthr">' + COLS().map(function (t) {
        var c = contrast(t.hex, v.hex), tag = top.indexOf(t.code) >= 0 ? '<i class="rec">מומלץ</i>' : c < 1.45 ? '<i class="low">לא יבלוט</i>' : '';
        return tile('data-thread="' + t.code + '"' + (c < 1.45 ? ' data-low="1"' : ''), x.thread === t.code, '<span class="chip" style="--c:' + t.hex + '">' + tag + '</span><small>' + esc(t.name) + '</small>');
      }).join('') + '</div>';
    }
    if (name === 'place') {
      // 3.12 (the owner: "let's drop turning altogether for now"): size and place only
      q = ['גודל, מיקום וסיבוב', touch ? 'גוררים את העיצוב באצבע · מהעיגול בפינה משנים גודל' : 'גוררים את העיצוב עם העכבר · מהעיגול בפינה משנים גודל'];
      h = '<div id="smallbox">' + smallBox(x, G) + '</div>' +
        '<div class="slider rotsl"><span>גודל</span><input type="range" id="scale" min="25" max="100" step="1" value="' + Math.round((x.scale || 0.72) * 100) + '" aria-label="גודל"><button type="button" class="cat" data-pos="c">למרכז</button><output id="scalev"></output></div>' +
        '<div class="slider rotsl"><span>סיבוב</span><input type="range" id="rot" min="-90" max="90" step="1" value="' + (x.rot || 0) + '" aria-label="סיבוב"><button type="button" class="cat" id="rot0">ישר</button><output id="rotv"></output></div>'; // 7.12 (the owner: the up/down/left/right buttons took too much room on the phone): dragging places it, "למרכז" centres it
    }
    if (name === 'sum' && isShirt(v)) { // the shirt (the approved mockup): the size, the quantity, and what the price is made of
      q = ['מידה וכמות', P('', 'אותו הדפס על כל החולצות')];
      h = '<div class="sizel"><b style="color:var(--ink);font-weight:500">מידה</b><span>S עד 3XL</span></div>' + sizeChart() + '<div class="sizes">' + SIZES.filter(function (s) { return v.sizes[s]; }).map(function (s) {
          return '<button type="button" data-size="' + s + '" class="' + (S.size === s ? 'on' : '') + '"' + (v.stock[s] ? '' : ' disabled aria-label="' + s + ' אזל"') + '>' + s + '</button>';
        }).join('') + '</div>' +
        qtabHTML() + '<div class="qrow"><span>כמות</span><div class="cq"><button type="button" data-q="-1" aria-label="פחות">−</button><output>' + S.qty + '</output><button type="button" data-q="1" aria-label="יותר">+</button></div></div>' +
        orderHTML(true) + b2bHTML(); // the price table sits above the quantity (15.12)
      goOn = !!S.size && !!v.stock[S.size]; go = goOn ? 'הוספה לסל' : 'בוחרים מידה';
      if (done().some(function (s) { return S.items[s].type === 'logo'; })) h += '<p class="hint">אחרי ההזמנה בודקים כל לוגו. אם הוא לא מתאים להדפסה, נחזור אליכם ב-WhatsApp ונתאים אותו יחד. אם לא נמצא פתרון, תקבלו החזר כספי</p>';
    }
    else if (name === 'sum') { // the quantity and the order in one sheet (the mockup's "הוספה לסל")
      // as in hatstore (3.12): a table of the price per cap by quantity, the chosen row black with arrows, then the quantity
      q = ['כמה כובעים?', 'אותו עיצוב. ככל שיותר, כל כובע זול יותר'];
      h = qtabHTML() + b2bHTML() +
        '<div class="qrow"><span>כמות</span><div class="cq"><button type="button" data-q="-1" aria-label="פחות">−</button><output>' + S.qty + '</output><button type="button" data-q="1" aria-label="יותר">+</button></div></div>' +
        orderHTML(true); go = 'הוספה לסל';
      // the logo rule the plugin asks the customer to accept (settings.php kls_logo_rules): adding to the cart accepts it
      if (done().some(function (s) { return S.items[s].type === 'logo'; })) h += '<p class="hint">אחרי ההזמנה בודקים כל לוגו. אם הוא לא מתאים לרקמה, נחזור אליכם ב-WhatsApp ונתאים אותו יחד. אם לא נמצא פתרון, תקבלו החזר כספי</p>';
    }
    $('qt').textContent = q[0]; $('qs').textContent = q[1]; $('qs').hidden = !q[1];
    $('app').dataset.step = name; $('app').classList.toggle('first', !done().length);
    // "סיום" closes the sheet; on the very first "what to embroider" there is nothing to go back to
    var sd = $('sdone'); sd.hidden = name === 'view'; // every sheet can be put away, back to the bottom bar (3.12)
    sd.textContent = name === 'type' || name === 'sum' ? '✕ סגירה' : 'סיום ✓';
    $('restartTop').disabled = !done().length; // 16.12 audit: nothing to start over from yet
    $('bmore').lastChild.textContent = done().length ? P('עוד רקמה', 'עוד הדפס') : P('להוסיף רקמה', 'להוסיף הדפס');
    renderBelow();
    // the same screen drawn again after a tap (a design, a colour): no entrance animation, so the tiles stay still under the finger
    // (3.12, the owner: "in the book you have to tap almost twice before a design is chosen")
    $('tiles').classList.toggle('still', name === lastScreen); if (name !== lastScreen) shownAt = Date.now(); lastScreen = name;
    $('tiles').innerHTML = h;
    setGo(go, goOn, gold);
    $('stepl').textContent = (isShirt() ? { type: 'ההדפס', design: 'ההדפס', cap: 'המוצר', thread: 'צבע' }[name] || STEP_NAME[name] : STEP_NAME[name]) + (S.side !== 'front' && stepI < 5 ? ' · ' + LABEL[S.side] : '');
    renderProg(name);
    drawPreview(pop);
    bind(); commit();
    // inside the custom-design page only the start is shown (3.12, the owner: "show the start of the cap design in the page, and once you
    // go on to the next step, go into a full page"): the next step opens the tool full screen; the progress is saved, so it goes on there
    if (CFG && CFG.embed && CFG.full && name !== 'type' && name !== 'view') { persist(); window.top.location.href = CFG.full; }
  }
  /* the tools as a row of tabs under the sheet (3.12, the hatstore mockup): text · thread colour · arc · two lines · place for a
     text; design · thread · place for the book; logo · place for a logo. A tab opens its tool in the same sheet */
  var TI = {
    text: '<em>Aא</em>', gallery: ICON.gallery.replace('<svg', '<svg width="20" height="20"'), logo: ICON.logo.replace('<svg', '<svg width="20" height="20"'),
    thread: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="5.5" fill="currentColor"/></svg>',
    arc: '<svg viewBox="0 0 24 24"><path d="M4 16a8 8 0 0116 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    two: '<svg viewBox="0 0 24 24"><path d="M5 8h14M5 12h14M5 16h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    place: '<svg viewBox="0 0 24 24"><path d="M12 3v18M3 12h18M12 3l-3 3m3-3l3 3M12 21l-3-3m3 3l3-3M3 12l3-3m-3 3l3 3M21 12l-3-3m3 3l-3 3" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>'
  };
  function renderProg(name) {
    var x = it(), tabs = [];
    if (x && ['design', 'thread', 'place'].indexOf(name) >= 0) {
      if (x.type === 'text') tabs = [['design:text', 'טקסט', 'text'], ['thread', P('צבע חוט', 'צבע'), 'thread'], ['design:arc', 'קשת', 'arc'], ['design:two', 'שתי שורות', 'two'], ['place', 'מיקום', 'place']];
      else if (x.type === 'gallery') tabs = [['place', 'מיקום', 'place'], ['design', 'עיצוב', 'gallery']].concat(needThread() ? [['thread', P('צבע חוט', 'צבע'), 'thread']] : []); // 7.12 (the owner): "מיקום" first, on the right, so placing is obvious
      else tabs = [['place', 'מיקום', 'place'], ['design', 'לוגו', 'logo']];
    }
    var now = name === 'design' && x && x.type === 'text' ? 'design:' + (S.tab === 'font' || !S.tab ? 'text' : S.tab) : name;
    $('prog').innerHTML = tabs.map(function (t) {
      var off = t[0] !== 'design' && t[0].indexOf('design:') !== 0 && !filled(x) && x.type !== 'text';
      return '<button type="button" class="tb2' + (t[0] === now ? ' on' : '') + '" data-tab="' + t[0] + '"' + (off ? ' disabled' : '') + (t[0] === now ? ' aria-current="true"' : '') + '>' + TI[t[2]] + '<span>' + t[1] + '</span></button>';
    }).join('');
    $('prog').querySelectorAll('[data-tab]').forEach(function (b) {
      b.onclick = function () { var p = b.dataset.tab.split(':'); if (p[1]) S.tab = p[1]; stepI = STEPS.indexOf(p[0]); render(false); $('tiles').scrollTop = 0; };
    });
  }
  /* after "סיום": the cap alone, two links, the price, and the three fixed actions (the mockup's third and fourth screens) */
  var PEN = '<svg viewBox="0 0 24 24"><path d="M4 20l4-1 11-11-3-3L5 16l-1 4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';
  function renderBelow() {
    var x = it(), has = filled(x), l = '';
    l = has ? '<button type="button" data-bl="edit"><i>' + PEN + '</i>לשנות את העיצוב</button>' + (needThread() ? '<button type="button" data-bl="thread"><i><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="6" fill="' + thr(x.thread).hex + '" stroke="rgba(0,0,0,.38)" stroke-width="1.2"/></svg></i>' + P('צבע החוט', 'צבע ההדפס') + '</button>' : '')
      : '<button type="button" data-bl="add"><i>+</i>' + P('לרקום ', 'להדפיס ') + ON[S.side] + '</button>';
    $('blinks').innerHTML = l;
    $('blinks').querySelectorAll('[data-bl]').forEach(function (b) { b.onclick = function () {
      var k = b.dataset.bl; if (k === 'add') { show('type'); return; }
      if (k === 'thread') { show('thread'); return; }
      S.tab = 'text'; show('design');
    }; });
    $('bp').textContent = '₪' + perCap() * S.qty;
    priceNote();
  }
  /* "סיום": the sheet closes. An empty design is let go; "what to embroider" on another place goes back without one */
  function finish() {
    var name = STEPS[stepI], x = it();
    if (name === 'cap' || name === 'sum') { var p = stack.pop(); stepI = STEPS.indexOf(p && STEPS.indexOf(p.step) >= 0 && p.step !== name ? p.step : (done().length ? 'view' : 'type')); if (p) S.side = p.side; render(true); return; }
    if (x && x.type === 'text' && mixed(x)) { toast('עברית או אנגלית, לא שתיהן יחד'); return; }
    if (x && !filled(x)) delete S.items[S.side];
    stack = []; sel = false; stepI = STEPS.indexOf('view'); render(true);
  }
  $('sdone').onclick = finish;
  $('bmore').onclick = function () { // an empty place (this one when it is empty), and what to embroider there
    var e = SIDES.filter(function (s) { return !filled(S.items[s]); }); if (!e.length) { toast(P('יש רקמה בכל ארבעת המקומות', 'יש הדפס בחזית ובגב')); return; }
    if (e.indexOf(S.side) < 0) goSide(e[0]);
    show('type');
  };
  $('bcap').onclick = function () { S.capTab = cur().shape; show('cap'); };
  $('bbuy').onclick = $('bprice').onclick = function () {
    if (!done().length) { toast(P('קודם מוסיפים רקמה: לוחצים על +', 'קודם מוסיפים הדפס: לוחצים על +')); return; }
    show('sum');
  };
  /* the sheet goes down with its handle: a tap on it, or pulling it down (3.12, the owner: "always a way to put the options away
     and go back to the bar at the bottom") */
  // the sheet follows the finger down (3.12, the owner on a phone: "it does not come down")
  var pull = null, SP = $('sheetp');
  SP.addEventListener('pointerdown', function (e) {
    if (DESK.matches || !e.target.closest('.grabl,.q,.sdone') || e.target.closest('.sdone')) return; // a computer has no sheet to pull
    pull = { y: e.clientY, dy: 0, t: !!e.target.closest('.grabl') }; try { SP.setPointerCapture(e.pointerId); } catch (er) {}
    SP.style.transition = 'none';
  });
  SP.addEventListener('pointermove', function (e) { if (!pull) return; pull.dy = Math.max(0, e.clientY - pull.y); SP.style.transform = pull.dy ? 'translateY(' + pull.dy + 'px)' : ''; });
  function letGo(e) {
    if (!pull) return; var p = pull, close = p.dy > 60 || (p.t && p.dy < 8 && e.type === 'pointerup'); pull = null;
    SP.style.transition = 'transform .2s var(--ease)';
    if (close) { SP.style.transform = 'translateY(100%)'; setTimeout(function () { SP.style.transition = SP.style.transform = ''; finish(); }, 180); }
    else SP.style.transform = '';
  }
  SP.addEventListener('pointerup', letGo); SP.addEventListener('pointercancel', letGo);
  // a tap on the cap above the sheet puts "what to embroider" and the order away (on the other sheets the cap is for the design)
  $('stagew').addEventListener('click', function (e) {
    var n = STEPS[stepI]; if (Date.now() - shownAt < 400) return; // the tap that opened the sheet
    if ((n === 'type' || n === 'sum') && !e.target.closest('.tools,.vnav')) finish();
  });
  function needThreadOn(side) { var keep = S.side; S.side = side; var r = needThread(); S.side = keep; return r; }
  // the line under the price: what the price is (15.12 feedback: "+ רקמה מ-₪50" beside ₪179 looked like more to pay)
  function cartN() { var c = $('bcount'); return c && !c.hidden ? +c.textContent || 0 : 0; }
  function priceNote() {
    // the owner, 30.12: with things in the cart, say that this is the price of this design only
    if (done().length && cartN()) {
      $('bprice').lastChild.textContent = addedSnap && addedSnap === snapState() ? P('כבר בסל · זה המחיר לעוד כובע', 'כבר בסל · זה המחיר לעוד חולצה')
        : S.qty > 1 ? S.qty + P(' כובעים', ' חולצות') + ' · ₪' + perCap() + ' ' + P('לכובע', 'לחולצה') + ', בלי מה שבסל' : 'לעיצוב הזה, בלי מה שבסל';
      return;
    }
    $('bprice').lastChild.textContent = !done().length ? P('+ רקמה מ-₪' + Math.min(ADD.gallery, ADD.text, ADD.logo), '+ הדפס ₪' + SHIRT_PRINT)
      : S.qty > 1 ? S.qty + P(' כובעים', ' חולצות') + ' · ₪' + perCap() + ' ' + P('לכובע', 'לחולצה') + P(', כולל הרקמה', ', כולל ההדפס')
      : P('כולל הרקמה · הנחה מ-2 כובעים', 'כולל ההדפס · הנחה מ-2 חולצות');
  }
  function setGo(label, on, gold) {
    var pc = perCap();
    $('go').innerHTML = '<span>' + label + (on && !gold ? ' ←' : '') + '</span><span class="gp">₪' + pc * S.qty + '</span>';
    $('go').disabled = !on; $('go').classList.toggle('gold', !!gold);
    $('orderp').textContent = $('bp').textContent = '₪' + pc * S.qty;
    priceNote(); // the line under the price changes with it (15.12 test: ₪179 showed beside "+ רקמה מ-₪50" while typing)
  }
  function mixed(x) { var a = lines(x).join(' '); return hasHeb(a) && hasLat(a); }
  function textOk(x) { return lines(x).length > 0 && !mixed(x); }
  function describe(x) {
    if (x.type === 'gallery') return ((GAL.find(function (g) { return g.id === x.id; }) || {}).short || '') + (hasCap(x) ? ' + "' + x.cap.text.trim() + '"' : '');
    if (x.type === 'logo') return 'הלוגו שלכם' + (x.clean !== false && LOGOS[x.logoId] && LOGOS[x.logoId].clean ? ' (רקע נוקה)' : '') + (hasCap(x) ? ' + "' + x.cap.text.trim() + '"' : '');
    return lines(x).map(function (l) { return '"' + l + '"'; }).join(' / ') + ' · ' + FONTS[x.font].name + (x.arc && lines(x).length < 2 ? ' · קשת ' + (x.arc > 0 ? 'למעלה ' : 'למטה ') + Math.abs(x.arc) + '%' : '');
  }
  function orderHTML(withEdit) {
    var v = cur(), l = done(), h = '<div class="lines"><div class="line"><span class="t">' + esc(M.shapes[v.shape].name) + '<small>' + esc(v.name) + (isShirt(v) && S.size ? ' · מידה ' + S.size : '') + '</small></span><span class="p">₪' + (isShirt(v) ? v.price : PRICE[v.shape]) + '</span>' + (withEdit ? '<button class="edit" data-edit="cap">לשנות</button>' : '') + '</div>';
    // the design's price sits on the side that costs it: the dearest type (one cap) or the first side (more caps); the rest +EXTRA
    // (3.12 test: a book design on the front showed the logo's +₪129 from the back, and the cap line showed the cheapest colour)
    var ts = l.map(function (s) { return S.items[s].type; }), lead = S.qty === 1 ? leadOf(ts) : 0;
    var sideP = function (i) { return S.qty === 1 ? sideCost(ts, i) : EXTRA; };
    var leadP = perCap() - basePrice(v) - l.reduce(function (a, s, i) { return a + (i === lead ? 0 : sideP(i)); }, 0);
    l.forEach(function (s, i) {
      var x = S.items[s], G = geo(v, s), sw = smallWarn(x, G), sz = sizeOf(x, G);
      // 16.12 audit (and the tester): the width in cm, and "צד נוסף" on the side that costs the extra price, so +₪35 next to a design is not read as its price
      var more = (sz ? ' · רוחב ' + (sz.w / G.k).toFixed(1) + ' ס״מ' : '') + (l.length > 1 && (isShirt(v) ? i > 0 : i !== lead) ? ' · צד נוסף' : '');
      h += '<div class="line"><span class="t">' + LABEL[s] + '<small>' + esc(describe(x)) + (x.type !== 'logo' || hasCap(x) ? P(' · חוט ', ' · צבע ') + thr(x.thread).name : '') + more + '</small>' + (sw ? '<small class="warn">האותיות קטנות מדי לרקמה</small>' : '') + '</span><span class="p">' + (isShirt(v) ? '+₪' + (i === 0 ? printAt(S.qty) : SHIRT_EXTRA) : '+₪' + (i === lead ? leadP : sideP(i))) + '</span>' + (withEdit ? '<button class="edit" data-editside="' + s + '">לשנות</button>' : '') + '</div>';
    });
    h += '<div class="line"><span class="t">כמות</span><span class="p">× ' + S.qty + '</span>' + '' + '</div></div>';
    return h + '<div class="total"><span>סה״כ</span><span>₪' + perCap() * S.qty + '</span></div>' + promiseHTML();
  }

  /* ---------- the logo (1, 3): white background removed, empty margins trimmed, a note when the file is small ---------- */
  /* 17.12 (the owner: "PDF SVG הכל"): any logo file becomes a picture here, in the browser, before prepLogo. SVG is drawn
     as it is; PDF (and Illustrator .ai, which is a PDF inside) by pdf.js, loaded only when needed. The server still gets a PNG */
  var PDFJS = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/';
  function logoKind(f) {
    var n = (f.name || '').toLowerCase(), t = f.type || '';
    if (t === 'image/svg+xml' || /\.svgz?$/.test(n)) return 'svg';
    if (t === 'application/pdf' || t === 'application/illustrator' || t === 'application/postscript' || /\.(pdf|ai)$/.test(n)) return 'pdf';
    if (/\.(eps|ps|psd|cdr|tiff?)$/.test(n)) return 'no';
    if (/^image\//.test(t) || /\.(png|jpe?g|webp|gif|bmp|avif|heic|heif)$/.test(n)) return 'img';
    return 'no';
  }
  function canvasBlob(cv, cb) { cv.toBlob(function (b) { cb(b); }, 'image/png'); }
  function inkBox(cv) { // where the logo is on a PDF page: the box of every pixel that is not paper
    var w = cv.width, h = cv.height, px = cv.getContext('2d').getImageData(0, 0, w, h).data, x0 = w, y0 = h, x1 = -1, y1 = -1, x, y, i;
    for (y = 0; y < h; y++) for (x = 0; x < w; x++) { i = (y * w + x) * 4; if (px[i + 3] > 10 && (px[i] < 235 || px[i + 1] < 235 || px[i + 2] < 235)) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; } }
    return x1 < x0 ? null : { x0: x0, y0: y0, x1: x1, y1: y1 };
  }
  function loadPdfJs() {
    if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
    return new Promise(function (ok, no) {
      var s = document.createElement('script'); s.src = PDFJS + 'pdf.min.js';
      s.onload = function () { if (!window.pdfjsLib) return no(); window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js'; ok(window.pdfjsLib); };
      s.onerror = no; document.head.appendChild(s);
    });
  }
  function logoToImage(f, ok, fail) {
    var k = logoKind(f);
    if (k === 'img') return ok(f);
    if (k === 'svg') {
      var r = new FileReader();
      r.onload = function () {
        var s = String(r.result), doc = new DOMParser().parseFromString(s, 'image/svg+xml'), el = doc.documentElement;
        if (!el || el.nodeName.toLowerCase() !== 'svg') return fail('לא הצלחנו לקרוא את קובץ ה-SVG. נסו PNG או PDF');
        var vb = (el.getAttribute('viewBox') || '').split(/[\s,]+/).map(Number), w = parseFloat(el.getAttribute('width')), h = parseFloat(el.getAttribute('height'));
        if (vb.length === 4 && vb[2] > 0 && vb[3] > 0) { if (!(w > 0 && h > 0) || /%/.test(el.getAttribute('width') || '')) { w = vb[2]; h = vb[3]; } }
        if (!(w > 0 && h > 0)) { w = h = 1000; }
        var sc = 1600 / Math.max(w, h); w = Math.round(w * sc); h = Math.round(h * sc);
        if (!el.getAttribute('viewBox')) el.setAttribute('viewBox', '0 0 ' + parseFloat(el.getAttribute('width') || 1000) + ' ' + parseFloat(el.getAttribute('height') || 1000));
        el.setAttribute('width', w); el.setAttribute('height', h); if (!el.getAttribute('xmlns')) el.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        var url = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(el)], { type: 'image/svg+xml' })), im = new Image();
        im.onload = function () { var cv = document.createElement('canvas'); cv.width = w; cv.height = h; cv.getContext('2d').drawImage(im, 0, 0, w, h); URL.revokeObjectURL(url); canvasBlob(cv, ok); };
        im.onerror = function () { URL.revokeObjectURL(url); fail('לא הצלחנו לקרוא את קובץ ה-SVG. נסו PNG או PDF'); };
        im.src = url;
      };
      r.onerror = function () { fail('לא הצלחנו לקרוא את הקובץ'); };
      return r.readAsText(f);
    }
    if (k === 'pdf') {
      toast('פותחים את הקובץ…', 2500);
      return f.arrayBuffer().then(function (buf) {
        return loadPdfJs().then(function (lib) { return lib.getDocument({ data: buf }).promise; });
      }).then(function (pdf) { return pdf.getPage(1); }).then(function (pg) {
        // two passes: a small one finds where the logo is on the page, the second draws only it, ~1800px on its long side
        var v1 = pg.getViewport({ scale: 1 }), s1 = Math.min(4, 1400 / Math.max(v1.width, v1.height)), vp = pg.getViewport({ scale: s1 }), cv = document.createElement('canvas');
        cv.width = Math.round(vp.width); cv.height = Math.round(vp.height);
        return pg.render({ canvasContext: cv.getContext('2d'), viewport: vp }).promise.then(function () {
          var b = inkBox(cv); if (!b) return null;
          var bw = (b.x1 - b.x0 + 1) / s1, bh = (b.y1 - b.y0 + 1) / s1, s2 = Math.min(40, 1800 / Math.max(bw, bh)), pad = Math.max(bw, bh) * 0.04;
          var vp2 = pg.getViewport({ scale: s2, offsetX: -(b.x0 / s1 - pad) * s2, offsetY: -(b.y0 / s1 - pad) * s2 }), c2 = document.createElement('canvas');
          c2.width = Math.round((bw + 2 * pad) * s2); c2.height = Math.round((bh + 2 * pad) * s2);
          var g = c2.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c2.width, c2.height);
          return pg.render({ canvasContext: g, viewport: vp2 }).promise.then(function () { return c2; });
        });
      }).then(function (cv) {
        if (!cv) return fail('העמוד הראשון בקובץ ריק. שלחו קובץ שהלוגו בעמוד הראשון שלו');
        canvasBlob(cv, ok);
      }).catch(function () { fail(/\.ai$/i.test(f.name || '') ? 'לא הצלחנו לפתוח את קובץ ה-AI. שמרו אותו ב-Illustrator כ-PDF או SVG ונסו שוב' : 'לא הצלחנו לפתוח את קובץ ה-PDF. נסו PNG, JPG או SVG'); });
    }
    fail('את סוג הקובץ הזה אי אפשר לפתוח. אפשר PNG, JPG, SVG, PDF או AI');
  }
  function prepLogo(file, done2) {
    var r = new FileReader();
    r.onload = function () {
      var im = new Image();
      im.onload = function () {
        var W = im.naturalWidth, H = im.naturalHeight, sc = Math.min(1, 900 / Math.max(W, H)), w = Math.max(1, Math.round(W * sc)), h = Math.max(1, Math.round(H * sc));
        var cv = document.createElement('canvas'); cv.width = w; cv.height = h; var c = cv.getContext('2d'); c.drawImage(im, 0, 0, w, h);
        var orig = cv.toDataURL('image/png'), d = c.getImageData(0, 0, w, h), px = d.data, near = function (i) { return px[i + 3] > 0 && px[i] > 232 && px[i + 1] > 232 && px[i + 2] > 232; };
        // a white background = most of the border is (near) white and opaque
        var border = 0, white = 0, i, x2, y2;
        for (x2 = 0; x2 < w; x2++) { [0, h - 1].forEach(function (yy) { border++; if (near((yy * w + x2) * 4)) white++; }); }
        for (y2 = 0; y2 < h; y2++) { [0, w - 1].forEach(function (xx) { border++; if (near((y2 * w + xx) * 4)) white++; }); }
        var clean = null, cw = w, ch = h;
        if (white / border > 0.8) { // flood from the edges over near-white pixels only: white inside the logo stays
          var seen = new Uint8Array(w * h), st = [];
          for (x2 = 0; x2 < w; x2++) { st.push(x2, (h - 1) * w + x2); }
          for (y2 = 0; y2 < h; y2++) { st.push(y2 * w, y2 * w + w - 1); }
          while (st.length) {
            var p = st.pop(); if (seen[p]) continue; seen[p] = 1; i = p * 4; if (!near(i)) continue;
            px[i + 3] = 0; var px2 = p % w, py2 = (p / w) | 0;
            if (px2 > 0) st.push(p - 1); if (px2 < w - 1) st.push(p + 1); if (py2 > 0) st.push(p - w); if (py2 < h - 1) st.push(p + w);
          }
          // trim the now-empty margins, so size and position are of the logo itself
          var minX = w, minY = h, maxX = -1, maxY = -1;
          for (y2 = 0; y2 < h; y2++) for (x2 = 0; x2 < w; x2++) if (px[(y2 * w + x2) * 4 + 3] > 10) { if (x2 < minX) minX = x2; if (x2 > maxX) maxX = x2; if (y2 < minY) minY = y2; if (y2 > maxY) maxY = y2; }
          if (maxX >= minX) {
            c.putImageData(d, 0, 0); cw = maxX - minX + 1; ch = maxY - minY + 1;
            var cv2 = document.createElement('canvas'); cv2.width = cw; cv2.height = ch; cv2.getContext('2d').drawImage(cv, minX, minY, cw, ch, 0, 0, cw, ch);
            clean = cv2.toDataURL('image/png');
          }
        }
        done2({ orig: orig, clean: clean, w: W, h: H, cw: cw, ch: ch, lowq: Math.max(W, H) < 400 || Math.min(W, H) < 120 });
      };
      im.onerror = function () { toast('לא הצלחנו לפתוח את התמונה. נסו לשמור אותה כ-PNG או JPG', 5000); };
      im.src = r.result;
    };
    r.readAsDataURL(file);
  }

  /* ---------- taps ---------- */
  function keep(fn) { var sc = $('tiles').scrollTop; fn(); $('tiles').scrollTop = sc; }
  function newItem(t) { return { type: t, id: null, text: '', text2: '', font: 0, thread: (isShirt() ? 'P' : '') + (light(cur().hex) ? '2150' : '2149'), scale: t === 'text' ? 0.72 : 0.5, pos: 'c', dx: 0, dy: 0, logoId: null, cap: null }; }
  function bind() {
    var T = $('tiles'), x = it(), G = geo(cur(), S.side);
    T.querySelectorAll('[data-type]').forEach(function (b) { b.onclick = function () {
      var t = b.dataset.type, prev = S.items[S.side];
      if (!prev || prev.type !== t) S.items[S.side] = newItem(t);
      S.tab = 'text'; show('design');
      // 16.12 audit: one tap less. Text: the keyboard opens at once. Logo: the file picker opens at once (same tap, so the phone allows it)
      if (t === 'text' && $('txt') && !$('txt').value) $('txt').focus();
      if (t === 'logo' && !S.items[S.side].logoId && $('file')) $('file').click();
    }; });
    T.querySelectorAll('[data-dside]').forEach(function (b) { b.onclick = function () { // the computer's panel: a side, to embroider or to change
      var s = b.dataset.dside; if (s !== S.side) goSide(s);
      if (filled(S.items[s])) { S.tab = 'text'; show('design'); } else render(false);
    }; });
    T.querySelectorAll('[data-quick]').forEach(function (b) { b.onclick = function () { // the same cap and design, ready to change
      var p = quickPicks()[+b.dataset.quick];
      if (isShirt()) S.items = {}; setVariant(p.v.id); S.capTab = p.v.shape; S.items[S.side] = JSON.parse(JSON.stringify(p.item)); S.capChosen = true; show('place'); // a ready cap from a shirt starts clean
      toast('אפשר לשנות כל דבר: עיצוב, צבע, גודל ומיקום');
    }; });
    T.querySelectorAll('[data-idea]').forEach(function (b) { b.onclick = function () { // a ready cap from the book
      var p = bookIdeas()[+b.dataset.idea];
      if (isShirt()) S.items = {}; setVariant(p.v.id); S.capTab = p.v.shape; S.items[S.side] = JSON.parse(JSON.stringify(p.item)); S.capChosen = true; show('place'); // a ready cap from a shirt starts clean
      toast('אפשר לשנות כל דבר: עיצוב, צבע, גודל ומיקום');
    }; });
    T.querySelectorAll('[data-cat]').forEach(function (b) { b.onclick = function () { S.cat = b.dataset.cat; render(); }; });
    // a tap on a tile only marks it and redraws the cap (3.12, the owner: "tapping a design in the book takes time"): the book
    // is 67 drawings (~800KB); building it again on every tap was slow on a phone
    function pick(b, attr, label) {
      T.querySelectorAll('[' + attr + '].on').forEach(function (c) { c.classList.remove('on'); }); b.classList.add('on');
      drawPreview(false); setGo(label || 'בחרתי', true, false); commit(); // no pop: the design's shadow made every animation frame heavy on a phone
      renderProg(STEPS[stepI]); // the tabs open once there is a design
    }
    T.querySelectorAll('[data-id]').forEach(function (b) { b.onclick = function () { x.id = b.dataset.id; x.dx = x.dy = 0; x.pos = 'c'; x.scale = galScale(x.id, geo(cur(), S.side)); pick(b, 'data-id'); }; });
    bindFonts();
    T.querySelectorAll('[data-firstside]').forEach(function (b) { b.onclick = function () { S.side = b.dataset.firstside; render(true); }; });
    // the arc: one slider from down to up, straight in the middle (3.12, the hatstore mockup), with its number
    var am = $('arcamt'); if (am) { am.oninput = function () { var a = +am.value; if (Math.abs(a) < 6) a = 0; x.arc = a; $('arcv').textContent = a; fitInside(x, G); drawPreview(false); }; am.onchange = function () { if (!x.arc) am.value = 0; commit(); }; }
    function typed() { // typing: only the font, the warnings and the cap change; the field (and the keyboard) stay
      if (fontsFor(lines(x).join(' ')).indexOf(FONTS[x.font]) < 0) x.font = FONTS.indexOf(fontsFor(lines(x).join(' '))[0]);
      var fd = $('fdd'); if (fd) { fd.firstChild.textContent = FONTS[x.font].name; fd.firstChild.style.fontFamily = FONTS[x.font].css; fd.firstChild.style.fontWeight = FONTS[x.font].w; }
      $('mixwarn').hidden = !mixed(x);
      if ((x.text2 || '').trim()) x.arc = 0; // two lines have no arc
      fitInside(x, G); drawPreview(false); bindSmall();
      setGo(textOk(x) ? 'בחרתי' : 'כותבים קודם', textOk(x)); persist();
    }
    var tx = $('txt'); if (tx) { tx.oninput = function () { x.text = tx.value; typed(); }; tx.onchange = commit; }
    var tx2 = $('txt2'); if (tx2) { tx2.oninput = function () { x.text2 = tx2.value; typed(); }; tx2.onchange = commit; }
    // Enter on the phone keyboard (3.12, the owner: "after typing, OK on the keyboard does not go straight on"): closes the
    // keyboard and the sheet, as "סיום" does
    [tx, tx2].forEach(function (f) { if (f) f.onkeydown = function (e) {
      if (e.key !== 'Enter' || e.isComposing) return; e.preventDefault();
      f.blur(); commit(); if (textOk(x)) finish();
    }; });
    var d2 = $('del2'); if (d2) d2.onclick = function () { x.text2 = ''; x.line2 = false; fitInside(x, G); render(true); };
    var fdd = $('fdd'); if (fdd) fdd.onclick = function () { S.tab = 'font'; render(false); };
    T.querySelectorAll('[data-sz]').forEach(function (b) { b.onclick = function () {
      x.scale = clampScale((x.scale || 0.72) * (+b.dataset.sz > 0 ? 1.1 : 1 / 1.1)); x.pos = 'free'; fitInside(x, G); drawPreview(false); bindSmall(); commit();
    }; });
    var fi = $('file'); if (fi) fi.onchange = function () {
      var f = fi.files[0]; if (!f) return;
      if (f.size > 30 * 1048576) { toast('הקובץ גדול מדי. אפשר עד 30MB', 5000); fi.value = ''; return; }
      fi.value = ''; // the same file can be chosen again
      logoToImage(f, function (img) { prepLogo(img, function (L) { var id = 'L' + Date.now(); LOGOS[id] = L; x.logoId = id; persistLogos(); x.clean = true; x.dx = x.dy = 0; render(true); }); }, function (m) { toast(m, 6000); });
    };
    T.querySelectorAll('[data-clean]').forEach(function (b) { b.onclick = function () { x.clean = b.dataset.clean === 'true'; fitInside(x, G); render(true); }; });
    // a tap on a type also puts the same colour in that type on the cap, so the difference shows at once
    T.querySelectorAll('[data-captab]').forEach(function (b) { b.onclick = function () { var k = b.dataset.captab, same = VAR.find(function (q2) { return q2.shape === k && q2.name === cur().name; }); S.capTab = k;
      if (!same && (isG(k) || isShirt())) { var hx = cur().hex, pool = VAR.filter(function (q2) { return q2.shape === k; }), nc = pool.length && nearestCol(pool.map(function (q3) { return { code: q3.id, hex: q3.hex }; }), hx); same = pool.find(function (q3) { return q3.id === nc; }); } // cap ↔ shirt: the nearest colour, at once
      if (same && same.shape !== cur().shape) { setVariant(same.id); keep(function () { render(true); }); } else render(); }; });
    T.querySelectorAll('[data-size]').forEach(function (b) { b.onclick = function () { S.size = b.dataset.size; render(false); }; });
    T.querySelectorAll('[data-variant]').forEach(function (b) { b.onclick = function () { setVariant(+b.dataset.variant); S.capChosen = true; keep(function () { render(false); }); }; });
    T.querySelectorAll('[data-thread]').forEach(function (b) { b.onclick = function () { x.thread = b.dataset.thread; pick(b, 'data-thread', 'המשך'); if (b.dataset.low) toast(P('הצבע הזה כמעט לא ייראה על הכובע', 'הצבע הזה כמעט לא ייראה על החולצה')); }; });
    var ro = $('rot'); if (ro) { ro.oninput = function () { rotTo(x, +ro.value); fitInside(x, G); drawPreview(false); }; ro.onchange = commit; }
    if ($('rot0')) $('rot0').onclick = function () { x.rot = 0; $('rot').value = 0; fitInside(x, G); drawPreview(false); commit(); };
    var sl = $('scale'); if (sl) { sl.oninput = function () { x.scale = +sl.value / 100; fitInside(x, G); drawPreview(false); }; sl.onchange = commit; }
    T.querySelectorAll('[data-pos]').forEach(function (b) { b.onclick = function () { placeAt(x, G, POS.find(function (q) { return q[0] === b.dataset.pos; })); drawPreview(true); commit(); }; });
    T.querySelectorAll('[data-side]').forEach(function (b) { b.onclick = function () { stack.push({ step: 'more', side: S.side }); S.side = b.dataset.side; stepI = STEPS.indexOf('type'); render(true); }; });
    T.querySelectorAll('[data-q]').forEach(function (b) { b.onclick = function () { S.qty = Math.max(1, Math.min(23, S.qty + +b.dataset.q)); render(); }; });
    T.querySelectorAll('[data-qset]').forEach(function (b) { b.onclick = function () { S.qty = +b.dataset.qset; render(); }; });
    T.querySelectorAll('[data-edit]').forEach(function (b) { b.onclick = function () { closeSheet(); S.side = done()[0] || 'front'; show(b.dataset.edit); }; });
    T.querySelectorAll('[data-capedit]').forEach(function (b) { b.onclick = function () { show('cap'); }; });
    T.querySelectorAll('[data-editside]').forEach(function (b) { b.onclick = function () { closeSheet(); S.side = b.dataset.editside; show('design'); }; });
    bindSmall();
  }
  function bindSmall() { // "make the letters just big enough"
    var b = $('fixsmall'); if (!b) return;
    b.onclick = function () { var x = it(), G = geo(cur(), S.side), lc = letterCm(x, G); if (!lc) return; x.scale = Math.min(1, (x.scale || 0.72) * MIN_LETTER / lc + 0.005); fitInside(x, G); drawPreview(true); commit(); };
  }
  function bindFonts() {
    var x = it();
    $('tiles').querySelectorAll('[data-font]').forEach(function (b) { b.onclick = function () {
      x.font = +b.dataset.font; fitInside(x, geo(cur(), S.side));
      if (S.tab === 'font') { S.tab = 'text'; render(false); commit(); return; } // the font list goes back to the text
      $('tiles').querySelectorAll('[data-font]').forEach(function (c) { c.classList.toggle('on', c === b); });
      drawPreview(true); bindSmall(); commit();
    }; });
  }
  $('go').onclick = function () {
    var name = STEPS[stepI];
    if (name === 'sum') { addToCart(); return; }
    show(nextAfter(name));
  };
  $('back').onclick = $('back2').onclick = function () { var p = stack.pop(); if (!p) return; S.side = p.side; stepI = STEPS.indexOf(p.step); render(true); };
  $('undo').onclick = undo;
  $('thumbs').onclick = function (e) { var b = e.target.closest && e.target.closest('[data-tside]'); if (b && b.dataset.tside !== S.side) goSide(b.dataset.tside); };
  $('order').onclick = function () {
    $('sheetin').innerHTML = '<h2>ההזמנה שלי</h2>' + (done().length ? orderHTML(false) : '<p class="hint">' + P('עוד לא בחרתם רקמה', 'עוד לא בחרתם הדפס') + '</p>') +
      '<button class="go" style="width:100%;margin-top:14px" id="closesheet">להמשיך לעצב</button><button class="restart" id="restart">להתחיל מחדש</button>';
    $('sheet').hidden = false; $('closesheet').onclick = closeSheet;
    $('restart').onclick = function () { if (confirm('למחוק את העיצוב ולהתחיל מחדש?')) startOver(); };
  };
  function closeSheet() { $('sheet').hidden = true; }
  $('sheet').onclick = function (e) { if (e.target.id === 'sheet') closeSheet(); };

  /* 3.12: start over from the top, asked in the sheet (not a browser pop-up) */
  $('restartTop').onclick = function () {
    $('sheetin').innerHTML = '<h2>להתחיל מחדש?</h2><p class="hint" style="text-align:start">העיצוב הנוכחי יימחק, וחוזרים למסך הראשון.</p>' +
      '<div class="shotbtns"><button class="go" id="yesrestart">כן, מההתחלה</button><button class="go sec" id="closesheet">לא, להמשיך</button></div>';
    $('sheet').hidden = false; $('closesheet').onclick = closeSheet; $('yesrestart').onclick = startOver;
  };

  /* 3.12: a picture of the design to keep or send (WhatsApp, etc.): every embroidered side of the cap on white, with the
     cap's name and the brand. Drawn from the same SVG as the preview; the cap photo and the text's font are put inside it
     first (a picture made from SVG cannot load them on its own) */
  var fontCache = {};
  function toDataURL(blob) { return new Promise(function (ok) { var r = new FileReader(); r.onload = function () { ok(r.result); }; r.readAsDataURL(blob); }); }
  function fontCSS(fo) {
    var fam = (fo.css.match(/'([^']+)'/) || [])[1]; if (!fam) return Promise.resolve('');
    if (fam === 'Stam Ashkenaz CLM') return Promise.resolve("@font-face{font-family:'Stam Ashkenaz CLM';src:url(" + STAM_FONT + ")}"); // in the page, not on Google
    var key = fam + fo.w; if (fontCache[key]) return fontCache[key];
    var url = 'https://fonts.googleapis.com/css2?family=' + fam.replace(/ /g, '+') + ':wght@' + fo.w + '&display=block';
    return (fontCache[key] = fetch(url).then(function (r) { return r.text(); }).then(function (css) {
      // only the Hebrew and Latin parts of the font (Google splits it by alphabet)
      var blocks = [], re = /\/\*\s*([\w-]+)\s*\*\/\s*@font-face\s*(\{[^}]*\})/g, m;
      while ((m = re.exec(css))) if (m[1] === 'hebrew' || m[1] === 'latin') blocks.push(m[2]);
      if (!blocks.length) blocks = (css.match(/\{[^}]*\}/g) || []);
      return Promise.all(blocks.map(function (b) {
        var u = (b.match(/url\(([^)]+)\)/) || [])[1]; if (!u) return '';
        return fetch(u).then(function (r) { return r.blob(); }).then(toDataURL).then(function (d) { return '@font-face' + b.replace(u, d); });
      })).then(function (a) { return a.join(''); });
    }).catch(function () { return ''; }));
  }
  function sideSVG(v, side, px) {
    var x = S.items[side], svg = capSVG(v, side, x, ''), capUrl = imgOf(v, side);
    var fo = x && x.type === 'text' ? FONTS[x.font] : null;
    return Promise.all([fetch(capUrl).then(function (r) { return r.blob(); }).then(toDataURL), fo ? fontCSS(fo) : '']).then(function (r) {
      svg = svg.replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" width="' + px + '" height="' + px + '" ').replace('href="' + capUrl + '"', 'href="' + r[0] + '"');
      if (r[1]) svg = svg.replace(/(<svg [^>]*>)/, '$1<style>' + r[1] + '</style>');
      return new Promise(function (ok, bad) {
        var im = new Image(); im.onload = function () { ok(im); }; im.onerror = bad;
        im.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
      });
    });
  }
  function designPicture() {
    var v = cur(), sides = done().length ? done() : [S.side], n = sides.length, cols = n > 1 ? 2 : 1, rows = Math.ceil(n / cols);
    var T = n > 1 ? 640 : 1080, W = cols * T, foot = 120, H = rows * T + foot;
    return Promise.all(sides.map(function (s) { return sideSVG(v, s, T); })).then(function (ims) {
      var c = document.createElement('canvas'); c.width = W; c.height = H; var g = c.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, W, H);
      ims.forEach(function (im, i) {
        var col = i % cols, row = Math.floor(i / cols), x0 = W - (col + 1) * T, y0 = row * T; // right to left
        g.globalCompositeOperation = 'multiply'; g.drawImage(im, x0, y0, T, T); g.globalCompositeOperation = 'source-over';
        if (n > 1) { g.fillStyle = '#6B6B69'; g.font = '500 26px Heebo'; g.textAlign = 'center'; g.direction = 'rtl'; g.fillText(LABEL[sides[i]], x0 + T / 2, y0 + 44); }
      });
      g.fillStyle = '#171717'; g.fillRect(0, H - foot, W, foot);
      g.direction = 'rtl'; g.textAlign = 'right'; g.fillStyle = '#fff'; g.font = '800 38px Heebo';
      g.fillText('העיצוב שלי · כתרליון', W - 40, H - foot + 54);
      g.font = '400 26px Heebo'; g.fillStyle = '#F4EEE1'; g.fillText(M.shapes[v.shape].name + ' · ' + v.name, W - 40, H - foot + 94);
      g.direction = 'ltr'; g.textAlign = 'left'; g.font = '700 28px Heebo'; g.fillStyle = '#AE8E42'; g.fillText('KETERLION', 40, H - foot + 72);
      return new Promise(function (ok) { c.toBlob(ok, 'image/png'); });
    });
  }
  /* ---------- 3.12: add to the real cart (on the site; the local prototype only shows a note) ----------
     What goes to the plugin (pricing.php kls_clean_design): the cap variation, the quantity, and per side the design in cm
     (width, letter height, offset from the area's centre), the font's id, the thread, the second line and the arc.
     A logo is uploaded first (the cleaned version when the customer kept it) and goes as a token. Every side also sends a
     PNG preview, which the cart, the order and the emails show. The plugin checks it all and sets the price itself. */
  function dataToBlob(d) { var p = d.split(','), b = atob(p[1]), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return new Blob([a], { type: (p[0].match(/data:([^;]+)/) || [])[1] || 'image/png' }); }
  function post(url, fd) {
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return { success: false }; }); }).then(function (j) {
      if (!j || !j.success) throw new Error((j && j.data && j.data.message) || 'לא הצלחנו להוסיף לסל. נסו שוב.');
      return j.data;
    });
  }
  function uploadLogo(x) {
    var L = LOGOS[x.logoId], useClean = x.clean !== false && !!L.clean, k = useClean ? 'tokClean' : 'tokOrig';
    if (L[k]) return Promise.resolve(L[k]);
    var fd = new FormData(); fd.append('nonce', CFG.nonce); fd.append('file', dataToBlob(useClean ? L.clean : L.orig), 'logo.png');
    return post(CFG.ajax.upload, fd).then(function (d) { L[k] = d.token; persistLogos(); return d.token; });
  }
  function sidePNG(v, side) {
    return sideSVG(v, side, 600).then(function (im) {
      var c = document.createElement('canvas'); c.width = c.height = 600; var g = c.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, 600, 600); g.globalCompositeOperation = 'multiply'; g.drawImage(im, 0, 0, 600, 600);
      return c.toDataURL('image/jpeg', 0.9); // a photo: ~30KB as JPEG instead of ~200KB as PNG, and the upload was most of the wait (measured 6.12)
    }).catch(function () { return ''; });
  }
  /* 20.12: the design alone on a transparent background, at 300 dpi of its real size (up to 2000 px), for the order mail:
     the owner imports it into Hatch. Same drawing as the cap, without the photo and the shadow; fonts put inside it */
  function designPNG(v, side) {
    var x = S.items[side], G = geo(v, side), sz = x && sizeOf(x, G); if (!sz) return Promise.resolve('');
    var b = turned(x, sz), cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k, pad = Math.max(b.w, b.h) * 0.04;
    var vw = b.w + 2 * pad, vh = b.h + 2 * pad, cm = Math.max(vw, vh) / G.k, px = Math.max(400, Math.min(2000, Math.round(cm / 2.54 * 300)));
    var W = vw >= vh ? px : Math.round(px * vw / vh), H = vw >= vh ? Math.round(px * vh / vw) : px;
    var fos = []; if (x.type === 'text') fos.push(FONTS[x.font]); if (sz.cfo) fos.push(sz.cfo);
    return Promise.all(fos.map(fontCSS)).then(function (css) {
      var body = decoSVG(x, G).split(SH).join('');
      var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + W + '" height="' + H + '" viewBox="' + (cx - vw / 2) + ' ' + (cy - vh / 2) + ' ' + vw + ' ' + vh + '">' + (css.join('') ? '<style>' + css.join('') + '</style>' : '') + body + '</svg>';
      return new Promise(function (ok, bad) { var im = new Image(); im.onload = function () { ok(im); }; im.onerror = bad; im.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg); });
    }).then(function (im) {
      var c = document.createElement('canvas'); c.width = W; c.height = H; c.getContext('2d').drawImage(im, 0, 0, W, H);
      return c.toDataURL('image/png');
    }).catch(function () { return ''; });
  }
  var adding = false;
  function addToCart() {
    if (!CFG) { toast('בהדמיה לא מוסיפים לסל באמת. בכלי זה יעבור לסל ולתשלום'); return; }
    if (adding) return;
    var v = cur(), sides = done();
    var small = sides.filter(function (s) { return smallWarn(S.items[s], geo(v, s)); });
    if (isShirt(v) && !(S.size && v.stock[S.size])) { toast('בוחרים מידה'); show('sum'); return; }
    if (small.length) { toast('האותיות ' + ON[small[0]] + ' קטנות מדי לרקמה. מגדילים אותן קודם'); S.side = small[0]; show('place'); return; }
    if (S.qty > CFG.maxQty) { toast('עד ' + CFG.maxQty + P(' כובעים', ' חולצות') + '. לכמות גדולה יותר יש מחירון לעסקים'); return; }
    adding = true; setGo('מוסיפים לסל…', false, false);
    var items = {}, previews = {}, designs = {};
    Promise.all(sides.map(function (s) {
      var x = S.items[s], G = geo(v, s), sz = sizeOf(x, G), o = { type: x.type, thread: x.thread, dx: +(x.dx || 0).toFixed(2), dy: +(x.dy || 0).toFixed(2), rot: x.rot || 0, w: +(sz.w / G.k).toFixed(2) };
      if (x.type === 'gallery') o.id = x.id;
      if (x.type === 'text') { o.text = (x.text || '').trim(); o.text2 = (x.text2 || '').trim(); o.font = FONT_IDS[x.font]; o.h = +(letterCm(x, G) || 0).toFixed(2); o.arc = x.arc || 0; }
      items[s] = o;
      return Promise.all([x.type === 'logo' ? uploadLogo(x).then(function (t) { o.token = t; o.ok = 1; }) : null, sidePNG(v, s).then(function (p) { if (p) previews[s] = p; }), designPNG(v, s).then(function (p) { if (p) designs[s] = p; })]);
    })).then(function () {
      var fd = new FormData();
      fd.append('nonce', CFG.nonce);
      fd.append('design', JSON.stringify(isShirt(v) ? { product: v.shape, variation: +v.sizes[S.size], qty: S.qty, items: items } : { variation: v.id, qty: S.qty, items: items }));
      fd.append('previews', JSON.stringify(previews));
      fd.append('designs', JSON.stringify(designs));
      return post(CFG.ajax.add, fd);
    }).then(function (d) {
      adding = false;
      try { localStorage.removeItem(KEY); } catch (e) {} // the design is in the cart now; the next visit starts fresh
      addedSnap = snapState(); addedQty = S.qty; S.qty = 1; // what was added is in the cart; the price at the bottom is of one more
      if (CFG.embed || !CFG.ajax.cart) { window.top.location.href = d.cart_url || CFG.cart; return; } // inside the page: the whole page goes to the cart
      // the cart opens as a drawer here, with the line just added (3.12, as in hatstore); the design stays on the screen
      stepI = STEPS.indexOf('view'); render(false);
      if (d.drawer) { $('cartd').hidden = false; drawCart(d.drawer); } else openCart(); // the cart comes back with the add: no second request
    }).catch(function (e) {
      adding = false; render();
      toast(e && e.message ? e.message : 'לא הצלחנו להוסיף לסל. נסו שוב.');
    });
  }

  /* ---------- the cart drawer (3.12): the real cart of the site, without leaving the tool ---------- */
  var addedQty = 1;
  var addedSnap = null; // the design that went to the cart is not saved again for the next visit
  var TRASH = '<svg viewBox="0 0 24 24" width="20" height="20"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  function cartCall(o) {
    var fd = new FormData(); fd.append('nonce', CFG.nonce); Object.keys(o || {}).forEach(function (k) { fd.append(k, o[k]); });
    return post(CFG.ajax.cart, fd);
  }
  function openCart() {
    $('cartd').hidden = false;
    if (!CFG || !CFG.ajax || !CFG.ajax.cart) { $('cartl').innerHTML = '<p class="hint">בהדמיה אין סל אמיתי. באתר כאן נפתח הסל עם הכובעים שהוספתם</p>'; $('cartf').innerHTML = ''; return; }
    $('cartl').innerHTML = '<p class="hint">טוענים את הסל…</p>'; $('cartf').innerHTML = '';
    cartCall({}).then(drawCart).catch(function (e) { $('cartl').innerHTML = '<p class="hint">' + esc(e.message) + '</p>'; });
  }
  function closeCart() { $('cartd').hidden = true; }
  /* 16.12 audit: the phone's "back" closes what is open (the cart, a sheet, a step) instead of leaving the tool.
     While something is open there is one extra history entry; closing it with a button takes that entry back. */
  (function () {
    if (CFG && CFG.embed) return;
    var pushed = false, skip = false;
    function isOpen() { return !$('cartd').hidden || !$('sheet').hidden || !$('sdone').hidden; }
    function sync() {
      var o = isOpen();
      if (o && !pushed) { history.pushState({ kls: 1 }, ''); pushed = true; }
      else if (!o && pushed) { pushed = false; skip = true; history.back(); }
    }
    window.addEventListener('popstate', function () {
      if (skip) { skip = false; return; }
      pushed = false;
      if (!$('cartd').hidden) closeCart(); else if (!$('sheet').hidden) closeSheet(); else if (!$('sdone').hidden) $('sdone').click();
      setTimeout(sync, 0);
    });
    new MutationObserver(function () { setTimeout(sync, 0); }).observe($('app'), { subtree: true, attributes: true, attributeFilter: ['hidden'] });
    ['cartd', 'sheet'].forEach(function (id) { new MutationObserver(function () { setTimeout(sync, 0); }).observe($(id), { attributes: true, attributeFilter: ['hidden'] }); });
  })();
  // 16.12 audit: a ₪150 cap is ₪99 short of free shipping, and a second cap is ₪140; say so in the cart
  function freeHTML(total) {
    var f = +((CFG && CFG.freeShip) || 0); if (!f || !total) return '';
    return total >= f ? '<div class="free ok">✓ המשלוח בארץ חינם</div>' : '<div class="free">עוד ₪' + Math.ceil(f - total) + ' למשלוח חינם בארץ' + (S && (addedSnap ? addedQty : S.qty) === 1 && done().length ? ' · ' + P('כובע שני', 'חולצה שנייה') + ' באותו עיצוב מוזיל את שניהם' : '') + '</div>';
  }
  function drawCart(d) {
    var c = $('bcount'); c.textContent = d.count; c.hidden = !d.count;
    $('cartl').innerHTML = d.lines.length ? d.lines.map(function (l) {
      return '<div class="cline"><img src="' + esc(l.img) + '" alt=""><div><b>' + esc(l.name) + '</b>' + (l.sub ? '<div class="s">' + esc(l.sub) + '</div>' : '') +
        l.info.map(function (t) { return '<div class="s">' + esc(t) + '</div>'; }).join('') +
        '<div class="p">₪' + Math.round(l.total) + (l.qty > 1 ? '<small>₪' + Math.round(l.each) + ' ' + (l.per || 'לכובע') + '</small>' : '') + '</div></div>' +
        '<div class="act"><button type="button" class="del" data-cdel="' + esc(l.key) + '" aria-label="להוציא מהסל">' + TRASH + '</button>' +
        '<div class="cq"><button type="button" data-ckey="' + esc(l.key) + '" data-cq="' + (l.qty - 1) + '"' + (l.qty < 2 ? ' disabled' : '') + ' aria-label="פחות">−</button><output>' + l.qty + '</output><button type="button" data-ckey="' + esc(l.key) + '" data-cq="' + (l.qty + 1) + '"' + (l.max && l.qty >= l.max ? ' disabled' : '') + ' aria-label="יותר">+</button></div></div></div>';
    }).join('') : '<p class="hint">הסל ריק</p>';
    $('cartf').innerHTML = (d.lines.length ? promiseHTML() + freeHTML(d.total) + '<div class="tot">סה״כ: ₪' + Math.round(d.total) + '</div><a class="ck" href="' + esc(d.checkout) + '" target="_top">למעבר לתשלום</a>' : '') +
      '<button type="button" class="more" id="cartmore">' + (addedSnap ? P('לעצב עוד כובע', 'לעצב עוד חולצה') : 'להמשיך לעצב') + '</button><a class="all" href="' + esc(d.cart) + '" target="_top">לסל המלא באתר</a>';
    priceNote();
    $('cartmore').onclick = function () { if (addedSnap) startOver(); else closeCart(); };
    $('cartl').querySelectorAll('[data-cdel]').forEach(function (b) { b.onclick = function () { busy(); cartCall({ op: 'remove', key: b.dataset.cdel }).then(drawCart).catch(cartErr); }; });
    $('cartl').querySelectorAll('[data-cq]').forEach(function (b) { b.onclick = function () { busy(); cartCall({ op: 'qty', key: b.dataset.ckey, qty: b.dataset.cq }).then(drawCart).catch(cartErr); }; });
  }
  function busy() { $('cartl').querySelectorAll('button').forEach(function (b) { b.disabled = true; }); }
  function cartErr(e) { toast(e && e.message ? e.message : 'לא הצלחנו לעדכן את הסל'); openCart(); }
  $('cartx').onclick = closeCart;
  $('cartd').onclick = function (e) { if (e.target.id === 'cartd') closeCart(); };
  $('bcart').onclick = function (e) { if (CFG && CFG.embed) return; e.preventDefault(); openCart(); }; // the bag opens the drawer, not the cart page

  /* 7.12 (mockups/studio-share, approved, 90 days): "שיתוף" offers a link to the design first, and the picture as before */
  var I_LINK = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/></svg>';
  var I_DOWN = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11m0 0l-4.5-4.5M12 15l4.5-4.5M5 19h14"/></svg>';
  $('shareTop').onclick = function () {
    if (!done().length) { toast(P('בוחרים רקמה קודם, ואז אפשר לשתף', 'בוחרים הדפס קודם, ואז אפשר לשתף')); return; }
    $('sheetin').innerHTML = '<h2>לשתף את העיצוב</h2><div class="shopts">' +
      '<button type="button" id="optlink"><i>' + I_LINK + '</i><b>לשלוח קישור לעיצוב <em>חדש</em></b><small>WhatsApp או כל אפליקציה. מי שפותח רואה את ' + P('הכובע', 'החולצה') + ' כמו שעיצבתם, ויכול לשנות או להזמין</small></button>' +
      '<button type="button" id="optshot"><i>' + I_DOWN + '</i><b>לשמור תמונה</b><small>תמונה של העיצוב לגלריה או לשליחה</small></button></div>';
    $('sheet').hidden = false;
    $('optlink').onclick = shareLink; $('optshot').onclick = shotSheet;
  };
  var sharing = false;
  function shareFail(e) {
    sharing = false;
    var m = e && e.message && /[֐-׿]/.test(e.message) && e.message.indexOf('לסל') < 0 ? e.message : 'לא הצלחנו ליצור קישור. נסו שוב.';
    $('sheetin').innerHTML = '<h2>קישור לעיצוב</h2><p class="hint" style="text-align:start">' + esc(m) + '</p><button class="go" style="width:100%" id="closesheet">סגירה</button>'; $('closesheet').onclick = closeSheet;
  }
  function shareLink() {
    if (!CFG || !CFG.ajax || !CFG.ajax.share) { toast('בהדמיה אין קישור אמיתי. באתר נוצר קישור לעיצוב'); return; }
    if (sharing) return; sharing = true;
    var v = cur(), sides = done(), items = {}, logos = {};
    sides.forEach(function (s) { items[s] = JSON.parse(JSON.stringify(S.items[s])); });
    $('sheetin').innerHTML = '<h2>קישור לעיצוב</h2><p class="hint" style="text-align:start">מכינים את הקישור…</p>';
    Promise.all(sides.filter(function (s) { return S.items[s].type === 'logo'; }).map(function (s) { // the logo goes up now, as when adding to the cart
      var x = S.items[s], L = LOGOS[x.logoId], cl = x.clean !== false && !!L.clean;
      return uploadLogo(x).then(function (t) { logos[x.logoId] = { tok: t, w: cl ? L.cw : L.w, h: cl ? L.ch : L.h }; });
    })).then(function () {
      return sidePNG(v, sides.indexOf(S.side) >= 0 ? S.side : sides[0]).catch(function () { return ''; });
    }).then(function (pv) {
      var fd = new FormData(); fd.append('nonce', CFG.nonce);
      fd.append('design', JSON.stringify({ variant: v.id, shape: v.shape, side: S.side, qty: S.qty, items: items }));
      fd.append('logos', JSON.stringify(logos)); fd.append('page', location.href); if (pv) fd.append('preview', pv);
      return post(CFG.ajax.share, fd);
    }).then(function (d) { sharing = false; showLink(d.url); }).catch(shareFail);
  }
  function showLink(url) {
    var msg = 'עיצבתי ' + P('כובע', 'חולצה') + ' בכתרליון. אפשר לשנות או להזמין:', can = !!navigator.share;
    $('sheetin').innerHTML = '<h2>הקישור מוכן</h2><p class="hint" style="text-align:start">הקישור עובד 90 יום. מי שפותח אותו מקבל עותק משלו: מה שהוא משנה לא משנה את העיצוב שלכם.</p>' +
      '<div class="linkbox" id="linkbox">' + esc(url) + '</div><div class="shotbtns">' + (can ? '<button class="go" id="lsend">לשלוח</button>' : '') +
      '<button class="go' + (can ? ' sec' : '') + '" id="lcopy">להעתיק קישור</button><a class="go sec" href="https://wa.me/?text=' + encodeURIComponent(msg + ' ' + url) + '" target="_blank" rel="noopener">WhatsApp</a></div>';
    $('lcopy').onclick = function () {
      var sel = function () { var r = document.createRange(); r.selectNodeContents($('linkbox')); var w = getSelection(); w.removeAllRanges(); w.addRange(r); toast('מסמנים ומעתיקים'); };
      if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { toast('הקישור הועתק'); }, sel); else sel();
    };
    if (can) $('lsend').onclick = function () { navigator.share({ title: 'העיצוב שלי · כתרליון', text: msg, url: url }).catch(function () {}); };
  }
  /* 16.12 (the owner: "שיהיה ללקוח את האופציה לשמור על העיצובים שלו"; mockups/club-account): "לשמור" keeps the design in the
     customer's account. Not signed in: a code to the email first (no password), then the design is saved */
  var saving = false;
  function designLabel() {
    var v = cur(), words = [];
    done().forEach(function (s) { var x = S.items[s]; if (x.type === 'text' && x.text) words.push('"' + (x.text + (x.text2 ? ' ' + x.text2 : '')).slice(0, 24) + '"'); else if (x.type === 'logo') words.push('לוגו'); else if (x.type === 'gallery') words.push('עיצוב מוכן'); });
    var kind = isShirt() ? P('חולצה', 'חולצה') : (v.shape === 'baseball' ? 'בייסבול' : 'Dad Cap');
    return (words.slice(0, 2).join(' + ') || 'עיצוב') + ' · ' + kind + ' ' + (v.name || '');
  }
  $('saveTop').onclick = function () {
    if (!done().length) { toast(P('בוחרים רקמה קודם, ואז אפשר לשמור', 'בוחרים הדפס קודם, ואז אפשר לשמור')); return; }
    if (!CFG || !CFG.ajax || !CFG.ajax.save) { toast('בהדמיה אין שמירה אמיתית'); return; }
    if (CFG.user) saveDesign(); else loginSheet();
  };
  function loginSheet() {
    $('sheetin').innerHTML = '<h2>לשמור את העיצוב</h2><p class="hint" style="text-align:start">העיצוב נשמר בחשבון שלכם, ובפעם הבאה מזמינים אותו בלחיצה. בלי סיסמה: מקלידים אימייל ומקבלים קוד.</p>' +
      '<input class="lgin" id="lgmail" type="email" placeholder="האימייל שלכם" autocomplete="email" dir="ltr">' +
      '<div id="lgc" hidden><input class="lgin" id="lgcode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="הקוד מהאימייל" dir="ltr"></div>' +
      '<p class="hint lgmsg" id="lgmsg" role="status"></p><button class="go" style="width:100%" id="lggo">שלחו לי קוד</button>';
    $('sheet').hidden = false; setTimeout(function () { $('lgmail').focus(); }, 50);
    var step = 1, busy = false, msg = function (t, ok) { $('lgmsg').textContent = t; $('lgmsg').className = 'hint lgmsg' + (ok ? ' ok' : ''); };
    function go() {
      if (busy) return; var mail = $('lgmail').value.trim(), fd = new FormData(); fd.append('nonce', CFG.nonce); fd.append('email', mail);
      if (!mail) { msg('מקלידים אימייל'); return; }
      busy = true; $('lggo').disabled = true;
      if (step === 1) {
        post(CFG.ajax.loginCode, fd).then(function () { step = 2; $('lgc').hidden = false; $('lggo').textContent = 'כניסה ושמירה'; msg('שלחנו קוד ל-' + mail + '. בדקו גם בספאם.', true); $('lgcode').focus(); })
          .catch(function (e) { msg(e.message); }).then(function () { busy = false; $('lggo').disabled = false; });
      } else {
        fd.append('code', $('lgcode').value);
        post(CFG.ajax.loginVerify, fd).then(function (d) { CFG.nonce = d.nonce; CFG.user = true; saveDesign(); })
          .catch(function (e) { msg(e.message); busy = false; $('lggo').disabled = false; });
      }
    }
    $('lggo').onclick = go;
    $('lgmail').onkeydown = function (e) { if (e.key === 'Enter') go(); };
    $('lgcode').oninput = function () { if (this.value.replace(/\D/g, '').length === 6) go(); };
  }
  function saveDesign() {
    if (saving) return; saving = true;
    var v = cur(), sides = done(), items = {}, logos = {};
    sides.forEach(function (s) { items[s] = JSON.parse(JSON.stringify(S.items[s])); });
    $('sheetin').innerHTML = '<h2>לשמור את העיצוב</h2><p class="hint" style="text-align:start">שומרים…</p>'; $('sheet').hidden = false;
    Promise.all(sides.filter(function (s) { return S.items[s].type === 'logo'; }).map(function (s) {
      var x = S.items[s], L = LOGOS[x.logoId], cl = x.clean !== false && !!L.clean;
      return uploadLogo(x).then(function (t) { logos[x.logoId] = { tok: t, w: cl ? L.cw : L.w, h: cl ? L.ch : L.h }; });
    })).then(function () {
      return sidePNG(v, sides.indexOf(S.side) >= 0 ? S.side : sides[0]).catch(function () { return ''; });
    }).then(function (pv) {
      var fd = new FormData(); fd.append('nonce', CFG.nonce); fd.append('label', designLabel());
      fd.append('design', JSON.stringify({ variant: v.id, shape: v.shape, side: S.side, qty: S.qty, items: items }));
      fd.append('logos', JSON.stringify(logos)); if (pv) fd.append('preview', pv);
      return post(CFG.ajax.save, fd);
    }).then(function (d) {
      saving = false;
      $('sheetin').innerHTML = '<h2>נשמר ✓</h2><p class="hint" style="text-align:start">העיצוב בחשבון שלכם, ב"העיצובים שלי". משם פותחים אותו ומזמינים, גם מטלפון אחר.</p>' +
        '<div class="shotbtns"><button class="go" id="svok">להמשיך לעצב</button><a class="go sec" href="' + esc(d.url || CFG.designsUrl) + '" target="_top">העיצובים שלי</a></div>';
      $('svok').onclick = closeSheet;
    }).catch(function (e) {
      saving = false;
      if (/להיכנס לחשבון/.test(e.message || '')) { CFG.user = false; loginSheet(); return; }
      var m = e && e.message && /[֐-׿]/.test(e.message) && e.message.indexOf('לסל') < 0 ? e.message : 'לא הצלחנו לשמור. נסו שוב.';
      $('sheetin').innerHTML = '<h2>לשמור את העיצוב</h2><p class="hint" style="text-align:start">' + esc(m) + '</p><button class="go" style="width:100%" id="closesheet">סגירה</button>'; $('closesheet').onclick = closeSheet;
    });
  }
  /* opening a link: the design as it was saved, the opener's own copy (the logo is copied on the server to an upload of their own) */
  function blobToData(b) { return new Promise(function (ok, no) { var r = new FileReader(); r.onload = function () { ok(r.result); }; r.onerror = no; r.readAsDataURL(b); }); }
  function loadShared(id) {
    var fd = new FormData(); fd.append('id', id);
    fetch(CFG.ajax.shared, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return null; }); }).then(function (j) {
      if (!j || !j.success) throw new Error((j && j.data && j.data.message) || 'לא הצלחנו לפתוח את הקישור');
      var d = j.data.d || {}, L = j.data.logos || {}; openedMine = !!j.data.mine;
      if (!VAR.some(function (v) { return v.id === d.variant; })) throw new Error(P('הכובע', 'החולצה') + ' מהקישור כבר לא במלאי. אפשר לבחור אחר ולעצב מחדש');
      return Promise.all(Object.keys(L).map(function (k) {
        return fetch(L[k].url).then(function (r) { return r.blob(); }).then(blobToData).then(function (u) { LOGOS[k] = { orig: u, w: L[k].w || 600, h: L[k].h || 600, tokOrig: L[k].tok }; });
      })).then(function () { return d; });
    }).then(function (d) {
      var v = VAR.find(function (q) { return q.id === d.variant; }), items = {};
      Object.keys(d.items || {}).forEach(function (s) { var x = d.items[s]; if (!x || typeof x !== 'object') return; if (x.type === 'logo') { if (!LOGOS[x.logoId]) return; x.clean = false; } items[s] = x; });
      S.variant = v.id; S.shape = v.shape; S.capTab = v.shape;
      S.qty = Math.max(1, Math.min(+d.qty || 1, (CFG && CFG.maxQty) || 99)); S.items = items;
      syncSides(); Object.keys(S.items).forEach(function (s) { if (SIDES.indexOf(s) < 0) delete S.items[s]; });
      S.side = S.items[d.side] ? d.side : (done()[0] || SIDES[0]);
      stepI = STEPS.indexOf('view'); stack = []; addedSnap = null; hist.length = 0; commit(); persistLogos(); render(true);
      sharedBanner();
    }).catch(function (e) { toast(e && e.message ? e.message : 'לא הצלחנו לפתוח את הקישור'); });
  }
  /* 16.12 ("להזמין שוב מהזמנה קודמת"): ?o=<order item> opens a design as it was ordered. The order keeps sizes in cm and the
     font's id; here they become the tool's own (the scale is found by halving until the width in cm matches) */
  function loadOrder(iid) {
    var fd = new FormData(); fd.append('item', iid); fd.append('nonce', CFG.nonce);
    fetch(CFG.ajax.orderDesign, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return null; }); }).then(function (j) {
      if (!j || !j.success) throw new Error((j && j.data && j.data.message) || 'לא הצלחנו לפתוח את ההזמנה');
      var L = j.data.logos || {};
      return Promise.all(Object.keys(L).map(function (k) {
        return fetch(L[k].url).then(function (r) { return r.blob(); }).then(blobToData).then(function (u) { LOGOS[k] = { orig: u, w: L[k].w || 600, h: L[k].h || 600, tokOrig: L[k].tok }; });
      })).then(function () { return j.data; });
    }).then(function (data) {
      var d = data.d || {}, v = null, size = null;
      if (d.product) { // a shirt: the order keeps the size's variation
        VAR.forEach(function (q) { if (v || q.shape !== d.product || !q.sizes) return; Object.keys(q.sizes).forEach(function (k) { if (+q.sizes[k] === +d.variation) { v = q; size = k; } }); });
      } else v = VAR.find(function (q) { return q.id === +d.variation; });
      if (!v) throw new Error((d.product ? 'הצבע או המידה' : 'הכובע') + ' מההזמנה כבר לא במלאי. אפשר לבחור צבע אחר ולעצב שוב');
      S.variant = v.id; S.shape = v.shape; S.capTab = v.shape; S.size = size && v.stock && v.stock[size] ? size : null;
      S.items = {}; syncSides();
      Object.keys(d.items || {}).forEach(function (s) {
        var o = d.items[s]; if (!o || SIDES.indexOf(s) < 0) return;
        var x = newItem(o.type); x.thread = o.thread || x.thread; x.dx = +o.dx || 0; x.dy = +o.dy || 0; x.rot = +o.rot || 0;
        if (o.type === 'text') { x.text = o.text || ''; x.text2 = o.text2 || ''; x.font = Math.max(0, FONT_IDS.indexOf(o.font)); x.arc = +o.arc || 0; }
        else if (o.type === 'gallery') x.id = String(o.id);
        else if (o.type === 'logo') { if (!LOGOS[o.logoId]) return; x.logoId = o.logoId; x.clean = false; }
        else return;
        var G = geo(v, s), want = +o.w || 0, lo = 0.05, hi = 3;
        if (want > 0) for (var i = 0; i < 30; i++) { x.scale = (lo + hi) / 2; var z = sizeOf(x, G); if (!z) break; if (z.w / G.k < want) lo = x.scale; else hi = x.scale; }
        S.items[s] = x;
      });
      if (!done().length) throw new Error('לא הצלחנו לפתוח את העיצוב מההזמנה. אפשר לעצב שוב, או לכתוב לנו ב-WhatsApp');
      S.qty = Math.max(1, Math.min(+data.qty || 1, (CFG && CFG.maxQty) || 99));
      S.side = done()[0]; stepI = STEPS.indexOf('view'); stack = []; addedSnap = null; hist.length = 0; commit(); persistLogos(); render(true);
      openedMine = 'order'; sharedBanner();
    }).catch(function (e) { toast(e && e.message ? e.message : 'לא הצלחנו לפתוח את ההזמנה', 5000); });
  }
  var openedMine = false;
  function sharedBanner() {
    var b = document.createElement('div'); b.className = 'shbanner'; b.setAttribute('role', 'status');
    b.innerHTML = (openedMine === 'order' ? '<i>✓</i><span><b>ההזמנה הקודמת שלכם</b>אפשר לשנות, או להוסיף לסל כמו שהיא</span>' : openedMine ? '<i>✓</i><span><b>העיצוב השמור שלכם</b>אפשר לשנות, או להוסיף לסל כמו שהוא</span>' : '<i>✓</i><span><b>קיבלתם עיצוב</b>אפשר לשנות כל דבר, או להוסיף לסל כמו שהוא</span>') + '<button type="button" aria-label="סגירה">✕</button>';
    var br = document.querySelector('.brand'); b.style.top = ((br && !document.documentElement.classList.contains('embed') ? br.getBoundingClientRect().bottom : 0) + 8) + 'px';
    document.body.appendChild(b); var off = function () { b.remove(); }; b.querySelector('button').onclick = off; setTimeout(off, 9000);
  }
  function shotSheet() {
    $('sheetin').innerHTML = '<h2>תמונה של העיצוב</h2><p class="hint" id="shotwait" style="text-align:start">מכינים את התמונה…</p>';
    $('sheet').hidden = false;
    designPicture().then(function (blob) {
      var url = URL.createObjectURL(blob), file = new File([blob], 'keterlion-design.png', { type: 'image/png' });
      var canShare = !!(navigator.canShare && navigator.canShare({ files: [file] }));
      $('sheetin').innerHTML = '<h2>תמונה של העיצוב</h2><img class="shot" src="' + url + '" alt="' + P('העיצוב על הכובע', 'העיצוב על החולצה') + '">' +
        '<div class="shotbtns">' + (canShare ? '<button class="go" id="shotsend">לשלוח</button>' : '') + '<button class="go' + (canShare ? ' sec' : '') + '" id="shotsave">לשמור תמונה</button>' + (canShare ? '' : '<button class="go sec" id="closesheet">סגירה</button>') + '</div>';
      if ($('closesheet')) $('closesheet').onclick = closeSheet;
      $('shotsave').onclick = function () { var a = document.createElement('a'); a.href = url; a.download = 'keterlion-design.png'; document.body.appendChild(a); a.click(); a.remove(); };
      if (canShare) $('shotsend').onclick = function () { navigator.share({ files: [file], title: 'העיצוב שלי · כתרליון' }).catch(function () {}); };
    }).catch(function () { $('sheetin').innerHTML = '<h2>תמונה של העיצוב</h2><p class="hint">לא הצלחנו להכין תמונה. נסו שוב.</p><button class="go" style="width:100%" id="closesheet">סגירה</button>'; $('closesheet').onclick = closeSheet; });
  }
  function toast(t, ms) { var d = document.createElement('div'); d.className = 'toast'; d.textContent = t; document.body.appendChild(d); setTimeout(function () { d.remove(); }, ms || 2600); }

  /* on the cap: one finger moves the design, the corner circle resizes and turns it, two fingers do both */
  var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  var drag = null, pts = {}, pinch = null, edge = false;
  // 3.12 (the owner: "strange, I can't make the letter any bigger"): a text starts with letters up to 2.4 cm, but may grow until it fills
  // the embroidery area (one letter up to its full height); book designs and logos already fill it at 1
  // a book design starts at the size set for it in Zakeke (the owner, 15.12.2026; mm in gallery.json from the Zakeke export of 9.11)
  // the scale is a share of the largest size that fits the area, so the width in cm is mm / 10. Without a size: half, as before
  function galScale(id, G) {
    var g = GAL.find(function (q) { return q.id === id; }); if (!g || !g.mm || !G) return 0.5;
    var fitW = Math.min(G.maxW, G.maxH * g.vb[2] / g.vb[3]);
    return Math.max(0.12, Math.min(1, g.mm[0] / 10 / fitW));
  }
  function clampScale(s) {
    var x = it(), G = geo(cur(), S.side), top = 1;
    if (x && x.type === 'text') { var save = x.scale; x.scale = 1; var sz = sizeOf(x, G); x.scale = save; if (sz) { var b = turned(x, sz); top = Math.max(1, Math.min(G.maxW * G.k / b.w, G.maxH * G.k / b.h)); } }
    return Math.max(x && x.type === 'gallery' ? 0.12 : 0.25, Math.min(top, s)); // a book design may start small (its Zakeke size), so it can be made that small again
  }
  function ang(ax, ay, bx, by) { return Math.atan2(by - ay, bx - ax) * 180 / Math.PI; }
  // the arrows and the label (back to the place being designed); a sideways swipe where nothing can be moved turns the cap
  var swipe = null;
  $('preview').addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-vstep],[data-vback]'); if (!b) return;
    if (b.dataset.vstep) turnView(+b.dataset.vstep); else goSide(viewSide);
  });
  /* turning the cap = working on that place, at once (3.12, the owner: "why not let them design straight away, without asking?").
     A place with a design stays on the same kind of screen (from "what to embroider" back to the last one used: size and position
     by default); an empty place opens "what to embroider" for it. Before the first design this is the same as picking the place. */
  /* the four sides as thumbnails on top (3.12, the mockup's look): the side shown is underlined, a gold dot marks a side with a
     design, a tap works on that side (as turning the cap). Drawn when the design is saved, not on every move */
  function renderThumbs() {
    var t = $('thumbs'), v = cur(); if (!t || !v) return;
    t.innerHTML = SIDES.map(function (s) { return '<button type="button" class="' + (s === S.side ? 'on' : '') + '" data-tside="' + s + '" aria-label="' + LABEL[s] + '">' + capSVG(v, s, filled(S.items[s]) ? S.items[s] : null) + (filled(S.items[s]) ? '<i></i>' : '') + '</button>'; }).join('');
  }
  // ✕ on the design: the design on this place of the cap goes, and the screen asks what to embroider there
  function delSide() {
    if (!S.items[S.side]) return;
    stack.push({ step: STEPS[stepI], side: S.side }); delete S.items[S.side]; sel = false;
    stepI = STEPS.indexOf('view'); lastScreen = ''; render(true); toast(P('הרקמה ' + ON[S.side] + ' נמחקה · ↶ ביטול מחזיר אותה', 'ההדפס ' + ON[S.side] + ' נמחק · ↶ ביטול מחזיר אותו'));
  }
  var editStep = 'place';
  function goSide(s, push) {
    if (!s) return;
    var st = STEPS[stepI], had = filled(S.items[s]), t;
    if (['design', 'thread', 'place'].indexOf(st) >= 0) editStep = st;
    if (push) stack.push({ step: st, side: S.side });
    viewSide = null; S.side = s; sel = false;
    if (st === 'view' || st === 'cap' || st === 'sum') t = st; // the cap alone, the cap sheet and the order stay as they are
    else if (!had) t = 'type';
    else if (st === 'type') t = editStep;
    else t = st;
    if (t === 'thread' && !needThread()) t = 'place';
    if (t === 'design' && !it()) t = 'type';
    var same = STEPS[stepI] === t; stepI = STEPS.indexOf(t);
    if (!same) lastScreen = '';
    render(true); if (!same) $('tiles').scrollTop = 0;
  }
  $('preview').addEventListener('pointerup', function (e) {
    if (!swipe) return; var dx = e.clientX - swipe.x, dy = e.clientY - swipe.y; swipe = null;
    // a tap on the cap after "סיום": on an empty place it embroiders there, on the design it opens it again
    if (Math.abs(dx) < 10 && Math.abs(dy) < 10 && STEPS[stepI] === 'view' && !(e.target.closest && e.target.closest('.vnav'))) {
      if (!filled(it())) show('type'); else if (overDesign(e)) { S.tab = 'text'; show('design'); }
      return;
    }
    if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.5) turnView(dx < 0 ? 1 : -1); // right to left: a swipe to the left shows the next place
  });
  $('preview').addEventListener('pointerdown', function (e) {
    if (e.target.closest && e.target.closest('.vnav,[data-vback]')) return;
    if (e.target.closest && e.target.closest('.hdel')) { e.preventDefault(); delSide(); return; }
    if (!editable()) { swipe = { x: e.clientX, y: e.clientY }; return; }
    e.preventDefault(); pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var x = it(), ids = Object.keys(pts);
    if (ids.length === 2) {
      showSel(); var a = pts[ids[0]], b = pts[ids[1]]; pinch = { d: Math.hypot(a.x - b.x, a.y - b.y) || 1, s: x.scale || 0.72, a: ang(a.x, a.y, b.x, b.y), r: x.rot || 0 }; drag = null; return;
    }
    var svg = $('preview').querySelector('svg'), m = svg && svg.getScreenCTM(); if (!m) return;
    var G = geo(cur(), S.side), cx = (G.cx + (x.dx || 0) * G.k) * m.a + m.e, cy = (G.cy + (x.dy || 0) * G.k) * m.d + m.f;
    var mode = e.target.closest && e.target.closest('.handle') ? 'both' : 'move';
    showSel();
    drag = { mode: mode, x: e.clientX, y: e.clientY, dx: x.dx || 0, dy: x.dy || 0, s: x.scale || 0.72, r: x.rot || 0, k: G.k * m.a, cx: cx, cy: cy, d0: Math.hypot(e.clientX - cx, e.clientY - cy) || 1, a0: ang(cx, cy, e.clientX, e.clientY) };
    drawPreview(false);
  });
  window.addEventListener('pointermove', function (e) {
    if (!editable() || !pts[e.pointerId]) return;
    pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var x = it(), G = geo(cur(), S.side), ids = Object.keys(pts);
    if (pinch && ids.length >= 2) {
      var a = pts[ids[0]], b = pts[ids[1]];
      x.scale = clampScale(pinch.s * (Math.hypot(a.x - b.x, a.y - b.y) || 1) / pinch.d); /* size only: no turning on the cap (3.12) */
      fitInside(x, G); drawPreview(false); return;
    }
    if (!drag) return;
    if (drag.mode === 'both') { x.scale = clampScale(drag.s * Math.hypot(e.clientX - drag.cx, e.clientY - drag.cy) / drag.d0); }
    else {
      var wx = drag.dx + (e.clientX - drag.x) / drag.k, wy = drag.dy + (e.clientY - drag.y) / drag.k, rm = room(x, G);
      edge = Math.abs(wy) > rm.y + 0.05 || Math.abs(wx) > rm.x + 0.05;
      x.dx = wx; x.dy = wy; x.pos = 'free';
    }
    fitInside(x, G); drawPreview(false);
  });
  function up(e) {
    if ((drag || pinch) && !S.touched) { S.touched = true; }
    edge = false; var had = !!(drag || pinch); delete pts[e.pointerId]; if (Object.keys(pts).length < 2) pinch = null; if (!Object.keys(pts).length) drag = null;
    if (had && !drag && !pinch) { drawPreview(false); hideSelLater(); bindSmall(); commit(); }
  }
  window.addEventListener('pointerup', up); window.addEventListener('pointercancel', up);
  /* a computer (1.12, the owner: "on the computer there is no way to resize the logo from the start"): hovering the design
     shows the frame and the corner circle at once, and the mouse wheel over it resizes it */
  $('preview').addEventListener('pointermove', function (e) {
    if (e.pointerType !== 'mouse' || drag || pinch || !editable() || !e.target.closest) return;
    var over = !!e.target.closest('.handle') || overDesign(e); // the whole box of the design, not only its lines
    if (over && !sel) { showSel(); drawPreview(false); }
    else if (over) clearTimeout(selT);
    else if (sel && !placing()) hideSelLater();
  });
  function overDesign(e) { // is the pointer inside the design's (turned) box, with a small margin?
    var x = it(), svg = $('preview').querySelector('svg'), m = svg && svg.getScreenCTM(); if (!x || !m) return false;
    var G = geo(cur(), S.side), sz = sizeOf(x, G); if (!sz) return false;
    var px = (e.clientX - m.e) / m.a, py = (e.clientY - m.f) / m.d, cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k;
    var a = -(x.rot || 0) * Math.PI / 180, ux = (px - cx) * Math.cos(a) - (py - cy) * Math.sin(a), uy = (px - cx) * Math.sin(a) + (py - cy) * Math.cos(a), pad = 0.4 * G.k;
    return Math.abs(ux) <= sz.w / 2 + pad && Math.abs(uy) <= sz.h / 2 + pad;
  }
  $('preview').addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse' && sel && !drag) hideSelLater(); });
  var wheelT = 0;
  ['gesturestart', 'gesturechange'].forEach(function (t) { document.addEventListener(t, function (e) { e.preventDefault(); }, { passive: false }); }); // Safari: no page zoom (the cap has its own pinch)
  $('preview').addEventListener('wheel', function (e) {
    if (!editable()) return;
    e.preventDefault();
    var x = it(), G = geo(cur(), S.side);
    x.scale = clampScale((x.scale || 0.72) * Math.exp(-e.deltaY * 0.0015)); x.pos = 'free'; S.touched = true;
    showSel(); fitInside(x, G); drawPreview(false); hideSelLater();
    clearTimeout(wheelT); wheelT = setTimeout(function () { bindSmall(); commit(); }, 400);
  }, { passive: false });
  $('preview').style.touchAction = 'none';

  /* inside the custom-design page (3.12): the page draws its two sliders from the tool's own lists and loads a tapped cap here */
  window.klsTiles = function () {
    var fam = {}, txt = ''; // the page itself has only Heebo: the fonts of the caps shown, only their letters
    quickPicks().forEach(function (p) { if (p.item.type !== 'text') return; var fo = FONTS[p.item.font]; fam[fo.css.split(',')[0].replace(/'/g, '')] = fo.w; txt += p.item.text + p.item.text2; });
    var stam = !!fam['Stam Ashkenaz CLM']; delete fam['Stam Ashkenaz CLM'];
    return {
      stam: stam, fonts: 'https://fonts.googleapis.com/css2?' + Object.keys(fam).map(function (k) { return 'family=' + k.replace(/ /g, '+') + ':wght@' + fam[k]; }).join('&') + '&text=' + encodeURIComponent(txt.split('').filter(function (c, i, a) { return a.indexOf(c) === i; }).join('')) + '&display=swap',
      real: quickPicks().map(function (p) { return { html: capSVG(p.v, 'front', p.item), title: p.title, sub: p.v.name }; }),
      ideas: bookIdeas().map(function (p) { return { html: ideaArt(p), title: p.title, sub: p.v.name, cat: p.g.c }; }),
      cats: CATS.slice(), total: GAL.length
    };
  };
  window.klsLoad = function (kind, i) {
    var p = kind === 'real' ? quickPicks()[i] : bookIdeas()[i]; if (!p) return;
    closeSheet(); stack = []; S.side = 'front'; sel = false;
    if (isShirt()) S.items = {}; setVariant(p.v.id); S.capTab = p.v.shape; S.items.front = JSON.parse(JSON.stringify(p.item)); S.capChosen = true; // a ready cap from a shirt starts clean
    stepI = STEPS.indexOf('view'); render(true);
    toast('אפשר לשנות כל דבר: לוחצים על העיצוב');
  };
  /* "רעיונות" on the cap (the mockup's ☺): caps designed here and ready caps from the book, in a sheet; a tap loads one */
  $('ideasTop').onclick = function () {
    var ideas = bookIdeas();
    $('sheetin').innerHTML = '<h2>רעיונות</h2>' +
      '<div class="qhead">כובעים שעיצבו אצלנו <small>עיצובים אמיתיים של לקוחות · לוחצים ומתחילים מהם</small></div><div class="quick">' + quickPicks().map(function (p, i) {
        return '<button class="qt" data-quick="' + i + '"><span class="img">' + capSVG(p.v, 'front', p.item) + '</span><b>' + esc(p.title) + '</b><small>' + esc(p.v.name) + '</small></button>';
      }).join('') + '</div>' +
      '<div class="qhead">מספר הרקמות <small>' + ideas.length + ' כובעים מוכנים · לוחצים ומשנים מה שרוצים</small></div><div class="quick">' + ideas.map(function (p, i) {
        return '<button class="qt" data-idea="' + i + '"><span class="img idea">' + ideaArt(p) + '</span><b>' + esc(p.title) + '</b><small>' + esc(p.v.name) + '</small></button>';
      }).join('') + '</div><button class="go sec" style="width:100%;margin-top:14px" id="closesheet">סגירה</button>';
    $('sheet').hidden = false; $('closesheet').onclick = closeSheet;
    $('sheetin').querySelectorAll('[data-quick]').forEach(function (b) { b.onclick = function () { window.klsLoad('real', +b.dataset.quick); }; });
    $('sheetin').querySelectorAll('[data-idea]').forEach(function (b) { b.onclick = function () { window.klsLoad('idea', +b.dataset.idea); }; });
  };
  // the sheet's height, so the cap stays in the free space above it
  if (window.ResizeObserver) new ResizeObserver(function () {
    var sp = $('sheetp'), hgt = getComputedStyle(sp).position === 'absolute' && getComputedStyle(sp).display !== 'none' ? sp.offsetHeight : 0;
    $('app').style.setProperty('--sh', hgt + 'px');
    if (M && hgt !== lastSh) { lastSh = hgt; drawPreview(false); } // the handles are drawn to the cap's new size
  }).observe($('sheetp'));
  var lastSh = -1;
  /* the brand bar: "back to the site" goes to the page the customer came from on this site (else the home page), the logo to
     the home page, the bag to the cart with the number of items. On the site the plugin sends the addresses and the logo files */
  function setupBrand() {
    if (CFG && CFG.embed) { document.documentElement.classList.add('embed'); return; } // inside the custom-design page: the site's header is right above, no brand bar
    var home = (CFG && CFG.home) || '../../', ref = '';
    try { var r = document.referrer && new URL(document.referrer); if (r && r.origin === location.origin && (r.pathname + r.search) !== (location.pathname + location.search)) ref = r.href; } catch (e) {} // the custom-design page is /studio/ too, without ?kiosk
    ref = ref.replace(/[?&]embed=1$/, '').replace(/([?&])embed=1&/, '$1'); // came from the start inside the page: back to the page itself
    $('bexit').href = ref || home; $('blogo').href = home; $('bcart').href = (CFG && CFG.cart) || home;
    if (CFG && CFG.lion) { $('blion').src = CFG.lion; $('blion').hidden = false; }
    if (CFG && CFG.mark) { $('bmark').src = CFG.mark; $('bmark').hidden = false; document.querySelector('.btxt').hidden = true; }
    var c = CFG && +CFG.cartCount; if (c) { $('bcount').textContent = c; $('bcount').hidden = false; }
    // the site's menu and running strip (7.12), shown from 900 px, as in the site's header
    if (CFG && CFG.nav) CFG.nav.forEach(function (n) { var a = document.createElement('a'); a.href = n.u; a.textContent = n.t; if (n.on) a.setAttribute('aria-current', 'page'); $('bnav').appendChild(a); });
    if (CFG && CFG.strip) $('bstrip').textContent = CFG.strip;
  }
  /* ---------- load ---------- */
  Promise.all([fetch(BASE + 'data/cap-model.json?v=' + (window.KLS_VER || Date.now())).then(function (r) { return r.json(); }), fetch(BASE + 'data/gallery.json?v=' + (window.KLS_VER || Date.now())).then(function (r) { return r.json(); })]).then(function (d) {
    M = d[0];
    VAR = M.variants.map(function (v) { return { id: v.id, shape: v.shape, slug: v.slug, name: v.name, hex: v.hex, front: v.front, vb: v.vb, ppcm: v.ppcm, c: v.c }; });
    if (CFG) { // on the site: only caps that are on sale and in stock, at their live price
      VAR = VAR.filter(function (v) { var c = CFG.caps[v.id]; return c && c.stock; });
      VAR.forEach(function (v) { v.price = +CFG.caps[v.id].price; });
      Object.keys(PRICE).forEach(function (k) { var p = VAR.filter(function (v) { return v.shape === k; }).map(function (v) { return v.price; }); if (p.length) PRICE[k] = Math.min.apply(null, p); });
      M.shapes = Object.keys(M.shapes).reduce(function (o, k) { if (VAR.some(function (v) { return v.shape === k; })) o[k] = M.shapes[k]; return o; }, {});
    }
    VAR = VAR.concat(shirtVars()); Object.keys(GARM).forEach(function (g) { var p = VAR.filter(function (v) { return v.shape === g; }); if (p.length) { M.shapes[g] = GARM[g].shape; PRICE[g] = Math.min.apply(null, p.map(function (v) { return v.price; })); } }); // the shirt, after the caps
    GAL = d[1].map(function (g) { var m = g.s.match(/viewBox="([^"]+)"/), vb = m ? m[1].trim().split(/[\s,]+/).map(Number) : [0, 0, 100, 100]; var parts = g.n.split(/\s+-\s+/), heb = parts.find(function (x) { return /[֐-׿]/.test(x); }); return { id: String(g.id), c: g.c, m: g.m, s: g.s, vb: vb, dw: g.dw || 0, mm: g.mm || null, short: (heb || parts[0]).replace(/\s*\d+(\.\d+)?\s*cm$/i, '').trim() }; });
    GAL.forEach(function (g) { if (CATS.indexOf(g.c) < 0) CATS.push(g.c); });
    S.variant = (VAR.find(function (v) { return v.shape === 'dad' && v.slug.indexOf('שחור') === 0; }) || VAR[0]).id;
    var back = restore();
    if (CFG && CFG.embed) { stepI = STEPS.indexOf('view'); stack = []; } // inside the page: always the start (the next step goes full screen)
    setupBrand(); $('loading').remove(); render(); window.klsReady = true;
    // ?d=7Hk2pQ: a design link (7.12). The design opens as saved; the address becomes the tool's own, so a reload keeps the opener's changes
    var dm = location.search.match(/[?&]d=([A-Za-z0-9]{6})(?:&|$)/);
    if (dm && CFG && CFG.ajax && CFG.ajax.shared) { loadShared(dm[1]); if (history.replaceState) history.replaceState(null, '', location.pathname + '?kiosk=1'); }
    var om = location.search.match(/[?&]o=(\d{1,12})(?:&|$)/); // ordering again (16.12)
    if (om && CFG && CFG.ajax && CFG.ajax.orderDesign) { loadOrder(om[1]); if (history.replaceState) history.replaceState(null, '', location.pathname + '?kiosk=1'); }
    if (DESK.addEventListener) DESK.addEventListener('change', function () { render(false); }); // the window made wider or narrower
    // ?start=real-2 / ?start=idea-5: opened from a cap on the custom-design page, that cap is loaded at once (3.12)
    // ?make=shirt: opened from the shirt on the custom-design page, the shirt at once
    // ?make=sweat / ?make=ls: the sweatshirt or the long sleeve (15.12)
    var mk = (location.search.match(/[?&]make=(shirt|sweat|ls)(?:&|$)/) || [])[1];
    if (mk && PRICE[mk] && cur().shape !== mk) { var sv = VAR.find(function (v) { return v.shape === mk && v.slug === 'white'; }) || VAR.find(function (v) { return v.shape === mk; }); setVariant(sv.id); S.capTab = mk; render(true); }
    // ?make=cap: the cap on the custom-design page opens a cap, also after a shirt was designed here (UX review 6.12: it reopened the shirt)
    if (/[?&]make=cap/.test(location.search) && isShirt()) { var cv = VAR.find(function (v) { return v.shape === 'dad' && v.slug.indexOf('שחור') === 0; }) || VAR.find(function (v) { return !isShirt(v); }); setVariant(cv.id); S.capTab = cv.shape; render(true); }
    // ?v=22565 (&size=M): opened from the custom-design page's block (15.12), with the product, colour and size chosen there
    var pv = +((location.search.match(/[?&]v=(\d+)(?:&|$)/) || [])[1]), pz = (location.search.match(/[?&]size=([A-Za-z0-9]+)(?:&|$)/) || [])[1];
    var tv = pv && VAR.find(function (v) { return v.id === pv; });
    if (tv) { if (tv.id !== S.variant) setVariant(tv.id); S.capTab = tv.shape; S.capChosen = true; if (pz && isShirt(tv) && tv.stock[pz]) S.size = pz; render(true); }
    // ?book=88437-2149 (with ?v=22596): from a ready cap's page, "the same embroidery on another cap" (22.12): that book design on the front, in that thread
    var bk = location.search.match(/[?&]book=(\d+)-?(\d*)(?:&|$)/);
    if (bk && GAL.some(function (g) { return g.id === bk[1]; })) {
      if (isShirt()) { var bv = VAR.find(function (v) { return v.shape === 'dad' && v.slug.indexOf('שחור') === 0; }); if (bv) setVariant(bv.id); }
      closeSheet(); stack = []; S.side = 'front'; sel = false;
      var bo = newItem('gallery'); bo.id = bk[1]; if (bk[2]) bo.thread = bk[2]; bo.scale = galScale(bk[1], geo(cur(), 'front'));
      S.items = { front: bo }; S.capChosen = true; S.capTab = cur().shape; stepI = STEPS.indexOf('view'); render(true);
      if (history.replaceState) { var bq = new URLSearchParams(location.search); bq.delete('book'); bq = bq.toString(); history.replaceState(null, '', location.pathname + (bq ? '?' + bq : '')); }
    }
    // the link did its work: a reload keeps what the customer chose since (a shirt or a cap), not the link's product
    if (/[?&](make|v|size)=/.test(location.search) && history.replaceState) { var qs = new URLSearchParams(location.search); ['make', 'v', 'size'].forEach(function (k) { qs.delete(k); }); qs = qs.toString(); history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '')); }
    var st = (location.search.match(/[?&]start=(real|idea)-(\d+)/) || []); if (st[1]) { window.klsLoad(st[1], +st[2]); if (history.replaceState) history.replaceState(null, '', location.pathname + location.search.replace(/[?&]start=[^&]*/, '').replace(/^&/, '?')); }
    if (back && done().length) toast('המשכנו מאיפה שעצרתם');
  }).catch(function () { if ($('loading')) $('loading').textContent = 'לא הצלחנו לטעון. נסו לרענן.'; else toast('משהו השתבש. נסו לרענן את הדף.'); });
})();
</script>
KLSKIOSK;
}

/** The site header's main menu (top level only, without "my account"), for the tool's own header. Menu name: KL 2026 – ראשי. */
function kls_site_nav() {
	$menu = wp_get_nav_menu_object( apply_filters( 'kls_nav_menu', 'KL 2026 – ראשי' ) );
	$items = $menu ? wp_get_nav_menu_items( $menu->term_id ) : array();
	$here  = untrailingslashit( (string) get_permalink() );
	$acct  = function_exists( 'wc_get_page_permalink' ) ? untrailingslashit( wc_get_page_permalink( 'myaccount' ) ) : '';
	$out   = array();
	foreach ( (array) $items as $it ) {
		$url = untrailingslashit( (string) $it->url );
		if ( (int) $it->menu_item_parent || ! $url || $url === $acct ) {
			continue;
		}
		$out[] = array( 't' => wp_strip_all_tags( $it->title ), 'u' => $it->url, 'on' => $url === $here );
	}
	return $out;
}
