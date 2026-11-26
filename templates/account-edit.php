<?php
/**
 * Account details without a password-change field while verified-phone login is active.
 * WooCommerce handles saving and validation through its existing form action.
 * @version 11.0.0
 */
defined('ABSPATH') || exit;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_before_edit_account_form');
?>
<form class="woocommerce-EditAccountForm edit-account" action="" method="post" <?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_edit_account_form_tag'); ?>>
<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_edit_account_form_start'); ?>
<p class="woocommerce-form-row woocommerce-form-row--first form-row form-row-first"><label for="account_first_name">نام <span class="required" aria-hidden="true">*</span></label><input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="account_first_name" id="account_first_name" autocomplete="given-name" value="<?php echo esc_attr($user->first_name); ?>" required></p>
<p class="woocommerce-form-row woocommerce-form-row--last form-row form-row-last"><label for="account_last_name">نام خانوادگی <span class="required" aria-hidden="true">*</span></label><input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="account_last_name" id="account_last_name" autocomplete="family-name" value="<?php echo esc_attr($user->last_name); ?>" required></p><div class="clear"></div>
<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide"><label for="account_display_name">نام نمایشی <span class="required" aria-hidden="true">*</span></label><input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="account_display_name" id="account_display_name" value="<?php echo esc_attr($user->display_name); ?>" required></p>
<?php $tosee_sms_email_mode=Tosee_SMS_Account::email_mode();if($tosee_sms_email_mode!=='off'): ?>
<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide"><label for="account_email">آدرس ایمیل<?php if($tosee_sms_email_mode==='required'): ?> <span class="required" aria-hidden="true">*</span><?php endif; ?></label><input type="email" class="woocommerce-Input woocommerce-Input--email input-text" name="account_email" id="account_email" autocomplete="email" value="<?php echo esc_attr($user->user_email); ?>" <?php if($tosee_sms_email_mode==='required')echo 'required'; ?>></p>
<?php endif; ?>
<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_edit_account_form_fields'); do_action('woocommerce_edit_account_form'); ?>
<p><button type="submit" class="woocommerce-Button button" name="save_account_details" value="ذخیره تغییرات">ذخیره تغییرات</button>
<?php wp_nonce_field('save_account_details','save-account-details-nonce'); ?><input type="hidden" name="action" value="save_account_details"></p>
<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_edit_account_form_end'); ?>
</form>
<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_after_edit_account_form'); ?>
