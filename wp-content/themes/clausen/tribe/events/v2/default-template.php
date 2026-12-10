<?php
/**
 * TEC v2 — Default template override (TCLAS / Clausen theme)
 *
 * Adds the TCLAS ardoise page header above the TEC events view.
 * Original: the-events-calendar/src/views/v2/default-template.php
 * Override:  [theme]/tribe/events/v2/default-template.php
 *
 * @link https://evnt.is/1aiy
 * @version 5.0.0 (TCLAS override)
 * @package TCLAS
 */

use Tribe\Events\Views\V2\Template_Bootstrap;

// "View RSVP" (/event/{slug}/tickets) — Event Tickets' My Tickets page, where
// a member can switch an RSVP to "Not going" and free the seat. ET normally
// injects it via the_content inside the loop; this template renders content
// outside the loop, so we include ET's orders view ourselves below.
$tclas_tickets_view = is_singular( 'tribe_events' )
	&& 'tickets' === get_query_var( 'eventDisplay', false )
	&& class_exists( 'Tribe__Tickets__Templates' );
if ( $tclas_tickets_view && function_exists( 'tribe_asset_enqueue_group' ) ) {
	tribe_asset_enqueue_group( 'tribe-tickets-page-assets' );
}

get_header();

$featured = function_exists( 'tclas_get_featured_event' ) ? tclas_get_featured_event() : null;

// ── Single event page ──────────────────────────────────────────────────────
if ( is_singular( 'tribe_events' ) ) :

	$eid          = get_queried_object_id();
	$members_only = (bool) get_post_meta( $eid, '_tclas_members_only', true );
	$reg_url      = get_post_meta( $eid, '_tclas_registration_url', true );
	$loc_hidden   = function_exists( 'tclas_event_location_hidden' ) && tclas_event_location_hidden( $eid );
	$events_url   = class_exists( 'Tribe__Events__Main' )
		? get_post_type_archive_link( Tribe__Events__Main::POSTTYPE )
		: home_url( '/events/' );

	// Date & time
	$start_ts   = (int) tribe_get_start_date( $eid, false, 'U' );
	$date_str   = date_i18n( 'l, F j, Y', $start_ts );
	$start_time = tribe_get_start_time( $eid ); // AP style via tribe_get_start_time filter
	$end_time   = tribe_get_end_time( $eid );
	if ( function_exists( 'tclas_tec_ap_style_time' ) ) {
		$end_time = tclas_tec_ap_style_time( $end_time );
	}
	$time_str = $start_time . ( $end_time ? ' – ' . $end_time : '' );

	// Venue info — blanked for non-members on members-only events, which also
	// keeps it out of the calendar links and JSON-LD built from these values.
	$venue_name    = tribe_get_venue( $eid );
	$venue_addr    = tribe_get_address( $eid );
	$venue_city    = tribe_get_city( $eid );
	$venue_state   = tribe_get_stateprovince( $eid );
	$venue_country = tribe_get_country( $eid );
	if ( $loc_hidden ) {
		$venue_name = $venue_addr = $venue_city = $venue_state = $venue_country = '';
	}

	// Omit state if Minnesota; omit country if USA
	$show_state   = $venue_state
		&& ! in_array( strtolower( trim( $venue_state ) ), [ 'mn', 'minnesota' ], true );
	$show_country = $venue_country
		&& ! in_array( strtolower( trim( $venue_country ) ), [ 'us', 'usa', 'united states', 'united states of america' ], true );

	// Featured image + caption
	$thumb_id = get_post_thumbnail_id( $eid );
	$caption  = $thumb_id ? wp_get_attachment_caption( $thumb_id ) : '';

	// Description
	$description = apply_filters( 'the_content', get_post_field( 'post_content', $eid ) );

	// Add to Calendar URLs
	$end_date_meta = get_post_meta( $eid, '_EventEndDate', true ); // stored as 'Y-m-d H:i:s' local time
	$end_ts        = $end_date_meta ? (int) strtotime( $end_date_meta ) : $start_ts + 7200;
	$subtitle      = tclas_event_subtitle( $eid );
	$cal_title     = rawurlencode( tclas_event_full_title( $eid ) );
	$cal_location  = rawurlencode( trim( implode( ', ', array_filter( [ $venue_name, $venue_addr, $venue_city ] ) ) ) );
	$cal_details   = rawurlencode( wp_strip_all_tags( get_the_excerpt( $eid ) ) );
	$gc_dates      = date( 'Ymd', $start_ts ) . 'T' . date( 'His', $start_ts )
	               . '/' . date( 'Ymd', $end_ts ) . 'T' . date( 'His', $end_ts );
	$url_gcal      = 'https://calendar.google.com/calendar/r/eventedit?text=' . $cal_title
	               . '&dates=' . $gc_dates
	               . '&details=' . $cal_details
	               . '&location=' . $cal_location;
	$url_ical      = add_query_arg( 'ical', '1', get_permalink( $eid ) );
	$url_outlook   = 'https://outlook.live.com/calendar/0/deeplink/compose?subject=' . $cal_title
	               . '&startdt=' . rawurlencode( date( 'Y-m-d\TH:i:s', $start_ts ) )
	               . '&enddt=' . rawurlencode( date( 'Y-m-d\TH:i:s', $end_ts ) )
	               . '&body=' . $cal_details
	               . '&location=' . $cal_location;

	// Icons
	$icon_cal   = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
	$icon_clock = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
	$icon_pin   = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
	$icon_lock  = '<svg aria-hidden="true" focusable="false" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';

	// ── Event JSON-LD structured data ─────────────────────────────────────
	$start_date_meta = get_post_meta( $eid, '_EventStartDate', true );
	$end_date_full   = $end_date_meta ?: $start_date_meta;
	$jsonld = [
		'@context'    => 'https://schema.org',
		'@type'       => 'Event',
		'name'        => tclas_event_full_title( $eid ),
		'startDate'   => $start_date_meta ? date( 'c', strtotime( $start_date_meta ) ) : '',
		'endDate'     => $end_date_full ? date( 'c', strtotime( $end_date_full ) ) : '',
		'description' => wp_strip_all_tags( get_the_excerpt( $eid ) ),
		'url'         => get_permalink( $eid ),
		'organizer'   => [
			'@type' => 'Organization',
			'name'  => 'TCLAS — Twin Cities Luxembourg American Society',
			'url'   => home_url( '/' ),
		],
	];
	if ( $venue_name ) {
		$jsonld['location'] = [
			'@type'   => 'Place',
			'name'    => $venue_name,
			'address' => [
				'@type'           => 'PostalAddress',
				'streetAddress'   => $venue_addr,
				'addressLocality' => $venue_city,
				'addressRegion'   => $venue_state ?: 'MN',
				'addressCountry'  => $venue_country ?: 'US',
			],
		];
	}
	if ( $thumb_id ) {
		$jsonld['image'] = wp_get_attachment_url( $thumb_id );
	}
	if ( $reg_url ) {
		$jsonld['eventAttendanceMode'] = 'https://schema.org/OfflineEventAttendanceMode';
	}
	?>
	<script type="application/ld+json"><?php echo wp_json_encode( $jsonld, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ); ?></script>

<div class="tclas-page-header">
	<div class="container-tclas">
		<nav class="tclas-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'tclas' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'tclas' ); ?></a>
			<span class="tclas-breadcrumb__sep" aria-hidden="true">›</span>
			<a href="<?php echo esc_url( $events_url ); ?>"><?php esc_html_e( 'Events', 'tclas' ); ?></a>
			<span class="tclas-breadcrumb__sep" aria-hidden="true">›</span>
			<span class="tclas-breadcrumb__current" aria-current="page"><?php echo esc_html( get_the_title( $eid ) ); ?></span>
		</nav>
		<div class="tclas-event-header__row">
			<h1 class="tclas-page-header__title"><?php echo esc_html( get_the_title( $eid ) ); ?></h1>
		</div>
		<?php if ( $subtitle ) : ?>
			<p class="tclas-event-header__subtitle"><?php echo esc_html( $subtitle ); ?></p>
		<?php endif; ?>
	</div>
</div>

<div class="tclas-event-body">
	<div class="container-tclas">
		<div class="tclas-event-layout">

			<aside class="tclas-event-sidebar" aria-label="<?php esc_attr_e( 'Event details', 'tclas' ); ?>">
				<?php if ( $reg_url && ! $loc_hidden ) : ?>
					<a
						href="<?php echo esc_url( $reg_url ); ?>"
						class="btn btn-primary tclas-event-register-link"
						target="_blank"
						rel="noopener noreferrer"
					>
						<?php echo esc_html( tclas_registration_label( $eid ) ); ?> &#8594;
					</a>
				<?php endif; ?>

				<ul class="tclas-event-meta">
					<li>
						<?php echo $icon_cal; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $date_str ); ?></span>
					</li>
					<?php if ( $time_str ) : ?>
					<li>
						<?php echo $icon_clock; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $time_str ); ?></span>
					</li>
					<?php endif; ?>
					<?php if ( $venue_name ) : ?>
					<li class="tclas-event-meta__venue">
						<?php echo $icon_pin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<address>
							<strong><?php echo esc_html( $venue_name ); ?></strong>
							<?php if ( $venue_addr ) : ?>
								<span><?php echo esc_html( $venue_addr ); ?></span>
							<?php endif; ?>
							<?php
							$city_line = $venue_city;
							if ( $show_state ) {
								$city_line .= ', ' . $venue_state;
							}
							if ( $show_country ) {
								$city_line .= $city_line ? ', ' . $venue_country : $venue_country;
							}
							if ( $city_line ) : ?>
								<span><?php echo esc_html( $city_line ); ?></span>
							<?php endif; ?>
						</address>
					</li>
					<?php elseif ( $loc_hidden ) : ?>
					<li class="tclas-event-meta__venue">
						<?php echo $icon_pin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<address>
							<strong><?php esc_html_e( 'Members-only location', 'tclas' ); ?></strong>
							<span><?php esc_html_e( 'Shared with members after log in', 'tclas' ); ?></span>
						</address>
					</li>
					<?php endif; ?>
				</ul>

			<div class="tclas-event-atc">
				<p class="tclas-event-atc__label"><?php esc_html_e( 'Add to calendar', 'tclas' ); ?></p>
				<div class="tclas-event-atc__links">
					<a href="<?php echo esc_url( $url_gcal ); ?>" target="_blank" rel="noopener noreferrer" class="tclas-event-atc__link">
						<?php esc_html_e( 'Google Calendar', 'tclas' ); ?>
					</a>
					<a href="<?php echo esc_url( $url_ical ); ?>" class="tclas-event-atc__link">
						<?php esc_html_e( 'iCal / Apple Calendar', 'tclas' ); ?>
					</a>
					<a href="<?php echo esc_url( $url_outlook ); ?>" target="_blank" rel="noopener noreferrer" class="tclas-event-atc__link">
						<?php esc_html_e( 'Outlook', 'tclas' ); ?>
					</a>
				</div>
			</div>
			</aside>

			<div class="tclas-event-main">
				<?php if ( $thumb_id ) : ?>
					<figure class="tclas-event-image">
						<?php
						// Prefer the media library's own alt text; fall back to empty
						// (decorative) rather than repeating the event title, which is
						// already the adjacent H1.
						$thumb_alt = trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) );
						echo get_the_post_thumbnail( $eid, 'large', [ 'class' => 'tclas-event-image__img', 'loading' => 'eager', 'alt' => $thumb_alt ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
						<?php if ( $caption ) : ?>
							<figcaption class="tclas-event-image__caption"><?php echo esc_html( $caption ); ?></figcaption>
						<?php endif; ?>
					</figure>
				<?php endif; ?>

				<?php if ( $members_only ) : ?>
					<div class="tclas-event-members-notice">
						<?php echo $icon_lock; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php esc_html_e( 'Members only', 'tclas' ); ?></span>
					</div>
					<?php if ( $loc_hidden ) : ?>
					<div class="tclas-event-members-gate">
						<p>
							<?php
							if ( $reg_url ) {
								esc_html_e( 'This event is for TCLAS members. Log in to see the location and register — or join us and come along.', 'tclas' );
							} else {
								esc_html_e( 'This event is for TCLAS members. Log in to see the location — or join us and come along.', 'tclas' );
							}
							?>
						</p>
						<div class="tclas-event-members-gate__actions">
							<a href="<?php echo esc_url( wp_login_url( get_permalink( $eid ) ) ); ?>" class="btn btn-outline-ardoise">
								<?php esc_html_e( 'Member log in', 'tclas' ); ?>
							</a>
							<a href="<?php echo esc_url( home_url( '/join/' ) ); ?>" class="btn btn-primary">
								<?php esc_html_e( 'Become a member', 'tclas' ); ?>
							</a>
						</div>
					</div>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( $tclas_tickets_view && is_user_logged_in() ) : ?>
					<div class="tclas-event-rsvp tclas-event-my-rsvp">
						<?php include Tribe__Tickets__Templates::get_template_hierarchy( 'tickets/orders.php' ); ?>
						<p class="tclas-event-my-rsvp__back">
							<a href="<?php echo esc_url( get_permalink( $eid ) ); ?>">&larr; <?php esc_html_e( 'Back to the event', 'tclas' ); ?></a>
						</p>
					</div>
				<?php else : ?>

				<div class="tclas-event-description">
					<?php echo $description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>

				<?php
				// Members' information (livestream link etc.): shown to members,
				// a log-in prompt for everyone else. Skipped when the location
				// gate above already asked a non-member to log in.
				if ( function_exists( 'tclas_render_event_members_info' ) ) {
					tclas_render_event_members_info( $eid, $loc_hidden );
				}
				?>

				<?php
				// Event Tickets prints its RSVP/ticket form on this action; this
				// custom template bypasses TEC's single-event view, so fire it
				// here. Gated two ways: PMPro page restriction (fully private
				// events) and the _tclas_members_only teaser flag (public page,
				// members-only registration).
				$rsvp_allowed = ( ! function_exists( 'pmpro_has_membership_access' ) || pmpro_has_membership_access( $eid ) )
					&& ( ! $members_only || ( function_exists( 'tclas_is_member' ) && tclas_is_member() ) );
				?>
				<?php if ( $rsvp_allowed ) : ?>
					<div class="tclas-event-rsvp">
						<?php do_action( 'tribe_events_single_event_after_the_meta' ); ?>
					</div>
				<?php elseif ( $members_only ) : ?>
					<div class="tclas-event-members-gate tclas-event-rsvp-gate">
						<p><?php esc_html_e( 'Registration is free — and just for TCLAS members. Join us to grab a spot.', 'tclas' ); ?></p>
						<div class="tclas-event-members-gate__actions">
							<a href="<?php echo esc_url( wp_login_url( get_permalink( $eid ) ) ); ?>" class="btn btn-outline-ardoise">
								<?php esc_html_e( 'Member log in', 'tclas' ); ?>
							</a>
							<a href="<?php echo esc_url( home_url( '/join/' ) ); ?>" class="btn btn-primary">
								<?php esc_html_e( 'Become a member', 'tclas' ); ?>
							</a>
						</div>
					</div>
				<?php endif; ?>

				<?php endif; // end tickets view / normal view ?>
			</div>

		</div>
	</div>
</div>

<?php
// ── Events archive page ────────────────────────────────────────────────────
else :
?>

<div class="tclas-page-header">
	<div class="container-tclas">
		<?php tclas_breadcrumb( __( 'Events', 'tclas' ) ); ?>
		<h1 class="tclas-page-header__title"><?php esc_html_e( 'Events', 'tclas' ); ?></h1>
	</div>
</div>

<?php if ( $featured ) :
	$f_id       = $featured->ID;
	$f_title    = get_the_title( $f_id );
	$f_subtitle = tclas_event_subtitle( $f_id );
	$f_start    = tribe_get_start_date( $f_id, false, 'U' );
	$f_date     = date_i18n( 'l, F j, Y', $f_start );
	$f_time     = tribe_get_start_time( $f_id );
	$f_end_time = tribe_get_end_time( $f_id );
	$f_time_str = $f_time . ( $f_end_time ? '–' . $f_end_time : '' );
	$f_loc_hidden = function_exists( 'tclas_event_location_hidden' ) && tclas_event_location_hidden( $f_id );
	$f_venue    = $f_loc_hidden ? '' : tribe_get_venue( $f_id );
	$f_excerpt  = get_the_excerpt( $f_id );
	$f_img      = get_the_post_thumbnail_url( $f_id, 'large' );
	$f_reg_url  = get_post_meta( $f_id, '_tclas_registration_url', true );
	$f_link     = ( $f_reg_url && ! $f_loc_hidden ) ? $f_reg_url : get_permalink( $f_id );
	$f_external = (bool) $f_reg_url && ! $f_loc_hidden;

	$icon_cal   = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
	$icon_clock = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
	$icon_pin   = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
?>
<section class="tclas-featured-event" aria-label="<?php esc_attr_e( 'Featured event', 'tclas' ); ?>">
	<div class="container-tclas">
		<div class="tclas-featured-event__card">

			<div class="tclas-featured-event__image">
				<?php if ( $f_img ) : ?>
					<img src="<?php echo esc_url( $f_img ); ?>" alt="">
				<?php else : ?>
					<div class="tclas-featured-event__image-placeholder" aria-hidden="true"></div>
				<?php endif; ?>
				<span class="tclas-featured-event__badge"><?php esc_html_e( 'Featured event', 'tclas' ); ?></span>
			</div>

			<div class="tclas-featured-event__body">
				<h2 class="tclas-featured-event__title">
					<a href="<?php echo esc_url( get_permalink( $f_id ) ); ?>"><?php echo esc_html( $f_title ); ?></a>
				</h2>
				<?php if ( $f_subtitle ) : ?>
					<p class="tclas-featured-event__subtitle"><?php echo esc_html( $f_subtitle ); ?></p>
				<?php endif; ?>

				<?php if ( $f_excerpt ) : ?>
					<p class="tclas-featured-event__excerpt"><?php echo esc_html( wp_trim_words( $f_excerpt, 30 ) ); ?></p>
				<?php endif; ?>

				<div class="tclas-featured-event__meta">
					<div class="tclas-featured-event__meta-row">
						<?php echo $icon_cal; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $f_date ); ?></span>
					</div>
					<?php if ( $f_time_str ) : ?>
					<div class="tclas-featured-event__meta-row">
						<?php echo $icon_clock; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $f_time_str ); ?></span>
					</div>
					<?php endif; ?>
					<?php if ( $f_venue ) : ?>
					<div class="tclas-featured-event__meta-row">
						<?php echo $icon_pin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $f_venue ); ?></span>
					</div>
					<?php endif; ?>
				</div>

				<a
					href="<?php echo esc_url( $f_link ); ?>"
					class="btn btn-primary"
					<?php if ( $f_external ) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
				>
					<?php echo $f_external ? esc_html( tclas_registration_label( $f_id ) ) : esc_html__( 'View event details', 'tclas' ); ?>
				</a>
			</div>

		</div>
	</div>
</section>
<?php endif; ?>

<?php
// ── Upcoming events grid ───────────────────────────────────────────────────
$_upcoming = function_exists( 'tclas_get_upcoming_events' ) ? tclas_get_upcoming_events( 9 ) : [];

// Exclude the featured event so it doesn't appear twice.
if ( $featured ) {
	$_featured_id = $featured->ID;
	$_upcoming    = array_filter( $_upcoming, fn( $e ) => $e->ID !== $_featured_id );
}
?>
<section class="tclas-events-upcoming" aria-labelledby="events-upcoming-heading">
	<div class="container-tclas">
		<span class="tclas-eyebrow"><?php esc_html_e( 'On the calendar', 'tclas' ); ?></span>
		<h2 id="events-upcoming-heading"><?php esc_html_e( 'Upcoming Events', 'tclas' ); ?></h2>

		<?php if ( $_upcoming ) : ?>
		<div class="tclas-event-grid">
			<?php foreach ( $_upcoming as $_ev ) :
				if ( function_exists( 'tclas_render_event_card' ) ) {
					tclas_render_event_card( $_ev );
				}
			endforeach; ?>
		</div>
		<?php else : ?>
			<?php if ( function_exists( 'tclas_render_events_empty' ) ) { tclas_render_events_empty(); } ?>
		<?php endif; ?>
	</div>
</section>

<?php
// ── Past events grid ───────────────────────────────────────────────────────
$_past = function_exists( 'tclas_get_past_events' ) ? tclas_get_past_events( 6 ) : [];
if ( $_past ) :
?>
<section class="tclas-events-past" aria-labelledby="events-past-heading">
	<div class="container-tclas">
		<span class="tclas-eyebrow"><?php esc_html_e( 'Archive', 'tclas' ); ?></span>
		<h2 id="events-past-heading"><?php esc_html_e( 'Past Events', 'tclas' ); ?></h2>

		<div class="tclas-event-grid tclas-event-grid--past">
			<?php foreach ( $_past as $_ev ) :
				if ( function_exists( 'tclas_render_event_card' ) ) {
					tclas_render_event_card( $_ev );
				}
			endforeach; ?>
		</div>
	</div>
</section>
<?php endif; ?>

<?php endif; ?>

<?php
get_footer();
