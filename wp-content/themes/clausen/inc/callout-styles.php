<?php
/**
 * Call-out styles for the Group block.
 *
 * Four looks an editor can pick from the Group block's Styles panel, for a
 * note that sits apart from the article text (e.g. "Tell us your news"):
 *
 *   Side note      — blue rule down the left
 *   Section break  — rule with a small ornament, centered heading
 *   Dashed card    — dashed border box
 *   Context note   — Roude Léiw roundel + "Gutt ze wëssen" heading, for
 *                    background a reader needs (also a one-click pattern)
 *
 * All four are sans serif and upright (no italics). CSS: "Call-out styles"
 * in assets/css/main.css. Works in any post or page, not only the magazine.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'init', function (): void {
	$styles = [
		'tclas-note'    => __( 'Side note', 'tclas' ),
		'tclas-break'   => __( 'Section break', 'tclas' ),
		'tclas-card'    => __( 'Dashed card', 'tclas' ),
		'tclas-context' => __( 'Context note', 'tclas' ),
	];
	foreach ( $styles as $name => $label ) {
		register_block_style( 'core/group', [ 'name' => $name, 'label' => $label ] );
	}
} );

// One-click "Context note": the styled box with its heading filled in. The
// italic part of the heading shows as an upright English gloss beside it.
add_action( 'init', function (): void {
	register_block_pattern( 'tclas/context-note', [
		'title'       => __( 'Context note (Gutt ze wëssen)', 'tclas' ),
		'description' => __( 'Background a reader needs to follow the story.', 'tclas' ),
		'categories'  => [ 'text' ],
		'keywords'    => [ 'context', 'background', 'note', 'gutt', 'point of order' ],
		'content'     => '<!-- wp:group {"className":"is-style-tclas-context"} -->
<div class="wp-block-group is-style-tclas-context"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><span lang="lb">Gutt ze wëssen</span> <em>Good to know</em></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->',
	] );
} );
