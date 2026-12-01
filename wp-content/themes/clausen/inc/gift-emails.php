<?php
/**
 * Gift membership emails. One HTML layout with a plain-text alternative.
 *
 *   giver_confirmation  after payment (card attached for "send it to me")
 *   recipient           on delivery (card attached)
 *   reminder            weekly × 4 to whoever holds the gift
 *   giver_unclaimed     to the giver after the four reminders
 *   giver_claimed       to the giver when the gift is claimed
 *
 * Sent with wp_mail, so on Local the mail guard redirects everything.
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function tclas_gm_first_name( string $name ): string {
	$name = trim( $name );
	// "the Schmit family", "Paul and Marie", "Mom & Dad": the first word isn't a first name.
	if ( preg_match( '/^(the|a|an)\s|\s(and|&|\+)\s|\bfamil(y|ies)\b/i', $name ) ) {
		return $name;
	}
	$first = preg_split( '/\s+/', $name )[0] ?? '';
	return '' !== $first ? $first : $name;
}

/**
 * Send one gift email.
 *
 * @param string     $to       Address.
 * @param string     $subject  Subject.
 * @param string[]   $paras    Paragraphs (plain text; may contain **bold**).
 * @param array|null $cta      [ 'label' => …, 'url' => … ].
 * @param string     $quote    Optional quoted message, shown set off.
 * @param object|null $card_for Attach this gift's card PDF.
 */
function tclas_gm_send( string $to, string $subject, array $paras, ?array $cta = null, string $quote = '', ?object $card_for = null ): bool {
	$html = tclas_gm_email_html( $subject, $paras, $cta, $quote );
	$text = tclas_gm_email_text( $paras, $cta, $quote );

	$alt = static function ( $phpmailer ) use ( $text ) {
		$phpmailer->AltBody = $text;
	};
	// After everything else: PMPro's pmpro_send_html (added during wp_mail, so it can
	// land after ours) overwrites AltBody with the HTML.
	add_action( 'phpmailer_init', $alt, PHP_INT_MAX );

	$attachment = $card_for ? tclas_gm_card_tempfile( $card_for ) : '';
	$sent       = wp_mail( $to, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ], $attachment ? [ $attachment ] : [] );

	remove_action( 'phpmailer_init', $alt, PHP_INT_MAX );
	tclas_gm_card_cleanup( $attachment );
	if ( ! $sent ) {
		error_log( 'TCLAS gift: email failed: ' . $subject );
	}
	return $sent;
}

/** **bold** → <strong>, everything else escaped. */
function tclas_gm_email_inline( string $s ): string {
	return preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', esc_html( $s ) );
}

function tclas_gm_email_html( string $title, array $paras, ?array $cta, string $quote ): string {
	$teal   = '#2B6282';
	$text   = '#454F55';
	$muted  = '#626D78';
	$orange = '#ce4611';
	$cream  = '#FAF9F6';
	$border = '#DDD5C4';
	$serif  = "'Ancizar Serif', Georgia, 'Times New Roman', serif";
	$sans   = "'Source Sans 3', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif";

	ob_start();
	?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?php echo esc_html( $title ); ?></title></head>
<body style="margin:0;padding:0;background:<?php echo $cream; ?>;font-family:<?php echo $sans; ?>;color:<?php echo $text; ?>;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:<?php echo $cream; ?>;padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid <?php echo $border; ?>;border-radius:8px;overflow:hidden;max-width:100%;">
<tr><td style="background:<?php echo $teal; ?>;padding:22px 32px;">
	<p style="margin:0;color:#ffffff;font-family:<?php echo $serif; ?>;font-size:20px;font-weight:700;">Twin Cities Luxembourg American Society</p>
</td></tr>
<tr><td style="padding:28px 32px 8px;font-size:16px;line-height:1.6;">
	<?php foreach ( $paras as $i => $p ) : ?>
		<p style="margin:0 0 16px;"><?php echo tclas_gm_email_inline( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></p>
		<?php if ( 0 === $i && '' !== $quote ) : ?>
			<blockquote style="margin:0 0 16px;padding:12px 18px;border-left:3px solid #C9A84C;background:<?php echo $cream; ?>;font-family:<?php echo $serif; ?>;font-style:italic;font-size:17px;"><?php echo nl2br( esc_html( $quote ) ); ?></blockquote>
		<?php endif; ?>
		<?php if ( 1 === $i && $cta ) : ?>
			<p style="margin:8px 0 24px;"><a href="<?php echo esc_url( $cta['url'] ); ?>" style="display:inline-block;background:<?php echo $orange; ?>;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:6px;"><?php echo esc_html( $cta['label'] ); ?></a></p>
		<?php endif; ?>
	<?php endforeach; ?>
	<?php if ( $cta && count( $paras ) < 2 ) : ?>
		<p style="margin:8px 0 24px;"><a href="<?php echo esc_url( $cta['url'] ); ?>" style="display:inline-block;background:<?php echo $orange; ?>;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:6px;"><?php echo esc_html( $cta['label'] ); ?></a></p>
	<?php endif; ?>
</td></tr>
<tr><td style="padding:8px 32px 28px;color:<?php echo $muted; ?>;font-size:14px;line-height:1.5;border-top:1px solid <?php echo $border; ?>;">
	<p style="margin:16px 0 0;">Twin Cities Luxembourg American Society &middot; <a href="<?php echo esc_url( home_url( '/' ) ); ?>" style="color:<?php echo $teal; ?>;"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></a></p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
	<?php
	return (string) ob_get_clean();
}

function tclas_gm_email_text( array $paras, ?array $cta, string $quote ): string {
	$out = [];
	foreach ( $paras as $i => $p ) {
		$out[] = str_replace( '**', '', $p );
		if ( 0 === $i && '' !== $quote ) {
			$out[] = '"' . $quote . '"';
		}
		if ( 1 === $i && $cta ) {
			$out[] = $cta['label'] . ': ' . $cta['url'];
		}
	}
	if ( $cta && count( $paras ) < 2 ) {
		$out[] = $cta['label'] . ': ' . $cta['url'];
	}
	$out[] = "—\nTwin Cities Luxembourg American Society\n" . home_url( '/' );
	return implode( "\n\n", $out );
}

/** "twincities.lu/gift" — what people type by hand. */
function tclas_gm_typed_address(): string {
	return wp_parse_url( home_url(), PHP_URL_HOST ) . '/gift';
}

function tclas_gm_date( string $ymd ): string {
	return date_i18n( get_option( 'date_format' ), strtotime( $ymd ) );
}

// ─── The five emails ────────────────────────────────────────────────────────

function tclas_gm_email_giver_confirmation( object $gift ): void {
	$level = tclas_gm_level_name( (int) $gift->level_id );
	$to    = $gift->recipient_name;
	$by    = tclas_gm_claim_by( $gift );

	if ( 'self' === $gift->delivery ) {
		$delivery = sprintf( 'Your gift card is attached. Print it at home (it’s a Letter page), or forward it, and give it to %s however you like.', $to );
		$later    = 'If it hasn’t been claimed after a week, we’ll send you a reminder each week for four weeks, in case it hasn’t been passed on yet.';
	} elseif ( 'date' === $gift->delivery ) {
		$delivery = sprintf( 'We’ll email it to %1$s at %2$s on **%3$s**, with a gift card they can print.', $to, $gift->recipient_email, tclas_gm_date( (string) $gift->deliver_on ) );
		$later    = sprintf( 'If it hasn’t been claimed a week after it arrives, we’ll send %s a reminder each week for four weeks, and let you know if it still hasn’t been claimed after that.', $to );
	} else {
		$delivery = sprintf( 'We’ve emailed it to %1$s at %2$s, with a gift card they can print.', $to, $gift->recipient_email );
		$later    = sprintf( 'If it hasn’t been claimed after a week, we’ll send %s a reminder each week for four weeks, and let you know if it still hasn’t been claimed after that.', $to );
	}

	tclas_gm_send(
		$gift->giver_email,
		sprintf( 'Villmools merci! Your gift membership for %s', $to ),
		[
			sprintf( 'Hi %1$s, thank you for giving %2$s a year of %3$s membership in the Twin Cities Luxembourg American Society.', tclas_gm_first_name( $gift->giver_name ), $to, $level ),
			$delivery,
			sprintf( 'The gift code is **%1$s**%2$s.', $gift->code, $by ? ', and it can be claimed until ' . $by : '' ),
			$later,
			'Your payment receipt comes separately from Stripe.',
		],
		[ 'label' => 'Download the gift card', 'url' => tclas_gm_card_url( $gift ) ],
		'',
		'self' === $gift->delivery ? $gift : null
	);
}

function tclas_gm_email_recipient( object $gift ): void {
	$level = tclas_gm_level_name( (int) $gift->level_id );
	$by    = tclas_gm_claim_by( $gift );
	$paras = [
		sprintf( 'Hi %1$s, %2$s has given you one year of %3$s membership in the Twin Cities Luxembourg American Society.', tclas_gm_first_name( $gift->recipient_name ), $gift->giver_name, $level ),
		'Membership brings you our events and gatherings, Luxembourgish traditions and stories, family-history resources, and a place in the member community and on the ancestral map. Claiming it takes a couple of minutes, and there’s nothing to pay.',
		sprintf( 'Or go to %1$s and enter the code **%2$s**%3$s.', tclas_gm_typed_address(), $gift->code, $by ? ' by ' . $by : '' ),
	];
	if ( TCLAS_LEVEL_HOUSEHOLD === (int) $gift->level_id ) {
		$paras[] = 'It’s a household membership: once you’ve joined, you can invite up to three other adults in your household from your member hub, each with their own login.';
	}
	$paras[] = 'Your gift card is attached, if you’d like to print it.';

	tclas_gm_send(
		$gift->recipient_email,
		sprintf( '%s has given you a membership in the Twin Cities Luxembourg American Society', $gift->giver_name ),
		$paras,
		[ 'label' => 'Claim your membership', 'url' => tclas_gm_claim_url( $gift->code ) ],
		(string) $gift->message,
		$gift
	);
}

function tclas_gm_email_reminder( object $gift ): void {
	$n    = (int) $gift->reminders_sent;
	$last = $n >= TCLAS_GM_REMINDERS;
	$by   = tclas_gm_claim_by( $gift );

	if ( 'self' === $gift->delivery ) {
		tclas_gm_send(
			$gift->giver_email,
			sprintf( 'Has your gift for %s been given?', $gift->recipient_name ),
			array_values( array_filter( [
				sprintf( 'Hi %1$s, the gift membership you bought for %2$s hasn’t been claimed yet.', tclas_gm_first_name( $gift->giver_name ), $gift->recipient_name ),
				'If you haven’t passed it on, the card is here, ready to print or forward.',
				sprintf( 'The code is **%1$s**%2$s. Once it’s claimed, these reminders stop.', $gift->code, $by ? ' and it works until ' . $by : '' ),
				$last ? 'This is the last weekly reminder.' : '',
			] ) ),
			[ 'label' => 'Download the gift card', 'url' => tclas_gm_card_url( $gift ) ]
		);
		return;
	}

	tclas_gm_send(
		$gift->recipient_email,
		$last ? 'Last reminder: your TCLAS gift membership is waiting' : 'Your TCLAS gift membership is waiting',
		array_values( array_filter( [
			sprintf( 'Hi %1$s, a reminder that %2$s gave you a year of %3$s membership in the Twin Cities Luxembourg American Society, and it’s still waiting for you.', tclas_gm_first_name( $gift->recipient_name ), $gift->giver_name, tclas_gm_level_name( (int) $gift->level_id ) ),
			'It takes a couple of minutes to claim, and there’s nothing to pay.',
			sprintf( 'Or go to %1$s and enter **%2$s**%3$s.', tclas_gm_typed_address(), $gift->code, $by ? ' by ' . $by : '' ),
			$last ? 'This is our last reminder.' : '',
		] ) ),
		[ 'label' => 'Claim your membership', 'url' => tclas_gm_claim_url( $gift->code ) ]
	);
}

function tclas_gm_email_giver_unclaimed( object $gift ): void {
	$by    = tclas_gm_claim_by( $gift );
	$first = tclas_gm_first_name( $gift->giver_name );
	if ( 'self' === $gift->delivery ) {
		$paras = [
			sprintf( 'Hi %1$s, the gift membership you bought for %2$s still hasn’t been claimed, and we’ve stopped the weekly reminders.', $first, $gift->recipient_name ),
			'The card is here whenever you’re ready to pass it on.',
			sprintf( 'The code **%1$s** keeps working%2$s.', $gift->code, $by ? ' until ' . $by : '' ),
			'If you’d rather we email it to them, reply with their email address and we’ll send it.',
		];
	} else {
		$paras = [
			sprintf( 'Hi %1$s, we emailed your gift to %2$s at %3$s on %4$s and sent four reminders, but it hasn’t been claimed yet.', $first, $gift->recipient_name, $gift->recipient_email, get_date_from_gmt( (string) $gift->delivered_at, get_option( 'date_format' ) ) ),
			'Our emails may have landed in their spam folder, or the address may not be the one they use. You could forward them the card, or let them know to look for it.',
			sprintf( 'The code **%1$s** keeps working%2$s.', $gift->code, $by ? ' until ' . $by : '' ),
			'If you’d like us to send it to a different address, just reply with the new one.',
		];
	}
	tclas_gm_send(
		$gift->giver_email,
		sprintf( 'Your gift for %s hasn’t been claimed yet', $gift->recipient_name ),
		$paras,
		[ 'label' => 'Download the gift card', 'url' => tclas_gm_card_url( $gift ) ]
	);
}

function tclas_gm_email_giver_claimed( object $gift ): void {
	tclas_gm_send(
		$gift->giver_email,
		sprintf( '%s has claimed your gift', $gift->recipient_name ),
		[
			sprintf( 'Hi %1$s, good news: %2$s has claimed the %3$s membership you gave them.', tclas_gm_first_name( $gift->giver_name ), $gift->recipient_name, tclas_gm_level_name( (int) $gift->level_id ) ),
			'Villmools merci for bringing someone into the community.',
		]
	);
}
