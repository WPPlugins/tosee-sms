<?php
/**
 * Plugin Name: Tosee SMS
 * Description: ورود پیامکی، پنل مشتری ووکامرس، اعلان سفارش، پیگیری درخواست‌ها و بازیابی سبد طوسی.
 * Version: 2.12.13
 * Requires at least: 6.5
 * WC tested up to: 11.3
 * Requires PHP: 8.0
 * Author: طوسی
 * Author URI: https://profiles.wordpress.org/hassanvafaei/
 * Plugin URI: https://to30.ir/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tosee-sms
 */
defined('ABSPATH') || exit;
define('TOSEE_SMS_VERSION', '2.12.13');
define('TOSEE_SMS_FILE', __FILE__);
define('TOSEE_SMS_DIR', plugin_dir_path(__FILE__));
define('TOSEE_SMS_URL', plugin_dir_url(__FILE__));
require_once TOSEE_SMS_DIR.'includes/db-transactions.php';
require_once TOSEE_SMS_DIR.'includes/frontend-loading.php';
require_once TOSEE_SMS_DIR.'includes/core/loader.php';
register_activation_hook(__FILE__, ['Tosee_SMS_Core','activate']);
register_deactivation_hook(__FILE__, ['Tosee_SMS_Scheduler','stop']);
add_action('before_woocommerce_init', function () {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_filter('cron_schedules', function ($s) { $s['tosee_minute'] = ['interval'=>60,'display'=>'Tosee / هر دقیقه']; return $s; });
register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook('tosee_loyalty_maintenance');});
add_action('plugins_loaded',['Tosee_SMS_Loader','boot']);

register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook('tosee_diagnostics_maintenance');wp_clear_scheduled_hook('tosee_diagnostics_alert');});

register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook('tosee_delivery_maintenance');});
