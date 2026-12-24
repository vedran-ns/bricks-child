<?php 
/**
 * Register/enqueue custom scripts and styles
 */
add_action( 'wp_enqueue_scripts', function() {
    // Enqueue your files on the canvas & frontend, not the builder panel. Otherwise custom CSS might affect builder)
    if ( ! bricks_is_builder_main() ) {
        wp_enqueue_style( 'bricks-child', get_stylesheet_uri(), ['bricks-frontend'], filemtime( get_stylesheet_directory() . '/style.css' ) );
    }
} );

/**
 * Register custom elements
 */
add_action( 'init', function() {
  $element_files = [
    __DIR__ . '/elements/title.php',
  ];

  foreach ( $element_files as $file ) {
    \Bricks\Elements::register_element( $file );
  }
}, 11 );

/**
 * Add text strings to builder
 */
add_filter( 'bricks/builder/i18n', function( $i18n ) {
  // For element category 'custom'
  $i18n['custom'] = esc_html__( 'Custom', 'bricks' );

  return $i18n;
} );

include(get_stylesheet_directory()."/api/beluga-api.php") ;
include(get_stylesheet_directory()."/api/google-sheet-products-api.php") ;
include_once get_stylesheet_directory() . '/inc/affiliatewp-tweaks.php';



/*################## Display Billing birthdate field to checkout, order, and My Account addresses ######################*/

add_filter( 'woocommerce_checkout_fields', 'display_birthdate_billing_field', 20, 1 );
function display_birthdate_billing_field($fields) {
 
  // $current_user = wp_get_current_user(); // Get the current user
   // $birthdate = get_user_meta( $current_user->ID, 'billing_birthdate', true ); // Retrieve the birthdate

    $fields['billing']['billing_birthdate'] = array(
        'type'        => 'date',
        'label'       => __('Birthdate'),
        'class'       => array('form-row-wide'),
        'priority'    => 25,
        'required'    => true,
        'clear'       => true,
       // 'default'     => esc_attr( $birthdate ), // Use 'default' for WooCommerce field default values
        'custom_attributes' => array(
            'min' => date('Y-m-d', strtotime('-120 years')), 
            'max' => date('Y-m-d', strtotime('-18 years')),
        ),
    );

    return $fields;
}

//validate the birthdate and ensure the user is at least 18 years old:
add_action('woocommerce_checkout_process', 'validate_birthdate_field');
function validate_birthdate_field() {
    if (isset($_POST['billing_birthdate']) && !empty($_POST['billing_birthdate'])) {
        $birthdate = sanitize_text_field($_POST['billing_birthdate']);
        $birth_timestamp = strtotime($birthdate);

        if (!$birth_timestamp) {
            wc_add_notice(__('Invalid birthdate format.'), 'error');
            return;
        }

        $min_age = 18;
        $age_limit = strtotime("-$min_age years");

        if ($birth_timestamp > $age_limit) {
            wc_add_notice(__('You must be at least 18 years old to place an order.'), 'error');
        }
    } else {
        wc_add_notice(__('Birthdate is required.'), 'error');
    }
}


//prefill the date field on checkout via JavaScript
add_action( 'wp_footer', 'prefill_birthdate_field_js' );
function prefill_birthdate_field_js() {
    if ( is_checkout() ) {
        $current_user = wp_get_current_user();
        $birthdate = get_user_meta( $current_user->ID, 'billing_birthdate', true );
        if ( ! empty( $birthdate ) ) {
            ?>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const birthdateField = document.querySelector('[name="billing_birthdate"]');
                    if (birthdateField && !birthdateField.value) {
                        birthdateField.value = '<?php echo esc_js( $birthdate ); ?>';
                    }
                });
            </script>
            <?php
        }
    }
}


// Save Billing birthdate field value as user meta data
add_action( 'woocommerce_checkout_update_customer', 'save_account_billing_birthdate_field', 10, 2 );
function save_account_billing_birthdate_field( $customer, $data ){
    if ( isset($_POST['billing_birthdate']) && ! empty($_POST['billing_birthdate']) ) {
      $birthdate = sanitize_text_field($_POST['billing_birthdate']);
      if ( DateTime::createFromFormat('Y-m-d', $birthdate) ) { 
          $customer->update_meta_data( 'billing_birthdate', $birthdate );
      }
    }

}

// Admin orders Billing birthdate editable field and display
add_filter('woocommerce_admin_billing_fields', 'admin_order_billing_birthdate_editable_field');
function admin_order_billing_birthdate_editable_field( $fields ) {
    $fields['birthdate'] = array( 
      'label' => __('Birthdate', 'woocommerce'),
      'show'  => true,
      'wrapper_class' => 'form-field-wide',
      'style' => '',
      'value' => get_post_meta( get_the_ID(), 'billing_birthdate', true ) );

    return $fields;
}

// WordPress User: Add Billing birthdate editable field
add_filter('woocommerce_customer_meta_fields', 'wordpress_user_account_billing_birthdate_field');
function wordpress_user_account_billing_birthdate_field( $fields ) {
    $fields['billing']['fields']['billing_birthdate'] = array(
        'label'       => __('Birthdate', 'woocommerce'),
        'description' => __('', 'woocommerce')
    );
    return $fields;
}


// Add field to - my account
add_action( 'woocommerce_after_edit_address_form_billing', 'action_woocommerce_edit_account_form' );
function action_woocommerce_edit_account_form() {   
    woocommerce_form_field( 'billing_birthdate', array(
        'type'        => 'date',
        'label'       => __( 'Birthdate', 'woocommerce' ),
        'placeholder' => __( 'Date of Birth', 'woocommerce' ),
        'required'    => true,
        'custom_attributes' => array(
              'min' => date('Y-m-d', strtotime('-120 year')), // Set minimum date to today
              'max' => date('Y-m-d', strtotime('-18 year')) // Set maximum date to one year from today
          )
    ), esc_attr(get_user_meta( get_current_user_id(), 'billing_birthdate', true )));
}



// Validate on - my account
add_action( 'woocommerce_save_account_details_errors','action_woocommerce_save_account_details_errors', 10, 1 );
function action_woocommerce_save_account_details_errors( $args ){
    if ( isset($_POST['billing_birthdate']) && empty($_POST['billing_birthdate']) ) {
        $args->add( 'error', __( 'Please provide a birth date', 'woocommerce' ) );
    }
}


// Save Birthdate Field in My Account -> Billing Address
add_action('woocommerce_customer_save_address', 'save_billing_birthdate_on_account', 10, 2);
function save_billing_birthdate_on_account($user_id, $address_type) {   
    if ($address_type === 'billing' && isset($_POST['billing_birthdate']) && !empty($_POST['billing_birthdate'])) {
        $birthdate = sanitize_text_field($_POST['billing_birthdate']);
        if (DateTime::createFromFormat('Y-m-d', $birthdate)) { 
            update_user_meta($user_id, 'billing_birthdate', $birthdate);
        }
    }
}


// Save on - my account
/*add_action( 'woocommerce_save_account_details', 'action_woocommerce_save_account_details', 10, 1 );
function action_woocommerce_save_account_details( $user_id ) {  
    if( isset($_POST['billing_birthdate']) && ! empty($_POST['billing_birthdate']) ) {
        update_user_meta( $user_id, 'billing_birthdate', sanitize_text_field($_POST['billing_birthdate']) );
    }
}*/







   
/**
 * Add custom medication fields to SIMPLE products (Product Data > General).
 */
add_action('woocommerce_product_options_general_product_data', function() {

    global $product_object;
    if ( ! $product_object instanceof WC_Product ) {
        return;
    }

    // Show ONLY for simple products
    //if (  $product_object->is_type('simple') ) {


        // NOTE: show_if_simple makes WooCommerce JS toggle visibility live when product type changes.
        echo '<div class="options_group show_if_simple"><h4 style="margin-left: 11px;">Beluga Medication Data (Id is SKU, Type is Product Taxonomy)</h4>';


        woocommerce_wp_text_input([
            'id'          => 'medicine_favname',
            'label'       => __('Favorite Name', 'woocommerce'),
            'desc_tip'    => true,
            'description' => __('Used to populate Beluga API payload (formObj → patientPreference → name).', 'woocommerce'),
        ]);
       

        woocommerce_wp_text_input([
            'id'    => 'medicine_strength',
            'label' => __('Strength', 'woocommerce'),       
        ]);

        woocommerce_wp_text_input([
            'id'                => 'medicine_quantity',
            'label'             => __('Quantity', 'woocommerce'),
            'type'              => 'number',
            'custom_attributes' => ['min' => '0', 'step' => '1'],       
        ]);

        woocommerce_wp_select([
            'id'      => 'medicine_dispense',
            'label'   => __('Dispense', 'woocommerce'),
            'options' => [
                ''           => __('Select Dispense', 'woocommerce'),
                'Pen Needle' => __('Pen Needle', 'woocommerce'),
                'Milliliter' => __('Milliliter', 'woocommerce'),
                'Gram'       => __('Gram', 'woocommerce'),
                'Each'       => __('Each', 'woocommerce'),
				'Tablet'       => __('Tablet', 'woocommerce'),
            ],
        ]);

        woocommerce_wp_text_input([
            'id'                => 'medicine_refills',
            'label'             => __('Refills', 'woocommerce'),
            'type'              => 'number',
            'custom_attributes' => ['min' => '0', 'step' => '1'],
        ]);

        woocommerce_wp_text_input([
            'id'                => 'medicine_days',
            'label'             => __('Days', 'woocommerce'),
            'type'              => 'number',
            'custom_attributes' => ['min' => '0', 'step' => '1'],
        ]);

        woocommerce_wp_textarea_input([
            'id'          => 'medicine_sig',
            'label'       => __('Sig', 'woocommerce'),       
        ]);

        woocommerce_wp_textarea_input([
            'id'          => 'medicine_pharmacy_notes',
            'label'       => __('Pharmacy Notes', 'woocommerce'),
        ]);

        woocommerce_wp_select([
            'id' => "medicine_category",       
            'label' => __('Medication Category', 'woocommerce'),
            'options' => [
                '' => __('Choose category', 'woocommerce'),
                'hairlossmen' => __('Hairlossmen', 'woocommerce'),
                'NAD' => __('NAD', 'woocommerce'),
                'Weightloss1' => __('Weightloss1', 'woocommerce'),
                'Weightloss2' => __('Weightloss2', 'woocommerce'),
                'Weightloss3' => __('Weightloss3', 'woocommerce'),
                'Weightloss4' => __('Weightloss4', 'woocommerce'),
                'Weightloss5' => __('Weightloss5', 'woocommerce'),
				'Weightloss6' => __('Weightloss6', 'woocommerce'),
                ],        
        ]);

        woocommerce_wp_textarea_input([
            'id'          => 'medicine_info',
            'label'       => __('Medication Info', 'woocommerce'),
        ]);
   

    echo '</div>';

    //}

     //if (  !$product_object->is_type('simple') ) 
     echo '<div class="options_group"><h4 class="show_if_variable" style="margin-left: 11px;">Beluga Medication Data (Id is SKU, Type is Product Taxonomy, Other fields are stored in variations)</h4>';
 
        woocommerce_wp_text_input([
            'id'          => 'medicine_pharmacy_id',
            'label'       => __('Pharmacy ID', 'woocommerce'),
            'desc_tip'    => true,
            'description' => __('External pharmacy identifier for API payload.', 'woocommerce'),
        ]);
        

        woocommerce_wp_select([
            'id'      => 'medicine_visit_type',
            'label'   => __('Visit Type', 'woocommerce'),
            'options' => [
                ''          => __('Select Visit Type', 'woocommerce'),
                'weightloss'=> __('Weightloss', 'woocommerce'),
                'hairloss'  => __('Hair Loss', 'woocommerce'),
                'antiAging' => __('Anti-Aging', 'woocommerce'),
                'acne'      => __('Acne', 'woocommerce'),
            ],
        ]);     


    echo '</div>';
});


add_action('woocommerce_admin_process_product_object', function($product) {

    $text_keys = [
        'medicine_favname',
        'medicine_pharmacy_id',
        'medicine_strength',
        'medicine_dispense',
        'medicine_sig',
        'medicine_category',
        'medicine_pharmacy_notes',
        'medicine_visit_type',
        'medicine_info',
    ];

    foreach ($text_keys as $key) {
        $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        $product->update_meta_data($key, $val);
    }

    // Quantity, Refills, Days: store as non-negative integers (or blank)
    foreach (['medicine_quantity','medicine_refills','medicine_days'] as $key) {
        $raw = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
        $val = ($raw === '' ? '' : (string) max(0, (int) $raw));
        $product->update_meta_data($key, $val);
    }

});



/*##################  Add custom fields to product variations ######################*/

// Add custom fields to variation edit screen
add_action('woocommerce_product_after_variable_attributes', 'add_custom_variation_fields', 10, 3);
function add_custom_variation_fields($loop, $variation_data, $variation) {
    /*woocommerce_wp_text_input([
        'id' => "medicine_concentration_{$loop}",
        'name' => "medicine_concentration[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_concentration', true),
        'label' => __('Concentration', 'woocommerce'),
        'placeholder' => __('1mg/ml', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-first',
    ]);*/

     echo '<h4 style="margin: 40px 0 8px;">Beluga Medication Data</h4>';

    woocommerce_wp_text_input([
        'id' => "medicine_favname_{$loop}",
        'name' => "medicine_favname[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_favname', true),
        'label' => __('Favorite Name', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-first',
    ]);

    woocommerce_wp_text_input([
        'id' => "medicine_strength_{$loop}",
        'name' => "medicine_strength[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_strength', true),
        'label' => __('Strength', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-last',
    ]);

    woocommerce_wp_text_input([
        'id' => "medicine_quantity_{$loop}",
        'name' => "medicine_quantity[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_quantity', true),
        'label' => __('Quantity', 'woocommerce'),
         'wrapper_class' => 'form-row form-row-first',
    ]);

      woocommerce_wp_select([
        'id' => "medicine_dispense_{$loop}",
        'name' => "medicine_dispense[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_dispense', true),
        'label' => __('Dispense', 'woocommerce'),
        'options' => [
            ''           => __('Select Dispense', 'woocommerce'),
            'Pen Needle' => __('Pen Needle', 'woocommerce'),
            'Milliliter' => __('Milliliter', 'woocommerce'),
            'Gram'       => __('Gram', 'woocommerce'),
            'Each'       => __('Each', 'woocommerce'),
			'Tablet'       => __('Tablet', 'woocommerce'),
        ],
        'wrapper_class' => 'form-row form-row-last',
    ]);
   
    woocommerce_wp_text_input([
        'id' => "medicine_refills_{$loop}",
        'name' => "medicine_refills[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_refills', true),
        'label' => __('Refills', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-first',
    ]);

    woocommerce_wp_text_input([
        'id' => "medicine_days_{$loop}",
        'name' => "medicine_days[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_days', true),
        'label' => __('Days', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-last',
    ]);
    
     woocommerce_wp_textarea_input([
        'id' => "medicine_sig_{$loop}",
        'name' => "medicine_sig[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_sig', true),
        'label' => __('Sig', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-first',

     ]);
    
    woocommerce_wp_textarea_input([
        'id' => "medicine_pharmacy_notes_{$loop}",
        'name' => "medicine_pharmacy_notes[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_pharmacy_notes', true),
        'label' => __('Pharmacy Notes', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-last',
    ]);

    woocommerce_wp_select([
        'id' => "medicine_category_{$loop}",
        'name' => "medicine_category[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_category', true),
        'label' => __('Medication Category', 'woocommerce'),
        'options' => [
            '' => __('Choose category', 'woocommerce'),
            'hairlossmen' => __('Hairlossmen', 'woocommerce'),
            'NAD' => __('NAD', 'woocommerce'),
            'Weightloss1' => __('Weightloss1', 'woocommerce'),
            'Weightloss2' => __('Weightloss2', 'woocommerce'),
            'Weightloss3' => __('Weightloss3', 'woocommerce'),
            'Weightloss4' => __('Weightloss4', 'woocommerce'),
            'Weightloss5' => __('Weightloss5', 'woocommerce'),
			'Weightloss6' => __('Weightloss6', 'woocommerce'),
        ],
         'wrapper_class' => 'form-row form-row-first',
    ]);

    woocommerce_wp_textarea_input([
        'id' => "medicine_info_{$loop}",
        'name' => "medicine_info[{$loop}]",
        'value' => get_post_meta($variation->ID, 'medicine_info', true),
        'label' => __('Medication Info', 'woocommerce'),
        'wrapper_class' => 'form-row form-row-last',
    ]);
}

// Save custom fields for product variations
add_action('woocommerce_save_product_variation', 'save_custom_variation_fields', 10, 2);
function save_custom_variation_fields($variation_id, $i) {
   $fields = [
        //'medicine_concentration',
        'medicine_strength',
        'medicine_quantity',
        'medicine_sig',
        'medicine_refills',
        'medicine_pharmacy_notes',
        'medicine_category',
        'medicine_days',
        'medicine_dispense',
        'medicine_favname',
        'medicine_info',
    ];
    
    foreach ($fields as $field) {
        if (isset($_POST[$field][$i])) {
            $value = sanitize_text_field($_POST[$field][$i]);
            update_post_meta($variation_id, $field, $value);
        }
    }
}

/*add_filter('woocommerce_add_cart_item_data', 'add_custom_variation_fields_to_cart', 10, 3);
function add_custom_variation_fields_to_cart($cart_item_data, $product_id, $variation_id) {
    // Get the variation ID
    $variation_id = !empty($variation_id) ? $variation_id : $product_id;

    // Retrieve custom fields from post meta
    $custom_fields = [
        //'medicine_concentration',
        //'medicine_strength',
        'medicine_quantity',
        //'medicine_sig',
        //'medicine_refills',
        //'medicine_days',
        //'medicine_dispense',
        //'medicine_favname',
        //'medicine_info',
    ];

    foreach ($custom_fields as $field) {
        $value = get_post_meta($variation_id, $field, true);
        
        if (!empty($value)) {
            $cart_item_data['custom_' . $field] = $value; // Prefix to avoid conflicts
        }
    }
    //error_log(print_r($cart_item_data, true));
    return $cart_item_data;
}*/


// Display custom fields in cart and order details (optional)
/*add_filter('woocommerce_get_item_data', 'display_custom_variation_fields_in_cart', 10, 2);
function display_custom_variation_fields_in_cart($item_data, $cart_item) {
    $fields = [
        //'custom_medicine_concentration' => __('Concentration', 'woocommerce'),
        //'custom_medicine_strength' => __('Strength', 'woocommerce'),
        'custom_medicine_quantity' => __('Quantity', 'woocommerce'),
        //'custom_medicine_sig' => __('Sig', 'woocommerce'),
        //'custom_medicine_refills' => __('Refills', 'woocommerce'),
        //'custom_medicine_days' => __('Days', 'woocommerce'),
        //'custom_medicine_dispense' => __('Dispense', 'woocommerce'),
        //'custom_medicine_favname' => __('Favorite Name', 'woocommerce'),
        //'custom_medicine_pharmacy_notes' => __('Pharmacy Notes', 'woocommerce'),
       // 'custom_medicine_category' => __(' Medication Category', 'woocommerce'),
      //'custom_medicine_info' => __('Medication Info', 'woocommerce'),
    ];

    foreach ($fields as $meta_key => $label) {
        //print_r($cart_item);
        if (!empty($cart_item[$meta_key]) || $cart_item[$meta_key] == '0') {
            $item_data[] = [
                'name'  => $label,
                'value' => $meta_key == 'custom_medicine_quantity' ? $cart_item[$meta_key]  : $cart_item[$meta_key],
            ];
        }
    }

    return $item_data;
}*/



// Add custom fields to the variation data on the frontend
/*add_filter('woocommerce_available_variation', 'add_custom_fields_to_variation_frontend');
function add_custom_fields_to_variation_frontend($variation_data) {
    $fields = [
        //'medicine_concentration' => 'Concentration',
        'medicine_favname' => 'Favorite Name',
        'medicine_strength' => 'Strength',
        'medicine_quantity' => 'Quantity', 
        'medicine_dispense' => 'Dispense',      
        'medicine_refills' => 'Refills',
        'medicine_days' => 'Days', 
        'medicine_sig' => 'Sig',
        //'medicine_pharmacy_notes' => 'Pharmacy Notes',
        //'medicine_category' => 'Medication Category',
        //'medicine_info' => 'Medication Info'
    ];

    foreach ($fields as $meta_key => $label) {
        $value = get_post_meta($variation_data['variation_id'], $meta_key, true);
        if (!empty($value) || $value == '0') {
            $variation_data[$meta_key] = $meta_key == 'medicine_quantity' ? $value : $value;
        }
    }

    return $variation_data;
}

// Display custom fields on the product page (optional)
add_action('woocommerce_single_variation', 'display_custom_fields_on_product_page', 20);
function display_custom_fields_on_product_page() {
    global $product;
    ?>
    <h4 id="var-info" style="margin: 20px 0;display:none;">Info</h4>
    <div class="variation-custom-fields">
        <div id="custom-variation-fields"></div>
    </div>
    <script type="text/javascript">
        jQuery(document).ready(function ($) {
            // Update custom fields dynamically based on the selected variation
            $('form.variations_form').on('show_variation', function (event, variation) {
                let fieldsHtml = '';

                if (variation.medicine_favname) {
                    fieldsHtml += '<p><strong>Favorite Name:</strong> ' + variation.medicine_favname + '</p>';
                }
                if (variation.medicine_concentration) {
                    fieldsHtml += '<p><strong>Concentration:</strong> ' + variation.medicine_concentration + '</p>';
                }
                if (variation.medicine_strength) {
                    fieldsHtml += '<p><strong>Strength:</strong> ' + variation.medicine_strength + '</p>';
                }
                if (variation.medicine_quantity) {
                    fieldsHtml += '<p><strong>Quantity:</strong> ' + variation.medicine_quantity + '</p>';
                }
                if (variation.medicine_dispense) {
                    fieldsHtml += '<p><strong>Dispense:</strong> ' + variation.medicine_dispense + '</p>';
                }
                
                if (variation.medicine_refills) {
                    fieldsHtml += '<p><strong>Refills:</strong> ' + variation.medicine_refills + '</p>';
                }
                 if (variation.medicine_days) {
                    fieldsHtml += '<p><strong>Days:</strong> ' + variation.medicine_days + '</p>';
                }
                if (variation.medicine_sig) {
                    fieldsHtml += '<p><strong>Sig:</strong> ' + variation.medicine_sig + '</p>';
                }                
                if (variation.medicine_pharmacy_notes) {
                    fieldsHtml += '<p><strong>Pharmacy Notes:</strong> ' + variation.medicine_pharmacy_notes + '</p>';
                }
                if (variation.medicine_category) {
                    fieldsHtml += '<p><strong>Medication Category:</strong> ' + variation.medicine_category + '</p>';
                }
                if (variation.medicine_info) {
                    fieldsHtml += '<p><strong>Medication Info:</strong> ' + variation.medicine_info + '</p>';
                }

                $('#custom-variation-fields').html(fieldsHtml);
                $('#var-info').show();
            });

            // Clear custom fields when no variation is selected
            $('form.variations_form').on('hide_variation', function () {
                $('#custom-variation-fields').html('');
            });
        });
    </script>
    <?php
}*/


/*##################  Limit purchase to the only one product ######################*/
add_filter('woocommerce_add_to_cart_validation', 'limit_cart_to_one_product', 10, 2);
function limit_cart_to_one_product($passed, $product_id) {
    // Get the cart items
    $cart = WC()->cart;

    // Check if there's already a product in the cart
    if ($cart->get_cart_contents_count() > 0) {
         if( has_term( 'glp-1', 'product_cat', $product_id ) ) {     
            // Empty the cart
            $cart->empty_cart();
            wc_add_notice(__('Your cart has been updated to only allow one GLP-1 weight loss medication at a time.', 'woocommerce'), 'notice');
        }
        else {
            foreach ($cart->get_cart() as $cart_item_key => $cart_item) {             
                //if(in_array($cart_item['data']->name, ['Semaglutide','Tirzepatide']))  {    
                if( has_term( 'glp-1', 'product_cat', $cart_item['product_id'] ) ) {                           
                    $cart->remove_cart_item($cart_item_key); 
                    wc_add_notice(sprintf(__('Only one medication type can be purchased at a time. GLP-1 weight loss medication (%s) has been removed from the cart.', 'woocommerce') , $cart_item['data']->name ), 'notice');
                    break;     
                }  
            }

        }       
    }

    if ($cart->get_cart_contents_count() > 1) {
         if( has_term( 'hairloss', 'product_cat', $product_id ) ) {     
            // Empty the cart
            $cart->empty_cart();
            wc_add_notice(__('Your cart has been updated to only allow one HAIR LOSS medication at a time.', 'woocommerce'), 'notice');
        }
        if( has_term( 'antiaging', 'product_cat', $product_id ) ) {     
            // Empty the cart
            $cart->empty_cart();
            wc_add_notice(__('Your cart has been updated to only allow one ANTI AGING medication at a time.', 'woocommerce'), 'notice');
        }
        if( has_term( 'acne', 'product_cat', $product_id ) ) {     
            // Empty the cart
            $cart->empty_cart();
            wc_add_notice(__('Your cart has been updated to only allow one ACNE medication at a time.', 'woocommerce'), 'notice');
        }
       /*else {
            foreach ($cart->get_cart() as $cart_item_key => $cart_item) {             
                //if(in_array($cart_item['data']->name, ['Semaglutide','Tirzepatide']))  {    
                if( has_term( 'hairloss', 'product_cat', $cart_item['product_id'] ) || has_term( 'antiaging', 'product_cat', $cart_item['product_id'] ) ) {                           
                    $cart->remove_cart_item($cart_item_key); 
                    wc_add_notice(sprintf(__('Only one medication type can be purchased at a time. GLP-1 weight loss medication (%s) has been removed from the cart.', 'woocommerce') , $cart_item['data']->name ), 'notice');
                    break;     
                }  
            }

        }*/       
    }

    return $passed;
}


add_action( 'template_redirect', 'enforce_cart_rules_glp1_and_hairloss' );

function enforce_cart_rules_glp1_and_hairloss() {

    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        return;
    }
    
    $removed = false;

    // ----------------------------------------
    // 1) The GLP-1 weight loss medication will be removed from the cart if more than one product is added.
    // ----------------------------------------
    if ( WC()->cart->get_cart_contents_count() > 1 ) {
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

            $product_id = (int) $cart_item['product_id'];

            if ( has_term( 'glp-1', 'product_cat', $product_id ) ) {
                WC()->cart->remove_cart_item( $cart_item_key );
                $removed = true;                
                break;
            }
        }
    }

    // ------------------------------------------------------------
    // 2) Hair Loss rule:
    // - Only 1 Hair Loss medication (category "hairloss")
    // - A mandatory virtual Medical Review fee product (ID 2745) must be present
    //   whenever a Hair Loss medication is in the cart
    // - Fee product (2745) cannot be purchased alone
    // ------------------------------------------------------------
    
    //Hair Loss medication will be removed from the cart if more than two product is added.
    if ( WC()->cart->get_cart_contents_count() > 2 ) {
        
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

            $product_id = (int) $cart_item['product_id'];

            if ( has_term( 'hairloss', 'product_cat', $product_id ) ) {
                WC()->cart->remove_cart_item( $cart_item_key );
                $removed = true; 
                
            }
        }
    }

    

    $medical_review_fee_id = 2745;

    $hairloss_med_keys = [];       // Hair Loss meds (category hairloss), excluding fee product
    $fee_item_key      = null;     // Cart item key for fee product if present

    foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

        $product_id = (int) $cart_item['product_id'];

        // Track the fee product by ID (it may or may not be in the hairloss category)
        if ( $product_id === $medical_review_fee_id ) {
            $fee_item_key = $cart_item_key;
            continue;
        }

        // Track Hair Loss medications by category
        if ( has_term( 'hairloss', 'product_cat', $product_id ) ) {
            $hairloss_med_keys[] = $cart_item_key;
        }
    }

    // (A) If more than one Hair Loss medication is in the cart, keep only the first one
    if ( count( $hairloss_med_keys ) > 1 ) {

        $keys_to_remove = array_slice( $hairloss_med_keys, 1 );

        foreach ( $keys_to_remove as $k ) {
            WC()->cart->remove_cart_item( $k );
        }

        wc_add_notice(
            __( 'Only one Hair Loss medication can be purchased at a time. Your cart was updated.', 'woocommerce' ),
            'notice'
        );

        // Refresh array after removals (keep the first item)
        $hairloss_med_keys = array_slice( $hairloss_med_keys, 0, 1 );
    }

    // (B) If there is a Hair Loss medication, ensure the medical review fee is in the cart
    if ( count( $hairloss_med_keys ) === 1 && empty( $fee_item_key ) ) {

        WC()->cart->add_to_cart( $medical_review_fee_id, 1 );

        wc_add_notice(
            __( 'A required Medical Review fee was automatically added to your cart for the selected Hair Loss medication.', 'woocommerce' ),
            'notice'
        );
    }

    // (C) If the fee product is in the cart without any Hair Loss medication, remove it
    if ( count( $hairloss_med_keys ) === 0 && ! empty( $fee_item_key ) ) {

        WC()->cart->remove_cart_item( $fee_item_key );

        /*wc_add_notice(
            __( 'The Medical Review fee cannot be purchased by itself. Please add a Hair Loss medication first.', 'woocommerce' ),
            'notice'
        );*/

        // Fee item key is no longer valid after removal
        $fee_item_key = null;
    }

    // (D) If fee product exists, force quantity to 1
    if ( ! empty( $fee_item_key ) ) {
        $fee_item = WC()->cart->get_cart_item( $fee_item_key );

        if ( ! empty( $fee_item['quantity'] ) && (int) $fee_item['quantity'] > 1 ) {
            WC()->cart->set_quantity( $fee_item_key, 1, true );
        }
    }


    // ------------------------------------------------------------
    // 3) Anti-Aging rule:
    // - Only 1 Anti-Aging medication (category "antiaging")
    // - A mandatory Medical Review fee product (ID 2747) must be present
    //   whenever a Anti-Aging medication is in the cart
    // - Fee product (2747) cannot be purchased alone
    // ------------------------------------------------------------
    
    //Hair Loss medication will be removed from the cart if more than two product is added.
    if ( WC()->cart->get_cart_contents_count() > 2 ) {
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

            $product_id = (int) $cart_item['product_id'];
            
            if ( has_term( 'antiaging', 'product_cat', $product_id ) ) {
                WC()->cart->remove_cart_item( $cart_item_key );
                $removed = true; 
                
            }
        }
    }


    $medical_review_fee_id = 2747;

    $antiaging_med_keys = [];       // Anti-Aging meds (category antiaging), excluding fee product
    $fee_item_key      = null;     // Cart item key for fee product if present

    foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

        $product_id = (int) $cart_item['product_id'];

        // Track the fee product by ID (it may or may not be in the antiaging category)
        if ( $product_id === $medical_review_fee_id ) {
            $fee_item_key = $cart_item_key;
            continue;
        }

        // Track Anti-Aging medications by category
        if ( has_term( 'antiaging', 'product_cat', $product_id ) ) {
            $antiaging_med_keys[] = $cart_item_key;
        }
    }

    // (A) If more than one Anti-Aging medication is in the cart, keep only the first one
    if ( count( $antiaging_med_keys ) > 1 ) {

        $keys_to_remove = array_slice( $antiaging_med_keys, 1 );

        foreach ( $keys_to_remove as $k ) {
            WC()->cart->remove_cart_item( $k );
        }

        wc_add_notice(
            __( 'Only one Anti-Aging medication can be purchased at a time. Your cart was updated.', 'woocommerce' ),
            'notice'
        );

        // Refresh array after removals (keep the first item)
        $antiaging_med_keys = array_slice( $antiaging_med_keys, 0, 1 );
    }

    // (B) If there is a Anti-Aging medication, ensure the medical review fee is in the cart
    if ( count( $antiaging_med_keys ) === 1 && empty( $fee_item_key ) ) {

        WC()->cart->add_to_cart( $medical_review_fee_id, 1 );

        wc_add_notice(
            __( 'A required Medical Review fee was automatically added to your cart for the selected Anti-Aging medication.', 'woocommerce' ),
            'notice'
        );
    }

    // (C) If the fee product is in the cart without any Anti-Aging medication, remove it
    if ( count( $antiaging_med_keys ) === 0 && ! empty( $fee_item_key ) ) {

        WC()->cart->remove_cart_item( $fee_item_key );

        /*wc_add_notice(
            __( 'The Medical Review fee cannot be purchased by itself. Please add a Anti-Aging medication first.', 'woocommerce' ),
            'notice'
        );*/

        // Fee item key is no longer valid after removal
        $fee_item_key = null;
    }

    // (D) If fee product exists, force quantity to 1
    if ( ! empty( $fee_item_key ) ) {
        $fee_item = WC()->cart->get_cart_item( $fee_item_key );

        if ( ! empty( $fee_item['quantity'] ) && (int) $fee_item['quantity'] > 1 ) {
            WC()->cart->set_quantity( $fee_item_key, 1, true );
        }
    }




    // ------------------------------------------------------------
    // 4) Acne rule:
    // - Only 1 Acne medication (category "acne")
    // - A mandatory Medical Review fee product (ID 4071) must be present
    //   whenever a Acne medication is in the cart
    // - Fee product (4071) cannot be purchased alone
    // ------------------------------------------------------------
    
    //Hair Loss medication will be removed from the cart if more than two product is added.
    if ( WC()->cart->get_cart_contents_count() > 2 ) {
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

            $product_id = (int) $cart_item['product_id'];
            
            if ( has_term( 'acne', 'product_cat', $product_id ) ) {
                WC()->cart->remove_cart_item( $cart_item_key );
                $removed = true; 
                
            }
        }
    }


    $medical_review_fee_id = 4071;

    $acne_med_keys = [];       // Acne meds (category acne), excluding fee product
    $fee_item_key      = null;     // Cart item key for fee product if present

    foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

        $product_id = (int) $cart_item['product_id'];

        // Track the fee product by ID (it may or may not be in the acne category)
        if ( $product_id === $medical_review_fee_id ) {
            $fee_item_key = $cart_item_key;
            continue;
        }

        // Track Acne medications by category
        if ( has_term( 'acne', 'product_cat', $product_id ) ) {
            $acne_med_keys[] = $cart_item_key;
        }
    }

    // (A) If more than one Acne medication is in the cart, keep only the first one
    if ( count( $acne_med_keys ) > 1 ) {

        $keys_to_remove = array_slice( $acne_med_keys, 1 );

        foreach ( $keys_to_remove as $k ) {
            WC()->cart->remove_cart_item( $k );
        }

        wc_add_notice(
            __( 'Only one Acne medication can be purchased at a time. Your cart was updated.', 'woocommerce' ),
            'notice'
        );

        // Refresh array after removals (keep the first item)
        $acne_med_keys = array_slice( $acne_med_keys, 0, 1 );
    }

    // (B) If there is a Acne medication, ensure the medical review fee is in the cart
    if ( count( $acne_med_keys ) === 1 && empty( $fee_item_key ) ) {

        WC()->cart->add_to_cart( $medical_review_fee_id, 1 );

        wc_add_notice(
            __( 'A required Medical Review fee was automatically added to your cart for the selected Acne medication.', 'woocommerce' ),
            'notice'
        );
    }

    // (C) If the fee product is in the cart without any Acne medication, remove it
    if ( count( $acne_med_keys ) === 0 && ! empty( $fee_item_key ) ) {

        WC()->cart->remove_cart_item( $fee_item_key );

        /*wc_add_notice(
            __( 'The Medical Review fee cannot be purchased by itself. Please add a Acne medication first.', 'woocommerce' ),
            'notice'
        );*/

        // Fee item key is no longer valid after removal
        $fee_item_key = null;
    }

    // (D) If fee product exists, force quantity to 1
    if ( ! empty( $fee_item_key ) ) {
        $fee_item = WC()->cart->get_cart_item( $fee_item_key );

        if ( ! empty( $fee_item['quantity'] ) && (int) $fee_item['quantity'] > 1 ) {
            WC()->cart->set_quantity( $fee_item_key, 1, true );
        }
    }


    if($removed) {
        wc_add_notice( __( 'Only one medication type can be purchased at a time. Your cart was updated.', 'woocommerce' ), 'notice' );
    }


}


/*##################  add script for calculating BMI on the checkout fields ######################*/
add_action( 'wp_footer', 'woocommerce_checkout_scripts' );
function woocommerce_checkout_scripts() {
    if (is_checkout()) {
        $product_name = '';
        $current_med_use = '';
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {  
            $product_name = lcfirst($cart_item['data']->get_title());
            if ($cart_item['data'] instanceof WC_Product_Variation) {
                foreach ($cart_item['data']->get_variation_attributes() as $atr_key => $atr_value) {
                    if ($atr_key=='attribute_pa_current-medication-use'){
                        $current_med_use = $atr_value;
                        break;
                    }               
                }
            }
            break;
        }
        //$current_med_use_input_id = $current_med_use == 'yes' ? '#current_meds_sem_tirz_'.$product_name : '#current_meds_sem_tirz_neither';
        $current_med_use_input_id = $current_med_use == 'yes' ? '#current_meds_sem_tirz_semaglutide,#current_meds_sem_tirz_tirzepatide' : '#current_meds_sem_tirz_neither';

                
    ?>

    <style type="text/css">
        /*#################### ajax loader ###################*/
         #chosen_med_type_field {
            display: none !important;
        }
         .loader {
            position: absolute;
            width: 100px;
            height: 100px;
            left: 115px;     
            top: 8px;
            z-index: 9999;
        }
        .loader .circular {
            position: relative;
            animation: rotate 2s linear infinite;
            height: 100px;
            width: 100px;
        }        
        .loader .path {
            stroke-dasharray: 1,200;
            stroke-dashoffset: 0;
            animation: dash 1.5s ease-in-out infinite;
            stroke-linecap: round;
            stroke: rgb(0, 100, 102);
        }
        .ajaxed {
            position: relative;
            opacity: 0.5;
            pointer-events: none;
        }
        
        /*.ajaxed:before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255,255,255,.8);
            z-index: 999;
        }*/
        @keyframes rotate {
                100% {
                    transform: rotate(360deg);
                }
            }
            @keyframes dash {
                0% {
                    stroke-dasharray: 1,200;
                    stroke-dashoffset: 0;
                }
                50% {
                    stroke-dasharray: 89,200;
                    stroke-dashoffset: -35;
                }
                100% {
                    stroke-dasharray: 89,200;
                    stroke-dashoffset: -124;
                }
            }


    </style>
        <script type="text/javascript">
            
        jQuery( document ).ready(function( $ ) {  
            $('#bmi').attr('readonly', true);
            //$('#current_meds_sem_tirz_field input:not(<?php //echo  $current_med_use_input_id ?>)').attr('disabled', true);   
            //$('#current_meds_sem_tirz_field input:not(<?php //echo  $current_med_use_input_id ?>)').css('display', 'none');           
            <?php if($current_med_use == 'yes') { ?>
                    //$('#current_meds_sem_tirz_field label[for="current_meds_sem_tirz_neither"]').hide();
            <?php } 
                  else { ?>
                   //$('#current_meds_sem_tirz_field label:not(label[for="<?php //echo  $current_med_use_input_id ?>"]):not(label[for="current_meds_sem_tirz_0"])').hide();
                  <?php } ?>
            $('#condition_noneoftheabove').change(function() {
              if(this.checked) $('input[name^="condition_"]').not(this).prop('checked',false).trigger('change');
            });
            $('input[name^="condition_"]').not('#condition_noneoftheabove').change(function() {
                if (this.checked && $('#condition_noneoftheabove').prop('checked')) {
                    $('#condition_noneoftheabove').prop('checked', false).trigger('change');
                }
            });



            $('#feet, #inches, #pounds').on('keyup mouseup', function () {
                // Get values from the input fields
                const feet = parseFloat(jQuery('#feet').val()) || 0;
                const inches = parseFloat(jQuery('#inches').val()) || 0;
                const pounds = parseFloat(jQuery('#pounds').val()) || 0;

                // Convert feet and inches to total inches
                const totalInches = (feet * 12) + inches;

                if (totalInches > 0) {
                    // Calculate BMI
                    const bmi = (pounds / (totalInches * totalInches)) * 703;

                    // Display BMI in the #bmi_field element
                    //jQuery('#bmi_field').html('<h5 style="font-weight: 400;padding-top: 10px;"> Your BMI is: ' + bmi.toFixed(2) + '</h5>');
                    jQuery('#bmi').val(bmi.toFixed(2)).trigger('change');
                } else {
                    // Handle invalid height input
                    jQuery('#bmi').html('<h5 style="font-weight: 400;padding-top: 10px;"> Your BMI is: ' + 'Enter valid height.'+ '</h5>');
                }
            });

            //loader icon html
            var loaderIcon =
                    <!-- Loader -->
                    '<div class="loader ajax-loader">' +
                    '<svg class="circular">' +
                    '<circle class="path" cx="50" cy="50" r="20" fill="none" stroke-width="3" stroke-miterlimit="10"/>' +
                    '</svg>' +                    
                    '</div>';
            
            let protocol_type = 'individual';
            let regime_type = '';
            let current_dose = '';
            let new_dose_prefer = '';
            
            if(protocol_type === 'standard') {
            //STANDARD PROTOCOL
                $('#current_meds_sem_tirz_field input').change(function() { 
                    if(jQuery('#prohibited_medications_field input:checked ').val() == '0') return false;

                    regime_type = 'standard';                     
                    const current_med = $(this).val(); 

                    if ( current_med === 'neither') { 
                        current_dose = 'starter';
                        new_dose_prefer = null;  

                        if ('' != protocol_type && '' != regime_type && '' != current_dose ) {
                           $('#prefered_dose_field').addClass('ajaxed ajaxed-search').append(loaderIcon);
                           fetch_medics_from_google_sheet(protocol_type,regime_type,current_dose,new_dose_prefer)
                        }

                        //console.log('Protocol Type:', protocol_type);
                    }
                  });



                $('#current_prescription_picture_yes_no_field input, #current_dose_semaglutide_field input, #current_dose_tirzepatide_field input, #new_dose_field input ').change(function() {    
                    if(jQuery('#prohibited_medications_field input:checked ').val() == '0') return false;                         
                    regime_type = 'standard';                    
                    new_dose_prefer = $('#new_dose_field input:checked ').val();
                    current_med = $('#current_meds_sem_tirz_field input:checked').val();     
                    let has_prescription_picture = $('#current_prescription_picture_yes_no_field input:checked').val(); 

                    if ( has_prescription_picture === 'Yes' && '0' != current_med && 'undefined' != current_med && '0' != new_dose_prefer && 'undefined' != new_dose_prefer) {                                            
                        current_dose = current_med === 'semaglutide' ?  $('#current_dose_semaglutide_field input:checked').val()  : ( current_med === 'tirzepatide' ? $('#current_dose_tirzepatide_field input:checked').val() : '' ) ;
                    }
                    else if(has_prescription_picture === 'No') {
                        current_dose = 'starter-'+current_med;
                    }
                    

                    if ('' != protocol_type && '' != regime_type && '' != current_dose && 'undefined' != current_dose ) {
                       $('#prefered_dose_field').addClass('ajaxed ajaxed-search').append(loaderIcon);
                       fetch_medics_from_google_sheet(protocol_type,regime_type,current_dose,new_dose_prefer)
                    }

                    //console.log('Protocol Type2:', protocol_type);
                  });


            }
            
            else if(protocol_type === 'individual') {
            
                //INDIVIDUAL PROTOCOL
                $('#use_injections_field input, #commonly_side_effects_field input, #brand_or_alternative_dosing_field input').change(function() {   

                    regime_type = '';
                    current_dose = '';
                    new_dose_prefer = '';

                    if ($('#current_meds_sem_tirz_field input:checked').val() === 'neither') {
						
                       if($('#use_injections_field input:checked').val() == 'Yes') {
                        	// can inject: offer injections and tablets
                        	regime_type = 'standard';
                        	current_dose = 'starter';

                        	// not sensitive to side effects: the patient may choose the brand name or the alternative protocol
                        	const protocol_choice = $('#brand_or_alternative_dosing_field input:checked').val();
                        	if ( $('#commonly_side_effects_field input:checked').val() === 'No' ) {
                        		if ( protocol_choice === 'brand' ) current_dose = 'starter-branded';
                        		if ( protocol_choice === 'alternative' ) current_dose = 'starter-compound';
                        	}
					   }
						else {
							regime_type = 'standard';
                        	current_dose = 'starter-tablet';  
						}                    
                       
                    }

                    if ('' != protocol_type && '' != regime_type && '' != current_dose && 'undefined' != current_dose ) {
                        $('#prefered_dose_field').addClass('ajaxed ajaxed-search').append(loaderIcon);
                        fetch_medics_from_google_sheet(protocol_type,regime_type,current_dose,new_dose_prefer)
                    }

                    //console.log('Protocol Type:', protocol_type);
                });
                
                
                $('#current_prescription_picture_yes_no_field input, #current_dose_semaglutide_field input, #current_dose_tirzepatide_field input, #new_dose_field input,#doing_on_your_med_field input,#increase_or_switch_to_rapid_field input,#mitigate_side_effects_field input,#confirm_decrease_dose_field input, #confirm_restart_dose_field input, #last_take_pres_med_field input, #current_dose_semaglutide_followup_field input, #current_dose_tirzepatide_followup_field input, #current_dose_foundayo_field input, #current_dose_foundayo_followup_field input, #twice_weekly_or_oncee_weekly_followup_field input, #current_meds_sem_tirz_field input, #brand_or_compounded_field input').change(function() {  

                    if(jQuery('#prohibited_medications_field input:checked ').val() == '0') return false;

                      regime_type = '';
                      current_dose = '';      

                      new_dose_prefer = $('#new_dose_field input:checked ').val();
                      current_med = $('#current_meds_sem_tirz_field input:checked').val();

					  if ($('#glp1_titration_regimen_field select').val() === 'standard') {
                          regime_type = 'standard';
                      }
                      
                      if ($('#doing_on_your_med_field input:checked').val() === 'isrespond_nosideef') {
                          regime_type = 'alternative';
						  if ( $('#glp1_titration_regimen').length && $('#glp1_titration_regimen').val() === 'rapid' )  {
                            	regime_type = 'rapid';                                  
                          } 
						  else if ( $('#glp1_titration_regimen').length && $('#glp1_titration_regimen').val() === 'biweekly' )  {
                            	regime_type = 'biweekly';                                  
                          }  
                      } 

                      if ($('#doing_on_your_med_field input:checked').val() === 'norespond_nosideef') {
                          if ($('#increase_or_switch_to_rapid_field input:checked').val() === 'alternative' || $('#twice_weekly_or_oncee_weekly_followup_field input:checked').val() === 'alternative' ) {
                            regime_type = 'alternative';            
                          }
                          if ($('#increase_or_switch_to_rapid_field input:checked').val() === 'rapid' || ( $('#glp1_titration_regimen').length && $('#glp1_titration_regimen').val() === 'rapid' ) ) {
                            regime_type = 'rapid'; 
                            //new_dose_prefer = 'increase';           
                          }
						   if ($('#twice_weekly_or_oncee_weekly_followup_field input:checked').val() === 'biweekly' ) {
                           	 regime_type = 'biweekly';            
                          }
							      
                       }

                       if ($('#doing_on_your_med_field input:checked').val() === 'norespond_withsideef' || $('#doing_on_your_med_field input:checked').val() === 'isrespond_withsideef') {
                          if ($('#mitigate_side_effects_field input:checked').val() === 'biweekly' || ( $('#glp1_titration_regimen').length && $('#glp1_titration_regimen').val() === 'biweekly' )) {
                            regime_type = 'biweekly';            
                          }
                          if ($('#mitigate_side_effects_field input:checked').val() === 'alternative') {
                            regime_type = 'alternative';  
							if ( $('#glp1_titration_regimen').length && $('#glp1_titration_regimen').val() === 'rapid' )  {
                            	regime_type = 'rapid';                                  
                          	}              
                          }      
                       }

                       // Rapid and twice-weekly schedules are for compounded medication only
                       if ($('#brand_or_compounded_field input:checked').val() === 'branded') {
                           regime_type = 'alternative';
                       }

                       // An agreement to a lower dose counts only while the matching "last taken" answer is selected
                       const last_taken = $('#last_take_pres_med_field input:checked').val();
                       const lower_dose_agreed = last_taken === 'past_month' && $('#confirm_decrease_dose_field input:checked').val() === 'confirmed';
                       const restart_agreed = ['over_month', 'over_2_months'].includes(last_taken) && $('#confirm_restart_dose_field input:checked').val() === 'confirmed';

                       if (lower_dose_agreed) {
                           // regime_type = 'alternative'; 
                            new_dose_prefer = 'decrease';
                        } 
                    
                        if ( lower_dose_agreed || restart_agreed ) {
                            $('#new_dose_same').attr('disabled', true);
                            $('#new_dose_increase').attr('disabled', true); 
                            $('#new_dose_decrease').prop('checked',true);  
                        }
						 else{
                            $('#new_dose_same').attr('disabled', false);
                            $('#new_dose_increase').attr('disabled', false);
                            $('#new_dose_decrease').attr('disabled', false);
                        } 


						if($('#currentMedName').length && '' != $('#currentMedName').val()) {
						  	current_med = $('#currentMedName').val();
					  	}
						else if( !$('#currentMedName').length && $('#glp1_current_medication').length ) {
							current_med = $('#glp1_current_medication').val();
						}
						


						if ( ['past_week', 'past_two_weeks', 'past_month'].includes(last_taken) && $('#currentProtocol').length && '' != $('#currentProtocol').val() && $('#currentMedName').length && '' != $('#currentMedName').val() ) {
                            let protocol = $('#currentProtocol').val();
							let currentMedName = $('#currentMedName').val();
                            $('#glp1_titration_regimen').val(protocol).trigger('change');
							//$('#glp1_titration_regimen').attr('disabled', true); 
							$('#glp1_current_medication').val(currentMedName).trigger('change');
							//$('#glp1_current_medication').attr('disabled', true);
							//$('#current_meds_sem_tirz_'+currentMedName).prop('checked',true);		

							$('#glp1_titration_regimen, #glp1_current_medication').on('mousedown keydown', function(e) {
								e.preventDefault();
							});		
				
                        }
                       /* else if( $('#increase_or_switch_to_rapid_field input:checked').val() === 'rapid') {
                            $('#new_dose_same').attr('disabled', true);
                            $('#new_dose_increase').prop('checked',true) 
                            $('#new_dose_decrease').attr('disabled', true); 
                            
                        }*/
                       
                                         


                      let has_prescription_picture = $('#current_prescription_picture_yes_no_field input:checked').val(); 

                      // The dose answer also says how it is taken, e.g. "Semaglutide 1.5mg tablet".
                      if ( $('#currentProtocol').length ) {
                          current_dose = read_dose_answer(current_med, '_followup', new_dose_prefer);
                      }
                      else if ( has_prescription_picture === 'Yes' ) {
                          current_dose = read_dose_answer(current_med, '', new_dose_prefer);
                      }
					
                      if(has_prescription_picture === 'No') {
                          regime_type = 'alternative';
                          current_dose = 'starter-'+current_med;
                      }    

					  if(restart_agreed) {
                          regime_type = 'alternative';
                          current_dose = 'starter-'+current_med;
                      }  
					  
					  if('' == current_dose) {
                          current_dose = 'starter';
                      }
					  
                      if('' == regime_type) {
                          regime_type = 'alternative';
                      }
					
                        /*console.log(protocol_type);
                        console.log(regime_type);
                        console.log(current_dose);
                        console.log(new_dose_prefer);*/


                      if ('' != protocol_type && '' != regime_type && '' != current_dose && 'undefined' != current_dose ) {
                           $('#prefered_dose_field').addClass('ajaxed ajaxed-search').append(loaderIcon);
                           fetch_medics_from_google_sheet(protocol_type,regime_type,current_dose,new_dose_prefer)
                      }

                      //console.log('Protocol Type:', protocol_type);
                });
                
            }


            // Dose picked by the patient. Empty until both the dose and same/increase/decrease are answered.
            function read_dose_answer(current_med, suffix, new_dose_prefer) {
                if ( !['semaglutide', 'tirzepatide', 'foundayo'].includes(current_med) ) return '';

                const answer = $('#current_dose_' + current_med + suffix + '_field input:checked').val();
                if ( !answer || '0' === answer || !new_dose_prefer || '0' === new_dose_prefer ) return '';

                return answer;
            }

            // Interacting medications: these patients must not be offered Foundayo.
            function must_avoid_foundayo() {
                const answers = [].concat($('#foundayo_questions').val() || []);
                return ['Certain antibiotics', 'Seizure medications', 'Simvastatin'].some(a => answers.includes(a));
            }

            // Brand name or compounded: decides which consents are shown (hidden field in the checkout questions).
            function set_chosen_med_type(type) {
                const field = $('#chosen_med_type');
                if ( !field.length || field.val() === type ) return;
                field.val(type).trigger('change');
                // the consents that were just hidden are cleared without an event, so report their new state
                $('#consent_confirm_individualized_medication_field input:checked, #consent_confirm_glp1_gip_field input:checked').trigger('change');
            }

            $('#prefered_dose').on('change', function() {
                const chosen = this.options[this.selectedIndex];
                set_chosen_med_type(chosen && 'compound' === chosen.dataset.medType ? 'compounded' : 'branded');
            });
            // After the checkout-fields plugin has started: it empties every select on load, and it only
            // re-checks which consents to show when it gets a change event.
            setTimeout(function() { set_chosen_med_type('branded'); }, 0);

            let medics_request = null;
            let last_medics_args = null;

            $('#foundayo_questions').on('change', function() {
                if ( !last_medics_args ) return;
                $('#prefered_dose_field').addClass('ajaxed ajaxed-search').append(loaderIcon);
                fetch_medics_from_google_sheet(...last_medics_args);
            });

            //default ajax call function
            function fetch_medics_from_google_sheet(protocol_type,regime_type,current_dose,new_dose_prefer){

                // Only the latest answers count: drop a request that is still running.
                last_medics_args = [protocol_type,regime_type,current_dose,new_dose_prefer];
                if ( medics_request ) medics_request.abort();

                medics_request = $.ajax({
                      url: '/wp-json/medics/v1/get-medics',
                      method: 'GET',
                      data: {
                        protocol_type: protocol_type,
                        regime_type: regime_type,
                        current_dose: current_dose,
                        new_dose_prefer: new_dose_prefer,
                        avoid_foundayo: must_avoid_foundayo() ? 1 : 0
                      },
                      success: function(response) {
                        //console.log('Google Sheet Response:', response);

                        $('#prefered_dose_field').removeClass('ajaxed').find('.ajax-loader').remove(); 

                        // Clear old options
                        $('#prefered_dose').empty();

                        $('#prefered_dose').append(new Option(response.length ? 'Choose an option' : 'No matching dose available - please contact us', ''));
                        set_chosen_med_type('branded'); // nothing is chosen any more
                        $('#prefered_dose_field .product-img').html('');
                        //console.log("RAW response:", response);
                        //console.log("type:", typeof response);

                        // Loop through returned items
                        response.forEach(function(item) {
                          const medName = item.parsed['medicine_name'] || 'N/A';
                          const dose = item.parsed['dose'] || '';
                          const medId = item.original_row['Medicine Id'] || '';
                          const medDesc = item.original_row['Medication'] || '';
                          const strength = item.original_row['Strength'] || 'N/A';
                          const refills = item.original_row['Refills'] || '';
                          const pharmacyId = item.original_row['Pharmacy ID'] || '';
                          const sig = item.original_row['Sig'] || '';
                          const quantity = item.original_row['Quantity'] || '';
                          const category = item.original_row['Category'] || '';
                          const visitType = item.original_row['Visit Type'] || '';
                          const price = item.original_row['Price'] || '';
						  const dispense = item.original_row['Dispense'] || '';
                          const durationMonths = item.parsed['duration_months'] || '';
                          const monthText = item.parsed['duration_months'] == '1' ? ' Month' : ' Months';
                          const regime_type = item.parsed['regime_type'] || '';

						  const app_type = dispense == 'milliliter' || dispense == 'each' || dispense == 'pen needle' ? 'injection' : dispense;
                          const medFullName = medName+ ' '+dose+ ' '+ regime_type + ' '+ app_type + ' - '+ durationMonths + monthText;

                          const optionValue = JSON.stringify({'medFullName': medFullName, 'medId': medId, 'strength': strength, 'quantity': quantity, 'sig': sig, 'category': category, 'visitType': visitType, 'refills': refills, 'medDesc' : medDesc, 'pharmacyId' : pharmacyId,'price' : price });

                          //$('#prefered_dose').append(new Option(medFullName + ' - $'+price, optionValue));
                            
                          let option = new Option(medFullName + ' - $' + price, optionValue);
                          option.title = medFullName + ' - $' + price; 
                          option.dataset.medType = item.original_row['Type'] || '';
                          option.dataset.image = item.image || '';
                          $('#prefered_dose').append(option);   
                            
                          $('#prefered_dose_field .desc').html('');
                          $('#prefered_dose_field .sig').html('');
                                                       
                        });
                      },
                      error: function(xhr, status, error) {
                        if ('abort' === status) return; // replaced by a newer request
                        console.error('AJAX Error:', status, error);
                        $('#prefered_dose_field').removeClass('ajaxed').find('.ajax-loader').remove(); 
                        // Clear old options
                        $('#prefered_dose').empty();
                        $('#prefered_dose').append(new Option('Choose an option', ''));
                      }
                });

            }
            

            $('#prefered_dose').change(function() {                
                med = $(this).val() ? JSON.parse($(this).val()) : '';
                if(med) {
                    $('input[name="prefered_dose_custom_text"]').attr('value', ""+med.medFullName+"");
                    $('input[name="prefered_dose_custom_price"]').attr('value', ""+med.price+"");
                    $('input[name="fme_ccfw_price_prefered_dose"]').attr('value', ""+med.price+"");
                    $('#prefered_dose_field .desc').html(med.medDesc);  
                    $('#prefered_dose_field .sig').html(med.sig); 
                    
                    // featured image of the product
                    const image = this.options[this.selectedIndex].dataset.image;
                    $('#prefered_dose_field .product-img').html(image ? $('<img>', {src: image, alt: '', css: {width: '70px'}}) : '');
                    jQuery('body').trigger('update_checkout');
                }
            });
            

        });
            
        //window.onload = function(){jQuery('input[name^="condition_"]').prop('checked',false).trigger('change');}
        window.onload = function(){
            setTimeout(function() {
                jQuery('input[name^="condition_"]').prop('checked',false).trigger('change');
                jQuery('.select2-search__field').attr('placeholder','Choose Options').width('200px');
                //jQuery('#<?php echo  $current_med_use_input_id ?>').click().trigger('change');
            }, 2000 );
            
            // Select the element to observe
            const targetElement = document.getElementById('not_eligible_field');

            // Create a MutationObserver instance
            const observer = new MutationObserver((mutationsList) => {
                mutationsList.forEach((mutation) => {
                    if (mutation.type === 'attributes' && mutation.attributeName === 'style') {
                        // Check if the element is now visible
                        if (targetElement.style.display === 'none') {
                            //console.log('The element is now hidden');
                             document.getElementById('order_review_heading').style.display="block";
                             document.getElementById('order_review').style.display="block";
                             document.getElementById('place_order').style.display="block";
                            
                            /*if (document.querySelector('#bmi').value.trim() !== "0") {
                                document.querySelectorAll('#consent_confirm_bmi_field, #consent_bmi_content_field, #consent_bmi_heading_field')
    .forEach(el => el.style.display = "block");
                            }*/
                            
                        }
                        else {
                          // console.log('The element is now visible');
                           document.getElementById('order_review_heading').style.display="none";
                           document.getElementById('order_review').style.display="none";
                           document.getElementById('place_order').style.display="none";
                           /*document.querySelectorAll('#consent_confirm_bmi_field, #consent_bmi_content_field, #consent_bmi_heading_field')
    .forEach(el => el.style.display = "none");*/
                        }
                    }
                });
            });

            // Configure the observer to watch for style attribute changes
            if(targetElement)
            observer.observe(targetElement, { attributes: true });

            // Optionally, stop observing when no longer needed
            // observer.disconnect();

            
        }
        </script>
    <?php
    }
}


/*##################  Exclude states Alaska AK, Louisiana LA, Mississippi MS, New Hampshire NH, New Mexico NM ######################*/
add_filter( 'woocommerce_states', 'remove_specific_states' );
function remove_specific_states( $states ) {
    $states_to_remove = ['AK', 'LA', 'MS', 'NH', 'NM']; // States to remove

    foreach ( $states_to_remove as $state ) {
        unset( $states['US'][$state] );
    }

    return $states;
}

add_filter('woocommerce_get_item_data', function ($item_data, $cart_item) {
    //print_r($item_data);
    foreach ($item_data as $key => $data) {
        if (isset($data['key']) && $data['key'] === 'Are you currently taking any GLP-1 weight loss medication or have you taken it in the past two months?') { // 'pa_' prefix is used for product attributes
            unset($item_data[$key]);        
        }
        //print_r($data);
    }
    return $item_data;
}, 10, 2);


add_filter('woocommerce_order_item_get_formatted_meta_data', function ($formatted_meta, $item) {
    foreach ($formatted_meta as $key => $meta) {
        if ($meta->key === 'pa_current-medication-use') {
            unset($formatted_meta[$key]);
        }
        //print_r($meta->key.', ');
    }
    return $formatted_meta;
}, 10, 2);




function remove_product_from_cart_programmatically($product_id){
  
    foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
        if ($cart_item['product_id'] == $product_id) {            
            WC()->cart->remove_cart_item($cart_item_key);            
        }
    }  
}

/*##################  prevent a custom conditional checkout plugin to be updated ######################*/
add_filter('site_transient_update_plugins', function ($transient) {
    if (isset($transient->response['conditional-checkout-fields-for-woocommerce-custom/conditional-checkout-fields-for-woocommerce.php'])) {
        unset($transient->response['conditional-checkout-fields-for-woocommerce-custom/conditional-checkout-fields-for-woocommerce.php']);
    }
    return $transient;
});




/*##################  add visit status and order details link in customer email ######################*/
add_action( 'woocommerce_email_customer_details', 'add_beluga_api_response_messages', 10, 4 );
function add_beluga_api_response_messages( $order, $sent_to_admin, $plain_text, $email ) {
    if ( ! $order instanceof WC_Order || ! is_object( $email ) ) {
        return;
    }
    // Reload a real order so the latest Beluga meta is used. The email preview and the
    // "Send a test email" button use a sample order with ID 0, which cannot be reloaded.
    if ( $order->get_id() ) {
        $fresh_order = wc_get_order( $order->get_id() );
        if ( $fresh_order ) {
            $order = $fresh_order;
        }
    }

    if ( ($email->id == 'customer_on_hold_order' || $email->id == 'customer_processing_order') && !empty($order->get_meta('api_response_visit_info') ) ) { 
        $pre_text_order_page = !empty($order->get_meta('api_visitId') ) ? 'Send a message to the doctor via the' : 'Visit your';       
        printf( __( '<p style="font-size:15px;">(Healthcare Provider): %s. %s</p><p style="font-size:15px;">%s <a href="%s">order details page.</a></p>', 'sosothin' ), 
            $order->get_meta('api_response_visit_info'),
            $order->get_meta('api_response_images_info'),
            $pre_text_order_page,
            $order->get_view_order_url() ) ;  
    } 
    
    if ( ($email->id == 'customer_note' || $email->id == 'customer_refunded_order') && !empty($order->get_meta('api_response_visit_info') ) ) {               
        printf( __( '<p style="font-size:15px;">View <a href="%s">order details page.</a></p>', 'sosothin' ),           
            $order->get_view_order_url() ) ;  
    } 

    if ( $email->id == 'new_order' && !empty($order->get_meta('api_response_visit_info') ) ) {        
        printf( __( '<p>(Healthcare Provider): %s. %s</p>', 'sosothin' ), 
            $order->get_meta('api_response_visit_info'),
            $order->get_meta('api_response_images_info') ) ;  
    }     

}

/*##################  show visit and images status on thank you page ######################*/
add_filter('woocommerce_thankyou_order_received_text', function ($text, $order) {
    if ($order && !empty($order->get_meta('api_response_visit_info')) ) { 
         $pre_text_order_page = !empty($order->get_meta('api_visitId') ) ? 'Send a message to the doctor via the' : 'Visit your';       
        return $text . sprintf(
            __(
                ' <br><span style="text-align:left;margin-top: 20px;margin-bottom:20px;display: inline-block;">(Healthcare Provider): %s. %s</span><br><span>%s <a href="%s" style="text-decoration:underline;color:red;">Order Details Page</a></span>',
                'sosothin'
            ),            
            esc_html($order->get_meta('api_response_visit_info')),
            esc_html($order->get_meta('api_response_images_info')),
            $pre_text_order_page,
            esc_url($order->get_view_order_url())
        );
    }
    return $text;
}, 10, 2);


/*##################  redirect from cart to checkout ######################*/
add_filter('add_to_cart_redirect', 'cw_redirect_add_to_cart');
    function cw_redirect_add_to_cart() {
       global $woocommerce;
       $cw_redirect_url_checkout = $woocommerce->cart->get_checkout_url();
       return $cw_redirect_url_checkout;
}

/*##################  change add to cart text on button ######################*/
add_filter( 'woocommerce_product_single_add_to_cart_text', 'cw_btntext_cart' );
add_filter( 'woocommerce_product_add_to_cart_text', 'cw_btntext_cart' );
function cw_btntext_cart() {
    return __( 'Buy Now', 'woocommerce' );
}

/*##################  hide add to cart message ######################*/
add_filter( 'wc_add_to_cart_message_html', 'custom_hide_add_to_cart_message_for_product', 10, 2 );
function custom_hide_add_to_cart_message_for_product( $message, $products ) {
    // Define the product ID(s) for which the message should be hidden
    $hidden_product_ids = array(1985); 
    foreach ( $products as $product_id => $quantity ) {
        if ( in_array( $product_id, $hidden_product_ids ) ) {
            return ''; // Hide the message
        }
    }
    return $message; 
}



/*##################  increase timeout for HTTP requests  ######################*/
add_filter( 'http_request_timeout', function( $timeout ) {
    return 15; // seconds
});


/*##################  GLP1_checkout_notice  ######################*/
add_action('woocommerce_checkout_before_customer_details', 'show_glp1_checkout_notice');

function show_glp1_checkout_notice() {
    if (is_checkout() && !is_wc_endpoint_url('order-received')) {
        $glp1_incart = false;
        $hairloss_incart = false;
        $antiaging_incart = false;
        $acne_incart = false;
        $label = '';
        $treatment_med_id = '';
        $user_id = get_current_user_id();

        
        foreach( WC()->cart->get_cart() as $cart_item_key => $item ) {            

            if( isset($item['product_id']) && has_term( 'glp-1', 'product_cat', $item['product_id'] ) ) {
                $glp1_incart = true;  
                $label = 'GLP-1';
                $treatment_med_id = get_user_meta( $user_id, 'glp-1-treatment', true );                                
                break;
            } 
            else if( isset($item['product_id']) && has_term( 'hairloss', 'product_cat', $item['product_id'] ) ) {
                $hairloss_incart = true; 
                $label = 'Hair Loss';
                $treatment_med_id = get_user_meta( $user_id, 'hairloss-treatment', true );                
                break;
            } 
            else if( isset($item['product_id']) && has_term( 'antiaging', 'product_cat', $item['product_id'] ) ) {
                $antiaging_incart = true; 
                $label = 'Anti-Aging';
                $treatment_med_id = get_user_meta( $user_id, 'antiaging-treatment', true );                
                break;
            }
            else if( isset($item['product_id']) && has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
                $acne_incart = true; 
                $label = 'Acne';
                $treatment_med_id = get_user_meta( $user_id, 'acne-treatment', true );                
                break;
            }

        }


        //if a glp1, hairloss, anti-aging and acne product are not in the cart, then do not continue executing the following code
        if( !$glp1_incart && !$hairloss_incart && !$antiaging_incart && !$acne_incart) return;

        ?>
        <div class="woocommerce-info" style="border:1px solid #007cba; padding:16px; margin-bottom:24px;display:block;">
            <h3>Important Information Before You Checkout</h3>
            <p>Please complete your billing details and eligibility questionnaire to proceed with your <strong><?php echo $label ?></strong> prescription request. Your responses will be securely submitted to our <strong>licensed healthcare providers for medical review.</strong></p>
            <p>A doctor will evaluate your answers to determine whether <strong><?php echo $label ?> treatment</strong> is appropriate for you. If eligible, a prescription will be issued and a personalized treatment plan will be recommended.</p>
            <p>If a doctor determines you are not eligible, the <strong>medication cost will be fully refunded</strong>.</p>
            <p>The <strong>“Medical Review for <?php echo $label ?> Prescription”</strong> is a separate fee charged by the healthcare provider and is <strong>non-refundable</strong>, regardless of the outcome.</p> 
            <?php if( $label == 'GLP-1' ) { ?>           
            <p><strong>💊 The product price includes medication, syringes, and shipping.</strong></p>
            <?php } ?>
        </div>

        <?php

        if(empty($treatment_med_id) || !$glp1_incart) return;
        
        $regime_type = get_user_meta( $user_id, 'treatment_glp-1_regime_type',true);
        $med_name = get_user_meta( $user_id, 'treatment_glp-1_med_name',true);
        
        //$results = wp_remote_retrieve_body( wp_remote_get('https://sosothin.staging.tempurl.host/wp-json/medics/v1/get-medic-by-id?med_id='.$treatment_med_id,['timeout' => 20]) );
        //$results = json_decode( $results,true ); 

        if( empty($regime_type) || empty($med_name) ) {
        
            if(!wc_get_product_id_by_sku($treatment_med_id)) {
                $results = get_google_sheet_row_by_med_id($treatment_med_id);        
                if(empty($results)) return;
                $results = reset($results);        
                $regime_type = isset($results['parsed']['regime_type']) ? $results['parsed']['regime_type'] : '';
                $med_name = isset($results['parsed']['medicine_name']) ? $results['parsed']['medicine_name'] : '';
                
            }
            else {
                $product_id_by_sku = !empty(wc_get_product_id_by_sku($treatment_med_id)) ? wc_get_product_id_by_sku($treatment_med_id) : $product_id;    
                $favname = sst_get_glp1_med_value($treatment_med_id, 'medicine_favname'); // empty on the product = from the Google Sheet
                $med_name = !empty($favname) ? $favname : get_the_title($product_id_by_sku);

                $regime_type = sst_get_regime_type($treatment_med_id);

            }

        }    

        $current_med = str_contains($med_name, "Tirzepatide") || str_contains($med_name, "Mounjaro") || str_contains($med_name, "Zepbound") ? 'tirzepatide' : ( str_contains($med_name, "Semaglutide") || str_contains($med_name, "Ozempic") || str_contains($med_name, "Wegovy") ? 'semaglutide' : ( str_contains($med_name, "Foundayo") ? 'foundayo' : '' ) );    
        

        //echo 'You are currently under '.$regime_type.' titration protocol.';
        echo '<input type="hidden" id="currentProtocol" name="currentProtocol" value="'.$regime_type.'">';
        echo '<input type="hidden" id="currentMedName" name="currentMedName" value="'.$current_med.'">';


        
    }
}


/*##################  Add and Populate the "Visit Status & Outcome" column with a visit status and outcome for the glp-1 products ######################*/
add_filter( 'woocommerce_shop_order_list_table_columns', function ( $columns ) {
   
    $new_columns = [];

    foreach ( $columns as $key => $column ) {
        $new_columns[ $key ] = $column;
        if ( $key === 'order_total' ) {
            $new_columns['visit_status_outcome'] = __( 'Visit Status & Outcome', 'sosothin' );
        }
    }

    return $new_columns;
}, 20 );

// Populate the ""Visit Status & Outcome" column with data
add_action( 'woocommerce_shop_order_list_table_custom_column', function ( $column, $order ) {
    //error_log( "Column: $column" ); // Log the column for debugging
    if ( $column === 'visit_status_outcome' ) {
        // Ensure $order is a valid WC_Order object
        if ( ! $order instanceof WC_Order ) {
            error_log( 'Invalid order object' );
            return;
        }

        // Get the order ID
        $order_id = $order->get_id();

        $has_glp1_product = false;

        // Check if order contains a product from category "glp-1"
        foreach ( $order->get_items() as $item ) {
            $product_id = $item->get_product_id();
            if ( has_term( 'glp-1', 'product_cat', $product_id ) || has_term( 'antiaging', 'product_cat', $item['product_id'] ) || has_term( 'hairloss', 'product_cat', $item['product_id'] ) || has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
                $has_glp1_product = true;
                break;
            }
        }

        if ( $has_glp1_product ) {
            // Get the order meta field 'visitOutcome' and check status
            $visit_status = !empty( $order->get_meta('api_visitId') ) ? 'Created' : 'Not Created'; 
            $visit_outcome = !empty( $order->get_meta( 'visitOutcome', true ) ) ? $order->get_meta( 'visitOutcome', true ) : '<span style="color:#999;">pending</span>';

            
            echo $visit_status.' & '. $visit_outcome  ;
        } else {
            // Leave empty if there are no products from "glp-1" category
            echo '';
        }
    }
}, 10, 2 );





/*######## Move WooCommerce notices to the bottom of checkout form.  Disable auto-scroll to top, only if cart contains product from category 'glp-1' ######### */
add_action( 'template_redirect', function() {

    // Run only on checkout page (not on order received page)
    if ( ! is_checkout() || is_order_received_page() ) {
        return;
    }

    // Check if cart has product from category 'glp-1'
    $has_glp1 = false;
    if ( WC()->cart ) {
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if ( has_term( 'glp-1', 'product_cat', $cart_item['product_id'] ) || has_term( 'antiaging', 'product_cat', $cart_item['product_id'] ) || has_term( 'hairloss', 'product_cat', $cart_item['product_id'] ) || has_term( 'acne', 'product_cat', $cart_item['product_id'] ) ) {
                $has_glp1 = true;
                break;
            }
        }
    }

    if ( $has_glp1 ) {
        // Remove default notices placement (top)
        remove_action( 'woocommerce_before_checkout_form', 'woocommerce_output_all_notices', 10 );
        remove_action( 'woocommerce_before_checkout_form_cart_notices', 'woocommerce_output_all_notices', 10 );

        // Add notices at bottom of customer details
        add_action( 'woocommerce_checkout_after_customer_details', 'woocommerce_output_all_notices', 5 );

        // Force our JS to run last
        add_action( 'wp_print_footer_scripts', function() {
            ?>
            <script type="text/javascript">
            jQuery(function($) {

                // Force override even if Woo redefines later
                var disableWooScroll = function() {
                    $.scroll_to_notices = function($target) {
                        return false;
                    };
                };
                disableWooScroll();

                // Re-disable after any ajax (Woo sometimes rebinds it)
                $(document).ajaxComplete(disableWooScroll);

                // Move notice container whenever checkout error happens
                $(document.body).on('checkout_error', function() {
                    var $noticeGroup = $('.woocommerce-NoticeGroup');
                    if ($noticeGroup.length) {
                        $noticeGroup.appendTo('#customer_details');

                        // remove this a part of code if you want disable a scroll
                        $('html, body').animate({
                            scrollTop: $noticeGroup.offset().top - 150
                        }, 400);
                    }
                });
            });
            </script>
            <?php
        }, 99); // run after Woo's checkout.js
    }

});



/*###################  Replace the checkout login form with My Account login form  #########################*/
add_action( 'woocommerce_before_checkout_form', function() {
    if ( is_user_logged_in() ) {
        return;
    }

    // Remove Woo default login form/link
    remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
    
    echo __( 'You must be logged in to checkout.', 'woocommerce' );     

    echo '<div class="custom-checkout-login">';
    
    // Output WooCommerce "My Account" login form
    wc_get_template( 'myaccount/form-login.php' );
    
    echo '</div>';
}, 5 );



/*##############  Add log in/register link for guests, my account link with submenu links order and log out link  ################*/
add_filter( 'wp_nav_menu_items', 'add_myaccount_loginout_menu_link', 10, 2 );

function add_myaccount_loginout_menu_link( $items, $args ) {  
  if ( isset($args->menu) && (int) $args->menu === 16 ) {
      if (is_user_logged_in()) {

        $aff_area_item = ''; // only affiliates get this link
        if (  function_exists( 'affwp_is_affiliate' ) &&  affwp_is_affiliate() ) {
            $aff_area_page_url_settings = function_exists( 'affwp_get_affiliate_area_page_url' )  ? affwp_get_affiliate_area_page_url()  : '';
            $aff_area_link = ! empty( $aff_area_page_url_settings ) ? $aff_area_page_url_settings : home_url( '/affiliate-area/' );
          	$aff_area_item = ! empty( $aff_area_link ) ? '<li class="menu-item menu-item-type-post_type menu-item-object-page bricks-menu-item"><a href="'.$aff_area_link.'">My Affiliate Area</a></li>' : '';
      }
        
         $items .= '<li id="menu-item-my-account" class="menu-item menu-item-type-custom menu-item-object-custom menu-item-has-children bricks-menu-item"><div class="brx-submenu-toggle icon-right"><a href="/my-account/" class="fusion-bottombar-highlight"><span class="menu-text">My Account</span></a><button aria-expanded="false" aria-label="My Account Sub menu"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 12 12" fill="none" class="menu-item-icon"><path d="M1.50002 4L6.00002 8L10.5 4" stroke-width="1.5" stroke="currentcolor"></path></svg></button></div>
         <ul class="sub-menu caret brx-submenu-positioned">
          <li class="menu-item menu-item-type-post_type menu-item-object-page bricks-menu-item"><a href="/my-account/orders/">Orders</a></li>
          <li class="menu-item menu-item-type-post_type menu-item-object-page bricks-menu-item"><a href="/my-account/edit-account/">Account Details</a></li>
          '.$aff_area_item.'
          <li class="menu-item menu-item-type-post_type menu-item-object-page bricks-menu-item"><a href="'. wp_logout_url('/my-account/') .'">'. __("Log Out") .'</a></li>  
          </ul>
          </li>';         
      } else {
          $items .= '<li class="menu-item menu-item-type-custom menu-item-object-custom bricks-menu-item"><a href="/my-account/"><span class="menu-text">Log In/Register</span></a></li>';         
      }
   }
   return $items;
}


/*##################  additional scripts in the footer ######################*/
add_action( 'wp_footer', 'additional_scripts' );
function additional_scripts() {   ?>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
        function updateMenuAttributes() {           
            const el = document.querySelector(".mobile-menu #menu-item-my-account");
            if (!el) return;

            if (window.innerWidth < 992) {              
              el.setAttribute("data-static", "true");
              el.setAttribute("data-toggle", "click");
            } else {
              el.removeAttribute("data-static");
              el.removeAttribute("data-toggle");
            }
        }

          updateMenuAttributes(); // run on load
          window.addEventListener("resize", updateMenuAttributes); // run on resize
        });
    </script>

<?php       
    
    
    
    
}

// Change a customer note heading
add_filter( 'woocommerce_email_heading_customer_note', function( $heading, $email ) {
    return 'Your order has a new update'; 
}, 10, 2 );

// Change a customer note subject
add_filter( 'woocommerce_email_subject_customer_note', function( $subject, $order, $email ) {
    return 'Your order '.$order->get_id().' has a new update'; 
}, 10, 3 );

//remove must be logged in message on checkout
add_filter( 'woocommerce_checkout_must_be_logged_in_message', function($message){ return ''; });

/**
 * Send custom WooCommerce-styled email
 *
 * @param string $recipient Recipient email address
 * @param string $subject   Email subject
 * @param string $message   Email body (HTML allowed)
 */
function send_custom_email( $recipient, $subject, $message ) {
    if ( empty( $recipient ) || empty( $subject ) || empty( $message ) ) {
        return false;
    }

    // Get WooCommerce mailer
    $mailer = WC()->mailer();

    // Wrap content with WooCommerce template
    $wrapped_message = $mailer->wrap_message( $subject, $message );

    // Send email
    return $mailer->send( $recipient, $subject, $wrapped_message );
}





/**
 * Add "Beluga" item to the WP admin menu.
 */
add_action( 'admin_menu', 'beluga_add_admin_menu' );

function beluga_add_admin_menu() {
    add_menu_page(
        'Beluga Settings',          // Page title
        'Beluga',                   // Menu title
        'manage_options',           // Capability
        'beluga-settings',          // Menu slug
        'beluga_settings_page',     // Callback function
        'dashicons-admin-generic',  // Icon
        81                          // Position
    );
}

/**
 * Token field on the Beluga settings page. The saved token is never printed, only its last 4 characters.
 */
function sst_beluga_token_field( $option, $description ) {
    $token = get_option( $option, '' );
    ?>
    <input name="<?php echo esc_attr( $option ); ?>" type="password" id="<?php echo esc_attr( $option ); ?>"
           value="" class="regular-text" autocomplete="new-password" data-1p-ignore data-lpignore="true"
           placeholder="<?php echo $token ? 'Leave empty to keep the saved token' : ''; ?>" />
    <p class="description"><?php echo esc_html( $description ); ?></p>
    <?php if ( $token ) : ?>
        <p><strong>Saved</strong>, ends in <code><?php echo esc_html( substr( $token, -4 ) ); ?></code>
        &nbsp; <label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>_delete" value="1" /> Delete the saved token</label></p>
    <?php else : ?>
        <p><strong>Not saved</strong></p>
    <?php endif;
}

/**
 * Render the Beluga settings page.
 */

function beluga_settings_page() {

    // SAVE SETTINGS
    if ( isset( $_POST['beluga_settings_submit'] ) ) {
        // Check nonce for security.
        check_admin_referer( 'beluga_settings_save', 'beluga_settings_nonce' );

        // Sanitize and save values.       
        // An empty token field keeps the saved token, because the page does not show it.
        foreach ( array( 'beluga_live_token', 'beluga_stage_token' ) as $token_option ) {
            $new_token = isset( $_POST[ $token_option ] ) ? sanitize_text_field( $_POST[ $token_option ] ) : '';
            if ( '' !== $new_token || ! empty( $_POST[ $token_option . '_delete' ] ) ) {
                update_option( $token_option, $new_token );
            }
        }

        $beluga_mode           = isset( $_POST['beluga_mode'] ) ? sanitize_text_field( $_POST['beluga_mode'] ) : 'test';
        if ( ! in_array( $beluga_mode, array( 'test', 'live' ), true ) ) {
            $beluga_mode = 'test';
        }
        $external_source_sheet = isset( $_POST['external_source_sheet'] ) ? sanitize_text_field( $_POST['external_source_sheet'] ) : '';
       
        update_option( 'beluga_mode',          $beluga_mode );
        update_option( 'external_source_sheet', $external_source_sheet );

        echo '<div class="updated notice is-dismissible"><p>Beluga settings saved.</p></div>';

        // An empty field keeps the saved Google key, because the page does not show it.
        $google_key_json = isset( $_POST['google_service_account_json'] ) ? trim( wp_unslash( $_POST['google_service_account_json'] ) ) : '';
        if ( '' !== $google_key_json ) {
            $google_key_saved = sst_save_google_service_account( $google_key_json );
            if ( is_wp_error( $google_key_saved ) ) {
                echo '<div class="notice notice-error"><p><strong>The Google key was not saved:</strong> ' . esc_html( $google_key_saved->get_error_message() ) . ' The previous key, if any, is still in use.</p></div>';
            } else {
                echo '<div class="updated notice is-dismissible"><p>Google key saved. Click <strong>Sync Product Data Now</strong> to check that it works.</p></div>';
            }
        }
    }

    // SYNC PRODUCT DATA NOW (force refresh from the Google Sheet)
    if ( isset( $_POST['clear_prod_cache_submit'] ) ) {
        check_admin_referer( 'clear_prod_cache_action', 'clear_prod_cache_nonce' );

        $synced_rows = sst_get_med_catalog( true );
        sst_run_catalog_audits( $synced_rows );
        $sync_state  = get_option( 'sst_med_catalog_last_sync', array() );

        if ( ! empty( $sync_state['status'] ) && 'ok' === $sync_state['status'] ) {
            $sync_msg = 'Product data synced from the Google Sheet: <strong>' . count( $synced_rows ) . '</strong> products loaded.';
            if ( ! empty( $sync_state['skipped'] ) ) {
                $sync_msg .= ' <strong>' . count( $sync_state['skipped'] ) . ' row(s) skipped.</strong>';
            }
            if ( ! empty( $sync_state['warnings'] ) ) {
                $sync_msg .= ' ' . count( $sync_state['warnings'] ) . ' row(s) with incomplete data. Details below.';
            }
            echo '<div class="updated notice is-dismissible"><p>' . $sync_msg . '</p></div>';
        } else {
            $sync_err     = ! empty( $sync_state['error'] ) ? $sync_state['error'] : 'Unknown error';
            $fallback_msg = ! empty( $synced_rows ) ? ' The site is serving the last good snapshot (' . count( $synced_rows ) . ' products).' : ' No snapshot is available - the dose dropdown will be EMPTY until this is fixed!';
            echo '<div class="notice notice-error is-dismissible"><p><strong>Sync failed:</strong> ' . esc_html( $sync_err . $fallback_msg ) . '</p></div>';
        }
    }

    // Get saved values.   
    $beluga_mode           = get_option( 'beluga_mode', 'test' );
    $external_source_sheet =  get_option( 'external_source_sheet', '' ); 
    ?>

    <div class="wrap">
        <h1>Beluga Settings</h1>

        <?php if ( '' === get_api_token() ) : ?>
            <div class="notice notice-error inline"><p><strong>No token is saved for the selected mode, <?php echo 'live' === $beluga_mode ? 'Production (live)' : 'Staging (Test)'; ?>.</strong> Orders cannot reach Beluga until you enter it.</p></div>
        <?php endif; ?>

        <!-- Form for the store data -->
        <form method="post" action="">
            <?php wp_nonce_field( 'beluga_settings_save', 'beluga_settings_nonce' ); ?>

            <table class="form-table" role="presentation">
                <tbody>  

                     <tr>
                        <th scope="row"><label for="beluga_stage_token">Staging (test) Bearer Token</label></th>
                        <td>
                            <?php sst_beluga_token_field( 'beluga_stage_token', 'Paste here the Staging (test) Bearer token for Beluga API.' ); ?>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><label for="beluga_live_token">Production (live) Bearer Token</label></th>
                        <td>
                            <?php sst_beluga_token_field( 'beluga_live_token', 'Paste here the Production (live) Bearer token for Beluga API.' ); ?>
                        </td>
                    </tr>

                   

                    <tr>
                        <th scope="row">Mode</th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="radio" name="beluga_mode" value="test" <?php checked( $beluga_mode, 'test' ); ?> />
                                    Staging (Test)
                                </label><br/>
                                <label>
                                    <input type="radio" name="beluga_mode" value="live" <?php checked( $beluga_mode, 'live' ); ?> />
                                    Production (live)
                                </label>
                                <p class="description">Select in which mode Beluga integration is currently running.</p>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="external_source_sheet">Google Spreadsheet ID </label></th>
                        <td>
                            <input name="external_source_sheet" type="text" id="external_source_sheet"
                                   value="<?php echo esc_attr( $external_source_sheet ); ?>"
                                   class="regular-text" />
                            <p class="description">Paste here the Google spreadsheet ID used as an external product data source.</p>
                        </td>
                    </tr>  
                    <tr>
                        <th scope="row"><label for="google_service_account_json">Google service account key</label></th>
                        <td>
                            <?php $google_key = sst_get_google_service_account(); ?>
                            <textarea name="google_service_account_json" id="google_service_account_json" rows="4" class="large-text code"
                                      autocomplete="off" spellcheck="false"
                                      placeholder="<?php echo $google_key ? 'Leave empty to keep the saved key' : ''; ?>"></textarea>
                            <p class="description">To use your own Google account, paste here the full content of the JSON key file. It replaces the saved key.</p>
                            <?php if ( $google_key ) : ?>
                                <p><strong>Saved</strong> for <code><?php echo esc_html( $google_key['client_email'] ); ?></code><br>
                                Share the Google Sheet with this address as Viewer.</p>
                            <?php else : ?>
                                <p><strong>Not saved</strong>. The site cannot read the Google Sheet until you add a key.</p>
                            <?php endif; ?>
                        </td>
                    </tr>

                </tbody>
            </table>

            <?php submit_button( 'Save Beluga Settings', 'primary', 'beluga_settings_submit' ); ?>
        </form>

        <!-- Med catalog sync -->
        <hr />
        <?php
        $sync_state = get_option( 'sst_med_catalog_last_sync', array() );
        $snapshot   = get_option( 'sst_med_catalog_snapshot', array() );
        ?>
        <h2 style="margin-top:20px;">Product Data (Med Catalog) Sync</h2>
        <p class="description">
            The catalog is synced automatically from the Google Sheet once a day (Action Scheduler hook <code>sst_sync_med_catalog</code>).
            After editing the sheet, click <strong>Sync Product Data Now</strong> below to apply the changes immediately.
        </p>
        <?php if ( ! empty( $sync_state['time'] ) ) : ?>
            <p>
                Last sync attempt: <strong><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $sync_state['time'] ) ); ?></strong>
                &mdash; status:
                <?php if ( 'ok' === $sync_state['status'] ) : ?>
                    <strong style="color:green;">OK</strong>
                    (<?php echo (int) $sync_state['row_count']; ?> products<?php echo ! empty( $sync_state['skipped'] ) ? ', ' . count( $sync_state['skipped'] ) . ' rows skipped' : ''; ?>)
                <?php else : ?>
                    <strong style="color:red;">FAILED</strong> &mdash; <?php echo esc_html( ! empty( $sync_state['error'] ) ? $sync_state['error'] : '' ); ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if ( ! empty( $snapshot['synced_at'] ) ) : ?>
            <p>Fallback snapshot: <strong><?php echo count( $snapshot['rows'] ); ?> products</strong>, saved <?php echo esc_html( wp_date( 'Y-m-d H:i:s', $snapshot['synced_at'] ) ); ?></p>
        <?php endif; ?>
        <?php if ( ! empty( $sync_state['skipped'] ) ) : ?>
            <div class="notice notice-error inline">
                <p><strong>Skipped sheet rows &mdash; NOT shown on the site (missing Favorite Name / Medicine Id / valid Price):</strong><br><?php echo nl2br( esc_html( implode( "\n", $sync_state['skipped'] ) ) ); ?></p>
            </div>
        <?php endif; ?>
        <?php if ( ! empty( $sync_state['warnings'] ) ) : ?>
            <div class="notice notice-warning inline">
                <p><strong>Weightloss rows with incomplete data &mdash; still shown in the dose dropdown, but Beluga visit creation may fail for them:</strong><br><?php echo nl2br( esc_html( implode( "\n", $sync_state['warnings'] ) ) ); ?></p>
            </div>
        <?php endif; ?>

        <?php
        $diff_state = get_option( 'sst_catalog_product_diff', array() );
        $meta_audit = get_option( 'sst_product_meta_audit', array() );
        ?>
        <?php if ( ! empty( $diff_state['time'] ) ) : ?>
            <h3 style="margin-top:25px;">Google Sheet vs WooCommerce products <span style="font-weight:normal;">(compared: <?php echo esc_html( wp_date( 'Y-m-d H:i:s', $diff_state['time'] ) ); ?>)</span></h3>
            <?php if ( ! empty( $diff_state['mismatches'] ) ) : ?>
                <div class="notice notice-warning inline">
                    <p><strong><?php echo count( $diff_state['mismatches'] ); ?> product(s) differ from the sheet:</strong><br><?php echo nl2br( esc_html( implode( "\n", $diff_state['mismatches'] ) ) ); ?></p>
                </div>
            <?php else : ?>
                <p style="color:green;">All products with a matching SKU are in sync with the sheet.</p>
            <?php endif; ?>
            <?php if ( ! empty( $diff_state['rows_without_product'] ) ) : ?>
                <details style="margin:10px 0;">
                    <summary style="cursor:pointer;"><?php echo count( $diff_state['rows_without_product'] ); ?> sheet row(s) have no matching WooCommerce product/variation (SKU) &mdash; expand to view</summary>
                    <p><?php echo nl2br( esc_html( implode( "\n", $diff_state['rows_without_product'] ) ) ); ?></p>
                </details>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ( ! empty( $meta_audit['time'] ) ) : ?>
            <h3 style="margin-top:25px;">Hairloss / Anti-Aging / Acne product data check <span style="font-weight:normal;">(checked: <?php echo esc_html( wp_date( 'Y-m-d H:i:s', $meta_audit['time'] ) ); ?>)</span></h3>
            <?php if ( ! empty( $meta_audit['issues'] ) ) : ?>
                <div class="notice notice-error inline">
                    <p><strong>Products with missing Beluga med data (visit creation would fail for them):</strong><br><?php echo nl2br( esc_html( implode( "\n", $meta_audit['issues'] ) ) ); ?></p>
                </div>
            <?php else : ?>
                <p style="color:green;">All treatment products have the required Beluga med data.</p>
            <?php endif; ?>
        <?php endif; ?>

        <form method="post" action="" style="margin-top:10px;">
            <?php wp_nonce_field( 'clear_prod_cache_action', 'clear_prod_cache_nonce' ); ?>
            <?php submit_button( 'Sync Product Data Now', 'secondary', 'clear_prod_cache_submit' ); ?>
            <p class="description">
                Fetches the latest product data from the Google Sheet immediately and refreshes both the cache and the fallback snapshot.
            </p>
        </form>
    </div>

    <?php
}

function get_api_url() {
    $mode = get_option( 'beluga_mode', 'test' );

    if ( $mode === 'live' ) {
        return 'https://api.belugahealth.com';
    }

    // default: test mode
    return 'https://api-staging.belugahealth.com';
}


function get_api_token() {
    $mode = get_option( 'beluga_mode', 'test' );

    if ( $mode === 'live' ) {
        return get_option( 'beluga_live_token', '' );
    }

    // default: test mode
    return get_option( 'beluga_stage_token', '' );
}


/**
 * Add Patient Role
 */
add_action('init', function () {

    // copy 'customer' role
    $customer_role = get_role('customer');

    if ($customer_role) {

        // get capabilities from the customer role
        $customer_caps = $customer_role->capabilities;

        // Create new role Patient
        add_role(
            'patient',
            __('Patient GLP-1', 'sosothin'),
            $customer_caps
        );

		add_role(
            'patient_hairloss',
            __('Patient Hair Loss', 'sosothin'),
            $customer_caps
        );

		add_role(
            'patient_antiaging',
            __('Patient Anti-Aging', 'sosothin'),
            $customer_caps
        );

		add_role(
            'patient_acne',
            __('Patient Acne', 'sosothin'),
            $customer_caps
        );
    }
});


/**
 * write short description in order meta for the hair loss products
 */
add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values, $order ) {

    if ( empty( $values['data'] ) || ! is_a( $values['data'], 'WC_Product' ) ) {
        return;
    }

    $product = $values['data'];

    // check category "hairloss"
    if ( ! has_term( 'hairloss', 'product_cat', $product->get_id() ) ) {
        return;
    }

    // Get short description
    $short_desc = $product->get_short_description();

    if ( $short_desc ) {
        // Clean text for emails / order review
        $short_desc_clean = wp_strip_all_tags( $short_desc );

        // Save as order item meta
        $item->add_meta_data(
            __( 'Formula', 'sosothin' ),
            $short_desc_clean,
            true
        );
    }

}, 10, 4 );


/**
 * write log function created by using error_log and woocommerce function wc_get_logger()
 */
if ( ! function_exists( 'write_log_sst' ) ) {
    function write_log_sst( $log, $log_name = 'custom-log' ) {

        // Get WooCommerce logger instance if available
        $logger  = function_exists( 'wc_get_logger' ) ? wc_get_logger() : null;

        // Fixed source name → ensures WooCommerce uses the same log file
        $context = array( 'source' => $log_name );

        // Convert arrays or objects to string output
        if ( is_array( $log ) || is_object( $log ) ) {
            $log_output = print_r( $log, true );
        } else {
            $log_output = (string) $log;
        }

        // Not written to the PHP error_log: the Beluga log holds patient data, and the server error log
        // can be readable on some hosts. WooCommerce keeps the log (in the database, admins only).

        // Always write to WooCommerce logs (keeps writing to the same log file)
        if ( $logger ) {
            $logger->debug( $log_output, $context );
        }
    }
}


// Redirect all 404 pages to homepage
function mm_redirect_404_to_homepage() {
    if ( is_404() && !is_admin() ) {
        wp_redirect( home_url(), 301 );
        exit;
    }
    if( is_page(3739) && !is_user_logged_in() ) {
        $redirect = urlencode( get_permalink() );
        wp_safe_redirect(
            wc_get_page_permalink( 'myaccount' ) . '?redirect_to=' . $redirect
        );
    }
}
add_action( 'template_redirect', 'mm_redirect_404_to_homepage' );


add_filter( 'woocommerce_login_redirect', 'mm_login_redirect');
add_filter( 'woocommerce_registration_redirect', 'mm_login_redirect' );
function mm_login_redirect( $redirect ) {
    if ( isset( $_REQUEST['redirect_to'] ) ) {
        return esc_url_raw( $_REQUEST['redirect_to'] );
    }
    return $redirect;
}




/**
 * disable pay on my account
 */
add_filter('woocommerce_my_account_my_orders_actions', function($actions, $order) {

    if ($order->has_status('pending')) {
        unset($actions['pay']);
    }

    return $actions;
}, 10, 2);


/**
 *  Change woocommerce email styles
 */
add_filter( 'woocommerce_email_styles', 'custom_woocommerce_email_styles' );

function custom_woocommerce_email_styles( $css ) {   
    $css .= "#header_wrapper h1 { font-size: 25px; }";
    return $css;
}



/* Add a custom action 'send reorder email' to order actions select box on edit order page
   *
   * @param array $actions order actions array to display
   * @return array - updated actions
   */
  add_action( 'woocommerce_order_actions', 'wc_add_order_meta_box_action_reorder' );
  function wc_add_order_meta_box_action_reorder( $actions ) {
      global $theorder;        

      // add "Send Reorder Email" custom action
      if ( in_array($theorder->get_status(), ['completed','processing']) && !empty( $theorder->get_meta('api_payload_data')) && !empty( $theorder->get_meta('api_masterId')) && !empty( $theorder->get_meta('medsPrescribed') ) )
      $actions['wc_send_reorder_email'] = __( 'Send Reorder Email', 'sosothin' );      
      return $actions;
  }
  
  /**
   * Send Reorder Email from the edit order page
   *
   * @param \WC_Order $order
   */
 add_action( 'woocommerce_order_action_wc_send_reorder_email', 'wc_process_order_meta_box_action_reorder' );
  function wc_process_order_meta_box_action_reorder( $order ) {  

    $glp1_order = false;
    $hairloss_order = false;
    $antiaging_order = false;
    $acne_order = false;
    $product_id = '';
    $variation_id = 0;
    $treatment_med_id = '';

    $user_id = $order->get_user_id();
    if (!$user_id) return;



    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) {
        if( !isset($item['product_id']) ) continue;

        $pid = $item['product_id'];
        $vid = !empty($item['variation_id']) ? $item['variation_id'] : 0;

        if( has_term( 'glp-1', 'product_cat', $pid ) ) {
            $glp1_order = true;
            $product_id = $pid;
            $variation_id = $vid;
            $treatment_med_id = get_user_meta( $user_id, 'glp-1-treatment', true );
            break;
        } else if( has_term( 'hairloss', 'product_cat', $pid ) ) {
            if( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue;
            $hairloss_order = true;
            $product_id = $pid;
            $variation_id = $vid;
            $treatment_med_id = get_user_meta( $user_id, 'hairloss-treatment', true );
            break;
        } else if( has_term( 'antiaging', 'product_cat', $pid ) ) {
            if( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue;
            $antiaging_order = true;
            $product_id = $pid;
            $variation_id = $vid;
            $treatment_med_id = get_user_meta( $user_id, 'antiaging-treatment', true );
            break;
        } else if( has_term( 'acne', 'product_cat', $pid ) ) {
            if( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue;
            $acne_order = true;
            $product_id = $pid;
            $variation_id = $vid;
            $treatment_med_id = get_user_meta( $user_id, 'acne-treatment', true );
            break;
        }
    }
    

    //if a glp1, hairloss, anti-aging or acne product is not in the order, then do not continue executing the following code
    if( !$glp1_order && !$hairloss_order && !$antiaging_order && !$acne_order) return;
             
    $user = new WP_User($user_id);
    $treatment = '';
    $label = '';
    

    if($glp1_order) {                              
        $treatment = 'glp-1';
        $label = 'GLP-1';
    }
    if($hairloss_order) {               
        $treatment = 'hairloss';
        $label = 'Hair Loss';
    }
    if($antiaging_order) {               
        $treatment = 'antiaging';
        $label = 'Anti-Aging';
    }
    if($acne_order) {               
        $treatment = 'acne';
        $label = 'Acne';
    }


    if (empty($treatment)) return;
    
    $favorite_name = get_user_meta( $user_id, 'treatment_glp-1_med_name',true);    

    if($glp1_order && !empty($favorite_name)) {
        //do nothing
    }
    else if($glp1_order && !wc_get_product_id_by_sku($treatment_med_id)) {
        $med_row = get_google_sheet_row_by_med_id($treatment_med_id);        
        if(empty($med_row)) return;
        $med_row = reset($med_row);        
        $favorite_name = !empty($med_row['original_row']['Favorite Name']) ? $med_row['original_row']['Favorite Name'] : 'N/A';
    }
    else {
        $product_id_by_sku = !empty(wc_get_product_id_by_sku($treatment_med_id)) ? wc_get_product_id_by_sku($treatment_med_id) : $product_id;              
        // weight loss: an empty Favorite Name on the product is taken from the Google Sheet
        $favname = $glp1_order ? sst_get_glp1_med_value($treatment_med_id, 'medicine_favname') : get_post_meta($product_id_by_sku, 'medicine_favname', true);
        $favorite_name = !empty($favname) ? $favname : get_the_title($product_id_by_sku);

    } 

         

    $treatment_started_at = get_user_meta($user_id, 'treatment_'.$treatment.'_started_at',true); 

    if(empty($treatment_started_at)) {
        $date_completed = $order->get_date_completed();
        $date_paid = $order->get_date_paid();
        $treatment_started_at = $date_completed ? $date_completed->getTimestamp() : ($date_paid ? $date_paid->getTimestamp() : null);
    }

    $user = get_user_by('id', $user_id);
    if (!$user) return;    

    // use variation_id if exist, otherwise fallback to product_id
    $cart_id = $variation_id ?: $product_id;
    
    $billing_email = get_user_meta($user_id, 'billing_email', true);
    $recipient = !empty($billing_email) ? $billing_email : $user->user_email ;    
    //$product_url = $product_id ? get_permalink($product_id) : home_url();  
    $product_url = wc_get_checkout_url() . '?add-to-cart=' . $cart_id;  
    $first_name = $user->first_name ?: get_user_meta($user_id, 'first_name', true) ?: $user->display_name;
    $days_passed = $treatment_started_at ? floor((time() - $treatment_started_at) / (60 * 60 * 24)) : 30 ;
    $days_text = $days_passed == 1 ? 'day' : 'days';
    $days_passed_text = $days_passed . ' ' . $days_text;

                  
    
  
    $subject = 'Time to Reorder Your '.$label.' Medication';

    $message = sprintf(
        'Hi %s,<br><br>
        Time to continue your %s treatment.<br><br>
        It’s been %s since your last order, and staying consistent is key to achieving the best results.<br><br>
        Your current medication: <strong>%s</strong><br><br><br>
        <a href="%s" style="display:inline-block;padding:12px 20px;background:#f3cb65;color:#006466;text-decoration:none;border-radius:6px;font-size: 16px;">Reorder your medication now</a><br><br><br>     
        — So So Thin Team',
        $first_name,
        $label,
        $days_passed_text,
        $favorite_name,        
        $product_url
    );

    send_custom_email( $recipient, $subject, $message );    
      
}


/**
 * Disable update, delete, add custom fields in edit order
 */
add_action('admin_head', function () {
    global $post, $pagenow;
    
	//skip for admin
	/*if (current_user_can('administrator')) {
        return;
    }*/

    $is_legacy_order = $post && $post->post_type === 'shop_order';
    $is_hpos_order = $pagenow === 'admin.php' 
        && isset($_GET['page']) && $_GET['page'] === 'wc-orders'
        && isset($_GET['action']) && $_GET['action'] === 'edit';
    
    if (!$is_legacy_order && !$is_hpos_order) {
        return;
    }
    ?>
    <style>
        #postcustomstuff .submit .deletemeta,
        #postcustomstuff .submit .updatemeta,
        #postcustomstuff #newmeta,
		#postcustomstuff .submit.add-custom-field {
            display: none !important;
        }
    </style>
    <?php
});

/*add_action('init', function () {
    $order = wc_get_order( 4265 );
    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

		 $pid = $item->get_product_id();
$vid = $item->get_variation_id();
$int = affiliate_wp()->integrations->get( 'woocommerce' );

write_log_sst( 'ITEM DIAG | product_id: ' . $pid . ' | variation_id: ' . $vid
    . ' | product_meta_rate: ' . var_export( get_post_meta( $pid, '_affwp_woocommerce_product_rate', true ), true )
    . ' | variation_meta_rate: ' . var_export( get_post_meta( $vid, '_affwp_woocommerce_product_rate', true ), true )
    . ' | product_disabled: ' . var_export( get_post_meta( $pid, '_affwp_woocommerce_referrals_disabled', true ), true )
    . ' | variation_disabled: ' . var_export( get_post_meta( $vid, '_affwp_woocommerce_referrals_disabled', true ), true )
    . ' | get_product_rate(vid): ' . var_export( $int->get_product_rate( $vid ), true ) );

        if( isset($item['product_id'] ) ) {
            $antiaging_order = true;            

            $product_id = $item->get_variation_id() ?: $item->get_product_id();

            $antiaging_product    = wc_get_product( $product_id );

            if ( ! $antiaging_product ) {
                continue;
            }

            $meta_id     = $antiaging_product->is_type('variation') ? $antiaging_product->get_parent_id() : $antiaging_product->get_id();
            $pharmacy_id = get_post_meta( $meta_id, 'medicine_pharmacy_id', true ); 
            $visit_type = get_post_meta( $meta_id, 'medicine_visit_type', true );
    
            $product_med_ref = get_post_meta( $product_id, 'medicine_refills', true );
            $product_name = !empty( get_post_meta( $product_id, 'medicine_favname', true ) ) ? get_post_meta( $product_id, 'medicine_favname', true )  : $antiaging_product->get_name() ;
            $med_id =  $antiaging_product->get_sku();    
            $product_med_str = get_post_meta( $product_id, 'medicine_strength', true );
            $product_med_qty =  get_post_meta( $product_id, 'medicine_quantity', true );

           echo "Product Id: $product_id , Favorite name:  $product_name , Pharmacy id: $pharmacy_id , Visit type: $visit_type , Med Id: $med_id , Strength: $product_med_str , Quantity: $product_med_qty , Reffils: $product_med_ref ";     
            break;
        }     

    }


});*/












/*add_action( 'wp_footer', 'testing_reorder_reminder_email' );
function testing_reorder_reminder_email() {
    //execute in the contact page
 if ( is_page(1677) ) {

	$order = wc_get_order(4151);
	echo $order->get_date_completed()->getTimestamp().' completed <br>';
echo $order->get_date_paid()->getTimestamp();

}}*/