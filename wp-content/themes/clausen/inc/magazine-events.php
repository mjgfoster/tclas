<?php
/**
 * Magazine event listings.
 *
 * [tclas_mag_event event="event-slug" image="123"]Blurb…[/tclas_mag_event]
 *
 * One event as a magazine row: the title as an <h2> across the top, then
 * photo | blurb | details (date, time, place, button) on wide screens,
 * stacked on narrow ones. Date, time, place and link come from the Events
 * Calendar record, so the magazine can't drift from the event page. The
 * photo and blurb are the magazine's own.
 *
 * If the event isn't on the calendar yet, the row still renders from
 * fallback attributes — title, date (YYYY-MM-DD), time, place — without
 * the button.
 *
 * @package clausen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'tclas_mag_event', 'tclas_mag_event_shortcode' );

function tclas_mag_event_shortcode( $atts, $content = '' ): string {
	$a = shortcode_atts( [
		'event' => '', // event slug
		'image' => '', // attachment ID; defaults to the event's featured image
		'title' => '', // fallbacks, used when the event isn't found
		'date'  => '',
		'time'  => '',
		'place' => '',
	], $atts, 'tclas_mag_event' );

	$event = null;
	if ( $a['event'] && class_exists( 'Tribe__Events__Main' ) ) {
		$event = get_page_by_path( sanitize_title( $a['event'] ), OBJECT, Tribe__Events__Main::POSTTYPE );
		if ( $event && 'publish' !== $event->post_status ) {
			$event = null;
		}
	}

	if ( $event ) {
		$id       = $event->ID;
		$title    = $a['title'] ?: get_the_title( $id );
		$date     = date_i18n( 'l, F j', (int) tribe_get_start_date( $id, false, 'U' ) );
		$start    = tribe_get_start_time( $id );
		$end      = tribe_get_end_time( $id );
		$time     = tribe_event_is_all_day( $id ) ? '' : $start . ( $end && $end !== $start ? '–' . $end : '' );
		$hidden   = function_exists( 'tclas_event_location_hidden' ) && tclas_event_location_hidden( $id );
		$place    = $hidden ? __( 'Location shared with RSVPs', 'tclas' ) : tribe_get_venue( $id );
		$reg_url  = get_post_meta( $id, '_tclas_registration_url', true );
		$external = $reg_url && ! $hidden;
		$link     = $external ? $reg_url : get_permalink( $id );
		$label    = $external && function_exists( 'tclas_registration_label' ) ? tclas_registration_label( $id ) : __( 'Details and RSVP', 'tclas' );
		$image_id = (int) $a['image'] ?: (int) get_post_thumbnail_id( $id );
	} else {
		$title    = $a['title'];
		$ts       = $a['date'] ? strtotime( $a['date'] ) : false;
		$date     = $ts ? date_i18n( 'l, F j', $ts ) : '';
		$time     = $a['time'];
		$place    = $a['place'];
		$link     = '';
		$external = false;
		$label    = '';
		$image_id = (int) $a['image'];
	}

	if ( ! $title ) {
		return '';
	}

	$icon = static function ( string $paths ): string {
		return '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
	};
	$rows = array_filter( [
		[ $icon( '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>' ), $date ],
		[ $icon( '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>' ), $time ],
		[ $icon( '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>' ), $place ],
	], static fn( $r ) => '' !== (string) $r[1] );

	$blurb = trim( (string) $content );
	$blurb = $blurb ? wpautop( do_shortcode( shortcode_unautop( $blurb ) ) ) : '';

	ob_start();
	?>
	<section class="tclas-mag-event<?php echo $image_id ? '' : ' tclas-mag-event--no-image'; ?>">
		<h2 class="tclas-mag-event__title"><?php echo esc_html( $title ); ?></h2>
		<div class="tclas-mag-event__row">
			<?php if ( $image_id ) : ?>
			<div class="tclas-mag-event__image"><?php echo wp_get_attachment_image( $image_id, 'large' ); ?></div>
			<?php endif; ?>
			<div class="tclas-mag-event__blurb"><?php echo $blurb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- post content, rendered like the_content ?></div>
			<div class="tclas-mag-event__details">
				<?php if ( $rows ) : ?>
				<ul class="tclas-mag-event__meta">
					<?php foreach ( $rows as [ $svg, $text ] ) : ?>
					<li><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $text ); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
				<?php if ( $link ) : ?>
				<a class="btn btn-primary btn-sm tclas-mag-event__btn" href="<?php echo esc_url( $link ); ?>"<?php echo $external ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<?php
	return trim( (string) ob_get_clean() );
}
