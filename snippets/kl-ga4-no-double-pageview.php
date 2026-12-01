<?php
// KL: GA4 – Google Analytics for WooCommerce sends ecommerce events only, not another page_view (1.12.2026)
// The page_view for G-7ZYBKNRXNB already comes from Site Kit (and GTM). Without this, every page was counted twice more.
add_filter( 'woocommerce_ga_gtag_config', function ( $config ) {
	$config['send_page_view'] = false;
	return $config;
} );
