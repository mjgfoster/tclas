<?php
/**
 * Template Name: Gift Membership
 *
 * /gift/ — buy a membership for someone else, and claim one.
 * Routing (form submit, return from Stripe, claim, card PDF) happens in
 * tclas_gm_route() in inc/gift-memberships.php before this renders.
 *
 * States: claim problem · thank-you · the form (fresh, with errors, or
 * refilled after a cancelled payment).
 *
 * @package TCLAS
 */

get_header();

$claim  = $GLOBALS['tclas_gm_claim'] ?? null;
$thanks = $GLOBALS['tclas_gm_thanks'] ?? null;
$state  = tclas_gm_form_state();
$values = $state['values'];
$errors = $state['errors'];
$levels = tclas_gm_levels();

$val = static function ( string $k, $default = '' ) use ( $values ) {
	return isset( $values[ $k ] ) && '' !== $values[ $k ] ? $values[ $k ] : $default;
};
$err = static function ( string $k ) use ( $errors ): void {
	if ( ! empty( $errors[ $k ] ) ) {
		echo '<p class="tclas-gift-error" id="err-' . esc_attr( $k ) . '">' . esc_html( $errors[ $k ] ) . '</p>';
	}
};
$invalid = static function ( string $k ) use ( $errors ): string {
	return ! empty( $errors[ $k ] ) ? ' is-invalid" aria-invalid="true" aria-describedby="err-' . esc_attr( $k ) : '';
};
$today    = current_time( 'Y-m-d' );
$max_date = gmdate( 'Y-m-d', strtotime( $today . ' +1 year' ) );
?>

<div class="tclas-page-header">
	<div class="container-tclas">
		<?php tclas_breadcrumb(); ?>
		<h1 class="tclas-page-header__title"><?php the_title(); ?></h1>
	</div>
</div>

<section class="tclas-section tclas-gift">
	<div class="container-tclas container--medium">

	<?php if ( $claim ) : ?>
		<?php
		$messages = [
			'unknown'   => __( 'We don’t recognise that code. Check it against the card (codes look like TCLAS-7KQ3-M9XP) and try again.', 'tclas' ),
			'claimed'   => __( 'This gift has already been claimed. If that was you, log in to see your membership.', 'tclas' ),
			'cancelled' => __( 'This gift has been cancelled. Please get in touch with us if you think that’s a mistake.', 'tclas' ),
			'expired'   => __( 'This gift code has expired. Please get in touch with us and we’ll sort it out.', 'tclas' ),
		];
		?>
		<div class="tclas-alert tclas-gift-claim-problem" role="alert">
			<p><?php echo esc_html( $messages[ $claim['status'] ] ?? $messages['unknown'] ); ?></p>
		</div>
		<?php tclas_gm_claim_form(); ?>

	<?php elseif ( $thanks ) : ?>
		<?php if ( in_array( $thanks->status, [ 'paid', 'delivered', 'redeemed' ], true ) ) : ?>
			<div class="tclas-gift-thanks">
				<h2><?php echo tclas_ltz( 'Villmools merci!', 'Thank you so much!', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes. ?></h2>
				<p>
					<?php
					printf(
						/* translators: 1: recipient, 2: level */
						esc_html__( 'You’ve given %1$s a year of %2$s membership.', 'tclas' ),
						'<strong>' . esc_html( $thanks->recipient_name ) . '</strong>',
						esc_html( tclas_gm_level_name( (int) $thanks->level_id ) )
					);
					?>
				</p>
				<p>
					<?php
					if ( 'self' === $thanks->delivery ) {
						esc_html_e( 'Your gift card is ready below and in your email. Print it on Letter paper, or forward it, and give it to them however you like.', 'tclas' );
					} elseif ( 'date' === $thanks->delivery ) {
						/* translators: 1: recipient email, 2: date */
						printf( esc_html__( 'We’ll email it to %1$s on %2$s.', 'tclas' ), esc_html( $thanks->recipient_email ), esc_html( tclas_gm_date( (string) $thanks->deliver_on ) ) );
					} else {
						/* translators: %s: recipient email */
						printf( esc_html__( 'We’ve emailed it to %s.', 'tclas' ), esc_html( $thanks->recipient_email ) );
					}
					?>
					<?php
					/* translators: %s: giver email */
					printf( esc_html__( 'A confirmation is on its way to %s.', 'tclas' ), esc_html( $thanks->giver_email ) );
					?>
				</p>
				<p><a class="btn btn-primary btn-lg" href="<?php echo esc_url( tclas_gm_card_url( $thanks ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Download the gift card (PDF)', 'tclas' ); ?></a></p>
				<p class="tclas-gift-code-line">
					<?php
					/* translators: %s: gift code */
					printf( esc_html__( 'Gift code: %s', 'tclas' ), '<code>' . esc_html( $thanks->code ) . '</code>' );
					?>
				</p>
			</div>
		<?php elseif ( 'pending' === $thanks->status ) : ?>
			<div class="tclas-alert" role="status">
				<p><?php esc_html_e( 'We’re confirming your payment with Stripe. This usually takes a moment; you’ll get a confirmation email as soon as it’s through. You can refresh this page.', 'tclas' ); ?></p>
			</div>
		<?php else : ?>
			<div class="tclas-alert" role="alert">
				<p><?php esc_html_e( 'This gift wasn’t completed, and nothing was charged.', 'tclas' ); ?> <a href="<?php echo esc_url( tclas_gm_page_url() ); ?>"><?php esc_html_e( 'Start again', 'tclas' ); ?></a></p>
			</div>
		<?php endif; ?>

	<?php else : ?>

		<div class="tclas-gift-intro">
			<?php
			while ( have_posts() ) {
				the_post();
				$content = trim( (string) get_the_content() );
				if ( '' !== $content ) {
					the_content();
				} else {
					echo '<p class="tclas-gift-lede">' . esc_html__( 'Give someone a year in the Twin Cities Luxembourg American Society: our events and gatherings, Luxembourgish traditions and stories, family-history resources, and a place in the member community. They’ll get a personal gift card to print, with a code to claim it.', 'tclas' ) . '</p>';
				}
			}
			?>
		</div>

		<?php if ( ! empty( $state['cancelled'] ) ) : ?>
			<div class="tclas-alert" role="status"><p><?php esc_html_e( 'Payment cancelled, and nothing was charged. Your details are still here if you’d like to try again.', 'tclas' ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! empty( $errors['form'] ) ) : ?>
			<div class="tclas-alert tclas-gift-claim-problem" role="alert"><p><?php echo esc_html( $errors['form'] ); ?></p></div>
		<?php elseif ( $errors ) : ?>
			<div class="tclas-alert tclas-gift-claim-problem" role="alert"><p><?php esc_html_e( 'Please check the highlighted fields.', 'tclas' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( tclas_gm_page_url() ); ?>" class="tclas-gift-form" novalidate>
			<?php wp_nonce_field( 'tclas_gm_start', 'tclas_gm_nonce' ); ?>
			<div class="tclas-gift-hp" aria-hidden="true">
				<label for="tclas_gm_website">Website</label>
				<input type="text" id="tclas_gm_website" name="tclas_gm_website" tabindex="-1" autocomplete="off">
			</div>

			<fieldset class="tclas-gift-step">
				<legend><?php esc_html_e( '1. Choose a membership', 'tclas' ); ?></legend>
				<?php $err( 'level_id' ); ?>
				<div class="tclas-tier-selector">
					<?php
					$chosen = (int) $val( 'level_id', TCLAS_LEVEL_INDIVIDUAL );
					foreach ( $levels as $lv ) :
						$id = 'gift-level-' . $lv['id'];
						?>
						<div class="tclas-tier-option">
							<input type="radio" name="level_id" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $lv['id'] ); ?>" <?php checked( $chosen, $lv['id'] ); ?>>
							<label for="<?php echo esc_attr( $id ); ?>">
								<span class="tier-name"><?php echo esc_html( $lv['name'] ); ?></span>
								<span class="tier-price">$<?php echo esc_html( number_format_i18n( $lv['price'], 0 ) ); ?></span>
								<span class="tclas-gift-blurb"><?php echo esc_html( $lv['blurb'] ); ?></span>
							</label>
						</div>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<fieldset class="tclas-gift-step">
				<legend><?php esc_html_e( '2. Who is it for?', 'tclas' ); ?></legend>
				<div class="mb-3">
					<label class="form-label" for="recipient_name"><?php esc_html_e( 'Their name', 'tclas' ); ?></label>
					<input class="form-control<?php echo $invalid( 'recipient_name' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" type="text" id="recipient_name" name="recipient_name" required maxlength="<?php echo esc_attr( TCLAS_GM_NAME_MAX ); ?>" autocomplete="off" value="<?php echo esc_attr( $val( 'recipient_name' ) ); ?>">
					<p class="form-text"><?php esc_html_e( 'As it should appear on the card. For several people, try a family name, like “the Schmit family”.', 'tclas' ); ?></p>
					<?php $err( 'recipient_name' ); ?>
				</div>
				<div class="mb-3">
					<label class="form-label" for="message"><?php esc_html_e( 'A message for the card (optional)', 'tclas' ); ?></label>
					<textarea class="form-control<?php echo $invalid( 'message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" id="message" name="message" rows="4" maxlength="<?php echo esc_attr( TCLAS_GM_MESSAGE_MAX ); ?>" data-tclas-count="tclas-gift-count"><?php echo esc_textarea( $val( 'message' ) ); ?></textarea>
					<p class="form-text" id="tclas-gift-count" aria-live="polite"></p>
					<?php $err( 'message' ); ?>
				</div>
				<?php
				// Card design: only offered when there's more than one (inc/gift-card.php).
				$designs = tclas_gm_card_designs();
				if ( count( $designs ) > 1 ) :
					$chosen_design = (string) $val( 'design', tclas_gm_card_default_design() );
					if ( ! isset( $designs[ $chosen_design ] ) ) {
						$chosen_design = tclas_gm_card_default_design();
					}
					?>
					<div class="mb-3" role="radiogroup" aria-labelledby="tclas-gift-design-label">
						<p class="form-label" id="tclas-gift-design-label"><?php esc_html_e( 'Card design', 'tclas' ); ?></p>
						<div class="tclas-tier-selector tclas-gift-designs">
							<?php foreach ( $designs as $slug => $d ) : $did = 'gift-design-' . $slug; ?>
								<div class="tclas-tier-option">
									<input type="radio" name="design" id="<?php echo esc_attr( $did ); ?>" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $chosen_design, $slug ); ?>>
									<label for="<?php echo esc_attr( $did ); ?>">
										<?php if ( $d['thumb'] ) : ?>
											<img class="tclas-gift-design-thumb" src="<?php echo esc_url( $d['thumb'] ); ?>" alt="" loading="lazy">
										<?php endif; ?>
										<span class="tier-name"><?php echo esc_html( $d['label'] ); ?></span>
									</label>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php elseif ( 1 === count( $designs ) ) : ?>
					<input type="hidden" name="design" value="<?php echo esc_attr( (string) array_key_first( $designs ) ); ?>">
				<?php endif; ?>
			</fieldset>

			<fieldset class="tclas-gift-step">
				<legend><?php esc_html_e( '3. How should we deliver it?', 'tclas' ); ?></legend>
				<?php $err( 'delivery' ); ?>
				<?php $delivery = $val( 'delivery', 'now' ); ?>
				<div class="form-check">
					<input class="form-check-input" type="radio" name="delivery" id="delivery-now" value="now" <?php checked( $delivery, 'now' ); ?>>
					<label class="form-check-label" for="delivery-now"><?php esc_html_e( 'Email it to them now', 'tclas' ); ?></label>
				</div>
				<div class="form-check">
					<input class="form-check-input" type="radio" name="delivery" id="delivery-date" value="date" <?php checked( $delivery, 'date' ); ?>>
					<label class="form-check-label" for="delivery-date"><?php esc_html_e( 'Email it to them on a date I choose', 'tclas' ); ?></label>
				</div>
				<div class="form-check">
					<input class="form-check-input" type="radio" name="delivery" id="delivery-self" value="self" <?php checked( $delivery, 'self' ); ?>>
					<label class="form-check-label" for="delivery-self"><?php esc_html_e( 'Send the gift card to me, and I’ll give it to them', 'tclas' ); ?></label>
				</div>

				<div class="mb-3 mt-3" data-tclas-gift-show="date">
					<label class="form-label" for="deliver_on"><?php esc_html_e( 'Delivery date', 'tclas' ); ?></label>
					<input class="form-control tclas-gift-date<?php echo $invalid( 'deliver_on' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" type="date" id="deliver_on" name="deliver_on" min="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $max_date ); ?>" value="<?php echo esc_attr( $val( 'deliver_on' ) ); ?>">
					<p class="form-text"><?php esc_html_e( 'It arrives in the morning, Minnesota time. St. Nicholas Day is December 6.', 'tclas' ); ?></p>
					<?php $err( 'deliver_on' ); ?>
				</div>
				<div class="mb-3 mt-3" data-tclas-gift-show="now date">
					<label class="form-label" for="recipient_email"><?php esc_html_e( 'Their email address', 'tclas' ); ?></label>
					<input class="form-control<?php echo $invalid( 'recipient_email' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" type="email" id="recipient_email" name="recipient_email" maxlength="190" autocomplete="off" value="<?php echo esc_attr( $val( 'recipient_email' ) ); ?>">
					<?php $err( 'recipient_email' ); ?>
				</div>
			</fieldset>

			<fieldset class="tclas-gift-step">
				<legend><?php esc_html_e( '4. Your details', 'tclas' ); ?></legend>
				<div class="mb-3">
					<label class="form-label" for="giver_name"><?php esc_html_e( 'Your name', 'tclas' ); ?></label>
					<input class="form-control<?php echo $invalid( 'giver_name' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" type="text" id="giver_name" name="giver_name" required maxlength="<?php echo esc_attr( TCLAS_GM_NAME_MAX ); ?>" autocomplete="name" value="<?php echo esc_attr( $val( 'giver_name' ) ); ?>">
					<p class="form-text"><?php esc_html_e( 'As it should appear on the card. For several people, try a family name, like “the Schmit family”.', 'tclas' ); ?></p>
					<?php $err( 'giver_name' ); ?>
				</div>
				<div class="mb-3">
					<label class="form-label" for="giver_email"><?php esc_html_e( 'Your email address', 'tclas' ); ?></label>
					<input class="form-control<?php echo $invalid( 'giver_email' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" type="email" id="giver_email" name="giver_email" required maxlength="190" autocomplete="email" value="<?php echo esc_attr( $val( 'giver_email' ) ); ?>">
					<p class="form-text"><?php esc_html_e( 'For your receipt and the gift card. We won’t add you to any mailing list.', 'tclas' ); ?></p>
					<?php $err( 'giver_email' ); ?>
				</div>
			</fieldset>

			<p><button type="submit" class="btn btn-primary btn-lg"><?php esc_html_e( 'Continue to payment', 'tclas' ); ?></button></p>
			<p class="form-text"><?php esc_html_e( 'You’ll pay securely with Stripe. Gift memberships last one year and don’t renew automatically.', 'tclas' ); ?></p>
		</form>

		<?php tclas_gm_claim_form(); ?>

	<?php endif; ?>

	</div>
</section>

<?php
get_footer();

