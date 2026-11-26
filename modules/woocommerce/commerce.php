<?php
defined('ABSPATH') || exit;
/** Guided commerce presentation. WooCommerce owns validation, totals, orders and payment. */
class Tosee_SMS_Commerce {
    private static $rendering=false;
    static function settings(){$s=array_replace(['enabled'=>1,'account_style'=>1,'product_style'=>1,'accent'=>'#2563eb','phone'=>'','hours'=>''],(array)get_option('tosee_sms_commerce',[]));$s['accent']=Tosee_SMS_Account::accent();return $s;}
    static function enabled(){return class_exists('WooCommerce')&&!defined('PANELSHOP_LOADED');}
    static function styled(){return self::enabled()&&!empty(self::settings()['enabled']);}
    static function boot(){
        require_once __DIR__."/payment-result.php"; Tosee_SMS_Payment_Result::boot();
        require_once __DIR__.'/commerce-addresses.php';Tosee_SMS_Commerce_Addresses::boot();
        require_once __DIR__.'/commerce-virtual.php';
        require_once __DIR__.'/commerce-cart.php';
        require_once __DIR__.'/commerce-header.php';
        require_once __DIR__.'/commerce-widgets.php';Tosee_SMS_Commerce_Widgets::boot();
        add_action('admin_menu',[__CLASS__,'menu'],30);add_action('admin_post_tosee_commerce_save',[__CLASS__,'save']);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets']);
        add_filter('pre_render_block',[__CLASS__,'block'],10,2);
        // Native WooCommerce templates escape their dynamic values at their output sinks.
        // Preserve form controls, nonces and gateway markup; see docs/REVIEW-NOTES.md.
        add_shortcode('tosee_cart',fn()=>do_shortcode('[woocommerce_cart]'));
        add_shortcode('tosee_checkout',fn()=>do_shortcode('[woocommerce_checkout]'));
        add_action('woocommerce_before_cart',[__CLASS__,'cart_header']);
        add_filter('woocommerce_cart_item_name',function($name,$item){if(self::enabled()&&is_checkout()&&!is_wc_endpoint_url()&&!empty($item['data']))return '<span class="tsc-checkout-item">'.wp_kses_post($item['data']->get_image('woocommerce_thumbnail',['class'=>'tsc-checkout-thumb'])).'<span>'.wp_kses_post($name).'</span></span>';return $name;},20,2);
        add_action('woocommerce_before_checkout_form',[__CLASS__,'checkout_header'],5);
        add_action('woocommerce_before_checkout_billing_form',[__CLASS__,'picker'],5);
        add_action('woocommerce_after_checkout_form',[__CLASS__,'after_checkout']);
        add_action('wp_footer',[__CLASS__,'editor'],5);
        add_action('template_redirect',function(){if(self::enabled()&&is_user_logged_in()&&is_account_page()&&is_wc_endpoint_url('edit-address')&&in_array(get_query_var('edit-address'),['billing','shipping'],true)){wp_safe_redirect(wc_get_account_endpoint_url('edit-address'));exit;}});
        add_filter('option_woocommerce_ship_to_destination',function($value){return self::enabled()?'shipping':$value;});
        add_action('woocommerce_before_thankyou',[__CLASS__,'thankyou']);
        add_filter('body_class',function($classes){if(self::styled()&&(is_cart()||is_checkout()||(is_account_page()&&!empty(Tosee_SMS_Account::settings()['style']))||(!empty(self::settings()['product_style'])&&is_product())))$classes[]='tosee-commerce-ui';return $classes;});
    }
    static function block($pre,$block){
        if($pre!==null||!self::enabled()||self::$rendering||is_admin()||(defined('REST_REQUEST')&&REST_REQUEST))return $pre;
        $name=$block['blockName']??'';
        if(($name==='woocommerce/cart'&&is_cart())||($name==='woocommerce/checkout'&&is_checkout())){self::$rendering=true;try{return do_shortcode($name==='woocommerce/cart'?'[woocommerce_cart]':'[woocommerce_checkout]');}finally{self::$rendering=false;}}
        return $pre;
    }
    static function assets(){
        if(!self::enabled()||!(is_cart()||is_checkout()||(is_account_page()&&!empty(Tosee_SMS_Account::settings()['style']))||(!empty(self::settings()['product_style'])&&is_product())))return;
        if(self::styled())wp_enqueue_style('tosee-commerce',TOSEE_SMS_URL.'assets/commerce.css',[],TOSEE_SMS_VERSION);
        wp_add_inline_style('tosee-commerce','body.tosee-commerce-ui{--tsc-primary:'.(sanitize_hex_color(self::settings()['accent'])?:'#2563eb').';}');
        wp_enqueue_script('tosee-commerce',TOSEE_SMS_URL.'assets/commerce.js',['jquery','wc-country-select','wc-address-i18n'],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-commerce','ToseeCommerce',['guided'=>(int)self::styled(),'ajax'=>admin_url('admin-ajax.php'),'shipping'=>(bool)(WC()->cart&&WC()->cart->needs_shipping()),'virtual'=>Tosee_SMS_Commerce_Virtual::active(),'checkout'=>is_checkout()&&!is_wc_endpoint_url(),'rawRows'=>is_user_logged_in()?Tosee_SMS_Commerce_Addresses::rows(get_current_user_id()):[],'rows'=>is_user_logged_in()?Tosee_SMS_Commerce_Addresses::public_rows(Tosee_SMS_Commerce_Addresses::rows(get_current_user_id())):[]]);
        // Block pages are rendered through the native shortcodes, including their gateway scripts.
        if(is_checkout()&&!is_wc_endpoint_url()){wp_enqueue_script('wc-checkout');wp_enqueue_script('wc-country-select');wp_enqueue_script('wc-address-i18n');}
        if(is_cart())wp_enqueue_script('wc-cart');
    }
    static function cart_header(){if(self::styled())echo '<header class="tsc-heading" dir="rtl"><span>سبد خرید</span><h2>خریدهای شما</h2><p>تعداد، تخفیف و جمع خرید را بررسی کنید و به مرحله پرداخت بروید.</p></header>';}
    static function checkout_header(){
        if(!self::enabled()||is_wc_endpoint_url())return;
        echo '<header '.(!self::styled()?'hidden':'').' class="tsc-heading" dir="rtl"><span>تکمیل خرید</span><h2>چند قدم تا ثبت سفارش</h2><p>مشخصات را بررسی کنید؛ مبلغ نهایی پیش از پرداخت نمایش داده می‌شود.</p></header><nav class="tsc-stepper" aria-label="مراحل خرید" hidden>';
        foreach(['اطلاعات خریدار و گیرنده','روش ارسال','بازبینی و پرداخت'] as $i=>$title)echo '<button type="button" data-tsc-step="'.(esc_attr($i)+1).'"><b>'.(esc_attr($i)+1).'</b><span>'.esc_html($title).'</span></button>';
        echo '</nav>';
    }
    static function picker(){
        if(!self::enabled()||!is_user_logged_in()||!WC()->cart||!WC()->cart->needs_shipping())return;
        $rows=Tosee_SMS_Commerce_Addresses::rows(get_current_user_id());$draft=WC()->session?WC()->session->get('tosee_checkout_draft',[]):[];$id=(int)($draft['uid']??-1)===get_current_user_id()&&array_key_exists('tosee_address_id',$draft['fields']??[])?$draft['fields']['tosee_address_id']:get_user_meta(get_current_user_id(),'tosee_default_address',true);
        echo '<section class="tsc-address-picker" dir="rtl"><header><h3>آدرس تحویل سفارش</h3><button type="button" class="tsc-secondary" data-tsc-add hidden>＋ آدرس جدید</button></header><p>این آدرس برای تحویل استفاده می‌شود؛ گیرنده می‌تواند با خریدار متفاوت باشد.</p><input type="hidden" name="tosee_address_id" value="'.esc_attr($id).'"><div data-tsc-address-list>';
        foreach($rows as $key=>$a)echo '<label class="tsc-address-choice"><input type="radio" name="tosee_address_choice" value="'.esc_attr($key).'" '.checked($key,$id,false).'><span><strong>'.esc_html($a['label']??'').'</strong><small>'.esc_html(($a['city']??'').'، '.($a['address_1']??'').'، '.Tosee_SMS_Account_Records::line2($a)).'</small><small>'.esc_html(($a['first_name']??'').' '.($a['last_name']??'').' · '.($a['phone']??'')).'</small></span><button type="button" data-tsc-edit="'.esc_attr($key).'" hidden>ویرایش</button></label>';
        echo '</div><label class="tsc-save-address"><input type="checkbox" name="tosee_save_checkout_address" value="1"> آدرس نهایی این سفارش در دفترچه من هم ذخیره شود</label></section>';
    }
    static function after_checkout(){if(self::enabled()&&!is_wc_endpoint_url())echo '<nav class="tsc-step-actions" aria-label="حرکت بین مراحل" hidden><button type="button" class="tsc-secondary" data-tsc-prev>مرحله قبل</button><p data-tsc-status role="status" aria-live="polite"></p><button type="button" class="button" data-tsc-next>ادامه</button></nav>';}
    static function editor(){
        if(!self::enabled()||!is_checkout()||is_wc_endpoint_url()||!is_user_logged_in()||!WC()->cart||!WC()->cart->needs_shipping())return;
        echo '<div class="tsc-checkout-editor" hidden>';Tosee_SMS_Address_UI::render(true);echo '</div>';
    }
    static function thankyou($order_id){
        if(!self::enabled())return;$order=wc_get_order($order_id);if(!$order)return;
        // The native checkout verifies order ownership/key before this hook.
        $paid=$order->is_paid();$failed=$order->has_status('failed');
        echo '<section class="tsc-thankyou" dir="rtl">'.wp_kses(Tosee_SMS_Account_Icons::render($failed?'close':($paid?'check':'clock')),Tosee_SMS_Account_Icons::allowed_markup()).'<h2>'.esc_html($failed?'پرداخت انجام نشد':($paid?'پرداخت شما تأیید شد':'سفارش شما ثبت شد')).'</h2><p>'.esc_html($paid?'جزئیات سفارش و مراحل آماده‌سازی را از حساب خود دنبال کنید.':($failed?'می‌توانید از گزینه پرداخت مجدد استفاده کنید.':'وضعیت پرداخت و جزئیات سفارش در ادامه آمده است.')).'</p></section>';
    }
    static function menu(){add_submenu_page('tosee-sms','فروشگاه یکپارچه طوسی','سبد و پرداخت','manage_woocommerce','tosee-commerce',[__CLASS__,'admin']);}
    static function save(){
        if(!current_user_can('manage_woocommerce'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_commerce_save');$s=self::settings();$raw=wp_unslash($_POST);
        $section=is_string($raw['section']??null)?$raw['section']:'';
        if(!in_array($section,['store',''],true))wp_die('بخش معتبر نیست.');
        if(isset($raw['header']))Tosee_SMS_Commerce_Header::save($raw['header']);
        foreach(['enabled','product_style'] as $key)$s[$key]=empty($raw[$key])?0:1;
        $s['accent']=sanitize_hex_color(is_scalar($raw['accent']??null)?$raw['accent']:'')?:$s['accent'];
        update_option('tosee_sms_commerce',$s,false);wp_safe_redirect(Tosee_SMS_Admin::url('commerce',['saved'=>1]));exit;
    }

    static function admin(){
        if(!current_user_can('manage_woocommerce'))return;$s=self::settings();
        echo '<div class="wrap" dir="rtl"><p>سبد خرید، پرداخت و حساب مشتری با یک طراحی و اطلاعات مشترک.</p>';
        if(defined('PANELSHOP_LOADED'))echo '<div class="notice notice-warning"><p>پنل‌شاپ هم فعال است. برای جلوگیری از دو پرداخت موازی، طراحی فروشگاه طوسی تا غیرفعال‌کردن پنل‌شاپ اجرا نمی‌شود.</p></div>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if(isset($_GET['saved']))echo '<div class="notice notice-success"><p>ذخیره شد.</p></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tosee_commerce_save"><input type="hidden" name="section" value="store">';wp_nonce_field('tosee_commerce_save');
        foreach(['enabled'=>'اعمال طراحی و پرداخت مرحله‌ای طوسی روی سبد و پرداخت','product_style'=>'هماهنگ‌کردن ظاهر محصول'] as $key=>$label)echo '<p><label><input type="checkbox" name="'.esc_attr($key).'" value="1" '.checked($s[$key],1,false).'> '.esc_html($label).'</label></p>';
        echo '<p>با فعال بودن طراحی، بلوک‌های سبد و پرداخت در زمان نمایش از فرم استاندارد ووکامرس استفاده می‌کنند. محتوای برگه‌ها تغییر نمی‌کند؛ با خاموش‌کردن گزینه، نمایش قبلی برمی‌گردد. افزونه‌های مخصوص Checkout Block نیاز به بررسی جداگانه دارند.</p><table class="form-table">';
        echo '<tr><th>رنگ مشترک فروشگاه</th><td><a href="'.esc_url(Tosee_SMS_Admin::url('design')).'">طراحی مشترک و هدر فروشگاهی</a></td></tr>';
        echo '</table>';submit_button('ذخیره تنظیمات');echo '</form><details class="ta-implementation-help"><summary>راهنمای استفاده در قالب و المنتور</summary><h2>اجزای قابل استفاده در قالب و المنتور</h2><p><code>[tosee_cart]</code> <code>[tosee_checkout]</code> <code>[tosee_mini_cart]</code> <code>[tosee_mini_account]</code> <code>[tosee_product_search]</code> <code>[tosee_product_purchase]</code> <code>[tosee_product_gallery]</code></p><p>روش‌های ارسال را در بخش ارسال و زمان تحویل تنظیم کنید.</p></details></div>';
    }
}
