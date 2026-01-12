<?php

namespace GS_Product_Configurator;

use \Exception;

/**
 * Class to manage the relationship between products and forms and subsequently their feeds.
 *
 * Products belong to forms/feeds.
 *
 * The custom table approach has important advantages over setting meta on the products themselves:
 * - Allows us to easily/cheaply get a list (or count) of products attached to a form.
 * - Enables us to target products based on taxonomies.
 * - Eliminates the need to set another meta key on products which gets messy quickly.
 * - Easily remove attachments when feeds/forms are deleted.
 */
class Product_Form_Lookup {
	public function __construct() {
		global $wpdb;

		$wpdb->gspc_form_lookup = $this->get_table_name();

		// Remove rows when a feed is deleted (feeds are also deleted when a form is deleted)
		add_action( 'gform_pre_delete_feed', [ $this, 'pre_delete_feed' ], 10, 2 );

		// Remove rows when a WooCommerce product is deleted
		add_action( 'before_delete_post', [ $this, 'before_delete_product' ], 5 );
	}

	/**
	 * Get the table name.
	 *
	 * @return string
	 */
	public function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . 'gspc_form_lookup';
	}

	/**
	 * Create the table if it doesn't exist.
	 *
	 * @return void
	 */
	public function maybe_create_table() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $wpdb->gspc_form_lookup (
			form_id mediumint(10) UNSIGNED NOT NULL,
			feed_id mediumint(8) UNSIGNED NOT NULL,
			object_type varchar(32) NOT NULL,
			object_id bigint(20) NOT NULL,
			PRIMARY KEY  (form_id, feed_id, object_type, object_id),
            KEY form_id (form_id)
		) $charset_collate;";

		gs_product_configurator()->log_debug( __METHOD__ . '() Creating/updating ' . $wpdb->gspc_form_lookup . ' table with dbDelta' );

		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
		dbDelta( $sql );
	}

	/**
	 * Removes the table for uninstall.
	 *
	 * @return void
	 */
	public function drop_table() {
		global $wpdb;

		gs_product_configurator()->log_debug( __METHOD__ . '() Dropping ' . $wpdb->gspc_form_lookup . ' table.' );

		$wpdb->query( "DROP TABLE IF EXISTS $wpdb->gspc_form_lookup" );
	}

	/**
	 * Queries the GSPC form lookup table using a WooCommerce product.
	 *
	 * @param \WC_Product $product
	 *
	 * @return array{
	 *  form_id: int,
	 *  feed_id: int,
	 *  object_type: string,
	 *  object_id: int,
	 * }|null
	 */
	public function query_product( $product ) {
		global $wpdb;

		// If the product is a variation, get the parent product.
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );

			if ( ! $product ) {
				return null;
			}
		}

		$query = $wpdb->prepare(
			"SELECT * FROM $wpdb->gspc_form_lookup
			WHERE (object_type = %s AND object_id = %d)
			OR (object_type = %s AND object_id IN (%s))
			OR (object_type = %s AND object_id IN (%s))",
			// By product ID.
			'product',
			$product->get_id(),
			// By product category ID.
			'product_category_id',
			implode( ',', $product->get_category_ids() ),
			// By product tag ID.
			'product_tag_id',
			implode( ',', $product->get_tag_ids() )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_row( $query, ARRAY_A );
	}

	/**
	 * Queries the GSPC form lookup table using a form ID.
	 *
	 * @param int $form_id
	 *
	 * @return array{
	 *  feed_id: int,
	 *  object_type: string,
	 *  object_id: int,
	 * }[]
	 */
	public function query_form( $form_id ) {
		global $wpdb;

		$query = $wpdb->prepare(
			"SELECT feed_id, object_type, object_id FROM $wpdb->gspc_form_lookup
			WHERE form_id = %d",
			$form_id
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $query, ARRAY_A );
	}


	/**
	 * Gets the form ID a product is attached to.
	 *
	 * @param \WC_Product $product
	 *
	 * @see gspc_get_product_form_id()
	 *
	 * @return int|null
	 */
	public function get_form_id( $product ) {
		global $wpdb;

		if ( ! method_exists( $product, 'get_id' ) ) {
			return null;
		}

		$result = $this->query_product( $product );

		if ( ! empty( $result ) ) {
			$form_id = (int) $result['form_id'];
		} else {
			$form_id = null;
		}

		/**
		 * Filter the form ID used for a product.
		 *
		 * @param int|null $form_id The form ID to use for a product.
		 * @param \WC_Product $product The product being displayed.
		 *
		 * @since 1.0-beta-2.20
		 */
		return apply_filters( 'gspc_product_form_id', $form_id, $product );
	}

	/**
	 * Gets the form a product is attached to.
	 *
	 * @param \WC_Product $product
	 *
	 * @see gspc_get_product_form()
	 *
	 * @return GFForm|null
	 */
	public function get_form( $product ) {
		$form_id = $this->get_form_id( $product );

		if ( ! $form_id ) {
			return null;
		}

		/** @var GFForm */
		return \GFAPI::get_form( $form_id );
	}

	/**
	 * Gets the form feed a product is attached to.
	 *
	 * @param \WC_Product $product
	 *
	 * @see gspc_get_product_feed()
	 *
	 * @return GSPCFeed|null
	 */
	public function get_feed( $product ) {
		$result = $this->query_product( $product );

		if ( ! empty( $result ) ) {
			/** @var GSPCFeed */
			return gs_product_configurator()->get_feed( $result['feed_id'] );
		}

		return null;
	}

	/**
	 * Gets the product IDs attached to a specific feed.
	 *
	 * @param int $form_id
	 * @param int $feed_id
	 *
	 * @return int[]
	 */
	public function get_feed_product_ids( $form_id, $feed_id ) {
		return $this->get_form_product_ids( $form_id, $feed_id );
	}

	/**
	 * Gets the products attached to a specific feed.
	 *
	 * @param int $form_id
	 * @param int $feed_id
	 *
	 * @return \WC_Product[]
	 */
	public function get_feed_products( $form_id, $feed_id ) {
		return $this->convert_product_ids_to_products( $this->get_feed_product_ids( $form_id, $feed_id ) );
	}

	/**
	 * Gets the product IDs attached to a form.
	 *
	 * @param int $form_id
	 * @param int|null $_feed_id Internal param used by Product_Form_Lookup::get_feed_product_ids().
	 *
	 * @return int[]
	 */
	public function get_form_product_ids( $form_id, $_feed_id = null ) {
		$attachments = $this->query_form( $form_id );

		if ( empty( $attachments ) ) {
			return [];
		}

		if ( $_feed_id ) {
			$attachments = array_filter( $attachments, function( $attachment ) use ( $_feed_id ) {
				return $attachment['feed_id'] === $_feed_id;
			} );

			if ( empty( $attachments ) ) {
				return [];
			}
		}

		$product_ids = array_column( array_filter( $attachments, function( $attachment ) {
			return $attachment['object_type'] === 'product';
		} ), 'object_id' );

		/**
		 * Find products by product category IDs.
		 */
		$by_category = array_filter( $attachments, function( $attachment ) {
			return $attachment['object_type'] === 'product_category_id';
		} );

		/** @var int[] $products_by_category */
		$products_by_category = ! empty( $by_category ) ? wc_get_products( [
			'product_category_id' => array_column( $by_category, 'object_id' ),
			'return'              => 'ids',
		] ) : [];

		/*
		 * Find products by product tag IDs.
		 */
		$by_tag = array_filter( $attachments, function( $attachment ) {
			return $attachment['object_type'] === 'product_tag_id';
		} );

		/** @var int[] $products_by_tag */
		$products_by_tag = ! empty( $by_tag ) ? wc_get_products( [
			'product_tag_id' => array_column( $by_tag, 'object_id' ),
			'return'         => 'ids',
		] ) : [];

		// Merge all product IDs together.
		$product_ids = array_unique( array_merge( $product_ids, $products_by_category, $products_by_tag ) );

		if ( ! $product_ids ) {
			return [];
		}

		return $product_ids;
	}

	/**
	 * Gets the products attached to a form.
	 *
	 * @param int $form_id
	 *
	 * @return \WC_Product[]
	 */
	public function get_form_products( $form_id ) {
		return $this->convert_product_ids_to_products( $this->get_form_product_ids( $form_id ) );
	}

	/**
	 * Attaches a product to a form and feed.
	 *
	 * @param \WC_Product $product
	 * @param int $form_id
	 * @param int $feed_id
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function attach_product( $product, $form_id, $feed_id ) {
		global $wpdb;

		// Check if the product is already attached to a form.
		$existing_form_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT form_id FROM $wpdb->gspc_form_lookup WHERE object_type = %s AND object_id = %d",
				'product',
				$product->get_id()
			)
		);

		if ( $existing_form_id ) {
			gs_product_configurator()->log_debug( __METHOD__ . '() Product ' . $product->get_id() . ' is already attached to form ' . $existing_form_id );
			throw new \Exception( __( 'Product is already attached to a form.', 'gs-product-configurator' ) );
		}

		gs_product_configurator()->log_debug( __METHOD__ . '() Attaching product ' . $product->get_id() . ' to form ' . $form_id . ' and feed ' . $feed_id );

		$wpdb->insert(
			$wpdb->gspc_form_lookup,
			[
				'form_id'     => $form_id,
				'feed_id'     => $feed_id,
				'object_type' => 'product',
				'object_id'   => $product->get_id(),
			],
			[
				'%d',
				'%d',
				'%s',
				'%d',
			]
		);

		if ( $wpdb->last_error ) {
			throw new Exception( $wpdb->last_error );
		}

		/**
		 * Fires after a product is attached to a form and feed.
		 *
		 * @param \WC_Product $product
		 * @param int $form_id
		 * @param int $feed_id
		 *
		 * @since 1.0-beta-1
		 */
		do_action( 'gspc_product_attached', $product, $form_id, $feed_id );
	}

	/**
	 * Detaches a product with all forms and feeds.
	 *
	 * @param \WC_Product $product
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function detach_product( $product ) {
		global $wpdb;

		gs_product_configurator()->log_debug( __METHOD__ . '() Detaching product ' . $product->get_id() );

		$wpdb->delete(
			$wpdb->gspc_form_lookup,
			[
				'object_type' => 'product',
				'object_id'   => $product->get_id(),
			],
			[
				'%s',
				'%d',
			]
		);

		if ( $wpdb->last_error ) {
			throw new Exception( $wpdb->last_error );
		}

		/**
		 * Fires after a product is detached from all forms and feeds.
		 *
		 * @param \WC_Product $product
		 *
		 * @since 1.0-beta-1
		 */
		do_action( 'gspc_product_detached', $product );
	}

	/**
	 * Converts an array of product IDs into an array of product objects.
	 *
	 * @param int[] $product_ids
	 *
	 * @return \WC_Product[]
	 */
	public function convert_product_ids_to_products( $product_ids ) {
		$product_ids = array_filter( array_map( 'absint', array_unique( (array) $product_ids ) ) );

		if ( empty( $product_ids ) ) {
			return [];
		}

		/** @var \WC_Product[] $products */
		$products = wc_get_products( [
			'include' => $product_ids,
			'limit'   => -1,
			'return'  => 'objects',
			'status'  => 'any',
		] );

		$indexed = [];

		foreach ( $products as $product ) {
			$indexed[ $product->get_id() ] = $product;
		}

		$ordered = [];

		foreach ( $product_ids as $product_id ) {
			if ( isset( $indexed[ $product_id ] ) ) {
				$ordered[] = $indexed[ $product_id ];
			}
		}

		return $ordered;
	}

	/**
	 * Delete rows in the product form lookup table when feeds are deleted. (Note: feeds are deleted when forms are)
	 *
	 * @param int         $id   The ID of the feed being deleted.
	 * @param \GFFeedAddOn $addon The current instance of the add-on for which the feed is being deleted.
	 *
	 * @return void
	 */
	public function pre_delete_feed( $id, $addon ) {
		if ( $addon->get_short_slug() !== gs_product_configurator()->get_short_slug() ) {
			return;
		}

		global $wpdb;

		gs_product_configurator()->log_debug( __METHOD__ . '() Deleting feed ID ' . $id . ' from product form lookup table.' );

		$wpdb->delete(
			$wpdb->gspc_form_lookup,
			[
				'feed_id' => $id,
			],
			[
				'%d',
			]
		);
	}


	/**
	 * Delete rows in the product form lookup table when a WooCommerce product is deleted entirely.
	 *
	 * @param int $id ID of the post about to be deleted.
	 *
	 * @return void
	 */
	public function before_delete_product( $id ) {
		if ( get_post_type( $id ) !== 'product' ) {
			return;
		}

		$product = wc_get_product( $id );

		if ( ! $product ) {
			return;
		}

		$this->detach_product( $product );
	}

}
