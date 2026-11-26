<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Auth {
    static function boot() {Tosee_SMS_Loader::auth_hooks();}
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Used by nonce-checked auth and stock AJAX handlers.
    static function value($key) { return isset($_POST[$key]) && is_scalar($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : ''; }
    static function session() {
        $cookie=isset($_COOKIE['tosee_sms_browser'])&&is_string($_COOKIE['tosee_sms_browser'])?sanitize_text_field(wp_unslash($_COOKIE['tosee_sms_browser'])):'';
        return is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D',$cookie) ? $cookie : '';
    }
    static function endpoint($action) {
        nocache_headers();
        if ((isset($_SERVER['REQUEST_METHOD'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'')!=='POST') Tosee_SMS_Diagnostics::json_error(['message'=>'روش درخواست معتبر نیست.'],405);
        $origin=(is_string($_SERVER['HTTP_ORIGIN']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])):'');
        if (!Tosee_SMS_Journeys::valid_restore_origin($origin,(is_string($_SERVER['HTTP_SEC_FETCH_SITE']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE'])):''))) Tosee_SMS_Diagnostics::json_error(['message'=>'مبدأ درخواست معتبر نیست.'],403);
        if (!Tosee_SMS_Admin::setup_ready()) Tosee_SMS_Diagnostics::json_error(['message'=>'اتصال پیامکی آماده نیست؛ مدیر باید کلید API را تنظیم و آزمون کند.'],503);
        if (!Tosee_SMS_Core::settings()['enabled']) Tosee_SMS_Diagnostics::json_error(['message'=>'ورود پیامکی هنوز فعال نشده است.'],403);
        if ($action==='boot') {
            if (!self::session()) {$browser_cookie=bin2hex(random_bytes(32));$_COOKIE['tosee_sms_browser']=$browser_cookie;setcookie('tosee_sms_browser',$browser_cookie,['expires'=>time()+DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);}
            if(!Tosee_SMS_Core::rate('auth-boot:'.((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'')),120,600))Tosee_SMS_Diagnostics::json_error(['message'=>'تعداد درخواست‌ها زیاد است.'],429);
            $captcha=!empty(Tosee_SMS_Core::settings()['captcha'])?Tosee_SMS_Captcha::create():null;
            if(is_wp_error($captcha))Tosee_SMS_Diagnostics::json_error(['message'=>$captcha->get_error_message()],429);
            wp_send_json_success(['nonce'=>wp_create_nonce('tosee_sms_auth'),'captcha'=>$captcha,'stock_nonce'=>wp_create_nonce('tosee_sms_stock')]);
        }
        if (!check_ajax_referer('tosee_sms_auth','nonce',false)) Tosee_SMS_Diagnostics::json_error(['message'=>'نشست منقضی شده؛ صفحه را تازه کنید.'],403);
        if(!self::session()) Tosee_SMS_Diagnostics::json_error(['message'=>'نشست منقضی شده؛ صفحه را تازه کنید.'],403);
        $result=match($action) {'captcha'=>!empty(Tosee_SMS_Core::settings()['captcha'])?Tosee_SMS_Captcha::create():null, 'request'=>self::request(), 'voice'=>self::voice(), 'verify'=>self::verify(), 'profile'=>self::profile(wp_unslash($_POST))};
        if (is_wp_error($result)) Tosee_SMS_Diagnostics::json_error(['message'=>$result->get_error_message(),'code'=>$result->get_error_code(),'field'=>is_array($result->get_error_data())?($result->get_error_data()['field']??''):''],400);
        wp_send_json_success($result);
    }
    static function owner($phone) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
        global $wpdb; return (int)$wpdb->get_var($wpdb->prepare('SELECT user_id FROM %i WHERE phone=%s',Tosee_SMS_Core::table('phones'),$phone));
    }
    static function user_phone($uid) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
        global $wpdb; return (string)$wpdb->get_var($wpdb->prepare('SELECT phone FROM %i WHERE user_id=%d',Tosee_SMS_Core::table('phones'),$uid));
    }
    static function privileged($id) { return user_can($id,'manage_options') || user_can($id,'edit_posts') || user_can($id,'manage_woocommerce'); }
    // Recreate the code for voice fallback without storing a readable OTP.
    static function code_for($challenge) {
        $bytes=hash_hmac('sha256','otp:'.$challenge,wp_salt('secure_auth'),true);
        return (string)(100000+(unpack('N',substr($bytes,0,4))[1]%900000));
    }
    static function request() {
        $phone=Tosee_SMS_Core::phone(self::value('phone'));
        if (!$phone) return Tosee_SMS_Core::error('phone','شماره موبایل ایران را درست وارد کنید.');
        $uid=get_current_user_id();
        if ($uid && self::privileged($uid)) return Tosee_SMS_Core::error('role','حساب‌های مدیریتی از ورود استاندارد وردپرس استفاده می‌کنند.');
        // REMOTE_ADDR is intentional: untrusted forwarded headers cannot bypass rate limits.
        $ip=(string)((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'unknown'));
        if(!empty(Tosee_SMS_Core::settings()['captcha'])&&!Tosee_SMS_Captcha::check(self::value('captcha_id'),self::value('captcha_answer')))return Tosee_SMS_Core::error('captcha','کپچا درست نیست یا منقضی شده است؛ تصویر تازه بگیرید.');
        if (!Tosee_SMS_Core::rate('request-ip:'.$ip,Tosee_SMS_Limits::get('otp_ip'),HOUR_IN_SECONDS) || !Tosee_SMS_Core::rate('request-phone:'.$phone,Tosee_SMS_Limits::get('otp_phone'),HOUR_IN_SECONDS)) return Tosee_SMS_Core::error('rate','تعداد درخواست‌ها زیاد است؛ بعداً تلاش کنید.');
        if (!Tosee_SMS_Core::lock('cooldown:'.$phone,Tosee_SMS_Limits::get('otp_cooldown'))) return Tosee_SMS_Core::error('cooldown','فاصلهٔ مجاز ارسال مجدد هنوز تمام نشده است.');
        if (!Tosee_SMS_Core::lock('phone:'.$phone)) return Tosee_SMS_Core::error('busy','درخواست قبلی در حال پردازش است.');
        try {
            $challenge=bin2hex(random_bytes(24)); $code=self::code_for($challenge);
            $s=Tosee_SMS_Core::settings();
            $result=Tosee_SMS_Gateway::send($phone,$s['otp_template'],['token'=>$code]);
            Tosee_SMS_Gateway::audit('ورود / کد تأیید',$phone,$result,$s['otp_template']);
            if (is_wp_error($result)) return Tosee_SMS_Core::error('send','ارسال کد انجام نشد. مدیر سایت می‌تواند علت دقیق را در گزارش طوسی ببیند.'.(preg_match('/\[TS-[A-F0-9]{16}\]/',$result->get_error_message(),$trace)?' '.$trace[0]:''));
            $data=['phone'=>$phone,'hash'=>Tosee_SMS_Core::hash($challenge.':'.$code),'voice_replay'=>true,'browser'=>Tosee_SMS_Core::hash(self::session()),'attempts'=>0,'uid'=>$uid,'verified'=>false,'stock_product'=>absint(self::value('stock_product'))];
            if (!Tosee_SMS_Core::put('challenge:'.$challenge,$data,Tosee_SMS_Limits::get('otp_ttl'))) return Tosee_SMS_Core::error('storage','نشست ذخیره نشد؛ بعداً دوباره تلاش کنید.');
            // One active challenge per phone. A successful resend invalidates the older code.
            Tosee_SMS_Core::put('active:'.$phone,$challenge,Tosee_SMS_Limits::get('otp_ttl'));
            return ['challenge'=>$challenge,'message'=>'کد تأیید ارسال شد.','expires'=>Tosee_SMS_Limits::get('otp_ttl'),'retry'=>Tosee_SMS_Limits::get('otp_cooldown')];
        } finally { Tosee_SMS_Core::unlock('phone:'.$phone); }
    }
    static function data() {
        $id=self::value('challenge');
        if (!preg_match('/^[a-f0-9]{48}$/D',$id)) return null;
        $d=Tosee_SMS_Core::get('challenge:'.$id);
        return $d && hash_equals($d['browser'],Tosee_SMS_Core::hash(self::session())) && $d['uid']===get_current_user_id() && Tosee_SMS_Core::get('active:'.$d['phone'])===$id ? $d : null;
    }
    static function voice() {
        if (!Tosee_SMS_Admin::voice_ready()) return Tosee_SMS_Core::error('voice','تماس صوتی هنوز آماده نیست؛ از کد پیامکی استفاده کنید.');
        $id=self::value('challenge');
        if (!preg_match('/^[a-f0-9]{48}$/D',$id)) return Tosee_SMS_Core::error('expired','کد منقضی شده است؛ کد تازه بگیرید.');
        if (!Tosee_SMS_Core::lock('challenge:'.$id)) return Tosee_SMS_Core::error('busy','درخواست قبلی در حال پردازش است.');
        try {
            $d=self::data();
            if (!$d || $d['verified']) return Tosee_SMS_Core::error('expired','کد منقضی شده یا قبلاً استفاده شده است.');
            if (empty($d['voice_replay'])) return Tosee_SMS_Core::error('expired','برای تماس صوتی ابتدا کد تازه بگیرید.');
            $phone=$d['phone'];
            if (!Tosee_SMS_Core::lock('cooldown:'.$phone,Tosee_SMS_Limits::get('otp_cooldown'))) return Tosee_SMS_Core::error('cooldown','فاصلهٔ مجاز درخواست کد هنوز تمام نشده است.');
            $ip=(string)((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'unknown'));
            if (!Tosee_SMS_Core::rate('request-ip:'.$ip,Tosee_SMS_Limits::get('otp_ip'),HOUR_IN_SECONDS) || !Tosee_SMS_Core::rate('request-phone:'.$phone,Tosee_SMS_Limits::get('otp_phone'),HOUR_IN_SECONDS)) return Tosee_SMS_Core::error('rate','تعداد درخواست‌ها زیاد است؛ بعداً تلاش کنید.');
            $code=self::code_for($id);
            if (!hash_equals($d['hash'],Tosee_SMS_Core::hash($id.':'.$code))) return Tosee_SMS_Core::error('expired','کد منقضی شده است؛ کد تازه بگیرید.');
            $s=Tosee_SMS_Core::settings();
            $result=Tosee_SMS_Gateway::send_voice($phone,$s['voice_template'],['token'=>$code]);
            Tosee_SMS_Gateway::audit('ورود / تماس صوتی',$phone,$result,$s['voice_template']);
            if (is_wp_error($result)) return Tosee_SMS_Core::error('send','تماس برقرار نشد؛ مدیر سایت علت دقیق را در گزارش طوسی بررسی کند.');
            return ['message'=>'درخواست تماس ثبت شد؛ همان کد پیامک برای شما خوانده می‌شود.','retry'=>Tosee_SMS_Limits::get('otp_cooldown')];
        } finally { Tosee_SMS_Core::unlock('challenge:'.$id); }
    }
    static function verify() {
        $id=self::value('challenge');
        if (!Tosee_SMS_Core::rate('verify-ip:'.((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'')),Tosee_SMS_Limits::get('verify_ip'),600)) return Tosee_SMS_Core::error('rate','تعداد تلاش‌ها زیاد است.');
        if (!Tosee_SMS_Core::lock('challenge:'.$id)) return Tosee_SMS_Core::error('busy','چند لحظه صبر کنید.');
        try {
            $d=self::data();
            if (!$d || $d['verified']) return Tosee_SMS_Core::error('expired','کد منقضی شده یا قبلاً استفاده شده است.');
            if (++$d['attempts']>Tosee_SMS_Limits::get('otp_attempts')) { Tosee_SMS_Core::forget('challenge:'.$id); return Tosee_SMS_Core::error('attempts','تعداد تلاش‌ها تمام شد؛ کد جدید بگیرید.'); }
            // Fixed original expiry: failed attempts never extend the lifetime.
            $d['deadline']=$d['deadline']??(time()+Tosee_SMS_Limits::get('otp_ttl'));
            // The database TTL still caps the original challenge; keep its remaining time below.
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
            $expiry=(int)$wpdb->get_var($wpdb->prepare('SELECT expires FROM %i WHERE k=%s',Tosee_SMS_Core::table('state'),Tosee_SMS_Core::hash('challenge:'.$id)));
            if (!hash_equals($d['hash'],Tosee_SMS_Core::hash($id.':'.Tosee_SMS_Core::digits(self::value('code'))))) {
                Tosee_SMS_Core::put('challenge:'.$id,$d,max(1,$expiry-time()));
                return Tosee_SMS_Core::error('code','کد تأیید درست نیست.');
            }
            unset($d['hash']); $d['verified']=true;
            Tosee_SMS_Core::put('challenge:'.$id,$d,Tosee_SMS_Limits::get('profile_ttl')); Tosee_SMS_Core::put('active:'.$d['phone'],$id,Tosee_SMS_Limits::get('profile_ttl'));
            $owner=self::owner($d['phone']);
            if ($d['uid']) return self::bind($d,$id);
            if ($owner) {
                Tosee_SMS_Core::forget('challenge:'.$id);
                if (self::privileged($owner)) return Tosee_SMS_Core::error('role','برای این حساب از ورود استاندارد وردپرس استفاده کنید.');
                return self::login($owner,(int)($d['stock_product']??0));
            }
            if (!Tosee_SMS_Core::settings()['allow_signup']) return Tosee_SMS_Core::error('signup','عضویت جدید غیرفعال است. برای اتصال شماره به حساب قدیمی، ابتدا با رمز وارد شوید.');
            // Never claim legacy accounts based on an unverified billing phone or email.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded single-row lookup (number 1, count_total false) to prevent duplicate legacy billing_phone binding.
            $legacy=get_users(['meta_key'=>'billing_phone','meta_value'=>$d['phone'],'number'=>1,'count_total'=>false,'fields'=>'ID']);
            if ($legacy) { Tosee_SMS_Core::forget('challenge:'.$id); return Tosee_SMS_Core::error('legacy','این شماره در اطلاعات یک حساب قدیمی وجود دارد. ابتدا با رمز وارد آن حساب شوید و شماره را از فرم طوسی تأیید کنید.'); }
            return ['step'=>'profile','message'=>'شماره تأیید شد؛ عضویت را تکمیل کنید.'];
        } finally { Tosee_SMS_Core::unlock('challenge:'.$id); }
    }
    static function bind($d,$id) {
        global $wpdb;
        if (self::user_phone($d['uid'])) return Tosee_SMS_Core::error('bound','این حساب قبلاً شماره تأییدشده دارد.');
        if (self::owner($d['phone'])) return Tosee_SMS_Core::error('bound','این شماره به حساب دیگری متصل است.');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
        $ok=$wpdb->insert(Tosee_SMS_Core::table('phones'),['phone'=>$d['phone'],'user_id'=>$d['uid'],'verified_at'=>current_time('mysql',true)]);
        Tosee_SMS_Core::forget('challenge:'.$id);
        if (!$ok) return Tosee_SMS_Core::error('bind','اتصال شماره انجام نشد.');
        update_user_meta($d['uid'],'billing_phone',$d['phone']);
        return self::finish($d['uid'],(int)($d['stock_product']??0),'شماره با موفقیت به حساب شما متصل شد.');
    }
    static function profile($raw=[]) {
        global $wpdb;
        $id=self::value('challenge');
        if (!Tosee_SMS_Core::lock('challenge:'.$id)) return Tosee_SMS_Core::error('busy','چند لحظه صبر کنید.');
        try {
            $d=self::data();
            if (!$d || !$d['verified'] || $d['uid']) return Tosee_SMS_Core::error('expired','تأیید شماره منقضی شده است.');
            if (!Tosee_SMS_Core::settings()['allow_signup']) return Tosee_SMS_Core::error('signup','ثبت‌نام غیرفعال است.');
            $values=[];
            foreach(Tosee_SMS_Core::fields() as $key=>$f) {
                if ($f['mode']==='off') continue;
                $v=self::value('field_'.$key);
                if ($f['mode']==='required' && ($v==='' || ($key==='terms' && $v!=='1'))) return new WP_Error('required','فیلد «'.$f['label'].'» الزامی است.',['field'=>$key]);
                if (mb_strlen($v)>100) return new WP_Error('length','طول فیلد بیش از حد مجاز است.',['field'=>$key]);
                if ($key==='email' && $v && (!is_email($v) || email_exists($v))) return new WP_Error('email','ایمیل معتبر نیست یا به حساب دیگری تعلق دارد. برای حساب قبلی با رمز وارد شوید.',['field'=>$key]);
                if(($f['type']??'')==='email'&&$v&&!is_email($v))return new WP_Error('email','ایمیل فیلد «'.$f['label'].'» معتبر نیست.',['field'=>$key]);
                if(($f['type']??'')==='date'){$v=Tosee_SMS_Calendar::posted_iso($raw,'field_'.$key);if($v===false)return new WP_Error('date','تاریخ شمسی معتبر وارد کنید.',['field'=>$key]);}
                $values[$key]=$v;
            }
            if (!Tosee_SMS_Core::lock('phone:'.$d['phone'])) return Tosee_SMS_Core::error('busy','چند لحظه صبر کنید.');
            try {
                if (self::owner($d['phone'])) return Tosee_SMS_Core::error('exists','این شماره قبلاً ثبت شده؛ دوباره وارد شوید.');
                $uid=wp_insert_user(['user_login'=>'ts_'.bin2hex(random_bytes(8)),'user_pass'=>wp_generate_password(32,true,true),'user_email'=>$values['email']??'',
                    'first_name'=>$values['first_name']??'','last_name'=>$values['last_name']??'', 'display_name'=>($values['first_name']??'') ?: 'کاربر',
                    'role'=>get_role('customer') ? 'customer':'subscriber']);
                if (is_wp_error($uid)) return Tosee_SMS_Core::error('user','ساخت حساب انجام نشد؛ اطلاعات را بررسی کنید.');
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
                $ok=$wpdb->insert(Tosee_SMS_Core::table('phones'),['phone'=>$d['phone'],'user_id'=>$uid,'verified_at'=>current_time('mysql',true)]);
                if (!$ok) {
                    require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($uid);
                    return Tosee_SMS_Core::error('claim','ثبت شماره انجام نشد؛ دوباره تلاش کنید.');
                }
                foreach($values as $k=>$v) {
                    if (in_array($k,['first_name','last_name','email'],true)) update_user_meta($uid,'billing_'.$k,$v);
                    elseif ($k==='terms') { if ($v==='1') update_user_meta($uid,'tosee_terms_accepted_at',gmdate('c')); }
                    else update_user_meta($uid,$k,$v);
                }
                update_user_meta($uid,'billing_country','IR'); update_user_meta($uid,'billing_phone',$d['phone']);
                Tosee_SMS_Core::forget('challenge:'.$id);
                return self::login($uid,(int)($d['stock_product']??0));
            } finally { Tosee_SMS_Core::unlock('phone:'.$d['phone']); }
        } finally { Tosee_SMS_Core::unlock('challenge:'.$id); }
    }
    static function finish($id,$stock,$message){
        $r=['done'=>true,'message'=>$message,'redirect'=>self::destination()];
        if($stock&&class_exists('Tosee_SMS_Stock')&&function_exists('wc_get_product')){$sub=Tosee_SMS_Stock::subscribe($id,$stock);$r['stock_registered']=!is_wp_error($sub);$r['message']=is_wp_error($sub)?$sub->get_error_message():'شماره تأیید و درخواست اعلان موجودی این محصول ثبت شد.';}
        return $r;
    }
    static function destination() {
        $url=Tosee_SMS_Core::safe_redirect(self::value('redirect') ?: Tosee_SMS_Core::settings()['redirect']);
        if(class_exists('Tosee_SMS_Account_Experience')){$pending=Tosee_SMS_Account_Experience::pending_notice_destination();if($pending)return $pending;}
        return $url;
    }
    static function login($id,$stock=0) {
        if(self::privileged($id))return Tosee_SMS_Core::error('role','برای حساب مدیریتی از ورود استاندارد وردپرس استفاده کنید.');
        $user=get_user_by('id',$id);
        if (!$user) return Tosee_SMS_Core::error('user','حساب پیدا نشد.');
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
        $check=apply_filters('wp_authenticate_user',$user,'');
        if (is_wp_error($check)) return Tosee_SMS_Core::error('blocked','ورود این حساب مجاز نیست.');
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
        wp_set_current_user($id); wp_set_auth_cookie($id,false,is_ssl()); do_action('wp_login',$user->user_login,$user);
        return self::finish($id,$stock,'با موفقیت وارد شدید.');
    }
}
