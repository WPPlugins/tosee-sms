<?php
defined('ABSPATH') || exit;

final class Tosee_SMS_Elementor_Form_Widget extends \Elementor\Widget_Base {
    public function get_name() { return Tosee_SMS_Elementor_Form::NAME; }
    public function get_title() { return 'فرم طوسی'; }
    public function get_icon() { return 'eicon-form-horizontal'; }
    public function get_categories() { return ['general']; }
    public function get_keywords() { return ['فرم','طوسی','تماس','form','contact','sms']; }
    public function get_style_depends() { Tosee_SMS_Elementor_Form::assets(); return ['tosee-contact-form']; }
    public function get_script_depends() { Tosee_SMS_Elementor_Form::assets(); return ['tosee-contact-form']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls() {
        $this->start_controls_section('form_content',['label'=>'فیلدهای فرم']);
        $row=new \Elementor\Repeater();
        $row->add_control('type',['label'=>'نوع فیلد','type'=>\Elementor\Controls_Manager::SELECT,'options'=>Tosee_SMS_Elementor_Form::TYPES,'default'=>'text']);
        foreach(['label'=>['برچسب','فیلد جدید'],'placeholder'=>['متن نمونه',''],'field_id'=>['شناسهٔ انگلیسی فیلد','']] as $key=>[$label,$default]){
            $row->add_control($key,['label'=>$label,'type'=>\Elementor\Controls_Manager::TEXT,'default'=>$default,
                'description'=>$key==='field_id'?'اختیاری؛ اگر خالی باشد شناسهٔ خودکار ساخته می‌شود.':'']);
        }
        $row->add_control('required',['label'=>'اجباری','type'=>\Elementor\Controls_Manager::SWITCHER,'return_value'=>'yes']);
        $row->add_control('width',['label'=>'عرض در دسکتاپ','type'=>\Elementor\Controls_Manager::SELECT,'options'=>['100'=>'تمام عرض','50'=>'نصف عرض'],'default'=>'100']);
        $row->add_control('sms_role',['label'=>'نقش در پیامک','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'',
            'options'=>[''=>'بدون نقش','name'=>'نام مشتری','phone'=>'شمارهٔ گیرندهٔ پیامک مشتری'],
            'description'=>'نقش نام را روی فیلد متن و نقش شمارهٔ گیرنده را روی فیلد موبایل انتخاب کنید.']);
        $tokens=[''=>'استفاده نشود'];foreach(Tosee_SMS_Elementor_Form::TOKENS as $token)$tokens[$token]='%'.$token;
        foreach(['customer'=>'الگوی مشتری','admin'=>'الگوی مدیر'] as $audience=>$label){
            $row->add_control($audience.'_token',['label'=>'متغیر در '.$label,'type'=>\Elementor\Controls_Manager::SELECT,'options'=>$tokens,'default'=>'',
                'description'=>'برای مثال، نام ← %token10 و شمارهٔ موبایل ← %token.']);
        }
        $this->add_control('fields',['label'=>'فهرست فیلدها','type'=>\Elementor\Controls_Manager::REPEATER,'fields'=>$row->get_controls(),
            'default'=>Tosee_SMS_Elementor_Form::default_fields(),'title_field'=>'{{{ label }}}']);
        $this->add_control('button_label',['label'=>'متن دکمه','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'ارسال فرم']);
        $this->add_control('success',['label'=>'پیام پس از ارسال','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'فرم با موفقیت ارسال شد.']);
        $this->end_controls_section();

        $this->start_controls_section('delivery',['label'=>'دریافت فرم و پیامک']);
        $this->add_control('form_title',['label'=>'نام فرم برای ایمیل و گزارش','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'فرم طوسی']);
        $this->add_control('notify_email',['label'=>'ارسال پاسخ‌ها به ایمیل مدیر','type'=>\Elementor\Controls_Manager::SWITCHER,'return_value'=>'yes','default'=>'yes']);
        $this->add_control('admin_email',['label'=>'ایمیل گیرنده','type'=>\Elementor\Controls_Manager::TEXT,'condition'=>['notify_email'=>'yes'],
            'description'=>'در صورت خالی بودن، ایمیل مدیریت وردپرس استفاده می‌شود.']);
        foreach(['customer'=>'مشتری','admin'=>'مدیر'] as $audience=>$label){
            $this->add_control('sms_'.$audience,['label'=>'ارسال پیامک به '.$label,'type'=>\Elementor\Controls_Manager::SWITCHER,'return_value'=>'yes',
                'description'=>$audience==='customer'?'گیرنده را در تنظیمات فیلد موبایل تعیین کنید.':'از شماره‌های مدیر در تنظیمات پیامک طوسی استفاده می‌شود.']);
            $this->add_control($audience.'_template',['label'=>'نام الگوی تأییدشدهٔ '.$label,'type'=>\Elementor\Controls_Manager::TEXT,'condition'=>['sms_'.$audience=>'yes']]);
        }
        $this->add_control('mapping_help',['type'=>\Elementor\Controls_Manager::RAW_HTML,
            'raw'=>'نگاشت متغیرها در همان ردیف فیلدهاست. برای ارسال، کلید سرویس و الگوی تأییدشده باید در طوسی آماده باشند.']);
        $this->end_controls_section();

        $this->start_controls_section('design',['label'=>'فرم و فاصله‌ها','tab'=>\Elementor\Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('gap',['label'=>'فاصلهٔ فیلدها','type'=>\Elementor\Controls_Manager::SLIDER,'range'=>['px'=>['min'=>0,'max'=>64]],'selectors'=>['{{WRAPPER}} .tosee-contact-form'=>'--tcf-gap: {{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('padding',['label'=>'فاصلهٔ داخلی فرم','type'=>\Elementor\Controls_Manager::DIMENSIONS,'size_units'=>['px','em','%'],
            'selectors'=>['{{WRAPPER}} .tosee-contact-form'=>'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->color('form_bg','پس‌زمینهٔ فرم','.tosee-contact-form','background-color');
        $this->end_controls_section();

        $this->start_controls_section('field_style',['label'=>'برچسب و ورودی','tab'=>\Elementor\Controls_Manager::TAB_STYLE]);
        $this->color('label_color','رنگ برچسب','.tosee-contact-label','color');
        $this->color('input_color','رنگ متن ورودی','.tosee-contact-control','color');
        $this->color('input_bg','زمینهٔ ورودی','.tosee-contact-control','background-color');
        $this->color('placeholder_color','رنگ متن نمونه','.tosee-contact-control::placeholder','color');
        $this->color('focus_color','رنگ خط دور هنگام فوکوس','.tosee-contact-control:focus','outline-color');
        $this->type_style('label_typo','.tosee-contact-label');
        $this->type_style('input_typo','.tosee-contact-control');
        $this->border('input_border','.tosee-contact-control');
        $this->end_controls_section();

        $this->start_controls_section('button_style',['label'=>'دکمهٔ ارسال','tab'=>\Elementor\Controls_Manager::TAB_STYLE]);
        $this->color('button_color','رنگ متن دکمه','.tosee-contact-submit','color');
        $this->color('button_bg','زمینهٔ دکمه','.tosee-contact-submit','background-color');
        $this->color('button_hover','زمینه هنگام اشاره','.tosee-contact-submit:hover','background-color');
        $this->type_style('button_typo','.tosee-contact-submit');
        $this->border('button_border','.tosee-contact-submit');
        $this->add_control('button_align',['label'=>'تراز دکمه','type'=>\Elementor\Controls_Manager::SELECT,
            'options'=>['start'=>'راست','center'=>'وسط','end'=>'چپ','stretch'=>'تمام عرض'],
            'selectors'=>['{{WRAPPER}} .tosee-contact-actions'=>'justify-items: {{VALUE}};']]);
        $this->end_controls_section();
    }
    private function color($key,$label,$selector,$property) {
        $this->add_control($key,['label'=>$label,'type'=>\Elementor\Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} '.$selector=>$property.': {{VALUE}};']]);
    }
    private function type_style($key,$selector) {
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>$key,'selector'=>'{{WRAPPER}} '.$selector]);
    }
    private function border($key,$selector) {
        $this->add_group_control(\Elementor\Group_Control_Border::get_type(),['name'=>$key,'selector'=>'{{WRAPPER}} '.$selector]);
        $this->add_control($key.'_radius',['label'=>'گردی گوشه‌ها','type'=>\Elementor\Controls_Manager::DIMENSIONS,
            'size_units'=>['px','em','%'],'selectors'=>['{{WRAPPER}} '.$selector=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
    }

    protected function render() {
        $settings=$this->get_settings_for_display();
        $schema=Tosee_SMS_Elementor_Form::schema($settings);
        $elementor=\Elementor\Plugin::$instance;
        $preview=$elementor->editor->is_edit_mode()||$elementor->preview->is_preview_mode();
        if(is_wp_error($schema)){
            if($preview)echo '<p>'.esc_html($schema->get_error_message()).'</p>';
            return;
        }
        $document=$elementor->documents->get_current();
        $page=$document?(int)$document->get_main_id():(int)get_the_ID();
        $widget=$this->get_id();
        if(!$page)return;
        $dom=wp_unique_id('tosee-contact-');
        ?>
        <form class="tosee-contact-form" dir="rtl" action="<?php echo esc_url(admin_url('admin-ajax.php','relative')); ?>" method="post" data-tosee-contact="<?php echo $preview?'preview':'live'; ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(Tosee_SMS_Elementor_Form::ACTION); ?>">
            <input type="hidden" name="post_id" value="<?php echo esc_attr($page); ?>">
            <input type="hidden" name="widget_id" value="<?php echo esc_attr($widget); ?>">
            <input type="hidden" name="proof" value="<?php echo esc_attr($preview?'':Tosee_SMS_Elementor_Form::proof($page,$widget)); ?>">
            <div class="tosee-contact-trap" aria-hidden="true"><label>Website <input name="website_hp" tabindex="-1" autocomplete="off"></label></div>
            <div class="tosee-contact-fields">
                <?php foreach($schema['fields'] as $field):
                    $id=$dom.'-'.$field['id'];$name='fields['.$field['id'].']';$phone=$field['type']==='tel';
                    $placeholder=$field['placeholder']?:($phone?'912 345 6789':''); ?>
                    <div class="tosee-contact-field" data-width="<?php echo esc_attr($field['width']); ?>">
                        <label class="tosee-contact-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($field['label']); ?><?php if($field['required']): ?> <span aria-hidden="true">*</span><?php endif; ?></label>
                        <?php if($field['type']==='textarea'): ?>
                            <textarea class="tosee-contact-control" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" rows="4" maxlength="2000" placeholder="<?php echo esc_attr($placeholder); ?>"<?php if($field['required'])echo ' required'; ?>></textarea>
                        <?php else: ?>
                            <?php if($phone): ?><div class="tosee-contact-phone"><?php endif; ?>
                            <input class="tosee-contact-control" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" type="<?php echo esc_attr($field['type']); ?>" maxlength="<?php echo $phone?'32':'160'; ?>" placeholder="<?php echo esc_attr($placeholder); ?>"<?php if($field['required'])echo ' required'; ?><?php if($phone): ?> dir="ltr" inputmode="tel" autocomplete="tel" data-tosee-mobile aria-label="<?php echo esc_attr($field['label'].'؛ با صفر یا بدون صفر'); ?>"<?php elseif($field['type']==='email'): ?> dir="ltr" autocomplete="email"<?php elseif($field['role']==='name'): ?> autocomplete="name"<?php endif; ?>>
                            <?php if($phone): ?><span class="tosee-contact-prefix" aria-hidden="true" dir="ltr">+98</span></div><?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="tosee-contact-actions">
                <button class="tosee-contact-submit" type="submit" <?php disabled($preview); ?>><?php echo esc_html(($settings['button_label']??'')?:'ارسال فرم'); ?></button>
                <p class="tosee-contact-status" role="status" aria-live="polite" hidden></p>
            </div>
        </form>
        <?php
    }
}
