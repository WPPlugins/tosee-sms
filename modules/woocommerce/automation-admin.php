<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Automation_Admin {
    static function clean(&$s,$raw,$current=[]) {
        $s['recovery_checkout']=empty($raw['recovery_checkout'])?0:1;
        $s['reminder_daily_limit']=max(1,min(3,(int)($raw['reminder_daily_limit']??1)));
        $quiet=is_array($raw['quiet']??null)?$raw['quiet']:[];
        $s['quiet']=['enabled'=>empty($quiet['enabled'])?0:1,'start'=>Tosee_SMS_Admin::str($quiet,'start','09:00'),'end'=>Tosee_SMS_Admin::str($quiet,'end','21:00')];
        foreach(['start','end'] as $key)if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$s['quiet'][$key]))return Tosee_SMS_Core::error('quiet','ساعت مجاز ارسال معتبر نیست.');
        if($s['quiet']['enabled']&&$s['quiet']['start']===$s['quiet']['end'])return Tosee_SMS_Core::error('quiet','شروع و پایان بازهٔ مجاز نباید یکسان باشند.');
        $s['stock']=self::pattern_clean((array)($raw['stock']??[]),['product_id','product_name','link'],Tosee_SMS_Core::defaults()['stock'],$current['stock']['map']??[]);
        if(is_wp_error($s['stock']))return $s['stock'];
        $stages=[];$last=(int)$s['recovery']['delay'];
        foreach(array_slice((array)($raw['recovery']['stages']??[]),0,2) as $i=>$r) {
            $r=is_array($r)?$r:[];$stage=self::pattern_clean($r,['reference','link','full_name'],Tosee_SMS_Core::defaults()['recovery'],$current['recovery']['stages'][$i]['map']??[]);if(is_wp_error($stage))return $stage;
            $stage['delay']=max(10,min(10080,(int)($r['delay']??1440)));
            if($stage['enabled']){if($stage['delay']<$last+($s['limits']['stage_gap']??60))return Tosee_SMS_Core::error('stages','فاصلهٔ مراحل فعال باید با حداقل فاصلهٔ انتخابی در محدودیت‌ها سازگار باشد؛ زمان هر مرحله از آخرین تغییر سبد محاسبه می‌شود.');$last=$stage['delay'];if(!in_array('link',$stage['map'],true))return Tosee_SMS_Core::error('stages','لینک اختصاصی باید در الگوی هر یادآوری فعال وجود داشته باشد.');}
            $stages[]=$stage;
        }
        $s['recovery']['stages']=$stages;
        $phone_raw=isset($raw['admin_phone'])&&is_scalar($raw['admin_phone'])?sanitize_textarea_field((string)$raw['admin_phone']):'';
        $parts=preg_split('/[,،;\r\n]+/u',$phone_raw,-1,PREG_SPLIT_NO_EMPTY);if(count($parts)>10)return Tosee_SMS_Core::error('phones','حداکثر ۱۰ شمارهٔ مدیر مجاز است.');
        foreach($parts as $part)if(!Tosee_SMS_Core::phone(trim($part)))return Tosee_SMS_Core::error('phones','یکی از شماره‌های مدیر معتبر نیست.');
        $s['admin_phone']=implode(',',Tosee_SMS_Core::admin_phones($phone_raw));return true;
    }
    static function pattern_clean($raw,$sources,$defaults,$previous=[]) {
        $r=['enabled'=>empty($raw['enabled'])?0:1,'template'=>Tosee_SMS_Admin::str($raw,'template'),'map'=>[]];
        foreach(['token','token2','token3','token10','token20'] as $k){$v=Tosee_SMS_Admin::str((array)($raw['map']??[]),$k,$defaults['map'][$k]??'');$r['map'][$k]=in_array($v,$sources,true)?$v:'';}
        $error=Tosee_SMS_Admin::mapping_error($r['map'],$previous,Tosee_SMS_Growth_Admin::sources()+['product_id'=>'شناسه محصول','product_name'=>'نام محصول']);
        if($error)return Tosee_SMS_Core::error('token_mapping',$error);
        if($r['enabled']) {
            if(!class_exists('WooCommerce'))return Tosee_SMS_Core::error('woo','ووکامرس برای این قابلیت لازم است.');
            $data=['reference'=>'123','link'=>'https://example.com/product','full_name'=>'نگار','product_id'=>'123','product_name'=>'قهوه'];
            $valid=Tosee_SMS_Gateway::validate($r['template'],Tosee_SMS_Notifications::map($r['map'],$data));if(is_wp_error($valid))return $valid;
        }
        return $r;
    }
    static function recovery($s) {
        echo '<div class="ta-recovery-options" id="ta-recovery-stages"><h4>ادامهٔ خرید روی موبایل</h4>';
        Tosee_SMS_Admin::check('s[recovery_checkout]',$s['recovery_checkout'],'پرداخت همان سبد با لینک بازیابی، بدون ورود به حساب');
        echo '<p class="ta-muted">مجوز زمان‌دار فقط برای همان اقلام و شماره است. حساب، سفارش‌های قبلی و آدرس‌های ذخیره‌شده باز نمی‌شوند. تغییر اقلام، پایان اعتبار یا ثبت سفارش مجوز را می‌بندد.</p><label class="ta-field"><span>سقف یادآوری روزانه برای هر شماره</span><select name="s[reminder_daily_limit]">';
        foreach([1,2,3] as $n)echo '<option value="'.esc_attr($n).'" '.selected($s['reminder_daily_limit'],$n,false).'>'.esc_attr($n).' پیام</option>';
        echo '</select></label><h4>مراحل اختیاری بعدی</h4><p class="ta-muted">زمان هر مرحله از آخرین تغییر سبد است؛ حداقل فاصلهٔ مراحل فعال در بخش محدودیت‌ها تعیین می‌شود. بازکردن صفحه کافی نیست، اما ادامهٔ خرید از لینک یا ثبت سفارش، مراحل بعد را متوقف می‌کند.</p>';
        for($i=0;$i<2;$i++) {
            $r=$s['recovery']['stages'][$i]??['enabled'=>0,'delay'=>($i+1)*1440,'template'=>'','map'=>Tosee_SMS_Core::defaults()['recovery']['map']];$name='s[recovery][stages]['.$i.']';
            echo '<details class="ta-rule"><summary>یادآوری مرحلهٔ '.(esc_attr($i)+2).'</summary><div class="ta-rule-body">';Tosee_SMS_Admin::check($name.'[enabled]',$r['enabled'],'فعال‌سازی این مرحله');Tosee_SMS_Admin::field('زمان از آخرین تغییر سبد (دقیقه)',$name.'[delay]',$r['delay'],'number');Tosee_SMS_Admin::field('نام الگوی تأییدشده',$name.'[template]',$r['template']);self::map($name,$r['map'],['reference'=>'شناسه پیگیری','link'=>'لینک اختصاصی','full_name'=>'نام مشتری']);Tosee_SMS_Admin::feature_example('recovery');echo '</div></details>';
        }
        echo '</div>';
    }
    static function map($name,$map,$sources) {
        Tosee_SMS_Admin::mapping_fields($name,$map,$sources);
    }
    static function panels($s,$tab='automation') {
        if($tab==='automation'){
        echo '<section data-ta-panel="automation">';
        Tosee_SMS_Admin_Loading::region('worker-health');
        echo '<div class="ta-card" id="ta-quiet-settings"><h3>بازهٔ مجاز ارسال پیگیری‌ها</h3>';Tosee_SMS_Admin::check('s[quiet][enabled]',$s['quiet']['enabled'],'فعال‌سازی ساعت مجاز برای بازیابی سبد، خرید مجدد و اعلان موجودی');
        echo '<div class="ta-grid">';Tosee_SMS_Admin::field('از ساعت','s[quiet][start]',$s['quiet']['start'],'time');Tosee_SMS_Admin::field('تا ساعت','s[quiet][end]',$s['quiet']['end'],'time');echo '</div><p class="ta-muted">بر اساس منطقهٔ زمانی وردپرس؛ خارج از بازه، ارسال به اولین زمان مجاز منتقل می‌شود. کد ورود و اعلان‌های تراکنشی سفارش محدود نمی‌شوند.</p></div></section>';
        }
        if($tab!=='stock')return;
        echo '<section data-ta-panel="stock"><div class="ta-card" id="ta-stock-settings">';
        Tosee_SMS_Admin::check('s[stock][enabled]',$s['stock']['enabled'],'نمایش درخواست اعلان موجودی در صفحهٔ محصول');Tosee_SMS_Admin::field('نام الگوی تأییدشده','s[stock][template]',$s['stock']['template']);self::map('s[stock]',$s['stock']['map'],['product_id'=>'شناسه محصول','product_name'=>'نام محصول / تنوع','link'=>'لینک محصول']);
        Tosee_SMS_Admin::feature_example('stock');echo '</div><div class="ta-card"><h3>درخواست‌های اخیر</h3><div class="ta-table-scroll"><table class="ta-logs"><thead><tr><th>محصول</th><th>کاربر</th><th>وضعیت</th><th>انقضا</th><th>عملیات</th></tr></thead><tbody>';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles live rows from the stock subscription table; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT 50',Tosee_SMS_Core::table('stock')));$labels=['waiting'=>'منتظر موجودی','queued'=>'در صف ارسال','notified'=>'پذیرفته‌شده','uncertain'=>'ارسال نامشخص','failed'=>'خطا','cancelled'=>'لغوشده','expired'=>'منقضی'];
        foreach($rows as $r){$p=function_exists('wc_get_product')?wc_get_product($r->product_id):false;echo '<tr><td>'.esc_html($p?$p->get_name():'#'.$r->product_id).'</td><td>#'.(int)$r->user_id.'</td><td>'.esc_html($labels[$r->status]??$r->status).'</td><td>'.esc_html(Tosee_SMS_Reports::stamp($r->expires)).'</td><td>';if(in_array($r->status,['waiting','queued'],true))echo '<button type="submit" class="button" name="stock_id" value="'.(int)$r->id.'" form="ta-stock-cancel-form">لغو پیگیری</button>';echo '</td></tr>';}
        if(!$rows)echo '<tr><td colspan="5">درخواستی ثبت نشده است.</td></tr>';echo '</tbody></table></div></div></section>';
    }
    static function forms($tab='logs') {
        $url=admin_url('admin-post.php');
        foreach(['ta-repair-form'=>'tosee_sms_repair','ta-stock-cancel-form'=>'tosee_sms_stock_cancel'] as $id=>$action){if(($tab==='automation'&&$id!=='ta-repair-form')||($tab==='stock'&&$id!=='ta-stock-cancel-form')||$tab==='logs')continue;echo '<form id="'.esc_attr($id).'" method="post" action="'.esc_url($url).'"><input type="hidden" name="action" value="'.esc_attr($action).'">';wp_nonce_field('tosee_sms_admin');Tosee_SMS_Admin::return_field($tab);echo '</form>';}
        if($tab==='logs')echo '<form id="ta-report-filter" method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="tosee-sms"><input type="hidden" name="tab" value="logs"><input type="hidden" name="sms_page" value="1"></form>';
    }
}
