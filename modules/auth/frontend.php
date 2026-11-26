<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Frontend {
    static function boot() {
        add_shortcode('tosee_login',[__CLASS__,'form']);
        add_shortcode('tosee_login_button',[__CLASS__,'button']);
        add_filter('wc_get_template',[__CLASS__,'account_template'],20,3);
        add_action('woocommerce_account_dashboard',function(){ if(!Tosee_SMS_Auth::user_phone(get_current_user_id()) && !Tosee_SMS_Auth::privileged(get_current_user_id())) self::display_form(); });
        add_action('woocommerce_before_checkout_form',function(){ if(self::must_login()) self::display_checkout_box(); },5);
        add_filter('render_block',function($content,$block){ return ($block['blockName']??'')==='woocommerce/checkout' && self::must_login() ? self::checkout_box().$content : $content; },10,2);
        add_action('woocommerce_after_checkout_validation',function($data,$errors){ if(self::must_login()) $errors->add('tosee_login','برای ادامه پرداخت ابتدا از فرم طوسی وارد شوید.'); },10,2);
        add_action('woocommerce_store_api_checkout_update_order_from_request',function($order,$request){
            if(self::must_login()) throw new Automattic\WooCommerce\StoreApi\Exceptions\RouteException('tosee_login','برای ادامه پرداخت ابتدا وارد حساب شوید.',403);
        },1,2);
        // Also protects order-pay URLs; no redirect happens after payment starts.
        add_action('woocommerce_before_pay_action',function($order){ if(self::must_login() && !Tosee_SMS_Checkout_Grant::payment_allowed($order)) throw new Exception('برای پرداخت ابتدا وارد حساب شوید.'); });
        add_action('woocommerce_pay_order_before_submit',function(){ if(self::must_login()) self::display_checkout_box(); });
    }
    static function account_template($template,$name,$args=[]){return $name==='myaccount/form-login.php'&&!is_user_logged_in()&&Tosee_SMS_Core::settings()['enabled']?TOSEE_SMS_DIR.'templates/account-login.php':$template;}
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- GET selects the login view; native WooCommerce callbacks use its standard hooks.
    static function account_login(){do_action('woocommerce_before_customer_login_form');if(isset($_GET['tosee_password'])&&is_string($_GET['tosee_password'])&&$_GET['tosee_password']==='1'){echo '<div class="ts-account-password"><h2>ورود با رمز عبور</h2><p><a href="'.esc_url(wc_get_page_permalink('myaccount')).'">بازگشت به ورود با پیامک</a></p>';wc_get_template('global/form-login.php',['hidden'=>false,'message'=>'','redirect'=>wc_get_page_permalink('myaccount')]);echo '</div>';}else self::display_form();do_action('woocommerce_after_customer_login_form');}
    static function password_url($checkout=false){return function_exists('wc_get_page_id')&&wc_get_page_id('myaccount')>0?add_query_arg('tosee_password','1',wc_get_page_permalink('myaccount')):wp_login_url($checkout&&function_exists('wc_get_checkout_url')?wc_get_checkout_url():'');}
    static function must_login() { $s=Tosee_SMS_Core::settings(); return $s['enabled'] && $s['force_login'] && !is_user_logged_in() && !Tosee_SMS_Checkout_Grant::valid() && !Tosee_SMS_Checkout_Grant::payment_allowed(); }
    static function assets() {
        wp_enqueue_style('tosee-sms',TOSEE_SMS_URL.'assets/frontend.css',[],TOSEE_SMS_VERSION);
        wp_register_script('tosee-sms-phone',TOSEE_SMS_URL.'assets/phone.js',[],TOSEE_SMS_VERSION,true);
        wp_enqueue_script('tosee-sms',TOSEE_SMS_URL.'assets/frontend.js',['tosee-sms-phone'],TOSEE_SMS_VERSION,true);
        wp_localize_script('tosee-sms','ToseeSMS',['ajax'=>admin_url('admin-ajax.php'),'login'=>wp_login_url(),'fields'=>Tosee_SMS_Core::fields()]);
    }
    static function checkout_box() {
        ob_start();
        self::display_checkout_box();
        return ob_get_clean();
    }
    static function checkout_modal() {
        $form=self::form(['checkout'=>'1']);
        if($form==='')return '';
        $id=wp_unique_id('ts-checkout-login-');
        return '<div class="ts-checkout-gate" dir="rtl"><p>برای ادامهٔ خرید، شماره موبایل خود را تأیید کنید. سبد خرید شما حفظ می‌شود.</p>'
            .'<button type="button" class="ts-launch" data-ts-open="'.esc_attr($id).'" aria-haspopup="dialog">تأیید موبایل و ادامه خرید</button>'
            .'<dialog id="'.esc_attr($id).'" class="ts-dialog ts-checkout-dialog" data-ts-checkout-modal aria-label="تأیید موبایل برای خرید"><button type="button" class="ts-close" aria-label="بستن">×</button>'.$form.'</dialog>'
            .'<noscript><p><a href="'.esc_url(self::password_url(true)).'">ورود با رمز عبور و بازگشت به خرید</a></p></noscript></div>';
    }
    static function button($atts=[]) {
        $s=Tosee_SMS_Core::settings();
        if (!$s['enabled'] || !Tosee_SMS_Admin::setup_ready()) return '';
        self::assets();
        $atts=shortcode_atts(['label'=>'','account_label'=>''],$atts,'tosee_login_button');
        $style='--ts-btn-bg:'.$s['launcher_bg'].';--ts-btn-text:'.$s['launcher_text'].';--ts-btn-border:'.$s['launcher_border'].';--ts-btn-hover:'.$s['launcher_hover'].';--ts-btn-hover-text:'.$s['launcher_hover_text'].';--ts-btn-radius:'.(int)$s['launcher_radius'].'px;';
        if(is_user_logged_in()) {
            $url=function_exists('wc_get_page_id') && wc_get_page_id('myaccount')>0 ? wc_get_page_permalink('myaccount') : get_edit_profile_url(get_current_user_id());
            $label=is_scalar($atts['account_label']) && trim((string)$atts['account_label'])!=='' ? sanitize_text_field($atts['account_label']) : $s['launcher_account_label'];
            if(class_exists('Tosee_SMS_Account')&&Tosee_SMS_Account::ready()&&function_exists('wc_get_account_menu_items')){
                $id=wp_unique_id('ts-account-');$items=Tosee_SMS_Account::menu(wc_get_account_menu_items());$links='';
                foreach($items as $key=>$item){if($key==='customer-logout')$href=wc_get_account_endpoint_url($key);elseif(str_starts_with($key,'tosee-panel-'))$href=Tosee_SMS_Account::url('',$key,'',null);else $href=wc_get_account_endpoint_url($key);$links.='<a href="'.esc_url($href).'">'.Tosee_SMS_Account_Icons::menu($key).'<span>'.esc_html(wp_strip_all_tags($item)).'</span></a>';}
                return '<div class="ts-account-menu"><button type="button" class="ts-launch" aria-expanded="false" aria-controls="'.esc_attr($id).'" data-ts-account-toggle style="'.esc_attr($style).'">'.esc_html($label).'<span aria-hidden="true">⌄</span></button><nav id="'.esc_attr($id).'" class="ts-account-panel" aria-label="منوی حساب کاربری" hidden>'.$links.'</nav></div>';
            }
            return '<a class="ts-launch" href="'.esc_url($url).'" style="'.esc_attr($style).'">'.esc_html($label).'</a>';
        }
        $label=is_scalar($atts['label']) && trim((string)$atts['label'])!=='' ? sanitize_text_field($atts['label']) : $s['launcher_label'];
        $id=wp_unique_id('ts-modal-');
        return '<button type="button" class="ts-launch" data-ts-open="'.esc_attr($id).'" style="'.esc_attr($style).'">'.esc_html($label).'</button><dialog id="'.esc_attr($id).'" class="ts-dialog" aria-label="ورود به حساب"><button type="button" class="ts-close" aria-label="بستن">×</button>'.self::form().'</dialog>';
    }
    static function form($atts=[]) {
        ob_start();
        self::display_form($atts);
        return ob_get_clean();
    }
    static function display_checkout_box() {
        echo '<div class="ts-checkout"><p>برای ادامهٔ خرید، شماره موبایل خود را تأیید کنید. سبد خرید شما حفظ می‌شود.</p>';
        self::display_form(['checkout'=>'1']);
        echo '</div>';
    }
    static function display_form($atts=[]) {
        $s=Tosee_SMS_Core::settings(); $preview=!empty($atts['preview']) && current_user_can('manage_options'); if ((!$s['enabled']||!Tosee_SMS_Admin::setup_ready()) && !$preview) return;
        if(!$preview&&function_exists('is_checkout')&&is_checkout()&&(Tosee_SMS_Checkout_Grant::valid()||Tosee_SMS_Checkout_Grant::payment_allowed()))return;
        if (!$preview && is_user_logged_in() && (Tosee_SMS_Auth::privileged(get_current_user_id()) || Tosee_SMS_Auth::user_phone(get_current_user_id()))) {echo '<p class="ts-signed">شما وارد حساب خود شده‌اید.</p>';return;}
        self::assets();
        $checkout=!empty($atts['checkout']); $binding=is_user_logged_in() && !$preview;
        $font=$s['font']==='inherit'?'ToseeArad, Tahoma, sans-serif':$s['font'];
        $style='--ts-accent:'.$s['accent'].';--ts-radius:'.(int)$s['radius'].'px;--ts-font:'.$font.';';
        $id=wp_unique_id('ts-login-');
        ?>
        <section id="<?php echo esc_attr($id); ?>" class="ts-shell ts-theme-<?php echo esc_attr($s['theme']); ?>" dir="rtl" style="<?php echo esc_attr($style); ?>" data-preview="<?php echo $preview?'1':'0'; ?>" data-checkout="<?php echo $checkout?'1':'0'; ?>" data-stock-product="<?php echo absint($atts['stock_product']??0); ?>">
            <?php if($s['theme']==='split' || $preview): ?><aside class="ts-art" aria-hidden="true" <?php if($s['image']) echo 'style="background-image:url('.esc_url($s['image']).')"'; ?>><span class="ts-orbit"></span><span class="ts-orbit second"></span><span class="ts-star">✦</span><span class="ts-art-name">TOSEE</span></aside><?php endif; ?>
            <div class="ts-card">
                <div class="ts-brand"><img src="<?php echo esc_url($s['logo']?:TOSEE_SMS_URL.'assets/tosee-logo.png'); ?>" alt="<?php echo esc_attr($s['logo']?get_bloginfo('name'):'طوسی'); ?>"></div>
                <div class="ts-step-label"><span data-ts-stage-label>شماره موبایل</span><span aria-hidden="true"> · </span><span data-ts-step>مرحلهٔ ۱ از <?php echo $binding||!$s['allow_signup']?'۲':'۳'; ?></span></div>
                <div class="ts-progress" role="progressbar" aria-label="پیشرفت ورود" aria-valuemin="1" aria-valuemax="<?php echo $binding||!$s['allow_signup']?'2':'3'; ?>" aria-valuenow="1" style="--ts-progress:<?php echo $binding||!$s['allow_signup']?'50':'33.333'; ?>%"><span></span></div>
                <h2><?php echo esc_html($binding?'تأیید شمارهٔ حساب':$s['title']); ?></h2>
                <p class="ts-subtitle"><?php echo esc_html($binding?'شماره‌ای که مالک آن هستید به حساب فعلی متصل می‌شود.':$s['subtitle']); ?></p>
                <form class="ts-auth" novalidate>
                    <div data-ts-panel="phone"><label for="<?php echo esc_attr($id); ?>-phone">شماره موبایل</label><div class="ts-phone-wrap"><input id="<?php echo esc_attr($id); ?>-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="912 345 6789" required maxlength="32" dir="ltr" aria-describedby="<?php echo esc_attr($id); ?>-phone-help"><span class="ts-phone-prefix" dir="ltr" aria-hidden="true">+98</span></div><small id="<?php echo esc_attr($id); ?>-phone-help" class="ts-help">شماره را با صفر یا بدون صفر وارد کنید. کد تأیید به همین شماره پیامک می‌شود.</small></div>
                    <div class="ts-captcha" data-ts-captcha hidden><div><img alt="تصویر کد امنیتی" data-ts-captcha-image width="180" height="64"><button type="button" data-ts-captcha-refresh>تصویر جدید</button></div><label>کد داخل تصویر<input name="captcha_answer" inputmode="numeric" autocomplete="off" maxlength="4" dir="ltr"></label><input type="hidden" name="captcha_id"></div>
                    <div data-ts-panel="code" hidden><div class="ts-number-review"><p class="ts-code-recipient" data-ts-recipient></p><button type="button" class="ts-change-phone" data-ts-change-phone>تغییر شماره</button></div><label for="<?php echo esc_attr($id); ?>-code">کد تأیید شش‌رقمی</label><input id="<?php echo esc_attr($id); ?>-code" name="code" class="ts-code" inputmode="numeric" autocomplete="one-time-code" autocapitalize="off" spellcheck="false"<?php if(!$preview) echo ' disabled'; ?> maxlength="6" dir="ltr" type="text" pattern="[0-9۰-۹٠-٩]{6}" aria-describedby="<?php echo esc_attr($id); ?>-code-help" placeholder="۱۲۳۴۵۶"><small id="<?php echo esc_attr($id); ?>-code-help" class="ts-auto-hint">روی فیلد کد بزنید و اگر کد بالای صفحه‌کلید پیشنهاد شد، آن را انتخاب کنید. کد کامل خودکار تأیید می‌شود.</small><div class="ts-code-actions"><button type="button" data-ts-resend disabled>ارسال مجدد</button><?php if(Tosee_SMS_Admin::voice_ready()): ?><button type="button" data-ts-voice disabled>دریافت کد با تماس صوتی</button><?php endif; ?></div></div>
                    <div data-ts-panel="profile" hidden>
                        <?php foreach(Tosee_SMS_Core::fields() as $key=>$f): if($f['mode']==='off') continue; $fid=$id.'-'.$key; ?>
                        <div class="ts-field"><label for="<?php echo esc_attr($fid); ?>"><?php echo esc_html($f['label']); ?><?php if($f['mode']==='required') echo ' *'; ?></label>
                        <?php if($key==='terms'): ?><input id="<?php echo esc_attr($fid); ?>" type="checkbox" name="field_terms" value="1"><?php if($s['terms_url']): ?><a href="<?php echo esc_url($s['terms_url']); ?>" target="_blank" rel="noopener">مشاهده قوانین</a><?php endif; ?>
                        <?php elseif($key==='billing_state' && function_exists('WC') && WC()->countries): ?><select id="<?php echo esc_attr($fid); ?>" name="field_billing_state"><option value="">انتخاب استان</option><?php foreach((array)WC()->countries->get_states('IR') as $code=>$name) echo '<option value="'.esc_attr($code).'">'.esc_html($name).'</option>'; ?></select>
                        <?php else: ?><input id="<?php echo esc_attr($fid); ?>" name="field_<?php echo esc_attr($key); ?>" type="<?php echo esc_attr($key==='email'?'email':(in_array($f['type']??'',['email','date','number','tel'],true)?$f['type']:'text')); ?>" maxlength="100" <?php if(($f['type']??'')==='date')echo 'data-tosee-date="1" '; if($key==='email') echo 'dir="ltr" autocomplete="email"'; ?>><?php endif; ?></div>
                        <?php endforeach; ?>
                    </div>
                    <p id="<?php echo esc_attr($id); ?>-message" class="ts-message" role="status" aria-live="polite" aria-atomic="true"></p>
                    <button class="ts-retry" type="button" data-ts-retry hidden>تلاش دوباره</button>
                    <button class="ts-primary" type="submit" data-initial="<?php echo esc_attr($s['button']); ?>"><?php echo esc_html($s['button']); ?><span aria-hidden="true">←</span></button>
                </form>
                <a class="ts-password" href="<?php echo esc_url(self::password_url($checkout)); ?>">ورود با رمز / اتصال حساب قبلی</a>
                <div class="ts-foot">برای ورود، فقط کد ارسال‌شده به شمارهٔ خودتان را وارد کنید.</div>
            </div>
        </section>
        <?php
    }
}
