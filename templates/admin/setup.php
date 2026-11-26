<?php defined('ABSPATH') || exit; $tosee_sms_connected=(bool)Tosee_SMS_Core::key();$tosee_sms_valid_template=(bool)preg_match('/^[a-zA-Z0-9-]{1,100}$/D',$s['otp_template']);$tosee_sms_tested=Tosee_SMS_Admin::tested($s['otp_template']); ?>
<section data-ta-panel="setup">
  
  <div class="ta-setup-steps" aria-label="مراحل راه‌اندازی">
    <article class="ta-setup-step <?php echo $tosee_sms_connected&&$tosee_sms_valid_template?'is-done':'is-current'; ?>"><span>۱</span><div><b>اتصال پنل</b><small>کلید API و نام الگوی تأییدشده را ثبت کنید.</small></div><strong><?php echo $tosee_sms_connected&&$tosee_sms_valid_template?'آمادهٔ آزمون':'نیازمند تنظیم'; ?></strong></article>
    <article class="ta-setup-step <?php echo $tosee_sms_tested?'is-done':($tosee_sms_connected&&$tosee_sms_valid_template?'is-current':''); ?>"><span>۲</span><div><b>آزمون پیامک</b><small>یک کد آزمایشی به شمارهٔ خودتان بفرستید.</small></div><strong><?php echo $tosee_sms_tested?'تأیید شد':'قفل'; ?></strong></article>
    <article class="ta-setup-step <?php echo !empty($s['enabled'])?'is-done':($tosee_sms_tested?'is-current':''); ?>"><span>۳</span><div><b>ورود و عضویت</b><small>بعد از آزمون، ورود پیامکی را فعال کنید.</small></div><strong><?php echo !empty($s['enabled'])?'فعال':'قفل'; ?></strong></article>
  </div>
  <div class="ta-card" id="ta-connection-settings">
    <h3>مرحلهٔ ۱ · اتصال حساب پیامکی</h3>
    <p>کلید API را از حساب پیامکی همین سایت بردارید. مقدار ذخیره‌شده هرگز در صفحه نمایش داده نمی‌شود.</p>
    <p>وضعیت کلید: <b><?php echo $tosee_sms_connected?'تنظیم شده':'تنظیم نشده'; ?></b></p>
    <?php if(!defined('TOSEE_SMS_API_KEY')): self::field('کلید API','api_key','','password','کلید به‌صورت رمزگذاری‌شده ذخیره می‌شود. برای حفظ مقدار فعلی، کادر را خالی بگذارید.');self::check('clear_key',0,'پاک‌کردن کلید ذخیره‌شده');else: ?><p class="ta-muted">کلید از ثابت امن TOSEE_SMS_API_KEY خوانده می‌شود.</p><?php endif; ?>
    <?php self::field('نام الگوی تأییدشدهٔ ورود','s[otp_template]',$s['otp_template'],'text','نام الگو را دقیقاً همان‌طور که در پنل پیامکی تأیید شده وارد کنید.');self::feature_example('otp'); ?>
    <?php self::field('نام الگوی تماس صوتی (اختیاری)','s[voice_template]',$s['voice_template'],'text','در پنل، الگوی جداگانهٔ تماس صوتی با متن شامل %token بسازید. بعد از ذخیره، تماس آزمایشی بگیرید.');self::feature_example('voice'); ?>
    <p class="ta-muted">وضعیت تماس صوتی: <?php echo Tosee_SMS_Admin::voice_ready()?'آماده و آزمایش‌شده':($s['voice_template']?'نیازمند آزمون':'خاموش'); ?>. دکمهٔ تماس فقط بعد از آزمون موفق نمایش داده می‌شود.</p>
    <?php self::field('سقف درخواست روزانه','s[daily_limit]',$s['daily_limit'],'number','شامل ورود، اعلان‌ها و پیام آزمایشی است.'); ?>
  </div>
  <div class="ta-card" id="ta-test-card">
    <h3>مرحلهٔ ۲ · آزمون اتصال</h3>
    <?php if($tosee_sms_tested): ?><p class="ta-setup-success">اتصال فعلی و الگوی ورود با موفقیت آزمایش شده‌اند. برای تغییر کلید یا نام الگو، دوباره آزمون بگیرید.</p><?php elseif($tosee_sms_connected&&$tosee_sms_valid_template): ?><p>تنظیمات را ذخیره کنید، سپس کد آزمایشی را به شمارهٔ خودتان بفرستید. این پیام از اعتبار پنل مصرف می‌کند.</p><?php else: ?><p class="ta-muted">بعد از ثبت کلید و نام الگوی معتبر، بخش آزمون باز می‌شود.</p><?php endif; ?>
    <div id="ta-test-slot"></div><div id="ta-test_voice-slot"></div>
  </div>
  <div class="ta-card <?php echo $tosee_sms_tested?'':'is-locked'; ?>" id="ta-login-activation">
    <h3>مرحلهٔ ۳ · ورود و عضویت</h3>
    <?php if($tosee_sms_tested): ?>
      <p>ورود پیامکی با همین کلید و الگوی آزمایش‌شده کار می‌کند.</p>
      <?php self::check('s[enabled]',$s['enabled'],'فعال‌سازی ورود پیامکی');self::check('s[allow_signup]',$s['allow_signup'],'اجازهٔ ساخت حساب جدید پس از تأیید شماره'); ?>
      <p class="ta-muted">تنظیم فیلدهای عضویت، ظاهر فرم و ورود اجباری در تب «ورود و عضویت» قرار دارد.</p>
    <?php else: ?>
      <p>این مرحله تا آزمون موفق قفل است. ورود و ثبت‌نام مشتری هم تا آن زمان غیرفعال می‌مانند.</p>
    <?php endif; ?>
  </div>
</section>
