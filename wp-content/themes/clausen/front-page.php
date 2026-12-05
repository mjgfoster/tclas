<?php
/**
 * Front page template.
 *
 * Pared-down homepage for the May 9 launch — entry overlay, hero, events,
 * newsletter preview (auto-hides when no issues are published).
 *
 * @package TCLAS
 */

get_header();
?>

<!-- ── 0. ENTRY OVERLAY (once per session) ──────────────────────────────── -->
<div class="tclas-entry" id="tclas-entry" aria-label="<?php esc_attr_e( 'Welcome', 'tclas' ); ?>" role="dialog" aria-modal="true">
	<div class="tclas-entry__greetings" aria-label="Bonjour. Hello. Moien.">
		<span class="tclas-entry__word" data-step="0" lang="fr">Bonjour.</span>
		<span class="tclas-entry__word" data-step="1">Hello.</span>
		<span class="tclas-entry__word" data-step="2" lang="lb">Moien.</span>
	</div>
	<div class="tclas-entry__identity" aria-hidden="true">
		<img class="tclas-entry__logo" src="<?php echo esc_url( get_theme_file_uri( 'assets/images/tclas-welcome.svg' ) ); ?>" alt="Twin Cities Luxembourg American Society" width="2051" height="2198">
		<div class="tclas-entry__welcomes">
			<span class="tclas-entry__welcome-line" data-step="0" lang="lb">begréisst Iech</span>
			<span class="tclas-entry__welcome-line" data-step="1">welcomes you</span>
			<span class="tclas-entry__welcome-line" data-step="2" lang="fr">vous souhaite la bienvenue</span>
		</div>
	</div>
	<button class="tclas-entry__skip" type="button" aria-label="<?php esc_attr_e( 'Skip intro', 'tclas' ); ?>">
		<?php esc_html_e( 'Skip', 'tclas' ); ?>
	</button>
</div>

<!-- ── 1. HERO (four-quadrant layout) ──────────────────────────────────── -->
<?php
$hero_tagline     = function_exists( 'get_field' ) ? get_field( 'hp_hero_tagline' ) : '';
$hero_welcome     = function_exists( 'get_field' ) ? get_field( 'hp_hero_welcome' ) : '';
$hero_cta1_label  = function_exists( 'get_field' ) ? get_field( 'hp_hero_cta1_label' ) : '';
$hero_cta1_url    = function_exists( 'get_field' ) ? get_field( 'hp_hero_cta1_url' ) : '';
$hero_cta2_label  = function_exists( 'get_field' ) ? get_field( 'hp_hero_cta2_label' ) : '';
$hero_cta2_url    = function_exists( 'get_field' ) ? get_field( 'hp_hero_cta2_url' ) : '';

// Launch defaults retarget the primary CTA away from /join/ (Phase 2).
if ( ! $hero_tagline )    $hero_tagline    = 'A heritage that connects to modern Europe';
if ( ! $hero_welcome )    $hero_welcome    = 'TCLAS — the Twin Cities Luxembourg American Society — is a group based in the Minneapolis–Saint Paul, Minnesota, metro that brings together Americans of Luxembourgish descent, dual citizens of Luxembourg and the United States, and expatriate Luxembourgers living in the Upper Midwest.';
if ( ! $hero_cta1_label ) $hero_cta1_label = 'See upcoming events';
if ( ! $hero_cta1_url )   $hero_cta1_url   = '/events/';
if ( ! $hero_cta2_label ) $hero_cta2_label = 'About TCLAS';
if ( ! $hero_cta2_url )   $hero_cta2_url   = '/about/';
?>
<section class="tclas-hero<?php echo tclas_is_national_day_season() ? ' tclas-hero--national-day' : ''; ?>" aria-label="<?php esc_attr_e( 'Welcome', 'tclas' ); ?>">
	<button class="tclas-replay-intro" type="button" data-replay-intro aria-label="<?php esc_attr_e( 'Replay the welcome animation', 'tclas' ); ?>">
		<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
		<span><?php esc_html_e( 'Replay welcome', 'tclas' ); ?></span>
	</button>
	<div class="tclas-hero__grid">

		<!-- Row 1: MN photo (left ~62%) + Copy block 1 (right ~38%) -->
		<div class="tclas-hero__cell tclas-hero__cell--mn-photo">
			<?php tclas_render_hero_photo_stack( 'minnesota' ); ?>
		</div>
		<div class="tclas-hero__cell tclas-hero__cell--copy1">
			<div class="tclas-hero__copy">
				<h1 class="tclas-hero__tagline"><?php echo esc_html( $hero_tagline ); ?></h1>
			</div>
		</div>

		<!-- Row 2: Copy block 2 (left ~38%) + LUX photo (right ~62%) -->
		<div class="tclas-hero__cell tclas-hero__cell--copy2">
			<div class="tclas-hero__copy">
				<?php
				$hp_mission = function_exists( 'get_field' ) ? get_field( 'hp_mission_body' ) : '';
				if ( $hp_mission ) {
					echo '<div class="tclas-hero__welcome">' . wp_kses_post( $hp_mission ) . '</div>';
				} else {
				?>
				<p class="tclas-hero__welcome"><?php echo esc_html( $hero_welcome ); ?></p>
				<?php } ?>
				<div class="tclas-hero__ctas">
					<a href="<?php echo esc_url( home_url( $hero_cta1_url ) ); ?>" class="btn btn-primary btn-lg">
						<?php echo esc_html( $hero_cta1_label ); ?>
					</a>
					<a href="<?php echo esc_url( home_url( $hero_cta2_url ) ); ?>" class="btn btn-outline-ardoise btn-lg">
						<?php echo esc_html( $hero_cta2_label ); ?>
					</a>
				</div>
			</div>
		</div>
		<div class="tclas-hero__cell tclas-hero__cell--lux-photo">
			<?php tclas_render_hero_photo_stack( 'luxembourg' ); ?>
		</div>

	</div>
</section>

<!-- ── 1.5 CONVERSION BAND ─────────────────────────────────────────────────
     Gift season (Nov 1 – Jan 6): gift memberships take the slot.
     The rest of the year: the citizenship quiz. -->
<?php if ( function_exists( 'tclas_gm_render_band' ) && tclas_gm_is_gift_season() ) : ?>
<?php tclas_gm_render_band( 'home' ); ?>
<?php else : ?>
<section class="tclas-citizen-band" aria-label="<?php esc_attr_e( 'Luxembourg citizenship', 'tclas' ); ?>">
	<div class="container-tclas tclas-citizen-band__inner">
		<div class="tclas-citizen-band__copy">
			<span class="tclas-eyebrow tclas-citizen-band__eyebrow"><?php esc_html_e( 'Bierger ginn · Become a citizen', 'tclas' ); ?></span>
			<h2 class="tclas-citizen-band__title"><?php esc_html_e( 'Could you be a Luxembourger — officially?', 'tclas' ); ?></h2>
			<p class="tclas-citizen-band__lede">
				<?php esc_html_e( 'Luxembourg recognizes citizenship through ancestry. Our two-minute quiz tells you whether your family line may qualify.', 'tclas' ); ?>
			</p>
		</div>
		<a href="<?php echo esc_url( home_url( '/citizenship/' ) ); ?>" class="btn btn-primary btn-lg tclas-citizen-band__cta">
			<?php esc_html_e( 'Take the citizenship quiz', 'tclas' ); ?>
		</a>
	</div>
</section>
<?php endif; ?>

<!-- ── 2. EVENTS ────────────────────────────────────────────────────────── -->
<section class="tclas-events" id="events">
	<div class="container-tclas">
		<div class="tclas-events__header">
			<div>
				<span class="tclas-eyebrow"><?php esc_html_e( 'Happening soon', 'tclas' ); ?></span>
				<h2><?php esc_html_e( 'Upcoming events', 'tclas' ); ?></h2>
			</div>
			<a href="<?php echo esc_url( home_url( '/events/' ) ); ?>" class="tclas-events__view-all tclas-events__view-all--desktop">
				<?php esc_html_e( 'View all events', 'tclas' ); ?>
				<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
			</a>
		</div>

		<?php
		$events = tclas_get_upcoming_events( 3 );
		if ( $events ) :
		?>
			<div class="tclas-events__grid">
				<?php foreach ( $events as $event ) : ?>
					<?php tclas_render_event_card( $event ); ?>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<?php tclas_render_events_empty(); ?>
		<?php endif; ?>

		<div class="tclas-events__view-all-mobile">
			<a href="<?php echo esc_url( home_url( '/events/' ) ); ?>" class="tclas-events__view-all-btn">
				<?php esc_html_e( 'View all events', 'tclas' ); ?>
			</a>
		</div>
	</div>
</section>

<!-- ── 2.5 CULTURE CORNER (Wuert vun der Woch + Elo zu Lëtzebuerg) ───────── -->
<?php tclas_render_culture_corner(); ?>

<!-- ── 3. EMAIL SIGNUP (sends to /email-list/, which carries the signup form) ──
     /newsletter/ is deliberately NOT the target: that is reserved for
     The Loon & the Lion once it launches. -->
<section class="tclas-events" id="email-signup" aria-label="<?php esc_attr_e( 'Stay in touch', 'tclas' ); ?>">
	<div class="container-tclas">
		<div class="tclas-events__header">
			<div>
				<span class="tclas-eyebrow"><?php esc_html_e( 'Stay in touch', 'tclas' ); ?></span>
				<h2><?php esc_html_e( 'Join our email list', 'tclas' ); ?></h2>
			</div>
			<a href="<?php echo esc_url( tclas_signup_page_url() ); ?>" class="btn btn-primary btn-lg">
				<?php esc_html_e( 'Sign up', 'tclas' ); ?>
			</a>
		</div>
		<p><?php esc_html_e( 'Hear about events, gatherings, traditions, and stories from the Twin Cities Luxembourg-American community.', 'tclas' ); ?></p>
	</div>
</section>

<?php get_footer(); ?>
