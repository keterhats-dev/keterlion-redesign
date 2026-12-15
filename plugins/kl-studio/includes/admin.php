<?php
/**
 * Settings screen: WooCommerce → סטודיו עיצוב אישי.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', 'סטודיו עיצוב אישי', 'סטודיו עיצוב אישי', 'manage_woocommerce', 'kl-studio', 'kls_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'kls', 'kls_settings', array( 'sanitize_callback' => 'kls_sanitize_settings' ) );
} );

// the menu opens for a Shop Manager (manage_woocommerce), so saving must too: options.php asks for manage_options by default (test 6.12)
add_filter( 'option_page_capability_kls', function () {
	return 'manage_woocommerce';
} );

function kls_sanitize_settings( $in ) {
	$d   = kls_defaults();
	$out = array(
		'product_id'   => absint( $in['product_id'] ?? $d['product_id'] ),
		'type_price'   => array(),
		'extra'        => max( 0, (float) ( $in['extra'] ?? $d['extra'] ) ),
		'shirt_print'  => max( 0, (float) ( $in['shirt_print'] ?? $d['shirt_print'] ) ),
		'shirt_tiers'  => sanitize_text_field( $in['shirt_tiers'] ?? $d['shirt_tiers'] ),
		'shirt_extra'  => max( 0, (float) ( $in['shirt_extra'] ?? $d['shirt_extra'] ) ), // test 6.12: it was not kept, so it was always 100
		'tiers'        => sanitize_text_field( $in['tiers'] ?? $d['tiers'] ),
		'type_tiers'   => array(),
		'max_qty'      => max( 1, absint( $in['max_qty'] ?? $d['max_qty'] ) ),
		'text_max'     => max( 1, min( 40, absint( $in['text_max'] ?? $d['text_max'] ) ) ),
		'min_letter'   => max( 0.3, (float) ( $in['min_letter'] ?? $d['min_letter'] ) ),
		'upload_mb'    => max( 1, min( 20, absint( $in['upload_mb'] ?? $d['upload_mb'] ) ) ),
		'b2b_url'      => esc_url_raw( $in['b2b_url'] ?? '' ),
		'shirt_sizes'  => sanitize_textarea_field( $in['shirt_sizes'] ?? '' ),
		'delivery'     => sanitize_text_field( $in['delivery'] ?? $d['delivery'] ),
		'show_title'   => empty( $in['show_title'] ) ? 0 : 1,
		'notify_email' => sanitize_email( $in['notify_email'] ?? '' ),
		'page_id'      => absint( $in['page_id'] ?? 0 ),
		'take_over'    => empty( $in['take_over'] ) ? 0 : 1,
	);
	foreach ( $d['type_tiers'] as $k => $v ) {
		$out['type_tiers'][ $k ] = sanitize_text_field( $in['type_tiers'][ $k ] ?? $v );
	}
	foreach ( $d['type_price'] as $k => $v ) {
		$out['type_price'][ $k ] = max( 0, (float) ( $in['type_price'][ $k ] ?? $v ) );
	}
	return $out;
}

function kls_settings_page() {
	$s = kls_settings();
	$n = 'kls_settings';
	$row = function ( $label, $html, $help = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore
	};
	$num = function ( $name, $value, $step = '1' ) use ( $n ) {
		return '<input type="number" step="' . esc_attr( $step ) . '" name="' . esc_attr( $n . $name ) . '" value="' . esc_attr( $value ) . '" class="small-text">';
	};
	$variants = kls_variants();
	echo '<div class="wrap" dir="rtl"><h1>סטודיו עיצוב אישי</h1>';
	echo '<p>מציבים את הכלי בעמוד עם הקוד הקצר <code>[kl_studio]</code>. מוצר הבסיס: ' . (int) $s['product_id'] . ', ' . count( $variants ) . ' צבעים זמינים.</p>';
	echo '<form method="post" action="options.php">';
	settings_fields( 'kls' );
	echo '<table class="form-table" role="presentation">';
	$row( 'מוצר הבסיס (מזהה)', $num( '[product_id]', $s['product_id'] ), 'המוצר שהווריאציות שלו (גזרה וצבע) הן הכובעים. המחיר והמלאי של כל כובע מגיעים ממנו.' );
	$row( 'כובע אחד: ספר הרקמות', $num( '[type_price][gallery]', $s['type_price']['gallery'] ) . ' ₪', 'נוסף למחיר הכובע. בכמה סוגים בכובע אחד נספר היקר מביניהם.' );
	$row( 'כובע אחד: טקסט', $num( '[type_price][text]', $s['type_price']['text'] ) . ' ₪' );
	$row( 'כובע אחד: לוגו של הלקוח', $num( '[type_price][logo]', $s['type_price']['logo'] ) . ' ₪' );
	$tt = function ( $k ) use ( $n, $s ) {
		return '<input type="text" name="' . esc_attr( $n ) . '[type_tiers][' . $k . ']" value="' . esc_attr( $s['type_tiers'][ $k ] ) . '" class="regular-text" dir="ltr">';
	};
	$row( 'כמות: לוגו של הלקוח', $tt( 'logo' ), 'כמות:תוספת למחיר הכובע, כולל עיצוב אחד. למשל 3-5:80 = Dad Cap ב-₪180 לכובע ב-3 עד 5 כובעים. השורות חייבות להיות כמו במדרגות הכלליות. בכמה סוגים בכובע נספר היקר מביניהם.' );
	$row( 'כמות: טקסט', $tt( 'text' ) );
	$row( 'כמות: ספר הרקמות', $tt( 'gallery' ) );
	$row( 'מדרגות כמות (כללי)', '<input type="text" name="' . esc_attr( $n ) . '[tiers]" value="' . esc_attr( $s['tiers'] ) . '" class="regular-text" dir="ltr">', 'קובע את שורות טבלת הכמויות בכלי, ואת המחיר לסוג שהשדה שלו ריק. למשל 2-2:50, 3-5:50, 6-9:10, 10-23:0' );
	$row( 'כל מקום רקמה נוסף', $num( '[extra]', $s['extra'] ) . ' ₪ לכובע' );
	$row( 'חולצה: הדפס בחולצה אחת', $num( '[shirt_print]', $s['shirt_print'] ) . ' ₪', 'נוסף למחיר הבגד (חולצה, שרוול ארוך, פוטר), בצד אחד. המחיר של כל צבע ומידה מגיע ממוצר הבגד.' );
	$row( 'חולצה: הדפס לפי כמות', '<input type="text" name="' . esc_attr( $n ) . '[shirt_tiers]" value="' . esc_attr( $s['shirt_tiers'] ) . '" class="regular-text" dir="ltr">', 'כמות:מחיר ההדפס לבגד. למשל 3-5:40. השורות כמו במדרגות הכלליות.' );
	$row( 'חולצה: הדפס בצד השני', $num( '[shirt_extra]', $s['shirt_extra'] ) . ' ₪ לבגד' );
	$row( 'כמות מקסימלית', $num( '[max_qty]', $s['max_qty'] ), 'מעליה מפנים למחירון לעסקים.' );
	$row( 'קישור לעסקים', '<input type="url" name="' . esc_attr( $n ) . '[b2b_url]" value="' . esc_attr( $s['b2b_url'] ) . '" class="regular-text" dir="ltr">', 'מופיע בכלי ליד "24 ומעלה". ריק: העמוד b2b-2026, אם הוא קיים.' );
	$row( 'חולצה: טבלת מידות', '<textarea name="' . esc_attr( $n ) . '[shirt_sizes]" rows="6" class="large-text">' . esc_textarea( $s['shirt_sizes'] ) . '</textarea>', 'שורה לכל מידה, למשל: S: רוחב 50, אורך 70 (ס״מ). ריק: אין טבלה בכלי.' );
	$row( 'אורך טקסט מקסימלי', $num( '[text_max]', $s['text_max'] ) . ' תווים' );
	$row( 'גובה אות מינימלי', $num( '[min_letter]', $s['min_letter'], '0.1' ) . ' ס״מ' );
	$row( 'גודל קובץ לוגו', $num( '[upload_mb]', $s['upload_mb'] ) . ' MB' );
	$row( 'זמן אספקה', '<input type="text" name="' . esc_attr( $n ) . '[delivery]" value="' . esc_attr( $s['delivery'] ) . '" class="regular-text">', 'מופיע בכלי, בסל ובתשלום. למשל "מוכן תוך 2 ימי עסקים · משלוח עד 4 ימי עסקים".' );
	$row( 'מייל להתראות', '<input type="email" name="' . esc_attr( $n ) . '[notify_email]" value="' . esc_attr( $s['notify_email'] ) . '" class="regular-text" dir="ltr">', 'כל הזמנה עם עיצוב אישי שולחת לכאן מייל עם הקישורים לקבצי ההפקה. ריק: בלי מייל.' );
	$row( 'עמוד הכלי (מזהה)', $num( '[page_id]', $s['page_id'] ), 'העמוד שבו נמצא הקוד הקצר [kl_studio].' );
	$row( 'להחליף את Zakeke', '<label><input type="checkbox" name="' . esc_attr( $n ) . '[take_over]" value="1"' . checked( $s['take_over'], 1, false ) . '> מי שמגיע לעמוד מוצר הבסיס מועבר לעמוד הכלי</label>', 'כך כל הקישורים הקיימים לעיצוב אישי מגיעים לכלי החדש. כשמבטלים את הסימון, עמוד המוצר עם Zakeke חוזר מיד.' );
	$row( 'כותרת בראש הכלי', '<label><input type="checkbox" name="' . esc_attr( $n ) . '[show_title]" value="1"' . checked( $s['show_title'], 1, false ) . '> להציג "עצבו כובע משלכם." ומדבקה</label>' );
	echo '</table>';
	submit_button( 'שמירה' );
	echo '</form></div>';
}
