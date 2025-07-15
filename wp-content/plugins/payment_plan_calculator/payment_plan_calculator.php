<?php
/*
Plugin Name: Strive Payment Plan Calculator
Description: Use shortcode [payment_calculator] to display on any page. Flush Permalinks (Settings > Permalinks > Save) so that the Schedule Redirect page works with Wordpress.
Version: 1.0
Author: Strive Practice Consulting
*/

if (!defined('ABSPATH')) exit;

// Shortcode for calculator
add_shortcode('payment_calculator', function () {
    ob_start();
    include plugin_dir_path(__FILE__) . 'calculator.html';
    return ob_get_clean();
});

// Serve repayment schedule via custom rewrite rule
add_action('init', function () {
    add_rewrite_rule('^repayment-schedule/?$', 'index.php?repayment_schedule=1', 'top');
    add_rewrite_tag('%repayment_schedule%', '1');
});

// Display repayment_schedule.html when URL matches
add_action('template_redirect', function () {
    if (get_query_var('repayment_schedule') == 1) {
        include plugin_dir_path(__FILE__) . 'repayment_schedule.html';
        exit;
    }
});
?>

