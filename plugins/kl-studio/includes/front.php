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

/**
 * PROTOTYPE (26.11.2026): the "wheel" studio, served as its own page at /studio-swipe/ for testing on a phone.
 * WordPress content filters break inline scripts, so the plugin prints the page itself. Remove after the decision.
 */
add_action( 'template_redirect', function () {
	if ( ! is_page( 'studio-swipe' ) ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', 'kl-studio swipe prototype' );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!doctype html><html lang="he" dir="rtl"><head><meta charset="utf-8"><meta name="robots" content="noindex">';
	echo str_replace( '{{BASE}}', esc_url( KLS_URL . 'assets/' ), kls_swipe_prototype_html() ); // phpcs:ignore
	echo '</html>';
	exit;
}, 0 );

function kls_swipe_prototype_html() {
	return <<<'KLSHTML'
<title>סטודיו כובעים – גלגלת</title>
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Heebo:wght@400;500;600;700;800;900&family=Arimo:wght@700&family=Frank+Ruhl+Libre:wght@700;900&family=David+Libre:wght@700&family=Assistant:wght@700&family=Noto+Sans+Hebrew:wght@700&family=Suez+One&family=Secular+One&family=Rubik:wght@700&family=Bellefair&family=Playpen+Sans+Hebrew:wght@700&family=Archivo:wght@800&family=Tinos:wght@700&family=Anton&family=Arvo:wght@700&display=swap">
<style>
/* Swipe prototype: the cap is the carousel. One choice at a time, swipe until you stop on what you like, then "בחרתי". */
:root{--black:#171717;--white:#fff;--gold:#AE8E42;--grey:#6B6B69;--edge:#E9E7E2;--stage:#F3F2EF;color-scheme:light}
*{box-sizing:border-box}
html,body{height:100%;margin:0;background:var(--white);color:var(--black);font-family:'Heebo',system-ui,sans-serif;direction:rtl;overflow:hidden;overscroll-behavior:none}
button,input{font:inherit;color:inherit}
.app{position:fixed;inset:0;display:flex;flex-direction:column;padding-bottom:env(safe-area-inset-bottom,0px)}
/* top */
.top{flex:none;display:grid;grid-template-columns:44px 1fr 44px;align-items:center;height:52px;padding:0 6px;padding-top:env(safe-area-inset-top,0px)}
.ib{width:40px;height:40px;border:0;background:none;border-radius:50%;display:grid;place-items:center;cursor:pointer}
.ib:disabled{visibility:hidden}
.mid{display:flex;flex-direction:column;align-items:center;gap:5px}
.mid b{font-size:15px;font-weight:600}
.prog{display:flex;gap:4px}
.prog i{width:20px;height:3px;border-radius:3px;background:var(--edge)}
.prog i.on{background:var(--black)}
/* question */
.q{flex:none;text-align:center;padding:4px 16px 0}
.q h1{font-size:22px;font-weight:700;margin:0;letter-spacing:-.01em}
.q p{margin:2px 0 0;color:var(--grey);font-size:13px}
/* the wheel */
.wheelwrap{flex:1 1 auto;min-height:0;position:relative;display:flex;flex-direction:column;justify-content:center}
.track{display:flex;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;scrollbar-width:none;direction:ltr;-webkit-overflow-scrolling:touch;padding:8px 0;align-items:center}
.track::-webkit-scrollbar{display:none}
.slide{flex:0 0 var(--sw);scroll-snap-align:center;display:flex;justify-content:center;transition:transform .08s linear,opacity .08s linear}
.slide .card{width:calc(var(--sw) - 12px);aspect-ratio:1;background:var(--stage);border-radius:22px;overflow:hidden;position:relative}
.slide svg{width:100%;height:100%;display:block}
.slide svg>image{mix-blend-mode:multiply}
.slide .tag{position:absolute;top:10px;right:10px;background:var(--white);font-size:12px;font-weight:600;padding:4px 9px;border-radius:999px}
.edge{flex:0 0 calc((100vw - var(--sw)) / 2)}
.hintswipe{position:absolute;left:50%;bottom:6px;transform:translateX(-50%);font-size:12px;color:var(--grey);display:flex;gap:6px;align-items:center;white-space:nowrap;animation:nudge 1.6s ease-in-out 3}
@keyframes nudge{0%,100%{transform:translateX(-50%)}50%{transform:translateX(calc(-50% - 10px))}}
/* label under the wheel */
.label{flex:none;text-align:center;padding:4px 16px 0;min-height:44px}
.label b{display:block;font-size:17px;font-weight:600}
.label span{font-size:12px;color:var(--grey);font-variant-numeric:tabular-nums}
.dots{display:flex;justify-content:center;gap:5px;margin-top:6px;flex-wrap:wrap;max-width:300px;margin-inline:auto}
.dots i{width:6px;height:6px;border-radius:50%;background:var(--edge)}
.dots i.on{background:var(--black);transform:scale(1.3)}
/* extras row (categories, thread colours, text field) */
.extra{flex:none;padding:8px 16px 0;min-height:52px}
.chips{display:flex;gap:16px;overflow-x:auto;scrollbar-width:none;justify-content:flex-start;padding:2px 2px 6px}
.chips::-webkit-scrollbar{display:none}
.chip{border:0;background:none;padding:6px 0;color:var(--grey);white-space:nowrap;font-size:14px;cursor:pointer;border-bottom:1.5px solid transparent}
.chip.on{color:var(--black);border-bottom-color:var(--black)}
.threads{display:flex;gap:10px;overflow-x:auto;scrollbar-width:none;padding:4px 2px}
.threads::-webkit-scrollbar{display:none}
.th{flex:none;width:28px;height:28px;border-radius:50%;border:0;box-shadow:inset 0 0 0 1px rgba(0,0,0,.15);cursor:pointer}
.th.on{box-shadow:0 0 0 2px var(--white),0 0 0 3px var(--black)}
.field{width:100%;border:1px solid var(--edge);background:var(--stage);border-radius:14px;padding:12px 14px;font-size:16px;text-align:center}
.field:focus{outline:none;border-color:var(--black);background:var(--white)}
.types{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.type{border:1px solid var(--edge);background:var(--white);border-radius:16px;padding:14px 6px;cursor:pointer;display:flex;flex-direction:column;align-items:center;gap:4px}
.type b{font-size:15px;font-weight:600}
.type small{font-size:12px;color:var(--grey)}
.type svg{width:28px;height:28px}
/* bottom */
.bar{flex:none;display:flex;align-items:center;gap:10px;padding:10px 16px 12px}
.price{display:flex;flex-direction:column;line-height:1.15;margin-inline-end:auto}
.price b{font-size:19px;font-weight:600;font-variant-numeric:tabular-nums}
.price small{font-size:12px;color:var(--grey)}
.go{border:0;background:var(--black);color:var(--white);border-radius:999px;min-height:52px;padding:12px 26px;font-size:16px;font-weight:600;cursor:pointer}
.go:disabled{opacity:.35}
.ghost{border:1px solid var(--edge);background:var(--white);border-radius:999px;min-height:52px;padding:12px 16px;font-size:15px;cursor:pointer}
.note{font-size:12px;color:var(--grey);text-align:center;margin-top:6px}
.devnote{position:fixed;top:0;left:0;right:0;background:var(--black);color:var(--gold);font-size:11px;text-align:center;padding:3px;z-index:5}
.loading{position:fixed;inset:0;display:grid;place-items:center;color:var(--grey);font-size:15px;background:var(--white);z-index:9}
/* the fixed cap with the sliding strip of designs on it */
[hidden]{display:none!important}
.fixed{position:relative;margin:0 auto;width:var(--fw);height:var(--fw);background:var(--stage);border-radius:22px;overflow:hidden}
.fixedcap,.fixedcap svg{position:absolute;inset:0;width:100%;height:100%;display:block}
.fixedcap svg>image{mix-blend-mode:multiply}
.otrack{position:absolute;inset:0;display:flex;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;scrollbar-width:none;direction:ltr;-webkit-overflow-scrolling:touch}
.otrack::-webkit-scrollbar{display:none}
.oitem{flex:0 0 var(--ow);height:100%;scroll-snap-align:start;transition:opacity .1s linear,transform .1s linear}
.oitem svg{width:100%;height:100%;display:block;overflow:visible}
.ospace{flex:none;height:100%}
.sidetag{position:absolute;top:10px;left:50%;transform:translateX(-50%);background:var(--white);font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;z-index:2;pointer-events:none}
.done{color:var(--gold)}
@media (min-width:700px){.app{max-width:480px;margin:0 auto;border-inline:1px solid var(--edge)}}
@media (prefers-reduced-motion:reduce){.hintswipe{animation:none}}
</style>

<div class="loading" id="loading">טוענים את הכובעים…</div>
<div class="app" id="app">
  <div class="top">
    <button class="ib" id="back" aria-label="חזרה"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <div class="mid"><b id="stepname"></b><span class="prog" id="prog"></span></div>
    <span></span>
  </div>
  <div class="q"><h1 id="qtitle"></h1><p id="qsub"></p></div>
  <div class="wheelwrap" id="wheelwrap">
    <div class="track" id="track"></div>
    <!-- design stage: the cap stays put, only the designs slide across it -->
    <div class="fixed" id="fixed" hidden><div class="fixedcap" id="fixedcap"></div><div class="otrack" id="otrack"></div></div>
    <div class="hintswipe" id="hintswipe">‹ מחליקים לצדדים ›</div>
  </div>
  <div class="label"><b id="lname"></b><span id="lcount"></span><div class="dots" id="dots"></div></div>
  <div class="extra" id="extra"></div>
  <div class="bar">
    <div class="price"><b id="price"></b><small id="psub"></small></div>
    <button class="ghost" id="go2" hidden></button>
    <button class="go" id="go">בחרתי ←</button>
  </div>
</div>

<script>
(function () {
  'use strict';
  var IMG = 1024, SW, FW;
  var THREADS = [['2149','לבן','#F6F6F2'],['2150','שחור','#141414'],['2275','בז׳','#D9C49A'],['2296','כסף כהה','#8E9196'],['2290','חום בהיר','#A57A4E'],['2135','חום','#5A3A22'],['2050','כתום','#EE7A1E'],['2005','צהוב ניאון','#DDEB1C'],['2182','אדום בהיר','#D8343A'],['2166','ורוד','#EE86B2'],['2084','סגול','#6A3C99'],['2085','שזיף','#6E2A5A'],['2069','כחול רויאל','#1F4FB5'],['2066','כחול בהיר','#3E7BD8'],['2073','נייבי','#1E2848'],['2242','ירוק','#1E7A3C'],['2250','ירוק עלה','#6BAE3A']].map(function (t) { return { code: t[0], name: t[1], hex: t[2] }; });
  var FONTS = [['אריאל',"'Arimo',sans-serif",700,1,0],['אהרוני',"'Heebo',sans-serif",800,1,0],['פרנק',"'Frank Ruhl Libre',serif",700,1,0],['דוד',"'David Libre',serif",700,1,0],['נרקיס',"'Assistant',sans-serif",700,1,0],['טאהומה',"'Noto Sans Hebrew',sans-serif",700,1,0],['הצבי',"'Suez One',serif",400,1,0],['שרון',"'Secular One',sans-serif",400,1,0],['מנואל',"'Rubik',sans-serif",700,1,0],['מנטובה',"'Bellefair',serif",400,1,0],['סת״ם',"'Frank Ruhl Libre',serif",900,1,0],['כתב יד',"'Playpen Sans Hebrew',cursive",700,1,0],['Block 2',"'Archivo',sans-serif",800,0,1],['Arial',"'Arimo',sans-serif",700,0,1],['Times',"'Tinos',serif",700,0,1],['Impact',"'Anton',sans-serif",400,0,1],['Rockwell',"'Arvo',serif",700,0,1]]
    .map(function (f) { return { name: f[0], css: f[1], w: f[2], he: !!f[3], en: !!f[4] }; });
  var SIDES = ['front', 'right', 'back', 'left'], SIDE_NAME = { front: 'חזית', right: 'צד ימין', back: 'מאחור', left: 'צד שמאל' };
  var PRICE = { dad: 100, baseball: 109 }, ADD = { gallery: 50, text: 79, logo: 129 }, EXTRA = 35;
  var M, VAR = [], GAL = [], CATS = [];
  var S = { stage: 0, shape: 'dad', variant: null, side: 'front', items: {}, draft: null, cat: 'הכול', thread: null };
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function light(hex) { var n = parseInt(hex.slice(1), 16); return ((n >> 16) * 299 + (n >> 8 & 255) * 587 + (n & 255) * 114) / 1000 > 150; }
  function vById(id) { return VAR.find(function (v) { return v.id === id; }); }
  function cur() { return vById(S.variant); }
  function variants() { return VAR.filter(function (v) { return v.shape === S.shape; }); }
  function thr(code) { return THREADS.find(function (t) { return t.code === code; }) || THREADS[0]; }
  function hasHeb(t) { return /[֐-׿]/.test(t || ''); }
  function hasLat(t) { return /[A-Za-z]/.test(t || ''); }
  function fontsFor(t) { return hasHeb(t) ? FONTS.filter(function (f) { return f.he; }) : hasLat(t) ? FONTS.filter(function (f) { return f.en; }) : FONTS; }
  function done() { return SIDES.filter(function (s) { return S.items[s]; }); }

  /* ---------- geometry of a side (from cap-model.json, the same data as the plugin) ---------- */
  function geo(v, side) {
    var sh = M.shapes[v.shape].sides[side], c = side === 'front' ? v.front : [sh.cx, sh.cy];
    return { cx: IMG / 2 + c[0], cy: IMG / 2 + c[1], k: (v.ppcm && v.ppcm[side]) || sh.ppcm, vb: (v.vb && v.vb[side]) || sh.vb || [112, 112, 800, 800], maxW: sh.maxW, maxH: sh.maxH };
  }
  var measure = document.createElement('canvas').getContext('2d');
  // one embroidery, drawn in the photo's coordinates (1024px)
  function decoSVG(it, G) {
    if (!it) return '';
    var col = thr(it.thread).hex, aw = G.maxW * G.k, ah = G.maxH * G.k, sh = 'filter:drop-shadow(0 1px 1.2px rgba(0,0,0,.38))';
    if (it.type === 'gallery') {
      var g = GAL.find(function (x) { return x.id === it.id; }); if (!g) return '';
      var w = Math.min(aw, (g.dw ? g.dw / 10 * 1.3 : G.maxW * 0.6) * G.k), h = w * g.vb[3] / g.vb[2];
      if (h > ah) { h = ah; w = h * g.vb[2] / g.vb[3]; }
      return '<g style="color:' + (g.m ? col : 'inherit') + ';' + sh + '">' + g.s.replace('<svg', '<svg x="' + (G.cx - w / 2) + '" y="' + (G.cy - h / 2) + '" width="' + w + '" height="' + h + '"') + '</g>';
    }
    if (it.type === 'text') {
      var f = FONTS[it.font] || FONTS[0], txt = it.text || (f.he ? 'כתרליון' : 'Keterlion'), fs = Math.min(ah * 0.7, 1.8 * G.k) / 0.72;
      measure.font = f.w + ' ' + fs + 'px ' + f.css; var tw = measure.measureText(txt).width;
      if (tw > aw * 0.92) fs = fs * aw * 0.92 / tw;
      return '<text x="' + G.cx + '" y="' + G.cy + '" text-anchor="middle" dominant-baseline="central" direction="rtl" font-family="' + esc(f.css) + '" font-weight="' + f.w + '" font-size="' + fs.toFixed(1) + '" fill="' + col + '" style="' + sh + '">' + esc(txt) + '</text>';
    }
    return '';
  }
  function capSVG(v, side, withDeco, extra) {
    var G = geo(v, side), src = v.imgs[side] || v.imgs.front;
    return '<svg viewBox="' + G.vb.join(' ') + '" aria-hidden="true"><image href="' + src + '" width="' + IMG + '" height="' + IMG + '"/>' + (extra || '') + (withDeco ? decoSVG(S.items[side], G) : '') + '</svg>';
  }
  function loadSides(v) { // the side photos of the chosen cap, once
    return Promise.all(SIDES.map(function (s) {
      if (v.imgs[s]) return null;
      return fetch(BASE_CAPS + v.id + '-' + s + '.jpg').then(function (r) { return r.blob(); }).then(function (b) { v.imgs[s] = URL.createObjectURL(b); });
    }));
  }

  /* ---------- wheel of whole caps (shape, colour, sides, summary) ---------- */
  var items = [], idx = 0, renderItem = null, track = $('track');
  function showWheel() { $('track').hidden = false; $('fixed').hidden = true; }
  function buildWheel(list, start, render) {
    showWheel(); items = list; renderItem = render; idx = Math.max(0, Math.min(start || 0, list.length - 1));
    var h = '<div class="edge"></div>';
    list.forEach(function (it, i) { h += '<div class="slide" data-i="' + i + '"><div class="card"></div></div>'; });
    track.innerHTML = h + '<div class="edge"></div>';
    fill(); requestAnimationFrame(function () { track.scrollTo({ left: idx * SW }); wheelFx(); });
  }
  function fill() {
    track.querySelectorAll('.slide').forEach(function (sl) {
      var i = +sl.dataset.i, card = sl.firstChild;
      if (Math.abs(i - idx) <= 3) { if (!card.dataset.on) { card.innerHTML = renderItem(items[i], i); card.dataset.on = '1'; } }
      else if (card.dataset.on) { card.innerHTML = ''; delete card.dataset.on; }
    });
  }
  function refill() { track.querySelectorAll('.card').forEach(function (c) { delete c.dataset.on; }); fill(); }
  function wheelFx() {
    var c = track.scrollLeft + track.clientWidth / 2;
    track.querySelectorAll('.slide').forEach(function (sl) {
      var d = Math.min(1, Math.abs(sl.offsetLeft + sl.offsetWidth / 2 - c) / SW);
      sl.style.transform = 'scale(' + (1 - d * 0.16) + ')'; sl.style.opacity = 1 - d * 0.45;
    });
  }
  var raf = 0, onPick = function () {};
  track.addEventListener('scroll', function () {
    if (raf) return;
    raf = requestAnimationFrame(function () {
      raf = 0; wheelFx(); var i = Math.round(track.scrollLeft / SW);
      if (i !== idx && i >= 0 && i < items.length) { idx = i; onPick(); fill(); }
      $('hintswipe').style.display = 'none';
    });
  }, { passive: true });
  track.addEventListener('click', function (e) { var sl = e.target.closest('.slide'); if (sl && +sl.dataset.i !== idx) track.scrollTo({ left: +sl.dataset.i * SW, behavior: 'smooth' }); });

  /* ---------- the design slider: the cap is fixed, the designs slide across it ---------- */
  var otrack = $('otrack'), oitems = [], oidx = 0, orender = null, OW = 1, oraf = 0, onOPick = function () {};
  function buildSlider(list, start, render) {
    $('track').hidden = true; $('fixed').hidden = false;
    var v = cur(), G = geo(v, S.side), scale = FW / G.vb[2];
    OW = G.maxW * G.k * scale; document.documentElement.style.setProperty('--ow', OW + 'px');
    var x0 = (G.cx - G.vb[0]) * scale - OW / 2; // left edge of the embroidery area on screen
    // the cap with a faint outline of the embroidery area
    var aw = G.maxW * G.k, ah = G.maxH * G.k, u = G.vb[2] / FW;
    $('fixedcap').innerHTML = capSVG(v, S.side, false, '<rect x="' + (G.cx - aw / 2) + '" y="' + (G.cy - ah / 2) + '" width="' + aw + '" height="' + ah + '" fill="none" stroke="' + (light(v.hex) ? 'rgba(0,0,0,.18)' : 'rgba(255,255,255,.28)') + '" stroke-dasharray="' + 6 * u + ' ' + 5 * u + '" stroke-width="' + 1.2 * u + '" rx="' + 4 * u + '"/>') + '<span class="sidetag">' + SIDE_NAME[S.side] + '</span>';
    oitems = list; orender = render; oidx = Math.max(0, Math.min(start || 0, list.length - 1));
    otrack.style.scrollPaddingLeft = x0 + 'px';
    var h = '<div class="ospace" style="width:' + x0 + 'px"></div>';
    list.forEach(function (it, i) { h += '<div class="oitem" data-i="' + i + '"></div>'; });
    otrack.innerHTML = h + '<div class="ospace" style="width:' + (FW - x0 - OW) + 'px"></div>';
    ofill(); requestAnimationFrame(function () { otrack.scrollTo({ left: oidx * OW }); oFx(); });
  }
  function oitemSVG(inner) { // one slider cell: the embroidery area's column of the photo, so the design sits exactly on the cap
    var G = geo(cur(), S.side), aw = G.maxW * G.k;
    return '<svg viewBox="' + (G.cx - aw / 2) + ' ' + G.vb[1] + ' ' + aw + ' ' + G.vb[3] + '" preserveAspectRatio="xMidYMid meet">' + inner + '</svg>';
  }
  function ofill() {
    otrack.querySelectorAll('.oitem').forEach(function (el) {
      var i = +el.dataset.i;
      if (Math.abs(i - oidx) <= 3) { if (!el.dataset.on) { el.innerHTML = oitemSVG(orender(oitems[i], i)); el.dataset.on = '1'; } }
      else if (el.dataset.on) { el.innerHTML = ''; delete el.dataset.on; }
    });
  }
  function orefill() { otrack.querySelectorAll('.oitem').forEach(function (c) { delete c.dataset.on; }); ofill(); }
  function oFx() { // the design in the area is clear; the ones sliding in from the sides are faint and smaller
    var c = otrack.scrollLeft + OW / 2;
    otrack.querySelectorAll('.oitem').forEach(function (el, n) {
      var d = Math.min(1, Math.abs(n * OW + OW / 2 - c) / OW);
      el.style.opacity = 1 - d * 0.75; el.style.transform = 'scale(' + (1 - d * 0.3) + ')';
    });
  }
  otrack.addEventListener('scroll', function () {
    if (oraf) return;
    oraf = requestAnimationFrame(function () {
      oraf = 0; oFx(); var i = Math.round(otrack.scrollLeft / OW);
      if (i !== oidx && i >= 0 && i < oitems.length) { oidx = i; onOPick(); ofill(); }
      $('hintswipe').style.display = 'none';
    });
  }, { passive: true });

  /* ---------- stages ---------- */
  var TOP = ['גזרה', 'צבע', 'צדדים', 'רקמה', 'סיכום'], TOP_OF = [0, 1, 2, 3, 3, 4];
  function setTop() {
    var t = TOP_OF[S.stage];
    $('stepname').textContent = (t + 1) + ' מתוך ' + TOP.length + ' · ' + TOP[t];
    $('prog').innerHTML = TOP.map(function (x, i) { return '<i class="' + (i <= t ? 'on' : '') + '"></i>'; }).join('');
    $('back').disabled = S.stage === 0;
    $('go2').hidden = true; $('go').disabled = false; $('hintswipe').style.display = '';
  }
  function label(name, sub) { $('lname').innerHTML = name; $('lcount').textContent = sub || ''; }
  function dots(n, i) { $('dots').innerHTML = n > 30 ? '' : Array.from({ length: n }, function (x, k) { return '<i class="' + (k === i ? 'on' : '') + '"></i>'; }).join(''); }
  function priceNow() {
    var v = cur(), p = v ? PRICE[v.shape] : PRICE[S.shape], list = done().map(function (s) { return S.items[s]; });
    if (S.draft && S.stage === 4 && !S.items[S.side]) list.push(S.draft);
    if (list.length) { p += Math.max.apply(null, list.map(function (it) { return ADD[it.type]; })) + EXTRA * (list.length - 1); }
    $('price').textContent = '₪' + p; $('psub').textContent = list.length ? 'כובע אחד, ' + list.length + (list.length === 1 ? ' מקום רקמה' : ' מקומות רקמה') : 'כובע אחד';
  }
  function threadsRow() {
    return '<div class="threads">' + THREADS.map(function (t) { return '<button class="th' + (t.code === S.draft.thread ? ' on' : '') + '" data-th="' + t.code + '" style="background:' + t.hex + '" aria-label="' + t.name + '"></button>'; }).join('') + '</div>';
  }
  function bindThreads() {
    $('extra').querySelectorAll('[data-th]').forEach(function (b) { b.onclick = function () {
      S.draft.thread = S.thread = b.dataset.th; $('extra').querySelectorAll('.th').forEach(function (x) { x.classList.toggle('on', x === b); }); orefill();
    }; });
  }

  function stShape() {
    S.stage = 0; setTop();
    $('qtitle').textContent = 'איזה כובע?'; $('qsub').textContent = 'מחליקים על הכובע ובוחרים גזרה'; $('extra').innerHTML = '';
    var list = ['dad', 'baseball'].map(function (k) { return VAR.find(function (x) { return x.shape === k && x.slug.indexOf('שחור') === 0; }); });
    onPick = function () { var v = items[idx]; S.shape = v.shape; label(M.shapes[v.shape].name, M.shapes[v.shape].desc + ' · ₪' + PRICE[v.shape]); dots(items.length, idx); priceNow(); };
    buildWheel(list, S.shape === 'baseball' ? 1 : 0, function (v) { return capSVG(v, 'front'); }); onPick();
    $('go').textContent = 'בחרתי ←';
  }
  function stColour() {
    S.stage = 1; setTop();
    $('qtitle').textContent = 'באיזה צבע?'; $('qsub').textContent = 'מחליקים עד שנעצרים על הצבע שאוהבים'; $('extra').innerHTML = '';
    var list = variants(), start = Math.max(0, list.findIndex(function (v) { return v.id === S.variant; }));
    onPick = function () { var v = items[idx]; S.variant = v.id; label(v.name, (idx + 1) + ' / ' + items.length); dots(items.length, idx); priceNow(); };
    buildWheel(list, start, function (v) { return capSVG(v, 'front'); }); onPick();
    $('go').textContent = 'בחרתי ←';
  }
  function stSides() { // the chosen cap turns between its 4 sides
    S.stage = 2; setTop();
    var v = cur();
    $('qtitle').textContent = 'איפה רוקמים?'; $('qsub').textContent = 'מחליקים כדי לסובב את הכובע, ובוחרים צד';
    $('extra').innerHTML = done().length ? '<p class="note">' + done().map(function (s) { return '<span class="done">✓</span> ' + SIDE_NAME[s]; }).join(' · ') + '</p>' : '<p class="note">החזית כלולה במחיר. כל מקום נוסף +₪' + EXTRA + '</p>';
    loadSides(v).then(function () {
      onPick = function () {
        var s = SIDES[idx]; S.side = s; var it = S.items[s];
        label(SIDE_NAME[s] + (it ? ' <span class="done">✓</span>' : ''), it ? (it.type === 'text' ? '"' + it.text + '"' : (GAL.find(function (g) { return g.id === it.id; }) || {}).short) : (s === 'front' ? 'עוד לא רקום' : 'ריק · +₪' + EXTRA));
        dots(4, idx); priceNow();
        $('go').textContent = (it ? 'לשנות את ה' : 'לעצב את ה') + SIDE_NAME[s] + ' ←';
        $('go2').hidden = !done().length; $('go2').textContent = 'לסיכום';
      };
      buildWheel(SIDES, Math.max(0, SIDES.indexOf(S.side)), function (s) { return capSVG(v, s, true) + '<span class="tag">' + SIDE_NAME[s] + '</span>'; }); onPick();
    });
  }
  function stType() {
    S.stage = 3; setTop();
    var v = cur();
    $('qtitle').textContent = 'מה רוקמים ב' + SIDE_NAME[S.side] + '?'; $('qsub').textContent = 'אחר כך מחליקים על הכובע ובוחרים';
    buildWheel([S.side], 0, function (s) { return capSVG(v, s, true); }); label('', ''); dots(0, 0);
    var ic = { gallery: '<svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>', text: '<svg viewBox="0 0 24 24"><path d="M5 6h14M12 6v13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>', logo: '<svg viewBox="0 0 24 24"><path d="M12 16V5m0 0l-4 4m4-4l4 4M5 19h14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>' };
    $('extra').innerHTML = '<div class="types">' + [['gallery', 'ספר הרקמות', 'מחליקים בין העיצובים'], ['text', 'טקסט', 'מחליקים בין הגופנים'], ['logo', 'הלוגו שלכם', 'בכלי המלא']].map(function (t) {
      return '<button class="type" data-t="' + t[0] + '">' + ic[t[0]] + '<b>' + t[1] + '</b><small>' + t[2] + '</small></button>'; }).join('') + '</div>' +
      (S.items[S.side] ? '<p class="note"><button class="chip" id="rm">להסיר את הרקמה מה' + SIDE_NAME[S.side] + '</button></p>' : '');
    $('extra').querySelectorAll('[data-t]').forEach(function (b) { b.onclick = function () { if (b.dataset.t === 'logo') return; stDesign(b.dataset.t); }; });
    var rm = $('rm'); if (rm) rm.onclick = function () { delete S.items[S.side]; stSides(); };
    $('go').disabled = true; $('go').textContent = 'בוחרים למעלה'; priceNow();
  }
  function stDesign(type) { // the slider
    S.stage = 4; setTop();
    var v = cur(), prev = S.items[S.side];
    S.draft = prev && prev.type === type ? JSON.parse(JSON.stringify(prev)) : { type: type, id: null, text: '', font: 0, thread: S.thread || (light(v.hex) ? '2150' : '2149') };
    $('go').textContent = 'בחרתי ←';
    if (type === 'gallery') {
      $('qtitle').textContent = 'איזו רקמה?'; $('qsub').textContent = 'הכובע נשאר, העיצובים מחליקים עליו';
      var draw = function () {
        var list = GAL.filter(function (g) { return S.cat === 'הכול' || g.c === S.cat; });
        onOPick = function () { var g = oitems[oidx]; S.draft.id = g.id; label(g.short, (oidx + 1) + ' / ' + oitems.length); dots(oitems.length, oidx); priceNow(); };
        buildSlider(list, Math.max(0, list.findIndex(function (g) { return g.id === S.draft.id; })), function (g) { return decoSVG({ type: 'gallery', id: g.id, thread: S.draft.thread }, geo(v, S.side)); });
        onOPick();
      };
      $('extra').innerHTML = '<div class="chips">' + ['הכול'].concat(CATS).map(function (c) { return '<button class="chip' + (c === S.cat ? ' on' : '') + '" data-c="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '</div>' + threadsRow();
      $('extra').querySelectorAll('[data-c]').forEach(function (b) { b.onclick = function () { S.cat = b.dataset.c; $('extra').querySelectorAll('.chip').forEach(function (x) { x.classList.toggle('on', x === b); }); draw(); }; });
      bindThreads(); draw();
    } else {
      $('qtitle').textContent = 'מה כותבים?'; $('qsub').textContent = 'כותבים, ואז מחליקים על הכובע בין הגופנים';
      $('extra').innerHTML = '<input class="field" id="txt" maxlength="18" placeholder="הקלידו כאן, למשל: אחי" value="' + esc(S.draft.text) + '" autocomplete="off">' + threadsRow();
      var drawT = function (keepFont) {
        var fl = fontsFor(S.draft.text), start = keepFont ? Math.max(0, fl.indexOf(FONTS[S.draft.font])) : 0;
        onOPick = function () { var f = oitems[oidx]; S.draft.font = FONTS.indexOf(f); label(f.name, (oidx + 1) + ' / ' + oitems.length + ' גופנים'); dots(oitems.length, oidx); priceNow(); $('go').disabled = !S.draft.text.trim(); };
        buildSlider(fl, start, function (f) { return decoSVG({ type: 'text', text: S.draft.text, font: FONTS.indexOf(f), thread: S.draft.thread }, geo(v, S.side)); });
        onOPick();
      };
      var t = $('txt'), lang = function (x) { return (hasHeb(x) ? 'h' : '') + (hasLat(x) ? 'l' : ''); }, last = lang(S.draft.text);
      t.oninput = function () {
        S.draft.text = t.value; var l = lang(t.value);
        if (l !== last) { last = l; drawT(false); return; }
        orefill(); $('go').disabled = !t.value.trim();
      };
      bindThreads(); drawT(true);
    }
  }
  function stSummary() {
    S.stage = 5; setTop();
    var v = cur();
    $('qtitle').textContent = 'הכובע שלכם'; $('qsub').textContent = 'מחליקים כדי לראות את כל הצדדים';
    var list = done().length ? done() : ['front'];
    onPick = function () { var s = items[idx], it = S.items[s]; label(SIDE_NAME[s], it ? (it.type === 'text' ? '"' + it.text + '" · ' + FONTS[it.font].name : (GAL.find(function (g) { return g.id === it.id; }) || {}).short) + ' · חוט ' + thr(it.thread).name : ''); dots(items.length, idx); };
    buildWheel(list, 0, function (s) { return capSVG(v, s, true) + '<span class="tag">' + SIDE_NAME[s] + '</span>'; }); onPick();
    $('extra').innerHTML = '<p class="note">' + M.shapes[v.shape].name + ' · ' + v.name + '. מכאן ממשיכים לכמות ולסל, כמו בכלי הנוכחי.</p>';
    $('go').textContent = 'להוסיף לסל'; $('go').disabled = true; priceNow();
  }

  $('go').onclick = function () {
    if (S.stage === 0 || S.stage === 1) { (S.stage === 0 ? stColour : stSides)(); return; }
    if (S.stage === 2) { stType(); return; }
    if (S.stage === 4) { S.items[S.side] = S.draft; S.draft = null; stSides(); }
  };
  $('go2').onclick = function () { if (S.stage === 2) stSummary(); };
  $('back').onclick = function () {
    if (S.stage === 1) stShape(); else if (S.stage === 2) stColour(); else if (S.stage === 3) stSides();
    else if (S.stage === 4) { S.draft = null; stType(); } else if (S.stage === 5) stSides();
  };

  /* ---------- load (photos through fetch → blob: the preview frame blocks direct image URLs) ---------- */
  var BASE_DATA = '{{BASE}}data/', BASE_CAPS = '{{BASE}}caps/';
  function sizes() {
    var w = Math.min(window.innerWidth, 480); SW = w * 0.74;
    var wrap = $('wheelwrap'); FW = Math.floor(Math.min(w - 24, (wrap.clientHeight || w) - 16));
    document.documentElement.style.setProperty('--sw', SW + 'px'); document.documentElement.style.setProperty('--fw', FW + 'px');
  }
  sizes(); window.addEventListener('resize', function () { sizes(); });
  Promise.all([fetch(BASE_DATA + 'cap-model.json').then(function (r) { return r.json(); }), fetch(BASE_DATA + 'gallery.json').then(function (r) { return r.json(); })]).then(function (d) {
    M = d[0];
    GAL = d[1].map(function (g) { var m = g.s.match(/viewBox="([^"]+)"/), vb = m ? m[1].trim().split(/[\s,]+/).map(Number) : [0, 0, 100, 100]; var parts = g.n.split(/\s+-\s+/), heb = parts.find(function (x) { return /[֐-׿]/.test(x); }); return { id: String(g.id), n: g.n, c: g.c, m: g.m, s: g.s, vb: vb, dw: g.dw || 0, short: (heb || parts[0]).replace(/\s*\d+(\.\d+)?\s*cm$/i, '').trim() }; });
    GAL.forEach(function (g) { if (CATS.indexOf(g.c) < 0) CATS.push(g.c); });
    return Promise.all(M.variants.map(function (v) {
      return fetch(BASE_CAPS + v.id + '-front.jpg').then(function (r) { return r.blob(); }).then(function (b) {
        VAR.push({ id: v.id, shape: v.shape, slug: v.slug, name: v.name, hex: v.hex, front: v.front, vb: v.vb, ppcm: v.ppcm, imgs: { front: URL.createObjectURL(b) } });
      });
    }));
  }).then(function () {
    var order = M.variants.map(function (v) { return v.id; }); VAR.sort(function (a, b) { return order.indexOf(a.id) - order.indexOf(b.id); });
    S.variant = VAR.find(function (v) { return v.shape === 'dad' && v.slug.indexOf('שחור') === 0; }).id;
    $('loading').remove(); sizes(); stShape();
  }).catch(function () { $('loading').textContent = 'לא הצלחנו לטעון. נסו לרענן.'; });
})();
</script>

KLSHTML;
}