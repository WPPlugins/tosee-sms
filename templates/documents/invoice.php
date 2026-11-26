<?php
defined('ABSPATH') || exit;
$tosee_sms_seller=$d['seller'];$tosee_sms_buyer=$d['buyer'];$tosee_sms_full=!empty($d['full']);
$tosee_sms_store=self::seller_brand($tosee_sms_seller);
$tosee_sms_store_name=$preview?(($tosee_sms_seller['seller']??'')?:'فروشگاه نمونه'):$tosee_sms_store;
$tosee_sms_brand_image=$tosee_sms_seller['logo']??'';
$tosee_sms_party_fields=['address'=>'نشانی','postcode'=>'کدپستی','national'=>'شناسه ملی / کد ملی','economic'=>'کد اقتصادی','registration'=>'شماره ثبت'];
$tosee_sms_line=function($tosee_sms_label,$tosee_sms_value,$tosee_sms_key='')use($preview){
    if((string)$tosee_sms_value===''&&!$preview)return;
    $attr=$preview&&$tosee_sms_key!==''?' data-ti-row="'.esc_attr($tosee_sms_key).'"':'';
    $hidden=$preview&&$tosee_sms_key!==''&&(string)$tosee_sms_value===''?' hidden':'';
    echo '<div class="ti-fact"'.esc_attr($attr).esc_attr($hidden).'><dt>'.esc_html((string)($tosee_sms_label)).'</dt><dd'.($attr?' data-ti-value="'.esc_attr($tosee_sms_key).'"':'').'>'.esc_html((string)($tosee_sms_value)).'</dd></div>';
};
?>
<article class="ti-document ti-invoice" data-ti-theme="<?php echo esc_attr($theme); ?>" aria-label="<?php echo $tosee_sms_full?'صورتحساب کامل فروش':'فاکتور خرید'; ?>">
    <?php if($preview): ?><p class="ti-sample">پیش‌نمایش با اطلاعات نمونه</p><?php endif; ?>
    <header class="ti-head">
        <div class="ti-brand">
            <?php if($tosee_sms_brand_image||$preview): ?><img class="ti-logo" alt="لوگوی فروشگاه" <?php if($tosee_sms_brand_image): ?>src="<?php echo esc_url($tosee_sms_brand_image); ?>"<?php else: ?>hidden<?php endif; ?><?php if($preview): ?> data-ti-image="logo"<?php endif; ?>><?php endif; ?>
            <b<?php if($preview): ?> data-ti-value="seller"<?php endif; ?>><?php echo esc_html((string)($tosee_sms_store_name)); ?></b>
            <h1><?php echo $tosee_sms_full?'صورتحساب کامل فروش':'فاکتور خرید'; ?></h1>
        </div>
        <dl class="ti-meta">
            <?php $tosee_sms_line('شماره سند',$d['number']);$tosee_sms_line('شماره سفارش',$order_number);$tosee_sms_line('تاریخ صدور',Tosee_SMS_Calendar::display('Y/m/d',$d['date'])); ?>
        </dl>
    </header>
    <div class="ti-parties">
        <section class="ti-party"><h2>فروشنده</h2>
            <dl>
                <?php $tosee_sms_line('نام',$tosee_sms_store_name,'seller');$tosee_sms_line('تلفن',$tosee_sms_seller['phone']??'','phone');
                if($tosee_sms_full)foreach($tosee_sms_party_fields as $tosee_sms_key=>$tosee_sms_label)$tosee_sms_line($tosee_sms_label,$tosee_sms_seller[$tosee_sms_key]??'',$tosee_sms_key); ?>
            </dl>
        </section>
        <section class="ti-party"><h2><?php echo $tosee_sms_full&&$tosee_sms_buyer['type']==='legal'?'خریدار حقوقی':'خریدار'; ?></h2>
            <dl>
                <?php $tosee_sms_line('نام',$tosee_sms_buyer['name']);$tosee_sms_line('تلفن',$tosee_sms_buyer['phone']);
                if($tosee_sms_full){
                    $tosee_sms_line('شرکت',$tosee_sms_buyer['company']);$tosee_sms_line('نشانی',$tosee_sms_buyer['address']);$tosee_sms_line('کدپستی',$tosee_sms_buyer['postcode']??'');
                    foreach($tosee_sms_buyer['ids'] as $tosee_sms_label=>$tosee_sms_value)if($tosee_sms_value!=='')$tosee_sms_line($tosee_sms_label,$tosee_sms_value);
                } ?>
            </dl>
        </section>
    </div>
    <div class="ti-table-scroll" role="region" aria-label="اقلام فاکتور" tabindex="0">
        <table class="ti-items">
            <thead><tr>
                <th scope="col" class="ti-num">ردیف</th><th scope="col">شرح کالا</th><th scope="col" class="ti-num">تعداد</th>
                <?php if($tosee_sms_full): ?><th scope="col">قبل از تخفیف</th><th scope="col">تخفیف</th><th scope="col">مالیات</th><?php endif; ?>
                <th scope="col">جمع</th>
            </tr></thead>
            <tbody>
            <?php foreach($d['items'] as $tosee_sms_index=>$tosee_sms_item): ?>
                <tr>
                    <td class="ti-num"><?php echo esc_html((string)($tosee_sms_index+1)); ?></td><td><?php echo esc_html((string)($tosee_sms_item['name'])); ?></td><td class="ti-num"><?php echo esc_html((string)($tosee_sms_item['qty'])); ?></td>
                    <?php if($tosee_sms_full)foreach([$tosee_sms_item['subtotal'],(float)$tosee_sms_item['subtotal']-(float)$tosee_sms_item['total'],$tosee_sms_item['tax']] as $tosee_sms_amount)echo '<td class="ti-price">'.wp_kses_post(wc_price($tosee_sms_amount,['currency'=>$d['currency']])).'</td>'; ?>
                    <td class="ti-price"><?php echo wp_kses_post(wc_price((float)$tosee_sms_item['total']+(float)$tosee_sms_item['tax'],['currency'=>$d['currency']])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="ti-bottom">
        <div class="ti-payment">
            <dl><?php $tosee_sms_line('روش پرداخت',$d['payment']); ?></dl>
            <?php if($order&&$order->get_total_refunded()>0): ?><p>بازپرداخت ثبت‌شده: <?php echo wp_kses_post(wc_price($order->get_total_refunded(),['currency'=>$d['currency']])); ?>؛ مبالغ سند اصلی حفظ شده‌اند.</p><?php endif; ?>
            <?php if($order&&class_exists('Tosee_Delivery_Checkout'))Tosee_Delivery_Checkout::display($order); ?>
        </div>
        <table class="ti-totals" aria-label="جمع مبالغ"><?php foreach($d['totals'] as $tosee_sms_row)echo '<tr><th scope="row">'.esc_html((string)($tosee_sms_row['label'])).'</th><td>'.wp_kses_post($tosee_sms_row['value']).'</td></tr>'; ?></table>
    </div>
    <?php if($tosee_sms_full||$preview||!empty($d['stamp'])||!empty($d['signature'])): ?>
    <footer class="ti-signatures"<?php if(!$tosee_sms_full&&$preview): ?> data-ti-optional-signatures<?php endif; ?><?php if(!$tosee_sms_full&&empty($d['stamp'])&&empty($d['signature'])): ?> hidden<?php endif; ?>>
        <div><b>مهر و امضای فروشنده</b><div class="ti-marks">
            <?php foreach(['stamp'=>'مهر فروشنده','signature'=>'امضای فروشنده'] as $tosee_sms_key=>$tosee_sms_alt)if($preview||!empty($d[$tosee_sms_key])): ?>
                <img alt="<?php echo esc_attr($tosee_sms_alt); ?>" <?php if(!empty($d[$tosee_sms_key])): ?>src="<?php echo esc_url($d[$tosee_sms_key]); ?>"<?php else: ?>hidden<?php endif; ?><?php if($preview): ?> data-ti-image="<?php echo esc_attr($tosee_sms_key); ?>"<?php endif; ?>>
            <?php endif; ?>
        </div></div>
        <?php if($tosee_sms_full): ?><div><b>امضای خریدار</b></div><?php endif; ?>
    </footer>
    <?php endif; ?>
    <?php if($tosee_sms_full): ?><p class="ti-note">نسخهٔ چاپی صورتحساب فروش؛ در سامانهٔ مؤدیان ثبت نشده است.</p><?php endif; ?>
</article>
