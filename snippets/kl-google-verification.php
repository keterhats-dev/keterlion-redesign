<?php
/**
 * KL: אימות האתר ב-Google Merchant Center 451027720 (15.12.2026)
 * Code Snippets, scope: front-end. לא למחוק: בלי השורה הזאת גוגל מבטל את האימות.
 */
add_action( 'wp_head', function () {
	echo '<meta name="google-site-verification" content="ZCXMymRr6T0HfwH7lLhrlRNoyKFmKua0aBKIw7762FI" />' . "\n";
}, 1 );
