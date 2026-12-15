<?php
/**
 * Migration 2026-12-15 — Issue 1 copyedits from Ray's review.
 *
 *   bin/migrate.sh bin/migrations/2026-12-15-issue1-copyedits.php          (local)
 *   bin/migrate.sh --prod bin/migrations/2026-12-15-issue1-copyedits.php   (prod)
 *
 * Prod WordPress is the master copy of Issue 1, so each edit is an exact
 * string swap on the text as it stands. Idempotent. Each edit logs:
 *   DONE       replaced now
 *   OK         already done (the new text is there)
 *   NOT FOUND  neither old nor new text is there: the passage was changed by
 *              hand since. Left alone; fix it in the editor.
 *   AMBIGUOUS  the old text occurs more than once. Left alone.
 *
 * Saves through wp_update_post as user 1, so every changed post gets a
 * revision (roll back from the editor) and content isn't run through kses.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

wp_set_current_user( 1 );

$log   = static function ( string $tag, string $msg ): void { WP_CLI::log( str_pad( $tag, 10 ) . $msg ); };
$short = static function ( string $s ): string {
	$s = preg_replace( '/\s+/', ' ', wp_strip_all_tags( $s ) );
	return mb_strlen( $s ) > 70 ? mb_substr( $s, 0, 67 ) . '…' : $s;
};

$lsc_url = home_url( '/magazine/issue-1/luxembourg-song-contest-2027/' );

// slug => list of [ field, old, new ]. Old text is the raw post_content as it
// stands on prod (markup included), checked against the preview pages 12/15.
$edits = [
	'christmas-eve-on-rtl-2026' => [
		[ 'post_content', 'from Cathedral Notre-Dame de Luxembourg', 'from the Notre-Dame Cathedral' ],
		[ 'post_content', 'there are usually reruns over the holidays and available to watch on demand',
			'there are usually reruns over the holidays, and the programs are available to watch on demand' ],
		// New paragraph right after the schedule list.
		[ 'post_content',
			"</ul>\n<!-- /wp:list -->\n\n<!-- wp:paragraph -->\n<p>You can watch everything live",
			"</ul>\n<!-- /wp:list -->\n\n<!-- wp:paragraph -->\n<p>We’re using the spellings from RTL’s schedule. You may also see <span lang=\"lb\">Krëschtusprooch</span> or <span lang=\"lb\">Chrëschtmetten</span>; both spellings are in use.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>You can watch everything live" ],
	],
	'luxembourg-song-contest-2027' => [
		[ 'post_content', 'tied for <em>second-most number of wins</em>', 'tied for the <em>second-most wins</em>' ],
		[ 'post_content', 'To understand what a feat five wins is, it means Luxembourg is', 'To put five wins in perspective, Luxembourg is' ],
		[ 'post_content', 'to select their champion', 'to select its champion' ],
		[ 'post_content', 'a respectable 13 of 25', 'a respectable 13th of 25' ],
		[ 'post_content', 'slipped to 22 of 26', 'slipped to 22nd of 26' ],
		[ 'post_content', 'the fourth Luxembourg Song Contest since,', 'the fourth Luxembourg Song Contest since the return,' ],
	],
	'looking-back-2026' => [
		[ 'post_content', 'Although not a TCLAS event,', 'Although it wasn’t a TCLAS event,' ],
		[ 'post_content', 'throughout the Midwest, and made a stop', 'throughout the Midwest and made a stop' ],
		[ 'post_content', 'Peer-to-peer citizenship workshop:', 'Peer-to-Peer Citizenship Workshop:' ],
		[ 'post_content', '<p>The Twin Cities Luxembourg American Society did a', '<p>Twin Cities Luxembourg American Society did a' ],
		[ 'post_content', 'a hardy few threw on raincoats', 'a few dozen hardy souls threw on raincoats' ],
	],
	'coming-up-winter-2027' => [
		[ 'post_content', 'Dual Citizen Brewing</a> in St. Paul', 'Dual Citizen Brewing</a> in Saint Paul' ],
		[ 'post_excerpt', 'join us in for happy hour or the Luxembourg Song Contest watch party.',
			'join us for happy hour, the Luxembourg Song Contest watch party or Travel to Luxembourg 101.' ],
		[ 'post_content', 'More below, in Zu Lëtzebuerg.',
			'More in <a href="' . esc_url( $lsc_url ) . '">Zu Lëtzebuerg</a>.' ],
	],
	'member-spotlight-robert-foldes' => [
		[ 'post_content', '(“The last one shuts the door”)', '(“And the last one shuts the door”)' ],
	],
	'baked-kniddelen-gruyere-leek-sauce' => [
		[ 'post_content', 'Now, although I enjoy the cream-and-bacon sauce, I wanted', 'Now, I enjoy the cream-and-bacon sauce, but I wanted' ],
	],
];

global $wpdb;
$problems = 0;

foreach ( $edits as $slug => $list ) {
	// Direct lookup: get_posts( name ) misses these drafts.
	$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'post' AND post_status <> 'trash'", $slug ) );
	$post = $id ? get_post( $id ) : null;
	WP_CLI::log( '' );
	if ( ! $post ) {
		$log( 'NOT FOUND', "post “{$slug}” — all " . count( $list ) . ' edits skipped' );
		$problems += count( $list );
		continue;
	}
	WP_CLI::log( "{$slug} (#{$post->ID}, {$post->post_status})" );

	$fields = [ 'post_content' => $post->post_content, 'post_excerpt' => $post->post_excerpt ];
	foreach ( $list as [ $field, $old, $new ] ) {
		$hay   = $fields[ $field ];
		$where = 'post_excerpt' === $field ? '[excerpt] ' : '';
		// The spellings note was later moved by hand (12/15); never re-add it.
		if ( false !== strpos( $new, 'spellings from RTL' ) && false !== stripos( $hay, 'spellings from' ) ) {
			$log( 'OK', $where . 'spellings note already in the article (moved by hand)' );
			continue;
		}
		if ( false !== strpos( $hay, $new ) ) {
			$log( 'OK', $where . $short( $new ) );
			continue;
		}
		$n = substr_count( $hay, $old );
		if ( 0 === $n ) {
			$log( 'NOT FOUND', $where . $short( $old ) );
			$problems++;
		} elseif ( $n > 1 ) {
			$log( 'AMBIGUOUS', $where . "{$n}× " . $short( $old ) );
			$problems++;
		} else {
			$fields[ $field ] = str_replace( $old, $new, $hay );
			$log( 'DONE', $where . $short( $old ) . '  →  ' . $short( $new ) );
		}
	}

	$update = [ 'ID' => $post->ID ];
	foreach ( $fields as $f => $v ) {
		if ( $v !== $post->$f ) { $update[ $f ] = $v; }
	}
	if ( count( $update ) > 1 ) {
		$r = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $r ) ) { WP_CLI::error( "#{$post->ID}: " . $r->get_error_message() ); }
		// Check the save landed byte-for-byte (catches filters rewriting content).
		clean_post_cache( $post->ID );
		$saved = get_post( $post->ID );
		foreach ( $update as $f => $v ) {
			if ( 'ID' !== $f && $saved->$f !== $v ) {
				WP_CLI::warning( "#{$post->ID} {$f}: saved text differs from intended — check the editor." );
			}
		}
	}
}

WP_CLI::log( '' );
$problems
	? WP_CLI::warning( "{$problems} edit(s) not applied — see NOT FOUND / AMBIGUOUS above." )
	: WP_CLI::success( 'All Issue 1 copyedits in place.' );
