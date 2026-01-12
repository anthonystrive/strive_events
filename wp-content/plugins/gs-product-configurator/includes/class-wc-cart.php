<?php
namespace GS_Product_Configurator;

use GFFormDisplay;
use GFForms;
use GS_Product_Configurator;
use WC_Product;

defined( 'ABSPATH' ) || die();

/**
 * Class to handle the Gravity Forms submission, validating it, and attaching it to the cart item.
 *
 * Additionally, this class prevents adding to cart prior to configuring the product and the add to cart text.
*/
class WC_Cart {
	/**
	 * Gravity Forms entries to attach to the cart item.
	 *
	 * @var array{
	 *   form_id: int,
	 *   entry: GFEntry,
	 * }[] | null
	 */
	public $submitted_entries = null;

	public function __construct() {
		add_action( 'woocommerce_check_cart_items', [ $this, 'check_cart_items' ] );

		// This is silent and doesn't show an error by default so if there's a GF error, we can return false here.
		// @todo woocommerce_add_to_cart_validation is deprecated. It looks like woocommerce_store_api_validate_add_to_cart is the replacement
		add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'add_to_cart_validation' ], 10, 5 );
		add_filter( 'woocommerce_add_cart_item_data', [ $this, 'add_cart_item_data' ], 10, 2 );

		// Add to cart button
		add_filter( 'woocommerce_product_add_to_cart_text', [ $this, 'add_to_cart_text' ], 10, 2 );
		add_filter( 'woocommerce_product_has_options', [ $this, 'has_options' ], 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', [ $this, 'add_to_cart_url' ], 10, 2 );

		add_filter( 'woocommerce_product_supports', [ $this, 'disable_ajax_add_to_cart' ], 10, 3 );

		// Quantity field mapping
		add_action( 'wp_loaded', [ $this, 'maybe_override_quantity' ], 19 );

		// Quantity handling
		add_filter( 'woocommerce_cart_item_quantity', [ $this, 'maybe_remove_cart_quantity_input' ], 10, 3 );
	}

	/**
	 * Important: This is the primary method where the Gravity Form will be processed and the entry will be stored!
	 *
	 * Handle processing the Gravity Form prior to validating if the item should be added to the cart.
	 *
	 * WooCommerce add to cart is processed prior to GF submission, so we'll need to process the GF submission
	 * during woocommerce_add_to_cart_validation, so it's ready soon enough for validation.
	 *
	 * Default hooks:
	 * add_action( 'wp_loaded', array( __CLASS__, 'add_to_cart_action' ), 20 );
	 * add_action( 'wp', array( 'GFForms', 'maybe_process_form' ), 9 );
	 *
	 * @param boolean $valid True if the item passed validation.
	 * @param int $product_id Product ID being validated.
	 * @param int $quantity Quantity added to the cart.
	 * @param int|null $variation_id Variation ID being added to the cart.
	 * @param array<mixed>|null $variation Variation data.
	 *
	 * @return boolean
	 */
	public function add_to_cart_validation( $valid, $product_id, $quantity, $variation_id = null, $variation = null ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return $valid;
		}

		$product_form = gspc_get_product_form( $product );
		$feed         = gspc_get_product_feed( $product );

		if ( ! $product_form || ! $feed ) {
			// No GF form attached to this product.
			return $valid;
		}

		if ( $product instanceof \WC_Product_Variable && ! $variation_id ) {
			// If this is a variable product, we need to ensure that a variation is selected.
			gs_product_configurator()->log_debug( __METHOD__ . '() No variation selected for variable product ' . $product_id . '.' );

			// Fail the form validation.
			add_filter( 'gform_validation', function( $validation_result ) {
				$validation_result['is_valid'] = false;
				return $validation_result;
			});

			// Update the validation message to indicate that a variation must be selected.
			add_filter( 'gform_validation_message', function ( $message, $form ) {
				return __( 'Please choose product options.', 'gs-product-configurator' );
			}, 10, 2 );

			return false;
		}

		$in_cart = ! empty( array_filter( WC()->cart->get_cart(), function( $item ) use ( $product_id ) {
			return $item['product_id'] == $product_id;
		} ) );

		if ( $product->is_sold_individually() && ( $quantity > 1 || $in_cart ) ) {
			// If the product is sold individually, we cannot add more than one to the cart.
			gs_product_configurator()->log_debug( __METHOD__ . '() Product is sold individually, cannot add more than one to the cart.' );

			// Fail the form validation.
			add_filter( 'gform_validation', function( $validation_result ) {
				$validation_result['is_valid'] = false;
				return $validation_result;
			});

			// Add a validation error message, as per WooCommerce standards.
			add_filter( 'gform_validation_message', function ( $message, $form ) use ( $product ) {
				return sprintf( __( 'You cannot add another "%s" to your cart.', 'woocommerce' ), $product->get_name() );
			}, 10, 2 );
			return false;
		}

		/**
		 * Filter if the form should be processed when adding to the cart. Defaults to `true`. Useful to
		 * skip an attached form for specific variations, etc.
		 *
		 * @param bool $process_form True to process and validate attached form, false to skip processing and defer
		 *   to the default behavior.
		 * @param \WC_Product $product The current product.
		 * @param GFForm $product_form The product form.
		 * @param GSPCFeed $feed The product feed.
		 * @param bool $valid The current validation status.
		 * @param int $quantity The quantity of the product being added to the cart.
		 * @param int|null $variation_id The variation ID being added to the cart.
		 * @param array|null $variation The variation data.
		 *
		 * @return bool
		 *
		 * @example Skip processing if a "skip-form" query parameter is present.
		 *
		 * <code>
		 * add_filter( 'gspc_process_form_on_add_to_cart', function( $process_form ) {
		 *     if ( rgget( 'skip-form' ) ) {
		 *         return false;
		 *     }
		 *
		 *     return $process_form;
		 * }, 10 );
		 * </code>
		 *
		 * @example Skip processing the form if the product is a specific variation.
		 *
		 * <code>
		 * add_filter( 'gspc_process_form_on_add_to_cart', function( $process_form, $product, $product_form, $feed, $valid, $quantity, $variation_id, $variation ) {
		 *     if ( $variation_id === 123 ) {
		 *         return false;
		 *     }
		 *
		 *     return $process_form;
		 * }, 10, 8 );
		 * </code>
		 *
		 * @since 1.0-beta-2.26
		 */
		$process_form = apply_filters(
			'gspc_process_form_on_add_to_cart',
			true,
			$product,
			$product_form,
			$feed,
			$valid,
			$quantity,
			$variation_id,
			$variation
		);

		if ( ! $process_form ) {
			return $valid;
		}

		// Bypass validation (and creation of entries) if paying for an existing order.
		if ( rgget( 'pay_for_order' ) ) {
			return $valid;
		}

		/**
		 * Unhook WCGFPA as it will throw warning/errors as it does not check very early to see if the
		 * submitted form is attached to the product.
		 */
		if ( class_exists( '\WC_GFPA_Cart' ) ) {
			remove_filter( 'woocommerce_add_to_cart_validation', [ \WC_GFPA_Cart::instance(), 'add_to_cart_validation' ], 99 );
		}

		/*
		* Force quantity back to 1 so only one entry is created. If multiple entry mode is enabled,
		* we'll process the form multiple times.
		*/
		$entry_item_quantity_mode = gs_product_configurator()->get_entry_item_quantity_mode( $feed );

		if ( ! apply_filters( 'gspc_create_multiple_entries_for_quantity', $entry_item_quantity_mode === 'entry_per_quantity', $product_id, $quantity ) ) {
			$quantity = 1;
		}

		// Process the GF form depending on the quantity if configured to do so. Useful if generating unique IDs for each entry.
		for ( $i = 0; $i < $quantity; $i++ ) {
			/**
			 * Process the GF form.
			 */
			gs_product_configurator()->log_debug( __METHOD__ . '() Processing GF form.' );

			// Add filters specific to submitting forms via add to cart.
			add_filter( 'gform_pre_send_email', [ $this, 'suppress_form_submission_notifications' ], 50, 4 );

			// Disable state validation on totals
			add_filter( 'gform_pre_process', [ gs_product_configurator()->wc_product_form_display, 'inject_base_price_product_field' ], 5 );

			// Clear out GFFormDisplay::$submission so it's fresh for the next processing.
			if ( class_exists( 'GFFormDisplay' ) ) {
				GFFormDisplay::$submission = [];
			}

			// Process!
			GFForms::maybe_process_form();

			// Remove filters after processing to prevent conflicts
			remove_filter( 'gform_pre_send_email', [ $this, 'suppress_form_submission_notifications' ], 50 );
			remove_filter( 'gform_pre_process', [ gs_product_configurator()->wc_product_form_display, 'inject_base_price_product_field' ], 5 );

			// Prevent GF from processing the form again.
			remove_action( 'wp', [ 'GFForms', 'maybe_process_form' ], 9 );

			$form_id = rgpost( 'gform_submit' );

			/**
			 * If we're editing a cart item, then we do not want to delete the already submitted entries upon a
			 * validation error.
			 *
			 * We do want to go ahead and return false here as to prevent the item from being re-added to the cart.
			 *
			 * Only NEW entries should be deleted upon validation error.
			 *
			 * @var int[]
			 */
			$entry_ids_to_preserve = [];

			if ( rgpost( 'gspc_existing_cart_item_key' ) ) {
				// Get existing entries using the existing cart item key.
				$cart_item = WC_Cart_Item::from_cart_item_key( rgpost( 'gspc_existing_cart_item_key' ) );

				if ( $cart_item && $cart_item->get_entry_ids() ) {
					$entry_ids_to_preserve = $cart_item->get_entry_ids();
				}
			}

			if ( empty( $form_id ) || empty( GFFormDisplay::$submission[ $form_id ] ) ) {
				// GF submission is not ready.
				gs_product_configurator()->log_debug( __METHOD__ . '() GF submission is not ready.' );

				$this->delete_submitted_entries( $entry_ids_to_preserve );

				return false;
			}

			// Ensure that the submission is valid and there is an entry (lead).
			// is_valid isn't always present.
			if ( ! rgar( GFFormDisplay::$submission[ $form_id ], 'is_valid' ) || empty( GFFormDisplay::$submission[ $form_id ]['lead'] ) ) {
				gs_product_configurator()->log_debug( __METHOD__ . '() GF submission is not valid.' );

				$this->delete_submitted_entries( $entry_ids_to_preserve );

				return false;
			}

			// Store the GF submission for later.
			$this->submitted_entries[] = [
				'form_id' => (int) $form_id,
				'entry'   => GFFormDisplay::$submission[ $form_id ]['lead'],
			];

			/**
			 * Duplicate GPNF child entries for entries for all but the last entry (and first if there is only one entry).
			 *
			 * This order is confusing, but the reason why we do it is the child entries will get reassigned to the last
			 * parent entry created as we loop through this process. To better paint a picture of this, without this
			 * duplication logic, all of the child entries will be assigned to the last created entry in this loop.
			 */
			if (
				$quantity > 1
				&& $i < $quantity - 1
				&& class_exists( 'GPNF_Entry' )
				// @phpstan-ignore-next-line
				&& method_exists( 'GPNF_Entry', 'duplicate_children' )
			) {
				$gpnf_entry = new \GPNF_Entry( GFFormDisplay::$submission[ $form_id ]['lead'] );

				$gpnf_entry->duplicate_children();
			}

			$entry = GFFormDisplay::$submission[ $form_id ]['lead'];
			\GFAPI::update_entry( $entry );

			/**
			 * Action that runs when an entry is either added or edited.
			 *
			 * @param GFEntry $entry The entry that was added or edited.
			 * @param GFForm $product_form The product form.
			 * @param GSPCFeed $feed The product feed.
			 * @param int $product_id The product ID.
			 */
			do_action( 'gspc_processed_entry', $entry, $product_form, $feed, $product_id );
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() GF submission is valid.' );

		return $valid;
	}

	/**
	 * If a field is mapped to the WooCommerce quantity, then we need to set $_POST['quantity'] before WooCommerce
	 * starts processing things.
	 *
	 * @return void
	 */
	public function maybe_override_quantity() {
		if ( ! isset( $_REQUEST['add-to-cart'] ) || ! is_numeric( wp_unslash( $_REQUEST['add-to-cart'] ) ) ) {
			return;
		}

		$product_id = apply_filters( 'woocommerce_add_to_cart_product_id', absint( wp_unslash( $_REQUEST['add-to-cart'] ) ) );
		$product    = wc_get_product( $product_id );

		if ( ! $product ) {
			return;
		}

		$product_form = gspc_get_product_form( $product );
		$feed         = gspc_get_product_feed( $product );

		if ( ! $product_form || ! $feed ) {
			return;
		}

		/**
		 * If there is a field mapped to the quantity in this feed, we need to map its value to $_POST['quantity'].
		 */
		$field_map = gs_product_configurator()->get_field_map_fields( $feed, 'productFieldMap' );

		if ( isset( $field_map['quantity'] ) && \GFAPI::get_field( $product_form['id'], $field_map['quantity'] ) ) {
			$_POST['quantity']    = rgpost( 'input_' . str_replace( '.', '_', (string) $field_map['quantity'] ) );
			$_REQUEST['quantity'] = $_POST['quantity'];
		}
	}

	/**
	 * Deletes any submitted entries that made it through validation. This is needed if multiple quantities are added
	 * for a given product and multiple entries mode is enabled, but not all entries are valid.
	 *
	 * @param array<int> $entry_ids_to_preserve Entry IDs to preserve. Used when editing to prevent blowing away
	 *   existing entries.
	 *
	 * @return void
	 */
	public function delete_submitted_entries( $entry_ids_to_preserve = [] ) {
		if ( ! empty( $this->submitted_entries ) ) {
			foreach ( $this->submitted_entries as $submitted_entry ) {
				if ( ! empty( $entry_ids_to_preserve ) && in_array( $submitted_entry['entry']['id'], $entry_ids_to_preserve, false ) ) {
					gs_product_configurator()->log_debug( __METHOD__ . "(): Not deleting entry {$submitted_entry['entry']['id']}." );
					continue;
				}

				\GFAPI::delete_entry( (int) $submitted_entry['entry']['id'] );
			}
		}
	}

	/**
	 * Suppress the 'form_submission' event type for notifications when forms are submitted by adding an item to the cart.
	 *
	 * @param GFNotificationEmail $email An array containing information on how to send the email.
	 * @param string $message_format The message format: html or text.
	 * @param GFNotificationT $notification The current Notification object.
	 * @param GFEntry $entry The current Entry object.
	 *
	 * @return GFNotificationEmail
	 */
	public function suppress_form_submission_notifications( $email, $message_format, $notification, $entry ) {
		if ( $notification['event'] !== 'form_submission' ) {
			return $email;
		}

		gs_product_configurator()->log_debug( __METHOD__ . "(): Preventing 'form_submission' notification from sending due to the entry being created while adding an item to the cart." );

		$email['abort_email'] = true;

		return $email;
	}

	/**
	 * Add cart item data action. Fires before add to cart action and add cart item filter.
	 *
	 * @param non-empty-array<string, mixed> $cart_item_data Cart item meta data.
	 * @param int   $product_id     Product ID.
	 *
	 * @return non-empty-array<string, mixed>
	 */
	public function add_cart_item_data( $cart_item_data, $product_id ) {
		if ( empty( $_POST ) || empty( $product_id ) || empty( $this->submitted_entries ) ) {
			return $cart_item_data;
		}

		$form_id = $this->submitted_entries[0]['form_id'];

		/*
		 * Ensure that the attached form on product is the same as the form that was submitted.
		 * This improves compatibility in situations where multiple products may be added to the cart at once.
		 */
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return $cart_item_data;
		}

		$product_form = gspc_get_product_form( $product );

		if ( ! $product_form || $product_form['id'] !== $form_id ) {
			return $cart_item_data;
		}

		$entry_ids = [];

		foreach ( $this->submitted_entries as $submitted_entry ) {
			$entry_ids[] = $submitted_entry['entry']['id'];
		}

		$cart_item_data[ GS_Product_Configurator::ITEM_GF_FORM_ID ]   = $form_id;
		$cart_item_data[ GS_Product_Configurator::ITEM_GF_ENTRY_IDS ] = $entry_ids;

		if ( count( $entry_ids ) === 1 ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Added form ' . $form_id . ' and entry ' . $entry_ids[0] . ' to cart item data.' );
		} else {
			gs_product_configurator()->log_debug( __METHOD__ . '() Added form ' . $form_id . ' and entries ' . implode( ', ', $entry_ids ) . ' to cart item data.' );
		}

		return $cart_item_data;
	}

	/**
	 * Update the Add to Cart button if the product is a Gravity Forms product.
	 *
	 * @param string $text
	 * @param WC_Product $product
	 *
	 * @return string
	 */
	public function add_to_cart_text( $text, $product ) {
		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $text;
		}

		if ( ! gspc_get_product_form( $product ) ) {
			return $text;
		}

		// If the product's form is disabled, revert to text which should be something like "Read More."
		if ( gs_product_configurator()->wc_product_display->is_product_form_disabled( $product ) ) {
			return $text;
		}

		return __( 'Select options', 'gs-product-configurator' );
	}

	/**
	 * Signal to WooCommerce that a product cannot be added to the cart until options are selected.
	 *
	 * @param boolean $has_options
	 * @param WC_Product $product
	 *
	 * @return boolean
	 */
	public function has_options( $has_options, $product ) {
		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $has_options;
		}

		if ( ! gspc_get_product_form( $product ) ) {
			return $has_options;
		}

		return true;
	}

	/**
	 * If a product has a form, then we need to force the add to cart button to link to the product page as it will
	 * error out otherwise. This is needed for the new Products blocks.
	 *
	 * @see WC_Cart::disable_ajax_add_to_cart()
	 *
	 * @param string $url
	 * @param WC_Product $product
	 *
	 * @return string
	 */
	public function add_to_cart_url( $url, $product ) {
		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $url;
		}

		if ( gspc_get_product_form( $product ) ) {
			return $product->get_permalink();
		}

		return $url;
	}

	/**
	 * When using the Woocomerce Product (Beta) or Product Collection (Beta) blocks to list products, it's not possible
	 * to add products to the cart directly without filling out the form, so we need to disable this.
	 *
	 * It not only doesn't make sense practically, but it also causes an AJAX error if left enabled.
	 *
	 * @see WC_Cart::add_to_cart_url()
	 *
	 * @param bool $support
	 * @param string $feature
	 * @param WC_Product $product
	 *
	 * @return bool
	 */
	public function disable_ajax_add_to_cart( $support, $feature, $product ) {
		if ( gspc_should_skip_product_form_lookups( $product ) ) {
			return $support;
		}

		if ( $feature == 'ajax_add_to_cart' && gspc_get_product_form( $product ) ) {
			return false;
		}

		return $support;
	}

	/**
	 * Ensure that entry IDs in cart items point to valid entries. If not, remove the items from the cart.
	 *
	 * @return void
	 */
	public function check_cart_items() {
		$cart = WC()->cart->get_cart();

		foreach ( $cart as $cart_item_key => $values ) {
			$cart_item = WC_Cart_Item::from( $values );

			/**
			 * TODO DOCUMENT
			 */
			do_action( 'gspc_before_check_cart_item', $cart_item_key, $cart_item, $values );

			if ( $cart_item->get_entry_id() && ! $cart_item->all_entries_exist( 'In Cart' ) ) {
				// Entry no longer exists or no longer has "In Cart" status.
				gs_product_configurator()->log_debug( __METHOD__ . '() Removing cart item ' . $cart_item_key . ' because entry ' . $cart_item->get_entry_id() . ' no longer exists or no longer has "In Cart" status.' );

				WC()->cart->remove_cart_item( $values['key'] );
			}
		}
	}

	/**
	 * If a product's feed is set to create an entry per quantity, then we need to remove the quantity input as things
	 * get really complicated with validation. The best option for them to change the quantity is to edit the cart item.
	 *
	 * @param string $product_quantity
	 * @param string $cart_item_key
	 * @param WCCartItem $cart_item
	 *
	 * @return string
	 */
	public function maybe_remove_cart_quantity_input( $product_quantity, $cart_item_key, $cart_item ) {
		$gspc_cart_item = WC_Cart_Item::from( $cart_item );
		$feed           = $gspc_cart_item->get_feed();

		if ( ! $feed ) {
			return $product_quantity;
		}

		$entry_item_quantity_mode = gs_product_configurator()->get_entry_item_quantity_mode( $feed );

		$product_id   = $cart_item['product_id'];
		$quantity_num = isset( $cart_item['quantity'] ) ? $cart_item['quantity'] : 1;

		if ( apply_filters( 'gspc_create_multiple_entries_for_quantity', $entry_item_quantity_mode === 'entry_per_quantity', $product_id, $quantity_num ) ) {
			return (string) $quantity_num;
		}

		$product_quantity = apply_filters( 'gspc_cart_quantity_input', $product_quantity, $cart_item, $cart_item_key, $feed, $quantity_num );

		return $product_quantity;
	}
}
