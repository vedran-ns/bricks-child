<?php
/**
 * View Order
 *
 * Shows the details of a particular order on the account page.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/view-order.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 3.0.0
 */

defined( 'ABSPATH' ) || exit;

$notes = $order->get_customer_order_notes();
?>
<p>
<?php
printf(
	/* translators: 1: order number 2: order date 3: order status */
	esc_html__( 'Order #%1$s was placed on %2$s and is currently %3$s.', 'woocommerce' ),
	'<mark class="order-number">' . $order->get_order_number() . '</mark>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	'<mark class="order-date">' . wc_format_datetime( $order->get_date_created() ) . '</mark>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	'<mark class="order-status">' . wc_get_order_status_name( $order->get_status() ) . '</mark>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
);
?>
</p>
<p>
<?php	
	$add_to_cart_url = '';
	foreach( $order->get_items( 'line_item' ) as $item_id => $item ) {
        if( isset($item['product_id']) && has_term( ['glp-1','hairloss','antiaging','acne'], 'product_cat', $item['product_id'] ) ) {
        	$product_id = $item['product_id'];
            $variation_id = !empty($item['variation_id']) ? $item['variation_id'] : 0;
        	$cart_id = $variation_id ?: $product_id;			
			$add_to_cart_url = wc_get_checkout_url() . '?add-to-cart=' . $cart_id;			
			break; 
        } 
    }

	$visit_status = !empty( $order->get_meta('api_visitId') ) ? 'Created' : 'Not Created'; 
	$visit_outcome = !empty( $order->get_meta( 'visitOutcome' ) ) ? $order->get_meta( 'visitOutcome' ) : 'pending' ;
	printf(
		/* translators: 1: visit status 2: visit outcome */
		esc_html__( 'Visit Status: %1$s.   Visit Outcome: %2$s.', 'woocommerce' ),
		'<mark class="order-number">' . $visit_status . '</mark>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		'<mark class="order-date">' . $visit_outcome . '</mark>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped	
	);
	echo "<style>.reorder-link {display:inline-block;padding:4px 12px;background:#f3cb65;color:#006466;text-decoration:none;border-radius:14px;font-size: 16px;font-weight: bold;margin-left: 26px;border: 1px solid #c0c0c0;} .reorder-link:hover{border: 1px solid var(--bricks-color-hljahe);}</style>";
	echo "<a class='reorder-link' href='{$add_to_cart_url}'>Reorder</a>";
	
?>
</p>
<?php if ( $notes ) : ?>
	<h2><?php esc_html_e( 'Order updates', 'woocommerce' ); ?></h2>
	<?php if( $order->get_meta('api_masterId') && $order->get_meta('api_visitId') && function_exists('render_customer_chat_form') ) render_customer_chat_form($order->get_id()); ?>
	<ol class="woocommerce-OrderUpdates commentlist notes">
		<?php foreach ( $notes as $note ) : ?>
		<li class="woocommerce-OrderUpdate comment note">
			<div class="woocommerce-OrderUpdate-inner comment_container">
				<div class="woocommerce-OrderUpdate-text comment-text">
					<p class="woocommerce-OrderUpdate-meta meta"><?php echo date_i18n( esc_html__( 'l jS \o\f F Y, h:ia', 'woocommerce' ), strtotime( $note->comment_date ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
					<div class="woocommerce-OrderUpdate-description description">
						<?php echo wpautop( wptexturize( $note->comment_content ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
					<div class="clear"></div>
				</div>
				<div class="clear"></div>
			</div>
		</li>
		<?php endforeach; ?>
	</ol>
<?php endif; ?>

<?php do_action( 'woocommerce_view_order', $order_id ); ?>
