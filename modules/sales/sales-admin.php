<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Sales_Admin {
    static function num($n){return Tosee_SMS_Reports::money((int)$n);}
    static function date($at){return $at?Tosee_SMS_Calendar::display('Y/m/d H:i',(int)$at):'تعیین نشده';}
    static function paid_statuses(){return function_exists('wc_get_is_paid_statuses')?wc_get_is_paid_statuses():['processing','completed'];}
    static function orders($args=[]) {return function_exists('wc_get_orders')?wc_get_orders(array_merge(['type'=>'shop_order','limit'=>8,'orderby'=>'date','order'=>'DESC'],$args)):[];}
    static function overview() {
        global $wpdb;$s=Tosee_SMS_Sales::settings();$leads=Tosee_SMS_Core::table('leads');$out=Tosee_SMS_Core::table('outbox');$today=current_datetime()->setTime(0,0)->getTimestamp();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        $new=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status='new'",$leads));$due=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE next_at>0 AND next_at<=%d AND status IN ('new','progress')",$leads,time()));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        $errors=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status IN ('failed','uncertain') AND created_at>=%s",$out,gmdate('Y-m-d H:i:s',$today)));
        $paid=self::orders(['status'=>self::paid_statuses(),'date_paid'=>'>='.$today,'limit'=>1,'paginate'=>true]);$paid_count=is_object($paid)?$paid->total:0;
        echo '<div class="ta-heading ta-sales-heading" id="ta-sales-today"><small>YOUR DAILY FOCUS</small><h2>امروز، کجا را پیگیری کنیم؟</h2><p>'.esc_html(Tosee_SMS_Calendar::display('l، j F Y',time())).' · وضعیت واقعی سفارش‌ها و درخواست‌های فروشگاه</p></div><div class="ta-stats ta-sales-stats">';
        foreach(['سفارش پرداخت‌شده امروز'=>$paid_count,'درخواست جدید'=>$new,'پیگیری موعدرسیده'=>$due,'ارسال نیازمند بررسی امروز'=>$errors] as $label=>$n)echo '<div><small>'.esc_html($label).'</small><strong>'.esc_html(self::num($n)).'</strong></div>';
        echo '</div><div class="ta-card"><h3>کارهای نیازمند توجه</h3><p class="ta-muted">این فهرست برای پیگیری است؛ هیچ پیامکی خودکار از این قسمت ارسال نمی‌شود.</p><div class="ta-task-list">';$tasks=0;
        if($new||$due){echo '<button class="ta-task" type="button" data-ta-tab="leads"><span><b>درخواست‌های مشتری را پیگیری کنید</b><small>'.esc_html(self::num($new).' درخواست جدید و '.self::num($due).' پیگیری موعدرسیده؛ ممکن است هم‌پوشانی داشته باشند.').'</small></span><span aria-hidden="true">←</span></button>';$tasks++;}
        if($errors){echo '<a class="ta-task" href="'.esc_url(add_query_arg(['sms_days'=>1],Tosee_SMS_Admin::url('logs'))).'" data-ta-log-link><span><b>خطاها و ارسال‌های نامشخص را بررسی کنید</b><small>ارسال نامشخص را بدون بررسی سرویس دوباره نفرستید.</small></span><span aria-hidden="true">←</span></a>';$tasks++;}
        foreach(self::orders(['status'=>['processing','on-hold'],'date_created'=>'<'.(time()-$s['overdue_hours']*HOUR_IN_SECONDS),'limit'=>5]) as $o){self::task_order($o,'نیازمند بررسی پس از '.self::num($s['overdue_hours']).' ساعت');$tasks++;}
        foreach(self::orders(['status'=>['failed'],'date_created'=>'>'.(time()-7*DAY_IN_SECONDS),'limit'=>5]) as $o){self::task_order($o,'پرداخت ناموفق؛ پیش از تماس، وضعیت درگاه را بررسی کنید');$tasks++;}
        if(!$tasks)echo '<div class="ta-empty"><b>فعلاً کاری در این فهرست نیست.</b><p>پس از ثبت سفارش یا دریافت فرم، موارد قابل پیگیری همین‌جا دیده می‌شوند. برای شروع، آمادگی فروشگاه را بررسی کنید.</p></div>';
        echo '</div><p class="ta-muted">حداکثر ۵ سفارش قدیمی و ۵ پرداخت ناموفق هفت روز اخیر نمایش داده می‌شود. سفارش قدیمی لزوماً دیرکرد ارسال نیست؛ آستانهٔ بررسی را مطابق کسب‌وکارتان تنظیم کنید.</p></div>';
    }
    static function task_order($o,$reason){echo '<a class="ta-task" href="'.esc_url($o->get_edit_order_url()).'"><span><b>سفارش #'.esc_html($o->get_order_number()).' · '.esc_html(wc_get_order_status_name($o->get_status())).'</b><small>'.esc_html($reason).'</small></span><span aria-hidden="true">←</span></a>';}
    static function readiness($settings) {
        $sales=Tosee_SMS_Sales::settings();$test=(array)get_option('tosee_sms_last_test',[]);
        $checks=[['کلید اتصال پیامکی',!!Tosee_SMS_Core::key(),'setup'],['آزمون پذیرفته‌شده با اتصال فعلی',!empty($test['at'])&&($test['connection']??'')===Tosee_SMS_Core::connection(),'setup'],['الگوی ورود ثبت شده',!empty($settings['otp_template']),'setup']];
        if(function_exists('wc_get_page_id'))foreach(['cart'=>'صفحه سبد خرید','checkout'=>'صفحه پرداخت','myaccount'=>'صفحه حساب کاربری'] as $k=>$label){$id=wc_get_page_id($k);$checks[]=[$label,$id>0&&get_post_status($id)==='publish',''];}
        echo '<div class="ta-card" id="ta-store-ready"><h3>آمادگی فروشگاه</h3><p class="ta-muted">بررسی فنی اولیه؛ آزمون اتصال به معنی تحویل قطعی پیام نیست. خرید آزمایشی و صحت ارسال کالا را خودتان تأیید کنید.</p><ul class="ta-ready-list">';
        foreach($checks as [$label,$ok,$tab])echo '<li><span class="ta-state-dot '.($ok?'is-ok':'').'" aria-hidden="true"></span><span>'.esc_html($label).'</span><b>'.($ok?'بررسی شد':'نیازمند بررسی').'</b>'.($tab?'<button type="button" class="button" data-ta-tab="'.esc_attr($tab).'">تنظیم</button>':'').'</li>';
        echo '</ul>';Tosee_SMS_Admin::check('sales[shipping_checked]',$sales['shipping_checked'],'خودم هزینه و روش ارسال را با یک خرید آزمایشی بررسی کرده‌ام.');Tosee_SMS_Admin::check('sales[policies_checked]',$sales['policies_checked'],'خودم قوانین، حریم خصوصی و راه تماس پشتیبانی را بررسی کرده‌ام.');echo '<p class="ta-muted">دو تأیید بالا دستی هستند و همراه تنظیمات ذخیره می‌شوند.</p></div>';
    }
    static function panels() {
        self::leads();self::insights();self::settings_panel();
    }
    static function lead_filters(){
        $nonce=is_string($_GET['_tosee_leads']??null)?sanitize_text_field(wp_unslash($_GET['_tosee_leads'])):'';
        if(!wp_verify_nonce($nonce,'tosee_lead_filters'))return ['',1];
        $status=is_string($_GET['lead_status']??null)?sanitize_key(wp_unslash($_GET['lead_status'])):'';
        if(!isset(Tosee_SMS_Sales::statuses()[$status]))$status='';
        $page=is_string($_GET['lead_page']??null)?max(1,min(10000,absint(wp_unslash($_GET['lead_page'])))):1;
        return [$status,$page];
    }
    static function lead_url($status,$page=1){
        return Tosee_SMS_Admin::url('leads',['lead_status'=>$status,'lead_page'=>$page,'_tosee_leads'=>wp_create_nonce('tosee_lead_filters')]);
    }
    static function leads() {
        if(!current_user_can('manage_options'))return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        global $wpdb;$s=Tosee_SMS_Sales::settings();[$status,$page]=self::lead_filters();$labels=Tosee_SMS_Sales::statuses();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The custom leads table has no WordPress query wrapper.
        $t=Tosee_SMS_Core::table('leads');$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE (%s='' OR status=%s) ORDER BY created_at DESC,id DESC LIMIT 20 OFFSET %d",$t,$status,$status,($page-1)*20));$total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE (%s='' OR status=%s)",$t,$status,$status));
        echo '<section data-ta-panel="leads"><div class="ta-card"><div class="ta-lead-filters">';
        foreach([''=>'همه']+$labels as $key=>$label)echo '<a class="button '.($status===$key?'ta-selected':'').'" href="'.esc_url(self::lead_url($key)).'">'.esc_html($label).'</a>';
        echo '</div><p class="ta-muted">شماره‌ها توسط صاحب فرم وارد شده‌اند و تأیید مالکیت نشده‌اند. ثبت پیگیری هیچ پیامکی ارسال نمی‌کند.</p>';
        if(!$s['leads'])echo '<p class="ta-notice">ثبت درخواست جدید خاموش است. برای روشن کردن، به تنظیمات فروش بروید.</p>';
        if(!$rows)echo '<div class="ta-empty"><b>درخواستی در این فهرست نیست.</b><p>در تنظیمات فروش، نام فرم المنتور و ID فیلد نام و موبایل را مشخص کنید؛ اولین ارسال واقعی اینجا ثبت می‌شود.</p><button type="button" class="button" data-ta-tab="sales-settings">تنظیم ثبت درخواست</button></div>';
        foreach($rows as $r){$fid='ta-lead-'.$r->id;$overdue=$r->next_at&&$r->next_at<=time()&&in_array($r->status,['new','progress'],true);
            echo '<article class="ta-lead '.($overdue?'is-overdue':'').'"><div class="ta-lead-title"><h3>'.esc_html($r->name?:'نام ثبت نشده').'</h3><span class="ta-badge">'.esc_html($labels[$r->status]??$r->status).'</span></div><p><a dir="ltr" href="tel:'.esc_attr($r->phone).'">'.esc_html($r->phone).'</a> · '.esc_html($r->form_name).' · '.esc_html(self::date($r->created_at)).'</p><p class="ta-muted">صفحه مبدأ: <a href="'.esc_url(home_url($r->source_path)).'" target="_blank" rel="noopener">'.esc_html($r->source_path).'</a> · پیگیری بعدی: '.esc_html(self::date($r->next_at)).($overdue?' · موعد رسیده':'').'</p><div class="ta-grid"><label class="ta-field"><span>وضعیت درخواست</span><select name="status" form="'.esc_attr($fid).'">';foreach($labels as $k=>$label)echo '<option value="'.esc_attr($k).'" '.selected($r->status,$k,false).'>'.esc_html($label).'</option>';echo '</select></label><label class="ta-field"><span>زمان پیگیری بعدی (زمان سایت)</span><input form="'.esc_attr($fid).'" name="next_at" data-tosee-date="1" type="datetime-local" value="'.esc_attr($r->next_at?Tosee_SMS_Calendar::raw_local('Y-m-d\TH:i',$r->next_at):'').'"></label></div><label class="ta-field"><span>یادداشت داخلی</span><textarea name="note" form="'.esc_attr($fid).'" maxlength="2000" rows="2">'.esc_textarea($r->note).'</textarea></label><div class="ta-example-actions"><button class="ta-cta" type="submit" form="'.esc_attr($fid).'">ذخیره پیگیری</button><button class="button" name="delete" value="1" type="submit" form="'.esc_attr($fid).'" data-ta-delete-lead>حذف درخواست</button></div></article>';
        }
        echo '<div class="ta-pagination">';foreach([-1=>'قبلی',1=>'بعدی'] as $d=>$label)if($page+$d>0&&($d<0||$page*20<$total))echo '<a class="button" href="'.esc_url(self::lead_url($status,$page+$d)).'">'.esc_attr($label).'</a>';echo '<span>'.esc_html('صفحه '.self::num($page).' · '.self::num($total).' درخواست').'</span></div></div></section>';
    }
    static function insights() {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        global $wpdb;$s=Tosee_SMS_Sales::settings();$since=time()-30*DAY_IN_SECONDS;$f=Tosee_SMS_Core::table('funnel');$stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) sessions,SUM(viewed) viewed,SUM(added) added,SUM(checkout) checkout,SUM(paid) paid FROM %i WHERE started_at>=%d",$f,$since));
        echo '<section data-ta-panel="insights">';
        if(!empty(Tosee_SMS_Core::settings()['recovery']['enabled']))Tosee_SMS_Journey_Tracker::admin_panel();
        echo '<div class="ta-card"><h3>مسیر خرید ثبت‌شده</h3><p>آمار مسیر خرید '.($s['analytics']?'روشن':'خاموش').' است. ثبت اطلاعات از زمان فعال‌سازی توسط مدیر آغاز می‌شود.</p><div class="ta-funnel">';
        $max=max(1,(int)($stats->sessions??0));foreach(['viewed'=>'بازدید محصول','added'=>'افزودن به سبد','checkout'=>'شروع پرداخت','paid'=>'پرداخت تأییدشده'] as $k=>$label){$n=(int)($stats->$k??0);echo '<div class="ta-funnel-step"><div><span>'.esc_html($label).'</span><strong>'.esc_html(self::num($n)).'</strong></div><progress value="'.esc_attr($n).'" max="'.esc_attr($max).'" aria-label="'.esc_attr($label).'">'.esc_attr($n).'</progress></div>';}
        echo '</div><p class="ta-muted">هر مرورگر در یک بازهٔ حداکثر ۲۴ ساعته، در هر مرحله فقط یک‌بار شمرده می‌شود. ورود مستقیم به پرداخت ممکن است؛ بنابراین مراحل الزاماً نزولی نیستند. پرداخت فقط از وضعیت واقعی سفارش خوانده می‌شود. مسدودکننده، تغییر مرورگر و ربات‌ها باعث پوشش ناقص می‌شوند؛ از این نمونه، نرخ تبدیل کل سایت یا علت افت فروش نتیجه نمی‌گیریم.</p></div>';
        echo '<div class="ta-card"><h3>مبدأ سفارش‌ها و UTM</h3><p class="ta-muted">مبدأ از اطلاعات ذخیره‌شدهٔ خود ووکامرس خوانده می‌شود؛ برای سفارش فاقد داده «نامشخص» نمایش می‌دهیم. فعال‌سازی: ووکامرس ← تنظیمات ← پیشرفته ← امکانات ← انتساب سفارش. این گزارش اثبات اثر تبلیغ بر فروش نیست.</p><div class="ta-table-scroll"><table class="ta-logs"><thead><tr><th>سفارش</th><th>مبدأ</th><th>رسانه / کمپین</th><th>وضعیت / مبلغ</th></tr></thead><tbody>';
        $orders=self::orders(['date_created'=>'>='.$since,'limit'=>30]);foreach($orders as $o){$source=self::source($o);echo '<tr><td><a href="'.esc_url($o->get_edit_order_url()).'">#'.esc_html($o->get_order_number()).'</a></td><td>'.esc_html($source['source']).'</td><td>'.esc_html($source['medium'].' / '.$source['campaign']).'</td><td>'.esc_html(wc_get_order_status_name($o->get_status())).'<br>'.wp_kses_post($o->get_formatted_order_total()).'</td></tr>';}
        if(!$orders)echo '<tr><td colspan="4">هنوز سفارشی در این بازه ثبت نشده است.</td></tr>';echo '</tbody></table></div><p class="ta-muted">۳۰ سفارش آخر در ۳۰ روز اخیر؛ اطلاعات قدیمی به‌صورت تخمینی بازسازی نمی‌شود.</p></div>';
        self::results();echo '</section>';
    }
    static function source($o) {
        $type=(string)$o->get_meta('_wc_order_attribution_source_type');$source=(string)$o->get_meta('_wc_order_attribution_utm_source');if(!$source&&$type==='typein')$source='مستقیم';if(!$source&&$type==='admin')$source='ثبت توسط مدیر';if(!$source){$ref=(string)$o->get_meta('_wc_order_attribution_referrer');$source=wp_parse_url($ref,PHP_URL_HOST)?:'نامشخص';}
        return ['source'=>sanitize_text_field($source),'medium'=>sanitize_text_field((string)$o->get_meta('_wc_order_attribution_utm_medium'))?:'—','campaign'=>sanitize_text_field((string)$o->get_meta('_wc_order_attribution_utm_campaign'))?:'—'];
    }
    static function results() {
        global $wpdb;$since=time()-30*DAY_IN_SECONDS;$out=Tosee_SMS_Core::table('outbox');$j=Tosee_SMS_Core::table('journeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        $r=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total,SUM(status='accepted') accepted,SUM(status='accepted' AND delivery=10) delivered,SUM(status IN ('failed','uncertain')) problems FROM %i WHERE event IN ('recovery','repeat') AND created_at>=%s",$out,gmdate('Y-m-d H:i:s',$since)));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        $links=$wpdb->get_row($wpdb->prepare("SELECT SUM(opened_at>0) opened,SUM(restored_at>0) restored,SUM(converted_order>0) converted FROM %i WHERE kind IN ('cart','repeat') AND created_at>=%d",$j,$since));
        echo '<div class="ta-card" id="ta-sales-results"><h3>نتیجهٔ پیگیری پیامکی</h3><div class="ta-stats">';foreach(['درخواست پیامک پیگیری'=>(int)$r->total,'پذیرش سرویس'=>(int)$r->accepted,'تحویل گزارش‌شده'=>(int)$r->delivered,'خطا یا نامشخص'=>(int)$r->problems,'بازشدن لینک'=>(int)$links->opened,'ادامه خرید تأییدشده'=>(int)$links->restored,'سفارش پس از بازگشت'=>(int)$links->converted] as $label=>$n)echo '<div><small>'.esc_html($label).'</small><strong>'.esc_html(self::num($n)).'</strong></div>';
        echo '</div><p class="ta-muted">پیامک‌ها بر اساس تاریخ ایجاد ارسال و لینک‌ها بر اساس تاریخ ایجاد پیگیری در ۳۰ روز اخیر شمرده می‌شوند؛ تعدادها الزاماً یک جمعیت مشترک نیستند. بازشدن لینک ممکن است پیش‌نمایش یا ربات باشد. سفارش پس از بازگشت، ادعای افزایش قطعی درآمد توسط پیامک نیست. جزئیات هر مورد در گزارش ارسال در دسترس است.</p><button type="button" class="button" data-ta-tab="logs">جزئیات ارسال‌ها</button></div>';
    }
    static function settings_panel() {
        $s=Tosee_SMS_Sales::settings();echo '<section data-ta-panel="sales-settings"><div class="ta-card"><h3>ثبت و نگهداری اطلاعات</h3>';
        Tosee_SMS_Admin::check('sales[analytics]',$s['analytics'],'فعال‌سازی آمار مسیر خرید');echo '<p class="ta-muted">پس از فعال‌سازی، بازدید صفحات و مراحل خرید از همان زمان ثبت می‌شوند. اطلاعات پیش از فعال‌سازی قابل بازیابی نیست.</p>';
        Tosee_SMS_Admin::check('sales[leads]',$s['leads'],'ثبت درخواست‌های فرم المنتور پرو برای پیگیری');echo '<label class="ta-field"><span>نگهداری درخواست‌ها و آمار مسیر خرید</span><select name="sales[retention]">';foreach([30,90,180] as $n)echo '<option value="'.esc_attr($n).'" '.selected($s['retention'],$n,false).'>'.esc_attr($n).' روز</option>';echo '</select></label><p class="ta-muted">پاک‌سازی تدریجی هنگام اجرای زمان‌بند انجام می‌شود. خاموش کردن ثبت، اطلاعات قبلی را فوری پاک نمی‌کند. درخواست مهم را پیش از پایان مدت نگهداری در سیستم خود ثبت کنید. درخواست مهمان را پس از احراز هویت، از همین فهرست حذف کنید؛ بدون ایمیل، به درخواست حریم خصوصی ایمیلی او خودکار متصل نمی‌شود.</p>';
        Tosee_SMS_Admin::field('آستانهٔ بررسی سفارش باز (ساعت)','sales[overdue_hours]',$s['overdue_hours'],'number','بین ۱ و ۷۲۰ ساعت؛ زمان ایجاد سفارش مبناست.');
        echo '</div><div class="ta-card"><h3>کدام فرم‌ها در فهرست پیگیری ثبت شوند؟</h3><p>این تنظیم مستقل از ارسال پیامک است. نام دقیق فرم و ID فیلدها را از المنتور بنویسید. نمونه: درخواست مشاوره / mobile / name. فقط فرم‌های این فهرست و با موبایل معتبر ثبت می‌شوند. محتوای سایر فیلدها ذخیره نمی‌شود.</p>';
        for($i=0;$i<5;$i++){$r=($s['forms'][$i]??[])+['name'=>'','phone'=>'mobile','name_field'=>'name'];echo '<details class="ta-rule"><summary>فرم '.(esc_attr($i)+1).($r['name']?' · '.esc_html($r['name']):'').'</summary><div class="ta-rule-body">';foreach(['name'=>'نام دقیق فرم','phone'=>'ID فیلد موبایل','name_field'=>'ID فیلد نام'] as $k=>$label)Tosee_SMS_Admin::field($label,'sales[forms]['.$i.']['.$k.']',$r[$k]);echo '</div></details>';}
        echo '<p class="ta-muted">فقط فرم‌های تماس مرتبط با فروش را انتخاب کنید؛ فرم حاوی اطلاعات پزشکی یا حساس را اینجا وارد نکنید. تنظیمات ضدربات فرم را در المنتور فعال نگه دارید.</p></div></section>';
    }
    static function forms() {
        if(!current_user_can('manage_options'))return;
        global $wpdb;[$status,$page]=self::lead_filters();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom leads and funnel tables; use the database directly to preserve current state and SQL semantics.
        $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE (%s='' OR status=%s) ORDER BY created_at DESC,id DESC LIMIT 20 OFFSET %d",Tosee_SMS_Core::table('leads'),$status,$status,($page-1)*20));
        foreach($ids as $id){echo '<form id="ta-lead-'.(int)$id.'" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tosee_sales_lead"><input type="hidden" name="lead_id" value="'.(int)$id.'">';wp_nonce_field('tosee_sms_admin');Tosee_SMS_Admin::return_field('leads');echo '</form>';}
    }
}
