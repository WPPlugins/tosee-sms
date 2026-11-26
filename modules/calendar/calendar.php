<?php
/** Jalali presentation for owned fields; external adapters are opt-in. Storage remains canonical. */
defined('ABSPATH') || exit;
class Tosee_SMS_Calendar {
    static function settings(){return wp_parse_args((array)get_option('tosee_sms_calendar',[]),['enabled'=>0,'blog'=>0,'woo'=>0,'forms'=>0,'jet'=>0,'digits'=>0,'cf7_forms'=>0,'jet_forms'=>0,'woo_forms'=>0]);}
    static function enabled(){return true;} // Tosee-owned dates are always Jalali; enabled option gates external adapters only.
    static function boot(){
        add_action('admin_menu',function(){add_submenu_page('tosee-sms','تاریخ شمسی','تاریخ شمسی','manage_options','tosee-calendar',[__CLASS__,'admin']);},30);
        add_action('admin_post_tosee_calendar_settings',[__CLASS__,'save']);
        add_shortcode('tosee_date',function($a){$a=shortcode_atts(['value'=>'now','format'=>'Y/m/d'],$a);return esc_html(self::value($a['value'],$a['format']));});
        add_action('jet-engine/callbacks/register',function($c){if(self::active('jet'))$c->register_callback('tosee_sms_jalali_value','تاریخ شمسی طوسی',['format'=>['label'=>'قالب تاریخ','type'=>'text','default'=>'Y/m/d']]);});
        foreach(['get_the_date','get_the_modified_date'] as $hook)add_filter($hook,function($out,$format,$post)use($hook){if(!self::active('blog'))return $out;$p=get_post($post);if(!$p)return $out;return self::value($hook==='get_the_date'?$p->post_date:$p->post_modified,$format?:get_option('date_format'),$out);},20,3);
        add_filter('get_comment_date',function($out,$format,$comment){return self::active('blog')?self::value($comment->comment_date,$format?:get_option('date_format'),$out):$out;},20,3);
        // WooCommerce applies these property filters in "view" context only.
        // Decorate the displayed date; leave the stored object and WordPress's clock alone.
        if(class_exists('WC_DateTime')){
            require_once __DIR__.'/woo-display-date.php';
            $dates=[
                'order'=>['date_created','date_modified','date_paid','date_completed'],
                'order_refund'=>['date_created','date_modified'],
                'coupon'=>['date_created','date_modified','date_expires'],
                'product'=>['date_created','date_modified','date_on_sale_from','date_on_sale_to'],
                'product_variation'=>['date_created','date_modified','date_on_sale_from','date_on_sale_to'],
                'customer'=>['date_created','date_modified'],
            ];
            foreach($dates as $type=>$properties){
                foreach($properties as $property)add_filter('woocommerce_'.$type.'_get_'.$property,[__CLASS__,'woo_view_date'],20);
            }
        }
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],5);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        add_action('admin_enqueue_scripts',function(){if(isset($_GET['page'])&&$_GET['page']==='tosee-sms')self::assets();},5);
    }
    static function woo_view_date($date){
        if(!($date instanceof WC_DateTime)||get_class($date)!=='WC_DateTime')return $date;
        if((defined('REST_REQUEST')&&REST_REQUEST)||(defined('XMLRPC_REQUEST')&&XMLRPC_REQUEST)||(did_action('wp')&&is_feed()))return $date;
        $external=self::settings();
        $enabled=!empty($external['enabled'])&&!empty($external['woo']);
        if(!$enabled){
            if(is_admin()||!did_action('wp'))return $date;
            $account=is_account_page()&&class_exists('Tosee_SMS_Account')&&Tosee_SMS_Account::ready();
            $checkout=is_checkout()&&class_exists('Tosee_SMS_Commerce')&&Tosee_SMS_Commerce::styled();
            if(!$account&&!$checkout)return $date;
        }
        return Tosee_SMS_Woo_Display_Date::from_wc($date);
    }
    static function active($area){return !empty(self::settings()['enabled'])&&!empty(self::settings()[$area])&&!(defined('REST_REQUEST')&&REST_REQUEST)&&!(defined('XMLRPC_REQUEST')&&XMLRPC_REQUEST)&&!(function_exists('is_feed')&&is_feed());}
    static function assets(){
        wp_enqueue_style('tosee-calendar',TOSEE_SMS_URL.'assets/calendar.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-calendar',TOSEE_SMS_URL.'assets/calendar.js',[],TOSEE_SMS_VERSION,true);
        $s=self::settings();$legacy=!empty($s['enabled'])&&!empty($s['forms']);
        wp_localize_script('tosee-calendar','ToseeCalendar',['cf7'=>self::active('cf7_forms')||$legacy,'jet'=>self::active('jet_forms')||$legacy,'woo'=>self::active('woo_forms')||$legacy,'manual'=>self::active('forms'),'today'=>(new DateTimeImmutable('now',wp_timezone()))->format('Y-m-d')]);
    }
    static function raw_local($format,$timestamp){return (new DateTimeImmutable('@'.(int)$timestamp))->setTimezone(wp_timezone())->format($format);}
    static function iso($v,$datetime=false){
        if(!is_string($v))return false;$v=self::latin(trim($v));if($v==='')return '';
        $format=$datetime?'Y-m-d\TH:i':'Y-m-d';$pattern=$datetime?'/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D':'/^\d{4}-\d{2}-\d{2}$/D';
        if(!preg_match($pattern,$v))return false;$d=DateTimeImmutable::createFromFormat('!'.$format,$v,wp_timezone());$e=DateTimeImmutable::getLastErrors();return $d&&(!$e||!$e['warning_count']&&!$e['error_count'])&&$d->format($format)===$v?$v:false;
    }
    static function posted_iso($raw,$name,$datetime=false){
        $native=$raw[$name]??'';if($native===0)$native='';$proxy=$name.'_tosee_jalali';if(!array_key_exists($proxy,$raw))return self::iso($native,$datetime);
        if(!is_string($raw[$proxy]))return false;$v=self::latin(trim($raw[$proxy]));if($v==='')return $native===''?'':false;
        if(!preg_match($datetime?'~^(\d{4}[/-]\d{1,2}[/-]\d{1,2})[ T](\d{2}:\d{2})$~D':'~^(\d{4}[/-]\d{1,2}[/-]\d{1,2})$~D',$v,$m))return false;
        $day=self::parse_input($m[1]);if(!$day)return false;$iso=$day.($datetime?'T'.$m[2]:'');$iso=self::iso($iso,$datetime);
        return $iso!==false&&$iso===self::iso($native,$datetime)?$iso:false;
    }

    static function latin($v){return strtr($v,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));}
    /** Arithmetic civil Jalali conversion; supported UI range 1200..1499 SH. */
    static function from_gregorian($gy,$gm,$gd){
        $gdm=[0,31,59,90,120,151,181,212,243,273,304,334];$gy2=$gm>2?$gy+1:$gy;
        $days=355666+365*$gy+intdiv($gy2+3,4)-intdiv($gy2+99,100)+intdiv($gy2+399,400)+$gd+$gdm[$gm-1];
        $jy=-1595+33*intdiv($days,12053);$days%=12053;$jy+=4*intdiv($days,1461);$days%=1461;
        if($days>365){$jy+=intdiv($days-1,365);$days=($days-1)%365;}
        return [$jy,$days<186?1+intdiv($days,31):7+intdiv($days-186,30),1+($days<186?$days%31:($days-186)%30)];
    }
    static function to_gregorian($jy,$jm,$jd){
        if($jy<1200||$jy>1499||$jm<1||$jm>12||$jd<1||$jd>31)return false;
        $original=[$jy,$jm,$jd];$jy+=1595;$days=-355668+365*$jy+intdiv($jy,33)*8+intdiv($jy%33+3,4)+$jd+($jm<7?($jm-1)*31:($jm-7)*30+186);
        $gy=400*intdiv($days,146097);$days%=146097;if($days>36524){$gy+=100*intdiv(--$days,36524);$days%=36524;if($days>=365)$days++;}
        $gy+=4*intdiv($days,1461);$days%=1461;if($days>365){$gy+=intdiv($days-1,365);$days=($days-1)%365;}$gd=$days+1;
        $months=[0,31,($gy%4===0&&$gy%100!==0)||$gy%400===0?29:28,31,30,31,30,31,31,30,31,30,31];for($gm=1;$gm<13&&$gd>$months[$gm];$gm++)$gd-=$months[$gm];
        return self::from_gregorian($gy,$gm,$gd)===$original?sprintf('%04d-%02d-%02d',$gy,$gm,$gd):false;
    }
    static function parse_input($v){if(!is_string($v)||!preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$~D',self::latin(trim($v)),$m))return false;return self::to_gregorian((int)$m[1],(int)$m[2],(int)$m[3]);}
    static function value($value,$format='Y/m/d',$fallback=''){
        if(!is_scalar($value)||!is_string($format)||strlen($format)>100)return $fallback;
        try{if((string)$value==='now')$dt=new DateTimeImmutable('now',wp_timezone());elseif(preg_match('/^-?\d{1,11}$/D',(string)$value))$dt=(new DateTimeImmutable('@'.$value))->setTimezone(wp_timezone());elseif(preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/D',(string)$value)){$dt=new DateTimeImmutable($value,wp_timezone());$e=DateTimeImmutable::getLastErrors();if($e&&($e['warning_count']||$e['error_count']))return $fallback;}else return $fallback;
        return self::enabled()?self::format($format,$dt->getTimestamp(),$dt->getTimezone()):$dt->format($format);}catch(Exception $e){return $fallback;}
    }
    static function display($format,$timestamp){return self::enabled()?self::format($format,$timestamp,wp_timezone()):wp_date($format,$timestamp);}
    static function format($format,$timestamp,$zone){
        $dt=(new DateTimeImmutable('@'.(int)$timestamp))->setTimezone($zone);[$y,$m,$d]=self::from_gregorian((int)$dt->format('Y'),(int)$dt->format('n'),(int)$dt->format('j'));
        // Machine-readable formats and unsupported week-number formats remain Gregorian.
        if($y<1200||$y>1499||str_contains($format,'\\T')||preg_match('/(?<!\\\\)[crUoWeIOPpTZ]/',$format))return $dt->format($format);
        $months=['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];$week=['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'];
        $leap=self::to_gregorian($y,12,30)!==false;$map=['Y'=>(string)$y,'y'=>substr((string)$y,-2),'m'=>sprintf('%02d',$m),'n'=>(string)$m,'d'=>sprintf('%02d',$d),'j'=>(string)$d,'F'=>$months[$m-1],'M'=>$months[$m-1],'l'=>$week[(int)$dt->format('w')],'D'=>$week[(int)$dt->format('w')],'t'=>(string)($m<7?31:($m<12?30:($leap?30:29))),'L'=>$leap?'1':'0','z'=>(string)(($m<7?($m-1)*31:186+($m-7)*30)+$d-1),'S'=>''];$out='';
        for($i=0;$i<strlen($format);$i++){if($format[$i]==='\\'&&isset($format[$i+1])){$out.=$format[++$i];continue;}$out.=$map[$format[$i]]??$dt->format($format[$i]);}
        return self::settings()['digits']?strtr($out,array_combine(range(0,9),preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY))):$out;
    }
    static function save(){if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_calendar');$s=[];foreach(array_keys(self::settings()) as $key)$s[$key]=isset($_POST[$key])&&$_POST[$key]==='1'?1:0;update_option('tosee_sms_calendar',$s,false);wp_safe_redirect(Tosee_SMS_Admin::url('calendar',['saved'=>1]));exit;}
    static function admin(){
        if(!current_user_can('manage_options'))return;$s=self::settings();
        echo '<div class="wrap" dir="rtl"><p><strong>داخل طوسی همیشه فعال است.</strong> تاریخ تولد، تاریخ‌های باشگاه، زمان پیگیری و تاریخ‌های نمایشی خود طوسی بدون نیاز به تنظیم، شمسی هستند. داده‌های ذخیره‌شده و زمان‌بندی استاندارد باقی می‌مانند.</p><h2>اثرگذاری روی بخش‌های بیرون طوسی</h2><p>این گزینه‌ها اختیاری‌اند. اگر پارسی‌دیت، ووکامرس فارسی یا تقویم دیگری همان بخش را مدیریت می‌کند، گزینهٔ مربوط در طوسی را خاموش بگذارید تا دو تقویم روی یک قسمت اجرا نشوند.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tosee_calendar_settings">';wp_nonce_field('tosee_calendar');
        foreach(['enabled'=>'فعال‌سازی تبدیل تاریخ بیرون طوسی','blog'=>'تاریخ نوشته‌ها، ویرایش و دیدگاه‌های وردپرس','woo'=>'تاریخ‌های نمایشی سفارش، بازپرداخت، محصول، کد تخفیف و مشتری ووکامرس','jet'=>'افزودن callback شمسی قابل انتخاب در JetEngine','cf7_forms'=>'انتخابگر شمسی برای ورودی‌های بومی date در Contact Form 7','jet_forms'=>'انتخابگر شمسی برای ورودی‌های بومی date در JetEngine و JetFormBuilder','woo_forms'=>'انتخابگر شمسی برای ورودی‌های date متعلق به فرم‌های ووکامرس','digits'=>'اعداد فارسی در خروجی‌های تاریخِ تبدیل‌شده'] as $k=>$label)echo '<p><label><input type="checkbox" name="'.esc_attr($k).'" value="1" '.checked($s[$k],1,false).'> '.esc_html($label).'</label></p>';
        submit_button('ذخیره تنظیمات سازگاری');echo '</form><p>خاموش‌کردن تبدیل بیرونی، تاریخ‌های خود طوسی را خاموش نمی‌کند. ورودی استاندارد اصلیِ فرم‌های بیرونی مقدار میلادی می‌گیرد؛ فقط ورودی قابل مشاهده شمسی است. ورودی‌هایی که از قبل انتخابگر شناخته‌شده دارند دوباره تبدیل نمی‌شوند.</p><p>برای JetEngine، callback «تاریخ شمسی طوسی» را روی فیلد دلخواه انتخاب کنید؛ تبدیل خودکار همهٔ فیلدهای اختصاصی یا React انجام نمی‌شود. برای خارج‌کردن یک ورودی بیرونی از تبدیل، <code>data-tosee-calendar="off"</code> بگذارید. بازهٔ انتخابگر: ۱۲۰۰ تا ۱۴۹۹ شمسی.</p></div>';
    }
}
function tosee_sms_jalali_value($value,$format='Y/m/d'){return Tosee_SMS_Calendar::value($value,$format);}
