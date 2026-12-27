<?php
/**
 * KL: chosen product order in "all products" (page 17534) and "all hats" (category 203). 27.12.2026
 * New hats and hats with real photos take turns, so the first rows do not look like mockups (user, 27.12.2026).
 * Products themselves are not changed: turn this snippet off to get the old order back.
 * A visitor who picks another sort (price, new...) gets that sort. To move a product, move its id in the list.
 */
function kl_order_ids( $which ) {
	$lists = array(
		'hats' => array(
			26000, 22265, 19503, 25922, 22190, 26018, 26002, 19117, 25914, 22277, 19627, 26014, 25682, 26012, 25920, 22251,
			26006, 22012, 22304, 25912, 19606, 26016, 26010, 20660, 26004, 16175, 23509, 25908, 22323, 25924, 25910, 21950,
			26008, 15409, 18701, 25916, 22259, 25918, 25906, 22019,
		),
		'all'  => array(
			25644, 22265, 26000, 25658, 19503, 25630, 26757, 26002, 25682, 25922, 22190, 25616, 25914, 25674, 22251, 26741,
			26018, 26703, 19117, 25602, 22277, 26707, 26014, 26675, 19627, 26012, 26647, 25920, 22012, 25666, 26006, 26627,
			22304, 25912, 26671, 19606, 26628, 26016, 26701, 20660, 26010, 26607, 26004, 16175, 26672, 23509, 26608, 25908,
			26734, 22323, 25924, 26587, 21950, 26588, 25910, 26731, 15409, 26008, 26567, 18701, 26568, 25916, 23763, 22259,
			25918, 23760, 22019, 25906,
		),
	);
	return $lists[ $which ];
}

/* all products: the Elementor products widget */
add_filter( 'woocommerce_shortcode_products_query', function ( $args ) {
	if ( is_page( 17534 ) && empty( $_GET['orderby'] ) ) {
		$args['kl_order'] = 'all';
	}
	return $args;
}, 99 );

/* all hats: the category page, and the same list when the filter chips load it from the Store API */
add_action( 'pre_get_posts', function ( $q ) {
	if ( $q->is_main_query() && ! is_admin() && $q->is_tax( 'product_cat', 203 ) && empty( $_GET['orderby'] ) ) {
		$q->set( 'kl_order', 'hats' );
	} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST && 'product' === ( ( (array) $q->get( 'post_type' ) )[0] ?? '' )
		&& isset( $_GET['category'], $_GET['orderby'] ) && '203' === $_GET['category'] && 'menu_order' === $_GET['orderby']
		&& false !== strpos( $_SERVER['REQUEST_URI'] ?? '', 'wc/store' ) ) {
		$q->set( 'kl_order', 'hats' );
	}
}, 99 );

add_filter( 'posts_clauses', function ( $c, $q ) {
	$which = $q->get( 'kl_order' );
	if ( 'hats' !== $which && 'all' !== $which ) {
		return $c;
	}
	global $wpdb;
	$ids   = implode( ',', array_map( 'intval', kl_order_ids( $which ) ) );
	$field = "FIELD({$wpdb->posts}.ID,$ids)";
	$rest  = 'hats' === $which
		? "{$wpdb->posts}.menu_order ASC, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC"
		: "{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
	/* summer goes last: sunglasses (820) and beach mats */
	$summer = "( {$wpdb->posts}.post_title LIKE '%מחצלת%' OR {$wpdb->posts}.ID IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'product_cat' AND tt.term_id = 820 ) )";
	$c['orderby'] = "( $field = 0 ) ASC, $field ASC, $summer ASC, $rest";
	return $c;
}, 999, 2 );
