<?php
/**
 * Plugin Name: GS Product Configurator
 * Description: Customizable WooCommerce products powered by Gravity Forms.
 * Plugin URI: https://gravitywiz.com/
 * Version: 1.0-beta-2.47
 * Author: Gravity Wiz
 * Author URI: https://gravitywiz.com/
 * License: GPL2
 * Text Domain: gs-product-configurator
 * Domain Path: /languages
 */
defined( 'ABSPATH' ) || die();

define( 'GSPC_VERSION', '1.0-beta-2.47' );

add_action( 'gform_loaded', [ 'GS_Product_Configurator_Bootstrap', 'load' ], 5 );

require plugin_dir_path( __FILE__ ) . 'includes/autoload.php';

class GS_Product_Configurator_Bootstrap {

	/**
	 * @uses GFAddOn::register()
	 *
	 * @return void
	 */
	public static function load() {
		if ( ! method_exists( 'GFForms', 'include_payment_addon_framework' ) ) {
			return;
		}

		require_once( 'class-gs-product-configurator.php' );

		GFAddOn::register( 'GS_Product_Configurator' );
	}

}

/**
 * @return GS_Product_Configurator|null
 */
function gs_product_configurator() {
	if ( ! class_exists( 'GS_Product_Configurator' ) ) {
		return null;
	}
	return GS_Product_Configurator::get_instance();
}
