<?php
@session_start(); // added by saqib
if (!defined('WPINC')) {
	wp_die();
}

if (!class_exists('Fme_Ccffw_Front')) {

	class Fme_Ccffw_Front {
	


		private $refineAddressFields;
		private $sectionFrontData;

		public function __construct() {
			self::include_files();
			add_action('wp_enqueue_scripts', array( $this, 'fme_front_scripts' ));
			add_filter('woocommerce_form_field', array( $this, 'fme_ccfw_remove_checkout_optional_text' ), 9999, 4);
			add_filter('woocommerce_checkout_get_value', array( $this, 'fme_ccfw_clear_checkout_fields' ), 10, 2);
			add_action('wp_footer', array( $this, 'fme_ccfw_conditionally_hide_show_checkout_field' ), 9999);
			//add_action('woocommerce_checkout_update_order_meta', array( $this, 'fme_ccfw_checkout_field_update_order_meta' ));
			add_action('woocommerce_default_address_fields', array( $this, 'fme_ccfw_woocommerce_default_address_fields' ), 9999);
			add_filter('woocommerce_order_get_formatted_billing_address', array( $this, 'fme_after_billing_order_data' ), 10, 4);
			add_filter('woocommerce_order_get_formatted_shipping_address', array( $this, 'fme_after_shipping_order_data' ), 10, 34);
			//add_action('woocommerce_thankyou', array( $this, 'fme_after_additional_order_data' ), 9999);
			//add_action('woocommerce_view_order', array( $this, 'fme_after_additional_order_data' ), 9999);
			//add_action('woocommerce_email_customer_details', array( $this, 'fme_ext_add_email_order_meta' ), 9999, 4);
			// if ('off' == get_option('fme_ccfw_paypal_status')) {
			add_action('woocommerce_billing_fields', array( $this, 'fmeccfwaddCustomFieldsBillingFields' ), 9999);
			add_action('woocommerce_shipping_fields', array( $this, 'fmeccfwaddCustomFieldsShippingFields' ), 9999);
			add_action('woocommerce_checkout_fields', array( $this, 'fmeccfwaddCustomFieldsOrderFields' ), 9999);
			add_action('woocommerce_checkout_fields', array( $this, 'addCartconditionsfields' ), 99999);
			// } else {
			// add_filter('woocommerce_checkout_fields', array( $this, 'handle_hidden_default_fields' ));
			// add_action('wp', array( $this, 'render_checkout_page_fields' ));
			// add_action('wp_head', array($this, 'render_checkout_page_fields'));
			// }
			add_action('woocommerce_cart_calculate_fees', array( $this, 'fme_ccfw_ext_woo_add_cart_fee' ));
			// to add validation for phone number fields
			add_action('woocommerce_after_checkout_validation', array( $this, 'fme_ccfw_validate_tel_fields' ), 10, 2);

			// #####------Refine address fields class -----#####
			$this->refineAddressFields = new Refine_Frontend_Order_Address_Fields();
			add_action('woocommerce_checkout_create_order', array( $this->refineAddressFields, 'clean_order_address_fields' ), 10, 2);
			$this->sectionFrontData = new FME_CCFW_Add_Section_Front_Data();
			add_action('wp_loaded', array( $this->sectionFrontData, 'render_custom_sections' ));
			add_action('wp_footer', array( $this->sectionFrontData, 'fmeSideShowCheckoutSections' ), 9999);
			add_action('woocommerce_after_checkout_validation', array( $this->sectionFrontData, 'validate_custom_checkout_fields' ), 999);
		}


		private static function include_files() {
			// Refine address fields class
			// include_once FME_CCFW_PLUGIN_DIR . 'Blocks/FrontendBlocks/refine-order-address-fields.php';
			include_once FME_CCFW_PLUGIN_DIR . 'front/front-classes/refine-order-address-fields.php';
			include_once FME_CCFW_PLUGIN_DIR . 'front/front-classes/add-section-front-data.php';
		}

		/**
		 * Function to add validation for phone number fields field_type=tel
		 * 
		 */
		public function fme_ccfw_validate_tel_fields( $fields, $errors ) {
			global $wpdb;
			$fme_result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_type!=""')); // phpcs: ignore
			// Define the regular expression pattern
			// $pattern = '/^(\+[0-9]+)?[0-9]+$/';
			//$pattern = '/^(\+[0-9- +]+)?[0-9]+$/';
			$pattern = '/^\d{10}$/';
			foreach ($fme_result as $field) {
				if ('tel' == $field->field_type && 1 == $field->is_enable) {
					// Check if the input value matches the pattern
					if ('' != $fields[$field->field_name] && !preg_match($pattern, $fields[$field->field_name])) {
						$errors->add('validation', $field->field_label . ' is not a valid US telephone number. (example of valid number: 5554567890)');
					}
				} 
			}
			// Validate checkbox fields 
			self::validate_checkbox_fields( $fields, $errors );
		}

		private static function validate_checkbox_fields( $fields, $errors ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$ship_to_different_address = isset($fields['ship_to_different_address']) ? $fields['ship_to_different_address'] : 0;
			$fme_ccfw_field_names = WC()->session->get('fme_ccfw_field_names');

			if (!empty($fme_ccfw_field_names)) {
				foreach ($fme_ccfw_field_names as $fme_ccfw_field_name => $fme_field_props) {
					$fme_field_props = json_decode($fme_field_props);
					$fme_ccfw_field_suffix = $fme_field_props->fme_label_suffix ?? '';
					$fmeSectionSuffix = $fme_field_props->fmeSectionSuffix ?? '';
					$bprice_field = $fme_field_props->fme_field_data ?? null;

					if ('checkbox' == $bprice_field->field_type && 1 == $bprice_field->is_required && 1 == $bprice_field->is_enable && isset($fields[$fme_ccfw_field_name])) {
						// Check if the input value matches the pattern
						if (isset($_REQUEST[$fme_ccfw_field_name . '_is_required']) && '' != $_REQUEST[$fme_ccfw_field_name . '_is_required'] && 'hide_required' == $_REQUEST[$fme_ccfw_field_name . '_is_required']) {
							continue;
						}

						if (empty($fields[$fme_ccfw_field_name])) {
							if (0 == $ship_to_different_address && 'shipping' == $bprice_field->type) {
								continue;
							}
							$field_label = $bprice_field->field_label;
							$ccffw_a = strpos($field_label, 'link,') ? true : false;

							if (false != $ccffw_a) {
								$link = preg_match('/href="(.*?)"/', $field_label, $matches) ? $matches[1] : '';
								$link_text = preg_match('/link_text="(.*?)"/', $field_label, $matches) ? $matches[1] : '';
								if ('' == $link_text) {
									$link_text = $link;
								}
								$field_label = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $field_label);

								$field_label = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $field_label);
							}
							$field_label = $field_label . ' ' . $fme_ccfw_field_suffix;
							wc_add_notice(sprintf(( '<strong>%s %s</strong>' ), ucfirst($bprice_field->type), $field_label) . __(' is a required field.', 'conditional-checkout-fields-for-woocommerce'), 'error');
						}
					}
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}


		/**
		 * Function to handle default fields when they are hidden and paypal is active
		 * 
		 * @since 1.3.8
		 * @param $fields all checkout fields
		 * @return array 
		 */
		public function handle_hidden_default_fields( $checkout_fields ) {
			$default_fields = $this->fme_get_default_fields();
			// loop through fields which we got from FmeCCFA_fields table and set the required attr to false.
			foreach ($default_fields as $def_field) {

				$checkout_fields[$def_field->type][$def_field->field_name]['required'] = false;
			}
			return $checkout_fields;
		}

		public function render_checkout_page_fields() {

			add_action('woocommerce_billing_fields', array( $this, 'fmeccfwaddCustomFieldsBillingFields' ), 9999);
			add_action('woocommerce_shipping_fields', array( $this, 'fmeccfwaddCustomFieldsShippingFields' ), 9999);
			add_action('woocommerce_checkout_fields', array( $this, 'fmeccfwaddCustomFieldsOrderFields' ), 9999);
			add_action('woocommerce_checkout_fields', array( $this, 'addCartconditionsfields' ), 99999);
		}

		public function fmeccfwaddCustomFieldsBillingFields( $fields ) {
			// return $fields;

			return $this->getCheckoutcustomFields($fields, 'billing');
		}

		public function fmeccfwaddCustomFieldsShippingFields( $fields ) {

			// return $fields;

			return $this->getCheckoutcustomFields($fields, 'shipping');
		}

		public function fmeccfwaddCustomFieldsOrderFields( $fields ) {

			// return $fields;

			return $this->getCheckoutcustomFields($fields, 'additional');
		}

		public function fme_get_fields_price() {
			global $wpdb;
			$fme_result = $wpdb->get_results('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE is_enable = 1');
			return $fme_result;
		}

		public function fme_ccfw_ext_woo_add_cart_fee( $cart ) {
			if (!$_REQUEST || ( is_admin() && !is_ajax() )) {
				return;
			}
			$fme_billing_price_fields = $this->fme_get_fields_price();
			if (isset($_REQUEST['post_data'])) {
				parse_str(filter_var($_REQUEST['post_data']), $post_data);
			} else {
				$post_data = $_REQUEST;
			}
			$arr = array();
			// let session field names
			$fme_ccfw_field_names = isset($_SESSION['fme_ccfw_field_names']) ? map_deep($_SESSION['fme_ccfw_field_names'], 'filter_var') : array();
			$acfe_custom_section_fields = WC()->session->get('acfe_custom_section_fields') ? map_deep(WC()->session->get('acfe_custom_section_fields'), 'filter_var') : array();
			$fme_ccfw_field_names = !empty($acfe_custom_section_fields) && !empty($fme_ccfw_field_names) ? array_merge($fme_ccfw_field_names, $acfe_custom_section_fields) : $fme_ccfw_field_names;

			if (!empty($fme_ccfw_field_names)) {
				foreach ($fme_ccfw_field_names as $fme_ccfw_field_name => $fme_field_props) {

					// the property $fme_field_props contains label suffix and field data
					if (is_array($fme_field_props)) {
						$fme_field_props = $fme_field_props;
						$fme_ccfw_field_suffix = $fme_field_props['fme_label_suffix'] ?? '';
						$fmeSectionSuffix = $fme_field_props['fmeSectionSuffix'] ?? '';
						$bprice_field = $fme_field_props['fme_field_data'] ?? null;
						$section_name = $fme_field_props['section_name'] ?? '';
					} else {
						$fme_field_props = json_decode($fme_field_props);
						$fme_ccfw_field_suffix = $fme_field_props->fme_label_suffix ?? '';
						$fmeSectionSuffix = $fme_field_props->fmeSectionSuffix ?? '';
						$bprice_field = $fme_field_props->fme_field_data ?? null;
						$section_name = $fme_field_props->section_name ?? '';
					}

					if (isset($post_data[$section_name . '_status']) && 'hide' == $post_data[$section_name . '_status']) {
						continue;
					}
					if (isset($post_data['fme_ccfw_price_' . $fme_ccfw_field_name]) && '' != $post_data['fme_ccfw_price_' . $fme_ccfw_field_name]) {

						if (isset($post_data[$fme_ccfw_field_name . '_is_required']) && '' != $post_data[$fme_ccfw_field_name . '_is_required'] && 'hide_required' == $post_data[$fme_ccfw_field_name . '_is_required']) {
							continue;
						}
						//haseeb changed
						$tax = false;
						if (isset($bprice_field->is_taxable) && '1' == $bprice_field->is_taxable) {
							$tax = true;
						}
						if ('file' == $bprice_field->field_type) {
							$option_price = $post_data['fme_ccfw_price_' . $fme_ccfw_field_name];
							$option_text = basename($post_data[$fme_ccfw_field_name]);
							$option_price = $bprice_field->field_price;
							if ('' != $option_text && '' != $option_price) {
								if (0 != $option_text || '0' != $option_text) {
									WC()->cart->add_fee(
										strip_tags(
											__(
												$bprice_field->field_label . '-' . $fme_ccfw_field_suffix,
												'conditional-checkout-fields-for-woocommerce'
											) . '(' . $option_text . ')'
										),
										$option_price,
										$tax
									);
								}
							}
						} else if ('multiselect' == $bprice_field->field_type) {
							$option_text = $post_data['multiple_' . $fme_ccfw_field_name];
							if (!empty($option_text)) {
								$jsonData = stripslashes(html_entity_decode($option_text));
								$jsonData = json_decode($jsonData);
								if (!empty($jsonData)) {
									foreach ($jsonData as $key => $value1) {
										if ('' != $value1) {
											$option_price = $value1->value;
											if (!empty($option_price)) {
												if (0 != $value1->key || '0' != $value1->key) {

													if ('' != $fmeSectionSuffix) {
														$addFeeTxt = $bprice_field->field_label . '-' . $fmeSectionSuffix . '-' . $fme_ccfw_field_suffix;
													} else {
														$addFeeTxt = $bprice_field->field_label . '-' . $fme_ccfw_field_suffix;
													}
													WC()->cart->add_fee(
														__(
															$addFeeTxt,
															'conditional-checkout-fields-for-woocommerce'
														) . '(' . $value1->key . ')',
														$option_price,
														$tax
													);
												}
											}
										}
									}
								}
							}
						} else {
							$option_price = $post_data['fme_ccfw_price_' . $fme_ccfw_field_name] ?? '';
							$option_text = $post_data[$fme_ccfw_field_name] ?? '';
							$option_label = $bprice_field->field_label;

							if ('' != $option_text && '' != $option_price  && -1 != $option_price && ( !isset($bprice_field->field_hidden) || 'yes' !== $bprice_field->field_hidden )) {

								if (0 != $option_text && '0' != $option_text && '-1' != $option_text) {
									global $wpdb;
									$table_name = $wpdb->prefix . 'FmeCCFA_fields';
									$temp_field_name = $fme_ccfw_field_name;
									$results = $wpdb->get_results(
										$wpdb->prepare(
											"SELECT field_name, options, field_price, field_type FROM {$wpdb->prefix}FmeCCFA_fields WHERE '1' = %s",
											'1'
										)
									);
									if ($results) {
										foreach ($results as $row) {
											if (null != $row->options) {
												$field_name = $row->field_name;
												$field_type = $row->field_type;
												$options = maybe_unserialize($row->options);
												if (is_array($options)) {
													foreach ($options as $arr) {
														$reptFieldName = $field_name . '_' . $fme_ccfw_field_suffix;
														if ($arr[1] == $option_text && ( $reptFieldName == $temp_field_name || $field_name == $temp_field_name )) {
															$option_price = $arr[2];
															$option_text = $arr[1];
															break 2;
														}
													}
												}
											} else {
												//$option_price = $bprice_field->field_price;
												$option_price = $post_data['prefered_dose_custom_price'];
												$option_text = $post_data['prefered_dose_custom_text'];

											}
										}
									}
									$ccffw_a = false;
									$ccffw_a = strpos($option_label, 'link,');
									if ('time' == $bprice_field->field_type) {
										$option_text = gmdate('h:i A', strtotime($option_text));
									} else if ('checkbox' == $bprice_field->field_type && false != $ccffw_a) {

										$link = preg_match('/href="(.*?)"/', $option_label, $matches) ? $matches[1] : '';
										$link_text = preg_match('/link_text="(.*?)"/', $option_label, $matches) ? $matches[1] : '';
										if ('' == $link_text) {
											$link_text = $link;
										}
										$option_label = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $option_label);

										$option_label = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $option_label);
									}

									if ('' != $fmeSectionSuffix) {
										$addFeeTxt = $option_label . '-' . $fmeSectionSuffix . '-' . $fme_ccfw_field_suffix;
									} else {
										$addFeeTxt = $option_label . '-' . $fme_ccfw_field_suffix;
									}

									WC()->cart->add_fee(
										strip_tags(
											__(
												$addFeeTxt,
												'conditional-checkout-fields-for-woocommerce'
											) . '(' . $option_text . ')'
										),
										$option_price,
										$tax
									);
								}
							}
						}
					}
				}
			}
		}

		public function fme_ext_add_email_order_meta( $order, $sent_to_admin, $plain_text, $email ) {
			$order_id = $order->get_id();
			$array = array( __('billing', 'conditional-checkout-fields-for-woocommerce'), __('shipping', 'conditional-checkout-fields-for-woocommerce'), __('additional', 'conditional-checkout-fields-for-woocommerce') );
			$array_orignal = array( 'billing', 'shipping', 'additional' );

			$sectionsNames = $this->sectionFrontData->getSectionsName();
			if ($sectionsNames && !empty($sectionsNames) && is_array($sectionsNames)) {
				$array = array_merge($array, $sectionsNames);
				$array_orignal = array_merge($array_orignal, $sectionsNames);
			}


			// $output = '<table style="width:100%"><tbody><tr style="width:100%;display:block;">';
			$output = '<table style="width:100%;border-collapse:collapse;"><tbody>';
			$fme_index = 0;
			$empty_check_additional = true;
			$empty_check_billing = true;
			$empty_check_shipping = true;
			$fme_ccfw_field_names = $order->get_meta('fme_ccfw_field_names', true);

			if (!empty($fme_ccfw_field_names)) {
				$fme_ccfw_field_names = maybe_unserialize($fme_ccfw_field_names);

				foreach ($array as $key => $values) {
					$fme_order_fields_data = $this->getBillingemailFields($array_orignal[$key]);
					$sectionName = $array_orignal[$key];

					$sectionStatus = $order->get_meta($sectionName . '_status', true);

					if (isset($sectionStatus) && 'hide' == $sectionStatus) {
						continue;
					}
					$output .= "<tr style='width:100%;'><td class='fme_email_row fme_{$values}' style='width:50%;vertical-align:top;padding:12px;color:#636363;border:1px solid #e5e5e5;'>";

					if (!empty($values)) {
						$output .= '<h2 style="margin:0 0 8px 0;"><strong>' . ucfirst($values) . '</strong></h2>';
					}
					foreach ($fme_ccfw_field_names as $key => $value) {

						$fieldName = $key;
						$fieldMode = $value['field_mode'];
						$fieldType = $value['field_type'];
						$fieldSuffix = $value['suffix'];

						if ('' != $fieldSuffix) {
							$fieldLabel = $value['label'] . ' ' . $fieldSuffix;
						} else {
							$fieldLabel = $value['label'];
						}

						if ($sectionName . '_additional' == $fieldMode) {
							if ('file' == $fieldType) {
								$billing_file_url = $order->get_meta($fieldName, true);

								if (!empty($billing_file_url)) {
									if ('additional' == $values) {
										$empty_check_additional = false;
									} elseif ('billing' == $values) {
										$empty_check_billing = false;
									} elseif ('shipping' == $values) {
										$empty_check_shipping = false;
									}
									$url = wp_upload_dir()['baseurl'] . '/' . $billing_file_url;

									$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . ': </strong><a href=' . $url . ' target="_blank"><button>view file</button></a>';
									$output .= '<br>';
								}
							} else if ('multiselect' == $fieldType) {
								$multiselect_value = $order->get_meta($fieldName, true);

								if (!empty($multiselect_value)) {

									if ('additional' == $values) {
										$empty_check_additional = false;
									} elseif ('billing' == $values) {
										$empty_check_billing = false;
									} elseif ('shipping' == $values) {
										$empty_check_shipping = false;
									}


									if (!empty($multiselect_value)) {
										$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . ': </strong>' . esc_html($multiselect_value);
										$output .= '<br>';
									}
								}
							} else {
								$option_label = $fieldLabel;
								$ccffw_a = false;
								$ccffw_a = strpos($option_label, 'link,');
								if ('checkbox' == $fieldType && false != $ccffw_a) {
									$link = preg_match('/href="(.*?)"/', $option_label, $matches) ? $matches[1] : '';
									$link_text = preg_match('/link_text="(.*?)"/', $option_label, $matches) ? $matches[1] : '';
									if ('' == $link_text) {
										$link_text = $link;
									}
									$option_label = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $option_label);

									$option_label = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $option_label);
								}

								$billing_value = $order->get_meta($fieldName, true);

								if ('additional' == $values && !empty($billing_value)) {
									$empty_check_additional = false;
								} elseif ('billing' == $values && !empty($billing_value)) {
									$empty_check_billing = false;
								} elseif ('shipping' == $values && !empty($billing_value)) {
									$empty_check_shipping = false;
								}

								if ('time' == $fieldType && !empty($billing_value)) {
									$billing_value = gmdate('h:i A', strtotime($billing_value));
								}
								if (!empty($billing_value)) {
									$output .= '<strong>' . __($option_label, 'conditional-checkout-fields-for-woocommerce') . ': </strong>' . $billing_value;
									$output .= '<br>';
								}
							}
						}
					}

					

					if ($empty_check_additional && 'additional' == $values) {
						?>
						<style type="text/css">
							.fme_additional {
								display: none;
							}
						</style>
						<?php
					}
					if ($empty_check_shipping && 'shipping' == $values) {
						?>
						<style type="text/css">
							.fme_shipping {
								display: none;
							}
						</style>
						<?php
					}
					if ($empty_check_billing && 'billing' == $values) {
						?>
						<style type="text/css">
							.fme_billing {
								display: none;
							}
						</style>
						<?php
					}

					$output .= '</td></tr>';
					$fme_index++;
				}
			}
			$output .= '</tbody></table>';

			// $output .= '<h3>Other Fields</h3>';
			// $output .= $this->fme_get_custom_fields_data($order_id);
			// $output .= '<br/>';
			echo filter_var($output);
		}



		public function fme_ccfw_checkout_field_update_order_meta( $order_id ) {
			global $wpdb;
			$order = wc_get_order($order_id);
			$table_name = $wpdb->prefix . 'FmeCCFA_fields';
			$additionalVisibleFieds = array();
			//////////////////////// ADDED BY SAQIB //////////////////////////
			// loop through each field and save it's value to order meta
			if (isset($_SESSION['fme_ccfw_field_names']) && !empty($_SESSION['fme_ccfw_field_names'])) {
				$fme_ccfw_field_names = map_deep($_SESSION['fme_ccfw_field_names'], 'filter_var');
				$fme_store_field_names = array();
				foreach ($fme_ccfw_field_names as $fme_ccfw_field_name => $fme_field_props) {

					$fme_field_props = json_decode($fme_field_props);
					$fme_field_label_suffix = $fme_field_props->fme_label_suffix ?? '';
					$bfield = $fme_field_props->fme_field_data ?? null;
					$fme_field_label = $bfield->field_label ?? '';
					$fme_field_type = $bfield->field_type ?? '';
					$fme_field_mode = $bfield->field_mode ?? '';

					if (isset($_REQUEST[$fme_ccfw_field_name]) && '' != $_REQUEST[$fme_ccfw_field_name] && '0' != $_REQUEST[$fme_ccfw_field_name]) {

						if (isset($_REQUEST[$fme_ccfw_field_name . '_is_required']) && '' != $_REQUEST[$fme_ccfw_field_name . '_is_required'] && 'hide_required' == $_REQUEST[$fme_ccfw_field_name . '_is_required']) {
							if ('date' == $fme_field_type || 'time' == $fme_field_type) {
								$_REQUEST[$fme_ccfw_field_name] = '0';
							}
							continue;
						}

						$fme_c_field_value = is_array($_REQUEST[$fme_ccfw_field_name]) ? map_deep($_REQUEST[$fme_ccfw_field_name], 'sanitize_text_field') : sanitize_text_field($_REQUEST[$fme_ccfw_field_name]);
						if ('multiselect' == $fme_field_type) {
							$option_text = isset($_REQUEST['multiple_' . $fme_ccfw_field_name]) ? map_deep($_REQUEST['multiple_' . $fme_ccfw_field_name], 'sanitize_text_field') : array();
							if (!empty($option_text)) {
								$jsonData = stripslashes(html_entity_decode($option_text));
								$jsonData = json_decode($jsonData);
								if (!empty($jsonData)) {
									$values_array = array();
									foreach ($jsonData as $key => $value1) {
										if ('' != $value1) {
											$values_array[] = $value1->key;
										}
									}
									$d = implode(',', $values_array);
									$order->update_meta_data($fme_ccfw_field_name, $d);
									$additionalVisibleFieds[] = $fme_ccfw_field_name;
								}
								$order->update_meta_data('multiple_' . $fme_ccfw_field_name, maybe_serialize($option_text));
							}
						} else if ('time' == $fme_field_type && '' != $fme_c_field_value && !empty($fme_c_field_value) && '0' != $fme_c_field_value) {
							$fme_c_field_value = gmdate('h:i A', strtotime($fme_c_field_value));
							$order->update_meta_data($fme_ccfw_field_name, $fme_c_field_value);
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} else if ('0' != $fme_c_field_value) {
							$order->update_meta_data($fme_ccfw_field_name, $fme_c_field_value);
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						}
						$fme_store_field_names[$fme_ccfw_field_name] = array( 'suffix' => $fme_field_label_suffix, 'label' => $fme_field_label, 'field_type' => $fme_field_type, 'field_mode' => $fme_field_mode );
					}
				}
				// store the field names in order meta to access fields data without the need for a loop in admin and front
				$order->update_meta_data('fme_ccfw_field_names', maybe_serialize($fme_store_field_names));

				// reset field names array
				$_SESSION['fme_ccfw_field_names'] = array();
			}
			//////////////////////// ADDED BY SAQIB //////////////////////////
			foreach ($_REQUEST as $key => $value) {
				$er = $this->fme_getBilling($key);
				$fme_ccfw_field_name = $er->field_name;
				if ('' != $er) {
					if (!empty($_REQUEST[$key]) && 'billing_additional' == $er->field_mode) {

						if (isset($_REQUEST[$er->field_name . '_is_required']) && '' != $_REQUEST[$er->field_name . '_is_required'] && 'hide_required' == $_REQUEST[$er->field_name . '_is_required']) {
							continue;
						}

						if (isset($_REQUEST['multiple_' . $key]) && 'multiselect' == $er->field_type && '0' != $value && '0' != $_REQUEST['multiple_' . $key]) {
							$order->update_meta_data('_multiple_' . $er->field_name . 'fmebilling', map_deep(wp_unslash($_REQUEST['multiple_' . $key]), 'sanitize_text_field'));
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} elseif (is_array($_REQUEST[$key]) && isset($_REQUEST[$key][0]) && '0' != $_REQUEST[$key][0]) {
							$order->update_meta_data('_' . $er->field_name . 'fmebilling', sanitize_text_field(wp_unslash($_REQUEST[$key][0])));
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} else {
							if ('time' == $er->field_type) {
								$fme_c_field_value = sanitize_text_field(wp_unslash($_REQUEST[$key]));
								if ('' != $fme_c_field_value && !empty($fme_c_field_value)) {
									$fme_c_field_value = gmdate('h:i A', strtotime($fme_c_field_value));
								}
								$order->update_meta_data($er->field_name, $fme_c_field_value);
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							} else if (isset($_REQUEST[$key]) && '0' != $_REQUEST[$key]) {
								$order->update_meta_data('_' . $er->field_name . 'fmebilling', sanitize_text_field(wp_unslash($_REQUEST[$key])));
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							}
							$arr = (array) $er;
							$value_opt = sanitize_text_field(wp_unslash($_REQUEST[$key]));
							$radio_name = sanitize_text_field(wp_unslash($_REQUEST[$key]));
							if ('radio' == $arr['field_type']) {
								$opt = unserialize($arr['options']); // nosemgrep
								foreach ($opt as $key => $value) {
									if (is_array($opt[$key])) {
										$sub_arr = $opt[$key];
										foreach ($sub_arr as $key2 => $value) {
											if ($sub_arr[1] == $value_opt) {
												$radio_name = $sub_arr[0];
											}
										}
									}
								}
								$value_opt = $radio_name;
							}
							if ('0' != $value_opt) {
								$order->update_meta_data('_' . $er->field_name . 'fmebilling', sanitize_text_field(wp_unslash($value_opt)));
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							}
						}
					}
				}
			}


			foreach ($_REQUEST as $key => $value) {
				$er = $this->fme_getShipping($key);
				$fme_ccfw_field_name = $er->field_name;
				if ('' != $er) {
					if (!empty($_REQUEST[$key]) && 'shipping_additional' == $er->field_mode) {

						if (isset($_REQUEST[$er->field_name . '_is_required']) && '' != $_REQUEST[$er->field_name . '_is_required'] && 'hide_required' == $_REQUEST[$er->field_name . '_is_required']) {
							continue;
						}

						if (isset($_REQUEST['multiple_' . $key]) && 'multiselect' == $er->field_type && '0' != $value && '0' != $_REQUEST['multiple_' . $key]) {
							$order->update_meta_data('_multiple_' . $er->field_name . 'fmeshipping', map_deep(wp_unslash($_REQUEST['multiple_' . $key]), 'sanitize_text_field'));
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} elseif (is_array($_REQUEST[$key]) && isset($_REQUEST[$key][0]) && '0' != $_REQUEST[$key][0]) {
							$order->update_meta_data('_' . $er->field_name . 'fmeshipping', sanitize_text_field(wp_unslash($_REQUEST[$key][0])));
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} else {
							if ('time' == $er->field_type) {
								$fme_c_field_value = sanitize_text_field(wp_unslash($_REQUEST[$key]));
								if ('' != $fme_c_field_value && !empty($fme_c_field_value)) {
									$fme_c_field_value = gmdate('h:i A', strtotime($fme_c_field_value));
								}
								$order->update_meta_data($er->field_name, $fme_c_field_value);
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							} else if (isset($_REQUEST[$key]) && '0' != $_REQUEST[$key]) {
								$order->update_meta_data('_' . $er->field_name . 'fmeshipping', sanitize_text_field(wp_unslash($_REQUEST[$key])));
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							}
							$arr = (array) $er;
							$value_opt = sanitize_text_field(wp_unslash($_REQUEST[$key]));
							$radio_name = sanitize_text_field(wp_unslash($_REQUEST[$key]));
							if ('radio' == $arr['field_type']) {
								$opt = unserialize($arr['options']); // nosemgrep
								foreach ($opt as $key => $value) {
									if (is_array($opt[$key])) {
										$sub_arr = $opt[$key];
										foreach ($sub_arr as $key2 => $value) {
											if ($sub_arr[1] == $value_opt) {
												$radio_name = $sub_arr[0];
											}
										}
									}
								}
								$value_opt = $radio_name;
							}
							if ('0' != $value_opt) {
								$order->update_meta_data('_' . $er->field_name . 'fmeshipping', sanitize_text_field(wp_unslash($value_opt)));
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							}
						}
					}
				}
			}


			foreach ($_REQUEST as $key => $value) {
				$er = $this->fme_getAdditional($key);
				$fme_ccfw_field_name = $er->field_name;
				if ('' != $er) {
					if (!empty($_REQUEST[$key]) && 'additional_additional' == $er->field_mode) {

						if (isset($_REQUEST[$er->field_name . '_is_required']) && '' != $_REQUEST[$er->field_name . '_is_required'] && 'hide_required' == $_REQUEST[$er->field_name . '_is_required']) {
							continue;
						}

						if (isset($_REQUEST['multiple_' . $key]) && 'multiselect' == $er->field_type && '0' != $value && '0' != $_REQUEST['multiple_' . $key]) {
							$order->update_meta_data('_multiple_' . $er->field_name . 'fmeadditional', map_deep(wp_unslash($_REQUEST['multiple_' . $key]), 'sanitize_text_field'));
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} elseif (is_array($_REQUEST[$key]) && isset($_REQUEST[$key][0]) && '0' != $_REQUEST[$key][0]) {
							$order->update_meta_data('_' . $er->field_name . 'fmeadditional', sanitize_text_field(wp_unslash($_REQUEST[$key][0])));
							$additionalVisibleFieds[] = $fme_ccfw_field_name;
						} else {
							if ('time' == $er->field_type) {
								$fme_c_field_value = sanitize_text_field(wp_unslash($_REQUEST[$key]));
								if ('' != $fme_c_field_value && !empty($fme_c_field_value)) {
									$fme_c_field_value = gmdate('h:i A', strtotime($fme_c_field_value));
								}
								$order->update_meta_data($er->field_name, $fme_c_field_value);
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							} else if (isset($_REQUEST[$key]) && '0' != $_REQUEST[$key]) {
								$order->update_meta_data('_' . $er->field_name . 'fmeadditional', sanitize_text_field(wp_unslash($_REQUEST[$key])));
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							}
							$arr = (array) $er;
							$value_opt = sanitize_text_field(wp_unslash($_REQUEST[$key]));
							$radio_name = sanitize_text_field(wp_unslash($_REQUEST[$key]));
							if ('radio' == $arr['field_type']) {
								$opt = unserialize($arr['options']); // nosemgrep
								foreach ($opt as $key => $value) {
									if (is_array($opt[$key])) {
										$sub_arr = $opt[$key];
										foreach ($sub_arr as $key2 => $value) {
											if ($sub_arr[1] == $value_opt) {
												$radio_name = $sub_arr[0];
											}
										}
									}
								}
								$value_opt = $radio_name;
							}
							if ('0' != $value_opt) {
								$order->update_meta_data('_' . $er->field_name . 'fmeadditional', sanitize_text_field(wp_unslash($value_opt)));
								$additionalVisibleFieds[] = $fme_ccfw_field_name;
							}
						}
					}
				}
			}

			$this->sectionFrontData->fme_ccfw_save_section_data_to_order($order_id, $order, $additionalVisibleFieds);

			$order->update_meta_data('fme_ccfw_additional_visible_fields', maybe_serialize($additionalVisibleFieds));
			$order->save();
		}


		public function fme_getAdditional( $fme_name ) {
			global $wpdb;
			$fme_result = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_name = %s order by sort_order asc', $fme_name));
			return $fme_result;
		}

		public function fme_getShipping( $fme_name ) {
			global $wpdb;
			$fme_result = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_name = %s order by sort_order asc', $fme_name));
			return $fme_result;
		}

		public function getBillingemailFields( $type ) {
			global $wpdb;
			$fme_result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_mode = %s and is_enable = 1 order by sort_order asc', $type . '_additional'));
			return $fme_result;
		}

		public function fme_ccfw_getFields( $type ) {
			global $wpdb;
			$fme_result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE type = %s AND field_mode = %s  order by sort_order asc', $type, $type . '_additional'));
			return $fme_result;
		}

		public function getDefaultFields( $type ) {
			global $wpdb;
			$fme_result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE type = %s AND field_mode = %s', $type, 'default'));
			return $fme_result;
		}

		public function fme_after_billing_order_data( $fme_address, $raw_address, $order ) {
			$fme_custom_address = '';
			$fme_billing_fields = $this->fme_ccfw_getFields('billing');
			$defaultsfields = $this->getDefaultFields('billing');
			$order_id = $order->get_id();

			$fme_custom_address = $this->renderDefaultFieldsData($defaultsfields, 'billing', $raw_address);
			if (is_wc_endpoint_url('order-received') || is_account_page()) {
				ob_start();
				// $this->fme_ccfw_get_order_data($fme_billing_fields, $order_id);
				$this->fme_ccfw_get_order_data_new($order_id, $order, 'billing');
				$fme_custom_address .= ob_get_clean();
			}

			return $fme_custom_address;
		}

		public function fme_after_shipping_order_data( $fme_address, $raw_address, $order ) {
			$fme_custom_address = '';
			$fme_shipping_fields = $this->fme_ccfw_getFields('shipping');
			$defaultsfields = $this->getDefaultFields('shipping');
			$order_id = $order->get_id();
			$fme_custom_address = $this->renderDefaultFieldsData($defaultsfields, 'shipping', $raw_address);
			if (is_wc_endpoint_url('order-received') || is_account_page()) {
				ob_start();
				// $this->fme_ccfw_get_order_data($fme_shipping_fields, $order_id);
				$this->fme_ccfw_get_order_data_new($order_id, $order, 'shipping');
				$fme_custom_address .= ob_get_clean();
			}

			return $fme_custom_address;
		}


		public function fme_after_additional_order_data( $order_id ) {
			$fme_additional_fields = $this->fme_ccfw_getFields('additional');
			$additionalLabelval = get_option('additionalfieldlabel');
			if ('' == $additionalLabelval) {
				$addlabel = __('Additional Fields', 'conditional-checkout-fields-for-woocommerce');
			} else {
				$addlabel = $additionalLabelval;
			}
			$order = wc_get_order($order_id);
			ob_start();
			// $this->fme_ccfw_get_order_data($fme_additional_fields, $order_id);
			$this->fme_ccfw_get_order_data_new($order_id, $order, 'additional');
			$fme_data = ob_get_clean();
			if (!empty($fme_additional_fields) && 7 < strlen($fme_data)) {
				echo '<h2>' . esc_html($addlabel) . '</h2>';
			}
			if (is_wc_endpoint_url('order-received')) {
				// $this->fme_ccfw_get_order_data($fme_additional_fields, $order_id);
				$this->fme_ccfw_get_order_data_new($order_id, $order, 'additional');
			} else if (is_account_page()) {
				// $this->fme_ccfw_get_order_data($fme_additional_fields, $order_id);
				$this->fme_ccfw_get_order_data_new($order_id, $order, 'additional');
			}
			// these are the extar details shown at bottom of thankyou page / order review page
			// $output = $this->fme_get_custom_fields_data($order_id);

			$output = $this->sectionFrontData->fme_get_custom_fields_data($order_id);
			echo filter_var($output);
		}




		public function fme_ccfw_get_order_data_new( $order_id, $order, $sectionName ) {

			$fme_billing_fields = $order->get_meta('fme_ccfw_field_names', true);
			$fme_billing_fields = maybe_unserialize($fme_billing_fields);

			$output = '';
			$output .= '<p>';
			$order = wc_get_order($order_id);
			if (is_array($fme_billing_fields) && !empty($fme_billing_fields)) {
				foreach ($fme_billing_fields as $key => $value) {

					$fieldName = $key;
					$fieldMode = $value['field_mode'];
					$fieldType = $value['field_type'];
					$fieldSuffix = $value['suffix'];

					if ('' != $fieldSuffix) {
						$fieldLabel = $value['label'] . ' ' . $fieldSuffix;
					} else {
						$fieldLabel = $value['label'];
					}

					if ($sectionName . '_additional' == $fieldMode) {
						if ('multiselect' == $fieldType) {
							$multiselect_value = $order->get_meta($fieldName, true);
							if (!empty($multiselect_value) && '0' != $multiselect_value) {
								$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . '</strong> ' . esc_html(( $multiselect_value )) . '<br>';
							}
						} else if ('file' == $fieldType) {

							$billing_file_url = $order->get_meta($fieldName, true);
							$imgExts = array( 'gif', 'jpg', 'jpeg', 'png', 'tiff', 'tif' );
							$url = wp_upload_dir()['baseurl'] . '/' . $billing_file_url;

							$url = str_replace(' ', '', $url);
							$urlExt = pathinfo($url, PATHINFO_EXTENSION);
							$urlExt = strtolower($urlExt);
							$selectfilename = basename(parse_url($url, PHP_URL_PATH));
							if (in_array($urlExt, $imgExts)) {
								if (!empty($billing_file_url)) {
									$output .= '<strong><p style="display:inline-block">' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . '</strong> <a href=' . $url . ' target="_blank" ><img class="fme_image_ccfw" src=' . $url . ' alt="image" title="Click to View"/ style="border: 1px solid #ddd;border-radius: 4px;padding: 5px;width: 150px;cursor:pointer;"></a><a href=' . $url . ' target="_blank" download=' . $selectfilename . '><button title="Download"/ class="btn" style="width: 100%;margin-top: 3%"><i class="fa fa-download"></i> Download</button></a></p><br>';
									add_action('wp_footer', function () {
										?>
										<style type="text/css">
											.fme_image_ccfw:hover {
												box-shadow: 0 0 2px 1px rgba(0, 140, 186, 0.5);
												transform: scale(1.01);
											}
										</style>
										<?php
									});
								}
							} else if ('pdf' == $urlExt) {

								if (!empty($billing_file_url)) {

									$output .= '<strong><p style="display:inline-block">' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . ':</strong> <a href=' . $url . ' target="_blank" ><img class="fme_image_ccfw" src="https://upload.wikimedia.org/wikipedia/commons/8/87/PDF_file_icon.svg" alt="image" title="Click to View"/ style="border: 1px solid #ddd;border-radius: 4px;padding: 5px;width: 80px;cursor:pointer;"></a><a href=' . $url . ' target="_blank" download=' . $selectfilename . '><button title="Download"/ class="btn" style="width: 100%;margin-top: 3%"><i class="fa fa-download"></i> Download</button></a></p><br>';
								}
							} elseif (!empty($billing_file_url)) {

								$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . '</strong> <a href=' . $url . ' target="_blank" download=' . $selectfilename . '><button title="Download"/ class="btn"><i class="fa fa-download"></i> Download</button></a><br>';
							}
						} else if ('color' == $fieldType) {

							$fme_ccfw_color = $order->get_meta($fieldName, true);
							if (!empty($fme_ccfw_color) && '0' != $fme_ccfw_color) {
								$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . '</strong> <span class="color-picker"><label for="colorPicker"><input type="color" disabled value=' . $fme_ccfw_color . ' id="colorPicker"></label> ' . $fme_ccfw_color . '</span><br>';
							}
						} else if ('password' == $fieldType) {

							$fme_ccfw_password = $order->get_meta($fieldName, true);
							if (!empty($fme_ccfw_password) && '0' != $fme_ccfw_password) {
								$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . ':</strong> <input type="password" disabled value="' . esc_attr($fme_ccfw_password) . '" id="' . esc_attr($fieldName) . '" style="background-color:white;box-shadow:unset;"><span class="fa fa-fw fa-eye field-icon toggle-password" onclick="myFunction(\'' . esc_attr($fieldName) . '\');" style="cursor:pointer;"></span><br>';
								add_action('wp_footer', function () use ( $fieldName ) {
									?>
									<script type="text/javascript">
										function myFunction(fmeviewpid) {
											var x = jQuery('#' + fmeviewpid);
											if (x.attr('type') === "password") {
												x.attr('type', 'text');
												x.next().css('color', 'lightgray');
											} else {
												x.attr('type', 'password');
												x.next().css('color', 'unset');
											}
										}
									</script>
									<?php
								});
								add_action('wp_footer', function () {
									?>
									<script type="text/javascript">
										function myFunction(fmeviewpid) {
											var x = jQuery('#' + fmeviewpid);
											if (x.attr('type') === "password") {
												jQuery(x).attr('type', 'text');
												jQuery(x).next().css('color', 'lightgray');
											} else {
												jQuery(x).attr('type', 'password');
												jQuery(x).next().css('color', 'unset');
											}
										}
									</script>
									<?php
								});
							}
						} else if ('checkbox' == $fieldType) {
							$fmeorder_value = $order->get_meta($fieldName, true);
							$fmeFieldLabel = $fieldLabel;

							$ccffw_a = false;
							$ccffw_a = strpos($fmeFieldLabel, 'link,');

							if (false != $ccffw_a) {
								$link = preg_match('/href="(.*?)"/', $fmeFieldLabel, $matches) ? $matches[1] : '';
								$link_text = preg_match('/link_text="(.*?)"/', $fmeFieldLabel, $matches) ? $matches[1] : '';
								if ('' == $link_text) {
									$link_text = $link;
								}
								$fmeFieldLabel = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $fmeFieldLabel);

								$fmeFieldLabel = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $fmeFieldLabel);
							}

							if (!empty($fmeorder_value) && '0' != $fmeorder_value) {
								$output .= '<strong>' . __($fmeFieldLabel, 'conditional-checkout-fields-for-woocommerce') . ' </strong> ' . $fmeorder_value . '<br>';
							}
						} else {
							$fmeorder_value = $order->get_meta($fieldName, true);
							if ('time' == $fieldType && '' != $fmeorder_value && !empty($fmeorder_value)) {
								$fmeorder_value = gmdate('h:i A', strtotime($fmeorder_value));
							}
							if (!empty($fmeorder_value) && '0' != $fmeorder_value) {
								$output .= '<strong>' . __($fieldLabel, 'conditional-checkout-fields-for-woocommerce') . ' </strong> ' . $fmeorder_value . '<br>';
							}
						}
					}
				}
			}
			$output .= '</p>';
			echo filter_var($output);
		}

		public function fme_ccfw_get_order_data( $fme_order_fields, $order_id ) {
			$output = '';
			$output .= '<p>';
			$order = wc_get_order($order_id);
			foreach ($fme_order_fields as $key => $value) {

				if (1 != $value->is_enable) {
					continue;
				}

				if ('multiselect' == $value->field_type) {
					// $multiselect_value = get_post_meta( $order_id, '_multiple_' . $value->field_name . 'fme' . $value->type . '', true );
					$multiselect_value = $order->get_meta('_multiple_' . $value->field_name . 'fme' . $value->type . '');

					if (!empty($multiselect_value) && '0' != $multiselect_value) {
						$jsonData = stripslashes(html_entity_decode($multiselect_value));
						$jsonData = json_decode($jsonData, true);
						$multiple_arr = array();
						foreach ($jsonData as $key => $multiple_) {
							array_push($multiple_arr, $multiple_['key']);
						}

						if (!empty($multiple_arr)) {
							$output .= '<strong>' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . '</strong> ' . implode(',', $multiple_arr) . '<br>';
						}
					}
				} else if ('file' == $value->field_type) {

					// $billing_file_url =  get_post_meta( $order_id, '_' . $value->field_name . 'fme' . $value->type . '', true );
					$billing_file_url = $order->get_meta('_' . $value->field_name . 'fme' . $value->type . '');

					$imgExts = array( 'gif', 'jpg', 'jpeg', 'png', 'tiff', 'tif' );
					$url = wp_upload_dir()['baseurl'] . '/' . $billing_file_url;

					$url = str_replace(' ', '', $url);
					$urlExt = pathinfo($url, PATHINFO_EXTENSION);
					$urlExt = strtolower($urlExt);
					$selectfilename = basename(parse_url($url, PHP_URL_PATH));
					if (in_array($urlExt, $imgExts)) {
						if (!empty($billing_file_url)) {
							$output .= '<strong><p style="display:inline-block">' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . '</strong> <a href=' . $url . ' target="_blank" ><img class="fme_image_ccfw" src=' . $url . ' alt="image" title="Click to View"/ style="border: 1px solid #ddd;border-radius: 4px;padding: 5px;width: 150px;cursor:pointer;"></a><a href=' . $url . ' target="_blank" download=' . $selectfilename . '><button title="Download"/ class="btn" style="width: 100%;margin-top: 3%"><i class="fa fa-download"></i> Download</button></a></p><br>';
							add_action('wp_footer', function () {
								?>
								<style type="text/css">
									.fme_image_ccfw:hover {
										box-shadow: 0 0 2px 1px rgba(0, 140, 186, 0.5);
										transform: scale(1.01);
									}
								</style>
								<?php
							});
						}
					} else if ('pdf' == $urlExt) {

						if (!empty($billing_file_url)) {

							$output .= '<strong><p style="display:inline-block">' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . ':</strong> <a href=' . $url . ' target="_blank" ><img class="fme_image_ccfw" src="https://upload.wikimedia.org/wikipedia/commons/8/87/PDF_file_icon.svg" alt="image" title="Click to View"/ style="border: 1px solid #ddd;border-radius: 4px;padding: 5px;width: 80px;cursor:pointer;"></a><a href=' . $url . ' target="_blank" download=' . $selectfilename . '><button title="Download"/ class="btn" style="width: 100%;margin-top: 3%"><i class="fa fa-download"></i> Download</button></a></p><br>';
						}
					} elseif (!empty($billing_file_url)) {

						$output .= '<strong>' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . '</strong> <a href=' . $url . ' target="_blank" download=' . $selectfilename . '><button title="Download"/ class="btn"><i class="fa fa-download"></i> Download</button></a><br>';
					}
				} else if ('color' == $value->field_type) {

					// $fme_ccfw_color = get_post_meta( $order_id, '_' . $value->field_name . 'fme' . $value->type . '', true );
					$fme_ccfw_color = $order->get_meta('_' . $value->field_name . 'fme' . $value->type . '');

					if (!empty($fme_ccfw_color) && '0' != $fme_ccfw_color) {
						$output .= '<strong>' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . '</strong> <span class="color-picker"><label for="colorPicker"><input type="color" disabled value=' . $fme_ccfw_color . ' id="colorPicker"></label> ' . $fme_ccfw_color . '</span><br>';
					}
				} else if ('password' == $value->field_type) {

					// $fme_ccfw_password = get_post_meta( $order_id, '_' . $value->field_name . 'fme' . $value->type . '' , true );

					$fme_ccfw_password = $order->get_meta('_' . $value->field_name . 'fme' . $value->type . '');

					if (!empty($fme_ccfw_password) && '0' != $fme_ccfw_password) {
						$output .= '<strong>' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . ':</strong> <input type="password" disabled value=' . $fme_ccfw_password . ' id=' . $value->field_name . ' style="background-color:white;box-shadow:unset;"><span class="fa fa-fw fa-eye field-icon toggle-password" onclick="myFunction(' . "'" . $value->field_name . "'" . ');" style="cursor:pointer;"></span><br>';
						add_action('wp_footer', function () {
							?>
							<script type="text/javascript">
								function myFunction(fmeviewpid) {
									var x = jQuery('#' + fmeviewpid);
									if (x.attr('type') === "password") {
										jQuery(x).attr('type', 'text');
										jQuery(x).next().css('color', 'lightgray');
									} else {
										jQuery(x).attr('type', 'password');
										jQuery(x).next().css('color', 'unset');
									}
								}
							</script>
							<?php
						});
					}
				} else if ('checkbox' == $value->field_type) {
					$fmeorder_value = $order->get_meta('_' . $value->field_name . 'fme' . $value->type . '');
					$fmeFieldLabel = $value->field_label;

					$ccffw_a = false;
					$ccffw_a = strpos($fmeFieldLabel, 'link,');

					if (false != $ccffw_a) {
						$link = preg_match('/href="(.*?)"/', $fmeFieldLabel, $matches) ? $matches[1] : '';
						$link_text = preg_match('/link_text="(.*?)"/', $fmeFieldLabel, $matches) ? $matches[1] : '';
						if ('' == $link_text) {
							$link_text = $link;
						}
						$fmeFieldLabel = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $fmeFieldLabel);

						$fmeFieldLabel = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $fmeFieldLabel);
					}

					if (!empty($fmeorder_value) && '0' != $fmeorder_value) {
						$output .= '<strong>' . __($fmeFieldLabel, 'conditional-checkout-fields-for-woocommerce') . ' </strong> ' . $fmeorder_value . '<br>';
					}
				} else {
					$fmeorder_value = $order->get_meta('_' . $value->field_name . 'fme' . $value->type . '');
					if ('time' == $value->field_type && '' != $fmeorder_value && !empty($fmeorder_value)) {
						$fmeorder_value = gmdate('h:i A', strtotime($fmeorder_value));
					}
					if (!empty($fmeorder_value) && '0' != $fmeorder_value) {
						$output .= '<strong>' . __($value->field_label, 'conditional-checkout-fields-for-woocommerce') . ' </strong> ' . $fmeorder_value . '<br>';
					}
				}
			}
			$output .= '</p>';
			echo filter_var($output);
		}

		public function renderDefaultFieldsData( $fme_billing_fields, $type, $raw_address ) {
			$fme_custom_address = '';
			if (is_array($fme_billing_fields) && !empty($fme_billing_fields)) {
				foreach ($fme_billing_fields  as $key => $field) {
					$fieldName = str_replace($type . '_', '', $field->field_name);
					$value = $raw_address[$fieldName] ?? '';
					if (1 == $field->is_enable && '' != $value && '0' != $value && 'phone' != $fieldName && 'email' != $fieldName) {
						$fme_custom_address .= esc_html($value) . '<br>';
					}
				}
			} else {
				foreach ($raw_address as $key => $value) {
					if ('' != $value && '0' != $value && 'phone' != $key && 'email' != $key) {
						$fme_custom_address .= esc_html($value) . '<br>';
					}
				}
			}
			return $fme_custom_address;
		}


		public function fme_getBilling( $fme_name ) {
			global $wpdb;
			$fme_result = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_name = %s', $fme_name));
			return $fme_result;
		}



		public function fme_ccfw_clear_checkout_fields( $value, $input ) {
			//haseeb changed order_comments added in array
			$fme_default_text_fields = array( 'fme_ccfw_cart_subtotal', 'fme_ccfw_cart_total', 'fme_ccfw_shipping_method', 'fme_ccfw_payment_method', 'billing_first_name', 'billing_last_name', 'billing_email', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_phone', 'billing_country', 'shipping_first_name', 'shipping_last_name', 'shipping_company', 'shipping_address_1', 'shipping_address_2', 'shipping_city', 'shipping_state', 'shipping_postcode', 'shipping_country', 'order_comments' );
			if (!in_array($input, $fme_default_text_fields)) {
				$value = '';
			}
			return $value;
		}


		public function fme_ccfw_woocommerce_default_address_fields( $fields ) {
			if (is_checkout() || is_account_page()) {
				$billing_fields = $this->fme_get_billing_fields('billing');

				$billing_address_fields = array();
				foreach ($billing_fields as $billing_field) {
					$key = str_replace('billing_', '', $billing_field->field_name);

					$billing_address_fields[$key] = $billing_field->is_required;
				}

				foreach ($fields as $key => $field) {
					unset($fields[$key]['priority']);
				}

				foreach ($billing_address_fields as $add_field => $required) {
					if (!$required && isset($fields[$add_field])) {
						$fields[$add_field]['required'] = false;
					}
				}
			}
			return $fields;
		}

		public function fme_ccfw_conditionally_hide_show_checkout_field() {

			if (!is_checkout() && !is_user_logged_in()) {
				return;
			}

			$decimals = get_option('woocommerce_price_num_decimals');
			$decimal_separator = get_option('woocommerce_price_decimal_sep');
			$thousands_separator = get_option('woocommerce_price_thousand_sep');

			?>
			<script type="text/javascript">
				jQuery(document).ready(function() {

					var decimals = '<?php echo esc_attr($decimals); ?>';
					var decimal_separator = '<?php echo esc_attr($decimal_separator); ?>';
					var thousands_separator = '<?php echo esc_attr($thousands_separator); ?>';


					// Debounce timer
					let fme_ccfw_update_timer;

					// Function to debounce WooCommerce checkout update
					function fme_trigger_checkout_update() {
						clearTimeout(fme_ccfw_update_timer);
						fme_ccfw_update_timer = setTimeout(function() {
							//jQuery(document.body).trigger("update_checkout");
						}, 1000); // adjust delay as needed
					}


					setTimeout(function() {
						var $billingFirstName = jQuery('input[name="billing_first_name"]');
						if ($billingFirstName.length) {
							// $billingFirstName.trigger('change');
						}
					}, 3000);

					// jQuery('input[name^="shipping_method"]').change();
					jQuery('.fme-ccfw_class_main').each(function() {
						call_it(this);
						if ('' != jQuery(this).val()) {
							jQuery(this).change();
						}
					});
					jQuery(document).off('change', '.fme-ccfw_class_main').on('change', '.fme-ccfw_class_main', function() {
						// jQuery(document).on('input change', '.fme-ccfw_class_main', function() {
						call_it(this);
						// jQuery(document.body).trigger("update_checkout");
						fme_trigger_checkout_update();
					});

					// jQuery(document).off('blur', '.fme-ccfw_class_main').on('blur', '.fme-ccfw_class_main', function() {
					// 	call_it(this);
					// 	fme_trigger_checkout_update();
					// });
					jQuery('.fme-ccfw_class_main input[type="file"]').change(function() {
						call_it(this);
						// jQuery(document.body).trigger("update_checkout");
						fme_trigger_checkout_update();
					});

					let fme_ccfw_is_updating = false;
					jQuery(document.body).on('update_checkout', function() {
						if (fme_ccfw_is_updating) return;
						fme_ccfw_is_updating = true;

						setTimeout(() => {
							fme_ccfw_is_updating = false;
						}, 2000); // prevent new updates for 2 seconds
					});
				});

				function call_it(thiss) {
					var current_inputted_elem_type = jQuery(thiss).attr('type');
					if (!current_inputted_elem_type) {
						if (jQuery(thiss).is('select')) {
							current_inputted_elem_type = 'select';
						}
					}

					if (jQuery(thiss).attr('type') == 'radio') {
						var current_inputted_elem_val = jQuery('input[name=' + jQuery(thiss).attr('name') + ']:checked').val();
					} else if (jQuery(thiss).attr('type') == 'checkbox') {
						var current_inputted_elem_val = jQuery(thiss).prop('checked');
					} else if (jQuery(thiss).is('select')) {
						var current_inputted_elem_val = jQuery(thiss).val();
						if ('' == current_inputted_elem_val[0]) {
							current_inputted_elem_val.shift();
						}
					} else {
						var current_inputted_elem_val = jQuery(thiss).val();
					}

					var current_inputted_elem_id = jQuery(thiss).attr('id');
					if (jQuery(thiss).attr('type') == 'radio') {
						current_inputted_elem_id = jQuery(thiss).attr('name');
					}
					if (jQuery(thiss).attr('type') == 'file') {
						current_inputted_elem_id = current_inputted_elem_id.replace('fme_', '');
					}

					jQuery('.fme-ccfw_class_main').each(function() {
						var all_rules_on_this_elem = jQuery(this).attr('data_check_values');
						if ('undefined' !== typeof(all_rules_on_this_elem)) {
							all_rules_on_this_elem = JSON.parse(all_rules_on_this_elem);
							for (var i = 0; i < all_rules_on_this_elem.length; i++) {
								for (var j = 0; j < all_rules_on_this_elem[i].length; j++) {
									if (all_rules_on_this_elem[i][j][1] == current_inputted_elem_id) {
										var checkcase = '';
										var condition_issss = all_rules_on_this_elem[i][j][2];
										if (condition_issss == 'is_equal_to') {
											condition_issss = '==';
										} else if (condition_issss == 'is_greater_than') {
											condition_issss = '>';

										} else if (condition_issss == 'is_less_than') {
											condition_issss = '<';
										} else if (condition_issss == 'is_not_equal_to') {
											condition_issss = '!=';
										} else if (condition_issss == 'is_checked') {
											condition_issss = 'checked';
										} else if (condition_issss == 'is_not_empty') {
											condition_issss = '!empty';
										} else if (condition_issss == 'is_empty') {
											condition_issss = 'empty';
										}
										var fme_is_true = false;
										var conditional_value = all_rules_on_this_elem[i][j][3];

										if ('fme_ccfw_cart_total' == current_inputted_elem_id || 'fme_ccfw_cart_subtotal' == current_inputted_elem_id) {
											var decimal_formate_number = numberFormat(conditional_value, decimals, decimal_separator, thousands_separator);
											conditional_value = decimal_formate_number;
										}

										if (condition_issss == 'checked' && current_inputted_elem_type == 'checkbox') {
											checkcase = "'" + current_inputted_elem_val + "' " + condition_issss + " '" + conditional_value + "'";

											if (jQuery('#' + all_rules_on_this_elem[i][j][1]).prop('checked')) {
												fme_is_true = true;
											}
										} else if (condition_issss == '!empty') {
											checkcase = "'" + current_inputted_elem_val + "' " + condition_issss + " '" + conditional_value + "'";

											if (current_inputted_elem_val) {
												fme_is_true = true;
											}
										} else if (condition_issss == 'empty') {
											checkcase = "'" + current_inputted_elem_val + "' " + condition_issss + " '" + conditional_value + "'";

											if (!current_inputted_elem_val) {
												fme_is_true = true;
											}
										} else if (condition_issss == '==' || condition_issss == '!=') {
											if (current_inputted_elem_val) {
												checkcase = "'" + current_inputted_elem_val + "' " + condition_issss + " '" + conditional_value + "'";

												fme_is_true = Function(`'use strict'; return (${checkcase})`)();
											}
										} else if (condition_issss == '<' || condition_issss == '>') {
											// when condition is less than or greater than you have to remove single quotes in checkcase
											if (current_inputted_elem_val) {
												checkcase = "" + current_inputted_elem_val + " " + condition_issss + " " + conditional_value + "";

												fme_is_true = Function(`'use strict'; return (${checkcase})`)();

											}
										}


										if (fme_is_true) {
											all_rules_on_this_elem[i][j][4] = 'T';
											jQuery(this).attr('data_check_values', JSON.stringify(all_rules_on_this_elem));
										} else {
											all_rules_on_this_elem[i][j][4] = 'F';
											jQuery(this).attr('data_check_values', JSON.stringify(all_rules_on_this_elem));
										}
									}

								}
							}


						}
					});

					jQuery('.fme-ccfw_class_main').each(function() {
						var $this = jQuery(this);
						var fieldName = $this.attr('name');
						var all_rules_on_this_elem = $this.attr('data_check_values');
						if (typeof all_rules_on_this_elem === 'undefined' || all_rules_on_this_elem.length === 0) {
							return;
						}

						all_rules_on_this_elem = JSON.parse(all_rules_on_this_elem);
						let isHideShow = '';
						for (var i = 0; i < all_rules_on_this_elem.length; i++) {
							var satisfied_count = 0;
							var required_count = all_rules_on_this_elem[i].length;

							for (var j = 0; j < all_rules_on_this_elem[i].length; j++) {
								if (all_rules_on_this_elem[i][j][4] === 'T') {
									satisfied_count++;
								}
							}

							if (satisfied_count >= required_count) {
								if (all_rules_on_this_elem[i][0][0] == 'Show') {
									isHideShow = 'show';
									// showElement($this);
								} else {
									// hideElement($this);
									isHideShow = 'hide';
								}
								break;
							} else {
								if (all_rules_on_this_elem[i][0][0] == 'Show') {
									// hideElement($this);
									isHideShow = 'hide';
								} else {
									// showElement($this);
									isHideShow = 'show';
								}
							}
						}
						if (isHideShow == 'show') {
							showElement($this);
							//console.log('show');
						} else if (isHideShow == 'hide') {
							hideElement($this);
						}
					});
				}

				function showElement($element) {
					var fieldName = $element.attr('name');
					if ($element.attr('type') === 'radio') {
						handleRadioShow($element, fieldName);
					} else if ($element.is('select')) {
						handleSelectShow($element, fieldName);
					} else if ($element.attr('type') === 'checkbox') {
						handleCheckboxShow($element, fieldName);
					} else if ($element.attr('type') === 'password' || $element.attr('type') === 'tel') {
						handleInputShow($element, fieldName);
					} else if ($element.attr('type') === 'file') {
						handleFileShow($element, fieldName);
					} else if ($element.attr('type') === 'time') {
						handleTimeShow($element, fieldName);
					} else if ($element.attr('type') === 'date') {
						handleDateShow($element, fieldName);
					} else {
						handleInputShow($element, fieldName);
					}
					jQuery('#' + fieldName + '_field').show();
				}

				function hideElement($element) {
					var fieldName = $element.attr('name');
					if ($element.attr('type') === 'radio') {
						handleRadioHide($element, fieldName);
					} else if ($element.is('select')) {
						handleSelectHide($element, fieldName);
					} else if ($element.attr('type') === 'checkbox') {
						handleCheckboxHide($element, fieldName);
					} else if ($element.attr('type') === 'password' || $element.attr('type') === 'tel') {
						handleInputHide($element, fieldName);
					} else if ($element.attr('type') === 'file') {
						handleFileHide($element, fieldName);
					} else if ($element.attr('type') === 'date') {
						handleDateHide($element, fieldName);
					} else if ($element.attr('type') === 'time') {
						handleTimeHide($element, fieldName);
					} else {
						handleInputHide($element, fieldName);
					}
					jQuery('#' + fieldName + '_field').hide();
				}
				// Show Radio
				function handleRadioShow($element, fieldName) {
					if ($element.attr('ischanged') == 'true') {
						var radioname = $element.attr('name');
						var default_radio = $element.data('default_radio');
						var $radios = jQuery("input:radio[name=" + radioname + "]");
						var default_radioName = radioname + '_' + default_radio;
						var $defaultRadio = jQuery("#" + default_radioName);
						$radios.prop('checked', false);
						$defaultRadio.prop('checked', true);

						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}

						$element.attr('ischanged', 'false');
					}
				}
				// Hide Radio
				function handleRadioHide($element, fieldName) {
					if ($element.attr('ischanged') == 'false') {
						var radioname = $element.attr('name');
						var $radios = jQuery("input:radio[name=" + radioname + "]");
						$radios.prop('checked', false);
						var $first_radio = jQuery("#" + radioname + "_0");
						$first_radio.prop('checked', true);
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}
						$element.attr('ischanged', 'true');
					}
				}

				// Show Select
				function handleSelectShow($element, fieldName) {
					if ($element.attr('ischanged') == 'true') {
						var selectoption = $element.attr('name');
						var selectedOption = $element.data('default_option');
						var fieldprice = $element.data('option_price');
						if ($element.prop('multiple')) {

							var multiselectSavedVal = jQuery('input[name="multiple_' + selectoption + '_savedVal"]').val();
							jQuery('#multiple_' + selectoption).val(multiselectSavedVal);
							var multiselectPrice = jQuery('input[name="fme_ccfw_price_' + selectoption + '"]').val();

							var values = '';
							var keys = [];

							if ('' != multiselectSavedVal) {

								// Select the last option
								$element.find('option:last').prop('value', '');
								$element.find('option:last').prop('selected', false);

								var parsed = JSON.parse(multiselectSavedVal);

								// Join the prices (values)
								values = parsed.map(item => item.value).join(',');
								// Get the keys (option values)
								keys = parsed.map(item => item.key);
								// Clear current selection
								$element.find('option:selected').prop('selected', false);
								var selectedOptions = [];
								// Select the matching keys
								keys.forEach(function(key) {
									if ('0' != key) {
										$element.find('option[value="' + key + '"]').prop('selected', true);
										var value = $element.find('option[value="' + key + '"]').data('attr');
										selectedOptions.push({
											value: value,
											key: key
										});
									}
								});

								if ('' != selectedOption) {
									var defaultOptPrice = $element.find('option[value="' + selectedOption + '"]').data('attr');
									$element.find('option[value="' + selectedOption + '"]').prop('selected', true);

									// Check if value already exists in array
									var alreadyExists = selectedOptions.some(function(opt) {
										return opt.value === defaultOptPrice;
									});

									if (!alreadyExists) {
										selectedOptions.push({
											value: defaultOptPrice,
											key: selectedOption
										});
									}
								}



								jQuery('#multiple_' + selectoption).val(JSON.stringify(selectedOptions));
								jQuery('input[name="multiple_' + selectoption + '_savedVal"]').val(JSON.stringify(selectedOptions));


								// Select the last option
								$element.find('option:last').prop('value', '');
								$element.find('option:last').prop('selected', false);

								// If using Select2, refresh it
								if ($element.hasClass('select2-hidden-accessible')) {
									$element.trigger('change.select2');
								} else {
									$element.trigger('change');
								}
							} else if ('' != selectedOption) {

								// Select the last option
								$element.find('option:last').prop('value', '');
								$element.find('option:last').prop('selected', false);

								$element.find('option[value="' + selectedOption + '"]').prop('selected', true);
								var defaultOptPrice = $element.find('option[value="' + selectedOption + '"]').data('attr');
								jQuery('input[name="fme_ccfw_price_' + selectoption + '"]').val(defaultOptPrice);

								var selectedOptions = [];
								selectedOptions.push({
									value: defaultOptPrice,
									key: selectedOption
								});
								jQuery('#multiple_' + selectoption).val(JSON.stringify(selectedOptions));
								jQuery('input[name="multiple_' + selectoption + '_savedVal"]').val(JSON.stringify(selectedOptions));


								// If using Select2, refresh it
								if ($element.hasClass('select2-hidden-accessible')) {
									$element.trigger('change.select2');
								} else {
									$element.trigger('change');
								}
							}
							if ('' == multiselectPrice && '' != values) {
								jQuery('input[name="fme_ccfw_price_' + selectoption + '"]').val(values);
							}

						} else {

							jQuery("#" + selectoption + " option:first").val('');
							jQuery("#" + selectoption).find('option:first').prop('selected', false);

							var selectedOpt = $element.val();
							if ('' != selectedOpt && '0' != selectedOpt) {
								$element.val(selectedOpt || '');
							} else {
								$element.val(selectedOption || '');
								jQuery("#" + selectoption + " option").each(function() {
									if (jQuery(this).val() == selectedOption) {
										jQuery(this).prop('selected', true);
									} else {
										jQuery(this).prop('selected', false);
									}
								});
							}
							jQuery('input[name="fme_ccfw_price_' + selectoption + '"]').val(fieldprice);
						}

						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}
						$element.attr('ischanged', 'false');
					}
				}

				// Hide Select
				function handleSelectHide($element, fieldName) {
					var selectoption = $element.attr('name');
					var selectedOption = $element.data('default_option');
					var multiselectSavedVal = jQuery('input[name="multiple_' + selectoption + '_savedVal"]').val();
					if ($element.attr('ischanged') == 'false') {
						if ($element.prop('multiple')) {
							// Clear the hidden input for multiple
							jQuery('#multiple_' + selectoption).val('');

							// Clear current selection
							$element.find('option:selected').prop('selected', false);

							// Select the last option
							$element.find('option:last').prop('value', '0');
							$element.find('option:last').prop('selected', true);


							// If using Select2, refresh it
							if ($element.hasClass('select2-hidden-accessible')) {
								$element.trigger('change.select2');
							} else {
								$element.trigger('change');
							}

						} else {
							jQuery('input[name="fme_ccfw_price_' + selectoption + '"]').val('');
							jQuery("#" + selectoption + " option:first").val('0');
							jQuery("#" + selectoption).find('option:first').prop('selected', true);
						}

						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}

						$element.attr('ischanged', 'true');
					} else if ($element.prop('multiple')) {
						// jQuery('#multiple_' + selectoption).val('')
					} else {
						jQuery('input[name="fme_ccfw_price_' + selectoption + '"]').val('');
						// jQuery("#" + selectoption + " option:first").val('0');
						// jQuery("#" + selectoption).find('option:first').prop('selected', true);
					}
				}
				// Show Checkbox
				function handleCheckboxShow($element, fieldName) {
					// Only proceed if the element is visible
					if (!$element.is(':visible') && $element.attr('ischanged') == 'true') {
						// setTimeout(function() {
						var default_checked = $element.data('default_checked');
						if (1 == default_checked) {
							$element.prop('checked', true);
						}
						var checkboxPrice = $element.data('checkbox_price');
						jQuery('input[name="fme_ccfw_price_' + fieldName + '"]').val(checkboxPrice);
						var on_checked_value = $element.data('on_checked_value');
						$element.attr('value', on_checked_value);
						// }, 1000);

						jQuery('#' + fieldName + '_is_required').attr('value', '');

						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}

						$element.attr('ischanged', 'false');
					}
				}

				// Hide Checkbox
				function handleCheckboxHide($element, fieldName) {
					if ($element.is(':visible') && $element.attr('ischanged') == 'false') {
						var is_checkbox_field_required = jQuery('#' + fieldName + '_is_required').data('is_required');
						if (1 == is_checkbox_field_required) {
							jQuery('#' + fieldName + '_is_required').attr('value', 'hide_required');
						} else {
							jQuery('#' + fieldName + '_is_required').attr('value', '');
						}

						// setTimeout(function() {
						$element.prop('checked', false);
						jQuery('input[name="fme_ccfw_price_' + fieldName + '"]').attr('value', '');
						$element.attr('value', '0');
						// }, 100);
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}
						$element.attr('ischanged', 'true');
					}
				}

				// Show all other input fields
				function handleInputShow($element, fieldName) {

					if ($element.attr('ischanged') == 'true') {
						var saved_val = $element.attr('fmeccfw-data-val-');
						$element.val('');
						$element.attr('value', '');
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}
						$element.attr('ischanged', 'false');
					} else if (0 == $element.val()) {
						$element.val('');
						$element.attr('value', '');
					}
				}

				// Hide all other input fields
				function handleInputHide($element, fieldName) {

					if ($element.attr('ischanged') == 'false') {
						var val = $element.val();
						$element.attr('fmeccfw-data-val-', val);
						$element.val('0');
						$element.attr('value', '0');
						// jQuery('#fme_label_billing_file_upload').html('');
						// $element.attr('title', 'Upload File');
						// $element.attr('title', '');
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}
						$element.attr('ischanged', 'true');
					}
				}

				// Show Date Field
				function handleDateShow($element, fieldName) {
					if ($element.attr('ischanged') == 'true') {
						var val = $element.attr('fmeccfw-data-val-');
						$element.val('');
						$element.attr('value', '');
						jQuery('#' + fieldName + '_is_required').attr('value', '');
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}
						$element.attr('ischanged', 'false');
					}
				}

				// Hide Date input fields
				function handleDateHide($element, fieldName) {
					if ($element.attr('ischanged') == 'false') {
						var val = $element.val();
						$element.attr('fmeccfw-data-val-', val);
						var customDate = new Date().toISOString().split('T')[0];

						// Get current date in YYYY-MM-DD format
						var today = new Date();
						var dd = String(today.getDate()).padStart(2, '0');
						var mm = String(today.getMonth() + 1).padStart(2, '0');
						var yyyy = today.getFullYear();
						var currentDate = yyyy + '-' + mm + '-' + dd;



						var is_date_field_required = jQuery('#' + fieldName + '_is_required').data('is_required');
						if (1 == is_date_field_required) {
							jQuery('#' + fieldName + '_is_required').attr('value', 'hide_required');
							// Set the date value
							$element.val(currentDate);
						} else {
							jQuery('#' + fieldName + '_is_required').attr('value', '');
							// Set the date value
							$element.val('');
						}

						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}
						$element.attr('ischanged', 'true');
					}
				}

				// Show Time Field
				function handleTimeShow($element, fieldName) {
					if ($element.attr('ischanged') == 'true') {
						// $element.val('');
						var val = $element.attr('fmeccfw-data-val-');
						$element.val('');
						jQuery('#' + fieldName + '_is_required').attr('value', '');
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}
						$element.attr('ischanged', 'false');
					}
				}

				// Hide Time input fields
				function handleTimeHide($element, fieldName) {
					if ($element.attr('ischanged') == 'false') {
						var val = $element.val();
						var customTime = new Date().toLocaleTimeString('en-US', {
							hour12: false,
							hour: '2-digit',
							minute: '2-digit'
						});
						$element.attr('fmeccfw-data-val-', val);
						// $element.val(customTime);
						// Set a custom demo time, similar to how date is set above
						var now = new Date();
						var hh = String(now.getHours()).padStart(2, '0');
						var min = String(now.getMinutes()).padStart(2, '0');
						var customTime = hh + ':' + min;


						var is_time_field_required = jQuery('#' + fieldName + '_is_required').data('is_required');
						if (1 == is_time_field_required) {
							jQuery('#' + fieldName + '_is_required').attr('value', 'hide_required');
							$element.val(customTime);
						} else {
							jQuery('#' + fieldName + '_is_required').attr('value', '');
							$element.val('');
						}
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}
						$element.attr('ischanged', 'true');
					}
				}

				// Show File Field
				function handleFileShow($element, fieldName) {
					if ($element.attr('ischanged') == 'true') {
						var input = $element.attr('name');
						jQuery('#' + input).val('');
						jQuery('#fme_label_' + input).html('');
						jQuery('#fme_' + input).val('');
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'shown');
						}
						$element.attr('ischanged', 'false');
					}
				}
				// Hide File Field
				function handleFileHide($element, fieldName) {
					if ($element.attr('ischanged') == 'false') {
						var input = $element.attr('name');
						jQuery('#' + input).val('');
						jQuery('#fme_label_' + input).html('');
						jQuery('#fme_' + input).val('0');
						var field_status_input = jQuery('input[name="fme_field_status_' + fieldName + '"]');
						if (field_status_input.length) {
							field_status_input.attr('value', 'hide');
						}
						$element.attr('ischanged', 'true');
					}
				}

				function numberFormat(number, decimals, decimalSeparator, thousandsSeparator) {
					number = parseFloat(number);

					if (isNaN(number)) return '';

					const fixedNumber = number.toFixed(decimals);
					const parts = fixedNumber.split('.');

					parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandsSeparator);

					return parts.join(decimalSeparator);
				}
			</script>
			<?php
		}

		public function fme_ccfw_remove_checkout_optional_text( $field, $key, $args, $value ) {

			if (strpos($field, '</label>') !== false && $args['required']) {
				$error = '<span class="error" style="display:none">';
				//$error .= sprintf(__($args['label'], 'conditional-checkout-fields-for-woocommerce'));
				//$error .= ' ';
				//$error .= __('is a required field', 'conditional-checkout-fields-for-woocommerce');
				$error .= sprintf(__('This is a required field.', 'conditional-checkout-fields-for-woocommerce'));
				$error .= '</span>';
				$field = substr_replace($field, $error, strpos($field, '</label>'), 0);
			}

			if (is_checkout() && !is_wc_endpoint_url()) {
				$optional = '&nbsp;<span class="optional">(' . esc_html__('optional', 'conditional-checkout-fields-for-woocommerce') . ')</span>';
				$field = str_replace($optional, '', $field);
			}
			return $field;
		}

		public function fme_front_scripts() {

			if (is_checkout()) {
				
				wp_enqueue_media();
				wp_enqueue_script('jquery');
				wp_enqueue_script('extCCFA-ui-script', 'https://code.jquery.com/ui/1.11.4/jquery-ui.js', false, 1.0);
				wp_enqueue_style('fme-ccfw-front', plugins_url('assets/css/fme-ccfw-style.css', __FILE__), false, 1.0);
				wp_enqueue_script('extCCFA_fmain_js', plugin_dir_url(__FILE__) . 'assets/js/main.js', false, '1.6.0');
				wp_enqueue_script('extCCFA_color_spectrum_js', plugins_url('assets/js/color_spectrum.js', __FILE__), array( 'jquery' ), 1.0);
				wp_enqueue_style('extCCFA_color_spectrum_css', plugins_url('assets/css/color_spectrum.css', __FILE__), false, 1.0);

				$additionalLabelval = get_option('additionalfieldlabel');
				$fme_additional_fields = $this->fme_ccfw_getFields('additional');
				$additional_field_exist = 0;
				if (array_search(1, array_column($fme_additional_fields, 'is_enable')) !== false) {
					$additional_field_exist = 1;
				}
				if ('' == $additionalLabelval) {
					$addlabel = 'Additional Fields';
				} else {
					$addlabel = $additionalLabelval;
				}
				$fme_ccfw_data = array(
					'additionalLabelvalue' => $addlabel,
					'additional_field_exist' => $additional_field_exist,
					'ajaxurl' => admin_url('admin-ajax.php'),
					'optionalLabel' => __('optional', 'conditional-checkout-fields-for-woocommerce'),
					'is_require_txt' => __('is a required field', 'conditional-checkout-fields-for-woocommerce'),
				);
				wp_localize_script('extCCFA_fmain_js', 'fme_ccfw_php_front_vars', $fme_ccfw_data);
			}
		}
		/**
		 * Function to add fields on checkout page
		 *  This function will add 4 hidden fields on checkout page
		 *
		 * @param $fields array
		 * @return $fields array
		 */
		public function addCartconditionsfields( $fields ) {
			if (is_checkout()) {

				$decimals = get_option('woocommerce_price_num_decimals');
				$decimal_separator = get_option('woocommerce_price_decimal_sep');
				$thousands_separator = get_option('woocommerce_price_thousand_sep');

				$cart_subtotal = WC()->cart->get_subtotal();
				$cart_subtotal = number_format($cart_subtotal, $decimals, $decimal_separator, $thousands_separator);

				$cart_total = WC()->cart->total;
				$cart_total = number_format($cart_total, $decimals, $decimal_separator, $thousands_separator);

				// Get the chosen shipping methods
				$chosen_shipping_methods = WC()->session->get('chosen_shipping_methods');
				if (!empty($chosen_shipping_methods) && is_array($chosen_shipping_methods)) {
					$chosen_shipping_methods = $chosen_shipping_methods[0];
					$chosen_shipping_methods = explode(':', $chosen_shipping_methods);
					$chosen_shipping_methods = $chosen_shipping_methods[0];
				}
				// Get the chosen payment method
				$available_gateways = WC()->payment_gateways()->get_available_payment_gateways();
				$chosen_payment_method = WC()->session->get('chosen_payment_method') ?? '';

				$shipping_methods = WC()->shipping()->load_shipping_methods();

				$cart_condition_fields = array( 'fme_ccfw_cart_subtotal' => 'Cart subtotal', 'fme_ccfw_cart_total' => 'Cart total', 'fme_ccfw_shipping_method' => 'Shipping method', 'fme_ccfw_payment_method' => 'Payment method' );
				$cart_cond_fields_default_vals = array( 'fme_ccfw_cart_subtotal' => $cart_subtotal, 'fme_ccfw_cart_total' => $cart_total, 'fme_ccfw_shipping_method' => $chosen_shipping_methods ?? '', 'fme_ccfw_payment_method' => $chosen_payment_method );
				foreach ($cart_condition_fields as $cart_cond_fields_name => $cart_cond_fields_label) {
					$fields['order'][$cart_cond_fields_name]['label'] = __($cart_cond_fields_label, 'conditional-checkout-fields-for-woocommerce');
					$fields['order'][$cart_cond_fields_name]['required'] = 0;
					$fields['order'][$cart_cond_fields_name]['id'] = $cart_cond_fields_name;
					$fields['order'][$cart_cond_fields_name]['default'] = $cart_cond_fields_default_vals[$cart_cond_fields_name];
					$fields['order'][$cart_cond_fields_name]['type'] = 'hidden';

					add_action('wp_footer', function () use ( $cart_cond_fields_name ) {
						?>
						<script type="text/javascript">
							jQuery(document).ready(function() {
								var thiss = jQuery('input[name="<?php echo esc_attr($cart_cond_fields_name); ?>"]');

								jQuery(thiss).addClass('fme-ccfw_class_main');
								jQuery('#<?php echo esc_attr($cart_cond_fields_name); ?>').attr('ischanged', false);
							});
						</script>
						<?php
					});
				}
			}
			return $fields;
		}

		public function getCheckoutcustomFields( $fme_billing_fields, $request_type = null ) {

			$fme_bfields = $this->fme_get_billing_fields($request_type);
			$fme_i = 0;
			$fme_user_role = wp_get_current_user()->roles;

			foreach( WC()->cart->get_cart() as $cart_item_key => $item ) {

		        if( isset($item['product_id']) && has_term( 'glp-1', 'product_cat', $item['product_id'] ) ) {
		            $fme_user_role = in_array('patient', $fme_user_role) ? array('patient') : array('customer'); 
		            break;
		        } 
		        else if( isset($item['product_id']) && has_term( 'hairloss', 'product_cat', $item['product_id'] ) ) {
		            $fme_user_role = in_array('patient_hairloss', $fme_user_role) ? array('patient_hairloss') : array('customer'); 
		            break;
		        } 
		        else if( isset($item['product_id']) && has_term( 'antiaging', 'product_cat', $item['product_id'] ) ) {
		            $fme_user_role = in_array('patient_antiaging', $fme_user_role) ? array('patient_antiaging') : array('customer'); 
		            break;
		        }
		        else if( isset($item['product_id']) && has_term( 'acne', 'product_cat', $item['product_id'] ) ) {
		            $fme_user_role = in_array('patient_acne', $fme_user_role) ? array('patient_acne') : array('customer'); 
		            break;
		        }

		    }


			//haseeb changed order_comments added in array
			if ('billing' == $request_type) {
				$fme_default_text_fields = array( 'billing_first_name', 'billing_last_name', 'billing_email', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_phone', 'billing_country', 'order_comments' );
			} else if ('shipping' == $request_type) {
				$fme_default_text_fields = array( 'shipping_first_name', 'shipping_last_name', 'shipping_company', 'shipping_address_1', 'shipping_address_2', 'shipping_city', 'shipping_state', 'shipping_postcode', 'shipping_country' );
			} else if ('additional' == $request_type) { //haseeb changed
				$fme_default_text_fields = array( 'order_comments' );
			} else {
				$fme_default_text_fields = array();
			}

			foreach ($fme_bfields as $bfield) {

				if ('' != $bfield->cfield) {
					$fme_apply_conditional_field = unserialize($bfield->cfield);
				}
				$fme_user_role_checked = $bfield->userrole_check;
				$fme_ischeckpc = $bfield->ischeckpc;
				$repeat_rules = maybe_unserialize($bfield->repeat_rules);

				//////////////////////////////////// added by saqib //////////////////////////////////
				$fme_ccfw_should_price_repeat = isset($repeat_rules['fme_repeat_price']) && '' != $repeat_rules['fme_repeat_price'] ? 1 : 0;
				//////////////////////////////////// added by saqib //////////////////////////////////

				$number_of_repeat = 0;
				if (isset($repeat_rules['fme_is_repeat']) && 'on' == $repeat_rules['fme_is_repeat']) {

					// added by saqib
					$fme_repeat_based_on = isset($repeat_rules['fme_repeat_based_on']) ? filter_var($repeat_rules['fme_repeat_based_on']) : 'cart_count';
					$fme_repeat_for_products = isset($repeat_rules['fme_repeat_for_products']) ? map_deep($repeat_rules['fme_repeat_for_products'], 'filter_var') : array();

					$number_of_repeat = $this->how_many_time_to_repeat($fme_repeat_based_on, $fme_repeat_for_products);
					// Its just fro client  ----  To show 1 less repeated fileds ---  because he wants to uses 1st repeated data from billing First/Last Name
					if ( is_plugin_active( 'repeated-fileds-customization-conditional-checkout-fields/repeated-fileds-customization-conditional-checkout-fields.php') ) {
						--$number_of_repeat;
					}
					
				}

				$fme_ischeckpc = 'on' == $fme_ischeckpc ? 'display' : $fme_ischeckpc;
				if ('fme_display_user_role' == $fme_user_role_checked || 'fme_hide_user_role' == $fme_user_role_checked) {

					$fme_roles = unserialize($bfield->specific_user_role);

					if (empty($fme_roles)) {

						$fme_valid = true;
					} elseif (!empty($fme_roles)) {

						$fme_roles = $fme_roles;
						if ('fme_display_user_role' == $fme_user_role_checked && empty(array_intersect($fme_roles, $fme_user_role))) {
							continue;
						} elseif ('fme_hide_user_role' == $fme_user_role_checked && !empty(array_intersect($fme_roles, $fme_user_role))) {

							if ('additional' == $request_type) {
								unset($fme_billing_fields['order'][$bfield->field_name]);
							} else {
								unset($fme_billing_fields[$bfield->field_name]);
							}
							continue;
						} else {
							$fme_valid = true;
						}
					} else {
						$fme_valid = true;
					}
				} elseif (!isset($fme_user_role_checked)) {


					$fme_valid = true;
				}

				if ('display' == $fme_ischeckpc || 'hide' == $fme_ischeckpc) {

					if ('' == $bfield->specific_pc) {
						$fme_valid = true;
					} elseif ('display' == $fme_ischeckpc) {

						if ('product' == $bfield->specific_pc) {

							$fme_selectedpro = unserialize($bfield->selected_pc);
							if ('' != $fme_selectedpro || !empty($fme_selectedpro)) {
								$fme_productcategory = $fme_selectedpro;
							} else {
								$fme_productcategory = '';
							}
							$fme_valid = false;
							$fme_cart_ids = array();

							foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
								$fme_product_id = $cart_item['product_id'];
								array_push($fme_cart_ids, $fme_product_id);
							}
							if ('' == $fme_productcategory || empty($fme_selectedpro)) {

								$fme_valid = true;
							} elseif (!empty(array_intersect($fme_cart_ids, $fme_productcategory))) {


								$fme_valid = true;
							}
						} else if ('category' == $bfield->specific_pc) {

							$fme_selectedcat = unserialize($bfield->selected_pc);
							if ('' != $fme_selectedcat || !empty($fme_selectedcat)) {
								$fme_productcategory = $fme_selectedcat;
							} else {
								$fme_productcategory = '';
							}

							$fme_valid = false;
							$fme_cart_ids = array();
							foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
								$fme_product_id = $cart_item['product_id'];
								$terms = get_the_terms($fme_product_id, 'product_cat');

								foreach ($terms as $key => $term) {
									array_push($fme_cart_ids, $term->parent);
									array_push($fme_cart_ids, $term->term_id);
								}
							}
							if ('' == $fme_productcategory || empty($fme_productcategory)) {
								$fme_valid = true;
							} elseif (!empty(array_intersect($fme_cart_ids, $fme_productcategory))) {
								$fme_valid = true;
							}
						}
					} elseif ('hide' == $fme_ischeckpc) {

						if ('product' == $bfield->specific_pc) {

							$fme_selectedpro = unserialize($bfield->selected_pc);
							if ('' != $fme_selectedpro || !empty($fme_selectedpro)) {
								$fme_productcategory = $fme_selectedpro;
							} else {
								$fme_productcategory = '';
							}
							$fme_valid = true;
							$fme_cart_ids = array();
							foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
								$fme_product_id = $cart_item['product_id'];
								array_push($fme_cart_ids, $fme_product_id);
							}
							if ('' == $fme_productcategory || empty($fme_selectedpro)) {
								$fme_valid = true;
							} elseif (!empty(array_intersect($fme_cart_ids, $fme_productcategory))) {
								$fme_valid = false;
							}
						} else if ('category' == $bfield->specific_pc) {

							$fme_selectedcat = unserialize($bfield->selected_pc);
							if ('' != $fme_selectedcat || !empty($fme_selectedcat)) {
								$fme_productcategory = $fme_selectedcat;
							} else {
								$fme_productcategory = '';
							}

							$fme_valid = true;
							$fme_cart_ids = array();
							foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
								$fme_product_id = $cart_item['product_id'];
								$terms = get_the_terms($fme_product_id, 'product_cat');

								foreach ($terms as $key => $term) {
									array_push($fme_cart_ids, $term->parent);
									array_push($fme_cart_ids, $term->term_id);
								}
							}
							if ('' == $fme_productcategory || empty($fme_productcategory)) {
								$fme_valid = true;
							} elseif (!empty(array_intersect($fme_cart_ids, $fme_productcategory))) {
								$fme_valid = false;
							}
						}
					}
				} else {
					$fme_valid = true;
				}

				if (false == $fme_valid) {
					if ('default' == $bfield->field_mode) {
						if ('additional' == $request_type) {

							unset($fme_billing_fields['order'][$bfield->field_name]);
						} else {
							unset($fme_billing_fields[$bfield->field_name]);
						}
					}
					continue;
				}

				if (is_checkout()) {
					// If the country fields are disabled from the backend then the shipping fee calculation won't work properly, that's why the "shipping and billing country" clause added in if condition
					if (1 == $bfield->is_enable || 'billing_country' == $bfield->field_name || 'shipping_country' == $bfield->field_name) {

						/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////
						add_action('wp_footer', function () {

							?>

							<script type="text/javascript">
								/**
								 * Function to get if event listener should be attached to field for price repeat.
								 * 
								 * @param string|integer fme_ccfw_label_suffix suffix for label
								 * 
								 * @return boolean true|false
								 */
								function fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix) {

									var fme_r = false;
									if (0 == fme_ccfw_should_price_repeat && ("A" == fme_ccfw_label_suffix || "1" == fme_ccfw_label_suffix || "" == fme_ccfw_label_suffix)) {
										fme_r = true;
									} else if (1 == fme_ccfw_should_price_repeat) {
										fme_r = true;
									} else {
										fme_r = false;
									}

									return fme_r;
								}
							</script>
							<?php
						});
						// field repeat rules
						$fme_field_repeat_rules = maybe_unserialize($bfield->repeat_rules);
						// should it repeat?
						$fme_should_field_repeat = ( 1 <= $number_of_repeat ) ? true : false;
						// check if repeat this field is off then we can use 1
						$number_of_repeat = $fme_should_field_repeat ? $number_of_repeat : 1;
						// field label suffix
						$fme_field_label_suffix = $fme_should_field_repeat
							?
							( isset($fme_field_repeat_rules['fme_repeat_label_suffix']) && 'alphabet' == $fme_field_repeat_rules['fme_repeat_label_suffix'] ? 'A' : '1' )
							:
							''; // if field should not repeat then make the field label suffix as empty string

						// create a unique name for field
						$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);

						// field label
						$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);

						/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////

						if ('billing_country' == $bfield->field_name && 0 == $bfield->is_enable) {
							add_action('wp_footer', function () {
								?>
								<style type="text/css">
									#billing_country_field {
										display: none !important;
									}
								</style>
								<?php
							});
						} elseif ('shipping_country' == $bfield->field_name && 0 == $bfield->is_enable) {
							add_action('wp_footer', function () {
								?>
								<style type="text/css">
									#shipping_country_field {
										display: none !important;
									}
								</style>
								<?php
							});
						}

						for ($j = 1; $j <= $number_of_repeat; $j++) {

							// create a unique name for field
							$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
							// field label
							$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
							// for test purpose
							$fme_apply_conditions = isset($fme_apply_conditional_field) ? $fme_apply_conditional_field : array();
							if (!empty($bfield->cfield)) {
								if (is_array($fme_apply_conditional_field)) {
									// Call the append_alphabet function with the provided alphabet
									$fme_apply_conditions = $this->fme_append_alphabet_multi($fme_apply_conditional_field, $fme_field_label_suffix);
								}
								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $fme_apply_conditions ) {

									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {
											var thiss = jQuery('input[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"]');
											if (!thiss.attr('type')) {
												thiss = jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>');
											}
											jQuery(thiss).attr('data_check_values', '<?php echo json_encode($fme_apply_conditions); ?>');
										});
									</script>
									<?php
								});
							} else {
								add_action('wp_footer', function () use ( $fme_ccfw_field_name ) {

									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {
											var thiss = jQuery('input[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"]');

											if (!thiss.attr('type')) {
												thiss = jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>');
											}
										});
									</script>
									<?php
								});
							}
							add_action('wp_footer', function () use ( $fme_ccfw_field_name ) {

								?>
								<script type="text/javascript">
									jQuery(document).ready(function() {
										var thiss = jQuery('input[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"]');
										if (!thiss.attr('type')) {
											thiss = jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>');
										}
										jQuery(thiss).addClass('fme-ccfw_class_main');
										jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').attr('ischanged', false);
									});
								</script>
								<?php
							});
							if ('' != $bfield->field_price && 0 != $bfield->field_price) {
								$fme_currency = get_woocommerce_currency_symbol();
								$fprice = '(' . $fme_currency . $bfield->field_price . ')';
								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $bfield ) {
									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {

											/////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////
											// variable to store if price should repeat or not
											var fme_ccfw_should_price_repeat = '<?php echo filter_var($fme_ccfw_should_price_repeat); ?>';
											var fme_ccfw_label_suffix = '<?php echo filter_var($fme_field_label_suffix); ?>';

											var fme_should_attach_event_listener = fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix);

											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').after('<input type="hidden" name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>" value="">');


											if (true == fme_should_attach_event_listener) {
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').on('change', function() {
													var field = jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]');
													field.attr('value', "<?php echo filter_var($bfield->field_price); ?>");
													//jQuery('body').trigger('update_checkout');
												});
											}
											///////////////////////  ADDED/MODIFIED BY SAQIB /////////////////////////////////

										});
									</script>
									<?php
								});
							} else {
								$fprice = '';
							}

							$fme_field_label_suffix++;
						}


						/////////////////////// reset the label suffix and field name ////////////////////////////////////////
						// field label suffix
						$fme_field_label_suffix = $fme_should_field_repeat
							?
							( isset($fme_field_repeat_rules['fme_repeat_label_suffix']) && 'alphabet' == $fme_field_repeat_rules['fme_repeat_label_suffix'] ? 'A' : '1' )
							:
							''; // if field should not repeat then make the field label suffix as empty string

						// create a unique name for field
						$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);

						// field label
						$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);


						if ('default' == $bfield->field_mode) {


							if (in_array($bfield->field_name, $fme_default_text_fields)) {

								/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////

								// unset the default field
								unset($fme_billing_fields[$bfield->field_name]);

								$fme_ccfw_field_names = array();

								for ($i = 1; $i <= $number_of_repeat; $i++) {

									// create a unique name for field
									$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);

									// field label
									$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);


									$fme_field_type = $bfield->field_type;

									// add type as country or state if conditions is matched
									if (-1 < strpos($fme_ccfw_field_name, 'billing_country') || -1 < strpos($fme_ccfw_field_name, 'shipping_country')) {
										$fme_field_type = 'country';
									} else if (-1 < strpos($fme_ccfw_field_name, 'billing_state') || -1 < strpos($fme_ccfw_field_name, 'shipping_state')) {
										$fme_field_type = 'state';
									}


									$fieldLabel = __($fme_ccfw_field_label, 'conditional-checkout-fields-for-woocommerce') . $fprice;
									$field_arr = array(
										'type' => $fme_field_type,
										'label' => $fieldLabel,
										'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
										'required' => 0 == $bfield->is_required ? 0 : 1,
										'placeholder' => esc_html__($bfield->field_placeholder, 'conditional-checkout-fields-for-woocommerce'),
										'priority' => $bfield->sort_order * 10,
										'id' => $fme_ccfw_field_name,
										'custom_attributes' => array(
											'data-field_label' => $fieldLabel,
											'data-field_placeholder' => $bfield->field_placeholder,
										),
									);


									if ('additional' == $request_type) {
										$type = 'order';
										$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
									} else {
										$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
									}


									// add to field names array
									$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));

									// increment the label suffix 
									$fme_field_label_suffix++;
								}

								// save the field name to session
								$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
								/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////

							}
						} elseif ('text' == $bfield->field_type || 'textarea' == $bfield->field_type || 'number' == $bfield->field_type || 'password' == $bfield->field_type || 'tel' == $bfield->field_type) {
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////
							$fme_ccfw_field_names = array();
							for ($i = 1; $i <= $number_of_repeat; $i++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								$fmeFieldLabel = $this->addPriceWithLabel($fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice);
								$field_arr = array(
									'label' => $fmeFieldLabel,
									'placeholder' => $bfield->field_placeholder,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => false,
									'id' => $fme_ccfw_field_name,
									'type' => $bfield->field_type,
									'priority' => $bfield->sort_order * 10,
								);

								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {

									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								// add to field names array
								// $fme_ccfw_field_names[$fme_ccfw_field_name] = $fme_ccfw_field_name;
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));
								// increment the label suffix 
								$fme_field_label_suffix++;
							}
							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////

						} else if ('select' == $bfield->field_type) {
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////
							$fme_ccfw_field_names = array();
							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								$selectboxopt = unserialize($bfield->options);
								$default_option = $selectboxopt[0][3] ?? '';
								$fme_sdata = array();
								$fme_sdata[''] = __('Choose an option', 'conditional-checkout-fields-for-woocommerce');
								if (!empty($selectboxopt)) {
									for ($i = 0; $i < count($selectboxopt); $i++) {
										$fme_sdata[$selectboxopt[$i][1]] = $selectboxopt[$i][0];
										$default_option_val = '';
										if ($selectboxopt[$i][1] == $default_option) {
											$default_option_val = $selectboxopt[$i][2];
										}
										add_action('wp_footer', function () use ( $fme_ccfw_field_name, $default_option, $i, $default_option_val, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $selectboxopt ) {
											?>
											<script type="text/javascript">
												jQuery(document).ready(function() {
													jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').val('<?php echo esc_attr($default_option); ?>');
													jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').val('<?php echo esc_attr($default_option_val); ?>');

													jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').attr('data-option_price', '<?php echo esc_attr($default_option_val); ?>');

													/////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////
													// variable to store if price should repeat or not
													var fme_ccfw_should_price_repeat = '<?php echo filter_var($fme_ccfw_should_price_repeat); ?>';
													var fme_ccfw_label_suffix = '<?php echo filter_var($fme_field_label_suffix); ?>';
													var fme_should_attach_event_listener = fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix);
													if (true == fme_should_attach_event_listener) {
														jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').on('change', function() {
															var optiontext = jQuery(this).val();
															if ('<?php echo filter_var($selectboxopt[$i][1]); ?>' == optiontext) {
																var field = jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]');
																field.attr('value', '<?php echo filter_var($selectboxopt[$i][2]); ?>');

																// jQuery(this).attr('data-fieldprice', '<?php echo esc_attr($default_option_val); ?>');

															} else if (optiontext == '') {
																jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').attr('value', '')
															}
															//jQuery('body').trigger('update_checkout');
														});
													}
													/////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////
												});
											</script>
											<?php
										});
									}
								}
								$field_arr = array(
									'type' => 'select',
									'id' => $fme_ccfw_field_name,
									'label' => __($fme_ccfw_field_label, 'conditional-checkout-fields-for-woocommerce') . $fprice,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => true,
									'priority' => $bfield->sort_order * 10,
									'options' => $fme_sdata,
									'custom_attributes' => array(
										'data-default_option' => $default_option,
									),
								);
								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {
									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));
								add_action('wp_footer', function () use ( $fme_ccfw_field_name ) {

									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').after('<input type="hidden" name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>" value="">');
											<?php if($fme_ccfw_field_name == 'prefered_dose') { ?>
													jQuery('#prefered_dose').after('<p class="sig" style="width: 100%;"></p>');
													jQuery('#prefered_dose').after('<p class="desc"></p>');
													jQuery('#prefered_dose').after('<span class="product-img" style="width: 100%;"></span>');
													jQuery('#prefered_dose').after('<input type="hidden" name="prefered_dose_custom_text" value="">');
									  				jQuery('#prefered_dose').after('<input type="hidden" name="prefered_dose_custom_price" value="">');
											<?php } ?>
										});
									</script>
									<?php
								});
								// increment the label suffix 
								$fme_field_label_suffix++;
							}
							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////


						} else if ('multiselect' == $bfield->field_type) {
							$fme_msopt = unserialize($bfield->options);
							$default_option = $fme_msopt[0][3] ?? '';

							//$fme_msopt[] = array( 'choose_option', '0', '0', $default_option );
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////
							$fme_ccfw_field_names = array();

							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								$fme_msdata = array();
								$fme_msdatap = array();
								// $fme_msdata['0'] = __('choose_option', 'conditional-checkout-fields-for-woocommerce');
								if (!empty($fme_msopt)) {
									?>
									<input type="hidden" name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>_savedVal" value="">
									<?php
									$defaultOption = $fme_msopt[0][3];
									for ($i = 0; $i < count($fme_msopt); $i++) {
										$fme_msdata[$fme_msopt[$i][1]] = strtolower($fme_msopt[$i][0]);
										add_action('wp_footer', function () use ( $fme_ccfw_field_name, $fme_msopt, $i ) {
											?>
											<script type="text/javascript">
												jQuery(document).ready(function() {
													var selectedOptions = [];
													var a = jQuery('select[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"] option').each(function() {
														if (jQuery(this).val() !== "" && jQuery(this).val() == '<?php echo filter_var($fme_msopt[$i][1]); ?>') {
															jQuery(this).attr('data-attr', '<?php echo filter_var($fme_msopt[$i][2]); ?>');
														}

														if ('' != jQuery(this).val() && jQuery(this).val() == '<?php echo filter_var($fme_msopt[$i][3]); ?>') {
															selectedOptions.push({
																value: '<?php echo esc_html($fme_msopt[$i][2]); ?>',
																key: jQuery(this).val()
															});
															jQuery('input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>_savedVal"]').val(JSON.stringify(selectedOptions));
														}
													});
												});
											</script>
											<?php
										});
									}
								}

								$field_arr = array(
									'type' => 'select',
									'id' => $fme_ccfw_field_name,
									'label' => __($fme_ccfw_field_label, 'conditional-checkout-fields-for-woocommerce') . $fprice,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => true,
									'priority' => $bfield->sort_order * 10,
									'options' => $fme_msdata,
									'custom_attributes' => array(
										'data-default_option' => $default_option,
									),
								);

								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {
									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $default_option, $fme_ccfw_should_price_repeat, $fme_field_label_suffix ) {
									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {

											jQuery("#<?php echo esc_attr($fme_ccfw_field_name); ?>_field").after('<input type="hidden" name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>" value="">');
											jQuery("#<?php echo esc_attr($fme_ccfw_field_name); ?>_field").after('<input type="hidden" name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>" id="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>" value="0">');

											var a = 'select[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"]',
												b = 'input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>"]';
											var baths = [];
											jQuery(a).attr('multiple', 'multiple');
											jQuery(a).select2();
											jQuery(a).next().find('ul li:first').remove();
											jQuery(a).val('<?php echo esc_attr($default_option); ?>').trigger('change');

											/////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////
											// variable to store if price should repeat or not
											var fme_ccfw_should_price_repeat = '<?php echo filter_var($fme_ccfw_should_price_repeat); ?>';
											var fme_ccfw_label_suffix = '<?php echo filter_var($fme_field_label_suffix); ?>';

											var fme_should_attach_event_listener = fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix);
											jQuery(a).change(function() {
												var selectedOptions = [];
												var selectedOptionprice = [];
												jQuery('select[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"] option:selected').each(function() {
													var optionprice = jQuery(this).attr('data-attr');
													if (optionprice == undefined || optionprice == 'undefined') {
														optionprice = '';
													}
													var optionvalue = jQuery(this).val();
													if (optionprice || optionvalue) {
														if (jQuery.trim(optionprice) || jQuery.trim(optionvalue)) {
															selectedOptions.push({
																value: optionprice.trim(),
																key: optionvalue.trim()
															});
															selectedOptionprice.push(optionprice.trim());
														}
													}
												});

												if (selectedOptions.length) {
													jQuery('input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').val(JSON.stringify(selectedOptions));
													jQuery('input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>_savedVal"]').val(JSON.stringify(selectedOptions));
												} else {
													jQuery('input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').val("");
													jQuery('input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>_savedVal"]').val("");
												}
												if (jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?> option:selected').val() == '') {
													jQuery(this).next().find('ul li:first').remove();
												}
												if (true == fme_should_attach_event_listener) {
													if (selectedOptions.length) {
														jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').val(selectedOptionprice.join(','));
													} else {
														jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').val("");
													}
													//jQuery('body').trigger('update_checkout');
												} else {
													jQuery('input[name="multiple_<?php echo esc_attr($fme_ccfw_field_name); ?>_savedVal"]').val('');

												}
											});
											jQuery(a).trigger('change');
										});
									</script>
									<?php
								});

								// add to field names array
								// $fme_ccfw_field_names[$bfield->field_name] = $fme_ccfw_field_name;
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));

								// increment the label suffix 
								$fme_field_label_suffix++;
							}



							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////



						} else if ('radio' == $bfield->field_type) {

							$radioopt = unserialize($bfield->options);
							$default_option = $radioopt[0][3] ?? '';
							for ($j = 1; $j <= $number_of_repeat; $j++) {

								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);

								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);

								$fme_radiodata = array();
								$fme_radiodata = array( '0' => __('Choose an option', 'conditional-checkout-fields-for-woocommerce') );
								if (!empty($radioopt)) {
									for ($i = 0; $i < count($radioopt); $i++) {
										$fme_radiodata[$radioopt[$i][1]] = $radioopt[$i][0];
										add_action('wp_footer', function () use ( $fme_ccfw_field_name, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $radioopt, $i ) {

											?>
											<script type="text/javascript">
												jQuery(document).ready(function() {

													///////////////// ADDED/MODIFIED BY SAQIB //////////////////////
													// variable to store if price should repeat or not
													var fme_ccfw_should_price_repeat = '<?php echo filter_var($fme_ccfw_should_price_repeat); ?>';
													var fme_ccfw_label_suffix = '<?php echo filter_var($fme_field_label_suffix); ?>';

													var fme_should_attach_event_listener = fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix);

													if (true == fme_should_attach_event_listener) {

														jQuery('input[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"]').attr('ischanged', false);
														jQuery('input[name="<?php echo esc_attr($fme_ccfw_field_name); ?>"]').on('change', function() {
															var optiontext = jQuery(this).val();
															if ('<?php echo filter_var($radioopt[$i][1]); ?>' == optiontext) {
																var field = jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]');
																field.attr('value', '<?php echo filter_var($radioopt[$i][2]); ?>');
																//jQuery('body').trigger('update_checkout');
															}
														});
													}
												});
											</script>
											<?php
										});
									}
								}
								$field_arr = array(
									'label' => __($fme_ccfw_field_label, 'conditional-checkout-fields-for-woocommerce'),
									'placeholder' => __($bfield->field_placeholder, 'conditional-checkout-fields-for-woocommerce'),
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => true,
									'id' => $fme_ccfw_field_name,
									'type' => 'radio',
									'options' => $fme_radiodata,
									'priority' => $bfield->sort_order * 10,
									'default' =>  $default_option,
									'custom_attributes' => array(
										'data-default_radio' => $default_option,
									),
								);
								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {
									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}

								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $default_option ) {
									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {

											jQuery("#<?php echo esc_attr($fme_ccfw_field_name); ?>_field").after('<input type="hidden" name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>" value="">');

											var radiocss = jQuery("input[type='radio'][name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").next();
											radiocss.css('display', 'inherit');
											radiocss.append("<br>")

											radiocss.css('margin', '5px');

											jQuery("input[type='radio'][id=<?php echo esc_attr($fme_ccfw_field_name); ?>_0]").hide();
											jQuery("input[type='radio'][id=<?php echo esc_attr($fme_ccfw_field_name); ?>_0]").next().hide();

											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('border', '1px solid #80808078');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('padding', '12px');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('margin', 'revert');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('border-radius', '5px');

											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_<?php echo esc_attr($default_option); ?>').prop('checked', true);

										});
									</script>
									<?php
								});
								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));
								// increment the field label fuffix
								$fme_field_label_suffix++;
							}

							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////
						} else if ('checkbox' == $bfield->field_type) {

							$checkbox_label = $bfield->field_label;
							$ccffw_a = false;
							$ccffw_a = strpos($checkbox_label, 'link,');
							if (false != $ccffw_a) {

								$link = preg_match('/href="(.*?)"/', $checkbox_label, $matches) ? $matches[1] : '';
								$link_text = preg_match('/link_text="(.*?)"/', $checkbox_label, $matches) ? $matches[1] : '';
								if ('' == $link_text) {
									$link_text = $link;
								}
								$checkbox_label = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $checkbox_label);
								$checkbox_label = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $checkbox_label);
							}

							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $checkbox_label);
								$fmeFieldLabel = $this->addPriceWithLabel($fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice);
								$defaultCheckbox = $bfield->checkbox_default ?? 0;
								if ($bfield->is_required) {
									$fmeFieldLabel .= ' <abbr class="required" title="' . esc_attr__('required', 'woocommerce') . '">*</abbr>';
								}
								$field_arr = array(
									'label' => $fmeFieldLabel,
									'placeholder' => $bfield->field_placeholder,
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => false,
									'id' => $fme_ccfw_field_name,
									'type' => 'checkbox',
									'priority' => $bfield->sort_order * 10,
									'default' => ( 1 == $defaultCheckbox ? $bfield->field_placeholder : 0 ),
								);
								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {
									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $defaultCheckbox, $bfield, $request_type ) {


									?>

									<script type="text/javascript">
										jQuery(document).ready(function($) {

											jQuery("input[name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").attr('data-on_checked_value', '<?php echo esc_attr($bfield->field_placeholder); ?>');

											jQuery("input[name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").after('<input type="hidden" id="<?php echo esc_attr($fme_ccfw_field_name); ?>_is_required" name="<?php echo esc_attr($fme_ccfw_field_name); ?>_is_required" data-is_required="<?php echo esc_attr($bfield->is_required); ?>" value="">');

											if (1 == '<?php echo esc_attr($defaultCheckbox); ?>' && !jQuery('input[name="ship_to_different_address"]').is(':checked') && 'shipping' != '<?php echo esc_attr($request_type); ?>') {
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').prop('checked', true);
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').attr('data-default_checked', '1');
											} else {
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').val('0');
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').attr('data-default_checked', '0');
											}

											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').attr('data-checkbox_price', <?php echo esc_attr($bfield->field_price); ?>);


											///////////////// ADDED/MODIFIED BY SAQIB //////////////////////
											// variable to store if price should repeat or not
											var fme_ccfw_should_price_repeat = '<?php echo filter_var($fme_ccfw_should_price_repeat); ?>';
											var fme_ccfw_label_suffix = '<?php echo filter_var($fme_field_label_suffix); ?>';

											var fme_should_attach_event_listener = fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix);

											if (true == fme_should_attach_event_listener) {
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').change(function() {
													if (this.checked) {
														if ('<?php echo esc_attr($bfield->field_placeholder); ?>' != '') {
															jQuery(this).val('<?php echo esc_attr($bfield->field_placeholder); ?>');
														} else {
															jQuery(this).val('yes');
														}
														// jQuery(this).val('Yes');

													} else {
														jQuery(this).val('0');
														jQuery(this).attr('value', '0');
														// jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').val('');
													}
													//jQuery(document.body).trigger('update_checkout');
												});
											} else {
												jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').change(function() {
													if (this.checked) {
														if ('<?php echo esc_attr($bfield->field_placeholder); ?>' != '') {
															jQuery(this).val('<?php echo esc_attr($bfield->field_placeholder); ?>');
														} else {
															jQuery(this).val('yes');
														}
													} else {
														jQuery(this).val('0');
														jQuery(this).attr('value', '0');
													}
													//jQuery('body').trigger('update_checkout');

												});
											}
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('border', '1px solid #80808078');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('padding', '12px');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('margin', 'revert');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>_field').css('border-radius', '5px');
										});
									</script>
									<?php
								});
								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));
								// increment the field label fuffix
								$fme_field_label_suffix++;
							}

							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////
						} else if ('date' == $bfield->field_type) {
							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								$fmeFieldLabel = $this->addPriceWithLabel($fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice);
								$fmeMinDate = $bfield->is_min_date;
								$fmeTodayDate = gmdate('Y-m-d');
								$field_arr = array(
									'type' => 'date',
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'id' => $fme_ccfw_field_name,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'label' => $fmeFieldLabel,
									'placeholder' => $bfield->field_placeholder,
									'priority' => $bfield->sort_order * 10,
									'default' => $fmeTodayDate, // Set default date to current date
									'custom_attributes' => array(
										'min' => ( 0 == $fmeMinDate ) ? $fmeTodayDate : '', // Disable past dates
									),
								);
								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {
									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));


								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $bfield ) {
									?>

									<script>
										jQuery(document).ready(function($) {
											jQuery("input[name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").after('<input type="hidden" id="<?php echo esc_attr($fme_ccfw_field_name); ?>_is_required" name="<?php echo esc_attr($fme_ccfw_field_name); ?>_is_required" data-is_required="<?php echo esc_attr($bfield->is_required); ?>" value="">');

										});
									</script>
									<?php
								});

								// increment the field label fuffix
								$fme_field_label_suffix++;
							}
							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							///////////// ADDED/MODIFIED BY SAQIB ///////////////
						} else if ('time' == $bfield->field_type) {
							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								$fmeFieldLabel = $this->addPriceWithLabel($fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice);
								$field_arr = array(
									'type' => 'time',
									'label' => $fmeFieldLabel,
									'placeholder' => $bfield->field_placeholder,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => false,
									'id' => $fme_ccfw_field_name,
									'priority' => $bfield->sort_order * 10,
								);
								if ('additional' == $request_type) {
									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {
									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}

								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));

								add_action('wp_footer', function () use ( $fme_ccfw_field_name, $bfield ) {
									?>
									<script>
										jQuery(document).ready(function($) {
											jQuery("input[name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").after('<input type="hidden" id="<?php echo esc_attr($fme_ccfw_field_name); ?>_is_required" name="<?php echo esc_attr($fme_ccfw_field_name); ?>_is_required" data-is_required="<?php echo esc_attr($bfield->is_required); ?>" value="">');

										});
									</script>
									<?php
								});

								// increment the field label fuffix
								$fme_field_label_suffix++;
							}

							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////


						} else if ('color' == $bfield->field_type) {
							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								$fmeFieldLabel = $this->addPriceWithLabel($fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice);
								$field_arr = array(
									'label' => $fmeFieldLabel,
									'placeholder' => $bfield->field_placeholder,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => false,
									'id' => $fme_ccfw_field_name,
									'input_class' => array( 'color_sepctrum' ),
									'priority' => $bfield->sort_order * 10,
								);
								if ('additional' == $request_type) {

									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;
								} else {

									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								add_action('wp_footer', function () use ( $fme_ccfw_field_name ) {

									?>
									<script>
										jQuery(document).ready(function($) {
											jQuery(".color_sepctrum").spectrum({
												color: "#123222",
												preferredFormat: "hex",
											});
											jQuery('.color_sepctrum').next().css('width', '100%');
											jQuery('.color_sepctrum').next().find('.sp-preview').css('width', '93%');
											jQuery('#<?php echo esc_attr($fme_ccfw_field_name); ?>').on('change', function() {
												jQuery(this).show();
												jQuery(this).attr('readonly', 'readonly');
											});
										});
									</script>
									<?php
								});
								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));

								// increment the field label fuffix
								$fme_field_label_suffix++;
							}

							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////


						} else if ('heading' == $bfield->field_type) {
							$field_arr = array(
								'priority' => $bfield->sort_order * 10,
								'type' => 'hidden',
								'label' => __($bfield->field_label, 'conditional-checkout-fields-for-woocommerce'),
								'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
								'input_class' => array( 'fme_heading' ),
								'id' => $bfield->field_name,
							);
							if ('additional' == $request_type) {
								$type = 'order';
								$fme_billing_fields[$type][$bfield->field_name] = $field_arr;
							} else {
								$fme_billing_fields[$bfield->field_name] = $field_arr;
							}
							add_action('wp_footer', function () use ( $bfield ) {

								?>
								<script type="text/javascript">
									jQuery(document).ready(function() {
										jQuery('#<?php echo esc_attr($bfield->field_name); ?>_field').find('label').html('<<?php echo filter_var($bfield->heading_type); ?>> <?php echo esc_html($bfield->field_label); ?></<?php echo filter_var($bfield->heading_type); ?>>');
										jQuery('#<?php echo esc_attr($bfield->field_name); ?>_field').find('label').children().css('font-weight', '400');
									});
								</script>
								<?php
							});
						} else if ('paragraph' == $bfield->field_type) {

							$field_arr = array(
								'priority' => $bfield->sort_order * 10,
								'type' => 'hidden',
								'label' => ' ',
								//'label' => __($bfield->field_label, 'conditional-checkout-fields-for-woocommerce'),
								'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
								'input_class' => array( 'fme_heading' ),
								'id' => $bfield->field_name,
							);
							if ('additional' == $request_type) {
								$type = 'order';
								$fme_billing_fields[$type][$bfield->field_name] = $field_arr;
							} else {
								$fme_billing_fields[$bfield->field_name] = $field_arr;
							}
							add_action('wp_footer', function () use ( $bfield ) {
								?>
								<script type="text/javascript">
									jQuery(document).ready(function() {
										jQuery('#<?php echo esc_attr($bfield->field_name); ?>_field').find('label').html('<<?php echo filter_var($bfield->heading_type); ?>> <?php echo trim(json_encode(wp_kses_post($bfield->field_label), JSON_HEX_APOS | JSON_HEX_QUOT), '"'); ?> </<?php echo filter_var($bfield->heading_type); ?>>');
										// jQuery('#<?php echo esc_attr($bfield->field_name); ?>_field').find('label').children().css('font-size', '16px');
									});
								</script>
								<?php
							});
						} else if ('file' == $bfield->field_type) {
							for ($j = 1; $j <= $number_of_repeat; $j++) {
								// create a unique name for field
								$fme_ccfw_field_name = $this->fme_get_unique_field_name($fme_field_label_suffix, $bfield->field_name);
								// field label
								$fme_ccfw_field_label = $this->fme_get_unique_field_label($fme_should_field_repeat, $fme_field_label_suffix, $bfield->field_label);
								// add price with label
								$fmeFieldLabel = $this->addPriceWithLabel($fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice);

								$field_arr = array(
									'label' => $fmeFieldLabel,
									'placeholder' => $bfield->field_placeholder,
									'required' => ( 0 == $bfield->is_required ? false : true ),
									'class' => explode(',', $bfield->is_class . ' ' . $bfield->field_id),
									'clear' => false,
									'id' => $fme_ccfw_field_name,
									'type' => 'hidden',
									'priority' => $bfield->sort_order * 10,
								);
								if ('additional' == $request_type) {

									$type = 'order';
									$fme_billing_fields[$type][$fme_ccfw_field_name] = $field_arr;

									if (isset($bfield->field_file_size) && '' != $bfield->field_file_size) {
										$fme_allowed_file_size = unserialize($bfield->field_file_size);
										$fme_type_file_type = $fme_allowed_file_size[1];
										$fme_file_maximum_size = $fme_allowed_file_size[0];
									}
								} else {

									$fme_billing_fields[$fme_ccfw_field_name] = $field_arr;
								}
								if (isset($bfield->field_file_size) && '' != $bfield->field_file_size) {
									$fme_allowed_file_size = unserialize($bfield->field_file_size);
									$fme_type_file_type = $fme_allowed_file_size[1];
									$fme_file_maximum_size = $fme_allowed_file_size[0];
								}
								add_action('wp_footer', function () use ( $bfield, $fme_ccfw_field_name, $fme_type_file_type, $fme_file_maximum_size, $fme_ccfw_should_price_repeat, $fme_field_label_suffix ) {

									?>
									<script type="text/javascript">
										jQuery(document).ready(function() {
											jQuery("input[name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").after('<input type="file" class="input-file" accept="<?php echo esc_attr($bfield->field_extensions); ?>" name="fme_<?php echo esc_attr($fme_ccfw_field_name); ?>" id="fme_<?php echo esc_attr($fme_ccfw_field_name); ?>" placeholder="<?php echo esc_attr($bfield->field_placeholder); ?>"><small id="fme_label_<?php echo esc_attr($fme_ccfw_field_name); ?>"></small>');
											jQuery("input[name=<?php echo esc_attr($fme_ccfw_field_name); ?>]").attr('typee', 'file');
											jQuery("input[name=fme_<?php echo esc_attr($fme_ccfw_field_name); ?>]").change(function(e) {
												e.preventDefault();
												var file_data = jQuery(this).prop('files')[0];
												var filename = file_data.name;
												filename = filename.replace(/\s+/g, '_');
												var n = filename.lastIndexOf('/');
												var selectfilename = filename.substring(n + 1);
												var form_data = new FormData();
												var validExtensions = '<?php echo filter_var($bfield->field_extensions); ?>';
												form_data.append('fme<?php echo esc_attr($fme_ccfw_field_name); ?>', file_data);
												if ('<?php echo filter_var($fme_type_file_type); ?>' == 'MB' && '' != '<?php echo filter_var($fme_file_maximum_size); ?>') {
													var fme_selected_file_size = file_data.size;
													var file_size = fme_selected_file_size / 1000000;
												} else if ('<?php echo filter_var($fme_type_file_type); ?>' == 'KB' && '' != '<?php echo filter_var($fme_file_maximum_size); ?>') {
													var fme_selected_file_size = file_data.size;
													var file_size = fme_selected_file_size / 1000;
												}
												if (file_size > '<?php echo filter_var($fme_file_maximum_size); ?>' && '' != '<?php echo filter_var($fme_file_maximum_size); ?>') {
													alert('File size must be Less than and equal to ' + '<?php echo filter_var($fme_file_maximum_size); ?>' + '<?php echo filter_var($fme_type_file_type); ?>');
													jQuery('input[name=fme_<?php echo esc_attr($fme_ccfw_field_name); ?>]').val('');
												} else {

													jQuery.ajax({
														url: "<?php echo filter_var(admin_url('/admin-ajax.php?action=fme_upload_pic&id=fme' . $fme_ccfw_field_name . '&ext=' . $bfield->field_extensions . '&security=' . wp_create_nonce('fme_upload_pic') . '')); ?>",
														cache: false,
														contentType: false,
														processData: false,
														data: form_data,
														type: 'post',
														success: function(response) {
															if (response == 'invalid') {
																alert("Invalid file type Please choose only " + validExtensions + ' files');
															} else {
																if (response != '') {

																	jQuery('input[name=fme_<?php echo esc_attr($fme_ccfw_field_name); ?>]').prev().attr('value', filename);
																	jQuery('#fme_label_<?php echo esc_attr($fme_ccfw_field_name); ?>').text(selectfilename + ':- File is selected');

																	let fileField = jQuery('#fme_<?php echo esc_attr($fme_ccfw_field_name); ?>');

																	let errorSpan = fileField.closest('.form-row').find('.error');
																	if (errorSpan.length) {
																		if (errorSpan.css('display') === 'block') {
																			errorSpan.css({
																				'display': 'none'
																			}).removeClass('required');
																		}
																	}

																	///////////////// ADDED/MODIFIED BY SAQIB //////////////////////
																	// variable to store if price should repeat or not
																	var fme_ccfw_should_price_repeat = '<?php echo filter_var($fme_ccfw_should_price_repeat); ?>';
																	var fme_ccfw_label_suffix = '<?php echo filter_var($fme_field_label_suffix); ?>';

																	var fme_should_attach_event_listener = fme_get_should_attach_event_listener_for_repeat_price(fme_ccfw_should_price_repeat, fme_ccfw_label_suffix);

																	if (true == fme_should_attach_event_listener) {
																		if ('' != '<?php echo esc_attr($bfield->field_price); ?>') {
																			jQuery('input[name="fme_ccfw_price_<?php echo esc_attr($fme_ccfw_field_name); ?>"]').attr('value', "<?php echo esc_attr($bfield->field_price); ?>");
																		}
																		//jQuery('body').trigger('update_checkout');
																	}

																}
															}
														}
													});
												}

											});

											jQuery('form.checkout').on('submit', function(e) {
												let isValid = true;
												let fileField = jQuery('#fme_<?php echo esc_attr($fme_ccfw_field_name); ?>');

												if (!fileField.val()) {
													e.preventDefault(); // prevent form submission
													isValid = false;

													let parentRow = fileField.closest('.form-row');
													let label = parentRow.find('label');
													if (label.length) {
														let errorSpan = fileField.closest('.form-row').find('.error');
														if (errorSpan.length) {
															errorSpan.css({
																'display': 'block'
															}).addClass('required');
														}
													}
												}

												return isValid;
											});
										});
									</script>
									<?php
								});
								// add to field names array
								$fme_ccfw_field_names[$fme_ccfw_field_name] = json_encode(array( 'fme_label_suffix' => $fme_field_label_suffix, 'fme_field_data' => $bfield ));

								// increment the field label fuffix
								$fme_field_label_suffix++;
							}

							// save the field name to session
							$this->fme_ccfw_add_field_names_to_session($fme_ccfw_field_names);
							/////////////////////////////////////////////// ADDED/MODIFIED BY SAQIB /////////////////////////////////////////////////


						}
					} else {
						if (array_key_exists($bfield->field_name, $fme_billing_fields) !== false) {
							unset($fme_billing_fields[$bfield->field_name]);
						}
						//haseeb changed to hide order comments if disabled 
						if ('order_comments' == $bfield->field_name) {
							$type = 'order';
							unset($fme_billing_fields[$type][$bfield->field_name]);
						}
					}
				}
			}

			return $fme_billing_fields;
		}


		/**
		 * Function to add field names to session
		 * 
		 * @param array $fme_ccfw_field_names
		 * 
		 * @return void
		 */

		private function fme_ccfw_add_field_names_to_session( $fme_ccfw_field_names ) {

			$fme_ccfw_field_names_session = isset($_SESSION['fme_ccfw_field_names']) ? map_deep($_SESSION['fme_ccfw_field_names'], 'sanitize_text_field') : array();
			$fme_all_field_names_array = isset($_SESSION['fme_ccfw_field_names']) ? array_merge($fme_ccfw_field_names_session, $fme_ccfw_field_names) : $fme_ccfw_field_names;
			$_SESSION['fme_ccfw_field_names'] = $fme_all_field_names_array;
		}

		public function fme_get_billing_fields( $type ) {
			global $wpdb;
			$fme_result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_type!="" AND type = %s ORDER BY length(sort_order), sort_order', $type));
			return $fme_result;
		}
		/**
		 * Function to get all default fields from the FmeCCFA_fields table.
		 *
		 * @since 1.3.8
		 * @return array return the default fields that are disabled
		 */
		public function fme_get_default_fields() {
			global $wpdb;
			$fme_result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_type!="" AND field_mode = %s AND is_enable = %s', 'default', 0));
			return $fme_result;
		}
		/**
		 * A function to check how many times a field should repeat itself
		 * 
		 * @param string $cart_condition cart count or specific prod qty
		 * @param array $product_ids
		 * @return int  $number_of_repeat
		 */
		public function how_many_time_to_repeat( $cart_condition, $product_ids = array() ) {
			// Initialize total number_of_repeat
			$number_of_repeat = 0;

			if ('cart_count' == $cart_condition) {

				$number_of_repeat = WC()->cart->get_cart_contents_count();
			} elseif ('product_qty' == $cart_condition) {
				$cart_items = WC()->cart->get_cart_item_quantities();
				$c_items = WC()->cart->get_cart_contents();

				// Loop through each product ID

				foreach ($c_items as $key => $cart_item) {

					$product_id = isset($cart_item['product_id']) ? $cart_item['product_id'] : null;
					$variation_id = isset($cart_item['variation_id']) ? $cart_item['variation_id'] : null;


					// check if cart item product id exists in cart items
					if (in_array($product_id, $product_ids) || in_array($variation_id, $product_ids)) {
						// Increment the total number_of_repeat with the quantity of the product in the cart
						$number_of_repeat += $cart_item['quantity'];
					}
				}
			}

			// Return the total number_of_repeat
			return $number_of_repeat;
		}




		/**
		 * Function to get custom fields data to show in order details and send in email as well.
		 * 
		 * @param int $order_id id of the order
		 * 
		 * @return string $output html of the custom fields
		 */
		private function fme_get_custom_fields_data( $order_id ) {
			/////////////////////////////////////////////////////// ADDED BY SAQIB /////////////////////////////////
			// display the repeated fields data on front-end 
			$order = wc_get_order($order_id);
			$fme_ccfw_order_repeated_fields = $order->get_meta('fme_ccfw_field_names');
			$fme_ccfw_order_repeated_fields = maybe_unserialize($fme_ccfw_order_repeated_fields);
			$output = '';
			if (!empty($fme_ccfw_order_repeated_fields)) {
				foreach ($fme_ccfw_order_repeated_fields as $fme_ccfw_order_repeated_field => $fme_repeated_field_data) {
					$field_type = $fme_repeated_field_data['field_type'];
					$field_label = $fme_repeated_field_data['label'];
					$field_value = $order->get_meta($fme_ccfw_order_repeated_field);

					if ('checkbox' == $field_type) {

						$ccffw_a = false;
						$ccffw_a = strpos($field_label, 'link,');

						if (false != $ccffw_a) {
							$link = preg_match('/href="(.*?)"/', $field_label, $matches) ? $matches[1] : '';
							$link_text = preg_match('/link_text="(.*?)"/', $field_label, $matches) ? $matches[1] : '';
							if ('' == $link_text) {
								$link_text = $link;
							}
							$field_label = str_replace(array( 'href="' . $link . '"', 'link_text="' . $link_text . '"', ',', '}' ), '', $field_label);

							$field_label = str_replace('{link', '<a href="' . $link . '" target="_blank" >' . $link_text . '</a>', $field_label);
						}
					}
					if (!empty($field_value) && '' != $field_value) {
						$output .= '<br><strong>' . __($field_label . ' ' . $fme_repeated_field_data['suffix'], 'conditional-checkout-fields-for-woocommerce') . ':</strong> ' . $field_value;
					}
				}
			}

			return filter_var($output);
			/////////////////////////////////////////////////////// ADDED BY SAQIB /////////////////////////////////
		}



		// Function to append an alphabet to the element at the 1 index in each sub-array
		public function fme_append_alphabet_multi( $array, $alphabet ) {
			// Iterate over each sub-array in the main array
			foreach ($array as &$sub_array) {
				// Iterate over each sub-array within the sub-array
				foreach ($sub_array as &$inner_array) {
					// Append the alphabet to the element at the 1 index

					$fme_condition_field_number_of_repeat = $this->fme_check_field_repeat($inner_array[1]);
					if (0 < $fme_condition_field_number_of_repeat && ( '' != $alphabet && 'A' != $alphabet && '1' != $alphabet )) {
						$inner_array[1] .= '_' . $alphabet;
					}
				}
			}
			return $array;
		}


		/**
		 * Function to check particular field number of repeat based on field name passed
		 * 
		 * @param string $field_name name of the field
		 * 
		 * @return int $number_of_repeat the field number of times field should repeat
		 */
		private function fme_check_field_repeat( $field_name ) {
			global $wpdb;

			$fme_result = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'FmeCCFA_fields WHERE field_name = %s', $field_name));


			$repeat_rules = isset($fme_result->repeat_rules) ? maybe_unserialize($fme_result->repeat_rules) : array();


			$number_of_repeat = 0;

			if (isset($repeat_rules['fme_is_repeat']) && 'on' == $repeat_rules['fme_is_repeat']) {

				// added by saqib
				$fme_repeat_based_on = isset($repeat_rules['fme_repeat_based_on']) ? filter_var($repeat_rules['fme_repeat_based_on']) : 'cart_count';
				$fme_repeat_for_products = isset($repeat_rules['fme_repeat_for_products']) ? map_deep($repeat_rules['fme_repeat_for_products'], 'filter_var') : array();

				$number_of_repeat = $this->how_many_time_to_repeat($fme_repeat_based_on, $fme_repeat_for_products);
			}

			return $number_of_repeat;
		}



		/**
		 * Function to get unique field name
		 * 
		 * @param string $fme_field_label_suffix suffix of the field label
		 * @param string $field_name name of the field
		 * 
		 * @return string unique field name
		 */
		private function fme_get_unique_field_name( $fme_field_label_suffix, $field_name ) {
			$fme_unique_field_name = ( '' != $fme_field_label_suffix && ( 'A' != $fme_field_label_suffix && '1' != $fme_field_label_suffix ) ) ? $field_name . '_' . $fme_field_label_suffix : $field_name;
			return $fme_unique_field_name;
		}

		/**
		 * Function to get unique field label
		 * 
		 * @param int $fme_should_field_repeat 1 or 0 to know if the field should repeat or not
		 * @param string $fme_field_label_suffix suffix of the field label
		 * @param string $field_name name of the field
		 * 
		 * @return string unique field label
		 */
		private function fme_get_unique_field_label( $fme_should_field_repeat, $fme_field_label_suffix, $field_label ) {
			$fme_ccfw_field_label = $fme_should_field_repeat ? ( $field_label . ' ' . $fme_field_label_suffix ) : $field_label;
			return $fme_ccfw_field_label;
		}

		private function addPriceWithLabel( $fme_should_field_repeat, $fme_ccfw_should_price_repeat, $fme_field_label_suffix, $fme_ccfw_field_label, $fprice ) {
			if ($fme_should_field_repeat) {
				if (0 != $fme_ccfw_should_price_repeat || ( 'A' == $fme_field_label_suffix || 1 == $fme_field_label_suffix )) {
					$fmeFieldLabel = $fme_ccfw_field_label . $fprice;
				} else {
					$fmeFieldLabel = $fme_ccfw_field_label;
				}
			} else {
				$fmeFieldLabel = $fme_ccfw_field_label . $fprice;
			}
			return $fmeFieldLabel;
		}
	}

	new Fme_Ccffw_Front();
}
?>
