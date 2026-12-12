<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Core {
    static function table($name) { global $wpdb; return $wpdb->prefix . 'tosee_sms_' . $name; }
    static function activate($network_wide=false) {
        // Setup is connection-first; the previous Easy/Professional choice is retired.
        if (!get_option('tosee_sms_db_version')) {
            add_option('tosee_sms_setup_required',1,'',false);
        }
        self::install($network_wide);
    }
    static function defaults() {
        return ['limits'=>[],'captcha'=>0,'enabled'=>0,'otp_template'=>'','voice_template'=>'','allow_signup'=>1,'force_login'=>0,'theme'=>'light','accent'=>'#c43d1b',
            'logo'=>'','image'=>'','title'=>'ورود به حساب شما','subtitle'=>'با شماره موبایل خود وارد شوید یا حساب بسازید.',
            'button'=>'دریافت کد تأیید','launcher_label'=>'ورود / عضویت','launcher_account_label'=>'حساب کاربری من',
            'launcher_bg'=>'#272426','launcher_text'=>'#FFFDFA','launcher_border'=>'#272426','launcher_hover'=>'#3D3735','launcher_hover_text'=>'#FFFDFA','launcher_radius'=>12,
            'font'=>'ToseeArad, Tahoma, sans-serif','radius'=>24,'redirect'=>'','terms_url'=>'',
            'recovery'=>['enabled'=>0,'delay'=>60,'stages'=>[],'template'=>'','map'=>['token'=>'reference','token2'=>'link','token10'=>'full_name','token20'=>'']],
            'repeat'=>['enabled'=>0,'template'=>'','map'=>['token'=>'reference','token2'=>'link','token10'=>'full_name','token20'=>''],'rules'=>[]],
            'recovery_checkout'=>1,'reminder_daily_limit'=>1,'quiet'=>['enabled'=>0,'start'=>'09:00','end'=>'21:00'],'stock'=>['enabled'=>0,'template'=>'','map'=>['token'=>'product_id','token2'=>'link','token10'=>'product_name','token20'=>'']],'industry'=>'store','daily_limit'=>300,'admin_phone'=>'','rules'=>[], 'forms'=>[],
            'fields'=>[
                'first_name'=>['label'=>'نام','mode'=>'optional','order'=>10],
                'last_name'=>['label'=>'نام خانوادگی','mode'=>'off','order'=>20],
                'email'=>['label'=>'ایمیل','mode'=>'off','order'=>30],
                'billing_state'=>['label'=>'استان','mode'=>'off','order'=>40],
                'billing_city'=>['label'=>'شهر','mode'=>'off','order'=>50],
                'terms'=>['label'=>'قوانین را می‌پذیرم','mode'=>'off','order'=>60],
            ]];
    }
    static function settings() { $s=array_replace_recursive(self::defaults(), (array)get_option('tosee_sms_settings', []));$shared=(array)get_option('tosee_sms_account',[]);if(isset($shared['accent']))$s['accent']=$shared['accent'];return $s; }
    // Old approved templates must be reviewed instead of receiving a different token silently.
    static function migrate_brand_mapping() {
        global $wpdb;
        $s=(array)get_option('tosee_sms_settings',[]); $affected=[];
        foreach ((array)($s['rules']??[]) as $event=>$rule) {
            if (!in_array('site_name',(array)($rule['map']??[]),true)) continue;
            foreach($rule['map'] as &$source) if($source==='site_name')$source=''; unset($source);
            $rule['enabled']=0; $s['rules'][$event]=$rule; $affected[]=$event;
        }
        foreach(['recovery','repeat'] as $kind) {
            if(!in_array('site_name',(array)($s[$kind]['map']??[]),true))continue;
            foreach($s[$kind]['map'] as &$source)if($source==='site_name')$source='';unset($source);
            $s[$kind]['enabled']=0; $affected[]=$kind;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
            $wpdb->update(self::table('journeys'),['status'=>'cancelled','updated_at'=>time()],['kind'=>$kind==='recovery'?'cart':'repeat','status'=>'watching']);
        }
        if(!$affected)return;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        foreach($affected as $event)$wpdb->update(self::table('outbox'),['status'=>'cancelled','result'=>'الگو نیازمند بازبینی نام ثابت فروشگاه است.'],['event'=>$event,'status'=>'pending']);
        $journeys=self::table('journeys');$outbox=self::table('outbox');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',updated_at=%d WHERE status='queued' AND outbox_id IN (SELECT id FROM %i WHERE status='cancelled')",$journeys,time(),$outbox));
        update_option('tosee_sms_settings',$s,false);
        update_option('tosee_sms_brand_review',1,false);
    }
    static function retire_removed_settings() {
        $saved=get_option('tosee_delivery_methods',[]);
        if(is_array($saved)){
            $clean=$saved;
            foreach($clean as $id=>$method){
                if(!is_array($method))continue;
                if(($method['type']??'')==='custom_shipping'){
                    unset($clean[$id]);
                    continue;
                }
                if(($method['source']??'own')==='own')unset($clean[$id]['source'],$clean[$id]['external_rate']);
            }
            if($saved!==$clean)update_option('tosee_delivery_methods',$clean,false);
        }
        $saved=get_option('tosee_sms_account',[]);
        if(!is_array($saved))return;
        $clean=$saved;
        if(is_array($clean['labels']??null))unset($clean['labels']['payment-methods']);
        foreach(['hidden','header_hidden'] as $key){
            if(is_array($clean[$key]??null)&&in_array('payment-methods',$clean[$key],true))$clean[$key]=array_values(array_diff($clean[$key],['payment-methods']));
        }
        if($saved!==$clean)update_option('tosee_sms_account',$clean,false);
    }
    static function install($network_wide=false) {
        delete_option('tosee_postal_estimate');

        if ($network_wide) wp_die('فعال‌سازی شبکه‌ای طوسی SMS در این نسخه پشتیبانی نمی‌شود.');
        delete_option('tosee_sms_experience_mode');
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        $t = self::table('state');
        dbDelta("CREATE TABLE $t (
k varchar(64) NOT NULL,
v longtext NOT NULL,
expires bigint unsigned NOT NULL,
PRIMARY KEY  (k),
KEY expires (expires)
) $c;");
        $t = self::table('phones');
        dbDelta("CREATE TABLE $t (
phone varchar(16) NOT NULL,
user_id bigint unsigned NOT NULL,
verified_at datetime NOT NULL,
PRIMARY KEY  (phone),
UNIQUE KEY user_id (user_id)
) $c;");
        $t = self::table('outbox');
        dbDelta("CREATE TABLE $t (
id bigint unsigned NOT NULL AUTO_INCREMENT,
event_key varchar(64) NOT NULL,
event varchar(120) NOT NULL,
source_id bigint unsigned NOT NULL DEFAULT 0,
phone varchar(16) NOT NULL,
payload longtext NOT NULL,
status varchar(20) NOT NULL DEFAULT 'pending',
message_id varchar(40) NOT NULL DEFAULT '',
result text NOT NULL,
template_name varchar(100) NOT NULL DEFAULT '',
accepted_at bigint unsigned NOT NULL DEFAULT 0,
last_attempt_at bigint unsigned NOT NULL DEFAULT 0,
provider_status int NOT NULL DEFAULT 0,
error_code varchar(64) NOT NULL DEFAULT '',
cost decimal(18,4) DEFAULT NULL,
parts smallint unsigned DEFAULT NULL,
subscription_id bigint unsigned NOT NULL DEFAULT 0,
priority tinyint unsigned NOT NULL DEFAULT 20,
created_at datetime NOT NULL,
due bigint unsigned NOT NULL,
attempts tinyint unsigned NOT NULL DEFAULT 0,
delivery int NOT NULL DEFAULT 0,
delivery_due bigint unsigned NOT NULL DEFAULT 0,
delivery_checks tinyint unsigned NOT NULL DEFAULT 0,
journey_id bigint unsigned NOT NULL DEFAULT 0,
connection varchar(64) NOT NULL DEFAULT '',
PRIMARY KEY  (id),
UNIQUE KEY event_key (event_key),
KEY due (status,due),
KEY dispatch (status,priority,due,id),
KEY report_date (created_at),
KEY report_event (event,created_at)
) $c;");
        $t=self::table('journeys');
        dbDelta("CREATE TABLE $t (
id bigint unsigned NOT NULL AUTO_INCREMENT,
kind varchar(16) NOT NULL,
stage tinyint unsigned NOT NULL DEFAULT 0,
anchor_at bigint unsigned NOT NULL DEFAULT 0,
link_secret longtext NULL,
owner_key varchar(64) NOT NULL,
user_id bigint unsigned NOT NULL DEFAULT 0,
phone varchar(16) NOT NULL,
snapshot longtext NOT NULL,
fingerprint varchar(64) NOT NULL,
token_hash varchar(64) DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'watching',
due bigint unsigned NOT NULL,
expires bigint unsigned NOT NULL DEFAULT 0,
origin_order bigint unsigned NOT NULL DEFAULT 0,
product_id bigint unsigned NOT NULL DEFAULT 0,
outbox_id bigint unsigned NOT NULL DEFAULT 0,
opened_at bigint unsigned NOT NULL DEFAULT 0,
restored_at bigint unsigned NOT NULL DEFAULT 0,
converted_order bigint unsigned NOT NULL DEFAULT 0,
guest tinyint unsigned NOT NULL DEFAULT 0,
session_key varchar(64) NOT NULL DEFAULT '',
created_at bigint unsigned NOT NULL,
updated_at bigint unsigned NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY owner_key (owner_key),
UNIQUE KEY token_hash (token_hash),
KEY due (status,due),
KEY phone_product (phone,product_id),
KEY activity (updated_at),
KEY expiry (expires,updated_at)
) $c;");
        $t=self::table('journey_live');
        dbDelta("CREATE TABLE $t (
session_key varchar(64) NOT NULL,
journey_id bigint unsigned NOT NULL DEFAULT 0,
stage varchar(24) NOT NULL DEFAULT 'cart',
phone varchar(16) NOT NULL DEFAULT '',
cart_value decimal(18,4) NOT NULL DEFAULT 0,
item_count smallint unsigned NOT NULL DEFAULT 0,
order_id bigint unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
started_at bigint unsigned NOT NULL,
last_activity_at bigint unsigned NOT NULL DEFAULT 0,
updated_at bigint unsigned NOT NULL,
PRIMARY KEY  (session_key),
KEY updated (updated_at),
KEY status_updated (status,updated_at)
) $c;");
        // Purge only phantom rows; retain linked journeys and order history.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE item_count=0 AND phone='' AND journey_id=0 AND order_id=0",$t));
        $t=self::table('stock');
        dbDelta("CREATE TABLE $t (
id bigint unsigned NOT NULL AUTO_INCREMENT,
owner_key varchar(64) NOT NULL,
user_id bigint unsigned NOT NULL,
product_id bigint unsigned NOT NULL,
phone varchar(16) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'waiting',
due bigint unsigned NOT NULL,
expires bigint unsigned NOT NULL,
outbox_id bigint unsigned NOT NULL DEFAULT 0,
created_at bigint unsigned NOT NULL,
updated_at bigint unsigned NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY owner_key (owner_key),
KEY due (status,due),
KEY product (product_id,status),
KEY owner_status (user_id,status),
KEY expires (status,expires)
) $c;");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET priority=80 WHERE event IN ('recovery','repeat','stock') AND priority=20",self::table('outbox')));
        self::migrate_brand_mapping();
        self::retire_removed_settings();
        $saved=(array)get_option('tosee_sms_settings',[]);unset($saved['rules']['tracking']);update_option('tosee_sms_settings',$saved,false);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',payload='',phone='',result='قابلیت رهگیری مرسوله حذف شده است.' WHERE event='tracking' AND status='pending'",self::table('outbox')));
        // Retire only queued jobs from removed 1.4 modules; preserve legacy store data.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("UPDATE %i SET status='cancelled',payload='',phone='',result='این قابلیت در نسخه ۱.۳.۲ حذف شده است.' WHERE status='pending' AND (event='review' OR event LIKE %s)",self::table('outbox'),$wpdb->esc_like('campaign:').'%'));
        Tosee_SMS_Sales::install();
        update_option('tosee_sms_db_version', TOSEE_SMS_VERSION, false);
        // On upgrade, the scheduler runs at init after WooCommerce is ready.
        // Activation can occur after init, so reconcile the schedule immediately then.
        delete_transient('tosee_sms_schedule_check');
        if (did_action('init')) {
            Tosee_SMS_Scheduler::ensure();
        }
    }
    static function digits($s) { return strtr((string)$s,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789'))); }
    static function phone($s) {
        if (!is_scalar($s)) return '';
        $s = preg_replace('/[\s\p{Z}\p{Cf}().\-]/u', '', self::digits($s));
        if (!is_string($s)) return '';
        if (preg_match('/^(?:\+98|0098|98)0?9[0-9]{9}$/D',$s)) {
            $s = preg_replace('/^(?:\+98|0098|98)/','',$s);
        }
        return preg_match('/^0?9[0-9]{9}$/D',$s) ? '0'.substr($s,-10) : '';
    }
    static function hash($s) { return hash_hmac('sha256',(string)$s,wp_salt('auth')); }
    static function get($key) {
        global $wpdb; $t=self::table('state');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $v=$wpdb->get_var($wpdb->prepare("SELECT v FROM %i WHERE k=%s AND expires>%d",$t,self::hash($key),time()));
        return $v === null ? null : json_decode($v,true);
    }
    static function put($key,$v,$ttl) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        global $wpdb; return false !== $wpdb->replace(self::table('state'),['k'=>self::hash($key),'v'=>wp_json_encode($v),'expires'=>time()+$ttl]);
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
    static function forget($key) { global $wpdb; $wpdb->delete(self::table('state'),['k'=>self::hash($key)]); }
    // Unique database insert makes lock acquisition atomic across PHP workers.
    static function lock($key,$ttl=45) {
        global $wpdb; $t=self::table('state'); $key=self::hash('lock:'.$key);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE k=%s AND expires<=%d",$t,$key,time()));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        return 1 === $wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (k,v,expires) VALUES (%s,'1',%d)",$t,$key,time()+$ttl));
    }
    static function unlock($key) { self::forget('lock:'.$key); }
    static function rate($key,$max,$window) {
        global $wpdb; $t=self::table('state'); $bucket=(int)floor(time()/$window); $k=self::hash('rate:'.$key.':'.$bucket);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        $ok=$wpdb->query($wpdb->prepare("INSERT INTO %i (k,v,expires) VALUES (%s,'1',%d) ON DUPLICATE KEY UPDATE v=CAST(v AS UNSIGNED)+1",$t,$k,($bucket+2)*$window));
        if ($ok === false) return false;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles custom table migrations, advisory operations and retention cleanup; use the database directly to preserve current state and SQL semantics.
        return (int)$wpdb->get_var($wpdb->prepare("SELECT v FROM %i WHERE k=%s",$t,$k)) <= $max;
    }
    static function error($code,$message) { return new WP_Error($code,$message); }
    static function seal($value) {
        if (!function_exists('openssl_encrypt')) return self::error('crypto','افزونه OpenSSL در PHP فعال نیست.');
        $iv=random_bytes(12); $tag='';
        $enc=openssl_encrypt($value,'aes-256-gcm',hash('sha256',wp_salt('secure_auth'),true),OPENSSL_RAW_DATA,$iv,$tag);
        return $enc===false ? self::error('crypto','ذخیره امن کلید ناموفق بود.') : base64_encode($iv.$tag.$enc);
    }
    static function unseal($value) {
        $raw=base64_decode((string)$value,true);
        if (!$raw || strlen($raw)<29 || !function_exists('openssl_decrypt')) return '';
        return openssl_decrypt(substr($raw,28),'aes-256-gcm',hash('sha256',wp_salt('secure_auth'),true),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16)) ?: '';
    }
    static function key() { return defined('TOSEE_SMS_API_KEY') ? TOSEE_SMS_API_KEY : self::unseal(get_option('tosee_sms_api_key','')); }
    static function connection(){return self::hash(self::key().(get_class(Tosee_SMS_Provider::driver())==='Tosee_SMS_Default_Provider'?'':':'.get_class(Tosee_SMS_Provider::driver())));}
    static function fields() { $f=apply_filters('tosee_sms_profile_fields',self::settings()['fields']); uasort($f,fn($a,$b)=>$a['order']<=>$b['order']); return $f; }
    static function admin_phones($raw=null) {
        $raw=$raw??self::settings()['admin_phone'];$raw=is_array($raw)?implode(',',array_filter($raw,'is_scalar')):(string)$raw;
        $phones=[];foreach(preg_split('/[,،;\r\n]+/u',$raw,-1,PREG_SPLIT_NO_EMPTY) as $part){$phone=self::phone(trim($part));if($phone)$phones[$phone]=$phone;}
        return array_slice(array_values($phones),0,10);
    }
    static function is_admin_event($event) {
        return in_array($event,['admin_created','admin_paid'],true) || str_starts_with($event,'admin_status:');
    }
    static function events($audience=null) {
        $customer=[];$admin=[];
        foreach(['processing'=>'جاری','completed'=>'تکمیل‌شده','refunded'=>'مرجوع‌شده','cancelled'=>'لغوشده'] as $status=>$label){$customer['status:'.$status]=$label;$admin['admin_status:'.$status]=$label;}
        return $audience==='customer'?$customer:($audience==='admin'?$admin:$customer+$admin);
    }
    static function order_status_label($status){return $status==='refunded'?'مرجوع‌شده':wc_get_order_status_name($status);}

    static function safe_redirect($url) {
        $fallback=function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/');
        $url=wp_validate_redirect($url,$fallback);
        return wp_parse_url($url,PHP_URL_HOST) === wp_parse_url(home_url('/'),PHP_URL_HOST) ? $url : $fallback;
    }
}
