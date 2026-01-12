<?php

namespace GS_Product_Configurator\Compatibility;

use GS_Product_Configurator;

defined( 'ABSPATH' ) || die();

class WooCommerce_Subscriptions {
	public function __construct() {
		add_filter( 'gspc_wc_cart_item', [ $this, 'wcs_cart_item' ], 10, 2 );
		add_action( 'gspc_before_check_cart_item', [ $this, 'wcs_before_check_cart_item' ], 10, 3 );
	}

	/**
	 * The various WooCommerce Subscription order types we need to deal with.
	 *
	 * @return string[]
	 */
	public function subscription_order_types() {
		return [
			'subscription_initial_payment',
			'subscription_renewal',
			'subscription_reactivation',
		];
	}

	/**
	 * Handle WooCommerce Subscriptions cart setup where the cart item data is tucked away in "subscription_initial_payment" or
	 * "subscription_renewal" keys.
	 *
	 * @param WCCartItem $cart_item
	 * @param GS_Product_Configurator\WC_Cart_Item $gspc_cart_item
	 *
	 * @return mixed
	 */
	public function wcs_cart_item( $cart_item, $gspc_cart_item ) {
		$subscription_data = null;

		// Find the subscription data.
		foreach ( $this->subscription_order_types() as $subscription_order_type ) {
			if ( isset( $cart_item[ $subscription_order_type ] ) ) {
				$subscription_data = &$cart_item[ $subscription_order_type ];
				break;
			}
		}

		// Bail out if the cart item is not a subscription.
		if ( ! $subscription_data ) {
			return $cart_item;
		}

		$entry_ids_key = GS_Product_Configurator::ITEM_GF_ENTRY_IDS;
		$form_id_key   = GS_Product_Configurator::ITEM_GF_FORM_ID;

		// If $entry_ids_key and $form_id_key are set, bail.
		if ( isset( $cart_item[ $entry_ids_key ] ) && isset( $cart_item[ $form_id_key ] ) ) {
			return $cart_item;
		}

		/*
		 * Move the GSPC meta out of the subscription_initial_payment key.
		 *
		 * Example structure: {"subscription_initial_payment":{"order_id":45,"line_item_id":1,"custom_line_item_meta":{"gspc_gf_entry_ids":["8"],"gspc_gf_form_id":"5"}}}
		 */
		if ( isset( $subscription_data['custom_line_item_meta'] ) ) {
			$custom_line_item_meta = $subscription_data['custom_line_item_meta'];

			if ( isset( $custom_line_item_meta[ $entry_ids_key ] ) ) {
				$cart_item[ $entry_ids_key ] = $custom_line_item_meta[ $entry_ids_key ];
			}

			if ( isset( $custom_line_item_meta[ $form_id_key ] ) ) {
				$cart_item[ $form_id_key ] = $custom_line_item_meta[ $form_id_key ];
			}
		}

		return $cart_item;
	}

	/**
	 * Untrash GSPC entries when a subscription cart item is being checked. Without this, cart validation will fail
	 * and the cart can be empty.
	 *
	 * @param string $cart_item_key
	 * @param \GS_Product_Configurator\WC_Cart_Item $cart_item
	 * @param WCCartItem $values
	 *
	 * @return void
	 */
	public function wcs_before_check_cart_item( $cart_item_key, $cart_item, $values ) {
		foreach ( $this->subscription_order_types() as $subscription_order_type ) {
			if ( isset( $values[ $subscription_order_type ] ) ) {
				$values = $values[ $subscription_order_type ];

				gs_product_configurator()->entry_lifecycle->untrash_cart_item_entry( $cart_item_key );
				break;
			}
		}
	}

}
