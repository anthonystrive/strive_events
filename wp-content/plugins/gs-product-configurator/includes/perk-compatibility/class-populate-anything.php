<?php

namespace GS_Product_Configurator\Perk_Compatibility;

use GFAPI;
use GFCommon;

defined( 'ABSPATH' ) || die();

class Populate_Anything {

	public function __construct() {
		// Ensure that GPPA 2.0 or newer is active.
		if ( ! defined( 'GPPA_VERSION' ) || version_compare( GPPA_VERSION, '2.0', '<' ) ) {
			return;
		}

		add_filter( 'gppa_input_choice', [ $this, 'add_product_image_to_choice' ], 10, 4 );
		add_action( 'gform_editor_js', [ $this, 'add_image_choice_template' ], 1 );

		// Add data attribute to choices to output gspc_product_image.
		add_filter( 'gform_field_choice_markup_pre_render', [ $this, 'add_data_attribute_to_choices' ], 10, 4 );

		// Map the gspc_product_image data attribute to field values mapped to the product.
		add_filter( 'gspc_field_map_value', [ $this, 'map_product_image_to_field_value' ], 11, 5 );

		// Replace Live Merge Tags in all things product add-ons including labels, etc.
		add_filter( 'gspc_addons', [ $this, 'replace_lmts_in_addons' ], 10, 4 );
	}

	/**
	 * @param array<string, mixed> $choice
	 * @param \GF_Field $field
	 * @param mixed $object
	 * @param mixed[] $objects
	 *
	 * @return array<string, mixed>
	 */
	public function add_product_image_to_choice( $choice, $field, $object, $objects ) {
		/** @var array<string, string> $templates */
		$templates = rgar( $field, 'gppa-choices-templates', [] );

		if ( rgar( $templates, 'gspc_product_image' ) ) {
			// @phpstan-ignore-next-line
			$choice['gspc_product_image'] = gp_populate_anything()->process_template( $field, 'gspc_product_image', $object, 'choices', $objects );
		}

		return $choice;
	}

	/**
	 * @return void
	 */
	public function add_image_choice_template() {
		$form_id = rgget( 'id' );

		if ( ! gs_product_configurator()->has_feed( $form_id ) ) {
			return;
		}

		?>
		<script type="text/javascript">
			window.gform.addFilter( 'gppa_template_rows', function ( templateRows, field, populate ) {
				if ( populate !== 'choices' ) {
					return templateRows;
				}

				var inputType = field.inputType ? field.inputType : field.type;

				// Only add the template if the field is a radio or select input type.
				if ( inputType !== 'radio' && inputType !== 'select' ) {
					return templateRows;
				}

				templateRows.push( {
					id: 'gspc_product_image',
					label: '<?php echo esc_js( __( 'Product Image', 'gs-product-configurator' ) ); ?>',
					required: false,
				} );

				return templateRows;
			} );
		</script>
		<?php
	}

	/**
	 * Add data attribute to choices to output gspc_product_image.
	 *
	 * @param string $choice_markup
	 * @param array<string, mixed> $choice
	 * @param \GF_Field $field
	 * @param string $value
	 *
	 * @return string
	 */
	public function add_data_attribute_to_choices( $choice_markup, $choice, $field, $value ) {
		if ( ! $this->is_woocommerce_page() ) {
			return $choice_markup;
		}

		/** @var array<string, string> $templates */
		$templates = rgar( $field, 'gppa-choices-templates', [] );

		if ( rgar( $templates, 'gspc_product_image' ) && ! empty( $choice['gspc_product_image'] ) && is_string( $choice['gspc_product_image'] ) ) {
			$choice_markup = str_replace( '<input', '<input data-gspc-product-image="' . esc_attr( $choice['gspc_product_image'] ) . '"', $choice_markup );
			$choice_markup = str_replace( '<option', '<option data-gspc-product-image="' . esc_attr( $choice['gspc_product_image'] ) . '"', $choice_markup );
		}

		return $choice_markup;
	}

	/**
	 * Helper method to check if we're on a WooCommerce frontend page.
	 *
	 * @return bool
	 */
	public function is_woocommerce_page() {
		$is_product_page = function_exists( 'is_product' ) && is_product();

		if ( $is_product_page ) {
			return true;
		}

		if ( ! wp_doing_ajax() || rgget( 'action' ) !== 'gppa_get_batch_field_html' ) {
			return false;
		}

		// Check AJAX referer.

		/** @var string $referer */
		$referer = rgar( $_SERVER, 'HTTP_REFERER' );

		if ( empty( $referer ) ) {
			return false;
		}

		$referer_post_id = url_to_postid( $referer );

		if ( $referer_post_id ) {
			$referer_post = get_post( $referer_post_id );

			if ( ! empty( $referer_post ) && $referer_post->post_type === 'product' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Change the mapped product image field value to the product image URL if configured to do so.
	 *
	 * @param string $value
	 * @param string $name
	 * @param string $input_id
	 * @param GFEntry $entry
	 * @param GFFeed $feed
	 *
	 * @return string
	 */
	public function map_product_image_to_field_value( $value, $name, $input_id, $entry, $feed ) {
		if ( $name !== 'product_image' ) {
			return $value;
		}

		if ( ! function_exists( 'gp_populate_anything' ) ) {
			return $value;
		}

		$field = \GFAPI::get_field( $feed['form_id'], $input_id );

		if ( ! $field ) {
			return $value;
		}

		if ( ! in_array( $field->get_input_type(), [ 'select', 'radio' ], true ) ) {
			return $value;
		}

		// Ensure that choices are dynamically populated
		if ( ! gp_populate_anything()->is_field_dynamically_populated( $field, 'choices' ) ) {
			return $value;
		}

		// Ensure a choice template row for 'gspc_product_image' exists.
		// @phpstan-ignore-next-line
		if ( ! rgars( $field, 'gppa-choices-templates/gspc_product_image' ) ) {
			return $value;
		}

		// Populate the field choices.
		$field = gp_populate_anything()->populate_field_choices( $field, $entry, $_unused ); // @phpstan-ignore-line

		// Find the selected choice and get gspc_product_image off of it.
		foreach ( $field->choices as $choice ) {
			$choice_value = $choice['value'];

			if ( GFCommon::is_product_field( $field->type ) && rgar( $field, 'enablePrice' ) ) {
				$price         = rgempty( 'price', $choice ) ? 0 : GFCommon::to_number( rgar( $choice, 'price' ) );
				$choice_value .= '|' . $price;
			}

			if ( $choice_value == $entry[ $input_id ] ) {
				return $choice['gspc_product_image'];
			}
		}

		return $value;
	}

	/**
	 * Replace Live Merge Tags in all things product add-ons including labels, etc.
	 *
	 * @param GSPCAddons $addons
	 * @param WCCartItem|\WC_Order_Item $object
	 * @param GFForm $form
	 * @param GFEntry $entry
	 *
	 * @return GSPCAddons
	 */
	public function replace_lmts_in_addons( $addons, $object, $form, $entry ) {
		/**
		 * This addresses an issue with WooCommerce PDF Invoices. HS#61104
		 * It's likely their handler is running before GF Add-ons can init on the `init` action.
		 */
		if ( ! function_exists( 'gp_populate_anything' ) || ! gp_populate_anything()->live_merge_tags ) {
			return $addons;
		}

		gp_populate_anything()->live_merge_tags->populate_lmt_whitelist( $form );

		foreach ( $addons as &$addon ) {
			foreach ( $addon as &$addon_property ) {
				if ( is_string( $addon_property ) ) {
					$addon_property = gp_populate_anything()->live_merge_tags->replace_live_merge_tags( $addon_property, $form, $entry );
				}
			}
		}

		return $addons;
	}
}
