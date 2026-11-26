<?php
defined('ABSPATH') || exit;

/** A WC-session-scoped checkout capability, never a WordPress account session. */
class Tosee_SMS_Checkout_Grant {
    private static $reserved=0;
    static function boot() {
        add_filter('woocommerce_checkout_registration_required',fn($v)=>self::valid()?false:$v,100);
        add_filter('woocommerce_checkout_registration_enabled',fn($v)=>self::valid()?false:$v,100);
        add_filter('option_woocommerce_enable_guest_checkout',fn($v)=>self::valid()?'yes':$v);
        add_filter('woocommerce_checkout_posted_data',function($data){if(self::valid())$data['createaccount']=0;return $data;},100);
        add_filter('woocommerce_checkout_customer_id',fn($id)=>self::valid()?0:$id,100);
        add_filter('woocommerce_checkout_get_value',function($value,$key){$g=self::valid();if($g&&$key==='billing_phone')return $g['phone'];if($g&&$key==='billing_first_name'&&!$value&&!empty($g['name'])&&$g['name']!=='کاربر')return $g['name'];return $value;},10,2);
        add_filter('woocommerce_checkout_fields',function($fields){if(self::valid()&&isset($fields['billing']['billing_phone']))$fields['billing']['billing_phone']['custom_attributes']['readonly']='readonly';return $fields;});
        add_action('woocommerce_after_checkout_validation',function($data,$errors){
            $g=self::valid();if($g&&Tosee_SMS_Core::phone($data['billing_phone']??'')!==$g['phone'])$errors->add('tosee_recovery_phone','شمارهٔ این خرید باید همان شمارهٔ دریافت‌کنندهٔ لینک باشد؛ برای تغییر شماره وارد حساب شوید.');
        },5,2);
        add_action('woocommerce_checkout_create_order',function($order){self::bind($order);},90);
        add_action('woocommerce_store_api_checkout_update_order_from_request',function($order,$request){
            if($request->get_method()!=='POST')return;
            $g=self::valid();if(!$g)return;
            $phone=Tosee_SMS_Core::phone($order->get_billing_phone());
            if($phone!==$g['phone'])throw new Automattic\WooCommerce\StoreApi\Exceptions\RouteException('tosee_recovery_phone','شمارهٔ پرداخت باید همان شمارهٔ دریافت‌کنندهٔ لینک باشد.',403);
            self::bind($order);
        },0,2);
        // Consume before the journey's order hooks change restored -> ordered.
        add_action('woocommerce_checkout_order_processed',function($id){self::consume(wc_get_order($id));},5);
        add_action('woocommerce_store_api_checkout_order_processed',[__CLASS__,'consume'],5);
        add_action('shutdown',[__CLASS__,'release'],100);
        add_action('woocommerce_payment_complete',function($id){$p=self::payment();if($p&&$p['order_id']===$id)WC()->session->__unset('tosee_sms_recovery_payment');},50);
        add_action('woocommerce_payment_complete',[__CLASS__,'attach_paid_order'],45);
        add_action('woocommerce_order_status_changed',function($id){$o=wc_get_order($id);if($o&&$o->is_paid())self::attach_paid_order($id);},45,1);
        // Invalidate on explicit cart mutations, never during lazy session loading/repricing.
        foreach(['woocommerce_add_to_cart','woocommerce_cart_item_removed','woocommerce_cart_item_restored','woocommerce_after_cart_item_quantity_update','woocommerce_cart_emptied'] as $hook)add_action($hook,function(){if(!Tosee_SMS_Journeys::$restoring&&self::raw())self::clear();},99);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Use the cache interoperability constant so private order and recovery pages are not cached.
        add_action('template_redirect',function(){if(self::raw()){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}},0);
        add_filter('option_woocommerce_enable_checkout_login_reminder',fn($v)=>self::valid()||Tosee_SMS_Frontend::must_login()?'no':$v);
        add_filter('woocommerce_checkout_fields',function($fields){if(isset($fields['billing']['billing_email']['label'])&&empty($fields['billing']['billing_email']['required']))$fields['billing']['billing_email']['label']=trim(preg_replace('/\s*\((?:اختیاری|optional)\)/u','',$fields['billing']['billing_email']['label']));return $fields;},999);
        add_action('woocommerce_before_checkout_form',function(){if(self::valid()||Tosee_SMS_Frontend::must_login())remove_action('woocommerce_before_checkout_form','woocommerce_checkout_login_form',10);},1);
    }
    static function fingerprint() {
        if(!function_exists('WC')||!WC()->cart)return '';
        $items=[];foreach(WC()->cart->get_cart() as $i){$v=(array)($i['variation']??[]);ksort($v);$items[]=[(int)$i['product_id'],(int)($i['variation_id']??0),$v,(float)$i['quantity']];}
        usort($items,fn($a,$b)=>strcmp(wp_json_encode($a),wp_json_encode($b)));return hash('sha256',wp_json_encode($items));
    }
    static function raw() {return function_exists('WC')&&WC()->session?WC()->session->get('tosee_sms_recovery_checkout'):null;}
    static function clear() {if(function_exists('WC')&&WC()->session)WC()->session->__unset('tosee_sms_recovery_checkout');}
    static function issue($row) {
        if(is_user_logged_in()||empty(Tosee_SMS_Core::settings()['recovery_checkout'])||$row->kind!=='cart')return;
        if(!Tosee_SMS_Core::phone($row->phone))return;
        if(empty($row->guest)&&(!$row->user_id||Tosee_SMS_Auth::user_phone($row->user_id)!==$row->phone||Tosee_SMS_Auth::privileged($row->user_id)))return;
        $hash=self::fingerprint();if(!$hash)return;
        $target=0;
        if(!empty($row->guest)) {
            $candidate=Tosee_SMS_Auth::owner($row->phone);
            if($candidate && !Tosee_SMS_Auth::privileged($candidate) && Tosee_SMS_Auth::user_phone($candidate)===$row->phone)$target=(int)$candidate;
        }
        WC()->session->set('tosee_sms_recovery_checkout',['journey_id'=>(int)$row->id,'token_hash'=>$row->token_hash,'target_user_id'=>$target,'until'=>min((int)$row->expires,time()+Tosee_SMS_Limits::get('checkout_minutes')*60),'cart'=>$hash,'session'=>Tosee_SMS_Core::hash((string)WC()->session->get_customer_id())]);
        WC()->session->set_customer_session_cookie(true);WC()->session->save_data();
    }
    static function valid() {
        if(is_user_logged_in()||empty(Tosee_SMS_Core::settings()['recovery_checkout']))return null;
        $g=self::raw();if(!is_array($g)||($g['until']??0)<time()||!isset($g['cart'],$g['session'],$g['token_hash']))return null;
        if(!function_exists('WC')||!WC()->session||!WC()->cart)return null;
        if(!hash_equals($g['session'],Tosee_SMS_Core::hash((string)WC()->session->get_customer_id()))||!hash_equals($g['cart'],self::fingerprint()))return null;
        $r=Tosee_SMS_Journeys::row(absint($g['journey_id']??0));
        if(!$r||$r->kind!=='cart'||$r->status!=='restored'||$r->expires<time()||!$r->token_hash||!hash_equals($r->token_hash,$g['token_hash'])||$r->origin_order||$r->converted_order)return null;
        if(empty($r->guest)&&(Tosee_SMS_Auth::privileged($r->user_id)||!$r->user_id||Tosee_SMS_Auth::user_phone($r->user_id)!==$r->phone))return null;
        return $g+['phone'=>$r->phone,'name'=>Tosee_SMS_Journeys::snapshot($r)['name']??'','target_user_id'=>absint($g['target_user_id']??0)];
    }
    static function bind($order) {
        $g=self::valid();if(!$g)return;
        $jid=(int)$g['journey_id'];
        if(self::$reserved!==$jid){
            if(!Tosee_SMS_Core::lock('journey:'.$jid,180))throw new Exception('این لینک در حال پردازش یک سفارش است؛ چند لحظه بعد دوباره تلاش کنید.');
            self::$reserved=$jid;
            if(!self::valid()){self::release();throw new Exception('مجوز این پرداخت پایان یافته است؛ لینک را دوباره بررسی کنید.');}
        }
        if(Tosee_SMS_Core::phone($order->get_billing_phone())!==$g['phone'])throw new Exception('شمارهٔ این خرید با شمارهٔ لینک بازیابی یکسان نیست.');
        // No customer id, profile data, credentials or saved-address access is inherited.
        $order->set_customer_id(0);$order->update_meta_data('_tosee_sms_recovery_guest',(int)$g['journey_id']);$order->update_meta_data('_tosee_sms_journey',(int)$g['journey_id']);
        $order->delete_meta_data('_tosee_sms_recovery_target_user');
        if(!empty($g['target_user_id']))$order->update_meta_data('_tosee_sms_recovery_target_user',(int)$g['target_user_id']);
    }
    static function consume($order) {
        if(!$order)return;$g=self::valid();$jid=(int)$order->get_meta('_tosee_sms_recovery_guest');if(!$g||!$jid||$jid!==(int)$g['journey_id'])return;
        global $wpdb;$row=Tosee_SMS_Journeys::row($jid);if(!$row||$order->get_customer_id()||Tosee_SMS_Core::phone($order->get_billing_phone())!==$row->phone)return;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles single-use checkout grants and recovery state; use the database directly to preserve current state and SQL semantics.
        $changed=$wpdb->query($wpdb->prepare("UPDATE %i SET status='ordered',origin_order=%d,updated_at=%d WHERE id=%d AND status='restored' AND origin_order=0",Tosee_SMS_Core::table('journeys'),$order->get_id(),time(),$jid));
        if($changed!==1){self::clear();self::release();throw new Exception('این لینک قبلاً برای یک سفارش استفاده شده است.');}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles single-use checkout grants and recovery state; use the database directly to preserve current state and SQL semantics.
        $wpdb->update(Tosee_SMS_Core::table('journey_live'),['stage'=>'ordered','status'=>'ordered','order_id'=>$order->get_id(),'updated_at'=>time()],['journey_id'=>$jid]);
        WC()->session->set('tosee_sms_recovery_payment',['order_id'=>(int)$order->get_id(),'until'=>$g['until'],'proof'=>Tosee_SMS_Core::hash('pay:'.$order->get_id().':'.WC()->session->get_customer_id().':'.$row->token_hash)]);
        self::clear();self::release();
    }
    static function release(){if(self::$reserved){Tosee_SMS_Core::unlock('journey:'.self::$reserved);self::$reserved=0;}}
    static function payment() {return function_exists('WC')&&WC()->session?WC()->session->get('tosee_sms_recovery_payment'):null;}
    static function attach_paid_order($order_id) {
        $order=wc_get_order($order_id);if(!$order||!$order->is_paid()||$order->get_customer_id()||$order->get_meta('_tosee_sms_recovery_linked'))return;
        $jid=absint($order->get_meta('_tosee_sms_recovery_guest'));$uid=absint($order->get_meta('_tosee_sms_recovery_target_user'));
        if(!$jid||!$uid||Tosee_SMS_Auth::privileged($uid)||Tosee_SMS_Auth::user_phone($uid)!==Tosee_SMS_Core::phone($order->get_billing_phone())||Tosee_SMS_Auth::owner(Tosee_SMS_Core::phone($order->get_billing_phone()))!==$uid)return;
        $row=Tosee_SMS_Journeys::row($jid);
        if(!$row||empty($row->guest)||(int)$row->origin_order!==(int)$order_id||$row->phone!==Tosee_SMS_Core::phone($order->get_billing_phone())||!in_array($row->status,['ordered','converted'],true))return;
        $order->set_customer_id($uid);$order->update_meta_data('_tosee_sms_recovery_linked',1);$order->delete_meta_data('_tosee_sms_recovery_target_user');$order->save();
    }
    static function payment_allowed($order=null) {
        if(is_user_logged_in()||empty(Tosee_SMS_Core::settings()['recovery_checkout']))return false;
        $p=self::payment();if(!is_array($p)||($p['until']??0)<time())return false;
        $id=$order?(int)$order->get_id():absint(get_query_var('order-pay'));if(!$id||$id!==($p['order_id']??0))return false;
        $order=$order?:wc_get_order($id);if(!$order||$order->get_customer_id()||!$order->needs_payment())return false;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The native order-payment URL is authorized by its order key.
        $key=isset($_GET['key'])&&is_scalar($_GET['key'])?sanitize_text_field(wp_unslash((string)$_GET['key'])):'';
        if(!$key||!hash_equals($order->get_order_key(),$key))return false;
        $row=Tosee_SMS_Journeys::row((int)$order->get_meta('_tosee_sms_recovery_guest'));
        return $row&&$row->status==='ordered'&&(int)$row->origin_order===$id&&$row->expires>=time()&&$row->phone===Tosee_SMS_Core::phone($order->get_billing_phone())&&hash_equals((string)($p['proof']??''),Tosee_SMS_Core::hash('pay:'.$id.':'.WC()->session->get_customer_id().':'.$row->token_hash));
    }
}
