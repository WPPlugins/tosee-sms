<?php
defined('ABSPATH') || exit;

/** Public submissions only use settings from the saved Elementor widget. */
final class Tosee_SMS_Elementor_Form {
    const NAME = 'tosee-contact-form';
    const ACTION = 'tosee_sms_elementor_submit';
    const TYPES = ['text'=>'متن کوتاه','tel'=>'شمارهٔ موبایل ایران','email'=>'ایمیل','textarea'=>'توضیحات'];
    const TOKENS = ['token','token2','token3','token10','token20'];

    public static function boot() {
        add_action('elementor/widgets/register',[__CLASS__,'register']);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],5);
        add_action('elementor/frontend/after_register_styles',[__CLASS__,'assets']);
        add_action('wp_ajax_'.self::ACTION,[__CLASS__,'submit']);
        add_action('wp_ajax_nopriv_'.self::ACTION,[__CLASS__,'submit']);
    }

    public static function assets() {
        wp_register_style('tosee-contact-form',TOSEE_SMS_URL.'assets/contact-form.css',[],TOSEE_SMS_VERSION);
        wp_register_script('tosee-sms-phone',TOSEE_SMS_URL.'assets/phone.js',[],TOSEE_SMS_VERSION,true);
        wp_register_script('tosee-contact-form',TOSEE_SMS_URL.'assets/contact-form.js',['tosee-sms-phone'],TOSEE_SMS_VERSION,true);
    }

    public static function register($manager) {
        if(!class_exists('Elementor\Widget_Base'))return;
        require_once __DIR__.'/form-widget.php';
        $manager->register(new Tosee_SMS_Elementor_Form_Widget());
    }

    public static function default_fields() {
        return [
            ['type'=>'text','label'=>'نام','placeholder'=>'نام و نام خانوادگی','field_id'=>'name','required'=>'yes','sms_role'=>'name','customer_token'=>'token10','admin_token'=>'token10','width'=>'50'],
            ['type'=>'tel','label'=>'شمارهٔ موبایل','placeholder'=>'912 345 6789','field_id'=>'mobile','required'=>'yes','sms_role'=>'phone','customer_token'=>'token','admin_token'=>'token','width'=>'50'],
        ];
    }

    private static function val($data,$key,$default='') {
        return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : $default;
    }

    public static function schema($settings) {
        $rows=$settings['fields']??self::default_fields();
        if(!is_array($rows))return new WP_Error('fields','فیلدهای فرم طوسی معتبر نیستند.');
        $result=[];$roles=[];$tokens=['customer'=>[],'admin'=>[]];
        foreach(array_slice($rows,0,20) as $row) {
            if(!is_array($row))continue;
            $type=self::val($row,'type','text');
            if(!isset(self::TYPES[$type]))$type='text';
            $id=self::val($row,'field_id') ?: ('field_'.self::val($row,'_id'));
            if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/D',$id)||isset($result[$id]))return new WP_Error('field_id','برای هر فیلد شناسهٔ انگلیسی جداگانه تعیین کنید.');
            $role=self::val($row,'sms_role');
            if(in_array($role,['name','phone'],true)){
                if(isset($roles[$role])||($role==='phone'&&$type!=='tel')||($role==='name'&&$type!=='text'))return new WP_Error('role','نقش نام را یک بار به فیلد متن و نقش شمارهٔ گیرنده را یک بار به فیلد موبایل بدهید.');
                $roles[$role]=$id;
            }
            foreach(['customer','admin'] as $audience){
                $token=self::val($row,$audience.'_token');
                if(!in_array($token,self::TOKENS,true))continue;
                $is_enabled=self::val($settings,'sms_'.$audience)==='yes';
                if($is_enabled&&(isset($tokens[$audience][$token])||($role==='name'&&$token!=='token10')))return new WP_Error('mapping','هر متغیر پیامک باید به یک فیلد وصل باشد. فیلد نام را به %token10 وصل کنید.');
                $tokens[$audience][$token]=$id;
            }
            $result[$id]=['id'=>$id,'type'=>$type,'label'=>sanitize_text_field(self::val($row,'label'))?:self::TYPES[$type],
                'placeholder'=>sanitize_text_field(self::val($row,'placeholder')),'required'=>self::val($row,'required')==='yes',
                'width'=>self::val($row,'width')==='50'?'50':'100','role'=>$role];
        }
        return $result?['fields'=>$result,'roles'=>$roles,'tokens'=>$tokens]:new WP_Error('fields','حداقل یک فیلد به فرم اضافه کنید.');
    }

    public static function proof($post_id,$widget) {
        return hash_hmac('sha256','contact-form|'.$post_id.'|'.$widget,wp_salt('nonce'));
    }

    private static function find_widget($nodes,$widget,$depth=0) {
        if(!is_array($nodes)||$depth>36)return null;
        foreach($nodes as $node){
            if(!is_array($node))continue;
            if(($node['id']??null)===$widget&&($node['elType']??null)==='widget'&&($node['widgetType']??null)===self::NAME)
                return is_array($node['settings']??null)?$node['settings']:[];
            $found=self::find_widget($node['elements']??[],$widget,$depth+1);
            if($found!==null)return $found;
        }
        return null;
    }

    private static function origin($url) {
        $parts=wp_parse_url($url);
        if(!is_array($parts)||empty($parts['scheme'])||empty($parts['host'])||!in_array(strtolower($parts['scheme']),['http','https'],true))return '';
        $scheme=strtolower($parts['scheme']);$port=$parts['port']??($scheme==='https'?443:80);
        return $scheme.'://'.strtolower($parts['host']).':'.$port;
    }

    private static function server($key) {
        return is_string($_SERVER[$key]??null)?sanitize_text_field(wp_unslash($_SERVER[$key])):'';
    }

    private static function error($message,$status=400) {
        wp_send_json_error(['message'=>$message],$status);
    }

    public static function submit() {
        $method=self::server('REQUEST_METHOD');
        $origin=self::server('HTTP_ORIGIN')?:self::server('HTTP_REFERER');
        $expected=self::origin(home_url('/'));
        if($method!=='POST'||$expected===''||self::origin($origin)!==$expected)self::error('ارسال باید از صفحهٔ خود فرم انجام شود.',403);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- A public, cacheable form requires the signed widget identity below and an exact same-origin POST.
        $raw=wp_unslash($_POST);
        $raw_id=self::val($raw,'post_id');
        $id=ctype_digit($raw_id)?absint($raw_id):0;
        $widget=self::val($raw,'widget_id');
        if(!$id||!preg_match('/^[a-zA-Z0-9]{1,40}$/D',$widget)||!hash_equals(self::proof($id,$widget),self::val($raw,'proof')))self::error('فرم معتبر نیست. صفحه را دوباره باز کنید.',403);
        if(self::val($raw,'website_hp')!=='')self::error('درخواست معتبر نیست.');
        $post=get_post($id);
        if(!class_exists('Elementor\Plugin')||!$post||$post->post_status!=='publish'||post_password_required($post)
            ||($post->post_type!=='elementor_library'&&!is_post_publicly_viewable($post)))self::error('فرم منتشرشده پیدا نشد.',404);
        $peer=self::server('REMOTE_ADDR');
        if(!Tosee_SMS_Core::rate('contact-ip:'.$peer,20,MINUTE_IN_SECONDS))self::error('تعداد تلاش‌ها زیاد است. کمی بعد دوباره امتحان کنید.',429);
        $stored=get_post_meta($id,'_elementor_data',true);
        $settings=is_string($stored)?self::find_widget(json_decode($stored,true,128),$widget):null;
        if($settings===null)self::error('فرم تغییر کرده است. صفحه را دوباره باز کنید.',404);
        $schema=self::schema($settings);
        if(is_wp_error($schema))self::error($schema->get_error_message());
        $data=self::validate_fields($schema['fields'],$raw['fields']??[]);
        if(is_wp_error($data))self::error($data->get_error_message());

        $key='contact:'.$id.':'.$widget.':'.Tosee_SMS_Core::hash(wp_json_encode($data));
        if(!Tosee_SMS_Core::lock($key,MINUTE_IN_SECONDS))self::error('این فرم همین حالا فرستاده شده است.',429);
        $label=mb_substr(sanitize_text_field(self::val($settings,'form_title'))?:'فرم طوسی',0,50);
        $deliveries=0;
        if(self::val($settings,'notify_email','yes')==='yes'){
            $recipient=sanitize_email(self::val($settings,'admin_email'))?:sanitize_email(get_option('admin_email'));
            $body=[];
            foreach($schema['fields'] as $field)$body[]=$field['label'].': '.$data[$field['id']];
            if($recipient&&wp_mail($recipient,'فرم سایت: '.$label,implode("\n\n",$body)))$deliveries++;
        }
        if(Tosee_SMS_Admin::setup_ready()){
            $deliveries+=self::queue_sms($settings,$schema,$data,$label,$key,$peer);
        }
        if(!$deliveries){
            Tosee_SMS_Core::unlock($key);
            self::error('ارسال فرم انجام نشد. کمی بعد دوباره تلاش کنید.',503);
        }
        wp_send_json_success(['message'=>sanitize_text_field(self::val($settings,'success'))?:'فرم با موفقیت ارسال شد.']);
    }

    public static function validate_fields($fields,$raw) {
        if(!is_array($raw))return new WP_Error('fields','اطلاعات فرم معتبر نیست.');
        $data=[];
        foreach($fields as $field){
            $id=$field['id'];$value=self::val($raw,$id);
            if($value===''&&$field['required'])return new WP_Error('required','«'.$field['label'].'» را وارد کنید.');
            $max=$field['type']==='textarea'?2000:160;
            if(mb_strlen($value)>$max)return new WP_Error('length','«'.$field['label'].'» طولانی‌تر از حد مجاز است.');
            if($value!==''&&$field['type']==='tel'){
                $value=Tosee_SMS_Core::phone($value);
                if($value==='')return new WP_Error('phone','شمارهٔ موبایل ایران را با صفر یا بدون صفر درست وارد کنید.');
            }elseif($value!==''&&$field['type']==='email'){
                if(!is_email($value))return new WP_Error('email','نشانی ایمیل معتبر نیست.');
                $value=sanitize_email($value);
            }else $value=$field['type']==='textarea'?sanitize_textarea_field($value):sanitize_text_field($value);
            if($value===''&&$field['required'])return new WP_Error('required','«'.$field['label'].'» را وارد کنید.');
            $data[$id]=$value;
        }
        return $data;
    }

    private static function queue_sms($settings,$schema,$data,$label,$key,$peer) {
        $queued=0;
        $roles=$schema['roles'];
        $mobile=$data[$roles['phone']??'']??'';
        if(isset($roles['name'])&&empty($data[$roles['name']]))$data[$roles['name']]='کاربر گرامی';
        foreach(['customer','admin'] as $audience){
            if(self::val($settings,'sms_'.$audience)!=='yes')continue;
            $template=self::val($settings,$audience.'_template');
            if($template==='')continue;
            $tokens=Tosee_SMS_Notifications::map($schema['tokens'][$audience],$data);
            $valid=Tosee_SMS_Gateway::validate($template,$tokens);
            if(is_wp_error($valid)){
                Tosee_SMS_Gateway::audit('فرم: '.$label,'',$valid,$template);
                continue;
            }
            $recipients=$audience==='customer'?($mobile?[$mobile]:[]):Tosee_SMS_Core::admin_phones();
            if(!$recipients || !Tosee_SMS_Core::rate('contact-sms-ip:'.$audience.':'.$peer,Tosee_SMS_Limits::get('form_ip'),HOUR_IN_SECONDS))continue;
            if($audience==='customer'&&!Tosee_SMS_Core::rate('contact-sms-phone:'.$mobile,Tosee_SMS_Limits::get('form_phone'),HOUR_IN_SECONDS))continue;
            foreach($recipients as $recipient){
                if(Tosee_SMS_Notifications::enqueue($key.':'.$audience.':'.$recipient.':'.wp_generate_uuid4(),'فرم: '.$label,$recipient,$template,$tokens,0,0,0,0,true))$queued++;
            }
        }
        return $queued;
    }
}
