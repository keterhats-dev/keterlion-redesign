<?php
/**
 * KL product gallery loop (17.12.2026, the user asked that swiping product images goes on after the last image instead of stopping).
 * WooCommerce's FlexSlider stops at the last image (animationLoop false). This turns the loop on, on every product page.
 * The colour picker (snippet #33) skips FlexSlider's .clone copies. Undo: deactivate this snippet and purge LiteSpeed.
 *
 * Live copy: Code Snippets #46 "KL product gallery loop" (PHP, runs everywhere).
 */
add_filter( 'woocommerce_single_product_carousel_options', function ( $options ) {
	$options['animationLoop'] = true;
	return $options;
} );
