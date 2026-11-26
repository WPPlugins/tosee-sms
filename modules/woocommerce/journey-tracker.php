<?php
defined('ABSPATH') || exit;

/** Checkout-scoped guest activity used only for the store's enabled recovery flow. */
class Tosee_SMS_Journey_Tracker {
    private static $booted=false;
    private static $cart_changed=false;
    static function boot() {
        if(self::$booted)return;self::$booted=true;
        add_action('wp_ajax_tosee_journey_event',[__CLASS__,'event']);
        add_action('wp_ajax_nopriv_tosee_journey_event',[__CLASS__,'event']);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets']);
        // Session loading and repricing are not customer actions. Batch real mutations
        // until WooCommerce has finished calculating totals for this request.
        foreach(['woocommerce_add_to_cart','woocommerce_cart_item_removed','woocommerce_cart_item_restored'] as $hook)
            add_action($hook,[__CLASS__,'cart_changed'],30);
        add_action('woocommerce_after_cart_item_quantity_update',function($key,$quantity,$old){if($quantity!=$old)self::cart_changed();},30,3);
        add_action('woocommerce_cart_emptied',function(){self::record('cart');},30);
        add_action('shutdown',[__CLASS__,'flush_cart'],15);
        add_action('woocommerce_checkout_update_order_review',[__CLASS__,'classic_checkout'],30,1);
        add_action('woocommerce_store_api_checkout_update_customer_from_request',[__CLASS__,'blocks_checkout'],30,2);
        add_action('woocommerce_checkout_order_processed',[__CLASS__,'ordered'],40,1);
        add_action('woocommerce_store_api_checkout_order_processed',[__CLASS__,'ordered'],40,1);
        add_action('woocommerce_payment_complete',[__CLASS__,'paid'],40,1);
        add_action('wp_ajax_tosee_journey_live_feed',[__CLASS__,'feed']);
    }
    static function cart_changed() {
        if(Tosee_SMS_Journeys::$restoring||is_user_logged_in()||(is_admin()&&!wp_doing_ajax()))return;
        self::$cart_changed=true;
        if(function_exists('WC')&&WC()->cart&&WC()->cart->is_empty()){self::record('cart');return;}
        // Persist a real guest cart's identity before headers are sent.
        if(function_exists('WC')&&WC()->session&&WC()->cart&&!WC()->cart->is_empty()&&!headers_sent())WC()->session->set_customer_session_cookie(true);
    }
    static function flush_cart() {
        if(!self::$cart_changed)return;self::$cart_changed=false;
        self::record('cart');
    }
    static function assets() {
        if(!function_exists('is_checkout')||(!is_checkout()&&!(function_exists('is_cart')&&is_cart())&&!(function_exists('is_product')&&is_product())))return;
        wp_enqueue_script('tosee-sms-journey',TOSEE_SMS_URL.'assets/journey.js',[],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-sms-journey','ToseeJourney',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('tosee_journey_event'),'checkout'=>is_checkout()&&!is_order_received_page()]);
    }
    static function session_key() {
        if(!function_exists('WC')||!WC()->session)return '';
        $id=(string)WC()->session->get_customer_id();$epoch=(int)WC()->session->get('tosee_journey_epoch',0);return $id?Tosee_SMS_Core::hash('checkout-session:'.$id.':'.$epoch):'';
    }
    static function record($stage,$phone='') {
        if((is_admin()&&!wp_doing_ajax())||is_user_logged_in()||!function_exists('WC')||!WC()->session||!WC()->cart||Tosee_SMS_Journeys::$restoring)return false;
        $allowed=['product','cart','checkout','phone','payment','submit','ordered','paid'];if(!in_array($stage,$allowed,true))return;
        $key=self::session_key();if(!$key)return false;self::$cart_changed=false;
        $phone=$phone?Tosee_SMS_Core::phone($phone):'';
        if($phone&&!preg_match('/^09[0-9]{9}$/D',$phone))$phone='';
        $cart=WC()->cart;$count=0;foreach($cart->get_cart() as $item)$count+=(int)($item['quantity']??0);
        $value=(float)$cart->get_total('edit');$now=time();global $wpdb;$t=Tosee_SMS_Core::table('journey_live');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        $old=$wpdb->get_row($wpdb->prepare("SELECT started_at,order_id,status,phone,journey_id FROM %i WHERE session_key=%s",$t,$key));
        // Empty carts are never leads. Explicitly emptying a tracked cart cancels
        // pending recovery; completed orders retain their history.
        if($count<1){
            if($old&&empty($old->order_id)){
                $jid=(int)$old->journey_id;
                if($jid){
                    $journey=Tosee_SMS_Journeys::row($jid);
                    if($journey&&!$journey->origin_order&&!$journey->converted_order)Tosee_SMS_Journeys::cancel($jid);
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
                    $wpdb->query($wpdb->prepare("UPDATE %i SET item_count=0,cart_value=0,status='cleared',last_activity_at=%d,updated_at=%d WHERE journey_id=%d AND order_id=0",$t,$now,$now,$jid));
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['item_count'=>0,'cart_value'=>0,'status'=>'cleared','last_activity_at'=>$now,'updated_at'=>$now],['session_key'=>$key]);
                WC()->session->__unset('tosee_sms_journey');Tosee_SMS_Checkout_Grant::clear();
                WC()->session->set('tosee_journey_epoch',(int)WC()->session->get('tosee_journey_epoch',0)+1);
            }
            return false;
        }
        if(!headers_sent())WC()->session->set_customer_session_cookie(true);
        $restore=null;$marker=WC()->session->get('tosee_sms_journey');
        if(is_array($marker)&&($marker['until']??0)>=$now&&is_callable(['Tosee_SMS_Journeys','row'])){$candidate=Tosee_SMS_Journeys::row(absint($marker['id']??0));if($candidate&&!empty($candidate->guest)&&$candidate->status==='restored'&&$candidate->expires>=$now&&!empty($candidate->token_hash)&&hash_equals($candidate->token_hash,(string)($marker['hash']??'')))$restore=$candidate;}
        if($restore&&$stage==='phone'&&$phone&&$phone!==$restore->phone){Tosee_SMS_Journeys::revoke_guest($restore->id);$restore=null;}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        if($restore){$phone=$restore->phone;$wpdb->update($t,['stage'=>$stage,'phone'=>$phone,'cart_value'=>$value,'item_count'=>$count,'status'=>'restored','journey_id'=>(int)$restore->id,'last_activity_at'=>$now,'updated_at'=>$now],['session_key'=>$key]);}
        if($stage==='phone'&&!$phone&&$old&&!empty($old->phone)&&empty($old->order_id)){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
            $wpdb->update($t,['phone'=>'','stage'=>'checkout','last_activity_at'=>$now,'updated_at'=>$now],['session_key'=>$key]);$journeys=Tosee_SMS_Core::table('journeys');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
            foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE guest=1 AND session_key=%s AND status IN ('watching','queued','notified','uncertain','restored')",$journeys,$key)) as $jid)Tosee_SMS_Journeys::revoke_guest($jid);
            WC()->session->__unset('tosee_sms_journey');Tosee_SMS_Checkout_Grant::clear();
            WC()->session->set('tosee_journey_epoch',(int)WC()->session->get('tosee_journey_epoch',0)+1);return;
        }
        if($stage==='phone'&&$phone&&$old&&!empty($old->phone)&&$phone!==$old->phone&&empty($old->order_id)){
            $journeys=Tosee_SMS_Core::table('journeys');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
            foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE guest=1 AND session_key=%s AND status IN ('watching','queued','notified','uncertain','restored')",$journeys,$key)) as $jid)Tosee_SMS_Journeys::revoke_guest($jid);
            WC()->session->__unset('tosee_sms_journey');Tosee_SMS_Checkout_Grant::clear();$old=null;
        }
        if(!$phone&&$old)$phone=$old->phone;
        $status=$restore?'restored':($old&&$old->order_id?$old->status:'active');$journey_id=$restore?(int)$restore->id:0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("INSERT INTO %i (session_key,journey_id,stage,phone,cart_value,item_count,status,started_at,last_activity_at,updated_at) VALUES (%s,%d,%s,%s,%f,%d,%s,%d,%d,%d) ON DUPLICATE KEY UPDATE journey_id=IF(VALUES(journey_id)>0,VALUES(journey_id),journey_id),stage=IF(order_id=0,VALUES(stage),stage),phone=IF(VALUES(phone)<>'',VALUES(phone),phone),cart_value=VALUES(cart_value),item_count=VALUES(item_count),status=IF(VALUES(status)='restored','restored',status),last_activity_at=VALUES(last_activity_at),updated_at=VALUES(updated_at)",$t,$key,$journey_id,$stage,$phone,$value,$count,$status,$old?(int)$old->started_at:$now,$now,$now));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        if($restore){$wpdb->update($t,['stage'=>$stage,'phone'=>$phone,'cart_value'=>$value,'item_count'=>$count,'status'=>'restored','last_activity_at'=>$now,'updated_at'=>$now],['journey_id'=>(int)$restore->id]);}
        elseif($phone&&$count>0&&empty($old->order_id))self::capture_guest($key,$phone);
        return true;
    }
    static function capture_guest($session_key,$phone) {
        $settings=Tosee_SMS_Core::settings()['recovery'];if(empty($settings['enabled'])||!function_exists('WC')||!WC()->cart||!WC()->session)return;
        $items=[];foreach(WC()->cart->get_cart() as $item){if(!apply_filters('tosee_sms_recoverable_cart_item',true,$item))continue;$items[]=['product_id'=>(int)$item['product_id'],'variation_id'=>(int)($item['variation_id']??0),'variation'=>array_map('sanitize_text_field',(array)($item['variation']??[])),'quantity'=>(float)$item['quantity']];}
        if(!$items)return;usort($items,fn($a,$b)=>strcmp(wp_json_encode($a),wp_json_encode($b)));$fingerprint=hash('sha256',wp_json_encode($items));
        $owner=Tosee_SMS_Core::hash('guest-cart:'.$session_key);if(!$owner||!Tosee_SMS_Core::lock('guest-capture:'.$owner,10))return;
        try {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
            global $wpdb;$t=Tosee_SMS_Core::table('journeys');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE owner_key=%s",$t,$owner));
            if($row&&$row->phone!==$phone){Tosee_SMS_Journeys::revoke_guest($row->id);$row=null;}
            if($row&&in_array($row->status,['queued','notified','uncertain','restored','ordered','converted'],true))return;
            $snapshot=Tosee_SMS_Core::seal(wp_json_encode(['items'=>$items,'name'=>'کاربر']));if(is_wp_error($snapshot))return;
            $now=time();$due=$now+max(10,(int)$settings['delay'])*60;$data=['kind'=>'cart','owner_key'=>$owner,'user_id'=>0,'phone'=>$phone,'snapshot'=>$snapshot,'fingerprint'=>$fingerprint,'status'=>'watching','stage'=>0,'anchor_at'=>$now,'due'=>$due,'expires'=>$due+Tosee_SMS_Limits::get('link_days')*DAY_IN_SECONDS,'guest'=>1,'session_key'=>$session_key,'updated_at'=>$now];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
            if($row)$wpdb->update($t,$data,['id'=>$row->id]);else{$data['created_at']=$now;$wpdb->insert($t,$data);}
            $jid=$row?(int)$row->id:(int)$wpdb->insert_id;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
            $wpdb->update(Tosee_SMS_Core::table('journey_live'),['journey_id'=>$jid,'phone'=>$phone,'updated_at'=>$now],['session_key'=>$session_key]);
        } finally {Tosee_SMS_Core::unlock('guest-capture:'.$owner);}
    }
    static function classic_checkout($post_data) {
        parse_str((string)$post_data,$data);$phone=sanitize_text_field($data['billing_phone']??'');self::record($phone?'phone':'checkout',$phone);
    }
    static function blocks_checkout($customer,$request) {
        if(is_object($customer)&&method_exists($customer,'get_billing_phone'))self::record('phone',$customer->get_billing_phone());else self::record('checkout');
    }
    static function event() {
        $origin=is_string($_SERVER['HTTP_ORIGIN']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])):'';
        $fetch_site=is_string($_SERVER['HTTP_SEC_FETCH_SITE']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE'])):'';
        if(((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):''))!=='POST'||$origin===''||$origin==='null'||!self::same_origin($origin)||($fetch_site!==''&&$fetch_site!=='same-origin'))Tosee_SMS_Diagnostics::json_error(['message'=>'مبدأ درخواست معتبر نیست.'],403);
        check_ajax_referer('tosee_journey_event','nonce');
        if(function_exists('WC')&&function_exists('wc_load_cart')&&(!WC()->session||!WC()->cart))wc_load_cart();
        if(!function_exists('WC')||!WC()->session||!WC()->cart)Tosee_SMS_Diagnostics::json_error(['message'=>'session'],400);
        $key=self::session_key();$remote=(string)((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):''));
        if(!$key||!Tosee_SMS_Core::rate('journey-event:'.$key,40,MINUTE_IN_SECONDS)||($remote&&!Tosee_SMS_Core::rate('journey-event-ip:'.Tosee_SMS_Core::hash($remote),240,MINUTE_IN_SECONDS)))Tosee_SMS_Diagnostics::json_error(['message'=>'rate'],429);
        $stage=isset($_POST['stage'])&&is_scalar($_POST['stage'])?sanitize_key(wp_unslash($_POST['stage'])):'checkout';$phone=isset($_POST['phone'])&&is_scalar($_POST['phone'])?sanitize_text_field(wp_unslash($_POST['phone'])):'';
        if(!in_array($stage,['product','cart','checkout','phone','payment','submit'],true))Tosee_SMS_Diagnostics::json_error(['message'=>'event'],400);
        wp_send_json_success(['tracked'=>(bool)self::record($stage,$phone)]);
    }
    private static function same_origin($origin) {
        $incoming=wp_parse_url($origin);
        if(!$incoming||!isset($incoming['scheme'],$incoming['host'])||isset($incoming['user'])||isset($incoming['pass'])||isset($incoming['path'])||isset($incoming['query'])||isset($incoming['fragment']))return false;
        $normalize=static function($url) {
            $parts=wp_parse_url($url);
            if(!$parts||!isset($parts['scheme'],$parts['host']))return null;
            $scheme=strtolower($parts['scheme']);
            if(!in_array($scheme,['http','https'],true))return null;
            return [$scheme,strtolower(rtrim($parts['host'],'.')),(int)($parts['port']??($scheme==='https'?443:80))];
        };
        $actual=$normalize($origin);
        return $actual!==null&&($actual===$normalize(home_url('/'))||$actual===$normalize(site_url('/')));
    }
    static function ordered($order_id) {
        $order=is_object($order_id)?$order_id:wc_get_order($order_id);if(!$order)return;
        $key=self::session_key();if(!$key)return;global $wpdb;$live=Tosee_SMS_Core::table('journey_live');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE session_key=%s",$live,$key));if(!$row)return;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        $jid=(int)$row->journey_id;if($jid){$journey=Tosee_SMS_Journeys::row($jid);if($journey&&$journey->guest&&$journey->phone===Tosee_SMS_Core::phone($order->get_billing_phone())){$order->update_meta_data('_tosee_sms_journey',$jid);$order->save();Tosee_SMS_Journeys::cancel($jid);$wpdb->update(Tosee_SMS_Core::table('journeys'),['status'=>'ordered','origin_order'=>$order->get_id(),'updated_at'=>time()],['id'=>$jid]);$wpdb->update($live,['stage'=>'ordered','status'=>'ordered','order_id'=>$order->get_id(),'last_activity_at'=>time(),'updated_at'=>time()],['journey_id'=>$jid]);}}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        $wpdb->update($live,['stage'=>'ordered','status'=>'ordered','order_id'=>$order->get_id(),'last_activity_at'=>time(),'updated_at'=>time()],['session_key'=>$key]);
        WC()->session->set('tosee_journey_epoch',(int)WC()->session->get('tosee_journey_epoch',0)+1);
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
    static function paid($order_id) {global $wpdb;$wpdb->update(Tosee_SMS_Core::table('journey_live'),['stage'=>'paid','status'=>'paid','updated_at'=>time()],['order_id'=>(int)$order_id]);}
    static function feed() {
        if(!current_user_can('manage_woocommerce')&&!current_user_can('manage_options'))Tosee_SMS_Diagnostics::json_error([],403);check_ajax_referer('tosee_journey_feed','nonce');
        wp_send_json_success(['html'=>self::feed_html()]);
    }
    static function activity_status($row,$now=null) {
        $now=$now??time();
        $labels=['abandoned'=>'سبد رهاشده','reminded'=>'پیام یادآوری ثبت شد','uncertain'=>'ارسال نیازمند بررسی','restored'=>'بازگشته از پیامک','ordered'=>'سفارش ثبت شد','paid'=>'پرداخت شد'];
        if(isset($labels[$row->status]))return $labels[$row->status];
        $last=(int)($row->last_activity_at??0);
        if(!$last)return 'فعالیت تازه‌ای ثبت نشده';
        $age=max(0,$now-$last);
        if($age<=120)return 'فعالیت در ۲ دقیقهٔ اخیر';
        $delay=max(10,(int)Tosee_SMS_Core::settings()['recovery']['delay'])*MINUTE_IN_SECONDS;
        if($age>=$delay)return empty($row->phone)?'رهاشده؛ بدون شماره':'بدون فعالیت؛ موعد پیگیری';
        return 'بدون فعالیت اخیر';
    }
    static function feed_html() {
        global $wpdb;$t=Tosee_SMS_Core::table('journey_live');$now=time();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the live purchase journey table and session state; use the database directly to preserve current state and SQL semantics.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE updated_at>=%d AND (item_count>0 OR order_id>0) AND status<>'cleared' ORDER BY updated_at DESC LIMIT 25",$t,$now-DAY_IN_SECONDS));
        if(!$rows)return '<div class="tosee-live-empty">هنوز سبد خریدی در ۲۴ ساعت اخیر ثبت نشده است. پس از افزودن کالا، مسیر خرید مهمان اینجا نمایش داده می‌شود.</div>';
        $stages=['product'=>'دیدن محصول','cart'=>'سبد خرید','checkout'=>'شروع پرداخت','phone'=>'شماره وارد شد','payment'=>'انتخاب درگاه','submit'=>'تلاش برای ثبت سفارش','ordered'=>'سفارش ثبت شد','paid'=>'پرداخت شد'];
        $html='<div class="tosee-live-scroll"><table class="widefat striped"><thead><tr><th>آخرین مرحله</th><th>شمارهٔ پیگیری</th><th>سبد خرید</th><th>وضعیت</th><th>آخرین فعالیت مشتری</th></tr></thead><tbody>';
        foreach($rows as $r){
            $phone=$r->phone?'<a dir="ltr" href="tel:'.esc_attr($r->phone).'">'.esc_html($r->phone).'</a>':'<span class="ta-muted">هنوز وارد نشده</span>';
            $last=(int)$r->last_activity_at;
            $activity=$last?($now-$last<60?'کمتر از یک دقیقه پیش':human_time_diff($last,$now).' پیش'):'نامشخص (ثبت قدیمی)';
            $money=function_exists('wc_price')?wp_kses_post(wc_price((float)$r->cart_value)):esc_html(number_format_i18n((float)$r->cart_value,0));
            $html.='<tr><td>'.esc_html($stages[$r->stage]??$r->stage).'</td><td>'.$phone.'</td><td>'.$money.' <span class="ta-muted">· '.esc_html(number_format_i18n((int)$r->item_count)).' قلم</span></td><td>'.esc_html(self::activity_status($r,$now)).'</td><td>'.esc_html($activity).'</td></tr>';
        }
        return $html.'</tbody></table></div>';
    }
    static function admin_panel() {
        $nonce=wp_create_nonce('tosee_journey_feed');$ajax=admin_url('admin-ajax.php');
        echo '<div class="ta-card" id="tosee-live-journeys" data-url="'.esc_url($ajax).'" data-nonce="'.esc_attr($nonce).'" role="region" aria-label="رادار مسیر خرید"><h3>رادار مسیر خرید</h3><p class="ta-muted">۲۵ سبد اخیر مهمان‌ها در ۲۴ ساعت گذشته. سبد خالی نمایش داده نمی‌شود. فعالیت اخیر یعنی رویدادی در ۲ دقیقهٔ گذشته؛ حضور آنلاین قطعی نیست. پیگیری پیامکی فقط با شمارهٔ واردشده در پرداخت ممکن است.</p><p class="ta-muted tosee-live-sync" role="status">به‌روزرسانی خودکار هر ۸ ثانیه</p><div class="tosee-live-feed" data-loaded="'.(Tosee_SMS_Admin_Loading::direct()?'1':'0').'" data-fallback="'.esc_url(Tosee_SMS_Admin_Loading::fallback_url()).'" aria-busy="'.(Tosee_SMS_Admin_Loading::direct()?'false':'true').'">';
        if(Tosee_SMS_Admin_Loading::direct())echo wp_kses_post(self::feed_html());else{Tosee_SMS_Admin_Loading::skeleton('table','مسیر خرید');Tosee_SMS_Admin_Loading::noscript();}
        echo '</div></div>';
        wp_enqueue_script('tosee-sms-journey-admin',TOSEE_SMS_URL.'assets/journey-admin.js',[],TOSEE_SMS_VERSION,true);
    }
}
