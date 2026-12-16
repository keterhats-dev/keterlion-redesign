<?php
/**
 * KL: Meta Purchase רק אחרי תשלום (Code Snippets)
 *
 * Meta for WooCommerce 3.7.9 שולח Purchase מהשרת כבר ביצירת ההזמנה
 * (woocommerce_new_order / checkout_update_order_meta), כשהיא עוד pending,
 * לפני התשלום ב-Takbull. תשלום שנכשל נספר כרכישה (25800, 25834).
 *
 * כאן: מורידים את שתי נקודות השליחה האלה, ושולחים במקומן רק כשההזמנה שולמה:
 * - שרת: woocommerce_payment_complete, ומעבר ל-processing או completed
 * - דפדפן (עמוד התודה): רק אם ההזמנה כבר שולמה
 * התוסף עצמו מונע כפילות (דגלי _meta_purchase_tracked_*), ו-event_id משותף.
 * כיבוי הקטע מחזיר את ההתנהגות המקורית.
 */

add_action( 'wp_loaded', function () {
	global $wp_filter;
	$tracker = null;

	foreach ( array( 'woocommerce_new_order' => 10, 'woocommerce_checkout_update_order_meta' => 30, 'woocommerce_thankyou' => 40 ) as $hook => $prio ) {
		if ( empty( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks[ $prio ] ) ) {
			continue;
		}
		foreach ( $wp_filter[ $hook ]->callbacks[ $prio ] as $cb ) {
			$f = $cb['function'];
			if ( is_array( $f ) && is_object( $f[0] ) && 'inject_purchase_event' === $f[1] ) {
				$tracker = $f[0];
				remove_action( $hook, $f, $prio );
			}
		}
	}

	if ( ! $tracker ) {
		return; // התוסף לא פעיל או השתנה: לא נוגעים בכלום
	}
	$GLOBALS['kl_meta_purchase_fix'] = true;

	$send_if_paid = function ( $order_id ) use ( $tracker ) {
		$order = wc_get_order( $order_id );
		if ( $order && $order->is_paid() ) {
			$tracker->inject_purchase_event( $order_id, $order );
		}
	};

	add_action( 'woocommerce_thankyou', $send_if_paid, 40 );                 // דפדפן
	add_action( 'woocommerce_payment_complete', $send_if_paid, 20 );         // שרת
	add_action( 'woocommerce_order_status_processing', $send_if_paid, 20 );  // שרת
	add_action( 'woocommerce_order_status_completed', $send_if_paid, 20 );   // שרת
}, 20 );

// בדיקה: בעמודי הניהול בלבד מופיעה הערה אם התיקון נכנס לפעולה
add_action( 'admin_footer', function () {
	if ( current_user_can( 'manage_options' ) ) {
		echo '<!-- kl-meta-purchase-fix:' . ( empty( $GLOBALS['kl_meta_purchase_fix'] ) ? 'off' : 'on' ) . ' -->';
	}
} );
