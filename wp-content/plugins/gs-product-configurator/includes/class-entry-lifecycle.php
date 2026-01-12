<?php
namespace GS_Product_Configurator;

use GFAPI;
use GFFormsModel;
use GS_Product_Configurator;
use GS_Product_Configurator\WC_Order_Item;
use WC_Order;
use WP_Error;

defined( 'ABSPATH' ) || die();

/**
 * Class to handle deleting entries as they go stale, are removed from cart, etc. Additionally, this class handles
 * syncing the entry status with the order status.
 */
class Entry_Lifecycle {
	public function __construct() {
		add_action( 'woocommerce_order_status_changed', [ $this, 'order_status_changed' ], 10, 3 );
		add_action( 'woocommerce_cleanup_sessions', [ $this, 'cleanup_stale_entries' ] );

		// Trash GF entries when cart items are removed.
		add_action( 'woocommerce_cart_item_removed', [ $this, 'trash_cart_item_entry' ] );
		add_action( 'woocommerce_cart_item_restored', [ $this, 'untrash_cart_item_entry' ] );

		/*
		 * Trashing/deleting COT orders.
		 */
		// Priority 5 so order items are still available.
		add_action( 'woocommerce_before_delete_order', [ $this, 'delete_order_entries' ], 5 );
		add_action( 'woocommerce_before_trash_order', [ $this, 'trash_order_entries' ], 10, 2 );
		add_action( 'woocommerce_untrash_order', [ $this, 'untrash_order_entries' ], 10, 2 );

		/*
		 * Trashing/deleting CPT-based orders
		 */
		add_action( 'wp_trash_post', [ $this, 'trash_order_entries_post' ] );
		add_action( 'untrashed_post', [ $this, 'untrash_order_entries_post' ], 10, 2 );
		// Priority 5 so order items are still available.
		add_action( 'before_delete_post', [ $this, 'delete_order_entries_post' ], 5 );

	}

	/**
	 * Trash entry with the "In Cart" payment status that match the cart item being removed.
	 *
	 * Note, we do not delete the entry as you can undo the removal of a cart item.
	 *
	 * @param string $cart_item_key The cart item key.
	 *
	 * @return void
	 */
	public function trash_cart_item_entry( $cart_item_key ) {
		$cart_item = WC_Cart_Item::from_cart_item_key( $cart_item_key );

		if ( ! $cart_item ) {
			return;
		}

		$entry_ids = $cart_item->get_entry_ids();

		foreach ( $entry_ids as $entry_id ) {
			if ( ! GFAPI::entry_exists( $entry_id ) ) {
				continue;
			}

			gs_product_configurator()->log_debug( __METHOD__ . '() Trashing entry ' . $entry_id . ' due to cart item removal.' );
			GFAPI::update_entry_property( $entry_id, 'status', 'trash' );
		}
	}

	/**
	 * Trash entry with the "In Cart" payment status that match the cart item being removed.
	 *
	 * Note, we do not delete the entry as you can undo the removal of a cart item.
	 *
	 * @param string $cart_item_key The cart item key.
	 *
	 * @return void
	 */
	public function untrash_cart_item_entry( $cart_item_key ) {
		$cart_item = WC_Cart_Item::from_cart_item_key( $cart_item_key );

		if ( ! $cart_item ) {
			return;
		}

		$entry_ids = $cart_item->get_entry_ids();

		foreach ( $entry_ids as $entry_id ) {
			if ( ! GFAPI::entry_exists( $entry_id ) ) {
				continue;
			}

			gs_product_configurator()->log_debug( __METHOD__ . '() Untrashing entry ' . $entry_id . ' due to cart item restoration.' );
			GFAPI::update_entry_property( $entry_id, 'status', 'active' );
		}
	}

	/**
	 * Update the Gravity Forms entry status when the order status changes.
	 *
	 * @param int $id Order id.
	 * @param string $previous_status the old WooCommerce order status.
	 * @param string $next_status the new WooCommerce order status.
	 *
	 * @return void
	 */
	public function order_status_changed( $id, $previous_status, $next_status ) {
		$order = wc_get_order( $id );

		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		/**
		 * @var \WC_Order_Item $order_item
		 */
		foreach ( $order->get_items() as $order_item ) {
			$item    = WC_Order_Item::from( $order_item );
			$entries = $item->get_entries();

			foreach ( $entries as $entry ) {
				$this->update_entry_payment_status( $entry, $order, $next_status );
			}
		}
	}

	/**
	 * Handles updating the entry payment status when the order status changes.
	 *
	 * @param GFEntry $entry The Gravity Forms entry.
	 * @param \WC_Order $order The WooCommerce order.
	 * @param string $next_status The new WooCommerce order status.
	 *
	 * @return void
	 */
	public function update_entry_payment_status( $entry, $order, $next_status ) {
		// Cast transaction ID to string which is what GF wants.
		$id = (string) $order->get_id();

		$entry_id = (int) $entry['id'];

		/** @var GFEntry|WP_Error $entry */
		$entry = GFAPI::get_entry( $entry_id );

		if ( is_wp_error( $entry ) ) {
			return;
		}

		// If a payment fails while an item is in the cart, we do not want to logic below to run, but we still want to
		// add a note.
		/** @phpstan-ignore-next-line */
		if ( $next_status === 'failed' && $entry['payment_status'] === 'In Cart' ) {
			gs_product_configurator()->fail_payment( $entry, [
				'type'   => 'fail_payment',
				'note'   => esc_html__( 'Payment could not be captured by WooCommerce.', 'gs-product-configurator' ),
				'amount' => $order->get_total(),
			] );

			// fail_payment() sets the payment status to 'Failed', but we want it to be 'In Cart'.
			GFAPI::update_entry_property( $entry_id, 'payment_status', 'In Cart' );

			return;
		}

		// The entry is no longer in the cart, remove unneeded session/cart meta.
		gs_product_configurator()->log_debug( __METHOD__ . '() Removing session/cart meta for entry ' . $entry_id );
		gform_delete_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_SESSION_KEY );
		gform_delete_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_SESSION_EXPIRATION );
		gform_delete_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_CART_ITEM_KEY );

		/**
		 * Allow custom handling of WooCommerce order statuses.
		 *
		 * @param array  $entry       The Gravity Forms entry.
		 * @param WC_Order $order     The WooCommerce order object.
		 * @param string $next_status The new WooCommerce order status.
		 *
		 * @since 1.0-beta-2.34
		 */
		do_action( 'gspc_handle_custom_order_status', $entry, $order, $next_status );

		/**
		 * Map WooCommerce status to Gravity Forms status.
		 *
		 * https://docs.google.com/spreadsheets/d/1UtJ8kHiKF3poIKMdrfaVdGT1yIZv8H9NS_8HpoLEjBY/edit#gid=0
		 *
		 * Gravity Forms default statuses:
		 *   - Authorized
		 *   - Paid
		 *   - Processing
		 *   - Failed
		 *   - Active (Subscriptions)
		 *   - Cancelled (Subscriptions)
		 *   - Pending
		 *   - Refunded
		 *   - Voided
		 *   - In Cart (added by GSPC)
		 *   - On Hold (added by GSPC)
		 *
		 * WooCommerce order statuses can be found at
		 * https://woocommerce.com/document/managing-orders/#order-statuses
		 */
		switch ( $next_status ) {
			case 'pending':
			case 'authentication-required':
				gs_product_configurator()->add_pending_payment( $entry, [
					'type'           => 'add_pending_payment',
					'note'           => esc_html__( 'Payment pending in WooCommerce.', 'gs-product-configurator' ),
					'amount'         => $order->get_total(),
					'transaction_id' => $id,
				] );

				GFAPI::update_entry_property( $entry_id, 'transaction_id', $id );
				break;
			case 'on-hold':
				gs_product_configurator()->add_pending_payment( $entry, [
					'type'           => 'add_pending_payment',
					'note'           => esc_html__( 'Payment on hold in WooCommerce.', 'gs-product-configurator' ),
					'amount'         => $order->get_total(),
					'transaction_id' => $id,
				] );

				GFAPI::update_entry_property( $entry_id, 'transaction_id', $id );
				GFAPI::update_entry_property( $entry_id, 'payment_status', 'On Hold' );
				break;
			case 'checkout-drat':
				GFAPI::update_entry_property( $entry_id, 'payment_status', 'In Cart' );
				break;
			case 'failed':
				gs_product_configurator()->fail_payment( $entry, [
					'type'   => 'fail_payment',
					'note'   => esc_html__( 'Payment could not be captured by WooCommerce.', 'gs-product-configurator' ),
					'amount' => $order->get_total(),
				] );
				break;
			case 'processing':
				// Needs to be only processed once, when payment is captured.
				gs_product_configurator()->complete_payment( $entry, [
					'type'           => 'complete_payment',
					'note'           => esc_html__( 'Payment captured by WooCommerce.', 'gs-product-configurator' ),
					'transaction_id' => $id,
					'amount'         => $order->get_total(),
				] );

				/** @var GSPCFeed|false $payment_feed */
				$payment_feed = gs_product_configurator()->get_payment_feed( $entry );

				/**
				 * @var GFForm|null $form
				 */
				$form = GFAPI::get_form( $entry['form_id'] );

				if ( ! $payment_feed || ! $form ) {
					return;
				}

				gs_product_configurator()->trigger_payment_delayed_feeds( $id, $payment_feed, $entry, $form );
				break;
			case 'completed':
				/**
				 * @var GFForm $form
				 */
				$form = GFAPI::get_form( (int) $entry['form_id'] );

				/*
				 * Check if the order was already marked as completed, before going through complete_payment() again
				 * as it fires actions that may have already been fired when going through processing.
				 */
				if (
					rgar( $entry, 'payment_status' ) !== 'Paid'
					|| rgar( $entry, 'transaction_id' ) !== $id
				) {
					gs_product_configurator()->complete_payment( $entry, [
						'type'           => 'complete_payment',
						'note'           => esc_html__( 'Payment captured by WooCommerce.', 'gs-product-configurator' ),
						'transaction_id' => $id,
						'amount'         => $order->get_total(),
					] );

					$payment_feed = gs_product_configurator()->get_payment_feed( $entry );

					// @phpstan-ignore-next-line
					if ( $payment_feed && $form ) {
						// @phpstan-ignore-next-line
						gs_product_configurator()->trigger_payment_delayed_feeds( $id, $payment_feed, $entry, $form );
					}
				}

				$note = esc_html__( 'Order completed in WooCommerce.', 'gs-product-configurator' );

				/** @phpstan-ignore-next-line */
				gs_product_configurator()->add_note( $entry['id'], $note, 'success' );

				GFAPI::send_notifications(
					$form,
					$entry,
					'wc_completed'
				);

				break;
			case 'cancelled':
				gs_product_configurator()->void_authorization( $entry, [
					'type'           => 'void_authorization',
					'amount'         => $order->get_total(),
					'note'           => esc_html__( 'Payment cancelled in WooCommerce.', 'gs-product-configurator' ),
					'transaction_id' => $id,
				] );
				break;
			case 'refunded':
				gs_product_configurator()->refund_payment( $entry, [
					'type'           => 'refund_payment',
					'note'           => esc_html__( 'Payment refunded in WooCommerce.', 'gs-product-configurator' ),
					'amount'         => $order->get_total(),
					'transaction_id' => $id,
				] );
				break;
		}

		// Add the order ID to the entry's ENTRY_WC_ORDER_IDS meta if it isn't already there.
		$order_ids = gform_get_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_ORDER_IDS );

		if ( ! is_array( $order_ids ) ) {
			$order_ids = [];
		}

		if ( ! in_array( $id, $order_ids, true ) ) {
			$order_ids[] = $id;
			gform_update_meta( $entry_id, GS_Product_Configurator::ENTRY_WC_ORDER_IDS, $order_ids );
		}
	}

	/**
	 * Delete entries that have an "In Cart" payment status and have a session expiration meta key that exceeds
	 * the current time(). The session expiration meta key is updated when an item is added to a cart or if a cart
	 * is loaded.
	 *
	 * For the sake of efficiency and simplicity, we use a custom SQL query instead of GF_Query. There might be reason
	 * to move to GF_Query in the future to make this more extensible.
	 *
	 * Does not work with persistent carts. Instead, we delete cart items when their attached entries are deleted.
	 *
	 * @return void
	 */
	public function cleanup_stale_entries() {
		global $wpdb;

		$entry_table      = GFFormsModel::get_entry_table_name();
		$entry_meta_table = GFFormsModel::get_entry_meta_table_name();

		// phpcs:disable
		/**
		 * Filters the query used to find stale entries.
		 *
		 * @param string $query The query used to find stale entries.
		 *
		 * @since 1.0-beta-1
		 */
		$stale_entries_query = apply_filters( 'gspc_stale_entries_query', $wpdb->prepare( "
			SELECT entry_id
			FROM {$entry_meta_table}
			JOIN {$entry_table} entry ON ( entry.id = entry_id )
			WHERE meta_key = %s
			AND meta_value < %d
			AND entry.payment_status = 'In Cart'
		", GS_Product_Configurator::ENTRY_WC_SESSION_EXPIRATION, time() ) );
		// phpcs:enable

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$entry_ids = $wpdb->get_col( $stale_entries_query );

		gs_product_configurator()->log_debug( __METHOD__ . '() Cleaning up stale entries: ' . print_r( $entry_ids, true ) );

		// GFFormsModel::delete_entries() does not have an entry_exists() check.
		foreach ( $entry_ids as $entry_id ) {
			if ( ! GFAPI::entry_exists( $entry_id ) ) {
				continue;
			}

			GFFormsModel::delete_entry( $entry_id );
		}
	}

	/**
	 * Deletes the entries attached to an order when an order is deleted.
	 *
	 * @param int $order_id ID of the order about to be deleted.
	 *
	 * We don't use the second param here as it's not always pass through to the action.
	 *
	 * @return void
	 */
	public function delete_order_entries( $order_id ) {
		$order = wc_get_order( $order_id );

		// @phpstan-ignore-next-line
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$order_items = $order->get_items();

		/**
		 * @var \WC_Order_Item $order_item
		 */
		foreach ( $order_items as $order_item ) {
			/**
			 * @var WC_Order_Item $item
			 */
			$item      = WC_Order_Item::from( $order_item );
			$entry_ids = $item->get_entry_ids();

			foreach ( $entry_ids as $entry_id ) {
				if ( ! GFAPI::entry_exists( $entry_id ) ) {
					continue;
				}

				/*
				 * Ensure that the entries transaction_id matches the order ID. This prevents an issue where paying for
				 * failed subscriptions (and maybe other order types), it creates a new order and deletes the previous.
				 */
				$entry = GFAPI::get_entry( $entry_id );

				if ( ! $entry || is_wp_error( $entry ) || rgar( $entry, 'transaction_id' ) !== (string) $order_id ) {
					continue;
				}

				gs_product_configurator()->log_debug( __METHOD__ . '() Deleting entry ' . $entry_id );
				GFFormsModel::delete_entry( $entry_id );
			}
		}
	}

	/**
	 * Trashes the entries attached to an order when an order is trashed.
	 *
	 * @param int      $order_id ID of the order about to be deleted.
	 * @param WC_Order $order    Instance of the order that is about to be deleted.
	 *
	 * @return void
	 */
	public function trash_order_entries( $order_id, $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$order_items = $order->get_items();

		/**
		 * @var \WC_Order_Item $order_item
		 */
		foreach ( $order_items as $order_item ) {
			/**
			 * @var WC_Order_Item $item
			 */
			$item      = WC_Order_Item::from( $order_item );
			$entry_ids = $item->get_entry_ids();

			foreach ( $entry_ids as $entry_id ) {
				if ( ! GFAPI::entry_exists( $entry_id ) ) {
					continue;
				}

				gs_product_configurator()->log_debug( __METHOD__ . '() Trashing entry ' . $entry_id );

				GFFormsModel::update_entry_property( $entry_id, 'status', 'trash' );
			}
		}
	}

	/**
	 * Untrashes the entries attached to an order when an order is untrashed.
	 *
	 * @param int    $order_id ID of the order about to be deleted.
	 * @param string $previous_status The status of the order before it was trashed.
	 *
	 * @return void
	 */
	public function untrash_order_entries( $order_id, $previous_status ) {
		$order = wc_get_order( $order_id );

		// @phpstan-ignore-next-line
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$order_items = $order->get_items();

		/**
		 * @var \WC_Order_Item $order_item
		 */
		foreach ( $order_items as $order_item ) {
			/**
			 * @var WC_Order_Item $item
			 */
			$item      = WC_Order_Item::from( $order_item );
			$entry_ids = $item->get_entry_ids();

			foreach ( $entry_ids as $entry_id ) {
				if ( ! GFAPI::entry_exists( $entry_id ) ) {
					continue;
				}

				gs_product_configurator()->log_debug( __METHOD__ . '() Untrashing entry ' . $entry_id );

				GFFormsModel::update_entry_property( $entry_id, 'status', 'active' );
			}
		}
	}

	/**
	 * Handles trashing post-based orders.
	 *
	 * @param int $id ID of the post about to be trashed.
	 *
	 * @return void
	 */
	public function trash_order_entries_post( $id ) {
		if ( ! $this->is_wc_order( $id ) ) {
			return;
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Trashing entries for post-based order ' . $id );

		// @phpstan-ignore-next-line
		$this->trash_order_entries( $id, wc_get_order( $id ) );
	}

	/**
	 * Handles untrashing post-based orders.
	 *
	 * @param int $id ID of the post about to be trashed.
	 * @param string $previous_status Previous status of the post before trashing.
	 *
	 * @return void
	 */
	public function untrash_order_entries_post( $id, $previous_status ) {
		if ( ! $this->is_wc_order( $id ) ) {
			return;
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Untrashing entries for post-based order ' . $id );

		$this->untrash_order_entries( $id, $previous_status );
	}

	/**
	 * Handles deleting post-based orders.
	 *
	 * @param int $id ID of the post about to be deleted.
	 *
	 * @return void
	 */
	public function delete_order_entries_post( $id ) {
		if ( ! $this->is_wc_order( $id ) ) {
			return;
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Deleting entries for post-based order ' . $id );

		$this->delete_order_entries( $id );
	}

	/**
	 * Helper method to determine if the post is a WooCommerce order.
	 *
	 * @param int $id ID of the post to check.
	 *
	 * @return bool
	 */
	public function is_wc_order( $id ) {
		$post_type = get_post_type( $id );

		return in_array( $post_type, wc_get_order_types( 'order-count' ), true );
	}

}
