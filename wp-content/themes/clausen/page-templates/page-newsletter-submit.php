<?php
/**
 * Template Name: Newsletter Submission
 *
 * Members-only form for submitting story ideas, recipes, traditions, or
 * anything else for consideration in the TCLAS newsletter.
 *
 * Creates a tclas_nl_submit post on submission for admin review.
 *
 * @package TCLAS
 */

get_header();

// ── Handle form POST ────────────────────────────────────────────────────────
$submitted    = false;
$save_error   = '';
$types        = tclas_nl_submission_types();
// Preselected from the closing box's buttons (?type=news / ?type=pitch).
$chosen_type  = sanitize_key( wp_unslash( $_POST['tclas_nl_type'] ?? $_GET['type'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
if ( ! isset( $types[ $chosen_type ] ) ) { $chosen_type = ''; }

if ( tclas_is_member() && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
	if (
		isset( $_POST['tclas_nl_submit_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tclas_nl_submit_nonce'] ) ), 'tclas_nl_submit_' . get_current_user_id() )
	) {
		$uid     = get_current_user_id();
		$name    = sanitize_text_field( $_POST['tclas_nl_name'] ?? '' );
		$email   = sanitize_email( $_POST['tclas_nl_email'] ?? '' );
		$phone   = sanitize_text_field( $_POST['tclas_nl_phone'] ?? '' );
		$message = sanitize_textarea_field( $_POST['tclas_nl_message'] ?? '' );

		if ( '' === $chosen_type ) {
			$save_error = __( 'Please choose what you’re sending: member news or a story idea.', 'tclas' );
		} elseif ( '' === $name || '' === $email || '' === $message ) {
			$save_error = __( 'Please fill in your name, email, and message.', 'tclas' );
		} else {
			$post_id = wp_insert_post( [
				'post_type'   => 'tclas_nl_submit',
				'post_title'  => sprintf(
					/* translators: %1$s: submitter name, %2$s: date */
					__( 'Submission from %1$s — %2$s', 'tclas' ),
					$name,
					wp_date( 'M j, Y' )
				),
				'post_status' => 'publish', // WP post status; workflow status is in meta.
				'post_author' => $uid,
			] );

			if ( is_wp_error( $post_id ) ) {
				$save_error = __( 'Something went wrong. Please try again.', 'tclas' );
			} else {
				update_post_meta( $post_id, '_tclas_submission_type',    $chosen_type );
				update_post_meta( $post_id, '_tclas_submission_name',    $name );
				update_post_meta( $post_id, '_tclas_submission_email',   $email );
				update_post_meta( $post_id, '_tclas_submission_phone',   $phone );
				update_post_meta( $post_id, '_tclas_submission_message', $message );
				update_post_meta( $post_id, '_tclas_submission_status',  'draft' );
				update_post_meta( $post_id, '_tclas_submission_user_id', $uid );

				// Notify admin via email.
				$admin_email = get_option( 'admin_email' );
				if ( $admin_email ) {
					wp_mail(
						$admin_email,
						/* translators: 1: Member news / Story idea, 2: submitter name */
						sprintf( __( '[TCLAS] %1$s from %2$s', 'tclas' ), $types[ $chosen_type ], $name ),
						sprintf(
							/* translators: 1: submitter name, 2: Member news / Story idea, 3: message, 4: admin link */
							__( "%1\$s sent in: %2\$s\n\nMessage:\n%3\$s\n\nReview it in the admin:\n%4\$s", 'tclas' ),
							$name,
							$types[ $chosen_type ],
							$message,
							admin_url( 'post.php?post=' . $post_id . '&action=edit' )
						)
					);
				}

				$submitted = true;
			}
		}
	} else {
		$save_error = __( 'Security check failed. Please try again.', 'tclas' );
	}
}

// ── Load user data for auto-fill ────────────────────────────────────────────
$user         = wp_get_current_user();
$default_name = $user->ID ? trim( $user->first_name . ' ' . $user->last_name ) : '';
if ( '' === $default_name && $user->ID ) {
	$default_name = $user->display_name;
}
$default_email = $user->ID ? $user->user_email : '';
?>

<div class="tclas-page-header">
	<div class="container-tclas">
		<?php tclas_breadcrumb( __( 'Share with us', 'tclas' ), false, [ tclas_magazine_crumb() ] ); ?>
		<h1 class="tclas-page-header__title"><?php esc_html_e( 'Share with The Loon & The Lion', 'tclas' ); ?></h1>
	</div>
</div>

<section class="tclas-section">
	<div class="container-tclas container--medium">

		<?php if ( ! tclas_is_member() ) : ?>

			<div class="tclas-member-gate">
				<?php tclas_illustration( 'member_gate_illustration', __( 'Member area', 'tclas' ), 'tclas-member-gate__illustration' ); ?>
				<h2 class="tclas-member-gate__title"><?php esc_html_e( 'From our members', 'tclas' ); ?></h2>
				<p class="tclas-member-gate__desc">
					<?php esc_html_e( 'TCLAS members can share their news in every issue of The Loon & The Lion, and pitch stories too: a family recipe, a trip or a story you’ve been meaning to tell. Join TCLAS or log in to send yours.', 'tclas' ); ?>
				</p>
				<div class="tclas-member-gate__actions">
					<a href="<?php echo esc_url( home_url( '/join/' ) ); ?>" class="btn btn-primary">
						<?php esc_html_e( 'Join TCLAS', 'tclas' ); ?>
					</a>
					<a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>" class="btn btn-outline-ardoise">
						<?php esc_html_e( 'Log in', 'tclas' ); ?>
					</a>
				</div>
			</div>

		<?php elseif ( $submitted ) : ?>

			<div class="tclas-alert tclas-alert--success" role="alert" style="text-align:center;padding:2rem;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Thank you!', 'tclas' ); ?></h2>
				<p>
					<?php esc_html_e( "We've received your submission. Our team will review it and be in touch if we'd like to feature it in an upcoming issue.", 'tclas' ); ?>
				</p>
				<div style="margin-top:1.5rem;display:flex;gap:.75rem;justify-content:center;flex-wrap:wrap;">
					<a href="<?php the_permalink(); ?>" class="btn btn-outline-ardoise">
						<?php esc_html_e( 'Send something else', 'tclas' ); ?>
					</a>
					<a href="<?php echo esc_url( home_url( '/member-hub/' ) ); ?>" class="btn btn-outline-ardoise">
						<?php esc_html_e( '← Back to hub', 'tclas' ); ?>
					</a>
				</div>
			</div>

		<?php else : ?>

			<?php if ( $save_error ) : ?>
				<div class="tclas-alert tclas-alert--error" role="alert">
					<?php echo esc_html( $save_error ); ?>
				</div>
			<?php endif; ?>

			<p style="margin-bottom:1.5rem;">
				<?php esc_html_e( 'Send us a line or two of news for the members’ news page, or an idea for a story: a family recipe, a trip, an ancestor, a tradition. We read everything and will follow up with you.', 'tclas' ); ?>
			</p>

			<form
				id="tclas-nl-submit-form"
				class="tclas-my-story-form"
				method="post"
				action="<?php the_permalink(); ?>"
				novalidate
			>
				<?php wp_nonce_field( 'tclas_nl_submit_' . get_current_user_id(), 'tclas_nl_submit_nonce' ); ?>

				<fieldset class="tclas-story-fieldset tclas-nl-type">
					<legend class="tclas-story-social-label"><?php esc_html_e( 'What are you sending? (required)', 'tclas' ); ?></legend>
					<label class="tclas-nl-type__option">
						<input type="radio" name="tclas_nl_type" value="news" required <?php checked( 'news', $chosen_type ); ?>>
						<span><strong><?php echo esc_html( $types['news'] ); ?></strong>
						<?php esc_html_e( 'A line or two about you or your family: a passport, a trip, a cousin found.', 'tclas' ); ?></span>
					</label>
					<label class="tclas-nl-type__option">
						<input type="radio" name="tclas_nl_type" value="pitch" <?php checked( 'pitch', $chosen_type ); ?>>
						<span><strong><?php echo esc_html( $types['pitch'] ); ?></strong>
						<?php esc_html_e( 'A recipe, a trip, an ancestor’s story or a tradition you’d like to write about. We’ll help.', 'tclas' ); ?></span>
					</label>
				</fieldset>

				<fieldset class="tclas-story-fieldset">

					<!-- Name -->
					<label class="tclas-story-social-label" for="tclas-nl-name">
						<?php esc_html_e( 'Your name (required)', 'tclas' ); ?>
					</label>
					<input
						type="text"
						id="tclas-nl-name"
						name="tclas_nl_name"
						value="<?php echo esc_attr( $_POST['tclas_nl_name'] ?? $default_name ); ?>"
						class="tclas-story-input"
						required
					>

					<!-- Email -->
					<label class="tclas-story-social-label tclas-story-social-label--mt" for="tclas-nl-email">
						<?php esc_html_e( 'Email address (required)', 'tclas' ); ?>
					</label>
					<input
						type="email"
						id="tclas-nl-email"
						name="tclas_nl_email"
						value="<?php echo esc_attr( $_POST['tclas_nl_email'] ?? $default_email ); ?>"
						class="tclas-story-input"
						required
					>

					<!-- Phone -->
					<label class="tclas-story-social-label tclas-story-social-label--mt" for="tclas-nl-phone">
						<?php esc_html_e( 'Phone number (optional)', 'tclas' ); ?>
					</label>
					<input
						type="tel"
						id="tclas-nl-phone"
						name="tclas_nl_phone"
						value="<?php echo esc_attr( $_POST['tclas_nl_phone'] ?? '' ); ?>"
						class="tclas-story-input"
					>

					<!-- Message -->
					<label class="tclas-story-social-label tclas-story-social-label--mt" for="tclas-nl-message">
						<?php esc_html_e( 'Your news or idea (required)', 'tclas' ); ?>
					</label>
					<textarea
						id="tclas-nl-message"
						name="tclas_nl_message"
						class="tclas-story-input"
						rows="8"
						required
						placeholder="<?php esc_attr_e( 'Tell us what’s new, or what you’d like to write about…', 'tclas' ); ?>"
					><?php echo esc_textarea( $_POST['tclas_nl_message'] ?? '' ); ?></textarea>

				</fieldset>

				<div class="tclas-story-actions">
					<button type="submit" class="btn btn-primary">
						<?php esc_html_e( 'Submit', 'tclas' ); ?>
					</button>
					<a href="<?php echo esc_url( home_url( '/member-hub/' ) ); ?>" class="btn btn-outline-ardoise">
						<?php esc_html_e( '← Back to hub', 'tclas' ); ?>
					</a>
				</div>

			</form>

		<?php endif; ?>

	</div><!-- .container-tclas -->
</section>

<?php get_footer(); ?>
