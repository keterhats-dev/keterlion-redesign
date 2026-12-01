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
.prog{flex:none;height:3px;background:var(--line);margin:0 16px;border-radius:3px;overflow:hidden}
.prog i{display:block;height:100%;background:var(--ink);border-radius:3px;transition:width .4s var(--ease)}
/* the cap: always in view, the live result of every tap */
.preview{flex:none;position:relative;height:31vh;min-height:170px;max-height:310px;display:flex;justify-content:center;margin-top:4px}
.preview::after{content:"";position:absolute;bottom:14px;left:50%;width:46%;height:16px;transform:translateX(-50%);background:radial-gradient(closest-side,rgba(0,0,0,.10),transparent);pointer-events:none}
.preview svg{position:relative;z-index:1;height:100%;aspect-ratio:1;display:block}
.preview svg>image{mix-blend-mode:multiply}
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
.tile{position:relative;border:1px solid var(--line);background:var(--white);border-radius:var(--r);padding:8px 8px 10px;display:flex;flex-direction:column;align-items:center;gap:3px;text-align:center;min-width:0;box-shadow:0 1px 2px rgba(0,0,0,.03);transition:transform .15s var(--ease),box-shadow .2s,border-color .2s;animation:rise .35s var(--ease) both;animation-delay:calc(var(--i,0) * 25ms)}
@keyframes rise{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
.tile:active{transform:scale(.97)}
.tile.on{border-color:var(--ink);box-shadow:0 0 0 1px var(--ink),0 10px 24px rgba(0,0,0,.08)}
.tile.on::after{content:"";position:absolute;top:8px;left:8px;width:22px;height:22px;border-radius:50%;background:var(--ink) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M6 12.5l4 4 8-9' fill='none' stroke='white' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center/14px no-repeat}
.tile b{font-size:14px;font-weight:600;line-height:1.25;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.tile small{font-size:12px;color:var(--sub);line-height:1.25}
.tile .pr{font-size:12.5px;font-weight:500;color:var(--sub);font-variant-numeric:tabular-nums}
.tile .img{width:100%;aspect-ratio:1;display:grid;place-items:center;overflow:hidden}
.tile .img svg{width:100%;height:100%;display:block}
.tile .img svg>image{mix-blend-mode:multiply}
.tile .art{width:100%;aspect-ratio:1.35;display:grid;place-items:center;color:var(--ink)}
.tile .art svg{max-width:72%;max-height:72%}
/* list rows (the first question, "more"): modern cards with an icon, a title and the price */
.rows{display:flex;flex-direction:column;gap:10px}
.row{position:relative;display:flex;align-items:center;gap:14px;border:1px solid var(--line);background:var(--white);border-radius:var(--r);padding:14px 16px;text-align:right;box-shadow:0 1px 2px rgba(0,0,0,.03);transition:transform .15s var(--ease),box-shadow .2s,border-color .2s;animation:rise .35s var(--ease) both;animation-delay:calc(var(--i,0) * 40ms)}
.row:active{transform:scale(.98)}
.row.on{border-color:var(--ink);box-shadow:0 0 0 1px var(--ink),0 10px 24px rgba(0,0,0,.08)}
.row .ico{width:52px;height:52px;border-radius:16px;background:var(--soft);display:grid;place-items:center;flex:none}
.row .ico svg{width:26px;height:26px}
.row .ico.cap{width:64px;height:64px;background:var(--white)}
.row .ico.cap svg{width:100%;height:100%}
.row .ico.cap svg>image{mix-blend-mode:multiply}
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
.toast{position:fixed;left:50%;bottom:100px;transform:translateX(-50%);background:var(--ink);color:var(--white);padding:11px 18px;border-radius:999px;font-size:14px;z-index:25;white-space:nowrap;animation:up .3s var(--ease) both}
/* size and position: a bigger cap to work on, a slider, quick position chips */
.preview.placing{height:44vh;max-height:440px;cursor:grab}
.preview .handle{cursor:nesw-resize}
.slider{display:flex;align-items:center;gap:10px;padding:6px 2px 4px}
.slider span{font-size:13px;color:var(--sub);flex:none}
.slider input{flex:1;accent-color:var(--ink);height:28px}
.slider output{flex:none;min-width:58px;text-align:center;font-weight:600;font-variant-numeric:tabular-nums;font-size:14px}
.poschips{display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin-top:10px}
@media (max-height:700px){.preview.placing{height:38vh}}
&;min-height:150px}.q{padding-top:8px}.q h1{font-size:23px}.q p{font-size:13px}.go{min-height:52px}}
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
.preview{height:29vh;max-height:300px;margin-top:2px}
.preview::after{bottom:6px}
.q{padding:8px 18px 6px}
.q h1{font-size:24px}
.q p{font-size:13.5px;margin-top:3px}
.tiles{padding:4px 14px 12px}
.bar{padding:8px 14px 10px}
.go{min-height:54px}
.gbig{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
@media (min-width:600px){.gbig{grid-template-columns:repeat(3,minmax(0,1fr))}}
.gbig .tile{padding:6px 6px 10px}
.gbig .tile b{font-size:15px}
.gbig .tile .art{aspect-ratio:1.25}
.gbig .tile .art svg{max-width:86%;max-height:86%}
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
@media (max-height:700px){.preview{height:25vh}.q h1{font-size:21px}}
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
</style>

<div class="loading" id="loading">טוענים את הכובעים…</div>
<div class="app" id="app">
  <div class="top">
    <button class="ib" id="back" aria-label="חזרה"><svg viewBox="0 0 24 24" width="24" height="24"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <span class="stepl" id="stepl"></span>
    <button class="order" id="order"><span>ההזמנה שלי</span><i id="orderp"></i></button>
  </div>
  <div class="prog"><i id="progi"></i></div>
  <div class="preview" id="preview"></div>
  <div class="q"><h1 id="qt"></h1><p id="qs"></p></div>
  <div class="tiles" id="tiles"></div>
  <div class="bar"><button class="go" id="go"></button></div>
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
  // size: x.scale, 0.25–1 of the biggest size that fits the embroidery area (default 0.72)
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
    var vb = (v.vb && v.vb[side]) || sh.vb || [112, 112, 800, 800], p = vb[2] * 0.025; // a thin white margin: the cap fills its box (1.12: bigger choices without a smaller cap)
    return { cx: IMG / 2 + c[0], cy: IMG / 2 + c[1], k: (v.ppcm && v.ppcm[side]) || sh.ppcm, vb: [vb[0] - p, vb[1] - p, vb[2] + 2 * p, vb[3] + 2 * p], maxW: sh.maxW, maxH: sh.maxH };
  }
  var measure = document.createElement('canvas').getContext('2d');
  /* the design's box in photo px. "Large" = the biggest that fits the embroidery area (for text: letters up to 2.4 cm);
     medium and small are fixed shares of it, so the three sizes always really differ (1.12: with a long text they were all the same) */
  function sizeOf(x, G) {
    var aw = G.maxW * G.k, ah = G.maxH * G.k, f = x.scale || 0.72; // any size the customer chooses: 25%–100% of the biggest that fits
    if (x.type === 'gallery') {
      var g = GAL.find(function (q) { return q.id === x.id; }); if (!g) return null;
      var w = aw, h = w * g.vb[3] / g.vb[2]; if (h > ah) { h = ah; w = h * g.vb[2] / g.vb[3]; }
      return { w: w * f, h: h * f, g: g };
    }
    if (x.type === 'logo') { var lw = aw, lh = lw / (x.ar || 1); if (lh > ah) { lh = ah; lw = lh * (x.ar || 1); } return { w: lw * f, h: lh * f }; }
    var fo = FONTS[x.font] || FONTS[0], txt = (x.text || '').trim() || (fo.he ? 'הטקסט שלכם' : 'Your text'), fs = Math.min(ah, 2.4 * G.k) / 0.72;
    measure.font = fo.w + ' ' + fs + 'px ' + fo.css; var tw = measure.measureText(txt).width;
    if (tw > aw) { fs *= aw / tw; tw = aw; }
    // curved text (1.12): the arc's rise (sagitta) is a share of the width; letters + rise must fit the area's height
    var sag = Math.abs(x.arc || 0) / 100 * tw * 0.32, th = fs * 0.72 + sag;
    if (th > ah) { var k = ah / th; fs *= k; tw *= k; sag *= k; }
    return { w: tw * f, h: (fs * 0.72 + sag) * f, fs: fs * f, fo: fo, txt: txt, sag: sag * f, lh: fs * 0.72 * f };
  }
  var arcN = 0; // unique ids for the arc paths
  /* the free room around the design, in cm, and the position presets (share of that room) */
  // the box a rotated design takes (1.12, the owner: "rotate the logo right and left")
  function turned(x, sz) { var a = (x.rot || 0) * Math.PI / 180, c = Math.abs(Math.cos(a)), s = Math.abs(Math.sin(a)); return { w: sz.w * c + sz.h * s, h: sz.w * s + sz.h * c }; }
  function room(x, G) { var sz = sizeOf(x, G); if (!sz) return { x: 0, y: 0 }; var b = turned(x, sz); return { x: Math.max(0, (G.maxW * G.k - b.w) / 2 / G.k), y: Math.max(0, (G.maxH * G.k - b.h) / 2 / G.k) }; }
  function rotTo(x, deg) { deg = ((deg + 540) % 360) - 180; if (Math.abs(deg) < 4) deg = 0; x.rot = Math.round(deg); } // snaps straight near 0°
  var POS = [['c', 'באמצע', 0, 0], ['u', 'למעלה', 0, -1], ['d', 'למטה', 0, 1], ['r', 'ימינה', 1, 0], ['l', 'שמאלה', -1, 0]];
  function placeAt(x, G, p) { var r = room(x, G); x.dx = p[2] * r.x; x.dy = p[3] * r.y; x.pos = p[0]; }
  function fitInside(x, G) { var r = room(x, G); x.dx = Math.max(-r.x, Math.min(r.x, x.dx || 0)); x.dy = Math.max(-r.y, Math.min(r.y, x.dy || 0)); }
  function decoSVG(x, G) {
    var d = decoInner(x, G); if (!d || !x.rot) return d;
    return '<g transform="rotate(' + x.rot + ' ' + (G.cx + (x.dx || 0) * G.k) + ' ' + (G.cy + (x.dy || 0) * G.k) + ')">' + d + '</g>';
  }
  function decoInner(x, G) {
    if (!x || !x.type) return '';
    var sz = sizeOf(x, G); if (!sz) return '';
    var col = thr(x.thread).hex, sh = 'filter:drop-shadow(0 1.2px 1.2px rgba(0,0,0,.4))', cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k;
    if (x.type === 'gallery') return '<g class="deco" style="color:' + (sz.g.m ? col : 'inherit') + ';' + sh + '">' + sz.g.s.replace('<svg', '<svg x="' + (cx - sz.w / 2) + '" y="' + (cy - sz.h / 2) + '" width="' + sz.w + '" height="' + sz.h + '"') + '</g>';
    if (x.type === 'logo') return x.logo ? '<image class="deco" href="' + x.logo + '" x="' + (cx - sz.w / 2) + '" y="' + (cy - sz.h / 2) + '" width="' + sz.w + '" height="' + sz.h + '" style="' + sh + '"/>' : '';
    var tAttr = 'font-family="' + esc(sz.fo.css) + '" font-weight="' + sz.fo.w + '" font-size="' + sz.fs.toFixed(1) + '" fill="' + col + '" style="' + sh + (x.text && x.text.trim() ? '' : ';opacity:.45') + '"';
    if (x.arc && sz.sag > 0.5) {
      /* the letters on an arc, placed one by one (1.12: on some phones, Safari among them, Hebrew on an SVG textPath came out
         reversed). Visual order is worked out here: Hebrew runs right to left, digit/Latin runs keep their own order. */
      var up = x.arc > 0, s = sz.sag, w = sz.w, R = (w * w / 4 + s * s) / (2 * s);
      var toks = sz.txt.match(/[0-9A-Za-z]+|[\s\S]/g) || [], vis = (hasHeb(sz.txt) ? toks.reverse() : toks).join('');
      var chars = Array.from(vis); measure.font = sz.fo.w + ' ' + sz.fs + 'px ' + sz.fo.css;
      var ws = chars.map(function (c) { return measure.measureText(c).width; }), sum = ws.reduce(function (a, b) { return a + b; }, 0) || 1, k = w / sum;
      var ccy = up ? cy - s / 2 + R : cy + s / 2 - R, pos = -w / 2, out = '';
      chars.forEach(function (c, i) {
        var cw = ws[i] * k, d = pos + cw / 2, th = d / R; pos += cw;
        if (!c.trim()) return;
        var px = cx + R * Math.sin(th), py = up ? ccy - R * Math.cos(th) : ccy + R * Math.cos(th), deg = (up ? th : -th) * 180 / Math.PI;
        out += '<text x="' + px.toFixed(1) + '" y="' + py.toFixed(1) + '" text-anchor="middle" dominant-baseline="central" transform="rotate(' + deg.toFixed(2) + ' ' + px.toFixed(1) + ' ' + py.toFixed(1) + ')">' + esc(c) + '</text>';
      });
      return '<g class="deco" ' + tAttr + '>' + out + '</g>';
    }
    return '<text class="deco" x="' + cx + '" y="' + cy + '" text-anchor="middle" dominant-baseline="central" direction="rtl" ' + tAttr + '>' + esc(sz.txt) + '</text>';
  }
  // the size-and-position screen: a close-up of the embroidery area, so every centimetre of movement is big on screen
  function zoomVB(G) { var w = G.maxW * G.k * 1.12, h = Math.max(G.maxH * G.k * 1.9, w * 0.62); return [G.cx - w / 2, G.cy - h / 2, w, h]; } // wide and low, like the area
  function capSVG(v, side, x, cls, zoom) {
    var G = geo(v, side), vb = zoom ? zoomVB(G) : G.vb;
    return '<svg viewBox="' + vb.join(' ') + '" aria-hidden="true"><image href="' + BASE + 'caps/' + v.id + '-' + side + '.jpg" width="' + IMG + '" height="' + IMG + '"/>' + (x ? decoSVG(x, G).replace('class="deco"', 'class="deco ' + (cls || '') + '"') : '') + '</svg>';
  }
  function placing() { return STEPS[stepI] === 'place' && !!it(); }
  // the design can be moved and resized on the cap from the moment it is there (1.12, the owner: 'from the start')
  function editable() { var st = STEPS[stepI], x = it(); return ['design', 'cap', 'thread', 'place'].indexOf(st) >= 0 && !!x && (x.type === 'gallery' ? !!x.id : x.type === 'logo' ? !!x.logo : true); }
  /* the cap stays clean (1.12, the owner: "the tool takes over the whole preview, it should look light, pleasant, simple
     and modern"): only while the design is touched (or on the size-and-position screen) a thin frame with ONE small corner
     circle shows (drag it: size and angle together); the embroidery area shows only while moving */
  var sel = false, selT = 0;
  function showSel() { clearTimeout(selT); sel = true; }
  function hideSelLater() { clearTimeout(selT); selT = setTimeout(function () { sel = false; if (!drag && !pinch) drawPreview(false); }, 2200); }
  function drawPreview(pop) {
    var v = cur(), x = it(), G = geo(v, S.side), sz = x && x.type && sizeOf(x, G), svg = capSVG(v, S.side, x, pop ? 'pop' : ''), vbw = G.vb[2]; // the whole cap on every screen (1.12: the owner did not like the close-up)
    var on = editable() && sz && (sel || placing());
    if (on) {
      var osv = $('preview').querySelector('svg'), u = vbw / ((osv && osv.getBoundingClientRect().height) || $('preview').clientHeight || 300);
      var aw = G.maxW * G.k, ah = G.maxH * G.k, cx = G.cx + (x.dx || 0) * G.k, cy = G.cy + (x.dy || 0) * G.k, pad = 4 * u;
      var ink = light(v.hex) ? 'rgba(0,0,0,.35)' : 'rgba(255,255,255,.55)', line = light(v.hex) ? 'rgba(17,17,17,.7)' : 'rgba(255,255,255,.9)';
      var hx = cx + sz.w / 2 + pad, hy = cy + sz.h / 2 + pad, moving = !!(drag || pinch);
      var cut = svg.lastIndexOf('</svg>'); // before the cap's own closing tag (a book design is an svg of its own)
      svg = svg.slice(0, cut) +
        (moving || placing() ? '<rect x="' + (G.cx - aw / 2) + '" y="' + (G.cy - ah / 2) + '" width="' + aw + '" height="' + ah + '" fill="none" stroke="' + ink + '" stroke-width="' + u + '" stroke-dasharray="' + 4 * u + ' ' + 4 * u + '" rx="' + 6 * u + '"/>' : '') +
        '<g transform="rotate(' + (x.rot || 0) + ' ' + cx + ' ' + cy + ')">' +
        '<rect x="' + (cx - sz.w / 2 - pad) + '" y="' + (cy - sz.h / 2 - pad) + '" width="' + (sz.w + 2 * pad) + '" height="' + (sz.h + 2 * pad) + '" fill="none" stroke="' + line + '" stroke-width="' + u + '" rx="' + 4 * u + '"/>' +
        '<g class="handle"><circle cx="' + hx + '" cy="' + hy + '" r="' + 18 * u + '" fill="rgba(0,0,0,0)"/>' +
        '<circle cx="' + hx + '" cy="' + hy + '" r="' + 8 * u + '" fill="#fff" stroke="rgba(0,0,0,.18)" stroke-width="' + 0.8 * u + '" style="filter:drop-shadow(0 1px 2px rgba(0,0,0,.25))"/>' +
        '<path d="M' + (hx - 3 * u) + ',' + (hy + 1 * u) + ' A' + 3.2 * u + ',' + 3.2 * u + ' 0 1,1 ' + (hx + 1 * u) + ',' + (hy + 3 * u) + '" stroke="#111" stroke-width="' + 1.1 * u + '" fill="none" stroke-linecap="round"/></g>' +
        '</g></svg>';
    }
    var tagT = LABEL[S.side] + (sz ? ' · ' + (sz.w / G.k).toFixed(1) + ' × ' + (sz.h / G.k).toFixed(1) + ' ס״מ' : ' · אזור רקמה עד ' + G.maxW + ' × ' + G.maxH + ' ס״מ');
    if (editable() && sz && !S.touched) tagT = touch ? 'נוגעים בעיצוב כדי להזיז · מהעיגול מגדילים ומסובבים' : 'גוררים את העיצוב · מהעיגול מגדילים ומסובבים';
    if (edge && (drag || pinch)) tagT = 'זה הגבול של אזור הרקמה · כדי להזיז עוד, מקטינים את העיצוב';
    $('preview').innerHTML = svg + '<span class="ptag">' + tagT + '</span>';
    $('preview').classList.toggle('placing', placing());
    var rs = $('rot'); if (rs && x) { rs.value = x.rot || 0; $('rotv').textContent = (x.rot || 0) + '°'; }
    var sl = $('scale'); if (sl && x) { sl.value = Math.round((x.scale || 0.72) * 100); $('scalev').textContent = sz ? (sz.w / G.k).toFixed(1) + ' ס״מ' : ''; }
  }

  /* ---------- price (as in the plugin) ---------- */
  function perCap() {
    var v = cur(), l = done(); if (!l.length) return PRICE[v.shape];
    var first = S.qty === 1 ? Math.max.apply(null, l.map(function (s) { return ADD[S.items[s].type]; })) : (S.qty <= 5 ? 50 : S.qty <= 9 ? 10 : 0);
    return PRICE[v.shape] + first + EXTRA * (l.length - 1);
  }

  /* ---------- the screens: one question each ---------- */
  var STEPS = ['type', 'design', 'cap', 'thread', 'place', 'more', 'qty', 'sum'], stepI = 0, stack = [];
  var STEP_NAME = { type: 'הרקמה', design: 'הרקמה', cap: 'הכובע', thread: 'צבע החוט', place: 'גודל ומיקום', more: 'עוד רקמה', qty: 'כמות', sum: 'סיכום' };
  function needThread() { var x = it(); if (!x || x.type === 'logo') return false; if (x.type === 'gallery') { var g = GAL.find(function (q) { return q.id === x.id; }); return !!(g && g.m); } return true; }
  function show(name, noPush) {
    if (!noPush && STEPS[stepI] !== name) stack.push({ step: STEPS[stepI], side: S.side });
    stepI = STEPS.indexOf(name); render(true);
    $('tiles').scrollTop = 0;
  }
  function nextAfter(name) { // the order of the questions; thread only when it matters; the cap is asked once
    if (name === 'type') return 'design';
    if (name === 'design') return !S.capChosen ? 'cap' : (needThread() ? 'thread' : 'place'); // the cap is asked once, after the first design (on any side)
    if (name === 'cap') { S.capChosen = true; return needThread() ? 'thread' : 'place'; }
    if (name === 'thread') return 'place';
    if (name === 'place') return 'more';
    if (name === 'more') return 'qty';
    return 'sum';
  }
  var ICON = {
    gallery: '<svg viewBox="0 0 24 24"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>',
    text: '<svg viewBox="0 0 24 24"><path d="M5 6h14M12 6v13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    logo: '<svg viewBox="0 0 24 24"><path d="M12 16V5m0 0l-4 4m4-4l4 4M5 19h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
  };
  var CHEV = '<svg class="chev" viewBox="0 0 24 24" width="20" height="20"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  var n = 0; // tile index, for the staggered entrance
  function tile(attrs, on, inner) { return '<button class="tile' + (on ? ' on' : '') + '" style="--i:' + (n++) + '" ' + attrs + '>' + inner + '</button>'; }
  function row(attrs, on, ico, title, sub, price) { return '<button class="row' + (on ? ' on' : '') + '" style="--i:' + (n++) + '" ' + attrs + '>' + ico + '<span class="tx"><b>' + title + '</b><small>' + sub + '</small></span><span class="pr">' + price + '</span>' + CHEV + '</button>'; }
  function fontTiles(x) {
    var fl = fontsFor(x.text), sample = (x.text || '').trim() || 'כתרליון';
    return fl.map(function (f) { var i = FONTS.indexOf(f); return tile('data-font="' + i + '"', x.font === i, '<span class="fontsample" style="font-family:' + esc(f.css) + ';font-weight:' + f.w + '">' + esc(f.he || hasLat(sample) ? sample.slice(0, 8) : 'Abc') + '</span><small>' + esc(f.name) + '</small>'); }).join('');
  }

  function render(pop) {
    var name = STEPS[stepI], v = cur(), x = it(), h = '', q = ['', ''], go = 'המשך', goOn = true, gold = false, G = geo(v, S.side);
    n = 0;
    if (name === 'type') {
      var others = done().filter(function (s) { return s !== S.side; }).length;
      var firstOne = !done().length;
      q = firstOne ? ['מה רוקמים על הכובע?', 'בוחרים אחת, ורואים אותה מיד על הכובע'] : ['מה רוקמים ' + ON[S.side] + '?', 'כל מקום נוסף +₪' + EXTRA];
      // the first design can go on any side (1.12): a quiet row, the front already chosen; a tap turns the cap
      h = (firstOne ? '<div class="sidepick" role="radiogroup" aria-label="איפה רוקמים">' + SIDES.map(function (s) { return '<button class="sp' + (S.side === s ? ' on' : '') + '" data-firstside="' + s + '" role="radio" aria-checked="' + (S.side === s) + '">' + LABEL[s] + '</button>'; }).join('') + '</div>' : '') +
        '<div class="rows">' + [['gallery', 'ספר הרקמות', 'עשרות עיצובים ישראליים שלנו'], ['text', 'שם או טקסט', 'כותבים, ובוחרים גופן'], ['logo', 'הלוגו שלכם', 'מעלים קובץ, ואנחנו מכינים לרקמה']].map(function (t) {
        return row('data-type="' + t[0] + '"', x && x.type === t[0], '<span class="ico">' + ICON[t[0]] + '</span>', t[1], t[2], '+₪' + (others ? EXTRA : ADD[t[0]]));
      }).join('') + '</div><p class="hint">אין מינימום. אפשר להזמין גם כובע אחד.</p>';
      goOn = false; go = 'בוחרים אחת למעלה';
    }
    if (name === 'design' && x.type === 'gallery') {
      q = ['בחרו עיצוב', 'לוחצים על עיצוב ורואים אותו על הכובע'];
      var list = GAL.filter(function (g) { return S.cat === 'הכול' || g.c === S.cat; });
      h = '<div class="cats">' + ['הכול'].concat(CATS).map(function (c) { return '<button class="cat' + (c === S.cat ? ' on' : '') + '" data-cat="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '</div>' +
        '<div class="grid gbig">' + list.map(function (g) { return tile('data-id="' + g.id + '"', x.id === g.id, '<span class="art">' + g.s + '</span><b>' + esc(g.short) + '</b>'); }).join('') + '</div>';
      goOn = !!x.id; go = x.id ? 'בחרתי' : 'בוחרים עיצוב';
    }
    if (name === 'design' && x.type === 'text') {
      q = ['מה כותבים?', 'כותבים, ולוחצים על הגופן שאוהבים'];
      h = '<input class="field" id="txt" maxlength="18" placeholder="כותבים כאן" value="' + esc(x.text || '') + '" autocomplete="off" enterkeyhint="done">' +
        '<div class="arcs">' + [[0, 'ישר', 'M4,14 H28'], [1, 'קשת למעלה', 'M4,18 Q16,4 28,18'], [-1, 'קשת למטה', 'M4,8 Q16,22 28,8']].map(function (a) {
          var on = Math.sign(x.arc || 0) === a[0];
          return '<button class="arc' + (on ? ' on' : '') + '" data-arc="' + a[0] + '"><svg viewBox="0 0 32 24" width="32" height="24"><path d="' + a[2] + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span>' + a[1] + '</span></button>';
        }).join('') + '</div>' +
        '<div class="slider" id="arcrow"' + (x.arc ? '' : ' hidden') + '><span>מעט</span><input type="range" id="arcamt" min="15" max="100" step="1" value="' + Math.abs(x.arc || 45) + '" aria-label="כמה עיגול"><span>הרבה</span></div>' +
        '<div class="grid gbig" id="fontgrid">' + fontTiles(x) + '</div><p class="hint warn" id="mixwarn"' + (hasHeb(x.text) && hasLat(x.text) ? '' : ' hidden') + '>עברית או אנגלית, לא שתיהן יחד</p>';
      goOn = textOk(x); go = goOn ? 'בחרתי' : 'כותבים קודם';
    }
    if (name === 'design' && x.type === 'logo') {
      q = ['הלוגו שלכם', 'PNG או JPG. בסקיצה נכין אותו לרקמה'];
      h = '<label class="upload"><input type="file" id="file" accept="image/png,image/jpeg" hidden><span class="ico">' + ICON.logo + '</span><b>' + (x.logo ? 'להחליף לוגו' : 'לוחצים להעלאת לוגו') + '</b><small>עד 10MB · אותיות בגובה 0.8 ס״מ לפחות · עד 4 צבעים</small></label>' +
        '<p class="hint">שולחים לכם סקיצה ב-WhatsApp לפני שרוקמים</p>';
      goOn = !!x.logo; go = x.logo ? 'בחרתי' : 'מעלים קודם';
    }
    if (name === 'cap') {
      q = ['איזה כובע?', 'לוחצים על הכובע שאוהבים'];
      h = '<div class="cats">' + Object.keys(M.shapes).map(function (k) { return '<button class="cat' + (S.capTab === k ? ' on' : '') + '" data-captab="' + k + '">' + esc(M.shapes[k].name) + ' · ₪' + PRICE[k] + '</button>'; }).join('') + '</div>' +
        '<div class="grid gbig">' + VAR.filter(function (q2) { return q2.shape === S.capTab; }).map(function (cv) {
          return tile('data-variant="' + cv.id + '"', cv.id === S.variant, '<span class="img">' + capSVG(cv, S.side, S.items[S.side]) + '</span><b>' + esc(cv.name) + '</b>');
        }).join('') + '</div>';
    }
    if (name === 'thread') {
      q = ['באיזה צבע לרקום?', 'לוחצים על צבע החוט'];
      h = '<div class="grid gthr">' + THREADS.map(function (t) { return tile('data-thread="' + t.code + '"', x.thread === t.code, '<span class="chip" style="--c:' + t.hex + '"></span><small>' + esc(t.name) + '</small>'); }).join('') + '</div>';
    }
    if (name === 'place') { // one screen: drag the design anywhere in the area, resize with the handle, the slider or two fingers
      q = ['גודל ומיקום', touch ? 'גוררים את העיצוב באצבע · מהעיגול בפינה מגדילים ומסובבים' : 'גוררים את העיצוב עם העכבר · מהעיגול בפינה מגדילים ומסובבים'];
      h = '<div class="slider"><span>קטן</span><input type="range" id="scale" min="25" max="100" step="1" value="' + Math.round((x.scale || 0.72) * 100) + '" aria-label="גודל"><span>גדול</span><output id="scalev"></output></div>' +
        '<div class="slider"><span>↺</span><input type="range" id="rot" min="-180" max="180" step="1" value="' + (x.rot || 0) + '" aria-label="סיבוב"><span>↻</span><output id="rotv"></output></div>' +
        '<div class="poschips"><button class="cat" data-straight="1">ישר</button>' + POS.map(function (p) { return '<button class="cat" data-pos="' + p[0] + '">' + p[1] + '</button>'; }).join('') + '</div>';
    }
    if (name === 'more') {
      q = ['לרקום עוד משהו?', 'עוד רקמה במקום נוסף, +₪' + EXTRA + ' לכל מקום'];
      h = '<div class="rows">' + SIDES.filter(function (s) { return done().indexOf(s) < 0 || s !== done()[0]; }).map(function (s) { // every side but the first one designed
        var has = done().indexOf(s) >= 0, xi = S.items[s];
        return row('data-side="' + s + '"', has, '<span class="ico cap">' + capSVG(v, s, xi) + '</span>', LABEL[s], has ? (xi.type === 'text' ? '"' + esc(xi.text) + '"' : xi.type === 'logo' ? 'הלוגו שלכם' : esc((GAL.find(function (g) { return g.id === xi.id; }) || {}).short || '')) : 'שם, תאריך, לוגו קטן', has ? 'לשנות' : '+₪' + EXTRA);
      }).join('') + '</div>';
      go = done().length > 1 ? 'המשך' : 'לא, תודה';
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
      h = orderHTML(true); go = 'הוספה לסל'; gold = true;
    }
    $('qt').textContent = q[0]; $('qs').textContent = q[1];
    $('tiles').innerHTML = h;
    setGo(go, goOn, gold);
    $('back').disabled = stack.length === 0;
    $('stepl').textContent = STEP_NAME[name] + (S.side !== 'front' && stepI < 5 ? ' · ' + LABEL[S.side] : '');
    $('progi').style.width = Math.round((stepI + 1) / STEPS.length * 100) + '%';
    drawPreview(pop);
    bind();
  }
  function setGo(label, on, gold) {
    var pc = perCap();
    $('go').innerHTML = '<span>' + label + (on && !gold ? ' ←' : '') + '</span><span class="gp">₪' + pc * S.qty + '</span>';
    $('go').disabled = !on; $('go').classList.toggle('gold', !!gold);
    $('orderp').textContent = '₪' + pc * S.qty;
  }
  function textOk(x) { return !!(x.text || '').trim() && !(hasHeb(x.text) && hasLat(x.text)); }
  function orderHTML(withEdit) {
    var v = cur(), l = done(), h = '<div class="lines"><div class="line"><span class="t">' + esc(M.shapes[v.shape].name) + '<small>' + esc(v.name) + '</small></span><span class="p">₪' + PRICE[v.shape] + '</span>' + (withEdit ? '<button class="edit" data-edit="cap">לשנות</button>' : '') + '</div>';
    l.forEach(function (s, i) {
      var x = S.items[s], d = x.type === 'gallery' ? (GAL.find(function (g) { return g.id === x.id; }) || {}).short : x.type === 'text' ? '"' + x.text + '" · ' + FONTS[x.font].name + (x.arc ? ' · קשת ' + (x.arc > 0 ? 'למעלה ' : 'למטה ') + Math.abs(x.arc) + '%' : '') : 'הלוגו שלכם';
      h += '<div class="line"><span class="t">' + LABEL[s] + '<small>' + esc(d) + (x.type !== 'logo' ? ' · חוט ' + thr(x.thread).name : '') + '</small></span><span class="p">+₪' + (i === 0 ? (S.qty === 1 ? Math.max.apply(null, l.map(function (q) { return ADD[S.items[q].type]; })) : perCap() - PRICE[v.shape] - EXTRA * (l.length - 1)) : EXTRA) + '</span>' + (withEdit ? '<button class="edit" data-editside="' + s + '">לשנות</button>' : '') + '</div>';
    });
    h += '<div class="line"><span class="t">כמות</span><span class="p">× ' + S.qty + '</span>' + (withEdit ? '<button class="edit" data-edit="qty">לשנות</button>' : '') + '</div></div>';
    return h + '<div class="total"><span>סה״כ</span><span>₪' + perCap() * S.qty + '</span></div><p class="hint">אחרי ההזמנה שולחים סקיצה ב-WhatsApp, ורוקמים רק אחרי שתאשרו</p>';
  }

  /* ---------- taps ---------- */
  function keep(fn) { var sc = $('tiles').scrollTop; fn(); $('tiles').scrollTop = sc; }
  function bind() {
    var T = $('tiles'), x = it();
    T.querySelectorAll('[data-type]').forEach(function (b) { b.onclick = function () {
      var t = b.dataset.type, prev = S.items[S.side];
      if (!prev || prev.type !== t) S.items[S.side] = { type: t, id: null, text: '', font: 0, thread: light(cur().hex) ? '2150' : '2149', scale: t === 'text' ? 0.72 : 0.5, pos: 'c', dx: 0, dy: 0, logo: null };
      show('design'); // one tap = the next question
    }; });
    T.querySelectorAll('[data-cat]').forEach(function (b) { b.onclick = function () { S.cat = b.dataset.cat; render(); }; });
    T.querySelectorAll('[data-id]').forEach(function (b) { b.onclick = function () { x.id = b.dataset.id; x.dx = x.dy = 0; x.pos = 'c'; keep(function () { render(true); }); }; });
    bindFonts();
    T.querySelectorAll('[data-firstside]').forEach(function (b) { b.onclick = function () { S.side = b.dataset.firstside; render(true); }; });
    T.querySelectorAll('[data-arc]').forEach(function (b) { b.onclick = function () { // straight / arc up / arc down
      var sg = +b.dataset.arc; x.arc = sg ? sg * (Math.abs(x.arc || 0) || 45) : 0;
      T.querySelectorAll('[data-arc]').forEach(function (c) { c.classList.toggle('on', c === b); }); $('arcrow').hidden = !sg;
      fitInside(x, geo(cur(), S.side)); drawPreview(true);
    }; });
    var am = $('arcamt'); if (am) am.oninput = function () { x.arc = Math.sign(x.arc || 1) * +am.value; fitInside(x, geo(cur(), S.side)); drawPreview(false); };
    var tx = $('txt'); if (tx) tx.oninput = function () { // typing: only the font samples and the cap change, the field (and the keyboard) stay
      var was = fontsFor(x.text).length; x.text = tx.value;
      if (fontsFor(x.text).indexOf(FONTS[x.font]) < 0) x.font = FONTS.indexOf(fontsFor(x.text)[0]);
      $('fontgrid').innerHTML = fontTiles(x); bindFonts();
      $('mixwarn').hidden = !(hasHeb(x.text) && hasLat(x.text));
      fitInside(x, geo(cur(), S.side)); drawPreview(false);
      setGo(textOk(x) ? 'בחרתי' : 'כותבים קודם', textOk(x));
    };
    var fi = $('file'); if (fi) fi.onchange = function () {
      var f = fi.files[0]; if (!f) return; var r = new FileReader();
      r.onload = function () { var im = new Image(); im.onload = function () { x.logo = r.result; x.ar = im.naturalWidth / im.naturalHeight; render(true); }; im.src = r.result; };
      r.readAsDataURL(f);
    };
    T.querySelectorAll('[data-captab]').forEach(function (b) { b.onclick = function () { S.capTab = b.dataset.captab; render(); }; });
    T.querySelectorAll('[data-variant]').forEach(function (b) { b.onclick = function () { S.variant = +b.dataset.variant; S.shape = cur().shape; keep(function () { render(true); }); }; });
    T.querySelectorAll('[data-thread]').forEach(function (b) { b.onclick = function () { x.thread = b.dataset.thread; keep(function () { render(true); }); }; });
    var ro = $('rot'); if (ro) ro.oninput = function () { rotTo(x, +ro.value); fitInside(x, geo(cur(), S.side)); drawPreview(false); };
    T.querySelectorAll('[data-straight]').forEach(function (b) { b.onclick = function () { x.rot = 0; fitInside(x, geo(cur(), S.side)); drawPreview(true); }; });
    var sl = $('scale'); if (sl) sl.oninput = function () { x.scale = +sl.value / 100; fitInside(x, geo(cur(), S.side)); drawPreview(false); };
    T.querySelectorAll('[data-pos]').forEach(function (b) { b.onclick = function () { placeAt(x, geo(cur(), S.side), POS.find(function (q) { return q[0] === b.dataset.pos; })); drawPreview(true); }; });
    T.querySelectorAll('[data-side]').forEach(function (b) { b.onclick = function () { stack.push({ step: 'more', side: S.side }); S.side = b.dataset.side; stepI = STEPS.indexOf('type'); render(true); }; });
    T.querySelectorAll('[data-q]').forEach(function (b) { b.onclick = function () { S.qty = Math.max(1, Math.min(23, S.qty + +b.dataset.q)); render(); }; });
    T.querySelectorAll('[data-qset]').forEach(function (b) { b.onclick = function () { S.qty = +b.dataset.qset; render(); }; });
    T.querySelectorAll('[data-edit]').forEach(function (b) { b.onclick = function () { closeSheet(); S.side = 'front'; show(b.dataset.edit); }; });
    T.querySelectorAll('[data-editside]').forEach(function (b) { b.onclick = function () { closeSheet(); S.side = b.dataset.editside; show('design'); }; });
  }
  function bindFonts() {
    var x = it();
    $('tiles').querySelectorAll('[data-font]').forEach(function (b) { b.onclick = function () {
      x.font = +b.dataset.font; fitInside(x, geo(cur(), S.side));
      $('tiles').querySelectorAll('[data-font]').forEach(function (c) { c.classList.toggle('on', c === b); });
      drawPreview(true);
    }; });
  }
  $('go').onclick = function () {
    var name = STEPS[stepI];
    if (name === 'sum') { toast('בהדמיה לא מוסיפים לסל באמת. בכלי זה יעבור לסל ולתשלום'); return; }
    if (name === 'place' && done().length > 1) { stack.push({ step: 'place', side: S.side }); S.side = done()[0]; stepI = STEPS.indexOf('more'); render(true); return; } // back to the first place, the cap shows it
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

  /* on the cap: one finger moves the design, the gold circle resizes it, the white circle rotates it,
     two fingers resize and rotate together (like a photo on a phone); all clamped to the embroidery area */
  var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  var drag = null, pts = {}, pinch = null, edge = false;
  function clampScale(s) { return Math.max(0.25, Math.min(1, s)); }
  function ang(ax, ay, bx, by) { return Math.atan2(by - ay, bx - ax) * 180 / Math.PI; }
  $('preview').addEventListener('pointerdown', function (e) {
    if (!editable() || (e.target.closest && e.target.closest('.zoom'))) return;
    e.preventDefault(); pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var x = it(), ids = Object.keys(pts);
    if (ids.length === 2) { // second finger: pinch and turn
      showSel(); var a = pts[ids[0]], b = pts[ids[1]]; pinch = { d: Math.hypot(a.x - b.x, a.y - b.y) || 1, s: x.scale || 0.72, a: ang(a.x, a.y, b.x, b.y), r: x.rot || 0 }; drag = null; return;
    }
    var svg = $('preview').querySelector('svg'), m = svg && svg.getScreenCTM(); if (!m) return;
    var G = geo(cur(), S.side), cx = (G.cx + (x.dx || 0) * G.k) * m.a + m.e, cy = (G.cy + (x.dy || 0) * G.k) * m.d + m.f;
    var mode = e.target.closest && e.target.closest('.handle') ? 'both' : 'move'; // the one corner circle: size and angle together
    showSel();
    drag = { mode: mode, x: e.clientX, y: e.clientY, dx: x.dx || 0, dy: x.dy || 0, s: x.scale || 0.72, r: x.rot || 0, k: G.k * m.a, cx: cx, cy: cy, d0: Math.hypot(e.clientX - cx, e.clientY - cy) || 1, a0: ang(cx, cy, e.clientX, e.clientY) };
    drawPreview(false); // the thin frame shows as soon as the design is touched
  });
  window.addEventListener('pointermove', function (e) {
    if (!editable() || !pts[e.pointerId]) return;
    pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var x = it(), G = geo(cur(), S.side), ids = Object.keys(pts);
    if (pinch && ids.length >= 2) {
      var a = pts[ids[0]], b = pts[ids[1]];
      x.scale = clampScale(pinch.s * (Math.hypot(a.x - b.x, a.y - b.y) || 1) / pinch.d); rotTo(x, pinch.r + ang(a.x, a.y, b.x, b.y) - pinch.a);
      fitInside(x, G); drawPreview(false); return;
    }
    if (!drag) return;
    if (drag.mode === 'both') { x.scale = clampScale(drag.s * Math.hypot(e.clientX - drag.cx, e.clientY - drag.cy) / drag.d0); rotTo(x, drag.r + ang(drag.cx, drag.cy, e.clientX, e.clientY) - drag.a0); }
    else if (drag.mode === 'rot') rotTo(x, drag.r + ang(drag.cx, drag.cy, e.clientX, e.clientY) - drag.a0);
    else { // move; at the edge of the embroidery area say so, instead of the design just stopping
      var wx = drag.dx + (e.clientX - drag.x) / drag.k, wy = drag.dy + (e.clientY - drag.y) / drag.k, rm = room(x, G);
      edge = Math.abs(wy) > rm.y + 0.05 || Math.abs(wx) > rm.x + 0.05;
      x.dx = wx; x.dy = wy; x.pos = 'free';
    }
    fitInside(x, G); drawPreview(false);
  });
  $('preview').addEventListener('click', function (e) { // − / + and ↺ ↻ on the cap
    var b = e.target.closest && e.target.closest('[data-z],[data-r]'); if (!b || !editable()) return;
    var x = it();
    if (b.dataset.z) x.scale = clampScale((x.scale || 0.72) + 0.08 * +b.dataset.z); else rotTo(x, (x.rot || 0) + +b.dataset.r);
    S.touched = true; fitInside(x, geo(cur(), S.side)); drawPreview(false);
  });
  function up(e) {
    if ((drag || pinch) && !S.touched) { S.touched = true; setTimeout(function () { drawPreview(false); }, 0); }
    edge = false; var had = !!(drag || pinch); delete pts[e.pointerId]; if (Object.keys(pts).length < 2) pinch = null; if (!Object.keys(pts).length) drag = null;
    if (had && !drag && !pinch) { drawPreview(false); hideSelLater(); } // the dashed area goes, the frame fades a moment later
  }
  window.addEventListener('pointerup', up); window.addEventListener('pointercancel', up);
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
