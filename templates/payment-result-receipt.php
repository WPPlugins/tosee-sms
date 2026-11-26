<?php
defined('ABSPATH') || exit;
echo '<div class="woocommerce-order">';
remove_action('woocommerce_before_thankyou',['Tosee_SMS_Commerce','thankyou']);
try { do_action('woocommerce_before_thankyou',$order->get_id()); }
finally { add_action('woocommerce_before_thankyou',['Tosee_SMS_Commerce','thankyou']); }
Tosee_SMS_Payment_Result::card($order);
do_action('woocommerce_thankyou_'.$order->get_payment_method(),$order->get_id());
do_action('woocommerce_thankyou',$order->get_id());
echo '</div>';
