<?php
/**
 * Plugin Name: TCLAS Analytics Events
 * Description: Sends sign_up, rsvp, donate and map_interact events, plus the member_status user property, to GA4 via the gtag() loaded by Site Kit.
 * Version:     1.0.0
 * Author:      TCLAS
 *
 * HOW IT WORKS
 * ------------
 * GA4 events can only be sent from the browser, but sign-ups, RSVPs and
 * donations are completed on the server. So this plugin uses a queue:
 *
 *   1. A server-side hook (PMPro checkout, Event Tickets RSVP, GiveWP
 *      completion) adds the event to a queue.
 *   2. The next front-end page that person loads sends the queued events to
 *      gtag() and empties the queue. The queue is emptied in the same step it
 *      is read, so refreshing a confirmation page cannot count anything twice.
 *
 * Where the queue lives:
 *   - Logged-in users: user meta (_tclas_ga_queue). Logged-in pages are never
 *     full-page cached, so the events are printed inline in the footer.
 *   - Logged-out visitors (e.g. guest donors): a transient that lasts 30 minutes,
 *     keyed by a random ID in the tclas_ga_q cookie. Logged-out pages can be
 *     full-page cached (SiteGround), so the events are never printed into the
 *     HTML, where a cached copy would replay them to everyone. Instead, a small
 *     script that is the same on every page checks for the cookie, takes the
 *     events from admin-ajax (taking them deletes them), and sends them.
 *
 * Also:
 *   - member_status user property ('member' | 'account_only') for logged-in
 *     users. It is added to Site Kit's gtag config so it reaches page_view,
 *     and it is also set again in wp_head for any later events.
 *   - map_interact: inline JS on the ancestral map template that fires once
 *     per page view, on the first click, tap, wheel or key press in the map.
 *   - Consent mode: GA starts with storage "denied" (no cookies) for every
 *     visitor, and switches to "granted" only when the theme's cookie banner
 *     records consent to analytics (see add_consent_default()).
 *   - donate via the Stripe Payment Link (GiveWP is off in production). The
 *     link returns donors to /donate/?thanks=1&session_id={CHECKOUT_SESSION_ID}.
 *     A script on the donate page sends that ID to admin-ajax. The server reads
 *     the Checkout Session from Stripe with the key PMPro already stores, checks
 *     that it is paid and came from the donate link, records the ID so it can
 *     never count again, and returns the amount. The script then sends donate
 *     and removes session_id from the address bar.
 *
 * Every gtag() call checks `typeof gtag === 'function'` first. If Site Kit does
 * not print the tag (for example, it is set to exclude logged-in users), the
 * events are dropped without errors. Every value is output with wp_json_encode.
 * The plugin needs no other plugins. Each hook does nothing if its plugin is
 * inactive.
 */

defined( 'ABSPATH' ) || exit;

final class TCLAS_Analytics {

	const META_KEY    = '_tclas_ga_queue';
	const COOKIE      = 'tclas_ga_q';
	const TRANSIENT   = 'tclas_ga_q_';
	const GUEST_TTL   = 30 * MINUTE_IN_SECONDS;
	const AJAX_ACTION = 'tclas_ga_pop';
	const MAX_QUEUE   = 10;
	const DONATE_AJAX = 'tclas_ga_stripe_donation';
	const DONE_OPTION = 'tclas_ga_cs_';                  // + md5(session id): one row per counted donation.
	const DONATE_LINK = 'plink_1UOhdLDJNhrm1srHNg9t9JJh'; // Live "Gift to TCLAS" Payment Link.
	const JSON_FLAGS  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

	/** Cookie key created during this request (cookie isn't readable until next request). */
	private static $guest_key = '';

	/** De-dupe guard for hooks that might fire twice in one request. */
	private static $seen = array();

	public static function init() {
		// --- Producers --------------------------------------------------------
		add_action( 'pmpro_after_checkout', array( __CLASS__, 'on_pmpro_checkout' ), 10, 2 );
		add_action( 'event_tickets_rsvp_tickets_generated', array( __CLASS__, 'on_rsvp' ), 10, 3 );
		add_action( 'give_complete_donation', array( __CLASS__, 'on_give_donation' ), 10, 1 );

		// --- Consumers --------------------------------------------------------
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'add_consent_default' ), 21 ); // Site Kit registers gtag.js at 20.
		add_filter( 'googlesitekit_gtag_opt', array( __CLASS__, 'add_user_properties_to_config' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_user_property' ), 99 );
		add_action( 'wp_footer', array( __CLASS__, 'print_footer_scripts' ), 99 );

		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_pop' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_pop' ) );
		add_action( 'wp_ajax_' . self::DONATE_AJAX, array( __CLASS__, 'ajax_stripe_donation' ) );
		add_action( 'wp_ajax_nopriv_' . self::DONATE_AJAX, array( __CLASS__, 'ajax_stripe_donation' ) );
	}

	/* =====================================================================
	 * Producers
	 * ===================================================================== */

	/** 1. sign_up: Paid Memberships Pro checkout completed. */
	public static function on_pmpro_checkout( $user_id, $morder = null ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || ! self::once( 'pmpro:' . $user_id ) ) {
			return;
		}

		$level_name = '';
		if ( is_object( $morder ) && ! empty( $morder->membership_id ) && function_exists( 'pmpro_getLevel' ) ) {
			$level = pmpro_getLevel( (int) $morder->membership_id );
			$level_name = $level ? $level->name : '';
		}
		if ( '' === $level_name && function_exists( 'pmpro_getMembershipLevelForUser' ) ) {
			$level = pmpro_getMembershipLevelForUser( $user_id );
			$level_name = $level ? $level->name : '';
		}

		self::queue_for_user( $user_id, 'sign_up', array(
			'membership_level' => self::clean( $level_name ),
		) );
	}

	/**
	 * 2. rsvp: Event Tickets RSVP generated.
	 * Hook verified in Event Tickets 5.31.1.1: fired by both the classic form
	 * (src/Tribe/RSVP.php) and the block form (src/Tribe/Editor/Blocks/Rsvp.php).
	 * Only "Going" (status 'yes') counts. "Not going" is ignored.
	 */
	public static function on_rsvp( $order_id, $post_id, $attendee_order_status = 'yes' ) {
		if ( 'yes' !== $attendee_order_status ) {
			return;
		}
		if ( ! self::once( 'rsvp:' . $order_id . ':' . $post_id ) ) {
			return;
		}

		$params = array( 'event_name' => self::clean( get_the_title( (int) $post_id ) ) );

		$user_id = get_current_user_id();
		if ( $user_id ) {
			self::queue_for_user( $user_id, 'rsvp', $params );
		} else {
			self::queue_for_guest( 'rsvp', $params );
		}
	}

	/**
	 * 3. donate: GiveWP donation completed.
	 * GiveWP 4.16.9 (3.x+ code base) still fires give_complete_donation once per
	 * donation for both v2 and v3 (visual builder) forms, via its legacy
	 * give_update_payment_status listener. It is guarded by completed_date, so
	 * it never fires twice.
	 * Note: if a gateway completes the donation by webhook, the request is
	 * Stripe's, not the donor's. Logged-in donors still get it, because the
	 * queue is keyed to their user ID. A guest's cookie can't be reached from a
	 * webhook, so that event is lost.
	 */
	public static function on_give_donation( $payment_id ) {
		$payment_id = (int) $payment_id;
		if ( ! $payment_id || ! self::once( 'give:' . $payment_id ) ) {
			return;
		}

		$value    = function_exists( 'give_get_payment_total' ) ? give_get_payment_total( $payment_id ) : 0;
		$currency = function_exists( 'give_get_payment_currency_code' ) ? give_get_payment_currency_code( $payment_id ) : 'USD';

		$params = array(
			'value'    => round( (float) $value, 2 ),
			'currency' => strtoupper( self::clean( $currency ? $currency : 'USD' ) ),
		);

		$user_id = function_exists( 'give_get_payment_user_id' ) ? (int) give_get_payment_user_id( $payment_id ) : 0;
		if ( $user_id > 0 ) {
			self::queue_for_user( $user_id, 'donate', $params );
		} else {
			self::queue_for_guest( 'donate', $params );
		}
	}

	/* =====================================================================
	 * Queue storage
	 * ===================================================================== */

	private static function queue_for_user( $user_id, $name, array $params ) {
		$queue   = get_user_meta( $user_id, self::META_KEY, true );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = array( 'name' => $name, 'params' => $params, 't' => time() );
		update_user_meta( $user_id, self::META_KEY, array_slice( $queue, -self::MAX_QUEUE ) );
	}

	private static function queue_for_guest( $name, array $params ) {
		$key = self::guest_key( true );
		if ( ! $key ) {
			return; // Headers already sent; nowhere to remember the visitor.
		}
		$queue   = get_transient( self::TRANSIENT . $key );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = array( 'name' => $name, 'params' => $params, 't' => time() );
		set_transient( self::TRANSIENT . $key, array_slice( $queue, -self::MAX_QUEUE ), self::GUEST_TTL );
	}

	/** Read and delete in one step, so each event is delivered once. */
	private static function pop_user_queue( $user_id ) {
		$queue = get_user_meta( $user_id, self::META_KEY, true );
		if ( '' === $queue || false === $queue ) {
			return array();
		}
		delete_user_meta( $user_id, self::META_KEY );
		return self::fresh( $queue );
	}

	private static function pop_guest_queue( $key ) {
		$queue = get_transient( self::TRANSIENT . $key );
		delete_transient( self::TRANSIENT . $key );
		return self::fresh( $queue );
	}

	/** Drop anything older than the guest TTL (e.g. events queued while Site Kit excluded the user). */
	private static function fresh( $queue ) {
		if ( ! is_array( $queue ) ) {
			return array();
		}
		$cutoff = time() - self::GUEST_TTL;
		return array_values( array_filter( $queue, function ( $e ) use ( $cutoff ) {
			return is_array( $e ) && ! empty( $e['name'] ) && ( empty( $e['t'] ) || $e['t'] >= $cutoff );
		} ) );
	}

	/** Get (and optionally create) the guest's random queue key. */
	private static function guest_key( $create = false ) {
		if ( self::$guest_key ) {
			return self::$guest_key;
		}
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( preg_match( '/^[a-f0-9]{32}$/', $cookie ) ) {
			return self::$guest_key = $cookie;
		}
		if ( ! $create || headers_sent() ) {
			return '';
		}
		$key = bin2hex( random_bytes( 16 ) );
		// Not HttpOnly: the front-end script checks that the cookie exists before calling admin-ajax.
		setcookie( self::COOKIE, $key, array(
			'expires'  => time() + self::GUEST_TTL,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => (string) COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		) );
		return self::$guest_key = $key;
	}

	/* =====================================================================
	 * Consumers
	 * ===================================================================== */

	private static function is_front_end_page() {
		return ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! is_feed() && ! is_embed();
	}

	private static function member_status() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		return ( function_exists( 'pmpro_hasMembershipLevel' ) && pmpro_hasMembershipLevel() ) ? 'member' : 'account_only';
	}

	/**
	 * Consent mode, tied to the theme's cookie banner.
	 *
	 * Printed just before Site Kit's gtag.js, so it runs before GA's config.
	 * Every visitor starts with analytics and ad storage "denied", and GA sets
	 * no cookies. It reads the banner's saved choice from localStorage
	 * (`tclas_consent` = {analytics, marketing}) and grants what was accepted.
	 * It then listens for the banner's `tclas:consent` event, so a choice made
	 * on this page applies right away. While storage is denied, GA sends only
	 * cookieless pings (Google's "advanced" consent mode).
	 * If the theme renames that key or event, update both here.
	 */
	public static function add_consent_default() {
		if ( ! wp_script_is( 'google_gtagjs', 'registered' ) ) {
			return; // Site Kit isn't printing GA on this request.
		}
		$cfg = wp_json_encode( array( 'key' => 'tclas_consent', 'event' => 'tclas:consent' ), self::JSON_FLAGS );
		$js  = "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}" .
			"(function(c){function st(d){d=d||{};var a=d.analytics?'granted':'denied',m=d.marketing?'granted':'denied';" .
			"return{analytics_storage:a,ad_storage:m,ad_user_data:m,ad_personalization:m};}" .
			"var saved=null;try{saved=JSON.parse(localStorage.getItem(c.key)||'null');}catch(e){}" .
			"gtag('consent','default',st(saved));" .
			"window.addEventListener(c.event,function(e){gtag('consent','update',st(e&&e.detail));});})({$cfg});";
		wp_add_inline_script( 'google_gtagjs', $js, 'before' );
	}

	/** 4a. Put member_status into Site Kit's gtag config so page_view carries it. */
	public static function add_user_properties_to_config( $opt ) {
		$status = self::member_status();
		if ( $status ) {
			$opt = is_array( $opt ) ? $opt : array();
			$opt['user_properties'] = array_merge(
				isset( $opt['user_properties'] ) && is_array( $opt['user_properties'] ) ? $opt['user_properties'] : array(),
				array( 'member_status' => $status )
			);
		}
		return $opt;
	}

	/** 4b. Also set it in wp_head so every later event on the page carries it. */
	public static function print_user_property() {
		$status = self::member_status();
		if ( ! $status || ! self::is_front_end_page() ) {
			return;
		}
		$props = wp_json_encode( array( 'member_status' => $status ), self::JSON_FLAGS );
		self::script( "if(typeof gtag==='function'){gtag('set','user_properties',{$props});}" );
	}

	public static function print_footer_scripts() {
		if ( ! self::is_front_end_page() ) {
			return;
		}

		// Logged-in: print queued events inline (logged-in pages are never page-cached).
		$user_id = get_current_user_id();
		if ( $user_id ) {
			$events = self::pop_user_queue( $user_id );
			if ( $events ) {
				$json = wp_json_encode( self::for_js( $events ), self::JSON_FLAGS );
				self::script( "(function(q){if(typeof gtag!=='function')return;q.forEach(function(e){gtag('event',e.name,e.params);});})({$json});" );
			}
		} else {
			// Logged-out: the same script on every page, so it is safe to cache. It only calls admin-ajax when the cookie is present.
			$cfg = wp_json_encode( array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => self::AJAX_ACTION,
				'cookie' => self::COOKIE,
			), self::JSON_FLAGS );
			self::script(
				"(function(c){if(document.cookie.indexOf(c.cookie+'=')===-1||typeof gtag!=='function'||!window.fetch)return;" .
				"var b=new URLSearchParams();b.append('action',c.action);" .
				"fetch(c.url,{method:'POST',credentials:'same-origin',body:b})" .
				".then(function(r){return r.ok?r.json():null;})" .
				".then(function(r){if(!r||!r.success||!Array.isArray(r.data))return;r.data.forEach(function(e){gtag('event',e.name,e.params);});})" .
				".catch(function(){});})({$cfg});"
			);
		}

		// 3b. donate from the Stripe Payment Link return (/donate/?thanks=1&session_id=cs_...).
		if ( is_page( 'donate' ) ) {
			$cfg = wp_json_encode( array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => self::DONATE_AJAX,
			), self::JSON_FLAGS );
			self::script(
				"(function(c){var m=/[?&]session_id=(cs_[A-Za-z0-9_]+)/.exec(location.search);if(!m)return;" .
				"try{var u=new URL(location.href);u.searchParams.delete('session_id');history.replaceState(null,'',u.toString());}catch(e){}" .
				"if(typeof gtag!=='function'||!window.fetch)return;" .
				"var b=new URLSearchParams();b.append('action',c.action);b.append('session_id',m[1]);" .
				"fetch(c.url,{method:'POST',credentials:'same-origin',body:b})" .
				".then(function(r){return r.ok?r.json():null;})" .
				".then(function(r){if(!r||!r.success||!Array.isArray(r.data))return;r.data.forEach(function(e){gtag('event',e.name,e.params);});})" .
				".catch(function(){});})({$cfg});"
			);
		}

		// 5. map_interact on the ancestral map template.
		if ( is_page_template( 'page-templates/page-map.php' ) ) {
			$cfg = wp_json_encode( array( 'id' => 'tclas-ancestor-map' ), self::JSON_FLAGS );
			self::script(
				"(function(c){var el=document.getElementById(c.id);if(!el)return;var done=false;" .
				"var ev=['pointerdown','wheel','keydown','touchstart'];" .
				"function f(e){if(done)return;done=true;ev.forEach(function(t){el.removeEventListener(t,f,true);});" .
				"if(typeof gtag==='function'){gtag('event','map_interact',{interaction_type:e.type});}}" .
				"ev.forEach(function(t){el.addEventListener(t,f,{capture:true,passive:true});});})({$cfg});"
			);
		}
	}

	/** admin-ajax: return and delete the guest's queued events. */
	public static function ajax_pop() {
		nocache_headers();
		$key = self::guest_key( false );
		$events = $key ? self::pop_guest_queue( $key ) : array();
		if ( $key && ! headers_sent() ) {
			setcookie( self::COOKIE, '', array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			) );
		}
		wp_send_json_success( self::for_js( $events ) );
	}

	/**
	 * admin-ajax: verify a Stripe Checkout Session from the donate link and return
	 * a donate event exactly once per session. Every failure returns an empty list.
	 */
	public static function ajax_stripe_donation() {
		nocache_headers();
		$none = function () {
			wp_send_json_success( array() );
		};

		$sid = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- public, idempotent; no nonce in cacheable pages.
		if ( ! preg_match( '/^cs_(live|test)_[A-Za-z0-9]{10,200}$/', $sid, $m ) ) {
			$none();
		}
		$live     = ( 'live' === $m[1] );
		$done_key = self::DONE_OPTION . md5( $sid );
		if ( false !== get_option( $done_key, false ) ) {
			$none(); // Already counted (refresh, back button, second tab).
		}

		// Throttle Stripe lookups per IP so the endpoint can't be used to hammer the API.
		$ip_key = 'tclas_ga_thr_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' );
		$hits   = (int) get_transient( $ip_key );
		if ( $hits >= 20 ) {
			$none();
		}
		set_transient( $ip_key, $hits + 1, HOUR_IN_SECONDS );

		$key = self::stripe_key( $live );
		if ( ! $key ) {
			$none();
		}

		$res = wp_remote_get( 'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $sid ), array(
			'timeout' => 8,
			'headers' => array( 'Authorization' => 'Bearer ' . $key ),
		) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$none();
		}
		$s = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $s ) || 'paid' !== ( isset( $s['payment_status'] ) ? $s['payment_status'] : '' ) ) {
			$none();
		}

		// Only sessions from the donate Payment Link. Test mode accepts any Payment Link, for sandbox testing.
		$plink   = isset( $s['payment_link'] ) ? (string) $s['payment_link'] : '';
		$allowed = (array) apply_filters( 'tclas_ga_donate_payment_links', array( self::DONATE_LINK ) );
		if ( '' === $plink || ( $live && ! in_array( $plink, $allowed, true ) ) ) {
			$none();
		}

		// add_option() fails if the row exists, so two simultaneous requests can't both count it.
		if ( ! add_option( $done_key, time(), '', false ) ) {
			$none();
		}

		$currency = strtoupper( isset( $s['currency'] ) ? (string) $s['currency'] : 'usd' );
		$amount   = isset( $s['amount_total'] ) ? (int) $s['amount_total'] : 0;
		$zero_dec = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
		$value    = in_array( $currency, $zero_dec, true ) ? $amount : $amount / 100;

		wp_send_json_success( array(
			array(
				'name'   => 'donate',
				'params' => array(
					'value'          => round( (float) $value, 2 ),
					'currency'       => self::clean( $currency ),
					'transaction_id' => self::clean( $sid ),
				),
			),
		) );
	}

	/**
	 * Stripe secret key for reading Checkout Sessions. Reuses what PMPro stores
	 * (Stripe Connect token, else legacy key). Define TCLAS_GA_STRIPE_KEY (live)
	 * or TCLAS_GA_STRIPE_TEST_KEY to override.
	 */
	private static function stripe_key( $live ) {
		$const = $live ? 'TCLAS_GA_STRIPE_KEY' : 'TCLAS_GA_STRIPE_TEST_KEY';
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		$prefix     = $live ? 'sk_live_' : 'sk_test_';
		$candidates = array(
			get_option( $live ? 'pmpro_live_stripe_connect_secretkey' : 'pmpro_sandbox_stripe_connect_secretkey' ),
			get_option( 'pmpro_stripe_secretkey' ),
		);
		foreach ( $candidates as $k ) {
			if ( is_string( $k ) && 0 === strpos( $k, $prefix ) ) {
				return $k;
			}
		}
		return '';
	}

	/* =====================================================================
	 * Helpers
	 * ===================================================================== */

	private static function for_js( array $events ) {
		return array_map( function ( $e ) {
			return array(
				'name'   => (string) $e['name'],
				'params' => isset( $e['params'] ) && is_array( $e['params'] ) ? $e['params'] : array(),
			);
		}, $events );
	}

	private static function clean( $s ) {
		return trim( wp_strip_all_tags( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) ) );
	}

	private static function once( $key ) {
		if ( isset( self::$seen[ $key ] ) ) {
			return false;
		}
		return self::$seen[ $key ] = true;
	}

	private static function script( $js ) {
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( $js, array( 'id' => 'tclas-ga-' . substr( md5( $js ), 0, 8 ) ) );
		} else {
			echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from wp_json_encode only.
		}
	}
}

TCLAS_Analytics::init();
