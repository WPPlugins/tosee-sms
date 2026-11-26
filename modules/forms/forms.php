<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Forms {
    static function boot(){add_action('elementor_pro/forms/new_record',[__CLASS__,'received'],20,2);}
    static function received($record,$handler=null) {
        $s=Tosee_SMS_Core::settings();$form=(string)$record->get_form_settings('form_name');$data=[];
        foreach((array)$record->get('fields') as $id=>$f)if(is_scalar($f['value']??null))$data[$id]=sanitize_text_field((string)$f['value']);
        $fingerprint=hash('sha256',wp_json_encode([$form,$data]));
        foreach($s['forms'] as $i=>$r){
            if(empty($r['enabled'])||($r['name']??'')!==$form)continue;
            if(!Tosee_SMS_Core::lock('form:'.$i.':'.$fingerprint,Tosee_SMS_Limits::get('form_dedupe')))continue;
            $admin=($r['recipient']??'customer')==='admin';$event='فرم: '.$form;
            $phone=Tosee_SMS_Core::phone($data[$r['phone_field']??'']??'');if(!$admin&&!$phone)continue;$values=$data;
            $namefield=$r['name_field']??'';if($namefield)$values[$namefield]=trim($values[$namefield]??'')?:'کاربر گرامی';
            if(!empty($r['simple'])){$values['__name']=$namefield?($values[$namefield]??'کاربر گرامی'):'کاربر گرامی';$values['__phone']=$phone?:'ثبت‌نشده';$mapping=['token'=>'__phone','token10'=>'__name'];}else $mapping=(array)($r['map']??[]);
            if(!Tosee_SMS_Core::rate('form-ip:'.($admin?'admin:':'customer:').((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'')),Tosee_SMS_Limits::get('form_ip'),HOUR_IN_SECONDS)){
                Tosee_SMS_Gateway::audit($event,$admin?'':$phone,Tosee_SMS_Core::error('form_rate','سقف درخواست فرم برای این IP تکمیل شده است.'),$r['template']);continue;
            }
            if(!$admin&&$phone&&!Tosee_SMS_Core::rate('form-phone:'.$phone,Tosee_SMS_Limits::get('form_phone'),HOUR_IN_SECONDS)){
                Tosee_SMS_Gateway::audit($event,$phone,Tosee_SMS_Core::error('form_rate','سقف پیام فرم برای این شماره تکمیل شده است.'),$r['template']);continue;
            }
            $phones=$admin?Tosee_SMS_Core::admin_phones():[$phone];
            if(!$phones){Tosee_SMS_Gateway::audit($event,'',Tosee_SMS_Core::error('form_admin','شمارهٔ مدیر تنظیم نشده است.'),$r['template']);continue;}
            foreach($phones as $recipient)Tosee_SMS_Notifications::enqueue('form:'.$i.':'.$fingerprint.':'.wp_generate_uuid4(),$event,$recipient,$r['template'],Tosee_SMS_Notifications::map($mapping,$values),(int)($r['delay']??0));
        }
    }
}
