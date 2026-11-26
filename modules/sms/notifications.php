<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Notifications {
    static function boot() {
        add_action('woocommerce_order_status_changed',function($id,$from,$to){
            if ($from==='checkout-draft' || $to==='checkout-draft') return;
            self::order($id,'status:'.$to);
            self::order($id,'admin_status:'.$to);
        },20,3);


    }
    static function order($id,$event) {
        if (!function_exists('wc_get_order')||!isset(Tosee_SMS_Core::events()[$event])) return;
        $s=Tosee_SMS_Core::settings(); $r=$s['rules'][$event]??[];
        if (empty($r['enabled'])) return;
        $order=wc_get_order($id); if (!$order || $order->get_status()==='checkout-draft') return;
        $phones=Tosee_SMS_Core::is_admin_event($event)?Tosee_SMS_Core::admin_phones():[$order->get_billing_phone()];
        foreach($phones as $index=>$phone) {
        $data=['order_id'=>(string)$order->get_order_number(),'first_name'=>$order->get_billing_first_name(),
            'last_name'=>$order->get_billing_last_name(),'full_name'=>trim($order->get_billing_first_name().' '.$order->get_billing_last_name()),
            'total'=>(string)$order->get_total(),'currency'=>$order->get_currency(),'status'=>Tosee_SMS_Core::order_status_label($order->get_status()),
            'phone'=>Tosee_SMS_Core::phone($phone)];
        $data=apply_filters('tosee_sms_order_variables',$data,$order,$event);
        $tokens=self::map($r['map']??[],$data);
        self::enqueue('order:'.$id.':'.$event.($index?':'.hash('sha256',$phone):''),$event,$phone,$r['template']??'',$tokens,(int)($r['delay']??0),$id);
        }
    }
    static function map($mapping,$data) {
        $tokens=[];
        foreach($mapping as $token=>$source) {
            if ($source==='') continue;
            $tokens[$token]=isset($data[$source]) && is_scalar($data[$source]) ? sanitize_text_field((string)$data[$source]) : '';
        }
        return $tokens;
    }
    static function enqueue($key,$event,$phone,$template,$tokens,$delay=0,$source_id=0,$journey_id=0,$subscription_id=0,$require_pending=false) {
        global $wpdb;
        $phone=Tosee_SMS_Core::phone($phone);
        $valid=$phone ? Tosee_SMS_Gateway::validate($template,$tokens) : Tosee_SMS_Core::error('phone','شماره گیرنده معتبر نیست.');
        $status=is_wp_error($valid)?'failed':'pending';
        $payload=$status==='pending' ? Tosee_SMS_Core::seal(wp_json_encode(['template'=>$template,'tokens'=>$tokens])) : '';
        if (is_wp_error($payload)) { $valid=$payload; $status='failed'; $payload=''; }
        $priority=in_array($event,['recovery','repeat','stock'],true)?80:(in_array($event,['paid','admin_paid'],true)?10:(str_starts_with($event,'فرم:')?30:20));
        $t=Tosee_SMS_Core::table('outbox');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        $insert=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (event_key,event,phone,payload,status,result,created_at,due,source_id,journey_id,connection,template_name,subscription_id,error_code,priority) VALUES (%s,%s,%s,%s,%s,%s,%s,%d,%d,%d,%s,%s,%d,%s,%d)",$t,
            hash('sha256',$key),$event,$phone,$payload,$status,is_wp_error($valid)?$valid->get_error_message():'در صف ارسال',current_time('mysql',true),time()+max(0,min(1440,$delay))*60,absint($source_id),absint($journey_id),Tosee_SMS_Core::connection(),$template,absint($subscription_id),is_wp_error($valid)?$valid->get_error_code():'',$priority));
        return $insert===1 && (!$require_pending || $status==='pending');
    }
    static function form($record,$handler){Tosee_SMS_Forms::received($record,$handler);}
    static function tick() {
        global $wpdb; $t=Tosee_SMS_Core::table('outbox');
        if (!Tosee_SMS_Core::lock('outbox-worker',180)) return false;
        try {
        $started=microtime(true);$budget=Tosee_SMS_Limits::get('queue_seconds');$php_limit=(int)ini_get('max_execution_time');if($php_limit>0)$budget=max(3,min($budget,$php_limit-5));$deadline=$started+$budget;
        // Drain ready work before generating more campaigns, so generation cannot consume
        // the entire time budget while transactional messages are already waiting.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        $ready=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE status='pending' AND due<=%d LIMIT 1",$t,time()));
        if(!$ready){if(class_exists('Tosee_SMS_Journeys'))Tosee_SMS_Journeys::tick();Tosee_SMS_Stock::tick();do_action('tosee_sms_generate');}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires<%d',Tosee_SMS_Core::table('state'),time()-3600));
        // A worker can die after the provider accepted the request. Never blindly retry.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        foreach($wpdb->get_col($wpdb->prepare("SELECT journey_id FROM %i WHERE status='sending' AND due<%d AND journey_id>0",$t,time()-300)) as $jid) Tosee_SMS_Journeys::sent($jid,false,true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        foreach($wpdb->get_col($wpdb->prepare("SELECT subscription_id FROM %i WHERE status='sending' AND due<%d AND subscription_id>0",$t,time()-300)) as $sid) Tosee_SMS_Stock::sent($sid,false,true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='uncertain', result=%s, payload='' WHERE status='sending' AND due<%d",$t,'پردازش قطع شده؛ وضعیت نامشخص، بدون تکرار خودکار.',time()-300));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status='pending' AND due<=%d ORDER BY priority,due,id LIMIT %d",$t,time(),Tosee_SMS_Limits::get('queue_batch')));
        foreach($rows as $row) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
            if((str_starts_with($row->event,'status:')||str_starts_with($row->event,'admin_status:')||in_array($row->event,['created','paid','admin_created','admin_paid'],true))&&!isset(Tosee_SMS_Core::events()[$row->event])){$wpdb->update($t,['status'=>'cancelled','payload'=>'','result'=>'رویداد سفارش از تنظیمات پیامک حذف شده است.'],['id'=>$row->id,'status'=>'pending']);continue;}
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
            if(class_exists('Tosee_SMS_Account_Experience')&&!Tosee_SMS_Account_Experience::queued_send_allowed($row)){$wpdb->update($t,['status'=>'cancelled','payload'=>'','result'=>'شرایط دریافت پیام تغییر کرده است.'],['id'=>$row->id,'status'=>'pending']);continue;}
            if($deadline-microtime(true)<3)break;
            if(in_array($row->event,['recovery','repeat','stock'],true)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
                $next=Tosee_SMS_Scheduler::next_allowed();if($next>time()){$wpdb->update($t,['due'=>$next],['id'=>$row->id,'status'=>'pending']);continue;}
            }
            if($row->subscription_id && Tosee_SMS_Stock::eligible($row->subscription_id) && !Tosee_SMS_Stock::available(wc_get_product(Tosee_SMS_Stock::row($row->subscription_id)->product_id))) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['due'=>time()+HOUR_IN_SECONDS],['id'=>$row->id,'status'=>'pending']);continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
            if (1!==$wpdb->query($wpdb->prepare("UPDATE %i SET status='sending',due=%d,last_attempt_at=%d WHERE id=%d AND status='pending'",$t,time(),time(),$row->id))) continue;
            if (($row->connection && !hash_equals($row->connection,Tosee_SMS_Core::connection())) || ($row->journey_id && !Tosee_SMS_Journeys::send_allowed($row->journey_id)) || ($row->subscription_id && !Tosee_SMS_Stock::allowed($row->subscription_id))) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['status'=>'cancelled','payload'=>'','phone'=>'','result'=>'ارسال لغو شد؛ اتصال یا شرایط پیگیری تغییر کرده است.'],['id'=>$row->id]);
                if($row->journey_id)Tosee_SMS_Journeys::cancel($row->journey_id);
                if($row->subscription_id)Tosee_SMS_Stock::cancel($row->subscription_id);
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
            if(!Tosee_SMS_Core::rate('queue-minute',max(1,Tosee_SMS_Limits::get('provider_minute')-5),60)){$wpdb->update($t,['status'=>'pending','due'=>time()+60],['id'=>$row->id]);break;}
            $payload=json_decode(Tosee_SMS_Core::unseal($row->payload),true);
            $result=is_array($payload)&&($payload['mode']??'')!=='text'&&isset($payload['template'],$payload['tokens'])?Tosee_SMS_Gateway::send($row->phone,$payload['template'],$payload['tokens'],max(3,min(15,(int)($deadline-microtime(true))))):Tosee_SMS_Core::error('payload','دادهٔ صف نامعتبر است یا به قابلیت حذف‌شده تعلق دارد.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
            if(is_wp_error($result)&&in_array($result->get_error_code(),['capacity','quota'],true)){$wpdb->update($t,['status'=>'pending','due'=>time()+($result->get_error_code()==='quota'?3600:60),'result'=>$result->get_error_message(),'error_code'=>$result->get_error_code()],['id'=>$row->id]);continue;}
            $attempts=(int)$row->attempts+1;
            // Only an explicit provider rejection documented as temporary is retryable.
            // Timeouts and malformed responses remain uncertain, never automatically resent.
            if (is_wp_error($result) && $result->get_error_code()==='provider_409' && $attempts<4) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['status'=>'pending','attempts'=>$attempts,'due'=>time()+[60,300,900][$attempts-1],'result'=>'سرویس درخواست را نپذیرفت؛ تلاش مجدد زمان‌بندی شد.','error_code'=>'provider_409','provider_status'=>409],['id'=>$row->id]);
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
            $wpdb->update($t,[
                'status'=>is_wp_error($result)?($result->get_error_code()==='uncertain'?'uncertain':'failed'):'accepted',
                'result'=>is_wp_error($result)?$result->get_error_message():'پذیرفته‌شده توسط سرویس؛ تأیید تحویل نیست.',
                'message_id'=>is_wp_error($result)?'':$result['message_id'],'payload'=>'',
                'phone'=>substr($row->phone,0,4).'***'.substr($row->phone,-4),
                'accepted_at'=>is_wp_error($result)?0:time(),'cost'=>is_wp_error($result)?null:($result['cost']??null),'parts'=>is_wp_error($result)?null:($result['parts']??null),'provider_status'=>is_wp_error($result)?(preg_match('/^provider_(\d+)$/',$result->get_error_code(),$m)?(int)$m[1]:0):200,'error_code'=>is_wp_error($result)?$result->get_error_code():'',
                'attempts'=>$attempts,'delivery'=>is_wp_error($result)?0:(int)$result['status'],
                'delivery_due'=>is_wp_error($result)?0:time()+300,
            ],['id'=>$row->id]);
            if($row->subscription_id) Tosee_SMS_Stock::sent($row->subscription_id,!is_wp_error($result),is_wp_error($result)&&$result->get_error_code()==='uncertain');
            if ($row->journey_id) Tosee_SMS_Journeys::sent($row->journey_id,!is_wp_error($result),is_wp_error($result)&&$result->get_error_code()==='uncertain');
        }
        // Keep compact deduplication receipts; purge recipient and detail after 30 days.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles atomic SMS outbox state and delivery transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET phone='',payload='',result='',message_id='',template_name='',cost=NULL,parts=NULL WHERE created_at<%s AND status NOT IN ('pending','sending')",$t,gmdate('Y-m-d H:i:s',time()-Tosee_SMS_Limits::get('log_days')*DAY_IN_SECONDS)));
        if($deadline-microtime(true)>10)Tosee_SMS_Gateway::poll_delivery();
        return true;
        } finally { Tosee_SMS_Core::unlock('outbox-worker'); }
    }
}
