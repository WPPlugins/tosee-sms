<?php
defined('ABSPATH') || exit;
/** Quantity changes use the native WooCommerce cart and validation hooks. */
class Tosee_SMS_Commerce_Cart {
    static function boot(){
        add_action('wc_ajax_tosee_cart_quantity',[__CLASS__,'update']);
        add_filter('woocommerce_cart_item_quantity',function($html,$key,$item){return Tosee_SMS_Commerce::enabled()?self::control($key,$item):$html;},30,3);
        add_filter('woocommerce_widget_cart_item_quantity',function($html,$item,$key){return Tosee_SMS_Commerce::enabled()?$html.self::control($key,$item):$html;},30,3);
        add_action('woocommerce_before_cart',function(){if(Tosee_SMS_Commerce::enabled())echo '<div data-ts-live-cart>';},1);
        add_action('woocommerce_after_cart',function(){if(Tosee_SMS_Commerce::enabled())echo '</div>';},100);
        add_action('wp_enqueue_scripts',function(){if(Tosee_SMS_Commerce::enabled())self::assets();});
    }
    static function assets(){wp_enqueue_style('tosee-live-cart',TOSEE_SMS_URL.'assets/commerce-cart.css',[],TOSEE_SMS_VERSION);wp_enqueue_script('tosee-live-cart',TOSEE_SMS_URL.'assets/commerce-cart.js',['jquery'],TOSEE_SMS_VERSION,true);wp_localize_script('tosee-live-cart','ToseeLiveCart',['url'=>WC_AJAX::get_endpoint('tosee_cart_quantity'),'cart'=>is_cart()]);}
    static function control($key,$item){
        $p=$item['data'];$qty=(int)$item['quantity'];$max=$p->is_sold_individually()?1:$p->get_max_purchase_quantity();
        $trash='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 10v7m4-7v7"/></svg>';
        return '<div class="tsq" data-tsq-key="'.esc_attr($key).'" data-tsq-nonce="'.esc_attr(wp_create_nonce('tosee_cart_quantity')).'"><button type="button" data-tsq-change="-1" aria-label="'.esc_attr($qty===1?'حذف کالا':'کاهش تعداد').'">'.($qty===1?$trash:'−').'</button><input aria-label="تعداد کالا" type="number" name="cart['.esc_attr($key).'][qty]" value="'.$qty.'" min="0" step="1" '.($max>=0?'max="'.esc_attr($max).'"':'').'><button type="button" data-tsq-change="1" aria-label="افزایش تعداد" '.($max>=0&&$qty>=$max?'disabled':'').'>+</button></div>';
    }
    static function update(){
        nocache_headers();if(!Tosee_SMS_Commerce::enabled()||!WC()->cart)Tosee_SMS_Diagnostics::json_error(['message'=>'سبد در دسترس نیست.'],400);
        if(!check_ajax_referer('tosee_cart_quantity','nonce',false))Tosee_SMS_Diagnostics::json_error(['message'=>'اعتبار صفحه تمام شده؛ صفحه را تازه کنید.'],403);
        $key=isset($_POST['key'])&&is_string($_POST['key'])?sanitize_text_field(wp_unslash($_POST['key'])):'';
        $raw=isset($_POST['quantity'])&&is_scalar($_POST['quantity'])?(string)sanitize_text_field(wp_unslash($_POST['quantity'])):'';
        if(!preg_match('/^\d{1,6}$/D',$raw))Tosee_SMS_Diagnostics::json_error(['message'=>'تعداد معتبر وارد کنید.'],400);
        // A session-scoped lock prevents concurrent writes to the same cart.
        $lock='live-cart-'.hash('sha256',(string)WC()->session->get_customer_id());
        if(!Tosee_SMS_Core::lock($lock,20))Tosee_SMS_Diagnostics::json_error(['message'=>'سبد در حال تغییر است؛ دوباره تلاش کنید.'],409);
        $result=null;$error='';
        try{
            $item=WC()->cart->get_cart_item($key);$qty=(int)$raw;
            if(!$item)$error='کالا دیگر در سبد نیست؛ صفحه را تازه کنید.';
            else{
                $p=$item['data'];$max=$p->is_sold_individually()?1:$p->get_max_purchase_quantity();
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
                $valid=apply_filters('woocommerce_update_cart_validation',true,$key,$item,$qty);
                if(!$valid)$error='این تعداد برای کالا مجاز نیست.';
                elseif($qty>0&&($max>=0&&$qty>$max))$error='تعداد بیشتر از سقف مجاز یا موجودی کالا است.';
                elseif($qty>0&&$p->managing_stock()&&!$p->backorders_allowed()&&!$p->has_enough_stock($qty+(WC()->cart->get_cart_item_quantities()[$p->get_stock_managed_by_id()]??$item['quantity'])-$item['quantity']))$error='موجودی برای تعداد درخواستی کافی نیست.';
                elseif($qty>0&&!$p->is_in_stock())$error='این کالا موجود نیست.';
                else{
                    $ok=$qty===0?WC()->cart->remove_cart_item($key):WC()->cart->set_quantity($key,$qty,false);
                    if(!$ok)$error='تغییر سبد انجام نشد.';
                    else{WC()->cart->calculate_totals();WC()->cart->set_session();
                        ob_start();woocommerce_mini_cart();$mini=ob_get_clean();
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
                        $fragments=apply_filters('woocommerce_add_to_cart_fragments',['div.widget_shopping_cart_content'=>'<div class="widget_shopping_cart_content">'.$mini.'</div>']);
                        $result=['fragments'=>$fragments,'cart_hash'=>WC()->cart->get_cart_hash()];
                        if(!empty($_POST['full']))$result['cart_html']=do_shortcode('[woocommerce_cart]');
                    }
                }
            }
        }finally{Tosee_SMS_Core::unlock($lock);}
        if($error){$messages=wc_get_notices('error');if($messages){$error=wp_strip_all_tags(implode(' ',array_column($messages,'notice')));wc_clear_notices();}Tosee_SMS_Diagnostics::json_error(['message'=>$error],400);}
        wp_send_json_success($result);
    }
}
Tosee_SMS_Commerce_Cart::boot();
