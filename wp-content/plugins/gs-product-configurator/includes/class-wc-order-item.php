<?php
namespace GS_Product_Configurator;

use GFCommon;
use GS_Product_Configurator;
use GS_Product_Configurator\Abstracts\WC_Object_Wrapper;
use GS_Product_Configurator\Traits\Has_Feed;
use GS_Product_Configurator\Traits\Has_Addons;
use \WC_Order_Item as WC_Order_Item_Base;

defined( 'ABSPATH' ) || die();

/**
 * Wrapper class of WooCommerce order items.
 *
 * Additionally, there are static methods present for a variety of WooCommerce hooks as this class will be instantiated
 * multiple times.
 *
 * @extends WC_Object_Wrapper<WC_Order_Item_Base>
 */
class WC_Order_Item extends WC_Object_Wrapper {
	use Has_Feed;
	use Has_Addons;

	/**
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'woocommerce_hidden_order_itemmeta', [ __CLASS__, 'hide_order_item_meta' ] );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', [ __CLASS__, 'override_formatted_meta_data' ], 10, 2 );
		add_action( 'admin_init', [ __CLASS__, 'prevent_saving_formatted_metadata' ] );

		add_filter( 'woocommerce_order_item_thumbnail', [ __CLASS__, 'order_item_thumbnail' ], 10, 2 );
		add_filter( 'woocommerce_admin_order_item_thumbnail', [ __CLASS__, 'admin_order_item_thumbnail' ], 10, 3 );

		add_filter( 'woocommerce_display_item_meta', [ __CLASS__, 'display_item_meta' ], 10, 3 );

		add_action( 'woocommerce_checkout_order_created', [ __CLASS__, 'add_entry_order_item_ids' ] );

		add_action( 'woocommerce_saved_order_items', [ __CLASS__, 'update_entry_quantity' ], 10, 2 );
	}

	/**
	 * Override $_POST to prevent hidden fields containing the formatted metadata from being saved. Without this,
	 * the meta can display twice and also caused the formatted metadata to be saved as raw metadata instead of always
	 * pulling from the entry.
	 *
	 * @return void
	 */
	static function prevent_saving_formatted_metadata() {
		// Ensure we have the appropriate nonce.
		if ( empty( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['woocommerce_meta_nonce'] ), 'woocommerce_save_data' ) ) {
			return;
		}

		if ( empty( $_POST['meta_key'] ) || empty( $_POST['meta_value'] ) ) {
			return;
		}

		/*
		 * Loop through the meta keys. If the order item is associated with a GSPC feed, then strip out meta keys
		 * that are not associated with the feed.
		 */
		foreach ( $_POST['meta_key'] as $order_item_id => $meta_key ) {
			// Use a try/catch here as WC_Order_Item/WC_Order_Item can throw some gnarly errors sometimes.
			try {
				$order_item      = new \WC_Order_Item_Product( $order_item_id );
				$gspc_order_item = self::from( $order_item );

				if ( ! $gspc_order_item->get_feed() ) {
					continue;
				}

				// Remove this entire index and remove it from $_POST['meta_value'], too.
				unset( $_POST['meta_key'][ $order_item_id ] );
				unset( $_POST['meta_value'][ $order_item_id ] );
			} catch ( \Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Gets the runtime cache key for the order item.
	 *
	 * @param WC_Order_Item_Base $object
	 *
	 * @return int Cache key or null to prevent caching.
	 */
	static function get_cache_key( $object ) {
		return $object->get_id();
	}

	/**
	 * Get order item's entry ID.
	 *
	 * If there are multiple entries for the order item due to multiple quantity, then the first entry is returned.
	 *
	 * @return int|null
	 */
	public function get_entry_id() {
		/** @var int[]|null */
		$entry_ids = $this->get_entry_ids();

		if ( empty( $entry_ids ) ) {
			return null;
		}

		return $entry_ids[0];
	}

	/**
	 * Get entry IDs.
	 *
	 * @return int[]
	 */
	public function get_entry_ids() {
		/** @var int[] */
		$entry_ids = $this->_object->get_meta( GS_Product_Configurator::ITEM_GF_ENTRY_IDS );

		if ( empty( $entry_ids ) || ! is_array( $entry_ids ) ) {
			$entry_ids = [];
		}

		return apply_filters( 'gspc_order_item_entry_ids', $entry_ids, $this->get() );
	}

	/**
	 * Get form ID.
	 *
	 * @return int|null
	 */
	public function get_form_id() {
		$form_id = $this->_object->get_meta( GS_Product_Configurator::ITEM_GF_FORM_ID );

		return apply_filters( 'gspc_order_item_form_id', is_numeric( $form_id ) ? (int) $form_id : null, $this->get() );
	}

	/**
	 * Hide entry ID and form ID in order meta.
	 *
	 * @param string[] $meta
	 *
	 * @return string[]
	 */
	public static function hide_order_item_meta( $meta = [] ) {
		$meta[] = GS_Product_Configurator::ITEM_GF_ENTRY_IDS;
		$meta[] = GS_Product_Configurator::ITEM_GF_FORM_ID;

		return $meta;
	}

	/**
	 * Adds the fields to the order item meta data.
	 *
	 * Additionally, hide our order item meta from the order details page as woocommerce_hidden_order_itemmeta
	 * does not seem to run on the order details page.
	 *
	 * @param object{
	 *   key: string,
	 *   value: mixed,
	 *   display_key: string,
	 *   display_value: string,
	 * }[] $formatted_meta
	 * @param WC_Order_Item_Base $item
	 *
	 * @return object{
	 *   key: string,
	 *   value: mixed,
	 *   display_key: string,
	 *   display_value: string,
	 * }[]
	 */
	public static function override_formatted_meta_data( $formatted_meta, $item ) {
		$order_item = self::from( $item );
		// Hide the meta keys we don't want to show
		$meta_keys_to_hide = self::hide_order_item_meta();

		foreach ( $formatted_meta as $key => $meta ) {
			if ( in_array( $meta->key, $meta_keys_to_hide, true ) ) {
				unset( $formatted_meta[ $key ] );
			}
		}

		// Add our metadata as add-ons
		$addons = WC_Order_Item::from( $item )->get_addons( false );

		if ( ! empty( $addons ) ) {
			foreach ( $addons as $addon ) {
				/**
				 * Filter individual addon order item meta data for an order item.
				 *
				 * @param array<string, string> $meta_data The meta data to add to the order item.
				 * @param WC_Order_Item $order_item Order item.
				 * @param array $addon The addon order item meta data.
				 *
				 * @since 1.0-beta-1
				 */
				$meta_data = apply_filters(
					'gspc_order_item_meta',
					[
						'key'   => $addon['name'],
						'value' => $addon['value'],
					],
					$order_item,
					$addon
				);

				$formatted_meta[] = (object) [
					'key'           => $meta_data['key'],
					'value'         => $meta_data['value'],
					'display_key'   => $meta_data['key'],
					'display_value' => $meta_data['value'],
				];
			}
		}

		return $formatted_meta;
	}

	/**
	 * Map entry product thumbnail to order item product thumbnail.
	 *
	 * @param string $image The image HTML.
	 * @param WC_Order_Item_Base $item The order item.
	 *
	 * @return string
	 */
	public static function order_item_thumbnail( $image, $item ) {
		$mapped_image = self::from( $item )->get_mapped_product_image();
		return $mapped_image ?: $image;
	}

	/**
	 * Map entry product thumbnail to admin item product thumbnail.
	 *
	 * @param string $image The image HTML.
	 * @param int $item_id The item ID.
	 * @param WC_Order_Item_Base $item The order item.
	 *
	 * @return string
	 */
	public static function admin_order_item_thumbnail( $image, $item_id, $item ) {
		$mapped_image = self::from( $item )->get_mapped_product_image();
		return $mapped_image ?: $image;
	}

	/**
	 * Override the item meta display if the feed's item meta display is set to custom.
	 *
	 * @param string $html
	 * @param WC_Order_Item_Base $item Order Item.
	 * @param array<string, mixed> $args Arguments.
	 *
	 * @return string
	 */
	public static function display_item_meta( $html, $item, $args ) {
		$order_item = self::from( $item );
		$feed       = $order_item->get_feed();

		if ( ! $feed || rgar( $feed['meta'], 'item_meta_display', 'default' ) === 'default' ) {
			return $html;
		}

		$item_meta_display_template = rgar( $feed['meta'], 'item_meta_display_template' );
		$item_meta_display_template = GFCommon::replace_variables( $item_meta_display_template, $order_item->get_form(), $order_item->get_entry() );

		$html = '<div class="gs-product-configurator-item-meta-template">' . do_shortcode( $item_meta_display_template ) . '</div>';

		/**
		 * Filter order item meta display. Only runs if the feed has a custom template.
		 *
		 * @param string $html The HTML of the order item meta.
		 * @param \WC_Order_Item $item Current order Item.
		 * @param GSPCFeed $feed The current feed.
		 *
		 * @since 1.0-beta-1
		 */
		$html = apply_filters( 'gspc_order_item_meta_display', $html, $item, $feed );

		return $html;
	}

	/**
	 * Much like we keep track of cart item keys on entries while the item is in the cart, we need to keep track of
	 * order item keys on entries after the actual order.
	 *
	 * @param \WC_Order $order
	 *
	 * @return void
	 */
	public static function add_entry_order_item_ids( $order ) {
		$order_items = $order->get_items();

		foreach ( $order_items as $order_item ) {
			$order_item = self::from( $order_item );

			$entry_ids = $order_item->get_entry_ids();

			foreach ( $entry_ids as $entry_id ) {
				if ( ! \GFAPI::entry_exists( $entry_id ) ) {
					continue;
				}

				$order_item_id = $order_item->get()->get_id();

				gform_update_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_ORDER_ITEM_ID, $order_item_id );
			}
		}

	}

	/**
	 * Update the entry quantity when the order item quantity is updated.
	 *
	 * @param int $order_id
	 * @param array{
	 *   order_item_id: array<string>,
	 *   order_item_tax_class: array<string, string>,
	 *   meta_key: array<string, array<string, string>>,
	 *   meta_value: array<string, array<string, string>>,
	 *   order_item_qty: array<int, string>,
	 *   refund_order_item_qty: array<string, string>,
	 *   line_subtotal: array<string, string>,
	 *   line_total: array<string, string>,
	 *   refund_line_total: array<string, string>,
	 * } $items
	 *
	 * @return void
	 */
	public static function update_entry_quantity( $order_id, $items ) {
		// Loop through the order_item_qty and figure out which entries need to be updated.
		foreach ( $items['order_item_qty'] as $order_item_id => $qty ) {
			$order_item = new \WC_Order_Item_Product( $order_item_id );

			// If this order item is not associated with a feed, then skip it.
			if ( ! self::from( $order_item )->get_feed() ) {
				continue;
			}

			$entry_ids = self::from( $order_item )->get_entry_ids();

			foreach ( $entry_ids as $entry_id ) {
				if ( ! \GFAPI::entry_exists( $entry_id ) ) {
					continue;
				}

				// Update the meta on the entry. The key is GS_Product_Configurator::ENTRY_WC_QUANTITY
				gform_update_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_QUANTITY, $qty );
			}
		}
	}
}
