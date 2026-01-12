<?php
namespace GS_Product_Configurator;

use GFCommon;
use GFAPI;
use GFFormDisplay;
use GS_Product_Configurator;

defined( 'ABSPATH' ) || die();

/**
 * Class to handle various display-related changes to WooCommerce Products. This class does not concern the actual
 * form displayed for the product.
 *
 * @see WC_Product_Form_Display
 */
class WC_Product_Display {
	/**
	 * @var string
	 */
	public $default_display_price = '{price}';

	public function __construct() {
		add_filter( 'woocommerce_get_price_html', [ $this, 'get_price_html' ], 25, 2 );

		// This sets the product is not purchasable, hence removing the Quantity dropdown and 'Add to Cart' button.
		add_filter( 'woocommerce_is_purchasable', [ $this, 'disable_product_if_form_is_disabled' ], 10, 2 );

		// Add filter for product offer data as most products with a form will have the price dictated by the form.
		add_filter( 'woocommerce_structured_data_product_offer', [ $this, 'update_product_offer_structured_data' ], 9, 2 );
	}

	/**
	 * @param string $price_html
	 * @param \WC_Product $product
	 *
	 * @return string
	 */
	public function get_price_html( $price_html, $product ) {
		$original_price_html = $price_html;

		// Do not perform this in the admin.
		if ( is_admin() ) {
			return $price_html;
		}

		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $price_html;
		}

		$form = gspc_get_product_form( $product );

		if ( ! $form ) {
			return $price_html;
		}

		$form_id = absint( $form['id'] );

		if ( ! gs_product_configurator()->has_feed( $form_id ) ) {
			return $price_html;
		}

		/** @var GSPCFeed|bool */
		$feed = gs_product_configurator()->get_single_submission_feed_by_form( $form, [] );

		if ( ! $feed || empty( $feed['meta'] ) ) {
			return $price_html;
		}

		/** @var string */
		$display_price = rgar( $feed['meta'], 'display_price', $this->default_display_price );

		/**
		 * Filter the display price for the product.
		 *
		 * @param string $display_price The display price for the product.
		 * @param \WC_Product $product The product.
		 * @param GSPCFeed $feed The feed.
		 *
		 * @since 1.0-beta-1
		 */
		/** @var string $display_price */
		$display_price = apply_filters( 'gspc_display_price', $display_price, $product, $feed );

		if ( ! is_string( $display_price ) ) {
			return $price_html;
		}

		// Replace {price}, {regular_price}, and {sale_price} accordingly in the "display_price" set in the feed.
		$price_html = str_replace(
			'{price}',
			/*
			 * In HS#59849, we switched to using the original price HTML for {price} instead of the base price to better
			 * support price ranges from variations and other product types.
			 */
			$original_price_html,
			$display_price
		);

		$price_html = str_replace(
			'{regular_price}',
			wc_price( wc_get_price_to_display( $product, [ 'price' => $product->get_regular_price() ] ) ) . $product->get_price_suffix(),
			$price_html
		);

		$price_html = str_replace(
			'{sale_price}',
			wc_price( wc_get_price_to_display( $product, [ 'price' => $product->get_sale_price() ] ) ) . $product->get_price_suffix(),
			$price_html
		);

		/**
		 * Replace {custom_price[AMOUNT | META_KEY]} with the formatted price of the amount provided.
		 * - AMOUNT is a "raw" number string that will be replaced directly.
		 * - META_KEY is a meta key that will be used to look up meta value on the product.
		 */
		/** @var string $price_html */
		$price_html = preg_replace_callback(
			'/\{custom_price\[(.+?)\]}/',
			function( $matches ) use ( $product ) {
				$price = $matches[1];

				if ( ! is_numeric( $price ) ) {
					$price = get_post_meta( $product->get_id(), $matches[1], true );
				}

				if ( ! is_scalar( $price ) ) {
					return '';
				}

				return wc_price( (float) $price ) . $product->get_price_suffix();
			},
			$price_html
		);

		// If only a number is provided, format it using wc_price()
		if ( is_numeric( $price_html ) ) {
			return wc_price( (float) $price_html );
		}

		return $price_html;
	}

	/**
	 * Override structured product offer data for products that have forms attached to them as the price
	 * will most likely be dictated by the form.
	 *
	 * @param mixed[] $markup
	 * @param \WC_Product $product
	 *
	 * @return mixed[]
	 */
	public function update_product_offer_structured_data( $markup, $product ) {
		// Ensure that the product has a form/feed attached to it before overriding anything.
		$feed = gspc_get_product_feed( $product );

		if ( ! $feed ) {
			return $markup;
		}

		// Only override if enabled.
		$enabled = rgars( $feed, 'meta/structured_data_override_enable' );

		if ( ! $enabled ) {
			return $markup;
		}

		$price_type = rgars( $feed, 'meta/structured_data_price_type', 'flat' );

		/** @var string|null $price Used if price type is flat */
		$price = rgars( $feed, 'meta/structured_data_price' );

		/** @var string|null $min_price Used if price type is range */
		$min_price = rgars( $feed, 'meta/structured_data_min_price' );

		/** @var string|null $max_price Used if price type is range */
		$max_price = rgars( $feed, 'meta/structured_data_max_price' );

		switch ( $price_type ) {
			case 'flat':
				// Do not override if we do not have a price.
				if ( ! $price ) {
					return $markup;
				}

				$price = (float) $price;

				if ( $this->_is_variable_product( $product ) ) {
					$base_min = (float) $product->get_variation_price( 'min', false );
					$base_max = (float) $product->get_variation_price( 'max', false );

					$markup['lowPrice']  = wc_format_decimal( $base_min + $price, wc_get_price_decimals() );
					$markup['highPrice'] = wc_format_decimal( $base_max + $price, wc_get_price_decimals() );
				} else {
					$base_price = (float) $product->get_price();

					$markup['price']                       = wc_format_decimal( $base_price + $price, wc_get_price_decimals() );
					$markup['priceSpecification']['price'] = wc_format_decimal( $base_price + $price, wc_get_price_decimals() );
				}

				break;
			case 'range':
				// Do not override if we do not have both prices.
				if ( ! $min_price || ! $max_price ) {
					return $markup;
				}

				$min_price = (float) $min_price;
				$max_price = (float) $max_price;

				// Get the base minimum and maximum prices from variations.
				if ( $this->_is_variable_product( $product ) ) {
					$base_min = (float) $product->get_variation_price( 'min', false );
					$base_max = (float) $product->get_variation_price( 'max', false );
				} else {
					$base_min = (float) $product->get_price();
					$base_max = (float) $product->get_price();
				}

				$markup['@type'] = 'AggregateOffer';

				if ( isset( $markup['price'] ) ) {
					unset( $markup['price'] );
				}

				if ( isset( $markup['priceSpecification'] ) ) {
					unset( $markup['priceSpecification'] );
				}

				$markup['lowPrice']  = wc_format_decimal( $base_min + $min_price, wc_get_price_decimals() );
				$markup['highPrice'] = wc_format_decimal( $base_max + $max_price, wc_get_price_decimals() );

				break;
		}

		return $markup;
	}

	/**
	 * Checks if a product is variable. This method exists for PHPStan type assertion.
	 *
	 * @phpstan-assert-if-true \WC_Product_Variable $product
	 *
	 * @param \WC_Product $product
	 *
	 * @return bool
	 */
	protected function _is_variable_product( $product ) {
		return $product->is_type( 'variable' );
	}

	/**
	 * Disables being able to purchase a WooCommerce product if the form is out of schedule or not active.
	 *
	 * @param bool $is_purchasable
	 * @param \WC_Product $product
	 *
	 * @return bool
	 */
	public function disable_product_if_form_is_disabled( $is_purchasable, $product ) {
		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $is_purchasable;
		}

		return $this->is_product_form_disabled( $product ) ? false : $is_purchasable;
	}

	/**
	 * Helper to check if a product should be disabled based on its form.
	 *
	 * @param \WC_Product $product
	 *
	 * @return bool|null
	 */
	public function is_product_form_disabled( $product ) {
		$form = gspc_get_product_form( $product );

		if ( ! $form ) {
			return null;
		}

		require_once( GFCommon::get_base_path() . '/form_display.php' );

		// If the form is out of schedule or has reached the entry limit
		if ( GFFormDisplay::validate_form_schedule( $form ) || ( is_array( $form ) && GFFormDisplay::validate_entry_limit( $form ) ) ) {
			return true;
		}

		// If the form is not active
		if ( ! rgar( $form, 'is_active' ) ) {
			return true;
		}

		return false;
	}
}
