<?php
    defined( 'ABSPATH' ) || die( "Can't access directly" );

add_action('rest_api_init', function () {
    register_rest_route('medics/v1', '/get-medics', [
        'methods' => 'GET',
        'callback' => function ($request) {
            $protocol_type = sanitize_text_field($request->get_param('protocol_type'));
            $current_dose = sanitize_text_field($request->get_param('current_dose'));
            $regime_type = sanitize_text_field($request->get_param('regime_type'));
            $new_dose_prefer = sanitize_text_field($request->get_param('new_dose_prefer'));
            $rows = get_google_sheet_row_by_product($protocol_type, $current_dose, $regime_type, $new_dose_prefer);

            // Interaction question on checkout: the patient must not be offered Foundayo.
            if ( '1' === (string) $request->get_param('avoid_foundayo') && ! isset($rows['error']) ) {
                $rows = array_values(array_filter($rows, fn($row) => stripos($row['parsed']['medicine_name'], 'Foundayo') === false));
            }
            if ( isset($rows['error']) ) return $rows;

            return array_map(function ($row) {
                $row['image'] = sst_get_med_image($row['original_row']['Medicine Id']);
                return $row;
            }, $rows);
        },
        'permission_callback' => '__return_true',
    ]);
});


/*###########################  Med catalog sync (Google Sheet -> cache -> snapshot fallback)  ###########################*/

/**
 * Google service account key for reading the sheet. Stored in the database (Beluga settings page),
 * because a file inside the theme can be downloaded by anyone.
 *
 * @return array Decoded key, or an empty array when none is saved.
 */
function sst_get_google_service_account() {
    $key = get_option( 'sst_google_service_account', array() );
    return is_array( $key ) ? $key : array();
}

/**
 * Validate and save a pasted service account key (the full content of Google's JSON file).
 *
 * @param string $json Unslashed JSON text.
 * @return true|WP_Error The previously saved key is kept on error.
 */
function sst_save_google_service_account( $json ) {
    $key = json_decode( trim( $json ), true );

    if ( ! is_array( $key ) ) {
        return new WP_Error( 'sst_google_key', 'it is not valid JSON. Paste the full content of the downloaded file, from the first { to the last }.' );
    }
    if ( 'service_account' !== ( $key['type'] ?? '' ) || ! is_email( $key['client_email'] ?? '' ) || empty( $key['private_key'] ) ) {
        return new WP_Error( 'sst_google_key', 'it is not a service account key. Create a JSON key for a service account in Google Cloud.' );
    }
    if ( ! is_string( $key['private_key'] ) || ! openssl_pkey_get_private( $key['private_key'] ) ) {
        return new WP_Error( 'sst_google_key', 'the private key inside it is damaged or incomplete. Copy the file content again.' );
    }

    update_option( 'sst_google_service_account', $key, false );
    return true;
}

/**
 * Fetch and validate the med catalog from the Google Sheet.
 * Rows missing data required by the Beluga payload are skipped and reported
 * in the 'sst_med_catalog_last_sync' option (shown on the Beluga settings page).
 *
 * @return array|WP_Error Parsed catalog rows, or WP_Error on failure.
 */
function sst_fetch_med_catalog_from_google() {

    $spreadsheetId = get_option( 'external_source_sheet', '' );
    if ( empty( $spreadsheetId ) ) {
        return new WP_Error( 'sst_no_sheet_id', 'Google Spreadsheet ID is not configured (Beluga settings page).' );
    }

    $service_account = sst_get_google_service_account();
    if ( empty( $service_account ) ) {
        return new WP_Error( 'sst_no_google_key', 'The Google service account key is not saved (Beluga settings page).' );
    }

    $theme_api_path = get_stylesheet_directory() . '/api';
    require_once $theme_api_path . '/vendor/autoload.php';

    try {
        $client = new \Google_Client();
        $client->setAuthConfig( $service_account );
        $client->addScope( Google_Service_Sheets::SPREADSHEETS_READONLY );

        $service  = new Google_Service_Sheets( $client );
        $response = $service->spreadsheets_values->get( $spreadsheetId, 'Sheet1!A2:P' );
        $rows     = $response->getValues();
    } catch ( Exception $e ) {
        return new WP_Error( 'sst_google_error', $e->getMessage() );
    }

    if ( empty( $rows ) ) {
        return new WP_Error( 'sst_empty_sheet', 'The Google Sheet returned no rows.' );
    }

    $columns = [ 'Favorite Name', 'Medicine Id', 'Medication', 'Type', 'Strength', 'Sig', 'Quantity', 'Dispense', 'Refills', 'Days', 'Category', 'Pharmacy Notes', 'Visit Type', 'Pharmacy ID', 'Price', 'Additive' ];
    // hard requirements: without these the dropdown entry / price / med lookups are broken -> row is SKIPPED
    $hard_required = [ 'Favorite Name', 'Medicine Id' ];
    // soft requirements: the Beluga visit payload needs these -> row is KEPT but reported as a warning
    $soft_required = [ 'Strength', 'Quantity', 'Refills', 'Category', 'Visit Type', 'Pharmacy ID' ];

    $parsed_rows = [];
    $skipped     = [];
    $warnings    = [];

    foreach ( $rows as $index => $row ) {
        $sheet_row = $index + 2; // data starts at A2

        $original = [];
        foreach ( $columns as $col_i => $col_name ) {
            $original[ $col_name ] = isset( $row[ $col_i ] ) ? trim( (string) $row[ $col_i ] ) : '';
        }

        // silently skip fully empty rows
        if ( '' === implode( '', $original ) ) {
            continue;
        }

        $row_name = '' !== $original['Favorite Name'] ? $original['Favorite Name'] : '(no name)';

        $missing_hard = [];
        foreach ( $hard_required as $req ) {
            if ( '' === $original[ $req ] ) {
                $missing_hard[] = $req;
            }
        }
        if ( ! is_numeric( $original['Price'] ) || floatval( $original['Price'] ) <= 0 ) {
            $missing_hard[] = 'Price';
        }

        if ( ! empty( $missing_hard ) ) {
            $skipped[] = 'Sheet row ' . $sheet_row . ' "' . $row_name . '": missing/invalid ' . implode( ', ', $missing_hard );
            continue;
        }

        // soft validation applies ONLY to weightloss rows — they feed the prefered_dose dropdown
        // and the weightloss Beluga payload. Other product types (hairloss/antiaging/acne) are
        // sold directly as WooCommerce products and their payload uses product meta, not the sheet.
        $is_weightloss_row = ( 0 === stripos( $original['Visit Type'], 'weightloss' ) ) || ( 0 === stripos( $original['Category'], 'weightloss' ) );

        if ( $is_weightloss_row ) {
            $missing_soft = [];
            foreach ( $soft_required as $req ) {
                if ( '' === $original[ $req ] ) {
                    $missing_soft[] = $req;
                }
            }
            if ( ! empty( $missing_soft ) ) {
                $warnings[] = 'Sheet row ' . $sheet_row . ' "' . $row_name . '": empty ' . implode( ', ', $missing_soft );
            }
        }

        $parsed_rows[] = [
            'original_row' => $original,
            'parsed'       => parse_favorite_name( $original['Favorite Name'] ),
        ];
    }

    if ( ! empty( $skipped ) && function_exists( 'write_log_sst' ) ) {
        write_log_sst( 'Med catalog sync: skipped ' . count( $skipped ) . ' row(s): ' . implode( ' | ', $skipped ), 'beluga-log' );
    }

    if ( empty( $parsed_rows ) ) {
        return new WP_Error( 'sst_no_valid_rows', 'No valid product rows found in the Google Sheet.' );
    }

    update_option( 'sst_med_catalog_last_sync', [
        'time'      => time(),
        'status'    => 'ok',
        'row_count' => count( $parsed_rows ),
        'skipped'   => $skipped,
        'warnings'  => $warnings,
    ], false );

    return $parsed_rows;
}


/**
 * Get the med catalog with layered fallback:
 *   transient cache (25 h) -> live Google Sheet -> last good snapshot.
 * The snapshot keeps checkout working even while Google is unreachable.
 *
 * @param bool $force_refresh Skip the cache and fetch fresh data from the Google Sheet.
 * @return array Parsed catalog rows (empty array only if Google fails AND no snapshot exists).
 */
function sst_get_med_catalog( $force_refresh = false ) {

    if ( ! $force_refresh ) {
        $cached = get_transient( 'parsed_rows_glp1' );
        if ( ! empty( $cached ) ) {
            return $cached;
        }
    }

    $fresh = sst_fetch_med_catalog_from_google();

    if ( ! is_wp_error( $fresh ) ) {
        // cache TTL (25 h) is longer than the daily background sync interval, so the cache stays warm
        set_transient( 'parsed_rows_glp1', $fresh, DAY_IN_SECONDS + HOUR_IN_SECONDS );
        update_option( 'sst_med_catalog_snapshot', [ 'rows' => $fresh, 'synced_at' => time() ], false );
        return $fresh;
    }

    update_option( 'sst_med_catalog_last_sync', [
        'time'   => time(),
        'status' => 'error',
        'error'  => $fresh->get_error_message(),
    ], false );

    if ( function_exists( 'write_log_sst' ) ) {
        write_log_sst( 'Med catalog sync FAILED: ' . $fresh->get_error_message() . ' - serving the last good snapshot instead.', 'beluga-log' );
    }

    // fallback: last good snapshot
    $snapshot = get_option( 'sst_med_catalog_snapshot' );
    if ( ! empty( $snapshot['rows'] ) ) {
        // short-lived cache so we do not hammer the Google API on every request while it is down
        set_transient( 'parsed_rows_glp1', $snapshot['rows'], 5 * MINUTE_IN_SECONDS );
        return $snapshot['rows'];
    }

    return [];
}

/**
 * Loose comparison for sheet vs product values:
 * numeric-aware, case-insensitive, whitespace-normalized.
 */
function sst_values_match( $a, $b ) {
    $a = trim( preg_replace( '/\s+/u', ' ', (string) $a ) );
    $b = trim( preg_replace( '/\s+/u', ' ', (string) $b ) );
    if ( is_numeric( $a ) && is_numeric( $b ) ) {
        return abs( floatval( $a ) - floatval( $b ) ) < 0.0001;
    }
    return 0 === strcasecmp( $a, $b );
}


/**
 * Compare every Google Sheet column with the matching WooCommerce product/variation
 * (matched by SKU == Medicine Id). Any difference (price or any other field) is stored
 * in the 'sst_catalog_product_diff' option and shown on the Beluga settings page.
 * Covers ALL product types — for weightloss the sheet is currently the payload source,
 * but product meta is maintained in parallel and will become the source in the future.
 */
function sst_compare_catalog_with_products( $rows ) {

    if ( ! function_exists( 'wc_get_product_id_by_sku' ) ) return;

    // sheet column -> product/variation level meta key
    $meta_map = [
        'Favorite Name'  => 'medicine_favname',
        'Strength'       => 'medicine_strength',
        'Quantity'       => 'medicine_quantity',
        'Refills'        => 'medicine_refills',
        'Days'           => 'medicine_days',
        'Sig'            => 'medicine_sig',
        'Category'       => 'medicine_category',
        'Dispense'       => 'medicine_dispense',
        'Pharmacy Notes' => 'medicine_pharmacy_notes',
    ];
    // sheet column -> meta key stored on the PARENT product (for variations)
    $parent_meta_map = [
        'Visit Type'  => 'medicine_visit_type',
        'Pharmacy ID' => 'medicine_pharmacy_id',
    ];

    $mismatches           = [];
    $rows_without_product = [];

    foreach ( $rows as $row ) {
        $orig   = $row['original_row'];
        $med_id = $orig['Medicine Id'];
        if ( '' === $med_id ) continue;

        $product_id = wc_get_product_id_by_sku( $med_id );
        $product    = $product_id ? wc_get_product( $product_id ) : false;

        if ( ! $product ) {
            $rows_without_product[] = $orig['Favorite Name'];
            continue;
        }

        $parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id;
        $diffs     = [];

        if ( ! sst_values_match( $orig['Price'], $product->get_price() ) ) {
            $diffs[] = 'Price: sheet "' . $orig['Price'] . '" vs product "' . $product->get_price() . '"';
        }

        foreach ( $meta_map as $col => $meta_key ) {
            $prod_val = get_post_meta( $product_id, $meta_key, true );
            if ( ! sst_values_match( $orig[ $col ], $prod_val ) ) {
                $diffs[] = $col . ': sheet "' . $orig[ $col ] . '" vs product "' . $prod_val . '"';
            }
        }

        foreach ( $parent_meta_map as $col => $meta_key ) {
            $prod_val = get_post_meta( $parent_id, $meta_key, true );
            if ( ! sst_values_match( $orig[ $col ], $prod_val ) ) {
                $diffs[] = $col . ': sheet "' . $orig[ $col ] . '" vs product "' . $prod_val . '"';
            }
        }

        if ( ! empty( $diffs ) ) {
            $mismatches[] = $orig['Favorite Name'] . ' (SKU ' . $med_id . ', product #' . $product_id . '): ' . implode( ' | ', $diffs );
        }
    }

    update_option( 'sst_catalog_product_diff', [
        'time'                 => time(),
        'mismatches'           => $mismatches,
        'rows_without_product' => $rows_without_product,
    ], false );

    if ( ! empty( $mismatches ) && function_exists( 'write_log_sst' ) ) {
        write_log_sst( 'Sheet vs product data: ' . count( $mismatches ) . ' product(s) differ from the Google Sheet. See the Beluga settings page for details.', 'beluga-log' );
    }
}


/**
 * Validate hairloss / anti-aging / acne products via their META DATA (not the sheet).
 * These are bought directly from the product page (no prefered_dose field) and their
 * Beluga payload is built from product meta, so the meta must be complete:
 * SKU (medId), Strength, Quantity, Refills on the product/variation
 * + Pharmacy ID and Visit Type on the parent product.
 */
function sst_audit_treatment_products_meta() {

    if ( ! function_exists( 'wc_get_product' ) ) return;

    $issues = [];

    $product_ids = get_posts( [
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'tax_query'      => [
            [
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => [ 'hairloss', 'antiaging', 'acne' ],
            ],
        ],
    ] );

    foreach ( $product_ids as $pid ) {
        if ( has_term( 'beluga-fee', 'product_cat', $pid ) ) continue; // medical review fee products carry no med data

        $product = wc_get_product( $pid );
        if ( ! $product ) continue;

        $parent_missing = [];
        if ( '' === trim( (string) get_post_meta( $pid, 'medicine_pharmacy_id', true ) ) ) $parent_missing[] = 'Pharmacy ID';
        if ( '' === trim( (string) get_post_meta( $pid, 'medicine_visit_type', true ) ) )  $parent_missing[] = 'Visit Type';

        $targets = $product->is_type( 'variable' ) ? $product->get_children() : [ $pid ];

        foreach ( $targets as $tid ) {
            $target = ( $tid === $pid ) ? $product : wc_get_product( $tid );
            if ( ! $target ) continue;

            $missing = $parent_missing;
            if ( '' === (string) $target->get_sku() ) $missing[] = 'SKU (Medicine Id)';
            foreach ( [ 'medicine_strength' => 'Strength', 'medicine_quantity' => 'Quantity', 'medicine_refills' => 'Refills' ] as $meta_key => $label ) {
                if ( '' === trim( (string) get_post_meta( $tid, $meta_key, true ) ) ) $missing[] = $label;
            }

            if ( ! empty( $missing ) ) {
                $issues[] = $target->get_name() . ' (#' . $tid . '): missing ' . implode( ', ', $missing );
            }
        }
    }

    update_option( 'sst_product_meta_audit', [ 'time' => time(), 'issues' => $issues ], false );

    if ( ! empty( $issues ) && function_exists( 'write_log_sst' ) ) {
        write_log_sst( 'Treatment product meta audit: ' . count( $issues ) . ' product(s) with missing Beluga med data. See the Beluga settings page.', 'beluga-log' );
    }
}


/**
 * Run both catalog audits (sheet vs product comparison + treatment product meta check).
 * Called from the background sync job and the "Sync Product Data Now" button —
 * NOT from inline frontend cache refreshes, to keep checkout fast.
 */
function sst_run_catalog_audits( $rows = null ) {
    if ( null === $rows ) {
        $rows = sst_get_med_catalog();
    }
    if ( ! empty( $rows ) ) {
        sst_compare_catalog_with_products( $rows );
    }
    sst_audit_treatment_products_meta();
}


/** Product names in the sheet that belong to one active ingredient. */
function sst_medics_for($medicine_name) {
    $map = [
        'semaglutide' => ['Ozempic', 'Wegovy', 'Semaglutide'],
        'tirzepatide' => ['Zepbound', 'Mounjaro', 'Tirzepatide'],
        'foundayo'    => ['Foundayo'],
    ];
    return $map[strtolower($medicine_name)] ?? [];
}


/**
 * How a medication is taken: 'tablet' or 'injection'.
 * Comes from the sheet's Dispense column (tablet / milliliter / pen needle / each), never from the
 * milligrams: the same number can be a tablet or an injection (e.g. semaglutide 1.5mg).
 */
function sst_med_form($row) {
    return strtolower(trim($row['original_row']['Dispense'] ?? '')) === 'tablet' ? 'tablet' : 'injection';
}


function get_google_sheet_row_by_product($protocol_type, $current_dose, $regime_type, $new_dose_prefer = null) {

    try {
		//load the med catalog (transient cache -> Google Sheet -> snapshot fallback)
		$parsed_rows = sst_get_med_catalog();
		if ( empty($parsed_rows) ) return [];

		$branded_rows = array_filter($parsed_rows, fn($row) => $row['original_row']['Type'] === 'med');
        
         /*if ($protocol_type === 'standard') {
             $parsed_rows = $branded_rows;
        }*/
		
        if ($protocol_type === 'individual' ) {			
			
			if($regime_type === 'alternative')
            $parsed_rows = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'alternative');
			
			if($regime_type === 'biweekly')
            $parsed_rows = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'biweekly');
			
			if($regime_type === 'rapid')
            $parsed_rows = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'rapid');			
			
			/*if($regime_type === 'standard')
            $parsed_rows = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'standard' && $row['original_row']['Type'] === 'compound');*/
		}
        
        // Rule 1: lowest dose standard
        /*if ($protocol_type === 'standard' && $regime_type === 'standard' && $current_dose === 'lowest') {
            $standard = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'standard');          
			return get_lowest_dose_rows($standard);
        }

        // Rule 2: lowest dose alternative
        if ($protocol_type === 'individual' && $regime_type === 'alternative' && $current_dose === 'lowest') {
            $alternatives = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'alternative');
            $lowest_alt = get_lowest_dose_rows($alternatives);

            if (!empty($lowest_alt)) return $lowest_alt;

            $standard_regime = array_filter($parsed_rows, fn($row) => $row['parsed']['regime_type'] === 'standard');
            return get_lowest_dose_rows($standard_regime);
        }*/
        
        // Rule 3: starter doses
        if ( in_array($current_dose, ['starter','starter-semaglutide','starter-tirzepatide','starter-foundayo','starter-branded','starter-compound','starter-b6','starter-tablet', 'starter-injection', 'starter-no-foundayo'] ) ) {

            if(in_array($current_dose, ['starter-semaglutide','starter-tirzepatide','starter-foundayo'])) {

                $medicine_name = ucfirst(explode('-', $current_dose)[1]);
                $medics = sst_medics_for($medicine_name);
                $filtered_rows = [];
                $starter_doses = [];
                foreach ($medics as $medic) {
                    $filtered_rows = array_filter(array_merge($parsed_rows,$branded_rows), fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && stripos($row['original_row']['Favorite Name'], 'starter') !== false);
                    $starter_doses  = array_merge($filtered_rows, $starter_doses);
                }
                return sst_dedupe_rows_by_med_id($starter_doses);
            }
			
			elseif( 'starter-branded' == $current_dose ) {
				 return array_values(array_filter($branded_rows, function($row) {
					return stripos($row['original_row']['Favorite Name'], 'starter') !== false;
				}));
			}
			elseif('starter-compound' == $current_dose) {
				$compounded = array_values(array_filter($parsed_rows, function($row) {
					return stripos($row['original_row']['Favorite Name'], 'starter') !== false && $row['original_row']['Type'] === 'compound';
				}));
				if ($compounded) return $compounded;
				// no compounded medication on offer: show the other starting doses instead of an empty list
				return sst_dedupe_rows_by_med_id(array_filter($branded_rows, fn($row) => stripos($row['original_row']['Favorite Name'], 'starter') !== false));
			}
			elseif('starter-b6' == $current_dose) {
				 return array_values(array_filter($parsed_rows, function($row) {
					return stripos($row['original_row']['Favorite Name'], 'starter') !== false && $row['original_row']['Additive'] === 'B6';
				}));
			}
			elseif('starter-tablet' == $current_dose) {
				 return array_values(array_filter($parsed_rows, function($row) {
					return stripos($row['original_row']['Favorite Name'], 'starter') !== false && $row['original_row']['Dispense'] === 'tablet';
				}));
			}
			elseif('starter-injection' == $current_dose) {
				 return array_values(array_filter($parsed_rows, function($row) {
					return stripos($row['original_row']['Favorite Name'], 'starter') !== false && $row['original_row']['Dispense'] !== 'tablet';
				}));
			}
			elseif('starter-no-foundayo' == $current_dose) {
				 return array_values(array_filter($parsed_rows, function($row) {
					return stripos($row['original_row']['Favorite Name'], 'starter') !== false && $row['original_row']['Dispense'] == 'tablet' && $row['parsed']['medicine_name'] !== 'Foundayo';
				}));
			}
			else {
				 return sst_dedupe_rows_by_med_id(array_filter( array_merge( $parsed_rows, $branded_rows ), function($row) {
                	return stripos($row['original_row']['Favorite Name'], 'starter') !== false;
            	}));
			}
			
           

        }

        // Rule 4: new dose patient prefer (increase, decrease, same) standard
        if ( $current_dose !== 'starter' && !empty($new_dose_prefer)) {
            $medicine_name = '';
            $dose = '';
            if (preg_match('/^([A-Za-z\s]+?)\s((\d+(\.\d+)?mg(\/\d+(\.\d+)?mg)?)|starter)/i', $current_dose, $matches)) {
                $medicine_name = trim($matches[1]);
                $dose = strtolower(trim($matches[2]));
            }

            $medics = sst_medics_for($medicine_name);

            // The dose answer says how the patient takes it ("Semaglutide 1.5mg tablet"). Tablets and
            // injections are separate dose ladders, so only that form may be offered.
            if (preg_match('/\b(tablet|injection)\b/i', $current_dose, $form_match)) {
                $form = strtolower($form_match[1]);
                $parsed_rows  = array_filter($parsed_rows, fn($row) => sst_med_form($row) === $form);
                $branded_rows = array_filter($branded_rows, fn($row) => sst_med_form($row) === $form);

                if ('same' === $new_dose_prefer) {
                    return sst_same_or_closest_dose(array_merge($branded_rows, $parsed_rows), $medics, $dose);
                }
            }

            $next_doses = [];
			
			//$next_doses  = array_merge(get_next_dose( $branded_rows,$dose,$new_dose_prefer), $next_doses);
			
            foreach ($medics as $medic) {
                
                $branded_rows_filtered = array_filter($branded_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false ); 
				$next_doses  = array_merge(get_next_dose( $branded_rows_filtered,$dose,$new_dose_prefer), $next_doses);
				
                if( 'increase' == $new_dose_prefer ) {
					$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false);
					/*$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && $row['parsed']['titration']); 
					if(empty(get_next_dose( $filtered_rows,$dose,$new_dose_prefer))) {
						$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && !$row['parsed']['titration']); 
					}*/
				}
				else if( 'same' == $new_dose_prefer ) {
					/*$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && !$row['parsed']['titration'] && $row['parsed']['dose'] == $dose ); 					 
					if(empty($filtered_rows)) {
						$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && !$row['parsed']['titration']); 						
						$next_doses  = array_merge(get_next_dose( $filtered_rows,$dose,'increase'), $next_doses);										
					}*/
					$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && $row['parsed']['dose'] == $dose ); 					 
					if(empty($filtered_rows)) {		
						$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false); 									
						$next_doses  = array_merge(get_next_dose( $filtered_rows,$dose,'increase'), $next_doses);										
					}
				}
				else if('decrease' == $new_dose_prefer) {
					/*$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false && !$row['parsed']['titration']); 	*/
					$filtered_rows = array_filter($parsed_rows, fn($row) => stripos($row['parsed']['medicine_name'], $medic) !== false); 
					$next_doses  = array_merge(get_next_dose( $filtered_rows,$dose,'decrease'), $next_doses);
					//error_log(print_r($next_doses,true));
					$last_added_dose = !empty($next_doses) ? $next_doses[array_key_last($next_doses)]['parsed']['dose'] : $dose;
					if($dose != $last_added_dose ) {
						$next_lower_dose =  floatval(str_ireplace('mg', '', $last_added_dose ));
						$next_doses  = array_merge(get_next_dose( $filtered_rows,$next_lower_dose,'decrease'), $next_doses);
					}
				}
				
				if('decrease' != $new_dose_prefer)
                $next_doses  = array_merge(get_next_dose( $filtered_rows,$dose,$new_dose_prefer), $next_doses);
            }
          

            // De-duplicate by Medicine Id: the same med must never appear twice in the dropdown.
            // (The decrease branch can add the same lowest-dose group twice when all compounded
            // doses share one numeric value, e.g. Tirzepatide/B6 rows all parse to 1.5mg.)
            return sst_dedupe_rows_by_med_id($next_doses);

            /*$filtered_rows = array_filter($parsed_rows, fn($row) => in_array($row['parsed']['medicine_name'],$medics));
            return get_next_higher_dose($filtered_rows,$dose);*/
        }

        // Default response
        return $parsed_rows;

    } catch (Exception $e) {
        return ['error' => $e->getMessage()];
    }
}




/**
 * Remove duplicate rows by Medicine Id, preserving the first occurrence and order.
 * Medicine Id is the unique med identifier (SKU / medId sent to Beluga), so the same
 * id appearing more than once in the dose list is always a bug.
 */
function sst_dedupe_rows_by_med_id($rows) {
    $seen = [];
    $unique = [];
    foreach ($rows as $row) {
        $med_id = $row['original_row']['Medicine Id'] ?? '';
        if ('' === $med_id) {
            $unique[] = $row; // keep rows without an id rather than collapsing them all into one
            continue;
        }
        if (isset($seen[$med_id])) {
            continue;
        }
        $seen[$med_id] = true;
        $unique[] = $row;
    }
    return array_values($unique);
}


/**
 * Answers to "When did you last take your prescribed weight loss medication?"
 */
function sst_last_taken_answers() {
    return [
        'past_week' => 'Within the past week',
        'past_two_weeks' => 'Within the past two weeks',
        'past_month' => 'Within the past month',
        'over_month' => 'It has been over a month',
        'over_2_months' => 'It has been over 2 months',
    ];
}

/**
 * Text sent to Beluga for the patient's current dose, e.g. "Semaglutide 1.5mg tablet"
 * -> "Oral Wegovy (semaglutide) 1.5 mg daily", so the provider always sees tablet or injection.
 * $standard_wording = the exact answers of Beluga's Standard questionnaire (new patients). Follow-up
 * patients can also be on compounded doses or twice weekly, so theirs has no brand list and no "weekly".
 */
function sst_dose_answer_text($answer, $standard_wording = true) {
    if (!preg_match('/^(Semaglutide|Tirzepatide|Foundayo) ([\d.]+)mg (injection|tablet)$/i', (string) $answer, $m)) {
        return in_array($answer, [null, '', '0'], true) ? '' : sanitize_text_field($answer);
    }
    $medicine = strtolower($m[1]);
    $mg = (string) floatval($m[2]);

    if ('foundayo' === $medicine) return "Foundayo (orforglipron) {$mg} mg daily";
    if ('semaglutide' === $medicine && 'tablet' === strtolower($m[3])) return "Oral Wegovy (semaglutide) {$mg} mg daily";
    if (!$standard_wording) return ucfirst($medicine) . " injection {$mg} mg";
    if ('tirzepatide' === $medicine) return "Tirzepatide/Mounjaro/Zepbound {$mg} mg weekly";
    if (in_array($mg, ['1.5', '1.7'], true)) return 'Semaglutide/Wegovy injection 1.5 or 1.7 mg weekly';
    if ('2.4' === $mg) return 'Semaglutide/Wegovy injection 2.4 mg weekly';
    return "Semaglutide/Ozempic/Wegovy injection {$mg} mg weekly";
}


/**
 * "Stay at the same dose or equivalent dose": rows with exactly that dose, or, when nobody sells it
 * (e.g. a compounded 1.12mg), the numerically closest one. On a tie the lower dose wins.
 * Titration packs (1.5mg/3mg) are not a "same dose".
 */
function sst_same_or_closest_dose($rows, $medics, $dose) {
    $wanted = floatval($dose);
    $by_dose = [];
    foreach ($rows as $row) {
        $name = $row['parsed']['medicine_name'];
        $value = floatval($row['parsed']['dose']);
        $is_medic = array_filter($medics, fn($medic) => stripos($name, $medic) !== false);
        if (!$is_medic || $value <= 0 || !empty($row['parsed']['titration'])) continue;
        $by_dose[number_format($value, 2, '.', '')][] = $row;
    }
    if (empty($by_dose)) return [];

    $closest = null;
    foreach (array_keys($by_dose) as $key) {
        $distance = round(abs((float) $key - $wanted), 4);
        if (null === $closest || $distance < $closest[0] || ($distance === $closest[0] && (float) $key < (float) $closest[1])) {
            $closest = [$distance, $key];
        }
    }
    return sst_dedupe_rows_by_med_id($by_dose[$closest[1]]);
}


function get_next_dose($filtered_rows, $current_dose_str,$new_dose_prefer) {
    if (empty($filtered_rows)) return [];

    // Normalize current dose to float
    $current_dose_value = floatval(str_ireplace('mg', '', $current_dose_str));

    // Build array of numeric doses
    $dose_map = [];

    foreach ($filtered_rows as $row) {
        $parsed = $row['parsed'];        

        $dose_value = floatval(str_ireplace('mg', '', $parsed['dose']));
        if ($dose_value <= 0) continue;

        $dose_map[] = [
            'dose_value' => $dose_value,
            'row' => $row
        ];
    }

    if('increase' == $new_dose_prefer) {
        // Sort doses ascending
        usort($dose_map, fn($a, $b) => $a['dose_value'] <=> $b['dose_value']);
    }
    elseif ('decrease' == $new_dose_prefer) {
        // Sort doses descending
        usort($dose_map, fn($a, $b) => $b['dose_value'] <=> $a['dose_value']);
    }

    // Group rows by dose value
    $grouped = [];
    foreach ($dose_map as $item) {
        $key = number_format($item['dose_value'], 2, '.', '');
        $grouped[$key][] = $item['row'];
    }

    
    // Find the next higher or lower dose 
    foreach (array_keys($grouped) as $dose_val) {
        if ( ((float)$dose_val > $current_dose_value && 'increase' == $new_dose_prefer) 
            || 
            ((float)$dose_val < $current_dose_value && 'decrease' == $new_dose_prefer) ) {
            return $grouped[$dose_val]; // return all rows with next dose            
        }
    }
    

    // If no higher dose found, return same dose rows
   /* $current_key = number_format($current_dose_value, 2, '.', '');
    return $grouped[$current_key] ?? [];*/

   
    if('increase' == $new_dose_prefer) {
         // No higher dose found → return the highest available dose
        $highest_key = array_key_last($grouped);      
        return (float)$highest_key >= $current_dose_value ? $grouped[$highest_key] : [];
    }
    elseif ('decrease' == $new_dose_prefer) {
        // No lower dose → return the lowest available dose
        $lowest_key = array_key_last($grouped);
        return (float)$lowest_key <= $current_dose_value ? $grouped[$lowest_key] : [];
    }
    elseif ('same' == $new_dose_prefer) {
        $current_key = number_format($current_dose_value, 2, '.', '');
        return $grouped[$current_key] ?? [];
    }

}



function parse_favorite_name($favorite_name) {
    $result = [
        'medicine_name'    => '',
        'dose'             => '',
        'regime_type'             => 'standard',
        'duration_months'  => 1,
        'titration'        => false,
    ];

    // Extract duration like (3 month)
    if (preg_match('/\((\d+)\s*months?\)/i', $favorite_name, $matches)) {
        $result['duration_months'] = (int)$matches[1];
        $favorite_name = trim(str_replace($matches[0], '', $favorite_name));
    }

    // Define known regime types
    $allowed_types = ['alternative', 'biweekly', 'rapid'];

    // Extract and remove regime type from string
    $maybe_type = '';
    foreach ($allowed_types as $type) {
        if (preg_match('/\b' . preg_quote($type, '/') . '\b/i', $favorite_name)) {
            $maybe_type = strtolower($type);
            $favorite_name = trim(preg_replace('/\b' . preg_quote($type, '/') . '\b/i', '', $favorite_name));
            break;
        }
    }

    // Extract the first dose-like pattern (e.g., 1.5mg or 1.5mg/3mg)
   if (preg_match('/^([\w\s\/\+\-]+?)\s((\d+(\.\d+)?mg)(\/\d+(\.\d+)?mg)*)|starter/i', $favorite_name, $matches)) {
		$result['medicine_name'] = trim($matches[1]);
		$result['dose'] = strtolower(trim($matches[2]));

        // Detect titration
        if (preg_match('/^(\d+(\.\d+)?mg)(\/\d+(\.\d+)?mg)+$/i', $result['dose'])) {
    		$result['titration'] = true;
        }

        /*if ($result['dose'] === 'starter') {
            $result['titration'] = true;
        }*/
    }

    // Set regime type if found
    if (!empty($maybe_type)) {
        $result['regime_type'] = $maybe_type;
    }

    return $result;
}


//delete product data stored in transient 
add_action('init', function() {
    if (isset($_GET['refresh_glp_data']) && $_GET['refresh_glp_data'] === 'true' && current_user_can('manage_options')) {
        sst_get_med_catalog(true); // force re-sync from the Google Sheet        
    }
});








add_action('rest_api_init', function () {
    register_rest_route('medics/v1', '/get-medic-by-id', [
        'methods' => 'GET',
        'callback' => function ($request) {            
            $med_id = sanitize_text_field($request->get_param('med_id'));
            return get_google_sheet_row_by_med_id($med_id);
        },
        'permission_callback' => '__return_true',
    ]);
});


function get_google_sheet_row_by_med_id($med_id) {

    try {
        //load the med catalog (transient cache -> Google Sheet -> snapshot fallback)
        $parsed_rows = sst_get_med_catalog();
        if ( empty($parsed_rows) ) return [];

        $medic_row = array_filter($parsed_rows, fn($row) => $row['original_row']['Medicine Id'] === $med_id);


     return $medic_row;

    } catch (Exception $e) {
        return ['error' => $e->getMessage()];
    }
}


/**
 * Featured image of the product a medication belongs to, by medId (= SKU of the product or variation).
 */
function sst_get_med_image($med_id) {
    $product_id = wc_get_product_id_by_sku($med_id);
    if (!$product_id) return '';

    // doses are variations: the picture is set on the parent product
    return (string) get_the_post_thumbnail_url(wp_get_post_parent_id($product_id) ?: $product_id, 'medium');
}


/**
 * Titration regimen of a medication, by medId (= product SKU).
 * Tablet products have no "Regimen" attribute, so the Google Sheet decides for them. A tablet that is
 * not in the sheet is "standard": tablets are only sold as brand-name medication taken once a day.
 */
function sst_get_regime_type($med_id) {
    $product_id = wc_get_product_id_by_sku($med_id);
    $product = $product_id ? wc_get_product($product_id) : null;

    $regime_type = $product && $product->is_type('variation') ? $product->get_attribute('pa_regimen') : '';

    if ('' === $regime_type) {
        $row = current(get_google_sheet_row_by_med_id($med_id));
        $regime_type = is_array($row) ? ($row['parsed']['regime_type'] ?? '') : '';
    }

    if ('' === $regime_type && $product && 'tablet' === strtolower((string) get_post_meta($product_id, 'medicine_dispense', true))) {
        $regime_type = 'standard';
    }

    // the product attribute says "Twice weekly", the checkout and the payloads call it "biweekly"
    $regime_type = strtolower($regime_type);
    return 'twice weekly' === $regime_type ? 'biweekly' : $regime_type;
}


/**
 * Days or Favorite Name of a weight-loss medication, by medId (= product SKU).
 * The product with that SKU comes first; when its field is empty, the Google Sheet row is used.
 * Returns '' when neither has a value.
 */
function sst_get_glp1_med_value($med_id, $meta_key) {
    $sheet_columns = ['medicine_days' => 'Days', 'medicine_favname' => 'Favorite Name'];

    $product_id = wc_get_product_id_by_sku($med_id);
    $value = $product_id ? trim((string) get_post_meta($product_id, $meta_key, true)) : '';

    if ('' === $value && isset($sheet_columns[$meta_key])) {
        $row = current(get_google_sheet_row_by_med_id($med_id));
        $value = is_array($row) ? trim((string) ($row['original_row'][$sheet_columns[$meta_key]] ?? '')) : '';
    }

    return $value;
}



/**
 * Resolve trusted medication data by medId from the Google Sheet catalog.
 * Accepts the raw JSON value posted by the #prefered_dose select (or a plain medId string)
 * and returns price and prescription data from the server-side catalog ONLY.
 * Any client-posted price/strength/quantity is ignored.
 *
 * @param string $raw_value Posted prefered_dose value (JSON) or a medId string
 * @return array|null Trusted med data or null if the med cannot be verified
 */
function sst_get_trusted_med_data($raw_value) {
    if (!is_string($raw_value) || '' === trim($raw_value)) return null;

    $decoded = json_decode($raw_value, true);
    if (null === $decoded) {
        // the value may arrive slashed (checkout POST / update_checkout ajax post_data)
        $decoded = json_decode(stripslashes($raw_value), true);
    }

    if (is_array($decoded) && !empty($decoded['medId'])) {
        $med_id = sanitize_text_field($decoded['medId']);
    } else {
        $med_id = sanitize_text_field($raw_value);
    }
    if ('' === $med_id) return null;

    $rows = get_google_sheet_row_by_med_id($med_id);
    if (empty($rows) || isset($rows['error'])) return null;

    $row = reset($rows);
    if (empty($row['original_row'])) return null;

    $orig   = $row['original_row'];
    $parsed = isset($row['parsed']) ? $row['parsed'] : [];

    $price = isset($orig['Price']) ? floatval($orig['Price']) : 0;
    if ($price <= 0) return null;

    // Rebuild the display name the same way the checkout JS builds medFullName
    $dispense   = isset($orig['Dispense']) ? $orig['Dispense'] : '';
    $app_type   = in_array(strtolower($dispense), ['milliliter', 'each'], true) ? 'injection' : $dispense;
    $months     = !empty($parsed['duration_months']) ? (int) $parsed['duration_months'] : 1;
    $month_text = 1 === $months ? ' Month' : ' Months';
    $display_name = trim(preg_replace('/\s+/', ' ',
        ($parsed['medicine_name'] ?? '') . ' ' . ($parsed['dose'] ?? '') . ' ' . ($parsed['regime_type'] ?? '') . ' ' . $app_type
    )) . ' - ' . $months . $month_text;

    return [
        'med_id'        => $med_id,
        'is_compounded' => 'compound' === ($orig['Type'] ?? ''),
        'display_name'  => $display_name,
        'favorite_name' => $orig['Favorite Name'],
        'medication'    => $orig['Medication'],
        'strength'      => $orig['Strength'],
        'quantity'      => $orig['Quantity'],
        'refills'       => $orig['Refills'],
        'sig'           => $orig['Sig'],
        'category'      => $orig['Category'],
        'visit_type'    => $orig['Visit Type'],
        'pharmacy_id'   => $orig['Pharmacy ID'],
        'price'         => $price,
        'days'          => $orig['Days'],
    ];
}


/**
 * Block checkout if the posted preferred dose cannot be verified against the med catalog.
 * Prevents tampered medId/price from reaching the order and the Beluga payload.
 */
add_action('woocommerce_checkout_process', 'sst_validate_prefered_dose');
function sst_validate_prefered_dose() {
    if (empty($_POST['prefered_dose'])) return;

    $glp1_in_cart = false;
    foreach (WC()->cart->get_cart() as $item) {
        if (isset($item['product_id']) && has_term('glp-1', 'product_cat', $item['product_id'])) {
            $glp1_in_cart = true;
            break;
        }
    }
    if (!$glp1_in_cart) return;

    $trusted_med = sst_get_trusted_med_data(wp_unslash($_POST['prefered_dose']));
    // compounded medication needs its own consents, which are shown only when the form knows it is compounded
    if (!$trusted_med || ($trusted_med['is_compounded'] && 'compounded' !== ($_POST['chosen_med_type'] ?? ''))) {
        wc_add_notice(__('The selected medication dose could not be verified. Please choose your preferred dose again.', 'sosothin'), 'error');
    }
}


/*function get_lowest_dose_rows($rows) {
    if (empty($rows)) return [];

    // Exclude titration rows
   // $non_titration_rows = array_filter($rows, function($row) {
    //    return !($row['parsed']['titration'] ?? false);
    //});

    //if (empty($non_titration_rows)) return [];

    // Map numeric dose values
    $dose_map = array_map(function($row) {
        $dose = $row['parsed']['dose'];		
        $numbers = array_map('floatval', explode('/', str_ireplace('mg', '', $dose)));
        return ['min' => min($numbers), 'data' => $row];
    }, $rows);

    // Sort by dose
    usort($dose_map, fn($a, $b) => $a['min'] <=> $b['min']);
    $lowest = $dose_map[0]['min'];

    // Return rows matching the lowest dose
    return array_values(array_map(
        fn($item) => $item['data'],
        array_filter($dose_map, fn($item) => $item['min'] == $lowest)
    ));
}*/

/**
 * Background sync of the med catalog once a day via Action Scheduler (ships with WooCommerce).
 * The sheet changes rarely (about once a month) — the daily job keeps the cache warm and
 * re-runs the audits, while the "Sync Product Data Now" button on the Beluga settings page
 * applies sheet edits immediately when needed.
 */
add_action( 'sst_sync_med_catalog', function() {
    $rows = sst_get_med_catalog( true );
    sst_run_catalog_audits( $rows );
} );

add_action( 'init', function() {
    if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
        return;
    }

    // bump this when the sync interval changes — the already-scheduled recurring action
    // keeps its stored interval, so it must be unscheduled and re-created
    $schedule_ver = 2;
    if ( (int) get_option( 'sst_sync_schedule_ver' ) !== $schedule_ver ) {
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'sst_sync_med_catalog' );
        }
        update_option( 'sst_sync_schedule_ver', $schedule_ver, false );
    }

    if ( ! as_has_scheduled_action( 'sst_sync_med_catalog' ) ) {
        as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, DAY_IN_SECONDS, 'sst_sync_med_catalog', [], 'sosothin' );
    }
} );
