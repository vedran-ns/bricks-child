<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );


    // Resolve the selected medication SERVER-SIDE by medId — price/strength/quantity/pharmacy
    // come from the med catalog (Google Sheet), never from the client-posted JSON.
    $trusted_med = isset($posted_data['glp1_current_medication']) && !empty($posted_data['prefered_dose']) ? sst_get_trusted_med_data($posted_data['prefered_dose']) : null;
    $product_name = '';
    $med_id = $trusted_med ? $trusted_med['med_id'] : '';
    $product_med_str = $trusted_med ? $trusted_med['strength'] : '';
    $product_med_qty = $trusted_med ? $trusted_med['quantity'] : '';
    $product_med_ref = $trusted_med ? $trusted_med['refills'] : '';
    $current_dose = $trusted_med ? $trusted_med['category'] : '';
    $visit_type = 'weightlossfollowup';
    $pharmacy_id = $trusted_med ? $trusted_med['pharmacy_id'] : '';

    $glp1_order = false;

    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

        if( isset($item['product_id']) && has_term( 'glp-1', 'product_cat', $item['product_id'] ) ) {
            $glp1_order = true; 
            break;
        }        

    }

    //if a glp1 product is not in the order, then do not continue executing the following code
    if( !$glp1_order ) return;


    $new_dose_text = "";
    switch ($posted_data['new_dose']) {
        case 'same':
            $new_dose_text = 'Stay at the same dose or the closest equivalent dose';
            break;
        case 'increase':
            $new_dose_text = 'Increase the dose if a higher one is available, or continue with my current dose if it’s already at the maximum';
            break;
        case 'decrease':
            $new_dose_text = 'Decrease my dose';
            break;
        
        default:
            // code...
            break;
    }
    
    
    $doing_on_your_med_text = "";
    if( !empty($posted_data['doing_on_your_med']) )  {
        switch ($posted_data['doing_on_your_med']) {
            case 'norespond_nosideef':
                $doing_on_your_med_text = "I'm not feeling any effects and have no side effects";
                break;
            case 'norespond_withsideef':
                $doing_on_your_med_text = "I'm not feeling any effects but I'm having side effects";
                break;
            case 'isrespond_withsideef':
                $doing_on_your_med_text = "I'm feeling the effects but have side effects";
                break;
            case 'isrespond_nosideef':
                $doing_on_your_med_text = "I'm feeling the effects and have no side effects";
                break;

            default:
                // code...
                break;
        }  
    }  
    
    //$masterId = uniqid(substr($posted_data['billing_first_name'], 0, 1).substr($posted_data['billing_last_name'], 0, 1).'_');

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
                "currentWeightloss" => !empty($posted_data['glp1_current_medication']) ? sanitize_text_field($posted_data['glp1_current_medication']) : 'neither',
                "weightlossPreference" => isset($posted_data['new_dose']) ? sanitize_text_field($posted_data['new_dose']) : 'N/A',
                "currentDose" => isset($current_dose) ? sanitize_text_field($current_dose) : 'N/A',
                "patientPreference" => [
                    [
                        "name" => $trusted_med ? $trusted_med['display_name'] : 'N/A',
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
        $args1["formObj"]["Q".$i] = "Are you currently pregnant, breastfeeding or planning to become pregnant? POSSIBLE ANSWERS: Yes; No and I acknowledge that these medications are not safe to use during pregnancy or while breastfeeding, as they may pose risks to a developing baby.";
        $args1["formObj"]["A".$i++] = 'No and I acknowledge that these medications are not safe to use during pregnancy or while breastfeeding, as they may pose risks to a developing baby.';
        
    }   

    $args1["formObj"]["Q".$i] = "What is your height in feet and inches?";
    $args1["formObj"]["A".$i++] = isset($posted_data['feet']) && isset($posted_data['inches']) ? sanitize_text_field($posted_data['feet'])." ' ".sanitize_text_field($posted_data['inches']) : '';

    $args1["formObj"]["Q".$i] = "What is your weight in pounds?";
    $args1["formObj"]["A".$i++] = isset($posted_data['pounds']) ? sanitize_text_field($posted_data['pounds']) : '';

    $args1["formObj"]["Q".$i] = "Your BMI is";
    $args1["formObj"]["A".$i++] = isset($posted_data['bmi']) ? sanitize_text_field($posted_data['bmi']) : '';

    $args1["formObj"]["Q".$i] = "Have there been any health changes, medication changes, ED visits, surgeries, or hospitalizations since your last check-in? POSSIBLE ANSWERS: Yes; No;";
    $args1["formObj"]["A".$i++] = isset($posted_data['any_health_changes_glp1_followup']) ? sanitize_text_field($posted_data['any_health_changes_glp1_followup']) : '';

    if($posted_data['any_health_changes_glp1_followup'] == 'Yes') {
        $args1["formObj"]["Q".$i] = "Please tell us more about the changes in your health.";
        $args1["formObj"]["A".$i++] = isset($posted_data['more_about_health_changes_glp1_followup']) ? $posted_data['more_about_health_changes_glp1_followup'] : 'N/A';
     }    
   

    

    $args1["formObj"]["Q".$i] = "When did you last take your prescribed weight loss medication? POSSIBLE ANSWERS: Within the past week; Within the past 2-3 weeks; It has been over a month";
    $args1["formObj"]["A".$i++] = isset($posted_data['last_take_pres_med']) ? $posted_data['last_take_pres_med'] == 'past_week' ? "Within the past week" : ($posted_data['last_take_pres_med'] == 'past_2_3_weeks' ? 'Within the past 2-3 weeks' : 'It has been over a month') : '';


    if( $posted_data['last_take_pres_med'] == 'past_week' || $posted_data['last_take_pres_med'] == 'past_2_3_weeks' ) {

        if($posted_data['last_take_pres_med'] == 'past_2_3_weeks') {
            $args1["formObj"]["Q".$i] = "I’m so sorry, but these medications gradually build up in your system. Since you’ve been off this medication for an extended period, it’s safest to restart at a lower dose, typically about 50% of your previous dose, and titrate back up. Restarting at a high dose after a break can cause significant side effects, sometimes requiring emergency care or hospitalization. Would you like to continue with a lower starting dose? POSSIBLE ANSWERS: I understand and agree to the dose reduction; I do not agree and do not wish to continue";
            $args1["formObj"]["A".$i++] = 'I understand and agree to the dose reduction';

        }        
        
        
        $args1["formObj"]["Q".$i] = "Please provide the approximate date (month and day) of your last use of this medication.";
        $args1["formObj"]["A".$i++] = isset($posted_data['last_use_date']) ? $posted_data['last_use_date'] : '';

        $args1["formObj"]["Q".$i] = "Which medication and dose most closely matches your most recent dose? POSSIBLE ANSWERS: Semaglutide 0.2mg; Semaglutide 0.25mg; Semaglutide 0.4mg; Semaglutide 0.5mg; Semaglutide 0.6mg; Semaglutide 0.9mg; Semaglutide 1mg; Semaglutide 1.12mg; Semaglutide 1.5mg; Semaglutide 1.7mg; Semaglutide 1.9mg; Semaglutide 2.0mg; Semaglutide 2.12mg; Semaglutide 2.3mg; Semaglutide 2.4mg; Semaglutide 4mg; Semaglutide 9mg; Semaglutide 25mg; Tirzepatide 1.5mg; Tirzepatide 2.5mg; Tirzepatide 3mg; Tirzepatide 5mg; Tirzepatide 6mg; Tirzepatide 7.5mg; Tirzepatide 9mg; Tirzepatide 10mg; Tirzepatide 11mg; Tirzepatide 12.5mg; Tirzepatide 13.5mg; Tirzepatide 15mg;";
        $args1["formObj"]["A".$i++] = $posted_data['glp1_current_medication']=='semaglutide' ? $posted_data['current_dose_semaglutide_followup'] : ( $posted_data['glp1_current_medication']=='tirzepatide' ? $posted_data['current_dose_tirzepatide_followup'] : '' );            

        if( !empty(trim($posted_data['current_dose_info_followup'])) )  {
            $args1["formObj"]["Q".$i] = "Safety is our top priority and to ensure that your provider can verify your current dose accurately, please share the information below as clearly as possible. Providing the exact details helps us confirm that your treatment plan is correct and safe. Here’s how to share the information clearly. 1. Medication name – write the exact name from your prescription label including any additives such as glycine, vitamin B, etc. 2. Concentration – look on your prescription label or vial for something that looks like “20 mg/mL” or “2.5 mg/mL.” There may be several numbers which should all be provided. This shows how strong your medication is. Please provide all the numbers listed. 3. Amount you took – write how much you injected or used, in units or milliliters (mL). (Example: “Medication: Semaglutide. Concentration: 2.5 mg/mL. Dose taken: 0.5 mL.”). 4. If you’re unsure about your prescription details, please upload a clear photo of your medication label. Make sure the entire label is visible, and let us know how many units or milliliters (mL) you are currently using. You can upload the photo directly in your message thread.";
            $args1["formObj"]["A".$i++] = !empty(trim($posted_data['current_dose_info_followup'])) ? sanitize_text_field($posted_data['current_dose_info_followup']) : 'N/A';
        }

        $args1["formObj"]["Q".$i] = "Have you experienced side effects from your current medication? POSSIBLE ANSWERS: Yes; No;";
        $args1["formObj"]["A".$i++] = isset($posted_data['side_effects_experience_followup']) ? sanitize_text_field($posted_data['side_effects_experience_followup']) : '';

        if($posted_data['side_effects_experience_followup'] == 'Yes') {
            $args1["formObj"]["Q".$i] = "Please describe the side effects that you've experienced.";
            $args1["formObj"]["A".$i++] = isset($posted_data['describe_side_effects_followup']) ? $posted_data['describe_side_effects_followup'] : 'N/A';
         }    
        
        
       $args1["formObj"]["Q".$i] = "Have you experienced any of the following side effects from your current medication? (Select all that apply) POSSIBLE ANSWERS: Yes I have experienced fatigue and WOULD like to explore the option of including an additive which may help manage my fatigue symptoms; Yes I have experienced nausea and WOULD like to explore the option of including an additive which may help reduce your nausea; Yes I have experienced muscle loss and WOULD like to explore the option of including an additive which may help to support muscle health; No";
        $args1["formObj"]["A".$i++] = isset($posted_data['current_meds_side_efects']) ? $posted_data['current_meds_side_efects'] == 'Yes' ? 'Yes I have experienced nausea and WOULD like to explore the option of including an additive which may help reduce your nausea' : 'No' : '';

        //if($posted_data['current_meds_side_efects'] == 'Yes')  {  
        
        if( !empty($posted_data['doing_on_your_med']) )  {
            $args1["formObj"]["Q".$i] = "How are you responding to your medication? POSSIBLE ANSWERS: I’m not feeling any effects and have no side effects; I’m not feeling any effects but I’m having side effects; I’m feeling the effects but have side effects; I’m feeling the effects and have no side effects";
            $args1["formObj"]["A".$i++] = isset($doing_on_your_med_text) ? $doing_on_your_med_text : '';
        }

            if($posted_data['doing_on_your_med']=='norespond_nosideef') {
                if($posted_data['glp1_titration_regimen'] == 'alternative') { 
                $args1["formObj"]["Q".$i] = "Shared decision-making is important to ensure this fits your lifestyle. Would you like to continue your current plan or transition to our Rapid Titration Protocol to increase your dose more quickly? POSSIBLE ANSWERS: I’d like to continue my current plan and discuss adjusting my dose; I’d like to transition to the Rapid Titration Protocol";
                $args1["formObj"]["A".$i++] = isset($posted_data['increase_or_switch_to_rapid']) ? $posted_data['increase_or_switch_to_rapid'] == "alternative" ? "I’d like to continue my current plan and discuss adjusting my dose" : "I’d like to transition to the Rapid Titration Protocol" : '';
                }
                else if($posted_data['glp1_titration_regimen'] == 'biweekly') { 
                $args1["formObj"]["Q".$i] = "Let’s find the protocol that best fits you. Would you like to stay on your current twice-weekly schedule or switch to a once-weekly option? POSSIBLE ANSWERS: I’d like to continue with the Twice Weekly Protocol ; I’d like to switch to the Alternative (Once Weekly) Protocol";
                $args1["formObj"]["A".$i++] = isset($posted_data['twice_weekly_or_oncee_weekly_followup']) ? $posted_data['twice_weekly_or_oncee_weekly_followup'] == "alternative" ? "I’d like to switch to the Alternative (Once Weekly) Protocol" : "I’d like to continue with the Twice Weekly Protocol" : '';
                }
            }

            elseif($posted_data['doing_on_your_med']=='norespond_withsideef' || $posted_data['doing_on_your_med']=='isrespond_withsideef') {
                if($posted_data['glp1_titration_regimen'] == 'alternative' || $posted_data['glp1_titration_regimen'] == 'rapid') { 
                $args1["formObj"]["Q".$i] = "Would you like to reduce side effects by splitting your dose into smaller twice-weekly injections? POSSIBLE ANSWERS: Yes, I’d like to take a smaller dose TWICE a week; No, I’d like to continue my current ONCE a week dose";
                $args1["formObj"]["A".$i++] = isset($posted_data['mitigate_side_effects']) ? $posted_data['mitigate_side_effects'] == "biweekly" ? 'Yes, I’d like to take a smaller dose TWICE a week' : 'No, I’d like to continue my current ONCE a week dose' : '';
                }
            }

        //}
    
                

        $args1["formObj"]["Q".$i] = "How would you like to continue your treatment? POSSIBLE ANSWERS: Stay at the same dose or the closest equivalent dose; Increase the dose if a higher one is available, or continue with my current dose if it’s already at the maximum; Decrease my dose; I would like to change to a different medication";
        /*$args1["formObj"]["A".$i++] = isset($new_dose_text) ? $posted_data['increase_or_switch_to_rapid'] == "rapid" ? 'Increase the dose if a higher one is available, or continue with my current dose if it’s already at the maximum' : $new_dose_text : '';*/
        $args1["formObj"]["A".$i++] = isset($new_dose_text) ? $new_dose_text : '';            

        
    }

    elseif($posted_data['last_take_pres_med'] == 'over_month') {
        $args1["formObj"]["Q".$i] = "I’m so sorry, but these medications gradually build up in your system. Since you’ve been off this medication for an extended period, it’s safest to restart at the starter dose and titrate back up. Restarting at a high dose after a break can cause significant side effects, sometimes requiring emergency care or hospitalization. Would you like to continue with a lower starting dose? POSSIBLE ANSWERS: I understand and agree to the dose reduction; I do not agree and do not wish to continue";
        $args1["formObj"]["A".$i++] = 'I understand and agree to the dose reduction';

    }

    $args1["formObj"]["Q".$i] = "What other information or questions do you have for the doctor?";
    $args1["formObj"]["A".$i++] = !empty(trim($posted_data['other_info_questions'])) ? sanitize_text_field($posted_data['other_info_questions']) : 'None';    

    $args1["formObj"]["Q".$i] = "Informed Consent for Compounded GLP-1 and GIP/GLP-1 Receptor Agonist Therapy: You are requesting treatment with a compounded GLP-1 receptor agonist or GIP/GLP-1 receptor agonist medication, such as semaglutide, tirzepatide, or liraglutide, as part of a medical weight management or obesity treatment plan. These medications work by mimicking incretin hormones that regulate appetite, slow gastric emptying, promote fullness, and improve metabolic health.Compounded medications are custom-prepared by licensed pharmacists. These formulations may allow for alternative dosing schedules, titration strategies, dosing frequencies, routes of administration, or the addition of ingredients intended to improve tolerability or reduce side effects. Compounded medications are not reviewed or approved by the U.S. Food and Drug Administration (FDA) and are not subject to the same testing, clinical trials, or manufacturing oversight as FDA-approved brand-name products. As a result, compounded medications may differ from FDA-approved products in consistency, potency, efficacy, and safety.Weight loss medications are typically prescribed for individuals who are obese, or for individuals who are overweight with related medical conditions. Use of these medications in individuals who are overweight without an associated medical condition is considered off-label, meaning the medication is prescribed in a manner not specifically approved by the FDA. Off-label prescribing is a common and accepted medical practice when clinically appropriate and based on medical judgment.
Potential benefits of treatment may include weight loss or weight management, improved blood glucose control, reduced cardiovascular risk, and overall improvement in metabolic health. While many patients tolerate these medications well, they may cause side effects and, in rare cases, serious adverse events including emergency room visits, hospitalization, or death. Common side effects include nausea, vomiting, diarrhea, constipation, decreased appetite, and indigestion. Serious or less common risks include pancreatitis, low blood sugar, gallbladder disease, kidney injury or worsening kidney function, allergic reactions, and gastrointestinal motility disorders such as gastroparesis.These medications are not safe for use during pregnancy or while breastfeeding, as they may pose risks to a developing baby. The FDA advises the use of additional contraception because these medications may reduce the effectiveness of oral contraceptives. If you use oral birth control, you must continue it with a barrier method, such as condoms, for the first month after starting treatment and for one month after any dose increase. You may choose to switch to a non-oral contraceptive method, such as an intrauterine device or implant, prior to starting treatment. After stopping the medication, you should continue using effective contraception for at least two months to ensure the medication has fully cleared from your system before attempting to conceive.Ongoing follow-up is required to monitor your response to treatment and to assess for side effects. Medication doses may be adjusted based on tolerability and clinical response.I verify that I am the patient and that I have answered the questions asked in this intake form. I confirm that I have reviewed and understood all the questions asked of me.  I attest that the answers and information I have provided in this questionnaire is true and complete to the best of my knowledge. I understand that it is critical to my health to share complete health information with my doctor.  I will not hold the doctor or affiliated medical practice responsible for any oversights or omissions, whether intentional or not, in the information that I provided. By proceeding with treatment, you acknowledge that compounded medications are not FDA-approved and may differ from FDA-approved products in safety and effectiveness. You understand the potential benefits, risks, side effects, and pregnancy-related precautions associated with GLP-1 and GIP/GLP-1 receptor agonist therapy, including possible off-label use, and agree to follow prescribed instructions, attend required follow-up, and promptly report any concerns or side effects.
   POSSIBLE ANSWERS: I have read and understand the above information and I wish to continue ; I have read the above information and I do not wish to continue;";
    $args1["formObj"]["A".$i++] = "I have read and understand the above information and I wish to continue.";

       //write_log_sst($args1); 
      //wc_add_notice('Your order could not be processed. Please check your details and try again.', 'error');
      

      //store payload Data and image fields in order meta        
        $order->update_meta_data('api_payload_data', serialize($args1));           
        $order->save();

        write_log_sst($args1, 'beluga-log');         

         // If the medication product GLP-1 has been found by medicine id (SKU), then add it to the order 
        $product_medic_id = wc_get_product_id_by_sku($med_id);  // Product Medicine Id on the Beluga dashbord should be equal to SKU in wc product page  
        //$fee_id = 'additional_fee'; 

        
        if ($product_medic_id) {            
            $order->add_product(wc_get_product($product_medic_id), 1);

            // Remove med product stored as an additional fee
            foreach ($order->get_fees() as $fee) {
               // if ($fee->get_name() === $fee_id) {
                    $order->remove_item($fee->get_id());
                //}
            }
           
            $order->save();

            // --- AffiliateWP: recalculate referral now that the medication variation is in the order ---
            // AffiliateWP created its referral earlier on 'woocommerce_checkout_update_order_meta',
            // before this variation existed. Delete that stale referral and re-run the calculation.
            if ( function_exists( 'affiliate_wp' ) ) {

                $existing = affwp_get_referral_by( 'reference', $order_id, 'woocommerce' );

                if ( ! is_wp_error( $existing ) ) {
                    // Only recalc if it wasn't a properly-completed referral we should keep.
                    affwp_delete_referral( $existing->referral_id );
                }

                // Re-trigger AffiliateWP's referral creation with the updated order contents.
                $wc_integration = affiliate_wp()->integrations->get( 'woocommerce' );
                if ( ! is_wp_error( $wc_integration ) ) {
                    $wc_integration->add_pending_referral( $order_id );
                }
            }
            // --- end AffiliateWP recalculation ---

        } else {
            write_log_sst("Order: {$order_id}. The product with SKU '{$med_id}' has not been found on the website.","beluga-log");
        }