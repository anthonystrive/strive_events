<?php

namespace GS_Product_Configurator;

use GFAPI;
use GFCommon;
use GFFormsModel;
use GS_Product_Configurator;
use GS_Product_Configurator\Abstracts\WC_Object_Wrapper;
use GS_Product_Configurator\Traits\Has_Feed;
use GS_Product_Configurator\Traits\Has_Addons;
use RGFormsModel;
use WC_Session_Handler;
use WP_Error;

defined( 'ABSPATH' ) || die();

/**
 * Wrapper class of WooCommerce cart items to make it easier to update the product add-ons,price, etc.
 *
 * Additionally, there are static methods present for a variety of WooCommerce hooks as this class will be instantiated
 * multiple times.
 *
 * @extends WC_Object_Wrapper<WCCartItem>
 */
class WC_Cart_Item extends WC_Object_Wrapper {
	use Has_Feed;
	use Has_Addons;

	public function __construct( $object ) {
		parent::__construct( $object );

		/**
		 * Filter a cart item object. Useful for adding additional data to the cart item.
		 *
		 * @param \WC_Cart_Item $cart_item The cart item object.
		 * @param WC_Cart_Item $gspc_cart_item The current cart item wrapper with convenience methods.
		 *
		 * @since 1.0-beta-1
		 */
		// @phpstan-ignore-next-line
		$this->_object = apply_filters( 'gspc_wc_cart_item', $this->_object, $this );

		// If this cart item isn't managed by GSPC, save resources and stop.
		if ( ! $this->get_entry_id() ) {
			return;
		}

		$this->update_from_field_map();
		$this->update_price();
		$this->ensure_entry_session_matches_cart_session();
	}

	/**
	 * Static method for getting a cart item from a cart item key.
	 *
	 * @param string $cart_item_key The cart item key.
	 *
	 * @return static|null
	 */
	public static function from_cart_item_key( $cart_item_key ) {
		if ( isset( static::$_runtime_cache[ $cart_item_key ] ) ) {
			return static::$_runtime_cache[ $cart_item_key ];
		}

		/** @var WCCartItem|array{} */
		$cart_item = WC()->cart->get_cart_item( $cart_item_key );

		if ( empty( $cart_item ) ) {
			return null;
		}

		// https://github.com/phpstan/phpstan/issues/4228
		// @phpstan-ignore-next-line
		static::$_runtime_cache[ $cart_item_key ] = new self( $cart_item );

		// https://github.com/phpstan/phpstan/issues/4228
		// @phpstan-ignore-next-line
		return static::$_runtime_cache[ $cart_item_key ];
	}

	/**
	 * Gets the item name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->_object['data']->get_name();
	}

	/**
	 * Gets the cart item key.
	 *
	 * @return string
	 */
	public function get_key() {
		return $this->_object['key'];
	}

	/**
	 * Gets the cache key to retrieve an existing instance of this class.
	 *
	 * @param WCCartItem $object The cart item object.
	 *
	 * @return string
	 */
	public static function get_cache_key( $object ) {
		return $object['key'];
	}

	/**
	 * Adds hooks using static methods.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'woocommerce_add_cart_item', [ __CLASS__, 'add_cart_item' ] );
		add_filter( 'woocommerce_get_item_data', [ __CLASS__, 'get_item_data' ], 10, 2 );
		add_filter( 'woocommerce_get_cart_item_from_session', [ __CLASS__, 'get_cart_item_from_session' ], 25, 2 );
		add_filter( 'woocommerce_cart_item_class', [ __CLASS__, 'cart_item_class' ], 10, 3 );

		// Pass mapped product image from the entry.
		// Does not currently work with WooCommerce Blocks, see https://github.com/woocommerce/woocommerce-blocks/issues/10527
		add_filter( 'woocommerce_cart_item_thumbnail', [ __CLASS__, 'cart_item_thumbnail' ], 10, 3 );
	}

	/**
	 * @return void|WP_Error
	 */
	public function update_price() {
		$prices = [
			'price'         => (float) $this->_object['data']->get_price( 'edit' ),
			'regular_price' => (float) $this->_object['data']->get_regular_price( 'edit' ),
			'sale_price'    => (float) $this->_object['data']->get_sale_price( 'edit' ),
		];

		$addons = $this->get_addons();

		if ( ! empty( $addons ) ) {
			$price         = $prices['price'];
			$regular_price = $prices['regular_price'];
			$sale_price    = $prices['sale_price'];

			$updated_product_prices = [
				'price'         => $price,
				'regular_price' => $regular_price,
				'sale_price'    => $sale_price,
			];

			foreach ( $addons as $addon ) {
				if ( ! empty( $addon['price'] ) && ! empty( $addon['price_type'] ) ) {
					$addon_price = $addon['price'];

					if ( $addon['price_type'] !== 'flat_fee' ) {
						return new WP_Error( 'Price type not supported' );
					}

					if ( $addon['field_id'] === WC_Product_Form_Display::BASE_PRICE_PRODUCT_FIELD_ID ) {
						continue;
					}

					$updated_product_prices['price']         += $addon_price;
					$updated_product_prices['regular_price'] += $addon_price;
					$updated_product_prices['sale_price']    += $addon_price;
				}
			}

			gs_product_configurator()->log_debug( __METHOD__ . '() Setting cart item ' . $this->_object['data']->get_id() . ' price to ' . $updated_product_prices['price'] );
			$this->_object['data']->set_price( (string) $updated_product_prices['price'] );

			// Only update regular price if it was defined.
			$has_regular_price = is_numeric( $this->_object['data']->get_regular_price( 'edit' ) );
			if ( $has_regular_price ) {
				$this->_object['data']->set_regular_price( (string) $updated_product_prices['regular_price'] );
			}

			// Only update sale price if it was defined.
			$has_sale_price = is_numeric( $this->_object['data']->get_sale_price( 'edit' ) );
			if ( $has_sale_price ) {
				$this->_object['data']->set_sale_price( (string) $updated_product_prices['sale_price'] );
			}
		}
	}

	/**
	 * @return void
	 */
	public function update_from_field_map() {
		$values = $this->get_field_map_values();

		if ( isset( $values['weight'] ) && is_numeric( $values['weight'] ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Setting cart item ' . $this->_object['data']->get_id() . ' weight to ' . $values['weight'] );
			$this->_object['data']->set_weight( $values['weight'] );
		}

		if ( isset( $values['length'] ) && is_numeric( $values['length'] ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Setting cart item ' . $this->_object['data']->get_id() . ' length to ' . $values['length'] );
			$this->_object['data']->set_length( $values['length'] );
		}

		if ( isset( $values['width'] ) && is_numeric( $values['width'] ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Setting cart item ' . $this->_object['data']->get_id() . ' width to ' . $values['width'] );
			$this->_object['data']->set_width( $values['width'] );
		}

		if ( isset( $values['height'] ) && is_numeric( $values['height'] ) ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Setting cart item ' . $this->_object['data']->get_id() . ' height to ' . $values['height'] );
			$this->_object['data']->set_height( $values['height'] );
		}
	}

	/**
	 * Ensure that the entry has the necessary meta on it for cleaning up entries as WooCommerce sessions are purged.
	 *
	 * @return void
	 */
	public function ensure_entry_session_matches_cart_session() {
		static $updated_entry_sessions = [];

		$entry_ids = $this->get_entry_ids();

		if ( empty( $entry_ids ) ) {
			return;
		}

		/**
		 * @var WC_Session_Handler
		 */
		$session = wc()->session;

		$customer_id    = $session->get_customer_id();
		$session_cookie = $session->get_session_cookie();

		if ( empty( $session_cookie ) || ! isset( $session_cookie[1] ) ) {
			return;
		}

		$session_expiration = $session_cookie[1];

		foreach ( $entry_ids as $entry_id ) {
			if ( ! GFAPI::entry_exists( $entry_id ) ) {
				continue;
			}

			// No need to update the entry if the meta already matches.
			if (
				gform_get_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_SESSION_KEY ) === $customer_id
				&& gform_get_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_SESSION_EXPIRATION ) === $session_expiration
			) {
				continue;
			}

			// Prevent updating the meta multiple times in the same server request.
			if ( isset( $updated_entry_sessions[ $entry_id ] ) ) {
				$entry_session = &$updated_entry_sessions[ $entry_id ];

				if (
				$entry_session[ GS_Product_Configurator::ENTRY_WC_SESSION_KEY ] === $customer_id &&
				$entry_session[ GS_Product_Configurator::ENTRY_WC_SESSION_EXPIRATION ] === $session_expiration
				) {
					continue;
				}
			}

			gs_product_configurator()->log_debug( __METHOD__ . '() Updating entry ' . $entry_id . ' with session key (customer ID) ' . $customer_id . ' and expiration ' . $session_expiration );

			// Various keys to assist with cleaning up entries attached to carts.
			gform_update_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_SESSION_KEY, $customer_id );
			gform_update_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_SESSION_EXPIRATION, $session_expiration );

			// If the entry session meta matches the WooCommerce session, don't update it again in the same request.
			// Unlikely, but it could still happen.
			$updated_entry_sessions[ $entry_id ] = [
				GS_Product_Configurator::ENTRY_WC_SESSION_KEY => wc()->session->get_customer_id(),
				GS_Product_Configurator::ENTRY_WC_SESSION_EXPIRATION => $session_expiration,
			];
		}
	}

	/**
	 * Add cart item. Fires after woocommerce_add_cart_item_data. The add cart item data filter does not have
	 * things ready such as the key
	 *
	 * @param WCCartItem $cart_item_data Cart item meta data.
	 *
	 * @return WCCartItem
	 */
	public static function add_cart_item( $cart_item_data ) {
		$cart_item = self::from( $cart_item_data );
		$entry_ids = $cart_item->get_entry_ids();

		if ( empty( $entry_ids ) || ! $cart_item->get_form() || ! $cart_item->get_entry() ) {
			return $cart_item_data;
		}

		foreach ( $entry_ids as $entry_id ) {
			if ( ! GFAPI::entry_exists( $entry_id ) ) {
				continue;
			}

			GFAPI::update_entry_property( $entry_id, 'payment_status', 'In Cart' );

			// Store various cart item data keys on the entry for future use.
			gs_product_configurator()->log_debug( __METHOD__ . '() Adding ENTRY_WC_CART_ITEM_KEY ' . $cart_item_data['key'] . ' to entry ' . $entry_id );
			gform_add_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_CART_ITEM_KEY, $cart_item_data['key'] );

			gs_product_configurator()->log_debug( __METHOD__ . '() Adding ENTRY_WC_PRODUCT_ID ' . $cart_item_data['product_id'] . ' to entry ' . $entry_id );
			gform_add_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_PRODUCT_ID, $cart_item_data['product_id'] );

			if ( isset( $cart_item_data['variation_id'] ) ) {
				gs_product_configurator()->log_debug( __METHOD__ . '() Adding ENTRY_WC_VARIATION_ID ' . $cart_item_data['variation_id'] . ' to entry ' . $entry_id );
				gform_add_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_VARIATION_ID, $cart_item_data['variation_id'] );
			}

			if ( isset( $cart_item_data['variation'] ) ) {
				gs_product_configurator()->log_debug( __METHOD__ . '() Adding ENTRY_WC_VARIATIONS ' . print_r( $cart_item_data['variation'], true ) . ' to entry ' . $entry_id );
				gform_add_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_VARIATIONS, $cart_item_data['variation'] );
			}

			if ( isset( $cart_item_data['quantity'] ) ) {
				gs_product_configurator()->log_debug( __METHOD__ . '() Adding ENTRY_WC_QUANTITY ' . $cart_item_data['quantity'] . ' to entry ' . $entry_id );
				gform_add_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_QUANTITY, $cart_item_data['quantity'] );
			}

			GFAPI::send_notifications(
				$cart_item->get_form(),
				$cart_item->get_entry(),
				'add_to_cart',
				[ 'cart_item_data' => $cart_item_data ]
			);
		}

		return $cart_item->get();
	}

	/**
	 * @param array{
	 *   key?: string,
	 *   name: string,
	 *   value: string
	 * }[] $other_data
	 * @param WCCartItem $cart_item
	 *
	 * @return array{
	 *   name: string,
	 *   value: string
	 * }[]
	 */
	public static function get_item_data( $other_data, $cart_item ) {
		$gspc_cart_item = self::from( $cart_item );
		$addons         = $gspc_cart_item->get_addons( false );

		// Remove the hidden meta in this context as well
		$hidden_meta_keys = WC_Order_Item::hide_order_item_meta();

		foreach ( $other_data as $key => $data ) {
			if ( ! empty( $data['key'] ) && in_array( $data['key'], $hidden_meta_keys, true ) ) {
				unset( $other_data[ $key ] );
			}
		}

		if ( ! empty( $addons ) ) {
			foreach ( $addons as $addon ) {
				$other_data[] = [
					'name'  => $addon['name'],
					'value' => $addon['value'],
				];
			}
		}

		return $other_data;
	}

	/**
	 * Get cart item from session.
	 *
	 * @param WCCartItem $cart_item Cart item data.
	 * @param array<string, mixed> $values    Cart item values.
	 *
	 * @return non-empty-array<string, mixed>
	 */
	public static function get_cart_item_from_session( $cart_item, $values ) {
		return self::from( $cart_item )->get();
	}

	/**
	 * Add CSS class to cart items that use GS Product Configurator.
	 *
	 * @param string $class_string
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 *
	 * @return string
	 */
	public static function cart_item_class( $class_string, $cart_item, $cart_item_key ) {
		$gspc_cart_item = self::from( $cart_item );

		if ( $gspc_cart_item->get_entry_id() ) {
			$class_string = trim( $class_string . ' gspc-cart-item' );
		}

		return $class_string;
	}

	/**
	 * Map entry product thumbnail to cart item product thumbnail.
	 *
	 * @param string $thumbnail
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 *
	 * @return string
	 */
	public static function cart_item_thumbnail( $thumbnail, $cart_item, $cart_item_key ) {
		$mapped_product_image = self::from( $cart_item )->get_mapped_product_image();

		if ( ! $mapped_product_image ) {
			return $thumbnail;
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Fetched product image ' . $mapped_product_image . ' for cart item ' . $cart_item_key );

		return $mapped_product_image;
	}

}
