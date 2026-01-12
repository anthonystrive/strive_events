<?php

namespace GS_Product_Configurator;
use GFCommon;
use GFFormsModel;

defined( 'ABSPATH' ) || die();

class WC_Cart_Item_Editing {

	/**
	 * @var array<int|string> List of entry IDs that have been processed so WC_Cart_Item_Editing::maybe_get_entry_id_to_edit()
	 *   can move onto the next entry ID to edit (passed in through gform_entry_id_pre_save_lead)
	 */
	public $processed_entries = [];

	public function __construct() {
		add_filter( 'woocommerce_cart_item_name', [ $this, 'add_edit_to_cart_item_name' ], 15, 3 );
		add_filter( 'woocommerce_cart_item_permalink', [ $this, 'cart_item_permalink' ], 15, 3 );
		add_action( 'woocommerce_add_to_cart', [ $this, 'redirect_to_cart_on_edit' ], 10, 6 );
		add_filter( 'woocommerce_product_single_add_to_cart_text', [ $this, 'show_edit_cart_item_text' ], 15, 2 );
		add_filter( 'woocommerce_add_to_cart_sold_individually_found_in_cart', [ $this, 'sold_individually_found_in_cart' ], 10, 5 );

		// Update entry ID to match the entry being edited.
		add_filter( 'gspc_product_form_markup', [ $this, 'edit_form_markup' ], 10, 2 );
		add_filter( 'gform_entry_id_pre_save_lead', [ $this, 'maybe_get_entry_id_to_edit' ], 15, 2 );
		add_action( 'gspc_processed_entry', [ $this, 'mark_entry_as_processed' ], 10, 4 );

		// GPLS compatibility (commmon for editing)
		add_filter( 'gpls_should_apply_rules', [ $this, 'should_apply_gpls_rules_on_display' ], 10, 2 );
		add_filter( 'gform_pre_validation', [ $this, 'bypass_gpls_rules_on_edit_submission' ], 10, 1 );

		// Prepare form for population
		add_filter( 'gspc_product_form_field_values', [ $this, 'edit_form_field_values' ], 10, 2 );
		add_action( 'gspc_pre_product_form', [ $this, 'cart_item_edit_pre_product_form' ] );
		add_action( 'gspc_post_product_form', [ $this, 'cart_item_edit_post_product_form' ] );
		add_filter( 'gpnf_submitted_entry_ids', [ $this, 'get_gpnf_child_entry_ids' ], 10, 3 );

		// Handle quantity
		add_filter( 'woocommerce_quantity_input_args', [ $this, 'cart_item_edit_maybe_populate_quantity'], 15, 2 );
		add_action( 'woocommerce_after_cart_item_quantity_update', [ $this, 'maybe_override_quantity' ], 10, 4 );
	}

	/**
	 * Adds filters/actions before GFForms::get_form() necessary for editing cart items.
	 *
	 * @return void
	 */
	public function cart_item_edit_pre_product_form() {
		add_filter( 'gform_pre_render', [ $this, 'prepare_form_for_edit_cart_item_population' ], 6 );
	}

	/**
	 * Removes any filters/actions that were added in cart_item_edit_pre_product_form.
	 *
	 * @return void
	 */

	public function cart_item_edit_post_product_form() {
		remove_filter( 'gform_pre_render', [ $this, 'prepare_form_for_edit_cart_item_population' ], 6 );
	}

	/**
	 * Adds necessary markup to forms when editing cart items.
	 *
	 * @param string $markup
	 * @param \WC_Product $product
	 *
	 * @return string
	 */
	public function edit_form_markup( $markup, $product ) {
		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited || $this->is_loading_cart_item_values( $product ) ) {
			return $markup;
		}

		// Add in the existing cart item key so we can nuke it later.
		$markup .= '<input type="hidden" name="gspc_existing_cart_item_key" value="' . $cart_item_being_edited->get_key() . '" />';

		return $markup;
	}

	/**
	 * Converts an entry to field values to populate the form for editing cart items.
	 *
	 * @param array<mixed> $field_values
	 * @param \WC_Product $product
	 *
	 * @return array<mixed>
	 */
	public function edit_form_field_values( $field_values, $product ) {
		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited ) {
			return $field_values;
		}

		$entry = $cart_item_being_edited->get_entry();

		if ( ! $entry ) {
			return $field_values;
		}

		return $this->prepare_entry_for_cart_item_edit_population( $entry );
	}

	/**
	 * Adds necessary query params to the product permalink to repopulate the form but it will be treated as a new item.
	 *
	 * @param string $permalink
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 *
	 * @return string
	 */
	public function cart_item_permalink( $permalink, $cart_item, $cart_item_key ) {
		$edit_permalink = $this->cart_item_edit_permalink( $permalink, $cart_item, $cart_item_key );

		if ( ! $edit_permalink ) {
			return $permalink;
		}

		return add_query_arg(
			[ 'new' => '1' ],
			$edit_permalink
		);
	}

	/**
	 * Adds text to the cart item name which includes an additional link to edit the cart item.
	 *
	 * @param string $cart_item_name
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 *
	 * @return string
	 */
	public function add_edit_to_cart_item_name( $cart_item_name, $cart_item, $cart_item_key ) {
		$_product          = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
		$product_permalink = apply_filters( 'woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink( $cart_item ) : '', $cart_item, $cart_item_key );

		$edit_permalink = $this->cart_item_edit_permalink( $product_permalink, $cart_item, $cart_item_key );

		// Skip adding edit button if it does not exist, or if the product visibility is hidden.
		if ( ! $edit_permalink || $_product->get_catalog_visibility() === 'hidden' ) {
			return $cart_item_name;
		}

		$cart_item_edit_link = sprintf( ' &ndash; <a href="%s" class="gspc-edit-cart-item">%s</a>', esc_url( $edit_permalink ), __( 'Edit', 'gs-product-configurator' ) );

		/**
		 * Filter the cart item edit link.
		 *
		 * @param string $cart_item_edit_link The cart item edit link.
		 * @param WCCartItem $cart_item The cart item object.
		 * @param string $cart_item_key The cart item key.
		 * @param string $product_permalink The original product permalink without the query params to edit.
		 *
		 * @since 1.0-beta-2.2
		 */
		$cart_item_edit_link = apply_filters( 'gspc_cart_item_edit_link', $cart_item_edit_link, $cart_item, $cart_item_key, $product_permalink );

		return $cart_item_name . $cart_item_edit_link;
	}

	/**
	 * Gets the link to a product page with a populated query param to repopulate the form
	 * and change the Add to Cart text.
	 *
	 * @param string $permalink
	 * @param WCCartItem $cart_item
	 * @param string $cart_item_key
	 *
	 * @return string|null
	 */
	public function cart_item_edit_permalink( $permalink, $cart_item, $cart_item_key ) {
		$gspc_cart_item = WC_Cart_Item::from( $cart_item );

		if ( ! $gspc_cart_item->get_entry_id() ) {
			return null;
		}

		$cart_item  = $gspc_cart_item->get();
		$product_id = $cart_item['product_id'];

		if ( ! $this->is_cart_item_editing_enabled( wc_get_product( $product_id ) ) ) {
			return null;
		}

		// Add the cart item key to the permalink prefixed with GSPC to allow editing.
		$permalink = add_query_arg( 'gspc_key', $cart_item_key, $permalink );

		// Remove the "new" query param if it exists.
		$permalink = remove_query_arg( 'new', $permalink );

		return $permalink;
	}

	/**
	 * @param string $cart_item_key
	 * @param int $product_id
	 * @param int $quantity
	 * @param int $variation_id
	 * @param mixed $variation
	 * @param WCCartItem $cart_item_data
	 *
	 * @return void
	 */
	public function redirect_to_cart_on_edit( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
		if ( ! $this->is_cart_item_editing_enabled( wc_get_product( $product_id ) ) ) {
			return;
		}

		// Look up existing cart item and get the entry ID from it.
		$existing_cart_item_key = rgpost( 'gspc_existing_cart_item_key' );

		if ( ! $existing_cart_item_key ) {
			return;
		}

		// Remove the existing cart item from the cart if the cart item key is different.
		if ( $existing_cart_item_key !== $cart_item_key ) {
			remove_action( 'woocommerce_cart_item_removed', [ gs_product_configurator()->entry_lifecycle, 'trash_cart_item_entry' ] );
			WC()->cart->remove_cart_item( $existing_cart_item_key );
			add_action( 'woocommerce_cart_item_removed', [ gs_product_configurator()->entry_lifecycle, 'trash_cart_item_entry' ] );
		}

		if ( ! rgpost( 'gform_ajax' ) ) {
			// We have to perform this action at a later time so the cart is updated before we redirect.
			add_action('woocommerce_cart_updated', function() {
				wp_safe_redirect( wc_get_cart_url() );
				exit;
			}, PHP_INT_MAX );
		}
	}

	/**
	 * Helper method to determine if cart item editing is enabled.
	 *
	 * @param \WC_Product|false|null $product
	 *
	 * @return boolean
	 */
	public function is_cart_item_editing_enabled( $product ) {
		if ( ! $product ) {
			return false;
		}

		/*
		 * Get the feed settings to determine if the Entry Quantity Mode is Entry Per Quantity. If so, cart item
		 * editing is not allowed due to the complexities concerning updating all of the various entries including
		 * all of the GPNF child entries and so on.
		 */
		$feed = gspc_get_product_feed( $product );

		if ( ! $feed ) {
			return false;
		}

		$entry_item_quantity_mode = gs_product_configurator()->get_entry_item_quantity_mode( $feed );

		/**
		 * Filter whether cart item editing is enabled.
		 *
		 * @param boolean $enabled
		 * @param \WC_Product|false|null $product
		 */
		$enabled = apply_filters( 'gspc_cart_item_editing_enabled', true, $product );

		// Force cart item editing to be disabled no matter what the filter returns if the mode is entry per quantity.
		if ( $entry_item_quantity_mode === 'entry_per_quantity' ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * @param string $text
	 * @param \WC_Product $product
	 *
	 * @return string
	 */
	public function show_edit_cart_item_text( $text, $product ) {
		if ( ! $this->get_cart_item_being_edited( $product ) || $this->is_loading_cart_item_values( $product ) ) {
			return $text;
		}

		$edit_text = __( 'Update cart', 'gs-product-configurator' );

		/**
		 * Filter the edit cart item text.
		 *
		 * @param string $edit_text
		 * @param \WC_Product $product
		 */
		return apply_filters( 'gspc_edit_cart_item_text', $edit_text, $product );
	}

	/**
	 * If we're editing a cart item, return false here if item is marked "sold individually" to suppress
	 * item already in the cart error.
	 *
	 * @param bool $found
	 * @param int $product_id
	 * @param int $variation_id
	 * @param WCCartItem $cart_item_data
	 * @param int $cart_id
	 *
	 * @return bool
	 */
	public function sold_individually_found_in_cart( $found, $product_id, $variation_id, $cart_item_data, $cart_id ) {
		$cart_item_key = WC()->cart->find_product_in_cart( $cart_id );
		if ( rgget( 'gspc_key' ) === $cart_item_key ) {
			return false;
		}

		return $found;
	}

	/**
	 * Gets cart item being edited or returns false if not being edited (or not allowed).
	 *
	 * @param \WC_Product $product
	 * @param string|null $cart_item_key
	 *
	 * @return false|WC_Cart_Item Either false or the cart item (GSPC flavored).
	 */
	public function get_cart_item_being_edited( $product, $cart_item_key = null ) {
		if ( ! $cart_item_key ) {
			$cart_item_key = rgget( 'gspc_key' );
		}

		if ( ! $cart_item_key ) {
			return false;
		}

		/** @var string */
		$cart_item_key  = wc_clean( $cart_item_key );
		$gspc_cart_item = WC_Cart_Item::from_cart_item_key( $cart_item_key );

		if ( ! $gspc_cart_item || ! $gspc_cart_item->get_entry_id() ) {
			return false;
		}

		if ( ! $this->is_cart_item_editing_enabled( $product ) ) {
			return false;
		}

		return $gspc_cart_item;
	}

	/**
	 * Checks if a cart item is being loaded into the form but is not being
	 * edited (e.g. adding a new item and modifying it).
	 *
	 * @param \WC_Product $product
	 *
	 * @return boolean
	 */
	public function is_loading_cart_item_values( $product ) {
		if ( ! $this->get_cart_item_being_edited( $product ) ) {
			return false;
		}

		return ! ! rgget( 'new' );
	}

	/**
	 * Set allowsPrepopulate on fields so we can fill in the field's with their values from the desired entry.
	 *
	 * @param GFForm $form The current form.
	 *
	 * @return GFForm
	 */
	public function prepare_form_for_edit_cart_item_population( $form ) {
		global $product;

		if ( ! $product ) {
			return $form;
		}

		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited ) {
			return $form;
		}

		foreach ( $form['fields'] as &$field ) {

			$field['allowsPrepopulate'] = true;

			if ( is_array( $field['inputs'] ) ) {
				$inputs = $field['inputs'];
				foreach ( $inputs as &$input ) {
					$input['name'] = (string) $input['id'];
				}
				$field['inputs'] = $inputs;
			}

			$field['inputName'] = $field['id'];

		}

		return $form;
	}

	/**
	 * @param \GF_Field $field
	 * @param GFEntry $entry
	 *
	 * @return mixed
	 */
	public function get_field_values_from_entry( $field, $entry ) {
		$values = [];

		foreach ( $entry as $input_id => $value ) {
			$fid = intval( $input_id );
			if ( $fid === (int) $field['id'] ) { // @phpstan-ignore-line
				$values[] = $value;
			}
		}

		return count( $values ) <= 1 ? $values[0] : $values;
	}

	/**
	 * Prepare individual values for population into the form for editing.
	 *
	 * @see \GP_Nested_Forms::prepare_entry_for_population
	 *
	 * @param GFEntry $entry Entry being prepared for population.
	 *
	 * @return array<mixed> The field values prepared for population.
	 */
	public function prepare_entry_for_cart_item_edit_population( $entry ) {

		/** @var GFForm $form */
		$form = GFFormsModel::get_form_meta( (int) $entry['form_id'] );

		foreach ( $form['fields'] as $field ) {

			switch ( GFFormsModel::get_input_type( $field ) ) {

				case 'checkbox':
					$values = $this->get_field_values_from_entry( $field, $entry ); // @phpstan-ignore-line

					// Ensure single value checkbox field are still stored as Arrays.
					if ( is_string( $values ) ) {
						$values = [ $values ];
					}

					$entry[ $field['id'] ] = $values;
					break;

				case 'list':
					$value       = maybe_unserialize( rgar( $entry, $field->id ) ); // @phpstan-ignore-line
					$list_values = [];

					if ( is_array( $value ) ) {
						foreach ( $value as $vals ) {
							if ( is_array( $vals ) ) {
								// Escape commas so the value is not split into multiple inputs.
								$vals = implode( '|', array_map( function( $value ) {
									$value = str_replace( ',', '&#44;', $value );
									return $value;
								}, $vals ) );
							}
							array_push( $list_values, $vals );
						}
						$entry[ $field->id ] = implode( ',', $list_values );
					}

					break;

				case 'number':
					// @phpstan-ignore-next-line
					$value         = rgar( $entry, $field->id );
					$number_format = rgar( $field, 'numberFormat' );

					/*
					 * Ensure that number is correctly formatted when loaded into the form. By default, the saved value
					 * will always come through with periods for the decimal place and commas for thousand separator.
					 *
					 * Without this when using comma-period (e.g. Euro) format, conditional logic will reload the
					 * default value and can cause the number to be drastically changed.
					 */
					$entry[ $field['id'] ] = GFCommon::format_number( $value, $number_format );
					break;

				case 'multiselect':
					// @phpstan-ignore-next-line
					$value                 = GFCommon::maybe_decode_json( rgar( $entry, $field->id ) );
					$entry[ $field['id'] ] = $value;
					break;

				case 'fileupload':
					$is_multiple = $field->multipleFiles;

					// @phpstan-ignore-next-line
					$value  = rgar( $entry, $field->id );
					$return = [];

					if ( $is_multiple ) {
						// @phpstan-ignore-next-line
						$files = GFCommon::maybe_decode_json( $value );
					} else {
						$files = [ $value ];
					}

					if ( is_array( $files ) ) {
						foreach ( $files as $file ) {

							$path_info = pathinfo( $file );

							// Check if file has been "deleted" via form UI.
							$upload_files = GFCommon::maybe_decode_json( rgpost( 'gform_uploaded_files' ) );

							// @phpstan-ignore-next-line
							$input_name = "input_{$field->id}";

							if ( is_array( $upload_files ) && array_key_exists( $input_name, $upload_files ) && ! $upload_files[ $input_name ] ) {
								continue;
							}

							if ( $is_multiple ) {
								$return[] = [
									'uploaded_filename' => $path_info['basename'],
								];
							} else {
								$return[] = $path_info['basename'];
							}
						}
					}

					// if $uploaded_files array is not set for this form at all, init as array
					if ( ! isset( GFFormsModel::$uploaded_files[ $form['id'] ] ) ) {
						GFFormsModel::$uploaded_files[ $form['id'] ] = [];
					}

					// check if this field's key has been set in the $uploaded_files array, if not add this file (otherwise, a new image may have been uploaded so don't overwrite)
					// @phpstan-ignore-next-line
					if ( ! isset( GFFormsModel::$uploaded_files[ $form['id'] ][ "input_{$field->id}" ] ) ) {
						// @phpstan-ignore-next-line
						GFFormsModel::$uploaded_files[ $form['id'] ][ "input_{$field->id}" ] = $is_multiple ? $return : reset( $return );
					}
			}

			switch ( $field->type ) {
				case 'post_category':
					// @phpstan-ignore-next-line
					$value = rgar( $entry, $field->id );

					if ( ! empty( $value ) && is_string( $value ) ) {
						$categories = [];

						foreach ( explode( ',', $value ) as $cat_string ) {
							$categories[] = GFCommon::format_post_category( $cat_string, true );
						}

						$entry[ $field['id'] ] = $field->get_input_type() === 'multiselect' ? $categories : implode( ',', $categories );
					}
					break;
			}
		}

		return $entry;
	}

	/**
	 * Update the ID that Gravity Forms is saving to match the entry being edited so Gravity Forms doesn't create a new entry
	 * if we're editing an existing cart item.
	 *
	 * @param int $entry_id
	 * @param GFForm $form
	 *
	 * @return int
	 */
	public function maybe_get_entry_id_to_edit( $entry_id, $form ) {
		// Look up existing cart item and get the entry ID from it.
		$cart_item_key = rgpost( 'gspc_existing_cart_item_key' );

		if ( ! $cart_item_key ) {
			return $entry_id;
		}

		$cart_item = WC_Cart_Item::from_cart_item_key( $cart_item_key );

		if ( ! $cart_item || ! $cart_item->get_entry_id() ) {
			return $entry_id;
		}

		$cart_item_entry_ids = $cart_item->get_entry_ids();

		/*
		 * Remove any extra entries if the quantity was decreased.
		 */
		$quantity = (int) rgpost( 'quantity' );

		if ( count( $cart_item_entry_ids ) > $quantity ) {
			$cart_item_entry_ids_to_delete = array_slice( $cart_item_entry_ids, $quantity );

			foreach ( $cart_item_entry_ids_to_delete as $cart_item_entry_id_to_delete ) {
				gs_product_configurator()->log_debug( __METHOD__ . '() Deleting entry no longer needed due to quantity change. ' . $cart_item_entry_id_to_delete );
				GFFormsModel::delete_entry( $cart_item_entry_id_to_delete );
			}

			$cart_item_entry_ids = array_slice( $cart_item_entry_ids, 0, $quantity );
		}

		/*
		 * Loop through the entry IDs on this cart item and tell GF to update them. Once we've looped through them and
		 * there happen to be more entry IDs, just return out.
		 */
		foreach ( $cart_item_entry_ids as $cart_item_entry_id ) {
			if ( in_array( $cart_item_entry_id, $this->processed_entries, true ) ) {
				continue;
			}

			return $cart_item_entry_id;
		}

		return $entry_id;
	}

	/**
	 * Mark the entry as processed so we can move onto the next ID in WC_Cart_Item_Editing::maybe_get_entry_id_to_edit()
	 *
	 * @param GFEntry $entry
	 * @param GFForm $product_form
	 * @param GSPCFeed $feed
	 * @param int $product_id
	 *
	 * @return void
	 */
	public function mark_entry_as_processed( $entry, $product_form, $feed, $product_id ) {
		$this->processed_entries[] = $entry['id'];
	}

	/**
	 * Update the quantity input value to match the cart item if we're editing a product.
	 *
	 * @param array<mixed> $args
	 * @param \WC_Product $product
	 *
	 * @return array<mixed>
	 */
	public function cart_item_edit_maybe_populate_quantity( $args, $product ) {
		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited ) {
			return $args;
		}

		$cart_item = $cart_item_being_edited->get();
		$quantity  = rgar( $cart_item, 'quantity' );

		$args['input_value'] = $quantity ? $quantity : 1;

		return $args;
	}

	/**
	 * Override the quantity when editing a cart item as editing a cart item (if the hash does not change, which
	 * happens in Entry Per Line Item mode or if the quantity does not change) will increment the quantity by the
	 * selected amount by default.
	 *
	 * @param string $cart_item_key
	 * @param int $quantity
	 * @param int $old_quantity
	 * @param \WC_Cart $cart
	 *
	 * @return void
	 */
	public function maybe_override_quantity( $cart_item_key, $quantity, $old_quantity, $cart ) {
		// Get the product from the cart item key
		$cart_item = $cart->get_cart_item( $cart_item_key );
		$product   = $cart_item['data'];

		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited ) {
			return;
		}

		// Instead of incrementing quantity when editing, we want to set the quantity to the new value.
		$cart->cart_contents[ $cart_item_key ]['quantity'] = rgpost( 'quantity' );
	}

	/**
	 * If we're editing a cart item, never evaluate rules on the initial load of the form. Note, this works in tandem
	 * with bypass_gpls_rules_on_edit_submission which will enable/disable evaluation depending on if an entry is being edited
	 * or added.
	 *
	 * @param boolean $should_apply
	 * @param int $form_id
	 *
	 * @return boolean
	 */
	public function should_apply_gpls_rules_on_display( $should_apply, $form_id ) {
		global $product;

		if ( ! empty( $_POST ) ) {
			return $should_apply;
		}

		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited ) {
			return $should_apply;
		}

		return false;
	}

	/**
	 * Handles bypassing GPLS rules during edit submission. Works in tandem with should_apply_gpls_rules_on_display().
	 *
	 * @param GFForm $form
	 *
	 * @return GFForm
	 */
	public function bypass_gpls_rules_on_edit_submission( $form ) {
		remove_filter( 'gpls_should_apply_rules', '__return_false', 556 ); // Always remove filter unless needed.

		// Look up existing cart item and get the entry ID from it.
		$cart_item_key = rgpost( 'gspc_existing_cart_item_key' );

		if ( ! $cart_item_key ) {
			return $form;
		}

		$cart_item = WC_Cart_Item::from_cart_item_key( $cart_item_key );

		if ( ! $cart_item || ! $cart_item->get_entry_id() ) {
			return $form;
		}

		$cart_item_entry_ids = $cart_item->get_entry_ids();

		$entry_id_to_edit = $this->maybe_get_entry_id_to_edit( -1, $form );

		if ( $entry_id_to_edit == -1 || ! in_array( $entry_id_to_edit, $cart_item_entry_ids, false ) ) {
			return $form;
		}

		/**
		 * If the entry ID we're currently editing is in the cart item entry IDs, we're editing an existing cart item
		 * and need to allow editing.
		 */
		add_filter( 'gpls_should_apply_rules', '__return_false', 556 ); // Arbitrary priority so we can remove it later

		return $form;
	}

	/**
	 * Filter the child entry IDs for the current parent entry if it's being edited.
	 *
	 * @param number[] $entry_ids The child entry IDs being filtered.
	 * @param GFForm $form The current form having its entries displayed.
	 * @param \GF_Field $field The current Nested Form field.
	 *
	 * @return false|number[] The child entries to display.
	 */
	public function get_gpnf_child_entry_ids( $entry_ids, $form, $field ) {
		global $product;

		if ( ! function_exists( 'gp_nested_forms' ) ) {
			return $entry_ids;
		}

		$cart_item_being_edited = $this->get_cart_item_being_edited( $product );

		if ( ! $cart_item_being_edited ) {
			return $entry_ids;
		}

		$parent_entry = $cart_item_being_edited->get_entry();

		if ( $parent_entry && empty( $entry_ids ) && rgar( $parent_entry, 'id' ) ) {
			if ( (int) $parent_entry['form_id'] === (int) $form['id'] ) {
				$field_value = gp_nested_forms()->get_field_value( $form, $parent_entry, $field->id );

				return gp_nested_forms()->get_child_entry_ids_from_value( $field_value );
			}
		}

		return $entry_ids;
	}
}
