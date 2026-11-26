<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Reports {
    static function money($value) {
        if ($value===null || !is_numeric($value)) return 'نامشخص';
        $n=rtrim(rtrim(number_format((float)$value,4,'.',','),'0'),'.');
        return strtr($n, array_combine(str_split('0123456789,.'),preg_split('//u','۰۱۲۳۴۵۶۷۸۹٬٫',-1,PREG_SPLIT_NO_EMPTY)));
    }
    static function stamp($at) {return $at?Tosee_SMS_Calendar::display('Y/m/d H:i:s',(int)$at):'—';}
    static function health() {
        global $wpdb;$now=time();$o=Tosee_SMS_Core::table('outbox');$j=Tosee_SMS_Core::table('journeys');$st=Tosee_SMS_Core::table('stock');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles live SMS outbox summaries and delivery statuses; use the database directly to preserve current state and SQL semantics.
        $pending=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status='pending' AND due<=%d",$o,$now));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles live SMS outbox summaries and delivery statuses; use the database directly to preserve current state and SQL semantics.
        $waiting=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status='watching' AND due<=%d",$j,$now));
        $auto=(int)get_option('tosee_sms_worker_auto',0);$start=get_option('tosee_sms_worker_started',[]);$finish=get_option('tosee_sms_worker_finished',[]);$error=get_option('tosee_sms_worker_error',[]);$schedule_error=get_option('tosee_sms_schedule_error','');
        $engine=get_option('tosee_sms_schedule_engine','wp-cron');$next=$engine==='action-scheduler'&&function_exists('as_next_scheduled_action')?as_next_scheduled_action(Tosee_SMS_Scheduler::HOOK,[],Tosee_SMS_Scheduler::GROUP):wp_next_scheduled(Tosee_SMS_Scheduler::HOOK);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles live SMS outbox summaries and delivery statuses; use the database directly to preserve current state and SQL semantics.
        $waiting+=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status='waiting' AND due<=%d",$st,$now));
        $stale=($pending+$waiting)>0&&(!$auto||$auto<$now-300);$broken=!!$error||!!$schedule_error||!$next||(($start['at']??0)>($finish['at']??0)&&($start['at']??0)<$now-180);
        echo '<div class="ta-card ta-worker '.(($stale||$broken)?'ta-worker-warning':'').'" id="ta-worker-health"><div class="ta-worker-title"><h3>اجرای خودکار صف</h3><span class="ta-badge">'.($broken?'نیازمند بررسی':($stale?'ارسال‌های موعدرسیده منتظر اجرا هستند':'وضعیت اجرا')).'</span></div><dl class="ta-health-grid">';
        foreach(['موتور اجرا'=>$engine==='action-scheduler'?'Action Scheduler':'WP-Cron','آخرین اجرای خودکار'=>self::stamp($auto),'آخرین شروع'=>self::stamp($start['at']??0),'آخرین پایان'=>self::stamp($finish['at']??0),'اجرای بعدی'=>self::stamp(is_numeric($next)?$next:0),'آمادهٔ ارسال'=>(string)$pending,'پیگیری‌های موعدرسیده'=>(string)$waiting,'آخرین روش اجرا'=>['manual'=>'دستی','automatic'=>'زمان‌بندی','background'=>'پس‌زمینه'][$finish['source']??'']??'هنوز ثبت نشده'] as $k=>$v)echo '<div><dt>'.esc_html($k).'</dt><dd>'.esc_html($v).'</dd></div>';
        echo '</dl>';
        if($schedule_error)echo '<p class="ta-error">'.esc_html($schedule_error).'</p>';
        if($error)echo '<p class="ta-error">'.esc_html($error['message']??'خطای پردازش').' · '.esc_html(self::stamp($error['at']??0)).'</p>';
        if($stale)echo '<p>اجرای خودکار به‌موقع ثبت نشده است. ترمیم زمان‌بندی را بزنید؛ اگر وضعیت ادامه داشت، اجرای زمان‌بند و ارتباط داخلی سایت در هاست بررسی شود.</p>';
        if(defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON)echo '<p class="ta-muted">WP-Cron در تنظیمات این سایت غیرفعال است.</p>';
        echo '<button type="submit" class="button" form="ta-repair-form">بررسی و ترمیم زمان‌بندی</button></div>';
    }
    static function panel() {
        global $wpdb;$t=Tosee_SMS_Core::table('outbox');
        $statuses=[''=>'همهٔ وضعیت‌ها','pending'=>'در صف','sending'=>'در حال ارسال','accepted'=>'پذیرفته‌شده','failed'=>'خطا','uncertain'=>'نامشخص','cancelled'=>'لغوشده'];
        $events=Tosee_SMS_Core::events()+['__forms'=>'فرم‌های المنتور','ورود / کد تأیید'=>'کد ورود','ارسال آزمایشی مدیر'=>'آزمون مدیر','recovery'=>'بازیابی سبد','repeat'=>'خرید مجدد','stock'=>'اعلان موجودی'];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $status=isset($_GET['sms_status'])&&is_scalar($_GET['sms_status'])?sanitize_key(wp_unslash($_GET['sms_status'])):'';if(!isset($statuses[$status]))$status='';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $event=isset($_GET['sms_event'])&&is_scalar($_GET['sms_event'])?sanitize_text_field(wp_unslash($_GET['sms_event'])):'';if(!isset($events[$event]))$event='';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $days=isset($_GET['sms_days'])&&is_scalar($_GET['sms_days'])?(int)$_GET['sms_days']:30;if(!in_array($days,[1,7,30,60,90],true))$days=30;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $page=max(1,min(10000,absint($_GET['sms_page']??1)));$since=gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS);
        $event_like=$event==='__forms'?$wpdb->esc_like('فرم: ').'%':'';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles live SMS outbox summaries and delivery statuses; use the database directly to preserve current state and SQL semantics.
        $summary=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total,SUM(status='accepted') accepted,SUM(delivery=10 AND status='accepted') delivered,SUM(status='failed') failed,SUM(status='uncertain') uncertain,SUM(cost) cost,COUNT(cost) cost_known FROM %i WHERE created_at>=%s AND (%s='' OR status=%s) AND (%s='' OR (%s='__forms' AND event LIKE %s) OR event=%s)",$t,$since,$status,$status,$event,$event,$event_like,$event));
        echo '<div class="ta-card" id="ta-send-report"><h3>گزارش هر ارسال</h3><div class="ta-report-filters"><label>وضعیت<select name="sms_status" form="ta-report-filter">';foreach($statuses as $v=>$label)echo '<option value="'.esc_attr($v).'" '.selected($status,$v,false).'>'.esc_html($label).'</option>';
        echo '</select></label><label>رویداد<select name="sms_event" form="ta-report-filter"><option value="">همهٔ رویدادها</option>';foreach($events as $v=>$label)echo '<option value="'.esc_attr($v).'" '.selected($event,$v,false).'>'.esc_html($label).'</option>';
        echo '</select></label><label>بازه<select name="sms_days" form="ta-report-filter">';foreach([1=>'۲۴ ساعت',7=>'۷ روز',30=>'۳۰ روز',60=>'۶۰ روز',90=>'۹۰ روز'] as $v=>$label)echo '<option value="'.esc_attr($v).'" '.selected($days,$v,false).'>'.esc_attr($label).'</option>';
        echo '</select></label><button class="button" type="submit" form="ta-report-filter">اعمال فیلتر</button></div><div class="ta-stats">';
        foreach(['کل'=>(int)$summary->total,'پذیرفته‌شده'=>(int)$summary->accepted,'تحویل‌شده'=>(int)$summary->delivered,'خطا'=>(int)$summary->failed,'نامشخص'=>(int)$summary->uncertain] as $label=>$v)echo '<div><small>'.esc_html($label).'</small><strong>'.esc_attr($v).'</strong></div>';
        echo '</div><p>جمع هزینهٔ اعلامی سرویس: <b>'.((int)$summary->cost_known?esc_html(self::money($summary->cost)).' ریال':'نامشخص').'</b> · هزینهٔ ثبت‌شده برای '.(int)$summary->cost_known.' از '.(int)$summary->total.' ارسال. مقدار اعلام‌نشده صفر محسوب نمی‌شود.</p><div class="ta-table-scroll"><table class="ta-logs"><thead><tr><th>زمان / رویداد</th><th>گیرنده</th><th>وضعیت / تحویل</th><th>جزئیات</th></tr></thead><tbody>';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles live SMS outbox summaries and delivery statuses; use the database directly to preserve current state and SQL semantics.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE created_at>=%s AND (%s='' OR status=%s) AND (%s='' OR (%s='__forms' AND event LIKE %s) OR event=%s) ORDER BY id DESC LIMIT 50 OFFSET %d",$t,$since,$status,$status,$event,$event,$event_like,$event,($page-1)*50));
        foreach($rows as $r) {
            $phone=Tosee_SMS_Core::phone($r->phone);$masked=$phone?substr($phone,0,4).'***'.substr($phone,-4):$r->phone;
            echo '<tr><td>'.esc_html(self::stamp(strtotime($r->created_at.' UTC'))).'<br>'.esc_html($events[$r->event]??$r->event).($r->source_id?'<br>سفارش #'.(int)$r->source_id:'').'</td><td dir="ltr">'.esc_html($masked).'</td><td>'.esc_html($statuses[$r->status]??$r->status).'<br>'.esc_html(Tosee_SMS_Gateway::delivery_labels()[$r->delivery]??'وضعیت اعلام نشده').'</td><td><details><summary>جزئیات ارسال #'.(int)$r->id.'</summary><dl class="ta-report-details">';
            $fields=['الگو'=>$r->template_name?:'—','شناسهٔ سرویس'=>$r->message_id?:'—','تعداد تلاش'=>(int)$r->attempts,'زمان موعد'=>self::stamp($r->due),'آخرین تلاش'=>self::stamp($r->last_attempt_at),'زمان پذیرش'=>self::stamp($r->accepted_at),'کد سرویس'=>$r->provider_status?:'—','کد خطا'=>$r->error_code?:'—','هزینه (ریال)'=>$r->cost===null?'نامشخص':self::money($r->cost),'تعداد بخش'=>$r->parts===null?'اعلام نشده':(int)$r->parts,'توضیح'=>$r->result?:'—'];
            foreach($fields as $k=>$v)echo '<div><dt>'.esc_html($k).'</dt><dd>'.esc_html((string)$v).'</dd></div>';
            echo '</dl></details></td></tr>';
        }
        if(!$rows)echo '<tr><td colspan="4">ارسالی در این بازه پیدا نشد.</td></tr>';
        echo '</tbody></table></div><div class="ta-pagination">';$pages=max(1,(int)ceil((int)$summary->total/50));$base=Tosee_SMS_Admin::url('logs');
        if($page>1)echo '<a class="button" href="'.esc_url(add_query_arg(['sms_status'=>$status,'sms_event'=>$event,'sms_days'=>$days,'sms_page'=>$page-1],$base)).'">قبلی</a>';
        echo '<span>صفحهٔ '.esc_attr($page).' از '.esc_attr($pages).'</span>';
        if($page<$pages)echo '<a class="button" href="'.esc_url(add_query_arg(['sms_status'=>$status,'sms_event'=>$event,'sms_days'=>$days,'sms_page'=>$page+1],$base)).'">بعدی</a>';
        echo '</div></div>';
    }
}
