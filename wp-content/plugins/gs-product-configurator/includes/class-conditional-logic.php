<?php

namespace GS_Product_Configurator;

use GS_Product_Configurator;

/**
 * Class for bringing in WooCommerce data into the form to be used in conditional logic.
 *
 * Supports:
 *  - Global Product Variations
 *  - Custom Product Variations
 */
class Conditional_Logic {
	/**
	 * @var GFEntry|null The current entry being processed.
	 */
	public $current_entry;

	/**
	 * @var GFForm The current form being processed.
	 */
	public $current_form;

	public function __construct() {
		add_filter( 'gform_rule_source_value', [ $this, 'store_form_and_entry' ], 10, 5 );
		add_filter( 'gform_is_value_match', [ $this, 'is_value_match' ], 10, 6 );
	}

	/**
	 * Stores the current form and entry for later use in Conditional_Logic::is_value_match().
	 *
	 * @param int|string $source_value The value of the rule's configured field ID, entry meta, or custom property.
	 * @param mixed      $rule         The conditional logic rule that is being evaluated.
	 * @param GFForm     $form         The current form meta.
	 * @param mixed      $logic        All details required to evaluate an objects conditional logic.
	 * @param GFEntry|null    $entry        The current entry object (if available).
	 *
	 * @return int|string
	 */
	public function store_form_and_entry( $source_value, $rule, $form, $logic, $entry ) {
		if ( $this->current_form === $form && $this->current_entry === $entry ) {
			return $source_value;
		}

		$this->current_form  = $form;
		$this->current_entry = $entry;

		if ( ! empty( $entry ) && isset( $entry['id'] ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Storing form ID ' . $form['id'] . ' and entry ID ' . $entry['id'] . '.' );
		} else {
			gs_product_configurator()->log_debug( __METHOD__ . '() Storing form ID ' . $form['id'] . '.' );
		}

		return $source_value;
	}

	/**
	 * @param bool          $is_match      Whether the field value matches the conditional logic rule.
	 * @param mixed         $field_value   The field value to be checked.
	 * @param mixed         $target_value  The conditional logic rule value.
	 * @param string        $operation     The conditional logic rule operator.
	 * @param null|\GF_Field $source_field The field the rule is based on.
	 * @param null|array{
	 *     fieldId: string,
	 *     operator: string,
	 *     value: string,
	 * }    $rule          The conditional logic rule properties.
	 *
	 * @return bool
	 */
	public function is_value_match( $is_match, $field_value, $target_value, $operation, $source_field, $rule ) {
		if ( ! $rule || strpos( $rule['fieldId'], 'gspc_' ) !== 0 ) {
			return $is_match;
		}

		if ( strpos( $rule['fieldId'], 'gspc_product_variation_' ) === 0 ) {
			$attribute = str_replace( 'gspc_product_variation_', '', $rule['fieldId'] );

			// Get the submitted variation for $field_value from submitted Add to Cart form.
			$field_value = rgpost( 'attribute_' . $attribute );

			// If we're after the initial submission, we need to get it from meta.
			if ( ! empty( $this->current_entry ) && ! $field_value ) {
				$variations = gform_get_meta( $this->current_entry['id'], GS_Product_Configurator::ENTRY_WC_VARIATIONS );

				$field_value = rgar( $variations, 'attribute_' . $attribute );
			}
		} elseif ( $rule['fieldId'] === 'gspc_quantity' ) {
			// Get the submitted quantity for $field_value from submitted Add to Cart form.
			$field_value = rgpost( 'quantity' );

			// If we're after the initial submission, we need to get it from meta.
			if ( ! empty( $this->current_entry ) && ! $field_value ) {
				$field_value = gform_get_meta( $this->current_entry['id'], GS_Product_Configurator::ENTRY_WC_QUANTITY );
			}
		}

		$field_id = str_replace( 'gspc_', '', $rule['fieldId'] );

		gs_product_configurator()->log_debug( __METHOD__ . '() Checking if ' . $field_id . ' with value ' . $field_value . ' ' . $operation . ' ' . $target_value . '.' );

		return \GFFormsModel::matches_operation( $field_value, $target_value, $operation );
	}

	/**
	 * Gets the available WooCommerce Product Attributes to be used in conditional logic. Merges custom product
	 * attributes with global product attributes.
	 *
	 * @param int $form_id
	 *
	 * @return array<string, string>
	 */
	public function get_woocommerce_product_attributes( $form_id ) {
		$global_attributes  = $this->get_global_woocommerce_product_attributes();
		$product_attributes = [];

		$products = gs_product_configurator()->product_form_lookup->get_form_products( $form_id );

		foreach ( $products as $product ) {
			$product_attributes = array_merge( $product_attributes, $this->get_woocommerce_custom_product_attributes( $product ) );
		}

		return array_merge( $global_attributes, $product_attributes );
	}

	/**
	 * Get the available WooCommerce Global Product Attributes to be used in conditional logic.
	 *
	 * @param \WC_Product $product
	 *
	 * @return array<string, string>
	 */
	public function get_woocommerce_custom_product_attributes( $product ) {
		$attributes = [];

		$custom_attributes = $product->get_attributes();

		foreach ( $custom_attributes as $attribute ) {
			if ( is_string( $attribute ) ) {
				$attributes[ esc_attr( sanitize_title( $attribute ) ) ] = $attribute;
			} elseif ( is_a( $attribute, '\WC_Product_Attribute' ) ) {
				$attributes[ esc_attr( sanitize_title( $attribute->get_name() ) ) ] = $attribute->get_name();
			}
		}

		return $attributes;
	}

	/**
	 * Get the available WooCommerce Global Product Attributes to be used in conditional logic.
	 *
	 * @return array<string, string>
	 */
	public function get_global_woocommerce_product_attributes() {
		$attributes = [];

		$taxonomies = wc_get_attribute_taxonomies();

		foreach ( $taxonomies as $taxonomy ) {
			/** @var string */
			$label = $taxonomy->attribute_label;

			$attributes[ 'pa_' . $taxonomy->attribute_name ] = $label;
		}

		return $attributes;
	}
}
