<?php
/**
 * Event wait list for RSVP events (free Event Tickets has none).
 *
 * - When an event's RSVP seats are all taken, logged-in members see
 *   "Join the wait list" under the RSVP form and pick a party size.
 * - When a seat opens (someone switches to "Not going" on View RSVP, or an
 *   attendee is removed in admin), everyone on the list gets one email:
 *   first to RSVP gets the seat. The site admin email gets a copy.
 * - The list is stored on the event (_tclas_waitlist) and shown in a meta box
 *   on the event edit screen.
 *
 * "Seat opened" means: the event has been full, and there are now more free
 * seats than when we last looked (_tclas_waitlist_seen). So a second seat opening
 * while the first is still unclaimed gets its own email. Checked right after My Tickets updates and attendee
 * deletions, on every event page view, and by a 10-minute cron as a backstop.
 *
 * @package TCLAS
 */

defined( 'ABSPATH' ) || exit;

const TCLAS_WAITLIST_META = '_tclas_waitlist';
const TCLAS_WAITLIST_FULL = '_tclas_waitlist_full';
const TCLAS_WAITLIST_SEEN = '_tclas_waitlist_seen'; // Free seats at last check.
const TCLAS_WAITLIST_CRON = 'tclas_waitlist_check_all';

/* ── Data helpers ─────────────────────────────────────────────────────── */

/** RSVP ticket IDs for an event. */
function tclas_waitlist_ticket_ids( int $event_id ): array {
	if ( ! class_exists( 'Tribe__Tickets__RSVP' ) ) {
		return [];
	}
	$ids = Tribe__Tickets__RSVP::get_instance()->get_tickets_ids( $event_id );
	return array_map( 'intval', (array) $ids );
}

/**
 * Seat state for an event's RSVP tickets, read fresh from the DB.
 *
 * @return array{has_rsvp:bool,open:bool,available:int} available = -1 if unlimited.
 */
function tclas_waitlist_seat_state( int $event_id ): array {
	$ids = tclas_waitlist_ticket_ids( $event_id );
	if ( ! $ids ) {
		return [ 'has_rsvp' => false, 'open' => false, 'available' => 0 ];
	}
	$now       = current_time( 'mysql' );
	$open      = false;
	$available = 0;
	foreach ( $ids as $tid ) {
		wp_cache_delete( $tid, 'post_meta' );
		$start = (string) get_post_meta( $tid, '_ticket_start_date', true );
		$end   = (string) get_post_meta( $tid, '_ticket_end_date', true );
		if ( ( $start && $now < $start ) || ( $end && $now > $end ) ) {
			continue; // Not on sale right now.
		}
		$open = true;
		if ( 'yes' !== get_post_meta( $tid, '_manage_stock', true ) ) {
			return [ 'has_rsvp' => true, 'open' => true, 'available' => -1 ];
		}
		$available += max( 0, (int) get_post_meta( $tid, '_stock', true ) );
	}
	return [ 'has_rsvp' => true, 'open' => $open, 'available' => $available ];
}

function tclas_waitlist_get( int $event_id ): array {
	$list = get_post_meta( $event_id, TCLAS_WAITLIST_META, true );
	return is_array( $list ) ? $list : [];
}

function tclas_waitlist_save( int $event_id, array $list ): void {
	if ( $list ) {
		update_post_meta( $event_id, TCLAS_WAITLIST_META, $list );
	} else {
		delete_post_meta( $event_id, TCLAS_WAITLIST_META );
	}
}

/** Seats this user already holds as "Going". */
function tclas_waitlist_user_going( int $event_id, int $user_id ): int {
	if ( ! $user_id || ! class_exists( 'Tribe__Tickets__RSVP' ) ) {
		return 0;
	}
	return (int) Tribe__Tickets__RSVP::get_instance()->get_attendees_count_going_for_user( $event_id, $user_id );
}

/** Drop people who have since RSVP'd. Returns the cleaned list. */
function tclas_waitlist_prune( int $event_id ): array {
	$list    = tclas_waitlist_get( $event_id );
	$changed = false;
	foreach ( array_keys( $list ) as $uid ) {
		if ( tclas_waitlist_user_going( $event_id, (int) $uid ) > 0 || ! get_userdata( (int) $uid ) ) {
			unset( $list[ $uid ] );
			$changed = true;
		}
	}
	if ( $changed ) {
		tclas_waitlist_save( $event_id, $list );
	}
	return $list;
}

/* ── Seat-opened detection + email ────────────────────────────────────── */

function tclas_waitlist_check( int $event_id ): void {
	if ( 'tribe_events' !== get_post_type( $event_id ) ) {
		return;
	}
	$state = tclas_waitlist_seat_state( $event_id );
	if ( ! $state['has_rsvp'] || ! $state['open'] ) {
		return;
	}
	if ( 0 === $state['available'] ) {
		if ( ! get_post_meta( $event_id, TCLAS_WAITLIST_FULL, true ) ) {
			update_post_meta( $event_id, TCLAS_WAITLIST_FULL, 1 );
		}
		return;
	}

	// Free seats at the last check: 0 if it was full, or what we recorded since.
	$seen = get_post_meta( $event_id, TCLAS_WAITLIST_SEEN, true );
	if ( get_post_meta( $event_id, TCLAS_WAITLIST_FULL, true ) ) {
		$before = 0;
	} elseif ( '' !== $seen ) {
		$before = (int) $seen;
	} else {
		return; // Never been full.
	}

	// Record before emailing so a slow send cannot announce the same seats twice.
	$now_free = -1 === $state['available'] ? PHP_INT_MAX : $state['available'];
	delete_post_meta( $event_id, TCLAS_WAITLIST_FULL );
	if ( (string) $now_free !== (string) $seen ) {
		update_post_meta( $event_id, TCLAS_WAITLIST_SEEN, $now_free );
	}
	if ( $now_free <= $before ) {
		return; // Nothing new: already announced, or a seat was taken.
	}

	$list = tclas_waitlist_prune( $event_id );
	if ( $list ) {
		tclas_waitlist_notify( $event_id, $list, $state['available'] );
	}
}

function tclas_waitlist_notify( int $event_id, array $list, int $available ): void {
	$title = get_the_title( $event_id );
	$date  = function_exists( 'tribe_get_start_date' ) ? tribe_get_start_date( $event_id, false, 'l, F j' ) : '';
	$url   = get_permalink( $event_id ) . '#rsvp-now';
	$seats = -1 === $available ? '' : ( 1 === $available ? 'A seat has' : $available . ' seats have' );

	/* translators: %s: event title */
	$subject = sprintf( __( 'A seat opened up for %s', 'tclas' ), html_entity_decode( $title, ENT_QUOTES ) );
	$sent    = [];

	foreach ( $list as $uid => $entry ) {
		$user = get_userdata( (int) $uid );
		if ( ! $user ) {
			continue;
		}
		$first = $user->first_name ?: $user->display_name;
		$body  = "Moien {$first},\n\n"
			. ( $seats ?: 'A seat has' ) . " just opened up for {$title}" . ( $date ? " on {$date}" : '' ) . ".\n\n"
			. "You're on the wait list, so we're letting you know right away. Seats go to whoever RSVPs first, so if you'd still like to come, grab one here (you'll need to be logged in):\n\n"
			. "{$url}\n\n"
			. "If it's gone by the time you get there, you're still on the wait list and we'll email you again if another seat opens.\n\n"
			. "Bis geschwënn,\nTwin Cities Luxembourg American Society\n";
		if ( wp_mail( $user->user_email, $subject, $body ) ) {
			$list[ $uid ]['notified'] = time();
			$sent[] = sprintf( '%s <%s> — party of %d', $user->display_name, $user->user_email, (int) ( $entry['party'] ?? 1 ) );
		}
	}
	tclas_waitlist_save( $event_id, $list );

	if ( $sent ) {
		$n     = count( $sent );
		$admin = "A seat opened up for {$title}\n\n"
			. 'We emailed ' . ( 1 === $n ? 'the 1 household' : "all {$n} households" ) . " on the wait list. First to RSVP gets the seat.\n\n"
			. implode( "\n", $sent ) . "\n\n"
			. 'Wait list and attendees: ' . admin_url( 'post.php?post=' . $event_id . '&action=edit' ) . "\n";
		wp_mail( get_option( 'admin_email' ), '[TCLAS] Wait list notified: ' . html_entity_decode( $title, ENT_QUOTES ), $admin );
	}
}

// Right after someone changes their RSVP on the View RSVP page (stock already updated).
add_action( 'event_tickets_after_attendees_update', function ( $post_id ) {
	tclas_waitlist_check( (int) $post_id );
}, 20 );

// After an RSVP attendee is deleted (ET restores stock in before_delete_post).
add_action( 'deleted_post', function ( $post_id, $post = null ) {
	if ( $post && 'tribe_rsvp_attendees' === $post->post_type ) {
		$event_id = (int) get_post_meta( $post_id, '_tribe_rsvp_event', true );
		if ( ! $event_id && isset( $GLOBALS['tclas_waitlist_deleting'][ $post_id ] ) ) {
			$event_id = (int) $GLOBALS['tclas_waitlist_deleting'][ $post_id ];
		}
		if ( $event_id ) {
			tclas_waitlist_check( $event_id );
		}
	}
}, 20, 2 );
// Postmeta is gone by deleted_post, so remember the event first.
add_action( 'before_delete_post', function ( $post_id ) {
	if ( 'tribe_rsvp_attendees' === get_post_type( $post_id ) ) {
		$GLOBALS['tclas_waitlist_deleting'][ $post_id ] = (int) get_post_meta( $post_id, '_tribe_rsvp_event', true );
	}
}, 1 );

// Backstop: every 10 minutes, check events that have a wait list or were seen full.
add_filter( 'cron_schedules', function ( $s ) {
	$s['tclas_ten_minutes'] = [ 'interval' => 600, 'display' => 'Every 10 minutes (TCLAS)' ];
	return $s;
} );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( TCLAS_WAITLIST_CRON ) ) {
		wp_schedule_event( time() + 600, 'tclas_ten_minutes', TCLAS_WAITLIST_CRON );
	}
} );
add_action( TCLAS_WAITLIST_CRON, function () {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s)",
		TCLAS_WAITLIST_META,
		TCLAS_WAITLIST_FULL
	) );
	foreach ( $ids as $id ) {
		tclas_waitlist_check( (int) $id );
	}
} );

/* ── Front end: box under the RSVP form ───────────────────────────────── */

add_action( 'tribe_events_single_event_after_the_meta', function () {
	$event_id = get_queried_object_id();
	if ( ! $event_id || ! is_user_logged_in() || ( function_exists( 'tclas_is_member' ) && ! tclas_is_member() ) ) {
		return;
	}
	tclas_waitlist_check( $event_id ); // Records "full" as soon as anyone sees it full.

	$state = tclas_waitlist_seat_state( $event_id );
	if ( ! $state['has_rsvp'] || ! $state['open'] ) {
		return;
	}
	$uid = get_current_user_id();
	if ( tclas_waitlist_user_going( $event_id, $uid ) > 0 ) {
		return; // Already coming.
	}
	$list  = tclas_waitlist_get( $event_id );
	$entry = $list[ $uid ] ?? null;

	if ( ! $entry && 0 !== $state['available'] ) {
		return; // Seats available — the RSVP form above is all they need.
	}

	$action = esc_url( admin_url( 'admin-post.php' ) );
	$user   = wp_get_current_user();
	?>
	<div id="tclas-waitlist" class="tclas-event-members-gate tclas-waitlist">
		<?php if ( $entry && 0 !== $state['available'] ) : ?>
			<p>
				<strong><?php esc_html_e( 'Good news: a seat is open right now.', 'tclas' ); ?></strong>
				<?php esc_html_e( "You're on the wait list, but seats go to whoever RSVPs first, so use the RSVP form above to claim yours.", 'tclas' ); ?>
			</p>
		<?php elseif ( $entry ) : ?>
			<p>
				<strong><?php esc_html_e( "You're on the wait list.", 'tclas' ); ?></strong>
				<?php
				printf(
					/* translators: 1: party size, 2: email address */
					esc_html( _n( 'Party of %1$d. If a seat opens up, we\'ll email you at %2$s right away. First to RSVP gets it.', 'Party of %1$d. If seats open up, we\'ll email you at %2$s right away. First to RSVP gets them.', (int) $entry['party'], 'tclas' ) ),
					(int) $entry['party'],
					esc_html( $user->user_email )
				);
				?>
			</p>
			<form method="post" action="<?php echo $action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
				<input type="hidden" name="action" value="tclas_waitlist">
				<input type="hidden" name="op" value="leave">
				<input type="hidden" name="event_id" value="<?php echo (int) $event_id; ?>">
				<?php wp_nonce_field( 'tclas_waitlist_' . $event_id ); ?>
				<button type="submit" class="btn btn-outline-ardoise"><?php esc_html_e( 'Leave the wait list', 'tclas' ); ?></button>
			</form>
		<?php else : ?>
			<p>
				<strong><?php esc_html_e( 'All seats are taken right now.', 'tclas' ); ?></strong>
				<?php esc_html_e( "Join the wait list and we'll email you the moment a seat opens up. First to RSVP gets it.", 'tclas' ); ?>
			</p>
			<form method="post" action="<?php echo $action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" class="tclas-event-members-gate__actions">
				<input type="hidden" name="action" value="tclas_waitlist">
				<input type="hidden" name="op" value="join">
				<input type="hidden" name="event_id" value="<?php echo (int) $event_id; ?>">
				<?php wp_nonce_field( 'tclas_waitlist_' . $event_id ); ?>
				<label>
					<?php esc_html_e( 'How many people?', 'tclas' ); ?>
					<select name="party">
						<?php for ( $i = 1; $i <= 4; $i++ ) : ?>
							<option value="<?php echo (int) $i; ?>"><?php echo (int) $i; ?></option>
						<?php endfor; ?>
					</select>
				</label>
				<button type="submit" class="btn btn-primary"><?php esc_html_e( 'Join the wait list', 'tclas' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}, 20 );

/* ── Join / leave handler ─────────────────────────────────────────────── */

add_action( 'admin_post_tclas_waitlist', function () {
	$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	check_admin_referer( 'tclas_waitlist_' . $event_id );

	$back = $event_id ? get_permalink( $event_id ) : home_url( '/events/' );
	if ( ! $event_id || 'tribe_events' !== get_post_type( $event_id )
		|| ( function_exists( 'tclas_is_member' ) && ! tclas_is_member() )
		|| ( function_exists( 'pmpro_has_membership_access' ) && ! pmpro_has_membership_access( $event_id ) )
	) {
		wp_safe_redirect( $back );
		exit;
	}

	$uid  = get_current_user_id();
	$list = tclas_waitlist_get( $event_id );
	$op   = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : '';

	if ( 'leave' === $op ) {
		unset( $list[ $uid ] );
		tclas_waitlist_save( $event_id, $list );
	} elseif ( 'join' === $op ) {
		$state = tclas_waitlist_seat_state( $event_id );
		if ( $state['open'] && 0 === $state['available'] && ! tclas_waitlist_user_going( $event_id, $uid ) ) {
			$list[ $uid ] = [
				'party'    => min( 4, max( 1, absint( $_POST['party'] ?? 1 ) ) ),
				'joined'   => time(),
				'notified' => 0,
			];
			tclas_waitlist_save( $event_id, $list );
			update_post_meta( $event_id, TCLAS_WAITLIST_FULL, 1 );
		}
	}

	wp_safe_redirect( $back . '#tclas-waitlist' );
	exit;
} );

/* ── Admin: list on the event edit screen ─────────────────────────────── */

add_action( 'add_meta_boxes_tribe_events', function ( $post ) {
	if ( ! tclas_waitlist_ticket_ids( (int) $post->ID ) ) {
		return;
	}
	add_meta_box( 'tclas-waitlist', __( 'Wait list', 'tclas' ), function ( $post ) {
		$list = tclas_waitlist_prune( (int) $post->ID );
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'Nobody is on the wait list. Once all seats are taken, members see a "Join the wait list" button on the event page.', 'tclas' ) . '</p>';
			return;
		}
		$people = array_sum( array_map( fn( $e ) => (int) ( $e['party'] ?? 1 ), $list ) );
		/* translators: 1: households, 2: people */
		echo '<p>' . esc_html( sprintf( __( '%1$d on the list (%2$d people). When a seat opens, everyone below is emailed and the first to RSVP gets it.', 'tclas' ), count( $list ), $people ) ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Email</th><th>Party</th><th>Joined</th><th>Last emailed</th></tr></thead><tbody>';
		foreach ( $list as $uid => $e ) {
			$u = get_userdata( (int) $uid );
			printf(
				'<tr><td>%s</td><td>%s</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				esc_html( $u ? $u->display_name : '#' . $uid ),
				esc_html( $u ? $u->user_email : '' ),
				(int) ( $e['party'] ?? 1 ),
				esc_html( wp_date( 'M j, g:i a', (int) $e['joined'] ) ),
				esc_html( ! empty( $e['notified'] ) ? wp_date( 'M j, g:i a', (int) $e['notified'] ) : '—' )
			);
		}
		echo '</tbody></table>';
	}, 'tribe_events', 'normal', 'default' );
} );
