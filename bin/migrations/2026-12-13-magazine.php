<?php
/**
 * Migration 2026-12-13 — /newsletter/ becomes /magazine/ (feat/photo-gallery).
 *
 *   bin/migrate.sh bin/migrations/2026-12-13-magazine.php          (local)
 *   bin/migrate.sh --prod bin/migrations/2026-12-13-magazine.php   (prod)
 *
 * Run right after deploying the theme. Idempotent: re-running reports OK.
 *
 * 1. Landing page 88: slug newsletter → magazine, title "The Loon & The Lion".
 * 2. Checks the plugins the issue needs (ACF Pro, WP Recipe Maker, TEC).
 * 3. Flushes rewrite rules for /magazine/issue-N/ and /magazine/topic/.
 *
 * Building the issue itself is separate: bin/import-issue.sh.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$log = static function ( string $tag, string $msg ): void { WP_CLI::log( str_pad( $tag, 6 ) . $msg ); };

// ── 1. Landing page ─────────────────────────────────────────────────────────
$want_slug  = 'magazine';
$want_title = 'The Loon & The Lion';
$page       = get_post( 88 );

if ( ! $page || 'page' !== $page->post_type ) {
	$log( 'WARN', 'Page 88 not found (or not a page) — landing page left alone. Check Pages for the magazine landing page.' );
} elseif ( 'page-templates/page-newsletter.php' !== get_page_template_slug( $page ) ) {
	$log( 'WARN', 'Page 88 isn’t on the Newsletter — Current Issue template (' . get_page_template_slug( $page ) . ') — left alone.' );
} else {
	$update = [ 'ID' => 88 ];
	if ( $page->post_name !== $want_slug ) {
		$clash = get_page_by_path( $want_slug );
		if ( $clash && 88 !== $clash->ID ) {
			$log( 'WARN', "Another page (#{$clash->ID}) already uses /magazine/ — slug left as /{$page->post_name}/." );
		} else {
			$update['post_name'] = $want_slug;
		}
	}
	if ( $page->post_title !== $want_title ) {
		$update['post_title'] = $want_title;
	}
	if ( count( $update ) > 1 ) {
		$res = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $res ) ) {
			$log( 'FAIL', 'Page 88: ' . $res->get_error_message() );
		} else {
			$log( 'DONE', 'Page 88 → /' . get_post_field( 'post_name', 88 ) . '/ “' . get_the_title( 88 ) . '”' );
		}
	} else {
		$log( 'OK', 'Page 88 already /magazine/ “The Loon & The Lion”' );
	}
}

// ── 2. Plugins the issue depends on ─────────────────────────────────────────
$needs = [
	'advanced-custom-fields-pro/acf.php'         => 'ACF Pro (issue fields)',
	'wp-recipe-maker/wp-recipe-maker.php'        => 'WP Recipe Maker (Kniddelen recipe card)',
	'the-events-calendar/the-events-calendar.php' => 'The Events Calendar (event rows)',
];
foreach ( $needs as $file => $what ) {
	$log( is_plugin_active( $file ) ? 'OK' : 'WARN', $what . ( is_plugin_active( $file ) ? ' active' : ' NOT active — activate it before importing the issue' ) );
}
foreach ( [ 'tclas_issue_by_number', 'tclas_issue_preview_url', 'tclas_mag_event_shortcode' ] as $fn ) {
	if ( ! function_exists( $fn ) ) {
		$log( 'FAIL', "Theme function $fn() missing — deploy the theme first." );
	}
}

// ── 3. Routes ───────────────────────────────────────────────────────────────
flush_rewrite_rules( false );
$log( 'DONE', 'Rewrite rules flushed' );

WP_CLI::success( 'Magazine migration finished.' );
