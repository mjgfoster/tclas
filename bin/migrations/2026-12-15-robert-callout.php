<?php
/**
 * Migration 2026-12-15 — remove the "Tell us your news" call-out (and the
 * spacer above it) from Robert Foldes's member spotlight. The magazine's
 * closing box now asks for member news, so the call-out repeated it.
 *
 *   bin/migrate.sh bin/migrations/2026-12-15-robert-callout.php          (local)
 *   bin/migrate.sh --prod bin/migrations/2026-12-15-robert-callout.php   (prod)
 *
 * Matches the call-out by its block structure (a Group with class
 * tclas-nl-cta, plus an optional Spacer block right before it), so small
 * wording edits inside it don't matter. Removes it only if there is exactly
 * one. Idempotent. Saves as user 1, so the post gets a revision.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

wp_set_current_user( 1 );

global $wpdb;
$slug = 'member-spotlight-robert-foldes';
$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'post' AND post_status <> 'trash'", $slug ) );
if ( ! $id ) {
	WP_CLI::error( "NOT FOUND  post “{$slug}”" );
}

$content = get_post( $id )->post_content;
$pattern = '~(?:\s*<!-- wp:spacer[^>]*-->.*?<!-- /wp:spacer -->)?\s*<!-- wp:group \{[^}]*"className":"tclas-nl-cta"[^>]*-->.*?<!-- /wp:group -->~s';
$n       = preg_match_all( $pattern, $content );

if ( 0 === $n ) {
	WP_CLI::log( "OK         #{$id}: no “Tell us your news” call-out left (already removed)" );
	return;
}
if ( $n > 1 ) {
	WP_CLI::error( "AMBIGUOUS  #{$id}: {$n} call-outs found; left alone" );
}

$new = rtrim( preg_replace( $pattern, '', $content, 1 ) ) . "\n";
$r   = wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => $new ] ), true );
if ( is_wp_error( $r ) ) {
	WP_CLI::error( $r->get_error_message() );
}
clean_post_cache( $id );
if ( get_post( $id )->post_content !== $new ) {
	WP_CLI::warning( "#{$id}: saved text differs from intended — check the editor." );
}
WP_CLI::success( "DONE       #{$id}: removed the “Tell us your news” call-out and the spacer above it" );
