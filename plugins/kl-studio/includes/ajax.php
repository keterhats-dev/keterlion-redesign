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
			'per'   => kls_word( $line['kls']['design'] ?? null, 'per' ),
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
		kls_fail( sprintf( 'אפשר להזמין כאן עד %d ' . kls_word( $design, 'plural' ) . '. לכמות גדולה יותר יש מחירון לעסקים.', (int) $s['max_qty'] ) );
	}
	$previews  = isset( $_POST['previews'] ) ? json_decode( wp_unslash( $_POST['previews'] ), true ) : array(); // phpcs:ignore
	$designs   = isset( $_POST['designs'] ) ? json_decode( wp_unslash( $_POST['designs'] ), true ) : array(); // phpcs:ignore (20.12: the design alone, transparent PNG, for the order mail)
	$designs   = is_array( $designs ) ? array_filter( $designs, function ( $d ) { return is_string( $d ) && 0 === strpos( $d, 'data:image/png;' ); } ) : array();
	$variation = wc_get_product( $design['variation'] );
	$attrs     = $variation->get_variation_attributes();
	$data      = array(
		'kls' => array(
			'design'   => $design,
			'previews' => array_map( 'kls_path_to_url', kls_save_previews( $previews, array_keys( $design['items'] ) ) ),
			'designs'  => array_map( 'kls_path_to_url', kls_save_previews( $designs, array_keys( $design['items'] ) ) ),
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
	$id   = kls_store_design( kls_share_dir() );
	$page = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : ''; // phpcs:ignore
	$base = $page && wp_parse_url( $page, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? strtok( $page, '?#' ) : home_url( '/studio/' );
	wp_send_json_success( array( 'id' => $id, 'url' => add_query_arg( 'd', $id, $base ) ) );
}

/** Writes the posted design (design, logos, preview) to $dir under a new id and returns the id. Shared by links and saved designs. */
function kls_store_design( $dir, $extra = array() ) {
	$raw = isset( $_POST['design'] ) ? wp_unslash( $_POST['design'] ) : ''; // phpcs:ignore -- JSON, cleaned below
	if ( ! is_string( $raw ) || strlen( $raw ) > 65536 ) {
		kls_fail( 'העיצוב גדול מדי לשמירה.' );
	}
	$d = json_decode( $raw, true );
	if ( ! is_array( $d ) || empty( $d['items'] ) || ! is_array( $d['items'] ) || empty( $d['variant'] ) ) {
		kls_fail( 'אין עדיין עיצוב לשמור.' );
	}
	$d = kls_share_clean( $d );

	$other = kls_share_dir() === $dir ? kls_saved_dir() : kls_share_dir(); // one id space for links and saved designs
	do {
		$id = kls_share_id();
	} while ( file_exists( $dir . '/' . $id . '.json' ) || file_exists( $other . '/' . $id . '.json' ) );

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
	$ok = file_put_contents( $dir . '/' . $id . '.json', wp_json_encode( array_merge( array( 't' => time(), 'd' => $d, 'logos' => $logos ), $extra ), JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore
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
	return $id;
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
	$mine = false;
	if ( ! file_exists( $file ) && is_user_logged_in() ) { // a design the customer saved in the account (16.12): no expiry, the owner only
		$sdir = kls_saved_dir();
		$sf   = $sdir . '/' . $id . '.json';
		$ss   = file_exists( $sf ) ? json_decode( (string) file_get_contents( $sf ), true ) : null; // phpcs:ignore
		if ( is_array( $ss ) && (int) ( $ss['u'] ?? 0 ) === get_current_user_id() ) {
			$dir  = $sdir;
			$file = $sf;
			$mine = true;
		}
	}
	$s = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore
	if ( ! is_array( $s ) || empty( $s['d'] ) ) {
		kls_fail( is_user_logged_in() ? 'העיצוב לא נמצא. אולי פג תוקפו.' : 'הקישור לא נמצא. אולי פג תוקפו, או שזה עיצוב שמור: נכנסים לחשבון ופותחים אותו מ"העיצובים שלי".', 404 );
	}
	if ( ! $mine && time() - (int) $s['t'] > KLS_SHARE_DAYS * DAY_IN_SECONDS ) {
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
	wp_send_json_success( array( 'd' => $s['d'], 'logos' => (object) $logos, 'mine' => $mine, 'days' => $mine ? 0 : max( 0, KLS_SHARE_DAYS - (int) floor( ( time() - (int) $s['t'] ) / DAY_IN_SECONDS ) ) ) );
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

/* ---------- customer accounts: saved designs (16.12.2026) ---------- */
/**
 * The owner (16.12): "שיהיה ללקוח את האופציה לשמור על העיצובים שלו" (the club's benefits wait; mockups/club-account).
 * Sign-in without a password: kls_login_code mails 6 digits, kls_login_verify checks them, opens an account for a new email
 * (its earlier guest orders join the account) and signs in. Staff accounts do not sign in this way.
 * A saved design is stored like a design link (kls_store_design) in uploads/kl-studio/saved/, never expires, opens for its
 * owner only, and is listed in the user's meta kls_designs. The account's "העיצובים שלי" tab lists them.
 */
add_action( 'wc_ajax_kls_login_code', 'kls_ajax_login_code' );
add_action( 'wc_ajax_kls_login_verify', 'kls_ajax_login_verify' );
add_action( 'wc_ajax_kls_save', 'kls_ajax_save' );
add_action( 'wc_ajax_kls_unsave', 'kls_ajax_unsave' );

define( 'KLS_MAX_SAVED', 40 );

function kls_saved_dir() {
	$d = kls_base_dir()['dir'] . '/saved';
	if ( ! is_dir( $d ) ) {
		wp_mkdir_p( $d );
	}
	if ( ! file_exists( $d . '/index.php' ) ) {
		file_put_contents( $d . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore
	}
	if ( ! file_exists( $d . '/.htaccess' ) ) {
		file_put_contents( $d . '/.htaccess', "<FilesMatch \"\\.json$\">\n  Require all denied\n</FilesMatch>\n" ); // phpcs:ignore
	}
	return $d;
}

/** The user's saved designs, newest first: [ { id, t, label } ]. */
function kls_designs( $uid ) {
	$l = get_user_meta( $uid, 'kls_designs', true );
	return is_array( $l ) ? $l : array();
}

function kls_login_key( $email ) {
	return 'kls_lc_' . md5( strtolower( $email ) . wp_salt( 'nonce' ) );
}

/** POST: nonce, email. Mails a 6-digit code, valid 15 minutes. */
function kls_ajax_login_code() {
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	kls_rate_limit( 'login_code', 10 );
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore
	if ( ! is_email( $email ) ) {
		kls_fail( 'האימייל לא נראה תקין. בדקו ונסו שוב.' );
	}
	$key = kls_login_key( $email );
	$old = get_transient( $key );
	if ( is_array( $old ) && $old['t'] > time() - 60 ) {
		kls_fail( 'שלחנו קוד לפני רגע. בדקו את האימייל (גם בספאם), או בקשו שוב בעוד דקה.' );
	}
	$code = (string) random_int( 100000, 999999 );
	set_transient( $key, array( 'h' => wp_hash_password( $code ), 'n' => 0, 't' => time() ), 15 * MINUTE_IN_SECONDS );
	$body = "הקוד שלכם לכניסה לחשבון בכתרליון:\n\n" . $code . "\n\nהקוד בתוקף 15 דקות. אם לא ביקשתם אותו, אפשר להתעלם מההודעה.\n\nכתרליון · KETERLION\n" . home_url( '/' );
	if ( ! wp_mail( $email, 'הקוד שלכם לכניסה: ' . $code, $body ) ) {
		kls_fail( 'לא הצלחנו לשלוח אימייל. נסו שוב, או כתבו לנו ב-WhatsApp.', 500 );
	}
	wp_send_json_success( array( 'sent' => true ) );
}

/** POST: nonce, email, code. Signs in (opening an account for a new email). Returns a fresh nonce for the signed-in user. */
function kls_ajax_login_verify() {
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	kls_rate_limit( 'login_verify', 30 );
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore
	$code  = isset( $_POST['code'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore
	$key   = kls_login_key( $email );
	$c     = is_email( $email ) ? get_transient( $key ) : null;
	if ( ! is_array( $c ) ) {
		kls_fail( 'הקוד פג או שלא נשלח. בקשו קוד חדש.' );
	}
	if ( $c['n'] >= 5 ) {
		delete_transient( $key );
		kls_fail( 'יותר מדי ניסיונות. בקשו קוד חדש.' );
	}
	if ( 6 !== strlen( $code ) || ! wp_check_password( $code, $c['h'] ) ) {
		$c['n']++;
		set_transient( $key, $c, 15 * MINUTE_IN_SECONDS );
		kls_fail( 'הקוד לא נכון. בדקו ונסו שוב.' );
	}
	delete_transient( $key );
	$user = get_user_by( 'email', $email );
	if ( $user && ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) ) ) {
		// 'staff': the account page then moves to its password form (30.12.2026: a manager's email got a code, and nothing clear said why it did not sign in)
		wp_send_json_error( array( 'message' => 'הקוד נכון, אבל זה חשבון ניהול של האתר. מטעמי אבטחה נכנסים אליו רק עם סיסמה, בעמוד "החשבון שלי".', 'staff' => true ), 403 );
	}
	if ( ! $user ) {
		add_filter( 'woocommerce_email_enabled_customer_new_account', '__return_false' ); // they sign in with codes: no password mail
		$uid = wc_create_new_customer( $email, wc_create_new_customer_username( $email ), wp_generate_password( 24 ) );
		if ( is_wp_error( $uid ) ) {
			kls_fail( 'לא הצלחנו לפתוח חשבון. כתבו לנו ב-WhatsApp.', 500 );
		}
		$user = get_user_by( 'id', $uid );
	}
	wc_update_new_customer_past_orders( $user->ID ); // orders made as a guest with this email join the account
	add_action( 'set_logged_in_cookie', function ( $cookie ) { $_COOKIE[ LOGGED_IN_COOKIE ] = $cookie; } ); // so the new nonce is the signed-in one
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true );
	wp_send_json_success( array( 'nonce' => wp_create_nonce( 'kls' ), 'designs' => count( kls_designs( $user->ID ) ) ) );
}

/** POST: nonce, design, logos, preview, label. Saves the design in the signed-in customer's account. */
function kls_ajax_save() {
	if ( ! is_user_logged_in() ) {
		kls_fail( 'צריך להיכנס לחשבון כדי לשמור.', 401 );
	}
	if ( ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	kls_rate_limit( 'save', 60 );
	$uid  = get_current_user_id();
	$list = kls_designs( $uid );
	if ( count( $list ) >= KLS_MAX_SAVED ) {
		kls_fail( 'שמרתם כבר ' . KLS_MAX_SAVED . ' עיצובים. מוחקים אחד ב"העיצובים שלי", ואז אפשר לשמור.' );
	}
	$id    = kls_store_design( kls_saved_dir(), array( 'u' => $uid ) );
	$label = isset( $_POST['label'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['label'] ) ), 0, 80 ) : ''; // phpcs:ignore
	array_unshift( $list, array( 'id' => $id, 't' => time(), 'label' => $label ) );
	update_user_meta( $uid, 'kls_designs', $list );
	wp_send_json_success( array( 'id' => $id, 'count' => count( $list ), 'url' => wc_get_account_endpoint_url( 'my-designs' ) ) );
}

/** POST: nonce, id. Deletes a saved design of the signed-in customer, with its files. */
function kls_ajax_unsave() {
	if ( ! is_user_logged_in() || ! kls_check_request() ) {
		kls_fail( 'פג תוקף הדף. רעננו ונסו שוב.', 403 );
	}
	$id   = isset( $_POST['id'] ) ? (string) wp_unslash( $_POST['id'] ) : ''; // phpcs:ignore
	$uid  = get_current_user_id();
	$list = kls_designs( $uid );
	$keep = array_values( array_filter( $list, function ( $x ) use ( $id ) { return $x['id'] !== $id; } ) );
	if ( count( $keep ) === count( $list ) || ! preg_match( '/^[A-Za-z0-9]{6}$/', $id ) ) {
		kls_fail( 'העיצוב לא נמצא.', 404 );
	}
	update_user_meta( $uid, 'kls_designs', $keep );
	foreach ( (array) glob( kls_saved_dir() . '/' . $id . '*' ) as $f ) {
		if ( $f && preg_match( '/^' . $id . '(\.json|\.jpg|-L\d+\.(png|jpg))$/', basename( $f ) ) ) {
			@unlink( $f ); // phpcs:ignore
		}
	}
	wp_send_json_success( array( 'count' => count( $keep ) ) );
}

/* The account: a "העיצובים שלי" tab (/my-account/my-designs/), after the dashboard */
add_filter( 'woocommerce_get_query_vars', function ( $vars ) {
	$vars['my-designs'] = 'my-designs';
	return $vars;
} );
add_action( 'init', function () { // the new endpoint needs the rewrite rules flushed once
	if ( get_option( 'kls_rewrite' ) !== 'my-designs-1' ) {
		add_rewrite_endpoint( 'my-designs', EP_ROOT | EP_PAGES );
		flush_rewrite_rules( false );
		update_option( 'kls_rewrite', 'my-designs-1' );
	}
}, 99 );
add_filter( 'woocommerce_endpoint_my-designs_title', function () {
	return 'העיצובים שלי';
} );
add_filter( 'woocommerce_account_menu_items', function ( $items ) {
	$out = array();
	foreach ( $items as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'dashboard' === $k ) {
			$out['my-designs'] = 'העיצובים שלי';
		}
	}
	return isset( $out['my-designs'] ) ? $out : array( 'my-designs' => 'העיצובים שלי' ) + $items;
} );
add_action( 'woocommerce_account_my-designs_endpoint', function () {
	$list   = kls_designs( get_current_user_id() );
	$studio = home_url( '/studio/' );
	$dir    = kls_saved_dir();
	echo '<div class="kls-my">';
	if ( ! $list ) {
		echo '<p class="kls-empty">עוד לא שמרתם עיצובים. בכלי העיצוב לוחצים "לשמור", והעיצוב מחכה כאן להזמנה הבאה.</p>';
	}
	echo '<div class="kls-grid">';
	foreach ( $list as $x ) {
		$img = file_exists( $dir . '/' . $x['id'] . '.jpg' ) ? kls_path_to_url( $dir . '/' . $x['id'] . '.jpg' ) : '';
		echo '<div class="kls-card" data-id="' . esc_attr( $x['id'] ) . '">'
			. '<a class="kls-img" href="' . esc_url( add_query_arg( 'd', $x['id'], $studio ) ) . '">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">' : '' ) . '</a>'
			. '<b>' . esc_html( $x['label'] ? $x['label'] : 'עיצוב' ) . '</b><small>נשמר ' . esc_html( wp_date( 'j.n.Y', (int) $x['t'] ) ) . '</small>'
			. '<span class="kls-two"><a class="button kls-open" href="' . esc_url( add_query_arg( 'd', $x['id'], $studio ) ) . '">לפתוח ולהזמין</a>'
			. '<button type="button" class="kls-del" aria-label="למחוק את העיצוב">למחוק</button></span></div>';
	}
	echo '<a class="kls-card kls-new" href="' . esc_url( $studio ) . '"><span>+</span>עיצוב חדש</a></div></div>';
	echo '<style>.kls-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:14px;margin-top:8px}'
		. '.kls-card{border:1px solid #DDD3BD;padding:10px;display:flex;flex-direction:column;gap:4px;font-family:Heebo,sans-serif}'
		. '.kls-img{display:block;background:#F4F4F2;aspect-ratio:1}.kls-img img{width:100%;height:100%;object-fit:contain;display:block}'
		. '.kls-card b{font-size:15px;font-weight:500;margin-top:4px}.kls-card small{color:#6B6B69;font-size:13px}'
		. '.kls-two{display:flex;gap:6px;margin-top:6px}.kls-two .button{flex:1;text-align:center;background:#171717;color:#fff;border-radius:4px;padding:9px 6px;font-size:14px}'
		. '.kls-del{border:1px solid #171717;background:#fff;color:#171717;border-radius:4px;padding:9px 10px;font-size:14px;cursor:pointer}'
		. '.kls-new{align-items:center;justify-content:center;border-style:dashed;color:#6B6B69;min-height:220px;text-decoration:none}.kls-new span{font-size:34px;color:#171717;line-height:1}'
		. '.kls-empty{color:#6B6B69}</style>';
	$ajax  = WC_AJAX::get_endpoint( 'kls_unsave' );
	$nonce = wp_create_nonce( 'kls' );
	echo '<script>document.querySelectorAll(".kls-del").forEach(function(b){b.onclick=function(){if(!confirm("למחוק את העיצוב?"))return;var c=b.closest(".kls-card"),f=new FormData();f.append("nonce",' . wp_json_encode( $nonce ) . ');f.append("id",c.dataset.id);b.disabled=true;fetch(' . wp_json_encode( $ajax ) . ',{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(j&&j.success)c.remove();else{b.disabled=false;alert((j&&j.data&&j.data.message)||"לא הצלחנו למחוק. נסו שוב.")}})}});</script>';
} );

/* The account's sign-in page: a code to the email, above the usual password form */
add_action( 'woocommerce_before_customer_login_form', function () {
	$code   = WC_AJAX::get_endpoint( 'kls_login_code' );
	$verify = WC_AJAX::get_endpoint( 'kls_login_verify' );
	$nonce  = wp_create_nonce( 'kls' );
	echo '<div class="kls-login" id="kls-login"><h2>כניסה עם קוד באימייל</h2><p>בלי סיסמה: מקלידים אימייל, מקבלים קוד של 6 ספרות, ונכנסים. אם הזמנתם בעבר עם האימייל הזה, ההזמנות יחכו לכם בחשבון.</p>'
		. '<div id="kls-l1"><input type="email" id="kls-le" placeholder="האימייל שלכם" autocomplete="email" dir="ltr"><button type="button" class="button" id="kls-lsend">שלחו לי קוד</button></div>'
		. '<div id="kls-l2" hidden><input type="text" id="kls-lc" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="הקוד מהאימייל" dir="ltr"><button type="button" class="button" id="kls-lgo">כניסה</button></div>'
		. '<p class="kls-lmsg" id="kls-lmsg" role="status"></p><p class="kls-or">או עם סיסמה</p></div>'
		. '<style>.kls-login{border:1px solid #DDD3BD;padding:18px;margin-bottom:24px;font-family:Heebo,sans-serif}.kls-login h2{margin:0 0 6px;font-size:22px;font-weight:900}.kls-login>p{color:#6B6B69;margin:0 0 12px}'
		. '#kls-l1,#kls-l2{display:flex;gap:8px;flex-wrap:wrap}#kls-l2{margin-top:8px}#kls-l2[hidden]{display:none}#kls-l1 input,#kls-l2 input{flex:1;min-width:200px;height:48px;border:1px solid #CFC6B2;border-radius:4px;padding:0 12px;font-size:16px}'
		. '.kls-login .button{background:#171717;color:#fff;border-radius:4px;min-height:48px;padding:0 20px}.kls-login .kls-lmsg{color:#C21A1A;min-height:1em;margin:8px 0 0}.kls-login .kls-lmsg.ok{color:#2F7A4A}'
		. '.kls-or{display:flex;align-items:center;gap:10px;color:#6B6B69!important;margin:16px 0 0!important}.kls-or:before,.kls-or:after{content:"";flex:1;height:1px;background:#DDD3BD}</style>'
		. '<script>(function(){var $=function(i){return document.getElementById(i)},N=' . wp_json_encode( $nonce ) . ',msg=function(t,ok){var m=$("kls-lmsg");m.textContent=t;m.className="kls-lmsg"+(ok?" ok":"")};'
		. 'function post(u,d){var f=new FormData();f.append("nonce",N);for(var k in d)f.append(k,d[k]);return fetch(u,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(!j||!j.success){var x=new Error((j&&j.data&&j.data.message)||"משהו השתבש. נסו שוב.");x.staff=!!(j&&j.data&&j.data.staff);throw x}return j.data})}'
		// a staff account: the code field goes away (the code is used up) and the email waits in the password form below
		. 'function staff(){var u=$("username"),p=$("password");$("kls-l2").hidden=true;$("kls-lc").value="";msg("הקוד נכון, אבל זה חשבון ניהול של האתר, ולכן נכנסים אליו רק עם סיסמה. האימייל כבר מחכה בטופס שכאן למטה, נשאר להקליד סיסמה.");if(u)u.value=$("kls-le").value.trim();if(p){p.focus({preventScroll:true});$("kls-lmsg").scrollIntoView({block:"center"})}}'
		. '$("kls-lsend").onclick=function(){var e=$("kls-le").value.trim();if(!e){msg("מקלידים אימייל");return}this.disabled=true;var b=this;post(' . wp_json_encode( $code ) . ',{email:e}).then(function(){$("kls-l2").hidden=false;msg("שלחנו קוד ל-"+e+". בדקו גם בספאם.",true);$("kls-lc").focus();b.disabled=false}).catch(function(x){msg(x.message);b.disabled=false})};'
		. '$("kls-lgo").onclick=function(){var b=this;b.disabled=true;post(' . wp_json_encode( $verify ) . ',{email:$("kls-le").value.trim(),code:$("kls-lc").value}).then(function(){msg("נכנסתם ✓",true);location.reload()}).catch(function(x){b.disabled=false;if(x.staff)staff();else msg(x.message)})};'
		. '$("kls-lc").addEventListener("input",function(){if(this.value.replace(/\\D/g,"").length===6)$("kls-lgo").click()})})();</script>';
} );

/* ---------- ordering again from an earlier order (16.12.2026) ---------- */
/**
 * The owner (16.12): "להזמין שוב מהזמנה קודמת הכי חשוב". In the account, every designed item of an order has "להזמין שוב":
 * /studio/?o=<order item id> opens the tool with that design (kls_order_design), to change or add to the cart as it is.
 * The logo comes back from the order's folder (copied to a fresh upload). Only the order's own customer may open it.
 */
add_action( 'wc_ajax_kls_order_design', 'kls_ajax_order_design' );

/** The order item with a design, if it belongs to the signed-in customer; else null. */
function kls_my_order_item( $iid ) {
	if ( ! is_user_logged_in() || ! $iid ) {
		return null;
	}
	$item  = WC_Order_Factory::get_order_item( absint( $iid ) );
	$order = $item ? $item->get_order() : null;
	if ( ! $order || (int) $order->get_customer_id() !== get_current_user_id() || ! $item->get_meta( '_kls_design' ) ) {
		return null;
	}
	return $item;
}

/** POST: item. Returns { d: the design as ordered (cm), qty, logos: { logoId: { tok, url, w, h } } }. */
function kls_ajax_order_design() {
	if ( ! is_user_logged_in() ) {
		kls_fail( 'נכנסים לחשבון, ואז "להזמין שוב" פותח את העיצוב.', 401 );
	}
	kls_rate_limit( 'order_design', 120 );
	$item = kls_my_order_item( isset( $_POST['item'] ) ? (int) $_POST['item'] : 0 ); // phpcs:ignore -- read only, the owner only
	$d    = $item ? json_decode( (string) $item->get_meta( '_kls_design' ), true ) : null;
	if ( ! is_array( $d ) || empty( $d['items'] ) ) {
		kls_fail( 'לא מצאנו את העיצוב מההזמנה הזאת בחשבון שלכם.', 404 );
	}
	$files = json_decode( (string) $item->get_meta( '_kls_files' ), true );
	$files = is_array( $files ) ? $files : array();
	$b     = kls_storage_dirs();
	$logos = array();
	$items = array();
	$n     = 0;
	foreach ( $d['items'] as $side => $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		if ( 'logo' === ( $it['type'] ?? '' ) ) {
			$src = ! empty( $files[ $side ]['logo'] ) ? str_replace( $b['url'], $b['dir'], (string) $files[ $side ]['logo'] ) : '';
			if ( ! $src || ! file_exists( $src ) || 0 !== strpos( realpath( $src ), realpath( $b['dir'] ) ) ) {
				$src = kls_upload_path( $it['token'] ?? '' );
			}
			if ( ! $src ) {
				continue; // the logo is gone: that side is left out, not shown broken
			}
			$tok  = kls_token();
			$dest = $b['dir'] . '/tmp/' . $tok . '.' . pathinfo( $src, PATHINFO_EXTENSION );
			if ( ! copy( $src, $dest ) ) {
				continue;
			}
			$sz  = @getimagesize( $dest ); // phpcs:ignore
			$lid = 'L' . time() . ( ++$n );
			$logos[ $lid ] = array( 'tok' => $tok, 'url' => kls_path_to_url( $dest ), 'w' => $sz ? (int) $sz[0] : 600, 'h' => $sz ? (int) $sz[1] : 600 );
			unset( $it['token'] );
			$it['logoId'] = $lid;
		}
		$items[ $side ] = $it;
	}
	if ( ! $items ) {
		kls_fail( 'הלוגו מההזמנה הזאת כבר לא נשמר אצלנו. אפשר להעלות אותו שוב.', 404 );
	}
	$d['items'] = $items;
	wp_send_json_success( array( 'd' => $d, 'qty' => (int) $item->get_quantity(), 'logos' => (object) $logos ) );
}

/* "להזמין שוב" in the account: under every designed item of an order, and in the orders list */
add_action( 'woocommerce_order_item_meta_end', function ( $item_id, $item, $order, $plain = false ) {
	if ( $plain || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'view-order' ) || ! kls_my_order_item( $item_id ) ) {
		return;
	}
	echo '<p class="kls-again-row"><a class="button kls-again" href="' . esc_url( add_query_arg( 'o', (int) $item_id, home_url( '/studio/' ) ) ) . '">להזמין שוב</a> <small>נפתח בכלי: אפשר לשנות, או להוסיף לסל כמו שהוא</small></p>'
		. '<style>.kls-again-row{margin:10px 0 0;display:flex;align-items:center;gap:10px;flex-wrap:wrap}.kls-again{background:#171717!important;color:#fff!important;border-radius:4px!important;padding:10px 18px!important}.kls-again-row small{color:#6B6B69}</style>';
}, 10, 4 );
add_filter( 'woocommerce_my_account_my_orders_actions', function ( $actions, $order ) {
	$ids = array();
	foreach ( $order->get_items() as $iid => $item ) {
		if ( $item->get_meta( '_kls_design' ) ) {
			$ids[] = $iid;
		}
	}
	if ( $ids && (int) $order->get_customer_id() === get_current_user_id() && ! is_wc_endpoint_url( 'view-order' ) ) { // inside the order each item has its own button
		// one designed item: straight to the tool; several: the order, where each has its own button
		$actions = array( 'kls-again' => array( 'url' => 1 === count( $ids ) ? add_query_arg( 'o', $ids[0], home_url( '/studio/' ) ) : $order->get_view_order_url(), 'name' => 'להזמין שוב' ) ) + $actions;
	}
	return $actions;
}, 10, 2 );
