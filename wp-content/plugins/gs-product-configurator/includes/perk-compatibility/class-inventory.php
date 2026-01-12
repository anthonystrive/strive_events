<?php

namespace GS_Product_Configurator\Perk_Compatibility;
use GFAPI;
use GS_Product_Configurator\WC_Cart_Item;

defined( 'ABSPATH' ) || die();

class Inventory {

	/**
	 * @var int|null
	 */
	static $entry_id_being_validated;

	public function __construct() {
		if ( ! function_exists( 'gp_inventory' ) ) {
			return;
		}

		add_filter( 'gpi_requested_quantity', [ $this, 'multiply_quantity_by_wc_quantity' ], 10, 2 );
		add_filter( 'gpi_query', [ $this, 'modify_query' ], 15, 2 );
		add_action( 'woocommerce_check_cart_items', [ $this, 'check_cart_items' ], 15 );

		add_filter( 'gspc_cart_quantity_input', [ $this, 'maybe_hide_cart_quantity_input' ], 15, 5 );

		add_action( 'gspc_reset_form_before_markup', [ $this, 'reset_form_before_markup' ], 10 );
	}

	/**
	 * Multiplies the requested GPI quantity by the WooCommerce quantity.
	 *
	 * @param int $requested_quantity
	 * @param \GF_Field $field Field that is having its inventory controlled.
	 *
	 * @return int
	 */
	public function multiply_quantity_by_wc_quantity( $requested_quantity, $field ) {
		$wc_quantity = rgpost( 'quantity' );

		/** @var string */
		$form_id = $field->formId;

		if (
			! $requested_quantity
			|| ! $wc_quantity
			|| ! is_numeric( $wc_quantity )
			|| ! $this->is_applicable_form( (int) $form_id ) ) {
			return $requested_quantity;
		}

		return $requested_quantity * (int) $wc_quantity;
	}

	/**
	 * Modifies the GP Inventory query to work with WooCommerce quantity.
	 *
	 * @param array<string, string> $query
	 * @param \GF_Field $field Field that is having its inventory controlled.
	 *
	 * @return mixed
	 */
	public function modify_query( $query, $field ) {
		global $wpdb;

		/** @var string */
		$form_id = $field->formId;

		if ( ! $this->is_applicable_form( (int) $form_id ) ) {
			return $query;
		}

		// Handle Simple inventory.
		$query['select'] = str_ireplace(
			'SELECT sum(IF(CAST(em.meta_value as SIGNED) = em.meta_value, em.meta_value, IF(em.meta_value IS NOT NULL, 1, 0))) as quantity',
			'SELECT sum(IF(CAST(em.meta_value as SIGNED) = em.meta_value, em.meta_value * IF(em_gspc_qty.meta_value IS NOT NULL, em_gspc_qty.meta_value, 1), IF(em.meta_value IS NOT NULL, 1 * IF(em_gspc_qty.meta_value IS NOT NULL, em_gspc_qty.meta_value, 1), 0))) as quantity',
			$query['select']
		);

		// Handles Choices
		$query['select'] = str_ireplace(
			'SUM(IF(em_quantity.meta_value IS NOT NULL, em_quantity.meta_value, 1) ) as quantity',
			'SUM(IF(em_quantity.meta_value IS NOT NULL, em_quantity.meta_value, 1) * IF(em_gspc_qty.meta_value IS NOT NULL, em_gspc_qty.meta_value, 1) ) as quantity',
			$query['select']
		);

		// Add the necessary JOIN for all queries
		$query['join'] .= " LEFT JOIN {$wpdb->prefix}gf_entry_meta em_gspc_qty ON e.id = em_gspc_qty.entry_id AND em_gspc_qty.meta_key = 'gspc_wc_quantity'";

		/*
		 * Include entries in the current user's cart.
		 */
		$valid_statuses = apply_filters( 'gpi_approved_payment_statuses', [
			'Approved',
			'Paid', // Legacy
			'Active',
			'Completed', // WCGFPA
		] );

		$limit_by_status_search = sprintf( ' AND ( e.payment_status IN ( %s ) OR e.payment_status IS NULL )', gp_inventory_type_simple()::prepare_strings_for_mysql_in_statement( $valid_statuses ) );

		// Get the Gravity Forms entries (linked using GS Product Configurator) in the current user's WooCommerce cart
		// @phpstan-ignore-next-line
		if ( isset( WC()->cart ) && WC()->cart->get_cart() ) {
			$cart_items     = WC()->cart->get_cart();
			$cart_entry_ids = [];

			foreach ( $cart_items as $cart_item ) {
				$cart_item_entry_ids = rgar( $cart_item, 'gspc_gf_entry_ids' );

				if ( ! empty( $cart_item_entry_ids ) && is_array( $cart_item_entry_ids ) ) {
					$cart_entry_ids = array_merge( $cart_entry_ids, $cart_item_entry_ids );
				}
			}

			if ( ! empty( self::$entry_id_being_validated ) ) {
				$limit_by_status_replace = sprintf( ' AND ( e.payment_status IN ( %s )
					OR e.payment_status IS NULL
					OR (e.id IN ( %s ) AND e.payment_status = "In Cart" AND e.id != %d) )',
					gp_inventory_type_simple()::prepare_strings_for_mysql_in_statement( $valid_statuses ),
					gp_inventory_type_simple()::prepare_strings_for_mysql_in_statement( $cart_entry_ids ),
					self::$entry_id_being_validated
				);
			} else {
				$limit_by_status_replace = sprintf( ' AND ( e.payment_status IN ( %s )
					OR e.payment_status IS NULL
					OR (e.id IN ( %s ) AND e.payment_status = "In Cart") )',
					gp_inventory_type_simple()::prepare_strings_for_mysql_in_statement( $valid_statuses ),
					gp_inventory_type_simple()::prepare_strings_for_mysql_in_statement( $cart_entry_ids )
				);
			}

			$query['where'] = str_ireplace( $limit_by_status_search, $limit_by_status_replace, $query['where'] );
		}

		return $query;
	}

	/**
	 * Checks if a form is applicable to this logic. It looks for a GSPC feed and then confirms that the entry item
	 * quantity mode is not set to entry_per_quantity.
	 *
	 * @param int $form_id
	 *
	 * @return bool
	 */
	public function is_applicable_form( $form_id ) {
		// Ensure the feed's entry item quantity mode is not set to entry_per_quantity.
		$feeds = gs_product_configurator()->get_active_feeds( $form_id );

		if ( empty( $feeds ) ) {
			return false;
		}

		$feed = $feeds[0];

		$entry_item_quantity_mode = gs_product_configurator()->get_entry_item_quantity_mode( $feed );

		if ( $entry_item_quantity_mode === 'entry_per_quantity' ) {
			return false;
		}

		return true;
	}

	/**
	 * Ensure that entries in the cart has not exceeded the available inventory.
	 *
	 * @return void
	 */
	public function check_cart_items() {
		$cart = WC()->cart->get_cart();

		foreach ( $cart as $cart_item_key => $values ) {
			$cart_item = WC_Cart_Item::from( $values );

			// Re-validate cart items using GPI
			if ( $cart_item->get_entry_id() && $cart_item->get_form_id() ) {
				self::$entry_id_being_validated = $cart_item->get_entry_id();

				/** @var GFForm */
				$form = GFAPI::get_form( $cart_item->get_form_id() );

				/** @var GFEntry|\WP_Error */
				$entry = GFAPI::get_entry( $cart_item->get_entry_id() );

				if ( is_wp_error( $entry ) ) {
					continue;
				}

				$selected_values_filter = function( $values, $field ) use ( $entry ) {
					return rgar( $entry, $field->id );
				};

				$property_map_field_value_filter = function( $value, $field, $form ) use ( $entry ) {
					return rgar( $entry, $field->id );
				};

				$requested_quantity_filter = function( $requested_quantity, $field, $inventory_type ) use ( $cart_item, $form, $entry ) {
					static $getting_requested_quantity = false;

					if ( $getting_requested_quantity ) {
						return $requested_quantity;
					}

					if ( ! $this->is_applicable_form( $form['id'] ) ) {
						return $requested_quantity;
					}

					// Get the requested quantity from the entry.
					// Prevent infinite loop
					if ( $inventory_type ) {
						$getting_requested_quantity = true;
						$requested_quantity         = $inventory_type->get_requested_quantity( $field, $entry );
						$getting_requested_quantity = false;
					}

					if ( rgpost( 'quantity' ) ) {
						return $requested_quantity;
					}

					/** @var mixed[] */
					$cart_item_array = $cart_item->get();

					/** @var string|int */
					$wc_quantity = $cart_item_array['quantity'];

					return $requested_quantity * (int) $wc_quantity;
				};

				$validation_result = [
					'form'     => $form,
					'is_valid' => true,
				];

				add_filter( 'gpi_selected_values', $selected_values_filter, 10, 2 );
				add_filter( 'gpi_requested_quantity', $requested_quantity_filter, 25, 3 );
				add_filter( 'gpi_property_map_field_value', $property_map_field_value_filter, 25, 3 );

				$validation_result = gp_inventory_type_choices()->validation( $validation_result );
				$validation_result = gp_inventory_type_simple()->validation( $validation_result );
				$validation_result = gp_inventory_type_advanced()->validation( $validation_result );

				remove_filter( 'gpi_selected_values', $selected_values_filter, 10 );
				remove_filter( 'gpi_requested_quantity', $requested_quantity_filter, 25 );
				remove_filter( 'gpi_property_map_field_value', $property_map_field_value_filter, 25 );

				if ( ! $validation_result['is_valid'] ) {
					gs_product_configurator()->log_debug( __METHOD__ . '() Removing cart item ' . $cart_item_key . ' because entry ' . $cart_item->get_entry_id() . ' is no longer valid.' );

					WC()->cart->remove_cart_item( $values['key'] );

					// Set a notice to let the user know that the item was removed.
					wc_add_notice( __( 'The item you added to your cart exceeded the available inventory.', 'gs-product-configurator' ), 'error' );
				}

				self::$entry_id_being_validated = null;
			}
		}
	}

	/**
	 * If the form for the cart item has any GPI fields, then we need to swap out the quantity input with text.
	 *
	 * @param string $product_quantity
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 * @param GFFeed $feed
	 * @param int $quantity_num
	 *
	 * @return string
	 */
	public function maybe_hide_cart_quantity_input( $product_quantity, $cart_item, $cart_item_key, $feed, $quantity_num ) {
		/** @var string|int $form_id */
		$form_id = rgar( $cart_item, 'gspc_gf_form_id' );

		/** @var GFForm|false $form */
		$form = GFAPI::get_form( (int) $form_id );

		if ( ! $form ) {
			return $product_quantity;
		}

		/** @var \GF_Field[] $fields */
		$fields = rgar( $form, 'fields', [] );

		foreach ( $fields as $field ) {
			if ( rgar( $field, 'gpiInventory' ) ) {
				return (string) $quantity_num;
			}
		}

		return $product_quantity;
	}

	/**
	 * Reset the form before capturing markup to prevent weird behavior with GP Inventory as Gravity Forms typically
	 * shows a confirmation rather than re-rendering the form.
	 *
	 * @param int $form_id
	 *
	 * @return void
	 */
	public function reset_form_before_markup( $form_id ) {
		remove_filter( 'gpi_property_map_field_value', [ gp_inventory_type_advanced(), 'property_map_field_value_use_first_choice' ], 10 );
		remove_filter( 'gpi_property_map_field_value', [ gp_inventory_type_choices(), 'property_map_field_value_use_first_choice' ], 10 );

		remove_filter( 'gpi_property_map_field_value', [ gp_inventory_type_advanced(), 'property_map_use_save_and_continue_values' ], 11 );
		remove_filter( 'gpi_property_map_field_value', [ gp_inventory_type_choices(), 'property_map_use_save_and_continue_values' ], 11 );

		remove_filter( 'gpi_property_map_field_value', [ gp_inventory_type_advanced(), 'property_map_use_save_value' ], 15 );
		remove_filter( 'gpi_property_map_field_value', [ gp_inventory_type_choices(), 'property_map_use_save_value' ], 15 );

		if ( function_exists( 'gp_populate_anything' ) ) {
			remove_filter( 'gpi_property_map_field_value', [ gp_inventory_integration_gppa(), 'property_map_use_populate_anything_values' ], 12 );
		}
	}


}
