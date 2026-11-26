<?php defined('ABSPATH') || exit; ?>
<section data-ta-panel="notifications"><div class="ta-card ta-order-notifications"><h3>پیامک‌های سفارش</h3><p class="ta-muted">پیام‌های مشتری و مدیر مستقل‌اند؛ هر کدام الگو، متغیرها و کلید فعال‌سازی خودش را دارد. هر رویداد برای هر سفارش یک بار صف می‌شود.</p>
              <div class="ta-recipient-tabs" role="tablist" aria-label="گیرنده پیامک سفارش">
                <button type="button" role="tab" id="ta-tab-customer" aria-controls="ta-panel-customer" aria-selected="true" data-ta-audience="customer">پیامک مشتری</button>
                <button type="button" role="tab" id="ta-tab-admin" aria-controls="ta-panel-admin" aria-selected="false" tabindex="-1" data-ta-audience="admin">پیامک مدیر</button>
              </div>
              <div id="ta-panel-customer" role="tabpanel" aria-labelledby="ta-tab-customer" data-ta-audience-panel="customer">
                <div class="ta-recipient-heading" id="ta-customer-notifications"><h4>خبرهای سفارش برای مشتری</h4><p>گیرنده: شمارهٔ صورتحساب همان سفارش. ثبت سفارش به معنی پرداخت موفق نیست.</p></div>
                <?php foreach(Tosee_SMS_Core::events('customer')as$tosee_sms_key=>$tosee_sms_label)self::rule('s[rules]['.$tosee_sms_key.']',$tosee_sms_label,$s['rules'][$tosee_sms_key]??[],false,$tosee_sms_key); ?>
              </div>
              <div id="ta-panel-admin" role="tabpanel" aria-labelledby="ta-tab-admin" data-ta-audience-panel="admin" hidden>
                <div class="ta-recipient-heading" id="ta-admin-notifications"><h4>خبرهای فروشگاه برای مدیر</h4><p>گیرنده: شمارهٔ مدیر در کادر زیر؛ این پیام‌ها برای مشتری ارسال نمی‌شوند.</p></div>
                <div class="ta-admin-contact"><?php echo '<label class="ta-field"><span>شماره‌های مدیر فروشگاه</span><textarea name="s[admin_phone]" rows="3" dir="ltr">'.esc_textarea($s['admin_phone']).'</textarea><small>حداکثر ۱۰ شماره؛ هر شماره در یک خط یا با ویرگول. برای اعلان مدیر و فرم‌های با گیرندهٔ مدیر استفاده می‌شود.</small></label>'; ?></div>
                <?php foreach(Tosee_SMS_Core::events('admin')as$tosee_sms_key=>$tosee_sms_label)self::rule('s[rules]['.$tosee_sms_key.']',$tosee_sms_label,$s['rules'][$tosee_sms_key]??[],false,$tosee_sms_key); ?>
              </div>
            </div><?php Tosee_SMS_Form_Admin::panel($s); ?></section>