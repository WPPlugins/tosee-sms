<?php defined('ABSPATH') || exit; ?>
<section data-ta-panel="overview">
  <div class="ta-hero" id="ta-tour-welcome"><span class="ta-eyebrow">مرکز پیامک فروشگاه</span><h2>پیامک‌های فروشگاه شما</h2><p>ورود مشتری و اطلاع‌رسانی سفارش‌ها را از یک‌جا مدیریت کنید.</p><button type="button" data-ta-tab="setup" class="ta-cta">وضعیت اتصال و راه‌اندازی</button></div>
  <div class="ta-dashboard-actions" aria-label="دسترسی سریع">
    <button type="button" data-ta-tab="login"><span class="ta-action-icon" aria-hidden="true">۱</span><span><b>ورود مشتری</b><small>عضویت و فیلدهای حساب</small></span><i aria-hidden="true">←</i></button>
    <button type="button" data-ta-tab="design"><span class="ta-action-icon" aria-hidden="true">۲</span><span><b>طراحی فرم</b><small>پیش‌نمایش و ظاهر ورود</small></span><i aria-hidden="true">←</i></button>
    <button type="button" data-ta-tab="notifications"><span class="ta-action-icon" aria-hidden="true">۳</span><span><b>اعلان سفارش</b><small>پیام‌های مشتری و مدیر</small></span><i aria-hidden="true">←</i></button>
    <button type="button" data-ta-tab="logs"><span class="ta-action-icon" aria-hidden="true">۴</span><span><b>گزارش ارسال</b><small>وضعیت و خطاهای پیامک</small></span><i aria-hidden="true">←</i></button>
  </div>
  <?php Tosee_SMS_Admin_Loading::region('sales-overview');Tosee_SMS_Sales_Admin::readiness($s); ?>
  <details class="ta-overview-accordion"><summary><span><b>راهنمای تنظیم افزونه</b><small>اتصال، ورود مشتری و اعلان سفارش</small></span><i aria-hidden="true"></i></summary><?php Tosee_SMS_Growth_Admin::wizard($s); ?></details>
  <section class="ta-dashboard-messages" aria-labelledby="ta-message-summary"><div class="ta-dashboard-section-title"><div><h3 id="ta-message-summary">پیامک‌های امروز</h3><p>وضعیت صف و پاسخ سرویس پیامکی</p></div><button type="button" class="button" data-ta-tab="logs">گزارش کامل</button></div>
    <?php Tosee_SMS_Admin_Loading::region('sms-summary'); ?>
  </section>
  <details class="ta-overview-accordion"><summary><span><b>قرار دادن فرم ورود در سایت</b><small>شورت‌کد و توضیح اتصال به حساب ووکامرس</small></span><i aria-hidden="true"></i></summary><div class="ta-overview-accordion-body"><p>شورت‌کد <code>[tosee_login]</code> یا دکمهٔ پاپ‌آپ <code>[tosee_login_button]</code> را در صفحه قرار دهید.</p><p>فرم ورود به حساب ووکامرس خودکار اضافه می‌شود. برای اتصال شماره به حساب قدیمی، مشتری ابتدا با رمز وارد می‌شود و شماره را از فرم طوسی تأیید می‌کند.</p><button type="button" class="button" data-ta-tab="design">تنظیم فرم ورود</button></div></details>
  <details class="ta-overview-accordion"><summary><span><b>اتصال‌های سایت</b><small>وضعیت ووکامرس و المنتور پرو</small></span><i aria-hidden="true"></i></summary><div class="ta-overview-accordion-body"><p>ووکامرس: <b><?php echo class_exists('WooCommerce')?'در دسترس':'نصب نشده'; ?></b> · فرم المنتور پرو: <b><?php echo defined('ELEMENTOR_PRO_VERSION')?'در دسترس':'نصب نشده'; ?></b></p><p class="ta-muted">رزرو، آموزش و بیمه در این نسخه اتصال اختصاصی ندارند. الگوهای اعلان باید در حساب پیامکی همین سایت تأیید شده باشند.</p></div></details>
</section>
