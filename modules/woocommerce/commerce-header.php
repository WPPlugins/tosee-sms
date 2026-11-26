<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Commerce_Header {
    static function settings(){return wp_parse_args((array)get_option('tosee_sms_header',[]),['shop_mode'=>0,'replace'=>1,'color'=>'#334155','background'=>'#ffffff','badge'=>'#c43d1b','warning'=>'#a16207','size'=>24,'gap'=>14,'radius'=>10,'cart'=>1,'notifications'=>1,'address'=>1]);}
    static function boot(){
        add_shortcode('tosee_shop_header',[__CLASS__,'shortcode']);
        add_filter('do_shortcode_tag',function($out,$tag){return $tag==='tosee_login_button'&&Tosee_SMS_Commerce::enabled()&&self::settings()['shop_mode']?self::shortcode():$out;},20,2);
        foreach(['wp_ajax_tosee_shop_header','wp_ajax_nopriv_tosee_shop_header'] as $hook)add_action($hook,function(){nocache_headers();wp_send_json_success(['html'=>self::markup(false,true)]);});
    }
    static function assets(){wp_enqueue_style('tosee-header',TOSEE_SMS_URL.'assets/commerce-header.css',[],TOSEE_SMS_VERSION);wp_enqueue_script('tosee-header',TOSEE_SMS_URL.'assets/commerce-header.js',['jquery'],TOSEE_SMS_VERSION,true);wp_localize_script('tosee-header','ToseeHeader',['ajax'=>admin_url('admin-ajax.php')]);if(!is_admin())wp_enqueue_script('wc-cart-fragments');}
    static function shortcode(){ob_start();self::display_shortcode();return ob_get_clean();}
    static function icon($name){if($name==='cart')return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h3l3 13h11l3-10H6M9 20h.01M18 20h.01" stroke-linecap="round" stroke-linejoin="round"/></svg>';return wp_kses(Tosee_SMS_Account_Icons::render($name),Tosee_SMS_Account_Icons::allowed_markup());}
    static function markup($preview=false,$private=false){
        ob_start();self::display_markup($preview,$private);return ob_get_clean();
    }
    static function display_shortcode(){
        if(!Tosee_SMS_Commerce::enabled()||!self::settings()['shop_mode'])return;
        self::assets();echo '<div class="tsh-host" aria-live="polite">';self::display_markup();echo '</div>';
    }
    static function display_markup($preview=false,$private=false){
        $s=self::settings();$logged=$private&&is_user_logged_in();$account=wc_get_page_permalink('myaccount');$cart=$private&&WC()->cart?WC()->cart->get_cart_contents_count():0;$unread=$logged&&Tosee_SMS_Account::ready()?Tosee_SMS_Account_Experience::unread_count(get_current_user_id()):0;
        $label='';if($logged){$rows=Tosee_SMS_Commerce_Addresses::rows(get_current_user_id());$id=get_user_meta(get_current_user_id(),'tosee_default_address',true);$draft=WC()->session?WC()->session->get('tosee_checkout_draft',[]):[];if((int)($draft['uid']??0)===get_current_user_id()&&isset($draft['fields']['tosee_address_id'])&&isset($rows[$draft['fields']['tosee_address_id']]))$id=$draft['fields']['tosee_address_id'];if(isset($rows[$id]))$label=$rows[$id]['label']??'';}
        if($preview){$cart=2;$unread=1;$label='خانه';}
        $style='--tsh-color:'.$s['color'].';--tsh-bg:'.$s['background'].';--tsh-badge:'.$s['badge'].';--tsh-warning:'.$s['warning'].';--tsh-size:'.$s['size'].'px;--tsh-gap:'.$s['gap'].'px;--tsh-radius:'.$s['radius'].'px;';
        echo '<div class="tsh" dir="rtl" style="'.esc_attr($style).'"><div class="tsh-actions">';
        echo '<details class="tsh-account"><summary aria-label="حساب کاربری">'.wp_kses(self::icon('user'),Tosee_SMS_Account_Icons::allowed_markup()).'<span class="tsh-arrow" aria-hidden="true">▾</span></summary><nav aria-label="منوی حساب">';
        if($logged){foreach(wc_get_account_menu_items() as $key=>$title)echo '<a href="'.esc_url(wc_get_account_endpoint_url($key)).'">'.wp_kses(Tosee_SMS_Account_Icons::menu($key),Tosee_SMS_Account_Icons::allowed_markup()).esc_html($title).'</a>';}
        else echo '<a href="'.esc_url($account).'">ورود / ثبت‌نام</a>';echo '</nav></details>';
        echo '<a class="tsh-notifications" '.(!$s['notifications']||!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['inbox'])?'hidden':'').' href="'.esc_url($logged?add_query_arg('tosee_tab','notifications',$account):$account).'" aria-label="'.esc_attr('اعلان‌ها، '.$unread.' خوانده‌نشده').'">'.wp_kses(self::icon('bell'),Tosee_SMS_Account_Icons::allowed_markup()).($unread?'<span class="tsh-count">'.esc_html($unread).'</span>':'').'</a>';
        echo '<details class="tsh-cart-panel tsh-cart" '.(!$s['cart']?'hidden':'').'><summary aria-label="'.esc_attr('سبد خرید، '.$cart.' کالا').'">'.wp_kses(self::icon('cart'),Tosee_SMS_Account_Icons::allowed_markup()).($cart?'<span class="tsh-count">'.esc_html($cart).'</span>':'').'</summary><div><strong>خلاصه سبد خرید شما</strong><div class="widget_shopping_cart_content">';if($private)woocommerce_mini_cart();else echo '<a href="'.esc_url(wc_get_cart_url()).'">مشاهده سبد خرید</a>';echo '</div></div></details></div>';

        echo '<a class="tsh-address '.(!$label?'is-warning':'').'" '.(!$s['address']?'hidden':'').' href="'.esc_url($logged?wc_get_account_endpoint_url('edit-address'):$account).'">'.wp_kses(self::icon('pin'),Tosee_SMS_Account_Icons::allowed_markup()).'<span>'.esc_html($label?'تحویل به '.$label:'ثبت آدرس تحویل').'</span></a></div>';
    }
    static function save($raw){$raw=is_array($raw)?$raw:[];$s=self::settings();foreach(['shop_mode','cart','notifications','address'] as $key)$s[$key]=empty($raw[$key])?0:1;foreach(['color','background','badge','warning'] as $key)$s[$key]=sanitize_hex_color(is_scalar($raw[$key]??null)?$raw[$key]:'')?:$s[$key];foreach(['size'=>[16,40],'gap'=>[4,32],'radius'=>[0,30]] as $key=>$range)$s[$key]=max($range[0],min($range[1],(int)($raw[$key]??$s[$key])));update_option('tosee_sms_header',$s,false);}
    static function controls(){
        $s=self::settings();self::assets();echo '<fieldset class="tsh-editor"><legend><h2>هدر حساب و خرید</h2></legend><p>دکمهٔ ورود، حساب، اعلان، سبد و آدرس با یک طراحی مشترک. پیش‌نمایش از دادهٔ نمونه استفاده می‌کند.</p>';
        foreach(['shop_mode'=>'فعال‌سازی حالت فروشگاهی به‌جای دکمهٔ ورود عادی','cart'=>'نمایش سبد خرید','notifications'=>'نمایش اعلان‌ها','address'=>'نمایش آدرس تحویل'] as $key=>$title)echo '<p><label><input data-tsh-control="'.esc_attr($key).'" type="checkbox" name="header['.esc_attr($key).']" value="1" '.checked($s[$key],1,false).'>'.esc_html($title).'</label></p>';
        foreach(['color'=>'رنگ آیکون و متن','background'=>'پس‌زمینه','badge'=>'رنگ شمارنده','warning'=>'رنگ هشدار آدرس','size'=>'اندازه آیکون','gap'=>'فاصله آیکون‌ها','radius'=>'گردی گوشه'] as $key=>$title)echo '<p><label>'.esc_html($title).' <input data-tsh-control="'.esc_attr($key).'" name="header['.esc_attr($key).']" type="'.(in_array($key,['size','gap','radius'],true)?'number':'color').'" value="'.esc_attr($s[$key]).'"></label></p>';
        echo '<div class="tsh-preview">';self::display_markup(true);echo '</div><label><input type="checkbox" data-tsh-empty> پیش‌نمایش بدون آدرس</label><p>برای جای‌گذاری مستقل: <code>[tosee_shop_header]</code> یا جزء «هدر حساب و خرید» در ابزارک فروشگاه طوسی. نیازی به تغییر هدر قالب نیست.</p></fieldset>';
    }
}
Tosee_SMS_Commerce_Header::boot();
