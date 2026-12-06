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
