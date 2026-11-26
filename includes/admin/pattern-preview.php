<?php
defined('ABSPATH') || exit;
/** Suggested patterns only. Editing preview data must never update settings or send SMS. */
class Tosee_SMS_Pattern_Preview {
    static function boot(){add_action('admin_enqueue_scripts',[__CLASS__,'assets']);}
    static function assets(){
        $screen=get_current_screen();if(!$screen)return;
        $panel=$screen->id==='toplevel_page_tosee-sms';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $order=$screen->id==='shop_order'||($screen->id==='woocommerce_page_wc-orders'&&isset($_GET['id'])&&(isset($_GET['action'])&&is_string($_GET['action'])?sanitize_key(wp_unslash($_GET['action'])):'')==='edit');
        if(!$panel&&!$order)return;
        wp_enqueue_style('tosee-pattern-preview',TOSEE_SMS_URL.'assets/pattern-preview.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-pattern-preview',TOSEE_SMS_URL.'assets/pattern-preview.js',[],TOSEE_SMS_VERSION,true);
    }
    static function render($kind){
        $e=Tosee_SMS_Examples::feature($kind);if(!$e)return;
        Tosee_SMS_Admin::pattern_card($e,'متن را در پنل طوسی ثبت کنید و پس از تأیید، نام دقیق الگو را در تنظیمات همین پیام وارد کنید. تغییر نمونه‌ها پیامکی ارسال نمی‌کند. برای داده‌های متغیر مثل نشانی، سقف فاصله و طول را با مقدار واقعی بسنجید.',true);
        echo '<p><a class="button" href="https://sms.to30.ir/membership/login?redirect=%2Fverification" target="_blank" rel="noopener noreferrer">تنظیم الگو در پنل طوسی<span class="screen-reader-text"> (در تب جدید)</span></a></p>';
    }
    static function order($order){
        echo '<details class="tsp-order"><summary>الگو و پیش‌نمایش پیامک مرسوله</summary>';
        $template=Tosee_SMS_Account::settings()['experience']['shipment_template']??'';
        echo '<p>الگوی ذخیره‌شده: <bdi>'.esc_html($template?:'هنوز تنظیم نشده').'</bdi></p><p>این بخش فقط راهنما و پیش‌نمایش است. برای ارسال، مدیریت مرسوله و پیامک آن را روشن کنید و الگوی تأییدشده را وارد کنید.</p>';
        if(Tosee_SMS_Admin::allowed_tab('account'))echo '<p><a href="'.esc_url(Tosee_SMS_Admin::url('account').'#tsa-order-sms-patterns').'">تنظیم پیامک مرسوله در حساب کاربری و آدرس‌ها</a></p>';
        self::render('shipment');echo '</details>';
    }
}
