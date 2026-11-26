<?php
defined('ABSPATH') || exit;

/** Presentation only. The gateway and WooCommerce own verification and order status. */
final class Tosee_SMS_Payment_Result {
    private const SLOT = 'tosee_sms_payment_attempt';
    private const METHODS = ['wc_zpal', 'wcdigipay'];
    private static $zarin_failure_id=0;
    public static function boot(){
        add_action('WC_ZPal_Return_from_Gateway_Failed',function($id){self::$zarin_failure_id=absint($id);});
        add_filter('woocommerce_payment_successful_result',[__CLASS__,'remember'],20,2);
        add_filter('wp_redirect',[__CLASS__,'redirect'],90);
        add_filter('template_include',[__CLASS__,'page'],99);
        add_filter('wc_get_template',[__CLASS__,'receipt'],20,3);
        add_action('wp_enqueue_scripts',function(){
            if(is_checkout() && Tosee_SMS_Commerce::styled())wp_enqueue_style('tosee-payment-result',TOSEE_SMS_URL.'assets/payment-result.css',[],TOSEE_SMS_VERSION);
        });
    }
    public static function remember($result,$id){
        if(!Tosee_SMS_Commerce::styled() || !WC()->session || empty($result['redirect']))return $result;
        $order=wc_get_order($id);
        if($order && in_array(strtolower($order->get_payment_method()),self::METHODS,true)){
            WC()->session->set(self::SLOT,['id'=>$order->get_id(),'key'=>$order->get_order_key(),'until'=>time()+2*HOUR_IN_SECONDS,'token'=>wp_generate_uuid4()]);
        }
        return $result;
    }
    private static function attempt(){
        $a=WC()->session ? WC()->session->get(self::SLOT) : null;
        if(!is_array($a) || ($a['until']??0)<time())return [];
        $o=wc_get_order($a['id']);
        if(!$o || !hash_equals($o->get_order_key(),$a['key']) || (int)$o->get_customer_id()!==get_current_user_id())return [];
        return [$a,$o];
    }
    public static function redirect($url){
        if(!is_string($url) || !(doing_action('woocommerce_api_wc_zpal') || doing_action('woocommerce_api_wcdigipay')) || !Tosee_SMS_Commerce::styled())return $url;
        if(untrailingslashit($url)!==untrailingslashit(wc_get_checkout_url()))return $url;
        $pair=self::attempt();if(!$pair)return $url;
        [$a,$o]=$pair;$method=strtolower($o->get_payment_method());
        // Read-only gateway callback; the local attempt is bound to the WC session, owner and key.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $id=isset($_GET['wc_order']) && is_scalar($_GET['wc_order']) ? absint($_GET['wc_order']) : 0;
        if(!$id || $id!==(int)$o->get_id() || !in_array($method,self::METHODS,true) || !doing_action('woocommerce_api_'.$method) || $o->is_paid())return $url;
        // A negative ZarinPal return is a cancelled attempt, not a cancelled order.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $a['cancel']=$method==='wc_zpal' && self::$zarin_failure_id===$id && isset($_GET['Status']) && 'NOK'===$_GET['Status'];
        $a['returned']=true;WC()->session->set(self::SLOT,$a);
        return add_query_arg('tosee_payment_result',$a['token'],$url);
    }
    public static function page($template){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result; token alone cannot authorize an order.
        $token=isset($_GET['tosee_payment_result']) && is_string($_GET['tosee_payment_result']) ? sanitize_text_field(wp_unslash($_GET['tosee_payment_result'])) : '';
        if(!$token || !is_checkout() || is_wc_endpoint_url() || !Tosee_SMS_Commerce::styled())return $template;
        $pair=self::attempt();if(!$pair || empty($pair[0]['returned']) || !hash_equals($pair[0]['token'],$token))return $template;
        nocache_headers();self::$current=$pair;
        return TOSEE_SMS_DIR.'templates/payment-result-page.php';
    }
    private static $current=[];
    public static function render_page(){
        if(self::$current)self::card(self::$current[1],!empty(self::$current[0]['cancel']));
    }
    public static function receipt($file,$name,$args){
        if($name==='checkout/thankyou.php' && Tosee_SMS_Commerce::styled() && !empty($args['order']) && $args['order']->has_status(['failed','cancelled']))return TOSEE_SMS_DIR.'templates/payment-result-receipt.php';
        return $file;
    }
    public static function card($order,$cancel=false){
        $paid=$order->is_paid();$failed=$order->has_status('failed');$closed=$order->has_status('cancelled');
        $retry=!$paid && ($failed || $cancel) && !$closed && $order->needs_payment();
        $unknown=!$paid && !$failed && !$closed && !$cancel;
        $title=$paid?'پرداخت شما تأیید شد':($closed?'سفارش شما لغو شده است':($cancel?'از پرداخت انصراف دادید':($failed?'پرداخت شما ناموفق بود':'نتیجهٔ پرداخت هنوز مشخص نیست')));
        $info=$unknown?'اگر مبلغی کسر شده، تا مشخص شدن وضعیت این سفارش دوباره پرداخت نکنید.':'';
        $number=strtr((string)$order->get_order_number(),array_combine(str_split('0123456789'),preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY)));
        ?>
        <section dir="rtl" class="tsp-result" aria-label="نتیجه پرداخت">
            <div><h2><?php echo esc_html($title); ?></h2><p>شماره سفارش <bdi><?php echo esc_html($number); ?></bdi></p>
            <?php if($info): ?><p><?php echo esc_html($info); ?></p><?php endif; ?>
            <div class="tsp-actions">
            <?php if($retry): $pay=$order->get_checkout_payment_url(); $direct=in_array(strtolower($order->get_payment_method()),self::METHODS,true); ?>
                <a class="tsp-primary" href="<?php echo esc_url($pay); ?>">پرداخت دوباره</a>
                <?php if($direct): ?><a href="<?php echo esc_url($pay.'#payment'); ?>">تغییر روش پرداخت</a><?php endif; ?>
            <?php elseif(is_user_logged_in()): ?><a href="<?php echo esc_url($order->get_view_order_url()); ?>">مشاهده سفارش</a><?php endif; ?>
            </div></div>
            <span class="tsp-bag" aria-hidden="true"><i></i><b><?php echo esc_html($paid?'✓':($unknown?'…':'×')); ?></b></span>
        </section><?php
    }
}
