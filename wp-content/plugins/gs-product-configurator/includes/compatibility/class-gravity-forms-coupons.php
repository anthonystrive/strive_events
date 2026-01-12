<?php

namespace GS_Product_Configurator\Compatibility;

use GFCommon;
use GFFormsModel;

defined( 'ABSPATH' ) || die();

/**
 * Gravity Forms Coupons Add-On Compatibility
 *
 * Handles integration between GS Product Configurator and Gravity Forms Coupons Add-On.
 * This ensures that coupon discounts applied on the form are properly carried through
 * to the WooCommerce cart, checkout, and order details.
 */
class Gravity_Forms_Coupons {

	/**
	 * Determines if the current product info item represents a coupon and returns the formatted addon data.
	 *
	 * @param string   $product_field_id        Product info key (e.g. "5|SAVE10").
	 * @param array    $product                 Product info details.
	 * @param array    $form                    Current form object.
	 * @param array    $entry                   Current entry.
	 * @param callable $should_display_callback Callback that mirrors Has_Addons::should_display_addon().
	 * @param string   $format                  Requested display format.
	 *
	 * @return array|false|null Null when not a coupon, false when the coupon should be skipped, addon array otherwise.
	 */
	public function maybe_get_coupon_addon( $product_field_id, $product, $form, $entry, $should_display_callback, $format = 'entry-detail' ) {
		if ( empty( $product['isCoupon'] ) ) {
			return null;
		}

		$field_id_parts  = explode( '|', $product_field_id );
		$coupon_field_id = isset( $field_id_parts[0] ) ? (int) $field_id_parts[0] : 0;
		if ( $coupon_field_id <= 0 ) {
			return false;
		}

		$coupon_field = GFFormsModel::get_field( $form, $coupon_field_id );

		if ( $coupon_field && is_callable( $should_display_callback ) ) {
			$should_display = (bool) call_user_func( $should_display_callback, $coupon_field );

			if ( ! $should_display ) {
				return false;
			}
		}

		return $this->format_coupon_addon( $product_field_id, $product, $form, $entry, $format );
	}

	/**
	 * Builds the default addon array for Gravity Forms Coupon line items.
	 *
	 * @param string $product_field_id The product field ID (e.g., "5|SAVE10").
	 * @param array  $product          The product data from GF product info.
	 * @param array  $form             The form object.
	 * @param array  $entry            The entry data.
	 * @param string $format           The requested display format.
	 *
	 * @return array The formatted addon array.
	 */
	public function format_coupon_addon( $product_field_id, $product, $form, $entry, $format = 'entry-detail' ) {
		$field_id_parts  = explode( '|', $product_field_id );
		$coupon_field_id = isset( $field_id_parts[0] ) ? (int) $field_id_parts[0] : 0;

		if ( $coupon_field_id <= 0 ) {
			return false;
		}

		$coupon_code  = isset( $product['couponCode'] ) ? $product['couponCode'] : ( isset( $field_id_parts[1] ) ? $field_id_parts[1] : '' );
		$coupon_price = isset( $product['price'] ) ? GFCommon::to_number( $product['price'] ) : 0;

		$coupon_field = GFFormsModel::get_field( $form, $coupon_field_id );
		$field_label  = $coupon_field ? $coupon_field->get_field_label( true, '' ) : ( isset( $product['name'] ) ? $product['name'] : __( 'Coupon', 'gs-product-configurator' ) );

		$display_price = $format === 'export' ? abs( $coupon_price ) : wc_price( abs( $coupon_price ) );
		$display_label = $coupon_code ? $coupon_code : $field_label;
		$display_value = sprintf( '%s (-%s)', $display_label, $display_price );

		return [
			'field_id'   => $product_field_id,
			'name'       => $field_label,
			'value'      => $display_value,
			'price'      => $coupon_price,
			'price_type' => 'flat_fee',
			'quantity'   => isset( $product['quantity'] ) ? (int) $product['quantity'] : 1,
		];
	}
}
