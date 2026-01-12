<?php
namespace GS_Product_Configurator\Traits;

use \GFCommon;
use \RGFormsModel;
use \GFFormsModel;

defined( 'ABSPATH' ) || die();

/**
 * Trait to be used with WC_Object_Wrapper to add methods for retrieving the attached Gravity Forms entry data as
 * "addons"
 */
trait Has_Addons {
	use Has_Feed;

	/**
	 * Gets the item addons from the attached entry.
	 *
	 * @param bool $all Whether to return all addons or only the ones configured to be
	 *   displayed via the feed settings.
	 * @param string $format The format to fetch field entry values as. Valid options are 'entry-detail' and 'export'.
	 *   Entry detail can contain HTML. Defaults to 'entry-detail'.
	 *
	 * @return GSPCAddons
	 */
	public function get_addons( $all = true, $format = 'entry-detail' ) {
		/**
		 * Runtime cache.
		 *
		 * @var array<string, GSPCAddons> $addons_cache
		 */
		static $addons_cache = [];

		$cache_key = $this->cache_key() ? $this->cache_key() . '-all-' . $all . '-format-' . $format : null;

		if ( $cache_key && isset( $addons_cache[ $cache_key ] ) ) {
			return $addons_cache[ $cache_key ];
		}

		$form  = $this->get_form();
		$entry = $this->get_entry();
		$feed  = $this->get_feed();

		/** @var GSPCAddons $addons */
		$addons = [];

		if ( $form === null || $entry === null || $feed === null ) {
			return $addons;
		}

		// Inform GPNF to use the simple details template. Fairly arbitrary priority so we can remove it later.
		add_filter( 'gpnf_should_use_simple_details_template', '__return_true', 54 );

		// Handle non-product fields.
		/** @var \GF_Field $field */
		foreach ( $form['fields'] as $field ) {
			/** @var string $field_type */
			$field_type = $field->type;

			// Coupon fields are rendered as product line items instead.
			if ( $field_type === 'coupon' ) {
				continue;
			}

			// Check if the field should be displayed.
			if ( ! $this->should_display_addon( $field, $feed, $entry, $all ) ) {
				continue;
			}

			// Product fields are handled separately, skip them here. Unless the form has pagination enabled, in which case we want to include the product field at it's original position.
			if ( GFCommon::is_product_field( $field_type ) && ( ! rgar( $form, 'pagination' ) || $field_type !== 'product' ) ) {
				continue;
			}

			$value = RGFormsModel::get_lead_field_value( $entry, $field );

			if (
			( is_string( $value ) && rgblank( $value ) )
			|| ( is_array( $value ) && empty( $value ) ) || ( $value === '[]' )
			) {
				continue;
			}

			// If the field is a checkbox and all the checkboxes are unchecked, skip it.
			if ( $field_type === 'checkbox' && is_array( $value ) ) {
				// Instead of a simple array_filter, we need to use rgblank which does a better job handling '0' values.
				$filtered_values = array_filter( $value, function( $value ) {
					return ! rgblank( $value );
				} );

				if ( empty( $filtered_values ) ) {
					continue;
				}
			}

			/** @var int $field_id */
			$field_id = $field->id;

			if ( $format === 'export' ) {
				/** @var string $display_value */
				$display_value = $field->get_value_export( $entry );
			} else {
				/** @var string $display_value */
				/** @phpstan-ignore-next-line */
				$display_value = $field->get_value_entry_detail( $value );
			}

			/**
			 * Filter the display value for an addon. Useful for changing the format of dates and more.
			 *
			 * @param string $display_value The display value for the addon.
			 * @param \GF_Field $field The current field.
			 * @param GFEntry $entry The current entry.
			 * @param GFForm $form The current form.
			 * @param string $format The display value format.
			 *
			 * @since 1.0-beta-2.12  Added the `format` argument.
			 * @since 1.0-beta-1
			 */
			$display_value = apply_filters( 'gspc_addon_display_value', $display_value, $field, $entry, $form, $format );

			$addons[ (string) $field_id ] = [
				'field_id' => $field_id,
				'name'     => $field->get_field_label( true, '' ),
				'value'    => $display_value,
			];

			// gAppointments price compatibility
			if ( $field_type === 'appointment_cost' ) {
				$addons[ (string) $field_id ]['price']      = GFCommon::to_number( $value );
				$addons[ (string) $field_id ]['price_type'] = 'flat_fee';
			}
		}

		// Remove previously added filter for GPNF.
		remove_filter( 'gpnf_should_use_simple_details_template', '__return_true', 54 );

		// Handle product fields.
		/** @var GFProductFields $products */
		$products = GFCommon::get_product_fields( $form, $entry );

		if ( ! empty( $products['products'] ) ) {
			foreach ( $products['products'] as $product_field_id => $product ) {
				// Check if this is a coupon (added by Gravity Forms Coupons addon)
				// Coupons use a special key format: "{field_id}|{coupon_code}" and have an 'isCoupon' flag
				$is_coupon = isset( $product['isCoupon'] ) && $product['isCoupon'];

				if ( $is_coupon ) {
					$coupon_addon = \gs_product_configurator()->compatibility_gf_coupons->maybe_get_coupon_addon(
						$product_field_id,
						$product,
						$form,
						$entry,
						function( $coupon_field ) use ( $feed, $entry, $all ) {
							return $this->should_display_addon( $coupon_field, $feed, $entry, $all );
						},
						$format
					);
					if ( $coupon_addon ) {
						/**
						 * Filter the coupon addon output. Receives the formatted addon array for customization.
						 *
						 * @param array|null $coupon_addon     The default coupon addon array.
						 * @param string     $product_field_id The product field ID (e.g., "5|SAVE10").
						 * @param array      $product          The product data from product_info.
						 * @param array      $form             The form object.
						 * @param array      $entry            The entry data.
						 * @param string     $format           Requested display format.
						 *
						 * @since 1.0-beta-2.46
						 */
						$coupon_addon = apply_filters( 'gspc_coupon_addon', $coupon_addon, $product_field_id, $product, $form, $entry, $format );

						if ( $coupon_addon ) {
							$addons[ (string) $product_field_id ] = $coupon_addon;
						}

						continue;
					}

					if ( $coupon_addon === false ) {
						continue;
					}
				}

				$product_field = GFFormsModel::get_field( $form, $product_field_id );

				if ( ! $product_field ) {
					continue;
				}

				// Skip total fields
				if ( $product_field->type === 'total' ) {
					continue;
				}

				/**
				 * Check if the field should be displayed. Note, because product fields are handled different and can
				 * impact options, we don't use `continue` here.
				 */
				if ( $this->should_display_addon( $product_field, $feed, $entry, $all ) ) {
					$product_label = $product_field->get_field_label( true, '' );

					$price           = GFCommon::to_number( $product['price'] );
					$formatted_price = $format !== 'export' ? wc_price( $price ) : $price;

					/**
					 * Filter whether the addon price should be displayed in the cart and order details.
					 *
					 * @param boolean $show_price Whether the addon price should be displayed.
					 * @param \GF_Field_Product $product_field The product field.
					 * @param GFEntry $entry The current entry.
					 * @param GFForm $form The current form.
					 *
					 * @since 1.0-beta-1.5
					 */
					$show_price = gf_apply_filters( [ 'gspc_show_addon_price', $form['id'], $product_field->id ], true, $product_field, $entry, $form, $feed );

					if ( $show_price ) {
						if ( $product['name'] !== $product_label ) {
							// Handle products with choices
							$value = $product['name'] . ' (' . $formatted_price . ')';
						} else {
							// Handle single products
							$value = $formatted_price;
						}
					} elseif ( $product['name'] !== $product_label ) {
						$value = $product['name'];
					} else {
						$value = '';
					}

					/**
					 * Filter whether the addon quantity should be displayed in the cart and order details.
					 *
					 * @param boolean $show_quantity Whether the addon quantity should be displayed.
					 * @param \GF_Field_Product $product_field The product field.
					 * @param GFEntry $entry The current entry.
					 * @param GFForm $form The current form.
					 *
					 * @since 1.0-beta-1.5
					 */
					$show_quantity = gf_apply_filters( [ 'gspc_show_addon_quantity', $form['id'], $product_field->id ], true, $product_field, $entry, $form, $feed );

					if ( $product['quantity'] > 1 && $show_quantity ) {
						$value .= ' &times; ' . $product['quantity'];
					}

					$addons[ (string) $product_field_id ] = [
						'field_id'   => $product_field_id,
						'name'       => $product_label,
						'value'      => $value,
						'price'      => $price * $product['quantity'],
						'price_type' => 'flat_fee',
						'quantity'   => $product['quantity'],
					];
				}

				if ( ! empty( $product['options'] ) ) {
					/** @var GFProductFieldsOption $option */
					foreach ( $product['options'] as $option ) {
						$option_field = \GFAPI::get_field( $form, (int) $option['id'] );

						if ( ! $option_field ) {
							continue;
						}

						// Check if the field should be displayed.
						if ( ! $this->should_display_addon( $option_field, $feed, $entry, $all ) ) {
							continue;
						}

						$show_price    = gf_apply_filters( [ 'gspc_show_addon_price', $form['id'], $option_field->id ], true, $option_field, $entry, $form, $feed );
						$show_quantity = gf_apply_filters( [ 'gspc_show_addon_quantity', $form['id'], $option_field->id ], true, $option_field, $entry, $form, $feed );

						$option['option_name'] = apply_filters( 'gspc_addon_display_value', $option['option_name'], $option_field, $entry, $form, $format );

						if ( $show_price ) {
							$option_price = $format !== 'export' ? wc_price( (float) $option['price'] ) : $option['price'];
							$option_value = $option['option_name'] . ' (' . $option_price . ')';
						} else {
							$option_value = $option['option_name'];
						}

						if ( $product['quantity'] > 1 && $show_quantity ) {
							$option_value .= ' &times; ' . $product['quantity'];
						}

						// If the option already exists, append the new value.
						if ( isset( $addons[ (string) $option['id'] ] ) ) {
							$addons[ (string) $option['id'] ]['value'] .= '<br />' . $option_value;

							/** @phpstan-ignore-next-line */
							$addons[ (string) $option['id'] ]['price'] += ( (float) $option['price'] * (int) $product['quantity'] );
							continue;
						}

						// Conditionally hidden options should not get added.
						$field = GFFormsModel::get_field( $form, absint( $option['id'] ) );
						if ( $field && ! GFFormsModel::is_field_hidden( $form, $field, [], $entry ) ) {
							$addons[ (string) $option['id'] ] = [
								'field_id'   => (int) $option['id'],
								'name'       => $option['field_label'],
								'value'      => $option_value,
								'price'      => ( (float) $option['price'] * (int) $product['quantity'] ),
								'price_type' => 'flat_fee',
								'quantity'   => $product['quantity'],
							];
						}
					}
				}
			}
		}

		// Sort the addons by the original field order of the form.
		$field_id_order = wp_list_pluck( $form['fields'], 'id' );

		/**
		 * @param int $field_id_a
		 * @param int $field_id_b
		 */
		uksort( $addons, function ( $field_id_a, $field_id_b ) use ( $field_id_order ) {
			return (int) ( array_search( $field_id_a, $field_id_order ) > array_search( $field_id_b, $field_id_order ) );
		} );

		/**
		 * Filter the addons for the current cart item.
		 *
		 * @param GSPCAddons $addons The addons for the current cart item.
		 * @param WCCartItem $object The current cart item.
		 * @param GFForm     $form   The current form.
		 * @param GFEntry    $entry  The current entry.
		 *
		 * @since 1.0-beta-1
		 */
		$addons = gf_apply_filters( [ 'gspc_addons', $form['id'] ], $addons, $this->_object, $form, $entry );

		// Cache for later (runtime only)
		$addons_cache[ $cache_key ] = $addons;

		/** @var GSPCAddons */
		return $addons;
	}

	/**
	 * Determine if an addon should be displayed given the feed settings.
	 *
	 * @param \GF_Field $field The field to check.
	 * @param GSPCFeed   $feed  The feed settings.
	 * @param GFEntry $entry The current entry.
	 * @param boolean $all  If all fields should be displayed.
	 *
	 * @return boolean
	 */
	public function should_display_addon( $field, $feed, $entry, $all = true ) {
		if ( $all ) {
			return true;
		}

		/**
		 * @var mixed[] $feed_meta
		 */
		$feed_meta = rgar( $feed, 'meta' );

		if ( ! is_array( $feed_meta ) ) {
			return true;
		}

		// If item_meta_display is not set to default, these changes won't have any effect so return out.
		if ( rgar( $feed_meta, 'item_meta_display', 'default' ) !== 'default' ) {
			return true;
		}

		/**
		 * @var string $mode
		 */
		$mode = rgar( $feed_meta, 'item_meta_display_default_fields_mode', 'all' );

		// Include all fields
		if ( $mode === 'all' ) {
			return true;
		}

		/**
		 * @var string[] $fields
		 */
		$fields = rgar( $feed_meta, 'item_meta_display_default_fields' );

		if ( ! is_array( $fields ) ) {
			return true;
		}

		if ( $mode === 'include' ) {
			// Include all fields except the selected
			if ( in_array( $field->id, $fields, false ) ) {
				return false;
			}
		} elseif ( $mode === 'exclude' ) {
			// Exclude all fields except the selected
			if ( ! in_array( $field->id, $fields, false ) ) {
				return false;
			}
		}

		return true;
	}
}
