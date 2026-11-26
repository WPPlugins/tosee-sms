<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/guides.php';
class Tosee_SMS_Admin {
    static function boot(){Tosee_SMS_Admin_Hooks::boot();}
    static function tour_state() {
        if(!current_user_can('manage_options')&&!current_user_can('manage_woocommerce'))Tosee_SMS_Diagnostics::json_error(['message'=>'دسترسی مجاز نیست.'],403);
        if(!check_ajax_referer('tosee_sms_tour','nonce',false))Tosee_SMS_Diagnostics::json_error(['message'=>'صفحه را تازه‌سازی کنید.'],403);
        $raw=wp_unslash($_POST);$section=self::str($raw,'section');$state=self::str($raw,'state');
        if(!isset(Tosee_Admin_Guides::sections()[$section],self::visible_tabs()[$section])||!in_array($state,['opened','done','dismissed'],true))Tosee_SMS_Diagnostics::json_error(['message'=>'راهنمای درخواستی معتبر نیست.'],400);
        update_user_meta(get_current_user_id(),'tosee_guide_seen_'.$section,$state);
        wp_send_json_success();
    }
    static function guard() { if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.'); check_admin_referer('tosee_sms_admin'); }
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized redirect tab is not a write; callers validate their own action nonce.
    static function back($message,$success=false) { set_transient('tosee_sms_notice_'.get_current_user_id(),['message'=>$message,'success'=>(bool)$success],60);wp_safe_redirect(self::url(self::valid_tab((isset($_POST['return_tab'])&&is_string($_POST['return_tab'])?sanitize_key(wp_unslash($_POST['return_tab'])):'overview'))));exit; }
    static function str($array,$key,$default='') {return isset($array[$key]) && is_scalar($array[$key]) ? sanitize_text_field((string)$array[$key]) : $default;}
    static function tested($template=null) {
        $s=Tosee_SMS_Core::settings();$template=$template===null?$s['otp_template']:$template;$test=get_option('tosee_sms_last_test',[]);
        return preg_match('/^[a-zA-Z0-9]+$/D',Tosee_SMS_Core::key())&&preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$template)&&($test['connection']??'')===Tosee_SMS_Core::connection()&&($test['template']??'')===$template;
    }
    static function setup_ready() {
        $s=Tosee_SMS_Core::settings();return Tosee_SMS_Core::key()&&preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['otp_template'])&&self::tested($s['otp_template']);
    }
    static function voice_ready() {
        $s=Tosee_SMS_Core::settings();$test=get_option('tosee_sms_last_voice_test',[]);
        return self::setup_ready() && preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['voice_template'])
            && ($test['connection']??'')===Tosee_SMS_Core::connection() && ($test['template']??'')===$s['voice_template'];
    }
    static function visible_tabs() {
        $tabs=self::tabs();
        $modules=self::module_routes();
        foreach($modules as $id=>$route)if(!class_exists($route[0])||!current_user_can($route[2]))unset($tabs[$id]);
        if(!current_user_can('manage_options'))return array_intersect_key($tabs,$modules);
        return self::setup_ready()?$tabs:array_intersect_key($tabs,array_flip(['setup','loyalty','design','account','commerce','invoices','announcements','calendar','delivery','sales-settings','leads','insights']));
    }
    static function allowed_tab($tab) {return isset(self::visible_tabs()[$tab]);}
    static function clean_rule($r,$form=false) {
        $r=is_array($r)?$r:[]; $map=[];
        foreach(['token','token2','token3','token10','token20'] as $key) $map[$key]=self::str((array)($r['map']??[]),$key);
        if(!$form)foreach($map as &$source)if($source==='site_name')$source='';unset($source);
        $out=['enabled'=>!empty($r['enabled'])?1:0,'template'=>self::str($r,'template'),'map'=>$map,'delay'=>min(1440,max(0,(int)($r['delay']??0)))];
        if($form){$out+=['name'=>mb_substr(self::str($r,'name'),0,100),'phone_field'=>self::str($r,'phone_field','mobile'),'name_field'=>self::str($r,'name_field','name'),'simple'=>empty($r['simple'])?0:1,'recipient'=>self::str($r,'recipient')==='admin'?'admin':'customer'];foreach(['name_field','phone_field'] as $f)if(!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$out[$f]))$out[$f]='';if($out['simple'])$out['map']=['token'=>'__phone','token10'=>'__name'];}
        return $out;
    }
    static function save() {
        if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');$posted=wp_unslash($_POST);$tab=self::valid_tab(self::str($posted,'return_tab'));
        if(!self::setup_ready()&&!in_array($tab,['setup','design','account','sales-settings'],true))self::back('ابتدا اتصال پیامکی را کامل کنید.');
        if($tab==='sales-settings'){
            $sales=Tosee_SMS_Sales::clean($posted['sales']??[]);
            $previous=Tosee_SMS_Sales::settings();
            foreach(['shipping_checked','policies_checked'] as $flag)$sales[$flag]=$previous[$flag];
            update_option('tosee_sms_sales',$sales,false);
            self::back('تنظیمات ابزارهای فروش ذخیره شد.',true);
        }
        if($tab==='account')Tosee_SMS_Account::save($posted);
        $current=Tosee_SMS_Core::settings();
        if($tab==='setup') {
            $raw=isset($posted['s'])&&is_array($posted['s'])?$posted['s']:[];$key=self::str($posted,'api_key');$clear=!empty($posted['clear_key'])&&!defined('TOSEE_SMS_API_KEY');$sealed=null;
            if($key&&!defined('TOSEE_SMS_API_KEY')){if(!preg_match('/^[a-zA-Z0-9]{10,200}$/D',$key))self::back('کلید API معتبر نیست؛ تنظیمات ذخیره نشد.');$sealed=Tosee_SMS_Core::seal($key);if(is_wp_error($sealed))self::back($sealed->get_error_message());}
            $template=self::str($raw,'otp_template');if($template!==''&&!preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$template))self::back('نام الگوی ورود فقط می‌تواند شامل حروف انگلیسی، عدد و خط تیره باشد.');
            $voice_template=self::str($raw,'voice_template');if($voice_template!==''&&!preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$voice_template))self::back('نام الگوی تماس صوتی فقط می‌تواند شامل حروف انگلیسی، عدد و خط تیره باشد.');
            $old_key=Tosee_SMS_Core::key();$effective=$clear?'':($sealed!==null?$key:$old_key);
            if($clear)delete_option('tosee_sms_api_key');elseif($sealed!==null)update_option('tosee_sms_api_key',$sealed,false);
            $current['otp_template']=$template;$current['voice_template']=$voice_template;$current['daily_limit']=max(10,min(100000,(int)($raw['daily_limit']??$current['daily_limit'])));$same_connection=$effective===$old_key&&$template===Tosee_SMS_Core::settings()['otp_template'];
            if(!$same_connection){$current['enabled']=0;$current['force_login']=0;}
            $tested=self::tested($template);
            if(array_key_exists('enabled',$raw))$current['enabled']=$tested&&!empty($raw['enabled'])?1:0;
            elseif(!$tested)$current['enabled']=0;
            if($tested)$current['allow_signup']=empty($raw['allow_signup'])?0:1;
            update_option('tosee_sms_settings',$current,false);
            if($tested)update_option('tosee_sms_setup_required',0,false);
            self::back($tested?($current['enabled']?'اتصال آماده است و ورود پیامکی فعال شد.':'اتصال آماده است؛ ورود پیامکی هنوز خاموش است.'):'اتصال و الگوی ورود ذخیره شد. برای فعال شدن ارسال پیامک، آزمون اتصال را انجام دهید.',true);
        }
        if(!self::section_keys($tab)&&!in_array($tab,['overview','sales-settings'],true))self::back('این بخش تنظیمات قابل ذخیره ندارد.');$incoming=isset($posted['s'])&&is_array($posted['s'])?$posted['s']:[];$raw=self::merge_section($tab,$incoming,$current);$s=Tosee_SMS_Core::defaults();
        $s['limits']=Tosee_SMS_Limits::clean($raw['limits']??[]);$s['captcha']=empty($raw['captcha'])?0:1;
        foreach(['enabled','allow_signup','force_login'] as $key)$s[$key]=array_key_exists($key,$raw)?(empty($raw[$key])?0:1):(int)$current[$key];
        foreach(['otp_template','voice_template','title','subtitle','button','admin_phone'] as $key)$s[$key]=self::str($raw,$key,$s[$key]);
        foreach(['launcher_label','launcher_account_label'] as $key)$s[$key]=mb_substr(self::str($raw,$key,$s[$key]),0,60) ?: Tosee_SMS_Core::defaults()[$key];
        foreach(['launcher_bg','launcher_text','launcher_border','launcher_hover','launcher_hover_text'] as $key)$s[$key]=sanitize_hex_color(self::str($raw,$key)) ?: Tosee_SMS_Core::defaults()[$key];
        $s['launcher_radius']=max(0,min(40,(int)($raw['launcher_radius']??12)));
        $s['theme']=in_array(self::str($raw,'theme'),['light','dark','split'],true)?$raw['theme']:'light';
        $s['accent']=sanitize_hex_color(self::str($raw,'accent'))?:'#c43d1b';
        $s['radius']=max(0,min(40,(int)($raw['radius']??24)));
        $s['daily_limit']=max(10,min(100000,(int)($raw['daily_limit']??300)));
        $font=self::str($raw,'font','inherit');$s['font']=preg_match('/^[a-zA-Z0-9 ,\-]+$/D',$font)?$font:'inherit';
        foreach(['logo','image','terms_url'] as $key)$s[$key]=esc_url_raw(self::str($raw,$key),['https','http']);
        $s['redirect']=self::str($raw,'redirect')?Tosee_SMS_Core::safe_redirect(self::str($raw,'redirect')):'';
        foreach($s['fields'] as $key=>&$f) {
            $r=(array)($raw['fields'][$key]??[]);
            $f['label']=self::str($r,'label',$f['label']);$f['order']=max(0,min(100,(int)($r['order']??$f['order'])));
            $mode=self::str($r,'mode','off');$f['mode']=in_array($mode,['off','optional','required'],true)?$mode:'off';
        }unset($f);
        foreach(Tosee_SMS_Core::events() as $key=>$label){
            $rule=self::clean_rule($raw['rules'][$key]??[]);
            $old=$current['rules'][$key]??[];
            $error=self::mapping_error($rule['map'],$old['map']??[],self::order_sources());
            if(!$error && $rule['enabled'] && (empty($old['enabled']) || $rule['map']!==array_replace(array_fill_keys(array_keys(Tosee_SMS_Gateway::token_limits()),''),$old['map']??[]) || $rule['template']!==($old['template']??'')) && $rule['map']['token']==='')$error='برای پیام فعال، منبع %token را مشخص کنید.';
            if($error)self::back($label.' — '.$error.' تنظیمات ذخیره نشد.');
            $s['rules'][$key]=$rule;
        }
        foreach(array_slice((array)($raw['forms']??[]),0,10) as $r){
            $form=self::clean_rule($r,true);
            if(!$form['simple']&&$form['name_field']!==''){
                $old_map=[];
                foreach($current['forms'] as $old)if(($old['recipient']??'customer')===$form['recipient']&&($old['name']??'')===$form['name']&&($old['name_field']??'')===$form['name_field'])$old_map+=array_intersect_assoc($old['map']??[],$form['map']);
                foreach($form['map'] as $token=>$field)if($token!=='token10'&&$field===$form['name_field']&&($old_map[$token]??null)!==$field)self::back('فرم «'.$form['name'].'»: شناسهٔ فیلد نام را فقط مقابل %token10 وارد کنید.');
            }
            $s['forms'][]=$form;
        }
        foreach(['recovery','repeat'] as $kind) {
            $clean=Tosee_SMS_Growth_Admin::clean($raw[$kind]??[],$kind,$current[$kind]['map']??[]);
            if(is_wp_error($clean)) self::back($clean->get_error_message().' تنظیمات ذخیره نشد.');
            $s[$kind]=$clean;
        }
        $extra=Tosee_SMS_Automation_Admin::clean($s,$raw,$current);if(is_wp_error($extra))self::back($extra->get_error_message().' تنظیمات ذخیره نشد.');
        $old_key=Tosee_SMS_Core::key();$effective=$old_key;
        if($s['enabled']&&(!$effective||!preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['otp_template'])))self::back('برای فعال‌سازی ورود، کلید API و نام الگوی ورود را تنظیم کنید.');
        if($tab==='login'&&empty($current['enabled'])&&!empty($s['enabled'])&&!self::tested($s['otp_template']))self::back('قبل از فعال‌کردن ورود، کلید و الگوی فعلی را در بخش «اتصال و آزمون» با موفقیت آزمایش کنید.');
        if(($effective!==$old_key||$s['otp_template']!==$current['otp_template'])&&!empty($s['enabled'])){$s['enabled']=0;$s['force_login']=0;}
        if(($s['recovery']['enabled']||$s['repeat']['enabled']||$s['stock']['enabled'])&&!$effective)self::back('کلید اتصال را تنظیم کنید.');
        foreach($s['forms'] as $form){if(empty($form['enabled']))continue;if(!$form['name']||($form['recipient']==='customer'&&!$form['phone_field']))self::back('نام فرم و شناسهٔ موبایل مشتری را تکمیل کنید.');$values=[];foreach($form['map'] as $token=>$field)if($field!=='')$values[$token]=in_array($token,['token10','token20'],true)?'حسن':'09123456789';$valid=Tosee_SMS_Gateway::validate($form['template'],$values);if(is_wp_error($valid))self::back($valid->get_error_message().' تنظیمات ذخیره نشد.');if(!$effective)self::back('برای پیام فرم، کلید اتصال را تنظیم کنید.');}
        if(!$s['enabled'])$s['force_login']=0;
        if($tab==='overview'){$sales=Tosee_SMS_Sales::settings();$flags=Tosee_SMS_Sales::clean($posted['sales']??[]);foreach(['shipping_checked','policies_checked'] as $k)$sales[$k]=$flags[$k];update_option('tosee_sms_sales',$sales,false);}
        if($tab==='design'){
            $shared=(array)get_option('tosee_sms_account',[]);
            $s['launcher_bg']=$s['accent'];$s['launcher_border']=$s['accent'];$s['launcher_text']='#ffffff';$s['launcher_radius']=$s['radius'];$shared['style']=empty($posted['account_style'])?0:1;$shared['accent']=$s['accent'];$shared['radius']=min(32,$s['radius']);
            foreach(['background','text'] as $key)$shared[$key]=sanitize_hex_color(self::str($posted,$key))?:($shared[$key]??($key==='background'?'#fffdfa':'#272426'));
            update_option('tosee_sms_account',$shared,false);
            if(class_exists('WooCommerce')&&isset($posted['header']))Tosee_SMS_Commerce_Header::save($posted['header']);
        }
        update_option('tosee_sms_settings',$s,false);
        if($tab==='login'&&!empty($s['enabled'])&&self::tested($s['otp_template']))update_option('tosee_sms_setup_required',0,false);
        self::back('تنظیمات ذخیره شد.',true);
    }
    static function test() {
        if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');$posted=wp_unslash($_POST);$phone=Tosee_SMS_Core::phone(self::str($posted,'phone'));$s=Tosee_SMS_Core::settings();
        $tab=self::valid_tab(self::str($posted,'return_tab'));
        if($tab!=='setup'&&!self::setup_ready())self::back('تا اتصال API و ارسال آزمایشی موفق نشود، ارسال‌های دیگر قفل هستند.');
        if(!Tosee_SMS_Core::key()||!preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['otp_template']))self::back('ابتدا کلید API و نام الگوی تأییدشدهٔ ورود را ذخیره کنید.');
        if(!$phone)self::back('شمارهٔ موبایل معتبر وارد کنید.');
        $template=$s['otp_template'];$tokens=['token'=>'123456'];
        delete_option('tosee_sms_last_test');
        $r=Tosee_SMS_Gateway::send_test($phone,$template,$tokens);Tosee_SMS_Gateway::audit('ارسال آزمایشی مدیر',$phone,$r,$template);
        if(!is_wp_error($r)) update_option('tosee_sms_last_test',['connection'=>Tosee_SMS_Core::connection(),'template'=>$template,'at'=>time()],false);
        self::back(is_wp_error($r)?$r->get_error_message():'درخواست پذیرفته شد. شناسه پیامک: '.$r['message_id'],!is_wp_error($r));
    }
    static function test_voice() {
        if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');
        if(!self::setup_ready())self::back('ابتدا آزمون پیامکی را با موفقیت انجام دهید.');
        $s=Tosee_SMS_Core::settings();$template=$s['voice_template'];
        if(!preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$template))self::back('ابتدا نام الگوی صوتی تأییدشده را ذخیره کنید.');
        $phone=Tosee_SMS_Core::phone(self::str(wp_unslash($_POST),'phone'));
        if(!$phone)self::back('شمارهٔ موبایل معتبر وارد کنید.');
        delete_option('tosee_sms_last_voice_test');
        $r=Tosee_SMS_Gateway::send_voice($phone,$template,['token'=>'123456']);
        Tosee_SMS_Gateway::audit('آزمون تماس صوتی مدیر',$phone,$r,$template);
        if(!is_wp_error($r))update_option('tosee_sms_last_voice_test',['connection'=>Tosee_SMS_Core::connection(),'template'=>$template,'at'=>time()],false);
        self::back(is_wp_error($r)?$r->get_error_message():'درخواست تماس آزمایشی پذیرفته شد. شناسه: '.$r['message_id'],!is_wp_error($r));
    }
    static function input($name,$value,$type='text',$user_id_field=false) {echo '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'" value="'.esc_attr($value).'" '.($user_id_field?'min="1" placeholder="شناسه کاربر" required':'').'>';}
    static function check($name,$value,$label) {echo '<label class="ta-check"><input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked($value,1,false).'><span>'.esc_html($label).'</span></label>';}
    static function field($label,$name,$value,$type='text',$note='') {echo '<label class="ta-field"><span>'.esc_html($label).'</span>';self::input($name,$value,$type);if($note)echo '<small>'.esc_html($note).'</small>';echo '</label>';}
    static function media_field($label,$key,$value,$note) {
        $id='ta-media-'.$key;
        echo '<div class="ta-media-field ta-field" data-ta-media-field="'.esc_attr($key).'"><label for="'.esc_attr($id).'">'.esc_html($label).'</label><img class="ta-media-thumb" alt="پیش‌نمایش تصویر انتخاب‌شده" src="'.esc_url($value).'" '.($value?'':'hidden').'><input id="'.esc_attr($id).'" type="url" name="s['.esc_attr($key).']" value="'.esc_attr($value).'" placeholder="https://…" aria-describedby="'.esc_attr($id).'-help" dir="ltr"><div class="ta-media-actions"><button type="button" class="button" data-ta-media="'.esc_attr($key).'">انتخاب یا بارگذاری تصویر</button><button type="button" class="button" data-ta-media-remove="'.esc_attr($key).'">حذف تصویر</button></div><small id="'.esc_attr($id).'-help">'.esc_html($note).' انتخاب از رسانه، بارگذاری فایل جدید یا درج نشانی مستقیم امکان‌پذیر است.</small></div>';
    }
    static function pattern_notice() {
        echo '<details class="ta-pattern-notice"><summary>مهم: ضوابط تأیید الگو و تنظیم آن</summary><ul><li>الگوها با مضمون ارسال گروهی و بازاریابی مورد تأیید نیستند.</li><li>در متن الگو حتماً نام سرویس یا سیستم خود را به‌صورت ثابت ذکر کنید؛ نام برند را داخل متغیر قرار ندهید.</li><li>تعداد حروف تخمینی است و با توجه به نام برند و سایر تنظیمات ممکن است تغییر کند.</li><li>متن الگو حتماً باید به زبان فارسی باشد.</li><li>محتوای متن الگو باید مشخص و روشن باشد.</li></ul><p>نمونه‌ها تضمین تأیید نیستند؛ ارسال فقط با الگوی تأییدشدهٔ همان حساب انجام می‌شود.</p><a class="ta-pattern-cta" href="https://sms.to30.ir/membership/login?redirect=%2Fverification" target="_blank" rel="noopener noreferrer">تنظیم الگو<span aria-hidden="true">↗</span><span class="screen-reader-text"> (در تب جدید)</span></a></details>';
    }
    static function order_sources(){
        return ['order_id'=>'شماره سفارش','total'=>'مبلغ (واحد پول فروشگاه)','currency'=>'کد واحد پول','first_name'=>'نام','last_name'=>'نام خانوادگی','full_name'=>'نام کامل مشتری','status'=>'وضعیت سفارش','phone'=>'موبایل'];
    }
    static function source_allowed($token,$source){
        if(in_array($source,['first_name','last_name','full_name'],true))return $token==='token10';
        if(in_array($source,['status','product_name'],true))return in_array($token,['token10','token20'],true);
        return true;
    }
    static function mapping_error($map,$previous,$sources){
        foreach($map as $token=>$source){
            if($source===''||($previous[$token]??null)===$source)continue;
            if(!isset($sources[$source]))return 'منبع انتخاب‌شده برای %'.$token.' معتبر نیست.';
            if(!self::source_allowed($token,$source)){
                $allowed=in_array($source,['first_name','last_name','full_name'],true)?'%token10':'%token10 یا %token20';
                return '«'.$sources[$source].'» را به '.$allowed.' وصل کنید.';
            }
        }
        return '';
    }
    static function token_hint($token,$required=false){
        $limit=Tosee_SMS_Gateway::token_limits()[$token];
        return ($token==='token'||$required?'اجباری · ':'اختیاری · ').($limit===0?'بدون فاصله':('تا '.($limit===5?'۵':'۸').' فاصله')).' · حداکثر ۱۰۰ نویسه';
    }
    static function mapping_fields($name,$map,$sources){
        echo '<div class="ta-token-grid">';
        foreach(Tosee_SMS_Gateway::token_limits() as $token=>$limit){
            $current=$map[$token]??'';
            echo '<label class="ta-field"><span dir="ltr">'.esc_html('%'.$token).'</span><select name="'.esc_attr($name.'[map]['.$token.']').'"><option value="">استفاده نشود</option>';
            $legacy=$current!==''&&(!isset($sources[$current])||!self::source_allowed($token,$current));
            if($legacy)echo '<option data-ta-legacy-mapping value="'.esc_attr($current).'" selected>'.esc_html(($sources[$current]??$current).' — نگاشت قبلی؛ نیازمند بررسی').'</option>';
            foreach($sources as $value=>$label)if(self::source_allowed($token,$value))echo '<option value="'.esc_attr($value).'" '.selected($current,$value,false).'>'.esc_html($label).'</option>';
            echo '</select><small>'.esc_html(self::token_hint($token)).'</small>';
            if($legacy)echo '<small class="ta-mapping-warning">مقدار قبلی حفظ شده؛ برای اصلاح، نگاشت سازگار را انتخاب کنید و متن الگوی ثبت‌شده را هم تطبیق دهید.</small>';
            echo '</label>';
        }
        echo '</div><p class="ta-muted">فقط متغیرهای داخل متن الگوی تأییدشده را وصل کنید. هر متغیری که در متن آمده باید مقدار داشته باشد. زیرخط، تب و خط جدید داخل مقدار مجاز نیست.</p>';
        if(isset($sources['full_name']))echo '<p class="ta-muted">نام مشتری فقط در <bdi>%token10</bdi> قابل انتخاب است؛ حتی نام کوچک ممکن است فاصله داشته باشد.</p>';
    }
    static function pattern_card($e,$help,$interactive=false){
        $id=wp_unique_id('ta-sms-pattern-');
        $autofill=$e['autofill']??false;$preview=nl2br(esc_html($e['preview']));
        if($autofill){
            $last_line=strrpos($e['preview'],"\n")+1;
            $preview=nl2br(esc_html(substr($e['preview'],0,$last_line))).'<bdi dir="ltr">'.esc_html(substr($e['preview'],$last_line)).'</bdi>';
        }
        echo '<section class="ta-example ta-sms-pattern'.($interactive?' tsp-pattern':'').'"'.($interactive?' data-tsp-pattern':' data-ta-example').(isset($e['map'])?' data-example-map="'.esc_attr(wp_json_encode($e['map'])).'"':'').' aria-labelledby="'.esc_attr($id).'-title"><div class="ta-example-heading"><strong id="'.esc_attr($id).'-title">'.esc_html($e['title']).'</strong><span>نام سایت: '.esc_html(Tosee_SMS_Examples::brand()).'</span></div>';
        echo '<div class="ta-example-columns"><div><label class="ta-field" for="'.esc_attr($id).'"><span>متن پیشنهادی برای ثبت در پنل طوسی</span><textarea id="'.esc_attr($id).'" rows="5" readonly spellcheck="false"'.($autofill?' class="ta-otp-pattern-text"':'').($interactive?' data-tsp-text':'').'>'.esc_textarea($e['text']).'</textarea></label>';
        echo '<div class="ta-example-actions"><button type="button" class="button" '.($interactive?'data-tsp-copy="text"':'data-ta-copy="'.esc_attr($id).'"').'>کپی متن الگو</button>';
        if(isset($e['map']))echo '<button type="button" class="button" data-ta-apply-example>استفاده از نگاشت نمونه</button>';
        echo '</div><p class="ta-muted">نام پیشنهادی الگو: <code dir="ltr">'.esc_html($e['name']).'</code>';
        if($interactive)echo ' <input type="text" hidden readonly value="'.esc_attr($e['name']).'" data-tsp-name><button type="button" class="button" data-tsp-copy="name">کپی نام الگو</button>';
        echo '</p></div><div><span class="ta-example-caption">پیش‌نمایش پیام با اطلاعات نمونه</span><blockquote'.($interactive?' data-tsp-preview':'').'>'.wp_kses_post($preview).'</blockquote><dl class="ta-example-map">';
        foreach($e['tokens'] as $token=>$data)echo '<div><dt><code dir="ltr">'.esc_html('%'.$token).'</code></dt><dd><span'.($interactive?' data-tsp-label="'.esc_attr($token).'"':'').'>'.esc_html($data[0]).'</span><small>'.esc_html(self::token_hint($token,!empty($e['required_tokens']))).'</small></dd></div>';
        echo '</dl>';
        if($interactive){
            echo '<details><summary>تغییر اطلاعات نمونهٔ پیش‌نمایش</summary>';
            foreach($e['tokens'] as $token=>$data)echo '<label for="'.esc_attr($id.'-'.$token).'"><bdi>%'.esc_html($token).'</bdi></label><input type="text" id="'.esc_attr($id.'-'.$token).'" maxlength="100" value="'.esc_attr($data[1]).'" data-tsp-token="'.esc_attr($token).'" autocomplete="off">';
            echo '</details><p data-tsp-validation role="status" aria-live="polite"></p>';
        }
        echo '</div></div><p class="ta-example-feedback"'.($interactive?' data-tsp-feedback':'').' role="status" aria-live="polite"></p><p class="ta-muted">'.esc_html($help).'</p></section>';
    }
    static function feature_example($kind,$interactive=false){
        if($interactive){Tosee_SMS_Pattern_Preview::render($kind);return;}
        $e=Tosee_SMS_Examples::feature($kind);if(!$e)return;
        $help='متن را در پنل طوسی ثبت کنید؛ پس از تأیید، نام دقیق الگو را در فیلد همین بخش وارد کنید. این پیش‌نمایش نمونه است و پیامکی ارسال نمی‌کند.';
        if($kind==='otp')$help.=' بعد از ذخیره، ارسال آزمایشی بگیرید.';
        if(!empty($e['autofill']))$help.=' خط آخر برای پیشنهاد کد در Safari است؛ دامنهٔ آن باید با دامنهٔ صفحهٔ ورود یکسان باشد.';
        if(in_array($kind,['stock','recovery','repeat'],true))$help.=' اگر نگاشت را تغییر داده‌اید، جای متغیرها را در الگو هم با تنظیمات تطبیق دهید.';
        if(in_array($kind,['review','return_request','return_status','shipment','deletion','invoice','voice','otp'],true))$help.=' اتصال متغیرها در این بخش ثابت است و باید مطابق جدول باشد.';
        self::pattern_card($e,$help);
    }
    static function example($event,$label){
        self::pattern_card(Tosee_SMS_Examples::get($event,$label),'«استفاده از نگاشت نمونه» انتخاب‌ها را برای همین رویداد پر می‌کند. متن را در پنل طوسی ثبت کنید و بعد از تأیید، نام الگو را اینجا ذخیره کنید. برای الگوی اختصاصی، منبع هر متغیر را مطابق متن خودتان انتخاب کنید.');
    }
    static function rule($name,$label,$r,$form=false,$event='') {
        $r=array_replace(['enabled'=>0,'template'=>'','delay'=>0,'map'=>[],'name'=>'','phone_field'=>'phone','recipient'=>'customer'],$r);
        echo '<details class="ta-rule"><summary><span>'.esc_html($label).'</span><small>'.(!empty($r['enabled'])?'فعال':'غیرفعال').'</small></summary><div class="ta-rule-body">';
        self::check($name.'[enabled]',$r['enabled'],'فعال‌سازی این اعلان');
        if($form){self::field('نام دقیق فرم المنتور',$name.'[name]',$r['name']);self::field('شناسه فیلد شماره موبایل',$name.'[phone_field]',$r['phone_field']);echo '<label class="ta-field"><span>گیرنده</span><select name="'.esc_attr($name.'[recipient]').'"><option value="customer">ثبت‌کننده فرم</option><option value="admin" '.selected($r['recipient'],'admin',false).'>مدیر سایت</option></select></label>';}
        echo '<div class="ta-grid">';self::field('نام الگوی تأییدشده',$name.'[template]',$r['template']);self::field('تأخیر ارسال (دقیقه)',$name.'[delay]',$r['delay'],'number','صفر: در اولین اجرای صف؛ حداکثر ۱۴۴۰ دقیقه');echo '</div>';
        if($form){
            echo '<div class="ta-token-grid">';
            foreach(Tosee_SMS_Gateway::token_limits() as $token=>$limit)self::field('%'.$token,$name.'[map]['.$token.']',$r['map'][$token]??'','text',self::token_hint($token));
            echo '</div>';
        }else self::mapping_fields($name,$r['map']+['token'=>'order_id'],self::order_sources());
        if (!$form && $event!=='') self::example($event,$label);
        echo '</div></details>';
    }
    static function tabs() {
        return ['loyalty'=>'سکه‌چین؛ باشگاه مشتریان','delivery'=>'ارسال و زمان تحویل','commerce'=>'سبد خرید و پرداخت','invoices'=>'فاکتور و برچسب ارسال','announcements'=>'ارسال اعلان','calendar'=>'تاریخ و سازگاری','account'=>'حساب کاربری و آدرس‌ها','setup'=>'اتصال پیامکی','overview'=>'نمای کلی','login'=>'ورود مشتریان','design'=>'طراحی یکپارچه','notifications'=>'پیامک‌ها','growth'=>'بازگشت مشتری','stock'=>'اعلان موجودی','automation'=>'اجرای خودکار','limits'=>'امنیت و محدودیت‌ها','sales-settings'=>'تنظیمات فروش','leads'=>'درخواست‌های مشتری','insights'=>'آمار مسیر خرید','logs'=>'گزارش پیامک‌ها'];
    }
    static function tab_groups() {
        return [
            'نمای کلی'=>['overview'],
            'سکه‌چین'=>['loyalty'],
            'طراحی'=>['design'],
            'مشتریان'=>['account','announcements','login','leads'],
            'فروشگاه'=>['commerce','delivery','invoices','insights','sales-settings'],
            'پیامک‌ها'=>['notifications','growth','stock','logs'],
            'تنظیمات'=>['setup','calendar','automation','limits'],
        ];
    }
    static function section_header($group,$title,$description,$links,$current,$status='',$nav_class='') {
        echo '<header class="ta-section-header"><div class="ta-section-heading"><div>';
        if($group!=='')echo '<p class="ta-section-eyebrow">'.esc_html($group).'</p>';
        echo '<h2>'.esc_html($title).'</h2><p class="ta-section-description">'.esc_html($description).'</p></div>';
        if($status!=='')echo '<span class="ta-section-status">'.esc_html($status).'</span>';
        echo '</div>';
        if($links){
            echo '<nav class="ta-section-tabs '.esc_attr($nav_class).'" aria-label="'.esc_attr('بخش‌های '.$group).'">';
            foreach($links as $id=>[$label,$url])echo '<a href="'.esc_url($url).'" '.($current===$id?'aria-current="page"':'').'>'.esc_html($label).'</a>';
            echo '</nav>';
        }
        echo '</header>';
    }
    static function section_navigation($tab,$allowed) {
        if($tab==='loyalty'){Tosee_Loyalty_Simple_Admin::navigation();return;}
        $group='';$links=[];
        foreach(self::tab_groups() as $label=>$routes){
            if(!in_array($tab,$routes,true))continue;
            $group=$label;
            foreach($routes as $id)if(isset($allowed[$id]))$links[$id]=[$allowed[$id],self::url($id)];
            break;
        }
        $title=$allowed[$tab];$description=Tosee_Admin_Guides::sections()[$tab][1]??'';
        if($tab==='setup')$description.=' برای فعال شدن ارسال، یک آزمون موفق لازم است.';
        self::section_header($group===$title?'':$group,$title,$description,count($links)>1?$links:[],$tab);
        Tosee_Admin_Guides::section($tab,false);
    }
    static function module_routes() {
        return [
            'loyalty'=>['Tosee_Loyalty_Admin','page',class_exists('WooCommerce')?'manage_woocommerce':'manage_options'],
            'delivery'=>['Tosee_Delivery_Admin','page','manage_woocommerce'],
            'commerce'=>['Tosee_SMS_Commerce','admin','manage_woocommerce'],
            'invoices'=>['Tosee_SMS_Invoices','admin','manage_woocommerce'],
            'announcements'=>['Tosee_SMS_Account_Experience','admin_form','manage_options'],
            'calendar'=>['Tosee_SMS_Calendar','admin','manage_options'],
        ];
    }
    static function legacy_pages(){return ['tosee-commerce'=>'commerce','tosee-invoices'=>'invoices','tosee-calendar'=>'calendar'];}
    static function redirect_legacy() {
        if(wp_doing_ajax()||((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'GET'))!=='GET')return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $page=self::str(wp_unslash($_GET),'page');$tab=self::legacy_pages()[$page]??'';if(!$tab)return;
        $route=self::module_routes()[$tab];if(!current_user_can($route[2]))wp_die('دسترسی مجاز نیست.','',['response'=>403]);
        if(!class_exists($route[0]))wp_die('این بخش فعال نیست.','',['response'=>404]);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $args=[];foreach(['paged','saved'] as $key)if(isset($_GET[$key])&&is_scalar($_GET[$key]))$args[$key]=sanitize_text_field(wp_unslash($_GET[$key]));
        wp_safe_redirect(self::url($tab,$args));exit;
    }

    static function normalize_route() {
        // GET navigation only; save actions keep their own nonce and capability guards.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if(wp_doing_ajax()||((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'GET'))!=='GET'||self::str(wp_unslash($_GET),'page')!=='tosee-sms')return;
        if(!current_user_can('manage_options')&&!current_user_can('manage_woocommerce'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);
        $allowed=self::visible_tabs();$requested=self::current_tab();
        $target=isset($allowed[$requested])?$requested:(current_user_can('manage_options')&&isset($allowed['setup'])?'setup':array_key_first($allowed));
        if(!$target)wp_die('بخش قابل دسترسی وجود ندارد.','',['response'=>403]);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if($requested!==$target||(isset($_GET['tab'])&&self::str(wp_unslash($_GET),'tab')!==$target)){
            wp_safe_redirect(self::url($target));exit;
        }
    }

    static function valid_tab($tab) {if($tab==='gateway')return 'setup';return is_string($tab)&&isset(self::tabs()[$tab])?$tab:'overview';}
    static function current_tab() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if(isset($_GET['tab']))return self::valid_tab(is_scalar($_GET['tab'])?sanitize_key(wp_unslash($_GET['tab'])):'');
        // Keep links issued by earlier versions working.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if(isset($_GET['lead_status'])||isset($_GET['lead_page']))return 'leads';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if(isset($_GET['sms_status'])||isset($_GET['sms_page'])||isset($_GET['sms_days'])||isset($_GET['sms_event'])||isset($_GET['sales_logs']))return 'logs';
        return 'overview';
    }
    static function url($tab='overview',$args=[]) {
        if($tab==='loyalty'&&isset($args['club']))$args['_tosee_club_view']=wp_create_nonce('tosee_club_view');
        if($tab==='delivery'&&isset($args['edit']))$args['_tosee_delivery_view']=wp_create_nonce('tosee_delivery_view');
        return add_query_arg(array_merge(['page'=>'tosee-sms','tab'=>self::valid_tab($tab)],$args),admin_url('admin.php'));
    }
    static function return_field($tab) {echo '<input type="hidden" name="return_tab" value="'.esc_attr(self::valid_tab($tab)).'">';}
    static function section_keys($tab) {
        return ['setup'=>['otp_template','voice_template','daily_limit'],'login'=>['force_login','redirect','terms_url','fields'],'design'=>['theme','accent','radius','font','logo','image','title','subtitle','button','launcher_label','launcher_account_label','launcher_bg','launcher_text','launcher_border','launcher_hover','launcher_hover_text','launcher_radius'],'notifications'=>['rules','forms','admin_phone'],'growth'=>['recovery','repeat','recovery_checkout','reminder_daily_limit'],'stock'=>['stock'],'automation'=>['quiet'],'limits'=>['limits','captcha']][$tab]??[];
    }
    static function merge_section($tab,$incoming,$existing) {
        $incoming=is_array($incoming)?$incoming:[];$out=$existing;
        foreach(self::section_keys($tab) as $key){if(in_array($key,['enabled','allow_signup','force_login','captcha','recovery_checkout'],true))$out[$key]=empty($incoming[$key])?0:1;elseif(array_key_exists($key,$incoming))$out[$key]=$incoming[$key];}
        return $out;
    }
    static function page() {
        if(!current_user_can('manage_options')&&!current_user_can('manage_woocommerce'))return;
        $s=Tosee_SMS_Core::settings();$requested=self::current_tab();$allowed=self::visible_tabs();
        $notice=get_transient('tosee_sms_notice_'.get_current_user_id());delete_transient('tosee_sms_notice_'.get_current_user_id());
        $success=is_array($notice)&&!empty($notice['success']);$notice=is_array($notice)?($notice['message']??''):$notice;
        if(!current_user_can('manage_options')&&!isset($allowed[$requested])){$tab=array_key_first($allowed);if(!$tab)return;}
        elseif(!self::setup_ready()&&!isset($allowed[$requested])){$tab='setup';if($requested!=='overview')$notice='برای امکانات پیامکی، اتصال و آزمون را کامل کنید. حساب کاربری و فروشگاه مستقل از اتصال پیامکی در دسترس‌اند.';}
        elseif(!isset($allowed[$requested])){$tab='overview';$notice='بخش درخواستی پیدا نشد.';}else $tab=$requested;
        ?>
        <div class="wrap ta-app" dir="rtl" data-current-tab="<?php echo esc_attr($tab); ?>">
          <header class="ta-header"><div class="ta-logo"><img src="<?php echo esc_url(TOSEE_SMS_URL.'assets/tosee-logo.png'); ?>" alt="طوسی"></div><div><h1>طوسی</h1><p>مدیریت یکپارچهٔ مشتری، فروشگاه و پیامک</p></div><div class="ta-header-actions"><button type="button" class="ta-tour-launch" data-ta-tour-start data-guide-unseen="<?php echo get_user_meta(get_current_user_id(),'tosee_guide_seen_'.$tab,true)?'0':'1'; ?>"><?php echo esc_html(Tosee_Admin_Guides::label($tab)); ?></button><?php if(current_user_can('manage_options')): ?><a class="ta-connection-status" href="<?php echo esc_url(self::url('setup')); ?>"><?php echo self::setup_ready()?'اتصال آماده':'نیازمند راه‌اندازی'; ?></a><?php endif; ?><span class="ta-version">نسخه <?php echo esc_html(TOSEE_SMS_VERSION); ?></span></div></header>
          <?php if($notice)echo '<div class="ta-notice" role="'.($success?'status':'alert').'"'.($success?' data-ta-success="1"':'').'>'.esc_html($notice).'</div>'; ?>
          <div class="ta-layout"><nav class="ta-nav" aria-label="بخش‌های افزونه">
          <div class="ta-nav-group">
          <?php foreach(self::tab_groups() as $group=>$ids){$items=array_values(array_filter($ids,fn($id)=>isset($allowed[$id])));if(!$items)continue;echo '<a href="'.esc_url(self::url($items[0])).'" data-ta-tab="'.esc_attr($items[0]).'" '.(in_array($tab,$items,true)?'aria-current="page"':'').'><span>'.esc_html($group).'</span><i aria-hidden="true"></i></a>'; } ?>
          </div>
          <label class="ta-mobile-menu"><span>بخش پیشخوان</span><select data-ta-mobile-nav aria-label="بخش پیشخوان"><?php foreach(self::tab_groups() as $group=>$ids){$items=array_values(array_filter($ids,fn($id)=>isset($allowed[$id])));if(!$items)continue;echo '<option value="'.esc_attr(self::url($items[0])).'" '.selected(in_array($tab,$items,true),true,false).'>'.esc_html($group).'</option>'; } ?></select></label>
          <div class="ta-nav-foot"><a href="https://to30.ir/" target="_blank" rel="noopener">TOSEE</a><br><small>ارتباط، با هویت شما</small></div></nav><main>
          <?php self::section_navigation($tab,$allowed); ?>
          <template data-ta-page-skeleton><?php Tosee_SMS_Admin_Loading::skeleton('overview','صفحه انتخاب‌شده'); ?></template>
          <?php if($tab==='setup'&&!self::setup_ready()&&current_user_can('manage_options'))self::panel_offer(); ?>
          <?php if(in_array($tab,['setup','notifications','growth','stock'],true))self::pattern_notice(); ?>
          <?php if(get_option('tosee_sms_brand_review'))echo '<div class="ta-notice" role="status">الگوهای قدیمی دارای متغیر نام فروشگاه نیازمند بازبینی‌اند. پس از تأیید الگوی اصلاح‌شده، قانون‌های موردنیاز را دوباره فعال کنید.</div>'; ?>
          <?php $module=self::module_routes()[$tab]??null;if($module){echo '<section class="ta-module">';call_user_func([$module[0],$module[1]]);echo '</section>';}else{ ?>
          <form id="ta-settings" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="tosee_sms_save"><?php wp_nonce_field('tosee_sms_admin');self::return_field($tab); ?>
            <?php
            if(in_array($tab,['overview','login','design','notifications','setup','logs'],true))require TOSEE_SMS_DIR.'templates/admin/'.$tab.'.php';
            elseif($tab==='account')Tosee_SMS_Account::panel();
            elseif($tab==='growth')Tosee_SMS_Growth_Admin::panel($s);
            elseif($tab==='stock'||$tab==='automation')Tosee_SMS_Automation_Admin::panels($s,$tab);
            elseif($tab==='limits')Tosee_SMS_Limits::panel();
            elseif($tab==='leads')Tosee_SMS_Sales_Admin::leads();
            elseif($tab==='insights')Tosee_SMS_Sales_Admin::insights();
            elseif($tab==='sales-settings')Tosee_SMS_Sales_Admin::settings_panel();
            if(!in_array($tab,['leads','insights','logs'],true))echo '<footer class="ta-save"><span role="status" aria-live="polite" data-ta-save-state>هنوز تغییری ایجاد نشده است.</span><button class="ta-cta" type="submit">'.($tab==='setup'?'ذخیره اتصال و وضعیت ورود':'ذخیره تنظیمات این بخش').'</button></footer>';
            ?>
          </form><?php } ?></main></div>
          <?php self::external_forms($s,$tab); ?>
        </div>
        <?php
    }
    static function panel_offer() {
        echo '<section class="ta-card" aria-labelledby="ta-panel-offer-title"><h3 id="ta-panel-offer-title">امکانات رایگان و اتصال پیامکی</h3>';
        echo '<p>فرم طوسی، ابزارهای فروشگاه و حساب مشتری بدون خرید پنل هم قابل استفاده‌اند. برای ورود و ارسال پیامک، کلید معتبر سرویس، الگوی تأییدشده و اعتبار پیامک لازم است.</p>';
        if(!Tosee_SMS_Core::key())echo '<div class="ta-panel-offer-actions"><a class="button button-primary" href="https://to30.ir/">وب‌سایت طوسی</a><span>۵٪ تخفیف خرید پنل</span><input id="ta-welcome-code" type="text" value="welcome" readonly dir="ltr" aria-label="کد تخفیف"><button class="button" type="button" data-ta-copy-text="ta-welcome-code" data-ta-copy-success="کد تخفیف کپی شد.">کپی کد</button></div>';
        echo '</section>';
    }
    static function external_forms($s,$tab) {
        if($tab==='leads'){Tosee_SMS_Sales_Admin::forms();return;}
        if($tab==='account'){Tosee_SMS_Account_Experience::admin_deletion_requests();Tosee_SMS_Account_Experience::admin_survey_summary();return;}
        if(in_array($tab,['automation','stock','logs'],true))Tosee_SMS_Automation_Admin::forms($tab);
        if($tab==='design'){echo '<template id="ta-preview-template">';Tosee_SMS_Frontend::display_form(['preview'=>1]);echo '</template>';return;}
        if(!in_array($tab,['setup','logs'],true))return;
        $actions=$tab==='setup'?(Tosee_SMS_Core::key()?array_merge(preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['otp_template'])?['test']:[],self::setup_ready()&&preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['voice_template'])?['test_voice']:[]):[]):['process','unlink'];
        foreach($actions as $name){echo '<form id="ta-'.esc_attr($name).'-form" class="ta-inline-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tosee_sms_'.esc_attr($name).'">';wp_nonce_field('tosee_sms_admin');self::return_field($tab);
            if($name==='test'){self::field('شمارهٔ همراه برای آزمون','phone','','tel','کد ۱۲۳۴۵۶ با الگوی ورود ذخیره‌شده فرستاده می‌شود و از اعتبار پنل کم می‌کند.');echo '<input type="hidden" name="template" value="'.esc_attr($s['otp_template']).'"><input type="hidden" name="token" value="123456"><button class="button button-primary">ارسال کد آزمایشی</button>';}
            elseif($name==='test_voice'){self::field('شمارهٔ همراه برای آزمون صوتی','phone','','tel','تماس آزمایشی کد ۱۲۳۴۵۶ را می‌خواند و از اعتبار پنل کم می‌کند.');echo '<button class="button button-primary">آزمون تماس صوتی</button>';}
            elseif($name==='process')echo '<button class="button">پردازش صف با ظرفیت تنظیم‌شده</button>';
            else {self::input('user_id','','number',true);echo '<button class="button">قطع اتصال شماره</button>';}
            echo '</form>';
        }
    }
}
