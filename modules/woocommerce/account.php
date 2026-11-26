<?php
defined('ABSPATH') || exit;
/** Account extension: no template overrides, rewrites, or customer data migrations. */
require_once TOSEE_SMS_DIR.'modules/woocommerce/account-icons.php';
class Tosee_SMS_Account {
    static function settings(){return array_replace_recursive(['address_map'=>1,'enabled'=>0,'style'=>0,'accent'=>'#c9360b','background'=>'#fffdfa','text'=>'#272426','radius'=>14,'hidden'=>[],'labels'=>[],'tabs'=>[],'page'=>0,'replace'=>0,'phone'=>0,'header_hidden'=>[],'experience'=>['promo'=>1,'promo_title'=>'یک پیشنهاد برای خرید بعدی','promo_text'=>'از کد زیر در خرید بعدی استفاده کنید.','coupon'=>'','promo_url'=>'','survey'=>1,'survey_question'=>'تجربهٔ خریدتان از ما چطور بود؟','review'=>0,'review_template'=>'','review_delay'=>3,'returns'=>0,'return_request_sms'=>0,'return_status_sms'=>0,'shipments'=>0,'shipment_sms'=>0,'deletion_requests'=>0,'deletion_sms'=>0,'return_template'=>'','return_status_template'=>'','shipment_template'=>'','return_days'=>7,'deletion_template'=>'','inbox'=>1,'legal_profile'=>1,'finance'=>1,'security'=>1,'favorites'=>1,'recent'=>1,'reviews'=>1],'dashboard'=>['welcome'=>0,'orders'=>1,'shortcuts'=>1,'title'=>'سلام، {name}','intro'=>'سفارش‌ها و اطلاعات حساب شما در یک جا.']],(array)get_option('tosee_sms_account',[]));}
    static function account_sms_options(){
        return [
            'admin_return_request'=>['return_request_sms','return_template','returns'],
            'account_return_status'=>['return_status_sms','return_status_template',''],
            'account_shipment'=>['shipment_sms','shipment_template','shipments'],
            'admin_account_deletion'=>['deletion_sms','deletion_template','deletion_requests'],
        ];
    }
    static function account_sms_template($event){
        $option=self::account_sms_options()[$event]??null;
        if(!$option||!self::ready())return '';
        [$toggle,$template,$feature]=$option;$cfg=self::settings()['experience'];
        return !empty($cfg[$toggle])&&($feature===''||!empty($cfg[$feature]))?($cfg[$template]??''):'';
    }
    static function accent(){return sanitize_hex_color(self::settings()['accent'])?:'#c9360b';}
    static function theme_assets(){
        if(!self::ready()&&!(class_exists('Tosee_SMS_Commerce')&&Tosee_SMS_Commerce::enabled()))return;
        wp_enqueue_style('tosee-account-theme',TOSEE_SMS_URL.'assets/account-theme.css',[],TOSEE_SMS_VERSION);
        wp_add_inline_style('tosee-account-theme',':root{--tosee-accent:'.self::accent().';--tosee-bg:'.sanitize_hex_color(self::settings()['background']).';--tosee-text:'.sanitize_hex_color(self::settings()['text']).';--tosee-radius:'.(int)self::settings()['radius'].'px;}');
    }
    static function toggle($name,$value,$label){echo '<label class="tsa-toggle"><input type="checkbox" role="switch" name="'.esc_attr($name).'" value="1" '.checked($value,1,false).'><span>'.esc_html($label).'</span></label>';}
    static function defaults(){return ['dashboard'=>'پیشخوان','orders'=>'سفارش‌ها','downloads'=>'دانلودها','edit-address'=>'نشانی‌ها','edit-account'=>'اطلاعات حساب','customer-logout'=>'خروج'];}
    static function conflicts(){
        $active=array_unique(array_merge((array)get_option('active_plugins',[]),array_keys((array)get_site_option('active_sitewide_plugins',[]))));$out=[];
        foreach($active as $file){
            if(defined('TOSEE_CORE_FILE') && defined('TOSEE_CORE_ACCOUNT_UI') && TOSEE_CORE_ACCOUNT_UI === false && $file === plugin_basename(TOSEE_CORE_FILE))continue;
            if(preg_match('~(?:panelshop|tosee[-_]core|yith-woocommerce-customize-myaccount|customize-my-account|woo-custom-my-account|user-registration|ultimate-member|profile-builder|jet-woo-builder|jetwoobuilder)~i',$file))$out[]=$file;
        }
        return $out;
    }
    static function ready(){return class_exists('WooCommerce') && self::settings()['enabled'] && !self::conflicts();}
    static function valid_page($id){
        if(!absint($id))return false;
        $p=get_post(absint($id));return $p && $p->post_type==='page' && $p->post_status==='publish' && !$p->post_password && (has_shortcode($p->post_content,'tosee_account') || has_shortcode($p->post_content,'woocommerce_my_account'));
    }
    static function page_id($id){$s=self::settings();return self::ready() && $s['replace'] && self::valid_page($s['page']) ? absint($s['page']) : $id;}
    // Delegates to native WooCommerce templates: contextual escaping happens there.
    // Do not strip account forms/nonces with a post-content HTML allowlist. See docs/REVIEW-NOTES.md.
    static function shortcode(){
        static $rendering=false;
        if($rendering || !class_exists('WC_Shortcodes'))return '';
        $rendering=true;try{return WC_Shortcodes::my_account([]);}finally{$rendering=false;}
    }
    static function extras(){
        $s=self::settings();$tabs=[];
        if($s['phone'])$tabs['phone']=['title'=>'شماره موبایل','type'=>'phone'];
        if(!empty($s['experience']['inbox']))$tabs['notifications']=['title'=>'اعلان‌ها','type'=>'notifications'];
        if(!empty($s['experience']['recent']))$tabs['recent']=['title'=>'بازدیدهای اخیر','type'=>'recent'];
        if(!empty($s['experience']['favorites']))$tabs['favorites']=['title'=>'علاقه‌مندی‌ها','type'=>'favorites'];
        if(!empty($s['experience']['reviews']))$tabs['reviews']=['title'=>'دیدگاه‌های من','type'=>'reviews'];
        if(!empty($s['experience']['finance']))$tabs['finance']=['title'=>'مالی و بازپرداخت','type'=>'finance'];
        if(!empty($s['experience']['security']))$tabs['security']=['title'=>'امنیت حساب','type'=>'security'];
        return $tabs + array_filter($s['tabs'],fn($tab)=>!isset($tab['enabled'])||!empty($tab['enabled']));
    }
    static function boot(){
        add_shortcode('tosee_account',[__CLASS__,'shortcode']);
        add_filter('woocommerce_account_menu_items',[__CLASS__,'menu'],90);
        add_filter('woocommerce_get_endpoint_url',[__CLASS__,'url'],90,4);
        add_action('wp_enqueue_scripts',[__CLASS__,'theme_assets'],30);
        add_filter('woocommerce_save_account_details_required_fields',[__CLASS__,'optional_email']);
        add_filter('woocommerce_checkout_fields',['Tosee_SMS_Account_Experience','checkout_fields'],30);
        add_action('woocommerce_edit_account_form',['Tosee_SMS_Account_Experience','profile_fields']);
        add_action('woocommerce_save_account_details',['Tosee_SMS_Account_Experience','save_profile'],20);
        Tosee_SMS_Account_Experience::boot();
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account-blocks.php';Tosee_SMS_Account_Blocks::boot();
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account-records.php';Tosee_SMS_Account_Records::boot();
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account-orders.php';Tosee_SMS_Account_Orders::boot();
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account-favorites.php';Tosee_SMS_Account_Favorites::boot();
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account-phone.php';Tosee_SMS_Account_Phone::boot();
        add_filter('option_woocommerce_myaccount_page_id',[__CLASS__,'page_id']);
        add_filter('woocommerce_is_account_page',function($yes){return $yes || (self::ready() && self::valid_page(self::settings()['page']) && is_page(self::settings()['page']));});
        add_action('wp_enqueue_scripts',function(){if(!self::ready()||(!is_account_page()&&!(function_exists('is_checkout')&&is_checkout())&&!(function_exists('is_product')&&is_product()&&!empty(self::settings()['experience']['favorites']))))return;$product_page=function_exists('is_product')&&is_product()&&!empty(self::settings()['experience']['favorites']);if($product_page)wp_enqueue_style('tosee-account',TOSEE_SMS_URL.'assets/account.css',[],TOSEE_SMS_VERSION);wp_enqueue_script('tosee-account',TOSEE_SMS_URL.'assets/account.js',[],TOSEE_SMS_VERSION,true);wp_localize_script('tosee-account','ToseeAccount',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>is_user_logged_in()?wp_create_nonce('tosee_account'):'','favoriteNonce'=>is_user_logged_in()?wp_create_nonce('tosee_account_favorites'):'','i18n'=>['saved'=>'ذخیره شد.','error'=>'درخواست انجام نشد؛ دوباره تلاش کنید.']]);});
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        add_action('admin_enqueue_scripts',function(){if(isset($_GET['page'],$_GET['tab']) && in_array($_GET['tab'],['account','announcements'],true) && $_GET['page']==='tosee-sms'){wp_enqueue_style('tosee-account-admin',TOSEE_SMS_URL.'assets/account-admin.css',['tosee-sms-admin'],TOSEE_SMS_VERSION);wp_enqueue_script('tosee-account-admin',TOSEE_SMS_URL.'assets/account-admin.js',[],TOSEE_SMS_VERSION,true);}});
        add_action('wp',function(){
            if(!self::ready()||!is_account_page()||!is_user_logged_in())return;
            add_filter('woocommerce_account_menu_item_classes',function($classes,$endpoint){if(self::selected()){ $classes=array_diff($classes,['is-active']);if($endpoint==='tosee-panel-'.self::selected())$classes[]='is-active'; }return $classes;},90,2);
            add_filter('wc_get_template',[__CLASS__,'template'],30,3);
            if(self::selected()&&!is_wc_endpoint_url()){
                remove_action('woocommerce_account_content','woocommerce_account_content');
                add_action('woocommerce_account_content',[__CLASS__,'content']);
            }
            $s=self::settings();
            if($s['style']){
                add_filter('body_class',function($classes){$classes[]='tosee-account-ui';return $classes;});
                wp_enqueue_style('tosee-account',TOSEE_SMS_URL.'assets/account.css',[],TOSEE_SMS_VERSION);
                wp_add_inline_style('tosee-account','body.tosee-account-ui{--tsa-accent:'.sanitize_hex_color($s['accent']).';--tsa-bg:'.sanitize_hex_color($s['background']).';--tsa-text:'.sanitize_hex_color($s['text']).';--tsa-radius:'.max(0,min(32,(int)$s['radius'])).'px;}');
            }
        });
    }
    static function template($path,$name,$args){
        if($name==='myaccount/navigation.php')return TOSEE_SMS_DIR.'templates/account-navigation.php';
        if($name==='myaccount/dashboard.php')return TOSEE_SMS_DIR.'templates/account-dashboard.php';
        // Keep WooCommerce's form when password login remains available or another plugin owns authentication.
        if($name==='myaccount/form-edit-account.php' && self::phone_login_ready())return TOSEE_SMS_DIR.'templates/account-edit.php';
        return $path;
    }
    static function email_mode(){return Tosee_SMS_Core::fields()['email']['mode']??'off';}
    static function optional_email($required){
        if(self::ready() && self::phone_login_ready() && self::email_mode()!=='required')unset($required['account_email']);
        return $required;
    }
    static function phone_login_ready(){
        return Tosee_SMS_Core::settings()['enabled'] && Tosee_SMS_Admin::setup_ready();
    }
    static function selected(){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if((function_exists('is_wc_endpoint_url')&&is_wc_endpoint_url())||!is_user_logged_in()||!isset($_GET['tosee_tab'])||!is_string($_GET['tosee_tab']))return '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $id=sanitize_key(wp_unslash($_GET['tosee_tab']));$tabs=self::extras();return isset($tabs[$id]) && ($tabs[$id]['type']??'text')!=='link'?$id:'';
    }
    static function menu($items){
        if(!self::ready())return $items;
        unset($items['payment-methods']);
        $s=self::settings();foreach(self::defaults() as $key=>$label){if(in_array($key,$s['hidden'],true))unset($items[$key]);elseif(isset($items[$key])&&!empty($s['labels'][$key]))$items[$key]=$s['labels'][$key];}
        $logout=$items['customer-logout']??null;unset($items['customer-logout']);
        foreach(self::extras() as $id=>$tab)if(!isset($items['tosee-panel-'.$id]))$items['tosee-panel-'.$id]=$tab['title'];
        if(isset($items['tosee-panel-notifications'])){$items['tosee-panel-notifications']=preg_replace('/\s\(\d+\)$/','',$items['tosee-panel-notifications']);$unread=Tosee_SMS_Account_Experience::unread_count(get_current_user_id());if($unread)$items['tosee-panel-notifications'].=' ('.$unread.')';}
        if($logout!==null)$items['customer-logout']=$logout;return $items;
    }
    static function url($url,$endpoint,$value,$permalink){
        if(!self::ready())return $url;
        $id=str_starts_with($endpoint,'tosee-panel-')?substr($endpoint,12):'';
        $tabs=self::extras();if(!isset($tabs[$id]))return $url;
        if(($tabs[$id]['type']??'text')==='link')return esc_url($tabs[$id]['content']);
        $s=self::settings();$base=self::valid_page($s['page'])?get_permalink($s['page']):wc_get_page_permalink('myaccount');
        return add_query_arg('tosee_tab',$id,$base);
    }
    static function content(){
        $id=self::selected();if(!$id||!self::ready())return;
        $tab=self::extras()[$id];echo '<section class="tosee-account-tab"><h2>'.esc_html($tab['title']).'</h2>';
        if(($tab['type']??'text')==='phone'){
            $phone=Tosee_SMS_Auth::user_phone(get_current_user_id());
            if($phone){echo '<p>شماره تأییدشده حساب شما:</p><p dir="ltr" data-tsa-current-phone>'.esc_html($phone).'</p>';Tosee_SMS_Account_Phone::form();}
            elseif(Tosee_SMS_Auth::privileged(get_current_user_id()))echo '<p>برای این حساب شمارهٔ تأییدشده ثبت نشده است. اتصال شماره برای حساب مدیر از این فرم انجام نمی‌شود.</p>';
            elseif(self::phone_login_ready())Tosee_SMS_Frontend::display_form();
            else echo '<p>برای این حساب شمارهٔ تأییدشده ثبت نشده است. ورود پیامکی در حال حاضر فعال نیست.</p>';
        }elseif(($tab['type']??'text')==='notifications')Tosee_SMS_Account_Experience::notifications();
        elseif(($tab['type']??'')==='recent')Tosee_SMS_Account_Experience::recent_products();
        elseif(($tab['type']??'')==='favorites')Tosee_SMS_Account_Experience::favorites();
        elseif(($tab['type']??'')==='reviews')Tosee_SMS_Account_Experience::reviews();
        elseif(($tab['type']??'text')==='finance')Tosee_SMS_Account_Records::finance();
        elseif(($tab['type']??'')==='security')Tosee_SMS_Account_Experience::security();
        elseif(($tab['type']??'text')==='shortcode'){
            static $rendering=false;
            if(!$rendering && self::valid_shortcode($tab['content'])){$rendering=true;try{echo do_shortcode($tab['content']);}finally{$rendering=false;}}else echo '<p>محتوای این بخش در حال حاضر در دسترس نیست.</p>';
        }else echo wp_kses_post(wpautop($tab['content']));
        echo '</section>';
    }
    static function valid_shortcode($text){
        if(!preg_match('/^\[([a-zA-Z0-9_-]+)(?:\s[^\[\]]*)?\s*\]$/D',trim($text),$m))return false;
        return shortcode_exists($m[1]) && !in_array($m[1],['tosee_account','woocommerce_my_account','tosee_login','tosee_login_button'],true);
    }
    static function save($posted){
        $raw=isset($posted['account'])&&is_array($posted['account'])?$posted['account']:[];$s=self::settings();
        foreach(['replace','phone','address_map'] as $key)$s[$key]=empty($raw[$key])?0:1;
        $s['page']=absint($raw['page']??0);unset($s['layout']);
        if($s['page'] && !self::valid_page($s['page']))Tosee_SMS_Admin::back('برگه باید منتشرشده و بدون رمز باشد و شورتکد [tosee_account] یا [woocommerce_my_account] داشته باشد.',false);
        if($s['replace'] && !$s['page'])Tosee_SMS_Admin::back('برای جایگزینی حساب، ابتدا برگه پنل را انتخاب کنید.',false);
        $dashboard=is_array($raw['dashboard']??null)?$raw['dashboard']:[];
        foreach(['welcome','orders','shortcuts'] as $key)$s['dashboard'][$key]=empty($dashboard[$key])?0:1;
        $title=sanitize_text_field(is_string($dashboard['title']??null)?$dashboard['title']:'');
        $s['dashboard']['title']=mb_substr($title?:'سلام، {name}',0,80);
        $s['dashboard']['intro']=mb_substr(sanitize_text_field(is_string($dashboard['intro']??null)?$dashboard['intro']:''),0,180);
        $experience=is_array($raw['experience']??null)?$raw['experience']:[];
        foreach(['promo','survey','review','inbox','legal_profile','finance','security','favorites','recent','reviews','returns','return_request_sms','return_status_sms','shipments','shipment_sms','deletion_requests','deletion_sms'] as $key)$s['experience'][$key]=empty($experience[$key])?0:1;
        foreach(['promo_title'=>80,'promo_text'=>180,'survey_question'=>180] as $key=>$limit)$s['experience'][$key]=mb_substr(sanitize_text_field(is_string($experience[$key]??null)?$experience[$key]:$s['experience'][$key]),0,$limit);
        $s['experience']['coupon']=mb_substr(preg_replace('/[^a-zA-Z0-9-]/','',is_string($experience['coupon']??null)?$experience['coupon']:''),0,40);
        $s['experience']['promo_url']=esc_url_raw(is_string($experience['promo_url']??null)?$experience['promo_url']:'',['https','http']);
        $s['experience']['review_delay']=max(1,min(30,absint($experience['review_delay']??3)));
        $s['experience']['review_template']=Tosee_SMS_Admin::str($experience,'review_template');
        if($s['experience']['review'] && !preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['experience']['review_template']))Tosee_SMS_Admin::back('برای پیامک درخواست دیدگاه، نام دقیق الگوی تأییدشدهٔ طوسی را وارد کنید.',false);
        $s['experience']['return_days']=max(1,min(90,absint($experience['return_days']??7)));
        foreach (self::account_sms_options() as [$toggle,$template,$feature]) {
            $s['experience'][$template]=Tosee_SMS_Admin::str($experience,$template);
            $name=$s['experience'][$template];
            if (($name!=='' || ($s['experience'][$toggle] && ($feature==='' || $s['experience'][$feature]))) && !preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$name)) {
                Tosee_SMS_Admin::back('برای پیامک فعال، نام معتبر الگوی تأییدشده را وارد کنید.',false);
            }
        }
        $s['enabled']=empty($raw['enabled'])?0:1;
        // Shared palette is saved exclusively by Design.
        $s['hidden']=[];$s['labels']=[];
        foreach(self::defaults() as $key=>$label){if(empty($raw['visible'][$key]))$s['hidden'][]=$key;$s['labels'][$key]=mb_substr(Tosee_SMS_Admin::str((array)($raw['labels']??[]),$key,$label),0,60);}
        $s['header_hidden']=[];unset($s['experience']['accessibility']);
        $s['tabs']=[];
        foreach(array_slice((array)($raw['tabs']??[]),0,8,true) as $index=>$tab){
            if(!is_array($tab))continue;if(empty($tab['enabled'])){if(isset(self::settings()['tabs']['custom-'.absint($index)]))$s['tabs']['custom-'.absint($index)]=array_merge(self::settings()['tabs']['custom-'.absint($index)],['enabled'=>0]);continue;}
            $title=mb_substr(Tosee_SMS_Admin::str($tab,'title'),0,60);if($title==='')Tosee_SMS_Admin::back('عنوان آیتم فعال را وارد کنید.',false);
            $id='custom-'.absint($index);$type=in_array($tab['type']??'text',['text','link','shortcode'],true)?($tab['type']??'text'):'text';
            $content=is_string($tab['content']??null)?$tab['content']:'';
            if($type==='link'){$content=esc_url_raw($content,['https','http']);if(!$content)Tosee_SMS_Admin::back('آدرس آیتم باید لینک معتبر http یا https باشد.',false);}
            elseif($type==='shortcode'){if(!self::valid_shortcode($content))Tosee_SMS_Admin::back('یک شورتکد ثبت‌شده و مستقل وارد کنید؛ شورتکد پنل یا ورود در تب مجاز نیست.',false);$content=wp_kses_post($content);}
            else $content=wp_kses_post($content);
            $s['tabs'][$id]=['title'=>$title,'type'=>$type,'content'=>$content];
        }
        update_option('tosee_sms_account',$s,false);
        Tosee_SMS_Admin::back(self::conflicts()?'تنظیمات ذخیره شد؛ به دلیل تداخل احتمالی، تغییرات پنل اجرا نمی‌شود.':'تنظیمات پنل ووکامرس ذخیره شد.',true);
    }
    static function panel(){require TOSEE_SMS_DIR.'modules/woocommerce/account-settings.php';}
}
