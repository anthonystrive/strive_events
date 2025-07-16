<?php
/*
Plugin Name: Strive Payment Plan Calculator
Description: Use shortcode [payment_calculator] to display on any page.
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

// Serve repayment schedule directly by URL path
add_action('init', function () {
    add_rewrite_rule('^repayment-schedule/?$', 'index.php?strive_schedule_page=1', 'top');
});

add_filter('query_vars', function ($vars) {
    $vars[] = 'strive_schedule_page';
    return $vars;
});

add_action('template_redirect', function () {
    if (intval(get_query_var('strive_schedule_page')) === 1) {
        include plugin_dir_path(__FILE__) . 'repayment_schedule.html';
        exit;
    }
});
?>
