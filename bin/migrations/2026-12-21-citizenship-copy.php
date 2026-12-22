<?php
/**
 * Migration 2026-12-21 — citizenship page copy fixes (handoff of 2026-12-21, Part 3).
 *
 *   bin/migrate.sh bin/migrations/2026-12-21-citizenship-copy.php          (local)
 *   bin/migrate.sh --prod bin/migrations/2026-12-21-citizenship-copy.php   (prod)
 *
 * The intro, "next steps" and resources on /citizenship/ are ACF fields on the
 * page, so they live in the database, not the template. Prod's database is the
 * master copy, so these edits ship by running this migration there, not by
 * deploying the theme.
 *
 * Idempotent: checks for each old string before replacing it and skips
 * anything already done.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$apply = true;
$page  = get_page_by_path( 'citizenship' );
if ( ! $page ) { WP_CLI::error( 'No page at /citizenship/.' ); }
$id = $page->ID;

$say = function ( $msg ) use ( $apply ) { WP_CLI::log( ( $apply ? '' : '[dry run] ' ) . $msg ); };

// Replace text inside a raw meta value, only if the old text is there.
$swap = function ( $meta_key, $old, $new ) use ( $id, $apply, $say ) {
	$raw = (string) get_post_meta( $id, $meta_key, true );
	if ( false === strpos( $raw, $old ) ) {
		$say( "skip $meta_key: old text not found (already done?)" );
		return;
	}
	$say( "update $meta_key" );
	if ( $apply ) {
		update_post_meta( $id, $meta_key, str_replace( $old, $new, $raw ) );
	}
};

// Find a repeater row by its title, so row order on prod doesn't matter.
$row_with = function ( $repeater, $sub, $needle ) use ( $id ) {
	$n = (int) get_post_meta( $id, $repeater, true );
	for ( $i = 0; $i < $n; $i++ ) {
		if ( false !== strpos( (string) get_post_meta( $id, "{$repeater}_{$i}_{$sub}", true ), $needle ) ) {
			return $i;
		}
	}
	return null;
};

// ── Intro: new first paragraph; drop the "Our quiz walks through" paragraph,
//    which repeats the template's "The quiz walks through" paragraph.
$lede = (string) get_post_meta( $id, 'cit_lede', true );
if ( false !== strpos( $lede, 'June 8, 2017' ) || false !== strpos( $lede, 'Our quiz walks through' ) ) {
	$say( 'update cit_lede' );
	if ( $apply ) {
		update_post_meta( $id, 'cit_lede', "<p>Under Luxembourg's nationality law of March 8, 2017, many descendants of Luxembourgers can have their citizenship recognized or apply for it.</p>\n" );
	}
} else {
	$say( 'skip cit_lede: already done' );
}

// ── Next steps
$i = $row_with( 'cit_next_steps', 'step_title', 'Gather your documentation' );
if ( null !== $i ) {
	$swap( "cit_next_steps_{$i}_step_body", 'State and county vital records office handle', 'State and county vital records offices handle' );
}

$i = $row_with( 'cit_next_steps', 'step_title', 'Contact the Luxembourg government' );
if ( null !== $i ) {
	$key = "cit_next_steps_{$i}_step_body";
	if ( false === strpos( (string) get_post_meta( $id, $key, true ), 'mailto:bc-indigenat@vdl.lu' ) ) {
		$say( "update $key" );
		if ( $apply ) {
			update_post_meta( $id, $key,
				"<p><strong>Article 7:</strong> Mail your application to the Ministry of Justice's Nationality Office, 13, rue Erasme, L-1468 Luxembourg. Questions: <a href=\"mailto:nationalite@mj.public.lu\">nationalite@mj.public.lu</a>.</p>\n" .
				"<p><strong>Article 23:</strong> Email scans of your documents to the Bierger-Center in Luxembourg City at <a href=\"mailto:bc-indigenat@vdl.lu\">bc-indigenat@vdl.lu</a>. They confirm appointments only after they've validated your application, so don't book nonrefundable travel until you hear back.</p>\n"
			);
		}
	} else {
		$say( "skip $key: already done" );
	}
}

$i = $row_with( 'cit_next_steps', 'step_title', 'Submit your application' );
if ( null !== $i ) {
	$key = "cit_next_steps_{$i}_step_body";
	if ( false !== strpos( (string) get_post_meta( $id, $key, true ), 'SCAS' ) ) {
		$say( "update $key" );
		if ( $apply ) {
			update_post_meta( $id, $key, "<p>The Ministry of Justice processes both kinds of applications. Article 7 is handled by mail. For Article 23, bring your original documents to your appointment; citizenship takes effect four months after the ministry receives your application.</p>\n" );
		}
	} else {
		$say( "skip $key: already done" );
	}
}

// ── Resources: new description on the law link, two Guichet.lu links on top.
$i = $row_with( 'cit_resources', 'res_name', 'Law on Luxembourgish nationality' );
if ( null !== $i ) {
	$swap( "cit_resources_{$i}_res_desc",
		'Full text of the nationality law with 2021 amendments — the legal basis for citizenship by ancestry.',
		'Text of the 2017 nationality law, the legal basis for citizenship by ancestry (in French).' );
}

$cert_url = 'https://guichet.public.lu/en/citoyens/justice/certificats-copies-actes-casier-judicaire/certificats-copies-actes/certificat-nationalite.html';
$opt_url  = 'https://guichet.public.lu/en/citoyens/citoyennete/nationalite-luxembourgeoise/acquisition-recouvrement/option.html';

if ( null === $row_with( 'cit_resources', 'res_url', $cert_url ) ) {
	$say( 'prepend two Guichet.lu resources' );
	if ( $apply ) {
		$rows = [
			[ 'res_icon' => 'patch-check',    'res_name' => 'Guichet.lu: Certificate of nationality', 'res_desc' => 'Article 7', 'res_url' => $cert_url ],
			[ 'res_icon' => 'signpost-split', 'res_name' => 'Guichet.lu: Nationality by option',      'res_desc' => 'Article 23', 'res_url' => $opt_url ],
		];
		$n = (int) get_post_meta( $id, 'cit_resources', true );
		for ( $j = 0; $j < $n; $j++ ) {
			$row = [];
			foreach ( [ 'res_icon', 'res_name', 'res_desc', 'res_url' ] as $sub ) {
				$row[ $sub ] = get_post_meta( $id, "cit_resources_{$j}_{$sub}", true );
			}
			$rows[] = $row;
		}
		update_field( 'cit_resources', $rows, $id );
	}
} else {
	$say( 'skip resources: Guichet.lu links already there' );
}

WP_CLI::success( 'Done.' );
