<?php
defined('ABSPATH') || exit;
/** Additional checkout fields use WooCommerce's public Blocks API. */
class Tosee_SMS_Account_Blocks {
    static function boot() {
        add_action('woocommerce_init',[__CLASS__,'register']);
        add_action('woocommerce_store_api_checkout_update_order_from_request',[__CLASS__,'save'],30,2);
    }
    static function register() {
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile'])||!function_exists('woocommerce_register_additional_checkout_field'))return;
        woocommerce_register_additional_checkout_field(['id'=>'tosee/customer-type','label'=>'نوع خریدار','location'=>'order','type'=>'select','required'=>true,'options'=>[['value'=>'individual','label'=>'حقیقی'],['value'=>'legal','label'=>'حقوقی']]]);
        foreach(['national-id'=>'کد ملی (حقیقی)','company'=>'نام شرکت (حقوقی)','company-national-id'=>'شناسه ملی شرکت (حقوقی)','economic-code'=>'کد اقتصادی','registration-number'=>'شماره ثبت'] as $key=>$label){
            woocommerce_register_additional_checkout_field(['id'=>'tosee/'.$key,'label'=>$label,'location'=>'order','type'=>'text','required'=>false,'attributes'=>['maxLength'=>100],'sanitize_callback'=>fn($v)=>sanitize_text_field((string)$v),'validate_callback'=>function($v)use($key){$v=Tosee_SMS_Core::digits((string)$v);if($v!==''&&$key==='national-id'&&!Tosee_SMS_Account_Experience::valid_national_id($v))return new WP_Error('tosee_national_id','کد ملی معتبر نیست.');if($v!==''&&$key==='company-national-id'&&!preg_match('/^[0-9]{11}$/D',$v))return new WP_Error('tosee_company_id','شناسه ملی شرکت باید ۱۱ رقم باشد.');}]);
        }
    }
    static function save($order,$request) {
        if(!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['legal_profile']))return;
        $values=$request->get_param('additional_fields');if(!is_array($values)||!isset($values['tosee/customer-type']))return;
        $data=['billing_tosee_customer_type'=>sanitize_key((string)$values['tosee/customer-type'])];
        foreach(['national_id','company_national_id','economic_code','registration_number'] as $key)$data['billing_tosee_'.$key]=sanitize_text_field((string)($values['tosee/'.str_replace('_','-',$key)]??''));
        $data['billing_company']=sanitize_text_field((string)($values['tosee/company']??''));$errors=new WP_Error();Tosee_SMS_Account_Experience::validate_checkout_profile($data,$errors);
        if($errors->has_errors())throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('tosee_profile_invalid',esc_html($errors->get_error_message()),400);
        if($data['billing_tosee_customer_type']==='legal')$order->set_billing_company($data['billing_company']);
        Tosee_SMS_Account_Experience::save_checkout_profile($order,$data);
    }
}
