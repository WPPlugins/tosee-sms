<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Account_Orders {
    static function boot(){
        if(!Tosee_SMS_Account::ready())return;
        add_action('woocommerce_admin_order_data_after_shipping_address',[__CLASS__,'admin']);
        add_action('woocommerce_process_shop_order_meta',[__CLASS__,'save'],40,2);
        add_action('woocommerce_order_details_after_order_table',[__CLASS__,'customer'],25);
    }
    static function return_states(){return ['requested'=>'در انتظار بررسی','approved'=>'تأیید درخواست','rejected'=>'رد درخواست','received'=>'دریافت کالا','closed'=>'پایان رسیدگی'];}
    static function shipment_states(){return ['preparing'=>'در حال آماده‌سازی','shipped'=>'تحویل به شرکت حمل','delivered'=>'تحویل‌شده به مشتری'];}
    static function rows($order){$rows=$order->get_meta('_tosee_shipments');return is_array($rows)?array_filter($rows,'is_array'):[];}
    static function admin($order){
        wp_nonce_field('tosee_account_order_'.$order->get_id(),'tosee_account_order_nonce');
        if($order->get_meta('_tosee_return_request_at')){
            echo '<h3>رسیدگی به مرجوعی</h3><p>'.esc_html($order->get_meta('_tosee_return_request_reason')).'</p>';
            $items=$order->get_meta('_tosee_return_items');if(is_array($items))foreach($items as $id=>$qty){$item=$order->get_item($id);if($item)echo '<p>'.esc_html($item->get_name()).' × '.(int)$qty.'</p>';}
            echo '<select name="tsa_return_status">';foreach(self::return_states() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($order->get_meta('_tosee_return_status')?:'requested',$key,false).'>'.esc_html($label).'</option>';echo '</select><p><label>پاسخ به مشتری<textarea name="tsa_return_reply" rows="3">'.esc_textarea($order->get_meta('_tosee_return_reply')).'</textarea></label></p><p>بازپرداخت مالی از ابزار بازپرداخت خود ووکامرس انجام می‌شود.</p>';
        }
        if(empty(Tosee_SMS_Account::settings()['experience']['shipments']))return;
        echo '<h3>مرسوله‌های سفارش</h3><p>هر ردیف یک مرسوله است. وضعیت تحویل را فقط پس از تأیید تحویل ثبت کنید.</p>';$rows=self::rows($order);$n=min(10,max(2,count($rows)+1));
        for($i=0;$i<$n;$i++){$row=$rows[$i]??[];echo '<details><summary>مرسوله '.(esc_attr($i)+1).'</summary>';
            foreach(['carrier'=>'شرکت حمل','code'=>'کد رهگیری','url'=>'لینک پیگیری','date'=>'تاریخ یا بازهٔ تحویل'] as $key=>$label)echo '<p><label>'.esc_html($label).'<input type="'.($key==='url'?'url':'text').'" name="tsa_shipments['.esc_attr($i).']['.esc_attr($key).']" value="'.esc_attr($row[$key]??'').'"></label></p>';
            echo '<select name="tsa_shipments['.esc_attr($i).'][status]">';foreach(self::shipment_states() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($row['status']??'preparing',$key,false).'>'.esc_html($label).'</option>';echo '</select><p>تعداد هر کالا در این مرسوله:</p>';
            foreach($order->get_items('line_item') as $id=>$item)echo '<p><label>'.esc_html($item->get_name()).'<input type="number" min="0" max="'.(int)$item->get_quantity().'" name="tsa_shipments['.esc_attr($i).'][items]['.(int)$id.']" value="'.(int)($row['items'][$id]??0).'"></label></p>';
            echo '<label><input type="checkbox" name="tsa_shipments['.esc_attr($i).'][remove]" value="1"> حذف مرسوله</label></details>';
        }
        Tosee_SMS_Pattern_Preview::order($order);
    }
    static function validate_items($order,$raw,$subtract_refunds=true){
        if(!is_array($raw))return new WP_Error('items','کالا و تعداد را انتخاب کنید.');$clean=[];
        foreach($raw as $id=>$qty){if(!is_scalar($qty)||!preg_match('/^[0-9]+$/D',(string)$qty))return new WP_Error('quantity','تعداد کالا معتبر نیست.');$qty=(int)$qty;if(!$qty)continue;$item=$order->get_item(absint($id));if(!$item||!$item instanceof WC_Order_Item_Product)return new WP_Error('items','کالای انتخاب‌شده متعلق به سفارش نیست.');$max=(int)$item->get_quantity();if($subtract_refunds)$max+=min(0,(int)$order->get_qty_refunded_for_item($item->get_id()));if($qty>$max)return new WP_Error('quantity','تعداد درخواست بیشتر از تعداد قابل بازگشت است.');$clean[$item->get_id()]=$qty;}
        return $clean?:new WP_Error('items','حداقل یک کالا و تعداد آن را انتخاب کنید.');
    }
    static function save($id,$unused=null){
        if(!current_user_can('edit_shop_order',$id))return;
        if(!wp_verify_nonce(Tosee_SMS_Account_Experience::posted('tosee_account_order_nonce'),'tosee_account_order_'.$id))return;
        $order=wc_get_order($id);if(!$order)return;
        $status=sanitize_key(Tosee_SMS_Account_Experience::posted('tsa_return_status'));$reply=mb_substr(sanitize_textarea_field(Tosee_SMS_Account_Experience::posted('tsa_return_reply')),0,1000);
        if($order->get_meta('_tosee_return_request_at')&&isset(self::return_states()[$status])){
            $old=$order->get_meta('_tosee_return_status')?:'requested';$old_reply=$order->get_meta('_tosee_return_reply');$order->update_meta_data('_tosee_return_status',$status);$order->update_meta_data('_tosee_return_reply',$reply);
            if($status!==$old||$old_reply!==$reply){$text='وضعیت درخواست مرجوعی: '.self::return_states()[$status];$order->add_order_note($text.'؛ '.$reply,false);Tosee_SMS_Account_Experience::notice($order->get_customer_id(),'orders',$text,$reply?:$text,$order->get_view_order_url(),$id);self::sms($order,'account_return_status','return-update:'.$id.':'.hash('sha256',$status.$reply),self::return_states()[$status]);}
        }
        if(!empty(Tosee_SMS_Account::settings()['experience']['shipments'])&&isset($_POST['tsa_shipments'])&&is_array($_POST['tsa_shipments'])){
            $rows=[];$used=[];$valid=true;
            foreach(array_slice(map_deep(wp_unslash($_POST['tsa_shipments']),'sanitize_text_field'),0,10) as $raw){if(!is_array($raw)||!empty($raw['remove']))continue;$row=[];foreach(['carrier','code','date','status'] as $key)$row[$key]=is_scalar($raw[$key]??null)?mb_substr(sanitize_text_field((string)$raw[$key]),0,150):'';
                if(!$row['carrier']&&!$row['code'])continue;$row['url']=is_string($raw['url']??null)?esc_url_raw($raw['url'],['https','http']):'';
                if(!isset(self::shipment_states()[$row['status']]))$row['status']='preparing';$items=self::validate_items($order,$raw['items']??[],false);if(is_wp_error($items)){$valid=false;break;}$row['items']=$items;
                foreach($items as $item_id=>$qty){$used[$item_id]=($used[$item_id]??0)+$qty;if($used[$item_id]>$order->get_item($item_id)->get_quantity())$valid=false;}
                $rows[]=$row;
            }
            if($valid){$old=self::rows($order);if($old!==$rows){$order->update_meta_data('_tosee_shipments',$rows);Tosee_SMS_Account_Experience::notice($order->get_customer_id(),'orders','اطلاعات ارسال سفارش تغییر کرد','جزئیات مرسوله و وضعیت ارسال را در سفارش مشاهده کنید.',$order->get_view_order_url(),$id);self::sms($order,'account_shipment','shipment:'.$id.':'.hash('sha256',wp_json_encode($rows)),'به‌روزرسانی ارسال');}}
            else {if(class_exists('WC_Admin_Meta_Boxes'))WC_Admin_Meta_Boxes::add_error('مرسوله ذخیره نشد: کالا یا تعداد تخصیص‌یافته معتبر نیست.');}
        }
        $order->save();
    }
    static function sms($order,$event,$key,$status){$template=Tosee_SMS_Account::account_sms_template($event);if(!$template||!Tosee_SMS_Admin::setup_ready())return;Tosee_SMS_Account_Experience::enqueue_account($key,$event,$order->get_billing_phone(),$template,['token'=>preg_replace('/[^A-Za-z0-9]/','',(string)$order->get_order_number())?:'1','token20'=>$status],0,$order->get_id());}
    static function customer($order){
        if(!$order instanceof WC_Order||!is_user_logged_in()||(int)$order->get_customer_id()!==get_current_user_id())return;
        if($order->get_meta('_tosee_return_request_at')){$status=$order->get_meta('_tosee_return_status')?:'requested';echo '<section class="tsa-security"><h3>رسیدگی به مرجوعی</h3><p>'.esc_html(self::return_states()[$status]??'در انتظار بررسی').'</p><p>'.esc_html($order->get_meta('_tosee_return_reply')).'</p></section>';}
        if(!empty(Tosee_SMS_Account::settings()['experience']['shipments']))foreach(self::rows($order) as $i=>$row){echo '<section class="tsa-order-review"><h3>'.wp_kses(Tosee_SMS_Account_Icons::render('truck'),Tosee_SMS_Account_Icons::allowed_markup()).'مرسوله '.(esc_attr($i)+1).' · '.esc_html($row['carrier']??'').'</h3><p>'.esc_html(self::shipment_states()[$row['status']]??'').'</p><p>'.esc_html($row['date']??'').'</p><p>کد رهگیری: <bdi>'.esc_html($row['code']??'').'</bdi></p>';if(!empty($row['url']))echo '<a class="button" href="'.esc_url($row['url']).'">پیگیری مرسوله</a>';foreach(($row['items']??[]) as $id=>$qty){$item=$order->get_item($id);if(!$item)continue;$product=$item->get_product();echo '<p>'.($product?wp_kses_post($product->get_image('woocommerce_thumbnail',['style'=>'width:64px;height:64px;object-fit:contain'])):'').' '.esc_html($item->get_name()).' × '.(int)$qty.'</p>';}echo '</section>';}
        $refunds=$order->get_refunds();if($order->get_transaction_id()||$refunds){echo '<details class="tsa-order-review"><summary>اطلاعات تراکنش و بازپرداخت</summary>';if($order->get_transaction_id())echo '<p>شناسهٔ تراکنش: <bdi>'.esc_html($order->get_transaction_id()).'</bdi></p>';foreach($refunds as $refund)echo '<p>'.esc_html(wc_format_datetime($refund->get_date_created())).' · '.wp_kses_post(wc_price($refund->get_amount(),['currency'=>$order->get_currency()])).' · '.esc_html($refund->get_reason()).'</p>';echo '</details>';}
    }
}
