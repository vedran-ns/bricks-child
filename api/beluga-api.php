<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );


/**
 * Check beluga api availability before checkout
 */
add_action('woocommerce_before_checkout_process', 'check_api_availability_before_checkout');

function check_api_availability_before_checkout() {

    $glp1_order = false;
    $hairloss_order = false;
    $antiaging_order = false;
    $acne_order = false;


//$vals = ccfw_read_multiselect('any_following_disease_hairloss');
//wc_add_notice('DEBUG multi: ' . ($vals ? implode(', ', $vals) : '(empty)'), 'error');

    foreach( WC()->cart->get_cart() as $cart_item_key => $item ) {

        if( isset($item['product_id']) && has_term( 'glp-1', 'product_cat', $item['product_id'] ) ) {
            $glp1_order = true; 
            break;
        } 
        else if( isset($item['product_id']) && has_term( 'hairloss', 'product_cat', $item['product_id'] ) ) {
            $hairloss_order = true; 
            break;
        } 
        else if( isset($item['product_id']) && has_term( 'antiaging', 'product_cat', $item['product_id'] ) ) {
            $antiaging_order = true; 
            break;
        }
        else if( isset($item['product_id']) && has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
            $acne_order = true; 
            break;
        }

    }

    //if a glp1, hairloss, anti-aging or acne product is not in the cart, then do not continue executing the following code
    if( !$glp1_order && !$hairloss_order && !$antiaging_order && !$acne_order) return;

    $test_response = wp_remote_post(get_api_url().'/visit/createNoPayPhotos', array(
        'method'  => 'POST',
        'timeout' => 15, 
    ));
    

    if (is_wp_error($test_response)) {
        $error_message = $test_response->get_error_message();
        $error_code = $test_response->get_error_code();

        $error_message = 'There was an error connecting to the Health provider service. Please try again. (' . $error_message . ' - Error Code: ' . $error_code . ')';
        wc_add_notice($error_message, 'error');
    }
     /*else {
        $test_response_code = wp_remote_retrieve_response_code($test_response);

        if ($test_response_code === 400) {
            
        } 
    }*/
}


/**
 * Get a payload data from the checkout forms and save to the order meta
 */
add_action('woocommerce_checkout_order_processed', 'get_save_payload_data_to_ordermeta', 10, 3);

function get_save_payload_data_to_ordermeta($order_id, $posted_data, $order) {
       
	if( !empty($order->get_meta('api_visitId') ) ) return;

    $glp1_order = false;
    $hairloss_order = false;
    $antiaging_order = false;
    $acne_order = false;

    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

        if( isset($item['product_id']) && has_term( 'glp-1', 'product_cat', $item['product_id'] ) ) {
            $glp1_order = true; 
            break;
        } 
        else if( isset($item['product_id']) && has_term( 'hairloss', 'product_cat', $item['product_id'] ) ) {
            $hairloss_order = true; 
            break;
        } 
        else if( isset($item['product_id']) && has_term( 'antiaging', 'product_cat', $item['product_id'] ) ) {
            $antiaging_order = true; 
            break;
        }
        else if( isset($item['product_id']) && has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
            $acne_order = true; 
            break;
        }              

    }
    
    //if a glp1, hairloss, anti-aging or acne product is not in the order, then do not continue executing the following code
    if( !$glp1_order && !$hairloss_order && !$antiaging_order && !$acne_order) return;

    //if a glp1, hairloss, anti-aging or acne product is in the order, then include the first visit payload file or followup visit payload file

    $user_id = $order->get_user_id();
    $is_glp1_patient = false;
    $is_hairloss_patient = false;
    $is_antiaging_patient = false;

    if ( $user_id ) {
        $user = get_user_by( 'id', $user_id );
        if ( $user && in_array( 'patient', (array) $user->roles ) ) {
            $is_glp1_patient = true;
        }
        if( $user && in_array( 'patient_hairloss', (array) $user->roles ) ) {
            $is_hairloss_patient = true;
        }
        if( $user && in_array( 'patient_antiaging', (array) $user->roles ) ) {
            $is_antiaging_patient = true;
        }
    }

    if( $glp1_order ) { 
        if ( $is_glp1_patient ) {
            include(get_stylesheet_directory()."/api/payloads/weightlossfollowup.php");
        } 
        else {
            include(get_stylesheet_directory()."/api/payloads/weightloss.php");
        }

    }

    else  if( $hairloss_order ) {
        if ( $is_hairloss_patient ) {
            include(get_stylesheet_directory()."/api/payloads/hairlossfollowup.php");
        } 
        else {
            include(get_stylesheet_directory()."/api/payloads/hairloss.php") ;
        }
    }

    else  if( $antiaging_order ) {
        if ( $is_antiaging_patient ) {
            include(get_stylesheet_directory()."/api/payloads/antiagingfollowup.php");
        } 
        else {
            include(get_stylesheet_directory()."/api/payloads/antiaging.php") ;
        }
    }

    else  if( $acne_order ) {
        // there is no acne follow-up: a repeat order sends the same questionnaire
        include(get_stylesheet_directory()."/api/payloads/acne.php");
    }

   

}



/**
 * Send patient's payload data to the beluga healthcare
 */
add_action( 'woocommerce_order_status_processing', 'send_form_data_create_beluga_visit' );
//add_action( 'woocommerce_order_status_completed', 'send_form_data_create_beluga_visit' );
//add_action( 'woocommerce_order_status_on-hold', 'send_form_data_create_beluga_visit' );

function send_form_data_create_beluga_visit( $order_id ) {

    $order = wc_get_order( $order_id );

	if( !empty($order->get_meta('api_visitId') ) ) return;
    
    $glp1_order = false;
    $hairloss_order = false;
    $antiaging_order = false;
    $acne_order = false;

    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

        if( isset($item['product_id']) && has_term( 'glp-1', 'product_cat', $item['product_id'] ) ) {
            $glp1_order = true; 
            break;
        } 
        else if( isset($item['product_id']) && has_term( 'hairloss', 'product_cat', $item['product_id'] ) ) {
            $hairloss_order = true; 
            break;
        } 
        else if( isset($item['product_id']) && has_term( 'antiaging', 'product_cat', $item['product_id'] ) ) {
            $antiaging_order = true; 
            break;
        }
        else if( isset($item['product_id']) && has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
            $acne_order = true; 
            break;
        }               

    }
    
    //if a glp1, hairloss, anti-aging and acne product are not in the order, then do not continue executing the following code
    if( !$glp1_order && !$hairloss_order && !$antiaging_order && !$acne_order) return;

    write_log_sst('Beluga mode: '.get_option( 'beluga_mode', 'test' ),'beluga-log');

    if(empty($order->get_meta('api_payload_data') )) {
        write_log_sst('Something went wrong, patient payload data is empty!','beluga-log');
        add_custom_order_note( $order_id, '(System error) : Something went wrong, patient payload data is empty!', true ); 
        return;
    }

    $payloadData = unserialize($order->get_meta('api_payload_data')) ;

    $image_fields = $order->get_meta('api_image_fields') ;

    //write_log_sst($payloadData, 'beluga-log');
    //write_log_sst($image_fields);

    $response = wp_remote_post( get_api_url().'/visit/createNoPayPhotos', 
        array(
          'method' => 'POST',
          'httpversion' => '1.0',
          'timeout' => 60,
          'headers' => array(
           'Authorization' => 'Bearer '.get_api_token(),
            'Content-Type' => 'application/json'),
          'body' => json_encode($payloadData, JSON_UNESCAPED_SLASHES)
           )
         );

   // write_log_sst($response,'beluga-log');

     // Handle API response
    if (is_wp_error($response)) {
        $error_message = $response->get_error_message();
        $error_code = $response->get_error_code();
    
        $error_message = 'There was an error connecting to the Health provider service. Patient visit is NOT CREATED. Error message: '.$error_message.'';     
    
    } 
    else {
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);

        if ( ($response_code !== 200 || $response_data['status'] !== 200) || !isset($response_data['data']['masterId'], $response_data['data']['visitId'])) {
             $error_message = 'Patient visit is NOT CREATED. Error message: '.$response_data['error'].'';
        }
    }

    // If API request failed, cancel order and throw error
    if (!empty($error_message)) {         

        write_log_sst($error_message,'beluga-log');         

        $order->update_meta_data('api_response_visit_info', $error_message);                  
        $order->save(); 
        add_custom_order_note( $order_id, '(Healthcare Provider) : '.$error_message, true );          
        
        //wc_add_notice($error_message, 'error');
        
    }
    else {

        // If API is successful, store masterId,visitId,responseInfo 
        
        $response_visit_info  = strtoupper($response_data['info']).'. Our doctor will review your submitted information shortly, and you will be notified about the status of your visit';
        $order->update_meta_data('api_masterId', $response_data['data']['masterId'] );
        $order->update_meta_data('api_visitId', $response_data['data']['visitId']);        
        $order->update_meta_data('api_response_visit_info', $response_visit_info );                  
        $order->save(); // Ensure data is saved
        add_custom_order_note( $order_id, '(Healthcare Provider) : '.$response_visit_info, true );      
        write_log_sst('Order: '.$order_id.' - '.strtoupper($response_data['info']),'beluga-log'); 
        
        
        
        
        
        
         /*#######################  Compres, resize and send images to the Beluga api    ###############################*/
         
        $images_base64_codes = $image_fields ? compress_resize_encode_images($image_fields,$order_id) : array();
        //write_log_sst($images_base64_codes);
        
         if( empty($images_base64_codes) ) { return; } //stop executing the following code if there is no images

        $args_imgs = [];
        foreach ($images_base64_codes as $base64_code) {
            $args_imgs[] = ["mime" => "image/jpeg","data" => "".$base64_code.""];
        }

        $args_photos = [
            "visitId" => "".$response_data['data']['masterId']."",
            "images" =>  $args_imgs
        ] ;

        $response2 = wp_remote_post( get_api_url().'/external/receivePhotos', array(
          'method' => 'POST',
          'httpversion' => '1.0',
          'headers' => array(
           'Authorization' => 'Bearer '.get_api_token(),
            'Content-Type' => 'application/json'),
          'body' => json_encode($args_photos, JSON_UNESCAPED_SLASHES)
           )
         );

        //write_log_sst($response2,'beluga-log');
        
        if (is_wp_error($response2)) {
            $error_message2 = $response2->get_error_message();
            $error_message2 = '(Healthcare Provider) : ERROR SENDING IMAGES. Please try again.  Error message: '.$error_message2.''; 
            
            write_log_sst($error_message2,'beluga-log');
            add_custom_order_note( $order_id, $error_message2, true ); 
            $order->update_meta_data('api_response_images_info', 'ERROR SENDING IMAGES. Please try again.  Error message: '.$response2->get_error_message().'');                  
            $order->save(); 
        
        } else {        
            $response_body2 = wp_remote_retrieve_body($response2);
            $response_data2 = json_decode($response_body2, true);
            $submited_image_fields = array_map(function($item) {   
                return ucwords(str_replace('_', ' ', $item));
            }, array_keys($image_fields));
            $response_info_msg = strtoupper($response_data2['info']).' ('.implode(', ',$submited_image_fields ).')';
            write_log_sst($response_info_msg,'beluga-log');
            $order->update_meta_data('api_response_images_info', $response_info_msg );                  
            $order->save();          
            add_custom_order_note( $order_id, '(Healthcare Provider) : '.$response_info_msg, true ); 
        }

    
    }
    
}






/**
 * Registers a custom REST API endpoint for handling Beluga visit events.
 */
add_action( 'rest_api_init', 'custom_api' );

function custom_api() {
    register_rest_route( 'beluga/visit', 'response', array(
        'methods'  => 'POST',
        'callback' => 'handle_visit_response',
        'permission_callback' => 'restrict_to_authorized_users',
    ) );
}

function restrict_to_authorized_users( $request ) {   
    if ( ! current_user_can( 'edit_posts' ) ) { 
        return new WP_Error( 'rest_forbidden', __( 'Access denied. Insufficient permissions.' ), array( 'status' => 403 ) );
    }

    return true;
}

/**
 * Everyone who receives the WooCommerce "New order" email, comma separated.
 */
function sst_new_order_recipients() {
    return WC()->mailer()->get_emails()['WC_Email_New_Order']->get_recipient();
}


/**
 * Name and price of a medication by medId: med catalog first, then the product with that SKU.
 * The price is null when neither has it.
 */
function sst_get_med_name_and_price( $med_id, $fallback_name ) {
    $med = sst_get_trusted_med_data( $med_id );
    if ( $med ) return array( 'name' => $med['favorite_name'], 'price' => $med['price'] );

    $product = wc_get_product( wc_get_product_id_by_sku( $med_id ) );
    if ( ! $product ) return array( 'name' => $fallback_name, 'price' => null );

    return array(
        'name'  => get_post_meta( $product->get_id(), 'medicine_favname', true ) ?: $fallback_name,
        'price' => '' !== $product->get_price() ? (float) $product->get_price() : null,
    );
}


/**
 * Medications paid in the order: medId => name and price.
 */
function sst_get_paid_meds( $order ) {
    $paid = array();

    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        if ( ! $product || ! $product->get_sku() ) continue; // the medical review fee has no SKU

        $med = sst_get_med_name_and_price( $product->get_sku(), $item->get_name() );
        $paid[ $product->get_sku() ] = array( 'name' => $med['name'], 'price' => (float) $item->get_subtotal() );
    }
    if ( $paid ) return $paid;

    // The dose has no product on the site (also all older orders): it was charged as a fee
    $payload = maybe_unserialize( $order->get_meta( 'api_payload_data' ) );
    $med_id  = $payload['formObj']['patientPreference'][0]['medId'] ?? '';
    foreach ( $order->get_fees() as $fee ) {
        if ( $fee->get_total() > 0 ) {
            $paid[ $med_id ] = array( 'name' => $fee->get_name(), 'price' => (float) $fee->get_total() );
        }
    }

    return $paid;
}


/**
 * Warn the team (private order note + email) when the doctor prescribes a medication or dose that was not paid.
 *
 * @param WC_Order $order           Order with the "medsPrescribed" meta already updated.
 * @param array    $meds_prescribed Medications from the current RX_WRITTEN event.
 * @param string   $doctor          Doctor's name.
 */
function sst_report_unpaid_prescription( $order, $meds_prescribed, $doctor ) {
    $paid = sst_get_paid_meds( $order );
    if ( ! array_diff( array_column( $meds_prescribed, 'medId' ), array_keys( $paid ) ) ) return;

    $lines = array();
    foreach ( $paid as $med ) {
        $lines[] = 'Paid: ' . esc_html( $med['name'] ) . ' - ' . wc_price( $med['price'] );
    }

    // Everything prescribed on this order so far, one per prescription (rxId). Saved as "field: value" lines.
    $prescribed = array();
    foreach ( $order->get_meta( 'medsPrescribed' ) as $fields ) {
        $med = array();
        foreach ( $fields as $field ) {
            list( $key, $value ) = explode( ': ', $field, 2 );
            $med[ $key ] = $value;
        }
        $prescribed[ $med['rxId'] ] = $med;
    }

    $difference = -array_sum( array_column( $paid, 'price' ) );
    $no_price   = false;
    foreach ( $prescribed as $med ) {
        $info       = sst_get_med_name_and_price( $med['medId'], $med['name'] . ' ' . $med['strength'] );
        $no_price   = $no_price || null === $info['price'];
        $difference += (float) $info['price'];

        $lines[] = 'Prescribed: ' . esc_html( $info['name'] ) . ' - ' . ( null === $info['price'] ? 'price unknown' : wc_price( $info['price'] ) )
            . ( isset( $paid[ $med['medId'] ] ) ? '' : ' (NOT THE PAID MEDICATION)' );
    }

    if ( $no_price ) {
        $lines[] = 'Price difference: unknown, because a prescribed medication is not in our price list.';
    } elseif ( $difference > 0 ) {
        $lines[] = 'Price difference: ' . wc_price( $difference ) . ' (the patient has paid too little).';
    } elseif ( $difference < 0 ) {
        $lines[] = 'Price difference: ' . wc_price( -$difference ) . ' (the patient has paid too much).';
    } else {
        $lines[] = 'Price difference: none.';
    }

    $text = '(Healthcare Provider) : DOCTOR ' . esc_html( $doctor ) . ' HAS PRESCRIBED A MEDICATION OR DOSE THAT THE PATIENT HAS NOT PAID FOR.<br>'
        . implode( '<br>', $lines )
        . '<br>Please contact the patient and the doctor before the medication is shipped.';

    $order->add_order_note( $text ); // private: the patient does not see it

    send_custom_email(
        sst_new_order_recipients(),
        sprintf( 'Prescription differs from the paid medication for Order #%s', $order->get_order_number() ),
        $text . sprintf( '<br><br>Order total: %s<br>Order ID: %d<br><a href="%s">View Order</a>',
            $order->get_formatted_order_total(),
            $order->get_id(),
            esc_url( $order->get_edit_order_url() )
        )
    );
}


/**
 * Note for the doctor, sent with the patient's answers: only the paid dose may be prescribed.
 */
function sst_note_to_doctor( $med_name ) {
    return "The patient has chosen and paid for: {$med_name}. Please do not prescribe a higher dose or a different medication, because it has not been paid for. If a higher dose is needed (for example, the prescription photo shows a higher dose than the paid one), please tell the patient in the chat: they can either take the dose they have paid for, or ask So So Thin for a refund and place a new order with the correct dose.";
}


function handle_visit_response( $data ) {  

    // Retrieve JSON parameters from the request body.
    $params = $data->get_json_params();

    // Ensure masterId and event are provided.
    if ( empty( $params['masterId'] ) || empty( $params['event'] ) ) {       
        return new WP_REST_Response( array('status' => 400, 'error'   => 'masterId and event are required',), 200 );
    }
    
    // Check if the submitted masterId exists in any WooCommerce order. it will query either legacy posts or HPOS tables depending on WooCommerce settings.
   $orders = wc_get_orders( array(
    'limit'      => 1,
    'meta_key'   => 'api_masterId',
    'meta_value' => $params['masterId'],
    ) );

    if ( empty( $orders ) ) {
        return new WP_REST_Response( array('status' => 400, 'error'   => 'masterId does not exist',), 200 );

    }

    $order = $orders[0]; // This is a WC_Order object


    // Conditional validations based on the event type.
    switch ( $params['event'] ) {
        case 'CONSULT_CONCLUDED':
            if ( empty( $params['visitOutcome'] ) || ! in_array( $params['visitOutcome'], array( 'prescribed', 'referred' ) ) ) {               
                return new WP_REST_Response( array('status' => 400, 'error'   => 'Invalid or missing visitOutcome for CONSULT_CONCLUDED event',), 200 );
            }
            if($params['visitOutcome'] == 'prescribed') {
                $order->add_order_note("(Healthcare Provider) : PATIENT VISIT HAS BEEN CONCLUDED. THE DOCTOR HAS WRITTEN A PRESCRIPTION.",true );
            }
            else {
                $order->add_order_note("(Healthcare Provider) : PATIENT VISIT HAS BEEN CONCLUDED WITHOUT A PRESCRIPTION. THE DOCTOR ISSUED A REFERRAL INSTEAD.",true );
                $recipient = sst_new_order_recipients();
                $subject = sprintf( 'Patient visit has been concluded for Order #%s',$order->get_order_number() );
                $message = sprintf( '(Beluga Healthcare Provider) : PATIENT VISIT HAS BEEN CONCLUDED WITHOUT A PRESCRIPTION.<br>Order total: %s<br>Order ID: %d<br><a href="%s">View Order</a>',
                    $order->get_formatted_order_total(),
                    $order->get_id(),
                    admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' )
                );

                send_custom_email( $recipient, $subject, $message );
            }
            $order->update_meta_data('visitOutcome', $params['visitOutcome']);
            $order->save();
            break;

        case 'RX_WRITTEN':
            if ( empty( $params['docName'] ) ) {               
                return new WP_REST_Response( array('status' => 400, 'error'   => 'Missing docName for RX_WRITTEN event',), 200 );

            }
            if ( empty( $params['medsPrescribed'] ) || ! is_array( $params['medsPrescribed'] ) ) {               
                return new WP_REST_Response( array('status' => 400, 'error'   => 'medsPrescribed must be a non-empty array for RX_WRITTEN event',), 200 );

            }
            $med_id = '';
            // Validate each item in medsPrescribed.
            foreach ( $params['medsPrescribed'] as $index => $med ) {
                $required_fields = array( 'name', 'strength', 'refills', 'quantity', 'medId', 'rxId' );
                $presc_data = [];
                foreach ( $required_fields as $field ) {
                    if ( ! isset( $med[ $field ] ) || (empty( $med[ $field ]) && $med[ $field ] != 0  ) ) {                        
                       // return new WP_REST_Response( array('status' => 400, 'error'   => sprintf( 'Field %s is required for item %d in medsPrescribed', $field, $index ),), 200 );
                         return new WP_REST_Response( array('status' => 400, 'error'   => 'Missing field in medsPrescribed item',), 200 );
                    }

                    if('medId' == $field) {
                        $med_id = $med[$field];
                    }

                    $presc_data[] = $field.': '.$med[$field];
                }
                 $order->add_order_note("(Healthcare Provider) : Doctor ".$params['docName']." has written a prescription.<br>PRESCRIBED MEDICATION INFO: <br>".implode(', <br>',$presc_data)."",true );
                $medsPrescribed = $order->get_meta('medsPrescribed') ?: [];
                $medsPrescribed[] = $presc_data;
                $order->update_meta_data('medsPrescribed', $medsPrescribed);
                $order->set_status('completed');
                $order->save();
            }

            sst_report_unpaid_prescription( $order, $params['medsPrescribed'], $params['docName'] );
            

            $glp1_order = false;
            $hairloss_order = false;
            $antiaging_order = false;
            $acne_order = false;
            $product_id = '';
            $variation_id = 0;

            foreach( $order->get_items( 'line_item' ) as $item_id => $item ) {
                if( !isset($item['product_id']) ) continue;

                $pid = $item['product_id'];
                $vid = !empty($item['variation_id']) ? $item['variation_id'] : 0;

                if( has_term( 'glp-1', 'product_cat', $pid ) ) {
                    $glp1_order = true;
                    $product_id = $pid;
                    $variation_id = $vid;
                    break;
                } else if( has_term( 'hairloss', 'product_cat', $pid ) ) {
                    if( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue;
                    $hairloss_order = true;
                    $product_id = $pid;
                    $variation_id = $vid;
                    break;
                } else if( has_term( 'antiaging', 'product_cat', $pid ) ) {
                    if( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue;
                    $antiaging_order = true;
                    $product_id = $pid;
                    $variation_id = $vid;
                    break;
                } else if( has_term( 'acne', 'product_cat', $pid ) ) {
                    if( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue;
                    $acne_order = true;
                    $product_id = $pid;
                    $variation_id = $vid;
                    break;
                }
            }

            $user_id = $order->get_user_id();
            if (!$user_id) return;

            //if a glp1, hairloss, anti-aging or acne product is not in the order, then do not continue executing the following code
            if( !$glp1_order && !$hairloss_order && !$antiaging_order && !$acne_order) return;

            // add role patient                
            $user = new WP_User($user_id);
            $treatment = '';
            

            if($glp1_order) {
                update_user_meta( $user_id, 'glp-1-treatment', $med_id );
                //$user->set_role('patient');
                $user->add_role('patient'); 
                $treatment = 'glp-1';
            }
            if($hairloss_order) {
                update_user_meta( $user_id, 'hairloss-treatment', $med_id );
                //$user->set_role('patient_hairloss');                
                $user->add_role('patient_hairloss');
                $treatment = 'hairloss';
            }
            if($antiaging_order) {
                update_user_meta( $user_id, 'antiaging-treatment', $med_id );
                //$user->set_role('patient_antiaging');
                $user->add_role('patient_antiaging'); 
                $treatment = 'antiaging';
            }
            if($acne_order) {
                update_user_meta( $user_id, 'acne-treatment', $med_id );
                //$user->set_role('patient_acne');
                $user->add_role('patient_acne'); 
                $treatment = 'acne';
            }

            update_user_meta( $user_id, 'treatment_'.$treatment.'_started_at', time() );

            //schedule reorder email
            if($glp1_order && !wc_get_product_id_by_sku($med_id)) {
                $med_row = get_google_sheet_row_by_med_id($med_id);        
                if(empty($med_row)) return;
                $med_row = reset($med_row);               

                $duration_days = !empty($med_row['original_row']['Days']) ? $med_row['original_row']['Days'] : 0;
                $duration_days = intval($duration_days);
                $favorite_name = !empty($med_row['original_row']['Favorite Name']) ? $med_row['original_row']['Favorite Name'] : 'N/A';
				$regime_type = isset($med_row['parsed']['regime_type']) ? $med_row['parsed']['regime_type'] : '';
            }
            else {
                $product_id_by_sku = !empty(wc_get_product_id_by_sku($med_id)) ? wc_get_product_id_by_sku($med_id) : $product_id;
                // weight loss: an empty Days or Favorite Name on the product is taken from the Google Sheet
                $days = $glp1_order ? sst_get_glp1_med_value($med_id, 'medicine_days') : get_post_meta( $product_id_by_sku, 'medicine_days', true );
                $duration_days = !empty($days) ? intval($days) : 0;
                $favname = $glp1_order ? sst_get_glp1_med_value($med_id, 'medicine_favname') : get_post_meta($product_id_by_sku, 'medicine_favname', true);
                $favorite_name = !empty($favname) ? $favname : get_the_title($product_id_by_sku);
                if ($glp1_order) $regime_type = sst_get_regime_type($med_id);
            }            

            if (empty($treatment)) return;

			if($glp1_order) {
                update_user_meta( $user_id, 'treatment_glp-1_regime_type', $regime_type );
                update_user_meta( $user_id, 'treatment_glp-1_med_name', $favorite_name );
            }

            if ($duration_days <= 0) {
                $duration_days = 30; // fallback
            }

            $timestamp = strtotime("+{$duration_days} days -7 days");

            if ($timestamp <= time()) {
                $timestamp = strtotime('+1 day');
            }

            $reminder_args = get_user_meta($user_id, 'reminder_schedule_args_'.$treatment,true);

            // if exist reminder for the therapy delete it
            if (!empty($reminder_args) && as_next_scheduled_action('send_reorder_email', [$reminder_args])) {
                as_unschedule_action('send_reorder_email', [$reminder_args]);
            }

            $args = [
                'user_id' => $user_id,
                'treatment' => $treatment,
                'product_id' => $product_id,
                'variation_id' => $variation_id ?? 0,
                'med_id' => $med_id,                
                'favorite_name'  => $favorite_name,
                'started_at' => time()

            ];

            update_user_meta( $user_id, 'reminder_schedule_args_'.$treatment, $args );

            as_schedule_single_action(
                $timestamp,
                'send_reorder_email',
                [$args]
            );
            

            break;

        case 'CONSULT_CANCELED':
            $order->add_order_note("(Healthcare Provider) : PATIENT VISIT HAS BEEN CANCELED.",true );
            $order->update_meta_data('visitOutcome', 'canceled');
            $order->save();
            $recipient = sst_new_order_recipients();
            $subject = sprintf( 'Patient visit has been cancelled for Order #%s',$order->get_order_number() );
            $message = sprintf( '(Beluga Healthcare Provider) : PATIENT VISIT HAS BEEN CANCELED.<br>Order total: %s<br>Order ID: %d<br><a href="%s">View Order</a>',
                $order->get_formatted_order_total(),
                $order->get_id(),
                admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' )
            );

            send_custom_email( $recipient, $subject, $message );
            break;

        case 'NAME_UPDATE':
            if ( empty( $params['firstName'] ) && empty( $params['lastName'] ) ) {
                return new WP_REST_Response(['status' => 400,'error'  => 'Missing firstName and lastName for NAME_UPDATE event',], 200);
            } elseif ( empty( $params['firstName'] ) ) {
                return new WP_REST_Response(['status' => 400,'error'  => 'Missing firstName for NAME_UPDATE event',], 200);
            } elseif ( empty( $params['lastName'] ) ) {
                return new WP_REST_Response(['status' => 400,'error'  => 'Missing lastName for NAME_UPDATE event',], 200);
            }

            if ( strlen( $params['firstName'] ) > 100 || strlen( $params['lastName'] ) > 100 ) {
                return new WP_REST_Response(['status' => 400,'error'  => 'firstName and lastName must not exceed 100 characters',], 200);
            }

            // Update the order firstname and lastname
            $order->set_billing_first_name( $params['firstName'] );
            $order->set_billing_last_name( $params['lastName'] );
            $order->save();

            // Update customer account if available
            $user_id = $order->get_user_id();
            if ( $user_id ) {
                wp_update_user([
                    'ID'         => $user_id,
                    'first_name' => $params['firstName'],
                    'last_name'  => $params['lastName'],
                ]);
            }

            return new WP_REST_Response(['status'  => 200,'message' => 'Name updated successfully',], 200);
            break;

        case 'DOCTOR_CHAT':
             handle_doctor_chat_webhook($params);
            break;

        default:           
            return new WP_REST_Response( array('status' => 400, 'error'   => 'Invalid event type',), 200 );
    }

    // Process the data as needed (e.g., store it, trigger other processes, etc.).
    // For demonstration, we return a success response.  
    return new WP_REST_Response( array('status' => 200, 'info'   => 'Successfully received data',), 200 );

}






/**
 * Convert all images to jpeg format. Compress the images to width: 1000px before encoding (or ensure that all images are <3MB). Encode the compressed images to base64 encoding. Do not include the MIME at the beginning of this string.
 */
function compress_resize_encode_images($image_fields,$order_id) {
    
    $processed_images = [];

    // Get the upload directory
    $upload_dir = wp_upload_dir();
    $base_dir = trailingslashit($upload_dir['basedir']);

    foreach ($image_fields as $field => $img_path) {
        if (empty($img_path)) {
           // wc_add_notice(sprintf(__('Missing file for %s.', 'sosothin'), $field), 'error');
            continue;
        }

        $file_path = $base_dir . sanitize_file_name($img_path);

        if (!file_exists($file_path)) {
            //wc_add_notice(sprintf(__('File not found for %s.', 'sosothin'), $field), 'error');
            add_custom_order_note( $order_id, '(System message) : '.sprintf(__('File not found for %s. This image has not been sent.', 'sosothin'), $field), true );
            continue;
        }

        // Process the image: Resize, compress, and convert to JPEG
        $image = imagecreatefromstring(file_get_contents($file_path));
        if (!$image) {
            //wc_add_notice(sprintf(__('Invalid image for %s.', 'sosothin'), $field), 'error');
            continue;
        }

        // Get original dimensions
        $orig_width = imagesx($image);
        $orig_height = imagesy($image);

        // Calculate new dimensions
        $new_width = min($orig_width, 1000);
        $new_height = ($orig_height / $orig_width) * $new_width;

        // Create a new image with the new dimensions
        $resized_image = imagecreatetruecolor($new_width, $new_height);
        imagecopyresampled($resized_image, $image, 0, 0, 0, 0, $new_width, $new_height, $orig_width, $orig_height);

        // Save the image as a JPEG
        $temp_file = sys_get_temp_dir() . '/' . uniqid() . '.jpg';
        imagejpeg($resized_image, $temp_file, 85); // Adjust quality (85) as needed
        imagedestroy($resized_image);
        imagedestroy($image);

        // Check the file size (<3MB)
        if (filesize($temp_file) > 3 * 1024 * 1024) {
            // wc_add_notice(sprintf(__('The uploaded image for %s exceeds 3MB after compression.', 'sosothin'), $field), 'error');
            add_custom_order_note( $order_id, '(System message) : '.sprintf(__('The uploaded image for %s exceeds 3MB after compression. Please reduce the file size and try uploading again.', 'sosothin'), $field), true );
            unlink($temp_file); // Clean up
            continue;
        }

        // Convert to Base64 without MIME type
        $base64_image = base64_encode(file_get_contents($temp_file));
        $processed_images[$field] = $base64_image;

        unlink($temp_file); // Clean up temp file

         // *** Remove the original uploaded file from wp-content/uploads ***
        if (file_exists($file_path)) {
            unlink($file_path);
        }
    }

    // Save or process $processed_images as needed (e.g., store in database or session)
   /* if (!empty($processed_images)) {
        WC()->session->set('uploaded_images_base64', $processed_images);
    }*/
    return $processed_images;
}



/**
 * Custom customer order notes
 */
function add_custom_order_note( $order_id, $note, $public = false ) {
    global $wpdb;

    $customer_note = $public ? 1 : 0; // 1 = Public (Visible in My Account), 0 = Private

    // Insert the order note into the comments table
    $wpdb->insert(
        $wpdb->prefix . 'comments',
        array(
            'comment_post_ID'      => $order_id,
            'comment_author'       => 'WooCommerce',
            'comment_author_email' => '',
            'comment_author_url'   => '',
            'comment_content'      => $note,
            'comment_agent'        => 'WooCommerce',
            'comment_type'         => 'order_note',
            'comment_parent'       => 0,
            'user_id'              => 0,
            'comment_approved'     => 1,
            'comment_date'         => current_time( 'mysql' ),
            'comment_date_gmt'     => current_time( 'mysql', 1 ),
        ),
        array('%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s')
    );

    $comment_id = $wpdb->insert_id;

    if ( $comment_id ) {
        // Insert metadata to mark the note as public or private
        $wpdb->insert(
            $wpdb->prefix . 'commentmeta',
            array(
                'comment_id' => $comment_id,
                'meta_key'   => 'is_customer_note',
                'meta_value' => $customer_note
            ),
            array('%d', '%s', '%d')
        );
    }

    return $comment_id; // Return the comment ID if needed
}


/**
 * chat doctor - patient webhook
 */
function handle_doctor_chat_webhook($params) {    

    if (!isset($params['masterId'], $params['event'], $params['content'])) {
        return new WP_REST_Response( array('status' => 400, 'error'   => 'Missing parameters',), 200 );        
    }

    $orders = wc_get_orders([
        'limit' => 1,
        'meta_key' => 'api_masterId',
        'meta_value' => sanitize_text_field($params['masterId']),
    ]);

    if (empty($orders)) {       
        return new WP_REST_Response( array('status' => 400, 'error'   => 'masterId does not exist',), 200 );
    }

    $order = $orders[0];
    /*$chat = $order->get_meta('doctor_chat') ?: [];
    $chat[] = [
        'sender' => 'doctor', // or 'customer'
        'message' => sanitize_textarea_field($params['content']),
        'timestamp' => current_time('mysql'),
    ];

    $order->update_meta_data('doctor_chat', $chat);
    $order->save();*/
    $message = sprintf( __( '(Beluga Doctor message) :  %s <div class="hide-on-front"><hr><p style="font-size:13px;">Send a message to the doctor via the <a href="%s">order details page.</a></p></div>', 'sosothin' ), sanitize_textarea_field($params['content']),$order->get_view_order_url() );
    $order->add_order_note($message,true );

    return new WP_REST_Response( array('status' => 200, 'info'   => 'Successfully received message',), 200 );
}


function render_customer_chat_form($order_id) {
    ?>
    <form method="post" enctype="multipart/form-data" class="doctor-chat-form">
        <h5>Send a message or image to the doctor</h5>
        <input type="hidden" name="doctor_chat_order_id" value="<?php echo esc_attr($order_id); ?>">
        <label class="label-img-on"><input type="checkbox" name="enable_img_sending" id="doctor-chat-img-on" value="0" class="input-checkbox fme-ccfw_class_main" ischanged="false"> Check if you would like to send an image. (jpg, jpeg, png)</label>
        <textarea name="doctor_chat_message" required placeholder="Your message to the doctor"></textarea>
        <label for="chat-image" class="label-chat-image" style="display:none;">Please choose image:</label>
        <input id="chat-image" type="file" name="chat_image" accept=".jpg,.jpeg,.png" style="display:none;">
        <input id="doctor-chat-image" type="hidden" name="doctor_chat_image" value="">
        <?php wp_nonce_field( 'doctor_chat_' . $order_id , 'doctor_chat_nonce' ) ?>
        <button class="bricks-button bricks-background-primary" type="submit">Send</button>
    </form>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const checkbox = document.getElementById('doctor-chat-img-on');
            const textarea = document.querySelector('textarea[name="doctor_chat_message"]');
            const fileInput = document.getElementById('chat-image');
            const docChatImage = document.getElementById('doctor-chat-image');
            const fileLabel = document.querySelector('label.label-chat-image');

            checkbox.addEventListener('change', function () {
                const isChecked = checkbox.checked;

                // Toggle file input and label
                fileInput.style.display = isChecked ? 'block' : 'none';
                fileLabel.style.display = isChecked ? 'block' : 'none';

                // Toggle textarea
                textarea.style.display = isChecked ? 'none' : 'block';

                // Required attributes
                if (isChecked) {
                    fileInput.setAttribute('required', 'required');
                    textarea.removeAttribute('required');
                } else {
                    fileInput.removeAttribute('required');
                    textarea.setAttribute('required', 'required');
                }
            });

             fileInput.addEventListener('change', function () {
                if (fileInput.files.length > 0) {
                    docChatImage.value = fileInput.files[0].name;
                } else {
                    docChatImage.value = '';
                }
            });
        });
</script>

    <?php
}



/**
 * Send form data do doctor
 */
add_action('init', function () {     
    if ( !empty($_POST['doctor_chat_order_id']) && (!empty($_POST['doctor_chat_message']) || !empty($_POST['doctor_chat_image'])) ) {
        $order_id = absint($_POST['doctor_chat_order_id']);

        // 1) CSRF protection – nonce
        if ( empty($_POST['doctor_chat_nonce']) || 
             ! wp_verify_nonce( $_POST['doctor_chat_nonce'], 'doctor_chat_' . $order_id ) ) {
            wc_add_notice(__('Security check failed.', 'sosothin'), 'error');
            return;
        }

        // 2) User must be logged in
        if ( ! is_user_logged_in() ) {
            wc_add_notice(__('You must be logged in to send a message.', 'sosothin'), 'error');
            return;
        }

        // 3) Check whether order exists
        $order = wc_get_order($order_id);
        if ( ! $order ) {
            wc_add_notice(__('Order not found.', 'sosothin'), 'error');
            return;
        }

        // 4) Check whether the order belongs to user
        $current_user_id = get_current_user_id();
        if ( (int) $order->get_user_id() !== (int) $current_user_id ) {
            wc_add_notice(__('You cannot send messages for this order.', 'sosothin'), 'error');
            return;
        }
        

       if (!empty($_FILES['chat_image']['name'])) {
            require_once ABSPATH . 'wp-admin/includes/file.php';

            $uploaded_file = $_FILES['chat_image'];
           
           //  Check valid file types
            $allowed_mimes = array(
                'jpg|jpeg' => 'image/jpeg',
                'png'      => 'image/png',
            );

            $wp_filetype = wp_check_filetype( $uploaded_file['name'], $allowed_mimes );

            if ( empty( $wp_filetype['ext'] ) || empty( $wp_filetype['type'] ) ) {
                wc_add_notice( __( 'Invalid file type. Only JPG, JPEG and PNG files are allowed.', 'sosothin' ), 'error' );
                return;
            }

            // Get the upload root directory
            $upload_dir = wp_upload_dir();
            $uploads_path = trailingslashit($upload_dir['basedir']); // wp-content/uploads/
            $filename = sanitize_file_name($uploaded_file['name']);
            $target_file_path = $uploads_path . $filename;

            // Move uploaded file to uploads root
            if (move_uploaded_file($uploaded_file['tmp_name'], $target_file_path)) {
                // Set just the filename (not full path) to be used by compress_resize_encode_images
                $_POST['doctor_chat_image'] = $filename;
            } else {
                wc_add_notice(__('Failed to upload image.', 'sosothin'), 'error');
            }
        }

        $encoded_chat_image = !empty($_POST['doctor_chat_image']) ? compress_resize_encode_images(['doctor_chat_image' => $_POST['doctor_chat_image']],$order_id)['doctor_chat_image'] : '';
        $message =  !empty($_POST['doctor_chat_message']) ? sanitize_textarea_field($_POST['doctor_chat_message']) : '';
        
        $order = wc_get_order($order_id);
        
        $entry = [
            'sender' => 'customer',
            'message' => $message,
            'timestamp' => current_time('mysql'),
            'image'  => $encoded_chat_image,
            'image_name' => !empty($_POST['doctor_chat_image']) ? $_POST['doctor_chat_image'] : ''
        ];

        
        // Send to doctor via API        
        send_chat_to_doctor_api($order, $entry);

        //wp_safe_redirect(wc_get_account_endpoint_url('doctor-chat'));
        //exit;
    }
});

function send_chat_to_doctor_api($order, $entry) {
    
    /*$user = wp_get_current_user();    
    $first_name = $user->first_name ?: $user->user_firstname;
    $last_name = $user->last_name ?: $user->user_lastname;*/

    $first_name = $order->get_billing_first_name();
    $last_name = $order->get_billing_last_name();
    $content = empty($entry['image']) ? $entry['message'] : $entry['image'];
    $master_id = $order->get_meta('api_masterId') ?: '';

    $chat_args = [
        'firstName' => $first_name,
        'lastName' => $last_name,
        'content' => $content,
        'isMedia' => !empty($entry['image']),
        'masterId' => $master_id,
    ];    
  //print_r($chat_args);
    $response = wp_remote_post(get_api_url().'/external/receiveChat', 
         array(
          'method' => 'POST',
          'httpversion' => '1.0',
          'headers' => array(
           'Authorization' => 'Bearer '.get_api_token(),
            'Content-Type' => 'application/json'),
          'body' => json_encode($chat_args, JSON_UNESCAPED_SLASHES)
           )
    );
    //write_log_sst($response); 

    // Handle API response
    if (is_wp_error($response)) {
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);
        $error_message = 'There was an error connecting to the Health provider service. Please try again. ('.$response_data['error'].')';        
    } else {
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);

        if ($response_code !== 200 || $response_data['status'] !== 200) {
            $error_message = sprintf( __( 'Your message has not been sent. (%s)', 'sosothin' ), $response_data['info'] );
        }
    }
    if (!empty($error_message)) {
        write_log_sst($error_message,'beluga-log');
        wc_add_notice($error_message, 'error');
    }
    else {
       //wc_add_notice( 'Your message has been sent susccessfully!', 'success' );
        wc_add_notice(sprintf(__('Your %s has been sent susccessfully!', 'sosothin'),!empty($entry['image']) ? 'image '.$entry['image_name'].' ' : 'message'), 'success');
        if( empty($entry['image']) && !empty($entry['message']) ) {  
           /* $chat = $order->get_meta('doctor_chat') ?: [];      
            $chat[] = $entry;
            $order->update_meta_data('doctor_chat', $chat);
            $order->save();*/
            add_custom_order_note( $order->get_id(), sprintf( __( '(Patient message to Doctor) :  %s', 'sosothin' ), $entry['message'] ), true );  
        }
        elseif( !empty($entry['image']) ) {
            add_custom_order_note( $order->get_id(), sprintf( __( 'Your image %s has been sent susccessfully!', 'sosothin' ), $entry['image_name'] ,$entry['message'] ), true );
        }
    }
}


/**
 * Validate ZIP/postcode field and firstname and lastname
 */
add_action('woocommerce_checkout_process', 'validate_zip_code');
function validate_zip_code() {
    if (isset($_POST['billing_postcode'])) {
        $zip = sanitize_text_field($_POST['billing_postcode']);
        if (!preg_match('/^\d{5}$/', $zip)) {
          wc_add_notice( '<a href="#billing_postcode_field">' . __('ZIP code must be exactly 5 digits.', 'woocommerce') . '</a>',  'error' );

        }
    }

    if ( ( isset($_POST['billing_first_name']) && strlen( $_POST['billing_first_name'] ) > 100 ) || ( isset($_POST['billing_last_name']) && strlen( $_POST['billing_first_name'] ) > 100 ) ) {       
         wc_add_notice( '<a href="#billing_first_name_field">' . __('FirstName and LastName must not exceed 100 characters.', 'woocommerce') . '</a>',  'error' );
    }

    //billing email must match your account email
    /*if (is_user_logged_in()) {
        $user = wp_get_current_user();
        $billing_email = sanitize_email($_POST['billing_email']);

        if ($billing_email !== $user->user_email) {
            wc_add_notice(__('Your billing email must match your account email.', 'woocommerce'), 'error');
        }
    }*/
}




   /* Add a custom action 'create beluga visit' to order actions select box on edit order page
   *
   * @param array $actions order actions array to display
   * @return array - updated actions
   */
  add_action( 'woocommerce_order_actions', 'wc_add_order_meta_box_action' );
  function wc_add_order_meta_box_action( $actions ) {
      global $theorder;        

      // add "Create Beluga Visit" custom action
      if ( in_array($theorder->get_status(), ['completed','processing']) && !empty( $theorder->get_meta('api_payload_data')) && empty( $theorder->get_meta('api_masterId')) ) 
      $actions['wc_create_beluga_visit'] = __( 'Create Beluga Visit', 'sosothin' );      
      return $actions;
  }
  
  /**
   * Create Custom Beluta Visit from the edit order page
   *
   * @param \WC_Order $order
   */
  add_action( 'woocommerce_order_action_wc_create_beluga_visit', 'wc_process_order_meta_box_action' );
  function wc_process_order_meta_box_action( $order ) {
    $error_message = '';
    $order_id = $order->get_id();
    //write_log_sst('START wc_process_order_meta_box_action', 'beluga-log');

    $payloadData = unserialize($order->get_meta('api_payload_data'));
    //write_log_sst('Payload prepared', 'beluga-log');

    $response = wp_remote_post( get_api_url().'/visit/createNoPayPhotos', 
        array(
          'method' => 'POST',
          'httpversion' => '1.0',
          'timeout' => 20,
          'headers' => array(
           'Authorization' => 'Bearer '.get_api_token(),
            'Content-Type' => 'application/json'),
          'body' => json_encode($payloadData, JSON_UNESCAPED_SLASHES)
           )
         );

   //write_log_sst('Response received', 'beluga-log');

    if (is_wp_error($response)) {
        $error_message = $response->get_error_message();
        $error_message = 'There was an error connecting to the Health provider service. Patient visit is NOT CREATED. Error message: '.$error_message.''; 
    } else {
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        //write_log_sst('Response code: '.$response_code, 'beluga-log');
       // write_log_sst('Response body: '.$response_body, 'beluga-log');

        $response_data = json_decode($response_body, true);
        if ( $response_code !== 200 || empty($response_data) ||  $response_data['status'] !== 200 ||  !isset($response_data['data']['masterId'], $response_data['data']['visitId'])  ) {
            $error_message = 'Patient visit is NOT CREATED. Error message: '.$response_data['error'].'';
        }
    }

    if (!empty($error_message)) {
        //write_log_sst('ERROR: '.$error_message, 'beluga-log');
        $order->update_meta_data('api_response_visit_info', $error_message);
        $order->save();
        add_custom_order_note($order_id, '(Healthcare Provider) : '.$error_message, true);

        
        //wp_die($error_message, 'Beluga API Error', array('response' => 200));
        wp_safe_redirect( admin_url( 'post.php?post=' . $order_id . '&action=edit&beluga_error=' . urlencode($error_message) ) );
        exit;
    }
     
    else {

        // If API is successful, store masterId,visitId,responseInfo 
        
        $response_visit_info  = strtoupper($response_data['info']).'. Our doctor will review your submitted information shortly, and you will be notified about the status of your visit';
        $order->update_meta_data('api_masterId', $response_data['data']['masterId'] );
        $order->update_meta_data('api_visitId', $response_data['data']['visitId']);        
        $order->update_meta_data('api_response_visit_info', $response_visit_info );                  
        $order->save(); // Ensure data is saved
        //add_custom_order_note( $order_id, '(Healthcare Provider) : '.$response_visit_info, true ); 
        $order->add_order_note( '(Healthcare Provider) : '.$response_visit_info, true ); 
        write_log_sst('Order: '.$order_id.' - '.strtoupper($response_data['info']),'beluga-log'); 
        
        
        
               
        
         //  Compres, resize and send images to the Beluga api   
        $image_fields = $order->get_meta('api_image_fields') ;
        $images_base64_codes = $image_fields ? compress_resize_encode_images($image_fields,$order_id) : array();
        //write_log_sst($images_base64_codes);
        
         if( empty($images_base64_codes) ) { 
             wp_safe_redirect( admin_url( 'post.php?post=' . $order_id . '&action=edit&beluga_created=1' ) );
             exit; 
         
         } //stop executing the following code if there is no images

        $args_imgs = [];
        foreach ($images_base64_codes as $base64_code) {
            $args_imgs[] = ["mime" => "image/jpeg","data" => "".$base64_code.""];
        }

        $args_photos = [
            "visitId" => "".$response_data['data']['masterId']."",
            "images" =>  $args_imgs
        ] ;

        $response2 = wp_remote_post( get_api_url().'/external/receivePhotos', array(
          'method' => 'POST',
          'httpversion' => '1.0',
          'headers' => array(
           'Authorization' => 'Bearer '.get_api_token(),
            'Content-Type' => 'application/json'),
          'body' => json_encode($args_photos, JSON_UNESCAPED_SLASHES)
           )
         );

        //write_log_sst($response2,'beluga-log');
        
        if (is_wp_error($response2)) {
            $error_message2 = $response2->get_error_message();
            $error_message2 = '(Healthcare Provider) : ERROR SENDING IMAGES. Please try again.  Error message: '.$error_message2.''; 
            
            write_log_sst($error_message2,'beluga-log');
            add_custom_order_note( $order_id, $error_message2, true ); 
            $order->update_meta_data('api_response_images_info', 'ERROR SENDING IMAGES. Please try again.  Error message: '.$response2->get_error_message().'');                  
            $order->save(); 
        
        } else {        
            $response_body2 = wp_remote_retrieve_body($response2);
            $response_data2 = json_decode($response_body2, true);
            $submited_image_fields = array_map(function($item) {   
                return ucwords(str_replace('_', ' ', $item));
            }, array_keys($image_fields));
            $response_info_msg = strtoupper($response_data2['info']).' ('.implode(', ',$submited_image_fields ).')';
            write_log_sst($response_info_msg,'beluga-log');
            $order->update_meta_data('api_response_images_info', $response_info_msg );                  
            $order->save();          
           // add_order_note( '(Healthcare Provider) : '.$response_info_msg, true ); 
            add_custom_order_note( $order_id, '(Healthcare Provider) : '.$response_info_msg, true ); 
        }

        wp_safe_redirect( admin_url( 'post.php?post=' . $order_id . '&action=edit&beluga_created=1' ) );
        exit;
    }
      
  }


/**
 * Text of a checkout question or consent as the patient sees it, for the Beluga payload.
 */
function sst_question_text($field_name) {
    global $wpdb;
    $html = (string) $wpdb->get_var($wpdb->prepare('SELECT field_label FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_name = %s', $field_name));
    $html = str_replace(['</li>', '</p>', '</ul>', '<br>'], ['; ', ' ', ' ', ' '], $html);
    return trim(preg_replace(['/\s+/u', '/;\s*$/'], [' ', ''], html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
}

/**
   * Read multiselect fields from Conditional Checkout Fields for WooCommerce
   *
   * @param \WC_Order $order
   */
function ccfw_read_multiselect($base_field_name) {

    // Try all options
    $candidates = [
        $base_field_name,
        $base_field_name . '[]',
        'multiple_' . $base_field_name,
        'multiple_' . $base_field_name . '_savedVal',
    ];

    // 1) JSON various data
    foreach ($candidates as $key) {
        if (!empty($_POST[$key]) && is_string($_POST[$key])) {
            $raw = wp_unslash($_POST[$key]);
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $keys = [];
                foreach ($decoded as $item) {
                    if (!empty($item['key']) && $item['key'] !== '0') {
                        $keys[] = sanitize_text_field((string)$item['key']);
                    }
                }
                if ($keys) return $keys;
            }
        }
    }

    // 2) array variants (name="field[]")
    if (!empty($_POST[$base_field_name]) && is_array($_POST[$base_field_name])) {
        return array_values(array_filter(array_map('sanitize_text_field', wp_unslash($_POST[$base_field_name]))));
    }

    // 3) scalar fallback
    if (!empty($_POST[$base_field_name]) && is_string($_POST[$base_field_name])) {
        return [ sanitize_text_field(wp_unslash($_POST[$base_field_name])) ];
    }

    return [];
}


add_action( 'admin_notices', function() {
    if ( isset($_GET['beluga_error']) ) {
        echo '<div class="notice notice-error is-dismissible"><p><strong>Beluga Visit Error:</strong> ' . esc_html($_GET['beluga_error']) . '</p></div>';
    }
    if ( isset($_GET['beluga_created']) ) {
        echo '<div class="notice notice-success is-dismissible"><p><strong>Beluga Visit Created Successfully</strong></p></div>';
    }
});




/**
   * Sending reorder follow-up emails
   *
   * @param array $args
   */
add_action('send_reorder_email', function($args) {
    $user_id = $args['user_id'];
    $treatment = $args['treatment'];
    $product_id = $args['product_id'];
    $variation_id = $args['variation_id'] ?? 0;    
    $treatment_med_id = $args['med_id'];    
    $favorite_name = $args['favorite_name'];
    $started_at = $args['started_at'] ?? null;

    // use variation_id if exist, otherwise fallback to product_id
    $cart_id = $variation_id ?: $product_id;


    $user = get_user_by('id', $user_id);
    if (!$user) return;
    if (empty($treatment)) return;
    
    $billing_email = get_user_meta($user_id, 'billing_email', true);
    $recipient = !empty($billing_email) ? $billing_email : $user->user_email ;   
    $label = '';
    //$product_url = $product_id ? get_permalink($product_id) : home_url(); 
    $product_url = wc_get_checkout_url() . '?add-to-cart=' . $cart_id;   
    $first_name = $user->first_name ?: get_user_meta($user_id, 'first_name', true) ?: $user->display_name;
    $days_passed = $started_at ? floor((time() - $started_at) / (60 * 60 * 24)) : 30 ;
    $days_text = $days_passed == 1 ? 'day' : 'days';
    $days_passed_text = $days_passed . ' ' . $days_text;
    
      
    switch ($treatment) {
        case 'glp-1':
            $label = 'GLP-1'; 
            break;
        case 'hairloss':
            $label = 'Hair Loss'; 
            break;
        case 'antiaging':
            $label = 'Anti-Aging';
            break;
        case 'acne':
            $label = 'Acne'; 
            break; 
    }   
  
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

});