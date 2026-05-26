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
            $visit_type = get_post_meta( $meta_id, 'medicine_visit_type', true );
    
            $product_med_ref = get_post_meta( $product_id, 'medicine_refills', true );
            $product_name = !empty( get_post_meta( $product_id, 'medicine_favname', true ) ) ? get_post_meta( $product_id, 'medicine_favname', true )  : $hairloss_product->get_name() ;
            $med_id =  $hairloss_product->get_sku();    
            $product_med_str = get_post_meta( $product_id, 'medicine_strength', true );
            $product_med_qty =  get_post_meta( $product_id, 'medicine_quantity', true );


            /*$hairloss_product = wc_get_product( $item['product_id'] );
            $pharmacy_id = $hairloss_product->get_attribute('pa_pharmacy-id');
            $visit_type = $hairloss_product->get_attribute('pa_visit-type'); 
            $product_med_ref = $hairloss_product->get_attribute('pa_refills');
            $product_name = !empty($hairloss_product->get_attribute('pa_medicine-full-name')) ? $hairloss_product->get_attribute('pa_medicine-full-name')  : $hairloss_product->get_name() ;
            $med_id =  $hairloss_product->get_sku();    
            $product_med_str = $hairloss_product->get_attribute('pa_strength');
            $product_med_qty =  $hairloss_product->get_attribute('pa_quantity'); */           
            break;
        }        

    }

    //if a hairloss product is not in the order, then do not continue executing the following code
    if( !$hairloss_order ) return;
    
    $any_following_disease_string = "";
    $any_following_disease_array = ccfw_read_multiselect('any_following_disease_hairloss'); 
    if ( ! empty( $any_following_disease_array ) ) {
        $any_following_disease_string = implode(";", $any_following_disease_array);

        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $any_following_disease_array );

        // merge to the one multiline string
        $any_following_disease_string = implode(",\n", $bullets);*/

    } else {
        $any_following_disease_string = 'None of these apply';
    }

    
    $medical_conditions_string = "";
    $medical_conditions_array = ccfw_read_multiselect('medical_conditions_hairloss'); 
    if ( ! empty( $medical_conditions_array ) ) {
        $medical_conditions_string = implode(";", $medical_conditions_array);
        
        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $medical_conditions_array );

        // merge to the one multiline string
        $medical_conditions_string = implode(",\n", $bullets);*/

    } else {
        $medical_conditions_string = 'None of these apply to me';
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
        $args1["formObj"]["Q".$i] = "Are you postmenopausal, meaning you have not had a menstrual period for 12 months or longer or have had a surgical resection of both of your ovaries and/or uterus? POSSIBLE ANSWERS: Yes; No";
        $args1["formObj"]["A".$i++] = isset($posted_data['postmeno_question_hairloss']) ? $posted_data['postmeno_question_hairloss'] : '';

        $args1["formObj"]["Q".$i] = "Are you currently pregnant, breastfeeding or planning to become pregnant? POSSIBLE ANSWERS: Yes; No";
        $args1["formObj"]["A".$i++] = isset($posted_data['pregnant']) ? $posted_data['pregnant'] : '';

        $args1["formObj"]["Q".$i] = "Consent (pregnancy): I understand that the medication prescribed to me by my healthcare provider may not be safe to take during pregnancy. For example, medications which contain finasteride are known to cause significant birth defects in a fetus and child.  I acknowledge that taking this medication while pregnant could pose risks to my health and the health of a developing fetus. I agree to take necessary precautions to avoid becoming pregnant while using this medication, including the use of effective contraception methods as discussed with my healthcare provider. I understand that I should stop taking this medication before attempting to become pregnant. I agree to consult with my healthcare provider prior to discontinuing the medication and before planning a pregnancy to ensure my safety and well-being.
By selecting below, I confirm that I have read and understand the information provided above. I consent to proceed with the treatment under these conditions.  POSSIBLE ANSWERS: I have read and understand the above information, I understand the risks and wish to proceed; I have read the information and do NOT wish to proceed;"; 
        $args1["formObj"]["A".$i++] = "I have read and understand the above information, I understand the risks and wish to proceed.";
    }
    if($posted_data['sex'] == 'Male') {
        $args1["formObj"]["Q".$i] = "Do you have any of the following (check all that apply):  POSSIBLE ANSWERS: Current or personal history of prostate cancer;Strong family history of prostate cancer; Erectile Dysfunction;Decreased libido;None of these apply";
        $args1["formObj"]["A".$i++] = $any_following_disease_string;
    }
    

    $args1["formObj"]["Q".$i] = "What is your height in feet and inches?";
    $args1["formObj"]["A".$i++] = isset($posted_data['feet']) && isset($posted_data['inches']) ? sanitize_text_field($posted_data['feet'])." ' ".sanitize_text_field($posted_data['inches']) : '';

    $args1["formObj"]["Q".$i] = "What is your weight in pounds?";
    $args1["formObj"]["A".$i++] = isset($posted_data['pounds']) ? sanitize_text_field($posted_data['pounds']) : '';

    

    $args1["formObj"]["Q".$i] = "Which areas are affected by hair loss? POSSIBLE ANSWERS: Receding hairline (frontal);Thinning at the crown;Thinning on the sides;Overall thinning;Other";
    $args1["formObj"]["A".$i++] =  isset($posted_data['areas_affected_hairloss']) ? $posted_data['areas_affected_hairloss'] : '';

    if($posted_data['areas_affected_hairloss'] == 'Other') {
        $args1["formObj"]["Q".$i] = "Tell us more about the pattern of your hair loss?";
        $args1["formObj"]["A".$i++] = isset($posted_data['pattern_hairloss']) ? $posted_data['pattern_hairloss'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "How long have you been experiencing hair loss? POSSIBLE ANSWERS: Less than 6 months;6 months to 1 year;Over 1 year";
    $args1["formObj"]["A".$i++] = isset($posted_data['experience_hairloss']) ? $posted_data['experience_hairloss'] : '';

    $args1["formObj"]["Q".$i] = "How much hair have you lost? POSSIBLE ANSWERS: A little (Only I notice it);Some (Those close to me notice it);A lot (It is obvious to everyone)";
    $args1["formObj"]["A".$i++] = isset($posted_data['how_much_hairloss']) ? $posted_data['how_much_hairloss'] : '';

    $args1["formObj"]["Q".$i] = "Do you believe your hair loss is due to: POSSIBLE ANSWERS: Genetics;Stress;Medical conditions;Medications;Nutritional deficiencies;Other";
    $args1["formObj"]["A".$i++] = isset($posted_data['believe_hairloss']) ? $posted_data['believe_hairloss'] : '';

    if($posted_data['believe_hairloss'] == 'Other') {
        $args1["formObj"]["Q".$i] = "Tell us more about why you think you’re losing hair";
        $args1["formObj"]["A".$i++] = isset($posted_data['why_you_think_hairloss']) ? $posted_data['why_you_think_hairloss'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "Have you ever had your hair loss evaluated by a physician? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['evaluated_psysician_hairloss']) ? $posted_data['evaluated_psysician_hairloss'] : '';

    if($posted_data['evaluated_psysician_hairloss'] == 'Yes') {
        $args1["formObj"]["Q".$i] = "Please select any of the following diagnoses that you have been given by a physician in the past POSSIBLE ANSWERS: Androgenetic alopecia;Alopecia areata;Traction alopecia;Telogen effluvium;Discoid Lupus;Scarring Alopecia; Frontal Fibrosing Alopecia;Other hair loss diagnosis;I have not been given a diagnosis";
        $args1["formObj"]["A".$i++] = isset($posted_data['diagnoses_in_past_hairloss']) ? $posted_data['diagnoses_in_past_hairloss'] : '';
        if($posted_data['diagnoses_in_past_hairloss'] == 'Other hair loss diagnosis') {
            $args1["formObj"]["Q".$i] = "Please tell us more about your diagnosis";
            $args1["formObj"]["A".$i++] = isset($posted_data['more_about_diagnoses_hairloss']) ? $posted_data['more_about_diagnoses_hairloss'] : 'N/A';
        }

    }

    $args1["formObj"]["Q".$i] = "Do you have any scalp conditions such as psoriasis, dermatitis, and/or recent or current scalp infections? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['any_scalp_conditions_hairloss']) ? $posted_data['any_scalp_conditions_hairloss'] : '';

    $args1["formObj"]["Q".$i] = "Do you have excessive dandruff, scalp irritation, scalp redness, burning, pustules, or scarring? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['excessive_dandruff_hairloss']) ? $posted_data['excessive_dandruff_hairloss'] : '';

    $args1["formObj"]["Q".$i] = "Are you losing hair in different parts of your body? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['body_hairloss']) ? $posted_data['body_hairloss'] : '';

    if( $posted_data['body_hairloss'] == 'Yes' ) {
        $args1["formObj"]["Q".$i] = "Tell us more about your hair loss in other parts of your body";
        $args1["formObj"]["A".$i++] = isset($posted_data['about_body_hairloss']) ? $posted_data['about_body_hairloss'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "Have you tried any treatments for hair loss before? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['previous_treatments_hairloss']) ? $posted_data['previous_treatments_hairloss'] : '';

    if( $posted_data['previous_treatments_hairloss'] == 'Yes' ) { 
        $args1["formObj"]["Q".$i] = "Tell us more about your previous treatment including product use, when, duration of use, and did you experience side effects?";
        $args1["formObj"]["A".$i++] = isset($posted_data['previous_treatment_info_hairloss']) ? $posted_data['previous_treatment_info_hairloss'] : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "Do you have any of the following medical conditions? (check all that apply) POSSIBLE ANSWERS: Liver disease such as liver cirrhosis;Kidney disease such as chronic kidney disease or kidney failure;Heart conditions or cardiovascular diseases;History of stroke;Pheochromocytoma (adrenal gland tumor);Pulmonary hypertension;None of these apply to me";
    $args1["formObj"]["A".$i++] = $medical_conditions_string;

    $args1["formObj"]["Q".$i] = "Do you have a history of depression, bipolar disorder, anxiety, or other mood disorders? POSSIBLE ANSWERS: Yes;No";
    $args1["formObj"]["A".$i++] = isset($posted_data['mood_disorders_hairloss']) ? $posted_data['mood_disorders_hairloss'] : '';

    if( $posted_data['mood_disorders_hairloss'] == 'Yes' ) { 
        $args1["formObj"]["Q".$i] = "Can you tell us more about your mood disorder and whether it is controlled or uncontrolled?";
        $args1["formObj"]["A".$i++] = isset($posted_data['about_mood_disorders_hairloss']) ? $posted_data['about_mood_disorders_hairloss'] : 'N/A';
    } 
    

    $args1["formObj"]["Q".$i] = "What other information or questions do you have for the doctor?";
    $args1["formObj"]["A".$i++] = !empty($posted_data['other_info_questions']) ? sanitize_text_field($posted_data['other_info_questions']) : 'None';

    $args1["formObj"]["Q".$i] = "Consent (Hair Loss Treatment): Please read the following information to learn more about risks and potential side effects to treatment. Purpose of Treatment: This consent applies to various medical interventions aimed at addressing hair loss in males and females. These treatments focus on slowing hair loss, stimulating new hair growth, and improving hair density and appearance. Given state restrictions, some of these products may not be offered in your area.Treatment Options: •Finasteride: An oral medication that inhibits the conversion of testosterone to dihydrotestosterone (DHT), a hormone linked to hair loss. It helps slow hair loss and may promote regrowth. This is only available for men and post-menopausal females given birth defect risk, •Minoxidil: A topical solution that stimulates hair follicles to promote hair growth by increasing blood flow to the scalp. •GUK-Cu: A copper peptide complex believed to enhance blood flow, support scalp health, and promote hair growth. •Other treatments as discussed with your healthcare provider including combinations of anti-inflammatory products, caffeine derivatives, and antihistamines.  Potential Benefits: •Slowing the progression of hair loss •Stimulating new hair growth •Enhancing the thickness and appearance of existing hair •Improving self-esteem and quality of life.  Contraindications, Certain treatments may not be suitable for individuals with: •Finasteride:(Liver disease,History of prostate cancer,Allergies to finasteride or its components,Women who are or may become pregnant (should not handle finasteride tablets as there is a risk for birth defects)). •Minoxidil: (Scalp conditions (e.g., dermatitis, psoriasis)),Allergies to minoxidil or its components) •GUK-Cu: (Allergies to copper peptides or its components). •General: (Pregnancy or breastfeeding as certain products can cause severe birth defects,Hormonal imbalances,Scalp conditions or allergies to other medications or components). Potential Risks and Side Effects: •Finasteride:(Sexual dysfunction (decreased libido, erectile dysfunction)),Breast tenderness or enlargement,Depression or mood changes,Allergic reactions,Possible effect on PSA levels used in prostate cancer screening,Severe birth defect risk when used during pregnancy), •Minoxidil: (Scalp irritation, itching, or dryness, Unwanted facial or body hair growth,Changes in blood pressure or heart rate (rare)). •GUK-Cu: (Scalp irritation,Allergic reactions). •General Risks: (Hormonal changes,Electrolyte imbalances,Mood changes or depression). Monitoring and Follow-Up. Regular monitoring is recommended to assess effectiveness and detect any side effects. Inform your provider of any adverse reactions or concerns. Alternative Treatments: •Hair transplant surgery •Low-level laser therapy •Platelet-rich plasma (PRP) therapy •Lifestyle adjustments and acceptance of hair loss. Patient Responsibilities: •Use treatments exactly as prescribed •Report any side effects promptly •Keep all follow-up appointments •Inform your provider of any changes in your health status or medications. By agreeing below, you acknowledge that you have read and understood the information provided in this consent form. You agree to proceed with treatment under the conditions outlined above. POSSIBLE ANSWERS: I have read the above information, understand the risks, and wish to proceed; I have read the above information and do NOT wish to proceed.";
    $args1["formObj"]["A".$i++] = "I have read the above information, understand the risks, and wish to proceed";

    $args1["formObj"]["Q".$i] = "Consent (Truthfulness): Please attest to the following confirming that all information you have provided to us is true and complete. Consent: I verify that I am the patient and that I have answered the questions asked in this intake form. I confirm that I have reviewed and understood all the questions asked of me. I attest that the answers and information I have provided in this questionnaire is true and complete to the best of my knowledge. I understand that it is critical to my health to share complete health information with my doctor. I will not hold the doctor or affiliated medical practice responsible for any oversights or omissions, whether intentional or not, in the information that I provided. POSSIBLE ANSWERS: I acknowledge that I have read and understood the above information; I have read the above information and I do not wish to continue;";
    $args1["formObj"]["A".$i++] = "I have read the above information and I do consent and wish to move forward.";
    

       //write_log_sst($args1); 
      //wc_add_notice('Your order could not be processed. Please check your details and try again.', 'error');

      $image_fields = [];
        
        if(!empty($posted_data['id_photo_front'])) {
            $image_fields['id_photo_front'] = $posted_data['id_photo_front'];
        }        
        if(!empty($posted_data['id_photo_back'])) {
             $image_fields['id_photo_back'] = $posted_data['id_photo_back'];
        }
        

      //store payload Data and image fields in order meta        
        $order->update_meta_data('api_payload_data', serialize($args1));  
        $order->update_meta_data('api_image_fields', $image_fields);    
        $order->save();

        write_log_sst($args1, 'beluga-log');         

         