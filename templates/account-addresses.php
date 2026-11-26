<?php
defined('ABSPATH') || exit;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_before_account_addresses');
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke existing WooCommerce or WordPress hooks for compatibility with third-party callbacks.
do_action('woocommerce_after_account_addresses');
