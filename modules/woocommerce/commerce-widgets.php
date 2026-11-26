<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Commerce_Widgets {
    static function boot(){
        foreach(['mini_cart','mini_account','product_search','product_purchase','product_gallery','product_price','product_attributes','product_actions'] as $part)add_shortcode('tosee_'.$part,function($atts=[])use($part){return self::render($part,(array)$atts);});
        add_filter('woocommerce_add_to_cart_fragments',function($fragments){ob_start();self::cart_content();$fragments['div.tsc-mini-cart-content']=ob_get_clean();return $fragments;});
        add_action('wp_ajax_tosee_product_search',[__CLASS__,'search']);add_action('wp_ajax_nopriv_tosee_product_search',[__CLASS__,'search']);
        add_action('elementor/widgets/register',function($manager){require_once __DIR__.'/commerce-elementor.php';$manager->register(new Tosee_SMS_Commerce_Elementor());});
    }
    static function cart_content(){echo '<div class="tsc-mini-cart-content">';woocommerce_mini_cart();echo '</div>';}
    static function render($part,$atts=[]){
        ob_start();self::display($part,$atts);return ob_get_clean();
    }
    static function display($part,$atts=[]){
        if(!Tosee_SMS_Commerce::enabled())return;
        wp_enqueue_style('tosee-commerce',TOSEE_SMS_URL.'assets/commerce.css',[],TOSEE_SMS_VERSION);
        wp_enqueue_script('tosee-widgets',TOSEE_SMS_URL.'assets/commerce-widgets.js',[],TOSEE_SMS_VERSION,true);wp_localize_script('tosee-widgets','ToseeWidgets',['ajax'=>admin_url('admin-ajax.php')]);
        if($part==='shop_header'){Tosee_SMS_Commerce_Header::display_shortcode();return;}
        if($part==='mini_cart'){wp_enqueue_script('wc-cart-fragments');echo '<details class="tsc-widget"><summary>'.wp_kses(Tosee_SMS_Account_Icons::render('bag'),Tosee_SMS_Account_Icons::allowed_markup()).'سبد خرید</summary><div class="tsc-popover">';self::cart_content();echo '</div></details>';}
        elseif($part==='mini_account'){
            echo '<details class="tsc-widget"><summary>'.wp_kses(Tosee_SMS_Account_Icons::render('user'),Tosee_SMS_Account_Icons::allowed_markup()).esc_html(is_user_logged_in()?wp_get_current_user()->display_name:'ورود / ثبت‌نام').'</summary><nav class="tsc-popover" aria-label="حساب کاربری">';
            if(is_user_logged_in()){foreach(wc_get_account_menu_items() as $key=>$label)echo '<a href="'.esc_url(wc_get_account_endpoint_url($key)).'">'.wp_kses(Tosee_SMS_Account_Icons::menu($key),Tosee_SMS_Account_Icons::allowed_markup()).esc_html($label).'</a>';}
            else echo '<a href="'.esc_url(wc_get_page_permalink('myaccount')).'">ورود به حساب</a>';echo '</nav></details>';
        }elseif($part==='product_search'){
            echo '<form class="tsc-widget tsc-product-search" role="search" action="'.esc_url(home_url('/')).'" method="get"><label><span class="screen-reader-text">جستجوی محصول</span><input type="search" name="s" placeholder="جستجو در محصولات…" autocomplete="off"></label><input type="hidden" name="post_type" value="product"><button type="submit">جستجو</button><div class="tsc-popover" hidden><p role="status" aria-live="polite"></p><ul class="tsc-search-results"></ul></div></form>';
        }else{
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Existing WooCommerce product context is shared with native template callbacks and restored after rendering.
            global $product; $original=$product;$id=absint($atts['id']??0);if($id)$product=wc_get_product($id);
            if($product instanceof WC_Product&&$product->get_status()==='publish'&&$product->is_visible()&&!post_password_required($product->get_id())){
                echo '<div class="tsc-widget tsc-product-component">';
                switch($part){
                    case 'product_purchase':wp_enqueue_script('wc-add-to-cart-variation');woocommerce_template_single_add_to_cart();break;
                    case 'product_gallery':wp_enqueue_script('wc-single-product');woocommerce_show_product_images();break;
                    case 'product_price':echo wp_kses_post($product->get_price_html());break;
                    case 'product_attributes':wc_display_product_attributes($product);break;
                    case 'product_actions':if(Tosee_SMS_Account::ready())Tosee_SMS_Account_Experience::favorite_button();echo '<a href="'.esc_url(get_permalink($product->get_id())).'">مشاهده محصول</a>';break;
                }echo '</div>';
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Existing WooCommerce product context is shared with native template callbacks and restored after rendering.
            }$product=$original;
        }
    }
    static function search(){
        if(!Tosee_SMS_Commerce::enabled())wp_send_json_success([]);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        $q=isset($_GET['q'])&&is_string($_GET['q'])?mb_substr(sanitize_text_field(wp_unslash($_GET['q'])),0,80):'';if(mb_strlen($q)<2)wp_send_json_success([]);
        $query=new WP_Query(['post_type'=>'product','post_status'=>'publish','posts_per_page'=>8,'s'=>$q,'fields'=>'ids','has_password'=>false,'no_found_rows'=>true]);$items=[];
        foreach($query->posts as $id){$p=wc_get_product($id);if(!$p||!$p->is_visible()||in_array($p->get_catalog_visibility(),['catalog','hidden'],true))continue;$items[]=['name'=>$p->get_name(),'url'=>get_permalink($id),'image'=>wp_get_attachment_image_url($p->get_image_id(),'woocommerce_thumbnail')?:wc_placeholder_img_src(),'price'=>html_entity_decode(wp_strip_all_tags($p->get_price_html()),ENT_QUOTES,get_bloginfo('charset'))];}
        wp_send_json_success($items);
    }
}
