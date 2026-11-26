<?php
defined('ABSPATH') || exit;
/** Customer-owned address book and encrypted refund bank records. */
class Tosee_SMS_Account_Records {
    static function boot(){
        if(!Tosee_SMS_Account::ready()&&!(class_exists('Tosee_SMS_Commerce')&&Tosee_SMS_Commerce::enabled()))return;
        require_once TOSEE_SMS_DIR.'modules/woocommerce/account-address-ui.php';Tosee_SMS_Address_UI::boot();
        add_action('wp_loaded',[__CLASS__,'handle'],25);
        add_action('woocommerce_after_account_addresses',[__CLASS__,'addresses']);
        add_action('woocommerce_before_checkout_billing_form',[__CLASS__,'checkout_picker']);
        add_action('woocommerce_checkout_create_order',[__CLASS__,'delivery_snapshot'],30);
        add_action('woocommerce_store_api_checkout_update_order_from_request',[__CLASS__,'delivery_snapshot'],35);
        add_action('woocommerce_admin_order_data_after_shipping_address',[__CLASS__,'delivery_admin']);
    }
    static function delivery_snapshot($order){if(!$order->get_customer_id())return;$needs=get_user_meta($order->get_customer_id(),'tosee_delivery_needs',true);if(is_array($needs))$order->update_meta_data('_tosee_delivery_needs',array_values(array_intersect(['wheelchair','visual','hearing'],$needs)));}
    static function delivery_admin($order){$needs=$order->get_meta('_tosee_delivery_needs');if(!is_array($needs)||!$needs)return;echo '<h3>هماهنگی تحویل</h3>';foreach(['wheelchair'=>'استفاده از ویلچر','visual'=>'نیاز به راهنمایی دیداری','hearing'=>'ترجیح پیام متنی برای هماهنگی'] as $key=>$label)if(in_array($key,$needs,true))echo '<p>'.esc_html($label).'</p>';}
    static function records($key){if($key==='tosee_address_book'&&class_exists('Tosee_SMS_Commerce_Addresses'))return Tosee_SMS_Commerce_Addresses::rows(get_current_user_id());$v=get_user_meta(get_current_user_id(),$key,true);return is_array($v)?array_filter($v,'is_array'):[];}
    static function address_fields(){return ['label'=>'عنوان نشانی','first_name'=>'نام گیرنده','last_name'=>'نام خانوادگی گیرنده','phone'=>'شماره تماس گیرنده','country'=>'کد کشور (مانند IR)','state'=>'کد استان','city'=>'شهر','address_1'=>'نشانی','address_2'=>'پلاک، طبقه و واحد','postcode'=>'کد پستی','building'=>'پلاک','unit'=>'واحد'];}
    static function line2($a){return implode('، ',array_filter([$a['address_2']??'',!empty($a['building'])?'پلاک '.$a['building']:'',!empty($a['unit'])?'واحد '.$a['unit']:'']));}
    static function address_valid($a){
        foreach(['label','first_name','last_name','country','city','address_1','postcode','phone'] as $key)if(empty($a[$key]))return new WP_Error('address_required','همهٔ مشخصات ضروری نشانی را وارد کنید.');
        $countries=WC()->countries->get_shipping_countries();if(!isset($countries[$a['country']]))return new WP_Error('country','کشور انتخاب‌شده در محدودهٔ ارسال فروشگاه نیست.');
        $states=WC()->countries->get_states($a['country']);if(is_array($states)&&$states&&!isset($states[$a['state']]))return new WP_Error('state','استان را انتخاب کنید.');
        if($a['country']==='IR'&&!preg_match('/^[0-9]{10}$/D',$a['postcode']))return new WP_Error('postcode','کد پستی ایران باید ۱۰ رقم باشد.');
        if(!WC_Validation::is_postcode($a['postcode'],$a['country']))return new WP_Error('postcode','کد پستی معتبر نیست.');
        if(!WC_Validation::is_phone($a['phone']))return new WP_Error('phone','شماره تماس معتبر نیست.');
        return true;
    }
    static function handle(){
        if(function_exists('wp_doing_ajax')&&wp_doing_ajax())return;
        if(!is_user_logged_in()||empty($_POST['tsa_record_action']))return;
        $action=Tosee_SMS_Account_Experience::posted('tsa_record_action');
        if(!wp_verify_nonce(Tosee_SMS_Account_Experience::posted('tosee_account_record_nonce'),'tosee_account_records')){wc_add_notice('اعتبار فرم تمام شده است؛ صفحه را تازه کنید.','error');return;}
        $uid=get_current_user_id();$id=sanitize_key(Tosee_SMS_Account_Experience::posted('record_id'));
        if(!Tosee_SMS_Core::lock('account-records-'.$uid,30)){wc_add_notice('درخواست قبلی در حال ثبت است.','error');return;}
        try {
            if(in_array($action,['save_address','delete_address','default_address'],true)){
                $rows=self::records('tosee_address_book');
                if($action==='save_address'){
                    if($id&&!isset($rows[$id])){wc_add_notice('نشانی پیدا نشد.','error');return;}
                    if(!$id&&count($rows)>=20){wc_add_notice('حداکثر ۲۰ نشانی قابل ذخیره است.','error');return;}
                    $record=[];foreach(self::address_fields() as $key=>$label)$record[$key]=mb_substr(sanitize_text_field(Tosee_SMS_Account_Experience::posted('tsa_'.$key)),0,250);
                    $record['country']=strtoupper($record['country']);$record['phone']=Tosee_SMS_Core::digits($record['phone']);$record['postcode']=Tosee_SMS_Core::digits($record['postcode']);
                    $geo=Tosee_SMS_Address_UI::coordinates(Tosee_SMS_Account_Experience::posted('tsa_latitude'),Tosee_SMS_Account_Experience::posted('tsa_longitude'));
                    if(is_wp_error($geo)){wc_add_notice($geo->get_error_message(),'error');return;}
                    $record=array_merge($record,$geo);
                    $valid=self::address_valid($record);if(is_wp_error($valid)){wc_add_notice($valid->get_error_message(),'error');return;}
                    $id=$id?:wp_generate_uuid4();$rows[$id]=$record;update_user_meta($uid,'tosee_address_book',$rows);if(!get_user_meta($uid,'tosee_default_address',true))update_user_meta($uid,'tosee_default_address',$id);
                    if(class_exists('Tosee_SMS_Commerce_Addresses')&&get_user_meta($uid,'tosee_default_address',true)===$id)Tosee_SMS_Commerce_Addresses::sync($uid,$record);
                }elseif(!isset($rows[$id])){wc_add_notice('نشانی پیدا نشد.','error');return;}
                elseif($action==='delete_address'){unset($rows[$id]);update_user_meta($uid,'tosee_address_book',$rows);if(get_user_meta($uid,'tosee_default_address',true)===$id){delete_user_meta($uid,'tosee_default_address');if(class_exists('Tosee_SMS_Commerce_Addresses'))Tosee_SMS_Commerce_Addresses::sync($uid,[]);}update_user_meta($uid,'tosee_addresses_imported',1);}
                else {
                    $shipping=$rows[$id];$shipping['address_2']=self::line2($shipping);$customer=new WC_Customer($uid);foreach($shipping as $key=>$value){$method='set_shipping_'.$key;if(is_callable([$customer,$method]))$customer->$method($value);}$customer->save();update_user_meta($uid,'tosee_default_address',$id);
                }
                if(class_exists('Tosee_SMS_Commerce_Addresses'))Tosee_SMS_Commerce_Addresses::book_changed($uid);
            }elseif(in_array($action,['save_bank','delete_bank','default_bank'],true)&&!empty(Tosee_SMS_Account::settings()['experience']['finance'])){
                $rows=self::banks();
                if($action==='save_bank'){
                    if($id&&!isset($rows[$id])){wc_add_notice('حساب پیدا نشد.','error');return;}
                    if(!$id&&count($rows)>=10){wc_add_notice('حداکثر ۱۰ حساب بانکی قابل ثبت است.','error');return;}
                    $iban=strtoupper(preg_replace('/\s+/u','',Tosee_SMS_Core::digits(Tosee_SMS_Account_Experience::posted('tsa_iban'))));
                    if(!str_starts_with($iban,'IR'))$iban='IR'.$iban;
                    if(!Tosee_SMS_Account_Experience::valid_iban($iban)){wc_add_notice('شماره شبا معتبر نیست.','error');return;}
                    $sealed=Tosee_SMS_Core::seal($iban);if(is_wp_error($sealed)){wc_add_notice($sealed->get_error_message(),'error');return;}
                    foreach($rows as $rid=>$row)if($rid!==$id&&Tosee_SMS_Core::unseal($row['sealed']??'')===$iban){wc_add_notice('این شبا قبلاً ثبت شده است.','error');return;}
                    $id=$id?:wp_generate_uuid4();$rows[$id]=['label'=>mb_substr(sanitize_text_field(Tosee_SMS_Account_Experience::posted('tsa_bank_label')),0,80),'sealed'=>$sealed];
                    update_user_meta($uid,'tosee_bank_accounts',$rows);
                    if(!get_user_meta($uid,'tosee_default_bank',true)){update_user_meta($uid,'tosee_default_bank',$id);update_user_meta($uid,'tosee_bank_iban_sealed',$sealed);}
                }elseif(!isset($rows[$id])){wc_add_notice('حساب پیدا نشد.','error');return;}
                elseif($action==='delete_bank'){
                    unset($rows[$id]);update_user_meta($uid,'tosee_bank_accounts',$rows);
                    if(get_user_meta($uid,'tosee_default_bank',true)===$id){delete_user_meta($uid,'tosee_default_bank');delete_user_meta($uid,'tosee_bank_iban_sealed');}
                }else{update_user_meta($uid,'tosee_default_bank',$id);update_user_meta($uid,'tosee_bank_iban_sealed',$rows[$id]['sealed']);}
            }else return;
            wc_add_notice('تغییرات ذخیره شد.','success');
        }finally{Tosee_SMS_Core::unlock('account-records-'.$uid);}
        wp_safe_redirect(in_array($action,['save_address','delete_address','default_address'],true)?wc_get_account_endpoint_url('edit-address'):remove_query_arg('tsa_edit',wp_get_referer()?:wc_get_page_permalink('myaccount')));exit;
    }
    static function action_form($id,$actions){echo '<form method="post"><input type="hidden" name="record_id" value="'.esc_attr($id).'">';wp_nonce_field('tosee_account_records','tosee_account_record_nonce');foreach($actions as $action=>$label)echo '<button class="button" name="tsa_record_action" value="'.esc_attr($action).'">'.esc_html($label).'</button> ';echo '</form>';}
    static function addresses(){Tosee_SMS_Address_UI::render();}
    static function checkout_picker(){
        if(class_exists('Tosee_SMS_Commerce')&&Tosee_SMS_Commerce::enabled())return;
        if(!is_user_logged_in())return;$rows=self::records('tosee_address_book');if(!$rows)return;foreach($rows as &$row)$row['address_2']=self::line2($row);unset($row);
        echo '<input type="hidden" name="tosee_address_id" value=""><p class="form-row form-row-wide"><label for="tsa-address-picker">استفاده از نشانی ذخیره‌شده</label><select id="tsa-address-picker" data-tsa-addresses="'.esc_attr(wp_json_encode($rows)).'"><option value="">انتخاب نشانی</option>';foreach($rows as $id=>$a)echo '<option value="'.esc_attr($id).'">'.esc_html($a['label']??'').'</option>';echo '</select></p>';
    }
    static function banks(){
        $rows=self::records('tosee_bank_accounts');$uid=get_current_user_id();$legacy=get_user_meta($uid,'tosee_bank_iban_sealed',true);
        if(!$rows&&$legacy){$iban=Tosee_SMS_Core::unseal($legacy);if($iban){$rows=['legacy'=>['label'=>'حساب قبلی','sealed'=>$legacy]];update_user_meta($uid,'tosee_bank_accounts',$rows);update_user_meta($uid,'tosee_default_bank','legacy');}}
        return $rows;
    }
    static function finance(){
        $rows=self::banks();$default=get_user_meta(get_current_user_id(),'tosee_default_bank',true);echo '<section class="tsa-finance"><h3>حساب‌های بانکی بازپرداخت</h3><p>ثبت شبا، تأیید مالکیت حساب بانکی یا انجام بازپرداخت نیست.</p><div class="tsa-product-grid">';
        foreach($rows as $id=>$a){$iban=Tosee_SMS_Core::unseal($a['sealed']??'');if(!$iban)continue;echo '<article class="tsa-product-card"><h4>'.esc_html($a['label']?:'حساب بانکی').($id===$default?' · پیش‌فرض':'').'</h4><p><bdi>'.esc_html(substr($iban,0,4).' •••• •••• •••• '.substr($iban,-4)).'</bdi></p>';self::action_form($id,['default_bank'=>'انتخاب برای بازپرداخت','delete_bank'=>'حذف']);echo '</article>';}
        echo '</div><form method="post"><h3>افزودن حساب</h3>';wp_nonce_field('tosee_account_records','tosee_account_record_nonce');woocommerce_form_field('tsa_bank_label',['label'=>'عنوان حساب','type'=>'text'],Tosee_SMS_Account_Experience::posted('tsa_bank_label'));woocommerce_form_field('tsa_iban',['label'=>'شماره شبا','type'=>'text','required'=>true,'custom_attributes'=>['dir'=>'ltr','maxlength'=>32]],Tosee_SMS_Account_Experience::posted('tsa_iban'));echo '<button class="button" name="tsa_record_action" value="save_bank">ذخیره حساب</button></form></section>';
    }
}
