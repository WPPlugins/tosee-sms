<?php
defined('ABSPATH') || exit;

/** Own scheduling and execution records; never a public SMS gateway. */
class Tosee_SMS_Scheduler {
    const HOOK='tosee_sms_tick';
    const GROUP='tosee-sms';
    static function boot() {
        add_action('init',[__CLASS__,'ensure'],30);
        add_action('action_scheduler_ensure_recurring_actions',[__CLASS__,'ensure']);
        add_action(self::HOOK,fn()=>self::run('automatic'));
        add_action('shutdown',[__CLASS__,'dispatch'],99);
        add_action('wp_ajax_tosee_sms_worker',[__CLASS__,'endpoint']);
        add_action('wp_ajax_nopriv_tosee_sms_worker',[__CLASS__,'endpoint']);
        add_action('admin_post_tosee_sms_repair',function(){if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');if(!Tosee_SMS_Admin::setup_ready())Tosee_SMS_Admin::back('تا تکمیل اتصال و آزمون، ترمیم زمان‌بندی قفل است.');delete_transient('tosee_sms_schedule_check');self::ensure();Tosee_SMS_Admin::back('زمان‌بندی بررسی و در صورت نیاز ترمیم شد.');});
    }
    static function has_as() {
        return function_exists('as_schedule_recurring_action') && function_exists('as_next_scheduled_action') && did_action('init');
    }
    static function ensure() {
        if(get_transient('tosee_sms_schedule_check'))return;
        if(!Tosee_SMS_Core::lock('schedule-repair',30))return;
        try {
            if(self::has_as()) {
                $exists=function_exists('as_has_scheduled_action') ? as_has_scheduled_action(self::HOOK,[],self::GROUP) : as_next_scheduled_action(self::HOOK,[],self::GROUP)!==false;
                if(!$exists) {
                    $id=as_schedule_recurring_action(time()+30,60,self::HOOK,[],self::GROUP,true);
                    if(!$id){update_option('tosee_sms_schedule_error','ثبت کار پس‌زمینه انجام نشد.',false);return;}
                    update_option('tosee_sms_schedule_repaired',time(),false);
                }
                wp_clear_scheduled_hook(self::HOOK);
                update_option('tosee_sms_schedule_engine','action-scheduler',false);
            } else {
                if(!wp_next_scheduled(self::HOOK)) {
                    $r=wp_schedule_event(time()+30,'tosee_minute',self::HOOK,[],true);
                    if(is_wp_error($r)||!$r){update_option('tosee_sms_schedule_error','ثبت رویداد وردپرس انجام نشد.',false);return;}
                    update_option('tosee_sms_schedule_repaired',time(),false);
                }
                update_option('tosee_sms_schedule_engine','wp-cron',false);
            }
            delete_option('tosee_sms_schedule_error');set_transient('tosee_sms_schedule_check',1,60);
        } finally {Tosee_SMS_Core::unlock('schedule-repair');}
    }
    static function run($source='automatic') {
        if(!Tosee_SMS_Admin::setup_ready())return false;
        if(!Tosee_SMS_Core::lock('scheduler-run',180))return false;
        $now=time();update_option('tosee_sms_worker_started',['at'=>$now,'source'=>$source],false);
        try {
            Tosee_SMS_Sales::cleanup();
            if(Tosee_SMS_Notifications::tick()===false)return false;
            update_option('tosee_sms_worker_finished',['at'=>time(),'source'=>$source],false);
            if($source!=='manual')update_option('tosee_sms_worker_auto',time(),false);
            delete_option('tosee_sms_worker_error');return true;
        } catch(Throwable $e) {
            update_option('tosee_sms_worker_error',['at'=>time(),'message'=>'پردازش صف با خطای داخلی متوقف شد.','type'=>get_class($e)],false);
            throw $e;
        } finally {Tosee_SMS_Core::unlock('scheduler-run');}
    }
    static function dispatch() {
        if((defined('DOING_CRON')&&DOING_CRON)||(defined('WP_CLI')&&WP_CLI)||wp_doing_ajax())return;
        if(!Tosee_SMS_Admin::setup_ready())return;
        // At most one loopback per minute, only if this plugin has due work.
        if(!Tosee_SMS_Core::lock('worker-wakeup',60))return;
        global $wpdb;$out=Tosee_SMS_Core::table('outbox');$j=Tosee_SMS_Core::table('journeys');$st=Tosee_SMS_Core::table('stock');$now=time();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles fresh due-job checks across the private queues; use the database directly to preserve current state and SQL semantics.
        $due=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE (status='pending' AND due<=%d) OR (status='accepted' AND delivery_due>0 AND delivery_due<=%d) LIMIT 1",$out,$now,$now));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles fresh due-job checks across the private queues; use the database directly to preserve current state and SQL semantics.
        if(!$due)$due=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE status='watching' AND due<=%d LIMIT 1",$j,$now));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles fresh due-job checks across the private queues; use the database directly to preserve current state and SQL semantics.
        if(!$due)$due=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE status='waiting' AND due<=%d LIMIT 1",$st,$now));
        if(!$due)return;
        $nonce=bin2hex(random_bytes(24));Tosee_SMS_Core::put('worker-ticket:'.$nonce,1,120);
        $r=wp_remote_post(admin_url('admin-ajax.php'),['timeout'=>0.01,'blocking'=>false,'redirection'=>0,'sslverify'=>true,'body'=>['action'=>'tosee_sms_worker','ticket'=>$nonce,'proof'=>Tosee_SMS_Core::hash('worker:'.$nonce)]]);
        if(is_wp_error($r))update_option('tosee_sms_loopback_error',time(),false);
    }
    static function endpoint() {
        nocache_headers();$ticket=Tosee_SMS_Auth::value('ticket');$proof=Tosee_SMS_Auth::value('proof');
        if(((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):''))!=='POST'||!preg_match('/^[a-f0-9]{48}$/D',$ticket)||!hash_equals(Tosee_SMS_Core::hash('worker:'.$ticket),$proof)||!Tosee_SMS_Core::get('worker-ticket:'.$ticket)||!Tosee_SMS_Core::lock('worker-ticket-use:'.$ticket,180))Tosee_SMS_Diagnostics::json_error(null,403);
        Tosee_SMS_Core::forget('worker-ticket:'.$ticket);self::run('background');wp_send_json_success();
    }
    static function stop() {
        wp_clear_scheduled_hook(self::HOOK);
        if(function_exists('as_unschedule_all_actions'))as_unschedule_all_actions(self::HOOK,[],self::GROUP);
        delete_transient('tosee_sms_schedule_check');
    }
    static function next_allowed($at=null) {
        $at=$at??time();$s=Tosee_SMS_Core::settings()['quiet'];if(empty($s['enabled']))return $at;
        $dt=(new DateTimeImmutable('@'.$at))->setTimezone(wp_timezone());
        [$sh,$sm]=array_map('intval',explode(':',$s['start']));[$eh,$em]=array_map('intval',explode(':',$s['end']));
        $start=$sh*60+$sm;$end=$eh*60+$em;$now=(int)$dt->format('H')*60+(int)$dt->format('i');
        if($start===$end)return $at;
        $allowed=$start<$end?($now>=$start&&$now<$end):($now>=$start||$now<$end);
        if($allowed)return $at;
        $next=$dt->setTime($sh,$sm,0);if($next->getTimestamp()<=$at)$next=$next->modify('+1 day');return $next->getTimestamp();
    }
}
