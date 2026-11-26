<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Commerce_Elementor extends \Elementor\Widget_Base {
    public function get_name(){return 'tosee-commerce';}
    public function get_title(){return 'اجزای فروشگاه طوسی';}
    public function get_icon(){return 'eicon-woocommerce';}
    public function get_categories(){return ['general'];}
    protected function register_controls(){
        $this->start_controls_section('content',['label'=>'بخش فروشگاه']);
        $this->add_control('component',['label'=>'نمایش','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'mini_cart','options'=>['shop_header'=>'هدر حساب و خرید','mini_cart'=>'سبد کوچک','mini_account'=>'منوی حساب','product_search'=>'جستجوی محصول','product_purchase'=>'خرید و انتخاب تنوع محصول','product_gallery'=>'گالری محصول','product_price'=>'قیمت محصول','product_attributes'=>'ویژگی‌های محصول','product_actions'=>'علاقه‌مندی محصول']]);
        $this->add_control('product_id',['label'=>'شناسه محصول (اختیاری؛ پیش‌فرض محصول فعلی)','type'=>\Elementor\Controls_Manager::NUMBER,'default'=>0,'min'=>0]);$this->end_controls_section();
    }
    protected function render(){
        $s=$this->get_settings_for_display();$part=$s['component']??'';
        if(in_array($part,['shop_header','mini_cart','mini_account','product_search','product_purchase','product_gallery','product_price','product_attributes','product_actions'],true))Tosee_SMS_Commerce_Widgets::display($part,['id'=>absint($s['product_id']??0)]);
    }
}
