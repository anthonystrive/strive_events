<?php

namespace GS_Product_Configurator;

use GFAPI;
use GS_Product_Configurator\Abstracts\WC_Template_Intercept;

defined( 'ABSPATH' ) || die();

/**
 * Class that controls how the quantity input is displayed. Mostly used for hiding it.
 */
class WC_Quantity_Input_Display extends WC_Template_Intercept {
	public function get_templates() {
		return [
			'global/quantity-input.php',
		];
	}

	public function before_output_buffer( $template_name, $template_path, $located, $args ) {
		// no-op
	}

	/**
	 * @param string $template_name
	 * @param string $template_path
	 * @param string $located
	 * @param array<string, mixed> $args
	 *
	 * @return string
	 */
	public function filter_template( $template, $template_name, $template_path, $located, $args ) {
		global $product;

		if ( empty( $product ) ) {
			return $template;
		}

		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $template;
		}

		$form = gspc_get_product_form( $product );
		$feed = gspc_get_product_feed( $product );

		if ( ! $form || ! $feed ) {
			return $template;
		}

		$field_map = gs_product_configurator()->get_field_map_fields( $feed, 'productFieldMap' );

		if ( empty( $field_map['quantity'] ) ) {
			return $template;
		}

		// Ensure the field exists.
		if ( ! GFAPI::get_field( $form['id'], $field_map['quantity'] ) ) {
			return $template;
		}

		// If the form has a field mapped to the quantity, remove the quantity field markup.
		return '';
	}
}
