<?php
namespace GS_Product_Configurator;

use GFAPI;
use GFFormDisplay;
use GFForms;
use GFFormsModel;
use GFCommon;
use GS_Product_Configurator;
use GS_Product_Configurator\Abstracts\WC_Template_Intercept;
use WC_Product;

defined( 'ABSPATH' ) || die();

/**
 * Class to prepare and display configured Gravity Forms inside WooCommerce product pages.
 */
class WC_Product_Form_Display extends WC_Template_Intercept {
	/**
	 * What comes before the GF <form>
	 *
	 * @var string
	 */
	public $before_form_markup;

	/**
	 * What comes inside the GF <form>
	 *
	 * @var string
	 */
	public $form_markup;

	/**
	 * What comes after the GF <form>
	 *
	 * @var string
	 */
	public $after_form_markup;

	/**
	 * The GF <form> attributes in array form.
	 *
	 * @var array<string, string>
	 */
	public $form_attributes;

	/**
	 * The current product. Used in filter callbacks.
	 *
	 * @var \WC_Product|false|null
	 */
	public $product;

	/**
	 * Whether or not the form was submitted using Save & Continue.
	 *
	 * @var bool
	 */
	public $saved_for_later;

	/**
	 * Arbitrary ID for the injected base price that _hopefully_ shouldn't conflict with any other
	 * field IDs.
	 */
	const BASE_PRICE_PRODUCT_FIELD_ID = 91991;

	public function __construct() {
		parent::__construct();

		add_filter( 'gform_pre_render', [ $this, 'inject_base_price_product_field' ], 5, 4 ); // Priority 5 to inject prior to GPPA population.

		add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'before_add_to_cart_button' ], 10 );
		add_action( 'woocommerce_after_add_to_cart_form', [ $this, 'after_add_to_cart_form' ], 10 );

		add_filter( 'gform_confirmation', [ $this, 'gform_confirmation'], 50, 4 );
		add_filter( 'gppa_ajax_form_pre_render', [ $this, 'inject_base_price_product_field_gppa_ajax' ], 10 );
		add_filter( 'gform_product_info', [ $this, 'inject_base_price_into_product_info' ], 10, 3 );
		add_action( 'woocommerce_add_to_cart', [ $this, 'refresh_product_price' ], 11, 6 );

		add_filter( 'gform_field_css_class', [ $this, 'maybe_add_quantity_class'], 10, 3 );

		add_action( 'wp_loaded', [ $this, 'bypass_woocommerce_submission_on_save_and_continue' ], 15 );
	}

	/**
	 * Prevents WooCommerce from handling the submission when the Save & Continue form is submitted.
	 *
	 * @return void
	 */
	public function bypass_woocommerce_submission_on_save_and_continue() {
		if ( ! class_exists( 'WC_Form_Handler' ) ) {
			return;
		}

		if ( ! rgpost( 'gform_save' ) && ! rgpost( 'gform_send_resume_link_button' ) && ! rgpost( 'gform_resume_email' ) ) {
			return;
		}

		remove_action( 'wp_loaded', [ 'WC_Form_Handler', 'add_to_cart_action' ], 20 );
	}

	/**
	 * Get the templates that this class is capable of intercepting and injecting the Gravity Form into.
	 *
	 * @return string[]
	 */
	public function get_templates() {
		/**
		 * Filter the WooCommerce templates to inject Gravity Forms into.
		 *
		 * @param string[] $templates
		 */
		return apply_filters( 'gspc_templates_to_add_form_in', [
			'single-product/add-to-cart/simple.php',
			'single-product/add-to-cart/variable.php',
			'single-product/add-to-cart/subscription.php',
			'single-product/add-to-cart/variable-subscription.php',
			'single-product/add-to-cart/appointment.php', // https://bookingwp.com/
			'single-product/add-to-cart/booking.php', // WooCommerce and Yith Bookable Products
		] );
	}

	/**
	 * Render the form into a variable and split and output it later.
	 *
	 * @param int $form_id
	 * @param \WC_Product $product
	 *
	 * @return boolean
	 */
	public function create_form( $form_id, $product ) {
		global $_gf_uploaded_files;

		if ( ! gs_product_configurator()->has_feed( $form_id ) ) {
			return false;
		}

		if ( ! class_exists( 'GFFormDisplay' ) ) {
			require_once( \GFCommon::get_base_path() . '/form_display.php' );
		}

		/*
		 * Unset GFFormDisplay::$submission[ $form_id ] if the form has been successfully submitted so
		 * the confirmation does not show and the form is re-displayed.
		 *
		 * Additionally, this variable can get into a very bizarre state if the form has conditional logic
		 * on the submit button and the form is submitted. Specifically, it'll just contain `is_spam` = false.
		 */
		if (
			isset( GFFormDisplay::$submission[ $form_id ] ) &&
			(
				(
					// is_valid isn't always present.
					rgar( GFFormDisplay::$submission[ $form_id ], 'is_valid' )
					&& ! empty( GFFormDisplay::$submission[ $form_id ]['lead'] )
				)
				||
				// For when the variable is in a wacky state.
				(
					! isset( GFFormDisplay::$submission[ $form_id ]['form'] ) &&
					isset( GFFormDisplay::$submission[ $form_id ]['is_spam'] )
				)
			)
		) {
			// If the form was submitted using Save & Continue, we want to let the confirmation show.
			if ( rgar( GFFormDisplay::$submission[ $form_id ], 'saved_for_later' ) ) {
				gs_product_configurator()->log_debug( __METHOD__ . '() Form was submitted using Save & Continue. Not clearing out submission values.' );
				$this->saved_for_later = true;
			} else {
				gs_product_configurator()->log_debug( __METHOD__ . '() Clearing out existing submission values before displaying the form again.' );

				unset( GFFormDisplay::$submission[ $form_id ] );

				// Clear out multi-file upload fields.
				if ( ! empty( $_gf_uploaded_files ) ) {
					$_gf_uploaded_files = [];
				}

				if ( isset( \GFFormsModel::$uploaded_files[ $form_id ] ) ) {
					unset( \GFFormsModel::$uploaded_files[ $form_id ] );
				}

				// Clear out pertinent $_POST and $_FILES superglobals.
				if ( ! empty( $_POST ) ) {
					$_POST = [];
				}

				if ( ! empty( $_FILES ) ) {
					$_FILES = [];
				}
			}

			do_action( 'gspc_reset_form_before_markup', $form_id, $product );
		}

		$this->add_hooks();
		$saved = $this->save_form_markup( $form_id, $product );
		$this->remove_hooks();

		return $saved;
	}

	/**
	 * Get what comes before <form and store it in $this->before_form
	 * Get what comes after the <form> up to </form>  and store it in $this->form
	 * Get what comes after </form> and store it in $this->after_form
	 *
	 * @param int $form_id
	 * @param \WC_Product $product
	 *
	 * @return boolean
	 */
	public function save_form_markup( $form_id, $product ) {
		$form = GFAPI::get_form( $form_id );

		if ( ! $form ) {
			return false;
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Generating form markup for form ID ' . $form_id );

		/**
		 * Inject a hidden product field into the form that includes the base price.
		 */
		$this->product = $product;

		/**
		 * Action that runs before a form is rendered for a product. Useful for adding actions/filters to the form.
		 *
		 * @param int $form_id
		 * @param \WC_Product $product
		 */
		do_action( 'gspc_pre_product_form', $form_id, $product );

		/** @var GFEntry */
		$field_values = apply_filters( 'gspc_product_form_field_values', [], $product );

		/** @var string $form_markup */
		$form_markup = GFForms::get_form( $form_id, false, false, false, $field_values );

		remove_filter( 'gform_pre_render', [ $this, 'inject_base_price_product_field' ], 5 );

		/*
		 * Action that runs after a form is rendered for a product. Useful for removing actions/filters from the form.
		 *
		 * @param int $form_id
		 * @param \WC_Product $product
		 */
		do_action( 'gspc_post_product_form', $form_id, $product );

		/**
		 * If the markup only contains a confirmation wrapper, then we need to display that and can skip the logic below.
		 */
		if ( strpos( $form_markup, "<div id='gform_confirmation_wrapper_" ) !== false && rgpost( 'gform_resume_email' ) ) {
			$this->before_form_markup = '';
			$this->form_markup        = $form_markup;
			$this->after_form_markup  = '';
			$this->saved_for_later    = true;

			return true;
		}

		/**
		 * Make GSPC form wrapper classes BEM compatible. By default Gravity Forms just takes any custom classes in
		 * the form classes and adds `_wrapper`.
		 */
		$form_markup = str_replace( 'gspc__form_wrapper', 'gspc__form-wrapper', $form_markup );
		$form_markup = str_replace( 'gspc__form--has-pages_wrapper', 'gspc__form-wrapper--has-pages', $form_markup );

		$form_open_tag_pos  = strpos( $form_markup, '<form' );
		$form_close_tag_pos = strpos( $form_markup, '</form>' );

		if ( $form_open_tag_pos === false || $form_close_tag_pos === false ) {
			return false;
		}

		$before_form = substr( $form_markup, 0, $form_open_tag_pos );
		$form        = substr( $form_markup, $form_open_tag_pos, $form_close_tag_pos - $form_open_tag_pos );
		$after_form  = substr( $form_markup, $form_close_tag_pos );

		// Extract the form attributes as an array and remove the <form>
		preg_match( '/<form(.*?)>/', $form, $matches );

		$attributes = shortcode_parse_atts( $matches[1] );

		// This should always be an array. If it's not, something larger is wrong.
		if ( ! is_array( $attributes ) ) {
			return false;
		}

		$this->form_attributes = $attributes;
		$form                  = str_replace( $matches[0], '', $form );

		// Remove </form> from after_form
		$after_form = str_replace( '</form>', '', $after_form );

		// Inject a hidden field into the form markup that contains the product ID.
		// input_ prefix is needed for GPPA to get it included in the AJAX payload.
		$form .= '<input type="hidden" name="input_gspc_product_id" value="' . $product->get_id() . '" />';
		$form .= '<input type="hidden" name="input_gspc_variation_id" value="" />';

		// Used to keep track of the main product price when variations are reset.
		$form .= '<input type="hidden" name="gspc_product_price" value="' . $product->get_price() . '" />';

		// Inject a hidden field with the same name and value as the add to cart button
		// just in case the user submits the form by pressing enter which will prevent the button value from coming through.
		$form .= '<input type="hidden" name="add-to-cart" value="' . $product->get_id() . '" />';

		/**
		 * Filter the final form markup used to display the form in a product.
		 *
		 * @param string $form The form markup.
		 * @param \WC_Product $product
		 */
		$form = apply_filters( 'gspc_product_form_markup', $form, $product );

		$this->before_form_markup = $before_form;
		$this->form_markup        = $form;
		$this->after_form_markup  = $after_form;

		return true;
	}

	/**
	 * AJAX callback for injecting the base price using a hidden product ID field.
	 *
	 * Note, variations are implicitly supported here because we use JavaScript to update the base product price
	 * when a variation is selected/found.
	 *
	 * @param GFForm $form
	 *
	 * @return GFForm
	 */
	public function inject_base_price_product_field_gppa_ajax( $form ) {
		$product_id   = rgars( $_POST, 'field-values/gspc_product_id' );
		$variation_id = rgars( $_POST, 'field-values/gspc_variation_id' );

		if ( ! $product_id ) {
			return $form;
		}

		// Use the variation ID if it's present and different from the product ID.
		if ( $variation_id && $variation_id != $product_id ) {
			$product_id = $variation_id;
		}

		$this->product = wc_get_product( $product_id );
		$form          = $this->inject_base_price_product_field( $form );

		return $form;
	}

	/**
	 * Injects the base price into Gravity Forms product info if the entry was processed
	 * by GS Product Configurator.
	 *
	 * @param GFProductFields $product_info
	 * @param GFForm $form
	 * @param GFEntry $entry
	 *
	 * @return GFProductFields
	 */
	public function inject_base_price_into_product_info( $product_info, $form, $entry ) {
		if ( ! gs_product_configurator()->get_single_submission_feed( $entry ) ) {
			return $product_info;
		}

		if ( ! rgar( $entry, 'id' ) ) {
			return $product_info;
		}

		$product_id   = gform_get_meta( $entry['id'], GS_Product_Configurator::ENTRY_WC_PRODUCT_ID );
		$variation_id = gform_get_meta( $entry['id'], GS_Product_Configurator::ENTRY_WC_VARIATION_ID );

		if ( $variation_id && $variation_id !== $product_id ) {
			$product = wc_get_product( $variation_id );
		} else {
			$product = wc_get_product( $product_id );
		}

		if ( ! $product ) {
			return $product_info;
		}

		$base_price = $product->get_price();
		$currency   = new \RGCurrency( \GFCommon::get_currency() );

		/**
		 * Ideally this shows at the top of the list, but array_unshift causes some issues where blank items get
		 * added to the order summary via GF_Order_Factory::create_from_entry(), GF_Order_Factory::create_from_form(),
		 * and GF_Order_Factory::get_products()
		 */
		$product_info['products'][ self::BASE_PRICE_PRODUCT_FIELD_ID ] = [
			'name'     => $product->get_name(),
			'price'    => $currency->to_money( (float) $base_price ),
			'quantity' => 1,
		];

		return $product_info;
	}

	/**
	 * Inject a hidden product field into the form that includes the base price.
	 *
	 * @param GFForm $form
	 * @param bool $ajax
	 * @param array<string, mixed> $field_values
	 * @param string $context
	 *
	 * @return GFForm
	 */
	public function inject_base_price_product_field( $form, $ajax = null, $field_values = null, $context = 'form_display' ) {
		/** @var \WC_Product|null $product */
		$product = null;

		if ( $this->product ) {
			$product = $this->product;
		}

		// If we're in gform_pre_process or AJAX next/prev, we need to get the product differently.
		if ( ! $product && rgpost( 'add-to-cart' ) ) {
			$product_id = rgpost( 'add-to-cart' );
			$product    = wc_get_product( $product_id );
		}

		// If the context is form_config and wp_doing_ajax(), then we need to infer the product from the referring URL
		// and verify that the product page's embedded form is the one being processed.
		//
		// See https://github.com/gravityforms/gravityforms/pull/2889
		if ( $context === 'form_config' && wp_doing_ajax() ) {
			$referer = wp_get_referer();

			if ( ! $referer ) {
				return $form;
			}

			$product_id = url_to_postid( $referer );

			if ( ! $product_id ) {
				return $form;
			}

			$referer_product = wc_get_product( $product_id );

			if ( ! $referer_product ) {
				return $form;
			}

			$product_form = gspc_get_product_form( $referer_product );

			if ( ! $product_form || $product_form['id'] !== $form['id'] ) {
				return $form;
			}

			$product = $referer_product;
		}

		if ( ! $product ) {
			return $form;
		}

		$base_price = $product->get_price();

		$gspc_base_price_id = self::BASE_PRICE_PRODUCT_FIELD_ID;

		$currency = new \RGCurrency( \GFCommon::get_currency() );

		$base_price_field = new \GF_Field_HiddenProduct( [
			'id'        => $gspc_base_price_id,
			'type'      => 'product',
			'inputType' => 'hiddenproduct',
			'label'     => $product->get_name(),
			'basePrice' => $currency->to_money( (float) $base_price ),
			'formId'    => $form['id'],
			'inputs'    => [
				[ 'id' => $gspc_base_price_id . '.1', 'label' => 'Name', 'name' => '' ],
				[ 'id' => $gspc_base_price_id . '.2', 'label' => 'Price', 'name' => '' ],
				[ 'id' => $gspc_base_price_id . '.3', 'label' => 'Quantity', 'name' => '' ],
			],
		] );

		// Add the base price field to the beginning of $form['fields'] so it shows sooner in the order summary.
		array_unshift( $form['fields'], $base_price_field );

		return $form;
	}

	/**
	 * @param WC_Product $product
	 *
	 * @return void
	 */
	public function before_add_to_cart_button( $product ) {
		echo $this->form_markup;
	}

	/**
	 * Adds the necessary hooks to "merge" the Gravity Forms form with the WooCommerce form element.
	 *
	 * @return void
	 */
	public function add_hooks() {
		add_filter( 'gform_submit_button', [ $this, 'hide_submit_button' ], 10, 2 );
		add_filter( 'gform_pre_render', [ $this, 'add_form_class' ], 10, 3 );
	}

	/**
	 * Hide the submit button using positioning that way the submit event isn't caught and the submission is aborted
	 * due to the submit button being hidden.
	 *
	 * @param string $button
	 * @param GFForm  $form
	 *
	 * @return string
	 */
	public function hide_submit_button( $button, $form ) {
		$button = rgar( $form, 'button' );

		if ( ! $button ) {
			$button = [ 'type' => 'link' ];
		}

		$button = GFFormDisplay::get_form_button( $form['id'], "gform_submit_button_{$form['id']}", $button, __( 'Submit', 'gravityforms' ), 'gform_button gspc__submit--hidden', __( 'Submit', 'gravityforms' ), 0 );

		return $button;
	}

	/**
	 * Add GSPC class to the form wrapper.
	 *
	 * @param GFForm $form
	 * @param bool $ajax
	 * @param array<string, mixed> $field_values
	 *
	 * @return GFForm
	 */
	public function add_form_class( $form, $ajax, $field_values ) {
		if ( ! isset( $form['cssClass'] ) ) {
			$form['cssClass'] = '';
		}

		$fields_by_type = wp_list_pluck( $form['fields'], 'type' );

		$form['cssClass'] .= ' gspc__form';

		if ( in_array( 'page', $fields_by_type, true ) ) {
			$form['cssClass'] .= ' gspc__form--has-pages';
		}

		$form['cssClass'] = trim( $form['cssClass'] );

		return $form;
	}

	/**
	 * Remove hooks so other forms are not affected.
	 *
	 * @return void
	 */
	public function remove_hooks() {
		remove_filter( 'gform_submit_button', [ $this, 'hide_submit_button' ] );
		remove_filter( 'gform_pre_render', [ $this, 'add_form_class' ] );
	}

	/**
	 * @return void
	 */
	public function after_add_to_cart_form() {
		echo $this->after_form_markup;
	}

	/**
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return false|void
	 */
	public function before_output_buffer( $template_name, $template_path, $located, $args ) {
		global $product;

		if ( empty( $product ) ) {
			return false;
		}

		$form_id = gspc_get_product_form_id( $product );

		/**
		 * If the product is not purchasable, we don't want to display the form. Run it through WooCommerce's
		 * is_purchasable() method.
		 */
		$display_form = $product->is_purchasable();

		/**
		 * If the product is out of stock and cannot be backordered, we don't want to display the form.
		 */
		if ( ! $product->is_in_stock() && ! $product->backorders_allowed() ) {
			$display_form = false;
		}

		/**
		 * Filter whether to display the form in the product page.
		 *
		 * @param bool $display_form
		 * @param \WC_Product $product
		 * @param int|null $form_id
		 * @param array<string, mixed> $args
		 *
		 * @since 1.0-beta-2.5
		 */
		$display_form = apply_filters( 'gspc_display_form_in_product_page', $display_form, $product, $form_id, $args );

		if ( ! $display_form || ! $form_id || ! $this->create_form( $form_id, $product ) ) {
			return false;
		}

		echo $this->before_form_markup;
	}

	/**
	 * @param string $template
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return string|void
	 */
	public function filter_template( $template, $template_name, $template_path, $located, $args ) {
		gs_product_configurator()->log_debug( __METHOD__ . '() Filtering template: ' . $template_name );

		if ( $this->saved_for_later ) {
			// Remove the WooCommerce quantity
			/** @var string $template */
			$template = preg_replace( '/<div class="quantity">([\s\S]+?)<\/div>/', '', $template );

			// Remove WooCommerce Add to Cart button
			/** @var string $template */
			$template = preg_replace(
				'/<button type="submit" name="add-to-cart"(.*?)>(.*?)<\/button>/',
				'',
				$template
			);

			return $template;
		}

		$data_attributes = [];

		foreach ( $this->form_attributes as $key => $value ) {
			if ( strpos( $key, 'data-' ) !== 0 ) {
				continue;
			}

			$data_attributes[] = sprintf( '%s="%s"', $key, esc_attr( $value ) );
		}

		// Add the ID and data attributes to the form tag.
		$template = str_replace( '<form', '<form id="' . $this->form_attributes['id'] . '" ' . implode( ' ', $data_attributes ), $template );

		// Replace the form action attribute with the action from the GF form using a regex.
		/** @var string $template */
		$template = preg_replace( '/action=".*?"/', 'action="' . $this->form_attributes['action'] . '"', $template );

		// Merge the form classes.
		$template = preg_replace( '/(<form.*?)(class=")(.*?>)/', '${1}class="' . rgar( $this->form_attributes, 'class' ) . ' ${3}', $template );

		// Add target attribute if it's present
		if ( isset( $this->form_attributes['target'] ) && is_string( $template ) ) {
			$template = str_replace( '<form', '<form target="' . $this->form_attributes['target'] . '"', $template );
		}

		echo $template;
	}

	/**
	 * Override the Gravity Forms confirmation when the form is embedded in a product page.
	 *
	 * For AJAX, instead of display a confirmation message, we need to redirect in place back to where the form
	 * was submitted.
	 *
	 * For non-AJAX, we need to force the confirmation to be a simple message rather than a redirect or a page.
	 *
	 * @param array<string, mixed> $confirmation The confirmation details.
	 * @param GFForm $form The Form Object that the confirmation is being run for.
	 * @param GFEntry $entry The Entry Object attached to the submission.
	 * @param bool $ajax If the submission was done using AJAX.
	 *
	 * @return array<string, mixed>
	 */
	public function gform_confirmation( $confirmation, $form, $entry, $ajax ) {
		if ( ! rgpost( 'add-to-cart' ) ) {
			return $confirmation;
		}

		if ( ! $ajax ) {
			// For non-AJAX forms, the confirmation needs to be forced to be a simple message rather than a redirect or a page.
			return [];
		}

		$redirect_url = rgar( $entry, 'source_url' );

		if ( ! $redirect_url ) {
			return $confirmation;
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Overriding AJAX confirmation to redirect to: ' . $redirect_url );

		$product_id = rgpost( 'product_id' );
		$product    = wc_get_product( $product_id );

		$existing_cart_item_key = rgpost( 'gspc_existing_cart_item_key' );

		// If we're editing a cart item, go to the cart instead of refreshing the product page.
		if ( $existing_cart_item_key && gs_product_configurator()->wc_cart_item_editing->is_cart_item_editing_enabled( $product ) ) {
			return [ 'redirect' => wc_get_cart_url() ];
		}

		// If WooCommerce is configured to redirect to the cart, redirect to it instead.
		if ( get_option( 'woocommerce_cart_redirect_after_add' ) === 'yes' ) {
			$redirect_url = wc_get_cart_url();

			// Filter get_option to not return 'yes' for the cart redirect as WooCommerce will try to do a server-side redirect which breaks AJAX forms.
			add_filter( 'pre_option_woocommerce_cart_redirect_after_add', function( $value ) {
				return '';
			} );
		}

		return [ 'redirect' => $redirect_url ];
	}

	/**
	 * Adds a class to fields that are mapped to the WooCommerce quantity so we can easily find the input on the
	 * frontend.
	 *
	 * @param string $classes
	 * @param \GF_Field $field
	 * @param GFForm $form
	 *
	 * @return string
	 */
	public function maybe_add_quantity_class( $classes, $field, $form ) {
		global $product;

		if ( empty( $product ) ) {
			return $classes;
		}

		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $classes;
		}

		$product_form = gspc_get_product_form( $product );

		if ( ! $product_form || $product_form['id'] != $form['id'] ) {
			return $classes;
		}

		$feed = gspc_get_product_feed( $product );

		if ( ! $feed ) {
			return $classes;
		}

		$field_map = gs_product_configurator()->get_field_map_fields( $feed, 'productFieldMap' );

		if ( empty( $field_map['quantity'] ) ) {
			return $classes;
		}

		if ( $field_map['quantity'] != $field->id ) {
			return $classes;
		}

		$classes .= ' gspc__mapped-quantity';

		return $classes;
	}

	/**
	 * Refresh product cache on the entry if we're editing entries. Interestingly, GF only does this if there are
	 * calculated fields in the form by default. However, GFAPI::update_entry() does this by default but only if
	 * the meta keys exist.
	 *
	 * @param string $cart_item_key The key of the item in the cart.
	 * @param int $product_id The ID of the product added to the cart.
	 * @param int $quantity The quantity of the item added to the cart
	 * @param int $variation_id The variation ID of the product added to the cart.
	 * @param mixed $variation The Array of variation data.
	 * @param WCCartItem $cart_item_data The Array of other cart item data.
	 *
	 * @return void
	 */
	public function refresh_product_price( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {

		$cart_item = \GS_Product_Configurator\WC_Cart_Item::from_cart_item_key( $cart_item_key );

		if ( ! $cart_item ) {
			return;
		}

		// Fetch the cart entries and product form.
		$entries      = $cart_item->get_entries();
		$product_form = $cart_item->get_form();

		// Skip if no entries or Non GSPC.
		if ( empty( $entries ) || empty( $product_form ) ) {
			return;
		}

		foreach ( $entries as $entry ) {

			// Clear the cache if it exists
			\GFFormsModel::refresh_product_cache( $product_form, $entry );

			/*
			* The following methods are always ran as the meta may not exist which will cause refresh_product_cache()
			* to not run GFCommon::get_product_fields().
			*/

			// Populate the default product fields used for notifications.
			GFCommon::get_product_fields( $product_form, $entry );

			// Populate the product fields used for Entry Details/admins.
			GFCommon::get_product_fields( $product_form, $entry, false, true );
		}
	}
}
