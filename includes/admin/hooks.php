<?php
defined('ABSPATH') || exit;
/** Lightweight menu and action registration; no screen queries here. */
class Tosee_SMS_Admin_Hooks {
    static function boot() {
        static $done=false;if($done)return;$done=true;

        add_action('admin_menu',function(){ add_menu_page('طوسی','طوسی',current_user_can('manage_options')?'manage_options':'manage_woocommerce','tosee-sms',['Tosee_SMS_Admin','page'],TOSEE_SMS_URL.'assets/tosee-menu-icon.png',56); });
        // WordPress checks menu access before admin_init. Canonicalize GET routes first.
        add_action('admin_menu',['Tosee_SMS_Admin','redirect_legacy'],1);
        add_action('admin_menu',['Tosee_SMS_Admin','normalize_route'],2);
        add_action('admin_menu',function(){foreach(Tosee_SMS_Admin::legacy_pages() as $page=>$tab)remove_submenu_page('tosee-sms',$page);remove_submenu_page('tosee-sms','tosee-sms');},99);
        // The menu exists on every admin screen, so its size rules must load everywhere.
        add_action('admin_enqueue_scripts',function(){ wp_enqueue_style('tosee-sms-menu',TOSEE_SMS_URL.'assets/menu.css',[],TOSEE_SMS_VERSION); });
        add_action('admin_enqueue_scripts',function($hook){ if($hook!=='toplevel_page_tosee-sms')return; if(Tosee_SMS_Admin::current_tab()==='design'){wp_enqueue_media();wp_enqueue_style('tosee-sms',TOSEE_SMS_URL.'assets/frontend.css',[],TOSEE_SMS_VERSION);} wp_enqueue_style('tosee-sms-admin',TOSEE_SMS_URL.'assets/admin.css',[],TOSEE_SMS_VERSION); wp_enqueue_script('tosee-sms-admin',TOSEE_SMS_URL.'assets/admin.js',[],TOSEE_SMS_VERSION,true);
            wp_enqueue_script('tosee-sms-tour',TOSEE_SMS_URL.'assets/tour.js',['tosee-sms-admin'],TOSEE_SMS_VERSION,true);
            wp_enqueue_script('tosee-sms-admin-loading',TOSEE_SMS_URL.'assets/admin-loading.js',['tosee-sms-admin'],TOSEE_SMS_VERSION,true);
            wp_enqueue_style('tosee-sms-admin-loading',TOSEE_SMS_URL.'assets/admin-loading.css',['tosee-sms-admin'],TOSEE_SMS_VERSION);
            wp_add_inline_style('tosee-sms-admin','.ta-app,.ta-tour{--ta-guide-accent:'.Tosee_SMS_Account::accent().';}');
            wp_localize_script('tosee-sms-admin','ToseeSMSAdmin',[
                'base'=>Tosee_SMS_Admin::url(),'tab'=>Tosee_SMS_Admin::current_tab(),'tabs'=>array_keys(Tosee_SMS_Admin::visible_tabs()),'ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('tosee_sms_tour'),
                'guide'=>Tosee_Admin_Guides::guide(Tosee_Admin_Guides::current()),
                'logo'=>TOSEE_SMS_URL.'assets/tosee-logo.png',
                'panelNonce'=>wp_create_nonce('tosee_sms_admin_panels'),
            ]); });
        add_action('wp_ajax_tosee_sms_tour',['Tosee_SMS_Admin','tour_state']);
        add_action('admin_post_tosee_sms_save',['Tosee_SMS_Admin','save']);
        add_action('admin_post_tosee_sms_test',['Tosee_SMS_Admin','test']);
        add_action('admin_post_tosee_sms_test_voice',['Tosee_SMS_Admin','test_voice']);
        add_action('admin_post_tosee_sms_process',function(){if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');if(!Tosee_SMS_Admin::setup_ready())Tosee_SMS_Admin::back('تا تکمیل اتصال و آزمون، پردازش پیامک‌ها قفل است.');Tosee_SMS_Scheduler::run('manual');Tosee_SMS_Admin::back('صف بررسی شد.');});
        add_action('admin_post_tosee_sms_stock_cancel',function(){if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');if(!Tosee_SMS_Admin::setup_ready())Tosee_SMS_Admin::back('تا تکمیل اتصال و آزمون، این عملیات قفل است.');Tosee_SMS_Stock::cancel(absint($_POST['stock_id']??0));Tosee_SMS_Admin::back('پیگیری موجودی لغو شد.');});
        add_action('admin_post_tosee_sms_unlink',function(){
            if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');if(!Tosee_SMS_Admin::setup_ready())Tosee_SMS_Admin::back('تا تکمیل اتصال و آزمون، این عملیات قفل است.');global $wpdb; $uid=absint($_POST['user_id']??0);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
            $wpdb->delete(Tosee_SMS_Core::table('phones'),['user_id'=>$uid]);Tosee_SMS_Admin::back('اتصال ورود پیامکی این حساب حذف شد؛ حساب کاربر حذف نشده است.');
        });
        add_action('admin_notices',function(){
            $screen=get_current_screen();
            if (!current_user_can('manage_options') || !$screen || $screen->id!=='toplevel_page_tosee-sms') return;
            if (class_exists('Tosee_OTP') || defined('digits_version')) echo '<div class="notice notice-warning"><p>طوسی SMS: قبل از فعال‌کردن ورود پیامکی، ماژول ورود افزونهٔ قبلی را خاموش کنید تا فرم‌ها و حساب‌ها تداخل نداشته باشند.</p></div>';
        });
    
    }
}
