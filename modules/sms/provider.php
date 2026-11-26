<?php
defined('ABSPATH') || exit;
interface Tosee_SMS_Provider_Interface {
    public function send($phone,$template,$tokens,$timeout);
    public function statuses(array $ids);
}
interface Tosee_SMS_Voice_Provider_Interface {
    public function send_voice($phone,$template,$tokens,$timeout);
}
class Tosee_SMS_Provider {
    static function driver(){
        $driver=apply_filters('tosee_sms_provider',null);
        return $driver instanceof Tosee_SMS_Provider_Interface?$driver:new Tosee_SMS_Default_Provider();
    }
}
class Tosee_SMS_Default_Provider implements Tosee_SMS_Provider_Interface, Tosee_SMS_Voice_Provider_Interface {
    public function send($phone,$template,$tokens,$timeout=15) {
        return $this->lookup($phone,$template,$tokens,$timeout,'sms');
    }
    public function send_voice($phone,$template,$tokens,$timeout=15) {
        return $this->lookup($phone,$template,$tokens,$timeout,'call');
    }
    private function lookup($phone,$template,$tokens,$timeout,$type) {
        $key=Tosee_SMS_Core::key();
        if (!$key || !preg_match('/^[a-zA-Z0-9]+$/D',$key)) return Tosee_SMS_Core::error('key','کلید API تنظیم نشده یا معتبر نیست.');
        $response=wp_remote_post('https://api.kavenegar.com/v1/'.rawurlencode($key).'/verify/lookup.json',[
            'timeout'=>$timeout,'redirection'=>0,'sslverify'=>true,'body'=>array_merge($tokens,['receptor'=>$phone,'template'=>$template,'type'=>$type])
        ]);
        if (is_wp_error($response)) return Tosee_SMS_Core::error('uncertain','پاسخ سرویس دریافت نشد؛ احتمال ارسال وجود دارد. برای جلوگیری از تکرار، ارسال خودکار مجدد انجام نشد.');
        $body=json_decode(wp_remote_retrieve_body($response),true);
        if (!is_array($body) || !isset($body['return']['status'])) return Tosee_SMS_Core::error('uncertain','پاسخ نامعتبر سرویس؛ وضعیت ارسال نامشخص است.');
        $status=(int)$body['return']['status'];
        if ($status!==200) {
            if (!empty($body['entries'][0]['messageid'])) return Tosee_SMS_Core::error('uncertain','پاسخ سرویس ناسازگار است؛ برای جلوگیری از ارسال تکراری، تکرار خودکار انجام نشد.');
            $errors=[401=>'حساب پیامکی غیرفعال است.',403=>'کلید API یا دسترسی حساب معتبر نیست.',418=>'اعتبار حساب پیامکی کافی نیست.',424=>'الگو پیدا نشد یا تأیید نشده است.',426=>'سرویس اعتبارسنجی حساب فعال نیست.',428=>'کد تماس صوتی باید فقط عدد باشد.',431=>'مقدار متغیرهای الگو معتبر نیست.',411=>'شماره گیرنده معتبر نیست.',422=>'پارامترهای الگو قابل پردازش نیستند.'];
            return Tosee_SMS_Core::error('provider_'.$status,'طوسی '.$status.': '.($errors[$status]??'درخواست پذیرفته نشد؛ تنظیمات حساب و الگو بررسی شود.'));
        }
        $entry=$body['entries'][0]??[];
        if (empty($entry['messageid'])||!is_scalar($entry['messageid'])||!preg_match('/^[0-9]+$/D',(string)$entry['messageid'])) return Tosee_SMS_Core::error('uncertain','شناسه پیامک در پاسخ وجود ندارد؛ وضعیت نامشخص است.');
        return ['message_id'=>(string)$entry['messageid'],'status'=>(int)($entry['status']??0),'cost'=>isset($entry['cost'])&&is_numeric($entry['cost'])&&$entry['cost']>=0?(float)$entry['cost']:null,'parts'=>isset($entry['parts'])&&is_numeric($entry['parts'])&&$entry['parts']>0?(int)$entry['parts']:null];
    }
    public function statuses(array $ids){
        if(!Tosee_SMS_Admin::setup_ready())return Tosee_SMS_Core::error('setup','بررسی وضعیت پیامک تا تکمیل اتصال و آزمون غیرفعال است.');
        $ids=array_filter($ids,fn($v)=>is_scalar($v)&&preg_match('/^[0-9]+$/D',(string)$v));
        if(!$ids)return Tosee_SMS_Core::error('ids','شناسه‌ای برای بررسی وجود ندارد.');
        $r=wp_remote_post('https://api.kavenegar.com/v1/'.rawurlencode(Tosee_SMS_Core::key()).'/sms/status.json',['timeout'=>10,'redirection'=>0,'sslverify'=>true,'body'=>['messageid'=>implode(',',$ids)]]);
        if(is_wp_error($r))return $r;$body=json_decode(wp_remote_retrieve_body($r),true);
        if(($body['return']['status']??0)!==200)return Tosee_SMS_Core::error('status','رسید سرویس دریافت نشد.');
        $entries=[];foreach((array)($body['entries']??[]) as $e)if(isset($e['messageid'],$e['status']))$entries[(string)$e['messageid']]=(int)$e['status'];return $entries;
    }
}
