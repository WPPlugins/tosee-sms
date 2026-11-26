<?php
defined('ABSPATH') || exit;

/** Customer-facing WooCommerce tools backed by Woo orders and Tosee's SMS queue. */
class Tosee_SMS_Account_Experience {
    const NOTICE_META = 'tosee_sms_account_notices';
    const READ_META = 'tosee_sms_account_read_notices';
    const COMPANY_ADDRESS = 'tosee_company_billing_address';

    static function meta_array($uid,$key) { $value=get_user_meta($uid,$key,true);$value=is_array($value)?$value:[];if($key===self::NOTICE_META)$value=array_values(array_filter($value,fn($n)=>is_array($n)&&isset($n['id'],$n['type'],$n['title'],$n['body'],$n['created'])));return $value; }

    static function posted($key,$default='') {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shared reader also reads the nonce itself; each write handler verifies its own action before applying data.
        return isset($_POST[$key])&&is_scalar($_POST[$key])?sanitize_textarea_field(wp_unslash($_POST[$key])):(string)$default;
    }

    static function boot() {
        add_action('init',[__CLASS__,'register_notice_type']);
        add_action('admin_post_tosee_sms_account_announcement',[__CLASS__,'save_announcement']);
        add_action('admin_post_tosee_sms_account_delete_notice',[__CLASS__,'delete_announcement']);
        add_action('admin_post_tosee_sms_account_clear_deletion',[__CLASS__,'clear_deletion_request']);
        add_action('delete_user',[__CLASS__,'delete_user_data']);
        add_filter('wp_privacy_personal_data_exporters',[__CLASS__,'privacy_exporter']);
        add_filter('wp_privacy_personal_data_erasers',[__CLASS__,'privacy_eraser']);
        if(!Tosee_SMS_Account::ready())return;
        add_action('wp_loaded',[__CLASS__,'handle_account_post'],25);
        add_action('woocommerce_order_status_changed',[__CLASS__,'order_status'],30,4);
        add_action('woocommerce_checkout_order_processed',[__CLASS__,'order_created'],30,3);
        add_action('woocommerce_store_api_checkout_order_processed',fn($order)=>self::order_created($order->get_id(),[],$order),30);
        add_action('tosee_sms_account_review_request',[__CLASS__,'review_request']);
        add_action('wp_ajax_tosee_account_survey',[__CLASS__,'save_survey']);
        add_action('wp_ajax_tosee_account_mark_read',[__CLASS__,'mark_read']);
        add_action('wp_ajax_tosee_account_toggle_favorite',[__CLASS__,'toggle_favorite']);
        add_action('woocommerce_after_add_to_cart_button',[__CLASS__,'favorite_button'],30);
        add_action('template_redirect',[__CLASS__,'track_recent_view'],5);
        add_action('woocommerce_save_account_details_errors',[__CLASS__,'validate_profile'],10,2);
        add_action('woocommerce_checkout_create_order',[__CLASS__,'save_checkout_profile'],20,2);
        add_action('woocommerce_after_checkout_validation',[__CLASS__,'validate_checkout_profile'],20,2);
        add_action('woocommerce_before_account_orders',[__CLASS__,'order_filters']);
        add_filter('woocommerce_my_account_my_orders_query',[__CLASS__,'filter_orders']);
        add_action('woocommerce_order_details_after_order_table',[__CLASS__,'order_review_links'],20);
        add_action('woocommerce_admin_order_data_after_billing_address',[__CLASS__,'admin_billing_details']);
        add_action('template_redirect',[__CLASS__,'review_redirect'],1);
        add_action('template_redirect',[__CLASS__,'announcement_redirect'],2);
        add_filter('woocommerce_login_redirect',[__CLASS__,'login_redirect'],10,2);
    }

    static function register_notice_type() {
        register_post_type('tosee_account_notice',[
            'labels'=>['name'=>'اعلان‌های پنل مشتری','singular_name'=>'اعلان پنل مشتری','add_new_item'=>'افزودن اعلان جدید','edit_item'=>'ویرایش اعلان'],
            'public'=>false,'show_ui'=>false,'show_in_rest'=>false,'supports'=>['title','editor'],'rewrite'=>false,'query_var'=>false,'can_export'=>false,
        ]);
    }

    static function notice($user_id,$type,$title,$body,$url='',$order_id=0,$product_id=0,$dedupe='') {
        $user_id=absint($user_id);if(!$user_id||empty(Tosee_SMS_Account::settings()['experience']['inbox']))return false;
        $rows=self::meta_array($user_id,self::NOTICE_META);
        if($dedupe && array_filter($rows,fn($n)=>($n['key']??'')===$dedupe))return false;
        $rows[]=['id'=>wp_generate_uuid4(),'key'=>sanitize_key($dedupe),'type'=>sanitize_key($type),'title'=>sanitize_text_field($title),'body'=>sanitize_text_field($body),'url'=>esc_url_raw($url),'order'=>absint($order_id),'product'=>absint($product_id),'created'=>time()];
        update_user_meta($user_id,self::NOTICE_META,array_slice($rows,-80));return true;
    }

    static function order_created($order_id,$posted_data=[],$order=null) {
        $order=$order instanceof WC_Order?$order:wc_get_order($order_id);if(!$order||!$order->get_customer_id())return;
        self::notice($order->get_customer_id(),'orders','سفارش شما ثبت شد','سفارش شمارهٔ '.$order->get_order_number().' با موفقیت ثبت شد.', $order->get_view_order_url(),$order->get_id(),0,'order-created-'.$order->get_id());
    }

    static function order_status($order_id,$from,$to,$order=null) {
        $order=$order instanceof WC_Order?$order:wc_get_order($order_id);if(!$order||$from===$to)return;
        $status=Tosee_SMS_Core::order_status_label($to);$number=$order->get_order_number();
        $history=$order->get_meta('_tosee_status_history');$history=is_array($history)?$history:[];$history[]=['from'=>$from,'to'=>$to,'created'=>time(),'title'=>'وضعیت سفارش: '.$status];$order->update_meta_data('_tosee_status_history',$history);$order->save();
        if($order->get_customer_id())self::notice($order->get_customer_id(),'orders','به‌روزرسانی سفارش','وضعیت سفارش '.$number.' به «'.$status.'» تغییر کرد.', $order->get_view_order_url(),$order->get_id(),0,'order-status-'.$order->get_id().'-'.$to);
        if($to==='completed'){
            $cfg=Tosee_SMS_Account::settings()['experience'];
            if(!empty($cfg['review']) && !empty($cfg['review_template']))self::schedule_once('tosee_sms_account_review_request',[$order->get_id()],time()+absint($cfg['review_delay'])*DAY_IN_SECONDS);
            if($order->get_customer_id())self::notice($order->get_customer_id(),'activity','خرید شما به پایان رسید','اگر فرصت دارید برای محصولات سفارش، دیدگاه ثبت کنید.',$order->get_view_order_url(),$order->get_id(),0,'review-invite-'.$order->get_id());
        }
    }

    static function queued_send_allowed($row){
        if(in_array($row->event,['delivery_customer','delivery_admin'],true))return class_exists('Tosee_Delivery_Checkout',false)&&Tosee_Delivery_Checkout::queued_send_allowed($row);
        if(in_array($row->event,['support_reply','account_order_update'],true))return false;
        if(isset(Tosee_SMS_Account::account_sms_options()[$row->event])){
            $template=Tosee_SMS_Account::account_sms_template($row->event);
            if($row->event==='admin_account_deletion'&&empty(Tosee_SMS_Account::settings()['experience']['security']))return false;
            return $template!==''&&$template===$row->template_name;
        }

        if($row->event==='invoice_ready'){$o=wc_get_order($row->source_id);return class_exists('Tosee_SMS_Invoices',false)&&Tosee_SMS_Invoices::enabled()&&$o&&$o->is_paid();}
        if($row->event==='review_request'){$order=wc_get_order($row->source_id);return Tosee_SMS_Account::ready()&&!empty(Tosee_SMS_Account::settings()['experience']['review'])&&$order&&$order->get_status()==='completed';}
        if(str_starts_with($row->event,'account_announcement:'))return false;
        return true;
    }

    static function enqueue_account($key,$event,$phone,$template,$tokens,$delay=0,$source_id=0) {
        $phone=Tosee_SMS_Core::phone($phone);$valid=Tosee_SMS_Gateway::validate($template,$tokens);
        if(!$phone||is_wp_error($valid)){Tosee_SMS_Gateway::audit($event,$phone,is_wp_error($valid)?$valid:Tosee_SMS_Core::error('phone','شماره گیرنده معتبر نیست.'),$template);return false;}
        return Tosee_SMS_Notifications::enqueue($key,$event,$phone,$template,$tokens,$delay,$source_id,0,0,true);
    }
    static function review_request($order_id) {
        $cfg=Tosee_SMS_Account::settings()['experience'];$order=wc_get_order($order_id);
        if(empty($cfg['review'])||!$order||$order->get_status()!=='completed'||!Tosee_SMS_Admin::setup_ready())return;
        if(!Tosee_SMS_Core::lock('account-review-'.$order_id,120))return;
        try {
            $queued=$order->get_meta('_tosee_review_queued_products');$queued=is_array($queued)?$queued:[];$products=[];$failed=false;
            foreach($order->get_items('line_item') as $item){$product=$item->get_product();if($product&&$product->get_parent_id())$product=wc_get_product($product->get_parent_id());if($product&&$product->is_visible()&&$product->get_reviews_allowed())$products[$product->get_id()]=$product;}
            foreach($products as $pid=>$product){
                if(in_array($pid,$queued,true))continue;
                $query=['post_id'=>$pid,'type'=>'review','status'=>'all','count'=>true];
                if($order->get_customer_id())$query['user_id']=$order->get_customer_id();elseif($order->get_billing_email())$query['author_email']=$order->get_billing_email();else $query=null;
                if($query&&get_comments($query))continue;
                $phone=($order->get_customer_id()?Tosee_SMS_Auth::user_phone($order->get_customer_id()):'')?:$order->get_billing_phone();
                $tokens=['token'=>substr(preg_replace('/[^A-Za-z0-9]/','',(string)$order->get_order_number()),0,20)?:'1','token2'=>mb_substr(preg_replace('/[\s_]+/u','',$order->get_billing_first_name()?:'مشتری'),0,100),'token3'=>self::review_url($order,$pid)];
                if(self::enqueue_account('account-review:'.$order_id.':'.$pid,'review_request',$phone,$cfg['review_template'],$tokens,0,$order_id))$queued[]=$pid;else $failed=true;
            }
            $order->update_meta_data('_tosee_review_queued_products',array_values(array_unique($queued)));
            if(!$failed)$order->update_meta_data('_tosee_sms_review_requested',time());
            $order->save();
        } finally {Tosee_SMS_Core::unlock('account-review-'.$order_id);}
    }

    static function review_url($order,$product_id) {
        $issued=time();$sig=substr(hash_hmac('sha256',$order->get_id().':'.absint($product_id).':'.$issued,wp_salt('auth')),0,20);
        return add_query_arg(['r'=>(int)$order->get_id(),'p'=>absint($product_id),'t'=>$issued,'k'=>$sig],home_url('/'));
    }

    static function review_redirect() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The review redirect validates an expiring HMAC; a session nonce would invalidate emailed links.
        if(empty($_GET['r'])||empty($_GET['p'])||empty($_GET['t'])||empty($_GET['k']))return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The review redirect validates an expiring HMAC; a session nonce would invalidate emailed links.
        $oid=absint($_GET['r']);$pid=absint($_GET['p']);$time=absint($_GET['t']);$key=is_string($_GET['k'])?sanitize_text_field(wp_unslash($_GET['k'])):'';
        if(!$oid||!$pid||$time<time()-60*DAY_IN_SECONDS||$time>time()+300)wp_die('پیوند درخواست دیدگاه معتبر نیست.', 'پیوند نامعتبر',['response'=>404]);
        $expected=substr(hash_hmac('sha256',$oid.':'.$pid.':'.$time,wp_salt('auth')),0,20);
        if(!hash_equals($expected,$key))wp_die('پیوند درخواست دیدگاه معتبر نیست.', 'پیوند نامعتبر',['response'=>404]);
        $order=wc_get_order($oid);$product=wc_get_product($pid);
        if(!$order||$order->get_status()!=='completed'||!$product||!$order->get_item_count()||!self::order_has_product($order,$pid))wp_die('محصول سفارش پیدا نشد.','پیوند نامعتبر',['response'=>404]);
        if(!is_user_logged_in()&&get_option('comment_registration')){setcookie('tosee_review_destination',(string)$pid,['expires'=>time()+900,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);wp_safe_redirect(wc_get_page_permalink('myaccount'));exit;}
        wp_safe_redirect(get_permalink($pid).'#review_form');exit;
    }
    static function announcement_redirect() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public announcement navigation checks the published post and sets only a destination cookie.
        if(empty($_GET['n'])||!function_exists('wc_get_page_permalink'))return;$id=absint($_GET['n']);if(!$id||get_post_type($id)!=='tosee_account_notice'||get_post_status($id)!=='publish')return;
        $target=wc_get_page_permalink('myaccount');
        if(is_user_logged_in())$target=add_query_arg('tosee_tab','notifications',$target);
        else{
            setcookie('tosee_account_notice',(string)$id,['expires'=>time()+900,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
            $_COOKIE['tosee_account_notice']=(string)$id;
        }
        wp_safe_redirect($target);exit;
    }
    static function pending_notice_destination(){
        $pid=absint($_COOKIE['tosee_review_destination']??0);if($pid){setcookie('tosee_review_destination','',['expires'=>time()-3600,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);unset($_COOKIE['tosee_review_destination']);if(get_post_type($pid)==='product'&&get_post_status($pid)==='publish')return get_permalink($pid).'#review_form';}
        $id=absint($_COOKIE['tosee_account_notice']??0);if(!$id)return '';
        setcookie('tosee_account_notice','',['expires'=>time()-3600,'path'=>COOKIEPATH?:'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);unset($_COOKIE['tosee_account_notice']);
        if(get_post_type($id)!=='tosee_account_notice'||get_post_status($id)!=='publish'||!function_exists('wc_get_page_permalink'))return '';
        return add_query_arg('tosee_tab','notifications',wc_get_page_permalink('myaccount'));
    }
    static function login_redirect($redirect,$user=null){$pending=$user instanceof WP_User?self::pending_notice_destination():'';return $pending?:$redirect;}
    static function order_has_product($order,$product_id){foreach($order->get_items() as $item)if((int)$item->get_product_id()===(int)$product_id||(int)$item->get_variation_id()===(int)$product_id)return true;return false;}

    static function save_survey() {
        if(!is_user_logged_in())Tosee_SMS_Diagnostics::json_error(['message'=>'برای ثبت نظر وارد حساب شوید.'],401);
        check_ajax_referer('tosee_account','nonce');if(empty(Tosee_SMS_Account::settings()['experience']['survey']))Tosee_SMS_Diagnostics::json_error(['message'=>'نظرسنجی غیرفعال است.'],403);$uid=get_current_user_id();$order_id=absint(self::posted('order_id'));$score_raw=Tosee_SMS_Core::digits(sanitize_text_field(self::posted('score')));
        $order=wc_get_order($order_id);if(!$order||(int)$order->get_customer_id()!==$uid||$order->get_status()!=='completed')Tosee_SMS_Diagnostics::json_error(['message'=>'سفارش واجد شرایط پیدا نشد.'],403);
        if(!preg_match('/^(?:[0-9]|10)$/D',$score_raw))Tosee_SMS_Diagnostics::json_error(['message'=>'امتیاز باید بین صفر تا ده باشد.'],400);$score=(int)$score_raw;
        $reason=sanitize_textarea_field(self::posted('reason'));if($score<10&&mb_strlen(trim($reason))<3)Tosee_SMS_Diagnostics::json_error(['message'=>'برای امتیاز کمتر از ۱۰، دلیل کوتاهی بنویسید.'],400);
        $scores=self::meta_array($uid,'tosee_sms_order_surveys');if(isset($scores[$order_id]))Tosee_SMS_Diagnostics::json_error(['message'=>'برای این سفارش قبلاً نظر ثبت شده است.'],409);
        $record=['score'=>$score,'reason'=>mb_substr($reason,0,1000),'created'=>time()];$scores[$order_id]=$record;update_user_meta($uid,'tosee_sms_order_surveys',$scores);
        $order->update_meta_data('_tosee_sms_customer_survey',$record);$order->save();
        wp_send_json_success(['message'=>'سپاس از بازخوردتان.']);
    }

    static function notifications() {
        $uid=get_current_user_id();$personal=self::meta_array($uid,self::NOTICE_META);$read=self::meta_array($uid,self::READ_META);
        $query=new WP_Query(['post_type'=>'tosee_account_notice','post_status'=>'publish','posts_per_page'=>30,'orderby'=>'date','order'=>'DESC','no_found_rows'=>true]);$broadcast=[];
        $has_bought=function_exists('wc_get_customer_order_count')&&wc_get_customer_order_count($uid)>0;
        foreach($query->posts as $post){$target=get_post_meta($post->ID,'_tsa_target',true);if($target==='buyers'&&!$has_bought)continue;$id='b'.$post->ID;$broadcast[]=['id'=>$id,'type'=>get_post_meta($post->ID,'_tsa_kind',true)?:'activity','title'=>$post->post_title,'body'=>$post->post_content,'url'=>get_post_meta($post->ID,'_tsa_url',true),'image'=>get_post_meta($post->ID,'_tsa_image',true),'cta'=>get_post_meta($post->ID,'_tsa_cta',true),'created'=>get_post_time('U',true,$post),'read'=>in_array($id,$read,true)];}
        foreach($personal as &$item)$item['read']=in_array($item['id'],$read,true);unset($item);
        $items=array_merge($personal,$broadcast);usort($items,fn($a,$b)=>(int)$b['created']<=>(int)$a['created']);$items=array_slice($items,0,110);$unread=count(array_filter($items,fn($n)=>empty($n['read'])));
        echo '<div class="tsa-inbox" dir="rtl"><div class="tsa-inbox-head"><p>'.esc_html($unread?' '.$unread.' اعلان خوانده‌نشده':'همهٔ اعلان‌ها خوانده شده‌اند').'</p><button type="button" class="button" data-tsa-read-all>خواندن همه</button></div><nav class="tsa-inbox-filters" aria-label="دسته اعلان‌ها">';
        foreach(['all'=>'همه پیام‌ها','activity'=>'فعالیت‌ها','orders'=>'سفارش‌ها','discount'=>'تخفیف‌ها'] as $key=>$label)echo '<button type="button" data-tsa-filter="'.esc_attr($key).'" '.($key==='all'?'aria-pressed="true"':'').'>'.esc_html($label).'</button>';
        echo '</nav><div class="tsa-notice-list">';
        if(!$items)echo '<p class="tsa-empty">هنوز اعلانی برای نمایش ندارید.</p>';
        foreach($items as $n){$url=$n['url']??'';$cta=$n['cta']??($n['type']==='orders'?'مشاهدهٔ سفارش':'مشاهده');$when=human_time_diff((int)$n['created'],time()).' پیش';$icon=['orders'=>'bag','discount'=>'heart','activity'=>'bell'][$n['type']]??'bell';
            echo '<article class="tsa-notice '.(empty($n['read'])?'is-unread':'').'" data-tsa-notice data-kind="'.esc_attr($n['type']).'" data-notice-id="'.esc_attr($n['id']).'">'.(!empty($n['image'])?'<img class="tsa-notice-image" src="'.esc_url($n['image']).'" alt="">':'<span class="tsa-notice-icon" aria-hidden="true">'.wp_kses(Tosee_SMS_Account_Icons::render($icon),Tosee_SMS_Account_Icons::allowed_markup()).'</span>').'<div><h3>'.esc_html($n['title']).'</h3><p>'.esc_html($n['body']).'</p><small>'.esc_html($when).'</small></div>'.($url?'<a href="'.esc_url($url).'">'.esc_html($cta).'</a>':'').'</article>';
        }
        echo '</div></div>';
    }

    static function unread_count($user_id) {
        if(empty(Tosee_SMS_Account::settings()['experience']['inbox']))return 0;
        $user_id=absint($user_id);$read=self::meta_array($user_id,self::READ_META);$personal=self::meta_array($user_id,self::NOTICE_META);$count=count(array_filter($personal,fn($n)=>!in_array($n['id']??'',$read,true)));
        $posts=get_posts(['post_type'=>'tosee_account_notice','post_status'=>'publish','numberposts'=>30,'fields'=>'ids']);$bought=function_exists('wc_get_customer_order_count')&&wc_get_customer_order_count($user_id)>0;
        foreach($posts as $id){$notice_id='b'.$id;if(!in_array($notice_id,$read,true)&&!(get_post_meta($id,'_tsa_target',true)==='buyers'&&!$bought))$count++;}return $count;
    }

    static function mark_read() {
        if(!is_user_logged_in())Tosee_SMS_Diagnostics::json_error([],401);check_ajax_referer('tosee_account','nonce');$ids=is_array($_POST['ids']??null)?map_deep(wp_unslash($_POST['ids']),'sanitize_text_field'):[];$ids=array_filter($ids,'is_string');$ids=array_slice(array_filter($ids,fn($id)=>preg_match('/^(b[0-9]+|[a-f0-9-]{30,40})$/i',$id)),0,120);
        update_user_meta(get_current_user_id(),self::READ_META,array_slice(array_values(array_unique(array_merge(self::meta_array(get_current_user_id(),self::READ_META),$ids))),-500));wp_send_json_success();
    }

    static function latest_completed_order($user_id) {
        $orders=wc_get_orders(['customer_id'=>$user_id,'status'=>['completed'],'limit'=>1,'orderby'=>'date','order'=>'DESC']);return $orders?$orders[0]:null;
    }

    static function favorite_ids($user_id) {
        return array_values(array_unique(array_filter(array_map('absint',self::meta_array($user_id,'tosee_sms_favorite_products')))));
    }

    static function track_recent_view() {
        if(!is_user_logged_in()||!function_exists('is_product')||!is_product()||empty(Tosee_SMS_Account::settings()['experience']['recent']))return;
        $id=absint(get_queried_object_id());$product=wc_get_product($id);if(!$product||$product->get_status()!=='publish'||!$product->is_visible())return;
        $items=self::meta_array(get_current_user_id(),'tosee_sms_recent_products');$items=array_values(array_unique(array_merge([$id],array_map('absint',$items))));
        update_user_meta(get_current_user_id(),'tosee_sms_recent_products',array_slice($items,0,30));
    }

    static function favorite_button() {
        if(empty(Tosee_SMS_Account::settings()['experience']['favorites']))return;
        $product=wc_get_product(get_the_ID());if(!$product||$product->get_status()!=='publish'||!$product->is_visible())return;
        if(!is_user_logged_in()){echo '<a class="tsa-favorite-login" href="'.esc_url(wc_get_page_permalink('myaccount')).'">ورود برای افزودن به علاقه‌مندی‌ها</a>';return;}
        $active=in_array($product->get_id(),self::favorite_ids(get_current_user_id()),true);
        echo '<button type="button" class="tsa-favorite-toggle" data-tsa-favorite="'.absint($product->get_id()).'" aria-pressed="'.($active?'true':'false').'">'.($active?'حذف از علاقه‌مندی‌ها':'افزودن به علاقه‌مندی‌ها').'</button>';
    }

    static function toggle_favorite() {
        if(!is_user_logged_in())Tosee_SMS_Diagnostics::json_error(['message'=>'برای ذخیرهٔ علاقه‌مندی وارد حساب شوید.'],401);
        check_ajax_referer('tosee_account_favorites','nonce');
        if(empty(Tosee_SMS_Account::settings()['experience']['favorites']))Tosee_SMS_Diagnostics::json_error(['message'=>'این بخش در دسترس نیست.'],403);
        $id=absint(self::posted('product_id'));$product=wc_get_product($id);
        if(!$product||$product->get_status()!=='publish'||!$product->is_visible())Tosee_SMS_Diagnostics::json_error(['message'=>'محصول پیدا نشد.'],404);
        $uid=get_current_user_id();$ids=self::favorite_ids($uid);$active=!in_array($id,$ids,true);
        if($active)$ids[]=$id;else $ids=array_values(array_diff($ids,[$id]));
        update_user_meta($uid,'tosee_sms_favorite_products',array_slice($ids,-200));
        wp_send_json_success(['active'=>$active,'message'=>$active?'به علاقه‌مندی‌ها اضافه شد.':'از علاقه‌مندی‌ها حذف شد.']);
    }

    static function product_cards($ids,$favorites=false) {
        $shown=0;echo '<div class="tsa-product-grid">';
        foreach($ids as $id){$product=wc_get_product(absint($id));if(!$product||$product->get_status()!=='publish'||!$product->is_visible())continue;$shown++;
            echo '<article class="tsa-product-card"><a class="tsa-product-card-image" href="'.esc_url(get_permalink($product->get_id())).'">'.wp_kses_post($product->get_image('woocommerce_thumbnail',['loading'=>'lazy'])).'</a><div><a class="tsa-product-card-title" href="'.esc_url(get_permalink($product->get_id())).'">'.esc_html($product->get_name()).'</a><span class="tsa-product-card-price">'.wp_kses_post($product->get_price_html()).'</span></div>';
            if($favorites)echo '<button type="button" class="tsa-favorite-toggle" data-tsa-favorite="'.absint($product->get_id()).'" aria-pressed="true">حذف از علاقه‌مندی‌ها</button>';
            echo '</article>';
        }
        echo '</div>';if(!$shown)echo '<p class="tsa-empty">'.($favorites?'هنوز محصولی به علاقه‌مندی‌ها اضافه نکرده‌اید.':'هنوز محصولی در بازدیدهای اخیر نیست.').'</p>';
    }

    static function favorites() {self::product_cards(array_reverse(self::favorite_ids(get_current_user_id())),true);}
    static function recent_products() {self::product_cards(self::meta_array(get_current_user_id(),'tosee_sms_recent_products'));}

    static function reviews() {
        $reviews=get_comments(['user_id'=>get_current_user_id(),'status'=>'all','type'=>'review','number'=>50,'orderby'=>'comment_date_gmt','order'=>'DESC']);echo '<div class="tsa-review-history">';
        if(!$reviews){echo '<p class="tsa-empty">هنوز دیدگاهی ثبت نکرده‌اید.</p></div>';return;}
        foreach($reviews as $review){$product=get_post((int)$review->comment_post_ID);if(!$product||$product->post_type!=='product')continue;if(!in_array((string)$review->comment_approved,['0','1'],true))continue;$rating=(int)get_comment_meta($review->comment_ID,'rating',true);
            echo '<article><div><a href="'.esc_url(get_permalink($product)).'">'.esc_html(get_the_title($product)).'</a><small>'.esc_html(get_comment_date('Y/m/d',$review).($review->comment_approved==='0'?' · در انتظار بررسی':'')).'</small></div>'.($rating?'<span aria-label="امتیاز '.esc_attr($rating).' از ۵">'.esc_html(str_repeat('★',max(0,min(5,$rating)))).'</span>':'').'<p>'.esc_html($review->comment_content).'</p></article>';
        }
        echo '</div>';
    }

    static function security() {
        $uid=get_current_user_id();$user=get_userdata($uid);$manager=class_exists('WP_Session_Tokens')?WP_Session_Tokens::get_instance($uid):null;$sessions=$manager?$manager->get_all():[];$phone=class_exists('Tosee_SMS_Auth')?Tosee_SMS_Auth::user_phone($uid):'';
        echo '<div class="tsa-security"><section><h3>روش ورود</h3><p>'.($phone?'ورود پیامکی فعال است · شمارهٔ تأییدشده: <bdi dir="ltr">'.esc_html($phone).'</bdi>':'برای این حساب شمارهٔ تأییدشده ثبت نشده است.').'</p>';
        if($user&&$user->user_email)echo '<p>برای تنظیم یا بازیابی رمز عبور از ایمیل ثبت‌شده استفاده کنید.</p><a class="button" href="'.esc_url(wp_lostpassword_url()).'">بازنشانی رمز عبور</a>';
        else echo '<p>این حساب ایمیل بازیابی ندارد؛ برای اتصال ایمیل یا بازیابی رمز با پشتیبانی فروشگاه تماس بگیرید.</p>';
        echo '</section><section><h3>نشست‌های فعال</h3><p>تعداد نشست‌های فعال: '.(int)count($sessions).'</p>';
        if(count($sessions)>1){echo '<form method="post">';wp_nonce_field('tosee_account_sessions','tosee_account_nonce');echo '<button class="button" name="tosee_account_action" value="destroy_other_sessions">خروج از دستگاه‌های دیگر</button></form>';}
        echo '<p>این گزینه نشست‌های دیگر را می‌بندد و نشست فعلی را نگه می‌دارد.</p></section>';
        $requested=(int)get_user_meta($uid,'tosee_sms_account_deletion_requested_at',true);
        if(!$requested&&(empty(Tosee_SMS_Account::settings()['experience']['deletion_requests'])||(class_exists('Tosee_SMS_Auth')&&Tosee_SMS_Auth::privileged($uid)))){echo '</div>';return;}
        echo '<section><h3>حذف حساب</h3>';
        if($requested){echo '<p role="status">درخواست حذف حساب در '.esc_html(Tosee_SMS_Calendar::display('Y/m/d H:i',$requested)).' ثبت شده و برای بررسی به مدیریت فروشگاه رسیده است.</p><form method="post">';wp_nonce_field('tosee_account_delete_request','tosee_account_nonce');echo '<button class="button" name="tosee_account_action" value="cancel_deletion_request">لغو درخواست حذف حساب</button></form>';}
        elseif(!empty(Tosee_SMS_Account::settings()['experience']['deletion_requests'])&&(!class_exists('Tosee_SMS_Auth')||!Tosee_SMS_Auth::privileged($uid))){echo '<p>درخواست حذف پس از بررسی مدیر انجام می‌شود تا سفارش‌ها و سوابق مالی فروشگاه درست نگه‌داری شوند.</p><form method="post"><label><input type="checkbox" name="confirm_deletion_request" value="1" required> درخواست حذف حسابم را ثبت می‌کنم.</label><br>';wp_nonce_field('tosee_account_delete_request','tosee_account_nonce');echo '<button class="button" name="tosee_account_action" value="request_deletion">ثبت درخواست حذف</button></form>';}
        echo '</section></div>';
    }

    static function company_address_fields(){
        return ['state'=>'استان شرکت','city'=>'شهر شرکت','address'=>'نشانی شرکت','postcode'=>'کد پستی شرکت'];
    }

    static function company_states(){
        return function_exists('WC')&&WC()->countries?(array)WC()->countries->get_states('IR'):[];
    }

    static function posted_company_address(){
        $data=[];
        foreach(self::company_address_fields() as $key=>$label){
            $value=self::posted('tosee_company_'.$key);
            if($key==='address')$data[$key]=mb_substr(sanitize_textarea_field($value),0,500);
            elseif($key==='postcode')$data[$key]=trim(Tosee_SMS_Core::digits($value));
            else $data[$key]=mb_substr(sanitize_text_field($value),0,100);
        }
        return $data;
    }

    static function validate_company_address($data,$errors){
        $states=self::company_states();
        if(!isset($states[$data['state']??'']))$errors->add('tosee_company_state','استان شرکت را از فهرست انتخاب کنید.');
        foreach(['city','address'] as $key)if(trim((string)($data[$key]??''))==='')$errors->add('tosee_company_'.$key,self::company_address_fields()[$key].' را وارد کنید.');
        if(!preg_match('/^[0-9]{10}$/D',$data['postcode']??''))$errors->add('tosee_company_postcode','کد پستی شرکت را به‌صورت ۱۰ رقم وارد کنید.');
    }

    static function company_address($user_id,$company_id=null){
        if(!$user_id||!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return [];
        $data=self::meta_array($user_id,self::COMPANY_ADDRESS);
        if($company_id!==null&&($data['company_id']??'')!==$company_id)return [];
        $errors=new WP_Error();
        self::validate_company_address($data,$errors);
        return $errors->has_errors()?[]:$data;
    }

    static function snapshot_company_address($order,$type){
        $data=$type==='legal'?self::company_address($order->get_customer_id(),(string)$order->get_meta('_tosee_company_national_id')):[];
        if(!$data){$order->delete_meta_data('_'.self::COMPANY_ADDRESS);return;}
        unset($data['company_id']);
        $data['state_name']=self::company_states()[$data['state']];
        $order->update_meta_data('_'.self::COMPANY_ADDRESS,$data);
    }

    static function company_address_display($data){
        return implode('، ',array_filter([$data['state_name']??(self::company_states()[$data['state']??'']??''),$data['city']??'',$data['address']??'']));
    }

    static function profile_fields() {
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return;
        $submitted=wp_verify_nonce(self::posted('save-account-details-nonce',self::posted('_wpnonce')),'save_account_details');
        $uid=get_current_user_id();$type=$submitted&&isset($_POST['tosee_customer_type'])?sanitize_key(self::posted('tosee_customer_type')):(get_user_meta($uid,'tosee_customer_type',true)?:'individual');$x=['national_id'=>'کد ملی','birth_date'=>'تاریخ تولد','company'=>'نام شرکت','company_national_id'=>'شناسه ملی شرکت','economic_code'=>'کد اقتصادی','registration_number'=>'شماره ثبت'];
        echo '<fieldset class="tsa-profile"><legend>اطلاعات هویتی و صورتحساب</legend><p>نوع خریدار را مشخص کنید تا اطلاعات در سفارش‌های بعدی ووکامرس درج شود. صدور رسمی فاکتور به افزونهٔ صورتحساب متصل فروشگاه وابسته است.</p><p class="form-row form-row-wide"><label for="tosee_customer_type">نوع حساب</label><select id="tosee_customer_type" name="tosee_customer_type"><option value="individual" '.selected($type,'individual',false).'>حقیقی</option><option value="legal" '.selected($type,'legal',false).'>حقوقی</option></select></p>';
        foreach($x as $key=>$label){$business=in_array($key,['company','company_national_id','economic_code','registration_number'],true);$val=$submitted&&isset($_POST['tosee_'.$key])?self::posted('tosee_'.$key):get_user_meta($uid,'tosee_'.$key,true);$type_attr=$business?'legal':'individual';$input=$key==='birth_date'?'date':'text';echo '<p class="form-row form-row-wide tsa-profile-field" data-entity="'.esc_attr($type_attr).'"><label for="tosee_'.esc_attr($key).'">'.esc_html($label).'</label><input type="'.esc_attr($input).'" id="tosee_'.esc_attr($key).'" name="tosee_'.esc_attr($key).'" value="'.esc_attr($val).'" '.($key==='birth_date'?'data-tosee-date="1" max="'.esc_attr(Tosee_SMS_Calendar::raw_local('Y-m-d',time())).'"':'').' autocomplete="off"></p>';}
        $address=$submitted&&isset($_POST['tosee_customer_type'])?self::posted_company_address():self::meta_array($uid,self::COMPANY_ADDRESS);
        echo '<div class="tsa-profile-field tsa-company-address" data-entity="legal"><h4>نشانی صورتحساب شرکت</h4><p>این نشانی در صورتحساب سفارش‌های حقوقی بعدی استفاده می‌شود. نشانی تحویل را جداگانه هنگام خرید انتخاب کنید.</p><div class="tsa-company-address-grid">';
        foreach(self::company_address_fields() as $key=>$label){
            $id='tosee_company_'.$key;$value=$address[$key]??'';
            echo '<p class="form-row'.($key==='address'?' tsa-company-address-wide':'').'"><label for="'.esc_attr($id).'">'.esc_html($label).' <span class="required" aria-hidden="true">*</span></label>';
            if($key==='state'){
                echo '<select id="'.esc_attr($id).'" name="'.esc_attr($id).'" aria-required="true"><option value="">استان را انتخاب کنید</option>';
                foreach(self::company_states() as $code=>$name)echo '<option value="'.esc_attr($code).'" '.selected($value,$code,false).'>'.esc_html($name).'</option>';
                echo '</select>';
            }elseif($key==='address'){
                echo '<textarea id="'.esc_attr($id).'" name="'.esc_attr($id).'" rows="2" maxlength="500" aria-required="true">'.esc_textarea($value).'</textarea>';
            }else{
                echo '<input type="text" id="'.esc_attr($id).'" name="'.esc_attr($id).'" value="'.esc_attr($value).'" aria-required="true"'.($key==='postcode'?' inputmode="numeric" dir="ltr" maxlength="10"':' maxlength="100"').'>';
            }
            echo '</p>';
        }
        echo '</div></div></fieldset>';
    }

    static function valid_national_id($id){if(!preg_match('/^[0-9]{10}$/D',$id)||preg_match('/^(.)\\1{9}$/D',$id))return false;$sum=0;for($i=0;$i<9;$i++)$sum+=(int)$id[$i]*(10-$i);$r=$sum%11;return (int)$id[9]===($r<2?$r:11-$r);}

    static function validate_profile($errors,$user=null) {
        if(!wp_verify_nonce(self::posted('save-account-details-nonce',self::posted('_wpnonce')),'save_account_details'))return;
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return;
        $birth=Tosee_SMS_Calendar::posted_iso(wp_unslash($_POST),'tosee_birth_date');if($birth===false||($birth!==''&&$birth>Tosee_SMS_Calendar::raw_local('Y-m-d',time())))$errors->add('tosee_birth_date','تاریخ تولد معتبر وارد کنید؛ تاریخ آینده مجاز نیست.');
        $type=sanitize_key(self::posted('tosee_customer_type','individual'));if(!in_array($type,['individual','legal'],true))$type='individual';
        if($type==='individual'){$id=Tosee_SMS_Core::digits(self::posted('tosee_national_id'));if($id!==''&&!self::valid_national_id($id))$errors->add('tosee_national_id','کد ملی معتبر نیست؛ ۱۰ رقم و رقم کنترل را بررسی کنید.');}
        if($type==='legal'){if(trim(self::posted('tosee_company'))==='')$errors->add('tosee_company','نام شرکت را وارد کنید.');if(trim(self::posted('tosee_company_national_id'))==='')$errors->add('tosee_company_id_required','شناسه ملی شرکت را وارد کنید.');$id=Tosee_SMS_Core::digits(self::posted('tosee_company_national_id'));if($id!==''&&!preg_match('/^[0-9]{11}$/D',$id))$errors->add('tosee_company_national_id','شناسه ملی شرکت باید ۱۱ رقم باشد.');}
        if($type==='legal'&&isset($_POST['tosee_customer_type']))self::validate_company_address(self::posted_company_address(),$errors);
    }
    static function save_profile($user_id) {
        if(!wp_verify_nonce(self::posted('save-account-details-nonce',self::posted('_wpnonce')),'save_account_details'))return;
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return;
        $type=sanitize_key(self::posted('tosee_customer_type','individual'));update_user_meta($user_id,'tosee_customer_type',in_array($type,['individual','legal'],true)?$type:'individual');
        foreach(['national_id','company_national_id','economic_code','registration_number'] as $key){$value=Tosee_SMS_Core::digits(self::posted('tosee_'.$key));update_user_meta($user_id,'tosee_'.$key,mb_substr(preg_replace('/[^0-9]/','',$value),0,20));}
        $birth=Tosee_SMS_Calendar::posted_iso(wp_unslash($_POST),'tosee_birth_date');if($birth!==false&&($birth===''||$birth<=Tosee_SMS_Calendar::raw_local('Y-m-d',time())))update_user_meta($user_id,'tosee_birth_date',$birth);
        foreach(['company'] as $key)update_user_meta($user_id,'tosee_'.$key,mb_substr(sanitize_text_field(self::posted('tosee_'.$key)),0,100));
        if(isset($_POST['tosee_company']))update_user_meta($user_id,'billing_company',mb_substr(sanitize_text_field(self::posted('tosee_company')),0,100));
        if($type==='legal'&&isset($_POST['tosee_customer_type'])){
            $address=self::posted_company_address();$errors=new WP_Error();self::validate_company_address($address,$errors);
            $company_id=Tosee_SMS_Core::digits(self::posted('tosee_company_national_id'));
            if(!$errors->has_errors()&&preg_match('/^[0-9]{11}$/D',$company_id)){
                $address['company_id']=$company_id;
                update_user_meta($user_id,self::COMPANY_ADDRESS,$address);
            }
        }
    }

    static function checkout_fields($fields) {
        if(!Tosee_SMS_Account::ready())return $fields;
        if(Tosee_SMS_Account::phone_login_ready()&&is_user_logged_in()&&Tosee_SMS_Auth::user_phone(get_current_user_id())&&isset($fields['billing']['billing_email'])){
            $mode=Tosee_SMS_Account::email_mode();
            if($mode==='off')unset($fields['billing']['billing_email']);
            else{
                $fields['billing']['billing_email']['required']=$mode==='required';
                $fields['billing']['billing_email']['class']=array_values(array_diff((array)($fields['billing']['billing_email']['class']??[]),['validate-required']));
            }
        }
        if(empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return $fields;
        $uid=get_current_user_id();$type=$uid?get_user_meta($uid,'tosee_customer_type',true):'individual';$type=$type?:'individual';
        $fields['billing']['billing_tosee_customer_type']=['type'=>'select','label'=>'نوع خریدار','required'=>false,'options'=>['individual'=>'حقیقی','legal'=>'حقوقی'],'default'=>$type,'priority'=>32,'class'=>['form-row-wide']];
        foreach(['national_id'=>'کد ملی','company_national_id'=>'شناسه ملی شرکت','economic_code'=>'کد اقتصادی','registration_number'=>'شماره ثبت'] as $key=>$label){$entity_class=$key==='national_id'?'tsa-checkout-individual-field':'tsa-checkout-legal-field';$fields['billing']['billing_tosee_'.$key]=['type'=>'text','label'=>$label,'required'=>false,'priority'=>40,'class'=>['form-row-wide',$entity_class],'default'=>$uid?get_user_meta($uid,'tosee_'.$key,true):''];}
        $fields['billing']['billing_company']??=['type'=>'text','priority'=>35,'class'=>['form-row-wide']];
        if(isset($fields['billing']['billing_company'])){$fields['billing']['billing_company']['label']='نام شرکت / سازمان';$fields['billing']['billing_company']['class'][]='tsa-checkout-company-field';$fields['billing']['billing_company']['required']=false;if($uid)$fields['billing']['billing_company']['default']=get_user_meta($uid,'tosee_company',true);}
        return $fields;
    }

    static function validate_checkout_profile($data,$errors) {
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return;
        $type=sanitize_key((string)($data['billing_tosee_customer_type']??'individual'));
        if(!in_array($type,['individual','legal'],true))$type='individual';
        $id_key=$type==='legal'?'billing_tosee_company_national_id':'billing_tosee_national_id';$id=Tosee_SMS_Core::digits((string)($data[$id_key]??''));
        if($id!==''&&$type==='individual'&&!self::valid_national_id($id))$errors->add('tosee_national_id','کد ملی معتبر نیست؛ ۱۰ رقم و رقم کنترل را بررسی کنید.');
        if($id!==''&&$type==='legal'&&!preg_match('/^[0-9]{11}$/D',$id))$errors->add('tosee_company_national_id','شناسه ملی شرکت باید ۱۱ رقم باشد.');
        if($type==='legal')foreach(['billing_company'=>'نام شرکت','billing_tosee_company_national_id'=>'شناسه ملی شرکت'] as $key=>$label)if(trim((string)($data[$key]??''))==='')$errors->add('tosee_'.$key,'برای خریدار حقوقی، '.$label.' را وارد کنید.');
    }

    static function save_checkout_profile($order,$data) {
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return;
        $data=is_array($data)?$data:[];$type=sanitize_key((string)($data['billing_tosee_customer_type']??self::posted('billing_tosee_customer_type','individual')));$type=in_array($type,['individual','legal'],true)?$type:'individual';$order->update_meta_data('_tosee_customer_type',$type);
        foreach(['national_id','company_national_id','economic_code','registration_number'] as $key){if(($type==='legal'&&$key==='national_id')||($type==='individual'&&$key!=='national_id'))continue;$value=Tosee_SMS_Core::digits((string)($data['billing_tosee_'.$key]??self::posted('billing_tosee_'.$key)));if($value!=='')$order->update_meta_data('_tosee_'.$key,mb_substr(preg_replace('/[^0-9]/','',$value),0,20));}
        self::snapshot_company_address($order,$type);
        if($order->get_user_id())self::save_order_profile_to_user($order->get_user_id(),$type,$data);
    }
    static function save_order_profile_to_user($user_id,$type,$data=[]){update_user_meta($user_id,'tosee_customer_type',$type);foreach(['national_id','company_national_id','economic_code','registration_number'] as $key){$value=Tosee_SMS_Core::digits((string)($data['billing_tosee_'.$key]??self::posted('billing_tosee_'.$key)));if($value!=='')update_user_meta($user_id,'tosee_'.$key,preg_replace('/[^0-9]/','',$value));}$company=sanitize_text_field((string)($data['billing_company']??self::posted('billing_company')));if($company!==''){update_user_meta($user_id,'tosee_company',$company);update_user_meta($user_id,'billing_company',$company);}}

    static function admin_billing_details($order) {
        $type=$order->get_meta('_tosee_customer_type');$iban=$order->get_user_id()?Tosee_SMS_Core::unseal(get_user_meta($order->get_user_id(),'tosee_bank_iban_sealed',true)):'';if(!$type&&!$iban)return;if($type)echo '<p><strong>نوع خریدار:</strong> '.($type==='legal'?'حقوقی':'حقیقی').'</p>';
        foreach(['national_id'=>'کد ملی','company_national_id'=>'شناسه ملی شرکت','economic_code'=>'کد اقتصادی','registration_number'=>'شماره ثبت'] as $key=>$label){$v=$order->get_meta('_tosee_'.$key);if($v)echo '<p><strong>'.esc_html($label).':</strong> '.esc_html($v).'</p>';}
        $address=$order->get_meta('_'.self::COMPANY_ADDRESS);
        if($type==='legal'&&is_array($address)&&$address)echo '<p><strong>نشانی صورتحساب شرکت:</strong> '.esc_html(self::company_address_display($address)).'<br><strong>کد پستی شرکت:</strong> '.esc_html($address['postcode']).'</p>';
        if($iban)echo '<p><strong>شبای رمزگشایی‌شده برای بازپرداخت:</strong> <code dir="ltr">'.esc_html($iban).'</code></p>';
    }

    static function current_statuses(){return array_values(array_diff(array_map(fn($s)=>preg_replace('/^wc-/','',$s),array_keys(wc_get_order_statuses())),['completed','refunded','cancelled','failed','checkout-draft']));}

    static function order_filters() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if(!is_user_logged_in())return;$uid=get_current_user_id();$groups=['current'=>['label'=>'جاری','statuses'=>['pending','on-hold','processing']],'completed'=>['label'=>'تکمیل‌شده','statuses'=>['completed']],'refunded'=>['label'=>'مرجوع‌شده','statuses'=>['refunded']],'cancelled'=>['label'=>'لغوشده','statuses'=>['cancelled','failed']]];$groups['current']['statuses']=self::current_statuses();$active=sanitize_key(wp_unslash($_GET['tosee_order_status']??'current'));if(!isset($groups[$active]))$active='current';
        echo '<nav class="tsa-order-filters" aria-label="دسته‌بندی سفارش‌ها">';foreach($groups as $key=>$g){$result=wc_get_orders(['customer_id'=>$uid,'status'=>$g['statuses'],'limit'=>1,'paginate'=>true,'return'=>'ids']);$count=is_object($result)?(int)$result->total:0;$url=add_query_arg('tosee_order_status',$key,wc_get_account_endpoint_url('orders'));echo '<a href="'.esc_url($url).'" '.($active===$key?'aria-current="page"':'').'>'.esc_html($g['label']).' <span>'.(int)$count.'</span></a>'; }echo '</nav>';
    }
    static function filter_orders($args) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $filter=sanitize_key(wp_unslash($_GET['tosee_order_status']??'current'));$map=['current'=>['pending','on-hold','processing'],'completed'=>['completed'],'refunded'=>['refunded'],'cancelled'=>['cancelled','failed']];$map['current']=self::current_statuses();$args['status']=$map[$filter]??$map['current'];return $args;
    }
    static function order_review_links($order) {
        if(!$order instanceof WC_Order||(int)$order->get_customer_id()!==get_current_user_id())return;$uid=get_current_user_id();$cfg=Tosee_SMS_Account::settings()['experience'];
        $show_invoice=class_exists('Tosee_SMS_Invoices',false)&&Tosee_SMS_Invoices::enabled()&&$order->is_paid();
        echo '<section class="tsa-order-review"><h3>'.($show_invoice?'پیگیری، فاکتور و دیدگاه سفارش':'پیگیری و دیدگاه سفارش').'</h3><p>ثبت سفارش: '.esc_html($order->get_date_created()?Tosee_SMS_Calendar::display('Y/m/d H:i',$order->get_date_created()->getTimestamp()):'—').' · وضعیت: '.esc_html(wc_get_order_status_name($order->get_status())).'</p>';
        if($order->get_status()==='completed')echo ' <a class="button" href="'.esc_url(wp_nonce_url(add_query_arg('order_again',$order->get_id(),wc_get_cart_url()),'woocommerce-order_again')).'">خرید دوبارهٔ کالاها</a>';
        if($show_invoice){$invoice=apply_filters('tosee_sms_official_invoice_url','',$order);if($invoice)echo ' <a class="button" href="'.esc_url($invoice).'">دریافت فاکتور رسمی</a>';}
        $history=$order->get_meta('_tosee_status_history');$events=is_array($history)?array_values(array_filter($history,'is_array')):[];
        if($events){echo '<ol class="tsa-order-timeline" aria-label="تاریخچه وضعیت سفارش">';foreach($events as $event)echo '<li><span>'.esc_html($event['title']).'</span><small>'.esc_html(Tosee_SMS_Calendar::display('Y/m/d H:i',(int)$event['created'])).'</small></li>';echo '</ol>';}
        $tracking=apply_filters('tosee_sms_account_order_tracking',[],$order);if(is_array($tracking)&&!empty($tracking['code']))echo '<p class="tsa-tracking-code">کد رهگیری مرسوله: <b dir="ltr">'.esc_html($tracking['code']).'</b>'.(!empty($tracking['url'])?' · <a href="'.esc_url($tracking['url']).'">پیگیری مرسوله</a>':'').'</p>';
        if($order->get_status()==='completed'){
            echo '<h4>ثبت دیدگاه</h4><p>دیدگاه به صفحهٔ محصول ووکامرس می‌رود و وضعیت خرید تأییدشده حفظ می‌شود.</p><div class="tsa-product-reviews">';
            foreach($order->get_items('line_item') as $item){$p=$item->get_product();if(!$p||!$p->get_reviews_allowed())continue;$url=get_permalink($p->get_id()).'#review_form';echo '<a href="'.esc_url($url).'">ثبت دیدگاه برای '.esc_html($p->get_name()).'</a>';}
            echo '</div>';$surveys=self::meta_array($uid,'tosee_sms_order_surveys');if(!empty($cfg['survey'])&&!isset($surveys[$order->get_id()]))self::survey_markup($order);
        }
        $requested=$order->get_meta('_tosee_return_request_at');$completed=$order->get_date_completed();$days=(int)$cfg['return_days'];
        if($requested)echo '<p class="tsa-return-status" role="status">درخواست مرجوعی در تاریخ '.esc_html(Tosee_SMS_Calendar::display('Y/m/d',(int)$requested)).' برای بررسی ثبت شده است.</p>';
        elseif(!empty($cfg['returns'])&&$order->get_status()==='completed'&&$completed&&time()<=($completed->getTimestamp()+$days*DAY_IN_SECONDS)){
            echo '<form class="tsa-return-form" method="post"><label for="tsa-return-reason">درخواست مرجوعی / بررسی سفارش</label><textarea id="tsa-return-reason" name="reason" rows="2" maxlength="500" required placeholder="دلیل درخواست را کوتاه توضیح دهید"></textarea><input type="hidden" name="order_id" value="'.absint($order->get_id()).'">';foreach($order->get_items('line_item') as $item_id=>$item){$available=max(0,(int)$item->get_quantity()+(int)$order->get_qty_refunded_for_item($item_id));if($available)echo '<label>'.esc_html($item->get_name()).'<input type="number" name="return_items['.(int)$item_id.']" min="0" max="'.esc_attr($available).'" value="0"></label>';}wp_nonce_field('tosee_return_'.$order->get_id(),'tosee_return_nonce');echo '<button class="button" name="tosee_account_action" value="request_return">ثبت درخواست مرجوعی</button><small>درخواست تا '.(int)$days.' روز پس از تکمیل سفارش پذیرفته می‌شود. این دکمه بازپرداخت را خودکار انجام نمی‌دهد.</small></form>';
        }
        echo '</section>';
    }

    static function survey_markup($order) {
        $cfg=Tosee_SMS_Account::settings()['experience'];echo '<section class="tsa-survey" data-tsa-survey data-order="'.absint($order->get_id()).'"><h3>'.esc_html($cfg['survey_question']).'</h3><p>از ۰ تا ۱۰، چقدر احتمال دارد ما را به دیگران پیشنهاد کنید؟</p><div class="tsa-scores" role="group" aria-label="امتیاز از صفر تا ده">';
        for($i=10;$i>=0;$i--)echo '<button type="button" data-score="'.esc_attr($i).'" aria-pressed="false">'.esc_attr($i).'</button>';
        echo '</div><label data-reason-wrap hidden>چه چیزی را بهتر کنیم؟<textarea data-reason rows="3" maxlength="1000" placeholder="توضیحتان به ما کمک می‌کند…"></textarea></label><button type="button" class="button tsa-survey-submit" data-survey-submit disabled>ثبت بازخورد</button><p data-survey-status role="status" aria-live="polite"></p></section>';
    }

    static function accessibility(){return;}

    static function handle_account_post() {
        if(!is_user_logged_in()||empty($_POST['tosee_account_action']))return;$action=sanitize_key(self::posted('tosee_account_action'));if($action==='save_accessibility')return;$uid=get_current_user_id();$features=['destroy_other_sessions'=>'security','request_deletion'=>'security','cancel_deletion_request'=>'security'];if(isset($features[$action])&&empty(Tosee_SMS_Account::settings()['experience'][$features[$action]]))return;
        if($action==='destroy_other_sessions'){
            if(!wp_verify_nonce(sanitize_text_field(self::posted('tosee_account_nonce')),'tosee_account_sessions'))return;
            if(class_exists('WP_Session_Tokens'))WP_Session_Tokens::get_instance($uid)->destroy_others(wp_get_session_token());
            wc_add_notice('نشست‌های دیگر حساب بسته شدند.','success');wp_safe_redirect(wp_get_referer()?:wc_get_page_permalink('myaccount'));exit;
        }
        if($action==='request_deletion'||$action==='cancel_deletion_request'){
            if(!wp_verify_nonce(sanitize_text_field(self::posted('tosee_account_nonce')),'tosee_account_delete_request'))return;
            if($action==='request_deletion'){
                if(empty(Tosee_SMS_Account::settings()['experience']['deletion_requests'])||(class_exists('Tosee_SMS_Auth')&&Tosee_SMS_Auth::privileged($uid)))return;
                if(empty($_POST['confirm_deletion_request']))wc_add_notice('برای ثبت درخواست، گزینهٔ تأیید را علامت بزنید.','error');
                elseif(get_user_meta($uid,'tosee_sms_account_deletion_requested_at',true))wc_add_notice('درخواست حذف حساب شما از قبل ثبت شده است.','notice');
                else{update_user_meta($uid,'tosee_sms_account_deletion_requested_at',time());self::notify_deletion_managers($uid);wc_add_notice('درخواست حذف برای بررسی مدیر ثبت شد.','success');}
            }else{delete_user_meta($uid,'tosee_sms_account_deletion_requested_at');wc_add_notice('درخواست حذف حساب لغو شد.','success');}
            wp_safe_redirect(wp_get_referer()?:wc_get_page_permalink('myaccount'));exit;
        }
        if($action==='request_return'){
            if(empty(Tosee_SMS_Account::settings()['experience']['returns']))return;
            $order_id=absint(self::posted('order_id'));$order=wc_get_order($order_id);$nonce=sanitize_text_field(self::posted('tosee_return_nonce'));$reason=mb_substr(sanitize_textarea_field(self::posted('reason')),0,500);$cfg=Tosee_SMS_Account::settings()['experience'];
            if(!wp_verify_nonce($nonce,'tosee_return_'.$order_id)){wc_add_notice('اعتبار فرم تمام شده است؛ صفحه را تازه کنید.','error');}
            elseif(!$order||(int)$order->get_customer_id()!==$uid||$order->get_status()!=='completed'||!$order->get_date_completed()||time()>$order->get_date_completed()->getTimestamp()+absint($cfg['return_days'])*DAY_IN_SECONDS||!$reason){wc_add_notice('این سفارش برای ثبت درخواست مرجوعی واجد شرایط نیست.','error');}
            elseif($order->get_meta('_tosee_return_request_at'))wc_add_notice('برای این سفارش قبلاً درخواست ثبت شده است.','notice');
            else{$items=Tosee_SMS_Account_Orders::validate_items($order,(is_array($_POST['return_items']??null)?map_deep(wp_unslash($_POST['return_items']),'sanitize_text_field'):[]));if(is_wp_error($items)){wc_add_notice($items->get_error_message(),'error');return;}$order->update_meta_data('_tosee_return_items',$items);$order->update_meta_data('_tosee_return_status','requested');$order->update_meta_data('_tosee_return_request_at',time());$order->update_meta_data('_tosee_return_request_reason',$reason);$order->save();$order->add_order_note('درخواست مرجوعی مشتری: '.$reason,false);wc_add_notice('درخواست شما برای بررسی مدیر ثبت شد.','success');self::notify_return_managers($order);}
            wp_safe_redirect(wp_get_referer()?:($order?$order->get_view_order_url():wc_get_page_permalink('myaccount')));exit;
        }
else return;
        wp_safe_redirect(wp_get_referer()?:wc_get_page_permalink('myaccount'));exit;
    }

    static function notify_return_managers($order){$template=Tosee_SMS_Account::account_sms_template('admin_return_request');if(!$template||!class_exists('Tosee_SMS_Notifications')||!Tosee_SMS_Admin::setup_ready())return;$phone_list=Tosee_SMS_Core::admin_phones();$tokens=['token'=>preg_replace('/[^A-Za-z0-9]/','',(string)$order->get_order_number())?:'1','token2'=>preg_replace('/\s+/u','',$order->get_billing_first_name()?:'مشتری'),'token3'=>preg_replace('/[^0-9]/','',(string)$order->get_total())?:'0'];foreach($phone_list as $i=>$phone)self::enqueue_account('return-request:'.$order->get_id().':'.$i,'admin_return_request',$phone,$template,$tokens,0,$order->get_id());}

    static function notify_deletion_managers($user_id){
        $template=Tosee_SMS_Account::account_sms_template('admin_account_deletion');if(!$template||!class_exists('Tosee_SMS_Notifications')||!Tosee_SMS_Admin::setup_ready())return;$user=get_userdata($user_id);if(!$user)return;
        $name=mb_substr(preg_replace('/[\s_]+/u','',$user->display_name?:$user->user_login),0,100)?:'کاربر';$requested=(int)get_user_meta($user_id,'tosee_sms_account_deletion_requested_at',true);
        foreach(Tosee_SMS_Core::admin_phones() as $i=>$phone)self::enqueue_account('account-deletion:'.$user_id.':'.$requested.':'.$i,'admin_account_deletion',$phone,$template,['token'=>$name,'token2'=>(string)$user_id],0,$user_id);
    }

    static function clear_deletion_request(){
        if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);$user_id=absint($_POST['user_id']??0);check_admin_referer('tosee_sms_clear_deletion_'.$user_id);
        if($user_id)delete_user_meta($user_id,'tosee_sms_account_deletion_requested_at');
        Tosee_SMS_Admin::back('درخواست حذف علامت‌گذاری شد. برای حذف یا ناشناس‌سازی حساب، سوابق سفارش و سیاست نگه‌داری فروشگاه را در مدیریت کاربران بررسی کنید.',true);
    }

    static function valid_iban($iban){if(!preg_match('/^IR[0-9]{24}$/D',$iban))return false;$check=substr($iban,4).substr($iban,0,4);$check=str_replace(['I','R'],['18','27'],$check);$remainder=0;foreach(str_split($check) as $digit)$remainder=($remainder*10+(int)$digit)%97;return $remainder===1;}

    static function save_announcement() {
        if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);check_admin_referer('tosee_sms_admin');$title=sanitize_text_field(self::posted('title'));$body=sanitize_textarea_field(self::posted('body'));$target=sanitize_key(self::posted('target','all'));$kind=sanitize_key(self::posted('kind','activity'));$url=esc_url_raw(self::posted('url'),['http','https']);$cta=sanitize_text_field(self::posted('cta'));
        if(!Tosee_SMS_Account::ready())Tosee_SMS_Admin::back('ابتدا ماژول پنل کاربری را فعال و ذخیره کنید.',false);
        if(empty(Tosee_SMS_Account::settings()['experience']['inbox']))Tosee_SMS_Admin::back('برای اعلان‌های مشتری، صندوق اعلان حساب را فعال کنید.',false);
        if(!$title||!$body||!in_array($target,['all','buyers'],true)||!in_array($kind,['activity','orders','discount'],true)){Tosee_SMS_Admin::back('عنوان، متن و مخاطب اعلان را کامل کنید.',false);}
        $id=wp_insert_post(['post_type'=>'tosee_account_notice','post_status'=>'publish','post_title'=>mb_substr($title,0,100),'post_content'=>mb_substr($body,0,1000),'post_author'=>get_current_user_id()],true);if(is_wp_error($id))Tosee_SMS_Admin::back('اعلان ذخیره نشد: '.$id->get_error_message(),false);
        update_post_meta($id,'_tsa_target',$target);update_post_meta($id,'_tsa_kind',$kind);update_post_meta($id,'_tsa_url',$url);update_post_meta($id,'_tsa_image',esc_url_raw(self::posted('image'),['https']));update_post_meta($id,'_tsa_cta',mb_substr($cta?:'مشاهده',0,40));Tosee_SMS_Admin::back('اعلان منتشر شد.',true);
    }

    static function schedule_once($hook,$args,$at){
        if(function_exists('as_schedule_single_action')&&function_exists('as_has_scheduled_action')){if(!as_has_scheduled_action($hook,$args,'tosee-sms'))return as_schedule_single_action($at,$hook,$args,'tosee-sms',true);return true;}
        if(!wp_next_scheduled($hook,$args))return wp_schedule_single_event($at,$hook,$args);return true;
    }
    static function admin_form() {
        if(!current_user_can('manage_options'))return;
        if(empty(Tosee_SMS_Account::settings()['experience']['inbox'])){echo '<section class="tsa-admin-announcement"><h3>اعلان برای کاربران</h3><p>ابتدا گزینهٔ «صندوق اعلان و خوانده‌نشده» را در تنظیمات حساب روشن کنید.</p></section>';return;}
        $posts=get_posts(['post_type'=>'tosee_account_notice','post_status'=>'publish','numberposts'=>10]);echo '<section class="tsa-admin-announcement"><h3>اعلان برای کاربران</h3><p>اعلان در صندوق پیام داخل حساب نشان داده می‌شود؛ پیامک‌های تراکنشی سفارش و درخواست دیدگاه از صف پیامک طوسی می‌روند.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tosee_sms_account_announcement">';wp_nonce_field('tosee_sms_admin');Tosee_SMS_Admin::return_field('announcements');
        echo '<div class="tsa-row"><label for="tsa-ann-title">عنوان</label><input required maxlength="100" id="tsa-ann-title" name="title" type="text"></div><div class="tsa-row"><label for="tsa-ann-body">متن اعلان</label><textarea required maxlength="1000" id="tsa-ann-body" name="body" rows="3"></textarea></div><div class="tsa-row"><label for="tsa-ann-kind">دسته</label><select id="tsa-ann-kind" name="kind"><option value="activity">فعالیت</option><option value="orders">سفارش‌ها</option><option value="discount">تخفیف</option></select></div><div class="tsa-row"><label for="tsa-ann-target">مخاطب</label><select id="tsa-ann-target" name="target"><option value="all">همهٔ کاربران حساب</option><option value="buyers">فقط مشتریانی که سابقهٔ خرید دارند</option></select></div><div class="tsa-row"><label for="tsa-ann-url">لینک دکمه (اختیاری)</label><input id="tsa-ann-url" name="url" type="url"></div><div class="tsa-row"><label for="tsa-ann-cta">متن دکمه</label><input id="tsa-ann-cta" name="cta" type="text" maxlength="40" value="مشاهده"></div><div class="tsa-row"><label for="tsa-ann-image">تصویر اعلان (اختیاری)</label><input id="tsa-ann-image" name="image" type="url" placeholder="پیوند تصویر رسانه"></div><button class="button button-primary">انتشار اعلان</button></form>';
        if($posts){echo '<h4>اعلان‌های اخیر</h4><ul>';foreach($posts as $post){echo '<li>'.esc_html($post->post_title).' · '.esc_html(get_post_meta($post->ID,'_tsa_target',true)==='buyers'?'مشتری خریدار':'همه').' <form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="tosee_sms_account_delete_notice"><input type="hidden" name="notice_id" value="'.(int)$post->ID.'">';wp_nonce_field('tosee_sms_delete_notice_'.$post->ID);Tosee_SMS_Admin::return_field('announcements');echo '<button class="button-link-delete">حذف</button></form></li>'; }echo '</ul>';}
        echo '</section>';
    }

    static function admin_deletion_requests(){
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded admin lookup (limit 50, count_total false) for pending deletion requests.
        $users=get_users(['meta_query'=>[['key'=>'tosee_sms_account_deletion_requested_at','value'=>0,'compare'=>'>','type'=>'NUMERIC']],'number'=>50,'count_total'=>false,'orderby'=>'meta_value_num','order'=>'ASC','fields'=>['ID','user_login','user_email']]);
        echo '<section class="tsa-admin-announcement"><h3>درخواست حذف حساب</h3><p>درخواست به‌تنهایی حساب را حذف نمی‌کند. سوابق مالی و سفارش را بررسی کنید؛ سپس از ابزار مدیریت کاربران، حذف یا ناشناس‌سازی را انجام دهید.</p>';
        if(!$users){echo '<p>درخواستی در انتظار نیست.</p></section>';return;}
        echo '<ul>';foreach($users as $user){$at=(int)get_user_meta($user->ID,'tosee_sms_account_deletion_requested_at',true);echo '<li>'.esc_html($user->user_login).' · شناسه '.(int)$user->ID.' · '.esc_html(Tosee_SMS_Calendar::display('Y/m/d H:i',$at));if($user->user_email)echo ' · '.esc_html($user->user_email);echo ' <form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="tosee_sms_account_clear_deletion"><input type="hidden" name="user_id" value="'.(int)$user->ID.'">';wp_nonce_field('tosee_sms_clear_deletion_'.$user->ID);Tosee_SMS_Admin::return_field('account');echo '<button class="button">علامت‌گذاری به‌عنوان رسیدگی‌شده</button></form></li>'; }echo '</ul></section>';
    }

    static function delete_announcement(){if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.',403);$id=absint($_POST['notice_id']??0);check_admin_referer('tosee_sms_delete_notice_'.$id);if($id&&get_post_type($id)==='tosee_account_notice')wp_delete_post($id,true);Tosee_SMS_Admin::back('اعلان حذف شد.',true);}

    static function admin_survey_summary() {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded admin lookup (limit 50) for recent customer survey responses.
        if(!function_exists('wc_get_orders'))return; $orders=wc_get_orders(['limit'=>50,'orderby'=>'date','order'=>'DESC','return'=>'objects','meta_query'=>[['key'=>'_tosee_sms_customer_survey','compare'=>'EXISTS']]]);$rows=[];foreach($orders as $order){$m=$order->get_meta('_tosee_sms_customer_survey');if($m)$rows[]=['id'=>$order->get_order_number(),'score'=>(int)$m['score'],'date'=>$order->get_date_created()?Tosee_SMS_Calendar::display('Y/m/d',$order->get_date_created()->getTimestamp()):'','reason'=>$m['reason']??''];}
        echo '<section class="tsa-admin-announcement"><h3>بازخورد پس از خرید</h3>';if(!$rows){echo '<p>هنوز بازخوردی ثبت نشده است.</p></section>';return;}$average=array_sum(array_column($rows,'score'))/count($rows);echo '<p>میانگین '.esc_html(number_format_i18n($average,1)).' از ۱۰ · '.count($rows).' پاسخ از آخرین سفارش‌های دارای بازخورد</p><ul>';foreach(array_slice($rows,0,20) as $row)echo '<li>سفارش '.esc_html($row['id']).' · '.(int)$row['score'].' از ۱۰ · '.esc_html($row['reason']).'</li>';echo '</ul></section>';
    }

    static function privacy_exporter($exporters){$exporters['tosee-account']=['exporter_friendly_name'=>'اطلاعات حساب طوسی','callback'=>[__CLASS__,'export_personal_data']];return $exporters;}
    static function privacy_eraser($erasers){$erasers['tosee-account']=['eraser_friendly_name'=>'اطلاعات حساب طوسی','callback'=>[__CLASS__,'erase_personal_data']];return $erasers;}
    static function export_personal_data($email,$page=1){
        $user=get_user_by('email',$email);if(!$user)return ['data'=>[],'done'=>true];$page=max(1,absint($page));$data=[];
        if($page===1){
            foreach(['tosee_customer_type'=>'نوع خریدار','tosee_national_id'=>'کد ملی','tosee_birth_date'=>'تاریخ تولد','tosee_company'=>'نام شرکت','tosee_company_national_id'=>'شناسه ملی شرکت','tosee_economic_code'=>'کد اقتصادی','tosee_registration_number'=>'شماره ثبت'] as $key=>$label){$value=get_user_meta($user->ID,$key,true);if($value)$data[]=['name'=>$label,'value'=>$value];}
            $company_address=self::meta_array($user->ID,self::COMPANY_ADDRESS);
            if($company_address){$data[]=['name'=>'نشانی صورتحساب شرکت','value'=>self::company_address_display($company_address)];$data[]=['name'=>'کد پستی شرکت','value'=>$company_address['postcode']??''];}
            $iban=Tosee_SMS_Core::unseal(get_user_meta($user->ID,'tosee_bank_iban_sealed',true));if($iban)$data[]=['name'=>'شماره شبای ثبت‌شده','value'=>$iban];
            foreach(['tosee_address_book'=>'دفترچه نشانی‌ها','tosee_delivery_needs'=>'نیازهای تحویل'] as $key=>$label){$value=self::meta_array($user->ID,$key);if($value)$data[]=['name'=>$label,'value'=>wp_json_encode($value,JSON_UNESCAPED_UNICODE)];}
            $banks=self::meta_array($user->ID,'tosee_bank_accounts');foreach($banks as $bank){if(!is_array($bank))continue;$value=Tosee_SMS_Core::unseal($bank['sealed']??'');if($value)$data[]=['name'=>'حساب بازپرداخت '.($bank['label']??''),'value'=>$value];}
            $data[]=['name'=>'رضایت پیامک اعلان خدماتی','value'=>get_user_meta($user->ID,'tosee_sms_notice_sms_optin',true)?'فعال':'غیرفعال'];
            $deletion=(int)get_user_meta($user->ID,'tosee_sms_account_deletion_requested_at',true);if($deletion)$data[]=['name'=>'زمان درخواست حذف حساب','value'=>Tosee_SMS_Calendar::display('Y/m/d H:i',$deletion)];
            foreach(['tosee_sms_favorite_products'=>'محصولات علاقه‌مندی','tosee_sms_recent_products'=>'محصولات بازدیدشده'] as $key=>$label){$ids=self::meta_array($user->ID,$key);if($ids)$data[]=['name'=>$label,'value'=>wp_json_encode(array_map('absint',$ids),JSON_UNESCAPED_UNICODE)];}
            $surveys=self::meta_array($user->ID,'tosee_sms_order_surveys');if($surveys)$data[]=['name'=>'بازخوردهای خرید','value'=>wp_json_encode($surveys,JSON_UNESCAPED_UNICODE)];
            $notices=self::meta_array($user->ID,self::NOTICE_META);if($notices){$clean=array_map(fn($n)=>['title'=>$n['title']??'','body'=>$n['body']??'','created'=>$n['created']??0],$notices);$data[]=['name'=>'اعلان‌های حساب','value'=>wp_json_encode($clean,JSON_UNESCAPED_UNICODE)];}
        }
        $orders=function_exists('wc_get_orders')?wc_get_orders(['customer_id'=>$user->ID,'limit'=>100,'page'=>$page,'orderby'=>'date','order'=>'DESC','return'=>'objects']):[];
        foreach($orders as $order){$record=[];foreach(['customer_type'=>'نوع خریدار','national_id'=>'کد ملی','company_national_id'=>'شناسه ملی شرکت','economic_code'=>'کد اقتصادی','registration_number'=>'شماره ثبت','return_request_at'=>'زمان درخواست مرجوعی','return_request_reason'=>'دلیل درخواست مرجوعی'] as $key=>$label){$value=$order->get_meta('_tosee_'.$key);if($value)$record[$label]=$value;}$address=$order->get_meta('_'.self::COMPANY_ADDRESS);if(is_array($address)&&$address){$record['نشانی صورتحساب شرکت']=self::company_address_display($address);$record['کد پستی شرکت']=$address['postcode']??'';}$survey=$order->get_meta('_tosee_sms_customer_survey');if($survey)$record['بازخورد خرید']=$survey;if($record)$data[]=['name'=>'اطلاعات تکمیلی سفارش '.$order->get_order_number(),'value'=>wp_json_encode($record,JSON_UNESCAPED_UNICODE)];}
        $groups=$data?[['group_id'=>'tosee-account','group_label'=>'اطلاعات حساب طوسی','item_id'=>'account-data-'.$page,'data'=>$data]]:[];return ['data'=>$groups,'done'=>count($orders)<100];
    }
    static function erase_personal_data($email,$page=1){
        $user=get_user_by('email',$email);if(!$user)return ['items_removed'=>false,'items_retained'=>false,'messages'=>[],'done'=>true];$page=max(1,absint($page));
        if($page===1)foreach([self::COMPANY_ADDRESS,'tosee_customer_type','tosee_national_id','tosee_birth_date','tosee_company','tosee_company_national_id','tosee_economic_code','tosee_registration_number','tosee_bank_iban_sealed','tosee_bank_accounts','tosee_default_bank','tosee_address_book','tosee_default_address','tosee_delivery_needs','tosee_accessibility_preferences','tosee_sms_notice_sms_optin','tosee_sms_account_deletion_requested_at','tosee_sms_favorite_products','tosee_sms_recent_products',self::NOTICE_META,self::READ_META,'tosee_sms_order_surveys','tosee_sms_review_sent_orders'] as $key)delete_user_meta($user->ID,$key);
        $orders=function_exists('wc_get_orders')?wc_get_orders(['customer_id'=>$user->ID,'limit'=>100,'page'=>$page,'return'=>'objects']):[];foreach($orders as $order){$order->delete_meta_data('_tosee_sms_customer_survey');$order->save();}
        return ['items_removed'=>true,'items_retained'=>true,'messages'=>$page===1?['سوابق مالی سفارش‌ها و اطلاعات لازم برای پیگیری مرجوعی در سفارش ووکامرس باقی مانده‌اند.']:[],'done'=>count($orders)<100];
    }
    static function delete_user_data($id){foreach(['tosee_sms_order_surveys','tosee_sms_review_sent_orders','tosee_sms_notice_sms_optin','tosee_sms_account_deletion_requested_at','tosee_sms_favorite_products','tosee_sms_recent_products',self::NOTICE_META,self::READ_META,'tosee_bank_iban_sealed','tosee_bank_accounts','tosee_default_bank','tosee_address_book','tosee_default_address','tosee_delivery_needs','tosee_accessibility_preferences'] as $key)delete_user_meta($id,$key);}
}
