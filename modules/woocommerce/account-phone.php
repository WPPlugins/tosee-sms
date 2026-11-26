<?php
defined('ABSPATH') || exit;
/** Changing a login identity requires proof of both old and new numbers. */
class Tosee_SMS_Account_Phone {
    static function boot(){add_action('wp_ajax_tosee_account_change_phone',[__CLASS__,'endpoint']);}
    static function key($uid){return 'account-phone-change:'.$uid.':'.hash('sha256',wp_get_session_token());}
    static function code($challenge){return Tosee_SMS_Auth::code_for($challenge);}
    static function endpoint(){
        if(!is_user_logged_in())Tosee_SMS_Diagnostics::json_error(['message'=>'ابتدا وارد حساب شوید.'],401);
        check_ajax_referer('tosee_account','nonce');
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['phone'])||!Tosee_SMS_Account::phone_login_ready())Tosee_SMS_Diagnostics::json_error(['message'=>'تغییر شماره فعال نیست.'],403);
        $uid=get_current_user_id();if(Tosee_SMS_Auth::privileged($uid))Tosee_SMS_Diagnostics::json_error(['message'=>'تغییر شمارهٔ حساب مدیریتی از این فرم انجام نمی‌شود.'],403);
        $result=self::process($uid,Tosee_SMS_Account_Experience::posted('step'));
        if(is_wp_error($result))Tosee_SMS_Diagnostics::json_error(['message'=>$result->get_error_message()],400);
        wp_send_json_success($result);
    }
    static function send_stage($uid,$data,$phase){
        $phone=$phase==='old'?$data['old']:$data['new'];
        if(!Tosee_SMS_Core::rate('account-phone-send:'.$uid,6,HOUR_IN_SECONDS)||!Tosee_SMS_Core::rate('request-phone:'.$phone,Tosee_SMS_Limits::get('otp_phone'),HOUR_IN_SECONDS))return Tosee_SMS_Core::error('rate','تعداد درخواست‌ها زیاد است؛ بعداً تلاش کنید.');
        if(!Tosee_SMS_Core::lock('cooldown:'.$phone,Tosee_SMS_Limits::get('otp_cooldown')))return Tosee_SMS_Core::error('cooldown','برای ارسال دوباره کمی صبر کنید.');
        $challenge=bin2hex(random_bytes(24));$template=Tosee_SMS_Core::settings()['otp_template'];$result=Tosee_SMS_Gateway::send($phone,$template,['token'=>self::code($challenge)]);Tosee_SMS_Gateway::audit('تغییر شماره حساب / '.$phase,$phone,$result,$template);
        if(is_wp_error($result))return Tosee_SMS_Core::error('send','ارسال کد انجام نشد؛ دوباره تلاش کنید.');
        $data['phase']=$phase;$data['challenge']=$challenge;$data['attempts']=0;$data['expires']=time()+Tosee_SMS_Limits::get('otp_ttl');
        if(!Tosee_SMS_Core::put(self::key($uid),$data,Tosee_SMS_Limits::get('otp_ttl')))return Tosee_SMS_Core::error('storage','نشست تأیید ذخیره نشد.');
        return ['phase'=>$phase,'message'=>$phase==='old'?'کد تأیید به شمارهٔ فعلی ارسال شد.':'شمارهٔ فعلی تأیید شد؛ کد دوم به شمارهٔ جدید ارسال شد.'];
    }
    static function process($uid,$step){
        if(!Tosee_SMS_Core::lock('account-phone-change-lock:'.$uid,90))return Tosee_SMS_Core::error('busy','درخواست قبلی در حال بررسی است.');
        try{
            $old=Tosee_SMS_Auth::user_phone($uid);if(!$old)return Tosee_SMS_Core::error('phone','ابتدا شمارهٔ فعلی حساب را تأیید کنید.');
            if($step==='start'){
                $new=Tosee_SMS_Core::phone(Tosee_SMS_Account_Experience::posted('phone'));if(!$new||$new===$old)return Tosee_SMS_Core::error('phone','یک شمارهٔ جدید معتبر وارد کنید.');
                if(Tosee_SMS_Auth::owner($new))return Tosee_SMS_Core::error('phone','این شماره قابل اتصال نیست.');
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded single-row lookup (number 1, count_total false) to prevent duplicate legacy billing_phone binding.
                $legacy=get_users(['meta_key'=>'billing_phone','meta_value'=>$new,'exclude'=>[$uid],'number'=>1,'count_total'=>false,'fields'=>'ID']);if($legacy)return Tosee_SMS_Core::error('phone','این شماره در حساب دیگری ثبت شده است.');
                return self::send_stage($uid,['old'=>$old,'new'=>$new],'old');
            }
            $data=Tosee_SMS_Core::get(self::key($uid));if(!is_array($data)||($data['old']??'')!==$old||($data['expires']??0)<time())return Tosee_SMS_Core::error('expired','تأیید منقضی شده است؛ از ابتدا شروع کنید.');
            if($step==='resend')return self::send_stage($uid,$data,$data['phase']);
            if($step!=='verify')return Tosee_SMS_Core::error('step','درخواست معتبر نیست.');
            $code=Tosee_SMS_Core::digits(Tosee_SMS_Account_Experience::posted('code'));
            if(++$data['attempts']>Tosee_SMS_Limits::get('otp_attempts')){Tosee_SMS_Core::forget(self::key($uid));return Tosee_SMS_Core::error('attempts','تعداد تلاش‌ها تمام شد؛ از ابتدا شروع کنید.');}
            if(!Tosee_SMS_Core::put(self::key($uid),$data,max(1,$data['expires']-time())))return Tosee_SMS_Core::error('storage','ثبت تلاش تأیید انجام نشد؛ دوباره تلاش کنید.');
            if(!preg_match('/^[0-9]{6}$/D',$code)||!hash_equals(self::code($data['challenge']),$code))return Tosee_SMS_Core::error('code','کد تأیید درست نیست.');
            if($data['phase']==='old')return self::send_stage($uid,$data,'new');
            if($data['phase']!=='new')return Tosee_SMS_Core::error('step','نشست تأیید معتبر نیست.');
            global $wpdb;
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded single-row lookup (number 1, count_total false) to prevent duplicate legacy billing_phone binding.
            if(Tosee_SMS_Auth::owner($data['new'])||get_users(['meta_key'=>'billing_phone','meta_value'=>$data['new'],'exclude'=>[$uid],'number'=>1,'count_total'=>false,'fields'=>'ID'])){Tosee_SMS_Core::forget(self::key($uid));return Tosee_SMS_Core::error('phone','شمارهٔ جدید قابل اتصال نیست.');}
            // Consume the challenge and compare the old identity in the atomic UPDATE.
            Tosee_SMS_Core::forget(self::key($uid));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom phone ownership index; use the database directly to preserve current state and SQL semantics.
            $ok=$wpdb->update(Tosee_SMS_Core::table('phones'),['phone'=>$data['new'],'verified_at'=>current_time('mysql',true)],['user_id'=>$uid,'phone'=>$old]);
            if($ok!==1)return Tosee_SMS_Core::error('save','شماره تغییر نکرد؛ دوباره تلاش کنید.');
            // Identity is already committed; billing metadata must not turn success into a retry.
            update_user_meta($uid,'billing_phone',$data['new']);
            if(class_exists('WP_Session_Tokens'))WP_Session_Tokens::get_instance($uid)->destroy_others(wp_get_session_token());
            Tosee_SMS_Account_Experience::notice($uid,'activity','شمارهٔ ورود تغییر کرد','شمارهٔ تأییدشدهٔ حساب با تأیید شمارهٔ قبلی و جدید تغییر کرد.');
            return ['phase'=>'done','phone'=>$data['new'],'message'=>'شمارهٔ حساب تغییر کرد؛ نشست‌های دیگر بسته شدند.'];
        }finally{Tosee_SMS_Core::unlock('account-phone-change-lock:'.$uid);}
    }
    static function form(){
        if(Tosee_SMS_Auth::privileged(get_current_user_id())||!Tosee_SMS_Account::phone_login_ready())return;
        echo '<form class="tsa-phone-change" data-tsa-phone-change><h3>تغییر شمارهٔ ورود</h3><p>ابتدا شمارهٔ فعلی و سپس شمارهٔ جدید با کد پیامکی تأیید می‌شوند.</p><label>شمارهٔ جدید<input name="phone" type="tel" inputmode="tel" dir="ltr" autocomplete="tel" required></label><label data-tsa-change-code hidden><span data-tsa-change-label>کد شمارهٔ فعلی</span><input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr"></label><div><button class="button" type="submit" data-tsa-change-submit>ارسال کد به شمارهٔ فعلی</button> <button class="button" type="button" data-tsa-change-resend hidden>ارسال دوبارهٔ کد</button> <button class="button" type="button" data-tsa-change-restart hidden>شروع دوباره</button></div><p data-tsa-change-status role="status" aria-live="polite"></p></form>';
    }
}
