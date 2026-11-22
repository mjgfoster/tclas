<?php
/**
 * PMPro checkout customizations
 *
 * - Optional annual auto-renew (all levels)
 * - Benefactor (level 4): member-chosen amount, minimum enforced server-side
 * - Benefactor acknowledgement / anonymity preference (captured at checkout)
 *
 * Level IDs and TCLAS_BENEFACTOR_MIN are defined in inc/pmpro-integration.php.
 *
 * @package TCLAS
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read the benefactor amount from the request, clamped to the minimum.
 */
function tclas_benefactor_amount_from_request(): float {
	$raw = isset( $_REQUEST['tclas_benefactor_amount'] ) ? (float) $_REQUEST['tclas_benefactor_amount'] : 0;
	return max( (float) TCLAS_BENEFACTOR_MIN, $raw );
}

/**
 * Render the auto-renew / benefactor fields inside the checkout form.
 */
function tclas_checkout_fields(): void {
	global $pmpro_level;
	if ( empty( $pmpro_level ) || empty( $pmpro_level->id ) ) {
		return;
	}
	$lid = (int) $pmpro_level->id;
	?>
	<div class="tclas-checkout-options pmpro_checkout-fields">
		<?php if ( TCLAS_LEVEL_BENEFACTOR === $lid ) : ?>
			<p class="pmpro_checkout-field">
				<label for="tclas_benefactor_amount"><?php esc_html_e( 'Your annual gift ($)', 'tclas' ); ?></label>
				<input
					type="number"
					id="tclas_benefactor_amount"
					name="tclas_benefactor_amount"
					min="<?php echo esc_attr( TCLAS_BENEFACTOR_MIN ); ?>"
					step="1"
					value="<?php echo esc_attr( tclas_benefactor_amount_from_request() ); ?>"
				/>
				<span class="lite">
					<?php
					/* translators: %s: minimum benefactor amount */
					printf( esc_html__( 'Minimum $%s. Give more if you can — thank you.', 'tclas' ), esc_html( number_format( TCLAS_BENEFACTOR_MIN ) ) );
					?>
				</span>
			</p>
			<p class="pmpro_checkout-field">
				<label>
					<input type="checkbox" name="tclas_benefactor_anon" value="1" <?php checked( ! empty( $_REQUEST['tclas_benefactor_anon'] ) ); ?> />
					<?php esc_html_e( 'List me as an anonymous benefactor (hide my name on the website).', 'tclas' ); ?>
				</label>
			</p>
		<?php endif; ?>

		<?php // Gift memberships are one year, no renewal (inc/gift-memberships.php). ?>
		<?php if ( ! ( function_exists( 'tclas_gm_is_gift_checkout' ) && tclas_gm_is_gift_checkout() ) ) : ?>
		<p class="pmpro_checkout-field">
			<label>
				<input type="checkbox" name="tclas_autorenew" value="1" <?php checked( ! empty( $_REQUEST['tclas_autorenew'] ) ); ?> />
				<?php esc_html_e( 'Automatically renew my membership each year (you can cancel anytime).', 'tclas' ); ?>
			</label>
		</p>
		<?php endif; ?>
	</div>
	<?php
}
add_action( 'pmpro_checkout_after_level_cost', 'tclas_checkout_fields' );

/**
 * Apply the member's choices to the level being checked out:
 *   - Benefactor: set the amount to their (clamped) gift.
 *   - Auto-renew opt-in: convert to a recurring annual subscription.
 *     Base levels are one-time + 1-year expiry; recurring is opt-in only.
 */
function tclas_checkout_level( $level ) {
	if ( empty( $level ) || empty( $level->id ) ) {
		return $level;
	}

	// The free Household Member level is assigned directly (never via checkout);
	// leave it untouched if it somehow reaches here.
	if ( defined( 'TCLAS_LEVEL_HOUSEHOLD_MEMBER' ) && TCLAS_LEVEL_HOUSEHOLD_MEMBER === (int) $level->id ) {
		return $level;
	}

	if ( TCLAS_LEVEL_BENEFACTOR === (int) $level->id ) {
		$amount                  = tclas_benefactor_amount_from_request();
		$level->initial_payment  = $amount;
		$level->billing_amount   = $amount;
	}

	// A gift code is one year, paid for; never turn it into a $0 subscription.
	$is_gift = function_exists( 'tclas_gm_for_checkout_level' ) && tclas_gm_for_checkout_level( $level );

	if ( ! empty( $_REQUEST['tclas_autorenew'] ) && ! $is_gift ) {
		// Recurring: charge the same amount yearly; the subscription keeps
		// access active, so clear the fixed expiration to avoid double logic.
		$level->billing_amount    = $level->initial_payment;
		$level->cycle_number      = 1;
		$level->cycle_period      = 'Year';
		$level->expiration_number = 0;
		$level->expiration_period = '';
	} else {
		// One-time annual: a single charge that expires after a year.
		$level->billing_amount = 0;
		$level->cycle_number   = 0;
	}

	return $level;
}
add_filter( 'pmpro_checkout_level', 'tclas_checkout_level' );

/**
 * Persist the benefactor acknowledgement preference after a successful checkout.
 * The public "Our Benefactors" acknowledgement list is a planned fast-follow.
 */
function tclas_save_benefactor_pref( int $user_id, $morder ): void {
	$level_id = 0;
	if ( is_object( $morder ) && ! empty( $morder->membership_id ) ) {
		$level_id = (int) $morder->membership_id;
	}
	if ( TCLAS_LEVEL_BENEFACTOR !== $level_id ) {
		return;
	}
	update_user_meta( $user_id, '_tclas_benefactor', 1 );
	update_user_meta( $user_id, '_tclas_benefactor_anonymous', ! empty( $_REQUEST['tclas_benefactor_anon'] ) ? 1 : 0 );
	update_user_meta( $user_id, '_tclas_benefactor_amount', tclas_benefactor_amount_from_request() );
}
add_action( 'pmpro_after_checkout', 'tclas_save_benefactor_pref', 20, 2 );

// ═══════════════════════════════════════════════════════════════════════════
// Redesigned multi-step checkout: personal fields, display name, email login
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Phone isn't collected in the redesigned flow, so don't require it.
 */
add_filter( 'pmpro_required_billing_fields', function ( $fields ) {
	if ( is_array( $fields ) ) {
		unset( $fields['bphone'] );
	}
	return $fields;
} );

/**
 * Render the display-name picker. The radio options are generated client-side
 * from the first/last name fields (see checkout-wizard.js); this just provides
 * the container and the hidden input that holds the resolved choice.
 */
function tclas_display_name_picker(): void {
	?>
	<div class="pmpro_checkout-fields tclas-display-name" id="tclas-display-name-picker">
		<p class="pmpro_checkout-field">
			<label for="tclas_display_name"><?php esc_html_e( 'How should your name appear to other members?', 'tclas' ); ?></label>
			<span class="tclas-dn-options" data-tclas-dn-options></span>
			<input type="text" name="tclas_display_name_custom" id="tclas_display_name_custom" class="tclas-dn-custom" placeholder="<?php esc_attr_e( 'Type how you’d like to be shown', 'tclas' ); ?>" hidden />
			<input type="hidden" name="tclas_display_name" id="tclas_display_name" value="" />
		</p>
	</div>
	<?php
}
add_action( 'pmpro_checkout_after_billing_fields', 'tclas_display_name_picker' );

/**
 * Use the email as the username. The wizard JS copies bemail → the hidden
 * username field; this is the server-side safety net before validation.
 */
function tclas_email_as_username(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	if ( empty( $_REQUEST['bemail'] ) || ! empty( $_REQUEST['username'] ) ) {
		return;
	}
	$email = sanitize_email( wp_unslash( $_REQUEST['bemail'] ) );
	if ( $email ) {
		$_REQUEST['username'] = $email;
		$_POST['username']    = $email;
	}
}
add_action( 'pmpro_checkout_preheader', 'tclas_email_as_username', 1 );

/**
 * Save personal info after checkout: WP first/last name, the chosen display
 * name, and the mailing address (kept distinct from the profile's "current
 * location" fields so we don't clobber what members set in the hub).
 */
function tclas_save_member_personal( int $user_id, $morder ): void {
	$first = isset( $_REQUEST['bfirstname'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['bfirstname'] ) ) : '';
	$last  = isset( $_REQUEST['blastname'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['blastname'] ) ) : '';

	$userdata = [ 'ID' => $user_id ];
	if ( '' !== $first ) {
		$userdata['first_name'] = $first;
	}
	if ( '' !== $last ) {
		$userdata['last_name'] = $last;
	}

	$display = isset( $_REQUEST['tclas_display_name'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['tclas_display_name'] ) ) : '';
	if ( '' === $display ) {
		$display = trim( "$first $last" );
	}
	if ( '' !== $display ) {
		$userdata['display_name'] = $display;
		update_user_meta( $user_id, '_tclas_display_name_override', $display );
	}

	if ( count( $userdata ) > 1 ) {
		wp_update_user( $userdata );
	}

	// Mailing address (for rough geography + the annual member gift). Read back
	// out by inc/member-gifts.php; members maintain it on Edit Profile.
	$address_map = [
		'baddress1' => 'address1',
		'baddress2' => 'address2',
		'bcity'     => 'city',
		'bstate'    => 'state',
		'bzipcode'  => 'zip',
		'bcountry'  => 'country',
	];
	$address_input = [];
	foreach ( $address_map as $req => $slug ) {
		if ( isset( $_REQUEST[ $req ] ) ) {
			$address_input[ $slug ] = $_REQUEST[ $req ]; // sanitised in tclas_gift_save_address()
		}
	}
	// Checkout counts as the member confirming the address, so stamp it.
	if ( $address_input && function_exists( 'tclas_gift_save_address' ) ) {
		tclas_gift_save_address( $user_id, $address_input );
	}
}
add_action( 'pmpro_after_checkout', 'tclas_save_member_personal', 20, 2 );

/**
 * Email-list opt-in.
 *
 * Deliberately UNCHECKED. A pre-ticked box is not valid consent under GDPR
 * (Recital 32; CJEU, Planet49) and TCLAS plausibly has EU-resident members — so a
 * pre-tick would be void for exactly the people most likely to care, while buying
 * very little, since people actively joining a society opt in at high rates anyway.
 *
 * Membership itself is not consent to marketing email. inc/brevo-member-sync.php
 * will not create a Brevo contact for anyone who leaves this unticked.
 */
function tclas_checkout_email_optin(): void {
	?>
	<div class="pmpro_checkout-field tclas-optin">
		<label for="tclas_email_optin" class="tclas-optin__label">
			<input type="checkbox" name="tclas_email_optin" id="tclas_email_optin" value="1" />
			<span><?php esc_html_e( 'Email me about events, gatherings, traditions, and stories from the Twin Cities Luxembourg-American community.', 'tclas' ); ?></span>
		</label>
		<p class="tclas-optin__note"><?php esc_html_e( 'A few emails a year. You can unsubscribe from any of them. This is separate from the messages we send you about your membership.', 'tclas' ); ?></p>
	</div>
	<?php
}
add_action( 'pmpro_checkout_after_billing_fields', 'tclas_checkout_email_optin', 20 );

/**
 * Record the opt-in, then sync. The sync runs here rather than relying on the
 * level-change hook alone because that hook fires BEFORE this meta is written —
 * without this second pass a brand-new member would be judged to have no consent.
 */
function tclas_save_email_optin( int $user_id, $morder ): void {
	$opted_in = ! empty( $_REQUEST['tclas_email_optin'] );
	update_user_meta( $user_id, '_tclas_email_optin', $opted_in ? 1 : 0 );

	if ( $opted_in ) {
		update_user_meta( $user_id, '_tclas_email_optin_at', current_time( 'mysql', true ) );
	}

	if ( function_exists( 'tclas_brevo_sync_member' ) ) {
		tclas_brevo_sync_member( $user_id, true );
	}
}
add_action( 'pmpro_after_checkout', 'tclas_save_email_optin', 30, 2 );
