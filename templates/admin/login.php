<?php defined('ABSPATH') || exit; ?>
<section data-ta-panel="login">
  
  <div class="ta-card" id="ta-login-options">
    <p>وضعیت ورود پیامکی: <b><?php echo !empty($s['enabled'])?'فعال':'خاموش'; ?></b> · اجازهٔ عضویت: <b><?php echo !empty($s['allow_signup'])?'فعال':'خاموش'; ?></b></p>
    <button type="button" class="button" data-ta-tab="setup">مدیریت اتصال و فعال‌سازی ورود</button>
    <p class="ta-muted">برای امنیت، فعال یا خاموش‌کردن ورود فقط از صفحهٔ راه‌اندازی و پس از آزمون API انجام می‌شود.</p>
    <?php self::check('s[force_login]',$s['force_login'],'الزام ورود قبل از پرداخت ووکامرس'); ?>
    <p class="ta-muted">الزام ورود فقط با ورود پیامکی فعال قابل ذخیره است. حساب‌های مدیریتی از روش استاندارد وردپرس استفاده می‌کنند.</p>
    <?php self::field('آدرس مقصد پس از ورود','s[redirect]',$s['redirect'],'url','اختیاری و فقط در همین سایت؛ هنگام پرداخت، مشتری در همان صفحه می‌ماند.');self::field('آدرس صفحه قوانین','s[terms_url]',$s['terms_url'],'url'); ?>
  </div>
  <div class="ta-card"><h3>اطلاعات هنگام عضویت</h3><p class="ta-muted">فیلدها فقط برای حساب جدید نمایش داده می‌شوند. ثبت ایمیل به معنی تأیید مالکیت آن نیست.</p><details class="ta-context-help"><summary>این فیلدها چه زمانی نمایش داده می‌شوند؟</summary><p>فقط بعد از تأیید شماره‌ای که هنوز حسابی ندارد. برای دیدن مرحلهٔ تکمیل اطلاعات و ایمیل فعال، تنظیمات را ذخیره کنید و به «فرم ورود» بروید.</p></details><div class="ta-table-scroll"><table class="ta-fields"><thead><tr><th>فیلد</th><th>عنوان نمایشی</th><th>وضعیت</th><th>ترتیب</th></tr></thead><tbody>
      <?php foreach($s['fields']as$tosee_sms_key=>$tosee_sms_f): ?><tr><td><code><?php echo esc_html($tosee_sms_key); ?></code></td><td><?php self::input('s[fields]['.$tosee_sms_key.'][label]',$tosee_sms_f['label']); ?></td><td><select name="s[fields][<?php echo esc_attr($tosee_sms_key); ?>][mode]"> <?php foreach(['off'=>'غیرفعال','optional'=>'اختیاری','required'=>'الزامی']as$tosee_sms_v=>$tosee_sms_label)echo '<option value="'.esc_attr($tosee_sms_v).'" '.selected($tosee_sms_f['mode'],$tosee_sms_v,false).'>'.esc_attr($tosee_sms_label).'</option>'; ?></select></td><td><?php self::input('s[fields]['.$tosee_sms_key.'][order]',$tosee_sms_f['order'],'number','min="0" max="100"'); ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div>
</section>
