<?php
/**
 * Migration: gift memberships (2026-11-22).
 *
 * Creates the /gift/ page ("Give a membership") on the Gift Membership
 * template. The gifts table creates itself on the next page load
 * (inc/gift-memberships.php), but this makes sure of it too.
 *
 * Idempotent: skips the page if /gift/ already exists.
 *
 * Run:  bin/migrate.sh bin/migrations/2026-11-22-gift-memberships.php
 *       bin/migrate.sh --prod bin/migrations/2026-11-22-gift-memberships.php
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

if ( ! function_exists( 'tclas_gm_create_table' ) ) {
	WP_CLI::error( 'Gift memberships code is not deployed (inc/gift-memberships.php).' );
}

tclas_gm_create_table();
WP_CLI::log( 'Gifts table ready: ' . tclas_gm_table() );

$page = get_page_by_path( 'gift' );
if ( $page ) {
	WP_CLI::log( "/gift/ already exists (ID {$page->ID}, {$page->post_status}), skipping." );
	if ( 'page-templates/page-gift.php' !== get_page_template_slug( $page ) ) {
		WP_CLI::warning( '/gift/ is not on the Gift Membership template — check it by hand.' );
	}
	return;
}

$id = wp_insert_post( [
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Give a membership',
	'post_name'    => 'gift',
	'post_content' => '',
	'post_author'  => 1,
], true );

if ( is_wp_error( $id ) ) {
	WP_CLI::error( $id->get_error_message() );
}
update_post_meta( $id, '_wp_page_template', 'page-templates/page-gift.php' );
WP_CLI::success( "Created /gift/ (page ID {$id})." );
