<?php
defined('ABSPATH') || exit;

/** Local, opt-in store journeys. No cloud service or AI dependency. */
class Tosee_SMS_Journeys {
    static $capture=false;
    static $restoring=false;
    static function boot() {
        foreach(['woocommerce_cart_updated','woocommerce_cart_loaded_from_session','woocommerce_add_to_cart','woocommerce_cart_item_removed','woocommerce_cart_emptied'] as $hook)
            add_action($hook,function(){ if(!self::$restoring) self::$capture=true; });
        add_action('shutdown',function(){ if(self::$capture && !self::$restoring) self::capture(); },5);
        add_action('woocommerce_checkout_order_processed',function($id){self::ordered(wc_get_order($id));},10);
        add_action('woocommerce_store_api_checkout_order_processed',[__CLASS__,'ordered'],10);
        add_action('woocommerce_payment_complete',[__CLASS__,'paid'],25);
        add_action('woocommerce_order_status_changed',function($id,$from,$to){
            $o=wc_get_order($id); if($o && $o->is_paid()) self::paid($id);
            if(in_array($to,['cancelled','refunded','failed'],true)) self::cancel_origin($id);
        },25,3);
        add_action('woocommerce_order_refunded',fn($id)=>self::cancel_origin($id));
        add_action('template_redirect',[__CLASS__,'route'],1);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        add_action('delete_user',function($id){global $wpdb;$wpdb->delete(Tosee_SMS_Core::table('journeys'),['user_id'=>$id]);});
    }
    static function row($id) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',Tosee_SMS_Core::table('journeys'),$id));
    }
    static function snapshot($row) {return json_decode(Tosee_SMS_Core::unseal($row->snapshot),true) ?: [];}
    static function owner() {
        if(!function_exists('WC') || !WC()->session) return '';
        return Tosee_SMS_Core::hash('cart:'.WC()->session->get_customer_id());
    }
    static function capture() {
        if(is_admin() && !wp_doing_ajax()) return;
        if(!function_exists('WC') || !WC()->cart || !WC()->session) return;
        $s=Tosee_SMS_Core::settings()['recovery']; if(empty($s['enabled'])) return;
        $uid=get_current_user_id();
        // Never use an unverified, freely entered billing phone as an SMS destination.
        $phone=$uid?Tosee_SMS_Auth::user_phone($uid):'';
        if(!$phone || Tosee_SMS_Auth::privileged($uid)) return;
        $owner=self::owner();if(!$owner || !Tosee_SMS_Core::lock('cart-capture:'.$owner,15)) return;
        try {
            global $wpdb;$t=Tosee_SMS_Core::table('journeys');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE owner_key=%s",$t,$owner));
            $items=[];
            foreach(WC()->cart->get_cart() as $item) {
                // Arbitrary add-on metadata is not serialised into bearer links.
                if(!apply_filters('tosee_sms_recoverable_cart_item',true,$item)) continue;
                $items[]=['product_id'=>(int)$item['product_id'],'variation_id'=>(int)($item['variation_id']??0),
                    'variation'=>array_map('sanitize_text_field',(array)($item['variation']??[])),'quantity'=>(float)$item['quantity']];
            }
            if(!$items) {if($row) self::cancel($row->id);return;}
            usort($items,fn($a,$b)=>strcmp(wp_json_encode($a),wp_json_encode($b)));
            $fingerprint=hash('sha256',wp_json_encode($items));
            if($row && $row->status==='watching' && $row->expires>=time() && $row->fingerprint===$fingerprint && $row->phone===$phone) return;
            if($row&&$row->status==='watching'&&$row->token_hash){self::cancel($row->id);return;}
            // Once per cart lifecycle. Changing quantities after a reminder does not send another.
            if($row && in_array($row->status,['queued','notified','uncertain','restored','failed','ordered'],true)) return;
            $user=get_userdata($uid);
            $snapshot=Tosee_SMS_Core::seal(wp_json_encode(['items'=>$items,'name'=>($user->first_name??'')?:'مشتری']));
            if(is_wp_error($snapshot)) return;
            $due=time()+max(10,(int)$s['delay'])*60;
            $data=['kind'=>'cart','owner_key'=>$owner,'user_id'=>$uid,'phone'=>$phone,'snapshot'=>$snapshot,'fingerprint'=>$fingerprint,
                'status'=>'watching','stage'=>0,'anchor_at'=>time(),'due'=>$due,'expires'=>$due+Tosee_SMS_Limits::get('link_days')*DAY_IN_SECONDS,'updated_at'=>time()];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            if($row && $row->status==='watching') $wpdb->update($t,$data,['id'=>$row->id]);
            else {
                // Keep receipts and old bearer links separate from the next cart lifecycle.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                if($row) $wpdb->update($t,['owner_key'=>Tosee_SMS_Core::hash('archived:'.$row->id.':'.$owner)],['id'=>$row->id]);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                $data['created_at']=time();$wpdb->insert($t,$data);
            }
        } finally {Tosee_SMS_Core::unlock('cart-capture:'.$owner);}
    }
    static function cancel($id) {
        global $wpdb;$t=Tosee_SMS_Core::table('journeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',updated_at=%d WHERE id=%d AND status IN ('watching','queued','notified','uncertain','restored','ordered')",$t,time(),$id));
        $o=Tosee_SMS_Core::table('outbox');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',payload='',phone='',result=%s WHERE journey_id=%d AND status='pending'",$o,'پیگیری به دلیل تغییر شرایط لغو شد.',$id));
    }
    static function revoke_guest($id) {
        $row=self::row((int)$id);if(!$row||empty($row->guest))return false;
        global $wpdb;$now=time();self::cancel($id);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->update(Tosee_SMS_Core::table('journeys'),[
            'owner_key'=>Tosee_SMS_Core::hash('revoked-guest:'.$row->id.':'.wp_generate_uuid4()),
            'phone'=>'','snapshot'=>'','token_hash'=>null,'link_secret'=>'','status'=>'cancelled','updated_at'=>$now,
        ],['id'=>(int)$id]);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->update(Tosee_SMS_Core::table('journey_live'),[
            'journey_id'=>0,'phone'=>'','status'=>'active','updated_at'=>$now,
        ],['journey_id'=>(int)$id,'session_key'=>$row->session_key,'order_id'=>0]);
        if(function_exists('WC')&&WC()->session) {
            $marker=WC()->session->get('tosee_sms_journey');
            if(is_array($marker)&&(int)($marker['id']??0)===(int)$id)WC()->session->__unset('tosee_sms_journey');
            $grant=class_exists('Tosee_SMS_Checkout_Grant')?Tosee_SMS_Checkout_Grant::raw():null;
            if(is_array($grant)&&(int)($grant['journey_id']??0)===(int)$id)Tosee_SMS_Checkout_Grant::clear();
        }
        return true;
    }
    static function cancel_origin($id) {
        global $wpdb;$t=Tosee_SMS_Core::table('journeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE origin_order=%d AND kind='repeat'",$t,$id)) as $jid) self::cancel($jid);
    }
    static function ordered($order) {
        if(!$order || !function_exists('WC')) return;
        global $wpdb;$t=Tosee_SMS_Core::table('journeys');$phone=Tosee_SMS_Core::phone($order->get_billing_phone());
        $owner=self::owner();$uid=get_current_user_id();
        // Stop a reminder as soon as the actual checkout creates an order, even before payment.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        if($owner && $uid && $phone && Tosee_SMS_Auth::user_phone($uid)===$phone) foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE kind='cart' AND phone=%s AND owner_key=%s AND user_id=%d AND status IN ('watching','queued','notified','uncertain','restored')",$t,$phone,$owner,$uid)) as $id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            self::cancel($id);$wpdb->update($t,['status'=>'ordered','origin_order'=>$order->get_id(),'owner_key'=>Tosee_SMS_Core::hash('ordered:'.$id),'updated_at'=>time()],['id'=>$id]);
        }
        $customer_id=(int)$order->get_customer_id();
        $verified_customer=$customer_id&&!Tosee_SMS_Auth::privileged($customer_id)&&Tosee_SMS_Auth::user_phone($customer_id)===$phone;
        if(($customer_id===0||$verified_customer)&&$phone&&class_exists('Tosee_SMS_Journey_Tracker')) {
            $session_key=Tosee_SMS_Journey_Tracker::session_key();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            if($session_key)foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE kind='cart' AND guest=1 AND phone=%s AND session_key=%s AND status IN ('watching','queued','notified','uncertain','restored')",$t,$phone,$session_key)) as $id) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                self::cancel($id);$wpdb->update($t,['status'=>'ordered','origin_order'=>$order->get_id(),'updated_at'=>time()],['id'=>$id]);
            }
            // Purchases from another session make old reminders stale too,
            // without attributing those unrelated journeys to this order.
            $stale=$session_key
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                ? $wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE kind='cart' AND guest=1 AND phone=%s AND session_key<>%s AND status IN ('watching','queued','notified','uncertain','restored')",$t,$phone,$session_key))
                : $wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE kind='cart' AND guest=1 AND phone=%s AND status IN ('watching','queued','notified','uncertain','restored')",$t,$phone));
            foreach($stale as $id)self::cancel($id);
        }
        self::attribute($order);
    }
    static function attribute($order) {
        if(!function_exists('WC') || !WC()->session) return;
        $marker=WC()->session->get('tosee_sms_journey');
        if(!is_array($marker) || ($marker['until']??0)<time()) return;
        $row=self::row((int)($marker['id']??0));
        if(!$row || !in_array($row->status,['restored','ordered'],true) || !$row->token_hash || !hash_equals($row->token_hash,(string)($marker['hash']??''))) return;
        if($row->phone!==Tosee_SMS_Core::phone($order->get_billing_phone()) || $row->expires<time()) return;
        $wanted=$row->kind==='repeat'?[$row->product_id]:array_column(self::snapshot($row)['items']??[],'product_id');
        $match=false;foreach($order->get_items() as $item) if(in_array($item->get_product_id(),$wanted)) $match=true;
        if(!$match) return;
        $order->update_meta_data('_tosee_sms_journey',(int)$row->id);$order->save();
    }
    static function repeat_days($product_id,$variation_id=0) {
        $product_id=(int)$product_id;$variation_id=(int)$variation_id;
        $rules=Tosee_SMS_Core::settings()['repeat']['rules'];
        $cats=wp_get_post_terms($product_id,'product_cat',['fields'=>'ids']);if(is_wp_error($cats)) $cats=[];
        foreach($rules as $r) {
            if(empty($r['enabled'])) continue;
            $ids=array_map('absint',explode(',',(string)$r['ids']));
            $match=$r['type']==='product'?(in_array($product_id,$ids,true)||($variation_id && in_array($variation_id,$ids,true))):!!array_intersect($cats,$ids);
            if($match) return max(1,min(365,(int)$r['days']));
        }
        return 0;
    }
    static function paid($order_id) {
        $order=wc_get_order($order_id);if(!$order || !$order->is_paid()) return;
        global $wpdb;$t=Tosee_SMS_Core::table('journeys');$jid=(int)$order->get_meta('_tosee_sms_journey');
        if($jid) {
            $row=self::row($jid);
            if($row && $row->expires>=time() && $row->phone===Tosee_SMS_Core::phone($order->get_billing_phone()) && $row->restored_at>0 && !$row->converted_order)
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['status'=>'converted','converted_order'=>$order_id,'updated_at'=>time()],['id'=>$jid]);
        }
        $s=Tosee_SMS_Core::settings()['repeat'];if(empty($s['enabled'])) return;
        $uid=$order->get_customer_id();$phone=$uid?Tosee_SMS_Auth::user_phone($uid):'';
        if(!$phone || $phone!==Tosee_SMS_Core::phone($order->get_billing_phone()) || Tosee_SMS_Auth::privileged($uid)) return;
        foreach($order->get_items() as $item) {
            $pid=$item->get_product_id();$days=self::repeat_days($pid,$item->get_variation_id());if(!$days) continue;
            $owner=Tosee_SMS_Core::hash('repeat:'.$order_id.':'.$pid);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            if($wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE owner_key=%s",$t,$owner))) continue;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE phone=%s AND product_id=%d AND kind='repeat' AND origin_order<>%d AND status IN ('watching','queued','notified','uncertain','restored')",$t,$phone,$pid,$order_id)) as $old) self::cancel($old);
            $snapshot=Tosee_SMS_Core::seal(wp_json_encode(['name'=>$order->get_billing_first_name()?:'مشتری','items'=>[['product_id'=>$pid,'variation_id'=>$item->get_variation_id(),'variation'=>[],'quantity'=>1]]]));
            if(is_wp_error($snapshot)) continue;
            $paid=$order->get_date_paid();$due=($paid?$paid->getTimestamp():time())+$days*DAY_IN_SECONDS;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            $wpdb->insert($t,['kind'=>'repeat','owner_key'=>$owner,'user_id'=>$uid,'phone'=>$phone,'snapshot'=>$snapshot,'fingerprint'=>hash('sha256',$owner),
                'status'=>'watching','due'=>$due,'expires'=>$due+Tosee_SMS_Limits::get('link_days')*DAY_IN_SECONDS,'origin_order'=>$order_id,'product_id'=>$pid,'created_at'=>time(),'updated_at'=>time()]);
        }
    }
    static function send_allowed($id) {
        if(!function_exists('wc_get_order'))return false;
        $r=self::row($id);if(!$r || !in_array($r->status,['watching','queued'],true) || $r->expires<time()) return false;
        $s=Tosee_SMS_Core::settings()[$r->kind==='cart'?'recovery':'repeat'];if(empty($s['enabled'])) return false;
        if($r->kind==='cart'&&!self::stage_config($r))return false;
        if(!empty($r->guest)) {
            if($r->kind!=='cart'||!preg_match('/^09[0-9]{9}$/D',$r->phone)||!$r->session_key)return false;
        } elseif(!$r->user_id || Tosee_SMS_Auth::user_phone($r->user_id)!==$r->phone || Tosee_SMS_Auth::privileged($r->user_id)) return false;
        if($r->kind==='repeat') {
            $o=wc_get_order($r->origin_order);if(!$o || !$o->is_paid() || in_array($o->get_status(),['cancelled','refunded','failed'],true)) return false;
            $snap=self::snapshot($r);if(!self::repeat_days($r->product_id,(int)($snap['items'][0]['variation_id']??0))) return false;
            $p=wc_get_product($r->product_id);if(!$p || !$p->is_purchasable() || !$p->is_in_stock()) return false;
        }
        return true;
    }
    static function stage_config($row) {
        $s=Tosee_SMS_Core::settings()[$row->kind==='cart'?'recovery':'repeat'];
        if($row->kind!=='cart'||(int)$row->stage===0)return $s;
        $r=$s['stages'][(int)$row->stage-1]??[];return !empty($r['enabled'])?$r:null;
    }
    static function tick() {
        if(!function_exists('wc_get_order'))return;
        global $wpdb;$t=Tosee_SMS_Core::table('journeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status='watching' AND due<=%d ORDER BY due,id LIMIT 10",$t,time())) as $r) {
            if(!Tosee_SMS_Core::lock('journey:'.$r->id,30))continue;
            try {
                $r=self::row($r->id);if(!$r||$r->status!=='watching')continue;
                if(!self::send_allowed($r->id)){self::cancel($r->id);continue;}
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                if(!empty($r->guest)&&$r->session_key)$wpdb->update(Tosee_SMS_Core::table('journey_live'),['status'=>'abandoned','updated_at'=>time()],['session_key'=>$r->session_key]);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                $next=Tosee_SMS_Scheduler::next_allowed();if($next>time()){$wpdb->update($t,['due'=>$next],['id'=>$r->id]);continue;}
                $limit=max(1,min(3,(int)Tosee_SMS_Core::settings()['reminder_daily_limit']));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                if(!Tosee_SMS_Core::rate('reminder-phone:'.$r->phone.':'.wp_date('Y-m-d'),$limit,DAY_IN_SECONDS)){$wpdb->update($t,['due'=>time()+HOUR_IN_SECONDS],['id'=>$r->id]);continue;}
                $token=$r->link_secret?Tosee_SMS_Core::unseal($r->link_secret):'';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                if(!$token){$token=bin2hex(random_bytes(20));$secret=Tosee_SMS_Core::seal($token);if(is_wp_error($secret)){self::cancel($r->id);continue;}$wpdb->update($t,['token_hash'=>hash('sha256',$token),'link_secret'=>$secret],['id'=>$r->id]);}
                $url=add_query_arg('tsr',$token,home_url('/'));$s=self::stage_config($r);$snap=self::snapshot($r);
                $data=['reference'=>(string)$r->id,'link'=>$url,'full_name'=>$snap['name']??'مشتری'];
                $tokens=Tosee_SMS_Notifications::map($s['map'],$data);
                $expires=$r->token_hash?(int)$r->expires:time()+Tosee_SMS_Limits::get('link_days')*DAY_IN_SECONDS;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['expires'=>$expires,'status'=>'queued','updated_at'=>time()],['id'=>$r->id]);
                // Stage zero retains the old deduplication key during upgrades.
                $key='journey:'.$r->id.((int)$r->stage?':stage:'.$r->stage:'');
                Tosee_SMS_Notifications::enqueue($key,$r->kind==='cart'?'recovery':'repeat',$r->phone,$s['template'],$tokens,0,$r->origin_order,$r->id);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                $outbox=$wpdb->get_row($wpdb->prepare('SELECT id,status FROM %i WHERE event_key=%s',Tosee_SMS_Core::table('outbox'),hash('sha256',$key)));
                if(!$outbox||$outbox->status==='failed')self::sent($r->id,false);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
                if($outbox)$wpdb->update($t,['outbox_id'=>$outbox->id],['id'=>$r->id]);
            } finally {Tosee_SMS_Core::unlock('journey:'.$r->id);}
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET snapshot='',phone='',token_hash=NULL,link_secret='',status=CASE WHEN status IN ('watching','queued','notified','uncertain','restored','ordered') THEN 'expired' ELSE status END WHERE updated_at<%d AND (expires<%d OR status IN ('cancelled','failed','converted','expired'))",$t,time()-Tosee_SMS_Limits::get('log_days')*DAY_IN_SECONDS,time()));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE updated_at<%d AND expires<%d",$t,time()-3*Tosee_SMS_Limits::get('log_days')*DAY_IN_SECONDS,time()));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE updated_at<%d',Tosee_SMS_Core::table('journey_live'),time()-Tosee_SMS_Limits::get('log_days')*DAY_IN_SECONDS));
    }
    static function sent($id,$accepted,$uncertain=false) {
        global $wpdb;$r=self::row($id);if(!$r||$r->status!=='queued')return;
        $next=null;
        if($accepted&&$r->kind==='cart') {
            $stages=Tosee_SMS_Core::settings()['recovery']['stages'];
            for($i=(int)$r->stage;$i<2;$i++)if(!empty($stages[$i]['enabled'])){$next=$i+1;break;}
        }
        if($next!==null) {
            $anchor=(int)$r->anchor_at?: (int)$r->created_at;
            $due=max(time()+Tosee_SMS_Limits::get('stage_gap')*MINUTE_IN_SECONDS,$anchor+(int)$stages[$next-1]['delay']*60);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
            $wpdb->update(Tosee_SMS_Core::table('journeys'),['status'=>'watching','stage'=>$next,'due'=>$due,'updated_at'=>time()],['id'=>$id,'status'=>'queued']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        }else $wpdb->update(Tosee_SMS_Core::table('journeys'),['status'=>$accepted?'notified':($uncertain?'uncertain':'failed'),'updated_at'=>time()],['id'=>$id,'status'=>'queued']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        if(!empty($r->guest)&&$r->session_key){$live=Tosee_SMS_Core::table('journey_live');$wpdb->update($live,['status'=>$accepted?'reminded':($uncertain?'uncertain':'active'),'updated_at'=>time()],['session_key'=>$r->session_key]);}
    }
    static function lookup($token) {
        if(!is_string($token)||!preg_match('/^[a-f0-9]{40}$/D',$token)) return null;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        global $wpdb;return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE token_hash=%s AND expires>=%d AND status IN ('watching','queued','notified','uncertain','restored')",Tosee_SMS_Core::table('journeys'),hash('sha256',$token),time()));
    }
    static function restore($row) {
        if(!function_exists('WC')) return Tosee_SMS_Core::error('woo','فروشگاه در دسترس نیست.');
        if(!WC()->cart) wc_load_cart();
        $snap=self::snapshot($row);$added=0;self::$restoring=true;
        try {
            foreach((array)($snap['items']??[]) as $i) {
                $pid=absint($i['product_id']??0);$vid=absint($i['variation_id']??0);$product=wc_get_product($vid?:$pid);$qty=wc_stock_amount($i['quantity']??1);
                if(!$product || !$product->is_purchasable() || !$product->is_in_stock() || $qty<=0 || !$product->has_enough_stock($qty)) continue;
                $variation=(array)($i['variation']??[]);
                $key=WC()->cart->generate_cart_id($pid,$vid,$variation);$existing=WC()->cart->find_product_in_cart($key);
                if($existing) {
                    $current=wc_stock_amount(WC()->cart->get_cart_item($existing)['quantity']??0);
                    $target=max($current,$qty);
                    if($target>$current) {
                        if(!$product->has_enough_stock($target))continue;
                        WC()->cart->set_quantity($existing,$target,false);
                    }
                    $added++;continue;
                }
                try {if(WC()->cart->add_to_cart($pid,$qty,$vid,$variation)) $added++;} catch(Throwable $e) {continue;}
            }
            if(!$added) return Tosee_SMS_Core::error('unavailable','کالای قابل خریدی از این سبد باقی نمانده است.');
            WC()->cart->calculate_totals();WC()->cart->set_session();
            self::mark_restored($row);return $added;
        } finally {self::$restoring=false;self::$capture=false;}
    }
    static function mark_restored($row) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$wpdb->update(Tosee_SMS_Core::table('journeys'),['status'=>'restored','restored_at'=>time(),'updated_at'=>time()],['id'=>$row->id]);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        if(!empty($row->guest)&&!empty($row->session_key))$wpdb->update(Tosee_SMS_Core::table('journey_live'),['stage'=>'checkout','status'=>'restored','journey_id'=>(int)$row->id,'last_activity_at'=>time(),'updated_at'=>time()],['session_key'=>$row->session_key]);
        WC()->session->set('tosee_sms_journey',['id'=>(int)$row->id,'hash'=>$row->token_hash,'until'=>(int)$row->expires]);
        WC()->session->set_customer_session_cookie(true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $o=Tosee_SMS_Core::table('outbox');$wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',payload='',result='خرید از لینک بازیابی ادامه یافت؛ یادآوری متوقف شد.' WHERE journey_id=%d AND status='pending'",$o,$row->id));
        Tosee_SMS_Checkout_Grant::issue($row);
    }
    static function valid_restore_origin($origin,$fetch_site='') {
        // An opaque origin or sibling subdomain is not the storefront origin.
        if($origin==='null' || in_array($fetch_site,['same-site','cross-site'],true)) return false;
        if($origin==='') return $fetch_site==='' || $fetch_site==='same-origin' || $fetch_site==='none';
        if(!is_string($origin))return false;
        $parts=wp_parse_url($origin);
        if(!$parts || !isset($parts['scheme'],$parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !empty($parts['path']))return false;
        $normalize=static function($url) {
            $p=wp_parse_url($url);
            if(!$p || !isset($p['scheme'],$p['host']))return null;
            $scheme=strtolower($p['scheme']);if(!in_array($scheme,['http','https'],true))return null;
            $host=strtolower($p['host']);
            return [$scheme,$host,(int)($p['port']??($scheme==='https'?443:80))];
        };
        $actual=$normalize($origin);
        return $actual!==null && $actual===$normalize(home_url('/'));
    }
    static function route() {
        if(!isset($_GET['tsr']) || !is_scalar($_GET['tsr'])) return;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Use the cache interoperability constant so private order and recovery pages are not cached.
        if(!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        // no-referrer makes browsers send Origin: null for navigation POSTs.
        // same-origin keeps the token private on external navigation and preserves local POST origins.
        nocache_headers();header('Referrer-Policy: same-origin');header('X-Robots-Tag: noindex, nofollow, noarchive');
        $token=sanitize_text_field(wp_unslash($_GET['tsr']));$row=self::lookup($token);
        if(!$row) wp_die('این لینک معتبر نیست یا مهلت آن تمام شده است.','طوسی',['response'=>410]);
        if(!function_exists('WC')) wp_die('فروشگاه در دسترس نیست.','طوسی',['response'=>503]);
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles cart recovery records, expirations and atomic state transitions; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare('UPDATE %i SET opened_at=%d WHERE id=%d AND opened_at=0',Tosee_SMS_Core::table('journeys'),time(),$row->id));
        // GET only records an opening; scanners never change a cart or create attribution.
        $proof=Tosee_SMS_Core::hash('restore:'.$token.':'.gmdate('Y-m-d'));
        $error='';
        if(((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'GET'))==='POST') {
            $nonce=isset($_POST['tosee_restore_nonce'])&&is_string($_POST['tosee_restore_nonce'])?sanitize_text_field(wp_unslash($_POST['tosee_restore_nonce'])):'';
            if(!wp_verify_nonce($nonce,'tosee_restore_'.$token))wp_die('اعتبار فرم پایان یافته؛ پیوند را دوباره باز کنید.','طوسی',['response'=>403]);
            $got=isset($_POST['proof'])&&is_string($_POST['proof'])?sanitize_text_field(wp_unslash($_POST['proof'])):'';
            if(!hash_equals($proof,$got)) wp_die('تأیید درخواست معتبر نیست. صفحه را تازه کنید.','طوسی',['response'=>403]);
            $origin=(is_string($_SERVER['HTTP_ORIGIN']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])):'');
            if(!self::valid_restore_origin($origin,(is_string($_SERVER['HTTP_SEC_FETCH_SITE']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE'])):''))) wp_die('مبدأ درخواست معتبر نیست.','طوسی',['response'=>403]);
            if(!Tosee_SMS_Core::rate('restore:'.((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'')),Tosee_SMS_Limits::get('restore_ip'),HOUR_IN_SECONDS)) wp_die('تعداد درخواست‌ها بیش از حد مجاز است.','طوسی',['response'=>429]);
            if(!Tosee_SMS_Core::lock('journey:'.$row->id,30)) wp_die('چند لحظه بعد دوباره تلاش کنید.','طوسی',['response'=>409]);
            try {
                $row=self::lookup($token);if(!$row) wp_die('این پیگیری پایان یافته است.','طوسی',['response'=>410]);
                if(!WC()->cart) wc_load_cart();
                if($row->kind==='repeat') {
                    $p=wc_get_product($row->product_id);
                    if(!$p || !$p->is_purchasable()) $error='این محصول اکنون قابل خرید نیست.';
                    else {self::mark_restored($row);wp_safe_redirect(get_permalink($row->product_id));exit;}
                } else {
                    $result=self::restore($row);
                    if(is_wp_error($result)) $error=$result->get_error_message();
                    else {wc_add_notice('اقلام قابل خرید به سبد شما اضافه شدند؛ قیمت و موجودی فعلی اعمال شده است.','success');wp_safe_redirect(Tosee_SMS_Checkout_Grant::valid()?wc_get_checkout_url():wc_get_cart_url());exit;}
                }
            } finally {Tosee_SMS_Core::unlock('journey:'.$row->id);}
        }
        $logo=TOSEE_SMS_URL.'assets/tosee-logo.png';
        wp_enqueue_style('tosee-sms',TOSEE_SMS_URL.'assets/frontend.css',[],TOSEE_SMS_VERSION);
        ?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ادامه خرید | طوسی</title><?php wp_print_styles('tosee-sms'); ?></head><body class="ts-recovery-page"><main class="ts-shell"><div class="ts-card"><div class="ts-brand"><img src="<?php echo esc_url($logo); ?>" alt="طوسی"></div><h2><?php echo $row->kind==='cart'?'خریدتان را ادامه دهید':'زمان خرید دوباره رسیده؟'; ?></h2><p>قیمت و موجودی روز فروشگاه ملاک است. برای ادامه، دکمه زیر را بزنید.</p><?php if($row->kind==='cart'): ?><p>اقلام موجود در سبد فعلی شما حفظ می‌شوند. گزینه‌های سفارشی محصول ممکن است نیاز به انتخاب دوباره داشته باشند.</p><?php endif; ?><?php if($error) echo '<p role="alert">'.esc_html($error).'</p>'; ?><form method="post" action="<?php echo esc_url(add_query_arg('tsr',$token,home_url('/'))); ?>"><?php wp_nonce_field('tosee_restore_'.$token,'tosee_restore_nonce',false); ?><input type="hidden" name="proof" value="<?php echo esc_attr($proof); ?>"><button class="ts-primary" type="submit"><?php echo $row->kind==='cart'?'افزودن اقلام و مشاهده سبد':'مشاهده محصول'; ?></button></form></div></main></body></html><?php exit;
    }
}
