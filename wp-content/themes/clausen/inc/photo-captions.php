<?php
/**
 * Photo galleries: full captions and credits.
 *
 * - Two fields on every image in the Media Library: "Full caption (shown
 *   full screen)" and "Photo credit". They belong to the photo, so they
 *   follow it into any post.
 * - Images inside a Gallery block open full screen on click by default
 *   (core's "Expand on click"), unless the image links somewhere else or
 *   the editor turned the setting off.
 * - In full-screen view, a caption panel shows the photo's full caption
 *   (or its short gallery caption if it has none) and its credit.
 *   Core hides captions there, so assets/js/photo-captions.js adds the
 *   panel and keeps it in step with the photo being shown.
 *
 * @package TCLAS
 */

defined( 'ABSPATH' ) || exit;

const TCLAS_PHOTO_FULL_CAPTION = '_tclas_full_caption';
const TCLAS_PHOTO_CREDIT       = '_tclas_photo_credit';

// ── Media Library fields ────────────────────────────────────────────────

add_filter( 'attachment_fields_to_edit', function ( array $fields, WP_Post $post ): array {
	if ( ! wp_attachment_is_image( $post->ID ) ) {
		return $fields;
	}
	$full   = (string) get_post_meta( $post->ID, TCLAS_PHOTO_FULL_CAPTION, true );
	$credit = (string) get_post_meta( $post->ID, TCLAS_PHOTO_CREDIT, true );

	$fields['tclas_full_caption'] = [
		'label' => __( 'Full caption (shown full screen)', 'tclas' ),
		'input' => 'html',
		'html'  => sprintf(
			'<textarea name="attachments[%1$d][tclas_full_caption]" id="attachments-%1$d-tclas_full_caption" rows="4">%2$s</textarea>',
			$post->ID,
			esc_textarea( $full )
		),
		'helps' => __( 'Longer caption for when someone opens the photo full screen, e.g. names left to right. The gallery itself shows the short caption.', 'tclas' ),
	];
	$fields['tclas_photo_credit'] = [
		'label' => __( 'Photo credit', 'tclas' ),
		'input' => 'text',
		'value' => $credit,
		'helps' => __( 'Who took it, e.g. "Anne Weber". Shown full screen as "Photo: …".', 'tclas' ),
	];
	return $fields;
}, 10, 2 );

add_filter( 'attachment_fields_to_save', function ( array $post, array $attachment ): array {
	if ( ! current_user_can( 'edit_post', $post['ID'] ) ) {
		return $post;
	}
	foreach ( [
		'tclas_full_caption' => [ TCLAS_PHOTO_FULL_CAPTION, 'sanitize_textarea_field' ],
		'tclas_photo_credit' => [ TCLAS_PHOTO_CREDIT, 'sanitize_text_field' ],
	] as $field => [ $key, $clean ] ) {
		if ( ! isset( $attachment[ $field ] ) ) {
			continue;
		}
		$value = trim( $clean( wp_unslash( $attachment[ $field ] ) ) );
		if ( '' === $value ) {
			delete_post_meta( $post['ID'], $key );
		} else {
			update_post_meta( $post['ID'], $key, wp_slash( $value ) );
		}
	}
	return $post;
}, 10, 2 );

// ── Gallery images open full screen by default ──────────────────────────

add_filter( 'render_block_data', function ( array $block, array $source, $parent = null ): array {
	if ( 'core/image' !== ( $block['blockName'] ?? '' ) ) {
		return $block;
	}
	if ( ! $parent instanceof WP_Block || 'core/gallery' !== $parent->name ) {
		return $block;
	}
	$attrs = $block['attrs'] ?? [];
	$links = isset( $attrs['linkDestination'] ) && 'none' !== $attrs['linkDestination'];
	if ( ! $links && ! isset( $attrs['lightbox']['enabled'] ) ) {
		$block['attrs']['lightbox'] = [ 'enabled' => true ];
	}
	return $block;
}, 10, 3 );

// ── Collect captions for the full-screen panel ──────────────────────────

/**
 * Captions for lightbox images rendered on this page, keyed by attachment ID.
 *
 * @param array|null $add [ id => [ 'full' =>, 'short' =>, 'credit' => ] ] to record.
 * @return array
 */
function tclas_photo_caption_registry( ?array $add = null ): array {
	static $captions = [];
	if ( $add ) {
		$captions = $add + $captions;
	}
	return $captions;
}

add_filter( 'render_block_core/image', function ( string $html, array $block ): string {
	$id = (int) ( $block['attrs']['id'] ?? 0 );
	if ( ! $id || false === strpos( $html, 'wp-lightbox-container' ) ) {
		return $html;
	}
	$short = '';
	if ( preg_match( '#<figcaption[^>]*>(.*?)</figcaption>#s', $html, $m ) ) {
		$short = trim( wp_strip_all_tags( $m[1] ) );
	}
	$entry = [
		'full'   => (string) get_post_meta( $id, TCLAS_PHOTO_FULL_CAPTION, true ),
		'short'  => html_entity_decode( $short, ENT_QUOTES, 'UTF-8' ),
		'credit' => (string) get_post_meta( $id, TCLAS_PHOTO_CREDIT, true ),
	];
	if ( '' !== $entry['full'] . $entry['short'] . $entry['credit'] ) {
		tclas_photo_caption_registry( [ $id => $entry ] );
	}
	return $html;
}, 20, 2 );

add_action( 'wp_footer', function (): void {
	$captions = tclas_photo_caption_registry();
	if ( ! $captions ) {
		return;
	}
	printf(
		'<script type="application/json" id="tclas-photo-captions">%s</script>' . "\n",
		wp_json_encode( $captions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE )
	);
	$path = TCLAS_DIR . '/assets/js/photo-captions.js';
	wp_enqueue_script( 'tclas-photo-captions', TCLAS_ASSETS . '/js/photo-captions.js', [], filemtime( $path ), true );
}, 5 );
