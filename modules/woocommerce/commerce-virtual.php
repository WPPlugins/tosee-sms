<?php
defined('ABSPATH') || exit;
/** Minimal classic checkout for an explicitly all-virtual, nonempty cart. */
class Tosee_SMS_Commerce_Virtual {
    static function boot(){
        add_filter('woocommerce_checkout_fields',[__CLASS__,'fields'],90);
        add_action('woocommerce_before_checkout_billing_form',[__CLASS__,'notice'],8);
    }
    static function active(){
        if(!Tosee_SMS_Commerce::enabled()||!WC()->cart||WC()->cart->is_empty())return false;
        foreach(WC()->cart->get_cart() as $item)if(empty($item['data'])||!$item['data']->is_virtual())return false;
        return true;
    }
    static function invoice_mode(){
        return class_exists('Tosee_SMS_Invoices')&&Tosee_SMS_Invoices::enabled()?Tosee_SMS_Invoices::settings()['mode']:'simple';
    }
    static function location_required(){
        // Customer-based taxes can depend on country, province, city and postcode.
        // Keep those fields rather than silently using the shop's tax location.
        return wc_tax_enabled()&&get_option('woocommerce_tax_based_on','shipping')!=='base';
    }
    static function fields($fields){
        if(!self::active())return $fields;
        $fields['shipping']=[];
        $mode=self::invoice_mode();if($mode==='complete')return $fields;
        $keep=(array)apply_filters('tosee_virtual_checkout_keep_address_fields',self::location_required()?['country','state','city','postcode']:[]);
        foreach(['country','state','city','address_1','address_2','postcode'] as $key){
            $name='billing_'.$key;if(!isset($fields['billing'][$name])||in_array($key,$keep,true))continue;
            if($mode!=='choice'){unset($fields['billing'][$name]);continue;}
            // Available on demand for a formal invoice; invoice validation stays authoritative.
            $fields['billing'][$name]['required']=false;
            $fields['billing'][$name]['class']=array_values(array_diff((array)($fields['billing'][$name]['class']??[]),['validate-required']));
            $fields['billing'][$name]['class'][]='tsc-virtual-invoice-address';
        }
        return $fields;
    }
    static function notice(){
        if(!self::active())return;
        echo '<p class="tsc-virtual-note">این سفارش مجازی است و به آدرس تحویل نیاز ندارد.</p>';
        if(self::location_required())echo '<p class="tsc-virtual-note">اطلاعات محل صورتحساب برای محاسبهٔ مالیات فروشگاه استفاده می‌شود.</p>';
        if(self::invoice_mode()==='choice')echo '<button type="button" class="tsc-secondary" data-tsc-invoice-address hidden aria-expanded="false">تکمیل نشانی برای فاکتور رسمی</button>';
    }
}
Tosee_SMS_Commerce_Virtual::boot();
