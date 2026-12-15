<?php
/**
 * Clausen v1.2 — functions.php
 * Ciel Bleu · Twin Cities Luxembourg American Society
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// ── Constants ──────────────────────────────────────────────────────────────
define( 'TCLAS_VERSION', '1.2.0' );
define( 'TCLAS_DIR',     get_template_directory() );
define( 'TCLAS_URI',     get_template_directory_uri() );
define( 'TCLAS_ASSETS',  TCLAS_URI . '/assets' );

// ── Load modules ──────────────────────────────────────────────────────────
$tclas_modules = [
	'inc/setup.php',
	'inc/enqueue.php',
	'inc/nav-walkers.php',
	'inc/template-functions.php',
	'inc/post-types.php',
	'inc/taxonomies.php',
	'inc/accessibility.php',
	'inc/acf-fields.php',
	'inc/pmpro-integration.php',
	'inc/pmpro-checkout.php',
	'inc/household-accounts.php', // Household sub-accounts: invites, cascade, "Manage Household" panel
	'inc/member-gifts.php',       // Annual member gift: mailing list, per-year send log, labels
	'inc/gift-memberships.php',   // Gift memberships: /gift/, Stripe, codes, delivery, reminders, admin
	'inc/gift-card.php',          // Gift membership card PDF (TCPDF + FPDI, lib/)
	'inc/gift-emails.php',        // Gift membership emails

	'inc/brevo-integration.php',
	'inc/brevo-health.php',       // Keepalive + health check: Brevo keys lapse after 90 days idle
	'inc/email-signup.php',       // /email-list/ signup form + native double opt-in
	'inc/brevo-member-sync.php',  // PMPro membership state -> Brevo attributes (MEMBER, HOUSEHOLD_MEMBER)
	'inc/givewp-integration.php',
	'inc/events-integration.php',
	'inc/photo-captions.php',     // Gallery photos: full caption + credit fields, full-screen caption panel
	'inc/image-focal-point.php',  // "Keep in view when cropped" field → object-position
	'inc/event-waitlist.php',     // RSVP wait list: join when full, auto-email when a seat opens
	'inc/member-hub.php',
	'inc/national-day.php',
	'inc/referral.php',
	// ── "How Are We Connected" feature ──────────────────────────────────
	'inc/connection-data.php',    // canonical commune + surname data
	'inc/connections.php',        // normalisation engine, matching, AJAX, cron
	'inc/surname-explorer.php',   // [tclas_surname_finder] public "Is your name Luxembourgish?" explorer
	// ── Ancestral Commune Map ────────────────────────────────────────────
	'inc/commune-data.php',       // 534 villages from official LU place-name index
	'inc/ancestor-map.php',       // [tclas_ancestor_map] shortcode + Leaflet assets
	'inc/places-map.php',         // [tclas_places_map] Luxembourgers in North America places map
	'inc/orgs-events.php',        // [tclas_orgs_map] external Lux orgs + upcoming-events sidebar
	// ── Content filters ──────────────────────────────────────────────────
	'inc/ltz-tagger.php',         // auto-wrap Luxembourgish terms in <span lang="lb">
	// ── Commune profile API integrations ─────────────────────────────────
	'inc/lod-audio.php',          // LOD.lu pronunciation audio + Forvo fallback
	// ── Homepage culture corner ───────────────────────────────────────────
	'inc/rotator-data.php',       // word-of-the-week + annual traditions datasets
	'inc/homepage-rotators.php',  // Wuert vun der Woch + Elo zu Lëtzebuerg widgets
	// ── Member profiles & directory ───────────────────────────────────────
	'inc/member-profiles.php',    // profile helpers, rewrite, photo upload, founding badge
	'inc/member-badges.php',      // member badge registry: founding, board, bierger/citizen
	// ── Permanent redirects ───────────────────────────────────────────────
	'inc/redirects.php',          // 301s: /quiz/, /directory/, /profile/, /member-hub/ancestral-map/
	// ── Newsletter admin + routing ────────────────────────────────────────
	'inc/newsletter-admin.php',   // Issues dashboard, Posts list column/filter, ACF helpers
	'inc/magazine-issues.php',    // Issue records + /magazine/issue-{n}/ routing
	'inc/magazine-events.php',    // [tclas_mag_event] event rows in magazine articles
	'inc/magazine-cta.php',       // closing box: write for us / join / share
	'inc/callout-styles.php',     // Group block styles: side note / section break / dashed card
	'inc/newsletter-submissions.php', // Member story submission queue + admin meta boxes
	// ── Member messaging ─────────────────────────────────────────────────
	'inc/messaging.php',              // Member-to-member messaging: DB table, CRUD, AJAX, email
	'inc/digest.php',                 // Weekly digest email: cron, content builder, HTML template
	// ── Plugin template overrides ─────────────────────────────────────────
	'inc/wprm-template.php',     // Clean recipe markup, dequeue plugin CSS
];

foreach ( $tclas_modules as $module ) {
	$path = TCLAS_DIR . '/' . $module;
	if ( file_exists( $path ) ) {
		require_once $path;
	}
}
