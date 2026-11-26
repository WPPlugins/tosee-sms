<?php
defined('ABSPATH') || exit;
get_header();
echo '<main class="tsp-page">';
Tosee_SMS_Payment_Result::render_page();
wc_print_notices();
echo '</main>';
get_footer();
