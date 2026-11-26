<?php
defined('ABSPATH')||exit;
/** Simple shipping profiles. Native WooCommerce owns the cart, taxes and orders. */
class Tosee_Delivery_Profiles {
 static function boot(){
  add_action('admin_post_tosee_delivery_profile',[__CLASS__,'save']);
  add_filter('woocommerce_package_rates',[__CLASS__,'rates'],PHP_INT_MAX,2);
  add_action('woocommerce_product_options_shipping',function(){woocommerce_wp_select(['id'=>'_tosee_parcel_size','label'=>'ماهیت مرسوله در طوسی','options'=>self::sizes(),'desc_tip'=>true,'description'=>'برای ترکیب چند کالا، بزرگ‌ترین اندازه ملاک است. مقدار پیش‌فرض کوچک است.']);});
  add_action('woocommerce_admin_process_product_object',function($p){
      if(!current_user_can('edit_post',$p->get_id()))return;
      $nonce=isset($_POST['woocommerce_meta_nonce'])&&is_string($_POST['woocommerce_meta_nonce'])?sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])):'';
      if(!wp_verify_nonce($nonce,'woocommerce_save_data'))return;
      $size=is_string($_POST['_tosee_parcel_size']??null)?sanitize_key(wp_unslash($_POST['_tosee_parcel_size'])):'';
      if(isset(self::sizes()[$size]))$p->update_meta_data('_tosee_parcel_size',$size);
  });
 }
 static function sizes(){return ['small'=>'کوچک','medium'=>'متوسط','large'=>'بزرگ'];}
 static function states(){return WC()->countries->get_states('IR')?:[];}
 static function presets(){return ['1'=>[['09:00','21:00']],'2'=>[['09:00','15:00'],['15:00','21:00']],'3'=>[['09:00','13:00'],['13:00','17:00'],['17:00','21:00']],'4'=>[['09:00','12:00'],['12:00','15:00'],['15:00','18:00'],['18:00','21:00']],'6'=>[['09:00','11:00'],['11:00','13:00'],['13:00','15:00'],['15:00','17:00'],['17:00','19:00'],['19:00','21:00']]];}
 static function names(){return ['1'=>'یک بازهٔ دوازده‌ساعته','2'=>'دو بازهٔ شش‌ساعته','3'=>'سه بازهٔ چهارساعته','4'=>'چهار بازهٔ سه‌ساعته','6'=>'شش بازهٔ دوساعته'];}
 static function rates($rates,$package){if(!Tosee_Delivery::active()||empty(Tosee_Delivery::settings()['takeover_ack'])||!array_filter(Tosee_Delivery::methods(),fn($c)=>!empty($c['enabled'])))return $rates;$own=array_filter($rates,fn($r)=>$r->get_method_id()==='tosee_delivery');return $own?:$rates;}
 static function clean($raw,$id,$old=null){
  if(!is_array($raw)||empty($raw['_complete']))throw new Tosee_Delivery_Failure('configuration','فرم کامل دریافت نشده است. دوباره صفحه را باز کنید.');
  $type=Tosee_Delivery_Admin::str($raw,'type');if(!isset(Tosee_Delivery::types()[$type]))throw new Tosee_Delivery_Failure('configuration','نوع ارسال را انتخاب کنید.');
  $c=$old?:Tosee_Delivery::defaults($id,$type);$c['id']=$id;$c['type']=$type;$c['profile']=1;unset($c['legacy_today']);
  if($type==='store_pickup'){
   $c=Tosee_Delivery::pickup_method($c);
   if(!$old||$old['type']!=='store_pickup')$c['title']=Tosee_Delivery::types()['store_pickup'];
   $c['enabled']=empty($raw['enabled'])?0:1;
   foreach(['pickup_address','pickup_phone','pickup_hours','pickup_note'] as $key)$c[$key]=mb_substr(Tosee_Delivery_Admin::str($raw,$key),0,500);
   if(!Tosee_Delivery::pickup($c)['address'])throw new Tosee_Delivery_Failure('configuration','نشانی فروشگاه یا انبار را تکمیل کنید.');
   if($c['pickup_hours']==='')throw new Tosee_Delivery_Failure('configuration','ساعات دریافت حضوری را وارد کنید.');
   return $c;
  }
  $c['title']=mb_substr(Tosee_Delivery_Admin::str($raw,'title'),0,100);if(!$c['title'])throw new Tosee_Delivery_Failure('configuration','نام تنظیمات را وارد کنید.');
  $size=Tosee_Delivery_Admin::str($raw,'parcel_size');if(!isset(self::sizes()[$size])&&!($old&&$old['parcel_size']==='all'&&$size==='all'))throw new Tosee_Delivery_Failure('configuration','ماهیت مرسوله را انتخاب کنید.');$c['parcel_size']=$size;
  $states=is_array($raw['states']??null)?$raw['states']:[];$c['states']=[];foreach($states as $state){if(!is_string($state)||!isset(self::states()[$state]))throw new Tosee_Delivery_Failure('configuration','استان انتخاب‌شده معتبر نیست.');$c['states'][]=$state;}$c['states']=array_values(array_unique($c['states']));if(!$c['states'])throw new Tosee_Delivery_Failure('configuration','حداقل یک استان را انتخاب کنید.');
  $c['enabled']=empty($raw['enabled'])?0:1;$lead=Tosee_Delivery_Admin::number($raw,'lead_days',-1);if(floor($lead)!=$lead||$lead>4)throw new Tosee_Delivery_Failure('configuration','زمان ارسال را از همان‌روز تا چهار روز انتخاب کنید.');$c['lead_days']=(int)$lead;$c['days']=$c['lead_days']+7;
  $preset=Tosee_Delivery_Admin::str($raw,'preset');$c['preset']=$preset;
  if($preset==='legacy'&&$old&&$old['type']==='scheduled_delivery'){$c['mode']=$old['mode'];}
  elseif(isset(self::presets()[$preset])){
   $rows=[];$caps=[];foreach(self::presets()[$preset] as $i=>[$a,$b]){
    $r=$raw['windows'][$preset][$i]??[];if(!is_array($r))throw new Tosee_Delivery_Failure('configuration','بازه معتبر نیست.');$on=!empty($r['enabled']);$capacity=$on?Tosee_Delivery_Admin::number($r,'capacity',0):0;
    if($on&&($capacity<1||floor($capacity)!=$capacity))throw new Tosee_Delivery_Failure('configuration','ظرفیت هر بازهٔ روشن باید عدد صحیح بزرگ‌تر از صفر باشد.');
    $caps[$i]=['enabled'=>$on?1:0,'capacity'=>(int)$capacity];
    if($on)foreach(range(0,6) as $d)$rows[]=['weekday'=>$d,'start'=>$a,'end'=>$b,'capacity'=>(int)$capacity,'surcharge'=>0,'enabled'=>1];
   }
   if(!$rows)throw new Tosee_Delivery_Failure('configuration','حداقل یک بازه را روشن و ظرفیت آن را وارد کنید.');$c['mode']='slot';$c['slots']=$rows;$c['preset_capacities']=$caps;$c['weekdays']=array_fill(0,7,1);$c['exceptions']=[];
  }else throw new Tosee_Delivery_Failure('configuration','یک الگوی بازهٔ تحویل را انتخاب کنید.');
  $c['price_mode']='fixed';$c['cost']=Tosee_Delivery_Admin::number($raw,'cost');$c['today_extra']=Tosee_Delivery_Admin::number($raw,'today_extra');$c['urgent_cost']=0;$c['unit_cost']=0;$c['rules']=[];$c['groups']=[];$c['tiers']=[];
  $free=!empty($raw['free_enabled']);$c['free_over']=$free?Tosee_Delivery_Admin::number($raw,'free_over'):0;if($free&&$c['free_over']<=0)throw new Tosee_Delivery_Failure('configuration','حداقل مبلغ خرید برای ارسال رایگان را وارد کنید.');
  $c['prep']=(int)Tosee_Delivery_Admin::number($raw,'prep',0);$c['gap']=0;$c['next_cutoff']='';$c['accept_from']='00:00';$c['accept_until']=Tosee_Delivery_Admin::str($raw,'accept_until','23:59');if(!Tosee_Delivery::clock($c['accept_until']))throw new Tosee_Delivery_Failure('configuration','ساعت پایان پذیرش امروز معتبر نیست.');
  foreach(['description','guide','pickup_address','pickup_phone','pickup_hours','pickup_note','estimate'] as $key)$c[$key]=mb_substr(Tosee_Delivery_Admin::str($raw,$key,$c[$key]??''),0,500);
  $c['taxable']=empty($raw['taxable'])?0:1;if($c['mode']==='none')$c['estimate']=($c['lead_days']===0?'آماده‌سازی همان‌روز':'آماده‌سازی تا '.$c['lead_days'].' روز بعد').'؛ زمان دریافت را با فروشگاه هماهنگ کنید.';return $c;
 }
 /** Sanitize only supported form fields, including invalid drafts, before storage.
  * Semantic validation stays in clean(); malformed nested values are discarded.
  */
 static function sanitize_profile_input($raw){
  if(!is_array($raw))return [];
  $out=[];
  $fields=['_complete','type','title','parcel_size','enabled','lead_days','preset','cost','today_extra','free_enabled','free_over','prep','accept_until','description','guide','pickup_address','pickup_phone','pickup_hours','pickup_note','estimate','taxable'];
  foreach($fields as $key){
   if(isset($raw[$key])&&is_scalar($raw[$key]))$out[$key]=mb_substr(sanitize_text_field((string)$raw[$key]),0,500);
  }
  if(is_array($raw['states']??null)){
   $out['states']=[];
   foreach(array_slice($raw['states'],0,100) as $state)if(is_string($state))$out['states'][]=sanitize_text_field($state);
  }
  if(is_array($raw['windows']??null))foreach(self::presets() as $preset=>$slots){
   if(!is_array($raw['windows'][$preset]??null))continue;
   foreach($slots as $i=>$slot){
    $row=$raw['windows'][$preset][$i]??[];
    if(!is_array($row))continue;
    foreach(['enabled','capacity'] as $key)if(isset($row[$key])&&is_scalar($row[$key]))$out['windows'][$preset][$i][$key]=mb_substr(sanitize_text_field((string)$row[$key]),0,40);
   }
  }
  return $out;
 }
 static function request_input($raw){
  if(!is_array($raw))return [];
  $out=[];
  foreach(['operation','id','enabled','takeover_ack','ttl','customer_sms','admin_sms','customer_template','admin_template'] as $key){
   if(isset($raw[$key])&&is_scalar($raw[$key]))$out[$key]=sanitize_text_field((string)$raw[$key]);
  }
  foreach(['customer_map','admin_map'] as $map)foreach(['token10','token20'] as $token){
   if(is_array($raw[$map]??null)&&is_string($raw[$map][$token]??null))$out[$map][$token]=sanitize_key($raw[$map][$token]);
  }
  if(isset($raw['profile']))$out['profile']=self::sanitize_profile_input($raw['profile']);
  return $out;
 }
 static function save(){
  if(!current_user_can('manage_woocommerce'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);check_admin_referer('tosee_delivery_profile');$raw=self::request_input(wp_unslash($_POST));$op=Tosee_Delivery_Admin::str($raw,'operation');$id=Tosee_Delivery_Admin::str($raw,'id');$s=Tosee_Delivery::settings();$all=Tosee_Delivery::methods();
  try{
   if($op==='preferences'){
    $enabled=!empty($raw['enabled']);if($enabled&&empty($raw['takeover_ack']))throw new Tosee_Delivery_Failure('configuration','هشدار جایگزینی تنظیمات حمل‌ونقل ووکامرس را تأیید کنید.');if($enabled&&empty($s['takeover_ack'])&&empty($raw['takeover_ack']))throw new Tosee_Delivery_Failure('configuration','هشدار جایگزینی تنظیمات حمل‌ونقل ووکامرس را تأیید کنید.');
    if(get_option('tosee_delivery_schema')!=='2')throw new Tosee_Delivery_Failure('schema','جدول رزرو آماده نیست.');$s['enabled']=$enabled?1:0;if(!empty($raw['takeover_ack']))$s['takeover_ack']=1;$s['ttl']=(int)Tosee_Delivery_Admin::number($raw,'ttl',10);if($s['ttl']<2||$s['ttl']>60)throw new Tosee_Delivery_Failure('configuration','اعتبار رزرو باید بین ۲ و ۶۰ دقیقه باشد.');
   }elseif($op==='sms'){
    foreach(['customer','admin'] as $who){$s[$who.'_sms']=empty($raw[$who.'_sms'])?0:1;$template=Tosee_Delivery_Admin::str($raw,$who.'_template');if(($template&&!preg_match('/^[A-Za-z0-9-]{1,100}$/D',$template))||($s[$who.'_sms']&&!$template))throw new Tosee_Delivery_Failure('configuration','نام الگوی پیامک معتبر نیست.');$s[$who.'_template']=$template;foreach(['token10','token20'] as $token){$v=Tosee_Delivery_Admin::str((array)($raw[$who.'_map']??[]),$token);if(!isset(Tosee_Delivery_Checkout::sms_sources()[$v]))throw new Tosee_Delivery_Failure('configuration','نگاشت پیامک معتبر نیست.');$s[$who.'_map'][$token]=$v;}}
   }elseif($op==='profile'){
    $old=$all[$id]??null;if($id==='new')$id='profile_'.str_replace('-','',wp_generate_uuid4());elseif(!$old)throw new Tosee_Delivery_Failure('configuration','تنظیمات پیدا نشد.');
    $all[$id]=self::clean($raw['profile']??null,$id,$old);update_option('tosee_delivery_methods',$all,false);
   }elseif(in_array($op,['toggle','delete'],true)&&isset($all[$id])){
    if($op==='delete')unset($all[$id]);else{$all[$id]['enabled']=$all[$id]['enabled']?0:1;if($all[$id]['enabled']&&!Tosee_Delivery_Admin::ready($all[$id]))throw new Tosee_Delivery_Failure('configuration','تنظیمات کامل نیست.');}update_option('tosee_delivery_methods',$all,false);
   }else throw new Tosee_Delivery_Failure('configuration','عملیات معتبر نیست.');
   $s['revision']++;update_option('tosee_delivery_settings',$s,false);WC_Cache_Helper::get_transient_version('shipping',true);wp_safe_redirect(Tosee_SMS_Admin::url('delivery',['saved'=>1]));exit;
  }catch(Throwable $e){set_transient('tosee_delivery_error_'.get_current_user_id(),Tosee_Delivery::failure($e)->get_error_message(),120);if($op==='profile')set_transient('tosee_delivery_profile_draft_'.get_current_user_id(),['id'=>isset($all[$id])?$id:'new','data'=>$raw['profile']??[]],300);wp_safe_redirect(Tosee_SMS_Admin::url('delivery',$op==='profile'?['edit'=>isset($all[$id])?$id:'new']:[]));exit;}
 }
 static function form($op,$id=''){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="td-profile-form"><input type="hidden" name="action" value="tosee_delivery_profile"><input type="hidden" name="operation" value="'.esc_attr($op).'"><input type="hidden" name="id" value="'.esc_attr($id).'">';wp_nonce_field('tosee_delivery_profile');}
 static function page(){
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
  if(!current_user_can('manage_woocommerce'))return;if(!class_exists('WooCommerce')){echo '<p>ووکامرس را فعال کنید.</p>';return;}$all=Tosee_Delivery::methods();
  $nonce=is_string($_GET['_tosee_delivery_view']??null)?sanitize_text_field(wp_unslash($_GET['_tosee_delivery_view'])):'';
  $view=wp_verify_nonce($nonce,'tosee_delivery_view');
  $edit=$view&&is_string($_GET['edit']??null)?sanitize_key(wp_unslash($_GET['edit'])):'';$s=Tosee_Delivery::settings();
  echo '<div class="td-admin td-profiles" dir="rtl">';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
  if($e=get_transient('tosee_delivery_error_'.get_current_user_id())){echo '<p class="td-error" role="alert">'.esc_html($e).'</p>';delete_transient('tosee_delivery_error_'.get_current_user_id());}if(isset($_GET['saved']))echo '<p class="td-success" role="status">تنظیمات ذخیره شد.</p>';
  if($s['enabled']&&!array_filter($all,fn($c)=>!empty($c['enabled'])))echo '<p class="td-takeover-warning">هیچ روش ارسال طوسی فعال نیست. روش‌های ووکامرس تا فعال‌شدن یک روش طوسی در دسترس می‌مانند.</p>';
  if($edit==='new'||isset($all[$edit])){self::editor($edit==='new'?null:$all[$edit]);echo '</div>';return;}
  echo '<details class="td-preferences"><summary>فعال‌سازی و تنظیمات کلی ارسال</summary>';self::form('preferences');Tosee_Delivery_Admin::check('فعال‌سازی مدیریت ارسال طوسی','enabled',$s['enabled']);
  echo '<div class="td-takeover-warning" role="note"><strong>تغییر مرجع تنظیمات حمل‌ونقل</strong><p>با فعال‌کردن این بخش، اگر روش قابل استفاده‌ای از طوسی برای سبد وجود داشته باشد، روش‌های قبلی ووکامرس و افزونه‌های دیگر نمایش داده نمی‌شوند. اگر هیچ روش طوسی قابل استفاده نباشد، روش‌های قبلی باقی می‌مانند. روش، هزینه و ظرفیت را از تنظیمات طوسی تعریف کنید. تنظیمات قبلی حذف نمی‌شوند و با خاموش‌کردن طوسی برمی‌گردند.</p>';
  Tosee_Delivery_Admin::check('متوجه شدم؛ تنظیمات ارسال طوسی جایگزین روش‌های قبلی حمل‌ونقل شود','takeover_ack',!empty($s['takeover_ack']));echo '</div>';Tosee_Delivery_Admin::field('اعتبار رزرو موقت (دقیقه)','ttl',$s['ttl'],'number','۲ تا ۶۰ دقیقه؛ رزرو متصل به سفارش تا لغو یا شکست پرداخت حفظ می‌شود.');echo '<button class="button button-primary">ذخیرهٔ تنظیمات کلی</button></form></details>';
  if($s['enabled']&&empty($s['takeover_ack']))echo '<p class="td-takeover-warning">ارسال طوسی از نسخهٔ قبل فعال است. برای جایگزینی روش‌های ووکامرس، هشدار بخش فعال‌سازی را تأیید و ذخیره کنید؛ تا آن زمان روش‌های قبلی نیز نمایش داده می‌شوند.</p>';
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
  $q=$view&&is_string($_GET['delivery_search']??null)?mb_substr(sanitize_text_field(wp_unslash($_GET['delivery_search'])),0,120):'';
  $status=$view&&is_string($_GET['profile_status']??null)?sanitize_key(wp_unslash($_GET['profile_status'])):'';
  $size=$view&&is_string($_GET['profile_size']??null)?sanitize_key(wp_unslash($_GET['profile_size'])):'';
  echo '<div class="td-list-toolbar"><a class="button button-primary" href="'.esc_url(Tosee_SMS_Admin::url('delivery',['edit'=>'new'])).'">＋ ایجاد تنظیمات جدید</a><form method="get"><input type="hidden" name="page" value="tosee-sms"><input type="hidden" name="tab" value="delivery"><input type="hidden" name="_tosee_delivery_view" value="'.esc_attr(wp_create_nonce('tosee_delivery_view')).'"><label class="screen-reader-text" for="td-search">جستجو</label><input id="td-search" type="search" name="delivery_search" placeholder="نام تنظیمات یا استان" value="'.esc_attr($q).'">';Tosee_Delivery_Admin::select('وضعیت','profile_status',$status,[''=>'همه','on'=>'فعال','off'=>'غیرفعال']);Tosee_Delivery_Admin::select('ماهیت','profile_size',$size,[''=>'همه']+self::sizes());echo '<button class="button">فیلتر</button></form></div>';
  $rows=array_filter($all,function($c)use($q,$status,$size){$labels=array_intersect_key(self::states(),array_flip($c['states']?:array_keys(self::states())));return (!$q||mb_stripos($c['title'].' '.implode(' ',$labels),$q)!==false)&&(!$status||($status==='on')===(bool)$c['enabled'])&&(!$size||$c['parcel_size']===$size);});
  if(!$rows)echo '<section class="td-empty"><h3>تنظیماتی پیدا نشد</h3><p>برای شروع، تنظیمات ارسال بسازید؛ ماهیت، استان، زمان و هزینه را مرحله‌به‌مرحله انتخاب می‌کنید.</p></section>';
  else {echo '<div class="td-table"><table class="widefat td-settings-table"><thead><tr><th>نام تنظیمات</th><th>روش</th><th>ماهیت</th><th>استان‌ها</th><th>بازهٔ تحویل</th><th>هزینه</th><th>وضعیت</th><th>مدیریت</th></tr></thead><tbody>';foreach($rows as $id=>$c){$pickup=$c['type']==='store_pickup';echo '<tr><td><strong>'.esc_html($c['title']).'</strong></td><td>'.esc_html(Tosee_Delivery::types()[$c['type']]).'</td><td>'.esc_html($pickup?'—':(self::sizes()[$c['parcel_size']]??'همه')).'</td><td>'.esc_html($pickup?'—':($c['states']?count($c['states']).' استان':'همهٔ استان‌ها')).'</td><td>'.esc_html($pickup?($c['pickup_hours']?:'تنظیم نشده'):(self::names()[$c['preset']]??($c['mode']==='none'?'بدون رزرو زمان':'برنامهٔ قبلی'))).'</td><td>'.wp_kses_post(wc_price($c['cost'])).'</td><td><span class="td-status '.($c['enabled']?'is-complete':'').'">'.($c['enabled']?'فعال':'غیرفعال').'</span></td><td><a class="button" href="'.esc_url(Tosee_SMS_Admin::url('delivery',['edit'=>$id])).'">ویرایش</a>';self::form('toggle',$id);echo '<button class="button">'.($c['enabled']?'خاموش':'روشن').'</button></form>';self::form('delete',$id);echo '<button class="button" data-td-delete>حذف</button></form></td></tr>';}echo '</tbody></table></div>';}
  echo '<details class="td-optional"><summary>ظرفیت و سفارش‌های رزروشده</summary>';Tosee_Delivery_Admin::overview();echo '</details><details class="td-optional"><summary>پیامک اختیاری تحویل</summary>';self::sms_form();echo '</details></div>';
 }
 static function sms_form(){// The existing settings endpoint receives its complete independent SMS form.
  $s=Tosee_Delivery::settings();self::form('sms');foreach(['customer'=>'مشتری','admin'=>'مدیر'] as $who=>$label){echo '<section data-td-sms="'.esc_attr($who).'"><h3>پیامک '.esc_attr($label).'</h3>';Tosee_Delivery_Admin::check('ارسال اختیاری',$who.'_sms',$s[$who.'_sms']);Tosee_Delivery_Admin::field('نام الگوی تأییدشدهٔ طوسی',$who.'_template',$s[$who.'_template']);echo '<p class="ta-muted"><bdi>%token</bdi> خودکار از شمارهٔ سفارش پر می‌شود.</p>';foreach(['token10','token20'] as $token){Tosee_Delivery_Admin::select('%'.$token,$who.'_map['.$token.']',$s[$who.'_map'][$token],Tosee_Delivery_Checkout::sms_sources(),'data-td-map="'.$token.'"');echo '<p class="ta-muted">'.esc_html(Tosee_SMS_Admin::token_hint($token,true)).'</p>';}Tosee_SMS_Pattern_Preview::render('delivery_'.$who);echo '</section>';}echo '<button class="button button-primary">ذخیرهٔ تنظیمات پیامک</button></form>';
 }
 static function step($id,$title){echo '<button type="button" class="td-step" data-td-open="'.esc_attr($id).'"><span class="td-step-icon" aria-hidden="true">!</span><span><strong>'.esc_html($title).'</strong><small data-td-summary="'.esc_attr($id).'">تکمیل نشده</small></span><span class="td-status" data-td-state="'.esc_attr($id).'">تکمیل نشده ‹</span></button>';}
 static function dialog($id,$title){echo '<dialog class="td-dialog" data-td-dialog="'.esc_attr($id).'" aria-labelledby="td-title-'.esc_attr($id).'"><header><h3 id="td-title-'.esc_attr($id).'">'.esc_html($title).'</h3><button type="button" data-td-cancel aria-label="بستن">×</button></header><div class="td-dialog-body">';}
 static function end_dialog(){echo '</div><footer><span data-td-dialog-error role="alert"></span><button type="button" class="button button-primary" data-td-confirm>تأیید</button></footer></dialog>';}
 static function editor($c){
  $id=$c['id']??'new';$existing=$c!==null;$c=$c?:Tosee_Delivery::defaults('new','scheduled_delivery');if(!$existing){$c['title']='';$c['parcel_size']='';$c['enabled']=1;$c['prep']=0;$c['lead_days']='';$c['cost']='';}$draft=get_transient('tosee_delivery_profile_draft_'.get_current_user_id());if(is_array($draft)&&$draft['id']===$id&&is_array($draft['data'])){$c=array_replace($c,$draft['data']);delete_transient('tosee_delivery_profile_draft_'.get_current_user_id());}
  $pickup=$c['type']==='store_pickup';
  $preset=$pickup?'':($c['preset']?:($existing?'legacy':''));if(!$pickup&&$existing&&empty($c['profile']))echo '<p class="td-takeover-warning">تنظیمات نسخهٔ قبل حفظ شده است. با ذخیرهٔ این فرم، هزینه به حالت ثابت و شرایط مقصد به استان و ماهیت انتخابی این فرم تبدیل می‌شود؛ برنامهٔ زمانی قبلی را می‌توانید حفظ کنید. سفارش‌های گذشته تغییر نمی‌کنند.</p>';$caps=is_array($c['windows'][$preset]??null)?$c['windows'][$preset]:($c['preset_capacities']??[]);echo '<a class="td-back" href="'.esc_url(Tosee_SMS_Admin::url('delivery')).'">‹ بازگشت به تنظیمات ارسال</a><h3>'.($existing?'ویرایش تنظیمات':'تنظیمات جدید').'</h3>';self::form('profile',$id);echo '<div class="td-type-picker">';Tosee_Delivery_Admin::select('روش تحویل','profile[type]',$c['type'],Tosee_Delivery::types());echo '</div><fieldset class="td-shipping-fields"'.($pickup?' hidden disabled':'').'><section class="td-steps">';foreach(['nature'=>'ماهیت مرسوله','province'=>'استان‌های مقصد','windows'=>'بازهٔ تحویل و ظرفیت ارسال','price'=>'زمان و هزینهٔ ارسال','name'=>'نام تنظیمات'] as $k=>$v)self::step($k,$v);echo '</section>';
  self::dialog('nature','ماهیت مرسوله');echo '<p>اندازهٔ کالا را در ویرایش محصول ← حمل‌ونقل مشخص کنید. در سبد ترکیبی بزرگ‌ترین اندازه ملاک است؛ محصول بدون مقدار، کوچک محسوب می‌شود.</p>';foreach(self::sizes()+($c['parcel_size']==='all'?['all'=>'همهٔ اندازه‌ها (تنظیمات قبلی)']:[]) as $k=>$v)echo '<label class="td-radio-row"><input type="radio" name="profile[parcel_size]" value="'.esc_attr($k).'" '.checked($c['parcel_size'],$k,false).'>'.esc_html($v).'</label>';self::end_dialog();
  self::dialog('province','انتخاب استان‌های مقصد');echo '<label class="td-field">جستجوی استان<input type="search" data-td-province-search></label><label class="td-radio-row"><input type="checkbox" data-td-all-states> انتخاب همهٔ استان‌ها</label><div class="td-province-list">';foreach(self::states() as $k=>$v)echo '<label class="td-radio-row" data-td-province-row><input type="checkbox" name="profile[states][]" value="'.esc_attr($k).'" '.checked(in_array($k,$c['states'],true)||($existing&&!$c['states']),true,false).'>'.esc_html($v).'</label>';echo '</div>';self::end_dialog();
  self::dialog('windows','بازهٔ تحویل و ظرفیت ارسال');echo '<p>فقط یک الگوی زمانی انتخاب کنید؛ هر بازه را جدا روشن کنید و ظرفیت سفارش آن را تعیین کنید.</p>';
  if($existing&&$preset==='legacy')echo '<label class="td-radio-row"><input type="radio" name="profile[preset]" value="legacy" checked> حفظ برنامهٔ قبلی</label>';
  foreach(self::presets() as $k=>$rows){echo '<section class="td-preset"><label class="td-radio-row"><input type="radio" name="profile[preset]" value="'.esc_attr($k).'" '.checked($preset,(string)$k,false).'><strong>'.esc_html(self::names()[$k]).'</strong></label><div class="td-preset-windows" data-td-preset="'.esc_attr($k).'">';foreach($rows as $i=>[$a,$b]){$r=$preset===(string)$k?($caps[$i]??[]):[];echo '<div class="td-capacity-row"><label class="td-switch"><input type="checkbox" role="switch" name="profile[windows]['.esc_attr($k).']['.esc_attr($i).'][enabled]" value="1" '.checked(!empty($r['enabled']),true,false).'> بازهٔ '.esc_attr($a).' تا '.esc_attr($b).'</label>';Tosee_Delivery_Admin::field('ظرفیت سفارش','profile[windows]['.$k.']['.$i.'][capacity]',$r['capacity']??'','number');echo '</div>';}echo '</div></section>';}self::end_dialog();
  self::dialog('price','زمان و هزینهٔ ارسال');echo '<p>زمان ارسال، اولین روز قابل انتخاب مشتری را مشخص می‌کند. پایان پذیرش امروز، آن را به «سریع فردا» تبدیل نمی‌کند.</p>';foreach(range(0,4) as $n)echo '<label class="td-radio-row"><input type="radio" name="profile[lead_days]" value="'.esc_attr($n).'" '.checked((string)$c['lead_days'],(string)$n,false).'>'.($n===0?'همان‌روز':esc_attr($n).' روز بعد').'</label>';echo '<div class="td-fields">';Tosee_Delivery_Admin::field('هزینهٔ ارسال ('.get_woocommerce_currency().')','profile[cost]',$c['cost'],'number','بدون سقف یا الزام مضرب قیمت؛ صفر یعنی رایگان.');Tosee_Delivery_Admin::field('هزینهٔ اضافه فقط برای امروز','profile[today_extra]',$c['today_extra'],'number','به روزهای بعد اضافه نمی‌شود.');Tosee_Delivery_Admin::field('پایان پذیرش امروز','profile[accept_until]',$c['accept_until'],'time');Tosee_Delivery_Admin::field('آماده‌سازی (دقیقه)','profile[prep]',$c['prep'],'number');echo '</div>';Tosee_Delivery_Admin::check('ارسال رایگان بر اساس مبلغ سفارش','profile[free_enabled]',!empty($c['free_over']));echo '<div data-td-free-threshold>';Tosee_Delivery_Admin::field('حداقل مبلغ خرید برای ارسال رایگان','profile[free_over]',$c['free_over'],'number');echo '</div>';Tosee_Delivery_Admin::check('مالیات ارسال مطابق ووکامرس','profile[taxable]',$c['taxable']);self::end_dialog();
  self::dialog('name','نام تنظیمات');Tosee_Delivery_Admin::field('نام تنظیمات / عنوانی که مشتری می‌بیند','profile[title]',$c['title']);Tosee_Delivery_Admin::field('توضیح کوتاه (اختیاری)','profile[description]',$c['description']);self::end_dialog();
  echo '</fieldset><fieldset class="td-pickup-fields"'.($pickup?'':' hidden disabled').'><h4>محل دریافت حضوری</h4><p>یک مغازه یا انبار؛ نشانی خالی از تنظیمات فروشگاه ووکامرس خوانده می‌شود.</p>';foreach(['pickup_address'=>'نشانی فروشگاه / انبار','pickup_phone'=>'تلفن','pickup_hours'=>'ساعت تحویل حضوری (مثلاً شنبه تا چهارشنبه، ۹ تا ۱۷)','pickup_note'=>'راهنمای دریافت'] as $k=>$v)Tosee_Delivery_Admin::field($v,'profile['.$k.']',$c[$k]);echo '</fieldset><div class="td-editor-footer">';Tosee_Delivery_Admin::check('این تنظیمات فعال باشد','profile[enabled]',$c['enabled']);echo '<input type="hidden" name="profile[_complete]" value="1"><button class="button button-primary" type="submit">ذخیرهٔ تنظیمات</button><span data-td-form-error role="alert"></span></div><noscript><p>برای ویرایش پنجره‌های تنظیمات، جاوااسکریپت مرورگر لازم است.</p></noscript></form>';
 }
}
