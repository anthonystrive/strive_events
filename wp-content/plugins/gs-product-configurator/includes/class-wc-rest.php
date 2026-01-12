<?php

namespace GS_Product_Configurator;

defined( 'ABSPATH' ) || die();

/**
 * Class to extend WooCommerce REST API.
 */
class WC_REST {

	/**
	 * Holds the product form IDs to update after the product is saved.
	 *
	 * @var int|null
	 */
	protected $product_form_id_to_save;

	public function __construct() {
		add_filter( 'woocommerce_rest_product_schema', [ $this, 'add_gspc_product_form_id_to_schema' ] );
		add_filter( 'woocommerce_rest_prepare_product_object', [ $this, 'prepare_rest_object' ], 10, 3 );

		add_filter( 'woocommerce_rest_pre_insert_product_object', [ $this, 'queue_product_form_id_update' ], 10, 3 );
		add_action( 'woocommerce_after_product_object_save', [ $this, 'after_product_save' ], 10, 2 );

		add_filter( 'woocommerce_rest_prepare_shop_order_object', [ $this, 'add_addons_to_order_items' ], 10, 3 );
	}

	/**
	 * Adds the gspc_product_form_id to the WC REST API product schema.
	 *
	 * @param mixed[] $properties
	 *
	 * @return mixed[]
	 */
	public function add_gspc_product_form_id_to_schema( $properties ) {
		$properties['gspc_product_form_id'] = [
			'description' => __( 'Gravity Form ID to attach to the product.', 'gs-product-configurator' ),
			'type'        => 'integer',
			'context'     => [ 'view', 'edit' ],
		];

		return $properties;
	}

	/**
	 * Getter for WC_Product to get the attached product in the 'view' context.
	 *
	 * @see \WC_Data::get_prop()
	 *
	 * @param mixed $value
	 * @param \WC_Product $object
	 *
	 * @return int|null
	 */
	public function get_gspc_product_form_id( $value, $object ) {
		return gs_product_configurator()->product_form_lookup->get_form_id( $object );
	}

	/**
	 * Merges in the gspc_product_form_id in the REST API response for products.
	 *
	 * @param \WP_REST_Response $response
	 * @param \WP_Post $post
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	public function prepare_rest_object( $response, $post, $request ) {
		$product = wc_get_product( $post );

		if ( ! $product ) {
			return $response;
		}

		if ( ! is_array( $response->data ) ) {
			return $response;
		}

		$response->set_data( array_merge(
			$response->data,
			[
				'gspc_product_form_id' => gs_product_configurator()->product_form_lookup->get_form_id( $product ),
			]
		) );

		return $response;
	}

	/**
	 * Handles setting a class variable to signal that the product form ID should be updated after the product is
	 * saved.
	 *
	 * We use a class variable here as set_prop() on \WC_Product is protected and it's not worth trying to do
	 * something more complicated here such as using metadata and then stripping it off before saving.
	 *
	 * @param \WC_Product         $product  Object object.
	 * @param \WP_REST_Request $request  Request object.
	 * @param bool            $creating If is creating a new object.
	 *
	 * @return \WC_Product
	 */
	public function queue_product_form_id_update( $product, $request, $creating ) {
		$product_form_id = rgar( $request, 'gspc_product_form_id' );

		if ( $product_form_id === null || ! is_numeric( $product_form_id ) ) {
			return $product;
		}

		$this->product_form_id_to_save = (int) $product_form_id;

		return $product;
	}

	/**
	 * Handles attaching a form to a product. It can also detach products if the product form ID is set to any empty
	 * value outside of null (e.g. false, 0, '').
	 *
	 * @param \WC_Product          $product The product being saved.
	 * @param \WC_Data_Store_WP $data_store The data store persisting the data.
	 *
	 * @return void
	 */
	public function after_product_save( $product, $data_store ) {
		if ( empty( $this->product_form_id_to_save ) ) {
			return;
		}

		gs_product_configurator()->wc_admin->update_product_form_attachment( $product, $this->product_form_id_to_save );
		$this->product_form_id_to_save = null;
	}

	/**
	 * Adds the temporary add-ons generated from entries to the order items in the REST API response.
	 *
	 * @param \WP_REST_Response $response The response object.
	 * @param \WC_Data          $object   Object data.
	 * @param \WP_REST_Request  $request  Request object.
	 *
	 * @return \WP_REST_Response
	 */
	public function add_addons_to_order_items( $response, $object, $request ) {
		if ( ! is_a( $object, 'WC_Order' ) ) {
			return $response;
		}

		/** @var non-empty-array<string, mixed> $response_data */
		$response_data = $response->get_data();

		if ( ! isset( $response_data['line_items'] ) || ! is_array( $response_data['line_items'] ) ) {
			return $response;
		}

		/** @var (non-empty-array<string, mixed> & array{
		 *      id: int,
		 *      meta_data: array<string, mixed>[],
		 * })[] $order_items */
		$order_items = $response_data['line_items'];

		foreach ( $order_items as &$item ) {
			// Get the WC_Order_Item from the array
			$order_item = new \WC_Order_Item_Product( $item['id'] );

			// Wrap the item with \GS_Product_Configurator\WC_Order_Item and see if there are add-ons.
			$gspc_item = WC_Order_Item::from( $order_item );

			/** @var GSPCAddons */
			$addons = $gspc_item->get_addons( true, 'export' );

			if ( empty( $addons ) ) {
				continue;
			}

			// Add meta data to the item for each add-on.
			foreach ( $addons as $addon ) {
				/**
				 * Filter individual addon order item meta data for line items.
				 *
				 * @param array<string, string> $meta_data The meta data to add to the line items.
				 * @param WC_Order_Item $order_item Order item.
				 * @param array $addon The addon order item meta data.
				 *
				 * @since 1.0-beta-2.15
				 */
				$meta_data = apply_filters(
					'gspc_rest_order_item_meta',
					[
						'key'           => $addon['name'],
						'value'         => $addon['value'],
						'display_key'   => $addon['name'],
						'display_value' => $addon['value'],
					],
					$gspc_item,
					$addon
				);

				$item['meta_data'][] = $meta_data;
			}
		}

		$response->set_data( array_merge(
			$response_data,
			[
				'line_items' => $order_items,
			]
		) );

		return $response;
	}
}
