<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Gateway {
    static function token_limits(){return ['token'=>0,'token2'=>0,'token3'=>0,'token10'=>5,'token20'=>8];}
    static function validate($template,$tokens) {
        if(!is_string($template)||trim($template)==='')return Tosee_SMS_Core::error('template','نام الگوی پیامک ثبت نشده است؛ مدیر باید نام انگلیسی الگوی تأییدشده را در تنظیمات همین پیام وارد کند.');
        if (!preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$template)) return Tosee_SMS_Core::error('template','نام الگو باید انگلیسی، بدون فاصله و زیرخط باشد.');
        if (!isset($tokens['token']) || (string)$tokens['token']==='') return Tosee_SMS_Core::error('token','متغیر token الزامی است.');
        $limits=self::token_limits();
        foreach ($tokens as $key=>$value) {
            if (!array_key_exists($key,$limits)) return Tosee_SMS_Core::error('token','نام متغیر الگو معتبر نیست.');
            $s=(string)$value; $limit=$limits[$key];
            $reason='';
            if(trim($s)==='')$reason='خالی است. منبع متغیر را بررسی کنید.';
            elseif(mb_strlen($s)>100)$reason='بیشتر از ۱۰۰ نویسه است.';
            elseif(preg_match('/[\r\n\t_]/u',$s))$reason='زیرخط، تب یا خط جدید دارد.';
            elseif(substr_count($s,' ')>$limit)$reason=$limit?'بیش از '.$limit.' فاصله دارد.':'فاصله دارد و این متغیر فقط مقدار بدون فاصله می‌پذیرد.';
            if($reason!=='')return Tosee_SMS_Core::error('token','مقدار %'.$key.' '.$reason);
        }
        return true;
    }
    static function send($phone,$template,$tokens,$timeout=15,$setup_test=false) {
        if(!$setup_test&&!Tosee_SMS_Admin::setup_ready()) return Tosee_SMS_Core::error('setup','ارسال پیامک تا ثبت کلید API، نام الگوی ورود و آزمون موفق قفل است.');
        if (!Tosee_SMS_Core::phone($phone)) return Tosee_SMS_Core::error('phone','شماره موبایل معتبر نیست.');
        $valid=self::validate($template,$tokens); if (is_wp_error($valid)) return $valid;
        $s=Tosee_SMS_Core::settings();$capacity=Tosee_SMS_Limits::get('provider_minute');
        if(!Tosee_SMS_Core::rate('provider-minute',$capacity,60))return Tosee_SMS_Core::error('capacity','ظرفیت ارسال این دقیقه تکمیل است؛ کمی بعد تلاش کنید.');
        if (!Tosee_SMS_Core::rate('all-sends',max(1,(int)$s['daily_limit']),DAY_IN_SECONDS)) return Tosee_SMS_Core::error('quota','سقف روزانه درخواست ارسال این سایت پر شده است.');
        try{$r=Tosee_SMS_Provider::driver()->send($phone,$template,$tokens,$timeout);}catch(Throwable $e){return Tosee_SMS_Core::error('uncertain','ارسال با خطای اتصال متوقف شد؛ احتمال ارسال وجود دارد، تکرار خودکار انجام نشد.');}
        if(is_wp_error($r))return $r;
        if(!is_array($r)||empty($r['message_id'])||!is_scalar($r['message_id']))return Tosee_SMS_Core::error('uncertain','پاسخ سرویس قابل تأیید نیست؛ تکرار خودکار انجام نشد.');
        return ['message_id'=>substr(sanitize_text_field((string)$r['message_id']),0,40),'status'=>(int)($r['status']??0),'cost'=>isset($r['cost'])&&is_numeric($r['cost'])&&$r['cost']>=0?(float)$r['cost']:null,'parts'=>isset($r['parts'])&&is_numeric($r['parts'])&&$r['parts']>0?(int)$r['parts']:null];
    }
    static function send_test($phone,$template,$tokens,$timeout=15) {return self::send($phone,$template,$tokens,$timeout,true);}
    static function send_voice($phone,$template,$tokens,$timeout=15) {
        if (!Tosee_SMS_Admin::setup_ready()) return Tosee_SMS_Core::error('setup','اتصال پیامکی آماده نیست.');
        if (!Tosee_SMS_Core::phone($phone)) return Tosee_SMS_Core::error('phone','شماره موبایل معتبر نیست.');
        $valid=self::validate($template,$tokens);if(is_wp_error($valid))return $valid;
        if (!preg_match('/^[0-9]+$/D',(string)$tokens['token'])) return Tosee_SMS_Core::error('token','کد تماس صوتی باید فقط عدد باشد.');
        $driver=Tosee_SMS_Provider::driver();
        if (!$driver instanceof Tosee_SMS_Voice_Provider_Interface) return Tosee_SMS_Core::error('voice_provider','ارائه‌دهندهٔ فعلی تماس صوتی را پشتیبانی نمی‌کند.');
        $s=Tosee_SMS_Core::settings();
        if(!Tosee_SMS_Core::rate('provider-minute',Tosee_SMS_Limits::get('provider_minute'),60))return Tosee_SMS_Core::error('capacity','ظرفیت ارسال این دقیقه تکمیل است.');
        if(!Tosee_SMS_Core::rate('all-sends',max(1,(int)$s['daily_limit']),DAY_IN_SECONDS))return Tosee_SMS_Core::error('quota','سقف روزانه ارسال این سایت پر شده است.');
        try {
            $r=$driver->send_voice($phone,$template,$tokens,$timeout);
        } catch(Throwable $e) {return Tosee_SMS_Core::error('uncertain','وضعیت تماس نامشخص است؛ درخواست خودکار تکرار نشد.');}
        if(is_wp_error($r))return $r;
        if(!is_array($r)||empty($r['message_id'])||!is_scalar($r['message_id']))return Tosee_SMS_Core::error('uncertain','پاسخ سرویس قابل تأیید نیست؛ درخواست خودکار تکرار نشد.');
        return ['message_id'=>substr(sanitize_text_field((string)$r['message_id']),0,40),'status'=>(int)($r['status']??0),'cost'=>isset($r['cost'])&&is_numeric($r['cost'])&&$r['cost']>=0?(float)$r['cost']:null,'parts'=>null];
    }
    static function audit($event,$phone,$result,$template='') {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles SMS outbox delivery records and transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->insert(Tosee_SMS_Core::table('outbox'),[
            'template_name'=>$template,'attempts'=>1,'event_key'=>hash('sha256',wp_generate_uuid4()),'event'=>$event,'phone'=>substr($phone,0,4).'***'.substr($phone,-4),'payload'=>'{}',
            'status'=>is_wp_error($result)?($result->get_error_code()==='uncertain'?'uncertain':'failed'):'accepted',
            'message_id'=>is_wp_error($result)?'':$result['message_id'],
            'result'=>is_wp_error($result)?$result->get_error_message():'پذیرفته‌شده توسط سرویس؛ تأیید تحویل نیست.',
            'created_at'=>current_time('mysql',true),'due'=>time(),
            'connection'=>Tosee_SMS_Core::connection(),'accepted_at'=>is_wp_error($result)?0:time(),'last_attempt_at'=>time(),'cost'=>is_wp_error($result)?null:($result['cost']??null),'parts'=>is_wp_error($result)?null:($result['parts']??null),'error_code'=>is_wp_error($result)?$result->get_error_code():'','provider_status'=>is_wp_error($result)?(preg_match('/^provider_(\d+)$/',$result->get_error_code(),$m)?(int)$m[1]:0):200,
            'delivery'=>is_wp_error($result)?0:(int)$result['status'],
            'delivery_due'=>is_wp_error($result)?0:time()+300,
        ]);
    }
    static function delivery_labels() {
        return [0=>'هنوز بررسی نشده',1=>'در صف سرویس',2=>'زمان‌بندی‌شده',4=>'ارسال به مخابرات',5=>'ارسال به مخابرات',6=>'خطای ارسال',10=>'تحویل گیرنده',11=>'به گیرنده نرسیده',13=>'لغوشده',14=>'مسدودشده',100=>'وضعیت قابل دریافت نیست'];
    }
    static function poll_delivery() {
        global $wpdb; $t=Tosee_SMS_Core::table('outbox');
        $key=Tosee_SMS_Core::key(); if (!$key || !Tosee_SMS_Admin::setup_ready() || !Tosee_SMS_Core::lock('delivery-poll',30)) return;
        try {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles SMS outbox delivery records and transitions; use the database directly to preserve current state and SQL semantics.
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id,message_id,delivery_checks FROM %i WHERE status='accepted' AND connection=%s AND message_id<>'' AND delivery_checks<10 AND delivery_due>0 AND delivery_due<=%d AND created_at>=%s ORDER BY delivery_due LIMIT 50",$t,Tosee_SMS_Core::connection(),time(),gmdate('Y-m-d H:i:s',time()-47*HOUR_IN_SECONDS)));
            if (!$rows) return;
            $ids=array_column($rows,'message_id');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles SMS outbox delivery records and transitions; use the database directly to preserve current state and SQL semantics.
            foreach($rows as $row) $wpdb->update($t,['delivery_due'=>time()+1800,'delivery_checks'=>(int)$row->delivery_checks+1],['id'=>$row->id]);
            try{$entries=Tosee_SMS_Provider::driver()->statuses($ids);}catch(Throwable $e){Tosee_SMS_Diagnostics::exception($e,'sms','delivery_exception');return;}
            if(is_wp_error($entries)||!is_array($entries))return;
            foreach($rows as $row) if(isset($entries[$row->message_id])) {
                $d=$entries[$row->message_id];$terminal=in_array($d,[6,10,11,13,14,100],true);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles SMS outbox delivery records and transitions; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['delivery'=>$d,'delivery_due'=>$terminal||$row->delivery_checks>=9?0:time()+1800],['id'=>$row->id]);
            }
        } finally { Tosee_SMS_Core::unlock('delivery-poll'); }
    }
}
