<?php
/**
 * AffiliateWP tweaks & related WooCommerce customizations (So So Thin)
 *
 * Contents:
 *   1. Coupon → fee discount (WooCommerce): applies coupon discount to fees via a negative fee.
 *   2. First-purchase-only commission (AffiliateWP): commission only on a customer's first order per affiliate.
 *   3. Affiliate registration: show the name field only when first & last name are missing.
 *   4. Remove the Custom URL Generator from the Affiliate URLs tab.
 *
 * Load from the child theme's functions.php, e.g.:
 *   require_once get_stylesheet_directory() . '/inc/affiliatewp-tweaks.php';
 *
 * Note: requires write_log_sst() to be defined beforehand (used for logging).
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/* =============================================================================
 * 1) COUPON → FEE DISCOUNT (WooCommerce)
 *    Applies a coupon discount to the order fees by adding a matching
 *    negative fee. Runs during cart/checkout fee calculation.
 *    Independent of AffiliateWP, but feeds the commission base amount.
 * ========================================================================== */
add_action( 'woocommerce_cart_calculate_fees', function( WC_Cart $cart ) {

	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}
	if ( $cart->is_empty() ) {
		return;
	}

	// 1) Find the fee you want to 'discount' (sum of all positive fees).
	$target_fee_amount = 0;
	foreach ( $cart->get_fees() as $fee ) {
		$target_fee_amount += (float) $fee->amount; // fee amount without tax
	}
	if ( $target_fee_amount <= 0 ) {
		return;
	}

	// 2) Get applied coupons.
	$coupons = $cart->get_applied_coupons();
	if ( empty( $coupons ) ) {
		return;
	}

	$discount_total_for_fee = 0.0;

	foreach ( $coupons as $code ) {

		$coupon = new WC_Coupon( $code );
		if ( ! $coupon || is_wp_error( $coupon ) ) {
			continue;
		}

		// To restrict to specific coupon codes, uncomment:
		// if ( ! in_array( strtolower( $code ), array( 'summervibes', 'mycoupon' ), true ) ) continue;

		$type = $coupon->get_discount_type();

		// Percentage: discount the fee by the same percentage.
		if ( $type === 'percent' ) {
			$pct = (float) $coupon->get_amount();
			if ( $pct > 0 ) {
				$discount_total_for_fee += $target_fee_amount * ( $pct / 100 );
			}
		}

		// Fixed cart: distribute to the fee proportionally to the subtotal (without tax).
		if ( $type === 'fixed_cart' ) {
			$cart_subtotal = (float) $cart->get_subtotal(); // subtotal without tax
			$fixed         = (float) $coupon->get_amount();
			if ( $fixed > 0 && $cart_subtotal > 0 ) {
				$share = min( 1, $target_fee_amount / $cart_subtotal );
				$discount_total_for_fee += $fixed * $share;
			}
		}

		// Fixed product doesn't make sense for the fee (ignored).
	}

	$discount_total_for_fee = round( $discount_total_for_fee, wc_get_price_decimals() );

	// Do not let the discount exceed the fee amount.
	$discount_total_for_fee = min( $discount_total_for_fee, $target_fee_amount );

	if ( $discount_total_for_fee > 0 ) {
		// 3) Add negative fee.
		$cart->add_fee(
			__( 'Coupon medication discount', 'woocommerce' ),
			-1 * $discount_total_for_fee,
			false
		);
	}

}, 30 );


/* =============================================================================
 * 2) FIRST-PURCHASE-ONLY COMMISSION (AffiliateWP)
 *    Commission only on the FIRST purchase per customer (per affiliate).
 *    - Fast check via AffiliateWP customer_id (indexed query), which is linked
 *      to both email and user_id (catches a returning customer using a
 *      different email while logged in).
 *    - Falls back to email/user_id comparison across WooCommerce orders when no
 *      AffiliateWP customer record exists yet (first contact / guest).
 *    - Includes 'pending' status so a commission isn't missed before the
 *      referral is moved to unpaid.
 *    Hook: affwp_woocommerce_add_pending_referral_amount (per-order & per-product).
 * ========================================================================== */
if ( function_exists( 'affiliate_wp' ) ) {

	add_filter( 'affwp_woocommerce_add_pending_referral_amount', function( $amount, $order_id, $affiliate_id, $integration ) {

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return $amount;
		}

		$customer_email = $order->get_billing_email();
		$customer_uid   = (int) $order->get_user_id(); // 0 if guest

		if ( sst_affwp_customer_already_referred( $affiliate_id, $order_id, $customer_email, $customer_uid ) ) {

			write_log_sst( 'BLOCKED — repeat customer | email: ' . $customer_email . ', user_id: ' . $customer_uid . ', order: ' . $order_id . ', affiliate: ' . $affiliate_id );

			// Add a private order note explaining why no commission was awarded.
			$affiliate_name = affwp_get_affiliate_name( $affiliate_id );

			$note = sprintf(
				/* translators: 1: affiliate name, 2: affiliate ID */
				'AffiliateWP: no commission awarded — this customer has already purchased through affiliate %1$s (ID %2$d). Commission is granted on the first purchase only.',
				$affiliate_name ? $affiliate_name : 'Unknown',
				(int) $affiliate_id
			);

			$order->add_order_note( $note, false );

			return 0;
		}

		// ENABLE FOLLOWING CODE IF YOU USING PERCENTAGE TYPE AND GLP-1 FEE INSTEAD OF GLP-1 PRODUCT VARIATION 
		//---- Custom amount calculation (subtotal + positive fees) ----
		/*$decimals = affwp_get_decimal_count();

		// --- 1) Commission on positive fees (using affiliate default rate/type) ---
		$fees_total = 0;
		foreach ( $order->get_fees() as $fee ) {
			if ( $fee->get_total() < 0 ) {
				continue; // skip negative (discount) fee
			}
			$fees_total += (float) $fee->get_total();
		}

		$aff_rate = affwp_get_affiliate_rate( $affiliate_id );
		$aff_type = affwp_get_affiliate_rate_type( $affiliate_id ); // 'percentage' | 'flat'

		$fee_commission = 0;
		if ( $fees_total > 0 ) {
			$fee_commission = ( 'percentage' === $aff_type )
				? round( $fees_total * $aff_rate, $decimals )
				: 0; // for flat rate, fees add nothing extra (flat is per order/product, not per fee)
		}

		// --- 2) Product commission ---
		if ( affwp_is_per_order_rate( $affiliate_id ) ) {

			// Per-order mode: product rates don't apply. Keep AffiliateWP's amount,
			// which for a flat per-order rate is just the flat amount.
			$product_commission = (float) $amount;

		} else {

			// Per-product mode: resolve each item's own rate (product/variation),
			// falling back to the affiliate/default rate when none is set.
			$product_commission = 0;
			$integration        = affiliate_wp()->integrations->get( 'woocommerce' );
			if ( is_wp_error( $integration ) ) {
				$integration = null;
			}

			foreach ( $order->get_items() as $item ) {

				$product_id   = $item->get_product_id();
				$variation_id = $item->get_variation_id();

				// Respect "referrals disabled" flags on product/variation.
				if ( get_post_meta( $product_id, '_affwp_woocommerce_referrals_disabled', true ) ) {
					continue;
				}
				if ( $variation_id && get_post_meta( $variation_id, '_affwp_woocommerce_referrals_disabled', true ) ) {
					continue;
				}

				$line_total = (float) $item->get_total(); // line subtotal after discounts, no tax

				// Which ID carries the rate — variation overrides product if it has one.
				$rate_id = $product_id;
				if ( $variation_id && $integration && $integration->get_product_rate( $variation_id ) !== '' ) {
					$rate_id = $variation_id;
				}

				// Resolve rate + type for this item.
				$item_rate = ( $integration ) ? $integration->get_product_rate( $rate_id, array(
					'affiliate_id' => $affiliate_id,
					'reference'    => $order->get_id(),
				) ) : '';

				$item_type = get_post_meta( $rate_id, '_affwp_woocommerce_product_rate_type', true );

				// Fall back to affiliate/default rate + type when the product has none.
				if ( ! is_numeric( $item_rate ) || '' === $item_rate ) {
					$item_rate = $aff_rate;
					$item_type = $aff_type;
				}
				if ( empty( $item_type ) ) {
					$item_type = $aff_type;
				}

				if ( 'percentage' === $item_type ) {
					$product_commission += round( $line_total * $item_rate, $decimals );
				} else {
					// Flat per product: multiply flat rate by quantity.
					$product_commission += (float) $item_rate * (int) $item->get_quantity();
				}
			}
		}

		$amount = max( 0, round( $product_commission + $fee_commission, $decimals ) );

		write_log_sst( 'Amount (product: ' . $product_commission . ', fees: ' . $fee_commission . ') = ' . $amount );*/

		return $amount;

	}, 20, 4 );
}


/**
 * Has this customer already produced a referral for this affiliate (excluding the current order)?
 *
 * @param int    $affiliate_id
 * @param int    $order_id       Current order (excluded from the check).
 * @param string $customer_email
 * @param int    $customer_uid   Customer's WP user ID (0 if guest).
 * @return bool
 */
if ( ! function_exists( 'sst_affwp_customer_already_referred' ) ) {
	function sst_affwp_customer_already_referred( $affiliate_id, $order_id, $customer_email, $customer_uid ) {

		// -----------------------------------------------------------
		// 1) FAST PATH — via AffiliateWP customer_id (indexed query)
		// -----------------------------------------------------------
		$customer_ids = array();

		if ( $customer_email ) {
			$c = affwp_get_customer_by( 'email', $customer_email );
			if ( ! is_wp_error( $c ) && ! empty( $c->customer_id ) ) {
				$customer_ids[] = (int) $c->customer_id;
			}
		}

		if ( $customer_uid ) {
			$c2 = affwp_get_customer_by( 'user_id', $customer_uid );
			if ( ! is_wp_error( $c2 ) && ! empty( $c2->customer_id ) ) {
				$customer_ids[] = (int) $c2->customer_id;
			}
		}

		$customer_ids = array_values( array_unique( array_filter( $customer_ids ) ) );

		if ( ! empty( $customer_ids ) ) {

			$existing = affiliate_wp()->referrals->get_referrals( array(
				'affiliate_id' => $affiliate_id,
				'customer_id'  => $customer_ids,
				'number'       => 20,
				'status'       => array( 'paid', 'unpaid', 'pending' ),
				'fields'       => 'ids',
			) );

			foreach ( (array) $existing as $ref_id ) {
				$r = affwp_get_referral( $ref_id );
				if ( $r && (int) $r->reference !== (int) $order_id ) {
					return true; // an earlier referral exists for this customer
				}
			}

			// Customer record exists and has no other referrals — reliable enough, stop here.
			return false;
		}

		// -----------------------------------------------------------
		// 2) FALLBACK — no AffiliateWP customer record (first contact/guest).
		//    Compare email/user_id across this affiliate's WooCommerce orders.
		// -----------------------------------------------------------
		$referrals = affiliate_wp()->referrals->get_referrals( array(
			'affiliate_id' => $affiliate_id,
			'number'       => -1,
			'status'       => array( 'paid', 'unpaid', 'pending' ),
		) );

		foreach ( $referrals as $referral ) {

			if ( (int) $referral->reference === (int) $order_id ) {
				continue; // skip the current order
			}

			$past_order = wc_get_order( $referral->reference );
			if ( ! $past_order ) {
				continue;
			}

			$same_email = ( $customer_email && $past_order->get_billing_email() === $customer_email );
			$same_user  = ( $customer_uid && (int) $past_order->get_user_id() === $customer_uid );

			if ( $same_email || $same_user ) {
				return true;
			}
		}

		return false;
	}
}


/* =============================================================================
 * 3) AFFILIATE REGISTRATION — name field
 *    Show/enable the name field only when both first and last name are missing
 *    on the current user's profile.
 * ========================================================================== */
add_action( 'wp_footer', function() {

	if ( ! is_page( 'affiliate-registration' ) ) {
		return;
	}

	$current_user = wp_get_current_user();
	$first_name   = trim( $current_user->first_name );
	$last_name    = trim( $current_user->last_name );

	if ( empty( $first_name ) && empty( $last_name ) ) { ?>
		<script>
		document.addEventListener('DOMContentLoaded', function() {
			var field = document.getElementById('affwp-user-name');
			if ( field ) {
				field.removeAttribute('disabled');
				field.removeAttribute('readonly');
			}
		});
		</script>
	<?php
	}
} );


/* =============================================================================
 * 4) REMOVE CUSTOM URL GENERATOR from the Affiliate URLs tab.
 *    Note: the property is `custom_Link` (capital L), not `custom_links`.
 * ========================================================================== */
add_action( 'wp', function() {
	if ( function_exists( 'affiliate_wp' ) ) {
		remove_action( 'affwp_render_custom_link_generator', array( affiliate_wp()->custom_Link, 'render' ) );
	}
} );


/* =============================================================================
 * 5) MY ACCOUNT — "My Affiliate Area" navigation item
 *    Adds a menu item to the My Account navigation sidebar
 *    (.woocommerce-MyAccount-navigation), placed right after "Account details"
 *    and above "Logout". Shown only to registered affiliates.
 *    It's an external link to the affiliate area (no custom endpoint needed).
 * ========================================================================== */
add_filter( 'woocommerce_account_menu_items', function( $items ) {

	if ( ! function_exists( 'affwp_is_affiliate' ) || ! affwp_is_affiliate() ) {
		return $items;
	}

	// Rebuild the array so the new item lands right after 'edit-account'
	// (Account details) and before 'customer-logout' (Logout).
	$new_items = array();

	foreach ( $items as $key => $label ) {
		$new_items[ $key ] = $label;

		if ( 'edit-account' === $key ) {
			$new_items['affiliate-area'] = __( 'My Affiliate Area', 'woocommerce' );
		}
	}

	// Fallback: if 'edit-account' wasn't present, insert before logout.
	if ( ! isset( $new_items['affiliate-area'] ) ) {
		$logout = null;
		if ( isset( $new_items['customer-logout'] ) ) {
			$logout = $new_items['customer-logout'];
			unset( $new_items['customer-logout'] );
		}
		$new_items['affiliate-area'] = __( 'My Affiliate Area', 'woocommerce' );
		if ( null !== $logout ) {
			$new_items['customer-logout'] = $logout;
		}
	}

	return $new_items;
} );

/**
 * Point the 'affiliate-area' menu item to the affiliate area URL.
 * WooCommerce builds menu links from endpoint URLs; since this isn't a real
 * endpoint, we override the generated URL for this specific key.
 */
add_filter( 'woocommerce_get_endpoint_url', function( $url, $endpoint ) {

	if ( 'affiliate-area' !== $endpoint ) {
		return $url;
	}

	$area = function_exists( 'affwp_get_affiliate_area_page_url' )
		? affwp_get_affiliate_area_page_url()
		: '';

	return ! empty( $area ) ? $area : home_url( '/affiliate-area/' );

}, 10, 2 );
