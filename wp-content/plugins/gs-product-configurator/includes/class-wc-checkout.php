<?php
namespace GS_Product_Configurator;

use GS_Product_Configurator;
use \WC_Order_Item_Product;

defined( 'ABSPATH' ) || die();

/**
 * Class to handle displaying form data during/after checkout.
 */
class WC_Checkout {
	public function __construct() {
		add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'order_line_item' ], 10, 3 );
		add_action( 'woocommerce_checkout_create_order', [ $this, 'set_item_entries_created_by'] );
	}

	/**
	 * Include add-ons line item meta.
	 *
	 * @param WC_Order_Item_Product $item Order item data.
	 * @param string $cart_item_key Cart item key.
	 * @param WCCartItem $values Order item values.
	 *
	 * @return void
	 */
	public function order_line_item( $item, $cart_item_key, $values ) {
		if ( isset( $values[ GS_Product_Configurator::ITEM_GF_ENTRY_IDS ] ) && ! $item->get_meta( GS_Product_Configurator::ITEM_GF_ENTRY_IDS ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Adding entry ID ' . implode( ', ', $values[ GS_Product_Configurator::ITEM_GF_ENTRY_IDS ] ) . ' to order item.' );

			$item->add_meta_data( GS_Product_Configurator::ITEM_GF_ENTRY_IDS, $values[ GS_Product_Configurator::ITEM_GF_ENTRY_IDS ] );
		}

		if ( isset( $values[ GS_Product_Configurator::ITEM_GF_FORM_ID ] ) && ! $item->get_meta( GS_Product_Configurator::ITEM_GF_FORM_ID ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Adding form ID ' . $values[ GS_Product_Configurator::ITEM_GF_FORM_ID ] . ' to order item.' );

			$item->add_meta_data( GS_Product_Configurator::ITEM_GF_FORM_ID, (string) $values[ GS_Product_Configurator::ITEM_GF_FORM_ID ] );
		}
	}

	/**
	 * Set the created_by on entries belonging to items in the order.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return void
	 */
	public function set_item_entries_created_by( $order ) {
		$items = $order->get_items();

		$customer_id = $order->get_customer_id();

		if ( ! $customer_id ) {
			return;
		}

		foreach ( $items as $item ) {
			$gspc_order_item = new GS_Product_Configurator\WC_Order_Item( $item );
			$entries         = $gspc_order_item->get_entries();

			foreach ( $entries as $entry ) {
				\GFAPI::update_entry_property( (int) $entry['id'], 'created_by', $customer_id );
			}
		}
	}
}
