<?php
/**
 * Plugin Name: GP Advanced Calculations
 * Description: Perform advanced calculations with mathematical functions, conditionals, and a powerful formula editor.
 * Plugin URI: https://gravitywiz.com/documentation/gravity-forms-advanced-calculations/
 * Version: 1.1.20
 * Author: Gravity Wiz
 * Author URI: https://gravitywiz.com/
 * License: GPL2
 * Perk: True
 * Update URI: https://gravitywiz.com/updates/gp-advanced-calculations
 * Text Domain: gp-advanced-calculations
 * Domain Path: /languages
 */

define( 'GP_ADVANCED_CALCULATIONS_VERSION', '1.1.20' );

require plugin_dir_path( __FILE__ ) . 'includes/class-gp-bootstrap.php';

$GP_Advanced_Calculations_Bootstrap = new GP_Bootstrap( 'class-gp-advanced-calculations.php', __FILE__ );
