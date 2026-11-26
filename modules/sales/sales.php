<?php
defined('ABSPATH') || exit;
/** Local sales workspace; never sends a follow-up message by itself. */
class Tosee_SMS_Sales {
    const COOKIE='tosee_funnel';
    static function defaults() { return ['analytics'=>0,'leads'=>0,'retention'=>90,'overdue_hours'=>48,'shipping_checked'=>0,'policies_checked'=>0,'forms'=>[]]; }
    static function settings() {return array_replace(self::defaults(),(array)get_option('tosee_sms_sales',[]));}
    static function install() {
        global $wpdb; $c=$wpdb->get_charset_collate(); $t=Tosee_SMS_Core::table('leads');
        dbDelta("CREATE TABLE $t (
id bigint unsigned NOT NULL AUTO_INCREMENT,
submission_key varchar(64) NOT NULL,
user_id bigint unsigned NOT NULL DEFAULT 0,
name varchar(160) NOT NULL DEFAULT '',
phone varchar(16) NOT NULL DEFAULT '',
form_name varchar(100) NOT NULL,
source_path varchar(255) NOT NULL DEFAULT '',
status varchar(16) NOT NULL DEFAULT 'new',
next_at bigint unsigned NOT NULL DEFAULT 0,
note text NOT NULL,
created_at bigint unsigned NOT NULL,
updated_at bigint unsigned NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY submission_key (submission_key),
KEY tasks (status,next_at),
KEY created (created_at),
KEY owner (user_id)
) $c;");
        $t=Tosee_SMS_Core::table('funnel');
        dbDelta("CREATE TABLE $t (
session_key varchar(64) NOT NULL,
started_at bigint unsigned NOT NULL,
viewed tinyint unsigned NOT NULL DEFAULT 0,
added tinyint unsigned NOT NULL DEFAULT 0,
checkout tinyint unsigned NOT NULL DEFAULT 0,
paid tinyint unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (session_key),
KEY started (started_at)
) $c;");
        if(!get_option('tosee_sms_sales_since'))update_option('tosee_sms_sales_since',time(),false);
    }
    static function boot() {
        add_action('elementor_pro/forms/new_record',[__CLASS__,'capture'],15,2);
        add_action('wp_ajax_tosee_sales_event',[__CLASS__,'event']);
        add_action('wp_ajax_nopriv_tosee_sales_event',[__CLASS__,'event']);
        add_action('wp_ajax_tosee_sales_nonce',[__CLASS__,'nonce']);
        add_action('wp_ajax_nopriv_tosee_sales_nonce',[__CLASS__,'nonce']);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets']);
        add_action('woocommerce_add_to_cart',function(){self::mark('added');});
        add_action('woocommerce_checkout_create_order',function($o){self::attach($o);},30);
        add_action('woocommerce_store_api_checkout_order_processed',function($o){self::attach($o);$o->save();},30);
        add_action('woocommerce_payment_complete',[__CLASS__,'paid'],30);
        add_action('woocommerce_order_status_changed',function($id){self::paid($id);},30);
        add_action('tosee_sms_tick',[__CLASS__,'cleanup'],90);
    }
    static function clean($raw) {
        $raw=is_array($raw)?$raw:[];$s=self::defaults();
        foreach(['analytics','leads','shipping_checked','policies_checked'] as $k)$s[$k]=is_scalar($raw[$k]??null)&&!empty($raw[$k])?1:0;
        $retention=is_scalar($raw['retention']??null)?absint($raw['retention']):90;
        $s['retention']=in_array($retention,[30,90,180],true)?$retention:90;
        $s['overdue_hours']=max(1,min(720,is_scalar($raw['overdue_hours']??null)?absint($raw['overdue_hours']):48));
        foreach(array_slice(is_array($raw['forms']??null)?$raw['forms']:[],0,5) as $row){
            if(!is_array($row))continue;
            $name=mb_substr(sanitize_text_field(is_string($row['name']??null)?$row['name']:''),0,100);
            if($name==='')continue;
            $form=['name'=>$name];
            foreach(['phone','name_field'] as $key){
                $value=is_string($row[$key]??null)?$row[$key]:'';
                $form[$key]=preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$value)?$value:'';
            }
            if($form['phone']!=='')$s['forms'][]=$form;
        }
        return $s;
    }
    static function capture($record,$handler=null) {
        $s=self::settings();if(!$s['leads'])return;
        $form=(string)$record->get_form_settings('form_name');$rule=null;foreach($s['forms'] as $r)if($r['name']===$form){$rule=$r;break;}if(!$rule)return;
        $data=[];foreach((array)$record->get('fields') as $key=>$field)if(is_scalar($field['value']??null))$data[(string)$key]=sanitize_text_field((string)$field['value']);
        $phone=Tosee_SMS_Core::phone($data[$rule['phone']]??'');if(!$phone)return;
        $name=mb_substr($data[$rule['name_field']]??'',0,160);
        $meta=(array)$record->get('meta');$url=$meta['page_url']['value']??'';
        if(!is_string($url)||!$url)$url=wp_get_referer()?:home_url('/');
        $path=wp_parse_url($url,PHP_URL_HOST)===wp_parse_url(home_url(),PHP_URL_HOST)?(wp_parse_url($url,PHP_URL_PATH)?:'/'):'/';
        $key=Tosee_SMS_Core::hash($form.'|'.$phone.'|'.wp_json_encode($data));
        if(!Tosee_SMS_Core::lock('sales-lead:'.$key,60))return;
        // Random row identity permits a later, intentionally repeated request.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$wpdb->insert(Tosee_SMS_Core::table('leads'),['submission_key'=>Tosee_SMS_Core::hash(wp_generate_uuid4()),'user_id'=>get_current_user_id(),'name'=>$name,'phone'=>$phone,'form_name'=>$form,'source_path'=>mb_substr(sanitize_text_field($path),0,255),'status'=>'new','next_at'=>0,'note'=>'','created_at'=>time(),'updated_at'=>time()]);
    }
    static function update_lead($id,$raw) {
        if(!current_user_can('manage_options'))return false;
        global $wpdb;$t=Tosee_SMS_Core::table('leads');
        if(!in_array($raw['status']??'',array_keys(self::statuses()),true))return false;
        $next=Tosee_SMS_Calendar::posted_iso($raw,'next_at',true);if($next===false)return false;$at=0;
        if($next!==''){$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$next,wp_timezone());if(!$d||$d->format('Y-m-d\TH:i')!==$next)return false;$at=$d->getTimestamp();}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        return false!==$wpdb->update($t,['status'=>$raw['status'],'next_at'=>$at,'note'=>mb_substr(sanitize_textarea_field($raw['note']??''),0,2000),'updated_at'=>time()],['id'=>absint($id)]);
    }
    static function statuses(){return ['new'=>'جدید','progress'=>'در حال پیگیری','done'=>'انجام‌شده','lost'=>'از دست رفته'];}
    static function save_lead() {
        if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.');check_admin_referer('tosee_sms_admin');$raw=wp_unslash($_POST);$id=absint($raw['lead_id']??0);global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        if(!empty($raw['delete'])){$wpdb->delete(Tosee_SMS_Core::table('leads'),['id'=>$id]);Tosee_SMS_Admin::back('درخواست و اطلاعات تماس آن حذف شد.');}
        Tosee_SMS_Admin::back(self::update_lead($id,$raw)?'پیگیری ذخیره شد.':'وضعیت یا زمان پیگیری معتبر نیست؛ تغییری ذخیره نشد.');
    }
    static function eligible() {
        return self::settings()['analytics']&&!current_user_can('manage_woocommerce')&&!current_user_can('manage_options')&&!preg_match('/bot|spider|crawler|preview|headless/i',(is_string($_SERVER['HTTP_USER_AGENT']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])):''));
    }
    static function session_key() {
        if(!self::eligible())return '';
        $raw=is_scalar($_COOKIE[self::COOKIE]??null)?sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE])):'';
        $p=explode('.',$raw);if(count($p)!==3||!preg_match('/^[a-f0-9]{32}$/D',$p[0])||!ctype_digit($p[1])||(int)$p[1]<time()||(int)$p[1]>time()+DAY_IN_SECONDS)return '';
        return hash_equals(Tosee_SMS_Core::hash($p[0].'.'.$p[1]),$p[2])?Tosee_SMS_Core::hash($p[0]):'';
    }
    static function new_session() {
        if(!self::eligible()||headers_sent())return '';
        if(!Tosee_SMS_Core::rate('sales-new-session',2000,HOUR_IN_SECONDS))return '';
        $body=bin2hex(random_bytes(16)).'.'.(time()+DAY_IN_SECONDS);$raw=$body.'.'.Tosee_SMS_Core::hash($body);
        setcookie(self::COOKIE,$raw,['expires'=>time()+DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);$_COOKIE[self::COOKIE]=$raw;
        return self::session_key();
    }
    static function mark($stage,$key='') {
        if(!self::settings()['analytics'])return false;
        if(!in_array($stage,['viewed','added','checkout','paid'],true))return false;
        if($stage==='paid'&&!$key)return false;
        if($stage!=='paid'&&!self::eligible())return false;
        if(!$key)$key=self::session_key()?:self::new_session();if(!preg_match('/^[a-f0-9]{64}$/D',$key))return false;
        global $wpdb;$t=Tosee_SMS_Core::table('funnel');
        // Paid is server-only and must refer to a pre-existing signed session.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        if($stage==='paid')return false!==$wpdb->query($wpdb->prepare("UPDATE %i SET paid=1 WHERE session_key=%s",$t,$key));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        return false!==$wpdb->query($wpdb->prepare("INSERT INTO %i (session_key,started_at,%i) VALUES (%s,%d,1) ON DUPLICATE KEY UPDATE %i=1",$t,$stage,$key,time(),$stage));
    }
    static function valid_origin($origin) {
        $site=wp_parse_url(home_url());$incoming=wp_parse_url($origin);
        return $incoming&&($incoming['host']??'')===($site['host']??'')&&($incoming['scheme']??'')===($site['scheme']??'')&&($incoming['port']??null)===($site['port']??null);
    }
    private static function verify_event_origin() {
        $origin=(is_string($_SERVER['HTTP_ORIGIN']??null)?sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])):'');
        if(((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):''))!=='POST'||!self::valid_origin($origin)||!self::eligible())Tosee_SMS_Diagnostics::json_error(null,403);
        if(!Tosee_SMS_Core::rate('sales-event:'.Tosee_SMS_Core::hash((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'')),60,60))Tosee_SMS_Diagnostics::json_error(null,429);
    }
    static function nonce(){
        nocache_headers();
        self::verify_event_origin();
        wp_send_json_success(['nonce'=>wp_create_nonce('tosee_sales_event')]);
    }
    static function event() {
        self::verify_event_origin();
        if(!check_ajax_referer('tosee_sales_event','nonce',false))Tosee_SMS_Diagnostics::json_error(null,403);
        $event=is_string($_POST['event']??null)?sanitize_key(wp_unslash($_POST['event'])):'';
        if(!in_array($event,['viewed','checkout','session'],true))Tosee_SMS_Diagnostics::json_error(null,400);
        if($event==='viewed'){ $id=is_scalar($_POST['product']??null)?absint(wp_unslash($_POST['product'])):0;if(get_post_type($id)!=='product'||get_post_status($id)!=='publish')Tosee_SMS_Diagnostics::json_error(null,400); }
        $key=self::session_key()?:self::new_session();
        if(!$key)Tosee_SMS_Diagnostics::json_error(null,429);
        if($event!=='session'&&!self::mark($event,$key))Tosee_SMS_Diagnostics::json_error(null,500);
        wp_send_json_success();
    }
    static function attach($order) {if(!$order||!is_a($order,'WC_Order')||!self::eligible())return;$key=self::session_key()?:self::new_session();if($key){self::mark('checkout',$key);$order->update_meta_data('_tosee_funnel_key',$key);}}
    static function paid($id) {if(!function_exists('wc_get_order'))return;$o=wc_get_order($id);if($o&&$o->is_paid()&&$o->get_date_paid())self::mark('paid',(string)$o->get_meta('_tosee_funnel_key'));}
    static function assets() {
        if(!self::eligible()||!function_exists('is_woocommerce'))return;
        wp_enqueue_script('tosee-sales',TOSEE_SMS_URL.'assets/sales.js',[],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-sales','ToseeSales',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('tosee_sales_event'),'product'=>function_exists('is_product')&&is_product()?get_queried_object_id():0,'checkout'=>function_exists('is_checkout')&&is_checkout()&&!is_wc_endpoint_url()?1:0]);
    }
    static function cleanup() {
        if(get_transient('tosee_sales_cleanup'))return;global $wpdb;$cut=time()-self::settings()['retention']*DAY_IN_SECONDS;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        foreach(['leads'=>'created_at','funnel'=>'started_at'] as $table=>$column)$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE %i<%d LIMIT 2000',Tosee_SMS_Core::table($table),$column,$cut));
        set_transient('tosee_sales_cleanup',1,HOUR_IN_SECONDS);
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
    static function privacy_rows($email,$page) {global $wpdb;$user=get_user_by('email',$email);return $user?$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE user_id=%d ORDER BY id LIMIT 50 OFFSET %d',Tosee_SMS_Core::table('leads'),$user->ID,max(0,$page-1)*50)):[];}
    static function export($email,$page=1) {$rows=self::privacy_rows($email,$page);$data=[];foreach($rows as $r)$data[]=['group_id'=>'tosee-sales','group_label'=>'درخواست‌های فروش طوسی','item_id'=>'tosee-lead-'.$r->id,'data'=>[['name'=>'نام','value'=>$r->name],['name'=>'موبایل','value'=>$r->phone],['name'=>'فرم','value'=>$r->form_name],['name'=>'یادداشت پیگیری','value'=>$r->note]]];return ['data'=>$data,'done'=>count($rows)<50];}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
    static function erase($email,$page=1) {global $wpdb;$rows=self::privacy_rows($email,1);foreach($rows as $r)$wpdb->delete(Tosee_SMS_Core::table('leads'),['id'=>$r->id]);return ['items_removed'=>!!$rows,'items_retained'=>false,'messages'=>[],'done'=>count($rows)<50];}
}
