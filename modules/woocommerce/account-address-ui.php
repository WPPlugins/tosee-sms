<?php
defined('ABSPATH') || exit;
/** Address editor: progressive HTML form, optional locally bundled map. */
class Tosee_SMS_Address_UI {
    static function boot(){
        add_action('wp_enqueue_scripts',[__CLASS__,'assets']);
        add_action('admin_enqueue_scripts',[__CLASS__,'admin_assets']);
        add_filter('wc_get_template',function($path,$name){return $name==='myaccount/my-address.php'&&Tosee_SMS_Account::ready()?TOSEE_SMS_DIR.'templates/account-addresses.php':$path;},50,2);
        add_action('woocommerce_checkout_create_order',[__CLASS__,'order_location'],40);
        add_action('woocommerce_admin_order_data_after_shipping_address',[__CLASS__,'admin_location']);
    }
    static function order_location($order){
        if(WC()->cart&&!WC()->cart->needs_shipping())return;
        $uid=(int)$order->get_customer_id();if(!$uid||$uid!==get_current_user_id())return;
        $rows=Tosee_SMS_Account_Records::records('tosee_address_book');
        $id=Tosee_SMS_Account_Experience::posted('tosee_address_id');if(!$id)$id=get_user_meta($uid,'tosee_default_address',true);
        $a=$rows[$id]??null;if(!$a||!isset($a['latitude'],$a['longitude']))return;
        $geo=self::coordinates($a['latitude'],$a['longitude']);if(is_wp_error($geo)||!$geo)return;
        $type=$order->get_shipping_address_1()?'shipping':'billing';
        foreach(['country','state','city','address_1','postcode','address_2'] as $k){$method='get_'.$type.'_'.$k;$expected=$k==='address_2'?Tosee_SMS_Account_Records::line2($a):($a[$k]??'');if(trim((string)$order->$method())!==trim((string)$expected))return;}
        $order->update_meta_data('_tosee_delivery_location',$geo);
    }
    static function admin_location($order){
        if(!current_user_can('manage_woocommerce'))return;$a=$order->get_meta('_tosee_delivery_location');if(!is_array($a))return;$geo=self::coordinates($a['latitude']??'',$a['longitude']??'');if(is_wp_error($geo)||!$geo)return;
        echo '<details class="tosee-order-map" data-location="'.esc_attr(wp_json_encode($geo)).'" data-tiles="'.esc_attr(self::tile_url(apply_filters('tosee_address_tile_url','https://tile.openstreetmap.org/{z}/{x}/{y}.png'))).'"><summary>مشاهده موقعیت تحویل روی نقشه</summary><div class="tosee-order-map-canvas" aria-label="نقشه محل تحویل سفارش"></div><p class="tosee-order-map-status" role="status" aria-live="polite"></p><p>مختصات ثبت‌شده سفارش: <bdi>'.esc_html($geo['latitude'].', '.$geo['longitude']).'</bdi></p><noscript>برای نمایش نقشه جاوااسکریپت را فعال کنید؛ مختصات سفارش در بالا موجود است.</noscript></details>';
    }
    static function admin_assets(){
        if(!current_user_can('manage_woocommerce'))return;$screen=get_current_screen();
        if(!$screen||!in_array($screen->id,['shop_order','woocommerce_page_wc-orders'],true))return;
        wp_enqueue_style('tosee-order-leaflet',TOSEE_SMS_URL.'assets/vendor/leaflet/leaflet.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-order-leaflet',TOSEE_SMS_URL.'assets/vendor/leaflet/leaflet.js',[],TOSEE_SMS_VERSION,true);
        wp_enqueue_style('tosee-order-map',TOSEE_SMS_URL.'assets/order-map.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-order-map',TOSEE_SMS_URL.'assets/order-map.js',['tosee-order-leaflet'],TOSEE_SMS_VERSION,true);
    }
    static function assets(){
        $checkout=class_exists('Tosee_SMS_Commerce')&&Tosee_SMS_Commerce::enabled()&&is_checkout()&&!is_wc_endpoint_url();
        if(!is_user_logged_in()||(!$checkout&&(!Tosee_SMS_Account::ready()||!is_account_page()||!is_wc_endpoint_url('edit-address'))))return;
        wp_enqueue_style('tosee-addresses',TOSEE_SMS_URL.'assets/addresses.css',[],TOSEE_SMS_VERSION);
        $map=!empty(Tosee_SMS_Account::settings()['address_map']);
        if($map)wp_enqueue_style('tosee-address-leaflet',TOSEE_SMS_URL.'assets/vendor/leaflet/leaflet.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-addresses',TOSEE_SMS_URL.'assets/addresses.js',[],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-addresses','ToseeAddresses',['map'=>$map,'leaflet'=>add_query_arg('ver',TOSEE_SMS_VERSION,TOSEE_SMS_URL.'assets/vendor/leaflet/leaflet.js'),'cities'=>TOSEE_SMS_URL.'assets/iran-cities.json','states'=>WC()->countries->get_states('IR'),'allStates'=>WC()->countries->get_states(),'tiles'=>self::tile_url(apply_filters('tosee_address_tile_url','https://tile.openstreetmap.org/{z}/{x}/{y}.png')),'attribution'=>'© OpenStreetMap contributors']);
    }
    static function tile_url($url){if(!is_string($url))return '';return str_replace(['TOSEEZ','TOSEEX','TOSEEY'],['{z}','{x}','{y}'],esc_url_raw(str_replace(['{z}','{x}','{y}'],['TOSEEZ','TOSEEX','TOSEEY'],$url),['https']));}
    static function coordinates($lat,$lng){
        if($lat===''&&$lng==='')return [];
        if(!is_scalar($lat)||!is_scalar($lng)||!is_numeric($lat)||!is_numeric($lng))return new WP_Error('coordinates','موقعیت مکانی معتبر نیست.');
        $lat=(float)$lat;$lng=(float)$lng;if(!is_finite($lat)||!is_finite($lng)||abs($lat)>90||abs($lng)>180)return new WP_Error('coordinates','موقعیت مکانی خارج از محدوده است.');
        return ['latitude'=>round($lat,6),'longitude'=>round($lng,6)];
    }
    static function render($checkout=false){
        if(!is_user_logged_in())return;$rows=Tosee_SMS_Account_Records::records('tosee_address_book');$default=get_user_meta(get_current_user_id(),'tosee_default_address',true);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $edit=isset($_GET['tsa_edit'])&&is_string($_GET['tsa_edit'])?sanitize_key(wp_unslash($_GET['tsa_edit'])):'';$a=$rows[$edit]??[];
        $posted=Tosee_SMS_Account_Experience::posted('tsa_record_action')==='save_address';
        if($posted){$edit=sanitize_key(Tosee_SMS_Account_Experience::posted('record_id'));foreach(array_keys(Tosee_SMS_Account_Records::address_fields()) as $key)$a[$key]=Tosee_SMS_Account_Experience::posted('tsa_'.$key);foreach(['latitude','longitude'] as $key)$a[$key]=Tosee_SMS_Account_Experience::posted('tsa_'.$key);}
        $countries=WC()->countries->get_shipping_countries();
        if(!$countries)$countries=WC()->countries->get_allowed_countries();
        $base=WC()->countries->get_base_country();
        $default_country=isset($countries[$base])?$base:(string)(array_key_first($countries)??$base);
        $uid=get_current_user_id();
        $saved_country=(string)get_user_meta($uid,'billing_country',true);
        $saved_state=(string)get_user_meta($uid,'billing_state',true);
        $saved_city=(string)get_user_meta($uid,'billing_city',true);
        if(isset($countries[$saved_country])){
            $default_country=$saved_country;
            $known_states=WC()->countries->get_states($default_country);
            if($known_states&&!isset($known_states[$saved_state]))$saved_state=$saved_city='';
        }else $saved_state=$saved_city='';
        $country=$a['country']??$default_country;
        if($country!==''&&!isset($countries[$country]))$countries[$country]=WC()->countries->get_countries()[$country]??$country;
        $states=WC()->countries->get_states($country);
        $form_id=$checkout?'tsa-checkout-address-form':'tsa-address-form';
        ?>
<section class="tsa-address-book tsa-addresses" dir="rtl" <?php echo $checkout?'data-checkout-editor="1"':'';?>>
<header class="tsa-address-heading"><h2>آدرس‌ها</h2><a class="tsa-add-address" href="<?php echo esc_url(remove_query_arg('tsa_edit').'#'.$form_id); ?>" data-address-add>＋ افزودن آدرس جدید</a></header>
<div class="tsa-address-cards" <?php echo $checkout?'hidden':'';?>>
<?php foreach(($checkout?[]:$rows) as $id=>$row):?><article class="tsa-address-card <?php echo $id===$default?'is-default':'';?>">
<h3><?php echo wp_kses(Tosee_SMS_Account_Icons::render('pin'),Tosee_SMS_Account_Icons::allowed_markup());echo esc_html($row['label']??'');if($id===$default)echo '<small>پیش‌فرض ارسال</small>';?></h3>
<p><?php echo esc_html(implode('، ',array_filter([$row['city']??'',$row['address_1']??'',Tosee_SMS_Account_Records::line2($row)])));?></p>
<p>کد پستی: <bdi><?php echo esc_html($row['postcode']??'');?></bdi></p><p>گیرنده: <?php echo esc_html(($row['first_name']??'').' '.($row['last_name']??''));?> | <bdi><?php echo esc_html($row['phone']??'');?></bdi></p>
<?php if(isset($row['latitude'],$row['longitude'])): ?><small>موقعیت مکانی ثبت شده</small><?php endif;?>
<footer><a href="<?php echo esc_url(add_query_arg('tsa_edit',$id));?>#tsa-address-form">ویرایش</a><?php Tosee_SMS_Account_Records::action_form($id,['default_address'=>'انتخاب برای ارسال','delete_address'=>'حذف']);?></footer></article><?php endforeach;?>
</div><?php if(!$rows):?><p class="tsa-address-empty">هنوز آدرسی ثبت نکرده‌اید.</p><?php endif;?>

<div class="tsa-address-editor" data-editor data-open="<?php echo ($edit||$posted)?'1':'0';?>">
<header class="tsa-editor-heading"><h3 data-address-title><?php echo $edit?'ویرایش آدرس':'افزودن آدرس جدید';?></h3><button type="button" data-address-close aria-label="بستن" hidden>×</button></header>
<section data-address-map hidden><p>نقشه را جابه‌جا کنید تا نشانه روی محل تحویل قرار بگیرد.</p><label for="<?php echo esc_attr($form_id); ?>-city-search">جستجوی استان و شهر</label><input id="<?php echo esc_attr($form_id); ?>-city-search" data-address-city-search type="search" placeholder="نام شهر یا استان" autocomplete="off"><div data-city-results></div><div class="tsa-map-wrap"><div data-map></div><div class="tsa-center-pin" aria-hidden="true">●<span>محل تحویل</span></div></div><p data-map-status role="status" aria-live="polite"></p><button type="button" data-address-locate>موقعیت فعلی من</button><p class="tsa-map-disclosure">با بازشدن نقشه، تصاویر از OpenStreetMap دریافت می‌شوند. نام، شماره و متن آدرس ارسال نمی‌شود.</p><footer><button type="button" class="tsa-address-primary" data-map-confirm>ثبت موقعیت مکانی</button><button type="button" data-map-manual>ثبت دستی آدرس</button></footer></section>
<form method="post" id="<?php echo esc_attr($form_id); ?>" data-address-details data-default-country="<?php echo esc_attr($default_country); ?>" data-default-state="<?php echo esc_attr($saved_state); ?>" data-default-city="<?php echo esc_attr($saved_city); ?>">
<input type="hidden" name="record_id" value="<?php echo esc_attr($edit);?>"><input type="hidden" name="tsa_record_action" value="save_address">
<?php wp_nonce_field('tosee_account_records','tosee_account_record_nonce');foreach(['latitude','longitude'] as $key)echo '<input type="hidden" name="tsa_'.esc_attr($key).'" value="'.esc_attr($a[$key]??'').'">';?>
<p data-location-summary><?php echo isset($a['latitude'],$a['longitude'])&&$a['latitude']!==''?'موقعیت مکانی ثبت شده است.':'موقعیت مکانی انتخاب نشده؛ ثبت دستی امکان‌پذیر است.';?></p><button type="button" data-map-reopen hidden>انتخاب یا تغییر موقعیت روی نقشه</button>
<?php if($checkout):?><p><label><input type="checkbox" name="save_book" value="1" checked> ذخیره در دفترچه آدرس من</label></p><p data-address-save-status role="status" aria-live="polite"></p><?php endif;?><div class="tsa-address-fields">
<?php foreach(Tosee_SMS_Account_Records::address_fields() as $key=>$label){
    $field=['label'=>$label,'required'=>!in_array($key,['address_2','building','unit','state'],true),'type'=>'text','class'=>[in_array($key,['address_1','address_2','postcode'],true)?'tsa-field-wide':'tsa-field-half']];
    if($key==='country'){
        // Keep this control independent of checkout field filters and single-country themes.
        $country_id=$form_id.'-country';
        echo '<p class="form-row tsa-field-half"><label for="'.esc_attr($country_id).'">کشور</label><select name="tsa_country" id="'.esc_attr($country_id).'" required>';
        if(!$countries)echo '<option value="">کشور ارسال در دسترس نیست</option>';
        foreach($countries as $code=>$name)echo '<option value="'.esc_attr($code).'" '.selected($country,$code,false).'>'.esc_html($name).'</option>';
        echo '</select></p>';
        continue;
    }
    if($key==='state'){$field['label']='استان';if(is_array($states)&&$states){$field['type']='select';$field['options']=[''=>'انتخاب استان']+$states;$field['required']=true;}}
    if($key==='address_1')$field['type']='textarea';
    if($key==='address_2')$field['label']='توضیحات تکمیلی نشانی (اختیاری)';
    if($key==='postcode')$field['custom_attributes']=['dir'=>'ltr','inputmode'=>'numeric'];
    if($key==='phone')$field['type']='tel';
    $default_value=['state'=>$saved_state,'city'=>$saved_city];
    woocommerce_form_field('tsa_'.$key,$field,$a[$key]??(!$edit&&!$posted?($default_value[$key]??''):''));
}?>
</div><p>استان، شهر و نشانی را با موقعیت انتخابی تطبیق دهید؛ نقشه به‌تنهایی آدرس پستی را تأیید نمی‌کند.</p><footer><button class="tsa-address-primary" type="submit"><?php echo $checkout?'تأیید و استفاده از آدرس':'تأیید و ذخیره آدرس';?></button></footer></form></div></section>
<?php }
}
