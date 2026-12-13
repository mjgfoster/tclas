<?php
/**
 * Accessibility helpers
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Add skip-to-content link immediately after <body>.
 */
function tclas_skip_link(): void {
	echo '<a class="skip-link" href="#main-content">' . esc_html__( 'Skip to main content', 'tclas' ) . '</a>';
}
add_action( 'wp_body_open', 'tclas_skip_link' );

/**
 * Remove WordPress default emojis (performance + cleanliness).
 */
function tclas_disable_emojis(): void {
	remove_action( 'wp_head',             'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles',     'print_emoji_styles' );
	remove_action( 'admin_print_styles',  'print_emoji_styles' );
	remove_filter( 'the_content_feed',    'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss',    'wp_staticize_emoji' );
	remove_filter( 'wp_mail',             'wp_staticize_emoji_for_email' );
}
add_action( 'init', 'tclas_disable_emojis' );

/**
 * Clean up wp_head output.
 */
function tclas_cleanup_head(): void {
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
}
add_action( 'init', 'tclas_cleanup_head' );

/**
 * Add lang attribute to <html> for Lëtzebuergesch content.
 * Defaults to en but makes it easy to toggle.
 */
add_filter( 'language_attributes', function( string $output ): string {
	return $output; // WordPress handles this via get_language_attributes()
} );

/**
 * Resolve a short breadcrumb label for the current page.
 *
 * Prefers the page's label in the primary navigation menu (e.g. "Citizenship")
 * over its full document title (e.g. "Do you qualify for Luxembourg
 * citizenship?"), falling back to the title when the page isn't in the menu.
 */
function tclas_breadcrumb_short_title(): string {
	$object_id = get_queried_object_id();
	if ( $object_id ) {
		$locations = get_nav_menu_locations();
		if ( ! empty( $locations['primary'] ) ) {
			$items = wp_get_nav_menu_items( $locations['primary'] );
			if ( is_array( $items ) ) {
				foreach ( $items as $item ) {
					if (
						'post_type' === $item->type
						&& (int) $item->object_id === (int) $object_id
						&& '' !== trim( (string) $item->title )
					) {
						return $item->title;
					}
				}
			}
		}
	}
	return get_the_title();
}

/**
 * Render a simple breadcrumb: Home › Page Title.
 *
 * @param string $title   Override for the current page title (optional).
 * @param bool   $light   Use light variant for dark backgrounds.
 * @param array  $parents Extra steps between Home and the current page:
 *                        list of [ 'name' => …, 'url' => … ].
 */
function tclas_breadcrumb( string $title = '', bool $light = false, array $parents = [] ): void {
	if ( ! $title ) {
		$title = tclas_breadcrumb_short_title();
	}
	$class = 'tclas-breadcrumb' . ( $light ? ' tclas-breadcrumb--light' : '' );
	$is_member_page = tclas_is_member_page();

	// Build breadcrumb schema data
	$breadcrumb_items = [
		[
			'@type'    => 'ListItem',
			'position' => 1,
			'name'     => 'Home',
			'item'     => home_url( '/' ),
		],
	];

	$position = 2;
	if ( $is_member_page ) {
		$breadcrumb_items[] = [
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => 'Member hub',
			'item'     => home_url( '/member-hub/' ),
		];
		$position++;
	}

	foreach ( $parents as $parent ) {
		$breadcrumb_items[] = [
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => $parent['name'],
			'item'     => $parent['url'],
		];
		$position++;
	}

	$current = [
		'@type'    => 'ListItem',
		'position' => $position,
		'name'     => $title,
	];
	if ( is_singular() ) {
		$current['item'] = get_permalink();
	}
	$breadcrumb_items[] = $current;

	// Output BreadcrumbList schema
	$breadcrumb_schema = [
		'@context'      => 'https://schema.org',
		'@type'         => 'BreadcrumbList',
		'itemListElement' => $breadcrumb_items,
	];
	echo '<script type="application/ld+json">' . wp_json_encode( $breadcrumb_schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . '</script>' . "\n";
	?>
	<nav class="<?php echo esc_attr( $class ); ?>" aria-label="<?php esc_attr_e( 'Breadcrumb', 'tclas' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'tclas' ); ?></a>
		<span class="tclas-breadcrumb__sep" aria-hidden="true">›</span>
		<?php if ( $is_member_page ) : ?>
			<a href="<?php echo esc_url( home_url( '/member-hub/' ) ); ?>"><?php esc_html_e( 'Member hub', 'tclas' ); ?></a>
			<span class="tclas-breadcrumb__sep" aria-hidden="true">›</span>
		<?php endif; ?>
		<?php foreach ( $parents as $parent ) : ?>
			<a href="<?php echo esc_url( $parent['url'] ); ?>"><?php echo esc_html( $parent['name'] ); ?></a>
			<span class="tclas-breadcrumb__sep" aria-hidden="true">›</span>
		<?php endforeach; ?>
		<span class="tclas-breadcrumb__current" aria-current="page"><?php echo esc_html( $title ); ?></span>
	</nav>
	<?php
}
