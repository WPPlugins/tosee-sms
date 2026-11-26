<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/help.php';
class Tosee_Loyalty_Admin {
    static function fields(){return ['title'=>'عنوان','description'=>'توضیحات','image'=>'نشانی تصویر','points'=>'امتیاز پاداش','unit_amount'=>'مبلغ هر واحد محاسبه','minimum'=>'حداقل مبلغ خرید / سبد','target'=>'هدف مأموریت / حدنصاب','window_days'=>'بازهٔ خرید (روز؛ صفر یعنی از شروع قانون)','limit'=>'حداکثر دفعات برای هر مشتری','cap'=>'سقف امتیاز قانون برای هر مشتری؛ صفر نامحدود','priority'=>'اولویت؛ عدد بزرگ‌تر زودتر','products'=>'شناسه محصولات با ویرگول','categories'=>'شناسه دسته‌ها با ویرگول','cost'=>'هزینه دریافت به امتیاز','value'=>'مقدار تخفیف','capacity'=>'ظرفیت کل صدور؛ صفر نامحدود','valid_days'=>'اعتبار کوپن پس از دریافت (روز)'];}
    static function defaults($kind){return ['kind'=>$kind,'active'=>1,'title'=>'','description'=>'','image'=>'','event'=>'order','points'=>20,'calculation'=>'fixed','unit_amount'=>100000,'minimum'=>0,'target'=>3,'window_days'=>0,'limit'=>$kind==='rule'?100000:1,'cap'=>0,'priority'=>0,'products'=>[],'categories'=>[],'start'=>0,'end'=>0,'stack'=>1,'cost'=>100,'reward_type'=>'percent','value'=>5,'capacity'=>0,'valid_days'=>30,'combine'=>0,'basis'=>'after','tax'=>0,'shipping'=>0];}
    static function clean($raw,$kind){$r=self::defaults($kind);$raw=is_array($raw)?$raw:[];foreach(['title','description'] as $k)$r[$k]=mb_substr(sanitize_text_field(is_scalar($raw[$k]??null)?$raw[$k]:''),0,$k==='title'?100:600);if(!$r['title'])throw new RuntimeException('عنوان را وارد کنید.');
        $r['image']=esc_url_raw(is_string($raw['image']??null)?$raw['image']:'');
        foreach(['points','unit_amount','minimum','target','window_days','limit','cap','priority','cost','value','capacity','valid_days'] as $key){$v=$raw[$key]??$r[$key];if(!is_scalar($v)||!is_numeric($v)||(float)$v<0||(float)$v>1000000000)throw new RuntimeException('مقدار عددی معتبر برای '.esc_html($key).' وارد کنید.');$r[$key]=in_array($key,['minimum','unit_amount','target','value'],true)?(float)$v:(int)$v;}
        foreach(['active','stack','combine','tax','shipping'] as $key)$r[$key]=empty($raw[$key])?0:1;
        foreach(['products','categories'] as $key)$r[$key]=array_values(array_unique(array_filter(array_map('absint',explode(',',is_string($raw[$key]??null)?$raw[$key]:'')))));
        foreach(['start','end'] as $key){$v=Tosee_SMS_Calendar::posted_iso($raw,$key,true);if($v===false)throw new RuntimeException('تاریخ شمسی معتبر وارد کنید.');$r[$key]=0;if($v!==''){try{$r[$key]=(new DateTimeImmutable($v,wp_timezone()))->getTimestamp();}catch(Throwable $e){throw new RuntimeException('تاریخ معتبر نیست.');}}}
        if($r['end']&&$r['start']>$r['end'])throw new RuntimeException('پایان باید پس از شروع باشد.');
        foreach(['event'=>array_keys(Tosee_Loyalty::types()),'calculation'=>['fixed','amount'],'reward_type'=>['percent','fixed_cart','free_shipping'],'basis'=>['before','after']] as $key=>$values){$r[$key]=in_array($raw[$key]??null,$values,true)?$raw[$key]:$r[$key];}
        if(!$r['limit']||($kind!=='reward'&&(!$r['points']||!$r['target']||!$r['unit_amount']))||($kind==='reward'&&(!$r['cost']||!$r['valid_days'])))throw new RuntimeException('امتیاز، هدف، دفعات و اعتبار باید بیشتر از صفر باشند.');
        if($kind==='reward'&&$r['reward_type']==='percent'&&($r['value']<=0||$r['value']>100))throw new RuntimeException('درصد تخفیف باید بین صفر و صد باشد.');
        if($kind==='reward'&&$r['reward_type']==='fixed_cart'&&$r['value']<=0)throw new RuntimeException('مبلغ تخفیف باید مثبت باشد.');
        if(in_array($r['event'],['products','category'],true)&&empty($r[$r['event']==='products'?'products':'categories']))throw new RuntimeException('محصول یا دستهٔ موردنظر را انتخاب کنید.');
        if($r['event']==='profile')$r['limit']=1;
        if($kind==='rule'&&in_array($r['event'],['spend','count'],true)){$r['limit']=1;$r['calculation']='fixed';}
        return $r;
    }
    static function save(){
        if((!current_user_can('manage_woocommerce')&&!current_user_can('manage_options')))wp_die('دسترسی مجاز نیست.','',['response'=>403]);check_admin_referer('tosee_loyalty_admin');$raw=[];
        $fields=array_unique(array_merge(array_keys(self::defaults('rule')),['operation','id','user_id','amount','reason','request','missions','shop','product_hint','singular','plural','earned_message','redeemed_message','club_name','icon','expiry_days','status','refund','enabled','start_tosee_jalali','end_tosee_jalali']));
        foreach($fields as $key){
            if(!isset($_POST[$key]))continue;
            $raw[$key]=is_string($_POST[$key])?mb_substr(sanitize_text_field(wp_unslash($_POST[$key])),0,2000):[];
        }
        foreach(['image','icon'] as $key)if(is_string($raw[$key]??null))$raw[$key]=sanitize_url($raw[$key],['http','https']);
        foreach(['id','user_id','expiry_days'] as $key)if(isset($raw[$key]))$raw[$key]=is_string($raw[$key])&&ctype_digit($raw[$key])?absint($raw[$key]):0;$action=sanitize_key(is_string($raw['operation']??null)?$raw['operation']:'');$uid=get_current_user_id();
        if($action==='entity'){
            $kind=in_array($raw['kind']??'',['rule','mission','reward'],true)?$raw['kind']:'rule';
            try{self::clean($raw,$kind);}catch(RuntimeException $e){self::draft_error($raw,$kind,$e->getMessage());}
        }
        $result=Tosee_Loyalty::safe(function()use($raw,$action,$uid){global $wpdb;
            if($action==='settings'){$old=Tosee_Loyalty::settings();$s=$old;foreach(['enabled','missions','shop','product_hint','tax','shipping'] as $k)$s[$k]=empty($raw[$k])?0:1;foreach(['singular','plural','earned_message','redeemed_message'] as $k)$s[$k]=mb_substr(sanitize_text_field(is_string($raw[$k]??null)?$raw[$k]:$old[$k]),0,180);$s['club_name']=Tosee_Loyalty::clean_club_name($raw['club_name']??$old['club_name']);$s['icon']=esc_url_raw(is_string($raw['icon']??null)?$raw['icon']:'',['http','https']);$s['expiry_days']=min(3650,absint($raw['expiry_days']??0));$s['status']=in_array($raw['status']??'',['processing','completed'],true)?$raw['status']:'completed';$s['refund']=($raw['refund']??'')==='keep'?'keep':'proportional';$s['basis']=($raw['basis']??'')==='before'?'before':'after';if(!$old['started_at']&&$s['enabled'])$s['started_at']=time();update_option('tosee_loyalty',$s,false);return;}
            if($action==='adjust'){$target=absint($raw['user_id']??0);$amount=filter_var($raw['amount']??null,FILTER_VALIDATE_INT);$reason=sanitize_text_field(is_string($raw['reason']??null)?$raw['reason']:'');if(!$target||!get_userdata($target)||!$reason||$amount===false||!$amount||abs($amount)>1000000000)throw new RuntimeException('مشتری، مقدار صحیح و دلیل را کامل کنید.');$request=sanitize_text_field(is_string($raw['request']??null)?$raw['request']:'');if(!wp_is_uuid($request))throw new RuntimeException('شناسه درخواست معتبر نیست.');Tosee_Loyalty_Store::transaction($target,function()use($target,$amount,$reason,$request,$uid){Tosee_Loyalty_Store::expire_locked($target);if($amount<0&&Tosee_Loyalty_Store::wallet($target)['balance']<-$amount)throw new RuntimeException('برداشت بیش از موجودی مجاز نیست.');Tosee_Loyalty_Store::ledger($target,$amount,'admin:'.$request,'adjustment',$reason,0,0,['actor'=>$uid]);});return;}
            $id=absint($raw['id']??0);$old=$id?Tosee_Loyalty_Store::entity($id):null;$kind=in_array($raw['kind']??'',['rule','mission','reward'],true)?$raw['kind']:'rule';if($id&&!$old)throw new RuntimeException('ردیف پیدا نشد.');
            if($old&&Tosee_Loyalty_Store::archived($old))throw new RuntimeException('این مورد از فهرست حذف شده است.');
            if(in_array($action,['disable','delete','copy'],true)){
                $t=Tosee_Loyalty_Store::table('entities');
                if(!$old)throw new RuntimeException('ردیف پیدا نشد.');
                if($action==='copy'){
                    $data=$old['data'];$data['title'].=' (کپی)';
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles the loyalty configuration, ledger and redemption tables; use the database directly to preserve current state and SQL semantics.
                    $ok=$wpdb->insert($t,['kind'=>$old['kind'],'active'=>0,'data'=>wp_json_encode($data),'created_at'=>time()]);
                }else{
                    $changes=['active'=>0,'revision'=>(int)$old['revision']+1];
                    if($action==='delete'){
                        // Hide the configuration while preserving the ID for financial history and reconciliation.
                        $data=$old['data'];$data['archived']=true;$data['active']=0;
                        $changes['data']=wp_json_encode($data);
                    }
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the loyalty configuration, ledger and redemption tables; use the database directly to preserve current state and SQL semantics.
                    $ok=$wpdb->update($t,$changes,['id'=>$id,'revision'=>(int)$old['revision']]);
                }
                if(!$ok)throw new RuntimeException('تغییر انجام نشد؛ فهرست را تازه کنید.');
                return;
            }
            if($action!=='entity')throw new RuntimeException('عملیات معتبر نیست.');$data=self::clean($raw,$kind);$t=Tosee_Loyalty_Store::table('entities');if($old&&$old['kind']!==$kind)throw new RuntimeException('نوع قابل تغییر نیست.');
            // Issued rewards / progressed missions must keep their financial terms; copy to start a new campaign.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the loyalty configuration, ledger and redemption tables; use the database directly to preserve current state and SQL semantics.
            if($old){$used=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE %i=%d',Tosee_Loyalty_Store::table($kind==='reward'?'redemptions':'ledger'),$kind==='reward'?'reward_id':'entity_id',$id));if($used&&$kind!=='rule')throw new RuntimeException('برای حفظ سابقه، از این مورد کپی بسازید؛ غیرفعال‌کردن همچنان ممکن است.');$ok=$wpdb->update($t,['active'=>$data['active'],'revision'=>$old['revision']+1,'data'=>wp_json_encode($data)],['id'=>$id,'revision'=>(int)$old['revision']]);}else $ok=$wpdb->insert($t,['kind'=>$kind,'active'=>$data['active'],'data'=>wp_json_encode($data),'created_at'=>time()]);if(!$ok)throw new RuntimeException('ذخیره انجام نشد؛ صفحه را تازه کنید.');
        });
        if($action==='entity'&&is_wp_error($result))self::draft_error($raw,$kind,$result->get_error_message());
        set_transient('tosee_loyalty_notice_'.$uid,is_wp_error($result)?$result->get_error_message():($action==='delete'?'از فهرست حذف شد. موجودی و سابقهٔ مشتریان حفظ شدند.':'ذخیره شد.'),60);wp_safe_redirect(Tosee_SMS_Admin::url('loyalty',['club'=>in_array($action,['settings','adjust'],true)?($action==='settings'?'settings':'wallets'):Tosee_Loyalty_Simple_Admin::view($raw['kind']??'rule')]));exit;
    }
    static function draft_error($raw,$kind,$message){
        $safe=[];foreach(array_keys(self::defaults($kind)) as $k)if(isset($raw[$k])&&is_scalar($raw[$k]))$safe[$k]=mb_substr(sanitize_text_field((string)$raw[$k]),0,2000);
        $id=absint($raw['id']??0);set_transient('tosee_coin_draft_'.get_current_user_id(),['kind'=>$kind,'id'=>$id,'raw'=>$safe],300);
        set_transient('tosee_loyalty_notice_'.get_current_user_id(),$message,60);
        wp_safe_redirect(Tosee_SMS_Admin::url('loyalty',['club'=>['rule'=>'rules','mission'=>'missions','reward'=>'rewards'][$kind]]+($id?['edit'=>$id]:['create'=>1])));exit;
    }
    static function form_start($op){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tosee_loyalty_admin"><input type="hidden" name="operation" value="'.esc_attr($op).'">';wp_nonce_field('tosee_loyalty_admin');}
    static function field($label,$name,$value,$type='text'){
        $id=wp_unique_id('tly-help-');$tip=Tosee_Loyalty_Help::tip($name);
        echo '<label class="tly-field" data-tly-field="'.esc_attr($name).'"><span>'.esc_html($label).'</span><input type="'.esc_attr($type).'" name="'.esc_attr($name).'" value="'.esc_attr($value).'"'.($type==='number'?' step="any"':'').(in_array($type,['date','datetime-local'],true)?' data-tosee-date="1"':'').($tip?' aria-describedby="'.esc_attr($id).'"':'').'>';
        if($tip)echo '<small id="'.esc_attr($id).'">'.esc_html($tip).'</small>';echo '</label>';
    }
    static function select($label,$name,$value,$options){
        $id=wp_unique_id('tly-help-');$tip=Tosee_Loyalty_Help::tip($name);
        echo '<label class="tly-field" data-tly-field="'.esc_attr($name).'"><span>'.esc_html($label).'</span><select name="'.esc_attr($name).'"'.($tip?' aria-describedby="'.esc_attr($id).'"':'').'>';
        foreach($options as $k=>$v)echo '<option value="'.esc_attr($k).'" '.selected($value,$k,false).'>'.esc_html($v).'</option>';echo '</select>';
        if($tip)echo '<small id="'.esc_attr($id).'">'.esc_html($tip).'</small>';echo '</label>';
    }
    static function check($label,$name,$value){
        $id=wp_unique_id('tly-help-');$tip=Tosee_Loyalty_Help::tip($name);
        echo '<label class="tly-field tly-check" data-tly-field="'.esc_attr($name).'"><span><input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked((int)$value,1,false).($tip?' aria-describedby="'.esc_attr($id).'"':'').'> '.esc_html($label).'</span>';
        if($tip)echo '<small id="'.esc_attr($id).'">'.esc_html($tip).'</small>';echo '</label>';
    }
    static function page(){
        Tosee_Loyalty_Simple_Admin::page();return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        if((!current_user_can('manage_woocommerce')&&!current_user_can('manage_options')))return;Tosee_Loyalty_UI::assets();$views=['dashboard'=>'داشبورد و گزارش','rules'=>'قوانین امتیاز','missions'=>'مأموریت‌ها','rewards'=>'فروشگاه جوایز','wallets'=>'کیف مشتریان','transactions'=>'تراکنش‌ها','settings'=>'تنظیمات'];$view=sanitize_key(is_string($_GET['club']??null)?$_GET['club']:'dashboard');if(!isset($views[$view]))$view='dashboard';
        echo '<section class="tly" dir="rtl"><h1>باشگاه مشتریان طوسی</h1><nav class="tly-nav">';foreach($views as $k=>$v)echo '<a href="'.esc_url(Tosee_SMS_Admin::url('loyalty',['club'=>$k])).'" '.($view===$k?'aria-current="page"':'').'>'.esc_html($v).'</a>';echo '</nav>';
        $notice=get_transient('tosee_loyalty_notice_'.get_current_user_id());if($notice){delete_transient('tosee_loyalty_notice_'.get_current_user_id());echo '<p role="status">'.esc_html($notice).'</p>';}
        if(!class_exists('WooCommerce'))echo '<p role="status">خرید، کوپن و فروشگاه جوایز نیازمند ووکامرس‌اند؛ قوانین تکمیل حساب مستقل‌اند.</p>';
        Tosee_Loyalty_Help::$context=$view;Tosee_Loyalty_Help::render($view);
        if($view==='settings')self::settings_form();elseif(in_array($view,['rules','missions','rewards'],true))self::entities_page(['rules'=>'rule','missions'=>'mission','rewards'=>'reward'][$view]);elseif($view==='wallets')self::wallets();elseif($view==='transactions')Tosee_Loyalty_UI::history(0,true);else self::dashboard();echo '</section>';
    }
    static function settings_form(){$s=Tosee_Loyalty::settings();self::form_start('settings');echo '<div class="tly-grid">';foreach(['enabled'=>'فعال‌سازی باشگاه','missions'=>'مأموریت‌ها','shop'=>'فروشگاه جوایز','product_hint'=>'نمایش تخمین پاداش محصول'] as $k=>$l)self::check($l,$k,$s[$k]);foreach(['singular'=>'نام مفرد امتیاز','plural'=>'نام جمع امتیاز','icon'=>'نشانی تصویر امتیاز','expiry_days'=>'انقضا پس از صدور (روز؛ صفر بدون انقضا)','earned_message'=>'پیام دریافت امتیاز','redeemed_message'=>'پیام دریافت جایزه'] as $k=>$l)self::field($l,$k,$s[$k],$k==='expiry_days'?'number':'text');self::select('وضعیت واجد شرایط','status',$s['status'],['completed'=>'تکمیل‌شده','processing'=>'در حال انجام (پرداخت‌شده)']);self::select('سیاست مرجوعی','refund',$s['refund'],['proportional'=>'اصلاح متناسب؛ امتیاز خرج‌شده بدهی ایجاد می‌کند','keep'=>'حفظ پاداش پس از مرجوعی']);self::select('مبنای پیش‌فرض قوانین جدید','basis',$s['basis'],['after'=>'مبلغ کالا پس از تخفیف','before'=>'مبلغ کالا پیش از تخفیف']);self::check('مالیات در مبنا','tax',$s['tax']);self::check('ارسال در مبنا','shipping',$s['shipping']);echo '</div><p>پیش‌فرض: مبلغ کالا پس از تخفیف، بدون مالیات و ارسال، برحسب واحد پول فروشگاه. تنظیم مبنا در هر قانون قابل انتخاب است. سفارش‌های پیش از اولین فعال‌سازی یا ایجاد قانون پاداش نمی‌گیرند. تاریخ‌های ورودی شمسی‌اند و ساعت با منطقه زمانی سایت محاسبه می‌شود.</p><p>تکمیل حساب یعنی نام، نام خانوادگی و ایمیل معتبر. امتیاز در انتظار: صفر؛ صدور فقط پس از وضعیت انتخابی انجام می‌شود. انقضا برای هر تراکنش هنگام صدور تثبیت می‌شود. بدهی، دریافت جایزه را تا جبران متوقف می‌کند.</p><p>رنگ و فونت از <a href="'.esc_url(Tosee_SMS_Admin::url('design')).'">طراحی مشترک طوسی</a> خوانده می‌شوند. برای کوپن ارسال رایگان، روش بومی «ارسال رایگان با کوپن معتبر» باید در منطقهٔ ارسال فعال باشد.</p>';submit_button('ذخیره تنظیمات باشگاه');echo '</form>';}
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
    static function entities_page($kind){$id=absint($_GET['edit']??0);$r=$id?Tosee_Loyalty_Store::entity($id):self::defaults($kind);if(!$r||($r['kind']??'')!==$kind)$r=self::defaults($kind);if(!$id){$s=Tosee_Loyalty::settings();foreach(['basis','tax','shipping'] as $k)$r[$k]=$s[$k];}
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $preset=sanitize_key(is_string($_GET['preset']??null)?$_GET['preset']:'');if(!$id&&$preset==='first'){$r['event']='first_order';$r['title']='پاداش اولین خرید';$r['limit']=1;}elseif(!$id&&$preset==='order'){$r['event']='order';$r['title']='سکه برای هر خرید';}elseif(!$id&&$preset==='coupon'){$r['title']='۱۰۰ سکه برای تخفیف ۵ درصد';}
        echo '<div class="tly-cards">';foreach(Tosee_Loyalty_Store::listed_entities($kind) as $e){echo '<article><h3>'.esc_html($e['title']).'</h3><p>'.($e['active']?'فعال':'غیرفعال').'</p><a href="'.esc_url(Tosee_SMS_Admin::url('loyalty',['club'=>$kind==='rule'?'rules':($kind==='mission'?'missions':'rewards'),'edit'=>$e['id']])).'">ویرایش</a>';foreach(['copy'=>'کپی','disable'=>'غیرفعال','delete'=>'حذف ایمن از انتشار'] as $op=>$label){self::form_start($op);echo '<input type="hidden" name="id" value="'.(int)$e['id'].'">';submit_button($label,'secondary','submit',false);echo '</form>';}echo '</article>';}echo '</div><h2>'.($id?'ویرایش':'ایجاد').'</h2>';
        self::form_start('entity');echo '<div class="tly-help tly-summary" aria-live="polite"><strong>خلاصهٔ تنظیم فعلی</strong><p data-tly-rule-summary data-tly-unit="'.esc_attr(Tosee_Loyalty::settings()['plural']).'">برای ساخت قانون، فعالیت و مقدار پاداش را انتخاب کنید.</p></div><input type="hidden" name="kind" value="'.esc_attr($kind).'"><input type="hidden" name="id" value="'.esc_attr($id).'"><div class="tly-grid">';self::check('فعال / منتشر','active',$r['active']);
        $keys=$kind==='reward'?['title','description','image','cost','value','limit','capacity','valid_days','minimum','products','categories']:['title','description','image','points','unit_amount','minimum','target','window_days','limit','cap','priority','products','categories'];
        foreach($keys as $key)self::field(self::fields()[$key],$key,is_array($r[$key])?implode(',',$r[$key]):$r[$key],in_array($key,['title','description','image','products','categories'],true)?'text':'number');
        if($kind==='reward'){self::select('نوع جایزه','reward_type',$r['reward_type'],['percent'=>'تخفیف درصدی','fixed_cart'=>'تخفیف مبلغ ثابت','free_shipping'=>'ارسال رایگان']);self::check('ترکیب با کوپن‌های دیگر','combine',$r['combine']);}else{self::select('رویداد / فعالیت','event',$r['event'],Tosee_Loyalty::types());if($kind==='rule'){self::select('محاسبه امتیاز','calculation',$r['calculation'],['fixed'=>'امتیاز ثابت','amount'=>'برای هر واحد مبلغ، امتیاز تعیین‌شده']);self::check('هم‌زمانی با قوانین بعدی','stack',$r['stack']);}self::select('مبنای مبلغ','basis',$r['basis'],['after'=>'پس از تخفیف','before'=>'پیش از تخفیف']);self::check('شامل مالیات','tax',$r['tax']);self::check('شامل ارسال؛ فقط بدون فیلتر محصول/دسته','shipping',$r['shipping']);}
        foreach(['start'=>'شروع عرضه / فعالیت','end'=>'پایان عرضه / فعالیت'] as $key=>$label)self::field($label,$key,$r[$key]?Tosee_SMS_Calendar::raw_local('Y-m-d\TH:i',$r[$key]):'','datetime-local');
        echo '</div><p>فهرست محصول و دسته اختیاری است؛ شناسه‌ها از ووکامرس خوانده می‌شوند. برای قانون تعداد/مجموع خرید، هدف و بازه را تنظیم کنید؛ پاداش حدنصاب یک‌بار صادر می‌شود. مأموریت‌ها به‌صورت خودکار پاداش می‌دهند. با مرجوعی، پیشرفت اصلاح و پاداش مأموریت نامعتبر پس گرفته می‌شود؛ همان دور دوباره پاداش نمی‌گیرد.</p>';submit_button('ذخیره');echo '</form>';}
    static function wallets(){global $wpdb;$nonce=is_string($_GET['_tosee_club_view']??null)?sanitize_text_field(wp_unslash($_GET['_tosee_club_view'])):'';$valid_nav=(bool)wp_verify_nonce($nonce,'tosee_club_view');$uid=$valid_nav?absint($_GET['customer']??0):0;echo '<form method="get"><input type="hidden" name="page" value="tosee-sms"><input type="hidden" name="tab" value="loyalty"><input type="hidden" name="club" value="wallets">';wp_nonce_field('tosee_club_view','_tosee_club_view',false);self::field('شناسه مشتری','customer',$uid,'number');submit_button('مشاهده','secondary');echo '</form>';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the loyalty configuration, ledger and redemption tables; use the database directly to preserve current state and SQL semantics.
        if($uid&&get_userdata($uid)){Tosee_Loyalty_UI::wallet($uid);self::form_start('adjust');echo '<input type="hidden" name="user_id" value="'.esc_attr($uid).'"><input type="hidden" name="request" value="'.esc_attr(wp_generate_uuid4()).'">';self::field('تغییر امتیاز؛ منفی برای برداشت','amount',0,'number');self::field('دلیل الزامی','reason','');submit_button('ثبت تراکنش اصلاحی');echo '</form>';Tosee_Loyalty_UI::history($uid,true);}else{$page=Tosee_Loyalty_UI::page_number();$rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY updated_at DESC LIMIT 20 OFFSET %d',Tosee_Loyalty_Store::table('wallets'),($page-1)*20));foreach($rows as $r)echo '<p><a href="'.esc_url(Tosee_SMS_Admin::url('loyalty',['club'=>'wallets','customer'=>$r->user_id])).'">مشتری '.(int)$r->user_id.'</a> — '.esc_html($r->balance).'</p>';Tosee_Loyalty_UI::pagination($page,count($rows));}}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the loyalty configuration, ledger and redemption tables; use the database directly to preserve current state and SQL semantics.
    static function dashboard(){global $wpdb;$w=Tosee_Loyalty_Store::table('wallets');$r=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS users,COALESCE(SUM(earned),0) AS earned,COALESCE(SUM(spent),0) AS spent,COALESCE(SUM(expired),0) AS expired FROM %i",$w));$count=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',Tosee_Loyalty_Store::table('redemptions')));echo '<div class="tly-cards">';foreach(['کاربران دارای کیف'=>$r->users,'امتیاز صادرشده'=>$r->earned,'مصرف‌شده'=>$r->spent,'منقضی‌شده'=>$r->expired,'جوایز دریافت‌شده'=>$count] as $k=>$v)echo '<article><strong>'.esc_html($k).'</strong><p>'.esc_html(number_format_i18n($v)).'</p></article>';echo '</div><h2>شروع با قالب آماده</h2>';foreach(['first'=>['rules','پاداش اولین خرید'],'order'=>['rules','سکه برای هر خرید'],'coupon'=>['rewards','تبدیل سکه به تخفیف']] as $key=>$v)echo '<p><a href="'.esc_url(Tosee_SMS_Admin::url('loyalty',['club'=>$v[0],'preset'=>$key])).'">'.esc_html($v[1]).'</a></p>';}
}

require_once __DIR__.'/simple-admin.php';
