<?php
defined('ABSPATH') || exit;
/** Independent order documents; no theme templates or global frontend assets. */
class Tosee_SMS_Invoices {
    static function settings(){$stored=(array)get_option('tosee_sms_invoices',[]);return wp_parse_args($stored,['enabled'=>0,'mode'=>'simple','seller'=>'','phone'=>'','address'=>'','postcode'=>'','national'=>'','economic'=>'','registration'=>'','logo'=>'','stamp_id'=>0,'signature_id'=>0,'invoice_theme'=>'grid','label_theme'=>'frame','label_enabled'=>!empty($stored['enabled'])?1:0,'sms_template'=>'']);}
    static function enabled(){return !empty(self::settings()['enabled']);}
    static function label_enabled(){return !empty(self::settings()['label_enabled']);}
    static function label_available($o){return self::label_enabled() && ($o->get_shipping_address_1() || ($o->needs_shipping_address() && $o->get_billing_address_1()));}
    static function themes($type){return $type==='label'
        ?['frame'=>'قاب‌دار','airmail'=>'حاشیهٔ پستی','split'=>'دو تکه']
        :['grid'=>'جدولی','minimal'=>'ساده','accent'=>'رنگی ملایم'];}
    static function theme($type,$value){$themes=self::themes($type);return is_string($value)&&isset($themes[$value])?$value:array_key_first($themes);}
    static function image($id){
        $id=absint($id);
        if(!$id||!in_array(get_post_mime_type($id),['image/jpeg','image/png','image/webp'],true))return '';
        return wp_get_attachment_image_url($id,'medium')?:'';
    }
    static function boot(){
        // Parent menu is registered at priority 10; register its child afterwards.
        add_action('admin_menu',[__CLASS__,'register_menu'],30);
        add_action('admin_post_tosee_invoice_settings',[__CLASS__,'save_settings']);
        add_action('template_redirect',[__CLASS__,'route'],0);
        add_action('woocommerce_payment_complete',[__CLASS__,'paid'],40);
        add_action('woocommerce_order_status_changed',function($id){$o=wc_get_order($id);if($o&&$o->is_paid())self::paid($id);},40);
        add_filter('woocommerce_my_account_my_orders_actions',function($a,$o){if(self::enabled()&&$o->is_paid())$a['tosee-invoice']=['url'=>self::url($o),'name'=>'مشاهده فاکتور'];return $a;},30,2);
        add_action('woocommerce_order_details_after_order_table',[__CLASS__,'customer_link'],35);
        add_action('woocommerce_admin_order_data_after_order_details',function($o){
            if(!current_user_can('manage_woocommerce'))return;
            if(self::label_available($o))echo '<p><a target="_blank" rel="noopener" href="'.esc_url(self::url($o,'label')).'">چاپ برچسب ارسال</a></p>';
            if(self::enabled()&&$o->is_paid())echo '<p><a target="_blank" rel="noopener" href="'.esc_url(self::url($o)).'">مشاهده فاکتور</a></p>';
        });
        add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
        add_filter('woocommerce_checkout_fields',[__CLASS__,'classic_fields'],80);
        add_action('woocommerce_after_checkout_validation',function($d,$errors){if(self::enabled())self::validate($d,self::requested($d),$errors);},80,2);
        add_action('woocommerce_checkout_create_order',function($o,$d){if(self::enabled())self::save_buyer($o,$d,self::requested($d));},80,2);
        add_action('woocommerce_init',[__CLASS__,'blocks']);
        add_action('wp_enqueue_scripts',function(){if(self::enabled()&&self::settings()['mode']==='choice'&&function_exists('is_checkout')&&is_checkout()){
                wp_enqueue_script('tosee-invoice-checkout',TOSEE_SMS_URL.'assets/invoice-checkout.js',[],TOSEE_SMS_VERSION,true);
                wp_localize_script('tosee-invoice-checkout','ToseeInvoiceCheckout',['hasCompanyAddress'=>(bool)Tosee_SMS_Account_Experience::company_address(get_current_user_id())]);
            }});
        add_action('woocommerce_store_api_checkout_update_order_from_request',[__CLASS__,'save_blocks'],80,2);
        add_filter('tosee_sms_order_variables',function($data,$o){if(self::enabled()&&$o->is_paid())$data['invoice_url']=self::sms_url($o);return $data;},20,2);
    }
    static function register_menu(){return add_submenu_page('tosee-sms','فاکتور و برچسب ارسال','فاکتور و برچسب ارسال','manage_woocommerce','tosee-invoices',[__CLASS__,'admin']);}
    static function url($o,$type='invoice',$signed=false){$args=['tosee_document'=>$type,'order'=>$o->get_id()];if($signed){$args['until']=time()+7*DAY_IN_SECONDS;$args['sig']=self::signature($o,$args['until']);}else $args['_tosee_document_nonce']=wp_create_nonce('tosee_document:'.$type.':'.$o->get_id());return add_query_arg($args,home_url('/'));}
    static function signature($o,$until){return hash_hmac('sha256','invoice|'.$o->get_id().'|'.$until.'|'.$o->get_order_key(),wp_salt('auth'));}
    static function access($o,$type,$q){
        if(current_user_can('manage_woocommerce'))return true;
        if($type!=='invoice')return false;
        if(is_user_logged_in() && (int)$o->get_customer_id()===get_current_user_id())return true;
        return is_int($q['until']??null)&&is_string($q['sig']??null)&&self::signed_invoice($o,$q['until'],$q['sig']);
    }
    static function signed_invoice($o,$until,$signature){
        return $until>=time()&&$until<=time()+7*DAY_IN_SECONDS&&hash_equals(self::signature($o,$until),$signature);
    }
    // Compact, expiring invoice-only bearer link. Existing signed URLs still work.
    static function sms_signature($o,$until){
        return substr(hash_hmac('sha256','invoice-sms-v1|'.$o->get_id().'|'.$until.'|'.$o->get_order_key(),wp_salt('auth')),0,32);
    }
    static function sms_url($o){
        $until=time()+7*DAY_IN_SECONDS;
        return add_query_arg('tsinv',$o->get_id().'-'.$until.'-'.self::sms_signature($o,$until),home_url('/'));
    }
    static function sms_order($token){
        if(!is_string($token)||!preg_match('/^([1-9][0-9]{0,18})-([1-9][0-9]{0,9})-([0-9a-f]{32})$/D',$token,$parts))return false;
        $id=(int)$parts[1];$until=(int)$parts[2];$now=time();
        if((string)$id!==$parts[1]||(string)$until!==$parts[2]||$until<$now||$until>$now+7*DAY_IN_SECONDS)return false;
        $o=wc_get_order($id);
        return $o&&hash_equals(self::sms_signature($o,$until),$parts[3])?$o:false;
    }
    static function customer_link($o){if(self::enabled()&&$o->is_paid()&&self::access($o,'invoice',[]))echo '<p><a class="button" href="'.esc_url(self::url($o)).'">مشاهده فاکتور</a></p>';}
    static function requested($d){$m=self::settings()['mode'];return $m==='complete'||($m==='choice'&&!empty($d['billing_tosee_invoice_request']));}
    static function classic_fields($f){if(!self::enabled())return $f;$m=self::settings()['mode'];if($m==='simple')return $f;
        if(!isset($f['billing']['billing_tosee_customer_type'])){$f['billing']['billing_tosee_customer_type']=['type'=>'select','label'=>'نوع خریدار','options'=>['individual'=>'حقیقی','legal'=>'حقوقی'],'priority'=>120,'required'=>false];foreach(self::buyer_fields() as $k=>$label)$f['billing']['billing_tosee_'.$k]=['type'=>'text','label'=>$label,'required'=>false,'priority'=>121];}
        if(!isset($f['billing']['billing_company']))$f['billing']['billing_company']=['type'=>'text','label'=>'نام شرکت','required'=>false,'priority'=>122];
        if($m==='choice')$f['billing']['billing_tosee_invoice_request']=['type'=>'checkbox','label'=>'برای این سفارش صورتحساب کامل می‌خواهم','required'=>false,'priority'=>125];return $f;
    }
    static function buyer_fields(){return ['national_id'=>'کد ملی خریدار حقیقی','company_national_id'=>'شناسه ملی شرکت','economic_code'=>'کد اقتصادی','registration_number'=>'شماره ثبت'];}
    static function validate($d,$full,$errors){if(!$full)return;$legal=($d['billing_tosee_customer_type']??'individual')==='legal';
        $address_fields=['billing_address_1'=>'نشانی صورتحساب','billing_postcode'=>'کد پستی'];
        if($legal&&Tosee_SMS_Account_Experience::company_address(get_current_user_id(),Tosee_SMS_Core::digits((string)($d['billing_tosee_company_national_id']??''))))$address_fields=[];
        foreach(($legal?['billing_company'=>'نام شرکت','billing_tosee_company_national_id'=>'شناسه ملی شرکت']:['billing_first_name'=>'نام','billing_last_name'=>'نام خانوادگی','billing_tosee_national_id'=>'کد ملی'])+ $address_fields+['billing_phone'=>'شماره تماس'] as $k=>$label)if(trim((string)($d[$k]??''))==='')$errors->add('tosee_invoice_'.$k,'برای فاکتور کامل، '.$label.' را تکمیل کنید.');
        $id=Tosee_SMS_Core::digits((string)($d[$legal?'billing_tosee_company_national_id':'billing_tosee_national_id']??''));if($id!==''&&($legal?!preg_match('/^[0-9]{11}$/D',$id):!Tosee_SMS_Account_Experience::valid_national_id($id)))$errors->add('tosee_invoice_id','شناسه هویتی خریدار معتبر نیست.');
    }
    static function save_buyer($o,$d,$full){$o->update_meta_data('_tosee_invoice_full',(int)$full);$o->update_meta_data('_tosee_customer_type',($d['billing_tosee_customer_type']??'individual')==='legal'?'legal':'individual');foreach(self::buyer_fields() as $k=>$label)if(isset($d['billing_tosee_'.$k]))$o->update_meta_data('_tosee_'.$k,sanitize_text_field(Tosee_SMS_Core::digits((string)$d['billing_tosee_'.$k])));}
    static function blocks(){if(!self::enabled()||self::settings()['mode']==='simple'||!function_exists('woocommerce_register_additional_checkout_field'))return;
        if(!(Tosee_SMS_Account::ready()&&!empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))){woocommerce_register_additional_checkout_field(['id'=>'tosee/customer-type','location'=>'order','type'=>'select','label'=>'نوع خریدار','required'=>false,'options'=>[['value'=>'individual','label'=>'حقیقی'],['value'=>'legal','label'=>'حقوقی']]]);foreach(self::buyer_fields()+['company'=>'نام شرکت'] as $k=>$label)woocommerce_register_additional_checkout_field(['id'=>'tosee/'.str_replace('_','-',$k),'location'=>'order','type'=>'text','label'=>$label,'required'=>false]);}
        if(self::settings()['mode']==='choice')woocommerce_register_additional_checkout_field(['id'=>'tosee/invoice-request','location'=>'order','type'=>'checkbox','label'=>'برای این سفارش صورتحساب کامل می‌خواهم','required'=>false]);
    }
    static function save_blocks($o,$r){if(!self::enabled())return;$a=(array)$r->get_param('additional_fields');$d=(array)$r->get_param('billing_address');$data=[];foreach($d as $k=>$v)if(is_scalar($v))$data['billing_'.$k]=$v;foreach(self::buyer_fields()+['customer_type'=>'','company'=>''] as $k=>$label){$v=$a['tosee/'.str_replace('_','-',$k)]??'';if(is_scalar($v))$data[$k==='company'?'billing_company':'billing_tosee_'.$k]=$v;}$data['billing_tosee_invoice_request']=!empty($a['tosee/invoice-request']);$full=self::requested($data);$errors=new WP_Error();self::validate($data,$full,$errors);if($errors->has_errors())throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('tosee_invoice_invalid',esc_html($errors->get_error_message()),400);if(!empty($data['billing_company']))$o->set_billing_company(sanitize_text_field($data['billing_company']));self::save_buyer($o,$data,$full);}
    static function snapshot($o){$s=self::settings();$items=[];foreach($o->get_items('line_item') as $i)$items[]=['name'=>$i->get_name(),'qty'=>$i->get_quantity(),'subtotal'=>$i->get_subtotal(),'total'=>$i->get_total(),'tax'=>$i->get_total_tax()];$totals=[];foreach($o->get_order_item_totals() as $r)$totals[]=['label'=>wp_strip_all_tags($r['label']),'value'=>wp_kses_post($r['value'])];$ids=[];foreach(self::buyer_fields() as $k=>$label)$ids[$label]=(string)$o->get_meta('_tosee_'.$k);
        $type=$o->get_meta('_tosee_customer_type');
        $company_address=$type==='legal'?$o->get_meta('_'.Tosee_SMS_Account_Experience::COMPANY_ADDRESS):[];
        $has_company_address=is_array($company_address)&&!empty($company_address['address'])&&!empty($company_address['postcode']);
        return ['version'=>2,'theme'=>self::theme('invoice',$s['invoice_theme']),'stamp'=>self::image($s['stamp_id']),'signature'=>self::image($s['signature_id']),'number'=>'TS-'.$o->get_id(),'date'=>time(),'full'=>(bool)$o->get_meta('_tosee_invoice_full'),'seller'=>array_intersect_key($s,array_flip(['seller','phone','address','postcode','national','economic','registration','logo'])),'buyer'=>['name'=>$o->get_formatted_billing_full_name(),'phone'=>$o->get_billing_phone(),'company'=>$o->get_billing_company(),'type'=>$type,'address'=>$has_company_address?Tosee_SMS_Account_Experience::company_address_display($company_address):self::address_text($o->get_formatted_billing_address()),'postcode'=>$has_company_address?$company_address['postcode']:$o->get_billing_postcode(),'ids'=>$ids],'items'=>$items,'totals'=>$totals,'currency'=>$o->get_currency(),'payment'=>$o->get_payment_method_title()];
    }
    static function issue($o){if(!self::enabled()||!$o->is_paid())return false;$key='invoice:'.$o->get_id();if(!Tosee_SMS_Core::lock($key,30))return false;try{$fresh=wc_get_order($o->get_id());$doc=$fresh->get_meta('_tosee_invoice_document');if(is_array($doc)&&!empty($doc['number']))return $doc;$doc=self::snapshot($fresh);$fresh->update_meta_data('_tosee_invoice_document',$doc);$fresh->save();return $doc;}finally{Tosee_SMS_Core::unlock($key);}}
    static function paid($id){if(!self::enabled())return;$o=wc_get_order($id);if(!$o||!$o->is_paid()||!self::issue($o))return;$s=self::settings();if($s['sms_template']&&Tosee_SMS_Admin::setup_ready())Tosee_SMS_Notifications::enqueue('invoice:'.$id,'invoice_ready',$o->get_billing_phone(),$s['sms_template'],['token'=>(string)$o->get_order_number(),'token3'=>self::sms_url($o)],0,$id,0,0,true);}
    static function route(){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document access is authorized by order ownership, an action-specific nonce and ownership/capability, or a signed invoice link; a session nonce would invalidate shared links.
        $short=isset($_GET['tsinv']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document access is authorized by order ownership, an action-specific nonce and ownership/capability, or a signed invoice link; a session nonce would invalidate shared links.
        if(!$short&&!isset($_GET['tosee_document']))return;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Use the cache interoperability constant so private order and recovery pages are not cached.
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        if($short){
            if(!self::enabled())wp_die('سند در دسترس نیست.','',['response'=>404]);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document access is authorized by order ownership, an action-specific nonce and ownership/capability, or a signed invoice link; a session nonce would invalidate shared links.
            $type='invoice';$o=self::sms_order(is_string($_GET['tsinv'])?sanitize_text_field(wp_unslash($_GET['tsinv'])):'');
            if(!$o)wp_die('پیوند فاکتور نامعتبر یا منقضی شده است.','',['response'=>403]);
        }else{
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document access is authorized by order ownership, an action-specific nonce and ownership/capability, or a signed invoice link; a session nonce would invalidate shared links.
            $type=is_string($_GET['tosee_document'])?sanitize_key(wp_unslash($_GET['tosee_document'])):'';
            if(!is_string($type)||!in_array($type,['invoice','label'],true))wp_die('سند در دسترس نیست.','',['response'=>404]);
            if(($type==='invoice'&&!self::enabled())||($type==='label'&&!self::label_enabled()))wp_die('سند در دسترس نیست.','',['response'=>404]);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document access is authorized by order ownership, an action-specific nonce and ownership/capability, or a signed invoice link; a session nonce would invalidate shared links.
            $id=is_string($_GET['order']??null)?absint(wp_unslash($_GET['order'])):0;
            $o=wc_get_order($id);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document access is authorized by order ownership, an order key or a signed link; a session nonce would invalidate shared links.
            $nonce=is_string($_GET['_tosee_document_nonce']??null)?sanitize_text_field(wp_unslash($_GET['_tosee_document_nonce'])):'';
            $authorized=false;
            if($o){
                if(wp_verify_nonce($nonce,'tosee_document:'.$type.':'.$id))$authorized=self::access($o,$type,[]);
            }
            if($o&&!$authorized&&$type==='invoice'){
                // Legacy SMS links use a time-limited server-generated bearer signature.
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Signed invoice link for recipients without a login session.
                $until=is_string($_GET['until']??null)?absint(wp_unslash($_GET['until'])):0;
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Signed invoice link for recipients without a login session.
                $sig=is_string($_GET['sig']??null)?sanitize_text_field(wp_unslash($_GET['sig'])):'';
                $authorized=self::signed_invoice($o,$until,$sig);
            }
            if(!$authorized)wp_die('دسترسی به سند مجاز نیست؛ پیوند تازه را از سفارش باز کنید.','',['response'=>403]);
        }
        if($type==='label'&&!self::label_available($o))wp_die('نشانی ارسال این سفارش ثبت نشده است.','',['response'=>404]);
        $doc=$type==='invoice'?self::issue($o):self::label_data($o);
        if($type==='invoice'&&!$doc)wp_die('فاکتور این سفارش هنوز صادر نشده است.','',['response'=>409]);
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Type: text/html; charset=utf-8');
        self::render($o,$doc,$type);exit;
    }
    static function address_text($html){return trim(wp_specialchars_decode(wp_strip_all_tags(preg_replace('~<br\s*/?>~i',"\n",(string)$html)),ENT_QUOTES));}
    static function seller_brand($seller){return ($seller['seller']??'')?:get_bloginfo('name');}
    static function label_data($o){
        $s=self::settings();
        $shipping=(bool)$o->get_shipping_address_1();
        $name=$shipping?$o->get_formatted_shipping_full_name():$o->get_formatted_billing_full_name();
        $address=$shipping?$o->get_formatted_shipping_address():$o->get_formatted_billing_address();
        return ['theme'=>self::theme('label',$s['label_theme']),'seller'=>$s,'number'=>$o->get_order_number(),'barcode_id'=>(string)$o->get_id(),
            'buyer'=>['name'=>$name?:$o->get_formatted_billing_full_name(),'address'=>self::address_text($address),
                'postcode'=>$shipping?$o->get_shipping_postcode():$o->get_billing_postcode(),
                'phone'=>($shipping&&method_exists($o,'get_shipping_phone')?$o->get_shipping_phone():'')?:$o->get_billing_phone()],
            'shipping'=>$o->get_shipping_method(),'payment'=>$o->get_payment_method_title()];
    }
    static function sheet($d,$type,$order_number,$preview=false,$order=null){
        $theme=self::theme($type,$d['theme']??($type==='invoice'?'minimal':'frame'));
        if($type==='label')require TOSEE_SMS_DIR.'templates/documents/shipping-label.php';
        else require TOSEE_SMS_DIR.'templates/documents/invoice.php';
    }
    static function render($o,$d,$type){
        wp_enqueue_style('tosee-invoices',TOSEE_SMS_URL.'assets/invoices.css',[],TOSEE_SMS_VERSION);
        ?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>سند سفارش <?php echo esc_html((string)$o->get_order_number()); ?></title><?php wp_print_styles('tosee-invoices'); ?></head>
<body class="ti-print-page"><nav class="ti-print-actions" aria-label="چاپ سند"><button type="button" onclick="window.print()">چاپ / ذخیره PDF</button></nav>
<?php self::sheet($d,$type,$o->get_order_number(),false,$o); ?>
</body></html><?php
    }
    /** Code 39 digits, including start/stop and quiet zones. Internal ID, not a postal tracking code. */
    static function barcode($v){$v=preg_replace('/[^0-9]/','',is_scalar($v)?(string)$v:'');$patterns=['0'=>'nnnwwnwnn','1'=>'wnnwnnnnw','2'=>'nnwwnnnnw','3'=>'wnwwnnnnn','4'=>'nnnwwnnnw','5'=>'wnnwwnnnn','6'=>'nnwwwnnnn','7'=>'nnnwnnwnw','8'=>'wnnwnnwnn','9'=>'nnwwnnwnn','*'=>'nwnnwnwnn'];$x=16;$bars='';foreach(str_split('*'.$v.'*') as $char){foreach(str_split($patterns[$char]) as $i=>$w){$width=$w==='w'?3:1;if($i%2===0)$bars.='<rect x="'.$x.'" y="0" width="'.$width.'" height="45"/>';$x+=$width;}$x++;}return '<svg class="barcode" role="img" aria-label="بارکد شناسه سفارش" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.($x+16).' 45">'.$bars.'</svg>';}
    static function assets($hook){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $tab=is_string($_GET['tab']??null)?sanitize_key(wp_unslash($_GET['tab'])):'';
        if(!(($hook==='toplevel_page_tosee-sms'&&$tab==='invoices')||$hook==='tosee-sms_page_tosee-invoices')||!current_user_can('manage_woocommerce'))return;
        if(current_user_can('upload_files'))wp_enqueue_media();
        wp_enqueue_style('tosee-invoices',TOSEE_SMS_URL.'assets/invoices.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_style('tosee-invoice-admin',TOSEE_SMS_URL.'assets/invoice-admin.css',['tosee-invoices'],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-invoice-admin',TOSEE_SMS_URL.'assets/invoice-admin.js',[],TOSEE_SMS_VERSION,true);
    }
    static function save_settings(){
        if(!current_user_can('manage_woocommerce'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);
        check_admin_referer('tosee_invoice_settings');
        $raw=wp_unslash($_POST);$s=self::settings();
        foreach(['enabled','label_enabled'] as $key)$s[$key]=empty($raw[$key])?0:1;
        $s['mode']=in_array($raw['mode']??'',['simple','complete','choice'],true)?$raw['mode']:'simple';
        foreach(['invoice','label'] as $type)$s[$type.'_theme']=self::theme($type,$raw[$type.'_theme']??$s[$type.'_theme']);
        foreach(['seller','phone','address','postcode','national','economic','registration','sms_template'] as $k)$s[$k]=mb_substr(sanitize_text_field(is_scalar($raw[$k]??null)?(string)$raw[$k]:''),0,500);
        $s['logo']=esc_url_raw(is_string($raw['logo']??null)?$raw['logo']:'',['http','https']);
        if(current_user_can('upload_files'))foreach(['stamp_id','signature_id'] as $key){
            $id=is_scalar($raw[$key]??null)?absint($raw[$key]):0;
            if($id&&!self::image($id))wp_die('تصویر مهر یا امضا باید یک تصویر PNG، JPG یا WebP از کتابخانهٔ رسانه باشد.','',['response'=>400]);
            $s[$key]=$id;
        }
        if($s['enabled']&&(!$s['seller']||!$s['phone']))wp_die('نام و تلفن فروشنده را تکمیل کنید.','',['response'=>400]);
        if($s['enabled']&&$s['mode']!=='simple'&&(!$s['address']||!$s['postcode']||!$s['national']))wp_die('برای صورتحساب کامل، نشانی، کدپستی و شناسه فروشنده را تکمیل کنید.','',['response'=>400]);
        if($s['sms_template']&&!preg_match('/^[A-Za-z0-9-]{1,100}$/D',$s['sms_template']))wp_die('نام الگوی پیامک معتبر نیست.','',['response'=>400]);
        update_option('tosee_sms_invoices',$s,false);
        wp_safe_redirect(Tosee_SMS_Admin::url('invoices',['saved'=>1]));exit;
    }
    static function preview_data($s,$type){
        $buyer=['name'=>'خریدار نمونه','phone'=>'۰۹۱۲۳۴۵۶۷۸۹','company'=>'','type'=>'individual','address'=>"تهران، خیابان نمونه، پلاک ۲۱\nواحد ۴",'postcode'=>'۱۲۳۴۵۶۷۸۹۰','ids'=>['کد ملی خریدار حقیقی'=>'۰۰۰۰۰۰۰۰۰۰']];
        if($type==='label')return ['theme'=>self::theme('label',$s['label_theme']),'number'=>'۱۰۴۲','barcode_id'=>'1042','seller'=>$s,'buyer'=>$buyer,'shipping'=>'پست پیشتاز','payment'=>'پرداخت آنلاین'];
        $currency=get_woocommerce_currency();$price=fn($amount)=>wc_price($amount,['currency'=>$currency]);
        return ['theme'=>self::theme('invoice',$s['invoice_theme']),'number'=>'TS-1042','date'=>time(),'full'=>$type==='complete','seller'=>$s,'buyer'=>$buyer,
            'stamp'=>self::image($s['stamp_id']),'signature'=>self::image($s['signature_id']),
            'items'=>[['name'=>'کالای نمونه','qty'=>1,'subtotal'=>1200000,'total'=>1150000,'tax'=>115000],['name'=>'بستهٔ لوازم جانبی','qty'=>2,'subtotal'=>400000,'total'=>400000,'tax'=>40000]],
            'totals'=>[['label'=>'جمع کالاها','value'=>$price(1600000)],['label'=>'تخفیف','value'=>$price(50000)],['label'=>'هزینهٔ ارسال','value'=>$price(65000)],['label'=>'مالیات','value'=>$price(155000)],['label'=>'مبلغ نهایی','value'=>$price(1770000)]],
            'currency'=>$currency,'payment'=>'پرداخت آنلاین'];
    }
    static function admin(){
        if(!current_user_can('manage_woocommerce'))return;
        $s=self::settings();
        require TOSEE_SMS_DIR.'templates/admin/invoice-studio.php';
    }
}
