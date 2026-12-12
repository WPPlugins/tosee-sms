<?php
defined('ABSPATH') || exit;
/** One address book shared by account and checkout; order addresses remain snapshots. */
class Tosee_SMS_Commerce_Addresses {
    static function boot(){
        add_action('wp_ajax_tosee_commerce_address',[__CLASS__,'endpoint']);
        add_action('woocommerce_checkout_update_order_review',[__CLASS__,'draft']);
        add_filter('woocommerce_checkout_get_value',[__CLASS__,'value'],20,2);
        add_action('woocommerce_checkout_create_order',[__CLASS__,'snapshot'],45,2);
        add_action('woocommerce_checkout_order_processed',[__CLASS__,'completed'],45,3);
        add_filter('woocommerce_checkout_fields',[__CLASS__,'fields'],40);
        add_filter('woocommerce_checkout_posted_data',[__CLASS__,'billing_from_delivery'],20);
        add_action('woocommerce_before_checkout_billing_form',[__CLASS__,'billing_choice'],9);
        add_filter('woocommerce_ship_to_different_address_checked',[__CLASS__,'different']);
    }
    static function active(){return Tosee_SMS_Commerce::enabled();}
    static function rows($uid){
        $rows=get_user_meta($uid,'tosee_address_book',true);$rows=is_array($rows)?array_filter($rows,'is_array'):[];
        // Repair address books saved by earlier releases without a default selection.
        if($uid&&$rows&&!isset($rows[get_user_meta($uid,'tosee_default_address',true)])){
            foreach($rows as $id=>$a)if(Tosee_SMS_Account_Records::address_valid($a)===true){update_user_meta($uid,'tosee_default_address',$id);self::sync($uid,$a);self::book_changed($uid);break;}
        }
        if(!$uid||$rows||get_user_meta($uid,'tosee_addresses_imported',true))return $rows;
        update_user_meta($uid,'tosee_addresses_imported',1);
        $c=new WC_Customer($uid);$type=$c->get_shipping_address_1()?'shipping':'billing';$a=['label'=>'نشانی قبلی','building'=>'','unit'=>''];
        foreach(['first_name','last_name','country','state','city','address_1','address_2','postcode'] as $key){$method='get_'.$type.'_'.$key;$a[$key]=$c->$method();}
        $a['phone']=$type==='shipping'&&is_callable([$c,'get_shipping_phone'])?$c->get_shipping_phone():'';
        if(!$a['phone'])$a['phone']=$c->get_billing_phone();
        if(Tosee_SMS_Account_Records::address_valid($a)===true){$id=wp_generate_uuid4();$rows[$id]=$a;update_user_meta($uid,'tosee_address_book',$rows);update_user_meta($uid,'tosee_default_address',$id);}
        return $rows;
    }
    static function sync($uid,$a){
        $c=new WC_Customer($uid);foreach(['first_name','last_name','country','state','city','address_1','address_2','postcode','phone'] as $key){$method='set_shipping_'.$key;if(is_callable([$c,$method]))$c->$method($key==='address_2'?Tosee_SMS_Account_Records::line2($a):($a[$key]??''));}$c->save();
    }
    static function clean($raw){
        $a=[];foreach(Tosee_SMS_Account_Records::address_fields() as $key=>$label)$a[$key]=mb_substr(sanitize_text_field(is_scalar($raw[$key]??null)?(string)$raw[$key]:''),0,250);
        $a['country']=strtoupper($a['country']);foreach(['phone','postcode'] as $key)$a[$key]=Tosee_SMS_Core::digits($a[$key]);
        $valid=Tosee_SMS_Account_Records::address_valid($a);if(is_wp_error($valid))return $valid;
        $geo=Tosee_SMS_Address_UI::coordinates($raw['latitude']??'',$raw['longitude']??'');return is_wp_error($geo)?$geo:array_merge($a,$geo);
    }
    static function public_rows($rows){foreach($rows as &$a)$a['address_2']=Tosee_SMS_Account_Records::line2($a);unset($a);return $rows;}
    static function endpoint(){
        if(!self::active()||!is_user_logged_in())Tosee_SMS_Diagnostics::json_error(['message'=>'لطفاً وارد حساب شوید.'],403);
        check_ajax_referer('tosee_account_records','tosee_account_record_nonce');$uid=get_current_user_id();
        if(!Tosee_SMS_Core::lock('account-records-'.$uid,30))Tosee_SMS_Diagnostics::json_error(['message'=>'درخواست قبلی در حال ثبت است.'],409);
        $result=null;$error=null;
        try{
            $raw=[];foreach(array_merge(array_keys(Tosee_SMS_Account_Records::address_fields()),['latitude','longitude']) as $key)$raw[$key]=Tosee_SMS_Account_Experience::posted('tsa_'.$key);
            $a=self::clean($raw);if(is_wp_error($a))$error=$a;else{
                $rows=self::rows($uid);$id=sanitize_key(Tosee_SMS_Account_Experience::posted('record_id'));
                if($id&&!isset($rows[$id]))$error=new WP_Error('missing','نشانی پیدا نشد.');
                elseif(!$id&&count($rows)>=20&&Tosee_SMS_Account_Experience::posted('save_book')==='1')$error=new WP_Error('limit','حداکثر ۲۰ نشانی قابل ذخیره است.');
                else{
                    if(Tosee_SMS_Account_Experience::posted('save_book')==='1'){
                        $id=$id?:wp_generate_uuid4();$rows[$id]=$a;update_user_meta($uid,'tosee_address_book',$rows);
                        if(!get_user_meta($uid,'tosee_default_address',true))update_user_meta($uid,'tosee_default_address',$id);
                        if(get_user_meta($uid,'tosee_default_address',true)===$id)self::sync($uid,$a);
                    }else $id='';
                    if(WC()->session)WC()->session->set('tosee_checkout_location',['uid'=>$uid,'address'=>$a]);
                    $result=['id'=>$id,'address'=>self::public_rows([$a])[0],'rows'=>self::public_rows($rows),'rawRows'=>$rows];
                }
            }
        }finally{Tosee_SMS_Core::unlock('account-records-'.$uid);}
        if($error)Tosee_SMS_Diagnostics::json_error(['message'=>$error->get_error_message()],400);wp_send_json_success($result);
    }
    static function draft($encoded){
        if(!self::active()||!WC()->session)return;$data=[];parse_str($encoded,$data);$clean=[];
        foreach(['billing','shipping'] as $type)foreach(['first_name','last_name','company','country','state','city','address_1','address_2','postcode','phone','email'] as $key){$k=$type.'_'.$key;if(isset($data[$k])&&is_scalar($data[$k]))$clean[$k]=sanitize_text_field($data[$k]);}
        foreach(['tosee_address_id','ship_to_different_address','tosee_save_checkout_address'] as $key)$clean[$key]=is_scalar($data[$key]??null)?sanitize_text_field($data[$key]):'';
        if(WC()->cart&&!WC()->cart->needs_shipping()){foreach(array_keys($clean) as $key)if(strpos($key,'shipping_')===0||in_array($key,['tosee_address_id','ship_to_different_address','tosee_save_checkout_address'],true))unset($clean[$key]);}
        if(WC()->cart&&WC()->cart->needs_shipping())$clean['tosee_billing_same_delivery']='1';
        WC()->session->set('tosee_checkout_draft',['uid'=>get_current_user_id(),'fields'=>$clean]);
    }
    static function value($value,$key){
        if(!self::active()||!WC()->session)return $value;
        if(is_user_logged_in())self::rows(get_current_user_id());
        $draft=WC()->session->get('tosee_checkout_draft',[]);
        if(isset($draft['uid'])&&(int)$draft['uid']===get_current_user_id()&&array_key_exists($key,$draft['fields']??[]))return $draft['fields'][$key];
        if($value!==null||!is_user_logged_in())return $value;
        $rows=self::rows(get_current_user_id());$id=$draft['fields']['tosee_address_id']??get_user_meta(get_current_user_id(),'tosee_default_address',true);$a=$rows[$id]??[];
        if(!$a)return $value;
        if(strpos($key,'shipping_')===0){$k=substr($key,9);return $k==='address_2'?Tosee_SMS_Account_Records::line2($a):($a[$k]??$value);}
        if(strpos($key,'billing_')===0){$k=substr($key,8);$getter='get_billing_'.$k;
            if(in_array($k,['first_name','last_name','phone','country','state','city','address_1','address_2','postcode'],true)&&is_callable([WC()->customer,$getter])&&!WC()->customer->$getter())return $k==='address_2'?Tosee_SMS_Account_Records::line2($a):($a[$k]??$value);
        }
        return $value;
    }
    static function billing_choice(){
        if(!self::active()||!WC()->cart||!WC()->cart->needs_shipping())return;
        echo '<input type="hidden" name="tosee_billing_same_delivery" value="1"><p class="tsc-single-address-note">نشانی انتخاب‌شده برای همین سفارش و صورتحساب آن استفاده می‌شود.</p>';
    }

    static function billing_from_delivery($data){
        if(!self::active()||!WC()->cart||!WC()->cart->needs_shipping())return $data;
        // Do not trust the native checkbox or a second submitted billing destination.
        if(WC()->cart->needs_shipping_address()){
            $data['ship_to_different_address']=true;
            foreach(['country','state','city','address_1','address_2','postcode'] as $key)$data['billing_'.$key]=$data['shipping_'.$key]??'';
        }
        return $data;
    }

    static function book_changed($uid){
        if(!WC()->session)return;$draft=WC()->session->get('tosee_checkout_draft',[]);if((int)($draft['uid']??-1)!==$uid)return;
        $fields=$draft['fields']??[];foreach(array_keys($fields) as $key)if(strpos($key,'shipping_')===0||in_array($key,['tosee_address_id','ship_to_different_address'],true)||(!empty($fields['tosee_billing_same_delivery'])&&in_array($key,['billing_country','billing_state','billing_city','billing_address_1','billing_address_2','billing_postcode'],true)))unset($draft['fields'][$key]);
        WC()->session->set('tosee_checkout_draft',$draft);WC()->session->__unset('tosee_checkout_location');
    }

    static function different($checked){return self::active()&&WC()->cart&&WC()->cart->needs_shipping()?true:$checked;}

    static function fields($fields){
        if(self::active()&&WC()->cart&&WC()->cart->needs_shipping()&&!Tosee_Delivery_Checkout::pickup_only())foreach(['country','state','city','address_1','address_2','postcode'] as $key){$name='billing_'.$key;if(isset($fields['billing'][$name])){$fields['billing'][$name]['type']='hidden';$fields['billing'][$name]['required']=false;$fields['billing'][$name]['validate']=[];}}
        // Checkout may already supply an optional phone. Keep its presentation
        // and validation rules while enforcing the delivery contact requirement.
        if (self::active() && WC()->cart && WC()->cart->needs_shipping() && !Tosee_Delivery_Checkout::pickup_only()) {
            $phone = $fields['shipping']['shipping_phone'] ?? [];
            $phone += ['type'=>'tel','label'=>'شماره تماس گیرنده','class'=>['form-row-wide'],'priority'=>95];
            $phone['required'] = true;
            $phone['validate'] = array_values(array_unique(array_merge((array) ($phone['validate'] ?? []), ['phone'])));
            $fields['shipping']['shipping_phone'] = $phone;
        }
        return $fields;
    }
    static function matches($order,$a){
        $type=$order->get_shipping_address_1()?'shipping':'billing';foreach(['country','state','city','address_1','address_2','postcode'] as $key){$method='get_'.$type.'_'.$key;$expected=$key==='address_2'?Tosee_SMS_Account_Records::line2($a):($a[$key]??'');if(trim((string)$order->$method())!==trim((string)$expected))return false;}return true;
    }
    static function snapshot($order,$data){
        if(!self::active())return;
        if(WC()->cart&&!WC()->cart->needs_shipping())return;
        if(!empty($data['shipping_phone'])&&is_callable([$order,'set_shipping_phone']))$order->set_shipping_phone($data['shipping_phone']);
        $uid=(int)$order->get_customer_id();if(!$uid||$uid!==get_current_user_id())return;
        $rows=self::rows($uid);$id=Tosee_SMS_Account_Experience::posted('tosee_address_id');$a=$rows[$id]??null;
        if(!$a&&WC()->session){$temp=WC()->session->get('tosee_checkout_location',[]);if(($temp['uid']??0)===$uid)$a=$temp['address']??null;}
        if($a&&self::matches($order,$a)){
            if(isset($rows[$id]))$order->update_meta_data('_tosee_address_id',$id);
            $geo=Tosee_SMS_Address_UI::coordinates($a['latitude']??'',$a['longitude']??'');if(!is_wp_error($geo)&&$geo)$order->update_meta_data('_tosee_delivery_location',$geo);
        }
    }
    static function completed($order_id,$data,$order){
        if(!self::active())return;$uid=(int)$order->get_customer_id();
        if($uid&&$uid===get_current_user_id()&&Tosee_SMS_Account_Experience::posted('tosee_save_checkout_address')==='1'&&WC()->cart&&WC()->cart->needs_shipping()){
            $type=$order->get_shipping_address_1()?'shipping':'billing';$a=['label'=>'نشانی سفارش '.$order->get_order_number(),'building'=>'','unit'=>''];
            foreach(['first_name','last_name','country','state','city','address_1','address_2','postcode','phone'] as $key){$method='get_'.$type.'_'.$key;$a[$key]=is_callable([$order,$method])?$order->$method():'';}
            if(!$a['phone'])$a['phone']=$order->get_billing_phone();$a=self::clean($a);
            if(!is_wp_error($a)&&Tosee_SMS_Core::lock('account-records-'.$uid,30)){try{$rows=self::rows($uid);$exists=false;foreach($rows as $row)if(self::matches($order,$row)&&($row['phone']??'')===$a['phone'])$exists=true;
                if(!$exists&&count($rows)<20){$rows[wp_generate_uuid4()]=$a;update_user_meta($uid,'tosee_address_book',$rows);}
            }finally{Tosee_SMS_Core::unlock('account-records-'.$uid);}}
        }
        if(WC()->session){WC()->session->__unset('tosee_checkout_draft');WC()->session->__unset('tosee_checkout_location');}
    }
}
