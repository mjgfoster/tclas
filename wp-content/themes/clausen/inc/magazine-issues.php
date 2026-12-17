<?php
/**
 * Magazine issues — The Loon & The Lion
 *
 * An issue is a real record: a term in the `tclas_issue` taxonomy with an
 * issue number and a month (YYYY-MM). Editors pick the issue for an article
 * from a dropdown (ACF field on posts).
 *
 * URLs:
 *   /magazine/                       landing page (page slug "magazine")
 *   /magazine/issue-{n}/             issue table of contents
 *   /magazine/issue-{n}/{post-name}/ article
 *   /magazine/topic/{department}/    department archive (inc/taxonomies.php)
 *
 * The issue term is the source of truth. Each article's `tclas_issue_date`
 * post meta is a mirror of its issue's month, rewritten automatically
 * whenever an article's issue or an issue's month changes, so the many
 * existing meta queries keep working. Nobody edits that meta by hand.
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

const TCLAS_ISSUE_TAX = 'tclas_issue';


// ════════════════════════════════════════════════════════════════════════════
//  Taxonomy + fields
// ════════════════════════════════════════════════════════════════════════════

add_action( 'init', function () {
	register_taxonomy( TCLAS_ISSUE_TAX, [ 'post' ], [
		'labels' => [
			'name'          => __( 'Magazine issues', 'tclas' ),
			'singular_name' => __( 'Issue', 'tclas' ),
			'all_items'     => __( 'All issues', 'tclas' ),
			'edit_item'     => __( 'Edit issue', 'tclas' ),
			'add_new_item'  => __( 'Add issue', 'tclas' ),
			'new_item_name' => __( 'New issue', 'tclas' ),
			'menu_name'     => __( 'Issues', 'tclas' ),
			'not_found'     => __( 'No issues yet.', 'tclas' ),
		],
		'hierarchical'      => false,
		'public'            => false,
		'show_ui'           => true,
		'show_in_menu'      => false, // linked from the Newsletter admin menu
		'show_in_rest'      => false, // chosen via the ACF dropdown, not a sidebar panel
		'show_admin_column' => false, // the Newsletter "Issue" column covers it
		'meta_box_cb'       => false,
		'rewrite'           => false,
	] );
}, 5 );

add_action( 'acf/init', function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) { return; }

	acf_add_local_field_group( [
		'key'      => 'group_tclas_issue_term',
		'title'    => 'Issue details',
		'location' => [ [ [ 'param' => 'taxonomy', 'operator' => '==', 'value' => TCLAS_ISSUE_TAX ] ] ],
		'fields'   => [
			[
				'key'          => 'field_tclas_issue_number',
				'label'        => 'Issue number',
				'name'         => 'tclas_issue_number',
				'type'         => 'number',
				'required'     => 1,
				'min'          => 1,
				'step'         => 1,
				'instructions' => 'Used in the web address (/magazine/issue-1/). The name and slug above are filled in automatically when you save.',
			],
			[
				'key'          => 'field_tclas_issue_month',
				'label'        => 'Month',
				'name'         => 'tclas_issue_month',
				'type'         => 'text',
				'required'     => 1,
				'placeholder'  => 'YYYY-MM',
				'instructions' => 'The month this issue is dated, e.g. 2026-12.',
			],
		],
	] );
} );

add_filter( 'acf/validate_value/key=field_tclas_issue_month', function ( $valid, $value ) {
	if ( true !== $valid ) { return $valid; }
	if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', (string) $value ) ) {
		return __( 'Use the format YYYY-MM, e.g. 2026-12.', 'tclas' );
	}
	return $valid;
}, 10, 2 );

add_filter( 'acf/validate_value/key=field_tclas_issue_number', function ( $valid, $value ) {
	if ( true !== $valid || '' === (string) $value ) { return $valid; }
	$existing = tclas_issue_by_number( (int) $value );
	$editing  = isset( $_POST['tag_ID'] ) ? (int) $_POST['tag_ID'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $existing && $existing->term_id !== $editing ) {
		/* translators: %d: issue number */
		return sprintf( __( 'Issue %d already exists.', 'tclas' ), (int) $value );
	}
	return $valid;
}, 10, 2 );


// ════════════════════════════════════════════════════════════════════════════
//  Lookups + display helpers
// ════════════════════════════════════════════════════════════════════════════

function tclas_issue_number( $term ): int {
	return $term ? (int) get_term_meta( $term->term_id, 'tclas_issue_number', true ) : 0;
}

function tclas_issue_month( $term ): string {
	return $term ? (string) get_term_meta( $term->term_id, 'tclas_issue_month', true ) : '';
}

function tclas_issue_by_number( int $number ): ?WP_Term {
	if ( $number < 1 ) { return null; }
	$terms = get_terms( [
		'taxonomy'   => TCLAS_ISSUE_TAX,
		'hide_empty' => false,
		'number'     => 1,
		'meta_query' => [ [ 'key' => 'tclas_issue_number', 'value' => $number, 'type' => 'NUMERIC' ] ],
	] );
	return ( ! is_wp_error( $terms ) && $terms ) ? $terms[0] : null;
}

function tclas_issue_by_month( string $month ): ?WP_Term {
	static $cache = [];
	if ( '' === $month ) { return null; }
	if ( ! array_key_exists( $month, $cache ) ) {
		$terms = get_terms( [
			'taxonomy'   => TCLAS_ISSUE_TAX,
			'hide_empty' => false,
			'number'     => 1,
			'meta_query' => [ [ 'key' => 'tclas_issue_month', 'value' => $month ] ],
		] );
		$cache[ $month ] = ( ! is_wp_error( $terms ) && $terms ) ? $terms[0] : null;
	}
	return $cache[ $month ];
}

function tclas_issue_for_post( $post ): ?WP_Term {
	$post = get_post( $post );
	if ( ! $post ) { return null; }
	$terms = get_the_terms( $post, TCLAS_ISSUE_TAX );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
}

/** "December 2026" for a YYYY-MM string. */
function tclas_issue_month_label( string $month ): string {
	$ts = $month ? strtotime( $month . '-01' ) : false;
	return $ts ? date_i18n( 'F Y', $ts ) : $month;
}

/** "Issue 1 | December 2026", from a month string or issue term. */
function tclas_issue_label( $month_or_term ): string {
	$term  = $month_or_term instanceof WP_Term ? $month_or_term : tclas_issue_by_month( (string) $month_or_term );
	$month = $term ? tclas_issue_month( $term ) : (string) $month_or_term;
	$num   = tclas_issue_number( $term );
	$when  = tclas_issue_month_label( $month );
	/* translators: 1: issue number, 2: month and year */
	return $num ? sprintf( __( 'Issue %1$d | %2$s', 'tclas' ), $num, $when ) : $when;
}

/** /magazine/issue-{n}/ from a month string or issue term; landing page if unknown. */
function tclas_issue_url( $month_or_term ): string {
	$term = $month_or_term instanceof WP_Term ? $month_or_term : tclas_issue_by_month( (string) $month_or_term );
	$num  = tclas_issue_number( $term );
	return $num ? tclas_issue_preview_link( home_url( '/magazine/issue-' . $num . '/' ), $num ) : tclas_magazine_url();
}

function tclas_magazine_url(): string {
	return home_url( '/magazine/' );
}

/**
 * Plain-text summary of an article for cards and tables of contents: its
 * excerpt if it has one, else its opening words. Shortcode tags are dropped
 * but the words inside them kept ([ltz]Moien[/ltz] → Moien), so building
 * blocks like [tclas_mag_event] never show up as code.
 */
function tclas_article_summary( WP_Post $p, int $words = 30 ): string {
	if ( has_excerpt( $p->ID ) ) {
		return wp_trim_words( get_the_excerpt( $p ), $words, '&hellip;' );
	}
	$text = preg_replace( '/<!--.*?-->/s', '', $p->post_content ); // block markers
	$text = preg_replace( '#<h[1-6][^>]*>.*?</h[1-6]>#is', ' ', $text ); // headings aren't summary
	$text = preg_replace_callback( '/' . get_shortcode_regex() . '/s', static fn( $m ) => '[' === $m[1] ? substr( $m[0], 1, -1 ) : $m[5], $text );
	return wp_trim_words( $text, $words, '&hellip;' );
}

/** Breadcrumb step for the magazine landing page ("The Loon & The Lion"). */
function tclas_magazine_crumb(): array {
	$page = get_page_by_path( 'magazine' );
	$name = $page ? get_the_title( $page ) : 'The Loon & The Lion';
	return [ 'name' => html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ), 'url' => tclas_magazine_url() ];
}


// ════════════════════════════════════════════════════════════════════════════
//  Keep names, slugs and article meta in step with the issue record
// ════════════════════════════════════════════════════════════════════════════

/** Mirror the article's issue month into tclas_issue_date (or clear it). */
function tclas_issue_sync_post( int $post_id ): void {
	$term  = tclas_issue_for_post( $post_id );
	$month = tclas_issue_month( $term );
	if ( $month ) {
		update_post_meta( $post_id, 'tclas_issue_date', $month );
	} else {
		delete_post_meta( $post_id, 'tclas_issue_date' );
	}
}

/** Name "Issue 1 · December 2026", slug "issue-1"; then re-sync its articles. */
function tclas_issue_sync_term( int $term_id ): void {
	static $busy = false;
	if ( $busy ) { return; }
	$term = get_term( $term_id, TCLAS_ISSUE_TAX );
	if ( ! $term || is_wp_error( $term ) ) { return; }

	$num   = tclas_issue_number( $term );
	$month = tclas_issue_month( $term );
	if ( $num && $month ) {
		$name = sprintf( 'Issue %d · %s', $num, tclas_issue_month_label( $month ) );
		$slug = 'issue-' . $num;
		if ( $term->name !== $name || $term->slug !== $slug ) {
			$busy = true;
			wp_update_term( $term_id, TCLAS_ISSUE_TAX, [ 'name' => $name, 'slug' => $slug ] );
			$busy = false;
		}
	}

	$post_ids = get_objects_in_term( $term_id, TCLAS_ISSUE_TAX );
	if ( ! is_wp_error( $post_ids ) ) {
		foreach ( $post_ids as $pid ) { tclas_issue_sync_post( (int) $pid ); }
	}
}

// Article's issue changed (ACF dropdown, wp_set_object_terms, import script…).
add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy ) {
	if ( TCLAS_ISSUE_TAX === $taxonomy ) {
		tclas_issue_sync_post( (int) $object_id );
	}
}, 10, 4 );

// Issue record saved in the admin (ACF saves term meta on acf/save_post).
add_action( 'acf/save_post', function ( $post_id ) {
	if ( is_string( $post_id ) && 0 === strpos( $post_id, 'term_' ) ) {
		$term_id = (int) substr( $post_id, 5 );
		$term    = get_term( $term_id );
		if ( $term && ! is_wp_error( $term ) && TCLAS_ISSUE_TAX === $term->taxonomy ) {
			tclas_issue_sync_term( $term_id );
		}
	}
}, 20 );

// Issue deleted: its former articles lose the mirrored month.
add_action( 'pre_delete_term', function ( $term_id, $taxonomy ) {
	if ( TCLAS_ISSUE_TAX !== $taxonomy ) { return; }
	$post_ids = get_objects_in_term( $term_id, TCLAS_ISSUE_TAX );
	if ( is_wp_error( $post_ids ) ) { return; }
	add_action( 'delete_' . TCLAS_ISSUE_TAX, function () use ( $post_ids ) {
		foreach ( $post_ids as $pid ) { tclas_issue_sync_post( (int) $pid ); }
	} );
}, 10, 2 );


// ════════════════════════════════════════════════════════════════════════════
//  One-time upgrade: month-only articles → issue records
// ════════════════════════════════════════════════════════════════════════════

/**
 * Creates an issue for each month already used by articles (oldest = Issue 1,
 * numbered after any issues that already exist), assigns the articles, and
 * flushes rewrite rules for the new /magazine/ URLs. Runs once per site.
 */
add_action( 'init', function () {
	if ( '1' === get_option( 'tclas_magazine_issues_v' ) ) { return; }

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$months = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm
		 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = %s AND pm.meta_value REGEXP '^[0-9]{4}-[0-9]{2}$' AND p.post_type = 'post'
		 ORDER BY pm.meta_value ASC",
		'tclas_issue_date'
	) );

	$next = 1;
	foreach ( get_terms( [ 'taxonomy' => TCLAS_ISSUE_TAX, 'hide_empty' => false ] ) as $t ) {
		$next = max( $next, tclas_issue_number( $t ) + 1 );
	}

	foreach ( $months as $month ) {
		$term = tclas_issue_by_month( $month );
		if ( ! $term ) {
			$res = wp_insert_term( sprintf( 'Issue %d · %s', $next, tclas_issue_month_label( $month ) ), TCLAS_ISSUE_TAX, [ 'slug' => 'issue-' . $next ] );
			if ( is_wp_error( $res ) ) { continue; }
			update_term_meta( $res['term_id'], 'tclas_issue_number', $next );
			update_term_meta( $res['term_id'], 'tclas_issue_month', $month );
			$term_id = (int) $res['term_id'];
			$next++;
		} else {
			$term_id = $term->term_id;
		}

		$post_ids = get_posts( [
			'post_type'      => 'post',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => 'tclas_issue_date',
			'meta_value'     => $month,
		] );
		foreach ( $post_ids as $pid ) {
			if ( ! tclas_issue_for_post( $pid ) ) {
				wp_set_object_terms( $pid, $term_id, TCLAS_ISSUE_TAX );
			}
		}
	}

	update_option( 'tclas_magazine_issues_v', '1' );
	flush_rewrite_rules();
}, 30 );


// ════════════════════════════════════════════════════════════════════════════
//  Routing
// ════════════════════════════════════════════════════════════════════════════

add_action( 'init', function () {
	add_rewrite_rule( '^magazine/issue-([0-9]+)/?$', 'index.php?tclas_magazine_issue=$matches[1]', 'top' );
	add_rewrite_rule( '^magazine/issue-([0-9]+)/([^/]+)/?$', 'index.php?name=$matches[2]&tclas_magazine_issue=$matches[1]', 'top' );
} );

add_filter( 'query_vars', function ( array $vars ): array {
	$vars[] = 'tclas_magazine_issue';
	return $vars;
} );

// Articles in an issue live at /magazine/issue-{n}/{post-name}/.
add_filter( 'post_link', function ( string $url, WP_Post $post ): string {
	if ( 'post' !== $post->post_type || ! $post->post_name || 'auto-draft' === $post->post_status ) { return $url; }
	$num = tclas_issue_number( tclas_issue_for_post( $post ) );
	if ( ! $num ) { return $url; }
	// The welcome letter has no page of its own: it is printed on the issue page.
	$path = tclas_is_issue_note( $post ) ? '' : $post->post_name . '/';
	return tclas_issue_preview_link( home_url( '/magazine/issue-' . $num . '/' . $path ), $num );
}, 10, 2 );

/**
 * Is this post an issue's welcome letter (department Wëllkomm)? It lives on
 * the issue page, so its permalink is the issue address, the canonical
 * redirect below sends its old article address there, and it is left out of
 * article lists (previous/next, search).
 */
function tclas_is_issue_note( $post ): bool {
	$post = get_post( $post );
	return $post && 'post' === $post->post_type && has_term( 'wellkomm', 'tclas_department', $post );
}

// Keep welcome letters out of site search; their text is on the issue page.
add_action( 'pre_get_posts', function ( WP_Query $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() ) { return; }
	$tax   = (array) $q->get( 'tax_query' );
	$tax[] = [ 'taxonomy' => 'tclas_department', 'field' => 'slug', 'terms' => [ 'wellkomm' ], 'operator' => 'NOT IN' ];
	$q->set( 'tax_query', $tax );
} );

// /magazine/issue-{n}/ renders the issue table of contents.
add_action( 'template_redirect', function () {
	$num = (int) get_query_var( 'tclas_magazine_issue' );
	if ( ! $num || get_query_var( 'name' ) ) { return; } // articles go through single.php

	$term  = tclas_issue_by_number( $num );
	$month = tclas_issue_month( $term );
	if ( ! $month ) { // unknown issue number
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}

	$GLOBALS['tclas_current_issue'] = $term;
	$template = get_theme_file_path( 'page-templates/page-newsletter-issue.php' );
	if ( file_exists( $template ) ) {
		include $template;
		exit;
	}
} );

// One address per article: an issue article reached at its bare /{post-name}/
// or under the wrong issue number goes to /magazine/issue-{n}/{post-name}/.
add_action( 'template_redirect', function () {
	if ( ! is_singular( 'post' ) || is_preview() ) { return; }
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post || ! tclas_issue_for_post( $post ) ) { return; }

	$canonical = get_permalink( $post );
	$requested = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( untrailingslashit( (string) $requested ) !== untrailingslashit( (string) wp_parse_url( $canonical, PHP_URL_PATH ) ) ) {
		$query = isset( $_SERVER['QUERY_STRING'] ) && '' !== $_SERVER['QUERY_STRING'] ? '?' . wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_safe_redirect( $canonical . $query, 301 );
		exit;
	}
}, 5 );

/** Month of the issue being viewed at /magazine/issue-{n}/, or ''. */
function tclas_current_issue_month(): string {
	return isset( $GLOBALS['tclas_current_issue'] ) ? tclas_issue_month( $GLOBALS['tclas_current_issue'] ) : '';
}


// ════════════════════════════════════════════════════════════════════════════
//  Preview of an unpublished issue (for the board, before it goes out)
// ════════════════════════════════════════════════════════════════════════════
//
// Build the issue's articles as drafts. Logged-in editors see the whole issue
// at its real address; anyone else needs the issue's secret link,
// /magazine/issue-{n}/?preview={key} (shown on Magazine → Issues). The key
// rides along on every link inside the issue, the pages are kept out of
// search engines and page caches, and a banner says it isn't published yet.
// Publishing the articles makes the issue public; the link then just works.

const TCLAS_ISSUE_PREVIEW_STATUSES = [ 'publish', 'draft', 'pending', 'future' ];

/** The issue's preview key, created on first ask when $create is true. */
function tclas_issue_preview_key( $term, bool $create = false ): string {
	if ( ! $term instanceof WP_Term ) { return ''; }
	$key = (string) get_term_meta( $term->term_id, 'tclas_issue_preview_key', true );
	if ( '' === $key && $create ) {
		$key = wp_generate_password( 24, false );
		update_term_meta( $term->term_id, 'tclas_issue_preview_key', $key );
	}
	return $key;
}

/** The shareable preview link for an issue. */
function tclas_issue_preview_url( $term ): string {
	$num = tclas_issue_number( $term );
	return $num ? add_query_arg( 'preview', tclas_issue_preview_key( $term, true ), home_url( '/magazine/issue-' . $num . '/' ) ) : '';
}

/** The issue being requested (/magazine/issue-{n}/…), or null. */
function tclas_requested_issue(): ?WP_Term {
	$num = (int) get_query_var( 'tclas_magazine_issue' );
	return $num ? tclas_issue_by_number( $num ) : null;
}

/** Did this request bring the requested issue's preview key? */
function tclas_issue_preview_by_key(): bool {
	static $ok = null;
	if ( null !== $ok ) { return $ok; }
	if ( ! did_action( 'parse_request' ) ) { return false; } // too early to know; don't cache
	$given = isset( $_GET['preview'] ) ? sanitize_text_field( wp_unslash( $_GET['preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$key   = tclas_issue_preview_key( tclas_requested_issue() );
	return $ok = ( '' !== $given && '' !== $key && hash_equals( $key, $given ) );
}

/** May this request see the requested issue's unpublished articles? */
function tclas_issue_preview_allowed(): bool {
	return tclas_requested_issue() && ( current_user_can( 'edit_posts' ) || tclas_issue_preview_by_key() );
}

/** Post statuses to show for the requested issue. */
function tclas_issue_post_statuses(): array {
	return tclas_issue_preview_allowed() ? TCLAS_ISSUE_PREVIEW_STATUSES : [ 'publish' ];
}

/** Does the issue have articles that aren't published yet? */
function tclas_issue_has_unpublished( $term ): bool {
	if ( ! $term instanceof WP_Term ) { return false; }
	return (bool) get_posts( [
		'post_type' => 'post', 'post_status' => [ 'draft', 'pending', 'future' ], 'posts_per_page' => 1,
		'fields' => 'ids', 'no_found_rows' => true,
		'tax_query' => [ [ 'taxonomy' => TCLAS_ISSUE_TAX, 'terms' => $term->term_id ] ],
	] );
}

/** Keep the preview key on links within the issue being previewed. */
function tclas_issue_preview_link( string $url, int $num ): string {
	if ( is_admin() || ! tclas_issue_preview_by_key() ) { return $url; }
	$term = tclas_requested_issue();
	if ( ! $term || tclas_issue_number( $term ) !== $num ) { return $url; }
	return add_query_arg( 'preview', tclas_issue_preview_key( $term ), $url );
}

// Links typed into article text ("See the photos") need the key too.
add_filter( 'the_content', function ( string $html ): string {
	if ( ! tclas_issue_preview_by_key() ) { return $html; }
	$term = tclas_requested_issue();
	$num  = tclas_issue_number( $term );
	if ( ! $num ) { return $html; }
	$base = preg_quote( home_url( '/magazine/issue-' . $num . '/' ), '#' );
	return preg_replace_callback(
		'#href=(["\'])(' . $base . '[^"\'\#?]*)(?:\?[^"\'\#]*)?(\#[^"\']*)?\1#',
		fn( $m ) => 'href=' . $m[1] . esc_url( tclas_issue_preview_link( $m[2], $num ) ) . ( $m[3] ?? '' ) . $m[1],
		$html
	);
}, 30 );

// Article pages: let previewers load the issue's unpublished articles.
add_action( 'pre_get_posts', function ( WP_Query $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->get( 'tclas_magazine_issue' ) || ! $q->get( 'name' ) ) { return; }
	if ( tclas_issue_preview_allowed() ) {
		$q->set( 'post_status', TCLAS_ISSUE_PREVIEW_STATUSES );
	}
} );

// WordPress would bounce an unpublished article to ?p=…; ours has its address.
add_filter( 'redirect_canonical', function ( $redirect ) {
	return get_query_var( 'tclas_magazine_issue' ) && tclas_issue_preview_allowed() ? false : $redirect;
} );

/** Is this page showing an issue that isn't fully published? */
function tclas_issue_previewing(): bool {
	static $on = null;
	if ( null === $on ) {
		$on = tclas_issue_preview_allowed() && tclas_issue_has_unpublished( tclas_requested_issue() );
	}
	return $on;
}

// Preview pages: no search engines, no page caches.
add_action( 'template_redirect', function () {
	if ( ! tclas_issue_previewing() ) { return; }
	if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
}, 1 );
add_filter( 'wp_robots', function ( array $robots ): array {
	if ( tclas_issue_previewing() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
} );

// The banner.
add_action( 'wp_body_open', function () {
	if ( ! tclas_issue_previewing() ) { return; }
	echo '<div class="tclas-issue-preview-bar" role="note"><strong>' . esc_html__( 'Preview', 'tclas' ) . '</strong> ' . esc_html__( 'This issue isn’t published yet. Please don’t share this link.', 'tclas' ) . '</div>';
} );


// Recipe cards in a previewed issue. WP Recipe Maker keeps a recipe's status in
// step with its article, so a draft article has a draft recipe, which WPRM hides
// from anyone who can't read it. With the issue's preview key, let visitors read
// draft recipes whose article is in the issue being previewed. Publishing the
// article publishes the recipe, and this stops mattering.
add_filter( 'map_meta_cap', function ( array $caps, string $cap, int $user_id, array $args ): array {
	if ( 'read_post' !== $cap || empty( $args[0] ) || ! tclas_issue_preview_by_key() ) { return $caps; }
	$recipe = get_post( $args[0] );
	if ( ! $recipe || 'wprm_recipe' !== $recipe->post_type
		|| ! in_array( $recipe->post_status, [ 'draft', 'pending', 'future' ], true ) ) { return $caps; }
	$parent = (int) get_post_meta( $recipe->ID, 'wprm_parent_post_id', true );
	$term   = tclas_requested_issue();
	return ( $parent && $term && has_term( $term->term_id, TCLAS_ISSUE_TAX, $parent ) ) ? [ 'exist' ] : $caps;
}, 10, 4 );


// ════════════════════════════════════════════════════════════════════════════
//  Link previews for /magazine/issue-{n}/
// ════════════════════════════════════════════════════════════════════════════

/**
 * The issue page is a custom route, so The SEO Framework mistakes it for the
 * home page: canonical + og:url pointed at twincities.lu/ and the preview was
 * the site name and logo. Describe the issue instead.
 *
 * Optional term meta per issue:
 *   tclas_issue_social_image        attachment ID (landscape works best;
 *                                   falls back to the welcome letter's cover)
 *   tclas_issue_social_description  one sentence for the preview
 */
add_filter( 'the_seo_framework_meta_render_data', function ( $tags ) {
	$term = $GLOBALS['tclas_current_issue'] ?? null;
	if ( ! $term instanceof WP_Term || ! is_array( $tags ) ) { return $tags; }

	$num   = tclas_issue_number( $term );
	$url   = home_url( '/magazine/issue-' . $num . '/' );
	$title = 'The Loon & The Lion: ' . tclas_issue_label( $term );
	$desc  = trim( (string) get_term_meta( $term->term_id, 'tclas_issue_social_description', true ) );
	if ( '' === $desc ) { $desc = 'The magazine of the Twin Cities Luxembourg American Society.'; }

	$image_id = (int) get_term_meta( $term->term_id, 'tclas_issue_social_image', true );
	if ( ! $image_id ) {
		$welcome = get_posts( [
			'post_type'   => 'post',
			'numberposts' => 1,
			'fields'      => 'ids',
			'tax_query'   => [
				[ 'taxonomy' => 'tclas_issue', 'field' => 'term_id', 'terms' => $term->term_id ],
				[ 'taxonomy' => 'tclas_department', 'field' => 'slug', 'terms' => 'wellkomm' ],
			],
		] );
		$image_id = $welcome ? (int) get_post_thumbnail_id( $welcome[0] ) : 0;
	}
	$image = $image_id ? wp_get_attachment_image_src( $image_id, 'large' ) : false;

	$set = function ( string $key, string $attr, string $name, string $value ) use ( &$tags ) {
		$tags[ $key ] = [ 'attributes' => [ $attr => $name, 'content' => $value ] ];
	};

	if ( isset( $tags['canonical'] ) ) {
		$tags['canonical']['attributes']['href'] = $url;
	}
	$set( 'og:url', 'property', 'og:url', $url );
	$set( 'og:title', 'property', 'og:title', $title );
	$set( 'twitter:title', 'name', 'twitter:title', $title );
	$set( 'description', 'name', 'description', $desc );
	$set( 'og:description', 'property', 'og:description', $desc );
	$set( 'twitter:description', 'name', 'twitter:description', $desc );

	if ( $image ) {
		foreach ( array_keys( $tags ) as $k ) {
			if ( 0 === strpos( (string) $k, 'og:image' ) || 'twitter:image' === $k || 0 === strpos( (string) $k, 'twitter:image:' ) ) { unset( $tags[ $k ] ); }
		}
		$set( 'og:image:0', 'property', 'og:image', $image[0] );
		$set( 'og:image:width:0', 'property', 'og:image:width', (string) $image[1] );
		$set( 'og:image:height:0', 'property', 'og:image:height', (string) $image[2] );
		$alt = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
		if ( '' !== $alt ) { $set( 'og:image:alt:0', 'property', 'og:image:alt', $alt ); }
		$set( 'twitter:image', 'name', 'twitter:image', $image[0] );
	}
	return $tags;
} );
