<?php
/**
 * Image focal point ("Keep in view when cropped").
 *
 * A field on every image in the Media Library. Where a layout crops a photo
 * to fill a box (cards, gallery grid, issue covers — anything using
 * object-fit: cover), the chosen spot stays in frame instead of the center.
 * It belongs to the photo, so it follows it into any post.
 *
 * Applied as an inline object-position on the <img>, both for images the
 * theme outputs (wp_get_attachment_image / the_post_thumbnail) and for
 * images inside post content (Image and Gallery blocks).
 *
 * @package TCLAS
 */

defined( 'ABSPATH' ) || exit;

const TCLAS_FOCAL_META = '_tclas_focal_point';

/** Allowed values → label. The value is used as CSS object-position. */
function tclas_focal_choices(): array {
	return [
		''              => __( 'Center (default)', 'tclas' ),
		'50% 0%'        => __( 'Top', 'tclas' ),
		'50% 25%'       => __( 'Upper middle (faces in portraits)', 'tclas' ),
		'50% 100%'      => __( 'Bottom', 'tclas' ),
		'0% 50%'        => __( 'Left', 'tclas' ),
		'100% 50%'      => __( 'Right', 'tclas' ),
		'0% 0%'         => __( 'Top left', 'tclas' ),
		'100% 0%'       => __( 'Top right', 'tclas' ),
		'0% 100%'       => __( 'Bottom left', 'tclas' ),
		'100% 100%'     => __( 'Bottom right', 'tclas' ),
	];
}

function tclas_focal_point( int $attachment_id ): string {
	$value = (string) get_post_meta( $attachment_id, TCLAS_FOCAL_META, true );
	return array_key_exists( $value, tclas_focal_choices() ) ? $value : '';
}

// ── Media Library field ─────────────────────────────────────────────────

add_filter( 'attachment_fields_to_edit', function ( array $fields, WP_Post $post ): array {
	if ( ! wp_attachment_is_image( $post->ID ) ) {
		return $fields;
	}
	$current = tclas_focal_point( $post->ID );
	$options = '';
	foreach ( tclas_focal_choices() as $value => $label ) {
		$options .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
	}

	$fields['tclas_focal_point'] = [
		'label' => __( 'Keep in view when cropped', 'tclas' ),
		'input' => 'html',
		'html'  => sprintf(
			'<select name="attachments[%1$d][tclas_focal_point]" id="attachments-%1$d-tclas_focal_point">%2$s</select>',
			$post->ID,
			$options
		),
		'helps' => __( 'Cards and galleries crop photos to fit. Pick the part that must not be cut off.', 'tclas' ),
	];
	return $fields;
}, 20, 2 );

add_filter( 'attachment_fields_to_save', function ( array $post, array $attachment ): array {
	if ( ! isset( $attachment['tclas_focal_point'] ) ) {
		return $post;
	}
	$value = (string) wp_unslash( $attachment['tclas_focal_point'] );
	if ( '' === $value || ! array_key_exists( $value, tclas_focal_choices() ) ) {
		delete_post_meta( (int) $post['ID'], TCLAS_FOCAL_META );
	} else {
		update_post_meta( (int) $post['ID'], TCLAS_FOCAL_META, $value );
	}
	return $post;
}, 10, 2 );

// ── Output ──────────────────────────────────────────────────────────────

/** Add object-position to a style attribute value. */
function tclas_focal_style( string $style, string $focal ): string {
	$style = trim( $style );
	return ( $style ? rtrim( $style, ';' ) . '; ' : '' ) . 'object-position: ' . $focal . ';';
}

// Images the theme outputs (featured images, cards, recipe card…).
add_filter( 'wp_get_attachment_image_attributes', function ( array $attr, WP_Post $attachment ): array {
	$focal = tclas_focal_point( $attachment->ID );
	if ( $focal ) {
		$attr['style'] = tclas_focal_style( $attr['style'] ?? '', $focal );
	}
	return $attr;
}, 10, 2 );

// Images inside post content (Image and Gallery blocks).
add_filter( 'wp_content_img_tag', function ( string $img, string $context, int $attachment_id ): string {
	if ( ! $attachment_id ) {
		return $img;
	}
	$focal = tclas_focal_point( $attachment_id );
	if ( ! $focal ) {
		return $img;
	}
	if ( preg_match( '/\sstyle="([^"]*)"/', $img, $m ) ) {
		return str_replace( $m[0], ' style="' . esc_attr( tclas_focal_style( $m[1], $focal ) ) . '"', $img );
	}
	return preg_replace( '/^<img\b/', '<img style="' . esc_attr( tclas_focal_style( '', $focal ) ) . '"', $img, 1 );
}, 10, 3 );
