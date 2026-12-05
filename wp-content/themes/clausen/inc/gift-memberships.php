<?php
/**
 * Gift memberships
 *
 * A giver buys one year of membership for someone else at /gift/.
 *
 *   1. /gift/ form  → a "pending" row in wp_tclas_gifts
 *   2. Stripe Checkout Session (created here, plain REST calls; no stripe-php)
 *   3. Paid → fulfil: single-use PMPro discount code (100% off, 1 year),
 *      confirmation to the giver, delivery (now / on a date / to the giver)
 *   4. Recipient claims at /gift/?claim=CODE → the normal PMPro checkout with
 *      the code filled in, $0, no card fields
 *   5. Unclaimed: reminder to whoever holds the gift at 1, 2, 3 and 4 weeks
 *      after delivery, then one notice to the giver
 *
 * Payment is confirmed when Stripe sends the giver back to /gift/ (success
 * URL), and by a 15-minute sweep for anyone who closed the tab first. There is
 * no webhook. Gifts never touch the giver's own account: the giver doesn't
 * need one, and an existing member buying a gift keeps their membership.
 *
 * Related: inc/gift-card.php (PDF), inc/gift-emails.php (emails),
 * page-templates/page-gift.php (the page), inc/pmpro-checkout.php (no
 * auto-renew on gift checkouts).
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

const TCLAS_GM_DB_VERSION     = '1.1'; // 1.1: design column.
const TCLAS_GM_REMINDERS      = 4;  // weekly reminders before the giver is told
const TCLAS_GM_REMINDER_DAYS  = 7;
const TCLAS_GM_CODE_DAYS      = 365; // claim window, from purchase
const TCLAS_GM_MESSAGE_MAX    = 500;
const TCLAS_GM_NAME_MAX       = 60; // names on the card, one line
const TCLAS_GM_PENDING_HOURS  = 48;  // unpaid rows older than this are abandoned

/**
 * Levels that can be given, in display order. Prices come from PMPro so they
 * always match joining yourself. Benefactor is excluded (variable amount) and
 * so is the free Household Member level.
 *
 * @return int[]
 */
function tclas_gm_level_ids(): array {
	return [ TCLAS_LEVEL_INDIVIDUAL, TCLAS_LEVEL_HOUSEHOLD, TCLAS_LEVEL_STUDENT ];
}

/**
 * Giftable levels with name, price and a one-line description.
 *
 * @return array<int,array{id:int,name:string,price:float,blurb:string}>
 */
function tclas_gm_levels(): array {
	$blurbs = [
		TCLAS_LEVEL_INDIVIDUAL => __( 'One year of membership for one person.', 'tclas' ),
		TCLAS_LEVEL_HOUSEHOLD  => __( 'One year for a household of up to four adults, each with their own login.', 'tclas' ),
		TCLAS_LEVEL_STUDENT    => __( 'One year for a student or a senior.', 'tclas' ),
	];
	$out = [];
	foreach ( tclas_gm_level_ids() as $id ) {
		$level = function_exists( 'pmpro_getLevel' ) ? pmpro_getLevel( $id ) : null;
		if ( ! $level ) {
			continue;
		}
		$out[ $id ] = [
			'id'    => $id,
			'name'  => (string) $level->name,
			'price' => round( (float) $level->initial_payment, 2 ),
			'blurb' => $blurbs[ $id ] ?? '',
		];
	}
	return $out;
}

function tclas_gm_level_name( int $level_id ): string {
	$levels = tclas_gm_levels();
	return isset( $levels[ $level_id ] ) ? $levels[ $level_id ]['name'] : __( 'Membership', 'tclas' );
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 1 — Table
// ═══════════════════════════════════════════════════════════════════════════

function tclas_gm_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'tclas_gift_memberships';
}

/**
 * Create/upgrade the gifts table. All datetimes are UTC; deliver_on is a
 * site-local calendar date.
 */
function tclas_gm_create_table(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = tclas_gm_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		token char(32) NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'pending',
		level_id int(11) unsigned NOT NULL,
		amount decimal(10,2) NOT NULL DEFAULT 0,
		giver_name varchar(191) NOT NULL,
		giver_email varchar(191) NOT NULL,
		recipient_name varchar(191) NOT NULL,
		recipient_email varchar(191) NOT NULL DEFAULT '',
		message text NULL,
		design varchar(40) NOT NULL DEFAULT '',
		delivery varchar(10) NOT NULL DEFAULT 'now',
		deliver_on date NULL,
		stripe_session_id varchar(255) NOT NULL DEFAULT '',
		stripe_payment_intent varchar(255) NOT NULL DEFAULT '',
		code_id bigint(20) unsigned NOT NULL DEFAULT 0,
		code varchar(32) NOT NULL DEFAULT '',
		paid_at datetime NULL,
		delivered_at datetime NULL,
		redeemed_at datetime NULL,
		redeemed_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		reminders_sent tinyint(3) unsigned NOT NULL DEFAULT 0,
		last_reminder_at datetime NULL,
		giver_alerted_at datetime NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY token (token),
		KEY status (status),
		KEY code (code)
	) {$charset};" );
	update_option( 'tclas_gm_db_version', TCLAS_GM_DB_VERSION, false );
}

add_action( 'init', function () {
	if ( get_option( 'tclas_gm_db_version' ) !== TCLAS_GM_DB_VERSION ) {
		tclas_gm_create_table();
	}
}, 5 );

function tclas_gm_get( int $id ): ?object {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tclas_gm_table() . ' WHERE id = %d', $id ) );
	return $row ?: null;
}

function tclas_gm_get_by_token( string $token ): ?object {
	global $wpdb;
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tclas_gm_table() . ' WHERE token = %s', $token ) );
	return $row ?: null;
}

function tclas_gm_get_by_code( string $code ): ?object {
	global $wpdb;
	$code = tclas_gm_normalise_code( $code );
	if ( '' === $code ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tclas_gm_table() . ' WHERE code = %s', $code ) );
	return $row ?: null;
}

function tclas_gm_update( int $id, array $data ): void {
	global $wpdb;
	$wpdb->update( tclas_gm_table(), $data, [ 'id' => $id ] );
}

/** Who gets reminders: the recipient if we have their email, else the giver. */
function tclas_gm_holder_email( object $gift ): string {
	return ( 'self' !== $gift->delivery && '' !== $gift->recipient_email ) ? $gift->recipient_email : $gift->giver_email;
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 2 — URLs
// ═══════════════════════════════════════════════════════════════════════════

function tclas_gm_page_url( array $args = [] ): string {
	$url = home_url( '/gift/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/** The claim link printed in the QR code and the emails. */
function tclas_gm_claim_url( string $code ): string {
	return tclas_gm_page_url( [ 'claim' => $code ] );
}

/** The giver's private link to their card (token-gated). */
function tclas_gm_card_url( object $gift ): string {
	return tclas_gm_page_url( [ 'card' => $gift->token ] );
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 3 — Stripe (REST, using PMPro's connected account)
// ═══════════════════════════════════════════════════════════════════════════

/** True when PMPro is pointed at Stripe's live environment. */
function tclas_gm_stripe_is_live(): bool {
	return 'live' === get_option( 'pmpro_gateway_environment' );
}

/**
 * The secret key PMPro itself would use (API keys if set up that way,
 * otherwise the Stripe Connect key for the current environment).
 */
function tclas_gm_stripe_secret(): string {
	if ( class_exists( 'PMProGateway_stripe' ) && method_exists( 'PMProGateway_stripe', 'using_api_keys' ) && PMProGateway_stripe::using_api_keys() ) {
		return (string) get_option( 'pmpro_stripe_secretkey' );
	}
	return (string) ( tclas_gm_stripe_is_live()
		? get_option( 'pmpro_live_stripe_connect_secretkey' )
		: get_option( 'pmpro_sandbox_stripe_connect_secretkey' ) );
}

/**
 * Call the Stripe API.
 *
 * @return array|WP_Error Decoded response.
 */
function tclas_gm_stripe( string $method, string $path, array $params = [], string $idempotency_key = '' ) {
	$key = tclas_gm_stripe_secret();
	if ( '' === $key ) {
		return new WP_Error( 'tclas_gm_stripe', 'Stripe is not connected.' );
	}
	$headers = [ 'Authorization' => 'Bearer ' . $key ];
	if ( $idempotency_key ) {
		$headers['Idempotency-Key'] = $idempotency_key;
	}
	$url  = 'https://api.stripe.com/v1/' . ltrim( $path, '/' );
	$args = [ 'method' => $method, 'headers' => $headers, 'timeout' => 20 ];
	if ( 'GET' === $method ) {
		if ( $params ) {
			$url .= '?' . http_build_query( $params );
		}
	} else {
		$args['body'] = http_build_query( $params );
	}
	$res = wp_remote_request( $url, $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	$code = wp_remote_retrieve_response_code( $res );
	if ( $code >= 400 || ! is_array( $body ) ) {
		$msg = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
		return new WP_Error( 'tclas_gm_stripe', $msg );
	}
	return $body;
}

/**
 * Create the Checkout Session for a pending gift.
 *
 * @return string|WP_Error The Stripe-hosted payment URL.
 */
function tclas_gm_create_session( object $gift ) {
	$level_name = tclas_gm_level_name( (int) $gift->level_id );
	$success    = tclas_gm_page_url( [ 'gift' => $gift->token ] ) . '&session_id={CHECKOUT_SESSION_ID}';
	$params     = [
		'mode'                => 'payment',
		'customer_email'      => $gift->giver_email,
		'client_reference_id' => 'tclas-gift-' . $gift->id,
		'success_url'         => $success,
		'cancel_url'          => tclas_gm_page_url( [ 'cancelled' => $gift->token ] ),
		'metadata'            => [ 'tclas_gm_id' => (string) $gift->id ],
		'payment_intent_data' => [
			/* translators: %s: level name */
			'description' => sprintf( 'TCLAS gift membership (%s)', $level_name ),
			'metadata'    => [ 'tclas_gm_id' => (string) $gift->id ],
		],
		'line_items'          => [
			[
				'quantity'   => 1,
				'price_data' => [
					'currency'     => 'usd',
					'unit_amount'  => (int) round( (float) $gift->amount * 100 ),
					'product_data' => [
						/* translators: %s: level name */
						'name'        => sprintf( __( 'Gift membership: %s', 'tclas' ), $level_name ),
						/* translators: %s: recipient name */
						'description' => sprintf( __( 'One year of TCLAS membership for %s', 'tclas' ), $gift->recipient_name ),
					],
				],
			],
		],
	];
	$session = tclas_gm_stripe( 'POST', 'checkout/sessions', $params, 'tclas-gift-session-' . $gift->id . '-' . $gift->token );
	if ( is_wp_error( $session ) ) {
		return $session;
	}
	tclas_gm_update( (int) $gift->id, [ 'stripe_session_id' => (string) $session['id'] ] );
	return (string) $session['url'];
}

/**
 * Ask Stripe whether a gift's session has been paid; fulfil if so.
 * Safe to call any number of times.
 *
 * @return string 'paid' | 'unpaid' | 'expired' | 'error'
 */
function tclas_gm_check_payment( object $gift ): string {
	if ( 'pending' !== $gift->status ) {
		return 'paid' === $gift->status || 'delivered' === $gift->status || 'redeemed' === $gift->status ? 'paid' : 'expired';
	}
	if ( '' === $gift->stripe_session_id ) {
		return 'unpaid';
	}
	$session = tclas_gm_stripe( 'GET', 'checkout/sessions/' . rawurlencode( $gift->stripe_session_id ) );
	if ( is_wp_error( $session ) ) {
		return 'error';
	}
	if ( (string) ( $session['metadata']['tclas_gm_id'] ?? '' ) !== (string) $gift->id ) {
		return 'error';
	}
	if ( 'paid' === ( $session['payment_status'] ?? '' ) && (int) $session['amount_total'] === (int) round( (float) $gift->amount * 100 ) ) {
		tclas_gm_fulfil( (int) $gift->id, (string) ( $session['payment_intent'] ?? '' ) );
		return 'paid';
	}
	return 'expired' === ( $session['status'] ?? '' ) ? 'expired' : 'unpaid';
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 4 — Fulfilment: code, confirmation, delivery
// ═══════════════════════════════════════════════════════════════════════════

/** Codes look like TCLAS-7KQ3-M9XP: no 0/O, 1/I/L, so they read aloud cleanly. */
function tclas_gm_new_code(): string {
	global $wpdb;
	$alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
	do {
		$raw = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$raw .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
		}
		$code   = 'TCLAS-' . substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 4 );
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->pmpro_discount_codes} WHERE code = %s", $code ) );
	} while ( $exists );
	return $code;
}

/** Uppercase, strip spaces; accepts "tclas 7kq3 m9xp" as typed from a card. */
function tclas_gm_normalise_code( string $code ): string {
	$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $code ) );
	if ( ! preg_match( '/^TCLAS([A-Z0-9]{4})([A-Z0-9]{4})$/', $code, $m ) ) {
		return '';
	}
	return 'TCLAS-' . $m[1] . '-' . $m[2];
}

/**
 * Create the single-use PMPro discount code: the level for $0, one year,
 * no recurring billing, valid for TCLAS_GM_CODE_DAYS.
 *
 * @return array{id:int,code:string}
 */
function tclas_gm_create_discount_code( object $gift ): array {
	global $wpdb;
	$code    = tclas_gm_new_code();
	$today   = current_time( 'Y-m-d' );
	$expires = gmdate( 'Y-m-d', strtotime( $today . ' +' . TCLAS_GM_CODE_DAYS . ' days' ) );
	$wpdb->insert( $wpdb->pmpro_discount_codes, [
		'code'             => $code,
		'starts'           => $today,
		'expires'          => $expires,
		'uses'             => 1,
		'one_use_per_user' => 1,
	] );
	$code_id = (int) $wpdb->insert_id;
	$wpdb->insert( $wpdb->pmpro_discount_codes_levels, [
		'code_id'           => $code_id,
		'level_id'          => (int) $gift->level_id,
		'initial_payment'   => 0,
		'billing_amount'    => 0,
		'cycle_number'      => 0,
		'cycle_period'      => '',
		'billing_limit'     => 0,
		'trial_amount'      => 0,
		'trial_limit'       => 0,
		'expiration_number' => 1,
		'expiration_period' => 'Year',
	] );
	return [ 'id' => $code_id, 'code' => $code ];
}

/** The date a gift's code stops working, site-local, e.g. "November 22, 2027". */
function tclas_gm_claim_by( object $gift ): string {
	global $wpdb;
	$expires = $gift->code_id ? $wpdb->get_var( $wpdb->prepare( "SELECT expires FROM {$wpdb->pmpro_discount_codes} WHERE id = %d", (int) $gift->code_id ) ) : '';
	return $expires ? date_i18n( get_option( 'date_format' ), strtotime( $expires ) ) : '';
}

/**
 * Mark a pending gift paid and do everything that follows. The conditional
 * UPDATE makes this run once even if the success page and the sweep race.
 */
function tclas_gm_fulfil( int $gift_id, string $payment_intent = '' ): void {
	global $wpdb;
	$claimed = $wpdb->query( $wpdb->prepare(
		'UPDATE ' . tclas_gm_table() . " SET status = 'paid', paid_at = %s, stripe_payment_intent = %s WHERE id = %d AND status = 'pending'",
		current_time( 'mysql', true ),
		$payment_intent,
		$gift_id
	) );
	if ( 1 !== (int) $claimed ) {
		return;
	}
	$gift = tclas_gm_get( $gift_id );
	$code = tclas_gm_create_discount_code( $gift );
	tclas_gm_update( $gift_id, [ 'code_id' => $code['id'], 'code' => $code['code'] ] );
	$gift = tclas_gm_get( $gift_id );

	tclas_gm_email_giver_confirmation( $gift );

	if ( tclas_gm_due_for_delivery( $gift ) ) {
		tclas_gm_deliver( $gift );
	}
}

function tclas_gm_due_for_delivery( object $gift ): bool {
	if ( 'paid' !== $gift->status ) {
		return false;
	}
	if ( 'date' !== $gift->delivery ) {
		return true; // "now" and "self" go straight away.
	}
	return ! empty( $gift->deliver_on ) && $gift->deliver_on <= current_time( 'Y-m-d' );
}

/**
 * Deliver: email the recipient (with the card), or for "send it to me" the
 * card already went with the giver's confirmation, so just start the clock.
 */
function tclas_gm_deliver( object $gift ): void {
	global $wpdb;
	$claimed = $wpdb->query( $wpdb->prepare(
		'UPDATE ' . tclas_gm_table() . " SET status = 'delivered', delivered_at = %s WHERE id = %d AND status = 'paid'",
		current_time( 'mysql', true ),
		(int) $gift->id
	) );
	if ( 1 !== (int) $claimed ) {
		return;
	}
	if ( 'self' !== $gift->delivery ) {
		tclas_gm_email_recipient( tclas_gm_get( (int) $gift->id ) );
	}
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 5 — The /gift/ page: form submit, success return, claim, card
// ═══════════════════════════════════════════════════════════════════════════

/** Values the form re-renders with (after an error or a cancelled payment). */
function tclas_gm_form_state(): array {
	return $GLOBALS['tclas_gm_form'] ?? [ 'values' => [], 'errors' => [] ];
}

function tclas_gm_is_gift_page(): bool {
	return is_page_template( 'page-templates/page-gift.php' );
}

add_action( 'template_redirect', 'tclas_gm_route' );

function tclas_gm_route(): void {
	if ( ! tclas_gm_is_gift_page() ) {
		return;
	}
	nocache_headers();

	// Card PDF for the giver.
	if ( isset( $_GET['card'] ) ) {
		$gift = tclas_gm_get_by_token( sanitize_text_field( wp_unslash( $_GET['card'] ) ) );
		if ( $gift && in_array( $gift->status, [ 'paid', 'delivered', 'redeemed' ], true ) ) {
			tclas_gm_stream_card( $gift );
			exit;
		}
		wp_safe_redirect( tclas_gm_page_url() );
		exit;
	}

	// Claim: send a good code to checkout, otherwise fall through to a message.
	if ( isset( $_GET['claim'] ) ) {
		$result = tclas_gm_claim_status( sanitize_text_field( wp_unslash( $_GET['claim'] ) ) );
		if ( 'ok' === $result['status'] ) {
			$gift = $result['gift'];
			wp_safe_redirect( pmpro_url( 'checkout', '?pmpro_level=' . (int) $gift->level_id . '&pmpro_discount_code=' . rawurlencode( $gift->code ), 'https' ) );
			exit;
		}
		$GLOBALS['tclas_gm_claim'] = $result;
		return;
	}

	// Back from Stripe.
	if ( isset( $_GET['gift'] ) ) {
		$gift = tclas_gm_get_by_token( sanitize_text_field( wp_unslash( $_GET['gift'] ) ) );
		if ( ! $gift ) {
			wp_safe_redirect( tclas_gm_page_url() );
			exit;
		}
		$sid = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : '';
		if ( 'pending' === $gift->status && $sid && hash_equals( $gift->stripe_session_id, $sid ) ) {
			tclas_gm_check_payment( $gift );
			$gift = tclas_gm_get( (int) $gift->id );
		}
		$GLOBALS['tclas_gm_thanks'] = $gift;
		return;
	}

	// Payment cancelled: refill the form from the pending row.
	if ( isset( $_GET['cancelled'] ) ) {
		$gift = tclas_gm_get_by_token( sanitize_text_field( wp_unslash( $_GET['cancelled'] ) ) );
		if ( $gift && 'pending' === $gift->status ) {
			$GLOBALS['tclas_gm_form'] = [
				'values'    => [
					'level_id'        => (int) $gift->level_id,
					'giver_name'      => $gift->giver_name,
					'giver_email'     => $gift->giver_email,
					'recipient_name'  => $gift->recipient_name,
					'recipient_email' => $gift->recipient_email,
					'message'         => (string) $gift->message,
					'delivery'        => $gift->delivery,
					'deliver_on'      => (string) $gift->deliver_on,
					'design'          => (string) $gift->design,
				],
				'errors'    => [],
				'cancelled' => true,
			];
		}
		return;
	}

	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['tclas_gm_nonce'] ) ) {
		tclas_gm_handle_submit();
	}
}

/**
 * Validate the form, save a pending gift, send the giver to Stripe.
 * On any problem, leaves errors in $GLOBALS['tclas_gm_form'] and returns.
 */
function tclas_gm_handle_submit(): void {
	$errors = [];
	$in     = static function ( string $k ): string {
		return isset( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
	};
	$values = [
		'level_id'        => (int) $in( 'level_id' ),
		'giver_name'      => $in( 'giver_name' ),
		'giver_email'     => sanitize_email( $in( 'giver_email' ) ),
		'recipient_name'  => $in( 'recipient_name' ),
		'recipient_email' => sanitize_email( $in( 'recipient_email' ) ),
		'message'         => isset( $_POST['message'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) ) : '',
		'delivery'        => $in( 'delivery' ),
		'deliver_on'      => $in( 'deliver_on' ),
		'design'          => sanitize_key( $in( 'design' ) ),
	];
	// Unknown or missing design: fall back to the default card (no error; it's cosmetic).
	if ( ! isset( tclas_gm_card_designs()[ $values['design'] ] ) ) {
		$values['design'] = tclas_gm_card_default_design();
	}
	$GLOBALS['tclas_gm_form'] = [ 'values' => $values, 'errors' => [] ];

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tclas_gm_nonce'] ) ), 'tclas_gm_start' ) ) {
		$errors['form'] = __( 'Your session timed out. Please try again.', 'tclas' );
	}
	// Honeypot: real people never see or fill this field.
	if ( '' !== $in( 'tclas_gm_website' ) ) {
		$errors['form'] = __( 'Something went wrong. Please try again.', 'tclas' );
	}
	// Ten attempts an hour per address is plenty for a person.
	$ip_key = 'tclas_gm_rate_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$tries  = (int) get_transient( $ip_key );
	if ( $tries >= 10 ) {
		$errors['form'] = __( 'Too many attempts. Please wait a little and try again.', 'tclas' );
	}
	set_transient( $ip_key, $tries + 1, HOUR_IN_SECONDS );

	$levels = tclas_gm_levels();
	if ( ! isset( $levels[ $values['level_id'] ] ) ) {
		$errors['level_id'] = __( 'Choose a membership.', 'tclas' );
	}
	if ( '' === $values['recipient_name'] ) {
		$errors['recipient_name'] = __( 'Enter the name of the person you’re giving it to.', 'tclas' );
	} elseif ( mb_strlen( $values['recipient_name'] ) > TCLAS_GM_NAME_MAX ) {
		/* translators: %d: max characters */
		$errors['recipient_name'] = sprintf( __( 'Keep the name to %d characters so it fits on the card.', 'tclas' ), TCLAS_GM_NAME_MAX );
	}
	if ( ! in_array( $values['delivery'], [ 'now', 'date', 'self' ], true ) ) {
		$errors['delivery'] = __( 'Choose how to deliver the gift.', 'tclas' );
	}
	if ( 'self' !== $values['delivery'] && ! is_email( $values['recipient_email'] ) ) {
		$errors['recipient_email'] = __( 'Enter their email address so we can send it.', 'tclas' );
	}
	if ( 'self' === $values['delivery'] ) {
		$values['recipient_email'] = '';
	}
	if ( 'date' === $values['delivery'] ) {
		$today = current_time( 'Y-m-d' );
		$max   = gmdate( 'Y-m-d', strtotime( $today . ' +1 year' ) );
		$ok    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $values['deliver_on'] ) && checkdate( (int) substr( $values['deliver_on'], 5, 2 ), (int) substr( $values['deliver_on'], 8, 2 ), (int) substr( $values['deliver_on'], 0, 4 ) );
		if ( ! $ok || $values['deliver_on'] < $today || $values['deliver_on'] > $max ) {
			$errors['deliver_on'] = __( 'Choose a delivery date between today and a year from now.', 'tclas' );
		}
	} else {
		$values['deliver_on'] = '';
	}
	if ( mb_strlen( $values['message'] ) > TCLAS_GM_MESSAGE_MAX ) {
		/* translators: %d: max characters */
		$errors['message'] = sprintf( __( 'Keep the message to %d characters so it fits on the card.', 'tclas' ), TCLAS_GM_MESSAGE_MAX );
	}
	if ( '' === $values['giver_name'] ) {
		$errors['giver_name'] = __( 'Enter your name, so they know who it’s from.', 'tclas' );
	} elseif ( mb_strlen( $values['giver_name'] ) > TCLAS_GM_NAME_MAX ) {
		/* translators: %d: max characters */
		$errors['giver_name'] = sprintf( __( 'Keep the name to %d characters so it fits on the card.', 'tclas' ), TCLAS_GM_NAME_MAX );
	}
	if ( ! is_email( $values['giver_email'] ) ) {
		$errors['giver_email'] = __( 'Enter your email address for the receipt.', 'tclas' );
	}

	if ( $errors ) {
		$GLOBALS['tclas_gm_form'] = [ 'values' => $values, 'errors' => $errors ];
		return;
	}

	global $wpdb;
	$token = bin2hex( random_bytes( 16 ) );
	$wpdb->insert( tclas_gm_table(), [
		'token'           => $token,
		'status'          => 'pending',
		'level_id'        => $values['level_id'],
		'amount'          => $levels[ $values['level_id'] ]['price'],
		'giver_name'      => $values['giver_name'],
		'giver_email'     => $values['giver_email'],
		'recipient_name'  => $values['recipient_name'],
		'recipient_email' => $values['recipient_email'],
		'message'         => $values['message'],
		'design'          => $values['design'],
		'delivery'        => $values['delivery'],
		'deliver_on'      => $values['deliver_on'] ?: null,
		'created_at'      => current_time( 'mysql', true ),
	] );
	$gift = tclas_gm_get( (int) $wpdb->insert_id );
	$url  = $gift ? tclas_gm_create_session( $gift ) : new WP_Error( 'tclas_gift', 'insert failed' );
	if ( is_wp_error( $url ) ) {
		error_log( 'TCLAS gift: could not start payment: ' . $url->get_error_message() );
		$GLOBALS['tclas_gm_form'] = [
			'values' => $values,
			'errors' => [ 'form' => __( 'We couldn’t start the payment. Please try again in a minute, or email us if it keeps happening.', 'tclas' ) ],
		];
		return;
	}
	wp_redirect( $url, 303 ); // Stripe's domain, so not wp_safe_redirect.
	exit;
}

/**
 * Can this code be claimed?
 *
 * @return array{status:string,gift:?object} status: ok | unknown | claimed | cancelled | expired | not_yet
 */
function tclas_gm_claim_status( string $raw ): array {
	global $wpdb;
	$gift = tclas_gm_get_by_code( $raw );
	if ( ! $gift ) {
		return [ 'status' => 'unknown', 'gift' => null ];
	}
	if ( 'redeemed' === $gift->status ) {
		return [ 'status' => 'claimed', 'gift' => $gift ];
	}
	if ( 'cancelled' === $gift->status ) {
		return [ 'status' => 'cancelled', 'gift' => $gift ];
	}
	if ( ! in_array( $gift->status, [ 'paid', 'delivered' ], true ) ) {
		return [ 'status' => 'unknown', 'gift' => null ];
	}
	$uses = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->pmpro_discount_codes_uses} WHERE code_id = %d", (int) $gift->code_id ) );
	if ( $uses > 0 ) {
		return [ 'status' => 'claimed', 'gift' => $gift ];
	}
	$expires = $wpdb->get_var( $wpdb->prepare( "SELECT expires FROM {$wpdb->pmpro_discount_codes} WHERE id = %d", (int) $gift->code_id ) );
	if ( ! $expires || $expires < current_time( 'Y-m-d' ) ) {
		return [ 'status' => 'expired', 'gift' => $gift ];
	}
	return [ 'status' => 'ok', 'gift' => $gift ];
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 6 — Checkout: gift codes
// ═══════════════════════════════════════════════════════════════════════════

/** The gift behind the discount code on the current checkout, if any. */
function tclas_gm_for_checkout_level( $level ): ?object {
	if ( empty( $level ) || empty( $level->discount_code ) ) {
		return null;
	}
	$gift = tclas_gm_get_by_code( (string) $level->discount_code );
	return ( $gift && (int) $gift->code_id === (int) ( $level->code_id ?? 0 ) ) ? $gift : null;
}

function tclas_gm_is_gift_checkout(): bool {
	global $pmpro_level;
	return null !== tclas_gm_for_checkout_level( $pmpro_level );
}

/** A short "This is a gift from …" note above the checkout form. */
add_action( 'pmpro_checkout_before_form', function () {
	global $pmpro_level;
	$gift = tclas_gm_for_checkout_level( $pmpro_level );
	if ( ! $gift ) {
		return;
	}
	echo '<div class="tclas-alert tclas-alert--success tclas-gift-claim-note" role="status"><p>';
	printf(
		/* translators: 1: giver name, 2: level name */
		esc_html__( 'You’re claiming a gift from %1$s: one year of %2$s membership. There’s nothing to pay.', 'tclas' ),
		'<strong>' . esc_html( $gift->giver_name ) . '</strong>',
		esc_html( tclas_gm_level_name( (int) $gift->level_id ) )
	);
	echo '</p></div>';
} );

/*
 * A $0 checkout makes PMPro hide its "Billing Address" section, but this
 * theme collects the member's name (display name) and mailing address (the
 * annual member gift) there. On gift checkouts: show it, retitle it, and
 * require the same fields a paid checkout does.
 */
add_filter( 'body_class', function ( $classes ) {
	if ( function_exists( 'pmpro_is_checkout' ) && pmpro_is_checkout() && tclas_gm_is_gift_checkout() ) {
		$classes[] = 'tclas-gift-checkout';
	}
	return $classes;
} );

add_action( 'wp_head', function () {
	if ( function_exists( 'pmpro_is_checkout' ) && pmpro_is_checkout() && tclas_gm_is_gift_checkout() ) {
		// Beats PMPro's inline style="display:none" and its JS toggling.
		echo '<style>.tclas-gift-checkout #pmpro_billing_address_fields{display:block!important}</style>' . "\n";
	}
} );

add_filter( 'gettext_paid-memberships-pro', function ( $translation, $text ) {
	if ( 'Billing Address' === $text && did_action( 'wp' ) && function_exists( 'pmpro_is_checkout' ) && pmpro_is_checkout() && tclas_gm_is_gift_checkout() ) {
		return __( 'Your name and mailing address', 'tclas' );
	}
	return $translation;
}, 10, 2 );

add_filter( 'pmpro_registration_checks', function ( $ok ) {
	if ( ! $ok || ! tclas_gm_is_gift_checkout() ) {
		return $ok;
	}
	$required = [
		'bfirstname' => __( 'First Name', 'paid-memberships-pro' ),
		'blastname'  => __( 'Last Name', 'paid-memberships-pro' ),
		'baddress1'  => __( 'Address 1', 'paid-memberships-pro' ),
		'bcity'      => __( 'City', 'paid-memberships-pro' ),
		'bstate'     => __( 'State', 'paid-memberships-pro' ),
		'bzipcode'   => __( 'Postal Code', 'paid-memberships-pro' ),
		'bcountry'   => __( 'Country', 'paid-memberships-pro' ),
	];
	$missing = [];
	foreach ( $required as $field => $label ) {
		if ( empty( $_REQUEST[ $field ] ) || '' === trim( (string) wp_unslash( $_REQUEST[ $field ] ) ) ) {
			$missing[] = $label;
		}
	}
	if ( $missing ) {
		/* translators: %s: list of field names */
		pmpro_setMessage( sprintf( __( 'Please fill in: %s.', 'tclas' ), implode( ', ', $missing ) ), 'pmpro_error' );
		return false;
	}
	return $ok;
} );

/**
 * After checkout: if a gift code was used, mark the gift claimed and tell
 * the giver. Runs late so the order and the code use are recorded.
 */
add_action( 'pmpro_after_checkout', function ( $user_id, $morder ) {
	global $pmpro_level, $wpdb;
	$gift = tclas_gm_for_checkout_level( $pmpro_level );
	if ( ! $gift && is_object( $morder ) && ! empty( $morder->id ) ) {
		// Fallback: look the use up by order.
		$code_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT code_id FROM {$wpdb->pmpro_discount_codes_uses} WHERE order_id = %d LIMIT 1", (int) $morder->id ) );
		if ( $code_id ) {
			$gift = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . tclas_gm_table() . ' WHERE code_id = %d', $code_id ) );
		}
	}
	if ( $gift ) {
		tclas_gm_mark_redeemed( $gift, (int) $user_id );
	}
}, 50, 2 );

function tclas_gm_mark_redeemed( object $gift, int $user_id ): void {
	global $wpdb;
	$claimed = $wpdb->query( $wpdb->prepare(
		'UPDATE ' . tclas_gm_table() . " SET status = 'redeemed', redeemed_at = %s, redeemed_user_id = %d WHERE id = %d AND status IN ('paid','delivered')",
		current_time( 'mysql', true ),
		$user_id,
		(int) $gift->id
	) );
	if ( 1 === (int) $claimed ) {
		tclas_gm_email_giver_claimed( tclas_gm_get( (int) $gift->id ) );
	}
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 7 — The 15-minute sweep: payments, scheduled delivery, reminders
// ═══════════════════════════════════════════════════════════════════════════

add_filter( 'cron_schedules', function ( $schedules ) {
	$schedules['tclas_quarter_hour'] = [ 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => 'Every 15 minutes (TCLAS)' ];
	return $schedules;
} );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'tclas_gm_cron' ) ) {
		wp_schedule_event( time() + 300, 'tclas_quarter_hour', 'tclas_gm_cron' );
	}
} );

add_action( 'tclas_gm_cron', 'tclas_gm_run_cron' );

function tclas_gm_run_cron(): void {
	global $wpdb;
	$table = tclas_gm_table();
	$now   = time();

	// 1. Unconfirmed payments (giver closed the tab before coming back).
	$cutoff  = gmdate( 'Y-m-d H:i:s', $now - TCLAS_GM_PENDING_HOURS * HOUR_IN_SECONDS );
	$pending = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'pending' AND stripe_session_id <> '' ORDER BY id LIMIT 50" );
	foreach ( (array) $pending as $gift ) {
		$result = tclas_gm_check_payment( $gift );
		if ( 'paid' !== $result && $gift->created_at < $cutoff && 'error' !== $result ) {
			tclas_gm_update( (int) $gift->id, [ 'status' => 'abandoned' ] );
		}
	}
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'abandoned' WHERE status = 'pending' AND stripe_session_id = '' AND created_at < %s", $cutoff ) );

	// 2. Scheduled deliveries that are due.
	$due = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'paid' AND ( delivery <> 'date' OR deliver_on <= %s ) ORDER BY id LIMIT 50", current_time( 'Y-m-d' ) ) );
	foreach ( (array) $due as $gift ) {
		tclas_gm_deliver( $gift );
	}

	// 3. Claimed without our checkout hook noticing (backstop).
	$delivered = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'delivered' ORDER BY id LIMIT 200" );
	foreach ( (array) $delivered as $gift ) {
		$use = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$wpdb->pmpro_discount_codes_uses} WHERE code_id = %d LIMIT 1", (int) $gift->code_id ) );
		if ( $use ) {
			tclas_gm_mark_redeemed( $gift, (int) $use->user_id );
			continue;
		}

		// 4. Reminders: at 1..4 weeks after delivery, then the giver at 5.
		$delivered_ts = strtotime( $gift->delivered_at . ' UTC' );
		$sent         = (int) $gift->reminders_sent;
		if ( $sent < TCLAS_GM_REMINDERS && $now >= $delivered_ts + ( $sent + 1 ) * TCLAS_GM_REMINDER_DAYS * DAY_IN_SECONDS ) {
			if ( 'expired' === tclas_gm_claim_status( $gift->code )['status'] ) {
				continue;
			}
			tclas_gm_update( (int) $gift->id, [ 'reminders_sent' => $sent + 1, 'last_reminder_at' => current_time( 'mysql', true ) ] );
			tclas_gm_email_reminder( tclas_gm_get( (int) $gift->id ) );
		} elseif ( $sent >= TCLAS_GM_REMINDERS && empty( $gift->giver_alerted_at ) && $now >= $delivered_ts + ( TCLAS_GM_REMINDERS + 1 ) * TCLAS_GM_REMINDER_DAYS * DAY_IN_SECONDS ) {
			tclas_gm_update( (int) $gift->id, [ 'giver_alerted_at' => current_time( 'mysql', true ) ] );
			tclas_gm_email_giver_unclaimed( tclas_gm_get( (int) $gift->id ) );
		}
	}
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 8 — Admin: Memberships → Gift memberships
// ═══════════════════════════════════════════════════════════════════════════

add_action( 'admin_menu', function () {
	$parent = function_exists( 'pmpro_getAllLevels' ) ? 'pmpro-dashboard' : 'users.php';
	add_submenu_page( $parent, __( 'Gift memberships', 'tclas' ), __( 'Gift memberships', 'tclas' ), 'manage_options', 'tclas-gift-memberships', 'tclas_gm_admin_page' );
}, 20 );

add_action( 'admin_post_tclas_gm_admin', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'tclas' ) );
	}
	$id = isset( $_GET['gift'] ) ? (int) $_GET['gift'] : 0;
	check_admin_referer( 'tclas_gm_admin_' . $id );
	$gift = tclas_gm_get( $id );
	$do   = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
	$msg  = '';
	if ( $gift && 'card' === $do && $gift->code ) {
		tclas_gm_stream_card( $gift );
		exit;
	}
	if ( $gift && 'resend' === $do && in_array( $gift->status, [ 'paid', 'delivered' ], true ) ) {
		if ( 'delivered' === $gift->status && 'self' !== $gift->delivery ) {
			tclas_gm_email_recipient( $gift );
		} else {
			tclas_gm_email_giver_confirmation( $gift );
		}
		$msg = 'resent';
	}
	if ( $gift && 'cancel' === $do && in_array( $gift->status, [ 'paid', 'delivered' ], true ) ) {
		global $wpdb;
		// Disable the code by ending it yesterday; keep the row for the record.
		$wpdb->update( $wpdb->pmpro_discount_codes, [ 'expires' => gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -1 day' ) ) ], [ 'id' => (int) $gift->code_id ] );
		tclas_gm_update( $id, [ 'status' => 'cancelled' ] );
		$msg = 'cancelled';
	}
	wp_safe_redirect( add_query_arg( [ 'page' => 'tclas-gift-memberships', 'msg' => $msg ], admin_url( 'admin.php' ) ) );
	exit;
} );

function tclas_gm_status_label( object $gift ): string {
	$labels = [
		'pending'   => __( 'Awaiting payment', 'tclas' ),
		'paid'      => __( 'Paid, scheduled', 'tclas' ),
		'delivered' => __( 'Delivered, not claimed', 'tclas' ),
		'redeemed'  => __( 'Claimed', 'tclas' ),
		'cancelled' => __( 'Cancelled', 'tclas' ),
		'abandoned' => __( 'Not paid', 'tclas' ),
	];
	return $labels[ $gift->status ] ?? $gift->status;
}

function tclas_gm_admin_page(): void {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$show_all = ! empty( $_GET['all'] );
	$where    = $show_all ? '' : "WHERE status NOT IN ('pending','abandoned')";
	$gifts    = $wpdb->get_results( 'SELECT * FROM ' . tclas_gm_table() . " {$where} ORDER BY id DESC LIMIT 500" );
	$date     = get_option( 'date_format' );

	echo '<div class="wrap"><h1>' . esc_html__( 'Gift memberships', 'tclas' ) . '</h1>';
	if ( ! tclas_gm_stripe_is_live() ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Stripe is in test mode: gifts bought now are test payments.', 'tclas' ) . '</p></div>';
	}
	$msg = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : '';
	if ( 'resent' === $msg ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Email sent again.', 'tclas' ) . '</p></div>';
	} elseif ( 'cancelled' === $msg ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Gift cancelled and its code switched off. If you’re refunding it, do that in Stripe.', 'tclas' ) . '</p></div>';
	}
	echo '<p><a href="' . esc_url( tclas_gm_page_url() ) . '">' . esc_html__( 'Open the gift page', 'tclas' ) . '</a> &middot; ';
	echo $show_all
		? '<a href="' . esc_url( admin_url( 'admin.php?page=tclas-gift-memberships' ) ) . '">' . esc_html__( 'Hide unpaid', 'tclas' ) . '</a>'
		: '<a href="' . esc_url( admin_url( 'admin.php?page=tclas-gift-memberships&all=1' ) ) . '">' . esc_html__( 'Include unpaid', 'tclas' ) . '</a>';
	echo '</p>';

	echo '<table class="widefat striped"><thead><tr>';
	foreach ( [ __( 'Bought', 'tclas' ), __( 'Level', 'tclas' ), __( 'From', 'tclas' ), __( 'For', 'tclas' ), __( 'Delivery', 'tclas' ), __( 'Status', 'tclas' ), __( 'Code', 'tclas' ), '' ] as $h ) {
		echo '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	if ( ! $gifts ) {
		echo '<tr><td colspan="8">' . esc_html__( 'No gifts yet.', 'tclas' ) . '</td></tr>';
	}
	foreach ( (array) $gifts as $g ) {
		$delivery = 'self' === $g->delivery ? __( 'To the giver', 'tclas' ) : ( 'date' === $g->delivery
			/* translators: %s: date */
			? sprintf( __( 'Email on %s', 'tclas' ), date_i18n( $date, strtotime( $g->deliver_on ) ) )
			: __( 'Email now', 'tclas' ) );
		$status = tclas_gm_status_label( $g );
		if ( 'delivered' === $g->status && $g->reminders_sent ) {
			/* translators: %d: number of reminders */
			$status .= ' ' . sprintf( _n( '(%d reminder)', '(%d reminders)', (int) $g->reminders_sent, 'tclas' ), (int) $g->reminders_sent );
		}
		if ( 'redeemed' === $g->status && $g->redeemed_user_id ) {
			$status = '<a href="' . esc_url( get_edit_user_link( (int) $g->redeemed_user_id ) ) . '">' . esc_html( $status ) . '</a>';
		} else {
			$status = esc_html( $status );
		}
		$base    = wp_nonce_url( admin_url( 'admin-post.php?action=tclas_gm_admin&gift=' . (int) $g->id ), 'tclas_gm_admin_' . (int) $g->id );
		$actions = [];
		if ( $g->code ) {
			$actions[] = '<a href="' . esc_url( $base . '&do=card' ) . '">' . esc_html__( 'Card', 'tclas' ) . '</a>';
		}
		if ( in_array( $g->status, [ 'paid', 'delivered' ], true ) ) {
			$actions[] = '<a href="' . esc_url( $base . '&do=resend' ) . '">' . esc_html__( 'Resend', 'tclas' ) . '</a>';
			$actions[] = '<a href="' . esc_url( $base . '&do=cancel' ) . '" onclick="return confirm(\'' . esc_js( __( 'Cancel this gift and switch off its code?', 'tclas' ) ) . '\');">' . esc_html__( 'Cancel', 'tclas' ) . '</a>';
		}
		echo '<tr>';
		echo '<td>' . esc_html( get_date_from_gmt( $g->paid_at ?: $g->created_at, $date ) ) . '</td>';
		echo '<td>' . esc_html( tclas_gm_level_name( (int) $g->level_id ) ) . ' &middot; $' . esc_html( number_format_i18n( (float) $g->amount, 0 ) ) . '</td>';
		echo '<td>' . esc_html( $g->giver_name ) . '<br><span class="description">' . esc_html( $g->giver_email ) . '</span></td>';
		echo '<td>' . esc_html( $g->recipient_name ) . ( $g->recipient_email ? '<br><span class="description">' . esc_html( $g->recipient_email ) . '</span>' : '' ) . '</td>';
		$card_label = $g->design ? ( tclas_gm_card_designs()[ $g->design ]['label'] ?? ucwords( str_replace( '-', ' ', $g->design ) ) ) : '';
		/* translators: %s: card design name, e.g. Birthday */
		echo '<td>' . esc_html( $delivery ) . ( $card_label ? '<br><span class="description">' . esc_html( sprintf( __( '%s card', 'tclas' ), $card_label ) ) . '</span>' : '' ) . '</td>';
		echo '<td>' . $status . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '<td><code>' . esc_html( $g->code ) . '</code></td>';
		echo '<td>' . implode( ' &middot; ', $actions ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 9 — Page assets
// ═══════════════════════════════════════════════════════════════════════════

add_action( 'wp_enqueue_scripts', function () {
	$dir = get_template_directory();

	// The promo band (home page in season, /join/ always) needs only the stylesheet.
	if ( ! tclas_gm_is_gift_page() ) {
		if ( ( is_front_page() && tclas_gm_is_gift_season() ) || is_page_template( 'page-templates/page-join.php' ) ) {
			wp_enqueue_style( 'tclas-gift', TCLAS_ASSETS . '/css/gift.css', [ 'tclas-main' ], filemtime( $dir . '/assets/css/gift.css' ) );
		}
		return;
	}
	wp_enqueue_style( 'tclas-gift', TCLAS_ASSETS . '/css/gift.css', [ 'tclas-main' ], filemtime( $dir . '/assets/css/gift.css' ) );
	wp_enqueue_script( 'tclas-gift', TCLAS_ASSETS . '/js/gift.js', [], filemtime( $dir . '/assets/js/gift.js' ), true );
}, 20 );

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 10 — Shared markup
// ═══════════════════════════════════════════════════════════════════════════

/**
 * "Got a gift code?" box. Plain GET to /gift/?claim=…
 */
function tclas_gm_claim_form(): void {
	?>
	<aside class="tclas-gift-claim" aria-labelledby="tclas-gift-claim-title">
		<h2 id="tclas-gift-claim-title"><?php esc_html_e( 'Got a gift code?', 'tclas' ); ?></h2>
		<form method="get" action="<?php echo esc_url( tclas_gm_page_url() ); ?>" class="tclas-gift-claim__form">
			<label class="form-label" for="claim"><?php esc_html_e( 'Enter the code from your card', 'tclas' ); ?></label>
			<div class="tclas-gift-claim__row">
				<input class="form-control" type="text" id="claim" name="claim" placeholder="TCLAS-XXXX-XXXX" autocapitalize="characters" autocomplete="off" spellcheck="false" required>
				<button type="submit" class="btn btn-outline-ardoise"><?php esc_html_e( 'Claim', 'tclas' ); ?></button>
			</div>
		</form>
	</aside>
	<?php
}

// ═══════════════════════════════════════════════════════════════════════════
// SECTION 11 — Promo band (home page in season, /join/ always)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Gift season: November 1 through January 6 (Epiphany), Minnesota time.
 * Covers St. Nicholas Day, Christmas and the New Year. Filterable for testing
 * or for a mid-year push: add_filter( 'tclas_gm_is_gift_season', '__return_true' ).
 */
function tclas_gm_is_gift_season(): bool {
	$now   = current_datetime();
	$month = (int) $now->format( 'n' );
	$day   = (int) $now->format( 'j' );
	$on    = $month >= 11 || ( 1 === $month && $day <= 6 );
	return (bool) apply_filters( 'tclas_gm_is_gift_season', $on );
}

/**
 * The "give a membership" band. Same layout as the home page's citizenship
 * band, on a light background so the two never read as one block.
 *
 * @param string $context 'home' or 'join'.
 */
function tclas_gm_render_band( string $context = 'home' ): void {
	$lede = __( 'A year of TCLAS membership makes a great gift for Christmas, the New Year, a birthday, or just because. Choose a card design, add your own note, and we’ll email the card now or on the day you pick.', 'tclas' );

	if ( 'join' === $context ) {
		$title = __( 'Know someone who’d love this?', 'tclas' );
	} else {
		$title = __( 'Give a year of TCLAS', 'tclas' );
	}
	?>
	<section class="tclas-citizen-band tclas-gift-band" aria-label="<?php esc_attr_e( 'Gift memberships', 'tclas' ); ?>">
		<div class="container-tclas tclas-citizen-band__inner">
			<div class="tclas-citizen-band__copy">
				<span class="tclas-eyebrow tclas-gift-band__eyebrow"><?php esc_html_e( 'Kaddoen · Gifts', 'tclas' ); ?></span>
				<h2 class="tclas-citizen-band__title tclas-gift-band__title"><?php echo esc_html( $title ); ?></h2>
				<p class="tclas-citizen-band__lede tclas-gift-band__lede"><?php echo esc_html( $lede ); ?></p>
			</div>
			<a href="<?php echo esc_url( tclas_gm_page_url() ); ?>" class="btn btn-primary btn-lg tclas-citizen-band__cta">
				<?php esc_html_e( 'Give a membership', 'tclas' ); ?>
			</a>
		</div>
	</section>
	<?php
}
