<?php
namespace GS_Product_Configurator;

use GS_Product_Configurator\GWiz_Batcher;
use GFAPI;

defined( 'ABSPATH' ) || die();

/**
 * Class for importing WCGFPA configurations into GSPC.
 */
class Importer_WCGFPA {

	/**
	 * @var GWiz_Batcher Batcher instance.
	 */
	public $batcher = null;

	public function __construct() {
		// 20 priority since we'll be after 15 at this point
		add_action( 'init', [ $this, 'register_batcher' ], 20 );

		// Add a new panel to the plugin settings if enabled.
		add_filter( 'gspc_plugin_settings_fields', [ $this, 'add_plugin_settings_panel' ] );
	}

	/**
	 * Determines if the WCGFPA batcher should be enabled.
	 *
	 * @return boolean
	 */
	public function should_enable() {
		return apply_filters( 'gspc_enable_wcgfpa_importer', false );
	}

	/**
	 * Adds a new panel to the GSPC plugin settings if enabled.
	 *
	 * @param mixed[] $plugin_settings
	 *
	 * @return mixed[]
	 */
	public function add_plugin_settings_panel( $plugin_settings ) {
		if ( ! $this->should_enable() ) {
			return $plugin_settings;
		}

		/** @phpstan-ignore-next-line */
		if ( ! $this->batcher ) {
			$this->register_batcher();
		}

		$plugin_settings['wcgfpa_importer'] = [
			'title'       => __( 'WCGFPA Importer', 'gs-product-configurator' ),
			'description' => __( 'Import WCGFPA configurations into GS Product Configurator.', 'gs-product-configurator' ),
			'fields'      => [
				'wcgfpa_importer' => [
					'type' => 'html',
					'html' => $this->batcher->render(),
				],
			],
		];

		return $plugin_settings;
	}

	/**
	 * Adds a GWiz Batcher to migrate from WCGFPA to GSPC.
	 *
	 * This batcher is meant to be idempotent where if you re-run it, you'll get the same result given
	 * the same WCGFPA data.
	 *
	 * @return void
	 */
	function register_batcher() {
		$this->batcher = new GWiz_Batcher( [
			'title'             => 'WCGFPA to GSPC Migrator',
			'id'                => 'wcgfpa-to-gspc-migrator',
			'create_admin_page' => false,
			'size'              => 20,
			'get_items'         => [ $this, 'get_batcher_items' ],
			'process_item'      => [ $this, 'batcher_procress_item' ],
			'on_finish'         => function( $count, $total ) {
				// Do nothing.
			},
		] );
	}

	/**
	 * Gets the items for the batcher.
	 *
	 * @param int $size
	 * @param int $offset
	 * @param int|null $form_id
	 *
	 * @return array{
	 *   items: \WC_Product[],
	 *   total: int,
	 * }
	 */
	public function get_batcher_items( $size, $offset, $form_id = null ) {
		/** @var \WC_Product[] */
		$products = wc_get_products( [
			'limit'  => $size,
			'offset' => $offset,
		] );

		/** @var int[] */
		$all_product_ids = wc_get_products( [
			'return' => 'ids',
			'limit'  => -1,
		] );

		// Get total number of products so the batcher on the frontend knows how many items there are.
		$total_count = count( $all_product_ids );

		return [
			'items' => $products,
			'total' => $total_count,
		];
	}

	/**
	 * Processes an item for the batcher.
	 *
	 * @param \WC_Product $product
	 *
	 * @return void
	 */
	public function batcher_procress_item( $product ) {
		$gravity_form_data = $product->get_meta( '_gravity_form_data', true );

		if ( empty( $gravity_form_data ) || ! is_array( $gravity_form_data ) ) {
			return;
		}

		// Ensure there is a form set and that the form exists.
		$form_id = $gravity_form_data['id'];

		if ( empty( $form_id ) || ! GFAPI::get_form( $form_id ) ) {
			return;
		}

		// See what feeds are available for the form. If there isn't one, create a new one.
		$feeds = gs_product_configurator()->get_feeds( $form_id );

		if ( empty( $feeds ) ) {
			$feed_id = gs_product_configurator()->wc_admin->create_feed( $form_id, $product );
		} else {
			$feed_id = (int) $feeds[0]['id'];
		}

		if ( is_wp_error( $feed_id ) ) {
			return;
		}

		gs_product_configurator()->product_form_lookup->detach_product( $product );
		gs_product_configurator()->product_form_lookup->attach_product( $product, $form_id, $feed_id );

		// Update the feed's display price setting to match what was set in WCGFPA.
		$feed = gs_product_configurator()->get_feed( $feed_id );

		$display_price = '';

		if ( rgar( $gravity_form_data, 'price_before' ) ) {
			$display_price .= ltrim( $gravity_form_data['price_before'] );
		}

		if ( rgar( $gravity_form_data, 'disable_woocommerce_price' ) !== 'yes' ) {
			$display_price .= '{price}';
		}

		if ( rgar( $gravity_form_data, 'price_after' ) ) {
			$display_price .= rtrim( $gravity_form_data['price_after'] );
		}

		$feed['meta']['display_price'] = $display_price;

		gs_product_configurator()->update_feed_meta( $feed_id, $feed['meta'] );
	}

}
