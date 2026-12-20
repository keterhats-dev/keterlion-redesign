<?php
/**
 * Settings: defaults, stored overrides (option kls_settings) and the fixed lists (threads, fonts, sides).
 */
defined( 'ABSPATH' ) || exit;

function kls_defaults() {
	return array(
		'product_id'  => 22544,           // "כובע מותאם אישית": the variations (shape × colour) are the caps we sell
		'type_price'  => array( 'gallery' => 50, 'text' => 79, 'logo' => 129 ), // one cap: added to the cap price, by the dearest decoration
		'extra'       => 35,              // every decorated side after the first, per cap
		'shirt_print' => 60,              // one shirt: the print on one side (was ₪100 on any side and quantity until 15.12.2026)
		'shirt_tiers' => '2-2:50, 3-5:40, 6-9:30, 10-23:20', // more shirts: the print by quantity (the owner, 15.12.2026)
		'shirt_extra' => 35,              // the print on the second side, per shirt
		'tiers'       => '2-2:50, 3-5:50, 6-9:10, 10-23:0', // quantity: added to the cap price, includes one decoration of any type
		'type_tiers'  => array( 'gallery' => '2-2:40, 3-5:30, 6-9:25, 10-23:0', 'text' => '2-2:60, 3-5:50, 6-9:35, 10-23:5', 'logo' => '2-2:100, 3-5:80, 6-9:50, 10-23:10' ), // the same by type; the dearest counts (the owner, 15.12.2026: logo 229 / 200 / 180 / 150 / 110)
		'max_qty'     => 23,
		'text_max'    => 18,
		'min_letter'  => 0.8,             // cm
		'upload_mb'   => 10,
		'b2b_url'     => '',
		'shirt_sizes' => '',              // the shirt's size chart, one line a size ("S: רוחב 50, אורך 70"); empty = no chart in the tool
		'delivery'    => 'מוכן תוך 2 ימי עסקים מההזמנה · משלוח עד 4 ימי עסקים', // the owner, 1.12.2026; 'מההזמנה' 15.12
		'show_title'  => 1,
		'notify_email'=> '',
		'page_id'     => 0,               // the page with [kl_studio]
		'take_over'   => 0,               // 1 = the product page (Zakeke) sends visitors to the studio page instead
	);
}

function kls_settings() {
	static $s = null;
	if ( null === $s ) {
		$s = wp_parse_args( (array) get_option( 'kls_settings', array() ), kls_defaults() );
		$s['type_price'] = wp_parse_args( (array) $s['type_price'], kls_defaults()['type_price'] );
		$s['type_tiers'] = wp_parse_args( (array) $s['type_tiers'], kls_defaults()['type_tiers'] );
	}
	return $s;
}

/** "2-5:50, 6-9:10" → [ ['min'=>2,'max'=>5,'add'=>50], ... ] sorted by min. */
/** Parses "2-5:50, 6-9:10" into rows sorted by min. */
function kls_parse_tiers( $str ) {
	$out = array();
	foreach ( explode( ',', (string) $str ) as $part ) {
		if ( preg_match( '/^\s*(\d+)\s*-\s*(\d+)\s*:\s*(-?\d+(?:\.\d+)?)\s*$/', $part, $m ) ) {
			$out[] = array( 'min' => (int) $m[1], 'max' => (int) $m[2], 'add' => (float) $m[3] );
		}
	}
	usort( $out, function ( $a, $b ) { return $a['min'] - $b['min']; } );
	return $out;
}

function kls_tiers( $type = '' ) {
	$out = array();
	$s   = kls_settings();
	$str = ( $type && ! empty( $s['type_tiers'][ $type ] ) ) ? $s['type_tiers'][ $type ] : $s['tiers']; // a type without its own tiers uses the general ones
	foreach ( explode( ',', (string) $str ) as $part ) {
		if ( preg_match( '/^\s*(\d+)\s*-\s*(\d+)\s*:\s*(-?\d+(?:\.\d+)?)\s*$/', $part, $m ) ) {
			$out[] = array( 'min' => (int) $m[1], 'max' => (int) $m[2], 'add' => (float) $m[3] );
		}
	}
	usort( $out, function ( $a, $b ) { return $a['min'] - $b['min']; } );
	return $out;
}

/** Sides, in the order the customer sees them. Keys match the image files and cap-model.json. */
function kls_sides() {
	return array( 'front' => 'חזית', 'right' => 'צד ימין', 'left' => 'צד שמאל', 'back' => 'מאחור' );
}

/** Thread colours: the 17 colours of the embroidery files (number = thread code in the file names). Hex is for the preview only. */
function kls_threads() {
	return array(
		array( 'code' => '2150', 'name' => 'שחור', 'hex' => '#141414' ),
		array( 'code' => '2149', 'name' => 'לבן', 'hex' => '#F6F6F2' ),
		array( 'code' => '2296', 'name' => 'כסף כהה', 'hex' => '#8E9196' ),
		array( 'code' => '2275', 'name' => 'בז׳', 'hex' => '#D9C49A' ),
		array( 'code' => '2290', 'name' => 'חום בהיר', 'hex' => '#A57A4E' ),
		array( 'code' => '2135', 'name' => 'חום', 'hex' => '#5A3A22' ),
		array( 'code' => '2050', 'name' => 'כתום', 'hex' => '#EE7A1E' ),
		array( 'code' => '2005', 'name' => 'צהוב ניאון', 'hex' => '#DDEB1C' ),
		array( 'code' => '2182', 'name' => 'אדום בהיר', 'hex' => '#D8343A' ),
		array( 'code' => '2166', 'name' => 'ורוד', 'hex' => '#EE86B2' ),
		array( 'code' => '2084', 'name' => 'סגול', 'hex' => '#6A3C99' ),
		array( 'code' => '2085', 'name' => 'שזיף', 'hex' => '#6E2A5A' ),
		array( 'code' => '2069', 'name' => 'כחול רויאל', 'hex' => '#1F4FB5' ),
		array( 'code' => '2066', 'name' => 'כחול רויאל בהיר', 'hex' => '#3E7BD8' ),
		array( 'code' => '2073', 'name' => 'נייבי', 'hex' => '#1E2848' ),
		array( 'code' => '2242', 'name' => 'ירוק', 'hex' => '#1E7A3C' ),
		array( 'code' => '2250', 'name' => 'ירוק עלה', 'hex' => '#6BAE3A' ),
	);
}

/**
 * Fonts for text.
 * Hebrew: the 12 embroidery fonts the shop has in Hatch (ESA files the owner sent on 25.11.2026: 1-Ariel, 1-Aharoni ... ).
 *   They hold Hebrew letters, digits and punctuation only, so they are offered for Hebrew text only.
 * English: Hatch's Block 2 and Windows fonts that Hatch converts (Arial, Times New Roman, Impact, Rockwell).
 * hatch  = the font to pick in Hatch. css = a free web font that looks like it, so every customer sees the same preview.
 * exact  = the web font is a clone or a revival of the same design; otherwise it is the closest look-alike found.
 * he/en  = which letters the font has. Text with Hebrew gets fonts with he, text with English letters gets fonts with en.
 */
function kls_fonts() {
	return array(
		array( 'id' => 'ariel', 'name' => 'אריאל', 'hatch' => '1-Ariel', 'css' => "'Arimo',Arial,sans-serif", 'w' => 700, 'g' => 'Arimo:wght@700', 'he' => true, 'en' => false, 'exact' => true ),
		array( 'id' => 'aharoni', 'name' => 'אהרוני', 'hatch' => '1-Aharoni', 'css' => "'Heebo',sans-serif", 'w' => 800, 'g' => 'Heebo:wght@800', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'frank', 'name' => 'פרנק', 'hatch' => '1-Frank', 'css' => "'Frank Ruhl Libre',serif", 'w' => 700, 'g' => 'Frank+Ruhl+Libre:wght@700;900', 'he' => true, 'en' => false, 'exact' => true ),
		array( 'id' => 'david', 'name' => 'דוד', 'hatch' => '1-David', 'css' => "'David Libre',serif", 'w' => 700, 'g' => 'David+Libre:wght@700', 'he' => true, 'en' => false, 'exact' => true ),
		array( 'id' => 'narkis', 'name' => 'נרקיס', 'hatch' => '1-Narkis', 'css' => "'Assistant',sans-serif", 'w' => 700, 'g' => 'Assistant:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'tahoma', 'name' => 'טאהומה', 'hatch' => '1-Tahoma', 'css' => "Tahoma,'Noto Sans Hebrew',sans-serif", 'w' => 700, 'g' => 'Noto+Sans+Hebrew:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'hazvi', 'name' => 'הצבי', 'hatch' => '1-Hazvi', 'css' => "'Suez One',serif", 'w' => 400, 'g' => 'Suez+One', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'sharon', 'name' => 'שרון', 'hatch' => '1-Sharon', 'css' => "'Secular One',sans-serif", 'w' => 400, 'g' => 'Secular+One', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'manuel', 'name' => 'מנואל', 'hatch' => '1-Manuel', 'css' => "'Rubik',sans-serif", 'w' => 700, 'g' => 'Rubik:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'mantova', 'name' => 'מנטובה', 'hatch' => '1-Mantova', 'css' => "'Bellefair',serif", 'w' => 400, 'g' => 'Bellefair', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'stam', 'name' => 'סת״ם', 'hatch' => '1-Stam Bold', 'css' => "'Stam Ashkenaz CLM','Frank Ruhl Libre',serif", 'w' => 400, 'g' => 'Frank+Ruhl+Libre:wght@700;900', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'guttman', 'name' => 'כתב יד', 'hatch' => 'Guttman Yad Bold', 'css' => "'Playpen Sans Hebrew','Amatic SC',cursive", 'w' => 700, 'g' => 'Playpen+Sans+Hebrew:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		// English. Block 2 is one of Hatch's own embroidery fonts: the preview uses a similar bold block face.
		array( 'id' => 'block2', 'name' => 'Block 2', 'hatch' => 'Block 2', 'css' => "'Archivo',sans-serif", 'w' => 800, 'g' => 'Archivo:wght@800', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'arial', 'name' => 'Arial', 'hatch' => 'Arial', 'css' => "'Arimo',Arial,sans-serif", 'w' => 700, 'g' => 'Arimo:wght@700', 'he' => false, 'en' => true, 'exact' => true ),
		array( 'id' => 'times', 'name' => 'Times', 'hatch' => 'Times New Roman', 'css' => "'Tinos','Times New Roman',serif", 'w' => 700, 'g' => 'Tinos:wght@700', 'he' => false, 'en' => true, 'exact' => true ),
		array( 'id' => 'impact', 'name' => 'Impact', 'hatch' => 'Impact', 'css' => "'Anton',Impact,sans-serif", 'w' => 400, 'g' => 'Anton', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'rockwell', 'name' => 'Rockwell', 'hatch' => 'Rockwell', 'css' => "'Arvo',Rockwell,serif", 'w' => 700, 'g' => 'Arvo:wght@700', 'he' => false, 'en' => true, 'exact' => false ),
		// 20.12 (the owner: "all the Guttman fonts", "and also STaM"): Guttman fonts, Windows fonts that Hatch converts. They must be
		// installed on the embroidery computer. The preview is a free look-alike until the real files are checked for web use.
		array( 'id' => 'keren', 'name' => 'קרן', 'hatch' => 'Guttman Keren', 'css' => "'Fredoka',sans-serif", 'w' => 700, 'g' => 'Fredoka:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'kav', 'name' => 'קו', 'hatch' => 'Guttman Kav', 'css' => "'IBM Plex Sans Hebrew',sans-serif", 'w' => 700, 'g' => 'IBM+Plex+Sans+Hebrew:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'haim', 'name' => 'חיים', 'hatch' => 'Guttman Haim', 'css' => "'Karantina',sans-serif", 'w' => 700, 'g' => 'Karantina:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'adii', 'name' => 'עדי', 'hatch' => 'Guttman Adii', 'css' => "'Miriam Libre',sans-serif", 'w' => 700, 'g' => 'Miriam+Libre:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'drogolin', 'name' => 'דרוגולין', 'hatch' => 'Guttman Drogolin', 'css' => "'Bona Nova',serif", 'w' => 700, 'g' => 'Bona+Nova:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'yadbrush', 'name' => 'מכחול', 'hatch' => 'Guttman Yad-Brush', 'css' => "'Amatic SC',cursive", 'w' => 700, 'g' => 'Amatic+SC:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		array( 'id' => 'vilna', 'name' => 'וילנא', 'hatch' => 'Guttman Vilna', 'css' => "'Noto Serif Hebrew',serif", 'w' => 700, 'g' => 'Noto+Serif+Hebrew:wght@700', 'he' => true, 'en' => false, 'exact' => false ),
		// 20.12: more of Hatch's own embroidery fonts (from the owner's photos of Hatch 4), each with a free web look-alike
		array( 'id' => 'oldenglish', 'name' => 'Old English', 'hatch' => 'Old English', 'css' => "'UnifrakturMaguntia',serif", 'w' => 400, 'g' => 'UnifrakturMaguntia', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'college', 'name' => 'College', 'hatch' => 'College', 'css' => "'Graduate',serif", 'w' => 400, 'g' => 'Graduate', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'script2', 'name' => 'Script', 'hatch' => 'Script2', 'css' => "'Pacifico',cursive", 'w' => 400, 'g' => 'Pacifico', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'futura', 'name' => 'Futura', 'hatch' => 'Futura', 'css' => "'Jost',sans-serif", 'w' => 700, 'g' => 'Jost:wght@700', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'bodoni', 'name' => 'Bodoni', 'hatch' => 'Bodoni', 'css' => "'Bodoni Moda',serif", 'w' => 700, 'g' => 'Bodoni+Moda:wght@700', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'garamond', 'name' => 'Garamond', 'hatch' => 'Garamond', 'css' => "'EB Garamond',serif", 'w' => 700, 'g' => 'EB+Garamond:wght@700', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'typewriter', 'name' => 'Typewriter', 'hatch' => 'Typewriter', 'css' => "'Courier Prime',monospace", 'w' => 700, 'g' => 'Courier+Prime:wght@700', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'microgramma', 'name' => 'Microgramma', 'hatch' => 'Microgramma', 'css' => "'Michroma',sans-serif", 'w' => 400, 'g' => 'Michroma', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'felttip', 'name' => 'Felt Tip', 'hatch' => 'Felt Tip', 'css' => "'Permanent Marker',cursive", 'w' => 400, 'g' => 'Permanent+Marker', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'racer', 'name' => 'Racer', 'hatch' => 'Racer', 'css' => "'Racing Sans One',sans-serif", 'w' => 400, 'g' => 'Racing+Sans+One', 'he' => false, 'en' => true, 'exact' => false ),
		array( 'id' => 'stencil', 'name' => 'Stencil', 'hatch' => 'Stencil Block', 'css' => "'Allerta Stencil',sans-serif", 'w' => 400, 'g' => 'Allerta+Stencil', 'he' => false, 'en' => true, 'exact' => false ),
	);
}

function kls_find( $list, $key, $value ) {
	foreach ( $list as $row ) {
		if ( (string) $row[ $key ] === (string) $value ) {
			return $row;
		}
	}
	return null;
}

/** Rules shown next to the logo upload (from the Zakeke upload notice of 16.11.2026). */
function kls_logo_rules() {
	return array(
		'אותיות בגובה 0.8 ס״מ לפחות',
		'עד 4 צבעים, בלי מעברי צבע, צללים או תמונות',
		'בחזית עד 14 ס״מ ברוחב ו-6 ס״מ בגובה',
		'אחרי ההזמנה בודקים כל לוגו. אם הוא לא מתאים לרקמה, נחזור אליכם ב-WhatsApp ונתאים אותו יחד. אם לא נמצא פתרון, תקבלו החזר כספי',
	);
}

/** The shirt's size chart from the settings: [ [ 'S', 'רוחב 50, אורך 70' ], … ]. A line without ":" is kept whole. */
function kls_shirt_sizes() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) kls_settings()['shirt_sizes'] ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$p     = array_map( 'trim', explode( ':', $line, 2 ) );
		$out[] = count( $p ) > 1 ? $p : array( '', $p[0] );
	}
	return $out;
}
