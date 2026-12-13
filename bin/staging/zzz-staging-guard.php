<?php
/**
 * Plugin Name: Staging Guard (STAGING COPIES ONLY)
 * Description: A SiteGround staging copy carries live member data and live
 *   Brevo/Stripe keys. This stops all outgoing email and blocks calls to
 *   Brevo and Stripe, so nothing on staging can reach a real member, the real
 *   mailing lists or real payments. Inert on twincities.lu itself.
 *   Not in the repo: copied by hand onto a staging copy, deleted with it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tclas_guard_host = wp_parse_url( home_url(), PHP_URL_HOST );
if ( 'twincities.lu' === $tclas_guard_host || 'www.twincities.lu' === $tclas_guard_host ) {
	return; // production: never interfere
}

// Core wp_mail(): send nothing.
add_filter( 'pre_wp_mail', '__return_false', 1 );

// Brevo replaces wp_mail() with its API, and syncs contacts over the API;
// Stripe is payments. Block both at the HTTP layer.
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	foreach ( [ 'brevo.com', 'sendinblue.com', 'stripe.com' ] as $blocked ) {
		if ( $host === $blocked || str_ends_with( $host, '.' . $blocked ) ) {
			return new WP_Error( 'tclas_staging_guard', 'Blocked on staging: ' . $host );
		}
	}
	return $pre;
}, 1, 3 );

// Make it obvious in the admin.
add_action( 'admin_notices', function () {
	echo '<div class="notice notice-warning"><p><strong>Staging copy:</strong> outgoing email, Brevo and Stripe are switched off by the Staging Guard.</p></div>';
} );
