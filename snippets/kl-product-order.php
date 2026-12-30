<?php
/**
 * KL: chosen product order in "all products" (page 17534), "all hats" (203), Dad Cap (218), baseball (72) and the collections mindset (760) and roots (758). 27.12.2026
 * New hats and hats with real photos take turns, so the first rows do not look like mockups (user, 27.12.2026).
 * Products themselves are not changed: turn this snippet off to get the old order back.
 * A visitor who picks another sort (price, new...) gets that sort. To move a product, move its id in the list.
 */
function kl_order_ids( $which ) {
	$lists = array(
		/* a mockup, then a real photo, all the way (30.12.2026, with 17 new hats) */
		'hats' => array(
			26000, 22265, 26815, 19503, 25922, 22190, 26935, 23521, 26836, 19117, 26018, 22277, 26892, 19627, 26828, 22118, 26002, 25682, 26865, 22251, 26952, 23484,
			25914, 22012, 26853, 22304, 26014, 19606, 26941, 23498, 26916, 20660, 26903, 18758, 26012, 16175, 26803, 23509, 25920, 22323, 26956, 22314, 26867, 21950,
			26006, 15409, 26915, 18701, 26937, 23513, 25912, 22259, 26843, 22019, 26016, 22158, 26855, 22053, 26010, 19464, 26958, 22097, 26877, 22145,
			26004, 19495, 26904, 22201, 25908, 22130, 26891, 23462, 25924, 22035, 26816, 22309, 25910, 19095, 26830, 18777,
			26008, 22139, 26804, 22298, 25916, 22207, 25918, 16001, 25906, 22179,
		),
		'dad'  => array(
			26000, 22265, 26815, 19503, 26892, 22190, 26935, 23521, 26828, 22118, 26002, 22277, 26865, 22251, 26952, 23484, 25914, 22012, 26916, 22304, 26903, 18758, 26941, 23498, 26012, 20660,
			26803, 23509, 26006, 22323, 26915, 21950, 26937, 23513, 25912, 15409, 26855, 18701, 26010, 22259, 26004, 22019, 26958, 22097, 26904, 22158,
			25908, 19464, 26891, 22145, 26816, 19495, 25910, 22130, 26008, 23462, 26804, 22309, 25916, 19095, 25906, 22139,
		),
		'baseball' => array(
			25922, 19117, 26836, 16175, 26018, 22201, 26956, 19204, 26853, 22053, 26014, 16179, 25920, 22035, 26867, 16115, 26843, 18777,
			26016, 13748, 26877, 16001, 25924, 75, 26830, 15687, 25918, 34,
		),
		/* collections: a shirt every few hats */
		'mindset' => array(
			26000, 22304, 26731, 22190, 26804, 22298, 26892, 20660, 26671, 23462, 26941, 23503, 26853, 22130, 25922, 22323, 26952, 23513, 26707, 22314,
			26002, 23509, 26830, 19095, 26956, 22097, 26675, 22139, 26916, 21950, 26014, 15409, 26734, 22124, 26803, 22170, 26010, 18701,
			26843, 23484, 26012, 23521, 25916, 22184, 26891, 22113, 25910, 23498, 26008, 23479, 25924, 21977, 26004, 22318,
			25906, 23493,
		),
		'roots' => array(
			26836, 19503, 26757, 16115, 26865, 22309, 26904, 19117, 26703, 22145, 26915, 19606, 25914, 19464, 26016, 15708,
			26701, 16175, 25912, 22105, 26006, 22135, 25920, 16179,
		),
		'all'  => array(
			25644, 22265, 26000, 25658, 26815, 19503, 25630, 26836, 26757, 26002, 25682, 25922, 22190, 26935, 23521, 26892, 25616, 25914,
			25674, 26865, 22251, 26952, 23484, 26741, 26828, 22118, 26018, 26703, 26853, 19117, 25602, 26903, 18758, 26941, 23498, 26916, 22277, 26707, 26014, 26675, 26803, 19627,
			26012, 26647, 25920, 22012, 26867, 25666, 26006, 26627, 26915, 22304, 25912, 26671, 26843, 19606, 26628, 26016,
			26701, 26855, 20660, 26010, 26607, 26004, 16175, 26877, 26672, 23509, 26904, 26608, 25908, 26734, 26891, 22323, 26956, 22314,
			25924, 26587, 26816, 21950, 26937, 23513, 26588, 25910, 26731, 26830, 15409, 26008, 26567, 26804, 18701, 26568, 25916, 23763,
			22259, 25918, 23760, 22019, 26958, 22097, 25906,
		),
	);
	return $lists[ $which ];
}

/* category id => list */
function kl_order_cats() {
	return array( 203 => 'hats', 218 => 'dad', 72 => 'baseball', 760 => 'mindset', 758 => 'roots' );
}

/* all products: the Elementor products widget */
add_filter( 'woocommerce_shortcode_products_query', function ( $args ) {
	if ( is_page( 17534 ) && empty( $_GET['orderby'] ) ) {
		$args['kl_order'] = 'all';
	}
	return $args;
}, 99 );

/* the categories in kl_order_cats: the category page, and the same list when the filter chips load it from the Store API */
add_action( 'pre_get_posts', function ( $q ) {
	$cats = kl_order_cats();
	if ( $q->is_main_query() && ! is_admin() && empty( $_GET['orderby'] ) ) {
		foreach ( $cats as $id => $list ) {
			if ( $q->is_tax( 'product_cat', $id ) ) {
				$q->set( 'kl_order', $list );
				break;
			}
		}
	} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST && 'product' === ( ( (array) $q->get( 'post_type' ) )[0] ?? '' )
		&& isset( $_GET['category'], $_GET['orderby'] ) && is_string( $_GET['category'] ) && isset( $cats[ $_GET['category'] ] ) && 'menu_order' === $_GET['orderby']
		&& false !== strpos( $_SERVER['REQUEST_URI'] ?? '', 'wc/store' ) ) {
		$q->set( 'kl_order', $cats[ $_GET['category'] ] );
	}
}, 99 );

add_filter( 'posts_clauses', function ( $c, $q ) {
	$which = $q->get( 'kl_order' );
	if ( ! in_array( $which, array( 'hats', 'dad', 'baseball', 'mindset', 'roots', 'all' ), true ) ) {
		return $c;
	}
	global $wpdb;
	$ids   = implode( ',', array_map( 'intval', kl_order_ids( $which ) ) );
	$field = "FIELD({$wpdb->posts}.ID,$ids)";
	$rest  = 'all' !== $which
		? "{$wpdb->posts}.menu_order ASC, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC"
		: "{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
	/* summer goes last: sunglasses (820) and beach mats */
	$summer = "( {$wpdb->posts}.post_title LIKE '%מחצלת%' OR {$wpdb->posts}.ID IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'product_cat' AND tt.term_id = 820 ) )";
	$c['orderby'] = "( $field = 0 ) ASC, $field ASC, $summer ASC, $rest";
	return $c;
}, 999, 2 );
