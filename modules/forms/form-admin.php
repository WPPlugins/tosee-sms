<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Form_Admin {
    static function panel($s) {
        echo '<div class="ta-card" id="ta-elementor-forms"><h3>فرم‌های المنتور پرو</h3><p>اگر از ویجت «فرم طوسی» استفاده می‌کنید، نقش و متغیر پیامک را در همان ویجت تعیین کنید؛ این بخش برای فرم‌های خود المنتور پرو است.</p><p>ثبت‌کننده لازم نیست عضو سایت باشد؛ نام و موبایل از همان فرمی خوانده می‌شوند که ارسال کرده است.</p><div class="ta-form-help"><b>این موارد را در المنتور پیدا کنید</b><p>نام فرم: ابزارک فرم ← محتوا ← نام فرم؛ مثال «درخواست مشاوره».<br>شناسهٔ فیلد: روی فیلد نام یا موبایل بزنید ← پیشرفته ← ID؛ مثال <code>name</code> و <code>mobile</code>. شناسه با عنوانی که کاربر می‌بیند فرق دارد و به حروف بزرگ و کوچک حساس است.</p><p>نام کسب‌وکار را ثابت داخل متن الگوی پنل پیامکی بنویسید. نام همین سایت خودکار در نمونه‌ها درج شده است. محافظت ضدربات خود فرم را هم در المنتور فعال کنید.</p></div>';
        foreach(['customer'=>'پیام تأیید دریافت برای مشتری','admin'=>'اعلان فرم جدید برای مدیر'] as $audience=>$heading){
            echo '<h4>'.esc_html($heading).'</h4><p class="ta-muted">'.($audience==='customer'?'گیرنده، فیلد موبایل همین فرم است. شمارهٔ خالی یا نامعتبر ارسال مشتری را متوقف می‌کند.':'گیرنده، شماره‌های مدیر است که بالاتر در تب پیامک مدیر ثبت کرده‌اید. خطای شمارهٔ مشتری مانع این اعلان نیست.').'</p>';
            $rules=array_values(array_filter($s['forms'],fn($r)=>($r['recipient']??'customer')===$audience));
            for($i=0;$i<5;$i++){
                $r=$rules[$i]??['simple'=>1];$r+=['enabled'=>0,'name'=>'','phone_field'=>'mobile','name_field'=>'name','template'=>'','delay'=>0,'map'=>[],'simple'=>0];$index=$i+($audience==='admin'?5:0);$n='s[forms]['.$index.']';
                echo '<details class="ta-rule"><summary>'.esc_html(($audience==='customer'?'پیام مشتری ':'پیام مدیر ').($i+1).($r['name']?' — '.$r['name']:'')).'</summary><div class="ta-rule-body"><input type="hidden" name="'.esc_attr($n).'[recipient]" value="'.esc_attr($audience).'">';
                Tosee_SMS_Admin::check($n.'[enabled]',$r['enabled'],'فعال‌سازی این پیام');Tosee_SMS_Admin::field('نام دقیق فرم المنتور',$n.'[name]',$r['name'],'text','مثال: درخواست مشاوره؛ دقیقاً مطابق نام فرم در المنتور.');
                echo '<div class="ta-grid">';Tosee_SMS_Admin::field('ID فیلد نام بازدیدکننده',$n.'[name_field]',$r['name_field'],'text','مثال: name؛ نام حساب کاربری استفاده نمی‌شود. نام خالی: کاربر گرامی.');Tosee_SMS_Admin::field('ID فیلد موبایل بازدیدکننده',$n.'[phone_field]',$r['phone_field'],'text','مثال: mobile؛ برای پیام مشتری الزامی، برای مدیر جهت نمایش شماره تماس.');echo '</div>';
                Tosee_SMS_Admin::field('نام الگوی تأییدشده در پنل پیامکی',$n.'[template]',$r['template']);Tosee_SMS_Admin::field('تأخیر ارسال (دقیقه)',$n.'[delay]',$r['delay'],'number','صفر یعنی اولین اجرای صف.');
                Tosee_SMS_Admin::check($n.'[simple]',$r['simple'],'اتصال خودکار متغیرها مطابق نمونه: token = موبایل فرم، token10 = نام ثبت‌کنندهٔ فرم');
                Tosee_SMS_Admin::pattern_card(Tosee_SMS_Examples::feature('form_'.$audience),'با اتصال خودکار، شماره از فیلد موبایل و نام از فیلد نام همین فرم خوانده می‌شود. در الگوی اختصاصی، شناسهٔ فیلد نام را فقط مقابل %token10 وارد کنید.');
                echo '<details><summary>نگاشت پیشرفته برای الگوی اختصاصی</summary><p>برای استفاده از این نگاشت، اتصال خودکار بالا را خاموش کنید. مقابل هر متغیر، ID فیلد متناظر را بنویسید. مقدار token اجباری است.</p><div class="ta-token-grid">';foreach(Tosee_SMS_Gateway::token_limits() as $k=>$limit)Tosee_SMS_Admin::field('%'.$k,$n.'[map]['.$k.']',$r['map'][$k]??'','text',Tosee_SMS_Admin::token_hint($k).($k==='token10'?' · جای فیلد نام فرم':''));echo '</div></details></div></details>';
            }
        }echo '</div>';
    }
}
