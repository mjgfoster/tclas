<?php
/**
 * Gift membership card (US Letter PDF), personalised per gift.
 *
 * Works like a print merge. If Matthew's design exists at
 * assets/gift-card/template.pdf, page 1 is placed full-page and the
 * variable fields are set on top of it at the positions in
 * assets/gift-card/layout.json. Without a template, a plain typographic
 * placeholder is drawn instead, using the same field positions.
 *
 * Template file: export as PDF/X-1a (or PDF 1.4). The free FPDI parser can't
 * read the compressed object streams in PDF 1.5+ (InDesign/Figma defaults).
 *
 * Export it in sRGB throughout (Output > Convert to Destination, sRGB): a mix
 * of CMYK and RGB shifts the colours when the page is placed. Everything the
 * site sets is RGB too; the QR code is black.
 *
 * Libraries: TCPDF 6.7.5 (LGPL) + FPDI 2.6.1 (MIT) in lib/. Fonts are
 * Ancizar Serif and Source Sans 3 (OFL), converted for TCPDF in lib/tcpdf/fonts.
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Field positions in millimetres on a 215.9 × 279.4 mm page.
 * x/y = top-left of the text box; w/h = the box it must fit in (text shrinks
 * to fit, down to min). align: L, C or R. qr: x, y, size.
 *
 * Override by placing assets/gift-card/layout.json next to template.pdf with
 * any of these keys. Optional per field:
 *   color     [r, g, b], default black.
 *   leading   line spacing as a multiple of the size, default 1.3.
 *   baseline  mm from the top of the page to the first line's baseline
 *             (used instead of y, to line up with type in the artwork).
 *   bare      true: set the value alone; the artwork carries its label.
 *   off       true: don't set this field.
 *   max_lines shrink the text until it takes no more lines than this.
 *   spacing   (code only) letter spacing in mm, default 0.4.
 *   after     (giver only) 'message': flow below the message by `gap` mm
 *             (tightened to `min_gap` if needed), ending above `bottom` mm.
 */
function tclas_gm_card_layout( string $design = '' ): array {
	$layout = [
		'recipient' => [ 'x' => 25, 'y' => 96,  'w' => 165.9, 'h' => 16, 'font' => 'ancizarserif', 'style' => 'B', 'size' => 30, 'min' => 18, 'align' => 'C' ],
		'message'   => [ 'x' => 38, 'y' => 120, 'w' => 139.9, 'h' => 44, 'font' => 'ancizarserif', 'style' => 'I', 'size' => 14, 'min' => 10, 'align' => 'C' ],
		'giver'     => [ 'x' => 25, 'y' => 168, 'w' => 165.9, 'h' => 9,  'font' => 'sourcesans3',  'style' => '',  'size' => 14, 'min' => 10, 'align' => 'C' ],
		'level'     => [ 'x' => 25, 'y' => 183, 'w' => 165.9, 'h' => 14, 'font' => 'sourcesans3',  'style' => 'B', 'size' => 13, 'min' => 10, 'align' => 'C' ],
		'qr'        => [ 'x' => 32, 'y' => 211, 'size' => 40 ],
		'claim_how' => [ 'x' => 82, 'y' => 212, 'w' => 102,   'h' => 12, 'font' => 'sourcesans3',  'style' => '',  'size' => 12, 'min' => 9,  'align' => 'L' ],
		'code'      => [ 'x' => 82, 'y' => 226, 'w' => 102,   'h' => 11, 'font' => 'sourcesans3',  'style' => 'B', 'size' => 22, 'min' => 16, 'align' => 'L' ],
		'claim_by'  => [ 'x' => 82, 'y' => 240, 'w' => 102,   'h' => 7,  'font' => 'sourcesans3',  'style' => '',  'size' => 12, 'min' => 9,  'align' => 'L' ],
	];
	// Shared overrides first, then the design's own (assets/gift-card/<design>/layout.json).
	$base  = get_template_directory() . '/assets/gift-card';
	$files = [ $base . '/layout.json' ];
	if ( '' !== $design && isset( tclas_gm_card_designs()[ $design ] ) ) {
		$files[] = $base . '/' . $design . '/layout.json';
	}
	foreach ( $files as $file ) {
		if ( ! is_readable( $file ) ) {
			continue;
		}
		$custom = json_decode( (string) file_get_contents( $file ), true );
		if ( is_array( $custom ) ) {
			foreach ( $custom as $key => $field ) {
				if ( isset( $layout[ $key ] ) && is_array( $field ) ) {
					$layout[ $key ] = array_merge( $layout[ $key ], $field );
				}
			}
		}
	}
	return $layout;
}

/**
 * Card designs the giver can choose from: one folder per design under
 * assets/gift-card/, each holding template.pdf (and optionally thumb.jpg or
 * thumb.png for the form, and layout.json). Only folders whose template.pdf
 * exists are offered, so designs can be added later without code changes.
 *
 * @return array<string, array{label: string, template: string, thumb: string}> Keyed by folder slug, in display order.
 */
function tclas_gm_card_designs(): array {
	static $designs = null;
	if ( null !== $designs ) {
		return $designs;
	}
	$base   = get_template_directory() . '/assets/gift-card';
	$uri    = get_template_directory_uri() . '/assets/gift-card';
	$labels = apply_filters( 'tclas_gm_card_design_labels', [
		'holiday'      => __( 'Holiday', 'tclas' ),
		'birthday'     => __( 'Birthday', 'tclas' ),
		'any-occasion' => __( 'Any occasion', 'tclas' ),
	] );
	$found = [];
	foreach ( (array) glob( $base . '/*/template.pdf' ) as $tpl ) {
		$slug = sanitize_key( basename( dirname( $tpl ) ) );
		if ( '' === $slug || ! is_readable( $tpl ) ) {
			continue;
		}
		$thumb = '';
		foreach ( [ 'thumb.jpg', 'thumb.png', 'thumb.webp' ] as $t ) {
			if ( is_readable( dirname( $tpl ) . '/' . $t ) ) {
				$thumb = $uri . '/' . $slug . '/' . $t;
				break;
			}
		}
		$found[ $slug ] = [
			'label'    => $labels[ $slug ] ?? ucwords( str_replace( '-', ' ', $slug ) ),
			'template' => $tpl,
			'thumb'    => $thumb,
		];
	}
	// Known designs in their set order, then any others alphabetically.
	$designs = [];
	foreach ( array_keys( $labels ) as $slug ) {
		if ( isset( $found[ $slug ] ) ) {
			$designs[ $slug ] = $found[ $slug ];
			unset( $found[ $slug ] );
		}
	}
	ksort( $found );
	$designs += $found;
	return $designs;
}

/** Pre-selected design: Holiday in November and December, otherwise the first one. */
function tclas_gm_card_default_design(): string {
	$designs = tclas_gm_card_designs();
	if ( ! $designs ) {
		return '';
	}
	$month = (int) current_time( 'n' );
	if ( $month >= 11 && isset( $designs['holiday'] ) ) {
		return 'holiday';
	}
	return (string) array_key_first( $designs );
}

/**
 * The design PDF for a gift. Falls back to the default design, then to the
 * single legacy assets/gift-card/template.pdf, then '' (plain placeholder).
 */
function tclas_gm_card_template( string $design = '' ): string {
	$designs = tclas_gm_card_designs();
	if ( isset( $designs[ $design ] ) ) {
		return $designs[ $design ]['template'];
	}
	$default = tclas_gm_card_default_design();
	if ( '' !== $default ) {
		return $designs[ $default ]['template'];
	}
	$file = get_template_directory() . '/assets/gift-card/template.pdf';
	return is_readable( $file ) ? $file : '';
}

/** Load TCPDF + FPDI once. */
function tclas_gm_card_load_libs(): void {
	$lib = get_template_directory() . '/lib';
	if ( ! class_exists( 'TCPDF', false ) ) {
		if ( ! defined( 'K_PATH_FONTS' ) ) {
			define( 'K_PATH_FONTS', $lib . '/tcpdf/fonts/' );
		}
		if ( ! defined( 'K_PATH_CACHE' ) ) {
			define( 'K_PATH_CACHE', trailingslashit( get_temp_dir() ) );
		}
		require_once $lib . '/tcpdf/tcpdf.php';
	}
	if ( ! class_exists( '\setasign\Fpdi\Tcpdf\Fpdi', false ) ) {
		require_once $lib . '/fpdi/src/autoload.php';
	}
	// TCPDF stamps a "Powered by TCPDF" link on every page and has no public
	// switch for it; these subclasses turn it off.
	if ( ! class_exists( 'TCLAS_GM_Card_PDF', false ) ) {
		class TCLAS_GM_Card_PDF extends TCPDF { // phpcs:ignore Generic.Files.OneObjectStructurePerFile
			public function __construct( ...$args ) {
				parent::__construct( ...$args );
				$this->tcpdflink = false;
			}
		}
		class TCLAS_GM_Card_FPDI extends \setasign\Fpdi\Tcpdf\Fpdi { // phpcs:ignore Generic.Files.OneObjectStructurePerFile
			public function __construct( ...$args ) {
				parent::__construct( ...$args );
				$this->tcpdflink = false;
			}
		}
	}
}

/**
 * Register our fonts by explicit path, so this works even if another plugin
 * loaded TCPDF first with its own font folder.
 */
function tclas_gm_card_add_fonts( $pdf ): void {
	$dir = get_template_directory() . '/lib/tcpdf/fonts/';
	foreach ( [ 'ancizarserif', 'sourcesans3' ] as $family ) {
		$pdf->AddFont( $family, '', $dir . $family . '.php' );
		$pdf->AddFont( $family, 'B', $dir . $family . 'b.php' );
		$pdf->AddFont( $family, 'I', $dir . $family . 'i.php' );
	}
}

/** Remove characters the font can't print (emoji, mostly), which would show as boxes. */
function tclas_gm_card_printable( $pdf, array $f, string $text ): string {
	$pdf->SetFont( $f['font'], $f['style'], (float) $f['size'] );
	$out = '';
	foreach ( mb_str_split( str_replace( [ "\r\n", "\r" ], "\n", $text ) ) as $char ) {
		if ( "\n" === $char || $pdf->isCharDefined( $char, $f['font'], $f['style'] ) ) {
			$out .= $char;
		}
	}
	return trim( (string) preg_replace( '/[ \t]{2,}/', ' ', $out ) );
}

/** Line height in mm for a field at a size in points. */
function tclas_gm_card_line_height( array $f, float $size ): float {
	return $size * 0.352778 * (float) ( $f['leading'] ?? 1.3 );
}

/** The largest size, down to the field's minimum, at which the text fits its box. */
function tclas_gm_card_fit( $pdf, array $f, string $text ): array {
	$size = (float) $f['size'];
	$min  = (float) ( $f['min'] ?? $size );
	while ( true ) {
		$pdf->SetFont( $f['font'], $f['style'], $size );
		$lines  = $pdf->getNumLines( $text, $f['w'] );
		$height = $lines * tclas_gm_card_line_height( $f, $size );
		$fits   = $height <= $f['h'] + 0.01 && $lines <= (int) ( $f['max_lines'] ?? PHP_INT_MAX );
		if ( $fits || $size - 0.5 < $min ) {
			return [ 'size' => $size, 'lines' => $lines, 'height' => $height, 'fits' => $fits ];
		}
		$size -= 0.5;
	}
}

/**
 * Set text in a box, shrinking the size until it fits the box height.
 *
 * @return float Baseline of the last line, in mm from the top of the page.
 */
function tclas_gm_card_text( $pdf, array $f, string $text ): float {
	$text = tclas_gm_card_printable( $pdf, $f, $text );
	if ( '' === $text || ! empty( $f['off'] ) ) {
		return 0.0;
	}
	$fit = tclas_gm_card_fit( $pdf, $f, $text );
	// Drop blank lines before giving up type size.
	if ( $fit['size'] < (float) $f['size'] && preg_match( '/\R\s*\R/', $text ) ) {
		$text = (string) preg_replace( '/\s*\R\s*/', "\n", $text );
		$fit  = tclas_gm_card_fit( $pdf, $f, $text );
	}
	// Too many line breaks to fit even at the smallest size: run the lines together.
	if ( ! $fit['fits'] && preg_match( '/\R/', $text ) ) {
		$text = (string) preg_replace( '/\s*\R\s*/', ' ', $text );
		$fit  = tclas_gm_card_fit( $pdf, $f, $text );
	}
	$size   = $fit['size'];
	$line_h = tclas_gm_card_line_height( $f, $size );
	$pdf->SetFont( $f['font'], $f['style'], $size );
	$ascent = $pdf->getFontAscent( $f['font'], $f['style'], $size );
	$to_base = ( $line_h - $ascent - $pdf->getFontDescent( $f['font'], $f['style'], $size ) ) / 2 + $ascent;
	$y       = isset( $f['baseline'] ) ? $f['baseline'] - $to_base : $f['y'];

	$pdf->SetTextColorArray( $f['color'] ?? [ 0, 0, 0 ] );
	$pdf->setCellHeightRatio( (float) ( $f['leading'] ?? 1.3 ) );
	$pdf->SetXY( $f['x'], $y );
	$pdf->MultiCell( $f['w'], $f['h'], $text, 0, $f['align'], false, 1, $f['x'], $y, true, 0, false, true, $f['h'], 'T', true );
	return $y + $to_base + ( $fit['lines'] - 1 ) * $line_h;
}

/**
 * The plain placeholder card: a frame and the fixed wording, in black and
 * one decorative gold rule. Replaced entirely by Matthew's template.
 */
function tclas_gm_card_placeholder( $pdf ): void {
	$black = [ 0, 0, 0, 100 ];
	$gold  = [ 0, 16, 62, 21 ]; // decorative gold #C9A84C, non-text only

	$pdf->SetDrawColorArray( $gold );
	$pdf->SetLineWidth( 0.8 );
	$pdf->Rect( 15, 15, 185.9, 249.4 );
	$pdf->SetLineWidth( 0.25 );
	$pdf->Rect( 18, 18, 179.9, 243.4 );

	$pdf->SetTextColorArray( $black );
	$pdf->SetFont( 'sourcesans3', 'B', 11 );
	$pdf->setFontSpacing( 0.6 );
	$pdf->SetXY( 25, 36 );
	$pdf->Cell( 165.9, 6, mb_strtoupper( 'Twin Cities Luxembourg American Society' ), 0, 1, 'C' );
	$pdf->setFontSpacing( 0 );

	$pdf->SetFont( 'ancizarserif', 'B', 38 );
	$pdf->SetXY( 25, 52 );
	$pdf->Cell( 165.9, 16, 'A gift of membership', 0, 1, 'C' );

	$pdf->SetDrawColorArray( $gold );
	$pdf->SetLineWidth( 0.5 );
	$pdf->Line( 88, 76, 127.9, 76 );

	$pdf->SetFont( 'ancizarserif', 'I', 16 );
	$pdf->SetXY( 25, 84 );
	$pdf->Cell( 165.9, 8, 'for', 0, 1, 'C' );

	// Claim panel rule.
	$pdf->SetDrawColorArray( $black );
	$pdf->SetLineWidth( 0.2 );
	$pdf->Line( 32, 204, 183.9, 204 );

	$pdf->SetFont( 'ancizarserif', 'I', 12 );
	$pdf->SetXY( 25, 252 );
	$pdf->Cell( 165.9, 6, 'Wëllkomm! Welcome to the community.', 0, 1, 'C' );
}

/**
 * Build the card.
 *
 * @return string PDF bytes.
 */
function tclas_gm_card_pdf( object $gift ): string {
	tclas_gm_card_load_libs();

	$designs  = tclas_gm_card_designs();
	$design   = isset( $gift->design ) && isset( $designs[ $gift->design ] ) ? (string) $gift->design : tclas_gm_card_default_design();
	$template = tclas_gm_card_template( $design );
	$pdf      = $template ? new TCLAS_GM_Card_FPDI( 'P', 'mm', 'LETTER', true, 'UTF-8' ) : new TCLAS_GM_Card_PDF( 'P', 'mm', 'LETTER', true, 'UTF-8' );
	$pdf->SetCreator( 'Twin Cities Luxembourg American Society' );
	$pdf->SetAuthor( 'Twin Cities Luxembourg American Society' );
	$pdf->SetTitle( 'A gift of membership for ' . $gift->recipient_name );
	$pdf->setPrintHeader( false );
	$pdf->setPrintFooter( false );
	$pdf->SetMargins( 0, 0, 0 );
	$pdf->setCellPaddings( 0, 0, 0, 0 );
	$pdf->SetAutoPageBreak( false );
	$pdf->setFontSubsetting( true );
	tclas_gm_card_add_fonts( $pdf );
	$pdf->AddPage();

	if ( $template ) {
		$pdf->setSourceFile( $template );
		$tpl = $pdf->importPage( 1 );
		$pdf->useTemplate( $tpl, 0, 0, 215.9, 279.4 );
	} else {
		tclas_gm_card_placeholder( $pdf );
	}

	$layout = tclas_gm_card_layout( $design );

	$level = tclas_gm_level_name( (int) $gift->level_id );
	/* translators: %s: level name */
	$bare       = ! empty( $layout['level']['bare'] );
	$level_line = $bare ? $level : sprintf( __( 'One year of %s membership', 'tclas' ), $level );
	if ( TCLAS_LEVEL_HOUSEHOLD === (int) $gift->level_id ) {
		$level_line .= ( $bare ? ', ' : "\n" ) . __( 'for up to four adults in the household', 'tclas' );
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );

	tclas_gm_card_text( $pdf, $layout['recipient'], (string) $gift->recipient_name );
	$message_end = tclas_gm_card_text( $pdf, $layout['message'], (string) $gift->message );
	$giver_f     = $layout['giver'];
	if ( 'message' === ( $giver_f['after'] ?? '' ) && $message_end > 0 ) {
		// Sit below the message, tightening the gap rather than crossing `bottom`.
		$drop  = 0.352778 * $giver_f['size'] * 0.35; // descenders
		$base  = min( $message_end + $giver_f['gap'], $giver_f['bottom'] - $drop );
		$giver_f['baseline'] = max( $base, $message_end + $giver_f['min_gap'] );
	}
	/* translators: %s: giver name */
	tclas_gm_card_text( $pdf, $giver_f, ! empty( $giver_f['bare'] ) ? (string) $gift->giver_name : sprintf( __( 'From %s', 'tclas' ), $gift->giver_name ) );
	tclas_gm_card_text( $pdf, $layout['level'], $level_line );
	/* translators: %s: site address, e.g. twincities.lu/gift */
	tclas_gm_card_text( $pdf, $layout['claim_how'], sprintf( __( 'To claim it, scan the code or go to %s and enter:', 'tclas' ), $host . '/gift' ) );
	$pdf->setFontSpacing( (float) ( $layout['code']['spacing'] ?? 0.4 ) );
	tclas_gm_card_text( $pdf, $layout['code'], (string) $gift->code );
	$pdf->setFontSpacing( 0 );
	$by = tclas_gm_claim_by( $gift );
	if ( $by ) {
		/* translators: %s: date */
		tclas_gm_card_text( $pdf, $layout['claim_by'], ! empty( $layout['claim_by']['bare'] ) ? $by : sprintf( __( 'Claim by %s', 'tclas' ), $by ) );
	}

	$qr = $layout['qr'];
	$pdf->write2DBarcode(
		tclas_gm_claim_url( (string) $gift->code ),
		'QRCODE,M',
		$qr['x'],
		$qr['y'],
		$qr['size'],
		$qr['size'],
		[ 'border' => false, 'padding' => 0, 'fgcolor' => [ 0, 0, 0 ], 'bgcolor' => false ],
		'N'
	);

	return $pdf->Output( '', 'S' );
}

function tclas_gm_card_filename( object $gift ): string {
	$name = sanitize_file_name( remove_accents( (string) $gift->recipient_name ) );
	return 'TCLAS-gift-membership' . ( $name ? '-' . $name : '' ) . '.pdf';
}

/** Send the card to the browser (inline, so it opens in a PDF viewer). */
function tclas_gm_stream_card( object $gift ): void {
	$bytes = tclas_gm_card_pdf( $gift );
	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: inline; filename="' . tclas_gm_card_filename( $gift ) . '"' );
	header( 'Content-Length: ' . strlen( $bytes ) );
	header( 'X-Robots-Tag: noindex' );
	echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
}

/**
 * Write the card to a private temp folder for an email attachment.
 * Returns the file path; call tclas_gm_card_cleanup() after sending.
 */
function tclas_gm_card_tempfile( object $gift ): string {
	$dir = trailingslashit( get_temp_dir() ) . 'tclas-gift-' . $gift->token . '-' . wp_generate_password( 8, false );
	wp_mkdir_p( $dir );
	$path = $dir . '/' . tclas_gm_card_filename( $gift );
	file_put_contents( $path, tclas_gm_card_pdf( $gift ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	return $path;
}

function tclas_gm_card_cleanup( string $path ): void {
	if ( $path && is_file( $path ) ) {
		wp_delete_file( $path );
		@rmdir( dirname( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
