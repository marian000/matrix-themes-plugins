<?php

/**
 * @snippet       Always Show Variation Price @ WooCommerce Single Product
 * @how-to        Get CustomizeWoo.com FREE
 * @author        Rodolfo Melogli
 * @compatible    WooCommerce 3.8
 * @donate $9     https://businessbloomer.com/bloomer-armada/
 */

/**
 * Add a custom text input field to the product page
 */
function component_add_text_field()
{
?>
	<div class="comp-note-wrap">
		<label for="comp-note">Add note: </label>
		<textarea name="comp-note" id="comp-note" cols="5" rows="5"></textarea>
	</div>
	<br>
<?php }


add_action('woocommerce_before_add_to_cart_button', 'component_add_text_field');

/**
 * Add custom cart item data
 */
function component_add_cart_item_data($cart_item_data, $product_id, $variation_id)
{
	if (isset($_POST['comp-note'])) {
		$cart_item_data['comp_note'] = sanitize_text_field($_POST['comp-note']);
	}
	return $cart_item_data;
}


add_filter('woocommerce_add_cart_item_data', 'component_add_cart_item_data', 10, 3);

/**
 * Display custom item data in the cart
 */
function component_get_item_data($item_data, $cart_item_data)
{
	if (isset($cart_item_data['comp_note'])) {
		$item_data[] = array(
			'key' => __('comp_note', 'plugin-republic'),
			'value' => wc_clean($cart_item_data['comp_note']),
		);
	}
	return $item_data;
}


add_filter('woocommerce_get_item_data', 'component_get_item_data', 10, 2);

/**
 * Add custom meta to order
 */
function compoennt_checkout_create_order_line_item($item, $cart_item_key, $values, $order)
{
	if (isset($values['comp_note'])) {
		$item->add_meta_data(
			__('comp_note', 'plugin-republic'),
			$values['comp_note'],
			true
		);
	}
}


add_action('woocommerce_checkout_create_order_line_item', 'compoennt_checkout_create_order_line_item', 10, 4);

add_filter('woocommerce_show_variation_price', '__return_true');

/**
 * Add the custom inputs to the checkout
 **/
add_action('woocommerce_after_order_notes', 'my_custom_checkout_field');

function my_custom_checkout_field($checkout)
{
	echo '<div id="my_custom_checkout_field" class="hidden"><h3>' . __('My Field') . '</h3>';

	global $wpdb;
	$user_id = get_current_user_id();
	$userialize_data = matrix_multicart_session($user_id);
	//print_r($userialize_data);
	//echo '<br>'.$userialize_data['customer_id'];
	$id_cart = $userialize_data['customer_id'];
	foreach ($userialize_data['carts'] as $key => $carts) {

		if ($userialize_data['customer_id'] == $key) {
			$name = $carts['name'];
		}
	}

	/**
	 * Output the field. This is for 1.4.
	 *
	 * To make it compatible with 1.3 use $checkout->checkout_form_field instead:
	 **/
	woocommerce_form_field('my_field_name', array(
		'type' => 'text',
		'class' => array('my-field-class orm-row-wide'),
		'label' => __('Name Cart'),
		'placeholder' => __($name),
		'default' => $name,
	), $checkout->get_value($name));

	woocommerce_form_field('cart_id', array(
		'type' => 'text',
		'class' => array('my-field-class orm-row-wide'),
		'label' => __('ID Cart'),
		'placeholder' => __($id_cart),
		'default' => $id_cart,
	), $checkout->get_value($id_cart));

	echo '</div>';

	/**
	 * Optional Javascript to limit the field to a country. This one shows for italy only.
	 **/
?>
	<script type="text/javascript">
		jQuery('select#billing_country').on('change', function() {

			var country = jQuery('select#billing_country').val();

			var check_countries = new Array(<?php echo '"IT"'; ?>);
			if (country && jQuery.inArray(country, check_countries) >= 0) {
				jQuery('#my_custom_checkout_field').fadeIn();
			} else {
				jQuery('#my_custom_checkout_field').fadeOut();
				jQuery('#my_custom_checkout_field input').val('');
			}

		});
	</script>
<?php
}


/**
 * Update the order meta with field value
 **/
add_action('woocommerce_checkout_update_order_meta', 'my_custom_checkout_field_update_order_meta');
function my_custom_checkout_field_update_order_meta($order_id)
{
	if (!empty($_POST['my_field_name'])) {
		// plain text only: the name is printed in wp-admin pages (container prices, orders).
		// No wp_unslash(): update_post_meta() unslashes the value itself.
		update_post_meta($order_id, 'cart_name', sanitize_text_field($_POST['my_field_name']));
	}
	if ($_POST['cart_id']) {
		update_post_meta($order_id, 'cart_id', esc_attr($_POST['cart_id']));
	}
}


add_action('woocommerce_new_order', 'send_mails_customer', 1, 1);
function send_mails_customer($order_id)
{
	$order = new WC_Order($order_id);
	$items = $order->get_items();
	include_once(get_stylesheet_directory() . '/includes/neworder-csv.php');
}


add_action('woocommerce_order_status_changed', 'status_changed_processsing');
function status_changed_processsing($order_id, $checkout = null)
{
	$order = new WC_Order($order_id);
	// get_status() / get_post_meta() instead of $order->status / ->fulfillment_status: the magic
	// properties print "Order properties should not be accessed directly" notices (same values).
	$current_status = $order->get_status();
	$order_status_local = $current_status;
	$previous_status = get_post_meta($order_id, 'previous_status', true);
	if (empty($previous_status)) {
		update_post_meta($order_id, 'previous_status', $current_status);
	} else {
		if ($current_status == 'pending' || $current_status == 'inproduction' || $current_status == 'processing') {
			update_post_meta($order_id, 'previous_status', $current_status);
		}
	}
	update_post_meta($order_id, 'current_status', $current_status);

	if ($order_status_local == 'on-hold' && get_post_meta($order_id, '_fulfillment_status', true) == 'fulfilled') {
		//assign statu to that order
		$billing_company = get_post_meta($order_id, '_billing_company', true);
		if ($billing_company == 'Lifetime Shutters' || get_current_user_id() == 1) {
			$order_status_local = 'wc-inproduction';
		} else {
			$order_status_local = 'wc-pending';
		}
		WC()->mailer()->get_emails()['WC_Email_New_Order']->trigger($order_id);
	}

	if ($order_status_local == 'cancelled') {
		$single_email = 'marian93nes@gmail.com';
		$multiple_recipients = array_merge(
			matrix_get_anyhoo_recipients(), // han@
			array(
				'july@anyhooshutter.com',
				'tudor@lifetimeshutters.com',
			)
		);
		$name = get_post_meta($order_id, 'cart_name', true);
		$subject = 'CANCELLED: Order LF0' . $order->get_order_number() . ' - ' . $name . '';
		$headers = array('Content-Type: text/html; charset=UTF-8', 'From: Matrix-LifetimeShutters <order@lifetimeshutters.com>');

		$mess = '
        Hi July, Han <br />
        <br />
       Please CANCEL this order as requested by dealer.<br />
        <br />
        Kind regards. <br />
        <br />
        ';
		// wp_mail( $single_email, $subject2, $mess, $headers2, $attachments ); //temporary disabled attachments by Teo

		wp_mail($multiple_recipients, $subject, $mess, $headers);
	}
}


add_filter('woocommerce_payment_complete_order_status', 'rfvc_update_order_status', 10, 2);
function rfvc_update_order_status($order_status, $order_id)
{
	$order = new WC_Order($order_id);

	$current_order_status = $order->get_status();
	if ('processing' == $order_status && ('on-hold' == $current_order_status || 'pending' == $current_order_status || 'failed' == $current_order_status)) {
		WC()->mailer()->get_emails()['WC_Email_New_Order']->trigger($order_id);
		$billing_company = get_post_meta($order_id, '_billing_company', true);
		if ($billing_company == 'Lifetime Shutters' || get_current_user_id() == 1) {
			return 'wc-inproduction';
		} else {
			return 'wc-pending';
		}
	}
	return $order_status;
}


add_filter('woocommerce_cheque_process_payment_order_status', 'matrix_change_order_to_agent_processing', 10, 1);
function matrix_change_order_to_agent_processing($status)
{
	if (
		get_current_user_id() == 18 || get_current_user_id() == 211 ||
		get_current_user_id() == 1 || get_current_user_id() == 192 ||
		get_current_user_id() == 183 || get_current_user_id() == 184
	) {
		return 'wc-inproduction';
	} else {
		return 'wc-pending';
	}
}


add_action('woocommerce_thankyou', 'autocomplete_all_orders');
function autocomplete_all_orders($order_id)
{
	$email = new WC_Email_Customer_Invoice();
	$email->trigger($order_id);

	$mailer = WC()->mailer();
	$mails = $mailer->get_emails();
	if (!empty($mails)) {
		foreach ($mails as $mail) {
			if ($mail->id == 'customer_invoice') {
				$mail->trigger($order_id);
			}
		}
	}

	if (!$order_id) {
		return;
	}

	$order = wc_get_order($order_id);
	$billing_company = get_post_meta($order_id, '_billing_company', true);
	if ($billing_company == 'Lifetime Shutters' || get_current_user_id() == 1) {
		$order->update_status('wc-inproduction');
	} else {
		$order->update_status('wc-pending');
	}

	WC()->mailer()->get_emails()['WC_Email_New_Order']->trigger($order_id);
}


function wc_cart_totals_order_total_html_custom($value)
{

	$first_element_cart = reset(WC()->cart->get_cart());
	$product_id = $first_element_cart['product_id'];
	$term_list = wp_get_post_terms($product_id, 'product_cat', array("fields" => "all"));
	$fob_components = false;
	if ($term_list[0]->slug == 'components-fob') {
		$fob_components = true;
		$value = '<strong>$' . WC()->cart->total . '</strong> ';
	} else {
		$value = '<strong>' . WC()->cart->total . '</strong> ';
	}

	return $value;
}


add_filter('woocommerce_cart_totals_order_total_html', 'wc_cart_totals_order_total_html_custom', 20, 1);

// Set shipping method for checkout/order
add_action('woocommerce_before_checkout_shipping_form', 'matrix_before_shipping');
function matrix_before_shipping($checkout)
{
	// check the user credentials here and if the condition is met set the shipping method
	WC()->session->set('chosen_shipping_methods', array('ship'));
}


// Include Custom Order Status in Woocommerce Orders sales reports
add_filter('woocommerce_reports_order_statuses', 'include_custom_order_status_to_reports', 20, 1);
function include_custom_order_status_to_reports($statuses)
{
	// Adding the custom order status to the 3 default woocommerce order statuses
	return array('inproduction', 'completed', 'pending', 'processing', 'paid', 'waiting', 'revised', 'inrevision', 'on-hold');
}


/***************************************************************/
// Function to eliminate shipping tax on new order
/***************************************************************/
add_action('woocommerce_checkout_order_processed', 'matrix_status_pending', 1, 1);
function matrix_status_pending($order_id)
{
	//$order_data = $order->get_data();
	$order = wc_get_order($order_id);
	$order_number = $order->get_order_number(); //teo for Order id below

	$tax_shipping_total = 0;
	foreach ($order->get_items('tax') as $item_id => $item_tax) {
		$tax_shipping_total = $item_tax->get_shipping_tax_total(); // Tax shipping total
	}

	$order_shipping = get_post_meta($order_id, '_order_shipping', true);

	$order_shipping_correct = floatval($order_shipping) - floatval($tax_shipping_total);

	update_post_meta($order_id, '_order_shipping', $order_shipping_correct);
}


/**
 * Is the product a POS item? Orders with POS items skip the custom total recalculation.
 *
 * POS = product categories 20 and 34. Category 26 "Specials" (Other colour 337, Other colour earth 72951,
 * French Doors Cut 1183) is NOT POS: these are surcharges on shutter orders and must be counted in the
 * order total like any other line. Used by change_details_after_place_order(),
 * matrix_recalculate_order_totals_and_update_custom_table() and template-orderedit.php.
 *
 * @param int $product_id Product ID.
 * @return bool
 */
if (!function_exists('matrix_is_pos_product')) {
	function matrix_is_pos_product($product_id)
	{
		return has_term(array(20, 34), 'product_cat', $product_id);
	}
}

add_action('woocommerce_checkout_order_processed', 'change_details_after_place_order', 1, 1);
function change_details_after_place_order($order_id)
{

	$order = wc_get_order($order_id);
	$items = $order->get_items();
	$user_id_customer = get_post_meta($order_id, '_customer_user', true);
	$new_total = 0;
	$order_train = 0;

	update_post_meta($order_id, 'previous_status', $order->get_status());
	$country_code = WC()->countries->countries[$order->get_shipping_country()];
	if ($country_code == 'United Kingdom (UK)' || $country_code == 'Ireland') {
		$tax_rate = 20;
	} else {
		$tax_rate = 0;
	}

	$pos = false;
	$components = false;
	$components_type = '';
	write_log('inside post_save update order 2');

	foreach ($items as $item_id => $item_data) {

		if (has_term(array('components', 'components-fob'), 'product_cat', $item_data['product_id'])) {
			$components = true;
			if (has_term('components-fob', 'product_cat', $item_data['product_id'])) {
				$components_type = 'FOB';
			} elseif (has_term('components', 'product_cat', $item_data['product_id'])) {
				$components_type = 'UK';
			}
		} elseif (has_term('awning', 'product_cat', $item_data['product_id'])) {
			return;
		} elseif (matrix_is_pos_product($item_data['product_id'])) {
			$pos = true;
			// do something if product with ID = 971 has tag with ID = 5
		} else {

			$quantity = get_post_meta($item_data['product_id'], 'quantity', true);
			$price = get_post_meta($item_data['product_id'], '_price', true);
			$total = floatval($price) * floatval($quantity);
			$sqm = get_post_meta($item_data['product_id'], 'property_total', true);
			if ($sqm > 0) {
				$train_price = get_user_meta($user_id_customer, 'train_price', true);
				// Check if $train_price is strictly null or an empty string
				if ($train_price === null || $train_price === '') {
					$train_price = get_post_meta(1, 'train_price', true);
				}
				update_post_meta($item_data['product_id'], 'price_item_train', $train_price);
				$new_price = floatval($sqm) * floatval($quantity) * floatval($train_price);
				update_post_meta($item_data['product_id'], 'train_delivery', $new_price);
				$order_train = $order_train + $new_price;
			} else {
				$new_price = 0;
			}
			$total = $total + $new_price;
			$tax = ($tax_rate * $total) / 100;

			$line_tax_data = array(
				'total' => array(
					1 => $tax,
				),
				'subtotal' => array(
					1 => $tax,
				),
			);
			/*
			 * Doc to change order item meta: https://www.ibenic.com/manage-order-item-meta-woocommerce/
			 */
			if ($quantity == 0 || empty($quantity)) {
				// No 'quantity' product meta (Specials: Other colour, French Doors Cut): use the order item quantity.
				$quantity = max(1, (int) $item_data->get_quantity());
				$total = floatval($price) * $quantity;
				$tax = ($tax_rate * $total) / 100;
				$line_tax_data = array(
					'total' => array(1 => $tax),
					'subtotal' => array(1 => $tax),
				);
			}

			wc_update_order_item_meta($item_id, '_qty', $quantity, $prev_value = '');
			wc_update_order_item_meta($item_id, '_line_tax', $tax, $prev_value = '');
			wc_update_order_item_meta($item_id, '_line_subtotal_tax', $tax, $prev_value = '');
			wc_update_order_item_meta($item_id, '_line_subtotal', $total, $prev_value = '');
			wc_update_order_item_meta($item_id, '_line_total', $total, $prev_value = '');
			wc_update_order_item_meta($item_id, '_line_tax_data', $line_tax_data);

			## -- Make your checking and calculations -- ##
			$new_total = $new_total + $total + $tax; // <== Fake calculation
		}
	}

	if ($order_train > 0) {
		update_post_meta($order_id, 'order_train', $order_train);
	}

	if ($pos === false) {

		$tax_shipping_total = 0;
		foreach ($order->get_items('tax') as $item_id => $item_tax) {
			// Tax shipping total
			$tax_shipping_total = $item_tax->get_shipping_tax_total();
		}
		//$total_price = $subtotal_price + $total_tax;
		$order_data = $order->get_data();
		$total_price = $new_total + floatval($order_data['shipping_total']) + floatval($tax_shipping_total);
		update_post_meta($order_id, '_order_total', $total_price);
	}

	if ($components === true) {
		update_post_meta($order_id, 'order_components_type', $components_type);
	} else {
		update_post_meta($order_id, 'order_components_type', 'no component find');
	}
}


// Change cart items price if they are components
add_action('woocommerce_before_calculate_totals', 'set_custom_cart_item_price_components', 99);

function set_custom_cart_item_price_components($cart_object)
{

	// First loop to check if product 11 is in cart
	foreach ($cart_object->cart_contents as $key => $cart_item) {
		// get term to find if is component
		$product_cat = '';
		$terms = get_the_terms($cart_item['product_id'], 'product_cat');
		if ($terms) {
			foreach ($terms as $term) {
				$product_cat = $term->slug;
			}
		}

		if ($product_cat == 'components') {
			// get discount user meta
			$discount_components = floatval(get_user_meta(get_current_user_id(), 'discount_components', true));
			// get regular price
			$OriginalPrice = floatval($cart_item['data']->get_price());

			// calculate new price with discount
			if (!empty($discount_components) || $discount_components > 0) {
				$discount_price = (float)(($discount_components * $OriginalPrice) / 100);

				$FinalPrice = $OriginalPrice - $discount_price;
			} else {
				$FinalPrice = (float)$cart_item['data']->get_price();
			}
			// set new price item
			$cart_item['data']->set_price($FinalPrice);
		}

		// Fix: changed || to && (logical error - condition was always true)
		if (empty($product_cat) && ($product_cat != 'components-fob' && $product_cat != 'pos')) {
			$sqm = get_post_meta($cart_item['product_id'], 'property_total', true);
			$quantity = get_post_meta($cart_item['product_id'], 'quantity', true);
			if ($sqm > 0) {
				$train_price = get_user_meta(get_current_user_id(), 'train_price', true);
				// Check if $train_price is strictly null or an empty string
				if ($train_price === null || $train_price === '') {
					$train_price = get_post_meta(1, 'train_price', true);
				}
				update_post_meta($cart_item['product_id'], 'price_item_train', $train_price);
				$new_price = (float)($sqm) * (float)$train_price;
				update_post_meta($cart_item['product_id'], 'train_delivery', $new_price);
			}
			// Fix: Don't add train_delivery to item price - it's shown separately as "Sea freight"
			$price = get_post_meta($cart_item['product_id'], '_price', true);
			$cart_item['data']->set_price(floatval($price));
		}

		if ($product_cat == 'awning') {

			// Check if we have a final_price_uk
			if (isset($cart_item['final_price_uk']) && !empty($cart_item['final_price_uk'])) {
				$custom_price = floatval($cart_item['final_price_uk']);
				// Set the product's price
				$cart_item['data']->set_price($custom_price);
			}
			if (isset($cart_item['awning_sqm']) && !empty($cart_item['awning_sqm'])) {
				$custom_price = floatval($cart_item['final_price_uk']);
				$sqm = floatval($cart_item['awning_sqm']);

				// Inițializăm prețul suplimentar cu 0
				$sqm_price = 0;

				// Dacă e definită o suprafață > 0, calculăm prețul pe baza tren_price
				if ($sqm > 0) {
					$train_price = get_user_meta(get_current_user_id(), 'train_price', true);

					// Dacă train_price nu este setat la utilizator, îl preluăm din meta (ID = 1)
					if (empty($train_price)) {
						$train_price = (float)get_post_meta(1, 'train_price', true);
					}

					// Stocăm datele pentru prețul “pe tren” și totalul pe tren
					$cart_item['price_train'] = (float)$train_price;
					$sqm_price = $sqm * (float)$train_price;
					$cart_item['train_delivery'] = $sqm_price;
				}

				// Calculăm prețul final ca sumă a prețului de bază și a celui suplimentar
				$FinalPrice = $custom_price + $sqm_price;

				// Setăm noul preț în coș
				$cart_item['data']->set_price($FinalPrice);
			}
		}
	}
}


// change price html single template
add_filter('woocommerce_get_price_html', 'wpa83368_price_html', 100, 2);
function wpa83368_price_html($price, $product)
{
	// get term to find if is component
	$product_cat = '';
	$terms = get_the_terms($product->is_type('variation') ? $product->get_parent_id() : $product->get_id(), 'product_cat');
	if (is_array($terms)) {
		foreach ($terms as $term) {
			$product_cat = $term->slug;
		}
	}

	// return $product->price;
	if ($product_cat == 'components') {
		//        if ( in_array ( $product->product_type, $product_types ) && !(is_shop()) ) {
		//            return '';
		//        }
		return '£<span>' . $product->get_price() . ' <small>per BOX +VAT</small></span>';
	} elseif ($product_cat == 'components-fob') {
		//        if ( in_array ( $product->product_type, $product_types ) && !(is_shop()) ) {
		//            return '';
		//        }
		return '$<span>' . $product->get_price() . ' <small>per BOX</small></span>';
	} elseif ($product_cat == 'pos') {
		//        if ( in_array ( $product->product_type, $product_types ) && !(is_shop()) ) {
		//            return '';
		//        }
		return '$<span>' . $product->get_price() . ' <small>+VAT</small></span>';
	} else {
		return '£<span>' . $product->get_price() . '' . $product->get_price_suffix() . '</span>';
	}
}


/**
 * Lightweight logger — writes to error_log and to my_custom_log when available.
 */
function matrix_sqm_log($msg) {
    error_log('[MATRIX-SQM] ' . $msg);
    if (function_exists('my_custom_log')) {
        my_custom_log('MATRIX-SQM', $msg);
    }
}

// Add Total SQM to WooCommerce Reports page
add_action('admin_footer', 'matrix_add_sqm_to_wc_reports');
function matrix_add_sqm_to_wc_reports() {
    $screen = get_current_screen();
    matrix_sqm_log('admin_footer fired. screen=' . ($screen ? $screen->id : 'null'));
    if (!$screen || $screen->id !== 'woocommerce_page_wc-reports') {
        return;
    }
    matrix_sqm_log('on wc-reports screen, building SQM query');

    // Get date range from URL parameters
    $range = isset($_GET['range']) ? sanitize_text_field($_GET['range']) : '7day';
    $total_sqm = number_format(matrix_get_reports_total_sqm($range), 2);

    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var sqmHtml = '<li style="border-color: #3498db;">' +
            '<strong style="font-size: 24px;"><?php echo esc_js($total_sqm); ?> m²</strong>' +
            '<small>total SQM in this period</small>' +
            '</li>';

        // Insert after "items purchased" or at the end of the legend
        var $legend = $('.chart-legend');
        if ($legend.length) {
            $legend.append(sqmHtml);
        }
    });
    </script>
    <?php
}

/**
 * Total SQM for a report range, unformatted. Used by the WooCommerce Reports page
 * and by the dashboard widget, so both show the same figure.
 *
 * @param string $range year, last_month, month, custom (dates from the URL) or 7day.
 * @return float
 */
function matrix_get_reports_total_sqm($range)
{
    global $wpdb;

    $start_date = '';
    $end_date = '';

    switch ($range) {
        case 'year':
            $start_date = date('Y-01-01');
            $end_date = date('Y-m-d');
            break;
        case 'last_month':
            $start_date = date('Y-m-01', strtotime('last month'));
            $end_date = date('Y-m-t', strtotime('last month'));
            break;
        case 'month':
            $start_date = date('Y-m-01');
            $end_date = date('Y-m-d');
            break;
        case 'custom':
            $start_date = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : date('Y-m-d', strtotime('-7 days'));
            $end_date = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : date('Y-m-d');
            break;
        default: // 7day
            // Today and the 6 days before, as WC_Admin_Report::calculate_current_range()
            $start_date = date('Y-m-d', strtotime('-6 days'));
            $end_date = date('Y-m-d');
    }

    // Query total SQM. wp_custom_orders has no UNIQUE constraint on idOrder so
    // recalc / bulk-insert paths can leave duplicate rows per order; the inner
    // subquery dedupes by taking the highest-id (latest insert) row per order.
    // wp_posts.post_status is the authoritative status set (mirrors groups-portfolio-sqm.php).
    $post_statuses = array(
        'wc-on-hold', 'wc-completed', 'wc-pending', 'wc-processing',
        'wc-inproduction', 'wc-paid', 'wc-waiting', 'wc-revised', 'wc-inrevision',
    );
    $status_placeholders = implode(',', array_fill(0, count($post_statuses), '%s'));

    $query = $wpdb->prepare(
        "SELECT COALESCE(SUM(latest.sqm), 0) as total_sqm
         FROM (
             SELECT co.idOrder, co.sqm
             FROM {$wpdb->prefix}custom_orders co
             INNER JOIN (
                 SELECT idOrder, MAX(id) AS max_id
                 FROM {$wpdb->prefix}custom_orders
                 GROUP BY idOrder
             ) latest_ids ON latest_ids.idOrder = co.idOrder AND latest_ids.max_id = co.id
         ) latest
         INNER JOIN {$wpdb->posts} p ON p.ID = latest.idOrder
         WHERE DATE(p.post_date) BETWEEN %s AND %s
         AND p.post_status IN ($status_placeholders)
         AND p.post_type = 'shop_order'",
        array_merge([$start_date, $end_date], $post_statuses)
    );

    $total_sqm = $wpdb->get_var($query);
    if ($wpdb->last_error) {
        matrix_sqm_log('DB ERROR: ' . $wpdb->last_error);
    }

    return floatval($total_sqm);
}

/**
 * Whether the current user has WooCommerce > Reports in the menu. Call after admin_menu:
 * matrix_dashboard_menu_control() removes the item for employe, china_admin etc.
 */
function matrix_user_has_wc_reports()
{
    global $submenu;
    $items = isset($submenu['woocommerce']) ? (array) $submenu['woocommerce'] : array();
    return current_user_can('view_woocommerce_reports') && in_array('wc-reports', array_column($items, 2), true);
}

/**
 * Dashboard widget with the WooCommerce "Sales by date" report.
 */
add_action('wp_dashboard_setup', 'matrix_register_reports_dashboard_widget', 20);
function matrix_register_reports_dashboard_widget()
{
    if (!function_exists('WC') || !matrix_user_has_wc_reports()) {
        return;
    }
    wp_add_dashboard_widget('matrix_reports_widget', 'Reports', 'matrix_reports_dashboard_widget', null, null, 'normal', 'high');

    // Screen Options > Layout: 1-4 columns, saved per user (screen_layout_dashboard)
    $screen = get_current_screen();
    if ($screen) {
        $screen->add_option('layout_columns', array('max' => 4, 'default' => 1));
    }
}

// WooCommerce loads the chart scripts (flot, reports.js) only on the screens in this list
add_filter('woocommerce_reports_screen_ids', 'matrix_reports_scripts_on_dashboard');
function matrix_reports_scripts_on_dashboard($screen_ids)
{
    if (matrix_user_has_wc_reports()) {
        $screen_ids[] = 'dashboard';
    }
    return $screen_ids;
}

function matrix_reports_dashboard_widget()
{
    include_once WC()->plugin_path() . '/includes/admin/reports/class-wc-admin-report.php';
    include_once WC()->plugin_path() . '/includes/admin/reports/class-wc-report-sales-by-date.php';

    $ranges = array(
        '7day'       => 'Last 7 days',
        'month'      => 'This month',
        'last_month' => 'Last month',
        'year'       => 'Year',
    );
    $range = isset($_GET['matrix_range']) ? sanitize_key(wp_unslash($_GET['matrix_range'])) : '7day';
    if (!isset($ranges[$range])) {
        $range = '7day';
    }

    $report = new WC_Report_Sales_By_Date();
    // Same colours as WC_Report_Sales_By_Date::output_report()
    $report->chart_colours = array(
        'sales_amount'     => '#b1d4ea',
        'net_sales_amount' => '#3498db',
        'average'          => '#b1d4ea',
        'net_average'      => '#3498db',
        'order_count'      => '#dbe1e3',
        'item_count'       => '#ecf0f1',
        'shipping_amount'  => '#5cc488',
        'coupon_amount'    => '#f1c40f',
        'refund_amount'    => '#e74c3c',
    );
    $report->calculate_current_range($range);
    // The legend loads the data that get_main_chart() needs, so it has to come first
    $legend = $report->get_chart_legend();
    $legend[] = array(
        'title' => '<strong>' . esc_html(number_format(matrix_get_reports_total_sqm($range), 2)) . ' m²</strong> total SQM in this period',
        'color' => '#3498db',
    );
    ?>
    <style>
        /* Columns chosen in Screen Options. Core sets the widths by window size, hence !important */
        @media (min-width: 800px) {
            #dashboard-widgets.columns-1 .postbox-container {width: 100% !important;}
            #dashboard-widgets.columns-2 .postbox-container {width: 50% !important; float: right !important;}
            #dashboard-widgets.columns-3 .postbox-container {width: 33.33% !important; float: right !important;}
            #dashboard-widgets.columns-4 .postbox-container {width: 25% !important; float: left !important;}
            #dashboard-widgets.columns-2 #postbox-container-1,
            #dashboard-widgets.columns-3 #postbox-container-1,
            #dashboard-widgets.columns-3 #postbox-container-2 {float: left !important;}
            #dashboard-widgets.columns-3 #postbox-container-3 .empty-container,
            #dashboard-widgets.columns-4 .postbox-container .empty-container {height: 250px !important;}
        }
        #dashboard-widgets.columns-1 .empty-container,
        #dashboard-widgets.columns-2 #postbox-container-3 .empty-container,
        #dashboard-widgets.columns-2 #postbox-container-4 .empty-container,
        #dashboard-widgets.columns-3 #postbox-container-4 .empty-container {display: none;}
        #matrix_reports_widget .mrw-ranges {display: flex; flex-wrap: wrap; gap: 6px 14px; margin: 0 0 12px;}
        #matrix_reports_widget .mrw-ranges .current {font-weight: 600; color: #1d2327; text-decoration: none;}
        #matrix_reports_widget .mrw-ranges .mrw-full {margin-left: auto;}
        #matrix_reports_widget .mrw-legend {display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 8px; margin: 0 0 14px; padding: 0; list-style: none;}
        #matrix_reports_widget .mrw-legend li {margin: 0; padding: 6px 8px; border-left: 4px solid; background: #f6f7f7; color: #646970; font-size: 12px; line-height: 1.4;}
        #matrix_reports_widget .mrw-legend strong {display: block; font-size: 16px; font-weight: 400; color: #1d2327;}
        #matrix_reports_widget .mrw-legend del {display: block;}
        #matrix_reports_widget .chart-placeholder {width: 100%; height: 280px;}
        .chart-tooltip {position: absolute; display: none; padding: 4px 8px; border-radius: 3px; background: #1d2327; color: #fff; font-size: 12px; z-index: 9999;}
    </style>
    <div class="mrw-ranges">
        <?php foreach ($ranges as $key => $label) : ?>
            <a href="<?php echo esc_url(add_query_arg('matrix_range', $key, admin_url('index.php'))); ?>"<?php echo $key === $range ? ' class="current" aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
        <a class="mrw-full" href="<?php echo esc_url(admin_url('admin.php?page=wc-reports&range=' . $range)); ?>">Full report</a>
    </div>
    <ul class="mrw-legend">
        <?php foreach ($legend as $item) : ?>
            <li style="border-color: <?php echo esc_attr($item['color']); ?>"<?php if (isset($item['highlight_series'])) : ?> class="highlight_series" data-series="<?php echo esc_attr($item['highlight_series']); ?>"<?php endif; ?>>
                <?php echo wp_kses_post($item['title']); ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
    $report->get_main_chart();
}


/**
 * Keep wp_custom_orders.status aligned with wp_posts.post_status.
 *
 * Forward sync: whenever an order status changes, mirror it to the custom table.
 * The custom table stores the status without the wc- prefix.
 */
add_action('woocommerce_order_status_changed', 'matrix_sync_custom_order_status', 20, 4);
function matrix_sync_custom_order_status($order_id, $from_status, $to_status, $order = null)
{
    global $wpdb;
    $rows = $wpdb->update(
        $wpdb->prefix . 'custom_orders',
        array('status' => $to_status),
        array('idOrder' => (int) $order_id),
        array('%s'),
        array('%d')
    );
    matrix_sqm_log("status_changed order=$order_id from=$from_status to=$to_status updated_rows=" . var_export($rows, true));
}

/**
 * Catch-all sync on order save (admin edit, payment update, etc.) — covers
 * paths that mutate post_status without firing woocommerce_order_status_changed.
 */
add_action('woocommerce_update_order', 'matrix_sync_custom_order_status_on_update', 20, 1);
function matrix_sync_custom_order_status_on_update($order_id)
{
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    global $wpdb;
    $wpdb->update(
        $wpdb->prefix . 'custom_orders',
        array('status' => $order->get_status()),
        array('idOrder' => (int) $order_id),
        array('%s'),
        array('%d')
    );
}

/**
 * One-shot backfill: align all existing wp_custom_orders.status rows with
 * the current wp_posts.post_status (stripping the wc- prefix). Runs once
 * per option flag; admins can re-run by deleting the option.
 */
add_action('admin_init', 'matrix_backfill_custom_orders_status_once');
function matrix_backfill_custom_orders_status_once()
{
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    if (get_option('matrix_custom_orders_status_backfilled_v1') === 'yes') {
        return;
    }

    global $wpdb;
    $rows = $wpdb->query(
        "UPDATE {$wpdb->prefix}custom_orders co
         INNER JOIN {$wpdb->posts} p ON p.ID = co.idOrder
         SET co.status = REPLACE(p.post_status, 'wc-', '')
         WHERE co.status <> REPLACE(p.post_status, 'wc-', '')
           AND p.post_type = 'shop_order'"
    );
    matrix_sqm_log('backfill ran. affected_rows=' . var_export($rows, true) . ' last_error=' . $wpdb->last_error);

    update_option('matrix_custom_orders_status_backfilled_v1', 'yes', false);

    if (is_admin() && function_exists('add_action')) {
        add_action('admin_notices', function () use ($rows) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'Matrix: sincronizate ' . intval($rows) . ' rânduri wp_custom_orders.status cu wp_posts.post_status.';
            echo '</p></div>';
        });
    }
}

/**
 * Manual dedup tool. Backs up the full table to a dated backup table FIRST,
 * then deletes older duplicate rows (keeps MAX(id) per idOrder).
 *
 * Trigger ONLY when an admin visits:
 *   /wp-admin/?matrix_dedup_custom_orders=1
 * Requires manage_woocommerce + WP nonce (action: matrix_dedup_custom_orders).
 * Does NOT auto-run — destructive, must be invoked explicitly.
 */
add_action('admin_init', 'matrix_dedup_custom_orders_handler');
function matrix_dedup_custom_orders_handler()
{
    if (empty($_GET['matrix_dedup_custom_orders'])) {
        return;
    }
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Forbidden');
    }
    check_admin_referer('matrix_dedup_custom_orders');

    global $wpdb;
    $table  = $wpdb->prefix . 'custom_orders';
    $backup = $wpdb->prefix . 'custom_orders_backup_' . date('Ymd_His');

    // 1. Backup full table.
    $wpdb->query("CREATE TABLE {$backup} LIKE {$table}");
    if ($wpdb->last_error) {
        wp_die('Backup table create failed: ' . esc_html($wpdb->last_error));
    }
    $wpdb->query("INSERT INTO {$backup} SELECT * FROM {$table}");
    if ($wpdb->last_error) {
        wp_die('Backup copy failed: ' . esc_html($wpdb->last_error));
    }
    $backup_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$backup}");

    // 2. Delete duplicate (older) rows.
    $deleted = $wpdb->query(
        "DELETE co1 FROM {$table} co1
         INNER JOIN (
             SELECT idOrder, MAX(id) AS keep_id
             FROM {$table}
             WHERE idOrder <> ''
             GROUP BY idOrder
             HAVING COUNT(*) > 1
         ) co2 ON co1.idOrder = co2.idOrder
         WHERE co1.id < co2.keep_id"
    );
    $last_error = $wpdb->last_error;
    matrix_sqm_log("dedup manual: backup={$backup} backup_count={$backup_count} deleted=" . var_export($deleted, true) . " err={$last_error}");

    update_option('matrix_custom_orders_deduped_v1', 'yes', false);

    wp_safe_redirect(add_query_arg(array(
        'matrix_dedup_done' => 1,
        'deleted'           => intval($deleted),
        'backup'            => $backup,
    ), admin_url()));
    exit;
}

add_action('admin_notices', 'matrix_dedup_custom_orders_notice');
function matrix_dedup_custom_orders_notice()
{
    if (empty($_GET['matrix_dedup_done'])) {
        return;
    }
    echo '<div class="notice notice-success is-dismissible"><p>';
    echo 'Matrix dedup OK. Șterse: <strong>' . intval($_GET['deleted'] ?? 0) . '</strong> rânduri. ';
    echo 'Backup salvat în tabela <code>' . esc_html($_GET['backup'] ?? '') . '</code>.';
    echo '</p></div>';
}

/**
 * Enforce uniqueness on wp_custom_orders.idOrder at schema level so future
 * duplicate inserts fail fast instead of accumulating silently.
 *
 * Runs once per option flag. Safety guards:
 * - Skips if duplicates still exist (ALTER would otherwise fail with 1062).
 * - Skips if the unique key (or an equivalent name) is already present.
 * - Logs result; admin can re-run by deleting matrix_custom_orders_unique_v1.
 */
add_action('admin_init', 'matrix_add_custom_orders_unique_key_once');
function matrix_add_custom_orders_unique_key_once()
{
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    if (get_option('matrix_custom_orders_unique_v1') === 'yes') {
        return;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'custom_orders';

    // Block if duplicates still exist.
    $dup_count = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM (
            SELECT idOrder FROM {$table}
            WHERE idOrder <> ''
            GROUP BY idOrder HAVING COUNT(*) > 1
         ) t"
    );
    if ($dup_count > 0) {
        matrix_sqm_log("unique key skipped: {$dup_count} duplicate idOrder rows still present — run dedup first");
        return;
    }

    // Block if a unique key on idOrder already exists.
    $existing = $wpdb->get_results(
        "SHOW INDEX FROM {$table} WHERE Column_name = 'idOrder' AND Non_unique = 0",
        ARRAY_A
    );
    if (!empty($existing)) {
        update_option('matrix_custom_orders_unique_v1', 'yes', false);
        matrix_sqm_log('unique key already present on idOrder — marking option as set');
        return;
    }

    // Drop the redundant non-unique index so the UNIQUE replaces it cleanly.
    $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_idOrder");
    $drop_err = $wpdb->last_error;

    // Step 1: shrink idOrder so the UNIQUE index fits the 1000-byte limit on
    // utf8mb4 (varchar(255) * 4 = 1020 bytes). idOrder always holds numeric
    // post IDs, so varchar(20) is plenty.
    $shrink = $wpdb->query("ALTER TABLE {$table} MODIFY idOrder VARCHAR(20) NOT NULL DEFAULT ''");
    $shrink_err = $wpdb->last_error;

    // Step 2: add the UNIQUE key. If shrink failed for any reason, fall back
    // to a prefix UNIQUE on the original column width.
    if ($shrink !== false && $shrink_err === '') {
        $ok = $wpdb->query("ALTER TABLE {$table} ADD UNIQUE KEY uk_idOrder (idOrder)");
    } else {
        $ok = $wpdb->query("ALTER TABLE {$table} ADD UNIQUE KEY uk_idOrder (idOrder(190))");
    }
    $alter_err = $wpdb->last_error;
    matrix_sqm_log("unique key apply: ok=" . var_export($ok, true) . " drop_idx_err={$drop_err} shrink_err={$shrink_err} alter_err={$alter_err}");

    if ($ok !== false && $alter_err === '') {
        update_option('matrix_custom_orders_unique_v1', 'yes', false);
        add_action('admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo 'Matrix: UNIQUE KEY uk_idOrder adăugat pe wp_custom_orders. Inserările duplicate vor fi blocate la nivel de schemă.';
            echo '</p></div>';
        });
    } else {
        add_action('admin_notices', function () use ($alter_err) {
            echo '<div class="notice notice-error is-dismissible"><p>';
            echo 'Matrix: nu am putut adăuga UNIQUE KEY pe wp_custom_orders. Eroare: ' . esc_html($alter_err);
            echo '</p></div>';
        });
    }
}

/**
 * Two people can keep the same order open in wp-admin.
 *
 * WordPress locks a post while someone edits it and shows the second user
 * "X is currently editing this post. Do you want to take over?". For orders
 * this blocked viewing an order someone else had open. The dialog is hidden
 * for shop_order only; the lock itself still exists.
 *
 * Note: if both users press Update, the last save wins (status, order fields,
 * total recalculation on save_post). AJAX boxes such as Recalculate Order save
 * on their own.
 */
add_filter('show_post_locked_dialog', 'matrix_hide_order_lock_dialog', 10, 2);
function matrix_hide_order_lock_dialog($show, $post)
{
	if ($post && $post->post_type === 'shop_order') {
		return false;
	}
	return $show;
}


/**
 * Fallback shipping rate: a package with no rates at all gets "By Sea" (GBP 0), so checkout
 * never stops with "No shipping method has been selected".
 *
 * Delivery prices come from Advanced Flat Rate Shipping rules per dealer (User condition). On
 * WooCommerce 11 / PHP 8.3 a cart sometimes ends up with no rate at all (also cached in the session),
 * which blocked Place order. Real rates are never replaced: the fallback is added only when a package
 * has none, and every use is logged so the dealer's rule can be checked.
 *
 * Runs on woocommerce_shipping_packages because woocommerce_package_rates is skipped when the
 * (empty) rates come from the session cache.
 *
 * The rate id is 'forceall': Advanced Flat Rate Shipping is set to "Force all shipping methods" and
 * keeps only the rate with that key (afrsm_pro_update_chosen_shipping_method_total()). Any other id
 * leaves it with an empty entry, a null cart shipping total and an "Undefined variable $key" warning.
 */
add_filter('woocommerce_shipping_packages', 'matrix_fallback_shipping_rate', 99);
function matrix_fallback_shipping_rate($packages)
{
	if (!is_array($packages) || !class_exists('WC_Shipping_Rate')) {
		return $packages;
	}
	foreach ($packages as $key => $package) {
		if (empty($package['contents']) || !empty($package['rates'])) {
			continue;
		}
		$rate = new WC_Shipping_Rate('forceall', 'By Sea', 0, array(), 'matrix_fallback', 0);
		$packages[$key]['rates'] = array($rate->get_id() => $rate);
		error_log('[matrix_fallback_shipping_rate] No shipping rate for package ' . $key . ', user ' . get_current_user_id() . ': using By Sea fallback.');
	}
	return $packages;
}
