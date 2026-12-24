<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );


    // Resolve the selected medication SERVER-SIDE by medId — price/strength/quantity/pharmacy
    // come from the med catalog (Google Sheet), never from the client-posted JSON.
    $trusted_med = isset($posted_data['current_meds_sem_tirz']) && !empty($posted_data['prefered_dose']) ? sst_get_trusted_med_data($posted_data['prefered_dose']) : null;
    $product_name = '';
    $med_id = $trusted_med ? $trusted_med['med_id'] : '';
    $product_med_str = $trusted_med ? $trusted_med['strength'] : '';
    $product_med_qty = $trusted_med ? $trusted_med['quantity'] : '';
    $product_med_ref = $trusted_med ? $trusted_med['refills'] : '';
    $current_dose = $trusted_med ? $trusted_med['category'] : '';
    $visit_type = $trusted_med ? $trusted_med['visit_type'] : '';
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

    //get all selected current or past medical conditions
    $all_medical_conditions = [];
    global $wpdb;
    $cond_fields= $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_type = %s AND field_name LIKE %s AND is_enable = 1 ORDER BY sort_order', 'checkbox','condition_%'));
    foreach( $cond_fields as $cond_field) {         
        $all_medical_conditions[$cond_field->field_name] = $cond_field->field_label;
    }

    $current_past_med_conds_array = [];

    foreach ($posted_data as $key => $value) {
        if( strpos( $key, 'condition_' ) === 0 && !empty($value) ) {

            if($key == 'condition_noneoftheabove'){
                $current_past_med_conds_array = [];
            }
            else {
                //$condition = str_replace(['condition_','_'], ['',' '], $key);
                $current_past_med_conds_array[]= $all_medical_conditions[$key];
            }

        }
    }
    //$current_past_med_conds = !empty($current_past_med_conds_array) ? implode(', ', $current_past_med_conds_array) : 'None of the above';

    if ( ! empty( $current_past_med_conds_array ) ) {
        $current_past_med_conds = implode(";", $current_past_med_conds_array);

        // turn each condition to the bullet line with •
        /*$bullets = array_map( function( $item ) {
            return ' • ' . trim( $item );
        }, $current_past_med_conds_array );

        // merge to the one multiline string
        $current_past_med_conds = implode(",\n", $bullets);*/

    } else {
        $current_past_med_conds = 'None of the above';
    }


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
    
    // Answer to the dose question of the medication the patient is on now
    $current_glp1 = $posted_data['current_meds_sem_tirz'] ?? '';
    $on_glp1_treatment = in_array($current_glp1, ['semaglutide', 'tirzepatide', 'foundayo'], true);
    $current_dose_answer = $on_glp1_treatment ? ($posted_data['current_dose_' . $current_glp1] ?? '') : '';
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
                "currentWeightloss" => isset($posted_data['current_meds_sem_tirz']) ? sanitize_text_field($posted_data['current_meds_sem_tirz']) : '',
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
        $args1["formObj"]["Q".$i] = "Are you currently pregnant, breastfeeding or planning to become pregnant? POSSIBLE ANSWERS: Yes; No";
        $args1["formObj"]["A".$i++] = isset($posted_data['pregnant']) ? $posted_data['pregnant'] : '';

        $args1["formObj"]["Q".$i] = "Consent (pregnancy): Read the following for more information about this product and its potential side effects: It is not safe to take these medications while pregnant or breastfeeding. The FDA advises that these medications may pose a risk to a developing fetus. Oral contraceptives alone may not be effective, as the medication can reduce their effectiveness. The FDA specifically recommends continuing oral contraception alongside a barrier method (like condoms) for the first month after starting a weight loss medication and for the first month after any dose increase. Alternatively, you can switch to a non-oral contraceptive method (such as an IUD or implant) before beginning the medication. After stopping the medication, you should continue using a backup method, such as condoms, for two months to ensure the medication has fully cleared your system before trying to conceive. Additionally, its safety during breastfeeding is unknown, so if you are nursing, consult your doctor to explore safer weight loss options. POSSIBLE ANSWERS: I acknowledge that I have read and understood the above information; I have read the above information and I do not wish to continue;";
        $args1["formObj"]["A".$i++] = "I acknowledge that I have read and understood the above information.";
    }

    $args1["formObj"]["Q".$i] = "What was the highest weight that you have reached?";
    $args1["formObj"]["A".$i++] = isset($posted_data['highest_pounds']) ? sanitize_text_field($posted_data['highest_pounds']) : '';

    $args1["formObj"]["Q".$i] = "What is your height in feet and inches?";
    $args1["formObj"]["A".$i++] = isset($posted_data['feet']) && isset($posted_data['inches']) ? sanitize_text_field($posted_data['feet'])." ' ".sanitize_text_field($posted_data['inches']) : '';

    $args1["formObj"]["Q".$i] = "What is your weight in pounds?";
    $args1["formObj"]["A".$i++] = isset($posted_data['pounds']) ? sanitize_text_field($posted_data['pounds']) : '';

    $args1["formObj"]["Q".$i] = "Your BMI is";
    $args1["formObj"]["A".$i++] = isset($posted_data['bmi']) ? sanitize_text_field($posted_data['bmi']) : '';

    $args1["formObj"]["Q".$i] = "Consent (BMI): The traditional use of weight loss medications is for individuals with a BMI of 30 and above or to those who are overweight who have associated health conditions. Using it for someone with a BMI range (27-29) without an accompanying health condition is termed \"off-label.\" Using a medication \"off-label\" refers to the practice of prescribing a drug for a purpose, age group, dosage, or form of administration that is not included in the approved labeling by regulatory agencies like the U.S. Food and Drug Administration (FDA). While a medication undergoes rigorous testing for specific uses before receiving approval, healthcare providers may discover through clinical experience or research that it can be effective for treating other conditions. There may be benefits such as weight reduction for individuals within your range. If you agree to this off-label use, it's crucial to follow the prescribed regimen and report any concerns. Please discuss any questions with us. POSSIBLE ANSWERS: I acknowledge that I have read and understood the above information; I have read the above information and I do not wish to continue;";
    $args1["formObj"]["A".$i++] = "I acknowledge that I have read and understood the above information.";

    if(!empty($posted_data['first_diagnosed_overweight'])) {
        $args1["formObj"]["Q".$i] = "When were you first diagnosed with being overweight or obese? POSSIBLE ANSWERS: Within the last year; 1–5 years ago; More than 5 years ago; Unsure";
        $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['first_diagnosed_overweight']);
    }

    $args1["formObj"]["Q".$i] = "How would you describe your current approach to weight management? POSSIBLE ANSWERS: Actively managing; Some efforts; No active efforts";
    $args1["formObj"]["A".$i++] = isset($posted_data['describe_weight_managment']) ? $posted_data['describe_weight_managment'] : 'No active efforts';

    if(!empty($posted_data['rate_physical_activity'])) {
        $args1["formObj"]["Q".$i] = "How would you rate your current physical activity level? POSSIBLE ANSWERS: Sedentary (I don’t exercise); Light; Moderate; Vigorous";
        $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['rate_physical_activity']);
    }

    if(!empty($posted_data['dietary_plan'])) {
        $args1["formObj"]["Q".$i] = "What dietary plan, if any, are you currently following? POSSIBLE ANSWERS: None; Minor modifications; Significant dietary changes";
        $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['dietary_plan']);
    }

    $args1["formObj"]["Q".$i] = "Please check all current or past medical conditions: POSSIBLE ANSWERS: " . implode('; ', $all_medical_conditions);
    $args1["formObj"]["A".$i++] = $current_past_med_conds;

    if($posted_data['condition_current_nonsymptomatic_gallstones']) {
        $args1["formObj"]["Q".$i] = "Consent (Gallstone): Use of GLP-1 medications, including semaglutide, tirzepatide, and similar products, has been associated with an increased risk of gallbladder or biliary issues, including the development or worsening of gallstones. If you have existing but asymptomatic gallstones, treatment may increase the chance that these stones become symptomatic, potentially leading to pain, inflammation, or the need for medical or surgical treatment. Please notify your provider if you have a history of gallstones or experience new upper abdominal pain, nausea, or vomiting during therapy. Knowing this risk, do you wish to continue?";
        $args1["formObj"]["A".$i++] = "I acknowledge that I have read and understood the above information and wish to continue.";
    }

    if($posted_data['condition_gallbladder']) {
        $args1["formObj"]["Q".$i] = "Consent (Cholecystectomy): You reported a history of gallbladder disease or gallbladder removal. This medication may still be appropriate, but it can affect how your body digests fats and bile. Without a gallbladder, bile flow and fat digestion are altered, which may increase the risk of side effects like stomach pain or diarrhea. This medication may also impact absorption of certain nutrients (especially vitamins A, D, E, and K). To reduce risk, eat smaller, frequent meals, avoid processed foods, and consider a daily multivitamin unless otherwise directed by your provider. If you have gallstones, please note that weight loss and this medication can increase the risk of gallstone formation or blockage, which can cause severe pain, infection, or pancreatitis. Seek immediate medical care for abdominal pain, fever, or vomiting.";
        $args1["formObj"]["A".$i++] = "I acknowledge that I have read and understood the above information and wish to continue.";
    }

    if($posted_data['condition_thyroid_issues']) {
        $args1["formObj"]["Q".$i] = "Consent (Thyroid): These medications can affect how your body absorbs or responds to thyroid therapy. If you have thyroid disease, your provider may need to adjust your dosage or monitor your thyroid levels more closely after starting treatment.";
        $args1["formObj"]["A".$i++] = "I acknowledge that I have read and understood the above information.";
    }

    if(!empty($current_past_med_conds_array)) {
        $args1["formObj"]["Q".$i] = "Please tell us more about your medical condition(s) that you selected";
        $args1["formObj"]["A".$i++] = !empty($posted_data['selected_medical_conditions']) ? sanitize_text_field($posted_data['selected_medical_conditions']) : 'N/A';
    }

    $args1["formObj"]["Q".$i] = "Have you had a gastric bypass, or major abdominal, cranial or thoracic surgery, within the past 6 months? POSSIBLE ANSWERS: Yes; No";
    $args1["formObj"]["A".$i++] = isset($posted_data['gastric_bypass']) ? $posted_data['gastric_bypass'] : '';

    $args1["formObj"]["Q".$i] = "Are you allergic to any of the following? POSSIBLE ANSWERS: Ozempic (Semaglutide); Mounjaro (Tirzepatide); Wegovy (Semaglutide); Zepbound (Tirzepatide); Saxenda (Liraglutide); Trulicity (dulaglutide); None of the above";
    $args1["formObj"]["A".$i++] = 'None of the above';

    if(!empty($posted_data['diabetes_medications'])) {
        $args1["formObj"]["Q".$i] = "Do you take any of the following medications? Insulin; Glimepiride (Amaryl); Meglitinides such as repaglinide or nateglinide; Glipizide (Glucotrol and Glucotrol XL); Glyburide (Micronase, Glynase, and Diabeta); Sitagliptin; Saxagliptin; Linagliptin; Alogliptin. POSSIBLE ANSWERS: Yes; No";
        $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['diabetes_medications']);
    }

    // Interacting medications (asked only while Foundayo is offered)
    $foundayo_interactions = [
        'Certain antibiotics' => 'Certain antibiotics, antifungals, or HIV medications (examples: ketoconazole, itraconazole, and/or ritonavir)',
        'Seizure medications' => 'Seizure medications (examples: carbamazepine, phenytoin, phenobarbital) or St. John’s Wort',
        'Simvastatin' => 'Simvastatin/Zocor with a dose of 30mg or higher',
        'Birth control pills or other oral hormonal contraceptives' => 'Birth control pills or other oral hormonal contraceptives',
        'None of the above' => 'None of the above',
    ];
    $interaction_answers = array_map(fn($answer) => $foundayo_interactions[$answer] ?? $answer, (array) ccfw_read_multiselect('foundayo_questions'));
    if($interaction_answers) {
        $args1["formObj"]["Q".$i] = "Are you taking any medications that may interact with some medications? (Select all that apply) POSSIBLE ANSWERS: " . implode('; ', $foundayo_interactions);
        $args1["formObj"]["A".$i++] = implode('; ', $interaction_answers);
    }

    $glp1_answers = ['semaglutide' => 'Semaglutide (Ozempic, Wegovy, Rybelsus)', 'tirzepatide' => 'Tirzepatide (Zepbound, Mounjaro)', 'foundayo' => 'Orforglipron (Foundayo)'];
    $args1["formObj"]["Q".$i] = "Are you currently, or have you in the past two months, taken any GLP-1 medications? POSSIBLE ANSWERS: Semaglutide (Ozempic, Wegovy, Rybelsus); Tirzepatide (Zepbound, Mounjaro); Orforglipron (Foundayo); None of these";
    $args1["formObj"]["A".$i++] = isset($posted_data['current_meds_sem_tirz']) ? ($glp1_answers[$current_glp1] ?? 'None of these') : '';

    if($posted_data['current_meds_sem_tirz']=='neither' && $posted_data['use_injections']) {
         $args1["formObj"]["Q".$i] = "Are you able to safely give yourself injections or have someone help you? POSSIBLE ANSWERS: Yes, I can inject myself or have reliable help; No, I’d need an oral option instead";
		//$args1["formObj"]["A".$i++] = isset($posted_data['use_injections']) ? $posted_data['use_injections'] : '';
        $args1["formObj"]["A".$i++] = isset($posted_data['use_injections']) ? $posted_data['use_injections'] == 'No' ? 'No, I’d need an oral option instead' : 'Yes, I can inject myself or have reliable help' : '';

        if(!empty($posted_data['commonly_side_effects'])) {
            $args1["formObj"]["Q".$i] = "People have different sensitivities to medications and commonly experience side effects to standard dosing regimens. Do you commonly experience side effects to medications and often require lower doses to avoid side effects? POSSIBLE ANSWERS: Yes; No";
            $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['commonly_side_effects']);
        }

        $dosing_answers = ['brand' => 'I would like to stick with the established brand name dosing protocol', 'alternative' => 'I would like to try the alternative dosing protocol'];
        if(isset($dosing_answers[$posted_data['brand_or_alternative_dosing'] ?? ''])) {
            $args1["formObj"]["Q".$i] = "Our providers have not yet reviewed your intake form but you may be a candidate for a brand name product. Based on our experience as providers, we have developed an alternative dosing protocol which may provide a more comfortable experience for you. How would you like to proceed? POSSIBLE ANSWERS: " . implode('; ', $dosing_answers);
            $args1["formObj"]["A".$i++] = $dosing_answers[$posted_data['brand_or_alternative_dosing']];
        }
    }

    if($on_glp1_treatment) {

        $last_taken = $posted_data['last_take_pres_med'] ?? '';
        $args1["formObj"]["Q".$i] = "When did you last take your prescribed weight loss medication? POSSIBLE ANSWERS: " . implode('; ', sst_last_taken_answers());
        $args1["formObj"]["A".$i++] = sst_last_taken_answers()[$last_taken] ?? '';

        if($last_taken == 'past_month') {
            $args1["formObj"]["Q".$i] = "I’m so sorry, but these medications gradually build up in your system. Since you’ve been off this medication for an extended period, it’s safest to restart at a lower dose, typically about 50% of your previous dose, and titrate back up. Restarting at a high dose after a break can cause significant side effects, sometimes requiring emergency care or hospitalization. Would you like to continue with a lower starting dose? POSSIBLE ANSWERS: I understand and agree to the dose reduction; I do not agree and do not wish to continue";
            $args1["formObj"]["A".$i++] = 'I understand and agree to the dose reduction';

        }

        if(!empty($posted_data['last_use_date'])) {
            $args1["formObj"]["Q".$i] = "Please provide the approximate date (month and day) of your last use of this medication.";
            $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['last_use_date']);
        }

        if(in_array($last_taken, ['over_month', 'over_2_months'], true)) {
            $args1["formObj"]["Q".$i] = "I’m so sorry, but these medications gradually build up in your system. Since you’ve been off this medication for an extended period, it’s safest to restart at the starter dose and titrate back up. Restarting at a high dose after a break can cause significant side effects, sometimes requiring emergency care or hospitalization. Would you like to continue with a lower starting dose? POSSIBLE ANSWERS: I understand and agree to the dose reduction; I do not agree and do not wish to continue";
            $args1["formObj"]["A".$i++] = 'I understand and agree to the dose reduction';

        }
        
        else {
            $args1["formObj"]["Q".$i] = "Which medication and dose most closely matches your most recent dose? POSSIBLE ANSWERS: Semaglutide/Ozempic/Wegovy injection 0.25 mg weekly; Semaglutide/Ozempic/Wegovy injection 0.5 mg weekly; Semaglutide/Ozempic/Wegovy injection 1 mg weekly; Semaglutide/Wegovy injection 1.5 or 1.7 mg weekly; Semaglutide/Ozempic/Wegovy injection 2 mg weekly; Semaglutide/Wegovy injection 2.4 mg weekly; Oral Wegovy (semaglutide) 1.5 mg daily; Oral Wegovy (semaglutide) 4 mg daily; Oral Wegovy (semaglutide) 9 mg daily; Oral Wegovy (semaglutide) 25 mg daily; Tirzepatide/Mounjaro/Zepbound 2.5 mg weekly; Tirzepatide/Mounjaro/Zepbound 5 mg weekly; Tirzepatide/Mounjaro/Zepbound 7.5 mg weekly; Tirzepatide/Mounjaro/Zepbound 10 mg weekly; Tirzepatide/Mounjaro/Zepbound 12.5 mg weekly; Tirzepatide/Mounjaro/Zepbound 15 mg weekly; Foundayo (orforglipron) 0.8 mg daily; Foundayo (orforglipron) 2.5 mg daily; Foundayo (orforglipron) 5.5 mg daily; Foundayo (orforglipron) 9 mg daily; Foundayo (orforglipron) 14.5 mg daily; Foundayo (orforglipron) 17.2 mg daily";
            $args1["formObj"]["A".$i++] = sst_dose_answer_text($current_dose_answer);

            $args1["formObj"]["Q".$i] = "Have you experienced side effects from your current medication? POSSIBLE ANSWERS: Yes; No";
            $args1["formObj"]["A".$i++] = !empty($posted_data['side_effects_experience']) ? sanitize_text_field($posted_data['side_effects_experience']) : '';

            if('Yes' === ($posted_data['side_effects_experience'] ?? '')) {
                $args1["formObj"]["Q".$i] = "Please describe the side effects that you've experienced";
                $args1["formObj"]["A".$i++] = !empty($posted_data['describe_side_effects']) ? sanitize_text_field($posted_data['describe_side_effects']) : 'N/A';
            }

            $args1["formObj"]["Q".$i] = "Are you currently using a brand name medication (like Wegovy or Zepbound) or a compounded version? POSSIBLE ANSWERS: I’m taking a brand name medication; I’m taking a compounded product";
            $args1["formObj"]["A".$i++] = isset($posted_data['brand_or_compounded']) ? $posted_data['brand_or_compounded'] == 'branded' ? 'I’m taking a brand name medication' : 'I’m taking a compounded product' : '';

            if(!empty($posted_data['current_dose_info'])) {
                $args1["formObj"]["Q".$i] = "Please tell us the name and dose of the compounded medication you’re taking, as dose conversions can be confusing and we’ll need to complete an extra verification step to confirm accuracy. 1. Concentration – look on your prescription label or vial for something that looks like “20 mg/mL” or “2.5 mg/mL.” There may be several numbers which should all be provided. This shows how strong your medication is. 2. Amount you take – write how much you administer, in units or milliliters (mL).";
                $args1["formObj"]["A".$i++] = sanitize_text_field($posted_data['current_dose_info']);
            }
            
            // additives and titration schedules: asked only when the current medication is compounded
            if($posted_data['brand_or_compounded'] == 'compounded') {
           $args1["formObj"]["Q".$i] = "Have you experienced any of the following side effects from your current medication? (Select all that apply) POSSIBLE ANSWERS: Yes I have experienced fatigue and WOULD like to explore the option of including an additive which may help manage my fatigue symptoms; Yes I have experienced nausea and WOULD like to explore the option of including an additive which may help reduce your nausea; Yes I have experienced muscle loss and WOULD like to explore the option of including an additive which may help to support muscle health; No";
            $args1["formObj"]["A".$i++] = isset($posted_data['current_meds_side_efects']) ? $posted_data['current_meds_side_efects'] == 'Yes' ? 'Yes I have experienced nausea and WOULD like to explore the option of including an additive which may help reduce your nausea' : 'No' : '';



                $args1["formObj"]["Q".$i] = "How are you responding to your medication? POSSIBLE ANSWERS: I’m not feeling any effects and have no side effects; I’m not feeling any effects but I’m having side effects; I’m feeling the effects but have side effects; I’m feeling the effects and have no side effects";
                $args1["formObj"]["A".$i++] = isset($doing_on_your_med_text) ? $doing_on_your_med_text : '';
            

                if($posted_data['doing_on_your_med']=='norespond_nosideef') {
                    $args1["formObj"]["Q".$i] = "Shared decision-making is important to ensure this fits your lifestyle. Would you like to continue your current plan or transition to our Rapid Titration Protocol to increase your dose more quickly? POSSIBLE ANSWERS: I’d like to continue my current plan and discuss adjusting my dose; I’d like to transition to the Rapid Titration Protocol";
                    $args1["formObj"]["A".$i++] = isset($posted_data['increase_or_switch_to_rapid']) ? $posted_data['increase_or_switch_to_rapid'] == "alternative" ? "I’d like to continue my current plan and discuss adjusting my dose" : "I’d like to transition to the Rapid Titration Protocol" : '';
                }

                elseif($posted_data['doing_on_your_med']=='norespond_withsideef' || $posted_data['doing_on_your_med']=='isrespond_withsideef') {
                    $args1["formObj"]["Q".$i] = "Shared decision-making is important to ensure this fits your lifestyle. Would you like to reduce side effects by splitting your dose into smaller twice-weekly injections? POSSIBLE ANSWERS: Yes, I’d like to take a smaller dose TWICE a week; No, I’d like to continue my current ONCE a week dose";
                    $args1["formObj"]["A".$i++] = isset($posted_data['mitigate_side_effects']) ? $posted_data['mitigate_side_effects'] == "biweekly" ? 'Yes, I’d like to take a smaller dose TWICE a week' : 'No, I’d like to continue my current ONCE a week dose' : '';
                }

            }
        
                    

            $args1["formObj"]["Q".$i] = "How would you like to continue your treatment? POSSIBLE ANSWERS: Stay at the same dose or the closest equivalent dose; Increase the dose if a higher one is available, or continue with my current dose if it’s already at the maximum; Decrease my dose";
            /*$args1["formObj"]["A".$i++] = isset($new_dose_text) ? $posted_data['increase_or_switch_to_rapid'] == "rapid" ? 'Increase the dose if a higher one is available, or continue with my current dose if it’s already at the maximum' : $new_dose_text : '';*/
            $args1["formObj"]["A".$i++] = isset($new_dose_text) ? $new_dose_text : '';


            $args1["formObj"]["Q".$i] = "Do you have a photo of your current prescription? We need this image to verify your current dosage. If we’re unable to confirm your prescription, we can only offer the starting dose. POSSIBLE ANSWERS: Yes I have this information; I don’t have this information and I’m okay restarting";
            $args1["formObj"]["A".$i++] = isset($posted_data['current_prescription_picture_yes_no']) ? $posted_data['current_prescription_picture_yes_no'] == 'Yes' ? 'Yes I have this information' : 'I don’t have this information and I’m okay restarting'  : '';

        }
    }

    $args1["formObj"]["Q".$i] = "What other information or questions do you have for the doctor?";
    $args1["formObj"]["A".$i++] = !empty($posted_data['other_info_questions']) ? sanitize_text_field($posted_data['other_info_questions']) : 'None';

    if($trusted_med) {
        $args1["formObj"]["Q".$i] = "Note for the doctor from So So Thin (not written by the patient)";
        $args1["formObj"]["A".$i++] = sst_note_to_doctor($trusted_med['display_name']);
    }

    // Compounded medication: Individualized consent. Brand name medication: only the Standard consent below.
    if(!empty($trusted_med['is_compounded'])) {
        $args1["formObj"]["Q".$i] = "Consent (Individualized Medication Treatment): We are committed to providing individualized care tailored to your unique health needs. As part of our treatment options, we are pleased to consider both FDA-approved, brand name medications and compounded alternatives. Our current evaluation considers: FDA-Approved Brand Name Medications: Zepbound, Mounjaro, Ozempic, Wegovy. Compounded Medications: For patients who may benefit from a more specialized approach, we offer compounded formulations of semaglutide and tirzepatide. These compounded medications can be customized with alternative dosing schedules, alternative dosing frequencies, different routes of administration, and/or additives intended to help reduce side effects commonly seen with the brand name products. Explanation of Compounded Medications: Compounded medications are custom-prepared by licensed pharmacists to better meet an individual patient’s specific needs. Unlike FDA-approved brand name products, compounded medications are not subject to the same rigorous testing and extensive clinical trials. This means that while they offer the advantage of customization, there may be differences in the consistency, efficacy, and safety profiles compared to those of the branded products. Consent and Acknowledgment:  By proceeding with this treatment plan, you acknowledge that: You have been informed of the available treatment options, including both FDA-approved brand name medications and compounded alternatives. You understand that compounded medications are tailored to meet individual needs but are not subjected to the same level of testing as brand name products. Your treatment plan will be determined based on your candidacy and specific health requirements, ensuring the most appropriate therapy for you. Please review this information carefully. If you have any questions or need further clarification regarding your treatment options, do not hesitate to ask our healthcare team. Your health and well-being are our highest priorities, and we are here to support you in making the best-informed decision about your care.";
        $args1["formObj"]["A".$i++] = "I have read and understand the above information and I do consent and wish to move forward with this treatment plan";
    }

    $args1["formObj"]["Q".$i] = "Consent (Truthfulness): Please attest to the following confirming that all information you have provided to us is true and complete. Consent: I verify that I am the patient and that I have answered the questions asked in this intake form. I confirm that I have reviewed and understood all the questions asked of me. I attest that the answers and information I have provided in this questionnaire is true and complete to the best of my knowledge. I understand that it is critical to my health to share complete health information with my doctor. I will not hold the doctor or affiliated medical practice responsible for any oversights or omissions, whether intentional or not, in the information that I provided. POSSIBLE ANSWERS: I acknowledge that I have read and understood the above information; I have read the above information and I do not wish to continue;";
    $args1["formObj"]["A".$i++] = "I have read the above information and I do consent and wish to move forward.";

    if(!empty($trusted_med['is_compounded'])) {
        $args1["formObj"]["Q".$i] = "Consent (GLP-1 and GLP-1/GIP): Indication for Use: You are requesting treatment with a GLP-1 (Ozempic, Wegovy, or compounded semaglutide) or GIP/GLP-1 receptor agonist (Mounjaro, Zepbound, or compounded tirzepatide) medication as part of your treatment plan for the management of weight or obesity. These medications work by mimicking the action of incretin hormones, which help regulate blood sugar levels, promote feeling full, and reduce food intake. Potential Benefits:Weight loss or weight management,Improved blood glucose control,Reduced cardiovascular risk,Potential improvement in overall metabolic health. Potential Side Effects: While these medications can be beneficial, they may also cause side effects.  Although not common, these medications can result in emergency room visits, hospitalizations, or even death. Common and serious side effects include, but are not limited to Common Side Effects: Nausea,Vomiting,Diarrhea,Constipation, Decreased appetite, Indigestion. Serious Side Effects: Pancreatitis (inflammation of the pancreas), Hypoglycemia (low blood sugar) especially when used with other diabetes medications,Gallbladder disease (e.g., gallstones),Kidney problems, Allergic reactions (e.g., rash, itching, swelling), Gastroparesis (paralysis of the bowels). Risks and Considerations:  Pancreatitis: There is a risk of developing pancreatitis. If you experience severe abdominal pain, nausea, or vomiting, you should contact your healthcare provider immediately. Thyroid Tumors: Animal studies have shown an increased risk of thyroid tumors with certain GLP-1 medications. Although this has not been confirmed in humans, please inform your healthcare provider if you have a history of thyroid cancer. Hypoglycemia: When taken with other diabetes medications, particularly insulin or sulfonylureas, there is a risk of low blood sugar. It is important that your provider knows if any of these medications are added to your regimen. Kidney Function: This medication may affect kidney function, particularly in patients with existing kidney disease. Regular monitoring of kidney function may be required. Monitoring and Follow-up: You will require regular follow-up visits to monitor your response to the medication and to assess for any side effects. We may intermittently ask for full-body selfie images to ensure that your reported weight is consistent. I acknowledge the potential benefits, risks, and side effects of GLP-1 or GIP/GLP-1 receptor agonist medications. I understand the importance of regular monitoring and follow-up appointments. I consent to the use of GLP-1 or GIP/GLP-1 receptor agonist medications as part of my treatment plan for overweight or obesity.   POSSIBLE ANSWERS: I acknowledge that I have read and understood the above information; I have read the above information and I do not wish to continue;";
        $args1["formObj"]["A".$i++] = "I have read and understand the above information and I wish to continue.";
    }
    else {
        $args1["formObj"]["Q".$i] = sst_question_text('consent_standard_heading') . ' ' . sst_question_text('consent_standard_content') . " POSSIBLE ANSWERS: I have read and understand the above information and I wish to continue; I have read the above information and I do not wish to continue";
        $args1["formObj"]["A".$i++] = "I have read and understand the above information and I wish to continue";
    }

       //write_log_sst($args1); 
      //wc_add_notice('Your order could not be processed. Please check your details and try again.', 'error');

      $image_fields = [];
        if(!empty($posted_data['prescription_picture'])) {
            $image_fields['prescription_picture'] = $posted_data['prescription_picture'];
        }
        if(!empty($posted_data['id_photo_front'])) {
            $image_fields['id_photo_front'] = $posted_data['id_photo_front'];
        }        
        if(!empty($posted_data['id_photo_back'])) {
             $image_fields['id_photo_back'] = $posted_data['id_photo_back'];
        }
        if(!empty($posted_data['full_body_image'])) {
             $image_fields['full_body_image'] = $posted_data['full_body_image'];
        }

      //store payload Data and image fields in order meta        
        $order->update_meta_data('api_payload_data', serialize($args1));  
        $order->update_meta_data('api_image_fields', $image_fields);    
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