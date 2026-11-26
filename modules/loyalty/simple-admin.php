<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/../../includes/admin/guides.php';
/** Presentation layer only. Existing reward validation, ledger and issuance remain authoritative. */
class Tosee_Loyalty_Simple_Admin {
    static function url($view='dashboard',$args=[]) { return Tosee_SMS_Admin::url('loyalty',array_merge(['club'=>$view],$args)); }
    static function view($kind) { return is_string($kind)?(['rule'=>'rules','mission'=>'missions','reward'=>'rewards'][$kind]??'rules'):'rules'; }
    static function assets() {
        wp_enqueue_style('tosee-coin-admin',TOSEE_SMS_URL.'assets/coin-admin.css',['tosee-loyalty'],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-coin-admin',TOSEE_SMS_URL.'assets/coin-admin.js',[],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-coin-admin','ToseeCoinAdmin',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('tosee_coin_lookup')]);
    }
    static function views(){return ['dashboard'=>'شروع و نمای کلی','rules'=>'دریافت سکه','rewards'=>'خرج کردن سکه','missions'=>'مأموریت‌ها','wallets'=>'موجودی مشتریان','transactions'=>'تاریخچه','settings'=>'تنظیمات پایه'];}
    static function current_view(){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $nonce=is_string($_GET['_tosee_club_view']??null)?sanitize_text_field(wp_unslash($_GET['_tosee_club_view'])):'';
        if(!wp_verify_nonce($nonce,'tosee_club_view'))return 'dashboard';
        $view=is_string($_GET['club']??null)?sanitize_key(wp_unslash($_GET['club'])):'dashboard';
        return isset(self::views()[$view])?$view:'dashboard';
    }
    static function navigation(){
        $links=[];foreach(self::views() as $key=>$label)$links[$key]=[$label,self::url($key)];
        Tosee_SMS_Admin::section_header('باشگاه مشتریان طوسی','سکه‌چین','مشتری سکه می‌گیرد؛ سکه‌ها را با جایزه عوض می‌کند.',$links,self::current_view(),Tosee_Loyalty::enabled()?'باشگاه روشن است':'باشگاه خاموش است','tly-nav');
        Tosee_Admin_Guides::section('loyalty',false);
    }
    static function page() {
        if(!current_user_can('manage_woocommerce')&&!current_user_can('manage_options'))return;
        Tosee_Loyalty_UI::assets();self::assets();
        $view=self::current_view();
        echo '<section class="tly tly-simple" dir="rtl">';
        $notice=get_transient('tosee_loyalty_notice_'.get_current_user_id());if($notice){delete_transient('tosee_loyalty_notice_'.get_current_user_id());echo '<p class="tly-notice" role="status">'.esc_html($notice).'</p>';}
        if(!class_exists('WooCommerce'))echo '<p class="tly-notice">پاداش خرید و کوپن به ووکامرس نیاز دارند؛ تکمیل حساب مستقل کار می‌کند.</p>';
        Tosee_Loyalty_Help::$context=$view;
        if($view==='settings')self::settings();elseif(in_array($view,['rules','missions','rewards'],true))self::entities(['rules'=>'rule','missions'=>'mission','rewards'=>'reward'][$view]);elseif($view==='wallets')Tosee_Loyalty_Admin::wallets();elseif($view==='transactions')Tosee_Loyalty_UI::history(0,true);else self::dashboard();
        echo '</section>';
    }
    static function field($key,$r,$label=null,$type=null) {
        $labels=Tosee_Loyalty_Admin::fields();$v=$r[$key]??'';
        if(is_array($v))$v=implode(',',$v);
        $notes=['points'=>'مثلاً ۲۰ یعنی ۲۰ سکه به مشتری اضافه شود.','cost'=>'این تعداد سکه هنگام دریافت جایزه از موجودی مشتری کم می‌شود.','unit_amount'=>'فقط واحدهای کامل مبلغ خرید حساب می‌شوند.','valid_days'=>'اعتبار از زمان دریافت کوپن شروع می‌شود؛ با پایان عرضه فرق دارد.'];
        if(isset($notes[$key]))echo '<div class="tly-field-wrap" data-tly-field="'.esc_attr($key).'">';
        Tosee_Loyalty_Admin::field($label??($labels[$key]??$key),$key,$v,$type??(is_numeric($v)&&!in_array($key,['title','description','image','singular','plural'],true)?'number':'text'));
        if(isset($notes[$key]))echo '<p class="tly-short-note">'.esc_html($notes[$key]).'</p></div>';

    }
    static function section($title,$text='') {echo '<section class="tly-panel"><h2>'.esc_html($title).'</h2>';if($text)echo '<p>'.esc_html($text).'</p>';}
    static function dashboard() {
        $rules=Tosee_Loyalty_Store::entities('rule',false);$rewards=Tosee_Loyalty_Store::entities('reward',false);
        $r=(bool)array_filter($rules,fn($v)=>!empty($v['active'])&&(!$v['end']||$v['end']>time()));$w=(bool)array_filter($rewards,fn($v)=>!empty($v['active'])&&(!$v['end']||$v['end']>time()));
        self::section('راه‌اندازی در سه قدم','برای شروع، یک روش دریافت سکه و یک جایزه کافی است. هر مرحله را که ذخیره کنید، وضعیت آن همین‌جا مشخص می‌شود.');
        echo '<div class="tly-start-steps">';foreach([
            [Tosee_Loyalty::enabled(),'۱','تنظیمات پایه','نام سکه و زمان دادن پاداش را مشخص کنید.',self::url('settings'),'تنظیم باشگاه'],
            [$r,'۲','مشتری چطور سکه بگیرد؟','مثلاً هر خرید موفق، ۲۰ سکه.',self::url('rules'),'تعیین پاداش خرید'],
            [$w,'۳','با سکه چه چیزی بگیرد؟','مثلاً ۱۰۰ سکه، یک کوپن ۵ درصدی.',self::url('rewards'),'تعیین جایزه']
        ] as [$done,$n,$title,$text,$url,$cta])echo '<article class="tly-start-step"><span class="tly-step-number">'.esc_html($n).'</span><span class="tly-badge">'.($done?'تنظیم شده':'نیاز به تنظیم').'</span><h3>'.esc_html($title).'</h3><p>'.esc_html($text).'</p><a class="button" href="'.esc_url($url).'">'.esc_html($cta).'</a></article>';echo '</div></section>';
        self::section('مثال ساده','هر خرید موفق ۲۰ سکه می‌دهد. مشتری بعد از ۵ خرید، ۱۰۰ سکه دارد و می‌تواند یک کوپن ۵ درصدی بگیرد. این فقط مثال است؛ تا خودتان تنظیم و ذخیره نکنید، چیزی فعال نمی‌شود.');echo '<p>سکه نرخ پولی ثابت ندارد؛ ارزش آن را با جایزه‌ای که تعریف می‌کنید مشخص می‌کنید.</p></section>';
        echo '<details class="tly-panel"><summary>گزارش موجودی و پاداش‌ها</summary>';Tosee_Loyalty_Admin::dashboard();echo '</details>';
    }
    static function settings() {
        $s=Tosee_Loyalty::settings();self::section('تنظیمات پایه','این تنظیمات فقط رفتار باشگاه را مشخص می‌کنند. روش دریافت سکه و جایزه را در دو بخش بعدی می‌سازید.');Tosee_Loyalty_Admin::form_start('settings');
        Tosee_Loyalty_Admin::check('فعال‌سازی سکه‌چین','enabled',$s['enabled']);
        echo '<div class="tly-identity-preview">'.wp_kses_post(Tosee_Loyalty_UI::coin_icon()).' <strong>'.esc_html(Tosee_Loyalty::club_name()).'</strong></div><div class="tly-grid">';self::field('club_name',$s,'نام باشگاه در پنل مشتری','text');self::field('icon',$s,'نشانی تصویر سکه (اختیاری)','url');self::field('singular',$s,'نام یک سکه یا امتیاز','text');self::field('plural',$s,'نام واحد کنار موجودی','text');
        Tosee_Loyalty_Admin::select('پاداش خرید چه زمانی داده شود؟','status',$s['status'],['completed'=>'پس از تکمیل سفارش','processing'=>'پس از پرداخت و ورود به «در حال انجام»']);
        Tosee_Loyalty_Admin::select('اگر خرید مرجوع شد چه شود؟','refund',$s['refund'],['proportional'=>'سکه متناسب با مرجوعی برگردد','keep'=>'سکه برای مشتری باقی بماند']);echo '</div><p class="tly-note">اگر سکه خرج شده باشد، برگشت آن می‌تواند موجودی را منفی کند؛ مشتری تا جبران موجودی نمی‌تواند جایزه تازه بگیرد.</p>';
        echo '<details class="tly-advanced"><summary>تنظیمات بیشتر؛ نمایش، انقضا و محاسبه</summary><div class="tly-grid">';
        foreach(['missions'=>'نمایش و اجرای مأموریت‌ها','shop'=>'امکان خرج کردن سکه برای جایزه','product_hint'=>'نمایش سکه احتمالی در صفحه محصول'] as $k=>$l)Tosee_Loyalty_Admin::check($l,$k,$s[$k]);
        foreach(['expiry_days'=>'اعتبار سکه (روز)؛ صفر یعنی بدون انقضا','earned_message'=>'پیام نمایشی دریافت سکه','redeemed_message'=>'پیام نمایشی دریافت جایزه'] as $k=>$l)self::field($k,$s,$l,$k==='expiry_days'?'number':'text');
        Tosee_Loyalty_Admin::select('مبنای پیش‌فرض روش‌های جدید','basis',$s['basis'],['after'=>'مبلغ کالا پس از تخفیف','before'=>'مبلغ کالا پیش از تخفیف']);Tosee_Loyalty_Admin::check('مالیات هم سکه بدهد','tax',$s['tax']);Tosee_Loyalty_Admin::check('هزینه ارسال هم سکه بدهد','shipping',$s['shipping']);
        echo '</div><p>تغییر انقضا روی سکه‌های قبلی اثر ندارد. تغییر مبنای پیش‌فرض، روش‌های دریافت سکه قبلی را تغییر نمی‌دهد. سفارش‌های قبل از راه‌اندازی خودکار سکه نمی‌گیرند.</p></details><p>رنگ و فونت از <a href="'.esc_url(Tosee_SMS_Admin::url('design')).'">طراحی مشترک طوسی</a> گرفته می‌شوند.</p>';submit_button('ذخیره تنظیمات پایه');echo '</form></section>';
    }
    static function describe($e) {
        $u=Tosee_Loyalty::settings()['plural'];$money=Tosee_Loyalty_Help::currency();
        if($e['kind']==='reward')return $e['cost'].' '.$u.' ← '.($e['reward_type']==='percent'?$e['value'].'٪ تخفیف':($e['reward_type']==='fixed_cart'?$e['value'].' '.$money.' تخفیف':'کوپن ارسال رایگان'));
        $activity=Tosee_Loyalty::types()[$e['event']]??'فعالیت انتخاب‌شده';
        if($e['kind']==='mission'||in_array($e['event'],['count','spend'],true))return $activity.'؛ هدف '.$e['target'].' ← '.$e['points'].' '.$u;
        return ($e['calculation']==='amount'?'هر '.$e['unit_amount'].' '.$money.' خرید':$activity).' ← '.$e['points'].' '.$u;
    }
    static function entities($kind) {
        $view=self::view($kind);$labels=['rule'=>'روش دریافت سکه','mission'=>'مأموریت','reward'=>'جایزه'];$label=$labels[$kind];
        $nonce=is_string($_GET['_tosee_club_view']??null)?sanitize_text_field(wp_unslash($_GET['_tosee_club_view'])):'';
        $valid_nav=(bool)wp_verify_nonce($nonce,'tosee_club_view');
        $edit=$valid_nav?absint($_GET['edit']??0):0;
        $preset=$valid_nav&&is_string($_GET['preset']??null)?sanitize_key(wp_unslash($_GET['preset'])):'';
        $create=$valid_nav&&isset($_GET['create']);
        if($edit||$create||$preset){self::editor($kind,$edit,$preset);return;}
        echo '<div class="tly-list-heading"><div><h2>'.esc_html(['rule'=>'مشتری چطور سکه بگیرد؟','mission'=>'مأموریت‌های مشتریان','reward'=>'مشتری با سکه چه چیزی بگیرد؟'][$kind]).'</h2><p>'.esc_html(['rule'=>'برای هر فعالیت، مقدار سکه را تعیین کنید.','mission'=>'یک هدف تعیین کنید؛ پس از تکمیل، پاداش خودکار داده می‌شود.','reward'=>'هزینه سکه را مشخص کنید؛ مشتری در ازای آن یک کوپن می‌گیرد.'][$kind]).'</p></div><a class="button button-primary" href="'.esc_url(self::url($view,['create'=>1])).'">ایجاد '.esc_attr($label).'</a></div>';
        $rows=Tosee_Loyalty_Store::listed_entities($kind);
        if(!$rows){self::section('هنوز '.$label.' نساخته‌اید','یکی از نمونه‌ها را انتخاب کنید، مقدارها را تغییر دهید و ذخیره کنید.');$presets=$kind==='reward'?['coupon'=>'۱۰۰ سکه برای ۵٪ تخفیف','cash'=>'۱۰۰ سکه برای تخفیف مبلغی']:($kind==='mission'?['three'=>'سه خرید، ۱۰۰ سکه']:['order'=>'هر خرید، ۲۰ سکه','amount'=>'به ازای مبلغ خرید','first'=>'پاداش اولین خرید','profile'=>'پاداش تکمیل حساب']);echo '<div class="tly-preset-list">';foreach($presets as $key=>$title)echo '<a class="button" href="'.esc_url(self::url($view,['preset'=>$key])).'">'.esc_html($title).'</a>';echo '</div></section>';return;}
        echo '<div class="tly-cards">';foreach($rows as $e){echo '<article><span class="tly-badge">'.($e['active']?'فعال':'غیرفعال').'</span><h3>'.esc_html($e['title']).'</h3><p>'.esc_html(self::describe($e)).'</p><a class="button" href="'.esc_url(self::url($view,['edit'=>$e['id']])).'">ویرایش</a><div class="tly-row-actions">';foreach((['copy'=>'ساخت کپی']+($e['active']?['disable'=>'توقف اجرا']:[])+['delete'=>'حذف از فهرست']) as $op=>$text){Tosee_Loyalty_Admin::form_start($op);echo '<input type="hidden" name="id" value="'.(int)$e['id'].'"><input type="hidden" name="kind" value="'.esc_attr($kind).'">';submit_button($text,'secondary','submit',false);echo '</form>';}echo '</div></article>';}echo '</div><p>حذف از فهرست، اجرای مورد را متوقف می‌کند و موجودی و سابقهٔ مشتریان را حفظ می‌کند. برای تغییر جایزه یا مأموریت استفاده‌شده، کپی بسازید.</p>';
    }
    static function step($id,$title,$n) {echo '<button type="button" class="tly-step" data-coin-open="'.esc_attr($id).'"><span class="tly-step-number">'.esc_attr($n).'</span><span><strong>'.esc_html($title).'</strong><small data-coin-summary="'.esc_attr($id).'">نیاز به تکمیل</small></span><span class="tly-step-state" data-coin-state="'.esc_attr($id).'">تنظیم کن</span></button>';}
    static function dialog($id,$title,$kind='rule') {echo '<dialog class="tly-dialog" data-coin-dialog="'.esc_attr($id).'" aria-labelledby="coin-title-'.esc_attr($id).'"><header><h3 id="coin-title-'.esc_attr($id).'">'.esc_html($title).'</h3><button type="button" data-coin-cancel aria-label="بستن">×</button></header><div class="tly-dialog-body">';
        $helps=[
            'activity'=>['فعالیت یا نوع جایزه را انتخاب کنید.','این انتخاب چه اثری دارد؟',$kind==='reward'?'درصدی و مبلغی، کوپن تخفیف می‌سازند. ارسال رایگان به روش حمل‌ونقل پذیرنده کوپن نیاز دارد. انتخاب نوع به‌تنهایی کوپنی صادر نمی‌کند.':'پاداش خرید پس از پرداخت و رسیدن سفارش به وضعیت انتخاب‌شده در تنظیمات پایه بررسی می‌شود. تکمیل حساب و دیدگاه، شرایط مستقل خودشان را دارند.'],
            'amount'=>[$kind==='reward'?'هزینه سکه و مقدار تخفیف دو عدد متفاوت‌اند.':'تعداد سکه و در صورت نیاز، مبلغ هر واحد یا هدف را مشخص کنید.','یک مثال ساده چیست؟',$kind==='reward'?'هزینه ۱۰۰ و تخفیف ۵ درصد یعنی مشتری ۱۰۰ سکه می‌پردازد و کوپن ۵ درصدی می‌گیرد؛ هر سکه خودکار معادل مبلغ ثابتی نیست.':'پاداش ثابت ۲۰ یعنی هر فعالیت واجد شرایط ۲۰ سکه. در محاسبه مبلغی، هر ۱۰۰ هزار واحد خرید با پاداش ۱۰، برای خرید ۲۵۰ هزار واحدی ۲۰ سکه می‌دهد.'],
            'conditions'=>['این مرحله اختیاری است؛ محدودیت‌ها را فقط در صورت نیاز تغییر دهید.','اگر شرطی تعیین نکنم چه می‌شود؟','حداقل خرید صفر یعنی حداقل ندارید. فهرست خالی محصول و دسته یعنی همه اقلام. اگر هر دو فیلتر را پر کنید، هر دو باید برقرار باشند. روزهای بازه، مدت گذشته از زمان بررسی‌اند و ماه تقویمی نیستند.'],
            'name'=>['نامی بنویسید که نتیجه این تنظیم را روشن کند.','چه زمانی این تنظیم اجرا می‌شود؟','تأیید مرحله فقط فرم را به‌روز می‌کند. پس از ذخیره نهایی و در صورت فعال بودن، فعالیت‌های تازه واجد شرایط بررسی می‌شوند. سفارش‌های قدیمی خودکار پاداش نمی‌گیرند.'],
        ];$h=$helps[$id];Tosee_Admin_Guides::render($h[0],$h[1],$h[2]);
    }
    static function end_dialog() {echo '</div><footer><span data-coin-error role="alert"></span><button type="button" data-coin-confirm>تأیید این مرحله</button></footer></dialog>';}
    static function picker($key,$r,$label) {
        echo '<div class="tly-picker" data-coin-picker="'.esc_attr($key).'" data-tly-field="'.esc_attr($key).'"><label>'.esc_html($label).'<input type="search" data-coin-search autocomplete="off" placeholder="حداقل دو حرف از نام را بنویسید"></label><input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr(implode(',',$r[$key])).'"><div class="tly-selected" data-coin-selected>';
        foreach($r[$key] as $id){$title='#'.$id;if($key==='products'&&function_exists('wc_get_product')){$p=wc_get_product($id);if($p)$title=$p->get_name();}elseif($key==='categories'){$t=get_term($id,'product_cat');if($t&&!is_wp_error($t))$title=$t->name;}echo '<button type="button" data-coin-remove="'.(int)$id.'">'.esc_html($title).' ×</button>';}
        echo '</div><div class="tly-search-results" data-coin-results aria-live="polite"></div><noscript><p>برای انتخاب نام محصولات و دسته‌ها، JavaScript مرورگر را فعال کنید.</p></noscript></div>';
    }
    static function editor($kind,$id,$preset) {
        $old=$id?Tosee_Loyalty_Store::entity($id):null;
        if($id&&(!$old||$old['kind']!==$kind||Tosee_Loyalty_Store::archived($old))){echo '<p role="alert">مورد انتخاب‌شده پیدا نشد.</p>';return;}
        $r=$old?:Tosee_Loyalty_Admin::defaults($kind);$s=Tosee_Loyalty::settings();
        if(!$old){foreach(['basis','tax','shipping'] as $k)$r[$k]=$s[$k];if($kind==='mission'){$r['event']='count';$r['target']=3;$r['points']=100;$r['window_days']=30;}
            if($preset==='first'){$r['event']='first_order';$r['title']='پاداش اولین خرید';$r['limit']=1;}elseif($preset==='order')$r['title']='پاداش هر خرید';elseif($preset==='amount'){$r['calculation']='amount';$r['title']='پاداش مبلغ خرید';$r['points']=10;}elseif($preset==='profile'){$r['event']='profile';$r['limit']=1;$r['title']='پاداش تکمیل حساب';}elseif($preset==='coupon')$r['title']='۱۰۰ سکه برای ۵٪ تخفیف';elseif($preset==='cash'){$r['title']='تخفیف با سکه';$r['reward_type']='fixed_cart';$r['value']=50000;}elseif($preset==='three')$r['title']='سه خرید، ۱۰۰ سکه';
        }
        $draft=get_transient('tosee_coin_draft_'.get_current_user_id());if(is_array($draft)&&($draft['kind']??'')===$kind&&(int)($draft['id']??0)===$id){$raw=$draft['raw'];foreach($r as $k=>$v){if(in_array($k,['active','stack','combine','tax','shipping'],true))$r[$k]=empty($raw[$k])?0:1;elseif(isset($raw[$k])&&is_scalar($raw[$k])&&!in_array($k,['start','end','products','categories'],true))$r[$k]=$raw[$k];}foreach(['products','categories'] as $k)if(is_string($raw[$k]??null))$r[$k]=array_filter(array_map('absint',explode(',',$raw[$k])));delete_transient('tosee_coin_draft_'.get_current_user_id());}
        echo '<a class="tly-back" href="'.esc_url(self::url(self::view($kind))).'">بازگشت به فهرست</a><h2>'.($id?'ویرایش':'ایجاد').' '.esc_html(['rule'=>'روش دریافت سکه','mission'=>'مأموریت','reward'=>'جایزه'][$kind]).'</h2>';
        if($old&&$kind!=='rule'){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty ledger and redemption history; use the database directly to preserve current state and SQL semantics.
            global $wpdb;$used=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE %i=%d',Tosee_Loyalty_Store::table($kind==='reward'?'redemptions':'ledger'),$kind==='reward'?'reward_id':'entity_id',$id));
            if($used){echo '<section class="tly-panel"><h3>این مورد قبلاً استفاده شده است</h3><p>برای حفظ سابقه مشتریان، شرایط قبلی قابل تغییر نیست. یک کپی غیرفعال بسازید و تنظیمات تازه را روی آن انجام دهید.</p><p>'.esc_html(self::describe($r)).'</p>';Tosee_Loyalty_Admin::form_start('copy');echo '<input type="hidden" name="id" value="'.esc_attr($id).'"><input type="hidden" name="kind" value="'.esc_attr($kind).'">';submit_button('ساخت کپی برای ویرایش');echo '</form></section>';return;}
        }
        Tosee_Loyalty_Admin::form_start('entity');echo '<input type="hidden" name="kind" value="'.esc_attr($kind).'"><input type="hidden" name="id" value="'.esc_attr($id).'"><input type="hidden" name="coin_editor" value="1">';
        echo '<div data-tly-editor data-coin-kind="'.esc_attr($kind).'" data-coin-unit="'.esc_attr($s['plural']).'" data-coin-currency="'.esc_attr(Tosee_Loyalty_Help::currency()).'"><p>چهار ردیف زیر را باز کنید و تنظیم کنید. ذخیره نهایی در انتهای صفحه است.</p><div class="tly-editor-grid"><div class="tly-step-list">';
        $titles=$kind==='reward'?['activity'=>'نوع جایزه','amount'=>'هزینه سکه و مقدار جایزه','conditions'=>'شرایط استفاده؛ اختیاری','name'=>'نام و انتشار']:['activity'=>'فعالیت مشتری','amount'=>$kind==='mission'?'هدف و پاداش':'مقدار سکه','conditions'=>'شرایط دریافت؛ اختیاری','name'=>'نام و انتشار'];
        $i=1;foreach($titles as $key=>$title)self::step($key,$title,$i++);echo '</div><aside class="tly-live-preview"><span class="tly-eyebrow">پیش‌نمایش تنظیمات</span><h3 data-coin-preview-title></h3><p data-coin-preview></p><div data-coin-sample><label>مبلغ یک خرید نمونه ('.esc_html(Tosee_Loyalty_Help::currency()).')<input type="number" min="0" step="any" value="500000" data-coin-sample-amount></label><p data-coin-sample-result></p></div><small>این نمایش فقط محاسبه نمونه است؛ سکه یا کوپن صادر نمی‌کند. سوابق و محدودیت‌های مشتری در نتیجه واقعی اثر دارند.</small></aside></div>';
        self::dialog('activity',$titles['activity'],$kind);
        if($kind==='reward')Tosee_Loyalty_Admin::select('مشتری چه جایزه‌ای بگیرد؟','reward_type',$r['reward_type'],['percent'=>'کوپن تخفیف درصدی','fixed_cart'=>'کوپن تخفیف مبلغی','free_shipping'=>'کوپن ارسال رایگان']);
        else {Tosee_Loyalty_Admin::select('مشتری چه کاری انجام دهد؟','event',$r['event'],Tosee_Loyalty::types());if($kind==='rule')Tosee_Loyalty_Admin::select('سکه چطور محاسبه شود؟','calculation',$r['calculation'],['fixed'=>'تعداد ثابت برای هر فعالیت','amount'=>'متناسب با مبلغ خرید']);echo '<p data-coin-event-note></p>';}
        self::end_dialog();self::dialog('amount',$titles['amount'],$kind);echo '<div class="tly-grid">';
        if($kind==='reward'){self::field('cost',$r,'چند '.$s['plural'].' از مشتری کم شود؟','number');self::field('value',$r,'مقدار تخفیف','number');self::field('valid_days',$r,'کوپن پس از دریافت چند روز اعتبار داشته باشد؟','number');}
        else {self::field('unit_amount',$r,'به ازای هر چند '.Tosee_Loyalty_Help::currency().' خرید؟','number');self::field('target',$r,'هدف مشتری','number');self::field('points',$r,'چند '.$s['plural'].' پاداش بدهیم؟','number');}
        echo '</div>';self::end_dialog();self::dialog('conditions',$titles['conditions'],$kind);echo '<div class="tly-grid">';
        self::field('minimum',$r,($kind==='reward'?'حداقل خرید برای استفاده از کوپن':'حداقل مبلغ خرید برای دریافت پاداش').' ('.Tosee_Loyalty_Help::currency().')','number');if($kind!=='rule')self::field('limit',$r,$kind==='reward'?'هر مشتری چند بار این جایزه را بگیرد؟':'چند بار بتواند این مأموریت را کامل کند؟','number');if($kind==='mission'||$kind==='rule')self::field('window_days',$r,'خریدهای چند روز گذشته بررسی شوند؟ صفر: از شروع','number');echo '</div>';
        echo '<details class="tly-advanced" data-coin-filter-area><summary>محدودکردن به محصول یا دسته؛ اختیاری</summary>';self::picker('products',$r,'محصولات منتخب');self::picker('categories',$r,'دسته‌های منتخب');echo '<p data-coin-filter-note>خالی یعنی همه محصولات؛ اگر محصول و دسته را با هم انتخاب کنید، هر دو شرط باید برقرار باشند.</p></details>';
        echo '<details class="tly-advanced"><summary>گزینه‌های پیشرفته</summary><div class="tly-grid">';
        if($kind==='reward'){self::field('capacity',$r,'تعداد کل کوپن قابل دریافت؛ صفر نامحدود','number');Tosee_Loyalty_Admin::check('کوپن با تخفیف‌های دیگر قابل استفاده باشد','combine',$r['combine']);}
        else {if($kind==='rule'){self::field('limit',$r,'حداکثر دفعات دریافت برای هر مشتری','number');self::field('cap',$r,'سقف مجموع سکه همین روش برای هر مشتری؛ صفر نامحدود','number');self::field('priority',$r,'اولویت اجرا؛ عدد بزرگ‌تر زودتر','number');Tosee_Loyalty_Admin::check('از روش‌های دیگر هم سکه دریافت کند','stack',$r['stack']);}Tosee_Loyalty_Admin::select('مبلغ مبنای سکه','basis',$r['basis'],['after'=>'مبلغ کالا پس از تخفیف','before'=>'مبلغ کالا پیش از تخفیف']);Tosee_Loyalty_Admin::check('مالیات در مبلغ حساب شود','tax',$r['tax']);Tosee_Loyalty_Admin::check('ارسال در مبلغ حساب شود؛ بدون فیلتر محصول و دسته','shipping',$r['shipping']);}
        foreach(['start'=>'شروع فعالیت؛ اختیاری','end'=>'پایان فعالیت؛ اختیاری'] as $k=>$l){$date=$r[$k]?Tosee_SMS_Calendar::raw_local('Y-m-d\TH:i',$r[$k]):'';if(isset($raw[$k])&&is_scalar($raw[$k]))$date=$raw[$k];Tosee_Loyalty_Admin::field($l,$k,$date,'datetime-local');}
        echo '</div></details>';self::end_dialog();self::dialog('name',$titles['name'],$kind);self::field('title',$r,'نام قابل فهم برای این تنظیم','text');self::field('description',$r,'توضیح برای مشتری؛ اختیاری','text');echo '<details class="tly-advanced"><summary>تصویر؛ اختیاری</summary>';self::field('image',$r,'نشانی تصویر از رسانه','url');echo '</details>';Tosee_Loyalty_Admin::check('پس از ذخیره فعال باشد','active',$r['active']);self::end_dialog();
        echo '<p data-coin-save-error role="alert"></p><div class="tly-save-bar"><span>برای اعمال تغییرات، ذخیره را بزنید.</span><button type="submit" data-coin-save>ذخیره تنظیمات</button></div></div></form>';
    }
    static function lookup() {
        if(!current_user_can('manage_woocommerce')&&!current_user_can('manage_options'))wp_send_json_error(['message'=>'دسترسی مجاز نیست.'],403);
        if(!check_ajax_referer('tosee_coin_lookup','nonce',false))wp_send_json_error(['message'=>'صفحه را تازه‌سازی کنید.'],403);
        $q=is_string($_GET['q']??null)?sanitize_text_field(wp_unslash($_GET['q'])):'';$q=mb_substr($q,0,80);
        if(mb_strlen($q)<2)wp_send_json_success(['items'=>[]]);$items=[];
        if((isset($_GET['kind'])&&is_string($_GET['kind'])?sanitize_key(wp_unslash($_GET['kind'])):'')==='categories'){$rows=get_terms(['taxonomy'=>'product_cat','hide_empty'=>false,'search'=>$q,'number'=>20]);if(!is_wp_error($rows))foreach($rows as $t)$items[]=['id'=>(int)$t->term_id,'name'=>$t->name];}
        elseif(function_exists('wc_get_product')){$rows=get_posts(['post_type'=>['product','product_variation'],'post_status'=>'publish','s'=>$q,'posts_per_page'=>20,'suppress_filters'=>false]);foreach($rows as $row){$p=wc_get_product($row->ID);if($p)$items[]=['id'=>(int)$p->get_id(),'name'=>$p->get_name().' (#'.$p->get_id().')'];}}
        wp_send_json_success(['items'=>$items]);
    }
}
add_action('wp_ajax_tosee_coin_lookup',['Tosee_Loyalty_Simple_Admin','lookup']);
