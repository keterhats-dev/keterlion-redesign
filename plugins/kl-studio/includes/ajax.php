<?php
/**
 * wc-ajax endpoints (they run with the WooCommerce session and cart loaded):
 *   ?wc-ajax=kls_upload       logo upload (PNG/JPG) → token
 *   ?wc-ajax=kls_add_to_cart  validated design → cart line
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wc_ajax_kls_upload', 'kls_ajax_upload' );
add_action( 'wc_ajax_kls_add_to_cart', 'kls_ajax_add_to_cart' );
add_action( 'wc_ajax_kls_cart', 'kls_ajax_cart' );

/**
 * ?wc-ajax=kls_cart: the cart as a side drawer in the tool (3.12, the owner: "when adding to the cart, the site's cart
 * opens and updates, as in hatstore; ours takes you out of the design"). Returns the lines and the total; op=qty sets a
 * line's quantity (the price per cap is worked out again by the cart), op=remove takes a line out.
 */
function kls_ajax_cart() {
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	$cart = WC()->cart;
	if ( ! $cart ) {
		kls_fail( 'הסל לא זמין כרגע.' );
	}
	$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	if ( $op && ! $cart->get_cart_item( $key ) ) {
		kls_fail( 'השורה הזאת כבר לא בסל.' );
	}
	if ( 'remove' === $op ) {
		$cart->remove_cart_item( $key );
	} elseif ( 'qty' === $op ) {
		$line = $cart->get_cart_item( $key );
		$qty  = max( 1, (int) ( $_POST['qty'] ?? 1 ) );
		if ( ! empty( $line['kls'] ) ) {
			$qty = min( $qty, (int) kls_settings()['max_qty'] );
		}
		$cart->set_quantity( $key, $qty, false );
	}
	wp_send_json_success( kls_cart_payload() );
}

/** The cart as the drawer draws it. Also sent back with "add to cart", so the drawer opens without a second request (speed, 6.12) */
function kls_cart_payload() {
	$cart = WC()->cart;
	$cart->calculate_totals();
	$lines = array();
	foreach ( $cart->get_cart() as $k => $line ) {
		$p    = $line['data'];
		$img  = ! empty( $line['kls']['previews'] ) ? ( $line['kls']['previews']['front'] ?? reset( $line['kls']['previews'] ) ) : wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' );
		$info = array();
		if ( ! empty( $line['kls']['design']['items'] ) ) { // a designed cap: short, in the customer's words (the cart page keeps the production details)
			$labels = kls_sides();
			foreach ( $line['kls']['design']['items'] as $side => $it ) {
				$t = kls_colour( $it['thread'] ?? '' );
				if ( 'gallery' === $it['type'] ) {
					$g = kls_gallery()[ $it['id'] ] ?? null;
					$what = 'ספר הרקמות: ' . ( $g ? kls_design_name( $g ) : '' );
				} elseif ( 'text' === $it['type'] ) {
					$what = '"' . $it['text'] . '"' . ( ! empty( $it['text2'] ) ? ' / "' . $it['text2'] . '"' : '' );
				} else {
					$what = 'הלוגו שלכם';
				}
				$info[] = kls_side_label( $side, $line['kls']['design'] ) . ': ' . $what . ( $t && 'logo' !== $it['type'] ? ( empty( $it['print'] ) ? ', חוט ' : ', צבע ' ) . $t['name'] : ( 'logo' === $it['type'] && ! empty( $it['print'] ) ? ', בצבע מלא' : '' ) );
			}
		} else {
			foreach ( apply_filters( 'woocommerce_get_item_data', array(), $line ) as $d ) {
				$info[] = html_entity_decode( wp_strip_all_tags( ( isset( $d['key'] ) ? $d['key'] . ': ' : '' ) . ( $d['display'] ?? $d['value'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );
			}
		}
		$sub = array();
		foreach ( $line['variation_id'] ? $p->get_variation_attributes() : array() as $attr => $val ) {
			$tax = str_replace( 'attribute_', '', $attr );
			$term = taxonomy_exists( $tax ) ? get_term_by( 'slug', $val, $tax ) : false;
			$val  = trim( preg_replace( '/[\s\-]+\d+$/u', '', $term ? $term->name : urldecode( $val ) ) ); // a value like "שחור 1" shows as "שחור", as on the checkout page (UX review 6.12)
			if ( '' !== $val && ! is_numeric( $val ) ) {
				$sub[] = $val;
			}
		}
		$parent  = $line['variation_id'] ? wc_get_product( $line['product_id'] ) : $p;
		$lines[] = array(
			'key'   => $k,
			'name'  => $parent ? $parent->get_name() : $p->get_name(),
			'sub'   => implode( ' · ', $sub ),
			'info'  => $info,
			'img'   => $img ? $img : wc_placeholder_img_src(),
			'qty'   => (int) $line['quantity'],
			'each'  => (float) $p->get_price(),
			'total' => (float) $line['line_total'] + (float) $line['line_tax'],
			'max'   => ! empty( $line['kls'] ) ? (int) kls_settings()['max_qty'] : 0,
			'per'   => kls_is_shirt( $line['kls']['design'] ?? null ) ? 'לחולצה' : 'לכובע',
		);
	}
	return array(
		'lines'    => $lines,
		'total'    => (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax(),
		'count'    => $cart->get_cart_contents_count(),
		'checkout' => wc_get_checkout_url(),
		'cart'     => wc_get_cart_url(),
	);
}

/**
 * The studio page can be served from a cache, so a guest's nonce may be old.
 * Logged-in users must send a valid nonce; guests must at least come from this site.
 */
function kls_check_request() {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( wp_verify_nonce( $nonce, 'kls' ) ) {
		return true;
	}
	// no valid nonce (a page cached for a guest, or a login in another tab): the request must at least come from this site.
	// Before 6.12 a logged-in customer with an old nonce was refused outright.
	$from = isset( $_SERVER['HTTP_ORIGIN'] ) ? wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : ( isset( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( $_SERVER['HTTP_REFERER'] ) : '' );
	return $from && wp_parse_url( $from, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST );
}

/**
 * Up to $max requests an hour from one address (uploads and adds to cart write files): a guest cannot fill the disk (test 6.12).
 */
function kls_rate_limit( $what, $max ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
	$key = 'kls_rl_' . $what . '_' . md5( $ip . wp_salt( 'nonce' ) );
	$r   = get_transient( $key );
	$r   = is_array( $r ) && $r[1] > time() - HOUR_IN_SECONDS ? $r : array( 0, time() ); // [ count, window start ]
	if ( $r[0] >= $max ) {
		kls_fail( 'יותר מדי ניסיונות בזמן קצר. נסו שוב בעוד שעה, או כתבו לנו ב-WhatsApp.', 429 );
	}
	set_transient( $key, array( $r[0] + 1, $r[1] ), HOUR_IN_SECONDS );
}

function kls_fail( $message, $code = 400 ) {
	wp_send_json_error( array( 'message' => $message ), $code );
}

function kls_ajax_upload() {
	// a file bigger than PHP's post_max_size arrives as an empty request: say it is too big, not "the page expired" (test 6.12)
	if ( empty( $_POST ) && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) { // phpcs:ignore
		kls_fail( sprintf( 'הקובץ גדול מ-%dMB.', (int) kls_settings()['upload_mb'] ) );
	}
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	kls_rate_limit( 'up', 30 );
	$err = isset( $_FILES['file']['error'] ) ? (int) $_FILES['file']['error'] : UPLOAD_ERR_NO_FILE; // phpcs:ignore
	if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err ) {
		kls_fail( sprintf( 'הקובץ גדול מ-%dMB.', (int) kls_settings()['upload_mb'] ) );
	}
	if ( empty( $_FILES['file'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore
		kls_fail( 'הקובץ לא הגיע. נסו שוב.' );
	}
	$f   = $_FILES['file']; // phpcs:ignore
	$max = (int) kls_settings()['upload_mb'] * 1048576;
	if ( $f['error'] || $f['size'] > $max ) {
		kls_fail( sprintf( 'הקובץ גדול מ-%dMB.', (int) kls_settings()['upload_mb'] ) );
	}
	$info = @getimagesize( $f['tmp_name'] ); // phpcs:ignore
	$ext  = $info && IMAGETYPE_PNG === $info[2] ? 'png' : ( $info && IMAGETYPE_JPEG === $info[2] ? 'jpg' : '' );
	if ( ! $ext ) {
		kls_fail( 'אפשר להעלות רק PNG או JPG.' );
	}
	if ( $info[0] < 100 || $info[1] < 100 ) {
		kls_fail( 'התמונה קטנה מדי לרקמה. העלו קובץ של 100 פיקסלים לפחות בכל צד.' );
	}
	$b     = kls_storage_dirs();
	$token = kls_token();
	$dest  = $b['dir'] . '/tmp/' . $token . '.' . $ext;
	// Re-encode the image: drops anything hidden in the file and caps the size at 2000px.
	$editor = wp_get_image_editor( $f['tmp_name'] );
	if ( is_wp_error( $editor ) ) {
		if ( ! move_uploaded_file( $f['tmp_name'], $dest ) ) {
			kls_fail( 'לא הצלחנו לשמור את הקובץ.', 500 );
		}
	} else {
		$editor->resize( 2000, 2000, false );
		$saved = $editor->save( $dest, 'png' === $ext ? 'image/png' : 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			kls_fail( 'לא הצלחנו לשמור את הקובץ.', 500 );
		}
	}
	wp_send_json_success( array( 'token' => $token, 'url' => kls_path_to_url( $dest ) ) );
}

function kls_ajax_add_to_cart() {
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	kls_rate_limit( 'add', 60 );
	$raw    = isset( $_POST['design'] ) ? json_decode( wp_unslash( $_POST['design'] ), true ) : null; // phpcs:ignore
	$design = kls_clean_design( $raw );
	if ( is_wp_error( $design ) ) {
		kls_fail( $design->get_error_message() );
	}
	$s   = kls_settings();
	$qty = isset( $raw['qty'] ) ? (int) $raw['qty'] : 1;
	if ( $qty < 1 ) {
		kls_fail( 'בחרו כמות של 1 לפחות.' );
	}
	if ( $qty > (int) $s['max_qty'] ) {
		kls_fail( sprintf( 'אפשר להזמין כאן עד %d ' . ( kls_is_shirt( $design ) ? 'חולצות' : 'כובעים' ) . '. לכמות גדולה יותר יש מחירון לעסקים.', (int) $s['max_qty'] ) );
	}
	$previews  = isset( $_POST['previews'] ) ? json_decode( wp_unslash( $_POST['previews'] ), true ) : array(); // phpcs:ignore
	$variation = wc_get_product( $design['variation'] );
	$attrs     = $variation->get_variation_attributes();
	$data      = array(
		'kls' => array(
			'design'   => $design,
			'previews' => array_map( 'kls_path_to_url', kls_save_previews( $previews, array_keys( $design['items'] ) ) ),
			'key'      => kls_token(), // every designed cap is its own cart line
		),
	);
	$key = WC()->cart->add_to_cart( $variation->get_parent_id(), $qty, $design['variation'], $attrs, $data );
	if ( ! $key ) {
		$notices = wc_get_notices( 'error' );
		wc_clear_notices();
		$msg = $notices ? wp_strip_all_tags( is_array( $notices[0] ) ? $notices[0]['notice'] : $notices[0] ) : 'לא הצלחנו להוסיף לסל. נסו שוב.';
		kls_fail( $msg );
	}
	$drawer = kls_cart_payload(); // works out the totals too
	$line   = WC()->cart->get_cart_item( $key );
	wp_send_json_success( array(
		'cart_url' => wc_get_cart_url(),
		'price'    => $line ? (float) $line['data']->get_price() : 0,
		'count'    => WC()->cart->get_cart_contents_count(),
		'drawer'   => $drawer,
	) );
}

/* ---------- design links (7.12) ---------- */
/**
 * A link to a design (7.12, mockups/studio-share, approved by the owner, valid 90 days).
 * "לשלוח קישור לעיצוב" saves the design on the server under a short id (keterlion.com/studio/?d=7Hk2pQ). Whoever opens the
 * link gets the design in the tool as it was, and their own copy: what they change does not change the sender's design.
 * Files: uploads/kl-studio/shares/<id>.json and, for a logo, <id>-<logo>.png|jpg (copied out of tmp, which is cleaned after 30 days).
 */

add_action( 'wc_ajax_kls_share', 'kls_ajax_share' );
add_action( 'wc_ajax_kls_shared', 'kls_ajax_shared' );

define( 'KLS_SHARE_DAYS', 90 );

function kls_share_dir() {
	$b = kls_storage_dirs();
	$d = $b['dir'] . '/shares';
	if ( ! is_dir( $d ) ) {
		wp_mkdir_p( $d );
	}
	if ( ! file_exists( $d . '/index.php' ) ) {
		file_put_contents( $d . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore
	}
	if ( ! file_exists( $d . '/.htaccess' ) ) { // the saved designs are read through the plugin only
		file_put_contents( $d . '/.htaccess', "<FilesMatch \"\\.json$\">\n  Require all denied\n</FilesMatch>\n" ); // phpcs:ignore
	}
	return $d;
}

/** Keeps only plain data: short keys, numbers, booleans and short strings without tags. Depth and size are limited. */
function kls_share_clean( $v, $depth = 0 ) {
	if ( $depth > 6 ) {
		return null;
	}
	if ( is_array( $v ) ) {
		$out = array();
		$n   = 0;
		foreach ( $v as $k => $x ) {
			if ( ++$n > 60 || ( is_string( $k ) && ! preg_match( '/^[A-Za-z0-9_]{1,24}$/', $k ) ) ) {
				continue;
			}
			$out[ $k ] = kls_share_clean( $x, $depth + 1 );
		}
		return $out;
	}
	if ( is_bool( $v ) || is_null( $v ) ) {
		return $v;
	}
	if ( is_int( $v ) || is_float( $v ) ) {
		return is_finite( (float) $v ) ? $v : 0;
	}
	return mb_substr( str_replace( array( '<', '>' ), '', (string) $v ), 0, 200 );
}

function kls_share_id() {
	$abc = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/l/I: easy to read aloud
	$id  = '';
	for ( $i = 0; $i < 6; $i++ ) {
		$id .= $abc[ random_int( 0, strlen( $abc ) - 1 ) ];
	}
	return $id;
}

/** Saves a design. POST: nonce, design (JSON: variant, shape, side, qty, items), logos (JSON: { logoId: { tok, w, h } }). Returns { id, url }. */
function kls_ajax_share() {
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	kls_rate_limit( 'share', 30 );
	$raw = isset( $_POST['design'] ) ? wp_unslash( $_POST['design'] ) : ''; // phpcs:ignore -- JSON, cleaned below
	if ( ! is_string( $raw ) || strlen( $raw ) > 65536 ) {
		kls_fail( 'העיצוב גדול מדי לשמירה.' );
	}
	$d = json_decode( $raw, true );
	if ( ! is_array( $d ) || empty( $d['items'] ) || ! is_array( $d['items'] ) || empty( $d['variant'] ) ) {
		kls_fail( 'אין עדיין עיצוב לשתף.' );
	}
	$d = kls_share_clean( $d );

	$dir = kls_share_dir();
	do {
		$id = kls_share_id();
	} while ( file_exists( $dir . '/' . $id . '.json' ) );

	$logos = array();
	$in    = isset( $_POST['logos'] ) ? json_decode( wp_unslash( $_POST['logos'] ), true ) : array(); // phpcs:ignore
	foreach ( is_array( $in ) ? array_slice( $in, 0, 6, true ) : array() as $lid => $l ) {
		if ( ! preg_match( '/^L\d{1,16}$/', (string) $lid ) || ! is_array( $l ) ) {
			continue;
		}
		$src = kls_upload_path( isset( $l['tok'] ) ? $l['tok'] : '' );
		if ( ! $src ) {
			continue;
		}
		$name = $id . '-' . $lid . '.' . pathinfo( $src, PATHINFO_EXTENSION );
		if ( copy( $src, $dir . '/' . $name ) ) {
			$logos[ $lid ] = array( 'file' => $name, 'w' => absint( isset( $l['w'] ) ? $l['w'] : 0 ), 'h' => absint( isset( $l['h'] ) ? $l['h'] : 0 ) );
		}
	}
	// a logo the design uses but that did not arrive: the side is left out, not shown broken
	foreach ( $d['items'] as $side => $x ) {
		if ( is_array( $x ) && isset( $x['type'] ) && 'logo' === $x['type'] && ( empty( $x['logoId'] ) || empty( $logos[ $x['logoId'] ] ) ) ) {
			unset( $d['items'][ $side ] );
		}
	}
	if ( ! $d['items'] ) {
		kls_fail( 'לא הצלחנו לשמור את הלוגו. נסו שוב.' );
	}
	$ok = file_put_contents( $dir . '/' . $id . '.json', wp_json_encode( array( 't' => time(), 'd' => $d, 'logos' => $logos ), JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore
	if ( ! $ok ) {
		kls_fail( 'לא הצלחנו לשמור. נסו שוב.', 500 );
	}
	// the picture WhatsApp shows with the link: the cap itself (a JPEG from the tool, like the cart's previews)
	$pv = isset( $_POST['preview'] ) ? (string) wp_unslash( $_POST['preview'] ) : ''; // phpcs:ignore
	if ( preg_match( '#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $pv, $m ) ) {
		$bin = base64_decode( $m[1], true );
		if ( $bin && strlen( $bin ) < 1500000 && 0 === strpos( $bin, "\xFF\xD8\xFF" ) ) {
			file_put_contents( $dir . '/' . $id . '.jpg', $bin ); // phpcs:ignore
		}
	}
	$page = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : ''; // phpcs:ignore
	$base = $page && wp_parse_url( $page, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? strtok( $page, '?#' ) : home_url( '/studio/' );
	wp_send_json_success( array( 'id' => $id, 'url' => add_query_arg( 'd', $id, $base ) ) );
}

/** Opens a shared design. POST: id. Every logo is copied to a new upload of its own, so the copy is the opener's to change and order. */
function kls_ajax_shared() {
	$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore -- read only, no nonce needed
	if ( ! preg_match( '/^[A-Za-z0-9]{6}$/', $id ) ) {
		kls_fail( 'הקישור לא תקין.', 404 );
	}
	kls_rate_limit( 'shared', 120 );
	$dir  = kls_share_dir();
	$file = $dir . '/' . $id . '.json';
	$s    = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore
	if ( ! is_array( $s ) || empty( $s['d'] ) ) {
		kls_fail( 'הקישור לא נמצא. אולי פג תוקפו.', 404 );
	}
	if ( time() - (int) $s['t'] > KLS_SHARE_DAYS * DAY_IN_SECONDS ) {
		kls_fail( 'הקישור כבר לא בתוקף (הוא עובד ' . KLS_SHARE_DAYS . ' יום). אפשר לעצב מחדש.', 410 );
	}
	$b     = kls_storage_dirs();
	$logos = array();
	foreach ( (array) $s['logos'] as $lid => $l ) {
		$src = $dir . '/' . basename( (string) $l['file'] );
		if ( ! file_exists( $src ) ) {
			continue;
		}
		$tok  = kls_token();
		$dest = $b['dir'] . '/tmp/' . $tok . '.' . pathinfo( $src, PATHINFO_EXTENSION );
		if ( copy( $src, $dest ) ) {
			$logos[ $lid ] = array( 'tok' => $tok, 'url' => kls_path_to_url( $dest ), 'w' => (int) $l['w'], 'h' => (int) $l['h'] );
		}
	}
	wp_send_json_success( array( 'd' => $s['d'], 'logos' => (object) $logos, 'days' => max( 0, KLS_SHARE_DAYS - (int) floor( ( time() - (int) $s['t'] ) / DAY_IN_SECONDS ) ) ) );
}

/** Daily: links older than 90 days go, with their logos. */
add_action( 'kls_cleanup', function () {
	$dir = kls_base_dir()['dir'] . '/shares';
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$limit = time() - KLS_SHARE_DAYS * DAY_IN_SECONDS;
	foreach ( array_merge( (array) glob( $dir . '/*.json' ), (array) glob( $dir . '/*.png' ), (array) glob( $dir . '/*.jpg' ) ) as $f ) {
		if ( $f && filemtime( $f ) < $limit ) {
			@unlink( $f ); // phpcs:ignore
		}
	}
} );

/** WhatsApp's preview of a design link: the cap's picture, a title and a line. */
add_action( 'kls_standalone_head', function () {
	$id = isset( $_GET['d'] ) ? (string) wp_unslash( $_GET['d'] ) : ''; // phpcs:ignore
	if ( ! preg_match( '/^[A-Za-z0-9]{6}$/', $id ) ) {
		return;
	}
	$f = kls_base_dir()['dir'] . '/shares/' . $id . '.jpg';
	echo '<meta property="og:type" content="website">';
	echo '<meta property="og:title" content="עיצוב אישי · כתרליון">';
	echo '<meta property="og:description" content="מישהו עיצב בשבילכם. אפשר לשנות כל דבר, או להזמין כמו שהוא">';
	echo '<meta property="og:url" content="' . esc_url( add_query_arg( 'd', $id, get_permalink() ) ) . '">';
	if ( file_exists( $f ) ) {
		echo '<meta property="og:image" content="' . esc_url( kls_path_to_url( $f ) ) . '"><meta property="og:image:width" content="600"><meta property="og:image:height" content="600">';
	}
} );
