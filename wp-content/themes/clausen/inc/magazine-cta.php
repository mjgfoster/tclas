<?php
/**
 * Closing box for the magazine: the issue page and every article in an issue.
 *
 * Members are asked to write for the magazine (the submission form is
 * members-only). Everyone else is asked to join, with a note that members are
 * encouraged to contribute — so the members-only form isn't a surprise.
 * Both get a "share this issue" button.
 *
 * Logged-out pages are cached, logged-in pages aren't, so showing a different
 * box by membership is safe.
 *
 * @package TCLAS
 */

defined( 'ABSPATH' ) || exit;

/** URL of the magazine submission page ("Write for us"). */
function tclas_magazine_submit_url(): string {
	return home_url( '/magazine/submit/' );
}

/**
 * Print the closing box.
 *
 * @param string $issue_date Issue month (tclas_issue_date), used for the share link.
 */
function tclas_magazine_cta( string $issue_date ): void {
	$issue_url = $issue_date ? strtok( tclas_issue_url( $issue_date ), '?' ) : home_url( '/magazine/' ); // never share a preview key
	$member    = tclas_is_member();
	?>
	<aside class="tclas-mag-cta<?php echo $member ? ' tclas-mag-cta--member' : ''; ?>" aria-label="<?php esc_attr_e( 'Get involved', 'tclas' ); ?>">
		<?php if ( $member ) : ?>
			<h2 class="tclas-mag-cta__title"><?php esc_html_e( 'Write for The Loon & The Lion', 'tclas' ); ?></h2>
			<p class="tclas-mag-cta__text"><?php esc_html_e( 'What have you been up to? Do you have a family recipe, a trip to tell us about, or a story you’ve been meaning to write? We’d love to hear from you.', 'tclas' ); ?></p>
			<div class="tclas-mag-cta__actions">
				<a href="<?php echo esc_url( tclas_magazine_submit_url() ); ?>" class="btn btn-primary"><?php esc_html_e( 'Share your story', 'tclas' ); ?></a>
			</div>
		<?php else : ?>
			<h2 class="tclas-mag-cta__title"><?php esc_html_e( 'Join TCLAS', 'tclas' ); ?></h2>
			<p class="tclas-mag-cta__text"><?php esc_html_e( 'Membership gets you into members-only gatherings along with the online member hub, ancestral commune map, and a community of people who care about this as much as you do.', 'tclas' ); ?></p>
			<div class="tclas-mag-cta__actions">
				<a href="<?php echo esc_url( home_url( '/join/' ) ); ?>" class="btn btn-primary"><?php esc_html_e( 'Join TCLAS', 'tclas' ); ?></a>
				<a href="<?php echo esc_url( wp_login_url( (string) get_permalink() ) ); ?>" class="btn btn-outline-ardoise"><?php esc_html_e( 'Member log in', 'tclas' ); ?></a>
			</div>
			<p class="tclas-mag-cta__note">
				<?php
				printf(
					/* translators: %s: link to the submission page */
					esc_html__( 'We encourage members to write for The Loon & The Lion, whether it’s news, a recipe or a family story. %s', 'tclas' ),
					'<a href="' . esc_url( tclas_magazine_submit_url() ) . '">' . esc_html__( 'How to contribute', 'tclas' ) . '</a>'
				);
				?>
			</p>
		<?php endif; ?>

		<p class="tclas-mag-cta__share">
			<?php esc_html_e( 'Know someone who’d enjoy this issue?', 'tclas' ); ?>
			<button type="button" class="tclas-mag-cta__share-btn" data-share-url="<?php echo esc_url( $issue_url ); ?>" data-share-title="<?php esc_attr_e( 'The Loon & The Lion', 'tclas' ); ?>">
				<?php esc_html_e( 'Share it', 'tclas' ); ?>
			</button>
			<span class="tclas-mag-cta__share-status" role="status" aria-live="polite"></span>
		</p>
	</aside>
	<?php
	tclas_magazine_cta_script();
}

/** Share button: the phone's share sheet where there is one, else copy the link. Printed once. */
function tclas_magazine_cta_script(): void {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	add_action( 'wp_footer', static function () {
		?>
		<script>
		document.addEventListener('click', function (e) {
			var b = e.target.closest('.tclas-mag-cta__share-btn');
			if (!b) return;
			var url = b.dataset.shareUrl, title = b.dataset.shareTitle;
			var status = b.parentNode.querySelector('.tclas-mag-cta__share-status');
			if (navigator.share) { navigator.share({ title: title, url: url }).catch(function () {}); return; }
			var done = function () { status.textContent = <?php echo wp_json_encode( __( 'Link copied.', 'tclas' ) ); ?>; };
			if (navigator.clipboard) { navigator.clipboard.writeText(url).then(done, function () { window.prompt('', url); }); }
			else { window.prompt('', url); }
		});
		</script>
		<?php
	} );
}
