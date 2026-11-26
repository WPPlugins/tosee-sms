<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Growth_Admin {
    static function clean($raw,$kind,$previous=[]) {
        $raw=is_array($raw)?$raw:[];$defaults=Tosee_SMS_Core::defaults()[$kind];
        $s=['enabled'=>empty($raw['enabled'])?0:1,'template'=>Tosee_SMS_Admin::str($raw,'template'),'map'=>[]];
        $sources=['reference','link','full_name',''];
        foreach(['token','token2','token3','token10','token20'] as $token) {
            $v=Tosee_SMS_Admin::str((array)($raw['map']??[]),$token,$defaults['map'][$token]??'');
            $s['map'][$token]=in_array($v,$sources,true)?$v:'';
        }
        $error=Tosee_SMS_Admin::mapping_error($s['map'],$previous,self::sources());
        if($error)return Tosee_SMS_Core::error('token_mapping',$error);
        if($kind==='recovery') $s['delay']=max(10,min(10080,(int)($raw['delay']??60)));
        else {
            $s['rules']=[];
            foreach(array_slice((array)($raw['rules']??[]),0,5) as $r) {
                $r=is_array($r)?$r:[];
                $ids=array_values(array_filter(array_unique(array_map('absint',explode(',',Tosee_SMS_Core::digits(Tosee_SMS_Admin::str($r,'ids')))))));
                $s['rules'][]=['enabled'=>empty($r['enabled'])||!$ids?0:1,'type'=>Tosee_SMS_Admin::str($r,'type')==='category'?'category':'product',
                    'ids'=>implode(',',array_slice($ids,0,50)),'days'=>max(1,min(365,(int)($r['days']??30)))];
            }
        }
        if($s['enabled']) {
            if(!in_array('link',$s['map'],true)) return Tosee_SMS_Core::error('link','برای پیگیری خرید، متغیر لینک را به الگو متصل کنید.');
            $url=add_query_arg('tsr',str_repeat('a',40),home_url('/'));
            $values=Tosee_SMS_Notifications::map($s['map'],['reference'=>'123','link'=>$url,'full_name'=>'نگار']);
            $valid=Tosee_SMS_Gateway::validate($s['template'],$values);if(is_wp_error($valid)) return $valid;
            if(!class_exists('WooCommerce')) return Tosee_SMS_Core::error('woo','برای فعال‌سازی پیگیری خرید، ووکامرس باید فعال باشد.');
        }
        return $s;
    }
    static function wizard($s) {
        $tested=Tosee_SMS_Admin::tested($s['otp_template']);
        $rules=array_filter((array)$s['rules'],fn($r)=>!empty($r['enabled']));
        $steps=[['setup','۱. اتصال و آزمون',$tested?'اتصال فعلی با موفقیت آزمایش شده':'آزمون اتصال را کامل کنید',$tested],
            ['setup','۲. ورود و عضویت',$s['enabled']?'ورود پیامکی فعال است':'در صفحهٔ اتصال، ورود را فعال کنید',!!$s['enabled']],
            ['notifications','۳. اعلان‌ها',$rules?'اعلان‌های فروشگاه تنظیم شده':'رویدادهای موردنیاز را انتخاب کنید',!!$rules]];
        echo '<div class="ta-wizard" id="ta-setup-wizard" aria-label="وضعیت راه‌اندازی">';
        foreach($steps as [$tab,$title,$text,$done]) echo '<button type="button" data-ta-tab="'.esc_attr($tab).'" data-complete="'.($done?'1':'0').'"><b>'.esc_html($title).'</b><small>'.esc_html($text).'</small><span>'.($done?'انجام شده':'نیاز به تنظیم').'</span></button>';
        echo '</div>';
    }
    static function panel($s) {
        ?><section data-ta-panel="growth">
        <div class="ta-card" id="ta-recovery-settings"><h3>بازیابی سبد خرید رهاشده</h3><p>بعد از آخرین فعالیت checkout و تغییر سبد، یادآوری اول و در صورت فعال‌سازی مراحل بعدی ارسال می‌شوند. شمارهٔ مهمان فقط از فیلد موبایل پرداخت گرفته می‌شود؛ نام متغیر پیام برای مهمان «کاربر» است. با ثبت سفارش، پیگیری همان سبد متوقف می‌شود.</p>
        <?php Tosee_SMS_Admin::check('s[recovery][enabled]',$s['recovery']['enabled'],'فعال‌سازی بازیابی سبد');Tosee_SMS_Admin::field('زمان انتظار پس از آخرین تغییر سبد (دقیقه)','s[recovery][delay]',$s['recovery']['delay'],'number','حداقل ۱۰ دقیقه، حداکثر ۷ روز.');self::pattern('recovery',$s['recovery']);Tosee_SMS_Automation_Admin::recovery($s); ?>
        <p class="ta-muted">لینک زمان‌دار، اقلام قابل خرید را با قیمت و موجودی فعلی به سبد اضافه می‌کند؛ سبد فعلی پاک نمی‌شود. اقلام دارای افزودنی یا پیکربندی اختصاصی ممکن است نیاز به اتصال توسعه‌دهنده داشته باشند.</p></div>
        <div class="ta-card"><h3>یادآوری خرید مجدد</h3><p>برای محصولات مصرفی مشخص کنید چند روز بعد از پرداخت موفق یادآوری ارسال شود. سفارش‌های لغوشده، بازپرداخت‌شده و خرید مجدد همان محصول، پیگیری قبلی را متوقف می‌کنند. این قابلیت پیام تبلیغاتی را بدون مجوز سرویس به پیام خدماتی تبدیل نمی‌کند.</p>
        <?php Tosee_SMS_Admin::check('s[repeat][enabled]',$s['repeat']['enabled'],'فعال‌سازی یادآوری خرید مجدد');self::pattern('repeat',$s['repeat']); ?>
        <h4>قواعد محصول و دسته‌بندی</h4><p class="ta-muted">حداکثر پنج قاعده؛ اولین قاعدهٔ منطبق ملاک است. شناسه‌ها را با ویرگول انگلیسی جدا کنید. مثال: شناسهٔ محصول قهوه ۱۲۳، فاصلهٔ خرید ۳۰ روز. فقط پرداخت‌های پس از فعال‌سازی برنامه‌ریزی می‌شوند.</p><div class="ta-growth-rules">
        <?php for($i=0;$i<5;$i++): $r=$s['repeat']['rules'][$i]??['enabled'=>0,'type'=>'product','ids'=>'','days'=>30];$name='s[repeat][rules]['.$i.']'; ?>
        <div class="ta-growth-row"><?php Tosee_SMS_Admin::check($name.'[enabled]',$r['enabled'],'فعال'); ?><label class="ta-field"><span>نوع قاعده</span><select name="<?php echo esc_attr($name.'[type]'); ?>"><option value="product">محصول</option><option value="category" <?php selected($r['type'],'category'); ?>>دسته‌بندی</option></select></label><?php Tosee_SMS_Admin::field('شناسه‌ها',$name.'[ids]',$r['ids']);Tosee_SMS_Admin::field('فاصله (روز)',$name.'[days]',$r['days'],'number'); ?></div>
        <?php endfor; ?></div></div></section><?php
    }
    static function sources(){return ['reference'=>'شناسه پیگیری','link'=>'لینک اختصاصی','full_name'=>'نام مشتری'];}
    static function pattern($kind,$r) {
        $name='s['.$kind.']';Tosee_SMS_Admin::field('نام الگوی تأییدشده',$name.'[template]',$r['template']);
        Tosee_SMS_Admin::mapping_fields($name,$r['map'],self::sources());
        Tosee_SMS_Admin::feature_example($kind);
    }
    static function reports() {
        global $wpdb;$t=Tosee_SMS_Core::table('journeys');$out=Tosee_SMS_Core::table('outbox');$since=time()-30*DAY_IN_SECONDS;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles current cart recovery and reminder counts; use the database directly to preserve current state and SQL semantics.
        $stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total,SUM(opened_at>0) opened,SUM(restored_at>0) restored,SUM(converted_order>0) converted FROM %i WHERE updated_at>=%d",$t,$since));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles current cart recovery and reminder counts; use the database directly to preserve current state and SQL semantics.
        $delivered=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE delivery=10 AND status='accepted' AND created_at>=%s",$out,gmdate('Y-m-d H:i:s',$since)));
        echo '<div class="ta-card"><h3>نتیجهٔ پیگیری در ۳۰ روز اخیر</h3><div class="ta-stats">';
        foreach(['پیامک تحویل‌شده'=>$delivered,'لینک بازشده'=>(int)($stats->opened??0),'ادامه خرید تأییدشده'=>(int)($stats->restored??0),'سفارش پرداخت‌شده پس از بازگشت'=>(int)($stats->converted??0)] as $label=>$n) echo '<div><small>'.esc_html($label).'</small><strong>'.esc_attr($n).'</strong></div>';
        echo '</div><p class="ta-muted">تحویل، فقط پس از دریافت رسید سرویس ثبت می‌شود. بازشدن لینک ممکن است توسط پیش‌نمایش پیام یا ربات رخ دهد؛ ادامه خرید فقط با زدن دکمهٔ صفحهٔ مقصد ثبت می‌شود. سفارش پس از بازگشت به معنی اثبات اثر پیامک بر خرید نیست. آمار پیگیری بر اساس آخرین فعالیت است؛ تعداد پیامک‌های تحویل‌شده شامل همهٔ ارسال‌های ۳۰ روز اخیر است.</p><div class="ta-table-scroll"><table class="ta-logs"><thead><tr><th>پیگیری</th><th>گیرنده</th><th>وضعیت</th><th>بازگشت</th><th>سفارش پس از بازگشت</th></tr></thead><tbody>';
        $labels=['watching'=>'در انتظار موعد','queued'=>'در صف','notified'=>'پیام پذیرفته شد','restored'=>'ادامه خرید','converted'=>'خرید پس از بازگشت','ordered'=>'سفارش ثبت شد؛ پیگیری متوقف','cancelled'=>'لغوشده','failed'=>'ناموفق','uncertain'=>'ارسال نامشخص؛ بدون تکرار خودکار','expired'=>'منقضی'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles current cart recovery and reminder counts; use the database directly to preserve current state and SQL semantics.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE updated_at>=%d ORDER BY updated_at DESC LIMIT 50",$t,$since));
        foreach($rows as $r) {
            $converted=$r->converted_order&&function_exists('wc_get_order')?wc_get_order($r->converted_order):null;
            echo '<tr><td>'.esc_html(($r->kind==='cart'?'سبد رهاشده':'خرید مجدد').' #'.$r->id).'</td><td dir="ltr">'.esc_html($r->phone?substr($r->phone,0,4).'***'.substr($r->phone,-4):'—').'</td><td>'.esc_html($labels[$r->status]??$r->status).'</td><td>'.($r->restored_at?'تأیید شده':($r->opened_at?'لینک باز شده':'—')).'</td><td>';
            if($converted) echo '<a href="'.esc_url($converted->get_edit_order_url()).'">#'.esc_html($converted->get_order_number()).'</a> · '.($converted->is_paid()?'پرداخت‌شده':'وضعیت پرداخت تغییر کرده');else echo '—';
            echo '</td></tr>';
        }
        if(!$rows) echo '<tr><td colspan="5">هنوز پیگیری ثبت نشده است.</td></tr>';
        echo '</tbody></table></div></div>';
    }
}
