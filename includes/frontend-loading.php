<?php
defined('ABSPATH') || exit;
/** Shared loading visuals; no requests or customer data are added. */
class Tosee_SMS_Front_Loading {
    static function boot() {
        // Small shared assets also cover shortcodes inserted after wp_head by builders.
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],1);
    }
    static function assets() {
        if(is_admin())return;
        wp_enqueue_style('tosee-front-loading',TOSEE_SMS_URL.'assets/front-loading.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-front-loading',TOSEE_SMS_URL.'assets/front-loading.js',class_exists('WooCommerce')?['jquery']:[],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-front-loading','ToseeFrontLoading',['account'=>class_exists('Tosee_SMS_Account') && Tosee_SMS_Account::ready(),'commerce'=>class_exists('Tosee_SMS_Commerce') && Tosee_SMS_Commerce::enabled()]);
    }
}
Tosee_SMS_Front_Loading::boot();
