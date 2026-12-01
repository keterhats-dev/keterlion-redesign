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

add_action( 'wp_enqueue_scripts', function () {
	if ( kls_is_studio_page() ) {
		kls_enqueue();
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

function kls_shortcode() {
	if ( ! function_exists( 'WC' ) ) {
		return '';
	}
	kls_enqueue();
	$json = wp_json_encode( kls_front_config(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
	return '<div id="kl-studio" class="kls"><noscript>כדי לעצב כובע צריך להפעיל JavaScript בדפדפן.</noscript></div>'
		. '<script type="application/json" id="kls-config">' . $json . '</script>';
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

/** Keep the studio page out of page caches: the config carries live prices, stock and a nonce. */
add_action( 'template_redirect', function () {
	if ( kls_is_studio_page() ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'kl-studio page' );
	}
} );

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
	// PROTOTYPE (1.12.2026): the "kiosk" studio, for the owner to try on a phone at /studio/?kiosk. Remove after the decision.
	if ( isset( $_GET['kiosk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'kl-studio kiosk prototype' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo str_replace( '<meta charset="utf-8">', '<meta charset="utf-8"><script>window.KLS_BASE=' . wp_json_encode( KLS_URL . 'assets/' ) . ';</script>', kls_kiosk_prototype_html() ); // phpcs:ignore
		exit;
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

/** PROTOTYPE (1.12.2026): the kiosk studio page (mockups/studio-kiosk/index.html), served at /studio/?kiosk. */
function kls_kiosk_prototype_html() {
	return <<<'KLSKIOSK'
<!doctype html>
<html lang="he" dir="rtl">
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>עיצוב אישי לכובעים – קיוסק</title>
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Heebo:wght@400;500;600;700;800;900&family=Arimo:wght@700&family=Frank+Ruhl+Libre:wght@700;900&family=David+Libre:wght@700&family=Assistant:wght@700&family=Noto+Sans+Hebrew:wght@700&family=Suez+One&family=Secular+One&family=Rubik:wght@700&family=Bellefair&family=Playpen+Sans+Hebrew:wght@700&family=Archivo:wght@800&family=Tinos:wght@700&family=Anton&family=Arvo:wght@700&display=swap">
<style>
/* KIOSK prototype (1.12.2026, the owner: "it should feel like McDonald's on a touch screen where you order a custom cap").
   One question per screen · big picture tiles · one tap chooses · a big button moves on · "my order" always in view.
   No swiping, no dragging needed. */
:root{--black:#171717;--white:#fff;--gold:#AE8E42;--grey:#6B6B69;--edge:#E7E4DD;--soft:#F5F4F1;color-scheme:light}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{height:100%;margin:0;background:var(--white);color:var(--black);font-family:'Heebo',system-ui,sans-serif;direction:rtl;overflow:hidden;overscroll-behavior:none}
button,input{font:inherit;color:inherit}
button{cursor:pointer}
[hidden]{display:none!important}
.app{position:fixed;inset:0;display:flex;flex-direction:column;padding-bottom:env(safe-area-inset-bottom,0px)}
/* header: back · step · my order */
.top{flex:none;display:flex;align-items:center;gap:8px;height:54px;padding:0 10px;padding-top:env(safe-area-inset-top,0px)}
.ib{width:42px;height:42px;border:0;background:var(--soft);border-radius:50%;display:grid;place-items:center;flex:none}
.ib:disabled{visibility:hidden}
.steps{flex:1;display:flex;gap:4px;justify-content:center}
.steps i{flex:1;max-width:34px;height:4px;border-radius:4px;background:var(--edge)}
.steps i.on{background:var(--black)}
.order{flex:none;border:0;background:var(--black);color:var(--white);border-radius:999px;height:42px;padding:0 14px;display:flex;align-items:center;gap:8px;font-weight:700;font-size:15px}
.order small{font-weight:400;font-size:12px;opacity:.75}
/* the cap: always in view, the live result of every tap */
.preview{flex:none;position:relative;height:30vh;min-height:170px;max-height:300px;display:flex;justify-content:center}
.preview svg{height:100%;aspect-ratio:1;display:block}
.preview svg>image{mix-blend-mode:multiply}
.ptag{position:absolute;bottom:2px;left:50%;transform:translateX(-50%);font-size:12px;color:var(--grey);white-space:nowrap;background:rgba(255,255,255,.9);padding:2px 10px;border-radius:999px}
.pop{animation:pop .25s ease-out both;transform-box:fill-box;transform-origin:center}
@keyframes pop{from{opacity:0;transform:scale(.85)}to{opacity:1;transform:none}}
/* the question */
.q{flex:none;padding:8px 16px 8px;text-align:center}
.q h1{font-size:24px;font-weight:800;margin:0;line-height:1.2;letter-spacing:-.01em}
.q p{margin:3px 0 0;color:var(--grey);font-size:14px}
/* the answers: big tiles */
.tiles{flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:4px 14px 14px;-webkit-overflow-scrolling:touch}
.grid{display:grid;gap:10px}
.g2{grid-template-columns:repeat(2,minmax(0,1fr))}
.g3{grid-template-columns:repeat(3,minmax(0,1fr))}
.g4{grid-template-columns:repeat(4,minmax(0,1fr))}
.tile{position:relative;border:2px solid var(--edge);background:var(--white);border-radius:18px;padding:10px 8px 10px;display:flex;flex-direction:column;align-items:center;gap:4px;text-align:center;min-width:0;transition:transform .08s,border-color .12s}
.tile:active{transform:scale(.96)}
.tile.on{border-color:var(--black)}
.tile.on::after{content:"✓";position:absolute;top:-8px;left:-8px;width:26px;height:26px;border-radius:50%;background:var(--black);color:var(--white);font-size:14px;font-weight:700;display:grid;place-items:center}
.tile b{font-size:15px;font-weight:700;line-height:1.2;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.tile small{font-size:12px;color:var(--grey);line-height:1.25}
.tile .pr{font-size:13px;font-weight:600;color:var(--black)}
.tile .img{width:100%;aspect-ratio:1;display:grid;place-items:center;border-radius:12px;background:var(--soft);overflow:hidden}
.tile .img svg{width:100%;height:100%;display:block}
.tile .img svg>image{mix-blend-mode:multiply}
.tile .art{width:100%;aspect-ratio:1.4;display:grid;place-items:center;color:var(--black)}
.tile .art svg{max-width:80%;max-height:80%}
.big .tile{padding:18px 10px;gap:6px}
.big .tile .ico{width:56px;height:56px;border-radius:50%;background:var(--soft);display:grid;place-items:center}
.big .tile .ico svg{width:30px;height:30px}
.big .tile b{font-size:17px}
.sw{width:100%;aspect-ratio:1;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.12);max-width:64px}
.fontsample{font-size:26px;line-height:1.3;height:46px;display:grid;place-items:center;max-width:100%;overflow:hidden;white-space:nowrap}
/* category tabs, like the kiosk menu */
.cats{display:flex;gap:8px;overflow-x:auto;scrollbar-width:none;padding:2px 0 10px;position:sticky;top:0;background:var(--white);z-index:2}
.cats::-webkit-scrollbar{display:none}
.cat{flex:none;border:0;background:var(--soft);border-radius:999px;padding:9px 16px;font-size:14px;font-weight:600;white-space:nowrap}
.cat.on{background:var(--black);color:var(--white)}
.field{width:100%;border:2px solid var(--black);border-radius:16px;padding:14px 16px;font-size:20px;text-align:center;margin-bottom:12px;background:var(--white)}
.field:focus{outline:none}
.upload{width:100%;border:2px dashed var(--black);border-radius:18px;background:var(--soft);padding:26px 12px;display:flex;flex-direction:column;align-items:center;gap:6px}
.upload b{font-size:18px}
.hint{font-size:13px;color:var(--grey);text-align:center;margin:10px 0 0}
/* quantity */
.qty{display:flex;align-items:center;justify-content:center;gap:18px;margin:4px 0 14px}
.qty button{width:64px;height:64px;border-radius:50%;border:2px solid var(--black);background:var(--white);font-size:30px;line-height:1}
.qty output{font-size:44px;font-weight:800;min-width:70px;text-align:center;font-variant-numeric:tabular-nums}
/* summary */
.lines{border:2px solid var(--edge);border-radius:18px;padding:6px 14px}
.line{display:flex;align-items:center;gap:10px;padding:11px 0;border-bottom:1px solid var(--edge);font-size:15px}
.line:last-child{border-bottom:0}
.line .t{flex:1;min-width:0}
.line .t small{display:block;color:var(--grey);font-size:12.5px}
.line .p{font-weight:600;font-variant-numeric:tabular-nums}
.edit{border:0;background:var(--soft);border-radius:999px;padding:6px 12px;font-size:13px;font-weight:600}
.total{display:flex;justify-content:space-between;font-size:20px;font-weight:800;padding:14px 4px 0}
/* bottom: the big button */
.bar{flex:none;display:flex;align-items:center;gap:10px;padding:10px 14px 12px;border-top:1px solid var(--edge)}
.price{display:flex;flex-direction:column;line-height:1.15;min-width:74px}
.price b{font-size:21px;font-weight:800;font-variant-numeric:tabular-nums}
.price small{font-size:12px;color:var(--grey)}
.go{flex:1;border:0;background:var(--black);color:var(--white);border-radius:18px;min-height:58px;font-size:18px;font-weight:700}
.go:disabled{opacity:.3}
.go.gold{background:var(--gold);color:var(--black)}
/* my order (sheet) */
.sheetbg{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:20;display:flex;align-items:flex-end}
.sheet{background:var(--white);width:100%;border-radius:22px 22px 0 0;padding:18px 16px calc(18px + env(safe-area-inset-bottom,0px));max-height:85%;overflow:auto}
.sheet h2{margin:0 0 10px;font-size:22px}
.loading{position:fixed;inset:0;display:grid;place-items:center;color:var(--grey);font-size:16px;background:var(--white);z-index:30}
.toast{position:fixed;left:50%;bottom:96px;transform:translateX(-50%);background:var(--black);color:var(--white);padding:10px 18px;border-radius:999px;font-size:14px;z-index:25;white-space:nowrap}
@media (max-height:700px){.preview{height:26vh;min-height:150px}.q h1{font-size:21px}.q p{font-size:13px}.go{min-height:52px}}
/* tablet / computer: the cap on one side, the answers on the other */
@media (min-width:820px){
  .app{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:auto 1fr auto auto;max-width:1100px;margin:0 auto}
  .top{grid-column:1/-1}
  .preview{grid-column:1;grid-row:2/5;height:auto;max-height:none;align-items:center}
  .preview svg{width:90%;height:auto}
  .q{grid-column:2;grid-row:2;align-self:end}
  .tiles{grid-column:2;grid-row:3}
  .bar{grid-column:2;grid-row:4}
  .app{grid-template-rows:auto auto 1fr auto}
}
</style>

<div class="loading" id="loading">טוענים את הכובעים…</div>
<div class="app" id="app">
  <div class="top">
    <button class="ib" id="back" aria-label="חזרה"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <div class="steps" id="steps"></div>
    <button class="order" id="order"><span>ההזמנה שלי</span><small id="orderp"></small></button>
  </div>
  <div class="preview" id="preview"></div>
  <div class="q"><h1 id="qt"></h1><p id="qs"></p></div>
  <div class="tiles" id="tiles"></div>
  <div class="bar"><div class="price"><b id="price"></b><small id="psub"></small></div><button class="go" id="go"></button></div>
</div>
<div class="sheetbg" id="sheet" hidden><div class="sheet" id="sheetin"></div></div>

<script>
(function () {
  'use strict';
  var BASE = window.KLS_BASE || '../../plugins/kl-studio/assets/';
  var IMG = 1024;
  var THREADS = [['2149','לבן','#F6F6F2'],['2150','שחור','#141414'],['2275','בז׳','#D9C49A'],['2296','כסף','#8E9196'],['2290','חום בהיר','#A57A4E'],['2135','חום','#5A3A22'],['2050','כתום','#EE7A1E'],['2005','צהוב ניאון','#DDEB1C'],['2182','אדום','#D8343A'],['2166','ורוד','#EE86B2'],['2084','סגול','#6A3C99'],['2069','כחול רויאל','#1F4FB5'],['2066','תכלת','#3E7BD8'],['2073','נייבי','#1E2848'],['2242','ירוק','#1E7A3C'],['2250','ירוק עלה','#6BAE3A']].map(function (t) { return { code: t[0], name: t[1], hex: t[2] }; });
  var FONTS = [['אריאל',"'Arimo',sans-serif",700,1],['אהרוני',"'Heebo',sans-serif",800,1],['פרנק',"'Frank Ruhl Libre',serif",700,1],['דוד',"'David Libre',serif",700,1],['נרקיס',"'Assistant',sans-serif",700,1],['הצבי',"'Suez One',serif",400,1],['שרון',"'Secular One',sans-serif",400,1],['מנואל',"'Rubik',sans-serif",700,1],['מנטובה',"'Bellefair',serif",400,1],['סת״ם',"'Frank Ruhl Libre',serif",900,1],['כתב יד',"'Playpen Sans Hebrew',cursive",700,1],['Block',"'Archivo',sans-serif",800,0],['Arial',"'Arimo',sans-serif",700,0],['Times',"'Tinos',serif",700,0],['Impact',"'Anton',sans-serif",400,0],['Rockwell',"'Arvo',serif",700,0]]
    .map(function (f) { return { name: f[0], css: f[1], w: f[2], he: !!f[3] }; });
  var SIDES = ['front', 'right', 'left', 'back'], LABEL = { front: 'חזית', right: 'צד ימין', left: 'צד שמאל', back: 'מאחור' }, ON = { front: 'בחזית', right: 'בצד הימני', left: 'בצד השמאלי', back: 'מאחור' };
  var PRICE = { dad: 100, baseball: 109 }, ADD = { gallery: 50, text: 79, logo: 129 }, EXTRA = 35;
  var SIZES = [['s', 'קטן', 0.6], ['m', 'בינוני', 0.8], ['l', 'גדול', 1]]; // share of the embroidery area
  var M, VAR = [], GAL = [], CATS = [];
  var S = { shape: 'dad', variant: null, items: {}, side: 'front', qty: 1, cat: 'הכול', capTab: 'dad' };
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function light(hex) { var n = parseInt(hex.slice(1), 16); return ((n >> 16) * 299 + (n >> 8 & 255) * 587 + (n & 255) * 114) / 1000 > 150; }
  function cur() { return VAR.find(function (v) { return v.id === S.variant; }); }
  function thr(code) { return THREADS.find(function (t) { return t.code === code; }) || THREADS[0]; }
  function it() { return S.items[S.side]; }
  function done() { return SIDES.filter(function (s) { var x = S.items[s]; return x && (x.type === 'gallery' ? x.id : x.type === 'text' ? (x.text || '').trim() : x.logo); }); }
  function hasHeb(t) { return /[֐-׿]/.test(t || ''); }
  function hasLat(t) { return /[A-Za-z]/.test(t || ''); }
  function fontsFor(t) { return hasHeb(t) ? FONTS.filter(function (f) { return f.he; }) : hasLat(t) ? FONTS.filter(function (f) { return !f.he; }) : FONTS; }

  /* ---------- the cap with its embroidery (same geometry as the plugin, from cap-model.json) ---------- */
  function geo(v, side) {
    var sh = M.shapes[v.shape].sides[side], c = side === 'front' ? v.front : [sh.cx, sh.cy];
    var vb = (v.vb && v.vb[side]) || sh.vb || [112, 112, 800, 800], p = vb[2] * 0.06;
    return { cx: IMG / 2 + c[0], cy: IMG / 2 + c[1], k: (v.ppcm && v.ppcm[side]) || sh.ppcm, vb: [vb[0] - p, vb[1] - p, vb[2] + 2 * p, vb[3] + 2 * p], maxW: sh.maxW, maxH: sh.maxH };
  }
  var measure = document.createElement('canvas').getContext('2d');
  function sizeOf(x, G) { // the design's box in photo px
    var aw = G.maxW * G.k, ah = G.maxH * G.k, f = (SIZES.find(function (s) { return s[0] === x.size; }) || SIZES[1])[2];
    if (x.type === 'gallery') {
      var g = GAL.find(function (q) { return q.id === x.id; }); if (!g) return null;
      var w = Math.min(aw, (g.dw ? g.dw / 10 : G.maxW * 0.5) * G.k) * (f / 0.8), h = w * g.vb[3] / g.vb[2];
      if (w > aw) { w = aw; h = w * g.vb[3] / g.vb[2]; } if (h > ah) { h = ah; w = h * g.vb[2] / g.vb[3]; }
      return { w: w, h: h, g: g };
    }
    if (x.type === 'logo') { var lw = aw * f * 0.7, lh = lw / (x.ar || 1); if (lh > ah) { lh = ah; lw = lh * (x.ar || 1); } return { w: lw, h: lh }; }
    var fo = FONTS[x.font] || FONTS[0], txt = (x.text || '').trim() || (fo.he ? 'הטקסט שלכם' : 'Your text'), fs = Math.min(ah * 0.75, 2 * G.k) * f / 0.72;
    measure.font = fo.w + ' ' + fs + 'px ' + fo.css; var tw = measure.measureText(txt).width;
    if (tw > aw * 0.95) { fs *= aw * 0.95 / tw; tw = aw * 0.95; }
    return { w: tw, h: fs * 0.72, fs: fs, fo: fo, txt: txt };
  }
  function decoSVG(x, G) {
    if (!x || !x.type) return '';
    var sz = sizeOf(x, G); if (!sz) return '';
    var col = thr(x.thread).hex, sh = 'filter:drop-shadow(0 1.2px 1.2px rgba(0,0,0,.4))', cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k;
    if (x.type === 'gallery') return '<g class="deco" style="color:' + (sz.g.m ? col : 'inherit') + ';' + sh + '">' + sz.g.s.replace('<svg', '<svg x="' + (cx - sz.w / 2) + '" y="' + (cy - sz.h / 2) + '" width="' + sz.w + '" height="' + sz.h + '"') + '</g>';
    if (x.type === 'logo') return x.logo ? '<image class="deco" href="' + x.logo + '" x="' + (cx - sz.w / 2) + '" y="' + (cy - sz.h / 2) + '" width="' + sz.w + '" height="' + sz.h + '" style="' + sh + '"/>' : '';
    return '<text class="deco" x="' + cx + '" y="' + cy + '" text-anchor="middle" dominant-baseline="central" direction="rtl" font-family="' + esc(sz.fo.css) + '" font-weight="' + sz.fo.w + '" font-size="' + sz.fs.toFixed(1) + '" fill="' + col + '" style="' + sh + (x.text && x.text.trim() ? '' : ';opacity:.45') + '">' + esc(sz.txt) + '</text>';
  }
  function capSVG(v, side, x, cls) {
    var G = geo(v, side);
    return '<svg viewBox="' + G.vb.join(' ') + '" aria-hidden="true"><image href="' + BASE + 'caps/' + v.id + '-' + side + '.jpg" width="' + IMG + '" height="' + IMG + '"/>' + (x ? decoSVG(x, G).replace('class="deco"', 'class="deco ' + (cls || '') + '"') : '') + '</svg>';
  }
  function drawPreview(pop) {
    var v = cur(), x = it(), G = geo(v, S.side), sz = x && x.type && sizeOf(x, G);
    $('preview').innerHTML = capSVG(v, S.side, x, pop ? 'pop' : '') + '<span class="ptag">' + LABEL[S.side] + (sz ? ' · ' + (sz.w / G.k).toFixed(1) + ' × ' + (sz.h / G.k).toFixed(1) + ' ס״מ' : ' · אזור רקמה עד ' + G.maxW + ' × ' + G.maxH + ' ס״מ') + '</span>';
  }

  /* ---------- price (as in the plugin) ---------- */
  function perCap() {
    var v = cur(), l = done(); if (!l.length) return PRICE[v.shape];
    var first = S.qty === 1 ? Math.max.apply(null, l.map(function (s) { return ADD[S.items[s].type]; })) : (S.qty <= 5 ? 50 : S.qty <= 9 ? 10 : 0);
    return PRICE[v.shape] + first + EXTRA * (l.length - 1);
  }

  /* ---------- the screens: one question each ---------- */
  var STEPS = ['type', 'design', 'cap', 'thread', 'size', 'more', 'qty', 'sum'], stepI = 0, stack = [];
  function needThread() { var x = it(); if (!x || x.type === 'logo') return false; if (x.type === 'gallery') { var g = GAL.find(function (q) { return q.id === x.id; }); return !!(g && g.m); } return true; }
  function show(name, noPush) {
    if (!noPush && STEPS[stepI] !== name) stack.push({ step: STEPS[stepI], side: S.side });
    stepI = STEPS.indexOf(name); render(true);
    $('tiles').scrollTop = 0;
  }
  function nextAfter(name) { // the order of the questions; thread only when it matters; the cap is asked once
    if (name === 'type') return 'design';
    if (name === 'design') return S.side === 'front' && !S.capChosen ? 'cap' : (needThread() ? 'thread' : 'size');
    if (name === 'cap') { S.capChosen = true; return needThread() ? 'thread' : 'size'; }
    if (name === 'thread') return 'size';
    if (name === 'size') return 'more';
    if (name === 'more') return 'qty';
    if (name === 'qty') return 'sum';
    return 'sum';
  }
  var ICON = {
    gallery: '<svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>',
    text: '<svg viewBox="0 0 24 24"><path d="M5 6h14M12 6v13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    logo: '<svg viewBox="0 0 24 24"><path d="M12 16V5m0 0l-4 4m4-4l4 4M5 19h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
  };
  function tile(attrs, on, inner) { return '<button class="tile' + (on ? ' on' : '') + '" ' + attrs + '>' + inner + '</button>'; }

  function render(pop) {
    var name = STEPS[stepI], v = cur(), x = it(), h = '', q = ['', ''], go = 'המשך ←', goOn = true, gold = false;
    if (name === 'type') {
      q = S.side === 'front' ? ['מה רוקמים על הכובע?', 'לוחצים על אחת האפשרויות'] : ['מה רוקמים ' + ON[S.side] + '?', 'כל מקום נוסף +₪' + EXTRA];
      h = '<div class="grid g3 big">' + [['gallery', 'ספר הרקמות', 'עיצובים שלנו'], ['text', 'שם או טקסט', 'בגופן שבוחרים'], ['logo', 'הלוגו שלכם', 'מעלים קובץ']].map(function (t) {
        return tile('data-type="' + t[0] + '"', x && x.type === t[0], '<span class="ico">' + ICON[t[0]] + '</span><b>' + t[1] + '</b><small>' + t[2] + '</small><span class="pr">' + (done().filter(function (s) { return s !== S.side; }).length ? '+₪' + EXTRA : '+₪' + ADD[t[0]]) + '</span>');
      }).join('') + '</div><p class="hint">אין מינימום. אפשר להזמין גם כובע אחד.</p>';
      goOn = false; go = 'בוחרים למעלה';
    }
    if (name === 'design' && x.type === 'gallery') {
      q = ['בחרו עיצוב', 'לוחצים על עיצוב ורואים אותו על הכובע'];
      var list = GAL.filter(function (g) { return S.cat === 'הכול' || g.c === S.cat; });
      h = '<div class="cats">' + ['הכול'].concat(CATS).map(function (c) { return '<button class="cat' + (c === S.cat ? ' on' : '') + '" data-cat="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '</div>' +
        '<div class="grid g3">' + list.map(function (g) { return tile('data-id="' + g.id + '"', x.id === g.id, '<span class="art">' + g.s + '</span><b>' + esc(g.short) + '</b>'); }).join('') + '</div>';
      goOn = !!x.id; go = x.id ? 'זה! ←' : 'בוחרים עיצוב';
    }
    if (name === 'design' && x.type === 'text') {
      q = ['מה כותבים?', 'כותבים, ולוחצים על הגופן שאוהבים'];
      var fl = fontsFor(x.text), sample = (x.text || '').trim() || 'כתרליון';
      h = '<input class="field" id="txt" maxlength="18" placeholder="כותבים כאן" value="' + esc(x.text || '') + '" autocomplete="off">' +
        '<div class="grid g3" id="fontgrid">' + fl.map(function (f) { var i = FONTS.indexOf(f); return tile('data-font="' + i + '"', x.font === i, '<span class="fontsample" style="font-family:' + esc(f.css) + ';font-weight:' + f.w + '">' + esc(f.he || hasLat(sample) ? sample.slice(0, 8) : 'Abc') + '</span><small>' + esc(f.name) + '</small>'); }).join('') + '</div>' +
        (hasHeb(x.text) && hasLat(x.text) ? '<p class="hint" style="color:#C21A1A">עברית או אנגלית, לא שתיהן יחד</p>' : '');
      goOn = !!(x.text || '').trim() && !(hasHeb(x.text) && hasLat(x.text)); go = goOn ? 'זה! ←' : 'כותבים קודם';
    }
    if (name === 'design' && x.type === 'logo') {
      q = ['הלוגו שלכם', 'PNG או JPG. בסקיצה נכין אותו לרקמה'];
      h = '<label class="upload"><input type="file" id="file" accept="image/png,image/jpeg" hidden><span class="ico" style="width:56px;height:56px;border-radius:50%;background:#fff;display:grid;place-items:center">' + ICON.logo + '</span><b>' + (x.logo ? 'להחליף לוגו' : 'לוחצים להעלאת לוגו') + '</b><small>עד 10MB · אותיות בגובה 0.8 ס״מ לפחות · עד 4 צבעים</small></label>' +
        '<p class="hint">שולחים לכם סקיצה ב-WhatsApp לפני שרוקמים</p>';
      goOn = !!x.logo; go = x.logo ? 'זה! ←' : 'מעלים קודם';
    }
    if (name === 'cap') {
      q = ['איזה כובע?', 'לוחצים על הכובע שאוהבים'];
      h = '<div class="cats">' + Object.keys(M.shapes).map(function (k) { return '<button class="cat' + (S.capTab === k ? ' on' : '') + '" data-captab="' + k + '">' + esc(M.shapes[k].name) + ' · ₪' + PRICE[k] + '</button>'; }).join('') + '</div>' +
        '<div class="grid g3">' + VAR.filter(function (q2) { return q2.shape === S.capTab; }).map(function (cv) {
          return tile('data-variant="' + cv.id + '"', cv.id === S.variant, '<span class="img">' + capSVG(cv, 'front', S.items.front) + '</span><b>' + esc(cv.name) + '</b>');
        }).join('') + '</div>';
    }
    if (name === 'thread') {
      q = ['באיזה צבע לרקום?', 'לוחצים על צבע החוט'];
      h = '<div class="grid g4">' + THREADS.map(function (t) { return tile('data-thread="' + t.code + '"', x.thread === t.code, '<span class="sw" style="background:' + t.hex + '"></span><small>' + esc(t.name) + '</small>'); }).join('') + '</div>';
    }
    if (name === 'size') {
      q = ['באיזה גודל?', 'רוצים להזיז? גוררים את העיצוב על הכובע'];
      var G = geo(v, S.side);
      h = '<div class="grid g3">' + SIZES.map(function (s) {
        var tmp = Object.assign({}, x, { size: s[0] }), sz = sizeOf(tmp, G);
        return tile('data-size="' + s[0] + '"', (x.size || 'm') === s[0], '<span class="img">' + capSVG(v, S.side, Object.assign(tmp, { dx: 0, dy: 0 })) + '</span><b>' + s[1] + '</b><small>' + (sz ? (sz.w / G.k).toFixed(1) + ' ס״מ' : '') + '</small>');
      }).join('') + '</div><p class="hint">אפשר גם לגרור את העיצוב על הכובע למעלה</p>';
    }
    if (name === 'more') {
      q = ['לרקום עוד משהו?', 'עוד רקמה בצד או מאחור, +₪' + EXTRA + ' לכל מקום'];
      h = '<div class="grid g3">' + SIDES.filter(function (s) { return s !== 'front'; }).map(function (s) {
        var has = done().indexOf(s) >= 0;
        return tile('data-side="' + s + '"', has, '<span class="img">' + capSVG(v, s, S.items[s]) + '</span><b>' + LABEL[s] + '</b><span class="pr">' + (has ? 'לשנות' : '+₪' + EXTRA) + '</span>');
      }).join('') + '</div>';
      go = done().length > 1 ? 'המשך ←' : 'לא, תודה ←';
    }
    if (name === 'qty') {
      q = ['כמה כובעים?', 'אותו עיצוב. ככל שיותר, כל כובע זול יותר'];
      h = '<div class="qty"><button data-q="1" aria-label="יותר">+</button><output>' + S.qty + '</output><button data-q="-1" aria-label="פחות">−</button></div>' +
        '<div class="grid g2">' + [[1, 1, 'כובע אחד'], [2, 5, '2–5 כובעים'], [6, 9, '6–9 כובעים'], [10, 23, '10–23 כובעים']].map(function (t) {
          var save = S.qty, p; S.qty = t[0]; p = perCap(); S.qty = save;
          return tile('data-qset="' + t[0] + '"', S.qty >= t[0] && S.qty <= t[1], '<b>' + t[2] + '</b><span class="pr">₪' + p + ' לכובע</span>');
        }).join('') + '</div><p class="hint">24 ומעלה? יש מחירון לעסקים</p>';
    }
    if (name === 'sum') {
      q = ['ההזמנה שלכם', 'בודקים שהכול נכון'];
      h = orderHTML(true); go = 'הוספה לסל · ₪' + perCap() * S.qty; gold = true;
    }
    $('qt').textContent = q[0]; $('qs').textContent = q[1];
    $('tiles').innerHTML = h;
    $('go').textContent = go; $('go').disabled = !goOn; $('go').classList.toggle('gold', gold);
    $('back').disabled = stack.length === 0;
    $('steps').innerHTML = ['type', 'cap', 'size', 'qty', 'sum'].map(function (s, i) { var at = [0, 2, 4, 6, 7][i]; return '<i class="' + (stepI >= at ? 'on' : '') + '"></i>'; }).join('');
    var pc = perCap(); $('price').textContent = '₪' + pc * S.qty; $('psub').textContent = S.qty > 1 ? S.qty + ' × ₪' + pc : 'כובע אחד'; $('orderp').textContent = '₪' + pc * S.qty;
    drawPreview(pop);
    bind();
  }
  function orderHTML(withEdit) {
    var v = cur(), l = done(), h = '<div class="lines"><div class="line"><span class="t">' + esc(M.shapes[v.shape].name) + '<small>' + esc(v.name) + '</small></span><span class="p">₪' + PRICE[v.shape] + '</span>' + (withEdit ? '<button class="edit" data-edit="cap">לשנות</button>' : '') + '</div>';
    l.forEach(function (s, i) {
      var x = S.items[s], d = x.type === 'gallery' ? (GAL.find(function (g) { return g.id === x.id; }) || {}).short : x.type === 'text' ? '"' + x.text + '" · ' + FONTS[x.font].name : 'הלוגו שלכם';
      h += '<div class="line"><span class="t">' + LABEL[s] + '<small>' + esc(d) + (x.type !== 'logo' ? ' · חוט ' + thr(x.thread).name : '') + '</small></span><span class="p">+₪' + (i === 0 ? (S.qty === 1 ? Math.max.apply(null, l.map(function (q) { return ADD[S.items[q].type]; })) : perCap() - PRICE[v.shape] - EXTRA * (l.length - 1)) : EXTRA) + '</span>' + (withEdit ? '<button class="edit" data-editside="' + s + '">לשנות</button>' : '') + '</div>';
    });
    h += '<div class="line"><span class="t">כמות</span><span class="p">× ' + S.qty + '</span>' + (withEdit ? '<button class="edit" data-edit="qty">לשנות</button>' : '') + '</div></div>';
    return h + '<div class="total"><span>סה״כ</span><span>₪' + perCap() * S.qty + '</span></div><p class="hint">אחרי ההזמנה שולחים סקיצה ב-WhatsApp, ורוקמים רק אחרי שתאשרו</p>';
  }

  /* ---------- taps ---------- */
  function bind() {
    var T = $('tiles'), x = it();
    T.querySelectorAll('[data-type]').forEach(function (b) { b.onclick = function () {
      var t = b.dataset.type, prev = S.items[S.side];
      if (!prev || prev.type !== t) S.items[S.side] = { type: t, id: null, text: '', font: 0, thread: light(cur().hex) ? '2150' : '2149', size: 'm', dx: 0, dy: 0, logo: null };
      show('design'); // one tap = the next question
    }; });
    T.querySelectorAll('[data-cat]').forEach(function (b) { b.onclick = function () { S.cat = b.dataset.cat; render(); }; });
    T.querySelectorAll('[data-id]').forEach(function (b) { b.onclick = function () { x.id = b.dataset.id; x.dx = x.dy = 0; var sc = T.scrollTop; render(true); $('tiles').scrollTop = sc; }; });
    T.querySelectorAll('[data-font]').forEach(function (b) { b.onclick = function () { x.font = +b.dataset.font; var sc = T.scrollTop; render(true); $('tiles').scrollTop = sc; }; });
    var tx = $('txt'); if (tx) tx.oninput = function () {
      var was = fontsFor(x.text).length; x.text = tx.value;
      if (fontsFor(x.text).indexOf(FONTS[x.font]) < 0) x.font = FONTS.indexOf(fontsFor(x.text)[0]);
      var pos = tx.selectionStart; render(); var t2 = $('txt'); t2.focus(); t2.setSelectionRange(pos, pos);
    };
    var fi = $('file'); if (fi) fi.onchange = function () {
      var f = fi.files[0]; if (!f) return; var r = new FileReader();
      r.onload = function () { var im = new Image(); im.onload = function () { x.logo = r.result; x.ar = im.naturalWidth / im.naturalHeight; render(true); }; im.src = r.result; };
      r.readAsDataURL(f);
    };
    T.querySelectorAll('[data-captab]').forEach(function (b) { b.onclick = function () { S.capTab = b.dataset.captab; render(); }; });
    T.querySelectorAll('[data-variant]').forEach(function (b) { b.onclick = function () { S.variant = +b.dataset.variant; S.shape = cur().shape; var sc = T.scrollTop; render(true); $('tiles').scrollTop = sc; }; });
    T.querySelectorAll('[data-thread]').forEach(function (b) { b.onclick = function () { x.thread = b.dataset.thread; render(true); }; });
    T.querySelectorAll('[data-size]').forEach(function (b) { b.onclick = function () { x.size = b.dataset.size; render(true); }; });
    T.querySelectorAll('[data-side]').forEach(function (b) { b.onclick = function () { stack.push({ step: 'more', side: S.side }); S.side = b.dataset.side; stepI = STEPS.indexOf('type'); render(true); }; });
    T.querySelectorAll('[data-q]').forEach(function (b) { b.onclick = function () { S.qty = Math.max(1, Math.min(23, S.qty + +b.dataset.q)); render(); }; });
    T.querySelectorAll('[data-qset]').forEach(function (b) { b.onclick = function () { S.qty = +b.dataset.qset; render(); }; });
    T.querySelectorAll('[data-edit]').forEach(function (b) { b.onclick = function () { closeSheet(); S.side = 'front'; show(b.dataset.edit); }; });
    T.querySelectorAll('[data-editside]').forEach(function (b) { b.onclick = function () { closeSheet(); S.side = b.dataset.editside; show('design'); }; });
  }
  $('go').onclick = function () {
    var name = STEPS[stepI];
    if (name === 'sum') { toast('בהדמיה לא מוסיפים לסל באמת. בכלי זה יעבור לסל ולתשלום'); return; }
    if (name === 'size' && S.side !== 'front') { stack.push({ step: 'size', side: S.side }); S.side = 'front'; stepI = STEPS.indexOf('more'); render(true); return; }
    show(nextAfter(name));
  };
  $('back').onclick = function () { var p = stack.pop(); if (!p) return; S.side = p.side; stepI = STEPS.indexOf(p.step); render(true); };
  $('order').onclick = function () {
    $('sheetin').innerHTML = '<h2>ההזמנה שלי</h2>' + (done().length ? orderHTML(false) : '<p class="hint">עוד לא בחרתם רקמה</p>') + '<button class="go" style="width:100%;margin-top:14px" id="closesheet">להמשיך לעצב</button>';
    $('sheet').hidden = false; $('closesheet').onclick = closeSheet;
  };
  function closeSheet() { $('sheet').hidden = true; }
  $('sheet').onclick = function (e) { if (e.target.id === 'sheet') closeSheet(); };
  function toast(t) { var d = document.createElement('div'); d.className = 'toast'; d.textContent = t; document.body.appendChild(d); setTimeout(function () { d.remove(); }, 2600); }

  /* drag on the big cap: optional, only where it makes sense (size step) */
  var drag = null;
  $('preview').addEventListener('pointerdown', function (e) {
    if (STEPS[stepI] !== 'size' || !it()) return;
    var svg = $('preview').querySelector('svg'); if (!svg) return; var m = svg.getScreenCTM(); if (!m) return;
    drag = { x: e.clientX, y: e.clientY, dx: it().dx || 0, dy: it().dy || 0, k: geo(cur(), S.side).k * m.a };
    e.preventDefault();
  });
  window.addEventListener('pointermove', function (e) {
    if (!drag) return; var x = it(), G = geo(cur(), S.side), sz = sizeOf(x, G);
    var mx = Math.max(0, (G.maxW * G.k - sz.w) / 2 / G.k), my = Math.max(0, (G.maxH * G.k - sz.h) / 2 / G.k);
    x.dx = Math.max(-mx, Math.min(mx, drag.dx + (e.clientX - drag.x) / drag.k)); x.dy = Math.max(-my, Math.min(my, drag.dy + (e.clientY - drag.y) / drag.k));
    drawPreview(false);
  });
  window.addEventListener('pointerup', function () { drag = null; });
  $('preview').style.touchAction = 'none';

  /* ---------- load ---------- */
  Promise.all([fetch(BASE + 'data/cap-model.json').then(function (r) { return r.json(); }), fetch(BASE + 'data/gallery.json').then(function (r) { return r.json(); })]).then(function (d) {
    M = d[0];
    VAR = M.variants.map(function (v) { return { id: v.id, shape: v.shape, slug: v.slug, name: v.name, hex: v.hex, front: v.front, vb: v.vb, ppcm: v.ppcm }; });
    GAL = d[1].map(function (g) { var m = g.s.match(/viewBox="([^"]+)"/), vb = m ? m[1].trim().split(/[\s,]+/).map(Number) : [0, 0, 100, 100]; var parts = g.n.split(/\s+-\s+/), heb = parts.find(function (x) { return /[֐-׿]/.test(x); }); return { id: String(g.id), c: g.c, m: g.m, s: g.s, vb: vb, dw: g.dw || 0, short: (heb || parts[0]).replace(/\s*\d+(\.\d+)?\s*cm$/i, '').trim() }; });
    GAL.forEach(function (g) { if (CATS.indexOf(g.c) < 0) CATS.push(g.c); });
    S.variant = (VAR.find(function (v) { return v.shape === 'dad' && v.slug.indexOf('שחור') === 0; }) || VAR[0]).id;
    $('loading').remove(); render();
  }).catch(function () { $('loading').textContent = 'לא הצלחנו לטעון. נסו לרענן.'; });
})();
</script>

KLSKIOSK;
}
