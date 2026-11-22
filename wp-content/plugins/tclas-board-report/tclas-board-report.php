<?php
/**
 * Plugin Name:       TCLAS Board Report
 * Description:       One admin page with the numbers for TCLAS board meetings: active members by level, new members since a date, and tickets/RSVPs for upcoming events.
 * Version:           1.1.0
 * Author:            Feierwon Media
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Text Domain:       tclas-board-report
 *
 * Reads from Paid Memberships Pro (members) and The Events Calendar +
 * Event Tickets (events, tickets, RSVPs). Read-only: it never writes to the
 * database. Each section shows a notice instead if its plugin is inactive.
 */

defined( 'ABSPATH' ) || exit;

final class TCLAS_Board_Report {

	const SLUG = 'tclas-board-report';

	/** Most upcoming events listed on the page. */
	const MAX_EVENTS = 40;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
	}

	public static function add_page() {
		add_dashboard_page(
			__( 'Board report', 'tclas-board-report' ),
			__( 'Board report', 'tclas-board-report' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                 */
	/* ------------------------------------------------------------------ */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'tclas-board-report' ) );
		}

		$since = self::since_date();
		$now   = current_time( 'timestamp' );

		echo '<div class="wrap tclas-br">';
		self::styles();

		echo '<h1>' . esc_html__( 'Board report', 'tclas-board-report' ) . '</h1>';
		echo '<p class="tclas-br-asof">' . esc_html(
			sprintf(
				/* translators: %s: date and time */
				__( 'As of %s', 'tclas-board-report' ),
				date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $now )
			)
		) . '</p>';

		self::render_controls( $since );
		self::section( 'members', $since );
		self::section( 'events', $since );

		echo '</div>';
	}

	/**
	 * Runs one section, so a problem in one plugin's API shows as a notice
	 * instead of breaking the whole page.
	 */
	private static function section( $which, $since ) {
		try {
			if ( 'members' === $which ) {
				self::render_members( $since );
			} else {
				self::render_events();
			}
		} catch ( \Throwable $e ) {
			self::notice(
				sprintf(
					/* translators: %s: error message */
					__( 'This section could not be built: %s', 'tclas-board-report' ),
					$e->getMessage()
				),
				'error'
			);
		}
	}

	/** The "since" date from the form, or 30 days ago. Returns Y-m-d. */
	private static function since_date() {
		$raw = isset( $_GET['since'] ) ? sanitize_text_field( wp_unslash( $_GET['since'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			$parts = array_map( 'intval', explode( '-', $raw ) );
			if ( checkdate( $parts[1], $parts[2], $parts[0] ) ) {
				return $raw;
			}
		}
		return gmdate( 'Y-m-d', current_time( 'timestamp' ) - 30 * DAY_IN_SECONDS );
	}

	private static function render_controls( $since ) {
		$today = gmdate( 'Y-m-d', current_time( 'timestamp' ) );
		echo '<form method="get" class="tclas-br-controls">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<label for="tclas-br-since">' . esc_html__( 'New members since', 'tclas-board-report' ) . '</label> ';
		echo '<input type="date" id="tclas-br-since" name="since" value="' . esc_attr( $since ) . '" max="' . esc_attr( $today ) . '"> ';
		submit_button( __( 'Update', 'tclas-board-report' ), 'secondary', '', false );
		echo ' <button type="button" class="button" onclick="window.print()">' . esc_html__( 'Print', 'tclas-board-report' ) . '</button>';
		echo '</form>';
	}

	/* ------------------------------------------------------------------ */
	/* Members (Paid Memberships Pro)                                       */
	/* ------------------------------------------------------------------ */

	private static function pmpro_active() {
		return defined( 'PMPRO_VERSION' ) || function_exists( 'pmpro_getAllLevels' );
	}

	/** The free level household sub-accounts hold (theme constant, else 5). */
	private static function sub_level() {
		return defined( 'TCLAS_LEVEL_HOUSEHOLD_MEMBER' ) ? (int) TCLAS_LEVEL_HOUSEHOLD_MEMBER : 5;
	}

	/**
	 * Members section.
	 *
	 * Two numbers matter to the board:
	 * - Memberships: paid accounts (every active level except the free
	 *   Household Member level).
	 * - Members: people. A membership is one person, plus, for a household,
	 *   the other adults the owner has invited who have their own login.
	 *
	 * Only rows that belong to an existing WordPress user are counted.
	 * Paid Memberships Pro keeps its row when a user is deleted, so leftover
	 * rows are skipped and reported in a note.
	 */
	private static function render_members( $since ) {
		global $wpdb;

		echo '<h2>' . esc_html__( 'Members', 'tclas-board-report' ) . '</h2>';

		if ( ! self::pmpro_active() ) {
			self::notice( __( 'Paid Memberships Pro is not active, so member numbers are not available.', 'tclas-board-report' ) );
			return;
		}

		$table = ! empty( $wpdb->pmpro_memberships_users ) ? $wpdb->pmpro_memberships_users : $wpdb->prefix . 'pmpro_memberships_users';
		$sub   = self::sub_level();

		// Level names, hidden levels included.
		$names  = array();
		$levels = function_exists( 'pmpro_getAllLevels' ) ? pmpro_getAllLevels( true, true ) : array();
		foreach ( (array) $levels as $level ) {
			$names[ (int) $level->id ] = $level->name;
		}
		$level_name = static function ( $id ) use ( $names ) {
			/* translators: %d: level ID */
			return isset( $names[ $id ] ) ? $names[ $id ] : sprintf( __( 'Level %d (deleted)', 'tclas-board-report' ), $id );
		};

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.

		// Every active row that belongs to a real user.
		$active = $wpdb->get_results(
			"SELECT m.user_id, m.membership_id, u.display_name, u.user_registered
			 FROM {$table} m
			 JOIN {$wpdb->users} u ON u.ID = m.user_id
			 WHERE m.status = 'active'"
		);
		$leftover = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT m.user_id)
			 FROM {$table} m
			 LEFT JOIN {$wpdb->users} u ON u.ID = m.user_id
			 WHERE m.status = 'active' AND u.ID IS NULL"
		);

		// phpcs:enable

		// owners[user_id] = level ids held (paid); subs[user_id] = row.
		$owners = array();
		$subs   = array();
		$people = array();
		foreach ( (array) $active as $r ) {
			$uid = (int) $r->user_id;
			$lid = (int) $r->membership_id;
			$people[ $uid ] = $r;
			if ( $lid === $sub ) {
				$subs[ $uid ] = $r;
			} else {
				$owners[ $uid ][] = $lid;
			}
		}

		// Attach each active sub-account to its active owner.
		$household_of = array(); // owner id => list of sub-account ids.
		$unattached   = 0;
		foreach ( $subs as $uid => $r ) {
			if ( isset( $owners[ $uid ] ) ) {
				continue; // Also holds a paid level: counted as an owner.
			}
			$parent = (int) get_user_meta( $uid, '_tclas_household_parent', true );
			if ( $parent && isset( $owners[ $parent ] ) ) {
				$household_of[ $parent ][] = $uid;
			} else {
				$unattached++;
			}
		}

		$total_memberships = count( $owners );
		$total_people      = count( $people );

		// Per level: memberships and the people they bring.
		$by_level = array();
		foreach ( $names as $id => $name ) {
			if ( $id !== $sub ) {
				$by_level[ $id ] = array( 'name' => $name, 'm' => 0, 'p' => 0 );
			}
		}
		foreach ( $owners as $uid => $lids ) {
			foreach ( array_unique( $lids ) as $lid ) {
				if ( ! isset( $by_level[ $lid ] ) ) {
					$by_level[ $lid ] = array( 'name' => $level_name( $lid ), 'm' => 0, 'p' => 0 );
				}
				$by_level[ $lid ]['m']++;
			}
			// People are credited to the person's first level only, so a
			// person holding two levels is not counted twice.
			$first = (int) reset( $lids );
			$by_level[ $first ]['p'] += 1 + ( isset( $household_of[ $uid ] ) ? count( $household_of[ $uid ] ) : 0 );
		}

		echo '<p class="tclas-br-big"><strong>' . esc_html( number_format_i18n( $total_memberships ) ) . '</strong> '
			. esc_html( _n( 'active membership', 'active memberships', $total_memberships, 'tclas-board-report' ) )
			. ' &middot; <strong>' . esc_html( number_format_i18n( $total_people ) ) . '</strong> '
			. esc_html( _n( 'member', 'members', $total_people, 'tclas-board-report' ) ) . '</p>';

		echo '<table class="widefat striped tclas-br-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Membership level', 'tclas-board-report' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Memberships', 'tclas-board-report' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Members', 'tclas-board-report' ) . '</th>';
		echo '</tr></thead><tbody>';
		$m_sum = 0;
		$p_sum = 0;
		foreach ( $by_level as $level ) {
			$m_sum += $level['m'];
			$p_sum += $level['p'];
			echo '<tr><td>' . esc_html( $level['name'] ) . '</td><td class="num">' . esc_html( number_format_i18n( $level['m'] ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $level['p'] ) ) . '</td></tr>';
		}
		if ( $unattached ) {
			$p_sum += $unattached;
			echo '<tr><td>' . esc_html__( 'Household members not linked to an active household', 'tclas-board-report' ) . '</td><td class="num">&mdash;</td><td class="num">' . esc_html( number_format_i18n( $unattached ) ) . '</td></tr>';
		}
		if ( empty( $by_level ) ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No membership levels found.', 'tclas-board-report' ) . '</td></tr>';
		}
		echo '</tbody><tfoot><tr><th scope="row">' . esc_html__( 'Total', 'tclas-board-report' ) . '</th>';
		echo '<td class="num"><strong>' . esc_html( number_format_i18n( $total_memberships ) ) . '</strong></td>';
		echo '<td class="num"><strong>' . esc_html( number_format_i18n( $total_people ) ) . '</strong></td>';
		echo '</tr></tfoot></table>';

		// Notes under the table.
		$hh_level = defined( 'TCLAS_LEVEL_HOUSEHOLD' ) ? (int) TCLAS_LEVEL_HOUSEHOLD : 2;
		$hh_total = isset( $by_level[ $hh_level ] ) ? $by_level[ $hh_level ]['m'] : 0;
		if ( $hh_total ) {
			$hh_with = 0;
			foreach ( $owners as $uid => $lids ) {
				if ( in_array( $hh_level, $lids, true ) && ! empty( $household_of[ $uid ] ) ) {
					$hh_with++;
				}
			}
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: 1: households with added members, 2: all households */
					__( 'Members counts only people with their own login. A household membership covers up to four adults, but only %1$s of %2$s households have added anyone yet, and children are never counted.', 'tclas-board-report' ),
					number_format_i18n( $hh_with ),
					number_format_i18n( $hh_total )
				)
			) . '</p>';
		}
		if ( $m_sum > $total_memberships ) {
			echo '<p class="description">' . esc_html__( 'Some people hold more than one level, so the level rows add up to more than the total.', 'tclas-board-report' ) . '</p>';
		}
		if ( $leftover ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: number */
					_n( 'Not counted: %s active membership record whose user account has been deleted.', 'Not counted: %s active membership records whose user accounts have been deleted.', $leftover, 'tclas-board-report' ),
					number_format_i18n( $leftover )
				)
			) . '</p>';
		}

		self::render_new_members( $since, $table, $sub, $owners, $household_of, $subs, $level_name );
	}

	/**
	 * New since the date.
	 *
	 * - New memberships: people whose first-ever paid membership started on
	 *   or after the date. Renewals and level changes don't count.
	 * - New members: the new owners, plus household members whose account was
	 *   created on or after the date, whether their household is new or not.
	 *
	 * A household member's membership start date is copied from the owner's,
	 * so it says nothing about when they joined; their account creation date
	 * is used instead.
	 */
	private static function render_new_members( $since, $table, $sub, array $owners, array $household_of, array $subs, $level_name ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
		$new = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.user_id, f.first_start, u.display_name
				 FROM ( SELECT user_id, MIN(startdate) AS first_start
				        FROM {$table}
				        WHERE startdate > '1970-01-02' AND membership_id <> %d
				        GROUP BY user_id ) f
				 JOIN {$wpdb->users} u ON u.ID = f.user_id
				 WHERE f.first_start >= %s
				 ORDER BY f.first_start ASC",
				$sub,
				$since . ' 00:00:00'
			)
		);
		// phpcs:enable

		// user_registered is stored in UTC; the since date is site-local.
		$since_utc = get_gmt_from_date( $since . ' 00:00:00' );
		$is_new_sub = static function ( $uid ) use ( $subs, $since_utc ) {
			return isset( $subs[ $uid ] ) && $subs[ $uid ]->user_registered >= $since_utc;
		};

		$new_ids     = array();
		$new_people  = 0;
		$new_by_lvl  = array();
		foreach ( (array) $new as $m ) {
			$uid             = (int) $m->user_id;
			$new_ids[ $uid ] = true;
			if ( ! isset( $owners[ $uid ] ) ) {
				continue; // Joined, but not active now.
			}
			$new_people++;
			$lid = (int) reset( $owners[ $uid ] );
			$new_by_lvl[ $lid ] = ( isset( $new_by_lvl[ $lid ] ) ? $new_by_lvl[ $lid ] : 0 ) + 1;
			foreach ( isset( $household_of[ $uid ] ) ? $household_of[ $uid ] : array() as $sid ) {
				if ( $is_new_sub( $sid ) ) {
					$new_people++;
				}
			}
		}

		// Household members who joined a household that isn't new.
		$joined_existing = array();
		foreach ( $household_of as $owner => $sids ) {
			if ( isset( $new_ids[ $owner ] ) ) {
				continue;
			}
			foreach ( $sids as $sid ) {
				if ( $is_new_sub( $sid ) ) {
					$joined_existing[] = array( 'uid' => $sid, 'owner' => $owner );
					$new_people++;
				}
			}
		}

		$count  = count( (array) $new );
		$active = 0;
		foreach ( (array) $new as $m ) {
			if ( isset( $owners[ (int) $m->user_id ] ) ) {
				$active++;
			}
		}
		$since_label = date_i18n( get_option( 'date_format' ), strtotime( $since ) );

		/* translators: %s: date */
		echo '<h3>' . esc_html( sprintf( __( 'New since %s', 'tclas-board-report' ), $since_label ) ) . '</h3>';

		$parts = array();
		foreach ( $new_by_lvl as $lid => $n ) {
			$parts[] = number_format_i18n( $n ) . ' ' . $level_name( $lid );
		}
		echo '<p class="tclas-br-big"><strong>' . esc_html( number_format_i18n( $active ) ) . '</strong> '
			. esc_html( _n( 'new membership', 'new memberships', $active, 'tclas-board-report' ) )
			. ( $parts ? ' <span class="tclas-br-date">(' . esc_html( implode( ', ', $parts ) ) . ')</span>' : '' )
			. ' &middot; <strong>' . esc_html( number_format_i18n( $new_people ) ) . '</strong> '
			. esc_html( _n( 'new member', 'new members', $new_people, 'tclas-board-report' ) ) . '</p>';

		if ( $joined_existing ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: number */
					_n( 'The new members include %s person who joined an existing household.', 'The new members include %s people who joined existing households.', count( $joined_existing ), 'tclas-board-report' ),
					number_format_i18n( count( $joined_existing ) )
				)
			) . '</p>';
		}

		if ( $count ) {
			echo '<table class="widefat striped tclas-br-table"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Name', 'tclas-board-report' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Joined', 'tclas-board-report' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Level now', 'tclas-board-report' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Household members', 'tclas-board-report' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $new as $m ) {
				$uid = (int) $m->user_id;
				$lvl = isset( $owners[ $uid ] ) ? implode( ', ', array_map( $level_name, array_unique( $owners[ $uid ] ) ) ) : __( 'Not active now', 'tclas-board-report' );
				$hh  = array();
				foreach ( isset( $household_of[ $uid ] ) ? $household_of[ $uid ] : array() as $sid ) {
					$hh[] = self::user_name( $sid, $subs[ $sid ]->display_name );
				}
				echo '<tr><td>' . self::user_link( $uid, $m->display_name ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in user_link().
				echo '<td>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $m->first_start ) ) ) . '</td>';
				echo '<td>' . esc_html( $lvl ) . '</td>';
				echo '<td>' . esc_html( $hh ? implode( ', ', $hh ) : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( $active < $count ) {
				echo '<p class="description">' . esc_html(
					sprintf(
						/* translators: 1: still active, 2: joined */
						__( '%1$s of the %2$s who joined are still active; only they are counted above.', 'tclas-board-report' ),
						number_format_i18n( $active ),
						number_format_i18n( $count )
					)
				) . '</p>';
			}
		}

		if ( $joined_existing ) {
			echo '<h3>' . esc_html__( 'Joined an existing household', 'tclas-board-report' ) . '</h3>';
			echo '<table class="widefat striped tclas-br-table"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Name', 'tclas-board-report' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Joined', 'tclas-board-report' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Household of', 'tclas-board-report' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $joined_existing as $j ) {
				$owner = get_userdata( $j['owner'] );
				echo '<tr><td>' . self::user_link( $j['uid'], $subs[ $j['uid'] ]->display_name ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in user_link().
				echo '<td>' . esc_html( get_date_from_gmt( $subs[ $j['uid'] ]->user_registered, get_option( 'date_format' ) ) ) . '</td>';
				echo '<td>' . self::user_link( $j['owner'], $owner ? $owner->display_name : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in user_link().
			}
			echo '</tbody></table>';
		}
	}

	private static function user_name( $uid, $display_name ) {
		return '' !== (string) $display_name ? (string) $display_name : '#' . (int) $uid;
	}

	private static function user_link( $uid, $display_name ) {
		return '<a href="' . esc_url( get_edit_user_link( $uid ) ) . '">' . esc_html( self::user_name( $uid, $display_name ) ) . '</a>';
	}

	/* ------------------------------------------------------------------ */
	/* Upcoming events (The Events Calendar + Event Tickets)                */
	/* ------------------------------------------------------------------ */

	private static function render_events() {
		echo '<h2>' . esc_html__( 'Upcoming events', 'tclas-board-report' ) . '</h2>';

		if ( ! post_type_exists( 'tribe_events' ) ) {
			self::notice( __( 'The Events Calendar is not active, so upcoming events are not available.', 'tclas-board-report' ) );
			return;
		}
		$tickets_on = class_exists( 'Tribe__Tickets__Tickets' ) && method_exists( 'Tribe__Tickets__Tickets', 'get_all_event_tickets' );
		if ( ! $tickets_on ) {
			self::notice( __( 'Event Tickets is not active, so ticket and RSVP numbers are not available.', 'tclas-board-report' ) );
		}

		$query = new WP_Query(
			array(
				'post_type'                    => 'tribe_events',
				'post_status'                  => array( 'publish', 'private', 'future' ),
				'posts_per_page'               => self::MAX_EVENTS + 1,
				'no_found_rows'                => true,
				'meta_key'                     => '_EventStartDate',
				'orderby'                      => 'meta_value',
				'order'                        => 'ASC',
				'meta_type'                    => 'DATETIME',
				'meta_query'                   => array(
					array(
						'key'     => '_EventStartDate',
						'value'   => gmdate( 'Y-m-d 00:00:00', current_time( 'timestamp' ) ),
						'compare' => '>=',
						'type'    => 'DATETIME',
					),
				),
				'tribe_suppress_query_filters' => true,
			)
		);
		$events = $query->posts;

		if ( empty( $events ) ) {
			echo '<p>' . esc_html__( 'No upcoming events.', 'tclas-board-report' ) . '</p>';
			return;
		}

		$more = count( $events ) > self::MAX_EVENTS;
		if ( $more ) {
			$events = array_slice( $events, 0, self::MAX_EVENTS );
		}

		$no_tickets = array();
		foreach ( $events as $event ) {
			$tickets = $tickets_on ? (array) Tribe__Tickets__Tickets::get_all_event_tickets( $event->ID ) : array();
			if ( empty( $tickets ) ) {
				$no_tickets[] = $event;
				continue;
			}
			self::render_event( $event, $tickets );
		}

		if ( $no_tickets ) {
			echo '<h3>' . esc_html__( 'Upcoming events without tickets or RSVPs', 'tclas-board-report' ) . '</h3><ul class="tclas-br-plain">';
			foreach ( $no_tickets as $event ) {
				echo '<li>' . self::event_link( $event ) . ' &middot; ' . esc_html( self::event_date( $event ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in event_link().
			}
			echo '</ul>';
		}

		if ( $more ) {
			/* translators: %d: number of events */
			echo '<p class="description">' . esc_html( sprintf( __( 'Showing the next %d events only.', 'tclas-board-report' ), self::MAX_EVENTS ) ) . '</p>';
		}
	}

	private static function render_event( $event, array $tickets ) {
		echo '<h3>' . self::event_link( $event ) . ' <span class="tclas-br-date">' . esc_html( self::event_date( $event ) ) . '</span></h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in event_link().

		echo '<table class="widefat striped tclas-br-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Ticket', 'tclas-board-report' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Type', 'tclas-board-report' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Sold / reserved', 'tclas-board-report' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Capacity', 'tclas-board-report' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Remaining', 'tclas-board-report' ) . '</th>';
		echo '</tr></thead><tbody>';

		$sold_total    = 0;
		$pending_total = 0;
		$any_unlimited = false;
		$cap_sum       = 0;

		foreach ( $tickets as $ticket ) {
			$sold    = self::call_int( $ticket, 'qty_sold' );
			$pending = self::call_int( $ticket, 'qty_pending' );
			$cap     = method_exists( $ticket, 'capacity' ) ? $ticket->capacity() : -1;
			$avail   = method_exists( $ticket, 'available' ) ? $ticket->available() : null;

			$unlimited = self::is_unlimited( $cap );
			if ( $unlimited ) {
				$any_unlimited = true;
			} else {
				$cap_sum += (int) $cap;
			}
			if ( null === $avail ) {
				$avail = $unlimited ? -1 : max( 0, (int) $cap - $sold - $pending );
			}

			$sold_total    += $sold;
			$pending_total += $pending;

			$sold_cell = number_format_i18n( $sold );
			if ( $pending > 0 ) {
				/* translators: %s: number */
				$sold_cell .= ' ' . sprintf( __( '(+%s pending)', 'tclas-board-report' ), number_format_i18n( $pending ) );
			}

			echo '<tr>';
			echo '<td>' . esc_html( isset( $ticket->name ) ? $ticket->name : '' ) . '</td>';
			echo '<td>' . esc_html( self::ticket_type( $ticket ) ) . '</td>';
			echo '<td class="num">' . esc_html( $sold_cell ) . '</td>';
			echo '<td class="num">' . esc_html( $unlimited ? __( 'Unlimited', 'tclas-board-report' ) : number_format_i18n( (int) $cap ) ) . '</td>';
			echo '<td class="num">' . esc_html( self::is_unlimited( $avail ) ? __( 'Unlimited', 'tclas-board-report' ) : number_format_i18n( max( 0, (int) $avail ) ) ) . '</td>';
			echo '</tr>';
		}

		// Event total. Event Tickets knows about shared capacity, so ask it
		// first; adding up the ticket capacities is only the fallback.
		$event_cap = null;
		if ( function_exists( 'tribe_get_event_capacity' ) ) {
			$event_cap = tribe_get_event_capacity( $event );
		}
		if ( null === $event_cap || '' === $event_cap ) {
			$event_cap = $any_unlimited ? -1 : $cap_sum;
		}
		$event_unlimited = self::is_unlimited( $event_cap );
		$event_left      = $event_unlimited ? -1 : max( 0, (int) $event_cap - $sold_total - $pending_total );

		$total_sold = number_format_i18n( $sold_total );
		if ( $pending_total > 0 ) {
			/* translators: %s: number */
			$total_sold .= ' ' . sprintf( __( '(+%s pending)', 'tclas-board-report' ), number_format_i18n( $pending_total ) );
		}

		echo '</tbody><tfoot><tr>';
		echo '<th scope="row" colspan="2">' . esc_html__( 'Event total', 'tclas-board-report' ) . '</th>';
		echo '<td class="num"><strong>' . esc_html( $total_sold ) . '</strong></td>';
		echo '<td class="num"><strong>' . esc_html( $event_unlimited ? __( 'Unlimited', 'tclas-board-report' ) : number_format_i18n( (int) $event_cap ) ) . '</strong></td>';
		echo '<td class="num"><strong>' . esc_html( $event_unlimited ? __( 'Unlimited', 'tclas-board-report' ) : number_format_i18n( $event_left ) ) . '</strong></td>';
		echo '</tr></tfoot></table>';
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                              */
	/* ------------------------------------------------------------------ */

	private static function is_unlimited( $value ) {
		return '' === $value || null === $value || (int) $value < 0;
	}

	private static function call_int( $obj, $method ) {
		return method_exists( $obj, $method ) ? max( 0, (int) $obj->$method() ) : 0;
	}

	private static function ticket_type( $ticket ) {
		$provider = isset( $ticket->provider_class ) ? (string) $ticket->provider_class : '';
		if ( false !== stripos( $provider, 'RSVP' ) ) {
			return __( 'RSVP', 'tclas-board-report' );
		}
		if ( false !== stripos( $provider, 'WooCommerce' ) ) {
			return __( 'Ticket (WooCommerce)', 'tclas-board-report' );
		}
		return __( 'Ticket', 'tclas-board-report' );
	}

	private static function event_link( $event ) {
		$url = get_edit_post_link( $event->ID );
		$title = get_the_title( $event );
		return $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	private static function event_date( $event ) {
		if ( function_exists( 'tribe_get_start_date' ) ) {
			return (string) tribe_get_start_date( $event, true );
		}
		$start = get_post_meta( $event->ID, '_EventStartDate', true );
		return $start ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) ) : '';
	}

	private static function notice( $message, $type = 'warning' ) {
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( $message ) . '</p></div>';
	}

	private static function styles() {
		?>
		<style>
			.tclas-br .tclas-br-asof { color: #50575e; margin-top: 0; }
			.tclas-br .tclas-br-controls { margin: 1em 0 1.5em; display: flex; flex-wrap: wrap; gap: .5em; align-items: center; }
			.tclas-br h2 { margin-top: 2em; padding-bottom: .3em; border-bottom: 1px solid #c3c4c7; }
			.tclas-br h3 { margin: 1.5em 0 .5em; }
			.tclas-br .tclas-br-date { font-weight: 400; color: #50575e; font-size: .9em; margin-left: .4em; }
			.tclas-br .tclas-br-big { font-size: 1.3em; }
			.tclas-br .tclas-br-table { max-width: 820px; }
			.tclas-br .tclas-br-table .num { text-align: right; white-space: nowrap; }
			.tclas-br .tclas-br-table tfoot th, .tclas-br .tclas-br-table tfoot td { border-top: 2px solid #c3c4c7; }
			.tclas-br .tclas-br-plain { list-style: disc; margin-left: 1.5em; }
			@media print {
				#adminmenumain, #wpadminbar, #wpfooter, #screen-meta, #screen-meta-links,
				.tclas-br .tclas-br-controls, .update-nag, .notice:not(.inline) { display: none !important; }
				#wpcontent, #wpbody-content { margin-left: 0 !important; padding: 0 !important; }
				html.wp-toolbar { padding-top: 0 !important; }
				.tclas-br a { color: inherit; text-decoration: none; }
				.tclas-br .tclas-br-table, .tclas-br h3 { break-inside: avoid; }
			}
		</style>
		<?php
	}
}

TCLAS_Board_Report::init();
