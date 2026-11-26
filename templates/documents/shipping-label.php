<?php
defined('ABSPATH') || exit;
$tosee_sms_seller=$d['seller'];$tosee_sms_buyer=$d['buyer'];
$tosee_sms_brand_image=$tosee_sms_seller['logo']??'';
$tosee_sms_store_name=$preview?(($tosee_sms_seller['seller']??'')?:'فروشگاه نمونه'):self::seller_brand($tosee_sms_seller);
?>
<article class="ti-document ti-label" data-ti-theme="<?php echo esc_attr($theme); ?>" aria-label="برچسب ارسال">
    <?php if($preview): ?><p class="ti-sample">پیش‌نمایش با اطلاعات نمونه</p><?php endif; ?>
    <header class="ti-head">
        <div class="ti-brand">
            <?php if($tosee_sms_brand_image||$preview): ?><img class="ti-logo" alt="لوگوی فروشگاه" <?php if($tosee_sms_brand_image): ?>src="<?php echo esc_url($tosee_sms_brand_image); ?>"<?php else: ?>hidden<?php endif; ?><?php if($preview): ?> data-ti-image="logo"<?php endif; ?>><?php endif; ?>
            <h1>برچسب ارسال</h1>
        </div>
        <b>سفارش <bdi><?php echo esc_html((string)($d['number'])); ?></bdi></b>
    </header>
    <div class="ti-parties">
        <section class="ti-party ti-receiver"><h2>گیرنده</h2><b><?php echo esc_html((string)($tosee_sms_buyer['name'])); ?></b>
            <p class="ti-address"><?php echo esc_html((string)($tosee_sms_buyer['address'])); ?></p>
            <div class="ti-contact"><span>کدپستی: <bdi><?php echo esc_html((string)($tosee_sms_buyer['postcode'])); ?></bdi></span><span>تلفن: <bdi><?php echo esc_html((string)($tosee_sms_buyer['phone'])); ?></bdi></span></div>
        </section>
        <section class="ti-party ti-sender"><h2>فرستنده</h2><b<?php if($preview): ?> data-ti-value="seller"<?php endif; ?>><?php echo esc_html((string)($tosee_sms_store_name)); ?></b>
            <p class="ti-address"<?php if($preview): ?> data-ti-value="address"<?php endif; ?>><?php echo esc_html((string)($tosee_sms_seller['address']??'')); ?></p>
            <div class="ti-contact"><span>کدپستی: <bdi<?php if($preview): ?> data-ti-value="postcode"<?php endif; ?>><?php echo esc_html((string)($tosee_sms_seller['postcode']??'')); ?></bdi></span><span>تلفن: <bdi<?php if($preview): ?> data-ti-value="phone"<?php endif; ?>><?php echo esc_html((string)($tosee_sms_seller['phone']??'')); ?></bdi></span></div>
        </section>
    </div>
    <footer class="ti-label-foot">
        <div><span>روش ارسال: <?php echo esc_html((string)($d['shipping']?:'—')); ?></span><span>روش پرداخت: <?php echo esc_html((string)($d['payment']?:'—')); ?></span></div>
        <div class="ti-code"><?php echo wp_kses(self::barcode($d['barcode_id']),[
    'svg'=>['class'=>true,'role'=>true,'aria-label'=>true,'xmlns'=>true,'viewbox'=>true],
    'rect'=>['x'=>true,'y'=>true,'width'=>true,'height'=>true],
]); ?><small>شناسهٔ داخلی سفارش: <bdi><?php echo esc_html((string)($d['barcode_id'])); ?></bdi></small></div>
    </footer>
</article>
