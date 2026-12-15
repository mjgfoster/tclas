<?php
/**
 * Migration 2026-12-14 — publish the "Share with us" page (/magazine/submit/).
 *
 *   bin/migrate.sh bin/migrations/2026-12-14-magazine-submit.php          (local)
 *   bin/migrate.sh --prod bin/migrations/2026-12-14-magazine-submit.php   (prod)
 *
 * Run right after deploying the theme (the closing box on magazine pages links
 * here). Idempotent. The form itself stays members-only (template logic).
 * Page title becomes "Share with The Loon & The Lion" to match the template's h1
 * (was "Write for…" until 12/15; rerunning renames it).
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$log  = static function ( string $tag, string $msg ): void { WP_CLI::log( str_pad( $tag, 6 ) . $msg ); };
$page = get_page_by_path( 'magazine/submit' );

if ( ! $page ) {
	WP_CLI::error( 'No page at /magazine/submit/ — create it (template "Newsletter Submission", parent "The Loon & The Lion") and rerun.' );
}
if ( 'page-templates/page-newsletter-submit.php' !== get_page_template_slug( $page ) ) {
	WP_CLI::error( "Page #{$page->ID} at /magazine/submit/ isn't on the Newsletter Submission template — left alone." );
}

$want_title = 'Share with The Loon & The Lion';
$update     = [ 'ID' => $page->ID ];
if ( 'publish' !== $page->post_status ) { $update['post_status'] = 'publish'; }
if ( $page->post_title !== $want_title ) { $update['post_title'] = $want_title; }

if ( count( $update ) > 1 ) {
	$r = wp_update_post( $update, true );
	if ( is_wp_error( $r ) ) { WP_CLI::error( $r->get_error_message() ); }
	$log( 'DONE', "Page #{$page->ID} → published as “{$want_title}” at /magazine/submit/" );
} else {
	$log( 'OK', "Page #{$page->ID} already published as “{$want_title}”" );
}

WP_CLI::success( 'Submit page migration finished.' );
