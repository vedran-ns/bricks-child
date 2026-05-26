<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );


    
    $product_name = '';
    $med_id =  '';    
    $product_med_str = '';
    $product_med_qty =  '';
    $product_med_ref = '';         
    $visit_type =  '';
    $pharmacy_id = '';

    $acne_order = false;

    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

        if( isset($item['product_id']) && has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
            $acne_order = true;            

            $product_id = $item->get_variation_id() ?: $item->get_product_id();
            $acne_product    = wc_get_product( $product_id );

            if ( ! $acne_product ) {
                continue;
            }

            $meta_id     = $acne_product->is_type('variation') ? $acne_product->get_parent_id() : $acne_product->get_id();
            $pharmacy_id = get_post_meta( $meta_id, 'medicine_pharmacy_id', true ); 
            $visit_type = get_post_meta( $meta_id, 'medicine_visit_type', true );
    
            $product_med_ref = get_post_meta( $product_id, 'medicine_refills', true );
            $product_name = !empty( get_post_meta( $product_id, 'medicine_favname', true ) ) ? get_post_meta( $product_id, 'medicine_favname', true )  : $acne_product->get_name() ;
            $med_id =  $acne_product->get_sku();    
            $product_med_str = get_post_meta( $product_id, 'medicine_strength', true );
            $product_med_qty =  get_post_meta( $product_id, 'medicine_quantity', true );

            /*$acne_product = wc_get_product( $item['product_id'] );
            $pharmacy_id = $acne_product->get_attribute('pa_pharmacy-id');
            $visit_type = $acne_product->get_attribute('pa_visit-type'); 
            $product_med_ref = $acne_product->get_attribute('pa_refills');
            $product_name = !empty($acne_product->get_attribute('pa_medicine-full-name')) ? $acne_product->get_attribute('pa_medicine-full-name')  : $acne_product->get_name() ;
            $med_id =  $acne_product->get_sku();    
            $product_med_str = $acne_product->get_attribute('pa_strength');
            $product_med_qty =  $acne_product->get_attribute('pa_quantity'); */           
            break;
        }        

    }

    //if a acne product is not in the order, then do not continue executing the following code
    if( !$acne_order ) return;


    $primarily_experience_acne_string = "";
    $primarily_experience_acne_array = ccfw_read_multiselect('primarily_experience_acne'); 
    if ( ! empty( $primarily_experience_acne_array ) ) {
        $primarily_experience_acne_string = implode(";", $primarily_experience_acne_array);

        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $primarily_experience_acne_array );

        // merge to the one multiline string
        $primarily_experience_acne_string = implode(",\n", $bullets);*/

    } else {
        $primarily_experience_acne_string = 'Other';
    }
    
    

    $triggers_worsen_acne_string = "";
    $triggers_worsen_acne_array = ccfw_read_multiselect('triggers_worsen_acne'); 
    if ( ! empty( $triggers_worsen_acne_array ) ) {
        $triggers_worsen_acne_string = implode(";", $triggers_worsen_acne_array);


        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $triggers_worsen_acne_array );

        // merge to the one multiline string
        $triggers_worsen_acne_string = implode(",\n", $bullets);*/

    } else {
        $triggers_worsen_acne_string = 'Other';
    }


    $used_treatments_acne_string = "";
    $used_treatments_acne_array = ccfw_read_multiselect('used_treatments_acne'); 
    if ( ! empty( $used_treatments_acne_array ) ) {
        $used_treatments_acne_string = implode(";", $used_treatments_acne_array);

        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $used_treatments_acne_array );

        // merge to the one multiline string
        $used_treatments_acne_string = implode(",\n", $bullets);*/

    } else {
        $used_treatments_acne_string = 'Other';
    }


    $history_following_conditions_acne_string = "";
    $history_following_conditions_acne_array = ccfw_read_multiselect('history_following_conditions_acne'); 
    if ( ! empty( $history_following_conditions_acne_array ) ) {
        $history_following_conditions_acne_string = implode(";", $history_following_conditions_acne_array);

        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $history_following_conditions_acne_array );

        // merge to the one multiline string
        $history_following_conditions_acne_string = implode(",\n", $bullets);*/

    } else {
        $history_following_conditions_acne_string = 'None of the above';
    }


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
    //$args1["formObj"]["Q".$i] = "What was your sex assigned at birth? POSSIBLE ANSWERS: Male; Female;";
    //$args1["formObj"]["A".$i++] = isset($posted_data['sex']) ? $posted_data['sex'] : '';

    if($posted_data['sex'] == 'Female') {  
        $args1["formObj"]["Q".$i] = "Are you currently pregnant, breastfeeding or planning to become pregnant? POSSIBLE ANSWERS: Yes; No";
        $args1["formObj"]["A".$i++] = isset($posted_data['pregnant']) ? $posted_data['pregnant'] : '';

        $args1["formObj"]["Q".$i] = "Consent (pregnancy): Read the following for more information about this product and its potential side effects: I understand that the medication prescribed to me by my healthcare provider may not be safe to take during pregnancy. I acknowledge that taking this medication while pregnant could pose risks to my health and the health of a developing fetus. I agree to take necessary precautions to avoid becoming pregnant while using this medication, including the use of effective contraception methods. By selecting below, I confirm that I have read and understand the information provided above. I consent to proceed with the treatment under these conditions. POSSIBLE ANSWERS: I have read and understand the above information, I understand the risks and wish to proceed; I have read the information and do NOT wish to proceed;"; 
        $args1["formObj"]["A".$i++] = "I have read and understand the above information, I understand the risks and wish to proceed.";
    }
        

    $args1["formObj"]["Q".$i] = "How would you describe the severity of your acne? POSSIBLE ANSWERS: Mild;Moderate;Severe";
    $args1["formObj"]["A".$i++] =  isset($posted_data['describe_severity_acne']) ? $posted_data['describe_severity_acne'] : '';   

    $args1["formObj"]["Q".$i] = "Where do you primarily experience acne? (Check all that apply):  POSSIBLE ANSWERS: Face;Chest;Back;Shoulders;Other";
    $args1["formObj"]["A".$i++] = $primarily_experience_acne_string; 

    if( in_array('Other', $primarily_experience_acne_array) ) {
        $args1["formObj"]["Q".$i] = "Please describe the pattern of your outbreaks?";
        $args1["formObj"]["A".$i++] = isset($posted_data['describe_pattern_outbreak_acne']) ? $posted_data['describe_pattern_outbreak_acne'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "How long have you been experiencing acne? POSSIBLE ANSWERS: Less than 6 months;6-12 months;1-3 years;More than 3 years";
    $args1["formObj"]["A".$i++] =  isset($posted_data['how_long_experiencing_acne']) ? $posted_data['how_long_experiencing_acne'] : '';


    $args1["formObj"]["Q".$i] = "Have you noticed any triggers that worsen your acne? (Check all that apply):  POSSIBLE ANSWERS: Stress;Diet;Menstrual cycle;Skincare products;Weather changes;Other;I do not know of any triggers";
    $args1["formObj"]["A".$i++] = $triggers_worsen_acne_string; 

    if( in_array('Other', $triggers_worsen_acne_array) ) {
        $args1["formObj"]["Q".$i] = "Please tell us more about your triggers?";
        $args1["formObj"]["A".$i++] = isset($posted_data['tell_about_triggers_acne']) ? $posted_data['tell_about_triggers_acne'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "Have you treated your acne in the past? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['treated_in_past_acne']) ? $posted_data['treated_in_past_acne'] : '';

    if($posted_data['treated_in_past_acne'] == 'Yes') {

        $args1["formObj"]["Q".$i] = "Have you used any of the following acne treatments before? (Check all that apply):  POSSIBLE ANSWERS: Azelaic Acid;Kojic Acid;Spironolactone;Tretinoin;Triamcinolone;Other topical or oral acne treatments";
        $args1["formObj"]["A".$i++] = $used_treatments_acne_string; 

        if( in_array('Other topical or oral acne treatments', $used_treatments_acne_array) ) {
            $args1["formObj"]["Q".$i] = "Please tell us more about your previous treatment?";
            $args1["formObj"]["A".$i++] = isset($posted_data['tell_about_previous_treatment_acne']) ? $posted_data['tell_about_previous_treatment_acne'] : 'N/A';
        }

        $args1["formObj"]["Q".$i] = "Can you tell us more about which treatment was effective or ineffective for you?";
        $args1["formObj"]["A".$i++] = isset($posted_data['treatment_effective_ineffective_acne']) ? $posted_data['treatment_effective_ineffective_acne'] : 'N/A';

        $args1["formObj"]["Q".$i] = "Do you have any history of sensitivity or adverse reactions to acne treatments? POSSIBLE ANSWERS: Yes;No";
        $args1["formObj"]["A".$i++] = isset($posted_data['history_reactions_treatments_acne']) ? $posted_data['history_reactions_treatments_acne'] : '';

         if($posted_data['history_reactions_treatments_acne'] == 'Yes') {

            $args1["formObj"]["Q".$i] = "Please tell us more about which medication you had side effects to and tell us about what you experienced?";
            $args1["formObj"]["A".$i++] = isset($posted_data['tell_us_med_side_effects_acne']) ? $posted_data['tell_us_med_side_effects_acne'] : 'N/A';

         }

         $args1["formObj"]["Q".$i] = "Do you experience excessive dryness, peeling, or irritation when using topical treatments? POSSIBLE ANSWERS: Yes;No";
         $args1["formObj"]["A".$i++] = isset($posted_data['experience_dryness_peeling_acne']) ? $posted_data['experience_dryness_peeling_acne'] : '';

    }


    $args1["formObj"]["Q".$i] = "Do you have any active skin infections or open wounds in the areas of your outbreak? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['any_infections_wounds_acne']) ? $posted_data['any_infections_wounds_acne'] : '';


    $args1["formObj"]["Q".$i] = "Do you have a history of the following conditions? (Check all that apply):  POSSIBLE ANSWERS: Rosacea;Eczema;Psoriasis;Skin infections;Liver disease;Kidney disease;Hormonal disorders (e.g., polycystic ovary syndrome);Other;None of the above";
    $args1["formObj"]["A".$i++] = $history_following_conditions_acne_string; 

    if( in_array('Other', $history_following_conditions_acne_array) ) {
        $args1["formObj"]["Q".$i] = "Please tell us more about this condition";
        $args1["formObj"]["A".$i++] = isset($posted_data['tell_about_this_condition_acne']) ? $posted_data['tell_about_this_condition_acne'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "Do you have a history of hormonal imbalances or conditions related to hormone levels? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['history_hormonal_imbalances_acne']) ? $posted_data['history_hormonal_imbalances_acne'] : '';

     if($posted_data['history_hormonal_imbalances_acne'] == 'Yes') {

        $args1["formObj"]["Q".$i] = "Please tell us more about your hormonal imbalance.";
        $args1["formObj"]["A".$i++] = isset($posted_data['tell_us_about_hormonal_imbalance_acne']) ? $posted_data['tell_us_about_hormonal_imbalance_acne'] : 'N/A';

     }

    $args1["formObj"]["Q".$i] = "Do you smoke or use any tobacco products? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['smoke_any_tobacco_acne']) ? $posted_data['smoke_any_tobacco_acne'] : '';

    $args1["formObj"]["Q".$i] = "Do you consume more than 2 alcoholic beverages a day or more than 14 beverages per week? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['consume_alcoholic_beverages_acne']) ? $posted_data['consume_alcoholic_beverages_acne'] : '';

    $args1["formObj"]["Q".$i] = "Do you have any specific concerns or questions about this treatment or would you like to provide more information to the medical team? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['any_concerns_questions_acne']) ? $posted_data['any_concerns_questions_acne'] : '';

    if($posted_data['any_concerns_questions_acne'] == 'Yes') {

        $args1["formObj"]["Q".$i] = "Please tell us more about your concerns or questions";
        $args1["formObj"]["A".$i++] = isset($posted_data['tell_us_about_concerns_questions_acne']) ? $posted_data['tell_us_about_concerns_questions_acne'] : 'N/A';

    }


    $args1["formObj"]["Q".$i] = "Consent (Acne Treatment): Introduction. You have been diagnosed with acne, a common skin condition characterized by pimples, blackheads, whiteheads, and sometimes cysts or nodules on the face, neck, back, chest, and shoulders. Acne occurs when hair follicles become clogged with oil and dead skin cells. Factors such as hormones, bacteria, and genetics can contribute to its development.Purpose of TreatmentThe goal of your acne treatment is to reduce and manage symptoms, improve the appearance of your skin, prevent scarring, and enhance your overall quality of life. Treatment plans are personalized and may include topical medications, oral medications, lifestyle changes, or procedural therapies, depending on the severity and type of your acne. Treatment Options:  •Topical Medications: Applied directly to the skin to reduce inflammation, unclog pores, and decrease bacterial growth. These may include: -Retinoids, -Benzoyl peroxide, -Antibiotics, -Salicylic acid, -Azelaic acid, -Other including combination creams, •Oral Medications: Taken by mouth to address internal factors contributing to acne. These may include: -Antibiotics, -Hormonal therapies (e.g., birth control pills), -Isotretinoin (a vitamin A derivative), -Other oral medications. Potential Benefits: •Reduction of acne lesions and inflammation, •Improvement in skin texture and appearance, •Prevention of new acne formation, •Decreased risk of scarring, •Enhanced self-esteem and confidence. Potential Risks and Side Effects: While acne treatments are generally safe, possible risks and side effects may include: •Topical Medications: -Skin irritation, redness, dryness, or peeling, -Increased sensitivity to sunlight (photosensitivity), -Allergic reactions,  •Oral Medications: -Gastrointestinal upset (nausea, diarrhea), -Dizziness or headaches, -Increased sun sensitivity, -Changes in menstrual cycle (with hormonal therapies), -Mood changes or depression (with isotretinoin), -Elevated cholesterol or liver enzymes (with isotretinoin), -Birth defects if taken during pregnancy (isotretinoin and spironolactone is strictly contraindicated in pregnancy), -Development of antibiotic resistance. Patient Responsibilities: •Medical Disclosure: Inform your healthcare provider of any allergies, existing medical conditions, or medications and supplements you are currently taking. •Treatment Adherence: Follow the prescribed treatment regimen precisely as directed. •Appointments: Attend all scheduled follow-up appointments for monitoring and adjustments to your treatment plan. •Communication: Report any side effects, adverse reactions, or concerns to your healthcare provider promptly. •Lifestyle Modifications: Adopt recommended lifestyle changes, such as a balanced diet, regular exercise, stress management, and proper skin hygiene. •Sun Protection: Use sunscreen daily to protect your skin, especially when using treatments that increase sun sensitivity. •Avoid Skin Picking: Refrain from picking, squeezing, or popping acne lesions to prevent scarring and infection. Alternative Treatments: •Over-the-Counter Products: Non-prescription creams, cleansers, and spot treatments containing ingredients like benzoyl peroxide or salicylic acid. •Natural Remedies: Use of herbal or natural products (e.g., tea tree oil), though efficacy may vary. •No Treatment: Opting to not undergo treatment, understanding that acne may persist or worsen. Acknowledgment and Consent: By signing below, you acknowledge that: •You have been informed about your acne condition and the proposed treatment options. •You understand the potential benefits, risks, and side effects associated with the treatment. •You agree to inform your healthcare provider of any changes in your health or reactions to the treatment. •You consent to proceed with the recommended acne treatment plan, understanding that you can withdraw consent or discontinue treatment at any time.  POSSIBLE ANSWERS: I have read and understand the information and I wish to continue; I have read the above information and I do NOT wish to continue";
    $args1["formObj"]["A".$i++] = "I have read and understand the information and I wish to continue";    
    

    //write_log_sst($args1); 
      //wc_add_notice('Your order could not be processed. Please check your details and try again.', 'error');

    $image_fields = [];
        
    if(!empty($posted_data['id_photo_front'])) {
        $image_fields['id_photo_front'] = $posted_data['id_photo_front'];
    }        
    if(!empty($posted_data['id_photo_back'])) {
         $image_fields['id_photo_back'] = $posted_data['id_photo_back'];
    }
    if(!empty($posted_data['affected_area_image'])) {
        $image_fields['affected_area_image'] = $posted_data['affected_area_image'];
    } 
        

     //store payload Data and image fields in order meta        
    $order->update_meta_data('api_payload_data', serialize($args1));  
    $order->update_meta_data('api_image_fields', $image_fields);    
    $order->save();

    write_log_sst($args1, 'beluga-log');         

         