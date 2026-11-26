<?php
defined('ABSPATH') || exit;
/** Explicit class map: request values never become include paths. */
class Tosee_SMS_Loader {
    static function register() {
        $paths=require __DIR__.'/module-paths.php';
        spl_autoload_register(function($class)use($paths){
            if(!str_starts_with($class,'Tosee_SMS_'))return;
            $module=str_replace('_','-',strtolower(substr($class,10)));
            if(in_array($class,['Tosee_SMS_Provider_Interface','Tosee_SMS_Default_Provider'],true))$module='provider';
            if(isset($paths[$module]))require_once TOSEE_SMS_DIR.$paths[$module];
        });
    }
    static function auth_hooks() {
        static $done=false;if($done)return;$done=true;

        foreach (['boot','captcha','request','voice','verify','profile'] as $action) {
            add_action('wp_ajax_tosee_sms_'.$action,fn()=>Tosee_SMS_Auth::endpoint($action));
            add_action('wp_ajax_nopriv_tosee_sms_'.$action,fn()=>Tosee_SMS_Auth::endpoint($action));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles privacy cleanup in custom tables when a WordPress user is deleted; use the database directly to preserve current state and SQL semantics.
        add_action('delete_user',function($id){ global $wpdb; $wpdb->delete(Tosee_SMS_Core::table('phones'),['user_id'=>$id]);$wpdb->delete(Tosee_SMS_Core::table('journeys'),['user_id'=>$id]);foreach($wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE user_id=%d',Tosee_SMS_Core::table('stock'),$id)) as $sid)Tosee_SMS_Stock::cancel($sid);$wpdb->delete(Tosee_SMS_Core::table('stock'),['user_id'=>$id]); });
    
    }
    static function boot() {
        if(get_option('tosee_sms_db_version')!==TOSEE_SMS_VERSION)Tosee_SMS_Core::install();
        require_once TOSEE_SMS_DIR.'modules/diagnostics/diagnostics.php';
        Tosee_SMS_Diagnostics::boot();
        require_once TOSEE_SMS_DIR.'includes/admin/pattern-preview.php';
        Tosee_SMS_Pattern_Preview::boot();
        $s=Tosee_SMS_Core::settings();$woo=class_exists('WooCommerce');$ready=Tosee_SMS_Admin::setup_ready();
        require_once TOSEE_SMS_DIR.'modules/calendar/calendar.php';
        Tosee_SMS_Calendar::boot();
        require_once TOSEE_SMS_DIR.'modules/loyalty/store.php';
        require_once TOSEE_SMS_DIR.'modules/loyalty/engine.php';
        require_once TOSEE_SMS_DIR.'modules/loyalty/admin.php';
        require_once TOSEE_SMS_DIR.'modules/loyalty/ui.php';
        Tosee_Loyalty::boot();
        self::auth_hooks();
        require_once TOSEE_SMS_DIR.'modules/elementor/form.php';
        Tosee_SMS_Elementor_Form::boot();
        if($woo)require_once TOSEE_SMS_DIR.'modules/woocommerce/commerce.php';
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account.php';
        Tosee_SMS_Account::boot();
        if($woo){require_once TOSEE_SMS_DIR.'modules/woocommerce/invoices.php';Tosee_SMS_Invoices::boot();Tosee_SMS_Commerce::boot();}
        require_once TOSEE_SMS_DIR.'modules/delivery/bootstrap.php';
        add_action('wp_ajax_tosee_sms_admin_panel', ['Tosee_SMS_Admin_Loading', 'endpoint']);
        add_action('wp_ajax_tosee_sms_tour',['Tosee_SMS_Admin','tour_state']);
        // Public shortcodes stay registered even while login is disabled.
        add_shortcode('tosee_login',['Tosee_SMS_Frontend','form']);
        add_shortcode('tosee_login_button',['Tosee_SMS_Frontend','button']);
        if($ready&&$s['enabled']&&$woo&&(!is_admin()||wp_doing_ajax()))Tosee_SMS_Frontend::boot();
        if($ready&&$woo&&array_filter($s['rules'],fn($r)=>!empty($r['enabled'])))Tosee_SMS_Notifications::boot();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if($ready&&$woo&&($s['recovery']['enabled']||$s['repeat']['enabled']||isset($_GET['tsr'])))Tosee_SMS_Journeys::boot();
        if($ready&&$woo&&$s['recovery']['enabled'])Tosee_SMS_Journey_Tracker::boot();
        if($ready&&array_filter($s['forms'],fn($r)=>!empty($r['enabled'])))Tosee_SMS_Forms::boot();
        if($ready&&$woo)Tosee_SMS_Checkout_Grant::boot();
        if($ready&&$woo&&$s['stock']['enabled'])Tosee_SMS_Stock::boot();
        $sales=(array)get_option('tosee_sms_sales',[]);
        if(!empty($sales['analytics'])||!empty($sales['leads']))Tosee_SMS_Sales::boot();
        add_action('admin_post_tosee_sales_lead',['Tosee_SMS_Sales','save_lead']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles privacy cleanup in custom tables when a WordPress user is deleted; use the database directly to preserve current state and SQL semantics.
        add_action('delete_user',function($id){global $wpdb;$wpdb->delete(Tosee_SMS_Core::table('leads'),['user_id'=>(int)$id]);});
        add_filter('wp_privacy_personal_data_exporters',function($e){$e['tosee-sales']=['exporter_friendly_name'=>'Tosee sales leads','callback'=>['Tosee_SMS_Sales','export']];return $e;});
        add_filter('wp_privacy_personal_data_erasers',function($e){$e['tosee-sales']=['eraser_friendly_name'=>'Tosee sales leads','callback'=>['Tosee_SMS_Sales','erase']];return $e;});
        Tosee_SMS_Scheduler::boot();
        if(is_admin()&&!wp_doing_ajax())Tosee_SMS_Admin_Hooks::boot();
    }
}
Tosee_SMS_Loader::register();
