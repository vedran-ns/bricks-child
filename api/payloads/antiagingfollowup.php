<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );


    
    $product_name = '';
    $med_id =  '';    
    $product_med_str = '';
    $product_med_qty =  '';
    $product_med_ref = '';         
    $visit_type =  '';
    $pharmacy_id = '';

    $antiaging_order = false;

    foreach( $order->get_items( 'line_item' ) as $item_id => $item ) { 

        if( isset($item['product_id']) && has_term( 'antiaging', 'product_cat', $item['product_id'] ) ) {
            $antiaging_order = true;            

            $product_id = $item->get_variation_id() ?: $item->get_product_id();
            $antiaging_product    = wc_get_product( $product_id );

            if ( ! $antiaging_product ) {
                continue;
            }

            $meta_id     = $antiaging_product->is_type('variation') ? $antiaging_product->get_parent_id() : $antiaging_product->get_id();
            $pharmacy_id = get_post_meta( $meta_id, 'medicine_pharmacy_id', true ); 
            $visit_type = 'antiAgingFollowup';
    
            $product_med_ref = get_post_meta( $product_id, 'medicine_refills', true );
            $product_name = !empty( get_post_meta( $product_id, 'medicine_favname', true ) ) ? get_post_meta( $product_id, 'medicine_favname', true )  : $antiaging_product->get_name() ;
            $med_id =  $antiaging_product->get_sku();    
            $product_med_str = get_post_meta( $product_id, 'medicine_strength', true );
            $product_med_qty =  get_post_meta( $product_id, 'medicine_quantity', true );
                    
            break;
        }        

    }

    //if a antiaging product is not in the order, then do not continue executing the following code
    if( !$antiaging_order ) return;
    
    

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

    $args1["formObj"]["Q".$i] = "Consent (Informed Consent Statement): Indication for Use:  You are requesting treatment with one or more lifestyle-enhancement therapies including MIC+B12 injections, Vitamin B12 (cobalamin), Glutathione, NAD+ (Nicotinamide Adenine Dinucleotide), and/or Metformin to support metabolism, enhance energy production, promote cellular health, and potentially provide anti-aging benefits. These therapies are not intended for treatment of any specific medical condition. Purpose of This Consent: This form ensures you understand:  •The reason for prescribing these products •Their potential benefits and risks •The off-label status of certain components •The monitoring and follow-up plan  •Your responsibilities during treatment. Background Information: •MIC+B12 combines lipotropic agents (Methionine, Inositol, Choline) with Vitamin B12 to aid fat metabolism and boost energy. •Vitamin B12 (cobalamin) is essential for red blood cell production, neurological function, and DNA synthesis. Deficiency can arise from dietary insufficiency (e.g., vegan diets), malabsorption, or interactions with medications such as Metformin or proton-pump inhibitors. •Glutathione is a natural antioxidant that reduces oxidative stress, supports detoxification, and enhances immune function. •NAD+ is a coenzyme vital for mitochondrial energy production, DNA repair, and overall cellular health. •Metformin is a prescription medication for type 2 diabetes that is being studied off-label for metabolic and anti-aging effects. Off-Label Use Notice: Glutathione, NAD+, and Metformin are not FDA-approved for wellness or anti-aging indications. Their use in this program is off-label, intended solely for health optimization and lifestyle enhancement. Potential Benefits: •MIC+B12: Enhanced metabolism and fat burning •Vitamin B12: Improved energy, neurological health, and cognitive function •NAD+: Increased cellular energy and mitochondrial function •Glutathione: Detoxification and antioxidant protection •Metformin: Improved insulin sensitivity and metabolic efficiency •All therapies: Increased vitality, reduced fatigue, and potential anti-aging effects. Potential Risks and Side Effects: •MIC+B12 (Common: Injection-site redness, swelling, pain; nausea; mild diarrhea, - Serious: Allergic reaction (rash, itching, breathing difficulty); elevated liver enzymes; rare injection-site infection), •Vitamin B12 (Common: Mild diarrhea; skin rash or itching; headache; nausea, - Rare: Severe allergic reactions (anaphylaxis); hypokalemia with rapid correction; exacerbation of acne or rosacea), •Glutathione (Common: GI discomfort; headache; skin reactions (rash, itching), - Rare: Allergic reaction; localized skin lightening),  •NAD+ (Common: Nausea; fatigue; flushing; headache; abdominal cramping; dizziness, - Less common: Anxiety; sweating; muscle cramps; injection-site pain or swelling), •Metformin (Common: GI upset (nausea, bloating, diarrhea), - Rare but serious: Lactic acidosis (especially with kidney or liver impairment); long-term vitamin B12 deficiency). Risks and Considerations: •Allergic Reactions: Discontinue treatment and seek immediate care if you experience rash, swelling, or breathing difficulty. •Kidney Function: Use Metformin cautiously with impaired kidney function. •Supplement Interactions: Disclose all medications and supplements to avoid interactions, particularly those affecting absorption of Vitamin B12. Monitoring and Follow-Up: •Attend all scheduled follow-up visits for assessment of therapy response and side-effect monitoring. Patient Responsibilities: By consenting to these therapies, you agree to: •Follow the prescribed treatment plan exactly •Report new or worsening symptoms promptly •Avoid altering dosage or frequency without medical approval •Attend all recommended follow-up appointments •Inform your provider of any changes in medications, supplements, or health status. Patient Acknowledgment and Consent: •I have read and understood the information provided in this consent form. •I understand the potential risks and benefits of using this product and the off-label nature of this treatment. •I agree to adhere to the monitoring plan and to inform my healthcare provider of any side effects or concerns. By selecting below, I voluntarily consent to the use of this product for the treatment of my symptoms.  POSSIBLE ANSWERS: I have read the above information, I understand the risks and would like to proceed; I have read the above information and I do not wish to continue.";
    $args1["formObj"]["A".$i++] = "I have read the above information, I understand the risks and would like to proceed";    
    
      
      //store payload Data and image fields in order meta        
        $order->update_meta_data('api_payload_data', serialize($args1));  
           
        $order->save();

        write_log_sst($args1, 'beluga-log');         

         