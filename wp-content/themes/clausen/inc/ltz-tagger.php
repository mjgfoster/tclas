<?php
/**
 * Luxembourgish Linguistic Tagger
 *
 * Automatically wraps known Luxembourgish terms in <span lang="lb"> for
 * screen-reader accuracy and correct language detection.
 *
 * Applied to front-end rendered post content and excerpts only.
 * Terms are matched whole-word, case-sensitively to avoid false positives.
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Built-in fallback list — used when the ACF vocabulary repeater is empty.
 * Ordered longest-first so multi-word phrases take priority over single words.
 *
 * @return string[]
 */
function tclas_ltz_terms_fallback(): array {
	return [
		// Phrases first (longest match wins)
		'Gudde Moien',
		'Gudden Owend',
		'Gudde Nuecht',
		'Wéi geet et',
		'merci vill Mol',
		'Prost Mahlzeit',
		// Single words
		'Moien',
		'Äddi',
		'Lëtzebuergesch',
		'Lëtzebuerg',
		'Lëtzebuerger',
		'Bësch',
		'Joer',
		'Gemengen',
		'Gemeng',
		'Duerf',
		'Stad',
		'Clausen',
		'Schlass',
	];
}

/**
 * Return the active Luxembourgish term list.
 *
 * Checks a 12-hour transient first, then reads from the ACF "ltz_terms"
 * repeater on Theme Options. Falls back to the hardcoded list when ACF
 * returns nothing (e.g. field is empty or ACF is inactive).
 *
 * @return string[]
 */
function tclas_ltz_terms(): array {
	$cached = get_transient( 'tclas_ltz_terms' );
	if ( is_array( $cached ) && ! empty( $cached ) ) {
		return $cached;
	}

	$terms = [];

	if ( function_exists( 'get_field' ) ) {
		$rows = get_field( 'ltz_terms', 'option' );
		if ( is_array( $rows ) && ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				$t = isset( $row['ltz_term'] ) ? trim( $row['ltz_term'] ) : '';
				if ( $t !== '' ) {
					$terms[] = $t;
				}
			}
		}
	}

	if ( empty( $terms ) ) {
		$terms = tclas_ltz_terms_fallback();
	} else {
		// Sort longest-first so multi-word phrases match before single words.
		usort( $terms, fn( $a, $b ) => strlen( $b ) - strlen( $a ) );
	}

	set_transient( 'tclas_ltz_terms', $terms, 12 * HOUR_IN_SECONDS );

	return $terms;
}

/**
 * Bust the ltz_terms transient whenever the Theme Options ACF page is saved.
 *
 * @param int|string $post_id The post ID passed by acf/save_post.
 */
function tclas_ltz_bust_transient( $post_id ): void {
	if ( $post_id === 'options' ) {
		delete_transient( 'tclas_ltz_terms' );
	}
}
add_action( 'acf/save_post', 'tclas_ltz_bust_transient', 20 );

/**
 * Wrap each known Luxembourgish term in <span lang="lb">.
 *
 * Works on text between tags only, so attribute values (alt, title, href)
 * are never touched; skips text already inside a lang="lb" element.
 *
 * @param string $content Post content HTML.
 * @return string
 */
function tclas_ltz_tag_content( string $content ): string {
	if ( empty( $content ) ) {
		return $content;
	}

	$terms   = tclas_ltz_terms();
	$pattern = implode(
		'|',
		array_map(
			fn( $t ) => preg_quote( $t, '/' ),
			$terms
		)
	);

	$regex = '/(?<![\p{L}\p{N}_])(' . $pattern . ')(?![\p{L}\p{N}_])/u';

	// Walk the HTML: tags and comments pass through untouched, so alt text,
	// titles and URLs are never wrapped. Text inside script/style/code/pre/
	// textarea, or inside an element already marked lang="lb", is skipped.
	$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( false === $parts ) {
		return $content;
	}

	$skip_tag   = '';
	$skip_depth = 0;
	foreach ( $parts as $i => $part ) {
		if ( '' === $part ) {
			continue;
		}
		if ( 1 === $i % 2 ) { // a tag or comment
			if ( ! preg_match( '#^<(/?)([a-zA-Z][a-zA-Z0-9-]*)#', $part, $t ) ) {
				continue;
			}
			$closing = '/' === $t[1];
			$name    = strtolower( $t[2] );
			$selfish = '/>' === substr( $part, -2 );
			if ( '' === $skip_tag ) {
				if ( ! $closing && ! $selfish && (
					in_array( $name, [ 'script', 'style', 'code', 'pre', 'textarea' ], true )
					|| preg_match( '/\slang\s*=\s*["\']?lb\b/i', $part )
				) ) {
					$skip_tag   = $name;
					$skip_depth = 1;
				}
			} elseif ( $name === $skip_tag && ! $selfish ) {
				$skip_depth += $closing ? -1 : 1;
				if ( 0 === $skip_depth ) {
					$skip_tag = '';
				}
			}
			continue;
		}
		if ( '' === $skip_tag ) {
			$parts[ $i ] = preg_replace_callback(
				$regex,
				fn( array $m ): string => '<span lang="lb">' . $m[1] . '</span>',
				$part
			);
		}
	}
	return implode( '', $parts );
}

/**
 * Register the filter hooks — front-end only, not in admin or REST context.
 */
function tclas_ltz_tagger_init(): void {
	if ( is_admin() ) {
		return;
	}

	// Priority 20: run after most content filters, before shortcodes resolve.
	add_filter( 'the_content', 'tclas_ltz_tag_content', 20 );
	add_filter( 'the_excerpt', 'tclas_ltz_tag_content', 20 );
	add_filter( 'get_the_excerpt', 'tclas_ltz_tag_content', 20 );
}
add_action( 'init', 'tclas_ltz_tagger_init' );
