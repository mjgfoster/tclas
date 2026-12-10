<?php
/**
 * The Events Calendar integration
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Return upcoming events as an array of simplified objects.
 *
 * @param int $limit  Number of events to return.
 */
function tclas_get_upcoming_events( int $limit = 3 ): array {
	if ( ! class_exists( 'Tribe__Events__Main' ) ) {
		return [];
	}

	$events = tribe_get_events( [
		'posts_per_page' => $limit,
		'start_date'     => wp_date( 'Y-m-d' ),
		'orderby'        => 'event_date',
		'order'          => 'ASC',
	] );

	return is_array( $events ) ? $events : [];
}

/**
 * An event's optional subtitle ("A Conversation with …"), or ''.
 *
 * Shown under the title on the event page and event cards. Places with room
 * for only one line (browser tab, search results, calendar exports) use
 * tclas_event_full_title() instead. Emails keep the short title.
 */
function tclas_event_subtitle( int $event_id ): string {
	return trim( (string) get_post_meta( $event_id, '_tclas_event_subtitle', true ) );
}

/**
 * "Title: Subtitle" when a subtitle is set, otherwise the plain title.
 * Returns plain text (entities decoded); escape at output.
 */
function tclas_event_full_title( int $event_id ): string {
	$title    = html_entity_decode( get_the_title( $event_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$subtitle = tclas_event_subtitle( $event_id );
	if ( '' === $subtitle ) {
		return $title;
	}
	// A title already ending in punctuation ("Who Were They?") gets no colon.
	return preg_match( '/[:?!.]$/u', $title ) ? $title . ' ' . $subtitle : $title . ': ' . $subtitle;
}

/**
 * Should this event's venue/location be hidden from the current viewer?
 *
 * Members-only events share their location with members (and admins) only.
 * Consulted by the event cards, the single-event template, calendar links,
 * JSON-LD, the TEC REST API, and iCal exports.
 */
function tclas_event_location_hidden( int $event_id ): bool {
	if ( ! get_post_meta( $event_id, '_tclas_members_only', true ) ) {
		return false;
	}
	return ! ( function_exists( 'tclas_is_member' ) && tclas_is_member() );
}

/**
 * Render a single event card.
 *
 * @param WP_Post $event  TEC event post object.
 */
function tclas_render_event_card( WP_Post $event ): void {
	$start    = tribe_get_start_date( $event->ID, false, 'U' );
	$date_str = date_i18n( 'l, F j', $start );
	$time_str = tribe_get_start_time( $event->ID );
	$venue    = tclas_event_location_hidden( $event->ID ) ? '' : tribe_get_venue( $event->ID );
	$permalink = get_permalink( $event->ID );
	$title    = get_the_title( $event->ID );
	$subtitle = tclas_event_subtitle( $event->ID );
	$members  = get_post_meta( $event->ID, '_tclas_members_only', true );
	$excerpt  = get_the_excerpt( $event->ID );

	// Build a clean, human-readable accessible name for the whole-card link so
	// screen readers announce "Title — date — time — venue" instead of the raw
	// concatenation of every nested node.
	$label_parts = [ tclas_event_full_title( $event->ID ), $date_str ];
	if ( $time_str ) { $label_parts[] = $time_str; }
	if ( $venue )    { $label_parts[] = $venue; }
	if ( $members )  { $label_parts[] = __( 'Members only', 'tclas' ); }
	$card_label = implode( ' — ', $label_parts );

	// Inline SVG icons — avoids external icon library dependency
	$icon_cal   = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
	$icon_clock = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
	$icon_pin   = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
	$icon_lock  = '<svg aria-hidden="true" focusable="false" width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
	?>
	<a href="<?php echo esc_url( $permalink ); ?>" class="tclas-event-card" aria-label="<?php echo esc_attr( $card_label ); ?>">
		<article>
			<div class="tclas-event-card__image">
				<?php if ( has_post_thumbnail( $event->ID ) ) : ?>
					<?php echo get_the_post_thumbnail( $event->ID, 'medium_large' ); ?>
				<?php else : ?>
					<div class="tclas-event-card__image-placeholder" aria-hidden="true">
						<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
					</div>
				<?php endif; ?>
			</div>

			<div class="tclas-event-card__content">
				<time class="sr-only" datetime="<?php echo esc_attr( wp_date( 'Y-m-d', $start ) ); ?>">
					<?php echo esc_html( $date_str ); ?>
				</time>

				<h3 class="tclas-event-card__title"><?php echo esc_html( $title ); ?></h3>
				<?php if ( $subtitle ) : ?>
					<p class="tclas-event-card__subtitle"><?php echo esc_html( $subtitle ); ?></p>
				<?php endif; ?>

				<?php if ( $excerpt ) : ?>
					<p class="tclas-event-card__excerpt"><?php echo esc_html( wp_trim_words( $excerpt, 20 ) ); ?></p>
				<?php endif; ?>

				<div class="tclas-event-card__meta">
					<div class="tclas-event-card__meta-row">
						<span class="tclas-event-card__meta-icon"><?php echo $icon_cal; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span><?php echo esc_html( $date_str ); ?></span>
					</div>
					<?php if ( $time_str ) : ?>
						<div class="tclas-event-card__meta-row">
							<span class="tclas-event-card__meta-icon"><?php echo $icon_clock; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<span><?php echo esc_html( $time_str ); ?></span>
						</div>
					<?php endif; ?>
					<?php if ( $venue ) : ?>
						<div class="tclas-event-card__meta-row">
							<span class="tclas-event-card__meta-icon"><?php echo $icon_pin; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<span><?php echo esc_html( $venue ); ?></span>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( $members ) : ?>
					<div class="tclas-event-card__members-badge">
						<?php echo $icon_lock; // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<span><?php esc_html_e( 'Members only', 'tclas' ); ?></span>
					</div>
				<?php endif; ?>
			</div>
		</article>
	</a>
	<?php
}

// ── Event settings meta box ────────────────────────────────────────────────

/**
 * Button text choices for an event's external registration link.
 */
function tclas_registration_labels(): array {
	return [
		'register' => __( 'Register now', 'tclas' ),
		'tickets'  => __( 'Get tickets', 'tclas' ),
	];
}

/**
 * The button text an event's external registration link should use.
 */
function tclas_registration_label( int $event_id ): string {
	$labels = tclas_registration_labels();
	$key    = get_post_meta( $event_id, '_tclas_registration_label', true );
	return $labels[ $key ] ?? $labels['register'];
}

/**
 * Register the "TCLAS Event Settings" meta box on TEC event edit screens.
 * Covers: featured event flag, members-only flag, external registration URL.
 */
function tclas_events_meta_box_register(): void {
	if ( ! class_exists( 'Tribe__Events__Main' ) ) {
		return;
	}
	add_meta_box(
		'tclas_event_settings',
		__( 'TCLAS Event Settings', 'tclas' ),
		'tclas_events_meta_box_render',
		Tribe__Events__Main::POSTTYPE,
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'tclas_events_meta_box_register' );

/**
 * "Members' information" editor box on event edit screens: livestream links,
 * door codes, anything only members should see. Stored in the protected meta
 * key _tclas_members_info, so it never reaches the REST API, feeds, iCal,
 * search or the excerpt. Saved by tclas_events_meta_box_save().
 */
function tclas_events_members_info_box_register(): void {
	if ( ! class_exists( 'Tribe__Events__Main' ) ) {
		return;
	}
	add_meta_box(
		'tclas_event_members_info',
		__( "Members' information", 'tclas' ),
		'tclas_events_members_info_box_render',
		Tribe__Events__Main::POSTTYPE,
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes', 'tclas_events_members_info_box_register' );

/**
 * Render the Members' information editor.
 *
 * @param WP_Post $post  The event post.
 */
function tclas_events_members_info_box_render( WP_Post $post ): void {
	?>
	<p class="description" style="margin:4px 0 10px;">
		<?php esc_html_e( 'Only logged-in members (and admins) see this, below the event description. Everyone else sees a short "log in or join" note instead. Good for livestream links. A YouTube link on its own line becomes an embedded player.', 'tclas' ); ?>
	</p>
	<?php
	wp_editor(
		(string) get_post_meta( $post->ID, '_tclas_members_info', true ),
		'tclas_members_info',
		[
			'textarea_name' => 'tclas_members_info',
			'textarea_rows' => 6,
			'media_buttons' => false,
		]
	);
}

/**
 * Print the Members' information panel on the single event page: the content
 * for members, a log-in/join prompt for everyone else. Prints nothing when
 * the field is empty.
 *
 * @param int  $event_id        Event ID.
 * @param bool $already_gated   True when the page already shows a members
 *                              log-in prompt (members-only location), so a
 *                              second one would be noise.
 */
function tclas_render_event_members_info( int $event_id, bool $already_gated = false ): void {
	$raw = trim( (string) get_post_meta( $event_id, '_tclas_members_info', true ) );
	if ( '' === $raw ) {
		return;
	}

	if ( function_exists( 'tclas_is_member' ) && tclas_is_member() ) {
		// Clean first, then embed: oEmbed adds iframes that kses would strip.
		$html = wp_kses_post( $raw );
		if ( isset( $GLOBALS['wp_embed'] ) ) {
			$html = $GLOBALS['wp_embed']->autoembed( $html );
		}
		$html = wpautop( do_shortcode( $html ) );
		$icon = '<svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
		?>
		<section class="tclas-event-members-info" aria-labelledby="tclas-members-info-label">
			<p class="tclas-event-members-info__label" id="tclas-members-info-label">
				<?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php esc_html_e( 'Just for TCLAS members', 'tclas' ); ?>
			</p>
			<div class="tclas-event-members-info__body">
				<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses'd, then oEmbed ?>
			</div>
		</section>
		<?php
		return;
	}

	if ( $already_gated ) {
		return;
	}
	?>
	<div class="tclas-event-members-gate">
		<p><?php esc_html_e( 'TCLAS members will find more details here, like how to join online. Log in to see them, or become a member.', 'tclas' ); ?></p>
		<div class="tclas-event-members-gate__actions">
			<?php if ( ! is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( wp_login_url( get_permalink( $event_id ) ) ); ?>" class="btn btn-outline-ardoise">
					<?php esc_html_e( 'Member log in', 'tclas' ); ?>
				</a>
			<?php endif; ?>
			<a href="<?php echo esc_url( home_url( '/join/' ) ); ?>" class="btn btn-primary">
				<?php esc_html_e( 'Become a member', 'tclas' ); ?>
			</a>
		</div>
	</div>
	<?php
}

/**
 * Subtitle field, directly under the event title on the edit screen (classic
 * editor). Saved by tclas_events_meta_box_save(), which shares the form and
 * the meta box's nonce.
 *
 * @param WP_Post $post  The post being edited.
 */
function tclas_events_subtitle_field( WP_Post $post ): void {
	if ( ! class_exists( 'Tribe__Events__Main' ) || Tribe__Events__Main::POSTTYPE !== $post->post_type ) {
		return;
	}
	?>
	<div style="margin:12px 0 4px;">
		<label for="tclas_event_subtitle" class="screen-reader-text"><?php esc_html_e( 'Subtitle', 'tclas' ); ?></label>
		<input
			type="text"
			id="tclas_event_subtitle"
			name="tclas_event_subtitle"
			value="<?php echo esc_attr( tclas_event_subtitle( $post->ID ) ); ?>"
			placeholder="<?php esc_attr_e( 'Subtitle (optional), e.g. A Conversation with Darcy Theisen', 'tclas' ); ?>"
			style="width:100%;box-sizing:border-box;font-size:1.2em;padding:4px 8px;"
		>
		<p class="description" style="margin-top:4px;">
			<?php esc_html_e( 'Shown under the title on the event page and event cards. The browser tab, search results and calendar downloads show "Title: Subtitle". Emails use the title only.', 'tclas' ); ?>
		</p>
	</div>
	<?php
}
add_action( 'edit_form_after_title', 'tclas_events_subtitle_field' );

/**
 * Render the TCLAS Event Settings meta box.
 *
 * @param WP_Post $post  The event post.
 */
function tclas_events_meta_box_render( WP_Post $post ): void {
	wp_nonce_field( 'tclas_event_settings', 'tclas_event_settings_nonce' );
	$featured     = (bool) get_post_meta( $post->ID, '_tclas_featured_event', true );
	$members_only = (bool) get_post_meta( $post->ID, '_tclas_members_only', true );
	$reg_url      = esc_url( get_post_meta( $post->ID, '_tclas_registration_url', true ) );
	$reg_label    = get_post_meta( $post->ID, '_tclas_registration_label', true ) ?: 'register';
	?>
	<p style="margin:0 0 10px;font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#50575e;">
		<?php esc_html_e( 'Display', 'tclas' ); ?>
	</p>

	<label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:6px;">
		<input type="checkbox" name="tclas_featured_event" value="1" <?php checked( $featured ); ?>>
		<?php esc_html_e( 'Featured event', 'tclas' ); ?>
	</label>
	<p class="description" style="margin:0 0 12px 24px;">
		<?php esc_html_e( 'Highlights this event in the hero at the top of the Events page. One at a time.', 'tclas' ); ?>
	</p>

	<label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:6px;">
		<input type="checkbox" name="tclas_members_only" value="1" <?php checked( $members_only ); ?>>
		<?php esc_html_e( 'Members only', 'tclas' ); ?>
	</label>
	<p class="description" style="margin:0 0 16px 24px;">
		<?php esc_html_e( 'Shows a "Members only" badge on the event card.', 'tclas' ); ?>
	</p>

	<p style="margin:0 0 6px;font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#50575e;">
		<?php esc_html_e( 'Registration', 'tclas' ); ?>
	</p>
	<input
		type="url"
		name="tclas_registration_url"
		value="<?php echo esc_attr( $reg_url ); ?>"
		placeholder="https://"
		style="width:100%;box-sizing:border-box;"
	>
	<p class="description" style="margin-top:5px;">
		<?php esc_html_e( 'External registration link (Eventbrite, Google Forms, etc.). Leave blank to link to this event page.', 'tclas' ); ?>
	</p>

	<label for="tclas_registration_label" style="display:block;margin:10px 0 4px;">
		<?php esc_html_e( 'Button text', 'tclas' ); ?>
	</label>
	<select name="tclas_registration_label" id="tclas_registration_label">
		<?php foreach ( tclas_registration_labels() as $key => $text ) : ?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $reg_label, $key ); ?>><?php echo esc_html( $text ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

/**
 * Save TCLAS event settings when the event is saved.
 *
 * @param int $post_id  The event post ID.
 */
function tclas_events_meta_box_save( int $post_id ): void {
	if (
		! isset( $_POST['tclas_event_settings_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tclas_event_settings_nonce'] ) ), 'tclas_event_settings' )
	) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Featured event
	if ( ! empty( $_POST['tclas_featured_event'] ) ) {
		update_post_meta( $post_id, '_tclas_featured_event', '1' );
	} else {
		delete_post_meta( $post_id, '_tclas_featured_event' );
	}

	// Subtitle
	if ( isset( $_POST['tclas_event_subtitle'] ) ) {
		$subtitle = sanitize_text_field( wp_unslash( $_POST['tclas_event_subtitle'] ) );
		if ( '' !== $subtitle ) {
			update_post_meta( $post_id, '_tclas_event_subtitle', wp_slash( $subtitle ) );
		} else {
			delete_post_meta( $post_id, '_tclas_event_subtitle' );
		}
	}

	// Members' information (rich text). Only touched when the editor was on
	// the form, so other save paths can't wipe it.
	if ( isset( $_POST['tclas_members_info'] ) ) {
		$info = trim( wp_kses_post( wp_unslash( $_POST['tclas_members_info'] ) ) );
		if ( '' !== $info ) {
			update_post_meta( $post_id, '_tclas_members_info', wp_slash( $info ) );
		} else {
			delete_post_meta( $post_id, '_tclas_members_info' );
		}
	}

	// Members only
	if ( ! empty( $_POST['tclas_members_only'] ) ) {
		update_post_meta( $post_id, '_tclas_members_only', '1' );
	} else {
		delete_post_meta( $post_id, '_tclas_members_only' );
	}

	// Registration URL
	$reg_url = isset( $_POST['tclas_registration_url'] )
		? esc_url_raw( wp_unslash( $_POST['tclas_registration_url'] ) )
		: '';
	if ( $reg_url ) {
		update_post_meta( $post_id, '_tclas_registration_url', $reg_url );
	} else {
		delete_post_meta( $post_id, '_tclas_registration_url' );
	}

	// Button text — "register" is the default, so it isn't stored.
	$reg_label = isset( $_POST['tclas_registration_label'] )
		? sanitize_key( wp_unslash( $_POST['tclas_registration_label'] ) )
		: '';
	if ( $reg_label && 'register' !== $reg_label && isset( tclas_registration_labels()[ $reg_label ] ) ) {
		update_post_meta( $post_id, '_tclas_registration_label', $reg_label );
	} else {
		delete_post_meta( $post_id, '_tclas_registration_label' );
	}
}
add_action( 'save_post', 'tclas_events_meta_box_save' );

// ── Featured event helper ──────────────────────────────────────────────────

/**
 * Return the current featured upcoming event, or null if none is set.
 */
function tclas_get_featured_event(): ?WP_Post {
	if ( ! class_exists( 'Tribe__Events__Main' ) ) {
		return null;
	}

	$events = tribe_get_events( [
		'posts_per_page' => 1,
		'start_date'     => wp_date( 'Y-m-d' ),
		'orderby'        => 'event_date',
		'order'          => 'ASC',
		'meta_key'       => '_tclas_featured_event',
		'meta_value'     => '1',
	] );

	return ( is_array( $events ) && ! empty( $events ) ) ? $events[0] : null;
}

// ── Members-only badge in TEC list view ───────────────────────────────────

/**
 * Inject a "Members only" badge after the event title in TEC's list view.
 */
add_action( 'tribe_template_after_include', function ( $file, $name, $template ): void {
	// TEC may pass $name as an array of path segments or as a string.
	$name_str = is_array( $name ) ? implode( '/', $name ) : (string) $name;
	if ( 'v2/list/event/title' !== $name_str ) {
		return;
	}

	$event = $template->get( 'event' );
	if ( ! $event instanceof WP_Post ) {
		return;
	}

	if ( ! get_post_meta( $event->ID, '_tclas_members_only', true ) ) {
		return;
	}

	$icon = '<svg aria-hidden="true" focusable="false" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
	echo '<div class="tclas-tec-members-badge">' . $icon . '<span>' . esc_html__( 'Members only', 'tclas' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 10, 3 );

/**
 * Return past events as an array of post objects, newest first.
 *
 * @param int $limit  Number of events to return.
 */
function tclas_get_past_events( int $limit = 6 ): array {
	if ( ! class_exists( 'Tribe__Events__Main' ) ) {
		return [];
	}

	$today = current_time( 'Y-m-d H:i:s' );

	$query = new WP_Query( [
		'post_type'      => Tribe__Events__Main::POSTTYPE,
		'posts_per_page' => $limit,
		'post_status'    => 'publish',
		'orderby'        => 'meta_value',
		'meta_key'       => '_EventStartDate',
		'order'          => 'DESC',
		'meta_query'     => [
			[
				'key'     => '_EventEndDate',
				'value'   => $today,
				'compare' => '<',
				'type'    => 'DATETIME',
			],
		],
		'no_found_rows'  => true,
	] );

	return $query->posts;
}

/**
 * Render the events empty state.
 */
// ── AP-style date/time formatting ─────────────────────────────────────────────

/**
 * Adjust TEC date/time display to AP style.
 * Changes "@ 6:30 pm" to "at 6:30 p.m."
 */
function tclas_tec_ap_style_time( string $text ): string {
	$text = str_replace( '@ ', 'at ', $text );
	$text = preg_replace( '/\bam\b/i', 'a.m.', $text );
	$text = preg_replace( '/\bpm\b/i', 'p.m.', $text );
	return $text;
}
add_filter( 'tribe_events_event_schedule_details', 'tclas_tec_ap_style_time', 20 );
add_filter( 'tribe_get_start_time',               'tclas_tec_ap_style_time', 20 );
add_filter( 'tribe_get_end_time',                 'tclas_tec_ap_style_time', 20 );

// ── Events archive document title ─────────────────────────────────────────────

/**
 * Whether the current request is a TEC events archive/list view (not a single
 * event). Used to scope the title override below.
 */
function tclas_is_events_archive(): bool {
	if ( ! class_exists( 'Tribe__Events__Main' ) || is_singular() ) {
		return false;
	}
	if ( function_exists( 'tribe_is_event_query' ) && tribe_is_event_query() ) {
		return true;
	}
	return is_post_type_archive( Tribe__Events__Main::POSTTYPE );
}

/**
 * Give the events archive a clean <title> ("Events - Site") instead of TEC's
 * default "Archives: Events" prefix, which shows verbatim in browser tabs and
 * shared links.
 *
 * @param array $parts  wp_get_document_title() parts.
 */
function tclas_events_document_title( array $parts ): array {
	if ( tclas_is_events_archive() ) {
		$parts['title'] = __( 'Events', 'tclas' );
	} elseif ( is_singular( 'tribe_events' ) ) {
		// Single event: "Title: Subtitle" so the full name shows in the tab.
		$parts['title'] = tclas_event_full_title( get_queried_object_id() );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'tclas_events_document_title', 20 );

/**
 * Override the events-archive title in The SEO Framework, which generates its
 * own <title> and og:title and bypasses document_title_parts. Returning the
 * bare title lets TSF apply its own branding (" - Site Name"). A null $args
 * means TSF is generating for the current query, where conditional tags work.
 *
 * @param string     $title  The generated title.
 * @param array|null $args   TSF query args; null for the current query.
 */
function tclas_events_tsf_title( $title, $args ) {
	if ( ! isset( $args ) && tclas_is_events_archive() ) {
		return __( 'Events', 'tclas' );
	}
	// Single event with a subtitle: "Title: Subtitle" in <title>, og:title and
	// search results. Only TSF's generated title is touched; a custom SEO title
	// typed into the event's SEO box still wins.
	$event_id = 0;
	if ( ! isset( $args ) ) {
		$event_id = is_singular( 'tribe_events' ) ? get_queried_object_id() : 0;
	} elseif ( ! empty( $args['id'] ) && empty( $args['tax'] ) && empty( $args['taxonomy'] ) && empty( $args['pta'] ) ) {
		$event_id = 'tribe_events' === get_post_type( (int) $args['id'] ) ? (int) $args['id'] : 0;
	}
	if ( $event_id && '' !== tclas_event_subtitle( $event_id ) ) {
		return tclas_event_full_title( $event_id );
	}
	return $title;
}
add_filter( 'the_seo_framework_title_from_generation', 'tclas_events_tsf_title', 10, 2 );

// ── Members-only location gating (REST / iCal / TEC views) ──────────────────

/**
 * Strip venue details from the TEC REST API for hidden-location events.
 * REST requests are effectively anonymous unless cookie+nonce authenticated,
 * so members-only venues must not ride along.
 */
add_filter( 'tribe_rest_event_data', function ( $data, $event ) {
	// TEC passes whatever get_event_data() produced, and that is a WP_Error
	// when it cannot build the event. Array syntax on an object is fatal on
	// PHP 8 — even inside isset() — so the unguarded version turned one
	// unbuildable event into a 500 for the entire
	// /wp-json/tribe/events/v1/events response. This actually happened on
	// 2026-07-13 while an event was being edited. Hand anything that isn't an
	// array straight back and let TEC deal with its own error.
	if ( ! is_array( $data ) ) {
		return $data;
	}

	if ( ! isset( $data['venue'] ) ) {
		return $data;
	}

	$event_id = 0;
	if ( $event instanceof WP_Post ) {
		$event_id = (int) $event->ID;
	} elseif ( is_numeric( $event ) ) {
		$event_id = (int) $event;
	}

	// Fail CLOSED: if the event can't be identified we cannot prove the venue
	// is public, and this filter exists to stop members-only addresses reaching
	// anonymous REST callers. Hiding a venue needlessly is the cheap mistake.
	if ( ! $event_id || tclas_event_location_hidden( $event_id ) ) {
		$data['venue'] = [];
	}

	return $data;
}, 10, 2 );

/**
 * Private venues — a member's home, say — flagged with _tclas_private_venue.
 *
 * The event-level gating above hides a venue *on its event*, but venues are
 * posts in their own right: /tribe/events/v1/venues and /wp/v2/tribe_venue
 * list every venue's name and street address to anonymous callers. (Venues
 * have no front-end pages here — tribe_venue isn't publicly queryable without
 * Events Calendar Pro.) Public places (Wilder Center) don't need this; a
 * private address does. Members and editors still see everything.
 */
function tclas_private_venue_ids(): array {
	// Editors too, so the event editor's venue picker still finds it.
	if ( current_user_can( 'edit_posts' ) || ( function_exists( 'tclas_is_member' ) && tclas_is_member() ) ) {
		return [];
	}
	static $ids = null;
	if ( null === $ids ) {
		// Raw SQL, not get_posts(): this runs inside pre_get_posts, and a
		// WP_Query here would re-enter that hook (suppress_filters doesn't
		// stop it) and recurse until PHP runs out of memory.
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col(
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm
			 JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'tribe_venue'
			 WHERE pm.meta_key = '_tclas_private_venue' AND pm.meta_value = '1'"
		) );
	}
	return $ids;
}

// Drop private venues from venue listings built by REST requests (TEC's venue
// archive and core /wp/v2/tribe_venue both run through WP_Query).
add_action( 'pre_get_posts', function ( WP_Query $query ): void {
	if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
		return;
	}
	if ( ! in_array( 'tribe_venue', (array) $query->get( 'post_type' ), true ) ) {
		return;
	}
	$private = tclas_private_venue_ids();
	if ( $private ) {
		$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), $private ) );
	}
} );

// Single-venue REST requests don't query, so empty the payload instead.
add_filter( 'tribe_rest_venue_data', function ( $data, $venue ) {
	if ( is_array( $data ) && $venue instanceof WP_Post && in_array( $venue->ID, tclas_private_venue_ids(), true ) ) {
		return [ 'id' => $venue->ID ];
	}
	return $data;
}, 9999, 2 );

add_filter( 'rest_prepare_tribe_venue', function ( $response, $post ) {
	if ( in_array( $post->ID, tclas_private_venue_ids(), true ) ) {
		return new WP_REST_Response( [ 'id' => $post->ID ] );
	}
	return $response;
}, 10, 2 );

/**
 * Strip LOCATION/GEO from iCal exports (?ical=1 and feed downloads).
 */
add_filter( 'tribe_ical_feed_item', function ( array $item, WP_Post $event_post ): array {
	if ( tclas_event_location_hidden( $event_post->ID ) ) {
		unset( $item['LOCATION'], $item['GEO'] );
	}
	// Calendar entries get the full "Title: Subtitle" name. iCal text needs
	// backslash, semicolon, comma and newline escaped (RFC 5545 §3.3.11).
	if ( '' !== tclas_event_subtitle( $event_post->ID ) ) {
		$summary         = str_replace( [ '\\', ';', ',', "\n" ], [ '\\\\', '\;', '\,', '\n' ], tclas_event_full_title( $event_post->ID ) );
		$item['SUMMARY'] = 'SUMMARY:' . $summary;
	}
	return $item;
}, 10, 2 );

/**
 * Strip the location from TEC's own JSON-LD output — it prints Event schema
 * (with the full venue address) independently of the theme template, so a
 * template-level fix alone would still hand the address to search engines.
 */
add_filter( 'tribe_json_ld_event_object', function ( $data, $args, $post ) {
	if ( $post instanceof WP_Post && isset( $data->location ) && tclas_event_location_hidden( $post->ID ) ) {
		unset( $data->location );
	}
	if ( $post instanceof WP_Post && is_object( $data ) && '' !== tclas_event_subtitle( $post->ID ) ) {
		$data->name = tclas_event_full_title( $post->ID );
	}
	return $data;
}, 10, 3 );

/**
 * Suppress the venue part in TEC's native v2 views (list/day/month tooltip).
 * The theme's default-template override normally bypasses these views, but
 * they remain reachable via shortcodes/widgets — belt and suspenders.
 */
function tclas_gate_tec_view_venue( $html, $file, $name, $template ) {
	$event = $template->get( 'event' );
	if ( $event instanceof WP_Post && tclas_event_location_hidden( $event->ID ) ) {
		return '';
	}
	return $html;
}
add_filter( 'tribe_template_pre_html:events/v2/list/event/venue', 'tclas_gate_tec_view_venue', 10, 4 );
add_filter( 'tribe_template_pre_html:events/v2/day/event/venue', 'tclas_gate_tec_view_venue', 10, 4 );
add_filter( 'tribe_template_pre_html:events/v2/month/calendar-body/day/calendar-events/calendar-event/tooltip/venue', 'tclas_gate_tec_view_venue', 10, 4 );

/**
 * Render the events empty state.
 */
function tclas_render_events_empty(): void {
	?>
	<div class="tclas-events-empty">
		<span class="tclas-events-empty__ltz">
			<?php echo tclas_ltz( 'Déi nächst Veranstaltung kënnt geschwënn.', 'The next event is coming soon.', false ); ?>
		</span>
		<span class="tclas-events-empty__translation">
			<?php esc_html_e( 'The next event is coming soon.', 'tclas' ); ?>
		</span>
	</div>
	<?php
}

// ── Members' information in RSVP / ticket emails ────────────────────────────

/**
 * Is this ticket-email recipient a member who should get the Members'
 * information? Uses the WordPress user who made the RSVP, falling back to a
 * user with the attendee's email address. Admins count, as on the site.
 *
 * @param array $tickets  The email's attendee rows (Event Tickets format).
 */
function tclas_ticket_email_goes_to_member( array $tickets ): bool {
	$first   = $tickets[0] ?? [];
	$user_id = (int) ( $first['user_id'] ?? 0 );
	if ( ! $user_id && ! empty( $first['holder_email'] ) ) {
		$user    = get_user_by( 'email', (string) $first['holder_email'] );
		$user_id = $user ? (int) $user->ID : 0;
	}
	if ( ! $user_id ) {
		return false;
	}
	if ( user_can( $user_id, 'manage_options' ) ) {
		return true;
	}
	return function_exists( 'tclas_has_active_membership' ) && tclas_has_active_membership( $user_id );
}

/**
 * Add the event's Members' information to Event Tickets' RSVP and ticket
 * emails, after the event description, when the recipient is a member.
 * Non-members get nothing extra (no teaser). Links stay links; a bare
 * YouTube URL becomes a clickable link, since email can't embed video.
 * The "not going" email is a different template and is left alone.
 */
add_action( 'tribe_template_after_include', function ( $file, $name, $template ) {
	if ( 'template-parts/body/post-description' !== implode( '/', (array) $name ) ) {
		return;
	}
	if ( ! $template instanceof Tribe__Template ) {
		return;
	}
	$email = $template->get( 'email' );
	if ( ! ( $email instanceof \TEC\Tickets\Emails\Email\RSVP || $email instanceof \TEC\Tickets\Emails\Email\Ticket ) ) {
		return;
	}
	$post_id = (int) $template->get( 'post_id' );
	$raw     = $post_id ? trim( (string) get_post_meta( $post_id, '_tclas_members_info', true ) ) : '';
	if ( '' === $raw || ! tclas_ticket_email_goes_to_member( (array) $template->get( 'tickets' ) ) ) {
		return;
	}
	$html = wpautop( make_clickable( wp_kses_post( $raw ) ) );
	?>
	<tr>
		<td class="tec-tickets__email-table-content-post-description-container">
			<header class="tec-tickets__email-table-content__section-header">
				<?php esc_html_e( 'Just for TCLAS members', 'tclas' ); ?>
			</header>
			<?php echo wp_kses_post( $html ); ?>
		</td>
	</tr>
	<?php
}, 10, 3 );
