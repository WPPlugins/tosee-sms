<?php defined('ABSPATH') || exit; ?>
<section data-ta-panel="design">
  <span class="ta-design-live-status"><i></i> پیش‌نمایش زنده</span>

  <section class="ta-card"><h3>تنظیمات پایهٔ مشترک</h3><p>برای پنل تیره، طراحی مشترک پنل را فعال کنید و پس‌زمینهٔ تیره و متن روشن انتخاب کنید. رنگ اصلی و گردی گوشه‌ها از بخش ظاهر فرم می‌آیند.</p><?php $tosee_sms_shared=Tosee_SMS_Account::settings(); self::check('account_style',$tosee_sms_shared['style'],'اعمال طراحی مشترک روی پنل مشتریان');self::field('پس‌زمینه مشترک','background',$tosee_sms_shared['background'],'color');self::field('رنگ متن مشترک','text',$tosee_sms_shared['text'],'color'); ?></section>
  <div class="ta-design-workspace">
    <div class="ta-design-controls">
      <section class="ta-card ta-design-card">
        <div class="ta-design-card-heading"><span class="ta-design-step">۱</span><div><h3>متن فرم</h3><p>عبارت‌های کوتاه و روشن به تکمیل ورود کمک می‌کنند.</p></div></div>
        <?php self::field('عنوان صفحه','s[title]',$s['title'],'text','مثلاً: ورود به حساب شما'); ?>
        <label class="ta-field"><span>توضیح کوتاه</span><textarea name="s[subtitle]" rows="2" maxlength="180" aria-describedby="ta-design-subtitle-help"><?php echo esc_textarea($s['subtitle']); ?></textarea><small id="ta-design-subtitle-help">یک جملهٔ کوتاه بگویید کاربر چه کاری انجام دهد.</small></label>
        <?php self::field('متن دکمهٔ اصلی','s[button]',$s['button'],'text','مثلاً: دریافت کد تأیید'); ?>
      </section>

      <section class="ta-card ta-design-card">
        <div class="ta-design-card-heading"><span class="ta-design-step">۲</span><div><h3>ظاهر فرم</h3><p>قالبی را انتخاب کنید که با سایت شما هماهنگ باشد.</p></div></div>
        <fieldset class="ta-theme-field"><legend>قالب نمایش</legend><div class="ta-themes" id="ta-design-choices">
          <?php foreach(['light'=>'روشن','dark'=>'تیره','split'=>'دو ستونه'] as $tosee_sms_v=>$tosee_sms_label): ?><label><input type="radio" name="s[theme]" value="<?php echo esc_attr($tosee_sms_v); ?>" <?php checked($s['theme'],$tosee_sms_v); ?>><span class="ta-swatch <?php echo esc_attr($tosee_sms_v); ?>"></span><b><?php echo esc_html($tosee_sms_label); ?></b></label><?php endforeach; ?>
        </div></fieldset>
        <div class="ta-design-color-field"><div class="ta-design-label"><b>رنگ اصلی</b><small>مشترک بین فرم ورود، حساب، سبد و پرداخت</small></div><div class="ta-design-color-controls"><label class="ta-color-picker"><span class="screen-reader-text">انتخاب رنگ اصلی</span><input type="color" name="s[accent]" value="<?php echo esc_attr($s['accent']); ?>"></label><input class="ta-color-value" type="text" name="ta_accent_hex" value="<?php echo esc_attr($s['accent']); ?>" aria-label="کد رنگ اصلی" dir="ltr" maxlength="7"><div class="ta-color-presets" aria-label="رنگ‌های پیشنهادی طوسی"><?php foreach(['#c9360b','#ff4c18','#275c4b','#3e5aa8','#272426'] as $tosee_sms_color): ?><button type="button" data-ta-color="<?php echo esc_attr($tosee_sms_color); ?>" aria-label="انتخاب رنگ <?php echo esc_attr($tosee_sms_color); ?>" style="--ta-preset:<?php echo esc_attr($tosee_sms_color); ?>"></button><?php endforeach; ?></div></div></div>
        <label class="ta-field ta-radius-field"><span>گردی گوشه‌ها <b><output data-ta-radius-value><?php echo (int)$s['radius']; ?></output> پیکسل</b></span><input type="range" name="s[radius]" min="0" max="40" step="1" value="<?php echo (int)$s['radius']; ?>" aria-label="گردی گوشه‌های فرم"><small><span>کم</span><span>زیاد</span></small></label>
      </section>

      <section class="ta-card ta-design-card ta-launcher-designer">
        <div class="ta-design-card-heading"><span class="ta-design-step">۳</span><div><h3>دکمهٔ ورود / عضویت و حساب من</h3><p>متن و ظاهر دکمهٔ هدر را مستقل از دکمهٔ داخل فرم تنظیم کنید.</p></div></div>
        <?php self::field('متن برای مهمان','s[launcher_label]',$s['launcher_label'],'text','مثلاً: ورود به حساب'); ?>
        <?php self::field('متن پس از ورود','s[launcher_account_label]',$s['launcher_account_label'],'text','مثلاً: حساب کاربری من؛ به صفحهٔ حساب لینک می‌شود.'); ?>
        <div class="ta-launcher-colors" hidden>
          <?php foreach(['launcher_bg'=>'پس‌زمینه','launcher_text'=>'رنگ متن','launcher_border'=>'حاشیه','launcher_hover'=>'پس‌زمینهٔ هاور','launcher_hover_text'=>'رنگ متن در هاور'] as $tosee_sms_key=>$tosee_sms_label): ?>
          <label><span><?php echo esc_html($tosee_sms_label); ?></span><input type="color" name="s[<?php echo esc_attr($tosee_sms_key); ?>]" value="<?php echo esc_attr($s[$tosee_sms_key]); ?>"></label>
          <?php endforeach; ?>
        </div>
        <label class="ta-field" hidden><span>گردی گوشه‌ها <output data-ta-launcher-radius><?php echo (int)$s['launcher_radius']; ?></output> پیکسل</span><input type="range" name="s[launcher_radius]" min="0" max="40" value="<?php echo (int)$s['launcher_radius']; ?>"></label>
        <div class="ta-launcher-preview" aria-label="پیش‌نمایش دکمه‌ها"><div><small>مهمان</small><button type="button" class="ts-launch" data-ta-launcher-guest>ورود / عضویت</button></div><div><small>واردشده</small><span class="ts-launch" data-ta-launcher-account>حساب کاربری من</span></div></div>
        <button type="button" class="button" data-ta-launcher-hover aria-pressed="false">نمایش حالت هاور</button>
        <label class="ta-field" for="ta-launcher-shortcode"><span>شورت‌کد خروجی</span><input id="ta-launcher-shortcode" type="text" value="[tosee_login_button]" readonly dir="ltr"><small>این شورت‌کد را در ویجت Shortcode هدر قرار دهید. متن و رنگ‌ها از تنظیمات ذخیره‌شده خوانده می‌شوند.</small></label>
        <p>حالت عادی برای همهٔ سایت‌هاست و سبد خرید و اعلان فروشگاه ندارد. اگر سایت فروشگاهی دارید، <a href="#tosee-shop-design">حالت فروشگاهی را اینجا فعال کنید</a> تا جایگزین همین دکمه شود.</p>
        <button type="button" class="button" data-ta-copy-text="ta-launcher-shortcode">کپی شورت‌کد</button>
      </section>

      <details class="ta-card ta-design-advanced"><summary><span><b>لوگو، تصویر و فونت</b><small>تنظیمات تکمیلی ظاهر</small></span></summary><div class="ta-design-advanced-body">
        <?php self::media_field('لوگوی فرم','logo',$s['logo'],'PNG یا WebP شفاف؛ لوگو بدون کشیدگی نمایش داده می‌شود.'); ?>
        <?php self::media_field('تصویر قالب دو ستونه','image',$s['image'],'فقط در قالب دو ستونه نمایش داده می‌شود. در موبایل پنهان است.'); ?>
        <?php self::field('نام فونت موجود در سایت','s[font]',$s['font'],'text','فونت آراد همراه افزونه است: ToseeArad, Tahoma, sans-serif'); ?>
      </div></details>

      <div class="ta-design-help"><span aria-hidden="true">i</span><p>فیلدهای نام، ایمیل و پذیرش قوانین را از بخش <a href="<?php echo esc_url(self::url('login')); ?>">ورود و عضویت</a> مدیریت کنید.</p></div>
    </div>

    <section class="ta-preview ta-preview-workspace" id="ta-preview-stage" aria-label="پیش‌نمایش فرم ورود">
      <div class="ta-preview-toolbar">
        <div><b>پیش‌نمایش فرم</b><small>بدون ارسال پیامک یا تغییر سایت</small></div>
        <div class="ta-preview-tools">
          <div class="ta-preview-switch" role="group" aria-label="اندازهٔ پیش‌نمایش"><button type="button" data-ta-preview-device="desktop" class="is-active" aria-pressed="true">دسکتاپ</button><button type="button" data-ta-preview-device="mobile" aria-pressed="false">موبایل</button></div>
          <div class="ta-preview-switch" role="group" aria-label="مرحلهٔ فرم"><button type="button" data-ta-preview-step="phone" class="is-active" aria-pressed="true">شماره</button><button type="button" data-ta-preview-step="code" aria-pressed="false">کد تأیید</button><?php if($s['allow_signup']): ?><button type="button" data-ta-preview-step="profile" aria-pressed="false">تکمیل اطلاعات</button><?php endif; ?></div>
        </div>
      </div>
      <div class="ta-preview-canvas" id="ta-preview-content"></div>
      <div class="ta-preview-footnote"><span><b aria-hidden="true">✓</b> پیش‌نمایش از فرم واقعی افزونه ساخته می‌شود.</span><span>برای اعمال تغییرات، ذخیره را بزنید.</span></div>
    </section>
  </div>
</section>

<section class="ta-card" id="tosee-shop-design"><?php if(class_exists("WooCommerce"))Tosee_SMS_Commerce_Header::controls();else echo "<h3>حالت فروشگاهی</h3><p>برای فعال‌سازی هدر خرید، ووکامرس باید فعال باشد. دکمهٔ عادی ورود مستقل باقی می‌ماند.</p>"; ?></section>
