<?php
namespace GS_Product_Configurator\Traits;

defined( 'ABSPATH' ) || die();

/**
 * Trait to be used with WC_Object_Wrapper to add methods for retrieving the processed GSPC feed.
 */
trait Has_Feed {
	use Has_Form;
	use Has_Entry;

	protected $_object;

	/**
	 * Gets the processed feed for the entry.
	 *
	 * @return GSPCFeed|null
	 */
	public function get_feed() {
		$form     = $this->get_form();
		$entry_id = $this->get_entry_id();

		// Try not to output buffer here if we don't need to.
		if ( ! $form || ! $entry_id ) {
			return null;
		}

		$feeds = gs_product_configurator()->get_feeds_by_entry( $entry_id );

		if ( empty( $feeds ) ) {
			return null;
		}

		/** @var GSPCFeed */
		return gs_product_configurator()->get_feed( $feeds[0] );
	}

	/**
	 * Gets the product field map values for the entry using the processed feed.
	 *
	 * @return GSPCFieldMapValues
	 */
	public function get_field_map_values() {
		$feed = $this->get_feed();

		if ( ! $feed ) {
			/** @var GSPCFieldMapValues */
			return [];
		}

		$product_fields = gs_product_configurator()->get_field_map_fields( $feed, 'productFieldMap' );
		$entry          = $this->get_entry();
		$values         = [];

		if ( ! empty( $product_fields ) && is_array( $product_fields ) ) {
			foreach ( $product_fields as $name => $input_id ) {
				if ( empty( $input_id ) || empty( $entry[ $input_id ] ) ) {
					continue;
				}

				$values[ $name ] = apply_filters( 'gspc_field_map_value', $entry[ $input_id ], $name, $input_id, $entry, $feed );
			}
		}

		/** @var GSPCFieldMapValues */
		return $values;
	}

	/**
	 * Gets the product image if it's mapped in the feed.
	 *
	 * @param string $format The format to return the image in. Defaults to 'html'.
	 *
	 * @return string|null
	 */
	public function get_mapped_product_image( $format = 'html' ) {
		$values = $this->get_field_map_values();
		$image  = rgar( $values, 'product_image' );

		if ( ! $image ) {
			return null;
		}

		// Convert from JSON to array if it's JSON.
		if ( is_string( $image ) && gs_product_configurator()::is_json( $image ) ) {
			$image = json_decode( $image, true );
		}

		// Use the first file if multiple files are uploaded.
		if ( is_array( $image ) ) {
			$image = $image[0];
		}

		if ( $format === 'url' ) {
			return $image;
		}

		return sprintf( '<img src="%s" alt="%s" decoding="async" loading="lazy" />', esc_url( $image ), esc_attr( $this->get_name() ) );
	}
}
