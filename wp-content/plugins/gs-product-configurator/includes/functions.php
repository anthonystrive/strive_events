<?php
/**
 * GS Product Configurator Functions
 *
 * General functions including helpers, aliases for namespaced methods, and more.
 *
 * All of these functions are in the global namespace.
 */

defined( 'ABSPATH' ) || die();

/**
 * Gets the form ID a product is attached to.
 *
 * @param \WC_Product $product
 *
 * @return int|null
 */
function gspc_get_product_form_id( $product ) {
	return gs_product_configurator()->product_form_lookup->get_form_id( $product );
}

/**
 * Gets the form a product is attached to.
 *
 * @param \WC_Product $product
 *
 * @return GFForm|null
 */
function gspc_get_product_form( $product ) {
	return gs_product_configurator()->product_form_lookup->get_form( $product );
}

/**
 * Gets the form feed a product is attached to.
 *
 * @param \WC_Product $product
 *
 * @return GSPCFeed|null
 */
function gspc_get_product_feed( $product ) {
	return gs_product_configurator()->product_form_lookup->get_feed( $product );
}

/**
 * Determines if product form lookups should be skipped.
 *
 * @param \WC_Product|null $product
 *
 * @return bool
 */
function gspc_should_skip_product_form_lookups( $product = null ) {
	/**
	 * Filters whether to skip product form lookups and related processing.
	 *
	 * @param bool             $should_skip Defaults to false.
	 * @param \WC_Product|null $product     The product being processed.
	 *
	 * @since 1.0-beta-2.45
	 */
	return (bool) apply_filters( 'gspc_skip_product_form_lookups', false, $product );
}
