<?php
defined('ABSPATH') || exit;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_before_account_navigation');
?>
<nav class="woocommerce-MyAccount-navigation tsa-icon-navigation" aria-label="<?php esc_attr_e('صفحه‌های حساب کاربری', 'tosee-sms'); ?>"><ul>
<?php $tosee_club_current=class_exists('Tosee_Loyalty_UI')&&Tosee_Loyalty::enabled()&&Tosee_Loyalty_UI::current_club();foreach(wc_get_account_menu_items() as $tosee_endpoint=>$tosee_label): ?>
<li class="<?php echo esc_attr(wc_get_account_menu_item_classes($tosee_endpoint)); ?>"><a href="<?php echo esc_url(wc_get_account_endpoint_url($tosee_endpoint)); ?>" <?php if($tosee_club_current?$tosee_endpoint==='tosee-club':wc_is_current_account_menu_item($tosee_endpoint))echo 'aria-current="page"'; ?>><?php echo wp_kses(Tosee_SMS_Account_Icons::menu($tosee_endpoint),Tosee_SMS_Account_Icons::allowed_markup()); ?><span><?php echo esc_html($tosee_label); ?></span></a></li>
<?php endforeach; ?>
</ul></nav>
<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_after_account_navigation'); ?>
