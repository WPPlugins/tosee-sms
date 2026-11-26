<?php defined('ABSPATH') || exit; ?>
<div class="ti-studio" dir="rtl">
    <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
    if(isset($_GET['saved'])): ?><div class="notice notice-success"><p>تنظیمات ذخیره شد.</p></div><?php endif; ?>
    <form class="ti-settings" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="tosee_invoice_settings">
        <?php wp_nonce_field('tosee_invoice_settings'); ?>
        <section class="ta-card">
            <h3>اسناد سفارش</h3>
            <?php Tosee_SMS_Admin::check('enabled',$s['enabled'],'صدور و نمایش فاکتور خرید'); ?>
            <?php Tosee_SMS_Admin::check('label_enabled',$s['label_enabled'],'چاپ برچسب پستی در صفحهٔ سفارش مدیر'); ?>
            <label class="ta-field"><span>روش صدور</span><select name="mode">
                <?php foreach(['simple'=>'فاکتور ساده','complete'=>'صورتحساب کامل','choice'=>'انتخاب مشتری'] as $tosee_sms_key=>$tosee_sms_label): ?>
                <option value="<?php echo esc_attr($tosee_sms_key); ?>" <?php selected($s['mode'],$tosee_sms_key); ?>><?php echo esc_html($tosee_sms_label); ?></option>
                <?php endforeach; ?>
            </select><small>صورتحساب کامل، اطلاعات هویتی و مالی را نشان می‌دهد. ثبت مالیاتی انجام نمی‌شود.</small></label>
            <?php foreach(['invoice'=>'طرح فاکتور','label'=>'طرح برچسب پستی'] as $type=>$title): ?>
                <label class="ta-field"><span><?php echo esc_html($title); ?></span><select name="<?php echo esc_attr($type.'_theme'); ?>">
                    <?php foreach(self::themes($type) as $tosee_sms_key=>$tosee_sms_label): ?>
                    <option value="<?php echo esc_attr($tosee_sms_key); ?>" <?php selected(self::theme($type,$s[$type.'_theme']),$tosee_sms_key); ?>><?php echo esc_html($tosee_sms_label); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endforeach; ?>
        </section>
        <section class="ta-card">
            <h3>مشخصات فروشنده</h3>
            <?php foreach(['seller'=>'نام فروشنده','phone'=>'تلفن','address'=>'نشانی','postcode'=>'کدپستی','national'=>'شناسه ملی / کد ملی','economic'=>'کد اقتصادی','registration'=>'شماره ثبت','logo'=>'نشانی تصویر لوگو'] as $tosee_sms_key=>$tosee_sms_label)Tosee_SMS_Admin::field($tosee_sms_label,$tosee_sms_key,$s[$tosee_sms_key],$tosee_sms_key==='logo'?'url':'text'); ?>
        </section>
        <?php if(current_user_can('upload_files')): ?>
        <section class="ta-card">
            <h3>مهر و امضای فروشنده</h3>
            <p>اختیاری؛ PNG، JPG یا WebP. برای نتیجهٔ بهتر در چاپ، تصویر PNG شفاف بگذارید. این تصاویر روی فاکتور دیده می‌شوند و مثل دیگر تصاویر رسانهٔ وردپرس از نشانی فایل هم ممکن است قابل دسترسی باشند.</p>
            <?php foreach(['stamp'=>'مهر','signature'=>'امضا'] as $tosee_sms_key=>$tosee_sms_label): $tosee_sms_url=self::image($s[$tosee_sms_key.'_id']); ?>
                <div class="ti-upload" data-ti-upload="<?php echo esc_attr($tosee_sms_key); ?>">
                    <strong><?php echo esc_html($tosee_sms_label); ?></strong>
                    <input type="hidden" name="<?php echo esc_attr($tosee_sms_key.'_id'); ?>" value="<?php echo absint($s[$tosee_sms_key.'_id']); ?>">
                    <img alt="<?php echo esc_attr($tosee_sms_label.' فروشنده'); ?>" <?php if($tosee_sms_url): ?>src="<?php echo esc_url($tosee_sms_url); ?>"<?php else: ?>hidden<?php endif; ?>>
                    <div><button type="button" class="button" data-ti-pick>انتخاب یا بارگذاری <?php echo esc_html($tosee_sms_label); ?></button>
                        <button type="button" class="button" data-ti-clear <?php echo $tosee_sms_url?'':'hidden'; ?>>حذف تصویر</button></div>
                </div>
            <?php endforeach; ?>
            <p class="ta-muted" role="status" data-ti-upload-status></p>
        </section>
        <?php endif; ?>
        <details class="ta-card ti-sms"><summary>پیامک فاکتور</summary>
            <?php Tosee_SMS_Admin::field('نام الگوی اختیاری پیامک فاکتور','sms_template',$s['sms_template']);Tosee_SMS_Admin::feature_example('invoice'); ?>
            <p>پیامک بعد از پرداخت موفق ارسال می‌شود. پیوند فاکتور ۷ روز اعتبار دارد.</p>
        </details>
        <?php submit_button('ذخیره تنظیمات'); ?>
    </form>
    <section class="ti-preview ta-card" aria-labelledby="ti-preview-title">
        <header><h3 id="ti-preview-title">پیش‌نمایش سند</h3><p>نمونهٔ چاپی با اطلاعات فرضی؛ تغییرات همین فرم را پیش از ذخیره می‌بینید.</p></header>
        <?php $tosee_sms_active=$s['mode']==='complete'?'complete':'simple'; ?>
        <div class="ti-preview-tabs" role="group" aria-label="نوع سند">
            <?php foreach(['simple'=>'فاکتور ساده','complete'=>'صورتحساب کامل','label'=>'برچسب پستی'] as $tosee_sms_key=>$tosee_sms_label): ?>
                <button type="button" class="button" data-ti-switch="<?php echo esc_attr($tosee_sms_key); ?>" aria-pressed="<?php echo $tosee_sms_key===$tosee_sms_active?'true':'false'; ?>" aria-controls="ti-preview-<?php echo esc_attr($tosee_sms_key); ?>"><?php echo esc_html($tosee_sms_label); ?></button>
            <?php endforeach; ?>
        </div>
        <?php foreach(['simple','complete','label'] as $tosee_sms_kind): ?>
            <div class="ti-preview-panel" id="ti-preview-<?php echo esc_attr($tosee_sms_kind); ?>" data-ti-preview="<?php echo esc_attr($tosee_sms_kind); ?>" <?php echo $tosee_sms_active===$tosee_sms_kind?'':'hidden'; ?>>
                <?php self::sheet(self::preview_data($s,$tosee_sms_kind),$tosee_sms_kind==='label'?'label':'invoice','۱۰۴۲',true); ?>
            </div>
        <?php endforeach; ?>
        <p class="ta-muted">طرح و تصاویر روی فاکتورهای جدید ثبت می‌شوند. تنظیم برچسب برای چاپ‌های بعدی اعمال می‌شود.</p>
    </section>
</div>
