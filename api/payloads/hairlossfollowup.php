<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );


    
    $product_name = '';
    $med_id =  '';    
    $product_med_str = '';
    $product_med_qty =  '';
    $product_med_ref = '';         
    $visit_type =  '';
    $pharmacy_id = '';

    $hairloss_order = false;

    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

        if( isset($item['product_id']) && has_term( 'hairloss', 'product_cat', $item['product_id'] ) ) {

            $hairloss_order = true;             

            $product_id = $item->get_variation_id() ?: $item->get_product_id();
            $hairloss_product    = wc_get_product( $product_id );

            if ( ! $hairloss_product ) {
                continue;
            }

            $meta_id     = $hairloss_product->is_type('variation') ? $hairloss_product->get_parent_id() : $hairloss_product->get_id();
            $pharmacy_id = get_post_meta( $meta_id, 'medicine_pharmacy_id', true ); 
            $visit_type = 'hairlossfollowup';
    
            $product_med_ref = get_post_meta( $product_id, 'medicine_refills', true );
            $product_name = !empty( get_post_meta( $product_id, 'medicine_favname', true ) ) ? get_post_meta( $product_id, 'medicine_favname', true )  : $hairloss_product->get_name() ;
            $med_id =  $hairloss_product->get_sku();    
            $product_med_str = get_post_meta( $product_id, 'medicine_strength', true );
            $product_med_qty =  get_post_meta( $product_id, 'medicine_quantity', true );

                  
            break;
        }        

    }

    //if a hairloss product is not in the order, then do not continue executing the following code
    if( !$hairloss_order ) return; 
    

    
    

    $args1 = [
            "formObj" => [
                "consentsSigned"=> true,
                "firstName"=> isset($posted_data['billing_first_name']) ? sanitize_text_field($posted_data['billing_first_name']) : '',
                "lastName"=> isset($posted_data['billing_last_name']) ? sanitize_text_field($posted_data['billing_last_name']) : '',
                "dob" => isset($posted_data['billing_birthdate']) ? date('m/d/Y', strtotime($posted_data['billing_birthdate'])) : '',
                "phone" =>  isset($posted_data['billing_phone']) ? sanitize_text_field($posted_data['billing_phone']) : '',
                "email" =>  isset($posted_data['billing_email']) ? sanitize_email($posted_data['billing_email']) : '',
                "address" => isset($posted_data['billing_address_1']) ? sanitize_text_field($posted_data['billing_address_1']) : '',
                "city" => isset($posted_data['billing_city']) ? sanitize_text_field($posted_data['billing_city']) : '',
                "state" =>  isset($posted_data['billing_state']) ? sanitize_text_field($posted_data['billing_state']) : '',
                "zip" => isset($posted_data['billing_postcode']) ? sanitize_text_field($posted_data['billing_postcode']) : '',
                "sex" => isset($posted_data['sex']) ? $posted_data['sex'] : '',
                "selfReportedMeds" => isset($posted_data['current_medications_list_dosages']) ? sanitize_text_field($posted_data['current_medications_list_dosages']) : '',
                "allergies" => isset($posted_data['current_allergies_list']) ? sanitize_text_field($posted_data['current_allergies_list']) : '',
                "medicalConditions" => isset($posted_data['current_medical_conditions']) ? sanitize_text_field($posted_data['current_medical_conditions']) : '',                 
                "patientPreference" => [
                    [                        
                        "name" => $product_name ?: 'N/A',
                        "strength" => $product_med_str ?: 'N/A',
                        "quantity" => $product_med_qty ?: 'N/A',
                        "refills" => $product_med_ref ?: '0',
                        "medId" => $med_id ?: 'N/A'
                    ]
                ],                         
            ],
            /*"masterId" => "".$order_id."",*/
            "masterId" => "".uniqid($order_id.'_SST')."",
            "company" => 'soSoThin',
            "pharmacyId" => $pharmacy_id,
            "visitType" => $visit_type
    ];

    $i = 1;
    

    $args1["formObj"]["Q".$i] = "What is your height in feet and inches?";
    $args1["formObj"]["A".$i++] = isset($posted_data['feet']) && isset($posted_data['inches']) ? sanitize_text_field($posted_data['feet'])." ' ".sanitize_text_field($posted_data['inches']) : '';

    $args1["formObj"]["Q".$i] = "What is your weight in pounds?";
    $args1["formObj"]["A".$i++] = isset($posted_data['pounds']) ? sanitize_text_field($posted_data['pounds']) : '';

    $args1["formObj"]["Q".$i] = "Have there been any health changes, medication changes, ED visits, surgeries, or hospitalizations since your last check-in? POSSIBLE ANSWERS: Yes; No;";
    $args1["formObj"]["A".$i++] = isset($posted_data['any_health_changes_glp1_followup']) ? sanitize_text_field($posted_data['any_health_changes_glp1_followup']) : '';

    if($posted_data['any_health_changes_glp1_followup'] == 'Yes') {
        $args1["formObj"]["Q".$i] = "Please tell us more about the changes in your health.";
        $args1["formObj"]["A".$i++] = isset($posted_data['more_about_health_changes_glp1_followup']) ? $posted_data['more_about_health_changes_glp1_followup'] : 'N/A';
     }

     $args1["formObj"]["Q".$i] = "How are you doing on the current medication?? POSSIBLE ANSWERS: Well; Not well;";
        $args1["formObj"]["A".$i++] = isset($posted_data['doing_on_current_med_followup']) ? sanitize_text_field($posted_data['doing_on_current_med_followup']) : '';

    if($posted_data['doing_on_current_med_followup'] == 'Not well') {
        $args1["formObj"]["Q".$i] = "Please tell us more about what you are experiencing.";
        $args1["formObj"]["A".$i++] = isset($posted_data['experiencing_current_med_followup']) ? $posted_data['experiencing_current_med_followup'] : 'N/A';
     }

    $args1["formObj"]["Q".$i] = "Have you experienced side effects from your current medication? POSSIBLE ANSWERS: Yes; No;";
        $args1["formObj"]["A".$i++] = isset($posted_data['side_effects_experience_followup']) ? sanitize_text_field($posted_data['side_effects_experience_followup']) : '';

    if($posted_data['side_effects_experience_followup'] == 'Yes') {
        $args1["formObj"]["Q".$i] = "Please describe the side effects that you've experienced.";
        $args1["formObj"]["A".$i++] = isset($posted_data['describe_side_effects_followup']) ? $posted_data['describe_side_effects_followup'] : 'N/A';
     }     
    

    $args1["formObj"]["Q".$i] = "What other information or questions do you have for the doctor?";
    $args1["formObj"]["A".$i++] = !empty(trim($posted_data['other_info_questions'])) ? sanitize_text_field($posted_data['other_info_questions']) : 'None';

    $args1["formObj"]["Q".$i] = "Consent (Hair Loss Treatment): Purpose of Treatment:To address hair loss in both men and women through various medical interventions aimed at slowing hair loss, promoting new hair growth, and improving hair density and appearance.Potential Benefits: Slowing down the progression of hair loss,Stimulating new hair growth,Enhancing the thickness and appearance of existing hair,Improving self-esteem and quality of life.Contraindications:Certain treatments may not be suitable for individuals with: Specific medical conditions (e.g., liver disease, kidney disease, hormonal imbalances),Allergies to medications or their components,Pregnancy or breastfeeding,Scalp conditions such as dermatitis or psoriasisPotential Risks and Side Effects: Scalp irritation, itching, or dryness,Hormonal changes,Unwanted hair growth in unintended areas,Electrolyte imbalances,Mood changes or depression,Allergic reactions,Changes in blood pressure or heart rate,Decreased libido and/or erectile dysfunction in men.Monitoring and Follow-Up: Regular monitoring is recommended to assess effectiveness and detect any side effects. This may include physical examinations and laboratory tests as deemed necessary by your healthcare provider. Inform your provider of any adverse reactions or concerns.Alternative Treatments: Hair transplant surgery,Low-level laser therapy,Platelet-rich plasma (PRP) therapy,Lifestyle adjustments and acceptance of hair loss.Consent for Other Treatments: By signing this consent form, you agree to the use of medications or treatments as recommended by your healthcare provider for the management of hair loss. All treatments, including those not specifically mentioned above, will be discussed with you, including their potential benefits and risks.Patient Responsibilities: Use treatments exactly as prescribed,Report any side effects promptly,Keep all follow-up appointments,Inform your provider of any changes in your health status or medications.By selecting below, you understand the potential risks and benefits of using enclomiphene and the off-label nature of this treatment. You agree to follow the monitoring plan and inform your healthcare provider of any side effects or concerns. POSSIBLE ANSWERS: I have read and understand the information and wish to proceed; I have read the above information and do NOT wish to proceed.";
    $args1["formObj"]["A".$i++] = "I have read and understand the information and wish to proceed";

    
        

      //store payload Data and image fields in order meta        
        $order->update_meta_data('api_payload_data', serialize($args1));          
        $order->save();

        write_log_sst($args1, 'beluga-log');         

         