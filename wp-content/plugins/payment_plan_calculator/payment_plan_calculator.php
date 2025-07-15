<?php
/*
Plugin Name: Strive Payment Plan Calculator
Description: A frontend tool to calculate and display payment plan schedules with logo and settings.
Version: 1.0
Author: Strive Practice Consulting
*/

if (!defined('ABSPATH')) exit;

// Register settings menu
add_action('admin_menu', function () {
    add_options_page('Payment Plan Settings', 'Payment Plan Settings', 'manage_options', 'payment-plan-settings', 'ppc_settings_page');
});

function ppc_settings_page() {
    ?>
    <div class="wrap">
        <h1>Payment Plan Settings</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('ppc_settings_group');
            do_settings_sections('payment-plan-settings');
            submit_button();
            ?>
        </form>
    </div>
    <?php
}

add_action('admin_init', function () {
    register_setting('ppc_settings_group', 'ppc_display_logo');
    register_setting('ppc_settings_group', 'ppc_logo');

    add_settings_section('ppc_main_section', 'Main Settings', null, 'payment-plan-settings');

    add_settings_field('ppc_display_logo', 'Display Logo', function () {
        $value = get_option('ppc_display_logo', 'yes');
        ?>
        <select name="ppc_display_logo">
            <option value="yes" <?php selected($value, 'yes'); ?>>Yes</option>
            <option value="no" <?php selected($value, 'no'); ?>>No</option>
        </select>
        <?php
    }, 'payment-plan-settings', 'ppc_main_section');

    add_settings_field('ppc_logo', 'Logo Image', function () {
        $logo = get_option('ppc_logo');
        $display = get_option('ppc_display_logo', 'yes');
        if ($display === 'yes') {
            echo '<input type="text" name="ppc_logo" id="ppc_logo" value="' . esc_attr($logo) . '" style="width:60%;" />';
            echo '<input type="button" class="button" value="Upload Logo" onclick="upload_logo_image();" />';
            echo '<p><img id="ppc_logo_preview" src="' . esc_attr($logo) . '" style="max-height:100px;margin-top:10px;" /></p>';
            echo '<script>
            function upload_logo_image() {
                var custom_uploader = wp.media({
                    title: "Select Logo",
                    button: { text: "Use this logo" },
                    multiple: false
                }).on("select", function () {
                    var attachment = custom_uploader.state().get("selection").first().toJSON();
                    document.getElementById("ppc_logo").value = attachment.url;
                    document.getElementById("ppc_logo_preview").src = attachment.url;
                }).open();
            }
            </script>';
        } else {
            echo "<p>Enable logo display to upload a logo.</p>";
        }
    }, 'payment-plan-settings', 'ppc_main_section');
});

// Shortcode for calculator
add_shortcode('payment_calculator', function () {
    ob_start();
    include plugin_dir_path(__FILE__) . 'calculator.html';
    return ob_get_clean();
});

// Serve HTML template directly
add_action('init', function () {
    add_rewrite_rule('^repayment-schedule/?$', 'index.php?repayment_schedule=1', 'top');
    add_rewrite_tag('%repayment_schedule%', '1');
});

add_action('template_redirect', function () {
    if (get_query_var('repayment_schedule') == 1) {
        include plugin_dir_path(__FILE__) . 'repayment_schedule.html';
        exit;
    }
});
?>
