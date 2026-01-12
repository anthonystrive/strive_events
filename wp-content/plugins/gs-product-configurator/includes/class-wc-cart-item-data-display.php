<?php

namespace GS_Product_Configurator;

use GFCommon;
use GS_Product_Configurator\Abstracts\WC_Template_Intercept;

defined( 'ABSPATH' ) || die();

/**
 * Class that controls how the cart item data is displayed.
 */
class WC_Cart_Item_Data_Display extends WC_Template_Intercept {
	/**
	 * @var WCCartItem The current cart item being processed. We have to use a filter to get the value of this property as
	 *   the template we are intercepting only has the other item data and not the cart item itself.
	 */
	public $cart_item_product_template_current_cart_item;

	public function __construct() {
		parent::__construct();

		add_filter( 'woocommerce_cart_item_product', [ $this, 'cart_item_product_cart_item_getter' ], 10, 3 );
	}

	public function get_templates() {
		return [
			'cart/cart-item-data.php',
		];
	}

	public function before_output_buffer( $template_name, $template_path, $located, $args ) {
		$cart_item = WC_Cart_Item::from( $this->cart_item_product_template_current_cart_item );
		$feed      = $cart_item->get_feed();

		if ( ! $feed ) {
			return false;
		}

		// Start the output buffer if we're using a custom item meta display template.
		if ( rgar( $feed['meta'], 'item_meta_display', 'default' ) === 'default' ) {
			return false;
		}
	}

	/**
	 * Used by our output buffer for the cart item data which does not pass the actual cart item.
	 *
	 * @param non-empty-array<string, mixed> $cart_item_data
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 *
	 * @return mixed
	 */
	public function cart_item_product_cart_item_getter( $cart_item_data, $cart_item, $cart_item_key ) {
		$this->cart_item_product_template_current_cart_item = $cart_item;
		return $cart_item_data;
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
		$cart_item = WC_Cart_Item::from( $this->cart_item_product_template_current_cart_item );
		$feed      = $cart_item->get_feed();

		if ( ! $feed ) {
			return $template;
		}

		return $this->render_item_meta_template( $feed, $cart_item );
	}

	/**
	 * Renders the custom item meta template.
	 *
	 * @param GSPCFeed $feed
	 * @param WC_Order_Item|WC_Cart_Item $item
	 *
	 * @return string
	 */
	public function render_item_meta_template( $feed, $item ) {
		$item_meta_display_template = rgar( $feed['meta'], 'item_meta_display_template' );
		$item_meta_display_template = GFCommon::replace_variables( $item_meta_display_template, $item->get_form(), $item->get_entry() );

		$template = '<div class="gs-product-configurator-item-meta-template">' . do_shortcode( $item_meta_display_template ) . '</div>';

		/**
		 * Filter the template used to display the cart item meta. Only runs if the feed has a custom template.
		 *
		 * @param string $template
		 * @param WC_Order_Item|WC_Cart_Item $cart_item
		 * @param GSPCFeed $feed
		 *
		 * @since 1.0-beta-1
		 */
		return apply_filters( 'gspc_item_meta_template', $template, $item, $feed );
	}
}
