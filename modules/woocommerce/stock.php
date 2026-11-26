<?php
defined('ABSPATH') || exit;

class Tosee_SMS_Stock {
    static function boot() {
        add_action('woocommerce_single_product_summary',[__CLASS__,'widget'],32);
        add_action('wp_ajax_tosee_sms_stock',[__CLASS__,'endpoint']);
        add_action('woocommerce_product_set_stock_status',fn($id)=>self::wake($id));
        add_action('woocommerce_variation_set_stock_status',fn($id)=>self::wake($id));
        add_action('woocommerce_update_product',fn($id)=>self::wake($id));
        add_action('woocommerce_update_product_variation',fn($id)=>self::wake($id));
        add_action('woocommerce_payment_complete',[__CLASS__,'purchased'],40);
        add_action('woocommerce_order_status_changed',function($id){$o=wc_get_order($id);if($o&&$o->is_paid())self::purchased($id);},40);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        add_action('delete_user',function($uid){global $wpdb;foreach($wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE user_id=%d',Tosee_SMS_Core::table('stock'),$uid)) as $id)self::cancel($id);$wpdb->delete(Tosee_SMS_Core::table('stock'),['user_id'=>$uid]);});
    }
    static function available($product) {return $product&&$product->is_purchasable()&&$product->is_in_stock()&&!$product->is_on_backorder(1);}
    static function widget() {
        if(empty(Tosee_SMS_Core::settings()['stock']['enabled']))return;global $product;
        if(!$product||$product->is_type(['external','grouped'])||(!$product->is_type('variable')&&self::available($product)))return;
        wp_enqueue_script('tosee-sms-stock',TOSEE_SMS_URL.'assets/stock.js',['jquery'],TOSEE_SMS_VERSION,true);
        wp_enqueue_style('tosee-sms',TOSEE_SMS_URL.'assets/frontend.css',[],TOSEE_SMS_VERSION);
        $uid=get_current_user_id();$phone=$uid?Tosee_SMS_Auth::user_phone($uid):'';$eligible=$phone&&!Tosee_SMS_Auth::privileged($uid);
        echo '<section class="ts-stock" data-ts-stock data-variable="'.($product->is_type('variable')?'1':'0').'" data-product="'.(int)$product->get_id().'" data-ajax="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce('tosee_sms_stock')).'" '.($product->is_type('variable')?'hidden':'').'><h3>موجود شد خبرم کن</h3>';
        if($eligible)echo '<p>اعلان موجودی برای شمارهٔ تأییدشدهٔ شما ثبت می‌شود؛ اعتبار درخواست '.(int)Tosee_SMS_Limits::get('stock_days').' روز است.</p><div class="ts-stock-actions"><button type="button" class="ts-launch" data-ts-stock-op="subscribe">ثبت درخواست</button><button type="button" class="ts-stock-cancel" data-ts-stock-op="cancel">لغو درخواست</button></div>';
        else {
            echo '<div data-ts-stock-auth><p>برای ثبت درخواست، شمارهٔ موبایل خود را همین‌جا تأیید کنید.</p>';
            if(!empty(Tosee_SMS_Core::settings()['enabled'])&&!Tosee_SMS_Auth::privileged($uid)){
                $id=wp_unique_id('ts-stock-login-');echo '<button type="button" class="ts-launch" data-ts-open="'.esc_attr($id).'">ورود و تأیید شماره</button><dialog class="ts-dialog" id="'.esc_attr($id).'" aria-label="تأیید شماره برای اعلان موجودی"><button type="button" class="ts-close" aria-label="بستن">×</button>';Tosee_SMS_Frontend::display_form(['stock_product'=>$product->is_type('variable')?0:$product->get_id()]);echo '</dialog>';
            }else echo '<p>اعلان موجودی به ورود پیامکی فعال و شمارهٔ تأییدشدهٔ مشتری نیاز دارد.</p>';
            echo '</div>';
        }
        echo '<p role="status" aria-live="polite" data-ts-stock-message></p></section>';
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
    static function row($id) {global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',Tosee_SMS_Core::table('stock'),$id));}
    static function endpoint() {
        nocache_headers();
        if(!check_ajax_referer('tosee_sms_stock','nonce',false))Tosee_SMS_Diagnostics::json_error(['message'=>'درخواست معتبر نیست؛ صفحه را تازه کنید.'],403);
        if(((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):''))!=='POST'||!Tosee_SMS_Journeys::valid_restore_origin((is_string($_SERVER['HTTP_ORIGIN']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])):''),(is_string($_SERVER['HTTP_SEC_FETCH_SITE']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE'])):'')))Tosee_SMS_Diagnostics::json_error(['message'=>'درخواست معتبر نیست؛ صفحه را تازه کنید.'],403);
        $uid=get_current_user_id();$phone=$uid?Tosee_SMS_Auth::user_phone($uid):'';
        if(!$phone||Tosee_SMS_Auth::privileged($uid))Tosee_SMS_Diagnostics::json_error(['message'=>'ابتدا شمارهٔ حساب خود را تأیید کنید.'],403);
        $pid=absint($_POST['product_id']??0);$op=Tosee_SMS_Auth::value('op');
        if(!in_array($op,['subscribe','cancel'],true))Tosee_SMS_Diagnostics::json_error(['message'=>'عملیات معتبر نیست.'],400);
        if(!Tosee_SMS_Core::rate('stock-user:'.$uid,Tosee_SMS_Limits::get('stock_requests'),HOUR_IN_SECONDS))Tosee_SMS_Diagnostics::json_error(['message'=>'تعداد درخواست‌ها زیاد است.'],429);
        if($op==='cancel') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
            global $wpdb;foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE user_id=%d AND product_id=%d AND status IN ('waiting','queued')",Tosee_SMS_Core::table('stock'),$uid,$pid)) as $id)self::cancel($id);
            wp_send_json_success(['message'=>'درخواست اعلان موجودی لغو شد.']);
        }
        $r=self::subscribe($uid,$pid);if(is_wp_error($r))Tosee_SMS_Diagnostics::json_error(['message'=>$r->get_error_message()],400);
        wp_send_json_success(['message'=>'درخواست ثبت شد؛ پس از موجودشدن کالا یک پیامک دریافت می‌کنید.']);
    }
    static function subscribe($uid,$pid) {
        if(empty(Tosee_SMS_Core::settings()['stock']['enabled']))return Tosee_SMS_Core::error('disabled','اعلان موجودی غیرفعال است.');
        $phone=Tosee_SMS_Auth::user_phone($uid);$p=wc_get_product($pid);
        if(!$phone||Tosee_SMS_Auth::privileged($uid)||!$p||!in_array($p->get_status(),['publish'],true)||$p->is_type(['variable','external','grouped'])||self::available($p))return Tosee_SMS_Core::error('product','محصول یا شماره برای این درخواست مناسب نیست؛ تنوع ناموجود را انتخاب کنید.');
        if(!Tosee_SMS_Core::lock('stock-register:'.$uid,15))return Tosee_SMS_Core::error('busy','چند لحظه بعد دوباره تلاش کنید.');
        try {
            global $wpdb;$t=Tosee_SMS_Core::table('stock');$key=Tosee_SMS_Core::hash('stock:'.$uid.':'.$pid);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE owner_key=%s",$t,$key));
            if($row&&in_array($row->status,['waiting','queued'],true)&&$row->expires>time()&&$row->phone===$phone)return true;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
            if($row){self::cancel($row->id);$wpdb->update($t,['owner_key'=>Tosee_SMS_Core::hash('stock-archive:'.$row->id)],['id'=>$row->id]);}
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
            if((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d AND status IN ('waiting','queued')",$t,$uid))>=Tosee_SMS_Limits::get('stock_active'))return Tosee_SMS_Core::error('limit','سقف درخواست فعال این حساب تکمیل شده است.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
            return $wpdb->insert($t,['owner_key'=>$key,'user_id'=>$uid,'product_id'=>$pid,'phone'=>$phone,'status'=>'waiting','due'=>time()+60,'expires'=>time()+Tosee_SMS_Limits::get('stock_days')*DAY_IN_SECONDS,'created_at'=>time(),'updated_at'=>time()])?true:Tosee_SMS_Core::error('storage','ثبت درخواست انجام نشد.');
        } finally {Tosee_SMS_Core::unlock('stock-register:'.$uid);}
    }
    static function wake($pid) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$wpdb->query($wpdb->prepare("UPDATE %i SET due=%d WHERE product_id=%d AND status='waiting'",Tosee_SMS_Core::table('stock'),time(),$pid));
    }
    static function cancel($id) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',updated_at=%d WHERE id=%d AND status IN ('waiting','queued')",Tosee_SMS_Core::table('stock'),time(),$id));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',payload='',result='درخواست موجودی لغو شد.' WHERE subscription_id=%d AND status='pending'",Tosee_SMS_Core::table('outbox'),$id));
    }
    static function eligible($id) {
        if(!function_exists('wc_get_product'))return false;
        $r=self::row($id);return $r&&$r->status==='queued'&&$r->expires>=time()&&!empty(Tosee_SMS_Core::settings()['stock']['enabled'])&&Tosee_SMS_Auth::user_phone($r->user_id)===$r->phone&&!Tosee_SMS_Auth::privileged($r->user_id);
    }
    static function allowed($id) { $r=self::row($id);return self::eligible($id)&&self::available(wc_get_product($r->product_id)); }
    static function sent($id,$accepted,$uncertain=false) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$wpdb->query($wpdb->prepare("UPDATE %i SET status=%s,updated_at=%d WHERE id=%d AND status='queued'",Tosee_SMS_Core::table('stock'),$accepted?'notified':($uncertain?'uncertain':'failed'),time(),$id));
    }
    static function tick() {
        if(!function_exists('wc_get_product'))return;global $wpdb;$t=Tosee_SMS_Core::table('stock');$s=Tosee_SMS_Core::settings()['stock'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='expired',updated_at=%d WHERE status='waiting' AND expires<%d",$t,time(),time()));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        if(!empty($s['enabled']))foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status='waiting' AND due<=%d ORDER BY due,id LIMIT 15",$t,time())) as $row) {
            if(!Tosee_SMS_Core::lock('stock-job:'.$row->id,30))continue;
            try {
                $row=self::row($row->id);if(!$row||$row->status!=='waiting')continue;
                if($row->expires<time()||Tosee_SMS_Auth::user_phone($row->user_id)!==$row->phone||Tosee_SMS_Auth::privileged($row->user_id)){self::cancel($row->id);continue;}
                $p=wc_get_product($row->product_id);if(!$p||$p->get_status()!=='publish'){self::cancel($row->id);continue;}
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
                if(!self::available($p)){$wpdb->update($t,['due'=>time()+HOUR_IN_SECONDS],['id'=>$row->id]);continue;}
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
                $next=Tosee_SMS_Scheduler::next_allowed();if($next>time()){$wpdb->update($t,['due'=>$next],['id'=>$row->id]);continue;}
                $data=['product_id'=>(string)$p->get_id(),'product_name'=>$p->get_name(),'link'=>get_permalink($p->get_parent_id()?:$p->get_id())];
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
                $wpdb->update($t,['status'=>'queued','updated_at'=>time()],['id'=>$row->id]);
                Tosee_SMS_Notifications::enqueue('stock:'.$row->id,'stock',$row->phone,$s['template'],Tosee_SMS_Notifications::map($s['map'],$data),0,0,0,$row->id);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
                $out=$wpdb->get_row($wpdb->prepare('SELECT id,status FROM %i WHERE event_key=%s',Tosee_SMS_Core::table('outbox'),hash('sha256','stock:'.$row->id)));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
                if(!$out||$out->status==='failed')self::sent($row->id,false);if($out)$wpdb->update($t,['outbox_id'=>$out->id],['id'=>$row->id]);
            } finally {Tosee_SMS_Core::unlock('stock-job:'.$row->id);}
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET phone='' WHERE updated_at<%d AND status NOT IN ('waiting','queued')",$t,time()-Tosee_SMS_Limits::get('log_days')*DAY_IN_SECONDS));
    }
    static function purchased($id) {
        $o=wc_get_order($id);if(!$o||!$o->is_paid())return;$phone=Tosee_SMS_Core::phone($o->get_billing_phone());if(!$phone)return;
        $owner=Tosee_SMS_Auth::owner($phone);if(!$owner||Tosee_SMS_Auth::privileged($owner))return;
        if((int)$o->get_customer_id()!==$owner){
            $journey=Tosee_SMS_Journeys::row((int)$o->get_meta('_tosee_sms_recovery_guest'));
            if(!$journey||(int)$journey->user_id!==$owner||$journey->phone!==$phone||((int)$journey->origin_order!==(int)$id&&(int)$journey->converted_order!==(int)$id))return;
        }
        global $wpdb;$ids=[];foreach($o->get_items() as $item){$ids[]=$item->get_product_id();if($item->get_variation_id())$ids[]=$item->get_variation_id();}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles stock subscriptions and queued delivery state; use the database directly to preserve current state and SQL semantics.
        foreach(array_unique($ids) as $pid)foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE phone=%s AND product_id=%d AND status IN ('waiting','queued')",Tosee_SMS_Core::table('stock'),$phone,$pid)) as $sid)self::cancel($sid);
    }
}
